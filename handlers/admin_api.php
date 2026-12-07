<?php
/**
 * Sea College Dive Club — Modular Admin Backend API Router (`/handlers/admin_api.php`).
 *
 * Strictly `GET` (reads) and `POST` (JSON or `multipart/form-data` writes) for 100%
 * compliance with `.htaccess` WAF rules, enforcing session auth, 30-min idle lock,
 * HMAC/session CSRF verification, SQLite IP rate limiting, and automatic
 * `X-LiteSpeed-Purge: *` + OPcache invalidation on every state-changing `POST`.
 */
declare(strict_types=1);

define('SITE_NOINDEX', true);
define('SC_CMS_ADMIN_RAW', true);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once ROOT_DIR . '/includes/cms_bridge.php';
require_once ROOT_DIR . '/includes/cms_auth.php';

sc_ensure_session();
sc_cms_send_admin_headers();
if (!headers_sent()) {
    header('Content-Type: application/json; charset=utf-8');
}

/**
 * Emit standardized JSON response and guarantee `X-LiteSpeed-Purge: *` on state-changing POSTs.
 *
 * @param array<string,mixed> $payload
 */
function sc_admin_json(array $payload = [], int $status = 200, ?bool $purgeOnPost = null): never
{
    $method = (string) ($GLOBALS['SC_ADMIN_METHOD'] ?? 'GET');
    $action = (string) ($GLOBALS['SC_ADMIN_ACTION'] ?? '');
    $nonContentAuthActions = ['auth.login', 'auth.logout', 'auth.setup', 'auth.change_password'];

    $shouldPurge = $purgeOnPost ?? ($method === 'POST' && $status < 400 && !in_array($action, $nonContentAuthActions, true));
    if ($shouldPurge) {
        if (empty($GLOBALS['SC_LITESPEED_PURGED'])) {
            sc_cms_purge_cache();
        } elseif (!headers_sent()) {
            header('X-LiteSpeed-Purge: *');
        }
    }

    http_response_code($status);
    $out = ['ok' => ($status >= 200 && $status < 400)] + $payload;
    if ($shouldPurge || !empty($GLOBALS['SC_LITESPEED_PURGED'])) {
        $out['cache_purged'] = true;
        if (!isset($out['purged_at']) && !empty($GLOBALS['SC_LITESPEED_PURGED_AT'])) {
            $out['purged_at'] = $GLOBALS['SC_LITESPEED_PURGED_AT'];
        }
    }
    echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    exit;
}

/**
 * Emit standardized JSON error response.
 *
 * @param array<string,mixed> $extra
 */
function sc_admin_error(string $message, int $status = 400, array $extra = []): never
{
    if ($status === 429 && isset($extra['retry_after']) && !headers_sent()) {
        header('Retry-After: ' . max(1, (int) $extra['retry_after']));
    }
    http_response_code($status);
    echo json_encode(['ok' => false, 'error' => $message] + $extra, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    exit;
}

/**
 * Enforce expected HTTP method (`GET` or `POST`) inside individual action handlers.
 */
function sc_admin_require_method(string $expected): void
{
    $actual = (string) ($GLOBALS['SC_ADMIN_METHOD'] ?? 'GET');
    $expected = strtoupper($expected);
    if ($actual !== $expected) {
        if (!headers_sent()) {
            header('Allow: ' . $expected);
        }
        sc_admin_error("Action requires HTTP {$expected}.", 405);
    }
}

/**
 * Scan `/assets/images` (including `uploads/`) and `/assets/videos` for `core.media_list`
 * so `SC_ADMIN.openMediaPicker()` works standalone and across M2/M3 modules.
 *
 * @param array<string,mixed> $params
 * @return array{items:list<array<string,mixed>>,folders:list<string>}
 */
function sc_admin_scan_media_library(array $params = []): array
{
    $rawFolder  = $params['folder'] ?? '';
    $rawType    = $params['type'] ?? 'all';
    $rawQ       = $params['q'] ?? '';
    $wantFolder = is_scalar($rawFolder) && !is_bool($rawFolder) ? strtolower(trim((string) $rawFolder)) : '';
    $wantType   = is_scalar($rawType) && !is_bool($rawType) ? strtolower(trim((string) $rawType)) : 'all';
    $searchQ    = is_scalar($rawQ) && !is_bool($rawQ) ? mb_strtolower(trim((string) $rawQ), 'UTF-8') : '';

    $assetsRoot = ROOT_DIR . '/assets';
    $items = [];
    $folderSet = ['uploads' => true];

    // Scan images recursively under assets/images
    $imgRoot = $assetsRoot . '/images';
    if (is_dir($imgRoot)) {
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($imgRoot, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($it as $fileInfo) {
            if (!$fileInfo->isFile()) {
                continue;
            }
            $fname = $fileInfo->getFilename();
            if ($fname === '' || $fname[0] === '.') {
                continue;
            }
            // Skip auto-generated responsive derivative siblings (`-320w.webp`, `-480w.webp`, `-640w.webp`, `-768.webp`, etc.)
            if (preg_match('/-(?:320w|480w|640w|640|768|1024|1600)\.webp$/i', $fname)) {
                continue;
            }
            $ext = strtolower($fileInfo->getExtension());
            if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'svg'], true)) {
                continue;
            }
            $absPath = str_replace('\\', '/', $fileInfo->getPathname());
            $relFromImages = ltrim(substr($absPath, strlen(str_replace('\\', '/', $imgRoot))), '/');
            $relFromAssets = 'images/' . $relFromImages;

            // If a `.webp` sibling shares the exact stem of an existing `.jpg`/`.png` in the same dir, skip duplicate tile
            if ($ext === 'webp') {
                $stemAbs = substr($absPath, 0, -5);
                if (is_file($stemAbs . '.jpg') || is_file($stemAbs . '.jpeg') || is_file($stemAbs . '.png')) {
                    continue;
                }
            }

            $slashPos = strpos($relFromImages, '/');
            $folder = $slashPos !== false ? substr($relFromImages, 0, $slashPos) : 'root';
            $folderSet[$folder] = true;

            if ($wantType === 'video') {
                continue;
            }
            if ($wantFolder !== '' && $wantFolder !== 'all' && strtolower($folder) !== $wantFolder) {
                continue;
            }
            if ($searchQ !== '' && !str_contains(mb_strtolower($relFromImages, 'UTF-8'), $searchQ)) {
                continue;
            }

            $dotPos = strrpos($absPath, '.');
            $stemAbs = $dotPos !== false ? substr($absPath, 0, $dotPos) : $absPath;
            $hasWebp = ($ext === 'webp') || is_file($stemAbs . '.webp');
            $has480w = is_file($stemAbs . '-480w.webp');

            $items[] = [
                'path'       => $relFromAssets,
                'catalogImg' => $relFromImages,
                'url'        => '/assets/' . $relFromAssets,
                'filename'   => $fname,
                'folder'     => $folder,
                'type'       => 'image',
                'ext'        => $ext,
                'size'       => (int) $fileInfo->getSize(),
                'mtime'      => (int) $fileInfo->getMTime(),
                'hasWebp'    => $hasWebp,
                'has480w'    => $has480w,
            ];
        }
    }

    // Scan videos under assets/videos
    $vidRoot = $assetsRoot . '/videos';
    if (is_dir($vidRoot) && $wantType !== 'image') {
        $folderSet['videos'] = true;
        if ($wantFolder === '' || $wantFolder === 'all' || $wantFolder === 'videos') {
            foreach (@scandir($vidRoot) ?: [] as $vf) {
                if ($vf === '' || $vf[0] === '.') {
                    continue;
                }
                $vAbs = $vidRoot . '/' . $vf;
                if (!is_file($vAbs)) {
                    continue;
                }
                $ext = strtolower(pathinfo($vf, PATHINFO_EXTENSION));
                if (!in_array($ext, ['mp4', 'webm'], true)) {
                    continue;
                }
                if ($searchQ !== '' && !str_contains(mb_strtolower($vf, 'UTF-8'), $searchQ)) {
                    continue;
                }
                $items[] = [
                    'path'       => 'videos/' . $vf,
                    'catalogImg' => 'videos/' . $vf,
                    'url'        => '/assets/videos/' . $vf,
                    'filename'   => $vf,
                    'folder'     => 'videos',
                    'type'       => 'video',
                    'ext'        => $ext,
                    'size'       => (int) @filesize($vAbs),
                    'mtime'      => (int) @filemtime($vAbs),
                    'hasWebp'    => false,
                    'has480w'    => false,
                ];
            }
        }
    }

    // Sort `uploads` newest first at top, then newest mtime
    usort($items, static function (array $a, array $b): int {
        $uA = ($a['folder'] === 'uploads') ? 0 : 1;
        $uB = ($b['folder'] === 'uploads') ? 0 : 1;
        if ($uA !== $uB) {
            return $uA <=> $uB;
        }
        if ($a['mtime'] !== $b['mtime']) {
            return $b['mtime'] <=> $a['mtime'];
        }
        return strcmp($a['path'], $b['path']);
    });

    $folders = array_keys($folderSet);
    sort($folders);

    return [
        'items'   => array_slice($items, 0, 500),
        'folders' => $folders,
    ];
}

/* =========================================================================
 * 1. Method Gate & Request Parsing
 * ======================================================================= */
$method = is_string($_SERVER['REQUEST_METHOD'] ?? null) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';
$GLOBALS['SC_ADMIN_METHOD'] = $method;

if (!in_array($method, ['GET', 'POST'], true)) {
    if (!headers_sent()) {
        header('Allow: GET, POST');
    }
    sc_admin_error('Method not allowed. Only GET and POST are permitted.', 405);
}

$params = $_GET;
$body = [];

if ($method === 'POST') {
    $rawCt = $_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '';
    $contentType = is_string($rawCt) ? $rawCt : '';
    if (stripos($contentType, 'application/json') !== false) {
        $rawBody = (string) file_get_contents('php://input');
        if (trim($rawBody) !== '') {
            $decoded = json_decode($rawBody, true);
            if (!is_array($decoded)) {
                sc_admin_error('Malformed JSON request body.', 400);
            }
            $body = $decoded;
        }
    } else {
        $body = $_POST;
    }
    $rawAction = $body['action'] ?? $_GET['action'] ?? '';
} else {
    $rawAction = $_GET['action'] ?? '';
}

$action = is_scalar($rawAction) ? strtolower(trim((string) $rawAction)) : '';
if ($action === '' || !preg_match('/^([a-z0-9_]+)\.([a-z0-9_]+)$/', $action, $actMatch)) {
    sc_admin_error('Missing or invalid action parameter (expected prefix.action).', 400);
}
$prefix = $actMatch[1];
$subAction = $actMatch[2];
$GLOBALS['SC_ADMIN_ACTION'] = $action;

/* =========================================================================
 * 2. Mandatory CSRF Verification on Every POST Request
 * ======================================================================= */
if ($method === 'POST') {
    if (!sc_cms_verify_csrf($body)) {
        sc_admin_error('Invalid or missing CSRF token. Please refresh /admin and try again.', 403, [
            'csrf_invalid' => true,
        ]);
    }
}

/* =========================================================================
 * 3. Pre-Auth Public Endpoints (`auth.status`, `auth.login`, `auth.setup`, `auth.logout`)
 * ======================================================================= */
if ($action === 'auth.status') {
    sc_admin_require_method('GET');
    sc_admin_json([
        'authenticated'       => sc_cms_is_authenticated(),
        'password_configured' => sc_cms_has_password_configured(),
        'can_web_setup'       => sc_cms_can_web_setup(),
        'csrf_token'          => sc_cms_csrf_token(),
        'idle_timeout_sec'    => SC_CMS_SESSION_IDLE_TTL,
    ]);
}

$acceptHdr = strtolower(is_string($_SERVER['HTTP_ACCEPT'] ?? null) ? $_SERVER['HTTP_ACCEPT'] : '');
$xhrHdr    = strtolower(is_string($_SERVER['HTTP_X_REQUESTED_WITH'] ?? null) ? $_SERVER['HTTP_X_REQUESTED_WITH'] : '');
$fetchMode = strtolower(is_string($_SERVER['HTTP_SEC_FETCH_MODE'] ?? null) ? $_SERVER['HTTP_SEC_FETCH_MODE'] : '');
$rawCtCheck = is_string($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? null)
    ? ($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'])
    : '';
$isBrowserFormNav = ($method === 'POST')
    && stripos($rawCtCheck, 'application/json') === false
    && $xhrHdr !== 'xmlhttprequest'
    && !str_contains($acceptHdr, 'application/json')
    && ($fetchMode === 'navigate' || str_contains($acceptHdr, 'text/html'));

if ($action === 'auth.login') {
    sc_admin_require_method('POST');
    $password = is_string($body['password'] ?? null) ? $body['password'] : '';
    $res = sc_cms_login($password);
    if (empty($res['ok'])) {
        if ($isBrowserFormNav && !headers_sent()) {
            header('Location: /admin?auth_error=' . rawurlencode((string) ($res['error'] ?? 'Authentication failed.')), true, 303);
            exit;
        }
        $status = (int) ($res['status'] ?? 401);
        $extra = [];
        if (isset($res['retry_after'])) {
            $extra['retry_after'] = (int) $res['retry_after'];
        }
        if (isset($res['remaining_attempts'])) {
            $extra['remaining_attempts'] = (int) $res['remaining_attempts'];
        }
        if (!empty($res['needs_setup'])) {
            $extra['needs_setup'] = true;
        }
        sc_admin_error((string) ($res['error'] ?? 'Authentication failed.'), $status, $extra);
    }
    if ($isBrowserFormNav && !headers_sent()) {
        header('Location: /admin', true, 303);
        exit;
    }
    sc_admin_json([
        'authenticated' => true,
        'csrf_token'    => (string) $res['csrf_token'],
    ], 200, false);
}

if ($action === 'auth.setup') {
    sc_admin_require_method('POST');
    $rawSetupSecret = array_key_exists('setup_secret', $body)
        ? $body['setup_secret']
        : ($body['setup_token'] ?? null);
    $setupSecret = is_string($rawSetupSecret) ? $rawSetupSecret : '';

    $rawNewPass = array_key_exists('new_password', $body)
        ? $body['new_password']
        : ($body['password'] ?? null);
    $newPass = is_string($rawNewPass) ? $rawNewPass : '';

    $hasConfirm = array_key_exists('confirm_password', $body);
    $confirmPass = !$hasConfirm
        ? null
        : (is_string($body['confirm_password']) ? $body['confirm_password'] : ($newPass . '_invalid_confirm_type'));

    $res = sc_cms_setup_password($setupSecret, $newPass, $confirmPass);
    if (empty($res['ok'])) {
        if ($isBrowserFormNav && !headers_sent()) {
            header('Location: /admin?auth_error=' . rawurlencode((string) ($res['error'] ?? 'Setup failed.')), true, 303);
            exit;
        }
        $status = (int) ($res['status'] ?? 403);
        $extra = [];
        if (isset($res['retry_after'])) {
            $extra['retry_after'] = (int) $res['retry_after'];
        }
        if (isset($res['remaining_attempts'])) {
            $extra['remaining_attempts'] = (int) $res['remaining_attempts'];
        }
        sc_admin_error((string) ($res['error'] ?? 'Setup failed.'), $status, $extra);
    }
    if ($isBrowserFormNav && !headers_sent()) {
        header('Location: /admin', true, 303);
        exit;
    }
    sc_admin_json([
        'authenticated' => true,
        'csrf_token'    => (string) $res['csrf_token'],
    ], 200, false);
}

if ($action === 'auth.logout') {
    sc_admin_require_method('POST');
    sc_cms_logout();
    sc_admin_json([
        'authenticated' => false,
        'csrf_token'    => sc_cms_csrf_token(),
    ], 200, false);
}

/* =========================================================================
 * 4. Require Active Admin Session (`401` JSON if unauthenticated or idle-expired)
 * ======================================================================= */
sc_cms_require_auth(true);

/* =========================================================================
 * 5. Authenticated Core Endpoints (`auth.change_password`, `core.*`)
 * ======================================================================= */
if ($action === 'auth.change_password') {
    sc_admin_require_method('POST');
    $curPass = is_string($body['current_password'] ?? null) ? $body['current_password'] : '';
    $newPass = is_string($body['new_password'] ?? null) ? $body['new_password'] : '';
    $hasConfirm = array_key_exists('confirm_password', $body);
    $confirm = !$hasConfirm
        ? null
        : (is_string($body['confirm_password']) ? $body['confirm_password'] : ($newPass . '_invalid_confirm_type'));

    $res = sc_cms_change_password($curPass, $newPass, $confirm);
    if (empty($res['ok'])) {
        sc_admin_error((string) ($res['error'] ?? 'Password change failed.'), (int) ($res['status'] ?? 400));
    }
    sc_admin_json([
        'csrf_token' => (string) $res['csrf_token'],
        'message'    => 'Admin password updated.',
    ], 200, false);
}

if ($action === 'core.dashboard') {
    sc_admin_require_method('GET');
    $dash = sc_cms_collect_dashboard_data();
    sc_admin_json($dash);
}

if ($action === 'core.purge_cache') {
    sc_admin_require_method('POST');
    $purge = sc_cms_purge_cache();
    sc_admin_json([
        'purged_at' => $purge['purged_at'],
        'header'    => $purge['header'],
    ], 200, true);
}

if ($action === 'core.media_list') {
    sc_admin_require_method('GET');
    $media = sc_admin_scan_media_library($params);
    sc_admin_json($media);
}

/* =========================================================================
 * 6. Delegated M2 & M3 Feature Module Routers (`includes/admin_api/api_*.php`)
 * ======================================================================= */
$moduleRouterMap = [
    'catalog'  => ROOT_DIR . '/includes/admin_api/api_catalog.php',
    'content'  => ROOT_DIR . '/includes/admin_api/api_content_i18n.php',
    'media'    => ROOT_DIR . '/includes/admin_api/api_media.php',
    'reviews'  => ROOT_DIR . '/includes/admin_api/api_reviews_hotels.php',
    'hotels'   => ROOT_DIR . '/includes/admin_api/api_reviews_hotels.php',
    'settings' => ROOT_DIR . '/includes/admin_api/api_settings_inbox.php',
    'inbox'    => ROOT_DIR . '/includes/admin_api/api_settings_inbox.php',
];

if (isset($moduleRouterMap[$prefix])) {
    $routerFile = $moduleRouterMap[$prefix];
    if (!is_file($routerFile)) {
        sc_admin_error("Admin API module '{$prefix}' is not installed yet.", 501, [
            'module_pending' => $prefix,
        ]);
    }
    $ret = require $routerFile;
    if (is_array($ret)) {
        sc_admin_json($ret);
    }
    sc_admin_json();
}

sc_admin_error("Unknown admin API action '{$action}'.", 404);
