<?php
/**
 * GET & POST /handlers/ny2027_engage.php
 * New Year 2027 Celebration & Campaign Engagement Handler:
 *   - GET ?action=poll_stats (stateless, SC_NO_SESSION): live resolution poll counts.
 *   - POST action=poll_vote | challenge_submit | vip_followup:
 *     CSRF + Origin + honeypot + per-action rate-limit bucket, atomic flock poll counter,
 *     formula-safe CSV (`ny2027_leads.csv` + `leads.csv`), Cloud ERP ingestion + `lara.care`
 *     notification, reservation email (`reservation@` + Stage 1 CC), CRM webhook, Meta CAPI.
 */
declare(strict_types=1);

$scReqMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($scReqMethod === 'GET' || $scReqMethod === 'HEAD') {
    define('SC_NO_SESSION', true);
} elseif ($scReqMethod === 'POST') {
    $_SERVER['HTTP_ACCEPT'] = 'application/json';
    $ct = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? ''));
    $rawBody = (string) @file_get_contents('php://input', false, null, 0, 65537);
    if (strlen($rawBody) > 65536) {
        http_response_code(413);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode(['ok' => false, 'error' => 'payload_too_large', 'message' => 'Request body exceeds 64KB limit.']);
        exit;
    }
    $trimmedBody = ltrim($rawBody);
    if ($trimmedBody !== '' && (str_contains($ct, 'application/json') || (empty($_POST) && str_starts_with($trimmedBody, '{')))) {
        $decoded = json_decode($trimmedBody, true);
        if (is_array($decoded)) {
            foreach ($decoded as $k => $v) {
                if (!is_string($k) || $k === '') {
                    continue;
                }
                if (is_bool($v)) {
                    $_POST[$k] = $v ? '1' : '0';
                } elseif (is_int($v) || is_float($v) || is_string($v)) {
                    $_POST[$k] = (string) $v;
                }
            }
        }
    }
    if (empty($_POST['csrf_token']) && isset($_SERVER['HTTP_X_CSRF_TOKEN']) && is_string($_SERVER['HTTP_X_CSRF_TOKEN'])) {
        $hdrTok = trim($_SERVER['HTTP_X_CSRF_TOKEN']);
        if ($hdrTok !== '') {
            $_POST['csrf_token'] = $hdrTok;
        }
    }
}

require_once dirname(__DIR__) . '/includes/lead_lib.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

const NY2027_ALLOWED_ACTIONS = ['poll_vote', 'challenge_submit', 'vip_followup'];
const NY2027_ALLOWED_GOALS = ['first_breath', 'zero_to_30m', 'tiran_wrecks', 'family_yacht'];

/**
 * Atomically read or increment the 2027 Dive Resolution Poll counters under flock(LOCK_EX).
 *
 * @return array{counts:array<string,int>,total:int}
 */
function sc_ny2027_poll_counts(?string $incrementGoal = null): array
{
    $defaults = [
        'first_breath' => 0,
        'zero_to_30m'  => 0,
        'tiran_wrecks' => 0,
        'family_yacht' => 0,
    ];
    $dir = defined('LEADS_STORAGE_DIR') ? rtrim(LEADS_STORAGE_DIR, '/') : (dirname(__DIR__) . '/storage');
    $path = $dir . '/ny2027_poll_counts.json';

    if ($incrementGoal === null) {
        if (!is_file($path)) {
            return ['counts' => $defaults, 'total' => 0];
        }
        $fh = @fopen($path, 'rb');
        if ($fh === false) {
            return ['counts' => $defaults, 'total' => 0];
        }
        flock($fh, LOCK_SH);
        $raw = (string) stream_get_contents($fh);
        flock($fh, LOCK_UN);
        fclose($fh);
        $dec = $raw !== '' ? json_decode($raw, true) : null;
        $counts = $defaults;
        if (is_array($dec)) {
            foreach ($defaults as $gk => $dv) {
                $counts[$gk] = max(0, (int) ($dec[$gk] ?? 0));
            }
        }
        return ['counts' => $counts, 'total' => array_sum($counts)];
    }

    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    $fh = @fopen($path, 'c+');
    if ($fh === false) {
        return ['counts' => $defaults, 'total' => 0];
    }
    flock($fh, LOCK_EX);
    $raw = (string) stream_get_contents($fh);
    $dec = $raw !== '' ? json_decode($raw, true) : null;
    $counts = $defaults;
    if (is_array($dec)) {
        foreach ($defaults as $gk => $dv) {
            $counts[$gk] = max(0, (int) ($dec[$gk] ?? 0));
        }
    }
    if (in_array($incrementGoal, NY2027_ALLOWED_GOALS, true)) {
        $counts[$incrementGoal] = (int) ($counts[$incrementGoal] ?? 0) + 1;
        ftruncate($fh, 0);
        rewind($fh);
        fwrite($fh, (string) json_encode($counts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        fflush($fh);
    }
    flock($fh, LOCK_UN);
    fclose($fh);

    return ['counts' => $counts, 'total' => array_sum($counts)];
}

function sc_ny2027_localized_message(string $action, string $goalId, string $lang): string
{
    $resEmail = defined('LARA_RESERVATION_EMAIL') ? LARA_RESERVATION_EMAIL : 'info@seacollegediveclub.com';
    $messages = [
        'en' => [
            'poll_vote'        => 'Vote counted! Happy New Year 2027 from Lara & the Sea College Dive Club crew in Sharm El Sheikh.',
            'challenge_submit' => 'Your #SeaCollege2027 dive goal is registered! Lara & our PADI team look forward to welcoming you to the Red Sea.',
            'vip_followup'     => "Welcome to our VIP 2027 priority list! Lara has received your inquiry at {$resEmail} and will reply shortly.",
        ],
        'ar' => [
            'poll_vote'        => 'تم تسجيل تصويتك! عام جديد سعيد 2027 من لارا وفريق سي كوليدج دايف كلوب بشرم الشيخ.',
            'challenge_submit' => 'تم تسجيل هدفك في تحدي #SeaCollege2027 بنجاح! يسعد لارا وفريق بادي باستقبالك في البحر الأحمر.',
            'vip_followup'     => "أهلاً بك في قائمة أولوية VIP لعام 2027! استلمت لارا طلبك على {$resEmail} وستتواصل معك قريباً.",
        ],
        'ru' => [
            'poll_vote'        => 'Голос учтён! С Новым 2027 годом от Лары и команды Sea College Dive Club в Шарм-эль-Шейхе.',
            'challenge_submit' => 'Ваша цель на 2027 год (#SeaCollege2027) сохранена! Лара и наши инструкторы PADI ждут вас на Красном море.',
            'vip_followup'     => "Вы в VIP-списке 2027! Лара получила вашу заявку на {$resEmail} и скоро свяжется с вами.",
        ],
        'it' => [
            'poll_vote'        => 'Voto registrato! Buon Anno 2027 da Lara e dal team Sea College Dive Club a Sharm El Sheikh.',
            'challenge_submit' => 'Obiettivo #SeaCollege2027 salvato! Lara e i nostri istruttori PADI ti aspettano nel Mar Rosso.',
            'vip_followup'     => "Sei nella lista VIP 2027! Lara ha ricevuto la tua richiesta su {$resEmail} e ti risponderà a breve.",
        ],
        'pl' => [
            'poll_vote'        => 'Głos zapisany! Szczęśliwego Nowego Roku 2027 od Lary i ekipy Sea College Dive Club w Sharm El Sheikh.',
            'challenge_submit' => 'Twój cel #SeaCollege2027 został zapisany! Lara i nasi instruktorzy PADI czekają nad Morzem Czerwonym.',
            'vip_followup'     => "Witamy na liście VIP 2027! Lara otrzymała zgłoszenie na {$resEmail} i wkrótce odpisze.",
        ],
        'de' => [
            'poll_vote'        => 'Stimme gezählt! Frohes Neues Jahr 2027 von Lara & dem Sea College Dive Club Team in Sharm El Sheikh.',
            'challenge_submit' => 'Dein #SeaCollege2027 Tauchziel ist gespeichert! Lara und unser PADI-Team freuen sich auf dich am Roten Meer.',
            'vip_followup'     => "Willkommen auf der VIP-Liste 2027! Lara hat deine Anfrage unter {$resEmail} erhalten.",
        ],
        'fr' => [
            'poll_vote'        => 'Vote enregistré ! Bonne année 2027 de la part de Lara et de l’équipe Sea College Dive Club à Charm el-Cheikh.',
            'challenge_submit' => 'Votre objectif #SeaCollege2027 est enregistré ! Lara et nos moniteurs PADI vous attendent en mer Rouge.',
            'vip_followup'     => "Bienvenue sur la liste VIP 2027 ! Lara a reçu votre demande sur {$resEmail} et vous répondra vite.",
        ],
        'zh' => [
            'poll_vote'        => '投票已记录！Sea College Dive Club 团队与客服 Lara 祝您 2027 新年快乐，红海见！',
            'challenge_submit' => '您的 #SeaCollege2027 潜水心愿已保存！Lara 与我们的 PADI 教练团队期待在沙姆沙伊赫迎接您。',
            'vip_followup'     => "欢迎加入 2027 VIP 优先通道！Lara 已通过 {$resEmail} 收到您的需求，将尽快回复。",
        ],
    ];
    $dict = $messages[$lang] ?? $messages['en'];
    return $dict[$action] ?? $messages['en']['poll_vote'];
}

if ($scReqMethod === 'GET' || $scReqMethod === 'HEAD') {
    $getAction = array_key_exists('action', $_GET) ? clean_line($_GET['action'], 32) : 'poll_stats';
    if ($getAction !== 'poll_stats') {
        http_response_code(400);
        echo json_encode([
            'ok'      => false,
            'error'   => 'invalid_action',
            'message' => 'Unknown action.',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    $poll = sc_ny2027_poll_counts(null);
    echo json_encode([
        'ok'     => true,
        'counts' => $poll['counts'],
        'total'  => $poll['total'],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($scReqMethod !== 'POST') {
    http_response_code(405);
    header('Allow: GET, HEAD, POST');
    echo json_encode([
        'ok'      => false,
        'error'   => 'method_not_allowed',
        'message' => 'Method Not Allowed.',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/* 1) Same-origin Host/Origin/Referer + CSRF check FIRST -> 403 JSON {"ok":false,"error":"csrf"} */
if (!sc_has_valid_post_origin_and_host()) {
    http_response_code(403);
    echo json_encode([
        'ok'      => false,
        'error'   => 'csrf',
        'message' => t('form_error_csrf'),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
$csrfToken = is_scalar($_POST['csrf_token'] ?? null) ? (string) $_POST['csrf_token'] : null;
if (!csrf_verify($csrfToken)) {
    http_response_code(403);
    echo json_encode([
        'ok'      => false,
        'error'   => 'csrf',
        'message' => t('form_error_csrf'),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/* 2) Honeypot: return 200 {"ok":true,"action":"ignored",...} with ZERO writes */
if (!empty($_POST['website'])) {
    $poll = sc_ny2027_poll_counts(null);
    echo json_encode([
        'ok'     => true,
        'action' => 'ignored',
        'counts' => $poll['counts'],
        'total'  => $poll['total'],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/* 3) Validate action FIRST -> 400 JSON {"ok":false,"error":"invalid_action"} */
$action = clean_line($_POST['action'] ?? '', 32);
if (!in_array($action, NY2027_ALLOWED_ACTIONS, true)) {
    http_response_code(400);
    echo json_encode([
        'ok'      => false,
        'error'   => 'invalid_action',
        'message' => t('form_error_validation'),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/* 4) Per-action rate-limit bucket (never triggers cross-action 429) */
$bucket = 'ny2027_' . $action;
require_post_and_csrf($bucket);

/* 5) Validate goal_id & optional/required fields */
$goalId = clean_line($_POST['goal_id'] ?? '', 32);
if ($goalId !== '' && !in_array($goalId, NY2027_ALLOWED_GOALS, true)) {
    http_response_code(422);
    echo json_encode([
        'ok'      => false,
        'error'   => 'invalid_goal',
        'message' => t('form_error_validation'),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
if (in_array($action, ['poll_vote', 'challenge_submit'], true) && $goalId === '') {
    http_response_code(422);
    echo json_encode([
        'ok'      => false,
        'error'   => 'invalid_goal',
        'message' => t('form_error_validation'),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$name             = clean_line($_POST['name'] ?? '', 100);
$country          = clean_line($_POST['country'] ?? '', 80);
$email            = clean_line($_POST['email'] ?? '', 160);
$phone            = clean_line($_POST['phone'] ?? '', 30);
$whatsapp         = clean_line($_POST['whatsapp'] ?? '', 30);
$diveGoalNote     = clean($_POST['dive_goal_note'] ?? '', 1000);
$returningDiver   = in_array(strtolower(clean_line($_POST['returning_diver'] ?? '0', 10)), ['1', 'true', 'yes', 'on'], true) ? '1' : '0';
$lastDiveMonths   = clean_line($_POST['last_dive_months'] ?? '', 24);
$preferredMonth   = clean_line($_POST['preferred_month'] ?? '', 32);
$consentMarketing = in_array(strtolower(clean_line($_POST['consent_marketing'] ?? '0', 10)), ['1', 'true', 'yes', 'on'], true) ? '1' : '0';

$errors = [];
if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors['email'] = t('form_error_validation');
}
$phoneValid = ($phone !== '' && (bool) preg_match('/^\+?[0-9 ()\-]{6,24}$/', $phone));
$waValid    = ($whatsapp !== '' && (bool) preg_match('/^\+?[0-9 ()\-]{6,24}$/', $whatsapp));
if ($phone !== '' && !$phoneValid) {
    $errors['phone'] = t('form_error_validation');
}
if ($whatsapp !== '' && !$waValid) {
    $errors['whatsapp'] = t('form_error_validation');
}
if ($action === 'vip_followup') {
    if (mb_strlen($name, 'UTF-8') < 2) {
        $errors['name'] = t('form_required');
    }
    if ($email === '' && !$phoneValid && !$waValid) {
        $errors['contact'] = t('form_required');
    }
}

if ($errors !== []) {
    http_response_code(422);
    echo json_encode([
        'ok'      => false,
        'error'   => 'validation',
        'errors'  => $errors,
        'message' => t('form_error_validation'),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (sc_ip_rate_limit_exceeded(RATE_LIMIT_SECONDS, 25, $bucket, true)) {
    http_response_code(429);
    echo json_encode([
        'ok'      => false,
        'message' => t('form_error_rate'),
        'status'  => 429,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
if (session_status() === PHP_SESSION_ACTIVE) {
    $_SESSION['last_submit_' . $bucket] = time();
}

/* 6) Atomically increment poll count on poll_vote or (challenge_submit with valid goal_id) */
$shouldInc = ($action === 'poll_vote') || ($action === 'challenge_submit' && $goalId !== '');
$poll = sc_ny2027_poll_counts($shouldInc ? $goalId : null);

$goalLabels = [
    'first_breath' => 'First Breath Underwater (Try Scuba / Intro)',
    'zero_to_30m'  => '0 to 30m PADI Open Water / Advanced Goal',
    'tiran_wrecks' => 'Straits of Tiran / SS Thistlegorm Wreck',
    'family_yacht' => 'Family / Couples Yacht & White Island',
];
$goalLabel = $goalLabels[$goalId] ?? 'New Year 2027 VIP Concierge Follow-Up';
$waTopic = 'NY2027: ' . $goalLabel . ($preferredMonth !== '' ? (' (' . $preferredMonth . ')') : '');
$laraWaUrl = lara_whatsapp_link($waTopic, 'ny2027_' . $action);
$sayedBackupWaUrl = (function_exists('sc_is_dual_stage') && sc_is_dual_stage())
    ? sayed_whatsapp_link($waTopic, 'ny2027_' . $action . '_sayed')
    : '';
$resEmail = defined('LARA_RESERVATION_EMAIL') ? LARA_RESERVATION_EMAIL : 'info@seacollegediveclub.com';

/* 7) Lead storage, ERP ingestion, Lara notification, Reservation email, CRM webhook & Meta CAPI */
$eventId = '';
$hasChallengeDetail = ($name !== '' || $email !== '' || $phone !== '' || $whatsapp !== '' || $diveGoalNote !== '' || $country !== '');
$shouldPersistLead = ($action === 'vip_followup') || ($action === 'challenge_submit' && $hasChallengeDetail);

if ($shouldPersistLead) {
    $eventId = 'ny27_' . bin2hex(random_bytes(8));
    $attr = collect_attribution_from_post();
    $sellerInfo = [
        'seller'          => (string) ($attr['seller'] ?? ''),
        'seller_username' => (string) ($attr['seller_username'] ?? ''),
        'sales_rep'       => (string) ($attr['sales_rep'] ?? ''),
        'seller_branch'   => (string) ($attr['seller_branch'] ?? ''),
    ];
    $repRaw = (string) ($attr['rep'] ?? '');
    $attrBase = $attr;
    $fbcVal = (string) ($attrBase['fbc'] ?? '');
    $fbpVal = (string) ($attrBase['fbp'] ?? '');
    unset(
        $attrBase['fbc'],
        $attrBase['fbp'],
        $attrBase['seller'],
        $attrBase['rep'],
        $attrBase['seller_username'],
        $attrBase['sales_rep'],
        $attrBase['seller_branch']
    );

    $contactPhone = $whatsapp !== '' ? $whatsapp : $phone;
    $guestName = $name !== '' ? $name : ('NY2027 Challenger' . ($country !== '' ? (' (' . $country . ')') : ''));
    $interestSummary = 'NY2027: ' . $goalLabel . ($preferredMonth !== '' ? (' · ' . $preferredMonth) : '');
    $noteParts = array_filter([
        $diveGoalNote !== '' ? $diveGoalNote : '',
        $goalId !== '' ? ('Goal ID: ' . $goalId) : '',
        $country !== '' ? ('Country: ' . $country) : '',
        $returningDiver === '1' ? ('Returning Diver: Yes' . ($lastDiveMonths !== '' ? (' (last dive: ' . $lastDiveMonths . ')') : '')) : '',
        $preferredMonth !== '' ? ('Preferred Month: ' . $preferredMonth) : '',
        '#SeaCollege2027',
    ]);
    $fullNote = implode(' | ', $noteParts);
    $nowIso = gmdate('c');
    $ipHash = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . date('Y-m'));
    $uaStr = clean_line($_SERVER['HTTP_USER_AGENT'] ?? '', 250);

    $nyRow = [
        'received_at'       => $nowIso,
        'event_id'          => $eventId,
        'action'            => $action,
        'lang'              => LANG,
        'goal_id'           => $goalId,
        'name'              => $guestName,
        'country'           => $country,
        'email'             => $email,
        'phone'             => $phone,
        'whatsapp'          => $whatsapp,
        'dive_goal_note'    => $diveGoalNote,
        'returning_diver'   => $returningDiver,
        'last_dive_months'  => $lastDiveMonths,
        'preferred_month'   => $preferredMonth,
        'consent_marketing' => $consentMarketing,
        'utm_source'        => (string) ($attrBase['utm_source'] ?? ''),
        'utm_medium'        => (string) ($attrBase['utm_medium'] ?? ''),
        'utm_campaign'      => (string) ($attrBase['utm_campaign'] ?? ''),
        'gclid'             => (string) ($attrBase['gclid'] ?? ''),
        'fbclid'            => (string) ($attrBase['fbclid'] ?? ''),
        'seller'            => $sellerInfo['seller'],
        'seller_username'   => $sellerInfo['seller_username'],
        'sales_rep'         => $sellerInfo['sales_rep'],
        'seller_branch'     => $sellerInfo['seller_branch'],
        'ip_hash'           => $ipHash,
    ];
    store_csv('ny2027_leads.csv', $nyRow);

    /* Exact key order matching handlers/lead_capture.php:108-137 */
    $lead = [
        'received_at' => $nowIso,
        'event_id' => $eventId,
        'form' => 'ny2027_' . $action,
        'lang' => LANG,
        'name' => $guestName,
        'phone' => $contactPhone,
        'email' => $email,
        'interest' => $interestSummary,
        'people' => 1,
        'date' => '',
        'hotel' => '',
        'level' => '',
        'message' => $fullNote,
        'cart' => [],
        'estimated_total_eur' => 0.0,
        'marketing_opt_in' => $consentMarketing === '1' ? 'yes' : 'no',
        'consent_state' => consent_state(),
    ] + $attrBase + [
        'ip_hash' => $ipHash,
        'user_agent' => $uaStr,
        'fbc' => $fbcVal,
        'fbp' => $fbpVal,
        'estimated_eur' => 0.0,
        'seller' => $sellerInfo['seller'],
        'rep' => $repRaw,
        'seller_username' => $sellerInfo['seller_username'],
        'sales_rep' => $sellerInfo['sales_rep'],
        'seller_branch' => $sellerInfo['seller_branch'],
    ];
    store_csv('leads.csv', $lead);

    require_once dirname(__DIR__) . '/includes/erp_db.php';
    sc_erp_ingest_website_lead($lead);
    if (function_exists('sc_erp_pdo') && function_exists('sc_erp_push_notification')) {
        try {
            $erpPdo = sc_erp_pdo();
            if ($erpPdo) {
                $notifType = 'NY2027_' . strtoupper($action);
                sc_erp_push_notification(
                    $erpPdo,
                    'lara.care',
                    $notifType,
                    $eventId,
                    '🎆 New NY2027 ' . ($action === 'vip_followup' ? 'VIP Inquiry' : 'Challenge Entry') . ': ' . $guestName,
                    '🎆 طلب عام جديد 2027 (' . ($action === 'vip_followup' ? 'VIP' : 'تحدي') . '): ' . $guestName,
                    "{$guestName}" . ($contactPhone !== '' ? " ({$contactPhone}" . ($email !== '' ? " · {$email}" : '') . ")" : ($email !== '' ? " ({$email})" : '')) . " — {$interestSummary}. {$fullNote}",
                    "{$guestName}" . ($contactPhone !== '' ? " ({$contactPhone}" . ($email !== '' ? " · {$email}" : '') . ")" : ($email !== '' ? " ({$email})" : '')) . " — {$interestSummary}. {$fullNote}"
                );
            }
        } catch (\Throwable $e) {
            // Non-fatal
        }
    }

    $mailLines = [
        'event_id      : ' . $eventId,
        'form_id       : ny2027_' . $action,
        'lang          : ' . LANG,
        'goal_id       : ' . $goalId,
        'name          : ' . $guestName,
        'country       : ' . $country,
        'phone         : ' . $contactPhone,
        'email         : ' . $email,
        'returning     : ' . ($returningDiver === '1' ? 'yes' : 'no') . ($lastDiveMonths !== '' ? " ({$lastDiveMonths}m)" : ''),
        'preferred_mo  : ' . $preferredMonth,
        'note          : ' . $diveGoalNote,
    ];
    if ($sellerInfo['sales_rep'] !== '' || $sellerInfo['seller'] !== '') {
        $mailLines[] = 'seller        : ' . ($sellerInfo['sales_rep'] ?: $sellerInfo['seller']) . ' (' . $sellerInfo['seller_branch'] . ')';
    }
    sc_send_reservation_notification(
        'NY2027 ' . $action . ' — ' . $guestName . ' (' . ($goalId ?: 'vip') . ')',
        implode("\n", $mailLines),
        $email
    );

    if (CRM_WEBHOOK_URL !== '') {
        $chSummary = sc_resolve_channel_summary($attr);
        post_json(
            CRM_WEBHOOK_URL,
            [
                'type'             => 'lead',
                'form_id'          => 'ny2027_' . $action,
                'ny2027_goal'      => $goalId,
                'country'          => $country,
                'returning_diver'  => $returningDiver,
                'last_dive_months' => $lastDiveMonths,
                'preferred_month'  => $preferredMonth,
                'dive_goal_note'   => $diveGoalNote,
                'estimated_eur'    => 0.0,
            ] + $lead + $chSummary
        );
    }

    meta_capi_event('Lead', $eventId, [
        'email'      => $email,
        'phone'      => $contactPhone,
        'first_name' => explode(' ', $guestName)[0] ?? '',
        'fbclid'     => $attr['fbclid'] ?? '',
        'fbc'        => $fbcVal,
        'fbp'        => $fbpVal,
    ], [
        'currency'     => 'EUR',
        'value'        => 0.0,
        'content_name' => 'ny2027_' . $action,
    ]);
}

/* 8) Return 200 JSON response */
echo json_encode([
    'ok'                  => true,
    'action'              => $action,
    'goal_id'             => $goalId,
    'event_id'            => $eventId,
    'counts'              => $poll['counts'],
    'total'               => $poll['total'],
    'message'             => sc_ny2027_localized_message($action, $goalId, LANG),
    'lara_wa_url'         => $laraWaUrl,
    'sayed_backup_wa_url' => $sayedBackupWaUrl,
    'reservation_email'   => $resEmail,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
