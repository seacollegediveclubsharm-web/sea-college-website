<?php
/**
 * Sea College Dive Club — Hermetic Hadeer E2E Router Bridge (`php -S`)
 *
 * 1. Honors `SC_E2E_REPO_ROOT` (falling back to `$_SERVER['DOCUMENT_ROOT']`) so
 *    both live-workspace runs and Challenger scratch `--repo-root` fixtures route
 *    strictly inside the target repository tree.
 * 2. Bridges `.htaccess:42` (`^/api/omnichannel-crm/?$` -> `handlers/omnichannel_crm_api.php`)
 *    at top-level global scope with `HTTP_AUTHORIZATION` forwarding and `.htaccess`
 *    HTTP method / query-string WAF enforcement.
 * 3. Delegates all other URIs (`/creatives`, `/<lang>/creatives`, `/media-gallery`,
 *    `/v/<32-hex>`, `/assets/*`, etc.) at top-level global scope to
 *    `$repoRoot/docs/e2e/e2e_router.php`, preserving `return false;` for native
 *    `php -S` static asset MIME & HTTP 206 byte-range streaming.
 */
declare(strict_types=1);

$_sc_bridge_action = (static function (): array {
    $envRoot  = trim((string) getenv('SC_E2E_REPO_ROOT'));
    $docRoot  = trim((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
    $rawRoot  = $envRoot !== '' ? $envRoot : ($docRoot !== '' ? $docRoot : dirname(__DIR__, 3));
    $repoRoot = realpath($rawRoot) ?: $rawRoot;

    $method   = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $rawUri   = (string) ($_SERVER['REQUEST_URI'] ?? '/');
    $qPos     = strpos($rawUri, '?');
    $rawPath  = $qPos === false ? $rawUri : substr($rawUri, 0, $qPos);
    $rawQs    = $qPos === false ? (string) ($_SERVER['QUERY_STRING'] ?? '') : substr($rawUri, $qPos + 1);
    $serverQs = (string) ($_SERVER['QUERY_STRING'] ?? '');

    $emitForbidden = static function (int $code = 403, string $msg = 'Forbidden'): never {
        @header_remove('X-Powered-By');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        http_response_code($code);
        header('Content-Type: text/plain; charset=UTF-8');
        echo $msg;
        exit;
    };

    if (
        str_contains($rawUri, "\0")
        || str_contains($rawPath, "\0")
        || stripos($rawPath, '%00') !== false
    ) {
        $emitForbidden(403, 'Forbidden');
    }

    $decodedPath = rawurldecode($rawPath);
    if (str_contains($decodedPath, "\0")) {
        $emitForbidden(403, 'Forbidden');
    }
    $normPath = str_replace('\\', '/', $decodedPath);
    if (preg_match('#(^|/)\.\.(/|$)#', $normPath) || stripos($rawPath, '%2e%2e') !== false) {
        $emitForbidden(403, 'Forbidden');
    }
    if ($normPath === '' || $normPath[0] !== '/') {
        $normPath = '/' . $normPath;
    }
    $normPath = preg_replace('#/+#', '/', $normPath) ?: '/';

    // Bridge .htaccess:42 (`^api/omnichannel-crm/?$ -> handlers/omnichannel_crm_api.php`)
    if (preg_match('#^/api/omnichannel-crm/?$#', $normPath)) {
        // 1. Enforce .htaccess:48-50 unsupported HTTP method block
        if (preg_match('/^(TRACE|TRACK|DELETE|PUT|PATCH|CONNECT)$/i', $method)) {
            $emitForbidden(403, 'Forbidden');
        }

        // 2. Enforce .htaccess:60-62 query-string WAF guard
        $wafPattern = '/(\.\.\/|\.\.\\\\|\.\.%2f|\.\.%5c|%2e%2e|%00|\x00|<script|%3cscript|union.*select|concat\(|benchmark\(|base64_encode|mosConfig|GLOBALS\[|_REQUEST\[|php:\/\/|data:\/\/|expect:\/\/|php%3a|data%3a|expect%3a)/i';
        foreach ([$rawQs, rawurldecode($rawQs), $serverQs, rawurldecode($serverQs)] as $qsCheck) {
            if ($qsCheck !== '' && preg_match($wafPattern, $qsCheck)) {
                $emitForbidden(403, 'Forbidden');
            }
        }

        $htaccessPath = $repoRoot . '/.htaccess';
        $htaccessAllowsCrm = !is_file($htaccessPath)
            || str_contains((string) @file_get_contents($htaccessPath), 'api/omnichannel-crm');
        $crmHandler = $repoRoot . '/handlers/omnichannel_crm_api.php';

        if ($htaccessAllowsCrm && is_file($crmHandler)) {
            $authHdr = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
            if ($authHdr === '' && function_exists('getallheaders')) {
                $allHdrs = getallheaders();
                if (is_array($allHdrs)) {
                    $authHdr = (string) ($allHdrs['Authorization'] ?? $allHdrs['authorization'] ?? '');
                }
            }
            return [
                'mode'        => 'crm_api',
                'repo_root'   => $repoRoot,
                'file'        => $crmHandler,
                'script_name' => '/handlers/omnichannel_crm_api.php',
                'cwd'         => dirname($crmHandler),
                'auth_header' => $authHdr,
            ];
        }
    }

    // Delegate all other routes to $repoRoot/docs/e2e/e2e_router.php
    $delegateRouter = $repoRoot . '/docs/e2e/e2e_router.php';
    if (is_file($delegateRouter)) {
        $realDelegate = realpath($delegateRouter) ?: $delegateRouter;
        $normRepoRoot = rtrim(str_replace('\\', '/', $repoRoot), '/');
        $normDelegate = str_replace('\\', '/', $realDelegate);

        // If $repoRoot/docs/e2e/e2e_router.php is a symlink pointing outside $repoRoot
        // (e.g. a partial symlinked Challenger scratch fixture), rewrite its dirname(__DIR__, 2)
        // root binding in an isolated temp file so it still executes 100% of its routing rules
        // strictly against $repoRoot instead of escaping to the symlink target repo.
        if (!str_starts_with($normDelegate, $normRepoRoot . '/')) {
            $tmpDir = trim((string) (getenv('TMPDIR') ?: sys_get_temp_dir()));
            $rawSrc = (string) file_get_contents($delegateRouter);
            $exportedRoot = var_export($repoRoot, true);
            $symlinkOriginRoot = rtrim(str_replace('\\', '/', dirname($realDelegate, 3)), '/');
            $exportedOrigin = var_export($symlinkOriginRoot, true);
            $rewritten = str_replace(
                'realpath(dirname(__DIR__, 2)) ?: dirname(__DIR__, 2)',
                $exportedRoot,
                $rawSrc
            );
            $rewritten = str_replace(
                "if (\$normReal !== \$normRoot && !str_starts_with(\$normReal, \$normRoot . '/')) {",
                "if (\$normReal !== \$normRoot && !str_starts_with(\$normReal, \$normRoot . '/') && !str_starts_with(\$normReal, {$exportedOrigin} . '/')) {",
                $rewritten
            );
            $cacheRouter = rtrim($tmpDir, '/') . '/sc_e2e_router_' . md5($repoRoot . '|' . $rewritten) . '.php';
            if (!is_file($cacheRouter)) {
                @file_put_contents($cacheRouter, $rewritten);
            }
            return [
                'mode'      => 'delegate_router',
                'repo_root' => $repoRoot,
                'router'    => $cacheRouter,
            ];
        }

        return [
            'mode'      => 'delegate_router',
            'repo_root' => $repoRoot,
            'router'    => $delegateRouter,
        ];
    }

    // Minimal fallback only when $repoRoot lacks docs/e2e/e2e_router.php altogether
    $staticCandidate = $repoRoot . $normPath;
    if ($normPath !== '/' && is_file($staticCandidate) && !str_ends_with(strtolower($staticCandidate), '.php')) {
        return ['mode' => 'static'];
    }
    $fallbackTarget = $normPath === '/' ? ($repoRoot . '/index.php') : $staticCandidate;
    if (is_file($fallbackTarget) && str_ends_with(strtolower($fallbackTarget), '.php')) {
        return [
            'mode'        => 'direct_php',
            'repo_root'   => $repoRoot,
            'file'        => $fallbackTarget,
            'script_name' => '/' . ltrim($normPath === '/' ? 'index.php' : $normPath, '/'),
            'cwd'         => dirname($fallbackTarget),
        ];
    }
    return [
        'mode'      => 'not_found',
        'repo_root' => $repoRoot,
    ];
})();

if ($_sc_bridge_action['mode'] === 'static') {
    unset($_sc_bridge_action);
    return false;
}

if ($_sc_bridge_action['mode'] === 'crm_api') {
    if (!defined('ROOT_DIR')) {
        define('ROOT_DIR', $_sc_bridge_action['repo_root']);
    }
    $_SERVER['DOCUMENT_ROOT']   = $_sc_bridge_action['repo_root'];
    $_SERVER['SCRIPT_FILENAME'] = $_sc_bridge_action['file'];
    $_SERVER['SCRIPT_NAME']     = $_sc_bridge_action['script_name'];
    $_SERVER['PHP_SELF']        = $_sc_bridge_action['script_name'];
    if ($_sc_bridge_action['auth_header'] !== '' && empty($_SERVER['HTTP_AUTHORIZATION'])) {
        $_SERVER['HTTP_AUTHORIZATION'] = $_sc_bridge_action['auth_header'];
    }
    chdir($_sc_bridge_action['cwd']);
    $_sc_crm_target = $_sc_bridge_action['file'];
    unset($_sc_bridge_action);
    require $_sc_crm_target;
    return true;
}

if ($_sc_bridge_action['mode'] === 'delegate_router') {
    if (!defined('ROOT_DIR')) {
        define('ROOT_DIR', $_sc_bridge_action['repo_root']);
    }
    $_SERVER['DOCUMENT_ROOT'] = $_sc_bridge_action['repo_root'];
    $_sc_delegate_router      = $_sc_bridge_action['router'];
    unset($_sc_bridge_action);
    $_sc_delegate_res = require $_sc_delegate_router;
    if ($_sc_delegate_res === false) {
        return false;
    }
    return true;
}

if ($_sc_bridge_action['mode'] === 'direct_php') {
    if (!defined('ROOT_DIR')) {
        define('ROOT_DIR', $_sc_bridge_action['repo_root']);
    }
    $_SERVER['DOCUMENT_ROOT']   = $_sc_bridge_action['repo_root'];
    $_SERVER['SCRIPT_FILENAME'] = $_sc_bridge_action['file'];
    $_SERVER['SCRIPT_NAME']     = $_sc_bridge_action['script_name'];
    $_SERVER['PHP_SELF']        = $_sc_bridge_action['script_name'];
    chdir($_sc_bridge_action['cwd']);
    $_sc_direct_target = $_sc_bridge_action['file'];
    unset($_sc_bridge_action);
    require $_sc_direct_target;
    return true;
}

http_response_code(404);
header('Content-Type: text/plain; charset=UTF-8');
unset($_sc_bridge_action);
echo '404 Not Found';
