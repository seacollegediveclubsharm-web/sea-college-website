<?php
/** Footer, Talk with Lara concierge widget and consent banner. Closes <main>, <body>, <html>. */
declare(strict_types=1);
require_once ROOT_DIR . '/includes/icons.php';
require_once ROOT_DIR . '/includes/google_reviews.php';
require_once ROOT_DIR . '/includes/tripadvisor_reviews.php';
require_once ROOT_DIR . '/includes/ny2027_campaign.php';
$sc_footer_gbp = gbp_reviews_data();
$sc_footer_ta = ta_reviews_data();
?>
</main>

<footer class="site-footer">
  <div class="container footer-grid">
    <div class="footer-col footer-col--brand">
      <?php $sc_footer_ny = ny2027_season_active(); ?>
      <a class="brand brand--light<?= $sc_footer_ny ? ' brand--ny2027' : '' ?>" href="<?= e(page_link('/')) ?>">
        <?= sc_picture(ny2027_site_logo_rel(), ny2027_site_logo_alt(), 60, 60, ['loading' => 'lazy', 'sizes' => '60px']) ?>
        <span class="brand__text"><strong>Sea College</strong><small>Dive Club · Sharm</small></span>
      </a>
      <p><?= te('footer_about') ?></p>
      <p class="badge-row">
        <a class="chip chip--light" href="<?= e(PADI_PROFILE_URL) ?>" target="_blank" rel="noopener" data-track="outbound_link"><?= brand_icon('padi', 16) ?> <span><?= te('padi_badge') ?></span></a>
        <a class="chip chip--light" href="<?= e(GOOGLE_REVIEWS_URL) ?>" target="_blank" rel="noopener" data-track="outbound_link"><?= brand_icon('google', 15) ?> <span><?= te('rating_badge', ['rating' => $sc_footer_gbp['rating'], 'count' => number_format((int) $sc_footer_gbp['review_count'])]) ?></span></a>
        <a class="chip chip--light" href="<?= e(ta_profile_url()) ?>" target="_blank" rel="noopener" data-track="outbound_link"><?= brand_icon('tripadvisor', 16) ?> <span><?= te('ta_badge', ['rating' => number_format((float) $sc_footer_ta['rating'], 1), 'count' => number_format((int) $sc_footer_ta['review_count'])]) ?></span></a>
        <a class="chip chip--light" href="<?= e(CDWS_PROFILE_URL) ?>" target="_blank" rel="noopener" data-track="outbound_link"><?= brand_icon('cdws', 16) ?> <span><?= te('cdws_badge') ?></span></a>
      </p>
    </div>
    <div class="footer-col">
      <h2 class="footer-title"><?= te('footer_explore') ?></h2>
      <ul class="footer-links">
        <li><a href="<?= e(page_link('/diving-trips-sharm-el-sheikh')) ?>"><?= te('footer_hub_dives') ?></a></li>
        <li><a href="<?= e(page_link('/diving-courses-sharm-el-sheikh')) ?>"><?= te('footer_hub_courses') ?></a></li>
        <li><a href="<?= e(page_link('/padi-course-bundles-sharm-el-sheikh')) ?>"><?= te('footer_hub_bundles') ?></a></li>
        <li><a href="<?= e(page_link('/snorkeling-and-boats-sharm-el-sheikh')) ?>"><?= te('footer_hub_boats') ?></a></li>
        <li><a href="<?= e(page_link('/dive-sites-sharm-el-sheikh')) ?>"><?= te('nav_dive_sites') ?></a></li>
        <li><a href="<?= e(page_link('/guides')) ?>"><?= te('nav_guides') ?></a></li>
        <li><a href="<?= e(page_link('/faq')) ?>"><?= te('footer_faq') ?></a></li>
        <li><a href="<?= e(page_link('/gallery')) ?>"><?= te('nav_gallery') ?></a></li>
        <li><a href="<?= e(page_link('/creatives')) ?>"><?= te('cg_nav') ?></a></li>
        <li><a href="<?= e(page_link('/new-year-2027')) ?>"><?= ny2027_rtl_html(t('ny2027_nav_title')) ?></a></li>
        <li><a href="<?= e(page_link('/prices', 'dive-calculator')) ?>"><?= te('calc_jump_chip') ?></a></li>
        <li><a href="<?= e(page_link('/check-in')) ?>" rel="nofollow"><?= te('nav_checkin') ?></a></li>
        <li><a href="<?= e(page_link('/about')) ?>"><?= te('nav_about') ?></a></li>
        <li><a href="<?= e(page_link('/contact')) ?>"><?= te('nav_contact') ?></a></li>
      </ul>
    </div>
    <div class="footer-col">
      <h2 class="footer-title"><?= te('footer_contact') ?></h2>
      <ul class="footer-links footer-links--contact">
        <li>📍 <?= e(t('business_address_val') !== 'business_address_val' ? t('business_address_val') : (BUSINESS['street'] . ', ' . BUSINESS['city'])) ?></li>
        <li>💬 <?= te('lara_btn_label') ?> (WhatsApp): <a href="<?= e(lara_whatsapp_link('', 'footer_contact')) ?>" target="_blank" rel="noopener" data-track="whatsapp_click" data-placement="footer_contact"><bdi dir="ltr"><?= e(BUSINESS['phone_display']) ?></bdi></a></li>
        <li>📞 <a href="tel:<?= e(BUSINESS['phone']) ?>" data-track="phone_click"><bdi dir="ltr"><?= e(BUSINESS['phone_display']) ?></bdi></a></li>
        <li>✈️ Telegram: <a href="<?= e(LARA_TELEGRAM_URL) ?>" target="_blank" rel="noopener" data-track="telegram_click" data-placement="footer_telegram"><bdi dir="ltr"><?= e(LARA_PHONE_DISPLAY) ?></bdi></a></li>
        <li>✉️ <a href="mailto:<?= e(BUSINESS['email']) ?>" data-track="email_click"><bdi dir="ltr"><?= e(BUSINESS['email']) ?></bdi></a></li>
        <?php if (function_exists('sc_is_dual_stage') && sc_is_dual_stage() && !(defined('SC_HAS_CMS_WA_OVERRIDE') && SC_HAS_CMS_WA_OVERRIDE)): ?>
        <li class="footer-coex">🛡️ <?= ny2027_rtl_html(t('lara_coex_title')) ?>: <a href="<?= e(sayed_whatsapp_link('', 'footer_sayed')) ?>" target="_blank" rel="noopener" data-track="whatsapp_click" data-placement="footer_sayed"><bdi dir="ltr"><?= e(SAYED_PHONE_DISPLAY) ?></bdi></a> · <a href="mailto:<?= e(SAYED_OFFICIAL_EMAIL) ?>" data-track="email_click"><bdi dir="ltr"><?= e(SAYED_OFFICIAL_EMAIL) ?></bdi></a></li>
        <?php endif; ?>
        <li>🕗 <?= te('hours') ?>: <bdi dir="auto"><?= e(t('business_hours_val') !== 'business_hours_val' ? t('business_hours_val') : BUSINESS['hours_display']) ?></bdi></li>
      </ul>
    </div>
    <div class="footer-col">
      <h2 class="footer-title"><?= te('footer_follow') ?></h2>
      <ul class="social">
        <?php foreach (SOCIAL as $net => $href): if ($href === '') { continue; } $netHref = ($net === 'tripadvisor') ? ta_profile_url() : $href; $netLabel = social_label($net); $trackType = ($net === 'telegram') ? 'telegram_click' : 'outbound_link'; ?>
          <li><a class="social__btn social__btn--<?= e($net) ?>" href="<?= e($netHref) ?>" target="_blank" rel="noopener" data-track="<?= e($trackType) ?>" aria-label="<?= e($netLabel) ?>"><?= brand_icon($net, 18) ?><span><?= e($netLabel) ?></span></a></li>
        <?php endforeach; ?>
      </ul>
      <?php require ROOT_DIR . '/includes/newsletter_form.php'; ?>
    </div>
  </div>
  <div class="container footer-bottom">
    <span>© <bdi dir="ltr"><?= e(BUSINESS['founded'] . '–' . date('Y')) ?></bdi> <strong><?= e(SITE_NAME) ?></strong> (<?= e(t('padi_badge') !== 'padi_badge' ? t('padi_badge') : BUSINESS['padi_level']) ?>). <?= te('footer_rights') ?> 🔒</span>
    <span class="footer-bottom__links">
      <a href="<?= e(page_link('/privacy-policy')) ?>"><?= te('footer_privacy') ?></a>
      <a href="<?= e(page_link('/terms')) ?>"><?= te('footer_terms') ?></a>
      <button type="button" class="linklike" data-consent-open><?= te('footer_cookie_settings') ?></button>
    </span>
  </div>
</footer>

<?php if (($page['id'] ?? '') !== 'prices'): ?>
<div class="minicart no-print" data-minicart hidden>
  <div class="minicart__info">
    <strong data-minicart-count>0</strong>
    <span class="minicart__sep">·</span>
    <span class="minicart__sum" data-minicart-total><bdi dir="ltr">€0</bdi></span>
  </div>
  <a class="btn btn--primary btn--sm" href="<?= e(($page['id'] ?? '') === 'item' ? '#booking' : page_link('/prices', 'booking')) ?>" data-track="cta_click" data-placement="minicart_book"><?= te('minicart_review') ?> <?= e(sc_arrow_next()) ?></a>
</div>
<?php endif; ?>

<?php if (!in_array(($page['id'] ?? ''), ['item', 'thanks', 'checkin'], true)): ?>
<div class="mobile-quick-bar no-print" role="region" aria-label="<?= te('footer_contact') ?>">
  <a class="btn btn--wa mobile-quick-bar__wa" href="<?= e(lara_whatsapp_link('', 'mobile_sticky_bar')) ?>" target="_blank" rel="noopener" data-track="whatsapp_click" data-placement="mobile_sticky_bar">
    <?php include ROOT_DIR . '/assets/images/icon-whatsapp.svg'; ?><span><?= te('lara_btn_label') ?></span>
  </a>
  <button type="button" class="mobile-quick-bar__info" data-lara-toggle aria-controls="lara-drawer" aria-expanded="false" aria-label="<?= te('lara_card_title') ?>">
    <?= brand_icon('lara', 22) ?>
  </button>
  <a class="btn btn--ghost-dark mobile-quick-bar__call" href="tel:<?= e(BUSINESS['phone']) ?>" data-track="phone_click" data-placement="mobile_sticky_bar" aria-label="<?= te('cta_call') ?> <?= e(BUSINESS['phone_display']) ?>">📞</a>
</div>
<?php endif; ?>

<div class="lara-widget no-print" data-lara-widget>
  <button type="button" class="lara-float" data-lara-toggle aria-controls="lara-drawer" aria-expanded="false" aria-label="<?= te('lara_btn_label') ?>">
    <span class="lara-float__avatar" aria-hidden="true">
      <?= brand_icon('lara', 28) ?>
      <span class="lara-float__dot"></span>
    </span>
    <span class="lara-float__text">
      <strong><?= te('lara_btn_label') ?></strong>
      <small><?= te('lara_btn_sub') ?></small>
    </span>
  </button>

  <aside class="lara-drawer" id="lara-drawer" hidden role="dialog" aria-modal="false" aria-labelledby="lara-drawer-title">
    <div class="lara-drawer__head">
      <div class="lara-drawer__id">
        <span class="lara-drawer__avatar" aria-hidden="true"><?= brand_icon('lara', 38) ?></span>
        <div>
          <span class="lara-drawer__status"><span class="lara-drawer__pulse" aria-hidden="true"></span><?= te('lara_online_badge') ?></span>
          <h2 id="lara-drawer-title" class="lara-drawer__title"><?= te('lara_card_title') ?></h2>
          <p class="lara-drawer__role"><?= te('lara_card_role') ?></p>
        </div>
      </div>
      <button type="button" class="lara-drawer__close" data-lara-close aria-label="<?= te('close') ?>">✕</button>
    </div>

    <p class="lara-drawer__voice" dir="auto"><?= ny2027_rtl_html(t('lara_card_voice')) ?></p>

    <ul class="lara-drawer__pills">
      <li><?= ny2027_rtl_html(t('lara_pill_1')) ?></li>
      <li><?= ny2027_rtl_html(t('lara_pill_2')) ?></li>
      <li><?= ny2027_rtl_html(t('lara_pill_3')) ?></li>
      <li><?= ny2027_rtl_html(t('lara_pill_4')) ?></li>
    </ul>

    <div class="lara-drawer__ql">
      <strong><?= te('lara_ql_title') ?></strong>
      <div class="lara-drawer__ql-grid">
        <a href="<?= e(page_link('/prices', 'dive-calculator')) ?>" data-track="cta_click" data-placement="lara_ql_calc"><?= te('lara_ql_calc') ?></a>
        <a href="<?= e(page_link('/diving-courses-sharm-el-sheikh')) ?>" data-track="cta_click" data-placement="lara_ql_courses"><?= ny2027_rtl_html(t('lara_ql_courses')) ?></a>
        <a href="<?= e(page_link('/check-in')) ?>" data-track="cta_click" data-placement="lara_ql_checkin"><?= te('lara_ql_checkin') ?></a>
        <a href="<?= e(page_link('/dive-sites-sharm-el-sheikh')) ?>" data-track="cta_click" data-placement="lara_ql_sites"><?= te('lara_ql_sites') ?></a>
        <a href="<?= e(page_link('/new-year-2027')) ?>" data-track="cta_click" data-placement="lara_ql_ny2027"><?= ny2027_rtl_html(t('lara_ql_ny2027')) ?></a>
        <a href="<?= e(page_link('/creatives')) ?>" data-track="cta_click" data-placement="lara_ql_creatives"><?= te('lara_ql_creatives') ?></a>
      </div>
    </div>

    <div class="lara-drawer__ctas">
      <a class="btn btn--wa btn--block" href="<?= e(lara_whatsapp_link('', 'lara_drawer_wa')) ?>" target="_blank" rel="noopener" data-track="whatsapp_click" data-placement="lara_drawer_wa">
        <?= brand_icon('whatsapp', 18) ?><span><?= te('lara_wa_cta') ?> · <bdi dir="ltr"><?= e(BUSINESS['phone_display']) ?></bdi></span>
      </a>
      <div class="lara-drawer__subbtns">
        <a class="btn btn--ghost btn--sm" href="<?= e(LARA_TELEGRAM_URL) ?>" target="_blank" rel="noopener" data-track="telegram_click" data-placement="lara_drawer_tg"><?= brand_icon('telegram', 16) ?><span><?= te('lara_tg_cta') ?></span></a>
        <a class="btn btn--ghost btn--sm" href="tel:<?= e(BUSINESS['phone']) ?>" data-track="phone_click" data-placement="lara_drawer_call">📞 <span><?= te('lara_call_cta') ?></span></a>
      </div>
      <div class="lara-drawer__email">
        <span><?= te('lara_res_email_lbl') ?>:</span>
        <a href="mailto:<?= e(BUSINESS['email']) ?>" data-track="email_click" data-placement="lara_drawer_email"><bdi dir="ltr"><?= e(BUSINESS['email']) ?></bdi></a>
      </div>
    </div>

    <?php if (function_exists('sc_is_dual_stage') && sc_is_dual_stage() && !(defined('SC_HAS_CMS_WA_OVERRIDE') && SC_HAS_CMS_WA_OVERRIDE)): ?>
    <div class="lara-drawer__coex">
      <small><?= ny2027_rtl_html(t('lara_coex_title')) ?></small>
      <div class="lara-drawer__coex-links">
        <a href="<?= e(sayed_whatsapp_link('', 'lara_drawer_sayed')) ?>" target="_blank" rel="noopener" data-track="whatsapp_click" data-placement="lara_drawer_sayed">💬 <bdi dir="ltr"><?= e(SAYED_PHONE_DISPLAY) ?></bdi></a>
        <a href="tel:<?= e(SAYED_PHONE) ?>" data-track="phone_click" data-placement="lara_drawer_sayed_call">📞 <bdi dir="ltr"><?= e(SAYED_PHONE_DISPLAY) ?></bdi></a>
        <a href="mailto:<?= e(SAYED_OFFICIAL_EMAIL) ?>" data-track="email_click" data-placement="lara_drawer_sayed_email">✉️ <bdi dir="ltr"><?= e(SAYED_OFFICIAL_EMAIL) ?></bdi></a>
      </div>
    </div>
    <?php endif; ?>
  </aside>
</div>

<div class="consent" id="consent" role="dialog" aria-live="polite" aria-labelledby="consent-title" <?= consent_state() === 'unset' ? '' : 'hidden' ?>>
  <div class="consent__inner">
    <div>
      <h2 id="consent-title" class="consent__title"><?= te('consent_title') ?></h2>
      <p><?= te('consent_text') ?> <a href="<?= e(page_link('/privacy-policy')) ?>"><?= te('consent_policy') ?></a></p>
    </div>
    <div class="consent__actions">
      <button type="button" class="btn btn--ghost" data-consent="essential"><?= te('consent_essential') ?></button>
      <button type="button" class="btn btn--primary" data-consent="all"><?= te('consent_accept') ?></button>
    </div>
  </div>
</div>
<script src="/assets/js/phone-code-picker.js?v=1" defer></script>
</body>
</html>
<?php
if (
    defined('LARA_EMAIL_AUTOREPLY') && LARA_EMAIL_AUTOREPLY
    && SMTP_USER !== '' && SMTP_PASS !== ''
    && defined('GEMINI_API_KEY') && GEMINI_API_KEY !== ''
    && (function_exists('litespeed_finish_request') || function_exists('fastcgi_finish_request'))
) {
    $scEmailStamp = LEADS_STORAGE_DIR . '/.lara_email_poll.stamp';
    if (!is_file($scEmailStamp) || (time() - (int) @filemtime($scEmailStamp)) >= 180) {
        @touch($scEmailStamp);
        @ignore_user_abort(true);
        if (function_exists('litespeed_finish_request')) {
            @litespeed_finish_request();
        } elseif (function_exists('fastcgi_finish_request')) {
            @fastcgi_finish_request();
        }
        try {
            require_once ROOT_DIR . '/includes/lara_email_concierge.php';
            lara_email_poll_and_reply(true, 2, null);
        } catch (\Throwable $e) {
            error_log('Lara email background poll error: ' . $e->getMessage());
        }
        $scGbpStamp = LEADS_STORAGE_DIR . '/.lara_gbp_poll.stamp';
        $scGbpOAuth = LEADS_STORAGE_DIR . '/lara_gbp_oauth.json';
        if (
            (GBP_REFRESH_TOKEN !== '' || is_file($scGbpOAuth))
            && (!is_file($scGbpStamp) || (time() - (int) @filemtime($scGbpStamp)) >= 1800)
        ) {
            @touch($scGbpStamp);
            try {
                require_once ROOT_DIR . '/includes/lara_reviews_concierge.php';
                lara_gbp_api_sweep_and_reply(true, 2, 5);
            } catch (\Throwable $e) {
                error_log('Lara GBP reviews background sweep error: ' . $e->getMessage());
            }
        }
    }
}

