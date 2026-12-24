<?php
/**
 * New Year 2027 Global Celebration Theme & Campaign Renderers
 * - `ny2027_rtl_html()`: XSS-safe HTML escaping + `<bdi dir="ltr">` isolation for LTR tokens.
 * - `ny2027_countdown_html()`: Cairo-time (`2027-01-01T00:00:00+02:00`) countdown (mini + full).
 * - `ny2027_catalog_kits()`: 4 "Start the Year Right" starter kits mapped 100% to `data/catalog.php`.
 * - `ny2027_render_homepage_spotlight()`: Compact NY2027 band for `index.php`.
 * - `ny2027_render_hub()`: Complete `/new-year-2027` 8-language campaign hub.
 */
declare(strict_types=1);

require_once __DIR__ . '/components.php';
require_once __DIR__ . '/google_reviews.php';
require_once __DIR__ . '/tripadvisor_reviews.php';

if (!function_exists('ny2027_season_active')) {
    /**
     * Cairo-timezone date gate for New Year 2027 visual celebrations (Baba Noel cap logo,
     * evergreen/poinsettia greenery, festive ribbon, and ny2027-festive.css).
     * Active through 2027-01-15T23:59:59+02:00 (Africa/Cairo) by default.
     * Supports env overrides: NY2027_FESTIVE_MODE ('on'|'off'), NY2027_FESTIVE_NOW, NY2027_FESTIVE_UNTIL.
     */
    function ny2027_season_active(): bool
    {
        $modeRaw = getenv('NY2027_FESTIVE_MODE');
        $mode = strtolower(trim($modeRaw === false ? '' : $modeRaw));
        if (in_array($mode, ['on', '1', 'true', 'yes'], true)) {
            return true;
        }
        if (in_array($mode, ['off', '0', 'false', 'no'], true)) {
            return false;
        }
        $tz = new \DateTimeZone('Africa/Cairo');
        $untilRaw = trim((string) (getenv('NY2027_FESTIVE_UNTIL') ?: '2027-01-15T23:59:59+02:00'));
        $nowRaw = trim((string) (getenv('NY2027_FESTIVE_NOW') ?: ''));
        try {
            $untilDt = new \DateTimeImmutable($untilRaw, $tz);
            $nowDt = $nowRaw !== '' ? new \DateTimeImmutable($nowRaw, $tz) : new \DateTimeImmutable('now', $tz);
            return $nowDt->getTimestamp() <= $untilDt->getTimestamp();
        } catch (\Throwable $e) {
            return time() <= 1800050399; // 2027-01-15T23:59:59+02:00 fallback
        }
    }
}

if (!function_exists('ny2027_peak_boat_active')) {
    /**
     * Cairo-timezone date gate for peak holiday private boat pricing:
     * 2026-12-24T00:00:00+02:00 through 2027-01-10T23:59:59+02:00 inclusive.
     * During this window, only M/Y Nizar (€850 full day) is offered for private boat charters.
     */
    function ny2027_peak_boat_active(): bool
    {
        $tz = new \DateTimeZone('Africa/Cairo');
        $nowRaw = trim((string) (getenv('NY2027_FESTIVE_NOW') ?: ''));
        try {
            $startDt = new \DateTimeImmutable('2026-12-24T00:00:00+02:00', $tz);
            $endDt = new \DateTimeImmutable('2027-01-10T23:59:59+02:00', $tz);
            $nowDt = $nowRaw !== '' ? new \DateTimeImmutable($nowRaw, $tz) : new \DateTimeImmutable('now', $tz);
            $ts = $nowDt->getTimestamp();
            return $ts >= $startDt->getTimestamp() && $ts <= $endDt->getTimestamp();
        } catch (\Throwable $e) {
            $ts = time();
            return $ts >= 1798063200 && $ts <= 1799618399;
        }
    }
}

if (!function_exists('ny2027_site_logo_rel')) {
    /** Returns seasonal transparent Baba Noel cap logo path while active, else canonical logo.jpg. */
    function ny2027_site_logo_rel(): string
    {
        if (ny2027_season_active() && is_file(ROOT_DIR . '/assets/images/logo-ny2027.png')) {
            return 'images/logo-ny2027.png';
        }
        return 'images/logo.jpg';
    }
}

if (!function_exists('ny2027_site_logo_alt')) {
    /** Returns 8-language localized logo alt text (seasonal suffix only while ny2027_season_active() is true). */
    function ny2027_site_logo_alt(): string
    {
        if (!ny2027_season_active()) {
            return SITE_NAME;
        }
        $suffix = loc([
            'en' => 'New Year 2027',
            'ru' => 'Новый год 2027',
            'it' => 'Capodanno 2027',
            'pl' => 'Nowy Rok 2027',
            'de' => 'Neujahr 2027',
            'fr' => 'Nouvel An 2027',
            'ar' => 'رأس السنة 2027',
            'zh' => '2027新年',
        ]);
        return SITE_NAME . ' — ' . $suffix;
    }
}

if (!function_exists('ny2027_render_festive_divider')) {
    /** Decorative pine & poinsettia garland divider rendered only while ny2027_season_active() is true. */
    function ny2027_render_festive_divider(): string
    {
        if (!ny2027_season_active()) {
            return '';
        }
        $src = e(asset('images/creatives/sea-college-dive-club-sharm-el-sheikh-ny2027-garland-pine-poinsettia-01.webp'));
        return '<div class="ny2027-divider no-print" aria-hidden="true">'
            . '<img src="' . $src . '" alt="" width="1600" height="220" loading="lazy" decoding="async" aria-hidden="true">'
            . '</div>' . "\n";
    }
}

if (!function_exists('ny2027_rtl_html')) {
    /**
     * Escape plain text with `e()` and isolate LTR tokens (prices, ratings, temps, depths,
     * years, phones, emails, @handles, #hashtags, URLs, currency codes) inside `<bdi dir="ltr">`.
     * Preserves Arabic `الـPADI` unbroken for natural ligature shaping.
     */
    function ny2027_rtl_html(string $text): string
    {
        if ($text === '') {
            return '';
        }
        $pattern = '~(?:'
            . 'https?://[^\s<>"\']+'
            . '|[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}'
            . '|\+\d[\d\s\-().]{6,}\d'
            . '|[@#][A-Za-z0-9_.\-]+'
            . '|(?:[+\-]?\s*[€$£]\s*\d[\d,.]*(?:\s*[–\-]\s*[€$£]?\s*\d[\d,.]*)?(?:\s*/\s*[A-Za-z]+)?|\d[\d,.]*\s*[€$£](?:\s*[–\-]\s*\d[\d,.]*\s*[€$£])?(?:\s*/\s*[A-Za-z]+)?)'
            . '|\d+(?:\.\d+)?\s*(?:★|/\s*5(?:\.0)?)'
            . '|\d+\s*[×x]\s*\d+'
            . '|(?:<\s*|>\s*)?\d+(?:\s*[–\-]\s*\d+)?\s*(?:°[CF]|mm\b|min\b|m\b|h\b|%)'
            . '|(?:<\s*|>\s*)\d+\s*(?:M\b|m\b)?'
            . '|\b20\d{2}-\d{2}-\d{2}(?:\s+\d{2}:\d{2})?\b'
            . '|\b\d{2}:\d{2}\b'
            . '|\bUTC[+\-]?\d+\b'
            . '|\b\d{1,3}(?:,\d{3})+\+?|\b\d+\+'
            . '|\b20\d{2}\b'
            . '|\b(?:1-on-1|4:1|XS[–\-]3XL|EUR/USD/GBP/EGP|EUR|USD|GBP|EGP|Q[1-4]|VIP|PNG|PADI\s*5★|CDWS)\b'
            . ')~u';

        if (!preg_match_all($pattern, $text, $matches, PREG_OFFSET_CAPTURE)) {
            return e($text);
        }
        $out = '';
        $pos = 0;
        foreach ($matches[0] as [$tok, $offset]) {
            if ($offset > $pos) {
                $out .= e(substr($text, $pos, $offset - $pos));
            }
            $out .= '<bdi dir="ltr">' . e($tok) . '</bdi>';
            $pos = $offset + strlen($tok);
        }
        if ($pos < strlen($text)) {
            $out .= e(substr($text, $pos));
        }
        return $out;
    }
}

if (!function_exists('ny2027_countdown_html')) {
    /** Server-initialized + live JS Cairo countdown targeting 2027-01-01T00:00:00+02:00. */
    function ny2027_countdown_html(string $variant = 'full', string $idSuffix = 'hub'): string
    {
        $targetTs = 1798754400; // 2027-01-01T00:00:00+02:00 (Africa/Cairo)
        $diff = max(0, $targetTs - time());
        $isLive = ($diff <= 0);
        $d = intdiv($diff, 86400);
        $h = intdiv($diff % 86400, 3600);
        $m = intdiv($diff % 3600, 60);
        $s = $diff % 60;
        $dStr = str_pad((string) $d, 2, '0', STR_PAD_LEFT);
        $hStr = str_pad((string) $h, 2, '0', STR_PAD_LEFT);
        $mStr = str_pad((string) $m, 2, '0', STR_PAD_LEFT);
        $sStr = str_pad((string) $s, 2, '0', STR_PAD_LEFT);

        if ($variant === 'mini') {
            ob_start(); ?>
            <a class="ny2027-bar__cd" href="<?= e(page_link('/new-year-2027')) ?>" data-ny2027-countdown="mini" data-target="2027-01-01T00:00:00+02:00" data-track="cta_click" data-placement="ny2027_bar_cd" aria-label="<?= te('ny2027_cd_title') ?>">
              <span class="ny2027-cd__mini" data-cd-grid<?= $isLive ? ' hidden' : '' ?>>
                <bdi dir="ltr"><span data-cd-d><?= e($dStr) ?></span></bdi>
                <span class="ny2027-cd__mini-u"><?= te('ny2027_cd_days') ?></span>
                <bdi dir="ltr"><span data-cd-h><?= e($hStr) ?></span>:<span data-cd-m><?= e($mStr) ?></span>:<span data-cd-s><?= e($sStr) ?></span></bdi>
              </span>
              <span class="ny2027-cd__mini-live" data-cd-live<?= $isLive ? '' : ' hidden' ?>>✨ <bdi dir="ltr">2027</bdi></span>
            </a>
            <?php
            return (string) ob_get_clean();
        }

        ob_start(); ?>
        <div class="ny2027-cd" id="ny2027-cd-<?= e($idSuffix) ?>" data-ny2027-countdown="full" data-target="2027-01-01T00:00:00+02:00">
          <div class="ny2027-cd__head">
            <strong class="ny2027-cd__title"><?= ny2027_rtl_html(t('ny2027_cd_title')) ?></strong>
            <small class="ny2027-cd__sub"><?= ny2027_rtl_html(t('ny2027_cd_sub')) ?></small>
          </div>
          <div class="ny2027-cd__grid" data-cd-grid<?= $isLive ? ' hidden' : '' ?>>
            <div class="ny2027-cd__tile"><strong data-cd-d><bdi dir="ltr"><?= e($dStr) ?></bdi></strong><span><?= te('ny2027_cd_days') ?></span></div>
            <div class="ny2027-cd__tile"><strong data-cd-h><bdi dir="ltr"><?= e($hStr) ?></bdi></strong><span><?= te('ny2027_cd_hrs') ?></span></div>
            <div class="ny2027-cd__tile"><strong data-cd-m><bdi dir="ltr"><?= e($mStr) ?></bdi></strong><span><?= te('ny2027_cd_min') ?></span></div>
            <div class="ny2027-cd__tile"><strong data-cd-s><bdi dir="ltr"><?= e($sStr) ?></bdi></strong><span><?= te('ny2027_cd_sec') ?></span></div>
          </div>
          <div class="ny2027-cd__live" data-cd-live<?= $isLive ? '' : ' hidden' ?>><?= ny2027_rtl_html(t('ny2027_cd_live')) ?></div>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('ny2027_catalog_kits')) {
    /**
     * Build the 4 curated "Start the Year Right" starter kits dynamically from `$catalog`
     * so live EUR prices, bundle savings, and CMS overrides stay 100% synced.
     */
    function ny2027_catalog_kits(array $catalog): array
    {
        $all = catalog_all_items($catalog);
        $defs = [
            [
                'key'      => 'first_breath_reset',
                'icon'     => '🫧',
                'badge'    => 'ny2027_kit_1_badge',
                'title'    => 'ny2027_kit_1_t',
                'desc'     => 'ny2027_kit_1_d',
                'perk'     => 'ny2027_kit_1_perk',
                'ids'      => ['dsd-quick-reef'],
                'alt_id'   => 'dsd-2-boat',
                'alt_key'  => 'ny2027_kit_1_alt',
                'wa_topic' => 'NY2027 Kit #1: First-Breath Reset (House Reef €30)',
            ],
            [
                'key'      => 'restart_fins_refresher',
                'icon'     => '🔄',
                'badge'    => 'ny2027_kit_2_badge',
                'title'    => 'ny2027_kit_2_t',
                'desc'     => 'ny2027_kit_2_d',
                'perk'     => 'ny2027_kit_2_perk',
                'ids'      => ['check-dive', 'dive-2'],
                'alt_id'   => 'scuba-review',
                'alt_key'  => 'ny2027_kit_2_alt',
                'wa_topic' => 'NY2027 Kit #2: Restart Your Fins Refresher (Check Dive + 2 Dives)',
            ],
            [
                'key'      => 'zero_to_30m_resolution',
                'icon'     => '🎓',
                'badge'    => 'ny2027_kit_3_badge',
                'title'    => 'ny2027_kit_3_t',
                'desc'     => 'ny2027_kit_3_d',
                'perk'     => 'ny2027_kit_3_perk',
                'ids'      => ['bundle-mega'],
                'alt_id'   => '',
                'alt_key'  => '',
                'wa_topic' => 'NY2027 Kit #3: Zero-to-30m Mega Resolution Bundle (€600)',
            ],
            [
                'key'      => 'family_couples_same_boat',
                'icon'     => '⛵',
                'badge'    => 'ny2027_kit_4_badge',
                'title'    => 'ny2027_kit_4_t',
                'desc'     => 'ny2027_kit_4_d',
                'perk'     => 'ny2027_kit_4_perk',
                'ids'      => ['dsd-2-boat', 'snork-ras-adult'],
                'alt_id'   => 'speed-2h',
                'alt_key'  => 'ny2027_kit_4_alt',
                'wa_topic' => 'NY2027 Kit #4: Family & Couples Same-Boat Kit',
            ],
        ];

        $kits = [];
        foreach ($defs as $d) {
            $items = [];
            $kitItemsPayload = [];
            $totalEur = 0.0;
            $saveEur = 0.0;
            foreach ($d['ids'] as $cid) {
                if (!isset($all[$cid])) {
                    continue;
                }
                $it = $all[$cid];
                $p = isset($it['price']) && is_numeric($it['price']) ? (float) $it['price'] : 0.0;
                $totalEur += $p;
                if (!empty($it['save']) && is_numeric($it['save'])) {
                    $saveEur += (float) $it['save'];
                }
                $items[] = $it;
                $kitItemsPayload[] = [
                    'id'    => (string) $it['id'],
                    'name'  => item_name($it),
                    'price' => $p,
                    'qty'   => 1,
                ];
            }
            if (!$items) {
                continue;
            }
            $altItem = ($d['alt_id'] !== '' && isset($all[$d['alt_id']])) ? $all[$d['alt_id']] : null;
            $kits[] = [
                'key'         => $d['key'],
                'icon'        => $d['icon'],
                'badge'       => t($d['badge']),
                'title'       => t($d['title']),
                'desc'        => t($d['desc']),
                'perk'        => t($d['perk']),
                'items'       => $items,
                'payload'     => $kitItemsPayload,
                'total_eur'   => $totalEur,
                'save_eur'    => $saveEur,
                'single_item' => count($items) === 1 ? $items[0] : null,
                'alt_item'    => $altItem,
                'alt_label'   => $d['alt_key'] !== '' ? t($d['alt_key']) : '',
                'wa_topic'    => $d['wa_topic'],
            ];
        }
        return $kits;
    }
}

if (!function_exists('ny2027_render_homepage_spotlight')) {
    /** Compact celebratory NY2027 Spotlight band rendered on `index.php` after `#padi-journey-section`. */
    function ny2027_render_homepage_spotlight(array $catalog, array $galData): string
    {
        $gbp = gbp_reviews_data();
        $ratingStr = number_format((float) ($gbp['rating'] ?? 4.9), 1);
        $countStr = number_format((int) ($gbp['review_count'] ?? 3270));
        $all = catalog_all_items($catalog);
        $mega = $all['bundle-mega'] ?? null;
        $megaPrice = $mega ? (float) $mega['price'] : 600.0;
        $megaSave = $mega ? (float) ($mega['save'] ?? 90) : 90.0;

        $isFestive = ny2027_season_active();
        ob_start(); ?>
        <section class="section ny2027-spot<?= $isFestive ? ' ny2027-spot--festive' : '' ?>" id="ny2027-spotlight" aria-labelledby="ny2027-spot-h">
          <div class="container">
            <div class="ny2027-spot__shell">
              <?php if ($isFestive): ?>
                <img class="ny2027-garland-top no-print" src="<?= e(asset('images/creatives/sea-college-dive-club-sharm-el-sheikh-ny2027-garland-pine-poinsettia-01.webp')) ?>" alt="" width="1600" height="220" loading="lazy" decoding="async" aria-hidden="true">
                <img class="ny2027-corner-decor ny2027-corner-decor--tl no-print" src="<?= e(asset('images/creatives/sea-college-dive-club-sharm-el-sheikh-ny2027-corner-poinsettia-left-01.webp')) ?>" alt="" width="520" height="420" loading="lazy" decoding="async" aria-hidden="true">
                <img class="ny2027-corner-decor ny2027-corner-decor--tr no-print" src="<?= e(asset('images/creatives/sea-college-dive-club-sharm-el-sheikh-ny2027-corner-poinsettia-right-01.webp')) ?>" alt="" width="520" height="420" loading="lazy" decoding="async" aria-hidden="true">
                <img class="ny2027-spot__tree no-print" src="<?= e(asset('images/creatives/sea-college-dive-club-sharm-el-sheikh-ny2027-evergreen-tree-01.webp')) ?>" alt="" width="420" height="620" loading="lazy" decoding="async" aria-hidden="true">
              <?php endif; ?>
              <div class="ny2027-spot__top">
                <div class="ny2027-spot__intro">
                  <?php if ($isFestive): ?>
                    <div class="ny2027-hub-wreath-row">
                      <span class="ny2027-wreath-badge no-print" aria-hidden="true">
                        <img class="ny2027-wreath-badge__ring" src="<?= e(asset('images/creatives/sea-college-dive-club-sharm-el-sheikh-ny2027-wreath-evergreen-holly-01.webp')) ?>" alt="" width="560" height="560" loading="lazy" decoding="async" aria-hidden="true">
                        <img class="ny2027-wreath-badge__logo" src="<?= e(asset('images/logo-ny2027.png')) ?>" alt="" width="512" height="512" loading="lazy" decoding="async" aria-hidden="true">
                      </span>
                      <p class="eyebrow ny2027-eyebrow"><?= ny2027_rtl_html(t('ny2027_spot_eyebrow')) ?></p>
                    </div>
                  <?php else: ?>
                    <p class="eyebrow ny2027-eyebrow"><?= ny2027_rtl_html(t('ny2027_spot_eyebrow')) ?></p>
                  <?php endif; ?>
                  <h2 id="ny2027-spot-h" dir="auto"><?= ny2027_rtl_html(t('ny2027_spot_title')) ?></h2>
                  <p dir="auto"><?= ny2027_rtl_html(t('ny2027_spot_sub')) ?></p>
                  <div class="ny2027-spot__chips">
                    <span class="ny2027-pill"><bdi dir="ltr"><?= e($ratingStr) ?>★ · <?= e($countStr) ?>+</bdi> Google</span>
                    <span class="ny2027-pill">☀️ <?= ny2027_rtl_html(t('ny2027_winter_jan')) ?></span>
                    <span class="ny2027-pill">💶 <bdi dir="ltr" data-eur="<?= e((string) $megaPrice) ?>"><?= e(money($megaPrice)) ?></bdi> · <?= te('save') ?> <bdi dir="ltr" data-eur="<?= e((string) $megaSave) ?>"><?= e(money($megaSave)) ?></bdi></span>
                  </div>
                </div>
                <div class="ny2027-spot__media">
                  <figure class="ny2027-spot__photo">
                    <?= sc_picture('images/clients/sea-college-dive-club-sharm-el-sheikh-clients-couple-heart-reef-dec2026-01.jpg', loc([
                        'en' => 'Two smiling divers holding hands in a heart gesture above Red Sea coral reef with Sea College Dive Club, Sharm El Sheikh',
                        'ru' => 'Два улыбающихся дайвера держатся за руки над коралловым рифом Красного моря с Sea College Dive Club, Шарм-эль-Шейх',
                        'it' => 'Due subacquei sorridenti fanno il segno del cuore sopra la barriera corallina del Mar Rosso — Sea College Dive Club, Sharm El Sheikh',
                        'pl' => 'Dwoje uśmiechniętych nurków tworzących serce nad rafą Morza Czerwonego — Sea College Dive Club, Szarm el-Szejk',
                        'de' => 'Zwei lächelnde Taucher formen ein Herz über dem Korallenriff im Roten Meer — Sea College Dive Club, Scharm El-Scheich',
                        'fr' => 'Deux plongeurs souriants formant un cœur au-dessus du récif de Mer Rouge — Sea College Dive Club, Charm el-Cheikh',
                        'ar' => 'غواصان مبتسمان يشكلان قلباً بأيديهما فوق شعاب البحر الأحمر المرجانية — Sea College Dive Club، شرم الشيخ',
                        'zh' => '两位微笑潜水员在红海珊瑚礁上方比心 — 沙姆沙伊赫 Sea College Dive Club',
                    ]), 1400, 788, ['loading' => 'lazy', 'sizes' => '(max-width: 899px) 90vw, 420px']) ?>
                    <figcaption><bdi dir="ltr">#SeaCollege2027</bdi> · <?= te('location_sharm') ?></figcaption>
                  </figure>
                  <?= ny2027_countdown_html('full', 'home') ?>
                </div>
              </div>

              <div class="ny2027-spot__cards">
                <article class="ny2027-spot__card">
                  <span class="ny2027-tag"><?= ny2027_rtl_html(t('ny2027_spot_c1_tag')) ?></span>
                  <h3 dir="auto"><?= ny2027_rtl_html(t('ny2027_spot_c1_t')) ?></h3>
                  <p dir="auto"><?= ny2027_rtl_html(t('ny2027_spot_c1_d')) ?></p>
                </article>
                <article class="ny2027-spot__card">
                  <span class="ny2027-tag"><?= ny2027_rtl_html(t('ny2027_spot_c2_tag')) ?></span>
                  <h3 dir="auto"><?= ny2027_rtl_html(t('ny2027_spot_c2_t')) ?></h3>
                  <p dir="auto"><?= ny2027_rtl_html(t('ny2027_spot_c2_d')) ?></p>
                </article>
                <article class="ny2027-spot__card">
                  <span class="ny2027-tag"><?= ny2027_rtl_html(t('ny2027_spot_c3_tag')) ?></span>
                  <h3 dir="auto"><?= ny2027_rtl_html(t('ny2027_spot_c3_t')) ?></h3>
                  <p dir="auto"><?= ny2027_rtl_html(t('ny2027_spot_c3_d')) ?></p>
                </article>
              </div>

              <div class="ny2027-spot__actions">
                <a class="btn btn--ny2027-gold btn--lg" href="<?= e(page_link('/new-year-2027')) ?>" data-track="cta_click" data-placement="ny2027_spot_hub">✨ <?= ny2027_rtl_html(t('ny2027_spot_cta_hub')) ?> <?= e(sc_arrow_next()) ?></a>
                <button type="button" class="btn btn--ghost btn--lg" data-lara-toggle aria-controls="lara-drawer" aria-expanded="false">💬 <?= ny2027_rtl_html(t('ny2027_spot_cta_lara')) ?></button>
                <a class="btn btn--wa btn--lg" href="<?= e(lara_whatsapp_link('New Year 2027 Campaign', 'ny2027_campaign_wa')) ?>" target="_blank" rel="noopener" data-track="whatsapp_click" data-placement="ny2027_campaign_wa">
                  <?php include ROOT_DIR . '/assets/images/icon-whatsapp.svg'; ?><span><?= te('lara_wa_cta') ?></span>
                </a>
              </div>
            </div>
          </div>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('ny2027_render_hub')) {
    /** Complete `/new-year-2027` 8-language Campaign Hub renderer. */
    function ny2027_render_hub(array $catalog, array $galData, array $sitesData, array $breadcrumbs): string
    {
        $all = catalog_all_items($catalog);
        $gbp = gbp_reviews_data();
        $ta = ta_reviews_data();
        $gbpRating = number_format((float) ($gbp['rating'] ?? 4.9), 1);
        $gbpCount = number_format((int) ($gbp['review_count'] ?? 3270));
        $taRating = number_format((float) ($ta['rating'] ?? 4.9), 1);
        $taCount = number_format((int) ($ta['review_count'] ?? 129));

        $kits = ny2027_catalog_kits($catalog);

        $goals = [
            'first_breath' => [
                'icon' => '🫧',
                'title' => t('ny2027_ch_opt_1_t'),
                'desc'  => t('ny2027_ch_opt_1_d'),
                'why'   => t('ny2027_ch_opt_1_why'),
                'sku'   => 'dsd-quick-reef',
                'base'  => 42,
            ],
            'zero_to_30m' => [
                'icon' => '🎓',
                'title' => t('ny2027_ch_opt_2_t'),
                'desc'  => t('ny2027_ch_opt_2_d'),
                'why'   => t('ny2027_ch_opt_2_why'),
                'sku'   => 'bundle-mega',
                'base'  => 58,
            ],
            'tiran_wrecks' => [
                'icon' => '⚓',
                'title' => t('ny2027_ch_opt_3_t'),
                'desc'  => t('ny2027_ch_opt_3_d'),
                'why'   => t('ny2027_ch_opt_3_why'),
                'sku'   => 'dive-6',
                'base'  => 64,
            ],
            'family_yacht' => [
                'icon' => '⛵',
                'title' => t('ny2027_ch_opt_4_t'),
                'desc'  => t('ny2027_ch_opt_4_d'),
                'why'   => t('ny2027_ch_opt_4_why'),
                'sku'   => 'snork-ras-adult',
                'base'  => 49,
            ],
        ];

        $goalsPayload = [];
        $baselineTotal = 0;
        $baselineCounts = [];
        foreach ($goals as $gid => $g) {
            $baselineTotal += $g['base'];
            $baselineCounts[$gid] = $g['base'];
            $it = $all[$g['sku']] ?? null;
            $goalsPayload[$gid] = [
                'id'       => $gid,
                'icon'     => $g['icon'],
                'title'    => $g['title'],
                'why'      => $g['why'],
                'sku'      => $g['sku'],
                'itemName' => $it ? item_name($it) : $g['title'],
                'price'    => $it && is_numeric($it['price'] ?? null) ? (float) $it['price'] : 0,
                'save'     => $it && !empty($it['save']) ? (float) $it['save'] : 0,
                'url'      => $it ? item_url($it) : page_link('/prices'),
            ];
        }

        $challengeCfg = e((string) json_encode([
            'endpoint'       => '/handlers/ny2027_engage.php',
            'csrf'           => csrf_token(),
            'lang'           => LANG,
            'isRtl'          => IS_RTL,
            'waBase'         => lara_whatsapp_link('', 'ny2027_challenge_wa'),
            'goals'          => $goalsPayload,
            'baselineCounts' => $baselineCounts,
            'baselineTotal'  => $baselineTotal,
            'i18n' => [
                'votesLbl'   => t('ny2027_ch_votes_lbl'),
                'recLbl'     => t('ny2027_ch_rec_lbl'),
                'savedOk'    => t('ny2027_ch_saved_ok'),
                'voteOk'     => t('ny2027_ch_vote_ok'),
                'pickFirst'  => t('ny2027_ch_pick_first'),
                'errGeneric' => t('ny2027_ch_err_generic'),
                'details'    => t('cta_details'),
                'add'        => t('add_to_booking'),
                'added'      => t('added'),
                'save'       => t('save'),
                'waBtn'      => t('ny2027_ch_wa_btn'),
            ],
        ], JSON_UNESCAPED_UNICODE));

        $cardCfg = e((string) json_encode([
            'lang'    => LANG,
            'isRtl'   => IS_RTL,
            'logoSrc' => '/assets/images/logo.png',
            'themes'  => [
                'first_breath' => ['title' => t('ny2027_ch_opt_1_t'), 'sub' => t('ny2027_res_1_t'), 'badge' => t('ny2027_card_t1_badge')],
                'zero_to_30m'  => ['title' => t('ny2027_ch_opt_2_t'), 'sub' => t('ny2027_kit_3_t'), 'badge' => t('ny2027_card_t2_badge')],
                'tiran_wrecks' => ['title' => t('ny2027_ch_opt_3_t'), 'sub' => t('ny2027_card_t3_sub'), 'badge' => t('ny2027_card_t3_badge')],
                'family_yacht' => ['title' => t('ny2027_ch_opt_4_t'), 'sub' => t('ny2027_card_t4_sub'), 'badge' => t('ny2027_card_t4_badge')],
            ],
            'labels' => [
                'kicker'    => t('ny2027_card_kicker'),
                'year'      => '2027',
                'stats'     => t('ny2027_card_stats', ['rating' => $gbpRating, 'count' => $gbpCount]),
                'handle'    => '@seacollege.diveclub · #SeaCollege2027 · seacollegediveclub.com',
                'diverPre'  => t('ny2027_card_goal_pre'),
                'ready'     => t('ny2027_card_ready'),
                'copied'    => t('ny2027_copied_btn'),
            ],
        ], JSON_UNESCAPED_UNICODE));

        $months = $sitesData['months'] ?? [];
        $dec = $months[11] ?? ['water' => 24, 'air' => 23, 'vis' => '25–35 m'];
        $jan = $months[0] ?? ['water' => 23, 'air' => 22, 'vis' => '25–35 m'];

        $captions = [
            ['tag' => t('ny2027_cap_1_tag'), 'text' => t('ny2027_cap_1_text')],
            ['tag' => t('ny2027_cap_2_tag'), 'text' => t('ny2027_cap_2_text')],
            ['tag' => t('ny2027_cap_3_tag'), 'text' => t('ny2027_cap_3_text')],
            ['tag' => t('ny2027_cap_4_tag'), 'text' => t('ny2027_cap_4_text')],
        ];

        $faqPairs = [
            [t('ny2027_faq_1_q'), t('ny2027_faq_1_a')],
            [t('ny2027_faq_2_q'), t('ny2027_faq_2_a')],
            [t('ny2027_faq_3_q'), t('ny2027_faq_3_a')],
            [t('ny2027_faq_4_q'), t('ny2027_faq_4_a')],
        ];

        $isFestive = ny2027_season_active();
        ob_start();
        ?>
        <!-- HERO + LIVE COUNTDOWN -->
        <section class="page-hero ny2027-hub-hero<?= $isFestive ? ' ny2027-hub-hero--festive' : '' ?>" id="ny2027-top">
          <?php if ($isFestive): ?>
            <img class="ny2027-hub-hero__garland no-print" src="<?= e(asset('images/creatives/sea-college-dive-club-sharm-el-sheikh-ny2027-garland-pine-poinsettia-01.webp')) ?>" alt="" width="1600" height="220" loading="eager" decoding="async" aria-hidden="true">
            <img class="ny2027-hub-hero__corner ny2027-hub-hero__corner--tl no-print" src="<?= e(asset('images/creatives/sea-college-dive-club-sharm-el-sheikh-ny2027-corner-poinsettia-left-01.webp')) ?>" alt="" width="520" height="420" loading="lazy" decoding="async" aria-hidden="true">
            <img class="ny2027-hub-hero__corner ny2027-hub-hero__corner--tr no-print" src="<?= e(asset('images/creatives/sea-college-dive-club-sharm-el-sheikh-ny2027-corner-poinsettia-right-01.webp')) ?>" alt="" width="520" height="420" loading="lazy" decoding="async" aria-hidden="true">
            <img class="ny2027-hub-hero__tree ny2027-hub-hero__tree--left no-print" src="<?= e(asset('images/creatives/sea-college-dive-club-sharm-el-sheikh-ny2027-evergreen-tree-01.webp')) ?>" alt="" width="420" height="620" loading="lazy" decoding="async" aria-hidden="true">
            <img class="ny2027-hub-hero__tree ny2027-hub-hero__tree--right no-print" src="<?= e(asset('images/creatives/sea-college-dive-club-sharm-el-sheikh-ny2027-evergreen-tree-01.webp')) ?>" alt="" width="420" height="620" loading="lazy" decoding="async" aria-hidden="true">
          <?php endif; ?>
          <div class="container">
            <?= breadcrumbs_html($breadcrumbs, true) ?>
            <div class="ny2027-hub-hero__grid">
              <div class="ny2027-hub-hero__copy">
                <?php if ($isFestive): ?>
                  <div class="ny2027-hub-wreath-row">
                    <span class="ny2027-wreath-badge no-print" aria-hidden="true">
                      <img class="ny2027-wreath-badge__ring" src="<?= e(asset('images/creatives/sea-college-dive-club-sharm-el-sheikh-ny2027-wreath-evergreen-holly-01.webp')) ?>" alt="" width="560" height="560" loading="eager" decoding="async" aria-hidden="true">
                      <img class="ny2027-wreath-badge__logo" src="<?= e(asset('images/logo-ny2027.png')) ?>" alt="" width="512" height="512" loading="eager" decoding="async" aria-hidden="true">
                    </span>
                    <p class="eyebrow ny2027-eyebrow"><?= ny2027_rtl_html(t('ny2027_hub_eyebrow')) ?></p>
                  </div>
                <?php else: ?>
                  <p class="eyebrow ny2027-eyebrow"><?= ny2027_rtl_html(t('ny2027_hub_eyebrow')) ?></p>
                <?php endif; ?>
                <h1 dir="auto"><?= ny2027_rtl_html(t('ny2027_hub_title')) ?></h1>
                <p class="hero__sub" dir="auto"><?= ny2027_rtl_html(t('ny2027_hub_sub')) ?></p>

                <div class="ny2027-winter-strip" aria-label="<?= te('ny2027_winter_strip_title') ?>">
                  <span class="ny2027-winter-chip">☀️ <?= ny2027_rtl_html(t('ny2027_winter_dec')) ?></span>
                  <span class="ny2027-winter-chip">🌊 <?= ny2027_rtl_html(t('ny2027_winter_jan')) ?></span>
                  <span class="ny2027-winter-chip">👁️ <?= ny2027_rtl_html(t('ny2027_winter_vis')) ?></span>
                  <span class="ny2027-winter-chip">🤿 <?= ny2027_rtl_html(t('ny2027_winter_suit')) ?></span>
                </div>

                <nav class="chips no-print ny2027-jumps" aria-label="<?= te('ny2027_nav_title') ?>">
                  <a class="chip" href="#ny2027-review"><?= ny2027_rtl_html(t('ny2027_jump_review')) ?></a>
                  <a class="chip" href="#ny2027-resolutions"><?= ny2027_rtl_html(t('ny2027_jump_resolutions')) ?></a>
                  <a class="chip" href="#ny2027-kits"><?= ny2027_rtl_html(t('ny2027_jump_kits')) ?></a>
                  <a class="chip" href="#ny2027-challenge"><?= ny2027_rtl_html(t('ny2027_jump_challenge')) ?></a>
                  <a class="chip" href="#ny2027-vip"><?= ny2027_rtl_html(t('ny2027_jump_vip')) ?></a>
                  <a class="chip" href="#ny2027-social"><?= ny2027_rtl_html(t('ny2027_jump_share')) ?></a>
                </nav>

                <div class="hero__ctas">
                  <button type="button" class="btn btn--ny2027-gold btn--lg" data-lara-toggle aria-controls="lara-drawer" aria-expanded="false">💬 <?= ny2027_rtl_html(t('ny2027_hero_cta')) ?></button>
                  <a class="btn btn--wa btn--lg" href="<?= e(lara_whatsapp_link('New Year 2027 Sharm El Sheikh', 'ny2027_campaign_wa')) ?>" target="_blank" rel="noopener" data-track="whatsapp_click" data-placement="ny2027_campaign_wa">
                    <?php include ROOT_DIR . '/assets/images/icon-whatsapp.svg'; ?><span><?= te('lara_wa_cta') ?></span>
                  </a>
                </div>
              </div>

              <div class="ny2027-hub-hero__side">
                <figure class="ny2027-hub-hero__photo">
                  <?= sc_picture('images/clients/sea-college-real-guests-boat-group-red-sea.jpg', t('ny2027_hub_title') . ' — ' . SITE_NAME, 960, 690, ['loading' => 'eager', 'fetchpriority' => 'high', 'sizes' => '(max-width: 959px) 92vw, 46vw']) ?>
                  <figcaption>
                    <bdi dir="ltr"><?= e($gbpRating) ?>★ · <?= e($gbpCount) ?>+</bdi> ·
                    <?= ny2027_rtl_html(t('ny2027_winter_dec_m') . ' ' . (int) $dec['water'] . '°C / ' . t('ny2027_winter_jan_m') . ' ' . (int) $jan['water'] . '°C · ' . (string) $jan['vis']) ?>
                  </figcaption>
                </figure>
                <?= ny2027_countdown_html('full', 'hub') ?>
              </div>
            </div>
          </div>
        </section>

        <?= ny2027_render_festive_divider() ?>

        <!-- THEME 1: 2026 YEAR-IN-REVIEW & GLOBAL GRATITUDE (BEFORE HARD SALES) -->
        <section class="section ny2027-rev" id="ny2027-review">
          <div class="container">
            <header class="section__head">
              <p class="eyebrow ny2027-eyebrow"><?= ny2027_rtl_html(t('ny2027_rev_eyebrow')) ?></p>
              <h2 dir="auto"><?= ny2027_rtl_html(t('ny2027_rev_title')) ?></h2>
              <p class="ny2027-rev__letter" dir="auto"><?= ny2027_rtl_html(t('ny2027_rev_note')) ?></p>
              <p dir="auto"><?= ny2027_rtl_html(t('ny2027_rev_sub')) ?></p>
            </header>

            <div class="ny2027-stats-grid">
              <article class="card ny2027-stat">
                <strong class="ny2027-stat__val"><bdi dir="ltr"><?= e($gbpRating) ?>★ · <?= e($gbpCount) ?>+</bdi></strong>
                <span dir="auto"><?= ny2027_rtl_html(t('ny2027_rev_stat_gbp')) ?></span>
              </article>
              <article class="card ny2027-stat">
                <strong class="ny2027-stat__val"><bdi dir="ltr"><?= e($taRating) ?>/5 · <?= e($taCount) ?>+</bdi></strong>
                <span dir="auto"><?= ny2027_rtl_html(t('ny2027_rev_stat_ta')) ?></span>
              </article>
              <article class="card ny2027-stat">
                <strong class="ny2027-stat__val"><bdi dir="ltr">PADI 5★ · Adopt the Blue · CDWS</bdi></strong>
                <span dir="auto"><?= ny2027_rtl_html(t('ny2027_rev_stat_padi')) ?></span>
              </article>
              <article class="card ny2027-stat">
                <strong class="ny2027-stat__val"><bdi dir="ltr"><?= (int) $jan['water'] ?>–<?= (int) $dec['water'] ?>°C · <?= e((string) $jan['vis']) ?></bdi></strong>
                <span dir="auto"><?= ny2027_rtl_html(t('ny2027_rev_stat_winter')) ?></span>
              </article>
            </div>

            <div class="ny2027-rev__team card">
              <div>
                <h3 dir="auto">🏅 <?= ny2027_rtl_html(t('ny2027_rev_team_title')) ?></h3>
                <p dir="auto"><?= ny2027_rtl_html(t('ny2027_rev_team_desc')) ?></p>
              </div>
              <div class="ny2027-rev__team-btns">
                <a class="btn btn--primary btn--sm" href="<?= e(page_link('/gallery')) ?>"><?= ny2027_rtl_html(t('ny2027_rev_photos_cta_gal')) ?> <?= e(sc_arrow_next()) ?></a>
                <a class="btn btn--ghost btn--sm" href="<?= e(page_link('/creatives')) ?>"><?= ny2027_rtl_html(t('ny2027_rev_photos_cta_cre')) ?> <?= e(sc_arrow_next()) ?></a>
              </div>
            </div>

            <div class="ny2027-moments">
              <?php
              $moments = [
                  [
                      'img' => 'images/clients/sea-college-dive-club-sharm-el-sheikh-clients-couple-heart-reef-dec2026-01.jpg',
                      'w' => 1400,
                      'h' => 788,
                      'cap' => loc([
                          'en' => 'Recent couple dive in the crystal-clear Red Sea',
                          'ru' => 'Недавнее парное погружение в кристально чистом Красном море',
                          'it' => 'Recente immersione di coppia nel Mar Rosso cristallino',
                          'pl' => 'Niedawne nurkowanie dla par w krystalicznym Morzu Czerwonym',
                          'de' => 'Aktueller Paartauchgang im kristallklaren Roten Meer',
                          'fr' => 'Plongée en couple récente dans une Mer Rouge cristalline',
                          'ar' => 'غوصة زوجية حديثة في مياه البحر الأحمر الصافية',
                          'zh' => '近期双人清澈红海珊瑚潜',
                      ]),
                      'alt' => loc([
                          'en' => 'Two smiling divers holding hands in a heart gesture above Red Sea coral reef with Sea College Dive Club, Sharm El Sheikh',
                          'ru' => 'Два улыбающихся дайвера держатся за руки над коралловым рифом Красного моря с Sea College Dive Club, Шарм-эль-Шейх',
                          'it' => 'Due subacquei sorridenti fanno il segno del cuore sopra la barriera corallina del Mar Rosso — Sea College Dive Club, Sharm El Sheikh',
                          'pl' => 'Dwoje uśmiechniętych nurków tworzących serce nad rafą Morza Czerwonego — Sea College Dive Club, Szarm el-Szejk',
                          'de' => 'Zwei lächelnde Taucher formen ein Herz über dem Korallenriff im Roten Meer — Sea College Dive Club, Scharm El-Scheich',
                          'fr' => 'Deux plongeurs souriants formant un cœur au-dessus du récif de Mer Rouge — Sea College Dive Club, Charm el-Cheikh',
                          'ar' => 'غواصان مبتسمان يشكلان قلباً بأيديهما فوق شعاب البحر الأحمر المرجانية — Sea College Dive Club، شرم الشيخ',
                          'zh' => '两位微笑潜水员在红海珊瑚礁上方比心 — 沙姆沙伊赫 Sea College Dive Club',
                      ]),
                      'href' => page_link('/gallery', 'dec2026-clients'),
                  ],
                  [
                      'img' => 'images/clients/sea-college-dive-club-sharm-el-sheikh-clients-diver-sea-college-anthias-dec2026-14.jpg',
                      'w' => 1400,
                      'h' => 788,
                      'cap' => loc([
                          'en' => 'Guided small-group Red Sea reef diving with Sea College Dive Club',
                          'ru' => 'Погружения в малых группах на рифах Красного моря с Sea College Dive Club',
                          'it' => 'Immersioni guidate in piccoli gruppi sul reef del Mar Rosso con Sea College Dive Club',
                          'pl' => 'Nurkowania z przewodnikiem w małych grupach nad rafami Morza Czerwonego z Sea College Dive Club',
                          'de' => 'Geführtes Riff-Tauchen in kleinen Gruppen im Roten Meer mit Sea College Dive Club',
                          'fr' => 'Plongée guidée en petit groupe en Mer Rouge avec Sea College Dive Club',
                          'ar' => 'غوص في مجموعات صغيرة فوق شعاب البحر الأحمر مع Sea College Dive Club',
                          'zh' => '随 Sea College Dive Club 小团导潜红海珊瑚礁',
                      ]),
                      'alt' => loc([
                          'en' => 'Diver wearing Sea College Dive Club shirt hovering among orange anthias school — Sea College Dive Club, Sharm El Sheikh',
                          'ru' => 'Дайвер в футболке Sea College Dive Club среди стаи оранжевых антиасов — Шарм-эль-Шейх',
                          'it' => 'Subacqueo con maglia Sea College Dive Club tra un banco di anthias arancioni — Sharm El Sheikh',
                          'pl' => 'Nurek w koszulce Sea College Dive Club wśród ławicy pomarańczowych antiasów — Szarm el-Szejk',
                          'de' => 'Taucher im Sea College Dive Club Shirt inmitten orangefarbener Anthias — Scharm El-Scheich',
                          'fr' => 'Plongeur portant le t-shirt Sea College Dive Club parmi des anthias orange — Charm el-Cheikh',
                          'ar' => 'غواص يرتدي قميص Sea College Dive Club وسط سرب أسماك الأنثياس البرتقالية — شرم الشيخ',
                          'zh' => '身穿 Sea College Dive Club 上衣的潜水员置身橙色金花鲈鱼群中 — 沙姆沙伊赫',
                      ]),
                      'href' => page_link('/gallery', 'dec2026-clients'),
                  ],
                  [
                      'img' => 'images/clients/sea-college-dive-club-sharm-el-sheikh-clients-diver-table-coral-fish-dec2026-10.jpg',
                      'w' => 1400,
                      'h' => 788,
                      'cap' => loc([
                          'en' => 'Colorful reef shelf and clear visibility with our PADI guides',
                          'ru' => 'Яркий рифовый склон и отличная видимость с нашими гидами PADI',
                          'it' => 'Parete di corallo colorata e visibilità limpida con le nostre guide PADI',
                          'pl' => 'Kolorowa półka rafowa i czysta widoczność z naszymi przewodnikami PADI',
                          'de' => 'Buntes Riffplateau und klare Sicht mit unseren PADI-Guides',
                          'fr' => 'Plateau corallien coloré et visibilité limpide avec nos guides PADI',
                          'ar' => 'رف مرجاني ملون ورؤية صافية برفقة مرشدي الـPADI المعتمدين',
                          'zh' => '随我们的 PADI 教练探索缤纷珊瑚台地与澄澈能见度',
                      ]),
                      'alt' => loc([
                          'en' => 'Scuba diver floating above golden table coral with darting red fish — Sea College Dive Club, Sharm El Sheikh',
                          'ru' => 'Дайвер парит над золотым столовым кораллом с красными рыбками — Sea College Dive Club, Шарм-эль-Шейх',
                          'it' => 'Subacqueo sopra un corallo a tavola dorato con pesci rossi — Sea College Dive Club, Sharm El Sheikh',
                          'pl' => 'Nurek unoszący się nad złotym koralowcem stołowym z czerwonymi rybami — Sea College Dive Club, Szarm el-Szejk',
                          'de' => 'Taucher schwebt über goldener Tischkoralle mit roten Fischen — Sea College Dive Club, Scharm El-Scheich',
                          'fr' => 'Plongeur flottant au-dessus d’un corail table doré avec des poissons rouges — Sea College Dive Club, Charm el-Cheikh',
                          'ar' => 'غواص يطفو فوق مرجان منضدي ذهبي مع أسماك حمراء — Sea College Dive Club، شرم الشيخ',
                          'zh' => '潜水员悬浮于金色桌形珊瑚与红鱼群上方 — 沙姆沙伊赫 Sea College Dive Club',
                      ]),
                      'href' => page_link('/gallery', 'dec2026-clients'),
                  ],
              ];
              foreach ($moments as $mm): ?>
              <a class="ny2027-moment card" href="<?= e($mm['href']) ?>">
                <?= sc_picture($mm['img'], $mm['alt'], $mm['w'], $mm['h'], ['loading' => 'lazy', 'sizes' => '(max-width: 699px) 90vw, 340px']) ?>
                <span class="ny2027-moment__cap" dir="auto"><?= ny2027_rtl_html($mm['cap']) ?></span>
              </a>
              <?php endforeach; ?>
            </div>
          </div>
        </section>

        <?= ny2027_render_festive_divider() ?>

        <!-- THEME 2: FRESH STARTS & 2027 RESOLUTIONS -->
        <section class="section section--tint ny2027-res" id="ny2027-resolutions">
          <div class="container">
            <header class="section__head">
              <p class="eyebrow ny2027-eyebrow"><?= ny2027_rtl_html(t('ny2027_res_eyebrow')) ?></p>
              <h2 dir="auto"><?= ny2027_rtl_html(t('ny2027_res_title')) ?></h2>
              <p dir="auto"><?= ny2027_rtl_html(t('ny2027_res_sub')) ?></p>
            </header>

            <div class="ny2027-grid-4">
              <?php
              $resCards = [
                  [
                      'tag'  => t('ny2027_res_1_tag'),
                      'ico'  => '🫧',
                      't'    => t('ny2027_res_1_t'),
                      'd'    => t('ny2027_res_1_d'),
                      'cta'  => t('ny2027_res_1_cta'),
                      'href' => isset($all['dsd-quick-reef']) ? item_url($all['dsd-quick-reef']) : page_link('/prices'),
                  ],
                  [
                      'tag'  => t('ny2027_res_2_tag'),
                      'ico'  => '🧭',
                      't'    => t('ny2027_res_2_t'),
                      'd'    => t('ny2027_res_2_d'),
                      'cta'  => t('ny2027_res_2_cta'),
                      'href' => isset($all['check-dive']) ? item_url($all['check-dive']) : page_link('/prices'),
                  ],
                  [
                      'tag'  => t('ny2027_res_3_tag'),
                      'ico'  => '🎓',
                      't'    => t('ny2027_res_3_t'),
                      'd'    => t('ny2027_res_3_d'),
                      'cta'  => t('ny2027_res_3_cta'),
                      'href' => isset($all['owd']) ? item_url($all['owd']) : page_link('/diving-courses-sharm-el-sheikh'),
                  ],
                  [
                      'tag'  => t('ny2027_res_4_tag'),
                      'ico'  => '⚡',
                      't'    => t('ny2027_res_4_t'),
                      'd'    => t('ny2027_res_4_d'),
                      'cta'  => t('ny2027_res_4_cta'),
                      'href' => page_link('/check-in'),
                  ],
              ];
              foreach ($resCards as $rc): ?>
              <article class="card ny2027-card">
                <div class="ny2027-card__top">
                  <span class="ny2027-tag"><?= ny2027_rtl_html($rc['tag']) ?></span>
                  <span class="ny2027-card__ico" aria-hidden="true"><?= e($rc['ico']) ?></span>
                </div>
                <h3 dir="auto"><?= ny2027_rtl_html($rc['t']) ?></h3>
                <p dir="auto"><?= ny2027_rtl_html($rc['d']) ?></p>
                <a class="btn btn--detail btn--sm" href="<?= e($rc['href']) ?>"><?= ny2027_rtl_html($rc['cta']) ?> <?= e(sc_arrow_next()) ?></a>
              </article>
              <?php endforeach; ?>
            </div>
          </div>
        </section>

        <!-- THEME 3: VALUE & SMART SPENDING (0% FAKE DISCOUNTS) -->
        <section class="section ny2027-val" id="ny2027-value">
          <div class="container">
            <header class="section__head">
              <p class="eyebrow ny2027-eyebrow"><?= ny2027_rtl_html(t('ny2027_val_eyebrow')) ?></p>
              <h2 dir="auto"><?= ny2027_rtl_html(t('ny2027_val_title')) ?></h2>
              <p dir="auto"><?= ny2027_rtl_html(t('ny2027_val_sub')) ?></p>
              <p class="ny2027-val__promise">✓ <?= ny2027_rtl_html(t('ny2027_val_promise')) ?></p>
            </header>

            <div class="ny2027-grid-2">
              <article class="card ny2027-val-card">
                <h3 dir="auto">💶 <?= ny2027_rtl_html(t('ny2027_val_1_t')) ?></h3>
                <p dir="auto"><?= ny2027_rtl_html(t('ny2027_val_1_d')) ?></p>
              </article>
              <article class="card ny2027-val-card">
                <h3 dir="auto">🤿 <?= ny2027_rtl_html(t('ny2027_val_2_t')) ?></h3>
                <p dir="auto"><?= ny2027_rtl_html(t('ny2027_val_2_d')) ?></p>
              </article>
              <article class="card ny2027-val-card">
                <h3 dir="auto">🏷️ <?= ny2027_rtl_html(t('ny2027_val_3_t')) ?></h3>
                <p dir="auto"><?= ny2027_rtl_html(t('ny2027_val_3_d')) ?></p>
                <div class="ny2027-bundle-pills">
                  <?php foreach (['bundle-stars', 'bundle-super', 'bundle-mega', 'bundle-heros'] as $bid):
                      if (!isset($all[$bid])) { continue; }
                      $bi = $all[$bid]; ?>
                    <a class="ny2027-bundle-pill" href="<?= e(item_url($bi)) ?>">
                      <span><?= e(item_name($bi)) ?></span>
                      <strong><bdi dir="ltr" data-eur="<?= e((string) $bi['price']) ?>"><?= e(money($bi['price'])) ?></bdi></strong>
                      <?php if (!empty($bi['save'])): ?>
                        <em><?= te('save') ?> <bdi dir="ltr" data-eur="<?= e((string) $bi['save']) ?>"><?= e(money($bi['save'])) ?></bdi></em>
                      <?php endif; ?>
                    </a>
                  <?php endforeach; ?>
                </div>
              </article>
              <article class="card ny2027-val-card">
                <h3 dir="auto">⛵ <?= ny2027_rtl_html(t('ny2027_val_4_t')) ?></h3>
                <p dir="auto"><?= ny2027_rtl_html(t('ny2027_val_4_d')) ?></p>
              </article>
            </div>
          </div>
        </section>

        <!-- ELEMENT 1: INTERACTIVE 2027 CHALLENGE, POLL & UGC -->
        <section class="section section--dark ny2027-ch" id="ny2027-challenge" data-ny2027-challenge="<?= $challengeCfg ?>">
          <div class="container">
            <header class="section__head">
              <p class="eyebrow ny2027-eyebrow"><?= ny2027_rtl_html(t('ny2027_ch_eyebrow')) ?></p>
              <h2 dir="auto"><?= ny2027_rtl_html(t('ny2027_ch_title')) ?></h2>
              <p dir="auto"><?= ny2027_rtl_html(t('ny2027_ch_sub')) ?></p>
            </header>

            <div class="ny2027-ch__layout">
              <div class="ny2027-ch__poll">
                <div class="ny2027-ch__opts" role="radiogroup" aria-label="<?= te('ny2027_ch_title') ?>">
                  <?php foreach ($goals as $gid => $g):
                      $pct = (int) round(($g['base'] / max(1, $baselineTotal)) * 100);
                  ?>
                    <button type="button" class="ny2027-ch__opt" data-ny2027-goal="<?= e($gid) ?>" data-goal-id="<?= e($gid) ?>" aria-pressed="false">
                      <span class="ny2027-ch__opt-top">
                        <span class="ny2027-ch__opt-title"><span aria-hidden="true"><?= e($g['icon']) ?></span> <strong><?= ny2027_rtl_html($g['title']) ?></strong></span>
                        <span class="ny2027-ch__opt-pct" data-ny2027-pct="<?= e($gid) ?>"><bdi dir="ltr"><?= $pct ?>%</bdi></span>
                      </span>
                      <span class="ny2027-ch__opt-desc"><?= ny2027_rtl_html($g['desc']) ?></span>
                      <span class="ny2027-ch__bar"><span class="ny2027-ch__fill" data-ny2027-fill="<?= e($gid) ?>" style="--ny-pct: <?= $pct ?>%"></span></span>
                      <small class="ny2027-ch__count"><bdi dir="ltr" data-ny2027-count="<?= e($gid) ?>"><?= (int) $g['base'] ?></bdi> <?= te('ny2027_ch_votes_lbl') ?></small>
                    </button>
                  <?php endforeach; ?>
                </div>
                <p class="ny2027-ch__meta">
                  <strong data-ny2027-total-wrap><bdi dir="ltr" data-ny2027-total><?= (int) $baselineTotal ?></bdi> <?= te('ny2027_ch_votes_lbl') ?></strong>
                  <span data-ny2027-poll-status><?= ny2027_rtl_html(t('ny2027_ch_baseline_note')) ?></span>
                </p>

                <div class="ny2027-ch__rec card" data-ny2027-rec hidden aria-live="polite">
                  <span class="ny2027-tag"><?= ny2027_rtl_html(t('ny2027_ch_rec_lbl')) ?></span>
                  <h3 data-ny2027-rec-title dir="auto"></h3>
                  <p data-ny2027-rec-why dir="auto"></p>
                  <div class="ny2027-ch__rec-foot">
                    <div class="ny2027-ch__rec-pricewrap">
                      <span class="price" data-ny2027-rec-price data-eur="30"><bdi dir="ltr">€30</bdi></span>
                      <span class="ny2027-kit__save" data-ny2027-rec-save hidden><?= te('save') ?> <bdi dir="ltr" data-ny2027-rec-save-val></bdi></span>
                    </div>
                    <div class="ny2027-ch__rec-btns">
                      <a class="btn btn--detail btn--sm" href="#" data-ny2027-rec-link><?= te('cta_details') ?> <?= e(sc_arrow_next()) ?></a>
                      <button type="button" class="btn btn--add btn--sm" data-add-to-cart data-id="" data-name="" data-price="" data-ny2027-rec-add>+ <?= te('add_to_booking') ?></button>
                      <a class="btn btn--wa btn--sm" href="<?= e(lara_whatsapp_link('', 'ny2027_challenge_wa')) ?>" target="_blank" rel="noopener" data-track="whatsapp_click" data-placement="ny2027_challenge_wa" data-ny2027-rec-wa><?= te('ny2027_ch_wa_btn') ?></a>
                    </div>
                  </div>
                </div>
              </div>

              <div class="ny2027-ch__side">
                <form class="card ny2027-ch__form" id="ny2027-challenge-form" action="/handlers/ny2027_engage.php" method="post" data-ny2027-challenge-form novalidate>
                  <?= csrf_field() ?>
                  <?= attribution_fields() ?>
                  <input type="hidden" name="action" value="challenge_submit">
                  <input type="hidden" name="lang" value="<?= e(LANG) ?>">
                  <input type="hidden" name="goal_id" value="" data-ny2027-goal-input>
                  <div class="hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>

                  <h3 dir="auto"><?= ny2027_rtl_html(t('ny2027_ch_share_title')) ?></h3>
                  <p dir="auto"><?= ny2027_rtl_html(t('ny2027_ch_share_sub')) ?></p>
                  <div class="form-grid">
                    <div class="field">
                      <label class="sr-only" for="ny2027-ch-name"><?= te('ny2027_ch_name_ph') ?></label>
                      <input id="ny2027-ch-name" name="name" maxlength="100" placeholder="<?= te('ny2027_ch_name_ph') ?>" autocomplete="name">
                    </div>
                    <div class="field">
                      <label class="sr-only" for="ny2027-ch-country"><?= te('ny2027_ch_country_ph') ?></label>
                      <input id="ny2027-ch-country" name="country" maxlength="80" placeholder="<?= te('ny2027_ch_country_ph') ?>">
                    </div>
                    <div class="field">
                      <label class="sr-only" for="ny2027-ch-email"><?= te('form_email') ?></label>
                      <input id="ny2027-ch-email" type="email" name="email" maxlength="160" dir="ltr" placeholder="<?= te('ny2027_vip_email_lbl') ?>">
                    </div>
                    <div class="field">
                      <label class="sr-only" for="ny2027-ch-wa"><?= te('ny2027_vip_wa_lbl') ?></label>
                      <input id="ny2027-ch-wa" type="tel" name="whatsapp" maxlength="32" dir="ltr" placeholder="<?= te('ny2027_vip_wa_lbl') ?>">
                    </div>
                    <div class="field field--full">
                      <label class="sr-only" for="ny2027-ch-note"><?= te('ny2027_ch_note_ph') ?></label>
                      <textarea id="ny2027-ch-note" name="dive_goal_note" rows="3" maxlength="500" placeholder="<?= te('ny2027_ch_note_ph') ?>"></textarea>
                    </div>
                  </div>
                  <div class="form-actions">
                    <button type="submit" class="btn btn--primary"><?= te('ny2027_ch_submit_btn') ?></button>
                  </div>
                  <p class="form-status" role="status" aria-live="polite"></p>
                </form>

                <div class="card ny2027-ugc allow-select">
                  <h4 dir="auto">📲 <?= ny2027_rtl_html(t('ny2027_ch_ugc_title')) ?></h4>
                  <p dir="auto"><?= ny2027_rtl_html(t('ny2027_ch_ugc_desc')) ?></p>
                  <div class="ny2027-ugc__tags">
                    <code dir="ltr">@seacollege.diveclub</code>
                    <code dir="ltr">@seacollegediveclub</code>
                    <code dir="ltr">#SeaCollege2027</code>
                    <code dir="ltr">#Sharm2027</code>
                    <button type="button" class="btn btn--ghost btn--sm" data-copy-text="@seacollege.diveclub @seacollegediveclub #SeaCollege2027 #Sharm2027" data-copied-label="<?= te('ny2027_copied_btn') ?>"><?= te('ny2027_copy_btn') ?></button>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </section>

        <!-- ELEMENT 2: CURATED "START THE YEAR RIGHT" STARTER KITS -->
        <section class="section ny2027-kits" id="ny2027-kits">
          <div class="container">
            <header class="section__head">
              <p class="eyebrow ny2027-eyebrow"><?= ny2027_rtl_html(t('ny2027_kits_eyebrow')) ?></p>
              <h2 dir="auto"><?= ny2027_rtl_html(t('ny2027_kits_title')) ?></h2>
              <p dir="auto"><?= ny2027_rtl_html(t('ny2027_kits_sub')) ?></p>
            </header>

            <div class="ny2027-grid-2">
              <?php foreach ($kits as $kit):
                  $single = $kit['single_item'];
                  $payloadJson = e((string) json_encode($kit['payload'], JSON_UNESCAPED_UNICODE));
                  $primaryUrl = $single ? item_url($single) : item_url($kit['items'][0]);
              ?>
              <article class="card ny2027-kit" data-ny2027-kit="<?= e($kit['key']) ?>">
                <div class="ny2027-kit__head">
                  <span class="ny2027-tag"><?= ny2027_rtl_html($kit['badge']) ?></span>
                  <?php if ($kit['save_eur'] > 0): ?>
                    <span class="ny2027-kit__save"><?= te('save') ?> <bdi dir="ltr" data-eur="<?= e((string) $kit['save_eur']) ?>"><?= e(money($kit['save_eur'])) ?></bdi></span>
                  <?php endif; ?>
                </div>
                <h3 dir="auto"><span aria-hidden="true"><?= e($kit['icon']) ?></span> <?= ny2027_rtl_html($kit['title']) ?></h3>
                <p dir="auto"><?= ny2027_rtl_html($kit['desc']) ?></p>

                <div class="ny2027-kit__items">
                  <small><?= te('ny2027_kit_includes_lbl') ?>:</small>
                  <ul>
                    <?php foreach ($kit['items'] as $kitIt): ?>
                      <li>
                        <a href="<?= e(item_url($kitIt)) ?>"><?= e(item_name($kitIt)) ?></a>
                        <span class="ny2027-kit__item-act">
                          <span class="ny2027-kit__item-p"><bdi dir="ltr" data-eur="<?= e((string) $kitIt['price']) ?>"><?= e(money($kitIt['price'])) ?></bdi></span>
                          <?php if (!$single): ?>
                            <button type="button" class="btn btn--add btn--xs" data-add-to-cart data-id="<?= e((string) $kitIt['id']) ?>" data-name="<?= e(item_name($kitIt)) ?>" data-price="<?= e((string) $kitIt['price']) ?>">+ <?= te('add_to_booking') ?></button>
                          <?php endif; ?>
                        </span>
                      </li>
                    <?php endforeach; ?>
                  </ul>
                </div>

                <p class="ny2027-kit__perk" dir="auto">✨ <?= ny2027_rtl_html($kit['perk']) ?></p>

                <div class="ny2027-kit__foot">
                  <div class="ny2027-kit__total">
                    <span class="price" data-eur="<?= e((string) $kit['total_eur']) ?>"><bdi dir="ltr"><?= e(money($kit['total_eur'])) ?></bdi></span>
                    <?php if ($kit['alt_item']): ?>
                      <a class="ny2027-kit__alt" href="<?= e(item_url($kit['alt_item'])) ?>"><?= ny2027_rtl_html($kit['alt_label']) ?> <?= e(sc_arrow_next()) ?></a>
                    <?php endif; ?>
                  </div>
                  <div class="ny2027-kit__btns">
                    <?php if ($single): ?>
                      <button type="button" class="btn btn--add btn--sm" data-add-to-cart data-id="<?= e((string) $single['id']) ?>" data-name="<?= e(item_name($single)) ?>" data-price="<?= e((string) $single['price']) ?>">+ <?= te('add_to_booking') ?></button>
                    <?php else: ?>
                      <button type="button" class="btn btn--add btn--sm" data-add-kit="<?= e($kit['key']) ?>" data-kit-items="<?= $payloadJson ?>" data-default-label="<?= te('ny2027_kit_add_btn') ?>" data-added-label="<?= te('ny2027_kit_added_btn') ?>"><?= te('ny2027_kit_add_btn') ?></button>
                    <?php endif; ?>
                    <a class="btn btn--detail btn--sm" href="<?= e($primaryUrl) ?>"><?= te('cta_details') ?></a>
                    <a class="btn btn--wa btn--sm" href="<?= e(lara_whatsapp_link($kit['wa_topic'], 'ny2027_kit_wa')) ?>" target="_blank" rel="noopener" data-track="whatsapp_click" data-placement="ny2027_kit_wa" data-item-id="<?= e((string) $kit['items'][0]['id']) ?>" data-item-name="<?= e($kit['title']) ?>" data-item-eur="<?= e((string) $kit['total_eur']) ?>">
                      <?= brand_icon('whatsapp', 15) ?><span><?= te('ny2027_kit_wa_btn') ?></span>
                    </a>
                  </div>
                </div>
              </article>
              <?php endforeach; ?>
            </div>
          </div>
        </section>

        <!-- ELEMENT 3: VIP & POST-HOLIDAY FOLLOW-UPS -->
        <section class="section section--tint ny2027-vip" id="ny2027-vip">
          <div class="container">
            <div class="ny2027-vip__grid">
              <div class="ny2027-vip__perks">
                <p class="eyebrow ny2027-eyebrow"><?= ny2027_rtl_html(t('ny2027_vip_eyebrow')) ?></p>
                <h2 dir="auto"><?= ny2027_rtl_html(t('ny2027_vip_title')) ?></h2>
                <p dir="auto"><?= ny2027_rtl_html(t('ny2027_vip_sub')) ?></p>
                <ul class="ny2027-vip__list">
                  <li dir="auto"><?= ny2027_rtl_html(t('ny2027_vip_perk_1')) ?></li>
                  <li dir="auto"><?= ny2027_rtl_html(t('ny2027_vip_perk_2')) ?></li>
                  <li dir="auto"><?= ny2027_rtl_html(t('ny2027_vip_perk_3')) ?></li>
                  <li dir="auto"><?= ny2027_rtl_html(t('ny2027_vip_perk_4')) ?></li>
                </ul>
                <div class="ny2027-vip__actions">
                  <a class="btn btn--wa" href="<?= e(lara_whatsapp_link('VIP 2027 Early Access Inquiry', 'ny2027_vip_wa')) ?>" target="_blank" rel="noopener" data-track="whatsapp_click" data-placement="ny2027_vip_wa">
                    <?php include ROOT_DIR . '/assets/images/icon-whatsapp.svg'; ?><span><?= te('ny2027_vip_wa_btn') ?></span>
                  </a>
                  <a class="btn btn--ghost" href="<?= e(page_link('/check-in')) ?>"><?= te('lara_ql_checkin') ?></a>
                </div>
              </div>

              <form class="card lead-form ny2027-vip__form" id="ny2027-vip-form" action="/handlers/ny2027_engage.php" method="post" data-ny2027-vip-form data-err-contact="<?= te('ny2027_vip_err_contact') ?>" data-invalid-msg="<?= te('form_error_validation') ?>" data-err-network="<?= te('form_error_generic') ?>" novalidate>
                <?= csrf_field() ?>
                <?= attribution_fields() ?>
                <input type="hidden" name="action" value="vip_followup">
                <input type="hidden" name="lang" value="<?= e(LANG) ?>">
                <div class="hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>

                <h3 dir="auto"><?= ny2027_rtl_html(t('ny2027_vip_form_title')) ?></h3>
                <p dir="auto"><?= ny2027_rtl_html(t('ny2027_vip_form_sub')) ?></p>

                <div class="form-grid">
                  <div class="field">
                    <label for="ny2027-vip-returning"><?= te('ny2027_vip_returning_lbl') ?></label>
                    <select id="ny2027-vip-returning" name="returning_diver">
                      <option value="1"><?= te('ny2027_vip_returning_yes') ?></option>
                      <option value="0"><?= te('ny2027_vip_returning_no') ?></option>
                    </select>
                  </div>
                  <div class="field">
                    <label for="ny2027-vip-lastdive"><?= te('ny2027_vip_lastdive_lbl') ?></label>
                    <select id="ny2027-vip-lastdive" name="last_dive_months">
                      <option value="lt6"><?= ny2027_rtl_html(t('ny2027_vip_last_lt6')) ?></option>
                      <option value="6_12"><?= ny2027_rtl_html(t('ny2027_vip_last_6_12')) ?></option>
                      <option value="gt12"><?= ny2027_rtl_html(t('ny2027_vip_last_gt12')) ?></option>
                      <option value="never"><?= ny2027_rtl_html(t('ny2027_vip_last_new')) ?></option>
                    </select>
                  </div>
                  <div class="field">
                    <label for="ny2027-vip-month"><?= te('ny2027_vip_month_lbl') ?></label>
                    <select id="ny2027-vip-month" name="preferred_month">
                      <?php for ($mo = 1; $mo <= 12; $mo++):
                          $ym = sprintf('2027-%02d', $mo);
                          $mLbl = $months[$mo - 1]['m'][LANG] ?? $months[$mo - 1]['m']['en'] ?? $ym;
                      ?>
                        <option value="<?= e($ym) ?>"><?= e($mLbl . ' 2027') ?></option>
                      <?php endfor; ?>
                    </select>
                  </div>
                  <div class="field">
                    <label for="ny2027-vip-goal"><?= te('ny2027_vip_goal_lbl') ?></label>
                    <select id="ny2027-vip-goal" name="goal_id">
                      <?php foreach ($goals as $gid => $g): ?>
                        <option value="<?= e($gid) ?>"><?= e($g['icon'] . ' ' . $g['title']) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                  <div class="field">
                    <label for="ny2027-vip-name"><?= te('ny2027_vip_name_lbl') ?> *</label>
                    <input id="ny2027-vip-name" name="name" required minlength="2" maxlength="100" autocomplete="name">
                  </div>
                  <div class="field">
                    <label for="ny2027-vip-country"><?= te('ny2027_vip_country_lbl') ?></label>
                    <input id="ny2027-vip-country" name="country" maxlength="80">
                  </div>
                  <div class="field">
                    <label for="ny2027-vip-email"><?= te('ny2027_vip_email_lbl') ?></label>
                    <input id="ny2027-vip-email" type="email" name="email" maxlength="160" dir="ltr" autocomplete="email">
                  </div>
                  <div class="field">
                    <label for="ny2027-vip-wa"><?= te('ny2027_vip_wa_lbl') ?></label>
                    <input id="ny2027-vip-wa" type="tel" name="whatsapp" maxlength="32" dir="ltr" autocomplete="tel" placeholder="+20...">
                  </div>
                  <div class="field field--full">
                    <label for="ny2027-vip-note"><?= te('ny2027_vip_note_lbl') ?></label>
                    <textarea id="ny2027-vip-note" name="dive_goal_note" rows="3" maxlength="500"></textarea>
                  </div>
                  <div class="field field--full field--check">
                    <label><input id="ny2027-vip-consent" type="checkbox" name="consent_marketing" value="1" checked> <span><?= ny2027_rtl_html(t('ny2027_vip_consent_lbl')) ?></span></label>
                  </div>
                </div>

                <div class="form-actions">
                  <button type="submit" class="btn btn--primary btn--lg"><?= te('ny2027_vip_submit_btn') ?></button>
                </div>
                <p class="form-status" role="status" aria-live="polite"></p>
                <div class="ny2027-vip__done" data-ny2027-vip-done hidden>
                  <p class="ny2027-vip__done-msg" data-ny2027-vip-msg></p>
                  <div class="ny2027-vip__done-btns">
                    <a class="btn btn--wa btn--sm" href="<?= e(lara_whatsapp_link('VIP 2027 Follow-Up', 'ny2027_vip_wa')) ?>" target="_blank" rel="noopener" data-track="whatsapp_click" data-placement="ny2027_vip_wa" data-ny2027-vip-lara><?= te('ny2027_vip_wa_btn') ?></a>
                    <?php if (function_exists('sc_is_dual_stage') && sc_is_dual_stage() && !(defined('SC_HAS_CMS_WA_OVERRIDE') && SC_HAS_CMS_WA_OVERRIDE)): ?>
                    <a class="btn btn--ghost btn--sm" href="#" target="_blank" rel="noopener" data-track="whatsapp_click" data-placement="ny2027_vip_sayed" data-ny2027-vip-sayed hidden><?= te('ny2027_vip_sayed_btn') ?></a>
                    <?php endif; ?>
                  </div>
                </div>
              </form>
            </div>
          </div>
        </section>

        <!-- ELEMENT 4: READY-TO-SHARE SOCIAL ASSETS & CANVAS SHARE CARD -->
        <section class="section ny2027-soc" id="ny2027-social">
          <div class="container">
            <header class="section__head">
              <p class="eyebrow ny2027-eyebrow"><?= ny2027_rtl_html(t('ny2027_soc_eyebrow')) ?></p>
              <h2 dir="auto"><?= ny2027_rtl_html(t('ny2027_soc_title')) ?></h2>
              <p dir="auto"><?= ny2027_rtl_html(t('ny2027_soc_sub')) ?></p>
            </header>

            <div class="ny2027-soc__grid">
              <div class="ny2027-captions">
                <?php foreach ($captions as $ci => $cap):
                    $capId = 'ny2027-cap-' . ($ci + 1);
                ?>
                <article class="card ny2027-cap">
                  <div class="ny2027-cap__head">
                    <span class="ny2027-tag"><?= ny2027_rtl_html($cap['tag']) ?></span>
                    <button type="button" class="btn btn--ghost btn--sm" data-copy-target="<?= e($capId) ?>" data-copied-label="<?= te('ny2027_copied_btn') ?>"><?= te('ny2027_copy_btn') ?></button>
                  </div>
                  <p class="ny2027-cap__text allow-select" id="<?= e($capId) ?>" dir="auto"><?= ny2027_rtl_html($cap['text']) ?></p>
                </article>
                <?php endforeach; ?>
              </div>

              <div class="card ny2027-cardgen" data-ny2027-card-gen="<?= $cardCfg ?>">
                <h3 dir="auto">🎨 <?= ny2027_rtl_html(t('ny2027_card_title')) ?></h3>
                <p dir="auto"><?= ny2027_rtl_html(t('ny2027_card_sub')) ?></p>

                <div class="ny2027-cardgen__controls">
                  <div class="field">
                    <label for="ny2027-card-theme"><?= te('ny2027_card_theme_lbl') ?></label>
                    <select id="ny2027-card-theme" data-ny2027-card-theme>
                      <?php foreach ($goals as $gid => $g): ?>
                        <option value="<?= e($gid) ?>"><?= e($g['icon'] . ' ' . $g['title']) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                  <div class="field">
                    <label for="ny2027-card-name"><?= te('ny2027_card_name_lbl') ?></label>
                    <input id="ny2027-card-name" type="text" maxlength="42" placeholder="<?= te('ny2027_card_name_ph') ?>" data-ny2027-card-name>
                  </div>
                </div>

                <div class="ny2027-cardgen__preview">
                  <canvas width="1080" height="1350" data-ny2027-canvas aria-label="<?= te('ny2027_card_title') ?>"></canvas>
                </div>

                <div class="ny2027-cardgen__actions">
                  <a class="btn btn--primary" href="#" download="sea-college-sharm-2027.png" data-ny2027-card-dl>⬇️ <?= te('ny2027_card_dl_btn') ?></a>
                  <button type="button" class="btn btn--ghost" data-ny2027-card-share>📤 <?= te('ny2027_card_share_btn') ?></button>
                </div>
                <p class="ny2027-cardgen__status" data-ny2027-card-status aria-live="polite"></p>
              </div>
            </div>
          </div>
        </section>

        <!-- NY2027 FAQ -->
        <section class="section section--tint" id="ny2027-faq">
          <div class="container container--narrow">
            <header class="section__head">
              <h2 dir="auto"><?= ny2027_rtl_html(t('ny2027_faq_title')) ?></h2>
            </header>
            <div class="faq">
              <?php foreach ($faqPairs as $fIdx => [$fq, $fa]): ?>
                <details class="faq__item"<?= $fIdx === 0 ? ' open' : '' ?>>
                  <summary dir="auto"><?= ny2027_rtl_html($fq) ?></summary>
                  <p dir="auto"><?= ny2027_rtl_html($fa) ?></p>
                </details>
              <?php endforeach; ?>
            </div>
          </div>
        </section>

        <!-- BOTTOM CTA BAND -->
        <section class="cta-band">
          <div class="container cta-band__inner">
            <div>
              <h2 dir="auto"><?= ny2027_rtl_html(t('ny2027_hero_title')) ?></h2>
              <p dir="auto"><?= ny2027_rtl_html(t('ny2027_val_promise')) ?></p>
            </div>
            <div class="cta-band__btns">
              <a class="btn btn--wa btn--lg" href="<?= e(lara_whatsapp_link('New Year 2027 Sharm El Sheikh', 'ny2027_campaign_wa')) ?>" target="_blank" rel="noopener" data-track="whatsapp_click" data-placement="ny2027_campaign_wa"><?php include ROOT_DIR . '/assets/images/icon-whatsapp.svg'; ?><span><?= te('lara_wa_cta') ?></span></a>
              <a class="btn btn--ghost btn--lg" href="<?= e(page_link('/prices')) ?>" data-track="cta_click" data-placement="ny2027_cta_prices"><?= te('cta_view_prices') ?></a>
            </div>
          </div>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}
