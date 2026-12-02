<?php
/**
 * Live Google Sheet EUR Price & Instant Discount Engine.
 *
 * Reads atomic local snapshot `storage/live_prices.json` (updated in <0.5s on every
 * Google Sheet cell edit via `handlers/price_sync_webhook.php`, or pulled automatically
 * from `PRICE_SHEET_CSV_URL` if configured) and overlays live EUR prices, percentage
 * discounts, and manual post-discount EUR prices across 100% of `data/catalog.php`.
 */
declare(strict_types=1);

function sc_live_prices_path(): string
{
    $dir = defined('LEADS_STORAGE_DIR') ? LEADS_STORAGE_DIR : (dirname(__DIR__) . '/storage');
    return rtrim($dir, '/') . '/live_prices.json';
}

/**
 * Normalize a numeric cell value (accepts 15, "15%", "0.15", "€349", etc.).
 */
function sc_parse_sheet_num(mixed $val): ?float
{
    if ($val === null || $val === '' || !is_scalar($val) || is_bool($val)) {
        return null;
    }
    if (is_int($val) || is_float($val)) {
        return is_finite((float) $val) ? (float) $val : null;
    }
    $s = trim((string) $val);
    if ($s === '' || strcasecmp($s, 'on request') === 0 || $s === '—' || $s === '-') {
        return null;
    }
    $norm = str_replace(',', '.', $s);
    // Strip currency symbols/codes, percent signs & whitespace (incl. NBSP) while preserving exponent chars (e/E/+/-)
    $sNorm = (string) preg_replace('/(?:EUR|USD|GBP|EGP|[\s\x{00A0}€$£%])/iu', '', $norm);
    if ($sNorm !== '' && is_numeric($sNorm)) {
        // Genuine numeric (incl. scientific notation): overflow like "1e400" becomes INF -> rejected
        $f = (float) $sNorm;
        return is_finite($f) ? $f : null;
    }
    // Malformed exponent remnants (e.g. "1e400abc", "1.e400abc", "1e--400") must never collapse into a fabricated finite value
    if (preg_match('/[0-9.]\s*[eE]\s*[+\-]*\s*\d/', $sNorm)) {
        return null;
    }
    $clean = preg_replace('/[^0-9.\-]/', '', $norm);
    if ($clean === null || $clean === '' || !is_numeric($clean)) {
        return null;
    }
    $f = (float) $clean;
    return is_finite($f) ? $f : null;
}

/**
 * Normalize a percentage input so typing `15`, `15%`, or `0.15` all evaluate to `0.15` (15%).
 */
function sc_parse_sheet_pct(mixed $val): float
{
    if ($val === null || $val === '' || !is_scalar($val) || is_bool($val)) {
        return 0.0;
    }
    $rawStr = trim((string) $val);
    $hasPctSign = str_contains($rawStr, '%');
    $num = sc_parse_sheet_num($val);
    if ($num === null || $num <= 0) {
        return 0.0;
    }
    if ($hasPctSign) {
        return min(0.95, $num / 100.0);
    }
    $frac = $num > 1.0 ? ($num / 100.0) : $num;
    return min(0.95, max(0.0, $frac));
}

/**
 * Parse raw CSV text from `01_Master_Prices_EUR` (Published-to-Web CSV fallback) into normalized state.
 *
 * @return array<string,mixed>|null
 */
function sc_parse_price_sheet_csv(string $csvText): ?array
{
    $lines = preg_split('/\r\n|\n|\r/', ltrim($csvText, "\xEF\xBB\xBF"));
    if (!is_array($lines) || count($lines) < 7) {
        return null;
    }
    $grid = array_map(static fn(string $ln): array => str_getcsv($ln, ',', '"', ''), $lines);
    $row3 = $grid[2] ?? [];
    $row4 = $grid[3] ?? [];

    $payload = [
        'synced_at'  => gmdate('c'),
        'source'     => 'csv_pull',
        'global'     => [
            'discount_pct'   => $row3[1] ?? 0,
            'activate'       => strtoupper(trim((string) ($row3[3] ?? 'AUTO'))),
            'include_addons' => strtoupper(trim((string) ($row3[5] ?? 'NO'))),
            'promo_label'    => trim((string) ($row3[7] ?? '')),
        ],
        'categories' => [
            'dive-packages' => $row4[2] ?? 0,
            'padi-courses'  => $row4[4] ?? 0,
            'offers'        => $row4[6] ?? 0,
            'snorkeling'    => $row4[8] ?? 0,
        ],
        'items'      => [],
    ];

    for ($r = 6, $n = count($grid); $r < $n; $r++) {
        $row = $grid[$r];
        $id = trim((string) ($row[0] ?? ''));
        if ($id === '' || !preg_match('/^[a-zA-Z0-9_\-]{1,64}$/', $id)) {
            continue;
        }
        $payload['items'][$id] = [
            'standard_eur'       => $row[7] ?? '',
            'activate_discount'  => strtoupper(trim((string) ($row[8] ?? 'AUTO'))),
            'discount_price_eur' => $row[9] ?? '',
            'discount_pct'       => $row[10] ?? '',
            'child_price_eur'    => $row[11] ?? '',
            'bundle_save_eur'    => $row[12] ?? '',
        ];
    }

    return count($payload['items']) >= 10 ? sc_normalize_live_price_payload($payload) : null;
}

/**
 * Normalize and validate an incoming webhook or CSV payload before persisting to disk.
 *
 * @param array<string,mixed> $raw
 * @return array<string,mixed>
 */
function sc_normalize_live_price_payload(array $raw): array
{
    $globalRaw = is_array($raw['global'] ?? null) ? $raw['global'] : [];
    $catsRaw   = is_array($raw['categories'] ?? null) ? $raw['categories'] : [];
    $itemsRaw  = is_array($raw['items'] ?? null) ? $raw['items'] : [];

    $rawGlobalAct = $globalRaw['activate'] ?? 'AUTO';
    $globalAct = is_scalar($rawGlobalAct) && !is_bool($rawGlobalAct)
        ? strtoupper(trim((string) $rawGlobalAct))
        : 'AUTO';
    if (!in_array($globalAct, ['AUTO', 'YES', 'NO'], true)) {
        $globalAct = 'AUTO';
    }
    $rawIncAddons = $globalRaw['include_addons'] ?? 'NO';
    $incAddons = ($rawIncAddons === true)
        || (is_scalar($rawIncAddons) && !is_bool($rawIncAddons) && in_array(strtoupper(trim((string) $rawIncAddons)), ['YES', 'TRUE', '1'], true));
    $globalPct = ($globalAct === 'NO') ? 0.0 : sc_parse_sheet_pct($globalRaw['discount_pct'] ?? 0);

    $normCats = [];
    foreach (['dive-packages', 'padi-courses', 'offers', 'snorkeling'] as $ck) {
        $normCats[$ck] = sc_parse_sheet_pct($catsRaw[$ck] ?? 0);
    }

    $normItems = [];
    foreach ($itemsRaw as $id => $row) {
        $cleanId = is_scalar($id) && !is_bool($id) ? trim((string) $id) : '';
        if ($cleanId === '' || !preg_match('/^[a-zA-Z0-9_\-]{1,64}$/', $cleanId) || !is_array($row)) {
            continue;
        }
        $rawAct = $row['activate_discount'] ?? 'AUTO';
        $act = is_scalar($rawAct) && !is_bool($rawAct) ? strtoupper(trim((string) $rawAct)) : 'AUTO';
        if (!in_array($act, ['AUTO', 'YES', 'NO'], true)) {
            $act = 'AUTO';
        }
        $std   = sc_parse_sheet_num($row['standard_eur'] ?? null);
        $discP = sc_parse_sheet_num($row['discount_price_eur'] ?? null);
        $discK = sc_parse_sheet_pct($row['discount_pct'] ?? 0);
        $child = sc_parse_sheet_num($row['child_price_eur'] ?? null);
        $bSave = sc_parse_sheet_num($row['bundle_save_eur'] ?? null);

        $normItems[$cleanId] = [
            'standard_eur'       => ($std !== null && round($std, 2) >= 0.01) ? round($std, 2) : null,
            'activate_discount'  => $act,
            'discount_price_eur' => ($discP !== null && round($discP, 2) >= 0.01) ? round($discP, 2) : null,
            'discount_pct'       => $discK,
            'child_price_eur'    => ($child !== null && round($child, 2) >= 0.01) ? round($child, 2) : null,
            'bundle_save_eur'    => ($bSave !== null && round($bSave, 2) >= 0.01) ? round($bSave, 2) : null,
        ];
    }

    $rawSheetId = $raw['sheet_id'] ?? (defined('PRICE_SHEET_ID') ? PRICE_SHEET_ID : '');
    $rawPromoLabel = $globalRaw['promo_label'] ?? '';

    return [
        'sheet_id'   => is_scalar($rawSheetId) && !is_bool($rawSheetId) ? trim((string) $rawSheetId) : '',
        'synced_at'  => gmdate('c'),
        'global'     => [
            'discount_pct'   => $globalPct,
            'activate'       => $globalAct,
            'include_addons' => $incAddons,
            'promo_label'    => is_scalar($rawPromoLabel) && !is_bool($rawPromoLabel) ? substr(trim((string) $rawPromoLabel), 0, 80) : '',
        ],
        'categories' => $normCats,
        'items'      => $normItems,
    ];
}

/**
 * Atomically write normalized live prices JSON to `storage/live_prices.json`.
 *
 * @param array<string,mixed> $normalized
 */
function sc_save_live_prices(array $normalized): bool
{
    $path = sc_live_prices_path();
    $dir  = dirname($path);
    if (!is_dir($dir) && !@mkdir($dir, 0750, true)) {
        return false;
    }
    $json = json_encode($normalized, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($json)) {
        return false;
    }
    $tmp = $path . '.tmp.' . getmypid() . '.' . bin2hex(random_bytes(4));
    if (@file_put_contents($tmp, $json . "\n", LOCK_EX) === false) {
        return false;
    }
    if (!@rename($tmp, $path)) {
        @unlink($tmp);
        return false;
    }
    $GLOBALS['SC_LIVE_PRICES_MEMO'] = $normalized;
    return true;
}

/**
 * Load normalized live price overrides from `storage/live_prices.json` (with optional CSV pull refresh).
 *
 * @return array<string,mixed>|null
 */
function sc_load_live_prices(): ?array
{
    if (array_key_exists('SC_LIVE_PRICES_MEMO', $GLOBALS)) {
        return $GLOBALS['SC_LIVE_PRICES_MEMO'];
    }

    $path = sc_live_prices_path();
    $csvUrl = defined('PRICE_SHEET_CSV_URL') ? PRICE_SHEET_CSV_URL : '';
    $ttl = defined('PRICE_SHEET_PULL_TTL') ? max(1, PRICE_SHEET_PULL_TTL) : 5;
    $forceRefresh = isset($_GET['refresh_prices']) && $_GET['refresh_prices'] === '1';
    // Admin/offline contexts (`/admin`, `core.dashboard`, `docs/admin_passwd.php`) must stay 100% offline: cache only
    $adminRaw = defined('SC_CMS_ADMIN_RAW') && SC_CMS_ADMIN_RAW === true;

    if (!$adminRaw && $csvUrl !== '' && str_starts_with($csvUrl, 'https://docs.google.com/spreadsheets/')) {
        $stale = !is_file($path) || $forceRefresh || ((time() - (int) @filemtime($path)) >= $ttl);
        if ($stale && function_exists('curl_init')) {
            $ch = curl_init($csvUrl);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS      => 3,
                CURLOPT_TIMEOUT_MS     => 1600,
                CURLOPT_CONNECTTIMEOUT_MS => 900,
            ]);
            $csvRaw = curl_exec($ch);
            $code   = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if (is_string($csvRaw) && $code === 200 && $csvRaw !== '') {
                $parsed = sc_parse_price_sheet_csv($csvRaw);
                if ($parsed !== null) {
                    sc_save_live_prices($parsed);
                    return $parsed;
                }
            }
        }
    }

    if (!is_file($path)) {
        return $GLOBALS['SC_LIVE_PRICES_MEMO'] = null;
    }

    $raw = @file_get_contents($path);
    if (!is_string($raw) || $raw === '') {
        return $GLOBALS['SC_LIVE_PRICES_MEMO'] = null;
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded) || empty($decoded['items']) || !is_array($decoded['items'])) {
        return $GLOBALS['SC_LIVE_PRICES_MEMO'] = null;
    }

    return $GLOBALS['SC_LIVE_PRICES_MEMO'] = $decoded;
}

/**
 * Format numeric EUR cleanly as int when whole (400) or 2-decimal float when fractional (349.5).
 */
function sc_clean_eur_val(float $v): int|float
{
    $r = round($v, 2);
    return (abs($r - round($r)) < 0.001) ? (int) round($r) : $r;
}

/**
 * Overlay a single normalized `live_prices.json` item entry (`$ov`) + category/global
 * sheet discount rules onto a single catalog item `$it`.
 *
 * @param array<string,mixed> $it
 * @param array<string,mixed> $ov
 * @return array<string,mixed>
 */
function sc_apply_live_price_to_item(
    array $it,
    array $ov,
    float $catPct = 0.0,
    float $globalPct = 0.0,
    string $globalAct = 'AUTO',
    bool $incAddons = false
): array {
    $id = is_scalar($it['id'] ?? null) && !is_bool($it['id']) ? (string) $it['id'] : '';
    static $insBaseline = ['ins-3' => 15.0, 'ins-7' => 25.0, 'ins-10' => 35.0, 'ins-14' => 45.0];

    // 1. Base / Standard EUR price (preserve baseline EUR for ins-3/7/10/14 when Sheet cell is blank/"On request")
    $baseEur = $ov['standard_eur'] ?? ($insBaseline[$id] ?? null);
    if ($baseEur === null || !is_numeric($baseEur) || is_bool($baseEur) || !is_finite((float) $baseEur) || (float) $baseEur <= 0) {
        $it['price'] = isset($insBaseline[$id]) ? sc_clean_eur_val($insBaseline[$id]) : null;
        unset($it['regular_price'], $it['discount_pct'], $it['save']);
        return $it;
    }
    $baseFloat = (float) $baseEur;

    // Recover underlying bundle save without double-counting any previously applied discount diff
    $prevDiscDiff = (!empty($it['regular_price']) && isset($it['price']) && is_numeric($it['price']) && is_numeric($it['regular_price']) && (float) $it['regular_price'] > (float) $it['price'])
        ? ((float) $it['regular_price'] - (float) $it['price'])
        : 0.0;
    $fallbackBundleSave = (isset($it['save']) && is_numeric($it['save']))
        ? max(0.0, round((float) $it['save'] - $prevDiscDiff, 2))
        : 0.0;
    $baseBundleSave = isset($ov['bundle_save_eur']) && is_numeric($ov['bundle_save_eur'])
        ? (float) $ov['bundle_save_eur']
        : $fallbackBundleSave;

    // Determine if item is an add-on / rental / fee
    $isAddon = ($id === 'dive-extra' || $id === 'padi-cert-fee'
        || str_starts_with($id, 'eq-') || str_starts_with($id, 'fee-') || str_starts_with($id, 'ins-'));

    // 2. Resolve active discount hierarchy
    $rawAct = $ov['activate_discount'] ?? 'AUTO';
    $act = is_scalar($rawAct) && !is_bool($rawAct) ? strtoupper(trim((string) $rawAct)) : 'AUTO';
    $finalFloat = $baseFloat;
    $appliedPct = 0.0;

    if ($act !== 'NO' && $baseFloat > 0) {
        $manualSale = isset($ov['discount_price_eur']) && is_numeric($ov['discount_price_eur'])
            ? (float) $ov['discount_price_eur']
            : null;
        $itemPct = isset($ov['discount_pct']) && is_numeric($ov['discount_pct']) ? (float) $ov['discount_pct'] : 0.0;

        if ($manualSale !== null && $manualSale > 0 && $manualSale < $baseFloat) {
            $finalFloat = $manualSale;
            $appliedPct = ($baseFloat - $finalFloat) / $baseFloat;
        } elseif ($itemPct > 0.0) {
            $finalFloat = round($baseFloat * (1.0 - $itemPct));
            $appliedPct = $itemPct;
        } elseif ($catPct > 0.0) {
            $finalFloat = round($baseFloat * (1.0 - $catPct));
            $appliedPct = $catPct;
        } elseif ($globalPct > 0.0 && $globalAct !== 'NO' && (!$isAddon || $incAddons)) {
            $finalFloat = round($baseFloat * (1.0 - $globalPct));
            $appliedPct = $globalPct;
        }
    }

    $finalFloat = max(1.0, $finalFloat);
    $it['price'] = sc_clean_eur_val($finalFloat);

    if ($finalFloat < ($baseFloat - 0.009)) {
        $diff = $baseFloat - $finalFloat;
        $it['regular_price'] = sc_clean_eur_val($baseFloat);
        $it['discount_pct']  = max(1, (int) round(($diff / $baseFloat) * 100));
        $it['save']          = sc_clean_eur_val($baseBundleSave + $diff);
    } else {
        unset($it['regular_price'], $it['discount_pct']);
        if ($baseBundleSave > 0) {
            $it['save'] = sc_clean_eur_val($baseBundleSave);
        } else {
            unset($it['save']);
        }
    }

    // 3. Optional Child EUR price (scales by applied percentage if no manual child override)
    if (isset($ov['child_price_eur']) && is_numeric($ov['child_price_eur']) && !is_bool($ov['child_price_eur']) && is_finite((float) $ov['child_price_eur']) && (float) $ov['child_price_eur'] > 0) {
        $childBase = (float) $ov['child_price_eur'];
        $childFinal = ($appliedPct > 0.0 && $finalFloat < $baseFloat)
            ? max(1.0, round($childBase * (1.0 - $appliedPct)))
            : $childBase;
        $it['child_price'] = sc_clean_eur_val($childFinal);
    }

    return $it;
}

/**
 * Overlay live Google Sheet EUR prices & discounts onto the master catalog structure.
 */
function sc_apply_live_prices(array $catalog): array
{
    if (!empty($GLOBALS['SC_RAW_BASELINE_CATALOG_READ'])) {
        return $catalog;
    }
    $live = sc_load_live_prices();
    if ($live === null) {
        return $catalog;
    }

    $globalPct    = isset($live['global']['discount_pct']) && is_numeric($live['global']['discount_pct']) ? (float) $live['global']['discount_pct'] : 0.0;
    $rawGlobalAct = $live['global']['activate'] ?? 'AUTO';
    $globalAct    = is_scalar($rawGlobalAct) && !is_bool($rawGlobalAct) ? strtoupper(trim((string) $rawGlobalAct)) : 'AUTO';
    $incAddons    = !empty($live['global']['include_addons']);
    $catPcts      = is_array($live['categories'] ?? null) ? $live['categories'] : [];
    $itemOverrides = is_array($live['items'] ?? null) ? $live['items'] : [];

    foreach ($catalog as $catKey => &$cat) {
        $catPct = isset($catPcts[$catKey]) && is_numeric($catPcts[$catKey]) ? (float) $catPcts[$catKey] : 0.0;
        foreach ($cat['groups'] as &$g) {
            foreach ($g['items'] as &$it) {
                $id = is_scalar($it['id'] ?? null) && !is_bool($it['id']) ? (string) $it['id'] : '';
                if ($id === '' || !isset($itemOverrides[$id]) || !is_array($itemOverrides[$id])) {
                    continue;
                }
                $it = sc_apply_live_price_to_item($it, $itemOverrides[$id], $catPct, $globalPct, $globalAct, $incAddons);
            }
        }
    }
    unset($cat, $g, $it);

    return $catalog;
}
