<?php
/**
 * POST /handlers/newsletter.php — email opt-in (CSRF, honeypot, rate limit).
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/lead_lib.php';

require_post_and_csrf('newsletter');

$email  = clean_line($_POST['email'] ?? '', 160);
$source = clean_line($_POST['source'] ?? ($_POST['form_id'] ?? 'newsletter'), 48);
$name   = clean_line($_POST['name'] ?? '', 100);
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    respond(false, ['message' => t('newsletter_err'), 'errors' => ['email' => t('newsletter_err')]], $_SERVER['HTTP_REFERER'] ?? '/');
}

if (sc_ip_rate_limit_exceeded(RATE_LIMIT_SECONDS, 25, 'newsletter', true)) {
    respond(false, ['message' => t('form_error_rate'), 'status' => 429], $_SERVER['HTTP_REFERER'] ?? '/');
}
$_SESSION['last_submit_newsletter'] = time();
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

try {
    require_once dirname(__DIR__) . '/includes/erp_db.php';
    $srcLow = strtolower($source);
    $nlForm = (str_contains($srcLow, 'ny2027') || str_contains($srcLow, 'vip')) ? 'ny2027_newsletter' : 'newsletter';
    $nlLead = [
        'received_at' => $row['subscribed_at'],
        'event_id'    => $eventId,
        'form'        => $nlForm,
        'lang'        => LANG,
        'name'        => $name !== '' ? $name : explode('@', $email)[0],
        'phone'       => '',
        'email'       => $email,
        'interest'    => $source !== '' ? ('Newsletter (' . $source . ')') : 'Newsletter Opt-In',
        'people'      => 1,
        'date'        => '',
        'hotel'       => '',
        'level'       => '',
        'message'     => 'Newsletter subscription (' . $source . ')',
        'cart'        => [],
        'estimated_total_eur' => 0.0,
    ] + $attr;
    sc_erp_ingest_website_lead($nlLead);
    if (function_exists('sc_erp_pdo') && function_exists('sc_erp_push_notification')) {
        $erpPdo = sc_erp_pdo();
        if ($erpPdo) {
            sc_erp_push_notification(
                $erpPdo,
                'lara.care',
                'NEWSLETTER_SIGNUP',
                $eventId,
                '✉️ New Newsletter Signup: ' . $email,
                '✉️ اشتراك نشرة بريدية جديد: ' . $email,
                "{$email} subscribed via {$source} (" . strtoupper(LANG) . ').',
                "اشترك {$email} في النشرة البريدية عبر {$source} (" . strtoupper(LANG) . ').'
            );
        }
    }
} catch (\Throwable $e) {
    // Non-fatal
}

if (str_contains(strtolower($source), 'vip') || str_contains(strtolower($source), 'ny2027')) {
    sc_send_reservation_notification(
        'New ' . $source . ' newsletter signup — ' . $email,
        "Email: {$email}\nSource: {$source}\nLang: " . LANG . "\nEvent ID: {$eventId}",
        $email
    );
}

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
        'source'              => $source,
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
