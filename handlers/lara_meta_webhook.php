<?php
/**
 * Lara — Real-Time 24/7 Meta Inbox Auto-Responder Webhook v3 (`https://seacollegediveclub.com/webhooks/meta-inbox`).
 *
 * Capabilities & Anti-Robot / Anti-Duplicate Protections:
 *   1. Strict `Authorization: Bearer <token>` HTTP Headers Only (zero `?access_token=` query parameters).
 *   2. Dual-Token In-Memory Page Token Exchange:
 *      - `META_ACCESS_TOKEN` -> `PageToken_A` (`MANAGE_LEADS, MESSAGING`) for IG/FB DMs & Official WABA Cloud API (`1838209064064576` / `1596950653490892`).
 *      - `META_PAGE_ACCESS_TOKEN` -> `PageToken_B` (`MODERATE, CREATE_CONTENT`) for FB Page Post Comments & IG Media Comment replies.
 *   3. WhatsApp Coexistence Protection: `LARA_WHATSAPP_AUTOREPLY` is OFF by default so live human WhatsApp
 *      chats with captains/partners/guests are untouched, while `LARA_WHATSAPP_AD_AUTOREPLY` (`true` by default)
 *      replies instantly to Click-to-WhatsApp Ad leads (`referral.source_type === 'ad'` / `ctwa_clid`).
 *   4. Smart `is_echo` Handling: Recognizes both `lara_sent_mids[$mid]` AND Lara's CLI signature (`— Lara` / `Lara — Sea College`)
 *      without triggering a false human takeover mute, while muting Lara when a human staff member replies manually.
 *   5. Real-Time CRM Sync: Pushes comment, DM, and CTWA Ad leads to `CRM_WEBHOOK_URL` and local SQLite `website_leads_crm`.
 */
declare(strict_types=1);

define('SC_NO_SESSION', true);
require_once dirname(__DIR__) . '/config/site_config.php';
require_once dirname(__DIR__) . '/includes/lara_concierge_brain.php';
require_once dirname(__DIR__) . '/includes/lead_lib.php';

@header_remove('X-Powered-By');
header('Cache-Control: no-store, no-cache, must-revalidate');

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$storageDir = defined('LEADS_STORAGE_DIR') ? LEADS_STORAGE_DIR : (dirname(__DIR__) . '/storage');
if (!is_dir($storageDir)) {
    @mkdir($storageDir, 0775, true);
}
$logFile           = $storageDir . '/lara_inbox_log.jsonl';
$seenFile          = $storageDir . '/lara_inbox_seen.json';
$lockFile          = $storageDir . '/lara_inbox_seen.lock';
$lastWaDebugFile   = $storageDir . '/lara_wa_last_debug.json';
$lastWaSendErrFile = $storageDir . '/lara_wa_last_send_error.json';
$inboxErrorsFile   = $storageDir . '/lara_inbox_errors.jsonl';
$tokenCacheFile    = $storageDir . '/.lara_page_tokens_cache.json';

// 1) Meta Webhook Verification Challenge & Health Endpoint
if ($method === 'GET') {
    $hubMode      = (string) ($_GET['hub_mode'] ?? $_GET['hub.mode'] ?? '');
    $hubToken     = (string) ($_GET['hub_verify_token'] ?? $_GET['hub.verify_token'] ?? '');
    $hubChallenge = (string) ($_GET['hub_challenge'] ?? $_GET['hub.challenge'] ?? '');

    if ($hubMode === 'subscribe') {
        if ($hubToken !== '' && hash_equals(META_WEBHOOK_VERIFY_TOKEN, $hubToken)) {
            header('Content-Type: text/plain; charset=utf-8');
            http_response_code(200);
            echo $hubChallenge;
            exit;
        }
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Invalid verify token']);
        exit;
    }

    // Read-only health status check (zero secrets exposed)
    header('Content-Type: application/json; charset=utf-8');
    $logCount      = is_file($logFile) ? count((array) @file($logFile, FILE_SKIP_EMPTY_LINES)) : 0;
    $lastWaDebug   = is_file($lastWaDebugFile) ? json_decode((string) @file_get_contents($lastWaDebugFile), true) : null;
    $rawWaSendErr  = is_file($lastWaSendErrFile) ? json_decode((string) @file_get_contents($lastWaSendErrFile), true) : null;
    $lastWaSendErr = is_array($rawWaSendErr) ? [
        'ts'          => $rawWaSendErr['ts'] ?? null,
        'http_status' => isset($rawWaSendErr['http_status']) ? (int) $rawWaSendErr['http_status'] : null,
        'api_code'    => $rawWaSendErr['api_code'] ?? null,
        'api_subcode' => $rawWaSendErr['api_subcode'] ?? null,
        'api_type'    => $rawWaSendErr['api_type'] ?? null,
        'api_error'   => isset($rawWaSendErr['api_error']) ? mb_substr((string) $rawWaSendErr['api_error'], 0, 200, 'UTF-8') : null,
    ] : null;
    $waAdOn      = defined('LARA_WHATSAPP_AD_AUTOREPLY') ? LARA_WHATSAPP_AD_AUTOREPLY : true;
    $commOn      = defined('LARA_COMMENTS_AUTOREPLY') ? LARA_COMMENTS_AUTOREPLY : true;
    $channels    = ['messenger', 'instagram'];
    if ($commOn) {
        $channels[] = 'facebook_comments';
        $channels[] = 'instagram_comments';
    }
    if (LARA_WHATSAPP_AUTOREPLY) {
        $channels[] = 'whatsapp_cloud';
    } elseif ($waAdOn) {
        $channels[] = 'whatsapp_cloud_ads';
    }

    echo json_encode([
        'ok'                    => true,
        'version'               => 'v3-ads-ready',
        'agent'                 => 'Lara — Head of Customer Care & Meta Inbox Concierge',
        'webhook_url'           => SITE_URL . '/webhooks/meta-inbox',
        'whatsapp_autoreply'    => LARA_WHATSAPP_AUTOREPLY,
        'whatsapp_ad_autoreply' => $waAdOn,
        'comments_autoreply'    => $commOn,
        'crm_auto_sync'         => true,
        'ai_mode'               => (defined('GEMINI_API_KEY') && GEMINI_API_KEY !== '') ? 'gemini-2.5-flash-lite' : 'concise-single-greeting',
        'channels'              => $channels,
        'page_id'               => META_PAGE_ID,
        'ig_id'                 => META_IG_ID,
        'waba_id'               => META_WABA_ID,
        'waba_phone_id'         => META_WABA_PHONE_ID,
        'token_present'         => (META_ACCESS_TOKEN !== '' || (defined('META_PAGE_ACCESS_TOKEN') && META_PAGE_ACCESS_TOKEN !== '')),
        'handled_events'        => $logCount,
        'last_wa_debug'         => $lastWaDebug,
        'last_wa_send_error'    => $lastWaSendErr,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

if ($method !== 'POST') {
    http_response_code(405);
    exit;
}

$rawBody = (string) file_get_contents('php://input');

if (META_APP_SECRET !== '') {
    $sigHeader = (string) ($_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '');
    $expected  = 'sha256=' . hash_hmac('sha256', $rawBody, META_APP_SECRET);
    if ($sigHeader === '' || !hash_equals($expected, $sigHeader)) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Invalid signature']);
        exit;
    }
}

$payload = json_decode($rawBody, true);
if (!is_array($payload) || empty($payload['object'])) {
    http_response_code(200);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => true, 'ignored' => true]);
    exit;
}

$object          = strtolower((string) $payload['object']);
$waAdEnabled     = defined('LARA_WHATSAPP_AD_AUTOREPLY') ? LARA_WHATSAPP_AD_AUTOREPLY : true;
$commentsEnabled = defined('LARA_COMMENTS_AUTOREPLY') ? LARA_COMMENTS_AUTOREPLY : true;

if ($object === 'whatsapp_business_account') {
    $hasWaMsgOrEcho = false;
    $hasWaEcho      = false;
    $hasWaAdRef     = false;
    foreach (($payload['entry'] ?? []) as $wEntry) {
        foreach (($wEntry['changes'] ?? []) as $wChg) {
            $wField = (string) ($wChg['field'] ?? '');
            $wVal   = is_array($wChg['value'] ?? null) ? $wChg['value'] : [];
            if ($wField === 'smb_message_echoes' || !empty($wVal['message_echoes'])) {
                $hasWaMsgOrEcho = true;
                $hasWaEcho      = true;
            }
            if (!empty($wVal['messages']) && is_array($wVal['messages'])) {
                $hasWaMsgOrEcho = true;
                foreach ($wVal['messages'] as $wMsg) {
                    if (!empty($wMsg['referral']) && is_array($wMsg['referral'])
                        && (strtolower((string) ($wMsg['referral']['source_type'] ?? '')) === 'ad' || !empty($wMsg['referral']['ctwa_clid']))) {
                        $hasWaAdRef = true;
                    }
                }
            }
        }
    }
    // Fast-exit delivery/read status notifications without locking or overwriting debug state
    if (!$hasWaMsgOrEcho && !empty($payload['entry'])) {
        $hasStatusesOnly = false;
        foreach (($payload['entry'] ?? []) as $wEntry) {
            foreach (($wEntry['changes'] ?? []) as $wChg) {
                if (!empty($wChg['value']['statuses'])) {
                    $hasStatusesOnly = true;
                }
            }
        }
        if ($hasStatusesOnly) {
            header('Content-Type: application/json; charset=utf-8');
            http_response_code(200);
            echo json_encode(['ok' => true, 'statuses_only' => true]);
            exit;
        }
    }
    // Preserve F12-T3-07 contract when general WA autoreply is OFF, while allowing CTWA Ad referrals & human echoes when $waAdEnabled is true
    if (!LARA_WHATSAPP_AUTOREPLY && !($waAdEnabled && ($hasWaAdRef || $hasWaEcho))) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(200);
        echo json_encode(['ok' => true, 'whatsapp_autoreply' => false]);
        exit;
    }
}

// Sub-100ms Fast-ACK on production LiteSpeed / PHP-FPM (kept synchronous on `php -S` cli-server for hermetic E2E F12-T3-07)
@ignore_user_abort(true);
@set_time_limit(60);
$flushedEarly = false;
if (PHP_SAPI !== 'cli-server' && (function_exists('litespeed_finish_request') || function_exists('fastcgi_finish_request'))) {
    http_response_code(200);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(['ok' => true, 'queued' => true]);
    if (function_exists('litespeed_finish_request')) {
        @litespeed_finish_request();
    } elseif (function_exists('fastcgi_finish_request')) {
        @fastcgi_finish_request();
    }
    $flushedEarly = true;
}

/**
 * Call Meta Graph API strictly via `Authorization: Bearer <token>` HTTP header.
 *
 * @return array{status:int,data:array<string,mixed>}
 */
function lara_wh_graph(string $httpMethod, string $path, array $params, string $token, bool $jsonBody = true, int $timeoutSec = 10): array
{
    if ($token === '') {
        return ['status' => 0, 'data' => []];
    }
    $baseGraph = rtrim((string) sc_env('META_GRAPH_BASE_URL', 'https://graph.facebook.com'), '/');
    $url = $baseGraph . '/' . META_GRAPH_VERSION . '/' . ltrim($path, '/');
    $headers = ['Authorization: Bearer ' . $token];
    $ch = curl_init();
    if (strtoupper($httpMethod) === 'GET') {
        if ($params !== []) {
            $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($params);
        }
    } elseif ($jsonBody) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, strtoupper($httpMethod));
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    } else {
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, strtoupper($httpMethod));
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
    }
    curl_setopt_array($ch, [
        CURLOPT_URL            => $url,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT        => $timeoutSec,
    ]);
    $raw = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $dec = json_decode($raw, true);
    return ['status' => $code, 'data' => is_array($dec) ? $dec : ['http_status' => $code]];
}

// Disk-cached derived Page tokens (`0600` via umask(0077), flock-merged, TTL 1800s, keyed by sha256(rawToken|META_PAGE_ID))
$exchangePageToken = static function (string $rawTok) use ($tokenCacheFile): string {
    if ($rawTok === '') {
        return '';
    }
    $cacheKey = hash('sha256', $rawTok . '|' . META_PAGE_ID);
    $nowTs = time();
    if (is_file($tokenCacheFile)) {
        $rfp = @fopen($tokenCacheFile, 'r');
        if ($rfp !== false) {
            @flock($rfp, LOCK_SH);
            $rawCache = (string) stream_get_contents($rfp);
            @flock($rfp, LOCK_UN);
            @fclose($rfp);
            $decCache = json_decode($rawCache, true);
            if (is_array($decCache)) {
                $entry = $decCache[$cacheKey] ?? null;
                if (is_array($entry) && !empty($entry['token']) && ($nowTs - (int) ($entry['ts'] ?? 0)) < 1800) {
                    return (string) $entry['token'];
                }
            }
        }
    }
    $derived = '';
    // Query /me/accounts first (System User & User tokens omit access_token on direct GET /{PAGE_ID})
    $accs = lara_wh_graph('GET', 'me/accounts', ['fields' => 'id,name,access_token'], $rawTok, true, 6);
    foreach (($accs['data']['data'] ?? []) as $acc) {
        if ((string) ($acc['id'] ?? '') === META_PAGE_ID && !empty($acc['access_token'])) {
            $derived = (string) $acc['access_token'];
            break;
        }
    }
    if ($derived === '') {
        $pg = lara_wh_graph('GET', META_PAGE_ID, ['fields' => 'id,name,access_token'], $rawTok, true, 6);
        if ($pg['status'] === 200 && !empty($pg['data']['access_token'])) {
            $derived = (string) $pg['data']['access_token'];
        }
    }
    if ($derived !== '') {
        $oldUmask = umask(0077);
        $tfp = @fopen($tokenCacheFile, 'c+');
        if ($tfp !== false) {
            @chmod($tokenCacheFile, 0600);
            if (@flock($tfp, LOCK_EX)) {
                rewind($tfp);
                $curJson = (string) stream_get_contents($tfp);
                $diskMap = json_decode($curJson, true);
                if (!is_array($diskMap)) {
                    $diskMap = [];
                }
                foreach ($diskMap as $k => $v) {
                    if (!is_array($v) || ($nowTs - (int) ($v['ts'] ?? 0)) >= 1800) {
                        unset($diskMap[$k]);
                    }
                }
                $diskMap[$cacheKey] = ['token' => $derived, 'ts' => $nowTs];
                ftruncate($tfp, 0);
                rewind($tfp);
                fwrite($tfp, (string) json_encode($diskMap, JSON_UNESCAPED_SLASHES));
                fflush($tfp);
                @flock($tfp, LOCK_UN);
            }
            @fclose($tfp);
        }
        umask($oldUmask);
        return $derived;
    }
    return $rawTok;
};

$pageTokenACache = null;
$pageTokenBCache = null;
$getPageTokenA = static function () use (&$pageTokenACache, $exchangePageToken): string {
    if ($pageTokenACache === null) {
        $pageTokenACache = $exchangePageToken(META_ACCESS_TOKEN);
    }
    return $pageTokenACache;
};
$getPageTokenB = static function () use (&$pageTokenBCache, $exchangePageToken, $getPageTokenA): string {
    if ($pageTokenBCache === null) {
        $rawB = (defined('META_PAGE_ACCESS_TOKEN') && META_PAGE_ACCESS_TOKEN !== '') ? META_PAGE_ACCESS_TOKEN : META_ACCESS_TOKEN;
        $pageTokenBCache = $rawB !== '' ? $exchangePageToken($rawB) : $getPageTokenA();
        if ($pageTokenBCache === '') {
            $pageTokenBCache = $getPageTokenA();
        }
    }
    return $pageTokenBCache;
};

/**
 * Execute a short (<2ms) atomic read-modify-write transaction on `$seenFile` under `LOCK_EX`
 * so locks are NEVER held across Gemini, Google Sheets, or Meta Graph HTTP calls.
 */
$withSeenLock = static function (callable $mutator) use ($lockFile, $seenFile) {
    $lfp = @fopen($lockFile, 'c+');
    if ($lfp !== false) {
        @flock($lfp, LOCK_EX);
    }
    $nowTs = time();
    $state = ['mids' => [], 'lara_sent_mids' => [], 'inflight_mids' => [], 'senders' => []];
    if (is_file($seenFile)) {
        $decSeen = json_decode((string) @file_get_contents($seenFile), true);
        if (is_array($decSeen)) {
            $state = array_merge($state, $decSeen);
            $state['mids']           = is_array($decSeen['mids'] ?? null) ? $decSeen['mids'] : [];
            $state['lara_sent_mids'] = is_array($decSeen['lara_sent_mids'] ?? null) ? $decSeen['lara_sent_mids'] : [];
            $state['inflight_mids']  = is_array($decSeen['inflight_mids'] ?? null) ? $decSeen['inflight_mids'] : [];
            $state['senders']        = is_array($decSeen['senders'] ?? null) ? $decSeen['senders'] : [];
        }
    }
    foreach ($state['mids'] as $k => $ts) {
        if (($nowTs - (int) $ts) > 172800) {
            unset($state['mids'][$k]);
        }
    }
    foreach ($state['lara_sent_mids'] as $k => $ts) {
        if (($nowTs - (int) $ts) > 172800) {
            unset($state['lara_sent_mids'][$k]);
        }
    }
    foreach ($state['inflight_mids'] as $k => $ts) {
        if (($nowTs - (int) $ts) > 90) {
            unset($state['inflight_mids'][$k]);
        }
    }
    foreach ($state['senders'] as $sId => $info) {
        if (($nowTs - (int) ($info['window_start'] ?? 0)) > 86400 && ($nowTs > (int) ($info['human_until'] ?? 0))) {
            unset($state['senders'][$sId]);
        }
    }
    $dirty = false;
    $result = $mutator($state, $nowTs, $dirty);
    if ($dirty) {
        $tmpSeen = $seenFile . '.tmp.' . getmypid() . '.' . bin2hex(random_bytes(3));
        if (@file_put_contents($tmpSeen, json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) !== false) {
            @rename($tmpSeen, $seenFile);
        }
    }
    if ($lfp !== false) {
        @flock($lfp, LOCK_UN);
        @fclose($lfp);
    }
    return $result;
};

$now              = time();
$maxRepliesPer24h = 10;
$replied          = 0;
$crmDmQueue       = [];

$matchesLaraSignatureText = static function (string $echoText): bool {
    return (bool) preg_match('/(?:—\s*Lara\b|\bLara\s*[—\-,]\s*Sea\s*College|\bLara\b.{0,45}\bSea\s*College\s*Dive\s*Club)/isu', $echoText);
};
$ensureLaraSignature = static function (string $replyBody) use ($matchesLaraSignatureText): string {
    if ($replyBody === '' || $matchesLaraSignatureText($replyBody)) {
        return $replyBody;
    }
    return rtrim($replyBody) . "\n— Lara, Sea College Dive Club";
};

foreach (($payload['entry'] ?? []) as $entry) {
    // A) Facebook Messenger & Instagram Direct Messages
    if (in_array($object, ['page', 'instagram'], true) && !empty($entry['messaging']) && is_array($entry['messaging'])) {
        foreach ($entry['messaging'] as $ev) {
            if (isset($ev['delivery']) || isset($ev['read']) || isset($ev['reaction'])) {
                continue;
            }
            $mid = (string) ($ev['message']['mid'] ?? '');

            // Human admin echo detection (48h mute on manual human staff replies; non-muting on Lara's own or CLI replies)
            if (!empty($ev['message']['is_echo'])) {
                $recId    = (string) ($ev['recipient']['id'] ?? '');
                $sndId    = (string) ($ev['sender']['id'] ?? '');
                $peerId   = ($recId !== '' && $recId !== META_PAGE_ID && $recId !== META_IG_ID) ? $recId : $sndId;
                $echoText = trim((string) ($ev['message']['text'] ?? ''));
                $humanEchoEv = $withSeenLock(static function (array &$state, int $nowTs, bool &$dirty) use ($mid, $peerId, $echoText, $object, $matchesLaraSignatureText): ?array {
                    if ($mid !== '') {
                        $state['mids'][$mid] = $nowTs;
                        $dirty = true;
                    }
                    $isLara = ($mid !== '' && isset($state['lara_sent_mids'][$mid])) || $matchesLaraSignatureText($echoText);
                    if ($peerId !== '' && !$isLara) {
                        $cur = $state['senders'][$peerId] ?? ['window_start' => $nowTs, 'count' => 0, 'last_ts' => 0, 'history' => []];
                        $cur['human_until'] = $nowTs + 172800; // 48h human takeover mute on IG/Messenger DMs
                        $state['senders'][$peerId] = $cur;
                        $dirty = true;
                        return [
                            'kind'               => 'human_echo',
                            'channel'            => $object === 'instagram' ? 'instagram_dm' : 'facebook_messenger',
                            'external_sender_id' => $peerId,
                            'mid'                => $mid,
                            'text'               => $echoText,
                            'human_until'        => $nowTs + 172800,
                            'ts'                 => gmdate('c'),
                        ];
                    }
                    return null;
                });
                if (is_array($humanEchoEv)) {
                    $crmDmQueue[] = $humanEchoEv;
                }
                continue;
            }

            $senderId = (string) ($ev['sender']['id'] ?? '');
            if ($senderId === '' || $senderId === META_PAGE_ID || $senderId === META_IG_ID) {
                continue;
            }
            $text = trim((string) ($ev['message']['text'] ?? ($ev['postback']['title'] ?? '')));
            if ($text === '') {
                if ($mid !== '') {
                    $withSeenLock(static function (array &$state, int $nowTs, bool &$dirty) use ($mid): void {
                        $state['mids'][$mid] = $nowTs;
                        $dirty = true;
                    });
                }
                continue;
            }

            $skipMsg = lara_should_skip_message($text);

            // Step 1 (<2ms under lock): check dedup / claim inflight / read sender state, then release lock immediately
            $claim = $withSeenLock(static function (array &$state, int $nowTs, bool &$dirty) use ($mid, $senderId, $skipMsg, $maxRepliesPer24h): array {
                if ($mid !== '' && (isset($state['mids'][$mid]) || isset($state['inflight_mids'][$mid]))) {
                    return ['action' => 'already_seen'];
                }
                if ($skipMsg) {
                    if ($mid !== '') {
                        $state['mids'][$mid] = $nowTs;
                        $dirty = true;
                    }
                    return ['action' => 'skipped_message'];
                }
                $sInfo = $state['senders'][$senderId] ?? ['window_start' => $nowTs, 'count' => 0, 'last_ts' => 0, 'last_hash' => '', 'human_until' => 0, 'history' => []];
                if ($nowTs < (int) ($sInfo['human_until'] ?? 0) || (int) $sInfo['count'] >= $maxRepliesPer24h) {
                    if ($mid !== '') {
                        $state['mids'][$mid] = $nowTs;
                        $dirty = true;
                    }
                    return ['action' => 'muted_or_limited'];
                }
                if ($mid !== '') {
                    $state['inflight_mids'][$mid] = $nowTs;
                    $dirty = true;
                }
                return ['action' => 'proceed', 'sInfo' => $sInfo];
            });

            if ($claim['action'] === 'already_seen') {
                continue;
            }
            $dmQueueIdx = null;
            if (!$skipMsg) {
                $crmDmQueue[] = [
                    'kind'               => 'inbound',
                    'channel'            => $object === 'instagram' ? 'instagram_dm' : 'facebook_messenger',
                    'external_sender_id' => $senderId,
                    'mid'                => $mid,
                    'text'               => $text,
                    'ts'                 => gmdate('c'),
                ];
                $dmQueueIdx = count($crmDmQueue) - 1;
            }
            if ($claim['action'] !== 'proceed') {
                continue;
            }

            // Step 2 (Unlocked! External AI + Graph API calls run without holding LOCK_EX)
            $sInfo   = $claim['sInfo'];
            $history = is_array($sInfo['history'] ?? null) ? $sInfo['history'] : [];
            $plan    = lara_generate_reply($text, $object === 'instagram' ? 'instagram' : 'messenger', '', $history);
            $rawRep  = !empty($plan['should_reply']) ? trim((string) ($plan['reply'] ?? '')) : '';
            $replyText = $rawRep !== '' ? lara_enforce_operational_guardrails($rawRep, $text, (string) ($plan['lang'] ?? 'en')) : '';

            if ($replyText === '' || sha1($replyText) === (string) ($sInfo['last_hash'] ?? '')) {
                $withSeenLock(static function (array &$state, int $nowTs, bool &$dirty) use ($mid): void {
                    if ($mid !== '') {
                        unset($state['inflight_mids'][$mid]);
                        $state['mids'][$mid] = $nowTs;
                        $dirty = true;
                    }
                });
                continue;
            }

            $replyHash   = sha1($replyText);
            $signedReply = $ensureLaraSignature($replyText);
            $pTokA       = $getPageTokenA();
            $sendStatus  = 0;
            $outMid      = '';
            if ($pTokA !== '') {
                $sendRes = lara_wh_graph('POST', META_PAGE_ID . '/messages', [
                    'recipient'      => ['id' => $senderId],
                    'messaging_type' => 'RESPONSE',
                    'message'        => ['text' => $signedReply],
                ], $pTokA, true);
                $sendStatus = $sendRes['status'];
                $outMid = (string) ($sendRes['data']['message_id'] ?? '');
                if ($sendStatus < 200 || $sendStatus >= 300) {
                    @file_put_contents($inboxErrorsFile, json_encode([
                        'ts'          => gmdate('c'),
                        'channel'     => $object === 'instagram' ? 'instagram_dm' : 'facebook_messenger',
                        'http_status' => $sendStatus,
                        'api_code'    => $sendRes['data']['error']['code'] ?? null,
                        'api_error'   => $sendRes['data']['error']['message'] ?? null,
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);
                }
            }

            $deliveredOrOffline = ($pTokA === '') || ($sendStatus >= 200 && $sendStatus < 300);

            // Step 3 (<2ms under lock): commit $seen['mids'] ONLY if delivered (or offline hermetic E2E mode)
            $withSeenLock(static function (array &$state, int $nowTs, bool &$dirty) use ($mid, $outMid, $senderId, $text, $replyText, $replyHash, $deliveredOrOffline): void {
                if ($mid !== '') {
                    unset($state['inflight_mids'][$mid]);
                    $dirty = true;
                }
                if ($outMid !== '') {
                    $state['lara_sent_mids'][$outMid] = $nowTs;
                    $dirty = true;
                }
                if ($deliveredOrOffline) {
                    if ($mid !== '') {
                        $state['mids'][$mid] = $nowTs;
                    }
                    $curS = $state['senders'][$senderId] ?? ['window_start' => $nowTs, 'count' => 0, 'last_ts' => 0, 'last_hash' => '', 'human_until' => 0, 'history' => []];
                    $hist = is_array($curS['history'] ?? null) ? $curS['history'] : [];
                    $hist[] = ['role' => 'guest', 'text' => mb_substr($text, 0, 300, 'UTF-8')];
                    $hist[] = ['role' => 'lara',  'text' => mb_substr($replyText, 0, 400, 'UTF-8')];
                    $state['senders'][$senderId] = [
                        'window_start' => (int) ($curS['window_start'] ?? $nowTs),
                        'count'        => (int) ($curS['count'] ?? 0) + 1,
                        'last_ts'      => $nowTs,
                        'last_hash'    => $replyHash,
                        'human_until'  => (int) ($curS['human_until'] ?? 0),
                        'history'      => array_slice($hist, -8),
                    ];
                    $dirty = true;
                }
            });

            if ($deliveredOrOffline) {
                if ($dmQueueIdx !== null && isset($crmDmQueue[$dmQueueIdx])) {
                    $crmDmQueue[$dmQueueIdx]['lara_reply']      = $replyText;
                    $crmDmQueue[$dmQueueIdx]['out_mid']         = $outMid;
                    $crmDmQueue[$dmQueueIdx]['lang']            = $plan['lang'];
                    $crmDmQueue[$dmQueueIdx]['intent']          = $plan['intent'];
                    $crmDmQueue[$dmQueueIdx]['booking_stage']   = (string) ($plan['booking_stage'] ?? 'inquiry');
                    $crmDmQueue[$dmQueueIdx]['booking_details'] = is_array($plan['booking_details'] ?? null) ? $plan['booking_details'] : [];
                    $crmDmQueue[$dmQueueIdx]['history']         = $history;
                }
                $replied++;
            }

            @file_put_contents($logFile, json_encode([
                'ts'           => gmdate('c'),
                'channel'      => $object === 'instagram' ? 'instagram_dm' : 'facebook_messenger',
                'sender_id'    => $senderId,
                'mid'          => $mid,
                'lang'         => $plan['lang'],
                'intent'       => $plan['intent'],
                'via_ai'       => !empty($plan['via_ai']),
                'urgent_human' => $plan['urgent_human'],
                'guest_text'   => mb_substr($text, 0, 500, 'UTF-8'),
                'http_status'  => $sendStatus,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);
        }
    }

    // B) WhatsApp Business Cloud API (`whatsapp_business_account` — all chats when LARA_WHATSAPP_AUTOREPLY=true, or CTWA Ad leads when LARA_WHATSAPP_AD_AUTOREPLY=true)
    if ($object === 'whatsapp_business_account' && (LARA_WHATSAPP_AUTOREPLY || $waAdEnabled) && !empty($entry['changes']) && is_array($entry['changes'])) {
        foreach ($entry['changes'] as $chg) {
            $field = (string) ($chg['field'] ?? '');
            $val   = is_array($chg['value'] ?? null) ? $chg['value'] : [];

            if (!empty($val['messages']) && is_array($val['messages'])) {
                $firstType = (string) ($val['messages'][0]['type'] ?? '');
                // Do NOT overwrite send debug state when a boat captain / guest sends a non-text document/photo/media
                if (in_array($firstType, ['text', 'button', 'interactive'], true)) {
                    @file_put_contents($lastWaDebugFile, json_encode([
                        'ts'        => gmdate('c'),
                        'stage'     => 'inbound_message_received',
                        'field'     => $field,
                        'msg_count' => count($val['messages']),
                        'msg_type'  => $firstType,
                    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
                }
            }

            // Detect WhatsApp Coexistence human outbound messages (`smb_message_echoes`) and pause Lara 30m
            if ($field === 'smb_message_echoes' || !empty($val['message_echoes'])) {
                foreach (($val['message_echoes'] ?? []) as $echoMsg) {
                    $toPhone  = preg_replace('/\D+/', '', (string) ($echoMsg['to'] ?? '')) ?: '';
                    $echoId   = (string) ($echoMsg['id'] ?? '');
                    $echoText = trim((string) ($echoMsg['text']['body'] ?? ''));
                    if ($toPhone !== '') {
                        $waHumanEv = $withSeenLock(static function (array &$state, int $nowTs, bool &$dirty) use ($toPhone, $echoId, $echoText, $matchesLaraSignatureText): ?array {
                            if ($echoId !== '') {
                                $state['mids'][$echoId] = $nowTs;
                                $dirty = true;
                            }
                            $isLara = ($echoId !== '' && isset($state['lara_sent_mids'][$echoId])) || $matchesLaraSignatureText($echoText);
                            if (!$isLara) {
                                $cur = $state['senders'][$toPhone] ?? ['window_start' => $nowTs, 'count' => 0, 'last_ts' => 0, 'history' => []];
                                $cur['human_until'] = $nowTs + 1800; // 30 minutes human takeover pause on WhatsApp
                                $state['senders'][$toPhone] = $cur;
                                $dirty = true;
                                return [
                                    'kind'               => 'human_echo',
                                    'channel'            => 'whatsapp_cloud',
                                    'external_sender_id' => $toPhone,
                                    'mid'                => $echoId,
                                    'text'               => $echoText,
                                    'human_until'        => $nowTs + 1800,
                                    'ts'                 => gmdate('c'),
                                ];
                            }
                            return null;
                        });
                        if (is_array($waHumanEv)) {
                            $crmDmQueue[] = $waHumanEv;
                        }
                    }
                }
                continue;
            }

            $phoneId   = (string) ($val['metadata']['phone_number_id'] ?? META_WABA_PHONE_ID);
            $contacts  = $val['contacts'] ?? [];
            $guestName = (string) ($contacts[0]['profile']['name'] ?? '');
            foreach (($val['messages'] ?? []) as $msg) {
                $from  = preg_replace('/\D+/', '', (string) ($msg['from'] ?? '')) ?: '';
                $wamid = (string) ($msg['id'] ?? '');
                $mType = (string) ($msg['type'] ?? 'text');
                $isAdReferral = !empty($msg['referral']) && is_array($msg['referral'])
                    && (strtolower((string) ($msg['referral']['source_type'] ?? '')) === 'ad' || !empty($msg['referral']['ctwa_clid']));

                // When general WA autoreply is OFF, ONLY auto-reply to Click-to-WhatsApp Ad leads!
                if (!LARA_WHATSAPP_AUTOREPLY && !$isAdReferral) {
                    continue;
                }

                $text = '';
                if ($mType === 'text') {
                    $text = trim((string) ($msg['text']['body'] ?? ''));
                } elseif ($mType === 'button') {
                    $text = trim((string) ($msg['button']['text'] ?? ''));
                } elseif ($mType === 'interactive') {
                    $text = trim((string) ($msg['interactive']['button_reply']['title'] ?? $msg['interactive']['list_reply']['title'] ?? ''));
                }
                if ($from === '' || $text === '') {
                    continue;
                }

                $skipWaMsg = lara_should_skip_message($text);

                // Step 1 (<2ms under lock): dedup & claim in-flight wamid
                $waClaim = $withSeenLock(static function (array &$state, int $nowTs, bool &$dirty) use ($wamid, $from, $skipWaMsg, $maxRepliesPer24h): array {
                    if ($wamid !== '' && (isset($state['mids'][$wamid]) || isset($state['inflight_mids'][$wamid]))) {
                        return ['action' => 'already_seen'];
                    }
                    if ($skipWaMsg) {
                        if ($wamid !== '') {
                            $state['mids'][$wamid] = $nowTs;
                            $dirty = true;
                        }
                        return ['action' => 'skipped_message'];
                    }
                    $sInfo = $state['senders'][$from] ?? ['window_start' => $nowTs, 'count' => 0, 'last_ts' => 0, 'last_hash' => '', 'human_until' => 0, 'history' => []];
                    if ((int) ($sInfo['human_until'] ?? 0) > $nowTs + 1800) {
                        $sInfo['human_until'] = $nowTs + 1800;
                        $state['senders'][$from] = $sInfo;
                        $dirty = true;
                    }
                    if ($nowTs < (int) ($sInfo['human_until'] ?? 0)) {
                        if ($wamid !== '') {
                            $state['mids'][$wamid] = $nowTs;
                            $dirty = true;
                        }
                        return ['action' => 'human_pause_active', 'seconds_left' => (int) $sInfo['human_until'] - $nowTs];
                    }
                    if ((int) $sInfo['count'] >= $maxRepliesPer24h) {
                        if ($wamid !== '') {
                            $state['mids'][$wamid] = $nowTs;
                            $dirty = true;
                        }
                        return ['action' => 'rate_limit', 'count' => (int) $sInfo['count']];
                    }
                    if ($wamid !== '') {
                        $state['inflight_mids'][$wamid] = $nowTs;
                        $dirty = true;
                    }
                    return ['action' => 'proceed', 'sInfo' => $sInfo];
                });

                if ($waClaim['action'] === 'already_seen') {
                    continue;
                }

                // Fast WhatsApp Read Receipt on genuine customer messages when token is present
                if (!$skipWaMsg && META_ACCESS_TOKEN !== '' && $phoneId !== '' && $wamid !== '') {
                    lara_wh_graph('POST', $phoneId . '/messages', [
                        'messaging_product' => 'whatsapp',
                        'status'            => 'read',
                        'message_id'        => $wamid,
                    ], META_ACCESS_TOKEN, true, 3);
                }

                $waQueueIdx = null;
                if (!$skipWaMsg) {
                    $crmDmQueue[] = [
                        'kind'               => 'inbound',
                        'channel'            => 'whatsapp_cloud',
                        'external_sender_id' => $from,
                        'guest_name'         => $guestName,
                        'mid'                => $wamid,
                        'text'               => $text,
                        'ts'                 => gmdate('c'),
                    ];
                    $waQueueIdx = count($crmDmQueue) - 1;
                }

                if ($waClaim['action'] === 'human_pause_active') {
                    @file_put_contents($lastWaDebugFile, json_encode(['ts' => gmdate('c'), 'stage' => 'skipped', 'reason' => 'human_pause_active', 'seconds_left' => $waClaim['seconds_left']], JSON_UNESCAPED_SLASHES), LOCK_EX);
                    continue;
                }
                if ($waClaim['action'] === 'rate_limit') {
                    @file_put_contents($lastWaDebugFile, json_encode(['ts' => gmdate('c'), 'stage' => 'skipped', 'reason' => 'rate_limit', 'count' => $waClaim['count']], JSON_UNESCAPED_SLASHES), LOCK_EX);
                    continue;
                }
                if ($waClaim['action'] !== 'proceed') {
                    continue;
                }

                // Step 2 (Unlocked! External AI + Graph API calls run without holding LOCK_EX)
                $sInfo   = $waClaim['sInfo'];
                $history = is_array($sInfo['history'] ?? null) ? $sInfo['history'] : [];
                $plan    = lara_generate_reply($text, $isAdReferral ? 'whatsapp_ad' : 'whatsapp', $guestName, $history);
                if (empty($plan['should_reply']) || trim((string) ($plan['reply'] ?? '')) === '') {
                    $withSeenLock(static function (array &$state, int $nowTs, bool &$dirty) use ($wamid): void {
                        if ($wamid !== '') {
                            unset($state['inflight_mids'][$wamid]);
                            $state['mids'][$wamid] = $nowTs;
                            $dirty = true;
                        }
                    });
                    @file_put_contents($lastWaDebugFile, json_encode(['ts' => gmdate('c'), 'stage' => 'skipped', 'reason' => 'ai_should_reply_false', 'intent' => $plan['intent'] ?? ''], JSON_UNESCAPED_SLASHES), LOCK_EX);
                    continue;
                }

                $replyText = lara_enforce_operational_guardrails((string) $plan['reply'], $text, (string) ($plan['lang'] ?? 'en'));
                if ($replyText === '') {
                    $withSeenLock(static function (array &$state, int $nowTs, bool &$dirty) use ($wamid): void {
                        if ($wamid !== '') {
                            unset($state['inflight_mids'][$wamid]);
                            $state['mids'][$wamid] = $nowTs;
                            $dirty = true;
                        }
                    });
                    continue;
                }
                $replyHash = sha1($replyText);
                if ($replyHash === (string) ($sInfo['last_hash'] ?? '')) {
                    $withSeenLock(static function (array &$state, int $nowTs, bool &$dirty) use ($wamid): void {
                        if ($wamid !== '') {
                            unset($state['inflight_mids'][$wamid]);
                            $state['mids'][$wamid] = $nowTs;
                            $dirty = true;
                        }
                    });
                    @file_put_contents($lastWaDebugFile, json_encode(['ts' => gmdate('c'), 'stage' => 'skipped', 'reason' => 'duplicate_reply_hash'], JSON_UNESCAPED_SLASHES), LOCK_EX);
                    continue;
                }

                $signedWaReply = $ensureLaraSignature($replyText);
                $sendStatus = 0;
                $outWamid   = '';
                if (META_ACCESS_TOKEN !== '' && $phoneId !== '') {
                    $sendRes = lara_wh_graph('POST', $phoneId . '/messages', [
                        'messaging_product' => 'whatsapp',
                        'recipient_type'    => 'individual',
                        'to'                => $from,
                        'type'              => 'text',
                        'text'              => ['preview_url' => true, 'body' => $signedWaReply],
                    ], META_ACCESS_TOKEN, true, 8);
                    $sendStatus = $sendRes['status'];
                    $outWamid   = (string) ($sendRes['data']['messages'][0]['id'] ?? '');

                    // Retry once with preview_url=false if first attempt failed (e.g. link-preview scrape timeout)
                    if ($sendStatus < 200 || $sendStatus >= 300) {
                        $sendRes = lara_wh_graph('POST', $phoneId . '/messages', [
                            'messaging_product' => 'whatsapp',
                            'recipient_type'    => 'individual',
                            'to'                => $from,
                            'type'              => 'text',
                            'text'              => ['preview_url' => false, 'body' => $signedWaReply],
                        ], META_ACCESS_TOKEN, true, 8);
                        $sendStatus = $sendRes['status'];
                        $outWamid   = (string) ($sendRes['data']['messages'][0]['id'] ?? '');
                    }

                    @file_put_contents($lastWaDebugFile, json_encode([
                        'ts'          => gmdate('c'),
                        'phone_id'    => $phoneId,
                        'send_status' => $sendStatus,
                        'out_wamid'   => $outWamid !== '',
                        'api_error'   => $sendRes['data']['error']['message'] ?? null,
                        'api_code'    => $sendRes['data']['error']['code'] ?? null,
                    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);

                    if ($sendStatus < 200 || $sendStatus >= 300) {
                        $errRecord = [
                            'ts'          => gmdate('c'),
                            'channel'     => 'whatsapp_cloud',
                            'phone_id'    => $phoneId,
                            'to_tail'     => substr($from, -4),
                            'http_status' => $sendStatus,
                            'api_code'    => $sendRes['data']['error']['code'] ?? null,
                            'api_subcode' => $sendRes['data']['error']['error_subcode'] ?? null,
                            'api_type'    => $sendRes['data']['error']['type'] ?? null,
                            'api_error'   => $sendRes['data']['error']['message'] ?? null,
                        ];
                        @file_put_contents($lastWaSendErrFile, json_encode($errRecord, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
                        @file_put_contents($inboxErrorsFile, json_encode($errRecord, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
                    }

                    // Escalate discount / special offer / special requests to management ("Lara inquiring")
                    $escTrigger = (string) ($plan['escalation_type'] ?? '');
                    if (($sendStatus >= 200 && $sendStatus < 300) && (!empty($plan['urgent_human']) || $escTrigger !== '')) {
                        $sheetInfo = function_exists('lara_fetch_sheet_instructions') ? lara_fetch_sheet_instructions() : ['manager_phones' => ['201114567886']];
                        $mgrPhones = $sheetInfo['manager_phones'] ?? ['201114567886'];
                        $escLabel  = $escTrigger === 'discount_or_offer' ? 'DISCOUNT / SPECIAL OFFER' : 'SPECIAL REQUEST';
                        $alertBody = "🔔 LARA INQUIRING — {$escLabel}\n"
                            . "👤 Guest: " . ($guestName !== '' ? $guestName : 'WhatsApp Client') . "\n"
                            . "📞 Phone: +{$from}\n"
                            . "💬 Message: " . mb_substr($text, 0, 350, 'UTF-8') . "\n"
                            . "🤖 Lara Replied: " . mb_substr($replyText, 0, 250, 'UTF-8') . "\n"
                            . "👉 Reply directly: https://wa.me/{$from}";
                        foreach ($mgrPhones as $mgrPhone) {
                            if ($mgrPhone !== '' && $mgrPhone !== $from) {
                                lara_wh_graph('POST', $phoneId . '/messages', [
                                    'messaging_product' => 'whatsapp',
                                    'to'                => $mgrPhone,
                                    'type'              => 'text',
                                    'text'              => ['preview_url' => false, 'body' => $alertBody],
                                ], META_ACCESS_TOKEN, true, 6);
                            }
                        }
                        @file_put_contents($storageDir . '/lara_escalations.jsonl', json_encode([
                            'ts'                => gmdate('c'),
                            'channel'           => 'whatsapp_cloud',
                            'trigger'           => $escTrigger !== '' ? $escTrigger : 'urgent_human',
                            'guest_name'        => $guestName,
                            'guest_phone'       => $from,
                            'guest_text'        => mb_substr($text, 0, 500, 'UTF-8'),
                            'lara_reply'        => mb_substr($replyText, 0, 500, 'UTF-8'),
                            'notified_managers' => $mgrPhones,
                        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);
                    }
                }

                $waDeliveredOrOffline = (META_ACCESS_TOKEN === '') || ($sendStatus >= 200 && $sendStatus < 300);

                // Step 3 (<2ms under lock): commit $seen['mids'][$wamid] ONLY when send succeeded (or offline E2E mode)
                $withSeenLock(static function (array &$state, int $nowTs, bool &$dirty) use ($wamid, $outWamid, $from, $text, $replyText, $replyHash, $waDeliveredOrOffline): void {
                    if ($wamid !== '') {
                        unset($state['inflight_mids'][$wamid]);
                        $dirty = true;
                    }
                    if ($outWamid !== '') {
                        $state['lara_sent_mids'][$outWamid] = $nowTs;
                        $dirty = true;
                    }
                    if ($waDeliveredOrOffline) {
                        if ($wamid !== '') {
                            $state['mids'][$wamid] = $nowTs;
                        }
                        $curS = $state['senders'][$from] ?? ['window_start' => $nowTs, 'count' => 0, 'last_ts' => 0, 'last_hash' => '', 'human_until' => 0, 'history' => []];
                        $hist = is_array($curS['history'] ?? null) ? $curS['history'] : [];
                        $hist[] = ['role' => 'guest', 'text' => mb_substr($text, 0, 300, 'UTF-8')];
                        $hist[] = ['role' => 'lara',  'text' => mb_substr($replyText, 0, 400, 'UTF-8')];
                        $state['senders'][$from] = [
                            'window_start' => (int) ($curS['window_start'] ?? $nowTs),
                            'count'        => (int) ($curS['count'] ?? 0) + 1,
                            'last_ts'      => $nowTs,
                            'last_hash'    => $replyHash,
                            'human_until'  => (int) ($curS['human_until'] ?? 0),
                            'history'      => array_slice($hist, -8),
                        ];
                        $dirty = true;
                    }
                });

                if ($waDeliveredOrOffline) {
                    if ($waQueueIdx !== null && isset($crmDmQueue[$waQueueIdx])) {
                        $crmDmQueue[$waQueueIdx]['lara_reply']      = $replyText;
                        $crmDmQueue[$waQueueIdx]['out_mid']         = $outWamid;
                        $crmDmQueue[$waQueueIdx]['lang']            = $plan['lang'];
                        $crmDmQueue[$waQueueIdx]['intent']          = $plan['intent'];
                        $crmDmQueue[$waQueueIdx]['booking_stage']   = (string) ($plan['booking_stage'] ?? 'inquiry');
                        $crmDmQueue[$waQueueIdx]['booking_details'] = is_array($plan['booking_details'] ?? null) ? $plan['booking_details'] : [];
                        $crmDmQueue[$waQueueIdx]['history']         = $history;
                    }
                    $replied++;
                }

                @file_put_contents($logFile, json_encode([
                    'ts'           => gmdate('c'),
                    'channel'      => $isAdReferral ? 'whatsapp_ad_lead' : 'whatsapp_cloud',
                    'sender_id'    => $from,
                    'mid'          => $wamid,
                    'lang'         => $plan['lang'],
                    'intent'       => $plan['intent'],
                    'via_ai'       => !empty($plan['via_ai']),
                    'urgent_human' => $plan['urgent_human'],
                    'guest_text'   => mb_substr($text, 0, 500, 'UTF-8'),
                    'http_status'  => $sendStatus,
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);
            }
        }
    }

    // C) Facebook Page & Ad Comments (`page` -> `changes[field="feed", item="comment", verb="add"]`)
    if ($object === 'page' && $commentsEnabled && !empty($entry['changes']) && is_array($entry['changes'])) {
        foreach ($entry['changes'] as $chg) {
            if (strtolower((string) ($chg['field'] ?? '')) !== 'feed') {
                continue;
            }
            $val = is_array($chg['value'] ?? null) ? $chg['value'] : [];
            if (strtolower((string) ($val['item'] ?? '')) !== 'comment' || strtolower((string) ($val['verb'] ?? 'add')) !== 'add') {
                continue;
            }
            $commentId = (string) ($val['comment_id'] ?? '');
            $fromId    = (string) ($val['from']['id'] ?? '');
            $fromName  = (string) ($val['from']['name'] ?? '');
            $text      = trim((string) ($val['message'] ?? ''));

            if ($commentId === '' || $text === '' || $fromId === META_PAGE_ID) {
                continue;
            }
            $cKey = 'fb_c_' . $commentId;
            $cClaim = $withSeenLock(static function (array &$state, int $nowTs, bool &$dirty) use ($cKey): bool {
                if (isset($state['mids'][$cKey]) || isset($state['inflight_mids'][$cKey])) {
                    return false;
                }
                $state['inflight_mids'][$cKey] = $nowTs;
                $dirty = true;
                return true;
            });
            if (!$cClaim) {
                continue;
            }

            $cPlan = lara_generate_comment_reply($text, 'facebook', $fromName);
            if (empty($cPlan['should_reply'])) {
                $withSeenLock(static function (array &$state, int $nowTs, bool &$dirty) use ($cKey): void {
                    unset($state['inflight_mids'][$cKey]);
                    $state['mids'][$cKey] = $nowTs;
                    $dirty = true;
                });
                continue;
            }

            $tokB = $getPageTokenB();
            $tokA = $getPageTokenA();
            $pubStatus = 0;
            $dmStatus  = 0;
            $outMid    = '';
            // Attempt Private DM FIRST so public reply never falsely claims "sent you details in DM" when HTTP 403 occurs!
            if ($tokA !== '') {
                $dmRes = lara_wh_graph('POST', META_PAGE_ID . '/messages', [
                    'recipient'      => ['comment_id' => $commentId],
                    'messaging_type' => 'RESPONSE',
                    'message'        => ['text' => $ensureLaraSignature($cPlan['private_dm'])],
                ], $tokA, true);
                $dmStatus = $dmRes['status'];
                $outMid = (string) ($dmRes['data']['message_id'] ?? '');
            }
            $dmDelivered = ($dmStatus >= 200 && $dmStatus < 300);
            $pubMsg = ($tokA === '' || $dmDelivered)
                ? $cPlan['public_reply']
                : ($cPlan['public_reply_no_dm'] ?? $cPlan['public_reply']);

            if ($tokB !== '') {
                $pubRes = lara_wh_graph('POST', $commentId . '/comments', [
                    'message' => $pubMsg,
                ], $tokB, true);
                $pubStatus = $pubRes['status'];
                // Fallback to PageToken_A if PageToken_B returned 403 / non-200
                if (($pubStatus < 200 || $pubStatus >= 300) && $tokA !== '' && $tokA !== $tokB) {
                    $pubResA = lara_wh_graph('POST', $commentId . '/comments', [
                        'message' => $pubMsg,
                    ], $tokA, true);
                    if ($pubResA['status'] >= 200 && $pubResA['status'] < 300) {
                        $pubStatus = $pubResA['status'];
                    }
                }
            }

            $commDeliveredOrOffline = ($tokA === '' && $tokB === '') || ($pubStatus >= 200 && $pubStatus < 300) || $dmDelivered;
            $withSeenLock(static function (array &$state, int $nowTs, bool &$dirty) use ($cKey, $outMid, $commDeliveredOrOffline): void {
                unset($state['inflight_mids'][$cKey]);
                if ($outMid !== '') {
                    $state['lara_sent_mids'][$outMid] = $nowTs;
                }
                if ($commDeliveredOrOffline) {
                    $state['mids'][$cKey] = $nowTs;
                }
                $dirty = true;
            });

            if ($commDeliveredOrOffline) {
                $crmDmQueue[] = [
                    'kind'               => 'inbound',
                    'channel'            => 'facebook_messenger',
                    'external_sender_id' => $fromId !== '' ? $fromId : $cKey,
                    'guest_name'         => $fromName,
                    'mid'                => $cKey,
                    'text'               => '[FB Comment] ' . $text,
                    'lara_reply'         => $dmDelivered ? $cPlan['private_dm'] : $pubMsg,
                    'lang'               => $cPlan['lang'],
                    'intent'             => $cPlan['intent'],
                    'ts'                 => gmdate('c'),
                ];
                $replied++;
            }

            @file_put_contents($logFile, json_encode([
                'ts'          => gmdate('c'),
                'channel'     => 'facebook_comment',
                'comment_id'  => $commentId,
                'sender_id'   => $fromId,
                'lang'        => $cPlan['lang'],
                'intent'      => $cPlan['intent'],
                'guest_text'  => mb_substr($text, 0, 500, 'UTF-8'),
                'pub_status'  => $pubStatus,
                'dm_status'   => $dmStatus,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);
        }
    }

    // D) Instagram Post, Reel & Ad Comments (`instagram` -> `changes[field="comments"]`)
    if ($object === 'instagram' && $commentsEnabled && !empty($entry['changes']) && is_array($entry['changes'])) {
        foreach ($entry['changes'] as $chg) {
            if (strtolower((string) ($chg['field'] ?? '')) !== 'comments') {
                continue;
            }
            $val       = is_array($chg['value'] ?? null) ? $chg['value'] : [];
            $commentId = (string) ($val['id'] ?? '');
            $fromId    = (string) ($val['from']['id'] ?? '');
            $fromUser  = (string) ($val['from']['username'] ?? '');
            $text      = trim((string) ($val['text'] ?? ''));

            if ($commentId === '' || $text === '' || $fromId === META_IG_ID || strtolower($fromUser) === 'seacollege.diveclub') {
                continue;
            }
            $cKey = 'ig_c_' . $commentId;
            $cClaim = $withSeenLock(static function (array &$state, int $nowTs, bool &$dirty) use ($cKey): bool {
                if (isset($state['mids'][$cKey]) || isset($state['inflight_mids'][$cKey])) {
                    return false;
                }
                $state['inflight_mids'][$cKey] = $nowTs;
                $dirty = true;
                return true;
            });
            if (!$cClaim) {
                continue;
            }

            $cPlan = lara_generate_comment_reply($text, 'instagram', $fromUser);
            if (empty($cPlan['should_reply'])) {
                $withSeenLock(static function (array &$state, int $nowTs, bool &$dirty) use ($cKey): void {
                    unset($state['inflight_mids'][$cKey]);
                    $state['mids'][$cKey] = $nowTs;
                    $dirty = true;
                });
                continue;
            }

            $tokB = $getPageTokenB();
            $tokA = $getPageTokenA();
            $pubStatus = 0;
            $dmStatus  = 0;
            $outMid    = '';
            // Attempt Private DM FIRST so public reply accurately reflects whether DM was delivered
            if ($tokA !== '') {
                $dmRes = lara_wh_graph('POST', META_PAGE_ID . '/messages', [
                    'recipient'      => ['comment_id' => $commentId],
                    'messaging_type' => 'RESPONSE',
                    'message'        => ['text' => $ensureLaraSignature($cPlan['private_dm'])],
                ], $tokA, true);
                $dmStatus = $dmRes['status'];
                $outMid = (string) ($dmRes['data']['message_id'] ?? '');
            }
            $dmDelivered = ($dmStatus >= 200 && $dmStatus < 300);
            $pubMsg = ($tokA === '' || $dmDelivered)
                ? $cPlan['public_reply']
                : ($cPlan['public_reply_no_dm'] ?? $cPlan['public_reply']);

            if ($tokB !== '') {
                $pubRes = lara_wh_graph('POST', $commentId . '/replies', [
                    'message' => $pubMsg,
                ], $tokB, true);
                $pubStatus = $pubRes['status'];
            }

            $commDeliveredOrOffline = ($tokA === '' && $tokB === '') || ($pubStatus >= 200 && $pubStatus < 300) || $dmDelivered;
            $withSeenLock(static function (array &$state, int $nowTs, bool &$dirty) use ($cKey, $outMid, $commDeliveredOrOffline): void {
                unset($state['inflight_mids'][$cKey]);
                if ($outMid !== '') {
                    $state['lara_sent_mids'][$outMid] = $nowTs;
                }
                if ($commDeliveredOrOffline) {
                    $state['mids'][$cKey] = $nowTs;
                }
                $dirty = true;
            });

            if ($commDeliveredOrOffline) {
                $crmDmQueue[] = [
                    'kind'               => 'inbound',
                    'channel'            => 'instagram_dm',
                    'external_sender_id' => $fromId !== '' ? $fromId : $cKey,
                    'guest_name'         => $fromUser,
                    'mid'                => $cKey,
                    'text'               => '[IG Comment] ' . $text,
                    'lara_reply'         => $dmDelivered ? $cPlan['private_dm'] : $pubMsg,
                    'lang'               => $cPlan['lang'],
                    'intent'             => $cPlan['intent'],
                    'ts'                 => gmdate('c'),
                ];
                $replied++;
            }

            @file_put_contents($logFile, json_encode([
                'ts'          => gmdate('c'),
                'channel'     => 'instagram_comment',
                'comment_id'  => $commentId,
                'sender_id'   => $fromId,
                'username'    => $fromUser,
                'lang'        => $cPlan['lang'],
                'intent'      => $cPlan['intent'],
                'guest_text'  => mb_substr($text, 0, 500, 'UTF-8'),
                'pub_status'  => $pubStatus,
                'dm_status'   => $dmStatus,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);
        }
    }
}

// Flush queued Meta DMs into Unified Omnichannel CRM, Reservation Team Dispatch & Google Lead Sheet (zero file lock held)
if ($crmDmQueue !== []) {
    $crmPdo = null;
    try {
        require_once dirname(__DIR__) . '/includes/erp_db.php';
        require_once dirname(__DIR__) . '/includes/omnichannel_crm.php';
        if (is_file(dirname(__DIR__) . '/includes/eng_sayed_wa_confirm.php')) {
            require_once dirname(__DIR__) . '/includes/eng_sayed_wa_confirm.php';
        }
        $crmPdo = sc_erp_pdo();
        if ($crmPdo && function_exists('sc_crm_ingest_meta_dm_batch')) {
            sc_crm_ingest_meta_dm_batch($crmPdo, $crmDmQueue);
            foreach ($crmDmQueue as $dmEv) {
                if (($dmEv['kind'] ?? '') === 'inbound' && function_exists('sc_erp_push_notification')) {
                    $gName = trim((string) ($dmEv['guest_name'] ?? '')) ?: ('Meta Guest ' . substr((string) ($dmEv['external_sender_id'] ?? ''), -4));
                    $chLbl = strtoupper((string) ($dmEv['channel'] ?? 'META_DM'));
                    sc_erp_push_notification(
                        $crmPdo,
                        'lara.care',
                        'NEW_META_DM',
                        'DM-' . substr(sha1((string) ($dmEv['mid'] ?? $dmEv['ts'] ?? '')), 0, 8),
                        "💬 New {$chLbl} Message: {$gName}",
                        "💬 رسالة {$chLbl} جديدة من {$gName}",
                        mb_substr((string) ($dmEv['text'] ?? ''), 0, 180, 'UTF-8'),
                        mb_substr((string) ($dmEv['text'] ?? ''), 0, 180, 'UTF-8')
                    );
                }
            }
        }
    } catch (\Throwable $crmErr) {
        error_log('Lara Meta CRM sync warning: ' . $crmErr->getMessage());
    }

    // Critical Rule 11: detect genuine client-verified confirmed bookings across WhatsApp/IG/Messenger & dispatch full details to reservation team
    foreach ($crmDmQueue as &$dmEvRef) {
        if (($dmEvRef['kind'] ?? '') !== 'inbound') {
            continue;
        }
        $chNameConf = (string) ($dmEvRef['channel'] ?? 'meta_dm');
        $extIdConf  = (string) ($dmEvRef['external_sender_id'] ?? '');
        $gNameConf  = trim((string) ($dmEvRef['guest_name'] ?? '')) ?: ('Meta Guest ' . substr($extIdConf, -4));
        $bDetRaw    = is_array($dmEvRef['booking_details'] ?? null) ? $dmEvRef['booking_details'] : [];
        $confRes    = function_exists('sc_detect_client_booking_confirmation')
            ? sc_detect_client_booking_confirmation(
                (string) ($dmEvRef['text'] ?? ''),
                (string) ($dmEvRef['lara_reply'] ?? ''),
                is_array($dmEvRef['history'] ?? null) ? $dmEvRef['history'] : [],
                (string) ($dmEvRef['booking_stage'] ?? ''),
                $bDetRaw,
                ['phone' => $extIdConf, 'sender_id' => $extIdConf, 'guest_name' => $gNameConf]
            )
            : ['is_confirmed' => false, 'is_forwarded_card' => false, 'reason' => '', 'parsed_fields' => []];
        $dmEvRef['booking_confirmed'] = !empty($confRes['is_confirmed']);
        $pf = is_array($confRes['parsed_fields'] ?? null) ? $confRes['parsed_fields'] : [];
        $dmEvRef['parsed_booking'] = $pf;

        if (!empty($confRes['is_confirmed']) && function_exists('sc_notify_reservation_team_from_channel')) {
            $midConf   = (string) ($dmEvRef['mid'] ?? '');
            $evIdConf  = 'dm_' . substr(sha1($chNameConf . '|' . ($midConf !== '' ? $midConf : ($extIdConf . '|' . ($dmEvRef['ts'] ?? '')))), 0, 12);
            $finalName = trim((string) ($pf['guest_name'] ?? '')) !== '' ? (string) $pf['guest_name'] : $gNameConf;
            $finalTrip = trim((string) ($pf['trip_name'] ?? ''));
            $finalDate = trim((string) ($pf['trip_date'] ?? ''));
            $finalPax  = (int) ($pf['people'] ?? 1);
            $finalHot  = trim((string) ($pf['hotel_name'] ?? $pf['hotel'] ?? ''));
            $finalRoom = trim((string) ($pf['room_no'] ?? $pf['room'] ?? ''));
            $finalEur  = (float) ($pf['estimated_eur'] ?? $pf['total_eur'] ?? 0);
            $finalPay  = trim((string) ($pf['payment_instruction'] ?? $pf['payment_status'] ?? ''));
            if ($finalPay === '' && $finalEur > 0) {
                $finalPay = 'Collect €' . number_format($finalEur, 0, '.', '') . ' on arrival';
            }
            $finalFees = trim((string) ($pf['extra_fees'] ?? ''));
            $finalNote = trim((string) ($pf['gear_notes'] ?? $pf['notes'] ?? ''));
            try {
                sc_notify_reservation_team_from_channel([
                    'booking_ref'         => (string) ($pf['booking_ref'] ?? $evIdConf),
                    'source_label'        => strtoupper($chNameConf),
                    'channel'             => $chNameConf,
                    'submitted_by'        => 'Lara Customer Care',
                    'guest_name'          => $finalName,
                    'guest_phone'         => trim((string) ($pf['guest_phone'] ?? '')) !== '' ? (string) $pf['guest_phone'] : ($chNameConf === 'whatsapp_cloud' ? ('+' . ltrim($extIdConf, '+')) : ''),
                    'guest_email'         => (string) ($pf['guest_email'] ?? ''),
                    'lang'                => (string) ($dmEvRef['lang'] ?? 'en'),
                    'trip_name'           => $finalTrip,
                    'trip_date'           => $finalDate,
                    'people'              => max(1, $finalPax),
                    'pax_summary'         => (string) ($pf['pax_breakdown'] ?? $pf['pax_summary'] ?? ''),
                    'hotel_name'          => $finalHot,
                    'room_no'             => $finalRoom,
                    'estimated_eur'       => $finalEur,
                    'payment_instruction' => $finalPay,
                    'extra_fees_line'     => $finalFees,
                    'notes'               => $finalNote,
                    'guest_message'       => (string) ($dmEvRef['text'] ?? ''),
                    'lara_reply'          => (string) ($dmEvRef['lara_reply'] ?? ''),
                    'status'              => 'Confirmed',
                ], $crmPdo instanceof PDO ? $crmPdo : null);
            } catch (\Throwable $resErr) {
                error_log('Lara Meta confirmed booking dispatch warning: ' . $resErr->getMessage());
            }
        }
    }
    unset($dmEvRef);

    if (defined('CRM_WEBHOOK_URL') && CRM_WEBHOOK_URL !== '' && function_exists('curl_init')) {
        foreach ($crmDmQueue as $dmEv) {
            if (($dmEv['kind'] ?? '') !== 'inbound') {
                continue;
            }
            $chName    = (string) ($dmEv['channel'] ?? 'meta_dm');
            $extId     = (string) ($dmEv['external_sender_id'] ?? '');
            $midKey    = (string) ($dmEv['mid'] ?? '');
            $evId      = $extId !== ''
                ? ('dm_' . substr(sha1($chName . '|' . $extId), 0, 12))
                : ('dm_' . substr(sha1($chName . '|' . ($midKey !== '' ? $midKey : ($dmEv['ts'] ?? ''))), 0, 12));
            $gName     = trim((string) ($dmEv['guest_name'] ?? '')) ?: ('Meta Guest ' . substr($extId, -4));
            $hasReply  = !empty($dmEv['lara_reply']);
            $isConf    = !empty($dmEv['booking_confirmed']);
            $pf        = is_array($dmEv['parsed_booking'] ?? null) ? $dmEv['parsed_booking'] : [];
            $repClean  = $hasReply ? mb_substr(str_replace(["\r", "\n"], ' ', (string) $dmEv['lara_reply']), 0, 150, 'UTF-8') : '';
            $crmTrip   = $isConf && trim((string) ($pf['trip_name'] ?? '')) !== ''
                ? (string) $pf['trip_name']
                : mb_substr((string) ($dmEv['text'] ?? ''), 0, 140, 'UTF-8');
            $dmBody = json_encode([
                'type'                => 'lead',
                'received_at'         => (string) ($dmEv['ts'] ?? gmdate('c')),
                'event_id'            => $evId,
                'status'              => $isConf ? 'Confirmed' : ($hasReply ? 'Contacted' : 'New'),
                'form'                => $chName,
                'lang'                => (string) ($dmEv['lang'] ?? 'en'),
                'name'                => trim((string) ($pf['guest_name'] ?? '')) !== '' ? (string) $pf['guest_name'] : $gName,
                'phone'               => ($chName === 'whatsapp_cloud' ? $extId : ''),
                'email'               => (string) ($pf['guest_email'] ?? ''),
                'interest'            => $crmTrip,
                'people'              => max(1, (int) ($pf['people'] ?? 1)),
                'date'                => (string) ($pf['trip_date'] ?? ''),
                'hotel'               => (string) ($pf['hotel_name'] ?? $pf['hotel'] ?? ''),
                'estimated_total_eur' => (float) ($pf['estimated_eur'] ?? $pf['total_eur'] ?? 0),
                'utm_source'          => $chName,
                'utm_medium'          => 'dm_inbox',
                'utm_campaign'        => 'lara_omnichannel',
                'channel_source'      => strtoupper($chName),
                'first_channel'       => strtoupper($chName),
                'journey_path'        => strtoupper($chName) . ($isConf ? ' -> Confirmed Booking (Team Notified)' : (' -> Lara Inbox' . ($hasReply ? ' (Auto-Replied)' : ''))),
                'lara_reply'          => $repClean,
                'lara_last_update'    => $isConf
                    ? (gmdate('Y-m-d') . ': ✅ CONFIRMED BOOKING — ' . $crmTrip . (!empty($pf['trip_date']) ? (' on ' . $pf['trip_date']) : '') . (!empty($pf['hotel_name']) || !empty($pf['hotel']) ? (' | ' . ($pf['hotel_name'] ?? $pf['hotel'])) : '') . (((float) ($pf['estimated_eur'] ?? $pf['total_eur'] ?? 0)) > 0 ? (' | €' . ($pf['estimated_eur'] ?? $pf['total_eur'])) : ''))
                    : ($hasReply ? (gmdate('Y-m-d') . ': Lara Auto-Replied (' . (string) ($dmEv['intent'] ?? 'concierge') . ') — ' . $repClean) : ''),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $whCh = curl_init(CRM_WEBHOOK_URL);
            curl_setopt_array($whCh, [
                CURLOPT_POST           => true,
                CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
                CURLOPT_POSTFIELDS     => $dmBody,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS      => 3,
                CURLOPT_TIMEOUT        => 3,
            ]);
            @curl_exec($whCh);
            curl_close($whCh);
        }
    }
}

if (!$flushedEarly) {
    header('Content-Type: application/json; charset=utf-8');
    http_response_code(200);
    echo json_encode(['ok' => true, 'replied' => $replied]);
}
