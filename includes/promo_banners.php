<?php
/**
 * Site-wide Internal Promo, Discount, Announcement & Brand Banners.
 *
 * Provides two responsive, RTL/CJK-ready, zero-language-drop components:
 * 1. render_top_promo_banner($theme): Horizontal campaign bar inside .container at top of pages/categories.
 * 2. render_side_promo_banner($theme): Vertical campaign & Sea College brand card inside sidebars (item.php, prices.php, contact.php).
 */
declare(strict_types=1);

require_once __DIR__ . '/icons.php';
require_once __DIR__ . '/cms_bridge.php';

function sc_promo_banner_config(string $theme): array
{
    $cfg = match ($theme) {
        'dives' => [
            'theme'   => 'dives',
            'enabled' => true,
            'badge'   => t('banner_dives_badge'),
            'title'   => t('banner_dives_title'),
            'desc'    => t('banner_dives_desc'),
            'cta'     => t('banner_dives_cta'),
            'href'    => page_link('/prices', 'dive-calculator'),
            'img'     => 'images/sea-college-dive-club-sharm-el-sheikh-group-boat-dive-red-sea-divers.jpg',
            'wa'      => 'Certified Dive Package (€35/dive)',
        ],
        'intro' => [
            'theme'   => 'intro',
            'enabled' => true,
            'badge'   => t('banner_intro_badge'),
            'title'   => t('banner_intro_title'),
            'desc'    => t('banner_intro_desc'),
            'cta'     => t('banner_intro_cta'),
            'href'    => page_link('/tours/quick-discover-scuba-diving-house-reef'),
            'img'     => 'images/sea-college-dive-club-sharm-el-sheikh-discover-scuba-diving-intro-dive-red-sea.jpg',
            'wa'      => 'Beginner Discover Scuba Diving',
        ],
        'boats' => [
            'theme'   => 'boats',
            'enabled' => true,
            'badge'   => t('banner_boats_badge'),
            'title'   => (function_exists('ny2027_peak_boat_active') && ny2027_peak_boat_active())
                ? loc([
                    'en' => 'Peak Holiday Private Charter: M/Y Nizar Only (€850 Full Day · 24 Dec – 10 Jan)',
                    'ar' => 'إيجار اليخت الخاص في ذروة الأعياد: M/Y Nizar فقط (€850 يوم كامل · 24 ديسمبر – 10 يناير)',
                    'ru' => 'Частная яхта на праздники: только M/Y Nizar (€850 полный день · 24 дек – 10 янв)',
                    'it' => 'Charter Privato Feste: solo M/Y Nizar (€850 intera giornata · 24 dic – 10 gen)',
                    'pl' => 'Prywatny Czarter Świąteczny: tylko M/Y Nizar (€850 cały dzień · 24 gru – 10 sty)',
                    'de' => 'Feiertags-Privatcharter: nur M/Y Nizar (€850 ganzer Tag · 24. Dez. – 10. Jan.)',
                    'fr' => 'Charter Privé Fêtes : M/Y Nizar uniquement (€850 journée complète · 24 déc. – 10 janv.)',
                    'zh' => '节日高峰私人包船：仅限 M/Y Nizar（€850 全天 · 12月24日–1月10日）',
                ])
                : t('banner_boats_title'),
            'desc'    => t('banner_boats_desc'),
            'cta'     => t('banner_boats_cta'),
            'href'    => page_link('/snorkeling-and-boats-sharm-el-sheikh'),
            'img'     => 'images/sea-college-dive-club-sharm-el-sheikh-oceano-private-yacht-nov2026.jpg',
            'wa'      => 'Private Boat / Snorkeling Trip',
        ],
        'brand' => [
            'theme'   => 'brand',
            'enabled' => true,
            'badge'   => t('banner_brand_badge'),
            'title'   => t('banner_brand_title'),
            'desc'    => t('banner_brand_desc'),
            'cta'     => t('banner_brand_cta'),
            'href'    => whatsapp_link('', 'brand_banner'),
            'ext'     => true,
            'img'     => 'images/center/sea-college-dive-club-center-02-frontage-signboard-nov2026.jpg',
            'wa'      => 'Direct Booking Inquiry',
        ],
        default => [
            'theme'   => 'bundles',
            'enabled' => true,
            'badge'   => t('banner_bundles_badge'),
            'title'   => t('banner_bundles_title'),
            'desc'    => t('banner_bundles_desc'),
            'cta'     => t('banner_bundles_cta'),
            'href'    => page_link('/padi-course-bundles-sharm-el-sheikh'),
            'img'     => 'images/sea-college-dive-club-sharm-el-sheikh-padi-diving-course-students-underwater.jpg',
            'wa'      => 'PADI Course Saver Bundle (Save up to €120)',
        ],
    };
    $legacyImg = (string) ($cfg['img'] ?? '');
    $cfg = sc_cms_apply_promo_banner((string) $cfg['theme'], $cfg, defined('LANG') ? LANG : 'en');
    $cfg['_img_default'] = ((string) ($cfg['img'] ?? '') === $legacyImg);
    return $cfg;
}

function render_top_promo_banner(string $theme = 'bundles', string $placement = 'top_banner'): string
{
    $cfg = sc_promo_banner_config($theme);
    if (isset($cfg['enabled']) && $cfg['enabled'] === false) {
        return '';
    }
    $isExt = !empty($cfg['ext']);
    $targetAttrs = $isExt ? ' target="_blank" rel="noopener" data-track="whatsapp_click"' : ' data-track="cta_click"';

    $studio = !empty($cfg['_img_default']) ? sc_hadeer_banner('top', (string) $cfg['theme']) : null;
    $imgPath = $studio['img'] ?? $cfg['img'];

    ob_start(); ?>
    <aside class="promo-banner promo-banner--top promo-banner--<?= e($cfg['theme']) ?><?= $studio ? ' promo-banner--studio' : '' ?> no-print" aria-label="<?= e($cfg['badge']) ?>" data-promo-placement="top" data-banner-theme="<?= e($cfg['theme']) ?>">
      <div class="promo-banner__media">
        <?php if ($studio): ?>
        <?= sc_picture($imgPath, $cfg['title'], 1200, 675, ['sizes' => '(max-width: 719px) 92vw, 260px']) ?>
        <?php else: ?>
        <?= sc_picture($imgPath, $cfg['title'], 240, 180, ['sizes' => '(max-width: 719px) 84vw, 195px']) ?>
        <span class="promo-banner__logo-chip">
          <?= sc_picture('images/logo.jpg', SITE_NAME, 26, 26, ['sizes' => '26px']) ?>
          <span>PADI 5★</span>
        </span>
        <?php endif; ?>
      </div>
      <div class="promo-banner__body">
        <span class="promo-banner__badge"><?= e($cfg['badge']) ?></span>
        <h2 class="promo-banner__title" dir="auto"><?= e($cfg['title']) ?></h2>
        <p class="promo-banner__desc" dir="auto"><?= e($cfg['desc']) ?></p>
      </div>
      <div class="promo-banner__actions">
        <a class="btn btn--primary" href="<?= e($cfg['href']) ?>"<?= $targetAttrs ?> data-placement="<?= e($placement) ?>"><?= e($cfg['cta']) ?> →</a>
        <?php if (!$isExt): ?>
        <a class="btn btn--wa btn--sm" href="<?= e(whatsapp_link($cfg['wa'], $placement . '_wa')) ?>" target="_blank" rel="noopener" data-track="whatsapp_click" data-placement="<?= e($placement) ?>_wa">
          <?= brand_icon('whatsapp', 16) ?><span><?= te('ask_whatsapp') ?></span>
        </a>
        <?php endif; ?>
      </div>
    </aside>
    <?php
    return (string) ob_get_clean();
}

function render_side_promo_banner(string $theme = 'bundles', string $placement = 'side_banner'): string
{
    $cfg = sc_promo_banner_config($theme);
    if (isset($cfg['enabled']) && $cfg['enabled'] === false) {
        return '';
    }
    $isExt = !empty($cfg['ext']);
    $targetAttrs = $isExt ? ' target="_blank" rel="noopener" data-track="whatsapp_click"' : ' data-track="cta_click"';

    $studio = !empty($cfg['_img_default']) ? sc_hadeer_banner('side', (string) $cfg['theme']) : null;

    ob_start(); ?>
    <aside class="promo-banner promo-banner--side promo-banner--<?= e($cfg['theme']) ?><?= $studio ? ' promo-banner--studio' : '' ?> card no-print" aria-label="<?= e($cfg['badge']) ?>" data-promo-placement="side" data-banner-theme="<?= e($cfg['theme']) ?>">
      <div class="promo-side__brand">
        <?= sc_picture('images/logo.jpg', SITE_NAME, 34, 34, ['sizes' => '36px']) ?>
        <div>
          <strong><?= e(SITE_NAME) ?></strong>
          <small><?= te('padi_badge') ?></small>
        </div>
      </div>
      <?php if ($studio): ?>
      <a class="promo-side__thumb promo-side__thumb--studio" href="<?= e($cfg['href']) ?>"<?= $targetAttrs ?> data-placement="<?= e($placement) ?>_visual">
        <?= sc_picture($studio['img'], $cfg['title'], 800, 1000, ['sizes' => '(max-width: 899px) 92vw, 340px']) ?>
        <span class="promo-banner__badge"><?= e($cfg['badge']) ?></span>
      </a>
      <?php else: ?>
      <div class="promo-side__thumb">
        <?= sc_picture($cfg['img'], $cfg['title'], 360, 220, ['sizes' => '340px']) ?>
        <span class="promo-banner__badge"><?= e($cfg['badge']) ?></span>
      </div>
      <?php endif; ?>
      <h3 class="promo-side__title" dir="auto"><?= e($cfg['title']) ?></h3>
      <p class="promo-side__desc" dir="auto"><?= e($cfg['desc']) ?></p>
      <ul class="promo-side__perks">
        <?php if (!empty($cfg['perks']) && is_array($cfg['perks'])): ?>
          <?php foreach ($cfg['perks'] as $perk): ?>
            <li dir="auto">✓ <?= e((string) $perk) ?></li>
          <?php endforeach; ?>
        <?php else: ?>
          <li dir="auto">✓ <?= te('side_promo_1') ?></li>
          <li dir="auto">✓ <?= te('side_promo_2') ?></li>
          <li dir="auto">✓ <?= te('side_promo_3') ?></li>
        <?php endif; ?>
      </ul>
      <a class="btn btn--primary btn--block" href="<?= e($cfg['href']) ?>"<?= $targetAttrs ?> data-placement="<?= e($placement) ?>"><?= e($cfg['cta']) ?> →</a>
      <div class="promo-side__socials">
        <?php foreach (['youtube', 'tripadvisor', 'instagram', 'facebook', 'tiktok'] as $net):
            $sHref = ($net === 'tripadvisor') ? (function_exists('ta_profile_url') ? ta_profile_url() : TRIPADVISOR_URL) : (SOCIAL[$net] ?? '');
            if ($sHref === '') { continue; }
        ?>
          <a href="<?= e($sHref) ?>" target="_blank" rel="noopener" data-track="outbound_link" aria-label="<?= e(social_label($net)) ?>" title="<?= e(social_label($net)) ?>">
            <?= brand_icon($net, 18) ?>
          </a>
        <?php endforeach; ?>
      </div>
    </aside>
    <?php
    return (string) ob_get_clean();
}

/* ==========================================================================
 * Hadeer Studio Smart Banners (manifest-driven: data/hadeer_creatives.php)
 * ========================================================================== */

/** Load (once) Hadeer's declarative creatives manifest; returns [] when absent/broken. */
function sc_hadeer_creatives(): array
{
    static $manifest = null;
    if ($manifest !== null) {
        return $manifest;
    }
    $file = ROOT_DIR . '/data/hadeer_creatives.php';
    $data = is_file($file) ? (static fn () => require $file)() : [];
    return $manifest = is_array($data) ? $data : [];
}

/** Resolve one banner artboard (placement: top|middle|bottom|side); null when missing on disk. */
function sc_hadeer_banner(string $placement, string $theme = ''): ?array
{
    $set = sc_hadeer_creatives()['banners'][$placement] ?? [];
    if (!is_array($set) || $set === []) {
        return null;
    }
    $key = ($theme !== '' && isset($set[$theme])) ? $theme : (string) array_key_first($set);
    $b = $set[$key] ?? null;
    if (!is_array($b) || empty($b['img']) || !is_file(ROOT_DIR . '/assets/' . ltrim((string) $b['img'], '/'))) {
        return null;
    }
    $b['theme'] = $key;
    return $b;
}

/** Shared view-model for middle & bottom studio banners (8-language hb_* copy). */
function sc_hadeer_banner_vm(string $placement, string $theme, string $trackPlacement): ?array
{
    $b = sc_hadeer_banner($placement, $theme);
    if ($b === null) {
        return null;
    }
    $prefix = (string) ($b['i18n_prefix'] ?? '');
    $title = $prefix !== '' ? t($prefix . '_title') : '';
    if ($title === '' || $title === $prefix . '_title') {
        return null; // never render untranslated keys
    }
    $route = (string) ($b['cta_route'] ?? '/');
    return [
        'theme'  => (string) $b['theme'],
        'img'    => (string) $b['img'],
        'w'      => (int) ($b['width'] ?? 1400),
        'h'      => (int) ($b['height'] ?? 700),
        'badge'  => t($prefix . '_badge'),
        'title'  => $title,
        'desc'   => t($prefix . '_desc'),
        'href'   => page_link($route),
        'wa'     => whatsapp_link((string) ($b['wa_topic'] ?? $title), $trackPlacement . '_wa'),
        'gallery'=> page_link('/creatives'),
    ];
}

function render_middle_promo_banner(string $theme = 'couples_same_yacht', string $placement = 'middle_banner'): string
{
    $vm = sc_hadeer_banner_vm('middle', $theme, $placement);
    if ($vm === null) {
        return '';
    }
    ob_start(); ?>
    <section class="promo-banner promo-banner--middle promo-banner--studio no-print" aria-label="<?= e($vm['badge']) ?>" data-promo-placement="middle" data-banner-theme="<?= e($vm['theme']) ?>">
      <a class="promo-mid__media" href="<?= e($vm['href']) ?>" data-track="cta_click" data-placement="<?= e($placement) ?>_visual" tabindex="-1" aria-hidden="true">
        <?= sc_picture($vm['img'], $vm['title'], $vm['w'], $vm['h'], ['sizes' => '(max-width: 859px) 94vw, 56vw']) ?>
      </a>
      <div class="promo-mid__body">
        <span class="promo-banner__badge"><?= e($vm['badge']) ?></span>
        <h2 class="promo-banner__title" dir="auto"><?= e($vm['title']) ?></h2>
        <p class="promo-banner__desc" dir="auto"><?= e($vm['desc']) ?></p>
        <div class="promo-banner__actions">
          <a class="btn btn--primary" href="<?= e($vm['href']) ?>" data-track="cta_click" data-placement="<?= e($placement) ?>"><?= te('hb_cta_details') ?> <?= sc_arrow_next() ?></a>
          <a class="btn btn--wa btn--sm" href="<?= e($vm['wa']) ?>" target="_blank" rel="noopener" data-track="whatsapp_click" data-placement="<?= e($placement) ?>_wa">
            <?= brand_icon('whatsapp', 16) ?><span><?= te('ask_whatsapp') ?></span>
          </a>
        </div>
        <a class="promo-studio__link" href="<?= e($vm['gallery']) ?>" data-track="cta_click" data-placement="<?= e($placement) ?>_gallery">✦ <?= te('cg_explore') ?></a>
      </div>
    </section>
    <?php
    return (string) ob_get_clean();
}

function render_bottom_promo_banner(string $theme = 'all_inclusive_promise', string $placement = 'bottom_banner'): string
{
    $vm = sc_hadeer_banner_vm('bottom', $theme, $placement);
    if ($vm === null) {
        return '';
    }
    ob_start(); ?>
    <section class="promo-banner promo-banner--bottom promo-banner--studio no-print" aria-label="<?= e($vm['badge']) ?>" data-promo-placement="bottom" data-banner-theme="<?= e($vm['theme']) ?>">
      <div class="promo-bot__bg" aria-hidden="true">
        <?= sc_picture($vm['img'], '', $vm['w'], $vm['h'], ['sizes' => '100vw']) ?>
      </div>
      <div class="promo-bot__body">
        <span class="promo-banner__badge"><?= e($vm['badge']) ?></span>
        <h2 class="promo-banner__title" dir="auto"><?= e($vm['title']) ?></h2>
        <p class="promo-banner__desc" dir="auto"><?= e($vm['desc']) ?></p>
        <div class="promo-banner__actions">
          <a class="btn btn--primary" href="<?= e($vm['href']) ?>" data-track="cta_click" data-placement="<?= e($placement) ?>"><?= te('hb_cta_details') ?> <?= sc_arrow_next() ?></a>
          <a class="btn btn--wa btn--sm" href="<?= e($vm['wa']) ?>" target="_blank" rel="noopener" data-track="whatsapp_click" data-placement="<?= e($placement) ?>_wa">
            <?= brand_icon('whatsapp', 16) ?><span><?= te('ask_whatsapp') ?></span>
          </a>
        </div>
      </div>
    </section>
    <?php
    return (string) ob_get_clean();
}

/** Lead-driven middle-banner theme for a catalog category/item (smart cross-sell, never the same product). */
function sc_hadeer_middle_theme_for(string $catKey, string $itemId = ''): string
{
    if ($itemId !== '' && str_starts_with($itemId, 'dsd')) {
        return 'couples_same_yacht';
    }
    return match ($catKey) {
        'padi-courses'  => ($itemId === 'bundle-mega' ? 'small_group_4to1' : 'zero_to_30m_mega'),
        'dive-packages' => 'small_group_4to1',
        'snorkeling'    => 'tiran_15min_speedboat',
        'offers'        => 'zero_deposit_multilang',
        default         => 'couples_same_yacht',
    };
}

/** Wrap a middle/bottom studio banner in a page section (returns '' when the creative is unavailable). */
function render_studio_banner_section(string $placement, string $theme, string $trackPlacement): string
{
    $html = match ($placement) {
        'middle' => render_middle_promo_banner($theme, $trackPlacement),
        'bottom' => render_bottom_promo_banner($theme, $trackPlacement),
        default  => '',
    };
    if ($html === '') {
        return '';
    }
    return '<section class="section section--promo-studio no-print"><div class="container">' . $html . '</div></section>';
}
