<?php
/** Thank-you page: confirms the request and fires browser conversion events once (de-duplicated with CAPI via event_id). */
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
require ROOT_DIR . '/includes/components.php';
require_once ROOT_DIR . '/includes/eng_sayed_wa_confirm.php';

$conv = is_array($_SESSION['conversion'] ?? null) ? $_SESSION['conversion'] : null;
$checkin_prefill = is_array($_SESSION['checkin_prefill'] ?? null) ? $_SESSION['checkin_prefill'] : [];
unset($_SESSION['conversion']); // fire once only (refresh won't double count)

$ctaSource = is_array($conv['client_ctas'] ?? null)
    ? $conv['client_ctas']
    : (is_array($checkin_prefill['client_ctas'] ?? null) ? $checkin_prefill['client_ctas'] : null);
if ($ctaSource === null) {
    $pfStr = static fn(string $k): string => (isset($checkin_prefill[$k]) && is_scalar($checkin_prefill[$k]) && !is_bool($checkin_prefill[$k])) ? (string) $checkin_prefill[$k] : '';
    $fallbackBooking = array_filter([
        'lang'          => LANG,
        'booking_ref'   => sc_get_str('ref', $pfStr('booking_ref') !== '' ? $pfStr('booking_ref') : $pfStr('event_id')),
        'trip_name'     => sc_get_str('trip', $pfStr('interest')),
        'guest_name'    => sc_get_str('name', $pfStr('name')),
        'guest_phone'   => sc_get_str('phone', $pfStr('phone')),
        'trip_date'     => sc_get_str('date', $pfStr('date')),
        'hotel_name'    => sc_get_str('hotel', $pfStr('hotel')),
        'level'         => $pfStr('level'),
        'is_diver_trip' => (isset($_GET['diver']) && is_scalar($_GET['diver']) && !is_bool($_GET['diver']) && trim((string) $_GET['diver']) !== '')
            ? ((int) $_GET['diver'] === 1)
            : null,
    ], static fn($v): bool => $v !== null && $v !== '');
    $ctaSource = sc_booking_client_ctas($fallbackBooking, LANG);
}
$isDiver      = !empty($ctaSource['is_diver_trip']);
$primaryCta   = $ctaSource['primary'] ?? ['label' => 'View Full Booking Details', 'url' => page_link('/booking-details')];
$secondaryCta = ($isDiver && is_array($ctaSource['secondary'] ?? null)) ? $ctaSource['secondary'] : null;
$laraWaUrl    = (string) ($conv['lara_wa_url'] ?? $checkin_prefill['lara_wa_url'] ?? whatsapp_link('', 'thank_you'));

$page['id'] = 'thanks';
$page['title'] = t('meta_thanks_title');
$page['description'] = t('thanks_text');
$page['noindex'] = true;

require ROOT_DIR . '/includes/header.php';

if ($conv !== null):
    $payload = [
        'event_id' => (string) $conv['event_id'],
        'value' => (float) $conv['value'],
        'currency' => (string) $conv['currency'],
        'form' => (string) $conv['form'],
        'items' => $conv['items'],
        'user_data' => (object) array_filter([
            'sha256_email_address' => (string) $conv['em_sha256'],
            'sha256_phone_number' => (string) $conv['ph_sha256'],
        ]),
    ];
    $json = json_encode($payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
?>
<script>
window.SC_CONVERSION = <?= $json ?>;
(function (c) {
  // Enhanced Conversions: push pre-hashed SHA-256 email/phone to dataLayer for both GTM & gtag.
  if (Object.keys(c.user_data).length) { gtag('set', 'user_data', c.user_data); }
  // GTM / GA4: generate_lead + ecommerce items + user_data in the dataLayer.
  dataLayer.push({ ecommerce: null });
  dataLayer.push({
    event: 'generate_lead', form_id: c.form, event_id: c.event_id,
    value: c.value, currency: c.currency, user_data: c.user_data,
    ecommerce: { currency: c.currency, value: c.value, items: c.items }
  });
<?php if (!GA4_VIA_GTM && GA4_ID !== ''): ?>
  // Direct GA4 generate_lead event (set GA4_VIA_GTM=1 if firing via GTM tag instead).
  gtag('event', 'generate_lead', { value: c.value, currency: c.currency, form_id: c.form, transaction_id: c.event_id, items: c.items });
<?php endif; ?>
<?php if (!GOOGLE_ADS_VIA_GTM && GOOGLE_ADS_ID !== '' && GOOGLE_ADS_LEAD_LABEL !== ''): ?>
  // Direct Google Ads conversion (set GOOGLE_ADS_VIA_GTM=1 if firing via GTM tag instead).
  gtag('event', 'conversion', { send_to: <?= json_encode(GOOGLE_ADS_ID . '/' . GOOGLE_ADS_LEAD_LABEL, JSON_HEX_TAG) ?>, value: (c.value > 0 ? c.value : 45), currency: (c.currency || 'EUR'), transaction_id: c.event_id });
<?php endif; ?>
  // Meta "Lead" / TikTok "SubmitForm" are fired by consent.js after the pixels load (consent required).
})(window.SC_CONVERSION);
</script>
<?php elseif (!GOOGLE_ADS_VIA_GTM && GOOGLE_ADS_ID !== '' && GOOGLE_ADS_LEAD_LABEL !== '' && (isset($_GET['gtm_debug']) || isset($_GET['verify_tag']) || isset($_GET['__gsa']))): ?>
<script>
// Google Ads Tag Assistant / Troubleshoot verification ping (non-biddable without gclid)
gtag('event', 'conversion', {
  send_to: <?= json_encode(GOOGLE_ADS_ID . '/' . GOOGLE_ADS_LEAD_LABEL, JSON_HEX_TAG) ?>,
  value: 45,
  currency: 'EUR',
  transaction_id: 'sc_tag_verify_' + Date.now()
});
</script>
<?php endif; ?>
<section class="section section--center">
  <div class="container container--narrow center">
    <nav class="ci27-steps" aria-label="Checkout steps" style="margin-bottom:1.5rem">
      <span class="ci27-step is-done">
        <span class="ci27-step__dot">✓</span>
        <span>Guest &amp; Trip Details</span>
      </span>
      <a href="#confirm-booking" class="ci27-step <?= $isDiver ? 'is-active' : 'is-done' ?>" aria-current="<?= $isDiver ? 'step' : 'false' ?>">
        <span class="ci27-step__dot">2</span>
        <span>Diver Check-In Portal</span>
      </a>
    </nav>
    <p class="big-emoji" aria-hidden="true">🐠</p>
    <h1><?= te('thanks_title') ?></h1>
    <p><?= te('thanks_text') ?></p>
    <?php if (!empty($checkin_prefill['name']) || !empty($checkin_prefill['interest'])): ?>
    <div class="card" style="text-align:start;margin:1.25rem auto;padding:1rem 1.25rem">
      <h2 style="font-size:1.05rem;margin:0 0 .5rem">Step 1 Summary — Guest &amp; Trip Details</h2>
      <p style="margin:.25rem 0"><strong>Guest:</strong> <?= e((string) ($checkin_prefill['name'] ?? '')) ?><?= !empty($checkin_prefill['nationality']) ? ' (' . e((string) $checkin_prefill['nationality']) . ')' : '' ?> · <?= e((string) ($checkin_prefill['phone'] ?? '')) ?></p>
      <?php if (!empty($checkin_prefill['hotel'])): ?>
      <p style="margin:.25rem 0"><strong>Hotel:</strong> <?= e((string) $checkin_prefill['hotel']) ?><?= !empty($checkin_prefill['room_number']) ? ' · Room ' . e((string) $checkin_prefill['room_number']) : '' ?></p>
      <?php endif; ?>
      <p style="margin:.25rem 0"><strong>Trip:</strong> <?= e((string) ($checkin_prefill['interest'] ?? '')) ?><?= !empty($checkin_prefill['date']) ? ' · ' . e((string) $checkin_prefill['date']) : '' ?> · <?= (int) ($checkin_prefill['people'] ?? 1) ?> pax</p>
    </div>
    <?php endif; ?>
    <p class="hero__ctas hero__ctas--center">
      <a class="btn btn--primary btn--lg" href="<?= e((string) $primaryCta['url']) ?>" data-cta-order="1" data-cta-role="booking-details">🎫 <span><?= e((string) $primaryCta['label']) ?></span></a>
      <?php if ($isDiver && $secondaryCta !== null && !empty($secondaryCta['url'])): ?>
        <a class="btn btn--add btn--lg" href="#confirm-booking" data-cta-order="2" data-cta-role="diver-checkin">🤿 <span>Step 2: <?= e((string) $secondaryCta['label']) ?></span></a>
      <?php endif; ?>
      <a class="btn btn--wa btn--lg" href="<?= e($laraWaUrl) ?>" target="_blank" rel="noopener" data-track="whatsapp_click" data-placement="thank_you"><?php include ROOT_DIR . '/assets/images/icon-whatsapp.svg'; ?><span><?= te('cta_whatsapp') ?></span></a>
      <a class="btn btn--ghost btn--lg" href="<?= e(page_link('/')) ?>"><?= te('thanks_back') ?></a>
    </p>
  </div>
  <?php if ($isDiver): ?>
  <div class="container container--narrow" id="confirm-booking" style="margin-top:2rem;text-align:start">
    <?php
    $checkin_event_id   = $conv !== null ? (string) $conv['event_id'] : (string) ($checkin_prefill['event_id'] ?? '');
    $checkin_standalone = false;
    include ROOT_DIR . '/includes/checkin_form.php';
    ?>
  </div>
  <?php endif; ?>
</section>
<?php require ROOT_DIR . '/includes/footer.php';
