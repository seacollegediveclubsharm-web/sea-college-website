<?php
declare(strict_types=1);

/**
 * Sea College Dive Club ERP v3.23.0 —
 *  1) Granular Individual & Bulk Delete for Trips and Reservations with Role-Level & Per-User (`ALLOW` / `DENY` / `INHERIT_ROLE`) RBAC Control
 *  2) Interactive Excel Operation Sheet Default Workspace, Drag-and-Drop Boat Relocation,
 *     Auto-Named Transfer Cars (`HS Sea College` + `HS1`, `HS2`, `HS3`, ...), and
 *     Consolidated End-of-Day Situations Summary Tables (Boats PAX/Activities/Extra Dives + Guides/Divers Table + Transfer Cars Table).
 */

function sc_erp_ensure_v323_schema(PDO $pdo): void
{
    static $initialized = [];
    $dbKey = spl_object_id($pdo);
    if (isset($initialized[$dbKey])) {
        return;
    }
    $initialized[$dbKey] = true;

    // 1) Per-user 3-state permission overrides (`ALLOW` | `DENY`) on top of `role_permissions`
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS user_permission_overrides (
            username TEXT NOT NULL,
            perm_code TEXT NOT NULL,
            override_mode TEXT NOT NULL DEFAULT 'ALLOW',
            updated_by TEXT NOT NULL DEFAULT 'SYSTEM',
            updated_at TEXT NOT NULL DEFAULT '',
            PRIMARY KEY (username, perm_code)
        );
        CREATE INDEX IF NOT EXISTS idx_upo_user ON user_permission_overrides(username);"
    );

    // 2) Add `is_deleted` tombstone flag to `master_trips_catalog` & `trip_supplier_cost_items`
    //    so built-in PHP-backed trips remain permanently deleted across syncs without touching `data/catalog.php`.
    foreach (['master_trips_catalog', 'trip_supplier_cost_items'] as $tbl) {
        try {
            $cols = [];
            foreach ($pdo->query("PRAGMA table_info({$tbl})")->fetchAll() as $ci) {
                $cols[strtolower((string) $ci['name'])] = true;
            }
            if ($cols && !isset($cols['is_deleted'])) {
                $pdo->exec("ALTER TABLE {$tbl} ADD COLUMN is_deleted INTEGER NOT NULL DEFAULT 0");
            }
        } catch (Throwable $e) {
        }
    }

    // 3) Seed `res.delete_reservations` & `trips.delete_catalog` into `permissions (perm_code, module, name_en, name_ar)`
    try {
        $pIns = $pdo->prepare('INSERT OR IGNORE INTO permissions (perm_code, module, name_en, name_ar) VALUES (?,?,?,?)');
        $pIns->execute([
            'res.delete_reservations',
            'RESERVATIONS',
            'Delete Reservations & Vouchers (Single & Bulk)',
            'حذف الحجوزات والفوتشرات (فردي وجماعي)',
        ]);
        $pIns->execute([
            'trips.delete_catalog',
            'CATALOG',
            'Delete Trips & Catalog Activities (Single & Bulk)',
            'حذف الرحلات وبنود الكتالوج والتكاليف (فردي وجماعي)',
        ]);
    } catch (Throwable $e) {
    }

    // Grant by default ONLY to `OWNER_ADMIN` once so future role edits by Owners are preserved
    try {
        $flagSt = $pdo->prepare("SELECT setting_val FROM system_settings WHERE setting_key = 'v323_delete_perms_seeded_v2' LIMIT 1");
        $flagSt->execute();
        if ((string) $flagSt->fetchColumn() !== '1') {
            $rpIns = $pdo->prepare('INSERT OR IGNORE INTO role_permissions (role_code, perm_code) VALUES (?,?)');
            $rpIns->execute(['OWNER_ADMIN', 'res.delete_reservations']);
            $rpIns->execute(['OWNER_ADMIN', 'trips.delete_catalog']);
            $pdo->prepare("INSERT OR REPLACE INTO system_settings (setting_key, setting_val, updated_by, updated_at) VALUES ('v323_delete_perms_seeded_v2', '1', 'SYSTEM', ?)")
                ->execute([gmdate('Y-m-d\TH:i:s\Z')]);
        }
    } catch (Throwable $e) {
        // Fallback if `system_settings` table has not been created yet on cold boot
        try {
            $rpIns = $pdo->prepare('INSERT OR IGNORE INTO role_permissions (role_code, perm_code) VALUES (?,?)');
            $rpIns->execute(['OWNER_ADMIN', 'res.delete_reservations']);
            $rpIns->execute(['OWNER_ADMIN', 'trips.delete_catalog']);
        } catch (Throwable $e2) {
        }
    }

    // 4) Ensure `HS Sea College` (`H.S`) + auto-named `HS1`..`HS6` HiAce cars exist in `ops_transfer_vehicles`
    try {
        $nowIso = gmdate('Y-m-d\TH:i:s\Z');
        $hsVehicles = [
            ['SC_MAIN_HS', 'HS Sea College (Main Center HiAce)', 'باص HS سي كوليدج الأساسي (S.C H.S)', 'HIACE', 'AP_S_C_H_S',    'Sea College HiAce (S.C H.S)', 'باص هاي اس السنتر (S.C H.S)', 14, 'Capt. Sea College HS', 'H.S'],
            ['HS1_HIACE',  'HS1 — Transfer HiAce #1',            'سيارة هاي اس HS1 (ترانسفير ١)',       'HIACE', 'AP_HANY_KHADR', 'Hany Khadr Transfers',        'هاني خضر للترانسفير',         14, 'Driver HS1',           'HS1'],
            ['HS2_HIACE',  'HS2 — Transfer HiAce #2',            'سيارة هاي اس HS2 (ترانسفير ٢)',       'HIACE', 'AP_HANY_KHADR', 'Hany Khadr Transfers',        'هاني خضر للترانسفير',         14, 'Driver HS2',           'HS2'],
            ['HS3_HIACE',  'HS3 — Transfer HiAce #3',            'سيارة هاي اس HS3 (ترانسفير ٣)',       'HIACE', 'AP_HANY_KHADR', 'Hany Khadr Transfers',        'هاني خضر للترانسفير',         14, 'Driver HS3',           'HS3'],
            ['HS4_HIACE',  'HS4 — Transfer HiAce #4',            'سيارة هاي اس HS4 (ترانسفير ٤)',       'HIACE', 'AP_EL_ARAYSHI', 'El-Arayshi Transfers',        'العريشي للترانسفير',          14, 'Driver HS4',           'HS4'],
            ['HS5_HIACE',  'HS5 — Transfer HiAce #5',            'سيارة هاي اس HS5 (ترانسفير ٥)',       'HIACE', 'AP_EL_ARAYSHI', 'El-Arayshi Transfers',        'العريشي للترانسفير',          14, 'Driver HS5',           'HS5'],
            ['HS6_HIACE',  'HS6 — Transfer HiAce #6',            'سيارة هاي اس HS6 (ترانسفير ٦)',       'HIACE', 'AP_HANY_KHADR', 'Hany Khadr Transfers',        'هاني خضر للترانسفير',         14, 'Driver HS6',           'HS6'],
        ];
        $insHs = $pdo->prepare(
            'INSERT OR IGNORE INTO ops_transfer_vehicles
             (vehicle_code, name_en, name_ar, vehicle_type, supplier_code, supplier_label_en, supplier_label_ar,
              capacity_pax, driver_name, driver_phone, plate_no, default_car_slot, is_active, updated_by, updated_at)
             VALUES (?,?,?,?,?,?,?,?,?,"","",?,1,"SYSTEM",?)'
        );
        foreach ($hsVehicles as $hv) {
            $insHs->execute([$hv[0], $hv[1], $hv[2], $hv[3], $hv[4], $hv[5], $hv[6], $hv[7], $hv[8], $hv[9], $nowIso]);
        }
    } catch (Throwable $e) {
    }
}

/**
 * Resolve effective permissions for `$username` after applying 3-state `user_permission_overrides` (`ALLOW` / `DENY`).
 *
 * @param list<string> $basePerms Permissions from `role_permissions` + `user_extra_permissions`
 * @return array{perms:list<string>, overrides:array<string,string>}
 */
function sc_erp_resolve_effective_user_permissions(PDO $pdo, string $username, string $roleCode, array $basePerms): array
{
    sc_erp_ensure_v323_schema($pdo);
    $uLower = strtolower(trim($username));
    $rcUp   = strtoupper(trim($roleCode));
    $set    = [];
    foreach ($basePerms as $bp) {
        $p = trim((string) $bp);
        if ($p !== '') {
            $set[$p] = true;
        }
    }

    $overrides = [];
    try {
        $st = $pdo->prepare('SELECT perm_code, override_mode FROM user_permission_overrides WHERE LOWER(username) = ?');
        $st->execute([$uLower]);
        foreach ($st->fetchAll() as $r) {
            $pc = trim((string) ($r['perm_code'] ?? ''));
            $md = strtoupper(trim((string) ($r['override_mode'] ?? 'INHERIT_ROLE')));
            if ($pc === '' || !in_array($md, ['ALLOW', 'DENY'], true)) {
                continue;
            }
            if ($pc === 'finance.view_costs' && !in_array($rcUp, ['OWNER_ADMIN', 'GENERAL_MANAGER', 'CHIEF_ACCOUNTANT', 'ACCOUNTING_MANAGER'], true)) {
                continue;
            }
            $overrides[$pc] = $md;
            if ($md === 'ALLOW') {
                $set[$pc] = true;
            } elseif ($md === 'DENY') {
                if ($rcUp === 'OWNER_ADMIN' && $pc === 'bi.view_executive') {
                    continue;
                }
                unset($set[$pc]);
            }
        }
    } catch (Throwable $e) {
    }

    $permsOut = array_keys($set);
    sort($permsOut);
    return [
        'perms'     => $permsOut,
        'overrides' => $overrides,
    ];
}

/**
 * Save per-user permission overrides (`INHERIT_ROLE` | `ALLOW` | `DENY`) for `res.delete_reservations` & `trips.delete_catalog` (or any valid perm).
 *
 * @param array<string,mixed> $rawOverrides
 * @return array<string,string>
 */
function sc_erp_save_user_permission_overrides(PDO $pdo, string $username, array $rawOverrides, string $actorUsername): array
{
    sc_erp_ensure_v323_schema($pdo);
    $uLower = strtolower(trim($username));
    if ($uLower === '') {
        return [];
    }
    $validPerms = array_flip(array_column($pdo->query('SELECT perm_code FROM permissions')->fetchAll(), 'perm_code'));
    $now = gmdate('Y-m-d\TH:i:s\Z');
    $by  = $actorUsername !== '' ? $actorUsername : 'admin';

    $delOvr = $pdo->prepare('DELETE FROM user_permission_overrides WHERE LOWER(username) = ? AND perm_code = ?');
    $delExt = $pdo->prepare('DELETE FROM user_extra_permissions WHERE LOWER(username) = ? AND perm_code = ?');
    $insOvr = $pdo->prepare('INSERT OR REPLACE INTO user_permission_overrides (username, perm_code, override_mode, updated_by, updated_at) VALUES (?,?,?,?,?)');

    foreach ($rawOverrides as $permCode => $modeRaw) {
        $pc = trim((string) $permCode);
        if ($pc === '' || !isset($validPerms[$pc]) || $pc === 'finance.view_costs') {
            continue;
        }
        $md = strtoupper(trim((string) $modeRaw));
        if ($md === 'ALLOW' || $md === '1' || $md === 'TRUE' || $md === 'ENABLED') {
            $insOvr->execute([$uLower, $pc, 'ALLOW', $by, $now]);
        } elseif ($md === 'DENY' || $md === '0' || $md === 'FALSE' || $md === 'DISABLED') {
            $delExt->execute([$uLower, $pc]);
            $insOvr->execute([$uLower, $pc, 'DENY', $by, $now]);
        } else {
            // `INHERIT_ROLE` / `DEFAULT`
            $delOvr->execute([$uLower, $pc]);
            $delExt->execute([$uLower, $pc]);
        }
    }

    $out = [];
    $st = $pdo->prepare('SELECT perm_code, override_mode FROM user_permission_overrides WHERE LOWER(username) = ? ORDER BY perm_code');
    $st->execute([$uLower]);
    foreach ($st->fetchAll() as $r) {
        $out[(string) $r['perm_code']] = (string) $r['override_mode'];
    }
    return $out;
}

/**
 * Build complete Role + Per-User Delete Permissions Matrix for `/app` & `/erp-admin`.
 *
 * @return array<string,mixed>
 */
function sc_erp_get_delete_rbac_matrix(PDO $pdo): array
{
    sc_erp_ensure_v323_schema($pdo);

    $rolePerms = [];
    foreach ($pdo->query("SELECT role_code, perm_code FROM role_permissions WHERE perm_code IN ('res.delete_reservations', 'trips.delete_catalog')")->fetchAll() as $rp) {
        $rolePerms[strtoupper((string) $rp['role_code'])][(string) $rp['perm_code']] = true;
    }

    $rolesOut = [];
    foreach ($pdo->query('SELECT role_code, name_en, name_ar, hierarchy_level FROM roles ORDER BY hierarchy_level DESC, role_code ASC')->fetchAll() as $r) {
        $rc = strtoupper((string) $r['role_code']);
        if ($rc === 'GUEST_CUSTOMER') {
            continue;
        }
        $rolesOut[] = [
            'role_code'               => $rc,
            'name_en'                 => (string) $r['name_en'],
            'name_ar'                 => (string) $r['name_ar'],
            'can_delete_reservations' => !empty($rolePerms[$rc]['res.delete_reservations']),
            'can_delete_trips'        => !empty($rolePerms[$rc]['trips.delete_catalog']),
        ];
    }

    $ovrByUser = [];
    foreach ($pdo->query("SELECT LOWER(username) AS u, perm_code, override_mode FROM user_permission_overrides WHERE perm_code IN ('res.delete_reservations', 'trips.delete_catalog')")->fetchAll() as $ov) {
        $ovrByUser[(string) $ov['u']][(string) $ov['perm_code']] = strtoupper((string) $ov['override_mode']);
    }
    $extByUser = [];
    try {
        foreach ($pdo->query("SELECT LOWER(username) AS u, perm_code FROM user_extra_permissions WHERE perm_code IN ('res.delete_reservations', 'trips.delete_catalog')")->fetchAll() as $ex) {
            $extByUser[(string) $ex['u']][(string) $ex['perm_code']] = true;
        }
    } catch (Throwable $e) {
    }

    $usersOut = [];
    $uRows = $pdo->query(
        "SELECT username, display_name_en, display_name_ar, role_code, branch_scope, is_active
         FROM users
         WHERE UPPER(role_code) != 'GUEST_CUSTOMER'
         ORDER BY is_active DESC, role_code ASC, username ASC"
    )->fetchAll();

    foreach ($uRows as $u) {
        $uKey = strtolower((string) $u['username']);
        $rc   = strtoupper((string) $u['role_code']);
        $resMode = $ovrByUser[$uKey]['res.delete_reservations']
            ?? (!empty($extByUser[$uKey]['res.delete_reservations']) ? 'ALLOW' : 'INHERIT_ROLE');
        $trpMode = $ovrByUser[$uKey]['trips.delete_catalog']
            ?? (!empty($extByUser[$uKey]['trips.delete_catalog']) ? 'ALLOW' : 'INHERIT_ROLE');

        $roleHasRes = !empty($rolePerms[$rc]['res.delete_reservations']);
        $roleHasTrp = !empty($rolePerms[$rc]['trips.delete_catalog']);

        $effRes = $resMode === 'ALLOW' ? true : ($resMode === 'DENY' ? false : $roleHasRes);
        $effTrp = $trpMode === 'ALLOW' ? true : ($trpMode === 'DENY' ? false : $roleHasTrp);

        $usersOut[] = [
            'username'                     => (string) $u['username'],
            'display_name_en'              => (string) $u['display_name_en'],
            'display_name_ar'              => (string) $u['display_name_ar'],
            'role_code'                    => $rc,
            'branch_scope'                 => (string) $u['branch_scope'],
            'is_active'                    => (int) $u['is_active'],
            'res_delete_override'          => $resMode,
            'trips_delete_override'        => $trpMode,
            'effective_delete_reservations'=> $effRes,
            'effective_delete_trips'       => $effTrp,
        ];
    }

    return [
        'ok'    => true,
        'roles' => $rolesOut,
        'users' => $usersOut,
    ];
}

/**
 * Save Role-Level and/or Per-User Delete Permissions in one atomic call.
 *
 * @param array<string,mixed> $in
 * @param array<string,mixed> $actor
 * @return array<string,mixed>
 */
function sc_erp_save_delete_rbac_matrix(PDO $pdo, array $in, array $actor): array
{
    sc_erp_ensure_v323_schema($pdo);
    $actorUser = (string) ($actor['username'] ?? 'admin');
    $actorRole = (string) ($actor['role_code'] ?? 'OWNER_ADMIN');

    $pdo->beginTransaction();
    try {
        // 1) Role-level toggles: `roles_config: { ROLE_CODE: { res_delete: bool, trips_delete: bool } }` or single `role_code`
        $rolesPayload = [];
        if (!empty($in['roles_config']) && is_array($in['roles_config'])) {
            $rolesPayload = $in['roles_config'];
        } elseif (!empty($in['role_code'])) {
            $rolesPayload[(string) $in['role_code']] = [
                'res_delete'   => $in['can_delete_reservations'] ?? null,
                'trips_delete' => $in['can_delete_trips'] ?? null,
            ];
        }

        $insRp = $pdo->prepare('INSERT OR IGNORE INTO role_permissions (role_code, perm_code) VALUES (?,?)');
        $delRp = $pdo->prepare('DELETE FROM role_permissions WHERE role_code = ? AND perm_code = ?');
        foreach ($rolesPayload as $rCodeRaw => $cfg) {
            if (!is_array($cfg)) {
                continue;
            }
            $rc = strtoupper(trim((string) $rCodeRaw));
            if ($rc === '') {
                continue;
            }
            if (array_key_exists('res_delete', $cfg) && $cfg['res_delete'] !== null) {
                if ((bool) $cfg['res_delete']) {
                    $insRp->execute([$rc, 'res.delete_reservations']);
                } else {
                    $delRp->execute([$rc, 'res.delete_reservations']);
                }
            }
            if (array_key_exists('trips_delete', $cfg) && $cfg['trips_delete'] !== null) {
                if ((bool) $cfg['trips_delete']) {
                    $insRp->execute([$rc, 'trips.delete_catalog']);
                } else {
                    $delRp->execute([$rc, 'trips.delete_catalog']);
                }
            }
        }

        // 2) User-level 3-state overrides: `users_config: { username: { res_delete_override, trips_delete_override } }` or single `target_username`
        $usersPayload = [];
        if (!empty($in['users_config']) && is_array($in['users_config'])) {
            $usersPayload = $in['users_config'];
        } elseif (!empty($in['target_username'])) {
            $usersPayload[(string) $in['target_username']] = [
                'res_delete_override'   => $in['res_delete_override'] ?? 'INHERIT_ROLE',
                'trips_delete_override' => $in['trips_delete_override'] ?? 'INHERIT_ROLE',
            ];
        }

        foreach ($usersPayload as $uNameRaw => $uCfg) {
            if (!is_array($uCfg)) {
                continue;
            }
            $map = [];
            if (isset($uCfg['res_delete_override'])) {
                $map['res.delete_reservations'] = (string) $uCfg['res_delete_override'];
            }
            if (isset($uCfg['trips_delete_override'])) {
                $map['trips.delete_catalog'] = (string) $uCfg['trips_delete_override'];
            }
            if ($map) {
                sc_erp_save_user_permission_overrides($pdo, (string) $uNameRaw, $map, $actorUser);
            }
        }

        if (function_exists('sc_erp_audit')) {
            sc_erp_audit($pdo, $actorUser, $actorRole, 'UPDATE_DELETE_RBAC_MATRIX', 'RBAC', 'DELETE_PERMS', [
                'roles_updated' => count($rolesPayload),
                'users_updated' => count($usersPayload),
            ]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    return sc_erp_get_delete_rbac_matrix($pdo);
}

/**
 * Individual & Bulk Delete for Reservations (`reservations_fact`) with strict `res.delete_reservations` RBAC & Audit Trail.
 *
 * @param array<string,mixed> $in
 * @param array<string,mixed> $actorUser
 * @param list<string>        $actorPerms
 * @return array<string,mixed>
 */
function sc_erp_delete_reservations(PDO $pdo, array $in, array $actorUser, array $actorPerms): array
{
    sc_erp_ensure_v323_schema($pdo);
    if (!in_array('res.delete_reservations', $actorPerms, true)) {
        throw new RuntimeException('FORBIDDEN: Your account does not have permission to delete reservations (res.delete_reservations).');
    }

    $idSet = [];
    if (!empty($in['ids']) && is_array($in['ids'])) {
        foreach ($in['ids'] as $v) {
            $iv = (int) $v;
            if ($iv > 0) {
                $idSet[$iv] = $iv;
            }
        }
    }
    $singleId = (int) ($in['id'] ?? $in['reservation_id'] ?? 0);
    if ($singleId > 0) {
        $idSet[$singleId] = $singleId;
    }

    $vouSet = [];
    if (!empty($in['voucher_nos']) && is_array($in['voucher_nos'])) {
        foreach ($in['voucher_nos'] as $vn) {
            $s = trim((string) $vn);
            if ($s !== '') {
                $vouSet[strtoupper($s)] = $s;
            }
        }
    }
    $singleVou = trim((string) ($in['voucher_no'] ?? ''));
    if ($singleVou !== '') {
        $vouSet[strtoupper($singleVou)] = $singleVou;
    }

    if (!$idSet && !$vouSet) {
        throw new InvalidArgumentException('Please specify at least one reservation id or voucher_no to delete.');
    }

    $targetRows = [];
    if ($idSet) {
        $ph = implode(',', array_fill(0, count($idSet), '?'));
        $st = $pdo->prepare("SELECT * FROM reservations_fact WHERE id IN ({$ph})");
        $st->execute(array_values($idSet));
        foreach ($st->fetchAll() as $r) {
            $targetRows[(int) $r['id']] = $r;
        }
    }
    if ($vouSet) {
        $ph = implode(',', array_fill(0, count($vouSet), '?'));
        $st = $pdo->prepare("SELECT * FROM reservations_fact WHERE UPPER(TRIM(voucher_no)) IN ({$ph})");
        $st->execute(array_keys($vouSet));
        foreach ($st->fetchAll() as $r) {
            $targetRows[(int) $r['id']] = $r;
        }
    }

    if (!$targetRows) {
        throw new InvalidArgumentException('No matching reservation(s) found to delete.');
    }

    $actor  = (string) ($actorUser['username'] ?? 'admin');
    $role   = (string) ($actorUser['role_code'] ?? 'OWNER_ADMIN');
    $reason = trim((string) ($in['reason'] ?? ''));
    $nowIso = gmdate('Y-m-d\TH:i:s\Z');

    $deletedIds      = [];
    $deletedVouchers = [];
    $summaryItems    = [];

    $pdo->beginTransaction();
    try {
        $delResSt  = $pdo->prepare('DELETE FROM reservations_fact WHERE id = ?');
        $delCommSt = $pdo->prepare('DELETE FROM seller_commissions_ledger WHERE voucher_no = ?');

        foreach ($targetRows as $rid => $row) {
            $vNo = trim((string) ($row['voucher_no'] ?? ''));
            $delResSt->execute([$rid]);
            if ($vNo !== '') {
                $delCommSt->execute([$vNo]);
                try {
                    $pdo->prepare('DELETE FROM reservation_payment_legs WHERE voucher_no = ?')->execute([$vNo]);
                } catch (Throwable $e) {
                }
                try {
                    $pdo->prepare('DELETE FROM boat_daily_extra_dives WHERE voucher_no = ?')->execute([$vNo]);
                } catch (Throwable $e) {
                }
            }
            try {
                $pdo->prepare("DELETE FROM safe_pending_handovers WHERE reservation_id = ? AND status = 'PENDING'")->execute([$rid]);
            } catch (Throwable $e) {
            }

            // Record per-voucher audit entry in `voucher_change_audit_log` / `reservation_change_audit_log` if present
            try {
                $pdo->prepare(
                    'INSERT INTO voucher_change_audit_log
                     (voucher_no, reservation_id, change_type, changed_by, changed_by_role, changed_at, before_json, after_json, change_reason)
                     VALUES (?,?,?,?,?,?,?,?,?)'
                )->execute([
                    $vNo !== '' ? $vNo : ('#' . $rid),
                    $rid,
                    'DELETED',
                    $actor,
                    $role,
                    $nowIso,
                    json_encode([
                        'trip_date'  => $row['trip_date'] ?? '',
                        'trip_name'  => $row['trip_name'] ?? '',
                        'hotel_name' => $row['hotel_name'] ?? '',
                        'total_pax'  => $row['total_pax'] ?? 0,
                        'sales_rep'  => $row['sales_rep'] ?? '',
                    ], JSON_UNESCAPED_UNICODE) ?: '{}',
                    '{"deleted":true}',
                    $reason !== '' ? $reason : 'Deleted by authorized user',
                ]);
            } catch (Throwable $e) {
            }

            $deletedIds[]      = $rid;
            $deletedVouchers[] = $vNo !== '' ? $vNo : ('#' . $rid);
            $summaryItems[]    = ($vNo !== '' ? $vNo : ('#' . $rid)) . ' (' . ($row['trip_date'] ?? '') . ' · ' . ($row['hotel_name'] ?? '') . ' · ' . ($row['trip_name'] ?? '') . ')';
        }

        if (function_exists('sc_erp_audit')) {
            sc_erp_audit(
                $pdo,
                $actor,
                $role,
                count($deletedIds) > 1 ? 'BULK_DELETE_RESERVATIONS' : 'DELETE_RESERVATION',
                'RESERVATION',
                implode(',', array_slice($deletedVouchers, 0, 10)),
                [
                    'deleted_count'    => count($deletedIds),
                    'deleted_ids'      => $deletedIds,
                    'deleted_vouchers' => $deletedVouchers,
                    'reason'           => $reason,
                ]
            );
        }

        // Notify Owners of reservation deletion
        try {
            $owners = $pdo->query("SELECT username FROM users WHERE role_code = 'OWNER_ADMIN' AND is_active = 1")->fetchAll();
            $nIns = $pdo->prepare(
                'INSERT INTO user_notifications (recipient_username, notif_type, title, body, related_voucher_no, is_read, created_at)
                 VALUES (?,?,?,?,?,0,?)'
            );
            $title = count($deletedIds) > 1
                ? "🗑️ حذف جماعي لـ " . count($deletedIds) . " حجوزات بواسطة @{$actor}"
                : "🗑️ تم حذف حجز ({$deletedVouchers[0]}) بواسطة @{$actor}";
            $body  = implode(' | ', array_slice($summaryItems, 0, 6)) . ($reason !== '' ? " — السبب: {$reason}" : '');
            foreach ($owners as $ow) {
                $nIns->execute([(string) $ow['username'], 'RESERVATION_EDITED', $title, $body, $deletedVouchers[0] ?? '', $nowIso]);
            }
        } catch (Throwable $e) {
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    return [
        'ok'               => true,
        'deleted_count'    => count($deletedIds),
        'deleted_ids'      => $deletedIds,
        'deleted_vouchers' => $deletedVouchers,
    ];
}

/**
 * Individual & Bulk Delete for Trips & Cost Matrix Items (`master_trips_catalog` + `products_catalog` + `trip_supplier_cost_items`).
 * Enforces `trips.delete_catalog` permission and uses `is_deleted = 1` tombstones for built-in catalog items so they never resurrect.
 *
 * @param array<string,mixed> $in
 * @param array<string,mixed> $actorUser
 * @param list<string>        $actorPerms
 * @return array<string,mixed>
 */
function sc_erp_delete_trips(PDO $pdo, array $in, array $actorUser, array $actorPerms): array
{
    sc_erp_ensure_v323_schema($pdo);
    if (!in_array('trips.delete_catalog', $actorPerms, true)) {
        throw new RuntimeException('FORBIDDEN: Your account does not have permission to delete trips (trips.delete_catalog).');
    }

    $rawCodes = [];
    foreach (['trip_codes', 'item_codes', 'codes'] as $arrKey) {
        if (!empty($in[$arrKey]) && is_array($in[$arrKey])) {
            foreach ($in[$arrKey] as $c) {
                $s = trim((string) $c);
                if ($s !== '') {
                    $rawCodes[] = $s;
                }
            }
        }
    }
    foreach (['trip_code', 'item_code', 'code'] as $sKey) {
        if (!empty($in[$sKey])) {
            $s = trim((string) $in[$sKey]);
            if ($s !== '') {
                $rawCodes[] = $s;
            }
        }
    }

    $cleanCodes = [];
    foreach ($rawCodes as $rc) {
        $norm = trim($rc);
        if ($norm !== '') {
            $cleanCodes[strtolower($norm)] = $norm;
        }
    }
    if (!$cleanCodes) {
        throw new InvalidArgumentException('Please specify at least one trip_code or trip_codes array to delete.');
    }

    $actor  = (string) ($actorUser['username'] ?? 'admin');
    $role   = (string) ($actorUser['role_code'] ?? 'OWNER_ADMIN');
    $reason = trim((string) ($in['reason'] ?? ''));
    $nowIso = gmdate('Y-m-d\TH:i:s\Z');

    $deletedCodes = [];

    $pdo->beginTransaction();
    try {
        $findMtc = $pdo->prepare('SELECT * FROM master_trips_catalog WHERE LOWER(trip_code) = LOWER(?) LIMIT 1');
        $delMtc  = $pdo->prepare('DELETE FROM master_trips_catalog WHERE LOWER(trip_code) = LOWER(?)');
        $tombMtc = $pdo->prepare(
            'INSERT OR REPLACE INTO master_trips_catalog
             (trip_code, unified_name_en, unified_name_ar, category_code, supplier_code, supplier_name,
              sale_mode, comm_rate, adult_sell_eur, child_sell_eur, infant_sell_eur,
              adult_cost_egp, child_cost_egp, infant_cost_egp, is_website_public, cover_webp, aliases_json,
              is_active, has_admin_override, is_custom_trip, is_deleted, updated_by, updated_at)
             VALUES (?,?,?,?,?,?, ?,?,?,?,?, ?,?,?,?,?,?, 0,1,0,1,?,?)'
        );
        $updTombMtc = $pdo->prepare(
            'UPDATE master_trips_catalog
             SET is_active = 0, is_deleted = 1, has_admin_override = 1, updated_by = ?, updated_at = ?
             WHERE LOWER(trip_code) = LOWER(?)'
        );
        $delProd = $pdo->prepare('DELETE FROM products_catalog WHERE LOWER(code) = LOWER(?)');

        foreach ($cleanCodes as $lowerKey => $origCode) {
            $slug = strtolower((string) preg_replace('/[^a-zA-Z0-9_-]/', '-', $origCode));
            $findMtc->execute([$origCode]);
            $mtRow = $findMtc->fetch();
            if (!$mtRow && $slug !== strtolower($origCode)) {
                $findMtc->execute([$slug]);
                $mtRow = $findMtc->fetch();
            }

            if ($mtRow) {
                $realTripCode = (string) $mtRow['trip_code'];
                if ((int) ($mtRow['is_custom_trip'] ?? 0) === 1) {
                    $delMtc->execute([$realTripCode]);
                } else {
                    $updTombMtc->execute([$actor, $nowIso, $realTripCode]);
                }
                $delProd->execute([$realTripCode]);
                try {
                    $pdo->prepare('UPDATE trip_supplier_cost_items SET is_active = 0, is_deleted = 1, updated_by = ?, updated_at = ? WHERE LOWER(item_code) = LOWER(?) OR LOWER(linked_trip_code) = LOWER(?)')
                        ->execute([$actor, $nowIso, $realTripCode, $realTripCode]);
                } catch (Throwable $e) {
                }
                $deletedCodes[] = $realTripCode;
                continue;
            }

            // Check if it is a standalone `trip_supplier_cost_items` code OR a PHP-catalog SKU not yet in `master_trips_catalog`
            $costMatched = false;
            try {
                $cSt = $pdo->prepare('SELECT item_code FROM trip_supplier_cost_items WHERE LOWER(item_code) = LOWER(?) LIMIT 1');
                $cSt->execute([$origCode]);
                $cItem = $cSt->fetchColumn();
                if ($cItem) {
                    $pdo->prepare('UPDATE trip_supplier_cost_items SET is_active = 0, is_deleted = 1, updated_by = ?, updated_at = ? WHERE LOWER(item_code) = LOWER(?)')
                        ->execute([$actor, $nowIso, (string) $cItem]);
                    $deletedCodes[] = (string) $cItem;
                    $costMatched = true;
                }
            } catch (Throwable $e) {
            }

            if (!$costMatched && $slug !== '') {
                // Insert tombstone into `master_trips_catalog` so `seller_catalog` hides built-in PHP SKU permanently
                $tombMtc->execute([
                    $slug, $origCode, $origCode, 'DELETED', 'SEA_COLLEGE', 'Sea College Dive Club',
                    'INSHEET', 0.10, 0.0, 0.0, 0.0,
                    0.0, 0.0, 0.0, 0, '', '[]',
                    $actor, $nowIso,
                ]);
                $delProd->execute([$slug]);
                $deletedCodes[] = $slug;
            }
        }

        if (function_exists('sc_erp_audit')) {
            sc_erp_audit(
                $pdo,
                $actor,
                $role,
                count($deletedCodes) > 1 ? 'BULK_DELETE_TRIPS' : 'DELETE_TRIP',
                'CATALOG_TRIP',
                implode(',', array_slice($deletedCodes, 0, 10)),
                [
                    'deleted_count' => count($deletedCodes),
                    'deleted_codes' => $deletedCodes,
                    'reason'        => $reason,
                ]
            );
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    return [
        'ok'            => true,
        'deleted_count' => count($deletedCodes),
        'deleted_codes' => $deletedCodes,
    ];
}

/**
 * Friendly display label for transfer car slots (`H.S` -> `HS Sea College`, `HS1`, `HS2`, `HS3`..., `1` -> `Car #1 — HS Sea College`, `2` -> `Car #2 — HS1`, etc.).
 *
 * @return array{short_en:string,short_ar:string,full_en:string,full_ar:string}
 */
function sc_erp_format_ops_car_labels(string $slot): array
{
    $s = strtoupper(trim($slot));
    if ($s === '' || $s === 'UNASSIGNED') {
        return [
            'short_en' => 'Unassigned',
            'short_ar' => 'بدون سيارة',
            'full_en'  => 'Unassigned Car',
            'full_ar'  => 'بدون سيارة محددة',
        ];
    }
    if ($s === 'H.S' || $s === 'HS') {
        return [
            'short_en' => 'HS Sea College',
            'short_ar' => 'HS Sea College (باص السنتر)',
            'full_en'  => 'HS Sea College (Main Center HiAce)',
            'full_ar'  => 'باص HS Sea College الأساسي (السنتر)',
        ];
    }
    if (preg_match('/^HS\s*(\d+)$/i', $s, $m)) {
        $n = (int) $m[1];
        return [
            'short_en' => "HS{$n}",
            'short_ar' => "HS{$n}",
            'full_en'  => "HS{$n} (Transfer Car HS{$n})",
            'full_ar'  => "سيارة HS{$n} (ترانسفير رقم {$n})",
        ];
    }
    if ($s === '1') {
        return [
            'short_en' => '1 • HS Sea College',
            'short_ar' => '1 • HS Sea College',
            'full_en'  => 'Car #1 — HS Sea College (Main Car)',
            'full_ar'  => 'سيارة رقم (1) — HS Sea College الأساسي',
        ];
    }
    if (is_numeric($s)) {
        $hsIdx = max(1, ((int) $s) - 1);
        return [
            'short_en' => "{$s} • HS{$hsIdx}",
            'short_ar' => "{$s} • HS{$hsIdx}",
            'full_en'  => "Car #{$s} (HS{$hsIdx})",
            'full_ar'  => "سيارة رقم ({$s}) — HS{$hsIdx}",
        ];
    }
    if ($s === 'PRIV') {
        return [
            'short_en' => 'PRIV (VIP)',
            'short_ar' => 'سيارة خاصة VIP',
            'full_en'  => 'Car PRIV — Private VIP Transfer',
            'full_ar'  => 'سيارة خاصة VIP',
        ];
    }
    if ($s === 'WALK') {
        return [
            'short_en' => 'WALK (Direct)',
            'short_ar' => 'حضور مباشر',
            'full_en'  => 'Direct Walk-In (No Bus)',
            'full_ar'  => 'حضور مباشر بدون سيارة',
        ];
    }
    return [
        'short_en' => $s,
        'short_ar' => $s,
        'full_en'  => "Car {$s}",
        'full_ar'  => "سيارة ({$s})",
    ];
}

/**
 * Automatically provision the next sequential `HS1`, `HS2`, `HS3`... car (or `H.S` main `HS Sea College` car)
 * for `$tripDate`, and optionally assign `reservation_ids` (`OUT` / `IN` / `BOTH`) to it in 1 click!
 *
 * @param array<string,mixed> $in
 * @param array<string,mixed> $actorUser
 * @return array<string,mixed>
 */
function sc_erp_ops_auto_add_next_hs_car(PDO $pdo, array $in, array $actorUser): array
{
    sc_erp_ensure_v323_schema($pdo);
    if (function_exists('sc_erp_ensure_v321_ops_schema')) {
        sc_erp_ensure_v321_ops_schema($pdo);
    }

    $tripDate = trim((string) ($in['trip_date'] ?? ''));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tripDate)) {
        throw new InvalidArgumentException('Valid trip_date (YYYY-MM-DD) is required.');
    }

    $requestedMode = strtoupper(trim((string) ($in['car_mode'] ?? 'NEXT_HS')));
    $actor  = (string) ($actorUser['username'] ?? 'ops');
    $nowIso = gmdate('Y-m-d\TH:i:s\Z');

    // Collect already active HS slots on `$tripDate`
    $usedHsNums = [];
    $st1 = $pdo->prepare('SELECT car_slot FROM ops_daily_transfer_cars WHERE trip_date = ?');
    $st1->execute([$tripDate]);
    foreach ($st1->fetchAll() as $r) {
        $sl = strtoupper(trim((string) $r['car_slot']));
        if (preg_match('/^HS(\d+)$/', $sl, $m)) {
            $usedHsNums[(int) $m[1]] = true;
        }
    }
    $st2 = $pdo->prepare("SELECT transfer_out_car, transfer_in_car FROM reservations_fact WHERE trip_date = ? AND UPPER(COALESCE(booking_state, 'EXECUTED')) NOT LIKE 'CANCEL%'");
    $st2->execute([$tripDate]);
    foreach ($st2->fetchAll() as $r) {
        foreach ([(string) $r['transfer_out_car'], (string) $r['transfer_in_car']] as $rawSl) {
            $sl = strtoupper(trim($rawSl));
            if (preg_match('/^HS(\d+)$/', $sl, $m)) {
                $usedHsNums[(int) $m[1]] = true;
            }
        }
    }

    if ($requestedMode === 'MAIN_SC' || $requestedMode === 'H.S') {
        $newSlot = 'H.S';
        $vehCode = 'SC_MAIN_HS';
        $drvName = 'Capt. Sea College HS';
    } else {
        $nextNum = 1;
        while (isset($usedHsNums[$nextNum]) && $nextNum < 50) {
            $nextNum++;
        }
        $newSlot = 'HS' . $nextNum;
        $vehCode = "HS{$nextNum}_HIACE";
        $drvName = "Driver HS{$nextNum}";

        // Ensure vehicle definition exists even beyond HS6 (`HS7`, `HS8`, ...)
        $pdo->prepare(
            'INSERT OR IGNORE INTO ops_transfer_vehicles
             (vehicle_code, name_en, name_ar, vehicle_type, supplier_code, supplier_label_en, supplier_label_ar,
              capacity_pax, driver_name, driver_phone, plate_no, default_car_slot, is_active, updated_by, updated_at)
             VALUES (?,?,?,"HIACE","AP_HANY_KHADR","Hany Khadr Transfers","هاني خضر للترانسفير",14,?,"","",?,1,?,?)'
        )->execute([
            $vehCode,
            "{$newSlot} — Transfer HiAce #{$nextNum}",
            "سيارة هاي اس {$newSlot} (ترانسفير {$nextNum})",
            $drvName,
            $newSlot,
            $actor,
            $nowIso,
        ]);
    }

    $pdo->prepare(
        'INSERT OR REPLACE INTO ops_daily_transfer_cars
         (trip_date, car_slot, vehicle_code, driver_name, driver_phone, return_time, route_notes, updated_by, updated_at)
         VALUES (?,?,?,?,"","16:30","",?,?)'
    )->execute([$tripDate, $newSlot, $vehCode, $drvName, $actor, $nowIso]);

    // Optionally assign selected reservations right away
    $assignedCount = 0;
    if (!empty($in['reservation_ids']) && is_array($in['reservation_ids'])) {
        $dir = strtoupper(trim((string) ($in['direction'] ?? 'BOTH')));
        $patch = ['reservation_ids' => $in['reservation_ids']];
        if ($dir === 'OUT' || $dir === 'BOTH') {
            $patch['transfer_out_car'] = $newSlot;
        }
        if ($dir === 'IN' || $dir === 'BOTH') {
            $patch['transfer_in_car'] = $newSlot;
        }
        if (function_exists('sc_erp_ops_dispatch_voucher_rows')) {
            $dRes = sc_erp_ops_dispatch_voucher_rows($pdo, $patch, $actorUser, []);
            $assignedCount = (int) ($dRes['updated_count'] ?? count($in['reservation_ids']));
        }
    }

    $lbls = sc_erp_format_ops_car_labels($newSlot);
    return [
        'ok'             => true,
        'trip_date'      => $tripDate,
        'car_slot'       => $newSlot,
        'car_label_en'   => $lbls['full_en'],
        'car_label_ar'   => $lbls['full_ar'],
        'vehicle_code'   => $vehCode,
        'assigned_count' => $assignedCount,
    ];
}

/**
 * Build Consolidated End-of-Day Situations Tables (`boats_situation_table`, `guides_situation_table`, `cars_situation_table`)
 * collected below all boat tables for each day in the Interactive Excel Operation Sheet.
 *
 * @param list<array<string,mixed>>               $boatSheets
 * @param array<string,list<array<string,mixed>>> $allocByBoat
 * @param array<string,list<array<string,mixed>>> $extrasByBoat
 * @param array<string,array<string,mixed>>       $diverMap
 * @param list<array<string,mixed>>               $outCarsList
 * @param list<array<string,mixed>>               $inCarsList
 * @param array<string,array<string,mixed>>       $dailyCarCards
 * @return array<string,mixed>
 */
function sc_erp_build_daily_situations_summary(
    PDO $pdo,
    string $tripDate,
    array $boatSheets,
    array $allocByBoat,
    array $extrasByBoat,
    array $diverMap,
    array $outCarsList,
    array $inCarsList,
    array $dailyCarCards,
    bool $canSeeCost
): array {
    // 1) TABLE A: Per-Boat PAX (Adults, Childs, Infants), Total Divers, 1-Intro, 2-Intro, Snorkeling & Extra Dives
    $boatsTable = [];
    $boatsGrand = [
        'boats_count'                => 0,
        'vouchers_count'             => 0,
        'adults'                     => 0,
        'children'                   => 0,
        'infants'                    => 0,
        'tour_guides_pax'            => 0,
        'total_guest_pax'            => 0,
        'total_pax_on_boats'         => 0,
        'snorkeling_pax'             => 0,
        'intro1_pax'                 => 0,
        'intro2_pax'                 => 0,
        'booked_intro_units'         => 0,
        'dive1_pax'                  => 0,
        'dive2_pax'                  => 0,
        'certified_divers_pax'       => 0,
        'extra_dives_count'          => 0,
        'extra_intro_units'          => 0,
        'total_executed_intro_units' => 0,
        'guides_count'               => 0,
        'tanks_loaded'               => 0,
        'rest_by_currency'           => ['LE' => 0.0, 'USD' => 0.0, 'EUR' => 0.0, 'GBP' => 0.0],
    ];

    $dayNats = [];
    $crewRoster = [];

    foreach ($boatSheets as $bs) {
        $tot = $bs['totals'] ?? [];
        $eq  = $bs['equipment']['effective'] ?? [];
        $hd  = $bs['header'] ?? [];
        $rbc = $tot['rest_by_currency'] ?? [];
        $isPool = !empty($bs['is_unassigned_pool']);
        if ($isPool && (int) ($tot['vouchers_count'] ?? 0) === 0) {
            continue;
        }

        $certPax = (int) ($tot['dive1'] ?? 0) + (int) ($tot['dive2'] ?? 0);
        $guidesNames = [];
        foreach (($bs['allocated_divers'] ?? []) as $al) {
            $guidesNames[] = (string) ($al['diver_name_en'] ?: $al['diver_name_ar'] ?: $al['diver_code']);
        }

        $bRow = [
            'boat_code'                  => (string) $bs['boat_code'],
            'boat_display'               => (string) ($bs['boat_display'] ?? $bs['boat_code']),
            'is_unassigned_pool'         => $isPool,
            'destination_code'           => $isPool ? '—' : (string) ($bs['destination_code'] ?? 'RAS.W'),
            'vouchers_count'             => (int) ($tot['vouchers_count'] ?? 0),
            'adults'                     => (int) ($tot['adl'] ?? 0),
            'children'                   => (int) ($tot['ch'] ?? 0),
            'infants'                    => (int) ($tot['inf'] ?? 0),
            'tour_guides_pax'            => (int) ($tot['tour_guides_pax'] ?? 0),
            'total_guest_pax'            => (int) ($tot['guest_pax'] ?? 0),
            'total_pax_on_boat'          => (int) ($tot['total_pax_on_boat'] ?? 0),
            'snorkeling_pax'             => (int) ($tot['snk'] ?? 0),
            'intro1_pax'                 => (int) ($tot['intro1'] ?? 0),
            'intro2_pax'                 => (int) ($tot['intro2'] ?? 0),
            'booked_intro_units'         => (int) ($tot['booked_intro_units'] ?? 0),
            'dive1_pax'                  => (int) ($tot['dive1'] ?? 0),
            'dive2_pax'                  => (int) ($tot['dive2'] ?? 0),
            'certified_divers_pax'       => $certPax,
            'extra_dives_count'          => (int) ($tot['extra_dives_count'] ?? 0),
            'extra_intro_units'          => (int) ($tot['extra_intro_units'] ?? 0),
            'total_executed_intro_units' => (int) ($tot['total_executed_intro_units'] ?? 0),
            'guides_count'               => count($bs['allocated_divers'] ?? []),
            'guides_names'               => $guidesNames,
            'tanks_loaded'               => $isPool ? 0 : (int) ($eq['tanks'] ?? 0),
            'captain_name'               => (string) ($hd['captain_name'] ?? ''),
            'photographer_name'          => (string) ($hd['photographer_name'] ?? ''),
            'helper_names'               => (string) ($hd['helper_names'] ?? ''),
            'rest_by_currency'           => [
                'LE'  => round((float) ($rbc['LE'] ?? 0.0), 2),
                'USD' => round((float) ($rbc['USD'] ?? 0.0), 2),
                'EUR' => round((float) ($rbc['EUR'] ?? 0.0), 2),
                'GBP' => round((float) ($rbc['GBP'] ?? 0.0), 2),
            ],
        ];
        $boatsTable[] = $bRow;

        if (!$isPool) {
            $boatsGrand['boats_count']++;
            if ($bRow['captain_name'] !== '' || $bRow['photographer_name'] !== '' || $bRow['helper_names'] !== '') {
                $crewRoster[] = [
                    'boat_code'         => $bRow['boat_code'],
                    'captain_name'      => $bRow['captain_name'],
                    'photographer_name' => $bRow['photographer_name'],
                    'helper_names'      => $bRow['helper_names'],
                ];
            }
        }
        $boatsGrand['vouchers_count']             += $bRow['vouchers_count'];
        $boatsGrand['adults']                     += $bRow['adults'];
        $boatsGrand['children']                   += $bRow['children'];
        $boatsGrand['infants']                    += $bRow['infants'];
        $boatsGrand['tour_guides_pax']            += $bRow['tour_guides_pax'];
        $boatsGrand['total_guest_pax']            += $bRow['total_guest_pax'];
        $boatsGrand['total_pax_on_boats']         += $bRow['total_pax_on_boat'];
        $boatsGrand['snorkeling_pax']             += $bRow['snorkeling_pax'];
        $boatsGrand['intro1_pax']                 += $bRow['intro1_pax'];
        $boatsGrand['intro2_pax']                 += $bRow['intro2_pax'];
        $boatsGrand['booked_intro_units']         += $bRow['booked_intro_units'];
        $boatsGrand['dive1_pax']                  += $bRow['dive1_pax'];
        $boatsGrand['dive2_pax']                  += $bRow['dive2_pax'];
        $boatsGrand['certified_divers_pax']       += $bRow['certified_divers_pax'];
        $boatsGrand['extra_dives_count']          += $bRow['extra_dives_count'];
        $boatsGrand['extra_intro_units']          += $bRow['extra_intro_units'];
        $boatsGrand['total_executed_intro_units'] += $bRow['total_executed_intro_units'];
        $boatsGrand['guides_count']               += $bRow['guides_count'];
        $boatsGrand['tanks_loaded']               += $bRow['tanks_loaded'];
        foreach (['LE', 'USD', 'EUR', 'GBP'] as $curK) {
            $boatsGrand['rest_by_currency'][$curK] = round($boatsGrand['rest_by_currency'][$curK] + $bRow['rest_by_currency'][$curK], 2);
        }
        foreach (($tot['nat_breakdown'] ?? []) as $nk => $nc) {
            $dayNats[(string) $nk] = ($dayNats[(string) $nk] ?? 0) + (int) $nc;
        }
    }
    arsort($dayNats);

    // 2) TABLE B: Guides & Divers Table (Guide Name, Type, Boats, Tank #, Snorkeling, 1-Intro, 2-Intro, Extra Dives, Certified Dives, Total Intro Units & Total Dives)
    $guidesAgg = [];
    $ensureGuide = static function (string $dCode) use (&$guidesAgg, $diverMap, $canSeeCost): void {
        if (isset($guidesAgg[$dCode])) {
            return;
        }
        $dv = $diverMap[$dCode] ?? null;
        $empType = strtoupper((string) ($dv['employment_type'] ?? 'PERMANENT'));
        $guidesAgg[$dCode] = [
            'diver_code'             => $dCode,
            'guide_name_ar'          => (string) ($dv['name_ar'] ?? $dCode),
            'guide_name_en'          => (string) ($dv['name_en'] ?? ($dv['name_ar'] ?? $dCode)),
            'employment_type'        => $empType,
            'boats_map'              => [],
            'tanks_map'              => [],
            'snk_guided_pax'         => 0,
            'intro1_executed'        => 0,
            'intro2_executed'        => 0,
            'booked_intro_units'     => 0,
            'extra_dives_count'      => 0,
            'extra_intro_units'      => 0,
            'total_intro_units'      => 0,
            'cert_dives_executed'    => 0,
            'total_dives_executed'   => 0,
            'free_intro_quota'       => $empType === 'FREELANCE' ? 0 : (int) ($dv['daily_free_intro_quota'] ?? 4),
            'paid_intro_units'       => 0,
            'notes_list'             => [],
        ];
        if ($canSeeCost) {
            $guidesAgg[$dCode]['total_pay_egp'] = 0.0;
        }
    };

    foreach ($allocByBoat as $btCode => $allocList) {
        foreach ($allocList as $al) {
            $dc = (string) ($al['diver_code'] ?? '');
            if ($dc === '') {
                continue;
            }
            $ensureGuide($dc);
            $guidesAgg[$dc]['boats_map'][(string) $btCode] = true;
            if (!empty($al['tank_number'])) {
                $guidesAgg[$dc]['tanks_map'][(string) $al['tank_number']] = true;
            }
            $i1 = (int) ($al['intro1_executed'] ?? 0);
            $i2 = (int) ($al['intro2_executed'] ?? 0);
            $iu = (int) ($al['total_intro_units'] ?? ($i1 + 2 * $i2));
            $cd = (int) ($al['cert_dives_executed'] ?? 0);

            $guidesAgg[$dc]['snk_guided_pax']      += (int) ($al['snk_guided_pax'] ?? 0);
            $guidesAgg[$dc]['intro1_executed']     += $i1;
            $guidesAgg[$dc]['intro2_executed']     += $i2;
            $guidesAgg[$dc]['booked_intro_units']  += $iu;
            $guidesAgg[$dc]['total_intro_units']   += $iu;
            $guidesAgg[$dc]['cert_dives_executed'] += $cd;
            $guidesAgg[$dc]['total_dives_executed']+= ($iu + $cd);
            $guidesAgg[$dc]['paid_intro_units']    += (int) ($al['paid_intro_units'] ?? 0);
            if (!empty($al['notes'])) {
                $guidesAgg[$dc]['notes_list'][] = (string) $al['notes'];
            }
            if ($canSeeCost && isset($al['line_total_egp'])) {
                $guidesAgg[$dc]['total_pay_egp'] = round($guidesAgg[$dc]['total_pay_egp'] + (float) $al['line_total_egp'], 2);
            }
        }
    }

    foreach ($extrasByBoat as $btCode => $exList) {
        foreach ($exList as $ed) {
            $dc = (string) ($ed['diver_code'] ?? '');
            if ($dc === '') {
                continue;
            }
            $ensureGuide($dc);
            $guidesAgg[$dc]['boats_map'][(string) $btCode] = true;
            $cnt = max(1, (int) ($ed['extra_dives_count'] ?? 1));
            $eUnits = (((string) ($ed['extra_activity_type'] ?? '') === 'EXTRA_2_INTRO') ? 2 : 1) * $cnt;
            $guidesAgg[$dc]['extra_dives_count']    += $cnt;
            $guidesAgg[$dc]['extra_intro_units']    += $eUnits;
            $guidesAgg[$dc]['total_intro_units']    += $eUnits;
            $guidesAgg[$dc]['total_dives_executed'] += $eUnits;
            if ($canSeeCost && isset($ed['diver_comm_egp'])) {
                $guidesAgg[$dc]['total_pay_egp'] = round($guidesAgg[$dc]['total_pay_egp'] + (float) $ed['diver_comm_egp'], 2);
            }
        }
    }

    $guidesTable = [];
    $guidesGrand = [
        'guides_count'         => 0,
        'snk_guided_pax'       => 0,
        'intro1_executed'      => 0,
        'intro2_executed'      => 0,
        'extra_dives_count'    => 0,
        'extra_intro_units'    => 0,
        'total_intro_units'    => 0,
        'cert_dives_executed'  => 0,
        'total_dives_executed' => 0,
        'paid_intro_units'     => 0,
    ];
    if ($canSeeCost) {
        $guidesGrand['total_pay_egp'] = 0.0;
    }

    foreach ($guidesAgg as $g) {
        $g['boats_list']   = array_keys($g['boats_map']);
        $g['tank_numbers'] = array_keys($g['tanks_map']);
        $g['notes']        = implode(' • ', array_unique($g['notes_list']));
        unset($g['boats_map'], $g['tanks_map'], $g['notes_list']);
        $guidesTable[] = $g;

        $guidesGrand['guides_count']++;
        $guidesGrand['snk_guided_pax']       += $g['snk_guided_pax'];
        $guidesGrand['intro1_executed']      += $g['intro1_executed'];
        $guidesGrand['intro2_executed']      += $g['intro2_executed'];
        $guidesGrand['extra_dives_count']    += $g['extra_dives_count'];
        $guidesGrand['extra_intro_units']    += $g['extra_intro_units'];
        $guidesGrand['total_intro_units']    += $g['total_intro_units'];
        $guidesGrand['cert_dives_executed']  += $g['cert_dives_executed'];
        $guidesGrand['total_dives_executed'] += $g['total_dives_executed'];
        $guidesGrand['paid_intro_units']     += $g['paid_intro_units'];
        if ($canSeeCost) {
            $guidesGrand['total_pay_egp'] = round($guidesGrand['total_pay_egp'] + (float) ($g['total_pay_egp'] ?? 0.0), 2);
        }
    }

    // 3) TABLE C: Consolidated Transfer Cars (`HS Sea College` + `HS1`, `HS2`, `HS3`...)
    $outBySlot = [];
    foreach ($outCarsList as $oc) {
        $outBySlot[(string) $oc['slot_key']] = $oc;
    }
    $inBySlot = [];
    foreach ($inCarsList as $ic) {
        $inBySlot[(string) $ic['slot_key']] = $ic;
    }
    $allCarSlots = array_unique(array_merge(array_keys($outBySlot), array_keys($inBySlot)));
    $carsTable = [];
    foreach ($allCarSlots as $cKey) {
        $ck = (string) $cKey;
        $oc = $outBySlot[$ck] ?? null;
        $ic = $inBySlot[$ck] ?? null;
        $outPax = $oc ? (int) $oc['total_pax'] : 0;
        $inPax  = $ic ? (int) $ic['total_pax'] : 0;
        if ($outPax === 0 && $inPax === 0) {
            continue;
        }
        $meta = ($oc['meta'] ?? null) ?: ($ic['meta'] ?? ($dailyCarCards[$ck] ?? []));
        $lbls = sc_erp_format_ops_car_labels($ck);
        $boatsServed = array_unique(array_merge(
            array_keys($oc['boats_summary'] ?? []),
            array_keys($ic['boats_summary'] ?? [])
        ));
        $carsTable[] = [
            'car_slot'          => $ck,
            'is_unassigned'     => ($ck === 'UNASSIGNED'),
            'car_short_en'      => $lbls['short_en'],
            'car_short_ar'      => $lbls['short_ar'],
            'car_full_en'       => $lbls['full_en'],
            'car_full_ar'       => $lbls['full_ar'],
            'driver_name'       => (string) ($meta['driver_name'] ?? ''),
            'supplier_label_en' => (string) ($meta['supplier_label_en'] ?? ''),
            'supplier_label_ar' => (string) ($meta['supplier_label_ar'] ?? ''),
            'return_time'       => (string) ($meta['return_time'] ?? '16:30'),
            'out_vouchers'      => $oc ? (int) $oc['vouchers_count'] : 0,
            'out_pax'           => $outPax,
            'in_vouchers'       => $ic ? (int) $ic['vouchers_count'] : 0,
            'in_pax'            => $inPax,
            'boats_served'      => array_values($boatsServed),
        ];
    }

    return [
        'trip_date'              => $tripDate,
        'boats_situation_table'  => $boatsTable,
        'boats_grand_totals'     => $boatsGrand,
        'guides_situation_table' => $guidesTable,
        'guides_grand_totals'    => $guidesGrand,
        'cars_situation_table'   => $carsTable,
        'nationalities_summary'  => $dayNats,
        'crew_roster'            => $crewRoster,
    ];
}
