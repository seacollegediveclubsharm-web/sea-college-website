<?php
/**
 * Sea College Dive Club — Admin CMS API Module: Catalog & Pricing Manager (`catalog.*`).
 *
 * Handles 8-language (`en, ru, it, pl, de, fr, ar, zh`) CRUD, hide/show, duplication,
 * group reordering, EUR standard/discount/on-request pricing, category/global batch
 * discounts, Master EUR Sheet (`storage/live_prices.json`) synchronization (preserving
 * `ins-3/7/10/14` baselines), and per-item `items_seo` (H1, meta, AEO, overview, specs,
 * steps, inclusions, exclusions, ideal_for, per-trip FAQs, and related item IDs).
 */
declare(strict_types=1);

require_once ROOT_DIR . '/includes/components.php';
require_once ROOT_DIR . '/includes/i18n_data.php';
require_once ROOT_DIR . '/includes/live_prices.php';

/**
 * Strip `<script>...</script>` blocks, HTML tags, and control bytes from text.
 */
function sc_cat_clean_text(mixed $raw): string
{
    if (!is_scalar($raw) || is_bool($raw)) {
        return '';
    }
    $s = str_replace("\0", '', (string) $raw);
    return trim($s);
}

/**
 * Sanitize a catalog item ID (`^[a-z0-9][a-z0-9_\-]{0,63}$`), stripping script/HTML payloads first.
 */
function sc_cat_sanitize_id(mixed $raw): string
{
    if (!is_scalar($raw) || is_bool($raw)) {
        return '';
    }
    $s = (string) preg_replace('#<script\b[^>]*>.*?</script>#is', '', (string) $raw);
    $s = strip_tags($s);
    $s = strtolower((string) preg_replace('/[^a-zA-Z0-9_\-]+/', '-', $s));
    $s = (string) preg_replace('/-+/', '-', $s);
    $s = trim($s, '-_');
    return substr($s, 0, 64);
}

/**
 * Sanitize a URL slug (`^[a-z0-9][a-z0-9\-]{0,95}$`), stripping `<script>` blocks & HTML tags completely.
 */
function sc_cat_sanitize_slug(mixed $raw, string $fallback = ''): string
{
    $src = is_scalar($raw) && !is_bool($raw) ? (string) $raw : '';
    $s = (string) preg_replace('#<script\b[^>]*>.*?</script>#is', '', $src);
    $s = (string) preg_replace('#<style\b[^>]*>.*?</style>#is', '', $s);
    $s = strip_tags($s);
    $s = strtolower((string) preg_replace('/[^a-z0-9]+/i', '-', $s));
    $s = (string) preg_replace('/-+/', '-', $s);
    $s = trim($s, '-');
    if ($s === '' && $fallback !== '') {
        $fb = (string) preg_replace('#<script\b[^>]*>.*?</script>#is', '', $fallback);
        $fb = strip_tags($fb);
        $s = trim((string) preg_replace('/-+/', '-', strtolower((string) preg_replace('/[^a-z0-9]+/i', '-', $fb))), '-');
    }
    return substr($s, 0, 96);
}

/**
 * Validate a finite EUR numeric input (rejects booleans, arrays, negative numbers, NaN/INF/`1e400`, and > 1,000,000).
 */
function sc_cat_validate_eur(mixed $val, string $fieldLabel, bool $allowZero = false): ?float
{
    if ($val === null || $val === '') {
        return null;
    }
    if (is_bool($val) || is_array($val) || is_object($val)) {
        sc_admin_error("Invalid value for {$fieldLabel}.", 400);
    }
    if (is_int($val) || is_float($val)) {
        $f = (float) $val;
        if (!is_finite($f)) {
            sc_admin_error("{$fieldLabel} must be a finite number.", 400);
        }
    } else {
        $s = trim((string) $val);
        if ($s === '' || strcasecmp($s, 'on request') === 0 || $s === '—') {
            return null;
        }
        $norm = str_replace(',', '.', $s);
        $norm = (string) preg_replace('/(?:EUR|USD|GBP|EGP|[\s\x{00A0}€$£])/iu', '', $norm);
        if ($norm === '' || !is_numeric($norm)) {
            sc_admin_error("Invalid numeric format for {$fieldLabel}.", 400);
        }
        $f = (float) $norm;
        if (!is_finite($f)) {
            sc_admin_error("{$fieldLabel} exceeds finite numeric range.", 400);
        }
    }

    if ($f < 0.0) {
        sc_admin_error("{$fieldLabel} cannot be negative.", 400);
    }
    if ($f > 1000000.0) {
        sc_admin_error("{$fieldLabel} exceeds maximum allowed EUR amount (€1,000,000).", 400);
    }
    if (!$allowZero && $f == 0.0) {
        return 0.0;
    }
    return round($f, 2);
}

/**
 * Validate a discount percentage input (accepts `0`, `10`, `"10%"`, `0.10`), returning percentage in `[0.0, 95.0]`.
 */
function sc_cat_validate_pct(mixed $val, string $fieldLabel = 'Discount %'): float
{
    if ($val === null || $val === '') {
        return 0.0;
    }
    if (is_bool($val) || is_array($val) || is_object($val)) {
        sc_admin_error("Invalid value for {$fieldLabel}.", 400);
    }
    $rawStr = trim((string) $val);
    if ($rawStr === '') {
        return 0.0;
    }
    $hasPctSign = str_contains($rawStr, '%');
    $clean = str_replace(['%', ',', ' '], ['', '.', ''], $rawStr);
    if (!is_numeric($clean)) {
        sc_admin_error("Invalid numeric format for {$fieldLabel}.", 400);
    }
    $f = (float) $clean;
    if (!is_finite($f)) {
        sc_admin_error("{$fieldLabel} must be a finite number.", 400);
    }
    if ($f < 0.0) {
        sc_admin_error("{$fieldLabel} cannot be negative.", 400);
    }
    if ($f == 0.0) {
        return 0.0;
    }
    $pct = (!$hasPctSign && $f > 0.0 && $f < 1.0) ? ($f * 100.0) : $f;
    if ($pct > 95.0) {
        sc_admin_error("{$fieldLabel} cannot exceed 95%.", 400);
    }
    return round($pct, 2);
}

/**
 * Load baseline static i18n catalog dictionaries (`ru, it, pl, de, fr, zh`) so Admin UI
 * and item duplication always have full 8-language values.
 *
 * @return array<string,array<string,mixed>>
 */
function sc_cat_load_static_i18n_maps(): array
{
    static $cache = null;
    if (is_array($cache)) {
        return $cache;
    }
    $cache = [];
    foreach (['ru', 'it', 'pl', 'de', 'fr', 'zh'] as $lg) {
        $f = ROOT_DIR . '/data/i18n/' . $lg . '/catalog.php';
        if (is_file($f)) {
            $loaded = require $f;
            if (is_array($loaded)) {
                $cache[$lg] = $loaded;
            }
        }
    }
    return $cache;
}

/**
 * Build full raw Admin catalog view (including `hidden` items, 8-language `i18n` & `badge`,
 * pricing breakdown, categories/groups tree, `group_orders`, and batch discount settings).
 *
 * @return array<string,mixed>
 */
function sc_cat_collect_admin_state(): array
{
    $catalog = require ROOT_DIR . '/data/catalog.php';
    $cms = sc_cms_get('catalog', []);
    $cmsItems = is_array($cms['items'] ?? null) ? $cms['items'] : [];
    $groupOrders = is_array($cms['group_orders'] ?? null) ? $cms['group_orders'] : [];
    $live = sc_load_live_prices() ?? [];
    $liveItems = is_array($live['items'] ?? null) ? $live['items'] : [];
    $staticI18n = sc_cat_load_static_i18n_maps();
    $arDurMap = function_exists('sc_ar_duration_map') ? sc_ar_duration_map() : [];
    $langs = sc_cms_supported_langs();
    $insBaseline = ['ins-3' => 15.0, 'ins-7' => 25.0, 'ins-10' => 35.0, 'ins-14' => 45.0];

    $categoriesOut = [];
    $flatItems = [];

    foreach ($catalog as $catKey => $cat) {
        if (!is_array($cat)) {
            continue;
        }
        $catLabels = [];
        foreach ($langs as $lg) {
            if ($lg === 'en' || $lg === 'ar') {
                $catLabels[$lg] = sc_cms_str($cat['label'][$lg] ?? ($cat['label']['en'] ?? $catKey));
            } else {
                $catLabels[$lg] = sc_cms_str(
                    $cat['label'][$lg]
                    ?? ($staticI18n[$lg]['categories'][$catKey]['label'] ?? ($cat['label']['en'] ?? $catKey))
                );
            }
        }

        $groupsOut = [];
        foreach (($cat['groups'] ?? []) as $grp) {
            if (!is_array($grp)) {
                continue;
            }
            $gid = sc_cms_str($grp['id'] ?? '');
            $grpTitles = [];
            foreach ($langs as $lg) {
                if ($lg === 'en' || $lg === 'ar') {
                    $grpTitles[$lg] = sc_cms_str($grp['title'][$lg] ?? ($grp['title']['en'] ?? $gid));
                } else {
                    $grpTitles[$lg] = sc_cms_str(
                        $grp['title'][$lg]
                        ?? ($staticI18n[$lg]['groups'][$gid] ?? ($grp['title']['en'] ?? $gid))
                    );
                }
            }

            $grpItemIds = [];
            foreach (($grp['items'] ?? []) as $idx => $it) {
                if (!is_array($it)) {
                    continue;
                }
                $id = sc_cms_str($it['id'] ?? '');
                if ($id === '') {
                    continue;
                }
                $grpItemIds[] = $id;
                $ov = is_array($cmsItems[$id] ?? null) ? $cmsItems[$id] : [];
                $lv = is_array($liveItems[$id] ?? null) ? $liveItems[$id] : [];

                // Resolve 8-language name / desc / duration
                $i18n = [];
                $enName = sc_cms_str($it['name'] ?? $id);
                $enDesc = sc_cms_str($it['desc'] ?? '');
                $enDur  = sc_cms_str($it['duration'] ?? '');
                foreach ($langs as $lg) {
                    if ($lg === 'en') {
                        $i18n['en'] = [
                            'name'     => $enName,
                            'desc'     => $enDesc,
                            'duration' => $enDur,
                        ];
                    } elseif ($lg === 'ar') {
                        $arDur = sc_cms_str($it['duration_ar'] ?? ($arDurMap[$enDur] ?? ''));
                        $i18n['ar'] = [
                            'name'     => sc_cms_str($it['name_ar'] ?? ''),
                            'desc'     => sc_cms_str($it['desc_ar'] ?? ''),
                            'duration' => $arDur,
                        ];
                    } else {
                        $stIt = $staticI18n[$lg]['items'][$id] ?? [];
                        $stDurMap = $staticI18n[$lg]['durations'] ?? [];
                        $i18n[$lg] = [
                            'name'     => sc_cms_str($it['name_' . $lg] ?? ($stIt['name'] ?? '')),
                            'desc'     => sc_cms_str($it['desc_' . $lg] ?? ($stIt['desc'] ?? '')),
                            'duration' => sc_cms_str($it['duration_' . $lg] ?? ($stIt['duration'] ?? ($stDurMap[$enDur] ?? ''))),
                        ];
                    }
                }

                // Resolve 8-language custom badge map
                $badgeMap = array_fill_keys($langs, '');
                $rawBadge = $ov['badge'] ?? ($it['badge'] ?? null);
                if (is_array($rawBadge)) {
                    foreach ($langs as $lg) {
                        if (isset($rawBadge[$lg]) && is_scalar($rawBadge[$lg]) && !is_bool($rawBadge[$lg])) {
                            $badgeMap[$lg] = trim((string) $rawBadge[$lg]);
                        }
                    }
                } elseif (is_string($rawBadge) && trim($rawBadge) !== '') {
                    $badgeMap['en'] = trim($rawBadge);
                }

                $curPrice = $it['price'] ?? null;
                $isOnReq = ($curPrice === null && !isset($insBaseline[$id]));
                $stdEur = $ov['standard_eur']
                    ?? $it['regular_price']
                    ?? $lv['standard_eur']
                    ?? $curPrice;
                $discEur = $ov['discount_price_eur']
                    ?? ((isset($it['regular_price']) && $curPrice !== null && (float) $curPrice < (float) $it['regular_price']) ? $curPrice : ($lv['discount_price_eur'] ?? null));
                $discPct = isset($ov['discount_pct']) && is_numeric($ov['discount_pct'])
                    ? (float) $ov['discount_pct']
                    : (isset($it['discount_pct']) && is_numeric($it['discount_pct']) ? (float) $it['discount_pct'] : 0.0);
                $actDisc = sc_cms_str($ov['activate_discount'] ?? ($lv['activate_discount'] ?? 'AUTO'), 'AUTO');

                $flatItems[] = [
                    'id'                 => $id,
                    'category'           => $catKey,
                    'category_label'     => $catLabels['en'],
                    'group'              => $gid,
                    'group_title'        => $grpTitles['en'],
                    'section'            => sc_cms_str($it['section'] ?? 'tours', 'tours'),
                    'slug'               => sc_cms_str($it['slug'] ?? ''),
                    'is_custom'          => !empty($it['is_custom']),
                    'is_standalone'      => function_exists('sc_is_catalog_item') ? sc_is_catalog_item($it) : !empty($it['slug']),
                    'hidden'             => !empty($it['hidden']),
                    'popular'            => !empty($it['popular']),
                    'sort_order'         => isset($it['sort_order']) ? (int) $it['sort_order'] : $idx,
                    'price'              => $curPrice,
                    'regular_price'      => $it['regular_price'] ?? null,
                    'standard_eur'       => $isOnReq ? null : (is_numeric($stdEur) ? sc_clean_eur_val((float) $stdEur) : null),
                    'discount_price_eur' => (!$isOnReq && is_numeric($discEur) && (float) $discEur > 0) ? sc_clean_eur_val((float) $discEur) : null,
                    'discount_pct'       => $isOnReq ? 0 : round($discPct, 2),
                    'activate_discount'  => in_array(strtoupper($actDisc), ['AUTO', 'YES', 'NO'], true) ? strtoupper($actDisc) : 'AUTO',
                    'price_on_request'   => $isOnReq,
                    'save'               => $it['save'] ?? null,
                    'child_price'        => $it['child_price'] ?? null,
                    'unit'               => sc_cms_str($it['unit'] ?? ''),
                    'img'                => sc_cms_str($it['img'] ?? 'hero.jpg'),
                    'img_url'            => '/assets/images/' . ltrim(sc_cms_norm_catalog_img(sc_cms_str($it['img'] ?? 'hero.jpg')), '/'),
                    'badge'              => $badgeMap,
                    'i18n'               => $i18n,
                    'has_cms_override'   => isset($cmsItems[$id]),
                ];
            }

            $groupsOut[] = [
                'id'       => $gid,
                'key'      => $catKey . ':' . $gid,
                'title'    => $grpTitles,
                'item_ids' => $grpItemIds,
            ];
        }

        $categoriesOut[] = [
            'id'       => $catKey,
            'hub_slug' => sc_cms_str($cat['hub_slug'] ?? ''),
            'icon'     => sc_cms_str($cat['icon'] ?? '🤿'),
            'label'    => $catLabels,
            'groups'   => $groupsOut,
        ];
    }

    $globalDisc = is_array($cms['global_discount'] ?? null)
        ? $cms['global_discount']
        : (is_array($live['global'] ?? null) ? $live['global'] : []);
    $catDiscs = is_array($cms['category_discounts'] ?? null)
        ? $cms['category_discounts']
        : (is_array($live['categories'] ?? null) ? $live['categories'] : []);

    $normCatDiscs = [];
    foreach (['dive-packages', 'padi-courses', 'offers', 'snorkeling'] as $ck) {
        $rawC = $catDiscs[$ck] ?? 0;
        $numC = is_numeric($rawC) ? (float) $rawC : 0.0;
        $normCatDiscs[$ck] = ($numC > 0.0 && $numC < 1.0) ? round($numC * 100.0, 2) : round($numC, 2);
    }
    $rawGPct = $globalDisc['discount_pct'] ?? 0;
    $numGPct = is_numeric($rawGPct) ? (float) $rawGPct : 0.0;

    return [
        'categories'         => $categoriesOut,
        'items'              => $flatItems,
        'group_orders'       => $groupOrders,
        'global_discount'    => [
            'discount_pct'   => ($numGPct > 0.0 && $numGPct < 1.0) ? round($numGPct * 100.0, 2) : round($numGPct, 2),
            'activate'       => strtoupper(sc_cms_str($globalDisc['activate'] ?? 'AUTO', 'AUTO')),
            'include_addons' => !empty($globalDisc['include_addons']),
            'promo_label'    => sc_cms_str($globalDisc['promo_label'] ?? ''),
        ],
        'category_discounts' => $normCatDiscs,
        'live_prices'        => [
            'synced'    => !empty($live['items']),
            'synced_at' => $live['synced_at'] ?? null,
            'sheet_id'  => defined('PRICE_SHEET_ID') ? PRICE_SHEET_ID : '1qFlbTo8EXccEZOt2zgmAP7bUjMVLJrPbSd9NqaVty4g',
        ],
    ];
}

/**
 * Resolve 8-language `items_seo` data (baseline + CMS override) for a specific item ID.
 *
 * @return array<string,mixed>
 */
function sc_cat_get_item_seo_data(string $itemId): array
{
    $langs = sc_cms_supported_langs();
    $cmsSeo = sc_cms_get('items_seo', []);
    $cmsItems = is_array($cmsSeo['items'] ?? null) ? $cmsSeo['items'] : $cmsSeo;
    $cmsEntry = is_array($cmsItems[$itemId] ?? null) ? $cmsItems[$itemId] : [];
    $cmsPerLang = is_array($cmsEntry['i18n'] ?? null) ? $cmsEntry['i18n'] : $cmsEntry;

    // Load baseline SEO entry
    $rawSeoAll = is_file(ROOT_DIR . '/data/items_seo.php') ? (require ROOT_DIR . '/data/items_seo.php') : ['items' => []];
    $baseSeo = is_array($rawSeoAll['items'][$itemId] ?? null) ? $rawSeoAll['items'][$itemId] : [];

    $related = isset($cmsEntry['related']) && is_array($cmsEntry['related'])
        ? sc_cms_str_list($cmsEntry['related'])
        : sc_cms_str_list($baseSeo['related'] ?? []);

    $i18nOut = [];
    foreach ($langs as $lg) {
        $ov = is_array($cmsPerLang[$lg] ?? null) ? $cmsPerLang[$lg] : [];

        // Extract baseline for EN/AR or `data/i18n/{lg}/items_seo.php`
        $stBlock = [];
        if ($lg !== 'en' && $lg !== 'ar') {
            $stFile = ROOT_DIR . '/data/i18n/' . $lg . '/items_seo.php';
            if (is_file($stFile)) {
                $loaded = require $stFile;
                if (is_array($loaded[$itemId] ?? null)) {
                    $stBlock = $loaded[$itemId];
                }
            }
        }

        $baseSpecs = [];
        if ($lg === 'en' || $lg === 'ar') {
            foreach (($baseSeo['specs'] ?? []) as $r) {
                if (!is_array($r)) {
                    continue;
                }
                if (count($r) >= 4) {
                    $baseSpecs[] = [sc_cms_str($lg === 'ar' ? ($r[1] ?? $r[0]) : $r[0]), sc_cms_str($lg === 'ar' ? ($r[3] ?? $r[2]) : $r[2])];
                } elseif (isset($r[0], $r[1])) {
                    $baseSpecs[] = [sc_cms_str($r[0]), sc_cms_str($r[1])];
                }
            }
        } elseif (is_array($stBlock['specs'] ?? null)) {
            foreach ($stBlock['specs'] as $r) {
                if (is_array($r)) {
                    $lbl = sc_cms_str($r['label'] ?? ($r[0] ?? ''));
                    $val = sc_cms_str($r['val'] ?? ($r[1] ?? ''));
                    if ($lbl !== '' || $val !== '') {
                        $baseSpecs[] = [$lbl, $val];
                    }
                }
            }
        }

        $baseSteps = [];
        if ($lg === 'en' || $lg === 'ar') {
            foreach (($baseSeo['steps'] ?? []) as $st) {
                if (!is_array($st)) {
                    continue;
                }
                if (count($st) >= 4) {
                    $baseSteps[] = [sc_cms_str($lg === 'ar' ? ($st[1] ?? $st[0]) : $st[0]), sc_cms_str($lg === 'ar' ? ($st[3] ?? $st[2]) : $st[2])];
                } elseif (isset($st[0], $st[1])) {
                    $baseSteps[] = [sc_cms_str($st[0]), sc_cms_str($st[1])];
                }
            }
        } elseif (is_array($stBlock['steps'] ?? null)) {
            foreach ($stBlock['steps'] as $st) {
                if (is_array($st)) {
                    $ttl = sc_cms_str($st['title'] ?? ($st[0] ?? ''));
                    $txt = sc_cms_str($st['text'] ?? ($st[1] ?? ''));
                    if ($ttl !== '' || $txt !== '') {
                        $baseSteps[] = [$ttl, $txt];
                    }
                }
            }
        }

        $baseFaqs = [];
        $rawBaseFaqs = ($lg === 'en' || $lg === 'ar') ? ($baseSeo['faqs'] ?? []) : ($stBlock['faqs'] ?? []);
        if (is_array($rawBaseFaqs)) {
            foreach ($rawBaseFaqs as $f) {
                if (!is_array($f)) {
                    continue;
                }
                if (isset($f['q'], $f['a'])) {
                    $q = is_array($f['q']) ? sc_cms_str($f['q'][$lg] ?? ($f['q']['en'] ?? '')) : sc_cms_str($f['q']);
                    $a = is_array($f['a']) ? sc_cms_str($f['a'][$lg] ?? ($f['a']['en'] ?? '')) : sc_cms_str($f['a']);
                } elseif (count($f) >= 4) {
                    $q = sc_cms_str($lg === 'ar' ? ($f[2] ?? $f[0]) : $f[0]);
                    $a = sc_cms_str($lg === 'ar' ? ($f[3] ?? $f[1]) : $f[1]);
                } else {
                    $q = sc_cms_str($f[0] ?? '');
                    $a = sc_cms_str($f[1] ?? '');
                }
                if ($q !== '' && $a !== '') {
                    $baseFaqs[] = ['q' => $q, 'a' => $a];
                }
            }
        }

        // Overlay CMS fields when present
        $pickScalar = static function (string $field) use ($ov, $baseSeo, $stBlock, $lg): string {
            if (isset($ov[$field]) && is_string($ov[$field]) && trim($ov[$field]) !== '') {
                return trim($ov[$field]);
            }
            if ($lg === 'en' || $lg === 'ar') {
                $b = $baseSeo[$field] ?? null;
                return is_array($b) ? sc_cms_str($b[$lg] ?? '') : ($lg === 'en' ? sc_cms_str($b) : '');
            }
            return sc_cms_str($stBlock[$field] ?? '');
        };

        $pickList = static function (string $field) use ($ov, $baseSeo, $stBlock, $lg): array {
            if (isset($ov[$field]) && is_array($ov[$field])) {
                return sc_cms_str_list($ov[$field]);
            }
            if ($lg === 'en' || $lg === 'ar') {
                $b = $baseSeo[$field][$lg] ?? [];
                return sc_cms_str_list($b);
            }
            return sc_cms_str_list($stBlock[$field] ?? []);
        };

        $specsOut = $baseSpecs;
        if (isset($ov['specs']) && is_array($ov['specs'])) {
            $specsOut = [];
            foreach ($ov['specs'] as $sp) {
                if (is_array($sp)) {
                    $l = trim(sc_cms_str($sp['label'] ?? ($sp[0] ?? '')));
                    $v = trim(sc_cms_str($sp['val'] ?? ($sp['value'] ?? ($sp[1] ?? ''))));
                    if ($l !== '' && $v !== '') {
                        $specsOut[] = [$l, $v];
                    }
                }
            }
        }

        $stepsOut = $baseSteps;
        if (isset($ov['steps']) && is_array($ov['steps'])) {
            $stepsOut = [];
            foreach ($ov['steps'] as $st) {
                if (is_array($st)) {
                    $t = trim(sc_cms_str($st['title'] ?? ($st[0] ?? '')));
                    $x = trim(sc_cms_str($st['text'] ?? ($st[1] ?? '')));
                    if ($t !== '' && $x !== '') {
                        $stepsOut[] = [$t, $x];
                    }
                }
            }
        }

        $faqsOut = $baseFaqs;
        $cmsFaqs = sc_cms_item_faqs_override($itemId, $lg);
        if ($cmsFaqs !== null) {
            $faqsOut = $cmsFaqs;
        }

        $i18nOut[$lg] = [
            'h1'         => $pickScalar('h1'),
            'meta_title' => $pickScalar('meta_title'),
            'meta_desc'  => $pickScalar('meta_desc'),
            'aeo_answer' => $pickScalar('aeo_answer'),
            'overview'   => $pickList('overview'),
            'specs'      => $specsOut,
            'steps'      => $stepsOut,
            'included'   => $pickList('included'),
            'excluded'   => $pickList('excluded'),
            'ideal_for'  => $pickList('ideal_for'),
            'faqs'       => $faqsOut,
        ];
    }

    return [
        'id'      => $itemId,
        'related' => $related,
        'i18n'    => $i18nOut,
    ];
}

/**
 * Persist per-item SEO (`items_seo.json`) fields cleanly across all 8 languages.
 *
 * @param array<string,mixed> $seoPayload
 */
function sc_cat_save_item_seo_payload(string $itemId, array $seoPayload): void
{
    $langs = sc_cms_supported_langs();
    $cmsSeo = sc_cms_get('items_seo', []);
    if (!isset($cmsSeo['items']) || !is_array($cmsSeo['items'])) {
        $existingRoot = $cmsSeo;
        unset($existingRoot['hubs']);
        $cmsSeo = [
            'items' => $existingRoot,
            'hubs'  => is_array($cmsSeo['hubs'] ?? null) ? $cmsSeo['hubs'] : [],
        ];
    }

    $entry = is_array($cmsSeo['items'][$itemId] ?? null) ? $cmsSeo['items'][$itemId] : [];
    $entryI18n = is_array($entry['i18n'] ?? null) ? $entry['i18n'] : [];

    // Related catalog item IDs
    if (array_key_exists('related', $seoPayload) && is_array($seoPayload['related'])) {
        $relOut = [];
        foreach ($seoPayload['related'] as $rid) {
            $cleanRid = sc_cat_sanitize_id($rid);
            if ($cleanRid !== '' && $cleanRid !== $itemId && !in_array($cleanRid, $relOut, true)) {
                $relOut[] = $cleanRid;
            }
        }
        $entry['related'] = $relOut;
    }

    // Support both lang-major (`i18n[lang][field]`) and field-major (`specs[lang]`, `faqs[lang]`, etc.)
    $incomingByLang = [];
    if (isset($seoPayload['i18n']) && is_array($seoPayload['i18n'])) {
        foreach ($langs as $lg) {
            if (isset($seoPayload['i18n'][$lg]) && is_array($seoPayload['i18n'][$lg])) {
                $incomingByLang[$lg] = $seoPayload['i18n'][$lg];
            }
        }
    }
    foreach ($langs as $lg) {
        if (isset($seoPayload[$lg]) && is_array($seoPayload[$lg])) {
            $incomingByLang[$lg] = array_merge($incomingByLang[$lg] ?? [], $seoPayload[$lg]);
        }
    }

    $seoFields = ['h1', 'meta_title', 'meta_desc', 'aeo_answer', 'overview', 'specs', 'steps', 'included', 'excluded', 'ideal_for', 'faqs'];
    foreach ($seoFields as $fn) {
        if (isset($seoPayload[$fn]) && is_array($seoPayload[$fn])) {
            // Check if keyed by language
            $hasLangKey = false;
            foreach ($langs as $lg) {
                if (array_key_exists($lg, $seoPayload[$fn])) {
                    $hasLangKey = true;
                    $incomingByLang[$lg][$fn] = $seoPayload[$fn][$lg];
                }
            }
            if (!$hasLangKey) {
                $targetLg = isset($seoPayload['lang']) && in_array($seoPayload['lang'], $langs, true) ? $seoPayload['lang'] : 'en';
                $incomingByLang[$targetLg][$fn] = $seoPayload[$fn];
            }
        }
    }

    foreach ($incomingByLang as $lg => $lb) {
        if (!in_array($lg, $langs, true) || !is_array($lb)) {
            continue;
        }
        $curLg = is_array($entryI18n[$lg] ?? null) ? $entryI18n[$lg] : [];

        foreach (['h1', 'meta_title', 'meta_desc', 'aeo_answer'] as $sf) {
            if (array_key_exists($sf, $lb)) {
                $val = sc_cat_clean_text($lb[$sf]);
                if ($val !== '') {
                    $curLg[$sf] = $val;
                } else {
                    unset($curLg[$sf]);
                }
            }
        }

        foreach (['overview', 'included', 'excluded', 'ideal_for'] as $lf) {
            if (array_key_exists($lf, $lb) && is_array($lb[$lf])) {
                $list = [];
                foreach ($lb[$lf] as $line) {
                    $cl = sc_cat_clean_text($line);
                    if ($cl !== '') {
                        $list[] = $cl;
                    }
                }
                if ($list !== []) {
                    $curLg[$lf] = $list;
                } else {
                    unset($curLg[$lf]);
                }
            }
        }

        if (array_key_exists('specs', $lb) && is_array($lb['specs'])) {
            $normSpecs = [];
            foreach ($lb['specs'] as $sp) {
                if (!is_array($sp)) {
                    continue;
                }
                $lbl = sc_cat_clean_text($sp['label'] ?? ($sp[0] ?? ''));
                $val = sc_cat_clean_text($sp['val'] ?? ($sp['value'] ?? ($sp[1] ?? '')));
                if ($lbl !== '' && $val !== '') {
                    $normSpecs[] = [$lbl, $val];
                }
            }
            if ($normSpecs !== []) {
                $curLg['specs'] = $normSpecs;
            } else {
                unset($curLg['specs']);
            }
        }

        if (array_key_exists('steps', $lb) && is_array($lb['steps'])) {
            $normSteps = [];
            foreach ($lb['steps'] as $st) {
                if (!is_array($st)) {
                    continue;
                }
                $ttl = sc_cat_clean_text($st['title'] ?? ($st[0] ?? ''));
                $txt = sc_cat_clean_text($st['text'] ?? ($st[1] ?? ''));
                if ($ttl !== '' && $txt !== '') {
                    $normSteps[] = [$ttl, $txt];
                }
            }
            if ($normSteps !== []) {
                $curLg['steps'] = $normSteps;
            } else {
                unset($curLg['steps']);
            }
        }

        if (array_key_exists('faqs', $lb) && is_array($lb['faqs'])) {
            $normFaqs = [];
            foreach ($lb['faqs'] as $fq) {
                if (!is_array($fq)) {
                    continue;
                }
                $q = sc_cat_clean_text($fq['q'] ?? ($fq[0] ?? ''));
                $a = sc_cat_clean_text($fq['a'] ?? ($fq[1] ?? ''));
                if ($q !== '' && $a !== '') {
                    $normFaqs[] = ['q' => $q, 'a' => $a];
                }
            }
            if ($normFaqs !== []) {
                $curLg['faqs'] = $normFaqs;
            } else {
                unset($curLg['faqs']);
            }
        }

        if ($curLg !== []) {
            $entryI18n[$lg] = $curLg;
        } else {
            unset($entryI18n[$lg]);
        }
    }

    $entry['i18n'] = $entryI18n;
    $cmsSeo['items'][$itemId] = $entry;

    if (!sc_cms_save('items_seo', $cmsSeo, "Updated SEO & FAQs for item '{$itemId}'")) {
        sc_admin_error('Failed to persist items_seo snapshot.', 500);
    }
}

/* =========================================================================
 * Dispatch `catalog.<subAction>`
 * ======================================================================= */

// 1. GET Read Actions
if (in_array($subAction, ['init', 'list', 'get', 'items'], true)) {
    sc_admin_require_method('GET');
    $itemIdParam = isset($params['id']) ? sc_cat_sanitize_id($params['id']) : '';
    if ($itemIdParam !== '' && $subAction === 'get') {
        $state = sc_cat_collect_admin_state();
        $found = null;
        foreach ($state['items'] as $itRow) {
            if ($itRow['id'] === $itemIdParam) {
                $found = $itRow;
                break;
            }
        }
        if ($found === null) {
            sc_admin_error("Catalog item '{$itemIdParam}' not found.", 404);
        }
        sc_admin_json([
            'item'       => $found,
            'seo'        => sc_cat_get_item_seo_data($itemIdParam),
            'categories' => $state['categories'],
        ]);
    }
    sc_admin_json(sc_cat_collect_admin_state());
}

if (in_array($subAction, ['get_item', 'get_item_seo', 'item_seo'], true)) {
    sc_admin_require_method('GET');
    $reqId = sc_cat_sanitize_id($params['id'] ?? ($params['item_id'] ?? ''));
    if ($reqId === '') {
        sc_admin_error('Missing valid catalog item ID.', 400);
    }
    $state = sc_cat_collect_admin_state();
    $found = null;
    foreach ($state['items'] as $itRow) {
        if ($itRow['id'] === $reqId) {
            $found = $itRow;
            break;
        }
    }
    sc_admin_json([
        'item' => $found,
        'seo'  => sc_cat_get_item_seo_data($reqId),
    ]);
}

// 2. POST Per-Item SEO Actions (`catalog.save_item_seo`, `catalog.save_seo`)
if (in_array($subAction, ['save_item_seo', 'save_seo'], true)) {
    sc_admin_require_method('POST');
    $rawId = $body['id'] ?? ($body['item_id'] ?? '');
    $itemId = sc_cat_sanitize_id($rawId);
    if ($itemId === '') {
        sc_admin_error('Missing or invalid catalog item ID.', 400);
    }
    $seoPayload = is_array($body['seo'] ?? null) ? array_merge($body, $body['seo']) : $body;
    sc_cat_save_item_seo_payload($itemId, $seoPayload);
    sc_admin_json([
        'id'  => $itemId,
        'seo' => sc_cat_get_item_seo_data($itemId),
    ]);
}

// 3. POST Item Create / Save / Update Actions
if (in_array($subAction, ['create_item', 'save_item', 'update_item', 'upsert_item', 'add_item', 'create', 'save', 'update'], true)) {
    sc_admin_require_method('POST');

    $in = $body;
    if (isset($body['item']) && is_array($body['item'])) {
        foreach ($body['item'] as $k => $v) {
            $in[$k] = $v;
        }
    }

    $langs = sc_cms_supported_langs();
    $insBaseline = ['ins-3' => 15.0, 'ins-7' => 25.0, 'ins-10' => 35.0, 'ins-14' => 45.0];

    // Resolve item ID (allow auto-deriving ID from English name/slug on create_item)
    $rawId = $in['id'] ?? ($body['id'] ?? ($body['item_id'] ?? ''));
    $itemId = sc_cat_sanitize_id($rawId);
    if ($itemId === '') {
        $candName = '';
        if (isset($in['i18n']['en']['name']) && is_scalar($in['i18n']['en']['name'])) {
            $candName = (string) $in['i18n']['en']['name'];
        } elseif (isset($in['name']) && is_scalar($in['name'])) {
            $candName = (string) $in['name'];
        } elseif (isset($in['slug']) && is_scalar($in['slug'])) {
            $candName = (string) $in['slug'];
        }
        $itemId = sc_cat_sanitize_id($candName);
    }
    if ($itemId === '') {
        sc_admin_error('A valid catalog item ID or English name is required.', 400);
    }

    // Load current catalog state & CMS overrides
    $rawCatalog = require ROOT_DIR . '/data/catalog.php';
    $baseLocated = null;
    foreach ($rawCatalog as $cKey => $cDef) {
        foreach (($cDef['groups'] ?? []) as $gDef) {
            foreach (($gDef['items'] ?? []) as $bIt) {
                if (($bIt['id'] ?? '') === $itemId) {
                    $baseLocated = [
                        'category' => $cKey,
                        'group'    => sc_cms_str($gDef['id'] ?? ''),
                        'item'     => $bIt,
                    ];
                    break 3;
                }
            }
        }
    }

    $cmsCatalog = sc_cms_get('catalog', []);
    if (!isset($cmsCatalog['items']) || !is_array($cmsCatalog['items'])) {
        $cmsCatalog['items'] = [];
    }
    $entry = is_array($cmsCatalog['items'][$itemId] ?? null) ? $cmsCatalog['items'][$itemId] : ['id' => $itemId];
    $entry['id'] = $itemId;
    unset($entry['deleted']);

    $isCustom = ($baseLocated === null) || !empty($entry['is_custom']) || !empty($in['is_custom']);
    if ($isCustom) {
        $entry['is_custom'] = true;
    }

    // Category, Group & Section
    $validCats = array_keys($rawCatalog);
    if (isset($in['category']) && is_string($in['category'])) {
        $reqCat = trim($in['category']);
        if (in_array($reqCat, $validCats, true)) {
            $entry['category'] = $reqCat;
        }
    } elseif ($isCustom && empty($entry['category'])) {
        $entry['category'] = $validCats[0] ?? 'dive-packages';
    }

    $effCat = sc_cms_str($entry['category'] ?? ($baseLocated['category'] ?? 'dive-packages'));
    if (isset($in['group']) && is_string($in['group']) && trim($in['group']) !== '') {
        $entry['group'] = sc_cat_sanitize_id($in['group']);
    } elseif ($isCustom && empty($entry['group'])) {
        $firstGrp = $rawCatalog[$effCat]['groups'][0]['id'] ?? 'intro-dives';
        $entry['group'] = sc_cms_str($firstGrp);
    }

    if (isset($in['section']) && is_string($in['section']) && in_array($in['section'], ['tours', 'courses'], true)) {
        $entry['section'] = $in['section'];
    } elseif ($isCustom && empty($entry['section'])) {
        $entry['section'] = in_array($effCat, ['padi-courses', 'offers'], true) ? 'courses' : 'tours';
    }

    // Visibility, Popular, Sort Order, Unit, Hero Image
    if (array_key_exists('hidden', $in)) {
        $entry['hidden'] = !empty($in['hidden']);
    }
    if (array_key_exists('popular', $in)) {
        $entry['popular'] = !empty($in['popular']);
    }
    if (isset($in['sort_order']) && is_numeric($in['sort_order'])) {
        $entry['sort_order'] = (int) $in['sort_order'];
    }
    if (array_key_exists('unit', $in)) {
        $entry['unit'] = $in['unit'] === null ? '' : sc_cat_clean_text($in['unit']);
    }
    if (isset($in['img']) && is_string($in['img']) && trim($in['img']) !== '') {
        $normImg = sc_cms_norm_catalog_img($in['img']);
        if ($normImg !== '') {
            $entry['img'] = $normImg;
        }
    }

    // 8-Language `i18n` (`name`, `desc`, `duration`)
    $curI18n = is_array($entry['i18n'] ?? null) ? $entry['i18n'] : [];
    if (isset($in['i18n']) && is_array($in['i18n'])) {
        foreach ($langs as $lg) {
            if (!isset($in['i18n'][$lg]) || !is_array($in['i18n'][$lg])) {
                continue;
            }
            if (!isset($curI18n[$lg]) || !is_array($curI18n[$lg])) {
                $curI18n[$lg] = [];
            }
            foreach (['name', 'desc', 'duration'] as $f) {
                if (array_key_exists($f, $in['i18n'][$lg])) {
                    $curI18n[$lg][$f] = sc_cat_clean_text($in['i18n'][$lg][$f]);
                }
            }
        }
    }
    foreach (['name', 'desc', 'duration'] as $topF) {
        if (isset($in[$topF])) {
            if (is_array($in[$topF])) {
                foreach ($langs as $lg) {
                    if (array_key_exists($lg, $in[$topF])) {
                        $curI18n[$lg][$topF] = sc_cat_clean_text($in[$topF][$lg]);
                    }
                }
            } elseif (is_scalar($in[$topF]) && !is_bool($in[$topF])) {
                $curI18n['en'][$topF] = sc_cat_clean_text($in[$topF]);
            }
        }
        foreach ($langs as $lg) {
            $flatKey = $topF . '_' . $lg;
            if (array_key_exists($flatKey, $in)) {
                $curI18n[$lg][$topF] = sc_cat_clean_text($in[$flatKey]);
            }
        }
    }
    if ($curI18n !== []) {
        $entry['i18n'] = $curI18n;
    }

    // Slug sanitization & validation (strips `<script>...</script>` & non-slug chars)
    $enNameFallback = sc_cms_str($entry['i18n']['en']['name'] ?? ($baseLocated['item']['name'] ?? $itemId), $itemId);
    if (array_key_exists('slug', $in)) {
        $rawSlug = $in['slug'];
        if ($rawSlug === null || (is_string($rawSlug) && trim($rawSlug) === '')) {
            if ($isCustom && empty($entry['slug'])) {
                $entry['slug'] = sc_cat_sanitize_slug($enNameFallback, $itemId) ?: $itemId;
            }
        } else {
            $cleanSlug = sc_cat_sanitize_slug($rawSlug, $enNameFallback);
            if ($cleanSlug === '') {
                sc_admin_error('Catalog slug contains no valid URL characters.', 400);
            }
            $entry['slug'] = $cleanSlug;
        }
    } elseif ($isCustom && empty($entry['slug'])) {
        $entry['slug'] = sc_cat_sanitize_slug($enNameFallback, $itemId) ?: $itemId;
    }

    // Custom 8-Language Badge
    if (array_key_exists('badge', $in)) {
        if (is_array($in['badge'])) {
            $bMap = [];
            foreach ($langs as $lg) {
                if (array_key_exists($lg, $in['badge'])) {
                    $bMap[$lg] = sc_cat_clean_text($in['badge'][$lg]);
                }
            }
            $entry['badge'] = $bMap;
        } elseif ($in['badge'] === null || (is_scalar($in['badge']) && !is_bool($in['badge']))) {
            $bStr = sc_cat_clean_text($in['badge']);
            $entry['badge'] = $bStr !== '' ? ['en' => $bStr] : [];
        }
    }

    // Adult EUR Pricing, Discounts & Explicit `price: null` ("On Request")
    $hasAdultPricePayload = array_key_exists('price', $in)
        || array_key_exists('standard_eur', $in)
        || array_key_exists('regular_price', $in)
        || array_key_exists('discount_price_eur', $in)
        || array_key_exists('discount_pct', $in)
        || array_key_exists('activate_discount', $in)
        || array_key_exists('price_on_request', $in);

    if ($hasAdultPricePayload) {
        $inStd = array_key_exists('standard_eur', $in) ? sc_cat_validate_eur($in['standard_eur'], 'Standard EUR price') : null;
        $inReg = array_key_exists('regular_price', $in) ? sc_cat_validate_eur($in['regular_price'], 'Regular EUR price') : null;
        $inPrc = array_key_exists('price', $in) ? sc_cat_validate_eur($in['price'], 'EUR price') : null;
        $inDiscEur = array_key_exists('discount_price_eur', $in) ? sc_cat_validate_eur($in['discount_price_eur'], 'Discount EUR price') : null;
        $inDiscPct = array_key_exists('discount_pct', $in) ? sc_cat_validate_pct($in['discount_pct'], 'Discount %') : null;

        // Reject explicit 0 EUR adult price (must be > 0 or null/"On Request")
        foreach ([['Standard EUR price', $inStd], ['Regular EUR price', $inReg], ['EUR price', $inPrc]] as [$lbl, $vCheck]) {
            if ($vCheck !== null && $vCheck <= 0.0) {
                sc_admin_error("{$lbl} must be greater than €0 (or leave blank / On Request).", 400);
            }
        }
        if ($inDiscEur !== null && $inDiscEur <= 0.0) {
            $inDiscEur = null;
        }

        $explicitOnRequest = !empty($in['price_on_request'])
            || (array_key_exists('price', $in) && $inPrc === null && $inStd === null && $inReg === null);

        if ($explicitOnRequest) {
            if (isset($insBaseline[$itemId])) {
                // Guard ins-3/7/10/14 baseline EUR prices
                $insEur = sc_clean_eur_val($insBaseline[$itemId]);
                $entry['price'] = $insEur;
                $entry['standard_eur'] = $insEur;
                unset($entry['price_on_request'], $entry['regular_price'], $entry['discount_price_eur']);
                $entry['discount_pct'] = 0;
                $entry['activate_discount'] = 'NO';
            } else {
                $entry['price'] = null;
                $entry['price_on_request'] = true;
                unset($entry['standard_eur'], $entry['regular_price'], $entry['discount_price_eur']);
                $entry['discount_pct'] = 0;
                $entry['activate_discount'] = 'NO';
            }
            $entry['price_updated_at'] = gmdate('c');
        } else {
            // Determine base standard EUR
            $fallbackBase = $entry['standard_eur']
                ?? ($baseLocated['item']['regular_price'] ?? ($baseLocated['item']['price'] ?? ($insBaseline[$itemId] ?? null)));
            $fallbackBaseNum = is_numeric($fallbackBase) && (float) $fallbackBase > 0 ? (float) $fallbackBase : null;

            if ($inStd !== null) {
                $baseEur = $inStd;
            } elseif ($inReg !== null && $inPrc !== null) {
                $baseEur = ($inReg > $inPrc) ? $inReg : $inPrc;
            } elseif ($inReg !== null) {
                $baseEur = $inReg;
            } elseif ($inPrc !== null) {
                $baseEur = $inPrc;
            } else {
                $baseEur = $fallbackBaseNum;
            }

            if ($baseEur === null || $baseEur <= 0.0) {
                if (isset($insBaseline[$itemId])) {
                    $baseEur = $insBaseline[$itemId];
                } else {
                    $entry['price'] = null;
                    $entry['price_on_request'] = true;
                    unset($entry['standard_eur'], $entry['regular_price'], $entry['discount_price_eur']);
                    $entry['discount_pct'] = 0;
                    $entry['activate_discount'] = 'NO';
                    $entry['price_updated_at'] = gmdate('c');
                    $baseEur = null;
                }
            }

            if ($baseEur !== null && $baseEur > 0.0) {
                $rawAct = array_key_exists('activate_discount', $in)
                    ? strtoupper(trim(sc_cms_str($in['activate_discount'], 'AUTO')))
                    : null;
                if ($rawAct !== null && !in_array($rawAct, ['AUTO', 'YES', 'NO'], true)) {
                    $rawAct = 'AUTO';
                }

                // Resolve sale price & percentage
                $saleEur = null;
                if ($inDiscEur !== null && $inDiscEur < $baseEur) {
                    $saleEur = $inDiscEur;
                } elseif ($inPrc !== null && $inPrc < $baseEur) {
                    $saleEur = $inPrc;
                }

                $pctVal = ($inDiscPct !== null && $inDiscPct > 0.0) ? $inDiscPct : 0.0;
                // If discount_pct explicitly passed as 0 and no lower sale price passed -> suppress discount
                if ($inDiscPct !== null && $inDiscPct == 0.0 && $saleEur === null) {
                    $pctVal = 0.0;
                }

                $actVal = $rawAct ?? (($saleEur !== null || $pctVal > 0.0) ? 'YES' : 'AUTO');
                if ($actVal === 'NO') {
                    $effPrice = $baseEur;
                } elseif ($saleEur !== null) {
                    $effPrice = max(1.0, $saleEur);
                } elseif ($pctVal > 0.0) {
                    $effPrice = max(1.0, round($baseEur * (1.0 - ($pctVal / 100.0))));
                } else {
                    $effPrice = $baseEur;
                }

                unset($entry['price_on_request']);
                $entry['standard_eur'] = sc_clean_eur_val($baseEur);
                $entry['price'] = sc_clean_eur_val($effPrice);
                $entry['activate_discount'] = $actVal;

                if ($effPrice < ($baseEur - 0.009)) {
                    $entry['regular_price'] = sc_clean_eur_val($baseEur);
                    $entry['discount_price_eur'] = $saleEur !== null ? sc_clean_eur_val($saleEur) : sc_clean_eur_val($effPrice);
                    $entry['discount_pct'] = $pctVal > 0.0 ? $pctVal : max(1, (int) round((($baseEur - $effPrice) / $baseEur) * 100));
                } else {
                    unset($entry['regular_price'], $entry['discount_price_eur']);
                    $entry['discount_pct'] = 0;
                }
                $entry['price_updated_at'] = gmdate('c');
            }
        }
    }

    // Optional Bundle `save` & `child_price`
    if (array_key_exists('save', $in)) {
        $sv = sc_cat_validate_eur($in['save'], 'Bundle save EUR', true);
        $entry['save'] = ($sv !== null && $sv >= 1.0) ? sc_clean_eur_val($sv) : null;
    }
    if (array_key_exists('child_price', $in)) {
        $ch = sc_cat_validate_eur($in['child_price'], 'Child EUR price', true);
        $entry['child_price'] = ($ch !== null && $ch >= 1.0) ? sc_clean_eur_val($ch) : null;
    }

    $cmsCatalog['items'][$itemId] = $entry;

    // Sync `storage/live_prices.json` FIRST when pricing or custom item state changed
    if ($hasAdultPricePayload || array_key_exists('save', $in) || array_key_exists('child_price', $in) || $isCustom) {
        sc_cms_sync_live_prices($cmsCatalog);
        if ($hasAdultPricePayload || $isCustom) {
            $entry['price_updated_at'] = gmdate('c');
            $cmsCatalog['items'][$itemId] = $entry;
        }
    }

    if (!sc_cms_save('catalog', $cmsCatalog, "Saved catalog item '{$itemId}'")) {
        sc_admin_error('Failed to persist catalog snapshot.', 500);
    }

    // If caller also bundled `seo` fields in the same request, save `items_seo` too
    $hasInlineSeo = isset($in['seo']) && is_array($in['seo']);
    if (!$hasInlineSeo) {
        foreach (['h1', 'meta_title', 'meta_desc', 'aeo_answer', 'overview', 'specs', 'steps', 'included', 'excluded', 'ideal_for', 'faqs', 'related'] as $sk) {
            if (array_key_exists($sk, $in)) {
                $hasInlineSeo = true;
                break;
            }
        }
    }
    if ($hasInlineSeo) {
        $seoPart = isset($in['seo']) && is_array($in['seo']) ? array_merge($in, $in['seo']) : $in;
        sc_cat_save_item_seo_payload($itemId, $seoPart);
    }

    $updatedState = sc_cat_collect_admin_state();
    $savedItem = null;
    foreach ($updatedState['items'] as $row) {
        if ($row['id'] === $itemId) {
            $savedItem = $row;
            break;
        }
    }

    sc_admin_json([
        'id'   => $itemId,
        'item' => $savedItem ?? $entry,
    ]);
}

// 4. POST Duplicate Item (`catalog.duplicate_item`, `catalog.duplicate`, `catalog.clone_item`, `catalog.copy_item`)
if (in_array($subAction, ['duplicate_item', 'duplicate', 'clone_item', 'copy_item'], true)) {
    sc_admin_require_method('POST');
    $sourceId = sc_cat_sanitize_id($body['source_id'] ?? ($body['id'] ?? ''));
    if ($sourceId === '') {
        sc_admin_error('Missing source item ID to duplicate.', 400);
    }

    $state = sc_cat_collect_admin_state();
    $sourceItem = null;
    $existingIds = [];
    $existingSlugs = [];
    foreach ($state['items'] as $row) {
        $existingIds[$row['id']] = true;
        if ($row['slug'] !== '') {
            $existingSlugs[$row['slug']] = true;
        }
        if ($row['id'] === $sourceId) {
            $sourceItem = $row;
        }
    }
    if ($sourceItem === null) {
        sc_admin_error("Source item '{$sourceId}' not found.", 404);
    }

    $wantNewId = sc_cat_sanitize_id($body['new_id'] ?? '');
    if ($wantNewId === '' || $wantNewId === $sourceId) {
        $baseCand = sc_cat_sanitize_id($sourceId . '-copy');
        $wantNewId = $baseCand;
        $n = 2;
        while (isset($existingIds[$wantNewId])) {
            $wantNewId = sc_cat_sanitize_id($sourceId . '-copy-' . $n);
            $n++;
        }
    }

    $wantSlug = isset($body['slug']) && is_string($body['slug']) && trim($body['slug']) !== ''
        ? sc_cat_sanitize_slug($body['slug'], $wantNewId)
        : '';
    if ($wantSlug === '') {
        $baseSlug = $sourceItem['slug'] !== '' ? ($sourceItem['slug'] . '-copy') : $wantNewId;
        $wantSlug = sc_cat_sanitize_slug($baseSlug, $wantNewId);
        $sNum = 2;
        while (isset($existingSlugs[$wantSlug])) {
            $wantSlug = sc_cat_sanitize_slug($baseSlug . '-' . $sNum, $wantNewId);
            $sNum++;
        }
    }

    $dupI18n = $sourceItem['i18n'];
    if (empty($body['keep_exact_name']) && isset($dupI18n['en']['name']) && !isset($body['new_id'])) {
        $dupI18n['en']['name'] = trim($dupI18n['en']['name']) . ' (Copy)';
    }

    $newEntry = [
        'id'                 => $wantNewId,
        'is_custom'          => true,
        'category'           => $sourceItem['category'],
        'group'              => $sourceItem['group'],
        'section'            => $sourceItem['section'],
        'slug'               => $wantSlug,
        'hidden'             => isset($body['hidden']) ? !empty($body['hidden']) : false,
        'popular'            => !empty($sourceItem['popular']),
        'unit'               => $sourceItem['unit'],
        'img'                => $sourceItem['img'],
        'badge'              => $sourceItem['badge'],
        'i18n'               => $dupI18n,
        'price_updated_at'   => gmdate('c'),
    ];

    if (!empty($sourceItem['price_on_request']) || $sourceItem['price'] === null) {
        $newEntry['price'] = null;
        $newEntry['price_on_request'] = true;
        $newEntry['activate_discount'] = 'NO';
    } else {
        $newEntry['price'] = $sourceItem['price'];
        $newEntry['standard_eur'] = $sourceItem['standard_eur'] ?? $sourceItem['price'];
        if (!empty($sourceItem['regular_price'])) {
            $newEntry['regular_price'] = $sourceItem['regular_price'];
        }
        if (!empty($sourceItem['discount_price_eur'])) {
            $newEntry['discount_price_eur'] = $sourceItem['discount_price_eur'];
        }
        $newEntry['discount_pct'] = $sourceItem['discount_pct'] ?? 0;
        $newEntry['activate_discount'] = $sourceItem['activate_discount'] ?? 'AUTO';
    }
    if (!empty($sourceItem['save'])) {
        $newEntry['save'] = $sourceItem['save'];
    }
    if (!empty($sourceItem['child_price'])) {
        $newEntry['child_price'] = $sourceItem['child_price'];
    }

    $cmsCatalog = sc_cms_get('catalog', []);
    if (!isset($cmsCatalog['items']) || !is_array($cmsCatalog['items'])) {
        $cmsCatalog['items'] = [];
    }
    $cmsCatalog['items'][$wantNewId] = $newEntry;

    sc_cms_sync_live_prices($cmsCatalog);
    $cmsCatalog['items'][$wantNewId]['price_updated_at'] = gmdate('c');
    if (!sc_cms_save('catalog', $cmsCatalog, "Duplicated item '{$sourceId}' -> '{$wantNewId}'")) {
        sc_admin_error('Failed to save duplicated item.', 500);
    }

    // Clone CMS SEO overrides if source item had custom SEO overrides
    $cmsSeo = sc_cms_get('items_seo', []);
    $cmsSeoItems = is_array($cmsSeo['items'] ?? null) ? $cmsSeo['items'] : [];
    if (isset($cmsSeoItems[$sourceId]) && is_array($cmsSeoItems[$sourceId])) {
        $cmsSeo['items'][$wantNewId] = $cmsSeoItems[$sourceId];
        sc_cms_save('items_seo', $cmsSeo, "Duplicated SEO overrides '{$sourceId}' -> '{$wantNewId}'");
    }

    $afterState = sc_cat_collect_admin_state();
    $dupOut = null;
    foreach ($afterState['items'] as $r) {
        if ($r['id'] === $wantNewId) {
            $dupOut = $r;
            break;
        }
    }

    sc_admin_json([
        'id'        => $wantNewId,
        'source_id' => $sourceId,
        'item'      => $dupOut ?? $newEntry,
    ]);
}

// 5. POST Reorder Group Items (`catalog.reorder`, `catalog.save_order`, `catalog.reorder_group`, `catalog.order`)
if (in_array($subAction, ['reorder', 'save_order', 'reorder_group', 'order'], true)) {
    sc_admin_require_method('POST');
    $cmsCatalog = sc_cms_get('catalog', []);
    if (!isset($cmsCatalog['group_orders']) || !is_array($cmsCatalog['group_orders'])) {
        $cmsCatalog['group_orders'] = [];
    }
    if (!isset($cmsCatalog['items']) || !is_array($cmsCatalog['items'])) {
        $cmsCatalog['items'] = [];
    }

    $updatedGroups = 0;

    if (isset($body['group_orders']) && is_array($body['group_orders'])) {
        foreach ($body['group_orders'] as $gKey => $idList) {
            if (!is_string($gKey) || trim($gKey) === '' || !is_array($idList)) {
                continue;
            }
            $cleanList = [];
            foreach ($idList as $rawOid) {
                $cid = sc_cat_sanitize_id($rawOid);
                if ($cid !== '' && !in_array($cid, $cleanList, true)) {
                    $cleanList[] = $cid;
                }
            }
            if ($cleanList !== []) {
                $cmsCatalog['group_orders'][trim($gKey)] = $cleanList;
                foreach ($cleanList as $pos => $cid) {
                    if (isset($cmsCatalog['items'][$cid]) && is_array($cmsCatalog['items'][$cid])) {
                        $cmsCatalog['items'][$cid]['sort_order'] = $pos;
                    }
                }
                $updatedGroups++;
            }
        }
    }

    $singleKey = '';
    if (!empty($body['group_key']) && is_string($body['group_key'])) {
        $singleKey = trim($body['group_key']);
    } elseif (!empty($body['category']) && !empty($body['group']) && is_string($body['category']) && is_string($body['group'])) {
        $singleKey = trim($body['category']) . ':' . trim($body['group']);
    } elseif (!empty($body['group']) && is_string($body['group'])) {
        $singleKey = trim($body['group']);
    }

    $rawOrderList = $body['order'] ?? ($body['ids'] ?? null);
    if ($singleKey !== '' && is_array($rawOrderList)) {
        $cleanList = [];
        foreach ($rawOrderList as $rawOid) {
            $cid = sc_cat_sanitize_id($rawOid);
            if ($cid !== '' && !in_array($cid, $cleanList, true)) {
                $cleanList[] = $cid;
            }
        }
        if ($cleanList !== []) {
            $cmsCatalog['group_orders'][$singleKey] = $cleanList;
            foreach ($cleanList as $pos => $cid) {
                if (isset($cmsCatalog['items'][$cid]) && is_array($cmsCatalog['items'][$cid])) {
                    $cmsCatalog['items'][$cid]['sort_order'] = $pos;
                }
            }
            $updatedGroups++;
        }
    }

    if ($updatedGroups === 0) {
        sc_admin_error('Missing valid group_orders or group + order array.', 400);
    }

    if (!sc_cms_save('catalog', $cmsCatalog, 'Reordered catalog group items')) {
        sc_admin_error('Failed to save catalog order.', 500);
    }

    sc_admin_json([
        'group_orders' => $cmsCatalog['group_orders'],
    ]);
}

// 6. POST Visibility Toggle (`catalog.toggle_visibility`, `catalog.set_hidden`)
if (in_array($subAction, ['toggle_visibility', 'set_hidden'], true)) {
    sc_admin_require_method('POST');
    $itemId = sc_cat_sanitize_id($body['id'] ?? ($body['item_id'] ?? ''));
    if ($itemId === '') {
        sc_admin_error('Missing valid catalog item ID.', 400);
    }
    $cmsCatalog = sc_cms_get('catalog', []);
    if (!isset($cmsCatalog['items']) || !is_array($cmsCatalog['items'])) {
        $cmsCatalog['items'] = [];
    }
    $cur = is_array($cmsCatalog['items'][$itemId] ?? null) ? $cmsCatalog['items'][$itemId] : ['id' => $itemId];
    $cur['id'] = $itemId;
    $cur['hidden'] = array_key_exists('hidden', $body) ? !empty($body['hidden']) : empty($cur['hidden']);
    $cmsCatalog['items'][$itemId] = $cur;

    if (!sc_cms_save('catalog', $cmsCatalog, ($cur['hidden'] ? 'Hid' : 'Restored') . " catalog item '{$itemId}'")) {
        sc_admin_error('Failed to update item visibility.', 500);
    }
    sc_admin_json([
        'id'     => $itemId,
        'hidden' => $cur['hidden'],
    ]);
}

// 7. POST Delete Custom Item / Reset Baseline Override (`catalog.delete_item`, `catalog.delete`, `catalog.reset_item`)
if (in_array($subAction, ['delete_item', 'delete', 'reset_item'], true)) {
    sc_admin_require_method('POST');
    $itemId = sc_cat_sanitize_id($body['id'] ?? ($body['item_id'] ?? ''));
    if ($itemId === '') {
        sc_admin_error('Missing valid catalog item ID.', 400);
    }

    // Check whether baseline item or custom item
    $prevRaw = $GLOBALS['SC_RAW_BASELINE_CATALOG_READ'] ?? false;
    $GLOBALS['SC_RAW_BASELINE_CATALOG_READ'] = true;
    try {
        $baseCat = require ROOT_DIR . '/data/catalog.php';
    } finally {
        $GLOBALS['SC_RAW_BASELINE_CATALOG_READ'] = $prevRaw;
    }
    $isBaseline = false;
    foreach ($baseCat as $cDef) {
        foreach (($cDef['groups'] ?? []) as $gDef) {
            foreach (($gDef['items'] ?? []) as $bIt) {
                if (($bIt['id'] ?? '') === $itemId) {
                    $isBaseline = true;
                    break 3;
                }
            }
        }
    }

    $cmsCatalog = sc_cms_get('catalog', []);
    if (!isset($cmsCatalog['items']) || !is_array($cmsCatalog['items'])) {
        $cmsCatalog['items'] = [];
    }

    if ($subAction === 'reset_item' || $isBaseline) {
        if ($subAction !== 'reset_item' && empty($body['allow_baseline_hide'])) {
            // Resetting baseline overrides restores factory defaults cleanly without breaking hardcoded references
            unset($cmsCatalog['items'][$itemId]);
            $summary = "Reset catalog overrides for baseline item '{$itemId}'";
        } else {
            unset($cmsCatalog['items'][$itemId]);
            $summary = "Reset baseline item '{$itemId}'";
        }
    } else {
        $cmsCatalog['items'][$itemId] = [
            'id'      => $itemId,
            'deleted' => true,
        ];
        $summary = "Deleted custom catalog item '{$itemId}'";
    }

    sc_cms_sync_live_prices($cmsCatalog, $baseCat);
    if (!sc_cms_save('catalog', $cmsCatalog, $summary)) {
        sc_admin_error('Failed to persist catalog deletion/reset.', 500);
    }

    sc_admin_json([
        'id'          => $itemId,
        'is_baseline' => $isBaseline,
        'deleted'     => !$isBaseline,
        'reset'       => $isBaseline,
    ]);
}

// 8. POST Category & Global Batch Discounts (`catalog.save_discounts`, `catalog.batch_discount`, `catalog.save_global_discount`)
if (in_array($subAction, ['save_discounts', 'batch_discount', 'save_global_discount'], true)) {
    sc_admin_require_method('POST');
    $cmsCatalog = sc_cms_get('catalog', []);

    $rawGlobal = is_array($body['global_discount'] ?? null)
        ? $body['global_discount']
        : (is_array($body['global'] ?? null) ? $body['global'] : $body);
    $rawCats = is_array($body['category_discounts'] ?? null)
        ? $body['category_discounts']
        : (is_array($body['categories'] ?? null) ? $body['categories'] : []);

    $curGlobal = is_array($cmsCatalog['global_discount'] ?? null) ? $cmsCatalog['global_discount'] : [];
    if (array_key_exists('discount_pct', $rawGlobal)) {
        $curGlobal['discount_pct'] = sc_cat_validate_pct($rawGlobal['discount_pct'], 'Global discount %');
    }
    if (array_key_exists('activate', $rawGlobal)) {
        $act = strtoupper(trim(sc_cms_str($rawGlobal['activate'], 'AUTO')));
        $curGlobal['activate'] = in_array($act, ['AUTO', 'YES', 'NO'], true) ? $act : 'AUTO';
    }
    if (array_key_exists('include_addons', $rawGlobal)) {
        $curGlobal['include_addons'] = !empty($rawGlobal['include_addons']);
    }
    if (array_key_exists('promo_label', $rawGlobal)) {
        $curGlobal['promo_label'] = substr(sc_cat_clean_text($rawGlobal['promo_label']), 0, 80);
    }
    $curGlobal['updated_at'] = gmdate('c');
    $cmsCatalog['global_discount'] = $curGlobal;

    $curCats = is_array($cmsCatalog['category_discounts'] ?? null) ? $cmsCatalog['category_discounts'] : [];
    foreach (['dive-packages', 'padi-courses', 'offers', 'snorkeling'] as $ck) {
        if (array_key_exists($ck, $rawCats)) {
            $curCats[$ck] = sc_cat_validate_pct($rawCats[$ck], "Category '{$ck}' discount %");
        }
    }
    $cmsCatalog['category_discounts'] = $curCats;

    sc_cms_sync_live_prices($cmsCatalog);
    if (!sc_cms_save('catalog', $cmsCatalog, 'Updated global & category batch discounts')) {
        sc_admin_error('Failed to save batch discount configuration.', 500);
    }

    sc_admin_json(sc_cat_collect_admin_state());
}

sc_admin_error("Unknown catalog API action '{$action}'.", 404);
