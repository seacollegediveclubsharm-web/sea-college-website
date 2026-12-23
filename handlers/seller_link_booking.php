<?php
/**
 * POST /handlers/seller_link_booking.php
 * Handles guest self-booking from a Seller's Shareable Digital Brochure Link (`/s/<code>` or `/<lang>/s/<code>`).
 * - Strictly `noindex, nofollow`.
 * - Resolves Seller + Unified Trip (`master_trips_catalog`), computes Adult/Child/Infant EUR & EGP total,
 *   hidden Supplier Adult/Child cost, and hidden `PENDING_EXECUTION` Seller Commission.
 * - Inserts reservation under the Seller's name with `workflow_stage = 'AWAITING_SELLER_CONFIRM'`
 *   and fires an instant in-app notification to the Seller!
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/lead_lib.php';
require_once dirname(__DIR__) . '/includes/erp_db.php';

sc_ensure_session();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'POST required']);
    exit;
}

if (!sc_has_valid_post_origin_and_host()) {
    http_response_code(403);
    echo json_encode([
        'ok'      => false,
        'error'   => 'csrf',
        'message' => t('form_error_csrf'),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$raw = (string) @file_get_contents('php://input');
$in  = json_decode($raw, true);
if (!is_array($in)) {
    $in = $_POST;
}

if (!empty($in['website_url'])) {
    // Honeypot bot trap
    echo json_encode(['ok' => true, 'voucher_no' => 'SLB-00000']);
    exit;
}

$rawCsrf = $in['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
$csrf = is_string($rawCsrf) ? $rawCsrf : '';
$inStr   = static fn(mixed $v, string $default = ''): string => (is_scalar($v) && !is_bool($v)) ? trim((string) $v) : $default;
$inInt   = static fn(mixed $v, int $default = 0): int => (is_numeric($v) && !is_bool($v)) ? (int) $v : $default;
$inFloat = static fn(mixed $v, float $default = 0.0): float => (is_numeric($v) && !is_bool($v) && is_finite((float) $v)) ? (float) $v : $default;
if (!csrf_verify($csrf)) {
    http_response_code(419);
    echo json_encode(['ok' => false, 'error' => 'Session token expired — please refresh the page']);
    exit;
}

if (sc_ip_rate_limit_exceeded(RATE_LIMIT_SECONDS, 25, 'seller_link', false)) {
    http_response_code(429);
    echo json_encode(['ok' => false, 'error' => t('form_error_rate')], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$pdo = sc_erp_pdo();
if (!$pdo) {
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => 'Booking service temporarily unavailable']);
    exit;
}

$sellerToken = clean_line($in['seller'] ?? ($_COOKIE['sc_seller'] ?? ''), 64);
$isOnlineDirect = ($sellerToken === '')
    || (function_exists('sc_erp_is_online_unified_seller_token') && sc_erp_is_online_unified_seller_token($sellerToken));
$seller = $isOnlineDirect ? null : sc_erp_resolve_seller($pdo, $sellerToken);
if (!$seller) {
    $isOnlineDirect = true;
}
$onlineSellerRow = ($isOnlineDirect && function_exists('sc_erp_get_online_seller_user'))
    ? sc_erp_get_online_seller_user($pdo)
    : null;

$rawLang   = strtolower(clean_line($in['lang'] ?? 'en', 8));
$lang      = in_array($rawLang, ['en', 'ar', 'ru', 'de', 'it', 'fr', 'pl', 'zh'], true) ? $rawLang : 'en';
$guestName = clean_line($in['guest_name'] ?? ($in['name'] ?? ''), 120);
$phone     = clean_line($in['phone'] ?? ($in['guest_phone'] ?? ''), 48);
$rawEmail  = strtolower(clean_line($in['guest_email'] ?? ($in['email'] ?? ''), 140));
$guestEmail= ($rawEmail !== '' && filter_var($rawEmail, FILTER_VALIDATE_EMAIL)) ? $rawEmail : '';
$hotel     = clean_line($in['hotel_name'] ?? ($in['hotel'] ?? ''), 120);
$room      = clean_line($in['room_no'] ?? '', 32);
$nat       = clean_line($in['nationality'] ?? strtoupper($lang), 40);
$tripCode  = clean_line($in['trip_code'] ?? ($in['product_code'] ?? 'exc-white-island-ras-mohammed-boat'), 64);
$rawTripDate = $in['trip_date'] ?? '';
$tripDate  = gmdate('Y-m-d', time() + 86400);
if (is_string($rawTripDate) && preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $rawTripDate, $tdm)) {
    $tdYear = (int) $tdm[1];
    $tdMon  = (int) $tdm[2];
    $tdDay  = (int) $tdm[3];
    if ($tdYear >= 2020 && $tdYear <= 2100 && checkdate($tdMon, $tdDay, $tdYear)) {
        $tripDate = $rawTripDate;
    }
}
$adults    = max(1, min(50, (int) ($in['adults'] ?? 2)));
$children  = max(0, min(30, (int) ($in['children'] ?? 0)));
$infants   = max(0, min(15, (int) ($in['infants'] ?? 0)));
$notes     = clean_line($in['notes'] ?? '', 240);

if ($guestName === '' || $phone === '') {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Please enter your name and WhatsApp / phone number']);
    exit;
}

$phoneDigitsOnly = preg_replace('/\D+/', '', $phone) ?? '';
$isSelfCompanyPhone = (function_exists('sc_erp_is_company_self_phone') && sc_erp_is_company_self_phone($phone))
    || (function_exists('sc_crm_is_company_self_phone') && sc_crm_is_company_self_phone($phone));
if (strlen($phoneDigitsOnly) < 7 || $isSelfCompanyPhone) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => "Please enter the guest's personal WhatsApp / phone number"]);
    exit;
}

if (sc_ip_rate_limit_exceeded(RATE_LIMIT_SECONDS, 25, 'seller_link', true)) {
    http_response_code(429);
    echo json_encode(['ok' => false, 'error' => t('form_error_rate')], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$fx       = sc_erp_fx_rates($pdo);
$tripMeta = sc_erp_lookup_unified_trip($pdo, $tripCode);
$fin      = sc_erp_compute_trip_financials($tripMeta, $adults, $children, $infants, $fx);

$voNo   = 'SLB-' . random_int(10000, 99999);
$qrTok  = 'QR-' . strtoupper(bin2hex(random_bytes(6)));
[$wk, $mo, $qr, $yr] = sc_erp_period_parts($tripDate);

$tripName     = $tripMeta ? (string) $tripMeta['unified_name_en'] : $tripCode;
$resolvedCode = $tripMeta ? (string) $tripMeta['trip_code'] : $tripCode;
$listTotalEur = (float) $fin['catalog_total_eur'];
$listGrossEgp = (float) $fin['gross_total_egp'];
$supCostEgp   = (float) $fin['supplier_cost_egp'];
$saleMode     = (string) $fin['sale_mode'];

$sUser             = $seller ? (string) $seller['username'] : 'website.online';
$sRep              = $seller ? (string) $seller['rep_scope'] : 'WEBSITE';
$sSlug             = $seller ? (string) ($seller['referral_code'] ?: preg_replace('/\.sales$/i', '', $sUser)) : 'website';
$sBranch           = $seller ? (string) ($seller['branch_scope'] ?: 'CYRENE') : 'WEBSITE';
$sellerType        = $seller ? 'HOTEL_SELLER' : 'ONLINE_DIRECT';
$dbSellerUsername  = $seller ? $sUser : '';
$onlineAcc         = $seller ? '' : 'website.online';
$onlineHub         = $seller ? '' : 'WEBSITE_DIRECT';
$sellerDisplayName = $seller
    ? (string) $seller['display_name_en']
    : (string) ($onlineSellerRow['display_name_en'] ?? 'Sea College Online Concierge');

// Verify optional HMAC-signed promo token (?promo=...) — any tampering rejects cleanly back to 0 discount
$rawPromoToken = $in['promo_token'] ?? ($_GET['promo'] ?? '');
$promoToken   = is_string($rawPromoToken) ? trim($rawPromoToken) : '';
$verifiedPromo= $promoToken !== '' ? sc_erp_verify_promo_token($promoToken, $sSlug, $resolvedCode) : null;
if (!$verifiedPromo && $promoToken !== '' && $tripCode !== $resolvedCode) {
    $verifiedPromo = sc_erp_verify_promo_token($promoToken, $sSlug, $tripCode);
}
$discPolicy   = sc_erp_get_seller_discount_policy($pdo, $sUser);

if ($verifiedPromo && !empty($discPolicy['is_enabled'])) {
    $discRes = sc_erp_calculate_discount(
        $listGrossEgp,
        $saleMode === 'OUT_SIDE' ? $supCostEgp : 0.0,
        (string) $verifiedPromo['discount_type'],
        (float) $verifiedPromo['discount_value'],
        (string) $verifiedPromo['discount_currency'],
        $fx,
        $discPolicy,
        false
    );
} else {
    $discRes = [
        'list_total_egp'     => $listGrossEgp,
        'discount_type'      => 'NONE',
        'discount_value'     => 0.0,
        'discount_currency'  => 'EUR',
        'discount_egp'       => 0.0,
        'discount_eur_equiv' => 0.0,
        'net_total_egp'      => $listGrossEgp,
    ];
}

$discTypeOut = (string) $discRes['discount_type'];
$discValOut  = (float) $discRes['discount_value'];
$discCurrOut = (string) $discRes['discount_currency'];
$discEgpOut  = (float) $discRes['discount_egp'];
$discEurOut  = (float) $discRes['discount_eur_equiv'];
$grossEgp    = (float) $discRes['net_total_egp'];
$totalEur    = round($grossEgp / $fx['EUR'], 2);
$promoApplied= $discEgpOut > 0.0;
$discReason  = $promoApplied ? 'Signed Seller Promo Link' : '';

$inCurr    = strtoupper(clean_line($inStr($in['currency'] ?? null, 'EUR'), 8));
$depRaw    = max(0.0, $inFloat($in['deposit_paid_now'] ?? null, 0.0));
$depInEur  = $inCurr === 'EUR' ? $depRaw : round(($depRaw * ($fx[$inCurr] ?? $fx['EUR'])) / $fx['EUR'], 2);
$paidEur   = round(min($totalEur, $depInEur), 2);
$remEur    = round(max(0.0, $totalEur - $paidEur), 2);
$depEgp    = round($paidEur * $fx['EUR'], 2);
$restEgp   = round(max(0.0, $grossEgp - $depEgp), 2);
// Never mark an unverified public brochure deposit claim as PAID before accountant verification.
$payStatus = 'OPEN_REST';
$depVerSt  = $depEgp > 0.5 ? 'PENDING_ACCOUNTANT' : 'NONE';
$depPayMth = $depEgp > 0.5 ? clean_line($inStr($in['deposit_payment_method'] ?? null, 'SELLER_LINK_CLAIM'), 32) : '';
$depEvid   = $depEgp > 0.5 ? clean_line($inStr($in['deposit_evidence_ref'] ?? ''), 80) : '';

$pickupWindow = clean_line($inStr($in['pickup_time'] ?? null, '08:00'), 24);
$sellerDisplayName = $seller ? (string) $seller['display_name_en'] : 'Sea College Concierge';

$buildSlbDispatch = static function (string $activeVoNo, string $activePickup, bool $isDedup) use (
    $pdo, $lang, $guestName, $phone, $guestEmail, $hotel, $room, $nat,
    $tripName, $resolvedCode, $tripDate, $adults, $children, $infants,
    $totalEur, $grossEgp, $paidEur, $depEgp, $remEur, $restEgp, $payStatus,
    $sellerDisplayName, $sRep, $sSlug, $notes
): array {
    $slbBookingRecord = [
        'source_label'   => 'Seller Shareable Brochure (' . $sSlug . ')',
        'booking_ref'    => $activeVoNo,
        'voucher_no'     => $activeVoNo,
        'submitted_by'   => $sellerDisplayName . ' (' . $sRep . ')',
        'seller_name'    => $sellerDisplayName,
        'sales_rep'      => $sRep,
        'lang'           => $lang,
        'nationality'    => $nat,
        'guest_name'     => $guestName,
        'guest_phone'    => $phone,
        'guest_email'    => $guestEmail,
        'hotel_name'     => $hotel,
        'room_no'        => $room,
        'trip_name'      => $tripName,
        'trip_code'      => $resolvedCode,
        'trip_date'      => $tripDate,
        'pickup_time'    => $activePickup,
        'adults'         => $adults,
        'children'       => $children,
        'infants'        => $infants,
        'total_eur'      => $totalEur,
        'gross_egp'      => $grossEgp,
        'deposit_eur'    => $paidEur,
        'paid_egp'       => $depEgp,
        'remaining_eur'  => $remEur,
        'rest_egp'       => $restEgp,
        'payment_status' => $payStatus,
        'notes'          => $notes,
        'skip_erp_notif' => $isDedup,
    ];
    $clientCtas = sc_booking_client_ctas($slbBookingRecord, $lang);
    $sayedWa    = sc_eng_sayed_dispatch_confirmation($slbBookingRecord, $pdo);
    $laraDigits = preg_replace('/\D+/', '', defined('WHATSAPP_NUMBER') ? (string) WHATSAPP_NUMBER : '201033991525') ?: '201033991525';
    $laraWaText = "Hello Sea College! Confirmed booking {$activeVoNo}: {$tripName} on {$tripDate} ({$adults} Adl, {$children} Ch, {$infants} Inf — Total €{$totalEur}) — Ref: {$sSlug}\n\n"
        . '1) ' . $clientCtas['primary']['label'] . ': ' . $clientCtas['primary']['url']
        . (!empty($clientCtas['is_diver_trip']) && !empty($clientCtas['secondary']['url'])
            ? ("\n2) " . $clientCtas['secondary']['label'] . ': ' . $clientCtas['secondary']['url'])
            : '');
    $laraWaUrl  = 'https://wa.me/' . $laraDigits . '?text=' . rawurlencode($laraWaText);

    return [
        '_record' => $slbBookingRecord,
        'payload' => [
            'whatsapp_phone'       => $laraDigits,
            'lara_wa_number'       => $laraDigits,
            'lara_wa_display'      => defined('WHATSAPP_DISPLAY') ? WHATSAPP_DISPLAY : '+20 10 33991525',
            'lara_wa_url'          => $laraWaUrl,
            'eng_sayed_wa_number'  => $sayedWa['whatsapp_number'],
            'eng_sayed_wa_display' => $sayedWa['whatsapp_display'],
            'eng_sayed_wa_url'     => $sayedWa['wa_url'],
            'is_diver_trip'        => $clientCtas['is_diver_trip'],
            'booking_details_url'  => $clientCtas['primary']['url'],
            'checkin_url'          => $clientCtas['secondary']['url'] ?? null,
            'client_ctas'          => $clientCtas,
        ],
    ];
};

$waTopicBase       = "Booking {$voNo}: {$tripName} on {$tripDate} ({$adults} Adl)";
$laraWaUrlBase     = lara_whatsapp_link($waTopicBase, 'seller_link_booking');
$sayedBackupBase   = (function_exists('sc_is_dual_stage') && sc_is_dual_stage())
    ? sayed_whatsapp_link($waTopicBase, 'seller_link_booking_sayed')
    : '';
$resEmailDefault   = defined('LARA_RESERVATION_EMAIL') ? LARA_RESERVATION_EMAIL : 'info@seacollegediveclub.com';
$isDualStageFlag   = function_exists('sc_is_dual_stage') ? sc_is_dual_stage() : ((defined('LARA_STAGE_MODE') ? LARA_STAGE_MODE : 'lara_only') === 'dual');

// Anti-Duplication Guard: if guest double-submits the exact same trip on the same date, return existing voucher
$existingSlb = function_exists('sc_erp_find_existing_client_activity_reservation')
    ? sc_erp_find_existing_client_activity_reservation($pdo, [
        'trip_date'   => $tripDate,
        'guest_name'  => $guestName,
        'guest_phone' => $phone,
        'guest_email' => $guestEmail,
        'trip_name'   => $tripName,
        'trip_code'   => $resolvedCode,
        'is_online'   => $isOnlineDirect,
    ])
    : null;

if ($existingSlb && empty($in['allow_duplicate'])) {
    $exVo = (string) $existingSlb['voucher_no'];
    $exTopic = "Booking {$exVo}: {$tripName} on {$tripDate}";
    echo json_encode([
        'ok'                  => true,
        'deduplicated'        => true,
        'voucher_id'          => (int) $existingSlb['id'],
        'voucher_no'          => $exVo,
        'qr_token'            => (string) ($existingSlb['qr_token'] ?? $qrTok),
        'trip_name'           => $tripName,
        'trip_date'           => $tripDate,
        'adults'              => $adults,
        'children'            => $children,
        'infants'             => $infants,
        'guest_email'         => $guestEmail,
        'list_total_eur'      => $listTotalEur,
        'list_total_egp'      => $listGrossEgp,
        'promo_applied'       => $promoApplied,
        'discount_type'       => $discTypeOut,
        'discount_value'      => $discValOut,
        'discount_currency'   => $discCurrOut,
        'discount_eur'        => $discEurOut,
        'discount_egp'        => $discEgpOut,
        'total_eur'           => $totalEur,
        'net_total_egp'       => $grossEgp,
        'deposit_eur'         => $paidEur,
        'remaining_eur'       => $remEur,
        'commission_egp'      => (float) ($existingSlb['seller_commission_egp'] ?? 0.0),
        'pickup_time'         => (string) ($existingSlb['pickup_time'] ?: $pickupWindow),
        'seller_name'         => $sellerDisplayName,
        'seller_username'     => $sUser,
        'whatsapp_phone'      => WHATSAPP_NUMBER,
        'lara_wa_url'         => lara_whatsapp_link($exTopic, 'seller_link_booking'),
        'sayed_backup_wa_url' => $isDualStageFlag ? sayed_whatsapp_link($exTopic, 'seller_link_booking_sayed') : '',
        'reservation_email'   => (defined('LARA_RESERVATION_EMAIL') ? LARA_RESERVATION_EMAIL : 'info@seacollegediveclub.com'),
        'dual_stage'          => (function_exists('sc_is_dual_stage') ? sc_is_dual_stage() : (defined('LARA_STAGE_MODE') && LARA_STAGE_MODE === 'dual')),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

$commNote = 'Guest booked via shareable seller link (' . $lang . ')'
    . ($promoApplied ? (' | Promo ' . ($discTypeOut === 'PERCENT' ? "-{$discValOut}%" : "-{$discValOut} {$discCurrOut}")) : '');

if ($seller) {
    $commRes = sc_erp_record_seller_commission($pdo, [
        'seller_token'      => $sUser,
        'sale_mode'         => $saleMode,
        'tx_date'           => $tripDate,
        'voucher_no'        => $voNo,
        'guest_name'        => $guestName,
        'product_name'      => $tripName,
        'pax'               => $adults + $children + $infants,
        'gross_amount_egp'  => $grossEgp,
        'supplier_cost_egp' => $saleMode === 'OUT_SIDE' ? $supCostEgp : 0.0,
        'status'            => 'PENDING_EXECUTION',
        'source_channel'    => 'SELLER_SHARE_LINK',
        'branch_code'       => $sBranch,
        'notes'             => $commNote,
    ]);
} else {
    $commRes = [
        'seller_username'         => '',
        'rep_scope'               => 'WEBSITE',
        'branch_code'             => 'WEBSITE',
        'commission_type'         => 'NONE',
        'commission_rate'         => 0.0,
        'commissionable_base_egp' => 0.0,
        'commission_egp'          => 0.0,
        'commission_status'       => 'NONE',
    ];
}

$ins = $pdo->prepare(
    'INSERT INTO reservations_fact
     (voucher_no, qr_token, trip_date, period_week, period_month, period_quarter, period_year,
      branch_code, channel, hotel_name, pickup_zone, room_no, nationality, pickup_time,
      trip_name, unified_trip_code, product_category, adults, children, infants, total_pax,
      adult_unit_eur, child_unit_eur, infant_unit_eur,
      booked_adults, booked_children, booked_infants, booked_total_egp,
      list_total_egp, discount_type, discount_value, discount_currency, discount_egp, discount_reason,
      snork_pax, intro1_pax, intro2_pax, dives_pax, divers_names, guest_phone, guest_email,
      sales_rep, executor, ap_supplier_code, client_agency,
      rest_egp, rest_usd, rest_eur, rest_gbp, rest_egp_equiv,
      desk_paid_egp, deposit_egp_equiv, actual_paid_total_egp, supplier_cost_egp,
      estimated_revenue_egp, estimated_cogs_egp, estimated_profit_egp, vessel_code,
      boarding_status, payment_status, booking_state, workflow_stage, source_file,
      seller_type, seller_username, seller_commission_egp, commission_type, commission_status,
      online_hub_source, online_seller_account,
      deposit_verification_status, deposit_payment_method, deposit_evidence_ref)
     VALUES (?,?,?,?,?,?,?, ?,?,?,?,?,?,?, ?,?,?,?,?,?,?, ?,?,?, ?,?,?,?, ?,?,?,?,?,?, 0,0,0,0,?,?,?, ?,?,?,?, 0,0,?,0,?, ?,?,?,?, ?,?,?, ?,?,?,?,?, ?, ?,?,?,?,?, ?,?, ?,?,?)'
);
$ins->execute([
    $voNo, $qrTok, $tripDate, $wk, $mo, $qr, $yr,
    $sBranch, $seller ? 'SELLER_SHARE_LINK' : 'WEBSITE_ONLINE', $hotel !== '' ? $hotel : 'Sharm Hotel', '', $room, $nat !== '' ? $nat : strtoupper($lang), $pickupWindow,
    $tripName, $resolvedCode, 'SHARE_LINK_BOOKING',
    $adults, $children, $infants, $adults + $children + $infants,
    $fin['adult_unit_eur'], $fin['child_unit_eur'], $fin['infant_unit_eur'],
    $adults, $children, $infants, $grossEgp,
    $listGrossEgp, $discTypeOut, $discValOut, $discCurrOut, $discEgpOut, $discReason,
    $guestName . ' (' . $phone . ')', $phone, $guestEmail,
    $sRep, $fin['supplier_name'], $fin['supplier_code'] !== 'SEA_COLLEGE' ? $fin['supplier_code'] : '', 'DIRECT',
    $remEur, $restEgp,
    // Keep deposit_egp_equiv for accountant unverified queue (erp_v3_extensions.php:6136), while desk_paid_egp and actual_paid_total_egp stay 0.0 until receipt verification.
    0.0, $depEgp, 0.0, $supCostEgp,
    $grossEgp, $supCostEgp, round($grossEgp - $supCostEgp, 2),
    '', $seller ? 'BOOKED' : 'CONFIRMED', $payStatus, 'EXECUTED', $seller ? 'AWAITING_SELLER_CONFIRM' : 'CONFIRMED_OPS', $seller ? 'SELLER_SHARE_LINK' : 'LIVE_ONLINE_HUB',
    $sellerType, $dbSellerUsername,
    $commRes['commission_egp'], $commRes['commission_type'], $commRes['commission_status'],
    $onlineHub, $onlineAcc,
    $depVerSt, $depPayMth, $depEvid,
]);
$newVid = (int) $pdo->lastInsertId();

// Also log in website_leads_crm + omnichannel_crm_threads so Lara, Sales Team & AI Agents stay in sync
$slbEventId   = 'slb_' . strtolower($voNo);
$slbStage     = 'Confirmed';
$slbStatus    = 'VOUCHER_ISSUED';
$slbFinalPaid = 0.0;
$slbNow       = gmdate('c');
$slbChannel   = $seller ? 'SELLER_QR_LINK' : 'WEBSITE_DIRECT';
$slbOwner     = $seller ? $sUser : 'lara';
$slbAssign    = $seller ? $sUser : 'LARA';
$pdo->prepare(
    'INSERT OR REPLACE INTO website_leads_crm
     (event_id, received_at, lead_type, lang, guest_name, phone, email, interest_items,
      people, trip_date, hotel, room_no, cert_level, gear_sizes_json, estimated_eur, final_paid_eur,
      status, gclid, fbclid, utm_source, utm_campaign, assigned_to, linked_voucher_no,
      seller_username, sales_rep_code, online_hub_source, online_seller_account, pipeline_stage, channel, owner_agent, last_touch_at)
     VALUES (?,?,?,?,?,?,?, ?,?,?,?,?, "", "{}", ?, ?, ?, "", "", "seller_share_link", ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
)->execute([
    $slbEventId, $slbNow, 'SELLER_LINK_BOOKING', $lang,
    $guestName, $phone, $guestEmail, $tripName,
    $adults + $children + $infants, $tripDate, $hotel, $room,
    $totalEur, $slbFinalPaid, $slbStatus, $promoApplied ? 'promo_brochure' : 'brochure', $slbAssign, $voNo, $dbSellerUsername, $sRep,
    $onlineHub, $onlineAcc, $slbStage, $slbChannel, $slbOwner, $slbNow,
]);

try {
    if (function_exists('sc_crm_upsert_thread_and_message')) {
        $tRes = sc_crm_upsert_thread_and_message($pdo, [
            'created_at'        => $slbNow,
            'channel'           => $slbChannel,
            'guest_name'        => $guestName,
            'phone'             => $phone,
            'email'             => $guestEmail,
            'lang'              => $lang,
            'pipeline_stage'    => $slbStage,
            'lead_event_id'     => $slbEventId,
            'linked_voucher_no' => $voNo,
            'owner_agent'       => $slbOwner,
            'seller_username'   => $dbSellerUsername,
            'external_mid'      => 'slb_msg_' . strtolower($voNo),
            'direction'         => 'INBOUND',
            'sender_role'       => 'GUEST',
            'sender_name'       => $guestName,
            'intent'            => 'seller_link_booking',
            'body_text'         => "Brochure Booking ({$voNo}): {$tripName} · {$tripDate} · Total €{$totalEur}" . ($paidEur > 0 ? " (Claimed deposit €{$paidEur} — pending verification)" : ''),
        ]);
        $pdo->prepare('UPDATE website_leads_crm SET thread_id = ? WHERE event_id = ?')
            ->execute([$tRes['thread_id'], $slbEventId]);
        sc_crm_log_event($pdo, [
            'created_at'    => $slbNow,
            'lead_event_id' => $slbEventId,
            'thread_id'     => $tRes['thread_id'],
            'voucher_no'    => $voNo,
            'event_type'    => 'LEAD_INGESTED',
            'new_stage'     => $slbStage,
            'actor'         => $sUser,
            'actor_role'    => $seller ? 'sales_team' : 'lara',
            'amount_eur'    => (float) $totalEur,
            'details'       => ['channel' => $slbChannel, 'paid_eur' => 0.0, 'claimed_deposit_eur' => (float) $paidEur],
        ]);
    }
} catch (Throwable $crmSlbErr) {
    error_log('SLB CRM thread sync warning: ' . $crmSlbErr->getMessage());
}

$notifTitleEn = "🎉 New Brochure Booking ({$voNo})!";
$notifTitleAr = "🎉 حجز جديد عبر الكتالوج ({$voNo})!";
$notifBodyEn  = "{$guestName} ({$phone}" . ($guestEmail !== '' ? " · {$guestEmail}" : "") . ") booked {$tripName} for {$tripDate} ({$adults} Adl, {$children} Ch, {$infants} Inf — Total €{$totalEur}" . ($promoApplied ? " after Special Promo -€{$discEurOut}" : "") . ", Deposit €{$paidEur}, Rest €{$remEur}). Seller: {$sRep}.";
$notifBodyAr  = "حجز العميل {$guestName} ({$phone}" . ($guestEmail !== '' ? " · {$guestEmail}" : "") . ") رحلة {$tripName} ليوم {$tripDate} ({$adults} بالغ، {$children} طفل، {$infants} رضيع — الإجمالي €{$totalEur}" . ($promoApplied ? " بعد الخصم الخاص -€{$discEurOut}" : "") . "، العربون €{$paidEur}، المتبقي €{$remEur}). البائع: {$sRep}.";

if ($seller) {
    sc_erp_push_notification($pdo, $sUser, 'NEW_LINK_BOOKING', $voNo, $notifTitleEn, $notifTitleAr, $notifBodyEn, $notifBodyAr);
    sc_erp_push_notification($pdo, 'lara.care', 'NEW_LINK_BOOKING', $voNo, $notifTitleEn, $notifTitleAr, $notifBodyEn, $notifBodyAr);
} else {
    foreach (['lara.care', 'website.online', 'islam.samir', 'eng.sayed', 'ahmed.nasr', 'nadia.acc'] as $onlRcpt) {
        sc_erp_push_notification($pdo, $onlRcpt, 'NEW_LINK_BOOKING', $voNo, $notifTitleEn, $notifTitleAr, $notifBodyEn, $notifBodyAr);
    }
}

/* Notify Lara reservations email (+ Stage 1 CC Eng. Sayed when dual) */
$mailBody = implode("\n", [
    'voucher_no        : ' . $voNo,
    'seller            : ' . $sSlug . ' (' . $sUser . ' / ' . $sRep . ' / ' . $sBranch . ')',
    'seller_type       : ' . $sellerType,
    'trip_name         : ' . $tripName,
    'trip_date         : ' . $tripDate,
    'guest_name        : ' . $guestName,
    'phone             : ' . $phone,
    'email             : ' . $guestEmail,
    'hotel             : ' . ($hotel !== '' ? $hotel : 'Sharm Hotel') . ($room !== '' ? ' #' . $room : ''),
    'pax               : ' . $adults . ' Adl, ' . $children . ' Ch, ' . $infants . ' Inf',
    'total_eur         : ' . $totalEur,
    'deposit_eur       : ' . $paidEur,
    'remaining_eur     : ' . $remEur,
    'commission_egp    : ' . $commRes['commission_egp'],
]);
sc_send_reservation_notification("New Brochure Booking {$voNo} — {$guestName} [{$sRep}]", $mailBody, $guestEmail);

/* Sync to Google Sheets CRM Webhook */
if (defined('CRM_WEBHOOK_URL') && CRM_WEBHOOK_URL !== '') {
    post_json(CRM_WEBHOOK_URL, [
        'type'                => 'lead',
        'form_id'             => 'seller_link_booking',
        'received_at'         => $slbNow,
        'event_id'            => $slbEventId,
        'voucher_no'          => $voNo,
        'lang'                => $lang,
        'name'                => $guestName,
        'phone'               => $phone,
        'email'               => $guestEmail,
        'interest'            => $tripName,
        'people'              => $adults + $children + $infants,
        'date'                => $tripDate,
        'hotel'               => $hotel,
        'level'               => '',
        'estimated_total_eur' => $totalEur,
        'estimated_eur'       => $totalEur,
        'cart'                => [['id' => $resolvedCode, 'name' => $tripName, 'qty' => $adults + $children + $infants, 'unit_price' => $fin['adult_unit_eur']]],
        'utm_source'          => 'seller_share_link',
        'utm_medium'          => $isOnlineDirect ? 'online_brochure' : 'seller_brochure',
        'utm_campaign'        => $promoApplied ? 'promo_brochure' : 'brochure',
        'seller'              => $sSlug,
        'seller_username'     => $sUser,
        'sales_rep'           => $sRep,
        'seller_branch'       => $sBranch,
        'channel_source'      => $isOnlineDirect ? 'Website Brochure' : ('Seller QR (' . $sRep . ')'),
    ]);
}

$slbNewExtra = $buildSlbDispatch($voNo, $pickupWindow, false);
$slbCtas     = $slbNewExtra['payload']['client_ctas'];

$mailLines = [
    "Voucher Ref         : {$voNo}",
    "Seller              : {$sellerDisplayName} ({$sRep} / {$sSlug})",
    "Guest               : {$guestName} ({$phone}" . ($guestEmail !== '' ? " / {$guestEmail}" : '') . ')',
    "Trip                : {$tripName} ({$resolvedCode})",
    "Date / Pickup       : {$tripDate} (~{$pickupWindow})",
    "Guests              : {$adults} adult · {$children} child · {$infants} infant",
    "Hotel / Room        : {$hotel}" . ($room !== '' ? " (#{$room})" : ''),
    "Total / Deposit     : EUR {$totalEur} (Deposit EUR {$paidEur}, Remaining EUR {$remEur})",
    'Booking Details URL : ' . $slbNewExtra['payload']['booking_details_url'],
];
if (!empty($slbNewExtra['payload']['is_diver_trip']) && !empty($slbNewExtra['payload']['checkin_url'])) {
    $mailLines[] = 'Diver Check-In URL  : ' . $slbNewExtra['payload']['checkin_url'];
}
if (!empty($slbNewExtra['payload']['eng_sayed_wa_url'])) {
    $mailLines[] = 'Eng. Sayed WhatsApp : ' . $slbNewExtra['payload']['eng_sayed_wa_display'] . ' (' . $slbNewExtra['payload']['eng_sayed_wa_url'] . ')';
}
send_mail(
    LEAD_NOTIFY_EMAIL,
    "New Seller Brochure Booking ({$voNo}) — {$guestName} ({$tripName})",
    implode("\n", $mailLines),
    $guestEmail
);
if ($guestEmail !== '') {
    sc_send_client_booking_confirmation_email($slbNewExtra['_record'], $slbCtas);
}

echo json_encode([
    'ok'                  => true,
    'voucher_id'          => $newVid,
    'voucher_no'          => $voNo,
    'qr_token'            => $qrTok,
    'trip_name'           => $tripName,
    'trip_date'           => $tripDate,
    'adults'              => $adults,
    'children'            => $children,
    'infants'             => $infants,
    'guest_email'         => $guestEmail,
    'list_total_eur'      => $listTotalEur,
    'list_total_egp'      => $listGrossEgp,
    'promo_applied'       => $promoApplied,
    'discount_type'       => $discTypeOut,
    'discount_value'      => $discValOut,
    'discount_currency'   => $discCurrOut,
    'discount_eur'        => $discEurOut,
    'discount_egp'        => $discEgpOut,
    'total_eur'           => $totalEur,
    'net_total_egp'       => $grossEgp,
    'deposit_eur'         => $paidEur,
    'remaining_eur'       => $remEur,
    'commission_egp'      => $commRes['commission_egp'],
    'pickup_time'         => $pickupWindow,
    'seller_name'         => $sellerDisplayName,
    'seller_username'     => $sUser,
    'whatsapp_phone'      => WHATSAPP_NUMBER,
    'lara_wa_url'         => $slbNewExtra['payload']['lara_wa_url'] ?? '',
    'sayed_backup_wa_url' => $slbNewExtra['payload']['eng_sayed_wa_url'] ?? '',
    'reservation_email'   => defined('LARA_RESERVATION_EMAIL') ? LARA_RESERVATION_EMAIL : 'info@seacollegediveclub.com',
    'dual_stage'          => function_exists('sc_is_dual_stage') ? sc_is_dual_stage() : (defined('LARA_STAGE_MODE') && LARA_STAGE_MODE === 'dual'),
] + ($slbNewExtra['payload'] ?? []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

