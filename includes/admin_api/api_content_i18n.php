<?php
/**
 * Sea College Dive Club — Admin CMS API Module: Pages, Promo Banners, Guides,
 * `/faq` Hub, Per-Trip FAQs, PADI Courses Journey & 8-Language Translations (`content.*`).
 */
declare(strict_types=1);

require_once ROOT_DIR . '/includes/components.php';
require_once ROOT_DIR . '/includes/i18n_data.php';
require_once ROOT_DIR . '/includes/promo_banners.php';
require_once ROOT_DIR . '/includes/guides_helpers.php';

/**
 * Clean scalar string while preserving UTF-8 scripts, emojis, and `{placeholder}` tokens.
 * Note: Raw UTF-8 is stored in JSON/SQLite so `te()` / `e()` escapes HTML once on output
 * and `schema.php` encodes `<`/`>` via `JSON_HEX_TAG` in JSON-LD without double-encoding `&amp;`.
 */
function sc_cnt_clean_str(mixed $val, bool $trim = true): string
{
    if (!is_scalar($val) || is_bool($val)) {
        return '';
    }
    $s = str_replace("\0", '', (string) $val);
    return $trim ? trim($s) : $s;
}

/**
 * Sanitize a guide or category slug (`^[a-z0-9][a-z0-9\-]{0,95}$`), stripping `<script>` blocks & HTML tags.
 */
function sc_cnt_sanitize_slug(mixed $raw, string $fallback = ''): string
{
    $src = is_scalar($raw) && !is_bool($raw) ? (string) $raw : '';
    $s = (string) preg_replace('#<script\b[^>]*>.*?</script>#is', '', $src);
    $s = (string) preg_replace('#<style\b[^>]*>.*?</style>#is', '', $s);
    $s = strip_tags($s);
    $s = strtolower((string) preg_replace('/[^a-z0-9]+/i', '-', $s));
    $s = (string) preg_replace('/-+/', '-', $s);
    $s = trim($s, '-');
    if ($s === '' && $fallback !== '') {
        $fb = (string) preg_replace('#<script\b[^>]*>.*?</script>#is', '', $fallback);
        $fb = strip_tags($fb);
        $s = trim((string) preg_replace('/-+/', '-', strtolower((string) preg_replace('/[^a-z0-9]+/i', '-', $fb))), '-');
    }
    return substr($s, 0, 96);
}

/**
 * Sanitize a catalog item ID (`^[a-z0-9_\-]{1,64}$`).
 */
function sc_cnt_sanitize_item_id(mixed $raw): string
{
    if (!is_scalar($raw) || is_bool($raw)) {
        return '';
    }
    $s = (string) preg_replace('#<script\b[^>]*>.*?</script>#is', '', (string) $raw);
    $s = strip_tags($s);
    $s = strtolower((string) preg_replace('/[^a-zA-Z0-9_\-]+/', '-', $s));
    $s = (string) preg_replace('/-+/', '-', $s);
    return substr(trim($s, '-_'), 0, 64);
}

/**
 * Load baseline `lang/{lang}.php` + CMS `translations_{lang}.json` across all 8 languages.
 *
 * @return array{baseline:array<string,array<string,string>>,overrides:array<string,array<string,string>>,effective:array<string,array<string,string>>,keys:list<string>}
 */
function sc_cnt_load_all_translations(): array
{
    static $memo = null;
    if (is_array($memo)) {
        return $memo;
    }

    $langs = sc_cms_supported_langs();
    $enRaw = require ROOT_DIR . '/lang/en.php';
    $enBase = [];
    if (is_array($enRaw)) {
        foreach ($enRaw as $k => $v) {
            if (is_string($k) && $k !== '' && is_scalar($v) && !is_bool($v)) {
                $enBase[$k] = (string) $v;
            }
        }
    }

    $baseline = ['en' => $enBase];
    $overrides = [];
    $effective = [];

    foreach ($langs as $lg) {
        if ($lg !== 'en') {
            $lgFile = ROOT_DIR . '/lang/' . $lg . '.php';
            $lgDict = $enBase;
            if (is_file($lgFile)) {
                $loaded = require $lgFile;
                if (is_array($loaded)) {
                    foreach ($loaded as $k => $v) {
                        if (is_string($k) && $k !== '' && is_scalar($v) && !is_bool($v)) {
                            $lgDict[$k] = (string) $v;
                        }
                    }
                }
            }
            $baseline[$lg] = $lgDict;
        }

        $rawOv = sc_cms_get('translations_' . $lg, []);
        if (isset($rawOv['strings']) && is_array($rawOv['strings'])) {
            $rawOv = $rawOv['strings'];
        }
        $cleanOv = [];
        $eff = $baseline[$lg];
        if (is_array($rawOv)) {
            foreach ($rawOv as $k => $v) {
                if (is_string($k) && $k !== '' && is_scalar($v) && !is_bool($v) && trim((string) $v) !== '') {
                    $cleanOv[$k] = (string) $v;
                    $eff[$k] = (string) $v;
                }
            }
        }
        $overrides[$lg] = $cleanOv;
        $effective[$lg] = $eff;
    }

    $allKeys = array_keys($enBase);
    foreach ($langs as $lg) {
        foreach (array_keys($overrides[$lg]) as $ok) {
            if (!in_array($ok, $allKeys, true)) {
                $allKeys[] = $ok;
            }
        }
    }

    return $memo = [
        'baseline'  => $baseline,
        'overrides' => $overrides,
        'effective' => $effective,
        'keys'      => $allKeys,
    ];
}

/**
 * Curated key schema for Homepage Hero, Trust Bullets, Sections & About Us visual editor.
 *
 * @return list<array<string,mixed>>
 */
function sc_cnt_page_copy_groups(): array
{
    return [
        [
            'id'     => 'home_hero',
            'title'  => 'Homepage Hero, CTAs & Trust Badges (/)',
            'fields' => [
                ['key' => 'hero_eyebrow',     'label' => 'Hero Eyebrow',               'type' => 'text'],
                ['key' => 'hero_title',       'label' => 'Homepage H1 Headline',       'type' => 'text'],
                ['key' => 'hero_sub',         'label' => 'Hero Subtitle / Lead',       'type' => 'textarea'],
                ['key' => 'hero_cta_primary', 'label' => 'Primary WhatsApp CTA',       'type' => 'text'],
                ['key' => 'hero_cta_secondary', 'label' => 'Secondary CTA Label',      'type' => 'text'],
                ['key' => 'quiz_jump_chip',   'label' => 'Hero Quiz Button Label',     'type' => 'text'],
                ['key' => 'calc_jump_chip',   'label' => 'Hero Calculator Button',     'type' => 'text'],
                ['key' => 'trust_1',          'label' => 'Trust Badge #1',             'type' => 'text'],
                ['key' => 'trust_2',          'label' => 'Trust Badge #2',             'type' => 'text'],
                ['key' => 'trust_3',          'label' => 'Trust Badge #3',             'type' => 'text'],
                ['key' => 'trust_4',          'label' => 'Trust Badge #4',             'type' => 'text'],
                ['key' => 'meta_home_title',  'label' => 'Homepage SEO Meta Title',    'type' => 'text'],
                ['key' => 'meta_home_desc',   'label' => 'Homepage SEO Meta Desc',     'type' => 'textarea'],
            ],
        ],
        [
            'id'     => 'home_sections',
            'title'  => 'Homepage Sections & Global CTAs',
            'fields' => [
                ['key' => 'explore_title',    'label' => 'Explore Grid Title',         'type' => 'text'],
                ['key' => 'explore_sub',      'label' => 'Explore Grid Subtitle',      'type' => 'text'],
                ['key' => 'popular_title',    'label' => 'Popular Packages Title',     'type' => 'text'],
                ['key' => 'popular_sub',      'label' => 'Popular Packages Subtitle',  'type' => 'text'],
                ['key' => 'why_title',        'label' => 'Why Sea College Heading',    'type' => 'text'],
                ['key' => 'cta_band_title',   'label' => 'Bottom CTA Band Title',      'type' => 'text'],
                ['key' => 'cta_band_sub',     'label' => 'Bottom CTA Band Subtitle',   'type' => 'textarea'],
                ['key' => 'cta_whatsapp',     'label' => 'Global WhatsApp CTA Button', 'type' => 'text'],
                ['key' => 'cta_book',         'label' => 'Global Book Now Button',     'type' => 'text'],
                ['key' => 'rating_badge',     'label' => 'Rating Badge ({rating}, {count})', 'type' => 'text'],
            ],
        ],
        [
            'id'     => 'about_page',
            'title'  => 'About Us Page (/about)',
            'fields' => [
                ['key' => 'about_title',            'label' => 'About Us H1 Title',          'type' => 'text'],
                ['key' => 'about_lead',             'label' => 'About Us Hero Lead',         'type' => 'textarea'],
                ['key' => 'about_p1',               'label' => 'Story Paragraph 1',          'type' => 'textarea'],
                ['key' => 'about_p2',               'label' => 'Story Paragraph 2 (Base)',   'type' => 'textarea'],
                ['key' => 'about_facilities_title', 'label' => 'Facilities Heading',         'type' => 'text'],
                ['key' => 'fac_1',                  'label' => 'Facility #1',                'type' => 'text'],
                ['key' => 'fac_2',                  'label' => 'Facility #2',                'type' => 'text'],
                ['key' => 'fac_3',                  'label' => 'Facility #3',                'type' => 'text'],
                ['key' => 'fac_4',                  'label' => 'Facility #4',                'type' => 'text'],
                ['key' => 'fac_5',                  'label' => 'Facility #5',                'type' => 'text'],
                ['key' => 'fac_6',                  'label' => 'Facility #6',                'type' => 'text'],
                ['key' => 'fac_7',                  'label' => 'Facility #7',                'type' => 'text'],
                ['key' => 'fac_8',                  'label' => 'Facility #8',                'type' => 'text'],
                ['key' => 'about_team_title',       'label' => 'Team Section Heading',       'type' => 'text'],
                ['key' => 'about_team_text',        'label' => 'Team Section Intro',         'type' => 'textarea'],
                ['key' => 'about_values_title',     'label' => 'Values Heading',             'type' => 'text'],
                ['key' => 'about_cta',              'label' => 'About WhatsApp CTA',         'type' => 'text'],
                ['key' => 'padi_badge',             'label' => 'PADI Resort Badge',          'type' => 'text'],
                ['key' => 'cdws_badge',             'label' => 'CDWS Accredited Badge',      'type' => 'text'],
                ['key' => 'meta_about_title',       'label' => 'About SEO Meta Title',       'type' => 'text'],
                ['key' => 'meta_about_desc',        'label' => 'About SEO Meta Desc',        'type' => 'textarea'],
            ],
        ],
    ];
}

/**
 * Collect 5 promo banner themes (`bundles`, `dives`, `intro`, `boats`, `brand`) + 8-lang `side_perks`.
 *
 * @return array<string,mixed>
 */
function sc_cnt_collect_banners(): array
{
    $langs = sc_cms_supported_langs();
    $tr = sc_cnt_load_all_translations();
    $eff = $tr['effective'];
    $cms = sc_cms_get('banners', []);
    $cmsThemes = is_array($cms['themes'] ?? null) ? $cms['themes'] : $cms;

    $themeDefs = [
        'bundles' => [
            'label' => 'Course Saver Bundles Banner (Home, FAQ, Courses)',
            'href'  => '/padi-course-bundles-sharm-el-sheikh',
            'img'   => 'images/sea-college-dive-club-sharm-el-sheikh-padi-diving-course-students-underwater.jpg',
            'wa'    => 'PADI Course Saver Bundle (Save up to €120)',
            'ext'   => false,
        ],
        'dives' => [
            'label' => 'Certified Dive Packages Banner (/prices, /services, Dive Hubs)',
            'href'  => '/prices#dive-calculator',
            'img'   => 'images/sea-college-dive-club-sharm-el-sheikh-group-boat-dive-red-sea-divers.jpg',
            'wa'    => 'Certified Dive Package (€35/dive)',
            'ext'   => false,
        ],
        'intro' => [
            'label' => 'Beginner Intro Dives Banner (Try Diving Pages)',
            'href'  => '/tours/quick-discover-scuba-diving-house-reef',
            'img'   => 'images/sea-college-dive-club-sharm-el-sheikh-discover-scuba-diving-intro-dive-red-sea.jpg',
            'wa'    => 'Beginner Discover Scuba Diving',
            'ext'   => false,
        ],
        'boats' => [
            'label' => 'Private Boats & Snorkeling Banner (Boats & Charter Pages)',
            'href'  => '/snorkeling-and-boats-sharm-el-sheikh',
            'img'   => 'images/sea-college-dive-club-sharm-el-sheikh-oceano-private-yacht-nov2026.jpg',
            'wa'    => 'Private Boat / Snorkeling Trip',
            'ext'   => false,
        ],
        'brand' => [
            'label' => 'Direct Brand Trust Banner (/about, /contact)',
            'href'  => 'https://wa.me/' . preg_replace('/\D/', '', defined('WHATSAPP_NUMBER') ? WHATSAPP_NUMBER : (defined('LARA_WHATSAPP_NUMBER') ? LARA_WHATSAPP_NUMBER : '201033991525')),
            'img'   => 'images/center/sea-college-dive-club-center-02-frontage-signboard-nov2026.jpg',
            'wa'    => 'Direct Booking Inquiry',
            'ext'   => true,
        ],
    ];

    $themesOut = [];
    foreach ($themeDefs as $tKey => $def) {
        $tOv = is_array($cmsThemes[$tKey] ?? null) ? $cmsThemes[$tKey] : [];
        $ovI18n = is_array($tOv['i18n'] ?? null) ? $tOv['i18n'] : [];

        $i18nMap = [];
        foreach ($langs as $lg) {
            $lgOv = is_array($ovI18n[$lg] ?? null) ? $ovI18n[$lg] : [];
            $i18nMap[$lg] = [];
            foreach (['badge', 'title', 'desc', 'cta'] as $f) {
                $trKey = "banner_{$tKey}_{$f}";
                $val = $lgOv[$f]
                    ?? (is_array($tOv[$f] ?? null) ? ($tOv[$f][$lg] ?? null) : null)
                    ?? ($eff[$lg][$trKey] ?? ($eff['en'][$trKey] ?? ''));
                $i18nMap[$lg][$f] = sc_cms_str($val);
            }
        }

        $imgRel = !empty($tOv['img']) && is_string($tOv['img'])
            ? sc_cms_norm_asset_rel($tOv['img'])
            : $def['img'];

        $themesOut[$tKey] = [
            'theme'   => $tKey,
            'label'   => $def['label'],
            'enabled' => array_key_exists('enabled', $tOv) ? (bool) $tOv['enabled'] : true,
            'href'    => !empty($tOv['href']) && is_string($tOv['href']) ? trim($tOv['href']) : $def['href'],
            'img'     => $imgRel,
            'img_url' => '/assets/' . ltrim($imgRel, '/'),
            'wa'      => !empty($tOv['wa']) && is_string($tOv['wa']) ? trim($tOv['wa']) : $def['wa'],
            'ext'     => array_key_exists('ext', $tOv) ? !empty($tOv['ext']) : $def['ext'],
            'i18n'    => $i18nMap,
        ];
    }

    $sidePerks = [];
    $cmsPerks = is_array($cms['side_perks'] ?? null) ? $cms['side_perks'] : [];
    foreach ($langs as $lg) {
        if (isset($cmsPerks[$lg]) && is_array($cmsPerks[$lg]) && sc_cms_str_list($cmsPerks[$lg]) !== []) {
            $sidePerks[$lg] = sc_cms_str_list($cmsPerks[$lg]);
        } else {
            $sidePerks[$lg] = [
                sc_cms_str($eff[$lg]['side_promo_1'] ?? ($eff['en']['side_promo_1'] ?? '')),
                sc_cms_str($eff[$lg]['side_promo_2'] ?? ($eff['en']['side_promo_2'] ?? '')),
                sc_cms_str($eff[$lg]['side_promo_3'] ?? ($eff['en']['side_promo_3'] ?? '')),
            ];
        }
    }

    return [
        'global_enabled' => array_key_exists('enabled', $cms) ? ($cms['enabled'] !== false) : true,
        'themes'         => $themesOut,
        'side_perks'     => $sidePerks,
    ];
}

/**
 * Collect all Red Sea Guides (including `hidden: true`) across all 8 languages.
 *
 * @return list<array<string,mixed>>
 */
function sc_cnt_collect_guides(): array
{
    $langs = sc_cms_supported_langs();
    $rawGuides = is_file(ROOT_DIR . '/data/guides.php') ? (require ROOT_DIR . '/data/guides.php') : [];
    if (isset($rawGuides['guides']) && is_array($rawGuides['guides'])) {
        $rawGuides = $rawGuides['guides'];
    }
    if (!is_array($rawGuides)) {
        $rawGuides = [];
    }

    // Load static i18n guide files (`de, it, fr, pl, ru, zh`)
    $staticOv = [];
    foreach (['de', 'it', 'fr', 'pl', 'ru', 'zh'] as $lg) {
        $f = ROOT_DIR . '/data/i18n/' . $lg . '/guides.php';
        if (is_file($f)) {
            $loaded = require $f;
            $staticOv[$lg] = isset($loaded['guides']) && is_array($loaded['guides'])
                ? $loaded['guides']
                : (is_array($loaded) ? $loaded : []);
        }
    }

    $out = [];
    $idx = 0;
    foreach ($rawGuides as $key => $g) {
        if (!is_array($g)) {
            continue;
        }
        $slug = sc_cms_str($g['slug'] ?? (is_string($key) ? $key : ''));
        if ($slug === '') {
            continue;
        }
        $imgRel = sc_cms_norm_asset_rel(sc_cms_str($g['img'] ?? 'images/hero.jpg', 'images/hero.jpg')) ?: 'images/hero.jpg';
        $cmsI18n = is_array($g['_cms_i18n'] ?? null) ? $g['_cms_i18n'] : [];

        $i18nOut = [];
        foreach ($langs as $lg) {
            if ($lg === 'en' || $lg === 'ar') {
                $src = is_array($g[$lg] ?? null) ? $g[$lg] : [];
            } else {
                $src = is_array($staticOv[$lg][$slug] ?? null)
                    ? $staticOv[$lg][$slug]
                    : (is_array($g[$lg] ?? null) ? $g[$lg] : []);
            }
            if (isset($cmsI18n[$lg]) && is_array($cmsI18n[$lg])) {
                foreach ($cmsI18n[$lg] as $ck => $cv) {
                    if ((is_string($cv) && trim($cv) !== '') || (is_array($cv) && $cv !== [])) {
                        $src[$ck] = $cv;
                    }
                }
            }

            $facts = [];
            foreach (($src['key_facts'] ?? []) as $kf) {
                if (is_array($kf)) {
                    $kl = sc_cms_str($kf['label'] ?? ($kf[0] ?? ''));
                    $kv = sc_cms_str($kf['val'] ?? ($kf[1] ?? ''));
                    if ($kl !== '' && $kv !== '') {
                        $facts[] = [$kl, $kv];
                    }
                }
            }

            $secs = [];
            foreach (($src['sections'] ?? []) as $sec) {
                if (!is_array($sec)) {
                    continue;
                }
                $h2 = sc_cms_str($sec['h2'] ?? '');
                $pRaw = $sec['p'] ?? ($sec['paras'] ?? []);
                $paras = is_array($pRaw) ? sc_cms_str_list($pRaw) : (trim(sc_cms_str($pRaw)) !== '' ? [trim(sc_cms_str($pRaw))] : []);
                $bullets = sc_cms_str_list($sec['bullets'] ?? []);
                if ($h2 !== '' || $paras !== [] || $bullets !== []) {
                    $secs[] = ['h2' => $h2, 'p' => $paras, 'bullets' => $bullets];
                }
            }

            $faqs = [];
            foreach (($src['faqs'] ?? []) as $fq) {
                if (is_array($fq)) {
                    $q = sc_cms_str($fq['q'] ?? ($fq[0] ?? ''));
                    $a = sc_cms_str($fq['a'] ?? ($fq[1] ?? ''));
                    if ($q !== '' && $a !== '') {
                        $faqs[] = ['q' => $q, 'a' => $a];
                    }
                }
            }

            $i18nOut[$lg] = [
                'badge'      => sc_cms_str($src['badge'] ?? ''),
                'title'      => sc_cms_str($src['title'] ?? ''),
                'meta_title' => sc_cms_str($src['meta_title'] ?? ''),
                'meta_desc'  => sc_cms_str($src['meta_desc'] ?? ''),
                'excerpt'    => sc_cms_str($src['excerpt'] ?? ''),
                'aeo_answer' => sc_cms_str($src['aeo_answer'] ?? ''),
                'key_facts'  => $facts,
                'sections'   => $secs,
                'faqs'       => $faqs,
            ];
        }

        $out[] = [
            'slug'        => $slug,
            'hidden'      => !empty($g['hidden']),
            'is_custom'   => !empty($g['is_custom']),
            'sort_order'  => isset($g['sort_order']) ? (int) $g['sort_order'] : $idx,
            'img'         => $imgRel,
            'img_url'     => '/assets/' . ltrim($imgRel, '/'),
            'read_min'    => isset($g['read_min']) && is_numeric($g['read_min']) ? max(1, (int) $g['read_min']) : 5,
            'updated'     => sc_cms_str($g['updated'] ?? gmdate('Y-m-d'), gmdate('Y-m-d')),
            'related_ids' => sc_cms_str_list($g['related_ids'] ?? []),
            'i18n'        => $i18nOut,
        ];
        $idx++;
    }

    return $out;
}

/**
 * Collect standalone `/faq` Hub categories & 8-language Q&A items.
 *
 * @return array<string,mixed>
 */
function sc_cnt_collect_faq_hub(): array
{
    $raw = is_file(ROOT_DIR . '/data/faq_hub_i18n.php') ? (require ROOT_DIR . '/data/faq_hub_i18n.php') : ['categories' => []];
    if (!is_array($raw)) {
        $raw = ['categories' => []];
    }
    $hub = sc_cms_apply_faq_hub($raw);
    return [
        'faq_hub'    => $hub,
        'categories' => $hub['categories'] ?? [],
    ];
}

/**
 * Collect 8-language PADI 6-Step Courses Journey copy (`data/courses_journey_i18n.php`).
 *
 * @return array<string,mixed>
 */
function sc_cnt_collect_courses_journey(): array
{
    $journey = is_file(ROOT_DIR . '/data/courses_journey_i18n.php') ? (require ROOT_DIR . '/data/courses_journey_i18n.php') : [];
    if (!is_array($journey)) {
        $journey = [];
    }
    $enKeys = isset($journey['en']) && is_array($journey['en']) ? array_keys($journey['en']) : [];
    $cms = sc_cms_get('courses_journey', []);
    return [
        'i18n'      => $journey,
        'keys'      => $enKeys,
        'overrides' => is_array($cms['i18n'] ?? null) ? $cms['i18n'] : $cms,
    ];
}

/**
 * Collect lightweight catalog item list for Per-Trip FAQ & Guide Related-Items pickers.
 *
 * @return list<array<string,mixed>>
 */
function sc_cnt_catalog_summary_list(): array
{
    $catalog = require ROOT_DIR . '/data/catalog.php';
    $out = [];
    foreach ($catalog as $catKey => $cat) {
        foreach (($cat['groups'] ?? []) as $grp) {
            foreach (($grp['items'] ?? []) as $it) {
                $id = sc_cms_str($it['id'] ?? '');
                if ($id === '') {
                    continue;
                }
                $out[] = [
                    'id'       => $id,
                    'name'     => sc_cms_str($it['name'] ?? $id),
                    'category' => $catKey,
                    'slug'     => sc_cms_str($it['slug'] ?? ''),
                    'price'    => $it['price'] ?? null,
                    'hidden'   => !empty($it['hidden']),
                ];
            }
        }
    }
    return $out;
}

/* =========================================================================
 * Helper Writers for `content.*` POST Sub-Actions
 * ======================================================================= */

/**
 * Persist UI / Hero / About translation strings to `translations_{lang}` namespace(s).
 *
 * @param array<string,mixed> $payload
 * @return array<string,mixed>
 */
function sc_cnt_handle_save_translations(array $payload): array
{
    $langs = sc_cms_supported_langs();
    $updatesByLang = [];

    if (isset($payload['by_lang']) && is_array($payload['by_lang'])) {
        foreach ($payload['by_lang'] as $lg => $map) {
            if (is_string($lg) && in_array($lg, $langs, true) && is_array($map)) {
                $updatesByLang[$lg] = $map;
            }
        }
    }

    $singleLang = isset($payload['lang']) && is_string($payload['lang']) ? strtolower(trim($payload['lang'])) : '';
    if ($singleLang !== '' && in_array($singleLang, $langs, true)) {
        $mapCandidate = $payload['strings'] ?? ($payload['translations'] ?? ($payload['entries'] ?? null));
        if (is_array($mapCandidate)) {
            $updatesByLang[$singleLang] = array_replace($updatesByLang[$singleLang] ?? [], $mapCandidate);
        }
        if (isset($payload['key']) && is_string($payload['key']) && trim($payload['key']) !== '' && array_key_exists('value', $payload)) {
            $updatesByLang[$singleLang][trim($payload['key'])] = $payload['value'];
        }
    }

    if ($updatesByLang === []) {
        sc_admin_error('Missing valid language (`en,ru,it,pl,de,fr,ar,zh`) or string mapping.', 400);
    }

    $savedLangs = [];
    foreach ($updatesByLang as $lg => $kvMap) {
        $existing = sc_cms_get('translations_' . $lg, []);
        if (isset($existing['strings']) && is_array($existing['strings'])) {
            $existing = $existing['strings'];
        }
        if (!is_array($existing)) {
            $existing = [];
        }

        $touched = 0;
        foreach ($kvMap as $rawKey => $rawVal) {
            if (!is_string($rawKey)) {
                continue;
            }
            $cleanKey = (string) preg_replace('/[^a-zA-Z0-9_.\-]/', '', trim($rawKey));
            if ($cleanKey === '') {
                continue;
            }
            if ($rawVal === null) {
                unset($existing[$cleanKey]);
                $touched++;
                continue;
            }
            if (!is_scalar($rawVal) || is_bool($rawVal)) {
                continue;
            }
            $valStr = sc_cnt_clean_str($rawVal, true);
            if ($valStr === '') {
                unset($existing[$cleanKey]);
            } else {
                $existing[$cleanKey] = $valStr;
            }
            $touched++;
        }

        if (!sc_cms_save('translations_' . $lg, $existing, "Updated {$touched} UI string(s) in '{$lg}'")) {
            sc_admin_error("Failed to save translations_{$lg}.", 500);
        }
        $savedLangs[] = $lg;
    }

    return [
        'saved_langs' => $savedLangs,
    ];
}

/**
 * Persist Promo Banner theme(s) & optional `side_perks` / `global_enabled` to `banners` namespace.
 *
 * @param array<string,mixed> $payload
 * @return array<string,mixed>
 */
function sc_cnt_handle_save_banners(array $payload): array
{
    $validThemes = ['bundles', 'dives', 'intro', 'boats', 'brand'];
    $langs = sc_cms_supported_langs();

    $cms = sc_cms_get('banners', []);
    if (!isset($cms['themes']) || !is_array($cms['themes'])) {
        $legacyThemes = [];
        foreach ($validThemes as $vt) {
            if (isset($cms[$vt]) && is_array($cms[$vt])) {
                $legacyThemes[$vt] = $cms[$vt];
            }
        }
        $cms = [
            'themes'     => $legacyThemes,
            'side_perks' => is_array($cms['side_perks'] ?? null) ? $cms['side_perks'] : [],
        ];
        if (array_key_exists('enabled', $cms)) {
            $cms['enabled'] = (bool) $cms['enabled'];
        }
    }

    // Only update global master switch when explicitly passed as `global_enabled`
    if (array_key_exists('global_enabled', $payload)) {
        $cms['enabled'] = !empty($payload['global_enabled']);
    }

    if (isset($payload['side_perks']) && is_array($payload['side_perks'])) {
        if (!isset($cms['side_perks']) || !is_array($cms['side_perks'])) {
            $cms['side_perks'] = [];
        }
        foreach ($langs as $lg) {
            if (isset($payload['side_perks'][$lg]) && is_array($payload['side_perks'][$lg])) {
                $perks = [];
                foreach ($payload['side_perks'][$lg] as $pk) {
                    $cp = sc_cnt_clean_str($pk);
                    if ($cp !== '') {
                        $perks[] = $cp;
                    }
                }
                if ($perks !== []) {
                    $cms['side_perks'][$lg] = $perks;
                } else {
                    unset($cms['side_perks'][$lg]);
                }
            }
        }
    }

    $incomingThemes = [];
    if (isset($payload['themes']) && is_array($payload['themes'])) {
        foreach ($payload['themes'] as $tk => $tv) {
            if (is_string($tk) && in_array($tk, $validThemes, true) && is_array($tv)) {
                $incomingThemes[$tk] = $tv;
            }
        }
    } elseif (isset($payload['banners']) && is_array($payload['banners'])) {
        foreach ($payload['banners'] as $tk => $tv) {
            if (is_string($tk) && in_array($tk, $validThemes, true) && is_array($tv)) {
                $incomingThemes[$tk] = $tv;
            }
        }
    }

    $singleTheme = sc_cnt_clean_str($payload['theme'] ?? ($payload['banner_id'] ?? ($payload['id'] ?? '')));
    if ($singleTheme !== '' && in_array($singleTheme, $validThemes, true)) {
        $singleData = is_array($payload['banner'] ?? null) ? array_merge($payload, $payload['banner']) : $payload;
        $incomingThemes[$singleTheme] = array_replace($incomingThemes[$singleTheme] ?? [], $singleData);
    }

    if ($incomingThemes === [] && !array_key_exists('global_enabled', $payload) && !isset($payload['side_perks'])) {
        sc_admin_error('Missing valid promo banner theme (`bundles`, `dives`, `intro`, `boats`, `brand`).', 400);
    }

    foreach ($incomingThemes as $tk => $tIn) {
        $curT = is_array($cms['themes'][$tk] ?? null) ? $cms['themes'][$tk] : [];
        if (array_key_exists('enabled', $tIn)) {
            $curT['enabled'] = !empty($tIn['enabled']);
        }
        if (isset($tIn['href']) && is_string($tIn['href']) && trim($tIn['href']) !== '') {
            $hrefClean = sc_cnt_clean_str($tIn['href']);
            // Block javascript: / data: URI injection
            if (preg_match('/^\s*(?:javascript|vbscript|data):/i', $hrefClean)) {
                sc_admin_error('Unsafe URL scheme in banner href.', 400);
            }
            $curT['href'] = $hrefClean;
        }
        if (isset($tIn['img']) && is_string($tIn['img']) && trim($tIn['img']) !== '') {
            $normImg = sc_cms_norm_asset_rel($tIn['img']);
            if ($normImg !== '') {
                $curT['img'] = $normImg;
            }
        }
        if (isset($tIn['wa']) && is_string($tIn['wa'])) {
            $curT['wa'] = sc_cnt_clean_str($tIn['wa']);
        }
        if (array_key_exists('ext', $tIn)) {
            $curT['ext'] = !empty($tIn['ext']);
        }

        $curI18n = is_array($curT['i18n'] ?? null) ? $curT['i18n'] : [];
        if (isset($tIn['i18n']) && is_array($tIn['i18n'])) {
            foreach ($langs as $lg) {
                if (!isset($tIn['i18n'][$lg]) || !is_array($tIn['i18n'][$lg])) {
                    continue;
                }
                foreach (['badge', 'title', 'desc', 'cta'] as $bf) {
                    if (array_key_exists($bf, $tIn['i18n'][$lg])) {
                        $v = sc_cnt_clean_str($tIn['i18n'][$lg][$bf]);
                        if ($v !== '') {
                            $curI18n[$lg][$bf] = $v;
                        } else {
                            unset($curI18n[$lg][$bf]);
                        }
                    }
                }
            }
        }
        foreach (['badge', 'title', 'desc', 'cta'] as $bf) {
            if (isset($tIn[$bf])) {
                if (is_array($tIn[$bf])) {
                    foreach ($langs as $lg) {
                        if (array_key_exists($lg, $tIn[$bf])) {
                            $v = sc_cnt_clean_str($tIn[$bf][$lg]);
                            if ($v !== '') {
                                $curI18n[$lg][$bf] = $v;
                            } else {
                                unset($curI18n[$lg][$bf]);
                            }
                        }
                    }
                } elseif (is_scalar($tIn[$bf]) && !is_bool($tIn[$bf])) {
                    $v = sc_cnt_clean_str($tIn[$bf]);
                    if ($v !== '') {
                        $curI18n['en'][$bf] = $v;
                    }
                }
            }
        }
        $curT['i18n'] = $curI18n;
        $cms['themes'][$tk] = $curT;
    }

    $summaryThemes = $incomingThemes !== [] ? implode(', ', array_keys($incomingThemes)) : 'side_perks';
    if (!sc_cms_save('banners', $cms, "Updated promo banner(s): {$summaryThemes}")) {
        sc_admin_error('Failed to persist banners snapshot.', 500);
    }

    return sc_cnt_collect_banners();
}

/**
 * Persist a Red Sea Guide article across 8 languages (with clean English fallback when non-EN fields are blank).
 *
 * @param array<string,mixed> $payload
 * @return array<string,mixed>
 */
function sc_cnt_handle_save_guide(array $payload): array
{
    $langs = sc_cms_supported_langs();
    $in = is_array($payload['guide'] ?? null) ? array_merge($payload, $payload['guide']) : $payload;

    $rawSlug = $in['slug'] ?? ($in['id'] ?? '');
    $enTitleCand = sc_cnt_clean_str($in['i18n']['en']['title'] ?? ($in['en']['title'] ?? ($in['title'] ?? '')));
    $slug = sc_cnt_sanitize_slug($rawSlug, $enTitleCand);
    if ($slug === '') {
        sc_admin_error('A valid guide URL slug or English title is required.', 400);
    }

    $cms = sc_cms_get('guides', []);
    if (!isset($cms['guides']) || !is_array($cms['guides'])) {
        $legacy = is_array($cms['items'] ?? null) ? $cms['items'] : $cms;
        unset($legacy['order']);
        $cms = [
            'guides' => $legacy,
            'order'  => is_array($cms['order'] ?? null) ? $cms['order'] : [],
        ];
    }

    // Check if slug exists in baseline `data/guides.php`
    $rawBaseGuides = is_file(ROOT_DIR . '/data/guides.php') ? (require ROOT_DIR . '/data/guides.php') : [];
    $isNewCustomGuide = !is_array($rawBaseGuides[$slug] ?? null);

    $curEntry = is_array($cms['guides'][$slug] ?? null) ? $cms['guides'][$slug] : ['slug' => $slug];
    $curEntry['slug'] = $slug;
    unset($curEntry['deleted']);

    if ($isNewCustomGuide || !empty($in['is_custom'])) {
        $curEntry['is_custom'] = true;
    }
    if (array_key_exists('hidden', $in)) {
        $curEntry['hidden'] = !empty($in['hidden']);
    }
    if (isset($in['sort_order']) && is_numeric($in['sort_order'])) {
        $curEntry['sort_order'] = (int) $in['sort_order'];
    } elseif ($isNewCustomGuide && !isset($curEntry['sort_order'])) {
        // Place newly published CMS guides ahead of baseline guides (`10000+`) until manually reordered
        $curEntry['sort_order'] = -count($cms['guides']) - 1;
    }
    if (isset($in['img']) && is_string($in['img']) && trim($in['img']) !== '') {
        $normImg = sc_cms_norm_asset_rel($in['img']);
        if ($normImg !== '') {
            $curEntry['img'] = $normImg;
        }
    }
    if (isset($in['read_min']) && is_numeric($in['read_min'])) {
        $curEntry['read_min'] = max(1, min(120, (int) $in['read_min']));
    }
    if (isset($in['updated']) && is_string($in['updated']) && trim($in['updated']) !== '') {
        $upd = sc_cnt_clean_str($in['updated']);
        $curEntry['updated'] = preg_match('/^\d{4}-\d{2}-\d{2}$/', $upd) ? $upd : gmdate('Y-m-d');
    } elseif (!isset($curEntry['updated'])) {
        $curEntry['updated'] = gmdate('Y-m-d');
    }
    if (array_key_exists('related_ids', $in) && is_array($in['related_ids'])) {
        $relIds = [];
        foreach ($in['related_ids'] as $rid) {
            $cr = sc_cnt_sanitize_item_id($rid);
            if ($cr !== '' && !in_array($cr, $relIds, true)) {
                $relIds[] = $cr;
            }
        }
        $curEntry['related_ids'] = $relIds;
    }

    // Merge 8-language blocks (`i18n[lang]` + top-level `$in[lang]`)
    $curI18n = is_array($curEntry['i18n'] ?? null) ? $curEntry['i18n'] : [];
    $incomingLangs = [];
    foreach ($langs as $lg) {
        if (isset($in[$lg]) && is_array($in[$lg])) {
            $incomingLangs[$lg] = $in[$lg];
        }
        if (isset($in['i18n'][$lg]) && is_array($in['i18n'][$lg])) {
            $incomingLangs[$lg] = array_replace($incomingLangs[$lg] ?? [], $in['i18n'][$lg]);
        }
    }

    foreach ($incomingLangs as $lg => $lb) {
        $dest = is_array($curI18n[$lg] ?? null) ? $curI18n[$lg] : [];

        foreach (['badge', 'title', 'meta_title', 'meta_desc', 'excerpt', 'aeo_answer'] as $sf) {
            if (array_key_exists($sf, $lb)) {
                $val = sc_cnt_clean_str($lb[$sf]);
                if ($val !== '') {
                    $dest[$sf] = $val;
                } else {
                    // Omit blank field so non-EN languages fall back cleanly to English!
                    unset($dest[$sf]);
                }
            }
        }

        if (array_key_exists('key_facts', $lb) && is_array($lb['key_facts'])) {
            $facts = [];
            foreach ($lb['key_facts'] as $kf) {
                if (!is_array($kf)) {
                    continue;
                }
                $kl = sc_cnt_clean_str($kf['label'] ?? ($kf[0] ?? ''));
                $kv = sc_cnt_clean_str($kf['val'] ?? ($kf['value'] ?? ($kf[1] ?? '')));
                if ($kl !== '' && $kv !== '') {
                    $facts[] = [$kl, $kv];
                }
            }
            if ($facts !== []) {
                $dest['key_facts'] = $facts;
            } else {
                unset($dest['key_facts']);
            }
        }

        if (array_key_exists('sections', $lb) && is_array($lb['sections'])) {
            $secs = [];
            foreach ($lb['sections'] as $sec) {
                if (!is_array($sec)) {
                    continue;
                }
                $h2 = sc_cnt_clean_str($sec['h2'] ?? '');
                $pRaw = $sec['p'] ?? ($sec['paras'] ?? []);
                $paras = [];
                if (is_array($pRaw)) {
                    foreach ($pRaw as $pr) {
                        $cp = sc_cnt_clean_str($pr);
                        if ($cp !== '') {
                            $paras[] = $cp;
                        }
                    }
                } elseif (is_scalar($pRaw) && !is_bool($pRaw)) {
                    $cp = sc_cnt_clean_str($pRaw);
                    if ($cp !== '') {
                        $paras[] = $cp;
                    }
                }
                $bullets = [];
                if (isset($sec['bullets']) && is_array($sec['bullets'])) {
                    foreach ($sec['bullets'] as $bl) {
                        $cb = sc_cnt_clean_str($bl);
                        if ($cb !== '') {
                            $bullets[] = $cb;
                        }
                    }
                }
                if ($h2 !== '' || $paras !== [] || $bullets !== []) {
                    $secs[] = [
                        'h2'      => $h2,
                        'p'       => $paras,
                        'bullets' => $bullets,
                    ];
                }
            }
            if ($secs !== []) {
                $dest['sections'] = $secs;
            } else {
                unset($dest['sections']);
            }
        }

        if (array_key_exists('faqs', $lb) && is_array($lb['faqs'])) {
            $faqs = [];
            foreach ($lb['faqs'] as $fq) {
                if (!is_array($fq)) {
                    continue;
                }
                $q = sc_cnt_clean_str($fq['q'] ?? ($fq[0] ?? ''));
                $a = sc_cnt_clean_str($fq['a'] ?? ($fq[1] ?? ''));
                if ($q !== '' && $a !== '') {
                    $faqs[] = ['q' => $q, 'a' => $a];
                }
            }
            if ($faqs !== []) {
                $dest['faqs'] = $faqs;
            } else {
                unset($dest['faqs']);
            }
        }

        if ($dest !== []) {
            $curI18n[$lg] = $dest;
        } else {
            unset($curI18n[$lg]);
        }
    }

    if ($curI18n !== []) {
        $curEntry['i18n'] = $curI18n;
    }
    $cms['guides'][$slug] = $curEntry;

    if (!sc_cms_save('guides', $cms, "Saved Red Sea guide '{$slug}'")) {
        sc_admin_error('Failed to persist guides snapshot.', 500);
    }

    $allGuides = sc_cnt_collect_guides();
    $savedGuide = null;
    foreach ($allGuides as $gRow) {
        if ($gRow['slug'] === $slug) {
            $savedGuide = $gRow;
            break;
        }
    }

    return [
        'slug'   => $slug,
        'guide'  => $savedGuide ?? $curEntry,
        'guides' => $allGuides,
    ];
}

/**
 * Normalize a single 8-language FAQ entry `['q' => langMap, 'a' => langMap]`.
 *
 * @param array<string,mixed> $rawFaq
 * @return array<string,mixed>|null
 */
function sc_cnt_norm_faq_hub_entry(array $rawFaq): ?array
{
    $langs = sc_cms_supported_langs();
    $qMap = [];
    $aMap = [];

    if (isset($rawFaq['qa_by_lang']) && is_array($rawFaq['qa_by_lang'])) {
        foreach ($langs as $lg) {
            if (isset($rawFaq['qa_by_lang'][$lg]) && is_array($rawFaq['qa_by_lang'][$lg])) {
                $q = sc_cnt_clean_str($rawFaq['qa_by_lang'][$lg]['q'] ?? '');
                $a = sc_cnt_clean_str($rawFaq['qa_by_lang'][$lg]['a'] ?? '');
                if ($q !== '') {
                    $qMap[$lg] = $q;
                }
                if ($a !== '') {
                    $aMap[$lg] = $a;
                }
            }
        }
    }
    if (isset($rawFaq['i18n']) && is_array($rawFaq['i18n'])) {
        foreach ($langs as $lg) {
            if (isset($rawFaq['i18n'][$lg]) && is_array($rawFaq['i18n'][$lg])) {
                $q = sc_cnt_clean_str($rawFaq['i18n'][$lg]['q'] ?? '');
                $a = sc_cnt_clean_str($rawFaq['i18n'][$lg]['a'] ?? '');
                if ($q !== '') {
                    $qMap[$lg] = $q;
                }
                if ($a !== '') {
                    $aMap[$lg] = $a;
                }
            }
        }
    }
    if (isset($rawFaq['q'])) {
        if (is_array($rawFaq['q'])) {
            foreach ($langs as $lg) {
                if (isset($rawFaq['q'][$lg])) {
                    $q = sc_cnt_clean_str($rawFaq['q'][$lg]);
                    if ($q !== '') {
                        $qMap[$lg] = $q;
                    }
                }
            }
        } else {
            $q = sc_cnt_clean_str($rawFaq['q']);
            if ($q !== '') {
                $qMap['en'] = $q;
            }
        }
    }
    if (isset($rawFaq['a'])) {
        if (is_array($rawFaq['a'])) {
            foreach ($langs as $lg) {
                if (isset($rawFaq['a'][$lg])) {
                    $a = sc_cnt_clean_str($rawFaq['a'][$lg]);
                    if ($a !== '') {
                        $aMap[$lg] = $a;
                    }
                }
            }
        } else {
            $a = sc_cnt_clean_str($rawFaq['a']);
            if ($a !== '') {
                $aMap['en'] = $a;
            }
        }
    }

    if ($qMap === [] || $aMap === []) {
        return null;
    }
    $enQ = $qMap['en'] ?? reset($qMap);
    $enA = $aMap['en'] ?? reset($aMap);
    $qMap['en'] = $enQ;
    $aMap['en'] = $enA;

    $out = [
        'q' => $qMap,
        'a' => $aMap,
    ];
    if (!empty($rawFaq['hidden'])) {
        $out['hidden'] = true;
    }
    return $out;
}

/**
 * Persist standalone `/faq` Hub edits (`faq_hub` namespace) without losing baseline categories/Q&As.
 *
 * @param array<string,mixed> $payload
 * @param string              $mode
 * @return array<string,mixed>
 */
function sc_cnt_handle_save_faq_hub(array $payload, string $mode = 'upsert'): array
{
    $current = sc_cnt_collect_faq_hub();
    $cats = is_array($current['categories'] ?? null) ? $current['categories'] : [];
    $cms = sc_cms_get('faq_hub', []);
    if (!isset($cms['categories']) || !is_array($cms['categories'])) {
        $cms['categories'] = [];
    }

    $catKey = sc_cnt_sanitize_slug($payload['category'] ?? ($payload['cat'] ?? ''));

    // Single FAQ item add / edit / delete
    $singleCandidate = null;
    if (in_array($mode, ['add_item', 'save_item'], true) || isset($payload['faq']) || isset($payload['qa_by_lang']) || (isset($payload['q']) && isset($payload['a']))) {
        $rawSingle = is_array($payload['faq'] ?? null) ? array_merge($payload, $payload['faq']) : $payload;
        $singleCandidate = sc_cnt_norm_faq_hub_entry($rawSingle);
    }

    if ($mode === 'delete_item') {
        if ($catKey === '' || !isset($cats[$catKey])) {
            sc_admin_error('Invalid FAQ category.', 400);
        }
        $delIdx = isset($payload['faq_index']) && is_numeric($payload['faq_index']) ? (int) $payload['faq_index'] : -1;
        $curList = is_array($cats[$catKey]['faqs'] ?? null) ? array_values($cats[$catKey]['faqs']) : [];
        if ($delIdx < 0 || !isset($curList[$delIdx])) {
            sc_admin_error('FAQ entry index out of range.', 400);
        }
        array_splice($curList, $delIdx, 1);
        $catObj = $cats[$catKey];
        $catObj['faqs'] = $curList;
        $cms['categories'][$catKey] = $catObj;
    } elseif ($singleCandidate !== null && $catKey !== '') {
        $curCat = is_array($cats[$catKey] ?? null) ? $cats[$catKey] : [
            'icon'  => sc_cnt_clean_str($payload['icon'] ?? '❓') ?: '❓',
            'label' => ['en' => ucfirst(str_replace('-', ' ', $catKey))],
            'faqs'  => [],
        ];
        $curFaqs = is_array($curCat['faqs'] ?? null) ? array_values($curCat['faqs']) : [];
        $editIdx = isset($payload['faq_index']) && is_numeric($payload['faq_index']) ? (int) $payload['faq_index'] : null;

        if ($editIdx !== null && $editIdx >= 0 && isset($curFaqs[$editIdx])) {
            $curFaqs[$editIdx] = $singleCandidate;
        } else {
            // Avoid exact duplicate if already at index 0
            $newEnQ = $singleCandidate['q']['en'] ?? '';
            $filtered = [];
            foreach ($curFaqs as $ex) {
                $exEnQ = is_array($ex['q'] ?? null) ? ($ex['q']['en'] ?? '') : '';
                if ($newEnQ !== '' && $exEnQ === $newEnQ) {
                    continue;
                }
                $filtered[] = $ex;
            }
            array_unshift($filtered, $singleCandidate);
            $curFaqs = $filtered;
        }
        $curCat['faqs'] = $curFaqs;
        $cms['categories'][$catKey] = $curCat;
    } else {
        // Full `categories` or `faq_hub.categories` update
        $rawCats = is_array($payload['categories'] ?? null)
            ? $payload['categories']
            : (is_array($payload['faq_hub']['categories'] ?? null) ? $payload['faq_hub']['categories'] : null);
        if (!is_array($rawCats)) {
            sc_admin_error('Missing valid FAQ entry or categories payload.', 400);
        }
        foreach ($rawCats as $rawCid => $cData) {
            $cid = sc_cnt_sanitize_slug($rawCid);
            if ($cid === '' || !is_array($cData)) {
                continue;
            }
            if (!empty($cData['deleted'])) {
                $cms['categories'][$cid] = ['deleted' => true];
                continue;
            }
            $baseCat = is_array($cats[$cid] ?? null) ? $cats[$cid] : ['icon' => '❓', 'label' => ['en' => ucfirst($cid)], 'faqs' => []];
            $catOut = [
                'icon'   => sc_cnt_clean_str($cData['icon'] ?? ($baseCat['icon'] ?? '❓')) ?: '❓',
                'hidden' => array_key_exists('hidden', $cData) ? !empty($cData['hidden']) : !empty($baseCat['hidden']),
                'label'  => sc_cms_lang_map($cData['label'] ?? null, ucfirst($cid), is_array($baseCat['label'] ?? null) ? $baseCat['label'] : null),
            ];
            if (isset($cData['faqs']) && is_array($cData['faqs'])) {
                $normList = [];
                foreach ($cData['faqs'] as $fItem) {
                    if (is_array($fItem) && empty($fItem['deleted'])) {
                        $nf = sc_cnt_norm_faq_hub_entry($fItem);
                        if ($nf !== null) {
                            $normList[] = $nf;
                        }
                    }
                }
                $catOut['faqs'] = $normList;
            } else {
                $catOut['faqs'] = $baseCat['faqs'] ?? [];
            }
            $cms['categories'][$cid] = $catOut;
        }
    }

    if (isset($payload['category_order']) && is_array($payload['category_order'])) {
        $ord = [];
        foreach ($payload['category_order'] as $oc) {
            $cs = sc_cnt_sanitize_slug($oc);
            if ($cs !== '' && !in_array($cs, $ord, true)) {
                $ord[] = $cs;
            }
        }
        if ($ord !== []) {
            $cms['category_order'] = $ord;
        }
    }

    if (!sc_cms_save('faq_hub', $cms, 'Updated /faq Hub categories & Q&As')) {
        sc_admin_error('Failed to persist faq_hub snapshot.', 500);
    }

    return sc_cnt_collect_faq_hub();
}

/* =========================================================================
 * Dispatch `content.<subAction>`
 * ======================================================================= */

// 1. GET Read Endpoints
if (in_array($subAction, ['init', 'get', 'overview', 'load'], true)) {
    sc_admin_require_method('GET');
    $sec = strtolower(trim(sc_cms_str($params['section'] ?? '')));
    if ($sec === 'faq_hub') {
        sc_admin_json(sc_cnt_collect_faq_hub());
    }
    if ($sec === 'guides') {
        sc_admin_json(['guides' => sc_cnt_collect_guides()]);
    }
    if ($sec === 'banners') {
        sc_admin_json(['banners' => sc_cnt_collect_banners()]);
    }
    if ($sec === 'courses_journey') {
        sc_admin_json(['courses_journey' => sc_cnt_collect_courses_journey()]);
    }

    $tr = sc_cnt_load_all_translations();
    $faqData = sc_cnt_collect_faq_hub();
    sc_admin_json([
        'page_groups'     => sc_cnt_page_copy_groups(),
        'translations'    => [
            'keys'      => $tr['keys'],
            'baseline'  => $tr['baseline'],
            'overrides' => $tr['overrides'],
            'effective' => $tr['effective'],
        ],
        'banners'         => sc_cnt_collect_banners(),
        'guides'          => sc_cnt_collect_guides(),
        'faq_hub'         => $faqData['faq_hub'],
        'categories'      => $faqData['categories'],
        'courses_journey' => sc_cnt_collect_courses_journey(),
        'catalog_items'   => sc_cnt_catalog_summary_list(),
    ]);
}

if (in_array($subAction, ['get_guides', 'guides', 'list_guides'], true)) {
    sc_admin_require_method('GET');
    sc_admin_json([
        'guides'        => sc_cnt_collect_guides(),
        'catalog_items' => sc_cnt_catalog_summary_list(),
    ]);
}

if (in_array($subAction, ['get_faq_hub', 'faq_hub', 'get_faqs', 'list_faqs'], true)) {
    sc_admin_require_method('GET');
    sc_admin_json(sc_cnt_collect_faq_hub());
}

if (in_array($subAction, ['get_banners', 'banners'], true)) {
    sc_admin_require_method('GET');
    sc_admin_json(['banners' => sc_cnt_collect_banners()]);
}

if (in_array($subAction, ['get_courses_journey', 'courses_journey'], true)) {
    sc_admin_require_method('GET');
    sc_admin_json(['courses_journey' => sc_cnt_collect_courses_journey()]);
}

if (in_array($subAction, ['get_translations', 'list_translations', 'translations'], true)) {
    sc_admin_require_method('GET');
    $tr = sc_cnt_load_all_translations();
    $q = mb_strtolower(trim(sc_cms_str($params['q'] ?? '')), 'UTF-8');
    $keys = $tr['keys'];
    if ($q !== '') {
        $keys = array_values(array_filter($keys, static function (string $k) use ($q, $tr): bool {
            if (str_contains(mb_strtolower($k, 'UTF-8'), $q)) {
                return true;
            }
            foreach (sc_cms_supported_langs() as $lg) {
                $val = $tr['effective'][$lg][$k] ?? '';
                if ($val !== '' && str_contains(mb_strtolower($val, 'UTF-8'), $q)) {
                    return true;
                }
            }
            return false;
        }));
    }
    sc_admin_json([
        'keys'      => $keys,
        'baseline'  => $tr['baseline'],
        'overrides' => $tr['overrides'],
        'effective' => $tr['effective'],
    ]);
}

if (in_array($subAction, ['get_trip_faqs', 'get_item_seo'], true)) {
    sc_admin_require_method('GET');
    require_once ROOT_DIR . '/includes/admin_api/api_catalog.php';
}

// 2. POST Translations / Hero / About (`translations_{lang}`)
if (in_array($subAction, ['save_translations', 'translations_save', 'save_strings', 'save_i18n', 'save_translation', 'save_hero', 'save_about'], true)) {
    sc_admin_require_method('POST');
    sc_admin_json(sc_cnt_handle_save_translations($body));
}

if ($subAction === 'reset_translation') {
    sc_admin_require_method('POST');
    $lg = strtolower(trim(sc_cms_str($body['lang'] ?? '')));
    $key = trim(sc_cms_str($body['key'] ?? ''));
    $langsToReset = ($lg === 'all') ? sc_cms_supported_langs() : (in_array($lg, sc_cms_supported_langs(), true) ? [$lg] : []);
    if ($langsToReset === [] || $key === '') {
        sc_admin_error('Missing valid language or translation key to reset.', 400);
    }
    foreach ($langsToReset as $rlg) {
        $existing = sc_cms_get('translations_' . $rlg, []);
        if (isset($existing['strings']) && is_array($existing['strings'])) {
            $existing = $existing['strings'];
        }
        unset($existing[$key]);
        sc_cms_save('translations_' . $rlg, $existing, "Reset key '{$key}' in '{$rlg}'");
    }
    sc_admin_json(['reset_key' => $key, 'langs' => $langsToReset]);
}

// 3. POST Promo Banners (`banners`)
if (in_array($subAction, ['save_banner', 'save_banners', 'banners_save', 'banner_save', 'update_banner'], true)) {
    sc_admin_require_method('POST');
    sc_admin_json(['banners' => sc_cnt_handle_save_banners($body)]);
}

// 4. POST Red Sea Guides (`guides`)
if (in_array($subAction, ['save_guide', 'guide_save', 'create_guide', 'upsert_guide', 'save_guides', 'guides_save'], true)) {
    sc_admin_require_method('POST');
    sc_admin_json(sc_cnt_handle_save_guide($body));
}

if ($subAction === 'delete_guide') {
    sc_admin_require_method('POST');
    $slug = sc_cnt_sanitize_slug($body['slug'] ?? ($body['id'] ?? ''));
    if ($slug === '') {
        sc_admin_error('Missing valid guide slug.', 400);
    }
    $cms = sc_cms_get('guides', []);
    if (!isset($cms['guides']) || !is_array($cms['guides'])) {
        $cms['guides'] = [];
    }
    $cms['guides'][$slug] = ['slug' => $slug, 'deleted' => true];
    if (!sc_cms_save('guides', $cms, "Deleted guide '{$slug}'")) {
        sc_admin_error('Failed to delete guide.', 500);
    }
    sc_admin_json(['slug' => $slug, 'deleted' => true, 'guides' => sc_cnt_collect_guides()]);
}

if ($subAction === 'reorder_guides') {
    sc_admin_require_method('POST');
    $rawOrder = $body['order'] ?? ($body['slugs'] ?? null);
    if (!is_array($rawOrder)) {
        sc_admin_error('Missing guide slug order array.', 400);
    }
    $order = [];
    foreach ($rawOrder as $rs) {
        $cs = sc_cnt_sanitize_slug($rs);
        if ($cs !== '' && !in_array($cs, $order, true)) {
            $order[] = $cs;
        }
    }
    $cms = sc_cms_get('guides', []);
    if (!isset($cms['guides']) || !is_array($cms['guides'])) {
        $cms['guides'] = [];
    }
    $cms['order'] = $order;
    foreach ($order as $pos => $cs) {
        if (isset($cms['guides'][$cs]) && is_array($cms['guides'][$cs])) {
            $cms['guides'][$cs]['sort_order'] = $pos;
        }
    }
    if (!sc_cms_save('guides', $cms, 'Reordered Red Sea guides')) {
        sc_admin_error('Failed to save guide order.', 500);
    }
    sc_admin_json(['order' => $order, 'guides' => sc_cnt_collect_guides()]);
}

// 5. POST Standalone `/faq` Hub (`faq_hub`)
if (in_array($subAction, ['add_faq_hub_item', 'save_faq_hub_item', 'save_faq_item'], true)) {
    sc_admin_require_method('POST');
    sc_admin_json(sc_cnt_handle_save_faq_hub($body, 'save_item'));
}

if (in_array($subAction, ['save_faq_hub', 'faq_hub_save', 'save_faqs', 'save_faq', 'save_faq_category', 'reorder_faq_categories'], true)) {
    sc_admin_require_method('POST');
    sc_admin_json(sc_cnt_handle_save_faq_hub($body, 'upsert'));
}

if ($subAction === 'delete_faq_hub_item') {
    sc_admin_require_method('POST');
    sc_admin_json(sc_cnt_handle_save_faq_hub($body, 'delete_item'));
}

// 6. POST Per-Trip FAQs & Item SEO (`items_seo`)
if (in_array($subAction, ['save_item_seo', 'save_trip_faqs', 'item_seo_save', 'save_seo'], true)) {
    sc_admin_require_method('POST');
    // Reuse `sc_cat_save_item_seo_payload` via lightweight wrapper without re-dispatching `catalog.*`
    $itemId = sc_cnt_sanitize_item_id($body['id'] ?? ($body['item_id'] ?? ''));
    if ($itemId === '') {
        sc_admin_error('Missing valid catalog item ID for per-trip FAQs/SEO.', 400);
    }
    $langs = sc_cms_supported_langs();
    $cmsSeo = sc_cms_get('items_seo', []);
    if (!isset($cmsSeo['items']) || !is_array($cmsSeo['items'])) {
        $existingRoot = $cmsSeo;
        unset($existingRoot['hubs']);
        $cmsSeo = [
            'items' => $existingRoot,
            'hubs'  => is_array($cmsSeo['hubs'] ?? null) ? $cmsSeo['hubs'] : [],
        ];
    }
    $seoPayload = is_array($body['seo'] ?? null) ? array_merge($body, $body['seo']) : $body;
    $entry = is_array($cmsSeo['items'][$itemId] ?? null) ? $cmsSeo['items'][$itemId] : [];
    $entryI18n = is_array($entry['i18n'] ?? null) ? $entry['i18n'] : [];

    if (array_key_exists('related', $seoPayload) && is_array($seoPayload['related'])) {
        $relOut = [];
        foreach ($seoPayload['related'] as $rid) {
            $cleanRid = sc_cnt_sanitize_item_id($rid);
            if ($cleanRid !== '' && $cleanRid !== $itemId && !in_array($cleanRid, $relOut, true)) {
                $relOut[] = $cleanRid;
            }
        }
        $entry['related'] = $relOut;
    }

    $incomingByLang = [];
    if (isset($seoPayload['i18n']) && is_array($seoPayload['i18n'])) {
        foreach ($langs as $lg) {
            if (isset($seoPayload['i18n'][$lg]) && is_array($seoPayload['i18n'][$lg])) {
                $incomingByLang[$lg] = $seoPayload['i18n'][$lg];
            }
        }
    }
    $seoFields = ['h1', 'meta_title', 'meta_desc', 'aeo_answer', 'overview', 'specs', 'steps', 'included', 'excluded', 'ideal_for', 'faqs'];
    foreach ($seoFields as $fn) {
        if (isset($seoPayload[$fn]) && is_array($seoPayload[$fn])) {
            $hasLangKey = false;
            foreach ($langs as $lg) {
                if (array_key_exists($lg, $seoPayload[$fn])) {
                    $hasLangKey = true;
                    $incomingByLang[$lg][$fn] = $seoPayload[$fn][$lg];
                }
            }
            if (!$hasLangKey) {
                $targetLg = isset($seoPayload['lang']) && in_array($seoPayload['lang'], $langs, true) ? $seoPayload['lang'] : 'en';
                $incomingByLang[$targetLg][$fn] = $seoPayload[$fn];
            }
        }
    }

    foreach ($incomingByLang as $lg => $lb) {
        if (!in_array($lg, $langs, true) || !is_array($lb)) {
            continue;
        }
        $curLg = is_array($entryI18n[$lg] ?? null) ? $entryI18n[$lg] : [];
        foreach (['h1', 'meta_title', 'meta_desc', 'aeo_answer'] as $sf) {
            if (array_key_exists($sf, $lb)) {
                $v = sc_cnt_clean_str($lb[$sf]);
                if ($v !== '') {
                    $curLg[$sf] = $v;
                } else {
                    unset($curLg[$sf]);
                }
            }
        }
        foreach (['overview', 'included', 'excluded', 'ideal_for'] as $lf) {
            if (array_key_exists($lf, $lb) && is_array($lb[$lf])) {
                $lst = array_values(array_filter(array_map('sc_cnt_clean_str', $lb[$lf]), static fn(string $s): bool => $s !== ''));
                if ($lst !== []) {
                    $curLg[$lf] = $lst;
                } else {
                    unset($curLg[$lf]);
                }
            }
        }
        if (array_key_exists('specs', $lb) && is_array($lb['specs'])) {
            $spOut = [];
            foreach ($lb['specs'] as $sp) {
                if (is_array($sp)) {
                    $l = sc_cnt_clean_str($sp['label'] ?? ($sp[0] ?? ''));
                    $v = sc_cnt_clean_str($sp['val'] ?? ($sp['value'] ?? ($sp[1] ?? '')));
                    if ($l !== '' && $v !== '') {
                        $spOut[] = [$l, $v];
                    }
                }
            }
            if ($spOut !== []) {
                $curLg['specs'] = $spOut;
            } else {
                unset($curLg['specs']);
            }
        }
        if (array_key_exists('steps', $lb) && is_array($lb['steps'])) {
            $stOut = [];
            foreach ($lb['steps'] as $st) {
                if (is_array($st)) {
                    $t = sc_cnt_clean_str($st['title'] ?? ($st[0] ?? ''));
                    $x = sc_cnt_clean_str($st['text'] ?? ($st[1] ?? ''));
                    if ($t !== '' && $x !== '') {
                        $stOut[] = [$t, $x];
                    }
                }
            }
            if ($stOut !== []) {
                $curLg['steps'] = $stOut;
            } else {
                unset($curLg['steps']);
            }
        }
        if (array_key_exists('faqs', $lb) && is_array($lb['faqs'])) {
            $fqOut = [];
            foreach ($lb['faqs'] as $fq) {
                if (is_array($fq)) {
                    $q = sc_cnt_clean_str($fq['q'] ?? ($fq[0] ?? ''));
                    $a = sc_cnt_clean_str($fq['a'] ?? ($fq[1] ?? ''));
                    if ($q !== '' && $a !== '') {
                        $fqOut[] = ['q' => $q, 'a' => $a];
                    }
                }
            }
            if ($fqOut !== []) {
                $curLg['faqs'] = $fqOut;
            } else {
                unset($curLg['faqs']);
            }
        }
        if ($curLg !== []) {
            $entryI18n[$lg] = $curLg;
        } else {
            unset($entryI18n[$lg]);
        }
    }

    $entry['i18n'] = $entryI18n;
    $cmsSeo['items'][$itemId] = $entry;
    if (!sc_cms_save('items_seo', $cmsSeo, "Updated per-trip FAQs/SEO for '{$itemId}'")) {
        sc_admin_error('Failed to persist items_seo snapshot.', 500);
    }
    sc_admin_json(['id' => $itemId, 'saved' => true]);
}

// 7. POST 6-Step PADI Courses Journey Copy (`courses_journey`)
if (in_array($subAction, ['save_courses_journey', 'courses_journey_save'], true)) {
    sc_admin_require_method('POST');
    $langs = sc_cms_supported_langs();
    $cms = sc_cms_get('courses_journey', []);
    $i18n = is_array($cms['i18n'] ?? null) ? $cms['i18n'] : [];

    $inI18n = is_array($body['i18n'] ?? null) ? $body['i18n'] : [];
    if ($inI18n === [] && isset($body['lang']) && is_string($body['lang']) && isset($body['entries']) && is_array($body['entries'])) {
        $inI18n[strtolower(trim($body['lang']))] = $body['entries'];
    }
    foreach ($langs as $lg) {
        if (isset($body[$lg]) && is_array($body[$lg])) {
            $inI18n[$lg] = array_replace($inI18n[$lg] ?? [], $body[$lg]);
        }
    }

    foreach ($inI18n as $lg => $kv) {
        if (!in_array($lg, $langs, true) || !is_array($kv)) {
            continue;
        }
        $curLg = is_array($i18n[$lg] ?? null) ? $i18n[$lg] : [];
        foreach ($kv as $k => $v) {
            if (!is_string($k)) {
                continue;
            }
            $ck = (string) preg_replace('/[^a-zA-Z0-9_]/', '', trim($k));
            if ($ck === '') {
                continue;
            }
            $cv = sc_cnt_clean_str($v);
            if ($cv !== '') {
                $curLg[$ck] = $cv;
            } else {
                unset($curLg[$ck]);
            }
        }
        if ($curLg !== []) {
            $i18n[$lg] = $curLg;
        } else {
            unset($i18n[$lg]);
        }
    }

    if (!sc_cms_save('courses_journey', ['i18n' => $i18n], 'Updated PADI 6-Step Courses Journey copy')) {
        sc_admin_error('Failed to persist courses_journey snapshot.', 500);
    }

    sc_admin_json(['courses_journey' => sc_cnt_collect_courses_journey()]);
}

// 8. Generic `content.save` Catch-All Router (inspects payload structure safely)
if ($subAction === 'save') {
    sc_admin_require_method('POST');
    if (isset($body['theme']) || isset($body['themes']) || isset($body['banners']) || isset($body['banner'])) {
        sc_admin_json(['banners' => sc_cnt_handle_save_banners($body)]);
    }
    if (isset($body['guide']) || isset($body['slug'])) {
        sc_admin_json(sc_cnt_handle_save_guide($body));
    }
    if (isset($body['faq_hub']) || isset($body['qa_by_lang']) || isset($body['faq'])) {
        sc_admin_json(sc_cnt_handle_save_faq_hub($body, 'upsert'));
    }
    sc_admin_json(sc_cnt_handle_save_translations($body));
}

sc_admin_error("Unknown content API action '{$action}'.", 404);
