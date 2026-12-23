<?php
/**
 * Sea College Dive Club — Admin CMS API Module: Global Settings, Ad Pixels,
 * Masked Secrets Vault & Unified Leads/Check-Ins/WhatsApp/Lara Inbox (`settings.*` & `inbox.*`).
 *
 * Security & Architecture Guarantees:
 * - Zero secret leakage: Secret keys (`META_CAPI_TOKEN`, `META_ACCESS_TOKEN`, `GOOGLE_PLACES_API_KEY`,
 *   `TRIPADVISOR_API_KEY`, `GEMINI_API_KEY`, `SMTP_PASS`, `PRICE_SYNC_SECRET`, `ADMIN_PASSWORD_HASH`, etc.)
 *   are NEVER written to `settings.json` or `cms.sqlite3`, and NEVER returned in plaintext over GET!
 * - Blank or `••••`-masked secret inputs on POST are ignored so existing secrets in `SC_SECRETS_FILE`
 *   are preserved atomically via `sc_cms_update_secrets()`.
 * - `CURRENCY_RATES` locks `EUR = 1.0` and accepts only finite strictly positive (`> 0`) numbers.
 * - Unified Inbox aggregates `leads.csv`, `diver_checkins.csv`, `wa_clicks.csv`, read-only ERP SQLite
 *   tables (when present), and `lara_inbox_log.jsonl` / `lara_email_log.jsonl` with formula-safe CSV export.
 */
declare(strict_types=1);

if (!defined('ROOT_DIR')) {
    http_response_code(403);
    exit('Forbidden');
}

require_once __DIR__ . '/../csv_safety.php';

/**
 * Editable secret keys managed via `config/secrets.php` (`SC_SECRETS_FILE`).
 * Note: `ADMIN_PASSWORD_HASH` is intentionally excluded from `settings.*` writes
 * (managed exclusively via `auth.change_password` / `docs/admin_passwd.php`).
 *
 * @return list<string>
 */
function sc_si_editable_secret_keys(): array
{
    return [
        'META_CAPI_TOKEN',
        'META_ACCESS_TOKEN',
        'META_APP_SECRET',
        'META_WEBHOOK_VERIFY_TOKEN',
        'GOOGLE_PLACES_API_KEY',
        'TRIPADVISOR_API_KEY',
        'GEMINI_API_KEY',
        'SMTP_PASS',
        'PRICE_SYNC_SECRET',
        'GBP_CLIENT_ID',
        'GBP_CLIENT_SECRET',
        'GBP_REFRESH_TOKEN',
        'GBP_ACCOUNT_ID',
        'SEMRUSH_API_KEY',
    ];
}

/**
 * Build strictly masked secret status map (reveals 0 characters of any secret!).
 *
 * @return array<string,array{configured:bool,masked:string}>
 */
function sc_si_masked_secrets_status(): array
{
    $secrets = sc_cms_load_secrets();
    $out = [];
    foreach (sc_si_editable_secret_keys() as $k) {
        $raw = $secrets[$k] ?? sc_secret($k, '');
        $has = is_scalar($raw) && !is_bool($raw) && trim((string) $raw) !== '';
        $out[$k] = [
            'configured' => $has,
            'has_value'  => $has,
            'masked'     => $has ? '••••••••••••' : '',
        ];
    }
    return $out;
}

/**
 * Return current effective non-secret settings snapshot for `/admin` UI.
 *
 * @return array<string,mixed>
 */
function sc_si_current_settings_snapshot(): array
{
    $cms = sc_cms_settings();
    $biz = is_array($cms['BUSINESS'] ?? null) ? array_replace(BUSINESS, $cms['BUSINESS']) : BUSINESS;
    $social = is_array($cms['SOCIAL'] ?? null) ? array_replace(SOCIAL, $cms['SOCIAL']) : SOCIAL;
    $rates = CURRENCY_RATES;
    if (isset($cms['CURRENCY_RATES']) && is_array($cms['CURRENCY_RATES'])) {
        foreach ($cms['CURRENCY_RATES'] as $cc => $rv) {
            $code = strtoupper(trim((string) $cc));
            if ($code !== 'EUR' && isset($rates[$code]) && is_numeric($rv) && (float) $rv > 0) {
                $rates[$code] = round((float) $rv, 4);
            }
        }
    }
    $rates['EUR'] = 1.0;

    return [
        'SITE_NAME'                 => sc_cms_str($cms['SITE_NAME'] ?? SITE_NAME, SITE_NAME),
        'WHATSAPP_NUMBER'           => sc_cms_str($cms['WHATSAPP_NUMBER'] ?? WHATSAPP_NUMBER, WHATSAPP_NUMBER),
        'LEAD_NOTIFY_EMAIL'         => sc_cms_str($cms['LEAD_NOTIFY_EMAIL'] ?? LEAD_NOTIFY_EMAIL, LEAD_NOTIFY_EMAIL),
        'LEAD_NOTIFY_CC_EMAIL'      => array_key_exists('LEAD_NOTIFY_CC_EMAIL', $cms) ? sc_cms_str($cms['LEAD_NOTIFY_CC_EMAIL']) : (defined('LEAD_NOTIFY_CC_EMAIL') ? LEAD_NOTIFY_CC_EMAIL : ''),
        'LARA_STAGE_MODE'           => sc_cms_str($cms['LARA_STAGE_MODE'] ?? LARA_STAGE_MODE, LARA_STAGE_MODE),
        'MAPS_URL'                  => sc_cms_str($cms['MAPS_URL'] ?? MAPS_URL, MAPS_URL),
        'MAPS_EMBED_QUERY'          => sc_cms_str($cms['MAPS_EMBED_QUERY'] ?? MAPS_EMBED_QUERY, MAPS_EMBED_QUERY),
        'GOOGLE_PLACE_ID'           => sc_cms_str($cms['GOOGLE_PLACE_ID'] ?? GOOGLE_PLACE_ID, GOOGLE_PLACE_ID),
        'BUSINESS'                  => [
            'legal_name'    => sc_cms_str($biz['legal_name'] ?? ''),
            'street'        => sc_cms_str($biz['street'] ?? ''),
            'postal_code'   => sc_cms_str($biz['postal_code'] ?? ''),
            'city'          => sc_cms_str($biz['city'] ?? ''),
            'region'        => sc_cms_str($biz['region'] ?? ''),
            'country'       => sc_cms_str($biz['country'] ?? 'EG'),
            'lat'           => (float) ($biz['lat'] ?? 27.9805263),
            'lng'           => (float) ($biz['lng'] ?? 34.4239091),
            'phone'         => sc_cms_str($biz['phone'] ?? ''),
            'phone_display' => sc_cms_str($biz['phone_display'] ?? ''),
            'email'         => sc_cms_str($biz['email'] ?? ''),
            'hours'         => sc_cms_str($biz['hours'] ?? ''),
            'hours_display' => sc_cms_str($biz['hours_display'] ?? ''),
            'padi_level'    => sc_cms_str($biz['padi_level'] ?? ''),
            'founded'       => sc_cms_str($biz['founded'] ?? '2019'),
            'price_range'   => sc_cms_str($biz['price_range'] ?? '€€'),
        ],
        'SOCIAL'                    => [
            'youtube'     => sc_cms_str($social['youtube'] ?? ''),
            'instagram'   => sc_cms_str($social['instagram'] ?? ''),
            'facebook'    => sc_cms_str($social['facebook'] ?? ''),
            'tiktok'      => sc_cms_str($social['tiktok'] ?? ''),
            'telegram'    => sc_cms_str($social['telegram'] ?? ''),
            'tripadvisor' => sc_cms_str($social['tripadvisor'] ?? ''),
        ],
        'CURRENCY_RATES'            => $rates,
        'GTM_ID'                    => sc_cms_str($cms['GTM_ID'] ?? GTM_ID),
        'GA4_ID'                    => sc_cms_str($cms['GA4_ID'] ?? GA4_ID),
        'GA4_VIA_GTM'               => array_key_exists('GA4_VIA_GTM', $cms) ? !empty($cms['GA4_VIA_GTM']) : GA4_VIA_GTM,
        'GOOGLE_ADS_ID'             => sc_cms_str($cms['GOOGLE_ADS_ID'] ?? GOOGLE_ADS_ID),
        'GOOGLE_ADS_LEAD_LABEL'     => sc_cms_str($cms['GOOGLE_ADS_LEAD_LABEL'] ?? GOOGLE_ADS_LEAD_LABEL),
        'GOOGLE_ADS_WHATSAPP_LABEL' => sc_cms_str($cms['GOOGLE_ADS_WHATSAPP_LABEL'] ?? GOOGLE_ADS_WHATSAPP_LABEL),
        'GOOGLE_ADS_CALL_LABEL'     => sc_cms_str($cms['GOOGLE_ADS_CALL_LABEL'] ?? GOOGLE_ADS_CALL_LABEL),
        'GOOGLE_ADS_VIA_GTM'        => array_key_exists('GOOGLE_ADS_VIA_GTM', $cms) ? !empty($cms['GOOGLE_ADS_VIA_GTM']) : GOOGLE_ADS_VIA_GTM,
        'GSC_VERIFICATION'          => sc_cms_str($cms['GSC_VERIFICATION'] ?? GSC_VERIFICATION),
        'GTG_ENABLED'               => array_key_exists('GTG_ENABLED', $cms) ? !empty($cms['GTG_ENABLED']) : GTG_ENABLED,
        'META_PIXEL_ID'             => sc_cms_str($cms['META_PIXEL_ID'] ?? META_PIXEL_ID),
        'META_CATALOG_ID'           => sc_cms_str($cms['META_CATALOG_ID'] ?? META_CATALOG_ID),
        'FB_DOMAIN_VERIFICATION'    => sc_cms_str($cms['FB_DOMAIN_VERIFICATION'] ?? FB_DOMAIN_VERIFICATION),
        'META_CAPI_TEST_CODE'       => sc_cms_str($cms['META_CAPI_TEST_CODE'] ?? META_CAPI_TEST_CODE),
        'TIKTOK_PIXEL_ID'           => sc_cms_str($cms['TIKTOK_PIXEL_ID'] ?? TIKTOK_PIXEL_ID),
        'MICROSOFT_UET_ID'          => sc_cms_str($cms['MICROSOFT_UET_ID'] ?? MICROSOFT_UET_ID),
        'LINKEDIN_PARTNER_ID'       => sc_cms_str($cms['LINKEDIN_PARTNER_ID'] ?? LINKEDIN_PARTNER_ID),
        'ENABLE_META_PIXEL'         => array_key_exists('ENABLE_META_PIXEL', $cms) ? !empty($cms['ENABLE_META_PIXEL']) : ENABLE_META_PIXEL,
        'ENABLE_TIKTOK_PIXEL'       => array_key_exists('ENABLE_TIKTOK_PIXEL', $cms) ? !empty($cms['ENABLE_TIKTOK_PIXEL']) : ENABLE_TIKTOK_PIXEL,
        'ENABLE_MICROSOFT_UET'      => array_key_exists('ENABLE_MICROSOFT_UET', $cms) ? !empty($cms['ENABLE_MICROSOFT_UET']) : ENABLE_MICROSOFT_UET,
        'ENABLE_LINKEDIN_TAG'       => array_key_exists('ENABLE_LINKEDIN_TAG', $cms) ? !empty($cms['ENABLE_LINKEDIN_TAG']) : ENABLE_LINKEDIN_TAG,
        'LARA_WHATSAPP_AUTOREPLY'   => array_key_exists('LARA_WHATSAPP_AUTOREPLY', $cms) ? !empty($cms['LARA_WHATSAPP_AUTOREPLY']) : LARA_WHATSAPP_AUTOREPLY,
        'CRM_WEBHOOK_URL'           => sc_cms_str($cms['CRM_WEBHOOK_URL'] ?? CRM_WEBHOOK_URL),
    ];
}

/**
 * Parse an RFC-4180 CSV file safely into associative records (newest first).
 *
 * @param list<string> $fallbackHeaders
 * @return list<array<string,string>>
 */
function sc_si_read_csv_records(string $csvPath, array $fallbackHeaders = [], int $maxRows = 400): array
{
    if (!is_file($csvPath) || (int) @filesize($csvPath) <= 0) {
        return [];
    }
    $fh = @fopen($csvPath, 'rb');
    if ($fh === false) {
        return [];
    }

    $headers = null;
    $rows = [];
    $knownHeaderCol0 = ['received_at', 'submitted_at', 'clicked_at', 'checkin_id', 'timestamp', 'date', 'id'];

    while (($cols = fgetcsv($fh, 0, ',', '"', '')) !== false) {
        if ($cols === [null] || $cols === []) {
            continue;
        }
        if ($headers === null) {
            $c0 = strtolower(trim(sc_cms_str($cols[0] ?? '')));
            if (in_array($c0, $knownHeaderCol0, true)) {
                $headers = array_map(static fn($h): string => trim(sc_cms_str($h)), $cols);
                continue;
            }
            $headers = $fallbackHeaders !== [] ? $fallbackHeaders : array_map(static fn(int $i): string => 'col_' . $i, array_keys($cols));
        }
        $assoc = [];
        foreach ($cols as $idx => $val) {
            $key = $headers[$idx] ?? ('col_' . $idx);
            if ($key !== '') {
                $assoc[$key] = sc_cms_str($val);
            }
        }
        $rows[] = $assoc;
    }
    fclose($fh);

    $rows = array_reverse($rows);
    return array_slice($rows, 0, $maxRows);
}

/**
 * Parse `.jsonl` log file safely into associative records (newest first).
 *
 * @return list<array<string,mixed>>
 */
function sc_si_read_jsonl_records(string $jsonlPath, string $defaultChannel = 'lara', int $maxRows = 300): array
{
    if (!is_file($jsonlPath) || (int) @filesize($jsonlPath) <= 0) {
        return [];
    }
    $fh = @fopen($jsonlPath, 'rb');
    if ($fh === false) {
        return [];
    }
    $rows = [];
    while (($line = fgets($fh)) !== false) {
        $trimmed = trim($line);
        if ($trimmed === '') {
            continue;
        }
        $dec = json_decode($trimmed, true);
        if (is_array($dec)) {
            if (empty($dec['channel'])) {
                $dec['channel'] = $defaultChannel;
            }
            $rows[] = $dec;
        }
    }
    fclose($fh);

    $rows = array_reverse($rows);
    return array_slice($rows, 0, $maxRows);
}

/**
 * Collect Unified Leads, Pre-Arrival Diver Check-Ins, WhatsApp Clicks & Lara Concierge Logs
 * with zero side effects and read-only ERP SQLite enrichment.
 *
 * @return array{leads:list<array<string,mixed>>,checkins:list<array<string,mixed>>,wa_clicks:list<array<string,mixed>>,lara:list<array<string,mixed>>,counts:array<string,int>}
 */
function sc_si_collect_unified_inbox(string $searchQ = ''): array
{
    $leadsDir = defined('LEADS_STORAGE_DIR') ? rtrim(LEADS_STORAGE_DIR, '/') : (ROOT_DIR . '/storage');
    $prodStorage = ROOT_DIR . '/storage';
    $isHermetic = ($leadsDir !== $prodStorage);

    // 1. Website Booking & Contact Leads (`leads.csv` + optional read-only ERP SQLite)
    $leads = sc_si_read_csv_records($leadsDir . '/leads.csv', [
        'received_at', 'event_id', 'form', 'lang', 'name', 'phone', 'email', 'interest', 'people', 'date', 'hotel', 'level', 'message', 'cart', 'estimated_total_eur',
    ]);
    $seenLeadIds = [];
    foreach ($leads as $l) {
        if (!empty($l['event_id'])) {
            $seenLeadIds[(string) $l['event_id']] = true;
        }
    }

    // 2. Pre-Arrival Diver Check-Ins (`diver_checkins.csv` + `checkins.csv`)
    $checkins = sc_si_read_csv_records($leadsDir . '/diver_checkins.csv', [
        'submitted_at', 'checkin_id', 'lead_event_id', 'lang', 'name', 'phone', 'arrival_date', 'hotel', 'room_number', 'divers_count', 'cert_agency', 'cert_number', 'logged_dives', 'last_dive_date',
    ]);
    if (is_file($leadsDir . '/checkins.csv')) {
        $extraCi = sc_si_read_csv_records($leadsDir . '/checkins.csv');
        foreach ($extraCi as $eci) {
            $checkins[] = $eci;
        }
    }
    $seenCheckinIds = [];
    foreach ($checkins as $ci) {
        if (!empty($ci['checkin_id'])) {
            $seenCheckinIds[(string) $ci['checkin_id']] = true;
        }
    }

    // Optional read-only ERP SQLite enrichment (`SC_ERP_DB_PATH`)
    $erpPath = (is_string(getenv('SC_ERP_DB_PATH')) && trim((string) getenv('SC_ERP_DB_PATH')) !== '')
        ? trim((string) getenv('SC_ERP_DB_PATH'))
        : (ROOT_DIR . '/storage/erp/sea_college_bigdata.sqlite3');
    if (is_file($erpPath) && (int) @filesize($erpPath) > 0) {
        try {
            $erpPdo = new \PDO('sqlite:' . $erpPath, null, null, [
                \PDO::ATTR_ERRMODE           => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
                \PDO::SQLITE_ATTR_OPEN_FLAGS => \PDO::SQLITE_OPEN_READONLY,
            ]);
            $tables = array_column(
                $erpPdo->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll() ?: [],
                'name'
            );
            $tSet = array_flip($tables);
            foreach (['website_leads_crm', 'website_leads'] as $ltbl) {
                if (isset($tSet[$ltbl])) {
                    $erpRows = $erpPdo->query("SELECT * FROM {$ltbl} ORDER BY rowid DESC LIMIT 150")->fetchAll() ?: [];
                    foreach ($erpRows as $er) {
                        $evId = sc_cms_str($er['event_id'] ?? ($er['lead_id'] ?? ''));
                        if ($evId !== '' && isset($seenLeadIds[$evId])) {
                            continue;
                        }
                        if ($evId !== '') {
                            $seenLeadIds[$evId] = true;
                        }
                        $leads[] = [
                            'received_at'         => sc_cms_str($er['received_at'] ?? ($er['created_at'] ?? '')),
                            'event_id'            => $evId,
                            'form'                => sc_cms_str($er['form'] ?? 'erp'),
                            'lang'                => sc_cms_str($er['lang'] ?? 'en'),
                            'name'                => sc_cms_str($er['guest_name'] ?? ($er['name'] ?? '')),
                            'phone'               => sc_cms_str($er['phone'] ?? ''),
                            'email'               => sc_cms_str($er['email'] ?? ''),
                            'interest'            => sc_cms_str($er['interest_items'] ?? ($er['interest'] ?? '')),
                            'people'              => sc_cms_str($er['people'] ?? ($er['pax'] ?? '1')),
                            'date'                => sc_cms_str($er['trip_date'] ?? ($er['preferred_date'] ?? ($er['date'] ?? ''))),
                            'hotel'               => sc_cms_str($er['hotel'] ?? ''),
                            'estimated_total_eur' => sc_cms_str($er['estimated_eur'] ?? ($er['estimated_total_eur'] ?? '0')),
                        ];
                    }
                    break;
                }
            }
            if (isset($tSet['diver_checkins'])) {
                $ciRows = $erpPdo->query('SELECT * FROM diver_checkins ORDER BY rowid DESC LIMIT 150')->fetchAll() ?: [];
                foreach ($ciRows as $cr) {
                    $cid = sc_cms_str($cr['checkin_id'] ?? '');
                    if ($cid !== '' && isset($seenCheckinIds[$cid])) {
                        continue;
                    }
                    if ($cid !== '') {
                        $seenCheckinIds[$cid] = true;
                    }
                    $checkins[] = array_map(static fn($v): string => sc_cms_str($v), $cr);
                }
            }
        } catch (\Throwable) {
            // Ignore read-only ERP inspection issues safely
        }
    }

    // 3. WhatsApp & Phone Attribution Clicks (`wa_clicks.csv`)
    $waClicks = sc_si_read_csv_records($leadsDir . '/wa_clicks.csv', [
        'clicked_at', 'event_id', 'kind', 'placement', 'lang', 'item_id', 'item_name', 'value_eur', 'qty', 'date', 'hotel', 'page_url',
    ]);

    // 4. Lara Meta/WhatsApp & Email Concierge JSONL Logs
    $lara = [];
    $laraSeen = [];
    $jsonlCandidates = [
        [$leadsDir . '/lara_inbox_log.jsonl', 'whatsapp'],
        [$leadsDir . '/lara_email_log.jsonl', 'email'],
    ];
    if (!$isHermetic) {
        // Check repo storage fallback only when not running hermetically
        if (is_file($prodStorage . '/lara_inbox_log.jsonl') && $leadsDir !== $prodStorage) {
            $jsonlCandidates[] = [$prodStorage . '/lara_inbox_log.jsonl', 'whatsapp'];
        }
        if (is_file($prodStorage . '/lara_email_log.jsonl') && $leadsDir !== $prodStorage) {
            $jsonlCandidates[] = [$prodStorage . '/lara_email_log.jsonl', 'email'];
        }
    }
    foreach ($jsonlCandidates as [$jPath, $defCh]) {
        foreach (sc_si_read_jsonl_records($jPath, $defCh) as $jr) {
            $ts = sc_cms_str($jr['ts'] ?? ($jr['timestamp'] ?? ($jr['created_at'] ?? '')));
            $sender = sc_cms_str($jr['sender'] ?? ($jr['from'] ?? ($jr['phone'] ?? ($jr['email'] ?? ''))));
            $name = sc_cms_str($jr['name'] ?? ($jr['sender_name'] ?? $sender));
            $text = sc_cms_str($jr['text'] ?? ($jr['message'] ?? ($jr['subject'] ?? ($jr['reply'] ?? ''))));
            $dedup = $ts . '|' . $sender . '|' . $text;
            if (isset($laraSeen[$dedup])) {
                continue;
            }
            $laraSeen[$dedup] = true;
            $lara[] = [
                'ts'      => $ts,
                'channel' => sc_cms_str($jr['channel'] ?? $defCh, $defCh),
                'sender'  => $sender,
                'name'    => $name,
                'text'    => $text,
                'reply'   => sc_cms_str($jr['reply'] ?? ($jr['lara_reply'] ?? '')),
                'lang'    => sc_cms_str($jr['lang'] ?? 'en'),
            ];
        }
    }

    if ($searchQ !== '') {
        $needle = mb_strtolower($searchQ, 'UTF-8');
        $filterFn = static function (array $row) use ($needle): bool {
            $blob = mb_strtolower((string) json_encode($row, JSON_UNESCAPED_UNICODE), 'UTF-8');
            return str_contains($blob, $needle);
        };
        $leads    = array_values(array_filter($leads, $filterFn));
        $checkins = array_values(array_filter($checkins, $filterFn));
        $waClicks = array_values(array_filter($waClicks, $filterFn));
        $lara     = array_values(array_filter($lara, $filterFn));
    }

    return [
        'leads'     => $leads,
        'checkins'  => $checkins,
        'wa_clicks' => $waClicks,
        'lara'      => $lara,
        'counts'    => [
            'leads'     => count($leads),
            'checkins'  => count($checkins),
            'wa_clicks' => count($waClicks),
            'lara'      => count($lara),
            'total'     => count($leads) + count($checkins) + count($waClicks) + count($lara),
        ],
    ];
}

/**
 * Neutralize spreadsheet formula injection (`=`, `+`, `-`, `@`, `\t`, `\r`) for CSV export cells.
 */
function sc_si_safe_csv_cell(mixed $val): string
{
    $s = is_scalar($val) && !is_bool($val)
        ? (string) $val
        : (is_bool($val) ? ($val ? '1' : '0') : (string) json_encode($val, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $s = str_replace("\0", '', $s);
    if (sc_is_csv_formula($s)) {
        return "'" . $s;
    }
    return $s;
}

/* =========================================================================
 * 1. Unified Inbox GET Endpoints (`inbox.*` & `settings.inbox`)
 * ======================================================================= */
if (($prefix === 'inbox' && in_array($subAction, ['list', 'get', 'all', 'load'], true))
    || ($prefix === 'settings' && $subAction === 'inbox')
) {
    sc_admin_require_method('GET');

    $channel = strtolower(trim(sc_cms_str($params['channel'] ?? ($params['type'] ?? 'all'), 'all')));
    $searchQ = trim(sc_cms_str($params['q'] ?? ''));
    $data = sc_si_collect_unified_inbox($searchQ);

    $selectedItems = match ($channel) {
        'leads'              => $data['leads'],
        'checkins', 'checkin'=> $data['checkins'],
        'wa_clicks', 'wa'    => $data['wa_clicks'],
        'lara'               => $data['lara'],
        default              => $data['leads'],
    };

    sc_admin_json([
        'channel'   => $channel,
        'counts'    => $data['counts'],
        'items'     => $selectedItems,
        'leads'     => $data['leads'],
        'checkins'  => $data['checkins'],
        'wa_clicks' => $data['wa_clicks'],
        'lara'      => $data['lara'],
        'erp_url'   => '/app',
    ]);
}

/* =========================================================================
 * 2. Formula-Safe CSV Export (`inbox.export` / `inbox.export_csv` / `inbox.csv` / `inbox.download`)
 * ======================================================================= */
if ($prefix === 'inbox' && in_array($subAction, ['export', 'export_csv', 'csv', 'download'], true)) {
    sc_admin_require_method('GET');

    $channel = strtolower(trim(sc_cms_str($params['channel'] ?? ($params['type'] ?? 'leads'), 'leads')));
    $searchQ = trim(sc_cms_str($params['q'] ?? ''));
    $data = sc_si_collect_unified_inbox($searchQ);

    [$rows, $columns, $fnameSlug] = match ($channel) {
        'checkins', 'checkin' => [
            $data['checkins'],
            ['submitted_at', 'checkin_id', 'name', 'phone', 'arrival_date', 'hotel', 'divers_count', 'cert_agency', 'cert_number', 'logged_dives', 'last_dive_date', 'wetsuit_size', 'bcd_size', 'fin_size', 'medical_flags', 'lang'],
            'diver-checkins',
        ],
        'wa_clicks', 'wa' => [
            $data['wa_clicks'],
            ['clicked_at', 'event_id', 'kind', 'placement', 'item_id', 'item_name', 'value_eur', 'qty', 'date', 'hotel', 'lang', 'gclid', 'fbclid', 'seller'],
            'whatsapp-clicks',
        ],
        'lara' => [
            $data['lara'],
            ['ts', 'channel', 'name', 'sender', 'lang', 'text', 'reply'],
            'lara-concierge',
        ],
        default => [
            $data['leads'],
            ['received_at', 'event_id', 'form', 'lang', 'name', 'phone', 'email', 'interest', 'people', 'date', 'hotel', 'level', 'estimated_total_eur', 'seller', 'message'],
            'website-leads',
        ],
    };

    if (!headers_sent()) {
        header('Content-Type: text/csv; charset=utf-8', true);
        header('Content-Disposition: attachment; filename="sea-college-' . $fnameSlug . '.csv"', true);
        header('Cache-Control: no-store, no-cache, must-revalidate', true);
    }

    $outFp = fopen('php://output', 'wb');
    if ($outFp !== false) {
        fputcsv($outFp, $columns, ',', '"', '');
        foreach ($rows as $r) {
            if (!is_array($r)) {
                continue;
            }
            $line = [];
            foreach ($columns as $col) {
                $line[] = sc_si_safe_csv_cell($r[$col] ?? '');
            }
            fputcsv($outFp, $line, ',', '"', '');
        }
        fclose($outFp);
    }
    exit;
}

/* =========================================================================
 * 3. Global Settings & Masked Secrets GET (`settings.get` / `settings.init` / `settings.load`)
 * ======================================================================= */
if ($prefix === 'settings' && in_array($subAction, ['get', 'init', 'load'], true)) {
    sc_admin_require_method('GET');

    sc_admin_json([
        'settings'       => sc_si_current_settings_snapshot(),
        'secrets_status' => sc_si_masked_secrets_status(),
        'erp_url'        => '/app',
    ]);
}

/* =========================================================================
 * 4. Global Settings & Atomic Secrets POST (`settings.save*` / `settings.update*` / `settings.secrets`)
 * ======================================================================= */
if ($prefix === 'settings' && in_array($subAction, [
    'save',
    'update',
    'save_general',
    'save_all',
    'save_secrets',
    'update_secrets',
    'secrets',
], true)) {
    sc_admin_require_method('POST');

    $editableSecrets = sc_si_editable_secret_keys();
    $editableSecretSet = array_fill_keys($editableSecrets, true);

    // 1) Collect candidate secret updates from `$body['secrets']` and top-level secret keys
    $rawSecretCandidates = [];
    if (isset($body['secrets']) && is_array($body['secrets'])) {
        foreach ($body['secrets'] as $sk => $sv) {
            if (is_string($sk)) {
                $upperSk = strtoupper(trim($sk));
                if (isset($editableSecretSet[$upperSk])) {
                    $rawSecretCandidates[$upperSk] = $sv;
                }
            }
        }
    }
    foreach ($editableSecrets as $sk) {
        if (array_key_exists($sk, $body)) {
            $rawSecretCandidates[$sk] = $body[$sk];
        }
    }

    $secretUpdates = [];
    $clearSecrets = isset($body['clear_secrets']) && is_array($body['clear_secrets']) ? $body['clear_secrets'] : [];
    foreach ($clearSecrets as $ck => $shouldClear) {
        $uck = is_string($ck) ? strtoupper(trim($ck)) : '';
        if ($shouldClear && isset($editableSecretSet[$uck])) {
            $secretUpdates[$uck] = '';
        }
    }

    foreach ($rawSecretCandidates as $sk => $sv) {
        if (!is_scalar($sv) || is_bool($sv)) {
            continue;
        }
        $trimmedSec = trim((string) $sv);
        // Preserve existing secrets when blank or masked (`••••` / `****`) placeholder is submitted!
        if ($trimmedSec === '' || str_contains($trimmedSec, '•') || (bool) preg_match('/^\*{4,}$/', $trimmedSec)) {
            continue;
        }
        $secretUpdates[$sk] = $trimmedSec;
    }

    if ($secretUpdates !== []) {
        if (!sc_cms_update_secrets($secretUpdates)) {
            sc_admin_error('Failed to update secrets file atomically.', 500);
        }
    }

    // 2) Process non-secret settings (skip if strictly a `save_secrets` call with no settings keys)
    $srcSettings = isset($body['settings']) && is_array($body['settings'])
        ? array_replace($body, $body['settings'])
        : $body;
    unset($srcSettings['action'], $srcSettings['csrf_token'], $srcSettings['settings'], $srcSettings['secrets'], $srcSettings['clear_secrets']);
    $srcSettings = sc_cms_strip_secret_keys($srcSettings);

    $cmsSettings = sc_cms_settings();
    $settingsModified = false;

    $nonEmptyScalars = ['SITE_NAME', 'MAPS_URL', 'MAPS_EMBED_QUERY', 'GOOGLE_PLACE_ID', 'LEAD_NOTIFY_EMAIL'];
    foreach ($nonEmptyScalars as $nk) {
        if (array_key_exists($nk, $srcSettings) && is_scalar($srcSettings[$nk]) && !is_bool($srcSettings[$nk])) {
            $val = trim((string) $srcSettings[$nk]);
            if ($val !== '') {
                if ($nk === 'LEAD_NOTIFY_EMAIL' && !filter_var($val, FILTER_VALIDATE_EMAIL)) {
                    sc_admin_error('Invalid LEAD_NOTIFY_EMAIL address.', 422);
                }
                $cmsSettings[$nk] = $val;
                $settingsModified = true;
            }
        }
    }

    if (array_key_exists('LARA_STAGE_MODE', $srcSettings) && is_scalar($srcSettings['LARA_STAGE_MODE']) && !is_bool($srcSettings['LARA_STAGE_MODE'])) {
        $stageVal = strtolower(trim((string) $srcSettings['LARA_STAGE_MODE']));
        if ($stageVal !== '') {
            if (!in_array($stageVal, ['dual', 'lara_only'], true)) {
                sc_admin_error('LARA_STAGE_MODE must be dual or lara_only.', 422);
            }
            $cmsSettings['LARA_STAGE_MODE'] = $stageVal;
            $settingsModified = true;
        }
    }

    if (array_key_exists('LEAD_NOTIFY_CC_EMAIL', $srcSettings) && is_scalar($srcSettings['LEAD_NOTIFY_CC_EMAIL']) && !is_bool($srcSettings['LEAD_NOTIFY_CC_EMAIL'])) {
        $ccVal = trim((string) $srcSettings['LEAD_NOTIFY_CC_EMAIL']);
        if ($ccVal !== '' && !filter_var($ccVal, FILTER_VALIDATE_EMAIL)) {
            sc_admin_error('Invalid LEAD_NOTIFY_CC_EMAIL address.', 422);
        }
        $cmsSettings['LEAD_NOTIFY_CC_EMAIL'] = $ccVal;
        $settingsModified = true;
    }

    if (array_key_exists('WHATSAPP_NUMBER', $srcSettings) && is_scalar($srcSettings['WHATSAPP_NUMBER']) && !is_bool($srcSettings['WHATSAPP_NUMBER'])) {
        $waDigits = preg_replace('/\D+/', '', (string) $srcSettings['WHATSAPP_NUMBER']) ?? '';
        if ($waDigits !== '') {
            if (strlen($waDigits) < 7 || strlen($waDigits) > 20) {
                sc_admin_error('WHATSAPP_NUMBER must contain 7 to 20 international digits.', 422);
            }
            $cmsSettings['WHATSAPP_NUMBER'] = $waDigits;
            $settingsModified = true;
        }
    }

    $optionalScalars = [
        'GTM_ID', 'GA4_ID', 'GOOGLE_ADS_ID', 'GOOGLE_ADS_LEAD_LABEL', 'GOOGLE_ADS_WHATSAPP_LABEL',
        'GOOGLE_ADS_CALL_LABEL', 'GSC_VERIFICATION', 'META_PIXEL_ID', 'FB_DOMAIN_VERIFICATION',
        'META_BUSINESS_ID', 'META_AD_ACCOUNT_ID', 'META_PAGE_ID', 'META_CATALOG_ID', 'META_CAPI_TEST_CODE',
        'META_IG_ID', 'META_WABA_ID', 'META_WABA_PHONE_ID', 'TIKTOK_PIXEL_ID', 'MICROSOFT_UET_ID',
        'LINKEDIN_PARTNER_ID', 'CRM_WEBHOOK_URL',
    ];
    foreach ($optionalScalars as $okKey) {
        if (array_key_exists($okKey, $srcSettings) && is_scalar($srcSettings[$okKey]) && !is_bool($srcSettings[$okKey])) {
            $cmsSettings[$okKey] = trim((string) $srcSettings[$okKey]);
            $settingsModified = true;
        }
    }

    $boolFlags = [
        'GA4_VIA_GTM', 'GOOGLE_ADS_VIA_GTM', 'GTG_ENABLED',
        'ENABLE_META_PIXEL', 'ENABLE_TIKTOK_PIXEL', 'ENABLE_MICROSOFT_UET', 'ENABLE_LINKEDIN_TAG',
        'LARA_WHATSAPP_AUTOREPLY',
    ];
    foreach ($boolFlags as $bf) {
        if (array_key_exists($bf, $srcSettings)) {
            $v = $srcSettings[$bf];
            if (is_bool($v)) {
                $cmsSettings[$bf] = $v;
            } elseif (is_int($v) || is_float($v)) {
                $cmsSettings[$bf] = ((int) $v !== 0);
            } elseif (is_string($v)) {
                $cmsSettings[$bf] = in_array(strtolower(trim($v)), ['1', 'true', 'yes', 'on'], true);
            }
            $settingsModified = true;
        }
    }

    // Nested `BUSINESS` NAP fields
    if (isset($srcSettings['BUSINESS']) && is_array($srcSettings['BUSINESS'])) {
        $curBiz = is_array($cmsSettings['BUSINESS'] ?? null) ? $cmsSettings['BUSINESS'] : [];
        $bizTextKeys = [
            'legal_name', 'street', 'postal_code', 'city', 'region', 'country',
            'phone', 'phone_display', 'email', 'hours', 'hours_display', 'padi_level', 'founded', 'price_range',
        ];
        foreach ($bizTextKeys as $bk) {
            if (isset($srcSettings['BUSINESS'][$bk]) && is_scalar($srcSettings['BUSINESS'][$bk]) && !is_bool($srcSettings['BUSINESS'][$bk])) {
                $bv = trim((string) $srcSettings['BUSINESS'][$bk]);
                if ($bv !== '') {
                    if ($bk === 'email' && !filter_var($bv, FILTER_VALIDATE_EMAIL)) {
                        sc_admin_error('Invalid BUSINESS email address.', 422);
                    }
                    $curBiz[$bk] = $bv;
                }
            }
        }
        foreach (['lat', 'lng'] as $coordKey) {
            if (isset($srcSettings['BUSINESS'][$coordKey]) && is_numeric($srcSettings['BUSINESS'][$coordKey]) && !is_bool($srcSettings['BUSINESS'][$coordKey]) && is_finite((float) $srcSettings['BUSINESS'][$coordKey])) {
                $curBiz[$coordKey] = round((float) $srcSettings['BUSINESS'][$coordKey], 7);
            }
        }
        if (isset($srcSettings['BUSINESS']['phone_alt']) && is_array($srcSettings['BUSINESS']['phone_alt'])) {
            $curBiz['phone_alt'] = sc_cms_str_list($srcSettings['BUSINESS']['phone_alt']);
        }
        $cmsSettings['BUSINESS'] = $curBiz;
        $settingsModified = true;
    }

    // Nested `SOCIAL` links
    if (isset($srcSettings['SOCIAL']) && is_array($srcSettings['SOCIAL'])) {
        $curSoc = is_array($cmsSettings['SOCIAL'] ?? null) ? $cmsSettings['SOCIAL'] : [];
        foreach (['youtube', 'instagram', 'facebook', 'tiktok', 'telegram', 'tripadvisor'] as $sk) {
            if (array_key_exists($sk, $srcSettings['SOCIAL']) && is_scalar($srcSettings['SOCIAL'][$sk]) && !is_bool($srcSettings['SOCIAL'][$sk])) {
                $curSoc[$sk] = trim((string) $srcSettings['SOCIAL'][$sk]);
            }
        }
        $cmsSettings['SOCIAL'] = $curSoc;
        $settingsModified = true;
    }

    // Nested `CURRENCY_RATES` (strictly lock EUR = 1.0 & accept only finite positive > 0 numbers!)
    if (isset($srcSettings['CURRENCY_RATES']) && is_array($srcSettings['CURRENCY_RATES'])) {
        $allowedCurrencies = ['EUR', 'USD', 'GBP', 'PLN', 'AED', 'SAR', 'CNY', 'EGP'];
        $curRates = is_array($cmsSettings['CURRENCY_RATES'] ?? null) ? $cmsSettings['CURRENCY_RATES'] : CURRENCY_RATES;
        foreach ($srcSettings['CURRENCY_RATES'] as $cc => $rv) {
            $code = strtoupper(trim((string) $cc));
            if ($code === 'EUR') {
                $curRates['EUR'] = 1.0;
                continue;
            }
            if (!in_array($code, $allowedCurrencies, true)) {
                continue;
            }
            if (!is_numeric($rv) || is_bool($rv) || !is_finite((float) $rv) || (float) $rv <= 0.0 || (float) $rv > 100000.0) {
                continue; // Reject/ignore non-positive or non-finite rate without corrupting valid currencies
            }
            $curRates[$code] = round((float) $rv, 4);
        }
        $curRates['EUR'] = 1.0;
        $cmsSettings['CURRENCY_RATES'] = $curRates;
        $settingsModified = true;
    }

    // Final strip-guard before persisting to `storage/cms/settings.json` & SQLite `cms_kv_store`
    $cmsSettings = sc_cms_strip_secret_keys($cmsSettings);

    if ($settingsModified) {
        if (!sc_cms_save('settings', $cmsSettings, 'Updated global settings, pixels & currency rates')) {
            sc_admin_error('Failed to save global settings.', 500);
        }
    } else {
        sc_cms_purge_cache();
    }

    sc_admin_json([
        'settings'        => sc_si_current_settings_snapshot(),
        'secrets_status'  => sc_si_masked_secrets_status(),
        'updated_secrets' => array_keys($secretUpdates),
    ]);
}

sc_admin_error("Unknown settings/inbox action '{$action}'.", 404);
