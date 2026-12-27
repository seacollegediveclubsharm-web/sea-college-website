<?php
/**
 * Lara — Meta Inbox & Unanswered Thread Backlog Manager (Facebook Messenger, Instagram DMs, Comments & WABA).
 *
 * Uses Dual-Token In-Memory Page Token Exchange strictly via `Authorization: Bearer <token>`:
 *   - `META_ACCESS_TOKEN` -> `PageToken_A` (`MANAGE_LEADS, MESSAGING`) for IG/FB DMs & Official WABA Cloud API.
 *   - `META_PAGE_ACCESS_TOKEN` -> `PageToken_B` (`MODERATE, CREATE_CONTENT`) for FB Feed Comments & IG Media Comments.
 *
 * Commands (CLI only):
 *   php docs/lara_meta_inbox.php status
 *   php docs/lara_meta_inbox.php whatsapp-status
 *   php docs/lara_meta_inbox.php conversations [messenger|instagram]
 *   php docs/lara_meta_inbox.php thread <conversation_id>
 *   php docs/lara_meta_inbox.php comments
 *   php docs/lara_meta_inbox.php sweep-unanswered [--send]
 *   php docs/lara_meta_inbox.php subscribe-webhooks
 *   php docs/lara_meta_inbox.php simulate "<sample_guest_message>"
 *   php docs/lara_meta_inbox.php reply-message <ig_or_psid_recipient_id> "<message_text>"
 *   php docs/lara_meta_inbox.php reply-comment <comment_id> "<reply_text>"
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden: CLI only.');
}

require_once dirname(__DIR__) . '/config/site_config.php';
require_once dirname(__DIR__) . '/includes/lara_concierge_brain.php';

$cmd = strtolower(trim((string) ($argv[1] ?? 'status')));

if ($cmd === 'simulate') {
    $sample = trim((string) ($argv[2] ?? 'Hello, how much for diving tomorrow?'));
    $plan = lara_generate_reply($sample, 'messenger', 'Guest');
    $cleanReply = $plan['reply'] !== ''
        ? lara_enforce_operational_guardrails((string) $plan['reply'], $sample, (string) ($plan['lang'] ?? 'en'))
        : '';
    echo "=== Lara Concierge Simulation ===\n";
    echo "Input        : {$sample}\n";
    echo "Should Reply : " . (!empty($plan['should_reply']) ? 'YES' : 'NO (SILENT — vendor/staff/closing/unrelated)') . "\n";
    echo "Lang         : {$plan['lang']} | Intent: {$plan['intent']} | Urgent: " . (!empty($plan['urgent_human']) ? 'YES' : 'NO') . "\n";
    echo "---------------------------------\n";
    echo ($cleanReply !== '' ? $cleanReply : '[No auto-reply sent]') . "\n";
    exit(0);
}

/**
 * Call Meta Graph API strictly via `Authorization: Bearer <token>` HTTP header (never printing tokens).
 *
 * @return array{status:int, data:array<string,mixed>}
 */
function lara_graph(string $method, string $path, array $params, string $token, bool $jsonBody = false): array
{
    if ($token === '') {
        return ['status' => 0, 'data' => ['error' => ['message' => 'missing_token']]];
    }
    $baseGraph = rtrim((string) sc_env('META_GRAPH_BASE_URL', 'https://graph.facebook.com'), '/');
    $url = $baseGraph . '/' . META_GRAPH_VERSION . '/' . ltrim($path, '/');
    $ch = curl_init();
    $headers = ['Authorization: Bearer ' . $token];
    if (strtoupper($method) === 'GET') {
        if (!empty($params)) {
            $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($params);
        }
    } elseif ($jsonBody) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, strtoupper($method));
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    } else {
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, strtoupper($method));
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
    }
    curl_setopt_array($ch, [
        CURLOPT_URL            => $url,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 35,
    ]);
    $raw = (string) curl_exec($ch);
    $err = curl_error($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $decoded = json_decode($raw, true);
    $data = is_array($decoded) ? $decoded : ['http_status' => $code];
    if ($code === 0 && $err !== '') {
        $data['error'] = ['message' => 'cURL timeout/network error'];
    }
    return [
        'status' => $code,
        'data'   => $data,
    ];
}

$rawA = META_ACCESS_TOKEN;
$rawB = (defined('META_PAGE_ACCESS_TOKEN') && META_PAGE_ACCESS_TOKEN !== '') ? META_PAGE_ACCESS_TOKEN : META_ACCESS_TOKEN;

if ($rawA === '' && $rawB === '') {
    echo "META_ACCESS_TOKEN is empty (configure in config/secrets.php).\n";
    exit(1);
}

$exchangeInMemory = static function (string $rawTok): array {
    if ($rawTok === '') {
        return ['status' => 0, 'token' => '', 'data' => []];
    }
    $pg = lara_graph('GET', META_PAGE_ID, [
        'fields' => 'id,name,access_token,tasks,instagram_business_account{id,username}',
    ], $rawTok);
    if ($pg['status'] === 200 && !empty($pg['data']['access_token'])) {
        return ['status' => 200, 'token' => (string) $pg['data']['access_token'], 'data' => $pg['data']];
    }
    $accs = lara_graph('GET', 'me/accounts', ['fields' => 'id,name,access_token,tasks,instagram_business_account{id,username}'], $rawTok);
    foreach (($accs['data']['data'] ?? []) as $acc) {
        if ((string) ($acc['id'] ?? '') === META_PAGE_ID && !empty($acc['access_token'])) {
            return ['status' => 200, 'token' => (string) $acc['access_token'], 'data' => $acc];
        }
    }
    return ['status' => $pg['status'], 'token' => '', 'data' => $pg['data']];
};

$exA = $exchangeInMemory($rawA);
$exB = ($rawB !== '' && $rawB !== $rawA) ? $exchangeInMemory($rawB) : $exchangeInMemory($rawB);

$pageTokenA = $exA['token'] !== '' ? $exA['token'] : $exB['token'];
$pageTokenB = $exB['token'] !== '' ? $exB['token'] : $pageTokenA;
$pgMeta     = !empty($exA['data']['name']) ? $exA['data'] : $exB['data'];
$pageName   = (string) ($pgMeta['name'] ?? 'sea college dive club');
$igId       = (string) ($pgMeta['instagram_business_account']['id'] ?? META_IG_ID);
$igHandle   = (string) ($pgMeta['instagram_business_account']['username'] ?? 'seacollege.diveclub');

if ($pageTokenA === '' && $pageTokenB === '') {
    $safeCode = (int) ($exA['status'] ?: $exB['status']);
    echo "Could not derive Page Access Token for Page " . META_PAGE_ID . " (HTTP {$safeCode}).\n";
    exit(0);
}

if ($cmd === 'status') {
    echo "=== Lara — Meta Inbox & Dual-Token Engagement Status ===\n";
    echo "Facebook Page : {$pageName} (ID: " . META_PAGE_ID . ")\n";
    echo "Instagram     : @" . ($igHandle ?: 'not-linked') . " (ID: " . ($igId ?: 'none') . ")\n";
    echo "Dual Tokens   : PageToken_A=" . ($exA['token'] !== '' ? 'READY' : 'FALLBACK') . " | PageToken_B=" . ($exB['token'] !== '' ? 'READY' : 'FALLBACK') . "\n";
    echo "WhatsApp WABA : " . META_WABA_ID . " | Phone ID: " . META_WABA_PHONE_ID . " (+" . WHATSAPP_NUMBER . ")\n";
    echo "WA Auto-Reply : General=" . (LARA_WHATSAPP_AUTOREPLY ? 'ON' : 'OFF (Coexistence Protected)') . " | CTWA Ads=" . ((defined('LARA_WHATSAPP_AD_AUTOREPLY') && LARA_WHATSAPP_AD_AUTOREPLY) ? 'ON' : 'OFF') . "\n";
    echo "AI Brain      : " . ((defined('GEMINI_API_KEY') && GEMINI_API_KEY !== '') ? 'Gemini Flash + Deterministic Guardrails' : 'Deterministic 9-Language Concierge + Guardrails') . "\n";
    echo "Webhook URL   : " . SITE_URL . "/webhooks/meta-inbox (v3-ads-ready)\n";

    $fbConv = lara_graph('GET', META_PAGE_ID . '/conversations', ['platform' => 'messenger', 'limit' => 3], $pageTokenA);
    $igConv = lara_graph('GET', META_PAGE_ID . '/conversations', ['platform' => 'instagram', 'limit' => 3], $pageTokenA);
    echo "Messenger API : HTTP {$fbConv['status']} " . ($fbConv['status'] === 200 ? ('OK (' . count($fbConv['data']['data'] ?? []) . ' recent threads)') : ($fbConv['data']['error']['message'] ?? '')) . "\n";
    echo "Instagram DM  : HTTP {$igConv['status']} " . ($igConv['status'] === 200 ? ('OK (' . count($igConv['data']['data'] ?? []) . ' recent threads)') : ($igConv['data']['error']['message'] ?? '')) . "\n";
    exit(0);
}

$ensureCliLaraSignature = static function (string $body): string {
    if ($body === '' || preg_match('/(?:—\s*Lara\b|\bLara\s*[—\-,]\s*Sea\s*College|\bLara\b.{0,45}\bSea\s*College\s*Dive\s*Club)/isu', $body)) {
        return $body;
    }
    return rtrim($body) . "\n— Lara, Sea College Dive Club";
};

if ($cmd === 'whatsapp-status') {
    $wabaRes  = lara_graph('GET', META_WABA_ID, ['fields' => 'id,name,currency,timezone_id,health_status'], $rawA ?: $pageTokenA);
    $phoneRes = lara_graph('GET', META_WABA_PHONE_ID, ['fields' => 'id,display_phone_number,verified_name,quality_rating,code_verification_status,name_status,is_on_biz_app,messaging_limit_tier,health_status'], $rawA ?: $pageTokenA);
    $subsRes  = lara_graph('GET', META_WABA_ID . '/subscribed_apps', [], $rawA ?: $pageTokenA);
    echo json_encode([
        'waba_id'       => META_WABA_ID,
        'waba_phone_id' => META_WABA_PHONE_ID,
        'waba_http'     => $wabaRes['status'],
        'waba'          => $wabaRes['data'],
        'phone_http'    => $phoneRes['status'],
        'phone'         => $phoneRes['data'],
        'subscribed'    => $subsRes['data'],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    exit(0);
}

if ($cmd === 'subscribe-webhooks') {
    echo "=== Subscribing Page, Instagram & WABA to Lara Real-Time Webhook (v3-ads-ready) ===\n";
    $desiredFields = ['messages', 'messaging_postbacks', 'feed', 'leadgen'];
    $pgSub = lara_graph('POST', META_PAGE_ID . '/subscribed_apps', [
        'subscribed_fields' => implode(',', $desiredFields),
    ], $pageTokenA);
    echo "Facebook Page (" . META_PAGE_ID . ") : HTTP {$pgSub['status']}\n";

    if ($pgSub['status'] !== 200) {
        $permitted = [];
        foreach ($desiredFields as $field) {
            $tryField = lara_graph('POST', META_PAGE_ID . '/subscribed_apps', ['subscribed_fields' => $field], $pageTokenA);
            if ($tryField['status'] === 200) {
                $permitted[] = $field;
            }
        }
        if ($permitted !== []) {
            $finalPgSub = lara_graph('POST', META_PAGE_ID . '/subscribed_apps', ['subscribed_fields' => implode(',', $permitted)], $pageTokenA);
            echo "Facebook Page (" . META_PAGE_ID . ") [permitted: " . implode(',', $permitted) . "] : HTTP {$finalPgSub['status']}\n";
        }
    }

    if ($igId !== '') {
        $igSub = lara_graph('POST', $igId . '/subscribed_apps', ['subscribed_fields' => 'messages,comments'], $pageTokenA);
        if ($igSub['status'] !== 200 && $rawA !== '') {
            $igSub = lara_graph('POST', $igId . '/subscribed_apps', ['subscribed_fields' => 'messages,comments'], $rawA);
        }
        echo "Instagram (" . $igId . ") : HTTP {$igSub['status']}\n";
    }

    // Never destructively DELETE WABA subscriptions when CTWA Ads or WA autoreply are active!
    $waAdOn = !defined('LARA_WHATSAPP_AD_AUTOREPLY') || LARA_WHATSAPP_AD_AUTOREPLY;
    if (META_WABA_ID !== '' && $rawA !== '' && (LARA_WHATSAPP_AUTOREPLY || $waAdOn)) {
        $waSub = lara_graph('POST', META_WABA_ID . '/subscribed_apps', [], $rawA);
        echo "WhatsApp WABA (" . META_WABA_ID . ") [ACTIVE] : HTTP {$waSub['status']}\n";
    }
    exit(0);
}

if ($cmd === 'sweep-unanswered') {
    $doSend = in_array('--send', $argv, true);
    echo "=== Lara — Scanning Messenger & Instagram DMs for Unanswered Guest Messages (" . ($doSend ? 'LIVE SEND MODE' : 'DRY-RUN PREVIEW') . ") ===\n";
    $totalUnanswered = 0;
    $totalSent = 0;

    foreach (['messenger', 'instagram'] as $platform) {
        $threads = [];
        $after = '';
        $blocked = false;
        for ($page = 0; $page < 5; $page++) {
            $params = [
                'platform' => $platform,
                'fields'   => 'id,updated_time,unread_count,participants,messages.limit(5){id,created_time,from,message}',
                'limit'    => 10,
            ];
            if ($after !== '') {
                $params['after'] = $after;
            }
            $res = lara_graph('GET', META_PAGE_ID . '/conversations', $params, $pageTokenA);
            if ($res['status'] !== 200) {
                if ($page === 0) {
                    echo "[{$platform}] Blocked (HTTP {$res['status']}): " . ($res['data']['error']['message'] ?? 'Missing permission') . "\n";
                    $blocked = true;
                }
                break;
            }
            $batch = $res['data']['data'] ?? [];
            foreach ($batch as $item) {
                $threads[] = $item;
            }
            $after = (string) ($res['data']['paging']['cursors']['after'] ?? '');
            if ($after === '' || count($batch) < 10) {
                break;
            }
        }

        if ($blocked) {
            continue;
        }
        echo "[{$platform}] Checked " . count($threads) . " conversation threads.\n";

        foreach ($threads as $th) {
            $msgs = $th['messages']['data'] ?? [];
            if (empty($msgs)) {
                continue;
            }
            $latest = $msgs[0];
            $fromId = (string) ($latest['from']['id'] ?? '');
            $fromName = (string) ($latest['from']['name'] ?? $latest['from']['username'] ?? '');
            if ($fromId === '' || $fromId === META_PAGE_ID || $fromId === $igId) {
                continue;
            }

            $guestChunks = [];
            foreach ($msgs as $m) {
                $mFromId = (string) ($m['from']['id'] ?? '');
                if ($mFromId === META_PAGE_ID || $mFromId === $igId) {
                    break;
                }
                $mTxt = trim((string) ($m['message'] ?? ''));
                if ($mTxt !== '') {
                    array_unshift($guestChunks, $mTxt);
                }
            }
            $guestText = !empty($guestChunks) ? implode(' ', $guestChunks) : '';
            if ($guestText === '' || lara_should_skip_message($guestText)) {
                continue;
            }
            $plan = lara_generate_reply($guestText, $platform, $fromName);
            if (empty($plan['should_reply']) || trim((string) ($plan['reply'] ?? '')) === '') {
                continue;
            }
            $replyTxt = $ensureCliLaraSignature(
                lara_enforce_operational_guardrails((string) $plan['reply'], $guestText, (string) ($plan['lang'] ?? 'en'))
            );

            $createdTs = strtotime((string) ($latest['created_time'] ?? '')) ?: 0;
            $ageSec = $createdTs > 0 ? max(0, time() - $createdTs) : 999999;
            $ageHours = round($ageSec / 3600, 1);
            if ($ageSec < 45) {
                continue; // 45s webhook grace window
            }

            $totalUnanswered++;
            echo "\n  -> Unanswered [{$platform}] Thread {$th['id']} | Guest: {$fromName} ({$fromId}) | Age: {$ageHours}h\n";
            echo "     Guest said : " . mb_substr($guestText, 0, 180, 'UTF-8') . "\n";
            echo "     Lara ({$plan['lang']}/{$plan['intent']}): " . str_replace("\n", " / ", mb_substr($replyTxt, 0, 180, 'UTF-8')) . "...\n";

            if ($doSend) {
                // Re-fetch thread tail immediately prior to POST
                $rechk = lara_graph('GET', (string) $th['id'], ['fields' => 'messages.limit(1){id,from,created_time}'], $pageTokenA);
                $reTop = $rechk['data']['messages']['data'][0] ?? $latest;
                if (in_array((string) ($reTop['from']['id'] ?? ''), [META_PAGE_ID, $igId], true)) {
                    continue;
                }
                if ($ageHours <= 24.0) {
                    $sendRes = lara_graph('POST', META_PAGE_ID . '/messages', [
                        'recipient'      => ['id' => $fromId],
                        'messaging_type' => 'RESPONSE',
                        'message'        => ['text' => $replyTxt],
                    ], $pageTokenA, true);
                } elseif ($ageHours <= 168.0) {
                    $sendRes = lara_graph('POST', META_PAGE_ID . '/messages', [
                        'recipient'      => ['id' => $fromId],
                        'messaging_type' => 'MESSAGE_TAG',
                        'tag'            => 'HUMAN_AGENT',
                        'message'        => ['text' => $replyTxt],
                    ], $pageTokenA, true);
                } else {
                    echo "     [SKIPPED AUTO-SEND] Older than Meta's 7-day API window ({$ageHours}h) — reply manually in Meta Business Suite Inbox.\n";
                    continue;
                }
                echo "     [SEND RESULT] HTTP {$sendRes['status']}\n";
                if ($sendRes['status'] === 200) {
                    $totalSent++;
                }
            }
        }
    }

    echo "\n=== Summary: {$totalUnanswered} unanswered thread(s) found | {$totalSent} replied automatically ===\n";
    exit(0);
}

if ($cmd === 'conversations') {
    $platform = strtolower(trim((string) ($argv[2] ?? 'messenger')));
    $res = lara_graph('GET', META_PAGE_ID . '/conversations', [
        'platform' => $platform,
        'fields'   => 'id,updated_time,unread_count,snippet,participants,messages.limit(3){id,created_time,from,message}',
        'limit'    => 25,
    ], $pageTokenA);
    echo json_encode($res['data'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
    exit($res['status'] === 200 ? 0 : 1);
}

if ($cmd === 'thread') {
    $threadId = trim((string) ($argv[2] ?? ''));
    if ($threadId === '') {
        exit("Usage: php docs/lara_meta_inbox.php thread <conversation_id>\n");
    }
    $res = lara_graph('GET', $threadId, [
        'fields' => 'id,updated_time,participants,messages.limit(25){id,created_time,from,message,attachments}',
    ], $pageTokenA);
    echo json_encode($res['data'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
    exit($res['status'] === 200 ? 0 : 1);
}

if ($cmd === 'comments') {
    echo "=== Recent Facebook Feed Comments (via PageToken_B MODERATE) ===\n";
    $fbFeed = lara_graph('GET', META_PAGE_ID . '/feed', [
        'fields' => 'id,message,created_time',
        'limit'  => 10,
    ], $pageTokenB);
    $fbSummary = [];
    foreach (($fbFeed['data']['data'] ?? []) as $post) {
        $pid = (string) ($post['id'] ?? '');
        if ($pid === '') {
            continue;
        }
        $cRes = lara_graph('GET', $pid . '/comments', [
            'filter' => 'stream',
            'limit'  => 50,
            'fields' => 'id,from,message,created_time,parent{id},comment_count',
        ], $pageTokenB);
        $fbSummary[] = [
            'post_id'  => $pid,
            'comments' => $cRes['data']['data'] ?? [],
        ];
    }
    echo json_encode(['http_status' => $fbFeed['status'], 'posts' => $fbSummary], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";

    if ($igId !== '') {
        echo "=== Recent Instagram Media Comments (via PageToken_B MODERATE) ===\n";
        $igMedia = lara_graph('GET', $igId . '/media', [
            'fields' => 'id,caption,timestamp,permalink,comments_count,comments.limit(20){id,username,from,text,timestamp,replies{id,username,text,timestamp}}',
            'limit'  => 15,
        ], $pageTokenB);
        echo json_encode($igMedia['data'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
    }
    exit(0);
}

if ($cmd === 'reply-message') {
    $recipientId = trim((string) ($argv[2] ?? ''));
    $text        = trim((string) ($argv[3] ?? ''));
    if ($recipientId === '' || $text === '') {
        exit("Usage: php docs/lara_meta_inbox.php reply-message <recipient_id> \"<text>\"\n");
    }
    $safeText = $ensureCliLaraSignature(lara_enforce_operational_guardrails($text, $text, lara_detect_language($text)));
    $res = lara_graph('POST', META_PAGE_ID . '/messages', [
        'recipient'      => ['id' => $recipientId],
        'messaging_type' => 'RESPONSE',
        'message'        => ['text' => $safeText],
    ], $pageTokenA, true);
    echo "HTTP {$res['status']} " . json_encode($res['data'], JSON_UNESCAPED_UNICODE) . "\n";
    exit($res['status'] === 200 ? 0 : 1);
}

if ($cmd === 'reply-whatsapp') {
    $rawTo = trim((string) ($argv[2] ?? ''));
    $toDigits = (string) preg_replace('/\D+/', '', $rawTo);
    if (str_starts_with($toDigits, '00')) {
        $toDigits = substr($toDigits, 2);
    }
    $text = trim((string) ($argv[3] ?? ''));
    if ($toDigits === '' || strlen($toDigits) < 8 || $text === '') {
        exit("Usage: php docs/lara_meta_inbox.php reply-whatsapp <e164_digits> \"<reply_text>\"\n");
    }
    $waTok = $rawA !== '' ? $rawA : $pageTokenA;
    $safeText = $ensureCliLaraSignature(lara_enforce_operational_guardrails($text, $text, lara_detect_language($text)));
    $res = lara_graph('POST', META_WABA_PHONE_ID . '/messages', [
        'messaging_product' => 'whatsapp',
        'recipient_type'    => 'individual',
        'to'                => $toDigits,
        'type'              => 'text',
        'text'              => ['preview_url' => true, 'body' => $safeText],
    ], $waTok, true);
    if ($res['status'] < 200 || $res['status'] >= 300) {
        $res = lara_graph('POST', META_WABA_PHONE_ID . '/messages', [
            'messaging_product' => 'whatsapp',
            'recipient_type'    => 'individual',
            'to'                => $toDigits,
            'type'              => 'text',
            'text'              => ['preview_url' => false, 'body' => $safeText],
        ], $waTok, true);
    }
    echo "HTTP {$res['status']} " . json_encode($res['data'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    exit(($res['status'] >= 200 && $res['status'] < 300) ? 0 : 1);
}

if ($cmd === 'reply-comment') {
    $commentId = trim((string) ($argv[2] ?? ''));
    $text      = trim((string) ($argv[3] ?? ''));
    if ($commentId === '' || $text === '') {
        exit("Usage: php docs/lara_meta_inbox.php reply-comment <comment_id> \"<text>\"\n");
    }
    $safeText = lara_enforce_operational_guardrails($text, $text, lara_detect_language($text));
    // FB comments contain '_' (<post>_<comment>) -> /{id}/comments; IG comments are numeric -> /{id}/replies
    $endpoint = str_contains($commentId, '_') ? ($commentId . '/comments') : ($commentId . '/replies');
    $res = lara_graph('POST', $endpoint, ['message' => $safeText], $pageTokenB, true);
    if ($res['status'] !== 200 && $pageTokenA !== '' && $pageTokenA !== $pageTokenB) {
        $resA = lara_graph('POST', $endpoint, ['message' => $safeText], $pageTokenA, true);
        if ($resA['status'] === 200) {
            $res = $resA;
        }
    }
    if ($res['status'] !== 200) {
        $alt = str_contains($commentId, '_') ? ($commentId . '/replies') : ($commentId . '/comments');
        $res = lara_graph('POST', $alt, ['message' => $safeText], $pageTokenB, true);
    }
    echo "HTTP {$res['status']} " . json_encode($res['data'], JSON_UNESCAPED_UNICODE) . "\n";
    exit($res['status'] === 200 ? 0 : 1);
}

echo "Unknown command '{$cmd}'. Use: status | whatsapp-status | conversations | thread | comments | sweep-unanswered | subscribe-webhooks | simulate | reply-message | reply-whatsapp | reply-comment\n";
exit(1);
