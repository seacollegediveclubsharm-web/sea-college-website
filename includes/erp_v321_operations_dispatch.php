<?php
declare(strict_types=1);

/**
 * Sea College Dive Club ERP v3.21 — Unified Excel-Style Daily Operation, Boat Dispatch,
 * Transfer Cars (`OUT` Hotel->Jetty & `IN` Jetty->Hotel), Pickup Times, Diver Allocations & Equipment Loadout.
 *
 * Eliminates manual copy-paste from Reservations Excel into Operation Excel by unifying:
 *  1) Live Reservations (`reservations_fact`: BOAT/EXECUTOR, PICK time, OUT car, IN car, DIVE/DIVE2, NOTE)
 *  2) Official Per-Boat 20-Column Excel Sheet (`DATE | BOAT | DESTINATION`, rows, yellow totals, REST/INTRO/PAX summary)
 *  3) Divers on Boat (`boat_daily_diver_allocations` + Tank # + Photographer/Helper) -> Permanent (5th+) & Freelance (1st+) Ledgers
 *  4) Boat Equipment Checklist (`TANK | BCD | REG | MASK | SUIT | WEIGHTS | BELTS | W.BOX | O2 | FINS | LIFE J.`)
 *  5) Transfer Cars Dispatch (`OUT` to Jetty & `IN` to Hotel -> `S.C H.S`, `Hany Khadr`, `El-Arayshi` supplier ride tallies)
 *  6) Strict Cost RBAC (`sc_erp_can_view_trip_costs()`): zero supplier/diver/trip cost or online revenue leaks to Operation/Reservation desk roles.
 */

function sc_erp_ensure_v321_ops_schema(PDO $pdo): void
{
    static $initialized = [];
    $dbKey = spl_object_id($pdo);
    if (isset($initialized[$dbKey])) {
        return;
    }
    $initialized[$dbKey] = true;

    if (function_exists('sc_erp_ensure_v318_schema')) {
        sc_erp_ensure_v318_schema($pdo);
    }
    if (function_exists('sc_erp_ensure_v320_schema')) {
        sc_erp_ensure_v320_schema($pdo);
    }

    $addCols = static function (string $table, array $cols) use ($pdo): void {
        $existing = [];
        try {
            foreach ($pdo->query("PRAGMA table_info({$table})")->fetchAll() as $ci) {
                $existing[strtolower((string) $ci['name'])] = true;
            }
        } catch (Throwable $e) {
            return;
        }
        foreach ($cols as $col => $def) {
            if (!isset($existing[strtolower($col)])) {
                try {
                    $pdo->exec("ALTER TABLE {$table} ADD COLUMN {$col} {$def}");
                } catch (Throwable $e) {
                }
            }
        }
    };

    $addCols('reservations_fact', [
        'transfer_out_car'  => "TEXT NOT NULL DEFAULT ''",
        'transfer_in_car'   => "TEXT NOT NULL DEFAULT ''",
        'dives_1_pax'       => 'INTEGER NOT NULL DEFAULT -1',
        'dives_2_pax'       => 'INTEGER NOT NULL DEFAULT -1',
        'ops_note'          => "TEXT NOT NULL DEFAULT ''",
        'ops_dispatched_by' => "TEXT NOT NULL DEFAULT ''",
        'ops_dispatched_at' => "TEXT NOT NULL DEFAULT ''",
    ]);

    $addCols('boat_daily_diver_allocations', [
        'tank_number' => "TEXT NOT NULL DEFAULT ''",
    ]);

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS ops_boat_daily_headers (
            trip_date TEXT NOT NULL,
            boat_code TEXT NOT NULL,
            destination_code TEXT NOT NULL DEFAULT '',
            captain_name TEXT NOT NULL DEFAULT '',
            photographer_name TEXT NOT NULL DEFAULT '',
            helper_names TEXT NOT NULL DEFAULT '',
            tour_guides_pax INTEGER NOT NULL DEFAULT 0,
            eq_tanks INTEGER NOT NULL DEFAULT -1,
            eq_bcd INTEGER NOT NULL DEFAULT -1,
            eq_reg INTEGER NOT NULL DEFAULT -1,
            eq_mask INTEGER NOT NULL DEFAULT -1,
            eq_suit INTEGER NOT NULL DEFAULT -1,
            eq_weights INTEGER NOT NULL DEFAULT -1,
            eq_belts INTEGER NOT NULL DEFAULT -1,
            eq_wbox INTEGER NOT NULL DEFAULT -1,
            eq_o2_bar INTEGER NOT NULL DEFAULT 120,
            eq_fins INTEGER NOT NULL DEFAULT -1,
            eq_life_jackets INTEGER NOT NULL DEFAULT -1,
            sheet_notes TEXT NOT NULL DEFAULT '',
            updated_by TEXT NOT NULL DEFAULT 'SYSTEM',
            updated_at TEXT NOT NULL DEFAULT '',
            PRIMARY KEY (trip_date, boat_code)
        );
        CREATE INDEX IF NOT EXISTS idx_obdh_date ON ops_boat_daily_headers(trip_date);

        CREATE TABLE IF NOT EXISTS ops_transfer_vehicles (
            vehicle_code TEXT PRIMARY KEY,
            name_en TEXT NOT NULL,
            name_ar TEXT NOT NULL,
            vehicle_type TEXT NOT NULL DEFAULT 'HIACE_BUS',
            supplier_code TEXT NOT NULL DEFAULT 'AP_S_C_H_S',
            supplier_label_en TEXT NOT NULL DEFAULT 'Sea College HiAce (S.C H.S)',
            supplier_label_ar TEXT NOT NULL DEFAULT 'باص هاي اس السنتر (S.C H.S)',
            capacity_pax INTEGER NOT NULL DEFAULT 14,
            driver_name TEXT NOT NULL DEFAULT '',
            driver_phone TEXT NOT NULL DEFAULT '',
            plate_no TEXT NOT NULL DEFAULT '',
            default_car_slot TEXT NOT NULL DEFAULT '',
            is_active INTEGER NOT NULL DEFAULT 1,
            updated_by TEXT NOT NULL DEFAULT 'SYSTEM',
            updated_at TEXT NOT NULL DEFAULT ''
        );

        CREATE TABLE IF NOT EXISTS ops_daily_transfer_cars (
            trip_date TEXT NOT NULL,
            car_slot TEXT NOT NULL,
            vehicle_code TEXT NOT NULL DEFAULT '',
            driver_name TEXT NOT NULL DEFAULT '',
            driver_phone TEXT NOT NULL DEFAULT '',
            return_time TEXT NOT NULL DEFAULT '16:30',
            route_notes TEXT NOT NULL DEFAULT '',
            updated_by TEXT NOT NULL DEFAULT 'SYSTEM',
            updated_at TEXT NOT NULL DEFAULT '',
            PRIMARY KEY (trip_date, car_slot)
        );
        CREATE INDEX IF NOT EXISTS idx_odtc_date ON ops_daily_transfer_cars(trip_date);
        CREATE INDEX IF NOT EXISTS idx_rf_ops_date_exec ON reservations_fact(trip_date, executor);"
    );

    $vehCount = 0;
    try {
        $vehCount = (int) $pdo->query('SELECT COUNT(*) FROM ops_transfer_vehicles')->fetchColumn();
    } catch (Throwable $e) {
        $vehCount = 0;
    }

    if ($vehCount === 0) {
        $nowIso = gmdate('Y-m-d\TH:i:s\Z');
        $seedVehicles = [
            ['SC_HIACE_1',    'Sea College HiAce #1 (S.C H.S)',      'باص هاي اس السنتر ١ (S.C H.S)',        'HIACE',   'AP_S_C_H_S',    'Sea College HiAce (S.C H.S)',  'باص هاي اس السنتر (S.C H.S)', 14, 'Capt. Center HiAce', '', '', '1'],
            ['HANY_BUS_1',    'Hany Khadr Transfer Bus #1',          'باص هاني خضر ١ (TRANSFER)',            'HIACE',   'AP_HANY_KHADR', 'Hany Khadr Transfers',         'هاني خضر للترانسفير',         14, 'Hany Khadr #1',     '', '', '2'],
            ['HANY_BUS_2',    'Hany Khadr Transfer Bus #2',          'باص هاني خضر ٢ (TRANSFER)',            'HIACE',   'AP_HANY_KHADR', 'Hany Khadr Transfers',         'هاني خضر للترانسفير',         14, 'Hany Khadr #2',     '', '', '3'],
            ['HANY_COASTER',  'Hany Khadr Coaster (26 Seats)',       'كوستر هاني خضر (٢٦ راكب)',             'COASTER', 'AP_HANY_KHADR', 'Hany Khadr Transfers',         'هاني خضر للترانسفير',         26, 'Hany Coaster',      '', '', '4'],
            ['ARAYSHI_BUS_1', 'El-Arayshi Transfer Bus #1',          'باص العريشي ١ (TRANSFER)',             'HIACE',   'AP_EL_ARAYSHI', 'El-Arayshi Transfers',         'العريشي للترانسفير',          14, 'El-Arayshi #1',     '', '', '5'],
            ['ARAYSHI_BUS_2', 'El-Arayshi Transfer Bus #2',          'باص العريشي ٢ (TRANSFER)',             'HIACE',   'AP_EL_ARAYSHI', 'El-Arayshi Transfers',         'العريشي للترانسفير',          14, 'El-Arayshi #2',     '', '', '6'],
            ['PRIVATE_VIP',   'Private VIP Car / Limousine',         'سيارة خاصة VIP / ليموزين',             'SEDAN',   'AP_HANY_KHADR', 'Private Transfer',             'انتقال خاص VIP',              4,  '',                  '', '', 'PRIV'],
            ['DIRECT_WALKIN', 'Direct Hotel / Jetty Walk-In (No Bus)','حضور مباشر بدون باص (سيرين / السقالة)','WALKIN',  'SEA_COLLEGE',   'Direct Walk-In (No Transfer)', 'بدون سيارة انتقال',           99, '',                  '', '', 'WALK'],
        ];
        $insV = $pdo->prepare(
            'INSERT OR IGNORE INTO ops_transfer_vehicles
             (vehicle_code, name_en, name_ar, vehicle_type, supplier_code, supplier_label_en, supplier_label_ar,
              capacity_pax, driver_name, driver_phone, plate_no, default_car_slot, is_active, updated_by, updated_at)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,1,"SYSTEM",?)'
        );
        foreach ($seedVehicles as $sv) {
            $insV->execute([
                $sv[0], $sv[1], $sv[2], $sv[3], $sv[4], $sv[5], $sv[6],
                $sv[7], $sv[8], $sv[9], $sv[10], $sv[11], $nowIso,
            ]);
        }
    }
}

/**
 * Normalize compact pickup times (`7:30`, `7.30`, `07:30 AM`) into clean `HH:MM` format.
 */
function sc_erp_normalize_ops_pickup_time(string $raw): string
{
    $t = trim($raw);
    if ($t === '' || $t === '—' || $t === '-') {
        return '';
    }
    if (preg_match('/^(\d{1,2})\s*[:.]\s*(\d{2})/', $t, $m)) {
        $hh = max(0, min(23, (int) $m[1]));
        $mm = max(0, min(59, (int) $m[2]));
        return sprintf('%02d:%02d', $hh, $mm);
    }
    if (preg_match('/^(\d{1,2})(\d{2})$/', $t, $m)) {
        $hh = max(0, min(23, (int) $m[1]));
        $mm = max(0, min(59, (int) $m[2]));
        return sprintf('%02d:%02d', $hh, $mm);
    }
    return mb_substr($t, 0, 12, 'UTF-8');
}

/**
 * Normalize car slot code (`1`, `2`, `3`, `4`, `5`, `6`, `H.S`, `WALK`, `PRIV`, etc.).
 */
function sc_erp_normalize_ops_car_slot(string $raw): string
{
    $s = strtoupper(trim($raw));
    if ($s === '' || $s === '—' || $s === '-' || $s === 'NONE') {
        return '';
    }
    $s = (string) preg_replace('/^CAR\s*#?\s*/i', '', $s);
    $s = trim($s);
    if (in_array($s, ['HS', 'H.S', 'HIACE', 'S.C H.S', 'HS SEA COLLEGE', 'SEA COLLEGE HS', 'SC HS'], true)) {
        return 'H.S';
    }
    if (preg_match('/^H\.?S\.?\s*[-#]?\s*(\d+)$/i', $s, $m)) {
        return 'HS' . ((int) $m[1]);
    }
    return mb_substr($s, 0, 14, 'UTF-8');
}

/**
 * Suggest morning pickup time for a hotel based on `hotels_directory` + Sharm zone defaults matching real dispatch sheets.
 */
function sc_erp_suggest_ops_hotel_pickup_time(PDO $pdo, string $hotelName): string
{
    $hUp = strtoupper(trim($hotelName));
    if ($hUp === '' || $hUp === '—') {
        return '07:45';
    }
    // Exact operational pickup times seen in Sea College's real `15-Dec` & `3-Dec` Boat Sheets!
    $fastRules = [
        '07:30' => ['CYRENE', 'ISLAND', 'SIVA', 'SAVOY', 'SIERRA', 'GHAZALA', 'NOVOTEL', 'MOVENPICK', 'MOVINPICK', 'NAAMA', 'FAYROUZ', 'MARINA'],
        '07:40' => ['MAZAR', 'PROMENADE', 'PROMONAD', 'REHANA', 'RIHANA', 'CHARMILLION', 'CORAL SEA', 'JAZ BELVEDERE', 'BARON'],
        '07:45' => ['PARROTEL', 'PAROTEL', 'PAROTELL', 'ALBATROS AQUA', 'RIXOS', 'STEIGENBERGER', 'CLEOPATRA', 'NABQ', 'DOMINA', 'SULTAN'],
        '07:50' => ['DREAMS', 'DELTA SHARM', 'FARAANA', 'FARANA', 'REEF OASIS', 'MONTE CARLO', 'ALBATROS PALACE', 'LUXURY', 'SUNRISE', 'HADABA', 'IL MERCATO'],
        '08:00' => ['SHARM CLUB', 'LABRANDA', 'TOWER', 'CLUB REEF', 'IBEROSTAR', 'OLD MARKET', 'SETI SHARM'],
    ];
    foreach ($fastRules as $tm => $keywords) {
        foreach ($keywords as $kw) {
            if (str_contains($hUp, $kw)) {
                return $tm;
            }
        }
    }
    if (function_exists('sc_erp_autocorrect_hotel_name')) {
        try {
            $ac = sc_erp_autocorrect_hotel_name($pdo, $hotelName, false);
            $pw = trim((string) ($ac['pickup_window'] ?? ''));
            if (preg_match('/(\d{1,2}:\d{2})/', $pw, $m)) {
                return sc_erp_normalize_ops_pickup_time($m[1]);
            }
        } catch (Throwable $e) {
        }
    }
    return '07:45';
}

/**
 * Compact Excel trip label (`W.ISLAND`, `TIRAN`, `SHORE`, `PRIVATE`, `SHARING`, `SUBMARINE`, `GLASSBOAT`, `SAFARI`, etc.).
 */
function sc_erp_compact_ops_trip_label(array $row): string
{
    $trip = strtoupper(trim((string) ($row['trip_name'] ?? '')));
    $code = strtoupper(trim((string) ($row['unified_trip_code'] ?? '')));
    $blob = $trip . ' ' . $code;
    if (preg_match('/WHITE\s*ISLAN|W\.?\s*ISLAND|RAS\s*MO.*(BOAT|YACHT)/i', $blob)) {
        return 'W.ISLAND';
    }
    if (str_contains($blob, 'TIRAN')) {
        return 'TIRAN';
    }
    if (preg_match('/GLASS[\s_-]*(BOAT|BOTTOM)|GLASSBOAT/i', $blob)) {
        return 'GLASSBOAT';
    }
    if (preg_match('/SUB\s*MARIN|SEASCOPE/i', $blob)) {
        return 'SUBMARINE';
    }
    if (preg_match('/PARAS[A-Z]*L|PARAC[A-Z]*L|BANAN|TUB[EA]|WATER\s*SPORT|SPEE+D|ZOD[IAU]+[CK]+/i', $blob)) {
        return 'W.SPORTS';
    }
    if (preg_match('/\bSHORE\b|FANAR|BEACH|DSD-QUICK-REEF/i', $blob)) {
        return 'SHORE DIVE';
    }
    if (preg_match('/PRIVATE-(1-5|6-10|11-20)|\bPRIVATE\b|\bPRIVET\b/i', $blob) && !str_contains($blob, 'MOTO')) {
        return 'PRIVATE';
    }
    if (preg_match('/\bSHARING\b|^SHARE-/i', $blob)) {
        return 'SHARING';
    }
    if (preg_match('/O\.?W\.?[CD]|\bOWD\b|OPEN\s*WATER/i', $blob) && !str_contains($blob, 'ADV')) {
        return 'O.W.C';
    }
    if (preg_match('/A\.?O\.?W\.?[CD]|\bAOWD\b|ADVANCED/i', $blob)) {
        return 'A.O.W.C';
    }
    if (preg_match('/SAFARI|QUAD|MOTO|BUGGY/i', $blob)) {
        return 'SAFARI';
    }
    if (preg_match('/CANYON|DAHAB|BLUE\s*HOLE/i', $blob)) {
        return 'CANYON/DAHAB';
    }
    if (str_contains($blob, 'CAIRO')) {
        return 'CAIRO';
    }
    if (str_contains($blob, 'LUXOR')) {
        return 'LUXOR';
    }
    if (str_contains($blob, 'DOLPHIN')) {
        return 'DOLPHIN';
    }
    return $trip !== '' ? mb_substr($trip, 0, 18, 'UTF-8') : 'TRIP';
}

/**
 * Infer default Boat `DESTINATION` banner (`RAS.W`, `TIRAN`, `SHORE`, `SAFARI`, `EXCURSION`, etc.) when not explicitly saved.
 *
 * @param list<array<string,mixed>> $rows
 */
function sc_erp_infer_boat_destination_code(string $boatCode, array $rows): string
{
    $bUp = strtoupper(trim($boatCode));
    if (in_array($bUp, ['FANAR', 'BEACH'], true)) {
        return 'SHORE';
    }
    if (in_array($bUp, ['BAKAR', 'HORSE'], true)) {
        return 'SAFARI';
    }
    if (in_array($bUp, ['A.SAAD', 'ONE TOURS', 'LUXOR TOURS', 'SUBMARINE', 'UNITED SUBMARINE', 'DOLPHIN', 'SHARMINA', 'DINNER CRUISE'], true)) {
        return 'EXCURSION';
    }
    $tiranCnt = 0;
    $rasCnt   = 0;
    foreach ($rows as $r) {
        $ts = strtoupper((string) ($r['trip_short'] ?? $r['trip_name'] ?? ''));
        if (str_contains($ts, 'TIRAN')) {
            $tiranCnt++;
        } elseif (str_contains($ts, 'ISLAND') || str_contains($ts, 'RAS')) {
            $rasCnt++;
        }
    }
    if ($tiranCnt > 0 && $tiranCnt >= $rasCnt) {
        return 'TIRAN';
    }
    return 'RAS.W';
}

/**
 * Split certified `dives_pax` into Excel columns `DIVE` (1-dive pax) and `DIVE2` (2-dive pax).
 *
 * @return array{0:int, 1:int}
 */
function sc_erp_resolve_dive1_dive2_split(array $r): array
{
    $d1Raw = isset($r['dives_1_pax']) ? (int) $r['dives_1_pax'] : -1;
    $d2Raw = isset($r['dives_2_pax']) ? (int) $r['dives_2_pax'] : -1;
    $totD  = max(0, (int) ($r['dives_pax'] ?? 0));

    if ($d1Raw >= 0 || $d2Raw >= 0) {
        return [max(0, $d1Raw), max(0, $d2Raw)];
    }
    if ($totD <= 0) {
        return [0, 0];
    }
    $blob = strtoupper((string) ($r['trip_name'] ?? '') . ' ' . (string) ($r['unified_trip_code'] ?? ''));
    if (preg_match('/\b1\s*DIVE\b|CHECK\s*DIVE|DIVE-1\b/i', $blob)) {
        return [$totD, 0];
    }
    // Standard Red Sea boat diving day is 2 dives (`DIVE2`)
    return [0, $totD];
}

/**
 * Return selectable Destinations catalog for the Boat Header Banner.
 *
 * @return list<array{code:string, label_en:string, label_ar:string}>
 */
function sc_erp_get_ops_destinations_catalog(): array
{
    return [
        ['code' => 'RAS.W',       'label_en' => 'RAS.W — Ras Mohammed & White Island', 'label_ar' => 'RAS.W — رأس محمد والجزيرة البيضاء'],
        ['code' => 'TIRAN',       'label_en' => 'TIRAN — Tiran Island Reefs',          'label_ar' => 'TIRAN — جزيرة وشعاب تيران'],
        ['code' => 'RAS.M',       'label_en' => 'RAS.M — Ras Mohammed National Park',  'label_ar' => 'RAS.M — محمية رأس محمد'],
        ['code' => 'LOCAL',       'label_en' => 'LOCAL — Local Dive Sites',            'label_ar' => 'LOCAL — مواقع غوص محلية'],
        ['code' => 'SHORE',       'label_en' => 'SHORE — Fanar / Beach House Reef',    'label_ar' => 'SHORE — شاطئ الفنار والشعاب الشاطئية'],
        ['code' => 'THISTLEGORM', 'label_en' => 'THISTLEGORM — Wreck Safari',          'label_ar' => 'THISTLEGORM — حطام سيسلجورم'],
        ['code' => 'DAHAB',       'label_en' => 'DAHAB — Canyon & Blue Hole',          'label_ar' => 'DAHAB — دهب والكانيون والبلو هول'],
        ['code' => 'SAFARI',      'label_en' => 'SAFARI — Desert Safari',              'label_ar' => 'SAFARI — سفاري الصحراء'],
        ['code' => 'EXCURSION',   'label_en' => 'EXCURSION — Out City / Marine',       'label_ar' => 'EXCURSION — رحلات خارجية وبحرية'],
    ];
}

/**
 * Return ordered list of Boats & Executors for rapid 1-click Boat allocation in Operation.
 *
 * @return list<array{code:string, label_en:string, label_ar:string, group:string}>
 */
function sc_erp_get_ops_boats_executors_catalog(PDO $pdo): array
{
    sc_erp_ensure_v321_ops_schema($pdo);
    $core = [
        ['code' => 'OCEANO',           'label_en' => 'M/Y OCEANO (OCHINO)',      'label_ar' => 'مركب أوشينو (OCEANO)',        'group' => 'FLEET_BOATS'],
        ['code' => 'NIZAR',            'label_en' => 'M/Y NIZAR',                'label_ar' => 'مركب نزار (NIZAR)',           'group' => 'FLEET_BOATS'],
        ['code' => 'OMAR 4',           'label_en' => 'M/Y OMAR 4',               'label_ar' => 'مركب عمر 4 (OMAR 4)',         'group' => 'FLEET_BOATS'],
        ['code' => 'SOHS',             'label_en' => 'M/Y SOHS',                 'label_ar' => 'مركب سحس (SOHS)',             'group' => 'FLEET_BOATS'],
        ['code' => 'OMAR 1',           'label_en' => 'M/Y OMAR 1',               'label_ar' => 'مركب عمر 1 (OMAR 1)',         'group' => 'FLEET_BOATS'],
        ['code' => 'YOUANA',           'label_en' => 'Speedboat YOUANA',         'label_ar' => 'لنش يوانا السريع (YOUANA)',    'group' => 'SPEED_SHORE'],
        ['code' => 'SHARM REEF',       'label_en' => 'Zodiac SHARM REEF',        'label_ar' => 'زودياك شرم ريف (SHARM REEF)', 'group' => 'SPEED_SHORE'],
        ['code' => 'FANAR',            'label_en' => 'FANAR Shore Dive Beach',   'label_ar' => 'شاطئ الفنار (FANAR)',         'group' => 'SPEED_SHORE'],
        ['code' => 'CYRENE',           'label_en' => 'CYRENE House Beach',       'label_ar' => 'شاطئ سيرين (CYRENE)',         'group' => 'SPEED_SHORE'],
        ['code' => 'REEMA 1',          'label_en' => 'Sharing Boat REEMA 1',     'label_ar' => 'مركب ريما 1 شيرنج (REEMA 1)', 'group' => 'SHARING_BOATS'],
        ['code' => 'C.PLEASURE',       'label_en' => 'Sharing Boat C.PLEASURE',  'label_ar' => 'مركب سي بليجر (C.PLEASURE)',  'group' => 'SHARING_BOATS'],
        ['code' => 'SPHINX',           'label_en' => 'Sharing Boat SPHINX',      'label_ar' => 'مركب سفنكس (SPHINX)',         'group' => 'SHARING_BOATS'],
        ['code' => 'ELNAHAS',          'label_en' => 'Sharing Boat ELNAHAS',     'label_ar' => 'مركب النحاس (ELNAHAS)',       'group' => 'SHARING_BOATS'],
        ['code' => 'KING MISHO',       'label_en' => 'Sharing Boat KING MISHO',  'label_ar' => 'مركب كينج ميشو (KING MISHO)', 'group' => 'SHARING_BOATS'],
        ['code' => 'MABROUKA',         'label_en' => 'Sharing Boat MABROUKA',    'label_ar' => 'مركب المبروكة (MABROUKA)',    'group' => 'SHARING_BOATS'],
        ['code' => 'BAKAR',            'label_en' => 'BAKAR (Desert Safari)',    'label_ar' => 'بكار سفاري (BAKAR)',          'group' => 'EXCURSIONS'],
        ['code' => 'A.SAAD',           'label_en' => 'A.SAAD (Canyon/Cairo)',    'label_ar' => 'أحمد سعد (A.SAAD)',           'group' => 'EXCURSIONS'],
        ['code' => 'SHARMINA',         'label_en' => 'SHARMINA (Watersports/GB)','label_ar' => 'شارمينا (SHARMINA)',          'group' => 'EXCURSIONS'],
        ['code' => 'UNITED SUBMARINE', 'label_en' => 'UNITED SUBMARINE',         'label_ar' => 'الغواصة الملكية (SUBMARINE)', 'group' => 'EXCURSIONS'],
        ['code' => 'DOLPHIN',          'label_en' => 'DOLPHIN Show & Swim',      'label_ar' => 'الدولفين (DOLPHIN)',          'group' => 'EXCURSIONS'],
        ['code' => 'DINNER CRUISE',    'label_en' => 'DINNER CRUISE Yacht',      'label_ar' => 'سهرة العشاء (DINNER CRUISE)', 'group' => 'EXCURSIONS'],
        ['code' => 'UNASSIGNED',       'label_en' => '⏳ Unassigned (Needs Boat)','label_ar' => '⏳ بانتظار التوزيع (بدون مركب)','group' => 'UNASSIGNED'],
    ];
    $seen = [];
    foreach ($core as $c) {
        $seen[$c['code']] = true;
    }
    try {
        $st = $pdo->query('SELECT display_name, is_external_supplier FROM executors_directory WHERE COALESCE(is_active, 1) = 1 ORDER BY id ASC');
        foreach (($st ? $st->fetchAll() : []) as $er) {
            $canon = function_exists('sc_erp_canonicalize_executor_key')
                ? sc_erp_canonicalize_executor_key((string) ($er['display_name'] ?? ''))
                : strtoupper(trim((string) ($er['display_name'] ?? '')));
            if ($canon === '' || $canon === 'SEA COLLEGE' || isset($seen[$canon])) {
                continue;
            }
            $seen[$canon] = true;
            $core[] = [
                'code'     => $canon,
                'label_en' => $canon,
                'label_ar' => $canon,
                'group'    => ((int) ($er['is_external_supplier'] ?? 0) === 1) ? 'EXCURSIONS' : 'SHARING_BOATS',
            ];
        }
    } catch (Throwable $e) {
    }
    return $core;
}

/**
 * Return Transfer Vehicles Directory (strictly omitting any cost fields).
 *
 * @return list<array<string,mixed>>
 */
function sc_erp_get_ops_transfer_vehicles(PDO $pdo): array
{
    sc_erp_ensure_v321_ops_schema($pdo);
    $out = [];
    try {
        $st = $pdo->query('SELECT vehicle_code, name_en, name_ar, vehicle_type, supplier_code, supplier_label_en, supplier_label_ar, capacity_pax, driver_name, driver_phone, plate_no, default_car_slot FROM ops_transfer_vehicles WHERE is_active = 1 ORDER BY CASE WHEN supplier_code = "AP_S_C_H_S" THEN 0 ELSE 1 END, default_car_slot ASC, vehicle_code ASC');
        foreach (($st ? $st->fetchAll() : []) as $r) {
            $out[] = [
                'vehicle_code'      => (string) $r['vehicle_code'],
                'name_en'           => (string) $r['name_en'],
                'name_ar'           => (string) $r['name_ar'],
                'vehicle_type'      => (string) $r['vehicle_type'],
                'supplier_code'     => (string) $r['supplier_code'],
                'supplier_label_en' => (string) $r['supplier_label_en'],
                'supplier_label_ar' => (string) $r['supplier_label_ar'],
                'capacity_pax'      => (int) $r['capacity_pax'],
                'driver_name'       => (string) $r['driver_name'],
                'driver_phone'      => (string) $r['driver_phone'],
                'plate_no'          => (string) $r['plate_no'],
                'default_car_slot'  => (string) $r['default_car_slot'],
            ];
        }
    } catch (Throwable $e) {
    }
    return $out;
}

/**
 * Build the complete Daily Unified Excel Operation & Transfer Dispatch Workspace for `$tripDate`.
 *
 * @param array<string,mixed> $user
 * @param list<string>        $perms
 * @return array<string,mixed>
 */
function sc_erp_build_daily_operations_workspace(PDO $pdo, string $tripDate, string $boatFilter, array $user, array $perms): array
{
    sc_erp_ensure_v321_ops_schema($pdo);
    $canSeeCost = sc_erp_can_view_trip_costs($user, $perms);
    $refToday   = gmdate('Y-m-d');

    if ($tripDate === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tripDate)) {
        // Pick today if active rows exist, otherwise nearest/latest operating date
        $tdCnt = (int) $pdo->query("SELECT COUNT(*) FROM reservations_fact WHERE trip_date = " . $pdo->quote($refToday) . " AND booking_state != 'CANCELLED'")->fetchColumn();
        if ($tdCnt > 0) {
            $tripDate = $refToday;
        } else {
            $latest = (string) ($pdo->query("SELECT trip_date FROM reservations_fact WHERE trip_date != '' AND booking_state != 'CANCELLED' ORDER BY CASE WHEN trip_date <= '2026-12-31' THEN 0 ELSE 1 END, trip_date DESC LIMIT 1")->fetchColumn() ?: '2026-11-28');
            $tripDate = $latest !== '' ? $latest : $refToday;
        }
    }

    $tsUnix         = strtotime($tripDate . ' 00:00:00 UTC') ?: time();
    $dateShortExcel = gmdate('j-M', $tsUnix);      // e.g. `15-Dec`
    $dateHeadExcel  = gmdate('j-M-y', $tsUnix);    // e.g. `15-Dec-26`
    $weekdayAr      = function_exists('sc_erp_arabic_weekday') ? sc_erp_arabic_weekday($tripDate) : '';

    // Prev / Next operating dates for 1-tap navigation
    $prevSt = $pdo->prepare("SELECT DISTINCT trip_date FROM reservations_fact WHERE trip_date < ? AND trip_date != '' AND booking_state != 'CANCELLED' ORDER BY trip_date DESC LIMIT 1");
    $prevSt->execute([$tripDate]);
    $prevDate = (string) ($prevSt->fetchColumn() ?: '');

    $nextSt = $pdo->prepare("SELECT DISTINCT trip_date FROM reservations_fact WHERE trip_date > ? AND trip_date != '' AND booking_state != 'CANCELLED' ORDER BY trip_date ASC LIMIT 1");
    $nextSt->execute([$tripDate]);
    $nextDate = (string) ($nextSt->fetchColumn() ?: '');

    // Load saved boat daily headers (`DESTINATION`, equipment overrides, photographer, helper, tour guides)
    $headersMap = [];
    $hdSt = $pdo->prepare('SELECT * FROM ops_boat_daily_headers WHERE trip_date = ?');
    $hdSt->execute([$tripDate]);
    foreach ($hdSt->fetchAll() as $hr) {
        $bCanon = function_exists('sc_erp_canonicalize_executor_key')
            ? sc_erp_canonicalize_executor_key((string) $hr['boat_code'])
            : strtoupper(trim((string) $hr['boat_code']));
        $headersMap[$bCanon] = $hr;
    }

    // Load divers directory + allocated divers + extra dives for `$tripDate`
    $diverMap = [];
    foreach ($pdo->query('SELECT * FROM divers_directory')->fetchAll() as $dv) {
        $diverMap[(string) $dv['diver_code']] = $dv;
    }

    $allocByBoat = [];
    $alSt = $pdo->prepare('SELECT * FROM boat_daily_diver_allocations WHERE trip_date = ? ORDER BY id ASC');
    $alSt->execute([$tripDate]);
    foreach ($alSt->fetchAll() as $al) {
        $bt = function_exists('sc_erp_canonicalize_executor_key')
            ? sc_erp_canonicalize_executor_key((string) $al['boat_code'])
            : strtoupper(trim((string) $al['boat_code']));
        $dc = (string) $al['diver_code'];
        $dv = $diverMap[$dc] ?? null;
        $aItem = [
            'id'                  => (int) $al['id'],
            'trip_date'           => $tripDate,
            'boat_code'           => $bt,
            'diver_code'          => $dc,
            'diver_name_ar'       => $dv ? (string) $dv['name_ar'] : $dc,
            'diver_name_en'       => $dv ? (string) $dv['name_en'] : $dc,
            'employment_type'     => (string) $al['employment_type'],
            'role_on_boat'        => (string) $al['role_on_boat'],
            'snk_guided_pax'      => (int) $al['snk_guided_pax'],
            'intro1_executed'     => (int) $al['intro1_executed'],
            'intro2_executed'     => (int) $al['intro2_executed'],
            'total_intro_units'   => (int) $al['total_intro_units'],
            'cert_dives_executed' => (int) $al['cert_dives_executed'],
            'free_intro_quota'    => (int) $al['free_intro_quota'],
            'paid_intro_units'    => (int) $al['paid_intro_units'],
            'tank_number'         => (string) ($al['tank_number'] ?? ''),
            'notes'               => (string) $al['notes'],
        ];
        if ($canSeeCost) {
            $aItem['intro_comm_egp']          = (float) $al['intro_comm_egp'];
            $aItem['daily_wage_egp']          = (float) $al['daily_wage_egp'];
            $aItem['cert_or_course_comm_egp'] = (float) $al['cert_or_course_comm_egp'];
            $aItem['other_adj_egp']           = (float) $al['other_adj_egp'];
            $aItem['paid_egp']                = (float) $al['paid_egp'];
            $aItem['line_total_egp']          = round(
                (float) $al['daily_wage_egp']
                + (float) $al['intro_comm_egp']
                + (float) $al['cert_or_course_comm_egp']
                + (float) $al['other_adj_egp'],
                2
            );
        }
        $allocByBoat[$bt][] = $aItem;
    }

    $extrasByBoat = [];
    $exSt = $pdo->prepare('SELECT * FROM boat_daily_extra_dives WHERE trip_date = ? ORDER BY id ASC');
    $exSt->execute([$tripDate]);
    foreach ($exSt->fetchAll() as $ed) {
        $bt = function_exists('sc_erp_canonicalize_executor_key')
            ? sc_erp_canonicalize_executor_key((string) $ed['boat_code'])
            : strtoupper(trim((string) $ed['boat_code']));
        $extrasByBoat[$bt][] = sc_erp_format_extra_dive_for_role($ed, $diverMap, $canSeeCost);
    }

    // Load all active reservations on `$tripDate`
    $sortExprSql = 'CASE WHEN COALESCE(sheet_sort_order, 0) > 0 THEN sheet_sort_order ELSE id * 10 END ASC, id ASC';
    $rSt = $pdo->prepare("SELECT * FROM reservations_fact WHERE trip_date = ? AND UPPER(COALESCE(booking_state, 'EXECUTED')) NOT LIKE 'CANCEL%' ORDER BY {$sortExprSql}");
    $rSt->execute([$tripDate]);
    $rawRows = $rSt->fetchAll();

    $boatBuckets = [];
    $allOpsRows  = [];

    $kpis = [
        'total_vouchers'        => 0,
        'total_pax'             => 0,
        'unassigned_boat_count' => 0,
        'missing_pickup_count'  => 0,
        'missing_out_car_count' => 0,
        'missing_in_car_count'  => 0,
        'active_boats_count'    => 0,
        'out_cars_used_count'   => 0,
        'in_cars_used_count'    => 0,
        'allocated_divers_count'=> 0,
        'extra_dives_count'     => 0,
    ];

    $ensureBoatBucket = static function (string $bCode) use (&$boatBuckets): void {
        if (!isset($boatBuckets[$bCode])) {
            $isUnassigned = in_array($bCode, ['UNASSIGNED', 'SEA COLLEGE'], true);
            $pal = function_exists('sc_erp_group_color_palette')
                ? sc_erp_group_color_palette($bCode)
                : ['color_hex' => '#06b6d4', 'color_light' => '#67e8f9', 'bg_rgba' => 'rgba(6,182,212,0.22)', 'border_rgba' => 'rgba(6,182,212,0.65)'];
            $boatBuckets[$bCode] = [
                'boat_code'          => $bCode,
                'boat_display'       => $bCode === 'SEA COLLEGE' ? 'SEA COLLEGE (Needs Specific Boat)' : $bCode,
                'is_unassigned_pool' => $isUnassigned,
                'color_hex'          => $isUnassigned ? '#f59e0b' : $pal['color_hex'],
                'color_light'        => $isUnassigned ? '#fde68a' : $pal['color_light'],
                'bg_rgba'            => $isUnassigned ? 'rgba(245, 158, 11, 0.22)' : $pal['bg_rgba'],
                'border_rgba'        => $isUnassigned ? 'rgba(245, 158, 11, 0.65)' : $pal['border_rgba'],
                'rows'               => [],
            ];
        }
    };

    foreach ($rawRows as $rr) {
        $fr = function_exists('sc_erp_format_sheet_row')
            ? sc_erp_format_sheet_row($rr, $refToday)
            : $rr;

        $rawExec = trim((string) ($rr['executor'] ?? ''));
        $rawVes  = trim((string) ($rr['vessel_code'] ?? ''));
        $bCanon  = function_exists('sc_erp_canonicalize_executor_key')
            ? sc_erp_canonicalize_executor_key($rawExec !== '' ? $rawExec : str_replace('_', ' ', $rawVes))
            : strtoupper($rawExec !== '' ? $rawExec : ($rawVes !== '' ? str_replace('_', ' ', $rawVes) : 'UNASSIGNED'));

        if ($boatFilter !== '' && $boatFilter !== 'ALL') {
            $bfCanon = function_exists('sc_erp_canonicalize_executor_key')
                ? sc_erp_canonicalize_executor_key($boatFilter)
                : strtoupper(trim($boatFilter));
            if ($bCanon !== $bfCanon) {
                continue;
            }
        }

        [$dive1Pax, $dive2Pax] = sc_erp_resolve_dive1_dive2_split($rr);
        $pickNorm  = sc_erp_normalize_ops_pickup_time((string) ($rr['pickup_time'] ?? ''));
        $pickSugg  = sc_erp_suggest_ops_hotel_pickup_time($pdo, (string) ($rr['hotel_name'] ?? ''));
        $outCar    = sc_erp_normalize_ops_car_slot((string) ($rr['transfer_out_car'] ?? ''));
        $inCar     = sc_erp_normalize_ops_car_slot((string) ($rr['transfer_in_car'] ?? ''));

        $opsNoteRaw = trim((string) ($rr['ops_note'] ?? ''));
        $humanNote  = function_exists('sc_erp_extract_clean_human_reservation_note')
            ? sc_erp_extract_clean_human_reservation_note($rr)
            : trim((string) ($rr['reservation_notes'] ?? ''));
        $attrSum    = trim((string) ($fr['trip_attributes_summary'] ?? ''));
        $noteDisp   = $opsNoteRaw !== '' ? $opsNoteRaw : ($humanNote !== '' ? $humanNote : $attrSum);

        $roomNo    = trim((string) ($rr['room_no'] ?? ''));
        $guestPh   = trim((string) ($rr['guest_phone'] ?? ''));
        $guestNm   = trim((string) ($rr['divers_names'] ?? ''));
        $roomExcel = $roomNo;
        if ($guestPh !== '' && !str_contains($roomExcel, $guestPh)) {
            $roomExcel = ($roomExcel !== '' ? $roomExcel . ' ' : '') . 'T:' . $guestPh;
        }
        if ($roomExcel === '' && $guestNm !== '') {
            $roomExcel = $guestNm;
        }

        $hasGearHighlight = ($noteDisp !== '') && (bool) preg_match('/شامل|مسك|ماسك|عده|عدة|MASK|EQUIP|GEAR|SUIT|COMPUTER|GOPRO|GO\s*PRO|VIP|PRIVATE|A\.?O\.?W|O\.?W\.?C/ui', $noteDisp);

        // Native currency rest amounts for accurate boat sheet `TOTAL REST` box
        $restLe  = round((float) ($rr['rest_egp'] ?? 0.0), 2);
        $restUsd = round((float) ($rr['rest_usd'] ?? 0.0), 2);
        $restEur = round((float) ($rr['rest_eur'] ?? 0.0), 2);
        $restGbp = round((float) ($rr['rest_gbp'] ?? 0.0), 2);
        $origRA  = round((float) ($rr['rest_amount'] ?? 0.0), 2);
        $origRC  = strtoupper(trim((string) ($rr['rest_currency'] ?? '')));
        if ($restLe <= 0.01 && $restUsd <= 0.01 && $restEur <= 0.01 && $restGbp <= 0.01 && $origRA > 0.01) {
            if ($origRC === 'EGP') {
                $restLe = $origRA;
            } elseif ($origRC === 'USD') {
                $restUsd = $origRA;
            } elseif ($origRC === 'EUR') {
                $restEur = $origRA;
            } elseif ($origRC === 'GBP') {
                $restGbp = $origRA;
            }
        }

        $guideSeller = trim((string) ($fr['is_b2b_booking'] ?? false ? ($fr['b2b_client_label'] ?? '') : ($fr['sales_display'] ?? $rr['sales_rep'] ?? 'CENTER')));
        if ($guideSeller === '') {
            $guideSeller = 'CENTER';
        }

        $opsRow = [
            'id'                    => (int) $rr['id'],
            'trip_date'             => $tripDate,
            'date_short'            => $dateShortExcel,
            'boat_code'             => $bCanon,
            'trip_short'            => sc_erp_compact_ops_trip_label($rr),
            'trip_name'             => (string) ($fr['trip_name'] ?? $rr['trip_name'] ?? ''),
            'voucher_no'            => (string) ($rr['voucher_no'] ?? ''),
            'hotel_name'            => (string) ($rr['hotel_name'] ?? ''),
            'room_no'               => $roomNo,
            'guest_name'            => $guestNm,
            'guest_phone'           => $guestPh,
            'room_excel_display'    => $roomExcel !== '' ? $roomExcel : '—',
            'adults'                => (int) ($rr['adults'] ?? 0),
            'children'              => (int) ($rr['children'] ?? 0),
            'infants'               => (int) ($rr['infants'] ?? 0),
            'total_pax'             => (int) ($rr['total_pax'] ?? ((int) ($rr['adults'] ?? 0) + (int) ($rr['children'] ?? 0) + (int) ($rr['infants'] ?? 0))),
            'pickup_time'           => $pickNorm,
            'suggested_pickup_time' => $pickSugg,
            'nat_short'             => (string) ($fr['nat_short'] ?? $rr['nationality'] ?? '—'),
            'snork_pax'             => (int) ($rr['snork_pax'] ?? 0),
            'intro1_pax'            => (int) ($rr['intro1_pax'] ?? 0),
            'intro2_pax'            => (int) ($rr['intro2_pax'] ?? 0),
            'dives_1_pax'           => $dive1Pax,
            'dives_2_pax'           => $dive2Pax,
            'dives_pax'             => $dive1Pax + $dive2Pax,
            'rest_display'          => (string) ($fr['rest_sheet_display'] ?? '—'),
            'rest_le'               => $restLe,
            'rest_usd'              => $restUsd,
            'rest_eur'              => $restEur,
            'rest_gbp'              => $restGbp,
            'guide_seller_display'  => $guideSeller,
            'is_b2b_booking'        => (bool) ($fr['is_b2b_booking'] ?? false),
            'transfer_out_car'      => $outCar,
            'transfer_in_car'       => $inCar,
            'note_display'          => $noteDisp,
            'has_gear_highlight'    => $hasGearHighlight,
            'ops_row_color'         => (string) ($rr['ops_row_color'] ?? ''),
            'boat_closed_flag'      => (int) ($rr['boat_closed_flag'] ?? 0),
            'ops_dispatched_by'     => (string) ($rr['ops_dispatched_by'] ?? ''),
        ];

        $ensureBoatBucket($bCanon);
        $boatBuckets[$bCanon]['rows'][] = $opsRow;
        $allOpsRows[] = $opsRow;

        $kpis['total_vouchers']++;
        $kpis['total_pax'] += $opsRow['total_pax'];
        if (in_array($bCanon, ['UNASSIGNED', 'SEA COLLEGE'], true)) {
            $kpis['unassigned_boat_count']++;
        }
        if ($pickNorm === '') {
            $kpis['missing_pickup_count']++;
        }
        if ($outCar === '') {
            $kpis['missing_out_car_count']++;
        }
        if ($inCar === '') {
            $kpis['missing_in_car_count']++;
        }
    }

    // Also ensure any boat that has saved headers, allocated divers, or extra dives on `$tripDate` appears even if 0 rows yet
    foreach (array_unique(array_map('strval', array_merge(array_keys($headersMap), array_keys($allocByBoat), array_keys($extrasByBoat)))) as $bExtra) {
        if ($boatFilter !== '' && $boatFilter !== 'ALL') {
            $bfCanon = function_exists('sc_erp_canonicalize_executor_key')
                ? sc_erp_canonicalize_executor_key($boatFilter)
                : strtoupper(trim($boatFilter));
            if ($bExtra !== $bfCanon) {
                continue;
            }
        }
        $ensureBoatBucket($bExtra);
    }

    // Finalize each Boat Sheet (`totals`, `destination_code`, `allocated_divers`, `extra_dives`, `equipment`)
    $boatOrderPriority = [
        'UNASSIGNED'  => 0,
        'SEA COLLEGE' => 1,
        'OCEANO'      => 2,
        'NIZAR'       => 3,
        'OMAR 4'      => 4,
        'SOHS'        => 5,
        'OMAR 1'      => 6,
        'YOUANA'      => 7,
        'SHARM REEF'  => 8,
        'FANAR'       => 9,
    ];

    $boatSheets = [];
    foreach ($boatBuckets as $bCodeKey => $bucket) {
        $bCode = (string) $bCodeKey;
        $rowsB = $bucket['rows'];
        // Sort rows on boat chronologically by pickup time then hotel then voucher
        usort($rowsB, static function (array $a, array $b): int {
            $pa = $a['pickup_time'] !== '' ? $a['pickup_time'] : '99:99';
            $pb = $b['pickup_time'] !== '' ? $b['pickup_time'] : '99:99';
            return strcmp($pa, $pb) ?: strcmp($a['hotel_name'], $b['hotel_name']) ?: ($a['id'] <=> $b['id']);
        });

        $hdRow = $headersMap[$bCode] ?? null;
        $dest  = ($hdRow && trim((string) $hdRow['destination_code']) !== '')
            ? strtoupper(trim((string) $hdRow['destination_code']))
            : sc_erp_infer_boat_destination_code($bCode, $rowsB);

        $adl = 0; $ch = 0; $inf = 0; $snk = 0; $i1 = 0; $i2 = 0; $d1 = 0; $d2 = 0;
        $rLe = 0.0; $rUsd = 0.0; $rEur = 0.0; $rGbp = 0.0;
        $maskNotesPax = 0;
        $fullGearNotesPax = 0;
        $natCounts = [];

        foreach ($rowsB as $rw) {
            $adl += $rw['adults'];
            $ch  += $rw['children'];
            $inf += $rw['infants'];
            $snk += $rw['snork_pax'];
            $i1  += $rw['intro1_pax'];
            $i2  += $rw['intro2_pax'];
            $d1  += $rw['dives_1_pax'];
            $d2  += $rw['dives_2_pax'];
            $rLe  = round($rLe + $rw['rest_le'], 2);
            $rUsd = round($rUsd + $rw['rest_usd'], 2);
            $rEur = round($rEur + $rw['rest_eur'], 2);
            $rGbp = round($rGbp + $rw['rest_gbp'], 2);

            $natKey = strtoupper(trim((string) ($rw['nat_short'] ?? '')));
            if ($natKey !== '' && $natKey !== '—') {
                $natCounts[$natKey] = ($natCounts[$natKey] ?? 0) + max(1, (int) $rw['total_pax']);
            }

            $nd = $rw['note_display'];
            if ($nd !== '') {
                if (preg_match('/شامل\s*عد[هة]|FULL\s*(EQUIP|GEAR)/ui', $nd)) {
                    $fullGearNotesPax += max(1, $rw['adults'] + $rw['children']);
                } elseif (preg_match('/مسك|ماسك|MASK/ui', $nd)) {
                    $maskNotesPax += max(1, $rw['adults'] + $rw['children']);
                }
            }
        }
        arsort($natCounts);

        $allocs = $allocByBoat[$bCode] ?? [];
        $extras = $extrasByBoat[$bCode] ?? [];
        $extraCount = 0;
        $extraIntroUnits = 0;
        foreach ($extras as $edItem) {
            $cnt = max(1, (int) ($edItem['extra_dives_count'] ?? 1));
            $extraCount += $cnt;
            $extraIntroUnits += (((string) ($edItem['extra_activity_type'] ?? '') === 'EXTRA_2_INTRO') ? 2 : 1) * $cnt;
        }

        $kpis['allocated_divers_count'] += count($allocs);
        $kpis['extra_dives_count']      += $extraCount;
        if (!$bucket['is_unassigned_pool'] && (count($rowsB) > 0 || count($allocs) > 0)) {
            $kpis['active_boats_count']++;
        }

        $tourGuidesPax   = $hdRow ? max(0, (int) $hdRow['tour_guides_pax']) : 0;
        $bookedIntroUnit = $i1 + (2 * $i2);
        $totalPaxGuests  = $adl + $ch + $inf;
        $totalOnBoat     = $totalPaxGuests + $tourGuidesPax;

        // Smart Equipment Loadout Recommendations (matching Photos 1 & 2: TANK, BCD, REG, MASK, SUIT, WEIGHTS, BELTS, W.BOX, O2, FINS, LIFE J)
        $diversStaffCnt  = max(1, count($allocs));
        $wetGuests       = $i1 + $i2 + $d1 + $d2;
        $recTanks        = max(0, $bookedIntroUnit + $extraIntroUnits + $d1 + (2 * $d2) + ($wetGuests > 0 ? max(2, $diversStaffCnt) : 0));
        $recBcd          = $wetGuests > 0 ? max(3, min($wetGuests, max(4, $diversStaffCnt + (int) ceil(($d1 + $d2) * 0.8)))) : 0;
        $recReg          = $recBcd;
        $recSuit         = $wetGuests + $fullGearNotesPax;
        $recMask         = max($wetGuests, $maskNotesPax + $fullGearNotesPax);
        $recFins         = max($wetGuests, $fullGearNotesPax + (int) ceil($maskNotesPax * 0.5));
        $recBelts        = $recBcd > 0 ? ($recBcd + 1) : 0;
        $recWeights      = $recBelts * 10; // e.g. 6 belts -> 60 kg just like Photo 1 & Photo 2!
        $recWbox         = $wetGuests > 0 ? 1 : 0;
        $recO2Bar        = 120;
        $recLifeJackets  = max($totalPaxGuests + 4, 20);

        $pickEq = static function (?array $hd, string $col, int $rec): int {
            if (!$hd || !isset($hd[$col])) {
                return $rec;
            }
            $v = (int) $hd[$col];
            return $v >= 0 ? $v : $rec;
        };

        $equipment = [
            'is_custom_saved' => ($hdRow !== null),
            'recommended'     => [
                'tanks'        => $recTanks,
                'bcd'          => $recBcd,
                'reg'          => $recReg,
                'mask'         => $recMask,
                'suit'         => $recSuit,
                'weights'      => $recWeights,
                'belts'        => $recBelts,
                'wbox'         => $recWbox,
                'o2_bar'       => $recO2Bar,
                'fins'         => $recFins,
                'life_jackets' => $recLifeJackets,
            ],
            'effective'       => [
                'tanks'        => $pickEq($hdRow, 'eq_tanks', $recTanks),
                'bcd'          => $pickEq($hdRow, 'eq_bcd', $recBcd),
                'reg'          => $pickEq($hdRow, 'eq_reg', $recReg),
                'mask'         => $pickEq($hdRow, 'eq_mask', $recMask),
                'suit'         => $pickEq($hdRow, 'eq_suit', $recSuit),
                'weights'      => $pickEq($hdRow, 'eq_weights', $recWeights),
                'belts'        => $pickEq($hdRow, 'eq_belts', $recBelts),
                'wbox'         => $pickEq($hdRow, 'eq_wbox', $recWbox),
                'o2_bar'       => $hdRow ? max(0, (int) $hdRow['eq_o2_bar']) : $recO2Bar,
                'fins'         => $pickEq($hdRow, 'eq_fins', $recFins),
                'life_jackets' => $pickEq($hdRow, 'eq_life_jackets', $recLifeJackets),
            ],
        ];

        $boatSheets[] = [
            'boat_code'          => $bCode,
            'boat_display'       => $bucket['boat_display'],
            'is_unassigned_pool' => $bucket['is_unassigned_pool'],
            'priority'           => $boatOrderPriority[$bCode] ?? 50,
            'color_hex'          => $bucket['color_hex'],
            'color_light'        => $bucket['color_light'],
            'bg_rgba'            => $bucket['bg_rgba'],
            'border_rgba'        => $bucket['border_rgba'],
            'trip_date'          => $tripDate,
            'date_head_excel'    => $dateHeadExcel,
            'destination_code'   => $dest,
            'header'             => [
                'captain_name'      => $hdRow ? (string) $hdRow['captain_name'] : '',
                'photographer_name' => $hdRow ? (string) $hdRow['photographer_name'] : '',
                'helper_names'      => $hdRow ? (string) $hdRow['helper_names'] : '',
                'tour_guides_pax'   => $tourGuidesPax,
                'sheet_notes'       => $hdRow ? (string) $hdRow['sheet_notes'] : '',
            ],
            'rows'               => $rowsB,
            'totals'             => [
                'vouchers_count'             => count($rowsB),
                'adl'                        => $adl,
                'ch'                         => $ch,
                'inf'                        => $inf,
                'guest_pax'                  => $totalPaxGuests,
                'tour_guides_pax'            => $tourGuidesPax,
                'total_pax_on_boat'          => $totalOnBoat,
                'snk'                        => $snk,
                'intro1'                     => $i1,
                'intro2'                     => $i2,
                'dive1'                      => $d1,
                'dive2'                      => $d2,
                'booked_intro_units'         => $bookedIntroUnit,
                'extra_dives_count'          => $extraCount,
                'extra_intro_units'          => $extraIntroUnits,
                'total_executed_intro_units' => $bookedIntroUnit + $extraIntroUnits,
                'rest_by_currency'           => [
                    'LE'  => $rLe,
                    'USD' => $rUsd,
                    'EUR' => $rEur,
                    'GBP' => $rGbp,
                ],
                'nat_breakdown'              => $natCounts,
            ],
            'allocated_divers'   => $allocs,
            'extra_dives'        => $extras,
            'equipment'          => $equipment,
        ];
    }

    usort($boatSheets, static function (array $a, array $b): int {
        if ($a['priority'] !== $b['priority']) {
            return $a['priority'] <=> $b['priority'];
        }
        return ($b['totals']['guest_pax'] <=> $a['totals']['guest_pax']) ?: strcmp($a['boat_code'], $b['boat_code']);
    });

    // Build Transfer Cars Dispatch (`OUT` Hotel->Jetty & `IN` Jetty->Hotel)
    if (function_exists('sc_erp_ensure_v323_schema')) {
        sc_erp_ensure_v323_schema($pdo);
    }
    $vehiclesList = sc_erp_get_ops_transfer_vehicles($pdo);
    $vehByCode    = [];
    $vehByDefSlot = [];
    foreach ($vehiclesList as $vh) {
        $vehByCode[$vh['vehicle_code']] = $vh;
        if ($vh['default_car_slot'] !== '' && !isset($vehByDefSlot[$vh['default_car_slot']])) {
            $vehByDefSlot[$vh['default_car_slot']] = $vh;
        }
    }

    $dailyCarsSaved = [];
    $dcSt = $pdo->prepare('SELECT * FROM ops_daily_transfer_cars WHERE trip_date = ? ORDER BY car_slot ASC');
    $dcSt->execute([$tripDate]);
    foreach ($dcSt->fetchAll() as $dc) {
        $dailyCarsSaved[sc_erp_normalize_ops_car_slot((string) $dc['car_slot'])] = $dc;
    }

    $resolveCarSlotMeta = static function (string $slot) use ($dailyCarsSaved, $vehByCode, $vehByDefSlot): array {
        if ($slot === '' || $slot === 'UNASSIGNED') {
            return [
                'car_slot'          => '',
                'car_short_en'      => 'Unassigned',
                'car_short_ar'      => 'بدون سيارة',
                'car_title_en'      => 'Unassigned Car',
                'car_title_ar'      => 'بدون سيارة محددة',
                'vehicle_code'      => '',
                'vehicle_name_en'   => 'Not Assigned Yet',
                'vehicle_name_ar'   => 'لم تُحدد السيارة بعد',
                'supplier_code'     => '',
                'supplier_label_en' => '',
                'supplier_label_ar' => '',
                'capacity_pax'      => 14,
                'driver_name'       => '',
                'driver_phone'      => '',
                'return_time'       => '16:30',
                'route_notes'       => '',
            ];
        }
        $saved = $dailyCarsSaved[$slot] ?? null;
        $vCode = $saved && $saved['vehicle_code'] !== '' ? (string) $saved['vehicle_code'] : '';
        $vh    = ($vCode !== '' && isset($vehByCode[$vCode]))
            ? $vehByCode[$vCode]
            : ($vehByDefSlot[$slot] ?? null);

        $fmtLabels = function_exists('sc_erp_format_ops_car_labels')
            ? sc_erp_format_ops_car_labels($slot)
            : [
                'short_en' => $slot,
                'short_ar' => $slot,
                'full_en'  => is_numeric($slot) ? "Car #{$slot}" : "Car {$slot}",
                'full_ar'  => is_numeric($slot) ? "سيارة رقم ({$slot})" : "سيارة ({$slot})",
            ];
        $isMainSc = ($slot === 'H.S' || $slot === '1');

        return [
            'car_slot'          => $slot,
            'car_short_en'      => $fmtLabels['short_en'],
            'car_short_ar'      => $fmtLabels['short_ar'],
            'car_title_en'      => $fmtLabels['full_en'],
            'car_title_ar'      => $fmtLabels['full_ar'],
            'vehicle_code'      => $vh ? $vh['vehicle_code'] : $vCode,
            'vehicle_name_en'   => $vh ? $vh['name_en'] : $fmtLabels['full_en'],
            'vehicle_name_ar'   => $vh ? $vh['name_ar'] : $fmtLabels['full_ar'],
            'supplier_code'     => $vh ? $vh['supplier_code'] : ($isMainSc ? 'AP_S_C_H_S' : 'AP_HANY_KHADR'),
            'supplier_label_en' => $vh ? $vh['supplier_label_en'] : ($isMainSc ? 'Sea College HiAce (S.C H.S)' : 'External Transfer'),
            'supplier_label_ar' => $vh ? $vh['supplier_label_ar'] : ($isMainSc ? 'باص هاي اس السنتر (S.C H.S)' : 'ترانسفير خارجي'),
            'capacity_pax'      => $vh ? (int) $vh['capacity_pax'] : 14,
            'driver_name'       => ($saved && $saved['driver_name'] !== '') ? (string) $saved['driver_name'] : ($vh ? $vh['driver_name'] : ''),
            'driver_phone'      => ($saved && $saved['driver_phone'] !== '') ? (string) $saved['driver_phone'] : ($vh ? $vh['driver_phone'] : ''),
            'return_time'       => ($saved && $saved['return_time'] !== '') ? (string) $saved['return_time'] : '16:30',
            'route_notes'       => $saved ? (string) $saved['route_notes'] : '',
        ];
    };

    $outBuckets = [];
    $inBuckets  = [];
    foreach ($allOpsRows as $rw) {
        $oKey = $rw['transfer_out_car'] !== '' ? $rw['transfer_out_car'] : 'UNASSIGNED';
        $iKey = $rw['transfer_in_car'] !== '' ? $rw['transfer_in_car'] : 'UNASSIGNED';
        $outBuckets[$oKey][] = $rw;
        $inBuckets[$iKey][]  = $rw;
    }

    $sortCarKeys = static function (array $keys): array {
        $keys = array_map('strval', $keys);
        usort($keys, static function (string $a, string $b): int {
            if ($a === 'UNASSIGNED') {
                return 1;
            }
            if ($b === 'UNASSIGNED') {
                return -1;
            }
            if (is_numeric($a) && is_numeric($b)) {
                return ((int) $a) <=> ((int) $b);
            }
            return strcmp($a, $b);
        });
        return $keys;
    };

    $outCarsList = [];
    $usedOutReal = 0;
    foreach ($sortCarKeys(array_keys($outBuckets)) as $oSlot) {
        $stops = $outBuckets[$oSlot];
        usort($stops, static function (array $a, array $b): int {
            $pa = $a['pickup_time'] !== '' ? $a['pickup_time'] : '99:99';
            $pb = $b['pickup_time'] !== '' ? $b['pickup_time'] : '99:99';
            return strcmp($pa, $pb) ?: strcmp($a['hotel_name'], $b['hotel_name']);
        });
        $meta = $resolveCarSlotMeta($oSlot === 'UNASSIGNED' ? '' : $oSlot);
        $paxSum = 0;
        $boatsMap = [];
        $hotelsSeen = [];
        $waLines = ["🚐 *SEA COLLEGE — OUT TO JETTY ({$meta['car_title_en']})*", "📅 Date: {$dateHeadExcel} ({$tripDate})"];
        if ($meta['vehicle_name_en'] !== '') {
            $waLines[] = "🚌 Vehicle: {$meta['vehicle_name_en']}" . ($meta['driver_name'] !== '' ? " • Driver: {$meta['driver_name']}" : '');
        }
        foreach ($stops as $stRow) {
            $paxSum += $stRow['total_pax'];
            $boatsMap[$stRow['boat_code']] = ($boatsMap[$stRow['boat_code']] ?? 0) + $stRow['total_pax'];
            if ($stRow['hotel_name'] !== '') {
                $hotelsSeen[$stRow['hotel_name']] = true;
            }
            $pk = $stRow['pickup_time'] !== '' ? $stRow['pickup_time'] : 'TBD';
            $waLines[] = "• {$pk} | {$stRow['hotel_name']} ({$stRow['room_excel_display']}) | {$stRow['total_pax']} PAX → Boat: {$stRow['boat_code']}";
        }
        $waLines[] = "👥 Total: {$paxSum} PAX";
        if ($oSlot !== 'UNASSIGNED' && $oSlot !== 'WALK') {
            $usedOutReal++;
        }
        $outCarsList[] = [
            'slot_key'       => $oSlot,
            'is_unassigned'  => ($oSlot === 'UNASSIGNED'),
            'meta'           => $meta,
            'vouchers_count' => count($stops),
            'total_pax'      => $paxSum,
            'is_over_cap'    => ($oSlot !== 'UNASSIGNED' && $oSlot !== 'WALK' && $paxSum > $meta['capacity_pax']),
            'boats_summary'  => $boatsMap,
            'hotels_list'    => array_keys($hotelsSeen),
            'stops'          => $stops,
            'whatsapp_text'  => implode("\n", $waLines),
        ];
    }

    $inCarsList = [];
    $usedInReal = 0;
    foreach ($sortCarKeys(array_keys($inBuckets)) as $iSlot) {
        $stops = $inBuckets[$iSlot];
        usort($stops, static function (array $a, array $b): int {
            return strcmp($a['boat_code'], $b['boat_code']) ?: strcmp($a['hotel_name'], $b['hotel_name']);
        });
        $meta = $resolveCarSlotMeta($iSlot === 'UNASSIGNED' ? '' : $iSlot);
        $paxSum = 0;
        $boatsMap = [];
        $hotelsSeen = [];
        $waLines = ["🌇 *SEA COLLEGE — RETURN TO HOTELS ({$meta['car_title_en']})*", "📅 Date: {$dateHeadExcel} • Return: {$meta['return_time']}"];
        if ($meta['vehicle_name_en'] !== '') {
            $waLines[] = "🚌 Vehicle: {$meta['vehicle_name_en']}" . ($meta['driver_name'] !== '' ? " • Driver: {$meta['driver_name']}" : '');
        }
        foreach ($stops as $stRow) {
            $paxSum += $stRow['total_pax'];
            $boatsMap[$stRow['boat_code']] = ($boatsMap[$stRow['boat_code']] ?? 0) + $stRow['total_pax'];
            if ($stRow['hotel_name'] !== '') {
                $hotelsSeen[$stRow['hotel_name']] = true;
            }
            $waLines[] = "• From {$stRow['boat_code']} → {$stRow['hotel_name']} ({$stRow['room_excel_display']}) | {$stRow['total_pax']} PAX";
        }
        $waLines[] = "👥 Total Returning: {$paxSum} PAX";
        if ($iSlot !== 'UNASSIGNED' && $iSlot !== 'WALK') {
            $usedInReal++;
        }
        $inCarsList[] = [
            'slot_key'       => $iSlot,
            'is_unassigned'  => ($iSlot === 'UNASSIGNED'),
            'meta'           => $meta,
            'vouchers_count' => count($stops),
            'total_pax'      => $paxSum,
            'is_over_cap'    => ($iSlot !== 'UNASSIGNED' && $iSlot !== 'WALK' && $paxSum > $meta['capacity_pax']),
            'boats_summary'  => $boatsMap,
            'hotels_list'    => array_keys($hotelsSeen),
            'stops'          => $stops,
            'whatsapp_text'  => implode("\n", $waLines),
        ];
    }

    $kpis['out_cars_used_count'] = $usedOutReal;
    $kpis['in_cars_used_count']  = $usedInReal;

    // Supplier `ذهاب / عودة` Transfer Tally (`S.C H.S`, `Hany Khadr`, `El-Arayshi`) — connects Operation directly to Accounting's TRANSFER & S.C H.S sheets!
    $supTally = [];
    foreach ($outCarsList as $oc) {
        if ($oc['is_unassigned'] || $oc['slot_key'] === 'WALK') {
            continue;
        }
        $sc = $oc['meta']['supplier_code'] ?: 'AP_HANY_KHADR';
        if (!isset($supTally[$sc])) {
            $supTally[$sc] = [
                'supplier_code'     => $sc,
                'supplier_label_en' => $oc['meta']['supplier_label_en'] ?: $sc,
                'supplier_label_ar' => $oc['meta']['supplier_label_ar'] ?: $sc,
                'out_rides_count'   => 0,
                'in_rides_count'    => 0,
                'out_pax'           => 0,
                'in_pax'            => 0,
                'car_slots'         => [],
            ];
        }
        $supTally[$sc]['out_rides_count']++;
        $supTally[$sc]['out_pax'] += $oc['total_pax'];
        $supTally[$sc]['car_slots'][$oc['slot_key']] = true;
    }
    foreach ($inCarsList as $ic) {
        if ($ic['is_unassigned'] || $ic['slot_key'] === 'WALK') {
            continue;
        }
        $sc = $ic['meta']['supplier_code'] ?: 'AP_HANY_KHADR';
        if (!isset($supTally[$sc])) {
            $supTally[$sc] = [
                'supplier_code'     => $sc,
                'supplier_label_en' => $ic['meta']['supplier_label_en'] ?: $sc,
                'supplier_label_ar' => $ic['meta']['supplier_label_ar'] ?: $sc,
                'out_rides_count'   => 0,
                'in_rides_count'    => 0,
                'out_pax'           => 0,
                'in_pax'            => 0,
                'car_slots'         => [],
            ];
        }
        $supTally[$sc]['in_rides_count']++;
        $supTally[$sc]['in_pax'] += $ic['total_pax'];
        $supTally[$sc]['car_slots'][$ic['slot_key']] = true;
    }
    $supTallyOut = [];
    foreach ($supTally as $stItem) {
        $stItem['car_slots'] = array_map('strval', array_keys($stItem['car_slots']));
        $supTallyOut[] = $stItem;
    }

    // Build daily car slot cards (`H.S` HS Sea College + `HS1..HS4` + `1..6` + any custom used slots)
    $activeSlots = ['H.S', 'HS1', 'HS2', 'HS3', '1', '2', '3', '4', '5', '6'];
    foreach (array_map('strval', array_keys($dailyCarsSaved)) as $svSlot) {
        if ($svSlot !== '' && !in_array($svSlot, $activeSlots, true)) {
            $activeSlots[] = $svSlot;
        }
    }
    foreach ($allOpsRows as $rw) {
        foreach ([(string) $rw['transfer_out_car'], (string) $rw['transfer_in_car']] as $cSl) {
            if ($cSl !== '' && !in_array($cSl, $activeSlots, true)) {
                $activeSlots[] = $cSl;
            }
        }
    }
    $dailyCarCards = [];
    foreach ($activeSlots as $sl) {
        $slStr = (string) $sl;
        $dailyCarCards[$slStr] = $resolveCarSlotMeta($slStr);
    }

    $carSlotsCatalog = ['H.S', 'HS1', 'HS2', 'HS3', 'HS4', 'HS5', 'HS6', '1', '2', '3', '4', '5', '6', '7', '8', 'PRIV', 'WALK'];
    foreach ($activeSlots as $slExtra) {
        $slExtraStr = (string) $slExtra;
        if ($slExtraStr !== '' && !in_array($slExtraStr, $carSlotsCatalog, true)) {
            $carSlotsCatalog[] = $slExtraStr;
        }
    }
    $carSlotsLabeled = [];
    foreach ($carSlotsCatalog as $cSlotCode) {
        $lb = function_exists('sc_erp_format_ops_car_labels')
            ? sc_erp_format_ops_car_labels($cSlotCode)
            : ['short_en' => $cSlotCode, 'short_ar' => $cSlotCode, 'full_en' => $cSlotCode, 'full_ar' => $cSlotCode];
        $carSlotsLabeled[] = [
            'code'     => $cSlotCode,
            'short_en' => $lb['short_en'],
            'short_ar' => $lb['short_ar'],
            'full_en'  => $lb['full_en'],
            'full_ar'  => $lb['full_ar'],
        ];
    }

    $dailySituationsSummary = function_exists('sc_erp_build_daily_situations_summary')
        ? sc_erp_build_daily_situations_summary(
            $pdo,
            $tripDate,
            $boatSheets,
            $allocByBoat,
            $extrasByBoat,
            $diverMap,
            $outCarsList,
            $inCarsList,
            $dailyCarCards,
            $canSeeCost
        )
        : [];

    return [
        'active_date'               => $tripDate,
        'prev_date'                 => $prevDate,
        'next_date'                 => $nextDate,
        'weekday_ar'                => $weekdayAr,
        'date_short_excel'          => $dateShortExcel,
        'date_head_excel'           => $dateHeadExcel,
        'dispatch_kpis'             => $kpis,
        'destinations_catalog'      => sc_erp_get_ops_destinations_catalog(),
        'boats_executors_catalog'   => sc_erp_get_ops_boats_executors_catalog($pdo),
        'car_slots_catalog'         => $carSlotsCatalog,
        'car_slots_labeled'         => $carSlotsLabeled,
        'boat_sheets'               => $boatSheets,
        'daily_situations_summary'  => $dailySituationsSummary,
        'transfer_vehicles'         => $vehiclesList,
        'transfer_dispatch'         => [
            'daily_cars'           => $dailyCarCards,
            'out_cars'             => $outCarsList,
            'in_cars'              => $inCarsList,
            'supplier_rides_tally' => $supTallyOut,
        ],
    ];
}

/**
 * Inline or Bulk Operation Dispatch Mutation on `reservations_fact`!
 * Updates `executor` (`vessel_code`), `pickup_time`, `transfer_out_car`, `transfer_in_car`,
 * `room_no`, `intro1_pax`, `intro2_pax`, `dives_1_pax`, `dives_2_pax`, `snork_pax`, and `ops_note`/`reservation_notes`.
 *
 * @param array<string,mixed> $in
 * @param array<string,mixed> $actorUser
 * @param list<string>        $actorPerms
 * @return array<string,mixed>
 */
function sc_erp_ops_dispatch_voucher_rows(PDO $pdo, array $in, array $actorUser, array $actorPerms = []): array
{
    sc_erp_ensure_v321_ops_schema($pdo);

    $ids = [];
    if (!empty($in['reservation_ids']) && is_array($in['reservation_ids'])) {
        foreach ($in['reservation_ids'] as $rawId) {
            $idInt = (int) $rawId;
            if ($idInt > 0) {
                $ids[$idInt] = $idInt;
            }
        }
    }
    $singleId = (int) ($in['reservation_id'] ?? $in['id'] ?? 0);
    if ($singleId > 0) {
        $ids[$singleId] = $singleId;
    }
    if (!$ids) {
        throw new InvalidArgumentException('Valid reservation_id or reservation_ids required.');
    }

    $actor = (string) ($actorUser['username'] ?? 'ops');
    $role  = (string) ($actorUser['role_code'] ?? 'OPERATION_AGENT');
    $now   = gmdate('Y-m-d\TH:i:s\Z');

    $setClauses = ['ops_dispatched_by = ?', 'ops_dispatched_at = ?'];
    $setArgs    = [$actor, $now];
    $changesMeta = [];

    if (array_key_exists('executor', $in) || array_key_exists('boat_code', $in)) {
        $rawBoat = trim((string) ($in['boat_code'] ?? $in['executor'] ?? ''));
        $canonBoat = ($rawBoat === '' || strtoupper($rawBoat) === 'UNASSIGNED')
            ? ''
            : (function_exists('sc_erp_canonicalize_executor_key') ? sc_erp_canonicalize_executor_key($rawBoat) : strtoupper($rawBoat));

        $vesselMap = [
            'OCEANO'     => 'OCEANO',
            'OMAR 4'     => 'OMAR_4',
            'NIZAR'      => 'NIZAR',
            'SOHS'       => 'SOHS',
            'OMAR 1'     => 'OMAR_1',
            'YOUANA'     => 'YOUANA',
            'SHARM REEF' => 'SHARM_REEB',
        ];
        $vesCode = $vesselMap[$canonBoat] ?? ($canonBoat !== '' ? str_replace(' ', '_', $canonBoat) : '');

        $setClauses[] = 'executor = ?';
        $setArgs[]    = $canonBoat;
        $setClauses[] = 'vessel_code = ?';
        $setArgs[]    = $vesCode;
        $changesMeta['boat_code'] = $canonBoat !== '' ? $canonBoat : 'UNASSIGNED';

        // Ensure custom boat/executor is registered in executors_directory for unified dropdowns & ledgers
        if ($canonBoat !== '' && !isset($vesselMap[$canonBoat])) {
            try {
                $pdo->prepare(
                    'INSERT OR IGNORE INTO executors_directory (executor_code, display_name, executor_type, linked_supplier_code, is_external_supplier, is_active, created_at)
                     VALUES (?, ?, "BOAT", "AP_EXTERNAL_BOATS", 1, 1, ?)'
                )->execute([preg_replace('/[^A-Z0-9_]/', '_', $canonBoat), $canonBoat, $now]);
            } catch (Throwable $e) {
            }
        }
    }

    $normalizedPickup = null;
    if (array_key_exists('pickup_time', $in)) {
        $normalizedPickup = sc_erp_normalize_ops_pickup_time((string) $in['pickup_time']);
        $setClauses[] = 'pickup_time = ?';
        $setArgs[]    = $normalizedPickup;
        $changesMeta['pickup_time'] = $normalizedPickup;
    }

    if (array_key_exists('transfer_out_car', $in)) {
        $outCar = sc_erp_normalize_ops_car_slot((string) $in['transfer_out_car']);
        $setClauses[] = 'transfer_out_car = ?';
        $setArgs[]    = $outCar;
        $changesMeta['transfer_out_car'] = $outCar;
    }

    if (array_key_exists('transfer_in_car', $in)) {
        $inCar = sc_erp_normalize_ops_car_slot((string) $in['transfer_in_car']);
        $setClauses[] = 'transfer_in_car = ?';
        $setArgs[]    = $inCar;
        $changesMeta['transfer_in_car'] = $inCar;
    }

    if (array_key_exists('room_no', $in)) {
        $rm = trim((string) $in['room_no']);
        $setClauses[] = 'room_no = ?';
        $setArgs[]    = $rm;
        $changesMeta['room_no'] = $rm;
    }

    if (array_key_exists('snork_pax', $in)) {
        $snk = max(0, (int) $in['snork_pax']);
        $setClauses[] = 'snork_pax = ?';
        $setArgs[]    = $snk;
        $changesMeta['snork_pax'] = $snk;
    }
    if (array_key_exists('intro1_pax', $in)) {
        $i1 = max(0, (int) $in['intro1_pax']);
        $setClauses[] = 'intro1_pax = ?';
        $setArgs[]    = $i1;
        $changesMeta['intro1_pax'] = $i1;
    }
    if (array_key_exists('intro2_pax', $in)) {
        $i2 = max(0, (int) $in['intro2_pax']);
        $setClauses[] = 'intro2_pax = ?';
        $setArgs[]    = $i2;
        $changesMeta['intro2_pax'] = $i2;
    }

    if (array_key_exists('dives_1_pax', $in) || array_key_exists('dives_2_pax', $in)) {
        // Fetch current row split when updating only one of DIVE or DIVE2 on single row
        $curRow = null;
        if (count($ids) === 1) {
            $cSt = $pdo->prepare('SELECT trip_name, unified_trip_code, dives_pax, dives_1_pax, dives_2_pax FROM reservations_fact WHERE id = ?');
            $cSt->execute([ reset($ids) ]);
            $curRow = $cSt->fetch() ?: null;
        }
        [$curD1, $curD2] = $curRow ? sc_erp_resolve_dive1_dive2_split($curRow) : [0, 0];
        $d1 = array_key_exists('dives_1_pax', $in) ? max(0, (int) $in['dives_1_pax']) : $curD1;
        $d2 = array_key_exists('dives_2_pax', $in) ? max(0, (int) $in['dives_2_pax']) : $curD2;
        $setClauses[] = 'dives_1_pax = ?';
        $setArgs[]    = $d1;
        $setClauses[] = 'dives_2_pax = ?';
        $setArgs[]    = $d2;
        $setClauses[] = 'dives_pax = ?';
        $setArgs[]    = ($d1 + $d2);
        $changesMeta['dives_1_pax'] = $d1;
        $changesMeta['dives_2_pax'] = $d2;
    }

    if (array_key_exists('ops_note', $in) || array_key_exists('note', $in)) {
        $nt = trim((string) ($in['ops_note'] ?? $in['note'] ?? ''));
        $setClauses[] = 'ops_note = ?';
        $setArgs[]    = $nt;
        $setClauses[] = 'reservation_notes = ?';
        $setArgs[]    = $nt;
        $changesMeta['ops_note'] = $nt;
    }

    $idPlaceholders = implode(',', array_fill(0, count($ids), '?'));
    $sql = 'UPDATE reservations_fact SET ' . implode(', ', $setClauses) . " WHERE id IN ({$idPlaceholders})";
    $pdo->prepare($sql)->execute(array_merge($setArgs, array_values($ids)));

    // Optional: Apply same pickup time (and/or OUT/IN car) to all bookings at the same Hotel on the same date!
    $hotelSyncedCount = 0;
    if (!empty($in['apply_same_hotel_today']) && count($ids) === 1 && $normalizedPickup !== null && $normalizedPickup !== '') {
        $hSt = $pdo->prepare('SELECT trip_date, hotel_name FROM reservations_fact WHERE id = ?');
        $hSt->execute([reset($ids)]);
        $hInfo = $hSt->fetch();
        if ($hInfo && trim((string) $hInfo['hotel_name']) !== '' && trim((string) $hInfo['trip_date']) !== '') {
            $syncSt = $pdo->prepare(
                "UPDATE reservations_fact
                 SET pickup_time = ?, ops_dispatched_by = ?, ops_dispatched_at = ?
                 WHERE trip_date = ? AND UPPER(TRIM(hotel_name)) = UPPER(TRIM(?)) AND UPPER(COALESCE(booking_state, 'EXECUTED')) NOT LIKE 'CANCEL%'"
            );
            $syncSt->execute([$normalizedPickup, $actor, $now, (string) $hInfo['trip_date'], (string) $hInfo['hotel_name']]);
            $hotelSyncedCount = (int) $syncSt->rowCount();
        }
    }

    $dateSt = $pdo->prepare("SELECT trip_date FROM reservations_fact WHERE id IN ({$idPlaceholders}) LIMIT 1");
    $dateSt->execute(array_values($ids));
    $affectedDate = (string) ($dateSt->fetchColumn() ?: ($in['trip_date'] ?? gmdate('Y-m-d')));

    if (function_exists('sc_erp_audit')) {
        sc_erp_audit($pdo, $actor, $role, 'OPS_DISPATCH_VOUCHER', 'RESERVATION_OPS', implode(',', $ids), array_merge($changesMeta, [
            'trip_date'          => $affectedDate,
            'hotel_synced_count' => $hotelSyncedCount,
        ]));
    }

    return [
        'ok'                  => true,
        'updated_ids'         => array_values($ids),
        'trip_date'           => $affectedDate,
        'hotel_synced_count'  => $hotelSyncedCount,
        'changes'             => $changesMeta,
    ];
}

/**
 * 1-Tap Auto-Fill Hotel Pickup Times for all bookings on `$tripDate` from Sharm Hotel Zones & Directory.
 *
 * @param array<string,mixed> $in
 * @param array<string,mixed> $actorUser
 * @return array<string,mixed>
 */
function sc_erp_ops_auto_fill_hotel_pickups(PDO $pdo, array $in, array $actorUser): array
{
    sc_erp_ensure_v321_ops_schema($pdo);
    $tripDate = trim((string) ($in['trip_date'] ?? ''));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tripDate)) {
        throw new InvalidArgumentException('Valid YYYY-MM-DD trip_date is required.');
    }
    $overwrite = !empty($in['overwrite_existing']);
    $actor     = (string) ($actorUser['username'] ?? 'ops');
    $role      = (string) ($actorUser['role_code'] ?? 'OPERATION_AGENT');
    $now       = gmdate('Y-m-d\TH:i:s\Z');

    $st = $pdo->prepare("SELECT id, hotel_name, pickup_time FROM reservations_fact WHERE trip_date = ? AND UPPER(COALESCE(booking_state, 'EXECUTED')) NOT LIKE 'CANCEL%'");
    $st->execute([$tripDate]);
    $upd = $pdo->prepare('UPDATE reservations_fact SET pickup_time = ?, ops_dispatched_by = ?, ops_dispatched_at = ? WHERE id = ?');

    $updatedCount = 0;
    foreach ($st->fetchAll() as $r) {
        $curPick = sc_erp_normalize_ops_pickup_time((string) ($r['pickup_time'] ?? ''));
        if ($curPick !== '' && !$overwrite) {
            continue;
        }
        $sugg = sc_erp_suggest_ops_hotel_pickup_time($pdo, (string) ($r['hotel_name'] ?? ''));
        if ($sugg !== '' && $sugg !== $curPick) {
            $upd->execute([$sugg, $actor, $now, (int) $r['id']]);
            $updatedCount++;
        }
    }

    if (function_exists('sc_erp_audit')) {
        sc_erp_audit($pdo, $actor, $role, 'OPS_AUTO_FILL_PICKUPS', 'RESERVATION_OPS', $tripDate, [
            'updated_count' => $updatedCount,
            'overwrite'     => $overwrite,
        ]);
    }

    return [
        'ok'            => true,
        'trip_date'     => $tripDate,
        'updated_count' => $updatedCount,
    ];
}

/**
 * Save Boat Daily Header (`DESTINATION`, Photographer, Helper, Captain, Tour Guides PAX, and Equipment Loadout).
 *
 * @param array<string,mixed> $in
 * @param array<string,mixed> $actorUser
 * @return array<string,mixed>
 */
function sc_erp_ops_save_boat_daily_header(PDO $pdo, array $in, array $actorUser): array
{
    sc_erp_ensure_v321_ops_schema($pdo);
    $tripDate = trim((string) ($in['trip_date'] ?? ''));
    $rawBoat  = trim((string) ($in['boat_code'] ?? ''));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tripDate) || $rawBoat === '') {
        throw new InvalidArgumentException('Valid trip_date and boat_code are required.');
    }
    $boatCode = function_exists('sc_erp_canonicalize_executor_key')
        ? sc_erp_canonicalize_executor_key($rawBoat)
        : strtoupper($rawBoat);

    $curSt = $pdo->prepare('SELECT * FROM ops_boat_daily_headers WHERE trip_date = ? AND boat_code = ?');
    $curSt->execute([$tripDate, $boatCode]);
    $cur = $curSt->fetch() ?: [];

    $strOrCur = static function (string $key, string $default = '') use ($in, $cur): string {
        return array_key_exists($key, $in) ? trim((string) $in[$key]) : (string) ($cur[$key] ?? $default);
    };
    $intOrCur = static function (string $key, int $default = -1) use ($in, $cur): int {
        if (!array_key_exists($key, $in)) {
            return isset($cur[$key]) ? (int) $cur[$key] : $default;
        }
        $v = trim((string) $in[$key]);
        return $v === '' ? -1 : max(-1, (int) $v);
    };

    $actor = (string) ($actorUser['username'] ?? 'ops');
    $role  = (string) ($actorUser['role_code'] ?? 'OPERATION_AGENT');
    $now   = gmdate('Y-m-d\TH:i:s\Z');

    $dest       = strtoupper($strOrCur('destination_code', 'RAS.W'));
    $captain    = $strOrCur('captain_name', '');
    $photo      = $strOrCur('photographer_name', '');
    $helpers    = $strOrCur('helper_names', '');
    $tourGuides = max(0, $intOrCur('tour_guides_pax', 0));
    $notes      = $strOrCur('sheet_notes', '');

    $eqTanks   = $intOrCur('eq_tanks', -1);
    $eqBcd     = $intOrCur('eq_bcd', -1);
    $eqReg     = $intOrCur('eq_reg', -1);
    $eqMask    = $intOrCur('eq_mask', -1);
    $eqSuit    = $intOrCur('eq_suit', -1);
    $eqWeights = $intOrCur('eq_weights', -1);
    $eqBelts   = $intOrCur('eq_belts', -1);
    $eqWbox    = $intOrCur('eq_wbox', -1);
    $eqO2Bar   = max(0, $intOrCur('eq_o2_bar', 120));
    $eqFins    = $intOrCur('eq_fins', -1);
    $eqLifeJ   = $intOrCur('eq_life_jackets', -1);

    $pdo->prepare(
        'INSERT INTO ops_boat_daily_headers
         (trip_date, boat_code, destination_code, captain_name, photographer_name, helper_names, tour_guides_pax,
          eq_tanks, eq_bcd, eq_reg, eq_mask, eq_suit, eq_weights, eq_belts, eq_wbox, eq_o2_bar, eq_fins, eq_life_jackets,
          sheet_notes, updated_by, updated_at)
         VALUES (?,?,?,?,?,?,?, ?,?,?,?,?,?,?,?,?,?,?, ?,?,?)
         ON CONFLICT(trip_date, boat_code) DO UPDATE SET
          destination_code = excluded.destination_code,
          captain_name = excluded.captain_name,
          photographer_name = excluded.photographer_name,
          helper_names = excluded.helper_names,
          tour_guides_pax = excluded.tour_guides_pax,
          eq_tanks = excluded.eq_tanks,
          eq_bcd = excluded.eq_bcd,
          eq_reg = excluded.eq_reg,
          eq_mask = excluded.eq_mask,
          eq_suit = excluded.eq_suit,
          eq_weights = excluded.eq_weights,
          eq_belts = excluded.eq_belts,
          eq_wbox = excluded.eq_wbox,
          eq_o2_bar = excluded.eq_o2_bar,
          eq_fins = excluded.eq_fins,
          eq_life_jackets = excluded.eq_life_jackets,
          sheet_notes = excluded.sheet_notes,
          updated_by = excluded.updated_by,
          updated_at = excluded.updated_at'
    )->execute([
        $tripDate, $boatCode, $dest, $captain, $photo, $helpers, $tourGuides,
        $eqTanks, $eqBcd, $eqReg, $eqMask, $eqSuit, $eqWeights, $eqBelts, $eqWbox, $eqO2Bar, $eqFins, $eqLifeJ,
        $notes, $actor, $now,
    ]);

    if (function_exists('sc_erp_audit')) {
        sc_erp_audit($pdo, $actor, $role, 'OPS_SAVE_BOAT_HEADER', 'BOAT_OPS', "{$tripDate}|{$boatCode}", [
            'destination_code' => $dest,
            'eq_tanks'         => $eqTanks,
        ]);
    }

    return [
        'ok'               => true,
        'trip_date'        => $tripDate,
        'boat_code'        => $boatCode,
        'destination_code' => $dest,
    ];
}

/**
 * Save Daily Transfer Car # assignment (`Car 1`, `Car 2`, ..., `H.S` -> Vehicle/Supplier, Driver, Phone, Return Time).
 *
 * @param array<string,mixed> $in
 * @param array<string,mixed> $actorUser
 * @return array<string,mixed>
 */
function sc_erp_ops_save_daily_transfer_car(PDO $pdo, array $in, array $actorUser): array
{
    sc_erp_ensure_v321_ops_schema($pdo);
    $tripDate = trim((string) ($in['trip_date'] ?? ''));
    $carSlot  = sc_erp_normalize_ops_car_slot((string) ($in['car_slot'] ?? ''));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tripDate) || $carSlot === '') {
        throw new InvalidArgumentException('Valid trip_date and car_slot are required.');
    }
    $vehCode     = strtoupper(trim((string) ($in['vehicle_code'] ?? '')));
    $driverName  = trim((string) ($in['driver_name'] ?? ''));
    $driverPhone = trim((string) ($in['driver_phone'] ?? ''));
    $returnTime  = sc_erp_normalize_ops_pickup_time((string) ($in['return_time'] ?? '16:30')) ?: '16:30';
    $routeNotes  = trim((string) ($in['route_notes'] ?? ''));

    $actor = (string) ($actorUser['username'] ?? 'ops');
    $role  = (string) ($actorUser['role_code'] ?? 'OPERATION_AGENT');
    $now   = gmdate('Y-m-d\TH:i:s\Z');

    $pdo->prepare(
        'INSERT INTO ops_daily_transfer_cars
         (trip_date, car_slot, vehicle_code, driver_name, driver_phone, return_time, route_notes, updated_by, updated_at)
         VALUES (?,?,?,?,?,?,?,?,?)
         ON CONFLICT(trip_date, car_slot) DO UPDATE SET
          vehicle_code = excluded.vehicle_code,
          driver_name = excluded.driver_name,
          driver_phone = excluded.driver_phone,
          return_time = excluded.return_time,
          route_notes = excluded.route_notes,
          updated_by = excluded.updated_by,
          updated_at = excluded.updated_at'
    )->execute([$tripDate, $carSlot, $vehCode, $driverName, $driverPhone, $returnTime, $routeNotes, $actor, $now]);

    if (function_exists('sc_erp_audit')) {
        sc_erp_audit($pdo, $actor, $role, 'OPS_SAVE_DAILY_CAR', 'TRANSFER_OPS', "{$tripDate}|CAR_{$carSlot}", [
            'vehicle_code' => $vehCode,
            'driver_name'  => $driverName,
        ]);
    }

    return [
        'ok'           => true,
        'trip_date'    => $tripDate,
        'car_slot'     => $carSlot,
        'vehicle_code' => $vehCode,
    ];
}

/**
 * Add or Edit a Transfer Vehicle in `ops_transfer_vehicles`.
 *
 * @param array<string,mixed> $in
 * @param array<string,mixed> $actorUser
 * @return array<string,mixed>
 */
function sc_erp_ops_save_transfer_vehicle(PDO $pdo, array $in, array $actorUser): array
{
    sc_erp_ensure_v321_ops_schema($pdo);
    $nameEn = trim((string) ($in['name_en'] ?? ''));
    $nameAr = trim((string) ($in['name_ar'] ?? $nameEn));
    if ($nameEn === '' && $nameAr === '') {
        throw new InvalidArgumentException('Vehicle name is required.');
    }
    if ($nameEn === '') {
        $nameEn = $nameAr;
    }
    if ($nameAr === '') {
        $nameAr = $nameEn;
    }

    $rawCode = strtoupper(trim((string) ($in['vehicle_code'] ?? '')));
    if ($rawCode === '') {
        $rawCode = 'VEH_' . strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '_', $nameEn)) . '_' . substr((string) time(), -3);
    }
    $vehCode = (string) preg_replace('/[^A-Z0-9_]/', '_', $rawCode);
    $vType   = strtoupper(trim((string) ($in['vehicle_type'] ?? 'HIACE')));
    $supCode = strtoupper(trim((string) ($in['supplier_code'] ?? 'AP_HANY_KHADR')));
    $supMap  = [
        'AP_S_C_H_S'    => ['Sea College HiAce (S.C H.S)', 'باص هاي اس السنتر (S.C H.S)'],
        'AP_HANY_KHADR' => ['Hany Khadr Transfers', 'هاني خضر للترانسفير'],
        'AP_EL_ARAYSHI' => ['El-Arayshi Transfers', 'العريشي للترانسفير'],
        'SEA_COLLEGE'   => ['Direct Walk-In', 'بدون سيارة انتقال'],
    ];
    [$supEn, $supAr] = $supMap[$supCode] ?? [$supCode, $supCode];

    $cap     = max(1, (int) ($in['capacity_pax'] ?? 14));
    $drvName = trim((string) ($in['driver_name'] ?? ''));
    $drvPh   = trim((string) ($in['driver_phone'] ?? ''));
    $plate   = trim((string) ($in['plate_no'] ?? ''));
    $defSlot = sc_erp_normalize_ops_car_slot((string) ($in['default_car_slot'] ?? ''));
    $actor   = (string) ($actorUser['username'] ?? 'ops');
    $now     = gmdate('Y-m-d\TH:i:s\Z');

    $pdo->prepare(
        'INSERT INTO ops_transfer_vehicles
         (vehicle_code, name_en, name_ar, vehicle_type, supplier_code, supplier_label_en, supplier_label_ar,
          capacity_pax, driver_name, driver_phone, plate_no, default_car_slot, is_active, updated_by, updated_at)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,1,?,?)
         ON CONFLICT(vehicle_code) DO UPDATE SET
          name_en = excluded.name_en,
          name_ar = excluded.name_ar,
          vehicle_type = excluded.vehicle_type,
          supplier_code = excluded.supplier_code,
          supplier_label_en = excluded.supplier_label_en,
          supplier_label_ar = excluded.supplier_label_ar,
          capacity_pax = excluded.capacity_pax,
          driver_name = excluded.driver_name,
          driver_phone = excluded.driver_phone,
          plate_no = excluded.plate_no,
          default_car_slot = excluded.default_car_slot,
          is_active = 1,
          updated_by = excluded.updated_by,
          updated_at = excluded.updated_at'
    )->execute([
        $vehCode, $nameEn, $nameAr, $vType, $supCode, $supEn, $supAr,
        $cap, $drvName, $drvPh, $plate, $defSlot, $actor, $now,
    ]);

    return [
        'ok'           => true,
        'vehicle_code' => $vehCode,
        'vehicles'     => sc_erp_get_ops_transfer_vehicles($pdo),
    ];
}
