<?php
/**
 * POST /handlers/diver_checkin.php
 * 2027 Express Booking & Instant Confirmation Processor (standalone /check-in & post-booking /thank-you.php).
 * - Accepts Camera / File attachments for Passport & Diving License (`passport_file`, `license_file`)
 *   into protected 128-bit tokenized storage (`LEADS_STORAGE_DIR/checkin_docs/<32hex>` -> `/v/<32hex>`).
 * - Resolves Sharm hotel pickup window from `data/hotel_zones.php`.
 * - Stores full intake to `storage/diver_checkins.csv` + Unified ERP SQLite + CRM Webhook + Team Email.
 * - Generates instant structured WhatsApp confirmation URL for Eng. Sayed (`ENG_SAYED_WHATSAPP_NUMBER` +20 11 1456 7886)
 *   and optionally pushes via Meta WhatsApp Cloud API when `META_ACCESS_TOKEN` is configured.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/lead_lib.php';

require_post_and_csrf('checkin');

/**
 * Read-only validation of an uploaded Passport or Diving License image/PDF.
 * Performs ZERO directory creation and ZERO disk writes.
 *
 * @param array<string,mixed>|null $file
 * @param array<string,string>     $errors
 * @return array{tmp_name: string, size: int, mime: string, ext: string}|null
 */
function sc_validate_checkin_document(?array $file, string $kind, array &$errors): ?array
{
    if (!is_array($file) || !isset($file['error']) || (int) $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    $errCode = (int) $file['error'];
    if ($errCode !== UPLOAD_ERR_OK) {
        $errors[$kind . '_file'] = t('form_error_validation');
        return null;
    }
    $tmpName = (string) ($file['tmp_name'] ?? '');
    $size    = (int) ($file['size'] ?? 0);
    if ($tmpName === '' || !(is_uploaded_file($tmpName) || is_file($tmpName)) || $size <= 0 || $size > 8 * 1024 * 1024) {
        $errors[$kind . '_file'] = t('form_error_validation');
        return null;
    }
    $realSize = @filesize($tmpName);
    if ($realSize === false || $realSize <= 0 || $realSize > 8 * 1024 * 1024) {
        $errors[$kind . '_file'] = t('form_error_validation');
        return null;
    }

    $mime = '';
    if (function_exists('finfo_open')) {
        $fi = finfo_open(FILEINFO_MIME_TYPE);
        if ($fi !== false) {
            $detected = finfo_file($fi, $tmpName);
            if (is_string($detected)) {
                $mime = strtolower(trim($detected));
            }
            finfo_close($fi);
        }
    }
    if ($mime === '' && function_exists('mime_content_type')) {
        $detected = @mime_content_type($tmpName);
        if (is_string($detected)) {
            $mime = strtolower(trim($detected));
        }
    }

    $allowed = [
        'image/jpeg'      => 'jpg',
        'image/jpg'       => 'jpg',
        'image/png'       => 'png',
        'image/webp'      => 'webp',
        'application/pdf' => 'pdf',
    ];
    if (!isset($allowed[$mime])) {
        $errors[$kind . '_file'] = t('form_error_validation');
        return null;
    }
    $ext = $allowed[$mime];
    $canonicalMime = ($mime === 'image/jpg') ? 'image/jpeg' : $mime;

    return [
        'tmp_name' => $tmpName,
        'size'     => (int) $realSize,
        'mime'     => $canonicalMime,
        'ext'      => $ext,
    ];
}

/**
 * Validate & store an uploaded Passport or Diving License image/PDF in tokenized vault.
 *
 * @param array<string,mixed>|null                                              $file
 * @param array<string,string>                                                  $errors
 * @param array{tmp_name: string, size: int, mime: string, ext: string}|null    $validated
 * @param list<string>|null                                                     $storedPaths
 */
function sc_store_checkin_document(?array $file, string $kind, string $checkinId, string $guestName, array &$errors, ?array $validated = null, ?array &$storedPaths = null): string
{
    $doc = $validated ?? sc_validate_checkin_document($file, $kind, $errors);
    if ($doc === null) {
        return '';
    }
    $tmpName       = $doc['tmp_name'];
    $size          = $doc['size'];
    $canonicalMime = $doc['mime'];
    $ext           = $doc['ext'];

    $docsDir = LEADS_STORAGE_DIR . '/checkin_docs';
    if (!is_dir($docsDir)) {
        @mkdir($docsDir, 0750, true);
        @file_put_contents($docsDir . '/.htaccess', "Require all denied\n");
    }

    $token   = bin2hex(random_bytes(16)); // 32 hex chars (128-bit unguessable token)
    $binPath = $docsDir . '/' . $token . '.' . $ext;
    $moved   = is_uploaded_file($tmpName) ? @move_uploaded_file($tmpName, $binPath) : @copy($tmpName, $binPath);
    if (!$moved) {
        $errors[$kind . '_file'] = t('form_error_generic');
        return '';
    }
    @chmod($binPath, 0640);

    $meta = [
        'token'      => $token,
        'kind'       => $kind,
        'mime'       => $canonicalMime,
        'ext'        => $ext,
        'size'       => $size,
        'checkin_id' => $checkinId,
        'guest_name' => $guestName,
        'created_at' => gmdate('c'),
        'expires_at' => time() + (90 * 86400),
    ];
    $metaPath = $docsDir . '/' . $token . '.meta.json';
    if (@file_put_contents($metaPath, json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)) === false) {
        @unlink($binPath);
        $errors[$kind . '_file'] = t('form_error_generic');
        return '';
    }
    if ($storedPaths !== null) {
        $storedPaths[] = $binPath;
        $storedPaths[] = $metaPath;
    }

    return rtrim(SITE_URL, '/') . '/v/' . $token;
}

/**
 * Auto-resolve Sharm El Sheikh hotel zone & free morning pickup window from `data/hotel_zones.php`.
 */
function sc_resolve_hotel_pickup_window(string $hotelName): string
{
    $needle = mb_strtolower(trim($hotelName), 'UTF-8');
    if ($needle === '') {
        return '';
    }
    $hz = require ROOT_DIR . '/data/hotel_zones.php';
    $zones = $hz['zones'] ?? [];
    foreach (($hz['hotels'] ?? []) as $h) {
        $hName = mb_strtolower((string) ($h['name'] ?? ''), 'UTF-8');
        $hKw   = mb_strtolower((string) ($h['kw'] ?? ''), 'UTF-8');
        if ($hName !== '' && (str_contains($hName, $needle) || str_contains($needle, $hName) || ($hKw !== '' && str_contains($hKw, $needle)))) {
            $zk = (string) ($h['zone'] ?? '');
            $zInfo = $zones[$zk] ?? null;
            if (is_array($zInfo)) {
                $zLabel = is_array($zInfo['label'] ?? null) ? (string) ($zInfo['label']['en'] ?? $zk) : $zk;
                return (string) ($zInfo['pickup'] ?? '') . ' (' . $zLabel . ')';
            }
        }
    }
    return '';
}

/**
 * Optional non-blocking Meta WhatsApp Cloud API push to Lara (`WHATSAPP_NUMBER`) and Stage 1 Eng. Sayed (`SAYED_WHATSAPP_NUMBER`).
 */
function sc_push_whatsapp_cloud_to_sayed(string $summaryText, string $passportUrl, string $licenseUrl): bool
{
    $sayedDigits = sc_eng_sayed_wa_digits();
    if (META_ACCESS_TOKEN === '' || META_WABA_PHONE_ID === '' || $sayedDigits === '') {
        return false;
    }
    $endpoint = 'https://graph.facebook.com/' . META_GRAPH_VERSION . '/' . rawurlencode(META_WABA_PHONE_ID) . '/messages';
    $sendGraph = static function (array $payload) use ($endpoint): bool {
        if (!function_exists('curl_init')) {
            return false;
        }
        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . META_ACCESS_TOKEN,
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 3,
        ]);
        $res  = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ($res !== false && $code >= 200 && $code < 300);
    };

    $recipients = [preg_replace('/\D+/', '', WHATSAPP_NUMBER)];
    if (function_exists('sc_is_dual_stage') && sc_is_dual_stage() && defined('SAYED_WHATSAPP_NUMBER')) {
        $recipients[] = preg_replace('/\D+/', '', SAYED_WHATSAPP_NUMBER);
    }
    $recipients = array_values(array_unique(array_filter($recipients)));

    $anyOk = false;
    foreach ($recipients as $rcpt) {
        $ok = $sendGraph([
            'messaging_product' => 'whatsapp',
            'to'                => $rcpt,
            'type'              => 'text',
            'text'              => ['preview_url' => true, 'body' => $summaryText],
        ]);
        if ($ok) {
            $anyOk = true;
            if (SITE_ENV === 'production') {
                foreach (['Passport' => $passportUrl, 'Scuba Diving certificate' => $licenseUrl] as $caption => $docUrl) {
                    if ($docUrl !== '' && str_starts_with($docUrl, 'https://')) {
                        $sendGraph([
                            'messaging_product' => 'whatsapp',
                            'to'                => $rcpt,
                            'type'              => 'document',
                            'document'          => ['link' => $docUrl, 'caption' => $caption],
                        ]);
                    }
                }
            }
        }
    }
    return $anyOk;
}

$leadEventId    = clean_line($_POST['lead_event_id'] ?? '', 40);
$name           = clean_line($_POST['name'] ?? '', 100);
$phone          = clean_line($_POST['phone'] ?? '', 30);
$bookingSummary = clean_line($_POST['booking_summary'] ?? '', 200);
$arrivalDate    = clean_line($_POST['arrival_date'] ?? '', 12);
$hotel          = clean_line($_POST['hotel'] ?? '', 120);
$roomNo         = clean_line($_POST['room_number'] ?? '', 24);
$roomPending    = !empty($_POST['room_pending']);
$pickupWindow   = clean_line($_POST['pickup_window'] ?? '', 80);
$diversCount    = max(1, min(12, (int) ($_POST['divers_count'] ?? 1)));
$isBeginner     = !empty($_POST['is_beginner']);
$agency         = $isBeginner ? 'None / Beginner' : clean_line($_POST['cert_agency'] ?? '', 30);
$certNo         = $isBeginner ? '' : clean_line($_POST['cert_number'] ?? '', 50);
$loggedDives    = $isBeginner
    ? '0'
    : (isset($_POST['logged_dives']) && $_POST['logged_dives'] !== '' ? (string) max(0, min(9999, (int) $_POST['logged_dives'])) : '');
$lastDiveDate   = $isBeginner ? '' : clean_line($_POST['last_dive_date'] ?? '', 12);
$ownGear        = !empty($_POST['own_gear']);
$heightCm       = isset($_POST['height_cm']) && $_POST['height_cm'] !== '' ? (string) max(90, min(230, (int) $_POST['height_cm'])) : '';
$weightKg       = isset($_POST['weight_kg']) && $_POST['weight_kg'] !== '' ? (string) max(20, min(200, (int) $_POST['weight_kg'])) : '';
$wetsuitBase    = $ownGear ? 'Own' : clean_line($_POST['wetsuit_size'] ?? '', 16);
$wetsuitStyle   = $ownGear ? '' : clean_line($_POST['wetsuit_style'] ?? '', 16);
$wetsuitMm      = $ownGear ? '' : clean_line($_POST['wetsuit_thickness'] ?? '', 10);
$suitExtras     = array_values(array_filter([$wetsuitStyle, $wetsuitMm], static fn($v): bool => $v !== ''));
$wetsuit        = $ownGear
    ? 'Own'
    : trim($wetsuitBase . ($suitExtras ? ($wetsuitBase !== '' ? ' (' . implode(', ', $suitExtras) . ')' : implode(', ', $suitExtras)) : ''));

$finBase        = $ownGear ? 'Own' : clean_line($_POST['fin_size'] ?? '', 16);
$finType        = $ownGear ? '' : clean_line($_POST['fin_type'] ?? '', 20);
$finSize        = $ownGear
    ? 'Own'
    : trim($finBase . ($finType !== '' ? ($finBase !== '' ? ' (' . $finType . ')' : $finType) : ''));

$bcdSize        = $ownGear ? 'Own' : clean_line($_POST['bcd_size'] ?? '', 16);
$diveComputer   = clean_line($_POST['dive_computer'] ?? '', 24);
$tankSize       = clean_line($_POST['tank_size'] ?? '', 40);
$rawGearNotes   = clean($_POST['gear_notes'] ?? '', 900);
$extraNoteParts = [];
if ($diveComputer !== '') {
    $extraNoteParts[] = 'Diving Computer: ' . $diveComputer;
}
if ($tankSize !== '') {
    $extraNoteParts[] = 'Tanks: ' . $tankSize;
}
if ($rawGearNotes !== '') {
    $extraNoteParts[] = $rawGearNotes;
}
$gearNotes      = implode(' | ', $extraNoteParts);
$nitroxReq      = !empty($_POST['nitrox_request']) ? 'yes' : 'no';
$passportLater  = !empty($_POST['passport_later']);
$waiverAck      = !empty($_POST['medical_waiver']);

if ($roomNo === '' && $roomPending) {
    $roomNo = 'Checking in tonight';
}
if ($pickupWindow === '' && $hotel !== '') {
    $pickupWindow = sc_resolve_hotel_pickup_window($hotel);
}

$medFlags = [];
for ($i = 1; $i <= 3; $i++) {
    if ((($_POST["med_q{$i}"] ?? 'no') === 'yes')) {
        $medFlags[] = "Q{$i}:YES";
    }
}
$medSummary = $medFlags ? implode(', ', $medFlags) : 'all_no';

$errors = [];
if (mb_strlen($name) < 2) {
    $errors['name'] = t('form_required');
}
if ($leadEventId === '' && !preg_match('/^\+?[0-9 ()\-]{6,24}$/', $phone)) {
    $errors['phone'] = t('form_required');
} elseif ($phone !== '' && !preg_match('/^\+?[0-9 ()\-]{6,24}$/', $phone)) {
    $errors['phone'] = t('form_error_validation');
}
if (!$waiverAck) {
    $errors['medical_waiver'] = t('form_required');
}

$checkinId    = 'ci_' . bin2hex(random_bytes(6));
$passportMeta = null;
$licenseMeta  = null;
if (!$errors) {
    $passportMeta = sc_validate_checkin_document($_FILES['passport_file'] ?? null, 'passport', $errors);
    if (!$isBeginner) {
        $licenseMeta = sc_validate_checkin_document($_FILES['license_file'] ?? null, 'license', $errors);
    }
}

$fallbackUrl = $leadEventId !== '' ? page_link('/thank-you') : page_link('/check-in');
if ($errors) {
    respond(false, ['message' => t('form_error_validation'), 'errors' => $errors], $fallbackUrl);
}

if (sc_ip_rate_limit_exceeded(RATE_LIMIT_SECONDS, 25, 'checkin', true)) {
    respond(false, ['message' => t('form_error_rate'), 'status' => 429], $fallbackUrl);
}
$_SESSION['last_submit_checkin'] = time();

$passportUrl = '';
$licenseUrl  = '';
$storedFiles = [];
if ($passportMeta !== null) {
    $passportUrl = sc_store_checkin_document($_FILES['passport_file'] ?? null, 'passport', $checkinId, $name, $errors, $passportMeta, $storedFiles);
}
if (!$errors && !$isBeginner && $licenseMeta !== null) {
    $licenseUrl = sc_store_checkin_document($_FILES['license_file'] ?? null, 'license', $checkinId, $name, $errors, $licenseMeta, $storedFiles);
}
if ($errors) {
    foreach ($storedFiles as $storedPath) {
        @unlink($storedPath);
    }
    respond(false, ['message' => t('form_error_generic'), 'errors' => $errors], $fallbackUrl);
}
unset($_SESSION['checkin_prefill']);

$attr = collect_attribution_from_post();

/* ---- Build Structured WhatsApp Confirmation Message for Eng. Sayed (+201114567886) ---- */
$passportLine = $passportUrl !== ''
    ? $passportUrl
    : ($passportLater ? 'Sending on WhatsApp tonight' : 'Pending photo');

if ($isBeginner || $agency === 'None / Beginner') {
    $licenseLine  = 'First-Time Diver (Introductory Dive)';
    $lastDiveLine = 'First-Time Diver (N/A)';
    $divesLine    = '0 (First-Time Diver)';
} else {
    $certLabel = trim($agency . ($certNo !== '' ? ' #' . $certNo : ''));
    $licenseLine = ($certLabel !== '' ? $certLabel : 'Certified Diver') . ($licenseUrl !== '' ? ' — ' . $licenseUrl : '');
    $lastDiveLine = $lastDiveDate !== '' ? $lastDiveDate : '—';
    $divesLine    = $loggedDives !== '' ? $loggedDives : '—';
}

if ($ownGear) {
    $gParts = ['Own Full Scuba Equipment (Tank & weights only)'];
} else {
    $gParts = [];
    if ($wetsuit !== '') {
        $gParts[] = 'Wetsuit ' . $wetsuit;
    }
    if ($bcdSize !== '') {
        $gParts[] = 'BCD ' . $bcdSize;
    }
    if ($finSize !== '') {
        $gParts[] = 'Fins ' . ($finBase !== '' ? 'EU ' . $finSize : $finSize);
    }
    if ($heightCm !== '' || $weightKg !== '') {
        $gParts[] = trim(($heightCm !== '' ? $heightCm . 'cm' : '') . ($heightCm !== '' && $weightKg !== '' ? '/' : '') . ($weightKg !== '' ? $weightKg . 'kg' : ''));
    }
}
if ($diveComputer !== '') {
    $gParts[] = 'Diving Computer: ' . $diveComputer;
}
if ($tankSize !== '') {
    $gParts[] = 'Tanks: ' . $tankSize;
}
$gearLine = $gParts ? implode(' · ', $gParts) : 'Standard rental (size at center)';
if ($nitroxReq === 'yes') {
    $gearLine .= ' + Nitrox 32%';
}

/* ---- Price guard: never forward a stale/guest-editable "(€N)" for dive packages + gear.
 *  Full Equipment Set is €25 PER DAY PER DIVER (2 dives/day) → recompute from the catalog. ---- */
if ($bookingSummary !== '' && !$ownGear && preg_match('/\b(\d{1,2})\s*Dives?\b/i', $bookingSummary, $pgM) && stripos($bookingSummary, 'Equipment') !== false) {
    $pgIdx  = catalog_index();
    $pgDive = $pgIdx['dive-' . (int) $pgM[1]]['price'] ?? null;
    $pgEq   = $pgIdx['eq-full']['price'] ?? 25;
    if ($pgDive !== null) {
        $pgDays  = max(1, (int) ceil(((int) $pgM[1]) / 2));
        $pgPer   = $pgDive + $pgEq * $pgDays;
        $pgBase  = trim((string) preg_replace('/\s*\(\s*€\s*[\d.,]+[^)]*\)\s*$/u', '', $bookingSummary));
        $bookingSummary = $pgBase . ' (€' . $pgPer . ' pp × ' . $diversCount . ' PAX = €' . ($pgPer * $diversCount)
            . ' · gear ' . $pgDays . ' days × €' . $pgEq . ' pp; boat/park fees extra)';
    }
}

$waLines = [
    '🤿 *CONFIRMED BOOKING — SEA COLLEGE*',
    '━━━━━━━━━━━━━━━━━━━━',
    '👤 *Guest:* ' . $name,
];
if ($phone !== '') {
    $waLines[] = '📱 *WhatsApp:* ' . $phone;
}
if ($bookingSummary !== '') {
    $waLines[] = '🚤 *Booking:* ' . $bookingSummary;
}
if ($arrivalDate !== '') {
    $waLines[] = '📅 *Date:* ' . $arrivalDate . ' (' . $diversCount . ' PAX)';
} else {
    $waLines[] = '👥 *Divers:* ' . $diversCount . ' PAX';
}
$waLines[] = '';
$waLines[] = '🛂 *1. Passport:* ' . $passportLine;
$waLines[] = '🪪 *2. Scuba Diving certificate:* ' . $licenseLine;
$waLines[] = '📆 *3. Last Dive Date:* ' . $lastDiveLine;
$waLines[] = '🎽 *4. Equipment Size:* ' . $gearLine;
$waLines[] = '📊 *5. Logged Dives:* ' . $divesLine;
$waLines[] = '🏨 *6. Hotel:* ' . ($hotel !== '' ? $hotel : '—') . ($pickupWindow !== '' ? ' [Pickup ' . $pickupWindow . ']' : '');
$waLines[] = '🚪 *7. Room Number:* ' . ($roomNo !== '' ? $roomNo : '—');

if ($medSummary !== 'all_no') {
    $waLines[] = '🩺 *Medical Alert:* ' . $medSummary;
}
if ($rawGearNotes !== '') {
    $waLines[] = '📝 *Notes:* ' . $rawGearNotes;
}
$sellerCode = (string) ($attr['seller'] ?? '');
$waLines[] = '';
$waLines[] = '[ref: checkin_confirm / ' . $checkinId . ' / ' . LANG . ($sellerCode !== '' ? ' | seller: ' . $sellerCode : '') . ']';

$waSummaryText     = implode("\n", $waLines);
$laraWaDigits      = preg_replace('/\D+/', '', WHATSAPP_NUMBER) ?: '201033991525';
$sayedWaDigits     = defined('SAYED_WHATSAPP_NUMBER') ? SAYED_WHATSAPP_NUMBER : '201114567886';
$laraWaUrl         = 'https://wa.me/' . $laraWaDigits . '?text=' . rawurlencode($waSummaryText);
$sayedBackupWaUrl  = (function_exists('sc_is_dual_stage') && sc_is_dual_stage())
    ? ('https://wa.me/' . $sayedWaDigits . '?text=' . rawurlencode($waSummaryText))
    : '';
$engSayedWaUrl     = $laraWaUrl;
$effectiveRef      = $leadEventId !== '' ? $leadEventId : $checkinId;

$row = [
    'submitted_at'     => gmdate('c'),
    'checkin_id'       => $checkinId,
    'lead_event_id'    => $leadEventId,
    'lang'             => LANG,
    'name'             => $name,
    'phone'            => $phone,
    'arrival_date'     => $arrivalDate,
    'hotel'            => $hotel,
    'room_number'      => $roomNo,
    'divers_count'     => $diversCount,
    'cert_agency'      => $agency,
    'cert_number'      => $certNo,
    'logged_dives'     => $loggedDives,
    'last_dive_date'   => $lastDiveDate,
    'height_cm'        => $heightCm,
    'weight_kg'        => $weightKg,
    'wetsuit_size'     => $wetsuit,
    'fin_size'         => $finSize,
    'bcd_size'         => $bcdSize,
    'nitrox_request'   => $nitroxReq,
    'medical_flags'    => $medSummary,
    'medical_waiver'   => 'yes',
    'gear_notes'       => $gearNotes,
    'seller'           => $sellerCode,
    'seller_username'  => (string) ($attr['seller_username'] ?? ''),
    'sales_rep'        => (string) ($attr['sales_rep'] ?? ''),
    'seller_branch'    => (string) ($attr['seller_branch'] ?? ''),
    'booking_summary'  => $bookingSummary,
    'pickup_window'    => $pickupWindow,
    'passport_url'     => $passportUrl,
    'license_url'      => $licenseUrl,
    'own_gear'         => $ownGear ? 'yes' : 'no',
    'eng_sayed_wa_url' => (function_exists('sc_is_dual_stage') && sc_is_dual_stage()) ? $sayedWaUrlIfAny ?? '' : '',
];

require_once dirname(__DIR__) . '/includes/erp_db.php';
$checkinRecord = $row + [
    'source_label'    => '2027 Express Diver Check-In',
    'booking_ref'     => $effectiveRef,
    'trip_name'       => $bookingSummary !== '' ? $bookingSummary : 'Certified / Pre-Arrival Diver Check-In',
    'pickup_time'     => $pickupWindow,
    'passport_status' => $passportLine,
    'is_diver_trip'   => true,
    'submitted_by'    => $row['sales_rep'] !== '' ? ('Sales Rep: ' . $row['sales_rep']) : 'Website / Lara Customer Care',
];
$sayedWa    = sc_eng_sayed_dispatch_confirmation($checkinRecord);
$clientCtas = sc_booking_client_ctas($checkinRecord, LANG);
$engSayedWaUrl = $sayedWa['wa_url'];
$row['eng_sayed_wa_url'] = $engSayedWaUrl;

store_csv('diver_checkins.csv', $row);
sc_erp_ingest_diver_checkin($row, $attr);
if (function_exists('sc_erp_pdo') && function_exists('sc_erp_push_notification')) {
    try {
        $erpPdo = sc_erp_pdo();
        if ($erpPdo) {
            sc_erp_push_notification(
                $erpPdo,
                'lara.care',
                'DIVER_CHECKIN',
                $checkinId,
                '🤿 Confirmed Diver Check-In: ' . $name,
                '🤿 تأكيد بيانات غواص جديد: ' . $name,
                "{$name} ({$phone}) — " . ($bookingSummary ?: 'Diving') . ($arrivalDate !== '' ? " on {$arrivalDate}" : '') . " ({$diversCount} PAX, {$hotel} {$roomNo}).",
                "تأكيد بيانات {$name} ({$phone}) — " . ($bookingSummary ?: 'غوص') . ($arrivalDate !== '' ? " بتاريخ {$arrivalDate}" : '') . " ({$diversCount} غواص، {$hotel} غرفة {$roomNo})."
            );
        }
    } catch (\Throwable $e) {
        // Non-fatal
    }
}

$lines = [];
foreach ($row as $k => $v) {
    if ($v !== '' && $v !== null) {
        $lines[] = str_pad($k, 20) . ': ' . $v;
    }
}
$lines[] = str_pad('booking_details_url', 20) . ': ' . $clientCtas['primary']['url'];
if (!empty($sayedWa['wa_url'])) {
    $lines[] = str_pad('eng_sayed_whatsapp', 20) . ': ' . $sayedWa['whatsapp_display'] . ' (' . $sayedWa['wa_url'] . ')';
}
sc_send_reservation_notification(
    'Confirmed Diver Check-In — ' . $name . ($arrivalDate !== '' ? ' (' . $arrivalDate . ')' : ''),
    implode("\n", $lines)
);

if (CRM_WEBHOOK_URL !== '') {
    post_json(CRM_WEBHOOK_URL, [
        'type'                => 'checkin',
        'event_id'            => $checkinId,
        'estimated_eur'       => 0.0,
        'eng_sayed_wa_number' => $sayedWa['whatsapp_number'],
        'eng_sayed_wa_url'    => $sayedWa['wa_url'],
        'booking_details_url' => $clientCtas['primary']['url'],
        'checkin_url'         => $clientCtas['secondary']['url'] ?? '',
        'client_ctas'         => $clientCtas,
    ] + $row + $attr);
}

// Non-blocking Cloud API push to Lara (& Stage 1 Eng. Sayed if dual) when META_ACCESS_TOKEN is configured
sc_push_whatsapp_cloud_to_sayed($waSummaryText, $passportUrl, $licenseUrl);

respond(true, [
    'message'              => t('checkin_ok'),
    'event_id'             => $checkinId,
    'booking_ref'          => $effectiveRef,
    'is_diver_trip'        => true,
    'booking_details_url'  => $clientCtas['primary']['url'],
    'checkin_url'          => $clientCtas['secondary']['url'] ?? '',
    'client_ctas'          => $clientCtas,
    'lara_wa_url'          => $laraWaUrl,
    'eng_sayed_wa_url'     => $sayedWa['wa_url'] ?? '',
    'eng_sayed_wa_number'  => $sayedWa['whatsapp_number'] ?? '',
    'eng_sayed_wa_display' => $sayedWa['whatsapp_display'] ?? '',
    'sayed_backup_wa_url'  => $sayedBackupWaUrl,
    'reservation_email'    => defined('LARA_RESERVATION_EMAIL') ? LARA_RESERVATION_EMAIL : 'info@seacollegediveclub.com',
    'passport_url'         => $passportUrl,
    'license_url'          => $licenseUrl,
    'pickup_window'        => $pickupWindow,
    'summary_text'         => $waSummaryText,
], $fallbackUrl);
