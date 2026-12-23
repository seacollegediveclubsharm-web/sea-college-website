<?php
/**
 * Sea College Dive Club — Unified Omnichannel ERP v3.7 CRM & AI Agent Engine (`includes/omnichannel_crm.php`)
 *
 * Unifies all marketing & sales channels into one real-time SQLite layer inside the Internal Cloud/Mobile ERP:
 *   - Website Reservation & Contact Forms (`WEBSITE_FORM`)
 *   - 18-Seller QR & Personal Brochure Links (`SELLER_QR_LINK`)
 *   - WhatsApp Click Beacons & Concierge Outreach (`WHATSAPP`)
 *   - Instagram Direct Messages (`INSTAGRAM_DM`) & Facebook Messenger (`MESSENGER_DM`) via Lara Meta Webhook v2
 *   - Direct Email Concierge (`DIRECT_EMAIL`)
 *   - Pre-Arrival Diver Check-In Portal (`DIVER_CHECKIN`)
 *   - Google Business Profile & Tripadvisor Reviews (`GBP_TRIPADVISOR_REVIEW`)
 *   - Paid Media Attribution (`GOOGLE_ADS`, `META_ADS`, `TIKTOK_ADS`, Microsoft `msclkid`)
 *   - Closed-Loop Cashier `SETTLED`/`PAID` -> CRM `Paid` (`Final_Paid_EUR`) -> Google Ads OCT & Meta CAPI
 */
declare(strict_types=1);

if (!defined('ROOT_DIR')) {
    define('ROOT_DIR', dirname(__DIR__));
}
require_once __DIR__ . '/eng_sayed_wa_confirm.php';

if (!defined('SC_CRM_STAGES')) {
    define('SC_CRM_STAGES', ['New', 'Contacted', 'Qualified', 'Confirmed', 'Paid']);
}

if (!defined('SC_CRM_AGENT_ROLES')) {
    define('SC_CRM_AGENT_ROLES', [
        'lara',
        'hossam',
        'ayman',
        'karim',
        'nadia',
        'tarek',
        'hadeer',
        'video_director',
        'sales_team',
    ]);
}

if (!defined('SC_CRM_CHANNELS')) {
    define('SC_CRM_CHANNELS', [
        'WEBSITE_FORM',
        'SELLER_QR_LINK',
        'WHATSAPP',
        'INSTAGRAM_DM',
        'MESSENGER_DM',
        'DIRECT_EMAIL',
        'DIVER_CHECKIN',
        'GBP_TRIPADVISOR_REVIEW',
        'GOOGLE_ADS',
        'META_ADS',
        'TIKTOK_ADS',
    ]);
}

/**
 * Normalize any legacy status or stage string to the canonical 5-stage pipeline + DB status pair.
 *
 * @return array{stage: string, db_status: string}
 */
function sc_crm_normalize_stage(string $rawStageOrStatus): array
{
    $norm = strtoupper(trim($rawStageOrStatus));
    return match ($norm) {
        'PAID', 'PAID_COMPLETED', 'SETTLED', 'COMPLETED_SETTLED', 'CLOSED_WON' => [
            'stage'     => 'Paid',
            'db_status' => 'PAID_COMPLETED',
        ],
        'CONFIRMED', 'VOUCHER_ISSUED', 'CONFIRMED_WEBSITE_BOOKING', 'BOOKED', 'CONFIRMED_OPS', 'AWAITING_SELLER_CONFIRM' => [
            'stage'     => 'Confirmed',
            'db_status' => 'VOUCHER_ISSUED',
        ],
        'QUALIFIED', 'CHECKIN_READY', 'READY' => [
            'stage'     => 'Qualified',
            'db_status' => 'CHECKIN_READY',
        ],
        'CONTACTED', 'CONTACTED_LARA', 'REPLIED', 'IN_PROGRESS' => [
            'stage'     => 'Contacted',
            'db_status' => 'CONTACTED_LARA',
        ],
        'WA_CLICKED', 'WHATSAPP_CLICKED' => [
            'stage'     => 'New',
            'db_status' => 'WA_CLICKED',
        ],
        default => [
            'stage'     => 'New',
            'db_status' => 'NEW',
        ],
    };
}

/**
 * Rank canonical stages monotonically so automated ingestion never downgrades a `Confirmed` or `Paid` lead.
 */
function sc_crm_stage_rank(string $stage): int
{
    return match ($stage) {
        'Paid'      => 5,
        'Confirmed' => 4,
        'Qualified' => 3,
        'Contacted' => 2,
        default     => 1,
    };
}

/**
 * Transliterate Arabic-Indic (٠-٩) and Eastern Arabic (۰-۹) digits to ASCII 0-9.
 */
function sc_crm_translit_digits(string $text): string
{
    return strtr($text, [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
    ]);
}

/**
 * Strip known Sea College Dive Club self-phone tokens (with optional trunk (0), separators, and Arabic-Indic digits)
 * from free-text scan buffers BEFORE running guest phone extraction.
 */
function sc_crm_strip_self_phones_from_text(string $text): string
{
    $clean = preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{FEFF}]/u', '', $text) ?? $text;
    $clean = sc_crm_translit_digits($clean);
    $sep = '[ \t.\-\/\x{2010}-\x{2015}\x{00A0}()]*';

    $egCores = ['1033991525', '1114567886', '1001106266'];
    $otherCores = [];
    foreach (['WHATSAPP_NUMBER', 'LARA_WHATSAPP_NUMBER', 'SAYED_WHATSAPP_NUMBER'] as $constName) {
        if (!defined($constName)) {
            continue;
        }
        $cRaw = sc_crm_translit_digits((string) constant($constName));
        $cCleaned = preg_replace('/^(\s*(?:\+|00)\s*\d{1,3}[\s.\-\/\x{2010}-\x{2015}\x{00A0}]*)\(0\)/u', '$1', $cRaw) ?? $cRaw;
        $cDigits = preg_replace('/\D+/', '', $cCleaned) ?? '';
        if (str_starts_with($cDigits, '00')) {
            $cDigits = substr($cDigits, 2);
        }
        if (preg_match('/^200(1[0125]\d{8})$/', $cDigits, $cegm)) {
            $cDigits = '20' . $cegm[1];
        }
        if (preg_match('/^(?:20|0)?(1[0125]\d{8})$/', $cDigits, $cm)) {
            $egCores[] = $cm[1];
        } elseif (strlen($cDigits) >= 9) {
            $otherCores[] = ltrim($cDigits, '0');
        }
    }

    $patterns = [];
    foreach (array_values(array_unique($egCores)) as $core) {
        $digitPat = implode($sep, str_split($core));
        $patterns[] = '/(?<!\d)(?:(?:\+|00)' . $sep . '2' . $sep . '0' . $sep . '(?:\(0\)' . $sep . '|0' . $sep . ')?|0' . $sep . ')?' . $digitPat . '(?!\d)/u';
    }
    foreach (array_values(array_unique($otherCores)) as $core) {
        $digitPat = implode($sep, str_split($core));
        $patterns[] = '/(?<!\d)(?:(?:\+|00)' . $sep . ')?' . $digitPat . '(?!\d)/u';
    }
    return preg_replace($patterns, ' | ', $clean) ?? $clean;
}

/**
 * Return true if a phone string belongs to Sea College Dive Club's own WhatsApp/office lines
 * (+20 10 3399 1525, +20 11 1456 7886, +20 100 110 6266, or dynamic configured company WA numbers)
 * so quoted company contacts never pollute guest CRM records or collide unrelated threads.
 */
function sc_crm_is_company_self_phone(string $phone): bool
{
    $phone = sc_crm_translit_digits($phone);
    $cleaned = preg_replace('/^(\s*(?:\+|00)\s*\d{1,3}[\s.\-\/\x{2010}-\x{2015}\x{00A0}]*)\(0\)/u', '$1', $phone) ?? $phone;
    $digits = preg_replace('/\D+/', '', $cleaned) ?? '';
    if ($digits === '') {
        return false;
    }
    if (str_starts_with($digits, '00')) {
        $digits = substr($digits, 2);
    }
    if (preg_match('/^200(1[0125]\d{8})$/', $digits, $egm)) {
        $digits = '20' . $egm[1];
    }
    if (
        str_ends_with($digits, '1033991525')
        || str_ends_with($digits, '114567886')
        || str_ends_with($digits, '1001106266')
    ) {
        return true;
    }
    $normDigits = preg_match('/^0(1[0125]\d{8})$/', $digits, $dm) ? ('20' . $dm[1]) : ltrim($digits, '0');
    foreach (['WHATSAPP_NUMBER', 'LARA_WHATSAPP_NUMBER', 'SAYED_WHATSAPP_NUMBER'] as $constName) {
        if (defined($constName)) {
            $cRaw = sc_crm_translit_digits((string) constant($constName));
            $cCleaned = preg_replace('/^(\s*(?:\+|00)\s*\d{1,3}[\s.\-\/\x{2010}-\x{2015}\x{00A0}]*)\(0\)/u', '$1', $cRaw) ?? $cRaw;
            $cDigits = preg_replace('/\D+/', '', $cCleaned) ?? '';
            if (str_starts_with($cDigits, '00')) {
                $cDigits = substr($cDigits, 2);
            }
            if (preg_match('/^200(1[0125]\d{8})$/', $cDigits, $cegm)) {
                $cDigits = '20' . $cegm[1];
            }
            if (strlen($cDigits) >= 9) {
                $cNorm = preg_match('/^0(1[0125]\d{8})$/', $cDigits, $cm) ? ('20' . $cm[1]) : ltrim($cDigits, '0');
                if ($normDigits === $cNorm || $digits === $cDigits) {
                    return true;
                }
                if (str_starts_with($cNorm, '20') && strlen($cNorm) >= 11 && str_ends_with($normDigits, substr($cNorm, 2))) {
                    return true;
                }
            }
        }
    }
    return false;
}

/**
 * Normalize phone number to E.164 digits (`+` stripped; optional trunk `(0)` & local Egyptian `01x` -> `201x`).
 * Returns `''` when the phone belongs to Sea College Dive Club itself.
 */
function sc_crm_normalize_phone(string $phone): string
{
    $phone = sc_crm_translit_digits($phone);
    if (sc_crm_is_company_self_phone($phone)) {
        return '';
    }
    $cleaned = preg_replace('/^(\s*(?:\+|00)\s*\d{1,3}[\s.\-\/\x{2010}-\x{2015}\x{00A0}]*)\(0\)/u', '$1', $phone) ?? $phone;
    $digits = preg_replace('/\D+/', '', $cleaned) ?? '';
    if ($digits === '' || sc_crm_is_company_self_phone($digits)) {
        return '';
    }
    if (str_starts_with($digits, '00')) {
        $digits = substr($digits, 2);
    }
    if (preg_match('/^200(1[0125]\d{8})$/', $digits, $egm)) {
        $digits = '20' . $egm[1];
    }
    if (preg_match('/^0(1[0125]\d{8})$/', $digits, $m)) {
        $cand = '20' . $m[1];
        return sc_crm_is_company_self_phone($cand) ? '' : $cand;
    }
    if (str_starts_with($digits, '0') && strlen($digits) >= 9) {
        $digits = ltrim($digits, '0');
    }
    if (sc_crm_is_company_self_phone($digits)) {
        return '';
    }
    return strlen($digits) >= 7 ? substr($digits, 0, 20) : '';
}

/**
 * Infer canonical omnichannel source from raw lead/beacon/webhook fields.
 */
function sc_crm_infer_omnichannel(array $data): string
{
    $explicit = strtoupper(trim((string) ($data['channel'] ?? '')));
    if ($explicit !== '' && in_array($explicit, SC_CRM_CHANNELS, true)) {
        return $explicit;
    }

    $leadType = strtoupper(trim((string) ($data['lead_type'] ?? $data['form'] ?? '')));
    $utmSrc   = strtolower(trim((string) ($data['utm_source'] ?? '')));
    $chSrc    = strtolower(trim((string) ($data['channel_source'] ?? '')));

    if (str_contains($leadType, 'INSTAGRAM') || $utmSrc === 'instagram_dm' || str_contains($chSrc, 'instagram dm')) {
        return 'INSTAGRAM_DM';
    }
    if (str_contains($leadType, 'MESSENGER') || $utmSrc === 'facebook_messenger' || str_contains($chSrc, 'messenger')) {
        return 'MESSENGER_DM';
    }
    if (str_contains($leadType, 'REVIEW') || str_contains($chSrc, 'tripadvisor') || str_contains($chSrc, 'gbp')) {
        return 'GBP_TRIPADVISOR_REVIEW';
    }
    if (str_contains($leadType, 'EMAIL') || $leadType === 'DIRECT_EMAIL' || $utmSrc === 'email' || str_contains($chSrc, 'direct email')) {
        return 'DIRECT_EMAIL';
    }
    if (str_contains($leadType, 'CHECKIN') || $leadType === 'DIVER_CHECKIN') {
        return 'DIVER_CHECKIN';
    }
    if (
        str_contains($leadType, 'SELLER')
        || $utmSrc === 'seller_share_link'
        || !empty($data['seller_username'])
        || !empty($data['seller'])
        || !empty($data['rep'])
    ) {
        return 'SELLER_QR_LINK';
    }
    if (str_contains($leadType, 'WHATSAPP') || $leadType === 'WA_CLICKED' || $utmSrc === 'whatsapp') {
        return 'WHATSAPP';
    }
    if (!empty($data['gclid']) || !empty($data['gbraid']) || !empty($data['wbraid']) || $utmSrc === 'google') {
        return 'GOOGLE_ADS';
    }
    if (!empty($data['fbclid']) || !empty($data['fbc']) || in_array($utmSrc, ['meta', 'facebook', 'instagram', 'fb', 'ig'], true)) {
        return 'META_ADS';
    }
    if (!empty($data['ttclid']) || $utmSrc === 'tiktok') {
        return 'TIKTOK_ADS';
    }
    return 'WEBSITE_FORM';
}

/**
 * Ensure Unified Omnichannel CRM v3.7 columns, tables, indexes, and one-time legacy backfill exist idempotently.
 */
function sc_crm_ensure_schema(PDO $pdo): void
{
    static $readyObjects = [];
    $oid = spl_object_id($pdo);
    if (isset($readyObjects[$oid])) {
        return;
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS website_leads_crm (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            event_id TEXT UNIQUE NOT NULL,
            received_at TEXT NOT NULL,
            lead_type TEXT NOT NULL,
            lang TEXT NOT NULL DEFAULT 'en',
            guest_name TEXT NOT NULL DEFAULT '',
            phone TEXT NOT NULL DEFAULT '',
            email TEXT NOT NULL DEFAULT '',
            interest_items TEXT NOT NULL DEFAULT '',
            people INTEGER NOT NULL DEFAULT 1,
            trip_date TEXT NOT NULL DEFAULT '',
            hotel TEXT NOT NULL DEFAULT '',
            room_no TEXT NOT NULL DEFAULT '',
            cert_level TEXT NOT NULL DEFAULT '',
            gear_sizes_json TEXT NOT NULL DEFAULT '{}',
            estimated_eur REAL NOT NULL DEFAULT 0,
            final_paid_eur REAL NOT NULL DEFAULT 0,
            status TEXT NOT NULL DEFAULT 'NEW',
            gclid TEXT NOT NULL DEFAULT '',
            fbclid TEXT NOT NULL DEFAULT '',
            utm_source TEXT NOT NULL DEFAULT '',
            utm_campaign TEXT NOT NULL DEFAULT '',
            assigned_to TEXT NOT NULL DEFAULT 'LARA',
            linked_voucher_no TEXT NOT NULL DEFAULT '',
            seller_username TEXT NOT NULL DEFAULT '',
            sales_rep_code TEXT NOT NULL DEFAULT ''
        )"
    );

    $leadCols = [
        'seller_username'       => "TEXT NOT NULL DEFAULT ''",
        'sales_rep_code'        => "TEXT NOT NULL DEFAULT ''",
        'online_hub_source'     => "TEXT NOT NULL DEFAULT 'WEBSITE_DIRECT'",
        'online_seller_account' => "TEXT NOT NULL DEFAULT ''",
        'adults'                => 'INTEGER NOT NULL DEFAULT 1',
        'children'              => 'INTEGER NOT NULL DEFAULT 0',
        'infants'               => 'INTEGER NOT NULL DEFAULT 0',
        'paid_deposit_egp'      => 'REAL NOT NULL DEFAULT 0',
        'rest_due_egp'          => 'REAL NOT NULL DEFAULT 0',
        'confirmed_at'          => "TEXT NOT NULL DEFAULT ''",
        'confirmed_by'          => "TEXT NOT NULL DEFAULT ''",
        'pipeline_stage'        => "TEXT NOT NULL DEFAULT 'New'",
        'channel'               => "TEXT NOT NULL DEFAULT 'WEBSITE_FORM'",
        'ttclid'                => "TEXT NOT NULL DEFAULT ''",
        'msclkid'               => "TEXT NOT NULL DEFAULT ''",
        'gbraid'                => "TEXT NOT NULL DEFAULT ''",
        'wbraid'                => "TEXT NOT NULL DEFAULT ''",
        'fbc'                   => "TEXT NOT NULL DEFAULT ''",
        'fbp'                   => "TEXT NOT NULL DEFAULT ''",
        'utm_medium'            => "TEXT NOT NULL DEFAULT ''",
        'utm_term'              => "TEXT NOT NULL DEFAULT ''",
        'utm_content'           => "TEXT NOT NULL DEFAULT ''",
        'owner_agent'           => "TEXT NOT NULL DEFAULT 'lara'",
        'sla_due_at'      => "TEXT NOT NULL DEFAULT ''",
        'last_touch_at'   => "TEXT NOT NULL DEFAULT ''",
        'notes'           => "TEXT NOT NULL DEFAULT ''",
        'thread_id'       => 'INTEGER NOT NULL DEFAULT 0',
        'oct_synced_at'   => "TEXT NOT NULL DEFAULT ''",
    ];
    $haveCols = array_flip(array_column($pdo->query('PRAGMA table_info(website_leads_crm)')->fetchAll(), 'name'));
    foreach ($leadCols as $col => $ddl) {
        if (!isset($haveCols[$col])) {
            $pdo->exec("ALTER TABLE website_leads_crm ADD COLUMN {$col} {$ddl}");
        }
    }

    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_leads_seller ON website_leads_crm(seller_username, received_at)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_leads_stage ON website_leads_crm(pipeline_stage, received_at DESC)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_leads_voucher ON website_leads_crm(linked_voucher_no)');

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS omnichannel_crm_threads (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            thread_key TEXT UNIQUE NOT NULL,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL,
            last_message_at TEXT NOT NULL,
            primary_channel TEXT NOT NULL DEFAULT 'WEBSITE_FORM',
            channels_json TEXT NOT NULL DEFAULT '[\"WEBSITE_FORM\"]',
            guest_name TEXT NOT NULL DEFAULT '',
            phone TEXT NOT NULL DEFAULT '',
            phone_norm TEXT NOT NULL DEFAULT '',
            email TEXT NOT NULL DEFAULT '',
            external_sender_id TEXT NOT NULL DEFAULT '',
            lang TEXT NOT NULL DEFAULT 'en',
            pipeline_stage TEXT NOT NULL DEFAULT 'New',
            lead_event_id TEXT NOT NULL DEFAULT '',
            linked_voucher_no TEXT NOT NULL DEFAULT '',
            owner_agent TEXT NOT NULL DEFAULT 'lara',
            seller_username TEXT NOT NULL DEFAULT '',
            unread_staff_count INTEGER NOT NULL DEFAULT 0,
            human_muted_until INTEGER NOT NULL DEFAULT 0,
            last_snippet TEXT NOT NULL DEFAULT '',
            attribution_json TEXT NOT NULL DEFAULT '{}'
        );
        CREATE INDEX IF NOT EXISTS idx_oct_stage_upd ON omnichannel_crm_threads(pipeline_stage, last_message_at DESC);
        CREATE INDEX IF NOT EXISTS idx_oct_phone ON omnichannel_crm_threads(phone_norm);
        CREATE INDEX IF NOT EXISTS idx_oct_email ON omnichannel_crm_threads(email);
        CREATE INDEX IF NOT EXISTS idx_oct_ext ON omnichannel_crm_threads(external_sender_id);
        CREATE INDEX IF NOT EXISTS idx_oct_lead ON omnichannel_crm_threads(lead_event_id);

        CREATE TABLE IF NOT EXISTS omnichannel_crm_messages (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            thread_id INTEGER NOT NULL,
            external_mid TEXT DEFAULT NULL UNIQUE,
            created_at TEXT NOT NULL,
            channel TEXT NOT NULL,
            direction TEXT NOT NULL DEFAULT 'INBOUND',
            sender_role TEXT NOT NULL DEFAULT 'GUEST',
            sender_name TEXT NOT NULL DEFAULT '',
            lang TEXT NOT NULL DEFAULT 'en',
            intent TEXT NOT NULL DEFAULT '',
            body_text TEXT NOT NULL,
            meta_json TEXT NOT NULL DEFAULT '{}',
            FOREIGN KEY (thread_id) REFERENCES omnichannel_crm_threads(id) ON DELETE CASCADE
        );
        CREATE INDEX IF NOT EXISTS idx_ocm_thread ON omnichannel_crm_messages(thread_id, id ASC);

        CREATE TABLE IF NOT EXISTS omnichannel_crm_events (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            created_at TEXT NOT NULL,
            lead_event_id TEXT NOT NULL DEFAULT '',
            thread_id INTEGER NOT NULL DEFAULT 0,
            voucher_no TEXT NOT NULL DEFAULT '',
            event_type TEXT NOT NULL,
            prev_stage TEXT NOT NULL DEFAULT '',
            new_stage TEXT NOT NULL DEFAULT '',
            actor TEXT NOT NULL DEFAULT 'SYSTEM',
            actor_role TEXT NOT NULL DEFAULT 'SYSTEM',
            amount_eur REAL NOT NULL DEFAULT 0,
            details_json TEXT NOT NULL DEFAULT '{}'
        );
        CREATE INDEX IF NOT EXISTS idx_oce_lead ON omnichannel_crm_events(lead_event_id, id DESC);
        CREATE INDEX IF NOT EXISTS idx_oce_vo ON omnichannel_crm_events(voucher_no);

        CREATE TABLE IF NOT EXISTS ai_agent_api_audit (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            created_at TEXT NOT NULL,
            agent_role TEXT NOT NULL,
            auth_mode TEXT NOT NULL,
            actor_id TEXT NOT NULL DEFAULT '',
            http_method TEXT NOT NULL,
            action TEXT NOT NULL,
            http_status INTEGER NOT NULL DEFAULT 200,
            ip_hash TEXT NOT NULL DEFAULT '',
            summary_json TEXT NOT NULL DEFAULT '{}'
        );
        CREATE INDEX IF NOT EXISTS idx_aaaa_role_ts ON ai_agent_api_audit(agent_role, id DESC);"
    );

    $readyObjects[$oid] = true;

    // Fast idempotent backfill for pre-v3.7 leads
    $unbackfilled = $pdo->query(
        "SELECT * FROM website_leads_crm
         WHERE last_touch_at = '' OR (pipeline_stage = 'New' AND status NOT IN ('NEW', 'WA_CLICKED'))
         ORDER BY id ASC LIMIT 500"
    )->fetchAll();

    if ($unbackfilled) {
        $updStmt = $pdo->prepare(
            'UPDATE website_leads_crm
             SET pipeline_stage = ?, channel = ?, owner_agent = ?, sla_due_at = ?, last_touch_at = ?, thread_id = ?
             WHERE id = ?'
        );
        foreach ($unbackfilled as $r) {
            $mapped = sc_crm_normalize_stage((string) ($r['status'] ?? 'NEW'));
            $stage  = $mapped['stage'];
            if (!empty($r['final_paid_eur']) && (float) $r['final_paid_eur'] > 0.0) {
                $stage = 'Paid';
            } elseif ($stage === 'New' && !empty($r['linked_voucher_no']) && str_starts_with((string) $r['linked_voucher_no'], 'SLB-')) {
                $stage = 'Confirmed';
            }
            $ch = sc_crm_infer_omnichannel($r);
            $rawAssigned = strtolower(trim((string) ($r['assigned_to'] ?? 'lara')));
            $owner = match ($rawAssigned) {
                'operations' => 'karim',
                'lara', ''   => 'lara',
                default      => !empty($r['seller_username']) ? (string) $r['seller_username'] : 'sales_team',
            };
            $recTs = (string) ($r['received_at'] ?: gmdate('c'));
            $baseEpoch = strtotime($recTs) ?: time();
            $slaDue = gmdate('c', $baseEpoch + 300);

            $tid = (int) ($r['thread_id'] ?? 0);
            if ($tid <= 0) {
                $tRes = sc_crm_upsert_thread_and_message($pdo, [
                    'created_at'        => $recTs,
                    'channel'           => $ch,
                    'guest_name'        => (string) ($r['guest_name'] ?? ''),
                    'phone'             => (string) ($r['phone'] ?? ''),
                    'email'             => (string) ($r['email'] ?? ''),
                    'lang'              => (string) ($r['lang'] ?? 'en'),
                    'pipeline_stage'    => $stage,
                    'lead_event_id'     => (string) $r['event_id'],
                    'linked_voucher_no' => (string) ($r['linked_voucher_no'] ?? ''),
                    'owner_agent'       => $owner,
                    'seller_username'   => (string) ($r['seller_username'] ?? ''),
                    'external_mid'      => 'init_' . (string) $r['event_id'],
                    'direction'         => 'INBOUND',
                    'sender_role'       => 'GUEST',
                    'sender_name'       => (string) ($r['guest_name'] ?: 'Guest'),
                    'intent'            => strtolower((string) ($r['lead_type'] ?? 'lead')),
                    'body_text'         => trim((string) (($r['interest_items'] ?? 'Inquiry') . (!empty($r['hotel']) ? ' · Hotel: ' . $r['hotel'] : '') . (!empty($r['trip_date']) ? ' · Date: ' . $r['trip_date'] : ''))),
                    'attribution'       => [
                        'gclid'        => (string) ($r['gclid'] ?? ''),
                        'fbclid'       => (string) ($r['fbclid'] ?? ''),
                        'ttclid'       => (string) ($r['ttclid'] ?? ''),
                        'msclkid'      => (string) ($r['msclkid'] ?? ''),
                        'utm_source'   => (string) ($r['utm_source'] ?? ''),
                        'utm_campaign' => (string) ($r['utm_campaign'] ?? ''),
                    ],
                ]);
                $tid = $tRes['thread_id'];
            }

            $updStmt->execute([$stage, $ch, $owner, $slaDue, $recTs, $tid, (int) $r['id']]);
        }
    }
}

/**
 * Build 8-language 1-click WhatsApp outreach deep links (`en, ru, it, pl, de, fr, ar, zh`).
 *
 * @return array{target_phone:string,guest_has_phone:bool,quote_url:string,checkin_url:string,review_url:string,club_wa_url:string}
 */
function sc_crm_build_localized_wa_links(array $lead): array
{
    if (!defined('LARA_STAGE_MODE') && is_file(ROOT_DIR . '/config/site_config.php')) {
        require_once ROOT_DIR . '/config/site_config.php';
    }
    $laraDefaultWa = defined('LARA_WHATSAPP_NUMBER') ? LARA_WHATSAPP_NUMBER : '201033991525';
    $clubPhone = defined('WHATSAPP_NUMBER') ? (preg_replace('/\D+/', '', WHATSAPP_NUMBER) ?: $laraDefaultWa) : $laraDefaultWa;
    $guestNorm = sc_crm_normalize_phone((string) ($lead['phone'] ?? ''));
    $target    = $guestNorm !== '' ? $guestNorm : $clubPhone;

    $lang = strtolower(trim((string) ($lead['lang'] ?? 'en')));
    if (!in_array($lang, ['en', 'ru', 'it', 'pl', 'de', 'fr', 'ar', 'zh'], true)) {
        $lang = 'en';
    }
    $name     = trim((string) ($lead['guest_name'] ?? ''));
    if ($name === '' || str_starts_with($name, 'WhatsApp Visitor')) {
        $name = $lang === 'ar' ? 'ضيفنا العزيز' : 'Diver';
    }
    $interest = trim((string) ($lead['interest_items'] ?? $lead['interest'] ?? 'Red Sea Diving'));
    if ($interest === '') {
        $interest = 'Red Sea Diving';
    }
    $eur      = round((float) ($lead['estimated_eur'] ?? 0.0), 2);
    $voNo     = trim((string) ($lead['linked_voucher_no'] ?? ''));
    $ctas = sc_booking_client_ctas($lead + [
        'lang'        => $lang,
        'voucher_no'  => $voNo,
        'booking_ref' => $voNo !== '' ? $voNo : (string) ($lead['event_id'] ?? ''),
        'trip_name'   => $interest,
        'total_eur'   => $eur,
    ], $lang);
    $isDiverTrip = !empty($ctas['is_diver_trip']);
    $detailsLink = (string) ($ctas['primary']['url'] ?? '');
    $checkinLink = ($isDiverTrip && !empty($ctas['secondary']['url'])) ? (string) $ctas['secondary']['url'] : '';
    $ctaLines    = '1️⃣ ' . ($ctas['primary']['label'] ?? 'View Full Booking Details') . ': ' . $detailsLink
        . ($checkinLink !== '' ? ("\n2️⃣ " . ($ctas['secondary']['label'] ?? 'Complete Online Diver Check-In') . ': ' . $checkinLink) : '');

    $googleRev   = defined('GOOGLE_WRITE_REVIEW_URL') ? GOOGLE_WRITE_REVIEW_URL : 'https://maps.app.goo.gl/JweBzniP2hS1VpgK7';
    $tripRev     = defined('TRIPADVISOR_WRITE_REVIEW_URL') ? TRIPADVISOR_WRITE_REVIEW_URL : 'https://www.tripadvisor.com/UserReview-g297555-d26104236-Sea_college_dive_club-Sharm_El_Sheikh_South_Sinai_Red_Sea_and_Sinai.html';

    $pricePart = $eur > 0 ? (' (€' . (floor($eur) == $eur ? (int) $eur : number_format($eur, 2, '.', '')) . ' official EUR rate, €0 hidden fees)') : '';
    $voPart    = $voNo !== '' ? (" [{$voNo}]") : '';

    $quoteMap = [
        'en' => "Hi {$name}! 🤿 Lara here from Sea College Dive Club (PADI 5★ Resort, Sharm El Sheikh){$voPart}. We received your inquiry for {$interest}{$pricePart} — max 4 divers per PADI guide! Which Sharm hotel & date should we arrange free pickup for?",
        'ru' => "Здравствуйте, {$name}! 🤿 Дайв-центр Sea College Dive Club PADI 5* (Шарм-эль-Шейх){$voPart}. Получили вашу заявку: {$interest}{$pricePart} (до 4 дайверов на гида!). Подскажите ваш отель и дату для бесплатного трансфера?",
        'it' => "Ciao {$name}! 🤿 Benvenuto da Sea College Dive Club PADI 5* Sharm{$voPart}. Abbiamo ricevuto la tua richiesta per {$interest}{$pricePart} (max 4 sub per guida!). In quale hotel alloggi per il transfer gratuito?",
        'de' => "Hallo {$name}! 🤿 Willkommen im Sea College Dive Club PADI 5* Sharm{$voPart}. Wir haben deine Anfrage für {$interest}{$pricePart} erhalten (max. 4 Taucher pro Guide!). Welches Hotel dürfen wir für den kostenlosen Transfer eintragen?",
        'pl' => "Cześć {$name}! 🤿 Tu baza PADI 5* Sea College Dive Club w Sharm{$voPart}. Otrzymaliśmy Twoje zapytanie: {$interest}{$pricePart} (maks. 4 nurków na przewodnika!). Z jakiego hotelu zorganizować darmowy transfer?",
        'fr' => "Bonjour {$name} ! 🤿 Centre PADI 5* Sea College Dive Club Sharm{$voPart}. Nous avons bien reçu votre demande pour {$interest}{$pricePart} (max 4 plongeurs par guide !). Quel est votre hôtel pour le transfert gratuit ?",
        'ar' => "مرحباً {$name}! 🤿 معك لارا من مركز غوص سي كوليدج PADI 5 نجوم بشرم الشيخ{$voPart}. استلمنا طلبك بخصوص {$interest}{$pricePart} (بحد أقصى 4 غواصين لكل مدرب!). ما اسم الفندق والتاريخ لترتيب الانتقالات المجانية؟",
        'zh' => "您好 {$name}！🤿 这里是沙姆沙伊赫 Sea College Dive Club PADI五星潜店{$voPart}。已收到您的预订咨询：{$interest}{$pricePart}（每名导潜最多带4人！）。请问您入住哪家酒店及出行日期，以便安排免费接送？",
    ];

    $confirmMap = [
        'en' => "Hi {$name}! 🌊 Your Sea College Dive Club booking{$voPart} ({$interest}{$pricePart}) is confirmed!\n\n{$ctaLines}",
        'ru' => "Здравствуйте, {$name}! 🌊 Ваше бронирование в Sea College Dive Club{$voPart} ({$interest}{$pricePart}) подтверждено!\n\n{$ctaLines}",
        'it' => "Ciao {$name}! 🌊 La tua prenotazione con Sea College Dive Club{$voPart} ({$interest}{$pricePart}) è confermata!\n\n{$ctaLines}",
        'de' => "Hallo {$name}! 🌊 Deine Buchung im Sea College Dive Club{$voPart} ({$interest}{$pricePart}) ist bestätigt!\n\n{$ctaLines}",
        'pl' => "Cześć {$name}! 🌊 Twoja rezerwacja w Sea College Dive Club{$voPart} ({$interest}{$pricePart}) została potwierdzona!\n\n{$ctaLines}",
        'fr' => "Bonjour {$name} ! 🌊 Votre réservation chez Sea College Dive Club{$voPart} ({$interest}{$pricePart}) est confirmée !\n\n{$ctaLines}",
        'ar' => "مرحباً {$name}! 🌊 تم تأكيد حجزك مع سي كوليدج دايف كلوب{$voPart} ({$interest}{$pricePart}) بنجاح!\n\n{$ctaLines}",
        'zh' => "您好 {$name}！🌊 您在 Sea College Dive Club 的预订{$voPart}（{$interest}{$pricePart}）已确认！\n\n{$ctaLines}",
    ];

    $checkinMap = [
        'en' => "Hi {$name}! 🤿 Sea College Dive Club{$voPart} — here are your booking details & 60-second online diver check-in (for Coastguard boat permit & gear sizes before hotel gate pickup):\n\n{$ctaLines}",
        'ru' => "Здравствуйте, {$name}! 🤿 Sea College Dive Club{$voPart} — детали вашего бронирования и быстрая онлайн-анкета дайвера (для разрешения на выход в море и подбора снаряжения):\n\n{$ctaLines}",
        'it' => "Ciao {$name}! 🤿 Sea College Dive Club{$voPart} — ecco i dettagli completi della prenotazione e il check-in subacqueo online:\n\n{$ctaLines}",
        'de' => "Hallo {$name}! 🤿 Sea College Dive Club{$voPart} — hier sind deine vollständigen Buchungsdetails & der Online-Taucher-Check-in:\n\n{$ctaLines}",
        'pl' => "Cześć {$name}! 🤿 Sea College Dive Club{$voPart} — oto pełne szczegóły rezerwacji oraz szybki check-in nurka online:\n\n{$ctaLines}",
        'fr' => "Bonjour {$name} ! 🤿 Sea College Dive Club{$voPart} — voici les détails complets de votre réservation et le check-in plongeur en ligne :\n\n{$ctaLines}",
        'ar' => "مرحباً {$name}! 🤿 سي كوليدج دايف كلوب{$voPart} — إليك تفاصيل الحجز الكاملة ورابط تسجيل بيانات ومقاسات الغواصين السريع:\n\n{$ctaLines}",
        'zh' => "您好 {$name}！🤿 Sea College Dive Club{$voPart} — 以下是您的完整预订详情及60秒潜水员在线登记表：\n\n{$ctaLines}",
    ];

    $reviewMap = [
        'en' => "Thank you for visiting Sea College Dive Club, {$name}! 🌊 Whenever you have 30 seconds, sharing your honest Red Sea experience helps fellow guests find us:\nGoogle: {$googleRev}\nTripadvisor: {$tripRev}",
        'ar' => "شكراً لزيارتك سي كوليدج دايف كلوب شرم الشيخ يا {$name}! 🌊 يسعدنا مشاركة تجربتك الصادقة معنا:\nGoogle: {$googleRev}\nTripadvisor: {$tripRev}",
    ];

    $quoteTxt = $quoteMap[$lang] ?? $quoteMap['en'];
    if ($voNo !== '' || in_array((string) ($lead['pipeline_stage'] ?? ''), ['Confirmed', 'Paid'], true)) {
        $quoteTxt .= "\n\n" . $ctaLines;
    }
    $confirmTxt = $confirmMap[$lang] ?? $confirmMap['en'];
    $checkinTxt = $checkinMap[$lang] ?? $checkinMap['en'];
    $reviewTxt  = $reviewMap[$lang] ?? $reviewMap['en'];

    $engSayedPhone   = function_exists('sc_eng_sayed_wa_digits') ? sc_eng_sayed_wa_digits() : '201114567886';
    $engSayedDisplay = function_exists('sc_eng_sayed_wa_display') ? sc_eng_sayed_wa_display() : '+20 11 1456 7886';
    $laraPhone  = defined('LARA_WHATSAPP_NUMBER') ? LARA_WHATSAPP_NUMBER : $clubPhone;
    $sayedPhone = defined('SAYED_WHATSAPP_NUMBER') ? SAYED_WHATSAPP_NUMBER : '201114567886';
    $resEmail   = defined('LARA_RESERVATION_EMAIL') ? LARA_RESERVATION_EMAIL : 'info@seacollegediveclub.com';
    $dualStage  = function_exists('sc_is_dual_stage') ? sc_is_dual_stage() : ((defined('LARA_STAGE_MODE') ? LARA_STAGE_MODE : 'lara_only') === 'dual');

    $cardDate   = trim((string) ($lead['trip_date'] ?? '')) ?: 'TBD';
    $cardHotel  = trim((string) ($lead['hotel'] ?? '')) ?: 'Sharm Hotel';
    $cardPax    = (int) ($lead['people'] ?? 1);
    $confirmCard = "🌊 *SEA COLLEGE DIVE CLUB · PADI 5★*\n"
        . '🎫 *Booking ' . ($voNo !== '' ? $voNo : ($lead['event_id'] ?? 'NEW')) . "*\n"
        . "📅 Date: {$cardDate}\n"
        . "───────────────────────\n"
        . "👤 {$name}\n"
        . '📞 ' . ($guestNorm !== '' ? '+' . $guestNorm : '—') . "\n"
        . "🏨 {$cardHotel}\n"
        . "👥 {$cardPax} PAX\n"
        . '🗣 ' . strtoupper($lang) . "\n"
        . "───────────────────────\n"
        . "*{$interest}*\n"
        . ($eur > 0 ? "💶 Est. Total: €{$eur}\n" : '')
        . "───────────────────────\n"
        . "💼 Concierge: Lara (" . (defined('LARA_PHONE_DISPLAY') ? LARA_PHONE_DISPLAY : '+20 10 3399 1525') . ")";

    return [
        'target_phone'      => $target,
        'guest_has_phone'   => $guestNorm !== '',
        'quote_url'         => 'https://wa.me/' . $target . '?text=' . rawurlencode($quoteTxt),
        'checkin_url'       => 'https://wa.me/' . $target . '?text=' . rawurlencode($checkinTxt),
        'review_url'        => 'https://wa.me/' . $target . '?text=' . rawurlencode($reviewTxt),
        'club_wa_url'       => 'https://wa.me/' . $clubPhone . '?text=' . rawurlencode($quoteTxt),
        'lara_confirm_url'  => 'https://wa.me/' . $laraPhone . '?text=' . rawurlencode($confirmCard),
        'sayed_confirm_url' => $dualStage ? ('https://wa.me/' . $sayedPhone . '?text=' . rawurlencode($confirmCard)) : '',
        'lara_email_url'    => 'mailto:' . $resEmail . '?subject=' . rawurlencode('Confirmed Booking: ' . $name . ($voNo !== '' ? " [{$voNo}]" : '')) . '&body=' . rawurlencode($confirmCard),
    ];
}

/**
 * Append an immutable audit event to `omnichannel_crm_events`.
 */
function sc_crm_log_event(PDO $pdo, array $ev): int
{
    sc_crm_ensure_schema($pdo);
    $stmt = $pdo->prepare(
        'INSERT INTO omnichannel_crm_events
         (created_at, lead_event_id, thread_id, voucher_no, event_type, prev_stage, new_stage, actor, actor_role, amount_eur, details_json)
         VALUES (?,?,?,?,?,?,?,?,?,?,?)'
    );
    $stmt->execute([
        (string) ($ev['created_at'] ?? gmdate('c')),
        (string) ($ev['lead_event_id'] ?? ''),
        (int) ($ev['thread_id'] ?? 0),
        (string) ($ev['voucher_no'] ?? ''),
        (string) ($ev['event_type'] ?? 'CRM_EVENT'),
        (string) ($ev['prev_stage'] ?? ''),
        (string) ($ev['new_stage'] ?? ''),
        (string) ($ev['actor'] ?? 'SYSTEM'),
        (string) ($ev['actor_role'] ?? 'SYSTEM'),
        round((float) ($ev['amount_eur'] ?? 0.0), 2),
        json_encode($ev['details'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
    ]);
    return (int) $pdo->lastInsertId();
}

/**
 * Resolve or create a unified conversation thread and optionally insert a deduplicated message.
 *
 * @return array{thread_id: int, message_id: int, thread_key: string}
 */
function sc_crm_upsert_thread_and_message(PDO $pdo, array $spec): array
{
    sc_crm_ensure_schema($pdo);

    $now        = (string) ($spec['created_at'] ?? gmdate('c'));
    $channel    = sc_crm_infer_omnichannel(['channel' => $spec['channel'] ?? 'WEBSITE_FORM']);
    $phoneRaw   = trim((string) ($spec['phone'] ?? ''));
    if ($phoneRaw !== '' && sc_crm_is_company_self_phone($phoneRaw)) {
        $phoneRaw = '';
    }
    $phoneNorm  = sc_crm_normalize_phone($phoneRaw);
    $emailNorm  = strtolower(trim((string) ($spec['email'] ?? '')));
    $extSender  = trim((string) ($spec['external_sender_id'] ?? ''));
    $leadEvId   = trim((string) ($spec['lead_event_id'] ?? ''));
    $voucherNo  = trim((string) ($spec['linked_voucher_no'] ?? ''));
    $guestName  = trim((string) ($spec['guest_name'] ?? ''));
    $lang       = strtolower(trim((string) ($spec['lang'] ?? 'en')));
    $stageNorm  = sc_crm_normalize_stage((string) ($spec['pipeline_stage'] ?? 'New'))['stage'];
    $ownerAgent = trim((string) ($spec['owner_agent'] ?? 'lara')) ?: 'lara';
    $sellerUser = trim((string) ($spec['seller_username'] ?? ''));
    $bodyText   = trim((string) ($spec['body_text'] ?? ''));
    $direction  = strtoupper(trim((string) ($spec['direction'] ?? 'INBOUND')));
    $senderRole = strtoupper(trim((string) ($spec['sender_role'] ?? 'GUEST')));
    $extMid     = isset($spec['external_mid']) && trim((string) $spec['external_mid']) !== ''
        ? trim((string) $spec['external_mid'])
        : null;

    $existing = null;
    if (!empty($spec['thread_id'])) {
        $st = $pdo->prepare('SELECT * FROM omnichannel_crm_threads WHERE id = ? LIMIT 1');
        $st->execute([(int) $spec['thread_id']]);
        $existing = $st->fetch() ?: null;
    }
    if (!$existing && $phoneNorm !== '') {
        $st = $pdo->prepare('SELECT * FROM omnichannel_crm_threads WHERE phone_norm = ? ORDER BY id ASC LIMIT 1');
        $st->execute([$phoneNorm]);
        $existing = $st->fetch() ?: null;
    }
    if (!$existing && $emailNorm !== '') {
        $st = $pdo->prepare('SELECT * FROM omnichannel_crm_threads WHERE LOWER(email) = ? ORDER BY id ASC LIMIT 1');
        $st->execute([$emailNorm]);
        $existing = $st->fetch() ?: null;
    }
    if (!$existing && $extSender !== '') {
        $st = $pdo->prepare('SELECT * FROM omnichannel_crm_threads WHERE external_sender_id = ? ORDER BY id ASC LIMIT 1');
        $st->execute([$extSender]);
        $existing = $st->fetch() ?: null;
    }
    if (!$existing && $leadEvId !== '') {
        $st = $pdo->prepare('SELECT * FROM omnichannel_crm_threads WHERE lead_event_id = ? ORDER BY id ASC LIMIT 1');
        $st->execute([$leadEvId]);
        $existing = $st->fetch() ?: null;
    }

    if ($phoneNorm !== '') {
        $defaultKey = 'ph:+' . $phoneNorm;
    } elseif ($emailNorm !== '') {
        $defaultKey = 'em:' . $emailNorm;
    } elseif ($extSender !== '') {
        $prefix = $channel === 'INSTAGRAM_DM' ? 'ig:' : ($channel === 'MESSENGER_DM' ? 'fb:' : 'ext:');
        $defaultKey = $prefix . $extSender;
    } elseif ($leadEvId !== '') {
        $defaultKey = 'ev:' . $leadEvId;
    } else {
        $defaultKey = 'th:' . bin2hex(random_bytes(8));
    }

    $snippet = $bodyText !== '' ? mb_substr(preg_replace('/\s+/u', ' ', $bodyText) ?? $bodyText, 0, 180, 'UTF-8') : '';

    if ($existing) {
        $scopeSeller = trim((string) ($spec['scope_seller_username'] ?? ''));
        $existingSeller = trim((string) ($existing['seller_username'] ?? ''));
        if ($scopeSeller !== '' && strtolower($existingSeller) !== strtolower($scopeSeller)) {
            throw new RuntimeException('Forbidden: thread belongs to another seller');
        }
        $threadId  = (int) $existing['id'];
        $threadKey = (string) $existing['thread_key'];
        $chArr     = json_decode((string) ($existing['channels_json'] ?? '[]'), true);
        if (!is_array($chArr)) {
            $chArr = [];
        }
        if (!in_array($channel, $chArr, true) && $channel !== 'INTERNAL_NOTE') {
            $chArr[] = $channel;
        }
        $attrPrev = json_decode((string) ($existing['attribution_json'] ?? '{}'), true);
        if (!is_array($attrPrev)) {
            $attrPrev = [];
        }
        $attrIn = is_array($spec['attribution'] ?? null) ? array_filter($spec['attribution'], static fn($v) => $v !== '' && $v !== null) : [];
        $attrMerged = array_merge($attrPrev, $attrIn);

        $mergedStage = (string) $existing['pipeline_stage'];
        if (!empty($spec['force_stage'])) {
            $mergedStage = $stageNorm;
        } elseif (sc_crm_stage_rank($stageNorm) > sc_crm_stage_rank($mergedStage)) {
            $mergedStage = $stageNorm;
        }

        $unread = (int) ($existing['unread_staff_count'] ?? 0);
        if ($direction === 'INBOUND') {
            $unread++;
        } elseif (in_array($direction, ['OUTBOUND_HUMAN', 'OUTBOUND_AI'], true)) {
            $unread = 0;
        }

        $humanMuted = max((int) ($existing['human_muted_until'] ?? 0), (int) ($spec['human_muted_until'] ?? 0));

        $pdo->prepare(
            'UPDATE omnichannel_crm_threads
             SET updated_at = ?,
                 last_message_at = CASE WHEN ? != "" THEN ? ELSE last_message_at END,
                 channels_json = ?,
                 guest_name = CASE WHEN ? != "" AND (guest_name = "" OR guest_name LIKE "WhatsApp Visitor%" OR guest_name LIKE "Instagram Guest%" OR guest_name LIKE "Messenger Guest%") THEN ? ELSE guest_name END,
                 phone = CASE WHEN ? != "" THEN ? ELSE phone END,
                 phone_norm = CASE WHEN ? != "" THEN ? ELSE phone_norm END,
                 email = CASE WHEN ? != "" THEN ? ELSE email END,
                 external_sender_id = CASE WHEN ? != "" THEN ? ELSE external_sender_id END,
                 lang = CASE WHEN ? != "" AND ? != "en" THEN ? ELSE lang END,
                 pipeline_stage = ?,
                 lead_event_id = CASE WHEN ? != "" AND lead_event_id = "" THEN ? ELSE lead_event_id END,
                 linked_voucher_no = CASE WHEN ? != "" THEN ? ELSE linked_voucher_no END,
                 owner_agent = CASE WHEN ? != "" AND (? = 0 OR seller_username = "" OR LOWER(seller_username) = LOWER(?)) THEN ? ELSE owner_agent END,
                 seller_username = CASE WHEN ? != "" AND (? = 0 OR seller_username = "" OR LOWER(seller_username) = LOWER(?)) THEN ? ELSE seller_username END,
                 unread_staff_count = ?,
                 human_muted_until = ?,
                 last_snippet = CASE WHEN ? != "" THEN ? ELSE last_snippet END,
                 attribution_json = ?
             WHERE id = ?'
        )->execute([
            $now,
            $snippet, $now,
            json_encode(array_values($chArr), JSON_UNESCAPED_UNICODE) ?: '["WEBSITE_FORM"]',
            $guestName, $guestName,
            $phoneRaw, $phoneRaw,
            $phoneNorm, $phoneNorm,
            $emailNorm, $emailNorm,
            $extSender, $extSender,
            $lang, $lang, $lang,
            $mergedStage,
            $leadEvId, $leadEvId,
            $voucherNo, $voucherNo,
            $ownerAgent, (!empty($spec['protect_existing_owner']) ? 1 : 0), $sellerUser, $ownerAgent,
            $sellerUser, (!empty($spec['protect_existing_owner']) ? 1 : 0), $sellerUser, $sellerUser,
            $unread,
            $humanMuted,
            $snippet, $snippet,
            json_encode($attrMerged, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
            $threadId,
        ]);
    } else {
        $threadKey = $defaultKey;
        $chkKey = $pdo->prepare('SELECT id FROM omnichannel_crm_threads WHERE thread_key = ? LIMIT 1');
        $chkKey->execute([$threadKey]);
        if ($chkKey->fetchColumn()) {
            $threadKey .= ':' . bin2hex(random_bytes(3));
        }
        $attrIn = is_array($spec['attribution'] ?? null) ? array_filter($spec['attribution'], static fn($v) => $v !== '' && $v !== null) : [];
        $unread = $direction === 'INBOUND' ? 1 : 0;
        $humanMuted = (int) ($spec['human_muted_until'] ?? 0);

        $insT = $pdo->prepare(
            'INSERT INTO omnichannel_crm_threads
             (thread_key, created_at, updated_at, last_message_at, primary_channel, channels_json,
              guest_name, phone, phone_norm, email, external_sender_id, lang, pipeline_stage,
              lead_event_id, linked_voucher_no, owner_agent, seller_username,
              unread_staff_count, human_muted_until, last_snippet, attribution_json)
             VALUES (?,?,?,?,?,?, ?,?,?,?,?,?,?, ?,?,?,?, ?,?,?,?)'
        );
        $insT->execute([
            $threadKey,
            $now,
            $now,
            $now,
            $channel,
            json_encode([$channel], JSON_UNESCAPED_UNICODE) ?: '["WEBSITE_FORM"]',
            $guestName,
            $phoneRaw,
            $phoneNorm,
            $emailNorm,
            $extSender,
            $lang !== '' ? $lang : 'en',
            $stageNorm,
            $leadEvId,
            $voucherNo,
            $ownerAgent,
            $sellerUser,
            $unread,
            $humanMuted,
            $snippet,
            json_encode($attrIn, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
        ]);
        $threadId = (int) $pdo->lastInsertId();
    }

    $msgId = 0;
    if ($bodyText !== '') {
        $msgChannel = strtoupper(trim((string) ($spec['message_channel'] ?? $spec['channel'] ?? $channel)));
        $insM = $pdo->prepare(
            'INSERT OR IGNORE INTO omnichannel_crm_messages
             (thread_id, external_mid, created_at, channel, direction, sender_role, sender_name, lang, intent, body_text, meta_json)
             VALUES (?,?,?,?,?,?,?,?,?,?,?)'
        );
        $insM->execute([
            $threadId,
            $extMid,
            $now,
            $msgChannel,
            $direction,
            $senderRole,
            (string) ($spec['sender_name'] ?? $guestName),
            $lang !== '' ? $lang : 'en',
            (string) ($spec['intent'] ?? ''),
            $bodyText,
            json_encode($spec['meta'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
        ]);
        if ($insM->rowCount() > 0) {
            $msgId = (int) $pdo->lastInsertId();
        } elseif ($extMid !== null) {
            $mSt = $pdo->prepare('SELECT id FROM omnichannel_crm_messages WHERE external_mid = ? LIMIT 1');
            $mSt->execute([$extMid]);
            $msgId = (int) ($mSt->fetchColumn() ?: 0);
        }
    }

    if ($leadEvId !== '') {
        $pdo->prepare('UPDATE website_leads_crm SET thread_id = ? WHERE event_id = ? AND thread_id = 0')
            ->execute([$threadId, $leadEvId]);
    }

    return ['thread_id' => $threadId, 'message_id' => $msgId, 'thread_key' => $threadKey];
}

/**
 * Record thread + initial message + `LEAD_INGESTED` event for `sc_erp_ingest_website_lead()`.
 */
function sc_crm_record_lead_thread_and_event(PDO $pdo, string $eventId, array $lead, string $voNo = ''): array
{
    $channel = sc_crm_infer_omnichannel($lead);
    $now     = (string) ($lead['received_at'] ?? gmdate('c'));
    $msgBody = trim((string) ($lead['message'] ?? ''));
    $summary = trim((string) ($lead['interest'] ?? $lead['interest_items'] ?? 'Website Inquiry'));
    $fullTxt = $summary
        . (!empty($lead['people']) ? ' · PAX: ' . (int) $lead['people'] : '')
        . (!empty($lead['date']) ? ' · Date: ' . $lead['date'] : '')
        . (!empty($lead['hotel']) ? ' · Hotel: ' . $lead['hotel'] : '')
        . ($msgBody !== '' ? "\nGuest Note: " . $msgBody : '');

    $stage = $voNo !== '' ? 'New' : 'New';
    if (!empty($lead['pipeline_stage'])) {
        $stage = sc_crm_normalize_stage((string) $lead['pipeline_stage'])['stage'];
    }

    $tRes = sc_crm_upsert_thread_and_message($pdo, [
        'created_at'        => $now,
        'channel'           => $channel,
        'guest_name'        => (string) ($lead['name'] ?? $lead['guest_name'] ?? ''),
        'phone'             => (string) ($lead['phone'] ?? ''),
        'email'             => (string) ($lead['email'] ?? ''),
        'lang'              => (string) ($lead['lang'] ?? 'en'),
        'pipeline_stage'    => $stage,
        'lead_event_id'     => $eventId,
        'linked_voucher_no' => $voNo,
        'owner_agent'       => !empty($lead['seller_username']) ? (string) $lead['seller_username'] : 'lara',
        'seller_username'   => (string) ($lead['seller_username'] ?? ''),
        'external_mid'      => 'lead_' . $eventId,
        'direction'         => 'INBOUND',
        'sender_role'       => 'GUEST',
        'sender_name'       => (string) ($lead['name'] ?? $lead['guest_name'] ?? 'Website Guest'),
        'intent'            => (string) ($lead['form'] ?? 'booking'),
        'body_text'         => $fullTxt,
        'attribution'       => [
            'gclid'        => (string) ($lead['gclid'] ?? ''),
            'gbraid'       => (string) ($lead['gbraid'] ?? ''),
            'wbraid'       => (string) ($lead['wbraid'] ?? ''),
            'fbclid'       => (string) ($lead['fbclid'] ?? ''),
            'ttclid'       => (string) ($lead['ttclid'] ?? ''),
            'msclkid'      => (string) ($lead['msclkid'] ?? ''),
            'fbc'          => (string) ($lead['fbc'] ?? ''),
            'fbp'          => (string) ($lead['fbp'] ?? ''),
            'utm_source'   => (string) ($lead['utm_source'] ?? ''),
            'utm_medium'   => (string) ($lead['utm_medium'] ?? ''),
            'utm_campaign' => (string) ($lead['utm_campaign'] ?? ''),
            'utm_term'     => (string) ($lead['utm_term'] ?? ''),
            'utm_content'  => (string) ($lead['utm_content'] ?? ''),
        ],
    ]);

    $pdo->prepare('UPDATE website_leads_crm SET thread_id = ? WHERE event_id = ?')
        ->execute([$tRes['thread_id'], $eventId]);

    sc_crm_log_event($pdo, [
        'created_at'    => $now,
        'lead_event_id' => $eventId,
        'thread_id'     => $tRes['thread_id'],
        'voucher_no'    => $voNo,
        'event_type'    => 'LEAD_INGESTED',
        'prev_stage'    => '',
        'new_stage'     => $stage,
        'actor'         => 'WEBSITE',
        'actor_role'    => 'SYSTEM',
        'amount_eur'    => (float) ($lead['estimated_total_eur'] ?? $lead['estimated_eur'] ?? 0.0),
        'details'       => ['channel' => $channel, 'voucher_no' => $voNo],
    ]);

    return $tRes;
}

/**
 * Record thread + message + event for `sc_erp_ingest_diver_checkin()`, linking to prior lead if matched.
 */
function sc_crm_record_checkin_thread_and_event(PDO $pdo, string $cid, array $row, array $attr = []): array
{
    $now      = (string) ($row['submitted_at'] ?? gmdate('c'));
    $linkedEv = trim((string) ($row['lead_event_id'] ?? ''));
    $body     = 'Confirmed Diver Check-In: '
        . (!empty($row['booking_summary']) ? $row['booking_summary'] . ' · ' : '')
        . trim((string) ($row['cert_agency'] ?? 'Cert')) . ' ' . trim((string) ($row['cert_number'] ?? ''))
        . (!empty($row['logged_dives']) ? ' (' . $row['logged_dives'] . ' dives, last: ' . ($row['last_dive_date'] ?: '—') . ')' : '')
        . ' · BCD ' . ($row['bcd_size'] ?? '-') . ', Wetsuit ' . ($row['wetsuit_size'] ?? '-') . ', Fins ' . ($row['fin_size'] ?? '-')
        . (!empty($row['hotel']) ? ' · Hotel: ' . $row['hotel'] . ' (Room ' . ($row['room_number'] ?: 'Pending') . ')' : '')
        . (!empty($row['passport_url']) ? ' · Passport: ' . $row['passport_url'] : '')
        . (!empty($row['license_url']) ? ' · License: ' . $row['license_url'] : '');

    $tRes = sc_crm_upsert_thread_and_message($pdo, [
        'created_at'      => $now,
        'channel'         => 'DIVER_CHECKIN',
        'guest_name'      => (string) ($row['name'] ?? ''),
        'phone'           => (string) ($row['phone'] ?? ''),
        'lang'            => (string) ($row['lang'] ?? 'en'),
        'pipeline_stage'  => 'Qualified',
        'lead_event_id'   => $linkedEv !== '' ? $linkedEv : $cid,
        'owner_agent'     => 'karim',
        'external_mid'    => 'ci_' . $cid,
        'direction'       => 'INBOUND',
        'sender_role'     => 'GUEST',
        'sender_name'     => (string) ($row['name'] ?? 'Diver'),
        'intent'          => 'diver_checkin',
        'body_text'       => $body,
        'attribution'     => [
            'gclid'        => (string) ($attr['gclid'] ?? ''),
            'fbclid'       => (string) ($attr['fbclid'] ?? ''),
            'ttclid'       => (string) ($attr['ttclid'] ?? ''),
            'msclkid'      => (string) ($attr['msclkid'] ?? ''),
            'utm_source'   => (string) ($attr['utm_source'] ?? ''),
            'utm_campaign' => (string) ($attr['utm_campaign'] ?? ''),
        ],
    ]);

    $pdo->prepare('UPDATE website_leads_crm SET thread_id = ? WHERE event_id = ?')
        ->execute([$tRes['thread_id'], $cid]);

    // Also advance original booking lead to Qualified if still New/Contacted
    if ($linkedEv !== '') {
        $pdo->prepare(
            "UPDATE website_leads_crm
             SET pipeline_stage = 'Qualified', status = 'CHECKIN_READY', last_touch_at = ?, thread_id = CASE WHEN thread_id = 0 THEN ? ELSE thread_id END
             WHERE event_id = ? AND pipeline_stage IN ('New', 'Contacted')"
        )->execute([$now, $tRes['thread_id'], $linkedEv]);
    }

    sc_crm_log_event($pdo, [
        'created_at'    => $now,
        'lead_event_id' => $cid,
        'thread_id'     => $tRes['thread_id'],
        'event_type'    => 'DIVER_CHECKIN_SUBMITTED',
        'prev_stage'    => 'Contacted',
        'new_stage'     => 'Qualified',
        'actor'         => 'CHECKIN_PORTAL',
        'actor_role'    => 'SYSTEM',
        'details'       => ['linked_lead_event_id' => $linkedEv],
    ]);

    return $tRes;
}

/**
 * Record thread + message + event for `sc_erp_ingest_wa_beacon()`.
 */
function sc_crm_record_wa_beacon_thread_and_event(PDO $pdo, string $eventId, array $row): array
{
    $now  = (string) ($row['clicked_at'] ?? gmdate('c'));
    $item = (string) (($row['item_name'] ?? '') !== '' ? $row['item_name'] : ($row['placement'] ?? 'WhatsApp Click'));
    $body = 'WhatsApp CTA clicked: ' . $item . (!empty($row['page_url']) ? ' (' . $row['page_url'] . ')' : '');

    $tRes = sc_crm_upsert_thread_and_message($pdo, [
        'created_at'     => $now,
        'channel'        => 'WHATSAPP',
        'guest_name'     => 'WhatsApp Visitor (' . (string) ($row['placement'] ?? 'site') . ')',
        'lang'           => (string) ($row['lang'] ?? 'en'),
        'pipeline_stage' => 'New',
        'lead_event_id'  => $eventId,
        'owner_agent'    => 'lara',
        'external_mid'   => 'wabeacon_' . $eventId,
        'direction'      => 'INBOUND',
        'sender_role'    => 'GUEST',
        'sender_name'    => 'Website Visitor',
        'intent'         => 'whatsapp_click',
        'body_text'      => $body,
        'attribution'    => [
            'gclid'        => (string) ($row['gclid'] ?? ''),
            'gbraid'       => (string) ($row['gbraid'] ?? ''),
            'wbraid'       => (string) ($row['wbraid'] ?? ''),
            'fbclid'       => (string) ($row['fbclid'] ?? ''),
            'ttclid'       => (string) ($row['ttclid'] ?? ''),
            'msclkid'      => (string) ($row['msclkid'] ?? ''),
            'fbc'          => (string) ($row['fbc'] ?? ''),
            'fbp'          => (string) ($row['fbp'] ?? ''),
            'utm_source'   => (string) ($row['utm_source'] ?? ''),
            'utm_medium'   => (string) ($row['utm_medium'] ?? ''),
            'utm_campaign' => (string) ($row['utm_campaign'] ?? ''),
        ],
    ]);

    $pdo->prepare('UPDATE website_leads_crm SET thread_id = ? WHERE event_id = ?')
        ->execute([$tRes['thread_id'], $eventId]);

    sc_crm_log_event($pdo, [
        'created_at'    => $now,
        'lead_event_id' => $eventId,
        'thread_id'     => $tRes['thread_id'],
        'event_type'    => 'WA_BEACON_CAPTURED',
        'new_stage'     => 'New',
        'actor'         => 'WA_BEACON',
        'actor_role'    => 'SYSTEM',
        'amount_eur'    => (float) ($row['value_eur'] ?? 0.0),
        'details'       => ['placement' => (string) ($row['placement'] ?? 'site')],
    ]);

    return $tRes;
}

/**
 * Ingest a lead from the REST API (`/api/omnichannel-crm?action=ingest_lead`) or Online Sales UI (`crm_ingest_lead`).
 */
function sc_crm_ingest_lead_unified(PDO $pdo, array $input, string $actor = 'SYSTEM', string $actorRole = 'sales_team'): array
{
    sc_crm_ensure_schema($pdo);

    $eventId = trim((string) ($input['event_id'] ?? ''));
    if ($eventId === '') {
        $eventId = 'crm_' . bin2hex(random_bytes(6));
    }
    $now = trim((string) ($input['received_at'] ?? '')) ?: gmdate('c');
    $sla = gmdate('c', (strtotime($now) ?: time()) + 300);

    $exSt = $pdo->prepare('SELECT * FROM website_leads_crm WHERE event_id = ? LIMIT 1');
    $exSt->execute([$eventId]);
    $existing = $exSt->fetch() ?: null;

    $scopeSeller = trim((string) ($input['_scope_seller_username'] ?? ''));
    if ($existing && $scopeSeller !== '' && strtolower(trim((string) ($existing['seller_username'] ?? ''))) !== strtolower($scopeSeller)) {
        throw new RuntimeException('Forbidden: you may only modify your own assigned leads');
    }

    $rawStageInPair = trim((string) ($input['pipeline_stage'] ?? '')) ?: trim((string) ($input['status'] ?? ''));
    $stagePair = sc_crm_normalize_stage($rawStageInPair !== '' ? $rawStageInPair : (string) ($existing['pipeline_stage'] ?? 'New'));
    if ($existing && sc_crm_stage_rank((string) $existing['pipeline_stage']) > sc_crm_stage_rank($stagePair['stage']) && empty($input['force_stage'])) {
        $stagePair = sc_crm_normalize_stage((string) $existing['pipeline_stage']);
    }

    $channel = sc_crm_infer_omnichannel($input);
    $rawSeller = trim((string) ($input['seller_username'] ?? $input['seller'] ?? $input['rep'] ?? ($existing['seller_username'] ?? '')));
    $seller = ($rawSeller !== '' && function_exists('sc_erp_resolve_seller')) ? sc_erp_resolve_seller($pdo, $rawSeller) : null;
    $sellerUser = $seller ? (string) $seller['username'] : $rawSeller;
    $sellerRep  = $seller ? (string) $seller['rep_scope'] : (string) ($input['sales_rep_code'] ?? ($existing['sales_rep_code'] ?? ''));

    $guestName = trim((string) ($input['guest_name'] ?? $input['name'] ?? ($existing['guest_name'] ?? '')));
    $phone     = trim((string) ($input['phone'] ?? ($existing['phone'] ?? '')));
    if ($phone !== '' && sc_crm_is_company_self_phone($phone)) {
        $phone = '';
    }
    $email     = trim((string) ($input['email'] ?? ($existing['email'] ?? '')));
    $interest  = trim((string) ($input['interest_items'] ?? $input['interest'] ?? ($existing['interest_items'] ?? 'General Diving Inquiry')));
    $people    = max(1, (int) ($input['people'] ?? ($existing['people'] ?? 1)));
    $tripDate  = trim((string) ($input['trip_date'] ?? $input['date'] ?? ($existing['trip_date'] ?? gmdate('Y-m-d'))));
    $hotel     = trim((string) ($input['hotel'] ?? ($existing['hotel'] ?? '')));
    $roomNo    = trim((string) ($input['room_no'] ?? ($existing['room_no'] ?? '')));
    $certLevel = trim((string) ($input['cert_level'] ?? $input['level'] ?? ($existing['cert_level'] ?? '')));
    $lang      = strtolower(trim((string) ($input['lang'] ?? ($existing['lang'] ?? 'en'))));
    $estEur    = max(0.0, (float) ($input['estimated_eur'] ?? $input['estimated_total_eur'] ?? ($existing['estimated_eur'] ?? 0.0)));
    $paidEur   = max(0.0, (float) ($input['final_paid_eur'] ?? ($existing['final_paid_eur'] ?? 0.0)));
    $owner     = trim((string) ($input['owner_agent'] ?? ($existing['owner_agent'] ?? ($sellerUser !== '' ? $sellerUser : 'lara'))));
    $notes     = trim((string) ($input['notes'] ?? $input['message'] ?? ($existing['notes'] ?? '')));
    $inVo      = trim((string) ($input['linked_voucher_no'] ?? ''));
    $existingVo = trim((string) ($existing['linked_voucher_no'] ?? ''));
    $voNo      = $inVo !== '' ? $inVo : $existingVo;
    $leadType  = strtoupper(trim((string) ($input['lead_type'] ?? ($channel . '_LEAD'))));

    if ($scopeSeller !== '') {
        $scopeLc      = strtolower($scopeSeller);
        $prePhoneNorm = sc_crm_normalize_phone($phone);
        $preEmailNorm = strtolower($email);
        $preExtSender = trim((string) ($input['external_sender_id'] ?? ''));

        if ($existing && (int) ($existing['thread_id'] ?? 0) > 0) {
            $exThSt = $pdo->prepare('SELECT seller_username FROM omnichannel_crm_threads WHERE id = ? LIMIT 1');
            $exThSt->execute([(int) $existing['thread_id']]);
            $exThOwner = $exThSt->fetchColumn();
            if ($exThOwner !== false && strtolower(trim((string) $exThOwner)) !== $scopeLc) {
                throw new RuntimeException('Forbidden: thread belongs to another seller');
            }
        }

        $threadChecks = [];
        if ($prePhoneNorm !== '') {
            $threadChecks[] = ['phone_norm = ?', $prePhoneNorm];
        }
        if ($preEmailNorm !== '') {
            $threadChecks[] = ['LOWER(email) = ?', $preEmailNorm];
        }
        if ($preExtSender !== '') {
            $threadChecks[] = ['external_sender_id = ?', $preExtSender];
        }
        foreach ($threadChecks as [$whereSql, $paramVal]) {
            $thChkSt = $pdo->prepare("SELECT seller_username FROM omnichannel_crm_threads WHERE {$whereSql}");
            $thChkSt->execute([$paramVal]);
            foreach ($thChkSt->fetchAll() as $thRow) {
                if (strtolower(trim((string) ($thRow['seller_username'] ?? ''))) !== $scopeLc) {
                    throw new RuntimeException('Forbidden: thread belongs to another seller');
                }
            }
        }

        if ($preEmailNorm !== '') {
            $emLeadSt = $pdo->prepare("SELECT seller_username FROM website_leads_crm WHERE LOWER(TRIM(email)) = ? AND event_id != ? AND TRIM(COALESCE(seller_username, '')) != '' AND LOWER(TRIM(seller_username)) != ? LIMIT 1");
            $emLeadSt->execute([$preEmailNorm, $eventId, $scopeLc]);
            if ($emLeadSt->fetchColumn() !== false) {
                throw new RuntimeException('Forbidden: contact belongs to another seller');
            }
        }
        if ($prePhoneNorm !== '') {
            $phLeadSt = $pdo->prepare("SELECT phone, seller_username FROM website_leads_crm WHERE TRIM(COALESCE(phone, '')) != '' AND event_id != ? AND TRIM(COALESCE(seller_username, '')) != '' AND LOWER(TRIM(seller_username)) != ?");
            $phLeadSt->execute([$eventId, $scopeLc]);
            foreach ($phLeadSt->fetchAll() as $phRow) {
                if (sc_crm_normalize_phone((string) ($phRow['phone'] ?? '')) === $prePhoneNorm) {
                    throw new RuntimeException('Forbidden: contact belongs to another seller');
                }
            }
        }

        if ($inVo !== '') {
            $rfOwnSt = $pdo->prepare('SELECT seller_username FROM reservations_fact WHERE UPPER(TRIM(voucher_no)) = UPPER(TRIM(?)) ORDER BY id DESC LIMIT 1');
            $rfOwnSt->execute([$inVo]);
            $rfOwnRow = $rfOwnSt->fetch();
            if ($rfOwnRow && strtolower(trim((string) ($rfOwnRow['seller_username'] ?? ''))) !== $scopeLc) {
                throw new RuntimeException('Forbidden: voucher belongs to another seller');
            }
            $wlVoSt = $pdo->prepare("SELECT 1 FROM website_leads_crm WHERE TRIM(linked_voucher_no) != '' AND UPPER(TRIM(linked_voucher_no)) = UPPER(TRIM(?)) AND event_id != ? AND LOWER(TRIM(COALESCE(seller_username, ''))) != ? LIMIT 1");
            $wlVoSt->execute([$inVo, $eventId, $scopeLc]);
            if ($wlVoSt->fetchColumn() !== false) {
                throw new RuntimeException('Forbidden: voucher belongs to another seller');
            }
            $thVoSt = $pdo->prepare("SELECT 1 FROM omnichannel_crm_threads WHERE TRIM(linked_voucher_no) != '' AND UPPER(TRIM(linked_voucher_no)) = UPPER(TRIM(?)) AND LOWER(TRIM(COALESCE(seller_username, ''))) != ? LIMIT 1");
            $thVoSt->execute([$inVo, $scopeLc]);
            if ($thVoSt->fetchColumn() !== false) {
                throw new RuntimeException('Forbidden: voucher belongs to another seller');
            }
        }
    }

    $paidAliases         = ['PAID', 'PAID_COMPLETED', 'SETTLED', 'COMPLETED_SETTLED', 'CLOSED_WON'];
    $reqStageIn          = trim((string) ($input['pipeline_stage'] ?? '')) ?: trim((string) ($input['status'] ?? ''));
    $reqStageNorm        = $reqStageIn !== '' ? sc_crm_normalize_stage($reqStageIn)['stage'] : '';
    $reqStatusUp         = strtoupper(trim((string) ($input['status'] ?? '')));
    $reqPaidIn           = max(0.0, (float) ($input['final_paid_eur'] ?? 0.0));
    $explicitPaidAttempt = ($reqStageNorm === 'Paid' || in_array($reqStatusUp, $paidAliases, true) || $reqPaidIn > 0.0);
    if ($explicitPaidAttempt && in_array(strtolower(trim($actorRole)), ['lara', 'hossam'], true)) {
        throw new RuntimeException('Forbidden: Lara and Hossam cannot ingest Paid leads or final_paid_eur > 0.');
    }
    if ($explicitPaidAttempt || $stagePair['stage'] === 'Paid' || $paidEur > 0.0) {
        $chkVos = [];
        if ($voNo !== '') {
            $chkVos[strtoupper($voNo)] = $voNo;
        }
        if ($existingVo !== '') {
            $chkVos[strtoupper($existingVo)] = $existingVo;
        }
        foreach ($chkVos as $chkVoRaw) {
            $vIngSt = $pdo->prepare('SELECT voucher_no, deposit_verification_status, deposit_receipt_no FROM reservations_fact WHERE UPPER(TRIM(voucher_no)) = UPPER(TRIM(?)) LIMIT 1');
            $vIngSt->execute([$chkVoRaw]);
            $vIngRow = $vIngSt->fetch();
            if ($vIngRow) {
                $ingDepSt  = strtoupper(trim((string) ($vIngRow['deposit_verification_status'] ?? '')));
                $ingDepRcp = trim((string) ($vIngRow['deposit_receipt_no'] ?? ''));
                if (in_array($ingDepSt, ['PENDING_ACCOUNTANT', 'REJECTED_TO_REST'], true) && $ingDepRcp === '') {
                    throw new RuntimeException(
                        'Voucher ' . (string) ($vIngRow['voucher_no'] ?? $chkVoRaw) . ' has an unverified ' . $ingDepSt . ' deposit status without a Treasury Receipt; cannot ingest Paid lead linked to it.'
                    );
                }
            }
        }
    }

    $startedTx = !$pdo->inTransaction();
    if ($startedTx) {
        $pdo->beginTransaction();
    }
    try {
    $stmt = $pdo->prepare(
        'INSERT OR REPLACE INTO website_leads_crm
         (event_id, received_at, lead_type, lang, guest_name, phone, email, interest_items,
          people, trip_date, hotel, room_no, cert_level, gear_sizes_json, estimated_eur, final_paid_eur,
          status, gclid, fbclid, utm_source, utm_campaign, assigned_to, linked_voucher_no,
          seller_username, sales_rep_code, pipeline_stage, channel, ttclid, msclkid, gbraid, wbraid,
          fbc, fbp, utm_medium, utm_term, utm_content, owner_agent, sla_due_at, last_touch_at, notes, thread_id, oct_synced_at)
         VALUES (?,?,?,?,?,?,?,?, ?,?,?,?,?,?,?,?, ?,?,?,?,?,?,?, ?,?,?,?,?,?,?,?, ?,?,?,?,?,?,?,?,?,?,?)'
    );
    $stmt->execute([
        $eventId,
        $existing ? (string) $existing['received_at'] : $now,
        $leadType,
        $lang,
        $guestName,
        $phone,
        $email,
        $interest,
        $people,
        $tripDate,
        $hotel,
        $roomNo,
        $certLevel,
        is_array($input['gear_sizes'] ?? null)
            ? (json_encode($input['gear_sizes'], JSON_UNESCAPED_UNICODE) ?: '{}')
            : (string) ($existing['gear_sizes_json'] ?? '{}'),
        $estEur,
        $paidEur,
        $stagePair['db_status'],
        (string) ($input['gclid'] ?? ($existing['gclid'] ?? '')),
        (string) ($input['fbclid'] ?? ($existing['fbclid'] ?? '')),
        (string) ($input['utm_source'] ?? ($existing['utm_source'] ?? '')),
        (string) ($input['utm_campaign'] ?? ($existing['utm_campaign'] ?? '')),
        strtoupper($owner),
        $voNo,
        $sellerUser,
        $sellerRep,
        $stagePair['stage'],
        $channel,
        (string) ($input['ttclid'] ?? ($existing['ttclid'] ?? '')),
        (string) ($input['msclkid'] ?? ($existing['msclkid'] ?? '')),
        (string) ($input['gbraid'] ?? ($existing['gbraid'] ?? '')),
        (string) ($input['wbraid'] ?? ($existing['wbraid'] ?? '')),
        (string) ($input['fbc'] ?? ($existing['fbc'] ?? '')),
        (string) ($input['fbp'] ?? ($existing['fbp'] ?? '')),
        (string) ($input['utm_medium'] ?? ($existing['utm_medium'] ?? '')),
        (string) ($input['utm_term'] ?? ($existing['utm_term'] ?? '')),
        (string) ($input['utm_content'] ?? ($existing['utm_content'] ?? '')),
        $owner,
        $existing && !empty($existing['sla_due_at']) ? (string) $existing['sla_due_at'] : $sla,
        $now,
        $notes,
        (int) ($existing['thread_id'] ?? 0),
        (string) ($existing['oct_synced_at'] ?? ''),
    ]);

    $tRes = sc_crm_upsert_thread_and_message($pdo, [
        'thread_id'          => (int) ($existing['thread_id'] ?? 0),
        'created_at'         => $now,
        'channel'            => $channel,
        'guest_name'         => $guestName,
        'phone'              => $phone,
        'email'              => $email,
        'external_sender_id' => (string) ($input['external_sender_id'] ?? ''),
        'lang'               => $lang,
        'pipeline_stage'     => $stagePair['stage'],
        'lead_event_id'      => $eventId,
        'linked_voucher_no'  => $voNo,
        'owner_agent'           => $owner,
        'seller_username'       => $sellerUser,
        'protect_existing_owner'=> true,
        'scope_seller_username' => $scopeSeller,
        'external_mid'          => 'ingest_' . $eventId . '_' . substr(sha1($notes . '|' . $interest), 0, 10),
        'direction'          => 'INBOUND',
        'sender_role'        => $actor === 'SYSTEM' ? 'GUEST' : 'SALES_STAFF',
        'sender_name'        => $guestName !== '' ? $guestName : $actor,
        'intent'             => 'lead_ingest',
        'body_text'          => $interest . ($notes !== '' ? ' — ' . $notes : ''),
        'attribution'        => [
            'gclid'        => (string) ($input['gclid'] ?? ''),
            'fbclid'       => (string) ($input['fbclid'] ?? ''),
            'ttclid'       => (string) ($input['ttclid'] ?? ''),
            'msclkid'      => (string) ($input['msclkid'] ?? ''),
            'utm_source'   => (string) ($input['utm_source'] ?? ''),
            'utm_campaign' => (string) ($input['utm_campaign'] ?? ''),
        ],
    ]);

    $pdo->prepare('UPDATE website_leads_crm SET thread_id = ? WHERE event_id = ?')
        ->execute([$tRes['thread_id'], $eventId]);

    sc_crm_log_event($pdo, [
        'created_at'    => $now,
        'lead_event_id' => $eventId,
        'thread_id'     => $tRes['thread_id'],
        'voucher_no'    => $voNo,
        'event_type'    => 'LEAD_INGESTED',
        'prev_stage'    => $existing ? (string) $existing['pipeline_stage'] : '',
        'new_stage'     => $stagePair['stage'],
        'actor'         => $actor,
        'actor_role'    => $actorRole,
        'amount_eur'    => $estEur,
        'details'       => ['channel' => $channel],
    ]);
    if ($startedTx && $pdo->inTransaction()) {
        $pdo->commit();
    }
    } catch (Throwable $e) {
        if ($startedTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    $fresh = sc_crm_find_lead($pdo, $eventId) ?? [];
    $fresh['wa_links'] = sc_crm_build_localized_wa_links($fresh);
    $clientCtas = $fresh['wa_links']['client_ctas'] ?? sc_booking_client_ctas($fresh);
    $sayedWa = sc_eng_sayed_dispatch_confirmation($fresh + [
        'source_label' => 'Omnichannel CRM (' . $channel . ')',
        'submitted_by' => $actor . ' (' . $actorRole . ')',
        'lara_reply'   => (string) ($input['lara_reply'] ?? ''),
    ], $pdo);

    return [
        'lead'                 => $fresh,
        'thread_id'            => $tRes['thread_id'],
        'event_id'             => $eventId,
        'client_ctas'          => $clientCtas,
        'eng_sayed_wa_url'     => $sayedWa['wa_url'],
        'eng_sayed_wa_number'  => $sayedWa['whatsapp_number'],
        'eng_sayed_wa_display' => $sayedWa['whatsapp_display'],
        'lara_wa_url'          => $sayedWa['lara_wa_url'] ?? '',
    ];
}

/**
 * Process queued Meta Messenger / Instagram / WhatsApp Cloud DM events from `handlers/lara_meta_webhook.php`
 * AFTER the file mutex `flock(LOCK_UN)` is released.
 *
 * @param list<array<string,mixed>> $events
 * @return array{processed:int,threads_touched:int,leads_upserted:int}
 */
function sc_crm_ingest_meta_dm_batch(PDO $pdo, array $events): array
{
    sc_crm_ensure_schema($pdo);
    if (!$events) {
        return ['processed' => 0, 'threads_touched' => 0, 'leads_upserted' => 0];
    }

    if (!function_exists('lara_detect_language')) {
        $brainFile = __DIR__ . '/lara_concierge_brain.php';
        if (is_file($brainFile)) {
            require_once $brainFile;
        }
    }

    $processed      = 0;
    $threadsTouched = [];
    $leadsUpserted  = 0;

    foreach ($events as $ev) {
        $kind      = (string) ($ev['kind'] ?? 'inbound');
        $rawCh     = strtolower((string) ($ev['channel'] ?? 'instagram_dm'));
        $channel   = match ($rawCh) {
            'instagram', 'instagram_dm'       => 'INSTAGRAM_DM',
            'messenger', 'facebook_messenger' => 'MESSENGER_DM',
            'whatsapp', 'whatsapp_cloud'      => 'WHATSAPP',
            default                           => 'INSTAGRAM_DM',
        };
        $extSender = trim((string) ($ev['external_sender_id'] ?? $ev['sender_id'] ?? ''));
        if ($extSender === '') {
            continue;
        }
        $nowIso = (string) ($ev['ts'] ?? gmdate('c'));
        $mid    = trim((string) ($ev['mid'] ?? ''));
        $text   = trim((string) ($ev['text'] ?? ''));

        if ($kind === 'human_echo') {
            $tRes = sc_crm_upsert_thread_and_message($pdo, [
                'created_at'         => $nowIso,
                'channel'            => $channel,
                'external_sender_id' => $extSender,
                'phone'              => $channel === 'WHATSAPP' ? $extSender : '',
                'pipeline_stage'     => 'Contacted',
                'owner_agent'        => 'sales_team',
                'human_muted_until'  => (int) ($ev['human_until'] ?? (time() + 172800)),
                'external_mid'       => $mid !== '' ? $mid : ('echo_' . sha1($extSender . '|' . $nowIso . '|' . $text)),
                'direction'          => 'OUTBOUND_HUMAN',
                'sender_role'        => 'HUMAN_ADMIN',
                'sender_name'        => 'Sea College Admin',
                'intent'             => 'human_takeover',
                'body_text'          => $text !== '' ? $text : '[Human admin reply — Lara muted 48h]',
            ]);
            $threadsTouched[$tRes['thread_id']] = true;
            $processed++;
            continue;
        }

        if ($text === '') {
            continue;
        }

        $lang = !empty($ev['lang'])
            ? (string) $ev['lang']
            : (function_exists('lara_detect_language') ? lara_detect_language($text) : 'en');
        $intent = !empty($ev['intent'])
            ? (string) $ev['intent']
            : (function_exists('lara_classify_intent') ? lara_classify_intent($text) : 'general');

        // Extract phone or email shared inside the DM body (excluding calendar dates & Sea College's own company numbers)
        $extractedPhone = $channel === 'WHATSAPP' ? $extSender : '';
        if ($extractedPhone !== '' && sc_crm_is_company_self_phone($extractedPhone)) {
            $extractedPhone = '';
        }
        if ($extractedPhone === '') {
            $phoneScanText = preg_replace(
                [
                    '/(?<![+\d.])\b20\d{2}[-\/.\x{2010}-\x{2015}](?:0?[1-9]|1[0-2])[-\/.\x{2010}-\x{2015}](?:0?[1-9]|[12]\d|3[01])\b(?![.\d])/u',
                    '/(?<![+\d.])\b(?:0?[1-9]|[12]\d|3[01])[-\/.\x{2010}-\x{2015}](?:0?[1-9]|1[0-2])[-\/.\x{2010}-\x{2015}]20\d{2}\b(?![.\d])/u',
                ],
                ' | ',
                $text
            ) ?? $text;
            $phoneScanText = sc_crm_strip_self_phones_from_text($phoneScanText);
            $phoneScanText = preg_replace('/(?<!\d)(\+?[\d.\-\x{2010}-\x{2015}()\h]{9,22})\h*\/\h*(\+?[\d.\-\x{2010}-\x{2015}()\h]{9,22})(?!\d)/u', '$1 | $2', $phoneScanText) ?? $phoneScanText;
            $trailingUnitRe = '/^\h*(?:(?:adults?|divers?|guests?|people|persons?|pax|pers\.?|kids?|children|nights?|days?|dives?|rooms?|boats?|tanks?|trips?|adulti|sub|subacquei|ospiti|persone|persona|bambini|notti|giorni|immersioni|camere|camera|erwachsene[n]?|taucher[n]?|gäste[n]?|gaeste[n]?|personen|person|kinder[n]?|nächte[n]?|naechte[n]?|tage[n]?|tauchgänge[n]?|tauchgaenge[n]?|zimmer[n]?|adultes?|plongeurs?|invités?|invites?|personnes?|enfants?|nuits?|jours?|plongées?|plongees?|chambres?|dorosłych|doroslych|nurków|nurkow|nurek|gości|gosci|osób|osob|osoby|osoba|dzieci|nocy|noce|dni|nurkowań|nurkowan|pokoi|pokoje|pokój|pokoj|взросл\p{L}*|чел\p{L}*|дайвер\p{L}*|гост\p{L}*|дет\p{L}*|ноч\p{L}*|дн\p{L}*|погруж\p{L}*|номер\p{L}*|комнат\p{L}*|بالغ\p{L}*|غواص\p{L}*|أشخاص|اشخاص|شخص|ضيوف|أطفال|اطفال|ليال\p{L}*|أيام|ايام|غطس\p{L}*|غرف\p{L}*|jan(?:uary)?|feb(?:ruary)?|mar(?:ch)?|apr(?:il)?|may|jun(?:e)?|jul(?:y)?|aug(?:ust)?|sep(?:t(?:ember)?)?|oct(?:ober)?|nov(?:ember)?|dec(?:ember)?|gennaio|febbraio|marzo|aprile|maggio|giugno|luglio|agosto|settembre|ottobre|novembre|dicembre|janvier|février|fevrier|mars|avril|mai|juin|juillet|août|aout|septembre|octobre|novembre|décembre|decembre|januar|jänner|jaenner|februar|märz|maerz|april|juni|juli|august|september|oktober|november|dezember|stycz\p{L}*|lut\p{L}*|marc\p{L}*|marz\p{L}*|kwietn\p{L}*|kwiecie\p{L}*|maj\p{L}*|czerwc\p{L}*|czerwiec|lipc\p{L}*|lipiec|sierpn\p{L}*|sierpie\p{L}*|wrze\p{L}*|paździer\p{L}*|pazdzier\p{L}*|listopad\p{L}*|grudn\p{L}*|grudzie\p{L}*|январ\p{L}*|феврал\p{L}*|март\p{L}*|апрел\p{L}*|ма[йя]|июн\p{L}*|июл\p{L}*|август\p{L}*|сентябр\p{L}*|октябр\p{L}*|ноябр\p{L}*|декабр\p{L}*|يناير|فبراير|مارس|أبريل|ابريل|مايو|يونيو|يوليو|أغسطس|اغسطس|سبتمبر|أكتوبر|اكتوبر|نوفمبر|ديسمبر)(?=$|[^\p{L}])|(?:人|位|名|个|间|晚|天|潜|月|成人|大人|儿童|潜水员)(?=$|[^a-zA-Z0-9]))/iu';
            $dmPhoneRe = '/(?<!\d)(\+\d[\d\h.\-\/\x{2010}-\x{2015}()]{7,24}\d|00\d[\d\h.\-\/\x{2010}-\x{2015}()]{7,24}\d|01[0125][\d\h.\-\/\x{2010}-\x{2015}()]{6,16}\d)(?!(?:\d|[.\-\/\x{2010}-\x{2015}]\h*\d))/u';
            if (preg_match_all($dmPhoneRe, $phoneScanText, $pms, PREG_OFFSET_CAPTURE)) {
                foreach ($pms[1] as $matchPair) {
                    $rawMatch = (string) $matchPair[0];
                    $matchEnd = (int) $matchPair[1] + strlen($rawMatch);
                    $afterMatch = mb_strcut($phoneScanText, $matchEnd, 64, 'UTF-8');
                    if (preg_match('/^(.*\S)\h+(202\d(?:[\/.\-](?:0?[1-9]|1[0-2]))?)$/u', $rawMatch, $ym) && preg_match('/^(?:$|\s|[.,;!?:\)\/\-年])/u', $afterMatch)) {
                        if (strlen((string) preg_replace('/\D+/', '', $ym[1])) >= 9) {
                            $rawMatch = $ym[1];
                        }
                    } elseif (preg_match($trailingUnitRe, $afterMatch) && preg_match('/^(.*\S)\h+\d{1,2}$/u', $rawMatch, $tm)) {
                        if (strlen((string) preg_replace('/\D+/', '', $tm[1])) >= 9) {
                            $rawMatch = $tm[1];
                        }
                    }
                    $parts = (str_contains($rawMatch, '/') && strlen((string) preg_replace('/\D+/', '', $rawMatch)) > 15)
                        ? explode('/', $rawMatch)
                        : [$rawMatch];
                    foreach ($parts as $part) {
                        if (sc_crm_is_company_self_phone($part)) {
                            continue;
                        }
                        $candDigits = sc_crm_normalize_phone($part);
                        if (strlen($candDigits) >= 9 && strlen($candDigits) <= 15) {
                            $extractedPhone = '+' . $candDigits;
                            break 2;
                        }
                    }
                }
            }
        }
        $extractedEmail = '';
        if (preg_match('/[a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,}/', $text, $em)) {
            $extractedEmail = strtolower($em[0]);
        }

        $guestLabel = trim((string) ($ev['guest_name'] ?? ''));
        if ($guestLabel === '') {
            $prefixLabel = $channel === 'INSTAGRAM_DM' ? 'Instagram Guest' : ($channel === 'MESSENGER_DM' ? 'Messenger Guest' : 'WhatsApp Guest');
            $guestLabel  = $prefixLabel . ' #' . substr($extSender, -5);
        }

        $hasLaraReply = !empty($ev['lara_reply']);
        $targetStage  = $hasLaraReply ? 'Contacted' : 'New';
        $leadEventId  = 'dm_' . strtolower(substr($channel, 0, 2)) . '_' . preg_replace('/[^a-zA-Z0-9]/', '', $extSender);

        $bookingIntents = ['courses', 'beginner', 'certified', 'private_boat', 'hotel_pickup', 'checkin_currency'];
        $shouldUpsertLead = $extractedPhone !== '' || $extractedEmail !== '' || in_array($intent, $bookingIntents, true);

        $tRes = sc_crm_upsert_thread_and_message($pdo, [
            'created_at'         => $nowIso,
            'channel'            => $channel,
            'guest_name'         => $guestLabel,
            'phone'              => $extractedPhone,
            'email'              => $extractedEmail,
            'external_sender_id' => $extSender,
            'lang'               => $lang,
            'pipeline_stage'     => $targetStage,
            'lead_event_id'      => $shouldUpsertLead ? $leadEventId : '',
            'owner_agent'        => 'lara',
            'external_mid'       => $mid !== '' ? $mid : ('dm_in_' . sha1($extSender . '|' . $nowIso . '|' . $text)),
            'direction'          => 'INBOUND',
            'sender_role'        => 'GUEST',
            'sender_name'        => $guestLabel,
            'intent'             => $intent,
            'body_text'          => $text,
            'attribution'        => [
                'utm_source' => strtolower($channel),
            ],
        ]);
        $threadsTouched[$tRes['thread_id']] = true;
        $processed++;

        if ($hasLaraReply) {
            $outMid = trim((string) ($ev['out_mid'] ?? ''));
            sc_crm_upsert_thread_and_message($pdo, [
                'thread_id'          => $tRes['thread_id'],
                'created_at'         => $nowIso,
                'channel'            => $channel,
                'external_sender_id' => $extSender,
                'lang'               => $lang,
                'pipeline_stage'     => 'Contacted',
                'owner_agent'        => 'lara',
                'external_mid'       => $outMid !== '' ? $outMid : ('dm_lara_' . sha1($extSender . '|' . $nowIso . '|' . (string) $ev['lara_reply'])),
                'direction'          => 'OUTBOUND_AI',
                'sender_role'        => 'LARA_AI',
                'sender_name'        => 'Lara AI Concierge',
                'intent'             => $intent,
                'body_text'          => (string) $ev['lara_reply'],
            ]);
        }

        if ($shouldUpsertLead) {
            $interestMap = [
                'courses'          => 'PADI Course Inquiry (' . $channel . ')',
                'beginner'         => 'Beginner Intro / Snorkeling Boat (' . $channel . ')',
                'certified'        => 'Certified Red Sea Diving (' . $channel . ')',
                'private_boat'     => 'Private Yacht / Speedboat Charter (' . $channel . ')',
                'hotel_pickup'     => 'Hotel Pickup & Booking (' . $channel . ')',
                'checkin_currency' => 'Booking & Currency / Check-In (' . $channel . ')',
            ];
            $estMap = [
                'courses'      => 400.0,
                'beginner'     => 85.0,
                'certified'    => 170.0,
                'private_boat' => 550.0,
            ];
            sc_crm_ingest_lead_unified($pdo, [
                'event_id'           => $leadEventId,
                'received_at'        => $nowIso,
                'lead_type'          => $channel . '_LEAD',
                'channel'            => $channel,
                'lang'               => $lang,
                'guest_name'         => $guestLabel,
                'phone'              => $extractedPhone,
                'email'              => $extractedEmail,
                'external_sender_id' => $extSender,
                'interest_items'     => $interestMap[$intent] ?? ('Direct Message Inquiry (' . $channel . ')'),
                'estimated_eur'      => $estMap[$intent] ?? 0.0,
                'pipeline_stage'     => $targetStage,
                'utm_source'         => strtolower($channel),
                'owner_agent'        => 'lara',
                'notes'              => mb_substr($text, 0, 400, 'UTF-8'),
                'lara_reply'         => $hasLaraReply ? mb_substr((string) $ev['lara_reply'], 0, 240, 'UTF-8') : '',
            ], 'LARA_WEBHOOK', 'lara');
            $leadsUpserted++;
        }
    }

    return [
        'processed'       => $processed,
        'threads_touched' => count($threadsTouched),
        'leads_upserted'  => $leadsUpserted,
    ];
}

/**
 * Append a message or internal staff note to an existing thread (or lead's thread).
 */
function sc_crm_append_message(PDO $pdo, array $spec, string $actor = 'SYSTEM', string $actorRole = 'sales_team'): array
{
    sc_crm_ensure_schema($pdo);

    $threadId = (int) ($spec['thread_id'] ?? 0);
    $leadEvId = trim((string) ($spec['lead_event_id'] ?? $spec['event_id'] ?? ''));
    $leadRow  = null;

    if ($leadEvId !== '') {
        $leadRow = sc_crm_find_lead($pdo, $leadEvId);
        if ($leadRow && $threadId <= 0) {
            $threadId = (int) ($leadRow['thread_id'] ?? 0);
            $leadEvId = (string) $leadRow['event_id'];
        }
    } elseif ($threadId > 0) {
        $tSt = $pdo->prepare('SELECT lead_event_id FROM omnichannel_crm_threads WHERE id = ? LIMIT 1');
        $tSt->execute([$threadId]);
        $linkedEv = (string) ($tSt->fetchColumn() ?: '');
        if ($linkedEv !== '') {
            $leadRow  = sc_crm_find_lead($pdo, $linkedEv);
            $leadEvId = $linkedEv;
        }
    }

    $body = trim((string) ($spec['body_text'] ?? $spec['message'] ?? ''));
    if ($body === '') {
        throw new InvalidArgumentException('Message body_text is required');
    }

    $direction  = strtoupper(trim((string) ($spec['direction'] ?? 'INTERNAL_NOTE')));
    if (!in_array($direction, ['INBOUND', 'OUTBOUND_AI', 'OUTBOUND_HUMAN', 'INTERNAL_NOTE'], true)) {
        $direction = 'INTERNAL_NOTE';
    }
    $senderRole = strtoupper(trim((string) ($spec['sender_role'] ?? ($direction === 'OUTBOUND_AI' ? 'LARA_AI' : 'SALES_STAFF'))));
    $channel    = strtoupper(trim((string) ($spec['channel'] ?? ($direction === 'INTERNAL_NOTE' ? 'INTERNAL_NOTE' : 'WHATSAPP'))));
    $now        = gmdate('c');

    $scopeSeller = trim((string) ($spec['_scope_seller_username'] ?? ''));
    if ($threadId > 0) {
        $thChkSt = $pdo->prepare('SELECT id, lead_event_id, seller_username FROM omnichannel_crm_threads WHERE id = ? LIMIT 1');
        $thChkSt->execute([$threadId]);
        $thChkRow = $thChkSt->fetch();
        if ($thChkRow) {
            $tEv = trim((string) ($thChkRow['lead_event_id'] ?? ''));
            $tSel = trim((string) ($thChkRow['seller_username'] ?? ''));
            if ($scopeSeller !== '' && strtolower($tSel) !== strtolower($scopeSeller)) {
                throw new RuntimeException('Forbidden: thread belongs to another seller');
            }
            if ($leadRow && $tEv !== '' && $tEv !== (string) $leadRow['event_id']) {
                throw new RuntimeException('Forbidden: thread/lead mismatch');
            }
            if ($leadRow && $tSel !== '' && trim((string) ($leadRow['seller_username'] ?? '')) !== '' && strtolower($tSel) !== strtolower(trim((string) $leadRow['seller_username']))) {
                throw new RuntimeException('Forbidden: thread/lead seller mismatch');
            }
        } elseif ($scopeSeller !== '') {
            throw new RuntimeException('Forbidden: thread not accessible');
        }
    }

    $tRes = sc_crm_upsert_thread_and_message($pdo, [
        'thread_id'             => $threadId,
        'created_at'            => $now,
        'channel'               => $leadRow ? (string) $leadRow['channel'] : ($channel === 'INTERNAL_NOTE' ? 'WEBSITE_FORM' : $channel),
        'message_channel'       => $channel,
        'guest_name'            => $leadRow ? (string) $leadRow['guest_name'] : (string) ($spec['guest_name'] ?? ''),
        'phone'                 => $leadRow ? (string) $leadRow['phone'] : (string) ($spec['phone'] ?? ''),
        'email'                 => $leadRow ? (string) $leadRow['email'] : (string) ($spec['email'] ?? ''),
        'lang'                  => $leadRow ? (string) $leadRow['lang'] : (string) ($spec['lang'] ?? 'en'),
        'pipeline_stage'        => $leadRow ? (string) $leadRow['pipeline_stage'] : 'Contacted',
        'lead_event_id'         => $leadEvId,
        'protect_existing_owner'=> true,
        'scope_seller_username' => $scopeSeller,
        'direction'             => $direction,
        'sender_role'           => $senderRole,
        'sender_name'           => (string) ($spec['sender_name'] ?? $actor),
        'intent'                => (string) ($spec['intent'] ?? strtolower($direction)),
        'body_text'             => $body,
        'external_mid'          => !empty($spec['external_mid']) ? (string) $spec['external_mid'] : null,
    ]);

    if ($leadRow) {
        $nextStage = (string) $leadRow['pipeline_stage'];
        if ($nextStage === 'New' && in_array($direction, ['OUTBOUND_HUMAN', 'OUTBOUND_AI'], true)) {
            $nextStage = 'Contacted';
        }
        $stageMap = sc_crm_normalize_stage($nextStage);
        $newNotes = (string) ($leadRow['notes'] ?? '');
        if ($direction === 'INTERNAL_NOTE') {
            $prefix   = '[' . substr($now, 0, 16) . ' ' . $actor . '] ';
            $newNotes = trim($newNotes . ($newNotes !== '' ? "\n" : '') . $prefix . $body);
        }
        $pdo->prepare(
            'UPDATE website_leads_crm
             SET pipeline_stage = ?, status = ?, last_touch_at = ?, notes = ?, thread_id = ?
             WHERE id = ?'
        )->execute([$stageMap['stage'], $stageMap['db_status'], $now, $newNotes, $tRes['thread_id'], (int) $leadRow['id']]);
    }

    return $tRes;
}

/**
 * Find a `website_leads_crm` row by `event_id`, numeric `id`, or `linked_voucher_no`.
 */
function sc_crm_find_lead(PDO $pdo, string $eventIdOrId): ?array
{
    sc_crm_ensure_schema($pdo);
    $key = trim($eventIdOrId);
    if ($key === '') {
        return null;
    }
    $st = $pdo->prepare('SELECT * FROM website_leads_crm WHERE event_id = ? LIMIT 1');
    $st->execute([$key]);
    $row = $st->fetch();
    if ($row) {
        return $row;
    }
    if (ctype_digit($key)) {
        $st = $pdo->prepare('SELECT * FROM website_leads_crm WHERE id = ? LIMIT 1');
        $st->execute([(int) $key]);
        $row = $st->fetch();
        if ($row) {
            return $row;
        }
    }
    $st = $pdo->prepare("SELECT * FROM website_leads_crm WHERE TRIM(linked_voucher_no) != '' AND UPPER(TRIM(linked_voucher_no)) = UPPER(TRIM(?)) ORDER BY id DESC LIMIT 1");
    $st->execute([$key]);
    $row = $st->fetch();
    return $row ?: null;
}

/**
 * Update a CRM lead's 5-stage pipeline state (`New`, `Contacted`, `Qualified`, `Confirmed`, `Paid`).
 */
function sc_crm_update_lead_stage(PDO $pdo, string $eventIdOrId, string $targetStage, array $opts = [], string $actor = 'SYSTEM', string $actorRole = 'sales_team'): array
{
    if (trim($eventIdOrId) === '') {
        throw new InvalidArgumentException('event_id or lead_id is required');
    }
    $lead = sc_crm_find_lead($pdo, $eventIdOrId);
    if (!$lead) {
        throw new RuntimeException('CRM lead not found: ' . $eventIdOrId);
    }

    $pair = sc_crm_normalize_stage($targetStage);
    if ($pair['stage'] === 'Paid') {
        if (in_array(strtolower(trim($actorRole)), ['lara', 'hossam'], true)) {
            throw new RuntimeException('Forbidden: Lara and Hossam cannot advance leads to Paid.');
        }
        return sc_crm_mark_lead_or_voucher_paid($pdo, [
            'event_id'       => (string) $lead['event_id'],
            'final_paid_eur' => (float) ($opts['final_paid_eur'] ?? ($lead['final_paid_eur'] > 0 ? $lead['final_paid_eur'] : ($lead['estimated_eur'] > 0 ? $lead['estimated_eur'] : 85.0))),
            'notes'          => (string) ($opts['notes'] ?? ''),
        ], $actor, $actorRole);
    }

    $prevStage = (string) ($lead['pipeline_stage'] ?? 'New');
    $now       = gmdate('c');
    $noteAdd   = trim((string) ($opts['notes'] ?? ''));
    $notes     = (string) ($lead['notes'] ?? '');
    if ($noteAdd !== '') {
        $notes = trim($notes . ($notes !== '' ? "\n" : '') . '[' . substr($now, 0, 16) . ' ' . $actor . '] ' . $noteAdd);
    }

    $pdo->prepare(
        'UPDATE website_leads_crm
         SET pipeline_stage = ?, status = ?, last_touch_at = ?, notes = ?
         WHERE id = ?'
    )->execute([$pair['stage'], $pair['db_status'], $now, $notes, (int) $lead['id']]);

    if (!empty($lead['thread_id'])) {
        $pdo->prepare('UPDATE omnichannel_crm_threads SET pipeline_stage = ?, updated_at = ? WHERE id = ?')
            ->execute([$pair['stage'], $now, (int) $lead['thread_id']]);
    }

    sc_crm_log_event($pdo, [
        'created_at'    => $now,
        'lead_event_id' => (string) $lead['event_id'],
        'thread_id'     => (int) ($lead['thread_id'] ?? 0),
        'voucher_no'    => (string) ($lead['linked_voucher_no'] ?? ''),
        'event_type'    => 'STAGE_CHANGED',
        'prev_stage'    => $prevStage,
        'new_stage'     => $pair['stage'],
        'actor'         => $actor,
        'actor_role'    => $actorRole,
        'amount_eur'    => (float) ($lead['estimated_eur'] ?? 0.0),
        'details'       => $noteAdd !== '' ? ['notes' => $noteAdd] : [],
    ]);

    $fresh = sc_crm_find_lead($pdo, (string) $lead['event_id']) ?? $lead;
    $fresh['wa_links'] = sc_crm_build_localized_wa_links($fresh);
    $clientCtas = $fresh['wa_links']['client_ctas'] ?? sc_booking_client_ctas($fresh);
    $out = [
        'lead'        => $fresh,
        'prev_stage'  => $prevStage,
        'new_stage'   => $pair['stage'],
        'client_ctas' => $clientCtas,
    ];
    if ($pair['stage'] === 'Confirmed' || !empty($fresh['linked_voucher_no'])) {
        $sayedWa = sc_eng_sayed_dispatch_confirmation($fresh + [
            'source_label'   => 'CRM Stage Updated -> ' . $pair['stage'],
            'submitted_by'   => $actor . ' (' . $actorRole . ')',
            'workflow_stage' => $pair['stage'],
        ], $pdo);
        $out['eng_sayed_wa_url']     = $sayedWa['wa_url'];
        $out['eng_sayed_wa_number']  = $sayedWa['whatsapp_number'];
        $out['eng_sayed_wa_display'] = $sayedWa['whatsapp_display'];
        $out['lara_wa_url']          = $sayedWa['lara_wa_url'] ?? '';
    }
    return $out;
}

/**
 * Assign a CRM lead to an AI agent or human sales rep.
 */
function sc_crm_assign_lead(PDO $pdo, string $eventIdOrId, string $ownerAgent, string $sellerToken = '', string $actor = 'SYSTEM', string $actorRole = 'sales_team'): array
{
    $lead = sc_crm_find_lead($pdo, $eventIdOrId);
    if (!$lead) {
        throw new RuntimeException('CRM lead not found: ' . $eventIdOrId);
    }

    $owner = trim($ownerAgent) !== '' ? trim($ownerAgent) : 'sales_team';
    $sellerUser = (string) ($lead['seller_username'] ?? '');
    $sellerRep  = (string) ($lead['sales_rep_code'] ?? '');

    if ($sellerToken !== '' && function_exists('sc_erp_resolve_seller')) {
        $resolved = sc_erp_resolve_seller($pdo, $sellerToken);
        if ($resolved) {
            $sellerUser = (string) $resolved['username'];
            $sellerRep  = (string) $resolved['rep_scope'];
            if ($ownerAgent === '') {
                $owner = $sellerUser;
            }
        }
    }

    $now = gmdate('c');
    $pdo->prepare(
        'UPDATE website_leads_crm
         SET owner_agent = ?, assigned_to = ?, seller_username = ?, sales_rep_code = ?, last_touch_at = ?
         WHERE id = ?'
    )->execute([$owner, strtoupper($owner), $sellerUser, $sellerRep, $now, (int) $lead['id']]);

    if (!empty($lead['thread_id'])) {
        $pdo->prepare('UPDATE omnichannel_crm_threads SET owner_agent = ?, seller_username = ?, updated_at = ? WHERE id = ?')
            ->execute([$owner, $sellerUser, $now, (int) $lead['thread_id']]);
    }

    sc_crm_log_event($pdo, [
        'created_at'    => $now,
        'lead_event_id' => (string) $lead['event_id'],
        'thread_id'     => (int) ($lead['thread_id'] ?? 0),
        'voucher_no'    => (string) ($lead['linked_voucher_no'] ?? ''),
        'event_type'    => 'ASSIGNED',
        'prev_stage'    => (string) $lead['pipeline_stage'],
        'new_stage'     => (string) $lead['pipeline_stage'],
        'actor'         => $actor,
        'actor_role'    => $actorRole,
        'details'       => ['owner_agent' => $owner, 'seller_username' => $sellerUser],
    ]);

    $fresh = sc_crm_find_lead($pdo, (string) $lead['event_id']) ?? $lead;
    $fresh['wa_links'] = sc_crm_build_localized_wa_links($fresh);
    return ['lead' => $fresh];
}

/**
 * Issue and link a `WEB-*` digital voucher in `reservations_fact` from a CRM lead, advancing stage to `Confirmed`.
 */
function sc_crm_issue_voucher_from_lead(PDO $pdo, string $eventIdOrId, array $overrides = [], string $actor = 'SYSTEM', string $actorRole = 'sales_team'): array
{
    $lead = sc_crm_find_lead($pdo, $eventIdOrId);
    if (!$lead) {
        throw new RuntimeException('CRM lead not found: ' . $eventIdOrId);
    }

    $eventId = (string) $lead['event_id'];
    $origVo  = trim((string) ($lead['linked_voucher_no'] ?? ''));
    $voNo    = $origVo;
    $existingRow = null;
    if ($voNo !== '') {
        $chkOrig = $pdo->prepare('SELECT id, voucher_no, qr_token, deposit_verification_status, deposit_receipt_no FROM reservations_fact WHERE UPPER(TRIM(voucher_no)) = UPPER(TRIM(?)) LIMIT 1');
        $chkOrig->execute([$voNo]);
        $existingRow = $chkOrig->fetch() ?: null;
        if ($existingRow) {
            $voNo = (string) $existingRow['voucher_no'];
            $exDepSt  = strtoupper(trim((string) ($existingRow['deposit_verification_status'] ?? '')));
            $exDepRcp = trim((string) ($existingRow['deposit_receipt_no'] ?? ''));
            if (
                (string) ($lead['pipeline_stage'] ?? '') === 'Paid'
                && in_array($exDepSt, ['PENDING_ACCOUNTANT', 'REJECTED_TO_REST'], true)
                && $exDepRcp === ''
            ) {
                throw new RuntimeException(
                    'Voucher ' . $voNo . ' has an unverified ' . $exDepSt . ' deposit status without a Treasury Receipt; cannot re-issue voucher for a Paid lead.'
                );
            }
        }
    }
    if (!$existingRow && ($voNo === '' || !preg_match('/^(WEB|SLB|VIP|TRIAL)-/i', $voNo))) {
        $voNo = 'WEB-' . strtoupper(substr(preg_replace('/[^a-zA-Z0-9]/', '', $eventId), -8));
        if (strlen($voNo) < 8) {
            $voNo = 'WEB-' . strtoupper(bin2hex(random_bytes(4)));
        }
    }

    $tripDt = trim((string) ($overrides['trip_date'] ?? $lead['trip_date'] ?? ''));
    if ($tripDt === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tripDt)) {
        $tripDt = gmdate('Y-m-d');
    }
    $people   = max(1, (int) ($overrides['people'] ?? $lead['people'] ?? 1));
    $hotel    = trim((string) ($overrides['hotel'] ?? $lead['hotel'] ?? 'Online Direct'));
    $roomNo   = trim((string) ($overrides['room_no'] ?? $lead['room_no'] ?? ''));
    $hasTripOverride = isset($overrides['trip_name']) && is_scalar($overrides['trip_name']) && trim((string) $overrides['trip_name']) !== '';
    $rawTName = trim((string) ($hasTripOverride ? $overrides['trip_name'] : ($lead['interest_items'] ?? 'Website Booking')));
    if (function_exists('sc_erp_scrub_utf8')) {
        $rawTName = sc_erp_scrub_utf8($rawTName);
    }
    $rawTName = trim((string) preg_replace('/^(?:(?:re|fwd?|aw)\s*:\s*)+/iu', '', $rawTName));
    $tripName = mb_substr($rawTName !== '' ? $rawTName : 'Website Booking', 0, 120, 'UTF-8');

    $diverEvalInput = array_merge($lead, [
        'trip_name'       => $tripName,
        'trip'            => $tripName,
        'interest_items'  => $tripName,
        'interest'        => $tripName,
        'subject'         => $tripName,
        'booking_summary' => $tripName,
    ]);
    if ($hasTripOverride) {
        $hasExplicitDiveOverride = isset($overrides['is_diver_trip'])
            || isset($overrides['diver'])
            || !empty($overrides['dives_pax'])
            || !empty($overrides['intro1_pax'])
            || !empty($overrides['intro2_pax'])
            || !empty($overrides['divers_count'])
            || !empty($overrides['cert_level'])
            || !empty($overrides['level']);
        $tripAloneIsDiver = sc_booking_is_diver_trip(['trip_name' => $tripName] + $overrides);
        if (!$tripAloneIsDiver && !$hasExplicitDiveOverride) {
            unset(
                $diverEvalInput['cert_level'], $diverEvalInput['level'],
                $diverEvalInput['cert_agency'], $diverEvalInput['cert_number'],
                $diverEvalInput['logged_dives'], $diverEvalInput['last_dive_date'],
                $diverEvalInput['wetsuit_size'], $diverEvalInput['bcd_size'],
                $diverEvalInput['cart'], $diverEvalInput['dives_pax'],
                $diverEvalInput['intro1_pax'], $diverEvalInput['intro2_pax'],
                $diverEvalInput['divers_count'], $diverEvalInput['is_diver_trip'],
                $diverEvalInput['diver']
            );
        }
    }
    $diverEvalInput = array_merge($diverEvalInput, $overrides, [
        'trip_name'      => $tripName,
        'interest_items' => $tripName,
        'interest'       => $tripName,
        'subject'        => $tripName,
    ]);
    $isDiverLead = sc_booking_is_diver_trip($diverEvalInput);

    $eur      = max(0.0, (float) ($overrides['estimated_eur'] ?? $lead['estimated_eur'] ?? 0.0));
    $effEur   = $eur > 0.0 ? $eur : round(55.0 * $people, 2);

    $fx      = function_exists('sc_erp_fx_rates') ? sc_erp_fx_rates($pdo) : ['EUR' => 57.0];
    $eurRate = (float) ($fx['EUR'] ?? 57.0);
    [$wk, $mo, $qr, $yr] = function_exists('sc_erp_period_parts')
        ? sc_erp_period_parts($tripDt)
        : [gmdate('Y-\WW'), substr($tripDt, 0, 7), substr($tripDt, 0, 4) . '-Q4', (int) substr($tripDt, 0, 4)];

    $revEgp  = round($effEur * $eurRate, 2);
    $cogsEgp = round($revEgp * 0.36, 2);
    $profEgp = round($revEgp - $cogsEgp, 2);
    $qrTok   = ($existingRow && !empty($existingRow['qr_token']))
        ? (string) $existingRow['qr_token']
        : ('QR-' . strtoupper(substr(hash('sha256', $voNo . ':' . $eventId), 0, 12)));

    if (!$existingRow) {
        $chkV = $pdo->prepare('SELECT id, voucher_no, qr_token FROM reservations_fact WHERE UPPER(TRIM(voucher_no)) = UPPER(TRIM(?)) LIMIT 1');
        $chkV->execute([$voNo]);
        $existingRow = $chkV->fetch() ?: null;
    }
    $existingVid = (int) ($existingRow['id'] ?? 0);
    if ($existingVid === 0 && function_exists('sc_erp_find_existing_client_activity_reservation')) {
        $dupMatch = sc_erp_find_existing_client_activity_reservation($pdo, [
            'trip_date'   => $tripDt,
            'guest_name'  => (string) ($lead['guest_name'] ?? ''),
            'guest_phone' => (string) ($lead['phone'] ?? ''),
            'guest_email' => (string) ($lead['email'] ?? ''),
            'trip_name'   => $tripName,
            'notes'       => (string) ($lead['notes'] ?? ''),
            'is_online'   => true,
        ]);
        if ($dupMatch) {
            $existingVid = (int) $dupMatch['id'];
            $voNo        = (string) $dupMatch['voucher_no'];
            if (!empty($dupMatch['qr_token'])) {
                $qrTok = (string) $dupMatch['qr_token'];
            }
        }
    }

    $sellerUser = trim((string) ($lead['seller_username'] ?? ''));
    $seller     = ($sellerUser !== '' && function_exists('sc_erp_resolve_seller')) ? sc_erp_resolve_seller($pdo, $sellerUser) : null;

    if ($existingVid === 0) {
        $commInfo = [
            'seller_username'   => '',
            'commission_egp'    => 0.0,
            'commission_type'   => 'NONE',
            'commission_status' => 'NONE',
        ];
        $sellerType = 'ONLINE_DIRECT';
        if ($seller && function_exists('sc_erp_record_seller_commission')) {
            $sellerType = 'HOTEL_SELLER';
            $commInfo   = sc_erp_record_seller_commission($pdo, [
                'seller_token'      => (string) $seller['username'],
                'sale_mode'         => 'WEBSITE_QR_10',
                'tx_date'           => $tripDt,
                'voucher_no'        => $voNo,
                'lead_event_id'     => $eventId,
                'guest_name'        => (string) ($lead['guest_name'] ?: 'Website Guest'),
                'product_name'      => $tripName,
                'pax'               => $people,
                'gross_amount_egp'  => $revEgp,
                'supplier_cost_egp' => 0.0,
                'status'            => 'PENDING_EXECUTION',
                'source_channel'    => 'LIVE_WEBSITE_QR',
                'branch_code'       => (string) ($seller['branch_scope'] ?: 'WEBSITE'),
                'notes'             => 'Omnichannel CRM Voucher (' . (string) ($lead['lang'] ?? 'en') . ')',
            ]);
        }

        $snorkPax    = $isDiverLead ? 0 : $people;
        $divesPax    = $isDiverLead ? $people : 0;

        $vStmt = $pdo->prepare(
            'INSERT INTO reservations_fact
             (voucher_no, qr_token, trip_date, period_week, period_month, period_quarter, period_year,
              branch_code, channel, hotel_name, pickup_zone, room_no, nationality, pickup_time,
              trip_name, product_category, adults, children, infants, total_pax,
              snork_pax, intro1_pax, intro2_pax, dives_pax, divers_names, guest_phone, guest_email,
              sales_rep, executor, client_agency, rest_egp, rest_usd, rest_eur, rest_gbp, rest_egp_equiv,
              estimated_revenue_egp, estimated_cogs_egp, estimated_profit_egp, vessel_code,
              boarding_status, payment_status, source_file,
              seller_type, seller_username, seller_commission_egp, commission_type, commission_status,
              booked_adults, booked_children, booked_infants, booked_total_egp, workflow_stage)
             VALUES (?,?,?,?,?,?,?, ?,?,?,?,?,?,?, ?,?,?,?,?,?, ?,0,0,?,?,?,?, ?,?,?, 0,0,?,0,?, ?,?,?, ?,?,?,?, ?,?,?,?,?, ?,?,?,?,?)'
        );
        $vStmt->execute([
            $voNo, $qrTok, $tripDt, $wk, $mo, $qr, $yr,
            $seller ? (string) ($seller['branch_scope'] ?: 'WEBSITE') : 'WEBSITE',
            'WEBSITE_ONLINE',
            $hotel !== '' ? $hotel : 'Online Direct',
            '',
            $roomNo,
            strtoupper((string) ($lead['lang'] ?? 'EN')),
            '07:45',
            $tripName !== '' ? $tripName : 'Website Booking',
            'WEBSITE_DIRECT_BOOKING',
            $people, 0, 0, $people,
            $snorkPax,
            $divesPax,
            function_exists('sc_erp_scrub_utf8') ? sc_erp_scrub_utf8((string) ($lead['guest_name'] ?? 'Guest')) : (string) ($lead['guest_name'] ?? 'Guest'),
            (string) ($lead['phone'] ?? ''),
            (string) ($lead['email'] ?? ''),
            $seller ? (string) $seller['rep_scope'] : 'WEBSITE',
            'SEA COLLEGE',
            'WEBSITE_DIRECT',
            $effEur, $revEgp,
            $revEgp, $cogsEgp, $profEgp,
            '', 'BOOKED', 'OPEN_REST', 'LIVE_WEBSITE_FORM',
            $sellerType,
            $commInfo['seller_username'],
            $commInfo['commission_egp'],
            $commInfo['commission_type'],
            $commInfo['commission_status'],
            $people, 0, 0, $revEgp,
            $seller ? 'AWAITING_SELLER_CONFIRM' : 'CONFIRMED_OPS',
        ]);
        $existingVid = (int) $pdo->lastInsertId();
    }

    $prevStage = (string) ($lead['pipeline_stage'] ?? 'New');
    $nextStage = $prevStage === 'Paid' ? 'Paid' : 'Confirmed';
    $nextDbSt  = $nextStage === 'Paid' ? 'PAID_COMPLETED' : 'VOUCHER_ISSUED';
    $now       = gmdate('c');

    $effInterestItems = $hasTripOverride ? $tripName : (string) (($lead['interest_items'] ?? '') !== '' ? $lead['interest_items'] : $tripName);
    $pdo->prepare(
        'UPDATE website_leads_crm
         SET linked_voucher_no = ?, interest_items = ?, estimated_eur = ?, trip_date = ?, people = ?, hotel = ?, room_no = ?,
             pipeline_stage = ?, status = ?, last_touch_at = ?
         WHERE id = ?'
    )->execute([$voNo, $effInterestItems, $effEur, $tripDt, $people, $hotel, $roomNo, $nextStage, $nextDbSt, $now, (int) $lead['id']]);

    if (!empty($lead['thread_id'])) {
        $pdo->prepare('UPDATE omnichannel_crm_threads SET linked_voucher_no = ?, pipeline_stage = ?, updated_at = ? WHERE id = ?')
            ->execute([$voNo, $nextStage, $now, (int) $lead['thread_id']]);
    }

    sc_crm_log_event($pdo, [
        'created_at'    => $now,
        'lead_event_id' => $eventId,
        'thread_id'     => (int) ($lead['thread_id'] ?? 0),
        'voucher_no'    => $voNo,
        'event_type'    => 'VOUCHER_LINKED',
        'prev_stage'    => $prevStage,
        'new_stage'     => $nextStage,
        'actor'         => $actor,
        'actor_role'    => $actorRole,
        'amount_eur'    => $effEur,
        'details'       => ['voucher_id' => $existingVid, 'voucher_no' => $voNo, 'estimated_revenue_egp' => $revEgp],
    ]);

    $fresh = sc_crm_find_lead($pdo, $eventId) ?? $lead;
    $freshForLinks = array_merge($fresh, [
        'trip_name'      => $tripName,
        'interest_items' => $tripName,
        'is_diver_trip'  => $isDiverLead,
    ]);
    $fresh['wa_links'] = sc_crm_build_localized_wa_links($freshForLinks);
    $clientCtas = $fresh['wa_links']['client_ctas'] ?? sc_booking_client_ctas($freshForLinks);
    $sayedWa = sc_eng_sayed_dispatch_confirmation($freshForLinks + [
        'source_label'          => 'CRM Voucher Issued',
        'submitted_by'          => $actor . ' (' . $actorRole . ')',
        'voucher_no'            => $voNo,
        'total_eur'             => $effEur,
        'estimated_revenue_egp' => $revEgp,
        'workflow_stage'        => $nextStage,
    ], $pdo);

    return [
        'lead'                 => $fresh,
        'voucher_no'           => $voNo,
        'voucher_id'           => $existingVid,
        'qr_token'             => $qrTok,
        'client_ctas'          => $clientCtas,
        'eng_sayed_wa_url'     => $sayedWa['wa_url'],
        'eng_sayed_wa_number'  => $sayedWa['whatsapp_number'],
        'eng_sayed_wa_display' => $sayedWa['whatsapp_display'],
        'lara_wa_url'          => $sayedWa['lara_wa_url'] ?? '',
    ];
}

/**
 * Dispatch Offline Conversion Tracking (`Paid` + `Final_Paid_EUR`) to local OCT queue, Meta CAPI, and `CRM_WEBHOOK_URL`
 * with strict staging/CLI isolation so local tests NEVER mutate live Google Sheet `1ItvQGWnrHwnSbyGDoGNtV2CkVwNJXIyU_aaIFxIOGbc`.
 */
function sc_crm_dispatch_paid_webhook(PDO $pdo, array $leadRow, float $paidEur): array
{
    $now     = gmdate('c');
    $eventId = (string) ($leadRow['event_id'] ?? '');
    $voNo    = (string) ($leadRow['linked_voucher_no'] ?? '');

    $cairoTz  = new DateTimeZone('Africa/Cairo');
    $convTime = (new DateTimeImmutable('now', $cairoTz))->format('Y-m-d H:i:sP');

    $octEntry = [
        'queued_at'           => $now,
        'conversion_time'     => $convTime,
        'type'                => 'paid_update',
        'status'              => 'Paid',
        'event_id'            => $eventId,
        'linked_voucher_no'   => $voNo,
        'final_paid_eur'      => round($paidEur, 2),
        'estimated_total_eur' => round($paidEur, 2),
        'currency'            => 'EUR',
        'channel'             => (string) ($leadRow['channel'] ?? 'WEBSITE_FORM'),
        'lang'                => (string) ($leadRow['lang'] ?? 'en'),
        'name'                => (string) ($leadRow['guest_name'] ?? ''),
        'phone'               => (string) ($leadRow['phone'] ?? ''),
        'email'               => (string) ($leadRow['email'] ?? ''),
        'interest'            => (string) ($leadRow['interest_items'] ?? ''),
        'gclid'               => (string) ($leadRow['gclid'] ?? ''),
        'gbraid'              => (string) ($leadRow['gbraid'] ?? ''),
        'wbraid'              => (string) ($leadRow['wbraid'] ?? ''),
        'fbclid'              => (string) ($leadRow['fbclid'] ?? ''),
        'ttclid'              => (string) ($leadRow['ttclid'] ?? ''),
        'msclkid'             => (string) ($leadRow['msclkid'] ?? ''),
        'fbc'                 => (string) ($leadRow['fbc'] ?? ''),
        'fbp'                 => (string) ($leadRow['fbp'] ?? ''),
        'utm_source'          => (string) ($leadRow['utm_source'] ?? ''),
        'utm_campaign'        => (string) ($leadRow['utm_campaign'] ?? ''),
    ];

    $storageDir = defined('LEADS_STORAGE_DIR') ? LEADS_STORAGE_DIR : (ROOT_DIR . '/storage');
    if (is_dir($storageDir) || @mkdir($storageDir, 0750, true)) {
        @file_put_contents(
            $storageDir . '/oct_paid_queue.jsonl',
            json_encode($octEntry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n",
            FILE_APPEND | LOCK_EX
        );
    }

    $skipEnv  = getenv('SC_CRM_SKIP_LIVE_WEBHOOK') === '1';
    $allowCli = getenv('SC_CRM_ALLOW_CLI_WEBHOOK') === '1';
    $isProd   = defined('SITE_ENV') && SITE_ENV === 'production';
    $canFireNetwork = $isProd && !$skipEnv && (PHP_SAPI !== 'cli' || $allowCli);

    $webhookSent = false;
    $capiSent    = false;

    if ($canFireNetwork) {
        if (defined('CRM_WEBHOOK_URL') && CRM_WEBHOOK_URL !== '') {
            if (!function_exists('post_json') && is_file(__DIR__ . '/lead_lib.php')) {
                require_once __DIR__ . '/lead_lib.php';
            }
            if (function_exists('post_json')) {
                $webhookSent = post_json(CRM_WEBHOOK_URL, $octEntry, 3);
            }
        }
        if (defined('META_CAPI_TOKEN') && META_CAPI_TOKEN !== '') {
            if (!function_exists('meta_capi_event') && is_file(__DIR__ . '/lead_lib.php')) {
                require_once __DIR__ . '/lead_lib.php';
            }
            if (function_exists('meta_capi_event')) {
                $capiSent = meta_capi_event('Purchase', 'paid_' . ($eventId !== '' ? $eventId : $voNo), [
                    'email'      => (string) ($leadRow['email'] ?? ''),
                    'phone'      => (string) ($leadRow['phone'] ?? ''),
                    'first_name' => explode(' ', trim((string) ($leadRow['guest_name'] ?? '')))[0] ?? '',
                    'fbclid'     => (string) ($leadRow['fbclid'] ?? ''),
                    'fbc'        => (string) ($leadRow['fbc'] ?? ''),
                    'fbp'        => (string) ($leadRow['fbp'] ?? ''),
                ], [
                    'currency'     => 'EUR',
                    'value'        => round($paidEur, 2),
                    'content_name' => (string) ($leadRow['interest_items'] ?? 'Sea College Dive Booking'),
                ]);
            }
        }
    }

    if ($eventId !== '') {
        $pdo->prepare('UPDATE website_leads_crm SET oct_synced_at = ? WHERE event_id = ?')
            ->execute([$now, $eventId]);
    }

    sc_crm_log_event($pdo, [
        'created_at'    => $now,
        'lead_event_id' => $eventId,
        'thread_id'     => (int) ($leadRow['thread_id'] ?? 0),
        'voucher_no'    => $voNo,
        'event_type'    => 'OCT_WEBHOOK_SYNC',
        'prev_stage'    => 'Paid',
        'new_stage'     => 'Paid',
        'actor'         => 'OCT_BRIDGE',
        'actor_role'    => 'hossam',
        'amount_eur'    => round($paidEur, 2),
        'details'       => [
            'queued_local'    => true,
            'network_allowed' => $canFireNetwork,
            'webhook_sent'    => $webhookSent,
            'meta_capi_sent'  => $capiSent,
        ],
    ]);

    return [
        'queued_local'    => true,
        'network_allowed' => $canFireNetwork,
        'webhook_sent'    => $webhookSent,
        'meta_capi_sent'  => $capiSent,
        'conversion_time' => $convTime,
    ];
}

/**
 * Closed-Loop Settlement Bridge: marks a CRM lead (and/or linked `reservations_fact` voucher) `Paid` (`PAID_COMPLETED`),
 * records `CASHIER_SETTLED_PAID`, and triggers `sc_crm_dispatch_paid_webhook()`.
 */
function sc_crm_mark_lead_or_voucher_paid(PDO $pdo, array $spec, string $actor = 'SYSTEM', string $actorRole = 'SYSTEM'): array
{
    sc_crm_ensure_schema($pdo);
    if (in_array(strtolower(trim($actorRole)), ['lara', 'hossam'], true)) {
        throw new RuntimeException('Forbidden: Lara and Hossam cannot mark CRM revenue Paid.');
    }

    $voNo  = trim((string) ($spec['voucher_no'] ?? ''));
    $evKey = trim((string) ($spec['event_id'] ?? $spec['lead_id'] ?? ''));
    $fx    = function_exists('sc_erp_fx_rates') ? sc_erp_fx_rates($pdo) : ['EUR' => 57.0];
    $eurFx = max(1.0, (float) ($fx['EUR'] ?? 57.0));

    $leads = [];
    if ($evKey !== '') {
        $found = sc_crm_find_lead($pdo, $evKey);
        if ($found) {
            $leads[] = $found;
            if ($voNo === '' && !empty($found['linked_voucher_no'])) {
                $voNo = (string) $found['linked_voucher_no'];
            }
        }
    }
    if (!$leads && $voNo !== '') {
        $st = $pdo->prepare("SELECT * FROM website_leads_crm WHERE (TRIM(linked_voucher_no) != '' AND UPPER(TRIM(linked_voucher_no)) = UPPER(TRIM(?))) OR LOWER(TRIM(event_id)) = LOWER(TRIM(?)) ORDER BY id ASC");
        $st->execute([$voNo, 'slb_' . strtolower($voNo)]);
        $leads = $st->fetchAll();
    }

    $paidEurIn = (float) ($spec['final_paid_eur'] ?? 0.0);
    $paidEgpIn = (float) ($spec['paid_egp'] ?? 0.0);
    if ($paidEurIn <= 0.0 && $paidEgpIn > 0.0) {
        $paidEurIn = round($paidEgpIn / $eurFx, 2);
    }

    // Check ALL referenced voucher numbers (explicit voucher_no and any linked_voucher_no on matched leads)
    // case-insensitively BEFORE mutating any reservation, commission ledger, or CRM row.
    // Unverified PENDING_ACCOUNTANT deposit claims without a Treasury Receipt cannot be marked Paid/Settled!
    $checkVoKeys = [];
    if ($voNo !== '') {
        $checkVoKeys[strtoupper(trim($voNo))] = $voNo;
    }
    foreach ($leads as $lChk) {
        $lVo = trim((string) ($lChk['linked_voucher_no'] ?? ''));
        if ($lVo !== '') {
            $checkVoKeys[strtoupper($lVo)] = $lVo;
        }
    }
    $primaryVRow = null;
    foreach ($checkVoKeys as $candVoKey => $candVoRaw) {
        $vSt = $pdo->prepare('SELECT * FROM reservations_fact WHERE UPPER(TRIM(voucher_no)) = UPPER(TRIM(?)) LIMIT 1');
        $vSt->execute([$candVoRaw]);
        $vCand = $vSt->fetch();
        if (!$vCand) {
            continue;
        }
        $vActualNo = (string) ($vCand['voucher_no'] ?? $candVoRaw);
        $depVerSt  = strtoupper(trim((string) ($vCand['deposit_verification_status'] ?? '')));
        $isUnverifiedDep = in_array($depVerSt, ['PENDING_ACCOUNTANT', 'REJECTED_TO_REST'], true)
            && trim((string) ($vCand['deposit_receipt_no'] ?? '')) === '';
        if ($isUnverifiedDep) {
            throw new RuntimeException(
                'Voucher ' . $vActualNo . ' has an unverified ' . $depVerSt . ' deposit claim without a Treasury Receipt; verify the deposit receipt first before marking Paid.'
            );
        }
        if ($primaryVRow === null && ($voNo !== '' && strtoupper(trim($voNo)) === $candVoKey)) {
            $primaryVRow = $vCand;
        }
    }
    if ($primaryVRow === null && $voNo === '' && $checkVoKeys) {
        $firstVo = reset($checkVoKeys);
        $voNo = is_string($firstVo) ? $firstVo : '';
    }

    // If explicitly settling from CRM `mark_paid` and linked voucher is still `OPEN_REST` (non-PENDING_ACCOUNTANT),
    // settle it in reservations_fact while flagging `deposit_verification_status = 'PENDING_ACCOUNTANT'` until
    // verified with a Treasury Receipt. Never promote seller commissions to EARNED_UNPAID without a receipt!
    if ($primaryVRow && empty($spec['from_cashier_hook']) && !in_array(strtoupper((string) ($primaryVRow['payment_status'] ?? '')), ['PAID', 'SETTLED'], true)) {
        $vActualNo  = (string) ($primaryVRow['voucher_no'] ?? $voNo);
        $hasReceipt = trim((string) ($primaryVRow['deposit_receipt_no'] ?? '')) !== '';
        $totEgp = $paidEgpIn > 0.0
            ? $paidEgpIn
            : ($paidEurIn > 0.0 ? round($paidEurIn * $eurFx, 2) : (float) ($primaryVRow['estimated_revenue_egp'] ?? 0.0));
        $pdo->prepare(
            "UPDATE reservations_fact
             SET rest_egp = 0, rest_usd = 0, rest_eur = 0, rest_gbp = 0, rest_egp_equiv = 0,
                 deposit_egp_equiv = CASE WHEN deposit_egp_equiv > 0 THEN deposit_egp_equiv ELSE ? END,
                 desk_paid_egp = CASE WHEN desk_paid_egp > 0 THEN desk_paid_egp ELSE ? END,
                 actual_paid_total_egp = CASE WHEN actual_paid_total_egp > 0 THEN actual_paid_total_egp ELSE ? END,
                 payment_status = 'SETTLED',
                 workflow_stage = 'COMPLETED_SETTLED',
                 deposit_verification_status = CASE WHEN TRIM(COALESCE(deposit_receipt_no, '')) != '' THEN 'VERIFIED_SAFE' ELSE 'PENDING_ACCOUNTANT' END,
                 deposit_payment_method = CASE WHEN deposit_payment_method != '' THEN deposit_payment_method ELSE 'CRM_MARKED_PAID' END,
                 commission_status = CASE WHEN TRIM(COALESCE(deposit_receipt_no, '')) != '' AND seller_username != '' AND commission_type != 'NONE' THEN 'EARNED_UNPAID' ELSE commission_status END
             WHERE id = ?"
        )->execute([$totEgp, $totEgp, $totEgp, (int) $primaryVRow['id']]);

        if ($hasReceipt) {
            $pdo->prepare(
                "UPDATE seller_commissions_ledger
                 SET status = 'EARNED_UNPAID'
                 WHERE UPPER(TRIM(voucher_no)) = UPPER(TRIM(?)) AND status = 'PENDING_EXECUTION'"
            )->execute([$vActualNo]);
        }
    }

    $buildPaidDispatch = static function (?array $primaryLead, float $finalPaidEurVal) use ($pdo, $vRow, $voNo, $paidEgpIn, $eurFx, $actor, $actorRole, $spec): array {
        $baseRec = [];
        if (is_array($vRow)) {
            $baseRec = [
                'voucher_no'        => (string) ($vRow['voucher_no'] ?? $voNo),
                'guest_name'        => (string) ($vRow['divers_names'] ?? ''),
                'guest_phone'       => (string) ($vRow['guest_phone'] ?? ''),
                'guest_email'       => (string) ($vRow['guest_email'] ?? ''),
                'nationality'       => (string) ($vRow['nationality'] ?? ''),
                'trip_name'         => (string) ($vRow['trip_name'] ?? ''),
                'trip_code'         => (string) ($vRow['unified_trip_code'] ?? ''),
                'unified_trip_code' => (string) ($vRow['unified_trip_code'] ?? ''),
                'product_category'  => (string) ($vRow['product_category'] ?? ''),
                'trip_date'         => (string) ($vRow['trip_date'] ?? ''),
                'pickup_time'       => (string) ($vRow['pickup_time'] ?? ''),
                'hotel_name'        => (string) ($vRow['hotel_name'] ?? ''),
                'room_no'           => (string) ($vRow['room_no'] ?? ''),
                'adults'            => (int) ($vRow['adults'] ?? 1),
                'children'          => (int) ($vRow['children'] ?? 0),
                'infants'           => (int) ($vRow['infants'] ?? 0),
                'dives_pax'         => (int) ($vRow['dives_pax'] ?? 0),
                'intro1_pax'        => (int) ($vRow['intro1_pax'] ?? 0),
                'intro2_pax'        => (int) ($vRow['intro2_pax'] ?? 0),
                'snork_pax'         => (int) ($vRow['snork_pax'] ?? 0),
                'vessel_code'       => (string) ($vRow['vessel_code'] ?? ''),
                'sales_rep'         => (string) ($vRow['sales_rep'] ?? ''),
            ];
        }
        if (is_array($primaryLead)) {
            $leadNonEmpty = array_filter($primaryLead, static fn($v): bool => $v !== null && $v !== '');
            if (is_array($vRow)) {
                $vAuthoritative = array_filter($baseRec, static fn($v): bool => $v !== null && $v !== '');
                $baseRec = array_merge($leadNonEmpty, $baseRec, $vAuthoritative);
                if (trim((string) ($vRow['trip_name'] ?? '')) !== '') {
                    $baseRec['interest_items'] = (string) $vRow['trip_name'];
                }
            } else {
                $baseRec = array_merge($baseRec, $leadNonEmpty);
            }
        }
        $effPaidEgp = $paidEgpIn > 0.0 ? $paidEgpIn : ($finalPaidEurVal > 0.0 ? round($finalPaidEurVal * $eurFx, 2) : (float) ($vRow['actual_paid_total_egp'] ?? $vRow['estimated_revenue_egp'] ?? 0.0));
        $paidCardInput = $baseRec + [
            'source_label'   => 'Payment Settled (PAID)',
            'submitted_by'   => $actor . ' (' . $actorRole . ')',
            'voucher_no'     => $voNo,
            'payment_status' => 'PAID',
            'workflow_stage' => 'COMPLETED_SETTLED',
            'final_paid_eur' => round($finalPaidEurVal, 2),
            'total_eur'      => round($finalPaidEurVal, 2),
            'paid_egp'       => round($effPaidEgp, 2),
            'rest_egp'       => 0.0,
        ];
        $paidCardInput['source_label']   = 'Payment Settled (PAID)';
        $paidCardInput['submitted_by']   = $actor . ' (' . $actorRole . ')';
        $paidCardInput['payment_status'] = 'PAID';
        $paidCardInput['workflow_stage'] = 'COMPLETED_SETTLED';
        $paidCardInput['final_paid_eur'] = round($finalPaidEurVal, 2);
        $paidCardInput['paid_egp']       = round($effPaidEgp, 2);
        $paidCardInput['rest_egp']       = 0.0;

        $ctas = sc_booking_client_ctas($paidCardInput);
        if (!empty($spec['skip_sayed_dispatch'])) {
            return [
                'client_ctas'          => $ctas,
                'eng_sayed_wa_url'     => sc_eng_sayed_wa_url($paidCardInput),
                'eng_sayed_wa_number'  => sc_eng_sayed_wa_digits(),
                'eng_sayed_wa_display' => sc_eng_sayed_wa_display(),
            ];
        }
        $sayedWa = sc_eng_sayed_dispatch_confirmation($paidCardInput, $pdo);
        return [
            'client_ctas'          => $ctas,
            'eng_sayed_wa_url'     => $sayedWa['wa_url'],
            'eng_sayed_wa_number'  => $sayedWa['whatsapp_number'],
            'eng_sayed_wa_display' => $sayedWa['whatsapp_display'],
            'lara_wa_url'          => $sayedWa['lara_wa_url'] ?? '',
        ];
    };

    if (!$leads) {
        $extraNoLeads = ($voNo !== '') ? $buildPaidDispatch(null, round($paidEurIn, 2)) : [];
        return [
            'updated_leads'  => 0,
            'voucher_no'     => $voNo,
            'final_paid_eur' => round($paidEurIn, 2),
        ] + $extraNoLeads;
    }

    $now     = gmdate('c');
    $updated = [];
    $octSync = null;

    foreach ($leads as $lead) {
        $prevStage = (string) ($lead['pipeline_stage'] ?? 'Confirmed');
        $effPaid   = $paidEurIn > 0.0
            ? round($paidEurIn, 2)
            : ((float) $lead['final_paid_eur'] > 0.0 ? (float) $lead['final_paid_eur'] : max(50.0, (float) ($lead['estimated_eur'] ?? 0.0)));

        $noteAdd = trim((string) ($spec['notes'] ?? ''));
        $notes   = (string) ($lead['notes'] ?? '');
        if ($noteAdd !== '') {
            $notes = trim($notes . ($notes !== '' ? "\n" : '') . '[' . substr($now, 0, 16) . ' ' . $actor . '] ' . $noteAdd);
        }

        $pdo->prepare(
            "UPDATE website_leads_crm
             SET status = 'PAID_COMPLETED',
                 pipeline_stage = 'Paid',
                 final_paid_eur = ?,
                 linked_voucher_no = CASE WHEN linked_voucher_no = '' AND ? != '' THEN ? ELSE linked_voucher_no END,
                 last_touch_at = ?,
                 notes = ?
             WHERE id = ?"
        )->execute([$effPaid, $voNo, $voNo, $now, $notes, (int) $lead['id']]);

        if (!empty($lead['thread_id'])) {
            $pdo->prepare("UPDATE omnichannel_crm_threads SET pipeline_stage = 'Paid', linked_voucher_no = CASE WHEN ? != '' THEN ? ELSE linked_voucher_no END, updated_at = ? WHERE id = ?")
                ->execute([$voNo, $voNo, $now, (int) $lead['thread_id']]);
        }

        sc_crm_log_event($pdo, [
            'created_at'    => $now,
            'lead_event_id' => (string) $lead['event_id'],
            'thread_id'     => (int) ($lead['thread_id'] ?? 0),
            'voucher_no'    => $voNo !== '' ? $voNo : (string) ($lead['linked_voucher_no'] ?? ''),
            'event_type'    => 'CASHIER_SETTLED_PAID',
            'prev_stage'    => $prevStage,
            'new_stage'     => 'Paid',
            'actor'         => $actor,
            'actor_role'    => $actorRole,
            'amount_eur'    => $effPaid,
            'details'       => ['paid_egp' => round($paidEgpIn, 2)],
        ]);

        $fresh = sc_crm_find_lead($pdo, (string) $lead['event_id']) ?? $lead;
        $leadVoChecks = [];
        foreach ([$fresh['linked_voucher_no'] ?? '', $voNo] as $candV) {
            $cv = trim((string) $candV);
            if ($cv !== '') {
                $leadVoChecks[strtoupper($cv)] = $cv;
            }
        }
        $skipOctWebhook = false;
        $skipOctReason  = '';
        foreach ($leadVoChecks as $leadVoCheck) {
            $vChkSt = $pdo->prepare('SELECT deposit_verification_status, deposit_receipt_no FROM reservations_fact WHERE UPPER(TRIM(voucher_no)) = UPPER(TRIM(?)) LIMIT 1');
            $vChkSt->execute([$leadVoCheck]);
            $vChkRow = $vChkSt->fetch();
            if ($vChkRow) {
                $chkDepSt  = strtoupper(trim((string) ($vChkRow['deposit_verification_status'] ?? '')));
                $chkDepRcp = trim((string) ($vChkRow['deposit_receipt_no'] ?? ''));
                if ($chkDepRcp === '' || in_array($chkDepSt, ['PENDING_ACCOUNTANT', 'REJECTED_TO_REST'], true)) {
                    $skipOctWebhook = true;
                    $skipOctReason  = $chkDepRcp === '' ? 'missing_deposit_receipt_no' : ('unverified_' . strtolower($chkDepSt));
                    break;
                }
            }
        }
        if ($skipOctWebhook) {
            $octSync = [
                'queued_local'    => false,
                'skipped'         => true,
                'reason'          => $skipOctReason,
                'network_allowed' => false,
                'webhook_sent'    => false,
                'capi_sent'       => false,
            ];
        } else {
            $octSync = sc_crm_dispatch_paid_webhook($pdo, $fresh, $effPaid);
            $fresh   = sc_crm_find_lead($pdo, (string) $lead['event_id']) ?? $fresh;
        }
        $fresh['wa_links'] = sc_crm_build_localized_wa_links($fresh);
        $updated[] = $fresh;
    }

    $finalPaidOut = (float) ($updated[0]['final_paid_eur'] ?? $paidEurIn);
    $extraPaidOut = $buildPaidDispatch($updated[0] ?? null, $finalPaidOut);

    return [
        'updated_leads'  => count($updated),
        'lead'           => $updated[0] ?? null,
        'leads'          => $updated,
        'voucher_no'     => $voNo,
        'final_paid_eur' => $finalPaidOut,
        'oct_sync'       => $octSync,
    ] + $extraPaidOut;
}

/**
 * Build SQL WHERE fragment for horizontal `SALES_REP` isolation when `$scope['seller_username']` is restricted.
 *
 * @return array{0:string,1:list<mixed>}
 */
function sc_crm_scope_sql(array $scope, string $alias = ''): array
{
    $pfx = $alias !== '' ? ($alias . '.') : '';
    if (!empty($scope['seller_username'])) {
        $u   = strtolower(trim((string) $scope['seller_username']));
        $rep = strtoupper(trim((string) ($scope['sales_rep_code'] ?? $u)));
        return [
            " AND (LOWER({$pfx}seller_username) = ? OR UPPER({$pfx}assigned_to) = ?)",
            [$u, $rep],
        ];
    }
    return ['', []];
}

/**
 * Compute aggregate Omnichannel CRM summary KPIs (safe for all 8 roles; zero PII).
 */
function sc_crm_summary_metrics(PDO $pdo, array $scope = []): array
{
    sc_crm_ensure_schema($pdo);
    [$scopeSql, $scopeArgs] = sc_crm_scope_sql($scope);

    $stages = [];
    foreach (SC_CRM_STAGES as $stName) {
        $stages[$stName] = ['count' => 0, 'estimated_eur' => 0.0, 'paid_eur' => 0.0];
    }

    $stQ = $pdo->prepare(
        "SELECT pipeline_stage,
                COUNT(*) AS cnt,
                ROUND(COALESCE(SUM(estimated_eur), 0), 2) AS est_eur,
                ROUND(COALESCE(SUM(final_paid_eur), 0), 2) AS paid_eur
         FROM website_leads_crm
         WHERE 1=1 {$scopeSql}
         GROUP BY pipeline_stage"
    );
    $stQ->execute($scopeArgs);
    $totalLeads = 0;
    $totalEstEur = 0.0;
    $totalPaidEur = 0.0;
    foreach ($stQ->fetchAll() as $r) {
        $norm = sc_crm_normalize_stage((string) $r['pipeline_stage'])['stage'];
        $cnt  = (int) $r['cnt'];
        $est  = (float) $r['est_eur'];
        $paid = (float) $r['paid_eur'];
        $stages[$norm]['count']         += $cnt;
        $stages[$norm]['estimated_eur'] = round($stages[$norm]['estimated_eur'] + $est, 2);
        $stages[$norm]['paid_eur']      = round($stages[$norm]['paid_eur'] + $paid, 2);
        $totalLeads   += $cnt;
        $totalEstEur  = round($totalEstEur + $est, 2);
        $totalPaidEur = round($totalPaidEur + $paid, 2);
    }

    $chQ = $pdo->prepare(
        "SELECT channel, COUNT(*) AS cnt, ROUND(COALESCE(SUM(final_paid_eur), 0), 2) AS paid_eur
         FROM website_leads_crm
         WHERE 1=1 {$scopeSql}
         GROUP BY channel
         ORDER BY cnt DESC"
    );
    $chQ->execute($scopeArgs);
    $channels = $chQ->fetchAll();

    $langQ = $pdo->prepare(
        "SELECT lang, COUNT(*) AS cnt, ROUND(COALESCE(SUM(final_paid_eur), 0), 2) AS paid_eur
         FROM website_leads_crm
         WHERE 1=1 {$scopeSql}
         GROUP BY lang
         ORDER BY cnt DESC"
    );
    $langQ->execute($scopeArgs);
    $languages = $langQ->fetchAll();

    $nowIso = gmdate('c');
    $slaQ = $pdo->prepare(
        "SELECT COUNT(*) FROM website_leads_crm
         WHERE pipeline_stage = 'New' AND sla_due_at != '' AND sla_due_at < ? {$scopeSql}"
    );
    $slaQ->execute(array_merge([$nowIso], $scopeArgs));
    $slaOverdue = (int) $slaQ->fetchColumn();

    $adsQ = $pdo->prepare(
        "SELECT COUNT(*) FROM website_leads_crm
         WHERE (gclid != '' OR fbclid != '' OR ttclid != '' OR msclkid != '' OR gbraid != '' OR wbraid != '') {$scopeSql}"
    );
    $adsQ->execute($scopeArgs);
    $attributedAdsCount = (int) $adsQ->fetchColumn();

    $vouchersQ = $pdo->prepare(
        "SELECT COUNT(*) FROM website_leads_crm WHERE linked_voucher_no != '' {$scopeSql}"
    );
    $vouchersQ->execute($scopeArgs);
    $vouchersLinked = (int) $vouchersQ->fetchColumn();

    if (!empty($scope['seller_username'])) {
        $uTh = strtolower(trim((string) $scope['seller_username']));
        $tTotQ = $pdo->prepare('SELECT COUNT(*) FROM omnichannel_crm_threads WHERE LOWER(seller_username) = ?');
        $tTotQ->execute([$uTh]);
        $threadsTotal = (int) $tTotQ->fetchColumn();
        $tUnrQ = $pdo->prepare('SELECT COUNT(*) FROM omnichannel_crm_threads WHERE unread_staff_count > 0 AND LOWER(seller_username) = ?');
        $tUnrQ->execute([$uTh]);
        $unreadThreads = (int) $tUnrQ->fetchColumn();
        $mTotQ = $pdo->prepare('SELECT COUNT(*) FROM omnichannel_crm_messages WHERE thread_id IN (SELECT id FROM omnichannel_crm_threads WHERE LOWER(seller_username) = ?)');
        $mTotQ->execute([$uTh]);
        $messagesTotal = (int) $mTotQ->fetchColumn();
        $eTotQ = $pdo->prepare("SELECT COUNT(*) FROM omnichannel_crm_events WHERE lead_event_id IN (SELECT event_id FROM website_leads_crm WHERE 1=1 {$scopeSql})");
        $eTotQ->execute($scopeArgs);
        $eventsTotal = (int) $eTotQ->fetchColumn();
    } else {
        $threadsTotal   = (int) $pdo->query('SELECT COUNT(*) FROM omnichannel_crm_threads')->fetchColumn();
        $unreadThreads  = (int) $pdo->query('SELECT COUNT(*) FROM omnichannel_crm_threads WHERE unread_staff_count > 0')->fetchColumn();
        $messagesTotal  = (int) $pdo->query('SELECT COUNT(*) FROM omnichannel_crm_messages')->fetchColumn();
        $eventsTotal    = (int) $pdo->query('SELECT COUNT(*) FROM omnichannel_crm_events')->fetchColumn();
    }

    return [
        'total_leads'          => $totalLeads,
        'new_leads'            => $stages['New']['count'],
        'sla_overdue_new'      => $slaOverdue,
        'confirmed_vouchers'   => $vouchersLinked,
        'paid_leads'           => $stages['Paid']['count'],
        'total_estimated_eur'  => $totalEstEur,
        'total_paid_eur'       => $totalPaidEur,
        'attributed_ads_leads' => $attributedAdsCount,
        'threads_total'        => $threadsTotal,
        'unread_threads'       => $unreadThreads,
        'messages_total'       => $messagesTotal,
        'events_total'         => $eventsTotal,
        'by_stage'             => $stages,
        'by_channel'           => $channels,
        'by_language'          => $languages,
    ];
}

/**
 * Query filtered `website_leads_crm` rows with 8-lang WhatsApp links and SLA metadata.
 */
function sc_crm_query_leads(PDO $pdo, array $filters = [], array $scope = []): array
{
    sc_crm_ensure_schema($pdo);
    [$scopeSql, $scopeArgs] = sc_crm_scope_sql($scope);

    $where = "WHERE 1=1 {$scopeSql}";
    $args  = $scopeArgs;

    if (!empty($filters['stage']) && strtoupper((string) $filters['stage']) !== 'ALL') {
        $stNorm = sc_crm_normalize_stage((string) $filters['stage'])['stage'];
        $where .= ' AND pipeline_stage = ?';
        $args[] = $stNorm;
    }
    if (!empty($filters['channel']) && strtoupper((string) $filters['channel']) !== 'ALL') {
        $where .= ' AND channel = ?';
        $args[] = strtoupper(trim((string) $filters['channel']));
    }
    if (!empty($filters['lang']) && strtolower((string) $filters['lang']) !== 'all') {
        $where .= ' AND LOWER(lang) = ?';
        $args[] = strtolower(trim((string) $filters['lang']));
    }
    if (!empty($filters['owner_agent']) && strtolower((string) $filters['owner_agent']) !== 'all') {
        $where .= ' AND LOWER(owner_agent) = ?';
        $args[] = strtolower(trim((string) $filters['owner_agent']));
    }
    if (!empty($filters['q'])) {
        $like = '%' . trim((string) $filters['q']) . '%';
        $where .= ' AND (guest_name LIKE ? OR phone LIKE ? OR email LIKE ? OR interest_items LIKE ? OR linked_voucher_no LIKE ? OR event_id LIKE ? OR hotel LIKE ?)';
        array_push($args, $like, $like, $like, $like, $like, $like, $like);
    }

    $limit  = max(1, min(250, (int) ($filters['limit'] ?? 100)));
    $offset = max(0, (int) ($filters['offset'] ?? 0));

    $cntSt = $pdo->prepare("SELECT COUNT(*) FROM website_leads_crm {$where}");
    $cntSt->execute($args);
    $total = (int) $cntSt->fetchColumn();

    $st = $pdo->prepare("SELECT * FROM website_leads_crm {$where} ORDER BY id DESC LIMIT {$limit} OFFSET {$offset}");
    $st->execute($args);
    $nowIso = gmdate('c');

    $rows = array_map(static function (array $r) use ($nowIso): array {
        $r['estimated_eur']  = round((float) ($r['estimated_eur'] ?? 0.0), 2);
        $r['final_paid_eur'] = round((float) ($r['final_paid_eur'] ?? 0.0), 2);
        $r['sla_overdue']    = ($r['pipeline_stage'] === 'New' && !empty($r['sla_due_at']) && $r['sla_due_at'] < $nowIso);
        $r['attribution_badge'] = !empty($r['gclid'])
            ? 'Google GCLID'
            : (!empty($r['fbclid'])
                ? 'Meta FBCLID'
                : (!empty($r['ttclid'])
                    ? 'TikTok TTCLID'
                    : (!empty($r['msclkid'])
                        ? 'Microsoft MSCLKID'
                        : (!empty($r['seller_username']) ? ('Seller QR: ' . $r['seller_username']) : ($r['utm_source'] ?: 'Organic / Direct')))));
        $r['wa_links'] = sc_crm_build_localized_wa_links($r);
        return $r;
    }, $st->fetchAll());

    return [
        'total'  => $total,
        'limit'  => $limit,
        'offset' => $offset,
        'leads'  => $rows,
    ];
}

/**
 * Query unified threads list or single thread detail (`thread_id`) with chronological messages & events.
 */
function sc_crm_query_threads(PDO $pdo, array $filters = [], array $scope = []): array
{
    sc_crm_ensure_schema($pdo);

    $singleId = (int) ($filters['thread_id'] ?? 0);
    if ($singleId > 0) {
        $tSt = $pdo->prepare('SELECT * FROM omnichannel_crm_threads WHERE id = ? LIMIT 1');
        $tSt->execute([$singleId]);
        $thread = $tSt->fetch();
        if (!$thread) {
            throw new RuntimeException('Thread not found: ' . $singleId);
        }
        if (!empty($scope['seller_username']) && strtolower((string) $thread['seller_username']) !== strtolower((string) $scope['seller_username'])) {
            throw new RuntimeException('Forbidden thread scope');
        }
        $mSt = $pdo->prepare('SELECT * FROM omnichannel_crm_messages WHERE thread_id = ? ORDER BY id ASC LIMIT 200');
        $mSt->execute([$singleId]);
        $messages = $mSt->fetchAll();

        $lead = !empty($thread['lead_event_id']) ? sc_crm_find_lead($pdo, (string) $thread['lead_event_id']) : null;
        $evSt = $pdo->prepare('SELECT * FROM omnichannel_crm_events WHERE thread_id = ? OR (? != "" AND lead_event_id = ?) ORDER BY id DESC LIMIT 80');
        $evSt->execute([$singleId, (string) ($thread['lead_event_id'] ?? ''), (string) ($thread['lead_event_id'] ?? '')]);
        $events = $evSt->fetchAll();

        $waLinks = sc_crm_build_localized_wa_links($lead ?: [
            'guest_name'        => $thread['guest_name'],
            'phone'             => $thread['phone'],
            'lang'              => $thread['lang'],
            'linked_voucher_no' => $thread['linked_voucher_no'],
            'event_id'          => $thread['lead_event_id'],
        ]);

        return [
            'thread'   => $thread,
            'lead'     => $lead,
            'messages' => $messages,
            'events'   => $events,
            'wa_links' => $waLinks,
        ];
    }

    $where = 'WHERE 1=1';
    $args  = [];
    if (!empty($scope['seller_username'])) {
        $where .= ' AND LOWER(seller_username) = ?';
        $args[] = strtolower((string) $scope['seller_username']);
    }
    if (!empty($filters['stage']) && strtoupper((string) $filters['stage']) !== 'ALL') {
        $where .= ' AND pipeline_stage = ?';
        $args[] = sc_crm_normalize_stage((string) $filters['stage'])['stage'];
    }
    if (!empty($filters['channel']) && strtoupper((string) $filters['channel']) !== 'ALL') {
        $where .= ' AND (primary_channel = ? OR channels_json LIKE ?)';
        $ch = strtoupper(trim((string) $filters['channel']));
        $args[] = $ch;
        $args[] = '%"' . $ch . '"%';
    }
    if (!empty($filters['q'])) {
        $like = '%' . trim((string) $filters['q']) . '%';
        $where .= ' AND (guest_name LIKE ? OR phone LIKE ? OR email LIKE ? OR last_snippet LIKE ? OR linked_voucher_no LIKE ?)';
        array_push($args, $like, $like, $like, $like, $like);
    }

    $limit = max(1, min(150, (int) ($filters['limit'] ?? 60)));
    $st = $pdo->prepare("SELECT * FROM omnichannel_crm_threads {$where} ORDER BY last_message_at DESC, id DESC LIMIT {$limit}");
    $st->execute($args);
    return ['threads' => $st->fetchAll()];
}

/**
 * Multi-channel attribution, click-ID funnel, and SKU/8-language demand analytics (zero guest PII).
 */
function sc_crm_attribution_report(PDO $pdo, array $scope = []): array
{
    sc_crm_ensure_schema($pdo);
    [$scopeSql, $scopeArgs] = sc_crm_scope_sql($scope);

    $chSt = $pdo->prepare(
        "SELECT channel,
                COUNT(*) AS leads_count,
                SUM(CASE WHEN pipeline_stage IN ('Confirmed', 'Paid') THEN 1 ELSE 0 END) AS confirmed_or_paid,
                SUM(CASE WHEN pipeline_stage = 'Paid' THEN 1 ELSE 0 END) AS paid_count,
                ROUND(COALESCE(SUM(estimated_eur), 0), 2) AS pipeline_eur,
                ROUND(COALESCE(SUM(final_paid_eur), 0), 2) AS paid_eur
         FROM website_leads_crm
         WHERE 1=1 {$scopeSql}
         GROUP BY channel
         ORDER BY paid_eur DESC, leads_count DESC"
    );
    $chSt->execute($scopeArgs);

    $clickIdsSt = $pdo->prepare(
        "SELECT
            SUM(CASE WHEN gclid != '' OR gbraid != '' OR wbraid != '' THEN 1 ELSE 0 END) AS google_click_ids,
            SUM(CASE WHEN fbclid != '' OR fbc != '' THEN 1 ELSE 0 END) AS meta_click_ids,
            SUM(CASE WHEN ttclid != '' THEN 1 ELSE 0 END) AS tiktok_click_ids,
            SUM(CASE WHEN msclkid != '' THEN 1 ELSE 0 END) AS microsoft_click_ids,
            SUM(CASE WHEN seller_username != '' THEN 1 ELSE 0 END) AS seller_qr_leads,
            ROUND(COALESCE(SUM(CASE WHEN (gclid != '' OR gbraid != '' OR wbraid != '') AND pipeline_stage = 'Paid' THEN final_paid_eur ELSE 0 END), 0), 2) AS google_paid_eur,
            ROUND(COALESCE(SUM(CASE WHEN (fbclid != '' OR fbc != '') AND pipeline_stage = 'Paid' THEN final_paid_eur ELSE 0 END), 0), 2) AS meta_paid_eur
         FROM website_leads_crm
         WHERE 1=1 {$scopeSql}"
    );
    $clickIdsSt->execute($scopeArgs);

    $skuSt = $pdo->prepare(
        "SELECT interest_items AS sku_interest,
                lang,
                COUNT(*) AS inquiries,
                SUM(CASE WHEN pipeline_stage = 'Paid' THEN 1 ELSE 0 END) AS paid_orders,
                ROUND(COALESCE(SUM(final_paid_eur), 0), 2) AS paid_eur
         FROM website_leads_crm
         WHERE interest_items != '' {$scopeSql}
         GROUP BY interest_items, lang
         ORDER BY paid_eur DESC, inquiries DESC
         LIMIT 25"
    );
    $skuSt->execute($scopeArgs);

    $campSt = $pdo->prepare(
        "SELECT COALESCE(NULLIF(utm_source, ''), 'direct') AS utm_source,
                COALESCE(NULLIF(utm_campaign, ''), '(not set)') AS utm_campaign,
                COUNT(*) AS leads_count,
                ROUND(COALESCE(SUM(final_paid_eur), 0), 2) AS paid_eur
         FROM website_leads_crm
         WHERE 1=1 {$scopeSql}
         GROUP BY utm_source, utm_campaign
         ORDER BY paid_eur DESC, leads_count DESC
         LIMIT 25"
    );
    $campSt->execute($scopeArgs);

    return [
        'pii_redacted'    => true,
        'by_channel'      => $chSt->fetchAll(),
        'click_id_totals' => $clickIdsSt->fetch() ?: [],
        'top_sku_lang'    => $skuSt->fetchAll(),
        'utm_campaigns'   => $campSt->fetchAll(),
    ];
}

/**
 * Export `Paid` (`PAID_COMPLETED`, `final_paid_eur > 0`) rows formatted for Google Ads Offline Conversion Tracking
 * (`AW-16728866067` / `LCPWCKD0vOIcEJP6-Kg-` / `rh4WCOXW4d8cEJP6-Kg-`) and Meta Offline CAPI (`Purchase`).
 */
function sc_crm_export_oct(PDO $pdo, array $filters = []): array
{
    sc_crm_ensure_schema($pdo);

    $st = $pdo->prepare(
        "SELECT w.* FROM website_leads_crm w
         WHERE (w.pipeline_stage = 'Paid' OR w.status = 'PAID_COMPLETED')
           AND w.final_paid_eur > 0
           AND NOT EXISTS (
               SELECT 1 FROM reservations_fact rf
               WHERE UPPER(TRIM(rf.voucher_no)) = UPPER(TRIM(w.linked_voucher_no))
                 AND TRIM(w.linked_voucher_no) != ''
                 AND UPPER(TRIM(COALESCE(rf.deposit_verification_status, ''))) IN ('PENDING_ACCOUNTANT', 'REJECTED_TO_REST')
                 AND TRIM(COALESCE(rf.deposit_receipt_no, '')) = ''
           )
         ORDER BY w.id DESC LIMIT 500"
    );
    $st->execute();
    $rows = $st->fetchAll();

    $cairoTz = new DateTimeZone('Africa/Cairo');
    $googleOct = [];
    $metaCapi  = [];

    foreach ($rows as $r) {
        $tsRaw = (string) ($r['last_touch_at'] ?: $r['received_at'] ?: gmdate('c'));
        try {
            $dt = (new DateTimeImmutable($tsRaw))->setTimezone($cairoTz);
        } catch (Throwable $e) {
            $dt = new DateTimeImmutable('now', $cairoTz);
        }
        $convTime = $dt->format('Y-m-d H:i:sP');
        $paidEur  = round((float) $r['final_paid_eur'], 2);
        $evId     = (string) $r['event_id'];
        $gClick   = (string) ($r['gclid'] ?: ($r['gbraid'] ?: $r['wbraid']));
        $convName = str_starts_with($evId, 'wa_') || $r['lead_type'] === 'WHATSAPP_CLICK'
            ? 'WhatsApp Lead'
            : 'Reservation Form Submitted';

        if ($gClick !== '' || !empty($filters['include_all_paid'])) {
            $googleOct[] = [
                'google_click_id'  => $gClick,
                'conversion_name'  => $convName,
                'conversion_time'  => $convTime,
                'conversion_value' => $paidEur,
                'conversion_currency' => 'EUR',
                'event_id'         => $evId,
                'voucher_no'       => (string) ($r['linked_voucher_no'] ?? ''),
            ];
        }

        $normPh = sc_crm_normalize_phone((string) ($r['phone'] ?? ''));
        $normEm = strtolower(trim((string) ($r['email'] ?? '')));
        if ($r['fbclid'] !== '' || $r['fbc'] !== '' || $normEm !== '' || $normPh !== '') {
            $metaCapi[] = [
                'event_name'    => 'Purchase',
                'event_time'    => $dt->getTimestamp(),
                'event_id'      => 'paid_' . $evId,
                'value'         => $paidEur,
                'currency'      => 'EUR',
                'fbclid'        => (string) ($r['fbclid'] ?? ''),
                'fbc'           => (string) ($r['fbc'] ?? ''),
                'fbp'           => (string) ($r['fbp'] ?? ''),
                'em_sha256'     => $normEm !== '' ? hash('sha256', $normEm) : '',
                'ph_sha256'     => $normPh !== '' ? hash('sha256', $normPh) : '',
                'content_name'  => (string) ($r['interest_items'] ?? ''),
                'voucher_no'    => (string) ($r['linked_voucher_no'] ?? ''),
            ];
        }
    }

    return [
        'paid_count'      => count($rows),
        'google_ads_oct'  => $googleOct,
        'meta_capi_rows'  => $metaCapi,
    ];
}

/**
 * Build role-tailored operational brief for each of the 8 AI Agents & Online Sales Team.
 */
function sc_crm_agent_brief(PDO $pdo, string $agentRole, array $scope = []): array
{
    sc_crm_ensure_schema($pdo);
    $role = strtolower(trim($agentRole));
    if (!in_array($role, SC_CRM_AGENT_ROLES, true)) {
        $role = 'sales_team';
    }

    $summary = sc_crm_summary_metrics($pdo, $scope);
    $base = [
        'ok'           => true,
        'agent_role'   => $role,
        'role'         => $role,
        'generated_at' => gmdate('c'),
        'crm_version'  => 'v3.7',
        'kpi_summary'  => $summary,
    ];

    if (in_array($role, ['hadeer', 'video_director'], true)) {
        // Strictly PII-minimized creative demand & hook intelligence for Hadeer & Video Director!
        $attr = sc_crm_attribution_report($pdo);
        return $base + [
            'pii_redacted'                 => true,
            'winning_hooks_focus'          => [
                'Max 4 Divers Per PADI Guide (Certified & Multi-Day Dive Packs)',
                '100% Zero Hidden Marina Fees — All-Inclusive Official EUR Pricing',
                'Couples on Same Big Yacht (Oceano / Nizar / Omar 4): Certified Diver + Partner Intro (+€45)',
                '€0 Upfront Online Deposit — Official 8-Language PADI eLearning & Morning Bank FX Rate',
                'Skip €25 Check Dive (<6 Months Logged Dive) via 60s /check-in Express Portal',
            ],
            'sku_language_demand'          => $attr['top_sku_lang'],
            'channel_performance'          => $attr['by_channel'],
            'drive_source_media_folder_id' => '1ZO_hPjyxhq893YSM6hk_sPvFhnrUF0Um',
            'drive_creatives_folder_id'    => '1lL3GctMcG7La2tIh7Ag7UlEDoHK603xW',
            'hub_creative_tabs'            => [
                '16_Designs_Reels_Production_Plan',
                '17_NanoBananaPro_Image_JSON',
                '18_Veo31_Ultra_Video_JSON',
                '19_VideoDirector_Agent_JSON',
            ],
        ];
    }

    if ($role === 'lara') {
        $openLeads = sc_crm_query_leads($pdo, ['limit' => 20], $scope)['leads'];
        $threads   = sc_crm_query_threads($pdo, ['limit' => 20], $scope)['threads'];
        return $base + [
            'golden_rules' => [
                'Max 4 divers per PADI guide',
                'Official EUR anchor pricing; EGP/USD/GBP accepted at dive morning official bank FX rate',
                '5-item Coastguard & Gear /check-in link before 16:30 pickup confirmation (outside main hotel gate)',
            ],
            'whatsapp_autoreply' => defined('LARA_WHATSAPP_AUTOREPLY') ? LARA_WHATSAPP_AUTOREPLY : false,
            'priority_leads'     => $openLeads,
            'recent_threads'     => $threads,
        ];
    }

    if ($role === 'hossam') {
        $attr = sc_crm_attribution_report($pdo, $scope);
        $oct  = sc_crm_export_oct($pdo, ['include_all_paid' => true]);
        return $base + [
            'attribution'       => $attr,
            'oct_ready_counts'  => [
                'paid_leads'     => $oct['paid_count'],
                'google_ads_oct' => count($oct['google_ads_oct']),
                'meta_capi_rows' => count($oct['meta_capi_rows']),
            ],
            'daily_budget_plan' => [
                'google_ads_egp_per_day' => 3750,
                'meta_ads_egp_per_day'   => 1040,
                'active_promo_discount'  => '0%',
            ],
        ];
    }

    if ($role === 'ayman') {
        $tables = array_column($pdo->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(), 'name');
        $auditRecent = $pdo->query('SELECT agent_role, auth_mode, http_method, action, http_status, created_at FROM ai_agent_api_audit ORDER BY id DESC LIMIT 15')->fetchAll();
        return $base + [
            'pii_redacted'        => true,
            'endpoint'            => (defined('SITE_URL') ? SITE_URL : 'https://seacollegediveclub.com') . '/api/omnichannel-crm',
            'meta_webhook_url'    => (defined('SITE_URL') ? SITE_URL : 'https://seacollegediveclub.com') . '/webhooks/meta-inbox',
            'crm_tables_verified' => array_values(array_intersect(
                ['website_leads_crm', 'omnichannel_crm_threads', 'omnichannel_crm_messages', 'omnichannel_crm_events', 'ai_agent_api_audit'],
                $tables
            )),
            'canonical_sitemap_urls' => 864,
            'llms_txt_endpoints'     => 16,
            'recent_api_telemetry'   => $auditRecent,
        ];
    }

    if ($role === 'karim') {
        $voLinks = $pdo->query(
            "SELECT l.event_id, l.pipeline_stage, l.channel, l.linked_voucher_no, l.estimated_eur, l.final_paid_eur,
                    r.trip_date, r.hotel_name, r.total_pax, r.boarding_status, r.payment_status, r.workflow_stage
             FROM website_leads_crm l
             LEFT JOIN reservations_fact r ON UPPER(TRIM(r.voucher_no)) = UPPER(TRIM(l.linked_voucher_no)) AND TRIM(l.linked_voucher_no) != ''
             WHERE l.linked_voucher_no != ''
             ORDER BY l.id DESC LIMIT 25"
        )->fetchAll();
        return $base + [
            'linked_vouchers_ops' => $voLinks,
            'recent_events'       => $pdo->query('SELECT * FROM omnichannel_crm_events ORDER BY id DESC LIMIT 20')->fetchAll(),
        ];
    }

    if ($role === 'nadia') {
        $recon = $pdo->query(
            "SELECT l.event_id, l.guest_name, l.channel, l.pipeline_stage, l.status,
                    l.estimated_eur, l.final_paid_eur, l.linked_voucher_no, l.seller_username,
                    r.payment_status AS voucher_payment_status,
                    r.actual_paid_total_egp, r.rest_egp_equiv, r.seller_commission_egp, r.commission_status
             FROM website_leads_crm l
             LEFT JOIN reservations_fact r ON UPPER(TRIM(r.voucher_no)) = UPPER(TRIM(l.linked_voucher_no)) AND TRIM(l.linked_voucher_no) != ''
             WHERE l.linked_voucher_no != '' OR l.pipeline_stage IN ('Confirmed', 'Paid')
             ORDER BY l.id DESC LIMIT 40"
        )->fetchAll();
        $unreconciled = array_values(array_filter($recon, static function (array $x): bool {
            $vPaid = in_array(strtoupper((string) ($x['voucher_payment_status'] ?? '')), ['PAID', 'SETTLED'], true);
            return ($vPaid && $x['pipeline_stage'] !== 'Paid') || ($x['pipeline_stage'] === 'Paid' && (float) $x['final_paid_eur'] <= 0.0);
        }));
        return $base + [
            'voucher_cashier_reconciliation' => $recon,
            'unreconciled_anomalies_count'   => count($unreconciled),
            'unreconciled_anomalies'         => $unreconciled,
        ];
    }

    if ($role === 'tarek') {
        $fx = function_exists('sc_erp_fx_rates') ? sc_erp_fx_rates($pdo) : ['EUR' => 57.0, 'USD' => 50.0, 'GBP' => 64.0];
        $attr = sc_crm_attribution_report($pdo);
        $safes = [];
        try {
            $safes = $pdo->query('SELECT code, name_en, bal_egp, bal_usd, bal_eur, bal_gbp FROM safes_wallets ORDER BY id ASC')->fetchAll();
        } catch (Throwable $e) {
        }
        $paidEur = (float) $summary['total_paid_eur'];
        $estGrossMarginEur = round($paidEur * 0.64, 2);
        return $base + [
            'fx_rates_egp'                => $fx,
            'realized_crm_revenue_eur'    => $paidEur,
            'realized_crm_revenue_egp_eq' => round($paidEur * (float) ($fx['EUR'] ?? 57.0), 2),
            'estimated_contribution_eur'  => $estGrossMarginEur,
            'channel_unit_economics'      => $attr['by_channel'],
            'treasury_safes_snapshot'     => $safes,
        ];
    }

    // Default: `sales_team`
    $leadsData   = sc_crm_query_leads($pdo, ['limit' => 50], $scope);
    $threadsData = sc_crm_query_threads($pdo, ['limit' => 30], $scope);
    return $base + [
        'pipeline_leads' => $leadsData['leads'],
        'inbox_threads'  => $threadsData['threads'],
    ];
}

/**
 * Record authenticated AI agent / sales REST request telemetry in `ai_agent_api_audit`.
 */
function sc_crm_log_agent_audit(
    PDO $pdo,
    string $agentRole,
    string $authMode,
    string $actorId,
    string $method,
    string $action,
    int $httpStatus = 200,
    array $summary = []
): void {
    try {
        sc_crm_ensure_schema($pdo);
        $ip = (string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['HTTP_X_REAL_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '');
        $ipHash = $ip !== '' ? substr(hash('sha256', $ip . '|' . gmdate('Y-m')), 0, 20) : '';
        $pdo->prepare(
            'INSERT INTO ai_agent_api_audit
             (created_at, agent_role, auth_mode, actor_id, http_method, action, http_status, ip_hash, summary_json)
             VALUES (?,?,?,?,?,?,?,?,?)'
        )->execute([
            gmdate('c'),
            $agentRole,
            $authMode,
            $actorId,
            strtoupper($method),
            $action,
            $httpStatus,
            $ipHash,
            json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
        ]);
    } catch (Throwable $e) {
    }
}

/**
 * Build the complete Omnichannel CRM & AI Hub workspace payload for `erp-app.php`.
 */
function sc_crm_workspace_payload(PDO $pdo, array $user, array $perms, array $filters = []): array
{
    sc_crm_ensure_schema($pdo);

    $canSeeAll = strtoupper((string) ($user['role_code'] ?? '')) !== 'ONLINE_SELLER' && (
        in_array('crm.manage_leads_ads', $perms, true)
        || in_array('bi.view_executive', $perms, true)
        || in_array('gl.view_all_ledgers', $perms, true)
    );

    $scope = [];
    if (!$canSeeAll) {
        $scope = [
            'seller_username' => (string) ($user['username'] ?? ''),
            'sales_rep_code'  => (string) ($user['rep_scope'] ?? ''),
        ];
    }

    $summary     = sc_crm_summary_metrics($pdo, $scope);
    $leadsResult = sc_crm_query_leads($pdo, array_merge(['limit' => 120], $filters), $scope);
    $threadsRes  = sc_crm_query_threads($pdo, ['limit' => 60], $scope);
    $attribution = sc_crm_attribution_report($pdo, $scope);
    if (!empty($scope['seller_username'])) {
        [$evScopeSql, $evScopeArgs] = sc_crm_scope_sql($scope);
        $evSt = $pdo->prepare(
            "SELECT * FROM omnichannel_crm_events
             WHERE lead_event_id IN (SELECT event_id FROM website_leads_crm WHERE 1=1 {$evScopeSql})
             ORDER BY id DESC LIMIT 30"
        );
        $evSt->execute($evScopeArgs);
        $recentEvents = $evSt->fetchAll();
    } else {
        $recentEvents = $pdo->query('SELECT * FROM omnichannel_crm_events ORDER BY id DESC LIMIT 30')->fetchAll();
    }
    $agentAudit   = $pdo->query(
        'SELECT agent_role, COUNT(*) AS calls, MAX(created_at) AS last_call_at
         FROM ai_agent_api_audit
         GROUP BY agent_role'
    )->fetchAll();
    $auditByRole = [];
    foreach ($agentAudit as $ar) {
        $auditByRole[(string) $ar['agent_role']] = $ar;
    }

    $agentsStatus = [];
    $roleMeta = [
        'lara'           => ['name_en' => 'Lara — Customer Care & Meta/WA Concierge', 'name_ar' => 'لارا — خدمة العملاء ومساعد الواتساب وميتا', 'pii_scope' => 'Full Guest Care'],
        'hossam'         => ['name_en' => 'Hossam — Performance Ads & ROAS Attribution', 'name_ar' => 'حسام — الإعلانات الممولة وتتبع العائد ROAS', 'pii_scope' => 'Attribution & OCT'],
        'ayman'          => ['name_en' => 'Ayman — Website, Feeds & Webhook Custodian', 'name_ar' => 'أيمن — الموقع والربط التقني والويب هوك', 'pii_scope' => 'Diagnostics Only'],
        'karim'          => ['name_en' => 'Karim — Cloud ERP, Vouchers & Boat Ops', 'name_ar' => 'كريم — منظومة ERP والفوتشرات والتشغيل', 'pii_scope' => 'Vouchers & Check-In'],
        'nadia'          => ['name_en' => 'Nadia — Chief Accountant & Cashier Auditor', 'name_ar' => 'نادية — رئيسة الحسابات ومراجعة التحصيل', 'pii_scope' => 'Voucher-to-Cash Audit'],
        'tarek'          => ['name_en' => 'Tarek — CFO, Multi-Currency Treasury & Margin', 'name_ar' => 'طارق — المدير المالي والخزينة والربحية', 'pii_scope' => 'Executive Treasury'],
        'hadeer'         => ['name_en' => 'Hadeer — AI Creative, Banner, Gallery & Reels Director', 'name_ar' => 'هدير — مديرة التصميمات والبانرات والريلز الذكية', 'pii_scope' => 'PII-Minimized (Aggregates)'],
        'video_director' => ['name_en' => 'Video Director — Reels & Creative Hook AI', 'name_ar' => 'مخرج الفيديو — صناعة الريلز والكريتيف', 'pii_scope' => 'PII-Minimized (Aggregates)'],
        'sales_team'     => ['name_en' => 'Online Sales Team — 5-Stage Pipeline Desk', 'name_ar' => 'فريق المبيعات أونلاين — إدارة الصفقات', 'pii_scope' => 'Full Pipeline & Vouchers'],
    ];
    foreach ($roleMeta as $rk => $rm) {
        $roleKeySet = sc_secret('CRM_AGENT_KEY_' . strtoupper($rk), '') !== '';
        $masterSet  = (defined('CRM_API_SECRET') && CRM_API_SECRET !== '') || (defined('CRM_API_TOKEN_SHA256') && CRM_API_TOKEN_SHA256 !== '');
        $stat       = $auditByRole[$rk] ?? null;
        $agentsStatus[] = [
            'role'           => $rk,
            'name_en'        => $rm['name_en'],
            'name_ar'        => $rm['name_ar'],
            'pii_scope'      => $rm['pii_scope'],
            'api_ready'      => true,
            'key_configured' => $roleKeySet || $masterSet,
            'session_ready'  => true,
            'api_calls'      => (int) ($stat['calls'] ?? 0),
            'last_call_at'   => (string) ($stat['last_call_at'] ?? ''),
        ];
    }

    return [
        'ok'            => true,
        'version'       => 'v3.7',
        'endpoint'      => (defined('SITE_URL') ? SITE_URL : 'https://seacollegediveclub.com') . '/api/omnichannel-crm',
        'summary'       => $summary,
        'leads'         => $leadsResult['leads'],
        'leads_total'   => $leadsResult['total'],
        'threads'       => $threadsRes['threads'],
        'attribution'   => $attribution,
        'recent_events' => $recentEvents,
        'agents_status' => $agentsStatus,
        'stages'        => SC_CRM_STAGES,
        'channels'      => SC_CRM_CHANNELS,
    ];
}
