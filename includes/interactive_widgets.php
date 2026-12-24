<?php
/**
 * Reusable interactive UI components:
 * 1. Interactive Dive Budget & Fee Calculator ("True Total Estimator")
 * 2. 30-Second "Find My Dive / Course" Recommender Quiz
 * 3. Named Instructor & Guide Team Showcase
 */
declare(strict_types=1);

require_once __DIR__ . '/components.php';

/** Build compact JS-ready metadata map for catalog IDs used by Calculator & Quiz. */
function sc_widget_catalog_map(array $catalog, array $ids): array
{
    $flat = catalog_all_items($catalog);
    $out = [];
    foreach ($ids as $id) {
        if (!isset($flat[$id])) {
            continue;
        }
        $it = $flat[$id];
        $out[$id] = [
            'id'            => $it['id'],
            'name'          => item_name($it),
            'raw_name'      => $it['name'],
            'desc'          => item_desc($it),
            'price'         => $it['price'],
            'regular_price' => $it['regular_price'] ?? null,
            'discount_pct'  => $it['discount_pct'] ?? 0,
            'unit'          => $it['unit'] ?? '',
            'save'          => $it['save'] ?? 0,
            'duration'      => item_duration($it),
            'url'           => !empty($it['slug']) ? item_url($it) : page_link('/prices'),
        ];
    }
    return $out;
}

/**
 * Feature #1: Interactive Dive Budget & Fee Calculator.
 * Pushes exact catalog line items to sc_cart or formats a line-by-line WhatsApp quote.
 */
function render_budget_calculator(array $catalog, string $bookingHref = '#booking'): string
{
    $ids = [
        'dive-1', 'dive-2', 'dive-3', 'dive-4', 'dive-5', 'dive-6', 'dive-7', 'dive-8', 'dive-9', 'dive-10', 'dive-extra',
        'check-dive', 'scuba-review', 'fee-boat', 'fee-park', 'private-guide',
        'eq-full', 'eq-computer', 'eq-torch', 'eq-12nx', 'eq-15air', 'eq-15nx',
        'sup-night', 'sup-dunraven', 'sup-millionhope', 'sup-zodiac', 'sup-dahab', 'sup-thistlegorm',
        'dsd-quick-reef', 'dsd-2-reef', 'dsd-quick-boat', 'dsd-2-boat',
        'owd', 'aowd', 'rescue', 'bundle-stars', 'bundle-super', 'bundle-mega', 'bundle-heros',
    ];
    $itemsMap = sc_widget_catalog_map($catalog, $ids);
    $cfgJson = e((string) json_encode([
        'items'       => $itemsMap,
        'bookingHref' => $bookingHref,
        'labels'      => [
            'perPerson'   => t('calc_per_person'),
            'divers'      => t('calc_divers_unit'),
            'days'        => t('calc_days_unit'),
            'padiFeeName' => t('calc_padi_fee_line'),
            'waHeader'    => t('calc_wa_header'),
            'totalLabel'  => t('calc_total_estimate'),
            'pushedToast' => t('calc_pushed_toast'),
        ],
    ], JSON_UNESCAPED_UNICODE));

    $courses = ['dsd-quick-boat', 'dsd-2-boat', 'dsd-quick-reef', 'dsd-2-reef', 'owd', 'aowd', 'bundle-stars', 'bundle-super', 'bundle-mega', 'bundle-heros', 'rescue'];

    ob_start();
    ?>
    <span id="calculator" class="anchor-alias" aria-hidden="true"></span>
    <div class="dcalc card no-print" id="dive-calculator" data-dive-calc="<?= $cfgJson ?>">
      <div class="dcalc__head">
        <div>
          <span class="eyebrow"><?= te('calc_eyebrow') ?></span>
          <h2><?= te('calc_title') ?></h2>
          <p><?= te('calc_sub') ?></p>
        </div>
        <div class="dcalc__modes" role="tablist" aria-label="<?= te('calc_mode_label') ?>">
          <button type="button" class="dcalc__mode is-active" data-calc-mode="dives" aria-pressed="true">🤿 <?= te('calc_mode_dives') ?></button>
          <button type="button" class="dcalc__mode" data-calc-mode="course" aria-pressed="false">🎓 <?= te('calc_mode_course') ?></button>
        </div>
      </div>

      <div class="dcalc__grid">
        <div class="dcalc__controls">
          <div class="dcalc__row dcalc__row--two">
            <div class="dcalc__field">
              <label for="calc-divers"><?= te('calc_divers_label') ?>: <strong data-calc-divers-val>1</strong></label>
              <input type="range" id="calc-divers" min="1" max="10" value="1" data-calc-divers>
            </div>
            <div class="dcalc__field" data-calc-only="dives">
              <label for="calc-dives"><?= te('calc_dives_label') ?>: <strong data-calc-dives-val>6</strong></label>
              <input type="range" id="calc-dives" min="1" max="16" value="6" data-calc-dives>
            </div>
            <div class="dcalc__field" data-calc-only="course" hidden>
              <label for="calc-course"><?= te('calc_course_select') ?></label>
              <select id="calc-course" data-calc-course>
                <?php foreach ($courses as $cid): if (!isset($itemsMap[$cid])) { continue; } $ci = $itemsMap[$cid]; ?>
                  <option value="<?= e($cid) ?>"<?= $cid === 'dsd-quick-boat' ? ' selected' : '' ?>><?= e($ci['name']) ?> (<?= e(money($ci['price'])) ?>)</option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>

          <p class="dcalc__hint">✓ All prices match the exact final website trip prices — no extra fees added for diving equipment, lunch, boat, or marine park.</p>
        </div>

        <aside class="dcalc__summary" aria-live="polite">
          <h3><?= te('calc_breakdown_title') ?></h3>
          <ul class="dcalc__lines" data-calc-lines></ul>
          <div class="dcalc__totals">
            <div class="dcalc__per"><span><?= te('calc_per_person') ?></span> <strong data-calc-pp>€0</strong></div>
            <div class="dcalc__grand"><span><?= te('calc_total_estimate') ?></span> <strong data-calc-grand>€0</strong></div>
          </div>
          <p class="dcalc__included">✓ <?= te('calc_included_note') ?></p>
          <div class="dcalc__actions">
            <button type="button" class="btn btn--primary btn--block" data-calc-push-cart><?= te('calc_push_cart') ?></button>
            <button type="button" class="btn btn--wa btn--block" data-calc-wa><?php include ROOT_DIR . '/assets/images/icon-whatsapp.svg'; ?><span><?= te('calc_send_wa') ?></span></button>
          </div>
          <p class="dcalc__toast" data-calc-toast hidden></p>
        </aside>
      </div>
    </div>
    <?php
    return (string) ob_get_clean();
}

/**
 * Feature #2: 30-Second "Find My Dive / Course" Recommender Quiz.
 */
function render_dive_quiz(array $catalog): string
{
    $ids = [
        'bubblemaker', 'seal-team', 'dsd-quick-reef', 'dsd-2-reef', 'dsd-quick-boat', 'dsd-2-boat', 'dsd',
        'scuba-diver', 'owd', 'aowd', 'rescue', 'nitrox',
        'bundle-stars', 'bundle-super', 'bundle-mega', 'bundle-heros',
        'check-dive', 'scuba-review', 'dive-1', 'dive-2', 'dive-6', 'dive-10',
        'sup-thistlegorm', 'sup-dunraven',
        'snork-ras-adult', 'snork-beach-day', 'speed-2h', 'private-1-5', 'private-6-10',
    ];
    $itemsMap = sc_widget_catalog_map($catalog, $ids);
    $quizCfg = e((string) json_encode([
        'items' => $itemsMap,
        'i18n'  => [
            'bestMatch' => t('quiz_best_match'),
            'altMatch'  => t('quiz_alt_match'),
            'from'      => t('from'),
            'save'      => t('save'),
            'details'   => t('cta_details'),
            'add'       => t('add_to_booking'),
            'askWa'     => t('ask_whatsapp'),
            'reasons'   => [
                'kids'    => t('quiz_reason_kids'),
                'snorkel' => t('quiz_reason_snorkel'),
                'private' => t('quiz_reason_private'),
                'intro'   => t('quiz_reason_intro'),
                'course'  => t('quiz_reason_course'),
                'bundle'  => t('quiz_reason_bundle'),
                'refresh' => t('quiz_reason_refresh'),
                'dives'   => t('quiz_reason_dives'),
                'wreck'   => t('quiz_reason_wreck'),
            ],
        ],
    ], JSON_UNESCAPED_UNICODE));

    $steps = [
        1 => ['q' => 'quiz_q1', 'opts' => [
            ['solo', '🤿', 'quiz_q1_solo'],
            ['kids8', '🧒', 'quiz_q1_kids8'],
            ['family10', '👨‍👩‍👧', 'quiz_q1_family10'],
            ['vipgroup', '🛥️', 'quiz_q1_vip'],
        ]],
        2 => ['q' => 'quiz_q2', 'opts' => [
            ['never', '🌊', 'quiz_q2_never'],
            ['owd', '🪪', 'quiz_q2_owd'],
            ['adv', '🦈', 'quiz_q2_adv'],
            ['rusty', '⏳', 'quiz_q2_rusty'],
            ['surface', '🏝️', 'quiz_q2_surface'],
        ]],
        3 => ['q' => 'quiz_q3', 'opts' => [
            ['half', '⏱️', 'quiz_q3_half'],
            ['day1', '☀️', 'quiz_q3_day1'],
            ['days3', '📅', 'quiz_q3_days3'],
            ['week', '🗓️', 'quiz_q3_week'],
        ]],
        4 => ['q' => 'quiz_q4', 'opts' => [
            ['easy', '😊', 'quiz_q4_easy'],
            ['cert', '🎓', 'quiz_q4_cert'],
            ['reefs', '🪸', 'quiz_q4_reefs'],
            ['private', '🥂', 'quiz_q4_private'],
        ]],
    ];

    ob_start();
    ?>
    <span id="quiz" class="anchor-alias" aria-hidden="true"></span>
    <div class="dquiz card no-print" id="dive-finder-quiz" data-dive-quiz="<?= $quizCfg ?>">
      <div class="dquiz__head">
        <div>
          <span class="eyebrow"><?= te('quiz_eyebrow') ?></span>
          <h2><?= te('quiz_title') ?></h2>
          <p><?= te('quiz_sub') ?></p>
        </div>
        <div class="dquiz__prog" aria-hidden="true">
          <?php for ($s = 1; $s <= 4; $s++): ?>
            <span class="dquiz__dot<?= $s === 1 ? ' is-active' : '' ?>" data-quiz-dot="<?= $s ?>"><?= $s ?></span>
          <?php endfor; ?>
        </div>
      </div>

      <?php foreach ($steps as $num => $st): ?>
        <div class="dquiz__step" data-quiz-step="<?= $num ?>"<?= $num === 1 ? '' : ' hidden' ?>>
          <h3 class="dquiz__q"><?= te($st['q']) ?></h3>
          <div class="dquiz__opts">
            <?php foreach ($st['opts'] as [$val, $ico, $key]): ?>
              <button type="button" class="dquiz__opt" data-quiz-pick="<?= e($val) ?>" data-step="<?= $num ?>">
                <span class="dquiz__ico" aria-hidden="true"><?= $ico ?></span>
                <span><?= te($key) ?></span>
              </button>
            <?php endforeach; ?>
          </div>
          <?php if ($num > 1): ?>
            <button type="button" class="linklike dquiz__back" data-quiz-back>← <?= te('quiz_back') ?></button>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>

      <div class="dquiz__results" data-quiz-results hidden aria-live="polite">
        <div class="dquiz__res-head">
          <h3><?= te('quiz_result_title') ?></h3>
          <button type="button" class="btn btn--ghost btn--sm" data-quiz-reset>↺ <?= te('quiz_restart') ?></button>
        </div>
        <div class="dquiz__cards" data-quiz-cards></div>
      </div>
    </div>
    <?php
    return (string) ob_get_clean();
}

/**
 * Feature #4b: Named Instructor & Dive Team Showcase cards.
 */
function render_team_showcase(array $team, int $limit = 0): string
{
    $list = $limit > 0 ? array_slice($team, 0, $limit) : $team;
    $html = '<div class="team-grid">';
    foreach ($list as $m) {
        $nameKey = 'name_' . LANG;
        $name = (LANG !== 'en' && !empty($m[$nameKey])) ? (string) $m[$nameKey] : (string) $m['name'];
        $revKey = 'reviewer_' . LANG;
        $reviewer = (LANG !== 'en' && !empty($m[$revKey])) ? (string) $m[$revKey] : (string) $m['reviewer'];
        $initials = mb_strtoupper(mb_substr($m['name'], 0, 2));
        $html .= '<article class="team-card card">';
        $html .= '<div class="team-card__top">';
        $html .= '<span class="team-card__avatar" aria-hidden="true">' . e($initials) . '</span>';
        $html .= '<div><h3 class="team-card__name" dir="auto">' . e($name) . '</h3>';
        $html .= '<p class="team-card__role" dir="auto">' . e(loc($m['role'])) . '</p></div>';
        $html .= '<span class="team-card__langs" title="' . te('lang_label') . '"><bdi dir="ltr">' . e($m['langs']) . '</bdi></span>';
        $html .= '</div>';
        $html .= '<p class="team-card__focus" dir="auto">' . e(loc($m['focus'])) . '</p>';
        $html .= '<blockquote class="team-card__quote"><p dir="auto">' . e(loc($m['quote'])) . '</p>';
        $html .= '<cite><bdi dir="ltr">★★★★★</bdi> · ' . e($reviewer) . '</cite></blockquote>';
        $html .= '</article>';
    }
    $html .= '</div>';
    return $html;
}

/**
 * Real Client Moments & Verified Diver Graduations photo showcase (2026 authentic guest photos).
 */
function render_real_guests_showcase(bool $dark = false): string
{
    $cards = [
        [
            'img'  => 'images/clients/sea-college-dive-club-sharm-el-sheikh-clients-couple-heart-reef-dec2026-01.jpg',
            'w'    => 1400,
            'h'    => 788,
            't'    => loc([
                'en' => 'Couple Reef Dive — Dec 2026',
                'ru' => 'Парное погружение на рифе — дек 2026',
                'it' => 'Immersione di coppia sul reef — dic 2026',
                'pl' => 'Nurkowanie dla par na rafie — gru 2026',
                'de' => 'Paar-Rifftauchgang — Dez 2026',
                'fr' => 'Plongée en couple sur le récif — déc 2026',
                'ar' => 'غوصة زوجية فوق الشعاب — ديسمبر 2026',
                'zh' => '双人珊瑚礁潜 — 2026年12月',
            ]),
            'd'    => loc([
                'en' => 'Two smiling divers holding hands above a thriving Red Sea coral reef during a calm guided dive in Sharm El Sheikh.',
                'ru' => 'Два улыбающихся дайвера держатся за руки над живым коралловым рифом Красного моря во время спокойного погружения с гидом в Шарм-эль-Шейхе.',
                'it' => 'Due subacquei sorridenti mano nella mano sopra una vivida barriera corallina del Mar Rosso durante un’immersione guidata a Sharm El Sheikh.',
                'pl' => 'Dwoje uśmiechniętych nurków trzyma się za ręce nad tętniącą życiem rafą Morza Czerwonego podczas spokojnego nurkowania z przewodnikiem w Szarm el-Szejk.',
                'de' => 'Zwei lächelnde Taucher halten Händchen über einem lebendigen Korallenriff im Roten Meer bei einem ruhigen geführten Tauchgang in Scharm El-Scheich.',
                'fr' => 'Deux plongeurs souriants main dans la main au-dessus d’un récif corallien de Mer Rouge lors d’une plongée guidée paisible à Charm el-Cheikh.',
                'ar' => 'غواصان مبتسمان يتبادلان إشارة القلب فوق شعاب البحر الأحمر المرجانية أثناء غوصة هادئة بقيادة مرشدينا في شرم الشيخ.',
                'zh' => '两位面带笑容的潜水员在沙姆沙伊赫平静的导潜中，携手悬浮于生机勃勃的红海珊瑚礁上方。',
            ]),
            'alt'  => loc([
                'en' => 'Two smiling divers holding hands in a heart gesture above Red Sea coral reef with Sea College Dive Club, Sharm El Sheikh',
                'ru' => 'Два улыбающихся дайвера держатся за руки над коралловым рифом Красного моря с Sea College Dive Club, Шарм-эль-Шейх',
                'it' => 'Due subacquei sorridenti fanno il segno del cuore sopra la barriera corallina del Mar Rosso — Sea College Dive Club, Sharm El Sheikh',
                'pl' => 'Dwoje uśmiechniętych nurków tworzących serce nad rafą Morza Czerwonego — Sea College Dive Club, Szarm el-Szejk',
                'de' => 'Zwei lächelnde Taucher formen ein Herz über dem Korallenriff im Roten Meer — Sea College Dive Club, Scharm El-Scheich',
                'fr' => 'Deux plongeurs souriants formant un cœur au-dessus du récif de Mer Rouge — Sea College Dive Club, Charm el-Cheikh',
                'ar' => 'غواصان مبتسمان يشكلان قلباً بأيديهما فوق شعاب البحر الأحمر المرجانية — Sea College Dive Club، شرم الشيخ',
                'zh' => '两位微笑潜水员在红海珊瑚礁上方比心 — 沙姆沙伊赫 Sea College Dive Club',
            ]),
            'href' => page_link('/gallery', 'dec2026-clients'),
            'tag'  => loc([
                'en' => 'Dec 2026 · Red Sea',
                'ru' => 'Дек 2026 · Красное море',
                'it' => 'Dic 2026 · Mar Rosso',
                'pl' => 'Gru 2026 · Morze Czerwone',
                'de' => 'Dez 2026 · Rotes Meer',
                'fr' => 'Déc 2026 · Mer Rouge',
                'ar' => 'ديسمبر 2026 · البحر الأحمر',
                'zh' => '2026年12月 · 红海',
            ]),
        ],
        [
            'img'  => 'images/clients/sea-college-dive-club-sharm-el-sheikh-clients-diver-sea-college-anthias-dec2026-14.jpg',
            'w'    => 1400,
            'h'    => 788,
            't'    => loc([
                'en' => 'Anthias Reef Encounter — Dec 2026',
                'ru' => 'Встреча со стаей антиасов — дек 2026',
                'it' => 'Incontro con gli anthias sul reef — dic 2026',
                'pl' => 'Spotkanie z ławicą antiasów — gru 2026',
                'de' => 'Anthias-Riffbegegnung — Dez 2026',
                'fr' => 'Rencontre avec les anthias — déc 2026',
                'ar' => 'لقاء أسراب الأنثياس المرجانية — ديسمبر 2026',
                'zh' => '金花鲈鱼群珊瑚邂逅 — 2026年12月',
            ]),
            'd'    => loc([
                'en' => 'Guided small-group Red Sea reef diving surrounded by swarms of vibrant orange anthias fish.',
                'ru' => 'Погружения в малых группах с гидом на рифах Красного моря среди ярких стай оранжевых антиасов.',
                'it' => 'Immersioni guidate in piccoli gruppi sulla barriera del Mar Rosso circondati da banchi di anthias arancioni.',
                'pl' => 'Nurkowania z przewodnikiem w małych grupach nad rafami Morza Czerwonego w otoczeniu pomarańczowych antiasów.',
                'de' => 'Geführte Tauchgänge in kleinen Gruppen im Roten Meer, umgeben von leuchtend orangefarbenen Fahnenbarschen.',
                'fr' => 'Plongées guidées en petit groupe en Mer Rouge au milieu de bancs d’anthias orange éclatant.',
                'ar' => 'غوص في مجموعات صغيرة بقيادة مرشدينا فوق شعاب البحر الأحمر وسط أسراب أسماك الأنثياس البرتقالية الزاهية.',
                'zh' => '小团导潜穿行红海珊瑚礁，置身于成群绚丽的橙色金花鲈鱼之中。',
            ]),
            'alt'  => loc([
                'en' => 'Diver wearing Sea College Dive Club shirt hovering among orange anthias school — Sea College Dive Club, Sharm El Sheikh',
                'ru' => 'Дайвер в футболке Sea College Dive Club среди стаи оранжевых антиасов — Шарм-эль-Шейх',
                'it' => 'Subacqueo con maglia Sea College Dive Club tra un banco di anthias arancioni — Sharm El Sheikh',
                'pl' => 'Nurek w koszulce Sea College Dive Club wśród ławicy pomarańczowych antiasów — Szarm el-Szejk',
                'de' => 'Taucher im Sea College Dive Club Shirt inmitten orangefarbener Anthias — Scharm El-Scheich',
                'fr' => 'Plongeur portant le t-shirt Sea College Dive Club parmi des anthias orange — Charm el-Cheikh',
                'ar' => 'غواص يرتدي قميص Sea College Dive Club وسط سرب أسماك الأنثياس البرتقالية — شرم الشيخ',
                'zh' => '身穿 Sea College Dive Club 上衣的潜水员置身橙色金花鲈鱼群中 — 沙姆沙伊赫',
            ]),
            'href' => page_link('/gallery', 'dec2026-clients'),
            'tag'  => '4.9★ · 3,270+ Google',
        ],
        [
            'img'  => 'images/clients/sea-college-dive-club-sharm-el-sheikh-clients-diver-table-coral-fish-dec2026-10.jpg',
            'w'    => 1400,
            'h'    => 788,
            't'    => loc([
                'en' => 'Golden Table Coral — Dec 2026',
                'ru' => 'Золотой столовый коралл — дек 2026',
                'it' => 'Corallo a tavola dorato — dic 2026',
                'pl' => 'Złoty koralowiec stołowy — gru 2026',
                'de' => 'Goldene Tischkoralle — Dez 2026',
                'fr' => 'Corail table doré — déc 2026',
                'ar' => 'المرجان المنضدي الذهبي — ديسمبر 2026',
                'zh' => '金色桌形珊瑚 — 2026年12月',
            ]),
            'd'    => loc([
                'en' => 'Crystal-clear winter visibility along Sharm El Sheikh coral shelves with our PADI 5★ guides.',
                'ru' => 'Кристально чистая зимняя видимость вдоль коралловых террас Шарм-эль-Шейха с нашими гидами PADI 5★.',
                'it' => 'Visibilità invernale cristallina lungo le pareti di corallo di Sharm El Sheikh con le nostre guide PADI 5★.',
                'pl' => 'Krystaliczna zimowa widoczność wzdłuż półek koralowych Szarm el-Szejk z naszymi przewodnikami PADI 5★.',
                'de' => 'Glasklare Wintersicht entlang der Korallenplateaus von Scharm El-Scheich mit unseren PADI 5★ Guides.',
                'fr' => 'Visibilité hivernale cristalline le long des plateaux coralliens de Charm el-Cheikh avec nos guides PADI 5★.',
                'ar' => 'رؤية شتوية صافية على طول رفوف شرم الشيخ المرجانية برفقة مرشدي الـPADI المعتمدين من فئة 5 نجوم.',
                'zh' => '冬季沙姆沙伊赫珊瑚礁台地能见度澄澈，由我们的 PADI 5★ 教练团队全程导潜。',
            ]),
            'alt'  => loc([
                'en' => 'Scuba diver floating above golden table coral with darting red fish — Sea College Dive Club, Sharm El Sheikh',
                'ru' => 'Дайвер парит над золотым столовым кораллом с красными рыбками — Sea College Dive Club, Шарм-эль-Шейх',
                'it' => 'Subacqueo sopra un corallo a tavola dorato con pesci rossi — Sea College Dive Club, Sharm El Sheikh',
                'pl' => 'Nurek unoszący się nad złotym koralowcem stołowym z czerwonymi rybami — Sea College Dive Club, Szarm el-Szejk',
                'de' => 'Taucher schwebt über goldener Tischkoralle mit roten Fischen — Sea College Dive Club, Scharm El-Scheich',
                'fr' => 'Plongeur flottant au-dessus d’un corail table doré avec des poissons rouges — Sea College Dive Club, Charm el-Cheikh',
                'ar' => 'غواص يطفو فوق مرجان منضدي ذهبي مع أسماك حمراء — Sea College Dive Club، شرم الشيخ',
                'zh' => '潜水员悬浮于金色桌形珊瑚与红鱼群上方 — 沙姆沙伊赫 Sea College Dive Club',
            ]),
            'href' => page_link('/gallery', 'dec2026-clients'),
            'tag'  => loc([
                'en' => '25–35 m Clarity',
                'ru' => 'Видимость 25–35 м',
                'it' => 'Visibilità 25–35 m',
                'pl' => 'Widoczność 25–35 m',
                'de' => '25–35 m Sicht',
                'fr' => 'Visibilité 25–35 m',
                'ar' => 'رؤية 25–35 m',
                'zh' => '25–35 米能见度',
            ]),
        ],
        [
            'img'  => 'images/clients/sea-college-real-guests-padi-certificates-sharm.jpg',
            'w'    => 480,
            'h'    => 360,
            't'    => t('real_guest_1_t'),
            'd'    => t('real_guest_1_d'),
            'alt'  => t('real_guest_1_t') . ' — ' . SITE_NAME,
            'href' => page_link('/courses/padi-advanced-open-water-diver-sharm-el-sheikh'),
            'tag'  => 'PADI 5★',
        ],
    ];

    ob_start(); ?>
    <div class="real-guests<?= $dark ? ' real-guests--dark' : '' ?>">
      <div class="real-guests__head">
        <div>
          <span class="eyebrow">📸 <?= te('real_guests_eyebrow') ?></span>
          <h3><?= te('real_guests_title') ?></h3>
          <p><?= te('real_guests_sub') ?></p>
        </div>
        <a class="btn btn--detail btn--sm" href="<?= e(page_link('/gallery')) ?>"><?= te('real_guests_cta') ?> →</a>
      </div>
      <div class="cards cards--4 real-guests__grid">
        <?php foreach ($cards as $c): ?>
          <article class="pcard real-guest-card">
            <a class="pcard__media" href="<?= e($c['href']) ?>">
              <?= sc_picture($c['img'], $c['alt'], $c['w'], $c['h'], ['sizes' => '(max-width: 599px) 78vw, 230px']) ?>
              <span class="pcard__badge"><bdi dir="ltr"><?= e($c['tag']) ?></bdi></span>
            </a>
            <div class="pcard__body">
              <h4 class="pcard__title" dir="auto"><a class="pcard__link" href="<?= e($c['href']) ?>"><?= e($c['t']) ?></a></h4>
              <p class="pcard__desc" dir="auto"><?= e($c['d']) ?></p>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    </div>
    <?php
    return (string) ob_get_clean();
}

/**
 * Interactive Sharm El Sheikh Hotel Pickup Zone & Transfer Time Checker.
 * Confirms free air-conditioned resort pickup, displays drive time + morning window,
 * persists to localStorage (`sc_hotel`), and auto-fills booking/check-in hotel inputs + WhatsApp quotes.
 */
function render_hotel_pickup_checker(string $context = 'prices'): string
{
    static $seq = 0;
    $seq++;
    $hz = require ROOT_DIR . '/data/hotel_zones.php';
    $zonesJs = [];
    foreach ($hz['zones'] as $zKey => $z) {
        $zonesJs[$zKey] = [
            'label'  => loc($z['label']),
            'drive'  => loc($z['drive']),
            'pickup' => (string) $z['pickup'],
        ];
    }
    $hotelsJs = [];
    foreach ($hz['hotels'] as $h) {
        $hotelsJs[] = [
            'n' => (string) $h['name'],
            'z' => (string) $h['zone'],
            'o' => !empty($h['onsite']) ? 1 : 0,
            'k' => (string) ($h['kw'] ?? ''),
        ];
    }
    $cfgJson = e((string) json_encode([
        'context' => $context,
        'zones'   => $zonesJs,
        'hotels'  => $hotelsJs,
        'i18n'    => [
            'freeBadge'   => t('hc_free_badge'),
            'onsiteBadge' => t('hc_onsite_badge'),
        ],
    ], JSON_UNESCAPED_UNICODE));
    $listId = 'sc-hotel-list-' . $seq;
    $hTag = ($context === 'checkin') ? 'h2' : 'h3';

    ob_start();
    ?>
    <div class="hcheck card no-print hcheck--<?= e($context) ?>" data-hotel-checker="<?= $cfgJson ?>">
      <div class="hcheck__head">
        <span class="eyebrow">🚐 <?= te('hc_eyebrow') ?></span>
        <<?= $hTag ?> class="hcheck__title"><?= te('hc_title') ?></<?= $hTag ?>>
        <p class="hcheck__sub"><?= te('hc_sub') ?></p>
      </div>
      <div class="hcheck__bar">
        <input type="search" class="hcheck__input" list="<?= e($listId) ?>" data-hc-input placeholder="<?= te('hc_placeholder') ?>" aria-label="<?= te('hc_title') ?>" autocomplete="off">
        <button type="button" class="btn btn--ghost btn--sm" data-hc-clear hidden><?= te('hc_clear') ?></button>
        <datalist id="<?= e($listId) ?>">
          <?php foreach ($hz['hotels'] as $h): ?>
            <option value="<?= e($h['name']) ?>"><?= e($zonesJs[$h['zone']]['label'] ?? '') ?> (<?= e($zonesJs[$h['zone']]['drive'] ?? '') ?>)</option>
          <?php endforeach; ?>
        </datalist>
      </div>
      <div class="hcheck__zones" role="group" aria-label="<?= te('hc_zone_label') ?>">
        <?php foreach ($zonesJs as $zKey => $zInfo): ?>
          <button type="button" class="hcheck__zone" data-hc-zone="<?= e($zKey) ?>" aria-pressed="false">
            <span>📍 <?= e($zInfo['label']) ?></span>
            <small dir="ltr"><?= e($zInfo['drive']) ?></small>
          </button>
        <?php endforeach; ?>
      </div>
      <div class="hcheck__res" data-hc-result hidden aria-live="polite">
        <p class="hcheck__badge" data-hc-badge></p>
        <div class="hcheck__meta">
          <span class="hcheck__hotel-chip" data-hc-hotel-wrap hidden>🏨 <strong data-hc-hotel dir="auto"></strong></span>
          <span>🗺️ <?= te('hc_zone_label') ?>: <strong data-hc-zname dir="auto"></strong></span>
          <span>🚐 <?= te('hc_drive_label') ?>: <strong data-hc-drive dir="ltr"></strong></span>
          <span>🕗 <?= te('hc_pickup_label') ?>: <strong data-hc-pickup dir="ltr"></strong></span>
        </div>
        <small class="hcheck__saved"><?= te('hc_saved_note') ?></small>
      </div>
      <p class="hcheck__note"><?= te('hc_custom_note') ?></p>
    </div>
    <?php
    return (string) ob_get_clean();
}

