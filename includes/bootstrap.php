<?php
/**
 * Bootstrap: loaded first by every page and handler.
 * Session, security headers, i18n, CSRF, UTM/attribution capture, helpers.
 */
declare(strict_types=1);

if (!defined('ROOT_DIR')) {
    define('ROOT_DIR', dirname(__DIR__));
}
require_once ROOT_DIR . '/config/site_config.php';
require_once ROOT_DIR . '/includes/cms_bridge.php';

/* ---------------- Session (lazy: only on POST or existing session cookie) ---------------- */
function sc_ensure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    if (!headers_sent()) {
        @ini_set('session.use_strict_mode', '1');
        @ini_set('session.use_only_cookies', '1');
        @ini_set('session.cookie_httponly', '1');
        $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        session_name('sc_sid');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}
$scReqMethod = is_string($_SERVER['REQUEST_METHOD'] ?? null) ? $_SERVER['REQUEST_METHOD'] : 'GET';
if (!defined('SC_NO_SESSION') && ($scReqMethod === 'POST' || (isset($_COOKIE['sc_sid']) && is_string($_COOKIE['sc_sid']) && $_COOKIE['sc_sid'] !== ''))) {
    sc_ensure_session();
}

/* ---------------- Security headers & WAF guard ---------------- */
if (!headers_sent()) {
    @header_remove('X-Powered-By');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('X-Permitted-Cross-Domain-Policies: none');
    header('Content-Signal: search=yes, ai-input=yes, ai-train=no');
    $scRawReferer = is_string($_SERVER['HTTP_REFERER'] ?? null) ? $_SERVER['HTTP_REFERER'] : '';
    $scIsTagAssistant = isset($_GET['gtm_debug']) || isset($_GET['__gsa']) || isset($_GET['tag_assistant'])
        || (bool) preg_match('#^https://(tagassistant\.google\.com|ads\.google\.com|www\.googletagmanager\.com)(/|$)#i', $scRawReferer);
    header('Cross-Origin-Opener-Policy: ' . ($scIsTagAssistant ? 'unsafe-none' : 'same-origin-allow-popups'));
    header('Permissions-Policy: geolocation=(), camera=(self), microphone=(), payment=(), usb=(), magnetometer=(), gyroscope=(), accelerometer=()');
    header("Content-Security-Policy: default-src 'self' https: data: blob:; script-src 'self' 'unsafe-inline' https://www.googletagmanager.com https://www.google-analytics.com https://www.google.com https://googleads.g.doubleclick.net https://www.googleadservices.com https://pagead2.googlesyndication.com https://adservice.google.com https://cct.google https://tagassistant.google.com https://connect.facebook.net https://analytics.tiktok.com https://bat.bing.com https://*.bing.com https://*.clarity.ms https://snap.licdn.com https://www.tripadvisor.com https://www.tripadvisor.com.eg https://static.tacdn.com https://www.jscache.com; style-src 'self' 'unsafe-inline' https://static.tacdn.com https://fonts.googleapis.com https://tagassistant.google.com https://www.googletagmanager.com; img-src 'self' https: data: blob: https://bat.bing.com https://*.bing.com https://*.clarity.ms; font-src 'self' https: data:; connect-src 'self' https: https://bat.bing.com https://*.bing.com https://*.clarity.ms; frame-src 'self' https://www.google.com https://maps.google.com https://www.googletagmanager.com https://td.doubleclick.net https://bid.g.doubleclick.net https://www.googleadservices.com https://tagassistant.google.com https://cct.google https://bat.bing.com https://www.tripadvisor.com https://www.tripadvisor.com.eg https://www.facebook.com https://web.facebook.com https://www.instagram.com https://www.youtube.com https://www.youtube-nocookie.com https://www.tiktok.com; frame-ancestors 'self'; base-uri 'self'; form-action 'self' https://wa.me; object-src 'none'; upgrade-insecure-requests");
    if (SITE_NOINDEX) {
        header('X-Robots-Tag: noindex, nofollow');
    }
}

/* ---------------- Escaping helpers ---------------- */
function e(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = ''): string
{
    return SITE_URL . '/' . ltrim($path, '/');
}

function asset(string $path): string
{
    $clean = ltrim($path, '/');
    if (str_starts_with($clean, 'images/') || str_starts_with($clean, 'videos/')) {
        return '/assets/' . $clean;
    }
    $file = ROOT_DIR . '/assets/' . $clean;
    $v = is_file($file) ? (string) filemtime($file) : '1';
    return '/assets/' . $clean . '?v=' . $v;
}

/* ---------------- Scalar-safe GET helper & Clean Language Subdirectory Routing ---------------- */
function sc_get_str(string $key, string $default = ''): string
{
    $v = $_GET[$key] ?? $default;
    return is_scalar($v) && !is_bool($v) ? trim((string) $v) : $default;
}

function sc_detect_lang(): string
{
    $supported = array_keys(SUPPORTED_LANGS);
    // 1) Explicit ?lang= (populated by .htaccess /ru/... rewrite or legacy ?lang=xx links)
    $q = strtolower(sc_get_str('lang'));
    if ($q !== '' && in_array($q, $supported, true)) {
        return $q;
    }
    // 2) Explicit POST lang (for /handlers/lead_capture.php, diver_checkin.php, newsletter.php)
    $rawPost = $_POST['lang'] ?? '';
    $p = is_scalar($rawPost) ? strtolower(trim((string) $rawPost)) : '';
    if ($p !== '' && in_array($p, $supported, true)) {
        return $p;
    }
    // 3) Direct URL path prefix fallback (e.g. ErrorDocument 404 on /ru/missing-page or CLI tests)
    $rawReqUri = is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '/';
    $reqPath = sc_request_path($rawReqUri);
    $pattern = '#^/(' . implode('|', array_map('preg_quote', $supported)) . ')(?=/|$)#i';
    if (preg_match($pattern, $reqPath, $m)) {
        $detected = strtolower($m[1]);
        if (in_array($detected, $supported, true)) {
            return $detected;
        }
    }
    // 4) Unprefixed URLs (/, /prices, /tours/...) are deterministically English (DEFAULT_LANG)
    return DEFAULT_LANG;
}

define('LANG', sc_detect_lang());
define('IS_RTL', in_array(LANG, RTL_LANGS, true));
define('DIR', IS_RTL ? 'rtl' : 'ltr');

function sc_arrow_next(): string
{
    return IS_RTL ? '←' : '→';
}

function sc_arrow_prev(): string
{
    return IS_RTL ? '→' : '←';
}

$GLOBALS['SC_STRINGS'] = sc_cms_apply_translations(require ROOT_DIR . '/lang/en.php', 'en');
if (LANG !== 'en') {
    if (is_file(ROOT_DIR . '/lang/' . LANG . '.php')) {
        $GLOBALS['SC_STRINGS'] = array_replace($GLOBALS['SC_STRINGS'], require ROOT_DIR . '/lang/' . LANG . '.php');
    }
    $GLOBALS['SC_STRINGS'] = sc_cms_apply_translations($GLOBALS['SC_STRINGS'], LANG);
}

require_once ROOT_DIR . '/includes/google_reviews.php';

/** Translate (raw). Use te() when printing into HTML. */
function t(string $key, array $vars = []): string
{
    $raw = $GLOBALS['SC_STRINGS'][$key] ?? $key;
    $s = is_scalar($raw) && !is_bool($raw) ? (string) $raw : $key;
    foreach ($vars as $k => $v) {
        $rep = is_scalar($v) && !is_bool($v) ? (string) $v : '';
        $s = str_replace('{' . $k . '}', $rep, $s);
    }
    return sc_sync_live_review_text($s);
}

function te(string $key, array $vars = []): string
{
    return e(t($key, $vars));
}

/** Pick localized value from ['en'=>..,'ar'=>..,'ru'=>..] arrays or return string. */
function loc(mixed $v): string
{
    if (is_array($v)) {
        if ($v === []) {
            return '';
        }
        $picked = $v[LANG] ?? $v['en'] ?? reset($v);
        return sc_sync_live_review_text(is_scalar($picked) && !is_bool($picked) ? (string) $picked : '');
    }
    if (!is_scalar($v) || is_bool($v)) {
        return '';
    }
    return sc_sync_live_review_text((string) $v);
}

/**
 * Extract the path component of a raw REQUEST_URI without letting parse_url() treat a leading `//` as a
 * scheme-relative authority (e.g. `//prices` or `//courses/owd`); strips query/fragment and collapses `/+`.
 */
function sc_request_path(string $rawUri): string
{
    $pathPart = substr($rawUri, 0, strcspn($rawUri, '?#'));
    if (preg_match('#^[a-z][a-z0-9+.\-]*://#i', $pathPart)) {
        // RFC 7230 absolute-form request-target (e.g. `http://host/path`): only here is an authority legitimate
        $parsedPath = parse_url($pathPart, PHP_URL_PATH);
        $pathPart = is_string($parsedPath) ? $parsedPath : '/';
    }
    return (string) preg_replace('#/+#', '/', '/' . ltrim($pathPart, '/'));
}

/** Strip any leading /{lang} prefix from a path and normalize /index.php & core .php routes to clean extensionless paths. */
function strip_lang_prefix(string $path): string
{
    $p = (string) preg_replace('#/+#', '/', '/' . ltrim($path, '/'));
    $pattern = '#^/(' . implode('|', array_map('preg_quote', array_keys(SUPPORTED_LANGS))) . ')(?=/|$)#i';
    $p = (string) preg_replace($pattern, '', $p);
    if ($p === '' || $p === '/index.php' || preg_match('#^/r/[a-zA-Z0-9._-]+/?$#', $p)) {
        return '/';
    }
    if ($p === '/dive-sites.php') {
        return '/dive-sites-sharm-el-sheikh';
    }
    $p = (string) preg_replace('#^/(services|prices|about|contact|faq|privacy-policy|terms|check-in|booking-details|guides|gallery|creatives|new-year-2027|thank-you)\.php$#i', '/$1', $p);
    return str_starts_with($p, '/') ? $p : '/' . $p;
}

/** Canonical unprefixed path of the current page (e.g. '/', '/prices.php', '/courses/padi-open-water-diver-sharm-el-sheikh'). */
function base_request_path(): string
{
    $rawUri = is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '/';
    $rawCanon = $GLOBALS['page']['canonical_path'] ?? sc_request_path($rawUri);
    $raw = is_scalar($rawCanon) && !is_bool($rawCanon) ? (string) $rawCanon : '/';
    return strip_lang_prefix($raw);
}

/**
 * Build an internal link in the active (or specified) language using clean Google Ads subdirectories:
 * - en (default): '/prices.php', '/courses/padi-open-water-diver-sharm-el-sheikh', '/'
 * - ru/de/it/fr/pl/ar: '/ru/prices.php', '/ru/courses/padi-open-water-diver-sharm-el-sheikh', '/ru/'
 */
function page_link(string $path = '/', string $hash = '', ?string $lang = null): string
{
    $targetLang = $lang ?? LANG;
    if (!isset(SUPPORTED_LANGS[$targetLang])) {
        $targetLang = DEFAULT_LANG;
    }
    if ($path !== '' && str_starts_with($path, '#')) {
        return $path;
    }
    $inlineHash = '';
    if (str_contains($path, '#')) {
        [$path, $inlineHash] = explode('#', $path, 2);
    }
    $query = '';
    if (str_contains($path, '?')) {
        [$path, $query] = explode('?', $path, 2);
        $query = $query !== '' ? '?' . $query : '';
    }
    $cleanPath = strip_lang_prefix($path === '' ? '/' : $path);
    $finalHash = $hash !== '' ? $hash : $inlineHash;

    if ($targetLang === DEFAULT_LANG) {
        $out = $cleanPath;
    } else {
        $out = '/' . $targetLang . ($cleanPath === '/' ? '/' : $cleanPath);
    }
    return $out . $query . ($finalHash !== '' ? '#' . $finalHash : '');
}

/** Current page URL in another language (preserves campaign query params like gclid/utm_*). */
function lang_url(string $lang): string
{
    $base = page_link(base_request_path(), '', $lang);
    $params = $_GET;
    unset($params['lang'], $params['section'], $params['slug'], $params['hub'], $params['legacy']);
    return $base . ($params ? '?' . http_build_query($params) : '');
}

function canonical_url(?string $lang = null): string
{
    $targetLang = $lang ?? LANG;
    return SITE_URL . page_link(base_request_path(), '', $targetLang);
}

/** Preserve all non-router query parameters (gclid, gbraid, wbraid, fbclid, ttclid, msclkid, utm_*, gad_source, etc.) across PHP 301 redirects. */
function sc_with_campaign_query(string $destUrl): string
{
    $keep = $_GET;
    unset($keep['lang'], $keep['section'], $keep['slug'], $keep['hub'], $keep['legacy']);
    $keep = array_filter($keep, static fn($v): bool => $v !== '' && $v !== null);
    if (!$keep) {
        return $destUrl;
    }
    $sep = str_contains($destUrl, '?') ? '&' : '?';
    return $destUrl . $sep . http_build_query($keep);
}

/** True iff catalog ID belongs to the 59 standalone Meta Catalog products (excludes add-ons/fees/rentals/insurance). */
function sc_is_catalog_product_id(string $id): bool
{
    $id = trim($id);
    if ($id === '' || $id === 'dive-extra' || $id === 'padi-cert-fee') {
        return false;
    }
    foreach (['eq-', 'fee-', 'ins-'] as $prefix) {
        if (str_starts_with($id, $prefix)) {
            return false;
        }
    }
    return true;
}

function sc_is_catalog_item(array $it): bool
{
    if (!empty($it['hidden'])) {
        return false;
    }
    if (!isset($it['price']) || !is_numeric($it['price']) || !is_finite((float) $it['price']) || round((float) $it['price'], 2) < 0.01) {
        return false;
    }
    if (empty($it['slug'])) {
        return false;
    }
    return sc_is_catalog_product_id((string) ($it['id'] ?? ''));
}

/* ---------------- Money ---------------- */
/** True iff $eur is a finite numeric EUR amount >= €0.01 (never <= 0, INF, or NAN). */
function sc_eur_is_displayable(mixed $eur): bool
{
    if ($eur === null || is_bool($eur) || !(is_int($eur) || is_float($eur) || (is_string($eur) && is_numeric($eur)))) {
        return false;
    }
    $f = (float) $eur;
    return is_finite($f) && round($f, 2) >= 0.01;
}

function money(float|int|null $eur): string
{
    if ($eur === null || !is_finite((float) $eur) || round((float) $eur, 2) <= 0.0) {
        return t('price_on_request');
    }
    $r = round((float) $eur, 2);
    if ($r < 1.0) {
        return '€' . number_format($r, 2, '.', ',');
    }
    return '€' . number_format((float) $eur, 0, '.', ',');
}

/* ---------------- Responsive WebP <picture> helper ---------------- */
function sc_webp_srcset_for_stem(string $stem, int $w = 960): array
{
    $fullW = max(520, min(1200, $w >= 520 ? $w : 960));
    $parts = [];
    foreach ([320, 480, 640] as $tierW) {
        if ($tierW < $fullW && is_file(ROOT_DIR . '/assets/' . $stem . '-' . $tierW . 'w.webp')) {
            $parts[] = e(asset($stem . '-' . $tierW . 'w.webp')) . ' ' . $tierW . 'w';
        }
    }
    $hasWebp = is_file(ROOT_DIR . '/assets/' . $stem . '.webp');
    if ($hasWebp) {
        if ($parts) {
            $parts[] = e(asset($stem . '.webp')) . ' ' . $fullW . 'w';
            return ['multi' => true, 'srcset' => implode(', ', $parts)];
        }
        return ['multi' => false, 'srcset' => e(asset($stem . '.webp'))];
    }
    if ($parts) {
        return ['multi' => count($parts) > 1, 'srcset' => count($parts) > 1 ? implode(', ', $parts) : (string) preg_replace('/\s+\d+w$/', '', $parts[0])];
    }
    return ['multi' => false, 'srcset' => ''];
}

function sc_picture(string $relPath, string $alt, int $w, int $h, array $opts = []): string
{
    $clean = ltrim($relPath, '/');
    $dotPos = strrpos($clean, '.');
    $stem = $dotPos !== false ? substr($clean, 0, $dotPos) : $clean;
    $webpInfo = sc_webp_srcset_for_stem($stem, $w);

    $loading = $opts['loading'] ?? 'lazy';
    $decoding = $opts['decoding'] ?? ($loading === 'eager' ? 'sync' : 'async');
    $fetchpriority = $opts['fetchpriority'] ?? '';
    $sizes = $opts['sizes'] ?? ($w <= 480 ? '(max-width: 599px) 78vw, 240px' : '(max-width: 959px) 92vw, 46vw');
    $class = $opts['class'] ?? '';
    $extra = $opts['extra_attrs'] ?? '';

    $imgAttrs = 'src="' . e(asset($clean)) . '" alt="' . e($alt) . '" width="' . $w . '" height="' . $h . '"';
    if ($class !== '') {
        $imgAttrs .= ' class="' . e($class) . '"';
    }
    if ($loading !== '') {
        $imgAttrs .= ' loading="' . e($loading) . '"';
    }
    if ($decoding !== '') {
        $imgAttrs .= ' decoding="' . e($decoding) . '"';
    }
    if ($fetchpriority !== '') {
        $imgAttrs .= ' fetchpriority="' . e($fetchpriority) . '"';
    }
    if ($extra !== '') {
        $imgAttrs .= ' ' . $extra;
    }

    if ($webpInfo['srcset'] === '') {
        return '<img ' . $imgAttrs . '>';
    }
    if ($webpInfo['multi']) {
        return '<picture><source type="image/webp" srcset="' . $webpInfo['srcset'] . '" sizes="' . e($sizes) . '"><img ' . $imgAttrs . '></picture>';
    }
    return '<picture><source type="image/webp" srcset="' . $webpInfo['srcset'] . '"><img ' . $imgAttrs . '></picture>';
}

/* ---------------- CSRF (stateless HMAC-SHA256 + session fallback) ---------------- */
function sc_app_secret(): string
{
    static $key = null;
    if ($key !== null) {
        return $key;
    }
    $secretFile = LEADS_STORAGE_DIR . '/.csrf_secret';
    if (is_file($secretFile)) {
        $raw = trim((string) @file_get_contents($secretFile));
        if (strlen($raw) >= 32) {
            return $key = $raw;
        }
    }
    $prodStorageDir = ROOT_DIR . '/storage';
    if (rtrim(LEADS_STORAGE_DIR, '/') === $prodStorageDir && is_dir($prodStorageDir)) {
        $gen = bin2hex(random_bytes(32));
        if (@file_put_contents($secretFile, $gen, LOCK_EX) !== false) {
            return $key = $gen;
        }
    }
    return $key = hash_hmac('sha256', rtrim(LEADS_STORAGE_DIR, '/') . '|' . SITE_URL, __DIR__ . '|sc_hmac_v1');
}

function csrf_token(): string
{
    $ts = (string) time();
    return $ts . '.' . hash_hmac('sha256', 'sc_csrf|' . $ts, sc_app_secret());
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function csrf_verify(?string $token): bool
{
    if (!is_string($token) || $token === '') {
        return false;
    }
    if (str_contains($token, '.')) {
        [$tsStr, $sig] = explode('.', $token, 2);
        if (!ctype_digit($tsStr) || strlen($sig) !== 64 || !ctype_xdigit($sig)) {
            return false;
        }
        $ts = (int) $tsStr;
        if (abs(time() - $ts) > 86400) {
            return false;
        }
        $expected = hash_hmac('sha256', 'sc_csrf|' . $tsStr, sc_app_secret());
        if (hash_equals($expected, $sig)) {
            return true;
        }
        return !empty($_SESSION['csrf_token']) && is_string($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
    }
    return !empty($_SESSION['csrf_token']) && is_string($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

/* ---------------- UTM / click-ID & Meta _fbc/_fbp attribution ---------------- */
$GLOBALS['SC_ATTR'] = [];
$GLOBALS['SC_HAS_CAMPAIGN_QUERY'] = false;

function sc_is_https_request(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

function sc_set_seller_cookie(string $sellerCode): void
{
    if ($sellerCode === '') {
        return;
    }
    $_COOKIE['sc_seller'] = $sellerCode;
    if (!headers_sent()) {
        setcookie('sc_seller', $sellerCode, [
            'expires'  => time() + UTM_COOKIE_DAYS * 86400,
            'path'     => '/',
            'secure'   => sc_is_https_request(),
            'httponly' => false,
            'samesite' => 'Lax',
        ]);
    }
}

function attribution(): array
{
    $a = is_array($GLOBALS['SC_ATTR'] ?? null) ? $GLOBALS['SC_ATTR'] : [];
    if (empty($a['seller']) && !empty($a['rep']) && is_scalar($a['rep']) && !is_bool($a['rep'])) {
        $a['seller'] = sc_normalize_seller_token((string) $a['rep']);
    }
    if (empty($a['seller']) && isset($_COOKIE['sc_seller']) && is_string($_COOKIE['sc_seller']) && $_COOKIE['sc_seller'] !== '') {
        $s = sc_normalize_seller_token($_COOKIE['sc_seller']);
        if ($s !== '') {
            $a['seller'] = $s;
        }
    }
    return $a;
}

function sc_sanitize_meta_cookie(string $val): string
{
    $val = trim((string) preg_replace('/[^\w\-\.]/', '', $val));
    return (str_starts_with($val, 'fb.') && strlen($val) <= 300) ? $val : '';
}

function sc_resolve_fbc(?array $attr = null, string $postedFbc = ''): string
{
    $cookieFbc = is_string($_COOKIE['_fbc'] ?? null) ? sc_sanitize_meta_cookie($_COOKIE['_fbc']) : '';
    $urlFbclid = trim((string) preg_replace('/[^\w\-]/', '', sc_get_str('fbclid')));
    if ($urlFbclid !== '') {
        if ($cookieFbc !== '' && str_ends_with($cookieFbc, '.' . $urlFbclid)) {
            return $cookieFbc;
        }
        return 'fb.1.' . ((int) round(microtime(true) * 1000)) . '.' . substr($urlFbclid, 0, 220);
    }
    if ($cookieFbc !== '') {
        return $cookieFbc;
    }
    $cleanPosted = sc_sanitize_meta_cookie($postedFbc);
    if ($cleanPosted !== '') {
        return $cleanPosted;
    }
    $a = $attr ?? attribution();
    $storedFbc = is_scalar($a['fbc'] ?? null) && !is_bool($a['fbc']) ? sc_sanitize_meta_cookie((string) $a['fbc']) : '';
    if ($storedFbc !== '') {
        return $storedFbc;
    }
    $rawFbclid = is_scalar($a['fbclid'] ?? null) && !is_bool($a['fbclid']) ? (string) $a['fbclid'] : '';
    $fbclid = trim((string) preg_replace('/[^\w\-]/', '', $rawFbclid));
    if ($fbclid !== '') {
        return 'fb.1.' . ((int) round(microtime(true) * 1000)) . '.' . substr($fbclid, 0, 220);
    }
    return '';
}

function sc_resolve_fbp(?array $attr = null, string $postedFbp = ''): string
{
    $cookieFbp = is_string($_COOKIE['_fbp'] ?? null) ? sc_sanitize_meta_cookie($_COOKIE['_fbp']) : '';
    if ($cookieFbp !== '') {
        return $cookieFbp;
    }
    $cleanPosted = sc_sanitize_meta_cookie($postedFbp);
    if ($cleanPosted !== '') {
        return $cleanPosted;
    }
    $a = $attr ?? attribution();
    return is_scalar($a['fbp'] ?? null) && !is_bool($a['fbp']) ? sc_sanitize_meta_cookie((string) $a['fbp']) : '';
}

function sc_infer_channel(array $a): string
{
    $src = is_scalar($a['utm_source'] ?? null) && !is_bool($a['utm_source']) ? strtolower(trim((string) $a['utm_source'])) : '';
    $med = is_scalar($a['utm_medium'] ?? null) && !is_bool($a['utm_medium']) ? strtolower(trim((string) $a['utm_medium'])) : '';
    if (!empty($a['gclid']) || !empty($a['gbraid']) || !empty($a['wbraid']) || ($src === 'google' && in_array($med, ['cpc', 'ppc', 'paid', 'pmax'], true))) {
        return 'Google Ads';
    }
    if (!empty($a['fbclid']) || !empty($a['fbc']) || in_array($src, ['meta', 'facebook', 'fb', 'instagram', 'ig'], true)) {
        return 'Meta Ads';
    }
    if (!empty($a['ttclid']) || $src === 'tiktok') {
        return 'TikTok Ads';
    }
    if (!empty($a['msclkid']) || in_array($src, ['bing', 'microsoft'], true)) {
        return 'Microsoft Ads';
    }
    if ($src !== '') {
        return ucfirst($src) . ($med !== '' ? ' (' . $med . ')' : '');
    }
    if (!empty($a['seller']) && is_scalar($a['seller']) && !is_bool($a['seller'])) {
        return 'Seller QR (' . $a['seller'] . ')';
    }
    return 'Organic / Direct';
}

function sc_resolve_channel_summary(array $a): array
{
    $hasGoogle = !empty($a['gclid']) || !empty($a['gbraid']) || !empty($a['wbraid']);
    $hasMeta   = !empty($a['fbclid']) || !empty($a['fbc']);
    $last      = !empty($a['last_channel']) && is_scalar($a['last_channel']) && !is_bool($a['last_channel']) ? (string) $a['last_channel'] : sc_infer_channel($a);
    $first     = !empty($a['first_channel']) && is_scalar($a['first_channel']) && !is_bool($a['first_channel']) ? (string) $a['first_channel'] : $last;

    if ($hasGoogle && $hasMeta) {
        $primary = ($last === 'Meta Ads') ? 'Meta Ads (Google Assisted)' : 'Google Ads (Meta Assisted)';
        $path    = ($first === $last) ? ('Meta Ads + Google Ads') : ($first . ' -> ' . $last);
    } else {
        $primary = $last;
        $path    = ($first !== '' && $first !== $last) ? ($first . ' -> ' . $last) : $last;
    }

    return [
        'channel_source' => $primary,
        'first_channel'  => $first,
        'last_channel'   => $last,
        'journey_path'   => $path,
    ];
}

function sc_capture_attribution(): void
{
    $allowedKeys = [...UTM_KEYS, 'fbc', 'fbp', 'landing_page', 'captured_at', 'first_channel', 'last_channel', 'journey_path'];
    $prev = [];
    if (isset($_COOKIE['sc_attr']) && is_string($_COOKIE['sc_attr']) && $_COOKIE['sc_attr'] !== '') {
        $rawAttrJson = base64_decode($_COOKIE['sc_attr'], true);
        $d = is_string($rawAttrJson) ? json_decode($rawAttrJson, true) : null;
        if (is_array($d)) {
            foreach (array_intersect_key($d, array_flip($allowedKeys)) as $ak => $av) {
                if (is_scalar($av) && !is_bool($av)) {
                    $prev[$ak] = (string) $av;
                }
            }
        }
    } elseif (session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['attribution']) && is_array($_SESSION['attribution'])) {
        foreach (array_intersect_key($_SESSION['attribution'], array_flip($allowedKeys)) as $ak => $av) {
            if (is_scalar($av) && !is_bool($av)) {
                $prev[$ak] = (string) $av;
            }
        }
    }
    $cookieSeller = is_string($_COOKIE['sc_seller'] ?? null) ? $_COOKIE['sc_seller'] : '';
    $rawPriorSeller = $prev['seller'] ?? $prev['rep'] ?? $cookieSeller;
    $priorSeller = is_scalar($rawPriorSeller) && !is_bool($rawPriorSeller) ? sc_normalize_seller_token((string) $rawPriorSeller) : '';

    $found = [];
    foreach (UTM_KEYS as $k) {
        if (isset($_GET[$k]) && is_scalar($_GET[$k]) && !is_bool($_GET[$k]) && (string) $_GET[$k] !== '') {
            $found[$k] = substr(preg_replace('/[^\w\-\.\~\:\/@ ]/u', '', (string) $_GET[$k]) ?? '', 0, 200);
        }
    }
    if ($found) {
        $GLOBALS['SC_HAS_CAMPAIGN_QUERY'] = true;
        $rawSeller = (string) ($found['seller'] ?? $found['rep'] ?? '');
        if ($rawSeller !== '') {
            $normSeller = sc_normalize_seller_token($rawSeller);
            if ($normSeller !== '') {
                $found['seller'] = $normSeller;
                sc_set_seller_cookie($normSeller);
            } else {
                unset($found['seller']);
            }
        } elseif ($priorSeller !== '') {
            $found['seller'] = $priorSeller;
        }
        $thisTouchChannel = sc_infer_channel($found);
        // Merge with $prev so cross-channel click IDs (e.g. Meta fbclid + Google gclid + Seller QR) are ALL preserved!
        $merged = array_merge($prev, $found);
        if (!empty($found['seller'])) {
            $merged['seller'] = $found['seller'];
        } elseif (empty($merged['seller']) && $priorSeller !== '') {
            $merged['seller'] = $priorSeller;
        }
        if (!empty($found['fbclid'])) {
            $merged['fbc'] = sc_resolve_fbc($found);
        } elseif (!empty($prev['fbc'])) {
            $merged['fbc'] = $prev['fbc'];
        }
        $initFbp = sc_resolve_fbp($merged);
        if ($initFbp !== '') {
            $merged['fbp'] = $initFbp;
        }
        $merged['first_channel'] = !empty($prev['first_channel']) ? (string) $prev['first_channel'] : $thisTouchChannel;
        $merged['last_channel']  = $thisTouchChannel;
        $prevPath = !empty($prev['journey_path']) ? (string) $prev['journey_path'] : $merged['first_channel'];
        if (!str_ends_with($prevPath, $thisTouchChannel)) {
            $merged['journey_path'] = substr($prevPath . ' -> ' . $thisTouchChannel, 0, 180);
        } else {
            $merged['journey_path'] = $prevPath;
        }
        if (empty($merged['landing_page'])) {
            $reqUri = is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '/';
            $merged['landing_page'] = substr($reqUri, 0, 300);
        }
        $merged['captured_at'] = gmdate('c');
        $GLOBALS['SC_ATTR'] = $merged;
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['attribution'] = $merged;
        }
        if (!headers_sent()) {
            setcookie('sc_attr', base64_encode((string) json_encode($merged)), [
                'expires'  => time() + UTM_COOKIE_DAYS * 86400,
                'path'     => '/',
                'secure'   => sc_is_https_request(),
                'samesite' => 'Lax',
                'httponly' => true,
            ]);
        }
    } elseif ($prev !== []) {
        if (empty($prev['seller']) && $priorSeller !== '') {
            $prev['seller'] = $priorSeller;
        } elseif (!empty($prev['seller']) && is_scalar($prev['seller'])) {
            $prev['seller'] = sc_normalize_seller_token((string) $prev['seller']);
        }
        $GLOBALS['SC_ATTR'] = $prev;
    }

    if (empty($GLOBALS['SC_ATTR']['seller']) && $priorSeller !== '') {
        $GLOBALS['SC_ATTR']['seller'] = $priorSeller;
    }
    if (!empty($GLOBALS['SC_ATTR']['seller'])) {
        $GLOBALS['SC_HAS_CAMPAIGN_QUERY'] = true;
    }
}
sc_capture_attribution();

/** Apply fallback seller referral (e.g. /check-in?ref=<seller_code>) before header.php runs. */
function sc_apply_seller_referral(string $rawSeller): void
{
    $norm = sc_normalize_seller_token($rawSeller);
    if ($norm === '') {
        return;
    }
    $GLOBALS['SC_HAS_CAMPAIGN_QUERY'] = true;
    $cur = attribution();
    $cur['seller'] = $norm;
    if (empty($cur['landing_page'])) {
        $reqUri = is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '/';
        $cur['landing_page'] = substr($reqUri, 0, 300);
    }
    if (empty($cur['captured_at'])) {
        $cur['captured_at'] = gmdate('c');
    }
    $GLOBALS['SC_ATTR'] = $cur;
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['attribution'] = $cur;
    }
    sc_set_seller_cookie($norm);
    if (!headers_sent()) {
        setcookie('sc_attr', base64_encode((string) json_encode($cur)), [
            'expires'  => time() + UTM_COOKIE_DAYS * 86400,
            'path'     => '/',
            'secure'   => sc_is_https_request(),
            'samesite' => 'Lax',
            'httponly' => true,
        ]);
    }
}

/** Hidden inputs carrying attribution into every lead form. */
function attribution_fields(): string
{
    $a = attribution();
    $rawRef = $_SESSION['first_referrer'] ?? ($_SERVER['HTTP_REFERER'] ?? '');
    $ref = is_scalar($rawRef) && !is_bool($rawRef) ? substr((string) $rawRef, 0, 300) : '';
    $html = '';
    foreach (array_unique(UTM_KEYS) as $k) {
        $val = is_scalar($a[$k] ?? null) && !is_bool($a[$k]) ? (string) $a[$k] : '';
        $html .= '<input type="hidden" name="' . e($k) . '" value="' . e($val) . '">';
    }
    $html .= '<input type="hidden" name="fbc" value="' . e(sc_resolve_fbc($a)) . '">';
    $html .= '<input type="hidden" name="fbp" value="' . e(sc_resolve_fbp($a)) . '">';
    $lp = is_scalar($a['landing_page'] ?? null) && !is_bool($a['landing_page']) ? (string) $a['landing_page'] : '';
    $html .= '<input type="hidden" name="landing_page" value="' . e($lp) . '">';
    $html .= '<input type="hidden" name="referrer" value="' . e($ref) . '">';
    return $html;
}

/* ---------------- WhatsApp link builder ---------------- */
function sc_is_dual_stage(): bool
{
    return (defined('LARA_STAGE_MODE') ? LARA_STAGE_MODE : 'lara_only') === 'dual';
}

function whatsapp_link(string $topic = '', string $placement = 'general'): string
{
    $a = attribution();
    $msg = t('wa_greeting');
    if ($topic !== '') {
        $msg .= ' ' . t('wa_interest', ['topic' => $topic]);
    }
    $src = !empty($a['utm_source']) && is_scalar($a['utm_source']) && !is_bool($a['utm_source']) ? (string) $a['utm_source'] : 'website';
    $camp = !empty($a['utm_campaign']) && is_scalar($a['utm_campaign']) && !is_bool($a['utm_campaign']) ? (string) $a['utm_campaign'] : $placement;
    $seller = is_scalar($a['seller'] ?? null) && !is_bool($a['seller']) ? trim((string) $a['seller']) : '';
    $sellerSuffix = $seller !== '' ? (' | seller: ' . $seller) : '';
    $msg .= "\n\n[ref: " . $src . ' / ' . $camp . ' / ' . LANG . $sellerSuffix . ']';
    return 'https://wa.me/' . preg_replace('/\D/', '', WHATSAPP_NUMBER) . '?text=' . rawurlencode($msg);
}

function lara_whatsapp_link(string $topic = '', string $placement = 'talk_with_lara'): string
{
    $a = attribution();
    $greet = t('lara_wa_greeting');
    $msg = ($greet !== '' && $greet !== 'lara_wa_greeting') ? $greet : t('wa_greeting');
    if ($topic !== '') {
        $msg .= ' ' . t('wa_interest', ['topic' => $topic]);
    }
    $src = !empty($a['utm_source']) && is_scalar($a['utm_source']) && !is_bool($a['utm_source']) ? (string) $a['utm_source'] : 'website';
    $camp = !empty($a['utm_campaign']) && is_scalar($a['utm_campaign']) && !is_bool($a['utm_campaign']) ? (string) $a['utm_campaign'] : $placement;
    $seller = is_scalar($a['seller'] ?? null) && !is_bool($a['seller']) ? trim((string) $a['seller']) : '';
    $sellerSuffix = $seller !== '' ? (' | seller: ' . $seller) : '';
    $msg .= "\n\n[ref: " . $src . ' / ' . $camp . ' / ' . LANG . $sellerSuffix . ']';
    $targetWa = (defined('SC_HAS_CMS_WA_OVERRIDE') && SC_HAS_CMS_WA_OVERRIDE)
        ? WHATSAPP_NUMBER
        : (defined('LARA_WHATSAPP_NUMBER') ? LARA_WHATSAPP_NUMBER : WHATSAPP_NUMBER);
    return 'https://wa.me/' . preg_replace('/\D/', '', $targetWa) . '?text=' . rawurlencode($msg);
}

function sayed_whatsapp_link(string $topic = '', string $placement = 'eng_sayed_coexistence'): string
{
    $a = attribution();
    $msg = t('wa_greeting');
    if ($topic !== '') {
        $msg .= ' ' . t('wa_interest', ['topic' => $topic]);
    }
    $src = !empty($a['utm_source']) && is_scalar($a['utm_source']) && !is_bool($a['utm_source']) ? (string) $a['utm_source'] : 'website';
    $camp = !empty($a['utm_campaign']) && is_scalar($a['utm_campaign']) && !is_bool($a['utm_campaign']) ? (string) $a['utm_campaign'] : $placement;
    $seller = is_scalar($a['seller'] ?? null) && !is_bool($a['seller']) ? trim((string) $a['seller']) : '';
    $sellerSuffix = $seller !== '' ? (' | seller: ' . $seller) : '';
    $msg .= "\n\n[ref: " . $src . ' / ' . $camp . ' / ' . LANG . $sellerSuffix . ']';
    $sayedWa = defined('SAYED_WHATSAPP_NUMBER') ? SAYED_WHATSAPP_NUMBER : '201114567886';
    return 'https://wa.me/' . preg_replace('/\D/', '', $sayedWa) . '?text=' . rawurlencode($msg);
}

/* ---------------- Verified Seller / Concierge Referral Pill ---------------- */
function sc_active_seller_referral(): ?array
{
    $a = attribution();
    $cand = $a['seller'] ?? $a['rep'] ?? '';
    $raw = is_scalar($cand) && !is_bool($cand) ? trim((string) $cand) : '';
    if ($raw === '') {
        return null;
    }
    return sc_resolve_seller_public($raw);
}

function sc_render_seller_referral_pill(): string
{
    // Indoor/physical location sellers must never have their names displayed on the public website UI.
    return '';
}

/* ---------------- Consent ---------------- */
function consent_state(): string
{
    $rawConsent = $_COOKIE[CONSENT_COOKIE] ?? '';
    $c = is_string($rawConsent) ? strtolower(trim($rawConsent)) : '';
    if ($c === 'all' || $c === 'granted') {
        return 'all';
    }
    if (in_array($c, ['essential', 'denied', 'reject', 'rejected', 'none', '0', 'false'], true)) {
        return 'essential';
    }
    return 'unset';
}

/** Helper used by pages: FAQPage node from translation keys faq_N_q / faq_N_a. */
function schema_faq(array $nums): array
{
    $q = [];
    foreach ($nums as $n) {
        $q[] = [
            '@type' => 'Question',
            'name' => t("faq_{$n}_q"),
            'acceptedAnswer' => ['@type' => 'Answer', 'text' => t("faq_{$n}_a")],
        ];
    }
    return ['@type' => 'FAQPage', 'mainEntity' => $q];
}

/** Optimize <title> length without mid-word truncation or duplicate stems. */
function sc_seo_meta_title(string $title): string
{
    $t = trim((string) preg_replace('/\s+/u', ' ', $title));
    if ($t === '') {
        return SITE_NAME;
    }
    if (LANG === 'zh') {
        if (mb_strlen($t, 'UTF-8') > 39) {
            $t = (string) preg_replace('/\s*\|\s*(?:沙姆沙伊赫\s*)?Sea College(?:\s+Dive Club|\s+PADI\s*五星潜店)?$/u', ' | Sea College', $t);
        }
        if (mb_strlen($t, 'UTF-8') > 41 && preg_match('/^(.{24,}?)\s*\|\s*Sea College$/u', $t, $m)) {
            $t = trim($m[1]);
        }
        return $t;
    }
    if (mb_strlen($t, 'UTF-8') > 65) {
        $t = (string) preg_replace('/\s*\|\s*Sea College(?:\s+Dive Club(?:\s+Sharm(?:\s+El\s+Sheikh)?)?|\s+Sharm|\s+Charm el-Cheikh|\s+Шарм)$/iu', ' | Sea College', $t);
        $t = (string) preg_replace('/\s*\|\s*سي كوليدج(?:\s+دايف كلوب|\s+شرم الشيخ)$/u', ' | سي كوليدج', $t);
    }
    if (mb_strlen($t, 'UTF-8') > 65 && preg_match('/^(.{40,}?)\s*\|\s*(?:Sea College|سي كوليدج)$/iu', $t, $m)) {
        $t = trim($m[1]);
    }
    return $t;
}

/** Optimize <meta name="description"> at clean sentence/clause boundaries within SERP display limits. */
function sc_seo_meta_desc(string $desc): string
{
    $d = trim((string) preg_replace('/\s+/u', ' ', $desc));
    $max = (LANG === 'zh') ? 112 : 160;
    if ($d === '' || mb_strlen($d, 'UTF-8') <= $max) {
        return $d;
    }
    $slice = mb_substr($d, 0, $max, 'UTF-8');
    if (LANG === 'zh') {
        foreach (['！', '。', '；', ' · ', '，'] as $sep) {
            $pos = mb_strrpos($slice, $sep, 0, 'UTF-8');
            if ($pos !== false && $pos >= 65) {
                $cut = trim(mb_substr($slice, 0, $pos, 'UTF-8'));
                return $cut . (in_array($sep, ['！', '。'], true) ? $sep : '。');
            }
        }
        return rtrim(mb_substr($d, 0, $max - 1, 'UTF-8'), ' ，、·') . '…';
    }
    foreach (['! ', '. ', ' · ', ' — ', '; ', ', '] as $sep) {
        $pos = mb_strrpos($slice, $sep, 0, 'UTF-8');
        if ($pos !== false && $pos >= 108) {
            $cut = rtrim(mb_substr($slice, 0, $pos, 'UTF-8'), ' .,;·—-');
            return $cut . ($sep === '! ' ? '!' : '.');
        }
    }
    $sp = mb_strrpos(mb_substr($d, 0, $max - 1, 'UTF-8'), ' ', 0, 'UTF-8');
    if ($sp !== false && $sp >= 100) {
        return rtrim(mb_substr($d, 0, $sp, 'UTF-8'), ' .,;·—-+') . '…';
    }
    return mb_substr($d, 0, $max - 1, 'UTF-8') . '…';
}

/** Resolve exact pixel dimensions and MIME type for local Open Graph images. */
function sc_og_image_meta(string $imgUrl): array
{
    static $cache = [];
    if (isset($cache[$imgUrl])) {
        return $cache[$imgUrl];
    }
    $out = ['width' => 0, 'height' => 0, 'mime' => ''];
    $urlPath = (string) (parse_url($imgUrl, PHP_URL_PATH) ?: '');
    if (str_starts_with($urlPath, '/assets/')) {
        $disk = ROOT_DIR . $urlPath;
        if (is_file($disk)) {
            $info = @getimagesize($disk);
            if (is_array($info) && !empty($info[0]) && !empty($info[1])) {
                $out = [
                    'width'  => (int) $info[0],
                    'height' => (int) $info[1],
                    'mime'   => (string) ($info['mime'] ?? ''),
                ];
            }
        }
    }
    return $cache[$imgUrl] = $out;
}

/* ---------------- Page meta defaults ---------------- */
if (defined('SC_CMS_ADMIN_RAW') && SC_CMS_ADMIN_RAW === true) {
    $page = [
        'id' => 'admin',
        'title' => SITE_NAME . ' — Admin CMS',
        'description' => '',
        'image' => url('assets/images/og-default.jpg'),
        'type' => 'website',
        'schema' => [],
        'breadcrumbs' => [],
    ];
} else {
    $page = [
        'id' => 'home',
        'title' => t('meta_home_title'),
        'description' => t('meta_home_desc'),
        'image' => url('assets/images/og-default.jpg'),
        'type' => 'website',
        'schema' => [],
        'breadcrumbs' => [],
    ];
    require_once ROOT_DIR . '/includes/agent_markdown.php';
    sc_serve_agent_markdown_if_requested();
}
