<?php
/**
 * Sea College Dive Club — Branded Full Booking Details & Digital Voucher Page.
 *
 * Served at `/booking-details` and `/<lang>/booking-details`.
 * Accepts `?ref=...&d=<urlsafe-base64-json>` (for website, Lara, seller, or OTA bookings)
 * and automatically enriches from the unified ERP SQLite database (`reservations_fact`)
 * when `?ref=` matches an existing `voucher_no`.
 *
 * CTA Order:
 *  - 1st CTA (when linked from emails/WhatsApp): this Full Booking Details page.
 *  - 2nd CTA (ONLY when booking is for DIVERS): Online Diver Check-In (`/<lang>/check-in`).
 */
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
require_once ROOT_DIR . '/includes/eng_sayed_wa_confirm.php';

$lang      = defined('LANG') ? LANG : 'en';
$refParam  = sc_get_str('ref');
$dataParam = sc_get_str('d');

$booking = [];
if ($dataParam !== '') {
    $b64 = strtr($dataParam, '-_', '+/');
    $pad = strlen($b64) % 4;
    if ($pad > 0) {
        $b64 .= str_repeat('=', 4 - $pad);
    }
    $decoded = base64_decode($b64, true);
    if (is_string($decoded) && $decoded !== '') {
        $parsed = json_decode($decoded, true);
        if (is_array($parsed)) {
            $booking = $parsed;
        }
    }
}

// Enrich from unified ERP SQLite database (`reservations_fact`) whenever ?ref= matches a voucher_no
if ($refParam !== '' && is_file(ROOT_DIR . '/includes/erp_db.php')) {
    try {
        require_once ROOT_DIR . '/includes/erp_db.php';
        if (function_exists('sc_erp_pdo')) {
            $pdo = sc_erp_pdo();
            if ($pdo instanceof PDO) {
                $st = $pdo->prepare('SELECT * FROM reservations_fact WHERE voucher_no = :v ORDER BY id DESC LIMIT 1');
                $st->execute([':v' => $refParam]);
                $row = $st->fetch(PDO::FETCH_ASSOC);
                if (is_array($row)) {
                    $eurRate   = (defined('CURRENCY_RATES') && !empty(CURRENCY_RATES['EGP'])) ? (float) CURRENCY_RATES['EGP'] : 52.0;
                    $paidEquiv = max(
                        (float) ($row['actual_paid_total_egp'] ?? 0),
                        (float) ($row['deposit_egp_equiv'] ?? 0) + (float) ($row['desk_paid_egp'] ?? 0) + (float) ($row['collected_rest_egp'] ?? 0)
                    );
                    $restEquiv = (float) ($row['rest_egp_equiv'] ?? 0);
                    $restEurDb = (float) ($row['rest_eur'] ?? 0);
                    $revEgp    = max((float) ($row['booked_total_egp'] ?? 0), (float) ($row['estimated_revenue_egp'] ?? 0));
                    $pStat     = strtoupper(trim((string) ($row['payment_status'] ?? '')));
                    $dbPayLine = '';
                    if (in_array($pStat, ['PAID', 'SETTLED'], true) && $restEquiv <= 0.01 && $restEurDb <= 0.01) {
                        $dbPayLine = '✅ Paid in full — do NOT collect from customer';
                    } elseif ($paidEquiv > 0 && $restEquiv > 0) {
                        $dbPayLine = sprintf('💶 Deposit Paid: %s EGP · Remaining Balance: %s EGP', number_format($paidEquiv, 0), number_format($restEquiv, 0));
                    }
                    $dbTotalEur = ($restEurDb > 0 && $paidEquiv <= 0)
                        ? $restEurDb
                        : (($revEgp > 0 && $eurRate > 0) ? round($revEgp / $eurRate, 2) : 0.0);
                    $dbTripRaw = trim((string) ($row['trip_name'] ?? ''));
                    $dbDiver = sc_booking_is_diver_trip([
                        'trip_name'         => $dbTripRaw,
                        'trip_tier'         => (string) ($row['vessel_code'] ?? ''),
                        'unified_trip_code' => (string) ($row['unified_trip_code'] ?? ''),
                        'product_category'  => (string) ($row['product_category'] ?? ''),
                        'dives_pax'         => (int) ($row['dives_pax'] ?? 0),
                        'intro1_pax'        => (int) ($row['intro1_pax'] ?? 0),
                        'intro2_pax'        => (int) ($row['intro2_pax'] ?? 0),
                        'snork_pax'         => (int) ($row['snork_pax'] ?? 0),
                    ]);

                    $dbAdultsRaw  = (int) (($row['adults'] ?? 0) ?: (($row['booked_adults'] ?? 0) ?: ($row['total_pax'] ?? 0)));
                    $dbYouthRaw   = (int) (($row['children'] ?? 0) ?: ($row['booked_children'] ?? 0));
                    $dbInfantsRaw = (int) (($row['infants'] ?? 0) ?: ($row['booked_infants'] ?? 0));
                    $hasDbPax     = ($dbAdultsRaw > 0 || $dbYouthRaw > 0 || $dbInfantsRaw > 0);
                    $dbNatRaw     = trim((string) ($row['nationality'] ?? ''));
                    $dbSellerRaw  = trim((string) ($row['sales_rep'] ?? ''));

                    // Authoritative non-empty DB fields override stale ?d= payload values while preserving ?d= fallbacks (e.g. fees)
                    $mergedBooking = $booking;
                    $dbAuthoritative = [
                        'ref'      => trim((string) ($row['voucher_no'] ?? $refParam)),
                        'date'     => trim((string) ($row['trip_date'] ?? '')),
                        'time'     => trim((string) ($row['pickup_time'] ?? '')),
                        'guest'    => trim((string) ($row['divers_names'] ?? '')),
                        'phone'    => trim((string) ($row['guest_phone'] ?? '')),
                        'hotel'    => trim((string) ($row['hotel_name'] ?? '')),
                        'room'     => trim((string) ($row['room_no'] ?? '')),
                        'trip'     => $dbTripRaw,
                        'tier'     => trim((string) ($row['vessel_code'] ?? '')),
                        'pay_line' => $dbPayLine,
                        'seller'   => $dbSellerRaw,
                    ];
                    foreach ($dbAuthoritative as $dbKey => $dbVal) {
                        if ($dbVal !== '') {
                            $mergedBooking[$dbKey] = $dbVal;
                        }
                    }
                    if ($dbNatRaw !== '') {
                        $mergedBooking['lang'] = sc_booking_lang_label($dbNatRaw);
                    }
                    if ($dbAdultsRaw > 0) {
                        $mergedBooking['adults'] = $dbAdultsRaw;
                    }
                    if ($hasDbPax) {
                        $mergedBooking['youth']   = $dbYouthRaw;
                        $mergedBooking['infants'] = $dbInfantsRaw;
                    }
                    if ($dbTotalEur > 0) {
                        $mergedBooking['total'] = $dbTotalEur;
                    }
                    if ($dbDiver || $dbTripRaw !== '') {
                        $mergedBooking['diver'] = $dbDiver ? 1 : 0;
                    }
                    $booking = $mergedBooking;
                }
            }
        }
    } catch (Throwable $e) {
        // Non-fatal: fall back to URL payload gracefully
    }
}

$bStr = static fn(string $k, string $default = ''): string => (isset($booking[$k]) && is_scalar($booking[$k]) && !is_bool($booking[$k])) ? (string) $booking[$k] : $default;

$ref      = sc_eng_sayed_clean_field($bStr('ref', $refParam), 60);
$date     = sc_eng_sayed_clean_field($bStr('date'), 32);
$time     = sc_eng_sayed_clean_field($bStr('time'), 72);
$guest    = sc_eng_sayed_clean_field($bStr('guest'), 120);
$phone    = sc_eng_sayed_clean_field($bStr('phone'), 48);
$hotel    = sc_eng_sayed_clean_field($bStr('hotel'), 120);
$room     = sc_eng_sayed_clean_field($bStr('room'), 32);
$adults   = (isset($booking['adults']) && is_scalar($booking['adults']) && is_numeric((string) $booking['adults'])) ? max(0, (int) $booking['adults']) : 1;
$youth    = (isset($booking['youth']) && is_scalar($booking['youth']) && is_numeric((string) $booking['youth'])) ? max(0, (int) $booking['youth']) : 0;
$infants  = (isset($booking['infants']) && is_scalar($booking['infants']) && is_numeric((string) $booking['infants'])) ? max(0, (int) $booking['infants']) : 0;
$rawLangB = trim($bStr('lang'));
$langDisp = sc_booking_lang_label($rawLangB !== '' ? $rawLangB : $lang);
$trip     = sc_eng_sayed_clean_field($bStr('trip'), 200);
$tier     = sc_eng_sayed_clean_field($bStr('tier'), 100);
$payLine  = sc_eng_sayed_clean_field($bStr('pay_line'), 180);
$feesLine = sc_eng_sayed_clean_field($bStr('fees'), 180);
$totalEur = (isset($booking['total']) && is_scalar($booking['total']) && is_numeric((string) $booking['total'])) ? max(0.0, (float) $booking['total']) : 0.0;
$rawSelB  = trim($bStr('seller'));
$seller   = sc_eng_sayed_clean_field($rawSelB !== '' ? $rawSelB : 'Sea College Dive Club', 80);

$isDiver = (isset($booking['diver']) && is_scalar($booking['diver']) && (is_bool($booking['diver']) || is_numeric((string) $booking['diver'])))
    ? ((int) $booking['diver'] === 1)
    : sc_booking_is_diver_trip(['trip_name' => $trip, 'trip_tier' => $tier]);

$checkinUrl = sc_booking_checkin_url($ref, $lang);
$waDigits   = defined('WHATSAPP_NUMBER') ? (preg_replace('/\D+/', '', (string) WHATSAPP_NUMBER) ?: '201033991525') : '201033991525';
$waDisp     = (defined('WHATSAPP_DISPLAY') && trim((string) WHATSAPP_DISPLAY) !== '') ? trim((string) WHATSAPP_DISPLAY) : '+20 10 33991525';
$laraMsgParts = array_filter([
    'Hello Lara! Here are my Sea College Dive Club booking details:',
    $ref !== '' ? "Booking Ref: {$ref}" : '',
    $trip !== '' ? "Trip: {$trip}" . ($tier !== '' ? " ({$tier})" : '') : '',
    $date !== '' ? "Date: {$date}" . ($time !== '' ? " · Pickup: {$time}" : '') : '',
    $guest !== '' ? "Guest: {$guest}" : '',
    $hotel !== '' ? "Hotel: {$hotel}" . ($room !== '' ? " (Room #{$room})" : '') : '',
]);
$waUrl = 'https://wa.me/' . $waDigits . '?text=' . rawurlencode(implode("\n", $laraMsgParts));

header('X-Robots-Tag: noindex, nofollow');
$page['id'] = 'booking-details';
$page['canonical_path'] = '/booking-details';
$page['title'] = ($ref !== '' ? "Booking {$ref} — " : 'Booking Details — ') . SITE_NAME;
$page['description'] = 'Official Sea College Dive Club PADI 5-Star Dive Resort digital booking confirmation and trip details.';
$page['noindex'] = true;

require ROOT_DIR . '/includes/header.php';
?>
<section class="section" style="background:linear-gradient(180deg,#f0f9ff 0%,#ffffff 100%);padding:2.5rem 0 4rem;">
  <div class="container" style="max-width:680px;margin:0 auto;padding:0 16px;">
    <article style="background:#ffffff;border:1px solid #cbd5e1;border-radius:18px;overflow:hidden;box-shadow:0 18px 40px rgba(8,47,73,0.12);">
      <!-- Branded Sea College Dive Club Header -->
      <div style="background:linear-gradient(135deg,#082f49 0%,#0369a1 100%);color:#ffffff;padding:24px 26px;">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
          <div>
            <div style="font-size:12px;letter-spacing:1.2px;text-transform:uppercase;color:#7dd3fc;font-weight:700;">🌊 Official Booking Confirmation</div>
            <h1 style="margin:6px 0 2px;font-size:22px;line-height:1.25;color:#ffffff;"><?= e(SITE_NAME) ?></h1>
            <div style="font-size:13px;color:#bae6fd;">PADI 5★ Dive Resort &amp; CDWS Marine Center · Sharm El Sheikh</div>
          </div>
          <?php if ($ref !== ''): ?>
          <div style="background:rgba(255,255,255,0.14);border:1px solid rgba(186,230,253,0.45);border-radius:12px;padding:10px 14px;text-align:right;">
            <div style="font-size:11px;text-transform:uppercase;letter-spacing:0.8px;color:#bae6fd;">Booking Ref</div>
            <div style="font-size:16px;font-weight:800;color:#ffffff;letter-spacing:0.4px;">🎫 <?= e($ref) ?></div>
          </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- Structured Branded Details Body -->
      <div style="padding:24px 26px;color:#0f172a;font-size:15px;line-height:1.6;">
        <?php if ($date !== '' || $time !== ''): ?>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:14px 16px;margin-bottom:18px;">
          <?php if ($date !== ''): ?>
          <div>
            <div style="font-size:12px;color:#64748b;font-weight:600;">📅 Date</div>
            <div style="font-size:17px;font-weight:700;color:#082f49;"><?= e($date) ?></div>
          </div>
          <?php endif; ?>
          <?php if ($time !== ''): ?>
          <div>
            <div style="font-size:12px;color:#64748b;font-weight:600;">⏰ Pickup Time</div>
            <div style="font-size:17px;font-weight:700;color:#082f49;"><?= e($time) ?></div>
          </div>
          <?php endif; ?>
        </div>
        <?php endif; ?>

        <!-- Guest & Pickup Section -->
        <div style="border-top:1px dashed #cbd5e1;padding:16px 0;">
          <?php if ($guest !== ''): ?>
          <div style="margin-bottom:6px;"><strong>👤 Guest:</strong> <?= e($guest) ?></div>
          <?php endif; ?>
          <?php if ($phone !== ''): ?>
          <div style="margin-bottom:6px;"><strong>📞 Phone / WhatsApp:</strong> <?= e($phone) ?></div>
          <?php endif; ?>
          <?php if ($hotel !== '' || $room !== ''): ?>
          <div style="margin-bottom:6px;"><strong>🏨 Hotel:</strong> <?= e($hotel !== '' ? $hotel : 'TBC') ?><?= $room !== '' ? ' · Room #' . e($room) : '' ?></div>
          <?php endif; ?>
          <div style="margin-bottom:6px;"><strong>👥 Guests:</strong> <?= (int) $adults ?> adult · <?= (int) $youth ?> youth · <?= (int) $infants ?> infant</div>
          <div><strong>🗣 Language:</strong> <?= e($langDisp) ?></div>
        </div>

        <!-- Trip / Service Section -->
        <?php if ($trip !== '' || $tier !== ''): ?>
        <div style="border-top:1px dashed #cbd5e1;padding:16px 0;">
          <?php if ($trip !== ''): ?>
          <div style="font-size:17px;font-weight:800;color:#082f49;"><?= e($trip) ?></div>
          <?php endif; ?>
          <?php if ($tier !== ''): ?>
          <div style="font-size:14px;color:#0369a1;font-weight:600;margin-top:2px;"><?= e($tier) ?></div>
          <?php endif; ?>
          <div style="margin-top:10px;font-size:13px;color:#475569;background:#f0f9ff;border-left:3px solid #0284c7;padding:10px 12px;border-radius:6px;">
            🚐 <strong>Pickup point:</strong> Outside the main hotel security gate by the main road (per Sharm El Sheikh resort security rules). Please bring a passport photo/copy for the mandatory Egyptian Coastguard boat permit.
          </div>
        </div>
        <?php endif; ?>

        <!-- Payment & Government / Park Fees Section -->
        <?php if ($payLine !== '' || $feesLine !== '' || $totalEur > 0): ?>
        <div style="border-top:1px dashed #cbd5e1;padding:16px 0;">
          <?php if ($payLine !== ''): ?>
          <div style="background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46;border-radius:10px;padding:12px 14px;font-weight:700;margin-bottom:10px;">
            <?= e($payLine) ?>
          </div>
          <?php elseif ($totalEur > 0): ?>
          <div style="background:#eff6ff;border:1px solid #bfdbfe;color:#1e3a8a;border-radius:10px;padding:12px 14px;font-weight:700;margin-bottom:10px;">
            💶 Total: €<?= e(number_format($totalEur, floor($totalEur) == $totalEur ? 0 : 2)) ?> — payable on trip morning in EUR, USD, GBP or EGP at the official bank rate (zero hidden fees)
          </div>
          <?php endif; ?>
          <?php if ($feesLine !== ''): ?>
          <div style="background:#fffbeb;border:1px solid #fde68a;color:#92400e;border-radius:10px;padding:12px 14px;font-weight:700;">
            <?= e($feesLine) ?>
          </div>
          <?php endif; ?>
        </div>
        <?php endif; ?>

        <!-- Seller Footer Strip -->
        <div style="border-top:1px dashed #cbd5e1;padding:14px 0 4px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;font-size:14px;color:#334155;">
          <div><strong>💼 Seller:</strong> <?= e($seller) ?></div>
          <div style="font-size:12px;color:#64748b;">Sea College Dive Club · Sharm El Sheikh</div>
        </div>

        <!-- CTAs: Online Diver Check-In ONLY when booking is for divers; Guest WhatsApp to Lara -->
        <div style="margin-top:22px;display:flex;flex-direction:column;gap:12px;">
          <?php if ($isDiver): ?>
          <a href="<?= e($checkinUrl) ?>" data-cta-role="diver-checkin" style="display:block;text-align:center;background:#0284c7;color:#ffffff;font-weight:700;font-size:16px;padding:14px 20px;border-radius:12px;text-decoration:none;box-shadow:0 6px 16px rgba(2,132,199,0.28);">
            🤿 Complete Online Diver Check-In (Passport, Cert &amp; Gear Sizes)
          </a>
          <?php endif; ?>
          <a href="<?= e($waUrl) ?>" target="_blank" rel="noopener" data-track="whatsapp_click" data-placement="booking_details" style="display:block;text-align:center;background:#16a34a;color:#ffffff;font-weight:700;font-size:15px;padding:13px 20px;border-radius:12px;text-decoration:none;">
            💬 WhatsApp Lara Customer Care (<?= e($waDisp) ?>)
          </a>
          <button type="button" onclick="window.print()" style="background:#f1f5f9;color:#0f172a;border:1px solid #cbd5e1;font-weight:600;font-size:14px;padding:11px 16px;border-radius:10px;cursor:pointer;">
            🖨️ Print / Save Booking Voucher
          </button>
        </div>
      </div>
    </article>
  </div>
</section>
<?php require ROOT_DIR . '/includes/footer.php';
