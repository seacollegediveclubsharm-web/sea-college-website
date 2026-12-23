<?php
/**
 * Sea College Dive Club — Role-Based Unified Omnichannel CRM & AI Agent REST Gateway
 * Route: `/api/omnichannel-crm` -> `handlers/omnichannel_crm_api.php`
 *
 * Serves all 9 AI Agents (`lara`, `hossam`, `ayman`, `karim`, `nadia`, `tarek`, `hadeer`, `video_director`, `sales_team`)
 * and authenticated ERP staff sessions with strict constant-time token verification (`hash_equals`),
 * CSRF protection on browser session mutations, horizontal `SALES_REP` isolation, PII minimization
 * for creative/technical roles, and immutable `ai_agent_api_audit` telemetry.
 */
declare(strict_types=1);

define('SC_NO_SESSION', true);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/csv_safety.php';
require_once dirname(__DIR__) . '/includes/erp_db.php';
require_once dirname(__DIR__) . '/includes/omnichannel_crm.php';

@header_remove('X-Powered-By');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('X-Robots-Tag: noindex, nofollow');

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if (!in_array($method, ['GET', 'POST'], true)) {
    http_response_code(405);
    header('Allow: GET, POST');
    echo json_encode(['ok' => false, 'error' => 'Method not allowed (use GET or POST)']);
    exit;
}

$rawBody = $method === 'POST' ? (string) file_get_contents('php://input') : '';
$rawIn   = [];
if ($rawBody !== '') {
    $dec = json_decode($rawBody, true);
    if (is_array($dec)) {
        $rawIn = $dec;
    }
}
if (!$rawIn && $method === 'POST' && !empty($_POST)) {
    $rawIn = $_POST;
}

$action = strtolower(trim((string) ($_GET['action'] ?? $rawIn['action'] ?? ($method === 'GET' ? 'health' : ''))));
if ($action === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Missing required action parameter']);
    exit;
}

$pdo = sc_erp_pdo();
if (!$pdo) {
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => 'Unified ERP SQLite database unavailable']);
    exit;
}

// Check if any API key is configured on this host (boolean only — never expose secret values!)
$anyRoleKeySet = false;
foreach (SC_CRM_AGENT_ROLES as $rCheck) {
    if (strlen(sc_secret('CRM_AGENT_KEY_' . strtoupper($rCheck), '')) >= 16) {
        $anyRoleKeySet = true;
        break;
    }
}
$tokenConfigured = (defined('CRM_API_SECRET') && strlen(CRM_API_SECRET) >= 16)
    || (defined('CRM_API_TOKEN_SHA256') && strlen(CRM_API_TOKEN_SHA256) === 64)
    || $anyRoleKeySet;

/* ---------------- 1. PUBLIC READ-ONLY HEALTH ENDPOINT ---------------- */
if ($method === 'GET' && $action === 'health') {
    $tables = array_flip(array_column($pdo->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(), 'name'));
    $schemaReady = isset($tables['website_leads_crm'], $tables['omnichannel_crm_threads'], $tables['omnichannel_crm_messages'], $tables['omnichannel_crm_events'], $tables['ai_agent_api_audit']);
    http_response_code(200);
    echo json_encode([
        'ok'               => true,
        'service'          => 'Sea College Unified Omnichannel CRM API',
        'version'          => 'v3.7',
        'endpoint'         => SITE_URL . '/api/omnichannel-crm',
        'schema_ready'     => $schemaReady,
        'supported_agents' => SC_CRM_AGENT_ROLES,
        'stages'           => SC_CRM_STAGES,
        'channels'         => SC_CRM_CHANNELS,
        'auth_methods'     => ['Bearer', 'X-SC-Agent-Key', 'ERP_Session_CSRF'],
        'token_configured' => $tokenConfigured,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/* ---------------- 2. STRICT AUTHENTICATION GATE ---------------- */
$authHeader = trim((string) (
    $_SERVER['HTTP_AUTHORIZATION']
    ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
    ?? (function_exists('getallheaders') ? (getallheaders()['Authorization'] ?? getallheaders()['authorization'] ?? '') : '')
));
$agentKeyHeader = trim((string) ($_SERVER['HTTP_X_SC_AGENT_KEY'] ?? ''));
$hasBearer      = stripos($authHeader, 'Bearer ') === 0;
$hasTokenHeader = ($agentKeyHeader !== '') || ($authHeader !== '');
$suppliedToken  = $agentKeyHeader !== ''
    ? $agentKeyHeader
    : ($hasBearer ? trim(substr($authHeader, 7)) : '');

$authMode      = '';
$agentRole     = '';
$actorId       = '';
$isMasterAdmin = false;
$scope         = [];

if ($hasTokenHeader) {
    if ($suppliedToken === '' || strlen($suppliedToken) < 16) {
        sc_crm_log_agent_audit($pdo, 'unknown', 'INVALID_TOKEN', 'rejected', $method, $action, 403, ['reason' => 'short_or_malformed_token']);
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Invalid API key or Bearer token']);
        exit;
    }

    // 2a) Check per-role locked keys first (`CRM_AGENT_KEY_<ROLE>`)
    $matchedLockedRole = '';
    foreach (SC_CRM_AGENT_ROLES as $candidateRole) {
        $roleSecret = sc_secret('CRM_AGENT_KEY_' . strtoupper($candidateRole), '');
        if (strlen($roleSecret) >= 16 && hash_equals($roleSecret, $suppliedToken)) {
            $matchedLockedRole = $candidateRole;
            break;
        }
    }

    $requestedRoleHeader = strtolower(trim((string) (
        $_SERVER['HTTP_X_SC_AGENT_ROLE']
        ?? $_GET['role']
        ?? $rawIn['agent_role']
        ?? $rawIn['role']
        ?? ''
    )));

    if ($matchedLockedRole !== '') {
        if ($requestedRoleHeader !== '' && $requestedRoleHeader !== $matchedLockedRole) {
            sc_crm_log_agent_audit($pdo, $matchedLockedRole, 'AGENT_KEY', 'agent:' . $matchedLockedRole, $method, $action, 403, ['reason' => 'role_escalation_blocked', 'requested' => $requestedRoleHeader]);
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Role-locked API key cannot impersonate role: ' . $requestedRoleHeader]);
            exit;
        }
        $authMode  = 'AGENT_KEY';
        $agentRole = $matchedLockedRole;
        $actorId   = 'agent:' . $matchedLockedRole;
    } else {
        // 2b) Check master secret (`CRM_API_SECRET` or `CRM_API_TOKEN_SHA256`)
        $masterMatched = false;
        if (defined('CRM_API_SECRET') && strlen(CRM_API_SECRET) >= 16 && hash_equals(CRM_API_SECRET, $suppliedToken)) {
            $masterMatched = true;
        } elseif (defined('CRM_API_TOKEN_SHA256') && strlen(CRM_API_TOKEN_SHA256) === 64 && hash_equals(strtolower(CRM_API_TOKEN_SHA256), hash('sha256', $suppliedToken))) {
            $masterMatched = true;
        }

        if (!$masterMatched) {
            sc_crm_log_agent_audit($pdo, 'unknown', 'INVALID_TOKEN', 'rejected', $method, $action, 403, ['reason' => 'token_mismatch']);
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Invalid API key or Bearer token']);
            exit;
        }

        $resolvedRole = $requestedRoleHeader !== '' ? $requestedRoleHeader : 'karim';
        if (!in_array($resolvedRole, SC_CRM_AGENT_ROLES, true)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Unsupported agent role: ' . $resolvedRole]);
            exit;
        }
        $authMode      = 'BEARER_SECRET';
        $agentRole     = $resolvedRole;
        $actorId       = 'bearer:' . $resolvedRole;
        $isMasterAdmin = in_array($resolvedRole, ['karim', 'tarek'], true);
    }
} elseif (!empty($_COOKIE['sc_sid'])) {
    // 2c) Authenticated ERP Staff Session Fallback (+ mandatory CSRF check on POST!)
    sc_ensure_session();
    $sessUser = strtolower(trim((string) ($_SESSION['sc_erp_user'] ?? '')));
    if ($sessUser === '') {
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => 'Authentication required']);
        exit;
    }

    $uSt = $pdo->prepare("SELECT * FROM users WHERE LOWER(username) = ? AND is_active = 1 AND role_code != 'GUEST_CUSTOMER' LIMIT 1");
    $uSt->execute([$sessUser]);
    $uRow = $uSt->fetch();
    if (!$uRow) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => 'Authentication required']);
        exit;
    }

    if ($method === 'POST') {
        $csrfTok = (string) ($rawIn['csrf_token'] ?? $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        if (!csrf_verify($csrfTok)) {
            sc_crm_log_agent_audit($pdo, 'sales_team', 'ERP_SESSION', (string) $uRow['username'], $method, $action, 419, ['reason' => 'csrf_failed']);
            http_response_code(419);
            echo json_encode(['ok' => false, 'error' => 'CSRF token missing or expired']);
            exit;
        }
    }

    $pSt = $pdo->prepare('SELECT perm_code FROM role_permissions WHERE role_code = ?');
    $pSt->execute([(string) $uRow['role_code']]);
    $uPerms = array_column($pSt->fetchAll(), 'perm_code');

    $hasCrmAccess = in_array('crm.manage_leads_ads', $uPerms, true)
        || in_array('bi.view_executive', $uPerms, true)
        || in_array('gl.view_all_ledgers', $uPerms, true)
        || in_array('sales.view_own_sales', $uPerms, true)
        || in_array('safe.record_tx', $uPerms, true);

    if (!$hasCrmAccess) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Insufficient ERP role permissions for Omnichannel CRM']);
        exit;
    }

    $rCode = strtoupper((string) $uRow['role_code']);
    if ($sessUser === 'lara.care') {
        $agentRole = 'lara';
    } elseif ($sessUser === 'hossam.ads') {
        $agentRole = 'hossam';
    } elseif ($rCode === 'CHIEF_ACCOUNTANT') {
        $agentRole = 'nadia';
    } elseif ($sessUser === 'tarek.cfo') {
        $agentRole = 'tarek';
    } elseif ($rCode === 'OWNER_ADMIN') {
        $reqR = strtolower(trim((string) ($_GET['role'] ?? $rawIn['role'] ?? 'tarek')));
        $agentRole     = in_array($reqR, SC_CRM_AGENT_ROLES, true) ? $reqR : 'tarek';
        $isMasterAdmin = true;
    } else {
        $agentRole = 'sales_team';
    }

    $canSeeAll = $rCode !== 'ONLINE_SELLER' && (
        in_array('crm.manage_leads_ads', $uPerms, true)
        || in_array('bi.view_executive', $uPerms, true)
        || in_array('gl.view_all_ledgers', $uPerms, true)
    );
    if (!$canSeeAll) {
        $scope = [
            'seller_username' => (string) $uRow['username'],
            'sales_rep_code'  => (string) ($uRow['rep_scope'] ?? ''),
        ];
    }
    $sessionCanMarkPaid = (
        in_array('safe.record_tx', $uPerms, true)
        || in_array('gl.view_all_ledgers', $uPerms, true)
        || in_array('bi.view_executive', $uPerms, true)
    ) && !in_array($agentRole, ['lara', 'hossam'], true)
      && !in_array($rCode, ['SALES_REP', 'ONLINE_SELLER'], true);

    $authMode = 'ERP_SESSION';
    $actorId  = (string) $uRow['username'];
} else {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Authentication required (provide Authorization: Bearer <token>, X-SC-Agent-Key, or active ERP staff session)']);
    exit;
}

/* ---------------- 3. HTTP METHOD & ROLE PERMISSION MATRIX ---------------- */
$getActions  = ['summary', 'leads', 'threads', 'attribution', 'agent_brief', 'export_oct'];
$postActions = ['ingest_lead', 'append_message', 'update_stage', 'assign_lead', 'issue_voucher', 'mark_paid', 'sync_hub'];

if (in_array($action, $postActions, true) && $method !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['ok' => false, 'error' => "Action '{$action}' requires HTTP POST"]);
    exit;
}
if (in_array($action, $getActions, true) && $method !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    echo json_encode(['ok' => false, 'error' => "Action '{$action}' requires HTTP GET"]);
    exit;
}

$roleMatrix = [
    'summary'        => SC_CRM_AGENT_ROLES,
    'leads'          => ['lara', 'hossam', 'karim', 'nadia', 'tarek', 'sales_team'],
    'threads'        => ['lara', 'karim', 'tarek', 'sales_team'],
    'attribution'    => ['hossam', 'ayman', 'karim', 'nadia', 'tarek', 'hadeer', 'video_director', 'sales_team'],
    'agent_brief'    => SC_CRM_AGENT_ROLES,
    'export_oct'     => ['hossam', 'karim', 'nadia', 'tarek'],
    'ingest_lead'    => ['lara', 'hossam', 'karim', 'tarek', 'sales_team'],
    'append_message' => ['lara', 'karim', 'tarek', 'sales_team'],
    'update_stage'   => ['lara', 'karim', 'tarek', 'sales_team'],
    'assign_lead'    => ['lara', 'karim', 'tarek', 'sales_team'],
    'issue_voucher'  => ['lara', 'karim', 'tarek', 'sales_team'],
    'mark_paid'      => ['nadia', 'tarek', 'karim'],
    'sync_hub'       => ['hossam', 'ayman', 'karim', 'tarek'],
];

if (!isset($roleMatrix[$action])) {
    sc_crm_log_agent_audit($pdo, $agentRole, $authMode, $actorId, $method, $action, 400, ['error' => 'unknown_action']);
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Unknown CRM API action: ' . $action]);
    exit;
}

$canMarkPaid = ($authMode === 'ERP_SESSION')
    ? !empty($sessionCanMarkPaid)
    : in_array($agentRole, ['nadia', 'tarek', 'karim'], true);
$paidAliases = ['PAID', 'PAID_COMPLETED', 'SETTLED', 'COMPLETED_SETTLED', 'CLOSED_WON'];

$roleAllowed = in_array($agentRole, $roleMatrix[$action], true)
    || ($action === 'mark_paid' && $authMode === 'ERP_SESSION' && $canMarkPaid);
if (!$roleAllowed) {
    sc_crm_log_agent_audit($pdo, $agentRole, $authMode, $actorId, $method, $action, 403, ['error' => 'role_forbidden']);
    http_response_code(403);
    echo json_encode([
        'ok'      => false,
        'error'   => "Role '{$agentRole}' is not authorized for action '{$action}' (least-privilege PII & financial control)",
        'role'    => $agentRole,
        'allowed' => $roleMatrix[$action],
    ]);
    exit;
}

$assertHorizontalScope = static function (string $leadKey) use ($pdo, $scope, $agentRole, $authMode, $actorId, $method, $action): void {
    if (empty($scope['seller_username']) || $leadKey === '') {
        return;
    }
    $row = sc_crm_find_lead($pdo, $leadKey);
    if (!$row || strtolower((string) ($row['seller_username'] ?? '')) !== strtolower((string) $scope['seller_username'])) {
        sc_crm_log_agent_audit($pdo, $agentRole, $authMode, $actorId, $method, $action, 403, ['error' => 'horizontal_isolation']);
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Horizontal isolation: you may only access your own assigned leads']);
        exit;
    }
};

/* ---------------- 4. DISPATCH READ (GET) & MUTATING (POST) ACTIONS ---------------- */
try {
    if ($action === 'summary') {
        $summary = sc_crm_summary_metrics($pdo, $scope);
        sc_crm_log_agent_audit($pdo, $agentRole, $authMode, $actorId, $method, $action, 200);
        echo json_encode([
            'ok'           => true,
            'role'         => $agentRole,
            'agent_role'   => $agentRole,
            'pii_redacted' => true,
            'summary'      => $summary,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    if ($action === 'leads') {
        $res = sc_crm_query_leads($pdo, [
            'stage'       => (string) ($_GET['stage'] ?? 'ALL'),
            'channel'     => (string) ($_GET['channel'] ?? 'ALL'),
            'lang'        => (string) ($_GET['lang'] ?? 'all'),
            'owner_agent' => (string) ($_GET['owner_agent'] ?? 'all'),
            'q'           => (string) ($_GET['q'] ?? ''),
            'limit'       => (int) ($_GET['limit'] ?? 100),
            'offset'      => (int) ($_GET['offset'] ?? 0),
        ], $scope);
        sc_crm_log_agent_audit($pdo, $agentRole, $authMode, $actorId, $method, $action, 200, ['returned' => count($res['leads'])]);
        echo json_encode(array_merge(['ok' => true, 'role' => $agentRole], $res), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    if ($action === 'threads') {
        $res = sc_crm_query_threads($pdo, [
            'thread_id' => (int) ($_GET['thread_id'] ?? 0),
            'stage'     => (string) ($_GET['stage'] ?? 'ALL'),
            'channel'   => (string) ($_GET['channel'] ?? 'ALL'),
            'q'         => (string) ($_GET['q'] ?? ''),
            'limit'     => (int) ($_GET['limit'] ?? 60),
        ], $scope);
        sc_crm_log_agent_audit($pdo, $agentRole, $authMode, $actorId, $method, $action, 200);
        echo json_encode(array_merge(['ok' => true, 'role' => $agentRole], $res), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    if ($action === 'attribution') {
        $res = sc_crm_attribution_report($pdo, $scope);
        sc_crm_log_agent_audit($pdo, $agentRole, $authMode, $actorId, $method, $action, 200);
        echo json_encode(array_merge([
            'ok'           => true,
            'role'         => $agentRole,
            'agent_role'   => $agentRole,
            'pii_redacted' => true,
        ], $res), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    if ($action === 'agent_brief') {
        $targetBriefRole = strtolower(trim((string) ($_GET['role'] ?? $agentRole)));
        if ($targetBriefRole === '') {
            $targetBriefRole = $agentRole;
        }
        if (!in_array($targetBriefRole, SC_CRM_AGENT_ROLES, true)) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Invalid brief role: ' . $targetBriefRole]);
            exit;
        }
        $isRestrictedCreativeRole = in_array($agentRole, ['hadeer', 'video_director'], true);
        if ($targetBriefRole !== $agentRole && ($isRestrictedCreativeRole || (!$isMasterAdmin && $authMode !== 'BEARER_SECRET'))) {
            sc_crm_log_agent_audit($pdo, $agentRole, $authMode, $actorId, $method, $action, 403, ['target_role' => $targetBriefRole]);
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => "Role '{$agentRole}' cannot request agent_brief for '{$targetBriefRole}'"]);
            exit;
        }
        $brief = sc_crm_agent_brief($pdo, $targetBriefRole, $scope);
        sc_crm_log_agent_audit($pdo, $agentRole, $authMode, $actorId, $method, $action, 200, ['brief_role' => $targetBriefRole]);
        echo json_encode(array_merge([
            'ok'         => true,
            'role'       => $targetBriefRole,
            'agent_role' => $targetBriefRole,
        ], $brief), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    if ($action === 'export_oct') {
        $oct = sc_crm_export_oct($pdo, [
            'include_all_paid' => !empty($_GET['include_all_paid']),
        ]);
        sc_crm_log_agent_audit($pdo, $agentRole, $authMode, $actorId, $method, $action, 200, ['paid_count' => $oct['paid_count']]);

        if (strtolower((string) ($_GET['format'] ?? 'json')) === 'csv') {
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="google_ads_oct_export_' . gmdate('Ymd_His') . '.csv"');
            $fp = fopen('php://output', 'wb');
            $safeCsvCell = static function (mixed $cell): mixed {
                if (is_int($cell) || is_float($cell)) {
                    return $cell;
                }
                $s = str_replace("\0", '', (string) $cell);
                if (sc_is_csv_formula($s) && !is_numeric($s)) {
                    return "'" . $s;
                }
                return $s;
            };
            fputcsv($fp, ['Google Click ID', 'Conversion Name', 'Conversion Time', 'Conversion Value', 'Conversion Currency'], ',', '"', '');
            foreach ($oct['google_ads_oct'] as $row) {
                fputcsv($fp, [
                    $safeCsvCell($row['google_click_id'] ?? ''),
                    $safeCsvCell($row['conversion_name'] ?? ''),
                    $safeCsvCell($row['conversion_time'] ?? ''),
                    $safeCsvCell($row['conversion_value'] ?? 0),
                    $safeCsvCell($row['conversion_currency'] ?? 'EUR'),
                ], ',', '"', '');
            }
            fclose($fp);
            exit;
        }

        echo json_encode(array_merge(['ok' => true, 'role' => $agentRole], $oct), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    if ($action === 'ingest_lead') {
        $rawStageIn = trim((string) ($rawIn['pipeline_stage'] ?? '')) ?: trim((string) ($rawIn['status'] ?? ''));
        $reqStage   = $rawStageIn !== '' ? sc_crm_normalize_stage($rawStageIn)['stage'] : '';
        $reqStatus  = strtoupper(trim((string) ($rawIn['status'] ?? '')));
        $reqPaidEur = (float) ($rawIn['final_paid_eur'] ?? 0.0);
        $triesPaid  = ($reqStage === 'Paid' || in_array($reqStatus, $paidAliases, true) || $reqPaidEur > 0.0);
        if ($triesPaid && !$canMarkPaid) {
            sc_crm_log_agent_audit($pdo, $agentRole, $authMode, $actorId, $method, $action, 403, ['reason' => 'restricted_cannot_ingest_paid']);
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Only Cashier / Finance / authorized CRM staff can ingest Paid leads or final_paid_eur > 0']);
            exit;
        }
        $payload = $rawIn;
        if (!empty($scope['seller_username'])) {
            $evKey = trim((string) ($rawIn['event_id'] ?? ''));
            if ($evKey !== '') {
                $existingIng = sc_crm_find_lead($pdo, $evKey);
                if ($existingIng) {
                    $assertHorizontalScope($evKey);
                }
            }
            $payload['seller_username']        = $scope['seller_username'];
            $payload['owner_agent']            = $scope['seller_username'];
            $payload['_scope_seller_username'] = $scope['seller_username'];
        }
        $res = sc_crm_ingest_lead_unified($pdo, $payload, $actorId, $agentRole);
        sc_crm_log_agent_audit($pdo, $agentRole, $authMode, $actorId, $method, $action, 200, ['event_id' => $res['event_id']]);
        echo json_encode(array_merge(['ok' => true, 'role' => $agentRole], $res), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    if ($action === 'append_message') {
        $evKey    = trim((string) ($rawIn['event_id'] ?? $rawIn['lead_event_id'] ?? ''));
        $threadId = (int) ($rawIn['thread_id'] ?? 0);
        $msgIn    = $rawIn;
        if (!empty($scope['seller_username'])) {
            $mySellerLc = strtolower(trim((string) $scope['seller_username']));
            if ($evKey !== '') {
                $assertHorizontalScope($evKey);
            }
            if ($threadId > 0) {
                $thSt = $pdo->prepare('SELECT id, seller_username, lead_event_id FROM omnichannel_crm_threads WHERE id = ? LIMIT 1');
                $thSt->execute([$threadId]);
                $thRow = $thSt->fetch();
                if (!$thRow || strtolower(trim((string) ($thRow['seller_username'] ?? ''))) !== $mySellerLc) {
                    sc_crm_log_agent_audit($pdo, $agentRole, $authMode, $actorId, $method, $action, 403, ['error' => 'horizontal_isolation_thread']);
                    http_response_code(403);
                    echo json_encode(['ok' => false, 'error' => 'Horizontal isolation: you may only append messages to your own assigned threads']);
                    exit;
                }
                if ($evKey !== '' && !empty($thRow['lead_event_id'])) {
                    $evRowChk = sc_crm_find_lead($pdo, $evKey);
                    if ($evRowChk && (string) $thRow['lead_event_id'] !== (string) $evRowChk['event_id']) {
                        sc_crm_log_agent_audit($pdo, $agentRole, $authMode, $actorId, $method, $action, 403, ['error' => 'horizontal_isolation_thread_mismatch']);
                        http_response_code(403);
                        echo json_encode(['ok' => false, 'error' => 'Horizontal isolation: thread does not match lead event_id']);
                        exit;
                    }
                }
            } elseif ($evKey === '') {
                $pNorm = sc_crm_normalize_phone((string) ($rawIn['phone'] ?? ''));
                $eNorm = strtolower(trim((string) ($rawIn['email'] ?? '')));
                $xSend = trim((string) ($rawIn['external_sender_id'] ?? ''));
                foreach ([
                    ['phone_norm', $pNorm],
                    ['LOWER(email)', $eNorm],
                    ['external_sender_id', $xSend],
                ] as [$colExpr, $valChk]) {
                    if ($valChk === '') {
                        continue;
                    }
                    $cSt = $pdo->prepare("SELECT seller_username FROM omnichannel_crm_threads WHERE {$colExpr} = ? ORDER BY id ASC LIMIT 1");
                    $cSt->execute([$valChk]);
                    $cRow = $cSt->fetch();
                    if ($cRow && strtolower(trim((string) ($cRow['seller_username'] ?? ''))) !== $mySellerLc) {
                        sc_crm_log_agent_audit($pdo, $agentRole, $authMode, $actorId, $method, $action, 403, ['error' => 'horizontal_isolation_contact']);
                        http_response_code(403);
                        echo json_encode(['ok' => false, 'error' => 'Horizontal isolation: contact matches another seller thread']);
                        exit;
                    }
                }
            }
            $msgIn['_scope_seller_username'] = $scope['seller_username'];
        }
        $res = sc_crm_append_message($pdo, $msgIn, $actorId, $agentRole);
        sc_crm_log_agent_audit($pdo, $agentRole, $authMode, $actorId, $method, $action, 200, ['thread_id' => $res['thread_id']]);
        echo json_encode(array_merge(['ok' => true, 'role' => $agentRole], $res), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    if ($action === 'update_stage') {
        $evKey = trim((string) ($rawIn['event_id'] ?? $rawIn['lead_id'] ?? ''));
        if ($evKey === '') {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'event_id or lead_id is required']);
            exit;
        }
        $targetStage = trim((string) ($rawIn['stage'] ?? '')) ?: trim((string) ($rawIn['pipeline_stage'] ?? ''));
        $normTarget  = sc_crm_normalize_stage($targetStage !== '' ? $targetStage : 'Contacted')['stage'];
        $statusUp    = strtoupper(trim((string) ($rawIn['status'] ?? '')));
        if (($normTarget === 'Paid' || in_array($statusUp, $paidAliases, true)) && !$canMarkPaid) {
            sc_crm_log_agent_audit($pdo, $agentRole, $authMode, $actorId, $method, $action, 403, ['reason' => 'restricted_cannot_mark_paid']);
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Only Cashier / Finance / authorized executive staff can advance stages to Paid']);
            exit;
        }
        $assertHorizontalScope($evKey);
        $res = sc_crm_update_lead_stage($pdo, $evKey, $normTarget, $rawIn, $actorId, $agentRole);
        sc_crm_log_agent_audit($pdo, $agentRole, $authMode, $actorId, $method, $action, 200, ['event_id' => $evKey, 'new_stage' => $res['new_stage'] ?? $normTarget]);
        echo json_encode(array_merge(['ok' => true, 'role' => $agentRole], $res), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    if ($action === 'assign_lead') {
        if (!empty($scope['seller_username'])) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Restricted sales rep cannot reassign leads']);
            exit;
        }
        $evKey = trim((string) ($rawIn['event_id'] ?? $rawIn['lead_id'] ?? ''));
        $res   = sc_crm_assign_lead(
            $pdo,
            $evKey,
            (string) ($rawIn['owner_agent'] ?? 'sales_team'),
            (string) ($rawIn['seller'] ?? $rawIn['seller_username'] ?? ''),
            $actorId,
            $agentRole
        );
        sc_crm_log_agent_audit($pdo, $agentRole, $authMode, $actorId, $method, $action, 200, ['event_id' => $evKey]);
        echo json_encode(array_merge(['ok' => true, 'role' => $agentRole], $res), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    if ($action === 'issue_voucher') {
        $evKey = trim((string) ($rawIn['event_id'] ?? $rawIn['lead_id'] ?? ''));
        $assertHorizontalScope($evKey);
        $res = sc_crm_issue_voucher_from_lead($pdo, $evKey, $rawIn, $actorId, $agentRole);
        sc_crm_log_agent_audit($pdo, $agentRole, $authMode, $actorId, $method, $action, 200, ['voucher_no' => $res['voucher_no']]);
        echo json_encode(array_merge(['ok' => true, 'role' => $agentRole], $res), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    if ($action === 'mark_paid') {
        if (!$canMarkPaid) {
            sc_crm_log_agent_audit($pdo, $agentRole, $authMode, $actorId, $method, $action, 403, ['reason' => 'restricted_cannot_mark_paid']);
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Restricted sales rep / unauthorized role cannot mark CRM revenue Paid directly']);
            exit;
        }
        $res = sc_crm_mark_lead_or_voucher_paid($pdo, $rawIn, $actorId, $agentRole);
        sc_crm_log_agent_audit($pdo, $agentRole, $authMode, $actorId, $method, $action, 200, ['voucher_no' => $res['voucher_no'] ?? '', 'final_paid_eur' => $res['final_paid_eur'] ?? 0]);
        echo json_encode(array_merge(['ok' => true, 'role' => $agentRole], $res), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    if ($action === 'sync_hub') {
        $summary = sc_crm_summary_metrics($pdo);
        $attr    = sc_crm_attribution_report($pdo);
        $oct     = sc_crm_export_oct($pdo, ['include_all_paid' => true]);
        sc_crm_log_event($pdo, [
            'event_type' => 'HUB_SYNC',
            'actor'      => $actorId,
            'actor_role' => $agentRole,
            'amount_eur' => (float) $summary['total_paid_eur'],
            'details'    => ['mode' => 'snapshot', 'total_leads' => $summary['total_leads']],
        ]);
        sc_crm_log_agent_audit($pdo, $agentRole, $authMode, $actorId, $method, $action, 200);
        echo json_encode([
            'ok'           => true,
            'role'         => $agentRole,
            'hub_sheet_id' => '15vrkKvIO9dGbIKOOvHy2MtSf7uKViyvSq8PWb4EINMY',
            'cli_command'  => 'php docs/omnichannel_crm_hub_sync.php --dry-run --json',
            'summary'      => $summary,
            'attribution'  => $attr,
            'oct_counts'   => [
                'paid_count'     => $oct['paid_count'],
                'google_ads_oct' => count($oct['google_ads_oct']),
                'meta_capi_rows' => count($oct['meta_capi_rows']),
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }
} catch (Throwable $e) {
    $status = str_contains($e->getMessage(), 'not found') ? 404 : (str_contains($e->getMessage(), 'Forbidden') ? 403 : 422);
    sc_crm_log_agent_audit($pdo, $agentRole, $authMode, $actorId, $method, $action, $status, ['error' => $e->getMessage()]);
    http_response_code($status);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
