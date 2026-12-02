<?php
/** XML sitemap with hreflang alternates for core pages, 4 Category Hubs & all 80 item pages. */
declare(strict_types=1);

require_once __DIR__ . '/config/site_config.php';
$catalog = require __DIR__ . '/data/catalog.php';

$pages = [
    ['/', '1.0', 'weekly', '/index.php'],
    ['/services', '0.9', 'weekly', '/services.php'],
    ['/dive-sites-sharm-el-sheikh', '0.9', 'weekly', '/dive-sites.php'],
    ['/guides', '0.85', 'weekly', '/guides.php'],
    ['/faq', '0.85', 'weekly', '/faq.php'],
    ['/prices', '0.9', 'weekly', '/prices.php'],
    ['/gallery', '0.8', 'weekly', '/gallery.php'],
    ['/about', '0.6', 'monthly', '/about.php'],
    ['/contact', '0.7', 'monthly', '/contact.php'],
    ['/privacy-policy', '0.2', 'yearly', '/privacy-policy.php'],
    ['/terms', '0.2', 'yearly', '/terms.php'],
];

if (is_file(__DIR__ . '/data/guides.php')) {
    $rawGuides = require __DIR__ . '/data/guides.php';
    $guideList = isset($rawGuides['guides']) && is_array($rawGuides['guides']) ? $rawGuides['guides'] : (is_array($rawGuides) ? $rawGuides : []);
    foreach ($guideList as $gKey => $gItem) {
        if (!is_array($gItem) || !empty($gItem['hidden'])) {
            continue;
        }
        $gSlug = trim((string) ($gItem['slug'] ?? (is_string($gKey) ? $gKey : '')), '/');
        if ($gSlug !== '' && !str_contains($gSlug, '.php') && preg_match('/^[a-z0-9\-]+$/', $gSlug)) {
            $pages[] = ['/guides/' . $gSlug, '0.85', 'monthly', '/data/guides.php'];
        }
    }
}

foreach ($catalog as $cat) {
    if (!empty($cat['hub_slug']) && !str_contains((string) $cat['hub_slug'], '.php')) {
        $pages[] = ['/' . ltrim((string) $cat['hub_slug'], '/'), '0.9', 'weekly', '/category.php'];
    }
    foreach ($cat['groups'] as $g) {
        $prio = !empty($g['compact']) ? '0.65' : '0.85';
        foreach ($g['items'] as $it) {
            if (!empty($it['hidden'])) {
                continue;
            }
            $itSlug = trim((string) ($it['slug'] ?? ''), '/');
            if ($itSlug !== '' && !str_contains($itSlug, '.php') && preg_match('/^[a-z0-9\-]+$/', $itSlug)) {
                $sec = ($it['section'] ?? 'tours') === 'courses' ? 'courses' : 'tours';
                $pages[] = ['/' . $sec . '/' . $itSlug, $prio, 'weekly', '/item.php'];
            }
        }
    }
}

$seenPaths = [];
$uniquePages = [];
$forbiddenPrefixes = ['/admin', '/app', '/check-in', '/thank-you'];
foreach ($pages as $entry) {
    $p = $entry[0];
    if (isset($seenPaths[$p]) || str_contains($p, '.php')) {
        continue;
    }
    $blocked = false;
    foreach ($forbiddenPrefixes as $fp) {
        if ($p === $fp || str_starts_with($p, $fp . '/')) {
            $blocked = true;
            break;
        }
    }
    if ($blocked) {
        continue;
    }
    $seenPaths[$p] = true;
    $uniquePages[] = $entry;
}
$pages = $uniquePages;

$loc = static fn(string $path, string $lang): string => SITE_URL . ($lang !== DEFAULT_LANG ? '/' . $lang . ($path === '/' ? '/' : $path) : $path);
$x = static fn(string $s): string => htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
$cmsDir = function_exists('sc_cms_storage_dir') ? sc_cms_storage_dir() : (__DIR__ . '/storage/cms');
$catMod = max(
    is_file(__DIR__ . '/data/catalog.php') ? (int) filemtime(__DIR__ . '/data/catalog.php') : time(),
    is_file($cmsDir . '/catalog.json') ? (int) filemtime($cmsDir . '/catalog.json') : 0,
    is_file($cmsDir . '/guides.json') ? (int) filemtime($cmsDir . '/guides.json') : 0
);

header('Content-Type: application/xml; charset=UTF-8');
if (SITE_NOINDEX) {
    header('X-Robots-Tag: noindex');
}
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">' . "\n";
foreach ($pages as [$path, $prio, $freq, $srcFile]) {
    $file = __DIR__ . $srcFile;
    $ts = max($catMod, is_file($file) ? (int) filemtime($file) : 0);
    $mod = gmdate('Y-m-d', $ts);
    foreach (array_keys(SUPPORTED_LANGS) as $lang) {
        echo "  <url>\n    <loc>" . $x($loc($path, $lang)) . "</loc>\n    <lastmod>{$mod}</lastmod>\n    <changefreq>{$freq}</changefreq>\n    <priority>{$prio}</priority>\n";
        foreach (array_keys(SUPPORTED_LANGS) as $alt) {
            echo '    <xhtml:link rel="alternate" hreflang="' . $x($alt) . '" href="' . $x($loc($path, $alt)) . "\"/>\n";
        }
        echo '    <xhtml:link rel="alternate" hreflang="x-default" href="' . $x($loc($path, DEFAULT_LANG)) . "\"/>\n  </url>\n";
    }
}
echo "</urlset>\n";
