<?php
/**
 * Sea College Dive Club — Admin CMS Authentication, Session Idle Timeout,
 * CSRF Verification, SQLite IP Rate-Limiting & Protected First-Time Bootstrap.
 */
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/cms_bridge.php';

if (!defined('SC_CMS_SESSION_IDLE_TTL')) {
    define('SC_CMS_SESSION_IDLE_TTL', 1800); // 30 minutes idle timeout
}
if (!defined('SC_CMS_RATE_LIMIT_MAX_ATTEMPTS')) {
    define('SC_CMS_RATE_LIMIT_MAX_ATTEMPTS', 5); // 5 failed attempts -> HTTP 429 on 6th attempt
}
if (!defined('SC_CMS_RATE_LIMIT_WINDOW_SEC')) {
    define('SC_CMS_RATE_LIMIT_WINDOW_SEC', 900); // 15 minutes (900s) window & lockout
}
if (!defined('SC_CMS_MIN_PASSWORD_LEN')) {
    define('SC_CMS_MIN_PASSWORD_LEN', 8); // 8..72 bytes (avoids silent bcrypt truncation)
}
if (!defined('SC_CMS_MAX_PASSWORD_LEN')) {
    define('SC_CMS_MAX_PASSWORD_LEN', 72);
}

/**
 * Emit strict `noindex, nofollow, noarchive` and `no-store` cache headers on `/admin` and `admin_api.php`.
 */
function sc_cms_send_admin_headers(): void
{
    if (headers_sent()) {
        return;
    }
    @header_remove('X-Powered-By');
    header('X-Robots-Tag: noindex, nofollow, noarchive');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: same-origin');
}

/**
 * Ensure `$_SESSION` array exists after `sc_ensure_session()` (including CLI test harnesses).
 */
function sc_cms_ensure_session_store(): void
{
    sc_ensure_session();
    if (!isset($_SESSION) || !is_array($_SESSION)) {
        $_SESSION = [];
    }
}

/**
 * Validate that `$candidate` matches the active PHP session's stored `sc_admin_csrf` token,
 * per-session CSPRNG nonce, `session_id()`, `sc_app_secret()`, and `86400`s timestamp window.
 */
function sc_cms_is_valid_session_csrf(string $candidate): bool
{
    if ($candidate === '' || !str_contains($candidate, '.')) {
        return false;
    }
    $stored = $_SESSION['sc_admin_csrf'] ?? '';
    $nonce  = $_SESSION['sc_admin_csrf_nonce'] ?? '';
    if (!is_string($stored) || $stored === '' || !is_string($nonce) || strlen($nonce) < 32) {
        return false;
    }
    if (!hash_equals($stored, $candidate)) {
        return false;
    }
    [$tsStr, $sig] = explode('.', $candidate, 2);
    if ($tsStr === '' || !ctype_digit($tsStr) || strlen($sig) !== 64 || !ctype_xdigit($sig)) {
        return false;
    }
    $ts = (int) $tsStr;
    if (abs(time() - $ts) > 86400) {
        return false;
    }
    $sid = (string) session_id();
    $expectedSig = hash_hmac('sha256', 'sc_admin_csrf|' . $sid . '|' . $nonce . '|' . $tsStr, sc_app_secret());
    return hash_equals($expectedSig, $sig);
}

/**
 * Mint and store a fresh session-bound Admin CSRF token (called on initial session and after session_regenerate_id).
 */
function sc_cms_rotate_csrf_token(): string
{
    sc_cms_ensure_session_store();
    $nonce = bin2hex(random_bytes(32));
    $ts = (string) time();
    $sid = (string) session_id();
    $sig = hash_hmac('sha256', 'sc_admin_csrf|' . $sid . '|' . $nonce . '|' . $ts, sc_app_secret());
    $tok = $ts . '.' . $sig;
    $_SESSION['sc_admin_csrf_nonce'] = $nonce;
    $_SESSION['sc_admin_csrf'] = $tok;
    return $tok;
}

/**
 * Return an active session-bound HMAC CSRF token for Admin UI & API calls.
 */
function sc_cms_csrf_token(): string
{
    sc_cms_ensure_session_store();
    $stored = $_SESSION['sc_admin_csrf'] ?? '';
    if (is_string($stored) && $stored !== '' && sc_cms_is_valid_session_csrf($stored)) {
        return $stored;
    }
    return sc_cms_rotate_csrf_token();
}

/**
 * Verify Origin / Referer headers (rejecting `Origin: null`, `file://`, and cross-origin hosts)
 * and verify session-bound Admin CSRF token from `$input`, `X-CSRF-Token`, or `$_POST['csrf_token']`.
 * NEVER falls back to sessionless public `csrf_verify()`.
 *
 * @param string|array<string,mixed>|null $input
 */
function sc_cms_verify_csrf(string|array|null $input = null): bool
{
    sc_cms_ensure_session_store();

    $rawHttpHost = is_string($_SERVER['HTTP_HOST'] ?? null) ? trim($_SERVER['HTTP_HOST']) : '';
    $reqHost = strtolower((string) preg_replace('/:\d+$/', '', $rawHttpHost));
    if ($reqHost !== '' && preg_match('/[\x00-\x20\x7f\/\\\\@]/', $reqHost)) {
        $reqHost = '';
    }
    $siteHost = strtolower((string) parse_url(SITE_URL, PHP_URL_HOST));

    $loopbackHosts = ['127.0.0.1', 'localhost', '[::1]', '::1'];
    $rawRemote = is_string($_SERVER['REMOTE_ADDR'] ?? null) ? trim($_SERVER['REMOTE_ADDR']) : '';
    $isLoopbackContext = in_array($reqHost, $loopbackHosts, true)
        || in_array($siteHost, $loopbackHosts, true)
        || ((PHP_SAPI === 'cli' || PHP_SAPI === 'cli-server')
            && ($reqHost === '' || in_array($reqHost, $loopbackHosts, true))
            && ($rawRemote === '' || in_array($rawRemote, ['127.0.0.1', '::1'], true)));

    $baseHosts = [
        $reqHost,
        $siteHost,
        'seacollegediveclub.com',
        'www.seacollegediveclub.com',
    ];
    if ($isLoopbackContext) {
        $baseHosts[] = '127.0.0.1';
        $baseHosts[] = 'localhost';
        $baseHosts[] = '[::1]';
    }
    $allowedHosts = array_values(array_unique(array_filter($baseHosts)));

    if (array_key_exists('HTTP_ORIGIN', $_SERVER)) {
        if (!is_string($_SERVER['HTTP_ORIGIN'])) {
            return false;
        }
        $rawOrigin = trim($_SERVER['HTTP_ORIGIN']);
        if ($rawOrigin !== '') {
            if (preg_match('/[\x00-\x20\x7f]/', $rawOrigin) || str_contains($rawOrigin, '@')) {
                return false;
            }
            $parts = parse_url($rawOrigin);
            if (!is_array($parts)) {
                return false;
            }
            $scheme = strtolower((string) ($parts['scheme'] ?? ''));
            if (!in_array($scheme, ['http', 'https'], true)) {
                return false;
            }
            if (isset($parts['user']) || isset($parts['pass'])) {
                return false;
            }
            if (($parts['path'] ?? '') !== '' || isset($parts['query']) || isset($parts['fragment'])) {
                return false;
            }
            $originHost = strtolower((string) ($parts['host'] ?? ''));
            if ($originHost === '' || !in_array($originHost, $allowedHosts, true)) {
                return false;
            }
        }
    }

    $hasNonEmptyOrigin = isset($_SERVER['HTTP_ORIGIN']) && is_string($_SERVER['HTTP_ORIGIN']) && trim($_SERVER['HTTP_ORIGIN']) !== '';
    if (!$hasNonEmptyOrigin && array_key_exists('HTTP_REFERER', $_SERVER)) {
        if (!is_string($_SERVER['HTTP_REFERER'])) {
            return false;
        }
        $rawReferer = trim($_SERVER['HTTP_REFERER']);
        if ($rawReferer !== '') {
            if (preg_match('/[\x00-\x1f\x7f]/', $rawReferer)) {
                return false;
            }
            if (preg_match('#^[a-z][a-z0-9+.\-]*://([^/?\#]*)#i', $rawReferer, $refAuth) && (str_contains($refAuth[1], '@') || preg_match('/\s/', $refAuth[1]))) {
                return false;
            }
            $refParts = parse_url($rawReferer);
            if (!is_array($refParts)) {
                return false;
            }
            $refScheme = strtolower((string) ($refParts['scheme'] ?? ''));
            if (!in_array($refScheme, ['http', 'https'], true)) {
                return false;
            }
            if (isset($refParts['user']) || isset($refParts['pass'])) {
                return false;
            }
            $refHost = strtolower((string) ($refParts['host'] ?? ''));
            if ($refHost === '' || !in_array($refHost, $allowedHosts, true)) {
                return false;
            }
        }
    }

    $candidate = '';
    if (is_string($input) && trim($input) !== '') {
        $candidate = trim($input);
    } elseif (!empty($_SERVER['HTTP_X_CSRF_TOKEN']) && is_string($_SERVER['HTTP_X_CSRF_TOKEN'])) {
        $candidate = trim($_SERVER['HTTP_X_CSRF_TOKEN']);
    } elseif (is_array($input) && !empty($input['csrf_token']) && is_string($input['csrf_token'])) {
        $candidate = trim($input['csrf_token']);
    } elseif (!empty($_POST['csrf_token']) && is_string($_POST['csrf_token'])) {
        $candidate = trim($_POST['csrf_token']);
    }

    return $candidate !== '' && sc_cms_is_valid_session_csrf($candidate);
}

/**
 * Compute HMAC-hashed client IP bucket for brute-force rate limiting.
 * Never trusts client-spoofable forwarding headers (`CF-Connecting-IP` / `X-Forwarded-For`)
 * unless running in `cli` / `cli-server` AND `REMOTE_ADDR` is local loopback (`127.0.0.1` / `::1`).
 */
function sc_cms_client_ip_hash(): string
{
    $rawRemote = is_string($_SERVER['REMOTE_ADDR'] ?? null) ? trim($_SERVER['REMOTE_ADDR']) : '';
    $effectiveRemote = ($rawRemote === '' && PHP_SAPI === 'cli')
        ? '127.0.0.1'
        : ($rawRemote !== '' ? $rawRemote : '0.0.0.0');
    $ip = $effectiveRemote;

    $isLocalLoopback = (PHP_SAPI === 'cli' || PHP_SAPI === 'cli-server')
        && in_array($effectiveRemote, ['127.0.0.1', '::1'], true);

    if ($isLocalLoopback && isset($_SERVER['HTTP_X_FORWARDED_FOR']) && is_string($_SERVER['HTTP_X_FORWARDED_FOR']) && $_SERVER['HTTP_X_FORWARDED_FOR'] !== '') {
        $parts = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
        $first = trim($parts[0]);
        if (filter_var($first, FILTER_VALIDATE_IP) !== false) {
            $ip = $first;
        }
    } elseif ($isLocalLoopback && isset($_SERVER['HTTP_X_REAL_IP']) && is_string($_SERVER['HTTP_X_REAL_IP']) && $_SERVER['HTTP_X_REAL_IP'] !== '') {
        $real = trim($_SERVER['HTTP_X_REAL_IP']);
        if (filter_var($real, FILTER_VALIDATE_IP) !== false) {
            $ip = $real;
        }
    }

    return substr(hash_hmac('sha256', $ip, sc_app_secret()), 0, 32);
}

/**
 * Retrieve stored `ADMIN_PASSWORD_HASH` (from `sc_cms_secrets_path()`, or env fallback when not under `SC_SECRETS_FILE`).
 */
function sc_cms_get_password_hash(): string
{
    $secrets = sc_cms_load_secrets();
    $rawHash = $secrets['ADMIN_PASSWORD_HASH'] ?? '';
    $hash = is_string($rawHash) ? trim($rawHash) : '';
    if ($hash === '' && (!is_string(getenv('SC_SECRETS_FILE')) || trim((string) getenv('SC_SECRETS_FILE')) === '')) {
        $envHash = getenv('ADMIN_PASSWORD_HASH');
        if (is_string($envHash) && trim($envHash) !== '') {
            $hash = trim($envHash);
        }
    }
    return $hash;
}

/**
 * True iff a valid bcrypt/argon2 `ADMIN_PASSWORD_HASH` is configured.
 */
function sc_cms_has_password_configured(): bool
{
    $hash = sc_cms_get_password_hash();
    if (strlen($hash) < 50) {
        return false;
    }
    return str_starts_with($hash, '$2y$')
        || str_starts_with($hash, '$2b$')
        || str_starts_with($hash, '$2a$')
        || str_starts_with($hash, '$argon2');
}

/**
 * True iff `ADMIN_PASSWORD_HASH` is NOT yet set AND `sc_cms_secrets_path()` contains at least one
 * non-empty allowlisted verification secret (enabling protected first-time web setup without open takeover).
 */
function sc_cms_can_web_setup(): bool
{
    if (sc_cms_has_password_configured()) {
        return false;
    }
    $path = sc_cms_secrets_path();
    if (!is_file($path)) {
        return false;
    }
    $secrets = sc_cms_load_secrets();
    $apiSecretKeys = [
        'ADMIN_SETUP_TOKEN',
        'PRICE_SYNC_SECRET',
        'META_CAPI_TOKEN',
        'META_ACCESS_TOKEN',
        'META_APP_SECRET',
        'GOOGLE_PLACES_API_KEY',
        'TRIPADVISOR_API_KEY',
        'GEMINI_API_KEY',
        'GBP_CLIENT_SECRET',
        'GBP_REFRESH_TOKEN',
        'SEMRUSH_API_KEY',
    ];
    foreach ($apiSecretKeys as $k) {
        $val = is_scalar($secrets[$k] ?? null) && !is_bool($secrets[$k]) ? trim((string) $secrets[$k]) : '';
        if (strlen($val) >= 16) {
            return true;
        }
    }
    $smtpRaw = $secrets['SMTP_PASS'] ?? '';
    if (is_scalar($smtpRaw) && !is_bool($smtpRaw) && strlen(trim((string) $smtpRaw)) >= 12) {
        return true;
    }
    $shaRaw = $secrets['PRICE_SYNC_TOKEN_SHA256'] ?? '';
    $sha = is_scalar($shaRaw) && !is_bool($shaRaw) ? strtolower(trim((string) $shaRaw)) : '';
    if (strlen($sha) === 64 && ctype_xdigit($sha)) {
        return true;
    }
    return false;
}

/**
 * Verify `$token` against allowlisted non-empty secrets in `config/secrets.php`
 * (NEVER matches public/non-secret values such as `SITE_URL`, `SITE_ENV`, `SMTP_HOST`, or `CRM_WEBHOOK_URL`).
 */
function sc_cms_verify_setup_token(string $token): bool
{
    if (sc_cms_has_password_configured()) {
        return false;
    }
    $token = trim($token);
    if ($token === '' || strlen($token) < 12) {
        return false;
    }

    $secrets = sc_cms_load_secrets();
    $apiSecretKeys = [
        'ADMIN_SETUP_TOKEN',
        'PRICE_SYNC_SECRET',
        'META_CAPI_TOKEN',
        'META_ACCESS_TOKEN',
        'META_APP_SECRET',
        'GOOGLE_PLACES_API_KEY',
        'TRIPADVISOR_API_KEY',
        'GEMINI_API_KEY',
        'GBP_CLIENT_SECRET',
        'GBP_REFRESH_TOKEN',
        'SEMRUSH_API_KEY',
    ];
    foreach ($apiSecretKeys as $k) {
        $cand = is_scalar($secrets[$k] ?? null) && !is_bool($secrets[$k]) ? trim((string) $secrets[$k]) : '';
        if (strlen($cand) >= 16 && hash_equals($cand, $token)) {
            return true;
        }
    }

    $smtpPass = is_scalar($secrets['SMTP_PASS'] ?? null) && !is_bool($secrets['SMTP_PASS']) ? trim((string) $secrets['SMTP_PASS']) : '';
    if (strlen($smtpPass) >= 12 && hash_equals($smtpPass, $token)) {
        return true;
    }

    $hasHermeticSecretsEnv = (PHP_SAPI === 'cli' || PHP_SAPI === 'cli-server')
        && is_string(getenv('SC_SECRETS_FILE'))
        && trim((string) getenv('SC_SECRETS_FILE')) !== '';
    $rawExpectedSha = $secrets['PRICE_SYNC_TOKEN_SHA256']
        ?? (!$hasHermeticSecretsEnv && defined('PRICE_SYNC_TOKEN_SHA256') ? PRICE_SYNC_TOKEN_SHA256 : '');
    $expectedSha = is_scalar($rawExpectedSha) && !is_bool($rawExpectedSha) ? strtolower(trim((string) $rawExpectedSha)) : '';
    if (strlen($token) >= 24 && strlen($expectedSha) === 64 && ctype_xdigit($expectedSha) && hash_equals($expectedSha, hash('sha256', $token))) {
        return true;
    }

    return false;
}

/**
 * Normalize rate-limit SQLite bucket key.
 */
function sc_cms_rate_bucket(string $ipHash = ''): string
{
    $resolved = $ipHash !== '' ? $ipHash : sc_cms_client_ip_hash();
    return str_starts_with($resolved, 'admin_login:') ? $resolved : ('admin_login:' . $resolved);
}

/**
 * Check brute-force rate limit status for `$ipHash` without creating SQLite DB if no failures exist yet.
 * Retries briefly on transient `SQLITE_BUSY` and fails closed on unrecoverable lock errors.
 *
 * @return array{allowed:bool,remaining:int,retry_after:int,attempts:int}
 */
function sc_cms_rate_limit_check(string $ipHash = ''): array
{
    $dbFile = sc_cms_storage_dir() . '/cms.sqlite3';
    if (!is_file($dbFile)) {
        return [
            'allowed'     => true,
            'remaining'   => SC_CMS_RATE_LIMIT_MAX_ATTEMPTS,
            'retry_after' => 0,
            'attempts'    => 0,
        ];
    }

    $bucketKey = sc_cms_rate_bucket($ipHash);
    $now = time();
    $lastErr = null;

    for ($try = 0; $try < 6; $try++) {
        try {
            $pdo = sc_cms_pdo();
            $stmt = $pdo->prepare('SELECT attempts, window_started_at, locked_until FROM cms_rate_limits WHERE bucket_key = ? LIMIT 1');
            $stmt->execute([$bucketKey]);
            $row = $stmt->fetch();
            if (!is_array($row)) {
                return [
                    'allowed'     => true,
                    'remaining'   => SC_CMS_RATE_LIMIT_MAX_ATTEMPTS,
                    'retry_after' => 0,
                    'attempts'    => 0,
                ];
            }

            $attempts = (int) $row['attempts'];
            $windowStart = (int) $row['window_started_at'];
            $lockedUntil = (int) $row['locked_until'];

            if ($lockedUntil > $now) {
                return [
                    'allowed'     => false,
                    'remaining'   => 0,
                    'retry_after' => max(1, $lockedUntil - $now),
                    'attempts'    => $attempts,
                ];
            }

            if (($lockedUntil > 0 && $lockedUntil <= $now) || ($now - $windowStart) >= SC_CMS_RATE_LIMIT_WINDOW_SEC) {
                return [
                    'allowed'     => true,
                    'remaining'   => SC_CMS_RATE_LIMIT_MAX_ATTEMPTS,
                    'retry_after' => 0,
                    'attempts'    => 0,
                ];
            }

            if ($attempts >= SC_CMS_RATE_LIMIT_MAX_ATTEMPTS) {
                $retry = max(1, SC_CMS_RATE_LIMIT_WINDOW_SEC - ($now - $windowStart));
                return [
                    'allowed'     => false,
                    'remaining'   => 0,
                    'retry_after' => $retry,
                    'attempts'    => $attempts,
                ];
            }

            return [
                'allowed'     => true,
                'remaining'   => max(0, SC_CMS_RATE_LIMIT_MAX_ATTEMPTS - $attempts),
                'retry_after' => 0,
                'attempts'    => $attempts,
            ];
        } catch (\Throwable $e) {
            $lastErr = $e;
            usleep(random_int(15000, 40000));
        }
    }

    if ($lastErr !== null) {
        error_log('CMS rate limit check error: ' . $lastErr->getMessage());
    }
    return [
        'allowed'     => false,
        'remaining'   => 0,
        'retry_after' => 5,
        'attempts'    => SC_CMS_RATE_LIMIT_MAX_ATTEMPTS,
    ];
}

/**
 * Atomically record a failed login/setup attempt in SQLite `cms_rate_limits`
 * using `BEGIN IMMEDIATE` + single-statement `ON CONFLICT(bucket_key) DO UPDATE`
 * with explicit `PDO::PARAM_INT` bindings and `CAST(... AS INTEGER)` expressions
 * so SQLite always performs integer comparisons across window/lockout resets.
 *
 * @return array{allowed:bool,remaining:int,retry_after:int,attempts:int}
 */
function sc_cms_rate_limit_record_failure(string $ipHash = ''): array
{
    $bucketKey = sc_cms_rate_bucket($ipHash);
    $win = SC_CMS_RATE_LIMIT_WINDOW_SEC;
    $maxAtt = SC_CMS_RATE_LIMIT_MAX_ATTEMPTS;
    $lastErr = null;

    for ($try = 0; $try < 10; $try++) {
        $pdo = null;
        try {
            $now = time();
            $pdo = sc_cms_pdo();
            $pdo->exec('BEGIN IMMEDIATE');

            $initLock = (1 >= $maxAtt) ? ($now + $win) : 0;
            $up = $pdo->prepare(
                'INSERT INTO cms_rate_limits (bucket_key, attempts, window_started_at, locked_until)
                 VALUES (:bk, 1, CAST(:now AS INTEGER), CAST(:init_lu AS INTEGER))
                 ON CONFLICT(bucket_key) DO UPDATE SET
                     window_started_at = CASE
                         WHEN (cms_rate_limits.locked_until <= CAST(:now AS INTEGER)
                               AND (cms_rate_limits.locked_until > 0
                                    OR (CAST(:now AS INTEGER) - cms_rate_limits.window_started_at) >= CAST(:win AS INTEGER)))
                         THEN CAST(:now AS INTEGER)
                         ELSE cms_rate_limits.window_started_at
                     END,
                     attempts = CASE
                         WHEN (cms_rate_limits.locked_until <= CAST(:now AS INTEGER)
                               AND (cms_rate_limits.locked_until > 0
                                    OR (CAST(:now AS INTEGER) - cms_rate_limits.window_started_at) >= CAST(:win AS INTEGER)))
                         THEN 1
                         ELSE cms_rate_limits.attempts + 1
                     END,
                     locked_until = CASE
                         WHEN (cms_rate_limits.locked_until <= CAST(:now AS INTEGER)
                               AND (cms_rate_limits.locked_until > 0
                                    OR (CAST(:now AS INTEGER) - cms_rate_limits.window_started_at) >= CAST(:win AS INTEGER)))
                         THEN CAST(:init_lu AS INTEGER)
                         WHEN (cms_rate_limits.attempts + 1) >= CAST(:max_att AS INTEGER)
                         THEN MAX(cms_rate_limits.locked_until, CAST(:now AS INTEGER) + CAST(:win AS INTEGER))
                         ELSE cms_rate_limits.locked_until
                     END'
            );
            $up->bindValue(':bk', $bucketKey, \PDO::PARAM_STR);
            $up->bindValue(':now', $now, \PDO::PARAM_INT);
            $up->bindValue(':win', $win, \PDO::PARAM_INT);
            $up->bindValue(':max_att', $maxAtt, \PDO::PARAM_INT);
            $up->bindValue(':init_lu', $initLock, \PDO::PARAM_INT);
            $up->execute();

            $sel = $pdo->prepare('SELECT attempts, window_started_at, locked_until FROM cms_rate_limits WHERE bucket_key = :bk LIMIT 1');
            $sel->bindValue(':bk', $bucketKey, \PDO::PARAM_STR);
            $sel->execute();
            $row = $sel->fetch();

            if (random_int(1, 10) === 1) {
                $prune = $pdo->prepare(
                    'DELETE FROM cms_rate_limits
                     WHERE locked_until < CAST(:p_now AS INTEGER)
                       AND window_started_at < CAST(:p_cutoff AS INTEGER)'
                );
                $prune->bindValue(':p_now', $now, \PDO::PARAM_INT);
                $prune->bindValue(':p_cutoff', $now - 86400, \PDO::PARAM_INT);
                $prune->execute();
            }

            $pdo->exec('COMMIT');

            $attempts = is_array($row) ? (int) $row['attempts'] : 1;
            $lockedUntil = is_array($row) ? (int) $row['locked_until'] : 0;

            return [
                'allowed'     => $attempts < $maxAtt && $lockedUntil <= $now,
                'remaining'   => max(0, $maxAtt - $attempts),
                'retry_after' => $lockedUntil > $now ? max(1, $lockedUntil - $now) : ($attempts >= $maxAtt ? $win : 0),
                'attempts'    => $attempts,
            ];
        } catch (\Throwable $e) {
            if ($pdo instanceof \PDO && $pdo->inTransaction()) {
                try {
                    $pdo->exec('ROLLBACK');
                } catch (\Throwable) {
                }
            }
            $lastErr = $e;
            usleep(random_int(20000, 60000));
        }
    }

    if ($lastErr !== null) {
        error_log('CMS rate limit record error: ' . $lastErr->getMessage());
    }
    return [
        'allowed'     => false,
        'remaining'   => 0,
        'retry_after' => 60,
        'attempts'    => $maxAtt,
    ];
}

/**
 * Clear rate-limit bucket upon successful authentication.
 */
function sc_cms_rate_limit_clear(string $ipHash = ''): void
{
    $dbFile = sc_cms_storage_dir() . '/cms.sqlite3';
    if (!is_file($dbFile)) {
        return;
    }
    for ($try = 0; $try < 5; $try++) {
        try {
            $pdo = sc_cms_pdo();
            $stmt = $pdo->prepare('DELETE FROM cms_rate_limits WHERE bucket_key = ?');
            $stmt->execute([sc_cms_rate_bucket($ipHash)]);
            return;
        } catch (\Throwable $e) {
            if ($try === 4) {
                error_log('CMS rate limit clear error: ' . $e->getMessage());
            } else {
                usleep(random_int(15000, 35000));
            }
        }
    }
}

/**
 * Serialize concurrent authentication attempts per IP bucket using an exclusive advisory file lock (`flock`).
 * Called ONLY on active `POST` auth/setup write paths (never on read-only GETs, preserving zero read-only writes)
 * and never `unlink()`s an active locked inode.
 *
 * @template T
 * @param callable():T $callback
 * @return T
 */
function sc_cms_with_rate_limit_lock(string $ipHash, callable $callback): mixed
{
    $lockDir = sc_cms_ensure_storage_dir() . '/.locks';
    if (!is_dir($lockDir)) {
        @mkdir($lockDir, 0750, true);
    }
    $safeKey = substr(hash('sha256', sc_cms_rate_bucket($ipHash)), 0, 32);
    $lockFile = $lockDir . '/rl_' . $safeKey . '.lock';
    $fp = @fopen($lockFile, 'c');
    if ($fp === false) {
        return $callback();
    }
    if (!@flock($fp, LOCK_EX)) {
        @fclose($fp);
        return $callback();
    }
    @chmod($lockFile, 0600);
    try {
        return $callback();
    } finally {
        @flock($fp, LOCK_UN);
        @fclose($fp);
    }
}

/**
 * Verify admin password with rate-limiting, session regeneration, and audit logging.
 *
 * @return array<string,mixed>
 */
function sc_cms_login(string $password): array
{
    sc_cms_ensure_session_store();
    $ipHash = sc_cms_client_ip_hash();

    $rl = sc_cms_rate_limit_check($ipHash);
    if (!$rl['allowed']) {
        return [
            'ok'          => false,
            'status'      => 429,
            'error'       => 'Too many failed login attempts. Please wait before trying again.',
            'retry_after' => $rl['retry_after'],
        ];
    }

    if (!sc_cms_has_password_configured()) {
        return [
            'ok'          => false,
            'status'      => 503,
            'error'       => 'Admin password has not been configured yet.',
            'needs_setup' => true,
        ];
    }

    $verdict = sc_cms_with_rate_limit_lock($ipHash, static function () use ($ipHash, $password): array {
        $rlInner = sc_cms_rate_limit_check($ipHash);
        if (!$rlInner['allowed']) {
            return [
                'state'       => 'locked',
                'retry_after' => $rlInner['retry_after'],
            ];
        }
        $hash = sc_cms_get_password_hash();
        if ($hash === '' || $password === '' || strlen($password) > 1024 || str_contains($password, "\0") || !password_verify($password, $hash)) {
            $after = sc_cms_rate_limit_record_failure($ipHash);
            return [
                'state' => 'failed',
                'after' => $after,
            ];
        }
        sc_cms_rate_limit_clear($ipHash);
        return ['state' => 'ok'];
    });

    if ($verdict['state'] === 'locked') {
        return [
            'ok'          => false,
            'status'      => 429,
            'error'       => 'Too many failed login attempts. Please wait before trying again.',
            'retry_after' => max(1, (int) ($verdict['retry_after'] ?? SC_CMS_RATE_LIMIT_WINDOW_SEC)),
        ];
    }

    if ($verdict['state'] === 'failed') {
        /** @var array{allowed:bool,remaining:int,retry_after:int,attempts:int} $after */
        $after = $verdict['after'];
        sc_cms_audit('auth.login_failed', 'auth', 'Failed admin password attempt');
        if ($after['attempts'] > SC_CMS_RATE_LIMIT_MAX_ATTEMPTS) {
            return [
                'ok'          => false,
                'status'      => 429,
                'error'       => 'Too many failed login attempts. Please wait before trying again.',
                'retry_after' => max(1, (int) $after['retry_after']),
            ];
        }
        return [
            'ok'                 => false,
            'status'             => 401,
            'error'              => 'Invalid password.',
            'remaining_attempts' => $after['remaining'],
        ];
    }

    if (!headers_sent() && session_status() === PHP_SESSION_ACTIVE) {
        @session_regenerate_id(true);
    }

    $now = time();
    $_SESSION['sc_admin_auth'] = true;
    $_SESSION['sc_admin_actor'] = 'admin';
    $_SESSION['sc_admin_login_at'] = $now;
    $_SESSION['sc_admin_last_active'] = $now;
    $tok = sc_cms_rotate_csrf_token();

    sc_cms_audit('auth.login', 'auth', 'Admin signed in successfully');

    return [
        'ok'            => true,
        'status'        => 200,
        'authenticated' => true,
        'csrf_token'    => $tok,
    ];
}

/**
 * Protected first-time password bootstrap (gated by existing secret in `config/secrets.php`).
 *
 * @return array<string,mixed>
 */
function sc_cms_setup_password(string $setupToken, string $newPassword, ?string $confirmPassword = null): array
{
    sc_cms_ensure_session_store();

    if (sc_cms_has_password_configured()) {
        return [
            'ok'     => false,
            'status' => 403,
            'error'  => 'Admin password is already configured.',
        ];
    }

    $ipHash = sc_cms_client_ip_hash();
    $rl = sc_cms_rate_limit_check($ipHash);
    if (!$rl['allowed']) {
        return [
            'ok'          => false,
            'status'      => 429,
            'error'       => 'Too many failed verification attempts. Please wait before trying again.',
            'retry_after' => $rl['retry_after'],
        ];
    }

    $verdict = sc_cms_with_rate_limit_lock($ipHash, static function () use ($ipHash, $setupToken, $newPassword, $confirmPassword): array {
        if (sc_cms_has_password_configured()) {
            return [
                'ok'     => false,
                'status' => 403,
                'error'  => 'Admin password is already configured.',
            ];
        }
        $rlInner = sc_cms_rate_limit_check($ipHash);
        if (!$rlInner['allowed']) {
            return [
                'ok'          => false,
                'status'      => 429,
                'error'       => 'Too many failed verification attempts. Please wait before trying again.',
                'retry_after' => $rlInner['retry_after'],
            ];
        }

        if (str_contains($setupToken, "\0") || !sc_cms_verify_setup_token($setupToken)) {
            $after = sc_cms_rate_limit_record_failure($ipHash);
            return [
                'ok'    => false,
                'state' => 'bad_token',
                'after' => $after,
            ];
        }

        if (str_contains($newPassword, "\0") || ($confirmPassword !== null && str_contains($confirmPassword, "\0"))) {
            return [
                'ok'     => false,
                'status' => 422,
                'error'  => 'Admin password must not contain null characters.',
            ];
        }

        if ($confirmPassword !== null && $newPassword !== $confirmPassword) {
            return [
                'ok'     => false,
                'status' => 422,
                'error'  => 'Password confirmation does not match.',
            ];
        }

        if (trim($newPassword) === '' || strlen($newPassword) < SC_CMS_MIN_PASSWORD_LEN || strlen($newPassword) > SC_CMS_MAX_PASSWORD_LEN) {
            return [
                'ok'     => false,
                'status' => 422,
                'error'  => 'Admin password must be between ' . SC_CMS_MIN_PASSWORD_LEN . ' and ' . SC_CMS_MAX_PASSWORD_LEN . ' characters.',
            ];
        }

        $newHash = password_hash($newPassword, PASSWORD_BCRYPT, ['cost' => 12]);
        if (!sc_cms_update_secrets(['ADMIN_PASSWORD_HASH' => $newHash])) {
            return [
                'ok'     => false,
                'status' => 500,
                'error'  => 'Failed to write ADMIN_PASSWORD_HASH to secrets.php.',
            ];
        }

        sc_cms_rate_limit_clear($ipHash);
        return ['ok' => true];
    });

    if (empty($verdict['ok'])) {
        if (($verdict['state'] ?? '') === 'bad_token') {
            /** @var array{allowed:bool,remaining:int,retry_after:int,attempts:int} $after */
            $after = $verdict['after'];
            sc_cms_audit('auth.setup_failed', 'auth', 'Invalid setup verification secret');
            if ($after['attempts'] > SC_CMS_RATE_LIMIT_MAX_ATTEMPTS) {
                return [
                    'ok'          => false,
                    'status'      => 429,
                    'error'       => 'Too many failed verification attempts. Please wait before trying again.',
                    'retry_after' => max(1, (int) $after['retry_after']),
                ];
            }
            return [
                'ok'                 => false,
                'status'             => 403,
                'error'              => 'Invalid verification secret token.',
                'remaining_attempts' => $after['remaining'],
            ];
        }
        return $verdict;
    }

    if (!headers_sent() && session_status() === PHP_SESSION_ACTIVE) {
        @session_regenerate_id(true);
    }

    $now = time();
    $_SESSION['sc_admin_auth'] = true;
    $_SESSION['sc_admin_actor'] = 'admin';
    $_SESSION['sc_admin_login_at'] = $now;
    $_SESSION['sc_admin_last_active'] = $now;
    $tok = sc_cms_rotate_csrf_token();

    sc_cms_audit('auth.setup', 'auth', 'Completed initial ADMIN_PASSWORD_HASH setup');

    return [
        'ok'            => true,
        'status'        => 200,
        'authenticated' => true,
        'csrf_token'    => $tok,
    ];
}

/**
 * Destroy admin session state and rotate session ID + session-bound CSRF token.
 */
function sc_cms_logout(): void
{
    sc_cms_ensure_session_store();
    if (!empty($_SESSION['sc_admin_auth'])) {
        sc_cms_audit('auth.logout', 'auth', 'Admin signed out');
    }
    unset($_SESSION['sc_admin_auth'], $_SESSION['sc_admin_actor'], $_SESSION['sc_admin_login_at'], $_SESSION['sc_admin_last_active']);
    if (!headers_sent() && session_status() === PHP_SESSION_ACTIVE) {
        @session_regenerate_id(true);
    }
    sc_cms_rotate_csrf_token();
}

/**
 * Check whether current session is authenticated and within the 30-minute idle timeout window.
 */
function sc_cms_is_authenticated(): bool
{
    sc_ensure_session();
    if (empty($_SESSION['sc_admin_auth']) || $_SESSION['sc_admin_auth'] !== true) {
        return false;
    }
    if (!sc_cms_has_password_configured()) {
        unset($_SESSION['sc_admin_auth'], $_SESSION['sc_admin_actor'], $_SESSION['sc_admin_login_at'], $_SESSION['sc_admin_last_active']);
        return false;
    }
    $now = time();
    $lastActive = (int) ($_SESSION['sc_admin_last_active'] ?? 0);
    if ($lastActive <= 0 || ($now - $lastActive) > SC_CMS_SESSION_IDLE_TTL) {
        unset($_SESSION['sc_admin_auth'], $_SESSION['sc_admin_actor'], $_SESSION['sc_admin_login_at'], $_SESSION['sc_admin_last_active']);
        return false;
    }
    $_SESSION['sc_admin_last_active'] = $now;
    return true;
}

/**
 * Enforce admin authentication on API endpoints (`401` JSON) or HTML views (`302` -> `/admin`).
 */
function sc_cms_require_auth(bool $json = true): void
{
    sc_cms_send_admin_headers();
    if (sc_cms_is_authenticated()) {
        return;
    }
    if ($json) {
        http_response_code(401);
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode([
            'ok'            => false,
            'authenticated' => false,
            'auth_required' => true,
            'error'         => 'Authentication required or session expired.',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
        exit;
    }
    http_response_code(302);
    if (!headers_sent()) {
        header('Location: /admin');
    }
    exit;
}

/**
 * Rotate admin password for an authenticated admin session.
 *
 * @return array<string,mixed>
 */
function sc_cms_change_password(string $currentPassword, string $newPassword, ?string $confirmPassword = null): array
{
    if (!sc_cms_is_authenticated()) {
        return [
            'ok'     => false,
            'status' => 401,
            'error'  => 'Authentication required.',
        ];
    }

    $hash = sc_cms_get_password_hash();
    if ($hash === '' || $currentPassword === '' || strlen($currentPassword) > 1024 || str_contains($currentPassword, "\0") || !password_verify($currentPassword, $hash)) {
        sc_cms_audit('auth.password_change_failed', 'auth', 'Failed password change: current password mismatch');
        return [
            'ok'     => false,
            'status' => 401,
            'error'  => 'Current password is incorrect.',
        ];
    }

    if (str_contains($newPassword, "\0") || ($confirmPassword !== null && str_contains($confirmPassword, "\0"))) {
        return [
            'ok'     => false,
            'status' => 422,
            'error'  => 'New password must not contain null characters.',
        ];
    }

    if ($confirmPassword !== null && $newPassword !== $confirmPassword) {
        return [
            'ok'     => false,
            'status' => 422,
            'error'  => 'New password confirmation does not match.',
        ];
    }

    if (trim($newPassword) === '' || strlen($newPassword) < SC_CMS_MIN_PASSWORD_LEN || strlen($newPassword) > SC_CMS_MAX_PASSWORD_LEN) {
        return [
            'ok'     => false,
            'status' => 422,
            'error'  => 'New password must be between ' . SC_CMS_MIN_PASSWORD_LEN . ' and ' . SC_CMS_MAX_PASSWORD_LEN . ' characters.',
        ];
    }

    $newHash = password_hash($newPassword, PASSWORD_BCRYPT, ['cost' => 12]);
    if (!sc_cms_update_secrets(['ADMIN_PASSWORD_HASH' => $newHash])) {
        return [
            'ok'     => false,
            'status' => 500,
            'error'  => 'Failed to save new password hash.',
        ];
    }

    if (!headers_sent() && session_status() === PHP_SESSION_ACTIVE) {
        @session_regenerate_id(true);
    }
    $_SESSION['sc_admin_last_active'] = time();
    $tok = sc_cms_rotate_csrf_token();

    sc_cms_audit('auth.password_changed', 'auth', 'Rotated ADMIN_PASSWORD_HASH');

    return [
        'ok'         => true,
        'status'     => 200,
        'csrf_token' => $tok,
    ];
}
