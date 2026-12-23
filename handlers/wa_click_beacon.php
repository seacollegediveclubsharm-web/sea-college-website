<?php
/**
 * POST /handlers/wa_click_beacon.php
 * Stateless server-side attribution beacon for WhatsApp & phone click conversions.
 * - Zero session cookie (`SC_NO_SESSION`), preserving 100% CDN edge cache for GET pages.
 * - Enforces same-origin Origin/Referer verification + per-IP rate limiting (90/hr).
 * - Persists `storage/wa_clicks.csv` and forwards attributed / high-intent clicks (`GCLID`, `FBCLID`,
 *   UTM campaigns, Quick-Book, Calculator, Booking Form) to Google Sheets OCT CRM webhook (`2s` timeout).
 */
declare(strict_types=1);

define('SC_NO_SESSION', true);
require_once dirname(__DIR__) . '/includes/lead_lib.php';

header('Cache-Control: no-store');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit;
}

/* 1) Same-origin check via strict untrimmed HTTP_ORIGIN or HTTP_REFERER */
$rawReferer = is_string($_SERVER['HTTP_REFERER'] ?? null) ? $_SERVER['HTTP_REFERER'] : '';
$originAllowed = false;
if (sc_allowed_origin_hosts() !== []) {
    if (array_key_exists('HTTP_ORIGIN', $_SERVER)) {
        $originAllowed = is_string($_SERVER['HTTP_ORIGIN']) && sc_is_valid_http_origin($_SERVER['HTTP_ORIGIN']);
    } elseif (array_key_exists('HTTP_REFERER', $_SERVER)) {
        $originAllowed = is_string($_SERVER['HTTP_REFERER']) && sc_is_valid_http_referer($_SERVER['HTTP_REFERER']);
    }
}
if (!$originAllowed) {
    http_response_code(403);
    exit;
}
$referer = trim($rawReferer);

/* 2) Stateless per-IP rate limit (1s min interval, 90/hr max, isolated 'wa_beacon' bucket) */
if (sc_ip_rate_limit_exceeded(1, 90, 'wa_beacon')) {
    http_response_code(204);
    exit;
}

/* 3) Parse JSON body (sendBeacon / fetch) or standard POST fields */
$rawBody = (string) @file_get_contents('php://input');
$data = [];
if ($rawBody !== '') {
    $decoded = json_decode(substr($rawBody, 0, 8192), true);
    if (is_array($decoded)) {
        $data = $decoded;
    }
}
if (!$data && !empty($_POST)) {
    $data = $_POST;
}

$kind = clean_line($data['kind'] ?? 'whatsapp_click', 24);
if (!in_array($kind, ['whatsapp_click', 'phone_click', 'telegram_click'], true)) {
    $kind = 'whatsapp_click';
}

$placement = clean_line($data['placement'] ?? 'general', 60);
$pageUrl   = clean_line($data['page_url'] ?? $referer, 300);
$lang      = clean_line($data['lang'] ?? LANG, 8);
if (!isset(SUPPORTED_LANGS[$lang])) {
    $lang = LANG;
}
$itemId    = clean_line($data['item_id'] ?? '', 60);
$itemName  = clean_line($data['item_name'] ?? '', 180);
$rawVal    = $data['value'] ?? $data['estimated_eur'] ?? $data['estimated_total_eur'] ?? 0;
$value     = is_numeric($rawVal) ? round(max(0.0, min(50000.0, (float) $rawVal)), 2) : 0.0;
$date      = clean_line($data['date'] ?? '', 16);
$qty       = isset($data['qty']) ? max(0, min(60, (int) $data['qty'])) : 0;
$hotel     = clean_line($data['hotel'] ?? '', 140);

/* Merge posted attribution with server-side sc_attr cookie attribution */
$cookieAttr = attribution();
$attr = [];
foreach (['gclid', 'gbraid', 'wbraid', 'fbclid', 'ttclid', 'msclkid', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'] as $k) {
    $val = clean_line($data[$k] ?? '', 240);
    if ($val === '' && !empty($cookieAttr[$k]) && is_string($cookieAttr[$k])) {
        $val = clean_line($cookieAttr[$k], 240);
    }
    $attr[$k] = $val;
}
$fbc = sc_resolve_fbc($attr, clean_line($data['fbc'] ?? '', 300));
$fbp = sc_resolve_fbp($attr, clean_line($data['fbp'] ?? '', 300));

$rawEvId = clean_line($data['event_id'] ?? '', 48);
$eventId = (preg_match('/^wa_[a-zA-Z0-9_]{8,40}$/', $rawEvId)) ? $rawEvId : ('wa_' . bin2hex(random_bytes(8)));
$chSummary = sc_resolve_channel_summary($attr + $cookieAttr);

$rawSeller = clean_line($data['seller'] ?? '', 64);
if ($rawSeller === '') {
    $rawSeller = clean_line($data['rep'] ?? '', 64);
}
if ($rawSeller === '') {
    $rawSeller = clean_line($_COOKIE['sc_seller'] ?? '', 64);
}
if ($rawSeller === '' && !empty($cookieAttr['seller'])) {
    $rawSeller = clean_line((string) $cookieAttr['seller'], 64);
}
if ($rawSeller === '' && !empty($cookieAttr['rep'])) {
    $rawSeller = clean_line((string) $cookieAttr['rep'], 64);
}
$sellerInfo = sc_resolve_seller_attribution($rawSeller);

$row = [
    'clicked_at'      => gmdate('c'),
    'event_id'        => $eventId,
    'kind'            => $kind,
    'placement'       => $placement,
    'lang'            => $lang,
    'item_id'         => $itemId,
    'item_name'       => $itemName,
    'value_eur'       => $value,
    'qty'             => $qty > 0 ? $qty : '',
    'date'            => $date,
    'hotel'           => $hotel,
    'page_url'        => $pageUrl,
    'gclid'           => $attr['gclid'],
    'gbraid'          => $attr['gbraid'],
    'wbraid'          => $attr['wbraid'],
    'fbclid'          => $attr['fbclid'],
    'ttclid'          => $attr['ttclid'],
    'msclkid'         => $attr['msclkid'],
    'utm_source'      => $attr['utm_source'],
    'utm_medium'      => $attr['utm_medium'],
    'utm_campaign'    => $attr['utm_campaign'],
    'utm_term'        => $attr['utm_term'],
    'ip_hash'         => hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . date('Y-m')),
    'utm_content'     => $attr['utm_content'],
    'fbc'             => $fbc,
    'fbp'             => $fbp,
    'estimated_eur'   => $value,
    'seller'          => $sellerInfo['seller'],
    'seller_username' => $sellerInfo['seller_username'],
    'sales_rep'       => $sellerInfo['sales_rep'],
    'seller_branch'   => $sellerInfo['seller_branch'],
];

store_csv('wa_clicks.csv', $row);
require_once dirname(__DIR__) . '/includes/erp_db.php';
sc_erp_ingest_wa_beacon($row);

/* 4) Consent-aware Server-Side Meta CAPI Contact event (1:1 deduplicated via $eventId with browser fbq Contact) */
$waCapiCustom = [
    'currency'     => 'EUR',
    'value'        => $value > 0 ? $value : 35.0,
    'content_name' => $itemName !== '' ? $itemName : ($placement . '_' . $kind),
];
if ($itemId !== '' && sc_is_catalog_product_id($itemId)) {
    $waCapiCustom['content_type'] = 'product';
    $waCapiCustom['content_ids']  = [$itemId];
}
meta_capi_event('Contact', $eventId, [
    'fbclid' => $attr['fbclid'],
    'fbc'    => $fbc,
    'fbp'    => $fbp,
], $waCapiCustom);

/* 5) Forward attributed or high-intent booking WhatsApp clicks to OCT CRM Sheet (fast 2s timeout) */
$keyPlacements = [
    'item_quickbook', 'item_sticky_bar', 'item_sidebar', 'item_top_banner_wa',
    'booking_form', 'contact_form', 'form_wa',
    'dive_calculator', 'checkin_wa', 'checkin_portal', 'thankyou_checkin', 'checkin_confirm_sayed',
    'guide_sidebar', 'thank_you',
    'contact', 'contact_nap', 'contact_telegram', 'contact_sayed',
    'footer_sayed', 'footer_telegram',
    'lara_drawer_wa', 'lara_drawer_call', 'lara_drawer_sayed', 'lara_drawer_sayed_call', 'lara_drawer_tg',
    'ny2027_hero_wa', 'topbar_lara', 'topbar_sayed',
    'ny2027_campaign_wa', 'ny2027_vip_wa', 'ny2027_vip_sayed', 'ny2027_kit_wa', 'ny2027_challenge_wa',
    'mobile_item_lara',
];
$shouldSyncCrm = CRM_WEBHOOK_URL !== '' && (
    $attr['gclid'] !== ''
    || $attr['gbraid'] !== ''
    || $attr['wbraid'] !== ''
    || $attr['fbclid'] !== ''
    || $attr['ttclid'] !== ''
    || $attr['msclkid'] !== ''
    || $fbc !== ''
    || $itemId !== ''
    || $attr['utm_campaign'] !== ''
    || $sellerInfo['seller'] !== ''
    || in_array($placement, $keyPlacements, true)
);

if ($shouldSyncCrm) {
    $crmPayload = [
        'type'                => 'whatsapp_click',
        'received_at'         => $row['clicked_at'],
        'event_id'            => $eventId,
        'kind'                => $kind,
        'placement'           => $placement,
        'lang'                => $lang,
        'interest'            => $itemName !== '' ? $itemName : ($placement . ' (' . $kind . ')'),
        'item_id'             => $itemId,
        'people'              => $qty > 0 ? $qty : 1,
        'date'                => $date,
        'hotel'               => $hotel,
        'estimated_eur'       => $value,
        'estimated_total_eur' => $value,
        'page_url'            => $pageUrl,
        'gclid'               => $attr['gclid'],
        'gbraid'              => $attr['gbraid'],
        'wbraid'              => $attr['wbraid'],
        'fbclid'              => $attr['fbclid'],
        'ttclid'              => $attr['ttclid'],
        'msclkid'             => $attr['msclkid'],
        'fbc'                 => $fbc,
        'fbp'                 => $fbp,
        'utm_source'          => $attr['utm_source'],
        'utm_medium'          => $attr['utm_medium'],
        'utm_campaign'        => $attr['utm_campaign'],
        'utm_term'            => $attr['utm_term'],
        'utm_content'         => $attr['utm_content'],
        'channel_source'      => $chSummary['channel_source'],
        'first_channel'       => $chSummary['first_channel'],
        'journey_path'        => $chSummary['journey_path'],
        'seller'              => $sellerInfo['seller'],
        'seller_username'     => $sellerInfo['seller_username'],
        'sales_rep'           => $sellerInfo['sales_rep'],
        'seller_branch'       => $sellerInfo['seller_branch'],
    ];
    post_json(CRM_WEBHOOK_URL, $crmPayload, 2);
}

http_response_code(204);
