<?php
/**
 * Helpers for loading, localizing, and generating Schema.org structured data
 * for the 8-language Red Sea Diving Guides Hub (`guides.php` & `guide.php`).
 */
declare(strict_types=1);

require_once __DIR__ . '/components.php';
require_once __DIR__ . '/cms_bridge.php';

function guide_path(array|string $g): string
{
    $slug = is_array($g) ? (string) ($g['slug'] ?? '') : $g;
    return '/guides/' . ltrim($slug, '/');
}

function guide_url(array|string $g): string
{
    return page_link(guide_path($g));
}

/**
 * Load all guides from data/guides.php and overlay data/i18n/{lang}/guides.php + CMS overrides
 * into a normalized localized structure for the active LANG.
 *
 * @return array<string, array>
 */
function sc_load_guides(): array
{
    $file = ROOT_DIR . '/data/guides.php';
    if (!is_file($file)) {
        return [];
    }
    $raw = require $file;
    if (isset($raw['guides']) && is_array($raw['guides'])) {
        $raw = $raw['guides'];
    }
    if (!is_array($raw)) {
        return [];
    }
    $raw = sc_cms_apply_guides($raw);

    $ov = [];
    if (LANG !== 'en' && LANG !== 'ar') {
        $ovFile = ROOT_DIR . '/data/i18n/' . LANG . '/guides.php';
        if (is_file($ovFile)) {
            $loaded = require $ovFile;
            $ov = isset($loaded['guides']) && is_array($loaded['guides']) ? $loaded['guides'] : (is_array($loaded) ? $loaded : []);
        }
    }

    $isAdminRaw = defined('SC_CMS_ADMIN_RAW') && SC_CMS_ADMIN_RAW === true;
    $out = [];
    foreach ($raw as $key => $g) {
        if (!is_array($g)) {
            continue;
        }
        if (!$isAdminRaw && !empty($g['hidden'])) {
            continue;
        }
        $slug = (string) ($g['slug'] ?? (is_string($key) ? $key : ''));
        if ($slug === '') {
            continue;
        }
        $en = is_array($g['en'] ?? null) ? $g['en'] : [];
        if (LANG === 'ar') {
            $locBlock = is_array($g['ar'] ?? null) ? $g['ar'] : $en;
        } elseif (LANG === 'en') {
            $locBlock = $en;
        } else {
            $locBlock = is_array($ov[$slug] ?? null) ? $ov[$slug]
                : (is_array($ov[$key] ?? null) ? $ov[$key]
                : (is_array($g[LANG] ?? null) ? $g[LANG] : $en));
        }

        // Apply CMS per-language edits ON TOP OF static data/i18n/{lang}/guides.php
        if (!empty($g['_cms_i18n'][LANG]) && is_array($g['_cms_i18n'][LANG])) {
            foreach ($g['_cms_i18n'][LANG] as $ck => $cv) {
                if ((is_string($cv) && trim($cv) !== '') || (is_array($cv) && $cv !== [])) {
                    $locBlock[$ck] = $cv;
                }
            }
        }

        $imgRaw = ltrim(sc_cms_str($g['img'] ?? 'images/hero.jpg', 'images/hero.jpg'), '/');
        if ($imgRaw === '') {
            $imgRaw = 'images/hero.jpg';
        }
        $imgRel = (str_starts_with($imgRaw, 'images/') || str_starts_with($imgRaw, 'videos/')) ? $imgRaw : ('images/' . $imgRaw);

        $facts = [];
        $rawFacts = $locBlock['key_facts'] ?? ($en['key_facts'] ?? []);
        if (is_array($rawFacts)) {
            foreach ($rawFacts as $f) {
                if (is_array($f)) {
                    $lbl = trim(sc_cms_str($f['label'] ?? ($f[0] ?? '')));
                    $val = sc_sync_live_review_text(trim(sc_cms_str($f['val'] ?? ($f[1] ?? ''))));
                    if ($lbl !== '' && $val !== '') {
                        $facts[] = [$lbl, $val];
                    }
                }
            }
        }

        $sections = [];
        $rawSections = $locBlock['sections'] ?? ($en['sections'] ?? []);
        if (is_array($rawSections)) {
            foreach ($rawSections as $sec) {
                if (!is_array($sec)) {
                    continue;
                }
                $h2 = sc_cms_str($sec['h2'] ?? '');
                $pRaw = $sec['p'] ?? ($sec['paras'] ?? '');
                $paras = is_array($pRaw)
                    ? array_values(array_filter(array_map(static fn(string $s): string => sc_sync_live_review_text($s), sc_cms_str_list($pRaw))))
                    : (trim(sc_cms_str($pRaw)) !== '' ? [sc_sync_live_review_text(trim(sc_cms_str($pRaw)))] : []);
                $bullets = array_values(array_filter(array_map(
                    static fn(string $s): string => sc_sync_live_review_text($s),
                    sc_cms_str_list($sec['bullets'] ?? [])
                )));
                if ($h2 !== '' || $paras || $bullets) {
                    $sections[] = ['h2' => $h2, 'paras' => $paras, 'bullets' => $bullets];
                }
            }
        }

        $faqs = sc_resolve_faqs(is_array($locBlock['faqs'] ?? null) ? $locBlock['faqs'] : (is_array($en['faqs'] ?? null) ? $en['faqs'] : []));

        $title = sc_cms_str($locBlock['title'] ?? ($en['title'] ?? $slug), $slug);
        if ($title === '') {
            $title = $slug;
        }
        $readMin = isset($g['read_min']) && is_numeric($g['read_min']) ? max(1, (int) $g['read_min']) : 5;
        $updatedStr = trim(sc_cms_str($g['updated'] ?? date('Y-m-d'))) ?: date('Y-m-d');
        $badgeStr = sc_cms_str($locBlock['badge'] ?? ($en['badge'] ?? t('nav_guides')), t('nav_guides'));
        $metaTitleStr = sc_cms_str($locBlock['meta_title'] ?? ($en['meta_title'] ?? ($title . ' | ' . SITE_NAME)), $title . ' | ' . SITE_NAME);
        $excerptRaw = sc_cms_str($locBlock['excerpt'] ?? ($en['excerpt'] ?? ''));
        $metaDescRaw = sc_cms_str($locBlock['meta_desc'] ?? ($en['meta_desc'] ?? $excerptRaw), $excerptRaw);
        $aeoRaw = sc_cms_str($locBlock['aeo_answer'] ?? ($en['aeo_answer'] ?? ''));

        $entry = [
            'slug'        => $slug,
            'img'         => $imgRel,
            'read_min'    => $readMin,
            'updated'     => $updatedStr,
            'related_ids' => sc_cms_str_list($g['related_ids'] ?? []),
            'badge'       => $badgeStr,
            'title'       => $title,
            'meta_title'  => $metaTitleStr,
            'meta_desc'   => sc_sync_live_review_text($metaDescRaw),
            'excerpt'     => sc_sync_live_review_text($excerptRaw),
            'aeo_answer'  => sc_sync_live_review_text($aeoRaw),
            'key_facts'   => $facts,
            'sections'    => $sections,
            'faqs'        => $faqs,
        ];
        if ($isAdminRaw) {
            $entry['hidden'] = !empty($g['hidden']);
            $entry['is_custom'] = !empty($g['is_custom']);
        }
        $out[$slug] = $entry;
    }

    return $out;
}

/**
 * Schema.org Article + FAQPage nodes for an individual diving guide page.
 *
 * @return array<int, array>
 */
function schema_guide_article(array $g): array
{
    $orgRef = ['@id' => SITE_URL . '/#organization'];
    $fullUrl = canonical_url();
    $imgUrl = url('assets/' . ltrim($g['img'], '/'));

    $wordText = $g['aeo_answer'] . ' ';
    foreach ($g['sections'] as $s) {
        $wordText .= $s['h2'] . ' ' . implode(' ', $s['paras']) . ' ' . implode(' ', $s['bullets']) . ' ';
    }
    $wordCount = LANG === 'zh'
        ? max(350, (int) preg_match_all('/\p{Han}|[A-Za-z0-9]+/u', $wordText))
        : max(350, count(preg_split('/\s+/u', trim($wordText)) ?: []));

    $aboutMap = [
        'en' => ['Sharm El Sheikh, Red Sea, Egypt', 'Scuba Diving'],
        'ru' => ['Шарм-эль-Шейх, Красное море, Египет', 'Дайвинг и обучение PADI'],
        'it' => ['Sharm El Sheikh, Mar Rosso, Egitto', 'Immersioni e Corsi Sub PADI'],
        'de' => ['Sharm El Sheikh, Rotes Meer, Ägypten', 'Tauchen & PADI Tauchschule'],
        'pl' => ['Sharm El Sheikh (Szarm el-Szejk), Morze Czerwone, Egipt', 'Nurkowanie i Kursy PADI'],
        'fr' => ['Charm el-Cheikh (Sharm El Sheikh), Mer Rouge, Égypte', 'Plongée sous-marine & Cours PADI'],
        'ar' => ['شرم الشيخ، البحر الأحمر، مصر', 'الغوص والغطس ودورات بادي PADI'],
        'zh' => ['埃及红海沙姆沙伊赫', '水肺潜水与 PADI 考证'],
    ];
    $aboutPair = $aboutMap[LANG] ?? $aboutMap['en'];

    $modIso = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $g['updated'])
        ? ($g['updated'] . 'T08:00:00+02:00')
        : (string) $g['updated'];

    $article = [
        '@type'            => 'Article',
        '@id'              => $fullUrl . '#article',
        'headline'         => $g['title'],
        'description'      => $g['meta_desc'] ?: $g['excerpt'],
        'image'            => [$imgUrl],
        'inLanguage'       => LANG,
        'datePublished'    => '2026-01-15T08:00:00+02:00',
        'dateModified'     => $modIso,
        'wordCount'        => $wordCount,
        'author'           => $orgRef,
        'publisher'        => $orgRef,
        'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => $fullUrl],
        'about'            => [
            ['@type' => 'Place', 'name' => $aboutPair[0]],
            ['@type' => 'Thing', 'name' => $aboutPair[1]],
        ],
    ];

    $nodes = [$article];
    if (!empty($g['faqs'])) {
        $nodes[] = schema_faq_pairs($g['faqs']);
    }
    return $nodes;
}
