<?php
declare(strict_types=1);

/**
 * Sea College Dive Club ERP v3.16 —
 * 1) B2B Business Clients & Receivable Invoices Engine (`CLIENT_AR` — Darwish درويش, Sharm Gate, Red Sea Marine, Tour Operators, + Add New B2B Client)
 *    where Sea College executes trips for the B2B client's guests and COLLECTS money FROM them (Receivable AR, opposite of External Suppliers AP).
 * 2) Universal Clickable Report & Schedule Detailed Ledgers (Consolidated/Branch P&L lines, Schedule 1 Daily Cash & Visa,
 *    Schedule 2 Seller Commissions, Schedule 6 Multi-Currency Treasury Cashbox, Schedule 14 Masked Corporate Banks, Payroll, Charters, Open Balances).
 */

function sc_erp_ensure_v316_schema(PDO $pdo): void
{
    static $initialized = [];
    $dbKey = spl_object_id($pdo);
    if (isset($initialized[$dbKey])) {
        return;
    }
    $initialized[$dbKey] = true;

    $haveResCols = array_flip(array_column($pdo->query('PRAGMA table_info(reservations_fact)')->fetchAll(), 'name'));
    if (!isset($haveResCols['b2b_direct_collected_egp'])) {
        $pdo->exec('ALTER TABLE reservations_fact ADD COLUMN b2b_direct_collected_egp REAL NOT NULL DEFAULT 0');
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS b2b_clients_directory (
            client_code TEXT PRIMARY KEY,
            name_en TEXT NOT NULL,
            name_ar TEXT NOT NULL DEFAULT '',
            business_type TEXT NOT NULL DEFAULT 'B2B_OPERATOR_PARTNER',
            contact_person TEXT NOT NULL DEFAULT '',
            phone TEXT NOT NULL DEFAULT '',
            whatsapp TEXT NOT NULL DEFAULT '',
            email TEXT NOT NULL DEFAULT '',
            settlement_currency TEXT NOT NULL DEFAULT 'EGP',
            payment_terms TEXT NOT NULL DEFAULT 'Weekly / Monthly Receivable Invoice (We Collect)',
            aliases_csv TEXT NOT NULL DEFAULT '',
            default_discount_pct REAL NOT NULL DEFAULT 0,
            notes TEXT NOT NULL DEFAULT '',
            is_active INTEGER NOT NULL DEFAULT 1,
            updated_by TEXT NOT NULL DEFAULT 'SYSTEM',
            updated_at TEXT NOT NULL DEFAULT ''
        );
        CREATE INDEX IF NOT EXISTS idx_b2b_clients_active ON b2b_clients_directory(is_active, business_type);"
    );

    $now = gmdate('Y-m-d H:i:s');
    $seeds = [
        [
            'AR_DARWISH',
            'Darwish Diving & Yacht Clients (B2B)',
            'درويش — عملاء ورحلات درويش (عميل تجاري B2B)',
            'B2B_OPERATOR_PARTNER',
            'Eng. Darwish Desk',
            'Weekly / Monthly B2B Receivable Invoice (Sea College Collects)',
            'DARWISH,DARWEISH,AR_DARWEISH,درويش,م درويش,PA_م_درويش,DARWISH-CYRENE,تحصيلات درويش',
            'Sea College executes diving, intro, snorkeling & boat trips for Darwish clients and collects receivable invoices from Darwish.',
        ],
        [
            'AR_SHARM_GATE',
            'Sharm Gate (Ayman) — B2B Clients',
            'شرم جيت (أيمن) — عميل تجاري B2B',
            'B2B_OPERATOR_PARTNER',
            'Ayman — Sharm Gate',
            'Weekly / Monthly B2B Receivable Invoice (Sea College Collects)',
            'SHARM GATE,AR_SH_G_AYMAN,AR_SHARM_GATE_AYMAN,SHARM GATE-AYMAN,SHARM GATE - AYMAN,شرم جيت,شرم جيت ايمن,تحصيلات شرم جيت ايمن',
            'Audited B2B partner operator — Sea College executes trips and collects receivable invoices.',
        ],
        [
            'AR_RED_SEA_MARINE',
            'Red Sea Marine — B2B Clients',
            'رد سي مارين — عميل تجاري B2B',
            'DIVE_CENTER_B2B',
            'Red Sea Marine Ops',
            'Weekly / Monthly B2B Receivable Invoice (Sea College Collects)',
            'RED SEA MARINE,AR_RED_SEA_MARINE,رد سى مارين,رد سي مارين,تحصيلات رد سى مارين',
            'B2B marine & diving operator — Sea College executes trips and collects receivable invoices.',
        ],
        [
            'AR_I_DIVE',
            'I-Dive / Blue Dream — B2B Clients',
            'آي دايف (I-Dive) — عميل تجاري B2B',
            'DIVE_CENTER_B2B',
            'I-Dive Desk',
            'Monthly B2B Receivable Invoice',
            'I DIVE,I-DIVE,AR_I_DIVE,BLUE DREAM,AR_BLUE_DREAM',
            'B2B dive club client — receivable account owed to Sea College.',
        ],
        [
            'AR_DISCOVERY',
            'Discovery Tours & Diving — B2B Clients',
            'ديسكفري للسياحة والغوص — عميل تجاري B2B',
            'TOUR_OPERATOR_DMC',
            'Discovery Ops',
            'Monthly B2B Receivable Invoice',
            'DISCOVERY,AR_DISCOVERY,ديسكفري',
            'B2B tour operator — Sea College executes trips and collects receivable invoices.',
        ],
        [
            'AR_SHARM_DIVER',
            'Sharm Diver / Jaz Consolidated (B2B)',
            'شرم دايفر / جاز — عميل تجاري B2B',
            'HOTEL_DESK_B2B',
            'Jaz / Sharm Diver Desk',
            'Monthly B2B Receivable Statement',
            'SHARM DIVER,AR_SHARM_DIVER,شرم دايفر,JAZ- BEACH,JAZ BEACH,JAZ,AR_JAZ,جاز,AR_جاز',
            'Hotel & dive desk B2B receivable client.',
        ],
        [
            'AR_SINA_DIVE_CLUB',
            'Sina Dive Club — B2B Clients',
            'سينا دايف كلوب — عميل تجاري B2B',
            'DIVE_CENTER_B2B',
            'Sina Dive Ops',
            'Monthly B2B Receivable Invoice',
            'SINA DIVE CLUB,AR_SINA_DIVE_CLUB,سينا دايف',
            'B2B external dive club whose trips are executed by Sea College.',
        ],
        [
            'AR_ELIZABITH',
            'Elizabith (Polish Agency B2B)',
            'إليزابيث (شركة سياحة بولندية B2B)',
            'TOUR_OPERATOR_DMC',
            'Elizabith',
            'Weekly / Monthly B2B Receivable Invoice',
            'ELIZABITH,AR_ELIZABITH,ELIZABITH - POLISH',
            'Polish B2B agency — Sea College executes trips and collects receivable invoices.',
        ],
        [
            'AR_C_MOKHTAR',
            'Capt. Mokhtar — B2B Clients',
            'كابتن مختار — عميل تجاري B2B',
            'B2B_OPERATOR_PARTNER',
            'Capt. Mokhtar',
            'Weekly / Monthly B2B Receivable Invoice',
            'C.MOKHTAR,C .MOKHTAR-CYRENE,AR_C_MOKHTAR,كابتن مختار',
            'Independent dive/boat business operator whose guests are executed by Sea College.',
        ],
        [
            'AR_NTS',
            'NTS Tours (B2B)',
            'شركة NTS للسياحة (عميل B2B)',
            'TOUR_OPERATOR_DMC',
            'NTS Reservations',
            'Monthly B2B Receivable Invoice',
            'NTS,AR_NTS,OS-NTS',
            'Tour operator B2B receivable account.',
        ],
        [
            'AR_ODEON',
            'Odeon Tours (OS-ODEON B2B)',
            'أوديون تورز للسياحة (OS-ODEON B2B)',
            'TOUR_OPERATOR_DMC',
            'Odeon Excursions Desk',
            'Monthly B2B Receivable Invoice',
            'OS-ODEON,ODEON,AR_ODEON,اوديون',
            'Tour operator B2B receivable account.',
        ],
        [
            'AR_JOIN_UP',
            'Join Up! Tours (OS-JOIN UP B2B)',
            'جوين أب للسياحة (OS-JOIN UP B2B)',
            'TOUR_OPERATOR_DMC',
            'Join Up Sharm Ops',
            'Monthly B2B Receivable Invoice',
            'OS-JOIN UP,JOIN UP,AR_JOIN_UP',
            'Tour operator B2B receivable account.',
        ],
        [
            'AR_TRAVCO',
            'Travco Tours B2B Excursions',
            'ترافكو للسياحة — عميل تجاري B2B',
            'TOUR_OPERATOR_DMC',
            'Travco Sharm Desk',
            'Monthly B2B Receivable Invoice',
            'OS-TRAVCO,TRAVCO,AR_TRAVCO,ترافكو',
            'Tour operator B2B receivable account.',
        ],
        [
            'AR_FLASH_TOUR',
            'Flash Tour (OS-FLASH B2B)',
            'فلاش تور للسياحة (OS-FLASH B2B)',
            'TOUR_OPERATOR_DMC',
            'Flash Tour Ops',
            'Monthly B2B Receivable Invoice',
            'OS-FLASH,FLASH TOUR,FLASH,AR_FLASH_TOUR',
            'Tour operator B2B receivable account.',
        ],
    ];

    $ins = $pdo->prepare(
        "INSERT OR IGNORE INTO b2b_clients_directory
         (client_code, name_en, name_ar, business_type, contact_person, payment_terms, aliases_csv, notes, is_active, updated_by, updated_at)
         VALUES (?,?,?,?,?,?,?,?, 1, 'SYSTEM', ?)"
    );
    $updAliases = $pdo->prepare(
        "UPDATE b2b_clients_directory SET aliases_csv = ? WHERE client_code = ? AND updated_by = 'SYSTEM' AND aliases_csv != ?"
    );
    foreach ($seeds as $s) {
        $ins->execute([...$s, $now]);
        $updAliases->execute([$s[6], $s[0], $s[6]]);
    }

    // Also ensure every audited `open_balances_monthly` RECEIVABLE_ASSET (non-staff) exists in `b2b_clients_directory`
    $obRows = $pdo->query(
        "SELECT party_code, party_name_en, party_name_ar, orig_currency_note
         FROM open_balances_monthly
         WHERE period_month = '2026-10' AND side = 'RECEIVABLE_ASSET' AND category != 'STAFF_ADVANCE'
         ORDER BY sort_order ASC"
    )->fetchAll();
    $updCleanNames = $pdo->prepare(
        "UPDATE b2b_clients_directory
         SET name_en = ?, name_ar = ?, contact_person = ?, aliases_csv = ?
         WHERE client_code = ? AND updated_by = 'SYSTEM' AND (name_en != ? OR name_ar != ?)"
    );
    foreach ($obRows as $ob) {
        $pCode = trim((string) ($ob['party_code'] ?? ''));
        if ($pCode === '') {
            continue;
        }
        $rawEn   = trim((string) ($ob['party_name_en'] ?: $pCode));
        $rawAr   = trim((string) ($ob['party_name_ar'] ?: $rawEn));
        $cleanEn = sc_erp_clean_b2b_client_display_name($rawEn, $pCode);
        $cleanAr = sc_erp_clean_b2b_client_display_name($rawAr, $cleanEn);
        $extraAl = $pCode === 'AR_EDWARD' ? ',AR_EDY,EDY' : '';
        $alParts = array_unique(array_filter([
            strtoupper($pCode),
            strtoupper($cleanEn),
            strtoupper($rawEn),
            strtoupper($cleanAr),
            strtoupper($rawAr),
        ]));
        $alCsv = implode(',', $alParts) . strtoupper($extraAl);
        $ins->execute([
            $pCode,
            $cleanEn,
            $cleanAr,
            'B2B_OPERATOR_PARTNER',
            $cleanEn,
            'Weekly / Monthly B2B Receivable Statement',
            $alCsv,
            (string) ($ob['orig_currency_note'] ?? 'Audited AR Client Sub-Ledger'),
            $now,
        ]);
        $updCleanNames->execute([$cleanEn, $cleanAr, $cleanEn, $alCsv, $pCode, $cleanEn, $cleanAr]);
    }
}

/**
 * Strip accounting ledger suffixes (e.g. `(Credit Balance)`, `(Through Oct 2026)`, `— B2B Clients`) from a B2B client display name.
 */
function sc_erp_clean_b2b_client_display_name(string $rawName, string $fallback = ''): string
{
    $s = trim($rawName);
    if ($s === '') {
        $s = trim($fallback);
    }
    if ($s === '') {
        return '';
    }
    $s = (string) preg_replace('/\s*\((?:credit\s+balance|debit\s+balance|open\s+balance|through\s+[^)]+|b2b(?:\s+clients?)?)\)\s*/iu', ' ', $s);
    $s = (string) preg_replace('/\s*(?:—|–|-)\s*(?:b2b\s+clients?|حتى\s+اكتوبر|اكتوبر|عميل\s+تجاري(?:\s*b2b)?)\s*$/iu', '', $s);
    $s = (string) preg_replace('/\s{2,}/u', ' ', $s);
    $s = trim($s, " \t\n\r\0\x0B—–-");
    return $s !== '' ? $s : trim($rawName);
}

/**
 * Resolve any B2B client code or alias (e.g. `DARWISH`, `DARWEISH`, `AR_DARWEISH`, `درويش`, `PA_م_درويش`, `AR_SH_G_AYMAN`, `OS-ODEON`)
 * to its canonical `b2b_clients_directory` row (or historical `counterparties` `AGENCY_AR` row).
 */
function sc_erp_resolve_b2b_client(PDO $pdo, string $rawToken): ?array
{
    sc_erp_ensure_v316_schema($pdo);
    $trimRaw = trim($rawToken);
    $tok = mb_strtoupper($trimRaw, 'UTF-8');
    if ($tok === '' || $tok === 'NONE' || $tok === 'DIRECT' || $tok === 'CENTER') {
        return null;
    }

    $st = $pdo->prepare(
        'SELECT * FROM b2b_clients_directory WHERE UPPER(client_code) = UPPER(?) OR UPPER(name_en) = UPPER(?) OR name_ar = ? LIMIT 1'
    );
    $st->execute([$trimRaw, $trimRaw, $trimRaw]);
    $direct = $st->fetch();
    if ($direct) {
        return $direct;
    }

    $all = $pdo->query('SELECT * FROM b2b_clients_directory WHERE is_active = 1 ORDER BY client_code ASC')->fetchAll();
    foreach ($all as $row) {
        $aliases = array_filter(array_map(
            static fn(string $x): string => mb_strtoupper(trim($x), 'UTF-8'),
            explode(',', (string) ($row['aliases_csv'] ?? ''))
        ));
        if (in_array($tok, $aliases, true)) {
            return $row;
        }
    }

    // Fallback to historical `counterparties` `AR_*` / `AGENCY_AR` sub-ledger accounts (e.g. AR_PALMA_TOURS, AR_SAMAHA, AR_SPEED, AR_كريزى)
    try {
        $cpSt = $pdo->prepare(
            "SELECT * FROM counterparties
             WHERE (code = ? OR LOWER(code) = LOWER(?) OR name_ar = ? OR LOWER(name_en) = LOWER(?))
               AND (code LIKE 'AR_%' OR UPPER(party_type) LIKE '%AR%' OR UPPER(party_type) LIKE '%CLIENT%' OR UPPER(party_type) LIKE '%AGENCY%')
             LIMIT 1"
        );
        $cpSt->execute([$trimRaw, $trimRaw, $trimRaw, $trimRaw]);
        $cp = $cpSt->fetch();
        if ($cp) {
            $cCode = (string) $cp['code'];
            $cEn   = (string) ($cp['name_en'] ?: $cCode);
            $cAr   = (string) ($cp['name_ar'] ?: $cEn);
            return [
                'client_code'           => $cCode,
                'name_en'               => $cEn,
                'name_ar'               => $cAr,
                'business_type'         => 'B2B_OPERATOR_PARTNER',
                'contact_person'        => $cEn,
                'phone'                 => '',
                'whatsapp'              => '',
                'settlement_currency'   => 'EGP',
                'payment_terms'         => 'Audited B2B Sub-Ledger Account',
                'aliases_csv'           => $cCode . ',' . $cEn . ',' . $cAr,
                'notes'                 => 'Historical GL Sub-Ledger (' . (string) ($cp['source_file'] ?? 'counterparties') . ')',
                'is_active'             => 1,
                '_from_counterparties'  => true,
                '_cp_debit_egp'         => (float) ($cp['total_debit_egp'] ?? 0.0),
                '_cp_credit_egp'        => (float) ($cp['total_credit_egp'] ?? 0.0),
                '_cp_balance_egp'       => (float) ($cp['current_balance_egp'] ?? 0.0),
            ];
        }
    } catch (Throwable $e) {}

    return null;
}

/**
 * Build SQL WHERE predicate & parameter array matching all `reservations_fact` rows executed for a B2B client.
 *
 * @return array{0:string, 1:list<string>}
 */
function sc_erp_b2b_client_reservations_predicate(array $b2bRow): array
{
    $code = strtoupper(trim((string) ($b2bRow['client_code'] ?? '')));
    $tokens = [$code];
    if (!empty($b2bRow['name_en'])) {
        $tokens[] = mb_strtoupper(trim((string) $b2bRow['name_en']), 'UTF-8');
    }
    if (!empty($b2bRow['name_ar'])) {
        $tokens[] = mb_strtoupper(trim((string) $b2bRow['name_ar']), 'UTF-8');
    }
    foreach (explode(',', (string) ($b2bRow['aliases_csv'] ?? '')) as $al) {
        $alClean = mb_strtoupper(trim($al), 'UTF-8');
        if ($alClean !== '' && !str_starts_with($alClean, 'تحصيلات ')) {
            $tokens[] = $alClean;
        }
    }
    $tokens = array_values(array_unique(array_filter($tokens)));
    $ph = implode(',', array_fill(0, count($tokens), '?'));
    $sql = "(UPPER(TRIM(ar_client_code)) IN ({$ph}) OR UPPER(TRIM(client_agency)) IN ({$ph}) OR (seller_type = 'B2B_AGENCY' AND UPPER(TRIM(sales_rep)) IN ({$ph})))";
    return [$sql, array_merge($tokens, $tokens, $tokens)];
}

/**
 * Quick-add a new B2B Business Client (`عميل تجاري / شركة B2B ننفذ لها الرحلات ونحصل منها الفواتير`).
 */
function sc_erp_quick_add_b2b_client(PDO $pdo, array $in, array $actor): array
{
    sc_erp_ensure_v316_schema($pdo);
    $nameEn = trim((string) ($in['name_en'] ?? ($in['name'] ?? '')));
    $nameAr = trim((string) ($in['name_ar'] ?? ''));
    if ($nameEn === '' && $nameAr === '') {
        throw new InvalidArgumentException('Please enter the B2B Business Client / Company name');
    }
    if ($nameEn === '') {
        $nameEn = $nameAr;
    }
    if ($nameAr === '') {
        $nameAr = $nameEn;
    }

    $existing = sc_erp_resolve_b2b_client($pdo, $nameEn) ?: sc_erp_resolve_b2b_client($pdo, $nameAr);
    if ($existing) {
        return $existing;
    }

    $slug = strtoupper((string) preg_replace('/[^A-Z0-9]+/', '_', strtoupper($nameEn)));
    $slug = trim($slug, '_');
    if ($slug === '') {
        $slug = 'B2B_' . random_int(100, 999);
    }
    $code = str_starts_with($slug, 'AR_') ? substr($slug, 0, 28) : ('AR_' . substr($slug, 0, 24));
    $chk = $pdo->prepare('SELECT COUNT(*) FROM b2b_clients_directory WHERE UPPER(client_code) = UPPER(?)');
    $chk->execute([$code]);
    if ((int) $chk->fetchColumn() > 0) {
        $code .= '_' . random_int(10, 99);
    }

    $bType   = strtoupper(trim((string) ($in['business_type'] ?? 'B2B_OPERATOR_PARTNER')));
    if (!in_array($bType, ['B2B_OPERATOR_PARTNER', 'DIVE_CENTER_B2B', 'TOUR_OPERATOR_DMC', 'HOTEL_DESK_B2B'], true)) {
        $bType = 'B2B_OPERATOR_PARTNER';
    }
    $contact = trim((string) ($in['contact_person'] ?? $nameEn));
    $phone   = trim((string) ($in['phone'] ?? ''));
    $wa      = trim((string) ($in['whatsapp'] ?? $phone));
    $curr    = strtoupper(trim((string) ($in['settlement_currency'] ?? 'EGP')));
    if (!in_array($curr, ['EGP', 'EUR', 'USD', 'GBP'], true)) {
        $curr = 'EGP';
    }
    $terms   = trim((string) ($in['payment_terms'] ?? 'Weekly / Monthly B2B Receivable Invoice (Sea College Collects)'));
    $notes   = trim((string) ($in['notes'] ?? 'B2B Business Client — Sea College executes trips and collects receivable invoice'));
    $aliases = strtoupper($code . ',' . $nameEn . ',' . $nameAr . ',OS-' . strtoupper($nameEn));
    $now     = gmdate('Y-m-d H:i:s');
    $actorUn = (string) ($actor['username'] ?? 'STAFF');

    $pdo->prepare(
        "INSERT INTO b2b_clients_directory
         (client_code, name_en, name_ar, business_type, contact_person, phone, whatsapp, settlement_currency, payment_terms, aliases_csv, notes, is_active, updated_by, updated_at)
         VALUES (?,?,?,?,?,?,?,?,?,?,?, 1, ?, ?)"
    )->execute([$code, $nameEn, $nameAr, $bType, $contact, $phone, $wa, $curr, $terms, $aliases, $notes, $actorUn, $now]);

    $st = $pdo->prepare('SELECT * FROM b2b_clients_directory WHERE client_code = ? LIMIT 1');
    $st->execute([$code]);
    return $st->fetch() ?: ['client_code' => $code, 'name_en' => $nameEn, 'name_ar' => $nameAr];
}

/**
 * Return enriched B2B Business Clients directory for dropdowns, B2B Invoices modal, and Accounts Hub.
 *
 * @return list<array<string,mixed>>
 */
function sc_erp_get_b2b_clients_directory(PDO $pdo): array
{
    sc_erp_ensure_v316_schema($pdo);
    $rows = $pdo->query('SELECT * FROM b2b_clients_directory WHERE is_active = 1 ORDER BY CASE WHEN client_code = \'AR_DARWISH\' THEN 0 WHEN client_code = \'AR_SHARM_GATE\' THEN 1 WHEN client_code = \'AR_RED_SEA_MARINE\' THEN 2 ELSE 3 END, name_en ASC')->fetchAll();

    // Load live installments collected per `CLIENT_AR`
    $paidMap = [];
    try {
        $txRows = $pdo->query(
            "SELECT UPPER(entity_code) AS ecode, ROUND(SUM(amount_egp), 2) AS paid_egp, COUNT(*) AS cnt
             FROM financial_party_transactions
             WHERE entity_type = 'CLIENT_AR' AND tx_kind NOT IN ('INVOICE_CHARGE','DEBIT_ADJUSTMENT')
             GROUP BY UPPER(entity_code)"
        )->fetchAll();
        foreach ($txRows as $tr) {
            $paidMap[(string) $tr['ecode']] = [
                'paid_egp' => (float) ($tr['paid_egp'] ?? 0.0),
                'cnt'      => (int) ($tr['cnt'] ?? 0),
            ];
        }
    } catch (Throwable $e) {}

    $out = [];
    foreach ($rows as $r) {
        $code = (string) $r['client_code'];
        [$predSql, $predParams] = sc_erp_b2b_client_reservations_predicate($r);
        $st = $pdo->prepare(
            "SELECT COUNT(*) AS vouchers_count,
                    COALESCE(SUM(total_pax), 0) AS total_pax,
                    ROUND(COALESCE(SUM(CASE WHEN booked_total_egp > 0 THEN booked_total_egp ELSE estimated_revenue_egp END), 0), 2) AS billed_egp,
                    ROUND(COALESCE(SUM(b2b_direct_collected_egp), 0), 2) AS direct_cash_egp
             FROM reservations_fact
             WHERE booking_state != 'CANCELLED' AND {$predSql}"
        );
        $st->execute($predParams);
        $agg = $st->fetch() ?: [];
        $txInfo = $paidMap[strtoupper($code)] ?? ['paid_egp' => 0.0, 'cnt' => 0];

        $cleanEn = sc_erp_clean_b2b_client_display_name((string) ($r['name_en'] ?? ''), $code);
        $cleanAr = sc_erp_clean_b2b_client_display_name((string) ($r['name_ar'] ?? ''), $cleanEn);

        $out[] = array_merge($r, [
            'name_en'                  => $cleanEn,
            'name_ar'                  => $cleanAr,
            'display_name_en'          => $cleanEn,
            'display_name_ar'          => $cleanAr,
            'vouchers_count'           => (int) ($agg['vouchers_count'] ?? 0),
            'total_pax'                => (int) ($agg['total_pax'] ?? 0),
            'total_executed_billed_egp'=> round((float) ($agg['billed_egp'] ?? 0.0), 2),
            'direct_guest_cash_egp'    => round((float) ($agg['direct_cash_egp'] ?? 0.0), 2),
            'live_collections_egp'     => round((float) $txInfo['paid_egp'], 2),
            'live_collections_count'   => (int) $txInfo['cnt'],
            'direction'                => 'RECEIVABLE_FROM_CLIENT',
            'direction_label_en'       => 'We Issue Invoice & Collect Money FROM B2B Client (AR)',
            'direction_label_ar'       => 'نُصدر له فاتورة ونحصل منه الأموال لصالح سي كولاج (عميل تجاري مدين AR)',
        ]);
    }
    return $out;
}

/**
 * Build Official Period Receivable Invoice for a B2B Business Client (`فاتورة مطالبة وتحصيل عميل تجاري B2B عن الفترة`).
 * Formula:
 *   Gross Executed Trips Billed TO B2B Client
 * - Direct Guest Cash / Extras Already Collected on Boat/Jetty
 * - Collections / Installments Paid by B2B Client into Treasury Safe / Bank
 * = Net Receivable Invoice Due TO Sea College (We Collect Money!)
 */
function sc_erp_build_b2b_client_period_invoice(
    PDO $pdo,
    string $clientCode,
    string $month = 'ALL',
    string $dateFrom = '',
    string $dateTo = ''
): array {
    sc_erp_ensure_v316_schema($pdo);
    $client = sc_erp_resolve_b2b_client($pdo, $clientCode);
    if (!$client) {
        $all = sc_erp_get_b2b_clients_directory($pdo);
        $client = $all[0] ?? null;
    }
    if (!$client) {
        throw new InvalidArgumentException("B2B Business Client '{$clientCode}' not found");
    }

    $canonCode = (string) $client['client_code'];
    $moClean   = strtoupper(trim($month));
    $dfClean   = preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($dateFrom)) ? trim($dateFrom) : '';
    $dtClean   = preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($dateTo)) ? trim($dateTo) : '';
    if ($dfClean !== '' && $dtClean !== '' && $dfClean > $dtClean) {
        [$dfClean, $dtClean] = [$dtClean, $dfClean];
    }

    [$predSql, $predParams] = sc_erp_b2b_client_reservations_predicate($client);
    $where = ["booking_state != 'CANCELLED'", $predSql];
    $params = $predParams;

    if ($dfClean !== '' || $dtClean !== '') {
        if ($dfClean !== '') {
            $where[] = 'trip_date >= ?';
            $params[] = $dfClean;
        }
        if ($dtClean !== '') {
            $where[] = 'trip_date <= ?';
            $params[] = $dtClean;
        }
        $moClean = 'CUSTOM';
    } elseif ($moClean !== '' && $moClean !== 'ALL' && preg_match('/^\d{4}-\d{2}$/', $moClean)) {
        $where[] = 'substr(trip_date, 1, 7) = ?';
        $params[] = $moClean;
    } else {
        $moClean = 'ALL';
    }

    $sql = 'SELECT id, voucher_no, trip_date, hotel_name, room_no, divers_names, nationality, pickup_time,
                   trip_name, adults, children, infants, total_pax, snork_pax, intro1_pax, intro2_pax, dives_pax,
                   executor, sales_rep, client_agency, ar_client_code,
                   booked_total_egp, estimated_revenue_egp, desk_paid_egp, deposit_egp_equiv, rest_egp_equiv,
                   b2b_direct_collected_egp, deposit_payment_method, rest_collector_method
            FROM reservations_fact
            WHERE ' . implode(' AND ', $where) . '
            ORDER BY trip_date DESC, id DESC';
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $rawRows = $st->fetchAll();

    $invoiceLines = [];
    $grossExecutedEgp = 0.0;
    $directGuestCashEgp = 0.0;
    $totalPax = 0;
    $tripBreakdown = [];

    foreach ($rawRows as $r) {
        $grossLine = round((float) (($r['booked_total_egp'] ?? 0) > 0 ? $r['booked_total_egp'] : ($r['estimated_revenue_egp'] ?? 0)), 2);
        // Direct cash collected on boat/jetty by Sea College from the B2B guest (reduces what the B2B company still owes us)
        $directCol = round((float) ($r['b2b_direct_collected_egp'] ?? 0.0), 2);
        if ($directCol <= 0.0 && in_array(strtoupper((string) ($r['deposit_payment_method'] ?? '')), ['SAFE_JETTY', 'SAFE_CYRENE', 'VISA_POS', 'INSTAPAY'], true)) {
            $directCol = round((float) ($r['deposit_egp_equiv'] ?? 0.0), 2);
        }
        if ($directCol > $grossLine) {
            $directCol = $grossLine;
        }
        $netLineReceivable = round(max(0.0, $grossLine - $directCol), 2);

        $grossExecutedEgp   += $grossLine;
        $directGuestCashEgp += $directCol;
        $pax = (int) ($r['total_pax'] ?? ((int) $r['adults'] + (int) $r['children'] + (int) $r['infants']));
        $totalPax += $pax;

        $tKey = trim((string) ($r['trip_name'] ?: 'Marine / Diving Program'));
        if (!isset($tripBreakdown[$tKey])) {
            $tripBreakdown[$tKey] = ['trip_name' => $tKey, 'vouchers' => 0, 'pax' => 0, 'billed_egp' => 0.0];
        }
        $tripBreakdown[$tKey]['vouchers']++;
        $tripBreakdown[$tKey]['pax'] += $pax;
        $tripBreakdown[$tKey]['billed_egp'] = round($tripBreakdown[$tKey]['billed_egp'] + $grossLine, 2);

        $invoiceLines[] = [
            'id'                        => (int) $r['id'],
            'trip_date'                 => (string) $r['trip_date'],
            'voucher_no'                => (string) $r['voucher_no'],
            'guest_name'                => trim((string) ($r['divers_names'] ?: ($r['room_no'] ?: 'B2B Guest'))),
            'hotel_name'                => (string) ($r['hotel_name'] ?: '—'),
            'room_no'                   => (string) ($r['room_no'] ?: '—'),
            'nationality'               => (string) ($r['nationality'] ?: '—'),
            'trip_name'                 => $tKey,
            'adults'                    => (int) $r['adults'],
            'children'                  => (int) $r['children'],
            'infants'                   => (int) $r['infants'],
            'total_pax'                 => $pax,
            'snork_pax'                 => (int) ($r['snork_pax'] ?? 0),
            'intro1_pax'                => (int) ($r['intro1_pax'] ?? 0),
            'intro2_pax'                => (int) ($r['intro2_pax'] ?? 0),
            'dives_pax'                 => (int) ($r['dives_pax'] ?? 0),
            'executor'                  => (string) ($r['executor'] ?: 'SEA COLLEGE'),
            'gross_b2b_billed_egp'      => $grossLine,
            'direct_guest_collected_egp'=> $directCol,
            'net_client_receivable_egp' => $netLineReceivable,
        ];
    }

    // Load Collections / Installments received FROM this B2B Client into Sea College Treasury / Bank
    $collections = [];
    $collectionsPeriodEgp = 0.0;

    // 1) Check audited P&L CASH_REV collection lines for Darwish / Sharm Gate / Red Sea Marine across matching months
    $pnlMatchNames = match (strtoupper($canonCode)) {
        'AR_DARWISH'        => ['تحصيلات درويش'],
        'AR_SHARM_GATE'     => ['تحصيلات شرم جيت ايمن'],
        'AR_RED_SEA_MARINE' => ['تحصيلات رد سى مارين'],
        default             => [],
    };
    if ($pnlMatchNames) {
        $phPnl = implode(',', array_fill(0, count($pnlMatchNames), '?'));
        $pnlWhere = ["TRIM(line_name_ar) IN ({$phPnl})", "section_type LIKE '%REV%'", 'amount_egp > 0'];
        $pnlParams = $pnlMatchNames;
        if ($moClean !== 'ALL' && $moClean !== 'CUSTOM') {
            $pnlWhere[] = 'period_month = ?';
            $pnlParams[] = $moClean;
        } elseif ($moClean === 'CUSTOM') {
            if ($dfClean !== '') {
                $pnlWhere[] = 'period_month >= ?';
                $pnlParams[] = substr($dfClean, 0, 7);
            }
            if ($dtClean !== '') {
                $pnlWhere[] = 'period_month <= ?';
                $pnlParams[] = substr($dtClean, 0, 7);
            }
        }
        $pSt = $pdo->prepare('SELECT period_month, branch_code, line_name_ar, line_name_en, amount_egp FROM pnl_monthly_lines WHERE ' . implode(' AND ', $pnlWhere) . ' ORDER BY period_month DESC, id DESC');
        $pSt->execute($pnlParams);
        foreach ($pSt->fetchAll() as $pr) {
            $amt = round((float) $pr['amount_egp'], 2);
            $pMo = (string) ($pr['period_month'] ?: '2026-10');
            $collectionsPeriodEgp += $amt;
            $collections[] = [
                'tx_date'        => $pMo . '-28',
                'receipt_no'     => 'AUD-' . str_replace('-', '', $pMo) . '-' . $pr['branch_code'],
                'payment_method' => in_array((string) $pr['branch_code'], ['JETTY', 'TRAVCO_JETTY'], true) ? 'SAFE_JETTY' : 'SAFE_CYRENE',
                'orig_amount'    => $amt,
                'orig_currency'  => 'EGP',
                'amount_egp'     => $amt,
                'description_ar' => "تحصيل فعلي معتمد بشيت أرباح وخسائر ({$pMo}): " . $pr['line_name_ar'],
                'description_en' => "Audited P&L Cash Collection ({$pMo}): " . ($pr['line_name_en'] ?: $pr['line_name_ar']),
            ];
        }
    }

    // 2) Live recorded collections in `financial_party_transactions` (`entity_type = 'CLIENT_AR'`)
    $txWhere = ["entity_type = 'CLIENT_AR'", 'UPPER(entity_code) = UPPER(?)'];
    $txParams = [$canonCode];
    if ($dfClean !== '') {
        $txWhere[] = 'tx_date >= ?';
        $txParams[] = $dfClean;
    }
    if ($dtClean !== '') {
        $txWhere[] = 'tx_date <= ?';
        $txParams[] = $dtClean;
    }
    if ($moClean !== 'ALL' && $moClean !== 'CUSTOM') {
        $txWhere[] = 'substr(tx_date, 1, 7) = ?';
        $txParams[] = $moClean;
    }
    try {
        $txSt = $pdo->prepare('SELECT * FROM financial_party_transactions WHERE ' . implode(' AND ', $txWhere) . ' ORDER BY tx_date DESC, id DESC');
        $txSt->execute($txParams);
        foreach ($txSt->fetchAll() as $tr) {
            $kind = strtoupper((string) ($tr['tx_kind'] ?? 'INSTALLMENT'));
            if (in_array($kind, ['INVOICE_CHARGE', 'DEBIT_ADJUSTMENT'], true)) {
                $amt = round((float) $tr['amount_egp'], 2);
                $grossExecutedEgp += $amt;
                continue;
            }
            $amt = round((float) $tr['amount_egp'], 2);
            $collectionsPeriodEgp += $amt;
            $collections[] = [
                'tx_date'        => (string) $tr['tx_date'],
                'receipt_no'     => (string) ($tr['voucher_or_receipt_no'] ?: ('COL-' . $tr['id'])),
                'payment_method' => (string) ($tr['payment_method'] ?: 'SAFE_JETTY'),
                'orig_amount'    => round((float) ($tr['orig_amount'] ?? $amt), 2),
                'orig_currency'  => (string) ($tr['orig_currency'] ?: 'EGP'),
                'amount_egp'     => $amt,
                'description_ar' => (string) ($tr['description_ar'] ?: $tr['description_en'] ?: 'تحصيل دفعة من العميل التجاري B2B'),
                'description_en' => (string) ($tr['description_en'] ?: $tr['description_ar'] ?: 'Collection received from B2B Client'),
            ];
        }
    } catch (Throwable $e) {}

    $grossExecutedEgp     = round($grossExecutedEgp, 2);
    $directGuestCashEgp   = round($directGuestCashEgp, 2);
    $netAfterDirectCash   = round(max(0.0, $grossExecutedEgp - $directGuestCashEgp), 2);
    $collectionsPeriodEgp = round($collectionsPeriodEgp, 2);
    $netReceivableDueEgp  = round($netAfterDirectCash - $collectionsPeriodEgp, 2);

    // Full cumulative dossier balance
    $dos = sc_erp_build_entity_financial_dossier($pdo, 'CLIENT_AR', $canonCode);
    $cumBal = $dos ? round((float) ($dos['summary']['final_balance_egp'] ?? $netReceivableDueEgp), 2) : $netReceivableDueEgp;

    usort($tripBreakdown, static fn(array $a, array $b): int => $b['billed_egp'] <=> $a['billed_egp']);
    $prdTag = $moClean === 'CUSTOM' ? ($dfClean . '_TO_' . $dtClean) : $moClean;
    $invNo  = 'B2B-AR-' . str_replace('AR_', '', strtoupper($canonCode)) . '-' . str_replace('-', '', $prdTag);

    $statusEn = $netReceivableDueEgp > 0.5
        ? 'RECEIVABLE DUE TO SEA COLLEGE — Collect Payment from B2B Client'
        : ($netReceivableDueEgp < -0.5 ? 'Credit / Advance Balance in B2B Client Favor' : 'Fully Collected & Settled (0 EGP Due)');
    $statusAr = $netReceivableDueEgp > 0.5
        ? 'مستحق التحصيل لصالح سي كولاج من العميل التجاري B2B (نأخذ منه الأموال)'
        : ($netReceivableDueEgp < -0.5 ? 'رصيد دفعة مقدمة لصالح العميل التجاري' : 'مسدد ومحصل بالكامل (0 ج.م)');

    return [
        'ok'                 => true,
        'invoice_no'         => $invNo,
        'invoice_direction'  => 'RECEIVABLE_AR_WE_COLLECT',
        'client'             => $client,
        'period'             => [
            'month'     => $moClean,
            'date_from' => $dfClean,
            'date_to'   => $dtClean,
        ],
        'summary'            => [
            'vouchers_count'                => count($invoiceLines),
            'total_pax'                     => $totalPax,
            'gross_executed_billed_egp'     => $grossExecutedEgp,
            'direct_guest_cash_deducted_egp'=> $directGuestCashEgp,
            'net_after_direct_cash_egp'     => $netAfterDirectCash,
            'collections_received_egp'      => $collectionsPeriodEgp,
            'collections_count'             => count($collections),
            'net_receivable_due_to_sc_egp'  => $netReceivableDueEgp,
            'cumulative_ledger_balance_egp' => $cumBal,
            'status_en'                     => $statusEn,
            'status_ar'                     => $statusAr,
        ],
        'trips_breakdown'    => array_values($tripBreakdown),
        'collections_ledger' => $collections,
        'invoice_lines'      => $invoiceLines,
    ];
}

/**
 * Build universal drill-down ledger payload when clicking ANY report card, schedule header, or row
 * in `Monthly Reports Pack` or `Accounting Workbook`.
 */
function sc_erp_build_report_schedule_ledger_detail(PDO $pdo, array $q): array
{
    sc_erp_ensure_v316_schema($pdo);
    $schedule = strtolower(trim((string) ($q['schedule'] ?? 'pnl')));
    $month    = preg_match('/^\d{4}-\d{2}$/', trim((string) ($q['month'] ?? ''))) ? trim((string) $q['month']) : '2026-10';
    $branch   = strtoupper(trim((string) ($q['branch'] ?? 'ALL')));
    $rowKey   = trim((string) ($q['row_key'] ?? ''));
    $dateKey  = preg_match('/^\d{4}-\d{2}-\d{2}$/', trim((string) ($q['date'] ?? ''))) ? trim((string) $q['date']) : '';
    $fx       = sc_erp_fx_rates($pdo);

    // -------------------------------------------------------------------------
    // 1. P&L LEDGER (`Cyrene P&L`, `Travco Jetty P&L`, `Consolidated P&L`)
    // -------------------------------------------------------------------------
    if ($schedule === 'pnl' || $schedule === 'schedule_3_5_pnl') {
        $pWhere = ['period_month = ?'];
        $pParams = [$month];
        if (in_array($branch, ['TRAVCO_JETTY', 'JETTY'], true)) {
            $pWhere[] = "branch_code IN ('JETTY', 'TRAVCO_JETTY')";
        } elseif (in_array($branch, ['CYRENE', 'JAZ', 'ELIMINATION'], true)) {
            $pWhere[] = 'branch_code = ?';
            $pParams[] = $branch;
        }
        if ($rowKey !== '' && $rowKey !== 'ALL') {
            if (ctype_digit($rowKey)) {
                $pWhere[] = 'id = ?';
                $pParams[] = (int) $rowKey;
            } else {
                $pWhere[] = '(TRIM(line_name_ar) = TRIM(?) OR UPPER(TRIM(line_name_en)) = UPPER(TRIM(?)) OR UPPER(TRIM(trip_or_cost_group)) = UPPER(TRIM(?)))';
                $pParams[] = $rowKey;
                $pParams[] = $rowKey;
                $pParams[] = $rowKey;
            }
        }
        $pSt = $pdo->prepare('SELECT * FROM pnl_monthly_lines WHERE ' . implode(' AND ', $pWhere) . ' ORDER BY branch_code ASC, id ASC');
        $pSt->execute($pParams);
        $pnlLines = $pSt->fetchAll();

        $focusLine = count($pnlLines) === 1 ? $pnlLines[0] : null;
        $linkedB2bCode = '';
        $vouchers = [];
        $expenses = [];

        if ($focusLine) {
            $lnAr = trim((string) ($focusLine['line_name_ar'] ?? ''));
            $lnEn = strtoupper(trim((string) ($focusLine['line_name_en'] ?? '')));
            $grp  = strtoupper(trim((string) ($focusLine['trip_or_cost_group'] ?? '')));
            $sec  = strtoupper(trim((string) ($focusLine['section_type'] ?? '')));
            $br   = strtoupper(trim((string) ($focusLine['branch_code'] ?? '')));

            // Detect linked B2B Business Client on B2B collection lines!
            if (str_contains($lnAr, 'درويش') || str_contains($lnEn, 'DARWISH')) {
                $linkedB2bCode = 'AR_DARWISH';
            } elseif (str_contains($lnAr, 'شرم جيت') || str_contains($lnEn, 'SHARM GATE')) {
                $linkedB2bCode = 'AR_SHARM_GATE';
            } elseif (str_contains($lnAr, 'رد س') || str_contains($lnEn, 'RED SEA MARINE')) {
                $linkedB2bCode = 'AR_RED_SEA_MARINE';
            } elseif (str_contains($lnEn, 'JAZ') || str_contains($lnAr, 'شرم دايفر')) {
                $linkedB2bCode = 'AR_SHARM_DIVER';
            } elseif (str_contains($lnEn, 'MOKHTAR') || str_contains($lnAr, 'مختار')) {
                $linkedB2bCode = 'AR_C_MOKHTAR';
            } elseif ($lnEn === 'EDY' || str_contains($lnEn, 'EDWARD')) {
                $linkedB2bCode = 'AR_EDWARD';
            }

            if ($linkedB2bCode !== '') {
                $b2bRow = sc_erp_resolve_b2b_client($pdo, $linkedB2bCode);
                if ($b2bRow) {
                    [$bSql, $bParams] = sc_erp_b2b_client_reservations_predicate($b2bRow);
                    $vSt = $pdo->prepare("SELECT trip_date, voucher_no, hotel_name, trip_name, divers_names, total_pax, executor, sales_rep, ROUND(CASE WHEN booked_total_egp > 0 THEN booked_total_egp ELSE estimated_revenue_egp END, 2) AS amount_egp, rest_egp_equiv FROM reservations_fact WHERE booking_state != 'CANCELLED' AND substr(trip_date,1,7) = ? AND {$bSql} ORDER BY trip_date DESC, id DESC LIMIT 250");
                    $vSt->execute(array_merge([$month], $bParams));
                    $vouchers = $vSt->fetchAll();
                }
            } elseif (str_contains($sec, 'REV')) {
                // Match reservations by trip category / keywords
                $kwSql = '1=1';
                $kwParams = [$month];
                if (str_contains($lnAr, 'سفارى') || $grp === 'DESERT_SAFARI') {
                    $kwSql = "(UPPER(trip_name) LIKE '%SAFARI%' OR UPPER(trip_name) LIKE '%QUAD%' OR UPPER(trip_name) LIKE '%BUGGY%' OR UPPER(trip_name) LIKE '%CAMEL%' OR UPPER(section_banner) LIKE '%SAFARI%')";
                } elseif (str_contains($lnAr, 'سنوركل') && !str_contains($lnAr, 'بيتش')) {
                    $kwSql = "(snork_pax > 0 OR UPPER(trip_name) LIKE '%SNORK%' OR UPPER(trip_name) LIKE '%TIRAN%' OR UPPER(trip_name) LIKE '%RAS MOH%')";
                } elseif (str_contains($lnAr, 'انترو')) {
                    $kwSql = "(intro1_pax > 0 OR intro2_pax > 0 OR UPPER(trip_name) LIKE '%INTRO%')";
                } elseif (str_contains($lnAr, 'غطس')) {
                    $kwSql = "(dives_pax > 0 OR UPPER(trip_name) LIKE '%DIVE%' OR UPPER(trip_name) LIKE '%DIVING%')";
                } elseif (str_contains($lnAr, 'كورسات')) {
                    $kwSql = "(UPPER(trip_name) LIKE '%OPEN WATER%' OR UPPER(trip_name) LIKE '%COURSE%' OR UPPER(trip_name) LIKE '%PADI%' OR UPPER(trip_name) LIKE '%AOWD%')";
                } elseif (str_contains($lnAr, 'راس محمد باص') || $grp === 'RAS_MOHAMED_BUS') {
                    $kwSql = "(UPPER(trip_name) LIKE '%BUS%' AND UPPER(trip_name) LIKE '%RAS%')";
                } elseif (str_contains($lnAr, 'القاهره') || $grp === 'CAIRO_EXCURSION') {
                    $kwSql = "(UPPER(trip_name) LIKE '%CAIRO%' OR UPPER(trip_name) LIKE '%LUXOR%')";
                } elseif (str_contains($lnAr, 'دهب') || str_contains($lnAr, 'كانيون') || $grp === 'DAHAB_CANYON') {
                    $kwSql = "(UPPER(trip_name) LIKE '%DAHAB%' OR UPPER(trip_name) LIKE '%CANYON%' OR UPPER(trip_name) LIKE '%BLUE HOLE%')";
                } elseif (str_contains($lnAr, 'كاترين') || $grp === 'ST_CATHERINE_EXCURSION') {
                    $kwSql = "(UPPER(trip_name) LIKE '%CATHERINE%' OR UPPER(trip_name) LIKE '%MOSES%')";
                } elseif (str_contains($lnAr, 'دولفين') || $grp === 'DOLPHIN_SHOW') {
                    $kwSql = "UPPER(trip_name) LIKE '%DOLPHIN%'";
                } elseif (str_contains($lnAr, 'غواصه') || $grp === 'SUBMARINE_GLASSBOAT') {
                    $kwSql = "(UPPER(trip_name) LIKE '%SUBMARINE%' OR UPPER(trip_name) LIKE '%SEASCOPE%' OR UPPER(trip_name) LIKE '%ROYAL%')";
                } elseif (str_contains($lnAr, 'براشوت') || str_contains($lnAr, 'اسبيد') || str_contains($lnAr, 'سرف')) {
                    $kwSql = "(UPPER(trip_name) LIKE '%PARA%' OR UPPER(trip_name) LIKE '%GLASS%' OR UPPER(trip_name) LIKE '%SPEED%' OR UPPER(trip_name) LIKE '%BANANA%' OR UPPER(section_banner) LIKE '%WATER%')";
                } elseif (str_contains($lnAr, 'اون لاين') || str_contains($lnEn, 'ONLINE')) {
                    $kwSql = "(seller_type = 'ONLINE_DIRECT' OR UPPER(sales_rep) IN ('ONLINE','WEBSITE'))";
                } elseif (str_contains($lnAr, 'مراكب خارجيه')) {
                    $kwSql = "(UPPER(section_banner) LIKE '%PRIV%' OR UPPER(section_banner) LIKE '%BOAT%' OR UPPER(trip_name) LIKE '%PRIVATE%' OR UPPER(trip_name) LIKE '%YACHT%')";
                }
                $vSt = $pdo->prepare("SELECT trip_date, voucher_no, hotel_name, trip_name, divers_names, total_pax, executor, sales_rep, ROUND(CASE WHEN booked_total_egp > 0 THEN booked_total_egp ELSE estimated_revenue_egp END, 2) AS amount_egp, rest_egp_equiv FROM reservations_fact WHERE booking_state != 'CANCELLED' AND substr(trip_date,1,7) = ? AND {$kwSql} ORDER BY trip_date DESC, id DESC LIMIT 200");
                $vSt->execute($kwParams);
                $vouchers = $vSt->fetchAll();
            } else {
                // Expense / COGS / OPEX line -> pull matching `expense_vouchers_fact`
                $eWhere = ['substr(exp_date, 1, 7) = ?'];
                $eParams = [$month];
                if ($grp !== '' && $grp !== 'OTHER') {
                    $eWhere[] = '(UPPER(cost_center) = ? OR description LIKE ?)';
                    $eParams[] = $grp;
                    $eParams[] = '%' . mb_substr($lnAr, 0, 8, 'UTF-8') . '%';
                } elseif (in_array($br, ['JETTY', 'TRAVCO_JETTY'], true)) {
                    $eWhere[] = "(description LIKE '%سقال%' OR description LIKE '%مركب%' OR UPPER(cost_center) LIKE '%COGS%')";
                }
                $eSt = $pdo->prepare('SELECT exp_date, voucher_seq, description, cost_center, amount_le, amount_usd, amount_eur, amount_gbp, total_egp FROM expense_vouchers_fact WHERE ' . implode(' AND ', $eWhere) . ' ORDER BY exp_date DESC, id DESC LIMIT 200');
                $eSt->execute($eParams);
                $expenses = $eSt->fetchAll();
                if (!$expenses) {
                    $eSt2 = $pdo->prepare('SELECT exp_date, voucher_seq, description, cost_center, amount_le, amount_usd, amount_eur, amount_gbp, total_egp FROM expense_vouchers_fact WHERE substr(exp_date, 1, 7) = ? ORDER BY total_egp DESC LIMIT 60');
                    $eSt2->execute([$month]);
                    $expenses = $eSt2->fetchAll();
                }
            }
        } else {
            // Full Month P&L summary -> include top expense vouchers & summary
            $eSt = $pdo->prepare('SELECT exp_date, voucher_seq, description, cost_center, amount_le, amount_usd, amount_eur, amount_gbp, total_egp FROM expense_vouchers_fact WHERE substr(exp_date, 1, 7) = ? ORDER BY exp_date DESC, id DESC LIMIT 150');
            $eSt->execute([$month]);
            $expenses = $eSt->fetchAll();
        }

        $totRev = 0.0;
        $totExp = 0.0;
        $interElim = 0.0;
        foreach ($pnlLines as $pl) {
            $stType = strtoupper((string) ($pl['section_type'] ?? ''));
            if (str_starts_with($stType, 'TOTAL_') || $stType === 'NET_PROFIT') {
                continue;
            }
            $amt = (float) ($pl['amount_egp'] ?? 0.0);
            if (!empty($pl['is_interbranch']) && str_contains($stType, 'REV')) {
                $interElim += $amt;
            }
            if (str_contains($stType, 'REV')) {
                $totRev += $amt;
            } else {
                $totExp += $amt;
            }
        }

        return [
            'ok'                     => true,
            'schedule'               => 'pnl',
            'month'                  => $month,
            'branch'                 => $branch,
            'row_key'                => $rowKey,
            'title_en'               => $focusLine
                ? ("P&L Detailed Ledger — {$focusLine['branch_code']}: " . ($focusLine['line_name_en'] ?: $focusLine['line_name_ar']))
                : "Consolidated & Dual-Branch Profit & Loss Ledger ({$month})",
            'title_ar'               => $focusLine
                ? ("دفتر أستاذ بند الأرباح والخسائر — {$focusLine['branch_code']}: {$focusLine['line_name_ar']}")
                : "دفتر الأستاذ التفصيلي لقائمة الأرباح والخسائر الموحدة والفروع ({$month})",
            'linked_b2b_client_code' => $linkedB2bCode,
            'kpis'                   => [
                ['label_en' => 'Audited Revenue Lines', 'label_ar' => 'إجمالي بنود الإيراد', 'value_egp' => round($totRev, 2)],
                ['label_en' => 'Interbranch Elimination', 'label_ar' => 'استبعاد التحويلات المتبادلة', 'value_egp' => round($interElim, 2)],
                ['label_en' => 'Audited Expense Lines', 'label_ar' => 'إجمالي بنود المصروفات', 'value_egp' => round($totExp, 2)],
                ['label_en' => 'Matched Underlying Rows', 'label_ar' => 'الحركات التفصيلية المرتبطة', 'count' => count($vouchers) + count($expenses)],
            ],
            'primary_columns'        => ['Branch', 'Type', 'Arabic Line (شيت ACC)', 'English Line', 'Cost Group', 'Amount (EGP)'],
            'primary_rows'           => array_map(static fn(array $r): array => [
                'id'            => (int) $r['id'],
                'branch_code'   => (string) $r['branch_code'],
                'section_type'  => (string) $r['section_type'],
                'line_name_ar'  => (string) $r['line_name_ar'],
                'line_name_en'  => (string) ($r['line_name_en'] ?: $r['line_name_ar']),
                'group_code'    => (string) ($r['trip_or_cost_group'] ?? ''),
                'is_interbranch'=> (int) ($r['is_interbranch'] ?? 0),
                'amount_egp'    => round((float) $r['amount_egp'], 2),
            ], $pnlLines),
            'vouchers_drilldown'     => $vouchers,
            'expenses_drilldown'     => $expenses,
        ];
    }

    // -------------------------------------------------------------------------
    // 2. SCHEDULE 1: DAILY CASH & VISA REVENUE LEDGER (`daily_revenue_fact`)
    // -------------------------------------------------------------------------
    if ($schedule === 'schedule_1_daily_rev' || $schedule === 'daily_rev') {
        $dWhere = ['substr(rev_date, 1, 7) = ?'];
        $dParams = [$month];
        if ($dateKey !== '') {
            $dWhere = ['rev_date = ?'];
            $dParams = [$dateKey];
        }
        $dSt = $pdo->prepare('SELECT * FROM daily_revenue_fact WHERE ' . implode(' AND ', $dWhere) . ' ORDER BY rev_date ASC');
        $dSt->execute($dParams);
        $dRows = $dSt->fetchAll();

        $sumCyr = 0.0;
        $sumJet = 0.0;
        $sumComb = 0.0;
        $sumVisa = 0.0;
        foreach ($dRows as $dr) {
            $sumCyr  += (float) ($dr['cyrene_total_egp'] ?? 0.0);
            $sumJet  += (float) ($dr['jetty_total_egp'] ?? 0.0);
            $sumComb += (float) ($dr['combined_total_egp'] ?? 0.0);
            $sumVisa += (float) ($dr['cyrene_visa'] ?? 0.0) + (float) ($dr['jetty_visa'] ?? 0.0);
        }

        // Pull executed reservations for the clicked date (or recent 200 in month)
        $vWhere = $dateKey !== '' ? 'trip_date = ?' : 'substr(trip_date, 1, 7) = ?';
        $vArg   = $dateKey !== '' ? $dateKey : $month;
        $vSt = $pdo->prepare(
            "SELECT trip_date, voucher_no, hotel_name, trip_name, divers_names, total_pax, executor, sales_rep,
                    ROUND(CASE WHEN booked_total_egp > 0 THEN booked_total_egp ELSE estimated_revenue_egp END, 2) AS amount_egp,
                    rest_egp_equiv
             FROM reservations_fact
             WHERE booking_state != 'CANCELLED' AND {$vWhere}
             ORDER BY trip_date DESC, id DESC LIMIT 220"
        );
        $vSt->execute([$vArg]);
        $vouchers = $vSt->fetchAll();

        return [
            'ok'                 => true,
            'schedule'           => 'schedule_1_daily_rev',
            'month'              => $month,
            'focus_date'         => $dateKey,
            'title_en'           => $dateKey !== ''
                ? "Schedule 1 Ledger — Daily Cash, Multi-Currency & VISA Breakdown ({$dateKey})"
                : "Schedule 1 Full Ledger — Daily Multi-Currency Cash & VISA Revenue ({$month})",
            'title_ar'           => $dateKey !== ''
                ? "دفتر أستاذ إيرادات اليوم النقدية والعملات والفيزا + حجوزات اليوم ({$dateKey})"
                : "دفتر أستاذ Schedule 1: إجمالي الإيرادات اليومية النقدية والعملات والفيزا ({$month})",
            'kpis'               => [
                ['label_en' => 'Cyrene Cash + FX (EGP)', 'label_ar' => 'إجمالي إيراد سيرين', 'value_egp' => round($sumCyr, 2)],
                ['label_en' => 'Travco Jetty Cash + FX (EGP)', 'label_ar' => 'إجمالي إيراد السقالة', 'value_egp' => round($sumJet, 2)],
                ['label_en' => 'Combined Cash Revenue (EGP)', 'label_ar' => 'الإجمالي النقدي المجمع', 'value_egp' => round($sumComb, 2)],
                ['label_en' => 'Combined VISA POS (EGP)', 'label_ar' => 'إجمالي مقبوضات الفيزا VISA', 'value_egp' => round($sumVisa, 2)],
            ],
            'daily_rev_rows'     => $dRows,
            'vouchers_drilldown' => $vouchers,
            'expenses_drilldown' => [],
        ];
    }

    // -------------------------------------------------------------------------
    // 3. SCHEDULE 2: MARKETING & SALES REPS COMMISSIONS LEDGER
    // -------------------------------------------------------------------------
    if ($schedule === 'schedule_2_seller_comm' || $schedule === 'seller_comm') {
        $repClean = strtoupper(trim($rowKey));
        $linkedSellerUsername = '';
        if ($repClean !== '' && $repClean !== 'ALL') {
            $uSt = $pdo->prepare("SELECT username, rep_scope FROM users WHERE UPPER(rep_scope) = ? OR UPPER(username) = ? LIMIT 1");
            $uSt->execute([$repClean, $repClean]);
            $uRow = $uSt->fetch();
            if ($uRow) {
                $linkedSellerUsername = (string) $uRow['username'];
            }
        }

        // Pull `seller_commissions_ledger` rows for month (+ optional rep filter)
        $cWhere = ['substr(tx_date, 1, 7) = ?'];
        $cParams = [$month];
        if ($repClean !== '' && $repClean !== 'ALL') {
            $cWhere[] = '(UPPER(rep_scope) = ? OR UPPER(seller_username) = ?)';
            $cParams[] = $repClean;
            $cParams[] = strtolower($linkedSellerUsername ?: $repClean);
        }
        $cSt = $pdo->prepare(
            'SELECT tx_date, voucher_no, seller_username, rep_scope, branch_code, guest_name, product_name, pax,
                    commission_type, commission_rate, gross_amount_egp, supplier_cost_egp, commission_egp, status
             FROM seller_commissions_ledger
             WHERE ' . implode(' AND ', $cWhere) . '
             ORDER BY tx_date DESC, id DESC LIMIT 350'
        );
        $cSt->execute($cParams);
        $commRows = $cSt->fetchAll();

        // Also pull matching `reservations_fact` vouchers if `seller_commissions_ledger` was summary-level
        $vWhere = ["booking_state != 'CANCELLED'", 'substr(trip_date, 1, 7) = ?'];
        $vParams = [$month];
        if ($repClean !== '' && $repClean !== 'ALL') {
            $vWhere[] = '(UPPER(sales_rep) = ? OR UPPER(seller_username) = ?)';
            $vParams[] = $repClean;
            $vParams[] = strtoupper($linkedSellerUsername ?: $repClean);
        } else {
            $vWhere[] = "seller_type = 'HOTEL_SELLER'";
        }
        $vSt = $pdo->prepare(
            "SELECT trip_date, voucher_no, hotel_name, trip_name, divers_names, total_pax, executor, sales_rep,
                    ROUND(CASE WHEN booked_total_egp > 0 THEN booked_total_egp ELSE estimated_revenue_egp END, 2) AS amount_egp,
                    ROUND(seller_commission_egp, 2) AS seller_commission_egp, commission_type, rest_egp_equiv
             FROM reservations_fact
             WHERE " . implode(' AND ', $vWhere) . '
             ORDER BY trip_date DESC, id DESC LIMIT 300'
        );
        $vSt->execute($vParams);
        $vouchers = $vSt->fetchAll();

        $totSales = 0.0;
        $totInsheet = 0.0;
        $totOutside = 0.0;
        $totQr = 0.0;
        $totComm = 0.0;
        foreach ($commRows as $cr) {
            if (strtoupper((string) ($cr['status'] ?? '')) === 'CANCELLED_REVERSED') {
                continue;
            }
            $totSales += (float) ($cr['gross_amount_egp'] ?? 0.0);
            $cAmt = (float) ($cr['commission_egp'] ?? 0.0);
            $totComm += $cAmt;
            $cType = strtoupper((string) ($cr['commission_type'] ?? ''));
            if (str_contains($cType, 'OUT')) {
                $totOutside += $cAmt;
            } elseif (str_contains($cType, 'QR') || str_contains($cType, 'WEB')) {
                $totQr += $cAmt;
            } else {
                $totInsheet += $cAmt;
            }
        }
        if (!$commRows && $vouchers) {
            foreach ($vouchers as $vr) {
                $totSales += (float) ($vr['amount_egp'] ?? 0.0);
                $totComm  += (float) ($vr['seller_commission_egp'] ?? 0.0);
            }
        }

        return [
            'ok'                     => true,
            'schedule'               => 'schedule_2_seller_comm',
            'month'                  => $month,
            'rep_filter'             => $repClean ?: 'ALL',
            'linked_seller_username' => $linkedSellerUsername,
            'title_en'               => ($repClean !== '' && $repClean !== 'ALL')
                ? "Schedule 2 Seller Commission & Bookings Ledger — {$repClean} ({$month})"
                : "Schedule 2 Full Marketing & Sales Reps Commissions Ledger ({$month})",
            'title_ar'               => ($repClean !== '' && $repClean !== 'ALL')
                ? "دفتر أستاذ عمولات وحجوزات المندوب: {$repClean} ({$month})"
                : "دفتر أستاذ Schedule 2: عمولات التسويق ومندوبي المبيعات ({$month})",
            'kpis'                   => [
                ['label_en' => 'Gross Executed Sales (EGP)', 'label_ar' => 'إجمالي المبيعات المنفذة', 'value_egp' => round($totSales, 2)],
                ['label_en' => 'In-Sheet 10% Comm', 'label_ar' => 'عمولة 10% داخل الشيت', 'value_egp' => round($totInsheet, 2)],
                ['label_en' => 'Outside 25% + QR 10%', 'label_ar' => 'عمولة الخارجي 25% + QR', 'value_egp' => round($totOutside + $totQr, 2)],
                ['label_en' => 'Total Commission Earned', 'label_ar' => 'إجمالي العمولة المستحقة', 'value_egp' => round($totComm, 2)],
            ],
            'commissions_rows'       => $commRows,
            'vouchers_drilldown'     => $vouchers,
            'expenses_drilldown'     => [],
        ];
    }

    // -------------------------------------------------------------------------
    // 4. SCHEDULE 6: DAILY MULTI-CURRENCY CASHBOX / TREASURY MOVEMENT LEDGER
    // -------------------------------------------------------------------------
    if ($schedule === 'schedule_6_cashbox' || $schedule === 'cashbox') {
        $cbWhere = $dateKey !== '' ? 'tx_date = ?' : 'substr(tx_date, 1, 7) = ?';
        $cbArg   = $dateKey !== '' ? $dateKey : $month;
        $cbSt = $pdo->prepare("SELECT * FROM cashbox_daily_fact WHERE {$cbWhere} ORDER BY tx_date ASC");
        $cbSt->execute([$cbArg]);
        $cbRows = $cbSt->fetchAll();

        $eWhere = $dateKey !== '' ? 'exp_date = ?' : 'substr(exp_date, 1, 7) = ?';
        $eSt = $pdo->prepare("SELECT exp_date, voucher_seq, description, cost_center, amount_le, amount_usd, amount_eur, amount_gbp, total_egp FROM expense_vouchers_fact WHERE {$eWhere} ORDER BY exp_date DESC, id DESC LIMIT 250");
        $eSt->execute([$cbArg]);
        $expenses = $eSt->fetchAll();

        $safes = $pdo->query('SELECT * FROM safes_wallets ORDER BY code ASC')->fetchAll();

        $sumInLe = 0.0;
        $sumOutLe = 0.0;
        $lastBalLe = 0.0;
        $sumVisa = 0.0;
        foreach ($cbRows as $cr) {
            $sumInLe  += (float) ($cr['inc_le'] ?? 0.0);
            $sumOutLe += (float) ($cr['exp_le'] ?? 0.0);
            $lastBalLe = (float) ($cr['bal_le'] ?? $lastBalLe);
            $sumVisa  += (float) ($cr['inc_visa'] ?? 0.0);
        }

        return [
            'ok'                 => true,
            'schedule'           => 'schedule_6_cashbox',
            'month'              => $month,
            'focus_date'         => $dateKey,
            'title_en'           => $dateKey !== ''
                ? "Schedule 6 Treasury & Cashbox Ledger — {$dateKey} (Inflows, Outflows & Expense Slips)"
                : "Schedule 6 Full Multi-Currency Treasury Cashbox & Expense Vouchers Ledger ({$month})",
            'title_ar'           => $dateKey !== ''
                ? "دفتر أستاذ حركة الخزينة وأذون الصرف ليوم {$dateKey}"
                : "دفتر أستاذ Schedule 6: إجمالي حركة الخزينة اليومية بالعملات وأذون الصرف ({$month})",
            'kpis'               => [
                ['label_en' => 'Cash LE Inflow', 'label_ar' => 'إجمالي الوارد نقداً (ج.م)', 'value_egp' => round($sumInLe, 2)],
                ['label_en' => 'Cash LE Outflow', 'label_ar' => 'إجمالي المنصرف نقداً (ج.م)', 'value_egp' => round($sumOutLe, 2)],
                ['label_en' => 'Closing Cashbox LE', 'label_ar' => 'رصيد الخزينة النقدي الختامي', 'value_egp' => round($lastBalLe, 2)],
                ['label_en' => 'VISA POS Stream (EGP)', 'label_ar' => 'مقبوضات الفيزا المسجلة', 'value_egp' => round($sumVisa, 2)],
            ],
            'cashbox_rows'       => $cbRows,
            'safes_live'         => $safes,
            'vouchers_drilldown' => [],
            'expenses_drilldown' => $expenses,
        ];
    }

    // -------------------------------------------------------------------------
    // 5. SCHEDULE 14: CORPORATE BANK ACCOUNTS LEDGER (STRICTLY MASKED ****)
    // -------------------------------------------------------------------------
    if ($schedule === 'schedule_14_banks' || $schedule === 'banks') {
        $bWhere = ['period_month = ?'];
        $bParams = [$month];
        if ($rowKey !== '' && $rowKey !== 'ALL') {
            $bWhere[] = '(UPPER(bank_code) = UPPER(?) OR UPPER(bank_name_en) LIKE UPPER(?) OR UPPER(bank_name_ar) LIKE UPPER(?))';
            $bParams[] = $rowKey;
            $bParams[] = '%' . $rowKey . '%';
            $bParams[] = '%' . $rowKey . '%';
        }
        $bSt = $pdo->prepare('SELECT bank_code, bank_name_en, bank_name_ar, account_masked, is_operating_bank, bal_egp, bal_usd, bal_eur, bal_gbp, total_egp_equiv FROM bank_balances_monthly WHERE ' . implode(' AND ', $bWhere) . ' ORDER BY id ASC');
        $bSt->execute($bParams);
        $bankRows = $bSt->fetchAll();
        // Guarantee strict account masking (`****`)
        foreach ($bankRows as &$br) {
            $m = (string) ($br['account_masked'] ?? '****');
            if (!str_contains($m, '*')) {
                $m = '****' . substr(preg_replace('/\D/', '', $m), -4);
            }
            $br['account_masked'] = $m;
        }
        unset($br);

        // Daily VISA POS settlements flowing into Operating Corporate Banks during this month
        $vPosSt = $pdo->prepare('SELECT rev_date, cyrene_visa, jetty_visa, ROUND(COALESCE(cyrene_visa,0) + COALESCE(jetty_visa,0), 2) AS total_visa_egp FROM daily_revenue_fact WHERE substr(rev_date, 1, 7) = ? AND (COALESCE(cyrene_visa,0) + COALESCE(jetty_visa,0)) > 0 ORDER BY rev_date DESC');
        $vPosSt->execute([$month]);
        $visaSettlements = $vPosSt->fetchAll();

        // Bank / InstaPay / POS settlements recorded in `financial_party_transactions`
        $bankTx = [];
        try {
            $btSt = $pdo->prepare(
                "SELECT tx_date, entity_type, entity_code, tx_kind, payment_method, orig_amount, orig_currency, amount_egp, voucher_or_receipt_no, description_en, description_ar
                 FROM financial_party_transactions
                 WHERE payment_method IN ('BANK_CIB','BANK_QNB','BANK_MISR','BANK_TRANSFER','VISA_POS','INSTAPAY')
                 ORDER BY tx_date DESC, id DESC LIMIT 100"
            );
            $btSt->execute();
            $bankTx = $btSt->fetchAll();
        } catch (Throwable $e) {}

        $totBankEquiv = array_reduce($bankRows, static fn(float $s, array $x): float => $s + (float) ($x['total_egp_equiv'] ?? 0.0), 0.0);
        $totVisaMo    = array_reduce($visaSettlements, static fn(float $s, array $x): float => $s + (float) ($x['total_visa_egp'] ?? 0.0), 0.0);

        return [
            'ok'                   => true,
            'schedule'             => 'schedule_14_banks',
            'month'                => $month,
            'bank_filter'          => $rowKey ?: 'ALL',
            'title_en'             => ($rowKey !== '' && $rowKey !== 'ALL')
                ? "Schedule 14 Masked Corporate Bank Ledger — {$rowKey} ({$month})"
                : "Schedule 14 Full Corporate Bank Treasury & VISA POS Settlements Ledger ({$month})",
            'title_ar'             => ($rowKey !== '' && $rowKey !== 'ALL')
                ? "دفتر أستاذ الحساب البنكي المؤمن (****): {$rowKey} ({$month})"
                : "دفتر أستاذ Schedule 14: إجمالي الحسابات بالبنوك (مؤمنة ****) وتسويات الفيزا ({$month})",
            'kpis'                 => [
                ['label_en' => 'Total Bank Balance (EGP Equiv)', 'label_ar' => 'إجمالي رصيد البنوك المعادل', 'value_egp' => round($totBankEquiv, 2)],
                ['label_en' => 'Monthly VISA POS Stream', 'label_ar' => 'إجمالي تسويات الفيزا بالشهر', 'value_egp' => round($totVisaMo, 2)],
                ['label_en' => 'Valuation FX ($/€/£)', 'label_ar' => 'أسعار صرف التقييم ($/€/£)', 'text' => "\${$fx['USD']} / €{$fx['EUR']} / £{$fx['GBP']}"],
                ['label_en' => 'Masked Accounts Count', 'label_ar' => 'عدد الحسابات البنكية المؤمنة', 'count' => count($bankRows)],
            ],
            'bank_rows'            => $bankRows,
            'visa_pos_settlements' => $visaSettlements,
            'bank_party_tx'        => $bankTx,
            'vouchers_drilldown'   => [],
            'expenses_drilldown'   => [],
        ];
    }

    // -------------------------------------------------------------------------
    // 6. SCHEDULES 9–11 (SUPERMARKET & CHARTERS) & SCHEDULES 15–16 (OPEN BALANCES AR/AP)
    // -------------------------------------------------------------------------
    if ($schedule === 'schedule_9_11_charters') {
        $chSt = $pdo->prepare('SELECT * FROM charter_trips_monthly WHERE period_month = ? ORDER BY trip_date DESC, id DESC');
        $chSt->execute([$month]);
        $chRows = $chSt->fetchAll();
        $smSt = $pdo->prepare('SELECT * FROM supermarket_monthly_lines WHERE period_month = ? ORDER BY id ASC');
        $smSt->execute([$month]);
        $smRows = $smSt->fetchAll();
        return [
            'ok'                 => true,
            'schedule'           => 'schedule_9_11_charters',
            'month'              => $month,
            'title_en'           => "Schedules 9–11 Detailed Ledger — Supermarket Catering & Boat Charters IN / OUT ({$month})",
            'title_ar'           => "دفتر أستاذ Schedules 9–11: تموين السوبر ماركت وإيجارات المراكب الخارجية والداخلية ({$month})",
            'kpis'               => [
                ['label_en' => 'Charter Trips Count', 'label_ar' => 'عدد رحلات الإيجار التشارتر', 'count' => count($chRows)],
                ['label_en' => 'Supermarket Lines', 'label_ar' => 'بنود تموين السوبر ماركت', 'count' => count($smRows)],
            ],
            'charter_rows'       => $chRows,
            'supermarket_rows'   => $smRows,
            'vouchers_drilldown' => [],
            'expenses_drilldown' => [],
        ];
    }

    // Default / Schedule 15–16 Open Balances AR & AP Ledger
    $obSt = $pdo->prepare('SELECT * FROM open_balances_monthly WHERE period_month = ? ORDER BY side ASC, sort_order ASC');
    $obSt->execute([$month]);
    $obRows = $obSt->fetchAll();
    return [
        'ok'                 => true,
        'schedule'           => 'schedule_15_16_open_balances',
        'month'              => $month,
        'title_en'           => "Schedules 15–16 Detailed Ledger — Open Receivables (AR) & Payables (AP) ({$month})",
        'title_ar'           => "دفتر أستاذ Schedules 15–16: الأرصدة المفتوحة لعملاء الشركات (AR) والموردين (AP) ({$month})",
        'kpis'               => [
            ['label_en' => 'Open Ledger Accounts', 'label_ar' => 'عدد الحسابات المفتوحة', 'count' => count($obRows)],
        ],
        'open_balance_rows'  => $obRows,
        'vouchers_drilldown' => [],
        'expenses_drilldown' => [],
    ];
}
