<?php
/**
 * Sea College Dive Club — Hermetic Local E2E Router (`php -S` `.htaccess` Emulator)
 *
 * Evaluates routing inside an IIFE closure and dispatches target scripts at
 * top-level global scope so `$page` in `includes/bootstrap.php` binds to
 * `$GLOBALS['page']` identically to Apache/LiteSpeed production execution.
 */
declare(strict_types=1);

$_sc_e2e_route = (static function (): ?array {
    $rootDir  = realpath(dirname(__DIR__, 2)) ?: dirname(__DIR__, 2);
    $selfReal = realpath(__FILE__) ?: __FILE__;
    $method   = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $rawUri   = (string) ($_SERVER['REQUEST_URI'] ?? '/');
    $qPos     = strpos($rawUri, '?');
    $rawPath  = $qPos === false ? $rawUri : substr($rawUri, 0, $qPos);
    $rawQs    = $qPos === false ? (string) ($_SERVER['QUERY_STRING'] ?? '') : substr($rawUri, $qPos + 1);
    $serverQs = (string) ($_SERVER['QUERY_STRING'] ?? '');

    $emitStatus = static function (int $code, string $msg = ''): never {
        @header_remove('X-Powered-By');
        header('Connection: close');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        http_response_code($code);
        header('Content-Type: text/plain; charset=UTF-8');
        echo $msg !== '' ? $msg : (string) $code;
        exit;
    };

    // 0. Pre-guard path normalization: null-byte, backslash, traversal & consecutive-slash collapse
    if (
        str_contains($rawUri, "\0")
        || str_contains($rawPath, "\0")
        || stripos($rawPath, '%00') !== false
    ) {
        $emitStatus(403, 'Forbidden');
    }
    $rawSlashPath = str_replace('\\', '/', $rawPath);
    if (preg_match('#(^|/)\.\.(/|$)#', $rawSlashPath) || stripos($rawSlashPath, '%2e%2e') !== false) {
        $emitStatus(403, 'Forbidden');
    }

    $reqPath = rawurldecode($rawPath);
    if (str_contains($reqPath, "\0")) {
        $emitStatus(403, 'Forbidden');
    }
    $reqPath = str_replace('\\', '/', $reqPath);
    if (preg_match('#(^|/)\.\.(/|$)#', $reqPath)) {
        $emitStatus(403, 'Forbidden');
    }
    if ($reqPath === '' || $reqPath[0] !== '/') {
        $reqPath = '/' . $reqPath;
    }
    $reqPath = preg_replace('#/+#', '/', $reqPath) ?: '/';

    $protectedPrefixes = [];
    foreach (['config', 'includes', 'data', 'lang', 'storage', 'docs'] as $pDir) {
        $rp = realpath($rootDir . '/' . $pDir) ?: ($rootDir . '/' . $pDir);
        $protectedPrefixes[] = rtrim(str_replace('\\', '/', $rp), '/') . '/';
    }
    $normRoot = rtrim(str_replace('\\', '/', $rootDir), '/');
    $normSelf = str_replace('\\', '/', $selfReal);

    $assertSafeCandidate = static function (string $candidatePath) use ($normRoot, $normSelf, $protectedPrefixes, $emitStatus): void {
        $real = realpath($candidatePath);
        if ($real === false) {
            return;
        }
        $normReal = str_replace('\\', '/', $real);
        if ($normReal === $normSelf) {
            $emitStatus(403, 'Forbidden');
        }
        if ($normReal !== $normRoot && !str_starts_with($normReal, $normRoot . '/')) {
            $emitStatus(403, 'Forbidden');
        }
        foreach ($protectedPrefixes as $pfx) {
            if (str_starts_with($normReal . '/', $pfx)) {
                $emitStatus(403, 'Forbidden');
            }
        }
    };

    $redirect = static function (string $destPath, int $status = 301, bool $preserveQs = true) use ($rawQs): never {
        @header_remove('X-Powered-By');
        header('Connection: close');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        $sep = str_contains($destPath, '?') ? '&' : '?';
        $final = $destPath . (($preserveQs && $rawQs !== '') ? ($sep . $rawQs) : '');
        header('Location: ' . $final, true, $status);
        exit;
    };

    $redirect301 = static function (string $destPath, bool $preserveQs = true) use ($redirect): never {
        $redirect($destPath, 301, $preserveQs);
    };

    $dispatch = static function (string $relScript, array $routeGet = []) use ($rootDir, $assertSafeCandidate): array {
        $cleanRel = ltrim($relScript, '/');
        $absFile  = $rootDir . '/' . $cleanRel;
        if (!is_file($absFile)) {
            $abs404 = $rootDir . '/404.php';
            return [
                'file'        => $abs404,
                'script_name' => '/404.php',
                'cwd'         => $rootDir,
                'get'         => $routeGet,
                'force_404'   => true,
            ];
        }
        $assertSafeCandidate($absFile);
        return [
            'file'        => $absFile,
            'script_name' => '/' . $cleanRel,
            'cwd'         => dirname($absFile),
            'get'         => $routeGet,
            'force_404'   => false,
        ];
    };

    // 1. Unsupported HTTP methods (.htaccess:48-49)
    if (preg_match('/^(TRACE|TRACK|DELETE|PUT|PATCH|CONNECT)$/i', $method)) {
        $emitStatus(403, 'Forbidden');
    }

    // 2. Query-string WAF (.htaccess:60-61) — inspect both raw and URL-decoded query strings
    $decodedQs       = rawurldecode($rawQs);
    $decodedServerQs = rawurldecode($serverQs);
    $wafPattern = '/(\.\.\/|\.\.\\\\|%2e%2e|%00|\x00|<script|%3cscript|union.*select|concat\(|benchmark\(|base64_encode|mosConfig|GLOBALS\[|_REQUEST\[|php:\/\/|data:\/\/|expect:\/\/)/i';
    foreach ([$rawQs, $decodedQs, $serverQs, $decodedServerQs] as $qsCandidate) {
        if ($qsCandidate !== '' && preg_match($wafPattern, $qsCandidate)) {
            $emitStatus(403, 'Forbidden');
        }
    }

    // 3. Internal folders & dotfiles (.htaccess:44-45)
    if (preg_match('#^/(config|includes|data|lang|storage|docs)(/|$)#i', $reqPath)) {
        $emitStatus(403, 'Forbidden');
    }
    if (preg_match('#(^|/)\.(?!well-known(/|$))#', $reqPath)) {
        $emitStatus(403, 'Forbidden');
    }

    // 4. Scanner / exploit endpoints (.htaccess:52)
    if (preg_match('#^/(wp-admin|wp-login\.php|wp-config\.php|xmlrpc\.php|wp-cron\.php|wp-json|phpmyadmin|pma|adminer|cgi-bin|vendor|node_modules)(/|$)#i', $reqPath)) {
        $emitStatus(403, 'Forbidden');
    }

    // 5. Legacy WP 410 Gone (.htaccess:55-57)
    if (preg_match('#^/(wp-content|wp-includes|feed|comments/feed|author|wp-trackback\.php|tag|category|product-tag|st_hotel|st_car|st_rental|location)(/|$)#i', $reqPath)) {
        $emitStatus(410, 'Gone');
    }
    if ($reqPath === '/' && $rawQs !== '' && preg_match('/(^|&)(p|page_id|attachment_id|post_type|replytocom|add-to-cart|remove_item|wc-ajax)=[0-9a-zA-Z_%-]+/i', $rawQs)) {
        $emitStatus(410, 'Gone');
    }

    // 6. <FilesMatch> sensitive extensions & filenames (.htaccess:176-181 + F1 sqlite|sqlite3|db|jsonl)
    $base = basename($reqPath);
    if (preg_match('/^(composer\.(json|lock)|package(-lock)?\.json|README\.md)$/i', $base)) {
        $emitStatus(403, 'Forbidden');
    }
    $isAllowedManifest = (strcasecmp($base, 'manifest.json') === 0)
        && in_array($reqPath, ['/manifest.json', '/assets/erp/manifest.json'], true);
    $isAllowedGoogleCsv = (bool) preg_match('#^/feeds/(?:meta-catalog|google-(?:dsa-page-feed|ad-customizer))(-(en|ru|it|pl|de|fr|ar|zh))?\.csv$#i', $reqPath);
    $isAllowedCatalogZip = ($reqPath === '/feeds/whatsapp-catalog-photos.zip');
    if (
        !$isAllowedManifest
        && !$isAllowedGoogleCsv
        && !$isAllowedCatalogZip
        && preg_match('/\.(sqlite|sqlite3|sqlite-wal|sqlite-shm|sqlite3-wal|sqlite3-shm|db|db-wal|db-shm|jsonl|md|csv|log|sh|py|ini|lock|json|dist|gs|ipynb|sql|bak|old|orig|swp|env|yml|yaml|tar|gz|zip)$/i', $base)
    ) {
        $emitStatus(403, 'Forbidden');
    }

    // 7. Image/video hotlink guard (.htaccess:64-67 + localhost/127.0.0.1 for local Playwright)
    $referer = (string) ($_SERVER['HTTP_REFERER'] ?? '');
    if ($referer !== '' && preg_match('#^/assets/(images|videos)/.*\.(jpg|jpeg|png|webp|mp4)$#i', $reqPath)) {
        $allowedRef = preg_match('#^https?://(127\.0\.0\.1|localhost)(:\d+)?(/|$)#i', $referer)
            || preg_match('#^https?://(www\.)?seacollegediveclub\.com(/|$)#i', $referer)
            || preg_match('#^https?://([a-z0-9-]+\.)?(hostingersite\.com|google\.[a-z.]+|bing\.com|yandex\.[a-z.]+|facebook\.com|instagram\.com|whatsapp\.com|wa\.me|t\.me|telegram\.org|tripadvisor\.[a-z.]+|tiktok\.com|youtube\.com)(/|$)#i', $referer);
        if (!$allowedRef) {
            $emitStatus(403, 'Forbidden');
        }
    }

    // 8. Dynamic XML/TXT/CSV feeds, sitemaps, robots, llms & webhooks (.htaccess:27-41, 70)
    if ($reqPath === '/sitemap.xml') {
        return $dispatch('sitemap.php');
    }
    if ($reqPath === '/robots.txt') {
        return $dispatch('robots.php');
    }
    if (preg_match('#^/en/(?:\.well-known/)?(llms(?:-full)?\.txt)$#', $reqPath, $m)) {
        $redirect301('/' . $m[1]);
    }
    if (preg_match('#^/(?:\.well-known/)?llms\.txt$#', $reqPath)) {
        return $dispatch('llms.php');
    }
    if (preg_match('#^/(?:\.well-known/)?llms-full\.txt$#', $reqPath)) {
        return $dispatch('llms.php', ['full' => '1']);
    }
    if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/(?:\.well-known/)?llms\.txt$#', $reqPath, $m)) {
        return $dispatch('llms.php', ['lang' => $m[1]]);
    }
    if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/(?:\.well-known/)?llms-full\.txt$#', $reqPath, $m)) {
        return $dispatch('llms.php', ['lang' => $m[1], 'full' => '1']);
    }
    if ($reqPath === '/feeds/meta-catalog.xml') {
        return $dispatch('feeds/meta_catalog.php');
    }
    if ($reqPath === '/feeds/meta-catalog.csv') {
        return $dispatch('feeds/meta_catalog.php', ['format' => 'csv']);
    }
    if ($reqPath === '/feeds/meta-catalog-i18n.xml') {
        return $dispatch('feeds/meta_catalog.php', ['mode' => 'i18n']);
    }
    if (preg_match('#^/feeds/meta-catalog-(en|ru|it|pl|de|fr|ar|zh)\.xml$#', $reqPath, $m)) {
        return $dispatch('feeds/meta_catalog.php', ['lang' => $m[1]]);
    }
    if (preg_match('#^/feeds/meta-catalog-(en|ru|it|pl|de|fr|ar|zh)\.csv$#', $reqPath, $m)) {
        return $dispatch('feeds/meta_catalog.php', ['format' => 'csv', 'lang' => $m[1]]);
    }
    if ($reqPath === '/feeds/whatsapp-catalog-studio' || $reqPath === '/feeds/whatsapp-catalog-studio/') {
        return $dispatch('feeds/whatsapp_catalog_studio.php');
    }
    if ($reqPath === '/feeds/whatsapp-catalog-photos.zip') {
        return $dispatch('feeds/whatsapp_catalog_studio.php', ['download' => 'zip']);
    }
    if ($reqPath === '/feeds/google-dsa-page-feed.csv') {
        return $dispatch('feeds/google_dsa_feed.php');
    }
    if ($reqPath === '/feeds/google-ad-customizer.csv') {
        return $dispatch('feeds/google_ad_customizer.php');
    }
    if (preg_match('#^/feeds/google-ad-customizer-(en|ru|it|pl|de|fr|ar|zh)\.csv$#', $reqPath, $m)) {
        return $dispatch('feeds/google_ad_customizer.php', ['lang' => $m[1]]);
    }
    if ($reqPath === '/webhooks/meta-inbox') {
        return $dispatch('handlers/lara_meta_webhook.php');
    }
    if ($reqPath === '/webhooks/google-reviews') {
        return $dispatch('handlers/gbp_oauth_callback.php');
    }
    if (preg_match('#^/api/omnichannel-crm/?$#', $reqPath)) {
        return $dispatch('handlers/omnichannel_crm_api.php');
    }
    if (preg_match('#^/s-(tm|aw|ga)(/.*)?$#', $reqPath)) {
        return $dispatch('handlers/gtg_proxy.php');
    }

    // 9. Static /assets/* fast-path & script execution guard (.htaccess:73-77)
    if (str_starts_with($reqPath, '/assets/')) {
        if (preg_match('#\.(php|php[0-9]|phtml|pht|phps|phar|pl|py|cgi|sh|bash)(/|$)#i', $reqPath)) {
            $emitStatus(403, 'Forbidden');
        }
        $assetFile = $rootDir . $reqPath;
        if (is_file($assetFile)) {
            $assertSafeCandidate($assetFile);
            return null; // Delegate static asset with native MIME/Range to PHP cli-server
        }
        return $dispatch('404.php');
    }

    // 10. Direct /handlers/*.php endpoints — NEVER 301-redirect POST/GET handler calls!
    if (preg_match('#^/handlers/([a-zA-Z0-9_-]+\.php)$#', $reqPath, $m)) {
        return $dispatch('handlers/' . $m[1]);
    }

    // 11. Legacy WordPress & draft-slug 301 redirects (.htaccess:76-110)
    $static301 = [
        '#^/about-us/?$#i' => '/about',
        '#^/contact-us/?$#i' => '/contact',
        '#^/price-list/?$#i' => '/prices',
        '#^/(shop|store)/?$#i' => '/services',
        '#^/(cart|checkout)/?$#i' => '/prices',
        '#^/(terms-and-conditions|terms-conditions)/?$#i' => '/terms',
        '#^/privacy/?$#i' => '/privacy-policy',
        '#^/(site-dives|dive-sites)/?$#i' => '/dive-sites-sharm-el-sheikh',
        '#^/(courses|diving-courses)/?$#i' => '/diving-courses-sharm-el-sheikh',
        '#^/product-category/(courses|diving-courses|specialty-courses|learn-to-dive|go-pro|tuchen-kurse)(/.*)?$#i' => '/diving-courses-sharm-el-sheikh',
        '#^/(packages|packages-offers|offers)/?$#i' => '/padi-course-bundles-sharm-el-sheikh',
        '#^/product-category/(packages|offers|bundles)(/.*)?$#i' => '/padi-course-bundles-sharm-el-sheikh',
        '#^/(one-day-trip|daily-trips|diving-trips)/?$#i' => '/diving-trips-sharm-el-sheikh',
        '#^/product-category/(diving-trips|trips|daily-diving)(/.*)?$#i' => '/diving-trips-sharm-el-sheikh',
        '#^/(boats|snorkeling|private-boat)/?$#i' => '/snorkeling-and-boats-sharm-el-sheikh',
        '#^/product-category/(boats|snorkeling|private-boats)(/.*)?$#i' => '/snorkeling-and-boats-sharm-el-sheikh',
        '#^/(?:en/)?courses/(?:padi-advanced-open-water-sharm|padi-advanced-open-water-sharm-el-sheikh|padi-advanced-open-water-diver-sharm)/?$#i' => '/courses/padi-advanced-open-water-diver-sharm-el-sheikh',
        '#^/(?:en/)?courses/padi-rescue-diver-sharm-el-sheikh/?$#i' => '/courses/padi-rescue-diver-course-sharm-el-sheikh',
        '#^/(?:en/)?courses/padi-enriched-air-nitrox-sharm/?$#i' => '/courses/padi-enriched-air-nitrox-sharm-el-sheikh',
        '#^/(?:en/)?courses/padi-divemaster-sharm-el-sheikh/?$#i' => '/courses/padi-divemaster-internship-sharm-el-sheikh',
        '#^/(?:en/)?courses/heros-bundle-owd-aowd-nitrox-sharm/?$#i' => '/courses/heros-bundle-open-water-advanced-nitrox',
        '#^/(?:en/)?tours/(?:private-speed-boat-2-hours-sharm|private-speedboat-tiran-2-hours|private-speed-boat-tiran-2-hours-sharm)/?$#i' => '/tours/tiran-island-private-speedboat-2-hours',
    ];
    foreach ($static301 as $pat => $dest) {
        if (preg_match($pat, $reqPath)) {
            $redirect301($dest);
        }
    }
    $langDraft301 = [
        '#^/(ru|it|pl|de|fr|ar|zh)/courses/(?:padi-advanced-open-water-sharm|padi-advanced-open-water-sharm-el-sheikh|padi-advanced-open-water-diver-sharm)/?$#i' => '/courses/padi-advanced-open-water-diver-sharm-el-sheikh',
        '#^/(ru|it|pl|de|fr|ar|zh)/courses/padi-rescue-diver-sharm-el-sheikh/?$#i' => '/courses/padi-rescue-diver-course-sharm-el-sheikh',
        '#^/(ru|it|pl|de|fr|ar|zh)/courses/padi-enriched-air-nitrox-sharm/?$#i' => '/courses/padi-enriched-air-nitrox-sharm-el-sheikh',
        '#^/(ru|it|pl|de|fr|ar|zh)/courses/padi-divemaster-sharm-el-sheikh/?$#i' => '/courses/padi-divemaster-internship-sharm-el-sheikh',
        '#^/(ru|it|pl|de|fr|ar|zh)/courses/heros-bundle-owd-aowd-nitrox-sharm/?$#i' => '/courses/heros-bundle-open-water-advanced-nitrox',
        '#^/(ru|it|pl|de|fr|ar|zh)/tours/(?:private-speed-boat-2-hours-sharm|private-speedboat-tiran-2-hours|private-speed-boat-tiran-2-hours-sharm)/?$#i' => '/tours/tiran-island-private-speedboat-2-hours',
    ];
    foreach ($langDraft301 as $pat => $suffix) {
        if (preg_match($pat, $reqPath, $m)) {
            $redirect301('/' . strtolower($m[1]) . $suffix);
        }
    }

    // 12. /en/* & direct .php 301 canonicalization (.htaccess:113-127)
    if (preg_match('#^/en/?$#', $reqPath)) {
        $redirect301('/');
    }
    if (preg_match('#^/(?:en/)?media-gallery/?$#', $reqPath)) {
        $redirect301('/creatives');
    }
    if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/media-gallery/?$#', $reqPath, $m)) {
        $redirect301('/' . $m[1] . '/creatives');
    }
    if (preg_match('#^/(?:en/)?ny2027/?$#', $reqPath)) {
        $redirect301('/new-year-2027');
    }
    if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/ny2027/?$#', $reqPath, $m)) {
        $redirect301('/' . $m[1] . '/new-year-2027');
    }
    if (preg_match('#^/en/(services|prices|about|contact|faq|privacy-policy|terms|thank-you|check-in|booking-details|guides|gallery|creatives|new-year-2027)\.php/?$#i', $reqPath, $m)) {
        $redirect301('/' . strtolower($m[1]));
    }
    if (preg_match('#^/en/dive-sites\.php/?$#i', $reqPath)) {
        $redirect301('/dive-sites-sharm-el-sheikh');
    }
    if (preg_match('#^/en/(.+?)/?$#', $reqPath, $m)) {
        $redirect301('/' . $m[1]);
    }
    if (in_array($method, ['GET', 'HEAD'], true)) {
        if ($reqPath === '/index.php') {
            $redirect301('/');
        }
        if (strcasecmp($reqPath, '/sitemap.php') === 0) {
            $redirect301('/sitemap.xml', false);
        }
        if (strcasecmp($reqPath, '/robots.php') === 0) {
            $redirect301('/robots.txt', false);
        }
        if (strcasecmp($reqPath, '/llms.php') === 0) {
            $redirect301('/llms.txt', false);
        }
        if (strcasecmp($reqPath, '/erp-app.php') === 0) {
            $redirect301('/app');
        }
        if (strcasecmp($reqPath, '/erp-admin.php') === 0) {
            $redirect301('/erp-admin');
        }
        if (strcasecmp($reqPath, '/seller-brochure.php') === 0) {
            $redirect('/services', 302, false);
        }
        if (preg_match('#^/dive-sites\.php/?$#i', $reqPath)) {
            $redirect301('/dive-sites-sharm-el-sheikh');
        }
        if (preg_match('#^/(services|prices|about|contact|faq|privacy-policy|terms|thank-you|check-in|booking-details|guides|gallery|creatives|new-year-2027)\.php/?$#i', $reqPath, $m)) {
            $redirect301('/' . strtolower($m[1]));
        }
    }
    if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/dive-sites\.php/?$#i', $reqPath, $m)) {
        $redirect301('/' . strtolower($m[1]) . '/dive-sites-sharm-el-sheikh');
    }
    if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/(services|prices|about|contact|faq|privacy-policy|terms|thank-you|check-in|booking-details|guides|gallery|creatives|new-year-2027)\.php/?$#i', $reqPath, $m)) {
        $redirect301('/' . strtolower($m[1]) . '/' . strtolower($m[2]));
    }

    // 13. Admin CMS routes BEFORE trailing-slash stripper (.htaccess:131-135: /admin/?$, /admin/<tab>/?$, /admin.php -> admin.php)
    if (preg_match('#^/admin/?$#', $reqPath)) {
        return $dispatch('admin.php');
    }
    if (preg_match('#^/admin/([a-zA-Z0-9_-]+)/?$#', $reqPath, $m)) {
        return $dispatch('admin.php', ['tab' => $m[1]]);
    }
    if ($reqPath === '/admin.php') {
        return $dispatch('admin.php');
    }
    if (preg_match('#^/erp-admin/?$#', $reqPath)) {
        return $dispatch('erp-admin.php');
    }

    // 14. Localized homepage trailing-slash enforcement & general trailing-slash stripper (.htaccess:129-135)
    if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)$#', $reqPath, $m)) {
        $redirect301('/' . $m[1] . '/');
    }
    if (
        $reqPath !== '/'
        && str_ends_with($reqPath, '/')
        && !preg_match('#^/(ru|it|pl|de|fr|ar|zh)/$#', $reqPath)
        && !preg_match('#^/(?:(ru|it|pl|de|fr|ar|zh)/)?(product|st_tour)/#i', $reqPath)
        && !is_dir($rootDir . $reqPath)
    ) {
        $redirect301(rtrim($reqPath, '/'));
    }

    // 15. Root & Clean 8-language subdirectory routes (.htaccess:138-172)
    if ($reqPath === '/') {
        return $dispatch('index.php');
    }
    if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/$#', $reqPath, $m)) {
        return $dispatch('index.php', ['lang' => $m[1]]);
    }
    if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/r/([a-zA-Z0-9._-]+)$#', $reqPath, $m)) {
        return $dispatch('index.php', ['lang' => $m[1], 'seller' => $m[2]]);
    }
    if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/s/([a-zA-Z0-9._-]+)/([a-zA-Z0-9._-]+)$#', $reqPath, $m)) {
        return $dispatch('seller-brochure.php', ['lang' => $m[1], 'seller' => $m[2], 'trip' => $m[3]]);
    }
    if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/s/([a-zA-Z0-9._-]+)$#', $reqPath, $m)) {
        return $dispatch('seller-brochure.php', ['lang' => $m[1], 'seller' => $m[2]]);
    }
    if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/(services|prices|about|contact|faq|privacy-policy|terms|thank-you|404)$#', $reqPath, $m)) {
        return $dispatch($m[2] . '.php', ['lang' => $m[1]]);
    }
    if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/check-in$#', $reqPath, $m)) {
        return $dispatch('check-in.php', ['lang' => $m[1]]);
    }
    if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/new-year-2027$#', $reqPath, $m)) {
        return $dispatch('new-year-2027.php', ['lang' => $m[1]]);
    }
    if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/booking-details$#', $reqPath, $m)) {
        return $dispatch('booking-details.php', ['lang' => $m[1]]);
    }
    if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/guides$#', $reqPath, $m)) {
        return $dispatch('guides.php', ['lang' => $m[1]]);
    }
    if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/guides/([a-z0-9-]+)$#', $reqPath, $m)) {
        return $dispatch('guide.php', ['lang' => $m[1], 'slug' => $m[2]]);
    }
    if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/dive-sites-sharm-el-sheikh$#', $reqPath, $m)) {
        return $dispatch('dive-sites.php', ['lang' => $m[1]]);
    }
    if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/gallery$#', $reqPath, $m)) {
        return $dispatch('gallery.php', ['lang' => $m[1]]);
    }
    if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/creatives$#', $reqPath, $m)) {
        return $dispatch('creatives.php', ['lang' => $m[1]]);
    }
    if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/(diving-trips-sharm-el-sheikh|diving-courses-sharm-el-sheikh|padi-course-bundles-sharm-el-sheikh|snorkeling-and-boats-sharm-el-sheikh)$#', $reqPath, $m)) {
        return $dispatch('category.php', ['lang' => $m[1], 'hub' => $m[2]]);
    }
    if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/(tours|courses)/([a-z0-9-]+)$#', $reqPath, $m)) {
        return $dispatch('item.php', ['lang' => $m[1], 'section' => $m[2], 'slug' => $m[3]]);
    }
    if (preg_match('#^/(ru|it|pl|de|fr|ar|zh)/(?:product|st_tour)/([a-z0-9-]+)/?$#', $reqPath, $m)) {
        return $dispatch('item.php', ['lang' => $m[1], 'legacy' => $m[2]]);
    }

    // 16. Clean English top-level routes (.htaccess:153-172)
    if (preg_match('#^/(services|prices|about|contact|faq|privacy-policy|terms|thank-you)$#', $reqPath, $m)) {
        return $dispatch($m[1] . '.php');
    }
    if ($reqPath === '/check-in') {
        return $dispatch('check-in.php');
    }
    if ($reqPath === '/new-year-2027') {
        return $dispatch('new-year-2027.php');
    }
    if ($reqPath === '/booking-details') {
        return $dispatch('booking-details.php');
    }
    if (preg_match('#^/v/([a-f0-9]{32})$#', $reqPath, $m)) {
        return $dispatch('handlers/checkin_doc.php', ['t' => $m[1]]);
    }
    if ($reqPath === '/app') {
        return $dispatch('erp-app.php');
    }
    if ($reqPath === '/downloads/sea-college-erp.apk') {
        return $dispatch('handlers/download_apk.php');
    }
    if (preg_match('#^/r/([a-zA-Z0-9._-]+)$#', $reqPath, $m)) {
        return $dispatch('index.php', ['seller' => $m[1]]);
    }
    if (preg_match('#^/s/([a-zA-Z0-9._-]+)/([a-zA-Z0-9._-]+)$#', $reqPath, $m)) {
        return $dispatch('seller-brochure.php', ['seller' => $m[1], 'trip' => $m[2]]);
    }
    if (preg_match('#^/s/([a-zA-Z0-9._-]+)$#', $reqPath, $m)) {
        return $dispatch('seller-brochure.php', ['seller' => $m[1]]);
    }
    if ($reqPath === '/guides') {
        return $dispatch('guides.php');
    }
    if (preg_match('#^/guides/([a-z0-9-]+)$#', $reqPath, $m)) {
        return $dispatch('guide.php', ['slug' => $m[1]]);
    }
    if ($reqPath === '/dive-sites-sharm-el-sheikh') {
        return $dispatch('dive-sites.php');
    }
    if ($reqPath === '/gallery') {
        return $dispatch('gallery.php');
    }
    if ($reqPath === '/creatives') {
        return $dispatch('creatives.php');
    }
    if (preg_match('#^/(diving-trips-sharm-el-sheikh|diving-courses-sharm-el-sheikh|padi-course-bundles-sharm-el-sheikh|snorkeling-and-boats-sharm-el-sheikh)$#', $reqPath, $m)) {
        return $dispatch('category.php', ['hub' => $m[1]]);
    }
    if (preg_match('#^/(tours|courses)/([a-z0-9-]+)$#', $reqPath, $m)) {
        return $dispatch('item.php', ['section' => $m[1], 'slug' => $m[2]]);
    }
    if (preg_match('#^/(?:product|st_tour)/([a-z0-9-]+)/?$#', $reqPath, $m)) {
        return $dispatch('item.php', ['legacy' => $m[1]]);
    }
    if (preg_match('#^/(?:product|st_tour)/?$#i', $reqPath)) {
        $redirect301('/services');
    }

    // 17. Direct root static file check (e.g. /favicon.ico, IndexNow key txt) or direct root PHP fallback
    $candidate = $rootDir . $reqPath;
    if (is_file($candidate)) {
        $assertSafeCandidate($candidate);
        if (str_ends_with(strtolower($candidate), '.php')) {
            return $dispatch(ltrim($reqPath, '/'));
        }
        return null;
    }

    // 18. 404 fallback (.htaccess:4 ErrorDocument 404 /404.php)
    return $dispatch('404.php');
})();

if ($_sc_e2e_route === null) {
    return false;
}

$_SERVER['DOCUMENT_ROOT']   = realpath(dirname(__DIR__, 2)) ?: dirname(__DIR__, 2);
$_SERVER['SCRIPT_FILENAME'] = $_sc_e2e_route['file'];
$_SERVER['SCRIPT_NAME']     = $_sc_e2e_route['script_name'];
$_SERVER['PHP_SELF']        = $_sc_e2e_route['script_name'];
if (!empty($_sc_e2e_route['get'])) {
    foreach ($_sc_e2e_route['get'] as $_sc_k => $_sc_v) {
        $_GET[$_sc_k] = $_sc_v;
    }
    unset($_sc_k, $_sc_v);
    $_SERVER['QUERY_STRING'] = http_build_query($_GET);
}
if (!empty($_sc_e2e_route['force_404'])) {
    http_response_code(404);
}
$_sc_raw_host = (string) ($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? '');
if (preg_match('/^(127\.0\.0\.1|localhost|\[::1\])(:\d{1,5})?$/i', $_sc_raw_host)) {
    if (getenv('SITE_ENV') === false && empty($_SERVER['SITE_ENV']) && empty($_ENV['SITE_ENV'])) {
        $_SERVER['SITE_ENV'] = 'production';
    }
    if (getenv('SITE_URL') === false && empty($_SERVER['SITE_URL']) && empty($_ENV['SITE_URL'])) {
        $_sc_proto = ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') ? 'https' : 'http';
        $_SERVER['SITE_URL'] = $_sc_proto . '://' . $_sc_raw_host;
        unset($_sc_proto);
    }
}
unset($_sc_raw_host);

chdir($_sc_e2e_route['cwd']);
$_sc_target_file = $_sc_e2e_route['file'];
unset($_sc_e2e_route);

header('Connection: close');
require $_sc_target_file;
