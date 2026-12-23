<?php
declare(strict_types=1);

/**
 * Sea College Dive Club ERP — v3.20 Reservations Unification, Full Editor & Change Audit,
 * 3-Channel Booking Workflow, Pending Supplier Verification, and Per-Seller Dedicated Ledgers.
 *
 * Key Guarantees:
 * - Every trip name across dropdowns and reservations stays in English regardless of UI language (`EN` / `AR`).
 * - Fragmented SKUs are grouped under clean Unified Main Activities (`White Island`, `Safari`, `Cairo`, `Luxor`,
 *   `Canyon & Dahab`, `Tiran Island`, `Dolphin`, `Submarine & Glass Boat`, etc.) with dynamic attribute sub-items
 *   whose default quantities are always `0` (never pre-filled to total PAX).
 * - Canyon & Dahab maps strictly to `Ahmed Saad` (`AP_A_SAAD`) by default; multi-supplier selection is handled by
 *   Operation/Admin roles; newly proposed suppliers enter as `PENDING_ACCOUNTING` and cannot issue official supplier
 *   invoices until approved (`VERIFIED`) by Accounting Manager / Chief Accountant / GM / Owner.
 * - Full Reservation Editor records field-level `before -> after` diffs into `voucher_change_audit_log` and pushes
 *   real-time notifications (`🔔`) to Owners, General Manager, Chief Accountant, Accounting Manager, and Operations.
 * - Per-Seller Dedicated Ledger aggregates vouchers, PAX, trips, and `INSHEET 10%` / `OUT_SIDE 25%` commissions with
 *   strict RBAC & seller isolation.
 */

/**
 * Idempotently ensure v3.20 columns & indexes exist on runtime/ephemeral databases.
 */
function sc_erp_ensure_v320_schema(PDO $pdo): void
{
    $addColumns = static function (string $table, array $colDefs) use ($pdo): void {
        try {
            $cols = array_column($pdo->query("PRAGMA table_info({$table})")->fetchAll(), 'name');
        } catch (Throwable $e) {
            return;
        }
        if (!$cols) {
            return;
        }
        $colSet = array_flip($cols);
        foreach ($colDefs as $col => $ddl) {
            if (!isset($colSet[$col])) {
                try {
                    $pdo->exec("ALTER TABLE {$table} ADD COLUMN {$col} {$ddl}");
                } catch (Throwable $e) {
                    // Column may already exist in concurrent worker
                }
            }
        }
    };

    $addColumns('suppliers_directory', [
        'verification_status' => "TEXT NOT NULL DEFAULT 'VERIFIED'",
        'proposed_by'         => "TEXT NOT NULL DEFAULT 'SYSTEM'",
        'proposed_for_trip'   => "TEXT NOT NULL DEFAULT ''",
        'approved_by'         => "TEXT NOT NULL DEFAULT 'SYSTEM'",
        'approved_at'         => "TEXT NOT NULL DEFAULT ''",
    ]);

    $addColumns('reservations_fact', [
        'booking_channel_mode' => "TEXT NOT NULL DEFAULT 'INTERNAL_SELLER'",
        'trip_attributes_json' => "TEXT NOT NULL DEFAULT ''",
        'supplier_is_pending'  => 'INTEGER NOT NULL DEFAULT 0',
        'reservation_notes'    => "TEXT NOT NULL DEFAULT ''",
        'deposit_amount'       => 'REAL NOT NULL DEFAULT 0.0',
        'deposit_currency'     => "TEXT NOT NULL DEFAULT ''",
        'rest_amount'          => 'REAL NOT NULL DEFAULT 0.0',
        'rest_currency'        => "TEXT NOT NULL DEFAULT ''",
        'sheet_sort_order'     => 'INTEGER NOT NULL DEFAULT 0',
        'manual_category_key'  => "TEXT NOT NULL DEFAULT ''",
        'manual_section_key'   => "TEXT NOT NULL DEFAULT ''",
    ]);

    $addColumns('voucher_change_audit_log', [
        'reservation_id'     => 'INTEGER NOT NULL DEFAULT 0',
        'changed_fields_csv' => "TEXT NOT NULL DEFAULT ''",
        'before_json'        => "TEXT NOT NULL DEFAULT '{}'",
        'after_json'         => "TEXT NOT NULL DEFAULT '{}'",
        'diff_json'          => "TEXT NOT NULL DEFAULT '{}'",
    ]);

    try {
        $pdo->exec(
            'CREATE INDEX IF NOT EXISTS idx_sup_verif_status ON suppliers_directory(verification_status, is_active);
             CREATE INDEX IF NOT EXISTS idx_vcal_created ON voucher_change_audit_log(created_at DESC, id DESC);
             CREATE INDEX IF NOT EXISTS idx_res_bchan ON reservations_fact(booking_channel_mode, period_month);
             CREATE INDEX IF NOT EXISTS idx_res_sheet_sort ON reservations_fact(trip_date, sheet_sort_order, id);'
        );
    } catch (Throwable $e) {
        // Non-fatal index creation
    }

    try {
        $pdo->exec(
            "UPDATE reservations_fact
             SET booking_channel_mode = 'B2B_CLIENT'
             WHERE booking_channel_mode = 'INTERNAL_SELLER'
               AND (UPPER(COALESCE(seller_type, '')) = 'B2B_AGENCY' OR COALESCE(ar_client_code, '') != '')"
        );
        $pdo->exec(
            "UPDATE reservations_fact
             SET booking_channel_mode = 'DIRECT_CENTER'
             WHERE booking_channel_mode = 'INTERNAL_SELLER'
               AND COALESCE(ar_client_code, '') = ''
               AND COALESCE(seller_username, '') = ''
               AND (UPPER(COALESCE(seller_type, '')) IN ('CENTER_DIRECT', 'DIRECT_CENTER', 'CENTER', 'HOUSE_OPS')
                    OR UPPER(COALESCE(sales_rep, '')) IN ('', 'CENTER'))"
        );
        $pdo->exec(
            "UPDATE executors_directory SET linked_supplier_code = 'AP_SHARMINA' WHERE UPPER(display_name) IN ('HILTON', 'SHARMINA') AND linked_supplier_code IN ('', 'AP_EXTERNAL_BOATS');
             UPDATE executors_directory SET linked_supplier_code = 'AP_SUBMARINE' WHERE UPPER(display_name) IN ('UNITED', 'SUBMARINE') AND linked_supplier_code IN ('', 'AP_EXTERNAL_BOATS');"
        );
        // Zero out any auto-populated B2B receivable invoice rest_egp_equiv on live bookings where the agent entered 0 rest
        $pdo->exec(
            "UPDATE reservations_fact
             SET rest_egp_equiv = 0.0,
                 rest_collector_method = CASE WHEN UPPER(COALESCE(rest_collector_method, '')) = 'B2B_AGENCY_INVOICE' THEN '' ELSE rest_collector_method END,
                 payment_status = CASE WHEN COALESCE(deposit_egp_equiv, 0) > 0.5 OR COALESCE(desk_paid_egp, 0) > 0.5 THEN 'PAID' ELSE 'ALL_AGENCY' END
             WHERE (source_file LIKE 'LIVE_%' OR source_file = 'SELLER_SHARE_LINK')
               AND (UPPER(COALESCE(booking_channel_mode, '')) = 'B2B_CLIENT'
                    OR TRIM(COALESCE(ar_client_code, '')) != ''
                    OR UPPER(COALESCE(seller_type, '')) = 'B2B_AGENCY'
                    OR UPPER(COALESCE(rest_collector_method, '')) = 'B2B_AGENCY_INVOICE')
               AND COALESCE(rest_egp, 0) <= 0.01
               AND COALESCE(rest_usd, 0) <= 0.01
               AND COALESCE(rest_eur, 0) <= 0.01
               AND COALESCE(rest_gbp, 0) <= 0.01
               AND COALESCE(rest_amount, 0) <= 0.01
               AND COALESCE(rest_egp_equiv, 0) > 0.01"
        );
        // Clean accounting balance suffixes like '(CREDIT BALANCE)' from live B2B reservation labels
        $b2bDirtyRows = $pdo->query(
            "SELECT id, sales_rep, client_agency, ar_client_code
             FROM reservations_fact
             WHERE (UPPER(COALESCE(sales_rep, '')) LIKE '%CREDIT BALANCE%'
                    OR UPPER(COALESCE(client_agency, '')) LIKE '%CREDIT BALANCE%'
                    OR UPPER(COALESCE(sales_rep, '')) LIKE '%THROUGH OCT%'
                    OR UPPER(COALESCE(client_agency, '')) LIKE '%THROUGH OCT%')"
        )->fetchAll();
        if ($b2bDirtyRows && function_exists('sc_erp_clean_b2b_client_display_name')) {
            $uCleanB2b = $pdo->prepare('UPDATE reservations_fact SET sales_rep = ?, client_agency = ? WHERE id = ?');
            foreach ($b2bDirtyRows as $bdr) {
                $fb = trim((string) ($bdr['ar_client_code'] ?? ''));
                $cRep = sc_erp_clean_b2b_client_display_name((string) ($bdr['sales_rep'] ?? ''), $fb);
                $cAg  = sc_erp_clean_b2b_client_display_name((string) ($bdr['client_agency'] ?? ''), $cRep);
                $uCleanB2b->execute([$cRep, $cAg, (int) $bdr['id']]);
            }
        }
    } catch (Throwable $e) {
        // Non-fatal backfill
    }
}

/**
 * Determine whether the current user can approve/reject pending suppliers (`PENDING_ACCOUNTING` -> `VERIFIED`).
 * Restricted to Owner/Admin, General Manager, Chief Accountant, Accounting Manager, and Accountant.
 *
 * @param array<string,mixed> $user
 * @param list<string>        $perms
 */
function sc_erp_can_verify_suppliers(array $user, array $perms = []): bool
{
    $role = strtoupper(trim((string) ($user['role_code'] ?? '')));
    if (in_array($role, ['OWNER_ADMIN', 'GENERAL_MANAGER', 'CHIEF_ACCOUNTANT', 'ACCOUNTING_MANAGER', 'ACCOUNTANT'], true)) {
        return true;
    }
    return in_array('finance.view_costs', $perms, true) && in_array('gl.view_all_ledgers', $perms, true);
}

/**
 * Return the canonical Unified Main Activities schema (always in English!).
 *
 * Every attribute sub-item defaults to `default_qty => 0` (`control => 'counter'`) so selecting a trip
 * NEVER auto-fills add-on quantities to total PAX — the seller or reservation agent explicitly sets the
 * exact count for each item (e.g. `White Island` -> `With Mask & Snorkel Included = 2`).
 *
 * @return array<string,array<string,mixed>>
 */
function sc_erp_get_unified_main_trips_schema(): array
{
    return [
        'MAIN_WHITE_ISLAND' => [
            'family_code'        => 'MAIN_WHITE_ISLAND',
            'main_trip_name_en'  => 'White Island',
            'primary_sku'        => 'exc-white-island-yacht',
            'category_bucket'    => 'SEA_BOAT',
            'variant_skus'       => ['exc-white-island-yacht', 'snork-ras-adult', 'snork-ras-child', 'ops-partner-intro-yacht'],
            'attributes'         => [
                ['code' => 'WI_TRIP_ONLY',    'label_en' => 'White Island Only (Standard Boat & Lunch)',        'unit_sell_eur' => 0.0,  'unit_cost_egp' => 0.0,   'supplier_code' => 'SEA_COLLEGE', 'default_qty' => 0, 'max_mode' => 'ACTIVE_PAX'],
                ['code' => 'WI_WITH_MASK',    'label_en' => 'With Mask & Snorkel Included',                     'unit_sell_eur' => 4.0,  'unit_cost_egp' => 50.0,  'supplier_code' => 'SEA_COLLEGE', 'default_qty' => 0, 'max_mode' => 'ACTIVE_PAX'],
                ['code' => 'WI_FULL_EQUIP',   'label_en' => 'With Full Snorkeling Equipment Included',          'unit_sell_eur' => 8.0,  'unit_cost_egp' => 100.0, 'supplier_code' => 'SEA_COLLEGE', 'default_qty' => 0, 'max_mode' => 'ACTIVE_PAX'],
                ['code' => 'WI_EXTRA_INTRO',  'label_en' => 'Intro Dive Upgrade on Boat',                       'unit_sell_eur' => 15.0, 'unit_cost_egp' => 150.0, 'supplier_code' => 'SEA_COLLEGE', 'default_qty' => 0, 'max_mode' => 'ANY'],
                ['code' => 'WI_UW_PHOTO',     'label_en' => 'Underwater Photo & 4K Reels Package',              'unit_sell_eur' => 25.0, 'unit_cost_egp' => 250.0, 'supplier_code' => 'SEA_COLLEGE', 'default_qty' => 0, 'max_mode' => 'ANY'],
            ],
        ],
        'MAIN_TIRAN_ISLAND' => [
            'family_code'        => 'MAIN_TIRAN_ISLAND',
            'main_trip_name_en'  => 'Tiran Island',
            'primary_sku'        => 'exc-tiran-island-yacht',
            'category_bucket'    => 'SEA_BOAT',
            'variant_skus'       => ['exc-tiran-island-yacht'],
            'attributes'         => [
                ['code' => 'TI_TRIP_ONLY',    'label_en' => 'Tiran Island Only (Standard Boat & Lunch)',        'unit_sell_eur' => 0.0,  'unit_cost_egp' => 0.0,   'supplier_code' => 'SEA_COLLEGE', 'default_qty' => 0, 'max_mode' => 'ACTIVE_PAX'],
                ['code' => 'TI_WITH_MASK',    'label_en' => 'With Mask & Snorkel Included',                     'unit_sell_eur' => 4.0,  'unit_cost_egp' => 50.0,  'supplier_code' => 'SEA_COLLEGE', 'default_qty' => 0, 'max_mode' => 'ACTIVE_PAX'],
                ['code' => 'TI_FULL_EQUIP',   'label_en' => 'With Full Snorkeling Equipment Included',          'unit_sell_eur' => 8.0,  'unit_cost_egp' => 100.0, 'supplier_code' => 'SEA_COLLEGE', 'default_qty' => 0, 'max_mode' => 'ACTIVE_PAX'],
                ['code' => 'TI_EXTRA_INTRO',  'label_en' => 'Intro Dive Upgrade on Boat',                       'unit_sell_eur' => 15.0, 'unit_cost_egp' => 150.0, 'supplier_code' => 'SEA_COLLEGE', 'default_qty' => 0, 'max_mode' => 'ANY'],
                ['code' => 'TI_UW_PHOTO',     'label_en' => 'Underwater Photo & 4K Reels Package',              'unit_sell_eur' => 25.0, 'unit_cost_egp' => 250.0, 'supplier_code' => 'SEA_COLLEGE', 'default_qty' => 0, 'max_mode' => 'ANY'],
            ],
        ],
        'MAIN_SAFARI' => [
            'family_code'        => 'MAIN_SAFARI',
            'main_trip_name_en'  => 'Safari',
            'primary_sku'        => 'exc-safari-quad-single',
            'category_bucket'    => 'SAFARI',
            'variant_skus'       => [
                'exc-safari-quad-single', 'exc-safari-quad-double', 'exc-safari-family-buggy',
                'exc-safari-vip-bedouin-dinner', 'ops-safari-quad-moto', 'ops-safari-dune-buggy', 'ops-safari-vip-bedouin',
            ],
            'uses_safari_matrix' => true,
            'attributes'         => [],
        ],
        'MAIN_CAIRO' => [
            'family_code'        => 'MAIN_CAIRO',
            'main_trip_name_en'  => 'Cairo',
            'primary_sku'        => 'exc-cairo-by-bus',
            'category_bucket'    => 'CAIRO_LUXOR',
            'variant_skus'       => ['exc-cairo-by-bus', 'exc-cairo-grand-museum-bus', 'exc-cairo-by-plane'],
            'attributes'         => [
                ['code' => 'CAI_NILE_FELUCCA', 'label_en' => 'Nile Felucca Boat Ride in Cairo',                 'unit_sell_eur' => 10.0, 'unit_cost_egp' => 250.0, 'supplier_code' => 'AP_A_SAAD',   'default_qty' => 0, 'max_mode' => 'ACTIVE_PAX'],
                ['code' => 'CAI_GEM_UPGRADE',  'label_en' => 'Grand Egyptian Museum (GEM) VIP Entry',           'unit_sell_eur' => 15.0, 'unit_cost_egp' => 550.0, 'supplier_code' => 'AP_A_SAAD',   'default_qty' => 0, 'max_mode' => 'ACTIVE_PAX'],
                ['code' => 'CAI_PRIVATE_VAN',  'label_en' => 'Private Guide & VIP Van Upgrade',                 'unit_sell_eur' => 45.0, 'unit_cost_egp' => 1800.0,'supplier_code' => 'AP_ONE_TOUR', 'default_qty' => 0, 'max_mode' => 'ANY'],
            ],
        ],
        'MAIN_LUXOR' => [
            'family_code'        => 'MAIN_LUXOR',
            'main_trip_name_en'  => 'Luxor',
            'primary_sku'        => 'exc-luxor-by-plane',
            'category_bucket'    => 'CAIRO_LUXOR',
            'variant_skus'       => ['exc-luxor-by-plane'],
            'attributes'         => [
                ['code' => 'LUX_KARNAK_VALLEY','label_en' => 'Valley of the Kings & Karnak Full Entry',         'unit_sell_eur' => 0.0,  'unit_cost_egp' => 0.0,   'supplier_code' => 'AP_LUXOR_TOURS', 'default_qty' => 0, 'max_mode' => 'ACTIVE_PAX'],
                ['code' => 'LUX_NILE_BOAT',    'label_en' => 'Luxor Nile MotorBoat Crossing & Banana Island',   'unit_sell_eur' => 12.0, 'unit_cost_egp' => 300.0, 'supplier_code' => 'AP_LUXOR_TOURS', 'default_qty' => 0, 'max_mode' => 'ACTIVE_PAX'],
                ['code' => 'LUX_BALLOON',      'label_en' => 'Sunrise Hot Air Balloon Add-On',                  'unit_sell_eur' => 65.0, 'unit_cost_egp' => 2600.0,'supplier_code' => 'AP_LUXOR_TOURS', 'default_qty' => 0, 'max_mode' => 'ACTIVE_PAX'],
            ],
        ],
        'MAIN_CANYON_DAHAB' => [
            'family_code'        => 'MAIN_CANYON_DAHAB',
            'main_trip_name_en'  => 'Canyon & Dahab',
            'primary_sku'        => 'exc-dahab-canyon-bluehole',
            'category_bucket'    => 'EXCURSIONS',
            'variant_skus'       => ['exc-dahab-canyon-bluehole', 'sup-dahab'],
            'attributes'         => [
                ['code' => 'CAN_SINGLE_QUAD',  'label_en' => 'Quad Safari Single (1 Rider)',  'unit_sell_eur' => 12.0, 'unit_cost_egp' => 200.0, 'supplier_code' => 'AP_A_SAAD', 'default_qty' => 0, 'max_mode' => 'ACTIVE_PAX', 'rider_min' => 1, 'rider_max' => 1],
                ['code' => 'CAN_DOUBLE_QUAD',  'label_en' => 'Quad Safari Double (2 Riders)', 'unit_sell_eur' => 18.0, 'unit_cost_egp' => 300.0, 'supplier_code' => 'AP_A_SAAD', 'default_qty' => 0, 'max_mode' => 'ACTIVE_PAX', 'rider_min' => 2, 'rider_max' => 2],
            ],
        ],
        'MAIN_RAS_MOHAMMED_BUS' => [
            'family_code'        => 'MAIN_RAS_MOHAMMED_BUS',
            'main_trip_name_en'  => 'Ras Mohammed by Bus',
            'primary_sku'        => 'exc-ras-mohammed-bus',
            'category_bucket'    => 'EXCURSIONS',
            'variant_skus'       => ['exc-ras-mohammed-bus', 'snork-ras-land'],
            'attributes'         => [
                ['code' => 'RMB_BUS_ONLY',     'label_en' => 'Ras Mohammed by Bus Only (Park Entry Included)',  'unit_sell_eur' => 0.0,  'unit_cost_egp' => 0.0,   'supplier_code' => 'AP_A_SAAD', 'default_qty' => 0, 'max_mode' => 'ACTIVE_PAX'],
                ['code' => 'RMB_WITH_MASK',    'label_en' => 'With Mask & Snorkel Included',                    'unit_sell_eur' => 4.0,  'unit_cost_egp' => 50.0,  'supplier_code' => 'AP_A_SAAD', 'default_qty' => 0, 'max_mode' => 'ACTIVE_PAX'],
                ['code' => 'RMB_FULL_EQUIP',   'label_en' => 'With Full Snorkeling Equipment Included',         'unit_sell_eur' => 8.0,  'unit_cost_egp' => 100.0, 'supplier_code' => 'AP_A_SAAD', 'default_qty' => 0, 'max_mode' => 'ACTIVE_PAX'],
            ],
        ],
        'MAIN_ST_CATHERINE' => [
            'family_code'        => 'MAIN_ST_CATHERINE',
            'main_trip_name_en'  => 'Mount Moses & St. Catherine',
            'primary_sku'        => 'exc-mount-moses-st-catherine',
            'category_bucket'    => 'EXCURSIONS',
            'variant_skus'       => ['exc-mount-moses-st-catherine'],
            'attributes'         => [
                ['code' => 'STC_STD_CLIMB',    'label_en' => 'Sunrise Climb & Monastery Guided Visit',          'unit_sell_eur' => 0.0,  'unit_cost_egp' => 0.0,   'supplier_code' => 'AP_A_SAAD', 'default_qty' => 0, 'max_mode' => 'ACTIVE_PAX'],
                ['code' => 'STC_MOUNTAIN_CAMEL','label_en'=> 'Mountain Camel Ascent Assist',                    'unit_sell_eur' => 15.0, 'unit_cost_egp' => 500.0, 'supplier_code' => 'AP_A_SAAD', 'default_qty' => 0, 'max_mode' => 'ACTIVE_PAX'],
            ],
        ],
        'MAIN_DOLPHIN' => [
            'family_code'        => 'MAIN_DOLPHIN',
            'main_trip_name_en'  => 'Dolphin',
            'primary_sku'        => 'exc-dolphin-show',
            'category_bucket'    => 'EXCURSIONS',
            'variant_skus'       => ['exc-dolphin-show', 'exc-dolphin-swim'],
            'attributes'         => [
                ['code' => 'DOL_PHOTO_PRINT',  'label_en' => 'Printed & Digital Photo with Dolphin',            'unit_sell_eur' => 15.0, 'unit_cost_egp' => 450.0, 'supplier_code' => 'AP_DOLPHIN', 'default_qty' => 0, 'max_mode' => 'ANY'],
            ],
        ],
        'MAIN_SUBMARINE' => [
            'family_code'        => 'MAIN_SUBMARINE',
            'main_trip_name_en'  => 'Submarine',
            'primary_sku'        => 'exc-royal-submarine',
            'category_bucket'    => 'EXCURSIONS',
            'variant_skus'       => ['exc-royal-submarine', 'sub-royal-seascope'],
            'attributes'         => [
                ['code' => 'SUB_WINDOW_VIP',   'label_en' => 'Panoramic Window Seat & Drink',                   'unit_sell_eur' => 0.0,  'unit_cost_egp' => 0.0,   'supplier_code' => 'AP_SUBMARINE', 'default_qty' => 0, 'max_mode' => 'ACTIVE_PAX'],
            ],
        ],
        'MAIN_GLASS_BOAT' => [
            'family_code'        => 'MAIN_GLASS_BOAT',
            'main_trip_name_en'  => 'Glass Boat',
            'primary_sku'        => 'exc-glass-bottom-boat',
            'category_bucket'    => 'EXCURSIONS',
            'variant_skus'       => ['exc-glass-bottom-boat', 'boat-glass-bottom'],
            'attributes'         => [
                ['code' => 'GB_REEF_TOUR',     'label_en' => 'Coral Reef Glass-Bottom Tour & Drink',            'unit_sell_eur' => 0.0,  'unit_cost_egp' => 0.0,   'supplier_code' => 'AP_SHARMINA', 'default_qty' => 0, 'max_mode' => 'ACTIVE_PAX'],
            ],
        ],
        'MAIN_DINNER_CRUISE' => [
            'family_code'        => 'MAIN_DINNER_CRUISE',
            'main_trip_name_en'  => 'Dinner Cruise',
            'primary_sku'        => 'exc-romantic-dinner-cruise',
            'category_bucket'    => 'EXCURSIONS',
            'variant_skus'       => ['exc-romantic-dinner-cruise'],
            'attributes'         => [
                ['code' => 'DC_SEAFOOD_BUFFET','label_en' => 'VIP Seafood Table Upgrade',                       'unit_sell_eur' => 12.0, 'unit_cost_egp' => 400.0, 'supplier_code' => 'AP_DINNER_CRUISE', 'default_qty' => 0, 'max_mode' => 'ACTIVE_PAX'],
                ['code' => 'DC_CAKE_CELEB',    'label_en' => 'Birthday / Honeymoon Cake Celebration',           'unit_sell_eur' => 15.0, 'unit_cost_egp' => 450.0, 'supplier_code' => 'AP_DINNER_CRUISE', 'default_qty' => 0, 'max_mode' => 'ANY'],
            ],
        ],
        'MAIN_HORSE_RIDING' => [
            'family_code'        => 'MAIN_HORSE_RIDING',
            'main_trip_name_en'  => 'Horse Riding',
            'primary_sku'        => 'exc-horse-riding-beach',
            'category_bucket'    => 'EXCURSIONS',
            'variant_skus'       => ['exc-horse-riding-beach'],
            'attributes'         => [
                ['code' => 'HR_SEA_SWIM',      'label_en' => 'Swimming in Red Sea with Horse (1 Hr)',           'unit_sell_eur' => 10.0, 'unit_cost_egp' => 300.0, 'supplier_code' => 'AP_HORSE', 'default_qty' => 0, 'max_mode' => 'ACTIVE_PAX'],
            ],
        ],
        'MAIN_WATERSPORTS' => [
            'family_code'        => 'MAIN_WATERSPORTS',
            'main_trip_name_en'  => 'Parasailing & Watersports',
            'primary_sku'        => 'ops-parasailing-double',
            'category_bucket'    => 'WATER_SPORTS',
            'variant_skus'       => ['ops-parasailing-double', 'ops-parasailing-single', 'ops-banana-boat', 'ops-tube-sofa'],
            'attributes'         => [
                ['code' => 'WS_BANANA_ADD',    'label_en' => 'Banana Boat Ride Add-On',                         'unit_sell_eur' => 10.0, 'unit_cost_egp' => 150.0, 'supplier_code' => 'AP_SHARMINA', 'default_qty' => 0, 'max_mode' => 'ACTIVE_PAX'],
                ['code' => 'WS_TUBE_ADD',      'label_en' => 'Crazy Tube / Sofa Ride Add-On',                   'unit_sell_eur' => 12.0, 'unit_cost_egp' => 180.0, 'supplier_code' => 'AP_SHARMINA', 'default_qty' => 0, 'max_mode' => 'ACTIVE_PAX'],
            ],
        ],
        'MAIN_SPEEDBOAT_ZODIAC' => [
            'family_code'        => 'MAIN_SPEEDBOAT_ZODIAC',
            'main_trip_name_en'  => 'Speedboat & Zodiac',
            'primary_sku'        => 'speed-1h',
            'category_bucket'    => 'WATER_SPORTS',
            'variant_skus'       => ['speed-1h', 'speed-2h', 'speed-3h', 'ops-zodiac-youana-1h', 'sup-zodiac', 'sup-zodiac-early'],
            'attributes'         => [
                ['code' => 'SPD_WITH_MASK',    'label_en' => 'With Mask & Snorkel Included',                    'unit_sell_eur' => 4.0,  'unit_cost_egp' => 50.0,  'supplier_code' => 'SEA_COLLEGE', 'default_qty' => 0, 'max_mode' => 'ACTIVE_PAX'],
                ['code' => 'SPD_FULL_EQUIP',   'label_en' => 'With Full Snorkeling Equipment Included',         'unit_sell_eur' => 8.0,  'unit_cost_egp' => 100.0, 'supplier_code' => 'SEA_COLLEGE', 'default_qty' => 0, 'max_mode' => 'ACTIVE_PAX'],
            ],
        ],
        'MAIN_PRIVATE_BOAT' => [
            'family_code'        => 'MAIN_PRIVATE_BOAT',
            'main_trip_name_en'  => 'Private Boat Charter',
            'primary_sku'        => 'private-1-5',
            'category_bucket'    => 'SEA_BOAT',
            'variant_skus'       => ['private-1-5', 'private-6-10', 'private-11-15', 'private-16-20'],
            'attributes'         => [
                ['code' => 'PVT_FULL_EQUIP',   'label_en' => 'With Full Snorkeling Equipment Included',         'unit_sell_eur' => 8.0,  'unit_cost_egp' => 100.0, 'supplier_code' => 'SEA_COLLEGE', 'default_qty' => 0, 'max_mode' => 'ACTIVE_PAX'],
                ['code' => 'PVT_INTRO_DIVE',   'label_en' => 'Private Instructor Intro Dive',                   'unit_sell_eur' => 20.0, 'unit_cost_egp' => 200.0, 'supplier_code' => 'SEA_COLLEGE', 'default_qty' => 0, 'max_mode' => 'ANY'],
                ['code' => 'PVT_SEAFOOD_VIP',  'label_en' => 'VIP Fresh Seafood & Grill Upgrade',               'unit_sell_eur' => 20.0, 'unit_cost_egp' => 650.0, 'supplier_code' => 'SEA_COLLEGE', 'default_qty' => 0, 'max_mode' => 'ACTIVE_PAX'],
            ],
        ],
        'MAIN_INTRO_DIVING' => [
            'family_code'        => 'MAIN_INTRO_DIVING',
            'main_trip_name_en'  => 'Intro Diving (Discover Scuba)',
            'primary_sku'        => 'dsd-quick-boat',
            'category_bucket'    => 'DIVING_COURSES',
            'variant_skus'       => ['dsd-quick-boat', 'dsd-2-boat', 'dsd-quick-reef', 'dsd-2-reef', 'dsd', 'ops-extra-intro-dive'],
            'attributes'         => [
                ['code' => 'DSD_FULL_EQUIP',   'label_en' => 'Full Scuba Equipment Included',                   'unit_sell_eur' => 0.0,  'unit_cost_egp' => 0.0,   'supplier_code' => 'SEA_COLLEGE', 'default_qty' => 0, 'max_mode' => 'ACTIVE_PAX'],
                ['code' => 'DSD_UW_PHOTO',     'label_en' => 'Underwater Photo & 4K Reels Package',             'unit_sell_eur' => 25.0, 'unit_cost_egp' => 250.0, 'supplier_code' => 'SEA_COLLEGE', 'default_qty' => 0, 'max_mode' => 'ANY'],
            ],
        ],
        'MAIN_SHORE_SNORKELING' => [
            'family_code'        => 'MAIN_SHORE_SNORKELING',
            'main_trip_name_en'  => 'Beach & House Reef Snorkeling',
            'primary_sku'        => 'snork-beach-day',
            'category_bucket'    => 'DIVING_BEACH',
            'variant_skus'       => ['snork-beach-day', 'snork-beach-night'],
            'attributes'         => [
                ['code' => 'BCH_WITH_MASK',    'label_en' => 'With Mask & Snorkel Included',                    'unit_sell_eur' => 4.0,  'unit_cost_egp' => 50.0,  'supplier_code' => 'SEA_COLLEGE', 'default_qty' => 0, 'max_mode' => 'ACTIVE_PAX'],
                ['code' => 'BCH_FULL_EQUIP',   'label_en' => 'With Full Snorkeling Equipment Included',         'unit_sell_eur' => 8.0,  'unit_cost_egp' => 100.0, 'supplier_code' => 'SEA_COLLEGE', 'default_qty' => 0, 'max_mode' => 'ACTIVE_PAX'],
            ],
        ],
        'MAIN_CERTIFIED_DIVING' => [
            'family_code'        => 'MAIN_CERTIFIED_DIVING',
            'main_trip_name_en'  => 'Certified Diving Packages',
            'primary_sku'        => 'dive-2',
            'category_bucket'    => 'DIVING_COURSES',
            'variant_skus'       => [
                'check-dive', 'scuba-review', 'dive-1', 'dive-2', 'dive-3', 'dive-4', 'dive-5',
                'dive-6', 'dive-7', 'dive-8', 'dive-9', 'dive-10', 'dive-extra',
                'sup-night', 'sup-thistlegorm', 'sup-dunraven', 'sup-millionhope',
            ],
            'attributes'         => [
                ['code' => 'CDV_OWN_EQUIP',    'label_en' => 'Own Equipment (Tanks & Weights Only)',            'unit_sell_eur' => 0.0,  'unit_cost_egp' => 0.0,   'supplier_code' => 'SEA_COLLEGE', 'default_qty' => 0, 'max_mode' => 'ACTIVE_PAX'],
                ['code' => 'CDV_FULL_EQUIP',   'label_en' => 'With Full Scuba Equipment Rental',                'unit_sell_eur' => 25.0, 'unit_cost_egp' => 150.0, 'supplier_code' => 'SEA_COLLEGE', 'default_qty' => 0, 'max_mode' => 'ACTIVE_PAX'],
                ['code' => 'CDV_NITROX_FILL',  'label_en' => 'Nitrox EANx32 Tank Upgrade',                      'unit_sell_eur' => 8.0,  'unit_cost_egp' => 80.0,  'supplier_code' => 'SEA_COLLEGE', 'default_qty' => 0, 'max_mode' => 'ANY'],
                ['code' => 'CDV_PRIVATE_GUIDE','label_en' => 'Private Dive Guide',                              'unit_sell_eur' => 45.0, 'unit_cost_egp' => 500.0, 'supplier_code' => 'SEA_COLLEGE', 'default_qty' => 0, 'max_mode' => 'ANY'],
            ],
        ],
        'MAIN_PADI_COURSES' => [
            'family_code'        => 'MAIN_PADI_COURSES',
            'main_trip_name_en'  => 'PADI Diving Courses',
            'primary_sku'        => 'owd',
            'category_bucket'    => 'DIVING_COURSES',
            'variant_skus'       => [
                'bubblemaker', 'seal-team', 'scuba-diver', 'upgrade-owd', 'owd',
                'aowd', 'aowd-green', 'efr', 'rescue', 'nitrox', 'spec-2', 'spec-3',
                'deep', 'wreck', 'night', 'sidemount', 'adaptive', 'divemaster',
                'bundle-stars', 'bundle-super', 'bundle-mega', 'bundle-heros', 'padi-cert-fee',
            ],
            'attributes'         => [
                ['code' => 'PADI_ELEARNING',   'label_en' => 'PADI eLearning & Certification PIC Included',     'unit_sell_eur' => 0.0,  'unit_cost_egp' => 0.0,   'supplier_code' => 'SEA_COLLEGE', 'default_qty' => 0, 'max_mode' => 'ACTIVE_PAX'],
                ['code' => 'PADI_FULL_EQUIP',  'label_en' => 'Course Full Equipment Included',                  'unit_sell_eur' => 0.0,  'unit_cost_egp' => 0.0,   'supplier_code' => 'SEA_COLLEGE', 'default_qty' => 0, 'max_mode' => 'ACTIVE_PAX'],
            ],
        ],
        'MAIN_EQUIPMENT_EXTRAS' => [
            'family_code'        => 'MAIN_EQUIPMENT_EXTRAS',
            'main_trip_name_en'  => 'Equipment Rental & Supplements',
            'primary_sku'        => 'eq-full',
            'category_bucket'    => 'DIVING_COURSES',
            'variant_skus'       => [
                'fee-boat', 'fee-park', 'private-guide', 'ops-uw-photo-video',
                'eq-full', 'eq-mask', 'eq-fins', 'eq-bcd', 'eq-reg', 'eq-wetsuit',
                'eq-boots', 'eq-computer', 'eq-torch', 'eq-15air', 'eq-15nx', 'eq-12nx',
                'eq-sm-tank', 'eq-sm-full', 'ins-3', 'ins-7', 'ins-10', 'ins-14',
            ],
            'attributes'         => [],
        ],
    ];
}

/**
 * Classify any SKU code + English trip name into its Unified Main Family metadata.
 * Custom trips not matching any consolidated family stand alone as their own English main activity!
 *
 * @return array{family_code:string,main_trip_name_en:string,is_unified_main:bool,primary_sku:string,attributes:list<array<string,mixed>>}
 */
function sc_erp_classify_trip_to_main_family(string $tripCode, string $nameEn): array
{
    static $skuToFamily = null;
    $schema = sc_erp_get_unified_main_trips_schema();
    if ($skuToFamily === null) {
        $skuToFamily = [];
        foreach ($schema as $famCode => $fam) {
            foreach (($fam['variant_skus'] ?? []) as $vSku) {
                $skuToFamily[strtolower(trim((string) $vSku))] = $famCode;
            }
        }
    }

    $lcCode = strtolower(trim($tripCode));
    if (isset($skuToFamily[$lcCode])) {
        $fam  = $schema[$skuToFamily[$lcCode]];
        $prim = strtolower((string) $fam['primary_sku']);
        return [
            'family_code'       => (string) $fam['family_code'],
            'main_trip_name_en' => (string) $fam['main_trip_name_en'],
            'is_unified_main'   => ($lcCode === $prim),
            'primary_sku'       => (string) $fam['primary_sku'],
            'attributes'        => array_values($fam['attributes'] ?? []),
        ];
    }

    $up       = strtoupper(trim($nameEn));
    $matchFam = '';
    if (str_contains($up, 'WHITE ISLAND')) {
        $matchFam = 'MAIN_WHITE_ISLAND';
    } elseif (str_contains($up, 'TIRAN') && !str_contains($up, 'SPEED')) {
        $matchFam = 'MAIN_TIRAN_ISLAND';
    } elseif (str_contains($up, 'CANYON') || str_contains($up, 'DAHAB') || str_contains($up, 'BLUE HOLE')) {
        $matchFam = 'MAIN_CANYON_DAHAB';
    } elseif (str_contains($up, 'SAFARI') || str_contains($up, 'QUAD') || str_contains($up, 'BUGGY')) {
        $matchFam = 'MAIN_SAFARI';
    } elseif (str_contains($up, 'CAIRO')) {
        $matchFam = 'MAIN_CAIRO';
    } elseif (str_contains($up, 'LUXOR')) {
        $matchFam = 'MAIN_LUXOR';
    } elseif (str_contains($up, 'RAS MOHAMMED') && (str_contains($up, 'BUS') || str_contains($up, 'LAND'))) {
        $matchFam = 'MAIN_RAS_MOHAMMED_BUS';
    } elseif (str_contains($up, 'DOLPHIN') || str_contains($up, 'DOLPHHIN')) {
        $matchFam = 'MAIN_DOLPHIN';
    } elseif (str_contains($up, 'GLASS BOAT') || str_contains($up, 'GLASSBOAT') || str_contains($up, 'GLASS BOTTOM') || str_contains($up, 'GLASS-BOTTOM')) {
        $matchFam = 'MAIN_GLASS_BOAT';
    } elseif (str_contains($up, 'SUBMARINE') || str_contains($up, 'SUB MARINE') || str_contains($up, 'SEASCOPE')) {
        $matchFam = 'MAIN_SUBMARINE';
    } elseif (preg_match('/PARAS[A-Z]*L|PARAC[A-Z]*L|PARIS[A-Z]*L|PAEAS[A-Z]*L|PARASI+NG|PRASIL|PARSIL|PARACHUT|BANAN[A]?|TUB[EA]|SOFA/', $up)) {
        $matchFam = 'MAIN_WATERSPORTS';
    }

    if ($matchFam !== '' && isset($schema[$matchFam])) {
        $fam      = $schema[$matchFam];
        $isCustom = str_starts_with($lcCode, 'custom')
            || str_starts_with($lcCode, 'cust')
            || str_starts_with($lcCode, 'ext-')
            || str_starts_with($lcCode, 'trip-')
            || str_starts_with($lcCode, 'man-');
        return [
            'family_code'       => $isCustom ? ('CUSTOM_' . strtoupper($tripCode)) : (string) $fam['family_code'],
            'main_trip_name_en' => $isCustom ? trim($nameEn) : (string) $fam['main_trip_name_en'],
            'is_unified_main'   => $isCustom ? true : ($lcCode === strtolower((string) $fam['primary_sku'])),
            'primary_sku'       => $isCustom ? $tripCode : (string) $fam['primary_sku'],
            'attributes'        => array_values($fam['attributes'] ?? []),
        ];
    }

    $cleanName = trim($nameEn) !== '' ? trim($nameEn) : $tripCode;
    return [
        'family_code'       => 'CUSTOM_' . strtoupper((string) preg_replace('/[^A-Za-z0-9_]/', '_', $tripCode)),
        'main_trip_name_en' => $cleanName,
        'is_unified_main'   => true,
        'primary_sku'       => $tripCode,
        'attributes'        => [],
    ];
}

/**
 * Normalize any legacy or localized trip name to clean English display title.
 */
function sc_erp_normalize_english_trip_title(string $tripCode, string $rawTitle): string
{
    $fam      = sc_erp_classify_trip_to_main_family($tripCode, $rawTitle);
    $mainEn   = trim((string) ($fam['main_trip_name_en'] ?? ''));
    $cleanRaw = trim((string) preg_replace('/[\x{0600}-\x{06FF}]+/u', '', $rawTitle));
    $cleanRaw = trim((string) preg_replace('/\s{2,}/', ' ', $cleanRaw), " -–—•/|");

    if ($mainEn !== '' && !str_starts_with((string) $fam['family_code'], 'CUSTOM_')) {
        return $mainEn;
    }
    return $cleanRaw !== '' ? $cleanRaw : ($mainEn !== '' ? $mainEn : $tripCode);
}

/**
 * Determine whether a trip SKU / title is a non-sea trip where marine Snk/1-Intro/2-Intro/Diver boxes must stay 0/hidden.
 */
function sc_erp_is_non_marine_trip(string $tripCode, string $tripName = ''): bool
{
    $codeLow = strtolower(trim($tripCode));
    $fam     = sc_erp_classify_trip_to_main_family($tripCode, $tripName);
    $famCode = strtoupper((string) ($fam['family_code'] ?? ''));

    if (in_array($famCode, [
        'MAIN_CANYON_DAHAB', 'MAIN_SAFARI', 'MAIN_CAIRO', 'MAIN_LUXOR',
        'MAIN_ST_CATHERINE', 'MAIN_HORSE_RIDING', 'MAIN_DOLPHIN',
        'MAIN_SUBMARINE', 'MAIN_GLASS_BOAT', 'MAIN_DINNER_CRUISE', 'MAIN_WATERSPORTS',
    ], true)) {
        return true;
    }

    if (in_array($codeLow, ['exc-ras-mohammed-bus', 'snork-ras-land'], true)) {
        return false;
    }

    $blob = strtoupper(trim($tripCode . ' ' . $tripName));
    if (preg_match('/\b(CANYON|DAHAB|SAFARI|QUAD|BUGGY|CAIRO|LUXOR|PETRA|CATHERINE|MOSES|HORSE|DOLPHIN|SUBMARINE|SEASCOPE|GLASS[\s_-]*BOAT|DINNER[\s_-]*CRUISE|PARASAIL|PARASIL|BANANA|TUBE)\b|SUB\s*MARIN|BLUE[\s_-]*HOLE/', $blob)) {
        return true;
    }
    return (bool) preg_match('/^(exc-safari-|ops-safari-|exc-horse-|saf-|exc-cairo-|cai-|exc-luxor-|ext-luxor-|lux-|petra-|exc-mount-moses-|sinai-st-catherine|exc-dolphin-|dolphin-|exc-dahab-|sup-dahab)/i', $codeLow);
}

/**
 * Validate and format per-item Trip Attribute quantities (`trip_attributes`), computing extra sell EUR/EGP,
 * extra supplier COGS EGP, and an English summary badge (e.g. `2x With Mask & Snorkel Included + 1x With Full Snorkeling Equipment`).
 *
 * Never auto-fills non-selected items; preserves exact user-entered quantities and enforces active PAX caps.
 *
 * @param array<string,mixed> $rawAttrs
 * @param array<string,float> $fx
 * @return array{ok:bool,errors:list<string>,items:list<array<string,mixed>>,extra_sell_eur:float,extra_sell_egp:float,extra_cost_egp:float,summary_en:string,json:string}
 */
function sc_erp_validate_and_format_trip_attributes(
    string $tripCode,
    string $tripNameEn,
    array $rawAttrs,
    int $adults,
    int $children,
    array $fx
): array {
    $activePax = max(0, $adults) + max(0, $children);
    $eurRate   = (float) ($fx['EUR'] ?? 57.0);
    $fam       = sc_erp_classify_trip_to_main_family($tripCode, $tripNameEn);

    $catalogByCode = [
        'CAN_QUAD_ADDON' => [
            'code'          => 'CAN_QUAD_ADDON',
            'label_en'      => 'Dahab Wadi Quad Bike Add-On',
            'unit_sell_eur' => 12.0,
            'unit_cost_egp' => 350.0,
            'supplier_code' => 'AP_A_SAAD',
            'max_mode'      => 'ACTIVE_PAX',
            'rider_min'     => 1,
        ],
    ];
    foreach (($fam['attributes'] ?? []) as $a) {
        $catalogByCode[strtoupper(trim((string) $a['code']))] = $a;
    }
    foreach (sc_erp_get_unified_main_trips_schema() as $f) {
        foreach (($f['attributes'] ?? []) as $a) {
            $ac = strtoupper(trim((string) $a['code']));
            if (!isset($catalogByCode[$ac])) {
                $catalogByCode[$ac] = $a;
            }
        }
    }

    $isCanyonMainFam = strtoupper(trim((string) ($fam['family_code'] ?? ''))) === 'MAIN_CANYON_DAHAB';
    $normalizedQty = [];
    foreach ($rawAttrs as $k => $v) {
        if (is_array($v)) {
            $code = strtoupper(trim((string) ($v['code'] ?? $v['item_code'] ?? '')));
            $qty  = (int) ($v['qty'] ?? 0);
        } else {
            $code = strtoupper(trim((string) $k));
            $qty  = (int) $v;
        }
        if ($code === '' || $qty <= 0) {
            continue;
        }
        if ($isCanyonMainFam) {
            if ($code === 'CAN_QUAD_ADDON') {
                $code = 'CAN_SINGLE_QUAD';
            }
            if (!in_array($code, ['CAN_SINGLE_QUAD', 'CAN_DOUBLE_QUAD'], true)) {
                continue;
            }
        }
        $normalizedQty[$code] = ($normalizedQty[$code] ?? 0) + $qty;
    }

    $errors           = [];
    $itemsOut         = [];
    $extraSellEur     = 0.0;
    $extraCostEgp     = 0.0;
    $labels           = [];
    $equipSum         = 0;
    $minVehicleRiders = 0;

    foreach ($normalizedQty as $code => $qty) {
        $meta = $catalogByCode[$code] ?? [
            'code'          => $code,
            'label_en'      => ucwords(strtolower(str_replace('_', ' ', $code))),
            'unit_sell_eur' => 0.0,
            'unit_cost_egp' => 0.0,
            'supplier_code' => 'SEA_COLLEGE',
            'max_mode'      => 'ANY',
        ];
        $riderMin = (int) ($meta['rider_min'] ?? 0);
        $maxMode  = strtoupper((string) ($meta['max_mode'] ?? 'ANY'));
        if ($riderMin > 0) {
            $minVehicleRiders += ($qty * $riderMin);
        } elseif ($maxMode === 'ACTIVE_PAX' && $activePax > 0 && $qty > $activePax) {
            $errors[] = sprintf(
                'Attribute "%s" count (%d) cannot exceed active PAX (%d Adults + Children).',
                (string) $meta['label_en'],
                $qty,
                $activePax
            );
        }
        if (preg_match('/_(TRIP_ONLY|BUS_ONLY|WITH_MASK|FULL_EQUIP|OWN_EQUIP)$/', $code)) {
            $equipSum += $qty;
        }

        $uEur    = round((float) ($meta['unit_sell_eur'] ?? 0.0), 2);
        $uCost   = round((float) ($meta['unit_cost_egp'] ?? 0.0), 2);
        $lineEur = round($uEur * $qty, 2);
        $lineEgp = round($lineEur * $eurRate, 2);
        $cLine   = round($uCost * $qty, 2);

        $extraSellEur += $lineEur;
        $extraCostEgp += $cLine;
        $labels[]      = $qty . 'x ' . (string) $meta['label_en'];
        $itemsOut[]    = [
            'code'           => $code,
            'label_en'       => (string) $meta['label_en'],
            'qty'            => $qty,
            'unit_sell_eur'  => $uEur,
            'line_sell_eur'  => $lineEur,
            'line_sell_egp'  => $lineEgp,
            'unit_cost_egp'  => $uCost,
            'line_cost_egp'  => $cLine,
            'supplier_code'  => (string) ($meta['supplier_code'] ?? 'SEA_COLLEGE'),
        ];
    }

    if ($activePax > 0 && $minVehicleRiders > $activePax) {
        $errors[] = sprintf(
            'Selected Quads/Buggies require at least %d riders, exceeding active PAX (%d Adults + Children).',
            $minVehicleRiders,
            $activePax
        );
    }
    if ($activePax > 0 && $equipSum > $activePax) {
        $errors[] = sprintf(
            'Combined equipment tier counts (%d) exceed active PAX (%d Adults + Children).',
            $equipSum,
            $activePax
        );
    }

    $extraSellEur = round($extraSellEur, 2);
    $extraSellEgp = round($extraSellEur * $eurRate, 2);
    $extraCostEgp = round($extraCostEgp, 2);

    return [
        'ok'             => count($errors) === 0,
        'errors'         => $errors,
        'items'          => $itemsOut,
        'extra_sell_eur' => $extraSellEur,
        'extra_sell_egp' => $extraSellEgp,
        'extra_cost_egp' => $extraCostEgp,
        'summary_en'     => implode(' + ', $labels),
        'json'           => $itemsOut ? (json_encode($itemsOut, JSON_UNESCAPED_UNICODE) ?: '') : '',
    ];
}

/**
 * Propose a new External Supplier X linked to a specific trip (`PENDING_ACCOUNTING`).
 *
 * - Operation, Reservation, or Admin staff can propose a new supplier during dispatch.
 * - Enters `suppliers_directory` with `verification_status = 'PENDING_ACCOUNTING'` (unless `auto_verify = true`
 *   AND the caller is authorized via `sc_erp_can_verify_suppliers()`).
 * - Links the proposed supplier to the trip (and sibling variant SKUs in its unified main family).
 * - Notifies `OWNER_ADMIN`, `GENERAL_MANAGER`, `CHIEF_ACCOUNTANT`, and `ACCOUNTING_MANAGER`.
 *
 * @param array<string,mixed> $in
 * @param array<string,mixed> $actorUser
 * @param list<string>        $actorPerms
 * @return array<string,mixed>
 */
function sc_erp_propose_new_trip_supplier(PDO $pdo, array $in, array $actorUser, array $actorPerms = []): array
{
    sc_erp_ensure_v320_schema($pdo);

    $nameEn = trim((string) ($in['name_en'] ?? $in['name'] ?? ''));
    if ($nameEn === '' || strlen($nameEn) < 2) {
        throw new InvalidArgumentException('Supplier English name is required (at least 2 characters).');
    }
    $nameAr   = trim((string) ($in['name_ar'] ?? '')) ?: $nameEn;
    $tripCode = trim((string) ($in['trip_code'] ?? ''));
    $catCode  = strtoupper(trim((string) ($in['category_code'] ?? 'EXCURSIONS'))) ?: 'EXCURSIONS';
    $phone    = trim((string) ($in['phone'] ?? ''));
    $contact  = trim((string) ($in['contact_person'] ?? ''));
    $notes    = trim((string) ($in['notes'] ?? ''));
    $actor    = (string) ($actorUser['username'] ?? 'SYSTEM');
    $role     = (string) ($actorUser['role_code'] ?? 'STAFF');
    $now      = gmdate('Y-m-d\TH:i:s\Z');

    $autoVerify = !empty($in['auto_verify']) && sc_erp_can_verify_suppliers($actorUser, $actorPerms);
    $verifStat  = $autoVerify ? 'VERIFIED' : 'PENDING_ACCOUNTING';

    $rawSlug = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '_', $nameEn));
    $rawSlug = trim((string) preg_replace('/_+/', '_', $rawSlug), '_');
    if ($rawSlug === '') {
        $rawSlug = substr(strtoupper(bin2hex(random_bytes(3))), 0, 6);
    }
    $supCode = str_starts_with($rawSlug, 'AP_') ? substr($rawSlug, 0, 26) : ('AP_' . substr($rawSlug, 0, 23));

    $exSt = $pdo->prepare('SELECT * FROM suppliers_directory WHERE supplier_code = ? OR UPPER(TRIM(name_en)) = UPPER(?) LIMIT 1');
    $exSt->execute([$supCode, $nameEn]);
    $existing = $exSt->fetch();

    $sheetTab = substr(strtoupper((string) preg_replace('/[^A-Za-z0-9 .\-]/', '', $nameEn)), 0, 18) ?: $supCode;

    if ($existing) {
        $supCode   = (string) $existing['supplier_code'];
        $sheetTab  = (string) ($existing['sheet_tab_name'] ?: $sheetTab);
        $verifStat = strtoupper((string) ($existing['verification_status'] ?? 'VERIFIED'));
        if ($verifStat === 'REJECTED') {
            $verifStat = $autoVerify ? 'VERIFIED' : 'PENDING_ACCOUNTING';
            $pdo->prepare(
                'UPDATE suppliers_directory
                 SET is_active = 1, verification_status = ?, proposed_by = ?, proposed_for_trip = ?, updated_by = ?, updated_at = ?
                 WHERE supplier_code = ?'
            )->execute([$verifStat, $actor, $tripCode, $actor, $now, $supCode]);
        }
    } else {
        $pdo->prepare(
            'INSERT INTO suppliers_directory
             (supplier_code, name_en, name_ar, category_code, contact_person, phone, whatsapp,
              settlement_currency, payment_terms, sheet_tab_name, opening_balance_egp, current_balance_egp,
              notes, is_active, updated_by, updated_at, verification_status, proposed_by, proposed_for_trip, approved_by, approved_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, "EGP", "Pending Accounting Verification before Official Invoice", ?, 0, 0, ?, 1, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $supCode,
            $nameEn,
            $nameAr,
            $catCode,
            $contact,
            $phone,
            $phone,
            $sheetTab,
            $notes !== '' ? $notes : ('Proposed for trip ' . ($tripCode ?: 'Excursion') . ' by ' . $actor),
            $actor,
            $now,
            $verifStat,
            $actor,
            $tripCode,
            $autoVerify ? $actor : '',
            $autoVerify ? $now : '',
        ]);
    }

    // Register executor alias matching exact `executors_directory` columns
    $isSeaBoat = str_contains(strtoupper($catCode . ' ' . $tripCode), 'BOAT') || str_contains(strtoupper($catCode . ' ' . $tripCode), 'YACHT');
    $execCode  = strtoupper((string) preg_replace('/[^A-Za-z0-9_]/', '_', $sheetTab));
    try {
        $pdo->prepare(
            'INSERT INTO executors_directory
             (executor_code, display_name, name_ar, executor_type, linked_supplier_code, linked_vessel_code,
              aliases_csv, default_launch_cost_egp, notes, is_active, created_by, updated_at)
             VALUES (?, ?, ?, ?, ?, "", ?, 0, ?, 1, ?, ?)
             ON CONFLICT(executor_code) DO UPDATE SET
               display_name = excluded.display_name,
               linked_supplier_code = excluded.linked_supplier_code,
               is_active = 1,
               updated_at = excluded.updated_at'
        )->execute([
            $execCode,
            $sheetTab,
            $nameAr,
            $isSeaBoat ? 'EXTERNAL_BOAT' : 'EXTERNAL_LAND_SUPPLIER',
            $supCode,
            $sheetTab . ',' . $nameEn,
            $verifStat === 'VERIFIED' ? 'Verified External Supplier' : 'Pending Accounting Manager Approval',
            $actor,
            $now,
        ]);
    } catch (Throwable $e) {
        // Non-fatal
    }

    $linkedTrips = [];
    if ($tripCode !== '') {
        $linkedTrips[] = $tripCode;
        $fam = sc_erp_classify_trip_to_main_family($tripCode, '');
        foreach (sc_erp_get_unified_main_trips_schema() as $f) {
            if ($f['family_code'] === $fam['family_code']) {
                foreach (($f['variant_skus'] ?? []) as $vs) {
                    $linkedTrips[] = (string) $vs;
                }
            }
        }
        $linkedTrips = array_values(array_unique(array_filter($linkedTrips)));
        $lnkSt = $pdo->prepare(
            'INSERT INTO trip_supplier_links (trip_code, supplier_code, is_primary, created_by, updated_at)
             VALUES (?, ?, 0, ?, ?)
             ON CONFLICT(trip_code, supplier_code) DO UPDATE SET updated_at = excluded.updated_at'
        );
        foreach ($linkedTrips as $tc) {
            $lnkSt->execute([$tc, $supCode, $actor, $now]);
        }
    }

    if ($verifStat === 'PENDING_ACCOUNTING') {
        $titleEn = "⏳ New Supplier Pending Accounting Approval: {$nameEn} ({$supCode})";
        $titleAr = "⏳ مورد جديد بانتظار اعتماد مدير الحسابات: {$nameEn} ({$supCode})";
        $bodyEn  = "Proposed by @{$actor} ({$role}) for trip [{$tripCode}]. Official supplier invoices are blocked until Accounting Manager approves & verifies tariffs.";
        $bodyAr  = "تمت إضافته بواسطة @{$actor} ({$role}) لرحلة [{$tripCode}]. إصدار الفواتير الرسمية موقوف لحين اعتماد وتوثيق مدير الحسابات.";

        foreach (['ROLE:ACCOUNTING_MANAGER', 'ROLE:CHIEF_ACCOUNTANT', 'ROLE:OWNER_ADMIN', 'ROLE:GENERAL_MANAGER'] as $recip) {
            sc_erp_push_notification($pdo, $recip, 'SUPPLIER_PENDING_APPROVAL', $supCode, $titleEn, $titleAr, $bodyEn, $bodyAr);
        }
    }

    sc_erp_audit($pdo, $actor, $role, 'PROPOSE_TRIP_SUPPLIER', 'suppliers_directory', $supCode, [
        'name_en'             => $nameEn,
        'trip_code'           => $tripCode,
        'linked_trips'        => $linkedTrips,
        'verification_status' => $verifStat,
    ]);

    return [
        'supplier_code'       => $supCode,
        'name_en'             => $nameEn,
        'name_ar'             => $nameAr,
        'sheet_tab_name'      => $sheetTab,
        'category_code'       => $catCode,
        'verification_status' => $verifStat,
        'is_verified'         => ($verifStat === 'VERIFIED'),
        'linked_trips'        => $linkedTrips,
    ];
}

/**
 * Approve (`VERIFIED`) or Reject (`REJECTED`) a pending supplier by Accounting Manager / Chief Accountant / GM / Owner.
 *
 * @param array<string,mixed> $in
 * @param array<string,mixed> $actorUser
 * @param list<string>        $actorPerms
 * @return array<string,mixed>
 */
function sc_erp_approve_pending_supplier(PDO $pdo, array $in, array $actorUser, array $actorPerms = []): array
{
    sc_erp_ensure_v320_schema($pdo);

    if (!sc_erp_can_verify_suppliers($actorUser, $actorPerms)) {
        throw new RuntimeException('FORBIDDEN: Only Accounting Manager, Chief Accountant, General Manager, or Owner can verify pending suppliers.');
    }

    $supCode  = strtoupper(trim((string) ($in['supplier_code'] ?? '')));
    $decision = strtoupper(trim((string) ($in['decision'] ?? 'APPROVE')));
    $notes    = trim((string) ($in['notes'] ?? ''));
    if ($supCode === '') {
        throw new InvalidArgumentException('supplier_code is required.');
    }

    $st = $pdo->prepare('SELECT * FROM suppliers_directory WHERE supplier_code = ? LIMIT 1');
    $st->execute([$supCode]);
    $sup = $st->fetch();
    if (!$sup) {
        throw new InvalidArgumentException("Supplier {$supCode} not found.");
    }

    $actor     = (string) ($actorUser['username'] ?? 'SYSTEM');
    $role      = (string) ($actorUser['role_code'] ?? 'ACCOUNTING_MANAGER');
    $now       = gmdate('Y-m-d\TH:i:s\Z');
    $isApprove = !in_array($decision, ['REJECT', 'REJECTED', 'DECLINE'], true);
    $newStatus = $isApprove ? 'VERIFIED' : 'REJECTED';
    $isActive  = $isApprove ? 1 : 0;

    $payTerms = (string) ($sup['payment_terms'] ?? '');
    if ($isApprove && str_contains(strtoupper($payTerms), 'PENDING')) {
        $payTerms = 'Monthly Invoice Less Collected Rest (Verified)';
    }

    $mergedNotes = trim((string) ($sup['notes'] ?? ''));
    if ($notes !== '') {
        $mergedNotes = ($mergedNotes !== '' ? ($mergedNotes . ' | ') : '') . "[{$newStatus} by {$actor}]: {$notes}";
    }

    $pdo->prepare(
        'UPDATE suppliers_directory
         SET verification_status = ?,
             is_active = ?,
             payment_terms = ?,
             notes = ?,
             approved_by = ?,
             approved_at = ?,
             updated_by = ?,
             updated_at = ?
         WHERE supplier_code = ?'
    )->execute([$newStatus, $isActive, $payTerms, $mergedNotes, $actor, $now, $actor, $now, $supCode]);

    if ($isApprove) {
        $pdo->prepare('UPDATE reservations_fact SET supplier_is_pending = 0 WHERE ap_supplier_code = ?')
            ->execute([$supCode]);

        $defaultCostEgp = round(max(0.0, (float) ($in['adult_cost_egp'] ?? 0.0)), 2);
        $propTrip       = trim((string) ($in['trip_code'] ?? $sup['proposed_for_trip'] ?? ''));
        if ($defaultCostEgp > 0 || $propTrip !== '') {
            $itemCode = 'SUP-' . preg_replace('/^AP_/', '', $supCode) . '-STD';
            $pdo->prepare(
                'INSERT OR IGNORE INTO trip_supplier_cost_items
                 (item_code, linked_trip_code, category_group, supplier_code, name_en, name_ar,
                  pricing_basis, capacity_pax, cost_currency, adult_cost_orig, adult_cost_egp,
                  child_cost_orig, child_cost_egp, unit_cost_orig, unit_cost_egp,
                  is_safari_component, is_active, sheet_formula_note, updated_by, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, "PER_PAX", 1, "EGP", ?, ?, ?, ?, ?, ?, 0, 1, ?, ?, ?)'
            )->execute([
                $itemCode,
                $propTrip,
                (string) ($sup['category_code'] ?: 'EXCURSIONS'),
                $supCode,
                (string) $sup['name_en'] . ' — Verified Tariff',
                (string) ($sup['name_ar'] ?: $sup['name_en']),
                $defaultCostEgp,
                $defaultCostEgp,
                round($defaultCostEgp * 0.5, 2),
                round($defaultCostEgp * 0.5, 2),
                $defaultCostEgp,
                $defaultCostEgp,
                'Approved by ' . $actor,
                $actor,
                $now,
            ]);
        }
    } else {
        $pdo->prepare('UPDATE executors_directory SET is_active = 0 WHERE linked_supplier_code = ?')->execute([$supCode]);
    }

    $proposedBy = trim((string) ($sup['proposed_by'] ?? ''));
    $titleEn = $isApprove
        ? "✅ Supplier Verified & Invoice-Ready: {$sup['name_en']} ({$supCode})"
        : "🚫 Pending Supplier Rejected: {$sup['name_en']} ({$supCode})";
    $titleAr = $isApprove
        ? "✅ تم اعتماد المورد وتفعيل الفواتير: {$sup['name_en']} ({$supCode})"
        : "🚫 تم رفض اعتماد المورد المقترح: {$sup['name_en']} ({$supCode})";
    $bodyEn  = "Reviewed by @{$actor} ({$role}) -> {$newStatus}." . ($notes !== '' ? " Notes: {$notes}" : '');
    $bodyAr  = "تمت المراجعة بواسطة @{$actor} ({$role}) -> {$newStatus}." . ($notes !== '' ? " ملاحظات: {$notes}" : '');

    foreach (['ROLE:OWNER_ADMIN', 'ROLE:GENERAL_MANAGER', 'ROLE:CHIEF_ACCOUNTANT', 'ROLE:ACCOUNTING_MANAGER', 'ROLE:OPERATIONS_MANAGER'] as $recip) {
        sc_erp_push_notification($pdo, $recip, 'SUPPLIER_VERIFICATION_DECISION', $supCode, $titleEn, $titleAr, $bodyEn, $bodyAr);
    }
    if ($proposedBy !== '' && strtoupper($proposedBy) !== 'SYSTEM' && strtolower($proposedBy) !== strtolower($actor)) {
        sc_erp_push_notification($pdo, $proposedBy, 'SUPPLIER_VERIFICATION_DECISION', $supCode, $titleEn, $titleAr, $bodyEn, $bodyAr);
    }

    sc_erp_audit($pdo, $actor, $role, 'VERIFY_SUPPLIER_' . $newStatus, 'suppliers_directory', $supCode, [
        'decision' => $newStatus,
        'notes'    => $notes,
    ]);

    return [
        'supplier_code'       => $supCode,
        'name_en'             => (string) $sup['name_en'],
        'verification_status' => $newStatus,
        'is_verified'         => $isApprove,
        'approved_by'         => $actor,
        'approved_at'         => $now,
    ];
}

/**
 * Fetch latest saved reservation row for Full Reservation Editor (`get_reservation_detail` — v3.20.3).
 *
 * @param array<string,mixed> $q
 * @param array<string,mixed> $actorUser
 * @param list<string>        $actorPerms
 * @return array<string,mixed>
 */
function sc_erp_get_reservation_detail_for_edit(PDO $pdo, array $q, array $actorUser, array $actorPerms = []): array
{
    sc_erp_ensure_v320_schema($pdo);

    $resId = (int) ($q['id'] ?? $q['reservation_id'] ?? 0);
    $voNo  = trim((string) ($q['voucher_no'] ?? ''));
    if ($resId <= 0 && $voNo === '') {
        throw new InvalidArgumentException('Reservation id or voucher_no is required.');
    }

    if ($resId > 0) {
        $st = $pdo->prepare('SELECT * FROM reservations_fact WHERE id = ? LIMIT 1');
        $st->execute([$resId]);
    } else {
        $st = $pdo->prepare('SELECT * FROM reservations_fact WHERE voucher_no = ? ORDER BY id DESC LIMIT 1');
        $st->execute([$voNo]);
    }
    $rawRow = $st->fetch();
    if (!$rawRow) {
        throw new InvalidArgumentException('Reservation not found.');
    }

    $canSeeCost   = sc_erp_can_view_trip_costs($actorUser, $actorPerms);
    $deskOnly     = sc_erp_is_reservation_or_operation_desk_only($actorUser, $actorPerms);
    $canSeeOnline = sc_erp_can_view_online_seller_revenues($actorUser, $actorPerms);
    $rowVoUp      = strtoupper((string) ($rawRow['voucher_no'] ?? ''));

    if (!$canSeeOnline && (
        strtolower((string) ($rawRow['seller_username'] ?? '')) === 'website.online'
        || in_array(strtoupper((string) ($rawRow['seller_type'] ?? '')), ['ONLINE_SELLER', 'ONLINE_DIRECT'], true)
        || str_starts_with($rowVoUp, 'WEB-')
    )) {
        throw new RuntimeException('FORBIDDEN: Online bookings cannot be viewed or edited by this account.');
    }

    if (function_exists('sc_erp_reservations_role_scope_sql')) {
        [$rbacSql, $rbacArgs] = sc_erp_reservations_role_scope_sql($actorUser, $actorPerms);
        $scSt = $pdo->prepare("SELECT * FROM reservations_fact WHERE id = ? AND ({$rbacSql}) LIMIT 1");
        $scSt->execute(array_merge([(int) $rawRow['id']], $rbacArgs));
        $scopedRow = $scSt->fetch();
        if (!$scopedRow) {
            throw new RuntimeException('FORBIDDEN: You do not have permission to access this reservation.');
        }
        $rawRow = $scopedRow;
    }

    $formatted = sc_erp_format_sheet_row($rawRow, gmdate('Y-m-d'));
    $formatted = sc_erp_scrub_financials_for_role($formatted, $canSeeCost, $deskOnly);

    return [
        'ok'          => true,
        'reservation' => $formatted,
    ];
}

/**
 * Full Reservation Editor (`update_reservation_full`) — v3.20.
 *
 * Allows adjusting EVERY reservation detail (voucher #, trip date, hotel with autocorrect, room, pickup time,
 * guest name/phone, nationality, unified trip & sub-attributes, PAX breakdown, marine activity breakdown,
 * safari breakdown, supplier, boat/executor, booking channel / internal seller / B2B client, rest amounts &
 * rest collector, booking state, notes).
 *
 * @param array<string,mixed> $in
 * @param array<string,mixed> $actorUser
 * @param list<string>        $actorPerms
 * @return array<string,mixed>
 */
function sc_erp_update_reservation_full(PDO $pdo, array $in, array $actorUser, array $actorPerms = []): array
{
    sc_erp_ensure_v320_schema($pdo);

    $resId    = (int) ($in['reservation_id'] ?? $in['id'] ?? 0);
    $lookupVo = trim((string) ($in['original_voucher_no'] ?? $in['lookup_voucher_no'] ?? ''));
    if ($resId > 0) {
        $st = $pdo->prepare('SELECT * FROM reservations_fact WHERE id = ? LIMIT 1');
        $st->execute([$resId]);
    } elseif ($lookupVo !== '') {
        $st = $pdo->prepare('SELECT * FROM reservations_fact WHERE UPPER(TRIM(voucher_no)) = UPPER(TRIM(?)) ORDER BY id DESC LIMIT 1');
        $st->execute([$lookupVo]);
    } else {
        $voFallback = trim((string) ($in['voucher_no'] ?? ''));
        if ($voFallback === '') {
            throw new InvalidArgumentException('reservation_id or voucher_no is required.');
        }
        $st = $pdo->prepare('SELECT * FROM reservations_fact WHERE UPPER(TRIM(voucher_no)) = UPPER(TRIM(?)) ORDER BY id DESC LIMIT 1');
        $st->execute([$voFallback]);
    }

    $row = $st->fetch();
    if (!$row) {
        throw new InvalidArgumentException('Reservation not found.');
    }
    $resId        = (int) $row['id'];
    $oldVo        = (string) $row['voucher_no'];
    $actor        = (string) ($actorUser['username'] ?? 'SYSTEM');
    $actorRole    = strtoupper((string) ($actorUser['role_code'] ?? 'STAFF'));
    $canSeeCost   = sc_erp_can_view_trip_costs($actorUser, $actorPerms);
    $deskOnly     = sc_erp_is_reservation_or_operation_desk_only($actorUser, $actorPerms);
    $canSeeOnline = sc_erp_can_view_online_seller_revenues($actorUser, $actorPerms);

    if (in_array($actorRole, ['CUSTOMER_CARE', 'JETTY_SUPERVISOR', 'JETTY_DISPATCH', 'MARKETING_DIRECTOR', 'DIVE_INSTRUCTOR', 'BOAT_CAPTAIN_CREW', 'FLEET_PARTNER', 'GUEST_CUSTOMER'], true)) {
        throw new RuntimeException('FORBIDDEN: This role cannot edit reservations via update_reservation_full.');
    }
    $canEditFinance = in_array('safe.record_tx', $actorPerms, true)
        || in_array('gl.view_all_ledgers', $actorPerms, true)
        || in_array('bi.view_executive', $actorPerms, true);

    if (in_array($actorRole, ['SALES_REP', 'ONLINE_SELLER'], true)
        && strtolower(trim((string) ($row['seller_username'] ?? ''))) !== strtolower(trim($actor))
    ) {
        throw new RuntimeException('FORBIDDEN: You may only edit your own assigned reservations.');
    }

    if (!$canSeeOnline && (
        strtolower((string) ($row['seller_username'] ?? '')) === 'website.online'
        || strtoupper((string) ($row['seller_type'] ?? '')) === 'ONLINE_SELLER'
        || str_starts_with(strtoupper($oldVo), 'WEB-')
    )) {
        throw new RuntimeException('FORBIDDEN: Online bookings cannot be edited by this account.');
    }

    $oldBookState = strtoupper(trim((string) ($row['booking_state'] ?: 'EXECUTED')));
    if ($oldBookState === 'CANCELLED' && !$canEditFinance) {
        throw new RuntimeException('FORBIDDEN: Only Finance/Executive roles may modify or reactivate a CANCELLED reservation.');
    }

    $strictInt = static function ($raw, string $field, int $min, int $max): int {
        $ok = (is_int($raw) && $raw >= $min && $raw <= $max)
            || (is_float($raw) && is_finite($raw) && floor($raw) == $raw && $raw >= (float) $min && $raw <= (float) $max)
            || (is_string($raw) && preg_match('/\A[0-9]{1,3}\z/', $raw) === 1 && (int) $raw >= $min && (int) $raw <= $max);
        if (!$ok) {
            throw new InvalidArgumentException("Invalid integer value for {$field}: must be between {$min} and {$max}.");
        }
        return (int) $raw;
    };
    $strictMoney = static function ($raw, string $field, float $max = 100000000.0): float {
        if (is_bool($raw) || is_array($raw) || is_object($raw) || !is_numeric($raw)) {
            throw new InvalidArgumentException("Invalid numeric value for {$field}.");
        }
        $fv = (float) $raw;
        if (!is_finite($fv) || $fv < 0.0 || $fv > $max) {
            throw new InvalidArgumentException("Invalid amount for {$field}: must be a finite number between 0 and {$max}.");
        }
        return $fv;
    };

    $fx      = sc_erp_fx_rates($pdo);
    $eurRate = (float) ($fx['EUR'] ?? 57.0);
    $usdRate = (float) ($fx['USD'] ?? 50.0);
    $gbpRate = (float) ($fx['GBP'] ?? 65.0);

    // 1. Core Identity & Schedule fields
    $voInCand = trim((string) ($in['voucher_no'] ?? $in['offline_voucher_no'] ?? ''));
    $newVo    = $voInCand !== '' ? $voInCand : $oldVo;
    if ($newVo !== $oldVo && !in_array($actorRole, ['OWNER_ADMIN', 'CHIEF_ACCOUNTANT'], true)) {
        throw new RuntimeException('FORBIDDEN: Only Owner or Chief Accountant can rename a voucher number.');
    }

    if (array_key_exists('trip_date', $in) && $in['trip_date'] !== null && (is_array($in['trip_date']) || is_bool($in['trip_date']) || trim((string) $in['trip_date']) !== '')) {
        if (!is_string($in['trip_date'])) {
            throw new InvalidArgumentException('Invalid trip_date: expected YYYY-MM-DD string.');
        }
        $tdRaw = trim($in['trip_date']);
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $tdRaw, $tdm) || !checkdate((int) $tdm[2], (int) $tdm[3], (int) $tdm[1])) {
            throw new InvalidArgumentException("Invalid trip_date: {$tdRaw}. Expected valid YYYY-MM-DD calendar date.");
        }
        $tripDate = $tdRaw;
    } else {
        $tripDate = (string) $row['trip_date'];
    }
    [$pWeek, $pMonth, $pQuarter, $pYear] = sc_erp_period_parts($tripDate);

    // Hotel autocorrect (preserve exact existing hotel & pickup zone if hotel_name did not change)
    $hotelName  = (string) $row['hotel_name'];
    $pickupZone = (string) $row['pickup_zone'];
    $pickupTime = (string) $row['pickup_time'];
    if (array_key_exists('hotel_name', $in) && trim((string) $in['hotel_name']) !== trim((string) $row['hotel_name'])) {
        $rawHotel = trim((string) $in['hotel_name']);
        if ($rawHotel !== '') {
            $allowCust = !empty($in['allow_custom_hotel']) || !empty($in['keep_custom_hotel']);
            $hc = sc_erp_autocorrect_hotel_name($pdo, $rawHotel, $allowCust);
            $hotelName = (string) ($hc['hotel_name'] ?: $rawHotel);
            if (!empty($hc['zone_code'])) {
                $pickupZone = (string) $hc['zone_code'];
            }
            if (!array_key_exists('pickup_time', $in) && !empty($hc['pickup_window'])) {
                $pickupTime = (string) $hc['pickup_window'];
            }
        } else {
            $hotelName = '';
        }
    }
    if (array_key_exists('pickup_time', $in)) {
        $pickupTime = trim((string) $in['pickup_time']);
    }
    $roomNo = array_key_exists('room_no', $in) ? trim((string) $in['room_no']) : (string) $row['room_no'];

    // Guest & Nationality (preserve exact blank or legacy nationality if unchanged)
    $guestName  = array_key_exists('guest_name', $in) ? trim((string) $in['guest_name']) : (string) $row['divers_names'];
    $guestPhone = array_key_exists('guest_phone', $in) ? trim((string) $in['guest_phone']) : (string) ($row['guest_phone'] ?? '');
    if (
        !$canEditFinance
        && trim((string) ($row['guest_account_username'] ?? '')) === ''
        && function_exists('sc_erp_split_guest_name_phone')
        && function_exists('sc_erp_normalize_guest_phone')
    ) {
        $newParsedG     = sc_erp_split_guest_name_phone($guestName, $guestPhone);
        $newNameParsedG = sc_erp_split_guest_name_phone($guestName, '');
        $oldParsedG     = sc_erp_split_guest_name_phone((string) ($row['divers_names'] ?? ''), (string) ($row['guest_phone'] ?? ''));
        $oldNameParsedG = sc_erp_split_guest_name_phone((string) ($row['divers_names'] ?? ''), '');
        $oldPhSetG      = array_filter(array_unique([
            sc_erp_normalize_guest_phone((string) ($oldParsedG['phone'] ?? '')),
            sc_erp_normalize_guest_phone((string) ($oldNameParsedG['phone'] ?? '')),
            sc_erp_normalize_guest_phone((string) ($row['guest_phone'] ?? '')),
        ]));
        $newPhSetG      = array_filter(array_unique([
            sc_erp_normalize_guest_phone((string) ($newParsedG['phone'] ?? '')),
            sc_erp_normalize_guest_phone((string) ($newNameParsedG['phone'] ?? '')),
            sc_erp_normalize_guest_phone($guestPhone),
        ]));
        $candPhNormsG   = array_diff($newPhSetG, $oldPhSetG);
        if (!empty($candPhNormsG)) {
            $gcaChkSt = $pdo->prepare("SELECT referred_by_seller FROM guest_customer_accounts WHERE guest_phone_norm = ? AND TRIM(COALESCE(referred_by_seller, '')) != ''");
            foreach ($candPhNormsG as $chkPhNormG) {
                $gcaChkSt->execute([$chkPhNormG]);
                foreach ($gcaChkSt->fetchAll() as $gcaChkRow) {
                    $gcaOwner = trim((string) ($gcaChkRow['referred_by_seller'] ?? ''));
                    if ($gcaOwner !== '' && strtolower($gcaOwner) !== strtolower(trim((string) ($row['seller_username'] ?? '')))) {
                        throw new RuntimeException("FORBIDDEN: Guest phone belongs to another seller's verified guest account.");
                    }
                }
            }
        }
    }
    $natCode    = (string) $row['nationality'];
    if (array_key_exists('nationality', $in)) {
        $rawNatIn = trim((string) $in['nationality']);
        if ($rawNatIn === trim((string) $row['nationality'])) {
            $natCode = (string) $row['nationality'];
        } elseif ($rawNatIn === '') {
            $natCode = '';
        } else {
            $natMeta = sc_erp_canonicalize_nationality($rawNatIn);
            $natCode = (string) ($natMeta['code'] ?? strtoupper($rawNatIn));
        }
    }

    // 2. PAX counts
    $adults   = (array_key_exists('adults', $in) && $in['adults'] !== null && $in['adults'] !== '')
        ? $strictInt($in['adults'], 'adults', 0, 80)
        : (int) $row['adults'];
    $children = (array_key_exists('children', $in) && $in['children'] !== null && $in['children'] !== '')
        ? $strictInt($in['children'], 'children', 0, 50)
        : (int) $row['children'];
    $infants  = (array_key_exists('infants', $in) && $in['infants'] !== null && $in['infants'] !== '')
        ? $strictInt($in['infants'], 'infants', 0, 30)
        : (int) $row['infants'];
    $bookState = array_key_exists('booking_state', $in) && $in['booking_state'] !== null && trim((string) $in['booking_state']) !== ''
        ? strtoupper(trim((string) $in['booking_state']))
        : $oldBookState;
    if ($bookState !== $oldBookState) {
        if (!$canEditFinance) {
            throw new RuntimeException('FORBIDDEN: Finance/Executive authority required to change booking status.');
        }
        if (!in_array($bookState, ['EXECUTED', 'CANCELLED'], true)) {
            throw new InvalidArgumentException("Invalid booking_state: {$bookState}. Allowed: EXECUTED, CANCELLED.");
        }
    }
    if ($adults + $children <= 0 && $bookState !== 'CANCELLED') {
        throw new InvalidArgumentException('At least 1 Adult or Child PAX is required unless booking is CANCELLED.');
    }
    $totalPax = $adults + $children + $infants;

    // 3. Trip & English Trip Title + Attributes + Safari Breakdown
    $keepCurrentTrip = !empty($in['keep_current_trip'])
        || (array_key_exists('product_code', $in) && trim((string) $in['product_code']) === '__KEEP_CURRENT_TRIP__');

    if ($keepCurrentTrip) {
        $prodCode    = (string) ($row['unified_trip_code'] ?? '');
        $uniTrip     = $prodCode !== '' ? sc_erp_lookup_unified_trip($pdo, $prodCode) : sc_erp_lookup_unified_trip($pdo, (string) $row['trip_name']);
        $tripChanged = false;
        $tripName    = array_key_exists('trip_name', $in) && trim((string) $in['trip_name']) !== '' && trim((string) $in['trip_name']) !== trim((string) $row['trip_name'])
            ? sc_erp_normalize_english_trip_title($prodCode, trim((string) $in['trip_name']))
            : (string) $row['trip_name'];
        $prodCat     = (string) $row['product_category'];
    } else {
        $prodCode = array_key_exists('product_code', $in) && trim((string) $in['product_code']) !== ''
            ? trim((string) $in['product_code'])
            : (string) ($row['unified_trip_code'] ?: '');
        $uniTrip = $prodCode !== '' ? sc_erp_lookup_unified_trip($pdo, $prodCode) : sc_erp_lookup_unified_trip($pdo, (string) $row['trip_name']);

        $tripChanged = array_key_exists('product_code', $in)
            && trim((string) $in['product_code']) !== ''
            && strtolower(trim((string) $in['product_code'])) !== strtolower((string) ($row['unified_trip_code'] ?? ''));

        if (array_key_exists('trip_name', $in) && trim((string) $in['trip_name']) !== '') {
            $tripName = sc_erp_normalize_english_trip_title($prodCode, trim((string) $in['trip_name']));
        } elseif ($tripChanged && $uniTrip) {
            $tripName = (string) $uniTrip['unified_name_en'];
        } else {
            $tripName = (string) $row['trip_name'];
        }
        $prodCat = ($tripChanged && $uniTrip) ? (string) ($uniTrip['category_code'] ?: $row['product_category']) : (string) $row['product_category'];
    }

    // Marine activity counts (validate strictly first; auto-cleared only when an active trip SKU/switch is non-marine)
    $parsedMarine = [];
    foreach (['snork_pax', 'intro1_pax', 'intro2_pax', 'dives_pax'] as $mk) {
        $parsedMarine[$mk] = (array_key_exists($mk, $in) && $in[$mk] !== null && $in[$mk] !== '')
            ? $strictInt($in[$mk], $mk, 0, 99)
            : (int) $row[$mk];
    }
    $hasExplicitMarine = array_key_exists('snork_pax', $in) || array_key_exists('intro1_pax', $in)
        || array_key_exists('intro2_pax', $in) || array_key_exists('dives_pax', $in);
    if (!$keepCurrentTrip && sc_erp_is_non_marine_trip($prodCode, $tripName)) {
        $snorkPax          = 0;
        $intro1Pax         = 0;
        $intro2Pax         = 0;
        $divesPax          = 0;
        $hasExplicitMarine = false;
    } elseif ($hasExplicitMarine) {
        $snorkPax  = $parsedMarine['snork_pax'];
        $intro1Pax = $parsedMarine['intro1_pax'];
        $intro2Pax = $parsedMarine['intro2_pax'];
        $divesPax  = $parsedMarine['dives_pax'];
    } else {
        $snorkPax  = (int) $row['snork_pax'];
        $intro1Pax = (int) $row['intro1_pax'];
        $intro2Pax = (int) $row['intro2_pax'];
        $divesPax  = (int) $row['dives_pax'];
        $oldActive = (int) $row['adults'] + (int) $row['children'];
        $newActive = $adults + $children;
        if ($oldActive !== $newActive && $snorkPax === $oldActive && $intro1Pax === 0 && $intro2Pax === 0 && $divesPax === 0) {
            $snorkPax = $newActive;
        }
    }

    // Existing Safari breakdown comparison
    $existingSafariSpec = [];
    if (!empty($row['safari_breakdown_json'])) {
        $decSafOld = json_decode((string) $row['safari_breakdown_json'], true);
        if (is_array($decSafOld) && isset($decSafOld['lines']) && is_array($decSafOld['lines'])) {
            $revMap = [
                'SAF-QUAD-SINGLE' => 'single_quad', 'SAF-QUAD-DOUBLE' => 'double_quad',
                'SAF-BUGGY-2PAX' => 'buggy_2pax', 'SAF-BUGGY-4PAX' => 'buggy_4pax',
                'SAF-CAMEL-WITH-SAFARI' => 'camel_safari', 'SAF-CAMEL-1HR-TOUR' => 'camel_1hr',
                'SAF-HORSE-RIDE' => 'horse_ride',
                'SAF-STAR-GAZING' => 'star_gazing', 'SAF-BEDOUIN-DINNER' => 'bedouin_dinner',
                'SAF-VIP-BEDOUIN-DINNER' => 'vip_bedouin_dinner', 'SAF-PRIVATE-GUIDE' => 'private_guide',
            ];
            foreach ($decSafOld['lines'] as $ln) {
                $ic  = (string) ($ln['item_code'] ?? '');
                $fld = (string) ($ln['field'] ?? ($revMap[$ic] ?? ''));
                $qty = (int) ($ln['qty'] ?? 0);
                if ($fld !== '' && $qty > 0) {
                    $existingSafariSpec[$fld] = $qty;
                }
            }
        }
    }
    $safariSpec = [];
    if (array_key_exists('safari_spec', $in) && is_array($in['safari_spec'])) {
        $safariSpec = $in['safari_spec'];
    } elseif (!$tripChanged) {
        $safariSpec = $existingSafariSpec;
    }

    $safFilterNorm = static function (array $arr): array {
        $out = [];
        foreach ($arr as $k => $v) {
            if ((string) $k === 'addon_mode') {
                continue;
            }
            $iv = (int) $v;
            if ($iv > 0) {
                $out[(string) $k] = $iv;
            }
        }
        ksort($out);
        return $out;
    };
    $normOldSaf            = $safFilterNorm($existingSafariSpec);
    $normNewSaf            = $safFilterNorm($safariSpec);
    $safariActuallyChanged = ($normNewSaf !== $normOldSaf);

    // Excursion / Trip attributes comparison
    $existingAttrsMap = [];
    if (!empty($row['trip_attributes_json'])) {
        $decAttrOld = json_decode((string) $row['trip_attributes_json'], true);
        if (is_array($decAttrOld)) {
            foreach ($decAttrOld as $ak => $av) {
                if (is_array($av) && !empty($av['code']) && (int) ($av['qty'] ?? 0) > 0) {
                    $existingAttrsMap[strtoupper((string) $av['code'])] = (int) $av['qty'];
                } elseif (!is_array($av) && (int) $av > 0) {
                    $existingAttrsMap[strtoupper((string) $ak)] = (int) $av;
                }
            }
        }
    }
    ksort($existingAttrsMap);

    $rawTripAttrs = [];
    if (array_key_exists('trip_attributes', $in) && is_array($in['trip_attributes'])) {
        $rawTripAttrs = $in['trip_attributes'];
    } elseif (!$tripChanged) {
        $rawTripAttrs = $existingAttrsMap;
    }
    $newAttrsMap = [];
    foreach ($rawTripAttrs as $ak => $av) {
        if (is_array($av) && !empty($av['code']) && (int) ($av['qty'] ?? 0) > 0) {
            $newAttrsMap[strtoupper((string) $av['code'])] = (int) $av['qty'];
        } elseif (!is_array($av) && (int) $av > 0) {
            $newAttrsMap[strtoupper((string) $ak)] = (int) $av;
        }
    }
    ksort($newAttrsMap);

    $attrRes = sc_erp_validate_and_format_trip_attributes($prodCode, $tripName, $rawTripAttrs, $adults, $children, $fx);
    if (!$attrRes['ok']) {
        throw new InvalidArgumentException(implode(' ', $attrRes['errors']));
    }
    if (!$tripChanged && $newAttrsMap === $existingAttrsMap) {
        $attrsActuallyChanged = false;
        $attrJsonFinal        = (string) ($row['trip_attributes_json'] ?? '');
    } else {
        $attrsActuallyChanged = ($attrRes['json'] !== (string) ($row['trip_attributes_json'] ?? ''));
        $attrJsonFinal        = $attrRes['json'];
    }

    $isCanyonPre = (bool) preg_match('/\b(DAHAB|CANYON)\b|BLUE[\s_-]*HOLE|^sup-dahab$/i', $prodCode . ' ' . $tripName);
    $addonMode   = strtoupper(trim((string) ($safariSpec['addon_mode'] ?? ($in['addon_mode'] ?? ''))));
    if ($isCanyonPre && $normNewSaf) {
        $addonMode = 'ADD_TO_BASE_TRIP';
        $safariSpec['addon_mode'] = 'ADD_TO_BASE_TRIP';
    }

    $paxActuallyChanged    = ($adults !== (int) $row['adults']) || ($children !== (int) $row['children']) || ($infants !== (int) $row['infants']);
    $marineActuallyChanged = ($snorkPax !== (int) $row['snork_pax']) || ($intro1Pax !== (int) $row['intro1_pax'])
        || ($intro2Pax !== (int) $row['intro2_pax']) || ($divesPax !== (int) $row['dives_pax']);

    if (!$canEditFinance) {
        if ($tripChanged || $paxActuallyChanged || $safariActuallyChanged || $attrsActuallyChanged) {
            throw new RuntimeException('FORBIDDEN: Finance/Executive authority required to change PAX, trip, or pricing attributes.');
        }
        if (array_key_exists('trip_name', $in) && $in['trip_name'] !== null && trim((string) $in['trip_name']) !== '' && trim((string) $in['trip_name']) !== trim((string) $row['trip_name'])) {
            throw new RuntimeException('FORBIDDEN: Finance/Executive authority required to change trip name.');
        }
        if (in_array($actorRole, ['SALES_REP', 'ONLINE_SELLER'], true) && $marineActuallyChanged) {
            throw new RuntimeException('FORBIDDEN: Sellers cannot alter marine activity counts.');
        }
    }

    if (
        $bookState !== 'CANCELLED'
        && ($tripChanged || $paxActuallyChanged || $marineActuallyChanged || $safariActuallyChanged || $attrsActuallyChanged)
    ) {
        $paxVal = sc_erp_validate_reservation_pax_and_activities($pdo, [
            'product_code'        => $prodCode,
            'master_trip'         => $uniTrip ?: null,
            'raw_in'              => $in,
            'adults'              => $adults,
            'children'            => $children,
            'infants'             => $infants,
            'snork_pax'           => $snorkPax,
            'intro1_pax'          => $intro1Pax,
            'intro2_pax'          => $intro2Pax,
            'dives_pax'           => $divesPax,
            'has_explicit_marine' => $hasExplicitMarine,
            'safari_spec'         => $safariSpec,
            'addon_mode'          => $addonMode,
        ]);
        if (empty($paxVal['ok'])) {
            throw new InvalidArgumentException(implode(' ', (array) ($paxVal['errors'] ?? [$paxVal['error'] ?? 'Invalid PAX breakdown'])));
        }
    }

    // 4. Booking Channel (INTERNAL_SELLER, B2B_CLIENT, DIRECT_CENTER, ONLINE_DIRECT)
    $oldChannelMode = function_exists('sc_erp_detect_booking_channel_mode')
        ? sc_erp_detect_booking_channel_mode($row)
        : 'INTERNAL_SELLER';
    $rawChIn     = strtoupper(trim((string) ($in['booking_channel_mode'] ?? '')));
    $channelMode = in_array($rawChIn, ['INTERNAL_SELLER', 'B2B_CLIENT', 'DIRECT_CENTER', 'ONLINE_DIRECT'], true)
        ? $rawChIn
        : $oldChannelMode;
    $channelChanged = ($channelMode !== $oldChannelMode);
    if (!$canEditFinance && $channelChanged) {
        throw new RuntimeException('FORBIDDEN: Finance/Executive authority required to change booking channel mode.');
    }

    $sellerUsername = (string) ($row['seller_username'] ?? '');
    $salesRepLabel  = (string) ($row['sales_rep'] ?? '');
    $sellerType     = (string) ($row['seller_type'] ?? 'HOTEL_SELLER');
    $channelCol     = (string) ($row['channel'] ?? 'HOTEL_DESK');
    $arClientCode   = (string) ($row['ar_client_code'] ?? '');
    $clientAgency   = (string) ($row['client_agency'] ?? '');
    $oldBranchCode  = (string) ($row['branch_code'] ?: 'CYRENE');
    $branchCode     = array_key_exists('branch_code', $in) && $in['branch_code'] !== null && trim((string) $in['branch_code']) !== ''
        ? strtoupper(trim((string) $in['branch_code']))
        : $oldBranchCode;
    if (!$canEditFinance && strtoupper($branchCode) !== strtoupper($oldBranchCode)) {
        throw new RuntimeException('FORBIDDEN: Finance/Executive authority required to change branch code.');
    }

    $oldSellerNorm = strtolower(trim($sellerUsername));
    if (!$canEditFinance && array_key_exists('seller_username', $in)) {
        $rawSelCheck = is_scalar($in['seller_username']) ? trim((string) $in['seller_username']) : '__INVALID__';
        $selCheckAllowed = str_starts_with($rawSelCheck, '__KEEP_REP__:')
            || ($rawSelCheck !== '' && strtolower($rawSelCheck) === $oldSellerNorm)
            || ($rawSelCheck === '' && $oldSellerNorm === '')
            || ($rawSelCheck === '' && $oldChannelMode === 'ONLINE_DIRECT')
            || (strtoupper($rawSelCheck) === 'CENTER' && $oldChannelMode === 'DIRECT_CENTER');
        if (!$selCheckAllowed) {
            throw new RuntimeException('FORBIDDEN: Finance/Executive authority required to reassign seller ownership.');
        }
    }

    if ($channelMode === 'B2B_CLIENT') {
        $b2bTok = trim((string) ($in['b2b_client_code'] ?? $in['ar_client_code'] ?? ''));
        if (
            !$channelChanged
            && ($b2bTok === '' || str_starts_with($b2bTok, '__KEEP_B2B__:') || strcasecmp($b2bTok, $arClientCode) === 0)
            && ($arClientCode !== '' || strtoupper($sellerType) === 'B2B_AGENCY')
        ) {
            // Preserve exact legacy/current B2B client mapping unchanged
        } else {
            if (!$canEditFinance) {
                throw new RuntimeException('FORBIDDEN: Finance/Executive authority required to change or create a B2B client.');
            }
            $b2bLookup = $b2bTok !== '' ? $b2bTok : ($arClientCode ?: $salesRepLabel);
            $b2bRow    = $b2bLookup !== '' ? sc_erp_resolve_b2b_client($pdo, $b2bLookup) : null;
            if (!$b2bRow && $b2bLookup !== '') {
                $b2bRow = sc_erp_quick_add_b2b_client($pdo, ['name_en' => $b2bLookup, 'name_ar' => $b2bLookup], $actorUser);
            }
            if (!$b2bRow) {
                throw new InvalidArgumentException('Please select a valid B2B Business Client for B2B bookings.');
            }
            $arClientCode   = (string) $b2bRow['client_code'];
            $cleanB2bLbl    = function_exists('sc_erp_clean_b2b_client_display_name')
                ? sc_erp_clean_b2b_client_display_name((string) ($b2bRow['name_en'] ?? ''), $arClientCode)
                : (string) ($b2bRow['name_en'] ?: $arClientCode);
            $clientAgency   = $cleanB2bLbl;
            $salesRepLabel  = $cleanB2bLbl;
            $sellerUsername = '';
            $sellerType     = 'B2B_AGENCY';
            $channelCol     = 'B2B_AGENCY';
        }
    } elseif ($channelMode === 'INTERNAL_SELLER') {
        $hasExplicitSel = array_key_exists('seller_username', $in);
        $selInRaw       = trim((string) ($in['seller_username'] ?? ''));
        $keepSameSeller = !$channelChanged && (
            !$hasExplicitSel
            || str_starts_with($selInRaw, '__KEEP_REP__:')
            || ($selInRaw !== '' && strtolower($selInRaw) === strtolower($sellerUsername))
            || ($selInRaw === '' && $sellerUsername === '')
        );
        if (!$keepSameSeller) {
            if (!$canEditFinance) {
                throw new RuntimeException('FORBIDDEN: Finance/Executive authority required to reassign seller ownership.');
            }
            $selTok = $selInRaw !== '' ? $selInRaw : $sellerUsername;
            $selObj = sc_erp_resolve_seller($pdo, $selTok);
            if (!$selObj) {
                throw new InvalidArgumentException('Selected seller is not an active verified internal seller.');
            }
            $sellerUsername = (string) $selObj['username'];
            $salesRepLabel  = (string) ($selObj['rep_scope'] ?: $selObj['display_name_en']);
            $sellerType     = 'HOTEL_SELLER';
            $channelCol     = 'HOTEL_DESK';
            $arClientCode   = '';
            $clientAgency   = 'DIRECT';
        }
    } elseif ($channelMode === 'DIRECT_CENTER') {
        if ($channelChanged) {
            $sellerUsername = '';
            $salesRepLabel  = 'CENTER';
            $sellerType     = 'CENTER_DIRECT';
            $channelCol     = 'WALK_IN_DIRECT';
            $arClientCode   = '';
            $clientAgency   = 'DIRECT';
        }
    }
    if (!$canEditFinance && (
        strtolower(trim($sellerUsername)) !== $oldSellerNorm
        || $arClientCode !== (string) ($row['ar_client_code'] ?? '')
        || $salesRepLabel !== (string) ($row['sales_rep'] ?? '')
        || $sellerType !== (string) ($row['seller_type'] ?? 'HOTEL_SELLER')
        || $channelCol !== (string) ($row['channel'] ?? 'HOTEL_DESK')
    )) {
        throw new RuntimeException('FORBIDDEN: Finance/Executive authority required to modify booking attribution or ownership.');
    }

    // 5. Supplier & Boat/Executor (preserve exact values unless trip or field explicitly changed)
    $tripUpCheck  = strtoupper($tripName . ' ' . $prodCode);
    $isCanyonTrip = str_contains($tripUpCheck, 'CANYON') || str_contains($tripUpCheck, 'DAHAB') || str_contains($tripUpCheck, 'BLUE HOLE') || str_contains($tripUpCheck, 'BLUEHOLE');
    $oldSupCode   = (string) ($row['ap_supplier_code'] ?? '');

    if (array_key_exists('supplier_code', $in)) {
        $inSup = strtoupper(trim((string) $in['supplier_code']));
        if (!$tripChanged && $oldSupCode === '' && ($inSup === '' || $inSup === 'SEA_COLLEGE')) {
            $apSupCode = '';
        } else {
            $apSupCode = ($inSup === strtoupper(trim($oldSupCode))) ? $oldSupCode : $inSup;
        }
    } else {
        $apSupCode = $tripChanged ? (string) ($uniTrip['supplier_code'] ?? '') : $oldSupCode;
    }
    if ($tripChanged && $isCanyonTrip && ($apSupCode === '' || $apSupCode === 'SEA_COLLEGE' || $apSupCode === 'AP_BAKAR')) {
        $apSupCode = 'AP_A_SAAD';
    }
    if (!$canEditFinance && $apSupCode !== $oldSupCode) {
        throw new RuntimeException('FORBIDDEN: Finance/Executive authority required to change supplier.');
    }

    $supPendingFlag = ($apSupCode === '' ? 0 : (int) ($row['supplier_is_pending'] ?? 0));
    if ($apSupCode !== '') {
        $supRowSt = $pdo->prepare('SELECT supplier_code, name_en, sheet_tab_name, verification_status, is_active FROM suppliers_directory WHERE supplier_code = ? LIMIT 1');
        $supRowSt->execute([$apSupCode]);
        $supRow = $supRowSt->fetch();
        if ($supRow) {
            if (strtoupper((string) ($supRow['verification_status'] ?? 'VERIFIED')) === 'REJECTED') {
                throw new InvalidArgumentException("Supplier {$apSupCode} was rejected by Accounting and cannot be assigned.");
            }
            $supPendingFlag = (strtoupper((string) ($supRow['verification_status'] ?? 'VERIFIED')) === 'PENDING_ACCOUNTING') ? 1 : 0;
        }
    }

    $oldExec    = (string) ($row['executor'] ?? '');
    $oldVessel  = (string) ($row['vessel_code'] ?? '');
    $inExecRaw  = array_key_exists('executor', $in) ? trim((string) $in['executor']) : $oldExec;
    if (in_array($actorRole, ['SALES_REP', 'ONLINE_SELLER'], true) && strtoupper($inExecRaw) !== strtoupper(trim($oldExec))) {
        throw new RuntimeException('FORBIDDEN: Sellers cannot reassign boat/executor dispatch.');
    }
    if (strtoupper($inExecRaw) === strtoupper(trim($oldExec))) {
        $executor   = $oldExec;
        $vesselCode = $oldVessel;
    } else {
        $executor   = strtoupper($inExecRaw);
        $vesselCode = $executor !== '' ? str_replace(' ', '_', $executor) : '';
    }
    if ($tripChanged && $isCanyonTrip && ($executor === '' || in_array(strtoupper($executor), ['OCEANO', 'SEA COLLEGE', 'BAKAR'], true)) && strtoupper($apSupCode) === 'AP_A_SAAD') {
        $executor   = 'A.SAAD';
        $vesselCode = 'A.SAAD';
    }

    // 6. Rest, Deposit & Financials recalculation (keep untouched unless modified)
    $rowRestCurrRaw = strtoupper(trim((string) ($row['rest_currency'] ?? '')));
    $oldRestCurr    = in_array($rowRestCurrRaw, ['EGP', 'USD', 'EUR', 'GBP'], true) ? $rowRestCurrRaw : '';
    if ($oldRestCurr !== '' && array_key_exists('rest_amount', $row) && $row['rest_amount'] !== null) {
        $oldRestAmt = max(0.0, round((float) $row['rest_amount'], 2));
    } elseif (round((float) ($row['rest_eur'] ?? 0.0), 2) > 0.01) {
        $oldRestAmt  = round((float) $row['rest_eur'], 2);
        $oldRestCurr = 'EUR';
    } elseif (round((float) ($row['rest_usd'] ?? 0.0), 2) > 0.01) {
        $oldRestAmt  = round((float) $row['rest_usd'], 2);
        $oldRestCurr = 'USD';
    } elseif (round((float) ($row['rest_gbp'] ?? 0.0), 2) > 0.01) {
        $oldRestAmt  = round((float) $row['rest_gbp'], 2);
        $oldRestCurr = 'GBP';
    } elseif (round((float) ($row['rest_egp'] ?? 0.0), 2) > 0.01) {
        $oldRestAmt  = round((float) $row['rest_egp'], 2);
        $oldRestCurr = 'EGP';
    } elseif (round((float) ($row['rest_egp_equiv'] ?? 0.0), 2) > 0.01) {
        $oldRestAmt  = round((float) $row['rest_egp_equiv'], 2);
        $oldRestCurr = 'EGP';
    } else {
        $oldRestAmt = 0.0;
    }

    if (!empty($in['keep_current_rest'])) {
        $restEgp = round((float) $row['rest_egp'], 2);
        $restUsd = round((float) $row['rest_usd'], 2);
        $restEur = round((float) $row['rest_eur'], 2);
        $restGbp = round((float) $row['rest_gbp'], 2);
        $restAmountOut = $oldRestAmt;
        $restCurrOut   = $oldRestCurr;
    } else {
        foreach (['rest_amount', 'rest_egp', 'rest_usd', 'rest_eur', 'rest_gbp'] as $rkChk) {
            if (array_key_exists($rkChk, $in) && $in[$rkChk] !== null && $in[$rkChk] !== '') {
                $strictMoney($in[$rkChk], $rkChk);
            }
        }
        if (
            array_key_exists('rest_amount', $in)
            && !array_key_exists('rest_egp', $in)
            && !array_key_exists('rest_usd', $in)
            && !array_key_exists('rest_eur', $in)
            && !array_key_exists('rest_gbp', $in)
        ) {
            $rAmt  = max(0.0, round((float) $in['rest_amount'], 2));
            $rCurr = strtoupper(trim((string) ($in['rest_currency'] ?? ($oldRestCurr !== '' ? $oldRestCurr : 'EUR'))));
            if (!in_array($rCurr, ['EGP', 'USD', 'EUR', 'GBP'], true)) {
                $rCurr = 'EUR';
            }
            $restEgp = $rCurr === 'EGP' ? $rAmt : 0.0;
            $restUsd = $rCurr === 'USD' ? $rAmt : 0.0;
            $restEur = $rCurr === 'EUR' ? $rAmt : 0.0;
            $restGbp = $rCurr === 'GBP' ? $rAmt : 0.0;
            $restAmountOut = $rAmt;
            $restCurrOut   = $rCurr;
        } else {
            $restEgp = array_key_exists('rest_egp', $in) ? max(0.0, round((float) $in['rest_egp'], 2)) : round((float) $row['rest_egp'], 2);
            $restUsd = array_key_exists('rest_usd', $in) ? max(0.0, round((float) $in['rest_usd'], 2)) : round((float) $row['rest_usd'], 2);
            $restEur = array_key_exists('rest_eur', $in) ? max(0.0, round((float) $in['rest_eur'], 2)) : round((float) $row['rest_eur'], 2);
            $restGbp = array_key_exists('rest_gbp', $in) ? max(0.0, round((float) $in['rest_gbp'], 2)) : round((float) $row['rest_gbp'], 2);
            if (array_key_exists('rest_currency', $in) && trim((string) $in['rest_currency']) !== '') {
                $rCurrRaw    = strtoupper(trim((string) $in['rest_currency']));
                $restCurrOut = in_array($rCurrRaw, ['EGP', 'USD', 'EUR', 'GBP'], true) ? $rCurrRaw : ($oldRestCurr !== '' ? $oldRestCurr : 'EGP');
                $restAmountOut = array_key_exists('rest_amount', $in)
                    ? max(0.0, round((float) $in['rest_amount'], 2))
                    : ($restCurrOut === 'EUR' ? $restEur : ($restCurrOut === 'USD' ? $restUsd : ($restCurrOut === 'GBP' ? $restGbp : $restEgp)));
            } elseif ($restEur > 0.01) {
                $restAmountOut = $restEur;
                $restCurrOut   = 'EUR';
            } elseif ($restUsd > 0.01) {
                $restAmountOut = $restUsd;
                $restCurrOut   = 'USD';
            } elseif ($restGbp > 0.01) {
                $restAmountOut = $restGbp;
                $restCurrOut   = 'GBP';
            } elseif ($restEgp > 0.01) {
                $restAmountOut = $restEgp;
                $restCurrOut   = 'EGP';
            } elseif (array_key_exists('rest_amount', $in)) {
                $restAmountOut = max(0.0, round((float) $in['rest_amount'], 2));
                $restCurrOut   = $oldRestCurr;
            } elseif (array_key_exists('rest_egp', $in) || array_key_exists('rest_usd', $in) || array_key_exists('rest_eur', $in) || array_key_exists('rest_gbp', $in)) {
                $restAmountOut = 0.0;
                $restCurrOut   = $oldRestCurr;
            } else {
                $restAmountOut = $oldRestAmt;
                $restCurrOut   = $oldRestCurr;
            }
        }
    }
    $restAmountsMatchRow = (
        abs($restEgp - (float) $row['rest_egp']) < 0.01
        && abs($restUsd - (float) $row['rest_usd']) < 0.01
        && abs($restEur - (float) $row['rest_eur']) < 0.01
        && abs($restGbp - (float) $row['rest_gbp']) < 0.01
        && abs($restAmountOut - $oldRestAmt) < 0.01
        && $restCurrOut === $oldRestCurr
    );
    $restEquivEgp = $restAmountsMatchRow
        ? round((float) $row['rest_egp_equiv'], 2)
        : round($restEgp + ($restUsd * $usdRate) + ($restEur * $eurRate) + ($restGbp * $gbpRate), 2);
    if (!$canEditFinance && empty($in['keep_current_rest'])) {
        if (
            abs($restEquivEgp - round((float) $row['rest_egp_equiv'], 2)) >= 0.01
            || abs($restEgp - round((float) $row['rest_egp'], 2)) >= 0.01
            || abs($restUsd - round((float) $row['rest_usd'], 2)) >= 0.01
            || abs($restEur - round((float) $row['rest_eur'], 2)) >= 0.01
            || abs($restGbp - round((float) $row['rest_gbp'], 2)) >= 0.01
            || abs($restAmountOut - $oldRestAmt) >= 0.01
            || $restCurrOut !== $oldRestCurr
        ) {
            throw new RuntimeException('FORBIDDEN: Finance/Treasury authority required to modify rest, deposit, or booked total amounts.');
        }
    }

    $rowDepCurrRaw = strtoupper(trim((string) ($row['deposit_currency'] ?? '')));
    $oldDepCurr    = in_array($rowDepCurrRaw, ['EGP', 'USD', 'EUR', 'GBP'], true) ? $rowDepCurrRaw : '';
    $oldDepAmt     = ($oldDepCurr !== '' && array_key_exists('deposit_amount', $row) && $row['deposit_amount'] !== null)
        ? max(0.0, round((float) $row['deposit_amount'], 2))
        : round((float) ($row['deposit_egp_equiv'] ?? 0.0), 2);
    if ($oldDepCurr === '' && $oldDepAmt > 0.01) {
        $oldDepCurr = 'EGP';
    }
    $depAmountOut = $oldDepAmt;
    $depCurrOut   = $oldDepCurr;

    $depositEgp = round((float) ($row['deposit_egp_equiv'] ?? 0.0), 2);
    $depMethod  = (string) ($row['deposit_payment_method'] ?? '');
    $depEvidRef = (string) ($row['deposit_evidence_ref'] ?? '');
    if (empty($in['keep_current_deposit'])) {
        foreach (['deposit_amount', 'deposit_egp_equiv'] as $dkChk) {
            if (array_key_exists($dkChk, $in) && $in[$dkChk] !== null && $in[$dkChk] !== '') {
                $strictMoney($in[$dkChk], $dkChk);
            }
        }
    }
    if (!$canEditFinance && empty($in['keep_current_deposit'])) {
        $candDepAmt  = $oldDepAmt;
        $candDepCurr = $oldDepCurr;
        $candDepEgp  = $depositEgp;
        $candDepMeth = $depMethod;
        $candDepRef  = $depEvidRef;
        if (array_key_exists('deposit_amount', $in)) {
            $candDepAmt  = max(0.0, round((float) $in['deposit_amount'], 2));
            $dcRaw       = array_key_exists('deposit_currency', $in) ? strtoupper(trim((string) $in['deposit_currency'])) : $oldDepCurr;
            $candDepCurr = in_array($dcRaw, ['EGP', 'USD', 'EUR', 'GBP'], true) ? $dcRaw : ($candDepAmt > 0.0 ? 'EGP' : '');
            $dcRate      = $candDepCurr === 'EUR' ? $eurRate : ($candDepCurr === 'USD' ? $usdRate : ($candDepCurr === 'GBP' ? $gbpRate : 1.0));
            $candDepEgp  = array_key_exists('deposit_egp_equiv', $in)
                ? max(0.0, round((float) $in['deposit_egp_equiv'], 2))
                : round($candDepAmt * $dcRate, 2);
        } elseif (array_key_exists('deposit_egp_equiv', $in)) {
            $candDepEgp  = max(0.0, round((float) $in['deposit_egp_equiv'], 2));
            $candDepAmt  = $candDepEgp;
            $candDepCurr = $candDepEgp > 0.0 ? 'EGP' : ($oldDepCurr !== '' ? $oldDepCurr : '');
        }
        if (array_key_exists('deposit_payment_method', $in)) {
            $inDm = strtoupper(trim((string) $in['deposit_payment_method']));
            $candDepMeth = ($inDm === strtoupper(trim($depMethod))) ? $depMethod : $inDm;
        }
        if (array_key_exists('deposit_evidence_ref', $in)) {
            $candDepRef = trim((string) $in['deposit_evidence_ref']);
        }
        if (
            abs($candDepEgp - $depositEgp) >= 0.01
            || abs($candDepAmt - $oldDepAmt) >= 0.01
            || $candDepCurr !== $oldDepCurr
            || $candDepMeth !== $depMethod
            || $candDepRef !== $depEvidRef
        ) {
            throw new RuntimeException('FORBIDDEN: Finance/Treasury authority required to modify rest, deposit, or booked total amounts.');
        }
    }
    if ($canEditFinance && !$deskOnly && empty($in['keep_current_deposit'])) {
        if (array_key_exists('deposit_amount', $in)) {
            $dAmt     = max(0.0, round((float) $in['deposit_amount'], 2));
            $dCurrRaw = array_key_exists('deposit_currency', $in) ? strtoupper(trim((string) $in['deposit_currency'])) : $oldDepCurr;
            $dCurr    = in_array($dCurrRaw, ['EGP', 'USD', 'EUR', 'GBP'], true) ? $dCurrRaw : ($dAmt > 0.0 ? 'EGP' : '');
            $dRate    = $dCurr === 'EUR' ? $eurRate : ($dCurr === 'USD' ? $usdRate : ($dCurr === 'GBP' ? $gbpRate : 1.0));
            $depositEgp = array_key_exists('deposit_egp_equiv', $in)
                ? max(0.0, round((float) $in['deposit_egp_equiv'], 2))
                : round($dAmt * $dRate, 2);
            $depAmountOut = $dAmt;
            $depCurrOut   = $dCurr;
        } elseif (array_key_exists('deposit_egp_equiv', $in)) {
            $depositEgp   = max(0.0, round((float) $in['deposit_egp_equiv'], 2));
            $depAmountOut = $depositEgp;
            $depCurrOut   = $depositEgp > 0.0 ? 'EGP' : ($oldDepCurr !== '' ? $oldDepCurr : '');
        }
        if (array_key_exists('deposit_payment_method', $in)) {
            $inDm = strtoupper(trim((string) $in['deposit_payment_method']));
            $depMethod = ($inDm === strtoupper(trim($depMethod))) ? $depMethod : $inDm;
        }
        if (array_key_exists('deposit_evidence_ref', $in)) {
            $depEvidRef = trim((string) $in['deposit_evidence_ref']);
        }
    }

    foreach (['booked_total_egp', 'supplier_cost_egp'] as $tkChk) {
        if (array_key_exists($tkChk, $in) && $in[$tkChk] !== null && $in[$tkChk] !== '') {
            $strictMoney($in[$tkChk], $tkChk);
        }
    }
    $safariActive      = !empty($normNewSaf);
    $prevTotalEgp      = (float) ($row['booked_total_egp'] > 0 ? $row['booked_total_egp'] : $row['estimated_revenue_egp']);
    $prevCostEgp       = (float) ($row['supplier_cost_egp'] > 0 ? $row['supplier_cost_egp'] : $row['estimated_cogs_egp']);
    if (!$canEditFinance) {
        if (array_key_exists('booked_total_egp', $in) && $in['booked_total_egp'] !== null && $in['booked_total_egp'] !== '' && abs(round((float) $in['booked_total_egp'], 2) - round($prevTotalEgp, 2)) >= 0.01) {
            throw new RuntimeException('FORBIDDEN: Finance/Treasury authority required to modify rest, deposit, or booked total amounts.');
        }
        if (array_key_exists('supplier_cost_egp', $in) && $in['supplier_cost_egp'] !== null && $in['supplier_cost_egp'] !== '' && abs(round((float) $in['supplier_cost_egp'], 2) - round($prevCostEgp, 2)) >= 0.01) {
            throw new RuntimeException('FORBIDDEN: Finance/Treasury authority required to modify rest, deposit, or booked total amounts.');
        }
    }
    $newTotalEgp       = $prevTotalEgp;
    $newCostEgp        = $prevCostEgp;
    $safariJson        = (string) ($row['safari_breakdown_json'] ?? '');
    $paxOrTripModified = $tripChanged || $paxActuallyChanged || $attrsActuallyChanged || $safariActuallyChanged;

    if ($canEditFinance) {
        if (array_key_exists('booked_total_egp', $in) && $in['booked_total_egp'] !== null && $in['booked_total_egp'] !== '' && !$deskOnly && (float) $in['booked_total_egp'] >= 0) {
            $newTotalEgp = round((float) $in['booked_total_egp'], 2);
        } elseif ($safariActive && $paxOrTripModified) {
            $safCalc    = sc_erp_compute_safari_breakdown_financials($pdo, $safariSpec, $adults, $children, $infants, $fx);
            $baseFinSaf = ($isCanyonPre && $uniTrip) ? sc_erp_compute_trip_financials($uniTrip, $adults, $children, $infants, $fx) : null;
            $newTotalEgp = round((float) ($baseFinSaf['gross_total_egp'] ?? 0.0) + (float) ($safCalc['suggested_sell_egp'] ?? 0.0) + $attrRes['extra_sell_egp'], 2);
            $newCostEgp  = round((float) ($baseFinSaf['supplier_cost_egp'] ?? 0.0) + (float) ($safCalc['total_cost_egp'] ?? 0.0) + $attrRes['extra_cost_egp'], 2);
            $safariJson  = json_encode($safCalc, JSON_UNESCAPED_UNICODE) ?: '';
            if ($isCanyonPre && $uniTrip && !array_key_exists('trip_name', $in)) {
                $tripName = sc_erp_normalize_english_trip_title($prodCode, (string) $uniTrip['unified_name_en']);
            } elseif (!empty($safCalc['sheet_activity_code']) && !array_key_exists('trip_name', $in)) {
                $tripName = 'Safari (' . $safCalc['sheet_activity_code'] . ')';
            }
        } elseif ($paxOrTripModified && $uniTrip) {
            $fin         = sc_erp_compute_trip_financials($uniTrip, $adults, $children, $infants, $fx);
            $newTotalEgp = round((float) ($fin['gross_total_egp'] ?? $prevTotalEgp) + $attrRes['extra_sell_egp'], 2);
            $newCostEgp  = round((float) ($fin['supplier_cost_egp'] ?? $prevCostEgp) + $attrRes['extra_cost_egp'], 2);
            if (!array_key_exists('safari_spec', $in) && $tripChanged) {
                $safariJson = '';
            }
        }

        if (array_key_exists('supplier_cost_egp', $in) && $in['supplier_cost_egp'] !== null && $in['supplier_cost_egp'] !== '' && $canSeeCost && (float) $in['supplier_cost_egp'] >= 0) {
            $newCostEgp = round((float) $in['supplier_cost_egp'], 2);
        }
    }

    $newProfitEgp = ($bookState === 'CANCELLED')
        ? 0.0
        : ((abs($newTotalEgp - $prevTotalEgp) < 0.01 && abs($newCostEgp - $prevCostEgp) < 0.01 && isset($row['estimated_profit_egp']))
            ? round((float) $row['estimated_profit_egp'], 2)
            : round($newTotalEgp - $newCostEgp, 2));

    $oldRestCollector = (string) ($row['rest_collector_method'] ?? '');
    if (array_key_exists('rest_collector_method', $in)) {
        $rcIn          = is_scalar($in['rest_collector_method']) ? strtoupper(trim((string) $in['rest_collector_method'])) : '__INVALID__';
        $restCollector = ($rcIn === strtoupper(trim($oldRestCollector))) ? $oldRestCollector : $rcIn;
    } else {
        $restCollector = $oldRestCollector;
    }
    if (!$canEditFinance && strtoupper(trim($restCollector)) !== strtoupper(trim($oldRestCollector))) {
        throw new RuntimeException('FORBIDDEN: Finance/Executive authority required to change rest collector method.');
    }
    $restBySupCode = (string) ($row['rest_collected_by_supplier_code'] ?? '');
    $restCutSupEgp = (float) ($row['rest_cut_from_supplier_egp'] ?? 0.0);
    if ($restCollector === $oldRestCollector && abs($restEquivEgp - (float) $row['rest_egp_equiv']) < 0.01 && $apSupCode === $oldSupCode) {
        // Keep exact rest cut & supplier collector state unchanged
    } elseif (in_array(strtoupper($restCollector), ['EXTERNAL_SUPPLIER', 'SUPPLIER_DIRECT', 'SUPPLIER'], true)) {
        $restCollector = 'EXTERNAL_SUPPLIER';
        $restBySupCode = $apSupCode !== '' && $apSupCode !== 'SEA_COLLEGE' ? $apSupCode : $restBySupCode;
        $restCutSupEgp = $restBySupCode !== '' ? $restEquivEgp : 0.0;
    } elseif (array_key_exists('rest_collector_method', $in)) {
        $restBySupCode = '';
        $restCutSupEgp = 0.0;
    } elseif ($restBySupCode !== '') {
        $restCutSupEgp = $restEquivEgp;
    }

    $isUncancelling = ($oldBookState === 'CANCELLED' && $bookState === 'EXECUTED');
    if ($bookState === 'CANCELLED') {
        $restEgp = 0.0;
        $restUsd = 0.0;
        $restEur = 0.0;
        $restGbp = 0.0;
        $restEquivEgp = 0.0;
        $restAmountOut = 0.0;
        $restCutSupEgp = 0.0;
    }

    $depVerStFull   = strtoupper(trim((string) ($row['deposit_verification_status'] ?? '')));
    $depReceiptFull = trim((string) ($row['deposit_receipt_no'] ?? ''));
    $isUnverDepFull = in_array($depVerStFull, ['PENDING_ACCOUNTANT', 'REJECTED_TO_REST'], true) && $depReceiptFull === '';
    $verifiedCashFull = (($depReceiptFull !== '' || $depVerStFull === 'VERIFIED_SAFE') ? $depositEgp : 0.0)
        + (float) ($row['collected_rest_egp'] ?? 0.0);
    $backedPaidFull = $isUnverDepFull
        ? (float) ($row['collected_rest_egp'] ?? 0.0)
        : max((float) ($row['actual_paid_total_egp'] ?? 0.0), $verifiedCashFull);
    $canBePaidFull = !$isUnverDepFull
        && $restEquivEgp <= 0.5
        && $newTotalEgp > 0.0
        && $backedPaidFull >= ($newTotalEgp - 0.5);

    if ($bookState === 'CANCELLED') {
        $payStatus = 'CANCELLED';
    } elseif ($isUnverDepFull) {
        $payStatus = 'OPEN_REST';
    } elseif (
        !$isUncancelling
        && strtoupper(trim((string) ($row['payment_status'] ?? ''))) !== 'CANCELLED'
        && abs($restEquivEgp - (float) $row['rest_egp_equiv']) < 0.01
        && trim((string) ($row['payment_status'] ?? '')) !== ''
    ) {
        $payStatus = (string) $row['payment_status'];
    } else {
        $payStatus = $canBePaidFull ? 'PAID' : 'OPEN_REST';
    }

    $cleanExistingNote = function_exists('sc_erp_extract_clean_human_reservation_note')
        ? sc_erp_extract_clean_human_reservation_note($row)
        : trim((string) ($row['reservation_notes'] ?? ''));
    if (array_key_exists('notes', $in)) {
        $notesIn = trim((string) $in['notes']);
        $notes   = ($notesIn === $cleanExistingNote) ? (string) ($row['reservation_notes'] ?? '') : $notesIn;
    } else {
        $notes = (string) ($row['reservation_notes'] ?? '');
    }
    $reason = trim((string) ($in['change_reason'] ?? $in['reason_notes'] ?? $in['reason'] ?? ''));

    if ($tripChanged || $channelChanged || $hotelName !== (string) $row['hotel_name']) {
        $inferredSec   = sc_erp_infer_sheet_activity_and_section($prodCode, $tripName, $hotelName, $branchCode, $sellerType, $adults, $children);
        $sectionBanner = (string) ($inferredSec['section_banner'] ?: $row['section_banner']);
    } else {
        $sectionBanner = (string) $row['section_banner'];
    }

    $prevCommEgp = (float) ($row['seller_commission_egp'] ?? 0.0);
    $newCommEgp  = ($bookState === 'CANCELLED') ? 0.0 : $prevCommEgp;
    $commType    = ($bookState === 'CANCELLED') ? 'NONE' : (string) ($row['commission_type'] ?? 'NONE');
    $commStatus  = ($bookState === 'CANCELLED') ? 'REVERSED_CANCELLED' : (string) ($row['commission_status'] ?? 'NONE');

    $beforeSnap = [
        'voucher_no'             => $oldVo,
        'trip_date'              => (string) $row['trip_date'],
        'booking_channel_mode'   => $oldChannelMode,
        'hotel_name'             => (string) $row['hotel_name'],
        'room_no'                => (string) $row['room_no'],
        'pickup_time'            => (string) $row['pickup_time'],
        'guest_name'             => (string) $row['divers_names'],
        'guest_phone'            => (string) ($row['guest_phone'] ?? ''),
        'nationality'            => (string) $row['nationality'],
        'trip_name'              => (string) $row['trip_name'],
        'unified_trip_code'      => (string) ($row['unified_trip_code'] ?? ''),
        'adults'                 => (int) $row['adults'],
        'children'               => (int) $row['children'],
        'infants'                => (int) $row['infants'],
        'snork_pax'              => (int) $row['snork_pax'],
        'intro1_pax'             => (int) $row['intro1_pax'],
        'intro2_pax'             => (int) $row['intro2_pax'],
        'dives_pax'              => (int) $row['dives_pax'],
        'ap_supplier_code'       => (string) ($row['ap_supplier_code'] ?? ''),
        'executor'               => (string) ($row['executor'] ?? ''),
        'vessel_code'            => (string) ($row['vessel_code'] ?? ''),
        'sales_rep'              => (string) ($row['sales_rep'] ?? ''),
        'seller_username'        => (string) ($row['seller_username'] ?? ''),
        'ar_client_code'         => (string) ($row['ar_client_code'] ?? ''),
        'rest_egp'               => round((float) $row['rest_egp'], 2),
        'rest_usd'               => round((float) $row['rest_usd'], 2),
        'rest_eur'               => round((float) $row['rest_eur'], 2),
        'rest_gbp'               => round((float) $row['rest_gbp'], 2),
        'rest_amount'            => $oldRestAmt,
        'rest_currency'          => $oldRestCurr,
        'rest_egp_equiv'         => round((float) $row['rest_egp_equiv'], 2),
        'rest_collector_method'  => (string) ($row['rest_collector_method'] ?? ''),
        'deposit_amount'         => $oldDepAmt,
        'deposit_currency'       => $oldDepCurr,
        'deposit_egp_equiv'      => round((float) ($row['deposit_egp_equiv'] ?? 0.0), 2),
        'deposit_payment_method' => (string) ($row['deposit_payment_method'] ?? ''),
        'deposit_evidence_ref'   => (string) ($row['deposit_evidence_ref'] ?? ''),
        'booking_state'          => strtoupper((string) ($row['booking_state'] ?: 'EXECUTED')),
        'booked_total_egp'       => round($prevTotalEgp, 2),
        'supplier_cost_egp'      => round($prevCostEgp, 2),
        'safari_breakdown_json'  => (string) ($row['safari_breakdown_json'] ?? ''),
        'trip_attributes_json'   => (string) ($row['trip_attributes_json'] ?? ''),
        'reservation_notes'      => (string) ($row['reservation_notes'] ?? ''),
    ];

    $afterSnap = [
        'voucher_no'             => $newVo,
        'trip_date'              => $tripDate,
        'booking_channel_mode'   => $channelMode,
        'hotel_name'             => $hotelName,
        'room_no'                => $roomNo,
        'pickup_time'            => $pickupTime,
        'guest_name'             => $guestName,
        'guest_phone'            => $guestPhone,
        'nationality'            => $natCode,
        'trip_name'              => $tripName,
        'unified_trip_code'      => $tripChanged ? ($uniTrip ? (string) $uniTrip['trip_code'] : $prodCode) : (string) ($row['unified_trip_code'] ?? ''),
        'adults'                 => $adults,
        'children'               => $children,
        'infants'                => $infants,
        'snork_pax'              => $snorkPax,
        'intro1_pax'             => $intro1Pax,
        'intro2_pax'             => $intro2Pax,
        'dives_pax'              => $divesPax,
        'ap_supplier_code'       => $apSupCode,
        'executor'               => $executor,
        'vessel_code'            => $vesselCode,
        'sales_rep'              => $salesRepLabel,
        'seller_username'        => $sellerUsername,
        'ar_client_code'         => $arClientCode,
        'rest_egp'               => $restEgp,
        'rest_usd'               => $restUsd,
        'rest_eur'               => $restEur,
        'rest_gbp'               => $restGbp,
        'rest_amount'            => $restAmountOut,
        'rest_currency'          => $restCurrOut,
        'rest_egp_equiv'         => $restEquivEgp,
        'rest_collector_method'  => $restCollector,
        'deposit_amount'         => $depAmountOut,
        'deposit_currency'       => $depCurrOut,
        'deposit_egp_equiv'      => $depositEgp,
        'deposit_payment_method' => $depMethod,
        'deposit_evidence_ref'   => $depEvidRef,
        'booking_state'          => $bookState,
        'booked_total_egp'       => round($newTotalEgp, 2),
        'supplier_cost_egp'      => round($newCostEgp, 2),
        'safari_breakdown_json'  => $safariJson,
        'trip_attributes_json'   => $attrJsonFinal,
        'reservation_notes'      => $notes,
    ];

    $diffs          = [];
    $diffShortParts = [];
    foreach ($afterSnap as $field => $newVal) {
        $oldVal = $beforeSnap[$field] ?? null;
        if ((string) $oldVal !== (string) $newVal) {
            $diffs[$field] = ['before' => $oldVal, 'after' => $newVal];
            if (!in_array($field, ['trip_attributes_json', 'safari_breakdown_json', 'supplier_cost_egp', 'booked_total_egp'], true)) {
                $diffShortParts[] = "{$field}: [" . ($oldVal === '' ? '—' : $oldVal) . ' -> ' . ($newVal === '' ? '—' : $newVal) . ']';
            }
        }
    }

    if (empty($diffs)) {
        $unchangedRow = sc_erp_format_sheet_row($row, gmdate('Y-m-d'));
        $unchangedRow = sc_erp_scrub_financials_for_role($unchangedRow, $canSeeCost, $deskOnly);
        return [
            'reservation_id' => $resId,
            'voucher_no'     => $oldVo,
            'audit_log_id'   => 0,
            'no_changes'     => true,
            'changes_count'  => 0,
            'changed_fields' => [],
            'diffs'          => [],
            'reservation'    => $unchangedRow,
        ];
    }

    $needsCommRecalc = $paxOrTripModified
        || $channelChanged
        || (strtolower(trim($sellerUsername)) !== strtolower(trim((string) ($row['seller_username'] ?? ''))))
        || ($oldVo !== $newVo)
        || ($bookState !== $oldBookState)
        || (abs($newTotalEgp - $prevTotalEgp) > 0.01)
        || (abs($newCostEgp - $prevCostEgp) > 0.01);

    $pdo->beginTransaction();
    try {
        if ($needsCommRecalc) {
            $newCommEgp = 0.0;
            $commType   = 'NONE';
            $commStatus = ($bookState === 'CANCELLED') ? 'REVERSED_CANCELLED' : 'NONE';
            if ($channelMode === 'INTERNAL_SELLER' && $sellerUsername !== '' && $bookState !== 'CANCELLED') {
                $saleMode = ($uniTrip && strtoupper((string) ($uniTrip['sale_mode'] ?? 'INSHEET')) === 'OUT_SIDE') ? 'OUT_SIDE' : 'INSHEET';
                $scChSt = $pdo->prepare('SELECT source_channel FROM seller_commissions_ledger WHERE UPPER(TRIM(voucher_no)) IN (UPPER(TRIM(?)), UPPER(TRIM(?))) AND LOWER(TRIM(seller_username)) = LOWER(TRIM(?)) ORDER BY id DESC LIMIT 1');
                $scChSt->execute([$newVo, $oldVo, $sellerUsername]);
                $existingCommChan = (string) ($scChSt->fetchColumn() ?: '');
                if ($existingCommChan === '') {
                    $existingCommChan = (string) ($row['source_file'] ?: 'LIVE_MOBILE_APP');
                }
                $commRes = sc_erp_record_seller_commission($pdo, [
                    'voucher_no'        => $newVo,
                    'tx_date'           => $tripDate,
                    'seller_username'   => $sellerUsername,
                    'branch_code'       => $branchCode,
                    'sale_mode'         => $saleMode,
                    'source_channel'    => $existingCommChan,
                    'guest_name'        => $guestName !== '' ? $guestName : 'Guest',
                    'product_name'      => $tripName,
                    'pax'               => $adults + $children,
                    'gross_amount_egp'  => $newTotalEgp,
                    'supplier_cost_egp' => $newCostEgp,
                    'status'            => (!$canBePaidFull || $bookState !== 'EXECUTED') ? 'PENDING_EXECUTION' : 'EARNED_UNPAID',
                    'notes'             => 'Updated via Full Reservation Editor by ' . $actor,
                ]);
                $newCommEgp = (float) ($commRes['commission_egp'] ?? 0.0);
                $commType   = (string) ($commRes['commission_type'] ?? 'INSHEET_10');
                $commStatus = (string) ($commRes['commission_status'] ?? 'PENDING_EXECUTION');
                $pdo->prepare(
                    'UPDATE seller_commissions_ledger
                     SET status = ?
                     WHERE UPPER(TRIM(voucher_no)) = UPPER(TRIM(?)) AND LOWER(TRIM(seller_username)) = LOWER(TRIM(?))'
                )->execute([$commStatus, $newVo, $sellerUsername]);
                $pdo->prepare(
                    'DELETE FROM seller_commissions_ledger
                     WHERE (UPPER(TRIM(voucher_no)) = UPPER(TRIM(?)) OR UPPER(TRIM(voucher_no)) = UPPER(TRIM(?)))
                       AND NOT (UPPER(TRIM(voucher_no)) = UPPER(TRIM(?)) AND LOWER(TRIM(seller_username)) = LOWER(TRIM(?)))'
                )->execute([$oldVo, $newVo, $newVo, $sellerUsername]);
            } else {
                $voidStatus = ($bookState === 'CANCELLED') ? 'REVERSED_CANCELLED' : 'VOIDED_CHANNEL_CHANGE';
                $pdo->prepare('UPDATE seller_commissions_ledger SET commission_egp = 0, status = ? WHERE UPPER(TRIM(voucher_no)) IN (UPPER(TRIM(?)), UPPER(TRIM(?)))')
                    ->execute([$voidStatus, $oldVo, $newVo]);
            }
        }
        if ($oldVo !== $newVo) {
            $pdo->prepare('UPDATE website_leads_crm SET linked_voucher_no = ? WHERE UPPER(TRIM(linked_voucher_no)) = UPPER(TRIM(?))')->execute([$newVo, $oldVo]);
            $pdo->prepare('UPDATE omnichannel_crm_threads SET linked_voucher_no = ? WHERE UPPER(TRIM(linked_voucher_no)) = UPPER(TRIM(?))')->execute([$newVo, $oldVo]);
            $pdo->prepare('UPDATE reservation_deposit_receipts SET voucher_no = ? WHERE UPPER(TRIM(voucher_no)) = UPPER(TRIM(?))')->execute([$newVo, $oldVo]);
        }

        $changedCsv = implode(',', array_keys($diffs));
        $modSummary = sprintf(
            '%s @ %s: %s%s',
            $actor,
            gmdate('Y-m-d H:i'),
            $diffShortParts ? implode('; ', array_slice($diffShortParts, 0, 5)) : 'verified details',
            $reason !== '' ? " ({$reason})" : ''
        );

        $pdo->prepare(
            'UPDATE reservations_fact
             SET voucher_no = ?,
                 trip_date = ?,
                 period_week = ?,
                 period_month = ?,
                 period_quarter = ?,
                 period_year = ?,
                 branch_code = ?,
                 channel = ?,
                 booking_channel_mode = ?,
                 hotel_name = ?,
                 pickup_zone = ?,
                 room_no = ?,
                 nationality = ?,
                 pickup_time = ?,
                 trip_name = ?,
                 unified_trip_code = ?,
                 product_category = ?,
                 adults = ?,
                 children = ?,
                 infants = ?,
                 total_pax = ?,
                 snork_pax = ?,
                 intro1_pax = ?,
                 intro2_pax = ?,
                 dives_pax = ?,
                 divers_names = ?,
                 guest_phone = ?,
                 sales_rep = ?,
                 seller_type = ?,
                 seller_username = ?,
                 ar_client_code = ?,
                 client_agency = ?,
                 ap_supplier_code = ?,
                 supplier_is_pending = ?,
                 executor = ?,
                 vessel_code = ?,
                 rest_egp = ?,
                 rest_usd = ?,
                 rest_eur = ?,
                 rest_gbp = ?,
                 rest_egp_equiv = ?,
                 rest_amount = ?,
                 rest_currency = ?,
                 rest_collector_method = ?,
                 rest_collected_by_supplier_code = ?,
                 rest_cut_from_supplier_egp = ?,
                 deposit_amount = ?,
                 deposit_currency = ?,
                 deposit_egp_equiv = ?,
                 deposit_payment_method = ?,
                 deposit_evidence_ref = ?,
                 booked_total_egp = ?,
                 estimated_revenue_egp = ?,
                 supplier_cost_egp = ?,
                 estimated_cogs_egp = ?,
                 estimated_profit_egp = ?,
                 seller_commission_egp = ?,
                 commission_type = ?,
                 commission_status = ?,
                 safari_breakdown_json = ?,
                 trip_attributes_json = ?,
                 reservation_notes = ?,
                 section_banner = ?,
                 booking_state = ?,
                 boarding_status = CASE WHEN ? = \'CANCELLED\' THEN \'CANCELLED\' WHEN UPPER(TRIM(COALESCE(boarding_status, \'\'))) = \'CANCELLED\' THEN \'CONFIRMED\' ELSE boarding_status END,
                 workflow_stage = CASE WHEN ? = \'CANCELLED\' THEN \'CANCELLED\' WHEN UPPER(TRIM(COALESCE(workflow_stage, \'\'))) = \'CANCELLED\' THEN ? ELSE workflow_stage END,
                 cancelled_pax = CASE WHEN ? = \'CANCELLED\' THEN (CASE WHEN cancelled_pax > 0 THEN cancelled_pax ELSE ? END) WHEN ? = \'1\' THEN 0 ELSE cancelled_pax END,
                 payment_status = ?,
                 has_modification = ?,
                 modification_summary = ?
             WHERE id = ?'
        )->execute([
            $newVo,
            $tripDate,
            $pWeek,
            $pMonth,
            $pQuarter,
            $pYear,
            $branchCode,
            $channelCol,
            $channelMode,
            $hotelName,
            $pickupZone,
            $roomNo,
            $natCode,
            $pickupTime,
            $tripName,
            $afterSnap['unified_trip_code'],
            $prodCat,
            $adults,
            $children,
            $infants,
            $totalPax,
            $snorkPax,
            $intro1Pax,
            $intro2Pax,
            $divesPax,
            $guestName,
            $guestPhone,
            $salesRepLabel,
            $sellerType,
            $sellerUsername,
            $arClientCode,
            $clientAgency,
            $apSupCode,
            $supPendingFlag,
            $executor,
            $vesselCode,
            $restEgp,
            $restUsd,
            $restEur,
            $restGbp,
            $restEquivEgp,
            $restAmountOut,
            $restCurrOut,
            $restCollector,
            $restBySupCode,
            $restCutSupEgp,
            $depAmountOut,
            $depCurrOut,
            $depositEgp,
            $depMethod,
            $depEvidRef,
            $newTotalEgp,
            $newTotalEgp,
            $newCostEgp,
            $newCostEgp,
            $newProfitEgp,
            $newCommEgp,
            $commType,
            $commStatus,
            $safariJson,
            $attrJsonFinal,
            $notes,
            $sectionBanner,
            $bookState,
            $bookState,
            $bookState,
            $canBePaidFull ? 'COMPLETED_SETTLED' : 'OPS_CONFIRMED',
            $bookState,
            (int) ($row['total_pax'] ?? 0),
            $isUncancelling ? '1' : '0',
            $payStatus,
            1,
            $modSummary,
            $resId,
        ]);

        if ($tripChanged) {
            $pdo->prepare("UPDATE reservations_fact SET manual_category_key = '' WHERE id = ?")->execute([$resId]);
        }

        $changeType = ($bookState === 'CANCELLED' && strtoupper((string) $row['booking_state']) !== 'CANCELLED')
            ? 'FULL_EDIT_CANCELLED'
            : 'FULL_RESERVATION_EDIT';
        $deltaEgp = round($newTotalEgp - $prevTotalEgp, 2);

        $pdo->prepare(
            'INSERT INTO voucher_change_audit_log
             (created_at, voucher_no, trip_date, period_month, seller_username, changed_by_username, changed_by_role,
              change_type, prev_adults, prev_children, prev_infants, new_adults, new_children, new_infants,
              prev_total_egp, new_total_egp, delta_total_egp, extra_collected_egp, prev_comm_egp, new_comm_egp,
              reason_notes, reservation_id, changed_fields_csv, before_json, after_json, diff_json)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            gmdate('Y-m-d\TH:i:s\Z'),
            $newVo,
            $tripDate,
            $pMonth,
            $sellerUsername,
            $actor,
            $actorRole,
            $changeType,
            (int) $row['adults'],
            (int) $row['children'],
            (int) $row['infants'],
            $adults,
            $children,
            $infants,
            $prevTotalEgp,
            $newTotalEgp,
            $deltaEgp,
            $prevCommEgp,
            $newCommEgp,
            $reason !== '' ? $reason : ($diffShortParts ? implode('; ', array_slice($diffShortParts, 0, 6)) : 'Full reservation update'),
            $resId,
            $changedCsv,
            json_encode($beforeSnap, JSON_UNESCAPED_UNICODE) ?: '{}',
            json_encode($afterSnap, JSON_UNESCAPED_UNICODE) ?: '{}',
            json_encode($diffs, JSON_UNESCAPED_UNICODE) ?: '{}',
        ]);
        $auditLogId = (int) $pdo->lastInsertId();

        $diffHeadline = $diffShortParts ? implode(' • ', array_slice($diffShortParts, 0, 4)) : 'Details updated';
        $titleEn      = "✏️ Reservation Edited: #{$newVo} ({$tripName})";
        $titleAr      = "✏️ تعديل حجز رقم #{$newVo} ({$tripName})";
        $bodyEn       = "Edited by @{$actor} ({$actorRole}) for {$tripDate} — {$diffHeadline}" . ($reason !== '' ? " | Note: {$reason}" : '');
        $bodyAr       = "تم التعديل بواسطة @{$actor} ({$actorRole}) لتاريخ {$tripDate} — {$diffHeadline}" . ($reason !== '' ? " | السبب: {$reason}" : '');

        foreach ([
            'ROLE:OWNER_ADMIN',
            'ROLE:GENERAL_MANAGER',
            'ROLE:CHIEF_ACCOUNTANT',
            'ROLE:ACCOUNTING_MANAGER',
            'ROLE:OPERATIONS_MANAGER',
        ] as $roleRecip) {
            sc_erp_push_notification($pdo, $roleRecip, 'RESERVATION_EDITED', $newVo, $titleEn, $titleAr, $bodyEn, $bodyAr);
        }

        $oldSeller = trim((string) ($row['seller_username'] ?? ''));
        foreach (array_unique(array_filter([$oldSeller, $sellerUsername])) as $sUser) {
            if (strtolower($sUser) !== 'website.online' && strtolower($sUser) !== strtolower($actor)) {
                sc_erp_push_notification($pdo, $sUser, 'VOUCHER_MODIFIED', $newVo, $titleEn, $titleAr, $bodyEn, $bodyAr);
            }
        }

        sc_erp_audit($pdo, $actor, $actorRole, 'UPDATE_RESERVATION_FULL', 'reservations_fact', $newVo, [
            'reservation_id' => $resId,
            'audit_log_id'   => $auditLogId,
            'changed_fields' => array_keys($diffs),
            'reason'         => $reason,
        ]);

        if (function_exists('sc_erp_sync_guest_account_on_voucher_change')) {
            $updSt = $pdo->prepare('SELECT * FROM reservations_fact WHERE id = ? LIMIT 1');
            $updSt->execute([$resId]);
            $updRow = $updSt->fetch();
            if ($updRow) {
                sc_erp_sync_guest_account_on_voucher_change($pdo, $updRow, $bookState);
            }
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    $fSt = $pdo->prepare('SELECT * FROM reservations_fact WHERE id = ? LIMIT 1');
    $fSt->execute([$resId]);
    $finalRow = $fSt->fetch() ?: [];
    if ($finalRow) {
        $finalRow = sc_erp_format_sheet_row($finalRow, gmdate('Y-m-d'));
        $finalRow = sc_erp_scrub_financials_for_role($finalRow, $canSeeCost, $deskOnly);
    }

    $publicDiffs = $diffs;
    if (!$canSeeCost) {
        unset($publicDiffs['supplier_cost_egp']);
    }
    if ($deskOnly) {
        unset($publicDiffs['booked_total_egp'], $publicDiffs['deposit_amount'], $publicDiffs['deposit_currency'], $publicDiffs['deposit_egp_equiv']);
    }

    return [
        'reservation_id' => $resId,
        'voucher_no'     => $newVo,
        'audit_log_id'   => $auditLogId,
        'no_changes'     => false,
        'changes_count'  => count($publicDiffs),
        'changed_fields' => array_keys($publicDiffs),
        'diffs'          => $publicDiffs,
        'reservation'    => $finalRow,
    ];
}

/**
 * Build searchable Reservation Change Audit Registry (`reservation_change_history`).
 *
 * @param array<string,mixed> $filters
 * @param array<string,mixed> $user
 * @param list<string>        $perms
 * @return array<string,mixed>
 */
function sc_erp_build_reservation_change_history(PDO $pdo, array $filters, array $user, array $perms = []): array
{
    sc_erp_ensure_v320_schema($pdo);

    $canSeeCost   = sc_erp_can_view_trip_costs($user, $perms);
    $deskOnly     = sc_erp_is_reservation_or_operation_desk_only($user, $perms);
    $canSeeOnline = sc_erp_can_view_online_seller_revenues($user, $perms);
    $role         = strtoupper((string) ($user['role_code'] ?? ''));

    $where  = ['1=1'];
    $params = [];

    if ($role === 'SALES_REP') {
        $where[]  = 'LOWER(seller_username) = LOWER(?)';
        $params[] = (string) ($user['username'] ?? '');
    }
    if (!$canSeeOnline) {
        $where[] = "LOWER(COALESCE(seller_username, '')) != 'website.online'";
        $where[] = "UPPER(COALESCE(voucher_no, '')) NOT LIKE 'WEB-%'";
    }

    $voFilter = trim((string) ($filters['voucher_no'] ?? ''));
    if ($voFilter !== '') {
        $where[]  = 'UPPER(voucher_no) = UPPER(?)';
        $params[] = $voFilter;
    }
    $resIdFilter = (int) ($filters['reservation_id'] ?? 0);
    if ($resIdFilter > 0) {
        $where[]  = '(reservation_id = ? OR UPPER(voucher_no) = (SELECT UPPER(voucher_no) FROM reservations_fact WHERE id = ? LIMIT 1))';
        $params[] = $resIdFilter;
        $params[] = $resIdFilter;
    }
    $dateFrom = trim((string) ($filters['date_from'] ?? ''));
    if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
        $where[]  = '(trip_date >= ? OR SUBSTR(created_at, 1, 10) >= ?)';
        $params[] = $dateFrom;
        $params[] = $dateFrom;
    }
    $dateTo = trim((string) ($filters['date_to'] ?? ''));
    if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
        $where[]  = '(trip_date <= ? OR SUBSTR(created_at, 1, 10) <= ?)';
        $params[] = $dateTo;
        $params[] = $dateTo;
    }
    $changedBy = trim((string) ($filters['changed_by'] ?? ''));
    if ($changedBy !== '' && strtoupper($changedBy) !== 'ALL') {
        $where[]  = 'LOWER(changed_by_username) = LOWER(?)';
        $params[] = $changedBy;
    }
    $q = trim((string) ($filters['q'] ?? ''));
    if ($q !== '') {
        $like = '%' . $q . '%';
        $where[]  = '(voucher_no LIKE ? OR reason_notes LIKE ? OR changed_by_username LIKE ? OR changed_fields_csv LIKE ? OR diff_json LIKE ?)';
        array_push($params, $like, $like, $like, $like, $like);
    }

    $limit   = max(1, min(500, (int) ($filters['limit'] ?? 150)));
    $sql     = 'SELECT * FROM voucher_change_audit_log WHERE ' . implode(' AND ', $where) . ' ORDER BY id DESC LIMIT ' . $limit;
    $st      = $pdo->prepare($sql);
    $st->execute($params);
    $rawRows = $st->fetchAll();

    $items = [];
    foreach ($rawRows as $r) {
        $diffs = json_decode((string) ($r['diff_json'] ?? '{}'), true);
        if (!is_array($diffs)) {
            $diffs = [];
        }
        if (!$diffs) {
            if ((int) $r['prev_adults'] !== (int) $r['new_adults']) {
                $diffs['adults'] = ['before' => (int) $r['prev_adults'], 'after' => (int) $r['new_adults']];
            }
            if ((int) $r['prev_children'] !== (int) $r['new_children']) {
                $diffs['children'] = ['before' => (int) $r['prev_children'], 'after' => (int) $r['new_children']];
            }
            if ((int) $r['prev_infants'] !== (int) $r['new_infants']) {
                $diffs['infants'] = ['before' => (int) $r['prev_infants'], 'after' => (int) $r['new_infants']];
            }
            if (abs((float) $r['delta_total_egp']) > 0.01) {
                $diffs['booked_total_egp'] = ['before' => (float) $r['prev_total_egp'], 'after' => (float) $r['new_total_egp']];
            }
        }
        if (!$canSeeCost) {
            unset(
                $diffs['supplier_cost_egp'],
                $diffs['estimated_cogs_egp'],
                $diffs['estimated_profit_egp'],
                $diffs['rest_cut_from_supplier_egp'],
                $diffs['trip_attributes_json'],
                $diffs['safari_breakdown_json'],
                $diffs['excursion_items_json']
            );
        }
        if ($deskOnly) {
            unset(
                $diffs['booked_total_egp'],
                $diffs['list_total_egp'],
                $diffs['estimated_revenue_egp'],
                $diffs['adult_unit_eur'],
                $diffs['child_unit_eur'],
                $diffs['deposit_amount'],
                $diffs['deposit_currency'],
                $diffs['deposit_egp_equiv'],
                $diffs['deposit_payment_method'],
                $diffs['deposit_evidence_ref'],
                $diffs['b2b_direct_collected_egp'],
                $diffs['seller_commission_egp']
            );
            $r['prev_total_egp']  = 0.0;
            $r['new_total_egp']   = 0.0;
            $r['delta_total_egp'] = 0.0;
            $r['prev_comm_egp']   = 0.0;
            $r['new_comm_egp']    = 0.0;
        }
        $items[] = [
            'id'                  => (int) $r['id'],
            'created_at'          => (string) $r['created_at'],
            'reservation_id'      => (int) ($r['reservation_id'] ?? 0),
            'voucher_no'          => (string) $r['voucher_no'],
            'trip_date'           => (string) $r['trip_date'],
            'period_month'        => (string) $r['period_month'],
            'seller_username'     => (string) $r['seller_username'],
            'changed_by_username' => (string) $r['changed_by_username'],
            'changed_by_role'     => (string) $r['changed_by_role'],
            'change_type'         => (string) $r['change_type'],
            'changed_fields'      => array_keys($diffs),
            'diffs'               => $diffs,
            'prev_pax'            => (int) $r['prev_adults'] + (int) $r['prev_children'] + (int) $r['prev_infants'],
            'new_pax'             => (int) $r['new_adults'] + (int) $r['new_children'] + (int) $r['new_infants'],
            'prev_total_egp'      => round((float) $r['prev_total_egp'], 2),
            'new_total_egp'       => round((float) $r['new_total_egp'], 2),
            'delta_total_egp'     => round((float) $r['delta_total_egp'], 2),
            'reason_notes'        => (string) $r['reason_notes'],
        ];
    }

    $editors = [];
    try {
        $editors = array_column(
            $pdo->query('SELECT DISTINCT changed_by_username FROM voucher_change_audit_log WHERE changed_by_username != "" ORDER BY changed_by_username ASC')->fetchAll(),
            'changed_by_username'
        );
    } catch (Throwable $e) {}

    return [
        'total_changes' => count($items),
        'editors'       => $editors,
        'items'         => $items,
    ];
}

/**
 * Build Per-Seller Dedicated Period Ledger (`seller_period_ledger`) — v3.20.
 *
 * Strictly enforces RBAC:
 * - `SALES_REP` can ONLY inspect their own ledger (`FORBIDDEN` -> HTTP 403 on any other seller, zero `supplier_cost_egp`).
 * - Reservation/Operation/Technical Manager/Guest roles are denied (`FORBIDDEN` -> HTTP 403).
 * - Owners, GM, Chief Accountant, Accounting Manager, Branch Accountant, Cashier can inspect any active seller.
 *
 * @param array<string,mixed> $filters
 * @param array<string,mixed> $viewerUser
 * @param list<string>        $viewerPerms
 * @return array<string,mixed>
 */
function sc_erp_build_seller_period_ledger(PDO $pdo, array $filters, array $viewerUser, array $viewerPerms = []): array
{
    sc_erp_ensure_v320_schema($pdo);

    $viewerRole   = strtoupper(trim((string) ($viewerUser['role_code'] ?? '')));
    $viewerUserNm = strtolower(trim((string) ($viewerUser['username'] ?? '')));
    $deskOnly     = sc_erp_is_reservation_or_operation_desk_only($viewerUser, $viewerPerms);
    $canSeeCost   = sc_erp_can_view_trip_costs($viewerUser, $viewerPerms);

    if ($deskOnly || in_array($viewerRole, ['RESERVATION_AGENT', 'OPERATION_AGENT', 'OPERATIONS_MANAGER', 'TECHNICAL_MANAGER', 'GUEST_CUSTOMER'], true)) {
        throw new RuntimeException('FORBIDDEN: Reservation & Operation accounts do not have permission to view Seller Commission Ledgers.');
    }

    $reqSeller = trim((string) ($filters['seller_username'] ?? $filters['seller'] ?? ''));
    if ($viewerRole === 'SALES_REP') {
        if ($reqSeller !== '' && strtolower($reqSeller) !== $viewerUserNm) {
            $resCheck = sc_erp_resolve_seller($pdo, $reqSeller);
            if (!$resCheck || strtolower((string) $resCheck['username']) !== $viewerUserNm) {
                throw new RuntimeException('FORBIDDEN: Sellers can only view their own dedicated Seller Ledger.');
            }
        }
        $reqSeller = $viewerUserNm;
    }

    $seller = $reqSeller !== '' ? sc_erp_resolve_seller($pdo, $reqSeller) : null;
    if (!$seller && $reqSeller !== '') {
        $uSt = $pdo->prepare("SELECT * FROM users WHERE role_code = 'SALES_REP' AND (LOWER(username) = LOWER(?) OR UPPER(rep_scope) = UPPER(?)) LIMIT 1");
        $uSt->execute([$reqSeller, $reqSeller]);
        $seller = $uSt->fetch() ?: null;
    }
    if (!$seller && $reqSeller === '') {
        $firstSt = $pdo->query("SELECT * FROM users WHERE role_code = 'SALES_REP' AND is_active = 1 ORDER BY rep_scope ASC LIMIT 1");
        $seller  = $firstSt ? ($firstSt->fetch() ?: null) : null;
    }
    if (!$seller) {
        throw new InvalidArgumentException('Verified internal seller not found.');
    }

    $selUsername = strtolower((string) $seller['username']);
    $repScope    = strtoupper(trim((string) ($seller['rep_scope'] ?? '')));

    $periodMonth = trim((string) ($filters['month'] ?? $filters['period_month'] ?? ''));
    $dateFrom    = trim((string) ($filters['date_from'] ?? ''));
    $dateTo      = trim((string) ($filters['date_to'] ?? ''));

    if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom) && $dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
        $rangeMode = 'CUSTOM_RANGE';
    } elseif ($periodMonth !== '' && strtoupper($periodMonth) !== 'ALL' && preg_match('/^\d{4}-\d{2}$/', $periodMonth)) {
        $rangeMode = 'MONTH';
        $dateFrom  = $periodMonth . '-01';
        $dateTo    = $periodMonth . '-31';
    } else {
        $rangeMode   = 'ALL';
        $periodMonth = 'ALL';
        $dateFrom    = '';
        $dateTo      = '';
    }

    $resWhere  = ['(LOWER(r.seller_username) = ? OR (COALESCE(r.seller_username, "") = "" AND UPPER(TRIM(r.sales_rep)) = ?))'];
    $resParams = [$selUsername, $repScope !== '' ? $repScope : '__NONE__'];

    if ($dateFrom !== '') {
        $resWhere[]  = 'r.trip_date >= ?';
        $resParams[] = $dateFrom;
    }
    if ($dateTo !== '') {
        $resWhere[]  = 'r.trip_date <= ?';
        $resParams[] = $dateTo;
    }

    $resSql  = 'SELECT r.* FROM reservations_fact r WHERE ' . implode(' AND ', $resWhere) . ' ORDER BY r.trip_date DESC, r.id DESC';
    $rSt     = $pdo->prepare($resSql);
    $rSt->execute($resParams);
    $resRows = $rSt->fetchAll();

    $commWhere  = ['LOWER(seller_username) = ?'];
    $commParams = [$selUsername];
    if ($dateFrom !== '') {
        $commWhere[]  = 'tx_date >= ?';
        $commParams[] = $dateFrom;
    }
    if ($dateTo !== '') {
        $commWhere[]  = 'tx_date <= ?';
        $commParams[] = $dateTo;
    }
    $cSt      = $pdo->prepare('SELECT * FROM seller_commissions_ledger WHERE ' . implode(' AND ', $commWhere) . ' ORDER BY tx_date DESC, id DESC');
    $cSt->execute($commParams);
    $commRows = $cSt->fetchAll();

    $commByVoucher = [];
    foreach ($commRows as $cr) {
        $vn = strtoupper(trim((string) ($cr['voucher_no'] ?? '')));
        if ($vn !== '') {
            if (!isset($commByVoucher[$vn])) {
                $commByVoucher[$vn] = [];
            }
            $commByVoucher[$vn][] = $cr;
        }
    }

    $vouchersOut      = [];
    $tripsAgg         = [];
    $seenVoucherNos   = [];
    $activeVouCount   = 0;
    $executedVouCount = 0;
    $cancelledCount   = 0;
    $totalAdults      = 0;
    $totalChildren    = 0;
    $totalInfants     = 0;
    $totalGrossEgp    = 0.0;
    $totalRestDueEgp  = 0.0;
    $commInsheetEgp   = 0.0;
    $commOutsideEgp   = 0.0;
    $commQrEgp        = 0.0;
    $totalCommEgp     = 0.0;

    $insheetRate = (float) ($seller['default_comm_insheet_pct'] ?? 0.10) ?: 0.10;
    $outsideRate = (float) ($seller['default_comm_outside_pct'] ?? 0.25) ?: 0.25;

    foreach ($resRows as $r) {
        $bState = strtoupper((string) ($r['booking_state'] ?? 'EXECUTED'));
        $voNo   = trim((string) ($r['voucher_no'] ?? ''));
        $voKey  = $voNo !== '' ? strtoupper($voNo) : ('ID#' . $r['id']);

        if (str_starts_with($bState, 'CANCEL')) {
            $cancelledCount++;
        } else {
            $activeVouCount++;
            $seenVoucherNos[$voKey] = true;
            if ($bState === 'EXECUTED') {
                $executedVouCount++;
            }
        }

        $ad  = (int) ($r['adults'] ?? 0);
        $ch  = (int) ($r['children'] ?? 0);
        $inf = (int) ($r['infants'] ?? 0);
        $pax = $ad + $ch + $inf;

        $grossEgp = round((float) (($r['booked_total_egp'] ?? 0) > 0 ? $r['booked_total_egp'] : ($r['estimated_revenue_egp'] ?? 0)), 2);
        $costEgp  = round((float) (($r['supplier_cost_egp'] ?? 0) > 0 ? $r['supplier_cost_egp'] : ($r['estimated_cogs_egp'] ?? 0)), 2);
        $restEgp  = round((float) ($r['rest_egp_equiv'] ?? 0), 2);

        $commEgp  = 0.0;
        $commType = (string) ($r['commission_type'] ?? 'INSHEET_10');
        $commRate = $insheetRate;
        if (isset($commByVoucher[strtoupper($voNo)])) {
            foreach ($commByVoucher[strtoupper($voNo)] as $cr) {
                if (!str_starts_with(strtoupper((string) ($cr['status'] ?? '')), 'VOID')) {
                    $commEgp  += (float) ($cr['commission_egp'] ?? 0);
                    $commType  = (string) ($cr['commission_type'] ?: $commType);
                    $commRate  = (float) ($cr['commission_rate'] ?: $commRate);
                }
            }
            $commEgp = round($commEgp, 2);
        } elseif ((float) ($r['seller_commission_egp'] ?? 0) > 0 && !str_starts_with($bState, 'CANCEL')) {
            $commEgp = round((float) $r['seller_commission_egp'], 2);
        } elseif (!str_starts_with($bState, 'CANCEL') && $grossEgp > 0) {
            $secUp = strtoupper((string) ($r['section_banner'] ?? ''));
            if (str_contains($secUp, 'OUT SIDE') || str_contains(strtoupper($voNo), 'OS-')) {
                $commType = 'OUTSIDE_25';
                $commRate = $outsideRate;
                $commEgp  = round(max(0.0, $grossEgp - $costEgp) * $outsideRate, 2);
            } else {
                $commType = 'INSHEET_10';
                $commRate = $insheetRate;
                $commEgp  = round($grossEgp * $insheetRate, 2);
            }
        }

        if (!str_starts_with($bState, 'CANCEL')) {
            $totalAdults     += $ad;
            $totalChildren   += $ch;
            $totalInfants    += $inf;
            $totalGrossEgp   += $grossEgp;
            $totalRestDueEgp += $restEgp;
            $totalCommEgp    += $commEgp;
            if (str_contains(strtoupper($commType), 'OUT')) {
                $commOutsideEgp += $commEgp;
            } elseif (str_contains(strtoupper($commType), 'QR')) {
                $commQrEgp += $commEgp;
            } else {
                $commInsheetEgp += $commEgp;
            }
        }

        $englishTrip = sc_erp_normalize_english_trip_title((string) ($r['unified_trip_code'] ?? ''), (string) ($r['trip_name'] ?? 'Trip'));
        $fam         = sc_erp_classify_trip_to_main_family((string) ($r['unified_trip_code'] ?? ''), $englishTrip);
        $mainGroup   = (string) ($fam['main_trip_name_en'] ?: $englishTrip);

        if (!str_starts_with($bState, 'CANCEL')) {
            if (!isset($tripsAgg[$mainGroup])) {
                $tripsAgg[$mainGroup] = [
                    'main_trip_name_en' => $mainGroup,
                    'vouchers_count'    => 0,
                    'adults'            => 0,
                    'children'          => 0,
                    'total_pax'         => 0,
                    'gross_sales_egp'   => 0.0,
                    'commission_egp'    => 0.0,
                ];
            }
            $tripsAgg[$mainGroup]['vouchers_count']++;
            $tripsAgg[$mainGroup]['adults']          += $ad;
            $tripsAgg[$mainGroup]['children']        += $ch;
            $tripsAgg[$mainGroup]['total_pax']       += $pax;
            $tripsAgg[$mainGroup]['gross_sales_egp']  = round($tripsAgg[$mainGroup]['gross_sales_egp'] + $grossEgp, 2);
            $tripsAgg[$mainGroup]['commission_egp']   = round($tripsAgg[$mainGroup]['commission_egp'] + $commEgp, 2);
        }

        $vItem = [
            'reservation_id'  => (int) $r['id'],
            'voucher_no'      => $voNo,
            'trip_date'       => (string) $r['trip_date'],
            'trip_name_en'    => $englishTrip,
            'raw_trip_name'   => (string) ($r['trip_name'] ?: $englishTrip),
            'main_trip_en'    => $mainGroup,
            'hotel_name'      => (string) $r['hotel_name'],
            'room_no'         => (string) $r['room_no'],
            'guest_name'      => (string) $r['divers_names'],
            'nationality'     => (string) $r['nationality'],
            'adults'          => $ad,
            'children'        => $ch,
            'infants'         => $inf,
            'total_pax'       => $pax,
            'executor'        => (string) $r['executor'],
            'gross_sales_egp' => $grossEgp,
            'rest_due_egp'    => $restEgp,
            'commission_type' => $commType,
            'commission_rate' => $commRate,
            'commission_egp'  => $commEgp,
            'booking_state'   => $bState,
            'payment_status'  => (string) ($r['payment_status'] ?? 'SETTLED'),
        ];
        if ($canSeeCost) {
            $vItem['supplier_cost_egp'] = $costEgp;
        }
        $vouchersOut[] = $vItem;
    }

    $matchedVosUpper = array_fill_keys(array_map(static fn(array $v): string => strtoupper((string) $v['voucher_no']), $vouchersOut), true);
    foreach ($commRows as $cr) {
        $vn   = strtoupper(trim((string) ($cr['voucher_no'] ?? '')));
        $stUp = strtoupper((string) ($cr['status'] ?? ''));
        if (str_starts_with($stUp, 'VOID') || ($vn !== '' && isset($matchedVosUpper[$vn]))) {
            continue;
        }
        $cAmt  = round((float) ($cr['commission_egp'] ?? 0), 2);
        $gAmt  = round((float) ($cr['gross_amount_egp'] ?? 0), 2);
        $cType = (string) ($cr['commission_type'] ?? 'INSHEET_10');
        $pax   = (int) ($cr['pax'] ?? 1);
        $pName = sc_erp_normalize_english_trip_title('', (string) ($cr['product_name'] ?? 'Trip'));

        $activeVouCount++;
        if ($vn !== '') {
            $seenVoucherNos[$vn] = true;
        }
        $totalAdults   += $pax;
        $totalGrossEgp += $gAmt;
        $totalCommEgp  += $cAmt;
        if (str_contains(strtoupper($cType), 'OUT')) {
            $commOutsideEgp += $cAmt;
        } elseif (str_contains(strtoupper($cType), 'QR')) {
            $commQrEgp += $cAmt;
        } else {
            $commInsheetEgp += $cAmt;
        }

        if (!isset($tripsAgg[$pName])) {
            $tripsAgg[$pName] = [
                'main_trip_name_en' => $pName,
                'vouchers_count'    => 0,
                'adults'            => 0,
                'children'          => 0,
                'total_pax'         => 0,
                'gross_sales_egp'   => 0.0,
                'commission_egp'    => 0.0,
            ];
        }
        $tripsAgg[$pName]['vouchers_count']++;
        $tripsAgg[$pName]['adults']          += $pax;
        $tripsAgg[$pName]['total_pax']       += $pax;
        $tripsAgg[$pName]['gross_sales_egp']  = round($tripsAgg[$pName]['gross_sales_egp'] + $gAmt, 2);
        $tripsAgg[$pName]['commission_egp']   = round($tripsAgg[$pName]['commission_egp'] + $cAmt, 2);

        $vouchersOut[] = [
            'reservation_id'  => 0,
            'voucher_no'      => (string) ($cr['voucher_no'] ?: ('COMM-' . $cr['id'])),
            'trip_date'       => (string) $cr['tx_date'],
            'trip_name_en'    => $pName,
            'raw_trip_name'   => (string) ($cr['product_name'] ?: $pName),
            'main_trip_en'    => $pName,
            'hotel_name'      => '',
            'room_no'         => '',
            'guest_name'      => (string) ($cr['guest_name'] ?? 'Guest'),
            'nationality'     => '',
            'adults'          => $pax,
            'children'        => 0,
            'infants'         => 0,
            'total_pax'       => $pax,
            'executor'        => '',
            'gross_sales_egp' => $gAmt,
            'rest_due_egp'    => 0.0,
            'commission_type' => $cType,
            'commission_rate' => (float) ($cr['commission_rate'] ?? $insheetRate),
            'commission_egp'  => $cAmt,
            'booking_state'   => $stUp ?: 'EARNED',
            'payment_status'  => 'SETTLED',
        ];
    }

    $advWhere  = ['LOWER(seller_username) = ?'];
    $advParams = [$selUsername];
    if ($dateFrom !== '') {
        $advWhere[]  = 'tx_date >= ?';
        $advParams[] = $dateFrom;
    }
    if ($dateTo !== '') {
        $advWhere[]  = 'tx_date <= ?';
        $advParams[] = $dateTo;
    }
    $advRows          = [];
    $totalAdvancesEgp = 0.0;
    try {
        $aSt = $pdo->prepare('SELECT id, tx_date, period_month, amount_egp, payment_method, reference_no, notes, approved_by FROM seller_commission_advances WHERE ' . implode(' AND ', $advWhere) . ' ORDER BY tx_date DESC, id DESC');
        $aSt->execute($advParams);
        $advRows = $aSt->fetchAll();
        foreach ($advRows as $ar) {
            $totalAdvancesEgp += (float) ($ar['amount_egp'] ?? 0);
        }
    } catch (Throwable $e) {}

    usort($tripsAgg, static fn(array $a, array $b): int => ($b['vouchers_count'] <=> $a['vouchers_count']) ?: strcmp($a['main_trip_name_en'], $b['main_trip_name_en']));

    $totalGrossEgp    = round($totalGrossEgp, 2);
    $totalCommEgp     = round($totalCommEgp, 2);
    $totalAdvancesEgp = round($totalAdvancesEgp, 2);
    $netPayableEgp    = round($totalCommEgp - $totalAdvancesEgp, 2);

    $sellersList = [];
    if ($viewerRole !== 'SALES_REP') {
        $sellersList = sc_erp_get_sellers_directory($pdo);
    }

    return [
        'seller' => [
            'username'        => (string) $seller['username'],
            'rep_scope'       => (string) ($seller['rep_scope'] ?: $seller['username']),
            'display_name_en' => (string) $seller['display_name_en'],
            'display_name_ar' => (string) ($seller['display_name_ar'] ?: $seller['display_name_en']),
            'branch_scope'    => (string) ($seller['branch_scope'] ?: 'CYRENE'),
            'referral_code'   => (string) ($seller['referral_code'] ?? ''),
            'insheet_rate'    => $insheetRate,
            'outside_rate'    => $outsideRate,
        ],
        'period' => [
            'mode'         => $rangeMode,
            'period_month' => $periodMonth ?: 'ALL',
            'date_from'    => $dateFrom,
            'date_to'      => $dateTo,
        ],
        'summary' => [
            'vouchers_count'           => $activeVouCount,
            'unique_vouchers_count'    => count($seenVoucherNos) ?: $activeVouCount,
            'executed_vouchers_count'  => $executedVouCount,
            'cancelled_vouchers_count' => $cancelledCount,
            'adults'                   => $totalAdults,
            'children'                 => $totalChildren,
            'infants'                  => $totalInfants,
            'total_pax'                => $totalAdults + $totalChildren + $totalInfants,
            'gross_sales_egp'          => $totalGrossEgp,
            'rest_to_collect_egp'      => round($totalRestDueEgp, 2),
            'comm_insheet_10_egp'      => round($commInsheetEgp, 2),
            'comm_outside_25_egp'      => round($commOutsideEgp, 2),
            'comm_website_qr_10_egp'   => round($commQrEgp, 2),
            'total_commission_egp'     => $totalCommEgp,
            'advances_paid_egp'        => $totalAdvancesEgp,
            'net_commission_due_egp'   => $netPayableEgp,
        ],
        'trips_breakdown'   => array_values($tripsAgg),
        'vouchers'          => $vouchersOut,
        'advances'          => $advRows,
        'available_sellers' => $sellersList,
    ];
}

/**
 * Return selectable targets for "Move Row to Group" across Trip Category, Supplier, Executor, and Daily Sheet Section.
 *
 * @return array{categories:list<array<string,mixed>>, suppliers:list<array<string,mixed>>, executors:list<array<string,mixed>>, sections:list<array<string,mixed>>}
 */
function sc_erp_get_reservation_group_targets_catalog(PDO $pdo): array
{
    $cats = function_exists('sc_erp_get_trip_categories_catalog')
        ? array_values(sc_erp_get_trip_categories_catalog())
        : [];

    $overheadSups = ['AP_HOTEL_RENT', 'AP_SUPERMARKET', 'AP_HIACE_RENT', 'AP_PADI', 'AP_HANY_KHADR', 'AP_EL_ARAYSHI', 'AP_S_C_H_S'];
    $sups = [];
    try {
        $st = $pdo->query("SELECT supplier_code, name_en, name_ar, sheet_tab_name, verification_status FROM suppliers_directory WHERE COALESCE(is_active, 1) = 1 AND UPPER(COALESCE(verification_status, 'VERIFIED')) != 'REJECTED' ORDER BY CASE WHEN supplier_code = 'SEA_COLLEGE' THEN 0 ELSE 1 END, supplier_code ASC");
        foreach (($st ? $st->fetchAll() : []) as $sr) {
            $cd = strtoupper(trim((string) ($sr['supplier_code'] ?? '')));
            if ($cd === '' || in_array($cd, $overheadSups, true)) {
                continue;
            }
            $meta = function_exists('sc_erp_resolve_row_supplier_meta')
                ? sc_erp_resolve_row_supplier_meta(['ap_supplier_code' => $cd], [
                    $cd => [
                        'code'    => $cd,
                        'name_en' => (string) ($sr['name_en'] ?? $cd),
                        'name_ar' => (string) ($sr['name_ar'] ?? ($sr['name_en'] ?? $cd)),
                        'tab'     => trim((string) ($sr['sheet_tab_name'] ?? '')),
                    ],
                ])
                : ['key' => $cd, 'icon' => '🏢', 'label_en' => (string) ($sr['name_en'] ?? $cd), 'label_ar' => (string) ($sr['name_ar'] ?? $cd)];
            $sups[] = [
                'key'      => $cd,
                'icon'     => $meta['icon'],
                'label_en' => $meta['label_en'],
                'label_ar' => $meta['label_ar'],
            ];
        }
    } catch (Throwable $e) {}

    $execSeen = [];
    $execs    = [];
    $pushExec = static function (string $raw, string $type = '') use (&$execSeen, &$execs): void {
        $ck = function_exists('sc_erp_canonicalize_executor_key')
            ? sc_erp_canonicalize_executor_key($raw)
            : strtoupper(trim($raw));
        if ($ck === '' || isset($execSeen[$ck])) {
            return;
        }
        $execSeen[$ck] = true;
        $execs[] = [
            'key'      => $ck,
            'icon'     => '🛥️',
            'label_en' => $ck === 'UNASSIGNED' ? 'Unassigned / Pending Dispatch' : $ck,
            'label_ar' => $ck === 'UNASSIGNED' ? 'بانتظار التوزيع (بدون منفذ)' : $ck,
            'type'     => $type,
        ];
    };
    try {
        $est = $pdo->query('SELECT display_name, executor_type FROM executors_directory WHERE COALESCE(is_active, 1) = 1 ORDER BY id ASC');
        foreach (($est ? $est->fetchAll() : []) as $er) {
            $pushExec((string) ($er['display_name'] ?? ''), (string) ($er['executor_type'] ?? ''));
        }
        $rst = $pdo->query("SELECT DISTINCT executor FROM reservations_fact WHERE TRIM(COALESCE(executor, '')) != '' ORDER BY executor ASC LIMIT 80");
        foreach (($rst ? $rst->fetchAll() : []) as $rr) {
            $pushExec((string) ($rr['executor'] ?? ''), 'HISTORICAL');
        }
    } catch (Throwable $e) {}
    $pushExec('UNASSIGNED', 'UNASSIGNED');

    $secs = function_exists('sc_erp_get_sheet_sections_catalog')
        ? array_values(sc_erp_get_sheet_sections_catalog())
        : [];

    return [
        'categories' => $cats,
        'suppliers'  => $sups,
        'executors'  => $execs,
        'sections'   => $secs,
    ];
}

/**
 * Move a reservation row up/down (reordering `sheet_sort_order`) and/or reassign it into a target
 * Trip Category, Supplier, Executor, or Daily Sheet Section with full audit logging.
 *
 * @param array<string, mixed> $in
 * @param array<string, mixed> $actorUser
 * @param list<string>         $actorPerms
 * @return array<string, mixed>
 */
function sc_erp_move_or_reorder_reservation_sheet_row(PDO $pdo, array $in, array $actorUser, array $actorPerms = []): array
{
    sc_erp_ensure_v320_schema($pdo);

    $resId = (int) ($in['reservation_id'] ?? $in['id'] ?? 0);
    if ($resId <= 0) {
        throw new InvalidArgumentException('Valid reservation_id is required.');
    }

    [$scopeSql, $scopeParams] = function_exists('sc_erp_reservations_role_scope_sql')
        ? sc_erp_reservations_role_scope_sql($actorUser, $actorPerms)
        : ['1=1', []];
    $st = $pdo->prepare("SELECT * FROM reservations_fact WHERE id = ? AND ({$scopeSql}) LIMIT 1");
    $st->execute(array_merge([$resId], $scopeParams));
    $row = $st->fetch();
    if (!$row) {
        throw new RuntimeException('Reservation not found or outside your authorized scope.');
    }

    $groupMode  = strtolower(trim((string) ($in['group_mode'] ?? 'date')));
    $targetKey  = trim((string) ($in['target_group_key'] ?? ''));
    $position   = strtolower(trim((string) ($in['position'] ?? 'custom')));
    $orderedRaw = isset($in['ordered_row_ids']) && is_array($in['ordered_row_ids']) ? $in['ordered_row_ids'] : [];
    $orderedIds = [];
    foreach ($orderedRaw as $oid) {
        $iv = (int) $oid;
        if ($iv > 0 && !in_array($iv, $orderedIds, true)) {
            $orderedIds[] = $iv;
        }
    }

    $updates    = [];
    $updParams  = [];
    $auditDiffs = [];
    $targetLabelEn = '';
    $targetLabelAr = '';

    if ($targetKey !== '') {
        $tkUp = strtoupper($targetKey);
        if ($groupMode === 'category') {
            $catCatalog = function_exists('sc_erp_get_trip_categories_catalog') ? sc_erp_get_trip_categories_catalog() : [];
            if (!isset($catCatalog[$tkUp])) {
                throw new InvalidArgumentException("Unknown Trip Category: {$tkUp}");
            }
            $prevCat = function_exists('sc_erp_classify_trip_category') ? sc_erp_classify_trip_category($row)['key'] : (string) ($row['manual_category_key'] ?? '');
            if ($prevCat !== $tkUp || strtoupper((string) ($row['manual_category_key'] ?? '')) !== $tkUp) {
                $updates[]   = 'manual_category_key = ?';
                $updParams[] = $tkUp;
                if ($prevCat !== $tkUp) {
                    $auditDiffs['manual_category_key'] = ['before' => $prevCat, 'after' => $tkUp];
                }
            }
            $targetLabelEn = $catCatalog[$tkUp]['label_en'];
            $targetLabelAr = $catCatalog[$tkUp]['label_ar'];
        } elseif ($groupMode === 'supplier') {
            $supRow = null;
            if ($tkUp !== 'SEA_COLLEGE') {
                $sSt = $pdo->prepare('SELECT supplier_code, name_en, name_ar, verification_status FROM suppliers_directory WHERE UPPER(supplier_code) = ? LIMIT 1');
                $sSt->execute([$tkUp]);
                $supRow = $sSt->fetch();
                if ($supRow && strtoupper((string) ($supRow['verification_status'] ?? 'VERIFIED')) === 'REJECTED') {
                    throw new InvalidArgumentException("Supplier {$tkUp} was rejected by Accounting.");
                }
            }
            $prevSup = (string) ($row['ap_supplier_code'] ?? '');
            $isPend  = ($supRow && strtoupper((string) ($supRow['verification_status'] ?? 'VERIFIED')) === 'PENDING_ACCOUNTING') ? 1 : 0;
            if (strtoupper($prevSup) !== $tkUp) {
                $updates[]   = 'ap_supplier_code = ?';
                $updParams[] = $tkUp;
                $updates[]   = 'supplier_is_pending = ?';
                $updParams[] = $isPend;
                $auditDiffs['ap_supplier_code'] = ['before' => $prevSup ?: 'SEA_COLLEGE', 'after' => $tkUp];

                // Sync default executor ONLY when moving onto an external non-boat vendor whose executor differs from the old external vendor
                $supDefaultExecMap = [
                    'AP_BAKAR'         => 'BAKAR',
                    'AP_SHARMINA'      => 'SHARMINA',
                    'AP_A_SAAD'        => 'A.SAAD',
                    'AP_SUBMARINE'     => 'SUBMARINE',
                    'AP_DOLPHIN'       => 'DOLPHIN',
                    'AP_DINNER'        => 'DINNER CRUISE',
                    'AP_DINNER_CRUISE' => 'DINNER CRUISE',
                    'AP_INFINITY'      => 'INFINITY',
                    'AP_HADY_FANAR'    => 'FANAR',
                    'AP_ONE_TOUR'      => 'ONE TOURS',
                    'AP_LUXOR_TOURS'   => 'LUXOR TOURS',
                    'AP_HORSE'         => 'HORSE',
                ];
                $curExecCanon = function_exists('sc_erp_canonicalize_executor_key')
                    ? sc_erp_canonicalize_executor_key((string) ($row['executor'] ?? ''))
                    : strtoupper(trim((string) ($row['executor'] ?? '')));
                $validExecsForSup = [
                    'AP_SHARMINA'  => ['SHARMINA', 'HILTON'],
                    'AP_SUBMARINE' => ['SUBMARINE', 'UNITED'],
                    'AP_DOLPHIN'   => ['DOLPHIN', 'DESOKI'],
                    'AP_BAKAR'     => ['BAKAR', 'HORSE'],
                ];
                if (isset($supDefaultExecMap[$tkUp])) {
                    $allowedList = $validExecsForSup[$tkUp] ?? [$supDefaultExecMap[$tkUp]];
                    if (!in_array($curExecCanon, $allowedList, true)) {
                        $newExec = $supDefaultExecMap[$tkUp];
                        $updates[]   = 'executor = ?';
                        $updParams[] = $newExec;
                        $updates[]   = 'vessel_code = ?';
                        $updParams[] = str_replace(' ', '_', $newExec);
                        $auditDiffs['executor'] = ['before' => (string) ($row['executor'] ?? ''), 'after' => $newExec];
                    }
                } elseif ($tkUp === 'SEA_COLLEGE' && in_array($curExecCanon, array_values($supDefaultExecMap), true)) {
                    $updates[]   = 'executor = ?';
                    $updParams[] = 'SEA COLLEGE';
                    $updates[]   = 'vessel_code = ?';
                    $updParams[] = 'SEA_COLLEGE';
                    $auditDiffs['executor'] = ['before' => (string) ($row['executor'] ?? ''), 'after' => 'SEA COLLEGE'];
                }
            }
            $targetLabelEn = $supRow ? (string) ($supRow['name_en'] ?: $tkUp) : ($tkUp === 'SEA_COLLEGE' ? 'Sea College Fleet & Center' : $tkUp);
            $targetLabelAr = $supRow ? (string) ($supRow['name_ar'] ?: $targetLabelEn) : ($tkUp === 'SEA_COLLEGE' ? 'أسطول ومراكز سي كوليدج' : $tkUp);
        } elseif ($groupMode === 'executor') {
            $newExec   = ($tkUp === 'UNASSIGNED') ? '' : $tkUp;
            $newVessel = $newExec !== '' ? str_replace(' ', '_', $newExec) : '';
            $prevExec  = trim((string) ($row['executor'] ?? ''));
            $prevCanon = function_exists('sc_erp_canonicalize_executor_key') ? sc_erp_canonicalize_executor_key($prevExec) : strtoupper($prevExec);
            if ($prevCanon !== $tkUp || strtoupper($prevExec) !== $newExec) {
                $updates[]   = 'executor = ?';
                $updParams[] = $newExec;
                $updates[]   = 'vessel_code = ?';
                $updParams[] = $newVessel;
                if ($prevCanon !== $tkUp) {
                    $auditDiffs['executor'] = ['before' => $prevExec ?: 'UNASSIGNED', 'after' => $newExec ?: 'UNASSIGNED'];
                }
                // Check if target executor is linked to a specific supplier in executors_directory
                if ($newExec !== '') {
                    $knownExecSupMap = [
                        'HILTON'    => 'AP_SHARMINA',
                        'SHARMINA'  => 'AP_SHARMINA',
                        'UNITED'    => 'AP_SUBMARINE',
                        'SUBMARINE' => 'AP_SUBMARINE',
                        'DESOKI'    => 'AP_DOLPHIN',
                        'DOLPHIN'   => 'AP_DOLPHIN',
                        'BAKAR'     => 'AP_BAKAR',
                        'A.SAAD'    => 'AP_A_SAAD',
                        'INFINITY'  => 'AP_INFINITY',
                        'FANAR'     => 'AP_HADY_FANAR',
                    ];
                    if (isset($knownExecSupMap[$newExec])) {
                        $linkedSup = $knownExecSupMap[$newExec];
                    } else {
                        $exSt = $pdo->prepare('SELECT linked_supplier_code, executor_type FROM executors_directory WHERE UPPER(display_name) = ? OR UPPER(executor_code) = ? LIMIT 1');
                        $exSt->execute([$newExec, $newVessel]);
                        $exMeta = $exSt->fetch();
                        $linkedSup = strtoupper(trim((string) ($exMeta['linked_supplier_code'] ?? '')));
                        $exType    = strtoupper(trim((string) ($exMeta['executor_type'] ?? '')));
                        if (in_array($exType, ['PARTNER_BOAT', 'OWN_BOAT', 'SPEEDBOAT'], true)) {
                            $linkedSup = 'SEA_COLLEGE';
                        }
                    }
                    if ($linkedSup !== '' && strtoupper((string) ($row['ap_supplier_code'] ?? '')) !== $linkedSup) {
                        $updates[]   = 'ap_supplier_code = ?';
                        $updParams[] = $linkedSup;
                    }
                }
            }
            $targetLabelEn = $newExec !== '' ? $newExec : 'Unassigned Executor';
            $targetLabelAr = $newExec !== '' ? $newExec : 'بانتظار توزيع المنفذ';
        } elseif ($groupMode === 'section' || $groupMode === 'date') {
            $secCat = function_exists('sc_erp_get_sheet_sections_catalog') ? sc_erp_get_sheet_sections_catalog() : [];
            if (isset($secCat[$tkUp])) {
                $prevSec = function_exists('sc_erp_resolve_sheet_section_meta') ? sc_erp_resolve_sheet_section_meta($row)['key'] : (string) ($row['section_banner'] ?? '');
                if ($prevSec !== $tkUp || strtoupper((string) ($row['manual_section_key'] ?? '')) !== $tkUp) {
                    $updates[]   = 'manual_section_key = ?';
                    $updParams[] = $tkUp;
                    $updates[]   = 'section_banner = ?';
                    $updParams[] = $tkUp;
                    if ($prevSec !== $tkUp) {
                        $auditDiffs['manual_section_key'] = ['before' => $prevSec, 'after' => $tkUp];
                    }
                }
                $targetLabelEn = $secCat[$tkUp]['label_en'];
                $targetLabelAr = $secCat[$tkUp]['label_ar'];
            }
        }
    }

    $actor     = (string) ($actorUser['username'] ?? 'system');
    $actorRole = (string) ($actorUser['role_code'] ?? 'STAFF');

    $pdo->beginTransaction();
    try {
        if (!empty($updates)) {
            $updParams[] = $resId;
            $pdo->prepare('UPDATE reservations_fact SET ' . implode(', ', $updates) . ' WHERE id = ?')->execute($updParams);
        }

        if (!empty($orderedIds)) {
            $ordSt = $pdo->prepare('UPDATE reservations_fact SET sheet_sort_order = ? WHERE id = ?');
            $step  = 10;
            foreach ($orderedIds as $oid) {
                $ordSt->execute([$step, $oid]);
                $step += 10;
            }
        } elseif ($targetKey !== '') {
            // Assign sort position at top or bottom when moved via direct "Move to Group" picker
            $tDateRow = (string) ($row['trip_date'] ?? '');
            if ($position === 'top') {
                $minSt = $pdo->prepare('SELECT COALESCE(MIN(CASE WHEN sheet_sort_order > 0 THEN sheet_sort_order ELSE id * 10 END), 20) FROM reservations_fact WHERE trip_date = ? AND id != ?');
                $minSt->execute([$tDateRow, $resId]);
                $minOrd = (int) $minSt->fetchColumn();
                if ($minOrd <= 6) {
                    $pdo->prepare('UPDATE reservations_fact SET sheet_sort_order = CASE WHEN sheet_sort_order > 0 THEN sheet_sort_order + 10 ELSE (id * 10) + 10 END WHERE trip_date = ?')->execute([$tDateRow]);
                    $newOrd = 5;
                } else {
                    $newOrd = $minOrd - 5;
                }
            } else {
                $maxSt = $pdo->prepare('SELECT COALESCE(MAX(CASE WHEN sheet_sort_order > 0 THEN sheet_sort_order ELSE id * 10 END), 0) FROM reservations_fact WHERE trip_date = ?');
                $maxSt->execute([$tDateRow]);
                $maxOrd = (int) $maxSt->fetchColumn();
                $newOrd = max($maxOrd + 10, ((int) $resId * 10) + 10);
            }
            $pdo->prepare('UPDATE reservations_fact SET sheet_sort_order = ? WHERE id = ?')->execute([$newOrd, $resId]);
        }

        if (!empty($auditDiffs)) {
            $beforeSnap = [];
            $afterSnap  = [];
            foreach ($auditDiffs as $fk => $pair) {
                $beforeSnap[$fk] = $pair['before'];
                $afterSnap[$fk]  = $pair['after'];
            }
            $pdo->prepare(
                'INSERT INTO voucher_change_audit_log
                 (created_at, voucher_no, trip_date, period_month, seller_username, changed_by_username, changed_by_role,
                  change_type, prev_adults, prev_children, prev_infants, new_adults, new_children, new_infants,
                  prev_total_egp, new_total_egp, delta_total_egp, extra_collected_egp, prev_comm_egp, new_comm_egp,
                  reason_notes, reservation_id, changed_fields_csv, before_json, after_json, diff_json)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 0, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                gmdate('Y-m-d\TH:i:s\Z'),
                (string) ($row['voucher_no'] ?? ''),
                (string) ($row['trip_date'] ?? ''),
                (string) ($row['period_month'] ?? substr((string) ($row['trip_date'] ?? ''), 0, 7)),
                (string) ($row['seller_username'] ?? ''),
                $actor,
                $actorRole,
                'SHEET_ROW_GROUP_MOVE',
                (int) ($row['adults'] ?? 0),
                (int) ($row['children'] ?? 0),
                (int) ($row['infants'] ?? 0),
                (int) ($row['adults'] ?? 0),
                (int) ($row['children'] ?? 0),
                (int) ($row['infants'] ?? 0),
                round((float) ($row['booked_total_egp'] ?? 0.0), 2),
                round((float) ($row['booked_total_egp'] ?? 0.0), 2),
                round((float) ($row['seller_commission_egp'] ?? 0.0), 2),
                round((float) ($row['seller_commission_egp'] ?? 0.0), 2),
                "Moved row on Reservation Sheet ({$groupMode}" . ($targetLabelEn !== '' ? " -> {$targetLabelEn}" : '') . ')',
                $resId,
                implode(',', array_keys($auditDiffs)),
                json_encode($beforeSnap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                json_encode($afterSnap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                json_encode($auditDiffs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
        }

        $pdo->commit();
    } catch (Throwable $txErr) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $txErr;
    }

    return [
        'ok'              => true,
        'reservation_id'  => $resId,
        'voucher_no'      => (string) ($row['voucher_no'] ?? ''),
        'group_mode'      => $groupMode,
        'target_key'      => $targetKey !== '' ? strtoupper($targetKey) : '',
        'target_label_en' => $targetLabelEn,
        'target_label_ar' => $targetLabelAr,
        'reordered_count' => count($orderedIds),
        'group_changed'   => !empty($auditDiffs),
    ];
}

