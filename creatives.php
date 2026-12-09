<?php
/**
 * Hadeer Media, Creatives, Reels & Social Media Gallery Hub.
 * Clean URLs: /creatives and /{ru,it,pl,de,fr,ar,zh}/creatives (+ /media-gallery 301 alias).
 * Content is driven by data/hadeer_creatives.php (curated by Hadeer — `hadeer-creative-director`).
 * Social embeds are click-to-load facades: no third-party request happens until the visitor opts in.
 */
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
require_once ROOT_DIR . '/includes/components.php';
require ROOT_DIR . '/includes/promo_banners.php';

$catalog = require ROOT_DIR . '/data/catalog.php';
$flat    = catalog_all_items($catalog);
$hc      = sc_hadeer_creatives();

/** Plain-text localized value from an 8-language map (manifest Arabic strings may carry <bdi> wrappers). */
$cgLoc = static fn (mixed $v): string => trim(html_entity_decode(strip_tags(loc($v)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
$cgExists = static fn (string $rel): bool => $rel !== '' && is_file(ROOT_DIR . '/assets/' . ltrim($rel, '/'));
$cgReviewChip = sc_sync_live_review_text('4.9★ · 3,270+');

/* ---------- Reels ---------- */
$reels = [];
foreach (($hc['reels'] ?? []) as $r) {
    if (!is_array($r) || !$cgExists((string) ($r['src'] ?? ''))) {
        continue;
    }
    $r['_title']   = $cgLoc($r['title'] ?? '');
    $r['_caption'] = $cgLoc($r['caption'] ?? '');
    $r['_poster']  = $cgExists((string) ($r['poster'] ?? '')) ? (string) $r['poster'] : '';
    $r['_href']    = page_link((string) ($r['cta_route'] ?? '/prices'));
    $reels[] = $r;
}
usort($reels, static fn (array $a, array $b): int => (($a['aspect'] ?? '') === '16:9') <=> (($b['aspect'] ?? '') === '16:9'));

/* ---------- Gallery items (posters, banners, underwater) ---------- */
$cgItems = [];
foreach (($hc['posters'] ?? []) as $p) {
    if (!is_array($p) || !$cgExists((string) ($p['img'] ?? ''))) {
        continue;
    }
    $cgItems[] = [
        'cat' => 'posters', 'img' => (string) $p['img'], 'w' => (int) ($p['width'] ?? 1080), 'h' => (int) ($p['height'] ?? 1350),
        'title' => $cgLoc($p['title'] ?? ''), 'caption' => $cgLoc($p['caption'] ?? ''),
        'href' => page_link((string) ($p['cta_route'] ?? '/prices')),
    ];
}
foreach (($hc['banners'] ?? []) as $placement => $set) {
    foreach ((array) $set as $theme => $b) {
        if (!is_array($b) || !$cgExists((string) ($b['img'] ?? ''))) {
            continue;
        }
        $prefix = (string) ($b['i18n_prefix'] ?? '');
        $title  = ($prefix !== '' && t($prefix . '_title') !== $prefix . '_title') ? t($prefix . '_title') : t('banner_' . $theme . '_title');
        $desc   = ($prefix !== '' && t($prefix . '_desc') !== $prefix . '_desc') ? t($prefix . '_desc') : t('banner_' . $theme . '_desc');
        if ($title === 'banner_' . $theme . '_title') {
            $title = (string) ($b['wa_topic'] ?? SITE_NAME);
        }
        $cgItems[] = [
            'cat' => 'banners', 'img' => (string) $b['img'], 'w' => (int) ($b['width'] ?? 1200), 'h' => (int) ($b['height'] ?? 675),
            'title' => $title, 'caption' => $desc === 'banner_' . $theme . '_desc' ? '' : $desc,
            'href' => page_link((string) ($b['cta_route'] ?? '/prices')),
        ];
    }
}
$seenPhotos = [];
foreach (($hc['item_photos'] ?? []) as $sku => $ph) {
    if (!is_array($ph)) {
        continue;
    }
    $linked = $flat[$sku] ?? null;
    $paths  = array_merge(['images/' . ltrim((string) ($ph['primary_img'] ?? ''), '/')], array_map('strval', (array) ($ph['gallery_imgs'] ?? [])));
    foreach ($paths as $rel) {
        if (isset($seenPhotos[$rel]) || !$cgExists($rel)) {
            continue;
        }
        $seenPhotos[$rel] = true;
        $cgItems[] = [
            'cat' => 'underwater', 'img' => $rel, 'w' => (int) ($ph['width'] ?? 960), 'h' => (int) ($ph['height'] ?? 720),
            'title' => $linked ? item_name($linked) : SITE_NAME,
            'caption' => $linked ? (t('cg_book_this') . ' · ' . money($linked['price'])) : '',
            'href' => $linked ? item_url($linked) : page_link('/prices'),
        ];
    }
}

/* ---------- Social platforms ---------- */
$ytChannelId = (string) sc_env('SOCIAL_YOUTUBE_CHANNEL_ID', 'UCyUCbOAhT6b0u4ear7HuW-Q');
$ytEmbed = preg_match('/^UC[A-Za-z0-9_-]{22}$/', $ytChannelId)
    ? 'https://www.youtube-nocookie.com/embed/videoseries?list=UU' . substr($ytChannelId, 2)
    : '';
$showreel = null;
foreach ($reels as $r) {
    if (($r['aspect'] ?? '') === '16:9') {
        $showreel = $r;
        break;
    }
}
$social = [
    'instagram' => [
        'label' => 'Instagram', 'handle' => '@seacollege.diveclub',
        'url' => (string) (SOCIAL['instagram'] ?? 'https://www.instagram.com/seacollege.diveclub/'),
        'embed' => 'https://www.instagram.com/seacollege.diveclub/embed', 'h' => 620, 'cta' => t('cg_follow'),
    ],
    'facebook' => [
        'label' => 'Facebook', 'handle' => '/seacollegediveclub',
        'url' => (string) (SOCIAL['facebook'] ?? 'https://www.facebook.com/seacollegediveclub'),
        'embed' => 'https://www.facebook.com/plugins/page.php?href=' . rawurlencode('https://www.facebook.com/seacollegediveclub')
            . '&tabs=timeline&width=500&height=620&small_header=false&adapt_container_width=true&hide_cover=false&show_facepile=true'
            . '&locale=' . rawurlencode((string) (['ar' => 'ar_AR', 'ru' => 'ru_RU', 'it' => 'it_IT', 'pl' => 'pl_PL', 'de' => 'de_DE', 'fr' => 'fr_FR', 'zh' => 'zh_CN'][LANG] ?? 'en_US')),
        'h' => 620, 'cta' => t('cg_follow'),
    ],
    'youtube' => [
        'label' => 'YouTube', 'handle' => '@seacollege.diveclub',
        'url' => (string) (SOCIAL['youtube'] ?? 'https://www.youtube.com/@seacollege.diveclub'),
        'embed' => $ytEmbed, 'h' => 340, 'cta' => t('cg_subscribe'),
    ],
    'tiktok' => [
        'label' => 'TikTok', 'handle' => '@seacollegediveclub',
        'url' => (string) (SOCIAL['tiktok'] ?? 'https://www.tiktok.com/@seacollegediveclub'),
        'embed' => '', 'h' => 0, 'cta' => t('cg_follow'),
    ],
];

/* ---------- Page meta & schema ---------- */
$page['id']             = 'creatives';
$page['nav_active']     = 'gallery';
$page['canonical_path'] = '/creatives';
$page['title']          = t('cg_meta_title');
$page['description']    = t('cg_meta_desc');
$heroImg = (string) ($hc['banners']['top']['brand']['img'] ?? 'images/fleet/sea-college-oceano-yacht-01-exterior-nov2026.jpg');
$page['image']          = url('assets/' . $heroImg);
$page['speakable']      = ['#creatives-hero h1', '#creatives-hero .hero__sub'];
$page['breadcrumbs']    = [
    [t('breadcrumb_home'), '/'],
    [t('nav_gallery'), '/gallery'],
    [t('cg_nav'), '/creatives'],
];
$videoSchema = [];
foreach ($reels as $r) {
    $videoSchema[] = [
        '@type'        => 'VideoObject',
        'name'         => $r['_title'],
        'description'  => $r['_caption'] !== '' ? $r['_caption'] : $r['_title'],
        'thumbnailUrl' => [url('assets/' . ($r['_poster'] !== '' ? $r['_poster'] : $heroImg))],
        'contentUrl'   => url('assets/' . $r['src']),
        'uploadDate'   => (string) ($r['upload_date'] ?? '2026-12-08T10:00:00+02:00'),
        'duration'     => (string) ($r['duration_iso'] ?? 'PT30S'),
        'publisher'    => ['@id' => SITE_URL . '/#organization'],
    ];
}
$imageSchema = [];
foreach (array_slice($cgItems, 0, 30) as $it) {
    $imageSchema[] = ['@type' => 'ImageObject', 'contentUrl' => url('assets/' . $it['img']), 'name' => $it['title'], 'width' => $it['w'], 'height' => $it['h']];
}
$page['schema'][] = [
    '@type'       => 'CollectionPage',
    'name'        => t('cg_hero_title'),
    'description' => t('cg_meta_desc'),
    'about'       => ['@id' => SITE_URL . '/#organization'],
    'hasPart'     => [
        ['@type' => 'ImageGallery', 'name' => t('cg_gallery_title'), 'associatedMedia' => $imageSchema],
        ...$videoSchema,
    ],
    'sameAs'      => array_values(array_map(static fn (array $s): string => $s['url'], $social)),
];

$filters = ['all' => t('cg_filter_all'), 'reels' => t('cg_filter_reels'), 'posters' => t('cg_filter_posters'), 'banners' => t('cg_filter_banners'), 'underwater' => t('cg_filter_underwater')];

require ROOT_DIR . '/includes/header.php';
?>
<section class="page-hero cg-hero" id="creatives-hero">
  <div class="container">
    <?= breadcrumbs_html($page['breadcrumbs'], true) ?>
    <p class="eyebrow">✦ <?= te('cg_hero_badge') ?></p>
    <h1 dir="auto"><?= te('cg_hero_title') ?></h1>
    <p class="hero__sub" dir="auto"><?= te('cg_hero_sub') ?></p>
    <div class="cg-hero__chips">
      <span class="cg-chip">🏅 PADI 5★</span>
      <span class="cg-chip"><bdi dir="ltr"><?= e($cgReviewChip) ?></bdi> Google</span>
      <span class="cg-chip">🎬 <bdi dir="ltr"><?= count($reels) ?></bdi> <?= te('cg_filter_reels') ?></span>
      <span class="cg-chip">🖼️ <bdi dir="ltr"><?= count($cgItems) ?></bdi> <?= te('cg_jump_gallery') ?></span>
    </div>
    <nav class="chips" aria-label="<?= te('services_jump') ?>">
      <a class="chip" href="#reels-wall">🎬 <?= te('cg_jump_reels') ?></a>
      <a class="chip" href="#creatives-gallery">🖼️ <?= te('cg_jump_gallery') ?></a>
      <a class="chip" href="#social-hub">📲 <?= te('cg_jump_social') ?></a>
      <a class="chip" href="<?= e(page_link('/gallery')) ?>">📸 <?= te('nav_gallery') ?></a>
    </nav>
  </div>
</section>

<?php if ($reels): ?>
<section class="section cg-reels" id="reels-wall" data-reels-wall>
  <div class="container">
    <header class="section__head">
      <h2 dir="auto"><?= te('cg_reels_title') ?></h2>
      <p dir="auto"><?= te('cg_reels_sub') ?></p>
    </header>
    <div class="cg-reels__grid">
      <?php foreach ($reels as $i => $r):
          $isWide = ($r['aspect'] ?? '9:16') === '16:9';
      ?>
      <article class="cg-reel<?= $isWide ? ' cg-reel--wide' : '' ?>" data-cg-reel>
        <div class="cg-reel__frame">
          <video class="cg-reel__video" controls playsinline preload="metadata"
                 <?= $r['_poster'] !== '' ? 'poster="' . e(asset($r['_poster'])) . '"' : '' ?>
                 width="<?= (int) ($r['width'] ?? 1080) ?>" height="<?= (int) ($r['height'] ?? 1920) ?>"
                 aria-label="<?= e($r['_title']) ?>">
            <source src="<?= e(asset((string) $r['src'])) ?>" type="video/mp4">
          </video>
          <span class="cg-reel__dur" aria-hidden="true"><bdi dir="ltr">▶ <?= e(gmdate('i:s', (int) ($r['duration_sec'] ?? 0))) ?></bdi></span>
        </div>
        <div class="cg-reel__body">
          <h3 dir="auto"><?= e($r['_title']) ?></h3>
          <?php if ($r['_caption'] !== ''): ?><p dir="auto"><?= e($r['_caption']) ?></p><?php endif; ?>
          <div class="cg-reel__actions">
            <a class="btn btn--primary btn--sm" href="<?= e($r['_href']) ?>" data-track="cta_click" data-placement="creatives_reel_<?= (int) $i ?>"><?= te('cg_book_this') ?> <?= sc_arrow_next() ?></a>
            <a class="btn btn--wa btn--sm" href="<?= e(whatsapp_link($r['_title'], 'creatives_reel_wa')) ?>" target="_blank" rel="noopener" data-track="whatsapp_click" data-placement="creatives_reel_wa">
              <?= brand_icon('whatsapp', 16) ?><span><?= te('ask_whatsapp') ?></span>
            </a>
          </div>
        </div>
      </article>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<?= render_studio_banner_section('middle', 'zero_to_30m_mega', 'creatives_middle_banner') ?>

<section class="section section--tint cg-gallery" id="creatives-gallery" data-creatives-gallery>
  <div class="container">
    <header class="section__head">
      <h2 dir="auto"><?= te('cg_gallery_title') ?></h2>
      <p dir="auto"><?= te('cg_gallery_sub') ?></p>
    </header>
    <div class="cg-filters" role="toolbar" aria-label="<?= te('cg_gallery_title') ?>">
      <?php foreach ($filters as $fKey => $fLabel): ?>
        <button type="button" class="cg-filter<?= $fKey === 'all' ? ' is-active' : '' ?>" data-cg-filter="<?= e($fKey) ?>" aria-pressed="<?= $fKey === 'all' ? 'true' : 'false' ?>"><?= e($fLabel) ?></button>
      <?php endforeach; ?>
    </div>
    <div class="cg-grid">
      <?php foreach ($reels as $i => $r): if ($r['_poster'] === '') { continue; } ?>
      <figure class="cg-item cg-item--reel" data-cg-item data-cg-cat="reels">
        <a class="cg-item__btn" href="#reels-wall" data-cg-jump-reel="<?= (int) $i ?>" aria-label="<?= te('cg_watch') ?>: <?= e($r['_title']) ?>">
          <?= sc_picture($r['_poster'], $r['_title'], (int) ($r['width'] ?? 1080), (int) ($r['height'] ?? 1920), ['sizes' => '(max-width: 599px) 46vw, 220px']) ?>
          <span class="cg-item__play" aria-hidden="true">▶</span>
          <figcaption class="cg-item__cap" dir="auto"><?= e($r['_title']) ?></figcaption>
        </a>
      </figure>
      <?php endforeach; ?>
      <?php foreach ($cgItems as $i => $it): ?>
      <figure class="cg-item cg-item--<?= e($it['cat']) ?>" data-cg-item data-cg-cat="<?= e($it['cat']) ?>">
        <button type="button" class="cg-item__btn" data-cg-open
                data-cg-src="<?= e(asset($it['img'])) ?>"
                data-cg-title="<?= e($it['title']) ?>"
                data-cg-caption="<?= e($it['caption']) ?>"
                data-cg-href="<?= e($it['href']) ?>"
                aria-label="<?= e($it['title']) ?>">
          <?= sc_picture($it['img'], $it['title'] . ' — ' . SITE_NAME, $it['w'], $it['h'], ['sizes' => '(max-width: 599px) 46vw, (max-width: 1023px) 31vw, 260px']) ?>
          <figcaption class="cg-item__cap" dir="auto"><?= e($it['title']) ?></figcaption>
        </button>
      </figure>
      <?php endforeach; ?>
    </div>
  </div>
  <dialog class="cg-lightbox" data-cg-lightbox aria-label="<?= te('cg_gallery_title') ?>">
    <button type="button" class="cg-lightbox__close" data-cg-close aria-label="<?= te('cg_close') ?>">×</button>
    <img class="cg-lightbox__img" src="data:image/gif;base64,R0lGODlhAQABAAAAACw=" alt="" data-cg-lb-img>
    <div class="cg-lightbox__meta">
      <strong dir="auto" data-cg-lb-title></strong>
      <p dir="auto" data-cg-lb-caption></p>
      <a class="btn btn--primary btn--sm" href="#" data-cg-lb-link data-track="cta_click" data-placement="creatives_lightbox"><?= te('cg_book_this') ?> <?= sc_arrow_next() ?></a>
    </div>
  </dialog>
</section>

<section class="section cg-social" id="social-hub" data-social-hub>
  <div class="container">
    <header class="section__head">
      <h2 dir="auto"><?= te('cg_social_title') ?></h2>
      <p dir="auto"><?= te('cg_social_sub') ?></p>
    </header>
    <div class="cg-social__grid">
      <?php foreach ($social as $net => $s): ?>
      <article class="cg-social__panel cg-social__panel--<?= e($net) ?>" data-social-platform="<?= e($net) ?>">
        <header class="cg-social__head">
          <span class="cg-social__icon" aria-hidden="true"><?= brand_icon($net, 22) ?></span>
          <div>
            <strong><?= e($s['label']) ?></strong>
            <small><bdi dir="ltr"><?= e($s['handle']) ?></bdi></small>
          </div>
          <a class="btn btn--primary btn--sm" href="<?= e($s['url']) ?>" target="_blank" rel="noopener" data-track="outbound_link" data-placement="creatives_social_<?= e($net) ?>"><?= e($s['cta']) ?></a>
        </header>
        <?php if ($s['embed'] !== ''): ?>
        <div class="cg-embed" data-cg-embed data-cg-embed-src="<?= e($s['embed']) ?>" data-cg-embed-title="<?= e($s['label'] . ' — ' . SITE_NAME) ?>" style="--cg-embed-h: <?= (int) $s['h'] ?>px">
          <button type="button" class="cg-embed__load" data-cg-embed-load>
            <span class="cg-embed__icon" aria-hidden="true"><?= brand_icon($net, 34) ?></span>
            <span class="cg-embed__cta"><?= te('cg_load_embed') ?></span>
            <small><?= te('cg_embed_note', ['platform' => $s['label']]) ?></small>
          </button>
        </div>
        <?php elseif ($net === 'youtube' && $showreel): ?>
        <div class="cg-social__showreel">
          <video controls playsinline preload="none" <?= $showreel['_poster'] !== '' ? 'poster="' . e(asset($showreel['_poster'])) . '"' : '' ?> width="1920" height="1080" aria-label="<?= e($showreel['_title']) ?>">
            <source src="<?= e(asset((string) $showreel['src'])) ?>" type="video/mp4">
          </video>
        </div>
        <?php else: ?>
        <a class="cg-social__teaser" href="<?= e($s['url']) ?>" target="_blank" rel="noopener" data-track="outbound_link" data-placement="creatives_social_<?= e($net) ?>_teaser">
          <?php foreach (array_slice(array_values(array_filter($cgItems, static fn (array $x): bool => $x['cat'] === 'posters')), 0, 3) as $tp): ?>
            <?= sc_picture($tp['img'], $tp['title'], 1080, 1350, ['sizes' => '120px']) ?>
          <?php endforeach; ?>
        </a>
        <?php endif; ?>
      </article>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="cta-band">
  <div class="container cta-band__inner">
    <div><h2 dir="auto"><?= te('cg_cta_title') ?></h2><p dir="auto"><?= te('cg_cta_sub') ?></p></div>
    <div class="cta-band__btns">
      <a class="btn btn--wa btn--lg" href="<?= e(whatsapp_link(t('cg_nav'), 'creatives_cta')) ?>" target="_blank" rel="noopener" data-track="whatsapp_click" data-placement="creatives_cta"><?php include ROOT_DIR . '/assets/images/icon-whatsapp.svg'; ?><span><?= te('cta_whatsapp') ?></span></a>
      <a class="btn btn--ghost btn--lg" href="<?= e(page_link('/prices')) ?>" data-track="cta_click" data-placement="creatives_prices"><?= te('cta_view_prices') ?></a>
    </div>
  </div>
</section>
<?php require ROOT_DIR . '/includes/footer.php';
