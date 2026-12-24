<?php
/**
 * XML sitemap with 8-language xhtml:link hreflang alternates + Google Image Sitemap
 * (<image:image>) and authentic per-route <lastmod> timestamps across all 840 URLs.
 */
declare(strict_types=1);

require_once __DIR__ . '/config/site_config.php';
$catalog = require __DIR__ . '/data/catalog.php';

$cmsDir = function_exists('sc_cms_storage_dir') ? sc_cms_storage_dir() : (__DIR__ . '/storage/cms');
$catMod = max(
    is_file(__DIR__ . '/data/catalog.php') ? (int) filemtime(__DIR__ . '/data/catalog.php') : time(),
    is_file($cmsDir . '/catalog.json') ? (int) filemtime($cmsDir . '/catalog.json') : 0,
    is_file($cmsDir . '/guides.json') ? (int) filemtime($cmsDir . '/guides.json') : 0
);
$fileTs = static function (array $relFiles): int {
    $m = 0;
    foreach ($relFiles as $rf) {
        $full = __DIR__ . '/' . ltrim($rf, '/');
        if (is_file($full)) {
            $m = max($m, (int) filemtime($full));
        }
    }
    return $m > 0 ? $m : time();
};

// [path, priority, changefreq, lastmod_ymd, image_rel_path, en_title]
$pages = [
    ['/', '1.0', 'weekly', gmdate('Y-m-d', max($catMod, $fileTs(['index.php']))), 'images/hero.jpg', SITE_NAME . ' — Sharm El Sheikh'],
    ['/services', '0.9', 'weekly', gmdate('Y-m-d', max($catMod, $fileTs(['services.php']))), 'images/sea-college-dive-club-sharm-el-sheikh-group-boat-dive-red-sea-divers.jpg', 'Scuba Diving & PADI Courses — Sharm El Sheikh'],
    ['/dive-sites-sharm-el-sheikh', '0.9', 'weekly', gmdate('Y-m-d', $fileTs(['dive-sites.php', 'data/dive_sites.php'])), 'images/sea-college-dive-club-sharm-el-sheikh-ss-thistlegorm-wreck-dive.jpg', 'Sharm El Sheikh Dive Sites Map — Ras Mohammed, Tiran & SS Thistlegorm'],
    ['/guides', '0.85', 'weekly', gmdate('Y-m-d', max($catMod, $fileTs(['guides.php', 'data/guides.php']))), 'images/sea-college-dive-club-sharm-el-sheikh-group-boat-dive-red-sea-divers.jpg', 'Sharm El Sheikh Scuba Diving Guides — ' . SITE_NAME],
    ['/faq', '0.85', 'weekly', gmdate('Y-m-d', $fileTs(['faq.php', 'data/faq_hub_i18n.php'])), 'images/sea-college-dive-club-sharm-el-sheikh-group-boat-dive-red-sea-divers.jpg', 'Sharm El Sheikh Scuba Diving FAQ — ' . SITE_NAME],
    ['/prices', '0.9', 'weekly', gmdate('Y-m-d', max($catMod, $fileTs(['prices.php']))), 'images/fleet/sea-college-oceano-yacht-01-exterior-nov2026.jpg', 'Sharm El Sheikh Diving & PADI Course Prices — ' . SITE_NAME],
    ['/gallery', '0.8', 'weekly', gmdate('Y-m-d', $fileTs(['gallery.php', 'data/gallery_team.php'])), 'images/fleet/sea-college-oceano-yacht-01-exterior-nov2026.jpg', 'Underwater Gallery & Yacht Fleet — ' . SITE_NAME],
    ['/creatives', '0.8', 'weekly', gmdate('Y-m-d', $fileTs(['creatives.php', 'data/hadeer_creatives.php'])), 'images/creatives/sea-college-dive-club-sharm-el-sheikh-banner-top-direct-brand-1200x675.jpg', 'Reels, Creatives & Social Media Gallery — ' . SITE_NAME],
    ['/new-year-2027', '0.9', 'weekly', gmdate('Y-m-d', max($catMod, $fileTs(['new-year-2027.php', 'includes/ny2027_campaign.php']))), 'images/clients/sea-college-real-guests-boat-group-red-sea.jpg', 'New Year 2027 in Sharm El Sheikh — ' . SITE_NAME],
    ['/about', '0.6', 'monthly', gmdate('Y-m-d', $fileTs(['about.php', 'data/gallery_team.php'])), 'images/center/sea-college-dive-club-sharm-el-sheikh-center-entrance-facade-dec2026-01.jpg', 'About ' . SITE_NAME . ' — Cyrene Sharm, Al Montazah'],
    ['/contact', '0.7', 'monthly', gmdate('Y-m-d', $fileTs(['contact.php', 'data/hotel_zones.php'])), 'images/center/sea-college-dive-club-sharm-el-sheikh-center-entrance-facade-dec2026-01.jpg', 'Contact & Book — ' . SITE_NAME],
    ['/privacy-policy', '0.2', 'yearly', gmdate('Y-m-d', $fileTs(['privacy-policy.php'])), '', ''],
    ['/terms', '0.2', 'yearly', gmdate('Y-m-d', $fileTs(['terms.php'])), '', ''],
];

$todayYmd = gmdate('Y-m-d');
if (is_file(__DIR__ . '/data/guides.php')) {
    $rawGuides = require __DIR__ . '/data/guides.php';
    $guideList = isset($rawGuides['guides']) && is_array($rawGuides['guides']) ? $rawGuides['guides'] : (is_array($rawGuides) ? $rawGuides : []);
    $guideFallbackMod = gmdate('Y-m-d', max($catMod, $fileTs(['guide.php', 'data/guides.php'])));
    foreach ($guideList as $gKey => $gItem) {
        if (!is_array($gItem) || !empty($gItem['hidden'])) {
            continue;
        }
        $gSlug = trim((string) ($gItem['slug'] ?? (is_string($gKey) ? $gKey : '')), '/');
        if ($gSlug === '' || str_contains($gSlug, '.php') || !preg_match('/^[a-z0-9\-]+$/', $gSlug)) {
            continue;
        }
        $rawUpd = trim((string) ($gItem['updated'] ?? ''));
        $gMod = (preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawUpd) && $rawUpd <= $todayYmd) ? $rawUpd : $guideFallbackMod;
        $gImgRaw = ltrim((string) ($gItem['img'] ?? ''), '/');
        $gImgRel = $gImgRaw !== '' ? (str_starts_with($gImgRaw, 'images/') ? $gImgRaw : 'images/' . $gImgRaw) : '';
        $gTitle = (string) ($gItem['en']['title'] ?? $gSlug);
        $pages[] = ['/guides/' . $gSlug, '0.85', 'monthly', $gMod, $gImgRel, $gTitle];
    }
}

$hubFallbackImgs = [
    'dive-packages' => 'images/sea-college-dive-club-sharm-el-sheikh-group-boat-dive-red-sea-divers.jpg',
    'padi-courses'  => 'images/sea-college-dive-club-sharm-el-sheikh-padi-diving-course-students-underwater.jpg',
    'offers'        => 'images/courses/05_padi_open_water_diver.jpg',
    'snorkeling'    => 'images/sea-college-dive-club-sharm-el-sheikh-snorkeling-trip-family-red-sea.jpg',
];
$hubMod = gmdate('Y-m-d', max($catMod, $fileTs(['category.php', 'data/seo_hubs.php'])));
$itemModByCat = [
    'dive-packages' => gmdate('Y-m-d', max($catMod, $fileTs(['item.php', 'data/seo_dives_trips.php', 'data/seo_dives_extras.php']))),
    'padi-courses'  => gmdate('Y-m-d', max($catMod, $fileTs(['item.php', 'data/seo_courses.php']))),
    'offers'        => gmdate('Y-m-d', max($catMod, $fileTs(['item.php', 'data/seo_courses.php']))),
    'snorkeling'    => gmdate('Y-m-d', max($catMod, $fileTs(['item.php', 'data/seo_boats.php']))),
];

foreach ($catalog as $catKey => $cat) {
    $catTitleEn = (string) ($cat['label']['en'] ?? SITE_NAME);
    if (!empty($cat['hub_slug']) && !str_contains((string) $cat['hub_slug'], '.php')) {
        $pages[] = ['/' . ltrim((string) $cat['hub_slug'], '/'), '0.9', 'weekly', $hubMod, $hubFallbackImgs[$catKey] ?? 'images/hero.jpg', $catTitleEn . ' — Sharm El Sheikh'];
    }
    $itMod = $itemModByCat[$catKey] ?? gmdate('Y-m-d', $catMod);
    foreach ($cat['groups'] as $g) {
        $prio = !empty($g['compact']) ? '0.65' : '0.85';
        foreach ($g['items'] as $it) {
            if (!empty($it['hidden'])) {
                continue;
            }
            $itSlug = trim((string) ($it['slug'] ?? ''), '/');
            if ($itSlug !== '' && !str_contains($itSlug, '.php') && preg_match('/^[a-z0-9\-]+$/', $itSlug)) {
                $sec = ($it['section'] ?? 'tours') === 'courses' ? 'courses' : 'tours';
                $itImg = !empty($it['img']) ? ('images/' . ltrim((string) $it['img'], '/')) : ($hubFallbackImgs[$catKey] ?? 'images/hero.jpg');
                $pages[] = ['/' . $sec . '/' . $itSlug, $prio, 'weekly', $itMod, $itImg, (string) ($it['name'] ?? SITE_NAME)];
            }
        }
    }
}

$seenPaths = [];
$uniquePages = [];
$forbiddenPrefixes = ['/admin', '/erp-admin', '/app', '/check-in', '/thank-you'];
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

header('Content-Type: application/xml; charset=UTF-8');
if (SITE_NOINDEX) {
    header('X-Robots-Tag: noindex');
}
$extraGalleryImages = [];
if (is_file(__DIR__ . '/data/gallery_team.php')) {
    $galSitemapData = require __DIR__ . '/data/gallery_team.php';
    foreach (($galSitemapData['collections'] ?? []) as $sCol) {
        foreach (($sCol['photos'] ?? []) as $sPh) {
            $sSrc = ltrim((string) ($sPh['src'] ?? ''), '/');
            if ($sSrc !== '' && str_contains($sSrc, 'dec2026') && is_file(__DIR__ . '/assets/' . $sSrc)) {
                $sTitle = is_array($sPh['title'] ?? null) ? (string) ($sPh['title']['en'] ?? '') : '';
                $extraGalleryImages[] = [SITE_URL . '/assets/' . $sSrc, $sTitle];
            }
        }
    }
}

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";
foreach ($pages as [$path, $prio, $freq, $mod, $imgRel, $imgTitle]) {
    $hasImg = ($imgRel !== '' && is_file(__DIR__ . '/assets/' . ltrim($imgRel, '/')));
    $imgFullUrl = $hasImg ? (SITE_URL . '/assets/' . ltrim($imgRel, '/')) : '';
    foreach (array_keys(SUPPORTED_LANGS) as $lang) {
        echo "  <url>\n    <loc>" . $x($loc($path, $lang)) . "</loc>\n    <lastmod>{$mod}</lastmod>\n    <changefreq>{$freq}</changefreq>\n    <priority>{$prio}</priority>\n";
        if ($hasImg) {
            echo "    <image:image>\n      <image:loc>" . $x($imgFullUrl) . "</image:loc>\n";
            if ($imgTitle !== '') {
                echo "      <image:title>" . $x($imgTitle) . "</image:title>\n";
            }
            echo "    </image:image>\n";
        }
        if ($path === '/gallery' && $extraGalleryImages) {
            foreach ($extraGalleryImages as [$eUrl, $eTitle]) {
                echo "    <image:image>\n      <image:loc>" . $x($eUrl) . "</image:loc>\n";
                if ($eTitle !== '') {
                    echo "      <image:title>" . $x($eTitle) . "</image:title>\n";
                }
                echo "    </image:image>\n";
            }
        }
        foreach (array_keys(SUPPORTED_LANGS) as $alt) {
            echo '    <xhtml:link rel="alternate" hreflang="' . $x($alt) . '" href="' . $x($loc($path, $alt)) . "\"/>\n";
        }
        echo '    <xhtml:link rel="alternate" hreflang="x-default" href="' . $x($loc($path, DEFAULT_LANG)) . "\"/>\n  </url>\n";
    }
}
echo "</urlset>\n";
