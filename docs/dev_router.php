<?php
/**
 * Sea College Dive Club — Local PHP Built-in Server Router (`php -S`).
 *
 * Faithfully emulates `.htaccess` (LiteSpeed / Apache mod_rewrite + FilesMatch + WAF)
 * for local development and hermetic E2E testing:
 *   SITE_ENV=production SITE_URL=http://127.0.0.1:18080 php -S 127.0.0.1:18080 docs/dev_router.php
 */
declare(strict_types=1);

$rootDir = realpath(dirname(__DIR__));
if ($rootDir === false) {
    http_response_code(500);
    exit('Router error: repository root not found.');
}
chdir($rootDir);

/**
 * Emit a 301 redirect while preserving the original raw query string (`gclid`, `utm_*`, etc.).
 */
$redirect301 = static function (string $dest, string $rawQuery): never {
    $url = $rawQuery !== ''
        ? ($dest . (str_contains($dest, '?') ? '&' : '?') . $rawQuery)
        : $dest;
    if (!headers_sent()) {
        header('Location: ' . $url, true, 301);
    }
    exit;
};

/**
 * Emit HTTP 403 Forbidden.
 */
$deny403 = static function (): never {
    http_response_code(403);
    if (!headers_sent()) {
        header('Content-Type: text/plain; charset=utf-8');
    }
    exit('403 Forbidden');
};

/**
 * Emit HTTP 410 Gone.
 */
$gone410 = static function (): never {
    http_response_code(410);
    if (!headers_sent()) {
        header('Content-Type: text/plain; charset=utf-8');
    }
    exit('410 Gone');
};

/**
 * Resolve a target PHP script relative to repository root, hydrating $_GET/$_REQUEST/QUERY_STRING
 * while keeping $_SERVER['REQUEST_URI'] intact for canonical_url(), gtg_proxy.php, and attribution.
 *
 * Returns a target descriptor; the script itself is `require`d at top-level GLOBAL scope at the end of
 * this router (mirroring Apache/LiteSpeed) so file-scope variables like `$page` bind to `$GLOBALS['page']`.
 *
 * @param array<string,string> $routeParams
 * @return array{script:string}
 */
$dispatchPhp = static function (string $relScript, array $routeParams = [], ?int $forceStatus = null) use ($rootDir): array {
    $cleanRel = ltrim($relScript, '/');
    $absScript = $rootDir . '/' . $cleanRel;
    if (!is_file($absScript)) {
        http_response_code(404);
        $fallback404 = $rootDir . '/404.php';
        if (is_file($fallback404)) {
            return ['script' => $fallback404];
        }
        exit('404 Not Found');
    }

    $rawUri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
    $qPos = strpos($rawUri, '?');
    $rawQuery = $qPos === false ? '' : substr($rawUri, $qPos + 1);

    $origGet = [];
    if ($rawQuery !== '') {
        parse_str($rawQuery, $origGet);
    }
    // Route params populate base $_GET keys while explicit query params override/merge cleanly (QSA behavior)
    $_GET = array_merge($routeParams, $origGet);
    $_REQUEST = array_merge($_GET, $_POST, $_COOKIE);
    $_SERVER['QUERY_STRING'] = http_build_query($_GET);
    $_SERVER['SCRIPT_NAME'] = '/' . $cleanRel;
    $_SERVER['PHP_SELF'] = '/' . $cleanRel;
    $_SERVER['SCRIPT_FILENAME'] = $absScript;

    if ($forceStatus !== null) {
        http_response_code($forceStatus);
    }

    return ['script' => $absScript];
};

/**
 * Serve a verified static file (delegates to PHP native C static server when DOCUMENT_ROOT === $rootDir).
 */
$serveStatic = static function (string $absFile) use ($rootDir): bool {
    $docRoot = realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
    if ($docRoot !== false && $docRoot === $rootDir) {
        return false;
    }
    $ext = strtolower(pathinfo($absFile, PATHINFO_EXTENSION));
    $mimeMap = [
        'css'   => 'text/css; charset=utf-8',
        'js'    => 'application/javascript; charset=utf-8',
        'mjs'   => 'application/javascript; charset=utf-8',
        'json'  => 'application/json; charset=utf-8',
        'xml'   => 'application/xml; charset=utf-8',
        'txt'   => 'text/plain; charset=utf-8',
        'html'  => 'text/html; charset=utf-8',
        'svg'   => 'image/svg+xml',
        'jpg'   => 'image/jpeg',
        'jpeg'  => 'image/jpeg',
        'png'   => 'image/png',
        'webp'  => 'image/webp',
        'avif'  => 'image/avif',
        'gif'   => 'image/gif',
        'ico'   => 'image/x-icon',
        'woff'  => 'font/woff',
        'woff2' => 'font/woff2',
        'mp4'   => 'video/mp4',
        'webm'  => 'video/webm',
        'pdf'   => 'application/pdf',
    ];
    if (!headers_sent()) {
        header('Content-Type: ' . ($mimeMap[$ext] ?? 'application/octet-stream'));
        $size = @filesize($absFile);
        if ($size !== false) {
            header('Content-Length: ' . (string) $size);
        }
        if (in_array($ext, ['css', 'js', 'mjs', 'jpg', 'jpeg', 'png', 'webp', 'avif', 'gif', 'svg', 'ico', 'woff', 'woff2', 'mp4'], true)) {
            header('Cache-Control: public, max-age=31536000, immutable');
        }
    }
    readfile($absFile);
    return true;
};

/* =========================================================================
 * Routing is evaluated inside an IIFE that returns:
 *   - array{script:string} -> target PHP script, `require`d below at top-level GLOBAL scope
 *   - true                  -> response already emitted (static file streamed by router)
 *   - false                 -> let PHP's native built-in static file server handle it
 * (Body intentionally not re-indented to keep the diff against the .htaccess mapping reviewable.)
 * ======================================================================= */
$_sc_dev_route = (static function () use ($rootDir, $redirect301, $deny403, $gone410, $dispatchPhp, $serveStatic): array|bool {

/* -------------------------------------------------------------------------
 * 1. Block Unsupported HTTP Methods (.htaccess:48-49)
 * ----------------------------------------------------------------------- */
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if (in_array($method, ['TRACE', 'TRACK', 'DELETE', 'PUT', 'PATCH', 'CONNECT'], true)) {
    $deny403();
}

/* -------------------------------------------------------------------------
 * 2. Parse Raw URI + WAF Query String & Traversal Guard (.htaccess:60-61)
 * ----------------------------------------------------------------------- */
$rawUri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
if (str_contains($rawUri, "\0") || stripos($rawUri, '%00') !== false) {
    $deny403();
}

$qPos = strpos($rawUri, '?');
$rawPath  = $qPos === false ? $rawUri : substr($rawUri, 0, $qPos);
$rawQuery = $qPos === false ? '' : substr($rawUri, $qPos + 1);

if (stripos($rawPath, '%2e%2e') !== false) {
    $deny403();
}

$wafQueryRegex = '/(\.\.\/|\.\.\\\\|\.\.%2f|\.\.%5c|%2e%2e|%00|<script|%3cscript|union.*select|concat\(|benchmark\(|base64_encode|mosConfig|GLOBALS\[|_REQUEST\[|php:\/\/|data:\/\/|expect:\/\/|php%3a|data%3a|expect%3a)/i';
if ($rawQuery !== '') {
    $decodedQuery = rawurldecode($rawQuery);
    if (str_contains($decodedQuery, "\0")
        || preg_match($wafQueryRegex, $rawQuery)
        || preg_match($wafQueryRegex, $decodedQuery)
    ) {
        $deny403();
    }
}

$path = rawurldecode($rawPath);
if (str_contains($path, "\0")) {
    $deny403();
}
$path = (string) preg_replace('#/+#', '/', $path);
if ($path === '' || $path[0] !== '/') {
    $path = '/' . ltrim($path, '/');
}
if (preg_match('#(?:^|/)\.\.(?:/|$)#', $path)) {
    $deny403();
}

/* -------------------------------------------------------------------------
 * 3. Block Internal Folders & Dotfiles Except /.well-known/ (.htaccess:44-45)
 * ----------------------------------------------------------------------- */
if (preg_match('#^/(config|includes|data|lang|storage|docs)(/|$)#i', $path)) {
    $deny403();
}
if (preg_match('#(?:^|/)\.(?!well-known(?:/|$))#i', $path)) {
    $deny403();
}

/* -------------------------------------------------------------------------
 * 4. Block Legacy Scanners (403) & Dead WordPress Bloat (410) (.htaccess:52-57)
 * ----------------------------------------------------------------------- */
if (preg_match('#^/(wp-admin|wp-login\.php|wp-config\.php|xmlrpc\.php|wp-cron\.php|wp-json|phpmyadmin|pma|adminer|cgi-bin|vendor|node_modules)(/|$)#i', $path)) {
    $deny403();
}
if (preg_match('#^/(wp-content|wp-includes|feed|comments/feed|author|wp-trackback\.php|tag|category|product-tag|st_hotel|st_car|st_rental|location)(/|$)#i', $path)) {
    $gone410();
}
if ($path === '/' && $rawQuery !== '' && preg_match('/(^|&)(p|page_id|attachment_id|post_type|replytocom|add-to-cart|remove_item|wc-ajax)=[0-9a-zA-Z_%-]+/i', $rawQuery)) {
    $gone410();
}

/* -------------------------------------------------------------------------
 * 5. Sitemap, Robots, 8-Lang llms.txt, Meta/Google Feeds & Webhooks (.htaccess:27-42)
 * ----------------------------------------------------------------------- */
if ($path === '/sitemap.xml') {
    return $dispatchPhp('sitemap.php');
}
if ($path === '/robots.txt') {
    return $dispatchPhp('robots.php');
}
if (preg_match('#^/en/(?:\.well-known/)?(llms(?:-full)?\.txt)$#', $path, $m)) {
    $redirect301('/' . $m[1], $rawQuery);
}
if (preg_match('#^/(?:\.well-known/)?llms\.txt$#', $path)) {
    return $dispatchPhp('llms.php');
}
if (preg_match('#^/(?:\.well-known/)?llms-full\.txt$#', $path)) {
    return $dispatchPhp('llms.php', ['full' => '1']);
}
if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/(?:\.well-known/)?llms\.txt$#', $path, $m)) {
    return $dispatchPhp('llms.php', ['lang' => $m[1]]);
}
if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/(?:\.well-known/)?llms-full\.txt$#', $path, $m)) {
    return $dispatchPhp('llms.php', ['lang' => $m[1], 'full' => '1']);
}
if ($path === '/feeds/meta-catalog.xml') {
    return $dispatchPhp('feeds/meta_catalog.php');
}
if ($path === '/feeds/meta-catalog.csv') {
    return $dispatchPhp('feeds/meta_catalog.php', ['format' => 'csv']);
}
if ($path === '/feeds/meta-catalog-i18n.xml') {
    return $dispatchPhp('feeds/meta_catalog.php', ['mode' => 'i18n']);
}
if (preg_match('#^/feeds/meta-catalog-(en|ru|it|pl|de|fr|ar|zh)\.xml$#', $path, $m)) {
    return $dispatchPhp('feeds/meta_catalog.php', ['lang' => $m[1]]);
}
if (preg_match('#^/feeds/meta-catalog-(en|ru|it|pl|de|fr|ar|zh)\.csv$#', $path, $m)) {
    return $dispatchPhp('feeds/meta_catalog.php', ['format' => 'csv', 'lang' => $m[1]]);
}
if ($path === '/feeds/whatsapp-catalog-studio' || $path === '/feeds/whatsapp-catalog-studio/') {
    return $dispatchPhp('feeds/whatsapp_catalog_studio.php');
}
if ($path === '/feeds/whatsapp-catalog-photos.zip') {
    return $dispatchPhp('feeds/whatsapp_catalog_studio.php', ['download' => 'zip']);
}
if ($path === '/feeds/google-dsa-page-feed.csv') {
    return $dispatchPhp('feeds/google_dsa_feed.php');
}
if ($path === '/feeds/google-ad-customizer.csv') {
    return $dispatchPhp('feeds/google_ad_customizer.php');
}
if (preg_match('#^/feeds/google-ad-customizer-(en|ru|it|pl|de|fr|ar|zh)\.csv$#', $path, $m)) {
    return $dispatchPhp('feeds/google_ad_customizer.php', ['lang' => $m[1]]);
}
if ($path === '/webhooks/meta-inbox') {
    return $dispatchPhp('handlers/lara_meta_webhook.php');
}
if ($path === '/webhooks/google-reviews') {
    return $dispatchPhp('handlers/gbp_oauth_callback.php');
}
if (preg_match('#^/api/omnichannel-crm/?$#', $path)) {
    return $dispatchPhp('handlers/omnichannel_crm_api.php');
}

/* -------------------------------------------------------------------------
 * 6. <FilesMatch> Sensitive File Extensions & Root Metadata Blocker (.htaccess:176-181)
 * ----------------------------------------------------------------------- */
$baseName = basename($path);
if (preg_match('/^(composer\.(json|lock)|package(-lock)?\.json|README\.md)$/i', $baseName)) {
    $deny403();
}
if (strtolower($baseName) !== 'manifest.json'
    && preg_match('/\.(md|csv|log|sh|py|ini|lock|json|jsonl|sqlite|sqlite3|sqlite-wal|sqlite-shm|sqlite3-wal|sqlite3-shm|db|db-wal|db-shm|dist|gs|ipynb|sql|bak|old|orig|swp|env|yml|yaml|tar|gz|zip)$/i', $baseName)
) {
    $deny403();
}
if (str_starts_with($path, '/assets/') && preg_match('#\.(php|php[0-9]|phtml|pht|phps|phar|pl|py|cgi|sh|bash)(/|$)#i', $path)) {
    $deny403();
}

/* -------------------------------------------------------------------------
 * 6b. Image/Video Hotlink Protection (.htaccess:63-67)
 *     Empty referer, our domain and allowlisted search/social/preview hosts pass; local dev
 *     hosts (127.0.0.1 / localhost / [::1]) and the configured SITE_URL host are also allowed.
 * ----------------------------------------------------------------------- */
if (preg_match('#^/assets/(images|videos)/.*\.(jpg|jpeg|png|webp|mp4)$#i', $path)) {
    $referer = (string) ($_SERVER['HTTP_REFERER'] ?? '');
    if ($referer !== '') {
        $tldRx = '(?:com|[a-z]{2,3}|co\.[a-z]{2}|com\.[a-z]{2})';
        $refOk = (bool) preg_match('#^https?://(www\.)?seacollegediveclub\.com(:\d+)?(?:[/?\#]|$)#i', $referer)
            || (bool) preg_match('#^https?://([a-z0-9-]+\.)?(hostingersite\.com|google\.' . $tldRx . '|bing\.com|yandex\.' . $tldRx . '|facebook\.com|instagram\.com|whatsapp\.com|wa\.me|t\.me|telegram\.org|tripadvisor\.' . $tldRx . '|tiktok\.com|youtube\.com)(:\d+)?(?:[/?\#]|$)#i', $referer)
            || (bool) preg_match('#^https?://(127\.0\.0\.1|localhost|\[::1\])(:\d+)?(?:[/?\#]|$)#i', $referer);
        if (!$refOk) {
            $siteUrl = (string) (getenv('SITE_URL') ?: ($_SERVER['SITE_URL'] ?? $_ENV['SITE_URL'] ?? ''));
            $siteHost = $siteUrl !== '' ? strtolower((string) (parse_url($siteUrl, PHP_URL_HOST) ?? '')) : '';
            $refHost = strtolower((string) (parse_url($referer, PHP_URL_HOST) ?? ''));
            $refOk = $siteHost !== '' && $refHost === $siteHost;
        }
        if (!$refOk) {
            $deny403();
        }
    }
}

/* -------------------------------------------------------------------------
 * 7. Google Tag Gateway First-Party Proxy (.htaccess:70)
 * ----------------------------------------------------------------------- */
if (preg_match('#^/s-(tm|aw|ga)(/.*)?$#', $path)) {
    return $dispatchPhp('handlers/gtg_proxy.php');
}

/* -------------------------------------------------------------------------
 * 8. Static /assets/... Fast-Path (.htaccess:73)
 * ----------------------------------------------------------------------- */
if (str_starts_with($path, '/assets/')) {
    $absAsset = realpath($rootDir . $path);
    if ($absAsset !== false && str_starts_with($absAsset, $rootDir . '/assets/') && is_file($absAsset)) {
        return $serveStatic($absAsset);
    }
    return $dispatchPhp('404.php', [], 404);
}

/* -------------------------------------------------------------------------
 * 9. Legacy WordPress & WooCommerce 301 Redirects (.htaccess:76-91)
 * ----------------------------------------------------------------------- */
$legacyTopMap = [
    '#^/about-us/?$#'                                                                                => '/about',
    '#^/contact-us/?$#'                                                                              => '/contact',
    '#^/price-list/?$#'                                                                              => '/prices',
    '#^/(?:shop|store)/?$#'                                                                          => '/services',
    '#^/(?:cart|checkout)/?$#'                                                                       => '/prices',
    '#^/(?:terms-and-conditions|terms-conditions)/?$#'                                               => '/terms',
    '#^/privacy/?$#'                                                                                 => '/privacy-policy',
    '#^/(?:site-dives|dive-sites)/?$#'                                                               => '/dive-sites-sharm-el-sheikh',
    '#^/(?:courses|diving-courses)/?$#'                                                              => '/diving-courses-sharm-el-sheikh',
    '#^/product-category/(?:courses|diving-courses|specialty-courses|learn-to-dive|go-pro|tuchen-kurse)(?:/.*)?$#' => '/diving-courses-sharm-el-sheikh',
    '#^/(?:packages|packages-offers|offers)/?$#'                                                     => '/padi-course-bundles-sharm-el-sheikh',
    '#^/product-category/(?:packages|offers|bundles)(?:/.*)?$#'                                      => '/padi-course-bundles-sharm-el-sheikh',
    '#^/(?:one-day-trip|daily-trips|diving-trips)/?$#'                                               => '/diving-trips-sharm-el-sheikh',
    '#^/product-category/(?:diving-trips|trips|daily-diving)(?:/.*)?$#'                              => '/diving-trips-sharm-el-sheikh',
    '#^/(?:boats|snorkeling|private-boat)/?$#'                                                       => '/snorkeling-and-boats-sharm-el-sheikh',
    '#^/product-category/(?:boats|snorkeling|private-boats)(?:/.*)?$#'                               => '/snorkeling-and-boats-sharm-el-sheikh',
];
foreach ($legacyTopMap as $rx => $dest) {
    if (preg_match($rx, $path)) {
        $redirect301($dest, $rawQuery);
    }
}

/* -------------------------------------------------------------------------
 * 10. Non-Canonical Single-Service Slugs -> Canonical Catalog Slugs (.htaccess:94-110)
 * ----------------------------------------------------------------------- */
if (preg_match('#^/(?:en/)?courses/(?:padi-advanced-open-water-sharm|padi-advanced-open-water-sharm-el-sheikh|padi-advanced-open-water-diver-sharm)/?$#', $path)) {
    $redirect301('/courses/padi-advanced-open-water-diver-sharm-el-sheikh', $rawQuery);
}
if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/courses/(?:padi-advanced-open-water-sharm|padi-advanced-open-water-sharm-el-sheikh|padi-advanced-open-water-diver-sharm)/?$#', $path, $m)) {
    $redirect301('/' . $m[1] . '/courses/padi-advanced-open-water-diver-sharm-el-sheikh', $rawQuery);
}
if (preg_match('#^/(?:en/)?courses/padi-rescue-diver-sharm-el-sheikh/?$#', $path)) {
    $redirect301('/courses/padi-rescue-diver-course-sharm-el-sheikh', $rawQuery);
}
if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/courses/padi-rescue-diver-sharm-el-sheikh/?$#', $path, $m)) {
    $redirect301('/' . $m[1] . '/courses/padi-rescue-diver-course-sharm-el-sheikh', $rawQuery);
}
if (preg_match('#^/(?:en/)?courses/padi-enriched-air-nitrox-sharm/?$#', $path)) {
    $redirect301('/courses/padi-enriched-air-nitrox-sharm-el-sheikh', $rawQuery);
}
if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/courses/padi-enriched-air-nitrox-sharm/?$#', $path, $m)) {
    $redirect301('/' . $m[1] . '/courses/padi-enriched-air-nitrox-sharm-el-sheikh', $rawQuery);
}
if (preg_match('#^/(?:en/)?courses/padi-divemaster-sharm-el-sheikh/?$#', $path)) {
    $redirect301('/courses/padi-divemaster-internship-sharm-el-sheikh', $rawQuery);
}
if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/courses/padi-divemaster-sharm-el-sheikh/?$#', $path, $m)) {
    $redirect301('/' . $m[1] . '/courses/padi-divemaster-internship-sharm-el-sheikh', $rawQuery);
}
if (preg_match('#^/(?:en/)?courses/heros-bundle-owd-aowd-nitrox-sharm/?$#', $path)) {
    $redirect301('/courses/heros-bundle-open-water-advanced-nitrox', $rawQuery);
}
if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/courses/heros-bundle-owd-aowd-nitrox-sharm/?$#', $path, $m)) {
    $redirect301('/' . $m[1] . '/courses/heros-bundle-open-water-advanced-nitrox', $rawQuery);
}
if (preg_match('#^/(?:en/)?tours/(?:private-speed-boat-2-hours-sharm|private-speedboat-tiran-2-hours|private-speed-boat-tiran-2-hours-sharm)/?$#', $path)) {
    $redirect301('/tours/tiran-island-private-speedboat-2-hours', $rawQuery);
}
if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/tours/(?:private-speed-boat-2-hours-sharm|private-speedboat-tiran-2-hours|private-speed-boat-tiran-2-hours-sharm)/?$#', $path, $m)) {
    $redirect301('/' . $m[1] . '/tours/tiran-island-private-speedboat-2-hours', $rawQuery);
}

/* -------------------------------------------------------------------------
 * 11. /en/*, Direct *.php, Localized Home Slash, /admin & Trailing-Slash Stripper
 * ----------------------------------------------------------------------- */
if (preg_match('#^/en/?$#', $path)) {
    $redirect301('/', $rawQuery);
}
if (preg_match('#^/(?:en/)?media-gallery/?$#', $path)) {
    $redirect301('/creatives', $rawQuery);
}
if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/media-gallery/?$#', $path, $m)) {
    $redirect301('/' . $m[1] . '/creatives', $rawQuery);
}
if (preg_match('#^/(?:en/)?ny2027/?$#', $path)) {
    $redirect301('/new-year-2027', $rawQuery);
}
if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/ny2027/?$#', $path, $m)) {
    $redirect301('/' . $m[1] . '/new-year-2027', $rawQuery);
}
if (preg_match('#^/en/(services|prices|about|contact|faq|privacy-policy|terms|thank-you|check-in|booking-details|guides|gallery|creatives|new-year-2027)\.php/?$#i', $path, $m)) {
    $redirect301('/' . strtolower($m[1]), $rawQuery);
}
if (preg_match('#^/en/dive-sites\.php/?$#i', $path)) {
    $redirect301('/dive-sites-sharm-el-sheikh', $rawQuery);
}
if (preg_match('#^/en/(.+?)/?$#', $path, $m)) {
    $redirect301('/' . $m[1], $rawQuery);
}

if ($path === '/index.php') {
    $redirect301('/', $rawQuery);
}
if (strcasecmp($path, '/sitemap.php') === 0) {
    $redirect301('/sitemap.xml', '');
}
if (strcasecmp($path, '/robots.php') === 0) {
    $redirect301('/robots.txt', '');
}
if (strcasecmp($path, '/llms.php') === 0) {
    $redirect301('/llms.txt', '');
}
if (strcasecmp($path, '/erp-app.php') === 0) {
    $redirect301('/app', $rawQuery);
}
if (strcasecmp($path, '/erp-admin.php') === 0) {
    $redirect301('/erp-admin', $rawQuery);
}
if (strcasecmp($path, '/seller-brochure.php') === 0) {
    header('Location: /services', true, 302);
    exit;
}
if (preg_match('#^/dive-sites\.php/?$#i', $path)) {
    $redirect301('/dive-sites-sharm-el-sheikh', $rawQuery);
}
if (preg_match('#^/(services|prices|about|contact|faq|privacy-policy|terms|thank-you|check-in|booking-details|guides|gallery|creatives|new-year-2027)\.php/?$#i', $path, $m)) {
    $redirect301('/' . strtolower($m[1]), $rawQuery);
}
if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/dive-sites\.php/?$#i', $path, $m)) {
    $redirect301('/' . strtolower($m[1]) . '/dive-sites-sharm-el-sheikh', $rawQuery);
}
if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/(services|prices|about|contact|faq|privacy-policy|terms|thank-you|check-in|booking-details|guides|gallery|creatives|new-year-2027)\.php/?$#i', $path, $m)) {
    $redirect301('/' . strtolower($m[1]) . '/' . strtolower($m[2]), $rawQuery);
}

if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)$#', $path, $m)) {
    $redirect301('/' . $m[1] . '/', $rawQuery);
}

// Website Admin Backend CMS routes (BEFORE trailing-slash stripper so POSTs & trailing slashes never 301)
if (preg_match('#^/admin/?$#', $path)) {
    return $dispatchPhp('admin.php');
}
if (preg_match('#^/admin/([a-z0-9-]+)/?$#', $path, $m)) {
    return $dispatchPhp('admin.php', ['tab' => $m[1]]);
}
if ($path === '/admin.php') {
    return $dispatchPhp('admin.php');
}
if (preg_match('#^/erp-admin/?$#', $path)) {
    return $dispatchPhp('erp-admin.php');
}

// Strip trailing slash on non-root, non-lang-home paths while excluding /product/ & /st_tour/
if ($path !== '/'
    && str_ends_with($path, '/')
    && !preg_match('#^/(ru|it|pl|de|fr|ar|zh)/$#', $path)
    && !preg_match('#^/(?:(ru|it|pl|de|fr|ar|zh)/)?(product|st_tour)/#i', $path)
    && !is_dir($rootDir . $path)
) {
    $redirect301(rtrim($path, '/'), $rawQuery);
}

/* -------------------------------------------------------------------------
 * 12. 7-Language Subdirectory Page Rewrites (.htaccess:138-150)
 * ----------------------------------------------------------------------- */
if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/$#', $path, $m)) {
    return $dispatchPhp('index.php', ['lang' => $m[1]]);
}
if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/r/([a-zA-Z0-9._-]+)$#', $path, $m)) {
    return $dispatchPhp('index.php', ['lang' => $m[1], 'seller' => $m[2]]);
}
if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/s/([a-zA-Z0-9._-]+)/([a-zA-Z0-9._-]+)$#', $path, $m)) {
    return $dispatchPhp('seller-brochure.php', ['lang' => $m[1], 'seller' => $m[2], 'trip' => $m[3]]);
}
if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/s/([a-zA-Z0-9._-]+)$#', $path, $m)) {
    return $dispatchPhp('seller-brochure.php', ['lang' => $m[1], 'seller' => $m[2]]);
}
if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/(services|prices|about|contact|faq|privacy-policy|terms|thank-you|404)$#', $path, $m)) {
    return $dispatchPhp($m[2] . '.php', ['lang' => $m[1]]);
}
if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/check-in$#', $path, $m)) {
    return $dispatchPhp('check-in.php', ['lang' => $m[1]]);
}
if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/booking-details$#', $path, $m)) {
    return $dispatchPhp('booking-details.php', ['lang' => $m[1]]);
}
if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/guides$#', $path, $m)) {
    return $dispatchPhp('guides.php', ['lang' => $m[1]]);
}
if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/guides/([a-z0-9-]+)$#', $path, $m)) {
    return $dispatchPhp('guide.php', ['lang' => $m[1], 'slug' => $m[2]]);
}
if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/dive-sites-sharm-el-sheikh$#', $path, $m)) {
    return $dispatchPhp('dive-sites.php', ['lang' => $m[1]]);
}
if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/gallery$#', $path, $m)) {
    return $dispatchPhp('gallery.php', ['lang' => $m[1]]);
}
if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/creatives$#', $path, $m)) {
    return $dispatchPhp('creatives.php', ['lang' => $m[1]]);
}
if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/new-year-2027$#', $path, $m)) {
    return $dispatchPhp('new-year-2027.php', ['lang' => $m[1]]);
}
if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/(diving-trips-sharm-el-sheikh|diving-courses-sharm-el-sheikh|padi-course-bundles-sharm-el-sheikh|snorkeling-and-boats-sharm-el-sheikh)$#', $path, $m)) {
    return $dispatchPhp('category.php', ['lang' => $m[1], 'hub' => $m[2]]);
}
if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/(tours|courses)/([a-z0-9-]+)$#', $path, $m)) {
    return $dispatchPhp('item.php', ['lang' => $m[1], 'slug' => $m[3], 'section' => $m[2]]);
}
if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/(?:product|st_tour)/([a-z0-9-]+)/?$#', $path, $m)) {
    return $dispatchPhp('item.php', ['lang' => $m[1], 'legacy' => $m[2]]);
}

/* -------------------------------------------------------------------------
 * 13. Default English Top-Level, Hub, Item & Legacy Product Rewrites (.htaccess:153-172)
 * ----------------------------------------------------------------------- */
if ($path === '/') {
    return $dispatchPhp('index.php');
}
if (preg_match('#^/(services|prices|about|contact|faq|privacy-policy|terms|thank-you)$#', $path, $m)) {
    return $dispatchPhp($m[1] . '.php');
}
if (preg_match('#^/v/([a-f0-9]{32})$#', $path, $m)) {
    return $dispatchPhp('handlers/checkin_doc.php', ['t' => $m[1]]);
}
if ($path === '/check-in') {
    return $dispatchPhp('check-in.php');
}
if ($path === '/booking-details') {
    return $dispatchPhp('booking-details.php');
}
if ($path === '/app') {
    return $dispatchPhp('erp-app.php');
}
if ($path === '/downloads/sea-college-erp.apk') {
    return $dispatchPhp('handlers/download_apk.php');
}
if (preg_match('#^/r/([a-zA-Z0-9._-]+)$#', $path, $m)) {
    return $dispatchPhp('index.php', ['seller' => $m[1]]);
}
if (preg_match('#^/s/([a-zA-Z0-9._-]+)/([a-zA-Z0-9._-]+)$#', $path, $m)) {
    return $dispatchPhp('seller-brochure.php', ['seller' => $m[1], 'trip' => $m[2]]);
}
if (preg_match('#^/s/([a-zA-Z0-9._-]+)$#', $path, $m)) {
    return $dispatchPhp('seller-brochure.php', ['seller' => $m[1]]);
}
if ($path === '/guides') {
    return $dispatchPhp('guides.php');
}
if (preg_match('#^/guides/([a-z0-9-]+)$#', $path, $m)) {
    return $dispatchPhp('guide.php', ['slug' => $m[1]]);
}
if ($path === '/dive-sites-sharm-el-sheikh') {
    return $dispatchPhp('dive-sites.php');
}
if ($path === '/gallery') {
    return $dispatchPhp('gallery.php');
}
if ($path === '/creatives') {
    return $dispatchPhp('creatives.php');
}
if ($path === '/new-year-2027') {
    return $dispatchPhp('new-year-2027.php');
}
if (preg_match('#^/(diving-trips-sharm-el-sheikh|diving-courses-sharm-el-sheikh|padi-course-bundles-sharm-el-sheikh|snorkeling-and-boats-sharm-el-sheikh)$#', $path, $m)) {
    return $dispatchPhp('category.php', ['hub' => $m[1]]);
}
if (preg_match('#^/(tours|courses)/([a-z0-9-]+)$#', $path, $m)) {
    return $dispatchPhp('item.php', ['section' => $m[1], 'slug' => $m[2]]);
}
if (preg_match('#^/(?:product|st_tour)/([a-z0-9-]+)/?$#', $path, $m)) {
    return $dispatchPhp('item.php', ['legacy' => $m[1]]);
}
if (preg_match('#^/(?:product|st_tour)/?$#', $path)) {
    $redirect301('/services', $rawQuery);
}

/* -------------------------------------------------------------------------
 * 14. Direct Existing Public File / Handler .php Dispatch
 * ----------------------------------------------------------------------- */
$candidate = realpath($rootDir . $path);
if ($candidate !== false && str_starts_with($candidate, $rootDir . '/') && is_file($candidate)) {
    $rel = str_replace('\\', '/', substr($candidate, strlen($rootDir) + 1));
    if (preg_match('#^(config|includes|data|lang|storage|docs|\.git)(/|$)#i', $rel)) {
        $deny403();
    }
    if (str_starts_with($rel, 'assets/') && preg_match('#\.(php|php[0-9]|phtml|pht|phps|phar|pl|py|cgi|sh|bash)(/|$)#i', $rel)) {
        $deny403();
    }
    if (!str_starts_with($rel, 'assets/') && str_ends_with(strtolower($rel), '.php')) {
        return $dispatchPhp($rel);
    }
    return $serveStatic($candidate);
}

/* -------------------------------------------------------------------------
 * 15. Fallback 404 (ErrorDocument 404 /404.php)
 * ----------------------------------------------------------------------- */
return $dispatchPhp('404.php', [], 404);
})();

/* -------------------------------------------------------------------------
 * 16. Top-Level GLOBAL-Scope Dispatch (Apache/LiteSpeed parity: `$page` === `$GLOBALS['page']`)
 * ----------------------------------------------------------------------- */
if (!is_array($_sc_dev_route)) {
    return $_sc_dev_route;
}
$_sc_target_file = $_sc_dev_route['script'];
unset($_sc_dev_route, $redirect301, $deny403, $gone410, $dispatchPhp, $serveStatic, $rootDir);
chdir(dirname($_sc_target_file));
require $_sc_target_file;
return true;
