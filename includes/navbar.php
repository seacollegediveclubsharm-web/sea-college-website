<?php
/** Top utility bar + main navigation with language & currency switchers. */
declare(strict_types=1);

$sc_nav = [
    ['home', '/', 'nav_home'],
    ['services', '/services', 'nav_services'],
    ['dive-sites', '/dive-sites-sharm-el-sheikh', 'nav_dive_sites'],
    ['prices', '/prices', 'nav_prices'],
    ['guides', '/guides', 'nav_guides'],
    ['gallery', '/gallery', 'nav_gallery'],
    ['faq', '/faq', 'nav_faq'],
    ['about', '/about', 'nav_about'],
    ['contact', '/contact', 'nav_contact'],
];
$sc_navbar_icons_loaded = false;
if (is_file(ROOT_DIR . '/includes/icons.php')) {
    require_once ROOT_DIR . '/includes/icons.php';
    $sc_navbar_icons_loaded = true;
}
require_once ROOT_DIR . '/includes/ny2027_campaign.php';
$sc_ny2027_on = ny2027_season_active();
?>
<?php if ($sc_ny2027_on): ?>
<div class="ny2027-bar no-print" role="region" aria-label="<?= te('ny2027_badge') ?>">
  <div class="container ny2027-bar__inner">
    <a class="ny2027-bar__badge" href="<?= e(page_link('/new-year-2027')) ?>" data-track="cta_click" data-placement="ny2027_bar_badge"><?= ny2027_rtl_html(t('ny2027_badge')) ?></a>
    <span class="ny2027-bar__msg"><?= ny2027_rtl_html(t('ny2027_ribbon_msg')) ?></span>
    <div class="ny2027-bar__actions">
      <?= ny2027_countdown_html('mini', 'bar') ?>
      <a class="ny2027-bar__link" href="<?= e(page_link('/new-year-2027')) ?>" data-track="cta_click" data-placement="ny2027_bar_explore"><?= te('ny2027_bar_explore') ?> <?= e(sc_arrow_next()) ?></a>
      <button type="button" class="ny2027-bar__cta" data-lara-toggle aria-controls="lara-drawer" aria-expanded="false"><?= te('ny2027_talk_lara_chip') ?></button>
    </div>
  </div>
</div>
<?php endif; ?>
<div class="topbar">
  <div class="container topbar__inner">
    <span class="topbar__msg">🚐 <?= te('topbar_pickup') ?></span>
    <span class="topbar__links">
      <a href="<?= e(lara_whatsapp_link('', 'topbar_lara')) ?>" target="_blank" rel="noopener" data-track="whatsapp_click" data-placement="topbar_lara">💬 <?= te('lara_btn_label') ?>: <bdi dir="ltr"><?= e(BUSINESS['phone_display']) ?></bdi></a>
      <a href="tel:<?= e(BUSINESS['phone']) ?>" data-track="phone_click" class="hide-sm">📞 <bdi dir="ltr"><?= e(BUSINESS['phone_display']) ?></bdi></a>
      <a href="mailto:<?= e(BUSINESS['email']) ?>" data-track="email_click" class="hide-sm">✉️ <bdi dir="ltr"><?= e(BUSINESS['email']) ?></bdi></a>
      <?php if (function_exists('sc_is_dual_stage') && sc_is_dual_stage() && !(defined('SC_HAS_CMS_WA_OVERRIDE') && SC_HAS_CMS_WA_OVERRIDE)): ?>
        <a href="<?= e(sayed_whatsapp_link('', 'topbar_sayed')) ?>" target="_blank" rel="noopener" data-track="whatsapp_click" data-placement="topbar_sayed" class="hide-sm">💬 <bdi dir="ltr"><?= e(SAYED_PHONE_DISPLAY) ?></bdi></a>
      <?php endif; ?>
    </span>
  </div>
</div>
<header class="site-header" id="top">
  <div class="container site-header__inner">
    <a class="brand<?= $sc_ny2027_on ? ' brand--ny2027' : '' ?>" href="<?= e(page_link('/')) ?>" aria-label="<?= e(SITE_NAME) ?>">
      <?= sc_picture(ny2027_site_logo_rel(), ny2027_site_logo_alt(), 56, 56, ['loading' => 'eager', 'sizes' => '56px']) ?>
      <span class="brand__text"><strong>Sea College</strong><small>Dive Club · Sharm</small></span>
    </a>

    <div class="header-mobile-actions">
      <a class="btn btn--wa btn--sm header-wa-mobile" href="<?= e(lara_whatsapp_link('', 'mobile_header')) ?>" target="_blank" rel="noopener" data-track="whatsapp_click" data-placement="mobile_header" aria-label="<?= te('cta_whatsapp') ?>">
        <?php include ROOT_DIR . '/assets/images/icon-whatsapp.svg'; ?><span>WhatsApp</span>
      </a>
      <button class="nav-toggle" type="button" aria-controls="site-nav" aria-expanded="false">
        <span class="nav-toggle__bar"></span><span class="sr-only"><?= te('menu') ?></span>
      </button>
    </div>

    <nav class="site-nav" id="site-nav" aria-label="<?= te('menu') ?>">
      <ul class="site-nav__list">
        <?php $sc_active_nav = $page['nav_active'] ?? ($page['id'] ?? ''); ?>
        <?php foreach ($sc_nav as [$id, $href, $key]): ?>
          <li><a href="<?= e(page_link($href)) ?>"<?= ($sc_active_nav === $id) ? ' aria-current="page"' : '' ?>><?= te($key) ?></a></li>
        <?php endforeach; ?>
      </ul>
      <div class="site-nav__tools">
        <label class="sr-only" for="lang-switch"><?= te('lang_label') ?></label>
        <select id="lang-switch" class="switcher" data-lang-switch aria-label="<?= te('lang_label') ?>">
          <?php foreach (SUPPORTED_LANGS as $code => $name): ?>
            <option value="<?= e(lang_url($code)) ?>"<?= $code === LANG ? ' selected' : '' ?>><?= e(strtoupper($code) . ' · ' . $name) ?></option>
          <?php endforeach; ?>
        </select>
        <label class="sr-only" for="cur-switch"><?= te('currency_label') ?></label>
        <select id="cur-switch" class="switcher" data-currency-switch aria-label="<?= te('currency_label') ?>">
          <?php foreach (CURRENCY_SYMBOLS as $code => $sym): ?>
            <option value="<?= e($code) ?>"><?= e($sym . ' ' . $code) ?></option>
          <?php endforeach; ?>
        </select>
        <a class="btn btn--wa btn--sm" href="<?= e(lara_whatsapp_link('', 'header')) ?>" target="_blank" rel="noopener" data-track="whatsapp_click" data-placement="header">
          <?php include ROOT_DIR . '/assets/images/icon-whatsapp.svg'; ?><span><?= te('cta_whatsapp') ?></span>
        </a>
      </div>
    </nav>
  </div>
</header>
