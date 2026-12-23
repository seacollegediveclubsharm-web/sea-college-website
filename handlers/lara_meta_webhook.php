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
$logFile         = $storageDir . '/lara_inbox_log.jsonl';
$seenFile        = $storageDir . '/lara_inbox_seen.json';
$lockFile        = $storageDir . '/lara_inbox_seen.lock';
$lastWaDebugFile = $storageDir . '/lara_wa_last_debug.json';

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
    $logCount    = is_file($logFile) ? count((array) @file($logFile, FILE_SKIP_EMPTY_LINES)) : 0;
    $lastWaDebug = is_file($lastWaDebugFile) ? json_decode((string) @file_get_contents($lastWaDebugFile), true) : null;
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
        'ai_mode'               => (defined('GEMINI_API_KEY') && GEMINI_API_KEY !== '') ? 'gemini-2.5-flash' : 'concise-single-greeting',
        'channels'              => $channels,
        'page_id'               => META_PAGE_ID,
        'ig_id'                 => META_IG_ID,
        'waba_id'               => META_WABA_ID,
        'waba_phone_id'         => META_WABA_PHONE_ID,
        'token_present'         => (META_ACCESS_TOKEN !== '' || (defined('META_PAGE_ACCESS_TOKEN') && META_PAGE_ACCESS_TOKEN !== '')),
        'handled_events'        => $logCount,
        'last_wa_debug'         => $lastWaDebug,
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

if ($object === 'whatsapp_business_account' && !LARA_WHATSAPP_AUTOREPLY) {
    header('Content-Type: application/json; charset=utf-8');
    http_response_code(200);
    echo json_encode(['ok' => true, 'whatsapp_autoreply' => false]);
    exit;
}

/**
 * Call Meta Graph API strictly via `Authorization: Bearer <token>` HTTP header.
 *
 * @return array{status:int,data:array<string,mixed>}
 */
function lara_wh_graph(string $httpMethod, string $path, array $params, string $token, bool $jsonBody = true): array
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
        CURLOPT_TIMEOUT        => 10,
    ]);
    $raw = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $dec = json_decode($raw, true);
    return ['status' => $code, 'data' => is_array($dec) ? $dec : ['http_status' => $code]];
}

$exchangePageToken = static function (string $rawTok): string {
    if ($rawTok === '') {
        return '';
    }
    $pg = lara_wh_graph('GET', META_PAGE_ID, ['fields' => 'id,name,access_token'], $rawTok);
    if ($pg['status'] === 200 && !empty($pg['data']['access_token'])) {
        return (string) $pg['data']['access_token'];
    }
    $accs = lara_wh_graph('GET', 'me/accounts', ['fields' => 'id,name,access_token'], $rawTok);
    foreach (($accs['data']['data'] ?? []) as $acc) {
        if ((string) ($acc['id'] ?? '') === META_PAGE_ID && !empty($acc['access_token'])) {
            return (string) $acc['access_token'];
        }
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

// Acquire exclusive mutex lock BEFORE reading $seenFile so concurrent webhooks never race or double-send
$lockFp = @fopen($lockFile, 'c+');
if ($lockFp !== false) {
    @flock($lockFp, LOCK_EX);
}

$now = time();
$seen = ['mids' => [], 'lara_sent_mids' => [], 'senders' => []];
if (is_file($seenFile)) {
    $decSeen = json_decode((string) @file_get_contents($seenFile), true);
    if (is_array($decSeen)) {
        $seen = array_merge($seen, $decSeen);
        $seen['mids']           = is_array($decSeen['mids'] ?? null) ? $decSeen['mids'] : [];
        $seen['lara_sent_mids'] = is_array($decSeen['lara_sent_mids'] ?? null) ? $decSeen['lara_sent_mids'] : [];
        $seen['senders']        = is_array($decSeen['senders'] ?? null) ? $decSeen['senders'] : [];
    }
}
foreach ($seen['mids'] as $k => $ts) {
    if (($now - (int) $ts) > 172800) {
        unset($seen['mids'][$k]);
    }
}
foreach ($seen['lara_sent_mids'] as $k => $ts) {
    if (($now - (int) $ts) > 172800) {
        unset($seen['lara_sent_mids'][$k]);
    }
}
foreach ($seen['senders'] as $sId => $info) {
    if (($now - (int) ($info['window_start'] ?? 0)) > 86400 && ($now > (int) ($info['human_until'] ?? 0))) {
        unset($seen['senders'][$sId]);
    }
}

$maxRepliesPer24h = 10;
$replied          = 0;
$crmDmQueue       = [];
$crmWebhookPosts  = [];

$isLaraEchoSignature = static function (string $mid, string $echoText) use (&$seen): bool {
    if ($mid !== '' && isset($seen['lara_sent_mids'][$mid])) {
        return true;
    }
    return (bool) preg_match('/(?:—\s*Lara\b|\bLara\s*[—\-,]\s*Sea\s*College)/iu', $echoText);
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
                if ($mid !== '') {
                    $seen['mids'][$mid] = $now;
                }
                if ($peerId !== '' && !$isLaraEchoSignature($mid, $echoText)) {
                    $cur = $seen['senders'][$peerId] ?? ['window_start' => $now, 'count' => 0, 'last_ts' => 0, 'history' => []];
                    $cur['human_until'] = $now + 172800; // 48h human takeover mute on IG/Messenger DMs
                    $seen['senders'][$peerId] = $cur;
                    $crmDmQueue[] = [
                        'kind'               => 'human_echo',
                        'channel'            => $object === 'instagram' ? 'instagram_dm' : 'facebook_messenger',
                        'external_sender_id' => $peerId,
                        'mid'                => $mid,
                        'text'               => $echoText,
                        'human_until'        => $now + 172800,
                        'ts'                 => gmdate('c'),
                    ];
                }
                continue;
            }

            $senderId = (string) ($ev['sender']['id'] ?? '');
            if ($senderId === '' || $senderId === META_PAGE_ID || $senderId === META_IG_ID) {
                continue;
            }
            if ($mid !== '' && isset($seen['mids'][$mid])) {
                continue;
            }
            $text = trim((string) ($ev['message']['text'] ?? ($ev['postback']['title'] ?? '')));
            if ($text === '') {
                if ($mid !== '') {
                    $seen['mids'][$mid] = $now;
                }
                continue;
            }

            if ($mid !== '') {
                $seen['mids'][$mid] = $now;
            }

            $dmQueueIdx = null;
            if (!lara_should_skip_message($text)) {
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

            $sInfo = $seen['senders'][$senderId] ?? ['window_start' => $now, 'count' => 0, 'last_ts' => 0, 'last_hash' => '', 'human_until' => 0, 'history' => []];
            if ($now < (int) ($sInfo['human_until'] ?? 0)) {
                continue;
            }
            if ((int) $sInfo['count'] >= $maxRepliesPer24h) {
                continue;
            }

            $history = is_array($sInfo['history'] ?? null) ? $sInfo['history'] : [];
            $plan = lara_generate_reply($text, $object === 'instagram' ? 'instagram' : 'messenger', '', $history);
            if (empty($plan['should_reply']) || trim((string) ($plan['reply'] ?? '')) === '') {
                continue;
            }
            $replyText = lara_enforce_operational_guardrails((string) $plan['reply'], $text, (string) ($plan['lang'] ?? 'en'));
            if ($replyText === '') {
                continue;
            }

            $replyHash = sha1($replyText);
            if ($replyHash === (string) ($sInfo['last_hash'] ?? '')) {
                continue;
            }

            $pTokA = $getPageTokenA();
            $sendStatus = 0;
            $outMid = '';
            if ($pTokA !== '') {
                $sendRes = lara_wh_graph('POST', META_PAGE_ID . '/messages', [
                    'recipient'      => ['id' => $senderId],
                    'messaging_type' => 'RESPONSE',
                    'message'        => ['text' => $replyText],
                ], $pTokA, true);
                $sendStatus = $sendRes['status'];
                $outMid = (string) ($sendRes['data']['message_id'] ?? '');
                if ($outMid !== '') {
                    $seen['lara_sent_mids'][$outMid] = $now;
                }
            }

            if ($dmQueueIdx !== null && isset($crmDmQueue[$dmQueueIdx])) {
                $crmDmQueue[$dmQueueIdx]['lara_reply'] = $replyText;
                $crmDmQueue[$dmQueueIdx]['out_mid']    = $outMid;
                $crmDmQueue[$dmQueueIdx]['lang']       = $plan['lang'];
                $crmDmQueue[$dmQueueIdx]['intent']     = $plan['intent'];
            }
            $crmWebhookPosts[] = [
                'type'           => 'lead',
                'event_id'       => 'dm_' . ($mid !== '' ? $mid : ($senderId . '_' . $now)),
                'name'           => ($object === 'instagram' ? 'IG Guest ' : 'FB Guest ') . substr($senderId, -6),
                'interest'       => mb_substr($text, 0, 180, 'UTF-8'),
                'lang'           => (string) ($plan['lang'] ?? 'en'),
                'channel_source' => $object === 'instagram' ? 'Instagram DM' : 'Facebook Messenger',
            ];

            $history[] = ['role' => 'guest', 'text' => mb_substr($text, 0, 300, 'UTF-8')];
            $history[] = ['role' => 'lara',  'text' => mb_substr($replyText, 0, 400, 'UTF-8')];
            $seen['senders'][$senderId] = [
                'window_start' => (int) $sInfo['window_start'],
                'count'        => (int) $sInfo['count'] + 1,
                'last_ts'      => $now,
                'last_hash'    => $replyHash,
                'human_until'  => (int) ($sInfo['human_until'] ?? 0),
                'history'      => array_slice($history, -8),
            ];
            $replied++;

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
                @file_put_contents($lastWaDebugFile, json_encode([
                    'ts'        => gmdate('c'),
                    'stage'     => 'inbound_message_received',
                    'field'     => $field,
                    'msg_count' => count($val['messages']),
                    'msg_type'  => (string) ($val['messages'][0]['type'] ?? ''),
                ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
            }

            // Detect WhatsApp Coexistence human outbound messages (`smb_message_echoes`) and pause Lara 30m
            if ($field === 'smb_message_echoes' || !empty($val['message_echoes'])) {
                foreach (($val['message_echoes'] ?? []) as $echoMsg) {
                    $toPhone  = (string) ($echoMsg['to'] ?? '');
                    $echoId   = (string) ($echoMsg['id'] ?? '');
                    $echoText = trim((string) ($echoMsg['text']['body'] ?? ''));
                    if ($toPhone !== '' && !$isLaraEchoSignature($echoId, $echoText)) {
                        $cur = $seen['senders'][$toPhone] ?? ['window_start' => $now, 'count' => 0, 'last_ts' => 0, 'history' => []];
                        $cur['human_until'] = $now + 1800; // 30 minutes human takeover pause on WhatsApp
                        $seen['senders'][$toPhone] = $cur;
                        $crmDmQueue[] = [
                            'kind'               => 'human_echo',
                            'channel'            => 'whatsapp_cloud',
                            'external_sender_id' => $toPhone,
                            'mid'                => $echoId,
                            'text'               => $echoText,
                            'human_until'        => $now + 1800,
                            'ts'                 => gmdate('c'),
                        ];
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
                if ($wamid !== '' && isset($seen['mids'][$wamid])) {
                    continue;
                }
                if ($wamid !== '') {
                    $seen['mids'][$wamid] = $now;
                }

                $waQueueIdx = null;
                if (!lara_should_skip_message($text)) {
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

                $sInfo = $seen['senders'][$from] ?? ['window_start' => $now, 'count' => 0, 'last_ts' => 0, 'last_hash' => '', 'human_until' => 0, 'history' => []];
                if ((int) ($sInfo['human_until'] ?? 0) > $now + 1800) {
                    $sInfo['human_until'] = $now + 1800;
                    $seen['senders'][$from] = $sInfo;
                }
                if ($now < (int) ($sInfo['human_until'] ?? 0)) {
                    @file_put_contents($lastWaDebugFile, json_encode(['ts' => gmdate('c'), 'stage' => 'skipped', 'reason' => 'human_pause_active', 'seconds_left' => (int) $sInfo['human_until'] - $now], JSON_UNESCAPED_SLASHES), LOCK_EX);
                    continue;
                }
                if ((int) $sInfo['count'] >= $maxRepliesPer24h) {
                    @file_put_contents($lastWaDebugFile, json_encode(['ts' => gmdate('c'), 'stage' => 'skipped', 'reason' => 'rate_limit', 'count' => (int) $sInfo['count']], JSON_UNESCAPED_SLASHES), LOCK_EX);
                    continue;
                }

                $history = is_array($sInfo['history'] ?? null) ? $sInfo['history'] : [];
                $plan = lara_generate_reply($text, $isAdReferral ? 'whatsapp_ad' : 'whatsapp', $guestName, $history);
                if (empty($plan['should_reply']) || trim((string) ($plan['reply'] ?? '')) === '') {
                    @file_put_contents($lastWaDebugFile, json_encode(['ts' => gmdate('c'), 'stage' => 'skipped', 'reason' => 'ai_should_reply_false', 'intent' => $plan['intent'] ?? ''], JSON_UNESCAPED_SLASHES), LOCK_EX);
                    continue;
                }

                $replyText = lara_enforce_operational_guardrails((string) $plan['reply'], $text, (string) ($plan['lang'] ?? 'en'));
                if ($replyText === '') {
                    continue;
                }
                $replyHash = sha1($replyText);
                if ($replyHash === (string) ($sInfo['last_hash'] ?? '')) {
                    @file_put_contents($lastWaDebugFile, json_encode(['ts' => gmdate('c'), 'stage' => 'skipped', 'reason' => 'duplicate_reply_hash'], JSON_UNESCAPED_SLASHES), LOCK_EX);
                    continue;
                }

                $sendStatus = 0;
                $outWamid   = '';
                if (META_ACCESS_TOKEN !== '' && $phoneId !== '') {
                    $sendRes = lara_wh_graph('POST', $phoneId . '/messages', [
                        'messaging_product' => 'whatsapp',
                        'to'                => $from,
                        'type'              => 'text',
                        'text'              => ['preview_url' => true, 'body' => $replyText],
                    ], META_ACCESS_TOKEN, true);
                    $sendStatus = $sendRes['status'];
                    $outWamid = (string) ($sendRes['data']['messages'][0]['id'] ?? '');
                    @file_put_contents($lastWaDebugFile, json_encode([
                        'ts'          => gmdate('c'),
                        'phone_id'    => $phoneId,
                        'send_status' => $sendStatus,
                        'out_wamid'   => $outWamid !== '',
                        'api_error'   => $sendRes['data']['error']['message'] ?? null,
                        'api_code'    => $sendRes['data']['error']['code'] ?? null,
                    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
                    if ($outWamid !== '') {
                        $seen['lara_sent_mids'][$outWamid] = $now;
                    }

                    // Escalate discount / special offer / special requests to management ("Lara inquiring")
                    $escTrigger = (string) ($plan['escalation_type'] ?? '');
                    if (!empty($plan['urgent_human']) || $escTrigger !== '') {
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
                                ], META_ACCESS_TOKEN, true);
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

                if ($waQueueIdx !== null && isset($crmDmQueue[$waQueueIdx])) {
                    $crmDmQueue[$waQueueIdx]['lara_reply'] = $replyText;
                    $crmDmQueue[$waQueueIdx]['out_mid']    = $outWamid;
                    $crmDmQueue[$waQueueIdx]['lang']       = $plan['lang'];
                    $crmDmQueue[$waQueueIdx]['intent']     = $plan['intent'];
                }
                $crmWebhookPosts[] = [
                    'type'           => 'lead',
                    'event_id'       => ($isAdReferral ? 'ctwa_' : 'wa_') . ($wamid !== '' ? $wamid : ($from . '_' . $now)),
                    'name'           => $guestName !== '' ? $guestName : ('WhatsApp Guest ' . substr($from, -4)),
                    'phone'          => $from,
                    'interest'       => mb_substr($text, 0, 180, 'UTF-8'),
                    'lang'           => (string) ($plan['lang'] ?? 'en'),
                    'channel_source' => $isAdReferral ? 'Meta CTWA Ad' : 'WhatsApp Cloud API',
                ];

                $history[] = ['role' => 'guest', 'text' => mb_substr($text, 0, 300, 'UTF-8')];
                $history[] = ['role' => 'lara',  'text' => mb_substr($replyText, 0, 400, 'UTF-8')];
                $seen['senders'][$from] = [
                    'window_start' => (int) $sInfo['window_start'],
                    'count'        => (int) $sInfo['count'] + 1,
                    'last_ts'      => $now,
                    'last_hash'    => $replyHash,
                    'human_until'  => (int) ($sInfo['human_until'] ?? 0),
                    'history'      => array_slice($history, -8),
                ];
                $replied++;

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
            if (isset($seen['mids'][$cKey])) {
                continue;
            }
            $seen['mids'][$cKey] = $now;

            $cPlan = lara_generate_comment_reply($text, 'facebook', $fromName);
            if (empty($cPlan['should_reply'])) {
                continue;
            }

            $tokB = $getPageTokenB();
            $tokA = $getPageTokenA();
            $pubStatus = 0;
            $dmStatus  = 0;
            if ($tokB !== '') {
                $pubRes = lara_wh_graph('POST', $commentId . '/comments', [
                    'message' => $cPlan['public_reply'],
                ], $tokB, true);
                $pubStatus = $pubRes['status'];
            }
            if ($tokA !== '') {
                $dmRes = lara_wh_graph('POST', META_PAGE_ID . '/messages', [
                    'recipient'      => ['comment_id' => $commentId],
                    'messaging_type' => 'RESPONSE',
                    'message'        => ['text' => $cPlan['private_dm']],
                ], $tokA, true);
                $dmStatus = $dmRes['status'];
                $outMid = (string) ($dmRes['data']['message_id'] ?? '');
                if ($outMid !== '') {
                    $seen['lara_sent_mids'][$outMid] = $now;
                }
            }

            $crmDmQueue[] = [
                'kind'               => 'inbound',
                'channel'            => 'facebook_messenger',
                'external_sender_id' => $fromId !== '' ? $fromId : $cKey,
                'guest_name'         => $fromName,
                'mid'                => $cKey,
                'text'               => '[FB Comment] ' . $text,
                'lara_reply'         => $cPlan['private_dm'],
                'lang'               => $cPlan['lang'],
                'intent'             => $cPlan['intent'],
                'ts'                 => gmdate('c'),
            ];
            $crmWebhookPosts[] = [
                'type'           => 'lead',
                'event_id'       => $cKey,
                'name'           => $fromName !== '' ? $fromName : 'FB Commenter',
                'interest'       => mb_substr($text, 0, 180, 'UTF-8'),
                'lang'           => $cPlan['lang'],
                'channel_source' => 'Facebook Comment',
            ];
            $replied++;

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
            if (isset($seen['mids'][$cKey])) {
                continue;
            }
            $seen['mids'][$cKey] = $now;

            $cPlan = lara_generate_comment_reply($text, 'instagram', $fromUser);
            if (empty($cPlan['should_reply'])) {
                continue;
            }

            $tokB = $getPageTokenB();
            $tokA = $getPageTokenA();
            $pubStatus = 0;
            $dmStatus  = 0;
            if ($tokB !== '') {
                $pubRes = lara_wh_graph('POST', $commentId . '/replies', [
                    'message' => $cPlan['public_reply'],
                ], $tokB, true);
                $pubStatus = $pubRes['status'];
            }
            if ($tokA !== '') {
                $dmRes = lara_wh_graph('POST', META_PAGE_ID . '/messages', [
                    'recipient'      => ['comment_id' => $commentId],
                    'messaging_type' => 'RESPONSE',
                    'message'        => ['text' => $cPlan['private_dm']],
                ], $tokA, true);
                $dmStatus = $dmRes['status'];
                $outMid = (string) ($dmRes['data']['message_id'] ?? '');
                if ($outMid !== '') {
                    $seen['lara_sent_mids'][$outMid] = $now;
                }
            }

            $crmDmQueue[] = [
                'kind'               => 'inbound',
                'channel'            => 'instagram_dm',
                'external_sender_id' => $fromId !== '' ? $fromId : $cKey,
                'guest_name'         => $fromUser,
                'mid'                => $cKey,
                'text'               => '[IG Comment] ' . $text,
                'lara_reply'         => $cPlan['private_dm'],
                'lang'               => $cPlan['lang'],
                'intent'             => $cPlan['intent'],
                'ts'                 => gmdate('c'),
            ];
            $crmWebhookPosts[] = [
                'type'           => 'lead',
                'event_id'       => $cKey,
                'name'           => $fromUser !== '' ? $fromUser : 'IG Commenter',
                'interest'       => mb_substr($text, 0, 180, 'UTF-8'),
                'lang'           => $cPlan['lang'],
                'channel_source' => 'Instagram Comment',
            ];
            $replied++;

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

@file_put_contents($seenFile, json_encode($seen, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
if ($lockFp !== false) {
    @flock($lockFp, LOCK_UN);
    @fclose($lockFp);
}

// Flush queued Meta DMs into Unified Omnichannel CRM & Google Lead Sheet AFTER releasing the file lock
if ($crmDmQueue !== []) {
    try {
        require_once dirname(__DIR__) . '/includes/erp_db.php';
        require_once dirname(__DIR__) . '/includes/omnichannel_crm.php';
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

    if (defined('CRM_WEBHOOK_URL') && CRM_WEBHOOK_URL !== '' && function_exists('curl_init')) {
        foreach ($crmDmQueue as $dmEv) {
            if (($dmEv['kind'] ?? '') !== 'inbound') {
                continue;
            }
            $chName = (string) ($dmEv['channel'] ?? 'meta_dm');
            $extId  = (string) ($dmEv['external_sender_id'] ?? '');
            $midKey = (string) ($dmEv['mid'] ?? '');
            $evId   = 'dm_' . substr(sha1($chName . '|' . ($midKey !== '' ? $midKey : ($extId . '|' . ($dmEv['ts'] ?? '')))), 0, 12);
            $gName  = trim((string) ($dmEv['guest_name'] ?? '')) ?: ('Meta Guest ' . substr($extId, -4));
            $dmBody = json_encode([
                'type'                => 'lead',
                'received_at'         => (string) ($dmEv['ts'] ?? gmdate('c')),
                'event_id'            => $evId,
                'form'                => $chName,
                'lang'                => (string) ($dmEv['lang'] ?? 'en'),
                'name'                => $gName,
                'phone'               => ($chName === 'whatsapp_cloud' ? $extId : ''),
                'email'               => '',
                'interest'            => mb_substr((string) ($dmEv['text'] ?? ''), 0, 140, 'UTF-8'),
                'people'              => 1,
                'estimated_total_eur' => 0,
                'utm_source'          => $chName,
                'utm_medium'          => 'dm_inbox',
                'utm_campaign'        => 'lara_omnichannel',
                'channel_source'      => strtoupper($chName),
                'first_channel'       => strtoupper($chName),
                'journey_path'        => strtoupper($chName) . ' -> Lara Inbox',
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

header('Content-Type: application/json; charset=utf-8');
http_response_code(200);
echo json_encode(['ok' => true, 'replied' => $replied]);
