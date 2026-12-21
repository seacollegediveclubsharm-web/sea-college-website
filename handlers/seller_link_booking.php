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

$inStr   = static fn(mixed $v, string $default = ''): string => (is_scalar($v) && !is_bool($v)) ? trim((string) $v) : $default;
$inInt   = static fn(mixed $v, int $default = 0): int => (is_scalar($v) && !is_bool($v) && is_numeric((string) $v)) ? (int) $v : $default;
$inFloat = static fn(mixed $v, float $default = 0.0): float => (is_scalar($v) && !is_bool($v) && is_numeric((string) $v)) ? (float) $v : $default;

$csrf = $inStr($in['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
if (!csrf_verify($csrf)) {
    http_response_code(419);
    echo json_encode(['ok' => false, 'error' => 'Session token expired — please refresh the page']);
    exit;
}

$pdo = sc_erp_pdo();
if (!$pdo) {
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => 'Booking service temporarily unavailable']);
    exit;
}

$sellerToken = clean_line($inStr($in['seller'] ?? ($in['seller_slug'] ?? ($_COOKIE['sc_seller'] ?? ''))), 64);
$seller      = sc_erp_resolve_seller($pdo, $sellerToken) ?: sc_erp_resolve_seller($pdo, 'fady.sales');

$lang       = clean_line($inStr($in['lang'] ?? null, 'en'), 8);
$guestName  = clean_line($inStr($in['guest_name'] ?? ($in['name'] ?? '')), 120);
$phone      = clean_line($inStr($in['phone'] ?? ($in['guest_phone'] ?? '')), 48);
$rawEmail   = strtolower(clean_line($inStr($in['guest_email'] ?? ($in['email'] ?? '')), 140));
$guestEmail = ($rawEmail !== '' && filter_var($rawEmail, FILTER_VALIDATE_EMAIL)) ? $rawEmail : '';
$hotel      = clean_line($inStr($in['hotel_name'] ?? ($in['hotel'] ?? '')), 120);
$room       = clean_line($inStr($in['room_no'] ?? ''), 32);
$nat        = clean_line($inStr($in['nationality'] ?? null, strtoupper($lang)), 40);
$tripCode   = clean_line($inStr($in['trip_code'] ?? ($in['product_code'] ?? null), 'exc-white-island-ras-mohammed-boat'), 64);
$rawTripDt  = $inStr($in['trip_date'] ?? '');
$tripDate   = preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawTripDt) ? $rawTripDt : gmdate('Y-m-d', time() + 86400);
$adults     = max(1, min(50, $inInt($in['adults'] ?? null, 2)));
$children   = max(0, min(30, $inInt($in['children'] ?? null, 0)));
$infants    = max(0, min(15, $inInt($in['infants'] ?? null, 0)));
$notes      = clean_line($inStr($in['notes'] ?? ''), 240);

if ($guestName === '' || $phone === '') {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Please enter your name and WhatsApp / phone number']);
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

$sUser   = $seller ? (string) $seller['username'] : 'fady.sales';
$sRep    = $seller ? (string) $seller['rep_scope'] : 'FADY';
$sSlug   = $seller ? (string) ($seller['referral_code'] ?: preg_replace('/\.sales$/i', '', $sUser)) : 'fady';
$sBranch = $seller ? (string) ($seller['branch_scope'] ?: 'CYRENE') : 'CYRENE';

// Verify optional HMAC-signed promo token (?promo=...) — any tampering rejects cleanly back to 0 discount
$promoToken   = $inStr($in['promo_token'] ?? null, sc_get_str('promo'));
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
$payStatus = $restEgp <= 0.01 ? 'PAID' : 'OPEN_REST';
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

// Anti-Duplication Guard: if guest double-submits the exact same trip on the same date, return existing voucher
$existingSlb = function_exists('sc_erp_find_existing_client_activity_reservation')
    ? sc_erp_find_existing_client_activity_reservation($pdo, [
        'trip_date'   => $tripDate,
        'guest_name'  => $guestName,
        'guest_phone' => $phone,
        'guest_email' => $guestEmail,
        'trip_name'   => $tripName,
        'trip_code'   => $resolvedCode,
        'is_online'   => false,
    ])
    : null;

if ($existingSlb && empty($in['allow_duplicate'])) {
    $dedupPickup = (string) ($existingSlb['pickup_time'] ?: $pickupWindow);
    $dedupExtra  = $buildSlbDispatch((string) $existingSlb['voucher_no'], $dedupPickup, true);
    echo json_encode([
        'ok'                => true,
        'deduplicated'      => true,
        'voucher_id'        => (int) $existingSlb['id'],
        'voucher_no'        => (string) $existingSlb['voucher_no'],
        'qr_token'          => (string) ($existingSlb['qr_token'] ?? $qrTok),
        'trip_name'         => $tripName,
        'trip_date'         => $tripDate,
        'adults'            => $adults,
        'children'          => $children,
        'infants'           => $infants,
        'guest_email'       => $guestEmail,
        'list_total_eur'    => $listTotalEur,
        'list_total_egp'    => $listGrossEgp,
        'promo_applied'     => $promoApplied,
        'discount_type'     => $discTypeOut,
        'discount_value'    => $discValOut,
        'discount_currency' => $discCurrOut,
        'discount_eur'      => $discEurOut,
        'discount_egp'      => $discEgpOut,
        'total_eur'         => $totalEur,
        'net_total_egp'     => $grossEgp,
        'deposit_eur'       => $paidEur,
        'remaining_eur'     => $remEur,
        'commission_egp'    => (float) ($existingSlb['seller_commission_egp'] ?? 0.0),
        'pickup_time'       => $dedupPickup,
        'seller_name'       => $sellerDisplayName,
    ] + $dedupExtra['payload'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

$commNote = 'Guest booked via shareable seller link (' . $lang . ')'
    . ($promoApplied ? (' | Promo ' . ($discTypeOut === 'PERCENT' ? "-{$discValOut}%" : "-{$discValOut} {$discCurrOut}")) : '');

$commRes = sc_erp_record_seller_commission($pdo, [
    'seller_token'     => $sUser,
    'sale_mode'        => $saleMode,
    'tx_date'          => $tripDate,
    'voucher_no'       => $voNo,
    'guest_name'       => $guestName,
    'product_name'     => $tripName,
    'pax'              => $adults + $children + $infants,
    'gross_amount_egp' => $grossEgp,
    'supplier_cost_egp'=> $saleMode === 'OUT_SIDE' ? $supCostEgp : 0.0,
    'status'           => 'PENDING_EXECUTION',
    'source_channel'   => 'SELLER_SHARE_LINK',
    'branch_code'      => $sBranch,
    'notes'            => $commNote,
]);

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
      deposit_verification_status, deposit_payment_method, deposit_evidence_ref)
     VALUES (?,?,?,?,?,?,?, ?,?,?,?,?,?,?, ?,?,?,?,?,?,?, ?,?,?, ?,?,?,?, ?,?,?,?,?,?, 0,0,0,0,?,?,?, ?,?,?,?, 0,0,?,0,?, ?,?,?,?, ?,?,?, ?,?,?,?,?, ?, ?,?,?,?,?, ?,?,?)'
);
$ins->execute([
    $voNo, $qrTok, $tripDate, $wk, $mo, $qr, $yr,
    $sBranch, 'SELLER_SHARE_LINK', $hotel !== '' ? $hotel : 'Sharm Hotel', '', $room, $nat !== '' ? $nat : strtoupper($lang), $pickupWindow,
    $tripName, $resolvedCode, 'SHARE_LINK_BOOKING',
    $adults, $children, $infants, $adults + $children + $infants,
    $fin['adult_unit_eur'], $fin['child_unit_eur'], $fin['infant_unit_eur'],
    $adults, $children, $infants, $grossEgp,
    $listGrossEgp, $discTypeOut, $discValOut, $discCurrOut, $discEgpOut, $discReason,
    $guestName . ' (' . $phone . ')', $phone, $guestEmail,
    $sRep, $fin['supplier_name'], $fin['supplier_code'] !== 'SEA_COLLEGE' ? $fin['supplier_code'] : '', 'DIRECT',
    $remEur, $restEgp,
    $depEgp, $depEgp, $depEgp, $supCostEgp,
    $grossEgp, $supCostEgp, round($grossEgp - $supCostEgp, 2),
    '', 'BOOKED', $payStatus, 'EXECUTED', 'AWAITING_SELLER_CONFIRM', 'SELLER_SHARE_LINK',
    'HOTEL_SELLER', $sUser,
    $commRes['commission_egp'], $commRes['commission_type'], $commRes['commission_status'],
    $depVerSt, $depPayMth, $depEvid,
]);
$newVid = (int) $pdo->lastInsertId();

// Also log in website_leads_crm + omnichannel_crm_threads so Lara, Sales Team & AI Agents stay in sync
$slbEventId = 'slb_' . strtolower($voNo);
$slbStage   = $payStatus === 'PAID' ? 'Paid' : 'Confirmed';
$slbStatus  = $payStatus === 'PAID' ? 'PAID_COMPLETED' : 'VOUCHER_ISSUED';
$slbNow     = gmdate('c');
$pdo->prepare(
    'INSERT OR REPLACE INTO website_leads_crm
     (event_id, received_at, lead_type, lang, guest_name, phone, email, interest_items,
      people, trip_date, hotel, room_no, cert_level, gear_sizes_json, estimated_eur, final_paid_eur,
      status, gclid, fbclid, utm_source, utm_campaign, assigned_to, linked_voucher_no,
      seller_username, sales_rep_code, pipeline_stage, channel, owner_agent, last_touch_at)
     VALUES (?,?,?,?,?,?,?, ?,?,?,?,?, "", "{}", ?, ?, ?, "", "", "seller_share_link", ?, ?, ?, ?, ?, ?, "SELLER_QR_LINK", ?, ?)'
)->execute([
    $slbEventId, $slbNow, 'SELLER_LINK_BOOKING', $lang,
    $guestName, $phone, $guestEmail, $tripName,
    $adults + $children + $infants, $tripDate, $hotel, $room,
    $totalEur, $paidEur, $slbStatus, $promoApplied ? 'promo_brochure' : 'brochure', $sRep, $voNo, $sUser, $sRep,
    $slbStage, $sUser, $slbNow,
]);

try {
    if (function_exists('sc_crm_upsert_thread_and_message')) {
        $tRes = sc_crm_upsert_thread_and_message($pdo, [
            'created_at'        => $slbNow,
            'channel'           => 'SELLER_QR_LINK',
            'guest_name'        => $guestName,
            'phone'             => $phone,
            'email'             => $guestEmail,
            'lang'              => $lang,
            'pipeline_stage'    => $slbStage,
            'lead_event_id'     => $slbEventId,
            'linked_voucher_no' => $voNo,
            'owner_agent'       => $sUser,
            'seller_username'   => $sUser,
            'external_mid'      => 'slb_msg_' . strtolower($voNo),
            'direction'         => 'INBOUND',
            'sender_role'       => 'GUEST',
            'sender_name'       => $guestName,
            'intent'            => 'seller_link_booking',
            'body_text'         => "Seller Brochure Booking ({$voNo}): {$tripName} · {$tripDate} · Total €{$totalEur} (Paid €{$paidEur})",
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
            'actor_role'    => 'sales_team',
            'amount_eur'    => (float) $totalEur,
            'details'       => ['channel' => 'SELLER_QR_LINK', 'paid_eur' => (float) $paidEur],
        ]);
    }
} catch (Throwable $crmSlbErr) {
    error_log('SLB CRM thread sync warning: ' . $crmSlbErr->getMessage());
}

sc_erp_push_notification(
    $pdo,
    $sUser,
    'NEW_LINK_BOOKING',
    $voNo,
    "🎉 New Booking Confirmed by Guest ({$voNo})!",
    "🎉 حجز جديد من العميل عبر رابطك الشخصي ({$voNo})!",
    "{$guestName} ({$phone}" . ($guestEmail !== '' ? " · {$guestEmail}" : "") . ") booked {$tripName} for {$tripDate} ({$adults} Adl, {$children} Ch, {$infants} Inf — Total €{$totalEur}" . ($promoApplied ? " after Special Promo -€{$discEurOut}" : "") . ", Deposit €{$paidEur}, Rest €{$remEur}). Tap to confirm to Reservations & activate their VIP Club Account!",
    "حجز العميل {$guestName} ({$phone}" . ($guestEmail !== '' ? " · {$guestEmail}" : "") . ") رحلة {$tripName} ليوم {$tripDate} ({$adults} بالغ، {$children} طفل، {$infants} رضيع — الإجمالي €{$totalEur}" . ($promoApplied ? " بعد الخصم الخاص -€{$discEurOut}" : "") . "، العربون €{$paidEur}، المتبقي €{$remEur}). اضغط للتأكيد وتفعيل حساب العميل!"
);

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
$mailLines[] = 'Eng. Sayed WhatsApp : ' . $slbNewExtra['payload']['eng_sayed_wa_display'] . ' (' . $slbNewExtra['payload']['eng_sayed_wa_url'] . ')';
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
    'ok'                => true,
    'voucher_id'        => $newVid,
    'voucher_no'        => $voNo,
    'qr_token'          => $qrTok,
    'trip_name'         => $tripName,
    'trip_date'         => $tripDate,
    'adults'            => $adults,
    'children'          => $children,
    'infants'           => $infants,
    'guest_email'       => $guestEmail,
    'list_total_eur'    => $listTotalEur,
    'list_total_egp'    => $listGrossEgp,
    'promo_applied'     => $promoApplied,
    'discount_type'     => $discTypeOut,
    'discount_value'    => $discValOut,
    'discount_currency' => $discCurrOut,
    'discount_eur'      => $discEurOut,
    'discount_egp'      => $discEgpOut,
    'total_eur'         => $totalEur,
    'net_total_egp'     => $grossEgp,
    'deposit_eur'       => $paidEur,
    'remaining_eur'     => $remEur,
    'commission_egp'    => $commRes['commission_egp'],
    'pickup_time'       => $pickupWindow,
    'seller_name'       => $sellerDisplayName,
] + $slbNewExtra['payload'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

