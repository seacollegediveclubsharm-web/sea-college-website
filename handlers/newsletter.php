<?php
/**
 * POST /handlers/newsletter.php — email opt-in (CSRF, honeypot, rate limit).
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/lead_lib.php';

require_post_and_csrf();

$email = clean_line($_POST['email'] ?? '', 160);
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    respond(false, ['message' => t('newsletter_err'), 'errors' => ['email' => t('newsletter_err')]], $_SERVER['HTTP_REFERER'] ?? '/');
}

$_SESSION['last_submit'] = time();
$eventId = 'nl_' . bin2hex(random_bytes(8));
$attr = collect_attribution_from_post();
$attrBase = $attr;
$fbcVal = (string) ($attrBase['fbc'] ?? '');
$fbpVal = (string) ($attrBase['fbp'] ?? '');
unset($attrBase['fbc'], $attrBase['fbp']);

$row = [
    'subscribed_at' => gmdate('c'),
    'event_id' => $eventId,
    'email' => $email,
    'lang' => LANG,
    'consent_state' => consent_state(),
] + $attrBase + [
    'fbc' => $fbcVal,
    'fbp' => $fbpVal,
];

store_csv('newsletter.csv', $row);

$sayedWa = sc_eng_sayed_dispatch_confirmation([
    'source_label' => 'Website Newsletter Form',
    'event_id'     => $eventId,
    'email'        => $email,
    'lang'         => LANG,
    'submitted_by' => 'Website Form',
    'utm_source'   => (string) ($attr['utm_source'] ?? ''),
    'utm_campaign' => (string) ($attr['utm_campaign'] ?? ''),
]);

if (CRM_WEBHOOK_URL !== '') {
    post_json(CRM_WEBHOOK_URL, [
        'type'                => 'newsletter',
        'estimated_eur'       => 0.0,
        'eng_sayed_wa_number' => $sayedWa['whatsapp_number'],
        'eng_sayed_wa_url'    => $sayedWa['wa_url'],
        'lara_wa_url'         => $sayedWa['lara_wa_url'],
    ] + $row);
}
meta_capi_event('CompleteRegistration', $eventId, [
    'email' => $email,
    'fbclid' => $attr['fbclid'] ?? '',
    'fbc' => $fbcVal,
    'fbp' => $fbpVal,
], ['content_name' => 'newsletter']);

respond(true, [
    'message'              => t('newsletter_ok'),
    'event_id'             => $eventId,
    'eng_sayed_wa_url'     => $sayedWa['wa_url'],
    'eng_sayed_wa_number'  => $sayedWa['whatsapp_number'],
    'eng_sayed_wa_display' => $sayedWa['whatsapp_display'],
    'lara_wa_url'          => $sayedWa['lara_wa_url'],
], $_SERVER['HTTP_REFERER'] ?? '/');
