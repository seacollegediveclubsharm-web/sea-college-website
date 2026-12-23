<?php
/**
 * <head> + opening <body>. Expects $page (from bootstrap, overridden by the page).
 */
declare(strict_types=1);

$sc_title = sc_seo_meta_title((string) ($page['title'] ?? t('meta_home_title')));
$sc_desc = sc_seo_meta_desc((string) ($page['description'] ?? t('meta_home_desc')));
$sc_canonical = canonical_url();
$sc_og_locale = [
    'en' => 'en_GB',
    'ru' => 'ru_RU',
    'it' => 'it_IT',
    'pl' => 'pl_PL',
    'de' => 'de_DE',
    'fr' => 'fr_FR',
    'ar' => 'ar_EG',
    'zh' => 'zh_CN',
];
$sc_pid = (string) ($page['id'] ?? 'home');
$sc_is_noindex = SITE_NOINDEX || !empty($page['noindex']);
$sc_robots_directive = $sc_is_noindex
    ? ((SITE_NOINDEX || !empty($page['nofollow'])) ? 'noindex, nofollow' : 'noindex, follow')
    : 'index, follow, max-image-preview:large';
if (!headers_sent()) {
    if (!SITE_NOINDEX && !empty($page['noindex'])) {
        header('X-Robots-Tag: ' . $sc_robots_directive);
    }
    if (in_array(($_SERVER['REQUEST_METHOD'] ?? 'GET'), ['GET', 'HEAD'], true)) {
        header_remove('Pragma');
        header_remove('Expires');
        $sc_can_edge_cache = !$sc_is_noindex
            && $sc_pid !== '404'
            && $sc_pid !== 'thanks'
            && empty($GLOBALS['SC_HAS_CAMPAIGN_QUERY'])
            && empty($_COOKIE['sc_sid'])
            && empty($_COOKIE['sc_attr']);
        if ($sc_can_edge_cache) {
            header('Cache-Control: public, max-age=120, s-maxage=300, stale-while-revalidate=86400');
        } elseif (empty($_COOKIE['sc_sid'])) {
            header('Cache-Control: private, no-cache');
        }
        $sc_md_alt = $sc_canonical . (str_contains($sc_canonical, '?') ? '&' : '?') . 'format=md';
        header('Link: <' . SITE_URL . page_link('/llms.txt') . '>; rel="alternate"; type="text/plain"; title="llms.txt", <' . $sc_md_alt . '>; rel="alternate"; type="text/markdown"; title="Markdown", <' . SITE_URL . '/.well-known/mcp/server-card.json>; rel="mcp-server-card"; type="application/json"');
    }
}

$sc_css_key = match (true) {
    $sc_pid === 'home' => 'home',
    str_starts_with($sc_pid, 'hub-') => 'hub',
    $sc_pid === 'prices' => 'prices',
    $sc_pid === 'item' || $sc_pid === 'guide' => 'item',
    $sc_pid === 'dive-sites' => 'sites',
    $sc_pid === 'gallery' => 'gallery',
    $sc_pid === 'about' => 'about',
    default => 'base',
};
$sc_js_key = match (true) {
    $sc_pid === 'home' || str_starts_with($sc_pid, 'hub-') => 'home',
    $sc_pid === 'prices' => 'prices',
    $sc_pid === 'item' || $sc_pid === 'guide' => 'item',
    $sc_pid === 'dive-sites' => 'sites',
    $sc_pid === 'gallery' || $sc_pid === 'about' => 'gallery',
    default => 'base',
};
$sc_css_file = ROOT_DIR . '/assets/css/dist/' . $sc_css_key . '.min.css';
$sc_og_img = (string) ($page['image'] ?? url('assets/images/og-default.jpg'));
$sc_og_meta = sc_og_image_meta($sc_og_img);
?><!DOCTYPE html>
<html lang="<?= e(LANG) ?>" dir="<?= e(DIR) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= e($sc_title) ?></title>
<meta name="description" content="<?= e($sc_desc) ?>">
<meta name="robots" content="<?= e($sc_robots_directive) ?>">
<?php if (!SITE_NOINDEX && !in_array($sc_pid, ['404', 'thanks'], true)): ?>
<link rel="canonical" href="<?= e($sc_canonical) ?>">
<?php if (empty($page['noindex'])): ?>
<?php foreach (array_keys(SUPPORTED_LANGS) as $sc_l): ?>
<link rel="alternate" hreflang="<?= e($sc_l) ?>" href="<?= e(canonical_url($sc_l)) ?>">
<?php endforeach; ?>
<link rel="alternate" hreflang="x-default" href="<?= e(canonical_url(DEFAULT_LANG)) ?>">
<?php endif; ?>
<?php endif; ?>
<link rel="sitemap" type="application/xml" title="Sitemap" href="<?= e(SITE_URL . '/sitemap.xml') ?>">
<link rel="alternate" type="text/plain" title="LLMs.txt (<?= e(strtoupper(LANG)) ?>)" href="<?= e(SITE_URL . page_link('/llms.txt')) ?>">
<link rel="alternate" type="text/markdown" title="Markdown" href="<?= e($sc_canonical . (str_contains($sc_canonical, '?') ? '&' : '?') . 'format=md') ?>">
<link rel="mcp-server-card" type="application/json" href="<?= e(SITE_URL . '/.well-known/mcp/server-card.json') ?>">
<meta name="theme-color" content="#0B1D2C">
<meta name="author" content="<?= e(SITE_NAME) ?>">
<meta name="copyright" content="© <?= e(BUSINESS['founded'] . '–' . date('Y') . ' ' . SITE_NAME) ?>. <?= te('footer_rights') ?>">

<!-- Open Graph / Twitter -->
<meta property="og:type" content="<?= e($page['type'] ?? 'website') ?>">
<meta property="og:site_name" content="<?= e(SITE_NAME) ?>">
<meta property="og:title" content="<?= e($sc_title) ?>">
<meta property="og:description" content="<?= e($sc_desc) ?>">
<meta property="og:url" content="<?= e($sc_canonical) ?>">
<meta property="og:image" content="<?= e($sc_og_img) ?>">
<?php if ($sc_og_meta['width'] > 0 && $sc_og_meta['height'] > 0): ?>
<meta property="og:image:width" content="<?= (int) $sc_og_meta['width'] ?>">
<meta property="og:image:height" content="<?= (int) $sc_og_meta['height'] ?>">
<?php endif; ?>
<?php if ($sc_og_meta['mime'] !== ''): ?>
<meta property="og:image:type" content="<?= e($sc_og_meta['mime']) ?>">
<?php endif; ?>
<meta property="og:image:alt" content="<?= e($sc_title) ?>">
<meta property="og:locale" content="<?= e($sc_og_locale[LANG] ?? 'en_GB') ?>">
<?php foreach ($sc_og_locale as $sc_l => $sc_loc): if ($sc_l !== LANG): ?>
<meta property="og:locale:alternate" content="<?= e($sc_loc) ?>">
<?php endif; endforeach; ?>
<?php if (LANG === 'ar'): ?>
<meta property="og:locale:alternate" content="ar_AE">
<meta property="og:locale:alternate" content="ar_SA">
<?php endif; ?>
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="<?= e($sc_title) ?>">
<meta name="twitter:description" content="<?= e($sc_desc) ?>">
<meta name="twitter:image" content="<?= e($sc_og_img) ?>">
<meta name="twitter:image:alt" content="<?= e($sc_title) ?>">
<?php if (!empty($page['item_track']['id']) && !empty($page['item_track']['in_catalog']) && isset($page['item_track']['price']) && is_numeric($page['item_track']['price']) && (float) $page['item_track']['price'] > 0): ?>
<meta property="product:brand" content="<?= e(SITE_NAME) ?>">
<meta property="product:availability" content="in stock">
<meta property="product:condition" content="new">
<meta property="product:price:amount" content="<?= e(number_format((float) $page['item_track']['price'], 2, '.', '')) ?>">
<meta property="product:price:currency" content="EUR">
<meta property="product:retailer_item_id" content="<?= e((string) $page['item_track']['id']) ?>">
<?php endif; ?>

<link rel="icon" href="<?= e(asset('images/favicon.png')) ?>" type="image/png">
<link rel="apple-touch-icon" href="<?= e(asset('images/apple-touch-icon.png')) ?>">
<?php if ($sc_pid === 'home'): ?>
<link rel="preload" as="image" type="image/webp" imagesrcset="<?= e(asset('images/hero-640.webp')) ?> 640w, <?= e(asset('images/hero-768.webp')) ?> 768w, <?= e(asset('images/hero-1024.webp')) ?> 1024w, <?= e(asset('images/hero-1600.webp')) ?> 1600w" imagesizes="100vw" fetchpriority="high">
<?php elseif (!empty($page['preload_rel'])):
    $sc_pr_clean = ltrim((string) $page['preload_rel'], '/');
    $sc_pr_dot = strrpos($sc_pr_clean, '.');
    $sc_pr_stem = $sc_pr_dot !== false ? substr($sc_pr_clean, 0, $sc_pr_dot) : $sc_pr_clean;
    $sc_pr_webp = sc_webp_srcset_for_stem($sc_pr_stem, 960);
    if ($sc_pr_webp['srcset'] !== '' && $sc_pr_webp['multi']): ?>
<link rel="preload" as="image" type="image/webp" imagesrcset="<?= $sc_pr_webp['srcset'] ?>" imagesizes="(max-width: 959px) 92vw, 46vw" fetchpriority="high">
<?php elseif ($sc_pr_webp['srcset'] !== ''): ?>
<link rel="preload" as="image" type="image/webp" href="<?= $sc_pr_webp['srcset'] ?>" fetchpriority="high">
<?php endif; elseif (!empty($page['preload_image'])): ?>
<link rel="preload" as="image" href="<?= e((string) $page['preload_image']) ?>" fetchpriority="high">
<?php endif; ?>
<?php if (is_file($sc_css_file)): ?>
<style><?= file_get_contents($sc_css_file) ?>main>.section{content-visibility:auto;contain-intrinsic-size:auto 600px}</style>
<?php else: ?>
<link rel="stylesheet" href="<?= e(asset('css/main.min.css')) ?>">
<style>main>.section{content-visibility:auto;contain-intrinsic-size:auto 600px}</style>
<?php endif; ?>

<?php require ROOT_DIR . '/includes/tracking_head.php'; ?>
<?php require ROOT_DIR . '/includes/schema.php'; ?>
<?php if ($sc_pid === 'home'): ?>
<script>(function(w,d){var loaded=false,u=<?= json_encode(asset('js/dist/' . $sc_js_key . '.min.js'), JSON_UNESCAPED_SLASHES) ?>;function go(){if(loaded)return;loaded=true;var s=d.createElement('script');s.src=u;s.defer=true;d.head.appendChild(s);}var evs=['pointerdown','touchstart','keydown','scroll'];function onInt(){evs.forEach(function(e){w.removeEventListener(e,onInt,{passive:true});});go();}evs.forEach(function(e){w.addEventListener(e,onInt,{once:true,passive:true});});w.addEventListener('load',function(){if(w.requestIdleCallback){w.requestIdleCallback(go,{timeout:2500});}else{setTimeout(go,2000);}},{once:true});})(window,document);</script>
<?php else: ?>
<script src="<?= e(asset('js/dist/' . $sc_js_key . '.min.js')) ?>" defer></script>
<?php endif; ?>
<script>if(typeof navigator!=='undefined'&&navigator.modelContext&&typeof navigator.modelContext.registerTool==='function'){var s=document.createElement('script');s.src=<?= json_encode(asset('js/webmcp.js'), JSON_UNESCAPED_SLASHES) ?>;s.defer=true;document.head.appendChild(s);}</script>
</head>
<body class="page-<?= e($page['id']) ?><?= !empty($page['body_class']) ? ' ' . e((string) $page['body_class']) : '' ?>">
<?php require ROOT_DIR . '/includes/tracking_body.php'; ?>
<a class="skip-link" href="#main"><?= te('skip_to_content') ?></a>
<?php require ROOT_DIR . '/includes/navbar.php'; ?>
<main id="main">
