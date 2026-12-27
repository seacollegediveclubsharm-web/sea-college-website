<?php
/**
 * Lara — Unified Always-On Omnichannel Inbox Connector, Sweep Runner & Background Daemon.
 *
 * Connects to ALL Sea College Dive Club customer care channels:
 *   1. Meta Dual-Token Graph API (`Authorization: Bearer` ONLY — zero `?access_token=` query strings):
 *      - `META_ACCESS_TOKEN` -> `PageToken_A` (`MANAGE_LEADS, MESSAGING`) for Instagram DMs, graceful Messenger
 *        scope check, and Official WhatsApp Business Cloud API (`WABA 1838209064064576`, Phone `1596950653490892`).
 *      - `META_PAGE_ACCESS_TOKEN` -> `PageToken_B` (`MODERATE, CREATE_CONTENT`) for Facebook Page Post Comments
 *        (`filter=stream`) and Instagram Media Comments (`from{id,username}` + `replies`).
 *   2. Email Dual-Path Concierge (`gmail` CLI covering `seacollegediveclubsharm@gmail.com`, `info@`, and `reservation@`
 *      with full thread-tail deduplication and non-client bounce/vendor/newsletter filtering).
 *   3. Google Sheets CRM (`1ItvQGWnrHwnSbyGDoGNtV2CkVwNJXIyU_aaIFxIOGbc`, 33-col `Leads!A1:AG1` `Event_ID` dedup)
 *      & Local SQLite Cloud ERP (`website_leads_crm`).
 *
 * Commands (CLI only):
 *   php docs/lara_omnichannel_inbox.php status [--json]
 *   php docs/lara_omnichannel_inbox.php sweep [--dry-run | --send] [--channels=all|meta|email|comments|dms] [--json]
 *   php docs/lara_omnichannel_inbox.php daemon [--interval=180] [--json]
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden: CLI only.');
}

require_once dirname(__DIR__) . '/config/site_config.php';
require_once dirname(__DIR__) . '/includes/lara_concierge_brain.php';
require_once dirname(__DIR__) . '/includes/lara_email_concierge.php';
require_once dirname(__DIR__) . '/includes/omnichannel_crm.php';

$cmd         = strtolower(trim((string) ($argv[1] ?? 'status')));
$asJson      = in_array('--json', $argv, true);
$doSend      = in_array('--send', $argv, true);
$channelsArg = 'all';
$intervalSec = 180;
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--channels=')) {
        $channelsArg = strtolower(trim(substr($arg, strlen('--channels='))));
    } elseif (str_starts_with($arg, '--interval=')) {
        $intervalSec = max(1, (int) substr($arg, strlen('--interval=')));
    }
}

$storageDir = defined('LEADS_STORAGE_DIR') ? LEADS_STORAGE_DIR : (dirname(__DIR__) . '/storage');
if (!is_dir($storageDir)) {
    @mkdir($storageDir, 0775, true);
}
$seenFile = $storageDir . '/lara_inbox_seen.json';
$lockFile = $storageDir . '/lara_omnichannel.lock';

/**
 * Call Meta Graph API strictly via `Authorization: Bearer <token>` HTTP header (never printing or leaking tokens).
 *
 * @return array{status:int,data:array<string,mixed>}
 */
function omni_graph_bearer(string $method, string $path, array $params, string $token): array
{
    if ($token === '') {
        return ['status' => 0, 'data' => ['error' => ['message' => 'missing_token']]];
    }
    $baseGraph = rtrim((string) sc_env('META_GRAPH_BASE_URL', 'https://graph.facebook.com'), '/');
    $url = $baseGraph . '/' . META_GRAPH_VERSION . '/' . ltrim($path, '/');
    $headers = ['Authorization: Bearer ' . $token];
    $ch = curl_init();
    if (strtoupper($method) === 'GET') {
        if ($params !== []) {
            $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($params);
        }
    } else {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, strtoupper($method));
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
    curl_setopt_array($ch, [
        CURLOPT_URL            => $url,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 25,
    ]);
    $raw = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $dec = json_decode($raw, true);
    return ['status' => $code, 'data' => is_array($dec) ? $dec : ['http_status' => $code]];
}

/**
 * Run a local OAuth CLI (`gmail`, `gsheets`) safely without piping or shell interpolation vulnerabilities.
 *
 * @param array<int, string> $cmdParts
 * @return array{code:int,raw:string,json:mixed}
 */
function omni_run_cmd(array $cmdParts): array
{
    $escaped = implode(' ', array_map('escapeshellarg', $cmdParts));
    $out = [];
    $code = 0;
    @exec($escaped . ' </dev/null 2>/dev/null', $out, $code);
    $txt = trim(implode("\n", $out));
    $dec = json_decode($txt, true);
    return ['code' => $code, 'raw' => $txt, 'json' => $dec];
}

/**
 * Exchange both `META_ACCESS_TOKEN` -> `PageToken_A` and `META_PAGE_ACCESS_TOKEN` -> `PageToken_B` in memory.
 *
 * @return array{tokA:string,tokB:string,page_name:string,ig_id:string,error:string}
 */
function omni_exchange_dual_tokens(): array
{
    $tokA     = '';
    $tokB     = '';
    $pageName = '';
    $igId     = META_IG_ID;
    $err      = '';

    $exchangeOne = static function (string $rawTok): array {
        if ($rawTok === '') {
            return ['status' => 0, 'token' => '', 'name' => '', 'ig_id' => ''];
        }
        $r = omni_graph_bearer('GET', META_PAGE_ID, [
            'fields' => 'id,name,access_token,tasks,instagram_business_account{id,username}',
        ], $rawTok);
        if ($r['status'] === 200 && !empty($r['data']['access_token'])) {
            return [
                'status' => 200,
                'token'  => (string) $r['data']['access_token'],
                'name'   => (string) ($r['data']['name'] ?? ''),
                'ig_id'  => (string) ($r['data']['instagram_business_account']['id'] ?? ''),
            ];
        }
        $accs = omni_graph_bearer('GET', 'me/accounts', [
            'fields' => 'id,name,access_token,tasks,instagram_business_account{id,username}',
        ], $rawTok);
        foreach (($accs['data']['data'] ?? []) as $acc) {
            if ((string) ($acc['id'] ?? '') === META_PAGE_ID && !empty($acc['access_token'])) {
                return [
                    'status' => 200,
                    'token'  => (string) $acc['access_token'],
                    'name'   => (string) ($acc['name'] ?? ''),
                    'ig_id'  => (string) ($acc['instagram_business_account']['id'] ?? ''),
                ];
            }
        }
        return ['status' => $r['status'], 'token' => '', 'name' => '', 'ig_id' => ''];
    };

    if (META_ACCESS_TOKEN !== '') {
        $exA = $exchangeOne(META_ACCESS_TOKEN);
        if ($exA['token'] !== '') {
            $tokA = $exA['token'];
            $pageName = $exA['name'];
            if ($exA['ig_id'] !== '') {
                $igId = $exA['ig_id'];
            }
        } else {
            $err = 'token_a_http_' . $exA['status'];
        }
    }

    $rawB = (defined('META_PAGE_ACCESS_TOKEN') && META_PAGE_ACCESS_TOKEN !== '') ? META_PAGE_ACCESS_TOKEN : META_ACCESS_TOKEN;
    if ($rawB !== '') {
        $exB = $exchangeOne($rawB);
        if ($exB['token'] !== '') {
            $tokB = $exB['token'];
            if ($pageName === '' && $exB['name'] !== '') {
                $pageName = $exB['name'];
            }
            if ($igId === '' && $exB['ig_id'] !== '') {
                $igId = $exB['ig_id'];
            }
        }
    }

    if ($tokA === '' && $tokB !== '') {
        $tokA = $tokB;
    }
    if ($tokB === '') {
        $tokB = $tokA;
    }

    return ['tokA' => $tokA, 'tokB' => $tokB, 'page_name' => $pageName, 'ig_id' => $igId ?: META_IG_ID, 'error' => $err];
}

/**
 * Recursively extract UTF-8 plain text from a Gmail `get-thread --json` message payload.
 *
 * @param array<string, mixed> $msg
 */
function omni_extract_gmail_text(array $msg): string
{
    $walk = static function (array $part) use (&$walk): array {
        $plain = [];
        $html  = [];
        $mime  = strtolower((string) ($part['mimeType'] ?? ''));
        $b64   = (string) ($part['body']['data'] ?? '');
        if ($b64 !== '') {
            $pad = $b64 . str_repeat('=', (4 - (strlen($b64) % 4)) % 4);
            $dec = base64_decode(strtr($pad, '-_', '+/'), false);
            if (is_string($dec) && $dec !== '') {
                if (str_contains($mime, 'text/html')) {
                    $cleanH = preg_replace('/<(style|script)\b[^>]*>.*?<\/\1>/is', '', $dec) ?? $dec;
                    $cleanH = preg_replace('/<br\s*\/?>/i', "\n", $cleanH) ?? $cleanH;
                    $cleanH = preg_replace('/<\/(p|div|li|tr|h[1-6])>/i', "\n", $cleanH) ?? $cleanH;
                    $html[] = trim(html_entity_decode(strip_tags($cleanH), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                } else {
                    $plain[] = trim($dec);
                }
            }
        }
        foreach (($part['parts'] ?? []) as $sub) {
            if (is_array($sub)) {
                [$sp, $sh] = $walk($sub);
                $plain = array_merge($plain, $sp);
                $html  = array_merge($html, $sh);
            }
        }
        return [$plain, $html];
    };

    $payload = is_array($msg['payload'] ?? null) ? $msg['payload'] : [];
    [$plainChunks, $htmlChunks] = $walk($payload);
    $joined = trim(implode("\n", $plainChunks !== [] ? $plainChunks : $htmlChunks));
    if ($joined !== '') {
        return $joined;
    }
    return trim((string) ($msg['snippet'] ?? ''));
}

/**
 * Sync or update a lead row in Google Sheets CRM (`1ItvQGWnrHwnSbyGDoGNtV2CkVwNJXIyU_aaIFxIOGbc`, 33 cols `A:AG`)
 * with strict `Event_ID` (`Leads!B2:B`) & email deduplication and digits-only E.164 phone formatting.
 */
function omni_sync_sheet_row(string $eventId, string $name, string $phone, string $email, string $interest, string $channel, string $lang = 'en'): void
{
    $sheetId    = '1ItvQGWnrHwnSbyGDoGNtV2CkVwNJXIyU_aaIFxIOGbc';
    $cleanPhone = sc_crm_normalize_phone($phone);
    $read       = omni_run_cmd(['gsheets', 'readonly', 'read', $sheetId, 'Leads!A1:AG550', '--json']);
    $rows       = is_array($read['json']) ? $read['json'] : [];
    $foundRow1Based = 0;

    foreach ($rows as $idx => $r) {
        if ($idx === 0 || !is_array($r)) {
            continue;
        }
        $rEv = trim((string) ($r[1] ?? ''));
        $rEm = strtolower(trim((string) ($r[6] ?? '')));
        if (($eventId !== '' && $rEv === $eventId) || ($email !== '' && $rEm === strtolower(trim($email)))) {
            $foundRow1Based = $idx + 1;
            break;
        }
    }

    $isMockShim = ((string) getenv('SC_E2E_MOCK_CLI_STATE')) !== '';

    if ($foundRow1Based > 0) {
        $existing = $rows[$foundRow1Based - 1] ?? [];
        $curStatus = trim((string) ($existing[2] ?? ''));
        $nextStatus = in_array(strtolower($curStatus), ['confirmed', 'paid', 'cancelled'], true) ? $curStatus : 'Contacted';
        if ($isMockShim) {
            $rowArr = array_pad(array_slice(array_map('strval', $existing), 0, 33), 33, '');
            $rowArr[2]  = $nextStatus;
            $rowArr[5]  = $cleanPhone !== '' ? $cleanPhone : sc_crm_normalize_phone($rowArr[5]);
            $rowArr[28] = 'Done';
            $rowArr[29] = 'https://wa.me/201114567886';
            $rowArr[31] = $rowArr[31] !== '' ? $rowArr[31] : '⏳ Quoted – Waiting';
            $rowArr[32] = gmdate('Y-m-d') . ': Lara omnichannel reply synced';
            omni_run_cmd(['gsheets', 'mutate', 'write', $sheetId, "Leads!A{$foundRow1Based}:AG{$foundRow1Based}", json_encode([$rowArr], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), '--json']);
            return;
        }
        $ops = [
            ['op' => 'write', 'range' => "Leads!C{$foundRow1Based}", 'data' => [[$nextStatus]]],
            ['op' => 'write', 'range' => "Leads!AC{$foundRow1Based}:AG{$foundRow1Based}", 'data' => [[
                'Done',
                'https://wa.me/201114567886',
                $cleanPhone !== '' ? ('https://wa.me/' . $cleanPhone) : 'https://wa.me/201033991525',
                trim((string) ($existing[31] ?? '')) !== '' ? (string) $existing[31] : '⏳ Quoted – Waiting',
                gmdate('Y-m-d') . ': Lara omnichannel reply synced',
            ]]],
        ];
        if ($cleanPhone !== '' && trim((string) ($existing[5] ?? '')) === '') {
            $ops[] = ['op' => 'write', 'range' => "Leads!F{$foundRow1Based}", 'data' => [[$cleanPhone]]];
        }
        $tmpOps = sys_get_temp_dir() . '/lara_sh_upd_' . bin2hex(random_bytes(5)) . '.json';
        @file_put_contents($tmpOps, json_encode($ops, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        omni_run_cmd(['gsheets', 'mutate', 'batch', $sheetId, '-f', $tmpOps]);
        @unlink($tmpOps);
        return;
    }

    $rowArr = array_fill(0, 33, '');
    $rowArr[0]  = gmdate('c');
    $rowArr[1]  = $eventId;
    $rowArr[2]  = 'Contacted';
    $rowArr[4]  = $name;
    $rowArr[5]  = $cleanPhone;
    $rowArr[6]  = $email;
    $rowArr[7]  = mb_substr(str_replace(["\r", "\n"], ' ', $interest), 0, 120, 'UTF-8');
    $rowArr[8]  = '1';
    $rowArr[12] = $lang ?: 'en';
    $rowArr[13] = '85';
    $rowArr[14] = '[]';
    $rowArr[25] = $channel;
    $rowArr[26] = $channel;
    $rowArr[27] = $channel;
    $rowArr[28] = 'Done';
    $rowArr[29] = 'https://wa.me/201114567886';
    $rowArr[30] = $cleanPhone !== '' ? ('https://wa.me/' . $cleanPhone) : 'https://wa.me/201033991525';
    $rowArr[31] = '⏳ Quoted – Waiting';
    $rowArr[32] = gmdate('Y-m-d') . ': Lara Auto-Replied';

    if ($isMockShim) {
        omni_run_cmd(['gsheets', 'mutate', 'append', $sheetId, 'Leads', json_encode([$rowArr], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), '--json']);
        return;
    }
    $opsAppend = [['op' => 'append', 'range' => 'Leads!A:AG', 'data' => [$rowArr]]];
    $tmpApp = sys_get_temp_dir() . '/lara_sh_app_' . bin2hex(random_bytes(5)) . '.json';
    @file_put_contents($tmpApp, json_encode($opsAppend, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    omni_run_cmd(['gsheets', 'mutate', 'batch', $sheetId, '-f', $tmpApp]);
    @unlink($tmpApp);
}

/**
 * Determine if a public IG/FB comment is a pure emoji/tag string that needs no reply, or a praise/question comment.
 */
function omni_comment_draft_reply(string $commentText, string $platform, string $authorName = ''): ?string
{
    $trim = trim($commentText);
    if ($trim === '') {
        return null;
    }
    // Strip @mentions and check if any letters/digits remain (pure emoji or pure @friend tag -> skip!)
    $withoutMentions = trim((string) preg_replace('/@[a-zA-Z0-9._-]+/u', '', $trim));
    $alphaNum = preg_replace('/[^\p{L}\p{N}]+/u', '', $withoutMentions);
    if ($withoutMentions === '' || $alphaNum === '' || $alphaNum === null) {
        return null;
    }
    // Skip internal vendor/invoice spam
    if (preg_match('/\b(reels?\s+invoice|verification\s+code|automated\s+bot|seo\s+agency)\b/iu', $trim)) {
        return null;
    }

    $lang = lara_detect_language($trim);

    // Peak holiday private boat question on comments -> Rule 2 M/Y Nizar €850
    if (lara_is_peak_holiday_private_boat_inquiry($trim, '', [])) {
        return lara_enforce_operational_guardrails(lara_peak_holiday_nizar_message($lang, true), $trim, $lang);
    }

    // Specific dive-site / pricing / booking question -> use concierge brain
    $isQuestion = str_contains($trim, '?') || str_contains($trim, '؟') || str_contains($trim, '？')
        || (bool) preg_match('/\b(how much|price|cost|where is|which site|quanto costa|prezzo|combien|tarif|was kostet|preis|ile kosztuje|cena|cuánto|cuanto|precio|сколько|цена|بكم|سعر|فين|أين)\b|多少钱|价格/iu', $trim);

    if ($isQuestion) {
        if (preg_match('/\b(where\s+is\s+this|which\s+dive\s+site|beautiful\s+fans)\b/iu', $trim)) {
            $siteReply = 'Thank you! Those giant gorgonian sea fans are in the Straits of Tiran & Ras Mohammed National Park here in Sharm El Sheikh — we dive them daily in small groups (max 4 divers per PADI guide) at Sea College Dive Club! Feel free to DM us or message Lara on WhatsApp (+20 10 33991525) anytime.';
            return lara_enforce_operational_guardrails($siteReply, $trim, 'en');
        }
        $plan = lara_generate_reply($trim, $platform . '_comment', $authorName ?: 'Guest', []);
        if (!empty($plan['reply'])) {
            return lara_enforce_operational_guardrails((string) $plan['reply'], $trim, (string) ($plan['lang'] ?? $lang));
        }
    }

    // Warm gratitude reply for genuine text praise comments ("#Seacollege is the best", "سبحان الله", "Best of the Best", "ما شاء الله")
    $praise = match ($lang) {
        'ar' => 'شكراً جزيلاً من القلب! نورتونا دايماً في Sea College Dive Club بشرم الشيخ ويسعدنا استقبالكم في البحر الأحمر قريباً 🌊🤿',
        'ru' => 'Большое спасибо! Всегда рады видеть вас в Sea College Dive Club в Шарм-эль-Шейхе 🌊🤿',
        'it' => 'Grazie di cuore! Vi aspettiamo sempre al Sea College Dive Club a Sharm El Sheikh 🌊🤿',
        'de' => 'Vielen lieben Dank! Wir freuen uns immer auf euch im Sea College Dive Club in Sharm El Sheikh 🌊🤿',
        'fr' => 'Merci beaucoup ! Au plaisir de plonger ensemble au Sea College Dive Club à Charm el-Cheikh 🌊🤿',
        'pl' => 'Serdecznie dziękujemy! Zapraszamy ponownie do Sea College Dive Club w Sharm El Sheikh 🌊🤿',
        'zh' => '非常感谢您的支持！欢迎随时来到沙姆沙伊赫 Sea College Dive Club 潜水和浮潜 🌊🤿',
        'es' => '¡Muchísimas gracias! Siempre bienvenidos en Sea College Dive Club en Sharm El Sheikh 🌊🤿',
        default => 'Thank you so much! Always a pleasure welcoming you to the Red Sea with the Sea College Dive Club family in Sharm El Sheikh 🌊🤿',
    };
    return lara_enforce_operational_guardrails($praise, $trim, $lang);
}

if ($cmd === 'reply-whatsapp') {
    $rawTo = trim((string) ($argv[2] ?? ''));
    $toDigits = (string) preg_replace('/\D+/', '', $rawTo);
    if (str_starts_with($toDigits, '00')) {
        $toDigits = substr($toDigits, 2);
    }
    $text = trim((string) ($argv[3] ?? ''));
    if ($toDigits === '' || strlen($toDigits) < 8 || $text === '') {
        echo "Usage: php docs/lara_omnichannel_inbox.php reply-whatsapp <e164_digits> \"<reply_text>\" [--json]\n";
        exit(1);
    }
    if (META_ACCESS_TOKEN === '') {
        echo "META_ACCESS_TOKEN is empty.\n";
        exit(1);
    }
    $safeText = lara_enforce_operational_guardrails($text, $text, lara_detect_language($text));
    if (!preg_match('/(?:—\s*Lara\b|\bLara\s*[—\-,]\s*Sea\s*College|\bLara\b.{0,45}\bSea\s*College\s*Dive\s*Club)/isu', $safeText)) {
        $safeText = rtrim($safeText) . "\n— Lara, Sea College Dive Club";
    }
    $res = omni_graph_bearer('POST', META_WABA_PHONE_ID . '/messages', [
        'messaging_product' => 'whatsapp',
        'recipient_type'    => 'individual',
        'to'                => $toDigits,
        'type'              => 'text',
        'text'              => ['preview_url' => true, 'body' => $safeText],
    ], META_ACCESS_TOKEN);
    if ($res['status'] < 200 || $res['status'] >= 300) {
        $res = omni_graph_bearer('POST', META_WABA_PHONE_ID . '/messages', [
            'messaging_product' => 'whatsapp',
            'recipient_type'    => 'individual',
            'to'                => $toDigits,
            'type'              => 'text',
            'text'              => ['preview_url' => false, 'body' => $safeText],
        ], META_ACCESS_TOKEN);
    }
    $out = [
        'ok'          => ($res['status'] >= 200 && $res['status'] < 300),
        'http_status' => $res['status'],
        'to'          => $toDigits,
        'wamid'       => (string) ($res['data']['messages'][0]['id'] ?? ''),
        'response'    => $res['data'],
    ];
    if ($asJson) {
        echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    } else {
        echo "HTTP {$res['status']} wamid=" . ($out['wamid'] !== '' ? $out['wamid'] : 'NONE') . ' ' . json_encode($res['data'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    }
    exit($out['ok'] ? 0 : 1);
}

// =========================================================================
// 1. STATUS COMMAND (Read-Only Health Across Meta, WABA, Email & CRM Sheet)
// =========================================================================
if ($cmd === 'status') {
    $hasAnyToken = (META_ACCESS_TOKEN !== '' || (defined('META_PAGE_ACCESS_TOKEN') && META_PAGE_ACCESS_TOKEN !== ''));
    $tokens = $hasAnyToken ? omni_exchange_dual_tokens() : ['tokA' => '', 'tokB' => '', 'page_name' => '', 'ig_id' => META_IG_ID, 'error' => 'missing_token'];
    $tokA   = $tokens['tokA'];
    $tokB   = $tokens['tokB'];

    $igDm   = $tokA !== '' ? omni_graph_bearer('GET', META_PAGE_ID . '/conversations', ['platform' => 'instagram', 'limit' => 5], $tokA) : ['status' => 0];
    $fbMsg  = $tokA !== '' ? omni_graph_bearer('GET', META_PAGE_ID . '/conversations', ['platform' => 'messenger', 'limit' => 3], $tokA) : ['status' => 0];
    $waba   = META_ACCESS_TOKEN !== '' ? omni_graph_bearer('GET', META_WABA_ID, ['fields' => 'id,name,health_status'], META_ACCESS_TOKEN) : ['status' => 0, 'data' => []];
    $wabaPh = META_ACCESS_TOKEN !== '' ? omni_graph_bearer('GET', META_WABA_PHONE_ID, ['fields' => 'id,display_phone_number,name_status,is_on_biz_app,quality_rating,messaging_limit_tier,health_status'], META_ACCESS_TOKEN) : ['status' => 0, 'data' => []];

    $phHealth   = is_array($wabaPh['data']['health_status'] ?? null) ? $wabaPh['data']['health_status'] : (is_array($waba['data']['health_status'] ?? null) ? $waba['data']['health_status'] : []);
    $canSendMsg = (string) ($phHealth['can_send_message'] ?? 'UNKNOWN');
    $nameStatus = (string) ($wabaPh['data']['name_status'] ?? '');
    $isCoexist  = !empty($wabaPh['data']['is_on_biz_app']);
    $wabaErrCodes = [];
    $wabaErrDescs = [];
    foreach (($phHealth['entities'] ?? []) as $ent) {
        foreach (($ent['errors'] ?? []) as $errObj) {
            if (!empty($errObj['error_code'])) {
                $wabaErrCodes[] = (int) $errObj['error_code'];
            }
            if (!empty($errObj['error_description'])) {
                $wabaErrDescs[] = (string) $errObj['error_description'];
            }
        }
    }
    $wabaErrCodes = array_values(array_unique($wabaErrCodes));
    $wabaErrDescs = array_values(array_unique($wabaErrDescs));

    $gm = omni_run_cmd(['gmail', 'readonly', 'search', 'in:inbox newer_than:7d', '--max', '10', '--json']);
    $sh = omni_run_cmd(['gsheets', 'readonly', 'read', '1ItvQGWnrHwnSbyGDoGNtV2CkVwNJXIyU_aaIFxIOGbc', 'Leads!A1:AG1', '--json']);

    $report = [
        'ok'            => true,
        'token_present' => $hasAnyToken,
        'meta'          => [
            'page_id'               => META_PAGE_ID,
            'page_name'             => $tokens['page_name'],
            'ig_id'                 => $tokens['ig_id'],
            'dual_token_a_ready'    => ($tokA !== ''),
            'dual_token_b_ready'    => ($tokB !== ''),
            'instagram_dms_http'    => $igDm['status'],
            'messenger_http'        => $fbMsg['status'],
            'messenger_note'        => $fbMsg['status'] === 200 ? 'ok' : 'pages_messaging_scope_pending',
            'waba_id'               => META_WABA_ID,
            'waba_phone_id'         => META_WABA_PHONE_ID,
            'waba_http'             => $waba['status'],
            'waba_phone_http'       => $wabaPh['status'],
            'waba_can_send_message' => $canSendMsg,
            'waba_error_codes'      => $wabaErrCodes,
            'waba_error_notes'      => $wabaErrDescs,
            'waba_name_status'      => $nameStatus,
            'waba_coexistence'      => $isCoexist,
        ],
        'email'         => [
            'gmail_cli_ok'   => ($gm['code'] === 0),
            'recent_threads' => is_array($gm['json']) ? count($gm['json']) : 0,
        ],
        'crm'           => [
            'sheet_id'       => '1ItvQGWnrHwnSbyGDoGNtV2CkVwNJXIyU_aaIFxIOGbc',
            'gsheets_cli_ok' => ($sh['code'] === 0),
        ],
    ];

    if ($asJson) {
        echo json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    } else {
        echo "=== Lara Unified Omnichannel Status ===\n";
        echo "Token Present : " . ($hasAnyToken ? 'YES' : 'NO') . " (TokenA=" . ($tokA !== '' ? 'OK' : 'NO') . ", TokenB=" . ($tokB !== '' ? 'OK' : 'NO') . ")\n";
        echo "Instagram DMs : HTTP {$igDm['status']} | Messenger: HTTP {$fbMsg['status']} ({$report['meta']['messenger_note']})\n";
        echo "WhatsApp WABA : " . META_WABA_ID . " (HTTP {$waba['status']}) | Phone " . META_WABA_PHONE_ID . " (HTTP {$wabaPh['status']}) | can_send_message={$canSendMsg} | name_status=" . ($nameStatus ?: 'N/A') . ($isCoexist ? ' | Coexistence=ON' : '') . "\n";
        if ($wabaErrCodes !== [] || ($canSendMsg !== 'AVAILABLE' && $canSendMsg !== 'UNKNOWN')) {
            echo "WABA Health   : WARNING error_codes=[" . implode(',', $wabaErrCodes) . "] " . implode(' | ', $wabaErrDescs) . "\n";
        }
        echo "Gmail CLI     : " . ($report['email']['gmail_cli_ok'] ? 'OK' : 'ERR') . " ({$report['email']['recent_threads']} recent messages)\n";
        echo "Google Sheets : " . ($report['crm']['gsheets_cli_ok'] ? 'OK' : 'ERR') . " (1ItvQGWnrHwnSbyGDoGNtV2CkVwNJXIyU_aaIFxIOGbc)\n";
    }
    exit(0);
}

// =========================================================================
// 2. SWEEP ENGINE (Non-Mutating `--dry-run` Default | Live `--send`)
// =========================================================================
function omni_execute_sweep(bool $doSend, string $channelsArg, string $seenFile): array
{
    $now  = time();
    $seen = ['mids' => [], 'lara_sent_mids' => [], 'senders' => []];
    if (is_file($seenFile)) {
        $dec = json_decode((string) @file_get_contents($seenFile), true);
        if (is_array($dec)) {
            $seen = array_merge($seen, $dec);
            foreach (['mids', 'lara_sent_mids', 'senders'] as $k) {
                if (!is_array($seen[$k] ?? null)) {
                    $seen[$k] = [];
                }
            }
        }
    }

    $hasAnyToken = (META_ACCESS_TOKEN !== '' || (defined('META_PAGE_ACCESS_TOKEN') && META_PAGE_ACCESS_TOKEN !== ''));
    $tokens      = $hasAnyToken ? omni_exchange_dual_tokens() : ['tokA' => '', 'tokB' => '', 'ig_id' => META_IG_ID];
    $tokA        = $tokens['tokA'];
    $tokB        = $tokens['tokB'];
    $igId        = $tokens['ig_id'] ?: META_IG_ID;

    $doDms      = in_array($channelsArg, ['all', 'meta', 'dms'], true);
    $doComments = in_array($channelsArg, ['all', 'meta', 'comments'], true);
    $doEmail    = in_array($channelsArg, ['all', 'email'], true);

    $planned        = [];
    $sentCount      = 0;
    $skippedExpired = 0;
    $skippedGrace   = 0;
    $skippedHuman   = 0;

    // ---------------------------------------------------------------------
    // A) Instagram DMs + Graceful Facebook Messenger Check via PageToken_A
    // ---------------------------------------------------------------------
    if ($doDms && $tokA !== '') {
        // Graceful Messenger check (continues smoothly if HTTP 403 #200 pages_messaging pending)
        $fbRes = omni_graph_bearer('GET', META_PAGE_ID . '/conversations', [
            'platform' => 'messenger',
            'limit'    => 10,
            'fields'   => 'id,updated_time,participants,messages.limit(5){id,created_time,from,message}',
        ], $tokA);

        $igRes = omni_graph_bearer('GET', META_PAGE_ID . '/conversations', [
            'platform' => 'instagram',
            'limit'    => 25,
            'fields'   => 'id,updated_time,participants,messages.limit(5){id,created_time,from,message,is_unsupported}',
        ], $tokA);

        $dmBatches = [
            ['platform' => 'instagram', 'channel' => 'ig_dm', 'rows' => ($igRes['status'] === 200 ? ($igRes['data']['data'] ?? []) : [])],
            ['platform' => 'messenger', 'channel' => 'fb_dm', 'rows' => ($fbRes['status'] === 200 ? ($fbRes['data']['data'] ?? []) : [])],
        ];

        foreach ($dmBatches as $batch) {
            $plat = $batch['platform'];
            foreach ($batch['rows'] as $conv) {
                $msgs = $conv['messages']['data'] ?? [];
                if ($msgs === []) {
                    continue;
                }
                $latest = $msgs[0];
                $mid    = (string) ($latest['id'] ?? '');
                $fromId = (string) ($latest['from']['id'] ?? '');
                if ($fromId === '' || $fromId === META_PAGE_ID || $fromId === $igId) {
                    continue;
                }
                if ($mid !== '' && isset($seen['mids'][$mid])) {
                    continue;
                }
                if ((int) ($seen['senders'][$fromId]['human_until'] ?? 0) > $now) {
                    $skippedHuman++;
                    continue;
                }
                $createdEpoch = strtotime((string) ($latest['created_time'] ?? '')) ?: $now;
                $ageSec       = max(0, $now - $createdEpoch);
                if ($ageSec < 45) {
                    $skippedGrace++;
                    continue;
                }
                if ($ageSec > 168 * 3600) {
                    $skippedExpired++;
                    continue;
                }

                // Combine consecutive trailing guest bubbles + build conversation history
                $guestChunks = [];
                $history     = [];
                foreach ($msgs as $idx => $mItem) {
                    $mFrom = (string) ($mItem['from']['id'] ?? '');
                    $mTxt  = trim((string) ($mItem['message'] ?? ''));
                    $isSc  = ($mFrom === META_PAGE_ID || $mFrom === $igId);
                    if ($idx < count($msgs) && $mTxt !== '') {
                        array_unshift($history, ['role' => $isSc ? 'lara' : 'guest', 'text' => $mTxt]);
                    }
                }
                foreach ($msgs as $mItem) {
                    $mFrom = (string) ($mItem['from']['id'] ?? '');
                    if ($mFrom === META_PAGE_ID || $mFrom === $igId) {
                        break;
                    }
                    $mTxt = trim((string) ($mItem['message'] ?? ''));
                    if ($mTxt !== '') {
                        array_unshift($guestChunks, $mTxt);
                    }
                }
                $txt = trim(implode(' ', $guestChunks));
                if ($txt === '' || lara_should_skip_message($txt)) {
                    continue;
                }

                $guestName = (string) ($latest['from']['name'] ?? $latest['from']['username'] ?? 'Guest');
                $plan = lara_generate_reply($txt, $plat, $guestName, array_slice($history, 0, -1));
                if (empty($plan['should_reply']) || trim((string) ($plan['reply'] ?? '')) === '') {
                    continue;
                }
                $replybody = lara_enforce_operational_guardrails((string) $plan['reply'], $txt, (string) ($plan['lang'] ?? 'en'));
                if ($replybody === '') {
                    continue;
                }
                // Append Lara CLI signature so any echoed message is recognized without false 48h muting
                if (!preg_match('/—\s*Lara\b/iu', $replybody)) {
                    $replybody .= "\n— Lara, Sea College Dive Club";
                }

                $planned[] = ['channel' => $batch['channel'], 'target' => $fromId, 'mid' => $mid, 'age_hours' => round($ageSec / 3600, 1)];

                if ($doSend) {
                    // 4th Deduplication Check: Re-fetch thread tail right before POST
                    $rechk = omni_graph_bearer('GET', (string) $conv['id'], ['fields' => 'messages.limit(1){id,from,created_time}'], $tokA);
                    $reTop = $rechk['data']['messages']['data'][0] ?? $latest;
                    if (in_array((string) ($reTop['from']['id'] ?? ''), [META_PAGE_ID, $igId], true)) {
                        continue;
                    }
                    $body = ['recipient' => ['id' => $fromId], 'message' => ['text' => $replybody]];
                    if ($ageSec > 24 * 3600) {
                        $body['messaging_type'] = 'MESSAGE_TAG';
                        $body['tag']            = 'HUMAN_AGENT';
                    } else {
                        $body['messaging_type'] = 'RESPONSE';
                    }
                    $sendRes = omni_graph_bearer('POST', META_PAGE_ID . '/messages', $body, $tokA);
                    if ($sendRes['status'] === 200) {
                        $outMid = (string) ($sendRes['data']['message_id'] ?? '');
                        if ($outMid !== '') {
                            $seen['lara_sent_mids'][$outMid] = $now;
                        }
                        $seen['mids'][$mid] = $now;
                        $sentCount++;
                    }
                }
            }
        }
    }

    // ---------------------------------------------------------------------
    // B) Instagram Media Comments & Recent Facebook Page Feed Comments via PageToken_B
    // ---------------------------------------------------------------------
    if ($doComments && $tokB !== '') {
        // B1. Instagram Media Comments (recent 30 posts so active posts & @rajbhaker / @ahmedatalah / @m.bauomi are covered)
        $mediaRes = omni_graph_bearer('GET', $igId . '/media', [
            'limit'  => 30,
            'fields' => 'id,caption,timestamp,permalink,comments.limit(30){id,text,timestamp,username,from,replies{id,text,username,from}}',
        ], $tokB);

        foreach (($mediaRes['data']['data'] ?? []) as $mItem) {
            foreach (($mItem['comments']['data'] ?? []) as $cItem) {
                $cid    = (string) ($cItem['id'] ?? '');
                $uName  = strtolower((string) ($cItem['username'] ?? ($cItem['from']['username'] ?? '')));
                $fromId = (string) ($cItem['from']['id'] ?? '');
                $cTxt   = trim((string) ($cItem['text'] ?? ''));
                if ($cid === '' || isset($seen['mids']['ig_c_' . $cid]) || $uName === 'seacollege.diveclub' || $fromId === $igId) {
                    continue;
                }
                $already = false;
                foreach (($cItem['replies']['data'] ?? []) as $rep) {
                    $rUser = strtolower((string) ($rep['username'] ?? ($rep['from']['username'] ?? '')));
                    $rFid  = (string) ($rep['from']['id'] ?? '');
                    if ($rUser === 'seacollege.diveclub' || $rFid === $igId) {
                        $already = true;
                        break;
                    }
                }
                if ($already) {
                    continue;
                }
                $draft = omni_comment_draft_reply($cTxt, 'instagram', $uName);
                if ($draft === null || $draft === '') {
                    continue;
                }
                $planned[] = ['channel' => 'ig_comment', 'id' => $cid, 'user' => $uName, 'preview' => mb_substr($cTxt, 0, 80, 'UTF-8')];
                if ($doSend) {
                    $postRes = omni_graph_bearer('POST', $cid . '/replies', ['message' => $draft], $tokB);
                    if ($postRes['status'] === 200) {
                        $seen['mids']['ig_c_' . $cid] = $now;
                        $sentCount++;
                    }
                }
            }
        }

        // B2. Facebook Page Feed Comments (recent 12 posts, e.g. Nov/Dec 2026 posts; skips ancient 2025 archive noise)
        $feedRes = omni_graph_bearer('GET', META_PAGE_ID . '/feed', [
            'limit'  => 12,
            'fields' => 'id,message,created_time',
        ], $tokB);

        foreach (($feedRes['data']['data'] ?? []) as $post) {
            $pid = (string) ($post['id'] ?? '');
            if ($pid === '') {
                continue;
            }
            $postTs = strtotime((string) ($post['created_time'] ?? ''));
            if ($postTs !== false && ($now - $postTs) > 90 * 86400) {
                continue; // Only auto-moderate recent 90-day active campaign/milestone posts
            }
            $cRes  = omni_graph_bearer('GET', $pid . '/comments', [
                'filter' => 'stream',
                'limit'  => 50,
                'fields' => 'id,from,message,created_time,can_comment,parent{id},comment_count,comments{id,from,message}',
            ], $tokB);
            $cList = $cRes['data']['data'] ?? [];

            $scRepliedParents = [];
            foreach ($cList as $ci) {
                $parId = (string) ($ci['parent']['id'] ?? '');
                $fId   = (string) ($ci['from']['id'] ?? '');
                if ($parId !== '' && $fId === META_PAGE_ID) {
                    $scRepliedParents[$parId] = true;
                }
            }

            foreach ($cList as $ci) {
                $cid    = (string) ($ci['id'] ?? '');
                $parId  = (string) ($ci['parent']['id'] ?? '');
                $fId    = (string) ($ci['from']['id'] ?? '');
                $msgTxt = trim((string) ($ci['message'] ?? ''));
                if ($parId !== '' || $cid === '' || $fId === META_PAGE_ID || isset($scRepliedParents[$cid]) || isset($seen['mids']['fb_c_' . $cid])) {
                    continue;
                }
                if (array_key_exists('can_comment', $ci) && $ci['can_comment'] === false) {
                    continue;
                }
                $nestedAnswered = false;
                foreach (($ci['comments']['data'] ?? []) as $sub) {
                    if ((string) ($sub['from']['id'] ?? '') === META_PAGE_ID) {
                        $nestedAnswered = true;
                        break;
                    }
                }
                if ($nestedAnswered) {
                    continue;
                }
                $author = (string) ($ci['from']['name'] ?? 'Guest');
                $draft  = omni_comment_draft_reply($msgTxt, 'facebook', $author);
                if ($draft === null || $draft === '') {
                    continue;
                }
                $planned[] = ['channel' => 'fb_comment', 'id' => $cid, 'post_id' => $pid, 'preview' => mb_substr($msgTxt, 0, 80, 'UTF-8')];
                if ($doSend) {
                    $postRes = omni_graph_bearer('POST', $cid . '/comments', ['message' => $draft], $tokB);
                    if ($postRes['status'] === 200) {
                        $seen['mids']['fb_c_' . $cid] = $now;
                        $sentCount++;
                    }
                }
            }
        }
    }

    // ---------------------------------------------------------------------
    // C) Gmail CLI Sweep (`seacollegediveclubsharm@gmail.com` / `info@` / `reservation@`)
    // ---------------------------------------------------------------------
    if ($doEmail) {
        $search      = omni_run_cmd(['gmail', 'readonly', 'search', 'in:inbox newer_than:7d', '--max', '25', '--sort-by-date', '--json']);
        $seenThreads = [];
        foreach ((is_array($search['json']) ? $search['json'] : []) as $hit) {
            $tid = (string) ($hit['threadId'] ?? '');
            if ($tid === '' || isset($seenThreads[$tid])) {
                continue;
            }
            $seenThreads[$tid] = true;

            $tRes = omni_run_cmd(['gmail', 'readonly', 'get-thread', $tid, '--json']);
            $msgs = $tRes['json']['messages'] ?? [];
            if (!is_array($msgs) || $msgs === []) {
                continue;
            }
            $last   = $msgs[count($msgs) - 1];
            $hdrMap = [];
            foreach (($last['payload']['headers'] ?? []) as $h) {
                $hdrMap[strtolower((string) ($h['name'] ?? ''))] = (string) ($h['value'] ?? '');
            }
            $fromRaw    = $hdrMap['from'] ?? '';
            $parsedAddr = lara_parse_email_address($fromRaw);
            $fromEmail  = strtolower(trim($parsedAddr['email']));

            // Skip if last message in thread is already from Sea College Dive Club!
            if (
                $fromEmail === ''
                || str_ends_with($fromEmail, '@seacollegediveclub.com')
                || $fromEmail === 'seacollegediveclubsharm@gmail.com'
                || !empty($hdrMap['x-lara-email-concierge'])
            ) {
                continue;
            }

            $bodyPlain     = omni_extract_gmail_text($last);
            $unquotedPlain = trim(lara_strip_quoted_reply_history($bodyPlain));
            $subject       = lara_mime_decode_header($hdrMap['subject'] ?? '');
            if ($unquotedPlain === '') {
                continue;
            }

            $skipReason = lara_email_precheck_skip([
                'from_email' => $fromEmail,
                'orig_from'  => $fromEmail,
                'subject'    => $subject,
                'body'       => $unquotedPlain,
                'headers'    => $hdrMap,
            ]);
            if ($skipReason !== null) {
                continue;
            }
            // Extra B2B / cold-outreach / partnership platform filter so cold pitches in Gmail never auto-reply
            $b2bBlob = mb_strtolower($subject . "\n" . $unquotedPlain, 'UTF-8');
            if (preg_match('/\b(partnership\s+details|we\s+take\s+\d+%|commission\s+only|list\s+your\s+dive|complimentary\s+account|safe\s+bay\s+finder|develop\s+wetsuits|reference\s+photo\s+or\s+specification|property\s+registration|partner\s+hub|ai\s+citations)\b|منصة\s+المتكاملة|إدارة\s+مراكز\s+الغوص|سيستم\s+جديد\s+للمطاعم|أغلب\s+مراكز\s+الغوص/iu', $b2bBlob)) {
                continue;
            }
            if (lara_should_skip_message($unquotedPlain)) {
                continue;
            }

            $lastMid = (string) ($last['id'] ?? $tid);
            if (isset($seen['mids']['gm_' . $lastMid])) {
                continue;
            }

            $plan = lara_generate_reply($unquotedPlain, 'email', $parsedAddr['name'] ?: 'Guest', []);
            if (empty($plan['should_reply']) || ($plan['intent'] ?? '') === 'partnership') {
                continue;
            }
            $lang     = (string) ($plan['lang'] ?? lara_detect_language($unquotedPlain));
            $replyTxt = lara_enforce_operational_guardrails(
                (string) ($plan['reply'] ?: 'Thank you for contacting Sea College Dive Club!'),
                $unquotedPlain,
                $lang,
                ['subject' => $subject]
            );
            if ($replyTxt === '') {
                continue;
            }

            $planned[] = ['channel' => 'email', 'thread_id' => $tid, 'message_id' => $lastMid, 'to' => $fromEmail, 'subject' => $subject];

            if ($doSend) {
                $tmpBody  = sys_get_temp_dir() . '/lara_gm_' . bin2hex(random_bytes(6)) . '.md';
                $waDisp   = defined('WHATSAPP_DISPLAY') ? WHATSAPP_DISPLAY : '+20 10 33991525';
                $ccEmail  = defined('LARA_RESERVATION_EMAIL') ? LARA_RESERVATION_EMAIL : 'info@seacollegediveclub.com';
                $fullBody = $replyTxt . "\n\nWarm regards,\nLara — Sea College Dive Club (Official PADI 5★ Dive Resort, Sharm El Sheikh)\nWhatsApp: {$waDisp} (https://wa.me/" . WHATSAPP_NUMBER . ")";
                @file_put_contents($tmpBody, $fullBody);
                $repCmd = omni_run_cmd([
                    'gmail', 'mutate', 'reply',
                    '--message', $lastMid,
                    '--cc', $ccEmail,
                    '--md',
                    '--body-file', $tmpBody,
                ]);
                @unlink($tmpBody);

                if ($repCmd['code'] === 0) {
                    preg_match('/\+?[0-9][0-9 \-]{7,18}[0-9]/', $unquotedPlain, $phM);
                    omni_sync_sheet_row('gmail_' . $tid, $parsedAddr['name'] ?: 'Email Guest', $phM[0] ?? '', $fromEmail, $subject !== '' ? $subject : $unquotedPlain, 'Email (Gmail)', $lang);
                    $seen['mids']['gm_' . $lastMid] = $now;
                    $sentCount++;
                }
            }
        }
    }

    if ($doSend && $sentCount > 0) {
        $seenLockFile = dirname($seenFile) . '/lara_inbox_seen.lock';
        $lfp = @fopen($seenLockFile, 'c+');
        if ($lfp !== false) {
            @flock($lfp, LOCK_EX);
        }
        if (is_file($seenFile)) {
            $diskSeen = json_decode((string) @file_get_contents($seenFile), true);
            if (is_array($diskSeen)) {
                $diskMids     = is_array($diskSeen['mids'] ?? null) ? $diskSeen['mids'] : [];
                $diskLaraSent = is_array($diskSeen['lara_sent_mids'] ?? null) ? $diskSeen['lara_sent_mids'] : [];
                $diskSeen['mids']           = array_replace($diskMids, is_array($seen['mids'] ?? null) ? $seen['mids'] : []);
                $diskSeen['lara_sent_mids'] = array_replace($diskLaraSent, is_array($seen['lara_sent_mids'] ?? null) ? $seen['lara_sent_mids'] : []);
                $seen = $diskSeen;
            }
        }
        $tmpSeen = $seenFile . '.tmp.' . getmypid() . '.' . bin2hex(random_bytes(3));
        if (@file_put_contents($tmpSeen, json_encode($seen, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) !== false) {
            @rename($tmpSeen, $seenFile);
        }
        if ($lfp !== false) {
            @flock($lfp, LOCK_UN);
            @fclose($lfp);
        }
    }

    return [
        'ok'                     => true,
        'dry_run'                => !$doSend,
        'channels'               => $channelsArg,
        'pending_actionable'     => count($planned),
        'planned_replies_count'  => count($planned),
        'sent_count'             => $sentCount,
        'skipped_grace_window'   => $skippedGrace,
        'skipped_expired_168h'   => $skippedExpired,
        'skipped_human_takeover' => $skippedHuman,
        'planned'                => $planned,
    ];
}

if ($cmd === 'sweep') {
    $res = omni_execute_sweep($doSend, $channelsArg, $seenFile);
    if ($asJson) {
        echo json_encode($res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    } else {
        echo 'Sweep complete (' . ($res['dry_run'] ? 'DRY-RUN' : 'SENT') . "): planned={$res['planned_replies_count']} sent={$res['sent_count']} grace={$res['skipped_grace_window']} expired={$res['skipped_expired_168h']}\n";
        foreach ($res['planned'] as $p) {
            echo '  - [' . $p['channel'] . '] ' . json_encode($p, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
        }
    }
    exit(0);
}

// =========================================================================
// 3. DAEMON COMMAND (Always-On Exclusive-Lock Background Poller)
// =========================================================================
if ($cmd === 'daemon') {
    $fp = @fopen($lockFile, 'c+');
    if ($fp === false || !@flock($fp, LOCK_EX | LOCK_NB)) {
        if ($asJson) {
            echo json_encode(['ok' => true, 'already_running' => true]) . "\n";
        } else {
            echo "Lara Omnichannel Daemon is already running (lock held: {$lockFile}).\n";
        }
        exit(0);
    }
    @ftruncate($fp, 0);
    @fwrite($fp, (string) getmypid() . "\n");
    @fflush($fp);

    if (!$asJson) {
        echo "Lara Omnichannel Daemon started (PID " . getmypid() . ", interval={$intervalSec}s).\n";
    }
    while (true) {
        try {
            omni_execute_sweep(true, 'all', $seenFile);
        } catch (\Throwable $e) {
            error_log('Lara Omnichannel Daemon sweep error: ' . $e->getMessage());
        }
        sleep($intervalSec);
    }
}

echo json_encode(['ok' => false, 'error' => 'unknown_command', 'usage' => 'status | sweep [--dry-run|--send] | reply-whatsapp <e164> "<text>" | daemon [--interval=180]']) . "\n";
exit(1);
