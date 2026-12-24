<?php
/**
 * New Year 2027 Global Celebration & Winter Red Sea Campaign Hub.
 * Canonical 8-language routes: `/new-year-2027` and `/{ru,it,pl,de,fr,ar,zh}/new-year-2027`.
 */
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
require_once ROOT_DIR . '/includes/components.php';
require_once ROOT_DIR . '/includes/ny2027_campaign.php';

$catalog   = require ROOT_DIR . '/data/catalog.php';
$galData   = require ROOT_DIR . '/data/gallery_team.php';
$sitesData = require ROOT_DIR . '/data/dive_sites.php';

$nyFaqEntities = [];
for ($i = 1; $i <= 4; $i++) {
    $nyFaqEntities[] = [
        '@type' => 'Question',
        'name'  => t("ny2027_faq_{$i}_q"),
        'acceptedAnswer' => ['@type' => 'Answer', 'text' => t("ny2027_faq_{$i}_a")],
    ];
}

$page['id']             = 'ny2027';
$page['nav_active']     = 'home';
$page['canonical_path'] = '/new-year-2027';
$page['title']          = t('ny2027_meta_title');
$page['description']    = t('ny2027_meta_desc');
$sc_ny_festive = ny2027_season_active();
$page['image']          = $sc_ny_festive
    ? url('assets/images/creatives/sea-college-dive-club-sharm-el-sheikh-ny2027-hero-banner-01.jpg')
    : url('assets/images/hero.jpg');
$page['preload_rel']    = $sc_ny_festive
    ? 'images/creatives/sea-college-dive-club-sharm-el-sheikh-ny2027-hero-banner-01.jpg'
    : 'images/clients/sea-college-real-guests-boat-group-red-sea.jpg';
$page['breadcrumbs']    = [
    [t('breadcrumb_home'), '/'],
    [t('ny2027_nav_title'), '/new-year-2027'],
];
$page['speakable']      = ['.ny2027-hub-hero h1', '.ny2027-hub-hero .hero__sub', '.ny2027-rev__letter'];
$page['schema'][]       = [
    '@type'      => 'SpecialAnnouncement',
    'name'       => t('ny2027_hub_title'),
    'text'       => t('ny2027_hub_sub'),
    'datePosted' => '2026-12-10T09:00:00+02:00',
    'expires'    => '2027-03-31T23:59:59+02:00',
    'inLanguage' => LANG,
    'url'        => canonical_url(),
    'publisher'  => ['@id' => SITE_URL . '/#organization'],
    'spatialCoverage' => [
        '@type'   => 'Place',
        'name'    => 'Sharm El Sheikh, South Sinai, Egypt',
        'address' => [
            '@type'           => 'PostalAddress',
            'streetAddress'   => BUSINESS['street'],
            'addressLocality' => BUSINESS['city'],
            'addressRegion'   => BUSINESS['region'],
            'addressCountry'  => BUSINESS['country'],
        ],
    ],
];
$page['schema'][]       = [
    '@type'      => 'FAQPage',
    'mainEntity' => $nyFaqEntities,
];

require ROOT_DIR . '/includes/header.php';
echo ny2027_render_hub($catalog, $galData, $sitesData, $page['breadcrumbs']);
require ROOT_DIR . '/includes/footer.php';
