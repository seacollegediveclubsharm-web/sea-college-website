<?php
declare(strict_types=1);

/**
 * Sea College Dive Club ERP v3.18 —
 * 1) Strict Cost & Finance Visibility Gate (`OWNER_ADMIN`, `GENERAL_MANAGER`, `CHIEF_ACCOUNTANT`, `ACCOUNTING_MANAGER` ONLY).
 * 2) Dedicated & Combinable Roles:
 *    - `RESERVATION_AGENT` (Reservation Desk — fast offline voucher entry, category/supplier grouping, zero cost/finance data)
 *    - `OPERATION_AGENT` (Operations Desk — boats/zodiacs/speedboats dispatch, Permanent vs Freelance diver allocation, extra dives count without prices)
 *    - `RESERVATION_OPERATION` + per-user `user_extra_permissions` (combining both roles for one agent or keeping them separated)
 *    - `GENERAL_MANAGER` & `ACCOUNTING_MANAGER`
 * 3) Divers Directory (Permanent Salaried vs Freelance), Boat Daily Ops & Diver Allocation Board, Onboard Extra Dives,
 *    and Separated Permanent vs Freelance Diver Commission Ledgers matching November 2026 Drive Sheets.
 */

function sc_erp_can_view_trip_costs(array $user, array $perms): bool
{
    $role = strtoupper((string) ($user['role_code'] ?? ''));
    if (in_array($role, ['OWNER_ADMIN', 'GENERAL_MANAGER', 'CHIEF_ACCOUNTANT', 'ACCOUNTING_MANAGER', 'ACCOUNTANT'], true)) {
        return true;
    }
    return in_array('finance.view_costs', $perms, true);
}

function sc_erp_is_reservation_or_operation_desk_only(array $user, array $perms): bool
{
    if (sc_erp_can_view_trip_costs($user, $perms)) {
        return false;
    }
    $role = strtoupper((string) ($user['role_code'] ?? ''));
    if (in_array($role, ['RESERVATION_AGENT', 'OPERATION_AGENT', 'RESERVATION_OPERATION', 'OPERATIONS_MANAGER', 'TECHNICAL_MANAGER'], true)) {
        return true;
    }
    return in_array('res.manage_bookings', $perms, true) || in_array('ops.allocate_divers_extras', $perms, true);
}

function sc_erp_can_view_online_seller_revenues(array $user, array $perms): bool
{
    $uname = strtolower(trim((string) ($user['username'] ?? '')));
    if ($uname === 'ahmed.nasr') {
        return false;
    }
    if (sc_erp_can_view_trip_costs($user, $perms)) {
        return true;
    }
    $rc = strtoupper(trim((string) ($user['role_code'] ?? '')));
    if (in_array($rc, ['ONLINE_SELLER', 'CUSTOMER_CARE', 'MARKETING_DIRECTOR'], true)) {
        return true;
    }
    if (sc_erp_is_reservation_or_operation_desk_only($user, $perms)) {
        return false;
    }
    if (in_array($rc, [
        'OPERATIONS_MANAGER', 'RESERVATION_AGENT', 'OPERATION_AGENT', 'RESERVATION_OPERATION',
        'TECHNICAL_MANAGER', 'JETTY_SUPERVISOR', 'JETTY_DISPATCH', 'BOAT_CAPTAIN_CREW',
        'DIVE_INSTRUCTOR', 'SALES_REP', 'GUEST_CUSTOMER', 'FLEET_PARTNER', 'CASHIER_TREASURY',
    ], true)) {
        return false;
    }
    return in_array('bi.view_executive', $perms, true) || in_array('gl.view_all_ledgers', $perms, true);
}

/**
 * Remove Online Seller revenue/currency figures from notification text for Reservation & Dispatch accounts.
 *
 * @param array<string,mixed> $r
 * @param array<string,mixed> $user
 * @param list<string>        $perms
 * @return array<string,mixed>
 */
function sc_erp_scrub_notification_row_for_role(array $r, array $user, array $perms): array
{
    if (sc_erp_can_view_online_seller_revenues($user, $perms) && !sc_erp_is_reservation_or_operation_desk_only($user, $perms)) {
        return $r;
    }
    $nType = strtoupper((string) ($r['notif_type'] ?? ''));
    $hay   = (string) (($r['title_en'] ?? '') . ' ' . ($r['title_ar'] ?? '') . ' ' . ($r['body_en'] ?? '') . ' ' . ($r['body_ar'] ?? '') . ' ' . ($r['voucher_no'] ?? ''));
    $isOnlineNotif = in_array($nType, ['ONLINE_SALE_CONFIRMED', 'WEBSITE_BOOKING_REGISTERED', 'ONLINE_BOOKING'], true)
        || (bool) preg_match('/\bWEB-|Online|Website|أونلاين|الموقع/ui', $hay);
    if (!$isOnlineNotif) {
        return $r;
    }
    $stripMoney = static function (string $txt): string {
        $s = $txt;
        $s = (string) preg_replace('/\(\s*(?:€|EUR\s*)[0-9][0-9.,]*[^)]*\)/u', '', $s);
        $s = (string) preg_replace('/\(\s*[0-9][0-9.,]*\s*(?:EGP|EUR|USD|GBP|LE|ج\.م)[^)]*\)/u', '', $s);
        $s = (string) preg_replace('/(?:\s*(?:—|-|•)\s*)?(?:€|EUR\s*)[0-9][0-9.,]*/u', '', $s);
        $s = (string) preg_replace('/(?:\s*(?:—|-|•)\s*)?[0-9][0-9.,]*\s*(?:EGP|EUR|USD|GBP|LE|ج\.م)/u', '', $s);
        $s = (string) preg_replace('/\s*\(\s*\)/u', '', $s);
        $s = (string) preg_replace('/\s{2,}/u', ' ', $s);
        return trim($s, " \t\n\r\0\x0B—-");
    };
    foreach (['title_en', 'title_ar', 'body_en', 'body_ar', 'title', 'body'] as $fk) {
        if (isset($r[$fk]) && is_string($r[$fk]) && $r[$fk] !== '') {
            $r[$fk] = $stripMoney($r[$fk]);
        }
    }
    return $r;
}

function sc_erp_user_has_reservation_role(array $user, array $perms): bool
{
    return in_array('res.manage_bookings', $perms, true) || in_array('sales.create_voucher', $perms, true);
}

function sc_erp_user_has_operation_role(array $user, array $perms): bool
{
    return in_array('ops.allocate_divers_extras', $perms, true)
        || in_array('ops.assign_boat_driver', $perms, true)
        || in_array('ops.view_manifests', $perms, true);
}

function sc_erp_ensure_v318_schema(PDO $pdo): void
{
    static $initialized = [];
    $dbKey = spl_object_id($pdo);
    if (isset($initialized[$dbKey])) {
        return;
    }
    $initialized[$dbKey] = true;

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS user_extra_permissions (
            username TEXT NOT NULL,
            perm_code TEXT NOT NULL,
            granted_by TEXT NOT NULL DEFAULT 'SYSTEM',
            granted_at TEXT NOT NULL DEFAULT '',
            PRIMARY KEY (username, perm_code)
        );
        CREATE INDEX IF NOT EXISTS idx_uep_user ON user_extra_permissions(username);

        CREATE TABLE IF NOT EXISTS divers_directory (
            diver_code TEXT PRIMARY KEY,
            name_ar TEXT NOT NULL,
            name_en TEXT NOT NULL,
            employment_type TEXT NOT NULL DEFAULT 'PERMANENT',
            specialty TEXT NOT NULL DEFAULT 'DIVER',
            cdws_no TEXT NOT NULL DEFAULT '',
            linked_username TEXT NOT NULL DEFAULT '',
            branch_code TEXT NOT NULL DEFAULT 'ALL',
            daily_wage_egp REAL NOT NULL DEFAULT 0,
            daily_free_intro_quota INTEGER NOT NULL DEFAULT 4,
            intro_comm_rate_egp REAL NOT NULL DEFAULT 100,
            cert_dive_rate_egp REAL NOT NULL DEFAULT 250,
            extra_dive_comm_pct REAL NOT NULL DEFAULT 0.33,
            notes TEXT NOT NULL DEFAULT '',
            is_active INTEGER NOT NULL DEFAULT 1,
            updated_by TEXT NOT NULL DEFAULT 'SYSTEM',
            updated_at TEXT NOT NULL DEFAULT ''
        );
        CREATE INDEX IF NOT EXISTS idx_divers_emp_active ON divers_directory(employment_type, is_active);

        CREATE TABLE IF NOT EXISTS boat_daily_diver_allocations (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            trip_date TEXT NOT NULL,
            period_month TEXT NOT NULL,
            boat_code TEXT NOT NULL,
            branch_code TEXT NOT NULL DEFAULT 'JETTY',
            diver_code TEXT NOT NULL,
            employment_type TEXT NOT NULL DEFAULT 'PERMANENT',
            role_on_boat TEXT NOT NULL DEFAULT 'DIVER',
            snk_guided_pax INTEGER NOT NULL DEFAULT 0,
            intro1_executed INTEGER NOT NULL DEFAULT 0,
            intro2_executed INTEGER NOT NULL DEFAULT 0,
            total_intro_units INTEGER NOT NULL DEFAULT 0,
            cert_dives_executed INTEGER NOT NULL DEFAULT 0,
            free_intro_quota INTEGER NOT NULL DEFAULT 4,
            paid_intro_units INTEGER NOT NULL DEFAULT 0,
            intro_rate_egp REAL NOT NULL DEFAULT 100,
            intro_comm_egp REAL NOT NULL DEFAULT 0,
            daily_wage_egp REAL NOT NULL DEFAULT 0,
            cert_or_course_comm_egp REAL NOT NULL DEFAULT 0,
            other_adj_egp REAL NOT NULL DEFAULT 0,
            paid_egp REAL NOT NULL DEFAULT 0,
            notes TEXT NOT NULL DEFAULT '',
            allocated_by TEXT NOT NULL DEFAULT 'SYSTEM',
            updated_at TEXT NOT NULL DEFAULT ''
        );
        CREATE INDEX IF NOT EXISTS idx_bdda_date_boat ON boat_daily_diver_allocations(trip_date, boat_code);
        CREATE INDEX IF NOT EXISTS idx_bdda_month_type ON boat_daily_diver_allocations(period_month, employment_type);

        CREATE TABLE IF NOT EXISTS boat_daily_extra_dives (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            trip_date TEXT NOT NULL,
            period_month TEXT NOT NULL,
            boat_code TEXT NOT NULL,
            voucher_no TEXT NOT NULL DEFAULT '',
            hotel_name TEXT NOT NULL DEFAULT '',
            room_no TEXT NOT NULL DEFAULT '',
            guest_name TEXT NOT NULL DEFAULT '',
            extra_activity_type TEXT NOT NULL DEFAULT 'EXTRA_1_INTRO',
            extra_dives_count INTEGER NOT NULL DEFAULT 1,
            diver_code TEXT NOT NULL,
            collected_amount_orig REAL NOT NULL DEFAULT 0,
            collected_currency TEXT NOT NULL DEFAULT 'EUR',
            collected_egp_equiv REAL NOT NULL DEFAULT 0,
            payment_collector TEXT NOT NULL DEFAULT 'BOAT_CAPTAIN_GUIDE',
            diver_comm_pct REAL NOT NULL DEFAULT 0.33,
            diver_comm_egp REAL NOT NULL DEFAULT 0,
            pricing_status TEXT NOT NULL DEFAULT 'PENDING_ACCOUNTING',
            notes TEXT NOT NULL DEFAULT '',
            recorded_by TEXT NOT NULL DEFAULT 'SYSTEM',
            priced_by TEXT NOT NULL DEFAULT '',
            updated_at TEXT NOT NULL DEFAULT ''
        );
        CREATE INDEX IF NOT EXISTS idx_bded_date_boat ON boat_daily_extra_dives(trip_date, boat_code);
        CREATE INDEX IF NOT EXISTS idx_bded_month_diver ON boat_daily_extra_dives(period_month, diver_code);"
    );

    // 1) Permissions & Roles idempotent seed
    $permIns = $pdo->prepare('INSERT OR IGNORE INTO permissions (perm_code, module, name_en, name_ar) VALUES (?,?,?,?)');
    $newPerms = [
        ['finance.view_costs', 'FINANCE', 'View Full Trip & Supplier Costs, Margins & Extra Dive Amounts (Owners, GM, Chief Accountant, Accounting Manager Only)', 'عرض تكاليف الرحلات والموردين وهوامش الربح ومبالغ الإكسترا دايف (الملاك والمدير العام ومدير الحسابات والمحاسب الرئيسي فقط)'],
        ['res.manage_bookings', 'RESERVATIONS', 'Reservation Desk — Fast Offline Voucher Entry, Trip Grouping & Seller Attribution (No Cost/Finance Data)', 'مكتب الحجز — إدخال الفوتشرات وتجميع الرحلات بدون عرض التكاليف والأرباح'],
        ['ops.allocate_divers_extras', 'OPERATIONS', 'Operation Desk — Allocate Boats, Permanent/Freelance Divers & Onboard Extra Dives Count (No Cost/Price Data)', 'مكتب التشغيل — توزيع المراكب والغواصين الدائمين والفري لانس وإحصاء الإكسترا دايف بدون مبالغ مالية'],
    ];
    foreach ($newPerms as $np) {
        $permIns->execute($np);
    }

    $roleIns = $pdo->prepare('INSERT OR IGNORE INTO roles (role_code, name_en, name_ar, department, hierarchy_level, default_dashboard, description_en, description_ar) VALUES (?,?,?,?,?,?,?,?)');
    $newRoles = [
        ['GENERAL_MANAGER', 'General Manager', 'المدير العام', 'EXECUTIVE', 95, 'exec_bi', 'General Manager with full operational, reservation, accounting & trip cost visibility', 'المدير العام بصلاحية كاملة على التشغيل والحجوزات والتكاليف والتقارير'],
        ['ACCOUNTING_MANAGER', 'Accounting Manager', 'مدير الحسابات', 'FINANCE', 85, 'accounting_gl', 'Accounting Manager overseeing GL ledgers, supplier invoices, diver commissions, and full trip costs', 'مدير الحسابات المسؤول عن الدفاتر المحاسبية وفواتير الموردين وعمولات الغواصين وتكاليف الرحلات'],
        ['TECHNICAL_MANAGER', 'Technical Manager — Diving Center', 'المدير الفني لمركز الغوص', 'OPERATIONS', 65, 'boat_divers_ops', 'Diving Center Technical Manager overseeing dive safety, CDWS/PADI standards, boats/divers allocation, onboard extra dive counts, and dive gear inventory with ZERO financial/cost visibility', 'المدير الفني لمركز الغوص المسؤول عن الإشراف الفني والغواصين وتوزيع المراكب واللنشات وجرد معدات الغوص بدون عرض التكاليف أو الأرباح'],
        ['RESERVATION_AGENT', 'Reservation Agent', 'موظف الحجز وإدخال الفوتشرات', 'RESERVATIONS', 54, 'vouchers_ops', 'Dedicated Reservation Desk Agent for fast offline voucher entry & trip grouping with ZERO financial/cost visibility', 'موظف الحجز المختص بإدخال الفوتشرات الورقية والرحلات وتوزيع الأنشطة والباقي بدون عرض التكاليف أو الأرباح'],
        ['OPERATION_AGENT', 'Operation & Dispatch Agent', 'مسؤول التشغيل وتوزيع المراكب والغواصين', 'OPERATIONS', 58, 'vouchers_ops', 'Dedicated Operations Agent allocating boats, zodiacs, divers (Permanent/Freelance), and recording onboard extra dive counts with ZERO price/cost visibility', 'مسؤول التشغيل المختص بتوزيع المراكب واللنشات والغواصين (دائم/فري لانس) وعدد الإكسترا دايف بدون مبالغ مالية'],
        ['RESERVATION_OPERATION', 'Reservation & Operation Combined', 'مسؤول الحجز والتشغيل المشترك', 'OPERATIONS', 60, 'vouchers_ops', 'Combined Reservation + Operation Agent handling both fast voucher entry and boat/diver dispatch with ZERO trip cost/finance visibility', 'موظف يجمع بين صلاحيتي الحجز والتشغيل وتوزيع المراكب والغواصين بدون أي بيانات مالية أو تكاليف'],
    ];
    foreach ($newRoles as $nr) {
        $roleIns->execute($nr);
    }

    $rbacAlreadySeeded = '';
    try {
        $stSeed = $pdo->query("SELECT setting_val FROM app_system_settings WHERE setting_key = 'v318_rbac_seeded' LIMIT 1");
        $rbacAlreadySeeded = (string) ($stSeed ? $stSeed->fetchColumn() : '');
    } catch (Throwable $e) {
        $rbacAlreadySeeded = '';
    }

    if ($rbacAlreadySeeded !== '3') {
        $rpIns = $pdo->prepare('INSERT OR IGNORE INTO role_permissions (role_code, perm_code) VALUES (?,?)');
        $grantMap = [
            'OWNER_ADMIN' => ['finance.view_costs', 'res.manage_bookings', 'ops.allocate_divers_extras'],
            'GENERAL_MANAGER' => ['finance.view_costs', 'bi.view_executive', 'bi.view_partner_fleet', 'gl.view_all_ledgers', 'hr.manage_payroll', 'safe.view_balances', 'ops.view_manifests', 'ops.assign_boat_driver', 'ops.allocate_divers_extras', 'res.manage_bookings', 'sales.create_voucher', 'crm.manage_leads_ads'],
            'CHIEF_ACCOUNTANT' => ['finance.view_costs', 'res.manage_bookings', 'ops.allocate_divers_extras'],
            'ACCOUNTING_MANAGER' => ['finance.view_costs', 'gl.view_all_ledgers', 'gl.post_journal', 'bi.view_executive', 'hr.manage_payroll', 'safe.view_balances', 'safe.record_tx', 'ops.view_manifests', 'ops.allocate_divers_extras', 'res.manage_bookings'],
            'TECHNICAL_MANAGER' => ['ops.view_manifests', 'ops.assign_boat_driver', 'ops.allocate_divers_extras', 'crew.view_own_manifest', 'jetty.manage_gear_photo', 'jetty.scan_boarding_collect_rest', 'res.manage_bookings', 'sales.create_voucher'],
            'RESERVATION_AGENT' => ['res.manage_bookings', 'sales.create_voucher'],
            'OPERATION_AGENT' => ['ops.view_manifests', 'ops.assign_boat_driver', 'ops.allocate_divers_extras'],
            'RESERVATION_OPERATION' => ['res.manage_bookings', 'sales.create_voucher', 'ops.view_manifests', 'ops.assign_boat_driver', 'ops.allocate_divers_extras'],
            'OPERATIONS_MANAGER' => ['res.manage_bookings', 'ops.allocate_divers_extras'],
        ];
        foreach ($grantMap as $rCode => $pList) {
            foreach ($pList as $pCode) {
                $rpIns->execute([$rCode, $pCode]);
            }
        }
        // Strictly guarantee finance.view_costs belongs ONLY to Owner / GM / Chief Accountant / Accounting Manager initially
        $pdo->exec("DELETE FROM role_permissions WHERE perm_code = 'finance.view_costs' AND role_code NOT IN ('OWNER_ADMIN', 'GENERAL_MANAGER', 'CHIEF_ACCOUNTANT', 'ACCOUNTING_MANAGER')");
        // Strictly guarantee Reservation & Dispatch (OPERATIONS_MANAGER / ahmed.nasr) NEVER holds Online CRM / Lead revenue permissions
        $pdo->exec("DELETE FROM role_permissions WHERE role_code = 'OPERATIONS_MANAGER' AND perm_code = 'crm.manage_leads_ads'");
        $pdo->exec("DELETE FROM user_extra_permissions WHERE LOWER(username) = 'ahmed.nasr' AND perm_code IN ('crm.manage_leads_ads', 'finance.view_costs')");
        try {
            $pdo->prepare("INSERT OR REPLACE INTO app_system_settings (setting_key, setting_val, updated_by, updated_at) VALUES ('v318_rbac_seeded', '3', 'SYSTEM', ?)")
                ->execute([gmdate('Y-m-d\TH:i:s\Z')]);
        } catch (Throwable $e) {}
    }

    // 2) Provision new role accounts cleanly (ONLY when missing so later requests cost < 0.3ms)
    $seedUsers = [
        ['gm.sharm', 'GmSea@2026', 'EMP_GM_01', 'General Manager (Sea College)', 'المدير العام — سي كوليدج', 'General Manager', 'المدير العام', 'GENERAL_MANAGER', 'ALL', 'ALL', ''],
        ['sebaey.acc', 'SebaiAcc@2026', 'EMP_ACC_02', 'Mohamed El-Sebaey (Accounting Manager)', 'محمد محمود السباعى (مدير الحسابات)', 'Accounting Manager', 'مدير الحسابات', 'ACCOUNTING_MANAGER', 'ALL', 'ALL', ''],
        ['capt.haitham', 'HaithamTech@2026', 'EMP_TECH_01', 'Capt. Haitham Elidey (Technical Manager — Diving Center)', 'كابتن هيثم العايدي (المدير الفني لمركز الغوص)', 'Technical Manager — Diving Center', 'المدير الفني لمركز الغوص', 'TECHNICAL_MANAGER', 'ALL', 'ALL', 'CAPT.HAITHAM'],
        ['res.agent', 'ResAgent@2026', 'EMP_RES_01', 'Reservation Desk Agent', 'موظف مكتب الحجز وإدخال الفوتشرات', 'Reservation Agent', 'موظف الحجز', 'RESERVATION_AGENT', 'ALL', 'ALL', 'RES'],
        ['omar.ops', 'OmarOps@2026', 'EMP_OPS_02', 'Omar Atef Abu Zeid (Operation)', 'عمر عاطف أبو زيد (مسؤول التشغيل)', 'Operations Dispatcher', 'مسؤول التشغيل والغواصين', 'OPERATION_AGENT', 'ALL', 'ALL', ''],
        ['res.ops', 'ResOps@2026', 'EMP_RO_01', 'Combined Reservation & Operation Desk', 'مسؤول الحجز والتشغيل المشترك', 'Reservation & Operation Specialist', 'مسؤول الحجز والتشغيل المشترك', 'RESERVATION_OPERATION', 'ALL', 'ALL', 'RES'],
    ];
    $existingNewUsers = array_flip(array_map('strtolower', array_column(
        $pdo->query("SELECT username FROM users WHERE LOWER(username) IN ('gm.sharm','sebaey.acc','capt.haitham','res.agent','omar.ops','res.ops')")->fetchAll(),
        'username'
    )));
    if (count($existingNewUsers) < count($seedUsers)) {
        $uIns = $pdo->prepare(
            'INSERT OR IGNORE INTO users
             (username, password_hash, pin_hint, emp_code, display_name_en, display_name_ar,
              role_code, branch_scope, vessel_scope, rep_scope, is_active, created_at,
              job_title_en, job_title_ar, phone, email, avatar_url, bio_notes, updated_at,
              referral_code, default_comm_insheet_pct, default_comm_outside_pct)
             VALUES (?,?,?,?,?,?, ?,?,?,?,1,?, ?,?,"",?,"","", "", "",0.10,0.25)'
        );
        $nowIso = gmdate('Y-m-d\TH:i:s\Z');
        foreach ($seedUsers as $su) {
            if (isset($existingNewUsers[strtolower($su[0])])) {
                continue;
            }
            $pwHash = password_hash($su[1], PASSWORD_DEFAULT);
            $emailAddr = strtolower($su[0]) . '@seacollegediveclub.com';
            $uIns->execute([
                $su[0], $pwHash, 'Staff Login', $su[2], $su[3], $su[4],
                $su[7], $su[8], $su[9], $su[10], $nowIso,
                $su[5], $su[6], $emailAddr,
            ]);
        }
    }

    // 3) Seed Permanent Salaried vs Freelance Divers Directory (Zero 14-digit National IDs!)
    $divCnt = (int) $pdo->query('SELECT COUNT(*) FROM divers_directory')->fetchColumn();
    if ($divCnt === 0) {
        $now = gmdate('Y-m-d\TH:i:s\Z');
        $dIns = $pdo->prepare(
            'INSERT OR IGNORE INTO divers_directory
             (diver_code, name_ar, name_en, employment_type, specialty, cdws_no, linked_username, branch_code,
              daily_wage_egp, daily_free_intro_quota, intro_comm_rate_egp, cert_dive_rate_egp, extra_dive_comm_pct,
              notes, is_active, updated_by, updated_at)
             VALUES (?,?,?,?,?,?,?,?, ?,?,?,?,?, ?,1,"SYSTEM",?)'
        );
        // Permanent Salaried Divers (`Sheet1` — `New Microsoft Excel Worksheet (3).xlsx` & `SALERY NOV 2026`):
        // Max 4 intro dives or 2 double intro dives per day covered by monthly salary; commission starts from 5th intro dive unit!
        $permDivers = [
            ['DIV_HAITHAM', 'ك/هيثم العايدي (CAPT. HAITHAM)', 'Capt. Haitham Elidey', 'INSTRUCTOR', 'CDWS-19558', 'capt.haitham', 'CYRENE', 0, 4, 100, 250, 0.33, 'Technical Manager of Diving Center — Permanent salaried instructor (max 4 intros/day covered by salary)'],
            ['DIV_SAMEH', 'ك/سامح عبدالوهاب (SAMEH)', 'Capt. Sameh Abdelwahab', 'INSTRUCTOR', 'CDWS-13992', 'capt.sameh', 'CYRENE', 0, 4, 100, 250, 0.33, 'Permanent salaried instructor — commission starts from 5th intro dive/day + 33% extra dive'],
            ['DIV_DOLPHIN', 'أحمد علي عبدالمتجلي - دولفين (DOLPHIN)', 'Ahmed Ali Dolphin', 'INSTRUCTOR', 'CDWS-19033', '', 'JETTY', 0, 4, 100, 250, 0.33, 'Permanent salaried instructor — max 4 intros/day (or 2 double intros), comm from 5th intro'],
            ['DIV_KAREEM', 'كريم أشرف فوزي الغمري (KAREEM)', 'Kareem Ashraf El-Ghamry', 'INSTRUCTOR', 'CDWS-20415', '', 'CYRENE', 0, 4, 100, 250, 0.33, 'Permanent salaried instructor — max 4 intros/day included in salary'],
            ['DIV_QNAWY', 'محمد أحمد بخيت - قناوي (QNAWY)', 'Mohamed Ahmed Qnawy', 'DIVER', 'CDWS-18420', '', 'JETTY', 0, 4, 100, 200, 0.33, 'Permanent salaried diver — max 4 intros/day included in salary'],
            ['DIV_MOSAB', 'مصعب أحمد موسى (MOSAB)', 'Mosab Ahmed Mousa', 'DIVER', 'CDWS-19510', '', 'JETTY', 0, 4, 100, 200, 0.33, 'Permanent salaried diver — max 4 intros/day included in salary'],
            ['DIV_REDA', 'ك/رضا سعيد (REDA)', 'Capt. Reda Saeed', 'INSTRUCTOR', 'CDWS-14102', '', 'JETTY', 0, 4, 100, 250, 0.33, 'Permanent salaried instructor — max 4 intros/day included in salary'],
            ['DIV_DARGHAM', 'ك/درغام (DARGHAM)', 'Capt. Dargham', 'INSTRUCTOR', 'CDWS-15220', '', 'CYRENE', 0, 4, 100, 250, 0.33, 'Permanent salaried instructor — max 4 intros/day included in salary'],
            ['DIV_SAYED_OTH', 'سيد عثمان (SAYED OTHMAN)', 'Sayed Othman', 'DIVER', 'CDWS-17880', '', 'JETTY', 0, 4, 100, 200, 0.33, 'Permanent salaried diver — max 4 intros/day included in salary'],
        ];
        foreach ($permDivers as $pd) {
            $dIns->execute([$pd[0], $pd[1], $pd[2], 'PERMANENT', $pd[3], $pd[4], $pd[5], $pd[6], $pd[7], $pd[8], $pd[9], $pd[10], $pd[11], $pd[12], $now]);
        }
        // Freelance Divers & Guides (`Sheet2` — `عمولات جياد الفرى لانس شهر نوفمبر`):
        // Commission is calculated per 1 intro dive starting from the 1st intro dive + optional daily wage!
        $freelanceDivers = [
            ['FL_MOSTAFA_GAD', 'مصطفى جاد (MOSTAFA GAD)', 'Mostafa Gad', 'DIVER', 'CDWS-21104', '', 'JETTY', 1000, 0, 100, 200, 0.33, 'Freelance diver — intro commission from 1st intro dive + daily boat fee'],
            ['FL_AHMED_HUSSEIN', 'أحمد حسين محمود - مدرب (AHMED HUSSEIN)', 'Ahmed Hussein (Instructor)', 'INSTRUCTOR', 'CDWS-16540', '', 'JETTY', 1200, 0, 100, 250, 0.33, 'Freelance PADI instructor — intro commission from 1st intro dive + courses/day rate'],
            ['FL_KAREEM_BAHAA', 'كريم بهاء (KAREEM BAHAA)', 'Kareem Bahaa', 'DIVER', 'CDWS-22310', '', 'JETTY', 1000, 0, 100, 200, 0.33, 'Freelance diver — commission from 1st intro dive'],
            ['FL_MOHAMED_ADEL', 'محمد عادل - مدرب (MOHAMED ADEL)', 'Mohamed Adel (Instructor)', 'INSTRUCTOR', 'CDWS-17440', '', 'JETTY', 1200, 0, 100, 250, 0.33, 'Freelance PADI instructor — commission from 1st intro dive'],
            ['FL_YOUSSEF_INST', 'يوسف - مدرب (YOUSSEF)', 'Youssef (Instructor)', 'INSTRUCTOR', 'CDWS-23118', '', 'JETTY', 1200, 0, 100, 250, 0.33, 'Freelance instructor — commission from 1st intro dive'],
            ['FL_MOKHTAR', 'ك/مختار (CAPT. MOKHTAR)', 'Capt. Mokhtar', 'INSTRUCTOR', 'CDWS-13805', '', 'JETTY', 1200, 0, 100, 250, 0.33, 'Freelance senior instructor — commission from 1st intro dive'],
            ['FL_AMR_MAHROUS', 'عمرو محروس (AMR MAHROUS)', 'Amr Mahrous', 'DIVER', 'CDWS-21890', '', 'JETTY', 1000, 0, 100, 200, 0.33, 'Freelance diver — commission from 1st intro dive'],
            ['FL_AMMAR_ANANY', 'محمد حسن عناني - عمار (AMMAR)', 'Mohamed Hassan Ammar', 'DIVER', 'CDWS-22041', '', 'JETTY', 1000, 0, 100, 200, 0.33, 'Freelance diver — commission from 1st intro dive'],
            ['FL_AKRAM_ATEF', 'أكرم محمد عاطف (AKRAM)', 'Akram Mohamed Atef', 'DIVER', 'CDWS-22455', '', 'JETTY', 1000, 0, 100, 200, 0.33, 'Freelance diver — commission from 1st intro dive'],
            ['FL_AYMAN_SOBHY', 'أيمن صبحي (AYMAN SOBHY)', 'Ayman Sobhy', 'DIVER', 'CDWS-20911', '', 'JETTY', 1000, 0, 100, 200, 0.33, 'Freelance diver — commission from 1st intro dive'],
            ['FL_MOHAMED_ESSAM', 'محمد عصام (MOHAMED ESSAM)', 'Mohamed Essam', 'DIVER', 'CDWS-22709', '', 'JETTY', 1000, 0, 100, 200, 0.33, 'Freelance diver — commission from 1st intro dive'],
            ['FL_TAWFIK', 'توفيق (TAWFIK)', 'Tawfik', 'DIVER', 'CDWS-21670', '', 'JETTY', 1000, 0, 100, 200, 0.33, 'Freelance diver — commission from 1st intro dive'],
            ['FL_HUSSEIN_SNK', 'حسين - مرشد سنوركل (HUSSEIN SNK)', 'Hussein (Snorkel Guide)', 'SNK_GUIDE', 'CDWS-24012', '', 'JETTY', 800, 0, 100, 0, 0.33, 'Freelance snorkel guide — daily wage + any onboard intro/extra commission'],
            ['FL_AHMED_HESHAM', 'أحمد هشام (AHMED HESHAM)', 'Ahmed Hesham', 'DIVER', 'CDWS-22990', '', 'JETTY', 1000, 0, 100, 200, 0.33, 'Freelance diver — commission from 1st intro dive'],
            ['FL_ADHAM_RAMADAN', 'أدهم رمضان (ADHAM RAMADAN)', 'Adham Ramadan', 'DIVER', 'CDWS-23310', '', 'JETTY', 1000, 0, 100, 200, 0.33, 'Freelance diver — commission from 1st intro dive'],
        ];
        foreach ($freelanceDivers as $fd) {
            $dIns->execute([$fd[0], $fd[1], $fd[2], 'FREELANCE', $fd[3], $fd[4], $fd[5], $fd[6], $fd[7], $fd[8], $fd[9], $fd[10], $fd[11], $fd[12], $now]);
        }
    } else {
        $haithamDivChk = (int) $pdo->query("SELECT COUNT(*) FROM divers_directory WHERE diver_code = 'DIV_HAITHAM'")->fetchColumn();
        if ($haithamDivChk === 0) {
            $pdo->prepare(
                'INSERT OR IGNORE INTO divers_directory
                 (diver_code, name_ar, name_en, employment_type, specialty, cdws_no, linked_username, branch_code,
                  daily_wage_egp, daily_free_intro_quota, intro_comm_rate_egp, cert_dive_rate_egp, extra_dive_comm_pct,
                  notes, is_active, updated_by, updated_at)
                 VALUES (?,?,?,?,?,?,?,?, ?,?,?,?,?, ?,1,"SYSTEM",?)'
            )->execute([
                'DIV_HAITHAM', 'ك/هيثم العايدي (CAPT. HAITHAM)', 'Capt. Haitham Elidey', 'PERMANENT', 'INSTRUCTOR',
                'CDWS-19558', 'capt.haitham', 'CYRENE', 0, 4, 100, 250, 0.33,
                'Technical Manager of Diving Center — Permanent salaried instructor (max 4 intros/day covered by salary)',
                gmdate('Y-m-d\TH:i:s\Z'),
            ]);
        }
    }

    // 4) Seed initial November 2026 Diver Allocations & Extra Dives matching Sheet1 & Sheet2 (once when empty)
    $bddaSeedFlag = '';
    try {
        $stBdda = $pdo->query("SELECT setting_val FROM app_system_settings WHERE setting_key = 'v318_alloc_seeded' LIMIT 1");
        $bddaSeedFlag = (string) ($stBdda ? $stBdda->fetchColumn() : '');
    } catch (Throwable $e) {}
    if ($bddaSeedFlag !== '1') {
        $allocCnt = (int) $pdo->query('SELECT COUNT(*) FROM boat_daily_diver_allocations')->fetchColumn();
        if ($allocCnt === 0) {
            $now = gmdate('Y-m-d\TH:i:s\Z');
            $aIns = $pdo->prepare(
                'INSERT INTO boat_daily_diver_allocations
                 (trip_date, period_month, boat_code, branch_code, diver_code, employment_type, role_on_boat,
                  snk_guided_pax, intro1_executed, intro2_executed, total_intro_units, cert_dives_executed,
                  free_intro_quota, paid_intro_units, intro_rate_egp, intro_comm_egp, daily_wage_egp,
                  cert_or_course_comm_egp, other_adj_egp, paid_egp, notes, allocated_by, updated_at)
                 VALUES (?,?,?,?,?,?,?, ?,?,?,?,?, ?,?,?,?,?, ?,?,?,?,?,?)'
            );
            // Nov 2026 Sheet1 Permanent rows (4 intros/day included in salary; paid from 5th intro!)
            $aIns->execute(['2026-11-01', '2026-11', 'OMAR 4', 'CYRENE', 'DIV_SAMEH', 'PERMANENT', 'INSTRUCTOR', 8, 2, 2, 6, 1, 4, 2, 100, 200, 0, 250, 0, 0, 'Nov Sheet1: 2x1-Intro + 2x2-Intro = 6 units -> 4 covered by salary + 2 from 5th intro', 'SYSTEM', $now]);
            $aIns->execute(['2026-11-01', '2026-11', 'OCEANO', 'JETTY', 'DIV_DOLPHIN', 'PERMANENT', 'INSTRUCTOR', 10, 4, 0, 4, 0, 4, 0, 100, 0, 0, 0, 0, 0, 'Nov Sheet1: 4 Intro units covered by monthly salary (0 extra intro comm)', 'SYSTEM', $now]);
            $aIns->execute(['2026-11-02', '2026-11', 'OMAR 4', 'CYRENE', 'DIV_KAREEM', 'PERMANENT', 'INSTRUCTOR', 6, 0, 3, 6, 2, 4, 2, 100, 200, 0, 500, 0, 0, 'Nov Sheet1: 3x Double Intro = 6 units -> 4 covered + 2 paid (from 5th)', 'SYSTEM', $now]);
            $aIns->execute(['2026-11-03', '2026-11', 'NIZAR', 'JETTY', 'DIV_QNAWY', 'PERMANENT', 'DIVER', 5, 5, 1, 7, 0, 4, 3, 100, 300, 0, 0, 0, 0, 'Nov Sheet1: 5x1-Intro + 1x2-Intro = 7 units -> 4 free + 3 paid (from 5th)', 'SYSTEM', $now]);

            // Nov 2026 Sheet2 Freelance rows (Commission from 1st Intro Dive + Daily Wage)
            $aIns->execute(['2026-11-01', '2026-11', 'OCEANO', 'JETTY', 'FL_MOSTAFA_GAD', 'FREELANCE', 'DIVER', 4, 4, 0, 4, 0, 0, 4, 100, 400, 1000, 0, 0, 0, 'Nov Sheet2 Freelance: 4 Intros x 100 EGP (from 1st intro) + 1,000 daily wage', 'SYSTEM', $now]);
            $aIns->execute(['2026-11-02', '2026-11', 'INFINTY', 'JETTY', 'FL_AHMED_HUSSEIN', 'FREELANCE', 'INSTRUCTOR', 3, 2, 1, 4, 2, 0, 4, 100, 400, 1200, 500, 0, 0, 'Nov Sheet2 Freelance Instructor: 4 Intro units from 1st + cert dives + daily wage', 'SYSTEM', $now]);
            $aIns->execute(['2026-11-03', '2026-11', 'REEMA 1', 'JETTY', 'FL_KAREEM_BAHAA', 'FREELANCE', 'DIVER', 6, 3, 0, 3, 0, 0, 3, 100, 300, 1000, 0, 0, 0, 'Nov Sheet2 Freelance: 3 Intros from 1st intro + daily wage', 'SYSTEM', $now]);
        }

        $exCnt = (int) $pdo->query('SELECT COUNT(*) FROM boat_daily_extra_dives')->fetchColumn();
        if ($exCnt === 0) {
            $now = gmdate('Y-m-d\TH:i:s\Z');
            $eIns = $pdo->prepare(
                'INSERT INTO boat_daily_extra_dives
                 (trip_date, period_month, boat_code, voucher_no, hotel_name, room_no, guest_name,
                  extra_activity_type, extra_dives_count, diver_code, collected_amount_orig, collected_currency,
                  collected_egp_equiv, payment_collector, diver_comm_pct, diver_comm_egp, pricing_status,
                  notes, recorded_by, priced_by, updated_at)
                 VALUES (?,?,?,?,?,?,?, ?,?,?,?, ?,?,?,?, ?,?,?, ?,?,?)'
            );
            $eIns->execute(['2026-11-01', '2026-11', 'OMAR 4', '4812', 'Cyrene Sharm Hotel', '314', 'Ivan Petrov (Snk Upgrade)', 'EXTRA_1_INTRO', 2, 'DIV_SAMEH', 70, 'EUR', 3990, 'BOAT_CAPTAIN_GUIDE', 0.33, 1316.70, 'PRICED_BY_ACCOUNTING', 'Booked Snk -> tried 2 Extra Intro Dives onboard', 'omar.ops', 'nadia.acc', $now]);
            $eIns->execute(['2026-11-02', '2026-11', 'OCEANO', '4855', 'Reef Oasis Blue Bay', '208', 'Elena Rossi (Extra Intro)', 'EXTRA_1_INTRO', 1, 'FL_MOSTAFA_GAD', 35, 'EUR', 1995, 'BOAT_CAPTAIN_GUIDE', 0.33, 658.35, 'PRICED_BY_ACCOUNTING', 'Onboard Extra Intro upgrade on White Island boat', 'omar.ops', 'nadia.acc', $now]);
        }

        try {
            $pdo->prepare("INSERT OR REPLACE INTO app_system_settings (setting_key, setting_val, updated_by, updated_at) VALUES ('v318_alloc_seeded', '1', 'SYSTEM', ?)")
                ->execute([gmdate('Y-m-d\TH:i:s\Z')]);
        } catch (Throwable $e) {}
    }
}

/**
 * Exact Permanent vs Freelance Intro Commission Math:
 * - PERMANENT: Max 4 intro dives (or 2 double intro dives = 4 units) covered by salary per day -> Commission starts from 5th intro unit.
 * - FREELANCE: Commission per 1 intro dive calculated starting from 1st intro dive (free_intro_quota = 0) + daily wage.
 *
 * @return array<string,mixed>
 */
function sc_erp_compute_diver_allocation_math(
    array $diver,
    int $intro1,
    int $intro2,
    int $certDives = 0,
    ?int $overrideQuota = null,
    ?float $overrideDailyWage = null
): array {
    $empType = strtoupper(trim((string) ($diver['employment_type'] ?? 'PERMANENT')));
    if (!in_array($empType, ['PERMANENT', 'FREELANCE'], true)) {
        $empType = 'PERMANENT';
    }
    $i1 = max(0, $intro1);
    $i2 = max(0, $intro2);
    $cd = max(0, $certDives);
    $totalIntroUnits = $i1 + (2 * $i2);

    $introRate = max(0.0, (float) ($diver['intro_comm_rate_egp'] ?? 100.0));
    $certRate  = max(0.0, (float) ($diver['cert_dive_rate_egp'] ?? 200.0));

    if ($empType === 'PERMANENT') {
        $freeQuota = $overrideQuota !== null
            ? max(0, $overrideQuota)
            : max(0, (int) ($diver['daily_free_intro_quota'] ?? 4));
        $paidIntroUnits = max(0, $totalIntroUnits - $freeQuota);
        $dailyWageEgp   = 0.0;
    } else {
        $freeQuota      = 0;
        $paidIntroUnits = $totalIntroUnits;
        $dailyWageEgp   = $overrideDailyWage !== null
            ? max(0.0, round($overrideDailyWage, 2))
            : max(0.0, round((float) ($diver['daily_wage_egp'] ?? 0.0), 2));
    }

    $introCommEgp = round($paidIntroUnits * $introRate, 2);
    $certCommEgp  = round($cd * $certRate, 2);

    return [
        'employment_type'       => $empType,
        'intro1_executed'       => $i1,
        'intro2_executed'       => $i2,
        'total_intro_units'     => $totalIntroUnits,
        'cert_dives_executed'   => $cd,
        'free_intro_quota'      => $freeQuota,
        'paid_intro_units'      => $paidIntroUnits,
        'intro_rate_egp'        => $introRate,
        'intro_comm_egp'        => $introCommEgp,
        'daily_wage_egp'        => $dailyWageEgp,
        'cert_or_course_comm_egp' => $certCommEgp,
    ];
}

/**
 * Resolve & list all divers, stripping monetary wages/rates if user lacks `can_view_trip_costs`.
 *
 * @return array<string,mixed>
 */
function sc_erp_get_divers_directory(PDO $pdo, array $user, array $perms): array
{
    sc_erp_ensure_v318_schema($pdo);
    $canSeeCost = sc_erp_can_view_trip_costs($user, $perms);
    $rows = $pdo->query(
        "SELECT * FROM divers_directory
         ORDER BY CASE WHEN employment_type = 'PERMANENT' THEN 0 ELSE 1 END, is_active DESC, name_ar ASC"
    )->fetchAll();

    $permanent = [];
    $freelance = [];
    $all = [];
    foreach ($rows as $r) {
        $item = [
            'diver_code'             => (string) $r['diver_code'],
            'name_ar'                => (string) $r['name_ar'],
            'name_en'                => (string) $r['name_en'],
            'employment_type'        => (string) $r['employment_type'],
            'employment_label_ar'    => $r['employment_type'] === 'PERMANENT' ? '🟢 غواص دائم براتب (بعد 4 إنترو يومياً)' : '🟠 غواص فري لانس (عمولة من أول إنترو)',
            'employment_label_en'    => $r['employment_type'] === 'PERMANENT' ? '🟢 Permanent (Salaried — Comm from 5th Intro)' : '🟠 Freelance (Comm from 1st Intro)',
            'specialty'              => (string) $r['specialty'],
            'cdws_no'                => (string) $r['cdws_no'],
            'linked_username'        => (string) $r['linked_username'],
            'branch_code'            => (string) $r['branch_code'],
            'daily_free_intro_quota' => (int) $r['daily_free_intro_quota'],
            'notes'                  => (string) $r['notes'],
            'is_active'              => (int) $r['is_active'],
            'updated_at'             => (string) $r['updated_at'],
        ];
        if ($canSeeCost) {
            $item['daily_wage_egp']      = (float) $r['daily_wage_egp'];
            $item['intro_comm_rate_egp'] = (float) $r['intro_comm_rate_egp'];
            $item['cert_dive_rate_egp']  = (float) $r['cert_dive_rate_egp'];
            $item['extra_dive_comm_pct'] = (float) $r['extra_dive_comm_pct'];
        }
        $all[] = $item;
        if ($item['employment_type'] === 'PERMANENT') {
            $permanent[] = $item;
        } else {
            $freelance[] = $item;
        }
    }

    return [
        'ok'                  => true,
        'can_view_trip_costs' => $canSeeCost,
        'permanent_count'     => count($permanent),
        'freelance_count'     => count($freelance),
        'permanent_divers'    => $permanent,
        'freelance_divers'    => $freelance,
        'all_divers'          => $all,
    ];
}

/**
 * Create or edit a Diver / Guide profile (including toggling Permanent vs Freelance).
 * Operation Role can edit operational details & employment status; only Owners/GM/Accounting can edit monetary wages/rates.
 *
 * @return array<string,mixed>
 */
function sc_erp_save_diver_profile(PDO $pdo, array $in, array $user, array $perms): array
{
    sc_erp_ensure_v318_schema($pdo);
    $canSeeCost = sc_erp_can_view_trip_costs($user, $perms);

    $rawCode = strtoupper(trim((string) ($in['diver_code'] ?? '')));
    $nameAr  = clean_line($in['name_ar'] ?? '', 120);
    $nameEn  = clean_line($in['name_en'] ?? '', 120);
    if ($nameAr === '' && $nameEn === '') {
        throw new InvalidArgumentException('Diver Arabic or English name is required.');
    }
    if ($nameAr === '') {
        $nameAr = $nameEn;
    }
    if ($nameEn === '') {
        $nameEn = $nameAr;
    }

    $empType = strtoupper(trim((string) ($in['employment_type'] ?? 'PERMANENT')));
    if (!in_array($empType, ['PERMANENT', 'FREELANCE'], true)) {
        $empType = 'PERMANENT';
    }
    $specialty = strtoupper(trim((string) ($in['specialty'] ?? 'DIVER')));
    if (!in_array($specialty, ['INSTRUCTOR', 'DIVER', 'SNK_GUIDE', 'HELPER'], true)) {
        $specialty = 'DIVER';
    }

    // Strict PII guard: never store 14-digit National IDs!
    $cdws = clean_line($in['cdws_no'] ?? '', 32);
    if (preg_match('/\d{10,}/', $cdws)) {
        $cdws = '****' . substr(preg_replace('/\D/', '', $cdws) ?? '', -4);
    }
    $notes = clean_line($in['notes'] ?? '', 240);
    $notes = (string) preg_replace('/\b[23]\d{13}\b/', '[MASKED-ID]', $notes);

    if ($rawCode === '') {
        $slug = strtoupper((string) preg_replace('/[^A-Za-z0-9]+/', '_', $nameEn));
        $slug = trim($slug, '_');
        if ($slug === '') {
            $slug = strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
        }
        $prefix = $empType === 'FREELANCE' ? 'FL_' : 'DIV_';
        $rawCode = substr($prefix . $slug, 0, 28);
    }

    $exSt = $pdo->prepare('SELECT * FROM divers_directory WHERE UPPER(diver_code) = UPPER(?) LIMIT 1');
    $exSt->execute([$rawCode]);
    $existing = $exSt->fetch() ?: null;

    $defaultQuota = $empType === 'PERMANENT' ? 4 : 0;
    $quota = isset($in['daily_free_intro_quota']) && is_numeric($in['daily_free_intro_quota'])
        ? max(0, min(10, (int) $in['daily_free_intro_quota']))
        : ($empType === 'PERMANENT' ? 4 : 0);
    if ($empType === 'PERMANENT' && $quota === 0 && !array_key_exists('daily_free_intro_quota', $in)) {
        $quota = 4;
    } elseif ($empType === 'FREELANCE') {
        $quota = 0;
    }

    $dailyWage = $existing ? (float) $existing['daily_wage_egp'] : ($empType === 'FREELANCE' ? ($specialty === 'INSTRUCTOR' ? 1200.0 : 1000.0) : 0.0);
    $introRate = $existing ? (float) $existing['intro_comm_rate_egp'] : 100.0;
    $certRate  = $existing ? (float) $existing['cert_dive_rate_egp'] : ($specialty === 'INSTRUCTOR' ? 250.0 : 200.0);
    $extraPct  = $existing ? (float) $existing['extra_dive_comm_pct'] : 0.33;

    if ($empType === 'PERMANENT') {
        $dailyWage = 0.0;
    }
    if ($canSeeCost) {
        if (isset($in['daily_wage_egp']) && is_numeric($in['daily_wage_egp'])) {
            $dailyWage = max(0.0, round((float) $in['daily_wage_egp'], 2));
        }
        if (isset($in['intro_comm_rate_egp']) && is_numeric($in['intro_comm_rate_egp'])) {
            $introRate = max(0.0, round((float) $in['intro_comm_rate_egp'], 2));
        }
        if (isset($in['cert_dive_rate_egp']) && is_numeric($in['cert_dive_rate_egp'])) {
            $certRate = max(0.0, round((float) $in['cert_dive_rate_egp'], 2));
        }
        if (isset($in['extra_dive_comm_pct']) && is_numeric($in['extra_dive_comm_pct'])) {
            $extraPct = max(0.0, min(1.0, (float) $in['extra_dive_comm_pct']));
        }
    }

    $isActive   = array_key_exists('is_active', $in) ? ((int) $in['is_active'] ? 1 : 0) : ($existing ? (int) $existing['is_active'] : 1);
    $branchCode = strtoupper(clean_line($in['branch_code'] ?? ($existing['branch_code'] ?? 'ALL'), 24));
    $linkedUser = strtolower(clean_line($in['linked_username'] ?? ($existing['linked_username'] ?? ''), 40));
    $now        = gmdate('Y-m-d\TH:i:s\Z');

    $pdo->prepare(
        'INSERT OR REPLACE INTO divers_directory
         (diver_code, name_ar, name_en, employment_type, specialty, cdws_no, linked_username, branch_code,
          daily_wage_egp, daily_free_intro_quota, intro_comm_rate_egp, cert_dive_rate_egp, extra_dive_comm_pct,
          notes, is_active, updated_by, updated_at)
         VALUES (?,?,?,?,?,?,?,?, ?,?,?,?,?, ?,?,?,?)'
    )->execute([
        $rawCode, $nameAr, $nameEn, $empType, $specialty, $cdws, $linkedUser, $branchCode,
        $dailyWage, $quota, $introRate, $certRate, $extraPct,
        $notes, $isActive, (string) ($user['username'] ?? 'system'), $now,
    ]);

    $saved = [
        'diver_code'             => $rawCode,
        'name_ar'                => $nameAr,
        'name_en'                => $nameEn,
        'employment_type'        => $empType,
        'specialty'              => $specialty,
        'cdws_no'                => $cdws,
        'daily_free_intro_quota' => $quota,
        'is_active'              => $isActive,
        'notes'                  => $notes,
    ];
    if ($canSeeCost) {
        $saved['daily_wage_egp']      = $dailyWage;
        $saved['intro_comm_rate_egp'] = $introRate;
        $saved['cert_dive_rate_egp']  = $certRate;
        $saved['extra_dive_comm_pct'] = $extraPct;
    }
    return ['ok' => true, 'diver' => $saved];
}

/**
 * Save a Diver Allocation onto a Boat + Date (`boat_daily_diver_allocations`).
 * Operation Agent allocates boat + diver + activity counts; commission math is computed automatically
 * (Permanent: comm starts from 5th intro unit; Freelance: comm from 1st intro unit) and ONLY returned to Finance/Owners/GM.
 *
 * @return array<string,mixed>
 */
function sc_erp_save_boat_diver_allocation(PDO $pdo, array $in, array $user, array $perms): array
{
    sc_erp_ensure_v318_schema($pdo);
    $canSeeCost = sc_erp_can_view_trip_costs($user, $perms);

    $id       = (int) ($in['id'] ?? 0);
    $tripDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($in['trip_date'] ?? '')) ? (string) $in['trip_date'] : gmdate('Y-m-d');
    $mo       = substr($tripDate, 0, 7);
    $boatCode = strtoupper(clean_line($in['boat_code'] ?? '', 40));
    $divCode  = strtoupper(clean_line($in['diver_code'] ?? '', 40));
    if ($boatCode === '' || $divCode === '') {
        throw new InvalidArgumentException('Boat name and Diver code are required.');
    }

    $dSt = $pdo->prepare('SELECT * FROM divers_directory WHERE UPPER(diver_code) = UPPER(?) LIMIT 1');
    $dSt->execute([$divCode]);
    $diver = $dSt->fetch();
    if (!$diver) {
        throw new InvalidArgumentException("Diver '{$divCode}' not found in Divers Directory.");
    }

    $snkPax = max(0, (int) ($in['snk_guided_pax'] ?? 0));
    $i1     = max(0, (int) ($in['intro1_executed'] ?? 0));
    $i2     = max(0, (int) ($in['intro2_executed'] ?? 0));
    $certD  = max(0, (int) ($in['cert_dives_executed'] ?? 0));
    $roleOnBoat = strtoupper(clean_line($in['role_on_boat'] ?? ($diver['specialty'] ?? 'DIVER'), 32));
    $branchCode = strtoupper(clean_line($in['branch_code'] ?? ($diver['branch_code'] ?: 'JETTY'), 24));
    $tankNo     = clean_line($in['tank_number'] ?? '', 32);
    $notes      = clean_line($in['notes'] ?? '', 240);
    if (function_exists('sc_erp_ensure_v321_ops_schema')) {
        sc_erp_ensure_v321_ops_schema($pdo);
    }
    if (function_exists('sc_erp_canonicalize_executor_key')) {
        $boatCode = sc_erp_canonicalize_executor_key($boatCode);
    }

    $overrideQuota = ($canSeeCost && isset($in['free_intro_quota']) && is_numeric($in['free_intro_quota'])) ? (int) $in['free_intro_quota'] : null;
    $overrideWage  = ($canSeeCost && isset($in['daily_wage_egp']) && is_numeric($in['daily_wage_egp'])) ? (float) $in['daily_wage_egp'] : null;
    $math = sc_erp_compute_diver_allocation_math($diver, $i1, $i2, $certD, $overrideQuota, $overrideWage);

    $certOrCourseComm = $math['cert_or_course_comm_egp'];
    $otherAdj         = 0.0;
    $paidEgp          = 0.0;
    if ($canSeeCost) {
        if (isset($in['cert_or_course_comm_egp']) && is_numeric($in['cert_or_course_comm_egp'])) {
            $certOrCourseComm = max(0.0, round((float) $in['cert_or_course_comm_egp'], 2));
        }
        if (isset($in['other_adj_egp']) && is_numeric($in['other_adj_egp'])) {
            $otherAdj = round((float) $in['other_adj_egp'], 2);
        }
        if (isset($in['paid_egp']) && is_numeric($in['paid_egp'])) {
            $paidEgp = max(0.0, round((float) $in['paid_egp'], 2));
        }
    } elseif ($id > 0) {
        $prevSt = $pdo->prepare('SELECT cert_or_course_comm_egp, other_adj_egp, paid_egp, tank_number FROM boat_daily_diver_allocations WHERE id = ?');
        $prevSt->execute([$id]);
        if ($pr = $prevSt->fetch()) {
            $otherAdj = (float) $pr['cert_or_course_comm_egp'] >= 0 ? (float) $pr['other_adj_egp'] : 0.0;
            $paidEgp  = (float) $pr['paid_egp'];
            if (!array_key_exists('tank_number', $in)) {
                $tankNo = (string) ($pr['tank_number'] ?? '');
            }
        }
    }

    $now = gmdate('Y-m-d\TH:i:s\Z');
    $actor = (string) ($user['username'] ?? 'system');

    if ($id > 0) {
        $pdo->prepare(
            'UPDATE boat_daily_diver_allocations
             SET trip_date = ?, period_month = ?, boat_code = ?, branch_code = ?, diver_code = ?,
                 employment_type = ?, role_on_boat = ?, snk_guided_pax = ?, intro1_executed = ?, intro2_executed = ?,
                 total_intro_units = ?, cert_dives_executed = ?, free_intro_quota = ?, paid_intro_units = ?,
                 intro_rate_egp = ?, intro_comm_egp = ?, daily_wage_egp = ?, cert_or_course_comm_egp = ?,
                 other_adj_egp = ?, paid_egp = ?, tank_number = ?, notes = ?, allocated_by = ?, updated_at = ?
             WHERE id = ?'
        )->execute([
            $tripDate, $mo, $boatCode, $branchCode, $divCode,
            $math['employment_type'], $roleOnBoat, $snkPax, $math['intro1_executed'], $math['intro2_executed'],
            $math['total_intro_units'], $math['cert_dives_executed'], $math['free_intro_quota'], $math['paid_intro_units'],
            $math['intro_rate_egp'], $math['intro_comm_egp'], $math['daily_wage_egp'], $certOrCourseComm,
            $otherAdj, $paidEgp, $tankNo, $notes, $actor, $now, $id,
        ]);
    } else {
        $pdo->prepare(
            'INSERT INTO boat_daily_diver_allocations
             (trip_date, period_month, boat_code, branch_code, diver_code, employment_type, role_on_boat,
              snk_guided_pax, intro1_executed, intro2_executed, total_intro_units, cert_dives_executed,
              free_intro_quota, paid_intro_units, intro_rate_egp, intro_comm_egp, daily_wage_egp,
              cert_or_course_comm_egp, other_adj_egp, paid_egp, tank_number, notes, allocated_by, updated_at)
             VALUES (?,?,?,?,?,?,?, ?,?,?,?,?, ?,?,?,?,?, ?,?,?,?,?,?,?)'
        )->execute([
            $tripDate, $mo, $boatCode, $branchCode, $divCode, $math['employment_type'], $roleOnBoat,
            $snkPax, $math['intro1_executed'], $math['intro2_executed'], $math['total_intro_units'], $math['cert_dives_executed'],
            $math['free_intro_quota'], $math['paid_intro_units'], $math['intro_rate_egp'], $math['intro_comm_egp'], $math['daily_wage_egp'],
            $certOrCourseComm, $otherAdj, $paidEgp, $tankNo, $notes, $actor, $now,
        ]);
        $id = (int) $pdo->lastInsertId();
    }

    $outRow = [
        'id'                  => $id,
        'trip_date'           => $tripDate,
        'boat_code'           => $boatCode,
        'diver_code'          => $divCode,
        'diver_name_ar'       => (string) $diver['name_ar'],
        'diver_name_en'       => (string) $diver['name_en'],
        'employment_type'     => $math['employment_type'],
        'role_on_boat'        => $roleOnBoat,
        'snk_guided_pax'      => $snkPax,
        'intro1_executed'     => $math['intro1_executed'],
        'intro2_executed'     => $math['intro2_executed'],
        'total_intro_units'   => $math['total_intro_units'],
        'cert_dives_executed' => $math['cert_dives_executed'],
        'free_intro_quota'    => $math['free_intro_quota'],
        'paid_intro_units'    => $math['paid_intro_units'],
        'tank_number'         => $tankNo,
        'notes'               => $notes,
    ];
    if ($canSeeCost) {
        $outRow['intro_comm_egp']          = $math['intro_comm_egp'];
        $outRow['daily_wage_egp']          = $math['daily_wage_egp'];
        $outRow['cert_or_course_comm_egp'] = $certOrCourseComm;
        $outRow['other_adj_egp']           = $otherAdj;
        $outRow['paid_egp']                = $paidEgp;
    }

    return ['ok' => true, 'allocation' => $outRow];
}

function sc_erp_delete_boat_diver_allocation(PDO $pdo, int $id): array
{
    sc_erp_ensure_v318_schema($pdo);
    $pdo->prepare('DELETE FROM boat_daily_diver_allocations WHERE id = ?')->execute([$id]);
    return ['ok' => true, 'deleted_id' => $id];
}

/**
 * Save/Edit an Onboard Extra Dive (`boat_daily_extra_dives`).
 * STRICT ROLE SEPARATION:
 * - Operation Role enters/edits `extra_dives_count`, `extra_activity_type`, `diver_code`, guest/room, boat/date, notes.
 *   Any monetary input sent by Operation is IGNORED and existing Accounting price is preserved!
 * - Accounting / Owners / GM ALSO set/see collected price, currency, EGP equivalent & 33% diver commission!
 *
 * @return array<string,mixed>
 */
function sc_erp_save_boat_extra_dive(PDO $pdo, array $in, array $user, array $perms): array
{
    sc_erp_ensure_v318_schema($pdo);
    $canSeeCost = sc_erp_can_view_trip_costs($user, $perms);

    $id       = (int) ($in['id'] ?? 0);
    $tripDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($in['trip_date'] ?? '')) ? (string) $in['trip_date'] : gmdate('Y-m-d');
    $mo       = substr($tripDate, 0, 7);
    $boatCode = strtoupper(clean_line($in['boat_code'] ?? '', 40));
    $divCode  = strtoupper(clean_line($in['diver_code'] ?? '', 40));
    if ($boatCode === '' || $divCode === '') {
        throw new InvalidArgumentException('Boat and executing diver are required for Extra Dive.');
    }

    $dSt = $pdo->prepare('SELECT * FROM divers_directory WHERE UPPER(diver_code) = UPPER(?) LIMIT 1');
    $dSt->execute([$divCode]);
    $diver = $dSt->fetch();
    if (!$diver) {
        throw new InvalidArgumentException("Diver '{$divCode}' not found.");
    }

    $actType = strtoupper(clean_line($in['extra_activity_type'] ?? 'EXTRA_1_INTRO', 32));
    if (!in_array($actType, ['EXTRA_1_INTRO', 'EXTRA_2_INTRO', 'EXTRA_CERT_DIVE'], true)) {
        $actType = 'EXTRA_1_INTRO';
    }
    $count  = max(1, min(40, (int) ($in['extra_dives_count'] ?? 1)));
    $voNo   = clean_line($in['voucher_no'] ?? '', 36);
    $hotel  = clean_line($in['hotel_name'] ?? '', 120);
    $room   = clean_line($in['room_no'] ?? '', 32);
    $guest  = clean_line($in['guest_name'] ?? '', 120);
    $notes  = clean_line($in['notes'] ?? '', 240);

    $existing = null;
    if ($id > 0) {
        $eSt = $pdo->prepare('SELECT * FROM boat_daily_extra_dives WHERE id = ? LIMIT 1');
        $eSt->execute([$id]);
        $existing = $eSt->fetch() ?: null;
    }

    $colOrig   = $existing ? (float) $existing['collected_amount_orig'] : 0.0;
    $colCurr   = $existing ? (string) $existing['collected_currency'] : 'EUR';
    $colEgp    = $existing ? (float) $existing['collected_egp_equiv'] : 0.0;
    $collector = $existing ? (string) $existing['payment_collector'] : 'BOAT_CAPTAIN_GUIDE';
    $commPct   = $existing ? (float) $existing['diver_comm_pct'] : (float) ($diver['extra_dive_comm_pct'] ?? 0.33);
    $commEgp   = $existing ? (float) $existing['diver_comm_egp'] : 0.0;
    $pStatus   = $existing ? (string) $existing['pricing_status'] : 'PENDING_ACCOUNTING';
    $pricedBy  = $existing ? (string) $existing['priced_by'] : '';

    if ($canSeeCost) {
        $fx = sc_erp_fx_rates($pdo);
        $hasMoneyIn = array_key_exists('collected_amount_orig', $in) || array_key_exists('collected_egp_equiv', $in);
        if ($hasMoneyIn) {
            $colOrig = max(0.0, round((float) ($in['collected_amount_orig'] ?? 0.0), 2));
            $colCurr = strtoupper(trim((string) ($in['collected_currency'] ?? 'EUR')));
            if (!in_array($colCurr, ['EUR', 'USD', 'GBP', 'EGP', 'VISA'], true)) {
                $colCurr = 'EUR';
            }
            $fxMult = ($colCurr === 'EGP' || $colCurr === 'VISA') ? 1.0 : (float) ($fx[$colCurr] ?? 57.0);
            $colEgp = array_key_exists('collected_egp_equiv', $in) && (float) $in['collected_egp_equiv'] > 0 && $colOrig <= 0
                ? round((float) $in['collected_egp_equiv'], 2)
                : round($colOrig * $fxMult, 2);
            $collector = strtoupper(clean_line($in['payment_collector'] ?? $collector, 40));
            $commPct   = isset($in['diver_comm_pct']) && is_numeric($in['diver_comm_pct'])
                ? max(0.0, min(1.0, (float) $in['diver_comm_pct']))
                : (float) ($diver['extra_dive_comm_pct'] ?? 0.33);
            $commEgp   = round($colEgp * $commPct, 2);
            $pStatus   = $colEgp > 0.0 ? 'PRICED_BY_ACCOUNTING' : 'PENDING_ACCOUNTING';
            $pricedBy  = $colEgp > 0.0 ? (string) ($user['username'] ?? '') : '';
        }
    }

    $actor = (string) ($user['username'] ?? 'system');
    $now   = gmdate('Y-m-d\TH:i:s\Z');

    if ($existing) {
        $pdo->prepare(
            'UPDATE boat_daily_extra_dives
             SET trip_date = ?, period_month = ?, boat_code = ?, voucher_no = ?, hotel_name = ?, room_no = ?, guest_name = ?,
                 extra_activity_type = ?, extra_dives_count = ?, diver_code = ?,
                 collected_amount_orig = ?, collected_currency = ?, collected_egp_equiv = ?, payment_collector = ?,
                 diver_comm_pct = ?, diver_comm_egp = ?, pricing_status = ?, notes = ?, priced_by = ?, updated_at = ?
             WHERE id = ?'
        )->execute([
            $tripDate, $mo, $boatCode, $voNo, $hotel, $room, $guest,
            $actType, $count, $divCode,
            $colOrig, $colCurr, $colEgp, $collector,
            $commPct, $commEgp, $pStatus, $notes, $pricedBy, $now, $id,
        ]);
    } else {
        $pdo->prepare(
            'INSERT INTO boat_daily_extra_dives
             (trip_date, period_month, boat_code, voucher_no, hotel_name, room_no, guest_name,
              extra_activity_type, extra_dives_count, diver_code, collected_amount_orig, collected_currency,
              collected_egp_equiv, payment_collector, diver_comm_pct, diver_comm_egp, pricing_status,
              notes, recorded_by, priced_by, updated_at)
             VALUES (?,?,?,?,?,?,?, ?,?,?,?, ?,?,?,?, ?,?,?, ?,?,?)'
        )->execute([
            $tripDate, $mo, $boatCode, $voNo, $hotel, $room, $guest,
            $actType, $count, $divCode, $colOrig, $colCurr,
            $colEgp, $collector, $commPct, $commEgp, $pStatus,
            $notes, $actor, $pricedBy, $now,
        ]);
        $id = (int) $pdo->lastInsertId();
    }

    $out = [
        'id'                  => $id,
        'trip_date'           => $tripDate,
        'boat_code'           => $boatCode,
        'voucher_no'          => $voNo,
        'hotel_name'          => $hotel,
        'room_no'             => $room,
        'guest_name'          => $guest,
        'extra_activity_type' => $actType,
        'extra_dives_count'   => $count,
        'diver_code'          => $divCode,
        'diver_name_ar'       => (string) $diver['name_ar'],
        'diver_employment_type' => (string) $diver['employment_type'],
        'pricing_status'      => $pStatus,
        'notes'               => $notes,
        'recorded_by'         => $existing ? (string) $existing['recorded_by'] : $actor,
    ];
    if ($canSeeCost) {
        $out['collected_amount_orig'] = $colOrig;
        $out['collected_currency']    = $colCurr;
        $out['collected_egp_equiv']   = $colEgp;
        $out['payment_collector']     = $collector;
        $out['diver_comm_pct']        = $commPct;
        $out['diver_comm_egp']        = $commEgp;
        $out['priced_by']             = $pricedBy;
    }

    return ['ok' => true, 'extra_dive' => $out];
}

function sc_erp_delete_boat_extra_dive(PDO $pdo, int $id): array
{
    sc_erp_ensure_v318_schema($pdo);
    $pdo->prepare('DELETE FROM boat_daily_extra_dives WHERE id = ?')->execute([$id]);
    return ['ok' => true, 'deleted_id' => $id];
}

/**
 * Scrubs monetary/cost fields from boat daily ops sub-structures when user lacks `finance.view_costs`.
 */
function sc_erp_format_extra_dive_for_role(array $ed, array $diverMap, bool $canSeeCost): array
{
    $dc = (string) ($ed['diver_code'] ?? '');
    $dv = $diverMap[$dc] ?? null;
    $item = [
        'id'                    => (int) $ed['id'],
        'trip_date'             => (string) $ed['trip_date'],
        'boat_code'             => (string) $ed['boat_code'],
        'voucher_no'            => (string) $ed['voucher_no'],
        'hotel_name'            => (string) $ed['hotel_name'],
        'room_no'               => (string) $ed['room_no'],
        'guest_name'            => (string) $ed['guest_name'],
        'extra_activity_type'   => (string) $ed['extra_activity_type'],
        'extra_dives_count'     => (int) $ed['extra_dives_count'],
        'diver_code'            => $dc,
        'diver_name_ar'         => $dv ? (string) $dv['name_ar'] : $dc,
        'diver_name_en'         => $dv ? (string) $dv['name_en'] : $dc,
        'diver_employment_type' => $dv ? (string) $dv['employment_type'] : 'PERMANENT',
        'pricing_status'        => (string) $ed['pricing_status'],
        'notes'                 => (string) $ed['notes'],
        'recorded_by'           => (string) $ed['recorded_by'],
    ];
    if ($canSeeCost) {
        $item['collected_amount_orig'] = (float) $ed['collected_amount_orig'];
        $item['collected_currency']    = (string) $ed['collected_currency'];
        $item['collected_egp_equiv']   = (float) $ed['collected_egp_equiv'];
        $item['payment_collector']     = (string) $ed['payment_collector'];
        $item['diver_comm_pct']        = (float) $ed['diver_comm_pct'];
        $item['diver_comm_egp']        = (float) $ed['diver_comm_egp'];
        $item['priced_by']             = (string) $ed['priced_by'];
    }
    return $item;
}

/**
 * Build the Boat Daily Operations & Diver Allocation Board grouped by Date -> Boat.
 * Accessible to Operation Agents, Accounting, GM, and Owners; strictly omits all prices/costs for non-cost roles!
 *
 * @return array<string,mixed>
 */
function sc_erp_build_boat_daily_ops_board(PDO $pdo, array $q, array $user, array $perms): array
{
    sc_erp_ensure_v318_schema($pdo);
    $canSeeCost = sc_erp_can_view_trip_costs($user, $perms);

    $dateFilter = trim((string) ($q['date'] ?? ''));
    $month      = strtoupper(trim((string) ($q['month'] ?? '')));
    $boatFilter = strtoupper(trim((string) ($q['boat'] ?? 'ALL')));

    if ($dateFilter === '' && $month === '') {
        $month = '2026-11';
    }

    // Lookup divers map
    $diverMap = [];
    foreach ($pdo->query('SELECT * FROM divers_directory')->fetchAll() as $dv) {
        $diverMap[(string) $dv['diver_code']] = $dv;
    }

    // Load reservations_fact grouped by trip_date + executor
    $resWhere = ["booking_state != 'CANCELLED'"];
    $resArgs  = [];
    if ($dateFilter !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFilter)) {
        $resWhere[] = 'trip_date = ?';
        $resArgs[]  = $dateFilter;
    } elseif ($month !== '' && $month !== 'ALL' && preg_match('/^\d{4}-\d{2}$/', $month)) {
        $resWhere[] = '(period_month = ? OR SUBSTR(trip_date, 1, 7) = ?)';
        $resArgs[]  = $month;
        $resArgs[]  = $month;
    }
    if ($boatFilter !== '' && $boatFilter !== 'ALL') {
        $resWhere[] = '(UPPER(TRIM(executor)) = ? OR UPPER(TRIM(vessel_code)) = ?)';
        $resArgs[]  = $boatFilter;
        $resArgs[]  = str_replace(' ', '_', $boatFilter);
    }

    $board = []; // keyed by trip_date|boat_code
    $ensureCard = static function (string $dt, string $bt) use (&$board): string {
        $k = $dt . '|' . $bt;
        if (!isset($board[$k])) {
            $board[$k] = [
                'trip_date'            => $dt,
                'weekday_ar'           => sc_erp_arabic_weekday($dt),
                'boat_code'            => $bt,
                'vouchers_count'       => 0,
                'adl'                  => 0,
                'ch'                   => 0,
                'inf'                  => 0,
                'total_pax'            => 0,
                'snk_pax'              => 0,
                'intro1_pax'           => 0,
                'intro2_pax'           => 0,
                'booked_intro_units'   => 0,
                'cert_divers_pax'      => 0,
                'allocated_divers'     => [],
                'allocated_intro_units'=> 0,
                'extra_dives'          => [],
                'extra_dives_count'    => 0,
                'total_executed_intros'=> 0,
                'rest_egp'             => 0.0,
            ];
        }
        return $k;
    };

    $rSt = $pdo->prepare('SELECT id, voucher_no, trip_date, hotel_name, room_no, divers_names, trip_name, executor, vessel_code, adults, children, infants, total_pax, snork_pax, intro1_pax, intro2_pax, dives_pax, rest_egp_equiv FROM reservations_fact WHERE ' . implode(' AND ', $resWhere) . ' ORDER BY trip_date DESC, executor ASC, id ASC LIMIT 2500');
    $rSt->execute($resArgs);
    foreach ($rSt->fetchAll() as $rr) {
        $dt = (string) ($rr['trip_date'] ?? '');
        $bt = strtoupper(trim((string) ($rr['executor'] ?: $rr['vessel_code'] ?: 'UNASSIGNED')));
        if ($dt === '') {
            continue;
        }
        $k = $ensureCard($dt, $bt);
        $board[$k]['vouchers_count']++;
        $board[$k]['adl']             += (int) $rr['adults'];
        $board[$k]['ch']              += (int) $rr['children'];
        $board[$k]['inf']             += (int) $rr['infants'];
        $board[$k]['total_pax']       += (int) $rr['total_pax'];
        $board[$k]['snk_pax']         += (int) $rr['snork_pax'];
        $board[$k]['intro1_pax']      += (int) $rr['intro1_pax'];
        $board[$k]['intro2_pax']      += (int) $rr['intro2_pax'];
        $board[$k]['booked_intro_units'] += (int) $rr['intro1_pax'] + (2 * (int) $rr['intro2_pax']);
        $board[$k]['cert_divers_pax'] += (int) $rr['dives_pax'];
        $board[$k]['rest_egp']        = round($board[$k]['rest_egp'] + (float) ($rr['rest_egp_equiv'] ?? 0), 2);
    }

    // Load allocated divers
    $aWhere = ['1=1'];
    $aArgs  = [];
    if ($dateFilter !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFilter)) {
        $aWhere[] = 'trip_date = ?';
        $aArgs[]  = $dateFilter;
    } elseif ($month !== '' && $month !== 'ALL' && preg_match('/^\d{4}-\d{2}$/', $month)) {
        $aWhere[] = 'period_month = ?';
        $aArgs[]  = $month;
    }
    if ($boatFilter !== '' && $boatFilter !== 'ALL') {
        $aWhere[] = 'UPPER(TRIM(boat_code)) = ?';
        $aArgs[]  = $boatFilter;
    }

    $aSt = $pdo->prepare('SELECT * FROM boat_daily_diver_allocations WHERE ' . implode(' AND ', $aWhere) . ' ORDER BY trip_date DESC, boat_code ASC, id ASC');
    $aSt->execute($aArgs);
    foreach ($aSt->fetchAll() as $al) {
        $dt = (string) $al['trip_date'];
        $bt = strtoupper(trim((string) $al['boat_code']));
        $k  = $ensureCard($dt, $bt);
        $dc = (string) $al['diver_code'];
        $dv = $diverMap[$dc] ?? null;
        $aItem = [
            'id'                  => (int) $al['id'],
            'trip_date'           => $dt,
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
        $board[$k]['allocated_divers'][]    = $aItem;
        $board[$k]['allocated_intro_units'] += (int) $al['total_intro_units'];
    }

    // Load onboard extra dives
    $eSt = $pdo->prepare('SELECT * FROM boat_daily_extra_dives WHERE ' . implode(' AND ', $aWhere) . ' ORDER BY trip_date DESC, boat_code ASC, id ASC');
    $eSt->execute($aArgs);
    foreach ($eSt->fetchAll() as $ed) {
        $dt = (string) $ed['trip_date'];
        $bt = strtoupper(trim((string) $ed['boat_code']));
        $k  = $ensureCard($dt, $bt);
        $board[$k]['extra_dives'][]      = sc_erp_format_extra_dive_for_role($ed, $diverMap, $canSeeCost);
        $units = ((string) $ed['extra_activity_type'] === 'EXTRA_2_INTRO' ? 2 : 1) * max(1, (int) $ed['extra_dives_count']);
        $board[$k]['extra_dives_count'] += (int) $ed['extra_dives_count'];
        $board[$k]['total_executed_intros'] += $units;
    }

    foreach ($board as $k => &$c) {
        $c['total_executed_intros']    += (int) $c['booked_intro_units'];
        $c['booked_pax']                = (int) $c['total_pax'];
        $c['booked_snk']                = (int) $c['snk_pax'];
        $c['booked_intro1']             = (int) $c['intro1_pax'];
        $c['booked_intro2']             = (int) $c['intro2_pax'];
        $c['booked_total_intro_dives']  = (int) $c['booked_intro_units'];
        $c['booked_divers']             = (int) $c['cert_divers_pax'];
        $c['allocations']               = $c['allocated_divers'];
    }
    unset($c);

    // Group cards by date descending, prioritizing dates that have diver allocations/extra dives or high PAX
    $cardsList = array_values($board);
    usort($cardsList, static function (array $a, array $b): int {
        $dc = strcmp($b['trip_date'], $a['trip_date']);
        if ($dc !== 0) {
            return $dc;
        }
        $aScore = (count($a['allocated_divers']) * 1000) + (count($a['extra_dives']) * 500) + $a['total_pax'];
        $bScore = (count($b['allocated_divers']) * 1000) + (count($b['extra_dives']) * 500) + $b['total_pax'];
        return $bScore <=> $aScore;
    });

    // Limit to reasonable top 150 boat-days cleanly
    $cardsList = array_slice($cardsList, 0, 150);

    $daysMap = [];
    $summary = [
        'boat_days'                => count($cardsList),
        'booked_pax'               => 0,
        'booked_snk'               => 0,
        'booked_divers'            => 0,
        'booked_intro1'            => 0,
        'booked_intro2'            => 0,
        'booked_total_intro_dives' => 0,
        'allocations_count'        => 0,
        'permanent_alloc_count'    => 0,
        'freelance_alloc_count'    => 0,
        'extra_dives_count'        => 0,
    ];
    if ($canSeeCost) {
        $summary['extra_dives_rev_egp']  = 0.0;
        $summary['extra_dives_comm_egp'] = 0.0;
    }

    foreach ($cardsList as $c) {
        $dt = (string) $c['trip_date'];
        if (!isset($daysMap[$dt])) {
            $daysMap[$dt] = [
                'date'       => $dt,
                'weekday_ar' => (string) ($c['weekday_ar'] ?? ''),
                'totals'     => [
                    'booked_pax'               => 0,
                    'booked_total_intro_dives' => 0,
                    'extra_dives_count'        => 0,
                ],
                'boats'      => [],
            ];
        }
        $daysMap[$dt]['boats'][]                                  = $c;
        $daysMap[$dt]['totals']['booked_pax']                    += (int) $c['booked_pax'];
        $daysMap[$dt]['totals']['booked_total_intro_dives']      += (int) $c['booked_total_intro_dives'];
        $daysMap[$dt]['totals']['extra_dives_count']             += (int) $c['extra_dives_count'];

        $summary['booked_pax']               += (int) $c['booked_pax'];
        $summary['booked_snk']               += (int) $c['booked_snk'];
        $summary['booked_divers']            += (int) $c['booked_divers'];
        $summary['booked_intro1']            += (int) $c['booked_intro1'];
        $summary['booked_intro2']            += (int) $c['booked_intro2'];
        $summary['booked_total_intro_dives'] += (int) $c['booked_total_intro_dives'];
        $summary['extra_dives_count']        += (int) $c['extra_dives_count'];

        foreach ($c['allocations'] as $alRow) {
            $summary['allocations_count']++;
            if (strtoupper((string) ($alRow['employment_type'] ?? '')) === 'FREELANCE') {
                $summary['freelance_alloc_count']++;
            } else {
                $summary['permanent_alloc_count']++;
            }
        }
        if ($canSeeCost) {
            foreach ($c['extra_dives'] as $edRow) {
                $summary['extra_dives_rev_egp']  = round($summary['extra_dives_rev_egp'] + (float) ($edRow['collected_egp_equiv'] ?? 0.0), 2);
                $summary['extra_dives_comm_egp'] = round($summary['extra_dives_comm_egp'] + (float) ($edRow['diver_comm_egp'] ?? 0.0), 2);
            }
        }
    }

    $availDates = array_column(
        $pdo->query("SELECT DISTINCT trip_date FROM reservations_fact WHERE trip_date != '' ORDER BY trip_date DESC LIMIT 45")->fetchAll(),
        'trip_date'
    );
    $availBoats = array_column(
        $pdo->query("SELECT DISTINCT UPPER(TRIM(executor)) AS bt FROM reservations_fact WHERE TRIM(executor) != '' UNION SELECT DISTINCT UPPER(TRIM(boat_code)) AS bt FROM boat_daily_diver_allocations ORDER BY bt ASC LIMIT 60")->fetchAll(),
        'bt'
    );
    $horizonOut = strtolower(trim((string) ($q['horizon'] ?? ($dateFilter !== '' ? 'day' : 'month'))));

    $daysOut = array_values($daysMap);
    $activeOpsDate = $dateFilter;
    if ($activeOpsDate === '' && !empty($daysOut)) {
        $activeOpsDate = (string) ($daysOut[0]['date'] ?? '');
    }

    $opsWorkspace = function_exists('sc_erp_build_daily_operations_workspace')
        ? sc_erp_build_daily_operations_workspace($pdo, $activeOpsDate, $boatFilter, $user, $perms)
        : null;

    return [
        'ok'                  => true,
        'can_view_trip_costs' => $canSeeCost,
        'filters'             => [
            'horizon' => $horizonOut,
            'date'    => $dateFilter !== '' ? $dateFilter : ($opsWorkspace['active_date'] ?? ''),
            'month'   => $month,
            'boat'    => $boatFilter,
        ],
        'available_dates'     => $availDates,
        'available_boats'     => $availBoats,
        'divers'              => sc_erp_get_divers_directory($pdo, $user, $perms)['all_divers'],
        'summary'             => $summary,
        'days'                => $daysOut,
        'cards'               => $cardsList,
        'operation_workspace' => $opsWorkspace,
    ];
}

/**
 * Separated Permanent Divers Commission Ledger (Sheet1) vs Freelance Divers Commission Ledger (Sheet2).
 * RESTRICTED to Owners, GM, Chief Accountant & Accounting Manager (`can_view_trip_costs` == true).
 *
 * @return array<string,mixed>
 */
function sc_erp_build_separated_diver_commissions_ledgers(PDO $pdo, array $q): array
{
    sc_erp_ensure_v318_schema($pdo);
    $month      = strtoupper(trim((string) ($q['month'] ?? 'ALL')));
    $ledgerType = strtoupper(trim((string) ($q['ledger_type'] ?? 'ALL')));
    $divFilter  = strtoupper(trim((string) ($q['diver_code'] ?? 'ALL')));

    $divers = [];
    foreach ($pdo->query('SELECT * FROM divers_directory ORDER BY employment_type ASC, name_ar ASC')->fetchAll() as $d) {
        $divers[(string) $d['diver_code']] = $d;
    }

    $where = ['1=1'];
    $args  = [];
    if ($month !== '' && $month !== 'ALL' && preg_match('/^\d{4}-\d{2}$/', $month)) {
        $where[] = 'period_month = ?';
        $args[]  = $month;
    }
    if ($divFilter !== '' && $divFilter !== 'ALL') {
        $where[] = 'UPPER(diver_code) = ?';
        $args[]  = $divFilter;
    }
    $wSql = implode(' AND ', $where);

    $allocSt = $pdo->prepare("SELECT * FROM boat_daily_diver_allocations WHERE {$wSql} ORDER BY trip_date DESC, boat_code ASC, id DESC");
    $allocSt->execute($args);
    $allocRows = $allocSt->fetchAll();

    $extraSt = $pdo->prepare("SELECT * FROM boat_daily_extra_dives WHERE {$wSql} ORDER BY trip_date DESC, boat_code ASC, id DESC");
    $extraSt->execute($args);
    $extraRows = $extraSt->fetchAll();

    // Index extras by diver_code|trip_date|boat_code AND accumulate per-diver totals
    $extraByKey   = [];
    $extraByDiver = [];
    foreach ($extraRows as $ed) {
        $dc  = (string) $ed['diver_code'];
        $dt  = (string) $ed['trip_date'];
        $bt  = strtoupper(trim((string) $ed['boat_code']));
        $key = $dc . '|' . $dt . '|' . $bt;
        if (!isset($extraByKey[$key])) {
            $extraByKey[$key] = ['count' => 0, 'rev_egp' => 0.0, 'comm_egp' => 0.0];
        }
        $extraByKey[$key]['count']   += (int) $ed['extra_dives_count'];
        $extraByKey[$key]['rev_egp']  = round($extraByKey[$key]['rev_egp'] + (float) $ed['collected_egp_equiv'], 2);
        $extraByKey[$key]['comm_egp'] = round($extraByKey[$key]['comm_egp'] + (float) $ed['diver_comm_egp'], 2);

        if (!isset($extraByDiver[$dc])) {
            $extraByDiver[$dc] = ['count' => 0, 'rev_egp' => 0.0, 'comm_egp' => 0.0];
        }
        $extraByDiver[$dc]['count']   += (int) $ed['extra_dives_count'];
        $extraByDiver[$dc]['rev_egp']  = round($extraByDiver[$dc]['rev_egp'] + (float) $ed['collected_egp_equiv'], 2);
        $extraByDiver[$dc]['comm_egp'] = round($extraByDiver[$dc]['comm_egp'] + (float) $ed['diver_comm_egp'], 2);
    }

    $initLedger = static fn(): array => [
        'rows'          => [],
        'diver_summary' => [],
        'totals'        => [
            'days_count'             => 0,
            'total_intro_units'      => 0,
            'free_quota_units'       => 0,
            'paid_intro_units'       => 0,
            'intro_comm_egp'         => 0.0,
            'daily_wages_egp'        => 0.0,
            'cert_course_comm_egp'   => 0.0,
            'extra_dives_count'      => 0,
            'extra_dives_rev_egp'    => 0.0,
            'extra_dives_comm_egp'   => 0.0,
            'other_adj_egp'          => 0.0,
            'gross_payable_egp'      => 0.0,
            'paid_egp'               => 0.0,
            'rest_payable_egp'       => 0.0,
        ],
    ];

    $permLedger = $initLedger();
    $freeLedger = $initLedger();
    $consumedExtraKeys = [];

    $pushLine = static function (array &$ledger, array $line) {
        $ledger['rows'][] = $line;
        $dc = (string) $line['diver_code'];
        if (!isset($ledger['diver_summary'][$dc])) {
            $ledger['diver_summary'][$dc] = [
                'diver_code'           => $dc,
                'name_ar'              => $line['diver_name_ar'],
                'name_en'              => $line['diver_name_en'],
                'days_worked'          => 0,
                'total_intro_units'    => 0,
                'free_quota_units'     => 0,
                'paid_intro_units'     => 0,
                'daily_wages_egp'      => 0.0,
                'intro_comm_egp'       => 0.0,
                'cert_course_comm_egp' => 0.0,
                'extra_dives_count'    => 0,
                'extra_dives_rev_egp'  => 0.0,
                'extra_dives_comm_egp' => 0.0,
                'other_adj_egp'        => 0.0,
                'gross_payable_egp'    => 0.0,
                'paid_egp'             => 0.0,
                'rest_payable_egp'     => 0.0,
            ];
        }
        $ds = &$ledger['diver_summary'][$dc];
        $ds['days_worked']++;
        $ds['total_intro_units']    += (int) $line['total_intro_units'];
        $ds['free_quota_units']     += (int) $line['free_intro_quota'];
        $ds['paid_intro_units']     += (int) $line['paid_intro_units'];
        $ds['daily_wages_egp']      = round($ds['daily_wages_egp'] + (float) $line['daily_wage_egp'], 2);
        $ds['intro_comm_egp']       = round($ds['intro_comm_egp'] + (float) $line['intro_comm_egp'], 2);
        $ds['cert_course_comm_egp'] = round($ds['cert_course_comm_egp'] + (float) $line['cert_or_course_comm_egp'], 2);
        $ds['extra_dives_count']    += (int) $line['extra_dives_count'];
        $ds['extra_dives_rev_egp']  = round($ds['extra_dives_rev_egp'] + (float) $line['extra_dives_rev_egp'], 2);
        $ds['extra_dives_comm_egp'] = round($ds['extra_dives_comm_egp'] + (float) $line['extra_dives_comm_egp'], 2);
        $ds['other_adj_egp']        = round($ds['other_adj_egp'] + (float) $line['other_adj_egp'], 2);
        $ds['gross_payable_egp']    = round($ds['gross_payable_egp'] + (float) $line['line_total_egp'], 2);
        $ds['paid_egp']             = round($ds['paid_egp'] + (float) $line['paid_egp'], 2);
        $ds['rest_payable_egp']     = round($ds['gross_payable_egp'] - $ds['paid_egp'], 2);

        $lt = &$ledger['totals'];
        $lt['days_count']++;
        $lt['total_intro_units']    += (int) $line['total_intro_units'];
        $lt['free_quota_units']     += (int) $line['free_intro_quota'];
        $lt['paid_intro_units']     += (int) $line['paid_intro_units'];
        $lt['daily_wages_egp']      = round($lt['daily_wages_egp'] + (float) $line['daily_wage_egp'], 2);
        $lt['intro_comm_egp']       = round($lt['intro_comm_egp'] + (float) $line['intro_comm_egp'], 2);
        $lt['cert_course_comm_egp'] = round($lt['cert_course_comm_egp'] + (float) $line['cert_or_course_comm_egp'], 2);
        $lt['extra_dives_count']    += (int) $line['extra_dives_count'];
        $lt['extra_dives_rev_egp']  = round($lt['extra_dives_rev_egp'] + (float) $line['extra_dives_rev_egp'], 2);
        $lt['extra_dives_comm_egp'] = round($lt['extra_dives_comm_egp'] + (float) $line['extra_dives_comm_egp'], 2);
        $lt['other_adj_egp']        = round($lt['other_adj_egp'] + (float) $line['other_adj_egp'], 2);
        $lt['gross_payable_egp']    = round($lt['gross_payable_egp'] + (float) $line['line_total_egp'], 2);
        $lt['paid_egp']             = round($lt['paid_egp'] + (float) $line['paid_egp'], 2);
        $lt['rest_payable_egp']     = round($lt['gross_payable_egp'] - $lt['paid_egp'], 2);
    };

    foreach ($allocRows as $al) {
        $dc      = (string) $al['diver_code'];
        $dv      = $divers[$dc] ?? null;
        $empType = strtoupper((string) ($dv['employment_type'] ?? $al['employment_type'] ?? 'PERMANENT'));
        $dt      = (string) $al['trip_date'];
        $bt      = strtoupper(trim((string) $al['boat_code']));
        $ekey    = $dc . '|' . $dt . '|' . $bt;
        $exMatch = isset($extraByKey[$ekey]) && !isset($consumedExtraKeys[$ekey]) ? $extraByKey[$ekey] : ['count' => 0, 'rev_egp' => 0.0, 'comm_egp' => 0.0];
        $consumedExtraKeys[$ekey] = true;

        $lineTot = round(
            (float) $al['daily_wage_egp']
            + (float) $al['intro_comm_egp']
            + (float) $al['cert_or_course_comm_egp']
            + (float) $exMatch['comm_egp']
            + (float) $al['other_adj_egp'],
            2
        );
        $line = [
            'id'                    => (int) $al['id'],
            'trip_date'             => $dt,
            'period_month'          => (string) $al['period_month'],
            'branch_code'           => (string) $al['branch_code'],
            'boat_code'             => $bt,
            'diver_code'            => $dc,
            'diver_name_ar'         => $dv ? (string) $dv['name_ar'] : $dc,
            'diver_name_en'         => $dv ? (string) $dv['name_en'] : $dc,
            'employment_type'       => $empType,
            'snk_guided_pax'        => (int) $al['snk_guided_pax'],
            'intro1_executed'       => (int) $al['intro1_executed'],
            'intro2_executed'       => (int) $al['intro2_executed'],
            'total_intro_units'     => (int) $al['total_intro_units'],
            'cert_dives_executed'   => (int) $al['cert_dives_executed'],
            'free_intro_quota'      => (int) $al['free_intro_quota'],
            'paid_intro_units'      => (int) $al['paid_intro_units'],
            'daily_wage_egp'        => (float) $al['daily_wage_egp'],
            'intro_comm_egp'        => (float) $al['intro_comm_egp'],
            'cert_or_course_comm_egp' => (float) $al['cert_or_course_comm_egp'],
            'extra_dives_count'     => (int) $exMatch['count'],
            'extra_dives_rev_egp'   => (float) $exMatch['rev_egp'],
            'extra_dives_comm_egp'  => (float) $exMatch['comm_egp'],
            'other_adj_egp'         => (float) $al['other_adj_egp'],
            'line_total_egp'        => $lineTot,
            'paid_egp'              => (float) $al['paid_egp'],
            'rest_egp'              => round($lineTot - (float) $al['paid_egp'], 2),
            'notes'                 => (string) $al['notes'],
        ];
        if ($empType === 'FREELANCE') {
            $pushLine($freeLedger, $line);
        } else {
            $pushLine($permLedger, $line);
        }
    }

    // Also include standalone Onboard Extra Dives where diver had no separate allocation row that day
    foreach ($extraRows as $ed) {
        $dc   = (string) $ed['diver_code'];
        $dt   = (string) $ed['trip_date'];
        $bt   = strtoupper(trim((string) $ed['boat_code']));
        $ekey = $dc . '|' . $dt . '|' . $bt;
        if (isset($consumedExtraKeys[$ekey])) {
            continue;
        }
        $consumedExtraKeys[$ekey] = true;
        $exMatch = $extraByKey[$ekey] ?? ['count' => (int) $ed['extra_dives_count'], 'rev_egp' => (float) $ed['collected_egp_equiv'], 'comm_egp' => (float) $ed['diver_comm_egp']];
        $dv      = $divers[$dc] ?? null;
        $empType = strtoupper((string) ($dv['employment_type'] ?? 'PERMANENT'));
        $lineTot = round((float) $exMatch['comm_egp'], 2);
        $line = [
            'id'                    => 0,
            'trip_date'             => $dt,
            'period_month'          => (string) $ed['period_month'],
            'branch_code'           => $dv ? (string) $dv['branch_code'] : 'JETTY',
            'boat_code'             => $bt,
            'diver_code'            => $dc,
            'diver_name_ar'         => $dv ? (string) $dv['name_ar'] : $dc,
            'diver_name_en'         => $dv ? (string) $dv['name_en'] : $dc,
            'employment_type'       => $empType,
            'snk_guided_pax'        => 0,
            'intro1_executed'       => 0,
            'intro2_executed'       => 0,
            'total_intro_units'     => 0,
            'cert_dives_executed'   => 0,
            'free_intro_quota'      => $empType === 'PERMANENT' ? 4 : 0,
            'paid_intro_units'      => 0,
            'daily_wage_egp'        => 0.0,
            'intro_comm_egp'        => 0.0,
            'cert_or_course_comm_egp' => 0.0,
            'extra_dives_count'     => (int) $exMatch['count'],
            'extra_dives_rev_egp'   => (float) $exMatch['rev_egp'],
            'extra_dives_comm_egp'  => (float) $exMatch['comm_egp'],
            'other_adj_egp'         => 0.0,
            'line_total_egp'        => $lineTot,
            'paid_egp'              => 0.0,
            'rest_egp'              => $lineTot,
            'notes'                 => 'Onboard Extra Dives: ' . (string) $ed['notes'],
        ];
        if ($empType === 'FREELANCE') {
            $pushLine($freeLedger, $line);
        } else {
            $pushLine($permLedger, $line);
        }
    }

    $permLedger['diver_summary'] = array_values($permLedger['diver_summary']);
    $freeLedger['diver_summary'] = array_values($freeLedger['diver_summary']);
    usort($permLedger['diver_summary'], static fn(array $a, array $b): int => $b['gross_payable_egp'] <=> $a['gross_payable_egp']);
    usort($freeLedger['diver_summary'], static fn(array $a, array $b): int => $b['gross_payable_egp'] <=> $a['gross_payable_egp']);

    return [
        'ok'               => true,
        'filters'          => ['month' => $month, 'ledger_type' => $ledgerType, 'diver_code' => $divFilter],
        'permanent_ledger' => $permLedger,
        'freelance_ledger' => $freeLedger,
        'divers'           => array_values($divers),
    ];
}

/**
 * Official Trip Categories Catalog for Reservation Sheet Grouping & Row Move-to-Group.
 * Separates Submarine vs Glass Boat and places Parasailing cleanly inside Water Sports.
 *
 * @return array<string, array{key:string, order:int, icon:string, label_en:string, label_ar:string}>
 */
/**
 * Deterministic distinct color palette for Supplier & Executor grouping banners/badges.
 *
 * @return array{color_hex:string, color_light:string, bg_rgba:string, border_rgba:string}
 */
function sc_erp_group_color_palette(string $key): array
{
    $explicit = [
        'SEA_COLLEGE'       => ['#06b6d4', '#67e8f9', 'rgba(6, 182, 212, 0.22)',   'rgba(6, 182, 212, 0.65)'],
        'AP_BAKAR'          => ['#ef4444', '#fca5a5', 'rgba(239, 68, 68, 0.22)',   'rgba(239, 68, 68, 0.65)'],
        'AP_SHARMINA'       => ['#ec4899', '#f9a8d4', 'rgba(236, 72, 153, 0.22)',  'rgba(236, 72, 153, 0.65)'],
        'AP_A_SAAD'         => ['#eab308', '#fde047', 'rgba(234, 179, 8, 0.22)',   'rgba(234, 179, 8, 0.65)'],
        'AP_SUBMARINE'      => ['#f97316', '#fdba74', 'rgba(249, 115, 22, 0.22)',  'rgba(249, 115, 22, 0.65)'],
        'AP_DOLPHIN'        => ['#0ea5e9', '#7dd3fc', 'rgba(14, 165, 233, 0.22)',  'rgba(14, 165, 233, 0.65)'],
        'AP_DINNER'         => ['#d946ef', '#f0abfc', 'rgba(217, 70, 239, 0.22)',  'rgba(217, 70, 239, 0.65)'],
        'AP_DINNER_CRUISE'  => ['#d946ef', '#f0abfc', 'rgba(217, 70, 239, 0.22)',  'rgba(217, 70, 239, 0.65)'],
        'AP_SPHINX'         => ['#8b5cf6', '#c4b5fd', 'rgba(139, 92, 246, 0.22)',  'rgba(139, 92, 246, 0.65)'],
        'AP_ELNAHAS'        => ['#6366f1', '#a5b4fc', 'rgba(99, 102, 241, 0.22)',  'rgba(99, 102, 241, 0.65)'],
        'AP_HADY_FANAR'     => ['#14b8a6', '#5eead4', 'rgba(20, 184, 166, 0.22)',  'rgba(20, 184, 166, 0.65)'],
        'AP_INFINITY'       => ['#10b981', '#6ee7b7', 'rgba(16, 185, 129, 0.22)',  'rgba(16, 185, 129, 0.65)'],
        'AP_EXTERNAL_BOATS' => ['#3b82f6', '#93c5fd', 'rgba(59, 130, 246, 0.22)',  'rgba(59, 130, 246, 0.65)'],
        'AP_HORSE'          => ['#f59e0b', '#fcd34d', 'rgba(245, 158, 11, 0.22)',  'rgba(245, 158, 11, 0.65)'],
        'OMAR 4'            => ['#06b6d4', '#67e8f9', 'rgba(6, 182, 212, 0.22)',   'rgba(6, 182, 212, 0.65)'],
        'OCEANO'            => ['#3b82f6', '#93c5fd', 'rgba(59, 130, 246, 0.22)',  'rgba(59, 130, 246, 0.65)'],
        'NIZAR'             => ['#f59e0b', '#fcd34d', 'rgba(245, 158, 11, 0.22)',  'rgba(245, 158, 11, 0.65)'],
        'SOHS'              => ['#10b981', '#6ee7b7', 'rgba(16, 185, 129, 0.22)',  'rgba(16, 185, 129, 0.65)'],
        'OMAR 1'            => ['#0ea5e9', '#7dd3fc', 'rgba(14, 165, 233, 0.22)',  'rgba(14, 165, 233, 0.65)'],
        'FANAR'             => ['#14b8a6', '#5eead4', 'rgba(20, 184, 166, 0.22)',  'rgba(20, 184, 166, 0.65)'],
        'SHARMINA'          => ['#ec4899', '#f9a8d4', 'rgba(236, 72, 153, 0.22)',  'rgba(236, 72, 153, 0.65)'],
        'SPHINX'            => ['#8b5cf6', '#c4b5fd', 'rgba(139, 92, 246, 0.22)',  'rgba(139, 92, 246, 0.65)'],
        'BAKAR'             => ['#ef4444', '#fca5a5', 'rgba(239, 68, 68, 0.22)',   'rgba(239, 68, 68, 0.65)'],
        'UNITED SUBMARINE'  => ['#f97316', '#fdba74', 'rgba(249, 115, 22, 0.22)',  'rgba(249, 115, 22, 0.65)'],
        'SUBMARINE'         => ['#f97316', '#fdba74', 'rgba(249, 115, 22, 0.22)',  'rgba(249, 115, 22, 0.65)'],
        'UNASSIGNED'        => ['#64748b', '#cbd5e1', 'rgba(100, 116, 139, 0.22)', 'rgba(100, 116, 139, 0.65)'],
    ];
    $u = strtoupper(trim($key));
    if (isset($explicit[$u])) {
        [$hx, $lt, $bg, $bd] = $explicit[$u];
        return ['color_hex' => $hx, 'color_light' => $lt, 'bg_rgba' => $bg, 'border_rgba' => $bd];
    }
    $ring = [
        ['#06b6d4', '#67e8f9', 'rgba(6, 182, 212, 0.22)',  'rgba(6, 182, 212, 0.65)'],
        ['#3b82f6', '#93c5fd', 'rgba(59, 130, 246, 0.22)', 'rgba(59, 130, 246, 0.65)'],
        ['#f59e0b', '#fcd34d', 'rgba(245, 158, 11, 0.22)', 'rgba(245, 158, 11, 0.65)'],
        ['#8b5cf6', '#c4b5fd', 'rgba(139, 92, 246, 0.22)', 'rgba(139, 92, 246, 0.65)'],
        ['#14b8a6', '#5eead4', 'rgba(20, 184, 166, 0.22)', 'rgba(20, 184, 166, 0.65)'],
        ['#10b981', '#6ee7b7', 'rgba(16, 185, 129, 0.22)', 'rgba(16, 185, 129, 0.65)'],
        ['#ec4899', '#f9a8d4', 'rgba(236, 72, 153, 0.22)', 'rgba(236, 72, 153, 0.65)'],
        ['#f97316', '#fdba74', 'rgba(249, 115, 22, 0.22)', 'rgba(249, 115, 22, 0.65)'],
        ['#84cc16', '#bef264', 'rgba(132, 204, 22, 0.22)', 'rgba(132, 204, 22, 0.65)'],
        ['#d946ef', '#f0abfc', 'rgba(217, 70, 239, 0.22)', 'rgba(217, 70, 239, 0.65)'],
        ['#ef4444', '#fca5a5', 'rgba(239, 68, 68, 0.22)',  'rgba(239, 68, 68, 0.65)'],
        ['#eab308', '#fde047', 'rgba(234, 179, 8, 0.22)',  'rgba(234, 179, 8, 0.65)'],
    ];
    [$hx, $lt, $bg, $bd] = $ring[abs(crc32($u)) % count($ring)];
    return ['color_hex' => $hx, 'color_light' => $lt, 'bg_rgba' => $bg, 'border_rgba' => $bd];
}

function sc_erp_get_trip_categories_catalog(): array
{
    return [
        'WHITE_ISLAND_RAS_MO' => [
            'key'         => 'WHITE_ISLAND_RAS_MO',
            'order'       => 1,
            'icon'        => '🏝️',
            'label_en'    => 'White Island & Ras Mohammed by Boat',
            'label_ar'    => 'الجزيرة البيضاء ورأس محمد بالمركب (وايت آيلاند)',
            'color_hex'   => '#06b6d4',
            'color_light' => '#67e8f9',
            'bg_rgba'     => 'rgba(6, 182, 212, 0.22)',
            'border_rgba' => 'rgba(6, 182, 212, 0.65)',
        ],
        'TIRAN_BOAT' => [
            'key'         => 'TIRAN_BOAT',
            'order'       => 2,
            'icon'        => '⛵',
            'label_en'    => 'Tiran Island & Sea Yachts',
            'label_ar'    => 'جزيرة تيران واليخوت البحرية',
            'color_hex'   => '#3b82f6',
            'color_light' => '#93c5fd',
            'bg_rgba'     => 'rgba(59, 130, 246, 0.22)',
            'border_rgba' => 'rgba(59, 130, 246, 0.65)',
        ],
        'PRIVATE_BOAT' => [
            'key'         => 'PRIVATE_BOAT',
            'order'       => 3,
            'icon'        => '🛥️',
            'label_en'    => 'Private Boat & VIP Yacht Charter',
            'label_ar'    => 'يخت خاص وحجوزات المراكب الخاصة (Private Boat)',
            'color_hex'   => '#f59e0b',
            'color_light' => '#fcd34d',
            'bg_rgba'     => 'rgba(245, 158, 11, 0.22)',
            'border_rgba' => 'rgba(245, 158, 11, 0.65)',
        ],
        'BOAT_SHARING' => [
            'key'         => 'BOAT_SHARING',
            'order'       => 4,
            'icon'        => '🤝',
            'label_en'    => 'Boat Sharing & Partner Yachts',
            'label_ar'    => 'رحلات المشاركة على اليخوت المشتركة (Boat Sharing)',
            'color_hex'   => '#8b5cf6',
            'color_light' => '#c4b5fd',
            'bg_rgba'     => 'rgba(139, 92, 246, 0.22)',
            'border_rgba' => 'rgba(139, 92, 246, 0.65)',
        ],
        'SHORE_DIVE' => [
            'key'         => 'SHORE_DIVE',
            'order'       => 5,
            'icon'        => '🏖️',
            'label_en'    => 'Shore Dive & Beach Reef (Fanar / House Reef)',
            'label_ar'    => 'غطس الشاطئ والفنار والشعاب الشاطئية (Shore Dive)',
            'color_hex'   => '#14b8a6',
            'color_light' => '#5eead4',
            'bg_rgba'     => 'rgba(20, 184, 166, 0.22)',
            'border_rgba' => 'rgba(20, 184, 166, 0.65)',
        ],
        'DIVING_COURSES' => [
            'key'         => 'DIVING_COURSES',
            'order'       => 6,
            'icon'        => '🤿',
            'label_en'    => 'Scuba Diving, Intro Dives & PADI Courses',
            'label_ar'    => 'الغطس والغطس التجريبي ودورات PADI',
            'color_hex'   => '#10b981',
            'color_light' => '#6ee7b7',
            'bg_rgba'     => 'rgba(16, 185, 129, 0.22)',
            'border_rgba' => 'rgba(16, 185, 129, 0.65)',
        ],
        'WATER_SPORTS' => [
            'key'         => 'WATER_SPORTS',
            'order'       => 7,
            'icon'        => '🪂',
            'label_en'    => 'Water Sports (Parasailing, Banana, Tube, Speedboat & Zodiac)',
            'label_ar'    => 'الألعاب المائية والباراشوت واللنشات السريعة والزودياك',
            'color_hex'   => '#ec4899',
            'color_light' => '#f9a8d4',
            'bg_rgba'     => 'rgba(236, 72, 153, 0.22)',
            'border_rgba' => 'rgba(236, 72, 153, 0.65)',
        ],
        'SUBMARINE' => [
            'key'         => 'SUBMARINE',
            'order'       => 8,
            'icon'        => '🔭',
            'label_en'    => 'Submarine & Royal Seascope',
            'label_ar'    => 'الغواصة الملكية والسي سكوب (Submarine)',
            'color_hex'   => '#f97316',
            'color_light' => '#fdba74',
            'bg_rgba'     => 'rgba(249, 115, 22, 0.22)',
            'border_rgba' => 'rgba(249, 115, 22, 0.65)',
        ],
        'GLASS_BOAT' => [
            'key'         => 'GLASS_BOAT',
            'order'       => 9,
            'icon'        => '🛶',
            'label_en'    => 'Glassboat (Coral Reef Glass-Bottom Boat)',
            'label_ar'    => 'القارب الزجاجي لمشاهدة الشعاب (Glassboat)',
            'color_hex'   => '#84cc16',
            'color_light' => '#bef264',
            'bg_rgba'     => 'rgba(132, 204, 22, 0.22)',
            'border_rgba' => 'rgba(132, 204, 22, 0.65)',
        ],
        'DOLPHIN' => [
            'key'         => 'DOLPHIN',
            'order'       => 10,
            'icon'        => '🐬',
            'label_en'    => 'Dolphin Show & Swim',
            'label_ar'    => 'عرض وسباحة الدولفين (Dolphin)',
            'color_hex'   => '#0ea5e9',
            'color_light' => '#7dd3fc',
            'bg_rgba'     => 'rgba(14, 165, 233, 0.22)',
            'border_rgba' => 'rgba(14, 165, 233, 0.65)',
        ],
        'DINNER_CRUISE' => [
            'key'         => 'DINNER_CRUISE',
            'order'       => 11,
            'icon'        => '🍽️',
            'label_en'    => 'Dinner Cruise Yacht',
            'label_ar'    => 'سهرة اليخت والعشاء البحري (Dinner Cruise)',
            'color_hex'   => '#d946ef',
            'color_light' => '#f0abfc',
            'bg_rgba'     => 'rgba(217, 70, 239, 0.22)',
            'border_rgba' => 'rgba(217, 70, 239, 0.65)',
        ],
        'SAFARI_DESERT' => [
            'key'         => 'SAFARI_DESERT',
            'order'       => 12,
            'icon'        => '🏜️',
            'label_en'    => 'Desert Safari (Quad / Buggy / Camel / Horse / Bedouin)',
            'label_ar'    => 'رحلات السفاري والبيتش باجي والجمل والخيل والعشاء البدوي',
            'color_hex'   => '#ef4444',
            'color_light' => '#fca5a5',
            'bg_rgba'     => 'rgba(239, 68, 68, 0.22)',
            'border_rgba' => 'rgba(239, 68, 68, 0.65)',
        ],
        'CAIRO_DAHAB_LAND' => [
            'key'         => 'CAIRO_DAHAB_LAND',
            'order'       => 13,
            'icon'        => '🚌',
            'label_en'    => 'Canyon & Dahab, Ras Mo Bus, Cairo, Luxor & St. Catherine',
            'label_ar'    => 'دهب وكانيون ورأس محمد باص والقاهرة والأقصر وسانت كاترين',
            'color_hex'   => '#eab308',
            'color_light' => '#fde047',
            'bg_rgba'     => 'rgba(234, 179, 8, 0.22)',
            'border_rgba' => 'rgba(234, 179, 8, 0.65)',
        ],
        'OTHER_ACTIVITIES' => [
            'key'         => 'OTHER_ACTIVITIES',
            'order'       => 14,
            'icon'        => '🧭',
            'label_en'    => 'Other Activities & Special Trips',
            'label_ar'    => 'أنشطة ورحلات أخرى',
            'color_hex'   => '#64748b',
            'color_light' => '#cbd5e1',
            'bg_rgba'     => 'rgba(100, 116, 139, 0.22)',
            'border_rgba' => 'rgba(100, 116, 139, 0.65)',
        ],
    ];
}

/**
 * Classify each reservation row into a clean operational Activity Category for Reservations Grouping.
 * Honors explicit `manual_category_key` when a user manually moves a row into another Trip Category group.
 *
 * @return array{key:string, order:int, icon:string, label_en:string, label_ar:string, color_hex:string, color_light:string, bg_rgba:string, border_rgba:string}
 */
function sc_erp_classify_trip_category(array $row): array
{
    $catalog   = sc_erp_get_trip_categories_catalog();
    $manualCat = strtoupper(trim((string) ($row['manual_category_key'] ?? '')));
    if ($manualCat === 'WATERSPORTS_SPEED') {
        $manualCat = 'WATER_SPORTS';
    }
    if ($manualCat !== '' && isset($catalog[$manualCat])) {
        return $catalog[$manualCat];
    }

    $tripUp = strtoupper(trim((string) ($row['trip_name'] ?? '')));
    $codeUp = strtoupper(trim((string) ($row['unified_trip_code'] ?? '')));
    $supUp  = strtoupper(trim((string) ($row['ap_supplier_code'] ?? '')));
    $execUp = strtoupper(trim((string) ($row['executor'] ?? $row['executor_display'] ?? '')));
    $secUp  = strtoupper(trim((string) ($row['sheet_section'] ?? $row['manual_section_key'] ?? '')));
    $blob   = $tripUp . ' ' . $codeUp;

    // 1. Glassboat vs Submarine — strictly separated categories!
    if (preg_match('/GLASS[\s_-]*(BOAT|BOTTOM)|GLASSBOAT|BOAT[\s_-]*GLASS|EXC-GLASS-BOTTOM/i', $blob)) {
        return $catalog['GLASS_BOAT'];
    }
    if (preg_match('/SUB\s*MARIN|SEASCOPE|EXC-ROYAL-SUBMARINE|SUB-ROYAL/i', $blob) || $supUp === 'AP_SUBMARINE') {
        return $catalog['SUBMARINE'];
    }

    // 2. Dolphin Show & Swim (handles historical typo DOLPHHIN)
    if (preg_match('/DOLPH+IN/i', $blob) || $supUp === 'AP_DOLPHIN') {
        return $catalog['DOLPHIN'];
    }

    // 3. Dinner Cruise Yacht (strictly separate from Bedouin Safari Dinner and White Island Boats!)
    if (
        !preg_match('/BEDO?U?IN|BEDWIN|SAFARI|QUAD|BU?GGY|BAGGY|MOTO|CAM[EA]L/i', $blob)
        && (preg_match('/DINNER[\s_-]*(BOAT|CRUIS|CROUS|CRUSI|YACHT)|ROMANTIC[\s_-]*DINNER|BOAT[\s_-]*DINNER/i', $blob)
            || in_array($supUp, ['AP_DINNER', 'AP_DINNER_CRUISE'], true))
    ) {
        return $catalog['DINNER_CRUISE'];
    }

    // 4. Water Sports (Parasailing incl. PARASILING/PARSILLNG/PARACILING/PARASELING/PARASIING/PRASILING/PARISILING/PAEASILING/PARACHUTE, Banana, Tube, Sofa, Round, Ski, Speedboat, Zodiac)
    if (preg_match('/PARAS[A-Z]*L|PARAC[A-Z]*L|PARIS[A-Z]*L|PAEAS[A-Z]*L|PARASI+NG|PRASIL|PARSIL|PARACHUT|PARASHOT|\bPARA\b|BANAN[A]?|\bTUB[EA]\b|\bSOFA\b|\d*\s*RO?UND\b|WATER\s*SKI|\bSKI\b|\bWIND\b|JET\s*SKI/i', $blob)) {
        return $catalog['WATER_SPORTS'];
    }
    if (
        preg_match('/SPEE+D|SPEAD|ZOD[IAU]+[CK]+|ZOUDIC|YOU?AN[OA]|SHARM\s*REE[FB]/i', $blob)
        && !((int) ($row['dives_pax'] ?? 0) > 0 && preg_match('/\bDIVE\b/i', $tripUp) && !preg_match('/RO?UND|TUB[EA]|BANAN|ZOD[IAU]+[CK]+|ZOUDIC/i', $tripUp))
    ) {
        return $catalog['WATER_SPORTS'];
    }

    // 5. Canyon & Dahab, Ras Mohammed by Bus, Cairo, Luxor, Petra & St. Catherine / Mount Moses (checked BEFORE Safari & Private Boat!)
    if (
        !preg_match('/\b(DIVER|2\s*DIVE|3\s*DIVE)\b/i', $tripUp)
        && preg_match('/DAHAB|CAN[YI]O?N|CANIN|BLUE[\s_-]*HOLE|CAIRO|LUXOR|PETRA|CATHERIN|CATERNE|CATREN|MOU?SA|MOSES|MOUNTI?AN|BY\s*BUS|R\.?\s*M\.?\s*BY\s*BUS|RAS\s*MOHAM?MED\s*(BY\s*)?(BUS|LAND)|SNORK-RAS-LAND/i', $blob)
    ) {
        return $catalog['CAIRO_DAHAB_LAND'];
    }

    // 6. Desert Safari (checked BEFORE Private Boat so `MOTO 1D ( PRIVATE )` stays in Safari!)
    if (
        !str_contains($codeUp, 'BUNDLE-STARS')
        && (preg_match('/SAFARI|QUAD|BU?GGY|BAGGY|MOTO|CAM[EA]L|BEDO?U?IN|BEDWIN|STAR[\s_-]*GAZ|HO?U?RSE/i', $blob)
            || in_array($supUp, ['AP_BAKAR', 'AP_HORSE'], true))
    ) {
        return $catalog['SAFARI_DESERT'];
    }

    // 7. Shore Dive & Beach Reef (checked BEFORE Private Boat & Diving Courses so `30 MIN INTRO PRIVATE FANAR` & `SHORE DIVE` stay in Shore Dive!)
    if (
        preg_match('/\bSHORE\b|SHORE[\s_-]*DIV|FANARA?|BEACH|HOUSE[\s_-]*REEF|DSD-QUICK-REEF|SNORK-BEACH-DAY|\bSHORT\b/i', $blob)
        || in_array($execUp, ['FANAR', 'FANARA'], true)
        || in_array($supUp, ['AP_HADY_FANAR', 'AP_MILLINIOM'], true)
        || str_contains($secUp, 'BEACH')
    ) {
        return $catalog['SHORE_DIVE'];
    }

    // 8. Private Boat & VIP Yacht Charter
    if (
        preg_match('/\bPRIVATE\b|\bPRIVET\b|\bPRIVAT\b|PRIVATE-(1-5|6-10|11-20)|\bCHARTER\b|VIP[\s_-]*YACHT/i', $blob)
        || str_contains($secUp, 'PRIVET')
        || str_contains($secUp, 'PRIVATE')
    ) {
        return $catalog['PRIVATE_BOAT'];
    }

    // 9. Boat Sharing & Partner Yachts
    if (
        preg_match('/\bSHARING\b|^SHARE-|[\s_-]SHARE-|BOAT[\s_-]*SHARING/i', $blob)
        || str_contains($secUp, 'SHARING')
        || in_array($supUp, ['AP_SPHINX', 'AP_ELNAHAS'], true)
        || in_array($execUp, ['SPHINX', 'ELNAHAS', 'REEMA 1', 'REMA 1', 'C.PLEASURE', 'C,PLEASURE'], true)
    ) {
        return $catalog['BOAT_SHARING'];
    }

    // 10. White Island & Ras Mohammed by Boat (handles historical `WHITE ISLAN`)
    if (
        preg_match('/WHITE\s*ISLAN|RAS\s*MO.*(BOAT|YACHT|SEA|SNK|INTRO)|W\.I\b/i', $blob)
        && !preg_match('/TIRAN|BY\s*BUS|\bBUS\b/i', $blob)
    ) {
        return $catalog['WHITE_ISLAND_RAS_MO'];
    }

    // 11. Tiran Island & Sea Yachts
    if (preg_match('/TIRAN/i', $blob)) {
        return $catalog['TIRAN_BOAT'];
    }

    // 12. Scuba Diving, Intro Dives & PADI Courses (boat dives, courses, Thistlegorm)
    if (
        (int) ($row['dives_pax'] ?? 0) > 0
        || (int) ($row['intro1_pax'] ?? 0) > 0
        || (int) ($row['intro2_pax'] ?? 0) > 0
        || preg_match('/DIV|INTRO|DSD|O\.?W\.?[CD]|A\.?O\.?W\.?D?|PADI|CHECK\s*DIVE|THISTLEGORM|BUBBLEMAKER|NITROX|RESCUE/i', $blob)
        || $execUp === 'SHARM DIVERS'
    ) {
        return $catalog['DIVING_COURSES'];
    }

    // 13. Remaining Sea / Yacht / Boat / Snorkeling trips
    if (preg_match('/SEA\s*FOOD|YACHT|BOAT|SNK|SNORKEL|ISLAND/i', $blob)) {
        return $catalog['WHITE_ISLAND_RAS_MO'];
    }

    return $catalog['OTHER_ACTIVITIES'];
}

/**
 * Normalize historical Excel spelling variants of Executor / Boat names (`EXCUTER`) into clean canonical keys
 * so grouping by Executor never splits one boat across typos like `OMAR 4` / `OMAR  4` / `OMER 4` or `OCEANO` / `OCHINO`.
 */
function sc_erp_canonicalize_executor_key(string $rawExec): string
{
    $u = strtoupper(trim((string) preg_replace('/\s+/', ' ', $rawExec)));
    if ($u === '' || $u === '—' || $u === '-') {
        return 'UNASSIGNED';
    }
    if (str_starts_with($u, 'SEA COLLEGE') || str_contains($u, 'OWN FLEET')) {
        return 'SEA COLLEGE';
    }
    $aliases = [
        'OMAR 4'       => ['OMAR 4', 'OMER 4', 'OMAR_4', 'OMAR4'],
        'OMAR 1'       => ['OMAR 1', 'OMER 1', 'OMAR_1', 'OMAR1'],
        'OCEANO'       => ['OCEANO', 'OCHINO', 'OCIANO'],
        'SOHS'         => ['SOHS', 'SEHSS', 'SHESS'],
        'SEA COLLEGE'  => ['SEA COLLEGE', 'SEACOLLAGE', 'SEA COLLAGE', 'SEA COLLEGEG', 'SEACOLLEGE', 'SEA_COLLEGE'],
        'REEMA 1'      => ['REEMA 1', 'REMA 1', 'REEMA_1', 'REEMA1'],
        'C.PLEASURE'   => ['C.PLEASURE', 'C,PLEASURE', 'C_PLEASURE', 'C PLEASURE'],
        'CRAZY SHARK'  => ['CRAZY SHARK', 'CRIZY SHARK', 'CREZY SHARK'],
        'KING MISHO'   => ['KING MISHO', 'KING MIISHO', 'KING_MISHO'],
        'INFINITY'     => ['INFINITY', 'INFINTY'],
        'A.SAAD'       => ['A.SAAD', 'SAAD', 'A_SAAD', 'AHMED SAAD'],
        'BAKAR'        => ['BAKAR', 'BAKKAR'],
        'SHARMINA'     => ['SHARMINA', 'SHARMMINYA', 'SHARMINYA', 'SHARMINIA'],
        'FANAR'        => ['FANAR', 'FANARA'],
        'DINNER CRUISE'=> ['DINNER CRUISE', 'DINNER', 'LUXURY', 'LUXURY CROUS', 'LUXURY CRUSE', 'LUXURY CRUISE'],
        'CYRENE'       => ['CYRENE', 'CRYENE', 'CYREEN'],
        'MABROUKA'     => ['MABROUKA', 'ELMABROKA', 'EL MABROUKA'],
        'C.AHMED ALI'  => ['C.AHMED ALI', 'C. AH ALI', 'AHMED ALI'],
        'KAMATCO'      => ['KAMATCO', 'CAMATSHO'],
        'SHARM REEF'   => ['SHARM REEF', 'SHARM REEB', 'SHARM_REEF'],
    ];
    foreach ($aliases as $canon => $list) {
        if (in_array($u, $list, true)) {
            return $canon;
        }
    }
    return $u;
}

/**
 * Resolve canonical Supplier group metadata (`supplier_code`, `icon`, `label_en`, `label_ar`, color palette) for a reservation row,
 * cleanly distinct from the Executor (`EXCUTER`) boat/driver!
 *
 * @param array<string, mixed> $row
 * @param array<string, array{code:string, name_en:string, name_ar:string, tab:string}> $supDirMap
 * @return array{key:string, icon:string, label_en:string, label_ar:string, color_hex:string, color_light:string, bg_rgba:string, border_rgba:string}
 */
function sc_erp_resolve_row_supplier_meta(array $row, array $supDirMap = []): array
{
    $rawSup = strtoupper(trim((string) ($row['ap_supplier_code'] ?? '')));
    $execKey = sc_erp_canonicalize_executor_key((string) ($row['executor_display'] ?? $row['executor'] ?? ''));
    $tripUp = strtoupper(trim((string) ($row['trip_name'] ?? '') . ' ' . (string) ($row['unified_trip_code'] ?? '')));

    $inHouseExecs = ['OMAR 4', 'OCEANO', 'NIZAR', 'SOHS', 'OMAR 1', 'SEA COLLEGE', 'YOUANA', 'SHARM REEF', 'CYRENE', 'FAYROUZ'];

    if ($rawSup === 'SEA_COLLEGE') {
        $supCode = 'SEA_COLLEGE';
    } elseif ($rawSup === '') {
        if (in_array($execKey, $inHouseExecs, true) || $execKey === 'UNASSIGNED') {
            $supCode = 'SEA_COLLEGE';
        } elseif ($execKey === 'BAKAR') {
            $supCode = 'AP_BAKAR';
        } elseif (in_array($execKey, ['HILTON', 'SHARMINA'], true)) {
            $supCode = 'AP_SHARMINA';
        } elseif ($execKey === 'A.SAAD') {
            $supCode = 'AP_A_SAAD';
        } elseif (in_array($execKey, ['SUBMARINE', 'UNITED', 'UNITED SUBMARINE'], true)) {
            $supCode = 'AP_SUBMARINE';
        } elseif (in_array($execKey, ['DOLPHIN', 'DESOKI'], true)) {
            $supCode = 'AP_DOLPHIN';
        } elseif ($execKey === 'INFINITY') {
            $supCode = 'AP_INFINITY';
        } elseif ($execKey === 'FANAR') {
            $supCode = 'AP_HADY_FANAR';
        } elseif ($execKey === 'SPHINX') {
            $supCode = 'AP_SPHINX';
        } elseif ($execKey === 'ELNAHAS') {
            $supCode = 'AP_ELNAHAS';
        } elseif ($execKey === 'DINNER CRUISE') {
            $supCode = 'AP_DINNER';
        } elseif ($execKey === 'HORSE') {
            $supCode = 'AP_HORSE';
        } elseif ($execKey === 'ONE TOURS') {
            $supCode = 'AP_ONE_TOUR';
        } elseif ($execKey === 'LUXOR TOURS') {
            $supCode = 'AP_LUXOR_TOURS';
        } else {
            $supCode = 'AP_EXTERNAL_BOATS';
        }
    } elseif ($rawSup === 'AP_EXTERNAL_BOATS') {
        if (in_array($execKey, $inHouseExecs, true)) {
            $supCode = 'SEA_COLLEGE';
        } elseif (in_array($execKey, ['UNITED', 'UNITED SUBMARINE'], true) && preg_match('/SUB\s*MARIN|SEASCOPE/i', $tripUp)) {
            $supCode = 'AP_SUBMARINE';
        } else {
            $supCode = 'AP_EXTERNAL_BOATS';
        }
    } elseif ($rawSup === 'AP_DINNER_CRUISE' && isset($supDirMap['AP_DINNER']) && !isset($supDirMap['AP_DINNER_CRUISE'])) {
        $supCode = 'AP_DINNER';
    } else {
        $supCode = $rawSup;
    }

    $icons = [
        'SEA_COLLEGE'       => '⚓',
        'AP_BAKAR'          => '🏜️',
        'AP_SHARMINA'       => '🪂',
        'AP_A_SAAD'         => '🚌',
        'AP_SUBMARINE'      => '🔭',
        'AP_DOLPHIN'        => '🐬',
        'AP_DINNER'         => '🍽️',
        'AP_DINNER_CRUISE'  => '🍽️',
        'AP_INFINITY'       => '🏔️',
        'AP_EXTERNAL_BOATS' => '🛥️',
        'AP_HADY_FANAR'     => '🏖️',
        'AP_MILLINIOM'      => '🏖️',
        'AP_SPHINX'         => '🤝',
        'AP_ELNAHAS'        => '🤝',
        'AP_ONE_TOUR'       => '✈️',
        'AP_LUXOR_TOURS'    => '🏛️',
        'AP_HORSE'          => '🐎',
        'AP_THISTLE_GORM'   => '🤿',
    ];
    $ico = $icons[$supCode] ?? '🏢';
    $pal = sc_erp_group_color_palette($supCode);

    if (isset($supDirMap[$supCode])) {
        $sd = $supDirMap[$supCode];
        $tab = trim($sd['tab']);
        $en  = trim($sd['name_en']) !== '' ? trim($sd['name_en']) : $supCode;
        $ar  = trim($sd['name_ar']) !== '' ? trim($sd['name_ar']) : $en;
        if ($tab !== '' && $supCode !== 'SEA_COLLEGE' && stripos($en, $tab) === false) {
            $en = "{$tab} — {$en}";
        }
        return array_merge([
            'key'      => $supCode,
            'icon'     => $ico,
            'label_en' => $en,
            'label_ar' => $ar,
        ], $pal);
    }

    if ($supCode === 'SEA_COLLEGE') {
        return array_merge([
            'key'      => 'SEA_COLLEGE',
            'icon'     => '⚓',
            'label_en' => 'Sea College Fleet & Dive Center (Own / Partner Boats)',
            'label_ar' => 'أسطول ومراكز سي كوليدج (أوشينو / عمر 4 / نزار / يوانا)',
        ], $pal);
    }

    $human = ucwords(strtolower(str_replace('_', ' ', (string) preg_replace('/^AP_/i', '', $supCode))));
    return array_merge([
        'key'      => $supCode,
        'icon'     => $ico,
        'label_en' => $human,
        'label_ar' => $human,
    ], $pal);
}

/**
 * Load lightweight Supplier Directory lookup map (`supplier_code => {code, name_en, name_ar, tab}`).
 *
 * @return array<string, array{code:string, name_en:string, name_ar:string, tab:string}>
 */
function sc_erp_get_suppliers_grouping_lookup(?PDO $pdo = null): array
{
    if (!$pdo) {
        return [];
    }
    $map = [];
    try {
        $st = $pdo->query('SELECT supplier_code, name_en, name_ar, sheet_tab_name FROM suppliers_directory ORDER BY supplier_code ASC');
        foreach (($st ? $st->fetchAll() : []) as $r) {
            $cd = strtoupper(trim((string) ($r['supplier_code'] ?? '')));
            if ($cd === '') {
                continue;
            }
            $map[$cd] = [
                'code'    => $cd,
                'name_en' => (string) ($r['name_en'] ?? $cd),
                'name_ar' => (string) ($r['name_ar'] ?? ($r['name_en'] ?? $cd)),
                'tab'     => trim((string) ($r['sheet_tab_name'] ?? '')),
            ];
        }
    } catch (Throwable $e) {}
    return $map;
}

/**
 * Build grouped Reservations aggregations by:
 *   1. `categories_grouped` — Trip Category (Submarine vs Glassboat, Parasailing in Water Sports, Boat Sharing, Private Boat, Shore Dive — each color-coded)
 *   2. `suppliers_grouped`  — Supplier / Vendor (`SEA_COLLEGE`, `AP_BAKAR`, `AP_SHARMINA`, `AP_A_SAAD`, `AP_SUBMARINE`, `AP_SPHINX`, etc. — color-coded)
 *   3. `executors_grouped`  — Executor / Boat (`OMAR 4`, `OCEANO`, `NIZAR`, `FANAR`, `SPHINX`, `SHARMINA`, `BAKAR`, etc. — color-coded)
 *
 * @param list<array<string,mixed>> $formattedRows
 * @return array{categories_grouped:list<array<string,mixed>>, suppliers_grouped:list<array<string,mixed>>, executors_grouped:list<array<string,mixed>>}
 */
function sc_erp_build_reservations_category_and_supplier_groups(array $formattedRows, ?PDO $pdo = null): array
{
    $supDirMap = sc_erp_get_suppliers_grouping_lookup($pdo);
    $catsMap   = [];
    $supsMap   = [];
    $execsMap  = [];

    $accumulateRow = static function (array &$bucket, array $fr): void {
        $bucket['rows'][] = $fr;
        if (($fr['row_style'] ?? '') === 'CANCELLED') {
            $bucket['cancel_count']++;
            return;
        }
        $bucket['active_count']++;
        $bucket['adl']               += (int) ($fr['adults'] ?? 0);
        $bucket['ch']                += (int) ($fr['children'] ?? 0);
        $bucket['inf']               += (int) ($fr['infants'] ?? 0);
        $bucket['total_pax']         += (int) ($fr['total_pax'] ?? 0);
        $bucket['snk']               += (int) ($fr['snork_pax'] ?? 0);
        $i1 = (int) ($fr['intro1_pax'] ?? 0);
        $i2 = (int) ($fr['intro2_pax'] ?? 0);
        $bucket['intro1']            += $i1;
        $bucket['intro2']            += $i2;
        $bucket['total_intro_dives'] += $i1 + (2 * $i2);
        $bucket['diver']             += (int) ($fr['dives_pax'] ?? 0);
        $bucket['rest_egp']          = round($bucket['rest_egp'] + (float) ($fr['rest_egp_equiv'] ?? 0.0), 2);
    };

    $makeEmptyBucket = static function (string $key, int $order, string $icon, string $labelEn, string $labelAr, array $pal, array $extra = []): array {
        return array_merge([
            'group_key'         => $key,
            'order'             => $order,
            'icon'              => $icon,
            'label_en'          => $labelEn,
            'label_ar'          => $labelAr,
            'color_hex'         => $pal['color_hex'] ?? '#06b6d4',
            'color_light'       => $pal['color_light'] ?? '#67e8f9',
            'bg_rgba'           => $pal['bg_rgba'] ?? 'rgba(6, 182, 212, 0.22)',
            'border_rgba'       => $pal['border_rgba'] ?? 'rgba(6, 182, 212, 0.65)',
            'active_count'      => 0,
            'cancel_count'      => 0,
            'adl'               => 0,
            'ch'                => 0,
            'inf'               => 0,
            'total_pax'         => 0,
            'snk'               => 0,
            'intro1'            => 0,
            'intro2'            => 0,
            'total_intro_dives' => 0,
            'diver'             => 0,
            'rest_egp'          => 0.0,
            'rows'              => [],
        ], $extra);
    };

    foreach ($formattedRows as $fr) {
        // 1. Trip Category
        $cat = sc_erp_classify_trip_category($fr);
        $ck  = $cat['key'];
        if (!isset($catsMap[$ck])) {
            $catsMap[$ck] = $makeEmptyBucket($ck, (int) $cat['order'], $cat['icon'], $cat['label_en'], $cat['label_ar'], $cat);
        }

        // 2. Supplier
        $supMeta = sc_erp_resolve_row_supplier_meta($fr, $supDirMap);
        $sk      = $supMeta['key'];
        if (!isset($supsMap[$sk])) {
            $supsMap[$sk] = $makeEmptyBucket($sk, $sk === 'SEA_COLLEGE' ? 0 : 10, $supMeta['icon'], $supMeta['label_en'], $supMeta['label_ar'], $supMeta, [
                'supplier_code' => $sk,
            ]);
        }

        // 3. Executor (`EXCUTER`)
        $exKey = sc_erp_canonicalize_executor_key((string) ($fr['executor_display'] ?? $fr['executor'] ?? ''));
        if (!isset($execsMap[$exKey])) {
            $exPal = sc_erp_group_color_palette($exKey);
            $execsMap[$exKey] = $makeEmptyBucket(
                $exKey,
                $exKey === 'UNASSIGNED' ? 999 : 10,
                '🛥️',
                $exKey === 'UNASSIGNED' ? 'Unassigned / Pending Executor Dispatch' : $exKey,
                $exKey === 'UNASSIGNED' ? 'بانتظار توزيع المركب / المنفذ (EXCUTER)' : $exKey,
                $exPal,
                ['executor_code' => $exKey]
            );
        }

        $frEnriched = array_merge($fr, [
            'category_key'            => $ck,
            'category_icon'           => $cat['icon'],
            'category_color'          => $cat['color_hex'],
            'category_label_en'       => $cat['label_en'],
            'category_label_ar'       => $cat['label_ar'],
            'supplier_group_key'      => $sk,
            'supplier_group_label_en' => $supMeta['label_en'],
            'supplier_group_label_ar' => $supMeta['label_ar'],
            'executor_group_key'      => $exKey,
            'executor_group_label'    => $exKey,
        ]);

        $accumulateRow($catsMap[$ck], $frEnriched);
        $accumulateRow($supsMap[$sk], $frEnriched);
        $accumulateRow($execsMap[$exKey], $frEnriched);
    }

    $sortBucketRows = static function (array &$groups): void {
        foreach ($groups as &$g) {
            if (empty($g['rows']) || count($g['rows']) < 2) {
                continue;
            }
            $hasCustomOrder = false;
            foreach ($g['rows'] as $idx => &$rw) {
                $rw['_orig_idx'] = $idx;
                if ((int) ($rw['sheet_sort_order'] ?? 0) > 0) {
                    $hasCustomOrder = true;
                }
            }
            unset($rw);
            if ($hasCustomOrder) {
                usort($g['rows'], static function (array $a, array $b): int {
                    $sa = (int) ($a['sheet_sort_order'] ?? 0);
                    $sb = (int) ($b['sheet_sort_order'] ?? 0);
                    $ea = $sa > 0 ? $sa : (100000000 + (int) ($a['_orig_idx'] ?? 0));
                    $eb = $sb > 0 ? $sb : (100000000 + (int) ($b['_orig_idx'] ?? 0));
                    return ($ea <=> $eb) ?: (((int) ($a['_orig_idx'] ?? 0)) <=> ((int) ($b['_orig_idx'] ?? 0)));
                });
            }
            foreach ($g['rows'] as &$rwClean) {
                unset($rwClean['_orig_idx']);
            }
            unset($rwClean);
        }
        unset($g);
    };

    $catsOut = array_values($catsMap);
    $sortBucketRows($catsOut);
    usort($catsOut, static fn(array $a, array $b): int => ($a['order'] <=> $b['order']) ?: ($b['total_pax'] <=> $a['total_pax']));

    $supsOut = array_values($supsMap);
    $sortBucketRows($supsOut);
    usort($supsOut, static fn(array $a, array $b): int => ($a['order'] <=> $b['order']) ?: ($b['total_pax'] <=> $a['total_pax']) ?: strcmp((string) $a['label_en'], (string) $b['label_en']));

    $execsOut = array_values($execsMap);
    $sortBucketRows($execsOut);
    usort($execsOut, static fn(array $a, array $b): int => ($a['order'] <=> $b['order']) ?: ($b['total_pax'] <=> $a['total_pax']) ?: strcmp((string) $a['label_en'], (string) $b['label_en']));

    return [
        'categories_grouped' => $catsOut,
        'suppliers_grouped'  => $supsOut,
        'executors_grouped'  => $execsOut,
    ];
}

/**
 * Top Most-Selling Activities list for high-speed offline voucher entry, ordered by actual booking volume.
 *
 * @return list<array<string,mixed>>
 */
function sc_erp_get_top_selling_trips_ranked(PDO $pdo): array
{
    $curated = [
        ['code' => 'exc-white-island-yacht', 'category' => 'WHITE_ISLAND_RAS_MO', 'icon' => '🏝️', 'label_en' => 'White Island', 'label_ar' => 'White Island', 'default_act' => ['snk' => 2, 'intro1' => 0, 'intro2' => 0, 'diver' => 0], 'rank' => 1],
        ['code' => 'exc-tiran-island-yacht', 'category' => 'TIRAN_BOAT', 'icon' => '⛵', 'label_en' => 'Tiran Island', 'label_ar' => 'Tiran Island', 'default_act' => ['snk' => 2, 'intro1' => 0, 'intro2' => 0, 'diver' => 0], 'rank' => 2],
        ['code' => 'dsd-quick-boat', 'category' => 'DIVING_COURSES', 'icon' => '🤿', 'label_en' => 'Intro Diving (Discover Scuba)', 'label_ar' => 'Intro Diving (Discover Scuba)', 'default_act' => ['snk' => 0, 'intro1' => 2, 'intro2' => 0, 'diver' => 0], 'rank' => 3],
        ['code' => 'exc-safari-quad-single', 'category' => 'SAFARI_DESERT', 'icon' => '🏍️', 'label_en' => 'Safari', 'label_ar' => 'Safari', 'default_act' => ['snk' => 0, 'intro1' => 0, 'intro2' => 0, 'diver' => 0], 'rank' => 4],
        ['code' => 'speed-1h', 'category' => 'WATER_SPORTS', 'icon' => '🚤', 'label_en' => 'Speedboat & Zodiac', 'label_ar' => 'Speedboat & Zodiac', 'default_act' => ['snk' => 2, 'intro1' => 0, 'intro2' => 0, 'diver' => 0], 'rank' => 5],
        ['code' => 'ops-parasailing-double', 'category' => 'WATER_SPORTS', 'icon' => '🪂', 'label_en' => 'Parasailing & Watersports', 'label_ar' => 'Parasailing & Watersports', 'default_act' => ['snk' => 0, 'intro1' => 0, 'intro2' => 0, 'diver' => 0], 'rank' => 6],
        ['code' => 'dive-2', 'category' => 'DIVING_COURSES', 'icon' => '🏅', 'label_en' => 'Certified Diving Packages', 'label_ar' => 'Certified Diving Packages', 'default_act' => ['snk' => 0, 'intro1' => 0, 'intro2' => 0, 'diver' => 2], 'rank' => 7],
        ['code' => 'snork-beach-day', 'category' => 'SHORE_DIVE', 'icon' => '🏖️', 'label_en' => 'Shore Dive & Beach Reef', 'label_ar' => 'Shore Dive & Beach Reef', 'default_act' => ['snk' => 0, 'intro1' => 0, 'intro2' => 0, 'diver' => 0], 'rank' => 8],
        ['code' => 'exc-ras-mohammed-bus', 'category' => 'CAIRO_DAHAB_LAND', 'icon' => '🚌', 'label_en' => 'Ras Mohammed by Bus', 'label_ar' => 'Ras Mohammed by Bus', 'default_act' => ['snk' => 0, 'intro1' => 0, 'intro2' => 0, 'diver' => 0], 'rank' => 9],
        ['code' => 'exc-dahab-canyon-bluehole', 'category' => 'CAIRO_DAHAB_LAND', 'icon' => '🏔️', 'label_en' => 'Canyon & Dahab', 'label_ar' => 'Canyon & Dahab', 'default_act' => ['snk' => 0, 'intro1' => 0, 'intro2' => 0, 'diver' => 0], 'rank' => 10],
        ['code' => 'exc-royal-submarine', 'category' => 'SUBMARINE', 'icon' => '🔭', 'label_en' => 'Submarine', 'label_ar' => 'Submarine', 'default_act' => ['snk' => 0, 'intro1' => 0, 'intro2' => 0, 'diver' => 0], 'rank' => 11],
        ['code' => 'exc-glass-bottom-boat', 'category' => 'GLASS_BOAT', 'icon' => '🚤', 'label_en' => 'Glass Boat', 'label_ar' => 'Glass Boat', 'default_act' => ['snk' => 0, 'intro1' => 0, 'intro2' => 0, 'diver' => 0], 'rank' => 12],
        ['code' => 'exc-cairo-by-bus', 'category' => 'CAIRO_DAHAB_LAND', 'icon' => '🏛️', 'label_en' => 'Cairo', 'label_ar' => 'Cairo', 'default_act' => ['snk' => 0, 'intro1' => 0, 'intro2' => 0, 'diver' => 0], 'rank' => 13],
        ['code' => 'exc-luxor-by-plane', 'category' => 'CAIRO_DAHAB_LAND', 'icon' => '✈️', 'label_en' => 'Luxor', 'label_ar' => 'Luxor', 'default_act' => ['snk' => 0, 'intro1' => 0, 'intro2' => 0, 'diver' => 0], 'rank' => 14],
        ['code' => 'exc-dolphin-show', 'category' => 'DOLPHIN', 'icon' => '🐬', 'label_en' => 'Dolphin', 'label_ar' => 'Dolphin', 'default_act' => ['snk' => 0, 'intro1' => 0, 'intro2' => 0, 'diver' => 0], 'rank' => 15],
    ];

    $availCodes = [];
    foreach ($pdo->query('SELECT trip_code, adult_sell_eur, child_sell_eur, unified_name_en, unified_name_ar FROM master_trips_catalog')->fetchAll() as $mt) {
        $availCodes[strtolower((string) $mt['trip_code'])] = $mt;
    }
    foreach ($pdo->query('SELECT code, price_eur, name_en, name_ar FROM products_catalog WHERE price_eur IS NOT NULL')->fetchAll() as $pc) {
        $k = strtolower((string) $pc['code']);
        if (!isset($availCodes[$k])) {
            $availCodes[$k] = [
                'trip_code'       => (string) $pc['code'],
                'adult_sell_eur'  => (float) $pc['price_eur'],
                'child_sell_eur'  => round((float) $pc['price_eur'] * 0.5, 2),
                'unified_name_en' => (string) $pc['name_en'],
                'unified_name_ar' => (string) $pc['name_en'],
            ];
        }
    }

    // Resolve each curated item to an existing catalog trip code or smart fallback
    $fallbackMap = [
        'exc-white-island-yacht'   => ['white-island-ras-mo-boat', 'white-island', 'white-island-snorkeling', 'snork-ras-adult', 'ras-mohammed-boat'],
        'exc-tiran-island-yacht'   => ['tiran-island-boat', 'tiran', 'tiran-island', 'snork-tiran-boat'],
        'dsd-quick-boat'           => ['dsd-2-boat', 'dsd'],
        'exc-safari-quad-single'   => ['safari-quad-single', 'safari-quad', 'quad-single', 'saf-quad-single'],
        'ops-parasailing-double'   => ['watersports-round-para', 'parasailing', 'parasailing-single'],
        'exc-ras-mohammed-bus'     => ['ras-mo-bus', 'ras-mohammed-bus', 'ras-mohammed-land'],
        'exc-dahab-canyon-bluehole'=> ['dahab-canyon', 'dahab-safari-canyon', 'dahab', 'grand-canyon'],
        'exc-royal-submarine'      => ['seascope-submarine', 'submarine', 'royal-seascope'],
        'exc-cairo-by-bus'         => ['cairo-bus', 'cairo-by-bus', 'cairo-overday'],
    ];

    foreach ($curated as &$c) {
        $tc = strtolower($c['code']);
        if (!isset($availCodes[$tc]) && isset($fallbackMap[$tc])) {
            foreach ($fallbackMap[$tc] as $cand) {
                if (isset($availCodes[$cand])) {
                    $c['code'] = $availCodes[$cand]['trip_code'];
                    break;
                }
            }
        }
    }
    unset($c);

    return $curated;
}

/**
 * Active verified internal sellers list (`role_code = 'SALES_REP'`) for Reservation Agents.
 * Strictly excludes `ONLINE_SELLER` (`website.online`), B2B agencies, and inactive accounts.
 *
 * @return list<array<string,string>>
 */
function sc_erp_get_sellers_directory(PDO $pdo): array
{
    $rows = $pdo->query(
        "SELECT username, rep_scope, display_name_en, display_name_ar, branch_scope, role_code
         FROM users
         WHERE is_active = 1 AND role_code = 'SALES_REP'
         ORDER BY rep_scope ASC, username ASC"
    )->fetchAll();
    $out = [];
    foreach ($rows as $r) {
        $out[] = [
            'username'        => (string) $r['username'],
            'rep_scope'       => (string) ($r['rep_scope'] ?: strtoupper((string) $r['username'])),
            'display_name_en' => (string) $r['display_name_en'],
            'display_name_ar' => (string) $r['display_name_ar'],
            'branch_scope'    => (string) $r['branch_scope'],
            'role_code'       => (string) $r['role_code'],
        ];
    }
    return $out;
}

/**
 * Scrub cost/profit/financial fields from formatted voucher rows when the caller lacks `finance.view_costs`.
 */
function sc_erp_scrub_financials_for_role(array $row, bool $canSeeCost, bool $deskOnly): array
{
    if ($canSeeCost) {
        return $row;
    }
    // Never reveal internal supplier cost, COGS, or profit margin unless Owner / GM / Chief Accountant / Accounting Manager
    unset(
        $row['supplier_cost_egp'],
        $row['estimated_cogs_egp'],
        $row['estimated_profit_egp'],
        $row['executor_cost_egp'],
        $row['rest_collected_cut_egp'],
        $row['net_line_payable_egp']
    );
    if ($deskOnly) {
        unset(
            $row['estimated_revenue_egp'],
            $row['booked_total_egp'],
            $row['list_total_egp'],
            $row['actual_paid_total_egp'],
            $row['actual_total_egp'],
            $row['gross_amount_egp'],
            $row['seller_commission_egp'],
            $row['commission_egp'],
            $row['desk_paid_egp'],
            $row['deposit_egp_equiv'],
            $row['paid_egp_equiv'],
            $row['collected_rest_egp'],
            $row['discount_egp'],
            $row['discount_value'],
            $row['adult_unit_eur'],
            $row['child_unit_eur'],
            $row['infant_unit_eur'],
            $row['deposit_claimed_egp'],
            $row['deposit_amount'],
            $row['deposit_currency'],
            $row['deposit_sheet_display'],
            $row['deposit_payment_method'],
            $row['deposit_evidence_ref'],
            $row['b2b_direct_collected_egp']
        );
    }
    if (!$canSeeCost) {
        if (strtoupper(trim((string) ($row['rest_collector_method'] ?? ''))) === 'B2B_AGENCY_INVOICE') {
            $row['rest_collector_method'] = '';
        }
        if (strtoupper(trim((string) ($row['deposit_payment_method'] ?? ''))) === 'B2B_AGENCY_INVOICE') {
            $row['deposit_payment_method'] = '';
        }
    }
    if (!empty($row['trip_attributes_json']) && is_string($row['trip_attributes_json'])) {
        $decTA = json_decode($row['trip_attributes_json'], true);
        if (is_array($decTA)) {
            foreach ($decTA as &$taIt) {
                if (!is_array($taIt)) {
                    continue;
                }
                unset($taIt['unit_cost_egp'], $taIt['line_cost_egp'], $taIt['supplier_code']);
                if ($deskOnly) {
                    unset($taIt['unit_sell_eur'], $taIt['line_sell_eur'], $taIt['line_sell_egp']);
                }
            }
            unset($taIt);
            $row['trip_attributes_json'] = json_encode($decTA, JSON_UNESCAPED_UNICODE) ?: '';
        }
    }
    foreach (['safari_breakdown_json', 'excursion_items_json', 'safari_spec_json'] as $sbKey) {
        if (!empty($row[$sbKey]) && is_string($row[$sbKey])) {
            $decSB = json_decode($row[$sbKey], true);
            if (is_array($decSB)) {
                unset($decSB['total_cost_egp'], $decSB['unit_cost_egp'], $decSB['adult_cost_egp'], $decSB['child_cost_egp']);
                if ($deskOnly) {
                    unset($decSB['suggested_sell_eur'], $decSB['suggested_sell_egp'], $decSB['unit_sell_eur'], $decSB['price_eur']);
                }
                foreach (['lines', 'custom_items', 'items'] as $arrSubKey) {
                    if (!empty($decSB[$arrSubKey]) && is_array($decSB[$arrSubKey])) {
                        foreach ($decSB[$arrSubKey] as &$sbLn) {
                            if (!is_array($sbLn)) {
                                continue;
                            }
                            unset($sbLn['unit_cost_egp'], $sbLn['line_cost_egp'], $sbLn['adult_cost_egp'], $sbLn['child_cost_egp']);
                            if ($deskOnly) {
                                unset($sbLn['unit_sell_eur'], $sbLn['line_sell_eur'], $sbLn['price_eur']);
                            }
                        }
                        unset($sbLn);
                    }
                }
                $row[$sbKey] = json_encode($decSB, JSON_UNESCAPED_UNICODE) ?: '';
            }
        }
    }
    return $row;
}

/**
 * Scrub B2B invoice, receivable, collection, and balance fields from `b2b_clients_directory` for non-accounting/desk roles.
 *
 * @param list<array<string,mixed>> $list
 * @param array<string,mixed>       $user
 * @param list<string>              $perms
 * @return list<array<string,mixed>>
 */
function sc_erp_scrub_b2b_clients_for_role(array $list, array $user, array $perms): array
{
    $canSeeCost = sc_erp_can_view_trip_costs($user, $perms);
    if ($canSeeCost) {
        return $list;
    }
    return array_map(static function (array $b): array {
        if (function_exists('sc_erp_clean_b2b_client_display_name')) {
            if (isset($b['name_en'])) {
                $b['name_en'] = sc_erp_clean_b2b_client_display_name((string) $b['name_en'], (string) ($b['client_code'] ?? ''));
            }
            if (isset($b['name_ar'])) {
                $b['name_ar'] = sc_erp_clean_b2b_client_display_name((string) $b['name_ar'], (string) ($b['name_en'] ?? ''));
            }
        }
        unset(
            $b['aliases_csv'],
            $b['total_executed_billed_egp'],
            $b['direct_guest_cash_egp'],
            $b['live_collections_egp'],
            $b['live_collections_count'],
            $b['payment_terms'],
            $b['settlement_currency'],
            $b['default_discount_pct'],
            $b['direction'],
            $b['direction_label_en'],
            $b['direction_label_ar'],
            $b['notes'],
            $b['_cp_debit_egp'],
            $b['_cp_credit_egp'],
            $b['_cp_balance_egp']
        );
        return $b;
    }, $list);
}

/**
 * @param list<array<string,mixed>> $rows
 * @return list<array<string,mixed>>
 */
function sc_erp_scrub_sheet_rows_array(array $rows, array $user, array $perms): array
{
    $canSeeCost = sc_erp_can_view_trip_costs($user, $perms);
    $deskOnly   = sc_erp_is_reservation_or_operation_desk_only($user, $perms);
    if ($canSeeCost) {
        return $rows;
    }
    $out = [];
    foreach ($rows as $r) {
        if (!is_array($r)) {
            continue;
        }
        $out[] = sc_erp_scrub_financials_for_role($r, false, $deskOnly);
    }
    return $out;
}

/**
 * Scrub nested `rows` and any financial totals from grouped buckets (`days_grouped`, `sections_grouped`, etc.).
 *
 * @param list<array<string,mixed>> $buckets
 * @return list<array<string,mixed>>
 */
function sc_erp_scrub_sheet_buckets_array(array $buckets, array $user, array $perms): array
{
    $canSeeCost = sc_erp_can_view_trip_costs($user, $perms);
    $deskOnly   = sc_erp_is_reservation_or_operation_desk_only($user, $perms);
    if ($canSeeCost) {
        return $buckets;
    }
    $costKeys = [
        'supplier_cost_egp', 'total_cost_egp', 'estimated_cogs_egp', 'estimated_profit_egp',
        'total_profit_egp', 'executor_cost_egp', 'net_payable_egp', 'net_line_payable_egp',
        'rest_collected_cut_egp', 'unit_cost_egp', 'adult_cost_egp', 'child_cost_egp',
    ];
    $deskMoneyKeys = [
        'estimated_revenue_egp', 'booked_total_egp', 'total_booked_egp', 'list_total_egp',
        'actual_paid_total_egp', 'actual_total_egp', 'gross_amount_egp', 'total_sales_egp',
        'seller_commission_egp', 'commission_egp', 'deposit_egp_equiv', 'total_deposit_egp',
        'paid_egp_equiv', 'total_paid_egp', 'desk_paid_egp', 'deposit_claimed_egp',
        'b2b_direct_collected_egp', 'discount_egp',
    ];
    $out = [];
    foreach ($buckets as $b) {
        if (!is_array($b)) {
            continue;
        }
        foreach ($costKeys as $ck) {
            unset($b[$ck]);
        }
        if ($deskOnly) {
            foreach ($deskMoneyKeys as $dk) {
                unset($b[$dk]);
            }
        }
        if (isset($b['rows']) && is_array($b['rows'])) {
            $b['rows'] = sc_erp_scrub_sheet_rows_array($b['rows'], $user, $perms);
        }
        $out[] = $b;
    }
    return $out;
}

function sc_erp_scrub_sheet_totals_array(array $totals, array $user, array $perms): array
{
    $canSeeCost = sc_erp_can_view_trip_costs($user, $perms);
    $deskOnly   = sc_erp_is_reservation_or_operation_desk_only($user, $perms);
    if ($canSeeCost) {
        return $totals;
    }
    $totals = sc_erp_scrub_financials_for_role($totals, false, $deskOnly);
    foreach (['cost_egp', 'cogs_egp', 'profit_egp', 'supplier_cost_egp', 'total_cost_egp', 'total_profit_egp'] as $ck) {
        unset($totals[$ck]);
    }
    if ($deskOnly) {
        foreach (['rev_egp', 'booked_egp', 'paid_egp', 'unverified_egp', 'unverified_deposit_egp', 'verified_paid_egp', 'deposit_egp', 'total_revenue_egp', 'total_paid_egp', 'commission_egp'] as $dk) {
            unset($totals[$dk]);
        }
    }
    return $totals;
}

/**
 * Scrub full `reservations_sheet_hub` response payload (rows, buckets, sheet_totals, timeline_summary, alerts).
 */
function sc_erp_scrub_sheet_hub_response(array $payload, array $user, array $perms): array
{
    $canSeeCost = sc_erp_can_view_trip_costs($user, $perms);
    $deskOnly   = sc_erp_is_reservation_or_operation_desk_only($user, $perms);
    $payload['can_view_trip_costs'] = $canSeeCost;
    if ($canSeeCost) {
        return $payload;
    }
    foreach (['rows', 'unverified_deposits_list', 'transfers_manifest', 'excursions_manifest'] as $rk) {
        if (isset($payload[$rk]) && is_array($payload[$rk])) {
            $payload[$rk] = sc_erp_scrub_sheet_rows_array($payload[$rk], $user, $perms);
        }
    }
    foreach ([
        'categories_grouped', 'suppliers_grouped', 'executors_grouped', 'sections_grouped',
        'days_grouped', 'executors_manifest', 'excursions_vendors',
    ] as $bk) {
        if (isset($payload[$bk]) && is_array($payload[$bk])) {
            $payload[$bk] = sc_erp_scrub_sheet_buckets_array($payload[$bk], $user, $perms);
        }
    }
    if (isset($payload['sheet_totals']) && is_array($payload['sheet_totals'])) {
        $payload['sheet_totals'] = sc_erp_scrub_sheet_totals_array($payload['sheet_totals'], $user, $perms);
    }
    if (isset($payload['timeline_summary']) && is_array($payload['timeline_summary'])) {
        foreach ($payload['timeline_summary'] as $tlk => $tlVal) {
            if (is_array($tlVal)) {
                $payload['timeline_summary'][$tlk] = sc_erp_scrub_sheet_totals_array($tlVal, $user, $perms);
            }
        }
    }
    if ($deskOnly) {
        unset($payload['unverified_deposits_queue'], $payload['deposit_alerts'], $payload['global_unverified_alert']);
        $payload['can_verify_deposit'] = false;
        $payload['safes_list']         = [];
    }
    return $payload;
}

