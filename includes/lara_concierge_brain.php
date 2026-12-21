<?php
/**
 * Lara — Human-Natural Multilingual Diver Concierge & Omnichannel Brain (v3).
 *
 * Key Safeguards:
 *   1) Strict Non-Customer & Ongoing-Chat Filter (`lara_should_skip_message`):
 *      Stays 100% silent (`should_reply = false`) on vendor/agency messages (reels/video/invoices),
 *      boat captains/partner dive centers, OTP codes, emoji/thank-you closings, and mid-thread chatter.
 *   2) Live Management Rules (`lara_fetch_sheet_instructions`) + Escalation Detector (`lara_detect_special_escalation`).
 *   3) Deterministic Post-LLM Operational Guardrails (`lara_enforce_operational_guardrails`):
 *      - Strips any internal AI chain-of-thought / scratchpads (`*(Wait, ...)*`, `<think>...</think>`, `[Internal note: ...]`).
 *      - Enforces Critical Rule 2: `M/Y Nizar` private boat rate is `€850`, and for ANY private boat/yacht inquiry
 *        between `24 Dec 2026` and `10 Jan 2027` (inclusive) across all 9 languages (`en, ar, ru, it, de, fr, pl, zh, es`),
 *        offers STRICTLY AND EXCLUSIVELY `M/Y Nizar` at `€850` (never `M/Y Omar 4`, `M/Y Oceano`, or private speedboats).
 *      - Scrubs hallucinated `+€10` boat lunch / `+€5` park fee double-charges on all-inclusive `€55`/`€30` shared snorkeling
 *        and all-inclusive `€70`/`€100` boat intro-dive packages.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/site_config.php';
require_once __DIR__ . '/live_prices.php';

/**
 * Load flat map of item_id => live EUR price from master catalog (with Google Sheet discounts applied).
 *
 * @return array<string, float>
 */
function lara_live_price_map(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $cache = [];
    if (!defined('LANG')) {
        define('LANG', 'en');
    }
    require_once __DIR__ . '/i18n_data.php';
    $cat = require dirname(__DIR__) . '/data/catalog.php';
    foreach ($cat as $c) {
        foreach ($c['groups'] as $g) {
            foreach ($g['items'] as $it) {
                if (isset($it['id'], $it['price'])) {
                    $cache[(string) $it['id']] = (float) $it['price'];
                }
            }
        }
    }
    return $cache;
}

function lara_eur(string $id, float $fallback): string
{
    $map = lara_live_price_map();
    $v = $map[$id] ?? $fallback;
    return '€' . (floor($v) == $v ? (string) (int) $v : number_format($v, 2, '.', ''));
}

/**
 * Detect guest language (`ar`, `ru`, `zh`, `pl`, `it`, `de`, `fr`, `es`, `en`).
 */
function lara_detect_language(string $text): string
{
    $t = trim($text);
    if ($t === '') {
        return 'en';
    }
    if (preg_match('/\p{Arabic}/u', $t)) {
        return 'ar';
    }
    if (preg_match('/\p{Cyrillic}/u', $t)) {
        return 'ru';
    }
    if (preg_match('/\p{Han}/u', $t)) {
        return 'zh';
    }
    $low = mb_strtolower($t, 'UTF-8');
    if (preg_match('/[ąćęłńśźż]|\b(dzień dobry|cześć|witam|ile kosztuje|nurkowanie|cena|ceny|prywatn\w*|łódź|jacht|grudnia|stycznia)\b/u', $low)) {
        return 'pl';
    }
    if (preg_match('/\b(ciao|buongiorno|buonasera|salve|quanto costa|prezzo|prezzi|immersioni|immersione|barca privata|capodanno|dicembre|gennaio)\b/u', $low)) {
        return 'it';
    }
    if (preg_match('/[äöüß]|\b(guten tag|hallo|tauchen|tauchkurs|was kostet|preis|preise|schnorcheln|privatboot|dezember|januar|silvester)\b/u', $low)) {
        return 'de';
    }
    if (preg_match('/\b(bonjour|bonsoir|salut|plongée|plongee|combien|tarif|tarifs|baptême|bateau privé|yacht privé|décembre|janvier|nouvel an)\b/u', $low)) {
        return 'fr';
    }
    if (preg_match('/[¿¡ñ]|\b(hola|buenos días|buenos dias|buenas|cuánto cuesta|cuanto cuesta|buceo|precios|barco privado|yate privado|diciembre|enero)\b/u', $low)) {
        return 'es';
    }
    return 'en';
}

/**
 * Detect messages where an automated dive concierge MUST stay silent (vendors, editors, captains,
 * OTP codes, polite closing acknowledgements, emoji-only reactions, or mid-conversation non-dive chatter).
 */
function lara_should_skip_message(string $text): bool
{
    $trim = trim($text);
    if ($trim === '') {
        return true;
    }
    // Pure emojis / punctuation
    $alphaNum = preg_replace('/[^\p{L}\p{N}]+/u', '', $trim);
    if ($alphaNum === '' || $alphaNum === null) {
        return true;
    }

    $low = mb_strtolower($trim, 'UTF-8');

    // 1. Internal operations, creative/video agencies, B2B marketplace cold follow-ups, boat captains, partner dive centers, OTPs, bot meta-comments
    if (preg_match('/\b(reels?|redo the videos?|competitor\'?s|auto-greeting|no rush|verification code|security reminder|captn|boat list|manifest|invoice|scubadreamer|willy diving|social media manager|content plans|automated bot|instagram more effectively|schools have already joined|list yours too|kitesurfing\.me)\b/u', $low)) {
        return true;
    }

    // 2. Short polite closings / acknowledgements / thank-you messages without a new question
    if (mb_strlen($trim, 'UTF-8') <= 80 && !str_contains($low, '?') && !str_contains($low, '؟') && !str_contains($low, '？')) {
        if (preg_match('/^(ok|okay|k|thanks|thank you|thx|ty|got it|sounds good|great|perfect|nice|cool|super|awesome|cheers|fine|noted|sure|inshallah|شكرا|شكراً|شكرا جزيلا|تمام|ماشي|حاضر|إن شاء الله|ان شاء الله|يعطيك العافية|спасибо|ок|хорошо|отлично|понял|поняла|grazie|perfetto|danke|alles klar|merci|super merci|dziękuję|dzieki|gracias|谢谢|多谢|好的|收到|没问题|明白了|辛苦了)[\s!.,。！🙏👍❤️😊☺️👌]*$/u', $low)) {
            return true;
        }
        if (preg_match('/(\b(thank you|thanks so much|many thanks|gracias por|grazie mille|vielen dank|merci beaucoup|большое спасибо|спасибо за|شكرا لك|شكراً لك|شكرا على|جزاك الله)\b|非常感谢|太感谢了)/u', $low)) {
            return true;
        }
    }

    // 3. Past-trip praise / review DMs ("Had an amazing day snorkelling... highly recommend") — don't pitch beginner prices!
    if (preg_match('/\b(had (a |an |the )?(wonderful|amazing|best|great) (time|day|experience)|highly recommend|special shoutout)\b/u', $low) && !str_contains($low, '?')) {
        return true;
    }

    // 4. Longer conversational messages (>= 9 words) that contain ZERO diving/tourism/booking/greeting signals
    $wordCount = count(preg_split('/\s+/u', $trim, -1, PREG_SPLIT_NO_EMPTY) ?: []);
    if ($wordCount >= 9) {
        $hasGuestSignal = (bool) preg_match('/(\b(dive|diving|scuba|snorkel|snorkelling|snorkeling|padi|open water|advanced|owd|aowd|dsd|intro|ras mohammed|ras mohamed|tiran|thistlegorm|white island|boat|yacht|speedboat|sharm|red sea|course|trip|tour|price|prices|cost|how much|book|booking|reserve|reservation|available|availability|hotel|pickup|pick up|transfer|check-in|checkin|passport|beginner|certified|nitrox|equipment|gear|marketing department|advertising|omar|oceano|nizar)\b|غوص|غطس|سنوركل|دورة|كورس|رحلة|رحلات|سعر|اسعار|أسعار|بكم|تكلفة|حجز|شرم|يخت|مركب|فندق|توصيل|مبتدئ|دايف|дайв|погруж|сноркл|курс|цен|стоим|сколько|шарм|яхт|отел|брон|immersion|prezz|corso|barca|nolegg|tauch|schnorchel|preis|boot|plong|tarif|bateau|nurkow|cen|ile kosztuje|prywatn|łódź|lodz|jacht|buceo|inmersi|barco|yate|cuánto|cuanto|precio|reserva|潜水|浮潜|价格|课程|预订|游艇|包船)/u', $low);
        if (!$hasGuestSignal) {
            return true;
        }
    }

    return false;
}

/**
 * Classify incoming customer message intent.
 */
function lara_classify_intent(string $text): string
{
    if (lara_should_skip_message($text)) {
        return 'skip';
    }
    $low = mb_strtolower(trim($text), 'UTF-8');
    if (preg_match('/(\b(refund|complaint|angry|scam|emergency|hospital|accident|cancel my paid)\b|استرداد|شكوى|طوارئ|возврат|жалоб|退款|投诉)/u', $low)) {
        return 'escalation';
    }
    if (preg_match('/(\b(marketing department|advertising opportunity|partnership|collaborat|influencer|media kit|press|b2b|tour operator|travel agency)\b|إدارة التسويق|تعاون إعلامي|شراكة)/u', $low)) {
        return 'partnership';
    }
    if (preg_match('/(\b(private boat|private yacht|yacht|speedboat|vip|charter|barca privata|yacht privato|privatboot|private yacht|bateau privé|yacht privé|prywatn\w*\s+(?:łódź|lodz|jacht)|barco privado|yate privado|omar\s*4|oceano|nizar)\b|مركب خاص|يخت خاص|لانش|لنش خاص|قارب خاص|яхт|частн|私人游艇|包船)/iu', $low)) {
        return 'private_boat';
    }
    if (preg_match('/(\b(open water|owd|advanced|aowd|padi course|rescue diver|divemaster|certification|license|licence|e-learning|bundle|corso|brevetto|tauchkurs|brevet)\b|كورس|دورة|رخصة|курс|сертификат|обучен|考证|课程)/u', $low)) {
        return 'courses';
    }
    if (preg_match('/(\b(first time|beginner|never dived|try dive|intro|discover scuba|dsd|bubblemaker|snorkel|snorkeling|snorkelling|white island|couple|non-diver|wife|husband|partner|principiante|prima volta|anfänger|schnorcheln|débutant)\b|أول مرة|مبتدئ|انترودايف|سنوركل|нович|первый раз|интро|сноркл|新手|体验潜|浮潜)/u', $low)) {
        return 'beginner';
    }
    if (preg_match('/(\b(ras mohammed|ras mohamed|tiran|thistlegorm|wreck|certified|dive pack|check dive|nitrox|10 dives|6 dives|daily diving)\b|رأس محمد|راس محمد|تيران|ثيسلجورم|غواص معتمد|рас мохаммед|тиран|тистлегорм|дейли|сертифицир|持证|穆罕默德|蒂朗)/u', $low)) {
        return 'certified';
    }
    if (preg_match('/(\b(pickup|pick up|transfer|hotel|zone|what time|morning|main gate)\b|توصيل|باص|فندق|موعد التحرك|трансфер|отел|во сколько|接送|酒店)/u', $low)) {
        return 'hotel_pickup';
    }
    if (preg_match('/(\b(check-in|checkin|passport|egp|usd|gbp|dollar|currency|exchange rate|cash|card|email address)\b|جنيه|دولار|جواز|عملة|فيزا|ايميل|بريد|паспорт|валют|доллар|фунт|护照|汇率)/u', $low)) {
        return 'checkin_currency';
    }
    return 'general';
}

/**
 * Match a mentioned Sharm hotel against the 6 pickup zones (`data/hotel_zones.php`).
 *
 * @return array{hotel:string,zone_name:string,window:string}|null
 */
function lara_match_hotel_zone(string $text): ?array
{
    $zonesFile = dirname(__DIR__) . '/data/hotel_zones.php';
    if (!is_file($zonesFile)) {
        return null;
    }
    $zones = require $zonesFile;
    if (!is_array($zones)) {
        return null;
    }
    $low = mb_strtolower($text, 'UTF-8');
    foreach ($zones as $z) {
        $win = (string) ($z['pickup_window'] ?? $z['window'] ?? '07:30–07:50');
        $zName = (string) ($z['name']['en'] ?? $z['title'] ?? $z['id'] ?? 'Sharm El Sheikh');
        foreach (($z['hotels'] ?? []) as $h) {
            $hName = is_array($h) ? (string) ($h['name'] ?? '') : (string) $h;
            if ($hName !== '' && mb_strlen($hName, 'UTF-8') >= 5 && str_contains($low, mb_strtolower($hName, 'UTF-8'))) {
                return ['hotel' => $hName, 'zone_name' => $zName, 'window' => $win];
            }
        }
    }
    return null;
}

function lara_lang_prefix(string $lang): string
{
    return in_array($lang, ['ru', 'it', 'pl', 'de', 'fr', 'ar', 'zh'], true) ? ('/' . $lang) : '';
}

/**
 * Determine whether an inquiry + reply touches a private boat / yacht charter in the
 * Critical Rule 2 Peak Holiday window (`24 Dec 2026 – 10 Jan 2027` inclusive).
 *
 * @param array<string, mixed> $context
 */
function lara_is_peak_holiday_private_boat_inquiry(string $userMessage, string $replyText = '', array $context = []): bool
{
    $ctxBlob = $userMessage
        . "\n" . (string) ($context['subject'] ?? '')
        . "\n" . (string) ($context['history_text'] ?? '');
    $combined = mb_strtolower($ctxBlob, 'UTF-8');
    $fullText = mb_strtolower($ctxBlob . "\n" . $replyText, 'UTF-8');

    // Must actually be asking about a private boat / yacht / charter (NOT shared boat snorkeling or PADI course)
    $asksSharedOnly = (bool) preg_match('/\b(shared[- ]+boat|shared[- ]+yacht|open\s+water\s+diver|padi\s+course|padi\s+open\s+water|aowd)\b/iu', $combined)
        && !preg_match('/\b(private[- ]+boat|private[- ]+yacht|private[- ]+charter|vs\s+private)\b/iu', $combined);
    if ($asksSharedOnly) {
        return false;
    }

    $isPrivateBoatTopic = (bool) preg_match(
        '/(?:private\s*(?:boat|yacht|charter)|omar\s*4|oceano|nizar|barca\s+privata|yacht\s+privato|privates?\s+boot|privatboot|private\s+yacht|bateau\s+priv[eé]|yacht\s+priv[eé]|prywatn\w*\s+(?:łódź|lodz|jacht)|barco\s+privado|yate\s+privado|частн\w*\s+(?:яхт|лодк|катер)|арендовать\s+.*?(?:яхт|omar|oceano)|يخت\s*خاص|مركب\s*خاص|لنش\s*خاص|قارب\s*خاص|عمر\s*4|أوشيانو|نيزار|私人(?:游艇|包船)|游艇包船|包船)/iu',
        $fullText
    );
    if (!$isPrivateBoatTopic) {
        return false;
    }

    // Explicit holiday keywords
    if (preg_match('/(?:\bchristmas\b|\bxmas\b|\bnew\s+year|\bnye\b|\bny2027\b|\bcapodanno\b|\bnatale\b|\bsilvester\b|\bweihnacht\w*\b|\bsylwest\w*\b|\bnouvel\s+an\b|\bno[eë]l\b|новый\s+год|новогод\w*|рождеств\w*|رأس\s*السنة|راس\s*السنة|الكريسماس|عيد\s*الميلاد|圣诞|新年|元旦|navidad|año\s+nuevo|nochevieja)/iu', $fullText)) {
        return true;
    }

    // ISO or numeric dates: Dec 24..31 or Jan 1..10
    if (preg_match('/\b2026[-\/.]12[-\/.](2[4-9]|3[01])\b/', $fullText)) {
        return true;
    }
    if (preg_match('/\b2027[-\/.]0?1[-\/.](0?[1-9]|10)\b/', $fullText)) {
        return true;
    }
    if (preg_match('/\b(2[4-9]|3[01])[-\/.]12(?:[-\/.]2026)?\b/', $fullText)) {
        return true;
    }
    if (preg_match('/\b(0?[1-9]|10)[-\/.]0?1(?:[-\/.]2027)?\b/', $fullText)) {
        return true;
    }

    $decNames = '(?:dec(?:ember)?|dic(?:embre)?|dez(?:ember)?|d[eé]c(?:embre)?|gru(?:dnia|dzień|dzien)|dic(?:iembre)?|декабр\w*|ديسمبر)';
    $janNames = '(?:jan(?:uary)?|gen(?:naio)?|jan(?:uar)?|janv(?:ier)?|sty(?:cznia|czeń|czen)|ene(?:ro)?|январ\w*|يناير)';

    if (preg_match('/(?:\b(2[4-9]|3[01])(?:\s*(?:st|nd|rd|th|\.|de|er))?\s+' . $decNames . '|' . $decNames . '\s+(2[4-9]|3[01])\b)/iu', $fullText)) {
        return true;
    }
    if (preg_match('/(?:\b(10|[1-9])(?:\s*(?:st|nd|rd|th|\.|de|er))?\s+' . $janNames . '|' . $janNames . '\s+(10|[1-9])(?!\d))/iu', $fullText)) {
        return true;
    }

    // Chinese date formats: 12月24日..31日, 1月1日..10日
    if (preg_match('/12\s*月\s*(2[4-9]|3[01])\s*[日号]?/u', $fullText) || preg_match('/(?:^|[^0-9])0?1\s*月\s*(10|[1-9])(?!\d)\s*[日号]?/u', $fullText)) {
        return true;
    }

    return false;
}

/**
 * Deterministic 9-language Critical Rule 2 Peak Holiday `M/Y Nizar` (€850) charter statement.
 */
function lara_peak_holiday_nizar_message(string $lang, bool $askedExcludedBoat = false): string
{
    $lc = strtolower(trim($lang));
    $templates = [
        'ar' => 'أهلاً بك في Sea College Dive Club بشرم الشيخ! خلال فترة الذروة وعطلة الأعياد (24 ديسمبر 2026 – 10 يناير 2027)، يخت M/Y Omar 4 ويخت M/Y Oceano غير متاحين للرحلات الخاصة، واليخت الوحيد المتاح للإيجار الخاص هو اليخت الفاخر M/Y Nizar فقط بسعر €850 لليوم الكامل شاملاً الكابتن والطاقم والتصاريح والانتقالات الخاصة المكيفة (€0 عربون أونلاين).',
        'ru' => 'Здравствуйте! Вас приветствует Sea College Dive Club (Шарм-эль-Шейх). В праздничный период с 24 декабря 2026 по 10 января 2027 яхты M/Y Omar 4 и M/Y Oceano недоступны; для частной аренды предлагается только моторная яхта люкс M/Y Nizar по цене €850 за полный день (включая команду, разрешения и индивидуальный трансфер, €0 предоплаты).',
        'it' => 'Ciao da Sea College Dive Club (Sharm El Sheikh)! Nel periodo festivo dal 24 dicembre 2026 al 10 gennaio 2027 M/Y Omar 4 e M/Y Oceano non sono disponibili: per il noleggio privato offriamo solo ed esclusivamente lo yacht di lusso M/Y Nizar a €850 per l\'intera giornata (equipaggio, permessi e transfer privato inclusi, €0 acconto online).',
        'de' => 'Hallo vom Sea College Dive Club in Sharm El Sheikh! Im Festtagszeitraum vom 24. Dezember 2026 bis 10. Januar 2027 sind M/Y Omar 4 und M/Y Oceano nicht verfügbar — für private Bootscharter bieten wir ausschließlich unsere 28m-Luxusyacht M/Y Nizar für €850 pro Tag an (inkl. Crew, Genehmigungen & Privattransfer, €0 Anzahlung).',
        'fr' => 'Bonjour de Sea College Dive Club à Charm el-Cheikh ! Pendant la période des fêtes du 24 décembre 2026 au 10 janvier 2027, M/Y Omar 4 et M/Y Oceano sont indisponibles : nous proposons uniquement le yacht privé de luxe M/Y Nizar au tarif de €850 la journée complète (équipage, permis et transfert privé inclus, €0 acompte).',
        'pl' => 'Cześć z Sea College Dive Club w Sharm El Sheikh! W okresie świąteczno-noworocznym (24 grudnia 2026 – 10 stycznia 2027) łodzie M/Y Omar 4 i M/Y Oceano są niedostępne — na prywatny czarter oferujemy tylko luksusowy jacht M/Y Nizar w cenie €850 za cały dzień (załoga, pozwolenia i prywatny transfer w cenie, €0 zaliczki).',
        'zh' => '您好，欢迎联系沙姆沙伊赫 Sea College Dive Club！在 2026年12月24日至2027年1月10日节日高峰期间，M/Y Omar 4 与 M/Y Oceano 不可预订；私人包船仅提供 28米豪华游艇 M/Y Nizar，全天价格为 €850（含船长船员、许可及酒店专车接送，€0 线上定金）。',
        'es' => '¡Hola desde Sea College Dive Club en Sharm El Sheikh! Durante la temporada festiva del 24 de diciembre de 2026 al 10 de enero de 2027, M/Y Omar 4 y M/Y Oceano no están disponibles; para barco privado ofrecemos únicamente el yate de lujo M/Y Nizar por €850 el día completo (tripulación, permisos y traslado privado incluidos, €0 depósito).',
        'en' => 'Welcome to Sea College Dive Club in Sharm El Sheikh! For private boat charters during our peak holiday window (24 December 2026 – 10 January 2027), M/Y Omar 4 and M/Y Oceano are not available — we offer exclusively our 28m luxury motor yacht M/Y Nizar at €850 for the full day (including Captain, crew, fuel, permits, snorkeling gear, and private A/C Sharm hotel transfers, €0 online deposit).',
    ];
    return $templates[$lc] ?? $templates['en'];
}

function lara_rule2_applies(string $replyText, string $userMessage, array $context = [], bool $strict = false): bool
{
    return lara_is_peak_holiday_private_boat_inquiry($userMessage, $replyText, $context);
}

function lara_rule2_statement(string $lang): string
{
    return lara_peak_holiday_nizar_message($lang, false);
}

function lara_rule2_offpeak_note(string $lang, string $pBoat10 = '€550'): string
{
    return match (strtolower(trim($lang))) {
        'ar' => "(خارج فترة 24 ديسمبر – 10 يناير، تبدأ اليخوت الخاصة من {$pBoat10}، ويخت M/Y Nizar بسعر €850.)",
        'ru' => "(Вне периода 24 декабря – 10 января частные яхты начинаются от {$pBoat10}, а M/Y Nizar — €850.)",
        'it' => "(Fuori dal periodo 24 dicembre – 10 gennaio, gli yacht privati partono da {$pBoat10} e M/Y Nizar è €850.)",
        'de' => "(Außerhalb des Zeitraums 24. Dez. – 10. Jan. starten private Yachten ab {$pBoat10}, M/Y Nizar liegt bei €850.)",
        'fr' => "(Hors période 24 déc. – 10 janv., nos yachts privés débutent à {$pBoat10} et M/Y Nizar est à €850.)",
        'pl' => "(Poza okresem 24 grudnia – 10 stycznia prywatne jachty zaczynają się od {$pBoat10}, a M/Y Nizar kosztuje €850.)",
        'zh' => "（在 12月24日–1月10日以外的平季日期，私人游艇 {$pBoat10} 起，M/Y Nizar 为 €850。）",
        'es' => "(Fuera del periodo del 24 de diciembre al 10 de enero, los yates privados comienzan desde {$pBoat10} y M/Y Nizar cuesta €850.)",
        default => "(Outside 24 December – 10 January, standard private yachts start from {$pBoat10}, and M/Y Nizar is €850.)",
    };
}

/**
 * Deterministic Post-LLM & Template Sanitizer enforcing:
 *   1. Zero internal AI chain-of-thought / scratchpad leaks (`*(Wait, ...)*`, `<think>...</think>`, `[Internal note: ...]`).
 *   2. `M/Y Nizar` private charter rate is always `€850` (never legacy `€650` / `€700`).
 *   3. Zero double-charging of `+€10` boat lunch or `+€5` marine park supplements on all-inclusive `€55`/`€30`
 *      shared-boat snorkeling and all-inclusive `€70`/`€100` boat intro-dive packages.
 *   4. Critical Rule 2 (`24 Dec 2026 – 10 Jan 2027` inclusive): strictly ONLY `M/Y Nizar` at `€850` for private boats
 *      across all 9 languages (`en, ar, ru, it, de, fr, pl, zh, es`).
 *
 * @param array<string, mixed> $context
 */
function lara_enforce_operational_guardrails(string $replyText, string $userMessage, string $lang = 'en', array $context = []): string
{
    $effLang = strtolower(trim($lang !== '' ? $lang : lara_detect_language($userMessage)));
    $clean = $replyText;

    // 1) Strip internal AI chain-of-thought / scratchpads / self-talk
    $clean = (string) preg_replace('/<\s*think(?:ing)?\s*>.*?<\s*\/\s*think(?:ing)?\s*>/isu', '', $clean);
    $clean = (string) preg_replace('/\*\(\s*wait\b.*?\)\*/isu', '', $clean);
    $clean = (string) preg_replace('/\(\s*wait\s*,\s*let\s+me\b.*?\)/isu', '', $clean);
    $clean = (string) preg_replace('/\[\s*(?:internal\s+note|scratchpad)\s*:.*?\]/isu', '', $clean);
    $clean = (string) preg_replace('/\(\s*note\s+to\s+self\s*:.*?\)/isu', '', $clean);

    // 2) Ensure M/Y Nizar private charter rate is always €850 (never legacy €650 / €700)
    if (preg_match('/\bnizar\b|نيزار|نزار|низар|尼扎尔/iu', $clean . ' ' . $userMessage)) {
        $clean = (string) preg_replace('/((?:M\/Y\s*)?Nizar[^\n€]{0,60})€\s*(?:650|700)\b/iu', '${1}€850', $clean);
        $clean = (string) preg_replace('/€\s*(?:650|700)\b([^\n]{0,40}(?:M\/Y\s*)?Nizar)/iu', '€850${1}', $clean);
    }

    // 3) Scrub hallucinated +€10 boat lunch / +€5 park fee double-charges on all-inclusive €55/€30 snorkeling
    //    and all-inclusive boat intro-dive packages (€70 / €100), then correct any inflated "Total" line.
    $ctxBlob = $userMessage . ' ' . $clean;
    $isAllInclusive = (bool) preg_match('/\bsnorkel|\bintro\s*dives?\b|\btry\s*scuba\b|\bdiscover\s*scuba\b/iu', $ctxBlob)
        && !preg_match('/\b(certified\s+diver|6\s+guided|guided\s+boat\s+dives|dive\s+pack|padi\s+open\s+water|private\s+yacht|private\s+boat)\b/iu', $ctxBlob);
    if ($isAllInclusive) {
        $lines = preg_split("/\r?\n/", $clean) ?: [];
        $kept = [];
        $dropped = 0;
        foreach ($lines as $ln) {
            if (preg_match('/(?:plus|\+)\s*€\s*(?:10|5)\b|€\s*(?:10|5)\s*\/\s*(?:person|pax|day)|×\s*€\s*(?:10|5)\s*=\s*€\s*\d+/iu', $ln)) {
                $dropped++;
                continue;
            }
            $kept[] = $ln;
        }
        if ($dropped > 0) {
            $subtotal = 0;
            foreach ($kept as $ln) {
                if (!preg_match('/^\s*(?:[*#-]+\s*)?total\b/iu', $ln)) {
                    if (preg_match('/=\s*€\s*(\d+)/u', $ln, $sm)) {
                        $subtotal += (int) $sm[1];
                    } elseif (preg_match('/\bis\s+€\s*(\d+)\b/iu', $ln, $sm2)) {
                        $subtotal += (int) $sm2[1];
                    }
                }
            }
            $final = [];
            foreach ($kept as $ln) {
                if (preg_match('/^\s*(?:[*#-]+\s*)?total\b/iu', $ln)) {
                    if ($subtotal > 0) {
                        $final[] = 'Total: €' . $subtotal . ' (all-inclusive)';
                    }
                    continue;
                }
                $final[] = $ln;
            }
            $kept = $final;
        }
        $clean = implode("\n", $kept);
    }

    // 4) Enforce Critical Rule 2: 24 Dec 2026 – 10 Jan 2027 ONLY M/Y Nizar at €850
    if (lara_is_peak_holiday_private_boat_inquiry($userMessage, $clean, $context)) {
        $hasBadBoatOrPrice = (bool) preg_match(
            '/\b(?:omar\s*4|oceano|speed\s*-?\s*boat)\b|عمر\s*4|أمار\s*4|أوشيانو|омар\s*4|океано|катер|لنش\s*سريع|قارب\s*سريع|motoscaf|schnellboot|hors-bord|motorówk|\blancha|快艇|(?:€|eur\s*)\s*(?:550|650|900|1[.,]?100|75|150|225)\b|\b(?:550|650|900|1[.,]?100|75|150|225)\s*(?:€|eur)\b/iu',
            $clean
        );
        $hasNizar850 = (bool) preg_match('/\bnizar\b|نيزار|نزار|низар|尼扎尔/iu', $clean)
            && (str_contains($clean, '850') || str_contains($clean, '٨٥٠'));

        if ($hasBadBoatOrPrice || !$hasNizar850) {
            $mentionsComparison = (bool) preg_match('/shared[- ]+boat|option\s*2/iu', $clean . ' ' . $userMessage);
            $nizarBlock = lara_peak_holiday_nizar_message($effLang, true);
            if ($mentionsComparison && (preg_match('/€\s*55\b/', $clean) || preg_match('/shared[- ]+boat\s+snorkel/iu', $userMessage))) {
                $clean = $nizarBlock . "\n\nShared Boat Snorkeling (all-inclusive with hot buffet lunch, transfers & Ras Mohammed / Tiran park permit): €55 per adult (2 adults = €110) / €30 per child.";
            } else {
                $clean = $nizarBlock;
            }
        }
    }

    $clean = (string) preg_replace('/[ \t]{2,}/u', ' ', $clean);
    $clean = (string) preg_replace("/\n{3,}/", "\n\n", $clean);
    return trim($clean);
}

/**
 * Fetch live operational rules & escalation manager phones from the `Lara_Instructions` Google Sheet tab.
 * Cached locally for 5 minutes (300s) in storage/lara_instructions_cache.json so replies stay fast & resilient.
 *
 * @return array{rules_text:string,manager_phones:string[],count:int}
 */
function lara_fetch_sheet_instructions(bool $forceRefresh = false): array
{
    static $memCache = null;
    if (!$forceRefresh && is_array($memCache)) {
        return $memCache;
    }

    $defaultPhone = defined('WHATSAPP_OPERATIONS_NUMBER') && WHATSAPP_OPERATIONS_NUMBER !== ''
        ? (string) preg_replace('/\D+/', '', (string) WHATSAPP_OPERATIONS_NUMBER)
        : '201114567886';
    $fallback = ['rules_text' => '', 'manager_phones' => [$defaultPhone], 'count' => 0];

    $storageBase = defined('LEADS_STORAGE_DIR') ? LEADS_STORAGE_DIR : ((defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__)) . '/storage');
    $cacheFile = $storageBase . '/lara_instructions_cache.json';
    if (!$forceRefresh && is_file($cacheFile) && (time() - (int) @filemtime($cacheFile)) < 300) {
        $cached = json_decode((string) @file_get_contents($cacheFile), true);
        if (is_array($cached) && isset($cached['rules_text'])) {
            $memCache = $cached;
            return $cached;
        }
    }

    // Hermetic E2E safety: if outbound HTTPS proxy is routing to mock environment without docs.google.com, fail open cleanly in <=1.5s
    $sheetId = '1ItvQGWnrHwnSbyGDoGNtV2CkVwNJXIyU_aaIFxIOGbc';
    $csvUrl  = 'https://docs.google.com/spreadsheets/d/' . $sheetId . '/gviz/tq?tqx=out:csv&sheet=Lara_Instructions';
    $ch = curl_init($csvUrl);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_CONNECTTIMEOUT => 2,
        CURLOPT_TIMEOUT        => 3,
    ]);
    $csv = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($code !== 200 || trim($csv) === '') {
        if (is_file($cacheFile)) {
            $stale = json_decode((string) @file_get_contents($cacheFile), true);
            if (is_array($stale) && isset($stale['rules_text'])) {
                $memCache = $stale;
                return $stale;
            }
        }
        $memCache = $fallback;
        return $fallback;
    }

    $lines = preg_split('/\r\n|\n|\r/', trim($csv)) ?: [];
    $today = gmdate('Y-m-d');
    $rules = [];
    $managers = [];

    foreach ($lines as $idx => $line) {
        if ($idx === 0 || trim($line) === '') {
            continue;
        }
        $cols = str_getcsv($line);
        $ruleId    = trim((string) ($cols[0] ?? ''));
        $active    = strtoupper(trim((string) ($cols[1] ?? '')));
        $category  = trim((string) ($cols[2] ?? ''));
        $validFrom = trim((string) ($cols[3] ?? ''));
        $validTo   = trim((string) ($cols[4] ?? ''));
        $instr     = trim((string) ($cols[5] ?? ''));

        if (!in_array($active, ['YES', 'TRUE', '1', 'ON'], true) || $instr === '') {
            continue;
        }
        if ($validFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $validFrom) && $today < $validFrom) {
            continue;
        }
        if ($validTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $validTo) && $today > $validTo) {
            continue;
        }

        if (stripos($category, 'Escalation Manager') !== false || $ruleId === 'R07') {
            if (preg_match_all('/\b\d{10,15}\b/', $instr, $m)) {
                foreach ($m[0] as $ph) {
                    $managers[$ph] = true;
                }
            }
            continue;
        }

        $tag = $category !== '' ? "[{$category}] " : '';
        $rules[] = "- {$tag}{$instr}";
    }

    $mgrList = !empty($managers) ? array_keys($managers) : [$defaultPhone];
    $result = [
        'rules_text'     => implode("\n", $rules),
        'manager_phones' => $mgrList,
        'count'          => count($rules),
    ];

    @mkdir(dirname($cacheFile), 0775, true);
    @file_put_contents($cacheFile, json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
    $memCache = $result;
    return $result;
}

/**
 * Detect when a guest asks for a discount, special offer, group rate, or custom special request
 * that must be escalated to Sea College management ("Lara inquiring").
 */
function lara_detect_special_escalation(string $text): ?string
{
    $low = mb_strtolower(trim($text), 'UTF-8');
    if ($low === '') {
        return null;
    }
    if (preg_match('/(discount|special offer|best price|lower price|cheaper|promo code|coupon|group rate|group discount|negotiate|خصم|تخفيض|عرض خاص|سعر خاص|أرخص|ارخص|скидк|спецпредложен|дешевле|sconto|offerta speciale|rabat|zniżk|rabatt|sonderangebot|réduction|remise|offre spéciale|折扣|优惠|便宜|descuento|oferta especial)/iu', $low)) {
        return 'discount_or_offer';
    }
    if (preg_match('/(special request|custom request|birthday cake|wedding|proposal|honeymoon|wheelchair|private chef|champagne|طلب خاص|عيد ميلاد|شهر عسل|особый запрос|день рождения|richiesta speciale|sonderwunsch|demande spéciale|特殊要求|petición especial)/iu', $low)) {
        return 'special_request';
    }
    return null;
}

/**
 * Call Gemini Flash when `GEMINI_API_KEY` is configured so Lara genuinely understands the guest's
 * exact question & conversation history and writes a natural 2–4 sentence human response.
 *
 * @param array<int, array{role:string,text:string}> $history
 * @return array{should_reply:bool,lang:string,intent:string,urgent_human:bool,reply:string,via_ai?:bool}|null
 */
function lara_call_gemini(string $guestMessage, string $channel, string $guestName, array $history): ?array
{
    if (!defined('GEMINI_API_KEY') || GEMINI_API_KEY === '') {
        return null;
    }
    $pIntroShore1 = lara_eur('dsd-quick-reef', 30);
    $pIntroBoat1  = lara_eur('dsd-quick-boat', 70);
    $pIntroBoat2  = lara_eur('dsd-2-boat', 100);
    $pDsd         = lara_eur('dsd', 85);
    $pOwd         = lara_eur('owd', 400);
    $pAowd        = lara_eur('aowd', 350);
    $pNitrox      = lara_eur('nitrox', 145);
    $pStars       = lara_eur('bundle-stars', 500);
    $pMega        = lara_eur('bundle-mega', 600);
    $pDive2       = lara_eur('dive-2', 85);
    $pDive6       = lara_eur('dive-6', 210);
    $pDive10      = lara_eur('dive-10', 350);
    $pThistle     = lara_eur('sup-thistlegorm', 150);
    $pSnorkel     = lara_eur('snork-ras-adult', 55);
    $pBoat10      = lara_eur('private-1-5', 550);

    $matchedZone = lara_match_hotel_zone($guestMessage);
    $zoneHint = $matchedZone
        ? "Matched guest hotel: {$matchedZone['hotel']} ({$matchedZone['zone_name']}, pickup {$matchedZone['window']} AM outside main hotel gate by main road)."
        : "6 Sharm hotel pickup zones between 07:20–08:10 AM (exact pickup confirmed 16:30 afternoon before, outside main hotel gate by main road).";

    $sheetPack = lara_fetch_sheet_instructions();
    $liveRulesBlock = $sheetPack['rules_text'] !== ''
        ? "\n\nLIVE MANAGEMENT INSTRUCTIONS (FROM LARA_INSTRUCTIONS SHEET — STRICTLY OBEY THESE OVER EVERYTHING ELSE):\n" . $sheetPack['rules_text']
        : '';

    $escType = lara_detect_special_escalation($guestMessage);
    $escHint = $escType !== null
        ? "\n\nURGENT ESCALATION NOTICE: This guest is asking for a discount, special offer, or special request ({$escType}). Set `urgent_human` to true. Politely tell them you are forwarding their special request to our management team right now and will get back to them shortly — NEVER promise an unauthorized discount."
        : '';

    $histLines = [];
    foreach (array_slice($history, -6) as $turn) {
        $r = ($turn['role'] ?? 'guest') === 'lara' ? 'Lara' : 'Guest';
        $histLines[] = "{$r}: " . trim((string) ($turn['text'] ?? ''));
    }
    $histBlock = !empty($histLines) ? ("Recent conversation history:\n" . implode("\n", $histLines) . "\n\n") : '';

    $waPromptDisp = defined('WHATSAPP_DISPLAY') ? WHATSAPP_DISPLAY : '+20 10 33991525';
    $sysPrompt = <<<SYS
You are Lara, the warm, real-person Diver Concierge at Sea College Dive Club (Official PADI 5-Star Dive Resort in Sharm El Sheikh, Egypt; website https://seacollegediveclub.com, email info@seacollegediveclub.com, WhatsApp {$waPromptDisp}).

CRITICAL HUMAN RULES:
1. First decide `should_reply`: set `should_reply` to FALSE if the message is from a supplier/video editor/agency, boat captain, partner dive center, OTP/system alert, a simple "thanks/ok/emoji" closing, or an ongoing internal business chat unrelated to customer diving/snorkeling/courses.
2. Sound 100% like a warm, attentive human concierge texting a guest — NEVER dump a big price menu unless they ask generally "what are your prices?". Answer ONLY what the guest specifically asked in 2 to 4 short, natural sentences!
3. NEVER use Markdown asterisks (`*` or `**`) and NEVER output internal scratchpads or self-talk (`*(Wait...)*`) — write clean plain text only.
4. If `Recent conversation history` shows you already greeted the guest, DO NOT repeat "Hello! Welcome to Sea College Dive Club, this is Lara" — continue the conversation naturally!
5. Reply natively in the guest's language (`en`, `ar`, `ru`, `it`, `pl`, `de`, `fr`, `zh`, `es`) and include at most ONE relevant website link (`https://seacollegediveclub.com/<lang>/prices#dive-calculator` or `/check-in` or `/diving-courses-sharm-el-sheikh`; omit `/<lang>` for English/Spanish). Do NOT include a WhatsApp link if channel is already `whatsapp`.

VERIFIED FACTS & EUR PRICES (zero hidden marina fees; max 4 divers per PADI guide):
- Beginners: House Reef Intro {$pIntroShore1}, Full-Day Yacht + 1 Intro Dive {$pIntroBoat1} (2 Intro Dives {$pIntroBoat2}, 100% all-inclusive of yacht, buffet lunch, park ticket, gear & transfers — NEVER add +€10 boat or +€5 park!), PADI DSD {$pDsd}, White Island & Ras Mohammed Snorkeling Yacht {$pSnorkel} adult / €30 child (100% all-inclusive — NEVER add +€10 boat or +€5 park!).
- PADI Courses: Open Water {$pOwd}, Advanced {$pAowd}, Nitrox {$pNitrox}, Stars Bundle (OWD+Nitrox) {$pStars}, Mega Bundle (OWD+AOWD) {$pMega} (courses & bundles include FREE full scuba equipment rental; +€85/course PADI manual/cert fee).
- Certified Divers: 2 dives {$pDive2}, 6 dives {$pDive6}, 10 dives {$pDive10} (+€10/day boat lunch, +€5/day park, +€25/day full gear incl. wetsuit if needed), SS Thistlegorm +{$pThistle}. Divers with a logged dive <6 months ago skip Check Dive.
- Private Boats: 🚨 MANDATORY PEAK HOLIDAY RULE (24 Dec 2026 – 10 Jan 2027 inclusive): For ANY private boat trip between 24 December 2026 and 10 January 2027, offer ONLY M/Y Nizar at €850/boat — strictly DO NOT offer M/Y Omar 4, M/Y Oceano, speedboats, or any other boat for private trips during those dates! (M/Y Nizar private boat rate is €850; outside 24 Dec – 10 Jan, standard private yachts start from {$pBoat10} and RIB speedboats from €75.)
- Currency: Official prices in EUR (€0 online deposit); guests may pay EUR, USD, GBP, or EGP (cash or card) on arrival at bank rate.
- Transfers: {$zoneHint}{$liveRulesBlock}{$escHint}

Return ONLY valid JSON matching:
{"should_reply": true, "lang": "en", "intent": "courses|beginner|certified|private_boat|hotel_pickup|checkin_currency|partnership|escalation|general|skip", "urgent_human": false, "reply": "..."}
SYS;

    $userPrompt = "Channel: {$channel}\nSender display name: {$guestName}\n{$histBlock}Latest message from sender:\n{$guestMessage}";

    $payloadJson = json_encode([
        'systemInstruction' => ['parts' => [['text' => $sysPrompt]]],
        'contents'          => [['role' => 'user', 'parts' => [['text' => $userPrompt]]]],
        'generationConfig'  => [
            'temperature'      => 0.35,
            'maxOutputTokens'  => 1200,
            'responseMimeType' => 'application/json',
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $baseApi = rtrim((string) sc_env('GEMINI_API_BASE_URL', 'https://generativelanguage.googleapis.com'), '/');
    $models = ['gemini-3.5-flash-lite', 'gemini-flash-lite-latest', 'gemini-3.1-flash-lite', 'gemini-flash-latest'];
    $raw = '';
    $code = 0;
    foreach ($models as $model) {
        $url = $baseApi . '/v1beta/models/' . $model . ':generateContent?key=' . rawurlencode(GEMINI_API_KEY);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS     => $payloadJson,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT        => 8,
        ]);
        $raw = (string) curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code === 200 && $raw !== '') {
            break;
        }
    }

    if ($code !== 200 || $raw === '') {
        return null;
    }
    $outer = json_decode($raw, true);
    $jsonText = '';
    foreach (($outer['candidates'][0]['content']['parts'] ?? []) as $part) {
        if (empty($part['thought']) && isset($part['text']) && is_string($part['text'])) {
            $jsonText = $part['text'];
        }
    }
    if ($jsonText === '') {
        return null;
    }
    $parsed = json_decode($jsonText, true);
    if (!is_array($parsed) || !isset($parsed['should_reply'])) {
        return null;
    }
    $replyClean = trim(str_replace('**', '', (string) ($parsed['reply'] ?? '')));
    $should = (bool) $parsed['should_reply'] && $replyClean !== '';

    return [
        'should_reply' => $should,
        'lang'         => (string) ($parsed['lang'] ?? lara_detect_language($guestMessage)),
        'intent'       => (string) ($parsed['intent'] ?? ($should ? 'general' : 'skip')),
        'urgent_human' => (bool) ($parsed['urgent_human'] ?? false),
        'reply'        => $replyClean,
        'via_ai'       => true,
    ];
}

/**
 * Generate Lara's reply + structured metadata.
 *
 * Every reply (Gemini AI or deterministic fallback) is passed through
 * `lara_enforce_operational_guardrails()` so internal monologue, Rule 2 peak-holiday boat violations,
 * and all-inclusive double-charges can never reach a guest.
 *
 * @param array<int, array{role:string,text:string}> $history
 * @return array{should_reply:bool,lang:string,intent:string,urgent_human:bool,reply:string,via_ai?:bool,escalation_type?:string}
 */
function lara_generate_reply(string $guestMessage, string $channel = 'messenger', string $guestName = '', array $history = []): array
{
    $plan = lara_generate_reply_core($guestMessage, $channel, $guestName, $history);
    if (!empty($plan['should_reply']) && trim((string) ($plan['reply'] ?? '')) !== '') {
        $histCtx = [];
        foreach (array_slice($history, -4) as $turn) {
            if (($turn['role'] ?? '') !== 'lara') {
                $histCtx[] = (string) ($turn['text'] ?? '');
            }
        }
        $plan['reply'] = lara_enforce_operational_guardrails(
            (string) $plan['reply'],
            $guestMessage,
            (string) ($plan['lang'] ?? lara_detect_language($guestMessage)),
            ['history_text' => implode("\n", $histCtx)]
        );
        if (trim($plan['reply']) === '') {
            $plan['should_reply'] = false;
        }
    }
    return $plan;
}

/**
 * Raw reply generator (Gemini AI or deterministic fallback) BEFORE operational guardrails.
 *
 * @param array<int, array{role:string,text:string}> $history
 * @return array{should_reply:bool,lang:string,intent:string,urgent_human:bool,reply:string,via_ai?:bool,escalation_type?:string}
 */
function lara_generate_reply_core(string $guestMessage, string $channel = 'messenger', string $guestName = '', array $history = []): array
{
    // 1. Hard guard against internal/vendor/captain/closing/non-customer messages
    if (lara_should_skip_message($guestMessage)) {
        return [
            'should_reply' => false,
            'lang'         => lara_detect_language($guestMessage),
            'intent'       => 'skip',
            'urgent_human' => false,
            'reply'        => '',
        ];
    }

    $escType = lara_detect_special_escalation($guestMessage);

    // 2. Try real conversational AI (Gemini Flash) if configured
    $aiPlan = lara_call_gemini($guestMessage, $channel, $guestName, $history);
    if ($aiPlan !== null) {
        if ($escType !== null) {
            $aiPlan['urgent_human']    = true;
            $aiPlan['escalation_type'] = $escType;
        }
        return $aiPlan;
    }

    // 3. Clean, concise, zero-asterisk human fallback (only answers what was asked — never repeats!)
    $lang = lara_detect_language($guestMessage);
    $intent = lara_classify_intent($guestMessage);
    $lp = lara_lang_prefix($lang);
    $base = SITE_URL . $lp;
    $waUrl = 'https://wa.me/' . WHATSAPP_NUMBER;
    $waDisp = defined('WHATSAPP_DISPLAY') ? WHATSAPP_DISPLAY : '+20 10 33991525';
    $isWaChan = str_starts_with($channel, 'whatsapp');
    $waLineEn = $isWaChan ? '' : "\nWhatsApp: {$waDisp} ({$waUrl})";
    $waLineAr = $isWaChan ? '' : "\nواتساب مباشر: {$waUrl}";
    $waLineRu = $isWaChan ? '' : "\nWhatsApp: {$waUrl}";

    $isHandle = (bool) preg_match('/[._0-9]/', $guestName);
    $cleanName = $isHandle ? '' : trim((string) preg_replace('/[^\p{L}\s\'-]/u', '', $guestName));
    $firstName = $cleanName !== '' ? explode(' ', $cleanName)[0] : '';

    $pIntroShore1 = lara_eur('dsd-quick-reef', 30);
    $pIntroBoat1  = lara_eur('dsd-quick-boat', 70);
    $pIntroBoat2  = lara_eur('dsd-2-boat', 100);
    $pDsd         = lara_eur('dsd', 85);
    $pOwd         = lara_eur('owd', 400);
    $pAowd        = lara_eur('aowd', 350);
    $pNitrox      = lara_eur('nitrox', 145);
    $pStars       = lara_eur('bundle-stars', 500);
    $pMega        = lara_eur('bundle-mega', 600);
    $pDive2       = lara_eur('dive-2', 85);
    $pDive6       = lara_eur('dive-6', 210);
    $pDive10      = lara_eur('dive-10', 350);
    $pThistle     = lara_eur('sup-thistlegorm', 150);
    $pSnorkel     = lara_eur('snork-ras-adult', 55);
    $pBoat10      = lara_eur('private-1-5', 550);

    $wrapEsc = static function (array $res) use ($escType): array {
        if ($escType !== null) {
            $res['urgent_human']    = true;
            $res['escalation_type'] = $escType;
        }
        return $res;
    };

    if ($intent === 'escalation') {
        $msg = match ($lang) {
            'ar' => "أهلاً بك، معك لارا من Sea College Dive Club. تم تحويل رسالتك فوراً لمدير العمليات للرد عليك بشكل شخصي ومباشر الآن." . $waLineAr,
            'ru' => "Здравствуйте! Это Лара, Sea College Dive Club. Я сразу передала ваше сообщение старшему менеджеру — мы свяжемся с вами в ближайшие минуты." . $waLineRu,
            default => "Hi" . ($firstName ? " {$firstName}" : "") . ", this is Lara at Sea College Dive Club. I have passed your message directly to our Operations Manager so we can assist you personally right away." . $waLineEn,
        };
        return $wrapEsc(['should_reply' => true, 'lang' => $lang, 'intent' => $intent, 'urgent_human' => true, 'reply' => $msg]);
    }

    if ($intent === 'partnership') {
        $msg = match ($lang) {
            'ar' => "أهلاً بك من Sea College Dive Club بشرم الشيخ! للتواصل مع إدارة التسويق والشراكات، يسعدنا استقبال التفاصيل عبر البريد الرسمي info@seacollegediveclub.com وسيرد عليك مدير التسويق مباشرة." . $waLineAr,
            default => "Hi" . ($firstName ? " {$firstName}" : "") . "! Thanks for reaching out to Sea College Dive Club. Please send your marketing or partnership proposal to our Marketing Director at info@seacollegediveclub.com and our team will get right back to you." . $waLineEn,
        };
        return $wrapEsc(['should_reply' => true, 'lang' => $lang, 'intent' => $intent, 'urgent_human' => false, 'reply' => $msg]);
    }

    // Critical Rule 2: peak-window-aware private boat answer in all 9 languages
    if ($intent === 'private_boat' || lara_is_peak_holiday_private_boat_inquiry($guestMessage, '', [])) {
        $isPeak = lara_is_peak_holiday_private_boat_inquiry($guestMessage, '', []);
        $ask = match ($lang) {
            'ar' => 'ما هو التاريخ المطلوب وعدد الضيوف واسم الفندق؟',
            'ru' => 'На какую дату, сколько гостей и какой у вас отель?',
            'it' => 'Per quale data, quanti ospiti e in quale hotel soggiornate?',
            'de' => 'Für welches Datum, wie viele Gäste und welches Hotel?',
            'fr' => 'Pour quelle date, combien de personnes et quel hôtel ?',
            'pl' => 'Na jaki dzień, ile osób i z jakiego hotelu?',
            'zh' => '请问您的出行日期、人数和入住酒店？',
            'es' => '¿Para qué fecha, cuántas personas y en qué hotel se alojan?',
            default => 'Which date are you looking at, for how many guests, and which hotel are you staying at?',
        };
        $body = lara_peak_holiday_nizar_message($lang, $isPeak) . ($isPeak ? '' : (' ' . lara_rule2_offpeak_note($lang, $pBoat10)));
        $waLine = $lang === 'ar' ? $waLineAr : ($lang === 'ru' ? $waLineRu : $waLineEn);
        $reply = "{$body}\n{$ask}\n{$base}/snorkeling-and-boats-sharm-el-sheikh" . $waLine;
        return $wrapEsc(['should_reply' => true, 'lang' => $lang, 'intent' => 'private_boat', 'urgent_human' => false, 'reply' => $reply]);
    }

    if ($lang === 'ar') {
        $reply = match ($intent) {
            'beginner' => "أهلاً بك في Sea College Dive Club بشرم الشيخ! معك لارا 🌊\nللمبتدئين بدون أي خبرة سابقة مع مدرب خاص: غطسة الشاطئ {$pIntroShore1}، أو رحلة يخت شاملة الغداء والمعدات وتذكرة المحمية مع غطسة تعريفية {$pIntroBoat1} (غطستان {$pIntroBoat2})، ورحلة سنوركلينج وايت آيلاند {$pSnorkel}.\nما هو موعد زيارتك واسم الفندق وعدد الأفراد؟\n{$base}/prices#dive-calculator" . $waLineAr,
            'courses' => "أهلاً بك في Sea College Dive Club (مركز بادي PADI 5 نجوم بشرم الشيخ)! معك لارا 🤿\nدورة PADI Open Water بـ {$pOwd}، ودورة Advanced بـ {$pAowd}، وباقة OWD+Nitrox (Stars) بـ {$pStars}، وباقة OWD+AOWD (Mega) بـ {$pMega}.\nمتى تصلون إلى شرم الشيخ وكم عدد الأفراد؟\n{$base}/diving-courses-sharm-el-sheikh" . $waLineAr,
            'certified' => "أهلاً بك في Sea College Dive Club بشرم الشيخ! معك لارا 🤿\nللغواصين المعتمدين (حد أقصى 4 غواصين لكل مرشد): غطستان {$pDive2}، 6 غطسات {$pDive6}، 10 غطسات {$pDive10}، وحطام Thistlegorm +{$pThistle}.\nما هي تواريخ رحلتك ومستوى شهادتك واسم الفندق؟\n{$base}/prices#dive-calculator" . $waLineAr,
            default => "أهلاً وسهلاً بك في Sea College Dive Club بشرم الشيخ! معك لارا 🌊\nيسعدني مساعدتك — أخبرني فقط هل تبحث عن غطس للمبتدئين، غوص للمعتمدين، دورة بادي PADI، أم رحلة سنوركلينج، وما هو موعد رحلتك؟\nيمكنك أيضاً مشاهدة الأسعار الشاملة هنا: {$base}/prices#dive-calculator" . $waLineAr,
        };
        return $wrapEsc(['should_reply' => true, 'lang' => $lang, 'intent' => $intent, 'urgent_human' => false, 'reply' => $reply]);
    }

    if ($lang === 'ru') {
        $reply = match ($intent) {
            'beginner' => "Здравствуйте! Это Лара, Sea College Dive Club (Шарм-эль-Шейх) 🌊\nДля новичков без опыта индивидуально 1-на-1 с русскоязычным инструктором: с берега {$pIntroShore1}, яхта всё включено + 1 дайв {$pIntroBoat1} (2 дайва {$pIntroBoat2}), снорклинг Белый остров {$pSnorkel} (€0 предоплаты, оплата на месте в € или $).\nВ какие даты вы в Шарме и сколько вас человек?\n{$base}/prices#dive-calculator" . $waLineRu,
            'courses' => "Здравствуйте! Это Лара, Sea College Dive Club (PADI 5★, Шарм-эль-Шейх) 🤿\nКурс PADI Open Water на русском — {$pOwd}, Advanced — {$pAowd}, Stars (OWD+Nitrox) — {$pStars}, Mega (OWD+AOWD) — {$pMega} (€0 предоплаты, оплата на месте в € или $).\nПодскажите ваши даты в Шарме?\n{$base}/diving-courses-sharm-el-sheikh" . $waLineRu,
            'certified' => "Здравствуйте! Это Лара, Sea College Dive Club 🤿\nДля сертифицированных дайверов (макс. 4 дайвера на гида): 2 дайва {$pDive2}, 6 дайвов {$pDive6}, 10 дайвов {$pDive10}, рэк Thistlegorm +{$pThistle}.\nКакие у вас даты, уровень сертификата и отель?\n{$base}/prices#dive-calculator" . $waLineRu,
            default => "Здравствуйте! Это Лара, Sea College Dive Club в Шарм-эль-Шейхе 🌊\nС радостью помогу! Подскажите, вас интересует пробный дайвинг для новичков, пакеты для сертифицированных, курс PADI на русском или снорклинг на яхте, и в какие даты?\nВсе цены и калькулятор: {$base}/prices#dive-calculator" . $waLineRu,
        };
        return $wrapEsc(['should_reply' => true, 'lang' => $lang, 'intent' => $intent, 'urgent_human' => false, 'reply' => $reply]);
    }

    if ($lang === 'zh') {
        $reply = match ($intent) {
            'beginner' => "您好" . ($firstName ? " {$firstName}" : "") . "！我是沙姆沙伊赫 Sea College 五星潜店的客服 Lara 🌊\n零基础体验潜水（1对1专属教练）：门前珊瑚礁岸潜 {$pIntroShore1}，大游艇一价全包体验 1潜 {$pIntroBoat1} / 2潜 {$pIntroBoat2}，拉斯穆罕默德白岛浮潜 {$pSnorkel}（€0定金，到店支持美金/欧元现金）。请问您的出行日期和入住酒店？\n{$base}/prices#dive-calculator" . $waLineEn,
            'courses' => "您好" . ($firstName ? " {$firstName}" : "") . "！我是 Sea College（PADI 五星潜店）客服 Lara 🤿\n支持简体中文 PADI 官方 eLearning 电子教材：OW 考证 {$pOwd}，AOW 进阶 {$pAowd}，OW+高氧套餐 {$pStars}，OW+AOW 连报 {$pMega}（€0定金，支持电子邮箱或 WhatsApp 确认）。请问您计划哪几天来？\n{$base}/diving-courses-sharm-el-sheikh" . $waLineEn,
            'certified' => "您好" . ($firstName ? " {$firstName}" : "") . "！我是 Sea College 客服 Lara 🤿\n持证船潜严格限每导潜最多 4 人（6个月内有潜记免测潜）：2潜 {$pDive2}，6潜 {$pDive6}（€35/潜），10潜 {$pDive10}，二战沉船 Thistlegorm +{$pThistle}。请问您的日期、证书等级和酒店？\n{$base}/prices#dive-calculator" . $waLineEn,
            default => "您好" . ($firstName ? " {$firstName}" : "") . "！我是沙姆沙伊赫 Sea College Dive Club 的客服 Lara 🌊\n请问您计划哪几天来、一共几位，想了解新手体验潜（{$pIntroShore1}/{$pIntroBoat1}）、持证船潜（6潜 {$pDive6}）还是中文教材 PADI 考证（OW {$pOwd}）？（支持 €0 定金预订及美金/欧元到店支付）\n中文实时报价：{$base}/prices#dive-calculator" . $waLineEn,
        };
        return $wrapEsc(['should_reply' => true, 'lang' => $lang, 'intent' => $intent, 'urgent_human' => false, 'reply' => $reply]);
    }

    if (in_array($lang, ['it', 'de', 'fr', 'pl', 'es'], true)) {
        $reply = match ($lang) {
            'it' => "Ciao" . ($firstName ? " {$firstName}" : "") . "! Sono Lara del Sea College Dive Club a Sharm El Sheikh 🌊\nDimmi pure in quali date sarai a Sharm, in quanti siete e se cercate prova sub / Battesimo del Mare ({$pIntroShore1}/{$pIntroBoat1}), pacchetti immersioni (6 imm. {$pDive6}), corso sub PADI ({$pOwd}) o escursione Ras Mohammed ({$pSnorkel})!\nPreventivo rapido: {$base}/prices#dive-calculator" . $waLineEn,
            'de' => "Hallo" . ($firstName ? " {$firstName}" : "") . "! Hier ist Lara vom Sea College Dive Club in Sharm El Sheikh 🌊\nSag mir gern eure Reisedaten, Personenanzahl und ob ihr Schnuppertauchen (ab {$pIntroShore1}/{$pIntroBoat1}), Tauchpakete (6er {$pDive6}) oder einen PADI Tauchschein ({$pOwd}) plant!\nPreisrechner: {$base}/prices#dive-calculator" . $waLineEn,
            'fr' => "Bonjour" . ($firstName ? " {$firstName}" : "") . " ! Ici Lara du Sea College Dive Club à Charm el-Cheikh 🌊\nDites-moi vos dates, le nombre de personnes et si vous cherchez un baptême débutant ({$pIntroShore1}/{$pIntroBoat1}), un forfait plongée (6 pl. {$pDive6}) ou un cours PADI ({$pOwd}) !\nTarifs : {$base}/prices#dive-calculator" . $waLineEn,
            'pl' => "Cześć" . ($firstName ? " {$firstName}" : "") . "! Tu Lara z Sea College Dive Club w Sharm El Sheikh 🌊\nNapisz proszę w jakich terminach jesteście w Sharm, ile osób i czy interesuje Was intro nurkowe ({$pIntroShore1}/{$pIntroBoat1}), pakiet dla certyfikowanych (6 nurk. {$pDive6}) czy kurs PADI po polsku ({$pOwd})!\nCennik: {$base}/prices#dive-calculator" . $waLineEn,
            default => "¡Hola" . ($firstName ? " {$firstName}" : "") . "! Soy Lara de Sea College Dive Club en Sharm El Sheikh 🌊\nCuéntame en qué fechas vienes, cuántas personas sois y si buscáis bautismo para principiantes ({$pIntroShore1}/{$pIntroBoat1}), buceo certificado (6 inmersiones {$pDive6}) o curso PADI ({$pOwd}).\nPrecios: " . SITE_URL . "/prices#dive-calculator" . $waLineEn,
        };
        return $wrapEsc(['should_reply' => true, 'lang' => $lang, 'intent' => $intent, 'urgent_human' => false, 'reply' => $reply]);
    }

    // Concise, natural English responses answering ONLY the specific topic asked
    $hi = "Hi" . ($firstName ? " {$firstName}" : "") . "! This is Lara at Sea College Dive Club in Sharm El Sheikh 🌊";

    if ($intent === 'hotel_pickup') {
        $matched = lara_match_hotel_zone($guestMessage);
        $zoneLine = $matched
            ? "For {$matched['hotel']} ({$matched['zone_name']}), morning pickup is usually {$matched['window']} AM outside the main hotel gate by the main road."
            : "We pick up from all Sharm El Sheikh hotels between 07:20–08:10 AM outside the main hotel gate (exact time is confirmed at 16:30 the day before).";
        $reply = "{$hi}\n{$zoneLine}\nWhich hotel are you staying at and which date would you like to join us?" . $waLineEn;
        return $wrapEsc(['should_reply' => true, 'lang' => $lang, 'intent' => $intent, 'urgent_human' => false, 'reply' => $reply]);
    }

    if ($intent === 'checkin_currency') {
        $lowMsg = mb_strtolower($guestMessage, 'UTF-8');
        if (str_contains($lowMsg, 'email')) {
            $reply = "{$hi}\nOur official email address is info@seacollegediveclub.com (and direct WhatsApp is {$waDisp}). Let me know how I can help!";
            return $wrapEsc(['should_reply' => true, 'lang' => $lang, 'intent' => $intent, 'urgent_human' => false, 'reply' => $reply]);
        }
        $reply = "{$hi}\nAll official prices are in EUR, and you can pay in EUR, USD, GBP, or EGP (cash or card) at dive morning's official bank rate. For Coastguard boat permits and gear sizes, you can complete quick online check-in here: {$base}/check-in" . $waLineEn;
        return $wrapEsc(['should_reply' => true, 'lang' => $lang, 'intent' => $intent, 'urgent_human' => false, 'reply' => $reply]);
    }

    if ($intent === 'beginner') {
        $reply = "{$hi}\nNo prior experience needed at all — our PADI instructors guide you 1-on-1! Quick House Reef Intro Dive is {$pIntroShore1}, Full-Day Yacht with 1 Intro Dive & lunch is {$pIntroBoat1} (2 dives {$pIntroBoat2}, all-inclusive), or White Island Snorkeling Yacht is {$pSnorkel} all-inclusive.\nWhich dates are you in Sharm and how many of you are joining?\n{$base}/prices#dive-calculator" . $waLineEn;
        return $wrapEsc(['should_reply' => true, 'lang' => $lang, 'intent' => $intent, 'urgent_human' => false, 'reply' => $reply]);
    }

    if ($intent === 'courses') {
        $reply = "{$hi}\nOur PADI Open Water course is {$pOwd}, Advanced Open Water is {$pAowd}, Nitrox is {$pNitrox}, or the Stars OWD+Nitrox bundle is {$pStars} (small groups, max 4 students per PADI instructor, free full gear rental included).\nWhich dates will you be in Sharm El Sheikh?\n{$base}/diving-courses-sharm-el-sheikh" . $waLineEn;
        return $wrapEsc(['should_reply' => true, 'lang' => $lang, 'intent' => $intent, 'urgent_human' => false, 'reply' => $reply]);
    }

    if ($intent === 'certified') {
        $reply = "{$hi}\nFor certified divers we keep groups small (max 4 divers per PADI guide): 2 boat dives {$pDive2}, 6 dives {$pDive6}, 10 dives {$pDive10}, and SS Thistlegorm {$pThistle} (plus if you dived within 6 months, just send a dive log photo to skip the Check Dive!).\nWhat are your Sharm dates, cert level, and hotel?\n{$base}/prices#dive-calculator" . $waLineEn;
        return $wrapEsc(['should_reply' => true, 'lang' => $lang, 'intent' => $intent, 'urgent_human' => false, 'reply' => $reply]);
    }

    $reply = "{$hi}\nHappy to help! Are you looking for beginner intro dives, certified daily diving, a PADI course, or a snorkeling yacht — and which dates are you in Sharm?\nYou can also check live packages anytime here: {$base}/prices#dive-calculator" . $waLineEn;
    return $wrapEsc(['should_reply' => true, 'lang' => $lang, 'intent' => $intent, 'urgent_human' => false, 'reply' => $reply]);
}

/**
 * Generate a fast, native-language Public Reply + Private Reply DM for Facebook & Instagram
 * Post/Reel/Ad comments (high-intent ad leads like "Price?", "Info", "السعر؟", "Prezzo?", "Цена?").
 *
 * Both `public_reply` and `private_dm` pass through `lara_enforce_operational_guardrails()` so peak-holiday
 * private yacht comments (`24 Dec – 10 Jan`) deterministically quote ONLY `M/Y Nizar` at `€850`.
 *
 * @return array{should_reply:bool,lang:string,intent:string,public_reply:string,private_dm:string}
 */
function lara_generate_comment_reply(string $commentText, string $platform = 'facebook', string $authorName = '', string $postContext = ''): array
{
    $trim = trim($commentText);
    if ($trim === '' || lara_should_skip_message($trim)) {
        return ['should_reply' => false, 'lang' => 'en', 'intent' => 'skip', 'public_reply' => '', 'private_dm' => ''];
    }

    // Ignore pure @mention tags with no question (e.g. "@friend1 @friend2" or "@followers")
    $withoutMentions = trim((string) preg_replace('/@[a-zA-Z0-9._-]+/u', '', $trim));
    if ($withoutMentions === '' || preg_replace('/[^\p{L}\p{N}]+/u', '', $withoutMentions) === '') {
        return ['should_reply' => false, 'lang' => 'en', 'intent' => 'skip', 'public_reply' => '', 'private_dm' => ''];
    }

    $lang   = lara_detect_language($trim);
    $intent = lara_classify_intent($trim);
    $first  = trim(explode(' ', trim($authorName))[0] ?? '');
    if (preg_match('/[._0-9]/', $first)) {
        $first = '';
    }
    $base   = rtrim(SITE_URL, '/') . lara_lang_prefix($lang);
    $waDisp = defined('WHATSAPP_DISPLAY') ? WHATSAPP_DISPLAY : '+20 10 33991525';

    // If the comment asks about a private boat in the 24 Dec – 10 Jan peak holiday window, answer directly with M/Y Nizar €850!
    if (lara_is_peak_holiday_private_boat_inquiry($trim, '', ['subject' => $postContext])) {
        $nizarMsg = lara_enforce_operational_guardrails(lara_peak_holiday_nizar_message($lang, true), $trim, $lang);
        return [
            'should_reply' => true,
            'lang'         => $lang,
            'intent'       => 'private_boat',
            'public_reply' => $nizarMsg,
            'private_dm'   => $nizarMsg,
        ];
    }

    $pIntroShore1 = lara_eur('dsd-quick-reef', 30);
    $pDive2       = lara_eur('dive-2', 85);
    $pOwd         = lara_eur('owd', 400);
    $pSnorkel     = lara_eur('snork-ras-adult', 55);

    $hi = $first !== '' ? "{$first}" : '';
    $publicByLang = [
        'ar' => ($hi !== '' ? "أهلاً {$hi}! " : 'أهلاً بك! ') . "🌊 منورنا في Sea College Dive Club (شرم الشيخ)! الغطسة التعريفية تبدأ من {$pIntroShore1} ورحلات يخت رأس محمد/الجزيرة البيضاء {$pSnorkel} شامل الغداء والانتقالات وتذكرة المحمية بدون أي رسوم مخفية. بعتنالك كل التفاصيل في الرسايل الخاصة، أو كلمنا واتساب مباشرة: {$waDisp} 🤿",
        'it' => ($hi !== '' ? "Ciao {$hi}! " : 'Ciao! ') . "🌊 Benvenuto a Sea College Dive Club (PADI 5★, Sharm)! Battesimo sub da {$pIntroShore1}, immersioni brevettati da {$pDive2} (max 4 sub per guida) e yacht White Island {$pSnorkel} tutto incluso. Ti abbiamo inviato i dettagli in DM — o scrivici su WhatsApp: {$waDisp} 🤿",
        'ru' => ($hi !== '' ? "Здравствуйте, {$hi}! " : 'Здравствуйте! ') . "🌊 Sea College Dive Club (PADI 5★, Шарм)! Пробное погружение от {$pIntroShore1}, дайвинг для сертифицированных от {$pDive2} (макс. 4 дайвера на гида), яхта Белый остров {$pSnorkel} всё включено. Отправили подробности в личные сообщения, или пишите в WhatsApp: {$waDisp} 🤿",
        'de' => ($hi !== '' ? "Hallo {$hi}! " : 'Hallo! ') . "🌊 Willkommen beim Sea College Dive Club (PADI 5★, Sharm)! Schnuppertauchen ab {$pIntroShore1}, Tauchpakete ab {$pDive2} (max. 4 Taucher/Guide), White Island Boot {$pSnorkel} all-inclusive. Alle Details sind gerade per DM raus — oder direkt per WhatsApp: {$waDisp} 🤿",
        'fr' => ($hi !== '' ? "Bonjour {$hi} ! " : 'Bonjour ! ') . "🌊 Bienvenue chez Sea College Dive Club (PADI 5★, Sharm) ! Baptême dès {$pIntroShore1}, plongées certifiées dès {$pDive2} (max 4 plongeurs/guide), yacht Île Blanche {$pSnorkel} tout compris. Détails envoyés en MP, ou WhatsApp : {$waDisp} 🤿",
        'pl' => ($hi !== '' ? "Cześć {$hi}! " : 'Cześć! ') . "🌊 Sea College Dive Club (PADI 5★, Sharm)! Intro nurkowanie od {$pIntroShore1}, nurkowania certyfikowane od {$pDive2} (maks. 4 osoby na przewodnika), jacht White Island {$pSnorkel} all-inclusive. Szczegóły wysłaliśmy w wiadomości prywatnej lub WhatsApp: {$waDisp} 🤿",
        'zh' => ($hi !== '' ? "您好 {$hi}！" : '您好！') . "🌊 欢迎联系沙姆沙伊赫 Sea College Dive Club（PADI 五星度假村）！体验潜水 {$pIntroShore1} 起，持证潜水 {$pDive2} 起（每名教练最多带4人），白岛游艇一价全包 {$pSnorkel}。详情已私信发送，或直接加 WhatsApp：{$waDisp} 🤿",
        'es' => ($hi !== '' ? "¡Hola {$hi}! " : '¡Hola! ') . "🌊 ¡Bienvenido a Sea College Dive Club (PADI 5★, Sharm)! Bautizo desde {$pIntroShore1}, buceo certificado desde {$pDive2} (máx. 4 buzos/guía) y yate White Island {$pSnorkel} todo incluido. Te enviamos los detalles por mensaje privado o escríbenos por WhatsApp: {$waDisp} 🤿",
    ];
    $publicReply = $publicByLang[$lang] ?? (
        ($hi !== '' ? "Hi {$hi}! " : 'Hi! ')
        . "🌊 Welcome to Sea College Dive Club (PADI 5★, Sharm El Sheikh)! Intro dives start from {$pIntroShore1}, certified boat dives from {$pDive2} (max 4 divers/guide), PADI Open Water {$pOwd}, and White Island snorkeling yacht {$pSnorkel} all-inclusive — zero hidden fees! We just sent you the full details in your DMs, or message us on WhatsApp: {$waDisp} 🤿"
    );
    $publicReply = lara_enforce_operational_guardrails($publicReply, $trim, $lang);

    $dmPrompt = $postContext !== '' ? "[Comment on {$platform} ad/post: {$postContext}] {$trim}" : $trim;
    $dmPlan   = lara_generate_reply($dmPrompt, $platform === 'instagram' ? 'instagram' : 'messenger', $authorName, []);
    $privateDm = !empty($dmPlan['reply']) ? (string) $dmPlan['reply'] : ($publicReply . "\n{$base}/prices#dive-calculator");
    $privateDm = lara_enforce_operational_guardrails($privateDm, $trim, $lang);

    return [
        'should_reply' => true,
        'lang'         => $lang,
        'intent'       => $intent,
        'public_reply' => $publicReply,
        'private_dm'   => $privateDm,
    ];
}
