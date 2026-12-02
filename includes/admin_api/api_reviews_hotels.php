<?php
/**
 * Sea College Dive Club — Admin CMS API Module: Google Reviews (`3,270` Floor + Live Sync)
 * & 6-Zone Sharm El Sheikh Hotel Pickup Manager (`reviews.*` & `hotels.*`).
 *
 * Handles:
 * - `review_count` floor protection (`>= 3270` always enforced), `manual_override`,
 *   rating clamping within `[1.0, 5.0]`, 1-click Google Business Profile live sync
 *   (`ChIJ75cBQp5LUxQRMjrNYQx93g0`) degrading gracefully on invalid/missing API keys,
 *   and featured guest review CRUD (`reviews` namespace + `google_reviews_seed.json`).
 * - 6-zone Sharm hotel pickup CRUD (`hotel_zones` namespace) across 8 languages (`label`,
 *   `pickup`, `drive`) + non-clobbering delta hotel list (`replace_hotels: false`) so
 *   baseline (`>= 72`) and M4 `Search_Terms` resorts are always preserved.
 */
declare(strict_types=1);

if (!defined('ROOT_DIR')) {
    http_response_code(403);
    exit('Forbidden');
}

require_once ROOT_DIR . '/includes/google_reviews.php';

/**
 * Load merged `hotel_zones` (idempotently applying `sc_cms_apply_hotel_zones()`).
 *
 * @return array{zones:array<string,array<string,mixed>>,hotels:list<array<string,mixed>>}
 */
function sc_rh_load_hotel_zones(): array
{
    $raw = is_file(ROOT_DIR . '/data/hotel_zones.php') ? (require ROOT_DIR . '/data/hotel_zones.php') : ['zones' => [], 'hotels' => []];
    $hz = sc_cms_apply_hotel_zones(is_array($raw) ? $raw : ['zones' => [], 'hotels' => []]);
    return [
        'zones'  => is_array($hz['zones'] ?? null) ? $hz['zones'] : [],
        'hotels' => array_values(is_array($hz['hotels'] ?? null) ? $hz['hotels'] : []),
    ];
}

/**
 * Return canonical valid zone keys (`montazah`, `soho`, `coral-bay`, `nabq`, `naama`, `hadaba`).
 *
 * @return list<string>
 */
function sc_rh_valid_zone_keys(): array
{
    $hz = sc_rh_load_hotel_zones();
    $keys = array_keys($hz['zones']);
    return $keys !== [] ? $keys : ['montazah', 'soho', 'coral-bay', 'nabq', 'naama', 'hadaba'];
}

/**
 * Normalize a single featured review object, clamping rating strictly to `[1, 5]`.
 *
 * @param array<string,mixed> $r
 * @return array<string,mixed>|null
 */
function sc_rh_normalize_review_entry(array $r): ?array
{
    $text = trim(sc_cms_str($r['text'] ?? ($r['quote'] ?? '')));
    if ($text === '') {
        return null;
    }
    $rawRating = $r['rating'] ?? 5;
    $ratingInt = (is_numeric($rawRating) && !is_bool($rawRating) && is_finite((float) $rawRating))
        ? max(1, min(5, (int) round((float) $rawRating)))
        : 5;

    $id = trim(sc_cms_str($r['id'] ?? ''));
    if ($id === '') {
        $id = 'rev_' . substr(hash('sha256', $text . '|' . sc_cms_str($r['author'] ?? '')), 0, 12);
    }

    return [
        'id'     => $id,
        'author' => trim(sc_cms_str($r['author'] ?? 'Google Guest', 'Google Guest')) ?: 'Google Guest',
        'rating' => $ratingInt,
        'text'   => mb_substr($text, 0, 600),
        'time'   => trim(sc_cms_str($r['time'] ?? 'Google Review', 'Google Review')) ?: 'Google Review',
        'source' => trim(sc_cms_str($r['source'] ?? 'google', 'google')) ?: 'google',
        'url'    => trim(sc_cms_str($r['url'] ?? (defined('GOOGLE_REVIEWS_URL') ? GOOGLE_REVIEWS_URL : ''))),
        'hidden' => !empty($r['hidden']),
    ];
}

/**
 * Persist seed review snapshot inside `LEADS_STORAGE_DIR/google_reviews_seed.json` (hermetic-safe).
 *
 * @param array<string,mixed> $cmsRev
 */
function sc_rh_sync_seed_file(array $cmsRev): void
{
    $leadsDir = defined('LEADS_STORAGE_DIR') ? rtrim(LEADS_STORAGE_DIR, '/') : (ROOT_DIR . '/storage');
    if (!is_dir($leadsDir) && !@mkdir($leadsDir, 0750, true)) {
        return;
    }
    $seedPath = $leadsDir . '/google_reviews_seed.json';
    $payload = [
        'place_id'        => sc_cms_str($cmsRev['place_id'] ?? GOOGLE_PLACE_ID, GOOGLE_PLACE_ID),
        'rating'          => isset($cmsRev['rating']) && is_numeric($cmsRev['rating']) ? round((float) $cmsRev['rating'], 1) : 4.9,
        'review_count'    => isset($cmsRev['review_count']) && is_numeric($cmsRev['review_count']) ? max(3270, (int) $cmsRev['review_count']) : 3270,
        'reviews'         => is_array($cmsRev['reviews'] ?? null) ? array_values($cmsRev['reviews']) : [],
        'reviews_by_lang' => is_array($cmsRev['reviews_by_lang'] ?? null) ? $cmsRev['reviews_by_lang'] : [],
        'updated_at'      => gmdate('c'),
    ];
    $encoded = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (is_string($encoded)) {
        $tmp = $seedPath . '.tmp.' . getmypid() . '.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $encoded . "\n", LOCK_EX) !== false) {
            if (!@rename($tmp, $seedPath)) {
                @unlink($tmp);
            }
        }
    }
}

/**
 * Apply zone updates (`pickup`, 8-lang `label`, 8-lang `drive`) into `$cmsHz['zones']`.
 *
 * @param array<string,mixed> $cmsHz
 * @param array<string,mixed> $zoneUpdates
 * @param list<string>        $validZones
 */
function sc_rh_merge_zone_updates(array &$cmsHz, array $zoneUpdates, array $validZones): void
{
    if (!isset($cmsHz['zones']) || !is_array($cmsHz['zones'])) {
        $cmsHz['zones'] = [];
    }
    foreach ($zoneUpdates as $zKey => $zOv) {
        if (!is_string($zKey) || !is_array($zOv)) {
            continue;
        }
        $zk = strtolower(trim($zKey));
        if (!in_array($zk, $validZones, true)) {
            sc_admin_error("Invalid hotel pickup zone key '{$zKey}'.", 422);
        }
        $curZ = is_array($cmsHz['zones'][$zk] ?? null) ? $cmsHz['zones'][$zk] : [];
        if (isset($zOv['pickup']) && is_scalar($zOv['pickup']) && !is_bool($zOv['pickup'])) {
            $pk = trim((string) $zOv['pickup']);
            if ($pk !== '') {
                $curZ['pickup'] = $pk;
            }
        }
        foreach (['label', 'drive'] as $lf) {
            if (isset($zOv[$lf]) && is_array($zOv[$lf])) {
                if (!isset($curZ[$lf]) || !is_array($curZ[$lf])) {
                    $curZ[$lf] = [];
                }
                foreach ($zOv[$lf] as $lg => $txt) {
                    if (is_string($lg) && in_array($lg, sc_cms_supported_langs(), true) && is_scalar($txt) && !is_bool($txt)) {
                        $trimmed = trim((string) $txt);
                        if ($trimmed !== '') {
                            $curZ[$lf][$lg] = $trimmed;
                        }
                    }
                }
            }
        }
        $cmsHz['zones'][$zk] = $curZ;
    }
}

/* =========================================================================
 * 1. GET Endpoints (`reviews.*` & `hotels.*`)
 * ======================================================================= */
if (in_array($subAction, ['get', 'init', 'load', 'list', 'get_zones', 'get_hotels'], true)) {
    sc_admin_require_method('GET');

    $revCfg = sc_cms_reviews_config();
    $seedEn = sc_gbp_seed_reviews('en');

    // Read cached GBP info offline without blocking admin load on external HTTP
    $cacheFile = defined('GOOGLE_REVIEWS_CACHE_FILE') ? GOOGLE_REVIEWS_CACHE_FILE : (LEADS_STORAGE_DIR . '/google_reviews_cache.json');
    $cacheData = [];
    if (is_file($cacheFile)) {
        $dec = json_decode((string) @file_get_contents($cacheFile), true);
        if (is_array($dec)) {
            $cacheData = $dec;
        }
    }

    $effectiveCount = $revCfg['manual_override'] && $revCfg['review_count'] !== null
        ? max(3270, (int) $revCfg['review_count'])
        : max(3270, (int) $revCfg['floor_count'], (int) ($cacheData['review_count'] ?? 3270));
    $effectiveRating = $revCfg['manual_override'] && $revCfg['rating'] !== null
        ? (float) $revCfg['rating']
        : (isset($cacheData['rating']) && is_numeric($cacheData['rating']) ? max(1.0, min(5.0, round((float) $cacheData['rating'], 1))) : (float) ($revCfg['rating'] ?? 4.9));

    $featuredReviews = !empty($revCfg['reviews']) ? $revCfg['reviews'] : ($seedEn['reviews'] ?? []);
    $hz = sc_rh_load_hotel_zones();

    sc_admin_json([
        'reviews_config'   => [
            'place_id'        => $revCfg['place_id'] ?? GOOGLE_PLACE_ID,
            'floor_count'     => max(3270, (int) $revCfg['floor_count']),
            'manual_override' => (bool) $revCfg['manual_override'],
            'review_count'    => $effectiveCount,
            'rating'          => $effectiveRating,
            'auto_sync'       => (bool) $revCfg['auto_sync'],
            'synced_at'       => $cacheData['synced_at'] ?? null,
            'source'          => $cacheData['source'] ?? 'seed',
            'has_api_key'     => (defined('GOOGLE_PLACES_API_KEY') && GOOGLE_PLACES_API_KEY !== ''),
        ],
        'reviews'          => array_values($featuredReviews),
        'featured_reviews' => array_values($featuredReviews),
        'zones'            => $hz['zones'],
        'hotels'           => $hz['hotels'],
        'hotel_zones'      => $hz,
    ]);
}

/* =========================================================================
 * 2. POST Google Business Profile Live Sync (`reviews.sync*` / `reviews.refresh`)
 * ======================================================================= */
if ($prefix === 'reviews' && in_array($subAction, ['sync', 'sync_gbp', 'sync_google', 'refresh'], true)) {
    sc_admin_require_method('POST');

    $cmsRev = sc_cms_get('reviews', []);
    if (!empty($body['place_id']) && is_string($body['place_id'])) {
        $candPlace = trim($body['place_id']);
        if ($candPlace !== '' && preg_match('/^[A-Za-z0-9_\-]{10,120}$/', $candPlace)) {
            $cmsRev['place_id'] = $candPlace;
            sc_cms_save('reviews', $cmsRev, "Updated Google Place ID to {$candPlace}");
        }
    }

    unset($GLOBALS['SC_GBP_REVIEWS_MEMO']);
    try {
        $liveRes = gbp_reviews_data(true);
    } catch (\Throwable $e) {
        error_log('GBP live sync graceful fallback: ' . $e->getMessage());
        $liveRes = [
            'place_id'     => GOOGLE_PLACE_ID,
            'rating'       => 4.9,
            'review_count' => 3270,
            'reviews'      => [],
            'synced_at'    => null,
            'source'       => 'fallback_floor',
        ];
    }

    $revCfg = sc_cms_reviews_config();
    $finalCount = max(3270, (int) ($revCfg['floor_count'] ?? 3270), (int) ($liveRes['review_count'] ?? 3270));
    $rawRat = isset($liveRes['rating']) && is_numeric($liveRes['rating']) ? (float) $liveRes['rating'] : 4.9;
    $finalRating = max(1.0, min(5.0, round($rawRat, 1)));

    sc_cms_audit('reviews.sync', 'reviews', "Synced GBP Place ID " . ($liveRes['place_id'] ?? GOOGLE_PLACE_ID) . " -> {$finalCount} reviews ({$finalRating}★)");
    $purge = sc_cms_purge_cache();

    sc_admin_json([
        'synced'       => true,
        'place_id'     => (string) ($liveRes['place_id'] ?? GOOGLE_PLACE_ID),
        'review_count' => $finalCount,
        'rating'       => $finalRating,
        'source'       => (string) ($liveRes['source'] ?? 'seed'),
        'synced_at'    => $liveRes['synced_at'] ?? gmdate('c'),
        'purged_at'    => $purge['purged_at'],
    ], 200, true);
}

/* =========================================================================
 * 3. POST Reviews Config & Featured Reviews CRUD (`reviews.*`)
 * ======================================================================= */
if ($prefix === 'reviews' && in_array($subAction, [
    'save_config',
    'update_count',
    'save_settings',
    'add_review',
    'save_review',
    'save_featured',
    'save_reviews',
    'save_seed',
    'delete_review',
    'save',
    'update',
], true)) {
    sc_admin_require_method('POST');

    $cmsRev = sc_cms_get('reviews', []);
    $existingCfg = sc_cms_reviews_config();
    $seedEn = sc_gbp_seed_reviews('en');

    // Delete featured review by id or index
    if ($subAction === 'delete_review') {
        $curList = !empty($cmsRev['reviews']) && is_array($cmsRev['reviews'])
            ? array_values($cmsRev['reviews'])
            : array_values($seedEn['reviews'] ?? []);
        $delId = trim(sc_cms_str($body['id'] ?? ''));
        $delIdx = isset($body['index']) && is_numeric($body['index']) ? (int) $body['index'] : -1;
        if ($delId !== '') {
            $curList = array_values(array_filter(
                $curList,
                static fn($r): bool => is_array($r) && sc_cms_str($r['id'] ?? '') !== $delId
            ));
        } elseif ($delIdx >= 0 && isset($curList[$delIdx])) {
            array_splice($curList, $delIdx, 1);
        }
        $cmsRev['reviews'] = $curList;
        sc_cms_save('reviews', $cmsRev, 'Deleted featured guest review');
        sc_rh_sync_seed_file($cmsRev);
        sc_admin_json(['reviews' => $curList]);
    }

    // 1) Floor count (`>= 3270` strictly enforced)
    $floor = isset($body['floor_count']) && is_numeric($body['floor_count']) && !is_bool($body['floor_count']) && is_finite((float) $body['floor_count'])
        ? max(3270, (int) round((float) $body['floor_count']))
        : max(3270, (int) ($cmsRev['floor_count'] ?? 3270));
    $cmsRev['floor_count'] = $floor;

    // 2) `review_count` (floor-protected >= 3270)
    $hasCountInput = array_key_exists('review_count', $body) || array_key_exists('count', $body);
    if ($hasCountInput) {
        $rawCnt = $body['review_count'] ?? $body['count'];
        if ($rawCnt !== null && $rawCnt !== '') {
            if (!is_numeric($rawCnt) || is_bool($rawCnt) || !is_finite((float) $rawCnt)) {
                sc_admin_error('Invalid review_count numeric value.', 422);
            }
            $cmsRev['review_count'] = max(3270, $floor, (int) round((float) $rawCnt));
        }
    }

    // 3) Aggregate `rating` (strictly clamped to `[1.0, 5.0]`, and `>= 3.5` compatible with Google schema)
    $isReviewOnlyAction = in_array($subAction, ['add_review', 'save_review', 'save_featured', 'save_reviews', 'save_seed'], true);
    if (!$isReviewOnlyAction && array_key_exists('rating', $body) && $body['rating'] !== null && $body['rating'] !== '') {
        if (!is_numeric($body['rating']) || is_bool($body['rating']) || !is_finite((float) $body['rating'])) {
            sc_admin_error('Invalid rating value.', 422);
        }
        $ratFloat = (float) $body['rating'];
        $cmsRev['rating'] = max(1.0, min(5.0, round($ratFloat, 1)));
    }

    // 4) `manual_override`, `auto_sync`, `place_id`
    if (array_key_exists('manual_override', $body)) {
        $cmsRev['manual_override'] = !empty($body['manual_override']);
    } elseif ($hasCountInput || (!$isReviewOnlyAction && array_key_exists('rating', $body))) {
        $cmsRev['manual_override'] = true;
    }

    if (array_key_exists('auto_sync', $body)) {
        $cmsRev['auto_sync'] = !empty($body['auto_sync']);
    }
    if (!empty($body['place_id']) && is_string($body['place_id'])) {
        $cp = trim($body['place_id']);
        if ($cp !== '' && preg_match('/^[A-Za-z0-9_\-]{10,120}$/', $cp)) {
            $cmsRev['place_id'] = $cp;
        }
    }

    // 5) Featured review(s) upsert (prepended at index 0 so `array_slice($gbp['reviews'], 0, 4)` on `/` shows new quotes immediately!)
    $singleRevRaw = null;
    if (isset($body['featured_review']) && is_array($body['featured_review'])) {
        $singleRevRaw = $body['featured_review'];
    } elseif (isset($body['review']) && is_array($body['review'])) {
        $singleRevRaw = $body['review'];
    } elseif ($isReviewOnlyAction && !empty($body['text'])) {
        $singleRevRaw = $body;
    }

    if ($singleRevRaw !== null) {
        $normSingle = sc_rh_normalize_review_entry($singleRevRaw);
        if ($normSingle === null) {
            sc_admin_error('Featured review quote text cannot be empty.', 422);
        }
        $baseList = !empty($cmsRev['reviews']) && is_array($cmsRev['reviews'])
            ? array_values($cmsRev['reviews'])
            : array_values($seedEn['reviews'] ?? []);

        $updated = false;
        foreach ($baseList as $idx => $ex) {
            if (!is_array($ex)) {
                continue;
            }
            if (($normSingle['id'] !== '' && sc_cms_str($ex['id'] ?? '') === $normSingle['id'])
                || (trim(sc_cms_str($ex['text'] ?? '')) === $normSingle['text'])
            ) {
                $baseList[$idx] = $normSingle;
                $updated = true;
                break;
            }
        }
        if (!$updated) {
            array_unshift($baseList, $normSingle);
        }
        $cmsRev['reviews'] = array_values($baseList);
    } elseif (isset($body['reviews']) && is_array($body['reviews']) && (!empty($body['replace_reviews']) || $subAction === 'save_reviews' || $subAction === 'save_seed')) {
        $cleanList = [];
        foreach ($body['reviews'] as $rv) {
            if (is_array($rv)) {
                $nr = sc_rh_normalize_review_entry($rv);
                if ($nr !== null) {
                    $cleanList[] = $nr;
                }
            }
        }
        if ($cleanList !== [] || !empty($body['replace_reviews'])) {
            $cmsRev['reviews'] = $cleanList;
        }
    }

    if (!sc_cms_save('reviews', $cmsRev, 'Updated Google reviews settings & featured reviews')) {
        sc_admin_error('Failed to save reviews configuration.', 500);
    }

    // Keep local GBP cache floor-aligned when manual override or floor is saved
    $cacheFile = defined('GOOGLE_REVIEWS_CACHE_FILE') ? GOOGLE_REVIEWS_CACHE_FILE : (LEADS_STORAGE_DIR . '/google_reviews_cache.json');
    if (is_file($cacheFile)) {
        $cDec = json_decode((string) @file_get_contents($cacheFile), true);
        if (is_array($cDec)) {
            $cDec['review_count'] = max(3270, $floor, (int) ($cmsRev['review_count'] ?? 3270), (int) ($cDec['review_count'] ?? 3270));
            if (!empty($cmsRev['manual_override']) && isset($cmsRev['review_count'])) {
                $cDec['review_count'] = max(3270, (int) $cmsRev['review_count']);
            }
            if (!empty($cmsRev['manual_override']) && isset($cmsRev['rating'])) {
                $cDec['rating'] = max(1.0, min(5.0, round((float) $cmsRev['rating'], 1)));
            }
            sc_write_gbp_cache($cacheFile, $cDec);
        }
    }

    sc_rh_sync_seed_file($cmsRev);
    unset($GLOBALS['SC_GBP_REVIEWS_MEMO']);

    $resolvedCfg = sc_cms_reviews_config();
    sc_admin_json([
        'reviews_config' => $resolvedCfg,
        'reviews'        => $resolvedCfg['reviews'],
    ]);
}

/* =========================================================================
 * 4. POST 6-Zone Sharm Hotel Pickup Manager (`hotels.*` & `reviews.*hotel*`)
 * ======================================================================= */
if (in_array($subAction, [
    'save_hotel',
    'add_hotel',
    'upsert_hotel',
    'delete_hotel',
    'remove_hotel',
    'delete',
    'save_zones',
    'save_zone',
    'update_zone',
    'update_zones',
    'save_hotels',
    'save',
], true)) {
    sc_admin_require_method('POST');

    $validZones = sc_rh_valid_zone_keys();
    $cmsHz = sc_cms_get('hotel_zones', []);
    $cmsHz['replace_hotels'] = false; // Strictly delta-based so baseline & M4 Search_Terms resorts are NEVER clobbered!
    if (!isset($cmsHz['hotels']) || !is_array($cmsHz['hotels'])) {
        $cmsHz['hotels'] = [];
    }

    // Delete hotel by `name` (marks `deleted => true` in delta overlay while preserving >= 72 baseline resorts!)
    if (in_array($subAction, ['delete_hotel', 'remove_hotel', 'delete'], true)) {
        $rawHotelField = $body['name'] ?? ($body['hotel'] ?? '');
        $targetName = is_array($rawHotelField)
            ? trim(sc_cms_str($rawHotelField['name'] ?? ''))
            : trim(sc_cms_str($rawHotelField));
        if ($targetName === '') {
            sc_admin_error('Hotel name is required for deletion.', 400);
        }
        $targetKey = mb_strtolower($targetName, 'UTF-8');
        $filtered = [];
        foreach ($cmsHz['hotels'] as $dh) {
            if (!is_array($dh)) {
                continue;
            }
            $dk = mb_strtolower(trim(sc_cms_str($dh['original_name'] ?? ($dh['name'] ?? ''))), 'UTF-8');
            $dk2 = mb_strtolower(trim(sc_cms_str($dh['name'] ?? '')), 'UTF-8');
            if ($dk === $targetKey || $dk2 === $targetKey) {
                continue;
            }
            $filtered[] = $dh;
        }
        $filtered[] = [
            'name'    => $targetName,
            'deleted' => true,
        ];
        $cmsHz['hotels'] = $filtered;

        if (!sc_cms_save('hotel_zones', $cmsHz, "Deleted Sharm hotel '{$targetName}'")) {
            sc_admin_error('Failed to delete hotel.', 500);
        }
        $updatedHz = sc_rh_load_hotel_zones();
        sc_admin_json([
            'deleted' => $targetName,
            'hotels'  => $updatedHz['hotels'],
        ]);
    }

    // Apply zone updates if present (`zones`, `zone_updates`, or single `zone_id` + `pickup`/`label`/`drive`)
    $zoneMap = null;
    if (isset($body['zones']) && is_array($body['zones'])) {
        $zoneMap = $body['zones'];
    } elseif (isset($body['zone_updates']) && is_array($body['zone_updates'])) {
        $zoneMap = $body['zone_updates'];
    } elseif (in_array($subAction, ['save_zones', 'save_zone', 'update_zone', 'update_zones'], true)) {
        $singleZk = strtolower(trim(sc_cms_str($body['zone_id'] ?? ($body['zone'] ?? ($body['id'] ?? '')))));
        if ($singleZk !== '') {
            $zoneMap = [$singleZk => $body];
        }
    }
    if (is_array($zoneMap) && $zoneMap !== []) {
        sc_rh_merge_zone_updates($cmsHz, $zoneMap, $validZones);
    }

    // Apply hotel upsert if present
    $hotelInput = null;
    if (isset($body['hotel']) && is_array($body['hotel'])) {
        $hotelInput = $body['hotel'];
    } elseif (!in_array($subAction, ['save_zones', 'save_zone', 'update_zone', 'update_zones'], true) && !empty($body['name'])) {
        $hotelInput = [
            'name'          => $body['name'],
            'original_name' => $body['original_name'] ?? $body['name'],
            'zone'          => $body['zone'] ?? '',
            'kw'            => $body['kw'] ?? '',
            'onsite'        => !empty($body['onsite']),
        ];
    }

    if ($hotelInput !== null) {
        $hName = trim(sc_cms_str($hotelInput['name'] ?? ''));
        $origName = trim(sc_cms_str($hotelInput['original_name'] ?? $hName)) ?: $hName;
        $hZone = strtolower(trim(sc_cms_str($hotelInput['zone'] ?? '')));
        $hKw = trim(sc_cms_str($hotelInput['kw'] ?? ''));
        $hOnsite = !empty($hotelInput['onsite']);

        if ($hName === '') {
            sc_admin_error('Hotel resort name cannot be empty.', 422);
        }
        if ($hZone === '' || !in_array($hZone, $validZones, true)) {
            sc_admin_error("Invalid hotel pickup zone '{$hZone}'. Must be one of: " . implode(', ', $validZones) . '.', 422);
        }

        $matchKey = mb_strtolower($origName, 'UTF-8');
        $newKey = mb_strtolower($hName, 'UTF-8');
        $newRow = [
            'name'          => $hName,
            'original_name' => $origName,
            'zone'          => $hZone,
            'kw'            => $hKw,
            'onsite'        => $hOnsite,
        ];

        $replaced = false;
        foreach ($cmsHz['hotels'] as $idx => $dh) {
            if (!is_array($dh)) {
                continue;
            }
            $dkOrig = mb_strtolower(trim(sc_cms_str($dh['original_name'] ?? ($dh['name'] ?? ''))), 'UTF-8');
            $dkCur = mb_strtolower(trim(sc_cms_str($dh['name'] ?? '')), 'UTF-8');
            if ($dkOrig === $matchKey || $dkCur === $matchKey || $dkCur === $newKey) {
                $cmsHz['hotels'][$idx] = $newRow;
                $replaced = true;
                break;
            }
        }
        if (!$replaced) {
            $cmsHz['hotels'][] = $newRow;
        }
    }

    if (!sc_cms_save('hotel_zones', $cmsHz, 'Updated Sharm hotel pickup zones & resorts')) {
        sc_admin_error('Failed to save hotel pickup zones.', 500);
    }

    $updatedHz = sc_rh_load_hotel_zones();
    sc_admin_json([
        'zones'  => $updatedHz['zones'],
        'hotels' => $updatedHz['hotels'],
    ]);
}

sc_admin_error("Unknown reviews/hotels action '{$action}'.", 404);
