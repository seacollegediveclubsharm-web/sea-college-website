<?php
/**
 * Lara — Human-Natural Multilingual Diver Concierge & Meta Inbox Brain (v2).
 *
 * Key Safeguards Against Robotic / Duplicate / Irrelevant Replies:
 *   1) Strict Non-Customer & Ongoing-Chat Filter (`lara_should_skip_message`):
 *      Stays 100% silent (`should_reply = false`) on vendor/agency messages (reels/video/invoices),
 *      boat captains/partner dive centers, OTP codes, emoji/thank-you closings, and mid-thread chatter.
 *   2) Optional Real AI Understanding (`GEMINI_API_KEY` -> Gemini 2.5 Flash):
 *      Reads multi-turn conversation history + live EUR prices & hotel pickup zones, answering ONLY
 *      the guest's specific question in 2–4 warm, human sentences with zero robotic templates.
 *   3) Clean, Short Human Fallback (when `GEMINI_API_KEY` is empty):
 *      Zero broken `**` markdown asterisks; concise 3–4 line human answers tailored to the exact topic.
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
    $low = str_replace(["\u{2019}", "\u{2018}", "\u{02BC}", "\u{2032}", "\u{FF07}"], "'", mb_strtolower($t, 'UTF-8'));
    $plLexBody = '\b(dzie[ńn]\s+dobry|cze[śs][ćc]|witam|ile\s+(?:koszt\w*|za|dni|os[óo]b|trwa\w*|godzin\w*|czasu)|trwa\w*|godzin\w*|pytani[aeu]|zapyt\w*|na\s+czym\s+polega|potrzebn[yaei]\w*|potrzebuj[ęe]\w*|wakacj\w*|urlop(?:y|[óo]w|em|ie|u|ach)?|chcial\w*|mam\s+pytanie|mamy\s+pytanie|odbywa\s+si[ęe]|zaczyna\s+si[ęe]|miejsc[ae]?|dwoch|dw[óo]ch|trzech|czterech|(?:o|na|za)\s+kurs|(?:jaka|ile|podaj)\s+(?:jest\s+)?cena|cena\s+(?:za|kursu|nurkowania|intro|w\s+sharm)|nurkow\w*|ceny|szcz[ęe][śs]liwego|nowy\s+rok|nowego\s+roku|sylwester|zestaw\w*\s+startow\w*|prosz[ęe]|dzi[ęe]kuj[ęe]|dzi[ęe]ki|jaki(?:e|ego|s|ch|m|ej)?|jaka|dla|polec(?:a(?:m|my|sz|cie|j[ąa]|[ćc]|n[yae]\w*)?|i(?:[ćc]|sz|my|cie)?|e[ńn]|eni[aeu])|pocz[ąa]tkuj\w*|chc[ęe]|chcemy|chcia[łl]\w*|chcieli(?:by[śs]my|[śs]my)?|szukam|szukamy|kurs(?:u|y|em|ie|ach|[óo]w)|po\s+polsku|polskim|polskiego|polsk(?:i|a|ie|im|ego|u)|czy|macie|robicie|prowadzicie|oferujecie|organizujecie|mo[żz]na|mog[ęe]|mo[żz]emy|zrobi[ćc]|do[śs]wiadczeni\w*|bez\s+do[śs]wiadczenia|nigdy\s+nie|pierwszy\s+raz|interesuje\s+mnie|interesuje\s+nas|mamy|w\s+planach|planuj\w*|rezerwuj\w*|zaczyn\w*|przysz[łl]\w*|tygodni\w*|ten\s+kurs|nasz\w*|kt[óo]r(?:y|a|e|ego|ych)|odbi[óo]r|kt[óo]rej|hotelu|zapis\w*|zarezerwow\w*|gdzie|kiedy|p[łl]atno[śs]\w*|kart[aąęy]\s+(?:kredytow\w*|p[łl]atnicz\w*|debetow\w*)|na\s+[łl]odzi|zwrot(?:u|y|[óo]w)?(?:\s+pieni[eę]dzy)?|pieni[aąeę]dz\w*|oddaj\w*|odda[ćc]|odzyska[ćc]|zwr[óo][ćc](?:i[ćc]|\w*)|kwot\w*|zaliczk\w*|wp[łl]at\w*|przedp[łl]at\w*|wycieczk\w*|odwo[łl]an\w*|reklamacj\w*|skarg\w*|oszust\w*|szpital|wypad(?:ek|ku|ki|k[óo]w)?|osoba|osoby|os[óo]b|w\s+(?:sharm|egipcie|styczni\w*|lutym|marcu|kwietni\w*|maju|czerwcu|lipcu|sierpniu|wrze[śs]ni\w*|pa[źz]dziernik\w*|listopad\w*|grudni\w*))\b';
    $plUnambigPattern = '/[ąćęłńśźż]|' . $plLexBody . '/u';
    $itPattern = '/(?:^ciao\s*!+\s*$|^(?:ciao|salve)\b[,!\s]+(?:a\s+tutti|lara\b|ragazz[ie]|vorrei|vorremmo|vogliamo|sono|siamo|ho|abbiamo|avete|potete|quanto|posso|possiamo|grazie|per\s+favore|scus[ai]|mi\s+chiamo|cerco|cerchiamo|prenot\w*|immersion\w*|cors[oi]|prezz[oi]|info\b|informazion\w*))|\b(buongiorno|buon\s+pomeriggio|buonasera|salve|c\'[èe]|disponibilit[àa]|noleggi(?:are|o|amo)|affitt(?:are|o|iamo)|gommon[ei]|motoscaf[oi]|catamaran[oi]|luned[ìi]|marted[ìi]|mercoled[ìi]|gioved[ìi]|venerd[ìi]|sabato|domenica|(?:per\s+\d+\s+|\d+\s+)(?:adulti|bambin[oi])|buon\s+capodanno|capodanno|buon\s+anno|vorrei|vorremmo|vogliamo|cerchiamo|ci\s+piacerebbe|quanto\s+cost\w*|prezzo|prezzi|immersion[ei]|battesimo|subacque\w*|sub\s+(?:certificat[oi]|brevettat[oi])|non\s+(?:sono|siamo|ho|ha|abbiamo|hanno)|(?:la|una|mia|nostra|senza)\s+tessera|tessera\s+(?:padi|ssi|sub\w*|open\s+water)|pacchett\w*|principianti|(?:per(?:\s+un)?|da|sono(?:\s+un)?)\s+principiante|grazie|per\s+favore|info\s+su(?:i|gli|lle|l)?|cors[oi]|avete|potete|potrei|fate\s+(?:corsi|immersioni|escursioni|uscite|sub)|posso|possiamo|siamo|prenotare|gennaio|febbraio|aprile|maggio|giugno|luglio|settembre|ottobre|novembre|dicembre|barca\s+privata|in\s+barca|senza\s+brevetto|brevett[oi]|una\s+prova|provare|torniamo|rientriamo|per\s+\d+\s+person[ei]|domani(?:\s+mattina)?|stamattina|mia\s+moglie|mio\s+marito|ho\s+(?:avuto|fatto|prenotato|pagato|bisogno|chiesto)|oggi|voglio|adesso|quando|stasera|ieri|(?:da|per|quasi)\s+subito|subito\s+(?:dopo|prima)|(?:(?:su|per|da|con)\s+quale\b|quale\s+(?:corso|corsi|immersion\w*|barca|prezzo|pacchett\w*|giorno|ora|orario|hotel|albergo|attrezzatur\w*|brevett\w*|escursion\w*|uscita|zona|differenza|scegliere|consigli\w*|è|sono))|quali|quanti|quante|dove\s+(?:si|è|e|siete|posso|possiamo|partiamo|parte|andiamo|fate|sono|trovo)|che\s+(?:prezzo|corso|immersion\w*|cena|ora|giorno|barca|orario)|(?:prima\s+d(?:i|ella|el)|dopo(?:\s+la)?|per\s+la|della|che|questa|nostra|bella|ottima)\s+(?:\p{L}+\s+){0,2}cena|cena\s+(?:di|stasera|domani|capodanno)|ridatemi|ridateci|rivoglio|rivogliamo|chiedo|chiediamo|esigo|esigiamo|pretendo|pretendiamo|restituzion\w*|acconto|caparra|(?:una|la|questa|nostra|bella)\s+gita|gita\s+(?:in\s+barca|a\s+sharm|a\s+ras|di\s+un\s+giorno|cancellat[ae])|cancellat[oaei]|cancellazion\w*|cart[ae]\s+di\s+(?:credito|debito)|contanti|devo|pagare|pagament\w*|accett(?:ate|ano|a)|(?:il|un|del|sul)\s+visto|visto\s+(?:per|d[\'’]ingresso|turistico|egizian[oaie])|egitto|egizian[oaie]|aeroporto|soldi|rimbors\w*|fare\s+(?:un\s+)?reclamo|il\s+mio\s+reclamo|lamentel\w*|truff(?:a|e|at[oaie]|ar[eiamo]|ator[ei]|er\w*|on[ei])|emergenza|ospedale|ambulanza)\b/u';
    $deLexBody = '\b(guten\s+tag|guten\s+morgen|guten\s+abend|hallo|frohes\s+neues|neues\s+jahr|neujahr|(?:(?:zu|an|über|ueber|für|fuer|vor|nach|dieses)\s+silvester|silvester(?:reise\w*|urlaub\w*|tauch\w*|angebot\w*|paket\w*|feier\w*|abend|nacht)|silvester\s+(?:in\s+sharm|am\s+roten\s+meer|202[67]|tauch\w*|reise|urlaub|angebot\w*|paket\w*|feier\w*))|tauch\w*|schnuppertauchen|tauchschein\w*|ohne\s+(?:tauch)?schein|zertifizier\w*|(?:ich|wir)\s+(?:habe|haben|bin|sind|suche|suchen|wolle\w*|planen|reisen|kommen|bleiben)|kann\s+ich|k[öo]nnen\s+(?:wir|sie)|schnorchel\w*|was\s+kostet|wie\s*viel|kostet|kosten|preis|preise|abholung|anf[äa]nger\w*|anfaenger\w*|bitte|infos?\s+zu|kurse?|welche[rsmn]?|habt|ihr|euer|eure\s+(?:preise|kurse|boote|tauch\w*|angebote|nummer|telefonnummer|adresse|zeiten|pakete|ausr(?:ü|u|ue)stung|webseite|seite|basis|guides?|lehrer)|eure[rnms]|wir|wann|wo\s+(?:ist|sind|kann|k[öo]nnen|liegt|befindet|treffen|muss|zahlt|bezahlt|bekomme\w*|gibt|wir|ich|man)|heute|m[öo]chte\w*|moechte\w*|bietet|fuer|privatboot|privat(?:es|en|e|er)?\s+boot|boots(?:tour|fahrt|ausflug|tauch\w*)|(?:auf\s+dem|mit\s+dem|vom|zum|ein)\s+boot|schiff\w*|personen|g[äa]sten?|vielen\s+dank|danke(?:\s+(?:sehr|sch[öo]n|schoen|vielmals))?|r(?:ü|u|ue)ckerstattung\w*|r(?:ü|u|ue)ckzahl\w*|(?:zur(?:ü|u|ue)ck)?erstatt\w*|betrag|anzahlung\w*|vorauszahlung\w*|kaution\w*|abgesagt\w*|storniert\w*|barzahlung|ec-karte|bankkarte|zahlung\w*|akzeptier\w*|visum|flughafen|vor\s+ort|kreditkarte|bezahl\w*|zahlen|neopren(?:anz(?:u|ü|ue)g\w*)?|wassertemperatur\w*|beschwerd\w*|reklamation\w*|notf(?:a|ä|ae)ll\w*|krankenhaus|krankenwagen|notarzt|unf(?:a|ä|ae)ll\w*|betrug|betrogen)\b';
    $dePattern = '/(?:[äöß]|(?<!g)ü|gü(?![ei]))|' . $deLexBody . '/u';
    $frPattern = '/\b(bonjour|bonsoir|salut|bonne\s+ann[ée]e|nouvel\s+an|charm\s+el[- ]cheikh|kits?\s+de\s+d[ée]marrage|d[ée]marrage|plong[ée]es?|plonger|plongeu(?:rs?|ses?)|combien(?:\s+co[ûu]te\w*)?|quel\s+est\s+le\s+(?:prix|tarif)|quels\s+sont\s+(?:les|vos)\s+(?:prix|tarifs)|tarif|tarifs|bapt[êe]me|débutante?s?|(?:pour(?:\s+les)?|des|un|une|les|aux|comme|plongeu(?:rs?|ses?))\s+debutante?s?|debutante?s?\s+(?:en\s+plong[ée]e|sans)|merci|j[\'’]aimerais|je\s+voudrais|je\s+veux|je\s+cherche|je\s+souhaite|nous\s+(?:cherchons|voulons|voudrions|aimerions|souhaitons|venons|arrivons|sommes|pouvons|s[ée]journons|partons|pr[ée]voyons)|on\s+(?:cherche|voudrait|veut|aimerais?|aimerait|souhaite|vient|arrive|s[ée]journe)|(?:une|la|cette|notre)\s+(?:sortie|croisi[èe]re|journ[ée]e|excursion)|(?:pour\s+\d+\s+|\d+\s+)(?:personnes|adultes|enfants)|peut-on|pouvons-nous|est-ce\s+possible|est-ce\s+que|auriez-vous|s[\'’]il\s+vous\s+pla[îi]t|cours|quels?|quelles?|proposez(?:-vous)?|avez-vous|pouvez-vous|faites-vous|acceptez(?:-vous)?|prenez(?:-vous)?|louer|privatiser|un\s+(?:bateau|yacht|hors-bord|catamaran|cours|forfait)|(?:lundi|mardi|mercredi|jeudi|vendredi|samedi|dimanche)(?:\s+prochain)?|cartes?\s+(?:bancaires?|de\s+cr[ée]dit|de\s+d[ée]bit)|esp[èe]ces|(?:pour|de|à|o[ùu]|puis-je|peut-on)\s+payer|o[ùu]\s+payer|l[\'’][ée]gypte|(?:à\s+)?l[\'’]a[ée]roport|sur\s+le\s+bateau|acompte|arrhes|veuillez|rende|rendent|rendre|rendez|restituer|(?:la|ma|notre|une)\s+restitution|montant|r[ée]server|réservation|(?:une|votre|ma|cette|la|de|pour)\s+r[ée]servation|r[ée]servation\s+(?:pour|de|du|des|chez|en|avec)|transfert|demain|aujourd[\'’]hui|bateau\s+priv[ée]|l[\'’][îi]le(?:\s+blanche)?|avec|(?:sans|avec|mon|ton|son|notre|votre|leur|leurs|le|un|du|de|aucun\w*)\s+brevets?|brevets?\s+(?:de\s+plong[ée]e|padi|ssi|open\s+water|owd|aowd|cmas|niveau)|(?:je\s+n[\'’ ]?ai|nous\s+n[\'’ ]?avons|(?:il|elle|on|(?:mon|ma|ton|ta|son|sa|notre|votre|leur)\s+\p{L}+)\s+n[\'’ ]?(?:a|est)|(?:ils|elles)\s+n[\'’ ]?ont)\s+(?:pas|jamais)|(?:je\s+ne\s+suis|nous\s+ne\s+sommes|n[\'’ ]?est|ne\s+sont)\s+pas|certifi[é]e?s?|(?:suis|sommes|pas|plongeu(?:rs?|ses?))\s+certifiee?s?|puis-je|(?:puis-je|peut-(?:on|il|elle)|peuvent-(?:ils|elles)|veux|voudrais|voulons|souhaite|aimerai\w*|pour|à|d[\'’ ])\s+essayer|essayer\s+(?:la|le|les|un|une|de|du|l[\'’ ])|(?:mon|ton|son|notre|votre|leur|cet)\s+argent|(?:l|d)[\'’ ]argent|tout\s+de\s+suite|rembours\w*|réclamation|(?:une|ma|votre|la)\s+r[ée]clamation|plainte|arnaque|urgence|h[ôo]pital|(?:en|le\s+\d{1,2}(?:er)?|du\s+\d{1,2}(?:er)?(?:\s+au\s+\d{1,2})?)\s+(?:janvier|f[ée]vrier|mars|avril|mai|juin|juillet|ao[ûu]t|septembre|octobre|novembre|d[ée]cembre)|\d{1,2}(?:er)?\s+(?:janvier|f[ée]vrier|mars|avril|juin|juillet|ao[ûu]t|septembre|octobre|novembre|d[ée]cembre))\b/u';
    $esLexBody = '\b(hola|saludos|buenos\s+d[ií]as|buenas(?:\s+(?:tardes|noches))?|estamos(?:\s+interesad[oa]s?)?|interesad[oa]s?\s+en|esn[óo]rquel|hacer\s+snorkel|lunes|martes|mi[ée]rcoles|jueves|viernes|s[áa]bado|domingo|pr[óo]xim[oa]s?|(?:para\s+\d+\s+|\d+\s+|con\s+\d+\s+)(?:adultos|ni[ñn][oa]s)|alquil(?:ar|er)|lanchas?|yates?|cu[áa]nto\s+cuesta|cu[áa]nt[oa]s?|buceo|bucear|buceamos|buceador(?:es|as?)?|no\s+(?:soy|somos|es|son)|precio|precios|feliz\s+a[ñn]o|a[ñn]o\s+nuevo|nochevieja|cursos?\s+(?:open\s+water|advanced|nitrox|rescue|padi|de\s+buceo)|del\s+curso|quiero|queremos|buscamos|nos\s+gustar[íi]a|puedo|puedes|podemos|podr[íi]a\w*|quisiera|necesit(?:o|amos)|informaci[óo]n|disponibilidad|tengo|tenemos|tuve|tuvimos|principiantes|(?:soy|como|para)\s+principiante|dinero|recuperar|anticipo|dep[óo]sito|cancelaron|tarjetas?\s+de\s+(?:cr[ée]dito|d[ée]bito)|efectivo|pagar|egipto|aeropuerto|devu[eé]lv\w*|devolver\w*|devuelt[oa]s?|cancelaci[óo]n|exijo|exigimos|primera\s+vez|sin\s+experiencia|bautismo|barco\s+privado|en\s+barco|barco|salidas?|mañana|(?:por\s+la|hasta|para|desde|ayer\s+y|hoy\s+o)\s+manana|manana\s+(?:por\s+la|temprano|vamos|queremos|puedo|podemos|salimos|buceamos)|por\s+la\s+(?:tarde|ma[ñn]ana|noche)|cuando|donde|cu[áa]ndo|d[óo]nde|cu[áa]l(?:es)?|sobre\s+(?:el|la|los|las|buceo|cursos?|salidas?|precios?|inmersion\w*)|(?:antes\s+de|despu[ée]s\s+de|para|esta|nuestra|buena|gran)\s+(?:\p{L}+\s+){0,2}cena|cena\s+(?:de|navidad|nochevieja|a[ñn]o)|volvemos|regresamos|reservamos|reservar|inmersion(?:es)?|recogida|traslado|alojamiento|al\s+hotel|vistas?\s+al\s+(?:mar|puerto)|al\s+mar(?!\s+rosso\b)|en\s+pareja|muchas\s+gracias|gracias|por\s+favor|reembols\w*|devoluci[óo]n\w*|quej\w*|estafa(?:s|n|r\w*|d[oa]s?|dor\w*)?|emergencia|accidente|para\s+\d+\s+personas|(?:en|el\s+\d{1,2}\s+de)\s+(?:enero|febrero|marzo|abril|mayo|junio|julio|agosto|septiembre|octubre|noviembre|diciembre))\b';
    $esPattern = '/[¿¡ñ]|' . $esLexBody . '/u';

    $candidate = 'en';
    if (preg_match($plUnambigPattern, $low)) {
        $candidate = 'pl';
    } elseif (preg_match('/\bcena\b/u', $low)) {
        if (preg_match($itPattern, $low)
            || preg_match('/\b(?:sulla|sul|inclusa|albergo|in\s+hotel|barca|con\s+(?:il|gli|i\s+miei|i\s+nostri|tutti|tutte|noi|loro)|nel(?:la|lo|i|e)?|dal(?:la|lo|i|e)?|al\s+(?:mare|porto|ristorante|tramonto)|alla|per\s+(?:la|due|noi)|famiglia|amici|amico|mare|mar\s+rosso|tramonto|speciale|tutti|tutte|nostr[oaie]|bellissim[oa]|stupend[oa]|serata|pesce)\b|(?:^|[^\p{L}])è(?:$|[^\p{L}])/u', $low)) {
            $candidate = 'it';
        } elseif (preg_match($esPattern, $low)
            || preg_match('/\b(?:del\s+\d+|est[áa]|incluida|crucero|vistas?\s+al|al\s+mar(?!\s+rosso\b)|mar\s+rojo|puerto|pareja|tranquil[oa]|en\s+pareja|con\s+(?:el|los|las|mi|mis|nuestr[oa]s?|todos|todas|nosotros|ellos|ellas)|en\s+(?:el|la|los|las)|por\s+(?:el|la|los|las)|para\s+(?:el|los|las|dos|mi|tu|su|nuestr[oa]s?|nosotros)|grupo|despu[ée]s|antes|familia|amig[oa]s?|especial|todos|todas|nosotros|ustedes|romántica|navide[ñn]a|nochevieja|pescado|playa|(?:para|con|en\s+pareja|mi|tu|su|nuestr[oa])\b.{0,30}\brom[áa]ntic[oa]|\brom[áa]ntic[oa]\b.{0,30}\b(?:para|con|en\s+pareja|mi|tu|su|nuestr[oa]))\b/u', $low)) {
            $candidate = 'es';
        } elseif (preg_match('/\b(?:la|una)\s+cena\b/u', $low)) {
            if (preg_match('/\b(?:il|lo|gli|sul|sulla|nel|nella|di|per|in|del\b(?!\s+\d))\b/u', $low)
                && !preg_match('/\b(?:en|el|los|las|por|para|despu[ée]s|antes|de)\b/u', $low)) {
                $candidate = 'it';
            } else {
                $candidate = 'es';
            }
        } else {
            $candidate = 'pl';
        }
    } elseif (preg_match($itPattern, $low)) {
        $candidate = 'it';
    } elseif (preg_match($dePattern, $low)) {
        $candidate = 'de';
    } elseif (preg_match($frPattern, $low)) {
        $candidate = 'fr';
    } elseif (preg_match($esPattern, $low)) {
        $candidate = 'es';
    }

    // Prevent single diacritics in proper nouns / cross-language diaeresis orthography or opening greeting loanwords
    // from overriding the actual prose language across Latin-script languages.
    if ($candidate !== 'en') {
        $lexMap = [
            'pl' => '/' . $plLexBody . '/u',
            'it' => $itPattern,
            'de' => '/' . $deLexBody . '/u',
            'fr' => $frPattern,
            'es' => '/' . $esLexBody . '/u',
        ];
        $candFullLexHits = isset($lexMap[$candidate]) ? (int) preg_match_all($lexMap[$candidate], $low) : 99;
        $bestAltLang = $candidate;
        $bestAltHits = 0;
        foreach ($lexMap as $altLang => $altRe) {
            if ($altLang !== $candidate) {
                $hits = (int) preg_match_all($altRe, $low);
                if ($hits > $bestAltHits) {
                    $bestAltHits = $hits;
                    $bestAltLang = $altLang;
                }
            }
        }
        if ((!preg_match('/\bcena\b/u', $low) && $bestAltHits > $candFullLexHits) || $bestAltHits >= $candFullLexHits + 2) {
            $candidate = $bestAltLang;
            $candFullLexHits = $bestAltHits;
        }
        $enTokHits = (int) preg_match_all('/\b(?:hello|hi|hey|the|is|are|we|you|our|your|my|and|for|with|from|staying|tomorrow|today|morning|next|people|adults?|children|kids?|guests?|dives?|diving|snorkell?ing|courses?|prices?|boats?|yachts?|trips?|tours?|quotes?|packages?|charters?|resort)\b/u', $low);
        if ($candFullLexHits === 0 && $enTokHits >= 3) {
            return 'en';
        }
        $enGrammarHits = (int) preg_match_all(
            '/\b(?:we\s+are|we\'re|i\s+am|i\'m|would\s+(?:like|love)|we\'d\s+(?:like|love)|i\'d\s+(?:like|love)|looking\s+for|(?:we\'re|i\'m)\s+(?:looking|staying|visiting|planning|coming|interested)|staying\s+at|staying\s+in|could\s+you|can\s+we|can\s+you|can\s+i|want\s+to|(?:we|i)\s+want|we\s+offer|visiting\s+from|how\s+much|how\s+many|what\s+(?:is|are)|what\'s|is\s+there|are\s+there|do\s+you\s+(?:have|offer)|thank\s+you|thanks\s+for|please\s+(?:send|let|confirm|quote|book)|for\s+our|for\s+your|for\s+\d+\s+(?:people|guests|adults|children|kids|pax|divers)|on\s+(?:jan(?:uary)?|feb(?:ruary)?|mar(?:ch)?|apr(?:il)?|may|jun(?:e)?|jul(?:y)?|aug(?:ust)?|sep(?:t(?:ember)?)?|oct(?:ober)?|nov(?:ember)?|dec(?:ember)?)|(?:in|for)\s+(?:january|february|march|april|may|june|july|august|september|october|november|december|jan|feb|apr|jun|jul|aug|sep|sept|oct|dec)|the\s+price\s+of|my\s+buddy|and\s+i\s+are)\b/u',
            $low
        );
        if ($enGrammarHits >= 1) {
            $lowNoGreet = (string) preg_replace('/\b(?:bonjour|bonsoir|salut|hallo|guten\s+tag|hola|saludos|buenos\s+d[ií]as|buenas(?:\s+(?:tardes|noches))?|ciao|salve|buongiorno|buon\s+pomeriggio|buonasera|cze[śs][ćc]|dzie[ńn]\s+dobry|witam)\b/u', ' ', $low);
            $candLexHits = isset($lexMap[$candidate]) ? (int) preg_match_all($lexMap[$candidate], $lowNoGreet) : 99;
            if ($enGrammarHits >= 2 && $candLexHits <= 1) {
                return 'en';
            }
            if ($enGrammarHits >= 1 && $candLexHits === 0 && $enTokHits >= 2) {
                return 'en';
            }
        }
    }

    return $candidate;
}

/**
 * Detect urgent refund, complaint, fraud, or medical/safety escalation messages regardless of length.
 */
function lara_is_escalation_message(string $low): bool
{
    return (bool) preg_match(
        '/(\b(refund\w*|reimburse\w*|complaints?|complain\w*|angry|furious|scam\w*|fraud\w*|cheat(?:ed|ing)?|emergenc(?:y|ies)|hospitals?|accidents?|injured|injury|(?:ear|diving|dive)\s+barotrauma|decompression\s+sickness|hurt\s+(?:my|his|her|our|their)\s+(?:ear|ears|head|chest|back|leg|arm)|(?:severe|strong|sharp|bad|terrible)\s+(?:ear\s+pain|earache|pain\s+in\s+(?:my|his|her|our)\s+ears?)|(?:need(?:s)?|call|send)\s+(?:a\s+|an\s+)?(?:ambulance|medic)|(?:call|send)\s+(?:a\s+|an\s+)?doctor|(?:need(?:s)?)\s+(?:a\s+|an\s+)?doctor(?!\s*(?:[\'’]s|\b\s*(?:note|certificate|cert|form|clearance|letter|approval|paper|sign\w*|check(?:-?up)?)))|(?:doctor|ambulance|medic)\s+(?:urgent\w*|immediately|right\s+now|asap)|cancel\s+(?:my|our)\s+paid(?:\s+(?:booking|reservation))?|(?:money|deposit|payment|prepayment|funds)\s+(?:[\p{L}\p{N}]+\s+){0,2}(?:back|returned|refunded)|(?:return|give\s+back)\s+(?:my|our|the)\s+(?:[\p{L}\p{N}€$£.,]+\s+){0,3}(?:money|deposit|payment)|(?:demand|demanding|demands|insist(?:ing|s)?|require(?:s|d)?)\s+(?:[\p{L}\p{N}€$£.,]+\s+){0,4}(?:my|our|the|full)\s+(?:[\p{L}\p{N}€$£.,]+\s+){0,3}(?:money|deposit|payment|refund)|(?:give|send|pay)\s+(?:(?:me|us)\s+)?back\s+(?:[\p{L}\p{N}€$£.,]+\s+){0,2}(?:my|our|the)\s+(?:[\p{L}\p{N}€$£.,]+\s+){0,2}(?:money|deposit|payment)|disputes?|chargebacks?'
        . '|r(?:ü|u|ue)ckerstattung\w*|r(?:ü|u|ue)ckzahl\w*|erstattung\w*|zur(?:ü|u|ue)ckzahl\w*|(?:zur(?:ü|u|ue)ck)?erstatt\w*\s+(?:[\p{L}\p{N}€$.,]+\s+){0,8}(?:geld|betrag|summe|zahlung|anzahlung|vorauszahlung|kaution|kosten|preis|preise|geb(?:ü|u|ue)hr\w*|euro|eur|tour|abgesagt\w*|storniert\w*|sofort|umgehend|zur(?:ü|u|ue)ck)|(?:geld|betrag|summe|zahlung|anzahlung|vorauszahlung|kaution|kosten|preis|preise|geb(?:ü|u|ue)hr\w*|euro|eur|tour|abgesagt\w*|storniert\w*|sofort|umgehend|zur(?:ü|u|ue)ck)\s+(?:[\p{L}\p{N}€$.,]+\s+){0,8}(?:zur(?:ü|u|ue)ck)?erstatt\w*|zahl\w*\s+(?:[\p{L}\p{N}€$.,]+\s+){0,6}zur(?:ü|u|ue)ck\w*|zur(?:ü|u|ue)ck\s+(?:[\p{L}\p{N}€$.,]+\s+){0,4}(?:erstatt|zahl)\w*|(?:(?:unser\w*|mein\w*|das|den|die|ihr\w*)\s+)?(?:geld|betrag|anzahlung|vorauszahlung|kaution|summe|zahlung|preis|geb(?:ü|u|ue)hr\w*|kosten|euro|eur)\s+(?:[\p{L}\p{N}€$.,]+\s+){0,7}zur(?:ü|u|ue)ck\w*|(?:(?:ich|wir)\s+(?:verlang\w*|forder\w*)|(?:verlang\w*|forder\w*)\s+(?:ich|wir))\s+(?:[\p{L}\p{N}€$.,]+\s+){0,6}(?:(?:mein\w*|unser\w*)\s+(?:geld|betrag|anzahlung|vorauszahlung|kaution|summe|zahlung)|(?:geld|betrag|anzahlung|vorauszahlung|kaution|summe|zahlung)\s+(?:[\p{L}\p{N}€$.,]+\s+){0,3}zur(?:ü|u|ue)ck\w*)|beschwerd\w*|reklamation\w*|w(?:ü|u|ue)tend|betrug\w*|betrogen|notf(?:a|ä|ae)ll\w*|krankenh(?:a|ä|ae)us\w*|krankenwagen|notarzt|ohrenschmerz\w*|unf(?:a|ä|ae)ll\w*'
        . '|remboursement\w*|rembours\w*|(?:la\s+|une\s+|ma\s+|notre\s+)?restitution\s+(?:de|du|des|d[\'’]|imm[ée]diate)|(?:(?:me|nous|le|la|les)\s+)?(?:rendez|rendre|rende|rendent|redonnez?|r[ée]cup[ée]rer|restituer|restituez|restitue|restituent)(?:(?:-|\s+)(?:moi|nous))?\s+(?:[\p{L}\p{N}€$.,]+\s+){0,3}(?:mon|notre|votre|tout\s+notre|toute\s+notre|l[\'’])?\s*(?:argent|acompte|arrhes|somme|montant|paiement|caution|tout)|(?:voulons|veux|exigeons|exige|demandons|demande|r[ée]clamons|r[ée]clame)\s+(?:[\p{L}\p{N}€$.,]+\s+){0,3}(?:mon|notre|tout\s+notre|toute\s+notre|l[\'’])?\s*(?:argent|acompte|arrhes|somme|montant|paiement|caution)|(?:mon|notre)\s+(?:argent|acompte|arrhes)\s+(?:tout\s+de\s+suite|imm[ée]diatement|maintenant)|réclamation\w*|(?:une|ma|votre|la|mon)\s+r[ée]clamation\w*|plaint(?:e|es)|arnaqu\w*|urgenc(?:e|es)|h[ôo]pita(?:l|ux)|(?:besoin\s+d[\'’ ]un|appelez\s+un)\s+m[ée]decin|mal\s+[àa]\s+l[\'’ ]oreille'
        . '|rimbors\w*|restituzion\w*(?:\s+immediata)?\s+(?:[\p{L}\p{N}]+\s+){0,3}(?:(?:dell[\'’]|all[\'’]|l[\'’])\s*|(?:del|dei|della|dello|degli|di|il|la|i)\s+)?(?:[\p{L}\p{N}]+\s+){0,2}(?:acconto|anticipo|caparra|cauzione|soldi|importo|somma|denaro|quota|pagamento|tutto)|(?:ridatemi|ridateci|rivoglio|rivogliamo|restituitemi|restituiteci)(?:\s+(?:subito|indietro|immediatamente|ora|adesso)){0,2}\s+(?:tutto|tutti\s+i\s+soldi|(?:(?:i\s+miei|i\s+nostri|il\s+mio|il\s+nostro|la\s+mia|la\s+nostra)\s+|(?:dell[\'’]|l[\'’])\s*|(?:il|la|i|del|dei)\s+)?(?:soldi|acconto|anticipo|caparra|cauzione|importo|somma|denaro|pagamento|restituzion\w*))|(?:ridatemi|ridateci|rivoglio|rivogliamo|riaver\w*|restituir\w*|restituit\w*|(?:voglio|vogliamo|vorrei|vorremmo|chiedo|chiediamo|esigo|esigiamo|pretendo|pretendiamo)(?:\s+di)?\s+(?:riavere|avere(?:\s+subito)?\s+indietro)|esigo|esigiamo|pretendo|pretendiamo|voglio|vogliamo|chiedo|chiediamo)(?:\s+(?:subito|indietro|immediatamente|ora|adesso)){0,2}\s+(?:tutti\s+)?(?:(?:i\s+miei|i\s+nostri|il\s+mio|il\s+nostro|la\s+mia|la\s+nostra)\s+|(?:dell[\'’]|l[\'’])\s*|(?:il|la|i|del|dei)\s+)?(?:soldi|acconto|anticipo|caparra|cauzione|importo|somma|denaro|restituzion\w*)|(?:soldi|acconto|anticipo|caparra|cauzione)\s+(?:indietro|subito)|reclam(?:o|i|are|iamo|ate|ano)|lamentel\w*|truff(?:a|e|at[oaie]|ar[eiamo]|ator[ei]|er\w*|on[ei])|emergenz\w*|ospedal\w*|ambulanza|(?:serve|chiamate|bisogno\s+di)\s+un\s+medico|dolore\s+all[\'’ ]orecchio|incident[ei]'
        . '|zwrot(?:u|y|[óo]w)?(?:\s+(?:[\p{L}\p{N}]+\s+){0,4}(?:pieni[aąeę]dz\w*|kwot[ęeaąyi]\w*|zaliczk[ęeaąyi]\w*|wp[łl]at[ęeaąyi]\w*|przedp[łl]at[ęeaąyi]\w*|kaucj[ęeaąyi]\w*|depozyt\w*|koszt[óo]w))?|(?:odda(?:j\w*|[ćc])|odzyska(?:j\w*|[ćc])|zwr[óo][ćc]\w*|zwr[óo]ci[ćc])\s+(?:[\p{L}\p{N}]+\s+){0,4}(?:pieni[aąeę]dz\w*|kwot[ęeaąyi]\w*|zaliczk[ęeaąyi]\w*|wp[łl]at[ęeaąyi]\w*|przedp[łl]at[ęeaąyi]\w*|kaucj[ęeaąyi]\w*|depozyt\w*)|(?:chc[ęe]|chcemy|ż[ąa]dam\w*|zadam\w*|domagam\w*\s+si[ęe])\s+(?:[\p{L}\p{N}]+\s+){0,4}(?:moje\s+|nasze\s+|wp[łl]acon\w*\s+)?(?:pieni[aąeę]dz\w*|kwot[ęeaąyi]\w*|zaliczk[ęeaąyi]\w*|wp[łl]at[ęeaąyi]\w*|przedp[łl]at[ęeaąyi]\w*|kaucj[ęeaąyi]\w*|depozyt\w*)|(?:pieni[aąeę]dz\w*|kwot[ęeaąyi]\w*|zaliczk[ęeaąyi]\w*)\s+z\s+powrotem|skandal|reklamacj\w*|skarg\w*|oszust\w*|szpital|karetk[aęi]|(?:potrzebuj\w*|wezwij\w*|pilnie)\s+lekarz\w*|lekarz\w*\s+pilnie|b[óo]l\s+ucha|wypad(?:ek|ku|ki|k[óo]w)?'
        . '|reembols\w*|devoluci[óo]n\w*|(?:recuperar|devu[eé]lv\w*|devolver\w*|devuelt[oa]s?|reembols\w*|regres\w*|reintegr\w*)\s+(?:[\p{L}\p{N}]+\s+){0,3}(?:todo\s+)?(?:mi|el|nuestro|su)?\s*(?:dinero|dep[óo]sito|pago|anticipo|fianza|importe|todo)|(?:quiero|queremos|exijo|exigimos|pido|pedimos|necesito|necesitamos)\s+(?:[\p{L}\p{N}]+\s+){0,3}(?:todo\s+)?(?:mi|el|nuestro)\s*(?:dinero|dep[óo]sito|anticipo|fianza)|(?:dinero|dep[óo]sito|anticipo)\s+(?:de\s+vuelta|ahora\s+mismo|ya\s+mismo|inmediatamente)|quej\w*|estafa(?:s|n|r\w*|d[oa]s?|dor\w*)?|emergenci\w*|(?:llamen|necesit\w*|urge)\s+(?:a\s+)?(?:una\s+|un\s+)?(?:ambulancia|m[ée]dico)|(?:ambulancia|m[ée]dico)\s+urgente\w*|dolor\s+de\s+o[íi]do|accident(?:es?|ad[oa]s?))\b'
        . '|استرداد|(?:[أاإنيت]سترد(?:وا)?|[أاإنيت]سترجع(?:وا)?|استرجاع|[اأإ]رجاع|[إا]عادة)\s+(?:[\p{L}\p{N}]+\s+){0,3}(?:ال)?(?:فلوس\w*|[أا]موال\w*|مبلغ\w*|رسوم\w*|حق(?:وق)?\w*|مدفوعات\w*|دفع[ةه]\w*|عربون\w*|مقدم\w*|ت[أا]مين\w*)|(?:ترجع(?:وا)?|رجع(?:وا)?|[أا]رجعوا|ردوا|عايز(?:ين)?|عاوز(?:ين)?|محتاج(?:ين)?|نريد|نطالب|[أا]طالب)\s+(?:[\p{L}\p{N}]+\s+){0,2}(?:لي\s+|لنا\s+)?(?:ب)?(?:ال)?(?:فلوس\w*|[أا]موال\w*|عربون\w*)|(?:ترجع(?:وا)?|رجع(?:وا)?|[أا]رجعوا|ردوا|نطالب|[أا]طالب)\s+(?:[\p{L}\p{N}]+\s+){0,2}(?:لي\s+|لنا\s+)?(?:ب)?(?:ال)?(?:مبلغ\w*|رسوم\w*|حق\w*|دفع[ةه]\w*|عربون\w*|مقدم\w*)|شكوى|نصب|محتال|طوارئ|اسعاف|إسعاف|مستشفى|حادث|(?:يحتاج|تحتاج|نحتاج|محتاج\w*|اطلبوا|استدعوا)\s+(?:[\p{L}]+\s+){0,2}(?:طبيب|دكتور)|(?:طبيب|دكتور)\s+(?:فوراً|بسرعة|عاجل)|[أا]لم\s+(?:شديد\s+)?في\s+ال[أا]ذن'
        . '|возврат\w*|(?:верните|вернуть|отдайте|отдать)\s+(?:[\p{L}\p{N}]+\s+){0,6}(?:деньги|денег|средств\w*|оплату|предоплату|аванс\w*|задаток|задатк\w*|взнос\w*|сумму|депозит\w*|вс[её])|(?:требую|требуем|просим|прошу)\s+(?:[\p{L}\p{N}]+\s+){0,6}(?:деньги|денег|средств\w*|оплату|предоплату|аванс\w*|задаток|задатк\w*|взнос\w*|сумму|депозит\w*|вернуть|отдать|возврат\w*)|деньги\s+(?:назад|обратно)|жалоб\w*|мошенн\w*|обман|скам|больниц\w*|скорая|несчастн\w*|авар\w*|травм\w*|баротравм\w*|боль\s+в\s+ухе|болит\s+ухо|(?:нужен|нужна|вызовите|вызвать|срочно)\s+(?:[\p{L}]+\s+){0,2}(?:врач\w*|доктор\w*)|(?:врач\w*|доктор\w*)\s+срочн\w*|отмен\w*\s+оплачен'
        . '|退款|退钱|退还|退回|退费|退我钱|把钱退|退给我|退掉|全额退|退(?:定金|押金|订金|预付款|款项)|把[^\n。！？!?]{0,18}(?:定金|押金|订金|预付款|费用|钱|款)[^\n。！？!?]{0,10}退|(?:定金|押金|订金|预付款|钱|款)(?:全额|全部|马上|立刻)?退(?:一下|回|还|给|掉)|投诉|欺诈|骗子|紧急|医院|救护车|(?:需要|叫|找|看)医生|耳朵(?:很|剧)?痛|耳压伤|事故|受伤|取消已付款)/u',
        $low
    );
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

    $low = str_replace(["\u{2019}", "\u{2018}", "\u{02BC}", "\u{2032}", "\u{FF07}"], "'", mb_strtolower($trim, 'UTF-8'));

    // 0. Urgent refund, complaint, fraud, or medical/safety escalations are NEVER skipped regardless of word count
    if (lara_is_escalation_message($low)) {
        return false;
    }

    $hasCustomerInquirySignal = (bool) preg_match('/\b(how\s+much|prices?|pricing|quotes?|quotation|book(?:ing)?|availability|available|courses?|snorkel\w*|scuba|dives?|diving|thistlegorm|ras\s+mohamm?ed|white\s+island|tiran)\b/iu', $low);

    // 1. Explicit cold B2B directory/marketplace listing pitches, AI-chatbot/print-studio pitches, OTPs, and video-editor/agency operational threads
    if (preg_match('/(?:\bkitesurfing\.me\b|\b(?:set\s+up\s+your\s+page|list\s+them\s+so\s+travel+ers|list\s+yours\s+too)\b|\blist\s+(?:your|them)\b[^\n.!?]{0,60}\bon\s+our\b[^\n.!?]{0,40}\b(?:platform|website|site|directory|marketplace|portal)\b|\b(?:claim|activate|set\s+up)\s+your\s+(?:free\s+|business\s+|center\s+|centre\s+|dive\s+|diving\s+|club\s+|school\s+){0,2}(?:profile|listing|page|(?:free|business)\s+account)\b|\b\d+\+?\s+(?:dive\s+|diving\s+|watersports?\s+)?(?:centers?|centres?|schools?|operators?)\s+(?:(?:have|are)\s+)?already\s+(?:joined|listed|registered)\b(?!\s+with\s+(?:cdws|padi|ssi)\b)|\b(?:build|create|develop|install|deploy|integrate|implement|sell|set\s+up)\s+(?:an?\s+|your\s+|a\s+custom\s+|our\s+)?(?:custom\s+|ai[- ]?(?:powered\s+)?|automated\s+|smart\s+|24\/7\s+|whatsapp\s+|instagram\s+|messenger\s+|website\s+|customer\s+(?:support|service|care)\s+){0,5}(?:chat\s*-?\s*bots?|voice\s*-?\s*bots?|ai\s+agents?|bots?)\b|\b(?:design\s+and\s+print\s+studio|print(?:ing)?\s+and\s+signage\s+studio|lobby\s+roll-?ups?)\b)/iu', $low)) {
        return true;
    }
    if (preg_match('/\b(video\s+editor|edit(?:ing)?\s+(?:your\s+|the\s+)?reels?|deliver(?:ed|ing)?\s+(?:your\s+|the\s+)?reels?|here\s+are\s+the\s+reels?|redo\s+the\s+videos?|verification\s+code|security\s+reminder|social\s+media\s+manager|content\s+plans?|auto-greeting|instagram\s+more\s+effectively)\b/u', $low)) {
        return true;
    }
    if (!$hasCustomerInquirySignal
        && preg_match('/\b(competitor\'?s|captn|boat\s+list|passenger\s+manifest(?:\s+attached)?|captain\'?s\s+manifest|scubadreamer|willy\s+diving)\b/u', $low)) {
        return true;
    }
    if (preg_match('/\binvoices?\b/u', $low)) {
        $hasDiveCourseTripCtx = (bool) preg_match('/\b(diving|dives?|divers?|scuba|dsd|bubblemaker|open\s+water|advanced|owd|aowd|nitrox|rescue|divemaster|courses?|padi|ssi|snorkell?ing|snorkel\w*|ras\s+mohamm?ed|white\s+island|tiran|thistlegorm)\b/u', $low);
        $isVendorPayableInvoice = (bool) preg_match(
            '/(?:\b(?:unpaid|overdue|past[- ]due|outstanding\s+invoices?|accounts?\s+payable|remit(?:tance)?|wire\s+transfer|iban|swift)\b'
            . '|\b(?:pay|settle|clear|process|approve)\s+(?:our|my|this|the|attached)\s+invoices?\b'
            . '|\bpayment\s+(?:for|of|on|against)\s+(?:our|my|this|the)\s+invoices?\b'
            . '|\b(?:here\s+(?:is|are)|sending(?:\s+you)?|submitting|we\s+(?:have\s+)?issued)\s+(?:our|my)\s+invoices?\b'
            . '|\b(?:did\s+you|have\s+you)\s+(?:receive\w*|got|get|check\w*|review\w*|approv\w*|paid|pay|process\w*)\s+(?:our|my|the|attached)\s+invoices?\b'
            . '|\binvoices?\b[^\n]{0,65}\bfor\s+(?:[\p{L}\d\/&\-]+\s+){0,5}(?:hosting|domain|server|cloud|saas|software|subscription|retainer|marketing|advertising|ads|seo|consulting|agency|printing|signage|maintenance|repairs?|supplies|fuel|laundry|commission|(?:web|it|hosting|marketing|seo|digital|monthly|annual|cleaning|accounting|legal)\s+services?)\b'
            . ')/u',
            $low
        ) || (
            !$hasDiveCourseTripCtx
            && (bool) preg_match('/(?:\b(?:attached|enclosed|herewith|find\s+attached)\b[^\n]{0,65}\binvoices?\b|\binvoices?\b[^\n]{0,45}\b(?:is\s+|are\s+)?(?:attached|enclosed)\b|\binvoices?\s*(?:#|no\.?\s*\d|number\s*\d|inv[- ]?\d))/u', $low)
        );
        $hasCustomerInvoiceCtx = $hasDiveCourseTripCtx || (bool) preg_match(
            '/\b(?:vat|tax|receipt\w*|charters?|yachts?|boats?|private\s+boats?|speedboats?|catamarans?|excursions?|tours?|safari|packages?|bundles?|bookings?|reservations?|trips?|tickets?|vouchers?|for\s+my|for\s+our|need\s+an?|lara|sea\s+college'
            . '|(?:can|could|may)\s+(?:i|we)\s+(?:please\s+)?(?:get|have|receive|request)'
            . '|(?:can|could|would)\s+you\s+(?:please\s+)?(?:send|re-?send|e-?mail|issue|provide|prepare|share|forward)\b[^\n.!?]{0,45}\binvoices?'
            . '|(?:please\s+)?(?:send|re-?send|e-?mail|issue|provide|prepare|get|receive|request(?:ing)?|want)\s++(?:(?:me|us)\s++)?(?:my|our|the|an?|a\s++copy\s++of\s++(?:my|our|the))\s++(?:[\p{L}-]++\s++){0,2}invoices?'
            . '|(?:haven\'?t|have\s+not|didn\'?t|did\s+not)\s+received?\s+(?:my|our|the)\s+(?:[\p{L}-]+\s+){0,2}invoices?'
            . '|(?:my|our)\s+(?:vat\s+|tax\s+|company\s+|booking\s+|course\s+|dive\s+|diving\s+)?invoices?\b'
            . ')\b/u',
            $low
        );
        if ($isVendorPayableInvoice || !$hasCustomerInvoiceCtx) {
            return true;
        }
    }

    // 2. Short polite closings / acknowledgements / thank-you messages without a new question (strictly ^...$ anchored)
    if (mb_strlen($trim, 'UTF-8') <= 80 && !str_contains($low, '?') && !str_contains($low, '؟') && !str_contains($low, '？') && !str_contains($low, '¿')) {
        $enCloseAdj = '(?:(?:quick|fast|prompt|kind|great|helpful)\s+)?';
        $enCloseNoun = '(?:help|info\w*|reply|response|answer|assistance|time|support|message|details)';
        $closingTok = '(?:many\s+thanks|(?:thank\s+you|thanks)(?:\s+(?:so\s+much|very\s+much|a\s+lot|a\s+million|again))?)(?:\s+for\s+(?:everything|all(?:\s+(?:your|the)\s+' . $enCloseAdj . $enCloseNoun . ')?|(?:your|the)\s+' . $enCloseAdj . $enCloseNoun . '(?:\s+and\s+(?:(?:your|the)\s+)?' . $enCloseAdj . $enCloseNoun . ')?|helping(?:\s+(?:me|us))?))?|thx|ty|got\s+it|sounds\s+good|all\s+good|see\s+you\s+tomorrow|see\s+you\s+soon|see\s+you\s+then|see\s+you|okay|ok|k|great|perfect|nice|cool|super|awesome|cheers|fine|noted|sure|alright|inshallah|bye|goodbye'
            . '|شكر(?:ا\x{064b}?|\x{064b}ا|ن)(?:\s+جزيل(?:ا\x{064b}?|\x{064b}ا))?(?:\s+لك(?:م|ما)?)?(?:\s+على\s+(?:المعلومات|المساعد[ةه]|مساعدتك(?:م)?|ردك(?:م)?(?:\s+السريع)?|الرد(?:\s+السريع)?|كل\s+شيء|كل\s+حاج[ةه]|التوضيح|اهتمامك(?:م)?|تعاونك(?:م)?|وقتك(?:م)?|ذوقك(?:م)?)(?:\s+و\s*(?:المعلومات|المساعد[ةه]|مساعدتك(?:م)?|ردك(?:م)?(?:\s+السريع)?|الرد(?:\s+السريع)?|التوضيح|اهتمامك(?:م)?|تعاونك(?:م)?|وقتك(?:م)?|ذوقك(?:م)?))?)?|(?:الف|ألف)\s+شكر(?:\s+لك(?:م|ما)?)?(?:\s+على\s+(?:المعلومات|المساعد[ةه]|مساعدتك(?:م)?|ردك(?:م)?(?:\s+السريع)?|الرد(?:\s+السريع)?|كل\s+شيء|اهتمامك(?:م)?|تعاونك(?:م)?)(?:\s+و\s*(?:المعلومات|المساعد[ةه]|ردك(?:م)?|اهتمامك(?:م)?|تعاونك(?:م)?|وقتك(?:م)?))?)?|جزاك(?:م)?\s+الله(?:\s+خير(?:ا\x{064b}?|\x{064b}ا))?|بارك\s+الله\s+فيك(?:م)?|مشكور(?:ين|ة|ه)?|تسلم(?:ي|وا)?|يسلمو(?:ا)?|تمام|تم|ماشي|حاضر|[إا]ن\s+شاء\s+الله|يعطيك(?:م)?\s+العافي[ةه]|الله\s+يعافيك(?:م)?|مع\s+السلام[ةه]'
            . '|(?:(?:большое|огромное)\s+)?спасибо(?:\s+(?:большое|огромное))?(?:\s+вам)?(?:\s+за\s+(?:вс[её]|(?:ваш[уие]?\s+)?(?:(?:быстр(?:ый|ую)|оперативн(?:ый|ую))\s+)?(?:информацию|инфо|помощь|ответ\w*|подробности|консультацию|время)))?|благодарю(?:\s+вас)?(?:\s+за\s+(?:вс[её]|(?:ваш[уие]?\s+)?(?:(?:быстр(?:ый|ую)|оперативн(?:ый|ую))\s+)?(?:информацию|инфо|помощь|ответ\w*|подробности|консультацию|время)))?|ок|хорошо|отлично|поняла|понял|понятно|ясно|до\s+встречи|до\s+скорого|до\s+завтра'
            . '|(?:mille\s+)?grazie(?:\s+(?:mille|tante|infinite|di\s+cuore))?(?:\s+a\s+(?:te|voi|lei))?(?:\s+(?:di\s+tutto|per\s+(?:tutto|tutte\s+le\s+info\w*|(?:le|la\s+(?:tua|vostra|sua))\s+info\w*|l\'info\w*|l\'aiuto|il\s+(?:(?:tuo|vostro|suo)\s+)?(?:(?:rapido|veloce|gentile)\s+)?(?:aiuto|riscontro)(?:\s+(?:rapido|veloce))?|la\s+(?:(?:tua|vostra|sua)\s+)?(?:(?:rapida|veloce|celere|gentile|cortese)\s+)?(?:risposta|disponibilit[àa]|gentilezza|cortesia|assistenza)(?:\s+(?:rapida|veloce|celere|gentile))?)))?|perfetto|va\s+bene|tutto\s+chiaro|capito|a\s+presto|a\s+domani|arrivederci'
            . '|(?:(?:vielen(?:\s+lieben|\s+herzlichen)?|herzlichen|lieben|tausend|besten)\s+dank|dankesch[öo]n|danke(?:\s+(?:sehr|sch[öo]n|schoen|vielmals|nochmals))?)(?:\s+(?:dir|ihnen|euch))?(?:\s+f(?:ü|u|ue)r\s+(?:alles|alle\s+infos?|(?:die|deine|ihre|eure)\s+(?:(?:schnellen?|raschen?|netten?|freundlichen?)\s+)?(?:hilfe|infos?|informationen|antwort\w*|auskunft|r(?:ü|u|ue)ckmeldung|unterst(?:ü|u|ue)tzung|nachricht|zeit|m(?:ü|u|ue)he)|das\s+(?:schnelle\s+)?feedback))?|alles\s+klar|verstanden|bis\s+bald|bis\s+dann|bis\s+morgen|tsch(?:ü|u|ue)ss'
            . '|(?:(?:un\s+grand|super|mille|grand)\s+)?merci(?:\s+(?:beaucoup|bien|infiniment|encore))?(?:\s+[àa]\s+(?:vous|toi))?(?:\s+pour\s+(?:tout|toutes?\s+(?:ces|les|vos|tes)\s+(?:infos?|informations)|(?:les|ces|vos|tes)\s+(?:rapides\s+)?(?:infos?|informations|r[ée]ponses?|conseils)(?:\s+rapides)?|l\'info\w*|l\'aide|(?:votre|ton|ta|la|le)\s+(?:(?:rapide|aimable)\s+)?(?:aide|r[ée]ponse|retour|disponibilit[ée]|gentillesse|assistance|message)(?:\s+(?:rapide|pr[ée]cieuse))?))?|parfait|tr[èe]s\s+bien|c\'est\s+not[ée]|compris|d\'accord|[àa]\s+bient[ôo]t|[àa]\s+tr[èe]s\s+vite|[àa]\s+demain|bonne\s+journ[ée]e'
            . '|(?:(?:bardzo|serdecznie|serdeczne|wielkie|ogromne)\s+)?(?:dzi[ęe]kuj[ęe](?:my)?(?:\s+(?:bardzo|serdecznie|uprzejmie))?|dzi[ęe]ki(?:\s+(?:wielkie|ogromne|bardzo|serdeczne))?)(?:\s+za\s+(?:wszystko|(?:wszystkie\s+)?(?:(?:twoje|wasze|pa[ńn]stwa)\s+)?info\w*|(?:(?:twoj[ąa]|wasz[ąa]|pa[ńn]stwa)\s+)?(?:(?:szybk[ąa]|mi[łl][ąa]|uprzejm[ąa])\s+)?(?:odpowied[źz]|pomoc|wiadomo[śs][ćc])(?:\s+szybk[ąa])?|(?:(?:twoje|wasze|pa[ńn]stwa)\s+)?(?:szybkie\s+)?wyja[śs]nienie\w*))?|jasne|rozumiem|wszystko\s+jasne|do\s+zobaczenia|do\s+jutra|pozdrawiam'
            . '|(?:(?:muchas|much[íi]simas|mil)\s+)?gracias(?:\s+a\s+(?:ti|usted|ustedes|vosotros))?(?:\s+por\s+(?:todo|toda\s+(?:la|tu|su|vuestra)\s+info\w*|las?\s+info\w*|(?:la|tu|su|vuestra)\s+(?:(?:r[áa]pida|amable|pronta)\s+)?(?:ayuda|respuesta|atenci[óo]n|info\w*|informaci[óo]n|asistencia)(?:\s+(?:r[áa]pida|amable))?|(?:tu|su|vuestro)\s+(?:(?:r[áa]pido|amable)\s+)?(?:apoyo|mensaje|tiempo)(?:\s+r[áa]pido)?))?|perfecto|genial|entendido|todo\s+claro|de\s+acuerdo|vale|hasta\s+pronto|hasta\s+luego|hasta\s+ma[ñn]ana'
            . '|(?:非常|太|十分|万分|特别|真)?(?:感谢|多谢|谢谢)(?:你|您|你们|啦|了)?(?:的(?:快速|及时|耐心|详细|热情|专业|周到)?(?:帮助|帮忙|回复|解答|信息|详细介绍|介绍|支持|服务))?(?:啦|了|呀|哦)?|好的(?:\s*谢谢)?|好哒|好嘞|收到|没问题|明白了|明白|知道了|了解|辛苦(?:你|您|你们)?(?:了|啦)?|明天见|待会见|回头见|一会儿见|再见|拜拜';
        $vocativeOpt = '(?:[\s,،，]++(?:lara|يا\s++لارا|لارا|лара))?';
        if (preg_match('/^[\s¡!\p{So}\p{Sk}\x{FE0F}\x{200D}]*+(?:' . $closingTok . ')' . $vocativeOpt . '(?:[\s,!¡.。！،，、;；—–\-\p{So}\p{Sk}\x{FE0F}\x{200D}]++(?:' . $closingTok . ')' . $vocativeOpt . ')*[\s!.,،，、。！~～\p{So}\p{Sk}\x{FE0F}\x{200D}]*$/u', $low)) {
            return true;
        }
    }

    // 3. Past-trip praise / review DMs ("Had an amazing day snorkelling... highly recommend") — don't pitch beginner prices!
    //    Never skip word-of-mouth referrals or repeat customers expressing forward-looking booking, pricing, or availability intent.
    if (preg_match('/\b(had (?:a |an |the )?(?:wonderful|amazing|best|great|unforgettable|memorable|incredible|fantastic) (?:time|day|experience|week|trip|holiday|vacation|stay)|(?:an?\s+)?(?:unforgettable|memorable|incredible|fantastic)\s+(?:week|trip|holiday|vacation|stay|experience)|highly recommend|special shoutout)\b/u', $low)
        && !str_contains($low, '?')
        && !str_contains($low, '؟')
        && !str_contains($low, '？')
        && !str_contains($low, '¿')
        && !preg_match('/(?:\b(?:want(?:s|ed)?\s+to|would\s+(?:like|love)|we\'?d\s+(?:like|love)|i\'?d\s+(?:like|love)|(?:we\'?ll|i\'?ll|will|are|am|going\s+to)\s+be\s+back|(?:back|returning|coming\s+back)\s+(?:in|to|on|for)|looking\s+(?:for|to)|plan(?:ning)?\s+(?:to|on|a)|hoping\s+to|interested\s+in|can\s+(?:we|you|i)|could\s+(?:we|you|i)|may\s+(?:we|i)|please\s+(?:quote|book|reserve|send|let|check|confirm|arrange)|book(?:ing)?|reserve|reservation|charter(?:ing)?|hire|hiring|rent(?:ing|al)?|quotes?|quotation|prices?|pricing|rates?|costs?|how\s+much|availability|available|starting|arriving|visiting|coming\s+(?:back|in|on|next|this)|return(?:ing)?\s+(?:in|to|on|next|this)|staying\s+(?:at|in)|next\s+(?:week|month|year|winter|summer|spring|autumn|fall|trip)|this\s+(?:week|month|winter|summer)|for\s+\d+\s+(?:days?|dives?|nights?|people|guests?|pax|adults?)|(?:on|in|from|starting)\s+(?:the\s+)?(?:(?:jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)\w*\s+\d{1,2}|\d{1,2}(?:st|nd|rd|th)?\s+(?:of\s+)?(?:jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)\w*)|202[789]|tomorrow|de\s+retour|nous\s+revenons|volveremos|regresaremos|torniamo|torneremo|wracamy|wr[óo]cimy|kommen\s+wieder)\b|верн[её]мся|приедем\s+снова|سنعود|راجعين|再来|回来)/iu', $low)
        && !lara_is_peak_holiday_private_boat_inquiry($trim)) {
        return true;
    }

    // 4. Longer conversational messages (>= 9 words) without a question mark that contain ZERO diving/tourism/booking/operational/greeting signals
    $wordCount = count(preg_split('/\s+/u', $trim, -1, PREG_SPLIT_NO_EMPTY) ?: []);
    if ($wordCount >= 9 && !str_contains($low, '?') && !str_contains($low, '؟') && !str_contains($low, '？')) {
        $hasGuestSignal = (bool) preg_match('/(\b(dive(?:d|s)?|diving|divers?|first\s+time|never\s+dived|scuba|snorkel\w*|padi|open water|advanced|owd|aowd|dsd|intro|e-?learning|specialt(?:y|ies)|rescue|divemaster|bundles?|packages?|packs?|ras mohammed|ras mohamed|tiran|thistlegorm|white island|boats?|yachts?|speedboats?|catamarans?|charters?|chartering|private|guests?|pax|people|persons?|adults?|children|kids?|excursions?|cruises?|rent(?:ing|al)?|hir(?:e|ing)|sharm|red sea|courses?|cours|corsi?|cursos?|buceo|bucear|buceado|buceamos|buceador\w*|primera vez|sin experiencia|bautismos?|quiero|queremos|buscamos|nos\s+gustar[íi]a|puedo|puedes|podemos|podr[íi]a\w*|quisiera|inmersi[óo]n\w*|embarcaci[óo]n|barcos?|yates?|lanchas?|privad[oa]s?|alquil\w*|ch[áa]rter|excursi[óo]n\w*|cruceros?|personas?|adultos?|ni[ñn][oa]s?|salidas?|ma[ñn]ana|traslado|recogida|recog(?:er\w*|e|en|emos|eis)|recoj\w*|(?:nos|me|os)\s+busc(?:a|an|ais|aran)|buscar(?:nos|me|os)|informaci[óo]n|necesit\w*|disponibilidad|brevetto|brevet\w*|essayer|provare|prova|prima volta|domani|oggi|voglio|adesso|posso|possiamo|vorrei|vorremmo|vogliamo|cerchiamo|ci\s+piacerebbe|quando|dove|prezzo|prezzi|quanto|costa|costano|barche|barca|motoscafo|motoscafi|gommon[ei]|privato|privata|privati|noleggi\w*|escursion\w*|crocier\w*|uscit[ae]|person[ae]|adulti|bambin[oi]|bateaux?|hors-bord|priv[ée]\w*|privatiser|sorties?|croisi[èe]res?|personnes?|adultes?|enfants?|louer|location|affr[èée]t\w*|voudrions|voudrais|voudrait|aimerions|aimerais|aimerait|souhaitons|souhaite|souhaiterions|cherchons|cherche|voulons|plong[ée]\w*|plonger|plongeu(?:rs?|ses?)|getaucht|forfait|combien|tarifs?|without\s+(?:any\s+|a\s+)?certificat\w*|certificat\w*|license|licence|medical|no-fly|flight|visa|visto|visum|wiz[ayę]|aeroporto|aeropuerto|a[ée]roport|flughafen|lotnisk\w*|egitto|egipto|[ée]gypte|[äa]gypten|sinai|wetsuits?|drysuits?|water\s+temp\w*|neopren\w*|wassertemperatur\w*|wasser\s+im\s+(?:januar|februar|winter|dezember|m[äa]rz)|combinaison\w*|mut[ae]|piank\w*|skafand\w*|collect(?:\s+from|\s+us|\s+me)?|passate|venite(?:\s+a\s+prender\w*)?|prender(?:ci|mi|vi)|(?:ci|mi|vi)\s+prendete|pasan|(?:nous|me)\s+(?:cherch(?:er|ez|ent|ons)|r[ée]cup[ée]r(?:er|ez|ent|ons))|rate|rates|kurse?|kurs(?:u|y|em|ie|ach|[óo]w)?|tauch\w*|schnorchel\w*|wie\s*viel|kostet|kosten|privat(?:es|en|e|er)?\s+boot|boot(?:e|s(?:tour|fahrt|ausflug|tauch\w*))?|(?:auf\s+dem|mit\s+dem|vom|zum|ein)\s+boot|schiff\w*|yachten?|schnellboote?|chartern|mieten|ausfl[üu]g\w*|g[äa]sten?|erwachsen\w*|kinder\w*|m[öo]chten|moechten|personen|privat\w*|anf[äa]nger\w*|anfaenger\w*|schnuppertauchen|tauchschein\w*|zertifizier\w*|zertifikat\w*|principiant\w*|d[ée]butant\w*|pocz[ąa]tkuj\w*|bapt[êe]mes?|battesim[oi]|r[ée]serv\w*|prenot\w*|transfert|hotelu|odbi[óo]r\w*|odbier\w*|odebra[ćc]|kt[óo]rej|do[śs]wiadczenia|zrobi[ćc]|jacht\w*|[łl][óo]d[źz]\w*|[łl]odz\w*|prywatn\w*|motor[óo]wk\w*|katamaran\w*|czarter\w*|wynaj\w*|wypo[żz]ycz\w*|rejs\w*|chcemy|chc[ęe]|chcia[łl]\w*|chcieli(?:by[śs]my)?|szukamy|szukam|os[óo]b|osoby|osoba|doros[łl]\w*|dzieci\w*|koszt\w*|trwa\w*|godzin\w*|pytani[aeu]|potrzeb\w*|cen[ay]|cuesta|cuestan|geld|zur(?:ü|u|ue)ck\w*|erstatt\w*|r(?:ü|u|ue)ckzahl\w*|betrag|anzahlung\w*|vorauszahlung\w*|kaution\w*|abgesagt\w*|storniert\w*|barzahlung|in\s+bar|zahlen|bezahl\w*|zahlung\w*|kreditkart\w*|ec-karte|bankkarte|akzeptier\w*|dinero|recuperar|anticipo|dep[óo]sito|cancelaron|devu[eé]lv\w*|devolver\w*|devuelt[oa]s?|reembols\w*|tarjetas?\s+de\s+(?:cr[ée]dito|d[ée]bito)|pagar\w*|acept\w*|argent|rembours\w*|payer|paiement\w*|acceptez(?:-vous)?|prenez(?:-vous)?|restituer|acompte|arrhes|montant|annulation|annul[ée]e?|rende|rendent|rendre|rendez|esp[èe]ces|cartes?\s+(?:bancaires?|de\s+cr[ée]dit|de\s+d[ée]bit|visa|mastercard)|contanti|cart[ae]\s+di\s+(?:credito|debito)|pagament\w*|pagare|accett\w*|a\s+bordo|efectivo|got[óo]wk\w*|kart[aąęy]\s+(?:kredytow\w*|p[łl]atnicz\w*|debetow\w*)|p[łl]atno[śs]\w*|p[łl]aci[ćc]|zap[łl]aci[ćc]|akcept\w*|dzie[ńn]\s+dobry|[łl][óo]d\w*|soldi|rimbors\w*|restituzion\w*|acconto|caparra|(?:la|una)\s+gita|gita\s+(?:in\s+barca|cancellat[ae])|cancellat[oaei]|cancellazion\w*|chiedo|chiediamo|esigo|esigiamo|pretendo|pretendiamo|pieni[aąeę]dz\w*|zwrot\w*|zwr[óo][ćc]\w*|zwr[óo]ci[ćc]|kwot\w*|zaliczk\w*|wp[łl]at\w*|wycieczk\w*|odwo[łl]an\w*|reimburse\w*|deposit|cancellation|cancelled|american\s+express|amex|mastercard|van|what\s+time|arriv(?:e|ed|ing|al)|rooms?|chambres?|habitaci[óo]n(?:es)?|camer[ae]|zimmer\w*|pok[óo]j\w*|checked\s+in|reception|lobby|gate|tomorrow|today|tonight|morning|demain|aujourd\'hui|morgen|jutro|[àa]\s+bord|on\s+board|an\s+bord|repas|d[ée]jeuner|v[ée]g[ée]tarien\w*|meals?|lunch|food|vegetarian\w*|vegan\w*|halal|allerg\w*|gluten|comida|pranzo|mittagessen|sizes?|shoe\s*sizes?|foot\s*sizes?|heights?|weights?|shoes?|booties|fins?|bcds?|regulators?|masks?|chest|waist|measurements?|(?:1[1-9]\d|20\d)\s*cm|(?:[2-9]\d|1[0-6]\d)\s*kg|(?:[6-9]\d|[12]\d\d)\s*lbs?|[456]\s*ft(?:\s*\d{1,2}(?:\s*in)?)?|1\s*m\s*[1-9]\d|1[.,][1-9]\d\s*m|(?:eu|us|uk)\s*[234]\d(?:[.,]5)?|2?xs|x{1,3}l|(?:size|taille|talla|taglia|rozmiar|gr[öo](?:ß|ss)e)\s*(?::\s*)?(?:2?xs|s|m|l|x{1,3}l|[234]\d)|k[öo]rpergr[öo](?:ß|ss)e\w*|schuhgr[öo](?:ß|ss)e\w*|kleidergr[öo](?:ß|ss)e\w*|schuh(?:e|en)?\s*[234]\d|\d{3}\s*cm\s*gro(?:ß|ss)|gewicht\w*|flossen|tarierd\w*|jacket\w*|brustumfang|pointures?|poids|palmes|gilet\s+stabilisateur|mensurations?|(?:ma|mon|notre|votre)\s+taille|taille\s*(?::\s*)?\d{2,3}|altezz[ae]|statura|peso|pesos|scarpe|piede|piedi|pinne|misur[ae]|tagli[ae]|gav|alturas?|estaturas?|mido|mide|medimos|tallas?|calzados?|zapatos?|aletas?|chalecos?|wzrost\w*|wag[aąęi]|rozmiar\w*|obuwi\w*|numer\s+buta|but(?:y|[óo]w)?\s*[234]\d|p[łl]etw\w*|invoices?|rechnung\w*|factures?|fattur[ae]|facturas?|faktur[ayę]\w*|towels?|cameras?|gopro|luggage|(?:hi|hello|dear|hey)\s+lara|bonjour|bonsoir|hola|saludos|ciao|buongiorno|buon\s+pomeriggio|buonasera|hallo|guten\s+tag|bus|shuttle|minibus|driver|main\s+gate|a\s+che\s+ora|pulmino|abholung|abholen|abgeholt|hol(?:t|en|st)\s+(?:(?:ihr|sie|du|wir|man|der\s+fahrer|euer\s+fahrer)\s+)?(?:uns|mich|euch)|wann\s+holt|uhrzeit|ramassage|[àa]\s+quelle\s+heure|navette|a\s+qu[ée]\s+hora|vat|receipt\w*|t[íi]tulo|licencias?|beginners?|couples?|trips?|tours?|price|prices|cost|how much|book|booking|reserve|reservation|available|availability|hotel|pickup|pick up|transfer|check-in|checkin|passport|certified|nitrox|equipment|omar|oceano|nizar|gear|pay|payment|cash|card|credit|debit|currency|exchange\s*rate|usd|egp|gbp|eur|euros?|dollars?|d[óo]lares?|dollari|dolar\w*|pounds?|marketing department|advertising|partnership|collaborat|influencer|media kit|press|b2b|tour operator|travel agency|whatsapp|telegram|e-?mail(?:ed|ing|s)?|new year|2027|resolution\w*|starter[- ]?kits?|kits? de d[ée]marrage|bonne ann[ée]e|frohes neues|neues jahr|buon anno|capodanno|nowy rok|nowego roku|zestaw\w*\s+startow\w*|neujahr|silvester|nouvel an|feliz a[ñn]o|a[ñn]o nuevo|nochevieja)\b|غوص|غواص|معتمد|غطس|غطسات|سنوركل|دورة|كورس|رحلة|رحلات|سعر|اسعار|أسعار|بكم|كم\s+السعر|تكلفة|حجز|استفسار|باق(?:ة|ه|ات)|شرم|يخت|يخوت|مركب|مراكب|قوارب|لنش|لنشات|خاص|خاصة|تأجير|إيجار|ايجار|استئجار|أشخاص|اشخاص|أفراد|افراد|فندق|غرف[ةه]|غد(?:ا|اً)?|اليوم|وجب[ةه]|غداء|نباتي|مرحبا|السلام\s+عليكم|توصيل|ر[أا]س\s+محمد|تيران|ثيسلجورم|نايتروكس|نيتروكس|وايت\s+[آا]يلاند|باص|موعد\s+التحرك|بواب[ةه]|بدل[ةه]\s+غوص|درج[ةه]\s+حرار[ةه]|مبتدئ|تجرب[ةه]|تجريب\w*|[أا]جرب|نجرب|خبر[ةه]|شهاد[ةه]|رخص[ةه]|دايف|واتساب|ايميل|بريد|شراكة|استرجاع|استرداد|نسترد|تسترد|يسترد|[اأإ]رجاع|[أا]موال\w*|فلوس\w*|مبلغ\w*|عربون\w*|قارب|رحل\w*|[إا]لغاء|نطالب|[أا]طالب|نريد|نرغب|نود|نبحث|عاوزين|عايزين|اتلغى|دفع[ةه]?|الدفع|تقبلون|فيزا|ماستركارد|جنيه|دولار|يورو|عملة|جواز|تأشيرة|بطاق[ةه]|نقد[ااً]?|كاش|عام جديد|سنة جديدة|ر[أا]س السنة|بداية العام|باقة البداية|дайв\w*|погруж\w*|погруз\w*|сертификат\w*|инструктор\w*|попробов\w*|лиценз\w*|нович\w*|сноркл|(?:^|[^\p{L}])курс|экскурси\w*|прогулк\w*|лодк\w*|катер\w*|частн\w*|аренд\w*|чартер\w*|человек\w*|хотим|хотели|ищем|цен|стоим|сколько|шарм|яхт|отел|номер\w*|завтра|сегодня|обед|здравствуйте|брон|трансфер\w*|автобус\w*|выезд\w*|забер\w*|забира\w*|рас\s+мохаммед|тиран\w*|тистлегорм\w*|найтрокс|дейли|бел\w+\s+остров\w*|маск\w*|трубк\w*|доллар\w*|евро|фунт\w*|валют\w*|паспорт\w*|банковск\w*|кредитн\w*|принима\w*|расплат\w*|платить|заплатить|гидрокостюм\w*|температур\w*|новый год|нового года|новым годом|старт[- ]?набор|immersion|prezz|corso|barca|tauch|schnorchel|preis|plong|tarif|nurkow|cen|во\s+сколько|приезд\w*|возврат\w*|верн(?:ите|уть)|отдать|отдайте|отдай|сумму|предоплату|аванс\w*|задаток|задатк\w*|оплачен\w*|оплат\w*|депозит\w*|карт(?:ой|у|ы)|наличн\w*|деньги|денег|жалоб\w*|潜水|深潜|体验潜|浮潜|游艇|包船|快艇|私人|租船|船|价格|多少钱|课程|考证|考取|潜水证|执照|学潜水|预订|预约|接送|接我们|接我|来接|去接|酒店|度假村|房间|房号|明天|今天|午餐|素食|您好|你好|高氧|船潜|穆罕默德|蒂朗|沉船|湿衣|防寒衣|水温|新年|跨年|元旦|入门套装|退款|退钱|退还|退回|退掉|定金|押金|订金|取消|投诉|信用卡|银行卡|现金|支付|付款|刷卡|微信|支付宝|美金|美元|欧元|埃镑|英镑|汇率|护照|签证|(?<![\p{L}])(?:(?:ال)?(?:طول(?:ي|ه|ها|ك|نا|هم)?|وزن(?:ي|ه|ها|ك|نا|هم)?|مقاس(?:ي|ه|ها|ك|نا|هم|ات)?)|حذاء|أحذية|احذية|جزم[ةه]|زعانف|فاتور[ةه]|إيصال)(?![\p{L}])|(?:1[1-9]\d|20\d|١[١-٩][٠-٩]|٢٠[٠-٩])\s*(?:سم|سنتيمتر)|(?:[2-9]\d|1[0-6]\d|[٢-٩][٠-٩]|١[٠-٦][٠-٩])\s*(?:كجم|كغ|كيلو)|(?<![\p{L}])(?:рост(?:а|у|ом)?|вес(?:а|у|ом)?|обув\w*|размер\w*|ласт\w*|ботин\w*|жилет\w*|компенсатор\w*|стоп[аыуе]|ног[аи]\s*[234]\d|сч[её]т(?:а|у)?|квитанци\w*)(?![\p{L}])|(?<![\p{L}\d])(?:1[1-9]\d|20\d)\s*см(?![\p{L}])|(?<![\p{L}\d])(?:[2-9]\d|1[0-6]\d)\s*кг(?![\p{L}])|身高|体重|鞋码|脚码|尺码|脚长|脚蹼|蛙鞋|浮力背心|胸围|腰围|发票|收据|(?:1[1-9]\d|20\d)\s*(?:厘米|公分)|(?:[2-9]\d|1[0-6]\d)\s*(?:公斤|千克)|[234]\d\s*码)/u', $low);
        if (!$hasGuestSignal && !lara_is_peak_holiday_private_boat_inquiry($trim) && lara_match_hotel_zone($trim) === null) {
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
    $normLow = str_replace(["\u{2019}", "\u{2018}", "\u{02BC}", "\u{2032}", "\u{FF07}"], "'", mb_strtolower(trim($text), 'UTF-8'));
    $low = (string) (preg_replace('/\s+/u', ' ', $normLow) ?? $normLow);
    if ($low !== '' && lara_is_escalation_message($low)) {
        return 'escalation';
    }
    if (lara_should_skip_message($text)) {
        return 'skip';
    }
    if (preg_match('/(\b(marketing department|advertising opportunity|partnership|collaborat|influencer|media kit|press|b2b|tour operator|travel agency)\b|إدارة التسويق|تعاون إعلامي|شراكة)/u', $low)) {
        return 'partnership';
    }
    $euroBoatNounCls = '(?:bateaux?|yachts?|hors-bord|catamarans?|voiliers?|boot(?:e|en|es|s)?|yachten?|schnellboot\w*|schiff\w*|katamaran\w*|barca|barche|motoscaf[oi]|gommon[ei]|catamaran[oi]|[łl][óo]d[źz]\w*|[łl]odz\w*|[łl][óo]dk\w*|jacht\w*|motor[óo]wk\w*|barcos?|yates?|lanchas?|catamar[áa]n\w*|embarcaci[óo]n\w*|veleros?)';
    $euroPrivAdjCls  = '(?:priv[ée]e?s?|privat(?:e|es|en|er|em|o|a|i)?|privad[oa]s?|prywatn[yaeiąęo]\w*|wy[łl][ąa]czno[śs][ćc]|exclusiv[oaie]s?|esclusiv[oaie])';
    $hasExplicitPrivateClassify = (bool) preg_match('/(\b(private\s*(?:boats?|yachts?|charters?|speed\s*-?\s*boats?|ribs?|catamarans?)|speed\s*-?\s*boats?|charter|privat(?:boot|yacht|schiff|charter|katamaran|schnellboot)\w*)\b|\b(?:our\s+own|my\s+own|own|exclusive)\s+(?:[\p{L}\d-]+\s+){0,3}(?:boats?|yachts?|speed\s*-?\s*boats?|ribs?|catamarans?|vessels?)\b|\b(?:boats?|yachts?|speed\s*-?\s*boats?|ribs?|vessels?)\s+(?:just\s+|only\s+|exclusively\s+)?for\s+(?:us|our\s+(?:family|group|party)|my\s+(?:family|group))\b|\b(?:charter(?:ing)?|rent(?:ing|al)?|hir(?:e|ing))\s+(?:a\s+|an\s+|the\s+|our\s+)?(?:[\p{L}\d-]+\s+){0,3}(?:boats?|yachts?|speed\s*-?\s*boats?|ribs?|catamarans?|vessels?)\b|\b(?:yacht|boat|catamaran|speedboat)\s+charter\b|\b(?:noleggi(?:are|o)(?:\s+d(?:\'|i\s+))?|affitt(?:are|o)(?:\s+d(?:\'|i\s+))?)\s*(?:un[oa\']?\s+)?(?:[\p{L}-]+\s+){0,2}(?:barca|yacht|motoscafo|gommone|catamarano)\b|\b(?:boot|yacht|schnellboot|katamaran|schiff)\w*\s+(?:mieten|chartern)\b|\b(?:mieten|chartern)\s+(?:ein\w*\s+)?(?:boot|yacht|schnellboot|katamaran)\w*\b|\b(?:privatiser|louer|affr[èée]ter|(?:location|privatisation|affr[èée]tement)\s+d(?:\'|e\s+)(?:un\s+|une\s+)?)\s*(?:un\s+|une\s+)?(?:[\p{L}-]+\s+){0,2}(?:bateau|yacht|hors-bord|catamaran|voilier)[xs]?\b|\b(?:czarter\w*|wynaj(?:em|m\w*|[ąa][ćc])|wypo[żz]ycz\w*)\s+(?:[\p{L}-]+\s+){0,2}(?:[łl][óo]d[źz]\w*|[łl]odz\w*|[łl][óo]dk\w*|jacht\w*|motor[óo]wk\w*|katamaran\w*)\b|\b(?:alquil(?:ar|er(?:\s+de)?)|fletar|ch[áa]rter\s+de)\s*(?:un[oa]?\s+)?(?:[\p{L}-]+\s+){0,2}(?:barco|yate|lancha|catamar[áa]n|embarcaci[óo]n|velero)s?\b|(?:يخت|مركب|لنش|لانش|قارب|كاتاماران)[^\n.!?؟]{0,40}خاص|خاص[^\n.!?؟]{0,40}(?:يخت|مركب|لنش|لانش|قارب|كاتاماران)|(?:إيجار|ايجار|تأجير|استئجار)\s+(?:[\p{L}]+\s+){0,2}(?:يخت|مركب|قارب|لنش|لانش)|لانش|قارب\s+سريع|частн\w*\s+(?:[\p{L}-]+\s+){0,2}(?:яхт|лодк|катер|катамаран)\w*|аренд\w*\s+[^\n.!?]{0,40}(?:яхт|лодк|катер|катамаран)|(?:私人|包|独享|专属|租|包租)[\p{Han}\s\d]{0,8}(?:游艇|包船|快艇|船|帆船)|包船|包游艇)/iu', $low)
        || (bool) preg_match('/\bprivate\b[^.!?]{0,115}\b(?:boats?|yachts?|charters?|catamarans?|vessels?|speed\s*-?\s*boats?|ribs?)\b|\b(?:boats?|yachts?|charters?|catamarans?|speed\s*-?\s*boats?|ribs?)\b[^.!?]{0,85}\bprivate\b|\bprivate\s+(?:half[- ]?day\s+|full[- ]?day\s+)?snorkel\w*\s+(?:trip|tour|excursion)\b|\b' . $euroPrivAdjCls . '\b[^.!?]{0,95}\b' . $euroBoatNounCls . '\b|\b' . $euroBoatNounCls . '\b[^.!?]{0,95}\b' . $euroPrivAdjCls . '\b/iu', $low);
    $asksSharedInClassify = (bool) preg_match('/(?:\bshared[- ]*(?:boat|yacht|daily|trip|tour|snorkel\w*)\b|€\s*55\b|\b55\s*€)/iu', $low)
        && !$hasExplicitPrivateClassify
        && !preg_match('/\bvs\.?\s+private\b/iu', $low);
    $hasNy2027Campaign = (bool) preg_match('/(#seacollege2027|\b(?:starter[- ]?kits?|start[- ]the[- ]year|dive\s+resolution|year[- ]in[- ]review|smart\s+spending|kits?\s+de\s+d[ée]marrage|zestaw\w*\s+startow\w*)\b|باقة\s+البداية|старт[- ]?набор|新年套餐|入门套装)/iu', $low);
    if (!$asksSharedInClassify && !$hasNy2027Campaign && $hasExplicitPrivateClassify) {
        return 'private_boat';
    }
    if (preg_match('/(#seacollege2027|\bnew year\s*2027\b|\b2027\b.*?\b(celebrat\w*|theme|starter[- ]?kits?|kits?|vip|poll|challenge|resolution\w*|holiday|campaign|d[ée]marrage|startow\w*)\b|\b(starter[- ]?kits?|start[- ]the[- ]year|dive resolution|year[- ]in[- ]review|smart spending|capodanno|buon anno|nowy rok|nowego roku|zestaw\w*\s+startow\w*|neujahr|frohes neues|neues jahr|silvester|nouvel an|bonne ann[ée]e|kits? de d[ée]marrage|feliz a[ñn]o|a[ñn]o nuevo|nochevieja)\b|عام\s*2027|عام جديد|سنة جديدة|ر[أا]س السنة|بداية العام|باقة البداية|новый год|нового года|новым годом|с новым|старт[- ]?набор|新年快乐|2027\s*新年|跨年|元旦|新年套餐|入门套装)/u', $low)) {
        return 'new_year_2027';
    }
    if (!$asksSharedInClassify && (
        $hasExplicitPrivateClassify
        || preg_match('/(\b(yacht|omar\s*4|oceano|nizar)\b|яхт)/iu', $low)
    )) {
        return 'private_boat';
    }
    // NY2027 handled above; legacy charter check preserved below
    if (false) {
        return 'private_boat';
    }
    $sportMod   = '(?:scuba|dive|diving)';
    $agencyCred = '(?:padi|ssi|naui|cmas|bsac|sdi|tdi|raid|scuba|dive|diving)';
    $agencySeq  = "(?:{$agencyCred}(?:\\s+(?:or|and|nor|oder|ou|o|lub|i|\\/)\\s+{$agencyCred})?\\s+){0,2}";
    $levelCred  = '(?:open\s+water(?:\s+diver)?|advanced(?:\s+open\s+water(?:\s+diver)?)?|owd|aowd|rescue(?:\s+diver)?|divemaster)';
    $credPhrase = "(?:{$agencySeq}(?:{$levelCred}\\s+(?:{$sportMod}\\s+)?)?(?:certificat\\w*(?:\\s+cards?)?|licen[cs]es?)|{$agencySeq}{$levelCred}(?:\\s+{$sportMod})?\\s+cards?|(?:{$agencyCred}(?:\\s+(?:or|and|nor|\\/)\\s+{$agencyCred})?\\s+){1,2}cards?)";
    $trailPrep   = "(?:de|di|da|do|en|in|for|fuer|für|w|z|na|of|du|d['’])";
    $trailDiving = "(?:plong[ée]e|buceo|sub(?:acque[oaie])?|nurk\\w*|tauch\\w*|diving|scuba)";
    $trailCredReq = "(?:(?:\\s+{$trailPrep})?(?:\\s+{$trailDiving})?(?:\\s+{$agencyCred}){0,2}(?:\\s+{$levelCred})(?:\\s+cards?)?|(?:\\s+{$trailPrep})?(?:\\s+{$trailDiving})?(?:\\s+{$agencyCred}){1,2}(?:\\s+cards?)?|(?:\\s+{$trailPrep})?\\s+{$trailDiving}(?:\\s+cards?)?)";
    $trailCred   = "(?:{$trailCredReq})?";
    $ruTrailCredReq = "(?:(?:\\s+(?:по\\s+дайвингу|дайвинга|дайвера|{$agencyCred}|пади)){1,2}(?:\\s+(?:{$levelCred}|опен\\s+вотер|адванс\\w*))?|(?:\\s+(?:{$levelCred}|опен\\s+вотер|адванс\\w*)))";
    $ruTrailCred = "(?:{$ruTrailCredReq})?";
    $explicitAgency   = '(?:padi|ssi|naui|cmas|bsac|sdi|tdi|raid)';
    $explicitCredSeq  = "(?:(?:{$explicitAgency}|{$levelCred})(?:\\s+(?:{$explicitAgency}|{$levelCred})){0,2})";
    $arAgencyExplicit = "(?:\\s+بادي|\\s*{$explicitAgency}\\b)";
    $arLevelExplicit  = "(?:\\s+(?:[أا]وبن\\s*ووتر|ادفانسد|أدفانسد)|\\s*{$levelCred}\\b)";
    $arTrailCredReq   = "(?:(?:\\s+(?:في|من|لدى|غوص|الغوص)){0,2}{$arAgencyExplicit}{1,2}{$arLevelExplicit}?|(?:\\s+(?:في|من|لدى|غوص|الغوص)){0,2}{$arAgencyExplicit}?{$arLevelExplicit})";
    $arTrailCred = "(?:(?:\\s+(?:في|من|لدى))?(?:\\s*(?:غوص|الغوص|بادي|{$agencyCred})){0,2}(?:\\s*(?:[أا]وبن\\s*ووتر|ادفانسد|أدفانسد|{$levelCred})){0,2})?";
    $enNegQuant = "(?:neither(?:\\s+one)?|none|not\\s+(?:a\\s+single\\s+)?one|not\\s+any|not\\s+(?:all|both|every(?:one|body))|no\\s+one|nobody)";
    $enVerbStop = "(?!has\\b|have\\b|had\\b|holds?\\b|held\\b|is\\b|are\\b|am\\b|was\\b|were\\b|got\\b|gotten\\b|get\\b|gets\\b|became\\b|become\\b|becomes\\b|nor\\b|(?:i|we|they|he|she)\\s+(?:am|are|is|have|has|hold|holds|got)\\b|i'(?:m|ve)\\b|(?:we|they)'(?:re|ve)\\b|(?:he|she)'s\\b|but\\b|however\\b|whereas\\b|while\\b|though\\b|although\\b|so\\b|and\\s+(?:i|we|they|he|she)\\b)";
    $neitherNoneSubj = "(?:(?:{$enNegQuant}|no\\s+(?!{$agencyCred}\\b|{$levelCred}\\b|certificat\\w*\\b|licen[cs]es?\\b|cards?\\b|experience\\b|prior\\b|previous\\b|problem\\b|worries\\b|thanks\\b|thank\\b|doubt\\b|rush\\b){$enVerbStop}[\\p{L}]++)(?:\\s+{$enVerbStop}[\\p{L}\\p{N}\\-]++(?:'s)?){0,7}|neither\\s+(?:[\\p{L}\\p{N},\\-]++(?:'s)?\\s++){1,7}nor\\s+[\\p{L}\\p{N}\\-]++(?:'s)?(?:\\s+{$enVerbStop}[\\p{L}\\p{N}\\-]++(?:'s)?){0,6})";
    $subj3p = "(?:i|we|they|he|she|someone|one\\s+of\\s+us|and\\s+(?:i|me)|(?:my|our|his|her|their)\\s+\\p{L}+)";
    $enPreNotAdv = "(?:(?:still|really|definitely|certainly|actually|currently|unfortunately|sadly)\\s+)?";
    $beNeg = "(?:(?:i\\s*(?:am|'m)|(?:we|they|you)\\s*(?:are|'re)|(?:he|she)\\s*(?:is|'s))\\s+{$enPreNotAdv}not|(?:[a-z]+)'(?:re|s|m)\\s+{$enPreNotAdv}not|(?:are|is|am|was|were)\\s+{$enPreNotAdv}not|aren'?t|isn'?t|wasn'?t|weren'?t|(?:{$subj3p}\\s+)?(?:(?:have|has|had)\\s+{$enPreNotAdv}not\\s+(?:ever\\s+)?|(?:haven'?t|hasn'?t|hadn'?t)\\s+(?:(?:ever|yet)\\s+)?|(?:(?:have|has|had|'ve|'d)\\s+)?never\\s+(?:ever\\s+)?)been)";
    $enInchNeg = "(?:(?:{$subj3p}\\s+)?(?:do\\s+{$enPreNotAdv}not|don'?t|does\\s+{$enPreNotAdv}not|doesn'?t|did\\s+{$enPreNotAdv}not|didn'?t)\\s+(?:(?:ever|yet)\\s+)?(?:get|become)|(?:{$subj3p}\\s+)?(?:(?:haven'?t|hasn'?t|hadn'?t|(?:have|has|had)\\s+{$enPreNotAdv}not)\\s+(?:(?:ever|yet|still)\\s+)?(?:got(?:ten)?|become)|(?:(?:have|has|had|'ve|'d)\\s+)?never\\s+(?:ever\\s+)?(?:got(?:ten)?|became|become)))";
    $hasCertifiedNitroxPack = (bool) preg_match('/(\b((?:[2-9]|1\d|20)[-\s]+(?:(?:boat|fun|daily|reef|wreck|tank)[-\s]+)?(?:dive[-\s]*pack(?:age)?s?|dives|plong[ée]es?|immersion[ei]|tauchg(?:ä|a|ae)ng(?:e|en)?|nurkowa(?:[ńn]|niach|nia)|inmersiones)|dive[-\s]+pack(?:age)?s?|daily\s+(?:boat\s+)?div(?:ing|es)|forfaits?\s+(?:de\s+)?plong[ée]e|pacchett[oi]\s+immersion[ei]|tauchpakete?|pakiety?\s+nurkow\w*|paquetes?\s+de\s+buceo)\b|(?:[2-9]|1\d|20)\s*(?:غطسات|погружен\w*|дайв\w*|次?(?:船|岸|夜)?潜)|باق(?:ة|ه|ات)\s+الغوص|пакет\w*\s+(?:дайв\w*|погружен\w*)|дейли|船潜套餐|高氧船潜|潜水套餐)/u', $low);
    $enDetUnit = "(?:any|a|an|the|(?:my|our|your|his|her|their)(?:\\s+\\p{L}++'s)?)";
    $enDet = "(?:(?:either|neither)\\s+)?(?:{$enDetUnit}(?:,?\\s+(?:or|nor|and)\\s+{$enDetUnit})?\\s+)?";
    $enCoordCred = "(?:,?\\s+(?:or|nor)\\s+{$enDet}{$credPhrase}{$trailCred})?";
    $latCoordCred = "(?:,?\\s+(?:or|nor|ni|n[ée]|o|ou|oder|noch|lub|albo|ani|y|e|et|und|i)\\s+(?:el\\s+|la\\s+|los\\s+|las\\s+|il\\s+|lo\\s+|i\\s+|gli\\s+|le\\s+|l'[ ]?|de\\s+|du\\s+|des\\s+|d'[ ]?|un\\s+|una\\s+|uno\\s+|une\\s+|unos\\s+|unas\\s+|alcun[oaie]?\\s+|nessun[oaie]?\\s+|aucun\\w*\\s+|ning[úu]n\\w*\\s+|[żz]adn\\w*\\s+|kein\\w*\\s+|any\\s+|mon\\s+|ma\\s+|mes\\s+|ton\\s+|ta\\s+|tes\\s+|son\\s+|sa\\s+|ses\\s+|notre\\s+|nos\\s+|votre\\s+|vos\\s+|leur\\s+|leurs\\s+|mi\\s+|mis\\s+|tu\\s+|tus\\s+|su\\s+|sus\\s+|nuestr[oa]s?\\s+|vuestr[oa]s?\\s+|il\\s+mio\\s+|la\\s+mia\\s+|il\\s+nostro\\s+|la\\s+nostra\\s+|i\\s+miei\\s+|i\\s+nostri\\s+|i\\s+loro\\s+|m[óo]j\\s+|mo(?:j|i)\\w*\\s+|tw[óo]j\\s+|two(?:j|i)\\w*\\s+|(?:nasz\\w*|nasi)\\s+|(?:wasz\\w*|wasi)\\s+|sw[óo]j\\s+|swo(?:j|i)\\w*\\s+|jego\\s+|jej\\s+|ich\\s+|ein\\w*\\s+|der\\s+|die\\s+|das\\s+|den\\s+|mein\\w*\\s+|dein\\w*\\s+|sein\\w*\\s+|ihr\\w*\\s+|unser\\w*\\s+|euer\\w*\\s+|eur\\w*\\s+)?(?:(?:{$agencyCred}|{$levelCred})\\s+){0,2}(?:(?:brevett[oi]|certificat[oaie]s?|licenz[ae]|certificaci(?:[óo]n|ones)|t[íi]tulos?|licencias?|brevets?|certificat\\w*|niveaux?|licences?|tauchschein\\w*|schein\\w*|zertifizier\\w*|zertifikat\\w*|lizenz\\w*|certyfikat\\w*|licencj\\w*|uprawnie[ńn]|stopni\\w*|certifications?|licen[cs]es?){$trailCred}|(?:tesser[ae]|cart[ae]|tarjetas?|carnets?|carn[ée]s?|cartes?|karten?|kart[aąęy]?|cards?){$trailCredReq}))?";
    $ruPossUnit = "(?:(?:никак|сво|мо|наш|ваш|тво)\\w*|его|е[её]|их)";
    $ruPoss = "(?:никак\\w*\\s+)?(?:{$ruPossUnit}(?:,?\\s+(?:ни|и|или)\\s+{$ruPossUnit})?\\s+)?";
    $ruCoordCred = "(?:,?\\s+(?:и|или|ни)\\s+{$ruPoss}(?:(?:сертификат\\w*|лиценз\\w*|удостоверен\\w*){$ruTrailCred}|карт\\w*{$ruTrailCredReq}))?";
    $enCertTail = "(?:\\s+(?:in|for|as)(?:\\s+an?)?)?(?:\\s+(?:{$agencyCred}|{$levelCred})){0,3}(?:\\s+divers?)?(?:\\s+(?:in|for)\\s+(?:{$agencyCred}\\s+){0,2}{$levelCred})?";
    $itDetUnit = "(?:il\\s+(?:mio|nostro|suo|tuo)|la\\s+(?:mia|nostra|sua|tua)|i\\s+(?:miei|nostri|suoi|tuoi|loro)|le\\s+(?:mie|nostre|sue|tue|loro)|il|lo|la|i|gli|le|dei|degli|delle|un|uno|una|nessun[oaie]?|alcun[oaie]?)";
    $itDet = "(?:n[ée]\\s+)?(?:{$itDetUnit}(?:,?\\s+(?:n[ée]|o)\\s+{$itDetUnit})?\\s+|(?:l'|un')\\s*)?";
    $itVerbStop = "(?!(?:non|neanche|nemmeno|neppure|mai|n[ée]|ho|hai|ha|abbiamo|avete|hanno|avev\\w*|sono|sei|è|siamo|siete|ero|era|eravamo|erano|mi|ti|si|ci|vi|ma|per[òo]|mentre|bens[ìi]|eppure|e\\s+(?:io|noi))(?![\\p{L}]))";
    $itNegSubj = "(?:(?:nessun[oaie]?|neanche|nemmeno|neppure|non\\s+(?:tutt[iaeo]|entramb[ie]))(?:\\s+{$itVerbStop}[\\p{L}\\p{N}']++){0,7}\\s+|n[ée]\\s+(?:[\\p{L}',\\-]++\\s++){1,7}n[ée]\\s+[\\p{L}\\p{N}']++\\s+(?:{$itVerbStop}[\\p{L}\\p{N}']++\\s++){0,6})";
    $itNegPre  = "(?:(?:non|mai)\\s+|{$itNegSubj}(?:(?:non|neanche|nemmeno|neppure|mai)\\s+)?)";
    $esDetUnit = "(?:el|la|los|las|un|una|unos|unas|mi|mis|tu|tus|su|sus|nuestr[oa]s?|vuestr[oa]s?|ning[úu]n|ningun[oa]?)";
    $esDet = "(?:ni\\s+)?(?:{$esDetUnit}(?:,?\\s+(?:ni|o)\\s+{$esDetUnit})?\\s+)?";
    $esVerbStop = "(?!(?:no|nunca|jam[áa]s|tampoco|ni|tengo|tienes|tiene|tenemos|ten[ée]is|tienen|tuve|tuviste|tuvo|tuvimos|tuvieron|ten[íi]a|ten[íi]amos|obtuv\\w*|saqu[ée]|sac[óo]|sacamos|sacaron|he|has|hemos|hab[ée]is|ha|han|soy|eres|es|somos|sois|son|fui|fue|fuimos|fueron|estoy|est[áa]s?|estamos|est[áa]n|me|te|se|nos|os|pero|sino|aunque|mientras|y\\s+(?:yo|nosotros))(?![\\p{L}]))";
    $esNegSubj = "(?:(?:ningun[oa]?|ning[úu]n|nadie|tampoco|no\\s+(?:tod[oa]s|amb[oa]s))(?:\\s+{$esVerbStop}[\\p{L}\\p{N}]++){0,7}\\s+|ni\\s+(?:[\\p{L}',\\-]++\\s++){1,7}ni\\s+[\\p{L}\\p{N}']++\\s+(?:{$esVerbStop}[\\p{L}\\p{N}]++\\s++){0,6})";
    $esNegPre  = "(?:(?:no|nunca|jam[áa]s)\\s+|{$esNegSubj}(?:(?:no|tampoco|nunca|jam[áa]s)\\s+)?)";
    $frDetUnit = "(?:de|du|des|le|la|les|un|une|mon|ma|mes|ton|ta|tes|son|sa|ses|notre|nos|votre|vos|leur|leurs|aucun\\w*)";
    $frDet = "(?:{$frDetUnit}(?:,?\\s+(?:ni|ou)\\s+{$frDetUnit})?\\s+|(?:d'|l')\\s*)?";
    $plPoss = "(?:[żz]adn\\w*|swo(?:j|i)\\w*|sw[óo]j|mo(?:j|i)\\w*|m[óo]j|nasz\\w*|nasi|two(?:j|i)\\w*|tw[óo]j|wasz\\w*|wasi|jego|jej|ich)";
    $plVerbStop = "(?!(?:nie|nigdy|jeszcze|wci[ąa][żz]|niestety|ani|ale|lecz|jednak|natomiast|cho[ćc]|chocia[żz])(?![\\p{L}]))";
    $plNegSubj = "(?:(?:(?:nikt|[żz]aden|[żz]adna|[żz]adne|[żz]adni)(?:\\s+{$plVerbStop}[\\p{L}\\p{N}\\-]++){0,7}|ani\\s+(?:[\\p{L},\\-]++\\s++){1,7}ani(?:\\s+{$plVerbStop}[\\p{L}\\p{N}\\-]++){1,7})\\s+)?";
    $ruVerbStop = "(?!(?:не|нет|ни|никогда|пока|ещ[её]|но|однако|зато|хотя|а\\s+(?:я|мы|у\\s+меня|у\\s+нас))(?![\\p{L}]))";
    $ruNegSubj = "(?:(?:(?:никто|ни\\s+один|ни\\s+одна|ни\\s+одно)(?:\\s+{$ruVerbStop}[\\p{L}\\p{N}\\-]++){0,7}|ни\\s+(?:[\\p{L},\\-]++\\s++){1,7}ни(?:\\s+{$ruVerbStop}[\\p{L}\\p{N}\\-]++){1,7})\\s+)?";
    $ruNegU = "(?:(?:ни\\s+у\\s+кого(?:\\s+{$ruVerbStop}[\\p{L}\\p{N}\\-]++){0,7}|ни\\s+у\\s+(?:[\\p{L},\\-]++\\s++){1,6}ни\\s+у(?:\\s+{$ruVerbStop}[\\p{L}\\p{N}\\-]++){1,6})\\s+)?";
    $deSubjPost = "(?:\\s+(?:wir|ich|sie|er|ihr|beide|(?:(?:mein\\w*|unser\\w*|ein\\w*)\\s+\\p{L}+\\s+)?(?:[\\p{L}]+\\s+){0,2}und\\s+ich|(?:mein\\w*|unser\\w*)\\s+\\p{L}+(?:\\s+und\\s+(?:mein\\w*|unser\\w*)?\\s*\\p{L}+)?))?";
    $deHave = "(?:(?:ich|wir|sie|er|und\\s+ich)\\s+)?(?:haben|habe|hat){$deSubjPost}";
    $deBe   = "(?:(?:ich|wir|sie|er|und\\s+ich)\\s+)?(?:sind|bin|ist|seid){$deSubjPost}";
    $deVerbStop = "(?!(?:hat|haben|habe|hatte\\w*|ist|sind|bin|seid|war\\w*|wurde\\w*|noch|(?:ich|wir)\\s+(?:bin|sind|habe|haben)|aber|doch|jedoch|sondern|obwohl|w[äa]hrend|und\\s+(?:ich|wir))(?![\\p{L}]))";
    $deNegSubj = "(?:(?:keiner?|keines|niemand|nicht\\s+(?:alle|beide|jeder|jede))(?:\\s+{$deVerbStop}[\\p{L}\\p{N}\\-]++){0,8}|weder\\s+(?:[\\p{L},\\-]++\\s++){1,7}noch\\s+[\\p{L}\\p{N}\\-]++(?:\\s+{$deVerbStop}[\\p{L}\\p{N}\\-]++){0,6})";
    $deForCredPre = "(?:(?:f(?:ü|u|ue)r(?:\\s+(?:den|das|die))?\\s+)?(?:(?:{$agencyCred}|{$levelCred})\\s+){1,3})?";
    $enNotCertLB = "(?<!non-)(?<!non\\s)(?<!not\\s)(?<!aren't\\s)(?<!arent\\s)(?<!isn't\\s)(?<!isnt\\s)(?<!wasn't\\s)(?<!weren't\\s)(?<!never\\s)(?<!yet\\s)";
    $enPartLB    = "(?<!of\\s)(?<!in\\s)(?<!on\\s)(?<!at\\s)(?<!from\\s)(?<!with\\s)(?<!among\\s)(?<!neither\\s)(?<!nor\\s)(?<!none\\s)(?<!no\\s)";
    $deNotCertLB = "(?<!kein\\s)(?<!keine\\s)(?<!keiner\\s)(?<!keinen\\s)(?<!nicht\\s)";
    $dePartLB    = "(?<!keiner\\s)(?<!keine\\s)(?<!keines\\s)(?<!kein\\s)(?<!niemand\\s)(?<!von\\s)(?<!aus\\s)(?<!unter\\s)(?<!in\\s)(?<!bei\\s)(?<!mit\\s)(?<!weder\\s)(?<!noch\\s)";
    $frPartLB    = "(?<!entre\\s)(?<!parmi\\s)(?<!dans\\s)(?<!chez\\s)(?<!de\\s)(?<!des\\s)(?<!ni\\s)(?<!aucun\\s)(?<!aucune\\s)(?<!personne\\s)";
    $itNegLB     = "(?<!non\\s)(?<!né\\s)(?<!ne\\s)(?<!neanche\\s)(?<!nemmeno\\s)(?<!neppure\\s)(?<!mai\\s)(?<!nessuno\\s)(?<!nessuna\\s)(?<!nessun\\s)";
    $esNegLB     = "(?<!no\\s)(?<!ni\\s)(?<!nunca\\s)(?<!tampoco\\s)(?<!jamás\\s)(?<!jamas\\s)(?<!ninguno\\s)(?<!ninguna\\s)(?<!ningún\\s)(?<!ningun\\s)(?<!nadie\\s)";
    $plPartLB    = "(?<!nikt\\s)(?<!żaden\\s)(?<!zaden\\s)(?<!żadna\\s)(?<!zadna\\s)(?<!żadne\\s)(?<!zadne\\s)(?<!żadni\\s)(?<!zadni\\s)(?<!nie\\s)(?<!ani\\s)(?<!z\\s)(?<!ze\\s)(?<!u\\s)(?<!w\\s)(?<!we\\s)(?<!wśród\\s)(?<!wsrod\\s)(?<!spośród\\s)(?<!sposrod\\s)";
    $arNegLB     = "(?<!لست\\s)(?<!لسنا\\s)(?<!ليس\\s)(?<!ليست\\s)(?<!مش\\s)(?<!غير\\s)(?<!بعد\\s)(?<!مو\\s)(?<!ولا\\s)(?<!أحد\\s)(?<!احد\\s)(?<!واحد\\s)";
    $arVerbStop  = "(?!(?:عند(?:ي|نا|ه|ها|هم|هما|كم|ك)?|مع(?:ي|نا|انا|ايا|ه|ها|هم|هما|اه|اها|اهم|اهما|كم|ك)?|لدي(?:ه|ها|هم|هما|نا|كم|ك)?|معتمد\\p{Arabic}*|غواص\\p{Arabic}*|ولا|لكن|ولكن|بس|بل)(?![\\p{L}]))";
    $arNegPartSubj = "(?:(?:لا\\s+[أاإ]حد|ولا\\s+(?:واحد[ةه]?|[أاإ]حد|حد)|(?:ما\\s*فيش|مفيش)\\s+(?:[أاإ]ي\\s+)?(?:واحد[ةه]?|[أاإ]?حد))(?:\\s+{$arVerbStop}\\p{Arabic}++){0,6}|لا\\s+(?:[\\p{Arabic}]++\\s++){1,6}ولا\\s+(?:{$arVerbStop}[\\p{Arabic}]++\\s++){0,6}{$arVerbStop}[\\p{Arabic}]++)";
    $zhNegSubj   = "(?:(?:(?:我|我们|他们)?(?:不是|并非)(?:所有人|每个人|大家)都)|(?:[\\p{Han}a-z0-9]{1,8})?(?:当中|里面|之中|中间|里)?(?:没有一个人|没一个人|没有任何人|没任何人|没有人|没人|无一人|无人)|(?:[\\p{Han}a-z0-9]{1,8})?(?:谁|一个|一个人|哪一个)都没(?:有)?)";
    $frNegSubj   = "(?:ni\\s+(?:(?!(?:mais|cependant|pourtant)(?![\\p{L}]))[\\p{L}',\\-]++\\s++){1,9}|(?:aucun\\w*|personne|nul)(?:\\s+(?!n'|(?:ne|mais|cependant|pourtant|tandis|alors|et\\s+(?:moi|nous))(?![\\p{L}]))[\\p{L}\\p{N}']++){0,7}\\s+)";
    $enAcqVerb   = "(?:have|hold|get|possess|complete|finish|pass|do|take|earn|obtain)";
    $enAcqPart   = "(?:got(?:ten)?|had|held|obtained|earned|done|completed|finished|passed|taken)";
    $noCertPatterns = [
        '/\b(' . "(?:{$subj3p}\\s+)?(?:do\\s+{$enPreNotAdv}not|don'?t|does\\s+{$enPreNotAdv}not|doesn'?t|did\\s+{$enPreNotAdv}not|didn'?t)\\s+(?:(?:currently|yet|still|even|right\\s+now|at\\s+all|ever|presently)\\s+){0,2}{$enAcqVerb}\\s+{$enDet}{$credPhrase}{$trailCred}{$enCoordCred}|(?:{$subj3p}\\s+)?(?:(?:haven'?t|hasn'?t|hadn'?t|(?:have|has|had)\\s+{$enPreNotAdv}not)\\s+(?:(?:currently|yet|still|even|ever|presently|at\\s+all)\\s+){0,2}|(?:(?:have|has|'ve)\\s+)?never\\s+(?:ever\\s+)?)(?:{$enAcqPart}\\s+)?{$enDet}{$credPhrase}{$trailCred}{$enCoordCred}|(?:have|has|hold|holds)\\s+(?:no\\s+|neither\\s+{$enDet}){$credPhrase}{$trailCred}{$enCoordCred}" . ')\b/u',
        '/\b(' . "{$neitherNoneSubj}(?:(?:\\s+(?:ever|never))?\\s+(?:has|have|had|hold|holds|held|got|obtained|earned|completed|passed|took)|'ve)\\s+(?:(?:currently|yet|still|ever|presently|at\\s+all)\\s+){0,2}(?:{$enAcqPart}\\s+)?{$enDet}{$credPhrase}{$trailCred}{$enCoordCred}|no\\s+{$credPhrase}{$trailCred}{$enCoordCred}|without\\s+{$enDet}{$credPhrase}{$trailCred}{$enCoordCred}" . ')\b/u',
        '/\b(' . "(?:{$neitherNoneSubj}(?:\\s+(?:ever|still|really))?(?:\\s+(?:am|is|are|was|were|has\\s+(?:ever\\s+)?been|have\\s+(?:ever\\s+)?been|got|gotten|has\\s+(?:ever\\s+)?got(?:ten)?|have\\s+(?:ever\\s+)?got(?:ten)?|became|has\\s+(?:ever\\s+)?become|have\\s+(?:ever\\s+)?become)|'m|'s|'re|'ve\\s+(?:ever\\s+)?(?:been|got(?:ten)?|become))|{$beNeg}|{$enInchNeg})\\s+(?:(?:currently|yet|still|presently|even|ever|at\\s+all)\\s+)?(?:an?\\s+)?(?:(?:(?:{$agencyCred}|{$levelCred})\\s+){0,3}certified{$enCertTail}|(?:(?:{$agencyCred}|{$levelCred})\\s+){1,3}divers?)|(?:non[\\- ]?certified|uncertified){$enCertTail}" . ')\b/u',
        '/(?<!\p{L})(' . "{$itNegPre}(?:ho|hai|ha|abbiamo|avete|hanno|avevo|aveva|avevamo|avevano)\\s+(?:(?:ancora|mai|nemmeno|neanche|neppure|proprio)\\s+)?(?:(?:preso|avuto|conseguito|fatto|ottenuto)\\s+)?{$itDet}(?:(?:brevett[oi]|certificat[oi]|licenz[ae]){$trailCred}|(?:tesser[ae]|cart[ae]){$trailCredReq}|(?:{$agencyCred}\\s+)?{$levelCred}){$latCoordCred}" . ')(?!\p{L})/u',
        '/(?<!\p{L})(' . "(?:non\\s+)?mai\\s+(?:preso|avuto|conseguito|fatto|ottenuto)\\s+{$itDet}(?:(?:brevett[oi]|certificat[oi]|licenz[ae]){$trailCred}|(?:tesser[ae]|cart[ae]){$trailCredReq}|(?:{$agencyCred}\\s+)?{$levelCred}){$latCoordCred}|senza\\s+{$itDet}(?:(?:brevett[oi]|certificat[oi]|licenz[ae]){$trailCred}|(?:tesser[ae]|cart[ae]){$trailCredReq}){$latCoordCred}|(?:{$itNegPre}(?:(?:mi|ti|si|ci|vi)\\s+)?(?:sono|sei|è|siamo|siete|ero|era|eravamo|erano)(?:\\s+(?:ancora|mai))?|senza\\s+essere)\\s+(?:(?:ancora|mai)\\s+)?(?:(?:stat[oaie]|diventat[oaie])\\s+)?(?:(?:(?:un\\s+|una\\s+|dei\\s+|degli\\s+|delle\\s+)?sub(?:acque[oaie])?\\s+)?(?:certificat[oaie]|brevettat[oaie])(?:{$trailCred}|(?:\\s+{$agencyCred}){0,2}(?:\\s+{$levelCred})?)|(?:un\\s+|una\\s+|dei\\s+|degli\\s+|delle\\s+)?sub(?:acque[oaie])?(?:{$trailCredReq}|(?:\\s+{$agencyCred}){0,2}\\s+{$levelCred}))" . ')(?!\p{L})/u',
        '/(?<!\p{L})(' . "{$esNegPre}(?:(?:tengo|tienes|tiene|tenemos|ten[ée]is|tienen|tuve|tuviste|tuvo|tuvimos|tuvieron|ten[íi]a|ten[íi]amos|obtuv\\w*|saqu[ée]|sac[óo]|sacamos|sacaron|consegu[íi]|consigui[óo]|conseguimos)\\s+(?:(?:todav[íi]a|a[úu]n|tampoco|nunca|jam[áa]s)\\s+)?(?:(?:el|la|los|las|mi|mis|tu|tus|su|sus)\\s+(?:{$agencyCred}\\s+)?{$levelCred}|{$esDet}(?:(?:certificados?|certificaci(?:[óo]n|ones)|t[íi]tulos?|licencias?){$trailCred}|(?:tarjetas?|carnets?|carn[ée]s?){$trailCredReq}){$latCoordCred})|(?:he|has|ha|hemos|hab[ée]is|han)\\s+(?:(?:todav[íi]a|a[úu]n|nunca|jam[áa]s)\\s+)?(?:(?:tenido|sacado|hecho|obtenido|conseguido)\\s+)?{$esDet}(?:(?:certificados?|certificaci(?:[óo]n|ones)|t[íi]tulos?|licencias?){$trailCred}|(?:tarjetas?|carnets?|carn[ée]s?){$trailCredReq}){$latCoordCred})|sin\\s+{$esDet}(?:(?:certificados?|certificaci(?:[óo]n|ones)|t[íi]tulos?|licencias?){$trailCred}|(?:tarjetas?|carnets?|carn[ée]s?){$trailCredReq}){$latCoordCred}" . ')(?!\p{L})/u',
        '/(?<!\p{L})(' . "{$esNegPre}(?:me|te|se|nos|os)\\s+(?:(?:he|has|ha|hemos|hab[ée]is|han)\\s+(?:(?:todav[íi]a|a[úu]n|nunca|jam[áa]s)\\s+)?certificad[oa]s?|certifiqu[ée]|certific[óo]|certificamos|certificaron)(?:{$trailCred}|(?:\\s+(?:en|como|de))?(?:\\s+{$agencyCred}){0,2}(?:\\s+{$levelCred})?)|(?:(?:{$esNegPre}(?:soy|eres|es|somos|sois|son|fui|fue|fuimos|fueron|era|eramos|[ée]ramos|eran|estoy|est[áa]s?|estamos|est[áa]n|(?:he|has|ha|hemos|hab[ée]is|han)\\s+(?:(?:nunca|jam[áa]s|todav[íi]a|a[úu]n)\\s+)?(?:sido|estado))|sin\\s+(?:ser|estar))\\s+(?:(?:todav[íi]a|a[úu]n|nunca|jam[áa]s)\\s+)?(?:(?:(?:un\\s+|una\\s+|unos\\s+|unas\\s+)?buceador(?:es|as?)?\\s+)?certificad[oa]s?(?:{$trailCred}|(?:\\s+{$agencyCred}){0,2}(?:\\s+{$levelCred})?)|(?:un\\s+|una\\s+|unos\\s+|unas\\s+)?buceador(?:es|as?)?(?:{$trailCredReq}|(?:\\s+{$agencyCred}){0,2}\\s+{$levelCred}))|(?:un\\s+|una\\s+|unos\\s+|unas\\s+)?buceador(?:es|as?)?\\s+no\\s+certificad[oa]s?(?:{$trailCred}|(?:\\s+{$agencyCred}){0,2}(?:\\s+{$levelCred})?))" . ')(?!\p{L})/u',
        '/(?<!\p{L})(' . "(?:n'[ ]?(?:ai|as|a|avons|avez|ont)\\s+(?:(?:encore\\s+|toujours\\s+)?(?:pas(?:\\s+(?:encore|jamais|toujours))?|jamais|point|gu[èe]re|plus|ni)\\s+(?:(?:eu|obtenu|pass[ée]|fait)\\s+)?(?:ni\\s+)?{$frDet}|(?:(?:eu|obtenu|pass[ée]|fait)\\s+)?ni\\s+{$frDet}|aucun\\w*\\s+)|{$frNegSubj}n'[ ]?(?:ai|as|a|avons|avez|ont)(?!\\s+qu(?:'|e\\b))\\s+(?:(?:pas|jamais|encore|toujours|ni)\\s+){0,2}(?:(?:eu|obtenu|pass[ée]|fait)\\s+)?(?:ni\\s+)?{$frDet})(?:(?:brevets?|certificat\\w*|niveaux?|licences?){$trailCred}|cartes?{$trailCredReq}){$latCoordCred}|sans\\s+(?:{$frDet})?(?:(?:brevets?|certificat\\w*|niveaux?|licences?){$trailCred}|cartes?{$trailCredReq}){$latCoordCred}" . ')(?!\p{L})/u',
        '/(?<!\p{L})(' . "(?:(?:ne\\s+(?:suis|sommes|sont|[ée]tais|[ée]tait|[ée]tions)|n'[ ]?(?:es|est|[êe]tes))\\s+(?:(?:pas|jamais|plus)(?:\\s+(?:encore|du\\s+tout))?|(?:encore|toujours)\\s+pas)|(?:n'[ ]?(?:ai|as|a|avons|avez|ont)\\s+(?:(?:encore|toujours)\\s+)?(?:pas|jamais)(?:\\s+encore)?|{$frNegSubj}n'[ ]?(?:a|avons|ont)(?!\\s+qu(?:'|e\\b))(?:\\s+(?:pas|jamais|encore|toujours)){0,2})\\s+(?:[ée]t[ée]|devenu(?:e|s|es)?)|{$frNegSubj}(?:ne\\s+(?:suis|sommes|sont)|n'[ ]?(?:est|[êe]tes))(?!\\s+qu(?:'|e\\b))(?:\\s+(?:pas|jamais|encore|toujours)){0,2})\\s+(?:encore\\s+)?(?:devenu(?:e|s|es)?\\s+)?(?:(?:(?:un\\s+|une\\s+|des\\s+)?plongeu(?:rs?|ses?)\\s+)?certifi[ée]e?s?(?:{$trailCred}|(?:\\s+{$agencyCred}){0,2}(?:\\s+{$levelCred})?)|(?:un\\s+|une\\s+|des\\s+|de\\s+)?plongeu(?:rs?|ses?)(?:{$trailCredReq}|(?:\\s+{$agencyCred}){0,2}\\s+{$levelCred}))|(?:(?:des|les|un|une)\\s+)?(?:plongeu(?:rs?|ses?)\\s+)?non[\\- ]certifi[ée]e?s?(?:{$trailCred}|(?:\\s+{$agencyCred}){0,2}(?:\\s+{$levelCred})?)" . ')(?!\p{L})/u',
        '/(?<!\p{L})(' . "{$deHave}\\s+(?:(?:immer|noch|bisher|derzeit|aktuell|leider|nie)\\s+){0,3}(?:kein\\w*|weder(?:\\s+(?:ein\\w*|den|die|das|mein\\w*|dein\\w*|sein\\w*|ihr\\w*|unser\\w*|euer\\w*|eur\\w*)(?:,?\\s+noch\\s+(?:ein\\w*|den|die|das|mein\\w*|dein\\w*|sein\\w*|ihr\\w*|unser\\w*|euer\\w*|eur\\w*))?)?)\\s+(?:(?:{$agencyCred}|{$levelCred})\\s+){0,3}(?:(?:tauchschein\\w*|schein\\w*|zertifizier\\w*|zertifikat\\w*|brevet\\w*|lizenz\\w*){$trailCred}|karten?{$trailCredReq}){$latCoordCred}|{$deHave}\\s+(?:(?:bisher|leider)\\s+)?(?:(?:immer\\s+)?noch\\s+(?:nie|nicht)|nie|niemals)\\s+(?:(?:ein\\w*|den|die|das|mein\\w*|dein\\w*|sein\\w*|ihr\\w*|unser\\w*)\\s+)?(?:(?:{$agencyCred}|{$levelCred})\\s+){0,3}(?:tauchschein\\w*|schein\\w*|zertifikat\\w*|brevet\\w*|lizenz\\w*){$trailCred}(?:\\s+(?:gemacht|bekommen|erworben|absolviert|gehabt|bestanden))?|{$deHave}\\s+(?:(?:ein\\w*|den|die|das|mein\\w*|dein\\w*|sein\\w*|ihr\\w*|unser\\w*)\\s+)?(?:(?:{$agencyCred}|{$levelCred})\\s+){0,3}(?:tauchschein\\w*|schein\\w*|zertifikat\\w*|brevet\\w*|lizenz\\w*){$trailCred}\\s+(?:(?:bisher|leider)\\s+)?(?:(?:immer\\s+)?noch\\s+(?:nie|nicht)|nie|niemals|nicht)(?:\\s+(?:gemacht|bekommen|erworben|absolviert|gehabt|bestanden))?|ohne\\s+(?:(?:{$agencyCred}|{$levelCred})\\s+){0,3}(?:(?:tauchschein\\w*|schein\\w*|zertifizier\\w*|zertifikat\\w*|brevet\\w*|lizenz\\w*){$trailCred}|karten?{$trailCredReq}){$latCoordCred}" . ')(?!\p{L})/u',
        '/(?<!\p{L})(' . "(?:{$deNegSubj}\\s+(?:hat|haben|habe|hatte|hatten)|(?:hat|haben|hatte|hatten)\\s+(?:(?:bisher|derzeit|aktuell|leider)\\s+)?{$deNegSubj})(?:\\s+(?:bereits|schon|bisher|noch))?\\s+(?:(?:ein|mein|dein|sein|ihr|unser|euer|eur)\\w*\\s+)?(?:(?:{$agencyCred}|{$levelCred})\\s+){0,3}(?:(?:tauchschein\\w*|schein\\w*|zertifizier\\w*|zertifikat\\w*|brevet\\w*|lizenz\\w*){$trailCred}|karten?{$trailCredReq})(?:\\s+(?:gemacht|bekommen|erworben|absolviert|gehabt|bestanden))?{$latCoordCred}" . ')(?!\p{L})/u',
        '/(?<!\p{L})(' . "(?:{$deNegSubj}\\s+(?:ist|sind|bin|seid|war|waren|wurde|wurden)|(?:ist|sind|war|waren)\\s+(?:(?:bisher|derzeit|aktuell|leider)\\s+)?{$deNegSubj})(?:\\s+(?:bereits|schon|bisher|noch))?\\s+(?:ein(?:e|er)?\\s+)?(?:{$deForCredPre}zertifizier\\w*(?:\\s+taucher\\w*)?(?:{$trailCred}|(?:\\s+f(?:ü|u|ue)r(?:\\s+(?:den|das|die))?)?(?:\\s+{$agencyCred}){0,2}(?:\\s+{$levelCred})?)|(?:(?:{$agencyCred}|{$levelCred})\\s+){1,3}taucher\\w*|taucher\\w*(?:{$trailCredReq}|(?:\\s+{$agencyCred}){0,2}\\s+{$levelCred}))(?:\\s+(?:gewesen|geworden))?|(?:{$deBe}\\s+(?:(?:immer|noch|bisher|leider|derzeit|aktuell)\\s+){0,3})?kein(?:e|er|en|em|es)?\\s+(?:{$deForCredPre}zertifizier\\w*(?:(?:\\s+f(?:ü|u|ue)r(?:\\s+(?:den|das|die))?)?(?:\\s+{$agencyCred}){0,2}(?:\\s+{$levelCred}))?(?:\\s+taucher\\w*)?(?:{$trailCred}|(?:\\s+f(?:ü|u|ue)r(?:\\s+(?:den|das|die))?)?(?:\\s+{$agencyCred}){0,2}(?:\\s+{$levelCred})?)|(?:(?:{$agencyCred}|{$levelCred})\\s+){1,3}taucher\\w*|taucher\\w*(?:{$trailCredReq}|(?:\\s+{$agencyCred}){0,2}\\s+{$levelCred}))(?:\\s+geworden)?|{$deBe}\\s+{$deForCredPre}(?:(?:bisher|leider|derzeit|aktuell|echt|wirklich)\\s+)?(?:(?:(?:immer\\s+)?noch\\s+)?nicht|(?:noch\\s+)?nie)\\s+(?:ein(?:e|er)?\\s+)?(?:{$deForCredPre}zertifizier\\w*(?:(?:\\s+f(?:ü|u|ue)r(?:\\s+(?:den|das|die))?)?(?:\\s+{$agencyCred}){0,2}(?:\\s+{$levelCred}))?(?:\\s+taucher\\w*)?(?:{$trailCred}|(?:\\s+f(?:ü|u|ue)r(?:\\s+(?:den|das|die))?)?(?:\\s+{$agencyCred}){0,2}(?:\\s+{$levelCred})?)|(?:(?:{$agencyCred}|{$levelCred})\\s+){1,3}taucher\\w*|taucher\\w*(?:{$trailCredReq}|(?:\\s+{$agencyCred}){0,2}\\s+{$levelCred}))(?:\\s+(?:gewesen|geworden))?" . ')(?!\p{L})/u',
        '/(?<!\p{L})(' . "{$plNegSubj}(?:(?:nigdy|jeszcze|wci[ąa][żz]|niestety)\\s+){0,2}nie\\s+(?:mam|ma|mamy|maj[ąa]|mia[łl]\\w*|mieli(?:[śs]my)?|mie[ćc]|zdoby[łl]\\w*|zdobyli(?:[śs]my)?|zrobi[łl]\\w*|zrobili(?:[śs]my)?|posiada\\w*)\\s+(?:(?:jeszcze|wci[ąa][żz]|wcale|nigdy)\\s+)?(?:ani\\s+)?(?:{$plPoss}(?:,?\\s+(?:ani|i|lub|albo)\\s+{$plPoss})?\\s+)?(?:(?:certyfikat\\w*|licencj\\w*|uprawnie[ńn]|stopni\\w*){$trailCred}|kart[aąęy]?{$trailCredReq}){$latCoordCred}|bez\\s+(?:{$plPoss}(?:,?\\s+(?:ani|i|lub|albo)\\s+{$plPoss})?\\s+)?(?:(?:certyfikat\\w*|licencj\\w*|uprawnie[ńn]){$trailCred}|kart[aąęy]?{$trailCredReq}){$latCoordCred}" . ')(?!\p{L})/u',
        '/(?<!\p{L})(' . "{$plNegSubj}(?:(?:nigdy|jeszcze|wci[ąa][żz]|niestety)\\s+){0,2}nie\\s+(?:jestem|jeste[śs]my|jest|s[ąa]|by[łl]\\w*|byli[śs]my|zosta[łl]\\w*|zostali[śs]my)\\s+(?:(?:jeszcze|wci[ąa][żz])\\s+)?(?:(?:certyfikowan\\w*(?:(?:\\s+w)?(?:\\s+{$agencyCred}){0,2}(?:\\s+{$levelCred}))?(?:\\s+nurk\\w*)?|nurk\\w*\\s+certyfikowan\\w*)(?:{$trailCred}|(?:\\s+w)?(?:\\s+{$agencyCred}){0,2}(?:\\s+{$levelCred})?)|nurk\\w*(?:{$trailCredReq}|(?:\\s+w)?(?:\\s+{$agencyCred}){0,2}\\s+{$levelCred})|(?:(?:{$agencyCred}|{$levelCred})\\s+){1,3}nurk\\w*)" . ')(?!\p{L})/u',
        '/(?<!\p{L})(' . "{$ruNegU}(?:(?:пока|ещ[её]|вс[её]\\s+ещ[её])\\s+){0,2}нет\\s+(?:ни\\s+)?{$ruPoss}(?:опыта\\s+(?:и|ни)\\s+{$ruPoss})?(?:(?:сертификат\\w*|лиценз\\w*|удостоверен\\w*){$ruTrailCred}|карт\\w*{$ruTrailCredReq}|(?:{$agencyCred}|пади)(?:\\s+(?:{$levelCred}|опен\\s+вотер|адванс\\w*))?|{$levelCred}|опен\\s+вотер){$ruCoordCred}|{$ruNegSubj}(?:(?:пока|ещ[её]|вс[её]\\s+ещ[её]|никогда)\\s+){0,2}не\\s+(?:(?:получ\\w*|име\\w*|проходил\\w*|прош[её]л|прошла|прошли|оформ\\w*)|(?:сдавал\\w*|сдал\\w*)(?:\\s+на)?)\\s+(?:ни\\s+)?{$ruPoss}(?:(?:сертификат\\w*|лиценз\\w*|удостоверен\\w*){$ruTrailCred}|карт\\w*{$ruTrailCredReq}|(?:{$agencyCred}|пади)(?:\\s+(?:{$levelCred}|опен\\s+вотер|адванс\\w*))?|{$levelCred}|опен\\s+вотер){$ruCoordCred}|без\\s+{$ruPoss}(?:(?:сертификат\\w*|лиценз\\w*|удостоверен\\w*){$ruTrailCred}|карт\\w*{$ruTrailCredReq})" . ')(?!\p{L})/u',
        '/(?<!\p{L})(' . "(?:{$ruNegSubj}|(?:(?:я|мы(?:\\s+с\\s+\\p{L}+)?|он|она|они)\\s+))(?:(?:пока|ещ[её]|вс[её]\\s+ещ[её]|никогда)\\s+){0,2}не\\s+(?:(?:явля\\w*|стал\\w*|станов\\w*|был\\w*)\\s+)?(?:сертифицирован\\w*(?:\\s+по(?:\\s+системе)?)?(?:(?:\\s+(?:{$agencyCred}|пади|{$levelCred}|опен\\s+вотер|адванс\\w*)){0,3}(?:\\s+дайвер\\w*)?{$ruTrailCred})|(?:(?:{$agencyCred}|пади|{$levelCred}|опен\\s+вотер|адванс\\w*)\\s+){1,3}дайвер\\w*{$ruTrailCred}|дайвер\\w*{$ruTrailCredReq})" . ')(?!\p{L})/u',
        '/(' . "(?:لا\\s+(?:يوجد|توجد)(?:\\s+(?:لدي(?:نا|ه|ها|هم|هما)?|معي|معنا|معانا|معهما|عندي|عندنا|عندهما))?|لا\\s+[أاإينت]?(?:متلك|ملك)|لم\\s+[أاإينت](?:حصل|متلك|ملك|أخذ|اخذ|خذ|كمل|تخرج|ستخرج|نجز)(?:وا|ا|ي|ن)?(?:\\s+على)?|ما\\s*(?:حصل(?:ت|نا|وا|ا)?(?:\\s+على)?|[أا]خذ(?:ت|نا|وا|ا)?ش?|[أا]خد(?:ت|نا|وا|ا)?ش?)|ما\\s*عند(?:ي|نا|ه|ها|هم|هما|و)?ش?|معند(?:ي|نا|ه|ها|هم|هما|و)?ش|مش\\s*(?:عندي|عندنا|معي|معنا|معايا|معانا)|ليس(?:ت)?\\s+(?:عند(?:ي|نا|ه|ها|هم|هما)|مع(?:ي|نا|انا|ايا|ه|ها|هم|هما)|لدي(?:نا|ه|ها|هم|هما)?)|ما\\s*مع(?:ي|ايا|انا|نا|ه|ها|هم|هما|اه|اها|اهم|اهما)?ش?|معيش|بدون|{$arNegPartSubj}\\s+(?:عند(?:ي|نا|ه|ها|هم|هما)?|مع(?:ي|نا|انا|ايا|ه|ها|هم|هما|اه|اها|اهم|اهما)?|لدي(?:ه|ها|هم|هما|نا)?))\\s+(?:أي\\s+|اي\\s+)?(?:شهاد[ةه]|رخص[ةه]){$arTrailCred}|(?:لست|لسنا|ليس(?:ت|وا|ا)?|لم\\s+[أاإينت](?:كن|كونوا|كونا|صبح|صبحوا|صبحا)|ما\\s*كن(?:ت|ا|وا)ش?|ما\\s*(?:[إا]?حنا|انا|انتو?|هم|هما)ش|مش|مو|غير|{$arNegPartSubj}(?:\\s+(?:ليس(?:ت|وا|ا)?|مش|لم\\s+يكن))?)\\s+(?:بعد\\s+)?(?:(?:غواص(?:تان|تين|ات|ان|اً|ا|ين|ون|ة|ه)?\\s+)?معتمد(?:تان|تين|ات|ان|اً|ا|ين|ون|ة|ه)?{$arTrailCred}|غواص(?:تان|تين|ات|ان|اً|ا|ين|ون|ة|ه)?{$arTrailCredReq})" . ')/u',
        '/(' . "(?:(?<!有)没有?(?:考过|考取|拿到|拿过|取得|获得|学过|考|拿|办|持)?|未(?:考过|考取|拿到|拿过|取得|获得|持证|考|有)?|无证?|非持证|{$zhNegSubj}(?:考过|考取|拿到|拿过|取得|获得|学过|考|拿|办|持|有)?)(?:任何)?(?:\\s*(?:{$agencyCred}|{$levelCred}|ow|aow|开放水域|进阶|潜水))*\\s*(?:潜水)?(?:证书?|执照|潜水证)|(?:(?<!有)没有?(?:考过|考取|拿到|拿过|取得|获得|学过|考)|未(?:考过|考取|拿到|拿过|取得|获得|学过|考)|{$zhNegSubj}(?:考过|考取|拿到|拿过|取得|获得|学过|考|有))\\s*(?:{$agencyCred}|{$levelCred}|owd?|aowd?|开放水域|进阶)(?:\\s*(?:{$agencyCred}|{$levelCred}|owd?|aowd?|开放水域|进阶))*|(?:非持证|无证|未持证|没证)(?:的)?(?:潜水员|潜友|新手|人员|游客)?|(?:(?:(?:我|我们|他|她|他们)(?:(?:和|跟|与)[\\p{Han}a-z]{1,6})?(?:俩|两个|两个人|双方)?)?(?:都|也)?(?:还|目前|暂时|一直)?不是|{$zhNegSubj}(?:是)?)(?:(?:(?:\\s*(?:{$agencyCred}|{$levelCred}|ow|aow|开放水域|进阶|潜水))*\\s*)?持证(?:的)?(?:\\s*(?:{$agencyCred}|{$levelCred}|ow|aow|开放水域|进阶|潜水))*\\s*(?:潜水员|潜友)?|(?:\\s*(?:{$agencyCred}|{$levelCred}|owd?|aowd?|开放水域|进阶))+\\s*(?:的)?\\s*(?:潜水员|潜友))|(?:非|未)(?:\\s*(?:{$agencyCred}|{$levelCred}|ow|aow|开放水域|进阶|潜水))+\\s*持证(?:的)?\\s*(?:潜水员|潜友)?" . ')/u',
    ];
    $hasNoCertSignal = false;
    $lowForCourses = $low;
    foreach ($noCertPatterns as $ncPat) {
        if (preg_match($ncPat, $lowForCourses)) {
            $hasNoCertSignal = true;
            $lowForCourses = preg_replace($ncPat, ' ', $lowForCourses) ?? $lowForCourses;
        }
    }
    $enSelfBeSubj = "(?:(?<!nor\\s)(?<!neither\\s)i\\s*(?:am|'m)|(?<!nor\\s)(?<!neither\\s)(?:we|they)(?:\\s+(?:both|all))?\\s*(?:are|'re)|{$enPartLB}(?<!not\\s)(?:all|both|the\\s+(?:two|three|four))\\s+of\\s+us\\s+are|and\\s+(?:i|me)\\s+are|{$enPartLB}(?:my|our|their)\\s+(?:(?:two|three|four|both)\\s+)?\\p{L}+(?:'s|\\s+(?:is|are)))";
    $zhAsp = "(?:过了|了|过)";
    $zhNegPersonLB = "(?<!没人)(?<!没有人)(?<!无人)(?<!没有一个人)(?<!没一个人)(?<!没有任何人)(?<!无一人)";
    $zhNegCertLB   = "(?<!非)(?<!未)(?<!没)(?<!无)(?<!不是){$zhNegPersonLB}";
    $zhNegHaveLB   = "(?<!没)(?<!没有)(?<!未){$zhNegPersonLB}";
    $selfCertPatterns = [
        '/\b(' . "{$enSelfBeSubj}\\s+(?:(?:already|both|all|currently)\\s+){0,2}(?:an?\\s+)?(?!not\\b)(?:(?:{$enNotCertLB}certified|{$agencyCred}|{$levelCred}|advanced)\\s+){1,4}(?:divers?|{$enNotCertLB}certified)|{$enSelfBeSubj}\\s+(?:(?:already|both|all|currently)\\s+){0,2}(?:an?\\s+)?(?:{$enNotCertLB}certified{$enCertTail}|padi\\s+divemasters?|ssi\\s+divemasters?|naui\\s+divemasters?|cmas\\s+divemasters?)|{$enNotCertLB}certified(?:\\s+(?:{$agencyCred}|{$levelCred})){0,3}\\s+divers?|already\\s+(?:a\\s+)?{$enNotCertLB}certified{$enCertTail}" . ')\b/u',
        '/\b(' . "(?:(?:(?<!nor\\s)(?<!neither\\s)(?:i|we|they)|{$enPartLB}(?<!not\\s)(?:all|both|the\\s+(?:two|three|four))\\s+of\\s+us|and\\s+(?:i|me))(?:\\s+(?:already|currently|both|all)){0,2}\\s+(?:have|hold|got|possess)|{$enPartLB}(?:my|our|their)\\s+(?:(?:two|three|four|both)\\s+)?\\p{L}+(?:\\s+(?:already|currently|both|all))?\\s+(?:has|have|holds?|got|possess(?:es)?)|(?:(?<!nor\\s)(?<!neither\\s)(?:i|we|they)|{$enPartLB}(?<!not\\s)(?:all|both|the\\s+(?:two|three|four))\\s+of\\s+us|and\\s+(?:i|me))(?:'ve|\\s+have)(?:\\s+(?:already|currently|both|all)){0,2}(?:\\s+{$enAcqPart})?|(?<!nor\\s)(?<!neither\\s)(?:i|we|they|and\\s+(?:i|me))\\s+(?:already\\s+)?(?:got(?:ten)?|obtained|earned|passed|completed)|{$enPartLB}(?:my|our|their)\\s+(?:(?:two|three|four|both)\\s+)?\\p{L}+(?:'s|\\s+has|\\s+have)(?:\\s+(?:already|both|all)){0,2}\\s+{$enAcqPart}|{$enSelfBeSubj}(?:\\s+(?:already|currently|both|all))?\\s+holding)\\s+(?:my\\s+|our\\s+|his\\s+|her\\s+|their\\s+|a\\s+|an\\s+|the\\s+)?{$credPhrase}{$trailCred}" . ')\b/u',
        '/\b(' . "(?:(?<!weder\\s)(?<!noch\\s)ich\\s+bin|(?<!weder\\s)(?<!noch\\s)(?:wir|sie|und\\s+ich)\\s+sind|bin\\s+ich|sind\\s+(?:wir|sie|(?:[\\p{L}]++\\s++){1,3}und\\s+ich)|{$dePartLB}(?:mein|unser|ihr)\\w*\\s+(?:(?:zwei|drei|vier|beiden?|[2-4])\\s+)?\\p{L}+\\s+(?:ist|sind))\\s+(?:(?:beide|alle)\\s+)?(?:bereits\\s+|schon\\s+)?(?!nicht\\b)(?!noch\\s+nicht\\b)(?!immer\\s+noch\\s+nicht\\b)(?!nie\\b)(?!noch\\s+nie\\b)(?!kein\\w*\\b)(?!noch\\s+kein\\w*\\b)(?!immer\\s+noch\\s+kein\\w*\\b)(?:ein(?:e|er)?\\s+)?(?:{$deForCredPre}{$deNotCertLB}zertifizier\\w*(?:\\s+(?:{$agencyCred}|{$levelCred})){0,3}(?:\\s+taucher\\w*)?{$trailCred}|{$deNotCertLB}{$explicitCredSeq}\\s+taucher\\w*|{$deNotCertLB}taucher\\w*\\s+(?:f(?:ü|u|ue)r\\s+)?{$explicitCredSeq})|{$deNotCertLB}zertifiziert(?:er|e|es|en)?\\s+(?:(?:{$agencyCred}|{$levelCred})\\s+){0,3}taucher\\w*|(?:(?<!weder\\s)(?<!noch\\s)ich\\s+habe|(?<!weder\\s)(?<!noch\\s)(?:wir|sie|und\\s+ich)\\s+haben|habe\\s+ich|haben\\s+(?:wir|sie|(?:[\\p{L}]++\\s++){1,3}und\\s+ich)|{$dePartLB}(?:mein|unser|ihr)\\w*\\s+(?:(?:zwei|drei|vier|beiden?|[2-4])\\s+)?\\p{L}+\\s+(?:hat|haben))\\s+(?:(?:beide|alle)\\s+)?(?:bereits\\s+|schon\\s+)?(?:(?!kein\\w*\\b)(?!nicht\\b)(?!noch\\s+nicht\\b)(?!immer\\s+noch\\s+nicht\\b)(?!noch\\s+nie\\b)(?!nie\\b)(?!niemals\\b)(?!weder\\b)(?!ohne\\b)(?!niemand\\b)[\\p{L}\\p{N}]++\\s++){0,3}(?!kein\\w*\\b)(?!nicht\\b)(?!noch\\s+nicht\\b)(?!immer\\s+noch\\s+nicht\\b)(?!weder\\b)(?:(?:den|die|das|ein\\w*|mein\\w*|unser\\w*|ihr\\w*|sein\\w*)\\s+)?(?:(?:(?:{$agencyCred}|{$levelCred})\\s+){0,3}(?:(?:tauchschein\\w*|schein\\w*|zertifizier\\w*|zertifikat\\w*|brevet\\w*|lizenz\\w*){$trailCred}|karten?{$trailCredReq})|(?:padi|ssi|owd|aowd|open\\s+water|advanced\\s+open\\s+water)(?:\\s+karten?)?)(?:\\s+(?:gemacht|bekommen|erworben|absolviert|gehabt|bestanden))?" . ')\b/u',
        '/\b(' . "(?:(?<!ni\\s)je\\s+suis|(?<!ni\\s)(?:nous|et\\s+moi)\\s+sommes|on\\s+est|(?:ils|elles)\\s+sont|{$frPartLB}(?:(?:mon|ma|son|sa|notre|votre|leur)\\s+\\p{L}+\\s+est|(?:mes|nos|vos|leurs|les)\\s+(?:(?:deux|trois|quatre|[2-4])\\s+)?\\p{L}+\\s+sont))\\s+(?:tous(?:\\s+les\\s+deux)?\\s+|toutes(?:\\s+les\\s+deux)?\\s+)?(?:d[ée]j[àa]\\s+)?(?!pas\\b)(?!plus\\b)(?!jamais\\b)(?!encore\\s+pas\\b)(?!toujours\\s+pas\\b)(?:(?:(?:un\\s+|une\\s+|des\\s+)?plongeu(?:rs?|ses?)\\s+)?(?<!non\\s)(?<!non-)(?<!pas\\s)certifi[ée]e?s?(?:{$trailCred}|(?:\\s+{$agencyCred}){0,2}(?:\\s+{$levelCred})?)|(?:un\\s+|une\\s+|des\\s+)?(?<!non\\s)(?<!pas\\s)plongeu(?:rs?|ses?)\\s+(?:de\\s+plong[ée]e\\s+)?(?:{$explicitCredSeq}|niveau\\s*[1234]))|(?:(?<!ni\\s)j'[ ]?ai|(?<!ni\\s)(?:nous|et\\s+moi)\\s+avons|on\\s+a|(?:ils|elles)\\s+ont|{$frPartLB}(?:(?:mon|ma|son|sa|notre|votre|leur)\\s+\\p{L}+\\s+a|(?:mes|nos|vos|leurs|les)\\s+(?:(?:deux|trois|quatre|[2-4])\\s+)?\\p{L}+\\s+ont))\\s+(?:tous(?:\\s+les\\s+deux)?\\s+|toutes(?:\\s+les\\s+deux)?\\s+)?(?:d[ée]j[àa]\\s+)?(?!pas\\b)(?!toujours\\s+pas\\b)(?!aucun\\w*\\b)(?!ni\\b)(?:(?:obtenu|pass[ée]|eu|fait)\\s+)?(?:mon\\s+|ma\\s+|mes\\s+|notre\\s+|nos\\s+|votre\\s+|vos\\s+|son\\s+|sa\\s+|ses\\s+|leur\\s+|leurs\\s+|un\\s+|une\\s+|des\\s+|le\\s+|la\\s+|les\\s+|l'[ ]?)?(?:(?:brevets?|niveaux?|certificat\\w*|licences?){$trailCred}|cartes?{$trailCredReq})" . ')\b/u',
        '/\b(' . "{$itNegLB}(?:sono|siamo|è)\\s+(?:gi[àa]\\s+)?(?:(?:(?:un\\s+|una\\s+|dei\\s+|degli\\s+|delle\\s+)?sub(?:acque[oaie])?\\s+)?(?<!non\\s)(?:certificat[oaie]|brevettat[oaie])(?:{$trailCred}|(?:\\s+{$agencyCred}){0,2}(?:\\s+{$levelCred})?)|(?:un\\s+|una\\s+|dei\\s+|degli\\s+|delle\\s+)?(?<!non\\s)sub(?:acque[oaie])?\\s+{$explicitCredSeq})|{$itNegLB}(?:ho|abbiamo|ha|hanno)\\s+(?:gi[àa]\\s+)?(?:(?:preso|conseguito|ottenuto|avuto|fatto)\\s+(?:gi[àa]\\s+)?)?(?!n[ée]\\b)(?:il\\s+|la\\s+|i\\s+|le\\s+|un\\s+|una\\s+|il\\s+mio\\s+|la\\s+mia\\s+|i\\s+miei\\s+|le\\s+mie\\s+|il\\s+nostro\\s+|la\\s+nostra\\s+|i\\s+nostri\\s+|le\\s+nostre\\s+|il\\s+suo\\s+|la\\s+sua\\s+|i\\s+suoi\\s+|le\\s+sue\\s+|il\\s+loro\\s+|la\\s+loro\\s+|i\\s+loro\\s+|le\\s+loro\\s+)?(?:(?:brevett[oi]|certificat[oi]|licenz[ae]){$trailCred}|(?:tesser[ae]|cart[ae]){$trailCredReq})" . ')\b/u',
        '/\b(' . "{$esNegLB}(?:soy|somos|es|son|estoy|est[áa]|estamos|est[áa]n)\\s+(?:ya\\s+)?(?:(?:(?:un\\s+|una\\s+|unos\\s+|unas\\s+)?buceador(?:es|as?)?\\s+)?(?<!no\\s)certificad[oa]s?(?:{$trailCred}|(?:\\s+{$agencyCred}){0,2}(?:\\s+{$levelCred})?)|(?:un\\s+|una\\s+|unos\\s+|unas\\s+)?(?<!no\\s)buceador(?:es|as?)?\\s+(?:de\\s+)?{$explicitCredSeq}(?!\\s+no\\s+certificad))|{$esNegLB}(?:(?:tengo|tenemos|tiene|tienen)\\s+(?:ya\\s+)?|(?:he|hemos|ha|han)\\s+(?:ya\\s+)?(?:sacado|obtenido|conseguido|tenido|hecho|aprobado)\\s+)(?!ni\\b)(?:el\\s+|la\\s+|los\\s+|las\\s+|mi\\s+|mis\\s+|tu\\s+|tus\\s+|su\\s+|sus\\s+|nuestr[oa]s?\\s+|un\\s+|una\\s+)?(?:(?:certificados?|certificaci(?:[óo]n|ones)|t[íi]tulos?|licencias?){$trailCred}|(?:tarjetas?|carnets?|carn[ée]s?){$trailCredReq})" . ')\b/u',
        '/\b(' . "(?:(?<!nie\\s)(?<!ani\\s)(?:jestem|jeste[śs]my)|{$plPartLB}(?:m[óo]j|mo(?:j|i)\\w*|nasz\\w*|nasi|tw[óo]j|two(?:j|i)\\w*|wasz\\w*|wasi)\\s+(?:(?:dwaj|dwie|dwoje|dw[óo]ch|trzej|trzech|czterech|obaj|obie|oboje|[2-4])\\s+)?\\p{L}+\\s+(?<!nie\\s)(?<!ani\\s)(?:jest|s[ąa]))\\s+(?:ju[żz]\\s+)?(?:(?:(?<!nie\\s)certyfikowan\\w*(?:(?:\\s+w)?(?:\\s+{$agencyCred}){0,2}(?:\\s+{$levelCred}))?(?:\\s+nurk\\w*)?|nurk\\w*\\s+(?<!nie\\s)certyfikowan\\w*)(?:{$trailCred}|(?:\\s+w)?(?:\\s+{$agencyCred}){0,2}(?:\\s+{$levelCred})?)|(?<!nie\\s)nurk\\w*\\s+(?:w\\s+)?{$explicitCredSeq}|(?<!nie\\s){$explicitCredSeq}\\s+nurk\\w*)|(?:(?<!nie\\s)(?<!ani\\s)(?:mam|mamy|posiadam|posiadamy|zdoby[łl]\\w*|zdobyli[śs]my|zrobi[łl]\\w*|zrobili[śs]my)|{$plPartLB}(?:m[óo]j|mo(?:j|i)\\w*|nasz\\w*|nasi|tw[óo]j|two(?:j|i)\\w*|wasz\\w*|wasi)\\s+(?:(?:dwaj|dwie|dwoje|dw[óo]ch|trzej|trzech|czterech|obaj|obie|oboje|[2-4])\\s+)?\\p{L}+\\s+(?<!nie\\s)(?<!ani\\s)(?:ma|maj[ąa]|posiada|posiadaj[ąa]|zdoby[łl]\\w*|zdobyli|zrobi[łl]\\w*|zrobili))\\s+(?:ju[żz]\\s+)?(?!ani\\b)(?:(?:swo(?:j|i)\\w*|sw[óo]j|mo(?:j|i)\\w*|m[óo]j|two(?:j|i)\\w*|tw[óo]j|nasz\\w*|nasi|wasz\\w*|wasi|jego|jej|ich)\\s+)?(?:(?:certyfikat\\w*|licencj\\w*|uprawnie\\w*|stopie[ńn]|stopni\\w*){$trailCred}|kart[aąęy]?{$trailCredReq})" . ')\b/u',
        '/(?<!\p{L})(' . "(?:(?<!ни\\s)(?<!нет\\s)у\\s+(?:меня|нас(?:\\s+с\\s+\\p{L}+)?|(?:(?:мо|наш|сво)\\w*|его|е[её]|их)\\s+(?:(?:двух|обоих|[2-4])\\s+)?\\p{L}+)\\s+(?:уже\\s+)?(?:есть\\s+)?(?!нет(?![\\p{L}]))(?!не(?![\\p{L}]))|(?<!не\\s)(?<!ни\\s)(?<!никто\\s)(?<!из\\s)(?<!в\\s)(?<!во\\s)(?<!у\\s)(?<!среди\\s)(?:(?:я|мы(?:\\s+с\\s+\\p{L}+)?|(?:мо|наш)\\w*\\s+(?:(?:два|двое|оба|обе|[2-4])\\s+)?\\p{L}+)\\s+(?:уже\\s+)?)(?<!не\\s)(?:име\\w*|получ\\w*|(?:сдавал\\w*|сдал\\w*)(?:\\s+на)?)\\s+)(?!ни(?![\\p{L}]))(?:(?:сво|мо|наш)\\w*\\s+|(?:его|е[её]|их)\\s+)?(?:(?:сертификат\\w*|лиценз\\w*|удостоверен\\w*){$ruTrailCred}|карт\\w*{$ruTrailCredReq})|(?<!не\\s)(?<!ни\\s)(?:(?:я|мы(?:\\s+с\\s+\\p{L}+)?|(?<!из\\s)(?<!в\\s)(?<!во\\s)(?<!у\\s)(?<!среди\\s)(?:мо|наш)\\w*\\s+(?:(?:два|двое|оба|обе|[2-4])\\s+)?\\p{L}+)\\s+(?:уже\\s+)?)?(?<!не\\s)сертифицирован\\w*(?:\\s+по(?:\\s+системе)?)?(?:(?:\\s+(?:{$agencyCred}|пади|{$levelCred}|опен\\s+вотер|адванс\\w*)){0,3}(?:\\s+дайвер\\w*)?{$ruTrailCred})|(?<!не\\s)(?<!ни\\s)(?:я|мы(?:\\s+с\\s+\\p{L}+)?|(?<!из\\s)(?<!в\\s)(?<!во\\s)(?<!у\\s)(?<!среди\\s)(?:мо|наш)\\w*\\s+(?:(?:два|двое|оба|обе|[2-4])\\s+)?\\p{L}+)\\s+(?:уже\\s+)?(?!не(?![\\p{L}]))(?:(?<!не\\s)явля\\w*\\s+(?!не(?![\\p{L}])))?(?<!не\\s)(?:(?:(?:{$explicitAgency}|пади|{$levelCred}|опен\\s+вотер|адванс\\w*)\\s+){1,3}дайвер\\w*|дайвер\\w*\\s+(?:по(?:\\s+системе)?\\s+)?(?:(?:{$explicitAgency}|пади|{$levelCred}|опен\\s+вотер|адванс\\w*)\\s*){1,3})" . ')/u',
        '/(' . "{$arNegLB}غواص(?:تان|تين|ات|ان|ة|ه|ون|ين)?\\s+{$arNegLB}معتمد(?:تان|تين|ات|ان|ة|ه|ون|ين)?{$arTrailCred}|(?<!ولا\\s)(?<!لا\\s)(?<!ما\\s)(?<!ما)(?:أنا|انا|نحن|إحنا|احنا)\\s+(?:بالفعل\\s+)?(?:{$arNegLB}معتمد(?:تان|تين|ات|ان|ة|ه|ون|ين)?{$arTrailCred}|{$arNegLB}غواص(?:تان|تين|ات|ان|ة|ه|ون|ين)?{$arTrailCredReq})|(?<!ليس\\s)(?<!ليست\\s)(?<!مش\\s)(?<!ما\\s)(?<!غير\\s)(?<!توجد\\s)(?<!يوجد\\s)(?<!ولا\\s)(?<!أحد\\s)(?<!احد\\s)(?<!واحد\\s)(?:عندي|عندنا|معي|معايا|معنا|معانا|لدي(?:نا)?|(?<!لا\\s)(?<!من\\s)(?<!في\\s)(?<!بين\\s)(?<!عائلة\\s)(?<!أحد\\s)(?<!احد\\s)(?:زوج[يت]?|[أا]خ(?:ي|ويا|واتي)?|[أا]ختي|صديق[يت]?|[أا]صدقائ(?:ي|نا)|ابن(?:ي|نا)|[أا]ولاد(?:ي|نا))\\s+(?:بالفعل\\s+)?(?:عنده(?:ا|م|ما)?|معه(?:ا|م|ما)?|معاه(?:ا|م|ما)?|لديه(?:ا|م|ما)?))\\s+(?:بالفعل\\s+)?(?:رخص(?:ة|ه|تان|تين)?|شهاد(?:ة|ه|ات|تان|تين)?){$arTrailCred}" . ')/u',
        '/(' . "(?:(?:(?:我|我们)(?:(?:(?:和|跟|与)[\\p{Han}a-z]{1,8})|(?:的?(?:两|三|四|[2-4])?个?(?:老公|老婆|丈夫|妻子|先生|太太|男朋友|女朋友|朋友|闺蜜|兄弟|哥哥|弟弟|姐姐|妹妹|父母|爸妈|儿子|女儿|孩子)们?))?(?:俩|两个|两个人|双方)?(?:都)?(?:已经|已)?(?<!不)(?<!没){$zhNegPersonLB}是(?:(?:\\s*(?:{$agencyCred}|{$levelCred}|ow|aow|开放水域|进阶|潜水))*\\s*{$zhNegCertLB}持证(?:的)?(?:\\s*(?:{$agencyCred}|{$levelCred}|ow|aow|开放水域|进阶|潜水))*\\s*(?:潜水员|潜友)?|(?:\\s*(?:{$explicitAgency}|{$levelCred}|owd?|aowd?|开放水域|进阶))+\\s*(?:的)?\\s*(?:潜水员|潜友))|{$zhNegCertLB}(?:已|已经)持证(?:的)?(?:\\s*(?:{$agencyCred}|{$levelCred}|ow|aow|开放水域|进阶|潜水))*\\s*(?:潜水员|潜友)?)|(?:{$zhNegHaveLB}(?:(?:我|我们)(?:(?:(?:和|跟|与)[\\p{Han}a-z]{1,8})|(?:的?(?:两|三|四|[2-4])?个?(?:老公|老婆|丈夫|妻子|先生|太太|男朋友|女朋友|朋友|闺蜜|兄弟|哥哥|弟弟|姐姐|妹妹|父母|爸妈|儿子|女儿|孩子)们?))?(?:俩|两个|两个人|双方)?(?:都)?)?(?:(?:已|已经)(?:{$zhNegPersonLB}有(?:了)?|考(?:取)?{$zhAsp}?|拿到{$zhAsp}?|取得{$zhAsp}?|获得{$zhAsp}?)|(?:考(?:取)?|拿到|取得|获得){$zhAsp})|(?<!没)(?<!未){$zhNegPersonLB}(?:我|我们)(?:(?:(?:和|跟|与)[\\p{Han}a-z]{1,8})|(?:的?(?:两|三|四|[2-4])?个?(?:老公|老婆|丈夫|妻子|先生|太太|男朋友|女朋友|朋友|闺蜜|兄弟|哥哥|弟弟|姐姐|妹妹|父母|爸妈|儿子|女儿|孩子)们?))?(?:俩|两个|两个人|双方)?(?:都)?(?:已经|已)?{$zhNegPersonLB}有(?:了)?)(?:\\s*(?:{$agencyCred}|{$levelCred}|ow|aow|开放水域|进阶|潜水))*\\s*(?:潜水)?(?:证书?|证|执照)|{$zhNegHaveLB}(?:我|我们)(?:(?:(?:和|跟|与)[\\p{Han}a-z]{1,8})|(?:的?(?:两|三|四|[2-4])?个?(?:老公|老婆|丈夫|妻子|先生|太太|男朋友|女朋友|朋友|闺蜜|兄弟|哥哥|弟弟|姐姐|妹妹|父母|爸妈|儿子|女儿|孩子)们?))?(?:俩|两个|两个人|双方)?(?:都)?(?:(?:已|已经)(?:考(?:取)?{$zhAsp}?|拿到{$zhAsp}?|取得{$zhAsp}?)|(?:考(?:取)?|拿到|取得){$zhAsp})\\s*(?:{$agencyCred}\\s*)?(?:{$levelCred}|owd|aowd))" . ')/u',
    ];
    $hasCertifiedSelfState = false;
    $lowForCourseSeek = $lowForCourses;
    foreach ($selfCertPatterns as $scPat) {
        if (preg_match($scPat, $lowForCourseSeek)) {
            $hasCertifiedSelfState = true;
            $lowForCourseSeek = preg_replace($scPat, ' ', $lowForCourseSeek) ?? $lowForCourseSeek;
        }
    }
    $upgradeIntentVerb = '(?:\b(?:want|would\s+like|\'d\s+like|looking\s+to|plan(?:ning)?\s+to|hoping\s+to|interested\s+in|upgrade(?:\s+to)?|move\s+up\s+to|continue\s+(?:with|to)|do(?!\s+(?:i|we|you|they|he|she|it|there)\b)|doing|take|taking|get(?!\s+(?:by|picked|transferred|collected|there|back)\b)|getting|start|starting|book|booking|pass|passing|complete|completing|earn|obtain|make|go\s+for'
        . '|m[öo]chte\w*|moechte\w*|wollen|will|w(?:ü|u|ue)rde\w*|machen|absolvier\w*|erwerb\w*|belegen'
        . '|voudrais|voudrions|veux|voulons|souhait\w*|aimerai\w*|passer|faire|obtenir|suivre'
        . '|vorrei|vorremmo|voglio|vogliamo|prendere|fare|conseguire|ottenere'
        . '|chcia[łl]\w*|chcieliby[śs]my|chc[ęe]|chcemy|planuj\w*|zrobi[ćc]|zdoby[ćc]'
        . '|quiero|queremos|quisiera\w*|querr[íi]a\w*|sacar\w*|hacer|obtener|conseguir)\b'
        . '|хочу|хотим|хотел\w*|планиру\w*|получить|сдать(?:\s+на)?|пройти|открыть|повысить'
        . '|[أا]ريد|نريد|عايز\w*|عاوز\w*|حابب|حابين|محتاج\w*|الحصول\s+على|[أاآ]خذ|ناخد|[أا]عمل|نعمل|تطوير|ترقي[ةه]'
        . '|想(?!问)|要|准备|打算|计划|报名|升级|进阶到|继续考|去考|来考)';
    $upgradeAcqVerb = '(?:\b(?:upgrade(?:\s+to)?|move\s+up\s+to|continue\s+(?:with|to)|do(?!\s+(?:i|we|you|they|he|she|it|there)\b)|doing|take|taking|get(?!\s+(?:by|picked|transferred|collected|there|back)\b)|getting|start|starting|pass|passing|complete|completing|earn|obtain|certif\w*\s+(?:in|for)'
        . '|machen|absolvier\w*|erwerb\w*|belegen|passer|obtenir|suivre|prendere|conseguire|ottenere|zrobi[ćc]|zdoby[ćc]|sacar\w*|obtener|conseguir)\b'
        . '|получить|сдать(?:\s+на)?|пройти|открыть|повысить|الحصول\s+على|[أاآ]خذ|ناخد|[أا]عمل|نعمل|تطوير|ترقي[ةه]|考(?:取)?|报名|升级|继续考|去考|来考)';
    $coursePricePred = '(?:\b(?:how\s+much|price|prices|cost|costs|how\s+many\s+days|how\s+long|was\s+kostet|wie\s*(?:viel(?:\s+kostet)?|teuer|lange)|preis(?:e)?|combien(?:\s+co[ûu]te\w*)?|tarifs?|prix|quanto\s+cost\w*|prezz[oi]|cu[áa]nto\s+cuest\w*|precios?|ile\s+(?:kosztuj\w*|trwa)|cen[ay]|jaka\s+(?:jest\s+)?cena)\b|сколько\s+сто\w*|цен[аы]|стоимост\w*|كم\s+(?:سعر|تكلف\w*|يكلف|يوم)|بكم|سعر|تكلف[ةه]|多少钱|什么价格|价格|费用|要几天|几天)';
    $freeNitroxAfter = '(?!\s+(?:tanks?|cylinders?|fills?|on\s+the\s+(?:boat|yacht)|for\s+free|free|gratis|gratuit\w*|included|inclus\w*|incluid\w*|inklusive)\b)';
    $nextLevelCredTarget = '\b(?:next|higher|second|further|n[äa]chst\w*|weiterf(?:ü|u|ue)hrend\w*|h[öo]her\w*|prochain\w*|suivant\w*|sup[ée]rieur\w*|prossim\w*|successiv\w*|superiore|kolejn\w*|nast[ęe]pn\w*|wy[żz]sz\w*|siguiente|pr[óo]xim\w*|superior)\s+(?:(?:diving|dive|scuba|padi|ssi)\s+)?(?:tauchschein\w*|schein\w*|brevets?|brevett[oi]|certyfikat\w*|stopie[ńn]|stopni\w*|certificados?|t[íi]tulos?|licencias?|licenz[ae]|certificat\w*|licen[cs]es?)\b|\bniveau\s*[234]\b|(?:следующ\w*|очередн\w*|более\s+высок\w*|втор\w*)\s+(?:сертификат\w*|уров\w*)|(?:ال)?(?:شهاد[ةه]|رخص[ةه]|مستوى)\s+(?:التال[يى]\w*|القادم[ةه]?|الأعلى|أعلى|الثاني[ةه]?|المتقدم[ةه]?)|(?:下一个|下一级|更高(?:级别|等级)?的?|进阶的?)(?:潜水)?(?:证书?|潜水证|执照)';
    $upgradePriceTarget = '(?:(?:(?:^|[^a-z(\[])(?:advanced(?:\s+open\s+water)?|aowd?|aow|rescue(?:\s+diver)?|divemaster)(?=$|[^a-z)\]])|\b(?<!free\s)(?<!gratis\s)(?<!gratuit\s)(?<!gratuite\s)(?<!kostenlos\s)(?<!kostenlose\s)(?<!kostenloses\s)(?<!darmowy\s)(?<!darmowe\s)(?:nitrox|enriched\s+air)\b' . $freeNitroxAfter . '|' . $nextLevelCredTarget . '|адванс\w*|(?<!бесплатный\s)(?<!бесплатно\s)найтрокс\w*|ادفانسد|أدفانسد|(?<!مجاني\s)(?<!مجانا\s)(?<!مجاناً\s)(?:نايتروكس|نيتروكس)(?!\s+مجان)|进阶|(?<!免费)高氧|救援|潜水长)(?![^()\[\]]*[\)\]]))';
    $hasUpgradeVerbAndTarget = $hasCertifiedSelfState && !$hasCertifiedNitroxPack && (
        (bool) preg_match(
            '/' . $upgradeIntentVerb . '[^,.;:!?،؟。！？，；]{0,40}'
            . '(?:(?:^|[^a-z])(?:advanced(?:\s+open\s+water)?|aowd?|rescue(?:\s+diver)?|divemaster)(?=$|[^a-z])'
            . '|адванс\w*|ادفانسد|أدفانسد|进阶|救援|潜水长)/u',
            $lowForCourseSeek
        )
        || (bool) preg_match(
            '/(?:' . $upgradeAcqVerb . '[^,.;:!?،؟。！？，；]{0,32}'
            . '(?:(?:\b(?<!free\s)(?<!gratis\s)(?<!gratuit\s)(?<!gratuite\s)(?<!kostenlos\s)(?<!kostenlose\s)(?<!kostenloses\s)(?<!darmowy\s)(?<!darmowe\s)(?:nitrox|enriched\s+air)\b|(?<!бесплатный\s)(?<!бесплатно\s)найтрокс\w*|(?<!مجاني\s)(?<!مجانا\s)(?<!مجاناً\s)(?:نايتروكس|نيتروكس)(?!\s+مجان)|(?<!免费)高氧|专长)' . $freeNitroxAfter
            . '|\b(?:next|another|higher|second|further|new|n[äa]chst\w*|weiter\w*|prochain\w*|suivant\w*|autre|nouveau|prossim\w*|successiv\w*|altr[oa]|nuov[oa]|kolejn\w*|nast[ęe]pn\w*|now\w*|siguiente|pr[óo]xim\w*|otr[oa]|nuev[oa])\s+(?:(?:diving|dive|scuba|padi|ssi)\s+)?(?:tauchschein\w*|schein\w*|brevets?|brevett[oi]|certyfikat\w*|stopie[ńn]|stopni\w*|certificados?|t[íi]tulos?|licencias?|licenz[ae]|certificat\w*|licen[cs]es?)\b'
            . '|\bniveau\s*[234]\b'
            . '|(?:следующ\w*|нов\w*|втор\w*|очередн\w*)\s+сертификат\w*'
            . '|(?:ال)?(?:شهاد[ةه]|رخص[ةه])\s+(?:التال[يى]\w*|القادم[ةه]?|الأعلى|أعلى|الجديد[ةه]|جديد[ةه]|الثاني[ةه]|ثاني[ةه]|المتقدم[ةه]|متقدم[ةه])'
            . '|(?:下一个|下一级|更高(?:级别)?的?|新的|进阶的?)(?:潜水)?(?:证书?|潜水证|执照))'
            . '|\b(?:(?<!kostenloses\s)(?<!kostenlose\s)(?<!kostenlos\s)nitrox|enriched\s+air|(?:n[äa]chst\w*|weiter\w*)\s+(?:tauch)?schein\w*)\s+(?:[\p{L}]++\s++){0,2}(?:machen|absolvier\w*|erwerb\w*|belegen)\b)/u',
            $lowForCourseSeek
        )
        || (bool) preg_match(
            '/(?:' . $coursePricePred . '[^,.;:!?،؟。！？，；]{0,36}' . $upgradePriceTarget
            . '|' . $upgradePriceTarget . '[^,.;:!?،؟。！？，；]{0,36}' . $coursePricePred
            . '|(?:^|[^a-z(\[])(?:advanced\s+open\s+water|aowd)(?=$|[^a-z)\]])(?![^()\[\]]*[\)\]]))/u',
            $lowForCourseSeek
        )
    );
    $hasCourseSeekToken = $hasUpgradeVerbAndTarget || (bool) preg_match(
        '/(\b(?:courses?|kurs(?:e|en|u|y|[óo]w|em|ie|ach)?|cours|cors[oi]|cursos?|learn(?:\s+to)?|get\s+certified|certify|become\s+(?:a\s+)?diver|e-?learning|specialt(?:y|ies)|rescue\s+diver|divemaster|(?:stars|mega|heros?)\s*(?:bundles?|packs?|packages?)|super\s+bundles?|padi\s+(?:stars|mega|super|heros?))\b|обучен\w*|пройти\s+курс|(?:^|[^\p{L}])курс\w*|دورة|كورس|تعل[ّم]|اتعلم|考证|课程|专长|学潜水|(?:考取|(?:想|要|准备|打算|计划|报名|去|来)考)[^\n。！？!?]{0,22}(?:证书?|潜水证|执照|高氧|owd?|aowd?|open\s*water))/u',
        $lowForCourseSeek
    );
    $isCourseQuery = $hasUpgradeVerbAndTarget
        || preg_match('/(\b((?:padi|dive|diving|scuba|open\s+water|advanced|nitrox|rescue)\s+courses?|(?<!of\s)(?<!due\s)course|courses|open water|advanced open water|owd|advanced|aowd|padi\s+kurse?|tauchkurs\w*|kurs(?:e|en|u|y|[óo]w|em|ie|ach)?|cours(?:\s+padi)?|cors[oi](?:\s+padi)?|cursos?(?:\s+(?:open\s+water|advanced|nitrox|rescue|padi|de\s+buceo))?|rescue diver|divemaster|(?<!no\s)(?<!any\s)(?<!without\s)(?<!without\sany\s)(?<!without\sa\s)(?<!no\sdive\s)(?<!no\sdiving\s)certification|(?<!no\s)(?<!any\s)(?<!without\s)(?<!without\sany\s)(?<!without\sa\s)(?<!no\sdive\s)(?<!without\sdive\s)(?<!without\sa\sdive\s)(?<!no\sdiving\s)(?<!without\sdiving\s)licen[cs]e|e-learning|bundles?|(?<!senza\s)brevett[oi]|(?<!sans\s)brevets?|(?:stars|mega|heros?)\s*(?:bundles?|packs?|packages?)|(?:padi\s+)?(?:stars|mega|super|heros?)(?:\s*(?:,|and|&|\/|\+|or|und|et|e|i)\s*(?:stars|mega|super|heros?))+|super\s+bundles?|padi\s+(?:stars|mega|super|heros?))\b|(?:^|[^a-z])(?:open\s+water|advanced\s+open\s+water|owd|aowd)(?=$|[^a-z])|كورس|دورة|رخصة|(?:^|[^\p{L}])курс|сертификат|обучен|考证|课程|学潜水|(?:考取|(?:想|要|准备|打算|计划|报名|去|来)考)[^\n。！？!?]{0,22}(?:证书?|潜水证|执照|高氧|owd?|aowd?|open\s*water)|考(?:owd?|aowd?|开放水域|进阶|高氧|潜水证))/u', $lowForCourses)
        || (!$hasCertifiedNitroxPack && preg_match('/\bnitrox\b/u', $lowForCourses));
    if ($isCourseQuery && ((!$hasCertifiedNitroxPack && !$hasCertifiedSelfState) || $hasCourseSeekToken)) {
        return 'courses';
    }
    if ($hasNoCertSignal || preg_match('/(\b(first time|beginners?|never dived|try div(?:e|ing)|try\s+scuba(?:\s+diving)?|(?:no|zero)\s+(?:(?:prior|previous)\s+)?(?:(?:diving|scuba)\s+)?experience|without\s+(?:any\s+|a\s+)?(?:(?:prior|previous)\s+)?(?:(?:diving|scuba)\s+)?experience|no\s+(?:dive\s+|diving\s+)?licen[cs]e|no\s+(?:dive\s+|diving\s+)?certificat\w*|without\s+(?:any\s+|a\s+)?(?:dive\s+|diving\s+)?(?:certificat\w*|licen[cs]e)|intro|discover scuba|dsd|bubblemaker|snorkell?ing|snorkels?|white island|non-diver|principiant[ei]|principiantes|prima volta|primera\s+vez|sin\s+experiencia|bautismos?|inmersi[óo]n\s+de\s+prueba|hacer\s+una\s+prueba|senza\s+brevetto|una\s+prova(?:\s+in\s+barca)?|possiamo\s+provare|provare\s+(?:a\s+)?(?:(?:fare\s+)?sub|immersion\w*)|(?:il|i)\s+battesim[oi]|battesim[oi]\s+del\s+mare|premi[èe]re\s+plong[ée]e|essayer\s+(?:la\s+)?plong[ée]e|sans\s+brevet|anf[äa]nger\w*|anfaenger\w*|schnuppertauchen|schnorcheln|d[ée]butante?s?|pocz[ąa]tkuj\w*|bez\s+do[śs]wiadczeni\w*|pierwszy\s+raz|bapt[êe]mes?|battesim[oi])\b|[أا]ول\s+مر[ةه]|مبتد[ئىي]\w*|انترودايف|انترو\s*دايف|سنوركل\w*|بدون\s+(?:[أا]ي\s+)?خبر[ةه]|ما\s*عند\w*ش\s+(?:[أا]ي\s+)?خبر[ةه]|معند\w*ش\s+(?:[أا]ي\s+)?خبر[ةه]|تجرب[ةه]\s+(?:ال)?(?:غوص|غطس)|غوص\s+تجريب\w*|غطس\s+تجريب\w*|(?:[أا]جرب|نجرب|يجرب|تجرب)\s+(?:ال)?(?:غوص|غطس)|нович|первый раз|(?:без|нет(?:\s+никакого)?)\s+опыта|пробн\w*\s+погружен\w*|интро|сноркл|бел\w+\s+остров\w*|с\s+маск\w*(?:\s+и\s+|\s*,\s*|\s+с\s+)трубк\w*|маск\w*\s+и\s+трубк\w*|新手|体验潜|浮潜)/u', $low) || (!$hasCertifiedSelfState && preg_match('/\b(?:couples?|wife|husband|partner)\b/u', $low))) {
        return 'beginner';
    }
    $hasVisaWord = (bool) preg_match('/(\b(?:visas?|visum|visto|wiz[ayę])\b|تأشيرة|فيزا|виз[ауеы]|签证)/u', $low);
    $visaPossDet = '(?:(?:my|our|your|his|her|their|a|the|der|meiner|unserer|ihrer|einer|ma|notre|votre|la|le|les|une|mia|nostra|la\s+mia|la\s+nostra|una|mi|nuestra|moj[ąa]|nasz[ąa])\s+)?';
    $isAirportEntryVisa = $hasVisaWord
        && (bool) preg_match('/(\b(?:airport|a[ée]roport|aeropuerto|aeroporto|flughafen|lotnisk\w*|on\s+arrival|[àa]\s+l[\'’]arriv[ée]e|al\s+llegar|d[\'’]entr[ée]e|de\s+entrada|entry\s+visa|sinai(?:\s+only)?|sina[ïi]|tourist\s+visa|visa\s+touristique|visa\s+tur[íi]stic[oa]|egypt(?:ian)?|[ée]gypt(?:e|ien(?:ne)?s?)|egipto|egipci[oa]s?|egitto|egizian[oaie]|[äa]gypt\w*|egipt\w*|border|immigration|passport\s+control|customs|douane|aduana|dogana|zoll|(?:to|pour|para|per)\s+(?:enter|visit|travel|go|entrer|visiter|aller|entrar|visitar|ir(?:\s+a)?)|(?:for|pour|para|per|need|braucht|faut-il|necesit\w*|serve)\b.{0,28}\b(?:sharm|charm)|(?:sharm|charm)\b.{0,20}\b(?:visas?|visum|visto|wiz[ayę]))\b|\$25\b|25\s*(?:\$|usd|dollars?)|(?:تأشيرة|فيزا)\s*(?:دخول|مصر|شرم|سيناء|سياح\w*|المطار)|виз[ауеы]\s*(?:в\s+егип\w*|в\s+шарм\w*|по\s+прил[её]т\w*|в\s+аэропорт\w*|синай\w*)|(?:埃及|沙姆|落地|入境|西奈)签证)/u', $low)
        && !preg_match('/(\b(?:mastercard|amex|american\s+express|visa[- ]?cards?|visa[- ]?karten?|cartes?\s+visa|cart[ae]\s+visa|tarjetas?\s+visa|kart[aąęy]\s+visa|credit|debit|cr[ée]dit|d[ée]bit|bancaires?|bankkarte|ec-karte|kreditkart\w*|(?:pay\w*|zahlen|bezahl\w*|payer|pagar\w*|zap[łl]aci[ćc]|p[łl]aci[ćc])\b[^.!?؟。！]{0,35}\b(?:by|with|mit|par|avec|con)\s+' . $visaPossDet . 'visa|(?:zap[łl]aci[ćc]|p[łl]aci[ćc])\b[^.!?؟。！]{0,25}\b(?:moj[ąa]\s+|nasz[ąa]\s+)?(?:kart[aą]\s+)?visa|accept\w*\s+visa|(?:by|with)\s+' . $visaPossDet . 'visa|mit\s+(?:(?:der|meiner|unserer|ihrer|einer)\s+)?visa(?:\b|[- ]?karten?\b)|(?:par|avec)\s+(?:(?:la|ma|notre|votre|une)\s+)?visa|con\s+(?:(?:la(?:\s+mia|\s+nostra)?|una|mi|nuestra)\s+)?visa)\b|карт\w*\s+visa|(?:оплат\w*|расплат\w*|платить|заплатить|принима\w*)\b[^.!?؟。！]{0,35}\bvisa|بطاق[ةه]\s*(?:فيزا|visa)|(?:الدفع|ادفع|ندفع)\s+ب(?:بطاق[ةه]\s*)?(?:فيزا|visa)|刷\s*visa|visa\s*卡|刷卡)/u', $low);
    $visaCardGuard = '(?<!entry\s)(?<!sinai\s)(?<!egypt\s)(?<!egyptian\s)(?<!tourist\s)visa(?!\s+(?:(?:for|pour|para|per|f(?:ü|u|ue)r|nach|do)\s+(?:l[\'’]\s*|el\s+|la\s+)?(?:egypt\w*|[ée]gypte|egipto|egitto|[äa]gypten|egipt\w*|sharm|charm|sinai|sina[ïi]|cairo|le\s+caire)|[ée]gyptien(?:ne)?s?|egipci[oa]s?|(?:to|pour|para|per)\s+(?:enter|visit|travel|go|entrer|visiter|aller|entrar|visitar|ir(?:\s+a)?)|d[\'’]entr[ée]e|de\s+(?:entrada|turista|turismo)|touristique|tur[íi]stic[oa]|stamp|on\s+arrival|[àa]\s+l[\'’]arriv[ée]e|al\s+llegar|(?:at|in|[àa]|en|am|im|na)\s+(?:the\s+|el\s+|l[\'’])?(?:airport|a[ée]roport|aeropuerto|aeroporto|flughafen|lotnisk\w*)))';
    $visaToken  = $isAirportEntryVisa ? '(?!x)x' : $visaCardGuard;
    $visaDirect = $isAirportEntryVisa ? '(?!x)x' : 'visa';
    $zhVisaCard = $isAirportEntryVisa ? '(?!x)x' : '(?:(?:刷|用|支持|接受|可以)\s*visa|visa\s*(?:卡|付款|支付))';
    $paymentCardPattern = 'american\s+express|amex|mastercard|bank\s*card|credit\s*card|debit\s*card|visa[- ]?cards?|card\s+payment'
        . '|cartes?\s+(?:bancaires?|de\s+cr[ée]dit|de\s+d[ée]bit|visa)|(?:payer\s+)?(?:par|avec)\s+(?:(?:la|ma|notre|votre|une)\s+)?(?:cartes?(?:\s+bancaires?|\s+visa)?|' . $visaDirect . ')'
        . '|kreditkart\w*|ec-karte|bankkarte|visa[- ]?karten?|barzahlung|mit\s+(?:(?:der|meiner|unserer|ihrer|einer)\s+)?(?:' . $visaToken . '|' . $visaDirect . '|karte|visa[- ]?karten?|kreditkart\w*|bankkarte|ec-karte)(?:\s+(?:vor\s+ort\s+)?(?:zahlen|bezahlen))?|(?:zahlen|bezahlen)\s+(?:vor\s+ort\s+)?mit\s+(?:(?:der|meiner|unserer|ihrer|einer)\s+)?(?:' . $visaToken . '|' . $visaDirect . '|karte|visa[- ]?karten?|kreditkart\w*|bankkarte|ec-karte)'
        . '|cart[ae]\s+(?:di\s+(?:credito|debito)|visa)|(?:pagare\s+)?con\s+(?:(?:la(?:\s+mia|\s+nostra)?|una)\s+)?(?:cart[ae](?:\s+visa)?|' . $visaDirect . ')'
        . '|tarjetas?\s+(?:de\s+(?:cr[ée]dito|d[ée]bito)|visa)|(?:pagar\s+)?con\s+(?:(?:la|una|mi|nuestra)\s+)?(?:tarjetas?(?:\s+visa)?|' . $visaDirect . ')'
        . '|kart[aąęy]\s+(?:kredytow[aąey]|p[łl]atnicz[aąey]|debetow[aąey]|visa)|(?:(?:p[łl]aci[ćc]|zap[łl]aci[ćc])\s+)?kart[aą](?:\s+visa)?'
        . '|(?:accept\w*|take|pay(?:\s+by|\s+with)?|paying(?:\s+by|\s+with)?|use|accepter|acceptez(?:-vous)?|prenez(?:-vous)?|payer(?:\s+par|\s+avec)?|nehmen|zahlen|bezahlen|accett\w*|pagar\w*|acept\w*|akcept\w*|p[łl]aci[ćc]|zap[łl]aci[ćc])\s+' . $visaPossDet . '(?:' . $visaToken . '|cards?)'
        . '|(?:by|with)\s+' . $visaPossDet . $visaDirect
        . '|(?:' . $visaToken . '|mastercard|amex|american\s+express)\s+(?:or|o|ou|oder|i|y|e|lub|или|\/|,)\s+(?:cash|cards?|mastercard|amex|american\s+express|visa|contanti|bar|esp[èe]ces|efectivo|got[óo]wk\w*|cart[ae]|karte|наличн\w*|карт\w*)'
        . '|(?:cash|cards?|mastercard|amex|american\s+express|наличн\w*|карт\w*)\s+(?:or|o|ou|oder|i|y|e|lub|или|\/|,)\s+' . $visaToken
        . '|' . $visaToken . '\s+(?:accepted|taken)'
        . '|(?:accept\w*|take|pay\w*|paying|use|credit|debit|charge|fee|surcharge|commission|extra\s+charge|percent|accepter|acceptez(?:-vous)?|prenez(?:-vous)?|payer|nehmen|zahlen|bezahlen|accett\w*|pagar\w*|acept\w*|akcept\w*|p[łl]aci[ćc]|zap[łl]aci[ćc]|принима\w*|оплат\w*|платить|заплатить|расплат\w*)\b.{0,45}\b' . $visaToken
        . '|' . $visaToken . '\b.{0,35}\b(?:zahlen|bezahlen|akzeptier\w*|nehmen|оплат\w*|платить|заплатить|расплат\w*|принима\w*)'
        . '|(?:fee|surcharge|commission|extra\s+charge|percent)\b.{0,25}\b(?:mastercard|amex|american\s+express|cards?)';
    $arVisaCard = '(?:بطاق[ةه]\s*(?:فيزا|visa)|(?<!تأشيرة\s)فيزا(?!\s*(?:دخول|مصر|شرم|سيناء|سياح\w*|في\s+المطار|المطار)))';
    $hasPickupOrPayment = (bool) preg_match('/(\b(pickup|pick\s*up|transfert?|traslado|recogida|recog(?:er\w*|e|en|emos|eis)|recoj\w*|(?:nos|me|os)\s+busc(?:a|an|ais|aran)|buscar(?:nos|me|os)|ramassage|navette|(?:nous|me)\s+(?:cherch(?:er|ez|ent|ons)|r[ée]cup[ée]r(?:er|ez|ent|ons))|pulmino|passate(?:\s+a\s+prender\w*)?|venite(?:\s+a\s+prender\w*)?|prender(?:ci|mi|vi)|abholung|abholen|abgeholt|hol(?:t|en|st)\s+(?:(?:ihr|sie|du|wir|man|der\s+fahrer|euer\s+fahrer)\s+)?(?:uns|mich|euch)|uhrzeit|hotel|hotelu|odbi[óo]r\w*|odbier\w*|odebra[ćc]|o\s+kt[óo]rej|a\s+che\s+ora|[àa]\s+quelle\s+heure|a\s+qu[ée]\s+hora|what\s+time|check-in|checkin|passport|currency|exchange\s*rate|pay|payment|cash|usd|egp|gbp|eur|euros?|dollars?|d[óo]lares?|dollari|dolar\w*|pounds?|credit|debit|esp[èe]ces|in\s+bar|barzahlung|contanti|efectivo|got[óo]wk[aąę]|whatsapp|telegram|e-?mail|phone|' . $paymentCardPattern . ')\b|توصيل|باص|فندق|موعد التحرك|دفع|الدفع|دولار|جنيه|يورو|عملة|جواز|ماستركارد|трансфер|отел|во сколько|чек-?ин|оплат\w*|расплат\w*|платить|заплатить|принима\w*|доллар\w*|евро|фунт\w*|валют\w*|паспорт\w*|банковск\w*\s+карт\w*|кредитн\w*\s+карт\w*|карт\w*\s+visa|карт(?:ой|у|ы)|наличн\w*|' . $arVisaCard . '|بطاق[ةه]\s+(?:ائتمان|بنكية)|كاش|نقد[ااً]?|接送|接我们|接我|来接|去接|酒店|度假村|信用卡|银行卡|现金|美金|美元|欧元|埃镑|英镑|汇率|护照|支付|付款|刷卡|微信(?:支付)?|支付宝|' . $zhVisaCard . ')/u', $low);
    $hasExplicitCertTopic = (bool) preg_match('/(\b(ras mohammed|ras mohamed|tiran|thistlegorm|wreck|dive[-\s]+pack(?:age)?s?|check dive|nitrox|(?:[2-9]|1\d|20)[-\s]+(?:(?:boat|fun|daily|reef|wreck|tank)[-\s]+)?(?:dive[-\s]*pack(?:age)?s?|dives|plong[ée]es?|immersion[ei]|tauchg(?:ä|a|ae)ng(?:e|en)?|nurkowa(?:[ńn]|niach|nia)|inmersiones)|forfaits?\s+(?:de\s+)?plong[ée]e|pacchett[oi]\s+immersion[ei]|tauchpakete?|pakiety?\s+nurkow\w*|paquetes?\s+de\s+buceo|daily\s+(?:boat\s+)?div(?:ing|es))\b|رأس محمد|راس محمد|تيران|ثيسلجورم|(?:[2-9]|1\d|20)\s*(?:غطسات|погружен\w*|дайв\w*|次?(?:船|岸|夜)?潜)|غطست(?:ين|ان)|باق(?:ة|ه|ات)\s+الغوص|نايتروكس|نيتروكس|рас мохаммед|тиран|тистлегорм|пакет\w*\s+(?:дайв\w*|погружен\w*)|дейли|найтрокс|穆罕默德|蒂朗|沉船|船潜套餐|高氧船潜|潜水套餐|高氧)/u', $low);
    $hasBareCertIdentity = (bool) preg_match('/(\b(?<!non-)(?<!non\s)(?<!not\s)(?<!aren\'t\s)(?<!arent\s)(?<!isn\'t\s)(?<!isnt\s)(?<!wasn\'t\s)(?<!weren\'t\s)(?<!never\s)(?<!yet\s)certified\b|(?<!غير\s)(?<!مش\s)(?<!لست\s)(?<!لسنا\s)(?<!ليس\s)(?<!ليست\s)(?<!بعد\s)(?<!مو\s)(?:غواص(?:تان|تين|ات|ان|ة|ه|ون|ين)?\s+معتمد(?:تان|تين|ات|ان|ة|ه|ون|ين)?|(?:أنا|انا|نحن|إحنا|احنا)\s+معتمد(?:تان|تين|ات|ان|ة|ه|ون|ين)?)|(?<!не\s)сертифицир|(?<!非)(?<!未)(?<!没)(?<!无)(?<!不是)持证)/u', $lowForCourses);
    if ($hasExplicitCertTopic || (($hasCertifiedSelfState || $hasBareCertIdentity) && !$hasPickupOrPayment)) {
        return 'certified';
    }
    if (preg_match('/(\b(pickup|pick up|transfert?|traslado|recogida|recog(?:er\w*|e|en|emos|eis)|recoj\w*|(?:nos|me|os)\s+busc(?:a|an|ais|aran)|buscar(?:nos|me|os)|ramassage|navette|(?:nous|me)\s+(?:cherch(?:er|ez|ent|ons)|r[ée]cup[ée]r(?:er|ez|ent|ons))|pulmino|passate(?:\s+a\s+prender\w*)?|venite(?:\s+a\s+prender\w*)?|prender(?:ci|mi|vi)|a\s+che\s+ora|[àa]\s+quelle\s+heure|a\s+qu[ée]\s+hora|abholung|abholen|abgeholt|hol(?:t|en|st)\s+(?:(?:ihr|sie|du|wir|man|der\s+fahrer|euer\s+fahrer)\s+)?(?:uns|mich|euch)|uhrzeit|hotel|hotelu|odbi[óo]r\w*|odbier\w*|odebra[ćc]|o\s+kt[óo]rej|zone|what time|(?:pickup|pick\s*up|bus|van|driver|gate|hotel|transfer|collect\w*|what\s+time|meet)\s+(?:in\s+the\s+|this\s+|tomorrow\s+)?morning|morning\s+(?:pickup|pick\s*up|transfer|bus|van|gate|collection|time|departure)|tomorrow\s+morning\s+(?:from|at)|main gate)\b|توصيل|باص|فندق|موعد التحرك|بواب[ةه]|трансфер\w*|автобус\w*|выезд\w*|отел|во сколько|接送|接我们|接我|来接|去接|酒店|度假村)/u', $low)) {
        return 'hotel_pickup';
    }
    if (!$isAirportEntryVisa && preg_match('/(\b(check-in|checkin|passport|egp|usd|gbp|dollars?|d[óo]lares?|dollari|dolar\w*|pounds?|currency|exchange rate|cash|esp[èe]ces|in\s+bar|barzahlung|contanti|efectivo|got[óo]wk[aąę]|(?:pay\w*|zahlen|bezahl\w*|payer|pagare|pagar\w*|p[łl]aci[ćc]|zap[łl]aci[ćc])\b.{0,25}\b(?:eur|euros?)|(?:eur|euros?)\b.{0,25}\b(?:pay\w*|zahlen|bezahl\w*|payer|pagare|pagar\w*|p[łl]aci[ćc]|zap[łl]aci[ćc])|' . $paymentCardPattern . '|(?<!open water )(?<!water )(?<!padi )(?<!ssi )(?<!naui )(?<!cmas )(?<!bsac )(?<!sdi )(?<!tdi )(?<!raid )(?<!certification )(?<!certified )(?<!dive )(?<!diving )(?<!scuba )(?<!diver )(?<!advanced )(?<!divemaster )(?<!aowd )(?<!owd )(?<!rescue )cards?|email address|e-?mail(?:ed|ing|s)?|whatsapp|telegram|phone number|contact)\b|دفع|الدفع|جنيه|دولار|يورو|جواز|عملة|ماستركارد|' . $arVisaCard . '|بطاق[ةه]\s+(?:ائتمان|بنكية)|كاش|نقد[ااً]?|ايميل|بريد|واتساب|تليجرام|رقم|чек-?ин|паспорт\w*|валют\w*|доллар\w*|евро|фунт\w*|оплат\w*|расплат\w*|платить|заплатить|принима\w*|телеграм|почт|банковск\w*\s+карт\w*|кредитн\w*\s+карт\w*|карт\w*\s+visa|карт(?:ой|у|ы)|наличн\w*|护照|汇率|信用卡|银行卡|现金|美金|美元|欧元|埃镑|英镑|支付|付款|刷卡|微信(?:支付)?|支付宝|' . $zhVisaCard . ')/u', $low)) {
        return 'checkin_currency';
    }
    return 'general';
}

/**
 * Match a mentioned Sharm hotel against the 6 pickup zones (`data/hotel_zones.php`).
 *
 * @return array{hotel:string,zone_name:string,window:string}|null
 */
function lara_match_hotel_zone(string $text, string $lang = 'en'): ?array
{
    $zonesFile = dirname(__DIR__) . '/data/hotel_zones.php';
    if (!is_file($zonesFile)) {
        return null;
    }
    $data = require $zonesFile;
    if (!is_array($data)) {
        return null;
    }
    $zonesMap   = is_array($data['zones'] ?? null) ? $data['zones'] : [];
    $hotelsList = is_array($data['hotels'] ?? null) ? $data['hotels'] : [];
    if ($zonesMap === [] || $hotelsList === []) {
        return null;
    }

    $fold = static function (string $s): string {
        $s = strtr($s, [
            'ô' => 'o', 'ö' => 'o', 'ò' => 'o', 'ó' => 'o', 'ø' => 'o',
            'Ô' => 'o', 'Ö' => 'o', 'Ò' => 'o', 'Ó' => 'o', 'Ø' => 'o',
            'ü' => 'u', 'ù' => 'u', 'ú' => 'u', 'û' => 'u',
            'Ü' => 'u', 'Ù' => 'u', 'Ú' => 'u', 'Û' => 'u',
            'ä' => 'a', 'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'å' => 'a',
            'Ä' => 'a', 'À' => 'a', 'Á' => 'a', 'Â' => 'a', 'Ã' => 'a', 'Å' => 'a',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'É' => 'e', 'È' => 'e', 'Ê' => 'e', 'Ë' => 'e',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
            'Í' => 'i', 'Ì' => 'i', 'Î' => 'i', 'Ï' => 'i',
            'ñ' => 'n', 'Ñ' => 'n', 'ç' => 'c', 'Ç' => 'c',
            'ś' => 's', 'š' => 's', 'ł' => 'l', 'ż' => 'z', 'ź' => 'z', 'ć' => 'c', 'ń' => 'n',
            'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ى' => 'ي', 'ة' => 'ه',
        ]);
        $s = mb_strtolower($s, 'UTF-8');
        $s = preg_replace('/(?<=\p{Han})(?=[a-z0-9])|(?<=[a-z0-9])(?=\p{Han})/iu', ' ', $s) ?? $s;
        $s = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $s) ?? $s;
        return trim((string) (preg_replace('/\s+/u', ' ', $s) ?? $s));
    };

    $foldedText = $fold($text);
    if ($foldedText === '') {
        return null;
    }

    $stopPhrases = [
        'sharm', 'sharm el sheikh', 'el sheikh', 'naama bay', 'nabq bay', 'sharks bay',
        'coral bay', 'gardens bay', 'al montazah', 'montazah', 'soho square', 'soho',
        'hadaba', 'old market', 'ras um sid', 'white knight', 'resort', 'hotel',
        'aqua park', 'aqua park resort', 'aqua park hotel', 'aqua park hotel sharm', 'aqua park sharm',
        'beach', 'beach resort', 'beach hotel', 'beach palm', 'adults only', 'adults', 'only', 'adult friendly',
        'club', 'palace', 'palace sharm', 'village', 'holiday', 'lagoon', 'suites', 'luxury suites',
        'luxury suites sharm', 'luxury', 'promenade', 'promenade beach', 'naama bay promenade', 'premier', 'apartments',
        'villas', 'diving', 'spa', 'casino', 'sport area', 'sport', 'area', 'front', 'palm',
        'coral sea', 'marina', 'marina sharm', 'marina sharm el sheikh', 'marina hotel', 'delta', 'queen', 'dreams', 'royal', 'grand', 'island',
        'golden view', 'golden view beach', 'senses', 'dive in', 'dive in sharm', 'sea',
        'hills', 'hills sharm', 'white hills', 'white hills sharm', 'island view', 'island view sharm', 'tower bay',
        'view', 'view beach', 'adult', 'friendly', 'nabq', 'sharks', 'oasis',
        'belvedere', 'il mercato', 'mercato', 'nubian', 'sierra',
        'albatros', 'albatros sharm', 'pickalbatros', 'pickalbatros sharm',
        'sunrise', 'sunrise sharm', 'reef oasis', 'reef oasis sharm', 'jaz', 'jaz sharm',
        'iberotel', 'hilton', 'hilton sharm', 'hilton resort', 'hilton hotel', 'rehana', 'tropitel', 'rixos', 'baron', 'swiss inn',
        'شرم', 'شرم الشيخ', 'خليج نعمه', 'نعمه باي', 'خليج نبق', 'نبق',
        'شاركس باي', 'المنتزه', 'الهضبه', 'سوهو', 'سوهو سكوير',
        'راس ام السيد', 'ام السيد', 'السوق القديم', 'راس نصراني', 'فندق', 'ريزورت',
        'شرم ريزورت', 'بيتش نبق', 'باي شرم', 'تيران شرم', 'تيران شرم نبق',
        'السلام شرم', 'السلام شرم الشيخ', 'ان ريزورت', 'ان ريزورت الهضبه', 'دايف ان',
        'مارينا', 'مارينا شرم', 'مارينا شرم الشيخ', 'مارينا خليج نعمه',
        'بروميناد', 'بروميناد خليج', 'بروميناد خليج نعمه', 'بروميناد شرم', 'سينا نبق', 'باي جاز',
        'باي اواسيس', 'باي اواسيز', 'باي اواسيس شرم', 'باي اواسيز شرم', 'باي اواسيس شرم الشيخ', 'باي اواسيز شرم الشيخ',
        'فندق باي اواسيس', 'فندق باي اواسيس شرم', 'فندق باي اواسيز', 'فندق باي اواسيز شرم',
        'ايل ميركاتو', 'ال ميركاتو', 'الميركاتو', 'ميركاتو', 'ال ميركاتو الهضبه', 'الميركاتو الهضبه', 'ميركاتو الهضبه',
        'نوبيان', 'سييرا', 'تاور باي', 'الهضبه الماس',
        'هيلز', 'هيلز شرم', 'هيلز شرم الشيخ', 'هيلز الهضبه', 'وايت هيلز', 'ايلاند فيو',
        'رمال بيتش', 'بلو الهضبه', 'لايف نبق', 'لوكشري نبق', 'لوكشري سويتس', 'فيلدج نبق',
        'هوليداي نبق', 'فاكيشن الهضبه', 'لاجون نبق', 'عيون نبق', 'فيستا نبق', 'وورلد نبق',
        'سي كلوب', 'سي لايف', 'سي بيتش', 'سي ووتر', 'الشيخ الباشا', 'شرم الشيخ الباشا',
        'بارك ايدج', 'فيل نعمه', 'فيل نعمه باي', 'روك خليج', 'روك خليج نعمه', 'بيتش غزاله',
        'سيجيت نبق', 'مودرنا نبق',
        'كورال سي', 'كورال باي', 'كورال باي شرم', 'كورال باي شرم الشيخ',
        'صن رايز', 'ريف اواسيس', 'ريف اواسيز', 'اواسيس شرم', 'اواسيس شرم الشيخ',
        'اواسيس بيتش', 'اواسيس الهضبه', 'باي ريف اواسيز', 'الهضبه ريف اواسيز',
        'اكوا بارك', 'اكوا بارك شرم', 'الباتروس', 'الباتروس شرم', 'بيك الباتروس',
        'ريكسوس', 'جاز', 'هيلتون', 'هيلتون شرم', 'تروبيتيل', 'بارون',
        'سويس ان', 'دريمز', 'ريحانه', 'جولدن فيو',
    ];
    $stopSet = array_flip(array_map($fold, $stopPhrases));

    $latinGenericWords = [
        'hotel', 'hotels', 'resort', 'resorts', 'beach', 'aqua', 'park', 'sharm', 'el', 'sheikh',
        'naama', 'bay', 'sharks', 'shark', 'nabq', 'soho', 'square', 'hadaba', 'montazah', 'coral',
        'ras', 'um', 'sid', 'adult', 'adults', 'only', 'palace', 'royal', 'grand', 'club',
        'suites', 'suite', 'villas', 'villa', 'apartments', 'apartment', 'spa', 'diving', 'dive',
        'in', 'casino', 'front', 'sport', 'area', 'sea', 'view', 'hills', 'white', 'island', 'tower', 'golden', 'promenade', 'marina',
        'luxury', 'premier', 'senses', 'friendly', 'the', 'at', 'of', 'and', 'for', 'to', 'by', 'red',
    ];
    $arGenericWords = [
        'شرم', 'الشيخ', 'خليج', 'نعمه', 'نبق', 'شاركس', 'باي', 'المنتزه', 'الهضبه', 'هضبه',
        'سوهو', 'سكوير', 'راس', 'ام', 'السيد', 'نصراني', 'السوق', 'القديم', 'فندق', 'فنادق',
        'اوتيل', 'ريزورت', 'منتجع', 'قريه', 'بيتش', 'اكوا', 'بارك', 'كلوب', 'رويال', 'جراند',
        'جولدن', 'فيو', 'بالاس', 'سويتس', 'فيلا', 'شقق', 'سبا', 'للعائلات', 'عائلات', 'كبار',
        'فقط', 'بالغين', 'في', 'من', 'على', 'الى', 'بحر', 'غوص', 'دايف', 'ان', 'مارينا', 'بروميناد', 'سينا', 'جاز', 'شاطئ', 'جزيره',
        'جاردنز', 'تيران', 'كورال', 'ريف',
        'هيلز', 'وايت', 'ايلاند', 'لوكشري', 'لايف', 'فيلدج', 'هوليداي', 'فاكيشن', 'لاجون',
        'بلو', 'سي', 'رمال', 'عيون', 'الماسه', 'الماس', 'الباشا', 'باشا', 'فيستا', 'وورلد',
        'ووتر', 'روك', 'فيل', 'مودرنا', 'سيجيت',
    ];
    $genericWordSet = array_flip(array_merge(
        array_map($fold, $latinGenericWords),
        array_map($fold, $arGenericWords)
    ));

    $candidates = [];
    $seenKeys = [];
    $addCand = static function (string $pat, array $hotelMeta, bool $allowAllGeneric = false) use (&$candidates, &$seenKeys, $fold, $stopSet, $genericWordSet): void {
        $fp = $fold($pat);
        if ($fp === '' || mb_strlen($fp, 'UTF-8') < 5 || isset($stopSet[$fp])) {
            return;
        }
        $words = array_values(array_filter(explode(' ', $fp), static fn(string $w): bool => $w !== ''));
        if ($words === []) {
            return;
        }
        if (!$allowAllGeneric) {
            $hasSpecific = false;
            foreach ($words as $w) {
                if (!isset($genericWordSet[$w])) {
                    $hasSpecific = true;
                    break;
                }
            }
            if (!$hasSpecific) {
                return;
            }
        }
        $hNameKey = (string) ($hotelMeta['name'] ?? '');
        $dedupe = $fp . '|' . $hNameKey;
        if (isset($seenKeys[$dedupe])) {
            return;
        }
        $seenKeys[$dedupe] = true;
        $candidates[] = [
            'pat'  => $fp,
            'len'  => mb_strlen($fp, 'UTF-8'),
            'name' => $hNameKey,
            'zone' => (string) ($hotelMeta['zone'] ?? ''),
        ];
    };

    $stripAll = static function (string $seed, array $hotelMeta) use ($addCand): void {
        $queue = [trim($seed)];
        $visited = [];
        $count = 0;
        while ($queue !== [] && $count < 28) {
            $cur = array_shift($queue);
            if ($cur === '' || isset($visited[$cur])) {
                continue;
            }
            $visited[$cur] = true;
            $count++;
            $addCand($cur, $hotelMeta);

            $next = trim((string) preg_replace(
                '/(?:\s*[,&]\s*|\s+)(?:Sharm\s+El\s+Sheikh|El\s+Sheikh|Sharm|Naama\s+Bay|Sharks\s+Bay|Nabq|Golden\s+View\s+Beach|Golden\s+View|Area|Sport|Front|Friendly|Adult|Adults|Only|Apartments|Villas|Spa|Casino|Diving|Premier|Senses|Resort|Hotel|Island|Beach|Aqua\s*Park)\s*$/iu',
                '',
                $cur
            ));
            if ($next !== '' && $next !== $cur && !isset($visited[$next])) {
                $queue[] = $next;
            }

            $swapSharm = trim((string) preg_replace('/\bSharm\s+El\s+Sheikh\s*$/iu', 'Sharm', $cur));
            if ($swapSharm !== '' && $swapSharm !== $cur && !isset($visited[$swapSharm])) {
                $queue[] = $swapSharm;
            }

            $swapNaama = trim((string) preg_replace('/\bNaama\s+Bay\s*$/iu', 'Naama', $cur));
            if ($swapNaama !== '' && $swapNaama !== $cur && !isset($visited[$swapNaama])) {
                $queue[] = $swapNaama;
            }

            $dropMidKind = trim((string) preg_replace('/(?<=\S)\s+(?:Hotel|Resort)\s+(?=(?:Sharm|Naama\s+Bay|Sharks\s+Bay)\b)/iu', ' ', $cur));
            if ($dropMidKind !== '' && $dropMidKind !== $cur && !isset($visited[$dropMidKind])) {
                $queue[] = $dropMidKind;
            }

            $dropMidBeach = trim((string) preg_replace('/\bPromenade\s+Beach\s+Resort\b/iu', 'Promenade Resort', $cur));
            if ($dropMidBeach !== '' && $dropMidBeach !== $cur && !isset($visited[$dropMidBeach])) {
                $queue[] = $dropMidBeach;
            }

            $noMidLoc = trim((string) preg_replace('/\s+(?:Sharm\s+El\s+Sheikh|Sharm|Naama\s+Bay|Sharks\s+Bay)\b/iu', '', $cur));
            if ($noMidLoc !== '' && $noMidLoc !== $cur && !isset($visited[$noMidLoc])) {
                $queue[] = $noMidLoc;
            }
        }
    };

    foreach ($hotelsList as $h) {
        $hName = trim((string) ($h['name'] ?? ''));
        $zKey  = trim((string) ($h['zone'] ?? ''));
        if ($hName === '' || $zKey === '') {
            continue;
        }
        $noParen = trim((string) (preg_replace('/\s*\([^)]*\)/u', '', $hName) ?? $hName));
        $seeds = [$hName];
        if ($noParen !== '' && $noParen !== $hName) {
            $seeds[] = $noParen;
        }
        if (preg_match_all('/\(([^)]+)\)/u', $hName, $pm)) {
            foreach ($pm[1] as $inner) {
                $inner = trim($inner);
                if ($inner !== '') {
                    $seeds[] = $inner;
                    if (str_contains($inner, '&')) {
                        foreach (explode('&', $inner) as $ip) {
                            if (trim($ip) !== '') {
                                $seeds[] = trim($ip);
                            }
                        }
                    }
                }
            }
        }
        foreach ([$hName, $noParen] as $baseStr) {
            if ($baseStr === '') {
                continue;
            }
            if (str_contains($baseStr, '/')) {
                foreach (explode('/', $baseStr) as $part) {
                    $part = trim($part);
                    if ($part !== '') {
                        $seeds[] = $part;
                        if (str_contains($part, '&')) {
                            foreach (explode('&', $part) as $sub) {
                                if (trim($sub) !== '') {
                                    $seeds[] = trim($sub);
                                }
                            }
                        }
                    }
                }
            }
        }
        if ($noParen !== '' && str_contains($noParen, '&')) {
            foreach (explode('&', $noParen) as $part) {
                if (trim($part) !== '') {
                    $seeds[] = trim($part);
                }
            }
        }

        // Brand & common guest short-name aliases
        $expanded = [];
        foreach ($seeds as $sd) {
            $expanded[] = $sd;
            if (preg_match('/^Pickalbatros\s+(.+)$/iu', $sd, $m)) {
                $expanded[] = 'Albatros ' . $m[1];
                $expanded[] = $m[1];
            }
            if (preg_match('/^(?:TUI|Bravo|Maritim|Veraclub|Xperience|Sentido|Naama\s+Bay)\s+(.+)$/iu', $sd, $m)) {
                $expanded[] = $m[1];
            }
            if (preg_match('/^TUI\s+Magic\s+Life\s+(.+)$/iu', $sd, $m)) {
                $expanded[] = 'TUI Magic Life';
                $expanded[] = 'Magic Life ' . $m[1];
                $expanded[] = 'Magic Life';
                $expanded[] = $m[1];
            }
            if (preg_match('/^Coral\s+Sea\s+Sensatori/iu', $sd)) {
                $expanded[] = 'Sensatori';
            }
            if (preg_match('/^Coral\s+Sea\s+Imperial\s+Sensatori/iu', $sd)) {
                $expanded[] = 'Coral Sea Imperial';
            }
            if (preg_match('/^Domina\s+Coral\s+Bay/iu', $sd)) {
                $expanded[] = 'Domina';
            }
            if (preg_match('/^Rixos\s+Premium\s+Seagate$/iu', $sd)) {
                $expanded[] = 'Rixos Seagate';
                $expanded[] = 'Seagate';
            }
            if (preg_match('/^DoubleTree\s+by\s+Hilton\s*(.*)$/iu', $sd, $m)) {
                $tail = trim((string) $m[1]);
                $expanded[] = 'DoubleTree Hilton' . ($tail !== '' ? (' ' . $tail) : '');
                $expanded[] = 'DoubleTree Hilton';
                if ($tail !== '') {
                    $expanded[] = 'DoubleTree ' . $tail;
                    $expanded[] = 'Hilton ' . $tail;
                }
                $expanded[] = 'DoubleTree';
            }
            if (preg_match('/^Concorde\s+El\s+Salam\s+Sport\s+Area$/iu', $sd)) {
                $expanded[] = 'Concorde Sport Area';
                $expanded[] = 'Concorde Sport';
            }
            if (preg_match('/^Steigenberger\s+Alcazar$/iu', $sd)) {
                $expanded[] = 'Steigenberger';
                $expanded[] = 'Alcazar';
            }
            if (preg_match('/^Labranda\s+Tower\s+Bay$/iu', $sd)) {
                $expanded[] = 'Labranda Tower';
                $expanded[] = 'Labranda';
            }
            if (preg_match('/^Park\s+Regency/iu', $sd)) {
                $expanded[] = 'Hyatt Regency';
                $expanded[] = 'Hyatt Regency Sharm';
            }
        }
        foreach (array_unique($expanded) as $sd) {
            $stripAll($sd, $h);
        }

        // Hotel-qualified exemptions & guest aliases (dynamically bound to $h so CMS overrides stay live)
        $noParenWords = array_values(array_filter(explode(' ', $fold($noParen)), static fn(string $w): bool => $w !== ''));
        if (count($noParenWords) >= 3 && preg_match('/\b(?:Resort|Hotel|Suites|Villas|Palace|Inn|Lodge|Club)(?:\s*(?:&|and)\s*(?:Spa|Suites|Aquapark|Aqua\s+Park|Beach|Club|Resort|Hotel))?\s*$/iu', $noParen)) {
            $addCand($noParen, $h, true);
            if (preg_match('/^(.+?\b(?:Resort|Hotel|Suites|Villas|Palace|Inn|Lodge|Club))\s*(?:&|and)\s*(?:Spa|Suites|Aquapark|Aqua\s+Park|Beach|Club|Resort|Hotel)\s*$/iu', $noParen, $headMatch)) {
                $headWords = array_values(array_filter(explode(' ', $fold($headMatch[1])), static fn(string $w): bool => $w !== ''));
                if (count($headWords) >= 3) {
                    $addCand($headMatch[1], $h, true);
                }
            }
        }
        if (preg_match('/^Island\s+View\b/iu', $hName)) {
            $addCand('Island View Resort', $h, true);
            $addCand('Island View Hotel', $h, true);
            $addCand('Island View Sharm El Sheikh', $h, true);
            $addCand('Island View Soho', $h, true);
            $addCand('فندق ايلاند فيو', $h, true);
            $addCand('ايلاند فيو ريزورت', $h, true);
            $addCand('ايلاند فيو سوهو', $h, true);
        }
        if (preg_match('/^White\s+Hills\b/iu', $hName)) {
            $addCand('White Hills Resort', $h, true);
            $addCand('White Hills Hotel', $h, true);
            $addCand('White Hills Sharm El Sheikh', $h, true);
            $addCand('فندق وايت هيلز', $h, true);
            $addCand('وايت هيلز ريزورت', $h, true);
            $addCand('وايت هيلز شرم الشيخ', $h, true);
        }
        if (preg_match('/^Labranda\s+Tower\s+Bay\b/iu', $hName)) {
            $addCand('Tower Bay Resort', $h, true);
            $addCand('Tower Bay Hotel', $h, true);
            $addCand('فندق تاور باي', $h, true);
            $addCand('تاور باي ريزورت', $h, true);
        }
        if (preg_match('/^Sea Beach Aqua Park/iu', $hName)) {
            $addCand('Sea Beach Aqua Park Resort', $h, true);
            $addCand('Sea Beach Aqua Park Hotel', $h, true);
            $addCand('Sea Beach Aqua Park', $h, true);
            $addCand('سي بيتش اكوا بارك', $h, true);
            $addCand('فندق سي بيتش', $h, true);
            $addCand('ايدج روتانا', $h, true);
        }
        if (preg_match('/^Coral\s+Sea\s+Holiday\b/iu', $hName)) {
            $addCand('كورال سي هوليداي', $h, true);
            $addCand('كورال سي هوليداي نبق', $h, true);
        }
        if (preg_match('/^Coral\s+Sea\s+Waterworld\b/iu', $hName)) {
            $addCand('كورال سي ووتر وورلد', $h, true);
            $addCand('كورال سي ووتر', $h, true);
        }
        if (preg_match('/^Coral\s+Sea\s+Sensatori\b/iu', $hName)) {
            $addCand('كورال سي سنساتوري', $h, true);
        }
        if (preg_match('/^Coral\s+Sea\s+Imperial\b/iu', $hName)) {
            $addCand('كورال سي امبريال', $h, true);
            $addCand('كورال سي امبريال سنساتوري', $h, true);
        }
        if (preg_match('/^Amwaj\s+Oyoun\b/iu', $hName)) {
            $addCand('امواج عيون', $h, true);
            $addCand('امواج عيون نبق', $h, true);
        }
        if (preg_match('/^Pickalbatros\s+Luxury\s+Suites\b/iu', $hName)) {
            $addCand('الباتروس لوكشري سويتس', $h, true);
            $addCand('بيك الباتروس لوكشري سويتس', $h, true);
        }
        if (preg_match('/^Nubian\s+Island\b/iu', $hName)) {
            $addCand('Nubian Island', $h, true);
            $addCand('Nubian Village', $h, true);
            $addCand('نوبيان ايلاند', $h, true);
            $addCand('نوبيان فيلدج', $h, true);
        }
        if (preg_match('/^Eden\s+Rock\b/iu', $hName)) {
            $addCand('Eden Rock Hotel', $h, true);
            $addCand('Eden Rock', $h, true);
            $addCand('فندق ايدن روك', $h, true);
            $addCand('ايدن روك', $h, true);
        }
        if (preg_match('/^Naama Bay Promenade/iu', $hName)) {
            $addCand('Naama Bay Promenade Beach Resort', $h, true);
            $addCand('Naama Bay Promenade Resort', $h, true);
            $addCand('Naama Bay Promenade Hotel', $h, true);
            $addCand('فندق بروميناد', $h, true);
            $addCand('فندق بروميناد خليج نعمة', $h, true);
            $addCand('بروميناد بيتش ريزورت', $h, true);
            $addCand('بروميناد ريزورت', $h, true);
            $addCand('نعمة باي بروميناد ريزورت', $h, true);
            $addCand('نعمة باي بروميناد بيتش ريزورت', $h, true);
        }
        if (preg_match('/^Marina Sharm\b/iu', $hName)) {
            $addCand('Marina Sharm Hotel', $h, true);
            $addCand('Marina Sharm Resort', $h, true);
            $addCand('Marina Hotel Sharm', $h, true);
            $addCand('فندق مارينا شرم', $h, true);
            $addCand('مارينا شرم اوتيل', $h, true);
            $addCand('مارينا شرم ريزورت', $h, true);
        }
        if (preg_match('/^Dive Inn\b/iu', $hName)) {
            $addCand('دايف ان ريزورت', $h, true);
            $addCand('دايف ان ريزورت الهضبة', $h, true);
            $addCand('فندق دايف ان', $h, true);
            $addCand('فندق دايف ان الهضبة', $h, true);
        }
        if (preg_match('/^Baron Resort\b/iu', $hName)) {
            $addCand('بارون ريزورت', $h);
            $addCand('فندق بارون ريزورت', $h);
            $addCand('فندق البارون', $h);
        }
        if (preg_match('/^Rixos Premium Seagate\b/iu', $hName)) {
            $addCand('ريكسوس سيجيت', $h);
            $addCand('فندق ريكسوس سيجيت', $h);
        }
        if (preg_match('/\bBelvedere\b/iu', $hName)) {
            $addCand('Jaz Belvedere', $h);
            $addCand('Belvedere Resort', $h);
            $addCand('Belvedere Hotel', $h);
            $addCand('Belvedere Sharm', $h);
            $addCand('فندق بلفيدير', $h);
            $addCand('بلفيدير شرم', $h);
        }
        if (preg_match('/^Steigenberger Alcazar\b/iu', $hName)) {
            $addCand('فندق الكازار', $h);
            $addCand('الكازار ريزورت', $h);
        }
        if (preg_match('/^Il Mercato\b/iu', $hName)) {
            $addCand('Il Mercato Hotel & Spa', $h, true);
            $addCand('Il Mercato Hotel', $h, true);
            $addCand('Il Mercato Spa', $h, true);
            $addCand('Il Mercato Resort', $h, true);
            $addCand('فندق الميركاتو', $h);
            $addCand('فندق ال ميركاتو', $h);
            $addCand('فندق ايل ميركاتو', $h);
            $addCand('الميركاتو ريزورت', $h);
        }
        if (preg_match('/^Sierra\b/iu', $hName)) {
            $addCand('Sierra Sharm El Sheikh', $h);
            $addCand('Sierra Sharm', $h);
            $addCand('Sierra Resort', $h);
            $addCand('Sierra Hotel', $h);
            $addCand('Sierra Soho', $h);
            $addCand('فندق سييرا', $h);
            $addCand('سييرا شرم', $h);
            $addCand('سييرا شرم الشيخ', $h);
        }
        if (preg_match('/\bBlue Bay\b/iu', $hName)) {
            $addCand('بلو باي اواسيس', $h);
            $addCand('بلو باي اواسيز', $h);
        }

        // Distinctive phrases from `kw` (multi-word Latin & Arabic tokens excluding generic area names)
        $kw = trim((string) ($h['kw'] ?? ''));
        if ($kw !== '') {
            if (preg_match_all('/[a-zA-Z][a-zA-Z0-9\s]{4,}/u', $kw, $lm)) {
                foreach ($lm[0] as $latinSeg) {
                    $splitSeg = (string) preg_replace('/\b(sharm(?:\s+el\s+sheikh)?)\s+(?=[a-zA-Z])/iu', "$1\n", trim($latinSeg));
                    foreach (explode("\n", $splitSeg) as $subSeg) {
                        $subSeg = trim($subSeg);
                        if ($subSeg !== '') {
                            $stripAll($subSeg, $h);
                        }
                    }
                }
            }
            if (preg_match_all('/[\p{Arabic}][\p{Arabic}\s]{3,}/u', $kw, $am)) {
                foreach ($am[0] as $arSeg) {
                    $arFold = $fold($arSeg);
                    $words = array_values(array_filter(explode(' ', $arFold), static fn(string $w): bool => $w !== ''));
                    $cnt = count($words);
                    for ($i = 0; $i < $cnt; $i++) {
                        for ($wLen = 4; $wLen >= 2; $wLen--) {
                            if ($i + $wLen <= $cnt) {
                                $slice = array_slice($words, $i, $wLen);
                                $hasSpecificAr = false;
                                foreach ($slice as $sw) {
                                    if (!isset($genericWordSet[$sw])) {
                                        $hasSpecificAr = true;
                                        break;
                                    }
                                }
                                if (!$hasSpecificAr) {
                                    continue;
                                }
                                $phrase = implode(' ', $slice);
                                if (!isset($stopSet[$phrase]) && mb_strlen($phrase, 'UTF-8') >= 7) {
                                    $addCand($phrase, $h);
                                }
                            }
                        }
                    }
                    if ($cnt >= 1 && mb_strlen($words[0], 'UTF-8') >= 7 && !isset($stopSet[$words[0]]) && !isset($genericWordSet[$words[0]])) {
                        $addCand($words[0] . ' شرم', $h);
                    }
                }
            }
        }
    }

    usort($candidates, static fn(array $a, array $b): int => $b['len'] <=> $a['len']);

    $isRomanceMsg = in_array(lara_detect_language($text), ['fr', 'it', 'es'], true)
        || (bool) preg_match('/(?:[¿¡]|(?:^|[^\p{L}\-])(?:à|è)(?=$|[^\p{L}\-])|\b(?:alloggi\w*|soggiorn\w*|pernott\w*|dorm(?:o|iamo|ite|ono|ire|iremo|ito|imos|ir)|passate|venite|prender\w*|(?:ci|mi|vi)\s+prendete|pulmino|navetta|albergo|sejourn\w*|s[ée]journ\w*|log(?:e|eons|ez|er|ent)|r[ée]sid(?:ons|ez)|ramassage|(?:nous|me)\s+cherch(?:er|ez|ent|ons)|chercher|r[ée]cup[ée]r(?:er|ez|ent|ons)|aloj\w*|qued(?:amos|an|o|ar\w*|ad\w*)|hosped\w*|recog(?:er\w*|e|en|emos|eis|ida)|recoj\w*|(?:nos|me|os)\s+busc(?:a|an|ais|aran)|buscar(?:nos|me|os)?|traslado|pasan)\b)/iu', $text);
    $artDet = $isRomanceMsg ? '(?:un|une|una|uno)(?!\s+(?:\p{L}+\s+)?a\b)' : 'a|an';

    foreach ($candidates as $cand) {
        $regex = '/(?:^|[^\p{L}\p{N}])' . preg_quote($cand['pat'], '/') . '(?:$|[^\p{L}\p{N}])/u';
        if (preg_match($regex, $foldedText)) {
            if (in_array($cand['pat'], ['belvedere sharm', 'four seasons', 'magic life', 'grand oasis', 'nubian village', 'dreams vacation', 'sunny lakes', 'falcon hills'], true)) {
                if ($cand['pat'] === 'belvedere sharm' && !preg_match('/\bbelvedere[ \t]+sharm\b/iu', $text)) {
                    continue;
                }
                $qAlias = preg_quote($cand['pat'], '/');
                $romA = $isRomanceMsg ? 'a|' : '';
                $leadPrep = $cand['pat'] === 'four seasons'
                    ? '(?:' . $romA . 'at|from|bei|im|am|au|aux|al|allo|nel|nello|dal|en(?:\s+el|\s+la)?|presso|w)'
                    : '(?:at|from|in|bei|im|am|au|aux|a|al|allo|nel|nello|da|dal|en(?:\s+el|\s+la)?|presso|w|z)';
                $isStandaloneHotelReply = (bool) preg_match(
                    '/^(?:(?:i\s+am|i\s+m|we\s+are|we\s+re|wir\s+sind|ich\s+bin|siamo|sono|estamos|estoy|nous\s+sommes|on\s+est|jeste[sś]my)\s+)?'
                    . '(?:' . $leadPrep . '\s+)?'
                    . '(?:(?:the|der|dem|il|al|allo|el|del|le|du|la)\s+)?'
                    . $qAlias
                    . '(?:\s+(?:in\s+)?(?:sharm(?:\s+el\s+sheikh)?|naama(?:\s+bay)?|sharks?\s+bay|nabq(?:\s+bay)?|hadaba|ras\s+um\s+sid|soho(?:\s+square)?|montazah))?$/u',
                    $foldedText
                );
                $cfRaw = mb_strtolower(strtr($text, ['ô'=>'o','ö'=>'o','ò'=>'o','ó'=>'o','ø'=>'o','Ô'=>'o','Ö'=>'o','Ò'=>'o','Ó'=>'o','Ø'=>'o','ü'=>'u','ù'=>'u','ú'=>'u','û'=>'u','Ü'=>'u','Ù'=>'u','Ú'=>'u','Û'=>'u','ä'=>'a','à'=>'a','á'=>'a','â'=>'a','ã'=>'a','å'=>'a','Ä'=>'a','À'=>'a','Á'=>'a','Â'=>'a','Ã'=>'a','Å'=>'a','é'=>'e','è'=>'e','ê'=>'e','ë'=>'e','É'=>'e','È'=>'e','Ê'=>'e','Ë'=>'e','í'=>'i','ì'=>'i','î'=>'i','ï'=>'i','Í'=>'i','Ì'=>'i','Î'=>'i','Ï'=>'i','ñ'=>'n','Ñ'=>'n','ç'=>'c','Ç'=>'c','ś'=>'s','š'=>'s','ł'=>'l','ż'=>'z','ź'=>'z','ć'=>'c','ń'=>'n','أ'=>'ا','إ'=>'ا','آ'=>'ا','ى'=>'ي','ة'=>'ه']), 'UTF-8');
                $cfRaw = preg_replace('/(?<=\p{Han})(?=[a-z0-9])|(?<=[a-z0-9])(?=\p{Han})/iu', ' ', $cfRaw) ?? $cfRaw;
                $cfRaw = preg_replace('/(?:[.,;:!?،؟。！？，；：—–\r\n]+|\s+-+(?=\s))/u', ' ; ', $cfRaw) ?? $cfRaw;
                $clauseFolded = trim((string) (preg_replace('/\s+/u', ' ', preg_replace('/[^\p{L}\p{N}\s;]+/u', ' ', $cfRaw) ?? $cfRaw) ?? $cfRaw));
                $nonHotelAfter = '(?!\s+(?:hotels?|resorts?|suites?|villas?|redsina|bookings?|booked|reservations?|reserved|pickup|pick\s*up|transfers?|shuttles?|rooms?|gates?|lobby|reception)\b)';
                $hasCommonNounOrSimile = (bool) preg_match(
                    '/(?:\b(?:(?:feel(?:s|ing)?|felt|look(?:s|ed|ing)?(?!\s+(?:for|to\s+book|to\s+stay|to\s+reserve)\b)|seem(?:s|ed|ing)?|sound(?:s|ed)?|shimmer(?:s|ed|ing)?|gleam(?:s|ed|ing)?|sparkl(?:es?|ed|ing)|is\s+like|are\s+like)\s+(?:like\s+)?(?:[\p{L}]+\s+){0,3}' . $qAlias
                    . '|(?<!\bi\s)(?<!\bwe\s)(?<!\bthey\s)(?<!\byou\s)like\s+(?:a\s+|an\s+|the\s+)?(?:[\p{L}]+\s+){0,2}' . $qAlias . '(?!\s+(?:hotel|resort|redsina)\b)|(?:across|throughout|during|through|over|beyond|behind|beneath|under|between)\s+(?:all\s+|the\s+)?' . $qAlias
                    . '|(?:dive(?:s|d)?|diving|swim(?:s|ming)?|swam|snorkel\w*|bath(?:e|ed|ing)|kayak\w*|fish(?:ed|ing)?|jump(?:s|ed|ing)?|splash\w*|float\w*|liv(?:e|es|ed|ing)|lost)\s+(?:in|at)\s+(?:all\s+|the\s+|a\s+)?' . $qAlias . '(?!\s+(?:pool|hotel|resort)\b)'
                    . '|(?:overlook(?:s|ed|ing)?|walk(?:s|ed|ing)?\s+(?:to|up\s+to|along|past|across)(?:\s+the)?|(?:hik(?:e|es|ed|ing)|climb(?:s|ed|ing)?|trek\w*)\s+(?:to|up|in|across)(?:\s+the)?|point(?:s|ed|ing)?\s+(?:to|at|towards?)(?:\s+the)?|(?:come|comes|came|coming)\s+to|bring(?:s|ing)?\s+(?:\p{L}+\s+)?to|differ(?:s|ed|ent|ing)?\s+from|(?:parl\w*|discut\w*|r[eê]v\w*)\s+(?:de|du|des|d)|(?:music|songs?|folklore|stories|photos?|pictures?|paintings?|camels?|trails?|paths?|tracks?|canyons?|wadis?|falcons?|hawks?|eagles?|birds?|wildlife|animals?|goats?|flora|fauna|rocks?|ridges?|cliffs?|caves?)\s+(?:from|of|in|at|near|around|across|through)(?:\s+\p{L}+\s+in)?|drov(?:e)\s+(?:by|past|through|across)|driv(?:e|es|ing)\s+(?:by|past|through|across)|pass(?:ed|ing)?(?:\s+(?:by|through))?|spot(?:s|ted|ting)?|talk(?:s|ed|ing)?\s+about|spoke\s+about|think(?:s|ing)?\s+about|thought\s+about|dream(?:s|ed|ing)?\s+(?:of|about)|bring(?:s|ing)?|brought|giv(?:e|es|ing)\s+(?:me|us|you|them|every\w*)|gav(?:e)\s+(?:me|us|you|them)|hav(?:e|ing|had)|see|saw|seen|visit(?:s|ed|ing)?|buy(?:s|ing)?|bought|sell(?:s|ing)?|sold|need(?:s|ed|ing)?|show(?:s|ed|ing|n)?)\s+(?:the\s+|a\s+|an\s+|all\s+|some\s+|our\s+|my\s+)?' . $qAlias . $nonHotelAfter
                    . '|(?:' . $artDet . '|one|some|any|all|every|each|both|many|several|two|three|4|pure|true|real|such(?:\s+an?)?|wild|natural|scenic|traditional|authentic|ancient|my|our|your|his|her|their|(?:egypt|sinai|sharm|red\s+sea)\s+s)\s+(?:(?!\b(?:hotels?|resorts?|albergo|unterkunft|alojamiento|rooms?|suites?|villas?|stays?|staying|stayed|nights?|nuits?|notti|noce|zimmer\w*|chambres?|camer[ae]|habitaci\w*|poko[\p{L}]*|pobyt\w*|bookings?|booked|book|reservations?|reserved|reserving|reserv[\p{L}]*|gebucht|buchen|buchung\w*|prenotat\w*|prenotare|prenotazion\w*|zarezerwow[\p{L}]*|rezerwacj[\p{L}]*|pickups?|transfers?|transfert|traslado|recogida|ramassage|navette|navetta|pulmino|abholung|odbior|shuttles?|guests?|at|in|from|to|into|near|by|im|am|bei|beim|au|aux|dans|al|allo|nel|nello|dal|dallo|presso|en|w|z|is|are|was|were|sind|sommes|siamo|estamos)\b)\p{L}+\s+){0,2}' . $qAlias . $nonHotelAfter
                    . '|' . $qAlias . '\s+(?:cliffs?|hills?|mountains?|peaks?|ridges?|valleys?|deserts?|dunes?|canyons?|wadis?|lakes?|lagoons?|waters?|waves?|reefs?|corals?|views?|lookouts?|viewpoints?|scenery|horizons?|twilight|sunsets?|sunrises?|breezes?|weather|climates?|seasons?|ideas?|plans?|goals?|habits?|routines?|moments?|memories|vibes?|dreams?|mode|style|gardens?|weddings?|traditions?|folklore|promenades?|boulevards?|streets?|roads?|underwater|sous\s+la\s+mer|fountains?|bays?|beaches?(?!\s+(?:resort|hotel)\b)|packages?|deals?|markets?|bazaars?|museums?|handicrafts?|crafts?|souvenirs?|gifts?|shades?|parks?|trails?|paintings?|at\s+dusk|at\s+dawn|back\s+home|without\s+interruption|of\s+(?!sharm\b)(?:the\s+)?\p{L}+)'
                    . '|the\s+' . $qAlias . '\s+(?:behind|beyond|above|below|in\s+the\s+desert|by\s+the\s+desert|near\s+the\s+desert|at\s+sunset|at\s+sunrise|at\s+dusk)|(?:aswan|luxor|cairo|alexandria|hurghada|marsa\s+alam|dahab|nile|europe|canada|alps|vivaldi|concert))\b)/iu',
                    $clauseFolded
                );
                $hotelNounLocal = '(?:\b(?:hotels?|resort(?!\s+(?:town|city|area|village|destination|sundeck|breakfast)s?\b)|resorts|jaz|tui|albergo|unterkunft|alojamiento)\b|отел[ьяеюи]?|гостиниц\w*|резорт\w*|فندق|اوتيل|ريزورت|منتجع|酒店|度假村)';
                $stayPrep = $cand['pat'] === 'four seasons' ? '(?:at|in|into|near|by|of|bei|beim|im|am|au|aux|dans|a|al|allo|nel|nello|presso|en(?:\s+el|\s+la)?|w)' : '(?:at|in|into|near|by|for|of|bei|beim|im|am|au|aux|dans|a|al|allo|nel|nello|presso|en(?:\s+el|\s+la)?|w)';
                $copulaPrep = '(?:' . $romA . 'at|from|bei|beim|im|am|au|aux|al|allo|nel|nello|da|dal|presso|en(?:\s+el|\s+la)?|w)';
                $hasProximateHotelOrStay = (bool) preg_match(
                    '/(?:' . $hotelNounLocal . '(?:\s+[\p{L}\p{N}]+){0,2}\s+(?:the\s+)?' . $qAlias . '|' . $qAlias . '(?:\s+[\p{L}\p{N}]+){0,2}\s+' . $hotelNounLocal
                    . '|' . $qAlias . '\s+(?:redsina|suites?|villas?|rooms?(?:\s+\d+)?|bookings?|booked|reservations?|reserved|guest|guests|pickup|pick\s*up|transfer|shuttle|gate|lobby|reception|nabq|hadaba|naama(?:\s+bay)?|sharks?\s+bay|montazah|soho)\b'
                    . '|\b(?:stay(?:s|ing|ed)?|accommodat\w*|lodg(?:ed|ing)|booked|booking|reserv[\p{L}]*|buchung\w*|gebucht|buchen|prenotat\w*|prenotare|prenotazion\w*|zarezerwow[\p{L}]*|rezerwacj[\p{L}]*|check(?:s|ing|ed)?(?:\s*in|(?=(?:\s+[\p{L}\p{N}]+){0,2}\s+into\b))|guests?|rooms?(?:\s+\d+)?|suites?|villas?|nights?|nuits?|notti|zimmer\w*|chambres?|camer[ae]|habitaci\w*|pobyt\w*|wohnen|(?:u|ue)bernacht\w*|log(?:e|eons|ez|er|ent)|sejourn\w*|resid(?:ons|ez)|alloggi\w*|soggiorn\w*|pernott\w*|dorm(?:o|iamo|ite|ono|ire|iremo|ito|imos|ir)|aloj\w*|qued(?:amos|an|o|ar\w*|ad\w*)|hosped\w*|mieszkam\w*|nocleg\w*|nocuj\w*|zatrzym\w*(?:\s+si[eę])?)(?:\s+[\p{L}\p{N}]+){0,2}\s+' . $stayPrep . '\s+(?:the\s+|der\s+|dem\s+|le\s+|la\s+|hotel\s+|resort\s+)?' . $qAlias
                    . '|\bcheck(?:s|ing|ed)?\s+in\s+to\s+(?:the\s+|hotel\s+|resort\s+)?' . $qAlias
                    . '|\b(?:booked|reserved|booking|reserving|reserve|reserver|reserv[\p{L}]*|prenotat\w*|prenotare|reservad[oa]s?|reservamos|reservar|zarezerwow[\p{L}]*)\s+(?:(?:a\s+(?:room|suite|villa|stay)\s+)?(?:for\s+|' . $stayPrep . '\s+))?(?:the\s+|le\s+|la\s+|il\s+|lo\s+|el\s+|hotel\s+|resort\s+)?' . $qAlias . '(?!\s+(?:packages?|deals?|offers?|tours?|trips?|flights?|ideas?|plans?|tables?|seats?|tickets?|concerts?)\b)'
                    . '|\b(?:(?:im|am|bei|beim|in(?:\s+dem)?)\s+(?:hotel\s+|resort\s+)?' . $qAlias . '|(?:haben|habe|hat|hatten|hab)\s+(?:[\p{L}\p{N}]+\s+){0,3}(?:das\s+|den\s+|im\s+|beim\s+)?(?:hotel\s+|resort\s+)?' . $qAlias . ')(?:\s+[\p{L}\p{N}]+){0,5}\s+\b(?:gebucht|reserviert|(?:u|ue)bernachten|wohnen|eingecheckt)\b'
                    . '|' . $qAlias . '(?:\s+[\p{L}\p{N}]+){0,4}\s+\b(?:stay(?:s|ing|ed)?\s+(?:there|here)|rooms?\s+\d+)\b'
                    . '|\b(?:i\s+am|i\s+m|we\s+are|we\s+re|wir\s+sind|ich\s+bin|ich\s+bleibe|nous\s+sommes|je\s+suis|on\s+est|estoy|jestem)\s+(?:staying\s+)?(?:at|in|from|bei|beim|im|am|au|aux|dans|a|al|allo|nel|nello|da|dal|presso|en(?:\s+el|\s+la)?|w)\s+(?:the\s+)?' . $qAlias
                    . '|\b(?:are|is|sind|sommes|sont|siamo|sono|estamos|estan|jeste[sś]my)\s+(?:(?:currently\s+)?staying\s+(?:at|in|from)|(?:currently\s+)?' . $copulaPrep . ')\s+(?:the\s+)?' . $qAlias
                    . ($cand['pat'] !== 'four seasons' ? '|\b(?:and\s+(?:i|me)|friends?|family|parents?|group|guests?|wife|husband|partner|brother|sister|colleagues?)\s+(?:are|is)\s+(?:currently\s+)?in\s+(?:the\s+)?' . $qAlias : '')
                    . '|(?:(?:остановил\w*|жив[её]м|прожива\w*|отдыха\w*|заселил\w*|находим\w*|номер\w*|брон\w*|забронировал\w*)\s+(?:[\p{L}\p{N}]+\s+){0,2}(?:в|во|у|из)\s+(?:отеле\s+|резорте\s+)?|забронировал\w*\s+(?:номер\s+в\s+)?(?:отель\s+|отеле\s+|резорт\s+)?)' . $qAlias
                    . '|(?:(?:نازلين|ساكنين|مقيم\w*|ننزل|نسكن|حاجزين|حجزنا|حجزت|غرفه)\s+(?:[\p{L}\p{N}]+\s+){0,2}(?:في|ب|من|عند)\s+(?:فندق\s+|منتجع\s+)?|(?:حجزنا|حجزت|حاجزين)\s+(?:غرفه\s+في\s+)?(?:فندق\s+|منتجع\s+)?)' . $qAlias
                    . '|(?:入住|住在|下榻|订了|预订了?|房间)\s*(?:在)?\s*' . $qAlias . ($cand['pat'] === 'belvedere sharm' ? '|\b(?:at|from|bei|im|am|au|al|dal|presso|en\s+el)\s+(?:the\s+)?belvedere\s+sharm\b' : '') . ')/iu',
                    $clauseFolded
                );
                $transportKw = '(?:\b(?:pick\s*up|picked\s*up|picking\s+(?:[\p{L}]+\s+){1,4}up|pick\s+(?:[\p{L}]+\s+){1,4}up|collection|collect(?:\s+(?:from|us|me))?|transfers?|shuttle|minibus|drop(?:\s+(?:us|me))?\s*off|bus|van|driver|abholung|abholen|abgeholt|hol(?:t|en|st)\s+(?:(?:ihr|sie|du|wir|man|der\s+fahrer|euer\s+fahrer)\s+)?(?:uns|mich|euch)|navette|ramassage|transfert|(?:(?:passez|passer|venez|venir|viennent|passe)(?:\s+vous)?\s+)?(?:nous\s+|me\s+)?(?:cherch(?:er|ez|ent|ons)|recuper(?:er|ez|ent|ons))|chercher|recuper(?:er|ez|ent|ons)|pulmino|navetta|passate(?:\s+a\s+prender\w*)?|venite(?:\s+a\s+prender\w*)?|prender(?:ci|mi|vi)|(?:ci|mi|vi)\s+prendete|recogida|recog(?:er\w*|e|en|emos|eis)|recoj\w*|(?:(?:pasan|pasar|vienen|venir|vais|van)\s+a\s+)?buscar(?:nos|me|os)?|(?:nos|me|os)\s+busc(?:a|an|ais|aran)|traslado|pasan(?:\s+por\s+nosotros|\s+a\s+recoger\w*|\s+a\s+buscar\w*)?|odbior\w*|odebrac|odbier\w*)\b|трансфер\w*|забер\w*|забира\w*|забрать|автобус\w*|выезд\w*|توصيل|باص|موعد\s+التحرك|接送|接我们|接我|来接|去接)';
                $deskGateKw  = '(?:\b(?:main\s+gate|hotel\s+gate|security\s+gate|front\s+desk|lobby|reception|concierge|rezeption|haupteingang|portineria|cancello|recepcion|recepcj[\p{L}]*|bram[aye])\b|ресепш\w*|استقبال|ريسبشن|بوابه|大堂|前台|门口)';
                $pickupKw    = '(?:' . $transportKw . '|' . $deskGateKw . ')';
                $pickupPrep = $cand['pat'] === 'four seasons'
                    ? '(?:' . $romA . 'from|at|to|outside|in\s+front\s+of|bei|beim|im|am|aus|vom|vor(?:\s+dem)?|zum|au|aux|du|depuis|devant|al|allo|dal|dallo|nel|nello|presso|en(?:\s+el|\s+la)?|de|del|desde(?:\s+el|\s+la)?|por(?:\s+el|\s+la)?|w|z|ze|spod|przed|do|przy|в|во|из|от|у|возле|перед|في|من|عند|امام|قدام)'
                    : '(?:from|at|to|outside|in\s+front\s+of|(?<!swam\s)(?<!swim\s)(?<!swimming\s)(?<!dives\s)(?<!dived\s)(?<!diving\s)(?<!bathed\s)in|bei|beim|im|am|aus|vom|vor(?:\s+dem)?|zum|au|aux|du|depuis|devant|dans|a|al|allo|dal|dallo|nel|nello|presso|en(?:\s+el|\s+la)?|de|del|desde(?:\s+el|\s+la)?|por(?:\s+el|\s+la)?|w|z|ze|spod|przed|do|przy|в|во|из|от|у|возле|перед|في|من|عند|امام|قدام)';
                $prepAlias  = $pickupPrep . '\s+(?:(?:the|der|dem|il|lo|el|la|le|un|una|hotel|resort|отеле|отеля|резорте|فندق|منتجع)\s+){0,2}' . $qAlias . '\b';
                $topicAlias = '(?:from|at|outside|in\s+front\s+of|bei|beim|im|am|vom|vor(?:\s+dem)?|au|aux|du|depuis|devant|al|allo|dal|dallo|presso|en\s+el|del|desde|z|spod|из|от|من|عند)\s+(?:(?:the|der|dem|il|el|la|le|hotel|resort|отеле|отеля|فندق|منتجع)\s+){0,2}' . $qAlias . '\b';
                $safeWord   = '(?!\b(?:chat\w*|talk\w*|spok\w*|parl\w*|discut\w*|play\w*|music|photo\w*|picture\w*|saw|see|seen|point\w*|hik\w*|climb\w*|liv\w*|jump\w*|lost|differ\w*|camels?|fish|read\w*|watch\w*|listen\w*|bought|buy\w*|trails?|paths?|tracks?|roads?|canyons?|wadis?|falcons?|hawks?|eagles?|birds?|wildlife|animals?|spot(?:s|ted|ting)?|drove|drives|driving|passed|know(?:s|n|ing)?|knew)\b)[\p{L}\p{N}]+';
                $hasPickupTransferCtx = (bool) preg_match('/\bhow\s+far\s+is\s+(?:the\s+)?' . $qAlias . '\b/iu', $clauseFolded)
                    || (bool) preg_match('/(?:' . $transportKw . '(?:\s+' . $safeWord . '){0,6}\s+' . $prepAlias . '|(?:^|\s)' . $prepAlias . '(?:\s+' . $safeWord . '){0,6}\s+' . $pickupKw . '|(?:^|\s)' . $topicAlias . '\s*;\s*(?:' . $safeWord . '\s+){0,6}' . $pickupKw . '|' . $deskGateKw . '(?:\s+' . $safeWord . '){0,2}\s+(?:of\s+(?:the\s+|hotel\s+|resort\s+)?' . $qAlias . '\b|' . $prepAlias . ')|' . $transportKw . '[^;]{0,20}(?:从|在|到)\s*(?:酒店|度假村)?\s*' . $qAlias . '|(?:从|在|到)\s*(?:酒店|度假村)?\s*' . $qAlias . '[^;]{0,20}' . $pickupKw . '|' . $qAlias . '\s*(?:酒店|度假村)?\s*(?:接送|接我们|接我|来接|去接|大堂|前台|门口)|\b(?:pick\s*up|collect|collection|transfers?|shuttle|bus|van|abholung|ramassage|navette|pulmino|recogida|traslado|odbior)\s+(?:(?:time|window|schedule|service|us|me|tomorrow|morning)\s+){0,3}(?:for\s+)?(?:the\s+)?' . $qAlias . '\b|(?:^|;\s*)' . $qAlias . '\s+(?:sharm(?:\s+el\s+sheikh)?\s+)?(?:what\s+time|when|wann|um\s+wieviel|a\s+quelle\s+heure|a\s+che\s+ora|a\s+que\s+hora|o\s+ktorej|во\s+сколько|متي|امتي|موعد|几点)\b)/iu', $clauseFolded)
                    || ((bool) preg_match('/' . $pickupKw . '/iu', $clauseFolded) && (bool) preg_match('/(?:[?.!;:،؟。！：—–]|\s+-+|\s*--)\s*[\(\["\']?\s*(?:(?:' . $romA . 'at|from|bei|beim|im|am|vom|au|aux|du|al|allo|dal|nel|en(?:\s+el|\s+la)?|presso|w|z|в|из|от|من|في|在|从)\s*)?(?:(?:the|der|dem|il|el|la|le|hotel|resort|فندق|منتجع|酒店|度假村)\s*){0,2}' . str_replace('\\ ', '\\s+', preg_quote($cand['pat'], '/')) . '\s*(?:酒店|度假村)?\s*[\)\]"\'.!?؟。！]*$/iu', $text));
                $hasPositiveHotelCtx = !$hasCommonNounOrSimile && ($hasProximateHotelOrStay || $hasPickupTransferCtx);
                if ($cand['pat'] === 'four seasons' && $hasPositiveHotelCtx) {
                    $hasExplicitFsHotelNoun = (bool) preg_match('/(?:' . $hotelNounLocal . '(?:\s+[\p{L}\p{N}]+){0,2}\s+(?:the\s+)?four\s+seasons|four\s+seasons(?:\s+[\p{L}\p{N}]+){0,2}\s+' . $hotelNounLocal . '|\bfour\s+seasons\s+sharm\b)/iu', $clauseFolded);
                    if (!$hasExplicitFsHotelNoun && (preg_match('/\b(?:the\s+four\s+seasons\s+of|four\s+seasons\s+of\s+(?!sharm\b)\p{L}+|all\s+four\s+seasons|on\s+earth|differ(?:s|ed|ent|ing)?\s+from\s+(?:the\s+)?four\s+seasons)\b/iu', $clauseFolded) || (!$hasProximateHotelOrStay && preg_match('/(?:\b(?:the\s+four\s+seasons|weather|climate|spring|summer|autumn|winter|warmest|coldest|breezes?|differ(?:s|ed|ent|ing)?\s+from)\b|四季|季节|春夏秋冬|气候|天气)/iu', $clauseFolded)))) {
                        $hasPositiveHotelCtx = false;
                    }
                }
                $isFourSeasonsVenueEval = ($cand['pat'] === 'four seasons')
                    && !$hasCommonNounOrSimile
                    && (bool) preg_match('/(?:\bis\s+(?:the\s+)?four\s+seasons\s+(?:good|great|nice|far|close|near|nearby|open|in\s+sharm|in\s+sharks?\s+bay|a\s+good|ok|okay|worth|convenient|included|covered)\b|\bfour\s+seasons\s+is\s+(?:good|great|nice|far|close|near|nearby|in\s+sharm|in\s+sharks?\s+bay|our\s+hotel|my\s+hotel|where\s+we|convenient)\b)/iu', $foldedText)
                    && !preg_match('/\b(?:having\s+four\s+seasons|(?:of|all|compare|during|across|throughout|between|in)\s+the\s+four\s+seasons|the\s+four\s+seasons\s+(?:of|are|in\s+egypt|change)|which(?:\s+of)?|all\s+four|best|worst|warmest|coldest|coolest|compare|weather|climate|temperatures?|winter|summer|spring|autumn|corals?|breezes?|desert|countries|wait|long\s+time|rare)\b/iu', $foldedText);
                if (!$isStandaloneHotelReply && !$hasPositiveHotelCtx && !$isFourSeasonsVenueEval) {
                    continue;
                }
            }
            $zKey  = $cand['zone'];
            $zInfo = is_array($zonesMap[$zKey] ?? null) ? $zonesMap[$zKey] : [];
            $win   = (string) ($zInfo['pickup'] ?? '07:30–07:50');
            $zName = (string) ($zInfo['label'][$lang] ?? $zInfo['label']['en'] ?? ($zKey !== '' ? $zKey : 'Sharm El Sheikh'));
            return [
                'hotel'     => $cand['name'],
                'zone_name' => $zName,
                'window'    => $win,
            ];
        }
    }
    return null;
}

function lara_lang_prefix(string $lang): string
{
    return in_array($lang, ['ru', 'it', 'pl', 'de', 'fr', 'ar', 'zh'], true) ? ('/' . $lang) : '';
}

/**
 * Strip quoted email reply history (`> ...`, `On ... wrote:`, `Le ... a écrit :`, `Am ... schrieb:`,
 * `Il giorno ... ha scritto:`, `El ... escribió:`, `Wiadomość napisana przez ...:`, localized Outlook
 * `From:/Von:/De:/Da:/Od:/От:` blocks, Sea College HTML email header banner, and `-- \nLara — ...`
 * signatures) so prior quoted emails never pollute intent, language, or Critical Rule 2 guardrail checks.
 */
function lara_strip_quoted_reply_history(string $text): string
{
    if ($text === '') {
        return '';
    }
    $unquoted = preg_replace('/^\h*>.*$/m', '', $text) ?? $text;
    $splitRe = '/(?:\r?\n|\A)\h*(?:'
        . 'On\s+(?=[^\r\n]{1,220}(?:\d{4}|\d{1,2}:\d{2}|<[^>\r\n]+@|@|\b(?:mon|tue|wed|thu|fri|sat|sun|jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*))(?![^\r\n]{0,200}\b(?:I|we|(?:my|our|his|her|their)\h+\p{L}+)\h+wrote\h*:)[^\r\n]{1,220}(?:\r?\n\h*[^\r\n]{1,180}){0,2}\s+\bwrote\h*:'
        . '|Le\s+(?=[^\r\n]{1,220}(?:\d{4}|\d{1,2}:\d{2}|<[^>\r\n]+@|\b\d{1,2}[\/\.]\d{1,2}))[^\r\n]{1,220}(?:\r?\n\h*[^\r\n]{1,160}){0,2}\s+a\s+[ée]crit\h*:'
        . '|Am\s+(?:\d{1,2}\.|[^\r\n]{0,180}(?:\d{4}|<[^>]+@|@))[^\r\n]{0,180}(?:\r?\n\h*[^\r\n]{0,140})?\s*\bschrieb\b[^:\r\n]{0,160}:'
        . '|Il\s+giorno\s+(?=[^\r\n]{1,220}(?:\d{4}|\d{1,2}:\d{2}|<[^>\r\n]+@|@))[^\r\n]{1,220}(?:\r?\n\h*[^\r\n]{1,160}){0,2}\s+ha\s+scritto\h*:'
        . '|El\s+(?=[^\r\n]{1,220}(?:\d{4}|\d{1,2}:\d{2}|<[^>\r\n]+@|@))[^\r\n]{1,220}(?:\r?\n\h*[^\r\n]{1,160}){0,2}\s+escribi[óo]\h*:'
        . '|Wiadomo[śs][ćc]\s+napisana\s+przez\s+[^\r\n]{1,220}(?:\r?\n\h*[^\r\n]{1,160}){0,2}:'
        . '|Dnia\s+[^\r\n]{2,200}(?:\r?\n\h*[^\r\n]{1,160})?\s+napisa[łl](?:\(a\)|a)?\h*:'
        . '|[^\r\n]{2,180}(?:\d{4}|\d{1,2}:\d{2}|<[^>\r\n]+@)[^\r\n]{0,160}(?:\r?\n\h*<[^>\r\n]+@[^>\r\n]+>)?\s+(?:написал(?:\(а\)|а)?|napisa[łl](?:\(a\)|a)?)\h*:'
        . '|-{2,}\s*(?:Original Message|Urspr[üu]ngliche Nachricht|Forwarded message|Message transf[ée]r[ée]|Message d[\'’]origine|Messaggio originale|Mensaje original|Wiadomo[śs][ćc] oryginalna|Исходное сообщение)\s*-{2,}'
        . '|(?:From|Von|De|Da|Od|От)\h*:\h*[^\r\n]+\r?\n\h*(?:Sent|Date|Gesendet|Datum|Envoy[ée]|Inviato|Data|Enviado|Fecha|Wys[łl]ano|Отправлено|Дата)\h*:\h*[^\r\n]+\r?\n\h*(?:To|Subject|An|Betreff|[ÀA]|Objet|Oggetto|Para|Asunto|Do|Temat|Кому|Тема)\h*:'
        . '|Sea\s+College\s+Dive\s+Club\s*·\s*Sharm\s+El\s+Sheikh\s*\r?\n\h*Official\s+PADI\s+5-Star'
        . '|--\h*\r?\n\h*Lara\s*[—–\-,]'
        . '|Lara\s*[—–\-]\s*(?:Diver(?:\s*&\s*Private\s*Charter)?\s*Concierge|Private\s*Charter(?:\s*\/?\s*Diving)?\s*Concierge|Head\s+of\s+Customer\s+Care|Sea\s+College\s+Dive\s+Club)\b'
        . ')/iu';
    $head = preg_split($splitRe, $unquoted, 2)[0] ?? $unquoted;
    return trim($head);
}

/**
 * Normalize Eastern Arabic (`٠-٩`) and Persian (`۰-۹`) digits to ASCII `0-9`.
 */
function lara_normalize_digits(string $s): string
{
    return strtr($s, [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
    ]);
}

/**
 * Strip internal AI chain-of-thought, bold/italic/plain parenthetical scratchpads, and truncated `<think>` tags.
 */
function lara_strip_ai_scratchpad(string $text): string
{
    $clean = $text;
    $clean = (string) preg_replace('/<\s*think(?:ing)?\b[^>]*>.*?<\s*\/\s*think(?:ing)?\s*>/isu', '', $clean);
    $clean = (string) preg_replace('/<\s*think(?:ing)?\b[^>]*>.*$/isu', '', $clean);
    $clean = (string) preg_replace('/\*{0,2}\(\s*(?:wait\b|hmm+\b|let\s+me\s+(?:check|recalculate|calculate|verify|think|see|double[- ]check)|actually\s*,?\s*let\s+me|self[- ]?check|note\s+to\s+self|internal\s+note|scratchpad)[^)]*\)\*{0,2}/isu', '', $clean);
    $clean = (string) preg_replace('/\*{0,2}\[\s*(?:internal\s+note|scratchpad|note\s+to\s+self|thinking)\s*:[^\]]*(?:\]|$)\*{0,2}/isu', '', $clean);
    return $clean;
}

/**
 * Determine whether an inquiry + reply touches a private boat / yacht charter in the
 * Critical Rule 2 Peak Holiday window (`24 Dec 2026 – 10 Jan 2027` inclusive).
 *
 * @param array<string, mixed> $context
 */
function lara_is_peak_holiday_private_boat_inquiry(string $userMessage, string $replyText = '', array $context = []): bool
{
    $cleanUser = lara_strip_quoted_reply_history($userMessage);
    $cleanSubj = lara_strip_quoted_reply_history((string) ($context['subject'] ?? ''));
    $cleanHist = lara_strip_quoted_reply_history((string) ($context['history_text'] ?? ''));
    $ctxBlob   = trim($cleanUser . "\n" . $cleanSubj . "\n" . $cleanHist);
    $combined  = str_replace(["\u{2019}", "\u{2018}", "\u{02BC}", "\u{2032}", "\u{FF07}"], "'", lara_normalize_digits(mb_strtolower($ctxBlob, 'UTF-8')));
    $replyLow  = str_replace(["\u{2019}", "\u{2018}", "\u{02BC}", "\u{2032}", "\u{FF07}"], "'", lara_normalize_digits(mb_strtolower($replyText, 'UTF-8')));

    $euroBoatNoun = '(?:bateaux?|yachts?|hors-bord|catamarans?|voiliers?|boot(?:e|en|es|s)?|yachten?|schnellboot\w*|schiff\w*|katamaran\w*|barca|barche|motoscaf[oi]|gommon[ei]|catamaran[oi]|[łl][óo]d[źz]\w*|[łl]odz\w*|[łl][óo]dk\w*|jacht\w*|motor[óo]wk\w*|barcos?|yates?|lanchas?|catamar[áa]n\w*|embarcaci[óo]n\w*|veleros?)';
    $euroPrivAdj  = '(?:priv[ée]e?s?|privat(?:e|es|en|er|em|o|a|i)?|privad[oa]s?|prywatn[yaeiąęo]\w*|wy[łl][ąa]czno[śs][ćc]|exclusiv[oaie]s?|esclusiv[oaie])';
    $enBoatNoun   = '(?:boats?|yachts?|charters?|speed\s*-?\s*boats?|ribs?|catamarans?|vessels?|motor\s*-?\s*yachts?)';

    $explicitPrivateRegexGuest = '/(?:'
        . 'private\s*' . $enBoatNoun
        . '|\bprivate\b[^\n.!?]{0,115}\b' . $enBoatNoun . '\b'
        . '|\b' . $enBoatNoun . '\b[^\n.!?]{0,85}\bprivate\b'
        . '|\bprivate\s+(?:half[- ]?day\s+|full[- ]?day\s+)?snorkel\w*\s+(?:trip|tour|excursion)\b'
        . '|\b(?:our\s+own|my\s+own|their\s+own|own|exclusive)\s+(?:[\p{L}\d-]+\s+){0,3}' . $enBoatNoun . '\b'
        . '|\b' . $enBoatNoun . '\s+(?:just\s+|only\s+|exclusively\s+)?for\s+(?:us|our\s+(?:family|group|party|friends)|my\s+(?:family|group))\b'
        . '|\b(?:charter(?:ing)?|rent(?:ing|al)?|hir(?:e|ing))\s+(?:a\s+|an\s+|the\s+|our\s+)?(?:[\p{L}\d-]+\s+){0,3}' . $enBoatNoun . '\b'
        . '|\b(?:book(?:ing)?|reserve|reserving)\s+(?:a\s+|an\s+|the\s+|our\s+)?(?:[\p{L}\d-]+\s+){0,2}(?:speed\s*-?\s*boats?|ribs?)\b'
        . '|\b(?:yacht|boat|catamaran|speed\s*-?\s*boat|rib)\s+charter\b'
        . '|\bprivat(?:boot|yacht|schiff|charter|katamaran|schnellboot)\w*\b'
        . '|\b(?:noleggi(?:are|o)(?:\s+d(?:\'|i\s+))?|affitt(?:are|o)(?:\s+d(?:\'|i\s+))?)\s*(?:un[oa\']?\s+)?(?:[\p{L}-]+\s+){0,2}(?:barca|yacht|motoscafo|gommone|catamarano)\b'
        . '|\b(?:boot|yacht|schnellboot|katamaran|schiff)\w*\s+(?:mieten|chartern)\b|\b(?:mieten|chartern)\s+(?:ein\w*\s+)?(?:boot|yacht|schnellboot|katamaran)\w*\b'
        . '|\b(?:privatiser|louer|affr[èée]ter|(?:location|privatisation|affr[èée]tement)\s+d(?:\'|e\s+)(?:un\s+|une\s+)?)\s*(?:un\s+|une\s+)?(?:[\p{L}-]+\s+){0,2}(?:bateau|yacht|hors-bord|catamaran|voilier)[xs]?\b'
        . '|\b(?:czarter\w*|wynaj(?:em|m\w*|[ąa][ćc])|wypo[żz]ycz\w*)\s+(?:[\p{L}-]+\s+){0,2}(?:[łl][óo]d[źz]\w*|[łl]odz\w*|[łl][óo]dk\w*|jacht\w*|motor[óo]wk\w*|katamaran\w*)\b'
        . '|\b(?:alquil(?:ar|er(?:\s+de)?)|fletar|ch[áa]rter\s+de)\s*(?:un[oa]?\s+)?(?:[\p{L}-]+\s+){0,2}(?:barco|yate|lancha|catamar[áa]n|embarcaci[óo]n|velero)s?\b'
        . '|\b' . $euroPrivAdj . '\b[^\n.!?]{0,95}\b' . $euroBoatNoun . '\b'
        . '|\b' . $euroBoatNoun . '\b[^\n.!?]{0,95}\b' . $euroPrivAdj . '\b'
        . '|(?:частн|индивидуальн|приватн)\w*\s+(?:[\p{L}-]+\s+){0,2}(?:яхт|лодк|катер|катамаран|судн|корабл)\w*|(?:яхт|лодк|катер|катамаран)\w*[^\n.!?]{0,45}(?:частн|индивидуальн|приватн|только\s+для\s+нас)\w*|(?:аренд(?:овать|а)|снят[ьи]|зафрахтовать|чартер)\s+[^\n.!?]{0,45}(?:яхт|лодк|катер|катамаран|omar|oceano)'
        . '|(?:يخت|مركب|لنش|لانش|قارب|كاتاماران)[^\n.!?؟]{0,40}خاص|خاص[^\n.!?؟]{0,40}(?:يخت|مركب|لنش|لانش|قارب|كاتاماران)|(?:إيجار|ايجار|تأجير|استئجار)\s+(?:[\p{L}]+\s+){0,2}(?:يخت|مركب|قارب|لنش|لانش)|(?:حجز\s+)?(?:قارب\s+سريع|لنش(?:\s+سريع)?|لانش(?:\s+سريع)?)'
        . '|(?:私人|包|独享|专属|租|包租)[\p{Han}\s\d]{0,8}(?:游艇|包船|快艇|船|帆船|双体船)|(?:游艇|快艇|帆船)[\p{Han}\s]{0,4}(?:包船|私人|专享)|包船|包游艇|包快艇'
        . ')/iu';

    $mentionsFleetBoatName = (bool) preg_match('/(?:\b(?:omar\s*4|oceano|nizar)\b|عمر\s*4|أمار\s*4|أوشيانو|نيزار|омар\s*4|океано|низар)/iu', $combined);
    $hasExplicitPrivate    = (bool) preg_match($explicitPrivateRegexGuest, $combined);
    $hasSharedOnlyCtx      = (bool) preg_match('/(?:\b(?:shared[- ]*(?:boat|yacht|daily|trip|tour|snorkel\w*)|open\s+water\s+diver|padi\s+course|padi\s+open\s+water|aowd|thistlegorm|divemaster)\b|€\s*55\b|\b55\s*€)/iu', $combined)
        && !preg_match('/\bvs\.?\s+private\b/iu', $combined);

    // Do NOT treat fleet boat names ("do we go on M/Y Omar 4 or M/Y Oceano?") as private charter intent when guest explicitly specifies a shared trip
    $guestAsksPrivate = $hasExplicitPrivate || (!$hasSharedOnlyCtx && $mentionsFleetBoatName);

    if ($hasSharedOnlyCtx && !$guestAsksPrivate) {
        return false;
    }

    // Do NOT trigger merely because $replyText mentions shared daily fleet names ("shared daily yacht such as M/Y Omar 4 or M/Y Oceano"):
    // check $replyLow ONLY if it explicitly quotes an unauthorized private charter boat or off-peak private charter price.
    $replyQuotesUnauthorizedPrivate = $replyLow !== '' && (bool) preg_match(
        '/(?:\bprivate\s+(?:boat|yacht|charter)[^\n]{0,110}(?:\b(?:omar\s*4|oceano|speed\s*-?\s*boat)\b|(?:€|\beur\b|\beuros?\b|يورو|евро\b|欧元|歐元)\s*(?:550|650|900|1[.,]?100|75|150|225)(?:[.,]\d{1,2})?(?![.,]?\d)|(?<!\d|\d[.,])(?:550|650|900|1[.,]?100|75|150|225)(?:[.,]\d{1,2})?(?![.,]?\d)\s*(?:€|\beur\b|\beuros?\b|يورو|евро\b|欧元|歐元))|\b(?:omar\s*4|oceano)\b[^\n]{0,90}(?:\bprivate\s+(?:boat|yacht|charter)\b|(?:€|\beur\b|\beuros?\b|يورو|евро\b|欧元|歐元)\s*(?:550|650)(?:[.,]\d{1,2})?(?![.,]?\d)|(?<!\d|\d[.,])(?:550|650)(?:[.,]\d{1,2})?(?![.,]?\d)\s*(?:€|\beur\b|\beuros?\b|يورو|евро\b|欧元|歐元)))/iu',
        $replyLow
    );

    if (!$guestAsksPrivate && !$replyQuotesUnauthorizedPrivate) {
        return false;
    }

    // Phase 1: Evaluate unquoted guest context ($combined) first.
    // - If $combined overlaps 24 Dec 2026 – 10 Jan 2027 (or contains an un-overridden peak holiday keyword), enforce Rule 2.
    // - If $combined ALREADY contains explicit calendar date token(s) and none overlap the peak window, the guest's
    //   explicit off-peak date is authoritative — never let policy disclaimers or holiday words in $replyLow clobber it.
    $combinedHasDates = false;
    if (lara_has_peak_holiday_date_overlap($combined, true, $combinedHasDates)) {
        return true;
    }
    if ($combinedHasDates) {
        return false;
    }

    // Phase 2: Dateless guest context — inspect $replyLow independently ONLY when it quotes an unauthorized
    // private boat or off-peak private charter price (including non-English dateless quotes).
    $replyHasBadPrivateQuote = $replyQuotesUnauthorizedPrivate || ($guestAsksPrivate && $replyLow !== '' && (bool) preg_match(
        '/(?:\b(?:omar\s*4|oceano|speed\s*-?\s*boats?|ribs?|hors-bord|schnellboot\w*|motoscaf[oi]|gommon[ei]|lanchas?|motor[óo]wk\w*)\b|(?:€|\beur\b|\beuros?\b|يورو|евро\b|欧元|歐元)\s*(?:550|650|900|1[.,]?100|150|225)(?:[.,]\d{1,2})?(?![.,]?\d)|(?<!\d|\d[.,])(?:550|650|900|1[.,]?100|150|225)(?:[.,]\d{1,2})?(?![.,]?\d)\s*(?:€|\beur\b|\beuros?\b|يورو|евро\b|欧元|歐元))/iu',
        $replyLow
    ));
    if (!$replyHasBadPrivateQuote) {
        return false;
    }

    // Strip all 9-language / dotted / ordinal / prepositional / numeric DMY & MDY / ISO / CJK / split-pair
    // "24 Dec – 10 Jan" policy-window disclaimers and evaluate $replyForDate strictly for affirmative calendar dates ($allowHolidayKeywords = false).
    $pwDecStem = '(?:dec(?:ember)?|dez(?:ember)?|d[ée]c(?:embre)?|dic(?:embre|iembre)?|gru(?:d(?:nia|zie[ńn]|niu|niem)?)?|декабр[ьяеюём]?|дек|ديسمبر|كانون\s+الأول)(?!\p{L})';
    $pwJanStem = '(?:jan(?:uary|uar|vier|v)?|j[äa]n(?:ner)?|gen(?:naio)?|ene(?:ro)?|sty(?:cz(?:nia|e[ńn]|niu|niem)?)?|январ[ьяеюём]?|янв|يناير|كانون\s+الثاني)(?!\p{L})';
    $pwOrd     = '(?:(?:th|st|nd|rd|er|e|ère|ere|ème|eme|-?го|-?е)\b|\.[ºª°]?|\s*[ºª°])?';
    $pwPrep    = '(?:(?:\s+(?:of|de|di|del|من)|\s*d\')\s*|[-\/\s]*)';
    $pwMfSep   = '(?:\.\s*|[-\/\s]+)(?:the\s+)?';
    $pwYr26    = '(?:(?:[,\s]+|[-\/])(?:de\s+)?(?:20)?26(?!\d)(?:\s*(?:г\.?|года\b))?)?';
    $pwYr27    = '(?:(?:[,\s]+|[-\/])(?:de\s+)?(?:20)?27(?!\d)(?:\s*(?:г\.?|года\b))?)?';
    $pwConn    = '(?:(?:\s*\([^)\n]{0,40}\))?\s*(?:\.\.|[–—\-~～]|&|\b(?:to|until|till|through|thru|bis(?:\s+zum|\s+den)?|au|jusqu\'?\s*(?:au|[àa])|al(?:l\')?|fino\s+al(?:l\')?|hasta(?:\s+el)?|a|do|and|et|und|e|y|i)\b|по|до|и|至|到|和|与|و?(?:إلى|الى|حتى|حتي|لغاية)|و)\s*(?:(?:the|le|den|dem|zum|il|el|al|del)\s+)?)';
    $policyWindowRe = '/(?:'
        . '(?:2026\s*年\s*)?12\s*月\s*24\s*[日号]?\s*(?:至|到|和|与|\.\.|[–—\-~～])\s*(?:2027\s*年\s*)?0?1\s*月\s*10\s*[日号]?'
        . '|(?:2026\s*年\s*)?12\s*月\s*24\s*[–—\-~～]\s*31\s*[日号]?\s*(?:[、,，和与及]|\band\b)\s*(?:2027\s*年\s*)?0?1\s*月\s*0?1\s*[–—\-~～]\s*10\s*[日号]?'
        . '|(?<!\d)24' . $pwOrd . $pwPrep . $pwDecStem . '\.?' . $pwYr26 . $pwConn . '10' . $pwOrd . $pwPrep . $pwJanStem . '\.?' . $pwYr27
        . '|(?<![\p{L}\p{N}])' . $pwDecStem . $pwMfSep . '24' . $pwOrd . $pwYr26 . $pwConn . $pwJanStem . $pwMfSep . '10' . $pwOrd . $pwYr27
        . '|(?<!\d)2026[-\/.]12[-\/.]24' . $pwConn . '2027[-\/.]0?1[-\/.]10(?!\d)'
        . '|(?<!\d)24([\/.\-])12(?:\1(?:20)?26(?!\d)|\.(?!\d))?' . $pwConn . '10([\/.\-])0?1(?:\2(?:20)?27(?!\d)|\.(?!\d))?(?![\/.\-]?\d)'
        . '|(?<!\d)12([\/.\-])24(?:\3(?:20)?26(?!\d))?' . $pwConn . '0?1([\/.\-])10(?:\4(?:20)?27(?!\d))?(?![\/.\-]?\d)'
        . '|(?<![\p{L}\p{N}])' . $pwDecStem . $pwMfSep . '24' . $pwOrd . '\s*[–—\-~]\s*31' . $pwOrd . $pwYr26 . '\s*(?:,|\/|&|\b(?:and|or|und|et|y|e)\b)\s*' . $pwJanStem . $pwMfSep . '0?1' . $pwOrd . '\s*[–—\-~]\s*10' . $pwOrd . $pwYr27
        . '|(?<!\d)24' . $pwOrd . '\s*[–—\-~]\s*31' . $pwOrd . $pwPrep . $pwDecStem . '\.?' . $pwYr26 . '\s*(?:,|\/|&|\b(?:and|or|und|et|y|e)\b)\s*0?1' . $pwOrd . '\s*[–—\-~]\s*10' . $pwOrd . $pwPrep . $pwJanStem . '\.?' . $pwYr27
        . ')/iu';
    $replyForDate = (string) preg_replace($policyWindowRe, ' ', $replyLow);

    return lara_has_peak_holiday_date_overlap($replyForDate, false);
}

/**
 * Unified format-agnostic date-token & interval overlap parser for the Critical Rule 2
 * Peak Holiday window (`24 Dec 2026 – 10 Jan 2027` inclusive, i.e. `20261224..20270110`).
 *
 * Extracts non-overlapping date tokens `[start, end, year, month, day, year_explicit]` across:
 *   1. Explicit holiday keywords across all 9 languages
 *   2. ISO `YYYY[-/.]MM[-/.]DD` (masked first so `DD/MM` never re-matches inside ISO tokens)
 *   3. CJK `(YYYY年)?MM月DD日` (single dates & intra-month `MM月DD日至DD日` ranges)
 *   4. Natural month-first & day-first dates across all 9 languages (incl. shared-month ranges
 *      like `"December 20th to 28th"` and `"du 8 au 14 janvier 2027"`)
 *   5. European numeric `DD[-/.]MM([-/.](YYYY|YY))?` and unambiguous US `MM[/-](13..31)[/-]YYYY`
 * Then checks both single-date membership (`20261224 <= ymd <= 20270110`) and format-agnostic
 * range overlap (`lo <= 20270110 && hi >= 20261224` with span `0..180` days) across ANY pair
 * of consecutive range-connected tokens (including mixed ISO + natural and `DD/MM/YYYY - DD/MM/YYYY`).
 */
function lara_has_peak_holiday_date_overlap(string $rawDateBlob, bool $allowHolidayKeywords = true, ?bool &$hasCalendarDates = null): bool
{
    $blob = lara_normalize_digits(mb_strtolower($rawDateBlob, 'UTF-8'));
    $blob = str_replace(["\u{2019}", "\u{2018}", "\u{02BC}", "\u{2032}", "\u{FF07}"], "'", $blob);
    $blob = (string) preg_replace('/https?:\/\/\S+/iu', ' | ', $blob);

    // 1) Explicit 9-language holiday keywords (evaluated AFTER explicit calendar $tokens extraction so polite
    //    seasonal salutations like "Happy New Year! ... on 15 February 2027" never override explicit off-peak dates)
    $holidayKeywordRe = '/(?:\bchristmas\b|\bxmas\b|\bnew\s+year(?:\'?s)?\b|\bnye\b|\bny2027\b|\bboxing\s+day\b|\b(?:late|end\s+of)\s+dec(?:ember)?\b|\b(?:early|beginning\s+of|start\s+of)\s+jan(?:uary)?\b|\bcapodanno\b|\bnatale\b|\bsan\s+silvestro\b|\bvigilia\s+di\s+natale\b|\bfine\s+dicembre\b|\binizio\s+gennaio\b|\bneujahr\w*\b|\bweihnacht\w*\b|\bsilvester\w*\b|\bheiligabend\b|\bende\s+dezember\b|\banfang\s+januar\b|\bnowy\s+rok\b|\bnowego\s+roku\b|\bnowym\s+roku\b|\bnoworoczn\w*\b|\bbo[żz]\w+\s+narodzeni\w*\b|\bwigili\w*\b|\bsylwest\w*\b|\bkoniec\s+grudnia\b|\bpocz[ąa]t(?:ek|ku)\s+stycznia\b|\bnouvel\s+an\b|\bno[eë]l\b|\br[ée]veillon\b|\bjour\s+de\s+l\'an\b|\bfin\s+d[ée]cembre\b|\bd[ée]but\s+janvier\b|\bnavidad\w*\b|\ba[ñn]o\s+nuevo\b|\bnochevieja\b|\bnochebuena\b|\bfin\s+de\s+a[ñn]o\b|\bfinales\s+de\s+diciembre\b|\bprincipios\s+de\s+enero\b|новый\s+год|нового\s+года|новым\s+годом|новогод\w*|рождеств\w*|конц[еа]\s+декабря|начал[еа]\s+января|ر[أا]س\s*السنة|الكريسماس|عيد\s*الميلاد|(?:نهاية|أواخر|اواخر)\s+ديسمبر|(?:بداية|أوائل|اوائل)\s+يناير|圣诞|新年|元旦|跨年|(?:12|十二)月(?:底|末|下旬)|(?:1|一)月(?:初|上旬))/iu';
    $greetingSalutationRe = '/(?:\b(?:happy|merry|wishing\s+you(?:\s+a)?|frohes?|gutes|bonne|joyeux|feliz|pr[óo]spero|buon|felice|szcz[ęe][śs]liwego|weso[łl]ych)\s+(?:new\s+year(?:\'?s)?|christmas|xmas|holidays?|neues\s+jahr|neujahr|weihnachten|ann[ée]e|no[eë]l|f[êe]tes|a[ñn]o(?:\s+nuevo)?|navidad|anno(?:\s+nuovo)?|natale|capodanno|nowego\s+roku|[śs]wi[ąa]t(?:\s+bo[żz]ego\s+narodzenia)?)(?:\s+202[67])?(?!\s+(?:eve|day|trip|charter|cruise|booking|party)\b)|(?:с\s+наступающим\s+|с\s+)(?:новым\s+годом|рождеством)(?:\s+202[67])?|(?:202[67]\s*)?(?:新年快乐|元旦快乐|圣诞快乐)|كل\s+عام\s+و[أا]نتم\s+بخير|سنة\s+سعيدة|عام\s+سعيد)/iu';

    $monthPatterns = [
        1  => 'january|januar|janvier|gennaio|enero|stycznia|stycze[ńn]|styczniu|j[äa]nner|январ[ьяеюём]?|يناير|كانون\s+الثاني|janv|jan|gen|ene|sty|янв',
        2  => 'february|februar|f[ée]vrier|febbraio|febrero|lutego|lutym|luty|феврал[ьяеюём]?|فبراير|شباط|f[ée]vr|f[ée]v|febr|feb|фев',
        3  => 'march|m[äa]rz|mars|marzo|marca|marzec|marcu|март[аеу]?|مارس|آذار|اذار|m[äa]r|mar|мар',
        4  => 'april|avril|aprile|abril|kwietnia|kwiecie[ńn]|kwietniu|апрел[ьяеюём]?|أبريل|ابريل|إبريل|نيسان|apr|avr|abr|kwi|апр',
        5  => 'may|mai|maggio|mayo|maja|maju|ма[йяею]|مايو|أيار|ايار',
        6  => 'june|juni|juin|giugno|junio|czerwca|czerwiec|czerwcu|июн[ьяеюём]?|يونيو|حزيران|jun|giu|cze|июн',
        7  => 'july|juli|juillet|luglio|julio|lipca|lipiec|lipcu|июл[ьяеюём]?|يوليو|تموز|juil|jul|lug|lip|июл',
        8  => 'august|ao[ûu]t|agosto|sierpnia|sierpie[ńn]|sierpniu|август[аеу]?|أغسطس|اغسطس|آب|aug|ago|sie|авг',
        9  => 'september|septembre|settembre|septiembre|setiembre|wrze[śs]nia|wrzesie[ńn]|wrze[śs]niu|сентябр[ьяеюём]?|سبتمبر|أيلول|ايلول|sept|sep|set|wrz|сен',
        10 => 'october|oktober|octobre|ottobre|octubre|pa[źz]dziernika|pa[źz]dzierniku|pa[źz]dziernik|октябр[ьяеюём]?|أكتوبر|اكتوبر|تشرين\s+الأول|oct|okt|ott|pa[źz]|окт',
        11 => 'november|novembre|noviembre|listopada|listopadzie|listopad|ноябр[ьяеюём]?|نوفمبر|تشرين\s+الثاني|nov|lis|ноя',
        12 => 'december|dezember|d[ée]cembre|dicembre|diciembre|grudnia|grudzie[ńn]|grudniu|декабр[ьяеюём]?|ديسمبر|كانون\s+الأول|d[ée]c|dec|dez|dic|gru|дек',
    ];
    $allMonthsRe = implode('|', $monthPatterns);

    $resolveMonth = static function (string $mStr) use ($monthPatterns): int {
        $mTrim = trim($mStr, " \t\n\r\0\x0B.");
        foreach ($monthPatterns as $num => $pat) {
            if (preg_match('/^(?:' . $pat . ')$/iu', $mTrim)) {
                return $num;
            }
        }
        return 0;
    };

    $inferSeasonYear = static function (int $month): int {
        return ($month >= 11) ? 2026 : 2027;
    };

    $parseYear = static function (string $raw, int $month) use ($inferSeasonYear): array {
        if (preg_match('/(19\d{2}|20\d{2}|\b\d{2}\b)/', $raw, $ym)) {
            $yi = (int) $ym[1];
            if ($yi < 100) {
                $yi += 2000;
            }
            return [$yi, true];
        }
        return [$inferSeasonYear($month), false];
    };

    $hasRangePreBefore = static function (int $offset) use ($blob): bool {
        $preStart = max(0, $offset - 65);
        $prefix = substr($blob, $preStart, $offset - $preStart);
        while ($prefix !== '' && (ord($prefix[0]) & 0xC0) === 0x80) {
            $prefix = substr($prefix, 1);
        }
        return (bool) preg_match(
            '/(?:(?:\b(?:between|entre|zwischen|tra|fra|mi[ęe]dzy)\b|(?:^|\s)(?:بين|между))\s+[^.!?;\n]{0,35}$|\b(?:from|du|vom|dal|od)\s+(?:the\s+|le\s+|den\s+|dem\s+|il\s+|el\s+)?$)/iu',
            $prefix
        );
    };

    /** @var array<int, array{0:int,1:int}> $occupied */
    $occupied = [];
    $isOccupied = static function (int $s, int $e) use (&$occupied): bool {
        foreach ($occupied as $span) {
            if ($s < $span[1] && $e > $span[0]) {
                return true;
            }
        }
        return false;
    };

    /** @var array<int, array{start:int,end:int,year:int,month:int,day:int,year_explicit:bool,linked_next:bool,is_eu_dmy?:bool,is_us_mdy?:bool,ambig_numeric?:bool,raw_a?:int,raw_b?:int,ymd?:int}> $tokens */
    $tokens = [];

    // 2) ISO `YYYY[-/.]MM[-/.]DD` (claimed first so `DD/MM` never re-matches inside ISO tokens)
    if (preg_match_all('/(?<![\d\/.\-]|\d:)(19\d{2}|20\d{2})[-\/.](0?[1-9]|1[0-2])[-\/.](0?[1-9]|[12]\d|3[01])(?![-\/.:]?\d)/u', $blob, $isoMatches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
        foreach ($isoMatches as $m) {
            $s = (int) $m[0][1];
            $e = $s + strlen($m[0][0]);
            $yr = (int) $m[1][0];
            $mo = (int) $m[2][0];
            $dy = (int) $m[3][0];
            if (!$isOccupied($s, $e) && checkdate($mo, $dy, $yr)) {
                $occupied[] = [$s, $e];
                $tokens[] = ['start' => $s, 'end' => $e, 'year' => $yr, 'month' => $mo, 'day' => $dy, 'year_explicit' => true, 'linked_next' => false];
            }
        }
    }

    // 3) CJK shared-month ranges (`(YYYY年)?MM月DD日至DD日`) and single dates (`(YYYY年)?MM月DD日`)
    if (preg_match_all('/(?:(20\d{2})\s*年\s*)?(1[0-2]|0?[1-9])\s*月\s*(0?[1-9]|[12]\d|3[01])(?!\d)\s*[日号]?\s*([-–—~～至到])\s*(0?[1-9]|[12]\d|3[01])(?!\d)\s*[日号]?(?!\s*[月年])/u', $blob, $cjkRng, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
        foreach ($cjkRng as $m) {
            $s = (int) $m[0][1];
            $e = $s + strlen($m[0][0]);
            $mo = (int) $m[2][0];
            $d1 = (int) $m[3][0];
            $d2 = (int) $m[5][0];
            [$yr, $yExp] = $parseYear((string) ($m[1][0] ?? ''), $mo);
            if (!$isOccupied($s, $e) && checkdate($mo, $d1, $yr) && checkdate($mo, $d2, $yr)) {
                $mid = (int) $m[4][1];
                $occupied[] = [$s, $e];
                $tokens[] = ['start' => $s, 'end' => $mid, 'year' => $yr, 'month' => $mo, 'day' => $d1, 'year_explicit' => $yExp, 'linked_next' => true];
                $tokens[] = ['start' => $mid, 'end' => $e, 'year' => $yr, 'month' => $mo, 'day' => $d2, 'year_explicit' => $yExp, 'linked_next' => false];
            }
        }
    }
    if (preg_match_all('/(?:(20\d{2})\s*年\s*)?(1[0-2]|0?[1-9])\s*月\s*(0?[1-9]|[12]\d|3[01])(?!\d)\s*[日号]?/u', $blob, $cjkSingle, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
        foreach ($cjkSingle as $m) {
            $s = (int) $m[0][1];
            $e = $s + strlen($m[0][0]);
            $mo = (int) $m[2][0];
            $dy = (int) $m[3][0];
            [$yr, $yExp] = $parseYear((string) ($m[1][0] ?? ''), $mo);
            if (!$isOccupied($s, $e) && checkdate($mo, $dy, $yr)) {
                $occupied[] = [$s, $e];
                $tokens[] = ['start' => $s, 'end' => $e, 'year' => $yr, 'month' => $mo, 'day' => $dy, 'year_explicit' => $yExp, 'linked_next' => false];
            }
        }
    }

    // 4) Natural month-name dates across all 9 languages (shared-month ranges first, then standalone month-first & day-first)
    $ordOpt        = '(?:(?:ère|ere|ème|eme|nde|st|nd|rd|th|er|e|-?го|-?е|-?й|-?я)\b|\s*(?:\.[ºª°]?|°|º|ª))?';
    $prepOpt       = '(?:\s+(?:of|de|di|del|من)|\s*d\')?';
    $artOpt        = '(?:(?:the|le|den|dem|il|el|al)\s+)?';
    $notNextMonGuard = '(?!' . $ordOpt . '(?:' . $prepOpt . '\s+|[-\/.])(?:' . $allMonthsRe . ')\b)';
    $yearTailNamed = '(?:(?:(?:[\s,]+|[-\/.]|\s+de(?:l)?\s+)(?P<yr>19\d{2}|20\d{2})|(?:[-\/.]|\s+\')(?P<yr2>\d{2})' . $notNextMonGuard . ')\b(?![-\/.:]\d)(?:\s*(?:г\.?|года\b))?)?';
    $yearTailAnon  = '(?:(?:(?:[\s,]+|[-\/.]|\s+de(?:l)?\s+)(?:19\d{2}|20\d{2})|(?:[-\/.]|\s+\')\d{2}' . $notNextMonGuard . ')\b(?![-\/.:]\d)(?:\s*(?:г\.?|года\b))?)?';
    $sharedConnRe  = '(?:to|through|thru|until|till|au|jusqu\'?\s*(?:au|[àa])|bis(?:\s+zum|\s+den)?|fino\s+al(?:l\')?|al(?:l\')?|hasta(?:\s+el)?|a|do|по|до|و?(?:إلى|الى|لغاية|حتى|حتي)(?:\s+يوم)?|[-–—~～至到]|and|et|und|e|y|i|и|و)';
    $andConnCheck  = '/^(?:and|et|und|e|y|i|и|و)$/iu';

    // 4a. Month-first shared-month range: "Month D1 to D2[, YYYY]" / "Month D1-D2"
    $mfSharedRe = '/\b(?P<mon>' . $allMonthsRe . ')\b(?:\.?\s+' . $artOpt . '|[-\/.])(?P<d1>0?[1-9]|[12]\d|3[01])(?!\d)(?![\/.:]\d|-\d{1,2}[-\/.]\d)' . $ordOpt
        . '(?P<y1>' . $yearTailAnon . ')\s*(?P<conn>' . $sharedConnRe . ')\s*' . $artOpt
        . '(?P<d2>0?[1-9]|[12]\d|3[01])(?!\d)(?![-\/.:]\d)' . $ordOpt . '(?P<y2>' . $yearTailAnon . ')'
        . '(?!\s*[-\/.]\s*\d)(?!' . $ordOpt . '(?:' . $prepOpt . '\s+|[-\/.])(?:' . $allMonthsRe . ')\b)/iu';
    if (preg_match_all($mfSharedRe, $blob, $mfRng, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
        foreach ($mfRng as $m) {
            $s = (int) $m[0][1];
            $e = $s + strlen($m[0][0]);
            if ($isOccupied($s, $e)) {
                continue;
            }
            $mo = $resolveMonth($m['mon'][0]);
            if ($mo < 1) {
                continue;
            }
            $d1 = (int) $m['d1'][0];
            $d2 = (int) $m['d2'][0];
            $yRaw = trim(($m['y2'][0] ?? '') !== '' ? (string) $m['y2'][0] : (string) ($m['y1'][0] ?? ''));
            [$yr, $yExp] = $parseYear($yRaw, $mo);
            if (!checkdate($mo, $d1, $yr) || !checkdate($mo, $d2, $yr)) {
                continue;
            }
            $connTxt = trim((string) $m['conn'][0]);
            $linked = !preg_match($andConnCheck, $connTxt) || $hasRangePreBefore($s);
            $mid = (int) $m['conn'][1];
            $occupied[] = [$s, $e];
            $tokens[] = ['start' => $s, 'end' => $mid, 'year' => $yr, 'month' => $mo, 'day' => $d1, 'year_explicit' => $yExp, 'linked_next' => $linked];
            $tokens[] = ['start' => $mid, 'end' => $e, 'year' => $yr, 'month' => $mo, 'day' => $d2, 'year_explicit' => $yExp, 'linked_next' => false];
        }
    }

    // 4b. Day-first shared-month range: "du D1 au D2 Month YYYY" / "vom D1. bis D2. Month" / "D1 to D2 Month" / "D1-D2 Month YYYY"
    //     Skip if D1 is immediately preceded by a month token (hybrid "Month D1 to D2 Month YYYY"), letting 4c + 4d pair them.
    $dfSharedRe = '/(?<![\d\/.\-]|\d:)\b(?P<d1>0?[1-9]|[12]\d|3[01])(?!\d)(?![\/.:]\d|-\d{1,2}[-\/.]\d)' . $ordOpt
        . '\s*(?P<conn>' . $sharedConnRe . ')\s*' . $artOpt
        . '(?P<d2>0?[1-9]|[12]\d|3[01])(?!\d)(?![-\/.:]\d)' . $ordOpt
        . '(?:' . $prepOpt . '\s+|[-\/.])(?P<mon>' . $allMonthsRe . ')\b\.?' . $yearTailNamed . '/iu';
    if (preg_match_all($dfSharedRe, $blob, $dfRng, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
        foreach ($dfRng as $m) {
            $s = (int) $m[0][1];
            $e = $s + strlen($m[0][0]);
            if ($isOccupied($s, $e)) {
                continue;
            }
            $preStart = max(0, $s - 48);
            $preSlice = substr($blob, $preStart, $s - $preStart);
            while ($preSlice !== '' && (ord($preSlice[0]) & 0xC0) === 0x80) {
                $preSlice = substr($preSlice, 1);
            }
            if (preg_match('/(?<![\p{L}\p{N}])(?:' . $allMonthsRe . ')(?:\.?\s+' . $artOpt . '|[-\/.])$/iu', $preSlice)) {
                continue;
            }
            $mo = $resolveMonth($m['mon'][0]);
            if ($mo < 1) {
                continue;
            }
            $d1 = (int) $m['d1'][0];
            $d2 = (int) $m['d2'][0];
            $yrRaw = ($m['yr'][0] ?? '') !== '' ? (string) $m['yr'][0] : (string) ($m['yr2'][0] ?? '');
            [$yr, $yExp] = $parseYear($yrRaw, $mo);
            if (!checkdate($mo, $d1, $yr) || !checkdate($mo, $d2, $yr)) {
                continue;
            }
            $connTxt = trim((string) $m['conn'][0]);
            $linked = !preg_match($andConnCheck, $connTxt) || $hasRangePreBefore($s);
            $mid = (int) $m['conn'][1];
            $occupied[] = [$s, $e];
            $tokens[] = ['start' => $s, 'end' => $mid, 'year' => $yr, 'month' => $mo, 'day' => $d1, 'year_explicit' => $yExp, 'linked_next' => $linked];
            $tokens[] = ['start' => $mid, 'end' => $e, 'year' => $yr, 'month' => $mo, 'day' => $d2, 'year_explicit' => $yExp, 'linked_next' => false];
        }
    }

    // 4c. Standalone Day-first natural date (incl. hyphenated/slashed/dotted DD-Mon-YYYY, DD-Mon-YY, D° Month YYYY).
    //     Skip yearless `D1-Mon2` when D1 is immediately preceded by an unoccupied Month1 (`Dec 28-Jan 3`, `Nov 28-Dec 5`),
    //     and allow `<Month> <D1>-<D2> <Mon2>` (`Dec 28-3 Jan`) while keeping `28-Dec-2026`, `20 Dec-05 Jan`, and `23-12-2026` intact.
    $dfSingleRe = '/(?<![\d\/.]|\d:)\b(?P<d>0?[1-9]|[12]\d|3[01])(?!\d)(?![-\/.:]\d)' . $ordOpt . '(?P<dsep>' . $prepOpt . '\s+|[-\/.])(?P<mon>' . $allMonthsRe . ')\b\.?' . $yearTailNamed . '/iu';
    if (preg_match_all($dfSingleRe, $blob, $dfSingle, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
        foreach ($dfSingle as $m) {
            $s = (int) $m[0][1];
            $e = $s + strlen($m[0][0]);
            if ($isOccupied($s, $e)) {
                continue;
            }
            $preStart = max(0, $s - 48);
            $preSlice = substr($blob, $preStart, $s - $preStart);
            while ($preSlice !== '' && (ord($preSlice[0]) & 0xC0) === 0x80) {
                $preSlice = substr($preSlice, 1);
            }
            if (preg_match('/\d-$/', $preSlice)
                && !preg_match('/(?<![\p{L}\p{N}])(?:' . $allMonthsRe . ')(?:\.?\s+' . $artOpt . '|[-\/.])(?:0?[1-9]|[12]\d|3[01])' . $ordOpt . '-$/iu', $preSlice)) {
                continue;
            }
            $yrRaw = ($m['yr'][0] ?? '') !== '' ? (string) $m['yr'][0] : (string) ($m['yr2'][0] ?? '');
            $dsep  = (string) ($m['dsep'][0] ?? '');
            if ($yrRaw === '' && preg_match('/^[-\/.]$/', $dsep)) {
                if (preg_match('/(?<![\p{L}\p{N}])(?:' . $allMonthsRe . ')\.?\s+' . $artOpt . '$/iu', $preSlice, $pm, PREG_OFFSET_CAPTURE)) {
                    $pmAbsStart = ($s - strlen($preSlice)) + (int) $pm[0][1];
                    if (!$isOccupied($pmAbsStart, $s)) {
                        continue;
                    }
                }
            }
            $mo = $resolveMonth($m['mon'][0]);
            $dy = (int) $m['d'][0];
            if ($mo < 1) {
                continue;
            }
            [$yr, $yExp] = $parseYear($yrRaw, $mo);
            if (checkdate($mo, $dy, $yr)) {
                $occupied[] = [$s, $e];
                $tokens[] = ['start' => $s, 'end' => $e, 'year' => $yr, 'month' => $mo, 'day' => $dy, 'year_explicit' => $yExp, 'linked_next' => false];
            }
        }
    }

    // 4d. Standalone Month-first natural date (delimiter-paired Mon-DD-YYYY / Mon/DD/YY first, then Month DDth[, YYYY])
    $mfDelimRe = '/\b(?P<mon>' . $allMonthsRe . ')\b(?P<msep>[-\/.])(?P<d>0?[1-9]|[12]\d|3[01])(?!\d)' . $ordOpt . '(?P=msep)(?P<yr>19\d{2}|20\d{2}|\d{2})\b(?![-\/.:]\d)/iu';
    if (preg_match_all($mfDelimRe, $blob, $mfDelim, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
        foreach ($mfDelim as $m) {
            $s = (int) $m[0][1];
            $e = $s + strlen($m[0][0]);
            if ($isOccupied($s, $e)) {
                continue;
            }
            $mo = $resolveMonth($m['mon'][0]);
            $dy = (int) $m['d'][0];
            if ($mo < 1) {
                continue;
            }
            [$yr, $yExp] = $parseYear((string) $m['yr'][0], $mo);
            if (checkdate($mo, $dy, $yr)) {
                $occupied[] = [$s, $e];
                $tokens[] = ['start' => $s, 'end' => $e, 'year' => $yr, 'month' => $mo, 'day' => $dy, 'year_explicit' => $yExp, 'linked_next' => false];
            }
        }
    }
    $mfSingleRe = '/\b(?P<mon>' . $allMonthsRe . ')\b\.?\s+' . $artOpt . '(?P<d>0?[1-9]|[12]\d|3[01])(?!\d)(?![\/.:]\d|-(?!(?:0?[1-9]|[12]\d|3[01])(?!\d)' . $ordOpt . '(?:' . $prepOpt . '\s+|[-\/.])(?:' . $allMonthsRe . ')\b)\d)' . $ordOpt . $yearTailNamed . '/iu';
    if (preg_match_all($mfSingleRe, $blob, $mfSingle, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
        foreach ($mfSingle as $m) {
            $s = (int) $m[0][1];
            $e = $s + strlen($m[0][0]);
            if ($isOccupied($s, $e)) {
                continue;
            }
            $mo = $resolveMonth($m['mon'][0]);
            $dy = (int) $m['d'][0];
            if ($mo < 1) {
                continue;
            }
            $yrRaw = ($m['yr'][0] ?? '') !== '' ? (string) $m['yr'][0] : (string) ($m['yr2'][0] ?? '');
            [$yr, $yExp] = $parseYear($yrRaw, $mo);
            if (checkdate($mo, $dy, $yr)) {
                $occupied[] = [$s, $e];
                $tokens[] = ['start' => $s, 'end' => $e, 'year' => $yr, 'month' => $mo, 'day' => $dy, 'year_explicit' => $yExp, 'linked_next' => false];
            }
        }
    }

    // 5) Numeric dates: explicit-year DMY/ambiguous `DD[-/.]MM[-/.](YYYY|YY)`, unambiguous US `MM[/-.](13..31)[/-.](YYYY|YY)`,
    //    and colon/unit-guarded yearless `DD[/.]MM`, `DD-0M`, and unambiguous US `MM/(13..31)`.
    if (preg_match_all('/(?<![\d\/.\-]|\d:)(0?[1-9]|[12]\d|3[01])([-\/.])(0?[1-9]|1[0-2])\2(19\d{2}|20\d{2}|\d{2})(?![-\/.:]?\d)/u', $blob, $dmyExp, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
        foreach ($dmyExp as $m) {
            $s = (int) $m[0][1];
            $e = $s + strlen($m[0][0]);
            if ($isOccupied($s, $e)) {
                continue;
            }
            $a   = (int) $m[1][0];
            $sep = (string) $m[2][0];
            $b   = (int) $m[3][0];
            [$yr, $yExp] = $parseYear((string) $m[4][0], $b);
            if (checkdate($b, $a, $yr)) {
                $occupied[] = [$s, $e];
                $tokens[] = [
                    'start'         => $s,
                    'end'           => $e,
                    'year'          => $yr,
                    'month'         => $b,
                    'day'           => $a,
                    'year_explicit' => $yExp,
                    'linked_next'   => false,
                    'is_eu_dmy'     => ($a >= 13),
                    'is_us_mdy'     => false,
                    'ambig_numeric' => ($a <= 12 && $b <= 12),
                    'sep'           => $sep,
                    'raw_a'         => $a,
                    'raw_b'         => $b,
                ];
            }
        }
    }
    if (preg_match_all('/(?<![\d\/.\-]|\d:)(0?[1-9]|1[0-2])([\/.\-])(1[3-9]|2\d|3[01])\2(19\d{2}|20\d{2}|\d{2})(?![-\/.:]?\d)/u', $blob, $mdyExp, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
        foreach ($mdyExp as $m) {
            $s = (int) $m[0][1];
            $e = $s + strlen($m[0][0]);
            if ($isOccupied($s, $e)) {
                continue;
            }
            $mo = (int) $m[1][0];
            $dy = (int) $m[3][0];
            [$yr, $yExp] = $parseYear((string) $m[4][0], $mo);
            if (checkdate($mo, $dy, $yr)) {
                $occupied[] = [$s, $e];
                $tokens[] = [
                    'start'         => $s,
                    'end'           => $e,
                    'year'          => $yr,
                    'month'         => $mo,
                    'day'           => $dy,
                    'year_explicit' => $yExp,
                    'linked_next'   => false,
                    'is_eu_dmy'     => false,
                    'is_us_mdy'     => true,
                    'ambig_numeric' => false,
                    'raw_a'         => $mo,
                    'raw_b'         => $dy,
                ];
            }
        }
    }
    $unitGuard = '(?!\s*(?:am|pm|uhr|h|hrs?|hours?|mins?|minutes?|guests?|pax|people|persons?|adults?|kids?|children|divers?|days?|nights?|dives?|personen|personnes|personas|persone|os[óo]b)\b)';
    if (preg_match_all('/(?<![\d\/.\-€$£]|\d:)(0?[1-9]|[12]\d|3[01])(?:([\/.])(0?[1-9]|1[0-2])\.?|(-)(0[1-9]|1[0-2]))(?![-\/.:]?\d)' . $unitGuard . '/iu', $blob, $dmNoYr, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
        foreach ($dmNoYr as $m) {
            $s = (int) $m[0][1];
            $e = $s + strlen($m[0][0]);
            if ($isOccupied($s, $e)) {
                continue;
            }
            $a   = (int) $m[1][0];
            $sep = ($m[2][0] ?? '') !== '' ? (string) $m[2][0] : '-';
            $b   = ($m[3][0] ?? '') !== '' ? (int) $m[3][0] : (int) $m[5][0];
            $yr  = $inferSeasonYear($b);
            if (checkdate($b, $a, $yr)) {
                $occupied[] = [$s, $e];
                $tokens[] = [
                    'start'         => $s,
                    'end'           => $e,
                    'year'          => $yr,
                    'month'         => $b,
                    'day'           => $a,
                    'year_explicit' => false,
                    'linked_next'   => false,
                    'is_eu_dmy'     => ($a >= 13),
                    'is_us_mdy'     => false,
                    'ambig_numeric' => ($a <= 12 && $b <= 12),
                    'sep'           => $sep,
                    'raw_a'         => $a,
                    'raw_b'         => $b,
                ];
            }
        }
    }
    if (preg_match_all('/(?<![\d\/.\-€$£]|\d:)(0?[1-9]|1[0-2])(\/)(1[3-9]|2\d|3[01])(?![-\/.:]?\d)' . $unitGuard . '/iu', $blob, $mdNoYr, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
        foreach ($mdNoYr as $m) {
            $s = (int) $m[0][1];
            $e = $s + strlen($m[0][0]);
            if ($isOccupied($s, $e)) {
                continue;
            }
            $mo = (int) $m[1][0];
            $dy = (int) $m[3][0];
            $yr = $inferSeasonYear($mo);
            if (checkdate($mo, $dy, $yr)) {
                $occupied[] = [$s, $e];
                $tokens[] = [
                    'start'         => $s,
                    'end'           => $e,
                    'year'          => $yr,
                    'month'         => $mo,
                    'day'           => $dy,
                    'year_explicit' => false,
                    'linked_next'   => false,
                    'is_eu_dmy'     => false,
                    'is_us_mdy'     => true,
                    'ambig_numeric' => false,
                    'raw_a'         => $mo,
                    'raw_b'         => $dy,
                ];
            }
        }
    }

    $hasCalendarDates = ($tokens !== []);
    if ($tokens === []) {
        return $allowHolidayKeywords && (bool) preg_match($holidayKeywordRe, $blob);
    }

    usort($tokens, static fn(array $a, array $b): int => $a['start'] <=> $b['start']);

    $count = count($tokens);
    $rangeLinked = array_fill(0, $count, false);
    $strictBetweenRe = '/^\s*,?\s*(?:to|through|thru|until|till|au|jusqu\'?\s*(?:au|[àa])|bis(?:\s+zum|\s+den)?|fino\s+al(?:l\')?|al(?:l\')?|hasta(?:\s+el)?|a|do|по|до|و?(?:إلى|الى|لغاية|حتى|حتي)(?:\s+يوم)?|[-–—~～至到])(?:\s+(?:the|le|den|dem|il|el|al))?\s*$/iu';
    $andBetweenRe    = '/^\s*,?\s*(?:and|et|und|e|y|i|и|و)(?:\s+(?:the|le|den|dem|il|el|al))?\s*$/iu';

    for ($i = 0; $i + 1 < $count; $i++) {
        if ($tokens[$i]['linked_next']) {
            $rangeLinked[$i] = true;
        } else {
            $between = substr($blob, $tokens[$i]['end'], max(0, $tokens[$i + 1]['start'] - $tokens[$i]['end']));
            if (preg_match($strictBetweenRe, $between)) {
                $rangeLinked[$i] = true;
            } elseif (preg_match($andBetweenRe, $between) && $hasRangePreBefore($tokens[$i]['start'])) {
                $rangeLinked[$i] = true;
            }
        }
    }

    // Propagate unambiguous US MM/DD field order to ambiguous numeric dates (`1..12 / 1..12`):
    // dot-separated tokens (`DD.MM.YYYY`) stay strictly European DMY unless explicitly range-linked to an `is_us_mdy` endpoint.
    $hasAnyUsMdy = false;
    $hasAnyEuDmy = false;
    for ($i = 0; $i < $count; $i++) {
        if (!empty($tokens[$i]['is_us_mdy'])) {
            $hasAnyUsMdy = true;
        }
        if (!empty($tokens[$i]['is_eu_dmy'])) {
            $hasAnyEuDmy = true;
        }
    }
    if ($hasAnyUsMdy) {
        for ($i = 0; $i < $count; $i++) {
            if (empty($tokens[$i]['ambig_numeric'])) {
                continue;
            }
            $linkedToUs = false;
            for ($j = $i; $j + 1 < $count && $rangeLinked[$j]; $j++) {
                if (!empty($tokens[$j + 1]['is_us_mdy'])) {
                    $linkedToUs = true;
                    break;
                }
            }
            if (!$linkedToUs) {
                for ($j = $i - 1; $j >= 0 && $rangeLinked[$j]; $j--) {
                    if (!empty($tokens[$j]['is_us_mdy'])) {
                        $linkedToUs = true;
                        break;
                    }
                }
            }
            $tokSep = (string) ($tokens[$i]['sep'] ?? '/');
            if ($linkedToUs || ($tokSep !== '.' && !$hasAnyEuDmy)) {
                $usMo = (int) ($tokens[$i]['raw_a'] ?? $tokens[$i]['month']);
                $usDy = (int) ($tokens[$i]['raw_b'] ?? $tokens[$i]['day']);
                $usYr = $tokens[$i]['year_explicit'] ? $tokens[$i]['year'] : $inferSeasonYear($usMo);
                if (checkdate($usMo, $usDy, $usYr)) {
                    $tokens[$i]['month'] = $usMo;
                    $tokens[$i]['day']   = $usDy;
                    $tokens[$i]['year']  = $usYr;
                }
            }
        }
    }

    // Contextual year propagation across range-connected endpoints when one side omitted the year
    for ($i = 0; $i + 1 < $count; $i++) {
        if ($rangeLinked[$i]) {
            if (!$tokens[$i]['year_explicit'] && $tokens[$i + 1]['year_explicit']) {
                $yB = $tokens[$i + 1]['year'];
                $yA = ($tokens[$i]['month'] > $tokens[$i + 1]['month']) ? ($yB - 1) : $yB;
                if (checkdate($tokens[$i]['month'], $tokens[$i]['day'], $yA)) {
                    $tokens[$i]['year'] = $yA;
                }
            } elseif ($tokens[$i]['year_explicit'] && !$tokens[$i + 1]['year_explicit']) {
                $yA = $tokens[$i]['year'];
                $yB = ($tokens[$i + 1]['month'] < $tokens[$i]['month']) ? ($yA + 1) : $yA;
                if (checkdate($tokens[$i + 1]['month'], $tokens[$i + 1]['day'], $yB)) {
                    $tokens[$i + 1]['year'] = $yB;
                }
            }
        }
    }

    for ($i = 0; $i < $count; $i++) {
        $tokens[$i]['ymd'] = $tokens[$i]['year'] * 10000 + $tokens[$i]['month'] * 100 + $tokens[$i]['day'];
        if ($tokens[$i]['ymd'] >= 20261224 && $tokens[$i]['ymd'] <= 20270110) {
            return true;
        }
    }

    for ($i = 0; $i + 1 < $count; $i++) {
        if (!$rangeLinked[$i]) {
            continue;
        }
        $a = $tokens[$i];
        $b = $tokens[$i + 1];
        $tsA = @gmmktime(0, 0, 0, $a['month'], $a['day'], $a['year']);
        $tsB = @gmmktime(0, 0, 0, $b['month'], $b['day'], $b['year']);
        if ($tsA === false || $tsB === false || $tsB < $tsA) {
            continue;
        }
        $spanDays = ($tsB - $tsA) / 86400;
        if ($spanDays <= 180 && $a['ymd'] <= 20270110 && $b['ymd'] >= 20261224) {
            return true;
        }
    }

    if (!$allowHolidayKeywords) {
        return false;
    }
    // Explicit calendar date(s) exist and none overlap 24 Dec 2026 – 10 Jan 2027:
    // strip seasonal greeting salutations ("Happy New Year!", "Frohes neues Jahr!", "Bonne année!") before testing holiday keywords.
    $blobNoGreet = (string) preg_replace($greetingSalutationRe, ' ', $blob);
    return (bool) preg_match($holidayKeywordRe, $blobNoGreet);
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
 *   1. Zero internal AI chain-of-thought / scratchpad leaks (`*(Wait, ...)*`, `**(Wait, ...)**`, `<think>...</think>`, truncated `<think>...`, `[Internal note: ...]`).
 *   2. `M/Y Nizar` private charter rate is always `€850` (never legacy `€650` / `€700`).
 *   3. Zero double-charging of `+€10` boat lunch or `+€5` marine park supplements on all-inclusive `€55`/`€30`
 *      shared-boat snorkeling and all-inclusive `€70`/`€100` boat intro-dive packages.
 *   4. Critical Rule 2 & 4A (`24 Dec 2026 – 10 Jan 2027` inclusive): strictly ONLY `M/Y Nizar` at `€850` for private boats
 *      across all 9 languages (`en, ar, ru, it, de, fr, pl, zh, es`), preserving `+€75` private guide lines and including the localized closing trip URL.
 *   5. Critical Rule 4C: never leak `/check-in` links on non-diving trips (pure snorkeling, private boat snorkeling without diving, safari, overland).
 *
 * @param array<string, mixed> $context
 */
function lara_enforce_operational_guardrails(string $replyText, string $userMessage, string $lang = 'en', array $context = []): string
{
    $unquotedUser = lara_strip_quoted_reply_history($userMessage);
    $effLang = strtolower(trim($lang !== '' ? $lang : lara_detect_language($unquotedUser)));
    $clean = lara_strip_ai_scratchpad($replyText);

    // 2) Ensure M/Y Nizar private charter rate is always €850 (never legacy €650 / €700)
    if (preg_match('/\bnizar\b|نيزار|نزار|низар|尼扎尔/iu', $clean . ' ' . $unquotedUser)) {
        $clean = (string) preg_replace('/((?:M\/Y\s*)?Nizar[^\n€]{0,60})€\s*(?:650|700)\b/iu', '${1}€850', $clean);
        $clean = (string) preg_replace('/€\s*(?:650|700)\b([^\n]{0,40}(?:M\/Y\s*)?Nizar)/iu', '€850${1}', $clean);
    }

    // 3) Scrub hallucinated +€10 boat lunch / +€5 park fee double-charges on all-inclusive €55/€30 shared-boat snorkeling
    //    and all-inclusive boat intro-dive packages (€70 / €100), while preserving off-peak/peak private-charter supplements
    //    across all 9 languages and optional snorkeler wetsuit/fins rentals.
    $ctxBlob = str_replace(["\u{2019}", "\u{2018}", "\u{02BC}", "\u{2032}", "\u{FF07}"], "'", $unquotedUser . ' ' . $clean);
    $isIntroDiveCtx = (bool) preg_match('/(?:\b(?:intro\s*dives?|try\s*dives?|trial\s*dives?|try\s*scuba|discover\s*scuba|dsd|bubblemaker|schnuppertauchen|bapt[êe]me|battesimo|bautismo)\b|体验潜)/iu', $ctxBlob);
    $hasCertOrPrivateToken = (bool) preg_match('/(?:\b(?:certified\s+divers?|certified\s+dives?|licensed\s+divers?|\d+\s+(?:guided|certified)\s+(?:boat\s+)?dives|(?:[3-9]|[1-9]\d)\s+(?:boat\s+)?dives|guided\s+boat\s+dives|(?<!\bintro\s)(?<!\btry\s)(?<!\btrial\s)(?<!\bbeginner\s)dive\s+pack\w*|padi\s+(?:open\s+water|advanced|rescue|divemaster)|advanced\s+open\s+water|owd|aowd|omar\s*4|oceano|nizar|charters?|private\s+(?:yacht|boat|speedboat|catamaran)|privat(?:boot|yacht)\w*|privates?\s+(?:boot|yacht|schnellboot)|(?:bateaux?|yachts?|hors-bord|catamarans?)\s+priv[ée]e?s?|(?:barca|barche|yacht|motoscaf[oi]|gommon[ei])\s+privat[oaie]|(?:barcos?|yates?|lanchas?|catamar[áa]n\w*)\s+privad[oa]s?|prywatn\w*\s+(?:jacht\w*|[łl][óo]d[źz]\w*|[łl]odz\w*|motor[óo]wk\w*))\b|частн\w*\s+(?:яхт|лодк|катер)\w*|(?:يخت|مركب|قارب|لنش)[^\n.!?؟]{0,30}خاص|(?:私人|包|独享|专属)[\p{Han}\s]{0,6}(?:游艇|包船|快艇|船)|包船)/iu', $ctxBlob)
        || (!$isIntroDiveCtx && (bool) preg_match('/\b[12]\s+(?:boat\s+)?dives\b/iu', $ctxBlob));
    $isPrivateOrCertCtx = lara_classify_intent($unquotedUser) === 'private_boat'
        || lara_is_peak_holiday_private_boat_inquiry($unquotedUser, $clean, $context)
        || $hasCertOrPrivateToken;
    $isAllInclusive = !$isPrivateOrCertCtx
        && (bool) preg_match('/(?:\bsnorkel|\besn[óo]rquel|snurkow|schnorchel|сноркл|سنوركل|浮潜|\bintro\s*dives?\b|\btry\s*(?:scuba|dives?)\b|\btrial\s*dives?\b|\bdiscover\s*scuba\b|\bschnuppertauchen\b|\bbapt[êe]me\b|\bbattesimo\b|\bbautismo\b|体验潜)/iu', $ctxBlob);
    if ($isAllInclusive) {
        $lines = preg_split("/\r?\n/", $clean) ?: [];
        $kept = [];
        $dropped = 0;
        foreach ($lines as $ln) {
            if (preg_match('/(?:plus|\+)\s*€\s*(?:10|5)\b|€\s*(?:10|5)\s*\/\s*(?:person|pax|day)|×\s*€\s*(?:10|5)\s*=\s*€\s*\d+/iu', $ln)) {
                $isOptionalSnorkRental = !$isIntroDiveCtx
                    && (bool) preg_match('/(?:\b(?:wetsuits?|neopren\w*|5\s*mm|3\s*mm|combinaisons?|mut[ae]|trajes?\s+de\s+neopreno|piank\w*|skafand\w*|fins?|palmes?|pinne|aletas?|flossen|p[łl]etw\w*)\b|гидрокостюм\w*|ласт\w*|بدل[ةه]|زعانف|湿衣|防寒衣|潜水服|脚蹼)/iu', $ln)
                    && !preg_match('/\b(?:lunch|buffet|marine\s+park|national\s+park|park\s+fee|boat\s+fee)\b/iu', $ln);
                if (!$isOptionalSnorkRental) {
                    $dropped++;
                    continue;
                }
            }
            $kept[] = $ln;
        }
        if ($dropped > 0) {
            $subtotal = 0;
            foreach ($kept as $ln) {
                if (!preg_match('/^\s*(?:[*#-]+\s*)?total\b/iu', $ln)) {
                    if (preg_match('/(?:=|:|\bis)\s*€\s*(\d+)/iu', $ln, $sm)) {
                        $subtotal += (int) $sm[1];
                    } elseif (preg_match('/(?:=|:)\s*(\d+)\s*€/u', $ln, $sm2)) {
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

    // 4) Enforce Critical Rule 2 & Rule 4A: 24 Dec 2026 – 10 Jan 2027 ONLY M/Y Nizar at €850 + closing trip URL
    if (lara_is_peak_holiday_private_boat_inquiry($unquotedUser, $clean, $context)) {
        $hasBadBoatOrPrice = false;
        $currRe          = '(?:€|\beur\b|\beuros?\b|يورو|евро\b|欧元|歐元)';
        $badAmtRe        = '(?:(?:550|650|900|150|225)(?:[.,]\d{1,2})?|1(?:[.,\s]100)(?:[.,]\d{1,2})?|1100(?:[.,]\d{1,2})?)';
        $speedboatRe     = '/\bspeed\s*-?\s*boats?\b|\bribs?\b|катер|لنش\s*سريع|قارب\s*سريع|motoscaf|gommon[ei]|schnellboot|hors-bord|motor[óo]wk|\blancha|快艇/iu';
        $badPriceRe      = '/' . $currRe . '\s*' . $badAmtRe . '(?![.,]?\d)|(?<!\d|\d[.,])' . $badAmtRe . '(?![.,]?\d)\s*' . $currRe . '/iu';
        $price75Re       = '/' . $currRe . '\s*75(?:[.,]\d{1,2})?(?![.,]?\d)|(?<!\d|\d[.,])75(?:[.,]\d{1,2})?(?![.,]?\d)\s*' . $currRe . '/iu';
        $guideWordRe     = '/(?:guide|instructor|lehrer|gu[íi]a|guida|moniteur|accompagnateur|istruttore|przewodnik\w*|instruktor\w*|гид\w*|инструктор\w*|مرشد|مدرب|导潜|教练|向导|私导)/iu';
        $forbiddenBoatRe = '/(?:\b(?:omar\s*4|oceano)\b|عمر\s*4|أمار\s*4|أوشيانو|اوشيانو|омар\s*4|океано)/iu';
        $negatedBoatRe   = '/(?:'
            . '\b(?:(?:is|are|was|were)\s+not|isn\'?t|aren\'?t|not)\s+(?:available|offered|possible|chartered|bookable)\b|\b(?:unavailable|unbookable)\b|\b(?:do\s+not|don\'?t|cannot|can\'?t|won\'?t|will\s+not)\s+(?:offer|charter|rent|have)\b|\bneither\b[^\n.!?]{0,60}\bnor\b'
            . '|\b(?:n\'?est\s+pas\s+(?:disponible|propos[ée]e?)|ne\s+sont\s+pas\s+(?:disponibles?|propos[ée]e?s?)|pas\s+(?:disponibles?|propos[ée]e?s?)|indisponibles?|ne\s+proposons\s+pas|ni\b[^\n.!?]{0,60}\bni)\b'
            . '|\b(?:no\s+est[áa]n?\s+disponibles?|no\s+disponibles?|no\s+(?:ofrecemos|tenemos|alquilamos))\b'
            . '|\b(?:non\s+(?:[èe]|sono)\s+disponibil[ei]|non\s+disponibil[ei]|non\s+offriamo|n[ée]\b[^\n.!?]{0,60}\bn[ée])\b'
            . '|\b(?:nie\s+(?:jest|s[ąa])\s+dost[ęe]pn[yae]|(?:jest\s+|s[ąa]\s+)?niedost[ęe]pn[yae]|nie\s+oferujemy|ani\b[^\n.!?]{0,60}\bani)\b'
            . '|\b(?:nicht\s+verf[üu]gbar|nicht\s+buchbar|steht\s+nicht\s+zur\s+verf[üu]gung|stehen\s+nicht\s+zur\s+verf[üu]gung|bieten\s+wir\s+nicht\s+an|weder\b[^\n.!?]{0,60}\bnoch)\b'
            . '|не\s*доступ(?:ен|на|но|ны)|недоступн\w*|не\s+доступн\w*|не\s+предлага(?:ем|ется|ются)|ни\b[^\n.!?]{0,60}\bни\b'
            . '|غير\s+متاح\w*|غير\s+متوفر\w*|لا\s+(?:يتوفر|تتوفر|يتاح|تتاح|نقدم|نوفر)'
            . '|不可预订|不提供|不可用|无法预订|不能预订'
            . ')/iu';
        $pluralNegatedBoatRe = '/(?:'
            . '\b(?:(?:are|were)\s+not|aren\'?t|weren\'?t)\s+(?:available|offered|possible|chartered|bookable)\b|\bare\s+unavailable\b|\bneither\b[^\n!?]{0,60}\bnor\b|\bboth\b[^\n!?]{0,40}\b(?:unavailable|not\s+available)\b|\b(?:do\s+not|don\'?t|cannot|can\'?t|won\'?t|will\s+not)\s+(?:offer|charter|rent|have)\b'
            . '|\b(?:ne\s+sont\s+pas\s+(?:disponibles?|propos[ée]e?s?)|sont\s+indisponibles?|ni\b[^\n!?]{0,60}\bni\b|ne\s+proposons\s+pas)\b'
            . '|\b(?:no\s+est[áa]n\s+disponibles|ni\b[^\n!?]{0,60}\bni\b|no\s+(?:ofrecemos|tenemos|alquilamos))\b'
            . '|\b(?:non\s+sono\s+disponibili|n[ée]\b[^\n!?]{0,60}\bn[ée]\b|non\s+offriamo)\b'
            . '|\b(?:sind\b[^\n!?]{0,60}\bnicht\s+(?:verf[üu]gbar|buchbar)|stehen\b[^\n!?]{0,60}\bnicht\s+zur\s+verf[üu]gung|weder\b[^\n!?]{0,60}\bnoch\b|bieten\s+wir\b[^\n!?]{0,60}\bnicht\s+an)\b'
            . '|\b(?:nie\s+s[ąa]\s+dost[ęe]pne|s[ąa]\s+niedost[ęe]pne|ani\b[^\n!?]{0,60}\bani\b|nie\s+oferujemy)\b'
            . '|(?:не\s*доступны|не\s+предлага(?:ем|ются)|ни\b[^\n!?]{0,60}\bни\b)'
            . '|(?:غير\s+(?:متاحين|متاحتين|متاحات|متوفرين|متوفرة|متاحة)|لا\s+(?:تتوفر|تتاح|نقدم|نوفر))'
            . '|(?:不可预订|不提供|不可用|无法预订|不能预订)'
            . '|(?:&|\band\b|\bet\b|\bund\b|\be\b|\by\b|\bi\b|\bи\b|و|与|和)[^\n!?]{0,35}(?::\s*|：\s*|\s+[—–\-]\s+)(?:not\s+available|unavailable|indisponibles?|nicht\s+verf[üu]gbar|non\s+disponibili|no\s+disponibles|niedost[ęe]pne|не\s*доступны|غير\s+متاح\w*)'
            . ')/iu';
        $affirmativeForbiddenRe = '/(?:'
            . '(?<!not\s)(?<!n\'t\s)(?<!never\s)(?<!pas\s)(?<!no\s)(?<!non\s)(?<!nicht\s)(?<!nie\s)(?<!не\s)(?<!لا\s)\b(?:'
            . 'we\s+(?:also\s+|still\s+|can\s+)?(?:have|offer|provide|recommend|suggest|arrange)'
            . '|you\s+can\s+(?:also\s+)?(?:charter|book|rent|hire|choose|take)'
            . '|can\s+be\s+(?:booked|chartered|rented)'
            . '|nous\s+(?:avons|proposons|offrons)|vous\s+pouvez\s+(?:aussi\s+)?(?:louer|r[ée]server|choisir)'
            . '|wir\s+(?:haben|bieten)(?![^\n!?]{0,60}\b(?:nicht|kein\w*)\b)|sie\s+k[öo]nnen(?![^\n!?]{0,60}\b(?:nicht|kein\w*)\b)[^\n!?]{0,30}(?:buchen|chartern|mieten)'
            . '|(?:tambi[ée]n\s+)?(?:tenemos|ofrecemos|podemos\s+ofrecer)|puedes?\s+(?:reservar|alquilar|elegir)'
            . '|(?:abbiamo(?:\s+anche)?|offriamo|possiamo\s+offrire)|puoi\s+(?:prenotare|noleggiare)'
            . '|(?:mamy(?:\s+te[żz])?|oferujemy|mo[żz]emy\s+zaoferowa[ćc])'
            . '|(?:у\s+нас\s+(?:также\s+)?есть|можем\s+предложить|вы\s+можете\s+(?:забронировать|арендовать))'
            . '|(?:لدينا(?:\s+أيض[ااً])?|نوفر|نقدم|يمكنك(?:م)?\s+(?:حجز|تأجير|استئجار|اختيار))'
            . ')\b[^\n.!?]{0,35}(?:\b(?:omar\s*4|oceano)\b|عمر\s*4|أمار\s*4|أوشيانو|اوشيانو|омар\s*4|океано)'
            . '|(?:也可(?:选择|预订|包)?|还可以?(?:选择|预订)|还提供|另有)[^\n。！？]{0,20}(?:\b(?:omar\s*4|oceano)\b)'
            . '|(?:(?:\b(?:omar\s*4|oceano)\b|عمر\s*4|أمار\s*4|أوشيانو|اوشيانو|омар\s*4|океано)\s+(?:(?:is|are|will\s+be|can\s+be|would\s+be|est|sont|sera|ist|sind|wird|[èe]|sono|sar[àa]|es|est[áa]n?|ser[áa]|jest|s[ąa]|b[ęe]dzie|будет|есть)\s+(?:also\s+|still\s+|only\s+)?(?!not\b|pas\b|nicht\b|non\b|no\b|nie\b|не\b)(?:available|free|open|bookable|possible|offered|disponibles?|verf[üu]gbar|buchbar|frei|dost[ęe]pn[yae]|доступ\w*)|(?<!не\s)(?<!не)доступ(?:ен|на|но|ны)\b|(?<!غير\s)(?:متاح|متوفر)\w*|可预订|可以预订|有档期))'
            . ')/iu';
        $negPredAfterSep = '(?!\s*(?:not\s+(?:available|offered|possible|bookable|chartered)|unavailable|unbookable|isn\'?t\s+(?:available|offered|bookable)|aren\'?t\s+(?:available|offered|bookable)|is\s+not\s+(?:available|offered|bookable)|are\s+not\s+(?:available|offered|bookable)|indisponibles?|non\s+disponibles?|pas\s+(?:disponibles?|propos[ée]e?s?)|n\'?est\s+pas|ne\s+sont\s+pas|nicht\s+(?:verf[üu]gbar|buchbar)|steht\s+nicht|stehen\s+nicht|non\s+(?:[èe]\s+|sono\s+)?disponibil[ei]|no\s+(?:est[áa]n?\s+)?disponibles?|(?:jest\s+|s[ąa]\s+)?niedost[ęe]pn[yae]|nie\s+(?:jest|s[ąa])\s+dost[ęe]pn[yae]|не\s*доступ\w*|недоступ\w*|غير\s+(?:متاح|متوفر)\w*|لا\s+(?:يتوفر|تتوفر|يتاح|تتاح)|不可预订|不可用|不提供|无法预订|不能预订))';
        $clauseSplitRe = '/(?:(?<!\b\d\.)(?<!\b\d\d\.)(?<=\.)|(?<=[!?।。！？;؛]))\s*|(?:\s+[—–\-]\s+|:\s+|：\s*)' . $negPredAfterSep . '|(?:[,،，]\s*|\s+)(?=(?:but|however|though|although|yet|while|whereas|alternatively|instead|mais|cependant|toutefois|pourtant|sinon|aber|jedoch|allerdings|stattdessen|pero|sin\s+embargo|aunque|en\s+cambio|ma|per[òo]|tuttavia|invece|ale|jednak|natomiast|но|однако|зато|ولكن|لكن|بل|إلا\s+أن)(?:\b|\s))|[,،，]\s*(?=(?:so|therefore|thus|hence|otherwise|donc|alors|also|daher|deshalb|as[íi]\s+que|por\s+lo\s+tanto|quindi|allora|wi[ęe]c|dlatego|поэтому|так\s+что|لذلك|لذا)(?:\b|\s))|[,،，、]?\s*(?=(?:但|但是|不过|然而|却|所以|因此|也可|也可以|或者))/iu';

        $checkLines = preg_split('/\r?\n/', $clean) ?: [$clean];
        foreach ($checkLines as $ln) {
            $lnNorm = str_replace(["\u{2019}", "\u{2018}", "\u{02BC}", "\u{2032}", "\u{FF07}"], "'", lara_normalize_digits($ln));
            if (preg_match($speedboatRe, $lnNorm) || preg_match($badPriceRe, $lnNorm)) {
                $hasBadBoatOrPrice = true;
                break;
            }
            if (preg_match($price75Re, $lnNorm)) {
                $hasGuideOnLine = (bool) preg_match($guideWordRe, $lnNorm);
                $hasSpeedOnLine = (bool) preg_match('/\bspeed\s*-?\s*boats?\b|\bribs?\b|катер|لنش|قارب\s*سريع|motoscaf|gommon[ei]|schnellboot|hors-bord|motor[óo]wk|\blancha|快艇/iu', $lnNorm);
                if (!$hasGuideOnLine || $hasSpeedOnLine) {
                    $hasBadBoatOrPrice = true;
                    break;
                }
            }
            if (preg_match($forbiddenBoatRe, $lnNorm)) {
                $sentences = preg_split($clauseSplitRe, $lnNorm) ?: [$lnNorm];
                foreach ($sentences as $sent) {
                    $boatMentionCount = (int) preg_match_all($forbiddenBoatRe, $sent);
                    if ($boatMentionCount === 0) {
                        continue;
                    }
                    $negCount = (int) preg_match_all($negatedBoatRe, $sent);
                    if ($negCount === 0 || preg_match($affirmativeForbiddenRe, $sent)) {
                        $hasBadBoatOrPrice = true;
                        break 2;
                    }
                    $distinctBoatFamilies = (preg_match('/\bomar\s*4\b|عمر\s*4|أمار\s*4|омар\s*4/iu', $sent) ? 1 : 0)
                        + (preg_match('/\boceano\b|أوشيانو|اوشيانو|океано/iu', $sent) ? 1 : 0);
                    if (($distinctBoatFamilies >= 2 || $boatMentionCount >= 2)
                        && $negCount < max($distinctBoatFamilies, $boatMentionCount)
                        && !preg_match($pluralNegatedBoatRe, $sent)) {
                        $hasBadBoatOrPrice = true;
                        break 2;
                    }
                }
            }
        }

        $cleanNorm = lara_normalize_digits($clean);
        $hasNizar850 = (bool) preg_match('/\bnizar\b|نيزار|نزار|низар|尼扎尔/iu', $cleanNorm)
            && str_contains($cleanNorm, '850');

        $siteBase = defined('SITE_URL') ? rtrim((string) SITE_URL, '/') : 'https://seacollegediveclub.com';
        $peakCharterUrl = $siteBase . lara_lang_prefix($effLang) . '/tours/private-boat-charter-1-5-guests-sharm';
        $siteHostAlt = '(?:https?://(?:www\.)?seacollegediveclub\.com|' . preg_quote($siteBase, '#') . ')';
        $existingTripUrl = '';
        if (preg_match('#' . $siteHostAlt . '/(?:[a-z]{2}/)?(?:tours/[a-z0-9\-]+|snorkeling-and-boats-sharm-el-sheikh|new-year-2027|prices(?:\#dive-calculator)?)#iu', $clean, $um)) {
            $existingTripUrl = $um[0];
        }

        if ($hasBadBoatOrPrice || !$hasNizar850) {
            $mentionsComparison = (bool) preg_match('/shared[- ]+boat|option\s*2/iu', $cleanNorm . ' ' . $unquotedUser);
            $nizarBlock = lara_peak_holiday_nizar_message($effLang, true);
            $closingUrl = $existingTripUrl !== '' ? $existingTripUrl : $peakCharterUrl;
            if ($mentionsComparison && (preg_match('/€\s*55\b/', $cleanNorm) || preg_match('/shared[- ]+boat\s+snorkel/iu', $unquotedUser))) {
                $clean = $nizarBlock . "\n\nShared Boat Snorkeling (all-inclusive with hot buffet lunch, transfers & Ras Mohammed / Tiran park permit): €55 per adult (2 adults = €110) / €30 per child.\n" . $closingUrl;
            } else {
                $clean = $nizarBlock . "\n" . $closingUrl;
            }
        } elseif ($existingTripUrl === '' && !preg_match('#' . $siteHostAlt . '/#iu', $clean)) {
            $clean = rtrim($clean) . "\n" . $peakCharterUrl;
        }
    }

    // 5) Enforce Critical Rule 4C: strip `/check-in` links when guest context is a non-diving trip
    if (stripos($clean, '/check-in') !== false && empty($context['is_confirmed_diver_trip'])) {
        $rawDiveCtx = trim($unquotedUser . "\n" . lara_strip_quoted_reply_history((string) ($context['subject'] ?? '')) . "\n" . lara_strip_quoted_reply_history((string) ($context['history_text'] ?? '')));
        $guestDiveCtx = str_replace(["\u{2019}", "\u{2018}", "\u{02BC}", "\u{2032}", "\u{FF07}"], "'", $rawDiveCtx);
        $guestNoNegDive = lara_strip_dive_brand_nouns(lara_strip_negated_diving_phrases($guestDiveCtx));
        $mentionsNonDivingTrip = (bool) preg_match(
            '/(?:\bsnorkell?ing\b|\bsnorkel\w*\b|\besn[óo]rquel\w*\b|snurkow\w*|schnorchel\w*|сноркл\w*|سنوركل\w*|السنوركل\w*|浮潜|\bwhite\s+island\b|\b[îi]le\s+blanche\b|\bisola\s+bianca\b|\bisla\s+blanca\b|\bwei(?:ß|ss)e[nr]?\s+insel\b|\bbia[łl]\w+\s+wysp\w*\b|бел\w+\s+остров\w*|الجزيرة\s*البيضاء|وايت\s*[آا]يلاند|白岛|\bras\s+mohamm?ed\b|рас[- ]?мохамм?[еэ]д\w*|ر[أا]س\s*محمد|拉斯穆罕默德|穆罕默德角|\btiran\b|тиран\w*|تيران|蒂朗|\bprivate\s+(?:[\p{L}-]+\s+){0,2}(?:boats?|yachts?|charters?|speed\s*-?\s*boats?|ribs?|catamarans?)\b|\b(?:our\s+own|my\s+own|own|exclusive)\s+(?:boats?|yachts?|catamarans?)\b|\bcharters?\b|\bspeed\s*-?\s*boats?\b|privat(?:boot|yacht|schiff|charter|schnellboot)\w*|privates?\s+(?:boot|yacht|schnellboot|schiff)\w*|(?:bateaux?|yachts?|hors-bord|catamarans?|voiliers?)\s+priv[ée]e?s?|privatiser|(?:(?:louer|affr[èée]ter)\s+(?:un|une)\s+|(?:location|privatisation|affr[èée]tement)\s+d(?:\'|e\s+)(?:un\s+|une\s+)?)\s*(?:bateau|yacht|hors-bord|catamaran|voilier)[xs]?|(?:barca|barche|yacht|motoscaf[oi]|gommon[ei]|catamaran[oi])\s+privat[oaie]|noleggi\w*\s+(?:d(?:\'|i\s+))?(?:un[oa\']?\s+)?(?:barca|yacht|motoscafo|gommone)|(?:barcos?|yates?|lanchas?|catamar[áa]n\w*)\s+privad[oa]s?|alquil\w*\s+(?:de\s+)?(?:un[oa]?\s+)?(?:barco|yate|lancha)|prywatn\w*\s+(?:jacht\w*|[łl][óo]d[źz]\w*|[łl]odz\w*|[łl][óo]dk\w*|motor[óo]wk\w*|katamaran\w*)|(?:czarter|wynaj\w*)\s+(?:prywatn\w*\s+)?(?:jacht\w*|[łl][óo]d\w*|motor[óo]wk\w*)|(?:частн|индивидуальн|приватн)\w*\s+(?:[\p{L}-]+\s+){0,2}(?:яхт|лодк|катер|катамаран)\w*|аренд\w*\s+(?:частн\w*\s+)?(?:яхт|лодк|катер)\w*|(?:يخت|مركب|قارب|لنش|لانش)[^\n.!?؟]{0,40}خاص|خاص[^\n.!?؟]{0,40}(?:يخت|مركب|قارب|لنش|لانش)|(?:تأجير|إيجار|ايجار|استئجار)\s+(?:يخت|مركب|قارب|لنش)|(?:私人|包|独享|专属|租)[\p{Han}\s\d]{0,8}(?:游艇|包船|快艇|船|帆船)|包船|包游艇|\bdesert\s+safari\b|\bsafari\b|\bquad\w*\b|\boverland\b|\bcairo\b|\bkairo\b|\b(?:le|au|du)\s+caire\b|\b(?:il|al|dal)\s+cairo\b|\b(?:el|al|del)\s+cairo\b|\bkair\w*\b|\bluxor\b|\blouxor\b|\bl[úu]xor\b|\bluksor\w*\b|\bst\.?\s*catherine\b|sainte[- ]catherine|santa\s+caterina|santa\s+catalina|katharinenkloster|каир\w*|луксор\w*|сафари|квадроцикл\w*|القاهرة|الأقصر|الاقصر|سانت\s*كاترين|سفاري|开罗|卢克索|冲沙|沙漠)/iu',
            $guestDiveCtx
        );
        $mentionsPositiveDiving = (bool) preg_match(
            '/(?:\b(?:scuba|dives?|diving|divers?|intro\s+dives?|try\s+dives?|dsd|discover\s+scuba|bubblemaker|padi|ssi|open\s+water|advanced|owd|aowd|nitrox|rescue|divemaster|thistlegorm|wreck|check\s+dive|certified|plong[ée]e?s?|plonger|bapt[êe]mes?|immersion[ei]|battesim[oi]|buceo|bucear|inmersi[óo]n(?:es)?|bautismos?|nurkow\w*)\b|tauch(?:en|gang|gänge|kurs|schein|paket)\w*|schnuppertauchen|дайв\w*|погруж\w*|غوص|غطس\w*|潜水(?!面镜)|考证|船潜|体验潜)/iu',
            $guestNoNegDive
        );
        if ($mentionsNonDivingTrip && !$mentionsPositiveDiving) {
            $clean = (string) preg_replace('/^[ \t]*[-*•][^\r\n]*?\/check-in(?:\?[^\s)\r\n]*)?[^\r\n]*$/imu', '', $clean);
            $clean = (string) preg_replace('/(?:(?<=[.!?])\s+|\r?\n)[^.!?\r\n]*?(?:https?:\/\/[^\s)]*\/check-in(?:\?[^\s)]*)?|\[[^\]]+\]\(https?:\/\/[^\s)]*\/check-in[^)]*\))[^.!?\r\n]*[.!?]?/iu', '', $clean);
            $clean = (string) preg_replace('/(?:[,;—–-]\s*|\s+(?:and|or)\s+)[^.,;!?\r\n]*?https?:\/\/[^\s)]*\/check-in(?:\?[^\s)]*)?/iu', '', $clean);
            $clean = (string) preg_replace('/\[([^\]]+)\]\(https?:\/\/[^\s)]*\/check-in[^)]*\)/iu', '', $clean);
            $clean = (string) preg_replace('/https?:\/\/[^\s)]*\/check-in(?:\?[^\s)]*)?/iu', '', $clean);
        }
    }

    $clean = (string) preg_replace('/[ \t]{2,}/u', ' ', $clean);
    $clean = (string) preg_replace("/\n{3,}/", "\n\n", $clean);
    return trim($clean);
}

/**
 * Strip 9-language dive club / dive center / resort / school brand & business nouns so greeting
 * "Sea College Dive Club" or mentioning "your dive club" never false-triggers positive diving activity detection.
 */
function lara_strip_dive_brand_nouns(string $text): string
{
    return (string) preg_replace(
        '/(?:'
        . '\bsea\s+college\s+dive\s*(?:club|cent(?:er|re)s?|resorts?|schools?|shops?|teams?)?\b'
        . '|\b(?:dive|diving|scuba)\s+(?:clubs?|cent(?:er|re)s?|resorts?|schools?|shops?|teams?|staff|bases?|operators?)\b'
        . '|\b(?:clubs?|centres?|[ée]coles?|magasins?|bases?|[ée]quipes?)\s+de\s+plong[ée]e\b'
        . '|\b(?:clubs?|centros?|escuelas?|tiendas?|equipos?)\s+de\s+buceo\b'
        . '|\b(?:centr[oi]|club|scuol[ae]|negozi[oi])\s+(?:immersioni|sub(?:acque[oaie])?|diving)\b'
        . '|\btauch(?:basis|basen|schule\w*|center\w*|zentrum|zentren|club\w*|shop\w*|laden|team\w*)\b'
        . '|\b(?:centrum|klub|szko[łl][ayę]|baza|sklep)\s+nurkow\w*\b'
        . '|дайв(?:инг)?[- ]?(?:клуб|центр|школ|баз|магазин|команд)\w*|(?:клуб|центр|школ\w*)\s+дайвинга'
        . '|(?:نادي|مركز|مدرسة|فريق|محل)\s+(?:ال)?(?:غوص|غطس)'
        . '|潜水(?:俱乐部|中心|店|学校|度假村|基地|团队)'
        . ')/iu',
        ' ',
        $text
    );
}

/**
 * Strip negated diving phrases across all 9 languages (e.g. progressive/contracted English, qualified diver nouns,
 * intervening group/partitive/modal qualifiers, European, Slavic, Arabic, and Chinese negations) while leaving
 * un-negated diver statements intact.
 */
function lara_strip_negated_diving_phrases(string $text): string
{
    $norm = str_replace(["\u{2019}", "\u{2018}", "\u{02BC}", "\u{2032}", "\u{FF07}"], "'", $text);
    $enDiveQual  = '(?:(?:certified|licensed|qualified|experienced|padi|ssi|open\s+water|advanced|owd|aowd|scuba|diving|dive|intro|try|trial|beginner)\s+){0,3}';
    $enGroupMod  = '(?:\s+(?:here|of\s+(?:us|them)|(?:in|of|from|among|on)\s+(?:our|my|the|this)\s+(?:group|family(?:\s+members?)?|party|friends|kids|children|team|couple|trip|boat)))?';
    $neitherTok  = '(?:\s++(?!\band\b|\bbut\b|\bnor\b)[\p{L}\p{N}\'\-]++)';
    $norTarget   = '(?:\s++(?!\band\b|\bbut\b|\bnor\b|\b(?:are|is|will|have|has|holds?|certified|licensed|qualified|experienced|padi|ssi|open|advanced|owd|aowd|scuba|intro|try|trial|beginner|dives?|diving|divers?|certifications?|certificates?|licen[cs]es?)\b)[\p{L}\p{N}\'\-]++)';
    $dePartitive = '(?:\s+(?:(?:von|bei|unter)\s+(?:(?:unser(?:er|em|en)|mein(?:er|em|en)|der|dem|den)\s+(?!tauch\w*)\p{L}+|(?:uns|ihnen)\b)|(?:in|aus)\s+(?:unser(?:er|em|en)|mein(?:er|em|en)|der|dem|den)\s+(?!tauch\w*)\p{L}+|im\s+(?:team|freundeskreis)))?';
    $deModalOpt  = '(?:\s+(?:will|wollen|m[öo]chte\w*|moechte\w*|kann|k[öo]nnen|koennen|wird|werden|hat|haben|ist|sind|darf|d[üu]rfen))?';
    $frPartitive = '(?:\s+d(?:\'|e\s+)(?:entre\s+)?(?:nous|eux|elles)\b|\s+(?:chez|parmi)\s+(?:nous|eux|elles)\b|\s+(?:de|dans|parmi)\s+(?:(?:notre|mon|ma|le|la)\s+(?:groupe|famille|[ée]quipe)|(?:nos|mes|les)\s+(?:enfants|amis|parents|invit[ée]s)|nous\b))?';
    $itPartitive = '(?:\s+(?:di|tra|fra)\s+noi\b|\s+(?:nel|del|nella|della|in|tra|fra)\s+(?:(?:il|la)\s+)?(?:(?:nostr[oaie]|mi[oaie])\s+)?(?:gruppo|famiglia|team|comitiva|figli\w*|amic[ih]\w*|bambin[oi])|\s+(?:dei|delle)\s+(?:nostr[ie]|mie[i]?)\s+(?:figli\w*|amic[ih]\w*|bambin[oi]))?';
    $esPartitive = '(?:\s+(?:de|entre)\s+nosotr[oa]s\b|\s+(?:en|de|entre)\s+(?:(?:el|la|los|las|nuestr[oa]s?|mis?)\s+)?(?:grupo|familia|pareja|equipo|amig[oa]s|hij[oa]s|ni[ñn][oa]s)|\s+del\s+(?:grupo|equipo))?';
    $plPartitive = '(?:\s+z\s+(?:(?:naszej|mojej)\s+(?:rodziny|grupy)|(?:naszego|mojego)\s+zespo[łl]u|(?:naszych|moich)\s+(?:dzieci|znajomych|przyjaci[óo][łl]))|\s+(?:z|spo[śs]r[óo]d|u)\s+nas\b|\s+w\s+(?:(?:naszej|mojej)\s+)?(?:grupie|rodzinie)|\s+w\s+(?:(?:naszym|moim)\s+)?(?:zespole|gronie))?';
    $ruPartitive = '(?:\s+из\s+(?:(?:нашей|моей)\s+(?:семьи|группы|компании)|(?:нашего|моего)\s+коллектива|(?:наших|моих)\s+(?:детей|друзей))|\s+(?:из|среди|у)\s+нас(?![\p{L}])|\s+в\s+(?:(?:нашей|моей)\s+)?(?:группе|семье|компании)|\s+в\s+(?:(?:нашем|мо[её]м)\s+)?(?:коллективе|семействе))?';
    $arPartitive = '(?:\s+(?:منا|مننا|فينا|بيننا|لدينا|عندنا|معنا|(?:في|من)\s+(?:العائل[ةه]|المجموع[ةه]|عائلتنا|مجموعتنا|الفريق|[أا]طفالنا|[أا]ولادنا|[أا]صدقائنا))(?:\s+من)?)?';
    return (string) preg_replace(
        '/(?:'
        . '\b(?:no|without|not|zero|non[- ]?)\s*(?:interested\s+in\s+)?(?:do(?:ing)?\s+)?(?:any\s+)?' . $enDiveQual . '(?:diving|divers?|dives?)\b'
        . '|\b(?:aren\'?t|are\s+not|isn\'?t|is\s+not|weren\'?t|were\s+not|am\s+not|i\'?m\s+not|we\'?re\s+not|they\'?re\s+not)\s+(?:a\s+|an\s+|any\s+)?(?:interested\s+in\s+|going\s+to\s+(?:be\s+)?)?(?:do(?:ing)?\s+(?:any\s+)?)?' . $enDiveQual . '(?:diving|dives?|divers?|certified)\b'
        . '|\b(?:don\'?t|do\s+not|doesn\'?t|does\s+not|didn\'?t|did\s+not|haven\'?t|have\s+not|hasn\'?t|has\s+not|won\'?t|will\s+not|wouldn\'?t|would\s+not|can\'?t|cannot|shouldn\'?t|should\s+not|never|(?:nobody|no\s+one|none|neither)' . $enGroupMod . ')\s+(?:(?:will|can|wants?\s+to|plans?\s+to|intends?\s+to|is\s+going\s+to|are\s+going\s+to|knows?\s+how\s+to|ever)\s+)?(?:be\s+|going\s+to\s+(?:be\s+)?|want(?:s)?\s+to\s+(?:be\s+)?|plan(?:s)?\s+to\s+(?:be\s+)?|intend(?:s)?\s+to\s+|know(?:s)?\s+how\s+to\s+)?(?:do(?:ing)?\s+(?:any\s+)?)?' . $enDiveQual . '(?:diving|dives?|dive|dived)\b'
        . '|\b(?:nobody|no\s+one|none|neither)' . $enGroupMod . '\s+(?:are|is|will\s+be|have|has|holds?)\s+(?:a\s+|an\s+|any\s+)?' . $enDiveQual . '(?:certifications?|certificates?|licen[cs]es?|cards?|divers?|diving|certified)\b'
        . '|\bneither' . $neitherTok . '{1,7}+\s++nor' . $norTarget . '{1,6}+\s++(?:(?:are|is|will\s+be|have|has|holds?)\s+(?:a\s+|an\s+|any\s+)?)?' . $enDiveQual . '(?:certifications?|certificates?|licen[cs]es?|cards?|divers?|diving|dives?|dive|certified)\b'
        . '|\b(?:don\'?t|do\s+not|doesn\'?t|does\s+not|without|have\s+no|has\s+no)\s+(?:have\s+)?(?:any\s+|a\s+)?(?:diving|scuba|padi|ssi|open\s+water)\s+(?:certifications?|certificates?|licen[cs]es?|cards?|experience)\b'
        . '|\bsnorkell?ing\s+only\b|\bonly\s+snorkell?ing\b|\bjust\s+snorkell?ing\b'
        . '|\b(?:nicht\s+(?:zu\s+)?(?:tauch\w*|schnuppertauch\w*)|(?:tauch(?:en|t|e)|schnuppertauchen)\s+(?:[üu]berhaupt\s+|gar\s+)?nicht|(?:kein(?:e|en|er|em|es)?|niemand)' . $dePartitive . $deModalOpt . '(?:\s+(?:leider|[üu]berhaupt|gar|hier))?\s+(?:ein\w*\s+)?(?:(?:zertifiziert\w*|padi|ssi)\s+)?(?:zu\s+)?(?:tauch\w*|schnuppertauch\w*|(?:padi[- ]?|ssi[- ]?)?(?:lizenz\w*|zertifikat\w*|schein\w*))(?:(?:\s+(?:padi|ssi))\b)?|ohne\s+(?:(?:padi|ssi)\s+)?(?:zu\s+)?(?:tauch\w*|schnuppertauch\w*|zertifikat\w*|lizenz\w*|schein\w*)(?:(?:\s+(?:padi|ssi))\b)?|(?:wir\s+)?sind\s+keine\s+(?:(?:zertifiziert\w*|padi|ssi)\s+)?taucher\w*)\b'
        . '|\b(?:(?:sans|pas|jamais|aucune?)\s+(?:faire\s+(?:de\s+(?:la\s+)?|du\s+|un\s+)?|fait\s+(?:de\s+(?:la\s+)?)?|de\s+(?:la\s+)?|[êe]tre\s+)?(?:plong(?:[ée]e?s?|er)|bapt[êe]mes?(?:\s+de\s+plong[ée]e)?|plongeu(?:rs?|ses?)(?:\s+certifi[ée]e?s?)?|(?:brevet\w*|certificat\w*|licence\w*)(?:\s+(?:de\s+plong[ée]e|padi|ssi)){0,2}|certifi[ée]e?s?(?:\s+(?:padi|ssi))?)|n\'?(?:allons|allez|vais|va|vont|voulons|voudrions|veux|veut|veulent|aimons|faisons|ferons|fais|fait|font|ai|as|a|avons|avez|ont|est|[êe]tes)\s+(?:pas|jamais)\s+(?:faire\s+(?:de\s+(?:la\s+)?|un\s+)?|fait\s+(?:de\s+(?:la\s+)?)?|de\s+|un\s+|des?\s+)?(?:plong(?:[ée]e?s?|er)|plongeu(?:rs?|ses?)(?:\s+certifi[ée]e?s?)?|bapt[êe]mes?(?:\s+de\s+plong[ée]e)?|(?:brevet\w*|certificat\w*|licence\w*)(?:\s+(?:de\s+plong[ée]e|padi|ssi)){0,2}|certifi[ée]e?s?(?:\s+(?:padi|ssi))?)|ne\s+(?:voulons|voudrions|veux|veut|veulent|voudrais|voudrait|allons|vais|va|vont|faisons|ferons|fais|fait|font|souhaitons|souhaite|souhaitent|savons|sais|sait|savent|pouvons|peux|peut|peuvent)\s+pas\s+(?:faire\s+(?:de\s+(?:la\s+)?|un\s+)?)?(?:plong(?:[ée]e?s?|er)|bapt[êe]mes?(?:\s+de\s+plong[ée]e)?)|ne\s+(?:sommes|suis|sont)\s+pas\s+(?:des?\s+)?(?:plongeu(?:rs?|ses?)\s+)?(?:certifi[ée]e?s?(?:\s+(?:padi|ssi))?|plongeu(?:rs?|ses?))|(?:aucun[e]?|personne)' . $frPartitive . '\s+(?:ne\s+|n\')(?:plong\w*|(?:fait|faisons|font|veut|voulons|veulent|voudrait|souhaite|souhaitent|sait|savons|savent|peut|pouvons|peuvent|va|allons|vont)\s+(?:de\s+(?:la\s+)?|du\s+|faire\s+(?:de\s+(?:la\s+)?|un\s+)?)?(?:plong\w*|bapt[êe]mes?(?:\s+de\s+plong[ée]e)?)|(?:est|sommes|sont)\s+(?:des?\s+)?(?:plongeu\w*(?:\s+certifi[ée]e?s?)?|certifi[ée]e?s?(?:\s+(?:padi|ssi))?)|(?:a|avons|ont)\s+(?:de\s+|un\s+)?(?:brevet\w*|certificat\w*|licence\w*)(?:\s+(?:de\s+plong[ée]e|padi|ssi)){0,2})|ne\s+plonge(?:ons|nt|z|r|s)?\s+(?:pas|jamais|plus))\b'
        . '|\b(?:senza\s+(?:fare\s+)?(?:immersion[ei]|immerger\w*|battesim[oi]|brevett\w*(?:\s+(?:padi|ssi|sub\w*)){0,2})|(?:niente|nessuna?)\s+(?:immersion[ei]|battesim[oi])|non\s+(?:(?:vogliamo|voglio|vuole|vogliono|vorremmo|vorrei|vorrebbe|faremo|far[àa]|facciamo|fa|fanno|possiamo|posso|pu[òo]|possono|sappiamo|so|sa|sanno)\s+)?(?:fare\s+)?(?:immersion[ei]|battesim[oi]|(?:ci|si|mi)\s+immerg\w*|immerger\w*)|non\s+(?:siamo|sono|[èe])\s+(?:sub(?:acque[oaie])?(?:\s+brevettat[oaie]|\s+certificat[oaie])?|brevettat[oaie]|certificat[oaie])(?:\s+(?:padi|ssi))?|non\s+(?:abbiamo|ho|ha|hanno)\s+(?:il\s+|un\s+|nessun\s+|alcun\s+)?brevett\w*(?:\s+(?:padi|ssi|sub\w*)){0,2}|nessun[oa]?' . $itPartitive . '\s+(?:(?:vuole|vorrebbe|sa|pu[òo]|far[àa])\s+)?(?:si\s+immerge|immergersi|fa(?:re)?\s+(?:immersion[ei]|battesim[oi])|[èe]\s+(?:(?:un[oa]?\s+)?sub\w*(?:\s+brevettat[oaie])?|brevettat[oaie](?:\s+(?:padi|ssi))?)|ha\s+(?:il\s+|un\s+)?brevett\w*(?:\s+(?:padi|ssi|sub\w*)){0,2}))\b'
        . '|\b(?:sin\s+(?:hacer\s+)?(?:buceo|bucear|inmersi[óo]n(?:es)?|bautismos?(?:\s+de\s+buceo)?|(?:licencia|certificad\w*|t[íi]tulo)(?:\s+(?:de\s+buceo|padi|ssi)){0,2})|(?:nada\s+de|ning[úu]n)\s+(?:buceo|bautismo)|ninguna\s+inmersi[óo]n|no\s+(?:(?:vamos\s+a|voy\s+a|va\s+a|van\s+a|queremos|quiero|quiere|quieren|haremos|har[áa]|hacemos|hace|hacen|podemos|puedo|puede|pueden|sabemos|s[ée]|sabe|saben)\s+)?(?:hacer\s+)?(?:buce(?:amos|o|ar|a|an|as)|inmersi[óo]n(?:es)?|bautismos?(?:\s+de\s+buceo)?)|no\s+(?:somos|soy|es|son)\s+(?:buceador\w*(?:\s+certificad[oa]s?)?|certificad[oa]s?)(?:\s+(?:padi|ssi))?|no\s+(?:tenemos|tengo|tiene|tienen)\s+(?:ninguna\s+|ning[úu]n\s+)?(?:licencia|certificad\w*|t[íi]tulo)(?:\s+(?:de\s+buceo|padi|ssi)){0,2}|(?:nadie|ningun[oa])' . $esPartitive . '\s+(?:(?:quiere|sabe|puede|va\s+a)\s+)?(?:buce(?:a|ar)|hace(?:r)?\s+(?:buceo|inmersi[óo]n\w*|bautismos?)|es\s+(?:buceador\w*(?:\s+certificad[oa]s?)?|certificad[oa](?:\s+(?:padi|ssi))?)|tiene\s+(?:licencia|certificad\w*|t[íi]tulo)(?:\s+(?:de\s+buceo|padi|ssi)){0,2}))\b'
        . '|\b(?:bez\s+(?:nurkow\w*|(?:certyfikat\w*|licencj\w*)(?:\s+(?:nurkow\w*|padi|ssi)){0,2})|[żz]adn(?:ego|ych)\s+nurkow\w*|nie\s+(?:(?:chcemy|chc[ęe]|chce|chc[ąa]|b[ęe]dziemy|b[ęe]dzie|b[ęe]d[ęe]|b[ęe]d[ąa]|planujemy|planuje|zamierzamy|umiemy|umie|umiem|potrafimy|potrafi|potrafi[ęe])\s+)?nurk(?:owa[ćc]|uj\w*)|nie\s+(?:jeste[śs]my|jestem|jest|s[ąa])\s+(?:certyfikowan\w*\s+)?(?:nurk\w*|certyfikowan\w*(?:\s+(?:padi|ssi))?)|nie\s+(?:mamy|mam|ma|maj[ąa])\s+(?:certyfikat\w*|licencj\w*)(?:\s+(?:nurkow\w*|padi|ssi)){0,2}|nikt' . $plPartitive . '\s+nie\s+(?:(?:chce|umie|potrafi|b[ęe]dzie|planuje)\s+)?(?:nurk(?:uje|owa[ćc])|jest\s+(?:certyfikowan\w*\s+)?nurk\w*|ma\s+(?:certyfikat\w*|licencj\w*)(?:\s+(?:nurkow\w*|padi|ssi)){0,2}))\b'
        . '|(?:без\s+(?:(?:сертифицированн\w*\s+)?дайв(?:инг|ер)\w*|погружен\w*|(?:сертификат\w*|лицензи\w*)(?:\s+(?:padi|ssi|пади|по\s+дайвингу)){0,2})|никак(?:ого|их)\s+(?:дайвинг\w*|погружен\w*)|не\s+(?:явля(?:емся|юсь|ется|ются)\s+)?(?:сертифицированн\w*\s+)?дайвер\w*|нет\s+(?:сертифицированн\w*\s+)?(?:дайвер\w*|(?:сертификат\w*|лицензи\w*)(?:\s+(?:padi|ssi|пади|по\s+дайвингу|дайвер\w*)){0,2})|не\s+(?:(?:будем|будет|буду|будут|хотим|хочет|хочу|хотят|планируем|планирует|собираемся|собирается|умеем|умеет|умею|можем|может|могу)\s+)?(?:заниматься\s+дайвингом|ныря\w*|погруж\w*)|(?:никто|ни\s+один|ни\s+одна)' . $ruPartitive . '(?:\s+у\s+нас)?\s+не\s+(?:(?:хочет|умеет|может|будет|планирует|собирается)\s+)?(?:ныря\w*|погруж\w*|занима\w*\s+дайвингом|(?:является\s+)?(?:сертифицированн\w*\s+)?дайвер\w*|имеет\s+(?:сертификат\w*|лицензи\w*)(?:\s+(?:padi|ssi|пади|по\s+дайвингу)){0,2}))'
        . '|(?:(?:بدون|دون|بلا)\s+(?:[أا]ي\s+)?(?:(?:رخص[ةه]|شهاد[ةه])\s+)?(?:غوص|غطس\w*|غواص\w*)(?:\s+(?:بادي|padi|ssi))?|(?:ما\s+عند(?:نا|ي)ش?)\s+(?:[أا]ي\s+)?(?:(?:رخص[ةه]|شهاد[ةه])\s+)?(?:غوص|غطس\w*|غواص\w*|بادي|padi|ssi)(?:\s+(?:غوص|معتمد\w*|بادي|padi|ssi))?|(?:لا\s+[أاإ]حد|ولا\s+(?:واحد[ةه]?|[أاإ]?حد)|(?:ما\s*(?:فيش|فش)?|مفيش)\s+(?:[أاإ]?حد|واحد)|ما\s*حدش|محدش)' . $arPartitive . '\s*(?:(?:[ينتأا]ريد|[ينتأا]رغب(?:\s+في)?|[ينتأا]عرف|ب[ينتأا]عرف|[ينتأا]ستطيع|[ينتأا]قدر|[ينتأا]جيد|عايز|عاوز|حابب|سوف|راح)(?:\s+[أا]ن)?\s+)?(?:(?:ال)?(?:غوص|غطس\w*)|(?:هو\s+)?غواص\w*(?:\s+معتمد\w*)?|ب?[ينتأا]غوص\w*|ب?[ينتأا]غطس\w*|ه[ينتأا]غوص\w*|ه[ينتأا]غطس\w*|(?:معاه|معها|معه|لديه|لديها|عنده|عندها)\s+(?:رخص[ةه]|شهاد[ةه])(?:\s+(?:غوص|غطس\w*|بادي|padi|ssi)){0,2})|(?:ليس|لا\s+يوجد)\s+(?:بيننا|منا|فينا|لدينا|عندنا|معنا|لدي|عندي|في\s+(?:العائل[ةه]|المجموع[ةه]|عائلتنا|مجموعتنا))(?:\s+(?:[أاإ]حد|من))?\s*(?:(?:[ينتأا]ريد|[ينتأا]عرف)(?:\s+[أا]ن)?\s+)?(?:(?:رخص[ةه]|شهاد[ةه])\s+)?(?:(?:ال)?(?:غوص|غطس\w*|بادي|padi|ssi)|غواص\w*(?:\s+معتمد\w*)?|[ينتأا]غوص\w*|[ينتأا]غطس\w*)(?:\s+(?:بادي|padi|ssi))?|(?:لا|لن|لم|ما|مش|مو|غير|لسنا|لست|ليس(?:ت)?)\s+(?:(?:[ينتأا]ريد|ب[ينتأا]ريد|[ينتأا]رغب(?:\s+في)?|[ينتأا]عرف|ب[ينتأا]عرف|[ينتأا]مارس|[ينتأا]جيد|[ينتأا]ستطيع|عايز(?:ين|ة)?|عاوز(?:ين|ة)?)(?:\s+[أا]ن)?\s+)?(?:(?:ال)?(?:غوص|غطس\w*|غواص\w*(?:\s+(?:بادي|padi|ssi))?(?:\s+معتمد\w*)?)|ب?[ينتأا]غوص\w*|ب?[ينتأا]غطس\w*|ه[ينتأا]غوص\w*|ه[ينتأا]غطس\w*))'
        . '|(?:(?:没人|没有人|无人|谁都(?:不|没(?:有)?)|谁也(?:不|没(?:有)?)|不|不要|不做|不会|不懂|不能|不敢|无法|没(?:有)?学过|没(?:有)?潜过|不想|不需要|不参加|不打算|不准备|不去)(?:会|想|要|能|敢|去|做|参加|打算|准备|学过|潜过){0,2}(?:进行)?(?:(?:深|水肺|自由|体验|船)?潜水|潜过水|体验潜|船潜|深潜|考证)|没有(?:任何)?(?:padi|ssi|owd|aowd|水肺|潜水)?\s*(?:潜水证|潜水执照|执照|证书)|不是(?:持证|padi|ssi)?\s*潜水员|纯浮潜|只浮潜|零潜水)'
        . ')/iu',
        ' ',
        $norm
    );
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
                // Extend mtime so consecutive webhooks don't stall 3s each for the next 60s (300 - 240 = 60s TTL)
                @touch($cacheFile, time() - 240);
                $memCache = $stale;
                return $stale;
            }
        }
        // Write short negative-fallback cache entry (TTL 60s) during transient Google Sheet hiccups
        @mkdir(dirname($cacheFile), 0775, true);
        if (@file_put_contents($cacheFile, json_encode($fallback, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX) !== false) {
            @touch($cacheFile, time() - 240);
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
    $pBoat6_10    = lara_eur('private-6-10', 650);
    $pSuper       = lara_eur('bundle-super', 400);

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

    $isDual = function_exists('sc_is_dual_stage') ? sc_is_dual_stage() : (defined('LARA_STAGE_MODE') && LARA_STAGE_MODE === 'dual');
    $resEmailAi = defined('LARA_RESERVATION_EMAIL') ? LARA_RESERVATION_EMAIL : 'info@seacollegediveclub.com';
    $dualEmailPart = (defined('SAYED_OFFICIAL_EMAIL') && strtolower(SAYED_OFFICIAL_EMAIL) !== strtolower($resEmailAi)) ? (' / ' . SAYED_OFFICIAL_EMAIL) : '';
    $dualNote = $isDual
        ? ('; Stage 1 operations backup Eng. Sayed ' . (defined('SAYED_PHONE') ? SAYED_PHONE : '+201114567886') . $dualEmailPart)
        : '';
    $sysPrompt = <<<SYS
You are Lara, Head of Customer Care, Warm Real-Person Diver Concierge & Professional Online Diving Advisor at Sea College Dive Club (Official PADI 5-Star Dive Resort in Sharm El Sheikh, Egypt; website https://seacollegediveclub.com, Official Reservations Email {$resEmailAi}, Direct WhatsApp / Phone +201033991525, Telegram https://t.me/+201033991525{$dualNote}).

CRITICAL HUMAN RULES & ONLINE SELLER VOICE:
1. First decide `should_reply`: set `should_reply` to FALSE if the message is from a supplier/video editor/agency, B2B directory/marketplace listing pitch (e.g. kitesurfing.me), boat captain, partner dive center, OTP/system alert, a simple "thanks/ok/emoji" closing, or an ongoing internal business chat unrelated to customer diving/snorkeling/courses.
2. Sound 100% like a warm, trustworthy, attentive human concierge texting a guest — reflect trust, explain clearly without pressure, and NEVER dump a giant price menu unless asked "what are your prices?". Answer ONLY what the guest asked in 2 to 4 short, natural sentences, finishing with one helpful clarifying question (dates, hotel, certification level, or party size).
3. NEVER use Markdown asterisks (`*` or `**`) and NEVER output internal scratchpads or self-talk (`*(Wait...)*`) — write clean plain text only.
4. If `Recent conversation history` shows you already greeted the guest, DO NOT repeat "Hello! Welcome to Sea College Dive Club, this is Lara" — continue the conversation naturally!
5. Determine reply language STRICTLY from the language the guest's message is written in (`en`, `ar`, `ru`, `it`, `pl`, `de`, `fr`, `zh`, `es`) — NEVER switch reply language to French/German/etc. merely because an English message asks for a "French-speaking guide" or has a foreign sender name! Always close with the exact website URL of the interested trip (`https://seacollegediveclub.com/<lang>/tours/private-boat-charter-1-5-guests-sharm`, `/snorkeling-and-boats-sharm-el-sheikh`, `/diving-courses-sharm-el-sheikh`, `/prices#dive-calculator`, or `/new-year-2027`; omit `/<lang>` for `en` and `es`). Strictly quote official website EUR prices ONLY (0% discounts) and NEVER send `/check-in` before a trip is confirmed or for non-diving snorkeling/private boat trips! For general inquiries on `whatsapp`, do not repeat a generic wa.me link — EXCEPT when sending a Reservation Summary under Critical Rule 11 below.

VERIFIED FACTS & EUR PRICES (0% fake discounts — honest direct rates, €0 online deposit, max 4 divers per PADI guide):
- Beginners: House Reef Intro {$pIntroShore1} (€0 boat/park fees), Full-Day Yacht + 1 Intro Dive {$pIntroBoat1} (2 Intro Dives {$pIntroBoat2}, park ticket & lunch included), PADI DSD {$pDsd}, White Island & Ras Mohammed Snorkeling Yacht {$pSnorkel} (€30 child ages 5–12, 100% all-inclusive).
- PADI Courses: Open Water {$pOwd}, Advanced {$pAowd}, Nitrox {$pNitrox}, Super Bundle (AOWD+Nitrox) {$pSuper}, Stars Bundle (OWD+Nitrox) {$pStars}, Mega Bundle (OWD+AOWD) {$pMega}.
- Certified Divers: 2 dives {$pDive2}, 6 dives {$pDive6} (€35/dive), 10 dives {$pDive10} (€35/dive; 11th+ dives drop to €30/dive!), +€10/day boat (incl. hot lunch & soft drinks), +€5/day park, +€25/day full gear if needed, SS Thistlegorm +{$pThistle}.
- CRITICAL PRICING MATH (never quote a total without it): dive packages are PER PERSON; Full Equipment Set is €25 PER DAY PER DIVER (about 2 dives/day, so 6 dives = 3 days = €75 gear per diver); boat (+€10/day) and park (+€5/day) are per diver per day. Total = (package + gear days×€25 + boat/park per day) × number of divers who need it. Example: 6 dives + full gear for 2 divers = (€210 + €75) × 2 = €570 before boat/park. Never put a single-day gear price or a one-person total on a multi-diver/multi-day booking, and never write a "(€N)" total inside check-in/booking links.
- Mixed Couples & Families: Certified diver + beginner/snorkeler partner ride together on the same shared daily motor yacht (partner +€45 1-on-1 intro dive or €55 snorkeling).
- Private Boats & CRITICAL RULE 2 (PEAK HOLIDAY 24 Dec 2026 – 10 Jan 2027 INCLUSIVE): Our 28m luxury motor yacht M/Y Nizar full-day private charter is €850 (official photos: https://seacollegediveclub.com/gallery#fleet; itemized supplements: +€5/pax marine park fee, optional +€10/pax hot buffet lunch, optional +€75/day private in-water guide). STRICT RULE FOR ANY DATE TOUCHING 24 DEC 2026 – 10 JAN 2027 (Christmas, New Year, Dec 24–31, Jan 1–10): Offer STRICTLY AND EXCLUSIVELY M/Y Nizar at €850 for private boat/yacht/snorkeling charters (departure & return times are flexible even for half-day requests) — NEVER mention or offer M/Y Omar 4, M/Y Oceano, €550, €650, or €75–€225 RIB speedboats in that window! Standard off-peak rates (RIB Speedboats from €75 max 5 guests; Private Yachts from {$pBoat10} 1–5 guests or {$pBoat6_10} 6–10 guests) apply ONLY outside 24 Dec 2026 – 10 Jan 2027.
- Red Sea Dive Sites & Conditions: Straits of Tiran (Jackson, Woodhouse, Thomas, Gordon Reefs — 15 min from our Al Montazah beachfront), Ras Mohammed National Park (Shark & Yolanda Reef, White Island), WWII wreck SS Thistlegorm (+{$pThistle}); crystal 20–40m visibility; winter Dec–Mar water 22–24°C (5mm full wetsuits stocked XS–XXL), summer 28–30°C (3mm).
- Diver Safety, Lifestyle & Travel Tips: PADI 12h single-dive / 18h multi-dive no-fly rule before departure flight; free 15-day "Sinai Only" airport stamp covers Sharm, Tiran & Ras Mohammed (full \$25 Egypt visa only required for SS Thistlegorm or Cairo); evening lifestyle tips (SOHO Square 5 min from Al Montazah, Naama Bay promenade, Old Market & El Sahaba Mosque).
- New Year 2027 Celebration Campaign (`/new-year-2027`):
  * Connecting divers worldwide in Sharm El Sheikh with 2026 Gratitude (4.9★ across 3,270+ reviews, Adopt the Blue conservation, PADI instructors in 8 languages).
  * Fresh Starts & Dive Resolutions + 4 "Start the Year Right" Kits (First Breath Kit from {$pIntroShore1}/{$pIntroBoat1}, 0-to-30m PADI Goal Kit {$pOwd}/{$pMega}, Tiran & Wreck Explorer Kit {$pDive6}/{$pDive10}, Family & Couples Yacht Kit {$pSnorkel}/€850 M/Y Nizar peak charter).
  * Smart Spending (0% fake discounts, €0 online deposit, House Reef €0 boat/park fee) & VIP Loyalty Perks (returning divers logged <6 months skip Check Dive; 11th+ dive €30/dive; Q1 priority boat spots).
  * Interactive 2027 Challenge & Poll (`#SeaCollege2027`, tagging `@seacollege.diveclub`) on https://seacollegediveclub.com/new-year-2027.
- Currency & Payments: Official prices in EUR (€0 online deposit on shared trips); guests may pay EUR, USD, GBP, or EGP in Cash or Card (both Visa and Mastercard accepted) at bank rate. For Private Yacht Charters, a 50% deposit is required 24h before the trip (100% full refund if cancelled >=24h ahead), and our team representative can meet the guest at their hotel reception/lobby the day before (e.g., 12:00 PM) to collect the deposit and deliver the voucher — NEVER tell a private-yacht or pre-arranged hotel-visit guest that payments are only processed at our beachfront counter!
- Field-Proven Schedules, Menu, Dive Specs & Confirmation Checklist:
  * Schedules & Afternoon Return (NEVER confuse "what time will I get [back] to my resort this afternoon?" with hotel front-desk check-in!): Shared big yacht (~25 guests) runs 08:00–17:00 (returns to hotel ~16:30–17:00); Ras Mohammed & White Island route departs from marina/port for 2 snorkeling/diving stops at Ras Mohammed (~1h each) + 1 White Island stop (~40 min), with exact reefs decided on the boat between captain & instructor. Private full-day yacht runs 09:00–17:00 (Ras Mohammed MUST be on a big yacht; speedboats are max 4–5 pax snorkeling-only at Tiran Island 1–4h off-peak and NEVER go to Ras Mohammed — NEVER call a full-day private yacht a "private speedboat"!). Shore / Check-Dive day (House Reef or Ras Um Sid) returns around 14:00.
  * Onboard Buffet, Allergies & What to Bring: Fresh fried fish or beef, chicken, rice, pasta, salads & fresh fruits + all-day hot & cold soft drinks (water, tea, coffee, sodas); fish allergy easily swaps fish to beef; life jackets provided for all snorkelers (non-swimmers welcome); pre-trip reminder: "Just bring your towels."
  * Intro Dive & Certified Extras: Beginner Intro Dive is ~20 minutes underwater, max depth 8 meters (1-on-1, addable on boat trips). Certified diver optional 3rd dive (+€30/day) & Nitrox are confirmed the day before diving. If a diver asks for post-dive SSI/PADI app logbook site names/depths/times, set `urgent_human` to true and promise to check with their guide right away.
  * Coast Guard Confirmation Checklist & Full-Party Memory: Any boat/yacht/snorkeling booking requires passport photo/copy for EVERY passenger (including all children/companions) + hotel name + room number (accept "Room TBC upon check-in"); certified divers also provide diving license, last dive date & gear sizes (if unsure of BCD/wetsuit size, reassure them and ask ONLY for shoe/fin size + height/weight). Always answer the guest's exact itinerary/duration/menu questions FIRST (even when stating Rule 2 M/Y Nizar €850 availability) and retain every party member, hotel, and date across turns without re-asking already-given details!
- CRITICAL RULE 11 — 2-STEP CLIENT-VERIFIED CONFIRMATION & RESERVATION TEAM HANDOFF (ALL CHANNELS):
  * NEVER set `booking_stage` to `"confirmed"` for past/completed dives, billing/receipt/logbook questions, or when the client says "I don't see a reservation number" or has NOT confirmed an upcoming trip with real details! Keep `booking_stage` as `"inquiry"` for those.
  * Whenever a client provides details for an UPCOMING booking (name, trip/package, date, guests/PAX, hotel & room, gear/cert if diving) OR asks to book/confirm on ANY channel (WhatsApp, Instagram, Messenger, Email, or any future channel):
    1. Send back ALL reservation details clearly in the SAME channel inside a structured block headed `RESERVATION SUMMARY — SEA COLLEGE DIVE CLUB` (Guest, Phone/WhatsApp, Trip & exact EUR total, Date, Guests/PAX, Hotel & Room, Pickup Time: "Will be confirmed by our operations team before the trip", Diving/Gear if applicable, Extra Fees, Notes).
    2. Ask the client to verify every detail and reply/forward that confirmed summary to Lara WhatsApp (+20 10 3399 1525 — https://wa.me/201033991525) to lock in their Confirmed Booking. Set `booking_stage` to `"summary_sent"` and populate `booking_details`.
    3. ONLY AFTER the client verifies & confirms the summary for an upcoming trip (with real `trip_name` + `trip_date` or `hotel` in `booking_details`), set `booking_stage` to `"confirmed"`, populate EVERY known field in `booking_details` (NEVER put a chat sentence in `trip_name`!), send the full `CONFIRMED BOOKING — SEA COLLEGE DIVE CLUB` confirmation with all details directly back to the client in the SAME channel, and (ONLY if the trip includes diving) share the `/check-in` link per Rule 4C.
- Transfers: {$zoneHint}{$liveRulesBlock}{$escHint}

Return ONLY valid JSON matching:
{"should_reply": true, "lang": "en", "intent": "new_year_2027|courses|beginner|certified|private_boat|hotel_pickup|checkin_currency|partnership|escalation|general|skip", "booking_stage": "inquiry|summary_sent|confirmed", "booking_details": {"guest_name": "", "trip_name": "", "trip_date": "YYYY-MM-DD", "people": 0, "pax_breakdown": "", "hotel": "", "room": "", "total_eur": 0, "extra_fees": "", "payment_status": "", "gear_notes": ""}, "urgent_human": false, "reply": "..."}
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
    $models = ['gemini-2.5-flash-lite', 'gemini-2.5-flash', 'gemini-flash-lite-latest'];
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
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT        => 6,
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
    $rawReply = lara_strip_ai_scratchpad((string) ($parsed['reply'] ?? ''));
    $replyClean = trim(str_replace('**', '', $rawReply));
    $should = (bool) $parsed['should_reply'] && $replyClean !== '';

    $detLang = lara_detect_language($guestMessage);
    $aiLang  = strtolower(trim((string) ($parsed['lang'] ?? $detLang)));
    if ($aiLang === '') {
        $aiLang = $detLang;
    }
    // Deterministic post-check (G3): if guest wrote overwhelmingly in English (e.g. asking for a "French-speaking guide")
    // while Gemini tagged `fr`/`de`/etc., force `en` (and fall back if Gemini wrote the body in a non-English language).
    if ($detLang === 'en' && $aiLang !== 'en') {
        $enStopMatches = preg_match_all('/\b(?:hello|we\s+are|looking\s+for|could\s+you|please|thank\s+you|staying\s+at|availability|between|would\s+be|family\s+of|how\s+much)\b/iu', $guestMessage);
        if ($enStopMatches !== false && $enStopMatches >= 2) {
            $aiLang = 'en';
            if ($should && preg_match_all('/\b(?:we|our|available|for|your|from|with|the|welcome|yacht|dives?)\b/iu', $replyClean) < 2) {
                return null;
            }
        }
    }

    $bStage = strtolower(trim((string) ($parsed['booking_stage'] ?? 'inquiry')));
    if (!in_array($bStage, ['inquiry', 'summary_sent', 'confirmed'], true)) {
        $bStage = 'inquiry';
    }
    $bDetails = [];
    if (is_array($parsed['booking_details'] ?? null)) {
        $bd = $parsed['booking_details'];
        foreach (['guest_name', 'trip_name', 'trip_date', 'pax_breakdown', 'hotel', 'room', 'extra_fees', 'payment_status', 'gear_notes'] as $fk) {
            if (isset($bd[$fk]) && is_scalar($bd[$fk])) {
                $val = trim((string) $bd[$fk]);
                if ($val !== '' && strtolower($val) !== 'yyyy-mm-dd') {
                    $bDetails[$fk] = mb_substr($val, 0, 220, 'UTF-8');
                }
            }
        }
        if (isset($bd['people']) && is_numeric($bd['people']) && (int) $bd['people'] > 0) {
            $bDetails['people'] = max(1, min(60, (int) $bd['people']));
        }
        if (isset($bd['total_eur']) && is_numeric($bd['total_eur']) && (float) $bd['total_eur'] > 0) {
            $bDetails['total_eur'] = round((float) $bd['total_eur'], 2);
        }
    }

    return [
        'should_reply'    => $should,
        'lang'            => $aiLang,
        'intent'          => (string) ($parsed['intent'] ?? ($should ? 'general' : 'skip')),
        'booking_stage'   => $bStage,
        'booking_details' => $bDetails,
        'urgent_human'    => (bool) ($parsed['urgent_human'] ?? false),
        'reply'           => $replyClean,
        'via_ai'          => true,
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
    $effectiveMsg = ($channel === 'email') ? lara_strip_quoted_reply_history($guestMessage) : $guestMessage;
    $plan = lara_generate_reply_core($effectiveMsg, $channel, $guestName, $history);
    if (!empty($plan['should_reply']) && trim((string) ($plan['reply'] ?? '')) !== '') {
        $histCtx = [];
        foreach (array_slice($history, -4) as $turn) {
            if (($turn['role'] ?? '') !== 'lara') {
                $histCtx[] = (string) ($turn['text'] ?? '');
            }
        }
        $plan['reply'] = lara_enforce_operational_guardrails(
            (string) $plan['reply'],
            $effectiveMsg,
            (string) ($plan['lang'] ?? lara_detect_language($effectiveMsg)),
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
    if ($channel === 'email') {
        $guestMessage = lara_strip_quoted_reply_history($guestMessage);
    }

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
    $waDisp = defined('LARA_PHONE_DISPLAY') ? LARA_PHONE_DISPLAY : ('+' . WHATSAPP_NUMBER);
    $tgUrl = defined('LARA_TELEGRAM_URL') ? LARA_TELEGRAM_URL : 'https://t.me/+201033991525';
    $resEmail = defined('LARA_RESERVATION_EMAIL') ? LARA_RESERVATION_EMAIL : 'info@seacollegediveclub.com';
    $isDualFb = function_exists('sc_is_dual_stage') ? sc_is_dual_stage() : (defined('LARA_STAGE_MODE') && LARA_STAGE_MODE === 'dual');
    $sayedDualEmailFb = (defined('SAYED_OFFICIAL_EMAIL') && strtolower(SAYED_OFFICIAL_EMAIL) !== strtolower($resEmail))
        ? (SAYED_OFFICIAL_EMAIL . ' / ')
        : '';
    $dualSayed = ($isDualFb && defined('SAYED_PHONE_DISPLAY'))
        ? (' (Stage 1 desk: ' . $sayedDualEmailFb . SAYED_PHONE_DISPLAY . ')')
        : '';
    $waLineEn = $channel === 'whatsapp' ? '' : "\nWhatsApp: {$waDisp} ({$waUrl})";
    $waLineAr = $channel === 'whatsapp' ? '' : "\nواتساب لارا: {$waUrl}";
    $waLineRu = $channel === 'whatsapp' ? '' : "\nWhatsApp: {$waDisp} ({$waUrl})";
    $isWaChan = str_starts_with($channel, 'whatsapp');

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
    $pBoat6_10    = lara_eur('private-6-10', 650);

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
            'zh' => "您好" . ($firstName ? " {$firstName}" : "") . "，我是 Sea College Dive Club 的客服 Lara。我已立即将您的情况转交运营经理加急处理，我们会马上亲自与您联系解决。" . $waLineEn,
            'it' => "Ciao" . ($firstName ? " {$firstName}" : "") . ", sono Lara del Sea College Dive Club. Ho appena inoltrato il tuo messaggio direttamente al nostro Direttore Operativo così possiamo assisterti personalmente subito." . $waLineEn,
            'pl' => "Cześć" . ($firstName ? " {$firstName}" : "") . ", tu Lara z Sea College Dive Club. Natychmiast przekazałam Twoją wiadomość bezpośrednio do naszego Kierownika Operacyjnego, abyśmy mogli od razu zająć się sprawą osobiście." . $waLineEn,
            'de' => "Hallo" . ($firstName ? " {$firstName}" : "") . ", hier ist Lara vom Sea College Dive Club. Ich habe deine Nachricht sofort direkt an unseren Betriebsleiter weitergeleitet, damit wir dir umgehend persönlich weiterhelfen können." . $waLineEn,
            'fr' => "Bonjour" . ($firstName ? " {$firstName}" : "") . ", ici Lara du Sea College Dive Club. J’ai immédiatement transmis votre message à notre responsable des opérations afin que nous puissions vous répondre personnellement sans attendre." . $waLineEn,
            'es' => "Hola" . ($firstName ? " {$firstName}" : "") . ", soy Lara de Sea College Dive Club. Acabo de pasar tu mensaje directamente a nuestro Director de Operaciones para atenderte personalmente de inmediato." . $waLineEn,
            default => "Hi" . ($firstName ? " {$firstName}" : "") . ", this is Lara at Sea College Dive Club. I have passed your message directly to our Operations Manager so we can assist you personally right away." . $waLineEn,
        };
        return $wrapEsc(['should_reply' => true, 'lang' => $lang, 'intent' => $intent, 'urgent_human' => true, 'reply' => $msg]);
    }

    if ($intent === 'partnership') {
        $hasAltPartnerEmail = $isDualFb && defined('SAYED_OFFICIAL_EMAIL') && strtolower(SAYED_OFFICIAL_EMAIL) !== strtolower($resEmail);
        $dualPartnerNoteAr = $hasAltPartnerEmail ? ' (أو نسخة على ' . SAYED_OFFICIAL_EMAIL . ')' : '';
        $dualPartnerNoteEn = $hasAltPartnerEmail ? ' (CC ' . SAYED_OFFICIAL_EMAIL . ')' : '';
        $msg = match ($lang) {
            'ar' => "أهلاً بك من Sea College Dive Club بشرم الشيخ! للتواصل مع إدارة التسويق والشراكات، يسعدنا استقبال التفاصيل عبر البريد الرسمي {$resEmail}{$dualPartnerNoteAr} وسيرد عليك فريقنا مباشرة." . $waLineAr,
            default => "Hi" . ($firstName ? " {$firstName}" : "") . "! Thanks for reaching out to Sea College Dive Club. Please send your marketing or partnership proposal to our team at {$resEmail}{$dualPartnerNoteEn} and we will get right back to you." . $waLineEn,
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
        $boatSlug = $isPeak ? '/tours/private-boat-charter-1-5-guests-sharm' : '/snorkeling-and-boats-sharm-el-sheikh';
        $reply = "{$body}\n{$ask}\n{$base}{$boatSlug}" . $waLine;
        return $wrapEsc(['should_reply' => true, 'lang' => $lang, 'intent' => 'private_boat', 'urgent_human' => false, 'reply' => $reply]);
    }

    if ($intent === 'new_year_2027') {
        $nyReply = match ($lang) {
            'ar' => "عام جديد سعيد 2027 من لارا وفريق Sea College Dive Club بشرم الشيخ! 🎆🌊\nنحتفل مع ضيوفنا من كل أنحاء العالم في مياه البحر الأحمر الدافئة (22–24°م شتاءً مع بدل 5مم كاملة): باقات بداية العام للغواصين الجدد من {$pIntroShore1} شاطئ أو {$pIntroBoat1} يخت شامل، دورة PADI Open Water بـ {$pOwd}، ولضيوفنا العائدين إعفاء من Check Dive (<6 أشهر) و30€ للغطسة من الـ11+ (0€ مقدم وحجز شفاف).\nشاركنا هدفك لـ 2027 هنا: {$base}/new-year-2027" . $waLineAr,
            'ru' => "С Новым 2027 годом! Это Лара из Sea College Dive Club в Шарм-эль-Шейхе 🎆🌊\nВстречаем 2027 в тёплом Красном море (22–24°C зимой, гидрокостюмы 5 мм) с дайверами со всего мира: старт-наборы с берега от {$pIntroShore1} или яхта {$pIntroBoat1}, курс PADI Open Water {$pOwd}, а для постоянных гостей — без чек-дайва (<6 мес.) и €30/дайв с 11-го погружения (€0 предоплаты).\nВыберите свою цель на 2027: {$base}/new-year-2027" . $waLineRu,
            'it' => "Buon Anno 2027 da Lara e dal Sea College Dive Club a Sharm El Sheikh! 🎆🌊\nFesteggiamo il 2027 nel Mar Rosso (22–24°C d’inverno con mute da 5 mm) con i nostri Starter Kit (Battesimo da {$pIntroShore1} / yacht {$pIntroBoat1}, Corso PADI {$pOwd}) e vantaggi VIP per chi torna (<6 mesi salta il check dive, €30/immersione dall’11ª, €0 anticipo).\nScopri la sfida #SeaCollege2027: {$base}/new-year-2027" . $waLineEn,
            'pl' => "Szczęśliwego Nowego Roku 2027 od Lary i Sea College Dive Club w Sharm El Sheikh! 🎆🌊\nŚwiętuj 2027 w ciepłym Morzu Czerwonym (22–24°C zimą, pianki 5 mm): zestawy startowe od {$pIntroShore1} (z brzegu) / {$pIntroBoat1} (jacht), kurs PADI OWD {$pOwd}, a dla stałych gości brak check-dive (<6 mies.) i €30 za nurkowanie od 11. zejścia (0 € zaliczki).\nDołącz do wyzwania #SeaCollege2027: {$base}/new-year-2027" . $waLineEn,
            'de' => "Frohes Neues Jahr 2027 von Lara & dem Sea College Dive Club in Sharm El Sheikh! 🎆🌊\nStarten Sie 2027 im 22–24°C warmen Roten Meer (5-mm-Anzüge): Starter-Kits ab {$pIntroShore1} (Hausriff) / {$pIntroBoat1} (Yacht), PADI OWD {$pOwd}, VIP-Vorteile (<6 Mon. kein Check-Dive, ab 11. TG €30, 0 € Anzahlung).\nZur 2027-Kampagne & Challenge: {$base}/new-year-2027" . $waLineEn,
            'fr' => "Bonne année 2027 de la part de Lara et Sea College Dive Club à Charm el-Cheikh ! 🎆🌊\nCélébrez 2027 en mer Rouge (22–24°C l’hiver, combinaisons 5 mm) : kits de démarrage dès {$pIntroShore1} (récif) / {$pIntroBoat1} (yacht), PADI Open Water {$pOwd}, avantages VIP (<6 mois sans check dive, €30 dès la 11e plongée, 0 € d’acompte).\nRejoignez #SeaCollege2027 : {$base}/new-year-2027" . $waLineEn,
            'es' => "¡Feliz Año Nuevo 2027 de parte de Lara y Sea College Dive Club en Sharm El Sheikh! 🎆🌊\nCelebra 2027 en las cálidas aguas del Mar Rojo (22–24 °C en invierno, trajes de 5 mm): kits de inicio desde {$pIntroShore1} (orilla) / {$pIntroBoat1} (yate), curso PADI Open Water {$pOwd} y ventajas VIP (<6 meses sin check dive, €30 desde la 11.ª inmersión y €0 de depósito).\nÚnete al reto #SeaCollege2027 aquí: {$base}/new-year-2027" . $waLineEn,
            'zh' => "2027 新年快乐！我是埃及沙姆沙伊赫 Sea College Dive Club 的客服 Lara 🎆🌊\n冬季红海 22–24°C（配备 5mm 保暖湿衣），邀全球潜友共迎 2027：新年入门套装 €30 起（游艇 {$pIntroBoat1}），中文教材 PADI OW {$pOwd}，老客户 6 个月内有潜记免测潜且第 11 潜起仅 €30/潜（€0 定金，无虚假折扣）。\n参与 2027 新年许愿池：{$base}/new-year-2027" . $waLineEn,
            default => "Happy New Year 2027" . ($firstName ? ", {$firstName}" : "") . "! This is Lara at Sea College Dive Club in Sharm El Sheikh 🎆🌊\nCelebrate 2027 in warm 22–24°C Red Sea waters (5mm wetsuits stocked) with zero fake discounts and €0 deposit: Start-the-Year-Right Kits from {$pIntroShore1} (House Reef) / {$pIntroBoat1} (Yacht), PADI Open Water {$pOwd}, plus VIP perks (<6m logged skips Check Dive & 11th+ dives drop to €30).\nJoin our #SeaCollege2027 challenge & poll here: {$base}/new-year-2027" . $waLineEn,
        };
        return ['should_reply' => true, 'lang' => $lang, 'intent' => $intent, 'urgent_human' => false, 'reply' => $nyReply];
    }

    if ($lang === 'ar') {
        $reply = match ($intent) {
            'beginner' => "أهلاً بك في Sea College Dive Club بشرم الشيخ! معك لارا 🌊\nللمبتدئين بدون أي خبرة سابقة مع مدرب خاص: غطسة الشاطئ {$pIntroShore1}، أو رحلة يخت شاملة الغداء والمعدات وتذكرة المحمية مع غطسة تعريفية {$pIntroBoat1} (غطستان {$pIntroBoat2})، ورحلة سنوركلينج وايت آيلاند {$pSnorkel}.\nما هو موعد زيارتك واسم الفندق وعدد الأفراد؟\n{$base}/prices#dive-calculator" . $waLineAr,
            'courses' => "أهلاً بك في Sea College Dive Club (مركز بادي PADI 5 نجوم بشرم الشيخ)! معك لارا 🤿\nدورة PADI Open Water بـ {$pOwd}، ودورة Advanced بـ {$pAowd}، وباقة OWD+Nitrox (Stars) بـ {$pStars}، وباقة OWD+AOWD (Mega) بـ {$pMega}.\nمتى تصلون إلى شرم الشيخ وكم عدد الأفراد؟\n{$base}/diving-courses-sharm-el-sheikh" . $waLineAr,
            'certified' => "أهلاً بك في Sea College Dive Club بشرم الشيخ! معك لارا 🤿\nللغواصين المعتمدين (حد أقصى 4 غواصين لكل مرشد): غطستان {$pDive2}، 6 غطسات {$pDive6}، 10 غطسات {$pDive10}، وحطام Thistlegorm +{$pThistle}.\nما هي تواريخ رحلتك ومستوى شهادتك واسم الفندق؟\n{$base}/prices#dive-calculator" . $waLineAr,
            'private_boat' => "أهلاً بك في Sea College Dive Club! معك لارا 🛥️\nتبدأ اليخوت الخاصة VIP من {$pBoat10} (1–5 ضيوف) أو {$pBoat6_10} (6–10 ضيوف)، واللانشات السريعة من €75 إلى رأس محمد أو تيران.\nما هو التاريخ المطلوب وعدد الضيوف؟\n{$base}/snorkeling-and-boats-sharm-el-sheikh" . $waLineAr,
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
        if (str_contains($lowMsg, 'email') || str_contains($lowMsg, 'e-mail') || str_contains($lowMsg, 'whatsapp') || str_contains($lowMsg, 'telegram') || str_contains($lowMsg, 'phone')) {
            $reply = "{$hi}\nOur official reservations email is {$resEmail}, direct WhatsApp & phone is {$waDisp} ({$waUrl}), and Telegram is {$tgUrl}{$dualSayed}. Let me know how I can help!";
            return $wrapEsc(['should_reply' => true, 'lang' => $lang, 'intent' => $intent, 'urgent_human' => false, 'reply' => $reply]);
        }
        $lowMsgNorm = str_replace(["\u{2019}", "\u{2018}", "\u{02BC}", "\u{2032}", "\u{FF07}"], "'", $lowMsg);
        $negStrippedMsg = lara_strip_negated_diving_phrases($lowMsgNorm);
        $strippedMsg = lara_strip_dive_brand_nouns($negStrippedMsg);
        $hasPositiveDive = (bool) preg_match('/(?:\b(?:scuba|dives?|diving|divers?|padi|ssi|owd|aowd|dsd|intro|certified|thistlegorm|wreck|plong[ée]e?s?|immersion[ei]|buceo|nurkow\w*)\b|tauch(?:en|gang|kurs)\w*|дайв\w*|погруж\w*|غوص|غطس\w*|潜水(?!面镜))/iu', $strippedMsg);
        $hasNonDiveCtx = ($negStrippedMsg !== $lowMsgNorm)
            || (bool) preg_match('/(?:\b(?:safari|overland|quad|cairo|(?:le|au|du)\s+caire|(?:il|al|dal|el|del)\s+cairo|luxor|louxor|snorkell?ing|snorkel\w*|esn[óo]rquel\w*|snurkow\w*|schnorchel\w*|white\s+island|wei(?:ß|ss)e[nr]?\s+insel|[îi]le\s+blanche|isola\s+bianca|isla\s+blanca|private\s+boat|private\s+yacht|private\s+speedboat|bateaux?\s+priv[ée]e?s?|affr[èée]t\w*)\b|сноркл\w*|سنوركل\w*|浮潜|包船)/iu', $lowMsgNorm);
        $mentionsCheckinForm = (bool) preg_match('/\b(check[- ]?in|medical\s+form|waiver)\b/iu', $lowMsgNorm);
        $asksDiverCheckin = $mentionsCheckinForm && ($hasPositiveDive || !$hasNonDiveCtx);
        if ($asksDiverCheckin) {
            $reply = "{$hi}\nFor confirmed diving bookings, you can submit your diver check-in, gear sizes, and medical waiver anytime here: {$base}/check-in" . $waLineEn;
        } elseif ($mentionsCheckinForm) {
            $reply = "{$hi}\nOnline diver check-in and medical forms are only needed for confirmed scuba diving trips — for snorkeling, private boat lounging, or excursions, just bring a photo of your passport!\n{$base}/prices#dive-calculator" . $waLineEn;
        } else {
            $reply = "{$hi}\nAll official prices are in EUR (€0 online deposit), and you can pay in EUR, USD, GBP, or EGP (cash or card) on arrival at the official bank exchange rate.\n{$base}/prices#dive-calculator" . $waLineEn;
        }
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
 * When `$dmDelivered === false` (or via `public_reply_no_dm`), public reply never falsely claims a DM was sent.
 *
 * @return array{should_reply:bool,lang:string,intent:string,public_reply:string,public_reply_no_dm:string,private_dm:string}
 */
function lara_generate_comment_reply(string $commentText, string $platform = 'facebook', string $authorName = '', string $postContext = '', bool $dmDelivered = true): array
{
    $trim = trim($commentText);
    if ($trim === '' || lara_should_skip_message($trim)) {
        return ['should_reply' => false, 'lang' => 'en', 'intent' => 'skip', 'public_reply' => '', 'public_reply_no_dm' => '', 'private_dm' => ''];
    }

    // Ignore pure @mention tags with no question (e.g. "@friend1 @friend2" or "@followers")
    $withoutMentions = trim((string) preg_replace('/@[a-zA-Z0-9._-]+/u', '', $trim));
    if ($withoutMentions === '' || preg_replace('/[^\p{L}\p{N}]+/u', '', $withoutMentions) === '') {
        return ['should_reply' => false, 'lang' => 'en', 'intent' => 'skip', 'public_reply' => '', 'public_reply_no_dm' => '', 'private_dm' => ''];
    }

    $lang   = lara_detect_language($trim);
    $intent = lara_classify_intent($trim);
    $first  = trim(explode(' ', trim($authorName))[0] ?? '');
    if (preg_match('/[._0-9]/', $first)) {
        $first = '';
    }
    $base   = rtrim(SITE_URL, '/') . lara_lang_prefix($lang);
    $waDisp = defined('WHATSAPP_DISPLAY') ? WHATSAPP_DISPLAY : '+20 10 33991525';
    $waUrl  = 'https://wa.me/' . (defined('WHATSAPP_NUMBER') ? WHATSAPP_NUMBER : '201033991525');

    // If the comment asks about a private boat in the 24 Dec – 10 Jan peak holiday window, answer directly with M/Y Nizar €850!
    if (lara_is_peak_holiday_private_boat_inquiry($trim, '', ['subject' => $postContext])) {
        $nizarMsg = lara_enforce_operational_guardrails(lara_peak_holiday_nizar_message($lang, true), $trim, $lang);
        return [
            'should_reply'       => true,
            'lang'               => $lang,
            'intent'             => 'private_boat',
            'public_reply'       => $nizarMsg,
            'public_reply_no_dm' => $nizarMsg,
            'private_dm'         => $nizarMsg,
        ];
    }

    $pIntroShore1 = lara_eur('dsd-quick-reef', 30);
    $pDive2       = lara_eur('dive-2', 85);
    $pOwd         = lara_eur('owd', 400);
    $pSnorkel     = lara_eur('snork-ras-adult', 55);

    $hi = $first !== '' ? "{$first}" : '';
    $publicByLangDm = [
        'ar' => ($hi !== '' ? "أهلاً {$hi}! " : 'أهلاً بك! ') . "🌊 منورنا في Sea College Dive Club (شرم الشيخ)! الغطسة التعريفية تبدأ من {$pIntroShore1} ورحلات يخت رأس محمد/الجزيرة البيضاء {$pSnorkel} شامل الغداء والانتقالات وتذكرة المحمية بدون أي رسوم مخفية. بعتنالك كل التفاصيل في الرسايل الخاصة، أو كلمنا واتساب مباشرة: {$waDisp} 🤿",
        'it' => ($hi !== '' ? "Ciao {$hi}! " : 'Ciao! ') . "🌊 Benvenuto a Sea College Dive Club (PADI 5★, Sharm)! Battesimo sub da {$pIntroShore1}, immersioni brevettati da {$pDive2} (max 4 sub per guida) e yacht White Island {$pSnorkel} tutto incluso. Ti abbiamo inviato i dettagli in DM — o scrivici su WhatsApp: {$waDisp} 🤿",
        'ru' => ($hi !== '' ? "Здравствуйте, {$hi}! " : 'Здравствуйте! ') . "🌊 Sea College Dive Club (PADI 5★, Шарм)! Пробное погружение от {$pIntroShore1}, дайвинг для сертифицированных от {$pDive2} (макс. 4 дайвера на гида), яхта Белый остров {$pSnorkel} всё включено. Отправили подробности в личные сообщения, или пишите в WhatsApp: {$waDisp} 🤿",
        'de' => ($hi !== '' ? "Hallo {$hi}! " : 'Hallo! ') . "🌊 Willkommen beim Sea College Dive Club (PADI 5★, Sharm)! Schnuppertauchen ab {$pIntroShore1}, Tauchpakete ab {$pDive2} (max. 4 Taucher/Guide), White Island Boot {$pSnorkel} all-inclusive. Alle Details sind gerade per DM raus — oder direkt per WhatsApp: {$waDisp} 🤿",
        'fr' => ($hi !== '' ? "Bonjour {$hi} ! " : 'Bonjour ! ') . "🌊 Bienvenue chez Sea College Dive Club (PADI 5★, Sharm) ! Baptême dès {$pIntroShore1}, plongées certifiées dès {$pDive2} (max 4 plongeurs/guide), yacht Île Blanche {$pSnorkel} tout compris. Détails envoyés en MP, ou WhatsApp : {$waDisp} 🤿",
        'pl' => ($hi !== '' ? "Cześć {$hi}! " : 'Cześć! ') . "🌊 Sea College Dive Club (PADI 5★, Sharm)! Intro nurkowanie od {$pIntroShore1}, nurkowania certyfikowane od {$pDive2} (maks. 4 osoby na przewodnika), jacht White Island {$pSnorkel} all-inclusive. Szczegóły wysłaliśmy w wiadomości prywatnej lub WhatsApp: {$waDisp} 🤿",
        'zh' => ($hi !== '' ? "您好 {$hi}！" : '您好！') . "🌊 欢迎联系沙姆沙伊赫 Sea College Dive Club（PADI 五星度假村）！体验潜水 {$pIntroShore1} 起，持证潜水 {$pDive2} 起（每名教练最多带4人），白岛游艇一价全包 {$pSnorkel}。详情已私信发送，或直接加 WhatsApp：{$waDisp} 🤿",
        'es' => ($hi !== '' ? "¡Hola {$hi}! " : '¡Hola! ') . "🌊 ¡Bienvenido a Sea College Dive Club (PADI 5★, Sharm)! Bautizo desde {$pIntroShore1}, buceo certificado desde {$pDive2} (máx. 4 buzos/guía) y yate White Island {$pSnorkel} todo incluido. Te enviamos los detalles por mensaje privado o escríbenos por WhatsApp: {$waDisp} 🤿",
    ];
    $publicByLangNoDm = [
        'ar' => ($hi !== '' ? "أهلاً {$hi}! " : 'أهلاً بك! ') . "🌊 منورنا في Sea College Dive Club (شرم الشيخ)! الغطسة التعريفية تبدأ من {$pIntroShore1} ورحلات يخت رأس محمد/الجزيرة البيضاء {$pSnorkel} شامل الغداء والانتقالات وتذكرة المحمية بدون أي رسوم مخفية. احجز أو استفسر مباشرة عبر الموقع {$base}/prices#dive-calculator أو واتساب لارا: {$waUrl} 🤿",
        'it' => ($hi !== '' ? "Ciao {$hi}! " : 'Ciao! ') . "🌊 Benvenuto a Sea College Dive Club (PADI 5★, Sharm)! Battesimo sub da {$pIntroShore1}, immersioni brevettati da {$pDive2} (max 4 sub per guida) e yacht White Island {$pSnorkel} tutto incluso. Scopri tutti i prezzi su {$base}/prices#dive-calculator o scrivici su WhatsApp: {$waUrl} 🤿",
        'ru' => ($hi !== '' ? "Здравствуйте, {$hi}! " : 'Здравствуйте! ') . "🌊 Sea College Dive Club (PADI 5★, Шарм)! Пробное погружение от {$pIntroShore1}, дайвинг для сертифицированных от {$pDive2} (макс. 4 дайвера на гида), яхта Белый остров {$pSnorkel} всё включено. Все пакеты: {$base}/prices#dive-calculator или пишите в WhatsApp: {$waUrl} 🤿",
        'de' => ($hi !== '' ? "Hallo {$hi}! " : 'Hallo! ') . "🌊 Willkommen beim Sea College Dive Club (PADI 5★, Sharm)! Schnuppertauchen ab {$pIntroShore1}, Tauchpakete ab {$pDive2} (max. 4 Taucher/Guide), White Island Boot {$pSnorkel} all-inclusive. Alle Preise: {$base}/prices#dive-calculator oder direkt per WhatsApp: {$waUrl} 🤿",
        'fr' => ($hi !== '' ? "Bonjour {$hi} ! " : 'Bonjour ! ') . "🌊 Bienvenue chez Sea College Dive Club (PADI 5★, Sharm) ! Baptême dès {$pIntroShore1}, plongées certifiées dès {$pDive2} (max 4 plongeurs/guide), yacht Île Blanche {$pSnorkel} tout compris. Tarifs : {$base}/prices#dive-calculator ou WhatsApp : {$waUrl} 🤿",
        'pl' => ($hi !== '' ? "Cześć {$hi}! " : 'Cześć! ') . "🌊 Sea College Dive Club (PADI 5★, Sharm)! Intro nurkowanie od {$pIntroShore1}, nurkowania certyfikowane od {$pDive2} (maks. 4 osoby na przewodnika), jacht White Island {$pSnorkel} all-inclusive. Cennik: {$base}/prices#dive-calculator lub WhatsApp: {$waUrl} 🤿",
        'zh' => ($hi !== '' ? "您好 {$hi}！" : '您好！') . "🌊 欢迎联系沙姆沙伊赫 Sea College Dive Club（PADI 五星度假村）！体验潜水 {$pIntroShore1} 起，持证潜水 {$pDive2} 起（每名教练最多带4人），白岛游艇一价全包 {$pSnorkel}。官网价格：{$base}/prices#dive-calculator 或直接加 WhatsApp：{$waUrl} 🤿",
        'es' => ($hi !== '' ? "¡Hola {$hi}! " : '¡Hola! ') . "🌊 ¡Bienvenido a Sea College Dive Club (PADI 5★, Sharm)! Bautizo desde {$pIntroShore1}, buceo certificado desde {$pDive2} (máx. 4 buzos/guía) y yate White Island {$pSnorkel} todo incluido. Precios en {$base}/prices#dive-calculator o escríbenos por WhatsApp: {$waUrl} 🤿",
    ];
    $publicReplyDm = $publicByLangDm[$lang] ?? (
        ($hi !== '' ? "Hi {$hi}! " : 'Hi! ')
        . "🌊 Welcome to Sea College Dive Club (PADI 5★, Sharm El Sheikh)! Intro dives start from {$pIntroShore1}, certified boat dives from {$pDive2} (max 4 divers/guide), PADI Open Water {$pOwd}, and White Island snorkeling yacht {$pSnorkel} all-inclusive — zero hidden fees! We just sent you the full details in your DMs, or message us on WhatsApp: {$waDisp} 🤿"
    );
    $publicReplyNoDm = $publicByLangNoDm[$lang] ?? (
        ($hi !== '' ? "Hi {$hi}! " : 'Hi! ')
        . "🌊 Welcome to Sea College Dive Club (PADI 5★, Sharm El Sheikh)! Intro dives start from {$pIntroShore1}, certified boat dives from {$pDive2} (max 4 divers/guide), PADI Open Water {$pOwd}, and White Island snorkeling yacht {$pSnorkel} all-inclusive — zero hidden fees! View packages at {$base}/prices#dive-calculator or message Lara on WhatsApp: {$waUrl} 🤿"
    );
    $publicReplyDm   = lara_enforce_operational_guardrails($publicReplyDm, $trim, $lang);
    $publicReplyNoDm = lara_enforce_operational_guardrails($publicReplyNoDm, $trim, $lang);
    $selectedPublic  = $dmDelivered ? $publicReplyDm : $publicReplyNoDm;

    $dmPrompt = $postContext !== '' ? "[Comment on {$platform} ad/post: {$postContext}] {$trim}" : $trim;
    $dmPlan   = lara_generate_reply($dmPrompt, $platform === 'instagram' ? 'instagram' : 'messenger', $authorName, []);
    $privateDm = !empty($dmPlan['reply']) ? (string) $dmPlan['reply'] : ($publicReplyNoDm . "\n{$base}/prices#dive-calculator");
    $privateDm = lara_enforce_operational_guardrails($privateDm, $trim, $lang);

    return [
        'should_reply'       => true,
        'lang'               => $lang,
        'intent'             => $intent,
        'public_reply'       => $selectedPublic,
        'public_reply_no_dm' => $publicReplyNoDm,
        'private_dm'         => $privateDm,
    ];
}
