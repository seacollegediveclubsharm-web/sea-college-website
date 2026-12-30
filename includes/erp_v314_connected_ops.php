<?php
declare(strict_types=1);

/**
 * Sea College Dive Club ERP v3.14 — Connected Reservations, Smart Hotels Typo Auto-Correction,
 * Ranked Nationalities & Reports, Boats/Executors Ledgers, Safari/Excursion Sub-Items Cost Matrix,
 * External Suppliers Rest-Deduction Invoices, and Staff/Seller Salaries & Commissions Engine.
 */

/**
 * Idempotently initialize v3.14 schema columns, `executors_directory`, external suppliers,
 * Luxor/Excursion trips, and Horse/Safari add-on cost items.
 */
function sc_erp_ensure_v314_schema(PDO $pdo): void
{
    static $initialized = [];
    $dbKey = spl_object_id($pdo);
    if (isset($initialized[$dbKey])) {
        return;
    }
    $initialized[$dbKey] = true;

    $haveResCols = array_flip(array_column($pdo->query('PRAGMA table_info(reservations_fact)')->fetchAll(), 'name'));
    $resAdd = [
        'rest_collector_method'          => "TEXT NOT NULL DEFAULT ''",
        'rest_collected_by_supplier_code'=> "TEXT NOT NULL DEFAULT ''",
        'rest_cut_from_supplier_egp'     => 'REAL NOT NULL DEFAULT 0',
        'excursion_items_json'           => "TEXT NOT NULL DEFAULT ''",
    ];
    foreach ($resAdd as $col => $ddl) {
        if (!isset($haveResCols[$col])) {
            $pdo->exec("ALTER TABLE reservations_fact ADD COLUMN {$col} {$ddl}");
        }
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS executors_directory (
            executor_code TEXT PRIMARY KEY,
            display_name TEXT NOT NULL,
            name_ar TEXT NOT NULL DEFAULT '',
            executor_type TEXT NOT NULL DEFAULT 'OWN_BOAT',
            linked_supplier_code TEXT NOT NULL DEFAULT '',
            linked_vessel_code TEXT NOT NULL DEFAULT '',
            aliases_csv TEXT NOT NULL DEFAULT '',
            default_launch_cost_egp REAL NOT NULL DEFAULT 0,
            notes TEXT NOT NULL DEFAULT '',
            is_active INTEGER NOT NULL DEFAULT 1,
            created_by TEXT NOT NULL DEFAULT 'SYSTEM',
            updated_at TEXT NOT NULL DEFAULT ''
        );
        CREATE INDEX IF NOT EXISTS idx_exec_dir_type ON executors_directory(executor_type, is_active);
        CREATE TABLE IF NOT EXISTS trip_supplier_links (
            trip_code TEXT NOT NULL,
            supplier_code TEXT NOT NULL,
            is_primary INTEGER NOT NULL DEFAULT 0,
            created_by TEXT NOT NULL DEFAULT 'SYSTEM',
            updated_at TEXT NOT NULL DEFAULT '',
            PRIMARY KEY (trip_code, supplier_code)
        );
        CREATE INDEX IF NOT EXISTS idx_tsl_trip ON trip_supplier_links(trip_code);"
    );

    $now = gmdate('Y-m-d H:i:s');

    // Seed core External Suppliers (Luxor, Dinner Cruise, Horse, etc.) idempotently (`INSERT OR IGNORE`)
    $seedSuppliers = [
        ['AP_LUXOR_TOURS', 'Luxor Aviation & VIP Coach Tours', 'مورد رحلات الأقصر (طيران وباص سياحي)', 'CAIRO_LUXOR', 'Luxor Ops Desk', '', '', 'EGP', 'Monthly Invoice Less Collected Rest', 'LUXOR'],
        ['AP_DINNER_CRUISE', 'Sina Dream & Romantic Dinner Cruise', 'مورد رحلات عشاء اليخت وسينا دريم', 'EXCURSIONS', 'Marina Desk', '', '', 'EGP', 'Monthly Invoice Less Collected Rest', 'DINNER'],
    ];
    $supIns = $pdo->prepare(
        "INSERT OR IGNORE INTO suppliers_directory
         (supplier_code, name_en, name_ar, category_code, contact_person, phone, whatsapp, settlement_currency, payment_terms, sheet_tab_name, updated_by, updated_at)
         VALUES (?,?,?,?,?,?,?,?,?,?, 'SYSTEM', ?)"
    );
    foreach ($seedSuppliers as $sp) {
        $supIns->execute([...$sp, $now]);
    }

    // Seed Horse Ride Safari/Beach Add-On + Luxor Plane/Bus in `trip_supplier_cost_items` (`INSERT OR IGNORE` so accounting edits survive!)
    $seedCostItems = [
        [
            'SAF-HORSE-RIDE', 'exc-horse-riding', 'DESERT_SAFARI', 'AP_HORSE',
            'Horse Riding Add-On / Session (1 Hr)', 'ركوب خيل (ساعة شاطئ / سفاري)',
            'PER_PAX', 1, 'EGP', 350, 250, 0, 350, 350, 250, 0, 350, 20, 15, 0, 20, 'OUT_SIDE', 1, 'AP_HORSE / Safari Horse Add-on',
        ],
        [
            'EXT-LUXOR-PLANE', 'exc-luxor-plane', 'CAIRO_LUXOR', 'AP_LUXOR_TOURS',
            'Luxor Overday by Plane (Karnak & Valley of Kings)', 'رحلة الأقصر بالطيران ليوم واحد (الكرنك ووادي الملوك)',
            'PER_PAX', 1, 'EGP', 7800, 6200, 1200, 7800, 7800, 6200, 1200, 7800, 210, 165, 35, 210, 'OUT_SIDE', 0, 'External Supplier Luxor Flight Package',
        ],
        [
            'EXT-LUXOR-BUS', 'exc-luxor-bus', 'CAIRO_LUXOR', 'AP_LUXOR_TOURS',
            'Luxor Overday by VIP Coach', 'رحلة الأقصر بالباص السياحي VIP',
            'PER_PAX', 1, 'EGP', 2800, 1600, 0, 2800, 2800, 1600, 0, 2800, 95, 55, 0, 95, 'OUT_SIDE', 0, 'External Supplier Luxor Coach Package',
        ],
    ];
    $ciIns = $pdo->prepare(
        "INSERT OR IGNORE INTO trip_supplier_cost_items
         (item_code, linked_trip_code, category_group, supplier_code, name_en, name_ar, pricing_basis, capacity_pax, cost_currency,
          adult_cost_orig, child_cost_orig, infant_cost_orig, unit_cost_orig,
          adult_cost_egp, child_cost_egp, infant_cost_egp, unit_cost_egp,
          adult_sell_eur, child_sell_eur, infant_sell_eur, unit_sell_eur,
          sale_mode, is_safari_component, sheet_formula_note, is_active, updated_by, updated_at)
         VALUES (?,?,?,?,?,?,?,?,?, ?,?,?,?, ?,?,?,?, ?,?,?,?, ?,?,?, 1, 'SYSTEM', ?)"
    );
    foreach ($seedCostItems as $ci) {
        $ciIns->execute([...$ci, $now]);
    }

    // Seed Luxor trips into `master_trips_catalog` with verified WebP cover (`INSERT OR IGNORE`)
    $mtIns = $pdo->prepare(
        "INSERT OR IGNORE INTO master_trips_catalog
         (trip_code, unified_name_en, unified_name_ar, category_code, supplier_code, supplier_name,
          sale_mode, comm_rate, adult_sell_eur, child_sell_eur, infant_sell_eur,
          adult_cost_egp, child_cost_egp, infant_cost_egp, is_website_public, cover_webp, aliases_json)
         VALUES (?,?,?,?,?,?, 'OUT_SIDE', 0.25, ?,?,?, ?,?,?, 0, ?, ?)"
    );
    $mtIns->execute([
        'exc-luxor-plane',
        'Luxor Overday by Plane (Karnak & Valley of Kings)',
        'رحلة الأقصر بالطيران ليوم واحد (معبد الكرنك ووادي الملوك)',
        'EXCURSIONS',
        'AP_LUXOR_TOURS',
        'Luxor Aviation & VIP Coach Tours',
        210, 165, 35, 7800, 6200, 1200,
        '/assets/images/excursions/cairo-luxor-vip-flight.webp',
        json_encode(['LUXOR BY PLANE', 'LUXOR FLIGHT', 'LUXOR OVERDAY PLANE']),
    ]);
    $mtIns->execute([
        'exc-luxor-bus',
        'Luxor Overday by VIP Coach',
        'رحلة الأقصر بالباص السياحي VIP',
        'EXCURSIONS',
        'AP_LUXOR_TOURS',
        'Luxor Aviation & VIP Coach Tours',
        95, 55, 0, 2800, 1600, 0,
        '/assets/images/excursions/cairo-pyramids-museum-bus.webp',
        json_encode(['LUXOR BY BUS', 'LUXOR COACH']),
    ]);

    // Seed `executors_directory` with Sea College Boats, Partner Yachts, Speedboats, Beach Centers & External Excursion Suppliers
    $exCount = (int) $pdo->query('SELECT COUNT(*) FROM executors_directory')->fetchColumn();
    if ($exCount === 0) {
        $seedExecutors = [
            ['OMAR_4', 'OMAR 4', 'مركب عمر 4 (Omar 4)', 'PARTNER_BOAT', '', 'OMAR_4', 'OMAR 4,OMAR  4,OMER 4'],
            ['OCEANO', 'OCEANO', 'مركب أوشيانو (Oceano)', 'PARTNER_BOAT', '', 'OCEANO', 'OCEANO,OCHINO,OCINO'],
            ['NIZAR', 'NIZAR', 'مركب نزار (Nizar)', 'PARTNER_BOAT', '', 'NIZAR', 'NIZAR,NEZAR'],
            ['SOHS', 'SOHS', 'مركب سحس (Sohs)', 'PARTNER_BOAT', '', 'SOHS', 'SOHS,SHESS,SEHSS,SHES'],
            ['OMAR_1', 'OMAR 1', 'مركب عمر 1 (Omar 1)', 'PARTNER_BOAT', '', 'OMAR_1', 'OMAR 1,OMAR  1'],
            ['SEA_COLLEGE', 'SEA COLLEGE', 'مركز وأسطول سي كوليدج (Sea College)', 'OWN_BOAT', 'SEA_COLLEGE', '', 'SEA COLLEGE,SEACOLLAGE,SEA COLLEG'],
            ['YOUANA', 'YOUANA', 'لنش يوانا السريع (Youana Speedboat)', 'SPEEDBOAT', 'SEA_COLLEGE', 'YOUANA', 'YOUANA,YOANO,YOANA'],
            ['SHARM_REEF', 'SHARM REEF', 'لنش شرم ريف (Sharm Reef Speedboat)', 'SPEEDBOAT', 'SEA_COLLEGE', 'SHARM_REEB', 'SHARM REEF,SHARM REEB'],
            ['FANAR', 'FANAR', 'شاطئ الفنار (Fanar Diving Beach)', 'BEACH_CENTER', 'AP_HADY_FANAR', '', 'FANAR,FANARA'],
            ['CYRENE', 'CYRENE', 'مركز وشاطئ سيرين (Cyrene Center)', 'BEACH_CENTER', 'SEA_COLLEGE', '', 'CYRENE,CYREEN'],
            ['FAYROUZ', 'FAYROUZ', 'شاطئ الفيروز / دريمز (Fayrouz Beach)', 'BEACH_CENTER', 'SEA_COLLEGE', '', 'FAYROUZ,ELFAYROUZ'],
            ['REEMA_1', 'REEMA 1', 'يخت ريما 1 (Reema 1)', 'EXTERNAL_BOAT', 'AP_EXTERNAL_BOATS', 'EXTERNAL_BOATS', 'REEMA 1,REMA 1,REMA  1'],
            ['C_PLEASURE', 'C.PLEASURE', 'يخت سي بليجر (C.Pleasure)', 'EXTERNAL_BOAT', 'AP_EXTERNAL_BOATS', 'EXTERNAL_BOATS', 'C.PLEASURE,C PLEASURE'],
            ['SEA_MAX', 'SEA MAX', 'مركب سي ماكس (Sea Max)', 'EXTERNAL_BOAT', 'AP_EXTERNAL_BOATS', 'EXTERNAL_BOATS', 'SEA MAX,SEAMAX'],
            ['HILTON', 'HILTON', 'مركب هيلتون (Hilton Boat)', 'EXTERNAL_BOAT', 'AP_EXTERNAL_BOATS', 'EXTERNAL_BOATS', 'HILTON'],
            ['INFINTY', 'INFINTY', 'إنفينيتي للرحلات والمراكب (Infinity)', 'EXTERNAL_BOAT', 'AP_EXTERNAL_BOATS', 'EXTERNAL_BOATS', 'INFINTY,INFINITY'],
            ['UNITED', 'UNITED', 'يونايتد مارين (United)', 'EXTERNAL_BOAT', 'AP_EXTERNAL_BOATS', 'EXTERNAL_BOATS', 'UNITED'],
            ['DESOKI', 'DESOKI', 'مركب الدسوقي (Desoki)', 'EXTERNAL_BOAT', 'AP_EXTERNAL_BOATS', 'EXTERNAL_BOATS', 'DESOKI'],
            ['HABIBA_1', 'HABIBA 1', 'مركب حبيبة 1 (Habiba 1)', 'EXTERNAL_BOAT', 'AP_EXTERNAL_BOATS', 'EXTERNAL_BOATS', 'HABIBA 1,HABIBA'],
            ['ROSETTA_2', 'ROSETTA 2', 'مركب روزيتا 2 (Rosetta 2)', 'EXTERNAL_BOAT', 'AP_EXTERNAL_BOATS', 'EXTERNAL_BOATS', 'ROSETTA 2,ROSETTA'],
            ['BAKAR', 'BAKAR', 'بكار للسفاري والبيتش باجي (Bakar Safari)', 'EXTERNAL_LAND_SUPPLIER', 'AP_BAKAR', '', 'BAKAR,BAKKAR,BAKAR SAFARI,BAKAR DESERT SAFARI CENTER'],
            ['A_SAAD', 'A.SAAD', 'أحمد سعد — القاهرة ودهب وسانت كاترين (A.Saad)', 'EXTERNAL_LAND_SUPPLIER', 'AP_A_SAAD', '', 'A.SAAD,SAAD,A SAAD,AHMED SAAD'],
            ['LUXOR_TOURS', 'LUXOR TOURS', 'مورد رحلات الأقصر طيران وباص (Luxor Tours)', 'EXTERNAL_LAND_SUPPLIER', 'AP_LUXOR_TOURS', '', 'LUXOR TOURS,LUXOR'],
            ['SHARMINA', 'SHARMINA', 'شرمينا للسفاري والرحلات (Sharmina)', 'EXTERNAL_LAND_SUPPLIER', 'AP_SHARMINA', '', 'SHARMINA'],
            ['DOLPHIN', 'DOLPHIN', 'عروض والسباحة مع الدولفين (Dolphin)', 'EXTERNAL_LAND_SUPPLIER', 'AP_DOLPHIN', '', 'DOLPHIN,DOLPHINA'],
            ['SUBMARINE', 'SUBMARINE', 'الغواصة وسي سكوب (Submarine / Seascope)', 'EXTERNAL_LAND_SUPPLIER', 'AP_SUBMARINE', '', 'SUBMARINE,SUB MARINE,SEASCOPE'],
            ['ONE_TOURS', 'ONE TOURS', 'وان تورز للرحلات البرية والأكوا (One Tours)', 'EXTERNAL_LAND_SUPPLIER', 'AP_ONE_TOUR', '', 'ONE TOURS,ONE TOUR'],
            ['HORSE', 'HORSE', 'ركوب الخيل والجمال (Horse & Camel)', 'EXTERNAL_LAND_SUPPLIER', 'AP_HORSE', '', 'HORSE,HORS,HORAS'],
            ['DINNER_CRUISE', 'DINNER CRUISE', 'عشاء اليخت الرومانسي (Dinner Cruise)', 'EXTERNAL_LAND_SUPPLIER', 'AP_DINNER_CRUISE', '', 'DINNER CRUISE,DINNER,SINA DREAM'],
        ];
        $exIns = $pdo->prepare(
            "INSERT OR IGNORE INTO executors_directory
             (executor_code, display_name, name_ar, executor_type, linked_supplier_code, linked_vessel_code, aliases_csv, is_active, created_by, updated_at)
             VALUES (?,?,?,?,?,?,?, 1, 'SYSTEM', ?)"
        );
        foreach ($seedExecutors as $ex) {
            $exIns->execute([...$ex, $now]);
        }
    }
}

/**
 * Unified Collector Places Catalog used identically for BOTH Deposit Held/Paid Where AND Rest Collected By/Where.
 *
 * @return list<array{code:string,label_en:string,label_ar:string,is_external_supplier:bool}>
 */
function sc_erp_collector_places_catalog(bool $canSeeCost = true): array
{
    $list = [
        ['code' => 'SAFE_JETTY',         'label_en' => '⚓ Jetty Cashier / Safe (Travco Jetty)',                                  'label_ar' => '⚓ كاشير / خزينة السقالة (ترافكو)',                               'is_external_supplier' => false],
        ['code' => 'SAFE_CYRENE',        'label_en' => '🏦 Cyrene Center Safe / Cashier',                                         'label_ar' => '🏦 خزينة فرع سيرين (الكاشير)',                                    'is_external_supplier' => false],
        ['code' => 'EXTERNAL_SUPPLIER',  'label_en' => $canSeeCost ? '🏭 External Trip Supplier (Cut / Deducted from Supplier Invoice)' : '🏭 External Trip Supplier (Collects Rest from Guest)', 'label_ar' => $canSeeCost ? '🏭 المورد الخارجي للرحلة (يُخصم تلقائياً من فاتورة المورد)' : '🏭 المورد الخارجي للرحلة (يحصل الباقي من الضيف)', 'is_external_supplier' => true],
        ['code' => 'HELD_BY_SELLER',     'label_en' => '👤 Sales Rep / Seller (Pending Safe Handover)',                           'label_ar' => '👤 مع البائع (لم يُسلّم للخزينة بعد)',                            'is_external_supplier' => false],
        ['code' => 'BUS_DRIVER_TRANSFER','label_en' => '🚐 Transfer Bus / HiAce Driver at Hotel Pickup',                          'label_ar' => '🚐 سائق الباص / الهاي إس عند الاستلام من الفندق',                  'is_external_supplier' => false],
        ['code' => 'BOAT_CAPTAIN_GUIDE', 'label_en' => '🛥️ Boat Executor / Dive Guide Onboard',                                  'label_ar' => '🛥️ مسؤول المركب / الجايد على المركب',                             'is_external_supplier' => false],
        ['code' => 'VISA_POS',           'label_en' => '💳 VISA / Card POS Terminal',                                             'label_ar' => '💳 ماكينة فيزا / كارت بنكي POS',                                  'is_external_supplier' => false],
        ['code' => 'INSTAPAY',           'label_en' => '📱 InstaPay / Bank Transfer',                                             'label_ar' => '📱 إنستا باي / تحويل بنكي',                                       'is_external_supplier' => false],
    ];
    if ($canSeeCost) {
        $list[] = ['code' => 'B2B_AGENCY_INVOICE', 'label_en' => '🤝 B2B Tour Operator Credit (Charged to Agency Statement)', 'label_ar' => '🤝 آجل شركة سياحة (يُحمّل على كشف العميل)', 'is_external_supplier' => false];
    }
    $list[] = ['code' => 'ONLINE_GATEWAY', 'label_en' => '🌐 Online Payment Gateway', 'label_ar' => '🌐 بوابة دفع أونلاين', 'is_external_supplier' => false];
    return $list;
}

/**
 * Smart Fuzzy Typo Auto-Correction for Sharm El Sheikh Hotels (`hotels_directory`).
 * Automatically fixes misspellings (e.g. "Movinpick" -> "Mövenpick...", "Contenental" -> "Continental Plaza...")
 * and returns the canonical hotel name + auto-pickup window.
 *
 * @return array{matched:bool,was_corrected:bool,input_raw:string,hotel_name:string,pickup_window:string,zone_code:string,score:float}
 */
function sc_erp_autocorrect_hotel_name(PDO $pdo, string $rawInput, bool $allowCustomKeep = false): array
{
    $rawTrim = trim($rawInput);
    if ($rawTrim === '') {
        return ['matched' => false, 'was_corrected' => false, 'input_raw' => '', 'hotel_name' => '', 'pickup_window' => '08:00', 'zone_code' => 'sharks_bay', 'score' => 0.0];
    }

    $hotels = $pdo->query('SELECT code, name_en, zone_code, pickup_window FROM hotels_directory ORDER BY name_en ASC')->fetchAll();
    if (!$hotels) {
        return ['matched' => false, 'was_corrected' => false, 'input_raw' => $rawTrim, 'hotel_name' => $rawTrim, 'pickup_window' => '08:00', 'zone_code' => 'sharks_bay', 'score' => 0.0];
    }

    $stripDiacritics = static function (string $s): string {
        $map = ['ö' => 'o', 'Ö' => 'o', 'ü' => 'u', 'Ü' => 'u', 'ä' => 'a', 'Ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'á' => 'a', 'à' => 'a', 'í' => 'i', 'ó' => 'o', 'ú' => 'u'];
        $s = strtr($s, $map);
        $s = strtolower($s);
        // Strip trailing pickup parentheses if user copied `Continental Plaza Beach Resort (07:40–07:55)`
        $s = preg_replace('/\([^)]*\)/', ' ', $s) ?? $s;
        $s = preg_replace('/[^a-z0-9]+/', ' ', $s) ?? $s;
        return trim($s);
    };

    $coreKey = static function (string $norm): string {
        $stop = ['hotel', 'hotels', 'resort', 'resorts', 'sharm', 'el', 'sheikh', 'beach', 'spa', 'aqua', 'park', 'bay', 'and', 'the', 'club'];
        $parts = array_values(array_filter(explode(' ', $norm), static fn(string $w): bool => $w !== '' && !in_array($w, $stop, true)));
        return $parts ? implode(' ', $parts) : $norm;
    };

    $inNorm = $stripDiacritics($rawTrim);
    $inCore = $coreKey($inNorm);

    // 1) Exact case-insensitive match
    foreach ($hotels as $h) {
        $hName = (string) $h['name_en'];
        if (strcasecmp($hName, $rawTrim) === 0 || $stripDiacritics($hName) === $inNorm) {
            return [
                'matched'       => true,
                'was_corrected' => ($hName !== $rawTrim),
                'input_raw'     => $rawTrim,
                'hotel_name'    => $hName,
                'pickup_window' => (string) ($h['pickup_window'] ?: '08:00'),
                'zone_code'     => (string) ($h['zone_code'] ?: 'sharks_bay'),
                'score'         => 1.0,
            ];
        }
    }

    if ($allowCustomKeep) {
        return ['matched' => false, 'was_corrected' => false, 'input_raw' => $rawTrim, 'hotel_name' => $rawTrim, 'pickup_window' => '08:00', 'zone_code' => 'sharks_bay', 'score' => 0.0];
    }

    // 2) Common Sharm El Sheikh phonetic / shorthand typo aliases
    $aliasHints = [
        'movinpick' => 'movenpick', 'movenpik' => 'movenpick', 'movnpick' => 'movenpick', 'movenpek' => 'movenpick',
        'contenental' => 'continental plaza', 'continantal' => 'continental plaza', 'contnental' => 'continental plaza',
        'cyreen' => 'cyrene', 'cirene' => 'cyrene', 'sirene' => 'cyrene', 'serene' => 'cyrene',
        'fayroz' => 'fayrouz', 'elfayrouz' => 'fayrouz', 'el fayroz' => 'fayrouz',
        'dreams bech' => 'dreams beach', 'dream beach' => 'dreams beach',
        'rihana' => 'rehana', 'rehanna' => 'rehana',
        'savoi' => 'savoy', 'savoye' => 'savoy',
        'four sezon' => 'four seasons', '4 seasons' => 'four seasons', 'for seasons' => 'four seasons',
        'jaz belveder' => 'jaz belvedere', 'belveder' => 'jaz belvedere',
        'rixos seaget' => 'rixos premium seagate', 'seagat' => 'rixos premium seagate',
        'albatros moderna' => 'royal moderna', 'moderna' => 'royal moderna',
        'charmilion' => 'charmillion', 'sharmilion' => 'charmillion',
        'domina corall' => 'domina coral', 'domena' => 'domina coral',
        'concord' => 'concorde', 'sultan garden' => 'sultan gardens',
        'baron' => 'baron', 'rotana' => 'grand rotana',
    ];
    $searchNorm = $inNorm;
    foreach ($aliasHints as $bad => $good) {
        if (str_contains($searchNorm, $bad)) {
            $searchNorm = str_replace($bad, $good, $searchNorm);
        }
    }
    $searchCore = $coreKey($searchNorm);

    // 3) Score every hotel by substring + core Levenshtein + similar_text
    $bestHotel = null;
    $bestScore = 0.0;
    foreach ($hotels as $h) {
        $hName = (string) $h['name_en'];
        $hNorm = $stripDiacritics($hName);
        $hCore = $coreKey($hNorm);

        $score = 0.0;
        if (strlen($searchCore) >= 3 && strlen($hCore) >= 3 && ($hCore === $searchCore || str_contains($hNorm, $searchCore) || (strlen($hCore) >= 4 && str_contains($searchNorm, $hCore)))) {
            $score = 0.91;
        }
        $pctCore = 0.0;
        if ($searchCore !== '' && $hCore !== '') {
            similar_text($searchCore, $hCore, $pctCore);
            $maxLen = max(strlen($searchCore), strlen($hCore));
            $levScore = $maxLen > 0 ? (1.0 - (levenshtein(substr($searchCore, 0, 60), substr($hCore, 0, 60)) / $maxLen)) : 0.0;
            $score = max($score, ($pctCore / 100.0) * 0.55 + $levScore * 0.45);
        }
        if ($pctCore >= 48.0) {
            $pctFull = 0.0;
            similar_text($searchNorm, $hNorm, $pctFull);
            $score = max($score, $pctFull / 100.0);
        }

        if ($score > $bestScore) {
            $bestScore = $score;
            $bestHotel = $h;
        }
    }

    if ($bestHotel && $bestScore >= 0.62) {
        $canon = (string) $bestHotel['name_en'];
        return [
            'matched'       => true,
            'was_corrected' => ($canon !== $rawTrim),
            'input_raw'     => $rawTrim,
            'hotel_name'    => $canon,
            'pickup_window' => (string) ($bestHotel['pickup_window'] ?: '08:00'),
            'zone_code'     => (string) ($bestHotel['zone_code'] ?: 'sharks_bay'),
            'score'         => round($bestScore, 3),
        ];
    }

    return [
        'matched'       => false,
        'was_corrected' => false,
        'input_raw'     => $rawTrim,
        'hotel_name'    => $rawTrim,
        'pickup_window' => '08:00',
        'zone_code'     => 'sharks_bay',
        'score'         => round($bestScore, 3),
    ];
}

/**
 * Quick-add a new Sharm El Sheikh Hotel (`➕ Add Other Hotel`) from the Reservation Form so it is available to all staff.
 *
 * @param array<string,mixed> $in
 * @param array<string,mixed> $actor
 * @return array<string,mixed>
 */
function sc_erp_quick_add_hotel(PDO $pdo, array $in, array $actor): array
{
    $nameEn = trim((string) ($in['name_en'] ?? ($in['hotel_name'] ?? '')));
    if ($nameEn === '' || mb_strlen($nameEn, 'UTF-8') < 2) {
        throw new InvalidArgumentException('Hotel name is required.');
    }
    $zoneMap = [
        'nabq'       => ['en' => 'Nabq Bay',              'ar' => 'خليج نبق',           'pick' => '07:35–07:50', 'drive' => '25 min'],
        'sharks_bay' => ['en' => 'Sharks Bay & Ras Nasrani','ar' => 'شاركس باي ورأس نصراني','pick' => '07:50–08:05', 'drive' => '12 min'],
        'naama_bay'  => ['en' => 'Naama Bay',             'ar' => 'خليج نعمة',          'pick' => '08:00–08:15', 'drive' => '15 min'],
        'hadaba'     => ['en' => 'Hadaba & Old Market',   'ar' => 'الهضبة والسوق القديم', 'pick' => '08:05–08:20', 'drive' => '18 min'],
    ];
    $zCode = strtolower(trim((string) ($in['zone_code'] ?? 'sharks_bay')));
    if (!isset($zoneMap[$zCode])) {
        $zCode = 'sharks_bay';
    }
    $zMeta  = $zoneMap[$zCode];
    $pickup = trim((string) ($in['pickup_window'] ?? '')) ?: $zMeta['pick'];
    $slug   = strtoupper((string) preg_replace('/[^A-Z0-9]+/', '_', strtoupper($nameEn)));
    $code   = trim((string) ($in['code'] ?? '')) ?: ('HTL_' . substr(trim($slug, '_'), 0, 22) . '_' . random_int(10, 99));

    $pdo->prepare(
        "INSERT OR REPLACE INTO hotels_directory
         (code, name_en, zone_code, zone_label_en, zone_label_ar, pickup_window, drive_duration_en, is_onsite)
         VALUES (?,?,?,?,?,?,?, 0)"
    )->execute([$code, $nameEn, $zCode, $zMeta['en'], $zMeta['ar'], $pickup, $zMeta['drive']]);

    return [
        'code'          => $code,
        'name_en'       => $nameEn,
        'zone_code'     => $zCode,
        'zone_label_en' => $zMeta['en'],
        'zone_label_ar' => $zMeta['ar'],
        'pickup_window' => $pickup,
    ];
}

/**
 * Canonicalize raw nationality codes/names so historical sheet variants consolidate cleanly for ranked dropdowns & period reports.
 *
 * Full CDWS-style World Nationalities Directory sorted A-Z by English demonym
 * (Afghan, Albanian, Algerian, American, ..., British, ..., Italian, ..., Russian, ...),
 * preserving all historical ERP canonical codes and sheet short codes.
 *
 * @return list<array{code:string,demonym_en:string,country_en:string,short:string,label_en:string,label_ar:string,aliases:list<string>}>
 */
function sc_erp_get_world_nationalities_directory(): array
{
    static $dir = null;
    if ($dir !== null) {
        return $dir;
    }

    // [code, demonym_en, country_en, short, label_ar, extra_aliases]
    $raw = [
        ['AFGHANISTAN', 'Afghan', 'Afghanistan', 'AFG', 'أفغاني', ['AF']],
        ['ALBANIA', 'Albanian', 'Albania', 'ALB', 'ألباني', ['AL']],
        ['ALGERIA', 'Algerian', 'Algeria', 'ALG', 'جزائري', ['ALGER', 'DZ', 'DZA']],
        ['USA', 'American', 'United States', 'USA', 'أمريكي', ['US', 'UNITED STATES', 'UNITED STATES OF AMERICA', 'U.S.A.']],
        ['ANDORRA', 'Andorran', 'Andorra', 'AND', 'أندوري', ['AD']],
        ['ANGOLA', 'Angolan', 'Angola', 'AGO', 'أنغولي', ['AO']],
        ['ARAB_GCC', 'Arab / GCC', 'Arab / GCC Countries', 'ARB', 'عربي / خليجي', ['ARAB', 'GCC']],
        ['ARGENTINA', 'Argentinian', 'Argentina', 'ARG', 'أرجنتيني', ['ARGENTINE', 'AR']],
        ['ARMENIA', 'Armenian', 'Armenia', 'ARM', 'أرميني', ['AM']],
        ['AUSTRALIA', 'Australian', 'Australia', 'AUS', 'أسترالي', ['AU']],
        ['AUSTRIA', 'Austrian', 'Austria', 'AUT', 'نمساوي', ['AT']],
        ['AZERBAIJAN', 'Azerbaijani', 'Azerbaijan', 'AZE', 'أذربيجاني', ['AZERI', 'AZ']],
        ['BAHRAIN', 'Bahraini', 'Bahrain', 'BHR', 'بحريني', ['BH']],
        ['BANGLADESH', 'Bangladeshi', 'Bangladesh', 'BGD', 'بنغلاديشي', ['BD']],
        ['BELARUS', 'Belarusian', 'Belarus', 'BLR', 'بيلاروسي', ['BY', 'BELARUS']],
        ['BELGIUM', 'Belgian', 'Belgium', 'BEL', 'بلجيكي', ['BE']],
        ['BOLIVIA', 'Bolivian', 'Bolivia', 'BOL', 'بوليفي', ['BO']],
        ['BOSNIA', 'Bosnian', 'Bosnia and Herzegovina', 'BIH', 'بوسني', ['BA']],
        ['BRAZIL', 'Brazilian', 'Brazil', 'BRA', 'برازيلي', ['BR']],
        ['UK', 'British', 'United Kingdom', 'ENG', 'بريطاني', ['ENG', 'ENGLAND', 'ENGLISH', 'UNITED KINGDOM', 'GREAT BRITAIN', 'GBR', 'GB']],
        ['BULGARIA', 'Bulgarian', 'Bulgaria', 'BOLGH', 'بلغاري', ['BGR', 'BG', 'BOLGH']],
        ['CAMBODIA', 'Cambodian', 'Cambodia', 'KHM', 'كمبودي', ['KH']],
        ['CAMEROON', 'Cameroonian', 'Cameroon', 'CMR', 'كاميروني', ['CM']],
        ['CANADA', 'Canadian', 'Canada', 'CAN', 'كندي', ['CA']],
        ['CHILE', 'Chilean', 'Chile', 'CHL', 'تشيلي', ['CL']],
        ['CHINA', 'Chinese', 'China', 'CHN', 'صيني', ['CN']],
        ['COLOMBIA', 'Colombian', 'Colombia', 'COL', 'كولومبي', ['CO']],
        ['COSTA_RICA', 'Costa Rican', 'Costa Rica', 'CRI', 'كوستاريكي', ['CR']],
        ['CROATIA', 'Croatian', 'Croatia', 'HRV', 'كرواتي', ['CRO', 'HR']],
        ['CUBA', 'Cuban', 'Cuba', 'CUB', 'كوبي', ['CU']],
        ['CYPRUS', 'Cypriot', 'Cyprus', 'CYP', 'قبرصي', ['CY']],
        ['CZECH', 'Czech', 'Czechia', 'CZE', 'تشيكي', ['CZECHIA', 'CZECH REPUBLIC', 'CZ']],
        ['DENMARK', 'Danish', 'Denmark', 'DNK', 'دنماركي', ['DEN', 'DK']],
        ['DOMINICAN_REPUBLIC', 'Dominican', 'Dominican Republic', 'DOM', 'دومينيكاني', ['DO']],
        ['NETHERLANDS', 'Dutch', 'Netherlands', 'NED', 'هولندي', ['HOLLAND', 'NLD', 'NL']],
        ['ECUADOR', 'Ecuadorian', 'Ecuador', 'ECU', 'إكوادوري', ['EC']],
        ['EGYPT', 'Egyptian', 'Egypt', 'EGY', 'مصري', ['EG']],
        ['UAE', 'Emirati', 'United Arab Emirates', 'UAE', 'إماراتي', ['EMIRATES', 'UNITED ARAB EMIRATES', 'AE', 'ARE']],
        ['ESTONIA', 'Estonian', 'Estonia', 'ESTON', 'إستوني', ['EST', 'EE', 'ESTON']],
        ['ETHIOPIA', 'Ethiopian', 'Ethiopia', 'ETH', 'إثيوبي', ['ET']],
        ['PHILIPPINES', 'Filipino', 'Philippines', 'PHL', 'فلبيني', ['PHILIPPINE', 'PH']],
        ['FINLAND', 'Finnish', 'Finland', 'FIN', 'فنلندي', ['FI']],
        ['FRANCE', 'French', 'France', 'FRA', 'فرنسي', ['FR']],
        ['GEORGIA', 'Georgian', 'Georgia', 'GEO', 'جورجي', ['GE']],
        ['GERMANY', 'German', 'Germany', 'GER', 'ألماني', ['DEU', 'DE']],
        ['GHANA', 'Ghanaian', 'Ghana', 'GHA', 'غاني', ['GH']],
        ['GREECE', 'Greek', 'Greece', 'GRE', 'يوناني', ['GRC', 'GR']],
        ['GUATEMALA', 'Guatemalan', 'Guatemala', 'GTM', 'غواتيمالي', ['GT']],
        ['HUNGARY', 'Hungarian', 'Hungary', 'HUN', 'مجري', ['HU']],
        ['ICELAND', 'Icelandic', 'Iceland', 'ISL', 'آيسلندي', ['IS']],
        ['INDIA', 'Indian', 'India', 'IND', 'هندي', ['IN']],
        ['INDONESIA', 'Indonesian', 'Indonesia', 'IDN', 'إندونيسي', ['ID']],
        ['IRAN', 'Iranian', 'Iran', 'IRN', 'إيراني', ['IR']],
        ['IRAQ', 'Iraqi', 'Iraq', 'IRQ', 'عراقي', ['IQ']],
        ['IRELAND', 'Irish', 'Ireland', 'IRL', 'أيرلندي', ['IE']],
        ['ITALY', 'Italian', 'Italy', 'ITALY', 'إيطالي', ['ITA', 'ITAL', 'IT']],
        ['JAMAICA', 'Jamaican', 'Jamaica', 'JAM', 'جامايكي', ['JM']],
        ['JAPAN', 'Japanese', 'Japan', 'JPN', 'ياباني', ['JP']],
        ['JORDAN', 'Jordanian', 'Jordan', 'JORDEN', 'أردني', ['JOR', 'JO', 'JORDEN']],
        ['KAZAKHSTAN', 'Kazakhstani', 'Kazakhstan', 'KAZ', 'كازاخستاني', ['KAZAKH', 'KZ']],
        ['KENYA', 'Kenyan', 'Kenya', 'KEN', 'كيني', ['KE']],
        ['KUWAIT', 'Kuwaiti', 'Kuwait', 'KWT', 'كويتي', ['KW']],
        ['KYRGYZSTAN', 'Kyrgyz', 'Kyrgyzstan', 'KGZ', 'قيرغيزي', ['KG']],
        ['LATVIA', 'Latvian', 'Latvia', 'LVA', 'لاتفي', ['LV']],
        ['LEBANON', 'Lebanese', 'Lebanon', 'LBN', 'لبناني', ['LEB', 'LB']],
        ['LIBYA', 'Libyan', 'Libya', 'LBY', 'ليبي', ['LY']],
        ['LIECHTENSTEIN', 'Liechtensteiner', 'Liechtenstein', 'LIE', 'ليختنشتايني', ['LI']],
        ['LITHUANIA', 'Lithuanian', 'Lithuania', 'LTU', 'ليتواني', ['LT']],
        ['LUXEMBOURG', 'Luxembourgish', 'Luxembourg', 'LUX', 'لوكسمبورغي', ['LU']],
        ['NORTH_MACEDONIA', 'Macedonian', 'North Macedonia', 'MKD', 'مقدوني', ['MACEDONIA', 'MK']],
        ['MALAYSIA', 'Malaysian', 'Malaysia', 'MYS', 'ماليزي', ['MAS', 'MY']],
        ['MALDIVES', 'Maldivian', 'Maldives', 'MDV', 'مالديفي', ['MV']],
        ['MALTA', 'Maltese', 'Malta', 'MLT', 'مالطي', ['MT']],
        ['MAURITIUS', 'Mauritian', 'Mauritius', 'MUS', 'موريشيوسي', ['MU']],
        ['MEXICO', 'Mexican', 'Mexico', 'MEX', 'مكسيكي', ['MX']],
        ['MOLDOVA', 'Moldovan', 'Moldova', 'MOLD', 'مولدوفي', ['MDA', 'MD', 'MOLD']],
        ['MONGOLIA', 'Mongolian', 'Mongolia', 'MNG', 'منغولي', ['MN']],
        ['MONTENEGRO', 'Montenegrin', 'Montenegro', 'MNE', 'مونتينيغري', ['ME']],
        ['MOROCCO', 'Moroccan', 'Morocco', 'MOROCO', 'مغربي', ['MAR', 'MA', 'MOROCO']],
        ['NAMIBIA', 'Namibian', 'Namibia', 'NAM', 'ناميبي', ['NA']],
        ['NEPAL', 'Nepalese', 'Nepal', 'NPL', 'نيبالي', ['NP']],
        ['NEW_ZEALAND', 'New Zealander', 'New Zealand', 'NZL', 'نيوزيلندي', ['NZ', 'KIWI']],
        ['NIGERIA', 'Nigerian', 'Nigeria', 'NGA', 'نيجيري', ['NG']],
        ['NORWAY', 'Norwegian', 'Norway', 'NOR', 'نرويجي', ['NO']],
        ['OMAN', 'Omani', 'Oman', 'OMN', 'عماني', ['OM']],
        ['PAKISTAN', 'Pakistani', 'Pakistan', 'PAK', 'باكستاني', ['PK']],
        ['PALESTINE', 'Palestinian', 'Palestine', 'PSE', 'فلسطيني', ['PS']],
        ['PANAMA', 'Panamanian', 'Panama', 'PAN', 'بنمي', ['PA']],
        ['PARAGUAY', 'Paraguayan', 'Paraguay', 'PRY', 'باراغواياني', ['PY']],
        ['PERU', 'Peruvian', 'Peru', 'PER', 'بيروفي', ['PE']],
        ['POLAND', 'Polish', 'Poland', 'POL', 'بولندي', ['PL']],
        ['PORTUGAL', 'Portuguese', 'Portugal', 'POR', 'برتغالي', ['PRT', 'PT']],
        ['QATAR', 'Qatari', 'Qatar', 'QAT', 'قطري', ['QA']],
        ['ROMANIA', 'Romanian', 'Romania', 'ROM', 'روماني', ['ROU', 'RO']],
        ['RUSSIA', 'Russian', 'Russia', 'RUS', 'روسي', ['RU', 'RUSSIAN FEDERATION']],
        ['SAUDI_ARABIA', 'Saudi', 'Saudi Arabia', 'KSA', 'سعودي', ['SAUDI', 'SAUDI ARABIAN', 'SA', 'SAU']],
        ['SCOTLAND', 'Scottish', 'Scotland', 'SCO', 'اسكتلندي', []],
        ['SENEGAL', 'Senegalese', 'Senegal', 'SEN', 'سنغالي', ['SN']],
        ['SERBIA', 'Serbian', 'Serbia', 'SRB', 'صربي', ['RS']],
        ['SINGAPORE', 'Singaporean', 'Singapore', 'SGP', 'سنغافوري', ['SG']],
        ['SLOVAKIA', 'Slovak', 'Slovakia', 'SVK', 'سلوفاكي', ['SK']],
        ['SLOVENIA', 'Slovenian', 'Slovenia', 'SVN', 'سلوفيني', ['SI']],
        ['SOMALIA', 'Somali', 'Somalia', 'SOM', 'صومالي', ['SO']],
        ['SOUTH_AFRICA', 'South African', 'South Africa', 'RSA', 'جنوب أفريقي', ['ZAF', 'ZA']],
        ['SOUTH_KOREA', 'South Korean', 'South Korea', 'KOR', 'كوري جنوبي', ['KOREA', 'KOREAN', 'KR']],
        ['SPAIN', 'Spanish', 'Spain', 'SPN', 'إسباني', ['ESP', 'ES']],
        ['SRI_LANKA', 'Sri Lankan', 'Sri Lanka', 'LKA', 'سريلانكي', ['LK']],
        ['SUDAN', 'Sudanese', 'Sudan', 'SDN', 'سوداني', ['SD']],
        ['SWEDEN', 'Swedish', 'Sweden', 'SWED', 'سويدي', ['SWE', 'SE', 'SWED']],
        ['SWITZERLAND', 'Swiss', 'Switzerland', 'SUI', 'سويسري', ['CHE', 'CH']],
        ['SYRIA', 'Syrian', 'Syria', 'SYR', 'سوري', ['SY']],
        ['TAIWAN', 'Taiwanese', 'Taiwan', 'TWN', 'تايواني', ['TW']],
        ['TAJIKISTAN', 'Tajik', 'Tajikistan', 'TJK', 'طاجيكي', ['TJ']],
        ['TANZANIA', 'Tanzanian', 'Tanzania', 'TZA', 'تنزاني', ['TZ']],
        ['THAILAND', 'Thai', 'Thailand', 'THA', 'تايلاندي', ['TH']],
        ['TUNISIA', 'Tunisian', 'Tunisia', 'TUN', 'تونسي', ['TN']],
        ['TURKEY', 'Turkish', 'Turkey', 'TUR', 'تركي', ['TURKIYE', 'TR']],
        ['TURKMENISTAN', 'Turkmen', 'Turkmenistan', 'TKM', 'تركماني', ['TM']],
        ['UGANDA', 'Ugandan', 'Uganda', 'UGA', 'أوغندي', ['UG']],
        ['UKRAINE', 'Ukrainian', 'Ukraine', 'UKR', 'أوكراني', ['UA']],
        ['URUGUAY', 'Uruguayan', 'Uruguay', 'URY', 'أوروغواياني', ['UY']],
        ['UZBEKISTAN', 'Uzbek', 'Uzbekistan', 'UZB', 'أوزبكي', ['UZ']],
        ['VENEZUELA', 'Venezuelan', 'Venezuela', 'VEN', 'فنزويلي', ['VE']],
        ['VIETNAM', 'Vietnamese', 'Vietnam', 'VNM', 'فيتنامي', ['VN']],
        ['WALES', 'Welsh', 'Wales', 'WAL', 'ويلزي', []],
        ['YEMEN', 'Yemeni', 'Yemen', 'YEM', 'يمني', ['YE']],
        ['ZAMBIA', 'Zambian', 'Zambia', 'ZMB', 'زامبي', ['ZM']],
        ['ZIMBABWE', 'Zimbabwean', 'Zimbabwe', 'ZWE', 'زيمبابوي', ['ZW']],
    ];

    usort($raw, static fn(array $a, array $b): int => strcasecmp($a[1], $b[1]));

    $dir = [];
    foreach ($raw as [$code, $dem, $country, $short, $ar, $extra]) {
        $aliases = array_values(array_unique(array_filter(array_merge(
            [strtoupper($code), strtoupper($dem), strtoupper($country), strtoupper($short)],
            array_map('strtoupper', $extra)
        ))));
        $dir[] = [
            'code'       => $code,
            'demonym_en' => $dem,
            'country_en' => $country,
            'short'      => $short,
            'label_en'   => $dem,
            'label_ar'   => $ar,
            'aliases'    => $aliases,
        ];
    }

    return $dir;
}

/**
 * @return array{code:string,short:string,demonym_en:string,country_en:string,label_en:string,label_ar:string}
 */
function sc_erp_canonicalize_nationality(string $rawNat): array
{
    static $lookup = null;
    if ($lookup === null) {
        $lookup = [];
        foreach (sc_erp_get_world_nationalities_directory() as $entry) {
            $meta = [
                'code'       => $entry['code'],
                'short'      => $entry['short'],
                'demonym_en' => $entry['demonym_en'],
                'country_en' => $entry['country_en'],
                'label_en'   => $entry['demonym_en'],
                'label_ar'   => $entry['label_ar'],
            ];
            foreach ($entry['aliases'] as $al) {
                if (!isset($lookup[$al])) {
                    $lookup[$al] = $meta;
                }
            }
            $lookup[strtoupper($entry['code'])] = $meta;
        }
        $lookup['OTHER'] = [
            'code'       => 'OTHER',
            'short'      => 'OTHER',
            'demonym_en' => 'Other Nationality',
            'country_en' => 'Other',
            'label_en'   => 'Other Nationality',
            'label_ar'   => 'جنسيات أخرى',
        ];
    }

    $up = strtoupper(trim($rawNat));
    if ($up === '' || $up === '—' || !preg_match('/[A-Z\p{Arabic}]/u', $up)) {
        return [
            'code'       => 'OTHER',
            'short'      => 'OTHER',
            'demonym_en' => 'Other / Unspecified',
            'country_en' => 'Other / Unspecified',
            'label_en'   => 'Other / Unspecified',
            'label_ar'   => 'غير محدد / أخرى',
        ];
    }
    if (isset($lookup[$up])) {
        return $lookup[$up];
    }
    $stripped = trim((string) preg_replace('/^[0-9.\-\s]+|[0-9.\-\s]+$/', '', $up));
    if ($stripped !== '' && isset($lookup[$stripped])) {
        return $lookup[$stripped];
    }
    if ($stripped === '' || preg_match('/[0-9]/', $up)) {
        return [
            'code'       => 'OTHER',
            'short'      => 'OTHER',
            'demonym_en' => 'Other / Unspecified',
            'country_en' => 'Other / Unspecified',
            'label_en'   => 'Other / Unspecified',
            'label_ar'   => 'غير محدد / أخرى',
        ];
    }
    $title = ucwords(strtolower($stripped));
    return [
        'code'       => $stripped,
        'short'      => mb_substr($stripped, 0, 6, 'UTF-8'),
        'demonym_en' => $title,
        'country_en' => $title,
        'label_en'   => $title,
        'label_ar'   => $title,
    ];
}

/**
 * Ranked Nationalities list sorted strictly from Highest Historical PAX/Bookings (#1) down to Least Frequent.
 *
 * @return list<array<string,mixed>>
 */
function sc_erp_get_ranked_nationalities(PDO $pdo): array
{
    $rows = $pdo->query(
        "SELECT UPPER(TRIM(nationality)) AS raw_nat,
                COUNT(*) AS vouchers_cnt,
                COALESCE(SUM(total_pax), 0) AS pax_cnt
         FROM reservations_fact
         WHERE booking_state != 'CANCELLED' AND TRIM(COALESCE(nationality, '')) != ''
         GROUP BY UPPER(TRIM(nationality))"
    )->fetchAll();

    $agg = [];
    foreach ($rows as $r) {
        $meta = sc_erp_canonicalize_nationality((string) $r['raw_nat']);
        $c    = $meta['code'];
        if ($c === 'OTHER') {
            continue;
        }
        if (!isset($agg[$c])) {
            $agg[$c] = [
                'code'           => $c,
                'short'          => $meta['short'],
                'demonym_en'     => $meta['demonym_en'],
                'country_en'     => $meta['country_en'],
                'label_en'       => $meta['label_en'],
                'label_ar'       => $meta['label_ar'],
                'vouchers_count' => 0,
                'total_pax'      => 0,
            ];
        }
        $agg[$c]['vouchers_count'] += (int) $r['vouchers_cnt'];
        $agg[$c]['total_pax']      += (int) $r['pax_cnt'];
    }

    // Ensure key international diving markets always appear even if 0 historical rows
    foreach (['RUSSIA', 'ITALY', 'UK', 'UKRAINE', 'POLAND', 'EGYPT', 'GERMANY', 'FRANCE', 'SPAIN', 'BELGIUM', 'ROMANIA', 'TURKEY', 'JORDAN', 'SAUDI_ARABIA', 'ALGERIA', 'KAZAKHSTAN', 'SWEDEN', 'NETHERLANDS', 'USA', 'CHINA'] as $seedNat) {
        if (!isset($agg[$seedNat])) {
            $m = sc_erp_canonicalize_nationality($seedNat);
            $agg[$seedNat] = [
                'code'           => $m['code'],
                'short'          => $m['short'],
                'demonym_en'     => $m['demonym_en'],
                'country_en'     => $m['country_en'],
                'label_en'       => $m['label_en'],
                'label_ar'       => $m['label_ar'],
                'vouchers_count' => 0,
                'total_pax'      => 0,
            ];
        }
    }

    $list = array_values($agg);
    usort($list, static function (array $a, array $b): int {
        if ($b['total_pax'] !== $a['total_pax']) {
            return $b['total_pax'] <=> $a['total_pax'];
        }
        return $b['vouchers_count'] <=> $a['vouchers_count'];
    });

    $rank = 1;
    foreach ($list as &$item) {
        $item['rank'] = $rank++;
    }
    unset($item);

    return $list;
}

/**
 * Period Nationality Analytics Report (`nationality_period_report`) for any month or custom `date_from` -> `date_to`.
 *
 * @param array<string,mixed> $q
 * @param array<string,mixed> $user
 * @param list<string> $perms
 * @return array<string,mixed>
 */
function sc_erp_build_nationality_period_report(PDO $pdo, array $q, array $user, array $perms): array
{
    [$scopeSql, $scopeParams] = sc_erp_reservations_role_scope_sql($user, $perms);
    $where  = [$scopeSql, "booking_state != 'CANCELLED'"];
    $params = $scopeParams;

    $month    = strtoupper(trim((string) ($q['month'] ?? 'ALL')));
    $dateFrom = trim((string) ($q['date_from'] ?? ''));
    $dateTo   = trim((string) ($q['date_to'] ?? ''));

    if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
        $where[]  = 'trip_date >= ?';
        $params[] = $dateFrom;
    }
    if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
        $where[]  = 'trip_date <= ?';
        $params[] = $dateTo;
    }
    if ($dateFrom === '' && $dateTo === '' && $month !== '' && $month !== 'ALL' && preg_match('/^\d{4}-\d{2}$/', $month)) {
        $where[]  = '(period_month = ? OR SUBSTR(trip_date, 1, 7) = ?)';
        $params[] = $month;
        $params[] = $month;
    }

    $wSql = implode(' AND ', $where);
    $st = $pdo->prepare(
        "SELECT nationality, trip_name, adults, children, infants, total_pax,
                estimated_revenue_egp, rest_egp_equiv
         FROM reservations_fact
         WHERE {$wSql}"
    );
    $st->execute($params);

    $agg = [];
    $grandPax = 0;
    $grandVouchers = 0;
    $grandRevEgp = 0.0;

    foreach ($st->fetchAll() as $r) {
        $meta = sc_erp_canonicalize_nationality((string) ($r['nationality'] ?? ''));
        $code = $meta['code'];
        if (!isset($agg[$code])) {
            $agg[$code] = [
                'code'           => $code,
                'short'          => $meta['short'],
                'label_en'       => $meta['label_en'],
                'label_ar'       => $meta['label_ar'],
                'vouchers_count' => 0,
                'adults'         => 0,
                'children'       => 0,
                'infants'        => 0,
                'total_pax'      => 0,
                'revenue_egp'    => 0.0,
                'rest_egp'       => 0.0,
                'trips_counter'  => [],
            ];
        }
        $pax = (int) ($r['total_pax'] ?? 0);
        $rev = (float) ($r['estimated_revenue_egp'] ?? 0.0);
        $agg[$code]['vouchers_count']++;
        $agg[$code]['adults']      += (int) ($r['adults'] ?? 0);
        $agg[$code]['children']    += (int) ($r['children'] ?? 0);
        $agg[$code]['infants']     += (int) ($r['infants'] ?? 0);
        $agg[$code]['total_pax']   += $pax;
        $agg[$code]['revenue_egp']  = round($agg[$code]['revenue_egp'] + $rev, 2);
        $agg[$code]['rest_egp']     = round($agg[$code]['rest_egp'] + (float) ($r['rest_egp_equiv'] ?? 0.0), 2);
        $tName = trim(sc_erp_scrub_utf8((string) ($r['trip_name'] ?? '')));
        if ($tName !== '') {
            $agg[$code]['trips_counter'][$tName] = ($agg[$code]['trips_counter'][$tName] ?? 0) + max(1, $pax);
        }
        $grandPax      += $pax;
        $grandVouchers += 1;
        $grandRevEgp    = round($grandRevEgp + $rev, 2);
    }

    $rowsOut = array_values($agg);
    usort($rowsOut, static function (array $a, array $b): int {
        return $b['total_pax'] !== $a['total_pax']
            ? ($b['total_pax'] <=> $a['total_pax'])
            : ($b['vouchers_count'] <=> $a['vouchers_count']);
    });

    $deskOnly = function_exists('sc_erp_is_reservation_or_operation_desk_only')
        && sc_erp_is_reservation_or_operation_desk_only($user, $perms);
    $canSeeCost = function_exists('sc_erp_can_view_trip_costs')
        ? sc_erp_can_view_trip_costs($user, $perms)
        : true;

    $rank = 1;
    foreach ($rowsOut as &$item) {
        arsort($item['trips_counter']);
        $topTrip = array_key_first($item['trips_counter']) ?: '—';
        unset($item['trips_counter']);
        $item['rank']          = $rank++;
        $item['top_trip']      = $topTrip;
        $item['pax_share_pct'] = $grandPax > 0 ? round(($item['total_pax'] / $grandPax) * 100.0, 2) : 0.0;
        if ($deskOnly) {
            unset($item['revenue_egp']);
        }
    }
    unset($item);

    $resPayload = [
        'ok'                  => true,
        'month'               => $month,
        'date_from'           => $dateFrom,
        'date_to'             => $dateTo,
        'can_view_trip_costs' => $canSeeCost && !$deskOnly,
        'total_vouchers'      => $grandVouchers,
        'total_pax'           => $grandPax,
        'nationalities'       => $rowsOut,
    ];
    if (!$deskOnly) {
        $resPayload['total_revenue_egp'] = $grandRevEgp;
    }
    return $resPayload;
}

/**
 * Return all active Boats & External Executors (`executors_directory`) enriched with historical/live trip counts.
 *
 * @return list<array<string,mixed>>
 */
function sc_erp_get_executors_directory(PDO $pdo, bool $canSeeCost = true): array
{
    sc_erp_ensure_v314_schema($pdo);
    $execRows = $pdo->query(
        "SELECT * FROM executors_directory WHERE is_active = 1
         ORDER BY CASE executor_type
             WHEN 'PARTNER_BOAT' THEN 0
             WHEN 'OWN_BOAT' THEN 1
             WHEN 'SPEEDBOAT' THEN 2
             WHEN 'BEACH_CENTER' THEN 3
             WHEN 'EXTERNAL_BOAT' THEN 4
             ELSE 5
         END, display_name ASC"
    )->fetchAll();

    // Count trips across raw `executor` tokens in `reservations_fact`
    $rawCounts = [];
    $cSt = $pdo->query(
        "SELECT UPPER(TRIM(executor)) AS ex_tok,
                COUNT(*) AS cnt,
                COALESCE(SUM(total_pax), 0) AS pax,
                ROUND(COALESCE(SUM(rest_cut_from_supplier_egp), 0), 2) AS rest_cut_egp
         FROM reservations_fact
         WHERE booking_state != 'CANCELLED' AND TRIM(COALESCE(executor, '')) != ''
         GROUP BY UPPER(TRIM(executor))"
    );
    foreach (($cSt ? $cSt->fetchAll() : []) as $cr) {
        $rawCounts[(string) $cr['ex_tok']] = $cr;
    }

    foreach ($execRows as &$ex) {
        $tokens = array_unique(array_filter(array_map(
            static fn(string $s): string => strtoupper(trim($s)),
            array_merge([(string) $ex['display_name'], (string) $ex['executor_code']], explode(',', (string) ($ex['aliases_csv'] ?? '')))
        )));
        $tCnt = 0;
        $tPax = 0;
        $rCut = 0.0;
        foreach ($tokens as $tk) {
            if (isset($rawCounts[$tk])) {
                $tCnt += (int) $rawCounts[$tk]['cnt'];
                $tPax += (int) $rawCounts[$tk]['pax'];
                $rCut += (float) $rawCounts[$tk]['rest_cut_egp'];
            }
        }
        $ex['trips_count']          = $tCnt;
        $ex['total_pax']            = $tPax;
        $ex['is_external_supplier'] = ($ex['executor_type'] === 'EXTERNAL_LAND_SUPPLIER' || $ex['executor_type'] === 'EXTERNAL_BOAT');
        if ($canSeeCost) {
            $ex['rest_collected_cut_egp'] = round($rCut, 2);
        } else {
            unset($ex['rest_collected_cut_egp'], $ex['default_launch_cost_egp']);
        }
    }
    unset($ex);

    return $execRows;
}

/**
 * Quick-add a new Boat or External Executor (`➕ Add Other Boat / Executor`) and optionally create a linked External Supplier.
 *
 * @param array<string,mixed> $in
 * @param array<string,mixed> $actor
 * @return array<string,mixed>
 */
function sc_erp_quick_add_executor(PDO $pdo, array $in, array $actor): array
{
    sc_erp_ensure_v314_schema($pdo);
    $disp = strtoupper(trim((string) ($in['display_name'] ?? ($in['name_en'] ?? ''))));
    if ($disp === '') {
        throw new InvalidArgumentException('Executor / Boat name is required.');
    }
    $nameAr = trim((string) ($in['name_ar'] ?? '')) ?: $disp;
    $exType = strtoupper(trim((string) ($in['executor_type'] ?? 'EXTERNAL_BOAT')));
    if (!in_array($exType, ['OWN_BOAT', 'PARTNER_BOAT', 'SPEEDBOAT', 'BEACH_CENTER', 'EXTERNAL_BOAT', 'EXTERNAL_LAND_SUPPLIER'], true)) {
        $exType = 'EXTERNAL_BOAT';
    }
    $slug = (string) preg_replace('/[^A-Z0-9]+/', '_', $disp);
    $code = trim((string) ($in['executor_code'] ?? '')) ?: trim($slug, '_');
    if ($code === '') {
        $code = 'EXEC_' . random_int(100, 999);
    }

    $supCode = strtoupper(trim((string) ($in['linked_supplier_code'] ?? '')));
    $now     = gmdate('Y-m-d H:i:s');
    $actorU  = (string) ($actor['username'] ?? 'STAFF');

    if ($supCode === '' && in_array($exType, ['EXTERNAL_LAND_SUPPLIER', 'EXTERNAL_BOAT'], true)) {
        $supCode = 'AP_' . substr($code, 0, 22);
        $catCode = $exType === 'EXTERNAL_BOAT' ? 'MARINE_CHARTER' : 'EXCURSIONS';
        $pdo->prepare(
            "INSERT OR IGNORE INTO suppliers_directory
             (supplier_code, name_en, name_ar, category_code, payment_terms, sheet_tab_name, is_active, updated_by, updated_at)
             VALUES (?,?,?,?, 'Monthly Invoice Less Collected Rest', ?, 1, ?, ?)"
        )->execute([$supCode, $disp, $nameAr, $catCode, $disp, $actorU, $now]);
    }

    $pdo->prepare(
        "INSERT OR REPLACE INTO executors_directory
         (executor_code, display_name, name_ar, executor_type, linked_supplier_code, aliases_csv, is_active, created_by, updated_at)
         VALUES (?,?,?,?,?,?, 1, ?, ?)"
    )->execute([$code, $disp, $nameAr, $exType, $supCode, $disp, $actorU, $now]);

    return [
        'executor_code'        => $code,
        'display_name'         => $disp,
        'name_ar'              => $nameAr,
        'executor_type'        => $exType,
        'linked_supplier_code' => $supCode,
    ];
}

/**
 * Quick-add a new External Trip Supplier (`➕ Add External Supplier`) for Cairo, Luxor, Desert Safari, Quad Bike, etc.
 *
 * @param array<string,mixed> $in
 * @param array<string,mixed> $actor
 * @return array<string,mixed>
 */
function sc_erp_quick_add_external_supplier(PDO $pdo, array $in, array $actor): array
{
    sc_erp_ensure_v314_schema($pdo);
    $nameEn = trim((string) ($in['name_en'] ?? ''));
    if ($nameEn === '') {
        throw new InvalidArgumentException('Supplier name is required.');
    }
    $nameAr  = trim((string) ($in['name_ar'] ?? '')) ?: $nameEn;
    $catCode = strtoupper(trim((string) ($in['category_code'] ?? 'EXCURSIONS')));
    $phone   = trim((string) ($in['phone'] ?? ''));
    $contact = trim((string) ($in['contact_person'] ?? ''));
    $tabName = strtoupper(trim((string) ($in['sheet_tab_name'] ?? ''))) ?: strtoupper(substr((string) preg_replace('/[^a-zA-Z0-9 ]/', '', $nameEn), 0, 16));
    $slug    = strtoupper((string) preg_replace('/[^A-Z0-9]+/', '_', strtoupper($nameEn)));
    $supCode = strtoupper(trim((string) ($in['supplier_code'] ?? '')));
    if ($supCode === '') {
        $supCode = 'AP_' . substr(trim($slug, '_'), 0, 20);
    } elseif (!str_starts_with($supCode, 'AP_')) {
        $supCode = 'AP_' . $supCode;
    }

    $now    = gmdate('Y-m-d H:i:s');
    $actorU = (string) ($actor['username'] ?? 'STAFF');

    $pdo->prepare(
        "INSERT OR REPLACE INTO suppliers_directory
         (supplier_code, name_en, name_ar, category_code, contact_person, phone, whatsapp, settlement_currency, payment_terms, sheet_tab_name, is_active, updated_by, updated_at)
         VALUES (?,?,?,?,?,?,?, 'EGP', 'Monthly Invoice Less Collected Rest', ?, 1, ?, ?)"
    )->execute([$supCode, $nameEn, $nameAr, $catCode, $contact, $phone, $phone, $tabName, $actorU, $now]);

    // Also register in `executors_directory` so this External Supplier appears in `EXCUTER` dropdown & Executor Ledger!
    $exCode = substr(trim($slug, '_'), 0, 24) ?: substr($supCode, 3);
    $pdo->prepare(
        "INSERT OR REPLACE INTO executors_directory
         (executor_code, display_name, name_ar, executor_type, linked_supplier_code, aliases_csv, is_active, created_by, updated_at)
         VALUES (?,?,?, 'EXTERNAL_LAND_SUPPLIER', ?, ?, 1, ?, ?)"
    )->execute([$exCode, $tabName, $nameAr, $supCode, $tabName . ',' . strtoupper($nameEn), $actorU, $now]);

    return [
        'supplier_code'  => $supCode,
        'name_en'        => $nameEn,
        'name_ar'        => $nameAr,
        'category_code'  => $catCode,
        'sheet_tab_name' => $tabName,
        'executor_code'  => $exCode,
    ];
}

/**
 * Quick-add a new Official Catalog Trip / External Excursion (`➕ Add Other Trip & Connect to Supplier`)
 * without mutating `products_catalog` (preserving 3-way `data/catalog.php` invariant!).
 *
 * @param array<string,mixed> $in
 * @param array<string,mixed> $actor
 * @return array<string,mixed>
 */
function sc_erp_quick_add_catalog_trip(PDO $pdo, array $in, array $actor): array
{
    sc_erp_ensure_v314_schema($pdo);
    $nameEn = trim((string) ($in['name_en'] ?? ($in['unified_name_en'] ?? '')));
    if ($nameEn === '') {
        throw new InvalidArgumentException('Trip name is required.');
    }
    $nameAr  = trim((string) ($in['name_ar'] ?? ($in['unified_name_ar'] ?? ''))) ?: $nameEn;
    $catCode = strtoupper(trim((string) ($in['category_code'] ?? 'EXCURSIONS')));
    $supCode = strtoupper(trim((string) ($in['supplier_code'] ?? 'SEA_COLLEGE')));

    // Support creating a brand-new External Supplier inline in the same modal/request!
    if (($supCode === 'NEW_SUPPLIER' || $supCode === '__NEW__') && trim((string) ($in['new_supplier_name_en'] ?? '')) !== '') {
        $createdSup = sc_erp_quick_add_external_supplier($pdo, [
            'name_en'       => (string) $in['new_supplier_name_en'],
            'name_ar'       => (string) ($in['new_supplier_name_ar'] ?? $in['new_supplier_name_en']),
            'category_code' => $catCode,
            'phone'         => (string) ($in['new_supplier_phone'] ?? ''),
        ], $actor);
        $supCode = (string) $createdSup['supplier_code'];
    }

    $supRowSt = $pdo->prepare('SELECT * FROM suppliers_directory WHERE LOWER(supplier_code) = LOWER(?) LIMIT 1');
    $supRowSt->execute([$supCode]);
    $supRow  = $supRowSt->fetch() ?: null;
    $supCode = $supRow ? (string) $supRow['supplier_code'] : ($supCode !== '' ? $supCode : 'SEA_COLLEGE');
    $supName = $supRow ? (string) ($supRow['sheet_tab_name'] ?: $supRow['name_en']) : 'SEA COLLEGE';

    $isExternal = ($supCode !== 'SEA_COLLEGE' && str_starts_with($supCode, 'AP_'));
    $saleMode   = trim((string) ($in['sale_mode'] ?? '')) !== ''
        ? strtoupper(trim((string) $in['sale_mode']))
        : ($isExternal ? 'OUT_SIDE' : 'INSHEET');
    $commRate   = $saleMode === 'OUT_SIDE' ? 0.25 : 0.10;

    $adlSellEur = max(0.0, round((float) ($in['adult_sell_eur'] ?? ($in['price_eur'] ?? 50.0)), 2));
    $chdSellEur = array_key_exists('child_sell_eur', $in) && $in['child_sell_eur'] !== ''
        ? max(0.0, round((float) $in['child_sell_eur'], 2))
        : round($adlSellEur * 0.5, 2);
    $infSellEur = max(0.0, round((float) ($in['infant_sell_eur'] ?? 0.0), 2));

    $adlCostEgp = max(0.0, round((float) ($in['adult_cost_egp'] ?? 0.0), 2));
    $chdCostEgp = array_key_exists('child_cost_egp', $in) && $in['child_cost_egp'] !== ''
        ? max(0.0, round((float) $in['child_cost_egp'], 2))
        : round($adlCostEgp * 0.5, 2);
    $infCostEgp = max(0.0, round((float) ($in['infant_cost_egp'] ?? 0.0), 2));

    $rawTripCode = strtolower(trim((string) ($in['trip_code'] ?? '')));
    if ($rawTripCode === '') {
        $slug = strtolower((string) preg_replace('/[^a-zA-Z0-9]+/', '-', $nameEn));
        $rawTripCode = 'ext-' . trim(substr($slug, 0, 24), '-') . '-' . random_int(10, 99);
    }

    // Choose a verified existing WebP cover so catalog photo audits always return HTTP 200 WebP!
    $upName = strtoupper($nameEn);
    $coverWebp = '/assets/images/excursions/safari-quad-buggy-sinai.webp';
    if (str_contains($upName, 'LUXOR') || str_contains($upName, 'PLANE') || str_contains($upName, 'FLIGHT')) {
        $coverWebp = '/assets/images/excursions/cairo-luxor-vip-flight.webp';
    } elseif (str_contains($upName, 'CAIRO') || str_contains($upName, 'PYRAMID') || str_contains($upName, 'MUSEUM')) {
        $coverWebp = '/assets/images/excursions/cairo-pyramids-museum-bus.webp';
    } elseif (str_contains($upName, 'HORSE')) {
        $coverWebp = '/assets/images/excursions/sharm-beach-desert-horse-riding.webp';
    } elseif (str_contains($upName, 'CAMEL') || str_contains($upName, 'DINNER') || str_contains($upName, 'STAR')) {
        $coverWebp = '/assets/images/excursions/safari-camel-bedouin-dinner.webp';
    } elseif (str_contains($upName, 'DAHAB') || str_contains($upName, 'CANYON')) {
        $coverWebp = '/assets/images/excursions/dahab-blue-hole-colored-canyon.webp';
    } elseif (str_contains($upName, 'DOLPHIN')) {
        $coverWebp = '/assets/images/excursions/sharm-dolphin-swim-show.webp';
    } elseif (str_contains($upName, 'SUBMARINE')) {
        $coverWebp = '/assets/images/excursions/sharm-submarine-glassboat.webp';
    }

    $pdo->prepare(
        "INSERT OR REPLACE INTO master_trips_catalog
         (trip_code, unified_name_en, unified_name_ar, category_code, supplier_code, supplier_name,
          sale_mode, comm_rate, adult_sell_eur, child_sell_eur, infant_sell_eur,
          adult_cost_egp, child_cost_egp, infant_cost_egp, is_website_public, cover_webp, aliases_json)
         VALUES (?,?,?,?,?,?, ?,?, ?,?,?, ?,?,?, 0, ?, ?)"
    )->execute([
        $rawTripCode, $nameEn, $nameAr, $catCode, $supCode, $supName,
        $saleMode, $commRate, $adlSellEur, $chdSellEur, $infSellEur,
        $adlCostEgp, $chdCostEgp, $infCostEgp, $coverWebp, json_encode([strtoupper($nameEn)]),
    ]);

    // Also upsert into `trip_supplier_cost_items` so Accounting can edit & audit its supplier tariff anytime!
    $costItemCode = 'TRIP-' . strtoupper((string) preg_replace('/[^A-Z0-9]+/', '-', strtoupper($rawTripCode)));
    $now    = gmdate('Y-m-d H:i:s');
    $actorU = (string) ($actor['username'] ?? 'STAFF');
    $pdo->prepare(
        "INSERT OR REPLACE INTO trip_supplier_cost_items
         (item_code, linked_trip_code, category_group, supplier_code, name_en, name_ar, pricing_basis, capacity_pax, cost_currency,
          adult_cost_orig, child_cost_orig, infant_cost_orig, unit_cost_orig,
          adult_cost_egp, child_cost_egp, infant_cost_egp, unit_cost_egp,
          adult_sell_eur, child_sell_eur, infant_sell_eur, unit_sell_eur,
          sale_mode, is_safari_component, sheet_formula_note, is_active, updated_by, updated_at)
         VALUES (?,?,?,?,?,?, 'PER_PAX', 1, 'EGP', ?,?,?,?, ?,?,?,?, ?,?,?,?, ?, 0, 'Connected Supplier Catalog Trip', 1, ?, ?)"
    )->execute([
        $costItemCode, $rawTripCode, $catCode, $supCode, $nameEn, $nameAr,
        $adlCostEgp, $chdCostEgp, $infCostEgp, $adlCostEgp,
        $adlCostEgp, $chdCostEgp, $infCostEgp, $adlCostEgp,
        $adlSellEur, $chdSellEur, $infSellEur, $adlSellEur,
        $saleMode, $actorU, $now,
    ]);

    return [
        'trip_code'        => $rawTripCode,
        'cost_item_code'   => $costItemCode,
        'name_en'          => $nameEn,
        'name_ar'          => $nameAr,
        'category_code'    => $catCode,
        'supplier_code'    => $supCode,
        'supplier_name'    => $supName,
        'sale_mode'        => $saleMode,
        'adult_sell_eur'   => $adlSellEur,
        'child_sell_eur'   => $chdSellEur,
        'adult_cost_egp'   => $adlCostEgp,
        'child_cost_egp'   => $chdCostEgp,
        'is_external_trip' => $isExternal,
    ];
}

/**
 * Persist an additional (or primary) Supplier link for any Trip in `trip_supplier_links`
 * so the Reservation Form shows only suppliers connected to that trip.
 *
 * @param array<string,mixed> $in
 * @param array<string,mixed> $actor
 * @return array<string,mixed>
 */
function sc_erp_link_supplier_to_trip(PDO $pdo, array $in, array $actor, bool $canSeeCost = false): array
{
    sc_erp_ensure_v314_schema($pdo);
    $tripCode = trim((string) ($in['trip_code'] ?? ''));
    if ($tripCode === '') {
        throw new InvalidArgumentException('Trip code is required.');
    }

    $supCode = strtoupper(trim((string) ($in['supplier_code'] ?? '')));
    if ($supCode === 'NEW_SUPPLIER' || $supCode === '__NEW__') {
        if (!$canSeeCost) {
            throw new RuntimeException('Restricted: creating a new external supplier requires Owner, General Manager, Chief Accountant, or Accounting Manager role.');
        }
        $newSupName = trim((string) ($in['new_supplier_name_en'] ?? ''));
        if ($newSupName === '') {
            throw new InvalidArgumentException('New supplier name is required.');
        }
        $createdSup = sc_erp_quick_add_external_supplier($pdo, [
            'name_en'       => $newSupName,
            'name_ar'       => trim((string) ($in['new_supplier_name_ar'] ?? '')) ?: $newSupName,
            'category_code' => strtoupper(trim((string) ($in['category_code'] ?? 'EXCURSIONS'))),
            'phone'         => trim((string) ($in['new_supplier_phone'] ?? '')),
        ], $actor);
        $supCode = (string) $createdSup['supplier_code'];
    }
    if ($supCode === '') {
        throw new InvalidArgumentException('Supplier code is required.');
    }

    $supSt = $pdo->prepare('SELECT * FROM suppliers_directory WHERE LOWER(supplier_code) = LOWER(?) AND is_active = 1 LIMIT 1');
    $supSt->execute([$supCode]);
    $supRow = $supSt->fetch();
    if (!$supRow) {
        throw new InvalidArgumentException('Selected supplier was not found in active suppliers directory.');
    }
    $canonSup = (string) $supRow['supplier_code'];
    $supName  = (string) ($supRow['sheet_tab_name'] ?: $supRow['name_en']);
    $isPrim   = !empty($in['set_primary']) ? 1 : 0;
    $now      = gmdate('Y-m-d H:i:s');
    $actorU   = (string) ($actor['username'] ?? 'STAFF');

    $pdo->prepare(
        "INSERT OR REPLACE INTO trip_supplier_links
         (trip_code, supplier_code, is_primary, created_by, updated_at)
         VALUES (?,?,?,?,?)"
    )->execute([$tripCode, $canonSup, $isPrim, $actorU, $now]);

    if ($isPrim === 1) {
        $pdo->prepare(
            'UPDATE master_trips_catalog SET supplier_code = ?, supplier_name = ? WHERE LOWER(trip_code) = LOWER(?)'
        )->execute([$canonSup, $supName, $tripCode]);
    }

    return [
        'trip_code'     => $tripCode,
        'supplier_code' => $canonSup,
        'supplier_name' => $supName,
        'is_primary'    => $isPrim === 1,
    ];
}

/**
 * Resolve normalized primary supplier, default executor, allowed related `supplier_code`s,
 * and allowed related `display_name` executors for a specific trip.
 *
 * @param array<string,array<string,mixed>> $activeSupMap
 * @param list<array<string,mixed>> $execRows
 * @param array<string,list<string>> $explicitLinksByTrip
 * @param array<string,list<string>> $costItemSupsByTrip
 * @return array{supplier_code:string,supplier_name:string,default_executor:string,is_external_trip:bool,is_safari_family:bool,related_supplier_codes:list<string>,related_executors:list<string>}
 */
function sc_erp_resolve_trip_related_suppliers_and_executors(
    string $tripCode,
    string $nameEn,
    string $catGroup,
    string $rawSupCode,
    string $rawSupName,
    string $saleMode,
    array $activeSupMap,
    array $execRows,
    array $explicitLinksByTrip,
    array $costItemSupsByTrip
): array {
    $tcLow         = strtolower(trim($tripCode));
    $upN           = strtoupper($tripCode . ' ' . $nameEn);
    $isCanyonDahab = (bool) preg_match('/\b(DAHAB|CANYON)\b|BLUE\s*HOLE/', $upN);
    $isSaf         = !$isCanyonDahab
        && !str_contains($tcLow, 'bundle-stars')
        && (bool) preg_match('/\b(SAFARI|QUAD|BUGGY|MOTO|CAMEL|HORSE|BEDOUIN)\b|STAR[\s_-]*GAZ/i', $upN);

    $supCd = strtoupper(trim($rawSupCode ?: 'SEA_COLLEGE'));
    if ($supCd === 'AP_WATERSPORTS_SAFARI') {
        $supCd = $isSaf ? 'AP_BAKAR' : 'AP_SHARMINA';
    } elseif ($supCd === 'AP_THISTLEGORM') {
        $supCd = 'AP_THISTLE_GORM';
    }
    if ($supCd === '' || !isset($activeSupMap[$supCd])) {
        if ($isCanyonDahab && isset($activeSupMap['AP_A_SAAD'])) {
            $supCd = 'AP_A_SAAD';
        } elseif (str_contains($upN, 'HORSE') && !preg_match('/QUAD|BUGGY/', $upN) && isset($activeSupMap['AP_HORSE'])) {
            $supCd = 'AP_HORSE';
        } elseif ($isSaf && isset($activeSupMap['AP_BAKAR'])) {
            $supCd = 'AP_BAKAR';
        } elseif (preg_match('/\b(CATHERINE|MOSES)\b/', $upN) && isset($activeSupMap['AP_A_SAAD'])) {
            $supCd = 'AP_A_SAAD';
        } elseif (str_contains($upN, 'DOLPHIN') && isset($activeSupMap['AP_DOLPHIN'])) {
            $supCd = 'AP_DOLPHIN';
        } elseif ((str_contains($upN, 'SUBMARINE') || str_contains($upN, 'SEASCOPE')) && isset($activeSupMap['AP_SUBMARINE'])) {
            $supCd = 'AP_SUBMARINE';
        } elseif (str_contains($upN, 'DINNER') && !str_contains($upN, 'BEDOUIN') && isset($activeSupMap['AP_DINNER'])) {
            $supCd = 'AP_DINNER';
        } elseif (preg_match('/PARASAIL|BANANA|TUBE|SOFA|GLASS/', $upN) && isset($activeSupMap['AP_SHARMINA'])) {
            $supCd = 'AP_SHARMINA';
        } elseif (str_contains($upN, 'LUXOR') && isset($activeSupMap['AP_LUXOR_TOURS'])) {
            $supCd = 'AP_LUXOR_TOURS';
        } elseif ((str_contains($upN, 'PETRA') || (str_contains($upN, 'CAIRO') && preg_match('/PLANE|FLIGHT/', $upN))) && isset($activeSupMap['AP_ONE_TOUR'])) {
            $supCd = 'AP_ONE_TOUR';
        } elseif ((str_contains($upN, 'CAIRO') || (preg_match('/\bRAS\b/', $upN) && preg_match('/\b(BUS|LAND)\b/', $upN))) && isset($activeSupMap['AP_A_SAAD'])) {
            $supCd = 'AP_A_SAAD';
        } elseif (str_contains($upN, 'THISTLEGORM') && isset($activeSupMap['AP_THISTLE_GORM'])) {
            $supCd = 'AP_THISTLE_GORM';
        } else {
            $supCd = 'SEA_COLLEGE';
        }
    }

    // Strict business rule: Canyon & Blue Hole Dahab maps strictly to Ahmed Saad (`AP_A_SAAD`) by default
    if ($isCanyonDahab && ($supCd === '' || $supCd === 'SEA_COLLEGE' || $supCd === 'AP_BAKAR' || $supCd === 'AP_HORSE') && isset($activeSupMap['AP_A_SAAD'])) {
        $supCd = 'AP_A_SAAD';
    }

    $supName = isset($activeSupMap[$supCd])
        ? (string) (($activeSupMap[$supCd]['sheet_tab_name'] ?: $activeSupMap[$supCd]['name_en']))
        : ($rawSupName !== '' ? $rawSupName : 'SEA COLLEGE');
    $isExt = ($supCd !== 'SEA_COLLEGE' && str_starts_with($supCd, 'AP_'));

    $execBySup = [];
    $allExecDispUpper = [];
    foreach ($execRows as $er) {
        $ls = strtoupper(trim((string) ($er['linked_supplier_code'] ?? '')));
        $dn = (string) $er['display_name'];
        $allExecDispUpper[strtoupper($dn)] = $dn;
        if ($ls !== '') {
            if (!isset($execBySup[$ls])) {
                $execBySup[$ls] = [];
            }
            $execBySup[$ls][] = $dn;
        }
    }

    $defaultExecOverrides = [
        'AP_BAKAR'       => 'BAKAR',
        'AP_HORSE'       => 'HORSE',
        'AP_A_SAAD'      => 'A.SAAD',
        'AP_ONE_TOUR'    => 'ONE TOURS',
        'AP_LUXOR_TOURS' => 'LUXOR TOURS',
        'AP_DOLPHIN'     => 'DOLPHIN',
        'AP_SUBMARINE'   => 'SUBMARINE',
        'AP_SHARMINA'    => 'SHARMINA',
        'AP_DINNER'      => 'DINNER CRUISE',
        'AP_DINNER_CRUISE' => 'DINNER CRUISE',
        'AP_INFINITY'    => 'INFINTY',
        'AP_HADY_FANAR'  => 'FANAR',
    ];
    $defaultExecutor = '';
    if ($isExt) {
        if (isset($defaultExecOverrides[$supCd]) && isset($allExecDispUpper[strtoupper($defaultExecOverrides[$supCd])])) {
            $defaultExecutor = $allExecDispUpper[strtoupper($defaultExecOverrides[$supCd])];
        } elseif (!empty($execBySup[$supCd])) {
            $defaultExecutor = $execBySup[$supCd][0];
        } else {
            $defaultExecutor = strtoupper($supName);
        }
    }

    $familySups  = [];
    $familyExecs = [];
    $nonMarineExternalBoats = ['DESOKI', 'HILTON', 'INFINTY'];
    $marineBoatExecs = [];
    $beachExecs      = [];
    $speedboatExecs  = [];
    $customMarineSups = [];

    foreach ($execRows as $er) {
        $et = strtoupper((string) ($er['executor_type'] ?? ''));
        $dn = (string) $er['display_name'];
        $dnUp = strtoupper($dn);
        $ls = strtoupper(trim((string) ($er['linked_supplier_code'] ?? '')));
        $cb = strtoupper(trim((string) ($er['created_by'] ?? 'SYSTEM')));
        if ($et === 'BEACH_CENTER') {
            $beachExecs[] = $dn;
        }
        if ($et === 'SPEEDBOAT') {
            $speedboatExecs[] = $dn;
        }
        if (in_array($et, ['PARTNER_BOAT', 'OWN_BOAT', 'SPEEDBOAT', 'BEACH_CENTER'], true)
            || ($et === 'EXTERNAL_BOAT' && !in_array($dnUp, $nonMarineExternalBoats, true))
        ) {
            $marineBoatExecs[] = $dn;
            if ($et === 'EXTERNAL_BOAT' && $cb !== 'SYSTEM' && $ls !== '' && isset($activeSupMap[$ls])) {
                $customMarineSups[] = $ls;
            }
        }
    }

    if (str_contains($upN, 'HORSE') && !preg_match('/QUAD|BUGGY/', $upN)) {
        $familySups  = ['AP_HORSE', 'AP_BAKAR'];
        $familyExecs = ['HORSE', 'BAKAR'];
    } elseif ($isSaf) {
        $familySups  = ['AP_BAKAR', 'AP_HORSE'];
        $familyExecs = ['BAKAR', 'HORSE'];
    } elseif ($isCanyonDahab) {
        $familySups  = ['AP_A_SAAD'];
        $familyExecs = ['A.SAAD'];
    } elseif (preg_match('/\b(CATHERINE|MOSES)\b/', $upN)) {
        $familySups  = ['AP_A_SAAD'];
        $familyExecs = ['A.SAAD'];
    } elseif (str_contains($upN, 'DOLPHIN')) {
        $familySups  = ['AP_DOLPHIN'];
        $familyExecs = ['DOLPHIN', 'DESOKI'];
    } elseif (str_contains($upN, 'SUBMARINE') || str_contains($upN, 'SEASCOPE')) {
        $familySups  = ['AP_SUBMARINE'];
        $familyExecs = ['SUBMARINE', 'UNITED'];
    } elseif (str_contains($upN, 'DINNER') && !str_contains($upN, 'BEDOUIN')) {
        $familySups  = ['AP_DINNER', 'AP_DINNER_CRUISE'];
        $familyExecs = ['DINNER CRUISE'];
    } elseif (preg_match('/PARASAIL|BANANA|TUBE|SOFA|GLASS/', $upN)) {
        $familySups  = ['AP_SHARMINA'];
        $familyExecs = ['SHARMINA', 'HILTON'];
    } elseif (preg_match('/\b(SPEED|ZODIAC|YOUANA)\b/', $upN)) {
        $familySups  = ['SEA_COLLEGE', 'AP_SHARMINA'];
        $familyExecs = array_merge($speedboatExecs, ['SEA COLLEGE', 'SHARMINA', 'HILTON']);
    } elseif (str_contains($upN, 'LUXOR') || str_contains($upN, 'PETRA')
        || (str_contains($upN, 'CAIRO') && preg_match('/PLANE|FLIGHT/', $upN))
    ) {
        if (str_contains($upN, 'LUXOR')) {
            $familySups  = preg_match('/PLANE|FLIGHT/', $upN) ? ['AP_LUXOR_TOURS', 'AP_ONE_TOUR'] : ['AP_LUXOR_TOURS'];
            $familyExecs = preg_match('/PLANE|FLIGHT/', $upN) ? ['LUXOR TOURS', 'ONE TOURS'] : ['LUXOR TOURS'];
        } else {
            $familySups  = ['AP_ONE_TOUR'];
            $familyExecs = ['ONE TOURS'];
        }
    } elseif (str_contains($upN, 'CAIRO')) {
        $familySups  = ['AP_A_SAAD', 'AP_ONE_TOUR'];
        $familyExecs = ['A.SAAD', 'ONE TOURS'];
    } elseif (preg_match('/\bRAS\b/', $upN) && preg_match('/\b(BUS|LAND)\b/', $upN) && !str_contains($upN, 'YACHT')) {
        $familySups  = ['AP_A_SAAD'];
        $familyExecs = ['A.SAAD'];
    } elseif (str_contains($upN, 'THISTLEGORM')) {
        $familySups  = ['AP_THISTLE_GORM', 'SEA_COLLEGE', 'AP_EXTERNAL_BOATS'];
        $familyExecs = $marineBoatExecs;
    } elseif (preg_match('/\b(SHORE|BEACH|HOUSE REEF)\b/', $upN) && !str_contains($upN, 'HORSE') && !str_contains($upN, 'BOAT') && !str_contains($upN, 'YACHT')) {
        $familySups  = ['SEA_COLLEGE', 'AP_HADY_FANAR', 'AP_MILLINIOM'];
        $familyExecs = array_merge($beachExecs, ['SEA COLLEGE']);
    } elseif ($isExt) {
        // Custom/other external trip: primary supplier + explicit links/executors only
        $familySups  = [$supCd];
        $familyExecs = $execBySup[$supCd] ?? [];
    } else {
        // Default Marine / Yacht / Diving / PADI Courses / Private Boats / Companion Yacht / UW Photo
        $familySups  = array_merge(['SEA_COLLEGE', 'AP_EXTERNAL_BOATS', 'AP_SPHINX', 'AP_ELNAHAS'], $customMarineSups);
        $familyExecs = $marineBoatExecs;
    }

    $explicitSups = $explicitLinksByTrip[$tcLow] ?? [];
    $costSups     = $isCanyonDahab ? [] : ($costItemSupsByTrip[$tcLow] ?? []);
    $orderedSups  = [];
    foreach (array_merge([$supCd], $explicitSups, $costSups, $familySups) as $sc) {
        $scUp = strtoupper(trim((string) $sc));
        if ($scUp === 'AP_WATERSPORTS_SAFARI') {
            $scUp = $isSaf ? 'AP_BAKAR' : 'AP_SHARMINA';
        } elseif ($scUp === 'AP_THISTLEGORM') {
            $scUp = 'AP_THISTLE_GORM';
        }
        if ($isCanyonDahab && in_array($scUp, ['AP_BAKAR', 'AP_HORSE', 'AP_SHARMINA'], true) && !in_array($scUp, $explicitSups, true)) {
            continue;
        }
        if ($scUp !== '' && isset($activeSupMap[$scUp]) && !in_array($scUp, $orderedSups, true)) {
            $orderedSups[] = $scUp;
        }
    }

    // Build ordered unique related_executors from active directory tokens + linked supplier executors
    $orderedExecs = [];
    foreach ($familyExecs as $fe) {
        $feUp = strtoupper(trim((string) $fe));
        if ($feUp !== '' && isset($allExecDispUpper[$feUp])) {
            $canon = $allExecDispUpper[$feUp];
            if (!in_array($canon, $orderedExecs, true)) {
                $orderedExecs[] = $canon;
            }
        }
    }
    foreach ($orderedSups as $os) {
        if ($os === 'SEA_COLLEGE' || $os === 'AP_EXTERNAL_BOATS') {
            continue;
        }
        foreach ($execBySup[$os] ?? [] as $linkedDn) {
            if (!in_array($linkedDn, $orderedExecs, true)) {
                $orderedExecs[] = $linkedDn;
            }
        }
    }

    return [
        'supplier_code'          => $supCd,
        'supplier_name'          => $supName,
        'default_executor'       => $defaultExecutor,
        'is_external_trip'       => $isExt,
        'is_safari_family'       => $isSaf,
        'related_supplier_codes' => $orderedSups,
        'related_executors'      => $orderedExecs,
    ];
}

/**
 * Build Unified Trips Catalog for the Reservation Voucher Form (combining Diving/Sea `products_catalog`
 * + All External/Excursion/Custom `master_trips_catalog` trips connected to Suppliers).
 * Note: Strips `adult_cost_egp` / `child_cost_egp` for guest-facing `SALES_REP` role to preserve strict cost privacy!
 *
 * @param list<string> $perms
 * @return list<array<string,mixed>>
 */
function sc_erp_build_unified_voucher_trips_catalog(PDO $pdo, array $user, array $perms): array
{
    sc_erp_ensure_v314_schema($pdo);
    if (function_exists('sc_erp_ensure_v320_schema')) {
        sc_erp_ensure_v320_schema($pdo);
    }
    $canSeeCost = function_exists('sc_erp_can_view_trip_costs')
        ? sc_erp_can_view_trip_costs($user, $perms)
        : (in_array('finance.view_costs', $perms, true) || in_array('gl.view_all_ledgers', $perms, true) || in_array('bi.view_executive', $perms, true));
    $deskOnly = function_exists('sc_erp_is_reservation_or_operation_desk_only')
        && sc_erp_is_reservation_or_operation_desk_only($user, $perms);

    $fxEur = (float) (sc_erp_fx_rates($pdo)['EUR'] ?? 57.0);
    $out   = [];
    $seen  = [];

    // Preload active non-rejected trip suppliers (exclude overhead non-trip vendors)
    $excludedOverhead = ['AP_SUPERMARKET', 'AP_HOTEL_RENT', 'AP_HIACE_RENT', 'AP_EL_ARAYSHI', 'AP_S_C_H_S'];
    $activeSupMap = [];
    foreach ($pdo->query("SELECT supplier_code, name_en, name_ar, category_code, sheet_tab_name, COALESCE(verification_status, 'VERIFIED') AS verification_status FROM suppliers_directory WHERE is_active = 1 AND UPPER(COALESCE(verification_status, 'VERIFIED')) != 'REJECTED'")->fetchAll() as $sr) {
        $scUp = strtoupper(trim((string) $sr['supplier_code']));
        if ($scUp === '' || in_array($scUp, $excludedOverhead, true)) {
            continue;
        }
        $activeSupMap[$scUp] = $sr;
    }

    $execRows = $pdo->query(
        "SELECT executor_code, display_name, executor_type, linked_supplier_code, created_by
         FROM executors_directory
         WHERE is_active = 1
         ORDER BY CASE executor_type
             WHEN 'PARTNER_BOAT' THEN 0
             WHEN 'OWN_BOAT' THEN 1
             WHEN 'SPEEDBOAT' THEN 2
             WHEN 'BEACH_CENTER' THEN 3
             WHEN 'EXTERNAL_BOAT' THEN 4
             ELSE 5
         END, display_name ASC"
    )->fetchAll();

    $explicitLinksByTrip = [];
    foreach ($pdo->query('SELECT trip_code, supplier_code, is_primary FROM trip_supplier_links ORDER BY is_primary DESC, updated_at DESC')->fetchAll() as $lr) {
        $tk = strtolower(trim((string) $lr['trip_code']));
        $sc = strtoupper(trim((string) $lr['supplier_code']));
        if ($tk !== '' && $sc !== '') {
            $explicitLinksByTrip[$tk][] = $sc;
        }
    }

    $costItemSupsByTrip = [];
    foreach ($pdo->query("SELECT linked_trip_code, supplier_code FROM trip_supplier_cost_items WHERE is_active = 1 AND TRIM(COALESCE(linked_trip_code, '')) != ''")->fetchAll() as $cr) {
        $tk = strtolower(trim((string) $cr['linked_trip_code']));
        $sc = strtoupper(trim((string) $cr['supplier_code']));
        if ($tk !== '' && $sc !== '') {
            $costItemSupsByTrip[$tk][] = $sc;
        }
    }

    $scrubAttrsFn = static function (array $attrs) use ($canSeeCost, $deskOnly): array {
        if ($canSeeCost) {
            return $attrs;
        }
        return array_map(static function (array $a) use ($deskOnly): array {
            unset($a['unit_cost_egp']);
            if ($deskOnly) {
                unset($a['unit_sell_eur']);
            }
            return $a;
        }, $attrs);
    };

    // 1) Master Trips Catalog (Diving + Sea + Safari + Cairo + Luxor + Horse + Dolphin + User-added Supplier Trips)
    $mRows = $pdo->query(
        "SELECT m.*, COALESCE(s.sheet_tab_name, m.supplier_name) AS sup_tab
         FROM master_trips_catalog m
         LEFT JOIN suppliers_directory s ON LOWER(s.supplier_code) = LOWER(m.supplier_code)
         WHERE COALESCE(m.is_deleted, 0) = 0 AND COALESCE(m.is_active, 1) = 1
         ORDER BY m.unified_name_en ASC"
    )->fetchAll();
    foreach ($mRows as $m) {
        $tc = (string) $m['trip_code'];
        $seen[strtolower($tc)] = true;
        $resolved = sc_erp_resolve_trip_related_suppliers_and_executors(
            $tc,
            (string) $m['unified_name_en'],
            (string) $m['category_code'],
            (string) ($m['supplier_code'] ?: 'SEA_COLLEGE'),
            (string) ($m['sup_tab'] ?: $m['supplier_name']),
            (string) $m['sale_mode'],
            $activeSupMap,
            $execRows,
            $explicitLinksByTrip,
            $costItemSupsByTrip
        );
        $fam = function_exists('sc_erp_classify_trip_to_main_family')
            ? sc_erp_classify_trip_to_main_family($tc, (string) $m['unified_name_en'])
            : ['family_code' => 'CUSTOM_' . strtoupper($tc), 'main_trip_name_en' => (string) $m['unified_name_en'], 'is_unified_main' => true, 'primary_sku' => $tc, 'attributes' => []];

        $row = [
            'code'                   => $tc,
            'name_en'                => (string) $m['unified_name_en'],
            'name_ar'                => (string) $m['unified_name_en'],
            'main_family_code'       => (string) $fam['family_code'],
            'main_trip_name_en'      => (string) $fam['main_trip_name_en'],
            'is_unified_main'        => (bool) $fam['is_unified_main'],
            'primary_sku'            => (string) $fam['primary_sku'],
            'trip_attributes'        => $scrubAttrsFn((array) ($fam['attributes'] ?? [])),
            'category_group'         => (string) $m['category_code'],
            'supplier_code'          => $resolved['supplier_code'],
            'supplier_name'          => $resolved['supplier_name'],
            'default_executor'       => $resolved['default_executor'],
            'sale_mode'              => (string) $m['sale_mode'],
            'is_external_trip'       => $resolved['is_external_trip'],
            'is_safari_family'       => $resolved['is_safari_family'],
            'related_supplier_codes' => $resolved['related_supplier_codes'],
            'related_executors'      => $resolved['related_executors'],
        ];
        if (!$deskOnly) {
            $row['price_eur']     = (float) $m['adult_sell_eur'];
            $row['child_eur']     = (float) $m['child_sell_eur'];
            $row['price_egp_est'] = round((float) $m['adult_sell_eur'] * $fxEur, 0);
        }
        if ($canSeeCost) {
            $row['adult_cost_egp'] = (float) $m['adult_cost_egp'];
            $row['child_cost_egp'] = (float) $m['child_cost_egp'];
        }
        $out[] = $row;
    }

    // 2) Remaining Diving/Course SKUs from `products_catalog`
    $pRows = $pdo->query('SELECT code, name_en, name_ar, category_group, price_eur, price_egp_est FROM products_catalog WHERE price_eur IS NOT NULL ORDER BY name_en ASC, code ASC')->fetchAll();
    foreach ($pRows as $p) {
        $pc = (string) $p['code'];
        if (isset($seen[strtolower($pc)])) {
            continue;
        }
        $seen[strtolower($pc)] = true;
        $resolvedP = sc_erp_resolve_trip_related_suppliers_and_executors(
            $pc,
            (string) $p['name_en'],
            (string) $p['category_group'],
            'SEA_COLLEGE',
            'SEA COLLEGE',
            'INSHEET',
            $activeSupMap,
            $execRows,
            $explicitLinksByTrip,
            $costItemSupsByTrip
        );
        $famP = function_exists('sc_erp_classify_trip_to_main_family')
            ? sc_erp_classify_trip_to_main_family($pc, (string) $p['name_en'])
            : ['family_code' => 'CUSTOM_' . strtoupper($pc), 'main_trip_name_en' => (string) $p['name_en'], 'is_unified_main' => true, 'primary_sku' => $pc, 'attributes' => []];

        $pRowOut = [
            'code'                   => $pc,
            'name_en'                => (string) $p['name_en'],
            'name_ar'                => (string) $p['name_en'],
            'main_family_code'       => (string) $famP['family_code'],
            'main_trip_name_en'      => (string) $famP['main_trip_name_en'],
            'is_unified_main'        => (bool) $famP['is_unified_main'],
            'primary_sku'            => (string) $famP['primary_sku'],
            'trip_attributes'        => $scrubAttrsFn((array) ($famP['attributes'] ?? [])),
            'category_group'         => (string) $p['category_group'],
            'supplier_code'          => $resolvedP['supplier_code'],
            'supplier_name'          => $resolvedP['supplier_name'],
            'default_executor'       => $resolvedP['default_executor'],
            'sale_mode'              => 'INSHEET',
            'is_external_trip'       => $resolvedP['is_external_trip'],
            'is_safari_family'       => $resolvedP['is_safari_family'],
            'related_supplier_codes' => $resolvedP['related_supplier_codes'],
            'related_executors'      => $resolvedP['related_executors'],
        ];
        if (!$deskOnly) {
            $pRowOut['price_eur']     = (float) $p['price_eur'];
            $pRowOut['child_eur']     = round((float) $p['price_eur'] * 0.5, 2);
            $pRowOut['price_egp_est'] = (float) ($p['price_egp_est'] ?? round((float) $p['price_eur'] * $fxEur, 0));
        }
        $out[] = $pRowOut;
    }

    // Group sibling sub_variants under each Unified Main Activity and sort alphabetically A->Z in English
    $variantsByFamily = [];
    foreach ($out as $tr) {
        $fc = (string) ($tr['main_family_code'] ?? '');
        if ($fc !== '') {
            $vItem = [
                'code'             => (string) $tr['code'],
                'label_en'         => (string) $tr['name_en'],
                'supplier_code'    => (string) $tr['supplier_code'],
                'default_executor' => (string) $tr['default_executor'],
            ];
            if (!$deskOnly) {
                $vItem['price_eur'] = (float) ($tr['price_eur'] ?? 0.0);
                $vItem['child_eur'] = (float) ($tr['child_eur'] ?? 0.0);
            }
            $variantsByFamily[$fc][] = $vItem;
        }
    }
    foreach ($out as &$tr) {
        $fc = (string) ($tr['main_family_code'] ?? '');
        $tr['sub_variants'] = !empty($tr['is_unified_main']) && isset($variantsByFamily[$fc])
            ? $variantsByFamily[$fc]
            : [];
    }
    unset($tr);

    usort($out, static function (array $a, array $b): int {
        $cmpMain = strcasecmp((string) ($a['main_trip_name_en'] ?: $a['name_en']), (string) ($b['main_trip_name_en'] ?: $b['name_en']));
        if ($cmpMain !== 0) {
            return $cmpMain;
        }
        $pCmp = ((int) (!empty($b['is_unified_main']))) <=> ((int) (!empty($a['is_unified_main'])));
        return $pCmp !== 0 ? $pCmp : strcasecmp((string) $a['name_en'], (string) $b['name_en']);
    });

    return $out;
}

/**
 * Return Safari & Excursion Add-On Sub-Items (`Single Quad`, `Double Quad`, `Buggy`, `Camel`, `Horse`,
 * `Bedouin Dinner`, `VIP Dinner`, `Stargazing`, `Private Guide`) for the Reservation Form.
 * Every sub-item uses `control => 'counter'` and `default_qty => 0` so no item is defaulted to total PAX!
 * Strips internal `unit_cost_egp` unless user has `finance.view_costs` (Owners, GM, Chief Accountant, Accounting Manager).
 *
 * @param list<string> $perms
 * @return list<array<string,mixed>>
 */
function sc_erp_get_excursion_subitems_catalog(PDO $pdo, array $perms, array $user = []): array
{
    sc_erp_ensure_v314_schema($pdo);
    $canSeeCost = function_exists('sc_erp_can_view_trip_costs')
        ? sc_erp_can_view_trip_costs($user, $perms)
        : (in_array('finance.view_costs', $perms, true) || in_array('gl.view_all_ledgers', $perms, true) || in_array('bi.view_executive', $perms, true));
    $deskOnly = function_exists('sc_erp_is_reservation_or_operation_desk_only')
        && sc_erp_is_reservation_or_operation_desk_only($user, $perms);

    $rows = $pdo->query(
        "SELECT item_code, supplier_code, name_en, name_ar, pricing_basis, capacity_pax,
                unit_cost_egp, adult_cost_egp, unit_sell_eur, adult_sell_eur
         FROM trip_supplier_cost_items
         WHERE is_active = 1 AND (is_safari_component = 1 OR item_code IN ('SAF-HORSE-RIDE', 'SAF-CAMEL-1HR-TOUR'))
           AND item_code != 'SAF-ECO-TICKET-1USD'
         ORDER BY CASE item_code
             WHEN 'SAF-QUAD-SINGLE' THEN 1
             WHEN 'SAF-QUAD-DOUBLE' THEN 2
             WHEN 'SAF-BUGGY-2PAX' THEN 3
             WHEN 'SAF-BUGGY-4PAX' THEN 4
             WHEN 'SAF-CAMEL-WITH-SAFARI' THEN 5
             WHEN 'SAF-HORSE-RIDE' THEN 6
             WHEN 'SAF-BEDOUIN-DINNER' THEN 7
             WHEN 'SAF-VIP-BEDOUIN-DINNER' THEN 8
             WHEN 'SAF-STAR-GAZING' THEN 9
             ELSE 10
         END, item_code ASC"
    )->fetchAll();

    $fieldByCode = [
        'SAF-QUAD-SINGLE'        => ['field' => 'single_quad',        'control' => 'counter', 'icon' => '🏍️'],
        'SAF-QUAD-DOUBLE'        => ['field' => 'double_quad',        'control' => 'counter', 'icon' => '🏍️🏍️'],
        'SAF-BUGGY-2PAX'         => ['field' => 'buggy_2pax',         'control' => 'counter', 'icon' => '🚙'],
        'SAF-BUGGY-4PAX'         => ['field' => 'buggy_4pax',         'control' => 'counter', 'icon' => '🚜'],
        'SAF-CAMEL-WITH-SAFARI'  => ['field' => 'camel_safari',       'control' => 'counter', 'icon' => '🐪'],
        'SAF-CAMEL-1HR-TOUR'     => ['field' => 'camel_1hr',          'control' => 'counter', 'icon' => '🐪'],
        'SAF-HORSE-RIDE'         => ['field' => 'horse_ride',         'control' => 'counter', 'icon' => '🐎'],
        'SAF-BEDOUIN-DINNER'     => ['field' => 'bedouin_dinner',     'control' => 'counter', 'icon' => '🍽️'],
        'SAF-VIP-BEDOUIN-DINNER' => ['field' => 'vip_bedouin_dinner', 'control' => 'counter', 'icon' => '👑'],
        'SAF-STAR-GAZING'        => ['field' => 'star_gazing',        'control' => 'counter', 'icon' => '🔭'],
        'SAF-PRIVATE-GUIDE'      => ['field' => 'private_guide',      'control' => 'counter', 'icon' => '🧭'],
    ];

    $out = [];
    foreach ($rows as $r) {
        $ic   = (string) $r['item_code'];
        $meta = $fieldByCode[$ic] ?? ['field' => strtolower($ic), 'control' => 'counter', 'icon' => '🏷️'];
        $sellEur = (float) ($r['unit_sell_eur'] > 0 ? $r['unit_sell_eur'] : $r['adult_sell_eur']);
        $item = [
            'item_code'     => $ic,
            'field'         => $meta['field'],
            'control'       => 'counter',
            'default_qty'   => 0,
            'icon'          => $meta['icon'],
            'supplier_code' => (string) $r['supplier_code'],
            'name_en'       => (string) $r['name_en'],
            'name_ar'       => (string) $r['name_en'],
            'pricing_basis' => (string) $r['pricing_basis'],
            'capacity_pax'  => (int) $r['capacity_pax'],
        ];
        if (!$deskOnly) {
            $item['unit_sell_eur'] = $sellEur;
        }
        if ($canSeeCost) {
            $item['unit_cost_egp'] = (float) ($r['unit_cost_egp'] > 0 ? $r['unit_cost_egp'] : $r['adult_cost_egp']);
        }
        $out[] = $item;
    }
    return $out;
}

/**
 * Dedicated Executor (`EXCUTER`) Sheet & Financial Ledger Report (`executor_ledger_report`)
 * for ANY Boat, Speedboat, Beach Center, or External Supplier across a month or custom date range.
 *
 * @param array<string,mixed> $q
 * @return array<string,mixed>
 */
function sc_erp_build_executor_ledger_report(PDO $pdo, string $executorKey, array $q, array $user = [], array $perms = []): array
{
    sc_erp_ensure_v314_schema($pdo);
    if (function_exists('sc_erp_ensure_v318_schema')) {
        sc_erp_ensure_v318_schema($pdo);
    }
    $canSeeCost = (!empty($user) || !empty($perms))
        ? (function_exists('sc_erp_can_view_trip_costs') ? sc_erp_can_view_trip_costs($user, $perms) : false)
        : false;
    $deskOnly = function_exists('sc_erp_is_reservation_or_operation_desk_only')
        ? sc_erp_is_reservation_or_operation_desk_only($user, $perms)
        : false;

    $keyTrim = trim($executorKey);
    if ($keyTrim === '') {
        throw new InvalidArgumentException('Executor code or name is required.');
    }

    $exSt = $pdo->prepare(
        "SELECT * FROM executors_directory
         WHERE UPPER(executor_code) = UPPER(?) OR UPPER(display_name) = UPPER(?)
         LIMIT 1"
    );
    $exSt->execute([$keyTrim, $keyTrim]);
    $exRow = $exSt->fetch() ?: null;

    // Also match via `aliases_csv` if user clicked a raw sheet token like `OCHINO` or `BAKKAR`
    if (!$exRow) {
        foreach ($pdo->query('SELECT * FROM executors_directory')->fetchAll() as $cand) {
            $als = array_map(static fn(string $s): string => strtoupper(trim($s)), explode(',', (string) ($cand['aliases_csv'] ?? '')));
            if (in_array(strtoupper($keyTrim), $als, true)) {
                $exRow = $cand;
                break;
            }
        }
    }

    $displayName = $exRow ? (string) $exRow['display_name'] : strtoupper($keyTrim);
    $execCode    = $exRow ? (string) $exRow['executor_code'] : strtoupper((string) preg_replace('/[^A-Z0-9]+/', '_', $displayName));
    $tokens      = array_values(array_unique(array_filter(array_map(
        static fn(string $s): string => strtoupper(trim($s)),
        array_merge([$displayName, strtoupper($keyTrim)], $exRow ? explode(',', (string) ($exRow['aliases_csv'] ?? '')) : [])
    ))));

    $month    = strtoupper(trim((string) ($q['month'] ?? 'ALL')));
    $dateFrom = trim((string) ($q['date_from'] ?? ''));
    $dateTo   = trim((string) ($q['date_to'] ?? ''));

    $ph = implode(',', array_fill(0, count($tokens), '?'));
    $conds = ["UPPER(TRIM(executor)) IN ({$ph})"];
    $args  = $tokens;

    if ($exRow && !empty($exRow['linked_vessel_code'])) {
        $conds[] = 'UPPER(vessel_code) = UPPER(?)';
        $args[]  = (string) $exRow['linked_vessel_code'];
    }
    if ($exRow && !empty($exRow['linked_supplier_code']) && $exRow['linked_supplier_code'] !== 'SEA_COLLEGE' && $exRow['linked_supplier_code'] !== 'AP_EXTERNAL_BOATS') {
        $conds[] = 'UPPER(ap_supplier_code) = UPPER(?)';
        $args[]  = (string) $exRow['linked_supplier_code'];
    }

    $where  = ['(' . implode(' OR ', $conds) . ')'];
    if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
        $where[] = 'trip_date >= ?';
        $args[]  = $dateFrom;
    }
    if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
        $where[] = 'trip_date <= ?';
        $args[]  = $dateTo;
    }
    if ($dateFrom === '' && $dateTo === '' && $month !== '' && $month !== 'ALL' && preg_match('/^\d{4}-\d{2}$/', $month)) {
        $where[] = '(period_month = ? OR SUBSTR(trip_date, 1, 7) = ?)';
        $args[]  = $month;
        $args[]  = $month;
    }

    $wSql = implode(' AND ', $where);
    $st = $pdo->prepare("SELECT * FROM reservations_fact WHERE {$wSql} ORDER BY trip_date DESC, id DESC LIMIT 1500");
    $st->execute($args);

    $refToday = gmdate('Y-m-d');
    $trips    = [];
    $tot = [
        'active_vouchers'       => 0,
        'cancelled_vouchers'    => 0,
        'operating_days'        => 0,
        'adl'                   => 0,
        'ch'                    => 0,
        'inf'                   => 0,
        'total_pax'             => 0,
        'snk'                   => 0,
        'intro1'                => 0,
        'intro2'                => 0,
        'booked_intro_units'    => 0,
        'extra_dives_count'     => 0,
        'diver'                 => 0,
        'rest_due_on_sheet_egp' => 0.0,
    ];
    if ($canSeeCost) {
        $tot['gross_revenue_egp']      = 0.0;
        $tot['executor_cost_egp']      = 0.0;
        $tot['rest_collected_cut_egp'] = 0.0;
        $tot['net_payable_egp']        = 0.0;
    }
    $daysSet = [];
    $dailyMap = [];

    foreach ($st->fetchAll() as $rr) {
        $fr = sc_erp_format_sheet_row($rr, $refToday);
        $supCost = round((float) (($rr['supplier_cost_egp'] ?? 0.0) > 0 ? $rr['supplier_cost_egp'] : ($rr['estimated_cogs_egp'] ?? 0.0)), 2);
        $restCut = round((float) ($rr['rest_cut_from_supplier_egp'] ?? 0.0), 2);
        if ($restCut <= 0.0 && strtoupper((string) ($rr['rest_collector_method'] ?? '')) === 'EXTERNAL_SUPPLIER') {
            $restCut = round((float) ($rr['rest_egp_equiv'] ?? 0.0), 2);
        }
        if ($canSeeCost) {
            $fr['executor_cost_egp']      = $supCost;
            $fr['rest_collected_cut_egp'] = $restCut;
            $fr['net_line_payable_egp']   = round($supCost - $restCut, 2);
        } elseif (function_exists('sc_erp_scrub_financials_for_role')) {
            $fr = sc_erp_scrub_financials_for_role($fr, false, $deskOnly);
        }
        $trips[] = $fr;

        $dDt = (string) ($fr['trip_date'] ?? '');
        if ($dDt !== '' && !isset($dailyMap[$dDt])) {
            $dailyMap[$dDt] = [
                'trip_date'            => $dDt,
                'vouchers_count'       => 0,
                'adl'                  => 0,
                'ch'                   => 0,
                'inf'                  => 0,
                'total_pax'            => 0,
                'snk'                  => 0,
                'intro1'               => 0,
                'intro2'               => 0,
                'booked_intro_units'   => 0,
                'diver'                => 0,
                'allocated_divers'     => [],
                'extra_dives'          => [],
                'extra_dives_count'    => 0,
            ];
        }

        if ($fr['row_style'] === 'CANCELLED') {
            $tot['cancelled_vouchers']++;
            continue;
        }
        $tot['active_vouchers']++;
        if ($dDt !== '') {
            $daysSet[$dDt] = true;
            $dailyMap[$dDt]['vouchers_count']++;
            $dailyMap[$dDt]['adl']       += (int) $fr['adults'];
            $dailyMap[$dDt]['ch']        += (int) $fr['children'];
            $dailyMap[$dDt]['inf']       += (int) $fr['infants'];
            $dailyMap[$dDt]['total_pax'] += (int) $fr['total_pax'];
            $dailyMap[$dDt]['snk']       += (int) $fr['snork_pax'];
            $dailyMap[$dDt]['intro1']    += (int) $fr['intro1_pax'];
            $dailyMap[$dDt]['intro2']    += (int) $fr['intro2_pax'];
            $dailyMap[$dDt]['booked_intro_units'] += (int) $fr['intro1_pax'] + (2 * (int) $fr['intro2_pax']);
            $dailyMap[$dDt]['diver']     += (int) $fr['dives_pax'];
        }
        $tot['adl']                += (int) $fr['adults'];
        $tot['ch']                 += (int) $fr['children'];
        $tot['inf']                += (int) $fr['infants'];
        $tot['total_pax']          += (int) $fr['total_pax'];
        $tot['snk']                += (int) $fr['snork_pax'];
        $tot['intro1']             += (int) $fr['intro1_pax'];
        $tot['intro2']             += (int) $fr['intro2_pax'];
        $tot['booked_intro_units'] += (int) $fr['intro1_pax'] + (2 * (int) $fr['intro2_pax']);
        $tot['diver']              += (int) $fr['dives_pax'];
        $tot['rest_due_on_sheet_egp']  = round($tot['rest_due_on_sheet_egp'] + (float) ($fr['rest_egp_equiv'] ?? 0.0), 2);
        if ($canSeeCost) {
            $tot['gross_revenue_egp']      = round($tot['gross_revenue_egp'] + (float) ($fr['actual_total_egp'] ?? 0.0), 2);
            $tot['executor_cost_egp']      = round($tot['executor_cost_egp'] + $supCost, 2);
            $tot['rest_collected_cut_egp'] = round($tot['rest_collected_cut_egp'] + $restCut, 2);
        }
    }
    $tot['operating_days']  = count($daysSet);
    if ($canSeeCost) {
        $tot['net_payable_egp'] = round($tot['executor_cost_egp'] - $tot['rest_collected_cut_egp'], 2);
    }

    // Attach Boat Daily Diver Allocations & Onboard Extra Dives for this executor!
    try {
        $divMap = [];
        foreach ($pdo->query('SELECT * FROM divers_directory')->fetchAll() as $dv) {
            $divMap[(string) $dv['diver_code']] = $dv;
        }
        $btPh = implode(',', array_fill(0, count($tokens), '?'));
        $btWhere = ["UPPER(TRIM(boat_code)) IN ({$btPh})"];
        $btArgs  = $tokens;
        if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
            $btWhere[] = 'trip_date >= ?';
            $btArgs[]  = $dateFrom;
        }
        if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
            $btWhere[] = 'trip_date <= ?';
            $btArgs[]  = $dateTo;
        }
        if ($dateFrom === '' && $dateTo === '' && $month !== '' && $month !== 'ALL' && preg_match('/^\d{4}-\d{2}$/', $month)) {
            $btWhere[] = 'period_month = ?';
            $btArgs[]  = $month;
        }
        $btSql = implode(' AND ', $btWhere);

        $alSt = $pdo->prepare("SELECT * FROM boat_daily_diver_allocations WHERE {$btSql} ORDER BY trip_date DESC, id ASC");
        $alSt->execute($btArgs);
        foreach ($alSt->fetchAll() as $al) {
            $dt = (string) $al['trip_date'];
            if (!isset($dailyMap[$dt])) {
                $dailyMap[$dt] = ['trip_date' => $dt, 'vouchers_count' => 0, 'adl' => 0, 'ch' => 0, 'inf' => 0, 'total_pax' => 0, 'snk' => 0, 'intro1' => 0, 'intro2' => 0, 'booked_intro_units' => 0, 'diver' => 0, 'allocated_divers' => [], 'extra_dives' => [], 'extra_dives_count' => 0];
            }
            $dc = (string) $al['diver_code'];
            $dv = $divMap[$dc] ?? null;
            $aRow = [
                'id'                => (int) $al['id'],
                'diver_code'        => $dc,
                'diver_name_ar'     => $dv ? (string) $dv['name_ar'] : $dc,
                'diver_name_en'     => $dv ? (string) $dv['name_en'] : $dc,
                'employment_type'   => (string) $al['employment_type'],
                'snk_guided_pax'    => (int) $al['snk_guided_pax'],
                'intro1_executed'   => (int) $al['intro1_executed'],
                'intro2_executed'   => (int) $al['intro2_executed'],
                'total_intro_units' => (int) $al['total_intro_units'],
                'free_intro_quota'  => (int) $al['free_intro_quota'],
                'paid_intro_units'  => (int) $al['paid_intro_units'],
                'notes'             => (string) $al['notes'],
            ];
            if ($canSeeCost) {
                $aRow['intro_comm_egp'] = (float) $al['intro_comm_egp'];
                $aRow['daily_wage_egp'] = (float) $al['daily_wage_egp'];
            }
            $dailyMap[$dt]['allocated_divers'][] = $aRow;
        }

        $edSt = $pdo->prepare("SELECT * FROM boat_daily_extra_dives WHERE {$btSql} ORDER BY trip_date DESC, id ASC");
        $edSt->execute($btArgs);
        foreach ($edSt->fetchAll() as $ed) {
            $dt = (string) $ed['trip_date'];
            if (!isset($dailyMap[$dt])) {
                $dailyMap[$dt] = ['trip_date' => $dt, 'vouchers_count' => 0, 'adl' => 0, 'ch' => 0, 'inf' => 0, 'total_pax' => 0, 'snk' => 0, 'intro1' => 0, 'intro2' => 0, 'booked_intro_units' => 0, 'diver' => 0, 'allocated_divers' => [], 'extra_dives' => [], 'extra_dives_count' => 0];
            }
            $dailyMap[$dt]['extra_dives'][]      = sc_erp_format_extra_dive_for_role($ed, $divMap, $canSeeCost);
            $dailyMap[$dt]['extra_dives_count'] += (int) $ed['extra_dives_count'];
            $tot['extra_dives_count']           += (int) $ed['extra_dives_count'];
        }
    } catch (Throwable $e) {}

    krsort($dailyMap);

    // Pull linked Supplier 360° Dossier summary ONLY if caller has cost visibility!
    $linkedSupSummary = null;
    if ($canSeeCost && $exRow && !empty($exRow['linked_supplier_code']) && $exRow['linked_supplier_code'] !== 'SEA_COLLEGE') {
        $dos = sc_erp_build_entity_financial_dossier($pdo, 'SUPPLIER', (string) $exRow['linked_supplier_code']);
        if ($dos) {
            $linkedSupSummary = $dos['summary'];
        }
    }

    return [
        'ok'                      => true,
        'can_view_trip_costs'     => $canSeeCost,
        'executor'                => [
            'executor_code'        => $execCode,
            'display_name'         => $displayName,
            'name_ar'              => $exRow ? (string) ($exRow['name_ar'] ?: $displayName) : $displayName,
            'executor_type'        => $exRow ? (string) $exRow['executor_type'] : 'BOAT_OR_VENDOR',
            'linked_supplier_code' => $canSeeCost && $exRow ? (string) $exRow['linked_supplier_code'] : '',
            'linked_vessel_code'   => $exRow ? (string) $exRow['linked_vessel_code'] : '',
            'aliases_matched'      => $tokens,
        ],
        'filters'                 => ['month' => $month, 'date_from' => $dateFrom, 'date_to' => $dateTo],
        'totals'                  => $tot,
        'daily_boat_ledger'       => array_values($dailyMap),
        'linked_supplier_summary' => $linkedSupSummary,
        'trips'                   => $trips,
    ];
}

/**
 * Official End-of-Month / Custom Period Supplier Invoice Engine (`supplier_period_invoice`):
 * Calculates every reservation's Supplier Cost (including Single/Double Quad, Camel, Horse, Bedouin/VIP Dinner,
 * Stargazing, Cairo/Luxor tickets), DEDUCTS `REST` collected directly by the External Supplier from guests,
 * subtracts cash/bank installments paid in the period, and outputs the exact Final Net Invoice Due!
 *
 * @param array<string,mixed> $q
 * @return array<string,mixed>
 */
function sc_erp_build_supplier_period_invoice(PDO $pdo, string $supplierCode, array $q): array
{
    sc_erp_ensure_v314_schema($pdo);
    $supTrim = strtoupper(trim($supplierCode));
    if ($supTrim === '') {
        throw new InvalidArgumentException('Supplier code is required.');
    }

    $sSt = $pdo->prepare('SELECT * FROM suppliers_directory WHERE UPPER(supplier_code) = UPPER(?) LIMIT 1');
    $sSt->execute([$supTrim]);
    $sup = $sSt->fetch();
    if (!$sup) {
        throw new InvalidArgumentException("Supplier {$supTrim} not found.");
    }
    $verifStat = strtoupper(trim((string) ($sup['verification_status'] ?? 'VERIFIED')));
    if ($verifStat !== '' && $verifStat !== 'VERIFIED') {
        throw new DomainException("Supplier {$sup['supplier_code']} ({$sup['name_en']}) has status [{$verifStat}] and must be approved & verified by Accounting Manager before issuing official invoices.");
    }
    $canonSup = (string) $sup['supplier_code'];
    $tabName  = strtoupper(trim((string) ($sup['sheet_tab_name'] ?? '')));

    $month    = strtoupper(trim((string) ($q['month'] ?? 'ALL')));
    $dateFrom = trim((string) ($q['date_from'] ?? ''));
    $dateTo   = trim((string) ($q['date_to'] ?? ''));

    $matchTokens = array_values(array_unique(array_filter([$canonSup, $tabName])));
    // Include any aliases from `executors_directory` linked to this supplier
    $exAlSt = $pdo->prepare('SELECT display_name, aliases_csv FROM executors_directory WHERE UPPER(linked_supplier_code) = UPPER(?)');
    $exAlSt->execute([$canonSup]);
    foreach ($exAlSt->fetchAll() as $ea) {
        $matchTokens[] = strtoupper(trim((string) $ea['display_name']));
        foreach (explode(',', (string) ($ea['aliases_csv'] ?? '')) as $al) {
            if (trim($al) !== '') {
                $matchTokens[] = strtoupper(trim($al));
            }
        }
    }
    $matchTokens = array_values(array_unique(array_filter($matchTokens)));
    $ph = implode(',', array_fill(0, count($matchTokens), '?'));

    $where = [
        "booking_state != 'CANCELLED'",
        "(UPPER(ap_supplier_code) = UPPER(?) OR UPPER(rest_collected_by_supplier_code) = UPPER(?)" . ($canonSup !== 'AP_EXTERNAL_BOATS' ? " OR UPPER(TRIM(executor)) IN ({$ph})" : '') . ")",
    ];
    $args = $canonSup !== 'AP_EXTERNAL_BOATS'
        ? array_merge([$canonSup, $canonSup], $matchTokens)
        : [$canonSup, $canonSup];

    $txWhere  = ["entity_type = 'SUPPLIER'", 'UPPER(entity_code) = UPPER(?)'];
    $txParams = [$canonSup];

    if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
        $where[]    = 'trip_date >= ?';
        $args[]     = $dateFrom;
        $txWhere[]  = 'tx_date >= ?';
        $txParams[] = $dateFrom;
    }
    if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
        $where[]    = 'trip_date <= ?';
        $args[]     = $dateTo;
        $txWhere[]  = 'tx_date <= ?';
        $txParams[] = $dateTo;
    }
    if ($dateFrom === '' && $dateTo === '' && $month !== '' && $month !== 'ALL' && preg_match('/^\d{4}-\d{2}$/', $month)) {
        $where[]    = '(period_month = ? OR SUBSTR(trip_date, 1, 7) = ?)';
        $args[]     = $month;
        $args[]     = $month;
        $txWhere[]  = 'SUBSTR(tx_date, 1, 7) = ?';
        $txParams[] = $month;
    }

    $vSt = $pdo->prepare('SELECT * FROM reservations_fact WHERE ' . implode(' AND ', $where) . ' ORDER BY trip_date ASC, id ASC LIMIT 10000');
    $vSt->execute($args);

    $invoiceLines   = [];
    $subItemsTally  = [];
    $grossCostEgp   = 0.0;
    $restCutTotEgp  = 0.0;
    $guestRevTotEgp = 0.0;
    $totPax         = 0;

    foreach ($vSt->fetchAll() as $r) {
        $supCost = round((float) (($r['supplier_cost_egp'] ?? 0.0) > 0 ? $r['supplier_cost_egp'] : ($r['estimated_cogs_egp'] ?? 0.0)), 2);
        $restCut = round((float) ($r['rest_cut_from_supplier_egp'] ?? 0.0), 2);
        if ($restCut <= 0.0 && strtoupper((string) ($r['rest_collector_method'] ?? '')) === 'EXTERNAL_SUPPLIER') {
            $restCut = round((float) ($r['rest_egp_equiv'] ?? 0.0), 2);
        }
        $netLine = round($supCost - $restCut, 2);
        $pax     = (int) ($r['total_pax'] ?? 0);

        $itemsSummary = '';
        $rawItemsJson = (string) (($r['excursion_items_json'] ?? '') !== '' ? $r['excursion_items_json'] : ($r['safari_breakdown_json'] ?? ''));
        if ($rawItemsJson !== '') {
            $dec = json_decode($rawItemsJson, true);
            if (is_array($dec)) {
                $itemsSummary = (string) ($dec['sheet_activity_code'] ?? '');
                foreach (($dec['lines'] ?? []) as $ln) {
                    $ic = (string) ($ln['item_code'] ?? 'ITEM');
                    if (!isset($subItemsTally[$ic])) {
                        $subItemsTally[$ic] = [
                            'item_code'     => $ic,
                            'name_en'       => (string) ($ln['name_en'] ?? $ic),
                            'name_ar'       => (string) ($ln['name_ar'] ?? ($ln['name_en'] ?? $ic)),
                            'total_qty'     => 0,
                            'unit_cost_egp' => (float) ($ln['unit_cost_egp'] ?? 0.0),
                            'total_cost_egp'=> 0.0,
                        ];
                    }
                    $subItemsTally[$ic]['total_qty']      += (int) ($ln['qty'] ?? 0);
                    $subItemsTally[$ic]['total_cost_egp']  = round($subItemsTally[$ic]['total_cost_egp'] + (float) ($ln['line_cost_egp'] ?? 0.0), 2);
                }
            }
        }

        $grossCostEgp   = round($grossCostEgp + $supCost, 2);
        $restCutTotEgp  = round($restCutTotEgp + $restCut, 2);
        $guestRevTotEgp = round($guestRevTotEgp + (float) ($r['estimated_revenue_egp'] ?? 0.0), 2);
        $totPax        += $pax;

        $invoiceLines[] = [
            'id'                       => (int) $r['id'],
            'voucher_no'               => (string) $r['voucher_no'],
            'trip_date'                => (string) $r['trip_date'],
            'guest_name'               => sc_erp_scrub_utf8((string) ($r['divers_names'] ?: ($r['room_no'] ?: 'Guest'))),
            'hotel_name'               => sc_erp_scrub_utf8((string) ($r['hotel_name'] ?? '')),
            'room_no'                  => sc_erp_scrub_utf8((string) ($r['room_no'] ?? '')),
            'trip_name'                => sc_erp_scrub_utf8((string) ($r['trip_name'] ?? '')),
            'sub_items_summary'        => $itemsSummary,
            'adults'                   => (int) ($r['adults'] ?? 0),
            'children'                 => (int) ($r['children'] ?? 0),
            'infants'                  => (int) ($r['infants'] ?? 0),
            'total_pax'                => $pax,
            'sales_rep'                => sc_erp_scrub_utf8((string) ($r['sales_rep'] ?? '')),
            'deposit_paid_egp'         => round((float) ($r['deposit_egp_equiv'] ?? 0.0), 2),
            'rest_on_voucher_egp'      => round((float) ($r['rest_egp_equiv'] ?? 0.0), 2),
            'rest_collector_method'    => (string) ($r['rest_collector_method'] ?? ''),
            'supplier_gross_cost_egp'  => $supCost,
            'rest_cut_from_invoice_egp'=> $restCut,
            'net_voucher_payable_egp'  => $netLine,
        ];
    }

    // Payments / Installments paid to this supplier during the selected period
    $installmentsPaidEgp = 0.0;
    $paymentLines        = [];
    try {
        $pSt = $pdo->prepare('SELECT * FROM financial_party_transactions WHERE ' . implode(' AND ', $txWhere) . ' ORDER BY tx_date ASC, id ASC');
        $pSt->execute($txParams);
        foreach ($pSt->fetchAll() as $pt) {
            $kind = strtoupper((string) ($pt['tx_kind'] ?? 'INSTALLMENT'));
            if (in_array($kind, ['DEPOSIT', 'INSTALLMENT', 'PAYOUT', 'ADVANCE', 'ADVANCE_GIVEN', 'FULL_SETTLEMENT'], true)) {
                $amt = round((float) ($pt['amount_egp'] ?? 0.0), 2);
                $installmentsPaidEgp = round($installmentsPaidEgp + $amt, 2);
                $paymentLines[] = [
                    'tx_date'        => (string) $pt['tx_date'],
                    'receipt_ref'    => (string) ($pt['voucher_or_receipt_no'] ?: ($pt['tx_ref'] ?: ('TX-' . $pt['id']))),
                    'payment_method' => (string) $pt['payment_method'],
                    'amount_egp'     => $amt,
                    'description_en' => (string) $pt['description_en'],
                    'description_ar' => (string) $pt['description_ar'],
                ];
            }
        }
    } catch (Throwable $e) {}

    $netAfterRestCutEgp = round($grossCostEgp - $restCutTotEgp, 2);
    $netPeriodInvoiceDueEgp = round($netAfterRestCutEgp - $installmentsPaidEgp, 2);

    $dos = sc_erp_build_entity_financial_dossier($pdo, 'SUPPLIER', $canonSup);
    $closingLedgerBalanceEgp = $dos ? round((float) $dos['summary']['final_balance_egp'], 2) : $netPeriodInvoiceDueEgp;

    return [
        'ok'               => true,
        'invoice_no'       => 'INV-' . $canonSup . '-' . ($month !== 'ALL' ? $month : gmdate('Ymd')),
        'supplier'         => [
            'supplier_code'  => $canonSup,
            'name_en'        => (string) $sup['name_en'],
            'name_ar'        => (string) $sup['name_ar'],
            'category_code'  => (string) $sup['category_code'],
            'sheet_tab_name' => $tabName,
            'payment_terms'  => (string) $sup['payment_terms'],
            'phone'          => (string) $sup['phone'],
        ],
        'period'           => ['month' => $month, 'date_from' => $dateFrom, 'date_to' => $dateTo],
        'summary'          => [
            'vouchers_count'               => count($invoiceLines),
            'total_pax'                    => $totPax,
            'guest_gross_sales_egp'        => $guestRevTotEgp,
            'gross_supplier_cost_egp'      => $grossCostEgp,
            'rest_collected_by_supplier_egp'=> $restCutTotEgp,
            'net_after_rest_deduction_egp' => $netAfterRestCutEgp,
            'installments_paid_period_egp' => $installmentsPaidEgp,
            'net_period_invoice_due_egp'   => $netPeriodInvoiceDueEgp,
            'cumulative_ledger_balance_egp'=> $closingLedgerBalanceEgp,
            'status_en'                    => $netPeriodInvoiceDueEgp > 0.5
                ? 'Net Payable Due TO Supplier'
                : ($netPeriodInvoiceDueEgp < -0.5 ? 'Net Credit Due FROM Supplier (Excess Rest Collected)' : 'Fully Settled (0.00 EGP)'),
            'status_ar'                    => $netPeriodInvoiceDueEgp > 0.5
                ? 'صافي فاتورة مستحقة السداد للمورد'
                : ($netPeriodInvoiceDueEgp < -0.5 ? 'رصيد مستحق للشركة طرف المورد (بواقي محصلة أكبر من التكلفة)' : 'خالص / مسدد بالكامل'),
        ],
        'sub_items_breakdown' => array_values($subItemsTally),
        'payment_installments'=> $paymentLines,
        'invoice_lines'       => $invoiceLines,
    ];
}

/**
 * Connected Staff & Sellers Monthly/Period Salaries + Commissions Statement (`staff_salaries_commissions_report`):
 * Unifies HR Payroll (`payroll_monthly_fact`), Sellers Reservations & Commissions (`reservations_fact` / `seller_commissions_ledger`),
 * Approved Staff Bonuses/Allowances (`staff_bonuses_allowances`), and Advances/Installments Paid (`party_financial_transactions`).
 *
 * @param array<string,mixed> $q
 * @return array<string,mixed>
 */
function sc_erp_build_salaries_and_commissions_report(PDO $pdo, array $q): array
{
    sc_erp_ensure_v314_schema($pdo);
    $month = strtoupper(trim((string) ($q['month'] ?? '2026-11')));
    if ($month === '' || (!preg_match('/^\d{4}-\d{2}$/', $month) && $month !== 'ALL')) {
        $month = '2026-11';
    }

    // 1) All 18 Hotel Sellers + Online Unified Seller: live reservations & commissions in `$month`
    $sellersRows = [];
    $uSellers = $pdo->query(
        "SELECT id, username, emp_code, display_name_en, display_name_ar, role_code, branch_scope, rep_scope
         FROM users WHERE is_active = 1 AND role_code IN ('SALES_REP', 'ONLINE_SELLER')
         ORDER BY CASE WHEN role_code = 'SALES_REP' THEN 0 ELSE 1 END, display_name_en ASC"
    )->fetchAll();

    $pMapAll = function_exists('sc_erp_staff_and_seller_payroll_map') ? sc_erp_staff_and_seller_payroll_map() : [];

    // Payroll table lookup (use selected month if hydrated, otherwise baseline `2026-10` base salary rates)
    $payByAr = [];
    $payMonthCheck = $month !== 'ALL' ? $month : '2026-10';
    $pmSt = $pdo->prepare('SELECT * FROM payroll_monthly_fact WHERE period_month = ?');
    $pmSt->execute([$payMonthCheck]);
    $pmRows = $pmSt->fetchAll();
    if (!$pmRows) {
        $pmSt->execute(['2026-10']);
        $pmRows = $pmSt->fetchAll();
    }
    foreach ($pmRows as $pr) {
        $payByAr[trim((string) $pr['emp_name_ar'])] = $pr;
    }

    $totSummary = [
        'headcount'               => 0,
        'total_base_salary_egp'   => 0.0,
        'total_commissions_egp'   => 0.0,
        'total_bonuses_egp'       => 0.0,
        'total_advances_paid_egp' => 0.0,
        'total_net_payable_egp'   => 0.0,
    ];

    foreach ($uSellers as $su) {
        $uname = (string) $su['username'];
        $repSc = strtoupper(trim((string) ($su['rep_scope'] ?: $uname)));
        $isOnl = (strtolower($uname) === 'website.online');

        $mCond = $month !== 'ALL' ? ' AND (period_month = ? OR SUBSTR(trip_date, 1, 7) = ?)' : '';
        $mArgs = $month !== 'ALL' ? [$month, $month] : [];

        if ($isOnl) {
            $rSt = $pdo->prepare(
                "SELECT COUNT(*) AS cnt, COALESCE(SUM(total_pax),0) AS pax,
                        ROUND(COALESCE(SUM(estimated_revenue_egp),0),2) AS rev_egp,
                        0 AS comm_egp
                 FROM reservations_fact
                 WHERE booking_state = 'EXECUTED' AND (" . sc_erp_online_seller_sql_where() . ')' . $mCond
            );
            $rSt->execute($mArgs);
        } else {
            $rSt = $pdo->prepare(
                "SELECT COUNT(*) AS cnt, COALESCE(SUM(total_pax),0) AS pax,
                        ROUND(COALESCE(SUM(estimated_revenue_egp),0),2) AS rev_egp,
                        ROUND(COALESCE(SUM(CASE WHEN seller_commission_egp > 0 THEN seller_commission_egp ELSE estimated_revenue_egp * 0.10 END),0),2) AS comm_egp
                 FROM reservations_fact
                 WHERE booking_state = 'EXECUTED' AND (LOWER(seller_username) = ? OR (seller_username = '' AND UPPER(sales_rep) = ?))" . $mCond
            );
            $rSt->execute(array_merge([strtolower($uname), $repSc], $mArgs));
        }
        $rs = $rSt->fetch() ?: ['cnt' => 0, 'pax' => 0, 'rev_egp' => 0.0, 'comm_egp' => 0.0];

        $payArKey = $pMapAll[$uname]['payroll_ar'] ?? '';
        $payRef   = ($payArKey !== '' && isset($payByAr[$payArKey])) ? $payByAr[$payArKey] : null;
        $baseSal  = $payRef ? round((float) ($payRef['actual_wage_egp'] ?: $payRef['base_salary_egp']), 2) : 0.0;

        // Bonuses & allowances in month
        $bCond = $month !== 'ALL' ? ' AND SUBSTR(tx_date, 1, 7) = ?' : '';
        $bSt = $pdo->prepare("SELECT ROUND(COALESCE(SUM(amount_egp),0),2) FROM staff_bonuses_allowances WHERE LOWER(emp_username) = ? AND status = 'APPROVED_PAID'{$bCond}");
        $bSt->execute($month !== 'ALL' ? [strtolower($uname), $month] : [strtolower($uname)]);
        $bonEgp = (float) $bSt->fetchColumn();

        // Advances / commission installments paid in month
        $aCond = $month !== 'ALL' ? ' AND SUBSTR(tx_date, 1, 7) = ?' : '';
        $aSt = $pdo->prepare("SELECT ROUND(COALESCE(SUM(amount_egp),0),2) FROM financial_party_transactions WHERE entity_type = 'SALES_REP' AND LOWER(entity_code) = ? AND tx_kind IN ('DEPOSIT','INSTALLMENT','ADVANCE','ADVANCE_GIVEN','PAYOUT','FULL_SETTLEMENT'){$aCond}");
        $aSt->execute($month !== 'ALL' ? [strtolower($uname), $month] : [strtolower($uname)]);
        $advEgp = (float) $aSt->fetchColumn();

        $commEgp = $isOnl ? 0.0 : round((float) ($rs['comm_egp'] ?? 0.0), 2);
        $netDue  = round($baseSal + $commEgp + $bonEgp - $advEgp, 2);

        $sellersRows[] = [
            'entity_type'        => 'SALES_REP',
            'entity_code'        => $uname,
            'name_en'            => (string) $su['display_name_en'],
            'name_ar'            => (string) $su['display_name_ar'],
            'group_label'        => $isOnl ? 'ONLINE_UNIFIED' : 'SALES_REP',
            'branch_code'        => (string) $su['branch_scope'],
            'worked_days'        => $payRef ? (int) $payRef['worked_days'] : 30,
            'trips_count'        => (int) $rs['cnt'],
            'total_pax'          => (int) $rs['pax'],
            'sales_revenue_egp'  => round((float) $rs['rev_egp'], 2),
            'base_salary_egp'    => $baseSal,
            'commissions_egp'    => $commEgp,
            'bonuses_egp'        => $bonEgp,
            'advances_paid_egp'  => $advEgp,
            'net_payable_egp'    => $netDue,
        ];

        $totSummary['headcount']++;
        $totSummary['total_base_salary_egp']   = round($totSummary['total_base_salary_egp'] + $baseSal, 2);
        $totSummary['total_commissions_egp']   = round($totSummary['total_commissions_egp'] + $commEgp, 2);
        $totSummary['total_bonuses_egp']       = round($totSummary['total_bonuses_egp'] + $bonEgp, 2);
        $totSummary['total_advances_paid_egp'] = round($totSummary['total_advances_paid_egp'] + $advEgp, 2);
        $totSummary['total_net_payable_egp']   = round($totSummary['total_net_payable_egp'] + $netDue, 2);
    }

    // 2) Operational Staff, Dive Instructors, Boat Captains, Accounting & Jetty (`payroll_monthly_fact` + `users`)
    $staffRows = [];
    $seenPayAr = [];
    foreach ($pMapAll as $uKey => $pmInfo) {
        if (!empty($pmInfo['payroll_ar'])) {
            $CheckU = $pdo->prepare("SELECT role_code FROM users WHERE LOWER(username) = LOWER(?) LIMIT 1");
            $CheckU->execute([$uKey]);
            $rc = (string) $CheckU->fetchColumn();
            if ($rc === 'SALES_REP') {
                $seenPayAr[$pmInfo['payroll_ar']] = true;
            }
        }
    }

    foreach ($pmRows as $idx => $pr) {
        $arName = trim((string) $pr['emp_name_ar']);
        if (isset($seenPayAr[$arName])) {
            continue;
        }
        $seenPayAr[$arName] = true;
        $entityCode = 'PAY_EMP_' . (int) $pr['id'];
        foreach ($pMapAll as $uKey => $pmInfo) {
            if (($pmInfo['payroll_ar'] ?? '') === $arName) {
                $entityCode = $uKey;
                break;
            }
        }
        $baseSal = round((float) ($pr['actual_wage_egp'] ?: $pr['base_salary_egp']), 2);
        $commEgp = round((float) ($pr['commission_egp'] ?? 0.0), 2);
        $bonEgp  = round((float) ($pr['allowances_egp'] ?? 0.0) + (float) ($pr['bonuses_egp'] ?? 0.0), 2);
        $advEgp  = round((float) ($pr['advances_deductions_egp'] ?? 0.0), 2);

        // Include live approved bonuses & live party advances in `$month`
        $bCond = $month !== 'ALL' ? ' AND SUBSTR(tx_date, 1, 7) = ?' : '';
        $bSt = $pdo->prepare("SELECT ROUND(COALESCE(SUM(amount_egp),0),2) FROM staff_bonuses_allowances WHERE LOWER(emp_username) = ? AND status = 'APPROVED_PAID'{$bCond}");
        $bSt->execute($month !== 'ALL' ? [strtolower($entityCode), $month] : [strtolower($entityCode)]);
        $bonEgp = round($bonEgp + (float) $bSt->fetchColumn(), 2);

        $aSt = $pdo->prepare("SELECT ROUND(COALESCE(SUM(amount_egp),0),2) FROM financial_party_transactions WHERE entity_type = 'STAFF' AND LOWER(entity_code) = ? AND tx_kind IN ('DEPOSIT','INSTALLMENT','ADVANCE','ADVANCE_GIVEN','PAYOUT','FULL_SETTLEMENT'){$bCond}");
        $aSt->execute($month !== 'ALL' ? [strtolower($entityCode), $month] : [strtolower($entityCode)]);
        $advEgp = round($advEgp + (float) $aSt->fetchColumn(), 2);

        $netDue = round($baseSal + $commEgp + $bonEgp - $advEgp, 2);
        $staffRows[] = [
            'entity_type'        => 'STAFF',
            'entity_code'        => $entityCode,
            'name_en'            => $arName,
            'name_ar'            => $arName,
            'group_label'        => (string) ($pr['job_title_ar'] ?: 'STAFF'),
            'branch_code'        => (string) ($pr['branch_code'] ?: 'ALL'),
            'worked_days'        => (int) ($pr['worked_days'] ?? 30),
            'trips_count'        => 0,
            'total_pax'          => 0,
            'sales_revenue_egp'  => 0.0,
            'base_salary_egp'    => $baseSal,
            'commissions_egp'    => $commEgp,
            'bonuses_egp'        => $bonEgp,
            'advances_paid_egp'  => $advEgp,
            'net_payable_egp'    => $netDue,
        ];

        $totSummary['headcount']++;
        $totSummary['total_base_salary_egp']   = round($totSummary['total_base_salary_egp'] + $baseSal, 2);
        $totSummary['total_commissions_egp']   = round($totSummary['total_commissions_egp'] + $commEgp, 2);
        $totSummary['total_bonuses_egp']       = round($totSummary['total_bonuses_egp'] + $bonEgp, 2);
        $totSummary['total_advances_paid_egp'] = round($totSummary['total_advances_paid_egp'] + $advEgp, 2);
        $totSummary['total_net_payable_egp']   = round($totSummary['total_net_payable_egp'] + $netDue, 2);
    }

    return [
        'ok'           => true,
        'month'        => $month,
        'summary'      => $totSummary,
        'sellers_rows' => $sellersRows,
        'staff_rows'   => $staffRows,
    ];
}

/**
 * Suggest concrete valid Quad/Buggy vehicle splits for a given active guest count (`Adults + Children`).
 */
function sc_erp_suggest_valid_vehicle_splits(int $eligiblePax): string
{
    $p = max(1, $eligiblePax);
    if ($p === 1) {
        return '1 Single Quad (1S) or 1 Buggy 2P';
    }
    if ($p === 2) {
        return '1 Double Quad (1D), 2 Single Quads (2S), or 1 Buggy (2P/4P)';
    }
    $examples = [];
    if ($p % 2 === 0) {
        $half = intdiv($p, 2);
        $examples[] = "{$half} Double Quad" . ($half > 1 ? 's' : '');
        if ($half >= 2) {
            $examples[] = '2 Single + ' . ($half - 1) . ' Double Quad' . ($half - 1 > 1 ? 's' : '');
        }
    } else {
        $pairs = intdiv($p - 1, 2);
        $examples[] = "1 Single + {$pairs} Double Quad" . ($pairs > 1 ? 's' : '');
    }
    $examples[] = "{$p} Single Quads";
    if ($p <= 4) {
        $examples[] = '1 Family Buggy (4P)';
    }
    return implode(', or ', $examples);
}

/**
 * Validate PAX counts (`Adults + Children + Infants`) against Safari vehicles, Safari add-ons,
 * multi-person / tiered-capacity SKUs, and Marine/Diving activity breakdowns.
 *
 * @param array<string,mixed> $params
 * @return array<string,mixed>
 */
function sc_erp_validate_reservation_pax_and_activities(PDO $pdo, array $params): array
{
    $adults    = max(0, (int) ($params['adults'] ?? 0));
    $children  = max(0, (int) ($params['children'] ?? 0));
    $infants   = max(0, (int) ($params['infants'] ?? 0));
    $eligiblePax = $adults + $children;
    $totalPax    = $eligiblePax + $infants;

    $prodCode   = strtolower(trim((string) ($params['product_code'] ?? '')));
    $masterTrip = is_array($params['master_trip'] ?? null) ? $params['master_trip'] : null;
    $costDirect = is_array($params['cost_item_direct'] ?? null) ? $params['cost_item_direct'] : null;
    $tripCodeCanon = strtolower(trim((string) ($masterTrip['trip_code'] ?? ($costDirect['linked_trip_code'] ?? $prodCode))));
    if ($tripCodeCanon === '') {
        $tripCodeCanon = $prodCode;
    }
    $itemCodeCanon = strtolower(trim((string) ($costDirect['item_code'] ?? $prodCode)));
    $catCodeCanon  = strtolower(trim((string) ($masterTrip['category_code'] ?? ($costDirect['category_group'] ?? ''))));

    $rawIn     = is_array($params['raw_in'] ?? null) ? $params['raw_in'] : [];
    $safSpec   = is_array($params['safari_spec'] ?? null) ? $params['safari_spec'] : [];
    $addonMode = strtoupper(trim((string) ($params['addon_mode'] ?? ($safSpec['addon_mode'] ?? ''))));
    $hasExpMar = !empty($params['has_explicit_marine']);

    $errors = [];

    if ($eligiblePax <= 0) {
        $errors[] = 'At least 1 Adult (or active guest) is required for a trip reservation. (يجب إدخال بالغ واحد على الأقل للحجز)';
        return [
            'ok'           => false,
            'error'        => $errors[0],
            'errors'       => $errors,
            'eligible_pax' => $eligiblePax,
            'total_pax'    => $totalPax,
        ];
    }

    // Check raw non-negative inputs on explicit breakdown & safari fields
    $safFields = [
        'single_quad', 'double_quad', 'buggy_2pax', 'buggy_4pax',
        'camel_safari', 'camel_1hr', 'horse_ride',
        'bedouin_dinner', 'vip_bedouin_dinner', 'star_gazing', 'private_guide',
    ];
    foreach ($safFields as $sf) {
        if (array_key_exists($sf, $safSpec) && (int) $safSpec[$sf] < 0) {
            $errors[] = "Safari field '{$sf}' cannot be negative. (لا يمكن إدخال قيمة سالبة لبند {$sf})";
        }
    }
    foreach (['snork_pax', 'intro1_pax', 'intro2_pax', 'dives_pax'] as $mf) {
        if (array_key_exists($mf, $rawIn) && $rawIn[$mf] !== '' && $rawIn[$mf] !== null && (int) $rawIn[$mf] < 0) {
            $errors[] = "Marine activity field '{$mf}' cannot be negative. (لا يمكن إدخال عدد سالب للنشاط البحري)";
        }
    }

    // 1) Safari Vehicles capacity checks
    $sq = max(0, (int) ($safSpec['single_quad'] ?? 0));
    $dq = max(0, (int) ($safSpec['double_quad'] ?? 0));
    $b2 = max(0, (int) ($safSpec['buggy_2pax'] ?? 0));
    $b4 = max(0, (int) ($safSpec['buggy_4pax'] ?? 0));
    $totalVehicles = $sq + $dq + $b2 + $b4;
    $isCanyonSku = in_array($tripCodeCanon, ['exc-dahab-canyon-bluehole', 'sup-dahab'], true)
        || str_contains($tripCodeCanon, 'canyon')
        || str_contains($tripCodeCanon, 'dahab');

    if ($totalVehicles > 0) {
        $minRiders = ($sq * 1) + ($dq * 2) + ($b2 * 1) + ($b4 * 2);
        $maxRiders = ($sq * 1) + ($dq * 2) + ($b2 * 2) + ($b4 * 4);
        $suggest   = sc_erp_suggest_valid_vehicle_splits($eligiblePax);

        if ($minRiders > $eligiblePax) {
            $errors[] = "Vehicle mismatch: selected Quads/Buggies require at least {$minRiders} riders, but reservation only has {$eligiblePax} active PAX ({$adults} Adults + {$children} Child" . ($infants > 0 ? "; {$infants} Infant free excluded" : '') . "). Valid options: {$suggest}. (عدد الموتوسيكلات/الباجي أكبر من عدد الأفراد البالغين والأطفال — المتاح لـ {$eligiblePax} أفراد: {$suggest})";
        } elseif ($maxRiders < $eligiblePax && $addonMode !== 'ADD_TO_BASE_TRIP' && !$isCanyonSku) {
            $errors[] = "Vehicle capacity short: selected Quads/Buggies carry max {$maxRiders} riders, leaving " . ($eligiblePax - $maxRiders) . " of {$eligiblePax} active PAX without a vehicle. Valid options: {$suggest}. (عدد مقاعد الموتوسيكلات أقل من {$eligiblePax} أفراد — المتاح: {$suggest})";
        }
    }

    // 2) Safari Per-Guest Add-On Caps
    $camelTot = max(0, (int) ($safSpec['camel_safari'] ?? 0)) + max(0, (int) ($safSpec['camel_1hr'] ?? 0));
    $horseTot = max(0, (int) ($safSpec['horse_ride'] ?? 0));
    $dinTot   = max(0, (int) ($safSpec['bedouin_dinner'] ?? 0)) + max(0, (int) ($safSpec['vip_bedouin_dinner'] ?? 0));
    $starTot  = max(0, (int) ($safSpec['star_gazing'] ?? 0));
    $privTot  = max(0, (int) ($safSpec['private_guide'] ?? 0));

    if ($camelTot > $eligiblePax) {
        $errors[] = "Camel rides ({$camelTot}) cannot exceed active PAX ({$eligiblePax}). (عدد ركوب الجمال أكبر من عدد الأفراد)";
    }
    if ($horseTot > $eligiblePax) {
        $errors[] = "Horse rides ({$horseTot}) cannot exceed active PAX ({$eligiblePax}). (عدد ركوب الخيل أكبر من عدد الأفراد)";
    }
    if ($dinTot > $eligiblePax) {
        $errors[] = "Combined Bedouin Dinners (Standard + VIP = {$dinTot}) cannot exceed active PAX ({$eligiblePax}). (إجمالي العشاء البدوي والـ VIP أكبر من عدد الأفراد)";
    }
    if ($starTot > $eligiblePax) {
        $errors[] = "Star Gazing tickets ({$starTot}) cannot exceed active PAX ({$eligiblePax}). (عدد تذاكر النجوم أكبر من عدد الأفراد)";
    }
    if ($privTot > $eligiblePax) {
        $errors[] = "Private Guide count ({$privTot}) cannot exceed active PAX ({$eligiblePax}).";
    }

    // 3) Direct Multi-Person & Tiered-Capacity Catalog SKUs
    $checkPairSku = function (string $labelEn, string $labelAr) use ($eligiblePax, &$errors): void {
        if ($eligiblePax < 2 || ($eligiblePax % 2) !== 0) {
            $suggest = sc_erp_suggest_valid_vehicle_splits($eligiblePax);
            $errors[] = "{$labelEn} requires pairs of 2 guests per unit (2, 4, 6...), invalid for {$eligiblePax} active PAX. Please adjust PAX or use mixed Single + Double breakdown (e.g. {$suggest}). ({$labelAr} يتطلب عدد زوجي لكل وحدة — غير متوافق مع {$eligiblePax} أفراد)";
        }
    };

    if ($totalVehicles === 0) {
        if (in_array($tripCodeCanon, ['exc-safari-quad-double'], true) || in_array($itemCodeCanon, ['saf-quad-double'], true)) {
            $checkPairSku('Double Quad Bike (2 riders per quad)', 'الموتوسيكل الدبل (فردين على الموتوسيكل)');
        } elseif (in_array($tripCodeCanon, ['exc-safari-family-buggy'], true) || in_array($itemCodeCanon, ['saf-buggy-4pax'], true)) {
            if ($eligiblePax < 2) {
                $errors[] = "Family Buggy (4-Seater) requires at least 2 active PAX (currently {$eligiblePax}). (الباجي العائلي 4 أفراد يتطلب فردين على الأقل)";
            }
        }
    }

    if (in_array($tripCodeCanon, ['ops-parasailing-double'], true) || in_array($itemCodeCanon, ['ws-parasail-double', 'mtc-ops-parasailing-double'], true)) {
        $checkPairSku('Double Parasailing Flight (2 flyers tandem)', 'الباراشوت الدبل (فردين معاً)');
    }

    // Private boat PAX tiers (based on active guests for minimum tier threshold & total PAX including infants for hull capacity)
    if (in_array($tripCodeCanon, ['private-1-5', 'mtc-private-1-5'], true) || in_array($itemCodeCanon, ['mtc-private-1-5'], true)) {
        if ($totalPax > 5) {
            $errors[] = "Private Boat (1–5 guests) accepts max 5 total PAX (currently {$totalPax}); please select Private Boat 6–10 guests. (المركب الخاص 1–5 أفراد بحد أقصى 5 أفراد)";
        }
    } elseif (in_array($tripCodeCanon, ['private-6-10', 'mtc-private-6-10'], true) || in_array($itemCodeCanon, ['mtc-private-6-10'], true)) {
        if ($eligiblePax < 6 || $totalPax > 10) {
            $errors[] = "Private Boat (6–10 guests) requires 6 to 10 PAX (currently {$eligiblePax} active / {$totalPax} total). (المركب الخاص 6–10 أفراد غير متوافق مع {$totalPax} أفراد)";
        }
    } elseif (in_array($tripCodeCanon, ['private-11-15', 'mtc-private-11-15'], true) || in_array($itemCodeCanon, ['mtc-private-11-15'], true)) {
        if ($eligiblePax < 11 || $totalPax > 15) {
            $errors[] = "Private Boat (11–15 guests) requires 11 to 15 PAX (currently {$eligiblePax} active / {$totalPax} total). (المركب الخاص 11–15 فرد غير متوافق مع {$totalPax} أفراد)";
        }
    } elseif (in_array($tripCodeCanon, ['private-16-20', 'mtc-private-16-20'], true) || in_array($itemCodeCanon, ['mtc-private-16-20'], true)) {
        if ($eligiblePax < 16 || $totalPax > 20) {
            $errors[] = "Private Boat (16–20 guests) requires 16 to 20 PAX (currently {$eligiblePax} active / {$totalPax} total). (المركب الخاص 16–20 فرد غير متوافق مع {$totalPax} أفراد)";
        }
    } elseif (in_array($tripCodeCanon, ['ops-zodiac-youana-1h', 'ws-zodiac-youana-1h'], true) || in_array($itemCodeCanon, ['ws-zodiac-youana-1h', 'mtc-ops-zodiac-youana-1h'], true)) {
        if ($totalPax > 6) {
            $errors[] = "Zodiac Youana max capacity is 6 total PAX (currently {$totalPax}). (الحد الأقصى للزودياك 6 أفراد فقط)";
        }
    } elseif (in_array($tripCodeCanon, ['speed-1h', 'speed-2h', 'speed-3h'], true) || in_array($itemCodeCanon, ['mtc-speed-1h', 'mtc-speed-2h', 'mtc-speed-3h'], true)) {
        if ($totalPax > 12) {
            $errors[] = "Private Speedboat capacity is max 12 total PAX per boat (currently {$totalPax}). (الحد الأقصى للانش السريع 12 فرداً)";
        }
    }

    // 4) Marine / Diving / Snorkeling Breakdown checks (when explicit breakdown is supplied)
    if ($hasExpMar) {
        $snk  = max(0, (int) ($params['snork_pax'] ?? 0));
        $int1 = max(0, (int) ($params['intro1_pax'] ?? 0));
        $int2 = max(0, (int) ($params['intro2_pax'] ?? 0));
        $div  = max(0, (int) ($params['dives_pax'] ?? 0));
        $marineSum = $snk + $int1 + $int2 + $div;

        $pureLandPrefixes = ['exc-safari-', 'ops-safari-', 'exc-horse-', 'saf-', 'exc-cairo-', 'cai-', 'exc-luxor-', 'ext-luxor-', 'lux-', 'petra-', 'exc-mount-moses-'];
        $pureLandExact    = ['sinai-st-catherine', 'exc-dolphin-show', 'dolphin-show-pax', 'exc-dahab-canyon-bluehole', 'sup-dahab'];
        $isPureLandTrip   = in_array($tripCodeCanon, $pureLandExact, true) || in_array($itemCodeCanon, $pureLandExact, true);
        if (!$isPureLandTrip) {
            foreach ($pureLandPrefixes as $pfx) {
                if (str_starts_with($tripCodeCanon, $pfx) || str_starts_with($itemCodeCanon, $pfx)) {
                    $isPureLandTrip = true;
                    break;
                }
            }
        }
        // Explicitly exclude mixed-land-snorkel (Ras Mohammed bus) or glass/sub/dinner trips
        if (in_array($tripCodeCanon, ['exc-ras-mohammed-bus', 'snork-ras-land', 'exc-glass-bottom-boat', 'exc-royal-submarine', 'exc-romantic-dinner-cruise'], true)) {
            $isPureLandTrip = false;
        }

        if ($marineSum > $eligiblePax) {
            $errors[] = "Marine activities (Snk {$snk} + 1-Intro {$int1} + 2-Intro {$int2} + Diver {$div} = {$marineSum}) cannot exceed active PAX ({$eligiblePax} Adults+Children). (توزيع الأنشطة البحرية {$marineSum} أكبر من عدد الأفراد {$eligiblePax})";
        } elseif ($isPureLandTrip && $addonMode !== 'ADD_TO_BASE_TRIP' && $marineSum > 0) {
            $errors[] = "Diving / Snorkeling counts ({$marineSum}) cannot be set on a pure land/desert/aviation trip ({$tripCodeCanon}); clear Snk/Intro/Diver fields. (لا يمكن تسجيل غوص أو سنوركل على رحلة برية/سفاري/طيران خالصة)";
        } elseif (!$isPureLandTrip && $marineSum > 0) {
            $nonMarineWaterOrDry = [
                'ops-uw-photo-video', 'efr', 'ops-parasailing-single', 'ops-parasailing-double',
                'ws-parasail-single', 'ws-parasail-double', 'ops-banana-boat', 'ws-banana-tube',
                'ops-tube-sofa', 'mtc-ops-tube-sofa', 'exc-royal-submarine', 'sub-royal-seascope',
                'exc-glass-bottom-boat', 'boat-glass-bottom', 'exc-dolphin-show', 'dolphin-show-pax',
                'exc-dolphin-swim', 'dolphin-swim-pax',
                'exc-ras-mohammed-bus', 'exc-romantic-dinner-cruise', 'boat-dinner-cruise',
            ];
            if (!in_array($tripCodeCanon, $nonMarineWaterOrDry, true) && !in_array($itemCodeCanon, $nonMarineWaterOrDry, true) && $marineSum < $eligiblePax) {
                $errors[] = "Incomplete marine breakdown: assigned {$marineSum} of {$eligiblePax} active PAX across Snk/1-Intro/2-Intro/Diver. Assign all {$eligiblePax} guests (e.g. put remaining " . ($eligiblePax - $marineSum) . " in Snk) or leave all 4 boxes blank for auto-fill. (تم توزيع {$marineSum} فقط من أصل {$eligiblePax} أفراد بالأنشطة البحرية)";
            }
        }
    }

    return [
        'ok'           => count($errors) === 0,
        'error'        => $errors[0] ?? '',
        'errors'       => $errors,
        'eligible_pax' => $eligiblePax,
        'total_pax'    => $totalPax,
    ];
}

