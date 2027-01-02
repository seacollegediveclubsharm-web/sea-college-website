<?php
/**
 * Unified Eng. Sayed Direct WhatsApp Confirmation Dispatcher (+20 11 1456 7886)
 * & Stage 1 Lara Coexistence (+20 10 33991525) + Ordered Client Confirmation CTAs.
 *
 * Ensures EVERY lead, reservation, booking, status update, diver check-in, Meta DM,
 * email inquiry, newsletter signup, seller brochure order, and Sales Team / Lara action:
 *  1) Computes ordered Client Confirmation CTAs:
 *     - 1st CTA (always): Full Booking Details (`/booking-details` or `/<lang>/booking-details`)
 *     - 2nd CTA (ONLY for diver trips): Online Diver Check-In (`/check-in` or `/<lang>/check-in`)
 *  2) Builds Sea College Dive Club's branded confirmation card targeting Eng. Sayed's
 *     operations WhatsApp (`+20 11 1456 7886` -> `https://wa.me/201114567886?text=...`),
 *     logs it durably, pushes ERP notifications to `eng.sayed` & `lara.care` in Stage 1
 *     coexistence, and optionally fires server-side automated delivery.
 */
declare(strict_types=1);

if (!function_exists('sc_eng_sayed_wa_digits')) {
    /** Return digits-only international WhatsApp number for Eng. Sayed (`201114567886`, NEVER `WHATSAPP_NUMBER`). */
    function sc_eng_sayed_wa_digits(): string
    {
        $raw = (defined('ENG_SAYED_WHATSAPP_NUMBER') && trim((string) ENG_SAYED_WHATSAPP_NUMBER) !== '')
            ? ENG_SAYED_WHATSAPP_NUMBER
            : ((defined('WHATSAPP_OPERATIONS_NUMBER') && trim((string) WHATSAPP_OPERATIONS_NUMBER) !== '')
                ? WHATSAPP_OPERATIONS_NUMBER
                : '201114567886');
        $digits = preg_replace('/\D+/', '', (string) $raw);
        return ($digits !== null && $digits !== '') ? $digits : '201114567886';
    }
}

if (!function_exists('sc_eng_sayed_wa_display')) {
    /** Human-readable WhatsApp number for Eng. Sayed (`+20 11 1456 7886`). */
    function sc_eng_sayed_wa_display(): string
    {
        if (defined('ENG_SAYED_WHATSAPP_DISPLAY') && trim((string) ENG_SAYED_WHATSAPP_DISPLAY) !== '') {
            return trim((string) ENG_SAYED_WHATSAPP_DISPLAY);
        }
        return '+20 11 1456 7886';
    }
}

if (!function_exists('sc_eng_sayed_clean_field')) {
    function sc_eng_sayed_clean_field(mixed $v, int $max = 300): string
    {
        if ($v === null || is_bool($v)) {
            return '';
        }
        if (is_array($v)) {
            $v = json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
        }
        $s = trim((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u', ' ', (string) $v));
        $s = trim((string) preg_replace('/[ \t]+/u', ' ', $s));
        if ($s === '') {
            return '';
        }
        return mb_strlen($s, 'UTF-8') > $max ? (mb_substr($s, 0, $max - 1, 'UTF-8') . '…') : $s;
    }
}

if (!function_exists('sc_booking_lang_label')) {
    /** Return native display label for a language code or name (e.g. it -> Italiano). */
    function sc_booking_lang_label(string $lang): string
    {
        $key = strtolower(trim($lang));
        $map = [
            'en' => 'English',
            'it' => 'Italiano',
            'ar' => 'العربية',
            'ru' => 'Русский',
            'de' => 'Deutsch',
            'fr' => 'Français',
            'pl' => 'Polski',
            'zh' => '中文',
            'es' => 'Español',
        ];
        if (isset($map[$key])) {
            return $map[$key];
        }
        return $lang !== '' ? $lang : 'English';
    }
}

if (!function_exists('sc_booking_is_diver_trip')) {
    /**
     * Determine whether a booking/reservation is a diving trip (requires Online Diver Check-In as 2nd CTA)
     * vs. a non-diver snorkeling / boat / speedboat / safari excursion.
     *
     * Strips brand/venue phrases ("Sea College Dive Club", "dive club/resort/center/shop/deck/platform")
     * and negated non-diver phrases across 9 languages BEFORE matching diving stems.
     *
     * @param array<string, mixed> $r
     */
    function sc_booking_is_diver_trip(array $r): bool
    {
        if (isset($r['is_diver_trip']) && is_scalar($r['is_diver_trip'])) {
            return (bool) $r['is_diver_trip'];
        }
        if (isset($r['diver']) && ($r['diver'] === 0 || $r['diver'] === 1 || is_bool($r['diver']))) {
            return (bool) $r['diver'];
        }
        $sInt = static fn(mixed $v): int => (is_scalar($v) && !is_bool($v) && is_numeric((string) $v)) ? (int) $v : 0;
        $sStr = static fn(mixed $v): string => (is_scalar($v) && !is_bool($v)) ? (string) $v : '';

        if (($sInt($r['divers_count'] ?? 0) + $sInt($r['intro1_pax'] ?? 0) + $sInt($r['intro2_pax'] ?? 0)) > 0) {
            return true;
        }
        $certFields = ['cert_agency', 'cert_number', 'logged_dives', 'last_dive_date', 'wetsuit_size', 'bcd_size'];
        foreach ($certFields as $cf) {
            if (!empty($r[$cf]) && (!is_string($r[$cf]) || trim($r[$cf]) !== '')) {
                return true;
            }
        }
        $lvl = strtolower(trim($sStr($r['cert_level'] ?? $r['level'] ?? '')));
        if ($lvl !== '' && !in_array($lvl, ['none', 'non-diver', 'non diver', 'nondiver', 'snorkeler', 'snorkeling', 'no'], true)) {
            if (in_array($lvl, ['sd', 'owd', 'aowd', 'rescue', 'divemaster', 'instructor', 'certified'], true)
                || preg_match('/\b(owd|aowd|open\s*water|advanced|rescue|divemaster|instructor|cmas|ssi|padi|naui|bsac|certified|scuba\s*diver)\b/i', $lvl)
            ) {
                return true;
            }
        }

        $haystack = mb_strtolower(implode(' ', array_filter([
            $sStr($r['trip_name'] ?? ''),
            $sStr($r['trip'] ?? ''),
            $sStr($r['trip_tier'] ?? ''),
            $sStr($r['tier'] ?? ''),
            $sStr($r['trip_code'] ?? $r['unified_trip_code'] ?? ''),
            $sStr($r['booking_summary'] ?? ''),
            $sStr($r['product_category'] ?? ''),
            $sStr($r['interest_items'] ?? ''),
            $sStr($r['interest'] ?? ''),
            $sStr($r['subject'] ?? ''),
            is_array($r['cart'] ?? null) ? (json_encode($r['cart'], JSON_UNESCAPED_UNICODE) ?: '') : '',
        ])), 'UTF-8');

        // 1) Strip club brand name & boat/venue anatomy ("Sea College Dive Club", "PADI 5-Star Dive Resort", "dive club/resort/center/shop/deck/platform")
        $cleaned = $haystack !== ''
            ? (string) preg_replace(
                '/(*UCP)(?:sea\s+college\s+dive\s+club|padi\s+5[\s★*-]*(?:star\s+)?dive\s+resort|\bdive\s+(?:club|resort|center|centre|shop|deck|platform)\b)/iu',
                ' ',
                $haystack
            )
            : '';

        // 2) Strip negated non-diver / zero-dives / without-scuba phrases across 9 languages (en, ar, ru, it, de, fr, pl, zh, es)
        if ($cleaned !== '') {
            $cleaned = (string) preg_replace(
                '/(*UCP)(?:'
                . '\b(?:non[\s\-_]*(?:scuba[\s\-_]*)?div(?:e|es|er|ers|ing)|(?:no|without|not|zero)[\s\-_]+(?:scuba[\s\-_]+)?div(?:e|es|er|ers|ing)|0[\s\-_]*(?:scuba[\s\-_]+)?div(?:e|es|er|ers|ing)|(?:no|without|non)[\s\-_]+scuba)\b'
                . '|\b(?:non[\s\-_]*sub(?:acque\p{L}*)?|senza\s+immersion\p{L}*|nessun(?:[ao]|[\'’])?\s*immersion\p{L}*|0\s*immersion\p{L}*)\b'
                . '|\b(?:non[\s\-_]*plongeu(?:r|se)\p{L}*|sans\s+plong[eé]\p{L}*|pas\s+de\s+plong[eé]\p{L}*|aucune?\s+plong[eé]\p{L}*|0\s*plong[eé]\p{L}*)\b'
                . '|\b(?:nicht[\s\-_]*tauch\p{L}*|ohne\s+tauch\p{L}*|kein(?:e|en|er|em|es)?\s+tauch\p{L}*|0\s*tauchg\p{L}*)\b'
                . '|\b(?:nie[\s\-_]*nurk\p{L}*|bez\s+nurkow\p{L}*|brak\s+nurkow\p{L}*|0\s*nurkow\p{L}*)\b'
                . '|\b(?:sin\s+(?:buceo|bucear|inmersi\p{L}*)|no\s+(?:buzos?|buceador\p{L}*|buceo)|0\s*inmersi\p{L}*)\b'
                . '|\b(?:не[\s\-_]*дайвер\p{L}*|без\s+(?:дайвинг\p{L}*|погруж\p{L}*)|0\s*погруж\p{L}*)\b'
                . '|(?:ل?غير\s*(?:ال)?غواص(?:ين|ات)?|(?:بدون|دون|بلا)\s*(?:ال)?(?:غوص|غطس)|(?:0|صفر)\s*(?:غوص|غطس|غطسات|غوصات))'
                . '|(?:非潜水(?:员|客人|客|者|人士|伴侣|同行|家属)?|不潜水|无潜水|不含(?:水肺)?潜水|(?:0|零)\s*次?潜水)'
                . ')/iu',
                ' ',
                $cleaned
            );
        }

        // 3) Positive 9-language diving stem, person-noun & course matcher
        $matchesDiveKeyword = $cleaned !== '' && (
            (bool) preg_match(
                '/(*UCP)(?:\b(?:dive|dives|diving|diver|divers|scuba|padi|dsd|open\s*water|owd|aowd|advanced|nitrox|rescue|divemaster|efr|check\s*dive|refresher|thistlegorm|million\s*hope|intro\s*dive|try\s*scuba|bubblemaker|seal\s*team|sidemount|wreck|immersion\p{L}*|subacque\p{L}*|battesimo|plongeu(?:r|se)\p{L}*|plong[eé]e\p{L}*|bapt[eê]me|tauch\p{L}*|schnuppertauchen|nurek|nurk\p{L}*|buzos?|buceador\p{L}*|bucear|buceo|inmersi\p{L}*|дайвер\p{L}*|дайвинг\p{L}*|погруж\p{L}*)\b|غوص|غطس|غطسة|غطسات|غواص|غواصين|بادي|体验潜水|水肺潜水|持证潜水|开放水域|潜水员|潜水课程|深潜|水肺|体验潜|持证潜|潜水)/iu',
                $cleaned
            )
        );
        if ($matchesDiveKeyword) {
            return true;
        }

        // Fallback to dives_pax column when no explicit pure non-diver excursion title contradicts it
        if ($sInt($r['dives_pax'] ?? 0) > 0) {
            if ($cleaned === '' || !preg_match('/(*UCP)\b(?:snorkel|snorkeling|snorkelling|safari|quad|buggy|cairo|luxor|speedboat|private\s+yacht|private\s+boat)\b/iu', $cleaned)) {
                return true;
            }
        }

        return false;
    }
}

if (!function_exists('sc_booking_checkin_url')) {
    /**
     * Build localized Online Diver Check-In URL (used ONLY as 2nd CTA when booking is for divers).
     * Supports both canonical `(string $bookingRef = '', string $lang = 'en')` and legacy `($lang, $ref)` call orders,
     * while preserving uppercase 2-letter booking references like `'DE'`, `'IT'`, `'AR'`, etc.
     */
    function sc_booking_checkin_url(string $bookingRef = '', ?string $lang = null): string
    {
        $knownLangs = ['en', 'ru', 'it', 'pl', 'de', 'fr', 'ar', 'zh', 'es'];
        $a1 = trim($bookingRef);
        if ($lang === null) {
            if (in_array($a1, $knownLangs, true)) {
                $lc = $a1;
                $ref = '';
            } else {
                $ref = $a1;
                $lc = 'en';
            }
        } else {
            $a2 = trim($lang);
            $a2Low = strtolower($a2);
            if (in_array($a1, $knownLangs, true) && $a2 !== '' && !in_array($a2Low, $knownLangs, true)) {
                // Legacy WT order: ($lang, $ref) where arg 1 is exact lowercase language code
                $lc = $a1;
                $ref = $a2;
            } else {
                // Canonical PROJECT.md §2 order: ($bookingRef, $lang)
                $ref = $a1;
                $lc = in_array($a2Low, $knownLangs, true) ? $a2Low : 'en';
            }
        }
        $base = defined('SITE_URL') ? rtrim((string) SITE_URL, '/') : 'https://seacollegediveclub.com';
        $supported = ['ru', 'it', 'pl', 'de', 'fr', 'ar', 'zh'];
        $prefix = in_array($lc, $supported, true) ? "/{$lc}" : '';
        $url = $base . $prefix . '/check-in';
        if ($ref !== '') {
            $url .= '?ref=' . rawurlencode($ref);
        }
        return $url;
    }
}

if (!function_exists('sc_booking_details_url')) {
    /**
     * Build the primary 1st CTA URL to the Sea College Dive Club branded Full Booking Details page.
     * Encodes a compact URL-safe payload so both ERP/DB vouchers AND external/OTA bookings render cleanly.
     *
     * @param array<string, mixed> $r
     */
    function sc_booking_details_url(array $r, string $lang = ''): string
    {
        $base = defined('SITE_URL') ? rtrim((string) SITE_URL, '/') : 'https://seacollegediveclub.com';
        $effLang = $lang !== '' ? $lang : (string) ($r['lang'] ?? 'en');
        $lc = strtolower(trim($effLang));
        $supported = ['ru', 'it', 'pl', 'de', 'fr', 'ar', 'zh'];
        $prefix = in_array($lc, $supported, true) ? "/{$lc}" : '';

        $ref = sc_eng_sayed_clean_field($r['booking_ref'] ?? $r['voucher_no'] ?? $r['linked_voucher_no'] ?? $r['event_id'] ?? $r['checkin_id'] ?? '', 60);
        $payload = array_filter([
            'ref'      => $ref,
            'date'     => sc_eng_sayed_clean_field($r['trip_date'] ?? $r['arrival_date'] ?? $r['date'] ?? '', 32),
            'time'     => sc_eng_sayed_clean_field($r['trip_time'] ?? $r['pickup_time'] ?? $r['pickup_window'] ?? '', 72),
            'guest'    => sc_eng_sayed_clean_field($r['guest_name'] ?? $r['name'] ?? '', 120),
            'phone'    => sc_eng_sayed_clean_field($r['guest_phone'] ?? $r['phone'] ?? '', 48),
            'hotel'    => sc_eng_sayed_clean_field($r['hotel_name'] ?? $r['hotel'] ?? '', 120),
            'room'     => sc_eng_sayed_clean_field($r['room_no'] ?? $r['room_number'] ?? '', 32),
            'adults'   => isset($r['adults']) ? (int) $r['adults'] : (isset($r['people']) ? (int) $r['people'] : null),
            'youth'    => isset($r['youth']) ? (int) $r['youth'] : (isset($r['children']) ? (int) $r['children'] : null),
            'infants'  => isset($r['infants']) ? (int) $r['infants'] : null,
            'lang'     => sc_booking_lang_label((string) ($r['language_label'] ?? ($lang !== '' ? $lang : ($r['lang'] ?? 'en')))),
            'trip'     => sc_eng_sayed_clean_field($r['trip_name'] ?? $r['booking_summary'] ?? $r['interest_items'] ?? $r['interest'] ?? $r['subject'] ?? '', 200),
            'tier'     => sc_eng_sayed_clean_field($r['trip_tier'] ?? $r['option_name'] ?? '', 100),
            'pay_line' => sc_eng_sayed_clean_field($r['payment_instruction'] ?? $r['payment_status'] ?? '', 180),
            'fees'     => sc_eng_sayed_clean_field($r['extra_fees_line'] ?? '', 180),
            'total'    => isset($r['total_eur']) && (float) $r['total_eur'] > 0 ? (float) $r['total_eur'] : (isset($r['estimated_total_eur']) && (float) $r['estimated_total_eur'] > 0 ? (float) $r['estimated_total_eur'] : null),
            'seller'   => sc_eng_sayed_clean_field($r['seller_name'] ?? $r['seller'] ?? $r['sales_rep'] ?? $r['submitted_by'] ?? '', 80),
            'diver'    => sc_booking_is_diver_trip($r) ? 1 : 0,
        ], static fn($v): bool => $v !== null && $v !== '');

        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
        $b64 = rtrim(strtr(base64_encode($json), '+/', '-_'), '=');

        $qs = [];
        if ($ref !== '') {
            $qs['ref'] = $ref;
        }
        $qs['d'] = $b64;

        return $base . $prefix . '/booking-details?' . http_build_query($qs);
    }
}

if (!function_exists('sc_booking_client_ctas')) {
    /**
     * Return ordered client CTAs:
     *   1st CTA (always): Full Booking Details link
     *   2nd CTA (ONLY if booking is for divers): Online Diver Check-In link
     *
     * @param array<string, mixed> $r
     * @return array{is_diver_trip:bool, primary:array{label:string,url:string}, secondary:?array{label:string,url:string}}
     */
    function sc_booking_client_ctas(array $r, string $lang = ''): array
    {
        $effLang = strtolower(trim($lang !== '' ? $lang : (string) ($r['lang'] ?? 'en')));
        $ref     = sc_eng_sayed_clean_field($r['booking_ref'] ?? $r['voucher_no'] ?? $r['linked_voucher_no'] ?? $r['event_id'] ?? $r['checkin_id'] ?? '', 60);
        $isDiver = sc_booking_is_diver_trip($r);

        $labels = [
            'en' => ['View Full Booking Details', 'Complete Online Diver Check-In'],
            'it' => ['Visualizza Dettagli Completi Prenotazione', 'Compila Check-In Subacqueo Online'],
            'fr' => ['Voir les Détails Complets de la Réservation', 'Compléter le Check-In Plongeur en Ligne'],
            'de' => ['Vollständige Buchungsdetails Anzeigen', 'Online-Taucher-Check-In Ausfüllen'],
            'ru' => ['Открыть полные детали бронирования', 'Заполнить онлайн чек-ин дайвера'],
            'ar' => ['عرض تفاصيل الحجز الكاملة', 'إكمال تسجيل الغواصين أونلاين'],
            'pl' => ['Zobacz Pełne Szczegóły Rezerwacji', 'Wypełnij Check-In Nurka Online'],
            'zh' => ['查看完整预订详情', '填写潜水员在线登记表'],
            'es' => ['Ver Detalles Completos de la Reserva', 'Completar Check-In de Buceo Online'],
        ];
        $pair = $labels[$effLang] ?? $labels['en'];

        return [
            'is_diver_trip' => $isDiver,
            'primary' => [
                'label' => $pair[0],
                'url'   => sc_booking_details_url($r, $effLang),
            ],
            'secondary' => $isDiver ? [
                'label' => $pair[1],
                'url'   => sc_booking_checkin_url($ref, $effLang),
            ] : null,
        ];
    }
}

if (!function_exists('sc_eng_sayed_build_message')) {
    /**
     * Build a structured, Sea College Dive Club–branded booking confirmation card
     * for Reservations, ERP, and Eng. Sayed (+20 11 1456 7886).
     *
     * @param array<string, mixed> $r
     */
    function sc_eng_sayed_build_message(array $r): string
    {
        $source    = sc_eng_sayed_clean_field($r['source_label'] ?? $r['source'] ?? $r['channel'] ?? $r['form'] ?? '', 90);
        $ref       = sc_eng_sayed_clean_field($r['booking_ref'] ?? $r['voucher_no'] ?? $r['linked_voucher_no'] ?? $r['event_id'] ?? $r['checkin_id'] ?? '', 60);
        $seller    = sc_eng_sayed_clean_field($r['seller_name'] ?? $r['seller'] ?? $r['sales_rep'] ?? $r['submitted_by'] ?? $r['owner_agent'] ?? '', 80);
        $guestName = sc_eng_sayed_clean_field($r['guest_name'] ?? $r['name'] ?? '', 120);
        $phone     = sc_eng_sayed_clean_field($r['guest_phone'] ?? $r['phone'] ?? '', 48);
        $email     = sc_eng_sayed_clean_field($r['guest_email'] ?? $r['email'] ?? '', 140);
        $langDisp  = sc_booking_lang_label((string) ($r['language_label'] ?? $r['lang'] ?? 'en'));
        $nat       = sc_eng_sayed_clean_field($r['nationality'] ?? '', 40);

        $trip      = sc_eng_sayed_clean_field($r['trip_name'] ?? $r['trip'] ?? $r['booking_summary'] ?? $r['interest_items'] ?? $r['interest'] ?? $r['subject'] ?? '', 220);
        $tripTier  = sc_eng_sayed_clean_field($r['trip_tier'] ?? $r['option_name'] ?? '', 100);
        $tripDate  = sc_eng_sayed_clean_field($r['trip_date'] ?? $r['arrival_date'] ?? $r['date'] ?? '', 32);
        $tripTime  = sc_eng_sayed_clean_field($r['trip_time'] ?? $r['pickup_time'] ?? $r['pickup_window'] ?? '', 72);
        $hotel     = sc_eng_sayed_clean_field($r['hotel_name'] ?? $r['hotel'] ?? '', 120);
        $room      = sc_eng_sayed_clean_field($r['room_no'] ?? $r['room_number'] ?? '', 32);
        $vessel    = sc_eng_sayed_clean_field($r['vessel_code'] ?? '', 32);

        $hasBreakdown = isset($r['adults']) || isset($r['youth']) || isset($r['children']) || isset($r['infants']);
        $adults    = isset($r['adults']) ? (int) $r['adults'] : (isset($r['people']) ? (int) $r['people'] : (isset($r['divers_count']) ? (int) $r['divers_count'] : 0));
        $youth     = isset($r['youth']) ? (int) $r['youth'] : (isset($r['children']) ? (int) $r['children'] : 0);
        $infants   = isset($r['infants']) ? (int) $r['infants'] : 0;
        $people    = isset($r['total_pax']) ? (int) $r['total_pax'] : ($adults + $youth + $infants);

        if ($hasBreakdown || $adults > 0) {
            $paxStr = "{$adults} adult · {$youth} youth · {$infants} infant";
        } elseif ($people > 0) {
            $paxStr = "{$people} adult · 0 youth · 0 infant";
        } else {
            $paxStr = '';
        }

        $totalEur  = isset($r['total_eur']) ? (float) $r['total_eur'] : (isset($r['estimated_total_eur']) ? (float) $r['estimated_total_eur'] : (isset($r['estimated_eur']) ? (float) $r['estimated_eur'] : 0.0));
        $totalEgp  = isset($r['gross_egp']) ? (float) $r['gross_egp'] : (isset($r['net_total_egp']) ? (float) $r['net_total_egp'] : (isset($r['estimated_revenue_egp']) ? (float) $r['estimated_revenue_egp'] : 0.0));
        $paidEur   = isset($r['deposit_eur']) ? (float) $r['deposit_eur'] : (isset($r['final_paid_eur']) ? (float) $r['final_paid_eur'] : 0.0);
        $paidEgp   = isset($r['paid_egp']) ? (float) $r['paid_egp'] : (isset($r['deposit_egp']) ? (float) $r['deposit_egp'] : (isset($r['actual_paid_total_egp']) ? (float) $r['actual_paid_total_egp'] : 0.0));
        $restEur   = isset($r['remaining_eur']) ? (float) $r['remaining_eur'] : (isset($r['rest_eur']) ? (float) $r['rest_eur'] : 0.0);
        $restEgp   = isset($r['rest_egp']) ? (float) $r['rest_egp'] : (isset($r['rest_egp_equiv']) ? (float) $r['rest_egp_equiv'] : 0.0);
        $payStatus = sc_eng_sayed_clean_field($r['payment_status'] ?? '', 64);
        $payInstr  = sc_eng_sayed_clean_field($r['payment_instruction'] ?? '', 180);
        $extraFees = sc_eng_sayed_clean_field($r['extra_fees_line'] ?? '', 180);

        $sep = '───────────────────────';
        $lines = [
            '🌊 *SEA COLLEGE DIVE CLUB · PADI 5★*',
            '🎫 *Booking' . ($ref !== '' ? " {$ref}" : '') . '*',
        ];
        if ($tripDate !== '') {
            $lines[] = '📅 Date: ' . $tripDate;
        }
        if ($tripTime !== '') {
            $lines[] = '⏰ Time: ' . $tripTime;
        }
        $lines[] = $sep;

        if ($guestName !== '') {
            $lines[] = '👤 ' . $guestName . ($nat !== '' ? " ({$nat})" : '');
        }
        if ($phone !== '') {
            $lines[] = '📞 ' . $phone;
        }
        if ($email !== '') {
            $lines[] = '✉️ ' . $email;
        }
        if ($hotel !== '' || $room !== '') {
            $hotelLine = '🏨 ' . ($hotel !== '' ? $hotel : 'Hotel TBC');
            if ($room !== '') {
                $hotelLine .= ' (Room #' . $room . ')';
            }
            $lines[] = $hotelLine;
        }
        if ($paxStr !== '') {
            $lines[] = '👥 ' . $paxStr;
        }
        if ($langDisp !== '') {
            $lines[] = '🗣 ' . $langDisp;
        }

        if ($trip !== '' || $tripTier !== '' || $vessel !== '' || !empty($r['cart'])) {
            $lines[] = $sep;
            if ($trip !== '') {
                $lines[] = '*' . $trip . '*';
            }
            if ($tripTier !== '') {
                $lines[] = $tripTier;
            }
            if ($vessel !== '') {
                $lines[] = '🛥️ Boat: ' . $vessel;
            }
            if (!empty($r['cart']) && is_array($r['cart'])) {
                foreach (array_slice($r['cart'], 0, 10) as $ci) {
                    if (!is_array($ci) || empty($ci['name'])) {
                        continue;
                    }
                    $qty = max(1, (int) ($ci['qty'] ?? 1));
                    $up  = isset($ci['unit_price']) && $ci['unit_price'] !== null ? (' (€' . number_format((float) $ci['unit_price'] * $qty, 0) . ')') : '';
                    $lines[] = '  • ' . sc_eng_sayed_clean_field($ci['name'], 80) . " ×{$qty}{$up}";
                }
            }
        }

        // Payment & Extra Fees block
        $payLines = [];
        if ($payInstr !== '') {
            $payLines[] = $payInstr;
        } else {
            $finParts = [];
            if ($totalEur > 0) {
                $finParts[] = 'Total: €' . number_format($totalEur, floor($totalEur) == $totalEur ? 0 : 2);
            }
            if ($totalEgp > 0) {
                $finParts[] = number_format($totalEgp, 0) . ' EGP';
            }
            if ($paidEur > 0) {
                $finParts[] = 'Paid: €' . number_format($paidEur, 2);
            } elseif ($paidEgp > 0) {
                $finParts[] = 'Paid: ' . number_format($paidEgp, 0) . ' EGP';
            }
            if ($restEur > 0) {
                $finParts[] = 'Collect: €' . number_format($restEur, 2);
            } elseif ($restEgp > 0) {
                $finParts[] = 'Collect: ' . number_format($restEgp, 0) . ' EGP';
            }
            if ($payStatus !== '') {
                $finParts[] = '[' . $payStatus . ']';
            }
            if ($finParts !== []) {
                $payLines[] = '💶 ' . implode(' · ', $finParts);
            }
        }
        if ($extraFees !== '') {
            $payLines[] = $extraFees;
        }
        if ($payLines !== []) {
            $lines[] = $sep;
            foreach ($payLines as $pl) {
                $lines[] = $pl;
            }
        }

        // Diver certification / 2027 Check-in Vault Documents & Gear details (when present)
        $certLevel = sc_eng_sayed_clean_field($r['cert_level'] ?? $r['level'] ?? '', 40);
        $certAg    = sc_eng_sayed_clean_field($r['cert_agency'] ?? '', 30);
        $certNo    = sc_eng_sayed_clean_field($r['cert_number'] ?? '', 50);
        $logged    = sc_eng_sayed_clean_field($r['logged_dives'] ?? '', 12);
        $lastDive  = sc_eng_sayed_clean_field($r['last_dive_date'] ?? '', 20);
        $certParts = [];
        if ($certAg !== '') {
            $certParts[] = $certAg . ($certNo !== '' ? " #{$certNo}" : '');
        } elseif ($certLevel !== '' && strtolower($certLevel) !== 'none') {
            $certParts[] = strtoupper($certLevel);
        }
        if ($logged !== '') {
            $certParts[] = "{$logged} dives";
        }
        if ($lastDive !== '') {
            $certParts[] = "Last: {$lastDive}";
        }

        $gearParts = [];
        if (!empty($r['own_gear']) && ($r['own_gear'] === 'yes' || $r['own_gear'] === true || $r['own_gear'] === 1 || $r['own_gear'] === '1')) {
            $gearParts[] = 'Own Gear (Tank & Weights)';
        }
        if (!empty($r['height_cm'])) {
            $gearParts[] = $r['height_cm'] . 'cm';
        }
        if (!empty($r['weight_kg'])) {
            $gearParts[] = $r['weight_kg'] . 'kg';
        }
        if (!empty($r['wetsuit_size'])) {
            $gearParts[] = 'Suit ' . $r['wetsuit_size'];
        }
        if (!empty($r['bcd_size'])) {
            $gearParts[] = 'BCD ' . $r['bcd_size'];
        }
        if (!empty($r['fin_size'])) {
            $gearParts[] = 'Fins EU ' . $r['fin_size'];
        }
        if (($r['nitrox_request'] ?? '') === 'yes') {
            $gearParts[] = 'Nitrox 32%';
        }
        if (!empty($r['medical_flags'])) {
            $gearParts[] = 'Medical: ' . $r['medical_flags'];
        }

        $passportDoc = sc_eng_sayed_clean_field($r['passport_url'] ?? $r['passport_status'] ?? '', 180);
        $licenseDoc  = sc_eng_sayed_clean_field($r['license_url'] ?? '', 180);
        $notes       = sc_eng_sayed_clean_field($r['notes'] ?? $r['message'] ?? $r['gear_notes'] ?? '', 360);

        if ($certParts !== [] || $gearParts !== [] || $passportDoc !== '' || $licenseDoc !== '' || $notes !== '') {
            $lines[] = $sep;
            if ($certParts !== []) {
                $lines[] = '🪪 Cert: ' . implode(' · ', $certParts);
            }
            if ($passportDoc !== '') {
                $lines[] = '🛂 Passport: ' . $passportDoc;
            }
            if ($licenseDoc !== '') {
                $lines[] = '🪪 License Doc: ' . $licenseDoc;
            }
            if ($gearParts !== []) {
                $lines[] = '🎒 Gear: ' . implode(' · ', $gearParts);
            }
            if ($notes !== '') {
                $lines[] = '📝 Notes: ' . $notes;
            }
        }

        $lines[] = $sep;
        $lines[] = '💼 Seller: ' . ($seller !== '' ? $seller : ($source !== '' ? $source : 'Sea College Website / Lara'));

        $msg = implode("\n", $lines);
        if (mb_strlen($msg, 'UTF-8') > 1600) {
            $msg = mb_substr($msg, 0, 1590, 'UTF-8') . "\n…";
        }
        return $msg;
    }
}

if (!function_exists('sc_eng_sayed_wa_url')) {
    /**
     * Build direct click-to-WhatsApp URL pre-filled with all confirmation details for Eng. Sayed (+20 11 1456 7886).
     *
     * @param array<string, mixed> $r
     */
    function sc_eng_sayed_wa_url(array $r, ?string $preBuiltMessage = null): string
    {
        $msg = $preBuiltMessage ?? sc_eng_sayed_build_message($r);
        return 'https://wa.me/' . sc_eng_sayed_wa_digits() . '?text=' . rawurlencode($msg);
    }
}

if (!function_exists('sc_eng_sayed_http_post_json')) {
    /**
     * Non-blocking short-timeout JSON POST helper for optional WhatsApp bridge / WABA Cloud API.
     *
     * @param array<string, mixed> $payload
     * @param list<string>         $headers
     * @return array{ok:bool,status:int,body:string}
     */
    function sc_eng_sayed_http_post_json(string $url, array $payload, array $headers = [], int $timeout = 4): array
    {
        if ($url === '' || !str_starts_with($url, 'https://')) {
            return ['ok' => false, 'status' => 0, 'body' => 'invalid_url'];
        }
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json)) {
            return ['ok' => false, 'status' => 0, 'body' => 'encode_error'];
        }
        $allHeaders = array_merge(['Content-Type: application/json'], $headers);

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $json,
                CURLOPT_HTTPHEADER     => $allHeaders,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS      => 2,
                CURLOPT_CONNECTTIMEOUT => 2,
                CURLOPT_TIMEOUT        => $timeout,
            ]);
            $raw  = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            return [
                'ok'     => ($raw !== false && $code >= 200 && $code < 300),
                'status' => $code,
                'body'   => is_string($raw) ? substr($raw, 0, 300) : '',
            ];
        }

        $ctx = stream_context_create([
            'http' => [
                'method'        => 'POST',
                'header'        => implode("\r\n", $allHeaders) . "\r\n",
                'content'       => $json,
                'timeout'       => $timeout,
                'ignore_errors' => true,
            ],
        ]);
        $raw = @file_get_contents($url, false, $ctx);
        return [
            'ok'     => $raw !== false,
            'status' => $raw !== false ? 200 : 0,
            'body'   => is_string($raw) ? substr($raw, 0, 300) : '',
        ];
    }
}

if (!function_exists('sc_eng_sayed_dispatch_confirmation')) {
    /**
     * Dispatch confirmation details for ANY lead, reservation, booking, or status update directly to Eng. Sayed (+20 11 1456 7886)
     * and push ERP in-app alerts to `eng.sayed` + `lara.care` in Stage 1 coexistence.
     * Never throws; always returns `wa_url`, `lara_wa_url`, `card_text`, and `message`.
     *
     * @param array<string, mixed> $record
     * @return array{ok:bool,whatsapp_number:string,whatsapp_display:string,lara_whatsapp_number:string,lara_whatsapp_display:string,message:string,card_text:string,wa_url:string,lara_wa_url:string,auto_sent:bool,delivery_mode:string}
     */
    function sc_eng_sayed_dispatch_confirmation(array $record, ?PDO $pdo = null): array
    {
        $isDualStage = function_exists('sc_is_dual_stage') ? sc_is_dual_stage() : (defined('LARA_STAGE_MODE') && LARA_STAGE_MODE === 'dual');
        $waNumber    = $isDualStage ? sc_eng_sayed_wa_digits() : '';
        $waDisplay   = $isDualStage ? sc_eng_sayed_wa_display() : '';
        $message     = sc_eng_sayed_build_message($record);
        $waUrl       = $isDualStage ? sc_eng_sayed_wa_url($record, $message) : '';
        $laraDigits  = defined('WHATSAPP_NUMBER') ? (preg_replace('/\D+/', '', (string) WHATSAPP_NUMBER) ?: '201033991525') : '201033991525';
        $laraDisplay = (defined('WHATSAPP_DISPLAY') && trim((string) WHATSAPP_DISPLAY) !== '') ? trim((string) WHATSAPP_DISPLAY) : '+20 10 3399 1525';
        $laraWaUrl   = 'https://wa.me/' . $laraDigits . '?text=' . rawurlencode($message);

        $enabled = $isDualStage && (!defined('ENG_SAYED_WA_NOTIFY_ENABLED') || ENG_SAYED_WA_NOTIFY_ENABLED);
        $autoSent = false;
        $deliveryMode = 'direct_wa_link';
        $httpStatus = 0;

        if ($enabled) {
            try {
                // 1) Optional dedicated WhatsApp automation bridge webhook (n8n / Make / Evolution / GreenAPI / Twilio)
                $bridgeUrl = defined('ENG_SAYED_WA_WEBHOOK_URL') ? trim((string) ENG_SAYED_WA_WEBHOOK_URL) : '';
                if ($bridgeUrl !== '' && str_starts_with($bridgeUrl, 'https://')) {
                    $res = sc_eng_sayed_http_post_json($bridgeUrl, [
                        'event'            => 'eng_sayed_whatsapp_confirmation',
                        'recipient'        => 'Eng. Sayed',
                        'to'               => $waNumber,
                        'to_display'       => $waDisplay,
                        'message'          => $message,
                        'wa_url'           => $waUrl,
                        'lara_wa_url'      => $laraWaUrl,
                        'sent_at'          => gmdate('c'),
                        'record'           => $record,
                    ], [], 4);
                    $autoSent     = $res['ok'];
                    $httpStatus   = $res['status'];
                    $deliveryMode = $autoSent ? 'webhook_auto_sent' : 'webhook_failed_wa_link_ready';
                } elseif (
                    defined('ENG_SAYED_WA_CLOUD_ENABLED') && ENG_SAYED_WA_CLOUD_ENABLED
                    && defined('META_ACCESS_TOKEN') && META_ACCESS_TOKEN !== ''
                    && defined('META_WABA_PHONE_ID') && META_WABA_PHONE_ID !== ''
                ) {
                    // 2) Optional Meta WhatsApp Business Cloud API push via Authorization: Bearer
                    $graphVer = defined('META_GRAPH_VERSION') ? META_GRAPH_VERSION : 'v21.0';
                    $endpoint = 'https://graph.facebook.com/' . $graphVer . '/' . rawurlencode(META_WABA_PHONE_ID) . '/messages';
                    $tplName  = defined('ENG_SAYED_WA_CLOUD_TEMPLATE') ? trim((string) ENG_SAYED_WA_CLOUD_TEMPLATE) : '';
                    if ($tplName !== '') {
                        $bodyPayload = [
                            'messaging_product' => 'whatsapp',
                            'to'                => $waNumber,
                            'type'              => 'template',
                            'template'          => [
                                'name'       => $tplName,
                                'language'   => ['code' => 'en'],
                                'components' => [[
                                    'type'       => 'body',
                                    'parameters' => [[
                                        'type' => 'text',
                                        'text' => mb_substr(str_replace("\n", ' | ', $message), 0, 950, 'UTF-8'),
                                    ]],
                                ]],
                            ],
                        ];
                    } else {
                        $bodyPayload = [
                            'messaging_product' => 'whatsapp',
                            'to'                => $waNumber,
                            'type'              => 'text',
                            'text'              => ['preview_url' => false, 'body' => $message],
                        ];
                    }
                    $res = sc_eng_sayed_http_post_json(
                        $endpoint,
                        $bodyPayload,
                        ['Authorization: Bearer ' . META_ACCESS_TOKEN],
                        4
                    );
                    $autoSent     = $res['ok'];
                    $httpStatus   = $res['status'];
                    $deliveryMode = $autoSent ? 'waba_cloud_sent' : 'waba_cloud_failed_wa_link_ready';
                }
            } catch (Throwable $e) {
                error_log('Eng. Sayed WA dispatch HTTP warning: ' . $e->getMessage());
            }

            // 3) Durable JSONL audit log for Eng. Sayed confirmations
            try {
                $dir = defined('LEADS_STORAGE_DIR') ? LEADS_STORAGE_DIR : (dirname(__DIR__) . '/storage');
                if (!is_dir($dir)) {
                    @mkdir($dir, 0750, true);
                }
                if (is_dir($dir)) {
                    $logRow = [
                        'ts'              => gmdate('c'),
                        'to'              => $waNumber,
                        'to_display'      => $waDisplay,
                        'lara_to'         => $laraDigits,
                        'source'          => sc_eng_sayed_clean_field($record['source_label'] ?? $record['source'] ?? $record['channel'] ?? 'form', 64),
                        'ref'             => sc_eng_sayed_clean_field($record['booking_ref'] ?? $record['voucher_no'] ?? $record['linked_voucher_no'] ?? $record['event_id'] ?? $record['checkin_id'] ?? '', 64),
                        'guest_name'      => sc_eng_sayed_clean_field($record['guest_name'] ?? $record['name'] ?? '', 100),
                        'guest_phone'     => sc_eng_sayed_clean_field($record['guest_phone'] ?? $record['phone'] ?? '', 48),
                        'delivery_mode'   => $deliveryMode,
                        'auto_sent'       => $autoSent,
                        'http_status'     => $httpStatus,
                        'wa_url'          => $waUrl,
                        'lara_wa_url'     => $laraWaUrl,
                        'message'         => $message,
                    ];
                    @file_put_contents(
                        $dir . '/eng_sayed_wa_dispatches.jsonl',
                        json_encode($logRow, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n",
                        FILE_APPEND | LOCK_EX
                    );
                }
            } catch (Throwable $e) {
                error_log('Eng. Sayed WA log warning: ' . $e->getMessage());
            }

            // 4) Push ERP in-app alert to BOTH `eng.sayed` and `lara.care` in Stage 1 dual coexistence
            if (empty($record['skip_erp_notif'])) {
                try {
                    if (!function_exists('sc_erp_pdo') && is_file(__DIR__ . '/erp_db.php')) {
                        require_once __DIR__ . '/erp_db.php';
                    }
                    if (!function_exists('sc_erp_push_notification') && is_file(__DIR__ . '/erp_v3_extensions.php')) {
                        require_once __DIR__ . '/erp_v3_extensions.php';
                    }
                    $db = $pdo ?? (function_exists('sc_erp_pdo') ? sc_erp_pdo() : null);
                    if ($db instanceof PDO && function_exists('sc_erp_push_notification')) {
                        $ref     = sc_eng_sayed_clean_field($record['booking_ref'] ?? $record['voucher_no'] ?? $record['linked_voucher_no'] ?? $record['event_id'] ?? $record['checkin_id'] ?? 'LEAD', 48);
                        $src     = sc_eng_sayed_clean_field($record['source_label'] ?? $record['source'] ?? $record['channel'] ?? 'Lead/Booking', 48);
                        $gName   = sc_eng_sayed_clean_field($record['guest_name'] ?? $record['name'] ?? 'Guest', 80);
                        $summary = str_replace("\n", ' · ', mb_substr($message, 0, 320, 'UTF-8'));
                        $recipients = (!function_exists('sc_is_dual_stage') || sc_is_dual_stage())
                            ? ['eng.sayed', 'lara.care']
                            : ['lara.care'];
                        foreach ($recipients as $rcp) {
                            sc_erp_push_notification(
                                $db,
                                $rcp,
                                'ENG_SAYED_WA_CONFIRM',
                                $ref,
                                "📲 Confirm Booking Card ({$src}: {$gName})",
                                "📲 بطاقة تأكيد الحجز ({$src}: {$gName})",
                                $summary,
                                $summary
                            );
                        }
                    }
                } catch (Throwable $e) {
                    error_log('Eng. Sayed / Lara ERP notification warning: ' . $e->getMessage());
                }
            }
        }

        return [
            'ok'                    => true,
            'whatsapp_number'       => $waNumber,
            'whatsapp_display'      => $waDisplay,
            'lara_whatsapp_number'  => $laraDigits,
            'lara_whatsapp_display' => $laraDisplay,
            'message'               => $message,
            'card_text'             => $message,
            'wa_url'                => $waUrl,
            'lara_wa_url'           => $laraWaUrl,
            'auto_sent'             => $autoSent,
            'delivery_mode'         => $deliveryMode,
        ];
    }
}

if (!function_exists('sc_build_client_confirm_forward_summary')) {
    /**
     * Build a client-facing Reservation Summary + 1-click "Confirm & Forward to Lara WhatsApp (+20 10 3399 1525)" link.
     * Used across ALL channels (WhatsApp, Email, Instagram DM, Facebook Messenger, Website, and any future channel)
     * so clients verify every reservation detail first and forward the confirmed booking directly to Lara WhatsApp.
     *
     * @param array<string, mixed> $r
     * @return array{summary_text:string,confirm_text:string,forward_wa_url:string,lara_whatsapp_display:string}
     */
    function sc_build_client_confirm_forward_summary(array $r): array
    {
        $laraDigits  = defined('WHATSAPP_NUMBER') ? (preg_replace('/\D+/', '', (string) WHATSAPP_NUMBER) ?: '201033991525') : '201033991525';
        $laraDisplay = (defined('WHATSAPP_DISPLAY') && trim((string) WHATSAPP_DISPLAY) !== '') ? trim((string) WHATSAPP_DISPLAY) : '+20 10 3399 1525';

        $guest   = sc_eng_sayed_clean_field($r['guest_name'] ?? $r['name'] ?? '', 120);
        $phone   = sc_eng_sayed_clean_field($r['guest_phone'] ?? $r['phone'] ?? '', 48);
        $email   = sc_eng_sayed_clean_field($r['guest_email'] ?? $r['email'] ?? '', 140);
        $trip    = sc_eng_sayed_clean_field($r['trip_name'] ?? $r['trip'] ?? $r['booking_summary'] ?? $r['interest'] ?? '', 220);
        $date    = sc_eng_sayed_clean_field($r['trip_date'] ?? $r['arrival_date'] ?? $r['date'] ?? '', 40);
        $pax     = sc_eng_sayed_clean_field($r['pax_summary'] ?? $r['people'] ?? '', 80);
        $hotel   = sc_eng_sayed_clean_field($r['hotel_name'] ?? $r['hotel'] ?? '', 120);
        $room    = sc_eng_sayed_clean_field($r['room_no'] ?? $r['room_number'] ?? '', 40);
        $price   = sc_eng_sayed_clean_field($r['price_summary'] ?? $r['estimated_eur'] ?? '', 160);
        $gear    = sc_eng_sayed_clean_field($r['gear_summary'] ?? $r['equipment'] ?? '', 180);
        $notes   = sc_eng_sayed_clean_field($r['notes'] ?? '', 240);
        $channel = sc_eng_sayed_clean_field($r['channel'] ?? $r['source_label'] ?? 'Direct', 48);
        $ref     = sc_eng_sayed_clean_field($r['booking_ref'] ?? $r['event_id'] ?? '', 48);

        $build = static function (string $header) use ($guest, $phone, $email, $trip, $date, $pax, $hotel, $room, $price, $gear, $notes, $channel, $ref): string {
            $lines = [$header];
            if ($ref !== '') {
                $lines[] = 'Ref: ' . $ref;
            }
            if ($guest !== '') {
                $lines[] = 'Guest: ' . $guest;
            }
            if ($phone !== '') {
                $lines[] = 'WhatsApp / Phone: ' . $phone;
            }
            if ($email !== '') {
                $lines[] = 'Email: ' . $email;
            }
            if ($trip !== '') {
                $lines[] = 'Trip / Package: ' . $trip;
            }
            if ($date !== '') {
                $lines[] = 'Date: ' . $date;
            }
            if ($pax !== '') {
                $lines[] = 'Guests (PAX): ' . $pax;
            }
            if ($hotel !== '') {
                $lines[] = 'Hotel: ' . $hotel . ($room !== '' ? ' (Room: ' . $room . ')' : ' (Room TBC upon check-in)');
            }
            $lines[] = 'Pickup Time: Will be confirmed by our operations team before the trip';
            if ($gear !== '') {
                $lines[] = 'Diving / Gear: ' . $gear;
            }
            if ($price !== '') {
                $lines[] = 'Total Price: ' . $price;
            }
            if ($notes !== '') {
                $lines[] = 'Notes: ' . $notes;
            }
            $lines[] = 'Channel: ' . $channel;
            return implode("\n", $lines);
        };

        $summaryText  = $build('RESERVATION SUMMARY — SEA COLLEGE DIVE CLUB');
        $confirmText  = $build('CONFIRMED BOOKING — SEA COLLEGE DIVE CLUB');
        $forwardWaUrl = 'https://wa.me/' . $laraDigits . '?text=' . rawurlencode($confirmText);

        return [
            'summary_text'          => $summaryText,
            'confirm_text'          => $confirmText,
            'forward_wa_url'        => $forwardWaUrl,
            'lara_whatsapp_display' => $laraDisplay,
        ];
    }
}

if (!function_exists('sc_parse_structured_booking_card')) {
    /**
     * Extract structured booking fields from a client-forwarded `CONFIRMED BOOKING` or `RESERVATION SUMMARY` card.
     *
     * @return array<string, mixed>
     */
    function sc_parse_structured_booking_card(string $text): array
    {
        $out = [];
        $patterns = [
            'booking_ref'         => '/^(?:Ref|Booking(?:\s+Ref)?)\s*:\s*(.+)$/imu',
            'guest_name'          => '/^(?:Guest(?:\s+Name)?|Name)\s*:\s*(.+)$/imu',
            'guest_phone'         => '/^(?:WhatsApp(?:\s*\/\s*Phone)?|Phone)\s*:\s*(.+)$/imu',
            'guest_email'         => '/^Email\s*:\s*(.+)$/imu',
            'trip_name'           => '/^(?:Trip(?:\s*\/\s*Package)?|Package|Booking)\s*:\s*(.+)$/imu',
            'trip_date'           => '/^Date\s*:\s*(.+)$/imu',
            'pax_summary'         => '/^(?:Guests(?:\s*\(PAX\))?|PAX|Divers)\s*:\s*(.+)$/imu',
            'hotel_name'          => '/^Hotel\s*:\s*(.+)$/imu',
            'room_no'             => '/^Room(?:\s+Number)?\s*:\s*(.+)$/imu',
            'payment_instruction' => '/^(?:Total\s+Price|Amount|Price|Total)\s*:\s*(.+)$/imu',
            'gear_summary'        => '/^(?:Diving\s*\/\s*Gear|Equipment(?:\s+Size)?)\s*:\s*(.+)$/imu',
            'notes'               => '/^Notes\s*:\s*(.+)$/imu',
        ];
        foreach ($patterns as $k => $rx) {
            if (preg_match($rx, $text, $m)) {
                $val = trim($m[1]);
                if ($val !== '' && $val !== '—' && $val !== '-') {
                    $out[$k] = $val;
                }
            }
        }
        if (!empty($out['hotel_name']) && preg_match('/^(.+?)\s*\(\s*Room\s*:\s*([^)]+)\)\s*$/iu', (string) $out['hotel_name'], $hm)) {
            $out['hotel_name'] = trim($hm[1]);
            if (empty($out['room_no'])) {
                $out['room_no'] = trim($hm[2]);
            }
        }
        if (!empty($out['pax_summary']) && preg_match('/\b(\d{1,2})\b/', (string) $out['pax_summary'], $pm)) {
            $out['people'] = max(1, (int) $pm[1]);
        }
        if (!empty($out['payment_instruction']) && preg_match('/(?:€|EUR\s*)(\d+(?:[.,]\d+)?)/iu', (string) $out['payment_instruction'], $em)) {
            $out['estimated_eur'] = (float) str_replace(',', '.', $em[1]);
        }
        return $out;
    }
}

if (!function_exists('sc_detect_client_booking_confirmation')) {
    /**
     * Detect whether an inbound client message across ANY channel is a genuine client-verified confirmed booking.
     * Guards against:
     *   - Internal Sea College staff/admin numbers forwarding/testing cards (prevents nested card loops)
     *   - Past-trip / billing / receipt / "I don't see a reservation number" messages with no real booking details
     *
     * @param array<int, array{role:string,text:string}> $history
     * @param array<string, mixed>                       $bookingDetails
     * @param array<string, mixed>                       $senderMeta
     * @return array{is_confirmed:bool,is_forwarded_card:bool,reason:string,parsed_fields:array<string,mixed>}
     */
    function sc_detect_client_booking_confirmation(
        string $guestMessage,
        string $laraReply = '',
        array $history = [],
        string $bookingStage = '',
        array $bookingDetails = [],
        array $senderMeta = []
    ): array {
        $msg = trim($guestMessage);
        if ($msg === '') {
            return ['is_confirmed' => false, 'is_forwarded_card' => false, 'reason' => 'empty', 'parsed_fields' => []];
        }

        // 0) Guard: ignore internal Sea College staff/admin echoes or forwarded branded cards to prevent nested loops
        $senderDigits = preg_replace('/\D+/', '', (string) ($senderMeta['phone'] ?? $senderMeta['sender_id'] ?? ''));
        $senderName   = strtolower(trim((string) ($senderMeta['guest_name'] ?? '')));
        $staffPhones  = ['201006145500', '201033991525', '201114567886'];
        if (($senderDigits !== '' && in_array($senderDigits, $staffPhones, true)) || str_contains($senderName, 'sea college')) {
            return ['is_confirmed' => false, 'is_forwarded_card' => false, 'reason' => 'internal_staff_ignored', 'parsed_fields' => []];
        }
        if (preg_match('/SEA\s+COLLEGE\s+DIVE\s+CLUB\s*[·\-]\s*PADI\s*5/iu', $msg) && preg_match('/Booking\s+dm_/iu', $msg)) {
            return ['is_confirmed' => false, 'is_forwarded_card' => false, 'reason' => 'nested_internal_card_ignored', 'parsed_fields' => []];
        }

        // 0b) Guard: NEVER treat post-trip refunds, payment settlements, receipts, logbooks, or photo follow-ups as a new confirmed reservation
        $isPostTripOrBilling = (bool) preg_match(
            '/\b(?:refund|settle\s+the\s+final|initial\s+payment|was\s+charged|already\s+did|in\s+the\s+end\s+i\s+did|receipt|invoice|logbook|forgot\s+to\s+ask\s+about\s+the\s+photos|don\'t\s+see\s+any\s+reservation\s+number)\b/iu',
            $msg
        );
        if ($isPostTripOrBilling) {
            return ['is_confirmed' => false, 'is_forwarded_card' => false, 'reason' => 'post_trip_refund_or_billing_ignored', 'parsed_fields' => []];
        }

        $parsedCard = sc_parse_structured_booking_card($msg);
        $merged     = array_merge($parsedCard, array_filter($bookingDetails, static fn($v): bool => $v !== null && $v !== '' && $v !== 0));

        $tripNameStr = trim((string) ($merged['trip_name'] ?? ''));
        $tripDateStr = trim((string) ($merged['trip_date'] ?? ''));
        $hotelStr    = trim((string) ($merged['hotel_name'] ?? $merged['hotel'] ?? ''));
        $eurVal      = (float) ($merged['estimated_eur'] ?? $merged['total_eur'] ?? 0);

        // Reject past dates (must be today or an upcoming date)
        $isPastDate = false;
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $tripDateStr)) {
            $isPastDate = ($tripDateStr < gmdate('Y-m-d'));
        }
        if ($isPastDate) {
            return ['is_confirmed' => false, 'is_forwarded_card' => false, 'reason' => 'past_trip_date_ignored', 'parsed_fields' => $merged];
        }

        // Require FULL new-reservation details: trip_name + trip_date + (hotel OR price > 0)
        $hasFullDetails = ($tripNameStr !== '' && $tripDateStr !== '' && ($hotelStr !== '' || $eurVal > 0));

        // 1) Client forwarded/sent the structured Sea College confirmation or summary card with full details
        $isForwardedCard = (bool) preg_match(
            '/(?:CONFIRMED\s+BOOKING\s*[—–\-]\s*SEA\s+COLLEGE|RESERVATION\s+SUMMARY\s*[—–\-]\s*SEA\s+COLLEGE|\[ref:\s*checkin_confirm\b)/iu',
            $msg
        );
        if ($isForwardedCard && $hasFullDetails) {
            return ['is_confirmed' => true, 'is_forwarded_card' => true, 'reason' => 'forwarded_confirmation_card', 'parsed_fields' => $merged];
        }

        // 2) AI explicitly tagged booking_stage = confirmed AND extracted FULL upcoming trip details
        if (strtolower(trim($bookingStage)) === 'confirmed' && $hasFullDetails) {
            return ['is_confirmed' => true, 'is_forwarded_card' => false, 'reason' => 'ai_booking_stage_confirmed', 'parsed_fields' => $merged];
        }

        // 3) Client explicitly confirmed right after Lara sent a Reservation Summary in recent history (extracting fields from Lara's summary)
        $lastSummaryText = '';
        foreach (array_reverse(array_slice($history, -6)) as $turn) {
            if (($turn['role'] ?? '') === 'lara') {
                $t = (string) ($turn['text'] ?? '');
                if (preg_match('/(?:RESERVATION\s+SUMMARY|CONFIRMED\s+BOOKING|Trip\s*\/\s*Package:|Guests\s*\(PAX\):|ملخص\s+الحجز|تفاصيل\s+الحجز|Сводка\s+бронирования|Riepilogo\s+prenotazione|Buchungsübersicht|Récapitulatif\s+de\s+réservation)/iu', $t)) {
                    $lastSummaryText = $t;
                    break;
                }
            }
        }
        if ($lastSummaryText !== '' && preg_match('/\b(?:confirm(?:ed|ing)?|yes\s*(?:please|all\s+correct|correct|confirmed)|all\s+correct|looks\s+good|book\s+it|أؤكد|مؤكد|نعم\s+صحيح|подтверждаю|confermo|bestätige|je\s+confirme|potwierdzam|confirmo)\b/iu', $msg)) {
            $fromHistory = sc_parse_structured_booking_card($lastSummaryText);
            $mergedHist  = array_merge($fromHistory, $merged);
            $hTrip = trim((string) ($mergedHist['trip_name'] ?? ''));
            $hDate = trim((string) ($mergedHist['trip_date'] ?? ''));
            $hHot  = trim((string) ($mergedHist['hotel_name'] ?? $mergedHist['hotel'] ?? ''));
            $hEur  = (float) ($mergedHist['estimated_eur'] ?? $mergedHist['total_eur'] ?? 0);
            $hPast = preg_match('/^\d{4}-\d{2}-\d{2}$/', $hDate) && ($hDate < gmdate('Y-m-d'));
            if ($hTrip !== '' && $hDate !== '' && !$hPast && ($hHot !== '' || $hEur > 0)) {
                return ['is_confirmed' => true, 'is_forwarded_card' => false, 'reason' => 'client_confirmed_after_summary', 'parsed_fields' => $mergedHist];
            }
        }

        return ['is_confirmed' => false, 'is_forwarded_card' => false, 'reason' => 'not_confirmed', 'parsed_fields' => $merged];
    }
}

if (!function_exists('sc_notify_reservation_team_from_channel')) {
    /**
     * Universal omnichannel reservation-team dispatcher (works in BOTH `lara_only` and `dual` modes).
     * Sends the full structured confirmed booking details to the reservation team via:
     *   1) Branded Sea College card + 1-click Lara WhatsApp URL (`sc_eng_sayed_dispatch_confirmation`)
     *   2) Optional direct Lara WhatsApp bridge webhook (`LARA_WA_WEBHOOK_URL`) if configured
     *   3) Reservation team email (`sc_send_reservation_notification` -> `LARA_RESERVATION_EMAIL` / `LEAD_NOTIFY_EMAIL`)
     *   4) ERP in-app alert (`CONFIRMED_BOOKING` -> `lara.care`, plus `eng.sayed` in `dual` mode)
     *   5) Persistent JSONL audit log (`storage/lara_confirmed_bookings.jsonl`)
     *
     * @param array<string, mixed> $booking
     * @return array{ok:bool,card_text:string,lara_wa_url:string,email_sent:bool,erp_pushed:bool,wa_bridge_sent:bool}
     */
    function sc_notify_reservation_team_from_channel(array $booking, ?PDO $pdo = null): array
    {
        $dispatch  = sc_eng_sayed_dispatch_confirmation($booking + ['skip_erp_notif' => true], $pdo);
        $cardText  = (string) ($dispatch['card_text'] ?? '');
        $laraWaUrl = (string) ($dispatch['lara_wa_url'] ?? '');

        $channel   = sc_eng_sayed_clean_field($booking['source_label'] ?? $booking['channel'] ?? 'Omnichannel', 64);
        $guest     = sc_eng_sayed_clean_field($booking['guest_name'] ?? $booking['name'] ?? 'Guest', 120);
        $date      = sc_eng_sayed_clean_field($booking['trip_date'] ?? $booking['date'] ?? '', 32);
        $ref       = sc_eng_sayed_clean_field($booking['booking_ref'] ?? $booking['event_id'] ?? ('RES-' . gmdate('Ymd-His')), 60);
        $guestMsg  = trim((string) ($booking['guest_message'] ?? $booking['message'] ?? ''));
        $replyTo   = sc_eng_sayed_clean_field($booking['guest_email'] ?? $booking['email'] ?? '', 140);

        // 1) Persistent audit log (always works in lara_only & dual)
        try {
            $dir = defined('STORAGE_DIR') ? STORAGE_DIR : (dirname(__DIR__) . '/storage');
            if (is_dir($dir) || @mkdir($dir, 0750, true)) {
                @file_put_contents(
                    $dir . '/lara_confirmed_bookings.jsonl',
                    json_encode([
                        'ts'          => gmdate('c'),
                        'ref'         => $ref,
                        'channel'     => $channel,
                        'guest'       => $guest,
                        'phone'       => sc_eng_sayed_clean_field($booking['guest_phone'] ?? $booking['phone'] ?? '', 48),
                        'email'       => $replyTo,
                        'trip_name'   => sc_eng_sayed_clean_field($booking['trip_name'] ?? '', 220),
                        'date'        => $date,
                        'hotel'       => sc_eng_sayed_clean_field($booking['hotel_name'] ?? $booking['hotel'] ?? '', 120),
                        'total_eur'   => (float) ($booking['estimated_eur'] ?? $booking['total_eur'] ?? 0),
                        'card_text'   => $cardText,
                        'lara_wa_url' => $laraWaUrl,
                        'guest_text'  => mb_substr($guestMsg, 0, 1000, 'UTF-8'),
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n",
                    FILE_APPEND | LOCK_EX
                );
            }
        } catch (Throwable $e) {
            error_log('Lara confirmed booking log warning: ' . $e->getMessage());
        }

        // 2) Optional direct Lara WhatsApp HTTPS bridge (`LARA_WA_WEBHOOK_URL`) -> sends straight into Lara WhatsApp (+20 10 3399 1525)
        $waBridgeSent = false;
        $laraBridge   = defined('LARA_WA_WEBHOOK_URL') ? trim((string) LARA_WA_WEBHOOK_URL) : (function_exists('sc_env') ? trim((string) sc_env('LARA_WA_WEBHOOK_URL', '')) : '');
        if ($laraBridge !== '' && str_starts_with($laraBridge, 'https://')) {
            try {
                $brRes = sc_eng_sayed_http_post_json($laraBridge, [
                    'event'       => 'lara_confirmed_booking',
                    'to'          => (string) ($dispatch['lara_whatsapp_number'] ?? '201033991525'),
                    'ref'         => $ref,
                    'channel'     => $channel,
                    'message'     => $cardText,
                    'lara_wa_url' => $laraWaUrl,
                    'booking'     => $booking,
                    'sent_at'     => gmdate('c'),
                ], [], 4);
                $waBridgeSent = !empty($brRes['ok']);
            } catch (Throwable $e) {
                error_log('Lara WA bridge dispatch warning: ' . $e->getMessage());
            }
        }

        // 3) Push ERP in-app notification to reservation desk (`lara.care`, plus `eng.sayed` in dual mode)
        $erpPushed = false;
        if (empty($booking['skip_erp_notif'])) {
            try {
                if (!function_exists('sc_erp_pdo') && is_file(__DIR__ . '/erp_db.php')) {
                    require_once __DIR__ . '/erp_db.php';
                }
                if (!function_exists('sc_erp_push_notification') && is_file(__DIR__ . '/erp_v3_extensions.php')) {
                    require_once __DIR__ . '/erp_v3_extensions.php';
                }
                $db = $pdo ?? (function_exists('sc_erp_pdo') ? sc_erp_pdo() : null);
                if ($db instanceof PDO && function_exists('sc_erp_push_notification')) {
                    $summary = str_replace("\n", ' · ', mb_substr($cardText !== '' ? $cardText : $guestMsg, 0, 360, 'UTF-8'));
                    $recipients = (function_exists('sc_is_dual_stage') && sc_is_dual_stage())
                        ? ['lara.care', 'eng.sayed']
                        : ['lara.care'];
                    foreach ($recipients as $rcp) {
                        sc_erp_push_notification(
                            $db,
                            $rcp,
                            'CONFIRMED_BOOKING',
                            $ref,
                            "✅ Confirmed Booking ({$channel}: {$guest})",
                            "✅ حجز مؤكد ({$channel}: {$guest})",
                            $summary,
                            $summary
                        );
                    }
                    $erpPushed = true;
                }
            } catch (Throwable $e) {
                error_log('Lara confirmed booking ERP push warning: ' . $e->getMessage());
            }
        }

        // 4) Email the full structured reservation details to the reservation team
        $emailSent = false;
        if (empty($booking['skip_email'])) {
            try {
                if (!function_exists('sc_send_reservation_notification') && is_file(__DIR__ . '/lead_lib.php')) {
                    require_once __DIR__ . '/lead_lib.php';
                }
                if (function_exists('sc_send_reservation_notification')) {
                    $subj = 'CONFIRMED BOOKING [' . $channel . '] — ' . $guest . ($date !== '' ? ' (' . $date . ')' : '');
                    $body = "Confirmed booking received via {$channel}.\n\n"
                        . $cardText
                        . ($guestMsg !== '' ? "\n\n--- Client Confirmation Message ---\n" . mb_substr($guestMsg, 0, 1500, 'UTF-8') : '')
                        . "\n\n1-Click Forward to Lara WhatsApp (+20 10 3399 1525):\n" . $laraWaUrl . "\n";
                    $emailSent = sc_send_reservation_notification($subj, $body, $replyTo);
                }
            } catch (Throwable $e) {
                error_log('Lara confirmed booking email warning: ' . $e->getMessage());
            }
        }

        return [
            'ok'             => true,
            'card_text'      => $cardText,
            'lara_wa_url'    => $laraWaUrl,
            'email_sent'     => $emailSent,
            'erp_pushed'     => $erpPushed,
            'wa_bridge_sent' => $waBridgeSent,
        ];
    }
}

