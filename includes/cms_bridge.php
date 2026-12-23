<?php
/**
 * Sea College Dive Club — Hybrid SQLite (WAL) + Atomic JSON CMS Override Bridge.
 *
 * Central persistence, cache invalidation (`X-LiteSpeed-Purge: *` + OPcache), and
 * 8-language data merge layer connecting `/admin` edits in `storage/cms/` to all
 * public pages, schemas, booking cart, sitemaps, `llms.txt`, and ad feeds.
 */
declare(strict_types=1);

if (!defined('ROOT_DIR')) {
    define('ROOT_DIR', dirname(__DIR__));
}

/**
 * Supported 8 languages across all CMS namespaces.
 *
 * @return list<string>
 */
function sc_cms_supported_langs(): array
{
    return ['en', 'ru', 'it', 'pl', 'de', 'fr', 'ar', 'zh'];
}

/**
 * Scalar-safe string coercion (never emits `Array to string conversion` or coerces `bool` to `'1'`/`''`).
 */
function sc_cms_str(mixed $v, string $default = ''): string
{
    if (is_string($v)) {
        return $v;
    }
    if (is_int($v) || is_float($v)) {
        return is_finite((float) $v) ? (string) $v : $default;
    }
    return $default;
}

/**
 * Extract a clean list of non-empty trimmed scalar strings from an arbitrary array.
 *
 * @return list<string>
 */
function sc_cms_str_list(mixed $arr): array
{
    if (!is_array($arr)) {
        return [];
    }
    $out = [];
    foreach ($arr as $v) {
        if (is_scalar($v) && !is_bool($v)) {
            $s = trim((string) $v);
            if ($s !== '') {
                $out[] = $s;
            }
        }
    }
    return $out;
}

/**
 * Normalize an 8-language string map (or scalar fallback) into `array<string,string>` with scalar-only values.
 *
 * @param array<string,mixed>|null $existing
 * @return array<string,string>
 */
function sc_cms_lang_map(mixed $raw, string $enFallback = '', ?array $existing = null): array
{
    $out = [];
    if (is_array($existing)) {
        foreach ($existing as $lg => $txt) {
            if (is_string($lg) && $lg !== '' && is_scalar($txt) && !is_bool($txt)) {
                $out[$lg] = trim((string) $txt);
            }
        }
    }
    if (is_array($raw)) {
        foreach ($raw as $lg => $txt) {
            if (is_string($lg) && $lg !== '' && is_scalar($txt) && !is_bool($txt)) {
                $trimmed = trim((string) $txt);
                if ($trimmed !== '' || !isset($out[$lg])) {
                    $out[$lg] = $trimmed;
                }
            }
        }
    } elseif (is_scalar($raw) && !is_bool($raw)) {
        $trimmed = trim((string) $raw);
        if ($trimmed !== '' || !isset($out['en'])) {
            $out['en'] = $trimmed;
        }
    }
    if (!isset($out['en'])) {
        $firstNonEmpty = '';
        foreach ($out as $cand) {
            if ($cand !== '') {
                $firstNonEmpty = $cand;
                break;
            }
        }
        $out['en'] = $firstNonEmpty !== '' ? $firstNonEmpty : $enFallback;
    }
    return $out;
}

/**
 * Secret keys that MUST live exclusively in git-ignored `config/secrets.php`
 * and NEVER inside `storage/cms/settings.json` or SQLite `cms_kv_store`.
 *
 * @return list<string>
 */
function sc_cms_secret_keys_list(): array
{
    return [
        'ADMIN_PASSWORD_HASH',
        'ADMIN_SETUP_TOKEN',
        'META_CAPI_TOKEN',
        'META_ACCESS_TOKEN',
        'META_APP_SECRET',
        'META_WEBHOOK_VERIFY_TOKEN',
        'GOOGLE_PLACES_API_KEY',
        'TRIPADVISOR_API_KEY',
        'GEMINI_API_KEY',
        'SMTP_PASS',
        'PRICE_SYNC_SECRET',
        'PRICE_SYNC_TOKEN_SHA256',
        'GBP_CLIENT_ID',
        'GBP_CLIENT_SECRET',
        'GBP_REFRESH_TOKEN',
        'GBP_ACCOUNT_ID',
        'SEMRUSH_API_KEY',
        'GSC_SERVICE_ACCOUNT_JSON',
    ];
}

/**
 * Recursively strip any secret keys (case-insensitively) at any nesting depth from a
 * non-secret CMS settings payload, guarding non-string keys, objects, and max depth.
 *
 * @param array<int|string,mixed> $data
 * @return array<int|string,mixed>
 */
function sc_cms_strip_secret_keys(array $data, int $depth = 0): array
{
    static $secretUpperMap = null;
    if ($secretUpperMap === null) {
        $secretUpperMap = array_fill_keys(array_map('strtoupper', sc_cms_secret_keys_list()), true);
    }
    if ($depth >= 64) {
        return [];
    }
    foreach ($data as $k => $v) {
        if (is_string($k)) {
            $upper = strtoupper(trim($k, " \t\n\r\0\x0B"));
            if (isset($secretUpperMap[$upper])) {
                unset($data[$k]);
                continue;
            }
        }
        if (is_array($v)) {
            $data[$k] = sc_cms_strip_secret_keys($v, $depth + 1);
        } elseif (is_object($v)) {
            $data[$k] = sc_cms_strip_secret_keys((array) $v, $depth + 1);
        }
    }
    return $data;
}

/**
 * Resolve CMS storage directory (supports hermetic `SC_CMS_STORAGE_DIR` in CLI / cli-server).
 */
function sc_cms_storage_dir(): string
{
    if (PHP_SAPI === 'cli' || PHP_SAPI === 'cli-server') {
        $envDir = getenv('SC_CMS_STORAGE_DIR');
        if (is_string($envDir) && trim($envDir) !== '') {
            return rtrim(trim($envDir), '/');
        }
    }
    return ROOT_DIR . '/storage/cms';
}

/**
 * Resolve runtime `secrets.php` path (supports hermetic `SC_SECRETS_FILE` in CLI / cli-server).
 */
function sc_cms_secrets_path(): string
{
    if (PHP_SAPI === 'cli' || PHP_SAPI === 'cli-server') {
        $envFile = getenv('SC_SECRETS_FILE');
        if (is_string($envFile) && trim($envFile) !== '') {
            return trim($envFile);
        }
    }
    return ROOT_DIR . '/config/secrets.php';
}

/**
 * Ensure CMS storage directory and deny-all `.htaccess` exist (called ONLY on write paths).
 */
function sc_cms_ensure_storage_dir(): string
{
    $dir = sc_cms_storage_dir();
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    $ht = $dir . '/.htaccess';
    if (is_dir($dir) && !is_file($ht)) {
        @file_put_contents($ht, "Require all denied\n", LOCK_EX);
    }
    return $dir;
}

/**
 * Sanitize a CMS namespace identifier (`settings`, `catalog`, `translations_ru`, etc.).
 */
function sc_cms_sanitize_ns(string $namespace): string
{
    $clean = strtolower((string) preg_replace('/[^a-zA-Z0-9_\-]/', '', $namespace));
    if ($clean === '') {
        throw new \InvalidArgumentException('Invalid CMS namespace.');
    }
    return $clean;
}

/**
 * Open and auto-initialize `<cms_dir>/cms.sqlite3` in WAL mode.
 */
function sc_cms_pdo(): \PDO
{
    $dir = sc_cms_ensure_storage_dir();
    $dbPath = $dir . '/cms.sqlite3';
    if (!isset($GLOBALS['SC_CMS_PDO_MAP']) || !is_array($GLOBALS['SC_CMS_PDO_MAP'])) {
        $GLOBALS['SC_CMS_PDO_MAP'] = [];
    }
    if (isset($GLOBALS['SC_CMS_PDO_MAP'][$dbPath]) && $GLOBALS['SC_CMS_PDO_MAP'][$dbPath] instanceof \PDO) {
        return $GLOBALS['SC_CMS_PDO_MAP'][$dbPath];
    }

    $lastEx = null;
    $pdo = null;
    for ($attempt = 0; $attempt < 8; $attempt++) {
        try {
            $pdo = new \PDO('sqlite:' . $dbPath, null, null, [
                \PDO::ATTR_ERRMODE            => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
                \PDO::ATTR_EMULATE_PREPARES   => false,
                \PDO::ATTR_TIMEOUT            => 5,
            ]);
            // Set busy_timeout FIRST before any write-locking PRAGMA or DDL statement
            $pdo->exec('PRAGMA busy_timeout = 5000;');
            $pdo->exec('PRAGMA synchronous = NORMAL;');
            $pdo->exec('PRAGMA foreign_keys = ON;');

            $curMode = strtolower((string) $pdo->query('PRAGMA journal_mode;')->fetchColumn());
            if ($curMode !== 'wal') {
                $pdo->exec('PRAGMA journal_mode = WAL;');
            }

            $tblCount = (int) $pdo->query(
                "SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name IN ('cms_kv_store', 'cms_audit_log', 'cms_rate_limits')"
            )->fetchColumn();

            if ($tblCount < 3) {
                $pdo->exec(
                    'CREATE TABLE IF NOT EXISTS cms_kv_store (
                        namespace TEXT PRIMARY KEY,
                        payload_json TEXT NOT NULL,
                        updated_at TEXT NOT NULL,
                        updated_by TEXT
                    );'
                );
                $pdo->exec(
                    'CREATE TABLE IF NOT EXISTS cms_audit_log (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        created_at TEXT NOT NULL,
                        actor TEXT,
                        action TEXT NOT NULL,
                        namespace TEXT,
                        summary TEXT,
                        ip_hash TEXT
                    );'
                );
                $pdo->exec('CREATE INDEX IF NOT EXISTS idx_cms_audit_created_at ON cms_audit_log(created_at DESC);');
                $pdo->exec(
                    'CREATE TABLE IF NOT EXISTS cms_rate_limits (
                        bucket_key TEXT PRIMARY KEY,
                        attempts INTEGER NOT NULL,
                        window_started_at INTEGER NOT NULL,
                        locked_until INTEGER NOT NULL
                    );'
                );
                @chmod($dbPath, 0640);
            }
            $lastEx = null;
            break;
        } catch (\Throwable $e) {
            $lastEx = $e;
            usleep(random_int(15000, 45000));
        }
    }

    if (!$pdo instanceof \PDO || $lastEx !== null) {
        throw $lastEx ?? new \RuntimeException('Failed to initialize CMS SQLite database.');
    }

    $GLOBALS['SC_CMS_PDO_MAP'][$dbPath] = $pdo;
    return $pdo;
}

/**
 * Append a structured audit event into `cms_audit_log`.
 */
function sc_cms_audit(string $action, string $namespace = '', string $summary = '', ?string $actor = null): void
{
    $resolvedActor = $actor
        ?? (isset($_SESSION['sc_admin_actor']) && is_string($_SESSION['sc_admin_actor']) && $_SESSION['sc_admin_actor'] !== ''
            ? $_SESSION['sc_admin_actor']
            : (PHP_SAPI === 'cli' ? 'cli' : 'admin'));
    $rawIp = (string) ($_SERVER['REMOTE_ADDR'] ?? (PHP_SAPI === 'cli' ? '127.0.0.1' : '0.0.0.0'));
    $salt = function_exists('sc_app_secret') ? sc_app_secret() : ('sc_cms_audit|' . ROOT_DIR);
    $ipHash = substr(hash_hmac('sha256', $rawIp, $salt), 0, 24);

    for ($try = 0; $try < 6; $try++) {
        try {
            $pdo = sc_cms_pdo();
            $stmt = $pdo->prepare(
                'INSERT INTO cms_audit_log (created_at, actor, action, namespace, summary, ip_hash)
                 VALUES (:created_at, :actor, :action, :namespace, :summary, :ip_hash)'
            );
            $stmt->execute([
                ':created_at' => gmdate('c'),
                ':actor'      => substr($resolvedActor, 0, 64),
                ':action'     => substr($action, 0, 64),
                ':namespace'  => substr($namespace, 0, 64),
                ':summary'    => mb_substr($summary, 0, 500),
                ':ip_hash'    => $ipHash,
            ]);
            return;
        } catch (\Throwable $e) {
            if ($try === 5) {
                error_log('CMS audit error: ' . $e->getMessage());
            } else {
                usleep(random_int(15000, 40000));
            }
        }
    }
}

/**
 * Read a CMS namespace snapshot with zero disk/directory writes on clean read-only requests.
 *
 * @param array<string,mixed> $default
 * @return array<string,mixed>
 */
function sc_cms_get(string $namespace, array $default = []): array
{
    $ns = sc_cms_sanitize_ns($namespace);
    $dir = sc_cms_storage_dir();
    $memoKey = $dir . '::' . $ns;

    if (!isset($GLOBALS['SC_CMS_MEMO']) || !is_array($GLOBALS['SC_CMS_MEMO'])) {
        $GLOBALS['SC_CMS_MEMO'] = [];
    }
    if (array_key_exists($memoKey, $GLOBALS['SC_CMS_MEMO']) && is_array($GLOBALS['SC_CMS_MEMO'][$memoKey])) {
        return $GLOBALS['SC_CMS_MEMO'][$memoKey];
    }

    $jsonFile = $dir . '/' . $ns . '.json';
    if (is_file($jsonFile)) {
        $raw = @file_get_contents($jsonFile);
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                if ($ns === 'settings') {
                    $decoded = sc_cms_strip_secret_keys($decoded);
                }
                return $GLOBALS['SC_CMS_MEMO'][$memoKey] = $decoded;
            }
        }
    }

    $dbFile = $dir . '/cms.sqlite3';
    if (is_file($dbFile)) {
        try {
            $pdo = sc_cms_pdo();
            $stmt = $pdo->prepare('SELECT payload_json FROM cms_kv_store WHERE namespace = ? LIMIT 1');
            $stmt->execute([$ns]);
            $row = $stmt->fetch();
            if (is_array($row) && isset($row['payload_json']) && is_string($row['payload_json'])) {
                $decoded = json_decode($row['payload_json'], true);
                if (is_array($decoded)) {
                    if ($ns === 'settings') {
                        $decoded = sc_cms_strip_secret_keys($decoded);
                    }
                    // Self-heal atomic JSON snapshot from SQLite KV
                    $tmp = $jsonFile . '.heal.' . getmypid() . '.' . bin2hex(random_bytes(4));
                    $encoded = json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    if (is_string($encoded) && @file_put_contents($tmp, $encoded . "\n", LOCK_EX) !== false) {
                        if (!@rename($tmp, $jsonFile)) {
                            @unlink($tmp);
                        }
                    }
                    return $GLOBALS['SC_CMS_MEMO'][$memoKey] = $decoded;
                }
            }
        } catch (\Throwable $e) {
            error_log('CMS SQLite fallback read error (' . $ns . '): ' . $e->getMessage());
        }
    }

    return $GLOBALS['SC_CMS_MEMO'][$memoKey] = $default;
}

/**
 * Atomically persist a CMS namespace to both `<cms_dir>/{$ns}.json` and SQLite `cms_kv_store`,
 * clear memos, record audit history, and trigger instant LiteSpeed + OPcache purge.
 *
 * @param array<string,mixed> $data
 */
function sc_cms_save(string $namespace, array $data, string $summary = ''): bool
{
    $ns = sc_cms_sanitize_ns($namespace);
    if ($ns === 'settings') {
        $data = sc_cms_strip_secret_keys($data);
    } elseif ($ns === 'catalog') {
        $data['_updated_at'] = gmdate('c');
    }

    $dir = sc_cms_ensure_storage_dir();
    $jsonFile = $dir . '/' . $ns . '.json';
    $encoded = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($encoded)) {
        return false;
    }

    $tmp = $dir . '/.' . $ns . '.tmp.' . getmypid() . '.' . bin2hex(random_bytes(6)) . '.json';
    if (@file_put_contents($tmp, $encoded . "\n", LOCK_EX) === false) {
        @unlink($tmp);
        return false;
    }
    @chmod($tmp, 0640);
    if (!@rename($tmp, $jsonFile)) {
        @unlink($tmp);
        return false;
    }

    $savedSqlite = false;
    $lastSqlErr = null;
    for ($try = 0; $try < 6; $try++) {
        try {
            $pdo = sc_cms_pdo();
            $actor = isset($_SESSION['sc_admin_actor']) && is_string($_SESSION['sc_admin_actor']) && $_SESSION['sc_admin_actor'] !== ''
                ? $_SESSION['sc_admin_actor']
                : (PHP_SAPI === 'cli' ? 'cli' : 'admin');
            $stmt = $pdo->prepare(
                'INSERT INTO cms_kv_store (namespace, payload_json, updated_at, updated_by)
                 VALUES (:ns, :json, :ts, :by)
                 ON CONFLICT(namespace) DO UPDATE SET
                     payload_json = excluded.payload_json,
                     updated_at   = excluded.updated_at,
                     updated_by   = excluded.updated_by'
            );
            $stmt->execute([
                ':ns'   => $ns,
                ':json' => $encoded,
                ':ts'   => gmdate('c'),
                ':by'   => $actor,
            ]);
            $savedSqlite = true;
            break;
        } catch (\Throwable $e) {
            $lastSqlErr = $e;
            usleep(random_int(15000, 40000));
        }
    }
    if (!$savedSqlite) {
        if ($lastSqlErr !== null) {
            error_log('CMS SQLite save error (' . $ns . '): ' . $lastSqlErr->getMessage());
        }
        return false;
    }

    $GLOBALS['SC_CMS_MEMO'] = [];
    sc_cms_audit('save', $ns, $summary !== '' ? $summary : ('Updated ' . $ns));
    sc_cms_purge_cache();
    return true;
}

if (!function_exists('sc_cms_load_secrets')) {
    /**
     * Load runtime secrets array from `sc_cms_secrets_path()`.
     *
     * @return array<string,mixed>
     */
    function sc_cms_load_secrets(): array
    {
        $path = sc_cms_secrets_path();
        if (function_exists('opcache_invalidate') && is_file($path)) {
            @opcache_invalidate($path, true);
        }
        clearstatcache(true, $path);
        if (!is_file($path)) {
            $GLOBALS['SC_SECRETS'] = [];
            return [];
        }
        try {
            $loaded = require $path;
            $arr = is_array($loaded) ? $loaded : [];
        } catch (\Throwable $e) {
            error_log('CMS load secrets error: ' . $e->getMessage());
            $arr = [];
        }
        $GLOBALS['SC_SECRETS'] = $arr;
        return $arr;
    }
}

if (!function_exists('sc_cms_update_secrets')) {
    /**
     * Atomically merge updates into `sc_cms_secrets_path()` (`config/secrets.php`)
     * under an exclusive advisory file lock (`flock(LOCK_EX)` on `.secrets.lock`)
     * preserving 100% of existing keys across concurrent processes.
     *
     * @param array<string,mixed> $updates
     */
    function sc_cms_update_secrets(array $updates): bool
    {
        $path = sc_cms_secrets_path();
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0750, true)) {
            return false;
        }

        $lockPath = $dir . '/.secrets.lock';
        $lockFp = @fopen($lockPath, 'c+');
        if ($lockFp === false) {
            return false;
        }
        @chmod($lockPath, 0600);
        if (!@flock($lockFp, LOCK_EX)) {
            @fclose($lockFp);
            return false;
        }

        $current = [];
        $touchedKeys = [];
        try {
            $current = is_file($path) ? sc_cms_load_secrets() : [];
            foreach ($updates as $k => $v) {
                if (!is_string($k) || !preg_match('/^[A-Z0-9_]+$/', $k)) {
                    continue;
                }
                $touchedKeys[] = $k;
                if ($v === null) {
                    unset($current[$k]);
                } elseif (is_bool($v)) {
                    $current[$k] = $v ? '1' : '0';
                } elseif (is_scalar($v)) {
                    $current[$k] = (string) $v;
                }
            }

            $php = "<?php\n"
                . "/**\n"
                . " * Sea College Dive Club — Runtime Secrets (git-ignored; managed atomically).\n"
                . " * Updated: " . gmdate('c') . "\n"
                . " */\n"
                . "declare(strict_types=1);\n\n"
                . "return " . var_export($current, true) . ";\n";

            $tmp = $dir . '/.secrets.tmp.' . getmypid() . '.' . bin2hex(random_bytes(6)) . '.php';
            if (@file_put_contents($tmp, $php, LOCK_EX) === false) {
                @unlink($tmp);
                return false;
            }
            @chmod($tmp, 0600);
            if (!@rename($tmp, $path)) {
                @unlink($tmp);
                return false;
            }
            @chmod($path, 0600);

            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate($path, true);
                @opcache_invalidate(ROOT_DIR . '/config/site_config.php', true);
            }
            clearstatcache(true, $path);
            $GLOBALS['SC_SECRETS'] = $current;
        } finally {
            @flock($lockFp, LOCK_UN);
            @fclose($lockFp);
        }

        // Avoid creating storage/cms/cms.sqlite3 during standalone CLI admin_passwd.php provisioning
        if ($touchedKeys && (PHP_SAPI !== 'cli' || is_file(sc_cms_storage_dir() . '/cms.sqlite3'))) {
            sc_cms_audit('secrets.update', 'secrets', 'Updated keys: ' . implode(', ', $touchedKeys));
        }

        return true;
    }
}

/**
 * Emit `X-LiteSpeed-Purge: *`, invalidate OPcache on core config/data files, clear in-memory memos,
 * and record purge event in SQLite `cms_audit_log`.
 *
 * @param list<string> $extraPhpFiles
 * @return array{ok:bool,purged_at:string,header:string}
 */
function sc_cms_purge_cache(array $extraPhpFiles = [], bool $logAudit = true): array
{
    if (!headers_sent()) {
        header('X-LiteSpeed-Purge: *');
    }
    $purgedAt = gmdate('c');
    $GLOBALS['SC_LITESPEED_PURGED'] = true;
    $GLOBALS['SC_LITESPEED_PURGED_AT'] = $purgedAt;

    $targets = [
        ROOT_DIR . '/config/site_config.php',
        sc_cms_secrets_path(),
        ROOT_DIR . '/data/catalog.php',
        ROOT_DIR . '/data/items_seo.php',
        ROOT_DIR . '/data/guides.php',
        ROOT_DIR . '/data/faq_hub_i18n.php',
        ROOT_DIR . '/data/courses_journey_i18n.php',
        ROOT_DIR . '/data/item_galleries.php',
        ROOT_DIR . '/data/gallery_team.php',
        ROOT_DIR . '/data/hotel_zones.php',
        ...$extraPhpFiles,
    ];
    if (function_exists('opcache_invalidate')) {
        foreach ($targets as $f) {
            if (is_string($f) && $f !== '' && is_file($f)) {
                @opcache_invalidate($f, true);
            }
        }
    }

    $GLOBALS['SC_CMS_MEMO'] = [];
    unset($GLOBALS['SC_LIVE_PRICES_MEMO'], $GLOBALS['SC_GBP_REVIEWS_MEMO']);

    if ($logAudit && (PHP_SAPI !== 'cli' || is_dir(sc_cms_storage_dir()))) {
        sc_cms_audit('cache_purge', 'cache', 'Purged LiteSpeed & OPcache (X-LiteSpeed-Purge: *)');
    }

    return [
        'ok'        => true,
        'purged_at' => $purgedAt,
        'header'    => 'X-LiteSpeed-Purge: *',
    ];
}

/* =========================================================================
 * Asset Path Normalizers (Preventing `images/images/` or missing `images/`)
 * ======================================================================= */

/**
 * Normalize `$it['img']` for `data/catalog.php` (stored WITHOUT leading `images/`).
 */
function sc_cms_norm_catalog_img(string $raw): string
{
    $p = trim(str_replace('\\', '/', $raw));
    $p = ltrim($p, '/');
    if (str_starts_with($p, 'assets/')) {
        $p = substr($p, 7);
    }
    if (str_starts_with($p, 'images/')) {
        $p = substr($p, 7);
    }
    return ltrim($p, '/');
}

/**
 * Normalize asset paths for guides, banners, item galleries & fleet albums (stored WITH `images/` or `videos/`).
 */
function sc_cms_norm_asset_rel(string $raw): string
{
    $p = trim(str_replace('\\', '/', $raw));
    if ($p === '') {
        return '';
    }
    $p = ltrim($p, '/');
    if (str_starts_with($p, 'assets/')) {
        $p = substr($p, 7);
    }
    if (!str_starts_with($p, 'images/') && !str_starts_with($p, 'videos/')) {
        $p = 'images/' . $p;
    }
    return $p;
}

/* =========================================================================
 * 1. Namespace: `settings` -> `sc_cms_settings()`
 * ======================================================================= */

/**
 * Return non-secret site settings overrides from `storage/cms/settings.json`.
 *
 * @return array<string,mixed>
 */
function sc_cms_settings(): array
{
    $cfg = sc_cms_get('settings', []);
    if (
        !empty($cfg)
        && empty($cfg['_wa_lara_201033991525_migrated'])
        && getenv('SC_CMS_STORAGE_DIR') === false
        && PHP_SAPI !== 'cli-server'
    ) {
        $changed = true;
        $cfg['_wa_lara_201033991525_migrated'] = true;
        if (isset($cfg['WHATSAPP_NUMBER']) && preg_replace('/\D+/', '', (string) $cfg['WHATSAPP_NUMBER']) === '201114567886') {
            $cfg['WHATSAPP_NUMBER'] = '201033991525';
        }
        if (isset($cfg['BUSINESS']) && is_array($cfg['BUSINESS'])) {
            if (isset($cfg['BUSINESS']['phone']) && preg_replace('/\D+/', '', (string) $cfg['BUSINESS']['phone']) === '201114567886') {
                $cfg['BUSINESS']['phone'] = '+201033991525';
            }
            if (isset($cfg['BUSINESS']['phone_display']) && preg_replace('/\D+/', '', (string) $cfg['BUSINESS']['phone_display']) === '201114567886') {
                $cfg['BUSINESS']['phone_display'] = '+20 10 33991525';
            }
        }
        if ($changed) {
            try {
                sc_cms_set('settings', $cfg);
            } catch (\Throwable $e) {
                // Non-fatal if read-only filesystem
            }
        }
    }
    return sc_cms_strip_secret_keys($cfg);
}

/* =========================================================================
 * 2. Namespace: `catalog` -> `sc_cms_apply_catalog()` & `sc_cms_sync_live_prices()`
 * ======================================================================= */

/**
 * Parse a finite strictly positive (> 0) EUR numeric value from any scalar input, or return null.
 */
function sc_cms_parse_pos_eur(mixed $val): ?float
{
    if (function_exists('sc_parse_sheet_num')) {
        $n = sc_parse_sheet_num($val);
    } elseif ($val === null || $val === '' || !is_scalar($val) || is_bool($val)) {
        $n = null;
    } elseif (is_int($val) || is_float($val)) {
        $n = is_finite((float) $val) ? (float) $val : null;
    } else {
        $sNorm = (string) preg_replace('/(?:EUR|USD|GBP|EGP|[\s\x{00A0}€$£%])/iu', '', str_replace(',', '.', trim((string) $val)));
        if ($sNorm !== '' && is_numeric($sNorm)) {
            $f = (float) $sNorm;
            $n = is_finite($f) ? $f : null;
        } elseif (preg_match('/[0-9.]\s*[eE]\s*[+\-]*\s*\d/', $sNorm)) {
            $n = null;
        } else {
            $clean = preg_replace('/[^0-9.\-]/', '', $sNorm);
            $n = ($clean !== null && $clean !== '' && is_numeric($clean) && is_finite((float) $clean)) ? (float) $clean : null;
        }
    }
    if ($n === null || !is_finite($n) || round($n, 2) < 0.01) {
        return null;
    }
    return $n;
}

/**
 * Enforce the repo-wide catalog price invariant on an item:
 * - `$it['price']` MUST be either `null` ("On Request") or a finite positive number (`round >= 0.01`),
 *   preserving `$insBaseline` (`15/25/35/45`) for `ins-3/7/10/14`.
 * - Non-positive (`round < 0.01`) or non-finite `regular_price`, `discount_pct`, `save`, and `child_price` are stripped.
 *
 * @param array<string,mixed> $it
 * @return array<string,mixed>
 */
function sc_cms_enforce_item_price_invariants(array $it): array
{
    $id = sc_cms_str($it['id'] ?? '');
    static $insBaseline = ['ins-3' => 15.0, 'ins-7' => 25.0, 'ins-10' => 35.0, 'ins-14' => 45.0];

    $rawPrice = $it['price'] ?? null;
    $hasValidPrice = $rawPrice !== null
        && is_numeric($rawPrice)
        && !is_bool($rawPrice)
        && is_finite((float) $rawPrice)
        && round((float) $rawPrice, 2) >= 0.01;

    if (!$hasValidPrice) {
        $it['price'] = isset($insBaseline[$id]) ? sc_clean_eur_val($insBaseline[$id]) : null;
        unset($it['regular_price'], $it['discount_pct'], $it['save']);
    } else {
        $priceFloat = (float) $rawPrice;
        $it['price'] = sc_clean_eur_val($priceFloat);

        if (isset($it['regular_price'])) {
            $regOk = is_numeric($it['regular_price'])
                && !is_bool($it['regular_price'])
                && is_finite((float) $it['regular_price'])
                && round((float) $it['regular_price'], 2) >= 0.01
                && (float) $it['regular_price'] > ($priceFloat + 0.009);
            if (!$regOk) {
                unset($it['regular_price']);
            } else {
                $it['regular_price'] = sc_clean_eur_val((float) $it['regular_price']);
            }
        }
        if (isset($it['discount_pct'])) {
            $pctOk = is_numeric($it['discount_pct'])
                && !is_bool($it['discount_pct'])
                && is_finite((float) $it['discount_pct'])
                && (int) round((float) $it['discount_pct']) > 0;
            if (!$pctOk) {
                unset($it['discount_pct']);
            }
        }
        if (isset($it['save'])) {
            $saveOk = is_numeric($it['save'])
                && !is_bool($it['save'])
                && is_finite((float) $it['save'])
                && round((float) $it['save'], 2) >= 0.01;
            if (!$saveOk) {
                unset($it['save']);
            } else {
                $it['save'] = sc_clean_eur_val((float) $it['save']);
            }
        }
    }

    if (array_key_exists('child_price', $it)) {
        $chOk = $it['child_price'] !== null
            && is_numeric($it['child_price'])
            && !is_bool($it['child_price'])
            && is_finite((float) $it['child_price'])
            && round((float) $it['child_price'], 2) >= 0.01;
        if (!$chOk) {
            unset($it['child_price']);
        } else {
            $it['child_price'] = sc_clean_eur_val((float) $it['child_price']);
        }
    }

    return $it;
}

/**
 * True iff a CMS item override explicitly marks its adult price as "On Request" (`null` / `price_on_request` / `<= 0` / non-finite),
 * while NO positive numeric `standard_eur`, `regular_price`, or `discount_price_eur` is supplied.
 *
 * @param array<string,mixed> $ov
 */
function sc_cms_is_explicit_null_price(array $ov): bool
{
    if (!empty($ov['price_on_request'])) {
        return true;
    }
    foreach (['standard_eur', 'regular_price', 'discount_price_eur'] as $pk) {
        if (isset($ov[$pk]) && sc_cms_parse_pos_eur($ov[$pk]) !== null) {
            return false;
        }
    }
    if (array_key_exists('price', $ov)) {
        return sc_cms_parse_pos_eur($ov['price']) === null;
    }
    if (array_key_exists('standard_eur', $ov)) {
        return sc_cms_parse_pos_eur($ov['standard_eur']) === null;
    }
    return false;
}

/**
 * Helper: apply pricing fields from a CMS item override onto `$it` cleanly.
 *
 * @param array<string,mixed> $it
 * @param array<string,mixed> $ov
 * @return array<string,mixed>
 */
function sc_cms_apply_item_pricing(
    array $it,
    array $ov,
    float $catPct = 0.0,
    float $globalPct = 0.0,
    string $globalAct = 'AUTO',
    bool $incAddons = false,
    bool $recalcGroupDiscount = false
): array {
    $id = sc_cms_str($it['id'] ?? '');
    static $insBaseline = ['ins-3' => 15.0, 'ins-7' => 25.0, 'ins-10' => 35.0, 'ins-14' => 45.0];

    if (array_key_exists('unit', $ov) && ($ov['unit'] === null || (is_scalar($ov['unit']) && !is_bool($ov['unit'])))) {
        $u = trim(sc_cms_str($ov['unit']));
        if ($u === '') {
            unset($it['unit']);
        } else {
            $it['unit'] = $u;
        }
    }

    if (sc_cms_is_explicit_null_price($ov)) {
        $it['price'] = isset($insBaseline[$id]) ? sc_clean_eur_val($insBaseline[$id]) : null;
        unset($it['regular_price'], $it['discount_pct'], $it['save']);
        if (array_key_exists('child_price', $ov)) {
            $chNum = sc_cms_parse_pos_eur($ov['child_price']);
            if ($chNum === null) {
                unset($it['child_price']);
            } else {
                $it['child_price'] = sc_clean_eur_val($chNum);
            }
        }
        return sc_cms_enforce_item_price_invariants($it);
    }

    $hasAdultPriceEdit = array_key_exists('standard_eur', $ov)
        || array_key_exists('regular_price', $ov)
        || array_key_exists('price', $ov)
        || array_key_exists('discount_pct', $ov)
        || array_key_exists('discount_price_eur', $ov)
        || array_key_exists('activate_discount', $ov);

    $prevDiscDiff = (!empty($it['regular_price']) && isset($it['price']) && is_numeric($it['price']) && is_numeric($it['regular_price']) && is_finite((float) $it['price']) && is_finite((float) $it['regular_price']) && (float) $it['regular_price'] > (float) $it['price'])
        ? ((float) $it['regular_price'] - (float) $it['price'])
        : 0.0;
    $underlyingBundleSave = (isset($it['save']) && is_numeric($it['save']) && is_finite((float) $it['save']))
        ? max(0.0, round((float) $it['save'] - $prevDiscDiff, 2))
        : 0.0;
    $baseBundleSave = array_key_exists('save', $ov)
        ? (sc_cms_parse_pos_eur($ov['save']) ?? 0.0)
        : $underlyingBundleSave;

    if ($hasAdultPriceEdit || $recalcGroupDiscount) {
        $ovStdPos = sc_cms_parse_pos_eur($ov['standard_eur'] ?? null);
        $ovRegPos = sc_cms_parse_pos_eur($ov['regular_price'] ?? null);
        $ovPrcPos = sc_cms_parse_pos_eur($ov['price'] ?? null);

        $baseNum = $ovStdPos
            ?? $ovRegPos
            ?? $ovPrcPos
            ?? sc_cms_parse_pos_eur($it['regular_price'] ?? null)
            ?? sc_cms_parse_pos_eur($it['price'] ?? null)
            ?? ($insBaseline[$id] ?? null);

        if ($baseNum !== null && $baseNum > 0) {
            // If caller set both `regular_price` and `price` directly without `standard_eur` / `discount_price_eur`
            if ($ovStdPos === null && sc_cms_parse_pos_eur($ov['discount_price_eur'] ?? null) === null
                && $ovRegPos !== null && $ovPrcPos !== null
            ) {
                if ($ovRegPos > $ovPrcPos) {
                    $baseNum = $ovRegPos;
                    $ov['discount_price_eur'] = $ovPrcPos;
                } else {
                    $baseNum = $ovPrcPos;
                }
            }

            $act = strtoupper(trim(sc_cms_str($ov['activate_discount'] ?? 'AUTO', 'AUTO')));
            if (!in_array($act, ['AUTO', 'YES', 'NO'], true)) {
                $act = 'AUTO';
            }

            $isAddon = ($id === 'dive-extra' || $id === 'padi-cert-fee'
                || str_starts_with($id, 'eq-') || str_starts_with($id, 'fee-') || str_starts_with($id, 'ins-'));

            $finalFloat = $baseNum;
            if ($act !== 'NO' && $baseNum > 0) {
                $manualSale = isset($ov['discount_price_eur']) ? sc_cms_parse_pos_eur($ov['discount_price_eur']) : null;
                $itemPct = isset($ov['discount_pct']) ? sc_parse_sheet_pct($ov['discount_pct']) : 0.0;

                if ($manualSale !== null && $manualSale > 0 && $manualSale < $baseNum) {
                    $finalFloat = $manualSale;
                } elseif ($itemPct > 0.0) {
                    $finalFloat = round($baseNum * (1.0 - $itemPct));
                } elseif ($catPct > 0.0) {
                    $finalFloat = round($baseNum * (1.0 - $catPct));
                } elseif ($globalPct > 0.0 && $globalAct !== 'NO' && (!$isAddon || $incAddons)) {
                    $finalFloat = round($baseNum * (1.0 - $globalPct));
                }
            }

            $finalFloat = max(1.0, $finalFloat);
            $it['price'] = sc_clean_eur_val($finalFloat);

            if ($finalFloat < ($baseNum - 0.009)) {
                $diff = $baseNum - $finalFloat;
                $it['regular_price'] = sc_clean_eur_val($baseNum);
                $it['discount_pct']  = max(1, (int) round(($diff / $baseNum) * 100));
                $it['save']          = sc_clean_eur_val($baseBundleSave + $diff);
            } else {
                unset($it['regular_price'], $it['discount_pct']);
                if ($baseBundleSave > 0) {
                    $it['save'] = sc_clean_eur_val($baseBundleSave);
                } else {
                    unset($it['save']);
                }
            }
        } else {
            $it['price'] = isset($insBaseline[$id]) ? sc_clean_eur_val($insBaseline[$id]) : null;
            unset($it['regular_price'], $it['discount_pct'], $it['save']);
        }
    } else {
        if (($it['price'] ?? null) === null && isset($insBaseline[$id])) {
            $it['price'] = sc_clean_eur_val($insBaseline[$id]);
        }
        if (array_key_exists('save', $ov) && sc_cms_parse_pos_eur($it['price'] ?? null) !== null) {
            $totalSave = $baseBundleSave + $prevDiscDiff;
            if ($totalSave > 0) {
                $it['save'] = sc_clean_eur_val($totalSave);
            } else {
                unset($it['save']);
            }
        }
    }

    if (array_key_exists('child_price', $ov)) {
        $chNum = sc_cms_parse_pos_eur($ov['child_price']);
        if ($chNum === null) {
            unset($it['child_price']);
        } else {
            $curDiscRatio = (!empty($it['regular_price']) && isset($it['price']) && is_numeric($it['price']) && is_numeric($it['regular_price']) && is_finite((float) $it['price']) && is_finite((float) $it['regular_price']) && (float) $it['regular_price'] > (float) $it['price'])
                ? (((float) $it['regular_price'] - (float) $it['price']) / (float) $it['regular_price'])
                : 0.0;
            $childFinal = $curDiscRatio > 0.0
                ? max(1.0, round($chNum * (1.0 - $curDiscRatio)))
                : $chNum;
            $it['child_price'] = sc_clean_eur_val($childFinal);
        }
    }

    return sc_cms_enforce_item_price_invariants($it);
}

/**
 * Overlay CMS catalog customizations (CRUD, 8-lang text, EUR pricing/discounts, badges,
 * ordering, and hidden filtering unless `SC_CMS_ADMIN_RAW === true`).
 *
 * @param array<string,mixed> $catalog
 * @return array<string,mixed>
 */
function sc_cms_apply_catalog(array $catalog): array
{
    if (!empty($GLOBALS['SC_RAW_BASELINE_CATALOG_READ'])) {
        return $catalog;
    }
    $cms = sc_cms_get('catalog', []);
    $isAdminRaw = defined('SC_CMS_ADMIN_RAW') && SC_CMS_ADMIN_RAW === true;
    $activeLang = defined('LANG') ? LANG : 'en';
    static $insBaseline = ['ins-3' => 15.0, 'ins-7' => 25.0, 'ins-10' => 35.0, 'ins-14' => 45.0];

    if (empty($cms)) {
        foreach ($catalog as &$cat) {
            foreach (($cat['groups'] ?? []) as &$grp) {
                $normItems = [];
                foreach (($grp['items'] ?? []) as $baseIt) {
                    if (!is_array($baseIt)) {
                        continue;
                    }
                    $baseIt = sc_cms_enforce_item_price_invariants($baseIt);
                    if (!$isAdminRaw && !empty($baseIt['hidden'])) {
                        continue;
                    }
                    $normItems[] = $baseIt;
                }
                $grp['items'] = $normItems;
            }
        }
        unset($cat, $grp);
        return $catalog;
    }

    $cmsItems = is_array($cms['items'] ?? null) ? $cms['items'] : [];
    $cmsCats  = is_array($cms['categories'] ?? null) ? $cms['categories'] : [];
    $cmsGrps  = is_array($cms['groups'] ?? null) ? $cms['groups'] : [];
    $grpOrders = is_array($cms['group_orders'] ?? null) ? $cms['group_orders'] : [];

    // Resolve `live_prices.json` vs `catalog.json` timestamps & effective global/category discounts
    $live = function_exists('sc_load_live_prices') ? sc_load_live_prices() : null;
    $rawLiveSync = is_array($live) ? ($live['synced_at'] ?? null) : null;
    $liveSyncedTs = is_scalar($rawLiveSync) && !is_bool($rawLiveSync) && trim((string) $rawLiveSync) !== ''
        ? (int) strtotime((string) $rawLiveSync)
        : 0;

    $catJsonPath = sc_cms_storage_dir() . '/catalog.json';
    $rawCmsUpdated = $cms['_updated_at'] ?? null;
    $cmsDocTs = is_scalar($rawCmsUpdated) && !is_bool($rawCmsUpdated) && trim((string) $rawCmsUpdated) !== ''
        ? (int) strtotime((string) $rawCmsUpdated)
        : (is_file($catJsonPath) ? (int) @filemtime($catJsonPath) : $liveSyncedTs);

    $liveGlobal = (is_array($live) && is_array($live['global'] ?? null)) ? $live['global'] : [];
    $liveItemsMap = (is_array($live) && is_array($live['items'] ?? null)) ? $live['items'] : [];
    $liveGlobalPct = isset($liveGlobal['discount_pct']) && is_numeric($liveGlobal['discount_pct']) ? (float) $liveGlobal['discount_pct'] : 0.0;
    $liveGlobalAct = strtoupper(trim(sc_cms_str($liveGlobal['activate'] ?? 'AUTO', 'AUTO')));
    $liveIncAddons = !empty($liveGlobal['include_addons']);
    $liveCatPcts   = (is_array($live) && is_array($live['categories'] ?? null)) ? $live['categories'] : [];

    $hasCmsGlobal = is_array($cms['global_discount'] ?? null) && $cms['global_discount'] !== [];
    $cmsGlobal = $hasCmsGlobal ? $cms['global_discount'] : [];
    $rawCmsGlobalTs = $cmsGlobal['updated_at'] ?? null;
    $cmsGlobalTs = is_scalar($rawCmsGlobalTs) && !is_bool($rawCmsGlobalTs) && trim((string) $rawCmsGlobalTs) !== ''
        ? (int) strtotime((string) $rawCmsGlobalTs)
        : $cmsDocTs;

    if ($hasCmsGlobal && $cmsGlobalTs >= $liveSyncedTs) {
        $effGlobalAct = strtoupper(trim(sc_cms_str($cmsGlobal['activate'] ?? 'AUTO', 'AUTO')));
        $effGlobalPct = ($effGlobalAct === 'NO') ? 0.0 : (function_exists('sc_parse_sheet_pct') ? sc_parse_sheet_pct($cmsGlobal['discount_pct'] ?? 0) : 0.0);
        $effIncAddons = !empty($cmsGlobal['include_addons']);
    } else {
        $effGlobalAct = $liveGlobalAct;
        $effGlobalPct = $liveGlobalPct;
        $effIncAddons = $liveIncAddons;
    }
    $cmsCatDiscounts = is_array($cms['category_discounts'] ?? null) ? $cms['category_discounts'] : [];

    // 1. Category & group metadata overrides
    foreach ($catalog as $catKey => &$cat) {
        if (!is_array($cat)) {
            continue;
        }
        if (isset($cmsCats[$catKey]) && is_array($cmsCats[$catKey])) {
            if (is_array($cmsCats[$catKey]['label'] ?? null)) {
                if (!isset($cat['label']) || !is_array($cat['label'])) {
                    $cat['label'] = [];
                }
                foreach ($cmsCats[$catKey]['label'] as $lg => $lbl) {
                    if (is_string($lg) && is_string($lbl) && trim($lbl) !== '') {
                        $cat['label'][$lg] = trim($lbl);
                    }
                }
            }
            if (is_array($cmsCats[$catKey]['notes'] ?? null)) {
                if (!isset($cat['notes']) || !is_array($cat['notes'])) {
                    $cat['notes'] = [];
                }
                foreach ($cmsCats[$catKey]['notes'] as $lg => $notesArr) {
                    if (is_string($lg) && is_array($notesArr)) {
                        $cleanNotes = sc_cms_str_list($notesArr);
                        if ($cleanNotes !== []) {
                            $cat['notes'][$lg] = $cleanNotes;
                        }
                    }
                }
            }
        }
        if (!isset($cat['groups']) || !is_array($cat['groups'])) {
            $cat['groups'] = [];
        }
        foreach ($cat['groups'] as &$grp) {
            if (!is_array($grp)) {
                continue;
            }
            $gid = sc_cms_str($grp['id'] ?? '');
            if ($gid !== '' && is_array($cmsGrps[$gid] ?? null) && is_array($cmsGrps[$gid]['title'] ?? null)) {
                if (!isset($grp['title']) || !is_array($grp['title'])) {
                    $grp['title'] = [];
                }
                foreach ($cmsGrps[$gid]['title'] as $lg => $gt) {
                    if (is_string($lg) && is_string($gt) && trim($gt) !== '') {
                        $grp['title'][$lg] = trim($gt);
                    }
                }
            }
        }
    }
    unset($cat, $grp);

    // 2. Index existing items by ID so relocations / custom additions / deletions work cleanly
    $located = []; // id => [catKey, grpIdx, itemIdx, item]
    foreach ($catalog as $catKey => $cat) {
        foreach ($cat['groups'] as $gIdx => $grp) {
            foreach ($grp['items'] as $iIdx => $it) {
                $iid = sc_cms_str($it['id'] ?? '');
                if ($iid !== '') {
                    $located[$iid] = [$catKey, $gIdx, $iIdx, $it];
                }
            }
        }
    }

    // Handle custom deletions & category/group moves + new custom items
    $cmsItemsById = [];
    $movedCatIds = [];
    foreach ($cmsItems as $rawId => $ov) {
        if (!is_array($ov)) {
            continue;
        }
        $id = trim(sc_cms_str($ov['id'] ?? $rawId));
        if ($id === '' || !preg_match('/^[a-zA-Z0-9_\-]{1,64}$/', $id)) {
            continue;
        }
        $cmsItemsById[$id] = $ov;

        if (!empty($ov['deleted'])) {
            if (isset($located[$id])) {
                [$cKey, $gIdx] = $located[$id];
                $catalog[$cKey]['groups'][$gIdx]['items'] = array_values(array_filter(
                    $catalog[$cKey]['groups'][$gIdx]['items'],
                    static fn(array $x): bool => ($x['id'] ?? '') !== $id
                ));
                unset($located[$id]);
            }
            continue;
        }

        $targetCat = isset($ov['category']) && is_string($ov['category']) && isset($catalog[$ov['category']])
            ? $ov['category']
            : ($located[$id][0] ?? 'dive-packages');
        if (!isset($catalog[$targetCat])) {
            $targetCat = (string) array_key_first($catalog);
        }

        $targetGrpIdx = null;
        $wantGrpId = isset($ov['group']) && is_string($ov['group']) ? trim($ov['group']) : '';
        if ($wantGrpId !== '') {
            foreach ($catalog[$targetCat]['groups'] as $gx => $gDef) {
                if (($gDef['id'] ?? '') === $wantGrpId) {
                    $targetGrpIdx = $gx;
                    break;
                }
            }
            if ($targetGrpIdx === null && !empty($ov['group_title'])) {
                $gTitleMap = sc_cms_lang_map($ov['group_title'], $wantGrpId);
                $catalog[$targetCat]['groups'][] = [
                    'id'    => $wantGrpId,
                    'title' => $gTitleMap,
                    'items' => [],
                ];
                $targetGrpIdx = count($catalog[$targetCat]['groups']) - 1;
            }
        }
        if ($targetGrpIdx === null) {
            $targetGrpIdx = isset($located[$id]) && $located[$id][0] === $targetCat ? $located[$id][1] : 0;
        }

        if (isset($located[$id])) {
            [$oldCat, $oldGrpIdx, , $existingIt] = $located[$id];
            if ($oldCat !== $targetCat || $oldGrpIdx !== $targetGrpIdx) {
                if ($oldCat !== $targetCat) {
                    $movedCatIds[$id] = true;
                }
                $catalog[$oldCat]['groups'][$oldGrpIdx]['items'] = array_values(array_filter(
                    $catalog[$oldCat]['groups'][$oldGrpIdx]['items'],
                    static fn(array $x): bool => ($x['id'] ?? '') !== $id
                ));
                $catalog[$targetCat]['groups'][$targetGrpIdx]['items'][] = $existingIt;
                $located[$id] = [$targetCat, $targetGrpIdx, count($catalog[$targetCat]['groups'][$targetGrpIdx]['items']) - 1, $existingIt];
            }
        } else {
            $defaultSection = in_array($targetCat, ['padi-courses', 'offers'], true) ? 'courses' : 'tours';
            $ovI18nEn = (is_array($ov['i18n'] ?? null) && is_array($ov['i18n']['en'] ?? null)) ? $ov['i18n']['en'] : [];
            $rawNameCandidate = $ovI18nEn['name']
                ?? (is_array($ov['name'] ?? null) ? ($ov['name']['en'] ?? reset($ov['name'])) : ($ov['name'] ?? null))
                ?? $id;
            $enName = trim(sc_cms_str($rawNameCandidate, $id));
            if ($enName === '') {
                $enName = $id;
            }
            $autoSlug = strtolower((string) preg_replace('/[^a-z0-9]+/i', '-', $enName));
            $autoSlug = trim($autoSlug, '-') ?: strtolower((string) preg_replace('/[^a-z0-9]+/i', '-', $id));
            $rawCustomSlug = trim(sc_cms_str($ov['slug'] ?? ''), '/');
            $rawCustomDesc = $ovI18nEn['desc']
                ?? (is_array($ov['desc'] ?? null) ? ($ov['desc']['en'] ?? '') : ($ov['desc'] ?? ''));
            $rawCustomDur = $ovI18nEn['duration']
                ?? (is_array($ov['duration'] ?? null) ? ($ov['duration']['en'] ?? '') : ($ov['duration'] ?? ''));
            $rawCustomImg = sc_cms_str($ov['img'] ?? '');
            $posCustomInit = sc_cms_parse_pos_eur($ov['price'] ?? null)
                ?? sc_cms_parse_pos_eur($ov['standard_eur'] ?? null)
                ?? sc_cms_parse_pos_eur($ov['regular_price'] ?? null);
            $initPrice = sc_cms_is_explicit_null_price($ov)
                ? (isset($insBaseline[$id]) ? sc_clean_eur_val($insBaseline[$id]) : null)
                : ($posCustomInit !== null ? sc_clean_eur_val($posCustomInit) : 50);

            $newItem = [
                'id'        => $id,
                'section'   => in_array(($ov['section'] ?? ''), ['tours', 'courses'], true) ? $ov['section'] : $defaultSection,
                'slug'      => $rawCustomSlug !== '' ? $rawCustomSlug : $autoSlug,
                'name'      => $enName,
                'desc'      => sc_cms_str($rawCustomDesc),
                'price'     => $initPrice,
                'duration'  => sc_cms_str($rawCustomDur),
                'img'       => $rawCustomImg !== '' ? (sc_cms_norm_catalog_img($rawCustomImg) ?: 'hero.jpg') : 'hero.jpg',
                'is_custom' => true,
            ];
            $catalog[$targetCat]['groups'][$targetGrpIdx]['items'][] = $newItem;
            $located[$id] = [$targetCat, $targetGrpIdx, count($catalog[$targetCat]['groups'][$targetGrpIdx]['items']) - 1, $newItem];
        }
    }

    $arDurMap = function_exists('sc_ar_duration_map') ? sc_ar_duration_map() : [];
    $allLangs = sc_cms_supported_langs();

    // 3. Apply per-item fields, 8-lang copy, pricing, badges, ordering & visibility
    foreach ($catalog as $catKey => &$cat) {
        $liveCatPct = isset($liveCatPcts[$catKey]) && is_numeric($liveCatPcts[$catKey]) ? (float) $liveCatPcts[$catKey] : 0.0;
        $hasCmsCatDisc = array_key_exists($catKey, $cmsCatDiscounts);
        $effCatPct = ($hasCmsCatDisc && $cmsDocTs >= $liveSyncedTs && function_exists('sc_parse_sheet_pct'))
            ? sc_parse_sheet_pct($cmsCatDiscounts[$catKey])
            : $liveCatPct;
        $hasNewerGroupDisc = ($hasCmsGlobal && $cmsGlobalTs >= $liveSyncedTs)
            || ($hasCmsCatDisc && $cmsDocTs >= $liveSyncedTs);

        foreach ($cat['groups'] as &$grp) {
            $gid = sc_cms_str($grp['id'] ?? '');
            foreach ($grp['items'] as $origIdx => &$it) {
                $it['_orig_idx'] = $origIdx;
                $id = sc_cms_str($it['id'] ?? '');
                if ($id === '') {
                    continue;
                }
                if (!isset($cmsItemsById[$id]) || !is_array($cmsItemsById[$id])) {
                    if ($hasNewerGroupDisc) {
                        if (is_array($liveItemsMap[$id] ?? null) && function_exists('sc_apply_live_price_to_item')) {
                            $it = sc_apply_live_price_to_item($it, $liveItemsMap[$id], $effCatPct, $effGlobalPct, $effGlobalAct, $effIncAddons);
                        } else {
                            $it = sc_cms_apply_item_pricing($it, [], $effCatPct, $effGlobalPct, $effGlobalAct, $effIncAddons, true);
                        }
                    }
                    continue;
                }
                $ov = $cmsItemsById[$id];

                if (!empty($ov['is_custom'])) {
                    $it['is_custom'] = true;
                }
                if (array_key_exists('hidden', $ov)) {
                    $it['hidden'] = !empty($ov['hidden']);
                }
                if (isset($ov['sort_order']) && is_numeric($ov['sort_order'])) {
                    $it['sort_order'] = (int) $ov['sort_order'];
                }
                if (!empty($ov['slug']) && is_string($ov['slug'])) {
                    $cleanSlug = strtolower((string) preg_replace('/[^a-z0-9\-]/i', '-', trim($ov['slug'], '/')));
                    if ($cleanSlug !== '') {
                        $it['slug'] = $cleanSlug;
                    }
                }
                if (!empty($ov['section']) && in_array($ov['section'], ['tours', 'courses'], true)) {
                    $it['section'] = $ov['section'];
                }
                if (!empty($ov['img']) && is_string($ov['img'])) {
                    $normImg = sc_cms_norm_catalog_img($ov['img']);
                    if ($normImg !== '') {
                        $it['img'] = $normImg;
                    }
                }
                if (array_key_exists('popular', $ov)) {
                    $it['popular'] = !empty($ov['popular']);
                }

                // 8-language name / desc / duration (stamped across all 8 langs for Meta i18n feeds & active LANG)
                $rawI18nOv = is_array($ov['i18n'] ?? null) ? $ov['i18n'] : [];
                $i18nOv = [];
                foreach ($rawI18nOv as $ik => $iv) {
                    if (is_string($ik) && is_array($iv)) {
                        $i18nOv[$ik] = $iv;
                    }
                }
                foreach (['name', 'desc', 'duration'] as $topF) {
                    if (isset($ov[$topF])) {
                        if (is_array($ov[$topF])) {
                            foreach ($ov[$topF] as $lgKey => $lgVal) {
                                if (is_string($lgKey) && is_scalar($lgVal) && !is_bool($lgVal)) {
                                    if (!isset($i18nOv[$lgKey]) || !is_array($i18nOv[$lgKey])) {
                                        $i18nOv[$lgKey] = [];
                                    }
                                    if (!isset($i18nOv[$lgKey][$topF])) {
                                        $i18nOv[$lgKey][$topF] = (string) $lgVal;
                                    }
                                }
                            }
                        } elseif (is_string($ov[$topF])) {
                            if (!isset($i18nOv['en']) || !is_array($i18nOv['en'])) {
                                $i18nOv['en'] = [];
                            }
                            if ($topF === 'name') {
                                if (trim($ov[$topF]) !== '' && empty($i18nOv['en']['name'])) {
                                    $i18nOv['en']['name'] = $ov[$topF];
                                }
                            } elseif (!isset($i18nOv['en'][$topF])) {
                                $i18nOv['en'][$topF] = $ov[$topF];
                            }
                        }
                    }
                }
                foreach ($allLangs as $lg) {
                    if (!isset($i18nOv[$lg]) || !is_array($i18nOv[$lg])) {
                        $i18nOv[$lg] = [];
                    }
                    foreach (['name', 'desc', 'duration'] as $f) {
                        $flatKey = $f . '_' . $lg;
                        if (isset($ov[$flatKey]) && is_string($ov[$flatKey]) && !isset($i18nOv[$lg][$f])) {
                            $i18nOv[$lg][$f] = $ov[$flatKey];
                        }
                    }
                    $lgBlock = $i18nOv[$lg];
                    if ($lg === 'en') {
                        $enN = trim(sc_cms_str($lgBlock['name'] ?? ''));
                        if ($enN !== '') {
                            $it['name'] = $enN;
                        }
                        if (array_key_exists('desc', $lgBlock) && is_scalar($lgBlock['desc']) && !is_bool($lgBlock['desc'])) {
                            $it['desc'] = trim((string) $lgBlock['desc']);
                        }
                        if (array_key_exists('duration', $lgBlock) && is_scalar($lgBlock['duration']) && !is_bool($lgBlock['duration'])) {
                            $it['duration'] = trim((string) $lgBlock['duration']);
                        }
                    } else {
                        $locN = trim(sc_cms_str($lgBlock['name'] ?? ''));
                        if ($locN !== '') {
                            $it['name_' . $lg] = $locN;
                        }
                        $locD = trim(sc_cms_str($lgBlock['desc'] ?? ''));
                        if ($locD !== '') {
                            $it['desc_' . $lg] = $locD;
                        }
                        $locDur = trim(sc_cms_str($lgBlock['duration'] ?? ''));
                        if ($locDur !== '') {
                            $it['duration_' . $lg] = $locDur;
                        }
                    }
                }
                if (empty($i18nOv['ar']['duration']) && !empty($it['duration']) && is_string($it['duration']) && isset($arDurMap[$it['duration']])) {
                    $it['duration_ar'] = $arDurMap[$it['duration']];
                }

                // Custom localized badge (`$ov['badge']` map or string -> `$it['badge_text']`)
                if (array_key_exists('badge', $ov)) {
                    $it['badge'] = $ov['badge'];
                    if (is_array($ov['badge'])) {
                        $bTxt = trim(sc_cms_str($ov['badge'][$activeLang] ?? ($ov['badge']['en'] ?? '')));
                        if ($bTxt !== '') {
                            $it['badge_text'] = $bTxt;
                        } else {
                            unset($it['badge_text']);
                        }
                    } elseif (is_string($ov['badge'])) {
                        $bTxt = trim($ov['badge']);
                        if ($bTxt !== '') {
                            $it['badge_text'] = $bTxt;
                        } else {
                            unset($it['badge_text']);
                        }
                    } else {
                        unset($it['badge_text']);
                    }
                }

                // Always apply `$ov['unit']` unconditionally (live_prices.json has no `unit` column)
                if (array_key_exists('unit', $ov) && ($ov['unit'] === null || (is_scalar($ov['unit']) && !is_bool($ov['unit'])))) {
                    $u = trim(sc_cms_str($ov['unit']));
                    if ($u === '') {
                        unset($it['unit']);
                    } else {
                        $it['unit'] = $u;
                    }
                }

                $rawPriceTs = $ov['price_updated_at'] ?? null;
                $cmsPriceTs = is_scalar($rawPriceTs) && !is_bool($rawPriceTs) && trim((string) $rawPriceTs) !== ''
                    ? (int) strtotime((string) $rawPriceTs)
                    : $cmsDocTs;
                $itemInLive = is_array($liveItemsMap[$id] ?? null);

                if (!empty($it['is_custom'])) {
                    // 1) Always apply CMS item pricing first so custom items never collapse to placeholder €50
                    $recalcCustomGroup = ($effCatPct > 0.0 || ($effGlobalPct > 0.0 && $effGlobalAct !== 'NO'));
                    $it = sc_cms_apply_item_pricing($it, $ov, $effCatPct, $effGlobalPct, $effGlobalAct, $effIncAddons, $recalcCustomGroup);
                    // 2) Because sc_apply_live_prices() ran before custom items were injected, overlay live_prices.json when newer
                    if ($itemInLive && $cmsPriceTs < $liveSyncedTs && function_exists('sc_apply_live_price_to_item')) {
                        $it = sc_apply_live_price_to_item($it, $liveItemsMap[$id], $liveCatPct, $liveGlobalPct, $liveGlobalAct, $liveIncAddons);
                    }
                } elseif (!$itemInLive || $cmsPriceTs >= $liveSyncedTs) {
                    if ($itemInLive && $hasNewerGroupDisc
                        && !sc_cms_is_explicit_null_price($ov)
                        && !array_key_exists('standard_eur', $ov)
                        && !array_key_exists('regular_price', $ov)
                        && !array_key_exists('price', $ov)
                        && !array_key_exists('discount_pct', $ov)
                        && !array_key_exists('discount_price_eur', $ov)
                        && !array_key_exists('activate_discount', $ov)
                        && function_exists('sc_apply_live_price_to_item')
                    ) {
                        $it = sc_apply_live_price_to_item($it, $liveItemsMap[$id], $effCatPct, $effGlobalPct, $effGlobalAct, $effIncAddons);
                        $it = sc_cms_apply_item_pricing($it, $ov, $effCatPct, $effGlobalPct, $effGlobalAct, $effIncAddons, false);
                    } else {
                        $it = sc_cms_apply_item_pricing($it, $ov, $effCatPct, $effGlobalPct, $effGlobalAct, $effIncAddons, $hasNewerGroupDisc && !$itemInLive);
                    }
                } elseif (!empty($movedCatIds[$id]) && function_exists('sc_apply_live_price_to_item')) {
                    // Baseline item moved to a different category in CMS -> re-evaluate live sheet with new category's discount
                    $it = sc_apply_live_price_to_item($it, $liveItemsMap[$id], $liveCatPct, $liveGlobalPct, $liveGlobalAct, $liveIncAddons);
                }

                // Preserve CMS child_price when live_prices.json is newer but has no child_price_eur for this item
                if ($itemInLive && $cmsPriceTs < $liveSyncedTs
                    && ($liveItemsMap[$id]['child_price_eur'] ?? null) === null
                    && array_key_exists('child_price', $ov)
                ) {
                    $chNum = sc_cms_parse_pos_eur($ov['child_price']);
                    if ($chNum === null) {
                        unset($it['child_price']);
                    } else {
                        $curDiscRatio = (!empty($it['regular_price']) && isset($it['price']) && is_numeric($it['price']) && is_numeric($it['regular_price']) && is_finite((float) $it['price']) && is_finite((float) $it['regular_price']) && (float) $it['regular_price'] > (float) $it['price'])
                            ? (((float) $it['regular_price'] - (float) $it['price']) / (float) $it['regular_price'])
                            : 0.0;
                        $childFinal = $curDiscRatio > 0.0
                            ? max(1.0, round($chNum * (1.0 - $curDiscRatio)))
                            : $chNum;
                        $it['child_price'] = sc_clean_eur_val($childFinal);
                    }
                }

                // Symmetric: preserve CMS `save` (incl. clearing via 0/null/negative) when live_prices.json is newer
                // but carries no bundle_save_eur for this item, so the result never depends on a 1-second sync tick
                if ($itemInLive && $cmsPriceTs < $liveSyncedTs
                    && ($liveItemsMap[$id]['bundle_save_eur'] ?? null) === null
                    && array_key_exists('save', $ov)
                ) {
                    $saveNum = sc_cms_parse_pos_eur($ov['save']);
                    $curDiscDiff = (!empty($it['regular_price']) && isset($it['price']) && is_numeric($it['price']) && is_numeric($it['regular_price']) && is_finite((float) $it['price']) && is_finite((float) $it['regular_price']) && (float) $it['regular_price'] > (float) $it['price'])
                        ? ((float) $it['regular_price'] - (float) $it['price'])
                        : 0.0;
                    $saveTotal = ($saveNum ?? 0.0) + $curDiscDiff;
                    if (round($saveTotal, 2) >= 0.01) {
                        $it['save'] = sc_clean_eur_val($saveTotal);
                    } else {
                        unset($it['save']);
                    }
                }
            }
            unset($it);

            // Reorder group items via `group_orders["cat:group"]` / `group_orders["group"]` + `sort_order`
            $orderList = $grpOrders[$catKey . ':' . $gid] ?? $grpOrders[$gid] ?? null;
            $posMap = [];
            if (is_array($orderList)) {
                foreach (array_values($orderList) as $pos => $oid) {
                    if (is_string($oid) && $oid !== '') {
                        $posMap[$oid] = $pos;
                    }
                }
            }
            if ($posMap || array_filter($grp['items'], static fn(array $x): bool => isset($x['sort_order']))) {
                usort($grp['items'], static function (array $a, array $b) use ($posMap): int {
                    $idA = sc_cms_str($a['id'] ?? '');
                    $idB = sc_cms_str($b['id'] ?? '');
                    $pA = $posMap[$idA] ?? ($a['sort_order'] ?? (10000 + (int) ($a['_orig_idx'] ?? 0)));
                    $pB = $posMap[$idB] ?? ($b['sort_order'] ?? (10000 + (int) ($b['_orig_idx'] ?? 0)));
                    if ($pA !== $pB) {
                        return $pA <=> $pB;
                    }
                    return ((int) ($a['_orig_idx'] ?? 0)) <=> ((int) ($b['_orig_idx'] ?? 0));
                });
            }

            // Clean internal sort helper key, enforce final `null | > 0` price invariants, and filter hidden items
            $filtered = [];
            foreach ($grp['items'] as $itClean) {
                unset($itClean['_orig_idx']);
                $itClean = sc_cms_enforce_item_price_invariants($itClean);
                if (!$isAdminRaw && !empty($itClean['hidden'])) {
                    continue;
                }
                $filtered[] = $itClean;
            }
            $grp['items'] = $filtered;
        }
    }
    unset($cat, $grp);

    return $catalog;
}

/**
 * Sync CMS catalog pricing/discount state directly into `storage/live_prices.json`
 * so Master EUR Sheet (`1qFlbTo8EXccEZOt2zgmAP7bUjMVLJrPbSd9NqaVty4g`) & `live_prices.php`
 * stay 100% unified, while preserving baseline prices for `ins-3/7/10/14` and
 * honoring explicit `'price' => null` ("On Request") charters.
 *
 * @param array<string,mixed>      $cmsCatalog
 * @param array<string,mixed>|null $baseCatalog
 */
function sc_cms_sync_live_prices(array $cmsCatalog, ?array $baseCatalog = null): bool
{
    require_once ROOT_DIR . '/includes/live_prices.php';

    $existingLive = sc_load_live_prices() ?? [];
    $insBaseline = ['ins-3' => 15.0, 'ins-7' => 25.0, 'ins-10' => 35.0, 'ins-14' => 45.0];

    if ($baseCatalog === null && (empty($existingLive['items']) || !empty($cmsCatalog['items']))) {
        static $loadingRawCatalog = false;
        if (!$loadingRawCatalog && is_file(ROOT_DIR . '/data/catalog.php')) {
            $loadingRawCatalog = true;
            $prevRawFlag = $GLOBALS['SC_RAW_BASELINE_CATALOG_READ'] ?? false;
            $GLOBALS['SC_RAW_BASELINE_CATALOG_READ'] = true;
            try {
                $loadedCat = require ROOT_DIR . '/data/catalog.php';
                if (is_array($loadedCat)) {
                    $baseCatalog = $loadedCat;
                }
            } finally {
                $GLOBALS['SC_RAW_BASELINE_CATALOG_READ'] = $prevRawFlag;
                $loadingRawCatalog = false;
            }
        }
    }

    $baseById = [];
    if ($baseCatalog !== null) {
        foreach ($baseCatalog as $cat) {
            foreach (($cat['groups'] ?? []) as $grp) {
                foreach (($grp['items'] ?? []) as $it) {
                    $iid = sc_cms_str($it['id'] ?? '');
                    if ($iid !== '') {
                        $baseById[$iid] = $it;
                    }
                }
            }
        }
    }

    $globalRaw = is_array($cmsCatalog['global_discount'] ?? null)
        ? $cmsCatalog['global_discount']
        : (is_array($existingLive['global'] ?? null) ? $existingLive['global'] : []);
    $catsRaw = is_array($cmsCatalog['category_discounts'] ?? null)
        ? $cmsCatalog['category_discounts']
        : (is_array($existingLive['categories'] ?? null) ? $existingLive['categories'] : []);

    $mergedItems = is_array($existingLive['items'] ?? null) ? $existingLive['items'] : [];
    foreach ($baseById as $bid => $bit) {
        if (!isset($mergedItems[$bid])) {
            $stdPrice = $bit['regular_price'] ?? $bit['price'] ?? ($insBaseline[$bid] ?? null);
            $mergedItems[$bid] = [
                'standard_eur'       => is_numeric($stdPrice) ? (float) $stdPrice : ($insBaseline[$bid] ?? null),
                'activate_discount'  => 'AUTO',
                'discount_price_eur' => null,
                'discount_pct'       => 0.0,
                'child_price_eur'    => isset($bit['child_price']) && is_numeric($bit['child_price']) ? (float) $bit['child_price'] : null,
                'bundle_save_eur'    => isset($bit['save']) && is_numeric($bit['save']) ? (float) $bit['save'] : null,
            ];
        }
    }

    $cmsItems = is_array($cmsCatalog['items'] ?? null) ? $cmsCatalog['items'] : [];
    foreach ($cmsItems as $rawId => $ov) {
        if (!is_array($ov)) {
            continue;
        }
        $id = trim(sc_cms_str($ov['id'] ?? $rawId));
        if ($id === '' || !preg_match('/^[a-zA-Z0-9_\-]{1,64}$/', $id)) {
            continue;
        }
        if (!empty($ov['deleted'])) {
            if (!isset($insBaseline[$id])) {
                unset($mergedItems[$id]);
            }
            continue;
        }
        $prev = is_array($mergedItems[$id] ?? null) ? $mergedItems[$id] : [];
        $baseIt = $baseById[$id] ?? [];

        $explicitNullPrice = sc_cms_is_explicit_null_price($ov);
        $hasAdultPriceEdit = $explicitNullPrice
            || array_key_exists('standard_eur', $ov)
            || array_key_exists('regular_price', $ov)
            || array_key_exists('price', $ov)
            || array_key_exists('discount_pct', $ov)
            || array_key_exists('discount_price_eur', $ov)
            || array_key_exists('activate_discount', $ov);

        if ($explicitNullPrice) {
            $std = $insBaseline[$id] ?? null;
            $discPrice = null;
            $discPct = 0.0;
            $act = 'NO';
        } elseif ($hasAdultPriceEdit) {
            $fallbackCustomStd = ($baseIt === []) ? 50.0 : null;
            $ovStdPos = sc_cms_parse_pos_eur($ov['standard_eur'] ?? null);
            $ovRegPos = sc_cms_parse_pos_eur($ov['regular_price'] ?? null);
            $ovPrcPos = sc_cms_parse_pos_eur($ov['price'] ?? null);

            $std = $ovStdPos
                ?? $ovRegPos
                ?? $ovPrcPos
                ?? sc_cms_parse_pos_eur($prev['standard_eur'] ?? null)
                ?? sc_cms_parse_pos_eur($baseIt['regular_price'] ?? null)
                ?? sc_cms_parse_pos_eur($baseIt['price'] ?? null)
                ?? ($insBaseline[$id] ?? $fallbackCustomStd);

            $discPrice = array_key_exists('discount_price_eur', $ov)
                ? sc_cms_parse_pos_eur($ov['discount_price_eur'])
                : null;
            if ($discPrice === null && $ovStdPos === null && $ovRegPos !== null && $ovPrcPos !== null) {
                if ($ovRegPos > $ovPrcPos) {
                    $std = $ovRegPos;
                    $discPrice = $ovPrcPos;
                } else {
                    $std = $ovPrcPos;
                }
            }
            $discPct = array_key_exists('discount_pct', $ov)
                ? sc_parse_sheet_pct($ov['discount_pct'])
                : 0.0;
            $act = strtoupper(trim(sc_cms_str($ov['activate_discount'] ?? 'AUTO', 'AUTO')));
        } else {
            // Non-pricing CMS override (e.g. i18n copy, badge, unit, child_price) -> preserve prior adult Sheet pricing
            $fallbackCustomStd = ($baseIt === [] && !array_key_exists('standard_eur', $prev)) ? 50.0 : null;
            $rawStd = array_key_exists('standard_eur', $prev)
                ? $prev['standard_eur']
                : ($baseIt['regular_price'] ?? $baseIt['price'] ?? ($insBaseline[$id] ?? $fallbackCustomStd));
            $std = sc_cms_parse_pos_eur($rawStd) ?? ($insBaseline[$id] ?? null);
            $discPrice = isset($prev['discount_price_eur']) ? sc_cms_parse_pos_eur($prev['discount_price_eur']) : null;
            $discPct   = isset($prev['discount_pct']) ? sc_parse_sheet_pct($prev['discount_pct']) : 0.0;
            $act       = strtoupper(trim(sc_cms_str($prev['activate_discount'] ?? 'AUTO', 'AUTO')));
        }

        $mergedItems[$id] = [
            'standard_eur'       => $std,
            'activate_discount'  => $act,
            'discount_price_eur' => $discPrice,
            'discount_pct'       => $discPct,
            'child_price_eur'    => array_key_exists('child_price', $ov)
                ? sc_cms_parse_pos_eur($ov['child_price'])
                : (isset($prev['child_price_eur']) ? sc_cms_parse_pos_eur($prev['child_price_eur']) : null),
            'bundle_save_eur'    => $std !== null
                ? (array_key_exists('save', $ov) ? sc_cms_parse_pos_eur($ov['save']) : (isset($prev['bundle_save_eur']) ? sc_cms_parse_pos_eur($prev['bundle_save_eur']) : null))
                : null,
        ];
    }

    // Unconditionally guarantee ins-3/7/10/14 exist with non-null baseline EUR in live_prices.json
    foreach ($insBaseline as $insId => $insEur) {
        if (!isset($mergedItems[$insId]) || !is_array($mergedItems[$insId])) {
            $mergedItems[$insId] = [
                'standard_eur'       => $insEur,
                'activate_discount'  => 'AUTO',
                'discount_price_eur' => null,
                'discount_pct'       => 0.0,
                'child_price_eur'    => null,
                'bundle_save_eur'    => null,
            ];
        } elseif (($mergedItems[$insId]['standard_eur'] ?? null) === null || !is_numeric($mergedItems[$insId]['standard_eur']) || (float) $mergedItems[$insId]['standard_eur'] <= 0) {
            $mergedItems[$insId]['standard_eur'] = $insEur;
        }
    }

    $normalized = sc_normalize_live_price_payload([
        'sheet_id'   => defined('PRICE_SHEET_ID') ? PRICE_SHEET_ID : '1qFlbTo8EXccEZOt2zgmAP7bUjMVLJrPbSd9NqaVty4g',
        'global'     => [
            'discount_pct'   => $globalRaw['discount_pct'] ?? 0,
            'activate'       => $globalRaw['activate'] ?? 'AUTO',
            'include_addons' => !empty($globalRaw['include_addons']) ? 'YES' : 'NO',
            'promo_label'    => $globalRaw['promo_label'] ?? '',
        ],
        'categories' => $catsRaw,
        'items'      => $mergedItems,
    ]);

    return sc_save_live_prices($normalized);
}

/* =========================================================================
 * 3. Namespace: `items_seo` -> `sc_cms_apply_items_seo()` + FAQ/Related/Resolved Helpers
 * ======================================================================= */

/**
 * Overlay CMS `items_seo` & `hubs` metadata onto `$seoAll` (all 8 languages).
 *
 * @param array<string,mixed> $data
 * @return array<string,mixed>
 */
function sc_cms_apply_items_seo(array $data): array
{
    $cms = sc_cms_get('items_seo', []);
    if (empty($cms)) {
        return $data;
    }

    if (!isset($data['hubs']) || !is_array($data['hubs'])) {
        $data['hubs'] = [];
    }
    $cmsHubs = is_array($cms['hubs'] ?? null) ? $cms['hubs'] : [];
    foreach ($cmsHubs as $catKey => $hOv) {
        if (!is_string($catKey) || !is_array($hOv) || !isset($data['hubs'][$catKey]) || !is_array($data['hubs'][$catKey])) {
            continue;
        }
        $i18nHub = is_array($hOv['i18n'] ?? null) ? $hOv['i18n'] : $hOv;
        foreach (sc_cms_supported_langs() as $lg) {
            $hb = is_array($i18nHub[$lg] ?? null) ? $i18nHub[$lg] : [];
            foreach (['h1', 'meta_title', 'meta_desc', 'sub', 'aeo_answer'] as $f) {
                if (isset($hb[$f]) && is_string($hb[$f]) && trim($hb[$f]) !== '') {
                    if (!isset($data['hubs'][$catKey][$f]) || !is_array($data['hubs'][$catKey][$f])) {
                        $data['hubs'][$catKey][$f] = [];
                    }
                    $data['hubs'][$catKey][$f][$lg] = trim($hb[$f]);
                }
            }
            if (isset($hb['highlights']) && is_array($hb['highlights']) && $hb['highlights'] !== []) {
                $cleanHighlights = sc_cms_str_list($hb['highlights']);
                if ($cleanHighlights !== []) {
                    if (!isset($data['hubs'][$catKey]['highlights']) || !is_array($data['hubs'][$catKey]['highlights'])) {
                        $data['hubs'][$catKey]['highlights'] = [];
                    }
                    $data['hubs'][$catKey]['highlights'][$lg] = $cleanHighlights;
                }
            }
            if (isset($hb['faqs']) && is_array($hb['faqs']) && $hb['faqs'] !== []) {
                $cleanHubFaqs = [];
                foreach ($hb['faqs'] as $hf) {
                    if (!is_array($hf)) {
                        continue;
                    }
                    $hq = is_array($hf['q'] ?? null) ? trim(sc_cms_str($hf['q'][$lg] ?? ($hf['q']['en'] ?? ''))) : trim(sc_cms_str($hf['q'] ?? ($hf[0] ?? '')));
                    $ha = is_array($hf['a'] ?? null) ? trim(sc_cms_str($hf['a'][$lg] ?? ($hf['a']['en'] ?? ''))) : trim(sc_cms_str($hf['a'] ?? ($hf[1] ?? '')));
                    if ($hq !== '' && $ha !== '') {
                        $cleanHubFaqs[] = ['q' => $hq, 'a' => $ha];
                    }
                }
                if ($cleanHubFaqs !== []) {
                    if (!isset($data['hubs'][$catKey]['faqs_i18n']) || !is_array($data['hubs'][$catKey]['faqs_i18n'])) {
                        $data['hubs'][$catKey]['faqs_i18n'] = [];
                    }
                    $data['hubs'][$catKey]['faqs_i18n'][$lg] = $cleanHubFaqs;
                }
            }
        }
    }

    if (!isset($data['items']) || !is_array($data['items'])) {
        $data['items'] = [];
    }
    $cmsItems = is_array($cms['items'] ?? null) ? $cms['items'] : $cms;
    unset($cmsItems['hubs']);

    foreach ($cmsItems as $itemId => $entry) {
        if (!is_string($itemId) || $itemId === '' || !is_array($entry)) {
            continue;
        }
        if (!isset($data['items'][$itemId]) || !is_array($data['items'][$itemId])) {
            $data['items'][$itemId] = [];
        }
        if (isset($entry['related']) && is_array($entry['related'])) {
            $relIds = array_values(array_unique(sc_cms_str_list($entry['related'])));
            $data['items'][$itemId]['related'] = $relIds;
        }

        $perLang = is_array($entry['i18n'] ?? null) ? $entry['i18n'] : $entry;
        foreach (sc_cms_supported_langs() as $lg) {
            if (!isset($perLang[$lg]) || !is_array($perLang[$lg])) {
                continue;
            }
            $lb = $perLang[$lg];
            if (!isset($data['items'][$itemId]['_cms_i18n']) || !is_array($data['items'][$itemId]['_cms_i18n'])) {
                $data['items'][$itemId]['_cms_i18n'] = [];
            }
            $data['items'][$itemId]['_cms_i18n'][$lg] = $lb;
            foreach (['h1', 'meta_title', 'meta_desc', 'aeo_answer'] as $seoField) {
                if (isset($lb[$seoField]) && is_string($lb[$seoField]) && trim($lb[$seoField]) !== '') {
                    if (!isset($data['items'][$itemId][$seoField]) || !is_array($data['items'][$itemId][$seoField])) {
                        $data['items'][$itemId][$seoField] = [];
                    }
                    $data['items'][$itemId][$seoField][$lg] = trim($lb[$seoField]);
                }
            }
        }
    }

    return $data;
}

/**
 * Return CMS-overridden related catalog item IDs for `$id`, or `null` if not overridden.
 *
 * @return list<string>|null
 */
function sc_cms_item_related_override(string $id): ?array
{
    $cms = sc_cms_get('items_seo', []);
    $items = is_array($cms['items'] ?? null) ? $cms['items'] : $cms;
    $entry = $items[$id] ?? null;
    if (!is_array($entry) || !array_key_exists('related', $entry) || !is_array($entry['related'])) {
        return null;
    }
    return array_values(array_unique(sc_cms_str_list($entry['related'])));
}

/**
 * Return CMS-overridden per-trip FAQs `[['q'=>string,'a'=>string], ...]` for `$id` in `$lang`, or `null`.
 *
 * @return list<array{q:string,a:string}>|null
 */
function sc_cms_item_faqs_override(string $id, string $lang): ?array
{
    $cms = sc_cms_get('items_seo', []);
    $items = is_array($cms['items'] ?? null) ? $cms['items'] : $cms;
    $entry = $items[$id] ?? null;
    if (!is_array($entry)) {
        return null;
    }
    $perLang = is_array($entry['i18n'] ?? null) ? $entry['i18n'] : $entry;
    $rawFaqs = (isset($perLang[$lang]) && is_array($perLang[$lang])) ? ($perLang[$lang]['faqs'] ?? null) : null;
    if ($rawFaqs === null && isset($entry['faqs']) && is_array($entry['faqs']) && isset($entry['faqs'][$lang]) && is_array($entry['faqs'][$lang])) {
        $rawFaqs = $entry['faqs'][$lang];
    }
    if (!is_array($rawFaqs)) {
        return null;
    }
    $out = [];
    foreach ($rawFaqs as $f) {
        if (!is_array($f)) {
            continue;
        }
        $rawQ = $f['q'] ?? ($f[0] ?? '');
        $rawA = $f['a'] ?? ($f[1] ?? '');
        $q = is_array($rawQ) ? trim(sc_cms_str($rawQ[$lang] ?? ($rawQ['en'] ?? ''))) : trim(sc_cms_str($rawQ));
        $a = is_array($rawA) ? trim(sc_cms_str($rawA[$lang] ?? ($rawA['en'] ?? ''))) : trim(sc_cms_str($rawA));
        if ($q !== '' && $a !== '') {
            $out[] = ['q' => $q, 'a' => $a];
        }
    }
    return $out !== [] ? $out : null;
}

/**
 * Final-stage overlay applied at the exit of `sc_resolve_item_seo()` so owner edits in
 * `storage/cms/items_seo.json` take top priority across all 8 languages without getting
 * overwritten by `item_templates.php` or `sc_enrich_item_seo()`.
 *
 * @param array<string,mixed> $resolved
 * @return array<string,mixed>
 */
function sc_cms_overlay_resolved_item_seo(string $id, string $lang, array $resolved, bool $isCustomItem = false): array
{
    if ($id === '') {
        return $resolved;
    }
    $cms = sc_cms_get('items_seo', []);
    if (empty($cms)) {
        return $resolved;
    }
    $items = is_array($cms['items'] ?? null) ? $cms['items'] : $cms;
    $entry = $items[$id] ?? null;
    if (!is_array($entry)) {
        return $resolved;
    }
    $perLang = is_array($entry['i18n'] ?? null) ? $entry['i18n'] : $entry;
    $ov = is_array($perLang[$lang] ?? null)
        ? $perLang[$lang]
        : ($isCustomItem && is_array($perLang['en'] ?? null) ? $perLang['en'] : null);

    if (is_array($ov)) {
        foreach (['h1', 'meta_title', 'meta_desc', 'aeo_answer'] as $scalarKey) {
            if (isset($ov[$scalarKey]) && is_string($ov[$scalarKey]) && trim($ov[$scalarKey]) !== '') {
                $resolved[$scalarKey] = trim($ov[$scalarKey]);
            }
        }
        foreach (['overview', 'included', 'excluded', 'ideal_for'] as $listKey) {
            if (array_key_exists($listKey, $ov) && is_array($ov[$listKey])) {
                $cleanList = sc_cms_str_list($ov[$listKey]);
                if ($cleanList !== [] || !empty($ov['_allow_empty_' . $listKey])) {
                    $resolved[$listKey] = $cleanList;
                }
            }
        }
        if (isset($ov['specs']) && is_array($ov['specs'])) {
            $normSpecs = [];
            foreach ($ov['specs'] as $sp) {
                if (!is_array($sp)) {
                    continue;
                }
                $lbl = trim(sc_cms_str($sp['label'] ?? ($sp[0] ?? '')));
                $val = trim(sc_cms_str($sp['val'] ?? ($sp['value'] ?? ($sp[1] ?? ''))));
                if ($lbl !== '' && $val !== '') {
                    $normSpecs[] = [$lbl, $val];
                }
            }
            if ($normSpecs !== []) {
                $resolved['specs'] = $normSpecs;
            }
        }
        if (isset($ov['steps']) && is_array($ov['steps'])) {
            $normSteps = [];
            foreach ($ov['steps'] as $st) {
                if (!is_array($st)) {
                    continue;
                }
                $ttl = trim(sc_cms_str($st['title'] ?? ($st[0] ?? '')));
                $txt = trim(sc_cms_str($st['text'] ?? ($st[1] ?? '')));
                if ($ttl !== '' && $txt !== '') {
                    $normSteps[] = [$ttl, $txt];
                }
            }
            if ($normSteps !== []) {
                $resolved['steps'] = $normSteps;
            }
        }
    }

    $cmsFaqs = sc_cms_item_faqs_override($id, $lang);
    if ($cmsFaqs === null && $isCustomItem && $lang !== 'en') {
        $cmsFaqs = sc_cms_item_faqs_override($id, 'en');
    }
    if ($cmsFaqs !== null) {
        $pairs = [];
        foreach ($cmsFaqs as $pair) {
            $pairs[] = [$pair['q'], $pair['a']];
        }
        $resolved['faqs'] = $pairs;
    }

    return $resolved;
}

/* =========================================================================
 * 4. Namespace: `translations_{lang}` -> `sc_cms_apply_translations()`
 * ======================================================================= */

/**
 * Overlay CMS UI translation strings onto `$GLOBALS['SC_STRINGS']`.
 *
 * @param array<string,string> $strings
 * @return array<string,string>
 */
function sc_cms_apply_translations(array $strings, string $lang): array
{
    $lg = strtolower(trim($lang));
    if (!in_array($lg, sc_cms_supported_langs(), true)) {
        return $strings;
    }
    $ov = sc_cms_get('translations_' . $lg, []);
    if (isset($ov['strings']) && is_array($ov['strings'])) {
        $ov = $ov['strings'];
    }
    if (empty($ov)) {
        return $strings;
    }
    foreach ($ov as $k => $v) {
        if (is_string($k) && $k !== '' && is_scalar($v) && !is_bool($v) && trim((string) $v) !== '') {
            $strings[$k] = (string) $v;
        }
    }
    return $strings;
}

/* =========================================================================
 * 5. Namespace: `banners` -> `sc_cms_apply_promo_banner()`
 * ======================================================================= */

/**
 * Overlay CMS promo banner settings & 8-language copy for theme (`dives`, `intro`, `boats`, `brand`, `bundles`).
 *
 * @param array<string,mixed> $cfg
 * @return array<string,mixed>
 */
function sc_cms_apply_promo_banner(string $theme, array $cfg, string $lang): array
{
    $cfg['enabled'] = $cfg['enabled'] ?? true;
    $cms = sc_cms_get('banners', []);
    if (empty($cms)) {
        return $cfg;
    }

    if (array_key_exists('enabled', $cms) && $cms['enabled'] === false) {
        $cfg['enabled'] = false;
    }

    if (isset($cms['side_perks']) && is_array($cms['side_perks'])) {
        $perksRaw = $cms['side_perks'][$lang] ?? $cms['side_perks']['en'] ?? null;
        if (is_array($perksRaw)) {
            $cleanPerks = sc_cms_str_list($perksRaw);
            if ($cleanPerks !== []) {
                $cfg['perks'] = $cleanPerks;
            }
        }
    }

    $themes = is_array($cms['themes'] ?? null) ? $cms['themes'] : $cms;
    $tOv = $themes[$theme] ?? null;
    if (!is_array($tOv)) {
        return $cfg;
    }

    if (array_key_exists('enabled', $tOv)) {
        $cfg['enabled'] = (bool) $tOv['enabled'] && ($cfg['enabled'] !== false);
    }
    if (!empty($tOv['img']) && is_string($tOv['img'])) {
        $normImg = sc_cms_norm_asset_rel($tOv['img']);
        if ($normImg !== '') {
            $cfg['img'] = $normImg;
        }
    }
    if (isset($tOv['wa']) && is_string($tOv['wa']) && trim($tOv['wa']) !== '') {
        $cfg['wa'] = trim($tOv['wa']);
    }
    if (array_key_exists('ext', $tOv)) {
        $cfg['ext'] = !empty($tOv['ext']);
    }
    if (isset($tOv['href']) && is_string($tOv['href']) && trim($tOv['href']) !== '') {
        $rawHref = trim($tOv['href']);
        if (preg_match('#^https?://#i', $rawHref)) {
            $cfg['href'] = $rawHref;
            if (!array_key_exists('ext', $tOv)) {
                $cfg['ext'] = true;
            }
        } elseif (function_exists('page_link')) {
            $cfg['href'] = page_link($rawHref, '', $lang);
        } else {
            $cfg['href'] = $rawHref;
        }
    }

    $i18nTheme = is_array($tOv['i18n'] ?? null) ? $tOv['i18n'] : [];
    $i18nLangBlock = is_array($i18nTheme[$lang] ?? null) ? $i18nTheme[$lang] : [];
    $i18nEnBlock = is_array($i18nTheme['en'] ?? null) ? $i18nTheme['en'] : [];
    foreach (['badge', 'title', 'desc', 'cta'] as $field) {
        $val = $i18nLangBlock[$field]
            ?? (is_array($tOv[$field] ?? null) ? ($tOv[$field][$lang] ?? $tOv[$field]['en'] ?? null) : null)
            ?? $i18nEnBlock[$field]
            ?? (is_scalar($tOv[$field] ?? null) && !is_bool($tOv[$field]) ? (string) $tOv[$field] : null);
        if (is_scalar($val) && !is_bool($val) && trim((string) $val) !== '') {
            $cfg[$field] = trim((string) $val);
        }
    }

    return $cfg;
}

/* =========================================================================
 * 6. Namespace: `guides` -> `sc_cms_apply_guides()`
 * ======================================================================= */

/**
 * Overlay CMS guides CRUD, 8-language content, ordering, and visibility.
 *
 * @param array<string,array<string,mixed>> $guides
 * @return array<string,array<string,mixed>>
 */
function sc_cms_apply_guides(array $guides): array
{
    $cms = sc_cms_get('guides', []);
    $isAdminRaw = defined('SC_CMS_ADMIN_RAW') && SC_CMS_ADMIN_RAW === true;

    if (empty($cms)) {
        if (!$isAdminRaw) {
            foreach ($guides as $k => $g) {
                if (!empty($g['hidden'])) {
                    unset($guides[$k]);
                }
            }
        }
        return $guides;
    }

    $items = is_array($cms['guides'] ?? null)
        ? $cms['guides']
        : (is_array($cms['items'] ?? null) ? $cms['items'] : $cms);
    unset($items['order']);

    foreach ($items as $rawSlug => $gOv) {
        if (!is_array($gOv)) {
            continue;
        }
        $slug = strtolower(trim(sc_cms_str($gOv['slug'] ?? $rawSlug), '/'));
        $slug = (string) preg_replace('/[^a-z0-9\-]/', '-', $slug);
        if ($slug === '') {
            continue;
        }

        if (!empty($gOv['deleted'])) {
            unset($guides[$slug]);
            if (is_string($rawSlug) && $rawSlug !== $slug) {
                unset($guides[$rawSlug]);
            }
            continue;
        }

        $targetKey = isset($guides[$slug]) ? $slug : (is_string($rawSlug) && isset($guides[$rawSlug]) ? $rawSlug : $slug);
        $cur = is_array($guides[$targetKey] ?? null) ? $guides[$targetKey] : [
            'slug'        => $slug,
            'img'         => 'images/hero.jpg',
            'read_min'    => 5,
            'updated'     => gmdate('Y-m-d'),
            'related_ids' => [],
            'is_custom'   => true,
            'en'          => [],
        ];

        $cur['slug'] = $slug;
        if (!empty($gOv['is_custom'])) {
            $cur['is_custom'] = true;
        }
        if (array_key_exists('hidden', $gOv)) {
            $cur['hidden'] = !empty($gOv['hidden']);
        }
        if (isset($gOv['sort_order']) && is_numeric($gOv['sort_order'])) {
            $cur['sort_order'] = (int) $gOv['sort_order'];
        }
        if (!empty($gOv['img']) && is_string($gOv['img'])) {
            $normImg = sc_cms_norm_asset_rel($gOv['img']);
            if ($normImg !== '') {
                $cur['img'] = $normImg;
            }
        }
        if (isset($gOv['read_min']) && is_numeric($gOv['read_min'])) {
            $cur['read_min'] = max(1, (int) $gOv['read_min']);
        }
        if (!empty($gOv['updated']) && is_string($gOv['updated'])) {
            $cur['updated'] = trim($gOv['updated']);
        }
        if (isset($gOv['related_ids']) && is_array($gOv['related_ids'])) {
            $cur['related_ids'] = sc_cms_str_list($gOv['related_ids']);
        }

        $i18nBlocks = is_array($gOv['i18n'] ?? null) ? $gOv['i18n'] : $gOv;
        foreach (sc_cms_supported_langs() as $lg) {
            if (!isset($i18nBlocks[$lg]) || !is_array($i18nBlocks[$lg])) {
                continue;
            }
            $lb = $i18nBlocks[$lg];
            $existingLang = is_array($cur[$lg] ?? null) ? $cur[$lg] : [];
            $cmsLangPatch = (is_array($cur['_cms_i18n'] ?? null) && is_array($cur['_cms_i18n'][$lg] ?? null)) ? $cur['_cms_i18n'][$lg] : [];

            foreach (['badge', 'title', 'meta_title', 'meta_desc', 'excerpt', 'aeo_answer'] as $sf) {
                if (isset($lb[$sf]) && is_string($lb[$sf]) && trim($lb[$sf]) !== '') {
                    $existingLang[$sf] = trim($lb[$sf]);
                    $cmsLangPatch[$sf] = trim($lb[$sf]);
                }
            }
            foreach (['key_facts', 'sections', 'faqs'] as $af) {
                if (isset($lb[$af]) && is_array($lb[$af]) && $lb[$af] !== []) {
                    $existingLang[$af] = $lb[$af];
                    $cmsLangPatch[$af] = $lb[$af];
                }
            }

            $cur[$lg] = $existingLang;
            if (!isset($cur['_cms_i18n']) || !is_array($cur['_cms_i18n'])) {
                $cur['_cms_i18n'] = [];
            }
            $cur['_cms_i18n'][$lg] = $cmsLangPatch;
        }

        if ($targetKey !== $slug) {
            unset($guides[$targetKey]);
        }
        $guides[$slug] = $cur;
    }

    // Reorder by `$cms['order']` or `sort_order`
    $orderSlugs = is_array($cms['order'] ?? null) ? array_values($cms['order']) : [];
    if ($orderSlugs !== [] || array_filter($guides, static fn(array $x): bool => isset($x['sort_order']))) {
        $posMap = [];
        foreach ($orderSlugs as $idx => $os) {
            if (is_string($os) && $os !== '') {
                $posMap[$os] = $idx;
            }
        }
        $keys = array_keys($guides);
        $origPos = array_flip($keys);
        uksort($guides, static function (string $a, string $b) use ($guides, $posMap, $origPos): int {
            $sa = (string) ($guides[$a]['slug'] ?? $a);
            $sb = (string) ($guides[$b]['slug'] ?? $b);
            $pa = $posMap[$sa] ?? ($guides[$a]['sort_order'] ?? (10000 + ($origPos[$a] ?? 0)));
            $pb = $posMap[$sb] ?? ($guides[$b]['sort_order'] ?? (10000 + ($origPos[$b] ?? 0)));
            return $pa !== $pb ? ($pa <=> $pb) : (($origPos[$a] ?? 0) <=> ($origPos[$b] ?? 0));
        });
    }

    if (!$isAdminRaw) {
        foreach ($guides as $k => $g) {
            if (!empty($g['hidden'])) {
                unset($guides[$k]);
            }
        }
    }

    return $guides;
}

/* =========================================================================
 * 7. Namespaces: `faq_hub` & `courses_journey`
 * ======================================================================= */

/**
 * Overlay CMS `/faq` Hub categories & 8-language Q&As (`storage/cms/faq_hub.json`).
 *
 * @param array<string,mixed> $hub
 * @return array<string,mixed>
 */
function sc_cms_apply_faq_hub(array $hub): array
{
    $cms = sc_cms_get('faq_hub', []);
    $isAdminRaw = defined('SC_CMS_ADMIN_RAW') && SC_CMS_ADMIN_RAW === true;
    if (empty($cms)) {
        return $hub;
    }

    $cats = is_array($hub['categories'] ?? null) ? $hub['categories'] : [];
    $cmsCats = is_array($cms['categories'] ?? null) ? $cms['categories'] : [];

    foreach ($cmsCats as $catId => $cOv) {
        if (!is_string($catId) || $catId === '' || !is_array($cOv)) {
            continue;
        }
        if (!empty($cOv['deleted'])) {
            unset($cats[$catId]);
            continue;
        }
        $cur = is_array($cats[$catId] ?? null) ? $cats[$catId] : [
            'icon'  => '❓',
            'label' => ['en' => ucfirst($catId)],
            'faqs'  => [],
        ];
        if (!empty($cOv['icon']) && is_string($cOv['icon'])) {
            $cur['icon'] = trim($cOv['icon']);
        }
        if (array_key_exists('hidden', $cOv)) {
            $cur['hidden'] = !empty($cOv['hidden']);
        }
        if (isset($cOv['label']) && is_array($cOv['label'])) {
            if (!isset($cur['label']) || !is_array($cur['label'])) {
                $cur['label'] = [];
            }
            foreach ($cOv['label'] as $lg => $lbl) {
                if (is_string($lg) && is_string($lbl) && trim($lbl) !== '') {
                    $cur['label'][$lg] = trim($lbl);
                }
            }
        }
        if (isset($cOv['faqs']) && is_array($cOv['faqs'])) {
            $normFaqs = [];
            foreach ($cOv['faqs'] as $f) {
                if (!is_array($f) || !empty($f['deleted'])) {
                    continue;
                }
                if (!$isAdminRaw && !empty($f['hidden'])) {
                    continue;
                }
                $qMap = sc_cms_lang_map($f['q'] ?? null);
                $aMap = sc_cms_lang_map($f['a'] ?? null);
                $hasQ = array_filter($qMap, static fn(string $s): bool => $s !== '') !== [];
                $hasA = array_filter($aMap, static fn(string $s): bool => $s !== '') !== [];
                if ($hasQ && $hasA) {
                    $entry = ['q' => $qMap, 'a' => $aMap];
                    if (!empty($f['hidden'])) {
                        $entry['hidden'] = true;
                    }
                    $normFaqs[] = $entry;
                }
            }
            $cur['faqs'] = $normFaqs;
        }
        $cats[$catId] = $cur;
    }

    if (isset($cms['category_order']) && is_array($cms['category_order'])) {
        $ordered = [];
        foreach ($cms['category_order'] as $cid) {
            if (is_string($cid) && isset($cats[$cid])) {
                $ordered[$cid] = $cats[$cid];
            }
        }
        foreach ($cats as $cid => $cVal) {
            if (!isset($ordered[$cid])) {
                $ordered[$cid] = $cVal;
            }
        }
        $cats = $ordered;
    }

    if (!$isAdminRaw) {
        foreach ($cats as $cid => $cVal) {
            if (!empty($cVal['hidden'])) {
                unset($cats[$cid]);
            }
        }
    }

    $hub['categories'] = $cats;
    return $hub;
}

/**
 * Overlay CMS 8-language PADI Courses Journey copy (`storage/cms/courses_journey.json`).
 *
 * @param array<string,array<string,string>> $journey
 * @return array<string,array<string,string>>
 */
function sc_cms_apply_courses_journey(array $journey): array
{
    $cms = sc_cms_get('courses_journey', []);
    if (empty($cms)) {
        return $journey;
    }

    // Support field-major (`fields[key][lang]`) and lang-major (`i18n[lang][key]` or `[lang][key]`)
    if (isset($cms['fields']) && is_array($cms['fields'])) {
        foreach ($cms['fields'] as $key => $langMap) {
            if (!is_string($key) || $key === '' || !is_array($langMap)) {
                continue;
            }
            foreach ($langMap as $lg => $val) {
                if (in_array($lg, sc_cms_supported_langs(), true) && is_scalar($val) && !is_bool($val) && trim((string) $val) !== '') {
                    if (!isset($journey[$lg]) || !is_array($journey[$lg])) {
                        $journey[$lg] = [];
                    }
                    $journey[$lg][$key] = trim((string) $val);
                }
            }
        }
    }

    $byLang = is_array($cms['i18n'] ?? null) ? $cms['i18n'] : $cms;
    foreach (sc_cms_supported_langs() as $lg) {
        if (!isset($byLang[$lg]) || !is_array($byLang[$lg])) {
            continue;
        }
        if (!isset($journey[$lg]) || !is_array($journey[$lg])) {
            $journey[$lg] = [];
        }
        foreach ($byLang[$lg] as $key => $val) {
            if (is_string($key) && $key !== '' && is_scalar($val) && !is_bool($val) && trim((string) $val) !== '') {
                $journey[$lg][$key] = trim((string) $val);
            }
        }
    }

    return $journey;
}

/* =========================================================================
 * 8. Namespaces: `item_galleries` & `gallery_team`
 * ======================================================================= */

/**
 * Overlay CMS per-item photo/video galleries (`storage/cms/item_galleries.json`).
 *
 * @param array<string,array<string,mixed>> $gals
 * @return array<string,array<string,mixed>>
 */
function sc_cms_apply_item_galleries(array $gals): array
{
    $cms = sc_cms_get('item_galleries', []);
    if (empty($cms)) {
        return $gals;
    }
    $items = is_array($cms['items'] ?? null) ? $cms['items'] : $cms;
    foreach ($items as $itemId => $ov) {
        if (!is_string($itemId) || $itemId === '' || !is_array($ov)) {
            continue;
        }
        if (!empty($ov['deleted'])) {
            unset($gals[$itemId]);
            continue;
        }
        $cur = is_array($gals[$itemId] ?? null) ? $gals[$itemId] : ['photos' => []];
        if (array_key_exists('photos', $ov) && is_array($ov['photos'])) {
            $photos = [];
            foreach ($ov['photos'] as $p) {
                $rawSrc = is_array($p) ? sc_cms_str($p['src'] ?? '') : sc_cms_str($p);
                $norm = sc_cms_norm_asset_rel($rawSrc);
                if ($norm !== '') {
                    $photos[] = $norm;
                }
            }
            $cur['photos'] = $photos;
        }
        if (array_key_exists('video', $ov)) {
            if ($ov['video'] === null || $ov['video'] === false || (is_array($ov['video']) && trim(sc_cms_str($ov['video']['src'] ?? '')) === '')) {
                unset($cur['video']);
            } elseif (is_array($ov['video'])) {
                $vSrc = sc_cms_norm_asset_rel(sc_cms_str($ov['video']['src'] ?? ''));
                if ($vSrc !== '') {
                    $curVideo = is_array($cur['video'] ?? null) ? $cur['video'] : [];
                    $rawPoster = sc_cms_str($ov['video']['poster'] ?? ($curVideo['poster'] ?? ''));
                    $normPoster = $rawPoster !== '' ? sc_cms_norm_asset_rel($rawPoster) : '';
                    if ($normPoster === '' || str_starts_with($normPoster, 'videos/')) {
                        $normPoster = 'images/hero.jpg';
                    }
                    $normDur = trim(sc_cms_str($ov['video']['dur'] ?? ($curVideo['dur'] ?? '0:20')));
                    $cur['video'] = [
                        'src'    => $vSrc,
                        'poster' => $normPoster,
                        'dur'    => $normDur !== '' ? $normDur : '0:20',
                    ];
                }
            }
        }
        $gals[$itemId] = $cur;
    }
    return $gals;
}

/**
 * Extract normalized per-language overrides for `$field` from an entry override `$ov`
 * across `$ov[$field]` (scalar or lang-map), `$ov["{$field}_{$lg}"]`, and `$ov['i18n']`.
 *
 * `replace_omitted` is true iff a non-empty scalar `$ov[$field]` or non-empty `'en'` override
 * was supplied, indicating stale inherited non-English translations not present in `$ov`
 * should be cleared so consumers fall back cleanly to the updated English value.
 *
 * @param array<string,mixed> $ov
 * @return array{touched:bool,replace_omitted:bool,langs:array<string,string>,cleared:array<string,bool>}
 */
function sc_cms_extract_field_ov_langs(array $ov, string $field): array
{
    $supported = sc_cms_supported_langs();
    $langs = [];
    $cleared = [];
    $hasScalarPrimary = false;

    if (is_array($ov['i18n'] ?? null)) {
        foreach ($supported as $lg) {
            if (is_array($ov['i18n'][$lg] ?? null) && array_key_exists($field, $ov['i18n'][$lg])) {
                $rawV = $ov['i18n'][$lg][$field];
                if ($rawV === null || is_string($rawV) || is_int($rawV) || is_float($rawV)) {
                    $vStr = trim(sc_cms_str($rawV));
                    if ($vStr !== '') {
                        $langs[$lg] = $vStr;
                    } elseif ($lg !== 'en') {
                        $cleared[$lg] = true;
                    }
                }
            }
        }
        if (is_array($ov['i18n'][$field] ?? null)) {
            foreach ($ov['i18n'][$field] as $lg => $rawV) {
                if (!is_string($lg) || $lg === '') {
                    continue;
                }
                if ($rawV === null || is_string($rawV) || is_int($rawV) || is_float($rawV)) {
                    $vStr = trim(sc_cms_str($rawV));
                    if ($vStr !== '') {
                        $langs[$lg] = $vStr;
                        unset($cleared[$lg]);
                    } elseif ($lg !== 'en' && !isset($langs[$lg])) {
                        $cleared[$lg] = true;
                    }
                }
            }
        }
    }

    if (array_key_exists($field, $ov)) {
        $rawField = $ov[$field];
        if (is_array($rawField)) {
            foreach ($rawField as $lg => $rawV) {
                if (!is_string($lg) || $lg === '') {
                    continue;
                }
                if ($rawV === null || is_string($rawV) || is_int($rawV) || is_float($rawV)) {
                    $vStr = trim(sc_cms_str($rawV));
                    if ($vStr !== '') {
                        $langs[$lg] = $vStr;
                        unset($cleared[$lg]);
                    } elseif ($lg !== 'en' && !isset($langs[$lg])) {
                        $cleared[$lg] = true;
                    }
                }
            }
        } elseif (is_string($rawField) || is_int($rawField) || is_float($rawField)) {
            $sVal = trim(sc_cms_str($rawField));
            if ($sVal !== '') {
                $hasScalarPrimary = true;
                if (!isset($langs['en']) || $langs['en'] === '') {
                    $langs['en'] = $sVal;
                }
            }
        }
    }

    foreach ($supported as $lg) {
        $flatKey = $field . '_' . $lg;
        if (array_key_exists($flatKey, $ov)) {
            $rawV = $ov[$flatKey];
            if ($rawV === null || is_string($rawV) || is_int($rawV) || is_float($rawV)) {
                $vStr = trim(sc_cms_str($rawV));
                if ($vStr !== '') {
                    $langs[$lg] = $vStr;
                    unset($cleared[$lg]);
                } elseif ($lg !== 'en' && !isset($langs[$lg])) {
                    $cleared[$lg] = true;
                }
            }
        }
    }

    $replaceOmitted = $hasScalarPrimary || (isset($langs['en']) && $langs['en'] !== '');
    $touched = ($langs !== [] || $cleared !== []);

    return [
        'touched'         => $touched,
        'replace_omitted' => $replaceOmitted,
        'langs'           => $langs,
        'cleared'         => $cleared,
    ];
}

/**
 * Apply extracted per-language overrides onto an 8-language array map (`['en' => ..., ...]`).
 *
 * @param array{touched:bool,replace_omitted:bool,langs:array<string,string>,cleared:array<string,bool>} $extracted
 * @param array<string,mixed>|null $existing
 * @return array<string,string>
 */
function sc_cms_merge_ov_lang_map(array $extracted, ?array $existing, string $enFallback = ''): array
{
    if (empty($extracted['touched'])) {
        return sc_cms_lang_map(null, $enFallback, $existing);
    }
    if (!empty($extracted['replace_omitted'])) {
        return sc_cms_lang_map($extracted['langs'], $enFallback, null);
    }
    $merged = sc_cms_lang_map($extracted['langs'], $enFallback, $existing);
    foreach (($extracted['cleared'] ?? []) as $lg => $_) {
        if ($lg !== 'en') {
            unset($merged[$lg]);
        }
    }
    return $merged;
}

/**
 * Normalize a single `gallery_team` photo/video entry (used for both `$col['photos'][*]` and `$gal['media'][*]`),
 * guaranteeing non-empty string `'poster'` and string `'dur'` on every video (`declare(strict_types=1)` safe).
 *
 * @param array<string,mixed>      $raw
 * @param array<string,mixed>|null $existing
 * @return array<string,mixed>|null
 */
function sc_cms_norm_gallery_media_entry(
    array $raw,
    ?array $existing = null,
    string $defaultCat = 'underwater',
    string $defaultItemId = 'dive-6',
    string $fallbackId = '',
    string $fallbackTitleEn = ''
): ?array {
    $existing = is_array($existing) ? $existing : [];
    $rawSrc = array_key_exists('src', $raw) ? sc_cms_str($raw['src']) : sc_cms_str($existing['src'] ?? '');
    $src = sc_cms_norm_asset_rel($rawSrc);
    if ($src === '') {
        return null;
    }

    $rawType = strtolower(trim(sc_cms_str($raw['type'] ?? ($existing['type'] ?? ''))));
    if ($rawType === 'video') {
        $type = 'video';
    } elseif ($rawType === 'photo') {
        $type = 'photo';
    } else {
        $type = (str_starts_with($src, 'videos/') || preg_match('/\.(mp4|webm|mov)$/i', $src)) ? 'video' : 'photo';
    }

    $fallbackCat = ($type === 'video' && $defaultCat === 'underwater') ? 'videos' : $defaultCat;
    $cat = trim(sc_cms_str($raw['cat'] ?? ($existing['cat'] ?? ''))) ?: $fallbackCat;
    $itemId = trim(sc_cms_str($raw['item_id'] ?? ($existing['item_id'] ?? ''))) ?: $defaultItemId;
    $id = trim(sc_cms_str($raw['id'] ?? ($existing['id'] ?? ''))) ?: $fallbackId;

    $extTitle = sc_cms_extract_field_ov_langs($raw, 'title');
    $titleMap = sc_cms_merge_ov_lang_map(
        $extTitle,
        is_array($existing['title'] ?? null) ? $existing['title'] : null,
        $fallbackTitleEn
    );
    $extCaption = sc_cms_extract_field_ov_langs($raw, 'caption');
    $captionMap = sc_cms_merge_ov_lang_map(
        $extCaption,
        is_array($existing['caption'] ?? null) ? $existing['caption'] : null,
        ''
    );

    $out = $existing;
    foreach (sc_cms_supported_langs() as $lg) {
        unset($out['title_' . $lg], $out['caption_' . $lg]);
    }
    if ($id !== '') {
        $out['id'] = $id;
    } else {
        unset($out['id']);
    }
    $out['type']    = $type;
    $out['cat']     = $cat;
    $out['src']     = $src;
    $out['title']   = $titleMap;
    $out['caption'] = $captionMap;
    $out['item_id'] = $itemId;

    if ($type === 'video') {
        $candPoster = array_key_exists('poster', $raw)
            ? sc_cms_str($raw['poster'])
            : sc_cms_str($existing['poster'] ?? '');
        $normPoster = $candPoster !== '' ? sc_cms_norm_asset_rel($candPoster) : '';
        if ($normPoster === '' || str_starts_with($normPoster, 'videos/')) {
            $existPoster = sc_cms_str($existing['poster'] ?? '');
            $existNorm = $existPoster !== '' ? sc_cms_norm_asset_rel($existPoster) : '';
            $normPoster = ($existNorm !== '' && !str_starts_with($existNorm, 'videos/') && !array_key_exists('poster', $raw))
                ? $existNorm
                : 'images/hero.jpg';
        }
        $out['poster'] = $normPoster;

        $candDur = array_key_exists('dur', $raw)
            ? sc_cms_str($raw['dur'])
            : sc_cms_str($existing['dur'] ?? '0:30');
        $normDur = trim($candDur);
        $out['dur'] = $normDur !== '' ? $normDur : '0:30';
    }

    if (array_key_exists('hidden', $raw)) {
        $out['hidden'] = !empty($raw['hidden']);
    } elseif (array_key_exists('hidden', $existing)) {
        $out['hidden'] = !empty($existing['hidden']);
    }

    return $out;
}

/**
 * Overlay CMS site-wide gallery, vessel collections (`oceano`, `nizar`, `omar4`, `speedboats`, `dive-center`),
 * sparse `media` index (preserving `media[9]` safety for `about.php:78-79`), and `team` across 8 languages.
 *
 * @param array<string,mixed> $gal
 * @return array<string,mixed>
 */
function sc_cms_apply_gallery_team(array $gal): array
{
    $isAdminRaw = defined('SC_CMS_ADMIN_RAW') && SC_CMS_ADMIN_RAW === true;
    $fallbackMedia9 = (is_array($gal['media'] ?? null) && is_array($gal['media'][9] ?? null)) ? $gal['media'][9] : [
        'type'    => 'photo',
        'cat'     => 'courses',
        'src'     => 'images/gallery/sea-college-dive-club-sharm-el-sheikh-padi-instructors-dive-base.jpg',
        'title'   => ['en' => 'At Our Beachfront Base in Al Montazah', 'ar' => 'في مقرنا الشاطئي بمنطقة المنتزه'],
        'caption' => ['en' => 'Pre-dive equipment check before walking straight onto our sheltered House Reef.', 'ar' => 'فحص المعدات في المركز قبل التوجه مباشرة إلى الشعاب المنزلية.'],
        'item_id' => 'dive-1',
    ];

    $rawScriptFn = is_string($_SERVER['SCRIPT_FILENAME'] ?? null) ? $_SERVER['SCRIPT_FILENAME'] : '';
    $isAboutCaller = (basename($rawScriptFn) === 'about.php');
    if (!$isAboutCaller) {
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 10) as $btFrame) {
            if (isset($btFrame['file']) && basename((string) $btFrame['file']) === 'about.php') {
                $isAboutCaller = true;
                break;
            }
        }
    }

    // Ensure baseline collections always expose complete typed keys (`cat`, `group`, `icon`, `item_id`, `title`, `name`, `photos`)
    if (isset($gal['collections']) && is_array($gal['collections'])) {
        foreach ($gal['collections'] as &$baseCol) {
            if (!is_array($baseCol)) {
                continue;
            }
            $bId = trim(sc_cms_str($baseCol['id'] ?? '')) ?: 'collection';
            $baseCol['id'] = $bId;
            $bCat = trim(sc_cms_str($baseCol['cat'] ?? ''));
            $bGrp = trim(sc_cms_str($baseCol['group'] ?? ''));
            if ($bCat === '') {
                $bCat = ($bGrp === 'center' || $bId === 'dive-center') ? 'center' : 'boats';
            }
            if ($bGrp === '') {
                $bGrp = ($bCat === 'center') ? 'center' : 'fleet';
            }
            $baseCol['cat'] = $bCat;
            $baseCol['group'] = $bGrp;
            $baseCol['icon'] = trim(sc_cms_str($baseCol['icon'] ?? '🛥️')) ?: '🛥️';
            $baseCol['item_id'] = trim(sc_cms_str($baseCol['item_id'] ?? 'private-6-10')) ?: 'private-6-10';
            $baseCol['title'] = sc_cms_lang_map($baseCol['title'] ?? ($baseCol['name'] ?? null), ucfirst($bId));
            $baseCol['name'] = sc_cms_lang_map($baseCol['name'] ?? null, $baseCol['title']['en'], $baseCol['title']);
            $baseCol['badge'] = sc_cms_lang_map($baseCol['badge'] ?? null, ucfirst($bId));
            $baseCol['specs'] = sc_cms_lang_map($baseCol['specs'] ?? null, '');
            $baseCol['desc'] = sc_cms_lang_map($baseCol['desc'] ?? null, '');
            $baseCol['cta_book'] = sc_cms_lang_map($baseCol['cta_book'] ?? null, 'Book Now');
            if (!isset($baseCol['photos']) || !is_array($baseCol['photos'])) {
                $baseCol['photos'] = [];
            }
        }
        unset($baseCol);
    }

    $cms = sc_cms_get('gallery_team', []);

    if (!empty($cms)) {
        // 1. UI labels, filter labels & optional top-level text sections (strict string keys so `e($fKey)` never receives int)
        foreach (['ui', 'filters', 'hero', 'intro', 'cta'] as $secKey) {
            if (isset($cms[$secKey]) && is_array($cms[$secKey])) {
                if (!isset($gal[$secKey]) || !is_array($gal[$secKey])) {
                    $gal[$secKey] = [];
                }
                foreach ($cms[$secKey] as $k => $langMap) {
                    if (is_string($k) && trim($k) !== '' && (is_array($langMap) || (is_scalar($langMap) && !is_bool($langMap)))) {
                        $existingSecMap = is_array($gal[$secKey][$k] ?? null) ? $gal[$secKey][$k] : null;
                        $extSec = sc_cms_extract_field_ov_langs([$k => $langMap], $k);
                        $gal[$secKey][$k] = sc_cms_merge_ov_lang_map($extSec, $existingSecMap, $k);
                    }
                }
            }
        }

        // 2. Fleet & Dive Center collections (`oceano`, `nizar`, `omar4`, `speedboats`, `dive-center`, + custom)
        if (isset($cms['collections']) && is_array($cms['collections'])) {
            if (!isset($gal['collections']) || !is_array($gal['collections'])) {
                $gal['collections'] = [];
            }
            $colById = [];
            foreach ($gal['collections'] as $cIdx => $col) {
                if (is_array($col) && !empty($col['id'])) {
                    $colById[sc_cms_str($col['id'])] = $cIdx;
                }
            }
            foreach ($cms['collections'] as $rawKey => $cOv) {
                if (!is_array($cOv)) {
                    continue;
                }
                $cid = trim(sc_cms_str($cOv['id'] ?? (is_string($rawKey) ? $rawKey : '')));
                if ($cid === '') {
                    continue;
                }
                if (!empty($cOv['deleted'])) {
                    if (isset($colById[$cid])) {
                        unset($gal['collections'][$colById[$cid]]);
                    }
                    continue;
                }

                $ovCatStr = trim(sc_cms_str($cOv['cat'] ?? ''));
                $ovGrpStr = trim(sc_cms_str($cOv['group'] ?? ''));
                $initCat = $ovCatStr !== ''
                    ? $ovCatStr
                    : (($ovGrpStr === 'center' || $cid === 'dive-center') ? 'center' : 'boats');
                $initGroup = $ovGrpStr !== ''
                    ? $ovGrpStr
                    : ($initCat === 'center' ? 'center' : 'fleet');

                $curCol = isset($colById[$cid]) && is_array($gal['collections'][$colById[$cid]] ?? null)
                    ? $gal['collections'][$colById[$cid]]
                    : [
                        'id'       => $cid,
                        'cat'      => $initCat,
                        'group'    => $initGroup,
                        'icon'     => trim(sc_cms_str($cOv['icon'] ?? '🛥️')) ?: '🛥️',
                        'item_id'  => trim(sc_cms_str($cOv['item_id'] ?? 'private-6-10')) ?: 'private-6-10',
                        'badge'    => ['en' => ucfirst($cid)],
                        'title'    => ['en' => ucfirst($cid)],
                        'name'     => ['en' => ucfirst($cid)],
                        'specs'    => ['en' => ''],
                        'desc'     => ['en' => ''],
                        'cta_book' => ['en' => 'Book Now'],
                        'photos'   => [],
                    ];

                $curCol['id'] = $cid;
                $curCol['cat'] = trim(sc_cms_str($curCol['cat'] ?? '')) ?: $initCat;
                $curCol['group'] = trim(sc_cms_str($curCol['group'] ?? '')) ?: $initGroup;
                $curCol['icon'] = trim(sc_cms_str($curCol['icon'] ?? '🛥️')) ?: '🛥️';
                $curCol['item_id'] = trim(sc_cms_str($curCol['item_id'] ?? 'private-6-10')) ?: 'private-6-10';
                $curCol['title'] = sc_cms_lang_map($curCol['title'] ?? ($curCol['name'] ?? null), ucfirst($cid));
                $curCol['name'] = sc_cms_lang_map($curCol['name'] ?? null, $curCol['title']['en'], $curCol['title']);

                if (array_key_exists('hidden', $cOv)) {
                    $curCol['hidden'] = !empty($cOv['hidden']);
                }
                if ($ovCatStr !== '') {
                    $curCol['cat'] = $ovCatStr;
                    if ($ovGrpStr === '') {
                        $curCol['group'] = ($curCol['cat'] === 'center') ? 'center' : 'fleet';
                    }
                }
                if ($ovGrpStr !== '') {
                    $curCol['group'] = $ovGrpStr;
                    if ($ovCatStr === '') {
                        $curCol['cat'] = ($curCol['group'] === 'center') ? 'center' : ($curCol['cat'] ?: 'boats');
                    }
                }
                foreach (['icon', 'item_id'] as $sf) {
                    $sVal = trim(sc_cms_str($cOv[$sf] ?? ''));
                    if ($sVal !== '') {
                        $curCol[$sf] = $sVal;
                    }
                }

                foreach (['badge' => ucfirst($cid), 'specs' => '', 'desc' => '', 'cta_book' => 'Book Now'] as $lf => $lfDef) {
                    $extLf = sc_cms_extract_field_ov_langs($cOv, $lf);
                    $curCol[$lf] = sc_cms_merge_ov_lang_map(
                        $extLf,
                        is_array($curCol[$lf] ?? null) ? $curCol[$lf] : null,
                        $lfDef
                    );
                    foreach (sc_cms_supported_langs() as $lg) {
                        unset($curCol[$lf . '_' . $lg]);
                    }
                }

                // Synchronize `title` <-> `name` across all 8 languages when either is edited
                $extColTitle = sc_cms_extract_field_ov_langs($cOv, 'title');
                $extColName  = sc_cms_extract_field_ov_langs($cOv, 'name');
                if ($extColTitle['touched'] || $extColName['touched']) {
                    $combinedReplace = $extColTitle['replace_omitted'] || $extColName['replace_omitted'];
                    $titleLangs = array_merge($extColName['langs'], $extColTitle['langs']);
                    $nameLangs  = array_merge($extColTitle['langs'], $extColName['langs']);
                    $combinedCleared = array_diff_key(
                        array_merge($extColName['cleared'], $extColTitle['cleared']),
                        $titleLangs
                    );
                    $curCol['title'] = sc_cms_merge_ov_lang_map(
                        [
                            'touched'         => true,
                            'replace_omitted' => $combinedReplace,
                            'langs'           => $titleLangs,
                            'cleared'         => $combinedCleared,
                        ],
                        is_array($curCol['title'] ?? null) ? $curCol['title'] : null,
                        ucfirst($cid)
                    );
                    $curCol['name'] = sc_cms_merge_ov_lang_map(
                        [
                            'touched'         => true,
                            'replace_omitted' => $combinedReplace,
                            'langs'           => $nameLangs,
                            'cleared'         => $combinedCleared,
                        ],
                        is_array($curCol['name'] ?? null) ? $curCol['name'] : null,
                        $curCol['title']['en'] ?? ucfirst($cid)
                    );
                }
                foreach (sc_cms_supported_langs() as $lg) {
                    unset($curCol['title_' . $lg], $curCol['name_' . $lg]);
                }

                if (isset($cOv['photos']) && is_array($cOv['photos'])) {
                    $normPhotos = [];
                    $defaultPhotoCat = ($curCol['cat'] === 'center') ? 'center' : 'boats';
                    $fallbackPhotoTitle = sc_cms_str($curCol['title']['en'] ?? ($curCol['name']['en'] ?? ''));
                    foreach ($cOv['photos'] as $pIdx => $ph) {
                        if (!is_array($ph) || !empty($ph['deleted'])) {
                            continue;
                        }
                        if (!$isAdminRaw && !empty($ph['hidden'])) {
                            continue;
                        }
                        $normPh = sc_cms_norm_gallery_media_entry(
                            $ph,
                            null,
                            $defaultPhotoCat,
                            $curCol['item_id'] ?: 'dive-6',
                            $cid . '-' . ((int) $pIdx + 1),
                            $fallbackPhotoTitle
                        );
                        if ($normPh !== null) {
                            $normPhotos[] = $normPh;
                        }
                    }
                    if ($normPhotos !== [] || !empty($cOv['_replace_photos'])) {
                        $curCol['photos'] = $normPhotos;
                    }
                } elseif (!isset($curCol['photos']) || !is_array($curCol['photos'])) {
                    $curCol['photos'] = [];
                }

                if (isset($colById[$cid])) {
                    $gal['collections'][$colById[$cid]] = $curCol;
                } else {
                    $gal['collections'][] = $curCol;
                    $colById[$cid] = array_key_last($gal['collections']);
                }
            }
            if (!$isAdminRaw) {
                $gal['collections'] = array_values(array_filter(
                    $gal['collections'] ?? [],
                    static fn($c): bool => is_array($c) && empty($c['hidden'])
                ));
            } else {
                $gal['collections'] = array_values(array_filter($gal['collections'] ?? [], 'is_array'));
            }
        }

        // 3. Sparse `media` array (preserve sparse keys & guarantee `$gal['media'][9]` ONLY when `about.php` is caller)
        if (isset($cms['media']) && is_array($cms['media'])) {
            if (!isset($gal['media']) || !is_array($gal['media'])) {
                $gal['media'] = [];
            }
            foreach ($cms['media'] as $mKey => $mOv) {
                if (!is_array($mOv)) {
                    continue;
                }
                if (!empty($mOv['deleted'])) {
                    unset($gal['media'][$mKey]);
                    continue;
                }
                $existingM = is_array($gal['media'][$mKey] ?? null) ? $gal['media'][$mKey] : null;
                $normM = sc_cms_norm_gallery_media_entry(
                    $mOv,
                    $existingM,
                    'underwater',
                    'dive-6',
                    is_string($mKey) ? $mKey : ''
                );
                if ($normM !== null) {
                    $gal['media'][$mKey] = $normM;
                }
            }

            if (!$isAdminRaw) {
                foreach ($gal['media'] as $mk => $mv) {
                    if (!is_array($mv) || !empty($mv['hidden'])) {
                        unset($gal['media'][$mk]);
                    }
                }
            }
        }

        // 4. Instructor & Crew `team`
        if (isset($cms['team']) && is_array($cms['team'])) {
            if (!empty($cms['replace_team']) || !isset($gal['team']) || !is_array($gal['team'])) {
                $gal['team'] = [];
            }
            foreach ($cms['team'] as $tIdx => $tOv) {
                if (!is_array($tOv)) {
                    continue;
                }
                if (!empty($tOv['deleted'])) {
                    unset($gal['team'][$tIdx]);
                    continue;
                }
                $isExistingMember = is_array($gal['team'][$tIdx] ?? null);
                $curT = $isExistingMember ? $gal['team'][$tIdx] : [
                    'name'     => 'Instructor',
                    'role'     => ['en' => 'PADI Instructor'],
                    'focus'    => ['en' => ''],
                    'bio'      => ['en' => ''],
                    'langs'    => 'EN',
                    'quote'    => ['en' => ''],
                    'reviewer' => 'Google Review 5★',
                ];

                $extName = sc_cms_extract_field_ov_langs($tOv, 'name');
                if ($extName['touched']) {
                    if (isset($extName['langs']['en']) && $extName['langs']['en'] !== '') {
                        $curT['name'] = $extName['langs']['en'];
                    }
                    foreach (sc_cms_supported_langs() as $lg) {
                        if ($lg === 'en') {
                            unset($curT['name_en']);
                            continue;
                        }
                        if (isset($extName['langs'][$lg]) && $extName['langs'][$lg] !== '') {
                            $curT['name_' . $lg] = $extName['langs'][$lg];
                        } elseif ($extName['replace_omitted'] || isset($extName['cleared'][$lg])) {
                            unset($curT['name_' . $lg]);
                        }
                    }
                }

                if (isset($tOv['langs']) && is_array($tOv['langs']) && array_is_list($tOv['langs'])) {
                    $lList = sc_cms_str_list($tOv['langs']);
                    if ($lList !== []) {
                        $curT['langs'] = implode(' · ', $lList);
                        foreach (sc_cms_supported_langs() as $lg) {
                            unset($curT['langs_' . $lg]);
                        }
                    }
                } else {
                    $extLangs = sc_cms_extract_field_ov_langs($tOv, 'langs');
                    if ($extLangs['touched']) {
                        $activeLg = defined('LANG') ? LANG : 'en';
                        $pickedLangs = $extLangs['langs'][$activeLg] ?? ($extLangs['langs']['en'] ?? '');
                        if ($pickedLangs === '' && !$extLangs['replace_omitted']) {
                            $pickedLangs = sc_cms_str($curT['langs'] ?? 'EN', 'EN');
                        }
                        if ($pickedLangs !== '') {
                            $curT['langs'] = $pickedLangs;
                        }
                        foreach (sc_cms_supported_langs() as $lg) {
                            if ($lg === 'en') {
                                unset($curT['langs_en']);
                                continue;
                            }
                            if (isset($extLangs['langs'][$lg]) && $extLangs['langs'][$lg] !== '') {
                                $curT['langs_' . $lg] = $extLangs['langs'][$lg];
                            } elseif ($extLangs['replace_omitted'] || isset($extLangs['cleared'][$lg])) {
                                unset($curT['langs_' . $lg]);
                            }
                        }
                    }
                }

                $extRev = sc_cms_extract_field_ov_langs($tOv, 'reviewer');
                if ($extRev['touched']) {
                    if (isset($extRev['langs']['en']) && $extRev['langs']['en'] !== '') {
                        $curT['reviewer'] = $extRev['langs']['en'];
                    }
                    foreach (sc_cms_supported_langs() as $lg) {
                        if ($lg === 'en') {
                            unset($curT['reviewer_en']);
                            continue;
                        }
                        if (isset($extRev['langs'][$lg]) && $extRev['langs'][$lg] !== '') {
                            $curT['reviewer_' . $lg] = $extRev['langs'][$lg];
                        } elseif ($extRev['replace_omitted'] || isset($extRev['cleared'][$lg])) {
                            unset($curT['reviewer_' . $lg]);
                        }
                    }
                }

                $extCert = sc_cms_extract_field_ov_langs($tOv, 'cert');
                $extRole = sc_cms_extract_field_ov_langs($tOv, 'role');
                if ($extCert['touched']) {
                    $curT['cert'] = (is_array($tOv['cert'] ?? null) || count($extCert['langs']) > 1 || !isset($extCert['langs']['en']))
                        ? sc_cms_merge_ov_lang_map($extCert, is_array($curT['cert'] ?? null) ? $curT['cert'] : null, '')
                        : $extCert['langs']['en'];
                    foreach (sc_cms_supported_langs() as $lg) {
                        unset($curT['cert_' . $lg]);
                    }
                    if (!$isExistingMember && !$extRole['touched']) {
                        $curT['role'] = sc_cms_merge_ov_lang_map($extCert, null, 'PADI Instructor');
                    }
                }

                if ($extRole['touched']) {
                    $curT['role'] = sc_cms_merge_ov_lang_map($extRole, is_array($curT['role'] ?? null) ? $curT['role'] : null, 'PADI Instructor');
                    foreach (sc_cms_supported_langs() as $lg) {
                        unset($curT['role_' . $lg]);
                    }
                }

                $extFocus = sc_cms_extract_field_ov_langs($tOv, 'focus');
                $extBio   = sc_cms_extract_field_ov_langs($tOv, 'bio');
                if ($extFocus['touched'] || $extBio['touched']) {
                    $focusSource = $extFocus['touched'] ? $extFocus : $extBio;
                    $bioSource   = $extBio['touched'] ? $extBio : $extFocus;
                    $prevFocus   = is_array($curT['focus'] ?? null) ? $curT['focus'] : null;
                    $prevBio     = is_array($curT['bio'] ?? null) ? $curT['bio'] : $prevFocus;
                    $curT['focus'] = sc_cms_merge_ov_lang_map($focusSource, $prevFocus, '');
                    $curT['bio']   = sc_cms_merge_ov_lang_map($bioSource, $prevBio, '');
                    foreach (sc_cms_supported_langs() as $lg) {
                        unset($curT['focus_' . $lg], $curT['bio_' . $lg]);
                    }
                } elseif (!isset($curT['bio']) || !is_array($curT['bio'])) {
                    $curT['bio'] = is_array($curT['focus'] ?? null) ? $curT['focus'] : ['en' => ''];
                }

                $extQuote = sc_cms_extract_field_ov_langs($tOv, 'quote');
                if ($extQuote['touched']) {
                    $curT['quote'] = sc_cms_merge_ov_lang_map($extQuote, is_array($curT['quote'] ?? null) ? $curT['quote'] : null, '');
                    foreach (sc_cms_supported_langs() as $lg) {
                        unset($curT['quote_' . $lg]);
                    }
                }

                $rawMemberImg = trim(sc_cms_str($tOv['img'] ?? ($tOv['src'] ?? '')));
                if ($rawMemberImg !== '') {
                    $normMemberImg = sc_cms_norm_asset_rel($rawMemberImg);
                    $curT['img'] = $normMemberImg;
                    $curT['src'] = $normMemberImg;
                }

                if (array_key_exists('hidden', $tOv)) {
                    $curT['hidden'] = !empty($tOv['hidden']);
                }
                $gal['team'][$tIdx] = $curT;
            }
            if (!$isAdminRaw) {
                $gal['team'] = array_values(array_filter(
                    $gal['team'] ?? [],
                    static fn($t): bool => is_array($t) && empty($t['hidden'])
                ));
            } else {
                $gal['team'] = array_values(array_filter($gal['team'] ?? [], 'is_array'));
            }
        }
    }

    // Final schema-completeness safeguard pass across `filters`, `collections[*]['photos']`, `media`, and `team`
    if (isset($gal['filters']) && is_array($gal['filters'])) {
        $safeFilters = [];
        foreach ($gal['filters'] as $fk => $fv) {
            if (is_string($fk) && trim($fk) !== '') {
                $safeFilters[$fk] = sc_cms_lang_map($fv, $fk);
            }
        }
        $gal['filters'] = $safeFilters;
    }

    if (isset($gal['collections']) && is_array($gal['collections'])) {
        foreach ($gal['collections'] as &$colRef) {
            if (!is_array($colRef)) {
                continue;
            }
            $cDefaultCat = (sc_cms_str($colRef['cat'] ?? '') === 'center') ? 'center' : 'boats';
            $cDefaultItem = trim(sc_cms_str($colRef['item_id'] ?? 'dive-6')) ?: 'dive-6';
            $cId = trim(sc_cms_str($colRef['id'] ?? 'col')) ?: 'col';
            $cTitleEn = sc_cms_str((is_array($colRef['title'] ?? null) ? ($colRef['title']['en'] ?? '') : '') ?: (is_array($colRef['name'] ?? null) ? ($colRef['name']['en'] ?? '') : ''));
            $safeColPhotos = [];
            foreach (($colRef['photos'] ?? []) as $pIdx => $phItem) {
                if (!is_array($phItem)) {
                    continue;
                }
                $normP = sc_cms_norm_gallery_media_entry(
                    $phItem,
                    $phItem,
                    $cDefaultCat,
                    $cDefaultItem,
                    $cId . '-' . ((int) $pIdx + 1),
                    $cTitleEn
                );
                if ($normP !== null) {
                    $safeColPhotos[] = $normP;
                }
            }
            $colRef['photos'] = $safeColPhotos;
        }
        unset($colRef);
    }

    if (isset($gal['media']) && is_array($gal['media'])) {
        foreach ($gal['media'] as $mk => $mv) {
            if (!is_array($mv)) {
                unset($gal['media'][$mk]);
                continue;
            }
            $normMv = sc_cms_norm_gallery_media_entry($mv, $mv, 'underwater', 'dive-6', is_string($mk) ? $mk : '');
            if ($normMv === null) {
                unset($gal['media'][$mk]);
            } else {
                $gal['media'][$mk] = $normMv;
            }
        }
    }

    if ($isAboutCaller && !$isAdminRaw) {
        if (!isset($gal['media']) || !is_array($gal['media'])) {
            $gal['media'] = [];
        }
        if (!isset($gal['media'][9])) {
            $gal['media'][9] = $fallbackMedia9;
        }
    }

    if (isset($gal['team']) && is_array($gal['team'])) {
        foreach ($gal['team'] as $tk => $tv) {
            if (!is_array($tv)) {
                unset($gal['team'][$tk]);
                continue;
            }
            $tv['name']     = trim(sc_cms_str($tv['name'] ?? 'Instructor')) ?: 'Instructor';
            $tv['langs']    = is_array($tv['langs'] ?? null)
                ? (implode(' · ', sc_cms_str_list($tv['langs'])) ?: 'EN')
                : (trim(sc_cms_str($tv['langs'] ?? 'EN')) ?: 'EN');
            $tv['reviewer'] = trim(sc_cms_str($tv['reviewer'] ?? 'Google Review 5★')) ?: 'Google Review 5★';
            $tv['role']     = sc_cms_lang_map($tv['role'] ?? null, 'PADI Instructor');
            $tv['focus']    = sc_cms_lang_map($tv['focus'] ?? ($tv['bio'] ?? null), '');
            $tv['bio']      = sc_cms_lang_map($tv['bio'] ?? null, '', $tv['focus']);
            $tv['quote']    = sc_cms_lang_map($tv['quote'] ?? null, '');
            $gal['team'][$tk] = $tv;
        }
        $gal['team'] = array_values($gal['team']);
    }

    return $gal;
}

/* =========================================================================
 * 9. Namespaces: `hotel_zones` & `reviews`
 * ======================================================================= */

/**
 * Overlay CMS 6 hotel pickup zones & Sharm hotels directory (`storage/cms/hotel_zones.json`).
 *
 * @param array<string,mixed> $hz
 * @return array<string,mixed>
 */
function sc_cms_apply_hotel_zones(array $hz): array
{
    $cms = sc_cms_get('hotel_zones', []);
    $isAdminRaw = defined('SC_CMS_ADMIN_RAW') && SC_CMS_ADMIN_RAW === true;
    if (empty($cms)) {
        return $hz;
    }

    if (!isset($hz['zones']) || !is_array($hz['zones'])) {
        $hz['zones'] = [];
    }

    if (isset($cms['zones']) && is_array($cms['zones'])) {
        foreach ($cms['zones'] as $zKey => $zOv) {
            if (!is_string($zKey) || $zKey === '' || !is_array($zOv)) {
                continue;
            }
            $curZ = is_array($hz['zones'][$zKey] ?? null) ? $hz['zones'][$zKey] : [
                'pickup' => '08:00–08:15',
                'label'  => ['en' => ucfirst($zKey)],
                'drive'  => ['en' => '10 min'],
            ];
            if (!empty($zOv['pickup']) && is_string($zOv['pickup'])) {
                $curZ['pickup'] = trim($zOv['pickup']);
            }
            foreach (['label', 'drive'] as $zlf) {
                if (!isset($curZ[$zlf]) || !is_array($curZ[$zlf])) {
                    $curZ[$zlf] = ['en' => $zlf === 'drive' ? '10 min' : ucfirst($zKey)];
                }
                if (isset($zOv[$zlf]) && is_array($zOv[$zlf])) {
                    foreach ($zOv[$zlf] as $lg => $txt) {
                        if (is_string($lg) && is_scalar($txt) && !is_bool($txt) && trim((string) $txt) !== '') {
                            $curZ[$zlf][$lg] = trim((string) $txt);
                        }
                    }
                }
            }
            $hz['zones'][$zKey] = $curZ;
        }
    }

    if (isset($cms['hotels']) && is_array($cms['hotels'])) {
        if (!empty($cms['replace_hotels'])) {
            $hotels = [];
            foreach ($cms['hotels'] as $h) {
                if (!is_array($h) || !empty($h['deleted'])) {
                    continue;
                }
                if (!$isAdminRaw && !empty($h['hidden'])) {
                    continue;
                }
                $name = trim(sc_cms_str($h['name'] ?? ''));
                $zone = trim(sc_cms_str($h['zone'] ?? 'montazah', 'montazah'));
                if ($name === '' || !isset($hz['zones'][$zone])) {
                    continue;
                }
                $row = ['name' => $name, 'zone' => $zone, 'kw' => trim(sc_cms_str($h['kw'] ?? ''))];
                if (!empty($h['onsite'])) {
                    $row['onsite'] = true;
                }
                if (!empty($h['hidden'])) {
                    $row['hidden'] = true;
                }
                $hotels[] = $row;
            }
            $hz['hotels'] = $hotels;
        } else {
            if (!isset($hz['hotels']) || !is_array($hz['hotels'])) {
                $hz['hotels'] = [];
            }
            // Merge by case-insensitive hotel `name` (or `id`) so additions/edits/deletions work seamlessly
            $byName = [];
            foreach ($hz['hotels'] as $idx => $h) {
                if (!is_array($h)) {
                    continue;
                }
                $key = mb_strtolower(trim(sc_cms_str($h['name'] ?? '')), 'UTF-8');
                if ($key !== '') {
                    $byName[$key] = $idx;
                }
            }
            foreach ($cms['hotels'] as $hOv) {
                if (!is_array($hOv)) {
                    continue;
                }
                $matchKey = mb_strtolower(trim(sc_cms_str($hOv['original_name'] ?? ($hOv['name'] ?? ''))), 'UTF-8');
                if ($matchKey === '') {
                    continue;
                }
                if (!empty($hOv['deleted'])) {
                    if (isset($byName[$matchKey])) {
                        unset($hz['hotels'][$byName[$matchKey]]);
                    }
                    continue;
                }
                $name = trim(sc_cms_str($hOv['name'] ?? ''));
                $zone = trim(sc_cms_str($hOv['zone'] ?? 'montazah', 'montazah'));
                if ($name === '' || !isset($hz['zones'][$zone])) {
                    continue;
                }
                $existingIdx = $byName[$matchKey] ?? null;
                $fallbackKw = ($existingIdx !== null && is_array($hz['hotels'][$existingIdx] ?? null) && isset($hz['hotels'][$existingIdx]['kw']))
                    ? sc_cms_str($hz['hotels'][$existingIdx]['kw'])
                    : '';
                $row = [
                    'name' => $name,
                    'zone' => $zone,
                    'kw'   => trim(sc_cms_str($hOv['kw'] ?? $fallbackKw)),
                ];
                if (!empty($hOv['onsite'])) {
                    $row['onsite'] = true;
                }
                if (!empty($hOv['hidden'])) {
                    $row['hidden'] = true;
                }
                if (isset($byName[$matchKey])) {
                    $hz['hotels'][$byName[$matchKey]] = $row;
                } else {
                    $hz['hotels'][] = $row;
                    $byName[mb_strtolower($name, 'UTF-8')] = array_key_last($hz['hotels']);
                }
            }
            $hz['hotels'] = array_values(array_filter(
                $hz['hotels'],
                static fn($h): bool => is_array($h) && ($isAdminRaw || empty($h['hidden']))
            ));
        }
    }

    return $hz;
}

/**
 * Return normalized Google Business Profile reviews configuration (`3,270` floor protection + featured reviews).
 *
 * @return array{floor_count:int,manual_override:bool,review_count:?int,rating:?float,auto_sync:bool,place_id:?string,reviews:list<array<string,mixed>>,reviews_by_lang:array<string,list<array<string,mixed>>>}
 */
function sc_cms_reviews_config(): array
{
    $raw = sc_cms_get('reviews', []);
    $settings = sc_cms_get('settings', []);
    $settingsBiz = is_array($settings['BUSINESS'] ?? null) ? $settings['BUSINESS'] : [];

    $floor = isset($raw['floor_count']) && is_numeric($raw['floor_count']) ? max(3270, (int) $raw['floor_count']) : 3270;
    $manualOverride = !empty($raw['manual_override']);

    $rawCount = $raw['review_count'] ?? ($settingsBiz['review_count'] ?? null);
    $revCount = is_numeric($rawCount) ? max(3270, (int) $rawCount) : $floor;

    $rawRating = $raw['rating'] ?? ($settingsBiz['rating'] ?? null);
    $rating = is_numeric($rawRating) ? max(3.5, min(5.0, round((float) $rawRating, 1))) : null;

    $autoSync = array_key_exists('auto_sync', $raw) ? (bool) $raw['auto_sync'] : true;
    $placeId = !empty($raw['place_id']) && is_string($raw['place_id']) ? trim($raw['place_id']) : null;

    $normReviewList = static function (mixed $list): array {
        if (!is_array($list)) {
            return [];
        }
        $isAdminRaw = defined('SC_CMS_ADMIN_RAW') && SC_CMS_ADMIN_RAW === true;
        $out = [];
        foreach ($list as $r) {
            if (!is_array($r) || !empty($r['deleted'])) {
                continue;
            }
            if (!$isAdminRaw && !empty($r['hidden'])) {
                continue;
            }
            $text = trim(sc_cms_str($r['text'] ?? ''));
            if ($text === '') {
                continue;
            }
            $rNum = isset($r['rating']) && is_numeric($r['rating']) ? (int) $r['rating'] : 5;
            $out[] = [
                'id'     => sc_cms_str($r['id'] ?? ''),
                'author' => trim(sc_cms_str($r['author'] ?? 'Google Guest', 'Google Guest')) ?: 'Google Guest',
                'rating' => max(1, min(5, $rNum)),
                'text'   => $text,
                'time'   => trim(sc_cms_str($r['time'] ?? 'Google Review', 'Google Review')) ?: 'Google Review',
                'source' => trim(sc_cms_str($r['source'] ?? 'google', 'google')) ?: 'google',
                'url'    => trim(sc_cms_str($r['url'] ?? (defined('GOOGLE_REVIEWS_URL') ? GOOGLE_REVIEWS_URL : ''))),
                'hidden' => !empty($r['hidden']),
            ];
        }
        return $out;
    };

    $reviews = $normReviewList($raw['reviews'] ?? []);
    $reviewsByLang = [];
    if (isset($raw['reviews_by_lang']) && is_array($raw['reviews_by_lang'])) {
        foreach ($raw['reviews_by_lang'] as $lg => $rList) {
            if (is_string($lg)) {
                $normL = $normReviewList($rList);
                if ($normL !== []) {
                    $reviewsByLang[$lg] = $normL;
                }
            }
        }
    }

    return [
        'floor_count'     => $floor,
        'manual_override' => $manualOverride,
        'review_count'    => $revCount,
        'rating'          => $rating,
        'auto_sync'       => $autoSync,
        'place_id'        => $placeId,
        'reviews'         => $reviews,
        'reviews_by_lang' => $reviewsByLang,
    ];
}

/* =========================================================================
 * Crash-Proof, Zero-Side-Effect Dashboard KPI & Audit Collector
 * ======================================================================= */

/**
 * Count data rows in an RFC-4180 CSV file safely (returns 0 if file does not exist).
 */
function sc_cms_count_csv_rows(string $csvPath): int
{
    if (!is_file($csvPath)) {
        return 0;
    }
    $fh = @fopen($csvPath, 'rb');
    if ($fh === false) {
        return 0;
    }
    $count = 0;
    $rowIdx = 0;
    while (($row = fgetcsv($fh, 0, ',', '"', '')) !== false) {
        if ($row === [null] || $row === []) {
            continue;
        }
        if ($rowIdx === 0) {
            $firstCol = strtolower(trim(sc_cms_str($row[0] ?? '')));
            $rowIdx++;
            if (in_array($firstCol, ['received_at', 'submitted_at', 'clicked_at', 'checkin_id', 'timestamp', 'date', 'id'], true)) {
                continue;
            }
        } else {
            $rowIdx++;
        }
        $count++;
    }
    fclose($fh);
    return $count;
}

/**
 * Count non-empty lines in a `.jsonl` log file safely (returns 0 if file does not exist).
 */
function sc_cms_count_jsonl_rows(string $jsonlPath): int
{
    if (!is_file($jsonlPath)) {
        return 0;
    }
    $fh = @fopen($jsonlPath, 'rb');
    if ($fh === false) {
        return 0;
    }
    $count = 0;
    while (($line = fgets($fh)) !== false) {
        if (trim($line) !== '') {
            $count++;
        }
    }
    fclose($fh);
    return $count;
}

/**
 * Collect live Admin Dashboard KPIs, Cache Status, and Recent Audit Log with ZERO disk side effects
 * and ZERO external network requests.
 *
 * @return array{kpis:array<string,mixed>,cache_status:array<string,mixed>,audit_log:list<array<string,mixed>>}
 */
function sc_cms_collect_dashboard_data(int $auditLimit = 20): array
{
    $leadsDir = defined('LEADS_STORAGE_DIR') ? rtrim(LEADS_STORAGE_DIR, '/') : (ROOT_DIR . '/storage');

    // 1. Catalog counts (loaded with SC_CMS_ADMIN_RAW === true inside admin)
    $catalog = require ROOT_DIR . '/data/catalog.php';
    $catTotal = 0;
    $catVisible = 0;
    $catHidden = 0;
    $catStandalone = 0;
    foreach ($catalog as $cat) {
        foreach (($cat['groups'] ?? []) as $grp) {
            foreach (($grp['items'] ?? []) as $it) {
                $catTotal++;
                if (!empty($it['hidden'])) {
                    $catHidden++;
                } else {
                    $catVisible++;
                    if (function_exists('sc_is_catalog_item') && sc_is_catalog_item($it)) {
                        $catStandalone++;
                    }
                }
            }
        }
    }

    // 2. Guides counts
    $rawGuides = is_file(ROOT_DIR . '/data/guides.php') ? (require ROOT_DIR . '/data/guides.php') : [];
    $guidesTotal = is_array($rawGuides) ? count($rawGuides) : 0;
    $guidesVisible = 0;
    if (is_array($rawGuides)) {
        foreach ($rawGuides as $g) {
            if (is_array($g) && empty($g['hidden'])) {
                $guidesVisible++;
            }
        }
    }

    // 3. Hotel Pickup Zones & Resorts
    $hz = is_file(ROOT_DIR . '/data/hotel_zones.php') ? (require ROOT_DIR . '/data/hotel_zones.php') : ['zones' => [], 'hotels' => []];
    $hz = sc_cms_apply_hotel_zones(is_array($hz) ? $hz : ['zones' => [], 'hotels' => []]);
    $zonesCount = is_array($hz['zones'] ?? null) ? count($hz['zones']) : 0;
    $hotelsCount = 0;
    foreach (($hz['hotels'] ?? []) as $h) {
        if (is_array($h) && empty($h['hidden'])) {
            $hotelsCount++;
        }
    }

    // 4. Google Business Reviews (instant offline read — zero external HTTP calls!)
    $revCfg = sc_cms_reviews_config();
    $revCacheFile = defined('GOOGLE_REVIEWS_CACHE_FILE') ? GOOGLE_REVIEWS_CACHE_FILE : ($leadsDir . '/google_reviews_cache.json');
    $cachedRevCount = 0;
    $cachedRating = null;
    $revSyncedAt = null;
    if (is_file($revCacheFile)) {
        $dec = json_decode((string) @file_get_contents($revCacheFile), true);
        if (is_array($dec)) {
            $cachedRevCount = isset($dec['review_count']) && is_numeric($dec['review_count']) ? (int) $dec['review_count'] : 0;
            $cachedRating = isset($dec['rating']) && is_numeric($dec['rating']) ? round((float) $dec['rating'], 1) : null;
            $revSyncedAt = isset($dec['synced_at']) && is_string($dec['synced_at']) ? $dec['synced_at'] : null;
        }
    }
    $reviewCount = $revCfg['manual_override'] && $revCfg['review_count'] !== null
        ? max(3270, (int) $revCfg['review_count'])
        : max(3270, (int) (defined('BUSINESS') ? BUSINESS['review_count'] : 3270), (int) $revCfg['floor_count'], $cachedRevCount);
    $reviewRating = $revCfg['manual_override'] && $revCfg['rating'] !== null
        ? (float) $revCfg['rating']
        : ($cachedRating ?? ($revCfg['rating'] ?? (float) (defined('BUSINESS') ? BUSINESS['rating'] : 4.9)));

    // 5. Website Leads, Diver Check-Ins, WA Clicks & Lara Meta Inbox
    $leadsCount    = sc_cms_count_csv_rows($leadsDir . '/leads.csv');
    $checkinsCount = sc_cms_count_csv_rows($leadsDir . '/diver_checkins.csv');
    $waClicksCount = sc_cms_count_csv_rows($leadsDir . '/wa_clicks.csv');
    $envLeadsDir = is_string(getenv('LEADS_STORAGE_DIR')) ? trim((string) getenv('LEADS_STORAGE_DIR')) : '';
    $isHermeticLeads = ($envLeadsDir !== '') || ($leadsDir !== (ROOT_DIR . '/storage'));
    $laraJsonl = (is_file($leadsDir . '/lara_inbox_log.jsonl') || $isHermeticLeads)
        ? ($leadsDir . '/lara_inbox_log.jsonl')
        : (ROOT_DIR . '/storage/lara_inbox_log.jsonl');
    $laraCount = sc_cms_count_jsonl_rows($laraJsonl);

    // 6. Live EUR Prices snapshot
    $livePricesFile = function_exists('sc_live_prices_path') ? sc_live_prices_path() : ($leadsDir . '/live_prices.json');
    $liveSynced = false;
    $liveSyncedAt = null;
    $liveItemsCount = 0;
    if (is_file($livePricesFile)) {
        $lpDec = json_decode((string) @file_get_contents($livePricesFile), true);
        if (is_array($lpDec) && !empty($lpDec['items']) && is_array($lpDec['items'])) {
            $liveSynced = true;
            $rawLpSync = sc_cms_str($lpDec['synced_at'] ?? '');
            $liveSyncedAt = $rawLpSync !== '' ? $rawLpSync : null;
            $liveItemsCount = count($lpDec['items']);
        }
    }

    // 7. Read-only ERP SQLite check (NEVER initializes or creates storage/erp/!)
    $erpPath = (is_string(getenv('SC_ERP_DB_PATH')) && trim((string) getenv('SC_ERP_DB_PATH')) !== '')
        ? trim((string) getenv('SC_ERP_DB_PATH'))
        : (ROOT_DIR . '/storage/erp/sea_college_bigdata.sqlite3');
    $erpAvailable = false;
    $erpLeadsCount = null;
    if (is_file($erpPath) && (int) @filesize($erpPath) > 0) {
        try {
            $erpPdo = new \PDO('sqlite:' . $erpPath, null, null, [
                \PDO::ATTR_ERRMODE            => \PDO::ERRMODE_EXCEPTION,
                \PDO::SQLITE_ATTR_OPEN_FLAGS  => \PDO::SQLITE_OPEN_READONLY,
            ]);
            $tbl = $erpPdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='website_leads' LIMIT 1")->fetchColumn();
            $erpAvailable = true;
            if ($tbl === 'website_leads') {
                $erpLeadsCount = (int) $erpPdo->query('SELECT COUNT(*) FROM website_leads')->fetchColumn();
            }
        } catch (\Throwable) {
            $erpAvailable = true;
        }
    }

    // 8. Audit log & last LiteSpeed purge timestamp (read-only if DB exists — zero DB creation on clean checkout!)
    $auditRows = [];
    $lastPurgeAt = null;
    $cmsDbFile = sc_cms_storage_dir() . '/cms.sqlite3';
    if (is_file($cmsDbFile)) {
        try {
            $pdo = sc_cms_pdo();
            $limit = max(1, min(100, $auditLimit));
            $stmt = $pdo->prepare('SELECT id, created_at, actor, action, namespace, summary FROM cms_audit_log ORDER BY id DESC LIMIT ?');
            $stmt->bindValue(1, $limit, \PDO::PARAM_INT);
            $stmt->execute();
            $auditRows = $stmt->fetchAll() ?: [];

            $pStmt = $pdo->query("SELECT created_at FROM cms_audit_log WHERE action = 'cache_purge' ORDER BY id DESC LIMIT 1");
            $pVal = $pStmt ? $pStmt->fetchColumn() : false;
            if (is_string($pVal) && $pVal !== '') {
                $lastPurgeAt = $pVal;
            }
        } catch (\Throwable $e) {
            error_log('CMS dashboard audit query error: ' . $e->getMessage());
        }
    }

    return [
        'kpis' => [
            'catalog_total'      => $catTotal,
            'catalog_visible'    => $catVisible,
            'catalog_hidden'     => $catHidden,
            'catalog_standalone' => $catStandalone,
            'languages_count'    => count(sc_cms_supported_langs()),
            'languages'          => sc_cms_supported_langs(),
            'review_count'       => $reviewCount,
            'review_rating'      => $reviewRating,
            'reviews_synced_at'  => $revSyncedAt,
            'place_id'           => defined('GOOGLE_PLACE_ID') ? GOOGLE_PLACE_ID : 'ChIJ75cBQp5LUxQRMjrNYQx93g0',
            'zones_count'        => $zonesCount,
            'hotels_count'       => $hotelsCount,
            'guides_total'       => $guidesTotal,
            'guides_visible'     => $guidesVisible,
            'leads_count'        => $leadsCount,
            'checkins_count'     => $checkinsCount,
            'wa_clicks_count'    => $waClicksCount,
            'lara_inbox_count'   => $laraCount,
            'live_prices'        => [
                'synced'      => $liveSynced,
                'synced_at'   => $liveSyncedAt,
                'items_count' => $liveItemsCount,
                'sheet_id'    => defined('PRICE_SHEET_ID') ? PRICE_SHEET_ID : '1qFlbTo8EXccEZOt2zgmAP7bUjMVLJrPbSd9NqaVty4g',
            ],
            'erp' => [
                'available'   => $erpAvailable,
                'url'         => '/app',
                'leads_count' => $erpLeadsCount,
            ],
        ],
        'cache_status' => [
            'header'        => 'X-LiteSpeed-Purge: *',
            'last_purge_at' => $lastPurgeAt,
            'opcache_ready' => function_exists('opcache_invalidate'),
        ],
        'audit_log' => $auditRows,
    ];
}
