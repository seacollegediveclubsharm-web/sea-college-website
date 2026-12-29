<?php
declare(strict_types=1);

/**
 * Sea College Dive Club ERP v3.22 — AllEasy-Inspired Dive Center Operational & Financial Workflows:
 *   1. `تقفيل المركب` (`boat_closing`): 4-Step Daily Boat Closing Wizard (Rest Collection -> Tourist Utilities -> Transfers & Catering Order -> Divers, Photography Split & Instant Boat P&L).
 *   2. `كشوف الخدمات السياحية` (`tourist_utilities`): Sharm Tourist Utility Statements (Jetty `السقاله`, National Park `المحمية`, Boat Park `رسوم المحمية للمركب`, Permits `التصاريح`, City Council `المجلس`, Entrance `رسوم الدخول`).
 *   3. `وارد في انتظار أمين الخزنة` (`safe_handover_queue`): 1-Click Safe Custody Handover Queue (`استلمته` / `استلمت الكل`) before cash enters `safes_wallets`.
 *   4. `لنا وعلينا` (`receivables_payables`): 2-Column Executive "To Receive vs. To Pay" Live Balance Sheet.
 *   5. `لون الخلية` (`ops_set_row_color`) & Pending Action Badges (`sc_erp_build_pending_approvals_strip`).
 *
 * Strictly enforces Sea College RBAC (`sc_erp_can_view_trip_costs()`): zero cost, profit, supplier rate,
 * or online revenue fields are ever exposed to Reservation or Operation desk-only roles.
 */

function sc_erp_v322_utility_catalog(): array
{
    return [
        'JETTY' => [
            'code'           => 'JETTY',
            'name_ar'        => 'السقاله',
            'name_en'        => 'Jetty Fees (Travco)',
            'color_hex'      => '#0b6e8f',
            'default_method' => 'INVOICE',
            'rate_mode'      => 'PER_PAX',
            'default_rate'   => 55.0,
            'vendor_name'    => 'Travco Marina Jetty',
        ],
        'PARK_PAX' => [
            'code'           => 'PARK_PAX',
            'name_ar'        => 'المحمية',
            'name_en'        => 'National Park (Guests)',
            'color_hex'      => '#1f8a4c',
            'default_method' => 'VISA',
            'rate_mode'      => 'PER_PAX',
            'default_rate'   => 160.0,
            'vendor_name'    => 'Ras Mohammed / Tiran Park',
        ],
        'PARK_BOAT' => [
            'code'           => 'PARK_BOAT',
            'name_ar'        => 'رسوم المحمية للمركب',
            'name_en'        => 'Boat Park Entry Fee',
            'color_hex'      => '#0f766e',
            'default_method' => 'VISA',
            'rate_mode'      => 'PER_BOAT',
            'default_rate'   => 750.0,
            'vendor_name'    => 'National Park Marine Unit',
        ],
        'PERMITS' => [
            'code'           => 'PERMITS',
            'name_ar'        => 'التصاريح',
            'name_en'        => 'Sailing & Coastguard Permits',
            'color_hex'      => '#d97706',
            'default_method' => 'CASH',
            'rate_mode'      => 'PER_BOAT',
            'default_rate'   => 350.0,
            'vendor_name'    => 'Port & Coastguard Office',
        ],
        'CITY_COUNCIL' => [
            'code'           => 'CITY_COUNCIL',
            'name_ar'        => 'المجلس',
            'name_en'        => 'City Council Tolls',
            'color_hex'      => '#7b5cc4',
            'default_method' => 'CASH',
            'rate_mode'      => 'PER_BOAT',
            'default_rate'   => 250.0,
            'vendor_name'    => 'Sharm El Sheikh City Council',
        ],
        'ENTRANCE' => [
            'code'           => 'ENTRANCE',
            'name_ar'        => 'رسوم الدخول',
            'name_en'        => 'Marina Gate Entrance',
            'color_hex'      => '#2563eb',
            'default_method' => 'CASH',
            'rate_mode'      => 'PER_PAX',
            'default_rate'   => 25.0,
            'vendor_name'    => 'Marina Gate Authority',
        ],
    ];
}

function sc_erp_ensure_v322_schema(PDO $pdo): void
{
    static $initialized = [];
    $dbKey = spl_object_id($pdo);
    if (isset($initialized[$dbKey])) {
        return;
    }
    $initialized[$dbKey] = true;

    if (function_exists('sc_erp_ensure_v321_ops_schema')) {
        sc_erp_ensure_v321_ops_schema($pdo);
    }

    $existingResCols = [];
    try {
        foreach ($pdo->query('PRAGMA table_info(reservations_fact)')->fetchAll() as $ci) {
            $existingResCols[strtolower((string) $ci['name'])] = true;
        }
    } catch (Throwable $e) {
    }
    $addResCols = [
        'ops_row_color'    => "TEXT NOT NULL DEFAULT ''",
        'boat_closed_flag' => 'INTEGER NOT NULL DEFAULT 0',
    ];
    foreach ($addResCols as $col => $ddl) {
        if (!isset($existingResCols[strtolower($col)])) {
            try {
                $pdo->exec("ALTER TABLE reservations_fact ADD COLUMN {$col} {$ddl}");
            } catch (Throwable $e) {
            }
        }
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS ops_boat_daily_closings (
            trip_date TEXT NOT NULL,
            boat_code TEXT NOT NULL,
            current_step INTEGER NOT NULL DEFAULT 1,
            status TEXT NOT NULL DEFAULT 'OPEN',
            step1_collect_done INTEGER NOT NULL DEFAULT 0,
            step2_utility_done INTEGER NOT NULL DEFAULT 0,
            step3_transfer_food_done INTEGER NOT NULL DEFAULT 0,
            step4_guides_photo_done INTEGER NOT NULL DEFAULT 0,
            food_order_egp REAL NOT NULL DEFAULT 0,
            fresh_produce_egp REAL NOT NULL DEFAULT 0,
            ice_egp REAL NOT NULL DEFAULT 0,
            fuel_egp REAL NOT NULL DEFAULT 0,
            boat_rent_egp REAL NOT NULL DEFAULT 0,
            photo_sales_le REAL NOT NULL DEFAULT 0,
            photo_sales_usd REAL NOT NULL DEFAULT 0,
            photo_sales_eur REAL NOT NULL DEFAULT 0,
            photo_sales_gbp REAL NOT NULL DEFAULT 0,
            photo_center_pct REAL NOT NULL DEFAULT 50,
            photo_guide_pct REAL NOT NULL DEFAULT 10,
            photo_guide_name TEXT NOT NULL DEFAULT '',
            closing_notes TEXT NOT NULL DEFAULT '',
            closed_by TEXT NOT NULL DEFAULT '',
            closed_at TEXT NOT NULL DEFAULT '',
            updated_by TEXT NOT NULL DEFAULT '',
            updated_at TEXT NOT NULL DEFAULT '',
            PRIMARY KEY (trip_date, boat_code)
        );
        CREATE INDEX IF NOT EXISTS idx_obdc_date ON ops_boat_daily_closings(trip_date, status);

        CREATE TABLE IF NOT EXISTS tourist_utility_entries (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            trip_date TEXT NOT NULL,
            period_month TEXT NOT NULL,
            period_year TEXT NOT NULL,
            boat_code TEXT NOT NULL,
            utility_type TEXT NOT NULL,
            pax_count INTEGER NOT NULL DEFAULT 0,
            amount_egp REAL NOT NULL DEFAULT 0,
            paid_egp REAL NOT NULL DEFAULT 0,
            payment_method TEXT NOT NULL DEFAULT 'CASH',
            vendor_name TEXT NOT NULL DEFAULT '',
            notes TEXT NOT NULL DEFAULT '',
            source_tag TEXT NOT NULL DEFAULT 'BOAT_CLOSING',
            created_by TEXT NOT NULL DEFAULT 'SYSTEM',
            created_at TEXT NOT NULL DEFAULT '',
            UNIQUE(trip_date, boat_code, utility_type)
        );
        CREATE INDEX IF NOT EXISTS idx_tue_month_type ON tourist_utility_entries(period_month, utility_type);
        CREATE INDEX IF NOT EXISTS idx_tue_date_boat ON tourist_utility_entries(trip_date, boat_code);

        CREATE TABLE IF NOT EXISTS tourist_utility_payments (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            payment_date TEXT NOT NULL,
            period_month TEXT NOT NULL,
            utility_type TEXT NOT NULL,
            amount_egp REAL NOT NULL DEFAULT 0,
            safe_code TEXT NOT NULL DEFAULT 'SAFE_CYRENE',
            reference_no TEXT NOT NULL DEFAULT '',
            notes TEXT NOT NULL DEFAULT '',
            paid_by TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL DEFAULT ''
        );
        CREATE INDEX IF NOT EXISTS idx_tup_month_type ON tourist_utility_payments(period_month, utility_type);

        CREATE TABLE IF NOT EXISTS safe_pending_handovers (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            tx_date TEXT NOT NULL,
            source_type TEXT NOT NULL DEFAULT 'BOAT_COLLECT',
            source_ref_key TEXT NOT NULL DEFAULT '',
            reservation_id INTEGER NOT NULL DEFAULT 0,
            voucher_no TEXT NOT NULL DEFAULT '',
            boat_code TEXT NOT NULL DEFAULT '',
            trip_name TEXT NOT NULL DEFAULT '',
            hotel_name TEXT NOT NULL DEFAULT '',
            holder_name TEXT NOT NULL DEFAULT '',
            currency TEXT NOT NULL DEFAULT 'EGP',
            payment_channel TEXT NOT NULL DEFAULT 'CASH',
            amount_orig REAL NOT NULL DEFAULT 0,
            amount_egp_equiv REAL NOT NULL DEFAULT 0,
            status TEXT NOT NULL DEFAULT 'PENDING',
            target_safe_code TEXT NOT NULL DEFAULT 'SAFE_JETTY',
            received_by TEXT NOT NULL DEFAULT '',
            received_at TEXT NOT NULL DEFAULT '',
            notes TEXT NOT NULL DEFAULT '',
            created_by TEXT NOT NULL DEFAULT 'SYSTEM',
            created_at TEXT NOT NULL DEFAULT ''
        );
        CREATE INDEX IF NOT EXISTS idx_sph_status_date ON safe_pending_handovers(status, tx_date);
        CREATE INDEX IF NOT EXISTS idx_sph_ref_key ON safe_pending_handovers(source_ref_key);"
    );

    // Seed baseline tourist utility statements from actual fleet boat-days when empty so statements are immediately populated
    try {
        $cntUtil = (int) $pdo->query('SELECT COUNT(*) FROM tourist_utility_entries')->fetchColumn();
        if ($cntUtil === 0) {
            sc_erp_v322_seed_historical_utilities($pdo);
        }
    } catch (Throwable $e) {
    }
}

function sc_erp_v322_is_sea_boat_code(string $boatCode): bool
{
    $u = strtoupper(trim($boatCode));
    if ($u === '' || in_array($u, ['UNASSIGNED', 'SEA COLLEGE'], true)) {
        return false;
    }
    $landVendors = [
        'BAKAR', 'BAKKAR', 'A.SAAD', 'AHMED SAAD', 'HORSE', 'ONE TOURS', 'LUXOR TOURS',
        'DOLPHIN', 'SUBMARINE', 'GLASS BOAT', 'SHARMINA', 'DINNER CRUISE', 'INFINTY',
        'INFINITY', 'FANAR', 'HANY KHADR', 'EL-ARAYSHI', 'CAIRO', 'SAFARI',
    ];
    foreach ($landVendors as $lv) {
        if (str_contains($u, $lv)) {
            return false;
        }
    }
    return true;
}

function sc_erp_v322_seed_historical_utilities(PDO $pdo): void
{
    $cat = sc_erp_v322_utility_catalog();
    $rows = $pdo->query(
        "SELECT trip_date, UPPER(TRIM(COALESCE(NULLIF(executor, ''), vessel_code))) AS raw_boat,
                SUM(COALESCE(total_pax, adults + children)) AS pax_sum
         FROM reservations_fact
         WHERE trip_date >= '2026-10-01' AND trip_date <= '2026-12-31'
           AND UPPER(COALESCE(booking_state, 'EXECUTED')) NOT LIKE 'CANCEL%'
         GROUP BY trip_date, UPPER(TRIM(COALESCE(NULLIF(executor, ''), vessel_code)))
         ORDER BY trip_date ASC"
    )->fetchAll();

    if (!$rows) {
        return;
    }

    $boatDayAgg = [];
    foreach ($rows as $r) {
        $dt = trim((string) ($r['trip_date'] ?? ''));
        $rawB = trim((string) ($r['raw_boat'] ?? ''));
        if ($dt === '' || $rawB === '') {
            continue;
        }
        $canon = function_exists('sc_erp_canonicalize_executor_key')
            ? sc_erp_canonicalize_executor_key($rawB)
            : strtoupper($rawB);
        if (!in_array($canon, ['OCEANO', 'OMAR 4', 'NIZAR', 'SOHS', 'OMAR 1', 'SPEEDBOAT', 'ZODIAC', 'YOUANA'], true)) {
            continue;
        }
        $key = $dt . '|' . $canon;
        $boatDayAgg[$key] = ($boatDayAgg[$key] ?? 0) + max(1, (int) ($r['pax_sum'] ?? 0));
    }

    if (!$boatDayAgg) {
        return;
    }

    $nowIso = gmdate('Y-m-d\TH:i:s\Z');
    $ins = $pdo->prepare(
        "INSERT OR IGNORE INTO tourist_utility_entries
         (trip_date, period_month, period_year, boat_code, utility_type, pax_count, amount_egp, paid_egp, payment_method, vendor_name, notes, source_tag, created_by, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'AUTO_FLEET_SEED', 'SYSTEM', ?)"
    );

    $pdo->beginTransaction();
    try {
        foreach ($boatDayAgg as $key => $pax) {
            [$dt, $boat] = explode('|', $key, 2);
            $mo = substr($dt, 0, 7);
            $yr = substr($dt, 0, 4);
            foreach ($cat as $uCode => $meta) {
                $amt = $meta['rate_mode'] === 'PER_PAX'
                    ? round($pax * (float) $meta['default_rate'], 2)
                    : (float) $meta['default_rate'];
                $method = (string) $meta['default_method'];
                // CASH and VISA are settled same-day; INVOICE (Travco Jetty) accrues until monthly settlement (Oct settled, Nov/Dec partial)
                $paid = $method === 'INVOICE'
                    ? ($mo < '2026-11' ? $amt : 0.0)
                    : $amt;
                $ins->execute([
                    $dt,
                    $mo,
                    $yr,
                    $boat,
                    $uCode,
                    $pax,
                    $amt,
                    $paid,
                    $method,
                    (string) $meta['vendor_name'],
                    "Auto-logged for {$boat} ({$pax} PAX)",
                    $nowIso,
                ]);
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }
}

/**
 * Sync unverified reservation deposits (`PENDING_ACCOUNTANT`) into `safe_pending_handovers` idempotently.
 */
function sc_erp_v322_sync_pending_deposits_to_handovers(PDO $pdo): void
{
    sc_erp_ensure_v322_schema($pdo);
    $fx = function_exists('sc_erp_fx_rates') ? sc_erp_fx_rates($pdo) : ['EGP' => 1.0, 'USD' => 50.0, 'EUR' => 57.0, 'GBP' => 65.0];
    try {
        $st = $pdo->query(
            "SELECT id, voucher_no, trip_date, trip_name, hotel_name, sales_rep, seller_username,
                    (COALESCE(deposit_egp_equiv, 0) + COALESCE(desk_paid_egp, 0)) AS dep_paid_egp,
                    deposit_currency, deposit_amount, deposit_collector, deposit_payment_method
             FROM reservations_fact
             WHERE UPPER(COALESCE(deposit_verification_status, '')) = 'PENDING_ACCOUNTANT'
               AND UPPER(COALESCE(booking_state, 'EXECUTED')) NOT LIKE 'CANCEL%'
               AND (COALESCE(deposit_egp_equiv, 0) > 0 OR COALESCE(desk_paid_egp, 0) > 0 OR COALESCE(deposit_amount, 0) > 0)
             ORDER BY id DESC LIMIT 120"
        );
        $rows = $st->fetchAll();
    } catch (Throwable $e) {
        return;
    }

    if (!$rows) {
        return;
    }

    $chk = $pdo->prepare('SELECT id, status FROM safe_pending_handovers WHERE source_ref_key = ? LIMIT 1');
    $ins = $pdo->prepare(
        "INSERT INTO safe_pending_handovers
         (tx_date, source_type, source_ref_key, reservation_id, voucher_no, boat_code, trip_name, hotel_name,
          holder_name, currency, payment_channel, amount_orig, amount_egp_equiv, status, target_safe_code, notes, created_by, created_at)
         VALUES (?, 'SALES_DEPOSIT', ?, ?, ?, '', ?, ?, ?, ?, ?, ?, ?, 'PENDING', 'SAFE_CYRENE', ?, 'SYSTEM', ?)"
    );
    $nowIso = gmdate('Y-m-d\TH:i:s\Z');

    foreach ($rows as $r) {
        $rid = (int) $r['id'];
        $refKey = 'RES_DEP:' . $rid;
        $chk->execute([$refKey]);
        if ($chk->fetch()) {
            continue;
        }
        $curr = strtoupper(trim((string) ($r['deposit_currency'] ?? 'EGP')));
        if ($curr === 'LE' || $curr === '') {
            $curr = 'EGP';
        }
        if (!in_array($curr, ['EGP', 'USD', 'EUR', 'GBP'], true)) {
            $curr = 'EGP';
        }
        $orig = (float) ($r['deposit_amount'] ?? 0.0);
        $egp  = (float) ($r['dep_paid_egp'] ?? 0.0);
        if ($orig <= 0.001 && $egp > 0.001) {
            $orig = $curr === 'EGP' ? $egp : round($egp / max(1.0, (float) ($fx[$curr] ?? 1.0)), 2);
        }
        if ($egp <= 0.001 && $orig > 0.001) {
            $egp = round($orig * (float) ($fx[$curr] ?? 1.0), 2);
        }
        if ($orig <= 0.001) {
            continue;
        }
        $holder = trim((string) ($r['deposit_collector'] ?: ($r['sales_rep'] ?: ($r['seller_username'] ?: 'Sales Representative'))));
        $pmRaw  = strtoupper(trim((string) ($r['deposit_payment_method'] ?? 'CASH')));
        $chan   = str_contains($pmRaw, 'VISA') || str_contains($pmRaw, 'POS') ? 'VISA' : 'CASH';
        $ins->execute([
            (string) ($r['trip_date'] ?: gmdate('Y-m-d')),
            $refKey,
            $rid,
            (string) ($r['voucher_no'] ?? ''),
            (string) ($r['trip_name'] ?? ''),
            (string) ($r['hotel_name'] ?? ''),
            $holder,
            $curr,
            $chan,
            round($orig, 2),
            round($egp, 2),
            'عربون حجز بانتظار استلام أمين الخزنة',
            $nowIso,
        ]);
    }
}

/**
 * Build Safe Custody Handover Queue (`وارد في انتظار أمين الخزنة`).
 */
function sc_erp_build_safe_handover_queue(PDO $pdo, array $user, array $perms): array
{
    sc_erp_v322_sync_pending_deposits_to_handovers($pdo);

    $pendingRows = $pdo->query(
        "SELECT * FROM safe_pending_handovers
         WHERE status = 'PENDING'
         ORDER BY tx_date DESC, id DESC LIMIT 200"
    )->fetchAll();

    $recentReceived = $pdo->query(
        "SELECT * FROM safe_pending_handovers
         WHERE status = 'RECEIVED'
         ORDER BY received_at DESC, id DESC LIMIT 40"
    )->fetchAll();

    $totalsByCurr = [
        'EGP'  => 0.0,
        'USD'  => 0.0,
        'EUR'  => 0.0,
        'GBP'  => 0.0,
        'VISA' => 0.0,
    ];
    $totalEgpEquiv = 0.0;
    $holdersMap = [];

    foreach ($pendingRows as $pr) {
        $amtOrig = (float) ($pr['amount_orig'] ?? 0.0);
        $amtEgp  = (float) ($pr['amount_egp_equiv'] ?? 0.0);
        $curr    = strtoupper((string) ($pr['currency'] ?? 'EGP'));
        $chan    = strtoupper((string) ($pr['payment_channel'] ?? 'CASH'));
        if ($chan === 'VISA') {
            $totalsByCurr['VISA'] += $amtEgp > 0 ? $amtEgp : $amtOrig;
        } else {
            $cKey = isset($totalsByCurr[$curr]) ? $curr : 'EGP';
            $totalsByCurr[$cKey] += $amtOrig;
        }
        $totalEgpEquiv += $amtEgp;
        $hName = trim((string) ($pr['holder_name'] ?: 'غير محدد'));
        if (!isset($holdersMap[$hName])) {
            $holdersMap[$hName] = ['holder_name' => $hName, 'items_count' => 0, 'total_egp_equiv' => 0.0];
        }
        $holdersMap[$hName]['items_count']++;
        $holdersMap[$hName]['total_egp_equiv'] = round($holdersMap[$hName]['total_egp_equiv'] + $amtEgp, 2);
    }

    $safes = [];
    try {
        $safes = $pdo->query('SELECT code, name_en, name_ar, safe_type, branch_code, bal_egp, bal_usd, bal_eur, bal_gbp FROM safes_wallets ORDER BY safe_type, code')->fetchAll();
    } catch (Throwable $e) {
    }

    return [
        'ok'               => true,
        'pending_count'    => count($pendingRows),
        'pending_rows'     => $pendingRows,
        'recent_received'  => $recentReceived,
        'totals_by_curr'   => array_map(static fn ($v) => round((float) $v, 2), $totalsByCurr),
        'total_egp_equiv'  => round($totalEgpEquiv, 2),
        'holders_summary'  => array_values($holdersMap),
        'available_safes'  => $safes,
        'can_receive_safe' => in_array('safe.record_tx', $perms, true) || in_array('gl.view_all_ledgers', $perms, true) || in_array('bi.view_executive', $perms, true),
    ];
}

/**
 * 1-Click `استلمته` / `استلمت الكل`: Receive pending safe handover(s) into `safes_wallets` & settle voucher flags.
 */
function sc_erp_receive_safe_handover(PDO $pdo, array $in, array $user, array $perms): array
{
    sc_erp_ensure_v322_schema($pdo);
    if (
        !in_array('safe.record_tx', $perms, true)
        && !in_array('gl.view_all_ledgers', $perms, true)
        && !in_array('bi.view_executive', $perms, true)
    ) {
        throw new RuntimeException('FORBIDDEN: Only Safe Cashier, Chief Accountant, or Owner can receive cash into the safe.');
    }

    $receiveAll = !empty($in['receive_all']);
    $handoverId = (int) ($in['handover_id'] ?? 0);
    $safeOverride = trim((string) ($in['safe_code'] ?? ''));
    $actor = (string) ($user['username'] ?? 'cashier');
    $nowIso = gmdate('Y-m-d\TH:i:s\Z');

    if ($receiveAll) {
        $targets = $pdo->query("SELECT * FROM safe_pending_handovers WHERE status = 'PENDING' ORDER BY id ASC")->fetchAll();
    } else {
        if ($handoverId <= 0) {
            throw new InvalidArgumentException('Missing handover_id.');
        }
        $st = $pdo->prepare("SELECT * FROM safe_pending_handovers WHERE id = ? AND status = 'PENDING' LIMIT 1");
        $st->execute([$handoverId]);
        $row = $st->fetch();
        if (!$row) {
            throw new InvalidArgumentException('Pending handover item not found or already received.');
        }
        $targets = [$row];
    }

    if (!$targets) {
        return array_merge(
            ['received_count' => 0, 'received_egp_equiv' => 0.0],
            sc_erp_build_safe_handover_queue($pdo, $user, $perms)
        );
    }

    $colMap = ['EGP' => 'bal_egp', 'USD' => 'bal_usd', 'EUR' => 'bal_eur', 'GBP' => 'bal_gbp'];
    $updHandover = $pdo->prepare(
        "UPDATE safe_pending_handovers
         SET status = 'RECEIVED', target_safe_code = ?, received_by = ?, received_at = ?
         WHERE id = ?"
    );

    $receivedCount = 0;
    $receivedEgp   = 0.0;

    $pdo->beginTransaction();
    try {
        foreach ($targets as $item) {
            $hid      = (int) $item['id'];
            $curr     = strtoupper((string) ($item['currency'] ?? 'EGP'));
            $chan     = strtoupper((string) ($item['payment_channel'] ?? 'CASH'));
            $amtOrig  = max(0.0, (float) ($item['amount_orig'] ?? 0.0));
            $amtEgp   = max(0.0, (float) ($item['amount_egp_equiv'] ?? 0.0));
            $safeCode = $safeOverride !== '' ? $safeOverride : ((string) ($item['target_safe_code'] ?: 'SAFE_JETTY'));
            if ($chan === 'VISA') {
                // Route POS/Visa collections to POS wallet if available
                $posSafe = (string) ($pdo->query("SELECT code FROM safes_wallets WHERE safe_type = 'POS' LIMIT 1")->fetchColumn() ?: '');
                if ($posSafe !== '' && $safeOverride === '') {
                    $safeCode = $posSafe;
                }
            }

            // Ensure target safe exists, fallback to first safe in `safes_wallets`
            $chkSafe = $pdo->prepare('SELECT code FROM safes_wallets WHERE code = ? LIMIT 1');
            $chkSafe->execute([$safeCode]);
            if (!$chkSafe->fetchColumn()) {
                $fallbackSafe = (string) ($pdo->query('SELECT code FROM safes_wallets ORDER BY safe_type ASC LIMIT 1')->fetchColumn() ?: 'SAFE_CYRENE');
                $safeCode = $fallbackSafe;
            }

            $col = $colMap[$curr] ?? 'bal_egp';
            $creditVal = ($chan === 'VISA' && $col === 'bal_egp') ? ($amtEgp > 0 ? $amtEgp : $amtOrig) : $amtOrig;
            $pdo->prepare("UPDATE safes_wallets SET {$col} = {$col} + ?, updated_at = ? WHERE code = ?")
                ->execute([$creditVal, $nowIso, $safeCode]);

            $updHandover->execute([$safeCode, $actor, $nowIso, $hid]);

            // Settle linked reservation deposit or rest balance
            $resId = (int) ($item['reservation_id'] ?? 0);
            $srcType = strtoupper((string) ($item['source_type'] ?? 'BOAT_COLLECT'));
            if ($resId > 0) {
                if ($srcType === 'SALES_DEPOSIT') {
                    $pdo->prepare(
                        "UPDATE reservations_fact
                         SET deposit_verification_status = 'VERIFIED',
                             deposit_safe_code = ?,
                             deposit_verified_by = ?,
                             deposit_verified_at = ?,
                             payment_status = CASE WHEN COALESCE(rest_egp_equiv, 0) <= 1 THEN 'PAID' ELSE payment_status END
                         WHERE id = ?"
                    )->execute([$safeCode, $actor, $nowIso, $resId]);
                } elseif ($srcType === 'BOAT_COLLECT') {
                    $restCurrColMap = ['EGP' => 'rest_egp', 'USD' => 'rest_usd', 'EUR' => 'rest_eur', 'GBP' => 'rest_gbp'];
                    $restCurrCol = $restCurrColMap[$curr] ?? 'rest_egp';
                    $pdo->prepare(
                        "UPDATE reservations_fact
                         SET collected_rest_egp = COALESCE(collected_rest_egp, 0) + ?,
                             actual_paid_total_egp = COALESCE(actual_paid_total_egp, 0) + ?,
                             {$restCurrCol} = MAX(0, COALESCE({$restCurrCol}, 0) - ?),
                             rest_egp_equiv = MAX(0, COALESCE(rest_egp_equiv, 0) - ?),
                             rest_amount = CASE WHEN UPPER(COALESCE(rest_currency, 'EGP')) = ? THEN MAX(0, COALESCE(rest_amount, 0) - ?) ELSE rest_amount END,
                             payment_status = CASE WHEN (COALESCE(rest_egp_equiv, 0) - ?) <= 1 THEN 'PAID' ELSE payment_status END
                         WHERE id = ?"
                    )->execute([$amtEgp, $amtEgp, $amtOrig, $amtEgp, $curr, $amtOrig, $amtEgp, $resId]);
                }
            }

            $receivedCount++;
            $receivedEgp += $amtEgp;
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    if (function_exists('sc_erp_audit')) {
        sc_erp_audit($pdo, $actor, (string) ($user['role_code'] ?? ''), 'SAFE_HANDOVER_RECEIVE', 'SAFE', $safeOverride ?: 'MULTI', [
            'received_count' => $receivedCount,
            'received_egp'   => round($receivedEgp, 2),
        ]);
    }

    return array_merge(
        [
            'received_count'     => $receivedCount,
            'received_egp_equiv' => round($receivedEgp, 2),
        ],
        sc_erp_build_safe_handover_queue($pdo, $user, $perms)
    );
}

/**
 * Build Sharm El Sheikh Tourist Utility Statements (`كشوف الخدمات السياحية` — matching `/utility/statements/`).
 */
function sc_erp_build_tourist_utilities_statements(PDO $pdo, array $filters, array $user, array $perms): array
{
    sc_erp_ensure_v322_schema($pdo);
    if (!sc_erp_can_view_trip_costs($user, $perms)) {
        throw new RuntimeException('FORBIDDEN: Tourist utility financial statements are restricted to Owners & Accounting.');
    }

    $cat     = sc_erp_v322_utility_catalog();
    $horizon = strtolower(trim((string) ($filters['horizon'] ?? 'month')));
    if (!in_array($horizon, ['day', 'month', 'year', 'range'], true)) {
        $horizon = 'month';
    }

    $latestMo = (string) ($pdo->query("SELECT period_month FROM tourist_utility_entries ORDER BY period_month DESC LIMIT 1")->fetchColumn() ?: '2026-11');
    $latestDt = (string) ($pdo->query("SELECT trip_date FROM tourist_utility_entries ORDER BY trip_date DESC LIMIT 1")->fetchColumn() ?: '2026-11-28');

    $month    = trim((string) ($filters['month'] ?? ''));
    if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
        $month = $latestMo;
    }
    $date     = trim((string) ($filters['date'] ?? ''));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        $date = $latestDt;
    }
    $year     = trim((string) ($filters['year'] ?? ''));
    if (!preg_match('/^\d{4}$/', $year)) {
        $year = substr($month, 0, 4);
    }
    $dateFrom = trim((string) ($filters['date_from'] ?? ''));
    $dateTo   = trim((string) ($filters['date_to'] ?? ''));
    $uFilter  = strtoupper(trim((string) ($filters['utility_type'] ?? 'ALL')));
    if ($uFilter !== 'ALL' && !isset($cat[$uFilter])) {
        $uFilter = 'ALL';
    }
    $boatFlt  = strtoupper(trim((string) ($filters['boat'] ?? 'ALL')));

    $where  = ['1=1'];
    $params = [];
    if ($horizon === 'day') {
        $where[]  = 'trip_date = ?';
        $params[] = $date;
        $periodLabel = $date;
    } elseif ($horizon === 'year') {
        $where[]  = 'period_year = ?';
        $params[] = $year;
        $periodLabel = $year;
    } elseif ($horizon === 'range' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
        $where[]  = 'trip_date BETWEEN ? AND ?';
        $params[] = $dateFrom;
        $params[] = $dateTo;
        $periodLabel = "{$dateFrom} -> {$dateTo}";
    } else {
        $horizon  = 'month';
        $where[]  = 'period_month = ?';
        $params[] = $month;
        $periodLabel = $month;
    }

    if ($boatFlt !== '' && $boatFlt !== 'ALL') {
        $where[]  = 'UPPER(boat_code) = ?';
        $params[] = $boatFlt;
    }

    $wSql = implode(' AND ', $where);
    $st = $pdo->prepare("SELECT * FROM tourist_utility_entries WHERE {$wSql} ORDER BY trip_date DESC, boat_code ASC, id ASC");
    $st->execute($params);
    $allEntries = $st->fetchAll();

    // Load recorded invoice payments for the same period
    $paySt = $pdo->prepare(
        $horizon === 'year'
            ? 'SELECT * FROM tourist_utility_payments WHERE SUBSTR(period_month, 1, 4) = ? ORDER BY payment_date DESC, id DESC'
            : 'SELECT * FROM tourist_utility_payments WHERE period_month = ? ORDER BY payment_date DESC, id DESC'
    );
    $paySt->execute([$horizon === 'year' ? $year : substr($horizon === 'day' ? $date : $month, 0, 7)]);
    $payments = $paySt->fetchAll();

    $summaryMap = [];
    foreach ($cat as $uCode => $meta) {
        $summaryMap[$uCode] = [
            'utility_type'      => $uCode,
            'name_ar'           => $meta['name_ar'],
            'name_en'           => $meta['name_en'],
            'color_hex'         => $meta['color_hex'],
            'default_method'    => $meta['default_method'],
            'vendor_name'       => $meta['vendor_name'],
            'boat_days_set'     => [],
            'boats_set'         => [],
            'pax_total'         => 0,
            'total_egp'         => 0.0,
            'paid_egp'          => 0.0,
            'remaining_egp'     => 0.0,
            'methods_breakdown' => ['CASH' => 0.0, 'VISA' => 0.0, 'INVOICE' => 0.0],
        ];
    }

    $grandTotal = 0.0;
    $grandPaid  = 0.0;
    $grandBoatDaysSet = [];
    $detailRows = [];

    foreach ($allEntries as $e) {
        $uc = strtoupper((string) ($e['utility_type'] ?? ''));
        if (!isset($summaryMap[$uc])) {
            continue;
        }
        $dt = (string) $e['trip_date'];
        $bt = strtoupper((string) $e['boat_code']);
        $amt = (float) ($e['amount_egp'] ?? 0.0);
        $pd  = (float) ($e['paid_egp'] ?? 0.0);
        $pm  = strtoupper((string) ($e['payment_method'] ?? 'CASH'));
        if (!in_array($pm, ['CASH', 'VISA', 'INVOICE'], true)) {
            $pm = 'CASH';
        }

        $bdKey = $dt . '|' . $bt;
        $summaryMap[$uc]['boat_days_set'][$bdKey] = true;
        $summaryMap[$uc]['boats_set'][$bt]        = true;
        $summaryMap[$uc]['pax_total']            += (int) ($e['pax_count'] ?? 0);
        $summaryMap[$uc]['total_egp']            += $amt;
        $summaryMap[$uc]['paid_egp']             += $pd;
        $summaryMap[$uc]['methods_breakdown'][$pm] += $amt;

        $grandTotal += $amt;
        $grandPaid  += $pd;
        $grandBoatDaysSet[$bdKey] = true;

        if ($uFilter === 'ALL' || $uFilter === $uc) {
            $e['utility_name_ar'] = $cat[$uc]['name_ar'];
            $e['utility_name_en'] = $cat[$uc]['name_en'];
            $e['remaining_egp']   = round(max(0.0, $amt - $pd), 2);
            $detailRows[] = $e;
        }
    }

    $summaryRows = [];
    foreach ($summaryMap as $uc => $s) {
        $rem = round(max(0.0, $s['total_egp'] - $s['paid_egp']), 2);
        // Determine primary payment method for badge
        $topMethod = $s['default_method'];
        $maxM = -1.0;
        foreach ($s['methods_breakdown'] as $mk => $mv) {
            if ($mv > $maxM && $mv > 0) {
                $maxM = $mv;
                $topMethod = $mk;
            }
        }
        $summaryRows[] = [
            'utility_type'      => $uc,
            'name_ar'           => $s['name_ar'],
            'name_en'           => $s['name_en'],
            'color_hex'         => $s['color_hex'],
            'vendor_name'       => $s['vendor_name'],
            'boat_days_count'   => count($s['boat_days_set']),
            'boats_count'       => count($s['boats_set']),
            'boats_list'        => array_keys($s['boats_set']),
            'pax_total'         => $s['pax_total'],
            'total_egp'         => round($s['total_egp'], 2),
            'paid_egp'          => round($s['paid_egp'], 2),
            'remaining_egp'     => $rem,
            'primary_method'    => $topMethod,
            'methods_breakdown' => array_map(static fn ($v) => round((float) $v, 2), $s['methods_breakdown']),
        ];
    }

    $availMonths = $pdo->query('SELECT DISTINCT period_month FROM tourist_utility_entries ORDER BY period_month DESC')->fetchAll(PDO::FETCH_COLUMN);
    $availBoats  = $pdo->query('SELECT DISTINCT boat_code FROM tourist_utility_entries ORDER BY boat_code ASC')->fetchAll(PDO::FETCH_COLUMN);

    return [
        'ok'               => true,
        'filters'          => [
            'horizon'      => $horizon,
            'date'         => $date,
            'month'        => $month,
            'year'         => $year,
            'date_from'    => $dateFrom,
            'date_to'      => $dateTo,
            'utility_type' => $uFilter,
            'boat'         => $boatFlt,
            'period_label' => $periodLabel,
        ],
        'catalog'          => array_values($cat),
        'summary_rows'     => $summaryRows,
        'grand_totals'     => [
            'boat_days_count' => count($grandBoatDaysSet),
            'total_egp'       => round($grandTotal, 2),
            'paid_egp'        => round($grandPaid, 2),
            'remaining_egp'   => round(max(0.0, $grandTotal - $grandPaid), 2),
        ],
        'detail_rows'      => array_slice($detailRows, 0, 250),
        'payments_history' => $payments,
        'available_months' => $availMonths ?: ['2026-12', '2026-11', '2026-10'],
        'available_boats'  => $availBoats ?: ['OCEANO', 'OMAR 4', 'NIZAR', 'SOHS'],
    ];
}

function sc_erp_save_tourist_utility_entry(PDO $pdo, array $in, array $user, array $perms): array
{
    sc_erp_ensure_v322_schema($pdo);
    if (!sc_erp_can_view_trip_costs($user, $perms)) {
        throw new RuntimeException('FORBIDDEN: Only Accounting & Owners can edit financial utility entries.');
    }
    $cat   = sc_erp_v322_utility_catalog();
    $dt    = trim((string) ($in['trip_date'] ?? gmdate('Y-m-d')));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dt)) {
        throw new InvalidArgumentException('Invalid trip_date (YYYY-MM-DD required).');
    }
    $boat  = strtoupper(trim((string) ($in['boat_code'] ?? 'OCEANO')));
    $uType = strtoupper(trim((string) ($in['utility_type'] ?? 'JETTY')));
    if (!isset($cat[$uType])) {
        throw new InvalidArgumentException('Unknown utility_type.');
    }
    $amt    = max(0.0, (float) ($in['amount_egp'] ?? 0.0));
    $pax    = max(0, (int) ($in['pax_count'] ?? 0));
    $method = strtoupper(trim((string) ($in['payment_method'] ?? $cat[$uType]['default_method'])));
    if (!in_array($method, ['CASH', 'VISA', 'INVOICE'], true)) {
        $method = 'CASH';
    }
    $paid = isset($in['paid_egp']) && $in['paid_egp'] !== ''
        ? max(0.0, (float) $in['paid_egp'])
        : ($method === 'INVOICE' ? 0.0 : $amt);
    $notes  = trim((string) ($in['notes'] ?? ''));
    $mo     = substr($dt, 0, 7);
    $yr     = substr($dt, 0, 4);
    $nowIso = gmdate('Y-m-d\TH:i:s\Z');
    $actor  = (string) ($user['username'] ?? 'accounting');

    $pdo->prepare(
        "INSERT INTO tourist_utility_entries
         (trip_date, period_month, period_year, boat_code, utility_type, pax_count, amount_egp, paid_egp, payment_method, vendor_name, notes, source_tag, created_by, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'MANUAL_ENTRY', ?, ?)
         ON CONFLICT(trip_date, boat_code, utility_type) DO UPDATE SET
            pax_count = excluded.pax_count,
            amount_egp = excluded.amount_egp,
            paid_egp = excluded.paid_egp,
            payment_method = excluded.payment_method,
            notes = excluded.notes,
            created_by = excluded.created_by,
            created_at = excluded.created_at"
    )->execute([
        $dt, $mo, $yr, $boat, $uType, $pax, round($amt, 2), round($paid, 2),
        $method, $cat[$uType]['vendor_name'], $notes, $actor, $nowIso,
    ]);

    return sc_erp_build_tourist_utilities_statements($pdo, ['horizon' => 'month', 'month' => $mo], $user, $perms);
}

/**
 * Pay accrued `INVOICE` balance on a Tourist Utility (`+ تسجيل دفعة`, e.g. monthly Travco Jetty invoice).
 */
function sc_erp_pay_tourist_utility_invoice(PDO $pdo, array $in, array $user, array $perms): array
{
    sc_erp_ensure_v322_schema($pdo);
    if (!sc_erp_can_view_trip_costs($user, $perms)) {
        throw new RuntimeException('FORBIDDEN: Only Accounting & Owners can settle utility invoices.');
    }
    $cat      = sc_erp_v322_utility_catalog();
    $uType    = strtoupper(trim((string) ($in['utility_type'] ?? 'JETTY')));
    if (!isset($cat[$uType])) {
        throw new InvalidArgumentException('Invalid utility_type.');
    }
    $month    = trim((string) ($in['period_month'] ?? gmdate('Y-m')));
    if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
        $month = gmdate('Y-m');
    }
    $payAmt   = max(0.01, (float) ($in['amount_egp'] ?? 0.0));
    $safeCode = trim((string) ($in['safe_code'] ?? 'SAFE_CYRENE'));
    $refNo    = trim((string) ($in['reference_no'] ?? ''));
    $notes    = trim((string) ($in['notes'] ?? 'سداد فاتورة ' . $cat[$uType]['name_ar']));
    $payDate  = trim((string) ($in['payment_date'] ?? gmdate('Y-m-d')));
    $actor    = (string) ($user['username'] ?? 'accounting');
    $nowIso   = gmdate('Y-m-d\TH:i:s\Z');

    $openSt = $pdo->prepare(
        "SELECT id, amount_egp, paid_egp FROM tourist_utility_entries
         WHERE period_month = ? AND utility_type = ? AND amount_egp > paid_egp
         ORDER BY trip_date ASC, id ASC"
    );
    $openSt->execute([$month, $uType]);
    $openRows = $openSt->fetchAll();

    $pdo->beginTransaction();
    try {
        $remToAllocate = $payAmt;
        $updE = $pdo->prepare('UPDATE tourist_utility_entries SET paid_egp = ROUND(paid_egp + ?, 2) WHERE id = ?');
        foreach ($openRows as $or) {
            if ($remToAllocate <= 0.001) {
                break;
            }
            $due = max(0.0, (float) $or['amount_egp'] - (float) $or['paid_egp']);
            if ($due <= 0.001) {
                continue;
            }
            $alloc = min($due, $remToAllocate);
            $updE->execute([$alloc, (int) $or['id']]);
            $remToAllocate -= $alloc;
        }

        $pdo->prepare(
            "INSERT INTO tourist_utility_payments
             (payment_date, period_month, utility_type, amount_egp, safe_code, reference_no, notes, paid_by, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
        )->execute([$payDate, $month, $uType, round($payAmt, 2), $safeCode, $refNo, $notes, $actor, $nowIso]);

        // Deduct from safe & log official expense voucher
        $pdo->prepare('UPDATE safes_wallets SET bal_egp = bal_egp - ?, updated_at = ? WHERE code = ?')
            ->execute([$payAmt, $nowIso, $safeCode]);

        if (function_exists('sc_erp_period_parts')) {
            [$wk, $mo, $qr, $yr] = sc_erp_period_parts($payDate);
            $pdo->prepare(
                'INSERT INTO expense_vouchers_fact (exp_date, period_week, period_month, period_quarter, period_year, voucher_seq, description, cost_center, amount_le, amount_usd, amount_eur, amount_gbp, total_egp, source_file)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 0, 0, ?, ?)'
            )->execute([
                $payDate, $wk, $mo, $qr, $yr,
                'UTIL-' . random_int(1000, 9999),
                $cat[$uType]['name_ar'] . ' — ' . $notes,
                'JETTY_UTILITIES',
                round($payAmt, 2),
                round($payAmt, 2),
                'LIVE_MOBILE_SAFE',
            ]);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    return sc_erp_build_tourist_utilities_statements($pdo, ['horizon' => 'month', 'month' => $month], $user, $perms);
}

/**
 * Build 4-Step Daily Boat Closing Workspace (`تقفيل المركب` — `boat_closing_workspace`).
 * Strictly hides trip costs, diver wages, and Boat P&L profits when `!sc_erp_can_view_trip_costs($user, $perms)`.
 */
function sc_erp_build_boat_closing_workspace(PDO $pdo, array $filters, array $user, array $perms): array
{
    sc_erp_ensure_v322_schema($pdo);
    $canSeeCost = sc_erp_can_view_trip_costs($user, $perms);
    $fx = function_exists('sc_erp_fx_rates') ? sc_erp_fx_rates($pdo) : ['EGP' => 1.0, 'USD' => 50.0, 'EUR' => 57.0, 'GBP' => 65.0];

    $tripDate = trim((string) ($filters['date'] ?? ''));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tripDate)) {
        $today = gmdate('Y-m-d');
        $cntToday = (int) $pdo->query("SELECT COUNT(*) FROM reservations_fact WHERE trip_date = " . $pdo->quote($today) . " AND UPPER(COALESCE(booking_state, 'EXECUTED')) NOT LIKE 'CANCEL%'")->fetchColumn();
        if ($cntToday > 0) {
            $tripDate = $today;
        } else {
            $tripDate = (string) ($pdo->query("SELECT trip_date FROM reservations_fact WHERE trip_date != '' AND trip_date <= '2026-12-31' AND UPPER(COALESCE(booking_state, 'EXECUTED')) NOT LIKE 'CANCEL%' ORDER BY trip_date DESC LIMIT 1")->fetchColumn() ?: '2026-11-28');
        }
    }

    // Load all reservations on `$tripDate`
    $rSt = $pdo->prepare("SELECT * FROM reservations_fact WHERE trip_date = ? AND UPPER(COALESCE(booking_state, 'EXECUTED')) NOT LIKE 'CANCEL%' ORDER BY id ASC");
    $rSt->execute([$tripDate]);
    $dayRows = $rSt->fetchAll();

    // Load existing closings on `$tripDate`
    $closingsMap = [];
    $cSt = $pdo->prepare('SELECT * FROM ops_boat_daily_closings WHERE trip_date = ?');
    $cSt->execute([$tripDate]);
    foreach ($cSt->fetchAll() as $cr) {
        $closingsMap[strtoupper((string) $cr['boat_code'])] = $cr;
    }

    // Group active sea boats on `$tripDate`
    $boatsMap = [];
    foreach ($dayRows as $rr) {
        $rawExec = trim((string) (($rr['executor'] ?? '') ?: ($rr['vessel_code'] ?? '')));
        $bCanon = function_exists('sc_erp_canonicalize_executor_key')
            ? sc_erp_canonicalize_executor_key($rawExec)
            : strtoupper($rawExec);
        if (!sc_erp_v322_is_sea_boat_code($bCanon)) {
            continue;
        }
        if (!isset($boatsMap[$bCanon])) {
            $boatsMap[$bCanon] = [
                'boat_code'     => $bCanon,
                'vouchers_cnt'  => 0,
                'guest_pax'     => 0,
                'intro_units'   => 0,
                'cert_divers'   => 0,
                'snork_pax'     => 0,
                'open_rest_cnt' => 0,
                'rows'          => [],
            ];
        }
        $pax = max(1, (int) ($rr['total_pax'] ?: ((int) $rr['adults'] + (int) $rr['children'])));
        $intU = (int) ($rr['intro1_pax'] ?? 0) + ((int) ($rr['intro2_pax'] ?? 0) * 2);
        $boatsMap[$bCanon]['vouchers_cnt']++;
        $boatsMap[$bCanon]['guest_pax']   += $pax;
        $boatsMap[$bCanon]['intro_units'] += $intU;
        $boatsMap[$bCanon]['cert_divers'] += (int) ($rr['dives_pax'] ?? 0);
        $boatsMap[$bCanon]['snork_pax']   += (int) ($rr['snork_pax'] ?? 0);
        if ((float) ($rr['rest_egp_equiv'] ?? 0.0) > 0.5 || (float) ($rr['rest_amount'] ?? 0.0) > 0.01) {
            $boatsMap[$bCanon]['open_rest_cnt']++;
        }
        $boatsMap[$bCanon]['rows'][] = $rr;
    }

    // Also include any boat that already has a closing record or header on `$tripDate`
    foreach ($closingsMap as $bc => $cr) {
        if (!isset($boatsMap[$bc])) {
            $boatsMap[$bc] = [
                'boat_code'     => $bc,
                'vouchers_cnt'  => 0,
                'guest_pax'     => 0,
                'intro_units'   => 0,
                'cert_divers'   => 0,
                'snork_pax'     => 0,
                'open_rest_cnt' => 0,
                'rows'          => [],
            ];
        }
    }
    if (!$boatsMap) {
        $boatsMap['OCEANO'] = [
            'boat_code'     => 'OCEANO',
            'vouchers_cnt'  => 0,
            'guest_pax'     => 0,
            'intro_units'   => 0,
            'cert_divers'   => 0,
            'snork_pax'     => 0,
            'open_rest_cnt' => 0,
            'rows'          => [],
        ];
    }

    $boatCards = [];
    foreach ($boatsMap as $bc => $bInfo) {
        $cl = $closingsMap[$bc] ?? null;
        $stepsDone = $cl
            ? ((int) $cl['step1_collect_done'] + (int) $cl['step2_utility_done'] + (int) $cl['step3_transfer_food_done'] + (int) $cl['step4_guides_photo_done'])
            : 0;
        $status = $cl ? (string) $cl['status'] : 'OPEN';
        $boatCards[] = [
            'boat_code'     => $bc,
            'vouchers_cnt'  => $bInfo['vouchers_cnt'],
            'guest_pax'     => $bInfo['guest_pax'],
            'intro_units'   => $bInfo['intro_units'],
            'cert_divers'   => $bInfo['cert_divers'],
            'snork_pax'     => $bInfo['snork_pax'],
            'open_rest_cnt' => $bInfo['open_rest_cnt'],
            'steps_done'    => $stepsDone,
            'current_step'  => $cl ? max(1, min(4, (int) $cl['current_step'])) : 1,
            'status'        => $status,
            'closed_by'     => $cl ? (string) $cl['closed_by'] : '',
            'closed_at'     => $cl ? (string) $cl['closed_at'] : '',
        ];
    }

    $selectedBoat = strtoupper(trim((string) ($filters['boat'] ?? '')));
    if ($selectedBoat === '' || !isset($boatsMap[$selectedBoat])) {
        $selectedBoat = (string) array_key_first($boatsMap);
    }

    $activeBoat = $boatsMap[$selectedBoat];
    $closingRec = $closingsMap[$selectedBoat] ?? [
        'trip_date'                => $tripDate,
        'boat_code'                => $selectedBoat,
        'current_step'             => 1,
        'status'                   => 'OPEN',
        'step1_collect_done'       => 0,
        'step2_utility_done'       => 0,
        'step3_transfer_food_done' => 0,
        'step4_guides_photo_done'  => 0,
        'food_order_egp'           => 0.0,
        'fresh_produce_egp'        => 0.0,
        'ice_egp'                  => 0.0,
        'fuel_egp'                 => 0.0,
        'boat_rent_egp'            => 0.0,
        'photo_sales_le'           => 0.0,
        'photo_sales_usd'          => 0.0,
        'photo_sales_eur'          => 0.0,
        'photo_sales_gbp'          => 0.0,
        'photo_center_pct'         => 50.0,
        'photo_guide_pct'          => 10.0,
        'photo_guide_name'         => '',
        'closing_notes'            => '',
        'closed_by'                => '',
        'closed_at'                => '',
    ];

    // Step 1: Voucher collections & existing `safe_pending_handovers` on `$tripDate` + `$selectedBoat`
    $handoverByRes = [];
    $hSt = $pdo->prepare("SELECT * FROM safe_pending_handovers WHERE tx_date = ? AND source_type = 'BOAT_COLLECT'");
    $hSt->execute([$tripDate]);
    foreach ($hSt->fetchAll() as $hr) {
        $handoverByRes[(int) $hr['reservation_id']] = $hr;
    }

    $step1Rows = [];
    $vouchersRevenueEgp = 0.0;
    $outCarsSummary = [];
    $inCarsSummary  = [];

    foreach ($activeBoat['rows'] as $rr) {
        $rid = (int) $rr['id'];
        $vouchersRevenueEgp += (float) (($rr['booked_total_egp'] ?? 0.0) > 0 ? $rr['booked_total_egp'] : ($rr['estimated_revenue_egp'] ?? 0.0));

        $outCar = trim((string) ($rr['transfer_out_car'] ?? ''));
        $inCar  = trim((string) ($rr['transfer_in_car'] ?? ''));
        $paxRow = max(1, (int) ($rr['total_pax'] ?: ((int) $rr['adults'] + (int) $rr['children'])));
        if ($outCar !== '') {
            $outCarsSummary[$outCar] = ($outCarsSummary[$outCar] ?? 0) + $paxRow;
        }
        if ($inCar !== '') {
            $inCarsSummary[$inCar] = ($inCarsSummary[$inCar] ?? 0) + $paxRow;
        }

        $restCurr = strtoupper(trim((string) ($rr['rest_currency'] ?? 'EGP')));
        if ($restCurr === 'LE' || $restCurr === '') {
            $restCurr = 'EGP';
        }
        $restOrig = (float) ($rr['rest_amount'] ?? 0.0);
        $restEgp  = (float) ($rr['rest_egp_equiv'] ?? 0.0);
        if ($restOrig <= 0.001 && $restEgp > 0.5) {
            $restOrig = $restCurr === 'EGP' ? $restEgp : round($restEgp / max(1.0, (float) ($fx[$restCurr] ?? 1.0)), 2);
        }

        $ho = $handoverByRes[$rid] ?? null;
        $step1Rows[] = [
            'reservation_id'    => $rid,
            'voucher_no'        => (string) ($rr['voucher_no'] ?? ('#' . $rid)),
            'guest_name'        => (string) ($rr['guest_name'] ?? ''),
            'room_no'           => (string) ($rr['room_no'] ?? ''),
            'hotel_name'        => (string) ($rr['hotel_name'] ?? ''),
            'trip_name'         => (string) ($rr['trip_name'] ?? ''),
            'pax'               => $paxRow,
            'rest_currency'     => $restCurr,
            'booked_rest_orig'  => round($restOrig, 2),
            'has_open_rest'     => ($restOrig > 0.01 || $ho !== null),
            'collected_orig'    => $ho ? (float) $ho['amount_orig'] : round($restOrig, 2),
            'collected_curr'    => $ho ? (string) $ho['currency'] : $restCurr,
            'payment_channel'   => $ho ? (string) $ho['payment_channel'] : 'CASH',
            'holder_name'       => $ho ? (string) $ho['holder_name'] : ('كابتن / مشرف ' . $selectedBoat),
            'handover_status'   => $ho ? (string) $ho['status'] : 'NOT_LOGGED',
            'handover_id'       => $ho ? (int) $ho['id'] : 0,
        ];
    }

    // Step 2: Tourist Utilities for `$tripDate` + `$selectedBoat`
    $cat = sc_erp_v322_utility_catalog();
    $uSt = $pdo->prepare('SELECT * FROM tourist_utility_entries WHERE trip_date = ? AND UPPER(boat_code) = ?');
    $uSt->execute([$tripDate, $selectedBoat]);
    $savedUtil = [];
    foreach ($uSt->fetchAll() as $ur) {
        $savedUtil[strtoupper((string) $ur['utility_type'])] = $ur;
    }

    $step2Utilities = [];
    $utilitiesTotalEgp = 0.0;
    $boatPax = max(0, (int) $activeBoat['guest_pax']);
    foreach ($cat as $uCode => $meta) {
        $sv = $savedUtil[$uCode] ?? null;
        $suggestedAmt = $meta['rate_mode'] === 'PER_PAX'
            ? round($boatPax * (float) $meta['default_rate'], 2)
            : ($boatPax > 0 ? (float) $meta['default_rate'] : 0.0);
        $amtVal = $sv ? (float) $sv['amount_egp'] : $suggestedAmt;
        $utilitiesTotalEgp += $amtVal;
        $uRow = [
            'utility_type'   => $uCode,
            'name_ar'        => $meta['name_ar'],
            'name_en'        => $meta['name_en'],
            'color_hex'      => $meta['color_hex'],
            'pax_count'      => $sv ? (int) $sv['pax_count'] : $boatPax,
            'payment_method' => $sv ? (string) $sv['payment_method'] : $meta['default_method'],
            'is_saved'       => $sv !== null,
            'notes'          => $sv ? (string) $sv['notes'] : '',
        ];
        if ($canSeeCost) {
            $uRow['amount_egp'] = round($amtVal, 2);
            $uRow['paid_egp']   = $sv ? round((float) $sv['paid_egp'], 2) : ($uRow['payment_method'] === 'INVOICE' ? 0.0 : round($amtVal, 2));
        }
        $step2Utilities[] = $uRow;
    }

    // Step 3: Transfers & Boat Food/Ice/Fuel Order (`تكلفة الفرد`)
    $foodTotal = (float) ($closingRec['food_order_egp'] ?? 0.0)
               + (float) ($closingRec['fresh_produce_egp'] ?? 0.0)
               + (float) ($closingRec['ice_egp'] ?? 0.0);
    $fuelAndRent = (float) ($closingRec['fuel_egp'] ?? 0.0) + (float) ($closingRec['boat_rent_egp'] ?? 0.0);
    $perPaxFood = $boatPax > 0 ? round($foodTotal / $boatPax, 2) : 0.0;

    $step3Data = [
        'out_cars_pax' => $outCarsSummary,
        'in_cars_pax'  => $inCarsSummary,
        'guest_pax'    => $boatPax,
    ];
    if ($canSeeCost) {
        $step3Data['food_order_egp']       = round((float) ($closingRec['food_order_egp'] ?? 0.0), 2);
        $step3Data['fresh_produce_egp']    = round((float) ($closingRec['fresh_produce_egp'] ?? 0.0), 2);
        $step3Data['ice_egp']              = round((float) ($closingRec['ice_egp'] ?? 0.0), 2);
        $step3Data['fuel_egp']             = round((float) ($closingRec['fuel_egp'] ?? 0.0), 2);
        $step3Data['boat_rent_egp']        = round((float) ($closingRec['boat_rent_egp'] ?? 0.0), 2);
        $step3Data['catering_total_egp']   = round($foodTotal, 2);
        $step3Data['per_pax_catering_egp'] = $perPaxFood;
    }

    // Step 4: Divers, Extra Dives & Photography Split
    $diverMap = [];
    foreach ($pdo->query('SELECT * FROM divers_directory')->fetchAll() as $dv) {
        $diverMap[(string) $dv['diver_code']] = $dv;
    }

    $alSt = $pdo->prepare('SELECT * FROM boat_daily_diver_allocations WHERE trip_date = ? AND UPPER(boat_code) = ? ORDER BY id ASC');
    $alSt->execute([$tripDate, $selectedBoat]);
    $boatDivers = [];
    $diversCostEgp = 0.0;
    foreach ($alSt->fetchAll() as $al) {
        $dc = (string) $al['diver_code'];
        $dv = $diverMap[$dc] ?? null;
        $lineCost = (float) $al['daily_wage_egp'] + (float) $al['intro_comm_egp'] + (float) $al['cert_or_course_comm_egp'] + (float) $al['other_adj_egp'];
        $diversCostEgp += $lineCost;
        $dItem = [
            'id'                  => (int) $al['id'],
            'diver_code'          => $dc,
            'diver_name_ar'       => $dv ? (string) $dv['name_ar'] : $dc,
            'employment_type'     => (string) $al['employment_type'],
            'tank_number'         => (string) ($al['tank_number'] ?? ''),
            'snk_guided_pax'      => (int) $al['snk_guided_pax'],
            'total_intro_units'   => (int) $al['total_intro_units'],
            'paid_intro_units'    => (int) $al['paid_intro_units'],
            'cert_dives_executed' => (int) $al['cert_dives_executed'],
        ];
        if ($canSeeCost) {
            $dItem['line_total_egp'] = round($lineCost, 2);
        }
        $boatDivers[] = $dItem;
    }

    $exSt = $pdo->prepare('SELECT * FROM boat_daily_extra_dives WHERE trip_date = ? AND UPPER(boat_code) = ? ORDER BY id ASC');
    $exSt->execute([$tripDate, $selectedBoat]);
    $boatExtras = [];
    $extraRevEgp = 0.0;
    $extraCommEgp = 0.0;
    foreach ($exSt->fetchAll() as $ed) {
        $extraRevEgp  += (float) ($ed['collected_egp_equiv'] ?? 0.0);
        $extraCommEgp += (float) ($ed['diver_comm_egp'] ?? 0.0);
        $boatExtras[]  = function_exists('sc_erp_format_extra_dive_for_role')
            ? sc_erp_format_extra_dive_for_role($ed, $diverMap, $canSeeCost)
            : ['id' => (int) $ed['id'], 'extra_dives_count' => (int) $ed['extra_dives_count']];
    }

    $pLe  = (float) ($closingRec['photo_sales_le'] ?? 0.0);
    $pUsd = (float) ($closingRec['photo_sales_usd'] ?? 0.0);
    $pEur = (float) ($closingRec['photo_sales_eur'] ?? 0.0);
    $pGbp = (float) ($closingRec['photo_sales_gbp'] ?? 0.0);
    $photoGrossEgp = round(
        $pLe + ($pUsd * (float) ($fx['USD'] ?? 50.0)) + ($pEur * (float) ($fx['EUR'] ?? 57.0)) + ($pGbp * (float) ($fx['GBP'] ?? 65.0)),
        2
    );
    $centerPct = max(0.0, min(100.0, (float) ($closingRec['photo_center_pct'] ?? 50.0)));
    $guidePct  = max(0.0, min(100.0, (float) ($closingRec['photo_guide_pct'] ?? 10.0)));
    $centerShareEgp = round($photoGrossEgp * ($centerPct / 100.0), 2);
    $guideCommEgp   = round($photoGrossEgp * ($guidePct / 100.0), 2);
    $netPhotoCenterEgp = round(max(0.0, $centerShareEgp - $guideCommEgp), 2);

    $step4Data = [
        'allocated_divers' => $boatDivers,
        'extra_dives'      => $boatExtras,
        'photo_guide_name' => (string) ($closingRec['photo_guide_name'] ?? ''),
        'closing_notes'    => (string) ($closingRec['closing_notes'] ?? ''),
    ];
    if ($canSeeCost) {
        $step4Data['photography'] = [
            'photo_sales_le'       => round($pLe, 2),
            'photo_sales_usd'      => round($pUsd, 2),
            'photo_sales_eur'      => round($pEur, 2),
            'photo_sales_gbp'      => round($pGbp, 2),
            'photo_gross_egp'      => $photoGrossEgp,
            'photo_center_pct'     => $centerPct,
            'photo_guide_pct'      => $guidePct,
            'center_share_egp'     => $centerShareEgp,
            'guide_comm_egp'       => $guideCommEgp,
            'net_photo_center_egp' => $netPhotoCenterEgp,
        ];

        $totalIncomeEgp = round($vouchersRevenueEgp + $extraRevEgp + $netPhotoCenterEgp, 2);
        $totalCostsEgp  = round($utilitiesTotalEgp + $foodTotal + $fuelAndRent + $diversCostEgp + $extraCommEgp, 2);
        $netBoatProfit  = round($totalIncomeEgp - $totalCostsEgp, 2);
        $step4Data['boat_daily_pnl'] = [
            'vouchers_revenue_egp'  => round($vouchersRevenueEgp, 2),
            'extra_dives_rev_egp'   => round($extraRevEgp, 2),
            'net_photo_center_egp'  => $netPhotoCenterEgp,
            'total_income_egp'      => $totalIncomeEgp,
            'utilities_cost_egp'    => round($utilitiesTotalEgp, 2),
            'catering_order_egp'    => round($foodTotal, 2),
            'fuel_and_rent_egp'     => round($fuelAndRent, 2),
            'divers_and_extra_egp'  => round($diversCostEgp + $extraCommEgp, 2),
            'total_costs_egp'       => $totalCostsEgp,
            'net_profit_egp'        => $netBoatProfit,
            'margin_pct'            => $totalIncomeEgp > 0 ? round(($netBoatProfit / $totalIncomeEgp) * 100.0, 1) : 0.0,
        ];
    }

    return [
        'ok'                  => true,
        'trip_date'           => $tripDate,
        'selected_boat'       => $selectedBoat,
        'can_view_trip_costs' => $canSeeCost,
        'boats'               => $boatCards,
        'closing_state'       => [
            'current_step'             => max(1, min(4, (int) ($closingRec['current_step'] ?? 1))),
            'status'                   => (string) ($closingRec['status'] ?? 'OPEN'),
            'step1_collect_done'       => (int) ($closingRec['step1_collect_done'] ?? 0),
            'step2_utility_done'       => (int) ($closingRec['step2_utility_done'] ?? 0),
            'step3_transfer_food_done' => (int) ($closingRec['step3_transfer_food_done'] ?? 0),
            'step4_guides_photo_done'  => (int) ($closingRec['step4_guides_photo_done'] ?? 0),
            'closed_by'                => (string) ($closingRec['closed_by'] ?? ''),
            'closed_at'                => (string) ($closingRec['closed_at'] ?? ''),
        ],
        'step1_collections'   => $step1Rows,
        'step2_utilities'     => $step2Utilities,
        'step3_transfer_food' => $step3Data,
        'step4_guides_report' => $step4Data,
    ];
}

/**
 * Save any step (`1..4`) or finalize (`finalize_close = 1`) of the 4-Step Boat Closing Wizard.
 */
function sc_erp_save_boat_closing_step(PDO $pdo, array $in, array $user, array $perms): array
{
    sc_erp_ensure_v322_schema($pdo);
    $canSeeCost = sc_erp_can_view_trip_costs($user, $perms);
    $fx = function_exists('sc_erp_fx_rates') ? sc_erp_fx_rates($pdo) : ['EGP' => 1.0, 'USD' => 50.0, 'EUR' => 57.0, 'GBP' => 65.0];

    $tripDate = trim((string) ($in['trip_date'] ?? gmdate('Y-m-d')));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tripDate)) {
        throw new InvalidArgumentException('Invalid trip_date.');
    }
    $boatCode = strtoupper(trim((string) ($in['boat_code'] ?? 'OCEANO')));
    if ($boatCode === '') {
        throw new InvalidArgumentException('Missing boat_code.');
    }
    $step = max(1, min(4, (int) ($in['step'] ?? 1)));
    $finalize = !empty($in['finalize_close']);
    $actor = (string) ($user['username'] ?? 'ops');
    $nowIso = gmdate('Y-m-d\TH:i:s\Z');

    // Ensure closing row exists
    $pdo->prepare(
        "INSERT OR IGNORE INTO ops_boat_daily_closings (trip_date, boat_code, current_step, status, updated_by, updated_at)
         VALUES (?, ?, 1, 'IN_PROGRESS', ?, ?)"
    )->execute([$tripDate, $boatCode, $actor, $nowIso]);

    $pdo->beginTransaction();
    try {
        if ($step === 1) {
            $collections = is_array($in['collections'] ?? null) ? $in['collections'] : [];
            $chkHo = $pdo->prepare('SELECT id, status FROM safe_pending_handovers WHERE source_ref_key = ? LIMIT 1');
            $insHo = $pdo->prepare(
                "INSERT INTO safe_pending_handovers
                 (tx_date, source_type, source_ref_key, reservation_id, voucher_no, boat_code, trip_name, hotel_name,
                  holder_name, currency, payment_channel, amount_orig, amount_egp_equiv, status, target_safe_code, notes, created_by, created_at)
                 VALUES (?, 'BOAT_COLLECT', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'PENDING', 'SAFE_JETTY', ?, ?, ?)"
            );
            $updHo = $pdo->prepare(
                "UPDATE safe_pending_handovers
                 SET holder_name = ?, currency = ?, payment_channel = ?, amount_orig = ?, amount_egp_equiv = ?, notes = ?
                 WHERE id = ? AND status = 'PENDING'"
            );
            $resLookup = $pdo->prepare('SELECT voucher_no, trip_name, hotel_name FROM reservations_fact WHERE id = ? LIMIT 1');

            foreach ($collections as $cRow) {
                if (!is_array($cRow)) {
                    continue;
                }
                $rid = (int) ($cRow['reservation_id'] ?? 0);
                if ($rid <= 0) {
                    continue;
                }
                $amtOrig = max(0.0, (float) ($cRow['amount_orig'] ?? 0.0));
                if ($amtOrig <= 0.001) {
                    continue;
                }
                $curr = strtoupper(trim((string) ($cRow['currency'] ?? 'EGP')));
                if ($curr === 'LE' || !in_array($curr, ['EGP', 'USD', 'EUR', 'GBP'], true)) {
                    $curr = 'EGP';
                }
                $chan = strtoupper(trim((string) ($cRow['payment_channel'] ?? 'CASH')));
                if (!in_array($chan, ['CASH', 'VISA', 'LINK'], true)) {
                    $chan = 'CASH';
                }
                $holder = trim((string) ($cRow['holder_name'] ?? ('كابتن ' . $boatCode)));
                $amtEgp = round($amtOrig * (float) ($fx[$curr] ?? 1.0), 2);

                $resLookup->execute([$rid]);
                $rm = $resLookup->fetch() ?: ['voucher_no' => '#' . $rid, 'trip_name' => '', 'hotel_name' => ''];

                $refKey = "BOAT_COLLECT:{$tripDate}:{$boatCode}:{$rid}";
                $chkHo->execute([$refKey]);
                $existingHo = $chkHo->fetch();
                $noteTxt = "تحصيل باقي المركب {$boatCode}";
                if ($existingHo) {
                    if ((string) $existingHo['status'] === 'PENDING') {
                        $updHo->execute([$holder, $curr, $chan, round($amtOrig, 2), $amtEgp, $noteTxt, (int) $existingHo['id']]);
                    }
                } else {
                    $insHo->execute([
                        $tripDate, $refKey, $rid,
                        (string) ($rm['voucher_no'] ?? ''),
                        $boatCode,
                        (string) ($rm['trip_name'] ?? ''),
                        (string) ($rm['hotel_name'] ?? ''),
                        $holder, $curr, $chan,
                        round($amtOrig, 2), $amtEgp,
                        $noteTxt, $actor, $nowIso,
                    ]);
                }
            }

            $pdo->prepare(
                "UPDATE ops_boat_daily_closings
                 SET step1_collect_done = 1, current_step = MAX(current_step, 2), status = CASE WHEN status = 'CLOSED' THEN 'CLOSED' ELSE 'IN_PROGRESS' END, updated_by = ?, updated_at = ?
                 WHERE trip_date = ? AND boat_code = ?"
            )->execute([$actor, $nowIso, $tripDate, $boatCode]);
        } elseif ($step === 2) {
            if ($canSeeCost && is_array($in['utilities'] ?? null)) {
                $cat = sc_erp_v322_utility_catalog();
                $mo  = substr($tripDate, 0, 7);
                $yr  = substr($tripDate, 0, 4);
                $upU = $pdo->prepare(
                    "INSERT INTO tourist_utility_entries
                     (trip_date, period_month, period_year, boat_code, utility_type, pax_count, amount_egp, paid_egp, payment_method, vendor_name, notes, source_tag, created_by, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'BOAT_CLOSING', ?, ?)
                     ON CONFLICT(trip_date, boat_code, utility_type) DO UPDATE SET
                        pax_count = excluded.pax_count,
                        amount_egp = excluded.amount_egp,
                        paid_egp = excluded.paid_egp,
                        payment_method = excluded.payment_method,
                        notes = excluded.notes,
                        created_by = excluded.created_by,
                        created_at = excluded.created_at"
                );
                foreach ($in['utilities'] as $uItem) {
                    if (!is_array($uItem)) {
                        continue;
                    }
                    $uType = strtoupper(trim((string) ($uItem['utility_type'] ?? '')));
                    if (!isset($cat[$uType])) {
                        continue;
                    }
                    $amt = max(0.0, (float) ($uItem['amount_egp'] ?? 0.0));
                    $pax = max(0, (int) ($uItem['pax_count'] ?? 0));
                    $pm  = strtoupper(trim((string) ($uItem['payment_method'] ?? $cat[$uType]['default_method'])));
                    if (!in_array($pm, ['CASH', 'VISA', 'INVOICE'], true)) {
                        $pm = 'CASH';
                    }
                    $paid = $pm === 'INVOICE' ? 0.0 : $amt;
                    $upU->execute([
                        $tripDate, $mo, $yr, $boatCode, $uType, $pax,
                        round($amt, 2), round($paid, 2), $pm,
                        $cat[$uType]['vendor_name'],
                        trim((string) ($uItem['notes'] ?? '')),
                        $actor, $nowIso,
                    ]);
                }
            }
            $pdo->prepare(
                "UPDATE ops_boat_daily_closings
                 SET step2_utility_done = 1, current_step = MAX(current_step, 3), status = CASE WHEN status = 'CLOSED' THEN 'CLOSED' ELSE 'IN_PROGRESS' END, updated_by = ?, updated_at = ?
                 WHERE trip_date = ? AND boat_code = ?"
            )->execute([$actor, $nowIso, $tripDate, $boatCode]);
        } elseif ($step === 3) {
            if ($canSeeCost) {
                $pdo->prepare(
                    "UPDATE ops_boat_daily_closings
                     SET food_order_egp = ?, fresh_produce_egp = ?, ice_egp = ?, fuel_egp = ?, boat_rent_egp = ?,
                         step3_transfer_food_done = 1, current_step = MAX(current_step, 4),
                         status = CASE WHEN status = 'CLOSED' THEN 'CLOSED' ELSE 'IN_PROGRESS' END,
                         updated_by = ?, updated_at = ?
                     WHERE trip_date = ? AND boat_code = ?"
                )->execute([
                    max(0.0, (float) ($in['food_order_egp'] ?? 0.0)),
                    max(0.0, (float) ($in['fresh_produce_egp'] ?? 0.0)),
                    max(0.0, (float) ($in['ice_egp'] ?? 0.0)),
                    max(0.0, (float) ($in['fuel_egp'] ?? 0.0)),
                    max(0.0, (float) ($in['boat_rent_egp'] ?? 0.0)),
                    $actor, $nowIso, $tripDate, $boatCode,
                ]);
            } else {
                $pdo->prepare(
                    "UPDATE ops_boat_daily_closings
                     SET step3_transfer_food_done = 1, current_step = MAX(current_step, 4),
                         status = CASE WHEN status = 'CLOSED' THEN 'CLOSED' ELSE 'IN_PROGRESS' END,
                         updated_by = ?, updated_at = ?
                     WHERE trip_date = ? AND boat_code = ?"
                )->execute([$actor, $nowIso, $tripDate, $boatCode]);
            }
        } elseif ($step === 4) {
            $notes = trim((string) ($in['closing_notes'] ?? ''));
            $pGuide = trim((string) ($in['photo_guide_name'] ?? ''));
            if ($canSeeCost) {
                $pLe  = max(0.0, (float) ($in['photo_sales_le'] ?? 0.0));
                $pUsd = max(0.0, (float) ($in['photo_sales_usd'] ?? 0.0));
                $pEur = max(0.0, (float) ($in['photo_sales_eur'] ?? 0.0));
                $pGbp = max(0.0, (float) ($in['photo_sales_gbp'] ?? 0.0));
                $cPct = isset($in['photo_center_pct']) ? max(0.0, min(100.0, (float) $in['photo_center_pct'])) : 50.0;
                $gPct = isset($in['photo_guide_pct']) ? max(0.0, min(100.0, (float) $in['photo_guide_pct'])) : 10.0;

                $pdo->prepare(
                    "UPDATE ops_boat_daily_closings
                     SET photo_sales_le = ?, photo_sales_usd = ?, photo_sales_eur = ?, photo_sales_gbp = ?,
                         photo_center_pct = ?, photo_guide_pct = ?, photo_guide_name = ?, closing_notes = ?,
                         step4_guides_photo_done = 1,
                         status = CASE WHEN status = 'CLOSED' THEN 'CLOSED' ELSE 'READY' END,
                         updated_by = ?, updated_at = ?
                     WHERE trip_date = ? AND boat_code = ?"
                )->execute([
                    $pLe, $pUsd, $pEur, $pGbp, $cPct, $gPct, $pGuide, $notes,
                    $actor, $nowIso, $tripDate, $boatCode,
                ]);
            } else {
                $pdo->prepare(
                    "UPDATE ops_boat_daily_closings
                     SET photo_guide_name = ?, closing_notes = ?, step4_guides_photo_done = 1,
                         status = CASE WHEN status = 'CLOSED' THEN 'CLOSED' ELSE 'READY' END,
                         updated_by = ?, updated_at = ?
                     WHERE trip_date = ? AND boat_code = ?"
                )->execute([$pGuide, $notes, $actor, $nowIso, $tripDate, $boatCode]);
            }
        }

        if ($finalize) {
            $pdo->prepare(
                "UPDATE ops_boat_daily_closings
                 SET status = 'CLOSED',
                     step1_collect_done = 1,
                     step2_utility_done = 1,
                     step3_transfer_food_done = 1,
                     step4_guides_photo_done = 1,
                     closed_by = ?, closed_at = ?, updated_by = ?, updated_at = ?
                 WHERE trip_date = ? AND boat_code = ?"
            )->execute([$actor, $nowIso, $actor, $nowIso, $tripDate, $boatCode]);

            $pdo->prepare(
                "UPDATE reservations_fact
                 SET boat_closed_flag = 1
                 WHERE trip_date = ? AND (UPPER(TRIM(executor)) = ? OR UPPER(TRIM(vessel_code)) = ?)"
            )->execute([$tripDate, $boatCode, $boatCode]);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    if (function_exists('sc_erp_audit')) {
        sc_erp_audit($pdo, $actor, (string) ($user['role_code'] ?? ''), $finalize ? 'FINALIZE_BOAT_CLOSING' : "SAVE_BOAT_CLOSING_STEP_{$step}", 'BOAT_CLOSING', "{$tripDate}:{$boatCode}");
    }

    return sc_erp_build_boat_closing_workspace($pdo, ['date' => $tripDate, 'boat' => $boatCode], $user, $perms);
}

/**
 * Build `لنا وعلينا` (`receivables_payables_overview`) — 2-Column Executive "To Receive vs. To Pay" Sheet.
 */
function sc_erp_build_receivables_payables_overview(PDO $pdo, array $filters, array $user, array $perms): array
{
    sc_erp_ensure_v322_schema($pdo);
    if (!sc_erp_can_view_trip_costs($user, $perms)) {
        throw new RuntimeException('FORBIDDEN: Receivables & Payables (لنا وعلينا) is restricted to Owners, GM & Accounting.');
    }

    sc_erp_v322_sync_pending_deposits_to_handovers($pdo);

    // 1. RECEIVABLES (`فلوس لنا — نستلمها`)
    // 1A. B2B Tour Operators & Corporate Clients (`العملاء`)
    $b2bClients = [];
    $b2bTotalEgp = 0.0;
    try {
        $cpClients = $pdo->query(
            "SELECT code, name_en, name_ar, current_balance_egp
             FROM counterparties
             WHERE UPPER(party_type) IN ('AGENCY_AR', 'CLIENT', 'B2B_CLIENT', 'AR_CLIENT') OR code LIKE 'AR_%'
             ORDER BY ABS(current_balance_egp) DESC"
        )->fetchAll();
        foreach ($cpClients as $c) {
            $bal = abs((float) ($c['current_balance_egp'] ?? 0.0));
            if ($bal < 1.0) {
                continue;
            }
            $b2bTotalEgp += $bal;
            $b2bClients[] = [
                'code'       => (string) $c['code'],
                'name'       => (string) (($c['name_ar'] ?: $c['name_en']) ?: $c['code']),
                'name_en'    => (string) ($c['name_en'] ?: $c['code']),
                'amount_egp' => round($bal, 2),
            ];
        }
    } catch (Throwable $e) {
    }
    // Include live B2B voucher unpaid rest if not already captured
    try {
        $liveB2bRest = (float) $pdo->query(
            "SELECT COALESCE(SUM(MAX(0, COALESCE(rest_egp_equiv, 0) - COALESCE(collected_rest_egp, 0))), 0) FROM reservations_fact
             WHERE (COALESCE(ar_client_code, '') != '' OR UPPER(COALESCE(seller_type, '')) = 'B2B_AGENCY' OR UPPER(COALESCE(booking_channel_mode, '')) = 'B2B_CLIENT')
               AND UPPER(COALESCE(booking_state, 'EXECUTED')) NOT LIKE 'CANCEL%'
               AND COALESCE(rest_egp_equiv, 0) > COALESCE(collected_rest_egp, 0)"
        )->fetchColumn();
        if ($liveB2bRest > 0 && $b2bTotalEgp < 1.0) {
            $b2bTotalEgp += $liveB2bRest;
        }
    } catch (Throwable $e) {
    }

    // 1B. Open Rest on Executed Direct/Seller Reservations (`باقي حجوزات منفذة لم يُحصّل`)
    $openRestEgp = (float) ($pdo->query(
        "SELECT COALESCE(SUM(MAX(0, COALESCE(rest_egp_equiv, 0) - COALESCE(collected_rest_egp, 0))), 0) FROM reservations_fact
         WHERE NOT (COALESCE(ar_client_code, '') != '' OR UPPER(COALESCE(seller_type, '')) = 'B2B_AGENCY' OR UPPER(COALESCE(booking_channel_mode, '')) = 'B2B_CLIENT')
           AND UPPER(COALESCE(booking_state, 'EXECUTED')) = 'EXECUTED'
           AND trip_date <= '2026-12-29'
           AND COALESCE(rest_egp_equiv, 0) > COALESCE(collected_rest_egp, 0)"
    )->fetchColumn() ?: 0.0);
    $openRestCnt = (int) ($pdo->query(
        "SELECT COUNT(*) FROM reservations_fact
         WHERE NOT (COALESCE(ar_client_code, '') != '' OR UPPER(COALESCE(seller_type, '')) = 'B2B_AGENCY' OR UPPER(COALESCE(booking_channel_mode, '')) = 'B2B_CLIENT')
           AND UPPER(COALESCE(booking_state, 'EXECUTED')) = 'EXECUTED'
           AND trip_date <= '2026-12-29'
           AND COALESCE(rest_egp_equiv, 0) > COALESCE(collected_rest_egp, 0)"
    )->fetchColumn() ?: 0);

    // 1C. Cash Held by Staff / Boats Pending Safe Receipt (`وارد في انتظار أمين الخزنة`)
    $pendingSafeEgp = (float) ($pdo->query("SELECT COALESCE(SUM(amount_egp_equiv), 0) FROM safe_pending_handovers WHERE status = 'PENDING'")->fetchColumn() ?: 0.0);
    $pendingSafeCnt = (int) ($pdo->query("SELECT COUNT(*) FROM safe_pending_handovers WHERE status = 'PENDING'")->fetchColumn() ?: 0);

    $toReceiveCategories = [
        [
            'key'        => 'B2B_CLIENTS',
            'title_ar'   => 'الشركات وعملاء B2B (العملاء)',
            'title_en'   => 'B2B Companies & Tour Operators',
            'sub_ar'     => count($b2bClients) . ' شركة / وكيل سياحي (مثل درويش، بالما، ديسكفري)',
            'sub_en'     => count($b2bClients) . ' Active B2B Client Ledgers',
            'amount_egp' => round($b2bTotalEgp, 2),
            'target_tab' => 'accounts_hub',
            'filter_arg' => 'CLIENT',
            'top_items'  => array_slice($b2bClients, 0, 5),
        ],
        [
            'key'        => 'OPEN_VOUCHER_REST',
            'title_ar'   => 'باقي الحجوزات المنفذة (Open Rest)',
            'title_en'   => 'Uncollected Rest on Executed Trips',
            'sub_ar'     => $openRestCnt . ' فوتشر منفذ عليه باقي للتحصيل',
            'sub_en'     => $openRestCnt . ' Executed Vouchers with Open Rest',
            'amount_egp' => round($openRestEgp, 2),
            'target_tab' => 'vouchers_ops',
            'filter_arg' => 'OPEN_REST',
            'top_items'  => [],
        ],
        [
            'key'        => 'SAFE_PENDING_CUSTODY',
            'title_ar'   => 'عُهد وتحصيلات في انتظار أمين الخزنة',
            'title_en'   => 'Collections Pending Safe Cashier Receipt',
            'sub_ar'     => $pendingSafeCnt . ' حركة تحصيل مع الكباتن والمناديب',
            'sub_en'     => $pendingSafeCnt . ' Pending Handovers to Safe',
            'amount_egp' => round($pendingSafeEgp, 2),
            'target_tab' => 'treasury_safe',
            'filter_arg' => 'PENDING',
            'top_items'  => [],
        ],
    ];

    // 2. PAYABLES (`فلوس علينا — ندفعها`)
    // 2A. Excursion & Safari Suppliers (`الموردون`) vs Transfer Suppliers (`الترانسفير`)
    $excursionSups = [];
    $excursionSupTotal = 0.0;
    $transferSups = [];
    $transferSupTotal = 0.0;

    try {
        $cpSups = $pdo->query(
            "SELECT code, name_en, name_ar, current_balance_egp
             FROM counterparties
             WHERE UPPER(party_type) IN ('SUPPLIER_AP', 'SUPPLIER', 'VENDOR', 'AP_SUPPLIER') OR code LIKE 'AP_%'
             ORDER BY ABS(current_balance_egp) DESC"
        )->fetchAll();
        foreach ($cpSups as $s) {
            $bal = abs((float) ($s['current_balance_egp'] ?? 0.0));
            if ($bal < 1.0) {
                continue;
            }
            $cUp = strtoupper((string) $s['code']);
            $item = [
                'code'       => (string) $s['code'],
                'name'       => (string) (($s['name_ar'] ?: $s['name_en']) ?: $s['code']),
                'name_en'    => (string) ($s['name_en'] ?: $s['code']),
                'amount_egp' => round($bal, 2),
            ];
            if (str_contains($cUp, 'HANY') || str_contains($cUp, 'ARAYSHI') || str_contains($cUp, 'HIACE') || str_contains($cUp, 'H_S') || str_contains($cUp, 'TRANS')) {
                $transferSupTotal += $bal;
                $transferSups[] = $item;
            } else {
                $excursionSupTotal += $bal;
                $excursionSups[] = $item;
            }
        }
    } catch (Throwable $e) {
    }

    // 2B. Accrued Tourist Services Invoices (`فواتير الخدمات السياحية الآجلة — السقالة والمحمية`)
    $utilUnpaidEgp = (float) ($pdo->query('SELECT COALESCE(SUM(MAX(0, amount_egp - paid_egp)), 0) FROM tourist_utility_entries WHERE amount_egp > paid_egp')->fetchColumn() ?: 0.0);

    // 2C. Divers & Guides Unpaid Wages/Commissions (`الجياد والغواصين`)
    $diversUnpaidEgp = 0.0;
    try {
        $divAllocNet = (float) $pdo->query(
            'SELECT COALESCE(SUM(MAX(0, COALESCE(daily_wage_egp,0) + COALESCE(intro_comm_egp,0) + COALESCE(cert_or_course_comm_egp,0) + COALESCE(other_adj_egp,0) - COALESCE(paid_egp,0))), 0)
             FROM boat_daily_diver_allocations'
        )->fetchColumn();
        $divExtraComm = (float) $pdo->query('SELECT COALESCE(SUM(COALESCE(diver_comm_egp, 0)), 0) FROM boat_daily_extra_dives')->fetchColumn();
        $diversUnpaidEgp = $divAllocNet + $divExtraComm;
    } catch (Throwable $e) {
    }

    // 2D. Sales Representatives Earned Commissions (`عمولة البائعين`)
    $sellerCommDueEgp = 0.0;
    try {
        $totEarnedComm = (float) $pdo->query("SELECT COALESCE(SUM(commission_egp), 0) FROM seller_commissions_ledger")->fetchColumn();
        $totAdvComm    = (float) $pdo->query("SELECT COALESCE(SUM(amount_egp), 0) FROM seller_commission_advances WHERE UPPER(COALESCE(status, 'APPROVED')) = 'APPROVED'")->fetchColumn();
        $sellerCommDueEgp = max(0.0, $totEarnedComm - $totAdvComm);
    } catch (Throwable $e) {
    }

    $toPayCategories = [
        [
            'key'        => 'EXCURSION_SUPPLIERS',
            'title_ar'   => 'موردو الرحلات والسفاري (الموردون)',
            'title_en'   => 'Safari & Excursion Suppliers',
            'sub_ar'     => count($excursionSups) . ' مورد رحلات خارجية وسفاري (صافي بعد الباقي المحصل)',
            'sub_en'     => count($excursionSups) . ' External Excursion Suppliers',
            'amount_egp' => round($excursionSupTotal, 2),
            'target_tab' => 'suppliers_costs_hub',
            'filter_arg' => 'SUPPLIER',
            'top_items'  => array_slice($excursionSups, 0, 5),
        ],
        [
            'key'        => 'TRANSFER_SUPPLIERS',
            'title_ar'   => 'سيارات وباصات الترانسفير (الترانسفير)',
            'title_en'   => 'Transfer Bus Suppliers',
            'sub_ar'     => 'هاني خضر • العرايشي • إيجار وتشغيل الباصات',
            'sub_en'     => 'Hany Khadr • El-Arayshi • Bus Fleet',
            'amount_egp' => round($transferSupTotal, 2),
            'target_tab' => 'accounts_hub',
            'filter_arg' => 'SUPPLIER',
            'top_items'  => array_slice($transferSups, 0, 4),
        ],
        [
            'key'        => 'TOURIST_UTILITIES_DUE',
            'title_ar'   => 'فواتير الخدمات السياحية (السقالة والمحمية)',
            'title_en'   => 'Accrued Jetty & Tourist Utility Invoices',
            'sub_ar'     => 'فواتير سقالة ترافكو والرسوم الآجلة المتبقية للصرف',
            'sub_en'     => 'Unpaid Travco Jetty & Utility Statements',
            'amount_egp' => round($utilUnpaidEgp, 2),
            'target_tab' => 'tourist_utilities',
            'filter_arg' => 'JETTY',
            'top_items'  => [],
        ],
        [
            'key'        => 'DIVERS_GUIDES_DUE',
            'title_ar'   => 'مستحقات وعمولات الغواصين (الجياد)',
            'title_en'   => 'Divers & Dive Guides Commissions',
            'sub_ar'     => 'عمولات الغواصين المعينين (5th+) والفري لانس (1st+) والإكسترا',
            'sub_en'     => 'Permanent (5th+) & Freelance (1st+) Diver Ledgers',
            'amount_egp' => round($diversUnpaidEgp, 2),
            'target_tab' => 'diver_ledgers',
            'filter_arg' => 'ALL',
            'top_items'  => [],
        ],
        [
            'key'        => 'SELLER_COMMISSIONS_DUE',
            'title_ar'   => 'عمولات مناديب المبيعات (عمولة البائعين)',
            'title_en'   => 'Sales Representatives Commissions',
            'sub_ar'     => 'صافي عمولات الحجوزات المنفذة بعد خصم السُلف',
            'sub_en'     => 'Net Earned Commissions Less Advances',
            'amount_egp' => round($sellerCommDueEgp, 2),
            'target_tab' => 'seller_wallet',
            'filter_arg' => 'ALL',
            'top_items'  => [],
        ],
    ];

    $totalToReceive = array_reduce($toReceiveCategories, static fn (float $c, array $x) => $c + (float) $x['amount_egp'], 0.0);
    $totalToPay     = array_reduce($toPayCategories, static fn (float $c, array $x) => $c + (float) $x['amount_egp'], 0.0);
    $netDiff        = $totalToReceive - $totalToPay;

    return [
        'ok'               => true,
        'summary'          => [
            'to_receive_egp' => round($totalToReceive, 2),
            'to_pay_egp'     => round($totalToPay, 2),
            'net_diff_egp'   => round($netDiff, 2),
            'is_positive'    => $netDiff >= 0,
        ],
        'to_receive_items' => $toReceiveCategories,
        'to_pay_items'     => $toPayCategories,
        'generated_at'     => gmdate('Y-m-d\TH:i:s\Z'),
    ];
}

/**
 * Set Excel Cell/Row Highlight Swatch (`ops_row_color`) on one or more `reservations_fact` rows.
 */
function sc_erp_ops_set_row_color(PDO $pdo, array $in, array $user): array
{
    sc_erp_ensure_v322_schema($pdo);
    $allowedColors = ['', 'yellow', 'green', 'blue', 'pink', 'orange', 'purple', 'gray'];
    $color = strtolower(trim((string) ($in['color'] ?? '')));
    if (!in_array($color, $allowedColors, true)) {
        throw new InvalidArgumentException('Unsupported row highlight color.');
    }

    $ids = [];
    if (!empty($in['reservation_ids']) && is_array($in['reservation_ids'])) {
        foreach ($in['reservation_ids'] as $v) {
            $id = (int) $v;
            if ($id > 0) {
                $ids[] = $id;
            }
        }
    } elseif (!empty($in['reservation_id'])) {
        $id = (int) $in['reservation_id'];
        if ($id > 0) {
            $ids[] = $id;
        }
    }
    $ids = array_values(array_unique($ids));
    if (!$ids) {
        throw new InvalidArgumentException('At least one reservation_id is required.');
    }

    $ph = implode(',', array_fill(0, count($ids), '?'));
    $params = array_merge([$color], $ids);
    $pdo->prepare("UPDATE reservations_fact SET ops_row_color = ? WHERE id IN ({$ph})")->execute($params);

    return [
        'ok'            => true,
        'color'         => $color,
        'updated_count' => count($ids),
        'updated_ids'   => $ids,
    ];
}

/**
 * Lightweight Pending Action & Approval Counters for the `60px` AllEasy Sidebar Rail Badges & Home Exception Strip.
 */
function sc_erp_build_pending_approvals_strip(PDO $pdo, array $user, array $perms): array
{
    sc_erp_ensure_v322_schema($pdo);
    $canSeeCost = sc_erp_can_view_trip_costs($user, $perms);
    $hasOps     = function_exists('sc_erp_user_has_operation_role') ? sc_erp_user_has_operation_role($user, $perms) : false;

    $out = [
        'pending_safe_handovers_count' => 0,
        'pending_safe_handovers_egp'   => 0.0,
        'pending_suppliers_count'      => 0,
        'pending_bonuses_count'        => 0,
        'unclosed_boats_count'         => 0,
        'unclosed_boats_date'          => '',
        'utility_unpaid_invoices_egp'  => 0.0,
        'total_action_badges'          => 0,
    ];

    // Unclosed boats on latest operating date
    if ($hasOps || $canSeeCost) {
        try {
            $refDt = (string) ($pdo->query("SELECT trip_date FROM reservations_fact WHERE trip_date != '' AND trip_date <= '2026-12-31' AND UPPER(COALESCE(booking_state, 'EXECUTED')) NOT LIKE 'CANCEL%' ORDER BY trip_date DESC LIMIT 1")->fetchColumn() ?: '');
            if ($refDt !== '') {
                $out['unclosed_boats_date'] = $refDt;
                $bSt = $pdo->prepare("SELECT DISTINCT UPPER(TRIM(COALESCE(NULLIF(executor, ''), vessel_code))) FROM reservations_fact WHERE trip_date = ? AND UPPER(COALESCE(booking_state, 'EXECUTED')) NOT LIKE 'CANCEL%'");
                $bSt->execute([$refDt]);
                $activeSeaBoats = [];
                foreach ($bSt->fetchAll(PDO::FETCH_COLUMN) as $rb) {
                    $c = function_exists('sc_erp_canonicalize_executor_key') ? sc_erp_canonicalize_executor_key((string) $rb) : strtoupper((string) $rb);
                    if (sc_erp_v322_is_sea_boat_code($c)) {
                        $activeSeaBoats[$c] = true;
                    }
                }
                if ($activeSeaBoats) {
                    $clSt = $pdo->prepare("SELECT UPPER(boat_code) FROM ops_boat_daily_closings WHERE trip_date = ? AND status = 'CLOSED'");
                    $clSt->execute([$refDt]);
                    foreach ($clSt->fetchAll(PDO::FETCH_COLUMN) as $cb) {
                        unset($activeSeaBoats[(string) $cb]);
                    }
                    $out['unclosed_boats_count'] = count($activeSeaBoats);
                }
            }
        } catch (Throwable $e) {
        }
    }

    if ($canSeeCost || in_array('safe.view_balances', $perms, true)) {
        try {
            sc_erp_v322_sync_pending_deposits_to_handovers($pdo);
            $shRow = $pdo->query("SELECT COUNT(*) AS cnt, COALESCE(SUM(amount_egp_equiv), 0) AS egp FROM safe_pending_handovers WHERE status = 'PENDING'")->fetch();
            $out['pending_safe_handovers_count'] = (int) ($shRow['cnt'] ?? 0);
            $out['pending_safe_handovers_egp']   = round((float) ($shRow['egp'] ?? 0.0), 2);
        } catch (Throwable $e) {
        }
    }

    if ($canSeeCost) {
        try {
            $out['pending_suppliers_count'] = (int) ($pdo->query("SELECT COUNT(*) FROM suppliers_directory WHERE is_active = 1 AND UPPER(COALESCE(verification_status, 'VERIFIED')) = 'PENDING_ACCOUNTING'")->fetchColumn() ?: 0);
        } catch (Throwable $e) {
        }
        try {
            $out['pending_bonuses_count'] = (int) ($pdo->query("SELECT COUNT(*) FROM staff_bonuses_allowances WHERE UPPER(COALESCE(status, '')) = 'PENDING'")->fetchColumn() ?: 0);
        } catch (Throwable $e) {
        }
        try {
            $out['utility_unpaid_invoices_egp'] = round((float) ($pdo->query('SELECT COALESCE(SUM(MAX(0, amount_egp - paid_egp)), 0) FROM tourist_utility_entries WHERE amount_egp > paid_egp')->fetchColumn() ?: 0.0), 2);
        } catch (Throwable $e) {
        }
    }

    $out['total_action_badges'] = $out['pending_safe_handovers_count']
        + $out['pending_suppliers_count']
        + $out['pending_bonuses_count']
        + $out['unclosed_boats_count'];

    return $out;
}
