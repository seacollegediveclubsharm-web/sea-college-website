<?php
/**
 * Sea College Dive Club — Evergreen SEO & AEO Red Sea Diving Guides (`en` + `ar` base).
 * Additional languages (`de`, `it`, `fr`, `pl`, `ru`, `zh`) live in `data/i18n/{lang}/guides.php`.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/cms_bridge.php';

return sc_cms_apply_guides([
    /* ======================================================================
     * 1. BEST TIME TO DIVE SHARM EL SHEIKH
     * ====================================================================== */
    'best-time-to-dive-sharm-el-sheikh' => [
        'slug' => 'best-time-to-dive-sharm-el-sheikh',
        'img' => 'images/sea-college-dive-club-sharm-el-sheikh-group-boat-dive-red-sea-divers.jpg',
        'read_min' => 6,
        'updated' => '2026-11-20',
        'related_ids' => ['dive-6', 'owd', 'snork-ras-adult', 'dsd-2-boat'],
        'en' => [
            'badge' => 'Seasonal Guide',
            'title' => 'Best Time to Scuba Dive in Sharm El Sheikh: Month-by-Month Red Sea Guide',
            'meta_title' => 'Best Time to Dive Sharm El Sheikh | Water Temp & Seasons',
            'meta_desc' => 'Plan your Red Sea dive trip with month-by-month Sharm El Sheikh water temperatures (22–29 °C), 20–40 m visibility, wetsuit advice and shark seasons.',
            'excerpt' => 'Compare Red Sea water temperatures (22–29 °C), 20–40 m visibility, wetsuit thicknesses and pelagic marine life across all 12 months in Sharm El Sheikh.',
            'aeo_answer' => 'Sharm El Sheikh is a year-round Red Sea diving destination with 20–40 m visibility in every season, while April to June and September to November offer the ideal balance of 24–28 °C water and 26–32 °C air temperatures. July and August bring the warmest 28–29 °C water and dawn hammerhead shark sightings at Jackson Reef, whereas January to March dips to 22–23 °C with uncrowded coral walls. Certified 6-dive packages at Sea College Dive Club cost €210 (€35/dive), and PADI Open Water courses are €400.',
            'key_facts' => [
                ['Peak Shoulder Months', 'April–June & September–November (24–28 °C water)'],
                ['Warmest Sea Months', 'July–September (28–29 °C, 3 mm shorty or full suit)'],
                ['Coolest Winter Water', 'January–March (22–23 °C, 5 mm full wetsuit + hood/vest)'],
                ['Underwater Visibility', '20–40 m year-round (peaking 30–40 m in Sep–Nov)'],
                ['Hammerhead & Pelagic Peak', 'June–September at Shark Reef & Jackson Reef (Tiran)'],
                ['Reference Dive Pricing', '6 Dives €210 (€35/dive) · Intro Boat €100 · OWD €400'],
            ],
            'sections' => [
                [
                    'h2' => 'Spring & Autumn: Sharm El Sheikh’s Golden Diving Windows',
                    'p' => 'From April to June and again from September through November, South Sinai enjoys mild surface breezes, sunny 26–34 °C afternoons and silky Red Sea water between 24 °C and 28 °C. Crossing the Gulf of Suez to the SS Thistlegorm or cruising out to Ras Mohammed feels effortless, and autumn brings the clearest 30–40 m visibility of the year.',
                    'bullets' => [
                        'April–May (24–25 °C water): spring plankton blooms draw eagle rays, turtles and occasional whale sharks.',
                        'September–October (27–28 °C water): bath-warm sea after summer with crystal-clear 35 m+ drop-offs.',
                        'November (26 °C air & water): ideal thermal comfort for 3.5-day PADI Open Water (€400) training.',
                        'Book 6-dive (€210) or 10-dive (€350) packages at least 72 hours ahead to lock in direct online rates.',
                    ],
                ],
                [
                    'h2' => 'Summer Pelagics vs. Quiet Winter Sun Escapes',
                    'p' => 'Summer (June to August) heats the surface to 35–37 °C while the Red Sea reaches a tropical 27–29 °C — perfect for families, kids’ Bubblemaker sessions (€70), night dives and massive spawning schools of snappers, barracuda and jacks at Shark & Yolanda Reef. Winter (December to March) stays bright and dry on deck at 22–25 °C with 22–24 °C water and blissfully quiet mooring buoys.',
                    'bullets' => [
                        'July–August dawn Zodiac runs (€70 supplement) target scalloped hammerheads off Jackson Reef in Tiran.',
                        'Summer boat decks stay breezy at sea; full-day boats (€10/day supplement) include shaded salons, lunch and cold drinks.',
                        'January–February offers crisp 25–35 m winter clarity and short flight times from Europe with zero jet lag.',
                        'Al Montazah House Reef stays sheltered from northern winter breezes for calm check dives (€25) and courses.',
                    ],
                ],
                [
                    'h2' => 'What Wetsuit to Pack or Rent Each Season',
                    'p' => 'Even in mid-summer, conducting two or three 50-minute boat dives a day cools your core faster than casual swimming. Packing or renting the right neoprene thickness keeps air consumption low and post-dive surface intervals comfortable on our motor yachts.',
                    'bullets' => [
                        'December–April (22–24 °C): 5 mm full-length wetsuit plus an optional hooded vest and windproof jacket for boat rides.',
                        'May–June & October–November (25–27 °C): 5 mm full suit for multi-dive packages, or 3 mm full suit if you run warm.',
                        'July–September (28–29 °C): 3 mm shorty or 3 mm full suit for UV and fire-coral protection.',
                        'Travel light: serviced 3 mm/5 mm wetsuits rent for €10/day (or full scuba set for €25/day) at Sea College.',
                    ],
                ],
            ],
            'faqs' => [
                [
                    'q' => 'Is the Red Sea in Sharm El Sheikh warm enough to dive in winter?',
                    'a' => 'Yes. Water temperatures never drop below 22 °C (even in February), with 25–35 m visibility and sunny 22–25 °C daytime air. Wearing a 5 mm full wetsuit (€10/day rental at Sea College) keeps certified divers and course students comfortable across two or three daily dives.',
                ],
                [
                    'q' => 'Which months are best for seeing sharks and big fish in Sharm El Sheikh?',
                    'a' => 'June through September is prime pelagic season: giant schools of Bohar snappers, barracuda and jackfish gather on Shark Reef in Ras Mohammed, while early-morning Zodiac dives at Jackson Reef (Straits of Tiran) offer the best chance of spotting hammerhead sharks.',
                ],
                [
                    'q' => 'Do winds ever cancel boat diving trips in Sharm El Sheikh?',
                    'a' => 'Rarely. Because South Sinai’s coastline faces southeast with sheltered bays, lagoons in Tiran and our beachfront Al Montazah House Reef right outside Cyrene Sharm, Sea College operates diving 365 days a year even on breezy winter afternoons.',
                ],
            ],
        ],
        'ar' => [
            'badge' => 'دليل المواسم والطقس',
            'title' => 'أفضل وقت للغوص في شرم الشيخ: دليل حرارة البحر الأحمر والمواسم شهرًا بشهر',
            'meta_title' => 'أفضل وقت للغوص في شرم الشيخ | حرارة المياه والمواسم',
            'meta_desc' => 'تعرّف على أفضل شهور الغوص في شرم الشيخ طوال العام: درجات حرارة البحر الأحمر (22–29°م)، مدى الرؤية (20–40م)، سُمك بدلة الغوص ومواسم الأسماك الكبيرة.',
            'excerpt' => 'دليل شامل لمقارنة حرارة مياه البحر الأحمر (22–29°م)، صفاء الرؤية (20–40م)، اختيار بدلة الغوص ومواسم الكائنات البحرية طوال 12 شهرًا في شرم الشيخ.',
            'aeo_answer' => 'تُعد شرم الشيخ وجهة غوص مثالية طوال العام برؤية مائية تتراوح بين 20 و40 مترًا في كل الفصول، وتبرز فترتا أبريل–يونيو وسبتمبر–نوفمبر كأفضل المواسم بفضل مياه دافئة (24–28°م) وطقس معتدل (26–32°م). يتميز شهرا يوليو وأغسطس بأدفأ مياه (28–29°م) وموسم قرش المطرقة فجرًا في جاكسون ريف، بينما تنخفض الحرارة شتاءً (يناير–مارس) إلى 22–23°م مع هدوء المواقع وصفائها. تبدأ باقة 6 غطسات للمعتمدين في Sea College من 210€ (35€ للغطسة) ودورة Open Water بـ 400€.',
            'key_facts' => [
                ['أفضل الشهور المعتدلة', 'أبريل–يونيو وسبتمبر–نوفمبر (حرارة الماء 24–28°م)'],
                ['أدفأ شهور البحر', 'يوليو–سبتمبر (28–29°م — بدلة قصيرة أو كاملة 3 مم)'],
                ['أبرد شهور الشتاء', 'يناير–مارس (22–23°م — بدلة كاملة 5 مم)'],
                ['مدى الرؤية تحت الماء', '20–40 مترًا طوال العام (تصل إلى 30–40م في الخريف)'],
                ['موسم القروش والأسراب الضخمة', 'يونيو–سبتمبر في شارك ريف برأس محمد وجاكسون ريف بتيران'],
                ['أسعار الغوص المرجعية', 'باقة 6 غطسات 210€ (35€/غطسة) · غطستا قارب تجريبية 100€ · OWD بـ 400€'],
            ],
            'sections' => [
                [
                    'h2' => 'الربيع والخريف: الموسم الذهبي للغوص في جنوب سيناء',
                    'p' => 'من أبريل حتى يونيو ومن سبتمبر حتى نوفمبر، تنعم شرم الشيخ بنسيم بحري لطيف ونهار مشمس (26–34°م) ومياه دافئة بين 24°م و28°م. تكون رحلات اليخوت إلى محمية رأس محمد أو عبور خليج السويس نحو حطام ثيستلجورم مريحة للغاية، ويسجل الخريف أعلى معدلات صفاء الرؤية (30–40 مترًا).',
                    'bullets' => [
                        'أبريل–مايو (ماء 24–25°م): ازدهار العوالق الربيعية يجذب أسماك الراي النسر والسلاحف وفرص رؤية القرش الحوتي.',
                        'سبتمبر–أكتوبر (ماء 27–28°م): يحتفظ البحر بدفء الصيف مع صفاء استثنائي يتجاوز 35 مترًا عند الجدران المرجانية.',
                        'نوفمبر (26°م للهواء والماء): توازن حراري مثالي لإتمام دورة PADI Open Water (400€ خلال 3–3.5 أيام).',
                        'احجز باقة 6 غطسات (210€) أو 10 غطسات (350€) أونلاين قبل 72 ساعة للاستفادة من الأسعار المباشرة.',
                    ],
                ],
                [
                    'h2' => 'أسراب الصيف الضخمة مقابل هدوء وشمس الشتاء الدافئة',
                    'p' => 'في الصيف (يونيو–أغسطس) تصل حرارة المياه إلى 27–29°م، ما يجعله مثاليًا للعائلات ودورات الأطفال Bubblemaker (70€) والغطس الليلي ومشاهدة أسراب الباراكودا والنهاش في شارك ويولاندا ريف. أما الشتاء (ديسمبر–مارس) فيمنحك شمسًا مشرقة (22–25°م) ومياهًا صافية (22–24°م) وشعابًا مرجانية خالية من الزحام.',
                    'bullets' => [
                        'يوليو–أغسطس: رحلات الزودياك المبكرة فجرًا (+70€) تتيح أفضل فرصة لرؤية قرش المطرقة عند جاكسون ريف.',
                        'يخوت اليوم الكامل (+10€ رسوم قارب يومية) توفر صالونات مظللة وغداء بوفيه طازجًا ومشروبات باردة.',
                        'يناير–فبراير: رؤية شتوية نقية (25–35م) مع أجواء هادئة لعشاق التصوير تحت الماء.',
                        'الشعاب المنزلية بالمنتزه محمية طبيعيًا من رياح الشتاء الشمالية لإجراء الغطسات التنشيطية (25€) والدورات.',
                    ],
                ],
                [
                    'h2' => 'ما سُمك بدلة الغوص المناسبة لكل فصل؟',
                    'p' => 'حتى في الصيف، يؤدي تنفيذ غطستين أو ثلاث غطسات يوميًا لمدة 50 دقيقة لكل غطسة إلى فقدان حرارة الجسم أسرع من السباحة العادية. اختيار البدلة المناسبة يقلل استهلاك الهواء ويمنحك راحة تامة طوال اليوم.',
                    'bullets' => [
                        'ديسمبر–أبريل (22–24°م): بدلة غوص كاملة 5 مم مع سترة إضافية اختيارية وجاكيت خفيف ضد الهواء على القارب.',
                        'مايو–يونيو وأكتوبر–نوفمبر (25–27°م): بدلة كاملة 5 مم لباقات الغوص المتتالية أو 3 مم كاملة.',
                        'يوليو–سبتمبر (28–29°م): بدلة قصيرة 3 مم أو كاملة خفيفة للحماية من الشمس والمرجان الناري.',
                        'سافر بخفة: نوفر تأجير بدلات غوص معقمة بـ 10€ يوميًا (أو طقم معدات كامل بـ 25€ يوميًا) في مركزنا.',
                    ],
                ],
            ],
            'faqs' => [
                [
                    'q' => 'هل مياه شرم الشيخ دافئة بما يكفي للغوص في الشتاء؟',
                    'a' => 'نعم بالتأكيد؛ لا تقل حرارة البحر الأحمر في شرم الشيخ عن 22°م حتى في شهر فبراير، مع نهار مشمس (22–25°م) ورؤية ممتازة. ارتداء بدلة غوص كاملة 5 مم (متاحة للإيجار بـ 10€ يوميًا) يضمن دفئًا مريحًا طوال اليوم.',
                ],
                [
                    'q' => 'ما هي أفضل شهور مشاهدة القروش والأسماك الكبيرة في شرم الشيخ؟',
                    'a' => 'تمتد ذروة موسم الأسماك الكبيرة من يونيو إلى سبتمبر؛ حيث تتجمع أسراب النهاش والباراكودا والبياض بأعداد هائلة في شارك ريف برأس محمد، وتنشط أسماك قرش المطرقة فجرًا عند جاكسون ريف في مضيق تيران.',
                ],
                [
                    'q' => 'هل تتوقف رحلات الغوص في شرم الشيخ بسبب الرياح؟',
                    'a' => 'نادرًا جدًا؛ فموقع سواحل شرم الشيخ المحمي وبحيرات تيران والشعاب المنزلية الهادئة أمام مركزنا في المنتزه (سيرين شرم) يسمح بتشغيل رحلات الغوص والدورات على مدار 365 يومًا في السنة.',
                ],
            ],
        ],
    ],

    /* ======================================================================
     * 2. RAS MOHAMMED VS TIRAN ISLAND DIVING
     * ====================================================================== */
    'ras-mohammed-vs-tiran-island-diving' => [
        'slug' => 'ras-mohammed-vs-tiran-island-diving',
        'img' => 'images/sea-college-dive-club-sharm-el-sheikh-tiran-island-suzuki-speedboat-nov2026.jpg',
        'read_min' => 7,
        'updated' => '2026-11-20',
        'related_ids' => ['dive-6', 'dive-10', 'snork-ras-adult', 'speed-2h'],
        'en' => [
            'badge' => 'Dive Site Comparison',
            'title' => 'Ras Mohammed vs. Straits of Tiran: Which Sharm El Sheikh Dive Zone Is Best?',
            'meta_title' => 'Ras Mohammed vs Tiran Island Diving | Sharm Reef Guide',
            'meta_desc' => 'Compare Ras Mohammed National Park and Straits of Tiran diving in Sharm El Sheikh: Shark & Yolanda vs Jackson & Thomas Reefs, depths, currents and boat fees.',
            'excerpt' => 'Shark & Yolanda Reef or Jackson, Thomas & Gordon? Compare topography, currents, marine life and boat transfer times between Sharm’s two flagship marine parks.',
            'aeo_answer' => 'Ras Mohammed National Park (south of Sharm El Sheikh) is famous for sheer 700 m pelagic drop-offs, massive summer fish schools, caverns at Jackfish Alley and the 1980 Yolanda wreck, while the Straits of Tiran (northeast off Al Montazah, just 15–25 minutes from Sea College Dive Club) excels at vibrant soft-coral walls, drift dives across Jackson, Woodhouse, Thomas and Gordon Reefs, sea turtles and hammerhead sharks. A 3-day 6-dive package (€210, plus €10/day boat and €5/day park fees) lets certified divers experience both.',
            'key_facts' => [
                ['Ras Mohammed Highlights', 'Shark & Yolanda Reef, Jackfish Alley, Anemone City, White Island'],
                ['Straits of Tiran Highlights', 'Jackson, Woodhouse, Thomas & Gordon Reefs + MV Lara Wreck'],
                ['Boat Run from Sea College', 'Tiran: 15–25 min from Al Montazah · Ras Mohammed: 50–75 min'],
                ['Skill Level & Depths', 'Snorkeling & Intro Boat (5–12 m) to OW/AOW Drifts (18–40 m)'],
                ['Daily Boat & Park Supplements', '€10/day Boat Supplement (incl. lunch & drinks) + €5/day Park Fee'],
                ['Recommended Multi-Day Plan', '6-Dive Package (€210 / 3 days) or 10-Dive Package (€350 / 5 days)'],
            ],
            'sections' => [
                [
                    'h2' => 'Ras Mohammed National Park: Dramatic Drop-Offs & Schooling Fish',
                    'p' => 'Declared Egypt’s first national park in 1983 at the very tip of the Sinai Peninsula, Ras Mohammed sits where nutrient-rich currents from the Gulf of Suez and Gulf of Aqaba collide. The result is explosive fish biomass, vertical cliff walls plunging past 700 m and sun-dappled sandy plateaus ideal for both drift divers and yacht snorkelers.',
                    'bullets' => [
                        'Shark & Yolanda Reef: start at Anemone City (12–18 m), drift along a vertical wall of purple soft corals, and finish among the famous British toilets and bathtubs of the 1980 Yolanda wreck.',
                        'Jackfish Alley & Eel Garden: sunlit caves at 6–14 m, swirling glassfish and sandy Garden Eel slopes.',
                        'Non-divers & families can join the full-day White Island & Ras Mohammed yacht cruise for €55/adult (€30/child, all-inclusive).',
                    ],
                ],
                [
                    'h2' => 'Straits of Tiran: Four Coral Seamounts Steps from Al Montazah',
                    'p' => 'Rising out of a 250–1,200 m deep channel between Sinai and Tiran Island, the four named reefs — Jackson, Woodhouse, Thomas and Gordon — lie directly offshore from Sea College’s Al Montazah base. That proximity means shorter boat crossings, calmer leeward lagoons for moorings and fast RIB speedboat access.',
                    'bullets' => [
                        'Jackson & Woodhouse Reefs: world-famous fire-coral walls, Hawksbill turtles, trevally and July–September dawn hammerheads.',
                        'Thomas & Gordon Reefs: colourful gorgonian fans, the deep Thomas Canyon (35 m+) and sunny shallow coral gardens beside Gordon’s steel drums (8–16 m).',
                        'Short on time? Charter a private 2-hour Suzuki speedboat to Tiran Island for €150 per boat (2 guests) or book a half-day Zodiac dive (+€50).',
                    ],
                ],
                [
                    'h2' => 'Which Should You Book — Or How to Combine Both?',
                    'p' => 'Choosing only one park means missing half of what makes Sharm El Sheikh legendary. If you only have a single boat day (2 Dives €85 + €10 boat + €5 park fee), pick Ras Mohammed in summer for huge fish schools or Tiran for shorter sailing and turtles. With 3 to 5 diving days, our captains rotate routes so you dive the best of both.',
                    'bullets' => [
                        'Beginners & snorkelers: Gordon South plateau (Tiran) and Jackfish Alley / White Island (Ras Mohammed) both offer sheltered 5–12 m lagoons.',
                        'Open Water divers (18 m): enjoy 90% of both parks; drift dives are briefed thoroughly with SMBs deployed by your PADI guide.',
                        '6-Dive (€210) and 10-Dive (€350) packages include 12L tanks, weights, PADI guide and free Sharm hotel transfers.',
                    ],
                ],
            ],
            'faqs' => [
                [
                    'q' => 'Is Ras Mohammed or Tiran Island better for beginners and snorkelers?',
                    'a' => 'Both have sheltered shallow lagoons! Tiran’s Gordon and Laguna reefs are only 15–25 minutes from Al Montazah (ideal if you dislike long boat rides), while Ras Mohammed pairs calm coral gardens with the famous knee-deep White Island sandbar (€55 full-day snorkeling boat or €100 2-dive Discover Scuba boat).',
                ],
                [
                    'q' => 'Are currents too strong for newly certified Open Water divers?',
                    'a' => 'No. Every reef in Ras Mohammed and Tiran has protected leeward moorings as well as drift sections. Our PADI guides match the dive plan and entry point to group experience and surface tide conditions every morning.',
                ],
                [
                    'q' => 'What marine park fees apply to Ras Mohammed and Tiran boat trips?',
                    'a' => 'Certified divers pay a €5 per-person daily Marine Park Fee plus a €10 daily Boat Trip Supplement (which includes freshly cooked buffet lunch, coffee, tea and soft drinks on full-day yachts). All-inclusive beginner boat dives (€70–€100) and snorkeling cruises (€55) already include park and boat fees.',
                ],
            ],
        ],
        'ar' => [
            'badge' => 'مقارنة مواقع الغوص',
            'title' => 'رأس محمد أم مضيق تيران؟ مقارنة شاملة لأشهر منطقتي غوص في شرم الشيخ',
            'meta_title' => 'مقارنة غوص رأس محمد وجزيرة تيران | دليل شرم الشيخ',
            'meta_desc' => 'قارن بالتفصيل بين الغوص في محمية رأس محمد ومضيق جزيرة تيران بشرم الشيخ: شارك ويولاندا مقابل جاكسون وتوماس ريف، الأعماق، التيارات ورسوم القوارب.',
            'excerpt' => 'شارك ويولاندا ريف أم جاكسون وتوماس وجوردون؟ قارن التضاريس المرجانية، التيارات، الكائنات البحرية ومدة الإبحار بين أشهر محميتين في شرم الشيخ.',
            'aeo_answer' => 'تشتهر محمية رأس محمد (جنوب شرم الشيخ) بالجدران العمودية السحيقة حتى 700م وأسراب الأسماك الصيفية الضخمة وكهوف جاك فيش آلي وحطام يولاندا، بينما يتألق مضيق تيران (شمال شرق المنتزه على بُعد 15–25 دقيقة فقط من Sea College) بحدائق المرجان اللين والغوص المنجرف عبر شعاب جاكسون وودهاوس وتوماس وجوردون مع السلاحف وقرش المطرقة. تتيح باقة 6 غطسات (210€ على 3 أيام + 10€ قارب و5€ محمية يوميًا) استكشاف المنطقتين معًا.',
            'key_facts' => [
                ['أبرز مواقع رأس محمد', 'شارك ويولاندا ريف، جاك فيش آلي، مدينة شقائق النعمان، الجزيرة البيضاء'],
                ['أبرز مواقع مضيق تيران', 'جاكسون، وودهاوس، توماس وجوردون ريف + حطام سفينة لارا'],
                ['زمن الإبحار من مركزنا', 'تيران: 15–25 دقيقة من المنتزه · رأس محمد: 50–75 دقيقة باليخت'],
                ['المستويات والأعماق', 'سنوركل وغطس تجريبي (5–12م) حتى غوص معتمد ومتقدم (18–40م)'],
                ['الرسوم اليومية للمعتمدين', '10€/يوم رسوم القارب (شاملة الغداء والمشروبات) + 5€/يوم رسوم المحمية'],
                ['الباقة المقترحة للجمع بينهما', 'باقة 6 غطسات (210€ / 3 أيام) أو باقة 10 غطسات (350€ / 5 أيام)'],
            ],
            'sections' => [
                [
                    'h2' => 'محمية رأس محمد: الجدران السحيقة وأسراب الأسماك العملاقة',
                    'p' => 'أُعلنت رأس محمد أول محمية وطنية في مصر عام 1983 عند التقاء خليجي السويس والعقبة بالبحر الأحمر المفتوح. هذا الموقع الفريد يغذي الشعاب بتيارات غنية تخلق كثافة أسماك مذهلة وجدرانًا مرجانية عمودية تهبط لأكثر من 700 متر إلى جانب هضاب رملية مضيئة.',
                    'bullets' => [
                        'شارك ويولاندا ريف: ابدأ عند مدينة شقائق النعمان (12–18م) وانجرف بمحاذاة جدار المرجان اللين الأرجواني وصولًا لحمولة سفينة يولاندا الشهيرة (1980).',
                        'جاك فيش آلي وإيل جاردن: أنفاق ضوئية ضحلة (6–14م) وأسماك زجاجية ومنحدرات رملية هادئة.',
                        'لغير الغواصين والعائلات: رحلة اليخت الكاملة للجزيرة البيضاء ورأس محمد بـ 55€ للبالغ (30€ للطفل شاملة الغداء والانتقالات ورسوم المحمية).',
                    ],
                ],
                [
                    'h2' => 'مضيق تيران: أربعة جبال مرجانية قبالة شاطئ المنتزه مباشرة',
                    'p' => 'ترتفع شعاب مضيق تيران الأربعة — جاكسون، وودهاوس، توماس، وجوردون — من قناة بحرية عميقة مباشرة قبالة منطقة المنتزه حيث يقع مركز Sea College. هذا القرب الجغرافي يعني وقت إبحار أقصر وبحيرات فيروزية هادئة للرسو ووصولًا فوريًا بالقوارب السريعة.',
                    'bullets' => [
                        'جاكسون وودهاوس ريف: جدران مرجان ناري مذهلة وسلاحف صقرية المنقار وأسماك قرش المطرقة فجرًا بين يوليو وسبتمبر.',
                        'توماس وجوردون ريف: مراوح بحرية عملاقة وأخدود توماس العميق وهضبة جوردون المشمسة الضحلة (8–16م).',
                        'تبحث عن الخصوصية والسرعة؟ استأجر قاربًا سريعًا خاصًا لمدة ساعتين إلى جزيرة تيران بـ 150€ للقارب (لفردين) أو غطسة زودياك (+50€).',
                    ],
                ],
                [
                    'h2' => 'أيهما تختار — وكيف تجمع بين المحميتين في إجازة واحدة؟',
                    'p' => 'إذا كان لديك يوم غوص واحد فقط (غطستان بـ 85€ + 10€ قارب + 5€ محمية)، اختر رأس محمد صيفًا لمشاهدة أسراب الأسماك الضخمة أو تيران لقصر المسافة البحرية والسلاحف. أما عند حجز 3 إلى 5 أيام، فينسق قباطنتنا المسارات لتغطي روائع المنطقتين معًا.',
                    'bullets' => [
                        'للمبتدئين والسنوركل: هضبة جوردون الجنوبية بتيران وجاك فيش آلي برأس محمد توفران مياهًا فيروزية هادئة (5–12م).',
                        'لحاملي Open Water (18م): يمكنك الاستمتاع بـ 90% من مواقع المحميتين بأمان تحت إشراف مرشدي PADI المحترفين.',
                        'باقات 6 غطسات (210€) و10 غطسات (350€) تشمل أسطوانات 12 لتر والأوزان والمرشد وانتقالات الفندق مجانًا.',
                    ],
                ],
            ],
            'faqs' => [
                [
                    'q' => 'أيهما أفضل للمبتدئين والسنوركل: رأس محمد أم جزيرة تيران؟',
                    'a' => 'كلاهما يضم بحيرات ضحلة محمية! تتميز تيران بقربها الشديد من المنتزه (15–25 دقيقة فقط لمن لا يفضل الإبحار الطويل)، بينما تجمع رأس محمد بين الشعاب المرجانية ولسان الجزيرة البيضاء الرملي الشهير (رحلة سنوركل شاملة بـ 55€ أو غطستين تجريبيتين بالقارب بـ 100€).',
                ],
                [
                    'q' => 'هل التيارات في رأس محمد وتيران قوية على غواصي Open Water الجدد؟',
                    'a' => 'لا؛ فلكل شعاب جانب محمي هادئ للرسو إلى جانب مسارات الغوص المنجرف. يختار مرشدو PADI لدينا نقطة النزول والخطة اليومية بما يناسب مستوى المجموعة وحركة المد والجزر.',
                ],
                [
                    'q' => 'ما هي رسوم المحمية والقارب اليومية لرحلات رأس محمد وتيران؟',
                    'a' => 'يدفع الغواص المعتمد 5€ يوميًا رسوم محمية بحرية و10€ يوميًا رسوم قارب (تشمل غداء بوفيه مطهوًا على اليخت والمشروبات الساخنة والباردة). أما رحلات الغوص التجريبي بالقارب (70€–100€) ورحلات السنوركل (55€) فتشمل هذه الرسوم مسبقًا.',
                ],
            ],
        ],
    ],

    /* ======================================================================
     * 3. FIRST-TIME SCUBA DIVING SHARM EL SHEIKH
     * ====================================================================== */
    'first-time-scuba-diving-sharm-el-sheikh' => [
        'slug' => 'first-time-scuba-diving-sharm-el-sheikh',
        'img' => 'images/sea-college-dive-club-sharm-el-sheikh-discover-scuba-diving-intro-dive-red-sea.jpg',
        'read_min' => 6,
        'updated' => '2026-11-20',
        'related_ids' => ['dsd-quick-reef', 'dsd-2-boat', 'dsd', 'bubblemaker'],
        'en' => [
            'badge' => 'Beginner Guide',
            'title' => 'First-Time Scuba Diving in Sharm El Sheikh: Complete Beginner’s Guide',
            'meta_title' => 'First-Time Scuba Diving Sharm El Sheikh | Intro Dive Guide',
            'meta_desc' => 'Never dived before? Compare Sharm El Sheikh beginner intro dives from €30 House Reef to €100 full-day boat trips, age rules (8+/10+) and ear equalization.',
            'excerpt' => 'Zero experience required: learn how Discover Scuba Diving works in Sharm El Sheikh, compare €30 shore vs €100 boat intro dives, and calm first-dive nerves.',
            'aeo_answer' => 'Complete beginners aged 10 and above can scuba dive in Sharm El Sheikh without a license through a PADI Instructor-led Intro Dive (Discover Scuba Diving) down to a gentle 5–12 m maximum depth, while children aged 8–9 start in our <2 m pool with PADI Bubblemaker (€70). At Sea College Dive Club in Al Montazah, beginner experiences start at €30 on our calm House Reef, €85 for the full PADI Discover Scuba program (pool + reef + certificate), or €100 for 2 boat dives with lunch, transfers and full scuba gear included.',
            'key_facts' => [
                ['Minimum Age Rules', 'Age 10+ for Open Water Intro Dives · Age 8–9 Pool Bubblemaker (€70)'],
                ['Prior Experience Needed', 'Zero scuba experience required (1-on-1 / tiny group instructor ratio)'],
                ['Maximum Beginner Depth', '5 m to 12 m max over bright, sunlit coral gardens'],
                ['Shore Intro Options', 'Quick House Reef €30 (1 dive) · 2 House Reef Dives €75 (gear incl.)'],
                ['All-Inclusive Boat Intros', '1 Boat Dive €70 · 2 Boat Dives €100 (lunch, transfers, park fee & gear)'],
                ['PADI Recognition Option', 'PADI Discover Scuba Diving €85 (pool skills + reef dive + certificate)'],
            ],
            'sections' => [
                [
                    'h2' => 'Shore Intro vs. Boat Intro vs. Full PADI DSD: Which Fits You?',
                    'p' => 'Every nervous or excited first-timer learns differently, so Sea College offers three clear entry paths at our PADI 5 Star Dive Resort inside Cyrene Sharm in Al Montazah. All beginner options include full serviced scuba equipment (mask, fins, wetsuit, BCD and regulator) with zero hidden gear charges.',
                    'bullets' => [
                        'Quick House Reef Intro (€30, 2h) or 2 Shore Dives (€75, 3h): walk gradually down a sandy 3–5 m plateau right outside our center — zero waves, zero seasickness and €0 park fee.',
                        'PADI Discover Scuba Diving (€85, 1 day): practice breathing, regulator recovery and mask clearing in our shallow training pool first, then complete a guided open water reef dive and earn an official PADI DSD certificate.',
                        'Boat Intro Dives (€70 for 1 dive / €100 for 2 dives, 8h): full Red Sea yacht day with hotel transfers, buffet lunch, soft drinks, marine park fees and hand-held underwater tours.',
                    ],
                ],
                [
                    'h2' => 'Step-by-Step: What Happens on Your First Dive',
                    'p' => 'You never jump straight into deep water. Your PADI Instructor begins with a relaxed 20-minute briefing in your native language (8 languages supported) explaining three golden rules: breathe slowly and continuously, equalize your ears early and gently every metre, and use simple hand signals.',
                    'bullets' => [
                        'Surface adaptation: put your face in chest-deep water or at the boat’s stern platform to get comfortable breathing slowly through the regulator.',
                        'Instructor control: for intro dives, your instructor manages your buoyancy jacket (BCD), depth and tank pressure gauge so you simply relax and watch clownfish, rays and parrotfish.',
                        'Gentle depths: most first dives cruise between 4 m and 8 m (never deeper than 12 m), where sunlight and coral colours are brightest.',
                    ],
                ],
                [
                    'h2' => 'Swimming Ability, Glasses, Kids & Turning It Into a License',
                    'p' => 'You do not need athletic swimming strokes for an intro dive because a wetsuit and BCD keep you effortlessly buoyant, though basic comfort in water and passing the short medical check are essential. If you fall in love with the Red Sea, your PADI DSD skills can credit directly toward full certification.',
                    'bullets' => [
                        'Contact lenses work perfectly inside a dive mask; tell us your shoe and clothing sizes at check-in so your gear fits snugly.',
                        'Travelling with younger kids? Ages 8–9 can blow their first bubbles in our <2 m pool via PADI Bubblemaker (€70) or Seal Team (€170).',
                        'Loved your intro dive? Upgrade during the same holiday to PADI Scuba Diver (€250, 2 days) or PADI Open Water Diver (€400, 3–3.5 days).',
                    ],
                ],
            ],
            'faqs' => [
                [
                    'q' => 'Do I need to be a strong swimmer to try Discover Scuba Diving?',
                    'a' => 'No swimming distance test is required for a supervised Discover Scuba / Intro Dive — your PADI Instructor stays right beside you and controls your buoyancy. Basic comfort in water is enough (a 200 m swim / 300 m mask-snorkel swim is only required if you enroll in the full Open Water license course).',
                ],
                [
                    'q' => 'What if my ears feel pressure when descending?',
                    'a' => 'Ear pressure is completely normal and easy to relieve: pinch your nose and blow very gently (or swallow/wiggle your jaw) every half-metre from the surface BEFORE any discomfort starts. Your instructor descends slowly down a line or sandy slope at your exact pace.',
                ],
                [
                    'q' => 'How long before my flight home can I do an intro dive?',
                    'a' => 'Allow at least 12 hours before flying after a single intro dive, and at least 18 hours if you complete two intro dives on the same day. Schedule your beginner dive early in your Sharm El Sheikh holiday so you also have time for more dives!',
                ],
            ],
        ],
        'ar' => [
            'badge' => 'دليل المبتدئين لأول مرة',
            'title' => 'تجربة الغوص لأول مرة في شرم الشيخ: الدليل الكامل للمبتدئين بدون خبرة',
            'meta_title' => 'الغوص لأول مرة في شرم الشيخ | دليل الغطسات التجريبية',
            'meta_desc' => 'لم تغص من قبل؟ قارن خيارات الغوص التجريبي للمبتدئين في شرم الشيخ من 30€ بالشاطئ حتى 100€ باليخت الشامل، شروط السن (8+/10+) ومعادلة الأذن بأمان.',
            'excerpt' => 'لا يشترط أي خبرة سابقة: تعرّف على خطوات تجربة الغوص في شرم الشيخ، الفرق بين غطسة الشاطئ (30€) واليخت (100€)، وكيف تستمتع بأول غطسة بثقة.',
            'aeo_answer' => 'يمكن للمبتدئين تمامًا من سن 10 سنوات فما فوق تجربة الغوص بالمعدات في شرم الشيخ بدون رخصة عبر برنامج الغوص التجريبي (Discover Scuba Diving) برفقة مدرب PADI مباشر حتى عمق آمن (5–12م)، بينما يبدأ الأطفال من 8–9 سنوات في المسبح (<2م) ببرنامج Bubblemaker (70€). في مركز Sea College بالمنتزه، تبدأ الغطسة التجريبية من الشاطئ بـ 30€، وبرنامج PADI DSD الكامل (مسبح + بحر + شهادة) بـ 85€، أو غطستين باليخت شاملة الغداء والانتقالات والمعدات بـ 100€.',
            'key_facts' => [
                ['الحد الأدنى للسن', '10 سنوات فأكثر للبحر المفتوح · 8–9 سنوات للمسبح Bubblemaker (70€)'],
                ['الخبرة المطلوبة', 'لا يشترط أي خبرة سابقة (مرافقة مباشرة من مدرب PADI)'],
                ['أقصى عمق للمبتدئين', 'من 5 إلى 12 مترًا فوق حدائق مرجانية مشمسة وملونة'],
                ['خيارات الغوص من الشاطئ', 'غطسة سريعة بالشعاب المنزلية 30€ · غطستان شاطئيتان 75€ (شاملة المعدات)'],
                ['خيارات اليخت الشاملة', 'غطسة قارب 70€ · غطستان بالقارب 100€ (شاملة الغداء والانتقالات والمحمية والمعدات)'],
                ['خيار شهادة PADI التجريبية', 'برنامج PADI Discover Scuba بـ 85€ (تدريب مسبح + غطسة بحرية + شهادة)'],
            ],
            'sections' => [
                [
                    'h2' => 'غطسة الشاطئ أم القارب أم برنامج PADI DSD: أيها يناسبك؟',
                    'p' => 'يختلف شعور كل مبتدئ عند خوض التجربة الأولى، لذلك نوفر في منتجع Sea College المعتمد 5 نجوم من PADI داخل سيرين شرم بالمنتزه ثلاث طرق متدرجة. جميع الخيارات تشمل طقم معدات الغوص الكامل والمعقم بدون أي رسوم إضافية.',
                    'bullets' => [
                        'غطسة سريعة بالشعاب المنزلية (30€، ساعتان) أو غطستان (75€، 3 ساعات): نزول تدريجي من شاطئ رملي ضحل (3–5م) أمام المركز مباشرة بدون أمواج أو رسوم محمية.',
                        'برنامج PADI Discover Scuba الرسمي (85€، يوم واحد): تدرب أولًا على التنفس وتفريغ القناع في مسبح التدريب الضحل ثم انطلق لغطسة بحرية واحصل على شهادة مشاركة رسمية من PADI.',
                        'غطسات القارب التجريبية (70€ لغطسة / 100€ لغطستين، 8 ساعات): رحلة يخت متكاملة تشمل انتقالات الفندق وغداء البوفيه والمشروبات ورسوم المحمية.',
                    ],
                ],
                [
                    'h2' => 'خطوة بخطوة: ماذا يحدث في يوم غطستك الأولى؟',
                    'p' => 'لن تقفز في المياه العميقة فجأة أبدًا! يبدأ مدرب PADI بشرح مبسط وممتع لمدة 20 دقيقة بلغتك يوضح ثلاث قواعد ذهبية: تنفس ببطء وبشكل متواصل، عادل ضغط أذنيك بلطف ومبكرًا، واستخدم إشارات اليد البسيطة.',
                    'bullets' => [
                        'التأقلم على السطح: نبدأ بوضع الوجه في الماء عند مستوى الصدر أو على منصة القارب للتعود على التنفس المريح عبر المنظم.',
                        'تحكم كامل من المدرب: يتولى مدربك ضبط سترة الطفو (BCD) والعمق ومراقبة الهواء لتتفرغ تمامًا للاستمتاع بأسماك المهرج والمرجان.',
                        'أعماق لطيفة ومشمسة: تدور معظم الغطسات الأولى بين 4 و8 أمتار (وبحد أقصى 12م) حيث تكون الإضاءة الطبيعية وألوان الشعاب في أبهى صورها.',
                    ],
                ],
                [
                    'h2' => 'السباحة، النظارات الطبية، الأطفال والترقية لرخصة دولية',
                    'p' => 'لا تحتاج لأن تكون سباحًا محترفًا لخوض غطسة تجريبية لأن البدلة وسترة الطفو تمنحانك طفوًا تلقائيًا بجوار مدربك، ويكفي الارتياح الأساسي في الماء واجتياز الاستبيان الطبي القصير.',
                    'bullets' => [
                        'العدسات اللاصقة الطرية تعمل بامتياز داخل قناع الغوص؛ فقط أبلغنا بمقاس الحذاء والملابس لتجهيز معداتك.',
                        'معك أطفال صغار؟ يمكن لعمر 8–9 سنوات خوض مغامرة PADI Bubblemaker (70€) أو Seal Team (170€) في المسبح الآمن (<2م).',
                        'أحببت التجربة؟ يمكنك احتساب مهارات PADI DSD والترقية خلال نفس الإجازة إلى رخصة Scuba Diver (250€) أو Open Water الكاملة (400€).',
                    ],
                ],
            ],
            'faqs' => [
                [
                    'q' => 'هل يجب أن أجيد السباحة بمهارة لتجربة الغوص لأول مرة؟',
                    'a' => 'لا يُشترط اختبار مسافة سباحة في الغطسات التجريبية؛ فالمدرب يرافقك جنبًا إلى جنب ويتحكم في طفوك بالكامل، ويكفي عدم الخوف من الماء (اختبار السباحة 200م مطلوب فقط عند التسجيل في دورة الرخصة الدولية Open Water).',
                ],
                [
                    'q' => 'ماذا أفعل إذا شعرت بضغط على الأذن أثناء النزول؟',
                    'a' => 'ضغط الأذن طبيعي جدًا ويسهل معادلته بسد الأنف بالأصابع والنفخ بلطف شديد أو البلع كل نصف متر قبل الشعور بأي انزعاج. ينزل المدرب معك ببطء شديد عبر حبل الإرشاد أو المنحدر الرملي بالسرعة التي تريحك.',
                ],
                [
                    'q' => 'كم ساعة يجب أن أترك بين الغطسة التجريبية ورحلة الطيران؟',
                    'a' => 'يجب ترك 12 ساعة على الأقل بعد غطسة واحدة بدون تخفيف ضغط، و18 ساعة على الأقل بعد غطستين في نفس اليوم قبل ركوب الطائرة. ننصح بحجز غطستك في بداية إجازتك بشرم الشيخ!',
                ],
            ],
        ],
    ],

    /* ======================================================================
     * 4. PADI OPEN WATER VS SCUBA DIVER SHARM
     * ====================================================================== */
    'padi-open-water-vs-scuba-diver-sharm' => [
        'slug' => 'padi-open-water-vs-scuba-diver-sharm',
        'img' => 'images/items/sea-college-sharm-padi-open-water-diver-sharm-el-sheikh.jpg',
        'read_min' => 6,
        'updated' => '2026-11-20',
        'related_ids' => ['owd', 'scuba-diver', 'upgrade-owd', 'bundle-stars'],
        'en' => [
            'badge' => 'PADI Course Comparison',
            'title' => 'PADI Open Water vs. PADI Scuba Diver in Sharm El Sheikh: Which Certification?',
            'meta_title' => 'PADI Open Water vs Scuba Diver Sharm | €400 vs €250 Guide',
            'meta_desc' => 'Compare PADI Open Water (€400, 18 m, 3.5 days) vs PADI Scuba Diver (€250, 12 m, 2 days) in Sharm El Sheikh: rules, €85 PADI fee and €100 upgrade path.',
            'excerpt' => 'Short on holiday days or aiming for full 18 m independence? Compare PADI Scuba Diver (€250) and PADI Open Water Diver (€400) side by side.',
            'aeo_answer' => 'PADI Open Water Diver (€400 at Sea College Dive Club, 3–3.5 days, 5 pool sessions + 4 Red Sea dives) certifies you for life to dive autonomously with a certified buddy down to 18 m worldwide. PADI Scuba Diver (€250, 2 days, 3 pool sessions + 2 open water dives) is a sub-certification limited to 12 m under the direct supervision of a PADI Professional — which in Sharm El Sheikh requires hiring a Private Guide (€75/day) on future trips. Both courses include full equipment rental plus the €85 PADI eLearning/certification fee.',
            'key_facts' => [
                ['Course Tuition (Gear Included)', 'PADI Scuba Diver: €250 · PADI Open Water Diver: €400'],
                ['PADI Manual & Certification Fee', '+€85 per course (official PADI eLearning & digital eCard)'],
                ['Training Duration in Sharm', 'Scuba Diver: 2 days · Open Water Diver: 3 to 3.5 days'],
                ['Pool & Open Water Dives', 'Scuba Diver: 3 pool + 2 sea · Open Water: 5 pool + 4 sea'],
                ['Depth & Buddy Autonomy', 'Scuba Diver: 12 m w/ PADI Pro · Open Water: 18 m w/ any buddy'],
                ['Later Upgrade / Value Bundle', 'Upgrade SD→OWD: €100 (1–2 days) · Stars OWD + Nitrox Bundle: €500'],
            ],
            'sections' => [
                [
                    'h2' => 'Why 90% of Travellers Choose Full PADI Open Water Diver (€400)',
                    'p' => 'PADI Open Water Diver is the world’s recognised entry-level scuba license. Across 3 to 3.5 days at our Al Montazah resort pool, calm House Reef and Red Sea boats, you complete all five theory modules, five confined-water skill sessions and four open water dives — unlocking 18 m autonomy and eligibility for Advanced Open Water (€350) and Nitrox (€145).',
                    'bullets' => [
                        'No mandatory private-guide surcharge on future dive packages (€35/dive on 3–10 dive packages in standard guided groups).',
                        'Complete PADI eLearning at home before flying to Sharm El Sheikh so your holiday days focus purely on in-water fun.',
                        'Want maximum value in 4 days? Our Stars Bundle (€500) combines Open Water + Enriched Air Nitrox with full gear, dive insurance and tax included (saving €50).',
                    ],
                ],
                [
                    'h2' => 'When PADI Scuba Diver (€250) Makes Sense — And the Hidden Catch',
                    'p' => 'PADI Scuba Diver is essentially the first 60% of the Open Water course: three theory and pool modules plus two open water dives completed in just 2 days (minimum age 10+). It was designed for resort guests on tight itineraries who also have Luxor, Cairo or desert excursions booked.',
                    'bullets' => [
                        'Fast 48-hour schedule: earn a permanent lifelong PADI card without spending half your week in training.',
                        'Important Red Sea rule: because Scuba Divers are restricted to 12 m under direct PADI Pro supervision, Red Sea safety rules require a dedicated Private Guide (€75/day) on subsequent fun dives.',
                        'If you plan to dive even two or three days in the future, spending the extra €150 and 1.5 days for full Open Water (€400) pays for itself immediately.',
                    ],
                ],
                [
                    'h2' => 'How Upgrading from Scuba Diver to Open Water (€100) Works',
                    'p' => 'Already hold a PADI Scuba Diver card from an earlier trip — or worried you might run out of time? Your Scuba Diver certification never expires and credits directly toward full Open Water at any PADI 5 Star center worldwide.',
                    'bullets' => [
                        'At Sea College, the Scuba Diver → Open Water Upgrade costs just €100 (+€85 PADI manual & new certification fee) and takes 1 to 2 days.',
                        'You simply complete Confined Water Dives 4–5, Open Water Dives 3–4, Knowledge Reviews 4–5, a 200 m swim and the final exam.',
                        'Minimum age 10+: ages 10–14 receive Junior Scuba Diver / Junior Open Water (12 m max for ages 10–11; 18 m for ages 12–14).',
                    ],
                ],
            ],
            'faqs' => [
                [
                    'q' => 'What is included in Sea College’s €400 Open Water and €250 Scuba Diver prices?',
                    'a' => 'Both prices include all pool and open water coaching by a PADI Instructor, full scuba equipment rental for the entire course and free Sharm El Sheikh hotel transfers. Official PADI eLearning/manual & certification issuance (€85 per course) and optional boat/park supplements (€10 + €5/day if you choose boat training dives) are itemized transparently.',
                ],
                [
                    'q' => 'Can my 10-year-old child take PADI Open Water with me as a family?',
                    'a' => 'Yes! Children aged 10–14 follow the exact same fun pool and House Reef progression to earn Junior Open Water Diver. Note that divers aged 10–11 have a 12 m depth limit and must dive with a parent/guardian or PADI Professional (Private Guide €75/day on post-course boat trips).',
                ],
                [
                    'q' => 'Can I go straight from Open Water to Advanced Open Water on one holiday?',
                    'a' => 'Absolutely. With 6 diving days, our popular Mega Bundle (€600, save €90) combines PADI Open Water + PADI Advanced Open Water (certifying you down to 30 m across 9 open water dives) with full equipment rental and diving insurance included.',
                ],
            ],
        ],
        'ar' => [
            'badge' => 'مقارنة دورات PADI',
            'title' => 'الفرق بين دورة PADI Open Water و Scuba Diver في شرم الشيخ: أيهما تختار؟',
            'meta_title' => 'مقارنة PADI Open Water و Scuba Diver | 400€ أم 250€',
            'meta_desc' => 'قارن بين دورة PADI Open Water (400€، عمق 18م، 3.5 أيام) ودورة PADI Scuba Diver (250€، عمق 12م، يومان) في شرم الشيخ، رسوم الشهادة 85€ والترقية بـ 100€.',
            'excerpt' => 'إجازتك قصيرة أم تبحث عن استقلالية كاملة لعمق 18 مترًا؟ قارن بين شهادتي PADI Scuba Diver (250€) و PADI Open Water (400€) بالتفصيل.',
            'aeo_answer' => 'تمنحك دورة PADI Open Water Diver (400€ في Sea College، خلال 3–3.5 أيام، 5 جلسات مسبح + 4 غطسات بحرية) رخصة دولية مدى الحياة للغوص باستقلالية مع أي زميل معتمد حتى عمق 18 مترًا حول العالم. أما دورة PADI Scuba Diver (250€، يومان، 3 مسبح + غطستان بالبحر) فهي شهادة فرعية محددة بعمق 12 مترًا وتلزمك بمرافقة محترف PADI دائمًا — ما يتطلب مرشدًا خاصًا (75€/يوم) في شرم الشيخ لاحقًا. تشمل الدورتان تأجير المعدات الكامل وتُضاف 85€ لكتاب وشهادة PADI.',
            'key_facts' => [
                ['سعر الدورة (شامل المعدات)', 'PADI Scuba Diver: 250€ · PADI Open Water: 400€'],
                ['رسوم كتاب وشهادة PADI', '+85€ لكل دورة (تشمل eLearning والبطاقة الإلكترونية الدولية)'],
                ['مدة التدريب في شرم الشيخ', 'Scuba Diver: يومان · Open Water: من 3 إلى 3.5 أيام'],
                ['عدد جلسات المسبح والبحر', 'Scuba Diver: 3 مسبح + 2 بحر · Open Water: 5 مسبح + 4 بحر'],
                ['العمق والاستقلالية', 'Scuba Diver: 12م مع محترف · Open Water: 18م مع أي زميل معتمد'],
                ['الترقية والباقات الموفرة', 'ترقية SD إلى OWD: 100€ · باقة Stars (OWD + نيتروكس): 500€'],
            ],
            'sections' => [
                [
                    'h2' => 'لماذا يختار 90% من المسافرين شهادة PADI Open Water الكاملة (400€)؟',
                    'p' => 'تُعد PADI Open Water الرخصة الدولية الأشهر عالميًا؛ فخلال 3 إلى 3.5 أيام بين مسبح منتجعنا بالمنتزه والشعاب المنزلية الهادئة ورحلات القارب، تُكمل 5 وحدات نظرية و5 تدريبات مسبح و4 غطسات بحرية، لتنطلق بحرية حتى عمق 18م وتصبح مؤهلًا لدورة Advanced (350€) والنيتروكس (145€).',
                    'bullets' => [
                        'بدون إلزام بمرشد خاص في رحلاتك القادمة: تغوص ضمن المجموعات المعتمدة بسعر 35€ للغطسة في باقات 3–10 غطسات.',
                        'أنجز الجزء النظري عبر PADI eLearning من منزلك قبل السفر إلى شرم الشيخ لتستمتع بوقتك كاملًا في الماء.',
                        'تريد أفضل قيمة في 4 أيام؟ باقة Stars (500€) تجمع Open Water + تخصص النيتروكس شاملة المعدات وتأمين الغوص والضريبة (توفر 50€).',
                    ],
                ],
                [
                    'h2' => 'متى تناسبك دورة PADI Scuba Diver (250€) — وما الشرط المهم بعدها؟',
                    'p' => 'تمثل دورة Scuba Diver أول 60% من منهج Open Water: ثلاث وحدات مسبح ونظري وغطستان بالبحر خلال يومين فقط (من سن 10 سنوات). صُممت خصيصًا للمسافرين ذوي الجدول المزدحم بالرحلات البرية والترفيهية.',
                    'bullets' => [
                        'إنجاز سريع في 48 ساعة: تمنحك شهادة PADI رسمية مدى الحياة دون قضاء نصف إجازتك في الدراسة.',
                        'ملاحظة مهمة في البحر الأحمر: لأن حامل Scuba Diver مقيد بعمق 12م وبرفقة محترف، يُشترط حجز مرشد غوص خاص (75€ يوميًا) عند الغوص الترفيهي لاحقًا.',
                        'لذلك إن كنت تخطط للغوص يومين أو أكثر مستقبلًا، فإن إضافة 150€ ويوم ونصف للحصول على Open Water (400€) توفر عليك الكثير فورًا.',
                    ],
                ],
                [
                    'h2' => 'كيف تتم ترقية Scuba Diver إلى Open Water مقابل 100€ فقط؟',
                    'p' => 'هل تحمل بالفعل بطاقة PADI Scuba Diver من رحلة سابقة؟ صلاحية شهادتك لا تنتهي أبدًا وتُحتسب كاملة كرصيد للترقية إلى رخصة Open Water في أي مركز PADI 5 نجوم.',
                    'bullets' => [
                        'في Sea College، تبلغ تكلفة ترقية Scuba Diver إلى Open Water فقط 100€ (+85€ رسوم المادة التعليمية وإصدار الشهادة الجديدة) خلال يوم إلى يومين.',
                        'تُكمل فقط جلستي المسبح 4–5، وغطستي البحر 3–4، والوحدتين النظريتين المتبقيتين واختبار السباحة 200م.',
                        'للأعمار 10–14 سنة تُمنح شهادة Junior المعتمدة (حد العمق 12م لسن 10–11 سنة، و18م لسن 12–14 سنة).',
                    ],
                ],
            ],
            'faqs' => [
                [
                    'q' => 'ماذا يشمل سعر 400€ لدورة Open Water و250€ لدورة Scuba Diver؟',
                    'a' => 'يشمل السعران التدريب الكامل مع مدرب PADI، وتأجير طقم معدات الغوص الكامل طوال أيام الدورة، وانتقالات الفندق المجانية في شرم الشيخ. تُضاف بشفافية رسوم كتاب وشهادة PADI الرسمية (85€ للدورة) ورسوم القارب/المحمية الاختيارية (10€ + 5€ لليوم في حال اختيار غطسات القارب).',
                ],
                [
                    'q' => 'هل يمكن لطفلي بعمر 10 سنوات دراسة دورة Open Water معي؟',
                    'a' => 'نعم بكل سرور! يتدرب الأطفال (10–14 سنة) بنفس الخطوات الممتعة في المسبح والشعاب المنزلية للحصول على Junior Open Water، مع مراعاة حد عمق 12م لسن 10–11 سنة وإلزامية المرشد الخاص (75€/يوم) لهم في رحلات القوارب بعد التخرج.',
                ],
                [
                    'q' => 'هل يمكنني الجمع بين Open Water و Advanced في إجازة واحدة؟',
                    'a' => 'نعم! خلال 6 أيام تمنحك باقة Mega الشهيرة (600€ — توفر 90€) شهادتي Open Water و Advanced Open Water معًا (للتأهل حتى عمق 30 مترًا عبر 9 غطسات بحرية) شاملة المعدات وتأمين الغوص.',
                ],
            ],
        ],
    ],

    /* ======================================================================
     * 5. SS THISTLEGORM WRECK DIVING GUIDE
     * ====================================================================== */
    'ss-thistlegorm-wreck-diving-guide' => [
        'slug' => 'ss-thistlegorm-wreck-diving-guide',
        'img' => 'images/sea-college-dive-club-sharm-el-sheikh-ss-thistlegorm-wreck-dive.jpg',
        'read_min' => 7,
        'updated' => '2026-11-20',
        'related_ids' => ['sup-thistlegorm', 'aowd', 'nitrox', 'wreck'],
        'en' => [
            'badge' => 'Wreck Diving Guide',
            'title' => 'Diving the SS Thistlegorm from Sharm El Sheikh: WWII Wreck Guide & Requirements',
            'meta_title' => 'SS Thistlegorm Wreck Dive Guide Sharm | Depth & Rules',
            'meta_desc' => 'Complete guide to diving the WWII SS Thistlegorm wreck from Sharm El Sheikh: 16–30 m two-dive profile, AOWD + 20 dives rule, Nitrox tips and €150 trip info.',
            'excerpt' => 'Explore BSA motorcycles, Bedford trucks and locomotives at 16–30 m: everything you need to prepare for and book Sharm El Sheikh’s legendary WWII shipwreck.',
            'aeo_answer' => 'The SS Thistlegorm is a 128 m British WWII armed merchant ship sunk in October 1941 at Sha’ab Ali in the Gulf of Suez, resting upright at 16–30 m with intact motorcycles, trucks, locomotives and anti-aircraft guns. Because of open-sea currents and overhead cargo holds, Sea College Dive Club and Red Sea safety standards require at least PADI Advanced Open Water (€350) plus 20 logged dives, booked 72 hours ahead with passport details (+€150 expedition supplement on your dive package).',
            'key_facts' => [
                ['Location & Wreck Size', 'Sha’ab Ali (Gulf of Suez) · 128 m British WWII supply ship (1941)'],
                ['Depth Profile', '16 m upper deck / cargo holds down to 30 m seabed & propeller'],
                ['Minimum Diver Qualification', 'PADI Advanced Open Water (30 m) + minimum 20 logged dives'],
                ['Booking & Supplement', '+€150 supplement on 2 package dives · Book min. 72 h in advance'],
                ['Recommended Upgrades', 'Enriched Air Nitrox (€8/12L or €10/15L) + Underwater Torch (€6/day)'],
                ['Easier Sharm Wreck Alternatives', 'SS Dunraven (+€30, 15–29 m) & MV Million Hope (+€30, 5–24 m OW)'],
            ],
            'sections' => [
                [
                    'h2' => 'History & Why Jacques Cousteau Crowned It the World’s Best Wreck',
                    'p' => 'Built in Sunderland in 1940, the SS Thistlegorm was carrying vital resupply cargo for the British Eighth Army in North Africa when two German Heinkel He 111 bombers struck Hold 4 on 6 October 1941. Rediscovered by Jacques Cousteau in the 1950s, the ship sits upright on a 30 m sandy seabed as an underwater WWII museum teeming with batfish, barracuda, giant trevally and scorpionfish.',
                    'bullets' => [
                        'Early-morning departure (~04:30–05:00 hotel pickup) beats the day-boat crowds and catches slacker morning tides across the Gulf of Suez.',
                        'Full-day 7–8 hour expedition onboard our spacious motor yachts includes breakfast snacks, hot buffet lunch and beverages.',
                        'Coastguard manifest rules require passport copies at least 72 hours before departure.',
                    ],
                ],
                [
                    'h2' => 'The Classic Two-Dive SS Thistlegorm Itinerary',
                    'p' => 'Trying to see a 128 m warship-cargo vessel in one dive is impossible. Sea College guides structure two distinct, unhurried dives down moored descent lines so you experience both the dramatic exterior architecture and the legendary interior cargo decks safely.',
                    'bullets' => [
                        'Dive 1 — Exterior Tour (18–30 m): descend to inspect the blasted munition zone, twin anti-aircraft guns on the stern (26–28 m), huge propeller, upright steam locomotive on the sand and bow winches.',
                        'Dive 2 — Cargo Holds 1 & 2 Penetration (16–22 m): swim through wide, open tween-decks packed with Bedford trucks, BSA WDM20 & Norton 16H motorcycles, aircraft wings, rifles and Wellington boots.',
                        'Rent an LED underwater torch (€6/day) to bring back the true colours of brass gauges, rubber tyres and glassfish clouds inside the holds.',
                    ],
                ],
                [
                    'h2' => 'Qualifications, Nitrox & How to Qualify During Your Trip',
                    'p' => 'Sha’ab Ali sits in open water exposed to tidal currents, descent lines and 22–30 m operating depths. Requiring Advanced Open Water plus 20 logged dives ensures every diver on the line has rock-solid buoyancy and gas management — protecting both you and the fragile 85-year-old artefact holds.',
                    'bullets' => [
                        'Dive on Nitrox 32%: at 22–28 m across two consecutive dives, Air NDL drops fast; a 12L (€8) or 15L (€10) Nitrox tank nearly doubles your safe no-stop margin (1-day PADI Nitrox course €145).',
                        'Only hold Open Water right now? Complete PADI Advanced Open Water (€350, 2.5–3 days) or Advanced “Green” AOWD + Nitrox (€380) early in your week, or dive Sharm’s Open Water-friendly MV Million Hope (+€30, 5–24 m) and SS Dunraven (+€30).',
                        'Want deeper wreck skills? Ask about pairing Thistlegorm with our 2-day PADI Wreck Diver specialty (€325, 4 wreck dives).',
                    ],
                ],
            ],
            'faqs' => [
                [
                    'q' => 'Can Open Water divers (18 m limit) dive the SS Thistlegorm?',
                    'a' => 'No. Because the main decks, stern guns and currents at Sha’ab Ali sit between 18 m and 30 m in open sea, Sea College strictly requires PADI Advanced Open Water (or equivalent 30 m certification) plus at least 20 logged dives. Open Water divers can complete AOWD (€350) with us first or dive the 175 m Million Hope wreck at Nabq (+€30, 5–24 m).',
                ],
                [
                    'q' => 'How much does the SS Thistlegorm trip cost in total?',
                    'a' => 'The SS Thistlegorm carries a €150 expedition supplement added onto a 2-dive day from your certified dive package (for example €35/dive within a 6- or 10-dive package, or €85 for a standalone 2-dive day, plus standard daily park/equipment items if needed).',
                ],
                [
                    'q' => 'Do I need to be Nitrox certified to dive the Thistlegorm?',
                    'a' => 'Air diving is permitted within recreational no-decompression limits, so Nitrox is not mandatory — however Enriched Air 32% is strongly recommended for two 20–30 m wreck dives. You can complete the dry PADI Enriched Air Nitrox specialty in 1 day (€145 + €85 PADI fee) before your wreck day.',
                ],
            ],
        ],
        'ar' => [
            'badge' => 'دليل غوص الحطام',
            'title' => 'دليل الغوص في حطام سفينة ثيستلجورم (SS Thistlegorm) من شرم الشيخ',
            'meta_title' => 'دليل غوص حطام ثيستلجورم من شرم الشيخ | الشروط والأعماق',
            'meta_desc' => 'دليل الغوص في حطام سفينة الحرب العالمية الثانية SS Thistlegorm من شرم الشيخ: الأعماق (16–30م)، شرط Advanced + 20 غطسة، النيتروكس ورسوم الرحلة 150€.',
            'excerpt' => 'استكشف الدراجات النارية وشاحنات بيدفورد والقاطرات البخارية على عمق 16–30 مترًا: الدليل الشامل للتحضير وحجز أشهر غطسة حطام في العالم من شرم الشيخ.',
            'aeo_answer' => 'تُعد سفينة SS Thistlegorm سفينة إمداد بريطانية مسلحة بطول 128 مترًا غرقت في أكتوبر 1941 بمنطقة شعب علي بخليج السويس، وتستقر قائمة على عمق 16–30 مترًا وبداخلها دراجات نارية وشاحنات وقاطرات ومدافع مضادة للطائرات. نظرًا لتيارات البحر المفتوح والأعماق، يشترط مركز Sea College ومعايير السلامة شهادة PADI Advanced Open Water (350€) مع 20 غطسة مسجلة كحد أدنى، والحجز قبل 72 ساعة بصورة جواز السفر (+150€ إضافية على باقة الغوص).',
            'key_facts' => [
                ['الموقع وحجم السفينة', 'شعب علي (خليج السويس) · سفينة بريطانية بطول 128م غرقت عام 1941'],
                ['نطاق الأعماق', '16م للسطح العلوي وعنابر الشحن وحتى 30م للقاع والمروحة'],
                ['الحد الأدنى للمؤهلات', 'شهادة Advanced Open Water (30م) + 20 غطسة مسجلة على الأقل'],
                ['رسوم الإضافة والحجز', '+150€ إضافية على يوم غوص من باقتك · حجز مسبق قبل 72 ساعة'],
                ['ترقيات موصى بها بشدة', 'أسطوانة نيتروكس (8€ لـ 12L أو 10€ لـ 15L) + كشاف غوص (6€/يوم)'],
                ['بدائل حطام أسهل بشرم الشيخ', 'سفينة دنرافين (+30€، 15–29م) ومليون هوب بنبق (+30€، 5–24م)'],
            ],
            'sections' => [
                [
                    'h2' => 'قصة السفينة ولماذا توّجها جاك كوستو كأفضل غطسة حطام في العالم',
                    'p' => 'بُنيت سفينة ثيستلجورم عام 1940، وكانت تحمل إمدادات عسكرية للجيش الثامن البريطاني في شمال أفريقيا عندما قصفتها قاذفتان ألمانيتان ليلة 6 أكتوبر 1941. أعاد المستكشف جاك كوستو اكتشافها في الخمسينيات، واليوم تقف كمتحف تاريخي مهيب تحت الماء تحوم حوله أسراب الوطواط والباراكودا والبياض.',
                    'bullets' => [
                        'انطلاق مبكر فجرًا (حوالي 04:30–05:00 صباحًا من الفندق) للوصول قبل القوارب الأخرى واغتنام هدوء التيارات الصباحية.',
                        'رحلة يخت متكاملة لمدة 7–8 ساعات تشمل وجبة خفيفة صباحًا وغداء بوفيه ساخنًا والمشروبات.',
                        'تتطلب تصاريح خفر السواحل إرسال صورة جواز السفر قبل 72 ساعة على الأقل من موعد الرحلة.',
                    ],
                ],
                [
                    'h2' => 'خطة الغطستين الكلاسيكية لاستكشاف ثيستلجورم بأمان',
                    'p' => 'لا يمكن استيعاب سفينة بطول 128 مترًا في غطسة واحدة؛ لذلك يقسم مرشدو Sea College الرحلة إلى غطستين منظمتين عبر حبال النزول المثبتة للاستمتاع بالهيكل الخارجي وعنابر الشحن الداخلية دون استعجال.',
                    'bullets' => [
                        'الغطسة الأولى — الجولة الخارجية (18–30م): تفقد منطقة الانفجار، المدفعين المضادين للطائرات على المؤخرة (26–28م)، المروحة الضخمة، القاطرة البخارية المستقرة على الرمال وأوناش المقدمة.',
                        'الغطسة الثانية — اختراق عنبري الشحن 1 و2 (16–22م): السباحة داخل الطوابق المفتوحة المليئة بشاحنات بيدفورد ودراجات BSA ونورتون النارية وأجنحة الطائرات والأحذية المطاطية.',
                        'ننصح باستئجار كشاف غوص LED (6€/يوم) لإبراز التفاصيل التاريخية المذهلة وتجمعات الأسماك الزجاجية داخل العنابر.',
                    ],
                ],
                [
                    'h2' => 'شروط التأهيل، أهمية النيتروكس وكيف تستعد خلال إجازتك',
                    'p' => 'تقع شعب علي في مياه مفتوحة قد تشهد تيارات متوسطة إلى قوية عند عمق 22–30م. اشتراط شهادة Advanced و20 غطسة مسجلة يضمن إتقان الطفو الأفقي وحماية هذا الأثر التاريخي النادر.',
                    'bullets' => [
                        'اغص بالنيتروكس 32%: عند عمق 22–28م لغطستين متتاليتين يمنحك النيتروكس وقتًا أطول بدون توقف تخفيف ضغط (أسطوانة 12L بـ 8€ أو 15L بـ 10€؛ ودورة النيتروكس ليوم واحد بـ 145€).',
                        'تحمل شهادة Open Water فقط حاليًا؟ يمكنك إتمام دورة Advanced (350€ خلال 2.5–3 أيام) أو Advanced Green مع النيتروكس (380€) ببداية أسبوعك، أو تجربة حطام مليون هوب بنبق (+30€، عمق 5–24م).',
                        'لعشاق التعمق في علوم الحطام: اسأل عن دمج الرحلة مع تخصص PADI Wreck Diver (325€، 4 غطسات حطام في يومين).',
                    ],
                ],
            ],
            'faqs' => [
                [
                    'q' => 'هل يمكن لحاملي شهادة Open Water (حد 18م) الغوص في ثيستلجورم؟',
                    'a' => 'لا؛ لأن سطح السفينة ومدافعها وتيارات شعب علي تقع بين 18 و30 مترًا في بحر مفتوح، نلتزم بشرط شهادة Advanced Open Water (أو ما يعادلها لـ 30م) مع 20 غطسة مسجلة. يمكن لحاملي Open Water دراسة دورة Advanced معنا أولًا (350€) أو الغوص في حطام سفينة مليون هوب الضخمة بنبق (+30€، 5–24م).',
                ],
                [
                    'q' => 'كم تبلغ التكلفة الإجمالية لرحلة حطام ثيستلجورم؟',
                    'a' => 'تبلغ إضافة رحلة ثيستلجورم +150€ تُضاف إلى يوم غوص (غطستين) من باقتك المعتمدة (مثلًا 35€ للغطسة ضمن باقات 6 أو 10 غطسات، أو 85€ ليوم غطستين مستقل، بالإضافة إلى رسوم المحمية أو تأجير المعدات إن لزم).',
                ],
                [
                    'q' => 'هل شهادة النيتروكس إلزامية للغوص في ثيستلجورم؟',
                    'a' => 'ليست إلزامية حيث يمكن الغوص بالهواء العادي ضمن حدود عدم تخفيف الضغط، لكن النيتروكس 32% موصى به بشدة لمنحك هامش أمان ووقت قاع أطول في الغطستين؛ ويمكنك الحصول على شهادة PADI Nitrox النظرية في يوم واحد (145€ + 85€ رسوم الشهادة).',
                ],
            ],
        ],
    ],

    /* ======================================================================
     * 6. FLYING AFTER DIVING & MEDICAL RULES EGYPT
     * ====================================================================== */
    'flying-after-diving-and-medical-rules-egypt' => [
        'slug' => 'flying-after-diving-and-medical-rules-egypt',
        'img' => 'images/sea-college-dive-club-sharm-el-sheikh-dive-boat-briefing-instructor.jpg',
        'read_min' => 6,
        'updated' => '2026-11-20',
        'related_ids' => ['check-dive', 'scuba-review', 'ins-7', 'dive-6'],
        'en' => [
            'badge' => 'Safety & Regulations',
            'title' => 'Flying After Diving, Medical Forms & Refresher Rules in Sharm El Sheikh, Egypt',
            'meta_title' => 'Flying After Diving & Scuba Medical Rules Egypt | Sharm',
            'meta_desc' => 'Essential Red Sea scuba rules in Sharm El Sheikh: 18–24h no-fly & Mount Sinai altitude limits, PADI medical form, 6/12-month check dives and insurance.',
            'excerpt' => 'Avoid last-minute holiday surprises: verify PADI/DAN no-fly surface intervals, Mount Sinai altitude rules, medical sign-offs and CDWS refresher requirements.',
            'aeo_answer' => 'Under PADI, DAN and Egyptian CDWS safety rules in Sharm El Sheikh, divers must wait at least 12 hours before flying after a single no-decompression dive and at least 18 hours (24 hours recommended) after multiple dives or multi-day diving — and the exact same wait applies before ascending Mount Sinai (2,285 m). Additionally, divers inactive for >6 months require a Check Dive (€25), those inactive >12 months require a Scuba Review (€50), and all guests complete the PADI Diver Medical form prior to diving.',
            'key_facts' => [
                ['Single No-Stop Dive → Flight', 'Minimum 12 hours surface interval (18–24 h recommended)'],
                ['Multiple Dives / Multi-Day → Flight', 'Minimum 18 hours mandatory (24 hours conservative standard)'],
                ['Mount Sinai / St. Catherine Trip', '2,285 m altitude — wait 18–24 h AFTER diving (or hike BEFORE diving)'],
                ['Mandatory Refresher Window', '>6 months inactive: Check Dive (€25) · >12 months: Scuba Review (€50)'],
                ['Hyperbaric Diving Insurance', 'Short-term 3, 7, 10 or 14-day Red Sea cover available at check-in'],
                ['Pre-Arrival Diver Check-In', 'Complete PADI Medical Questionnaire online before flying to SSH'],
            ],
            'sections' => [
                [
                    'h2' => 'Flying After Diving & The Mount Sinai Altitude Trap',
                    'p' => 'Commercial aircraft cabins are pressurised to the equivalent of 1,800–2,400 m (6,000–8,000 ft) above sea level. Ascending to cabin altitude — or hiking South Sinai’s mountains — too soon after scuba diving reduces ambient pressure and can trigger decompression sickness (DCS) from residual nitrogen.',
                    'bullets' => [
                        'Single no-decompression dive (e.g., 1 Quick Intro Dive): wait a strict minimum of 12 hours before takeoff.',
                        'Two or more dives in a day or multi-day boat packages: wait a minimum of 18 hours (most dive computers and DAN advise 24 hours for extra safety).',
                        'Mount Sinai & St. Catherine Monastery sit at 1,600–2,285 m! Never book an overnight Mount Sinai sunrise trek the night after boat diving — schedule mountain trips after your 18–24 h interval or on your final non-diving day (when snorkeling White Island €55 is also 100% no-fly safe).',
                    ],
                ],
                [
                    'h2' => 'PADI Diver Medical Questionnaire: Check Before You Fly to Egypt',
                    'p' => 'Every beginner student, intro diver and course participant completes the internationally standardised WRSTC / PADI Diver Medical Participant Questionnaire. Answering “No” to all screening boxes clears you immediately; answering “Yes” to specific respiratory, cardiac, ear/sinus or medication questions simply means a physician must sign page 3.',
                    'bullets' => [
                        'Review the medical questions via Sea College’s online Pre-Arrival Diver Check-In on our Prices & Check-In page before leaving home.',
                        'Conditions that routinely need doctor clearance include active asthma/wheezing, ear or sinus surgery, diabetes, heart/blood-pressure medication, epilepsy or recent surgery.',
                        'Getting your own family doctor’s stamp in your home language saves holiday time and clinic fees in Sharm El Sheikh (note: scuba diving is not permitted during pregnancy).',
                    ],
                ],
                [
                    'h2' => 'CDWS Refresher Dives & Hyperbaric Chamber Insurance in Sharm',
                    'p' => 'Diving in South Sinai is regulated by Egypt’s Chamber of Diving and Watersports (CDWS) to keep Red Sea marine parks safe and pristine. Before boarding a full-day drift boat to Shark Reef or Tiran, our instructors verify your certification card, last logged dive date and diving insurance.',
                    'bullets' => [
                        '6 to 12 months since your last dive: start with a relaxed Check Dive (€25, 1.5–2h) on our calm Al Montazah House Reef to dial in Red Sea salt-water weighting (typically +2 kg more than ocean water) and SMB/mask skills.',
                        'More than 12 months since your last dive: complete a half-day Scuba Review (€50) combining confined skill refreshers with a guided House Reef dive.',
                        'Diving insurance: Sharm El Sheikh has a world-renowned Hyperbaric Medical Center; bring active DAN/AquaMed cover or arrange 3, 7, 10 or 14-day short-term diving insurance directly with us at check-in (included free in our Stars, Super, Mega & Heros course bundles).',
                    ],
                ],
            ],
            'faqs' => [
                [
                    'q' => 'Can I go snorkeling on my last day before an evening flight from Sharm El Sheikh?',
                    'a' => 'Yes! Surface snorkeling breathes ambient surface air with zero compressed-gas nitrogen loading, so there is no pre-flight waiting period. Our White Island & Ras Mohammed boat trip (€55) or private Tiran speedboat (€150) is ideal for your pre-flight day.',
                ],
                [
                    'q' => 'Why do I need extra lead weight in the Red Sea compared to other oceans?',
                    'a' => 'High evaporation and zero river inflow give the northern Red Sea around ~4.0–4.1% salinity (versus ~3.5% average ocean salinity). Most divers need 1–2 kg extra lead, which we calibrate precisely during your Check Dive (€25) or first sheltered dive.',
                ],
                [
                    'q' => 'What if I lost my physical PADI card or logbook?',
                    'a' => 'No problem for your certification card — as an official PADI 5 Star Dive Resort, Sea College can look up your PADI record online in seconds by name and date of birth (and verify SSI/CMAS/BSAC digital cards). Bring a photo or app log of your most recent dive date; if unverified >6 months, a quick €25 Check Dive gets you cleared.',
                ],
            ],
        ],
        'ar' => [
            'badge' => 'السلامة والقواعد الطبية',
            'title' => 'قواعد الطيران بعد الغوص، الاستبيان الطبي والغطسات التنشيطية في شرم الشيخ',
            'meta_title' => 'الطيران بعد الغوص والقواعد الطبية في شرم الشيخ مصر',
            'meta_desc' => 'دليل قواعد سلامة الغوص في شرم الشيخ: الانتظار 18–24 ساعة قبل الطيران أو جبل موسى، الاستبيان الطبي لـ PADI، الغطسة التنشيطية بعد 6/12 شهرًا والتأمين.',
            'excerpt' => 'تجنب أي مفاجآت قبل السفر: تعرّف على ساعات الانتظار الإلزامية قبل الطيران أو صعود جبل موسى، شروط اللياقة الطبية وقواعد الغطسات التنشيطية والتأمين.',
            'aeo_answer' => 'وفق معايير PADI وDAN وغرفة سياحة الغوص المصرية (CDWS) في شرم الشيخ، يجب الانتظار 12 ساعة كحد أدنى قبل الطيران بعد غطسة واحدة، و18 ساعة على الأقل (يُنصح بـ 24 ساعة) بعد غطسات متعددة أو أيام متتالية — وينطبق الشرط نفسه قبل صعود جبل موسى وسانت كاترين (ارتفاع 2,285م). كما تُعد الغطسة الاختبارية Check Dive (25€) إلزامية عند الانقطاع لأكثر من 6 أشهر، ومراجعة Scuba Review (50€) بعد انقطاع يتجاوز 12 شهرًا، مع تعبئة الاستبيان الطبي قبل الغوص.',
            'key_facts' => [
                ['غطسة واحدة ← الطيران', 'انتظار 12 ساعة كحد أدنى (يُفضل 18–24 ساعة)'],
                ['غطسات متعددة / عدة أيام ← الطيران', '18 ساعة حد أدنى إلزامي (24 ساعة المعيار التحفظي الآمن)'],
                ['رحلة جبل موسى وسانت كاترين', 'ارتفاع 2,285م — انتظر 18–24 ساعة بعد الغوص (أو اصعد قبل أيام الغوص)'],
                ['قواعد الغطسات التنشيطية الإلزامية', 'انقطاع >6 أشهر: Check Dive (25€) · انقطاع >12 شهرًا: Scuba Review (50€)'],
                ['تأمين الغوص وغرفة الضغط', 'تغطية قصيرة المدة لـ 3 أو 7 أو 10 أو 14 يومًا متاحة عند التسجيل'],
                ['التسجيل المسبق قبل الوصول', 'أكمل استبيان PADI الطبي أونلاين قبل سفرك إلى مطار شرم الشيخ'],
            ],
            'sections' => [
                [
                    'h2' => 'الطيران بعد الغوص وفخ مرتفعات جبل موسى وسانت كاترين',
                    'p' => 'يُعادل ضغط مقصورة الطائرات التجارية ارتفاع 1,800–2,400 متر فوق سطح البحر. الصعود للطائرة — أو تسلق جبال جنوب سيناء الشاهقة — بعد الغوص مباشرة يخفض الضغط المحيط بسرعة وقد يسبب مرض تخفيف الضغط نتيجة النيتروجين المتبقي في الأنسجة.',
                    'bullets' => [
                        'بعد غطسة واحدة فقط بدون تخفيف ضغط: انتظر 12 ساعة كاملة كحد أدنى قبل إقلاع الطائرة.',
                        'بعد غطستين أو أكثر في اليوم أو باقات عدة أيام: انتظر 18 ساعة كحد أدنى إلزامي (وتوصي DAN ومعظم كمبيوترات الغوص بـ 24 ساعة للأمان المضاعف).',
                        'تنبيه مهم: يبلغ ارتفاع جبل موسى وسانت كاترين 1,600–2,285 مترًا! لا تحجز رحلة صعود جبل موسى ليلًا بعد يوم غوص أبدًا، بل اجعلها بعد 18–24 ساعة من آخر غطسة (ويمكنك قضاء اليوم الأخير في رحلة سنوركل الجزيرة البيضاء بـ 55€ بأمان تام).',
                    ],
                ],
                [
                    'h2' => 'الاستبيان الطبي للغواصين (PADI Medical): راجعه قبل السفر',
                    'p' => 'يملأ جميع المبتدئين ودارسي الدورات نموذج الفحص الطبي الدولي المعتمد من PADI / WRSTC. إذا كانت جميع إجاباتك «لا» فأنت جاهز للغوص فورًا؛ أما الإجابة بـ«نعم» على بنود محددة فتتطلب توقيع طبيب يفيد بملاءمتك للغوص.',
                    'bullets' => [
                        'راجع الأسئلة الطبية مبكرًا عبر نموذج «تسجيل الغواصين المسبق» في صفحة الأسعار بموقعنا قبل السفر.',
                        'الحالات التي تتطلب عادةً موافقة طبيب تشمل الربو النشط، جراحات الأذن أو الجيوب الأنفية، السكري، أدوية القلب والضغط، أو العمليات الجراحية الحديثة (والغوص غير مسموح أثناء الحمل).',
                        'اعتماد النموذج من طبيبك الخاص في بلدك يوفر عليك الوقت وتكلفة الكشف الطبي أثناء إجازتك في شرم الشيخ.',
                    ],
                ],
                [
                    'h2' => 'قواعد الغطسات التنشيطية (CDWS) وتأمين غرفة الضغط بشرم الشيخ',
                    'p' => 'تخضع مراكز الغوص المعتمدة في جنوب سيناء لرقابة غرفة سياحة الغوص والأنشطة البحرية (CDWS) لضمان أعلى مستويات الأمان قبل الانطلاق إلى جدران رأس محمد وتيران.',
                    'bullets' => [
                        'انقطاع من 6 إلى 12 شهرًا عن الغوص: نبدأ بغطسة اختبارية مريحة Check Dive (25€، 1.5–2 ساعة) على الشعاب المنزلية بالمنتزه لضبط الأوزان في ملوحة البحر الأحمر ومراجعة المهارات الأساسية.',
                        'انقطاع لأكثر من 12 شهرًا (عام كامل): تُعد مراجعة Scuba Review (50€، نصف يوم) إلزامية وتشمل تدريب مهارات بالمياه المحصورة مع غطسة شاطئية مفتوحة.',
                        'تأمين الغوص: تضم شرم الشيخ مركزًا طبيًا عالميًا لغرفة الضغط؛ يمكنك إحضار تأمين DAN/AquaMed سارٍ أو تفعيل تأمين غوص قصير المدة (3، 7، 10، أو 14 يومًا) مباشرة لدينا عند الوصول (ومشمول مجانًا في باقات الدورات المدمجة Stars وSuper وMega وHeros).',
                    ],
                ],
            ],
            'faqs' => [
                [
                    'q' => 'هل يمكنني القيام برحلة سنوركل في اليوم الأخير قبل رحلة الطيران المسائية؟',
                    'a' => 'نعم بكل أمان! فالسنوركل يتم على السطح بتنفس الهواء الجوي العادي دون أي تشبع بالنيتروجين المضغوط، لذا لا يحتاج لأي ساعات انتظار قبل الطيران؛ وتُعد رحلة الجزيرة البيضاء ورأس محمد (55€) خيارًا رائعًا لليوم الأخير.',
                ],
                [
                    'q' => 'لماذا أحتاج أوزان رصاص إضافية في البحر الأحمر مقارنة بالبحار الأخرى؟',
                    'a' => 'تتميز مياه شمال البحر الأحمر بملوحة مرتفعة (~4.0–4.1% مقابل 3.5% في المحيطات) بسبب التبخر العالي وعدم وجود أنهار؛ لذا يحتاج معظم الغواصين 1–2 كجم إضافية نضبطها بدقة خلال غطسة الـ Check Dive (25€).',
                ],
                [
                    'q' => 'ماذا لو نسيت بطاقة شهادة PADI أو سجل الغطسات (Logbook)؟',
                    'a' => 'لا تقلق بشأن بطاقة PADI — بصفتنا منتجع PADI 5 نجوم رسمي يمكننا التحقق من شهادتك إلكترونيًا خلال ثوانٍ بالاسم وتاريخ الميلاد (وكذلك بطاقات SSI/CMAS الرقمية). أحضر صورة أو تطبيقًا يوضح تاريخ آخر غطسة، وعند تجاوز 6 أشهر أو عدم التوثيق نُجري غطسة Check Dive سريعة بـ 25€.',
                ],
            ],
        ],
    ],

    /* ======================================================================
     * 7. SHARM EL SHEIKH SCUBA DIVING PRICES & MARINA FEES GUIDE (2026)
     * ====================================================================== */
    'sharm-el-sheikh-scuba-diving-prices-guide' => [
        'slug' => 'sharm-el-sheikh-scuba-diving-prices-guide',
        'img' => 'images/fleet/sea-college-oceano-yacht-01-exterior-nov2026.jpg',
        'read_min' => 7,
        'updated' => '2026-11-26',
        'related_ids' => ['dive-6', 'dsd-2-boat', 'owd', 'bundle-stars'],
        'en' => [
            'badge' => '2026 Pricing & Fees',
            'title' => 'Sharm El Sheikh Scuba Diving Prices 2026: Official EUR Cost & Marina Fee Breakdown',
            'meta_title' => 'Sharm El Sheikh Scuba Diving Prices 2026 | EUR Cost Guide',
            'meta_desc' => 'Official 2026 Sharm El Sheikh scuba diving prices in EUR: €35/dive packs, €30–€100 intro dives, €400 PADI Open Water, €10 boat & €5 park fees. €0 deposit.',
            'excerpt' => 'Understand real 2026 scuba diving costs in Sharm El Sheikh — €35/dive packages, €10 boat lunch supplement, €5 marine park fee, €85 PADI PIC and how to avoid street-agent markups.',
            'aeo_answer' => 'In 2026, direct PADI 5 Star scuba diving prices in Sharm El Sheikh at Sea College Dive Club start at €30 for a House Reef beginner intro dive, €70–€100 for all-inclusive yacht intro dives, €400 for the PADI Open Water course (+€85 PADI manual & certification PIC), and €35 per dive on certified 3-to-10-dive packages (€105 to €350, dropping to €30 after the 10th dive). Certified boat days itemize a €10/day Boat Supplement (including buffet lunch & drinks) and €5/day Marine Park Fee, with €0 upfront online deposit.',
            'key_facts' => [
                ['Beginner Intro Dives', '€30 House Reef · €70 (1 boat dive) · €100 (2 boat dives all-in)'],
                ['Certified Dive Packages', '€45 (1 shore) · €85 (2 dives) · €35/dive (3–10 dives) · €30 (11th+)'],
                ['Daily Boat & Park Fees', '€10/day Boat Supplement (incl. lunch/drinks) + €5/day Park Fee'],
                ['House Reef Shore Fees', '€0 Boat Fee & €0 Marine Park Fee at Al Montazah base'],
                ['PADI Courses & PIC Fee', 'Open Water €400 · Advanced €350 · Bundles €400–€750 (+€85 PADI PIC)'],
                ['Gear, Nitrox & Deposit', 'Full gear €25/day (free in courses) · 12L Nitrox €8 · €0 online deposit'],
            ],
            'sections' => [
                [
                    'h2' => 'Certified Diver Packages vs. Daily Boat & Marine Park Supplements',
                    'p' => 'Across the Red Sea, accredited PADI 5 Star centers separate personal dive-package rates from daily marina/park supplements so shore divers and own-gear divers never subsidize costs they do not use. At Sea College Dive Club, every certified package includes 12L air tanks, weights, a PADI guide (max 4 divers/guide) and free Sharm hotel transfers.',
                    'bullets' => [
                        '3 to 10 dives cost a flat €35 per dive (€105 for 3 dives, €210 for 6 dives, €350 for 10 dives), with every additional dive after the 10th dropping to €30.',
                        'Boat days add €10/day Boat Trip Supplement (covering freshly cooked hot buffet lunch, coffee, tea, water and soft drinks) plus €5/day Egyptian Marine Park Fee.',
                        'Shore dives on our beachfront Al Montazah House Reef carry €0 boat supplement and €0 marine park fee.',
                        'Travelling without gear? Full serviced scuba equipment rents for €25/day, 12L Nitrox 32% fills are €8/day, and 15L Nitrox is €10/day.',
                    ],
                ],
                [
                    'h2' => 'Beginner Intro Dives, PADI Courses & Saver Bundle Math',
                    'p' => 'Unlike certified packages, all beginner Discover Scuba Experiences and PADI courses at Sea College already include full scuba equipment rental in the headline EUR price — eliminating the #1 surprise surcharge beginners face elsewhere in Sharm El Sheikh.',
                    'bullets' => [
                        'All-inclusive Boat Intro Dives (€70 for 1 dive, €100 for 2 dives) already bundle scuba gear, PADI Instructor, hotel transfers, €5 park fee, lunch and soft drinks.',
                        'PADI Discover Scuba Diving (€85, pool + House Reef) is the ONLY course that also includes the official PADI booklet and recognition certificate at €0 extra.',
                        'Full certification courses — Scuba Diver (€250), Open Water (€400) and Advanced (€350) — add the official €85 PADI eLearning/manual & PIC card fee per certification.',
                        'Multi-course Bundles — Super (€400), Stars (€500), Mega (€600) and Heros (€750) — save €50 to €120 and include full gear, diving insurance and tax.',
                    ],
                ],
                [
                    'h2' => 'Street Kiosks vs. Hotel Lobby Desks vs. Direct PADI 5★ Booking',
                    'p' => 'Sharm El Sheikh visitors often see €20 "teaser" boards on the street alongside inflated €160+ hotel tour-rep binders. Knowing how middlemen structure commissions protects both your budget and your underwater safety.',
                    'bullets' => [
                        'Street teaser traps advertise ultra-low boat tickets, then collect €15–€30 cash at the jetty for "mandatory wetsuit/mask rental", lunch, transfers and park taxes on crowded 45-passenger boats.',
                        'Third-party hotel tour reps often add 30–50% commission on top of standard PADI center rates before forwarding you to whichever subcontractor has spare seats.',
                        'Booking direct at seacollegediveclub.com locks in official EUR price-list rates with €0 upfront card deposit — pay in EUR, USD, GBP, EGP, SAR or AED at official exchange rates.',
                        'Use our interactive Dive Budget Calculator on the Prices page to itemize every tank, boat day, park fee and wreck add-on (Million Hope +€30, Thistlegorm +€150) before you arrive.',
                    ],
                ],
            ],
            'faqs' => [
                [
                    'q' => 'Are there any hidden marina or lunch fees when booking with Sea College?',
                    'a' => 'Zero hidden fees. Beginner boat intros (€70/€100) and White Island snorkeling yachts (€55 adult / €30 child) are 100% all-inclusive of transfers, park fees, gear and buffet lunch. Certified dive packages clearly state the €10/day boat supplement (with lunch & drinks) and €5/day marine park fee upfront.',
                ],
                [
                    'q' => 'Do I have to pay a deposit online to reserve my Sharm dive package or PADI course?',
                    'a' => 'No. Online and WhatsApp reservations require €0 upfront card deposit. We confirm your boat or instructor slot and free hotel pickup window first, and you settle at our Al Montazah dive center by card, cash or bank transfer.',
                ],
                [
                    'q' => 'Is scuba equipment included in €35-per-dive certified packages?',
                    'a' => 'Certified packages (€35/dive) include 12L air tanks, lead weights, weight belt, PADI guide and hotel transfers so divers bringing personal gear pay nothing extra. If you need rental gear, a complete serviced set (BCD, regulator, wetsuit, mask & fins) is €25/day, while all PADI courses and intro dives include full gear free.',
                ],
            ],
        ],
        'ar' => [
            'badge' => 'دليل الأسعار والرسوم 2026',
            'title' => 'أسعار الغوص والغطس في شرم الشيخ 2026: التفصيل الرسمي باليورو ورسوم المارينا',
            'meta_title' => 'أسعار الغوص والغطس في شرم الشيخ 2026 | دليل التكلفة باليورو',
            'meta_desc' => 'دليل أسعار الغوص والغطس في شرم الشيخ 2026 باليورو: 35€ للغطسة للمعتمدين، 30€–100€ للمبتدئين، 400€ دورة بادي Open Water، رسوم القارب والمحمية و0€ عربون.',
            'excerpt' => 'تعرّف على التكلفة الحقيقية للغوص والغطس (دايفنج) في شرم الشيخ لعام 2026: باقات 35€/غطسة، رسوم القارب شاملة الغداء (10€)، تذكرة المحمية (5€)، وكيف تتجنب فخ الوسطاء.',
            'aeo_answer' => 'في عام 2026، تبدأ الأسعار الرسمية المباشرة للغوص والغطس في منتجع سي كوليدج (مركز بادي PADI خمس نجوم بشرم الشيخ) من 30€ للغطسة التجريبية على الشعاب المنزلية، و70€–100€ لرحلات الغوص التجريبي باليخت الشاملة للغداء والانتقالات، و400€ لدورة بادي PADI Open Water (+85€ رسوم الشهادة والكتاب)، و35€ للغطسة في باقات المعتمدين من 3 إلى 10 غطسات (تنخفض إلى 30€ بعد العاشرة). تُحتسب في أيام القارب للمعتمدين 10€ رسوم قارب يومية (شاملة غداء البوفيه والمشروبات) و5€ رسوم محمية بحرية، مع حجز مباشر بـ 0€ عربون.',
            'key_facts' => [
                ['الغطسات التجريبية للمبتدئين', '30€ بالشاطئ · 70€ (غطسة قارب شاملة) · 100€ (غطستان بالقارب شاملة الكل)'],
                ['باقات الغواصين المعتمدين', '45€ (شاطئية) · 85€ (غطستان) · 35€/غطسة (3–10 غطسات) · 30€ (11+)'],
                ['رسوم القارب والمحمية اليومية', '10€/يوم رسوم القارب (شاملة الغداء والمشروبات) + 5€/يوم رسوم المحمية'],
                ['رسوم الشعاب المنزلية بالمنتزه', '0€ رسوم قارب و0€ رسوم محمية عند الغوص الشاطئي أمام المركز'],
                ['دورات بادي PADI والشهادات', 'Open Water بـ 400€ · Advanced بـ 350€ · باقات التوفير 400€–750€ (+85€ شهادة)'],
                ['المعدات والعملات والعربون', 'طقم معدات 25€/يوم (مجاني بالدورات) · دفع يورو/ريال/درهم/جنيه · 0€ عربون'],
            ],
            'sections' => [
                [
                    'h2' => 'تفصيل باقات الغواصين المعتمدين ورسوم القارب والمحمية اليومية',
                    'p' => 'تعتمد مراكز بادي PADI خمس نجوم المعتمدة في البحر الأحمر نظام الفصل الشفاف بين سعر الغطسات والرسوم اليومية، حتى لا يتحمل الغواص من الشاطئ أو صاحب المعدات الخاصة أي تكاليف إضافية غير مستخدمة. تشمل جميع باقاتنا أسطوانات 12 لتر والأوزان ومرشد PADI (حد أقصى 4 غواصين للمرشد) والتوصيل المجاني من الفندق.',
                    'bullets' => [
                        'تبلغ تكلفة الباقات من 3 إلى 10 غطسات 35€ فقط للغطسة (105€ لـ3 غطسات، 210€ لـ6 غطسات، 350€ لـ10 غطسات)، وتنخفض كل غطسة بعد العاشرة إلى 30€.',
                        'تُضاف في أيام اليخت 10€ يوميًا رسوم قارب (تشمل غداء بوفيه ساخن طازج وشاي وقهوة ومياه ومشروبات غازية) + 5€ يوميًا رسوم المحميات الطبيعية.',
                        'الغوص على الشعاب المنزلية الهادئة أمام مركزنا بالمنتزه معفى تمامًا من رسوم القارب والمحمية (0€).',
                        'تأجير طقم المعدات الكامل بـ 25€ لليوم لمن لا يحضر معداته، وتعبئة أسطوانة النيتروكس 12 لتر بـ 8€ لليوم.',
                    ],
                ],
                [
                    'h2' => 'أسعار غوص المبتدئين ودورات بادي PADI وباقات التوفير المدمجة',
                    'p' => 'على عكس باقات المعتمدين، تشمل جميع برامج المبتدئين ودورات بادي PADI في سي كوليدج إيجار طقم معدات الغوص الكامل مجانًا ضمن السعر المعلن، دون أي مفاجآت عند الوصول للمركز.',
                    'bullets' => [
                        'رحلات الغوص التجريبي باليخت (70€ لغطسة أو 100€ لغطستين) شاملة مسبقًا للمعدات والمدرب الخاص والانتقالات ورسوم المحمية (5€) والغداء والمشروبات.',
                        'دورة PADI Discover Scuba التمهيدية (85€، مسبح + بحر) هي الوحيدة التي تشمل أيضًا الكتيب وشهادة بادي الرسمية مجانًا بدون رسوم 85€.',
                        'دورات الشهادات الدولية مثل Open Water (400€) وAdvanced (350€) تُضاف إليها رسوم كتاب وإصدار بطاقة PADI الإلكترونية الرسمية (85€ لكل دورة).',
                        'باقات العروض المدمجة — Super (400€) وStars (500€) وMega (600€) وHeros (750€) — توفر من 50€ إلى 120€ وتشمل المعدات وتأمين الغوص والضريبة.',
                    ],
                ],
                [
                    'h2' => 'مقارنة الحجز المباشر مع مكاتب الشوارع ومندوبي الفنادق',
                    'p' => 'يصادف زوار شرم الشيخ إعلانات شوارع مضللة بـ 20€ إلى جانب قوائم أسعار مبالغ فيها لدى وسطاء الفنادق. معرفة الفارق تضمن لك السعر الرسمي العادل وأعلى معايير سلامة PADI وCDWS.',
                    'bullets' => [
                        'عروض الشوارع الرخيصة تفاجئ الضيف على رصيف المارينا بطلب 20€–35€ نقدًا مقابل «إيجار البدلة والقناع» وتذكرة المحمية والغداء على قوارب مزدحمة.',
                        'وسطاء الرحلات يضيفون عمولات تصل إلى 30%–50% فوق السعر الرسمي للمركز قبل تحويل الحجز لمقاول فرعي.',
                        'الحجز المباشر عبر موقعنا يثبت لك السعر الرسمي باليورو بـ 0€ عربون أونلاين، مع قبول الدفع باليورو أو الريال السعودي أو الدرهم الإماراتي أو الجنيه المصري بسعر الصرف الرسمي.',
                        'استخدم «حاسبة تكلفة الغوص التفاعلية» في صفحة الأسعار لحساب إجمالي رحلتك شاملًا إضافات الحطام مثل منطقة الغرقانة (+30€) أو ثيستلجورم (+150€) بدقة تامة.',
                    ],
                ],
            ],
            'faqs' => [
                [
                    'q' => 'هل توجد أي رسوم مارينا أو غداء مخفية عند الحجز مع سي كوليدج؟',
                    'a' => 'لا توجد أي رسوم مخفية إطلاقًا. تذاكر الغوص التجريبي بالقارب (70€/100€) ورحلات سنوركل الجزيرة البيضاء ورأس محمد (55€ بالغ / 30€ طفل) شاملة بالكامل للانتقالات والمحمية والغداء والمعدات، وفي باقات المعتمدين نوضح رسوم القارب (10€ شاملة الغداء) والمحمية (5€) بشفافية قبل الحجز.',
                ],
                [
                    'q' => 'هل يلزم دفع عربون بالبطاقة أونلاين لتأكيد الحجز؟',
                    'a' => 'لا، الحجز عبر الموقع أو واتساب يتم بـ 0€ عربون مسبق. نؤكد لك الموعد وموعد التوصيل المجاني من الفندق أولًا، وتدفع عند الوصول للمركز بالبطاقة أو نقدًا باليورو أو العملات المعتمدة.',
                ],
                [
                    'q' => 'هل السعر 35€ للغطسة يشمل استئجار معدات الغوص للمعتمدين؟',
                    'a' => 'سعر الـ 35€ للغطسة يشمل أسطوانة الهواء 12 لتر والأوزان والمرشد وانتقالات الفندق، أما الطقم الشخصي الكامل فيؤجر بـ 25€ لليوم عند الحاجة. وفي جميع دورات PADI والغطسات التجريبية للمبتدئين تكون المعدات الكاملة مشمولة مجانًا.',
                ],
            ],
        ],
    ],

    /* ======================================================================
     * 8. HOW TO CHOOSE THE BEST DIVE CENTER IN SHARM EL SHEIKH
     * ====================================================================== */
    'best-dive-center-sharm-el-sheikh-how-to-choose' => [
        'slug' => 'best-dive-center-sharm-el-sheikh-how-to-choose',
        'img' => 'images/center/sea-college-dive-club-center-01-entrance-al-montazah-nov2026.jpg',
        'read_min' => 6,
        'updated' => '2026-11-26',
        'related_ids' => ['dive-10', 'owd', 'dsd-quick-reef', 'aowd'],
        'en' => [
            'badge' => 'Quality & Safety Checklist',
            'title' => 'How to Choose the Best Dive Center in Sharm El Sheikh: 6 Non-Negotiable Standards',
            'meta_title' => 'Best Dive Center in Sharm El Sheikh | 2026 PADI 5★ Checklist',
            'meta_desc' => 'How to choose the best dive center in Sharm El Sheikh: beachfront House Reef & <2m pool (15 min to Tiran), CDWS & PADI 5★ safety, max 4/guide & EUR prices.',
            'excerpt' => 'Compare beachfront House Reef dive resorts vs marina-only offices: verify CDWS & PADI 5★ licences, <2 m training pools, max 4 divers/guide and transit times to Tiran.',
            'aeo_answer' => 'To choose the best dive center in Sharm El Sheikh, verify six objective benchmarks: dual PADI 5 Star Dive Resort and Egyptian CDWS accreditation, an on-site <2 m training pool plus sheltered beachfront House Reef (avoiding crowded public marina queues), proximity to the Straits of Tiran (15 minutes from Al Montazah vs 90 minutes from southern ports), small group ratios (maximum 4 certified divers per guide, 1-on-1 for beginners), multilingual instructors, and transparent EUR pricing with 3,000+ verified reviews like Sea College Dive Club (4.9★, 3,270+ Google reviews).',
            'key_facts' => [
                ['Official Accreditations', 'PADI 5 Star Dive Resort + Egyptian CDWS Ministry License'],
                ['On-Site Training Base', '<2 m Training Pool + Sheltered Al Montazah Beachfront House Reef'],
                ['Transit to Straits of Tiran', '15–25 min from Al Montazah vs 75–90 min from southern marinas'],
                ['In-Water Safety Ratios', 'Max 4 certified divers / PADI guide · 1-on-1 for intro beginners'],
                ['Verified Guest Reputation', '4.9★ across 3,270+ Google reviews & 129+ Tripadvisor reviews'],
                ['Gas & Technical Capability', 'Pure air audits, EANx Nitrox, Trimix, Sidemount & CCR support'],
            ],
            'sections' => [
                [
                    'h2' => 'Beachfront House Reef & Pool vs. Southern Marina-Only Operators',
                    'p' => 'Many Sharm El Sheikh dive shops are office storefronts with no water access — busing every student and refresher diver to busy southern public jetties every morning. Choosing a true beachfront dive resort inside Cyrene Sharm in Al Montazah transforms both comfort and safety.',
                    'bullets' => [
                        'On-site <2 m training pool: kids aged 8+ (Bubblemaker €70) and Open Water students (€400) master mask and regulator skills in calm, crystal-clear water before entering the sea.',
                        'Steps-away House Reef: complete your mandatory 6-month Check Dive (€25) or €30 Quick Intro Dive on a sandy 3–5 m coral plateau with €0 park or boat fees.',
                        '15 minutes to Tiran Island: launching opposite Jackson, Woodhouse, Thomas and Gordon Reefs saves up to two hours of daily boat transit compared with southern ports.',
                        'Air-conditioned classrooms, fresh-water rinse showers, equipment workshops and shaded beachfront seating keep surface intervals relaxed.',
                    ],
                ],
                [
                    'h2' => 'PADI 5 Star & CDWS Audits: Compressor Purity, Oxygen & Group Ratios',
                    'p' => 'In Egypt, every legitimate scuba operator must hold active Chamber of Diving and Watersports (CDWS) accreditation alongside international agency status. Never hand your passport or credit card to an unlicensed beach tout who cannot show a CDWS certificate.',
                    'bullets' => [
                        'CDWS inspectors audit breathing-air compressor filtration, medical oxygen kits on every vessel, hyperbaric chamber protocols and valid instructor cards.',
                        'Small groups transform every dive: Sea College caps certified teams at max 4 divers per PADI guide (matched by air consumption and experience) instead of 8–10 diver herds.',
                        'First-time beginners dive 1-on-1 or 2-to-1 with a PADI Instructor in 8 supported languages (English, Arabic, Russian, Italian, German, French, Polish and Chinese).',
                        'Full Nitrox 32%, 15L tanks, Sidemount rigs, Trimix and rebreather (CCR) support prove genuine technical maintenance standards in our gear room.',
                    ],
                ],
                [
                    'h2' => 'How to Spot Authentic Reviews & Transparent Pricing Before Flying',
                    'p' => 'With over 3,300 combined reviews across Google Business Profile (4.9★ · 3,270+ reviews) and Tripadvisor (#26104236 · 4.9 ●●●●●), consistent diver feedback reveals whether a center delivers on its promises during peak weeks.',
                    'bullets' => [
                        'Look for reviews naming specific instructors (such as Mo, Sam, Alex, Jimmy, Moussab, Wesam and Saleh) and describing real 3-to-6-day courses and multi-family boat charters.',
                        'Verify that the website publishes every single item price in EUR — including €10 boat and €5 park supplements and the €85 PADI certification fee — before asking for your contact details.',
                        'Check the <6-month Check Dive rule: divers with a logged dive within the last 6 months go straight onto guided reef and boat packages without unnecessary refresher upsells.',
                        'Book with €0 upfront online deposit so you inspect our Al Montazah dive center, rental gear and team in person when you arrive.',
                    ],
                ],
            ],
            'faqs' => [
                [
                    'q' => 'What does CDWS accreditation mean when choosing a Sharm dive center?',
                    'a' => 'CDWS (Chamber of Diving and Watersports) is the official Egyptian Ministry of Tourism regulatory body that inspects compressor air quality, cylinder hydro-testing, boat emergency oxygen/radio equipment and instructor licenses. Sea College Dive Club is both CDWS accredited and a PADI 5 Star Dive Resort.',
                ],
                [
                    'q' => 'How many divers are in each guided group at Sea College Dive Club?',
                    'a' => 'We cap certified guided groups at a maximum of 4 divers per PADI Dive Guide, grouped by certification level and air consumption. Beginner Discover Scuba intro dives receive direct 1-on-1 (or pair) PADI Instructor supervision.',
                ],
                [
                    'q' => 'Why does Al Montazah location matter if free hotel transfers are included?',
                    'a' => 'Even with free hotel pickup across all Sharm bays, starting at Al Montazah puts you right on a sheltered House Reef and directly opposite the Straits of Tiran — turning Tiran speedboat and Zodiac crossings into a 15-minute ride instead of a 90-minute haul from southern ports.',
                ],
            ],
        ],
        'ar' => [
            'badge' => 'معايير الجودة والأمان',
            'title' => 'كيف تختار أفضل مركز غوص في شرم الشيخ؟ 6 معايير أساسية قبل الحجز',
            'meta_title' => 'أفضل مركز غوص في شرم الشيخ | كيف تختار مركز PADI 5 نجوم',
            'meta_desc' => 'كيف تختار أفضل مركز غوص في شرم الشيخ؟ قارن الشعاب المنزلية ومسبح التدريب بالمنتزه (15 د لتيران)، اعتماد بادي PADI وCDWS، حد 4 غواصين للمرشد والأسعار.',
            'excerpt' => 'قارن بين منتجعات الغوص الشاطئية والمكاتب التجارية: تحقق من ترخيص بادي PADI خمس نجوم وغرفة الغوص CDWS، مسبح التدريب (<2م)، حد 4 غواصين للمرشد والقرب من تيران.',
            'aeo_answer' => 'لاختيار أفضل مركز غوص في شرم الشيخ، تحقق من 6 معايير حاسمة: الاعتماد المزدوج كمنتجع بادي PADI خمس نجوم وترخيص غرفة سياحة الغوص المصرية (CDWS)، توفر حمام سباحة تدريبي (<2م) وشعاب منزلية شاطئية مباشرة، القرب الجغرافي من مضيق تيران (15 دقيقة من المنتزه مقابل 90 دقيقة من الموانئ الجنوبية)، المجموعات الصغيرة (بحد أقصى 4 غواصين معتمدين للمرشد ومدرب خاص للمبتدئين)، تعدد اللغات، والأسعار الواضحة باليورو المدعومة بأكثر من 3,270 تقييم موثق (4.9★) مثل مركز سي كوليدج دايف كلوب.',
            'key_facts' => [
                ['الاعتمادات الرسمية', 'منتجع غوص بادي PADI خمس نجوم + ترخيص غرفة الغوص CDWS'],
                ['مرافق التدريب الشاطئية', 'حمام سباحة تدريبي (<2م) + شعاب منزلية محمية مباشرة بالمنتزه'],
                ['زمن الوصول لجزيرة تيران', '15–25 دقيقة من شاطئ المنتزه مقابل 75–90 دقيقة من الجنوب'],
                ['نسب الأمان تحت الماء', 'بحد أقصى 4 غواصين معتمدين للمرشد · إشراف فردي 1-لـ-1 للمبتدئين'],
                ['تقييمات الضيوف الموثقة', '4.9★ عبر أكثر من 3,270 مراجعة Google و129+ تقييم Tripadvisor'],
                ['التجهيزات والغازات التقنية', 'فحص نقاء الهواء، نيتروكس، ترايمكس، Sidemount وأجهزة CCR'],
            ],
            'sections' => [
                [
                    'h2' => 'مركز شاطئي بمسبح وشعاب منزلية مقابل المكاتب البعيدة عن البحر',
                    'p' => 'تعمل الكثير من المكاتب كوسيط بلا شاطئ أو مسبح خاص، ما يضطر المتدربين للانتقال يوميًا إلى أرصفة عامة مزدحمة. أما وجود مقر سي كوليدج مباشرة على شاطئ سيرين شرم بالمنتزه فيمنحك تجربة تدريب وغوص هادئة ومتكاملة.',
                    'bullets' => [
                        'مسبح تدريب ضحل (<2م) داخل المركز: مثالي للأطفال من سن 8 سنوات (Bubblemaker بـ70€) وطلاب دورة غوص بادي PADI Open Water (400€) قبل النزول للبحر.',
                        'شعاب منزلية على بُعد خطوات: مثالية للغطسة الاختبارية Check Dive (25€) أو الغطسة التجريبية السريعة (30€) بدون رسوم قارب أو محمية.',
                        'أقرب نقطة لجزيرة تيران: الانطلاق من المنتزه يضعك فوق شعاب جاكسون وجوردون وتوماس خلال 15–25 دقيقة بدلًا من إهدار ساعتين ذهابًا وإيابًا.',
                        'قاعات دراسة مكيفة، دش مياه عذبة، غرفة صيانة وتعقيم معدات واستراحة شاطئية مريحة بين الغطسات.',
                    ],
                ],
                [
                    'h2' => 'اعتماد PADI خمس نجوم ورقابة CDWS: نقاء الهواء والمجموعات الصغيرة',
                    'p' => 'يشترط القانون المصري حصول أي مركز غوص رسمي على شهادة غرفة سياحة الغوص والأنشطة البحرية (CDWS) التابعة لوزارة السياحة إلى جانب اعتماد PADI العالمي. تجنب تمامًا التعامل مع البائعين غير المرخصين على الشواطئ.',
                    'bullets' => [
                        'تفتيش دوري صارم من CDWS على فلاتر ضواغط هواء التنفس، أسطوانات الأكسجين الطبي على اليخوت، وتأمين غرفة الضغط.',
                        'حد أقصى 4 غواصين معتمدين لكل مرشد PADI (مقسمين حسب الخبرة واستهلاك الهواء) بدلًا من تكديس 8–10 غواصين خلف مرشد واحد.',
                        'مرافقة فردية آمنة للمبتدئين بـ 8 لغات تشمل العربية والإنجليزية والروسية والألمانية والإيطالية والفرنسية والبولندية والصينية.',
                        'توفر محطة خلط النيتروكس والترايمكس ومعدات Sidemount وCCR يعكس أعلى مستويات الكفاءة الفنية في صيانة المعدات.',
                    ],
                ],
                [
                    'h2' => 'كيف تتحقق من التقييمات الحقيقية وشفافية الأسعار قبل السفر؟',
                    'p' => 'مع أكثر من 3,300 تقييم حقيقي موثق عبر Google (4.9★) وTripadvisor (#26104236)، يمكنك التأكد بسهولة من جودة التدريب وشفافية الفواتير قبل حجز إجازتك.',
                    'bullets' => [
                        'اقرأ التقييمات التي تذكر أسماء مدربينا (مثل مو، سام، أليكس، جيمي، مصعب، وسام وصالح) وتفاصيل رحلات العائلات والدورات الكاملة.',
                        'تأكد أن قائمة الأسعار منشورة بالكامل باليورو شاملة توضيح رسوم القارب (10€) والمحمية (5€) ورسوم شهادة PADI (85€) مسبقًا.',
                        'قاعدة إعفاء الـ Check Dive: الغواص المعتمد الذي يمتلك غطسة موثقة خلال آخر 6 أشهر ينطلق مباشرة لرحلات القارب دون فرض رسوم تنشيط غير ضرورية.',
                        'احجز بـ 0€ عربون أونلاين لتعاين المركز والمعدات وفريق المدربين بنفسك عند وصولك إلى شرم الشيخ.',
                    ],
                ],
            ],
            'faqs' => [
                [
                    'q' => 'ما أهمية شهادة غرفة الغوص CDWS عند اختيار مركز الغوص؟',
                    'a' => 'غرفة سياحة الغوص (CDWS) هي الجهة الرقابية الرسمية لوزارة السياحة المصرية التي تفحص جودة ونقاء هواء الأسطوانات، جاهزية الأكسجين الطبي والاتصالات على القوارب، وتراخيص المدربين. مركز سي كوليدج معتمد رسميًا من CDWS ومنظمة PADI بدرجة 5 نجوم.',
                ],
                [
                    'q' => 'كم يبلغ عدد الغواصين مع كل مرشد في رحلات سي كوليدج؟',
                    'a' => 'نلتزم بحد أقصى 4 غواصين معتمدين فقط لكل مرشد غوص PADI لضمان المتعة والأمان وعدم الاستعجال، بينما يحظى المبتدئون في الغطسات التجريبية بإشراف مباشر من مدرب PADI.',
                ],
                [
                    'q' => 'لماذا يهمني موقع المركز في المنتزه طالما أن التوصيل من الفندق مجاني؟',
                    'a' => 'حتى مع شمول التوصيل المجاني من جميع فنادق شرم الشيخ، فإن انطلاقك من شاطئ المنتزه يوفر لك شعابًا منزلية ومسبحًا في نفس المكان، ويختصر إبحار القارب السريع والزودياك إلى جزيرة تيران إلى نحو 15 دقيقة فقط!',
                ],
            ],
        ],
    ],

    /* ======================================================================
     * 9. DIVING BY SHARM HOTEL BAY: NABQ, SHARKS BAY, NAAMA & HADABA
     * ====================================================================== */
    'diving-from-nabq-sharks-bay-naama-hadaba-hotels' => [
        'slug' => 'diving-from-nabq-sharks-bay-naama-hadaba-hotels',
        'img' => 'images/sea-college-dive-club-sharm-el-sheikh-group-boat-dive-red-sea-divers.jpg',
        'read_min' => 6,
        'updated' => '2026-11-26',
        'related_ids' => ['dsd-2-boat', 'dive-6', 'sup-millionhope', 'speed-2h'],
        'en' => [
            'badge' => 'Hotel Zones & Transfers',
            'title' => 'Scuba Diving by Sharm El Sheikh Hotel Zone: Nabq, Sharks Bay, Naama & Hadaba Guide',
            'meta_title' => 'Sharm Hotel Bay Diving Guide: Nabq, Sharks Bay, Naama & More',
            'meta_desc' => 'Staying in Nabq Bay, Sharks Bay, Naama Bay or Hadaba? Compare Sharm hotel pickup times (0–25 min free transfer), local reefs, El Gharqana & Tiran access.',
            'excerpt' => 'Find exact free hotel transfer times (0 to 25 minutes), beachfront reef conditions and closest Red Sea dive sites for every resort bay in Sharm El Sheikh.',
            'aeo_answer' => 'Sea College Dive Club provides complimentary air-conditioned return hotel transfers on dive packages, boat intro dives and snorkeling trips across every Sharm El Sheikh resort zone to our beachfront PADI 5 Star base in Al Montazah: 0–3 minutes from Al Montazah / Ras Nasrani hotels, 5–8 minutes from Sharks Bay & SOHO Square, 10–15 minutes from Nabq Bay (near the Million Hope wreck at El Gharqana), 15 minutes from Naama Bay, and 15–25 minutes from Coral Bay, Hadaba (Ras Um El Sid) and Old Market.',
            'key_facts' => [
                ['Al Montazah & Ras Nasrani', '0–3 min walk/transfer · On-site at Cyrene Sharm · Facing Tiran'],
                ['Sharks Bay & SOHO Square', '5–8 min free A/C pickup (Savoy, Four Seasons, Sierra, Sunrise)'],
                ['Nabq Bay & El Gharqana', '10–15 min free A/C pickup · Closest to Million Hope wreck (+€30)'],
                ['Naama Bay & Gardens Bay', '15 min free A/C pickup · Sheltered sandy bay & central resorts'],
                ['Coral Bay, Hadaba & Old Market', '15–25 min free A/C pickup · Convenient for southern marina yachts'],
                ['Hotel Transfer Cost', '€0 (Free return pickup included on dive packages & boat trips)'],
            ],
            'sections' => [
                [
                    'h2' => 'Northern Bays: Al Montazah (0–3 min), Sharks Bay (5–8 min) & Nabq / El Gharqana (10–15 min)',
                    'p' => 'Northern Sharm El Sheikh faces the deep sapphire channel of the Straits of Tiran. Staying in Al Montazah, Sharks Bay or Nabq puts you minutes from Sea College’s beachfront training pool, House Reef and Tiran speedboat jetty — without enduring 45-minute cross-town bus rides to southern ports.',
                    'bullets' => [
                        'Al Montazah & Ras Nasrani (0–3 min): guests at Cyrene Sharm, Ivy Cyrene Island, Baron Resort, Coral Sea Sensatori and Jaz Belvedere are right beside our beachfront dive center.',
                        'Sharks Bay & SOHO Square (5–8 min): door-to-door morning pickup around 08:00–08:15 from Savoy, Sierra, Four Seasons, Grand Rotana and Sunrise Arabian Beach.',
                        'Nabq Bay & El Gharqana (10–15 min): many Nabq resorts have shallow windy reef flats with long jetties that close under yellow/red flags — our 10-minute transfer brings Rixos, Steigenberger Alcazar and Jaz Mirabel guests to sheltered Al Montazah water every day.',
                        'Bonus for Nabq divers: Nabq’s northern El Gharqana reef hosts the 174-metre MV Million Hope shipwreck (+€30 supplement, 0–22 m depth, suitable for Open Water divers!).',
                    ],
                ],
                [
                    'h2' => 'Central & Southern Bays: Naama Bay (15 min), Coral Bay & Hadaba / Ras Um El Sid (15–25 min)',
                    'p' => 'Staying in Sharm’s lively central promenade at Naama Bay or on the dramatic southern cliffs of Hadaba and Ras Um El Sid gives you fast highway links both to our Al Montazah base (for courses, pool sessions and Tiran trips) and to southern marinas (for Ras Mohammed & White Island yachts).',
                    'bullets' => [
                        'Naama Bay (15 min): fast highway pickup (~07:45–08:00) from Mövenpick, Maritim Jolie Ville, Jaz Fayrouz, Marina Sharm and Tropitel Naama Bay.',
                        'Coral Bay & Gardens Bay (12–15 min): smooth pickup from Domina Coral Bay, Reef Oasis Blue Bay and Park Regency directly to our pool, House Reef or marina.',
                        'Hadaba, Ras Um El Sid & Old Market (20–25 min): direct transfers from Reef Oasis Beach, Iberotel Palace, Sunrise Diamond, Jaz Fanara and Monte Carlo Sharm.',
                        'On full-day Ras Mohammed & White Island boat days (€55 snorkeling / €100 2-dive intro / certified packages), southern-zone guests enjoy ultra-short marina drop-offs!',
                    ],
                ],
                [
                    'h2' => 'How Hotel Pickups Work on Courses, Intro Dives & Private Speedboats',
                    'p' => 'Whether you book online via our Hotel Pickup Zone Checker or message us your hotel name and room number on WhatsApp the afternoon before, our dispatch team sends your exact gate/reception pickup time with zero middleman confusion.',
                    'bullets' => [
                        'Free return A/C transfers apply to all certified dive packages (1 to 10+ dives), Boat Intro Dives (€70/€100), snorkeling trips and private Tiran speedboats (€75–€225).',
                        'Travelling light on Day 1? Submit your wetsuit, BCD and fin sizes via our online Pre-Arrival Diver Check-In so your gear crate is waiting when your van arrives.',
                        'Family splitting activities? Non-divers can ride the same transfer to join our White Island yacht (€55 adult / €30 child) or watch kids’ Bubblemaker (€70) by our pool.',
                        'Staying in a private Sharm villa or compound (Sharm Hills, Sunny Lakes, Delta Sharm, Hay El Nour)? Free transfer covers private residences too — just drop your WhatsApp pin.',
                    ],
                ],
            ],
            'faqs' => [
                [
                    'q' => 'My Nabq Bay hotel jetty often has a red wind flag — can I still scuba dive with Sea College?',
                    'a' => 'Yes! Exposed Nabq hotel piers face northeast swells over shallow reef flats, whereas our Al Montazah House Reef (10–15 minutes south by free A/C transfer) and leeward Tiran/Ras Mohammed boat moorings remain calm and diveable year-round.',
                ],
                [
                    'q' => 'Is hotel pickup really free from Hadaba, Old Market and Nabq Bay?',
                    'a' => 'Yes. Return air-conditioned hotel transfers across all six Sharm El Sheikh zones (Nabq, Al Montazah, Sharks Bay, Naama Bay, Hadaba/Ras Um El Sid and Old Market) are included free on dive packages, boat intro dives, snorkeling trips and private speedboats.',
                ],
                [
                    'q' => 'What is El Gharqana in Nabq Bay and can beginners or snorkelers visit it?',
                    'a' => 'El Gharqana ("The Sunken Ship Area") in northern Nabq Protected Area is where the giant 174-metre MV Million Hope ran aground in 1996. Certified Open Water and Advanced divers can dive the wreck (+€30 supplement, 0–22 m), while beginners can start with a €30 Al Montazah House Reef or €100 2-dive boat intro.',
                ],
            ],
        ],
        'ar' => [
            'badge' => 'دليل مناطق الفنادق والتوصيل',
            'title' => 'دليل الغوص حسب مناطق فنادق شرم الشيخ: نبق (الغرقانة)، خليج القرش، نعمة والهضبة',
            'meta_title' => 'دليل الغوص حسب مناطق فنادق شرم الشيخ: نبق، خليج القرش ونعمة',
            'meta_desc' => 'مقيم في نبق (منطقة الغرقانة)، خليج القرش، خليج نعمة أو الهضبة؟ تعرف على مواعيد التوصيل المجاني (0–25 دقيقة) لمركزنا بالمنتزه وأقرب مواقع الغوص وتيران.',
            'excerpt' => 'اعرف مدة التوصيل المجاني المكيف من فندقك (من 0 إلى 25 دقيقة)، طبيعة الشواطئ المرجانية وأقرب مواقع الغوص لكل منطقة فندقية في شرم الشيخ.',
            'aeo_answer' => 'يوفر مركز سي كوليدج دايف كلوب انتقالات مجانية ذهابًا وإيابًا بسيارات مكيفة مع باقات الغوص والغطسات التجريبية بالقارب ورحلات السنوركل من جميع مناطق فنادق شرم الشيخ إلى مقرنا الشاطئي (PADI 5★) بالمنتزه: 0–3 دقائق من فنادق المنتزه ورأس نصراني، 5–8 دقائق من خليج القرش وسوهو سكوير، 10–15 دقيقة من خليج نبق ومنطقة الغرقانة (حطام مليون هوب)، 15 دقيقة من خليج نعمة، و15–25 دقيقة من كورال باي والهضبة (رأس أم سيد) والسوق القديم.',
            'key_facts' => [
                ['المنتزه ورأس نصراني', '0–3 دقائق · مقرنا داخل فندق سيرين شرم بمواجهة جزيرة تيران'],
                ['خليج القرش وسوهو سكوير', '5–8 دقائق توصيل مجاني (سافوي، فورسيزونز، سييرا، صن رايز أرابيان)'],
                ['خليج نبق ومنطقة الغرقانة', '10–15 دقيقة توصيل مجاني · الأقرب لحطام سفينة مليون هوب (+30€)'],
                ['خليج نعمة وجاردنز باي', '15 دقيقة توصيل مجاني عبر طريق السلام السريع'],
                ['الهضبة ورأس أم سيد والسوق القديم', '15–25 دقيقة توصيل مجاني · قريبة أيضًا من مارينا يخوت رأس محمد'],
                ['تكلفة التوصيل من الفندق', '0€ (انتقالات مكيفة مجانية ذهابًا وإيابًا مع الباقات والرحلات)'],
            ],
            'sections' => [
                [
                    'h2' => 'فنادق الشمال: المنتزه (0–3 د)، خليج القرش (5–8 د) وخليج نبق والغرقانة (10–15 د)',
                    'p' => 'تطل فنادق شمال شرم الشيخ مباشرة على مضيق تيران، ما يمنح المقيمين في المنتزه وخليج القرش وخليج نبق ميزة الوصول خلال دقائق معدودة إلى حمام السباحة التدريبي والشعاب المنزلية ومرسى القوارب السريعة في سي كوليدج دون عناء المشاوير الطويلة جنوبًا.',
                    'bullets' => [
                        'المنتزه ورأس نصراني (0–3 دقائق): نزلاء سيرين شرم، آيفي سيرين آيلاند، بارون ريزورت، كورال سي سينساتوري وجاز بيلفيدير على بُعد خطوات من شاطئنا.',
                        'خليج القرش وسوهو سكوير (5–8 دقائق): استقبال صباحي مريح (~08:00) من سافوي، فورسيزونز، جراند روتانا وصن رايز أرابيان بيتش.',
                        'خليج نبق ومنطقة الغرقانة (10–15 دقيقة): تعاني بعض سقالات فنادق نبق الطويلة من الراية الحمراء بسبب الأمواج، لذا ينقلك باصنا المجاني خلال 10 دقائق من ريكسوس وشتايجنبرجر ألكازار وجاز ميرابيل إلى مياه المنتزه الهادئة يوميًا.',
                        'ميزة إضافية لنزلاء نبق: تضم منطقة الغرقانة شرم الشيخ شمال نبق أضخم سفينة غارقة «مليون هوب» بطول 174 مترًا (+30€ إضافة لعمق 0–22م ومناسبة لـ Open Water!).',
                    ],
                ],
                [
                    'h2' => 'فنادق الوسط والجنوب: خليج نعمة (15 د)، كورال باي والهضبة / رأس أم سيد (15–25 د)',
                    'p' => 'يربط طريق السلام السريع فنادق خليج نعمة وكورال باي وهضبة أم سيد والسوق القديم بمركزنا في المنتزه (للتدريب والمسبح ورحلات تيران) وبالمارينا الجنوبية (ليخوت محمية رأس محمد والجزيرة البيضاء) بكل سلاسة.',
                    'bullets' => [
                        'خليج نعمة (15 دقيقة): توصيل مكيف (~07:45–08:00) من موفنبيك، ماريوت/ماريتيم جولي فيل، جاز فيروز، مارينا شرم وتروبيتيل نعمة.',
                        'كورال باي وجاردنز باي (12–15 دقيقة): انتقال مباشر من دومينا كورال باي وريف أواسيز بلو باي وبارك ريجنسي.',
                        'الهضبة ورأس أم سيد والسوق القديم (20–25 دقيقة): توصيل مجاني من ريف أواسيز بيتش، إيبروتيل بالاس، صن رايز دايموند، جاز فنارة ومونت كارلو.',
                        'في أيام يخت رأس محمد والجزيرة البيضاء (55€ سنوركل / 100€ غطستين تجريبيتين)، يستمتع نزلاء الهضبة ونعمة بقرب المارينا الشديد في الذهاب والعودة!',
                    ],
                ],
                [
                    'h2' => 'كيف يعمل نظام التوصيل للدورات والقوارب الخاصة والفلل السكنية؟',
                    'p' => 'سواء استخدمت أداة «فحص منطقة الفندق وموعد التوصيل» في موقعنا أو أرسلت اسم فندقك ورقم الغرفة عبر واتساب، يؤكد فريق العمليات موعد التحرك الدقيق أمام بوابة الفندق أو الاستقبال.',
                    'bullets' => [
                        'التوصيل المجاني المكيف يشمل باقات المعتمدين (1–10+ غطسات)، غوص القارب التجريبي (70€/100€)، رحلات السنوركل والقوارب السريعة الخاصة لتيران (75€–225€).',
                        'سجّل مقاسات البدلة والزعانف مسبقًا عبر صفحة «تسجيل الغواصين المسبق» لتجد صندوق معداتك جاهزًا فور وصول سيارة التوصيل.',
                        'ترافقك عائلتك غير الغواصة؟ يمكنهم ركوب نفس وسيلة النقل للانضمام لرحلة الجزيرة البيضاء (55€ بالغ / 30€ طفل) أو متابعة أطفالهم بجوار مسبح المركز.',
                        'مقيم في فيلا أو كمبوند خاص (دلتا شرم، شرم هيلز، صني ليكس، حي النور)؟ يشمل التوصيل المجاني المجمعات السكنية أيضًا بمجرد إرسال موقعك عبر واتساب.',
                    ],
                ],
            ],
            'faqs' => [
                [
                    'q' => 'سقالة فندقي في خليج نبق ترفع الراية الحمراء كثيرًا بسبب الرياح — هل يمكنني الغوص معكم؟',
                    'a' => 'نعم بالتأكيد! تتأثر سقالات نبق المفتوحة بالأمواج السطحية، بينما تتمتع الشعاب المنزلية بمركزنا في المنتزه (10–15 دقيقة بالتوصيل المجاني) ومراسي القوارب المحمية في تيران ورأس محمد بهدوء يسمح بالغوص طوال العام.',
                ],
                [
                    'q' => 'هل التوصيل مجاني فعلًا من الهضبة والسوق القديم وخليج نبق؟',
                    'a' => 'نعم، الانتقالات ذهابًا وإيابًا بسيارة مكيفة مشمولة مجانًا من جميع مناطق شرم الشيخ الست (نبق، المنتزه، خليج القرش، خليج نعمة، الهضبة/رأس أم سيد، والسوق القديم) مع باقات الغوص ورحلات القارب والسنوركل.',
                ],
                [
                    'q' => 'أين تقع منطقة الغرقانة في شرم الشيخ وهل يمكن الغوص فيها؟',
                    'a' => 'تقع منطقة الغرقانة شمال محمية خليج نبق على بُعد 10–15 دقيقة من المنتزه، وسُميت بذلك لجنوح السفينة العملاقة مليون هوب (174م) عليها عام 1996. يمكن لحاملي Open Water وAdvanced الغوص عليها (+30€ إضافة لعمق 0–22م).',
                ],
            ],
        ],
    ],

    /* ======================================================================
     * 10. WHITE ISLAND & RAS MOHAMMED TICKETS, SINAI VISA & BOAT GUIDE
     * ====================================================================== */
    'white-island-ras-mohammed-tickets-visa-snorkeling-guide' => [
        'slug' => 'white-island-ras-mohammed-tickets-visa-snorkeling-guide',
        'img' => 'images/fleet/sea-college-nizar-yacht-02-ras-mohammed-nov2026.jpg',
        'read_min' => 6,
        'updated' => '2026-11-26',
        'related_ids' => ['snork-ras-adult', 'speed-2h', 'dsd-2-boat', 'private-1-5'],
        'en' => [
            'badge' => 'Marine Parks & Visa Rules',
            'title' => 'White Island & Ras Mohammed 2026 Guide: Park Tickets, Sinai Only Visa & Boat Options',
            'meta_title' => 'White Island & Ras Mohammed Guide: €55 Boat, Park Fee & Visa',
            'meta_desc' => 'Ras Mohammed & White Island boat guide (€55 incl. €5 park ticket & lunch) vs €150 Tiran private speedboat + Sinai Only free stamp vs $25 Egypt visa rules.',
            'excerpt' => 'Everything you need before booking Ras Mohammed & White Island or Tiran Island: €5 park fee rules, free Sinai Only airport stamp vs $25 Egypt visa, and yacht vs private speedboat.',
            'aeo_answer' => 'You do NOT need the $25 full Egypt tourist visa to visit Ras Mohammed National Park, White Island or the Straits of Tiran from Sharm El Sheikh — the free 15-day "Sinai Only" airport stamp covers both boat and land trips (the $25 full Egypt visa is only required offshore for the SS Thistlegorm wreck in the Gulf of Suez or trips outside South Sinai). Sea College’s full-day White Island & Ras Mohammed yacht trip costs €55 per adult (€30 child 5–12) with the €5 park ticket, lunch, drinks, gear and hotel transfers included, while a private 2-hour Tiran speedboat is €150 per boat.',
            'key_facts' => [
                ['White Island & Ras Mohammed Yacht', '€55 Adult / €30 Child (5–12) — €5 park ticket & lunch INCLUDED'],
                ['Tiran Private RIB / Speedboat', '€150 per boat (2 hours, 2 guests · 15 min from Al Montazah)'],
                ['Full-Day Private Yacht Charter', '€550 (1–5 pax) · €650 (6–10) · €900 (11–15) · €1,100 (16–20)'],
                ['Sinai Only Free Stamp (15 Days)', 'VALID for Ras Mohammed (boat & bus), White Island, Tiran & Dahab'],
                ['$25 Full Egypt Visa Required?', 'ONLY needed for SS Thistlegorm wreck (Sha’ab Ali) or Cairo/Luxor'],
                ['Marina Manifest Requirement', 'Clear smartphone photo of passport ID page + entry stamp'],
            ],
            'sections' => [
                [
                    'h2' => 'Free "Sinai Only" Airport Stamp vs. $25 Full Egypt Visa: Exact Marine Rules',
                    'p' => 'One of the most searched questions at Sharm El Sheikh International Airport (SSH) is whether travellers must buy the $25 USD sticker visa at the bank desk before immigration just to join a Ras Mohammed boat trip. Here is the exact Egyptian Coast Guard and National Park rule.',
                    'bullets' => [
                        'Free 15-day "Sinai Only" stamp: 100% valid for Ras Mohammed National Park by yacht (€55) AND by overland bus (€60), White Island sandbar, Straits of Tiran, Al Montazah, Nabq (El Gharqana) and Dahab!',
                        'When you DO need the $25 full Egypt visa: mandatory if you plan to dive the WWII SS Thistlegorm wreck (+€150 at Sha’ab Ali in the Gulf of Suez), fly/travel to Cairo or Luxor, or stay longer than 15 days.',
                        'Pro tip for Advanced divers: if there is ANY chance you want to dive the SS Thistlegorm during your holiday, buy the $25 visa sticker at SSH airport on arrival — you cannot upgrade a Sinai stamp at the marina!',
                        'For daily Coast Guard boat manifests, a clear photo of your passport photo page and arrival stamp on your phone is sufficient (bring physical passport on bus trips to Ras Mohammed or Dahab).',
                    ],
                ],
                [
                    'h2' => 'Ras Mohammed & White Island Yacht (€55) vs. Bus (€60) vs. Boat Intro (€100)',
                    'p' => 'Ras Mohammed’s dramatic peninsula splits terrestrial desert landmarks from offshore coral walls and the tidal White Island sandbar — often called the "Maldives of Egypt" for its waist-deep neon-turquoise lagoon.',
                    'bullets' => [
                        'Full-Day White Island & Ras Mohammed Yacht (€55 adult / €30 child ages 5–12, ~8h): includes the €5 Marine Park ticket, return A/C hotel transfers, buffet lunch, soft drinks, mask, life vest and PADI snorkeling guide.',
                        'Want to add scuba on the exact same yacht? Book Quick Boat Intro (€70, 1 dive) or 2-Dive Boat Intro (€100) so beginners and snorkeling family members share one boat.',
                        'Ras Mohammed Half-Day Bus Tour (€60, 08:00–13:30, min. 6 guests): visits Gate of Allah, Mangrove channel, Earthquake crack, Magic Lake and shore reefs with zero boat motion.',
                        'Non-swimmers & kids welcome: child-sized buoyancy vests, lifebuoy rings and in-water PADI guides accompany every snorkeling stop.',
                    ],
                ],
                [
                    'h2' => 'Shared Yacht vs. Private Tiran Speedboat (€150) vs. Private Yacht (€550)',
                    'p' => 'Not every family or couple wants an 8-hour shared excursion schedule. Comparing transit time and per-person charter math helps you pick between Ras Mohammed’s southern sandbar and Tiran’s northern lagoons.',
                    'bullets' => [
                        '2-Hour Private Tiran Speedboat (€150 per boat for 2 guests; +€75 per extra guest up to 5): launches from Al Montazah directly opposite Tiran — 15 minutes to Gordon, Laguna and Jackson Reefs!',
                        '1-Hour Local Reef Private Speedboat (€75 per boat for up to 3 guests — just €25/person!) or 3-Hour Tiran Speedboat (€225 for 2 guests) for maximum half-day privacy.',
                        'Full-Day Private Boat Charter: €550 (1–5 guests), €650 (6–10 guests — just €65/person for 10!), €900 (11–15) or €1,100 (16–20 — matching the €55 public boat fare at 20 guests!).',
                        'Note on park fees: €5/person Marine Park ticket IS included in the €55/€30 shared Ras Mohammed yacht and €70/€100 boat intros, while private charters itemize €5/person park fees per passenger.',
                    ],
                ],
            ],
            'faqs' => [
                [
                    'q' => 'Can I visit Ras Mohammed and White Island with the free Sinai Only stamp?',
                    'a' => 'Yes! Both the full-day White Island & Ras Mohammed yacht trip (€55) and the Ras Mohammed land bus tour (€60) lie inside the South Sinai free-stamp zone, so the free 15-day "Sinai Only" airport stamp is completely valid. You only need the $25 Egypt visa if diving the SS Thistlegorm wreck.',
                ],
                [
                    'q' => 'Is the €5 Ras Mohammed National Park ticket included in the €55 boat price?',
                    'a' => 'Yes — Sea College’s €55 adult and €30 child (ages 5–12) White Island & Ras Mohammed yacht tickets are all-inclusive of the €5 Marine Park entry ticket, hotel pickup/drop-off, freshly cooked buffet lunch, soft drinks, mask and life jacket.',
                ],
                [
                    'q' => 'Should we book the €55 Ras Mohammed Yacht or €150 Tiran Private Speedboat?',
                    'a' => 'Choose the €55 Ras Mohammed Yacht if you want a relaxed 8-hour day with White Island sandbar and hot buffet lunch included. Choose the €150 Private Tiran Speedboat (from Al Montazah) if you want your own private boat, zero crowds and a fast 15-minute crossing to Tiran’s coral lagoons in a 2-hour window.',
                ],
            ],
        ],
        'ar' => [
            'badge' => 'تذاكر المحميات وقواعد الفيزا',
            'title' => 'دليل الجزيرة البيضاء ومحمية رأس محمد 2026: التذاكر، ختم سيناء المجاني واللانش الخاص',
            'meta_title' => 'دليل الجزيرة البيضاء ورأس محمد: تذكرة المحمية والفيزا واليخت',
            'meta_desc' => 'دليل رحلة رأس محمد والجزيرة البيضاء باليخت (55€ شاملة تذكرة المحمية 5€ والغداء) مقابل لانش تيران الخاص (150€) وقواعد ختم سيناء المجاني وتأشيرة 25 دولار.',
            'excerpt' => 'كل ما تحتاج معرفته قبل حجز رحلة الجزيرة البيضاء ورأس محمد أو جزيرة تيران: شمول تذكرة المحمية (5€)، الفرق بين ختم سيناء المجاني وفيزا 25$، واليخت مقابل اللانش السريع.',
            'aeo_answer' => 'لا تحتاج إلى تأشيرة مصر الكاملة (25 دولارًا) لزيارة محمية رأس محمد أو الجزيرة البيضاء أو جزيرة تيران من شرم الشيخ — فختم «سيناء فقط Sinai Only» المجاني بالمطار (لمدة 15 يومًا) كافٍ تمامًا لرحلات اليخت والباص (بينما تُشترط تأشيرة الـ 25$ بحريًا فقط عند السفر لحطام سفينة ثيستلجورم بخليج السويس أو خارج جنوب سيناء). تبلغ تكلفة رحلة يخت الجزيرة البيضاء ورأس محمد ليوم كامل 55€ للبالغ (30€ للطفل 5–12 سنة) شاملة تذكرة المحمية (5€) والغداء والمشروبات والانتقالات، بينما يبلغ القارب السريع الخاص لتيران 150€ لساعتين.',
            'key_facts' => [
                ['يخت الجزيرة البيضاء ورأس محمد', '55€ بالغ / 30€ طفل (5–12) — شاملة تذكرة المحمية 5€ والغداء'],
                ['لانش سريع خاص لجزيرة تيران', '150€ للقارب (ساعتان لضيفين · 15 دقيقة فقط من شاطئ المنتزه)'],
                ['تأجير يخت خاص ليوم كامل', '550€ (1–5 ضيوف) · 650€ (6–10) · 900€ (11–15) · 1,100€ (16–20)'],
                ['ختم سيناء المجاني (Sinai Only)', 'صالح 100% لرأس محمد (يخت وباص) والجزيرة البيضاء وتيران ودهب'],
                ['متى تلزم تأشيرة مصر الكاملة (25$)؟', 'مطلوبة فقط لغطسة حطام ثيستلجورم (شعب علي) أو السفر للقاهرة/الأقصر'],
                ['المطلوب لتصريح المارينا', 'صورة واضحة لجواز السفر (أو الهوية للمصريين) على الهاتف'],
            ],
            'sections' => [
                [
                    'h2' => 'ختم سيناء المجاني (Sinai Only) مقابل تأشيرة 25 دولار: القاعدة الرسمية الدقيقة',
                    'p' => 'يتساءل الكثير من المسافرين في مطار شرم الشيخ الدولي عمّا إذا كان يجب شراء ملصق التأشيرة بقيمة 25 دولارًا لمجرد الذهاب في رحلة بحرية إلى محمية رأس محمد أو تيران. إليك القاعدة الرسمية المعتمدة من إدارة المحميات وخفر السواحل.',
                    'bullets' => [
                        'ختم «سيناء فقط Sinai Only» المجاني (15 يومًا): صالح تمامًا لرحلة يخت رأس محمد والجزيرة البيضاء (55€)، ورحلة رأس محمد البرية بالباص (60€)، ومضيق تيران، ونبق (الغرقانة)، ودهب!',
                        'متى تحتاج تأشيرة مصر الكاملة (25$)؟ تصبح إلزامية فقط إذا كنت غواصًا متقدمًا ترغب في رحلة حطام سفينة ثيستلجورم (+150€ في منطقة شعب علي بخليج السويس) أو السفر للقاهرة أو الإقامة أكثر من 15 يومًا.',
                        'نصيحة مهمة للغواصين المتقدمين: إذا كنت تفكر في غوص ثيستلجورم، اشترِ ملصق الـ 25$ في المطار فور الوصول لأنه لا يمكن تعديل ختم سيناء على رصيف المارينا!',
                        'في الرحلات البحرية اليومية تكفي صورة واضحة لصفحة بيانات جواز السفر وختم الدخول على هاتفك لتسجيل كشف المارينا (وأحضر الجواز الأصلي في رحلات الباص البرية).',
                    ],
                ],
                [
                    'h2' => 'يخت رأس محمد والجزيرة البيضاء (55€) أم الباص البري (60€) أم الغوص التجريبي (100€)؟',
                    'p' => 'تجمع محمية رأس محمد بين اللسان الرملي الفيروزي الساحر للجزيرة البيضاء ("مالديف مصر") والجدران المرجانية البحرية من جهة، وبين المعالم الصحراوية والجيولوجية البرية من جهة أخرى.',
                    'bullets' => [
                        'رحلة يخت الجزيرة البيضاء ورأس محمد الكاملة (55€ للبالغ / 30€ للطفل 5–12 سنة، ~8 ساعات): شاملة تذكرة دخول المحمية (5€)، الانتقالات المكيفة، غداء البوفيه، المشروبات، القناع وسترة النجاة.',
                        'ترغب في تجربة الغوص بالمعدات مع عائلتك على نفس اليخت؟ احجز غطسة قارب تجريبية (70€) أو غطستين بالقارب (100€ شاملة الكل) لتركبوا جميعًا يختًا واحدًا.',
                        'رحلة رأس محمد بالباص (60€، نصف يوم 08:00–13:30، حد أدنى 6 ضيوف): تزور بوابة الله، قناة المانجروف، شق الزلزال، والبحيرة السحرية مع سنوركل شاطئي بدون ركوب قارب.',
                        'مناسبة لغير السباحين والأطفال: نوفر سترات نجاة بجميع المقاسات وأطواق طفو ومرافقة مرشدين محترفين داخل الماء في كل وقفة.',
                    ],
                ],
                [
                    'h2' => 'اليخت المشترك مقابل اللانش السريع الخاص لتيران (150€) واليخت الخاص (550€)',
                    'p' => 'إذا كنت تبحث عن الخصوصية التامة لعائلتك أو في شهر العسل دون الالتزام بـ 8 ساعات مع مجموعة كبيرة، فإن موقعنا في المنتزه يمنحك أسرع وصول خاص في شرم الشيخ.',
                    'bullets' => [
                        'قارب سريع خاص لجزيرة تيران لمدة ساعتين (150€ للقارب لضيفين؛ +75€ لكل ضيف إضافي حتى 5): ينطلق من شاطئ المنتزه ليصل إلى بحيرات وشعاب تيران في 15 دقيقة فقط!',
                        'يتوفر أيضًا قارب سريع خاص لمدة ساعة للشعاب القريبة بـ 75€ للقارب (حتى 3 ضيوف — أي 25€ للفرد!) أو 3 ساعات لتيران بـ 225€.',
                        'تأجير يخت خاص ليوم كامل: 550€ (1–5 ضيوف)، أو 650€ (6–10 ضيوف — أي 65€ للفرد عند 10 أشخاص!)، أو 900€ (11–15)، أو 1,100€ (16–20 ضيفًا — بنفس سعر التذكرة المشتركة 55€ للفرد!).',
                        'ملاحظة التذاكر: رسوم المحمية (5€ للفرد) مشمولة مسبقًا في تذكرة اليخت المشترك (55€/30€) وغوص القارب التجريبي (70€/100€)، بينما تُحسب منفصلة لكل راكب في القوارب الخاصة.',
                    ],
                ],
            ],
            'faqs' => [
                [
                    'q' => 'هل يكفي ختم سيناء المجاني لزيارة محمية رأس محمد والجزيرة البيضاء؟',
                    'a' => 'نعم بالتأكيد! تقع محمية رأس محمد والجزيرة البيضاء ومضيق تيران بالكامل ضمن نطاق جنوب سيناء المسموح به بختم المطار المجاني (15 يومًا)، ولا تلزم تأشيرة الـ 25$ إلا لرحلة حطام ثيستلجورم أو السفر للقاهرة.',
                ],
                [
                    'q' => 'هل تذكرة دخول محمية رأس محمد (5€) مشمولة في سعر رحلة اليخت 55€؟',
                    'a' => 'نعم، سعر التذكرة 55€ للبالغ و30€ للطفل (5–12 سنة) شامل بالكامل لتذكرة دخول المحمية (5€)، والتوصيل المكيف من وإلى الفندق، وغداء البوفيه والمشروبات والقناع وسترة النجاة.',
                ],
                [
                    'q' => 'أيهما أنسب لنا: يخت رأس محمد والجزيرة البيضاء (55€) أم لانش تيران الخاص (150€)؟',
                    'a' => 'اختر يخت رأس محمد (55€ للفرد) ليوم بحري كامل (8 ساعات) يشمل الجزيرة البيضاء والغداء. واختر اللانش السريع الخاص لتيران (150€ للقارب من المنتزه) إذا أردت خصوصية VIP تامة ووصولًا سريعًا خلال 15 دقيقة إلى شعاب تيران في ساعتين.',
                ],
            ],
        ],
    ],

    /* ======================================================================
     * 11. COUPLES & MIXED-LEVEL BOAT DAY (CERTIFIED DIVER + INTRO / SNORKEL)
     * ====================================================================== */
    'couples-mixed-level-diving-snorkeling-boat-sharm' => [
        'slug' => 'couples-mixed-level-diving-snorkeling-boat-sharm',
        'img' => 'images/clients/sea-college-real-guests-boat-group-red-sea.jpg',
        'read_min' => 6,
        'updated' => '2026-12-01',
        'related_ids' => ['dsd-2-boat', 'snork-ras-adult', 'dive-6', 'private-1-5'],
        'en' => [
            'badge' => 'Couples & Families Guide',
            'title' => 'Couples & Mixed-Level Boat Day in Sharm El Sheikh: Certified Divers, Beginners & Snorkelers on One Yacht',
            'meta_title' => 'Couples Diving & Snorkeling Same Boat Sharm | Sea College',
            'meta_desc' => 'How certified divers, first-time intro divers (€70–€100) & snorkelers (€55) share one yacht in Sharm El Sheikh: itineraries, 1-on-1 safety & EUR breakdown.',
            'excerpt' => 'Travelling with a non-diving partner or kids? See how Sea College keeps certified divers, 1-on-1 first-time intro divers and snorkelers together on the exact same Red Sea yacht.',
            'aeo_answer' => 'At Sea College Dive Club in Sharm El Sheikh, certified scuba divers, first-time beginners and surface snorkelers travel together on the exact same motor yacht (Oceano, Nizar or Omar 4) to Ras Mohammed or Tiran Island. While the certified diver joins a small guided group (max 4 divers per PADI guide, from €35/dive in packages), their partner can book a 1-on-1 Boat Intro Dive (€70 for 1 dive or €100 for 2 dives, park ticket & lunch included) or full-day Snorkeling (€55 adult / €30 child 5–12) and reunite on the sun deck and buffet lunch between stops.',
            'key_facts' => [
                ['Same Yacht Guarantee', 'Certified divers, 1-on-1 intro divers & snorkelers board ONE yacht'],
                ['Certified Partner Rate', '€85 (2 dives) or €35/dive in 6–10 dive packs (+€10 boat / €5 park)'],
                ['Beginner Partner (Boat Intro)', '€70 (1 dive) or €100 (2 dives) — gear, lunch & €5 park fee INCLUDED'],
                ['Snorkeling Partner / Kids', '€55 Adult / €30 Child (5–12) · Under 5 FREE (all-inclusive)'],
                ['Group Size Ratios', '1-on-1 PADI instructor for beginners · Max 4 certified divers/guide'],
                ['Private Couple Upgrade', '€150 Tiran 2h Private Speedboat or €550 Full-Day Private Yacht'],
            ],
            'sections' => [
                [
                    'h2' => 'How a Mixed-Level Yacht Day Works Without Splitting Up Your Holiday',
                    'p' => 'Many large Sharm dive centers separate certified drift boats from beginner and snorkeling excursions — forcing couples and families onto different boats for 8 hours. Sea College’s multi-guide crew structure on Oceano, Nizar and Omar 4 solves this seamlessly.',
                    'bullets' => [
                        'Shared pickup & sun deck: your hotel van picks you up together (08:00–08:45), and you share the shaded salon, upper sun mattresses and freshly cooked onboard buffet lunch all day.',
                        'Dual PADI teams at calm moorings: at Ras Mohammed and Tiran lagoons, certified divers explore the outer coral wall (18–30 m, max 4 divers per guide) while a dedicated PADI instructor takes your partner 1-on-1 over the calm sandy coral plateau (max 6–12 m) or leads guided surface snorkeling.',
                        'Non-swimmers welcome: beginner Discover Scuba Boat Intros (€70 / €100) require zero swimming skill — your instructor holds your buoyancy vest from the stern platform and back.',
                    ],
                ],
                [
                    'h2' => 'Exact Couple & Family EUR Cost Scenarios (Zero Hidden Marina Fees)',
                    'p' => 'Transparent upfront EUR pricing lets you compare every combination before you message our concierge on WhatsApp (€0 online card deposit required).',
                    'bullets' => [
                        'Scenario A — Certified Diver + Snorkeling Partner: €85 (2-dive pack) + €10 boat + €5 park (plus €25 gear only if renting) + €55 all-inclusive Snorkeling ticket = from €155 total for both!',
                        'Scenario B — Certified Diver + Beginner 2-Dive Boat Intro Partner: certified 2-dive day + €100 All-Inclusive Boat Intro (gear, lunch, transfers & €5 park ticket already included!).',
                        'Scenario C — Family with Kids (Ages 8–12): kids aged 8–9 can try shallow PADI Bubblemaker (€70) at our Al Montazah pool/reef, while ages 10+ can join full Boat Intro Dives alongside parents.',
                    ],
                ],
                [
                    'h2' => 'Want 100% Privacy? Compare Shared Yacht vs. Private Speedboat & Yacht',
                    'p' => 'For honeymooners, anniversaries or families who want flexible departure times and private underwater photography, private charters from Al Montazah are surprisingly affordable.',
                    'bullets' => [
                        '2-Hour Private Tiran Speedboat (€150 per boat for 2 guests): reaches Jackson & Laguna Reefs in 15 minutes from Al Montazah — ideal for snorkeling couples short on time.',
                        'Full-Day Private Yacht Charter (€550 for 1–5 guests, €650 for 6–10 guests): your own yacht, chef, crew and custom PADI instructor schedule to White Island or Tiran.',
                        'Tip when booking online: add both items to your booking cart on our Prices page (or mention "Same Boat Couple" on WhatsApp) so operations assigns you to the same vessel manifest.',
                    ],
                ],
            ],
            'faqs' => [
                [
                    'q' => 'Can my certified partner dive alongside me during my first-time Intro Dive?',
                    'a' => 'Yes! On one of the moorings, a certified diver is welcome to join their beginner partner’s shallow 6–10 m reef tour so you share your first underwater Red Sea photos together, while still enjoying a deeper 18–30 m wall dive on the other stop.',
                ],
                [
                    'q' => 'Does my non-swimming partner need to know how to swim for Boat Snorkeling or Intro Diving?',
                    'a' => 'No. Snorkelers wear fitted buoyancy vests and hold a floating ring towed by an in-water PADI guide, while Boat Intro Divers (€70 / €100) enter from the stern ladder 1-on-1 with an instructor controlling buoyancy at all times.',
                ],
                [
                    'q' => 'How do we make sure we are placed on the exact same yacht?',
                    'a' => 'Submit both guests inside a single reservation on our website or WhatsApp (+20 10 33991525). Our operations desk links your names under one cabin/manifest group on Oceano, Nizar or Omar 4.',
                ],
            ],
        ],
        'ar' => [
            'badge' => 'دليل الأزواج والعائلات',
            'title' => 'رحلة يخت واحدة للأزواج والعائلات في شرم الشيخ: غواص معتمد + غطسة تجريبية أو سنوركل معًا',
            'meta_title' => 'غوص وسنوركل الأزواج والعائلات على نفس اليخت بشرم الشيخ',
            'meta_desc' => 'كيف يشارك الغواص المعتمد شريكه المبتدئ (70€–100€ غوص قارب) أو محبي السنوركل والأطفال (55€/30€) على نفس اليخت الفاخر في شرم الشيخ بدون انفصال.',
            'excerpt' => 'هل تحمل رخصة غوص بينما يفضل شريكك تجربة الغوص لأول مرة أو السنوركل؟ اكتشف كيف يجمع أسطول Sea College الزوجين والعائلة على يخت واحد في رأس محمد وتيران.',
            'aeo_answer' => 'في مركز Sea College Dive Club بشرم الشيخ، يسافر الغواصون المعتمدون والمبتدئون لأول مرة وهواة السنوركل معًا على نفس اليخت الكبير (Oceano أو Nizar أو Omar 4) إلى رأس محمد أو تيران دون الحاجة للانفصال! بينما ينضم الغواص المعتمد لمجموعة صغيرة (حد أقصى 4 غواصين للمرشد، من 35€/غطسة بالباقات)، يستمتع الشريك بغطسة تجريبية مدرب 1-لـ-1 من اليخت (70€ لغطسة أو 100€ لغطستين شاملة الغداء وتذكرة المحمية) أو سنوركل متكامل (55€ بالغ / 30€ طفل).',
            'key_facts' => [
                ['ضمان اليخت الواحد', 'الغواص المعتمد + المبتدئ + السنوركل على متن نفس اليخت طوال اليوم'],
                ['تكلفة الغواص المعتمد', '85€ (غطستان) أو 35€/غطسة بالباقات (+10€ قارب / 5€ محمية)'],
                ['الشريك المبتدئ (غوص قارب)', '70€ (غطسة) أو 100€ (غطستان) شاملة المعدات والغداء وتذكرة المحمية'],
                ['تذكرة السنوركل والأطفال', '55€ للبالغ · 30€ للطفل (5–12 سنة) · مجانًا تحت 5 سنوات'],
                ['معايير الأمان والمرافقة', 'مدرب PADI خاص 1-لـ-1 للمبتدئ · حد أقصى 4 معتمدين لكل مرشد'],
                ['خيار الخصوصية الكاملة VIP', 'لانش تيران الخاص 150€ (ساعتان) أو يخت خاص 550€ ليوم كامل'],
            ],
            'sections' => [
                [
                    'h2' => 'كيف يقضي الغواص المعتمد وشريكه غير الغواص يومًا كاملًا على يخت واحد؟',
                    'p' => 'تفصل العديد من المراكز قوارب الغواصين المحترفين عن قوارب السنوركل والمبتدئين، مما يضطر الأزواج لقضاء إجازتهم منفصلين. على يخوت Sea College الفسيحة نجمع المستويين بسلاسة وأمان.',
                    'bullets' => [
                        'توصيل واستراحة مشتركة: تقلّكم سيارة مكيفة واحدة صباحًا، وتجتمعون طوال اليوم على سطح التشميس والصالون المكيف وبوفيه الغداء الساخن.',
                        'فريقان متخصصان عند الرسو: بينما يستكشف المعتمدون الجدار المرجاني (18–30م بحد أقصى 4 غواصين)، يرافق مدرب PADI شريكك 1-لـ-1 في منطقة الشعاب الضحلة الهادئة (6–12م) أو في جولة سنوركل موجهة.',
                        'لا يُشترط إجادة السباحة إطلاقًا: سواء في الغوص التجريبي أو السنوركل، يوفر المدرب وسترة الطفو أمانًا كاملًا من السلم الخلفي لليخت وحتى العودة.',
                    ],
                ],
                [
                    'h2' => 'أمثلة حقيقية للتكلفة باليورو للأزواج والعائلات (بدون رسوم خفية)',
                    'p' => 'تتيح لك أسعارنا الواضحة بحجز 0€ دفعة مقدمة اختيار الباقة المثالية لكما قبل الوصول.',
                    'bullets' => [
                        'الخيار الأول — غواص معتمد + مرافق سنوركل: يوم غطستين للمعتمد + تذكرة سنوركل شاملة (55€ شاملة الغداء وتذكرة المحمية 5€ والانتقالات).',
                        'الخيار الثاني — غواص معتمد + غوص تجريبي للشريك: يختبر شريكك غطستين حقيقيتين من اليخت بـ 100€ شاملة المعدات والغداء وتذكرة المحمية دون أي إضافات!',
                        'الخيار الثالث — العائلات مع أطفال: الأطفال من 10 سنوات فأكثر يمكنهم تجربة غوص اليخت، ومن 8–9 سنوات يجربون برنامج PADI Bubblemaker (70€) في المسبح والشاطئ.',
                    ],
                ],
                [
                    'h2' => 'متى تختارون اللانش السريع الخاص (150€) أو اليخت الخاص (550€)؟',
                    'p' => 'في شهر العسل أو المناسبات الخاصة، تمنحك القوارب الخاصة من المنتزه حرية اختيار مواعيد التحرك والتصوير تحت الماء بخصوصية تامة.',
                    'bullets' => [
                        'لانش تيران السريع لساعتين (150€ للقارب لضيفين): يصل لشعاب تيران في 15 دقيقة فقط من المنتزه.',
                        'يخت خاص ليوم كامل (550€ لـ 1–5 ضيوف، أو 650€ لـ 6–10 ضيوف): يخت كامل بطاقمه وطباخه ومرشد غوص خاص نحو الجزيرة البيضاء أو تيران.',
                        'عند الحجز أونلاين أو عبر واتساب، أضف الخدمتين في سلة واحدة ليتم تثبيت اسميكما تلقائيًا على نفس اليخت.',
                    ],
                ],
            ],
            'faqs' => [
                [
                    'q' => 'هل يمكنني كغواص معتمد الغوص بجانب شريكي خلال غطسته التجريبية الأولى؟',
                    'a' => 'نعم بكل سرور! يمكنك مشاركة شريكك المبتدئ في إحدى الغطستين على عمق 6–10 أمتار لالتقاط صور تذكارية رائعة معًا، ثم الاستمتاع بغطستك الثانية العميقة (18–30م) مع مجموعة المعتمدين.',
                ],
                [
                    'q' => 'شريكتي لا تجيد السباحة، هل يمكنها مرافقتي على اليخت وتجربة السنوركل أو الغوص؟',
                    'a' => 'نعم 100%! نوفر سترات طفو مريحة وأطواق نجاة يرافقها مرشد محترف في الماء للسنوركل، وفي الغوص التجريبي يمسك المدرب بسترة الطفو 1-لـ-1 طوال الوقت.',
                ],
                [
                    'q' => 'كيف نضمن وضعنا على نفس القارب عند الحجز؟',
                    'a' => 'احجز للاثنين في طلب واحد عبر موقعنا أو أرسل رسالة واتساب واحدة (+20 10 33991525) وسيسجلكما فريق العمليات معًا في نفس قائمة اليخت وسيارة التوصيل.',
                ],
            ],
        ],
    ],

    /* ======================================================================
     * 12. DAHAB BLUE HOLE & CANYON DAY TRIP FROM SHARM EL SHEIKH
     * ====================================================================== */
    'dahab-blue-hole-canyon-day-trip-from-sharm-el-sheikh' => [
        'slug' => 'dahab-blue-hole-canyon-day-trip-from-sharm-el-sheikh',
        'img' => 'images/items/sea-college-sharm-dahab-dive-trip-from-sharm-el-sheikh.jpg',
        'read_min' => 7,
        'updated' => '2026-12-01',
        'related_ids' => ['sup-dahab', 'dive-6', 'aowd', 'sup-thistlegorm'],
        'en' => [
            'badge' => 'Iconic Expedition Guide',
            'title' => 'Dahab Blue Hole & Canyon Diving Day Trip from Sharm El Sheikh: Depths, Safety & €115 Guide',
            'meta_title' => 'Dahab Blue Hole & Canyon Dive Trip from Sharm | €115 Guide',
            'meta_desc' => 'Dive Dahab’s legendary Blue Hole (The Bells to Saddle, 7–28m) & Canyon from Sharm El Sheikh (+€115 supplement): cert rules, Sinai stamp & full-day schedule.',
            'excerpt' => 'Everything certified divers need to know before booking a full-day Red Sea expedition from Sharm El Sheikh to Dahab’s famous Bells, Blue Hole and Canyon.',
            'aeo_answer' => 'Certified divers staying in Sharm El Sheikh can dive both the Dahab Blue Hole (via The Bells chimney entry across the 7 m coral saddle) and The Canyon in a single full-day guided road expedition (+€115 Dahab supplement added to a 2-dive package day, minimum 4 divers, book 48h ahead). Recreational dives stay strictly within 18–30 m no-decompression limits (PADI Advanced Open Water recommended; free 15-day "Sinai Only" airport stamp is 100% valid — bring your physical passport for the coastal checkpoint).',
            'key_facts' => [
                ['Excursion Supplement', '+€115 per diver added onto a 2-dive package day (min. 4 divers)'],
                ['Signature 2-Dive Profile', 'Dive 1: The Canyon (12–30 m) · Dive 2: The Bells → Blue Hole (7–28 m)'],
                ['Recommended Certification', 'PADI Advanced Open Water (30 m) · Experienced OWD max 18 m profile'],
                ['Transfer Time from Sharm', '~75–85 min scenic Sinai desert & Gulf of Aqaba coastal A/C drive'],
                ['Visa & Passport Rule', 'Free "Sinai Only" stamp VALID · Original physical passport mandatory'],
                ['Advance Booking Window', 'Minimum 48 hours ahead for tourist police & park permits'],
            ],
            'sections' => [
                [
                    'h2' => 'Dive 1 & Dive 2: How Recreational Divers Experience The Canyon & Blue Hole Safely',
                    'p' => 'Located 85 km north of Sharm El Sheikh along the dramatic Sinai mountains, Dahab offers volcanic fault-line topography completely different from Ras Mohammed’s boat reefs. Sea College runs strictly recreational, small-group profiles (max 4 divers per PADI guide).',
                    'bullets' => [
                        'Dive 1 — The Dahab Canyon (12–30 m): enter through a calm sandy lagoon, glide across coral domes teeming with anthias, and peer into the sunlit volcanic fissure filled with thousands of shimmering glassfish at 18–26 m.',
                        'Dive 2 — The Bells to the Blue Hole (7–28 m): experienced Advanced divers enter at "The Bells" open-face chimney, descend along a vertical coral wall to 26–28 m, swim along the cobalt outer drop-off, and cross over the vibrant 7 m coral Saddle directly into the tranquil Blue Hole!',
                        'Uncompromising safety: recreational divers NEVER approach or enter the 55 m technical Arch — staying within clear, sunlit no-decompression recreational depths with conservative gas management.',
                    ],
                ],
                [
                    'h2' => 'Full-Day Sharm-to-Dahab Expedition Itinerary & Bedouin Café Lunch',
                    'p' => 'Unlike boat days from the marina, a Dahab expedition combines Sinai desert scenery, shore-entry reef walls and laid-back Bedouin seaside hospitality.',
                    'bullets' => [
                        '07:00–07:30: Private air-conditioned pickup from your Sharm El Sheikh hotel with all tanks, weights and pre-checked scuba kits loaded by our crew.',
                        'Morning dive at The Canyon followed by hot mint tea and surface interval in a shaded Bedouin beachfront rest house.',
                        'Midday dive from The Bells into the Blue Hole, followed by a freshly grilled seaside lunch overlooking the Gulf of Aqaba and Saudi mountains before returning to Sharm (~17:00).',
                    ],
                ],
                [
                    'h2' => 'Transparent Pricing, Passport Checkpoints & Upgrading to Advanced First',
                    'p' => 'Because Dahab’s signature formations sit between 18 m and 28 m, holding your 30 m Advanced card unlocks the full Bells-to-Blue-Hole wall profile.',
                    'bullets' => [
                        'How the €115 supplement works: add +€115 onto 1 day (2 dives) from your certified dive package (e.g. €35/dive inside a 6- or 10-dive pack, or €85 standalone 2 dives). Minimum 4 divers per departure.',
                        'Only Open Water (18 m) certified? Complete PADI Advanced Open Water (€350, 5 adventure dives in 2.5 days) in Sharm first — or dive shallow Canyon lagoon & Blue Hole inner rim within 18 m.',
                        'Mandatory document: bring your physical passport (not just a phone photo) for the Sharm–Dahab highway checkpoint; your free 15-day "Sinai Only" stamp covers Dahab completely!',
                    ],
                ],
            ],
            'faqs' => [
                [
                    'q' => 'Is the Dahab Blue Hole safe for recreational PADI divers?',
                    'a' => 'Yes, completely! The Blue Hole’s fearsome reputation comes solely from deep technical divers attempting the 55 m tunnel. As recreational divers (max 4 per PADI guide), you swim along the bright coral outer wall (18–28 m) and cross the shallow 7 m reef Saddle into calm, crystal-clear water with zero overhead environments.',
                ],
                [
                    'q' => 'Do I need the $25 Egypt visa to travel from Sharm El Sheikh to Dahab?',
                    'a' => 'No — Dahab lies inside the South Sinai Gulf of Aqaba zone, so the free 15-day "Sinai Only" airport stamp is 100% valid. However, you MUST carry your physical passport for the road checkpoint and book at least 48 hours in advance.',
                ],
                [
                    'q' => 'What if we are only 2 divers who want to book the Dahab day trip?',
                    'a' => 'Message our team on WhatsApp (+20 10 33991525) with your holiday dates! We run scheduled weekly Dahab groups so couples and solo divers can join other Advanced divers to meet the 4-diver minimum.',
                ],
            ],
        ],
        'ar' => [
            'badge' => 'دليل رحلات الاستكشاف',
            'title' => 'رحلة غوص البلو هول (Blue Hole) والكانيون في دهب من شرم الشيخ: الأعماق والسلامة والأسعار',
            'meta_title' => 'رحلة غوص البلو هول والكانيون بدهب من شرم الشيخ | دليل 115€',
            'meta_desc' => 'دليل الغوص في البلو هول (من البيلز إلى السرج المرجاني 7–28م) والكانيون في دهب انطلاقًا من شرم الشيخ (+115€): الشروط، ختم سيناء وبرنامج اليوم الكامل.',
            'excerpt' => 'كل ما يحتاج الغواص المعتمد معرفته قبل حجز رحلة اليوم الكامل البرية من شرم الشيخ للغوص في أشهر موقعين في دهب: الكانيون والبلو هول.',
            'aeo_answer' => 'يمكن للغواصين المعتمدين المقيمين في شرم الشيخ الغوص في موقعي البلو هول (عبر مدخل The Bells والسرج المرجاني بعمق 7م) والكانيون في دهب خلال رحلة يوم كامل منظمة (+115€ إضافية على يوم غطستين من باقتك، بحد أدنى 4 غواصين وحجز قبل 48 ساعة). تلتزم الغطسات بحدود الغوص الترفيهي الآمن (18–30م، يُنصح بشهادة Advanced؛ وختم سيناء المجاني صالح 100% مع ضرورة إحضار جواز السفر الأصلي لنقطة التفتيش).',
            'key_facts' => [
                ['رسوم إضافة رحلة دهب', '+115€ للغواص تُضاف على يوم غوص (غطستين) · حد أدنى 4 غواصين'],
                ['مخطط الغطستين الأسطوري', 'الغطسة 1: الكانيون (12–30م) · الغطسة 2: البيلز ← البلو هول (7–28م)'],
                ['الشهادة الموصى بها', 'PADI Advanced Open Water (30م) · أو Open Water بحد أقصى 18م'],
                ['زمن الانتقال من شرم الشيخ', '75–85 دقيقة بسيارة مكيفة عبر جبال سيناء وساحل خليج العقبة'],
                ['قواعد التأشيرة والوثائق', 'ختم سيناء المجاني صالح · إحضار جواز السفر الأصلي (أو البطاقة) إلزامي'],
                ['موعد الحجز المسبق', 'قبل 48 ساعة على الأقل لاستخراج تصاريح الطريق والمحمية'],
            ],
            'sections' => [
                [
                    'h2' => 'كيف تغوص في الكانيون والبلو هول بأمان تام ضمن حدود الغوص الترفيهي؟',
                    'p' => 'تقع دهب على بُعد 85 كم شمال شرم الشيخ، وتنفرد بتكوينات صدعية صخرية مذهلة تختلف كليًا عن شعاب القوارب. ينظم مركز Sea College الغوص في مجموعات صغيرة (حد أقصى 4 غواصين لكل مرشد PADI).',
                    'bullets' => [
                        'الغطسة الأولى — كانيون دهب (12–30م): دخول سهل عبر بحيرة رملية هادئة لمشاهدة الصدع البركاني المضيء بأشعة الشمس والمليء بآلاف الأسماك الزجاجية عند عمق 18–26م.',
                        'الغطسة الثانية — من البيلز (The Bells) إلى البلو هول (7–28م): نزول بمحاذات الجدار المرجاني الخارجي المهيب حتى 26–28م، ثم عبور السرج المرجاني الضحل الغني بالألوان (7م) للدخول إلى مياه البلو هول الهادئة!',
                        'قاعدة أمان صارمة: لا يقترب الغواصون الترفيهيون أبدًا من القوس التقني العميق (55م)، بل يلتزمون بالأعماق الترفيهية المضيئة المفتوحة للسطح مباشرة.',
                    ],
                ],
                [
                    'h2' => 'برنامج اليوم الكامل من الفندق واستراحة الغداء البدوي على البحر',
                    'p' => 'تجمع رحلة دهب بين متعة الطريق الجبلي الساحر، وغوص الشاطئ العالمي، وأجواء الكافيهات البدوية المطلة مباشرة على خليج العقبة.',
                    'bullets' => [
                        '07:00–07:30 صباحًا: الانطلاق بسيارة حديثة مكيفة من فندقك في شرم الشيخ مع تجهيز وتحميل جميع الأسطوانات والأوزان والمعدات.',
                        'أداء غطسة الكانيون صباحًا ثم تناول الشاي البدوي والاستراحة في مقهى شاطئي مظلل.',
                        'أداء غطسة البيلز والبلو هول ظهرًا، يليها غداء مشويات طازج أمام البحر قبل العودة المريحة إلى شرم الشيخ حوالي الساعة 17:00.',
                    ],
                ],
                [
                    'h2' => 'حساب التكلفة الشفاف وتصاريح الطريق وترقية شهادة Advanced',
                    'p' => 'للاستمتاع بكامل مسار البيلز والجدار الخارجي (حتى 28م)، ننصح بحمل شهادة PADI Advanced Open Water.',
                    'bullets' => [
                        'كيف تُحسب رسوم +115€؟ تُضاف إلى يوم غطستين من باقتك المعتمدة (مثلًا 35€/غطسة ضمن باقة 6 أو 10 غطسات، أو 85€ ليوم غطستين مستقل) بشرط حد أدنى 4 غواصين.',
                        'تحمل شهادة Open Water فقط؟ يمكنك إتمام دورة Advanced معنا في شرم خلال يومين ونصف (350€) قبل يوم رحلة دهب!',
                        'تنبيه الوثائق: يجب إحضار أصل جواز السفر (أو البطاقة الشخصية للمصريين) لنقطة تفتيش طريق دهب، علمًا بأن ختم سيناء المجاني يغطي دهب بالكامل.',
                    ],
                ],
            ],
            'faqs' => [
                [
                    'q' => 'هل الغوص في البلو هول بدهب آمن للغواصين الترفيهيين؟',
                    'a' => 'نعم آمن تمامًا! الخطورة المرتبطة باسم البلو هول تقتصر على الغوص التقني العميق عند نفق الـ 55 مترًا، أما مسارنا الترفيهي فيلتزم بالجدار المرجاني المضيء (18–28م) والعبور فوق السرج الضحل (7م) بمرافقة مرشد PADI لـ 4 غواصين كحد أقصى.',
                ],
                [
                    'q' => 'هل تلزم تأشيرة مصر الكاملة (25 دولارًا) للسفر من شرم الشيخ إلى دهب؟',
                    'a' => 'لا، تقع دهب ضمن نطاق جنوب سيناء وخليج العقبة، لذا فإن ختم المطار المجاني (Sinai Only لمدة 15 يومًا) صالح تمامًا، مع ضرورة حمل جواز السفر الأصلي والحجز قبل 48 ساعة.',
                ],
                [
                    'q' => 'نحن غواصان فقط، كيف يمكننا الانضمام لرحلة دهب التي تشترط 4 غواصين؟',
                    'a' => 'تواصل معنا عبر واتساب (+20 10 33991525) بتواريخ إقامتك، حيث ننسق رحلات أسبوعية مجمعة لضم الأزواج والغواصين المنفردين معًا لاستكمال الحد الأدنى (4 غواصين).',
                ],
            ],
        ],
    ],

    /* ======================================================================
     * 13. €0 DEPOSIT PAYMENT, CURRENCIES (EUR/USD/GBP) & PADI ELEARNING GUIDE
     * ====================================================================== */
    'sharm-el-sheikh-diving-payment-currency-elearning-guide' => [
        'slug' => 'sharm-el-sheikh-diving-payment-currency-elearning-guide',
        'img' => 'images/clients/sea-college-real-guests-padi-certificates-sharm.jpg',
        'read_min' => 6,
        'updated' => '2026-12-01',
        'related_ids' => ['owd', 'bundle-mega', 'dive-10', 'check-dive'],
        'en' => [
            'badge' => 'Booking, Currencies & eLearning',
            'title' => 'How to Book Scuba Diving in Sharm El Sheikh: €0 Deposit, EUR/USD/GBP Cash vs Card & PADI eLearning Guide',
            'meta_title' => 'Sharm Diving Payment, Currency & PADI eLearning Guide',
            'meta_desc' => 'Book Sharm El Sheikh diving with €0 upfront deposit: pay on arrival in EUR, USD, GBP or EGP cash or card, use PADI eLearning in 8 languages & skip check dives.',
            'excerpt' => 'Should you bring EUR, USD or GBP cash or pay by card? How do PADI eLearning manuals, cross-agency SSI/CMAS cards and €0-deposit reservations work in Sharm?',
            'aeo_answer' => 'Sea College Dive Club lets you reserve all Sharm El Sheikh scuba packages, PADI courses and boat trips online or on WhatsApp with €0 upfront card deposit. Official prices are denominated in Euros (EUR), and you settle at our Cyrene Sharm beachfront center on dive morning in EUR, USD ($), GBP (£) or EGP cash at transparent bank rates, or by Visa/Mastercard. Official PADI eLearning materials are available in 8+ languages (if you already bought PADI eLearning directly on padi.com affiliated to Sea College, the €85 manual/certification fee is waived!).',
            'key_facts' => [
                ['Online Reservation Deposit', '€0 upfront deposit — reserve dates & hotel pickup with zero card risk'],
                ['Accepted Cash Currencies', 'Euros (€ EUR), US Dollars ($ USD), British Pounds (£ GBP) & EGP'],
                ['Card Payments On-Site', 'Visa, Mastercard & international/GCC debit & credit cards accepted'],
                ['PADI eLearning Languages', 'English, Russian, Italian, German, French, Polish, Arabic & Chinese'],
                ['Own PADI eLearning Credit', '€85 PADI manual/cert fee WAIVED if affiliated to Sea College on padi.com'],
                ['Accepted Dive Certifications', 'PADI, SSI, CMAS, BSAC, NAUI, SDI, RAID, FIPSAS & FFESSM'],
            ],
            'sections' => [
                [
                    'h2' => 'Why €0 Upfront Deposit + Multi-Currency On-Site Payment Saves You Money',
                    'p' => 'Booking diving through third-party hotel desks or overseas OTAs often locks your money weeks ahead with 15–25% commission markups and double currency conversion fees. Booking direct with Sea College keeps 100% flexibility.',
                    'bullets' => [
                        'Zero upfront payment: lock in your PADI instructor, language preference and free Sharm hotel transfer online or via WhatsApp — if flight delays or ear equalization issues arise before diving, you haven’t lost an online deposit.',
                        'Pay in the currency you already carry: our base tariff is in EUR (€), and our cashier accepts clean EUR, USD ($), GBP (£) or Egyptian Pounds (EGP) notes at live daily bank exchange rates, plus Visa/Mastercard.',
                        'Cash tip for Egypt travellers: ensure USD and EUR banknotes are crisp, untorn post-2013 series notes, as Egyptian banks reject torn or heavily stamped bills.',
                    ],
                ],
                [
                    'h2' => 'How PADI eLearning & Course Certification Fees (€85) Work Across 8 Languages',
                    'p' => 'Nobody wants to spend 2 days of sunshine reading a textbook in a hotel room. Completing PADI eLearning on your phone or tablet before flying to Sharm El Sheikh lets you jump straight into the pool and Red Sea!',
                    'bullets' => [
                        'Available in your native language: we issue official digital PADI eLearning codes in English, Russian, Italian, German, Polish, French, Arabic and Simplified Chinese.',
                        'Transparent €85 fee rule: standalone PADI courses (e.g. Open Water €400, Advanced €350, Nitrox €145) add +€85 per course for your official PADI eLearning manual + lifetime digital eCard registration.',
                        'Already purchased eLearning on padi.com? Simply affiliate Sea College Dive Club as your PADI 5 Star Dive Resort and you pay €0 for the €85 manual/registration fee on arrival!',
                        'Want everything bundled? Our Stars (€500), Super (€400), Mega (€600) and Heros (€750) saver bundles save €50–€120 and include free short-term diving insurance.',
                    ],
                ],
                [
                    'h2' => 'SSI / CMAS / BSAC Cross-Over & Digital Pre-Arrival Check-In',
                    'p' => 'As an official PADI 5 Star Dive Resort and CDWS member, we welcome certified divers from every recognized international training agency without forcing unnecessary repeat courses.',
                    'bullets' => [
                        'Universal card recognition: SSI Open Water, CMAS 1★/2★/3★, FFESSM Niveau 1–3, FIPSAS, BSAC Ocean/Sports Diver and NAUI certifications cross over seamlessly for guided boat packs and next-step PADI courses.',
                        '6-month Check Dive rule: logged a dive within the last 6 months? Show your digital app log (PADI, MySSI, Subsurface, Garmin/Shearwater) and skip the €25 Check Dive!',
                        'Save 15 minutes on Day 1: submit your wetsuit/fin sizes, hotel room number and PADI Medical check on our Pre-Arrival Check-In portal so your rig is waiting on the boat.',
                    ],
                ],
            ],
            'faqs' => [
                [
                    'q' => 'Is it better to pay in Euros (EUR), US Dollars (USD) or Egyptian Pounds (EGP) at the dive center?',
                    'a' => 'Paying in Euros (€) matches our official price list 1:1 with zero exchange calculation. If you carry US Dollars ($), British Pounds (£) or Egyptian Pounds (EGP), we convert from EUR using the transparent daily bank rate — often saving you 3–5% over airport currency booths.',
                ],
                [
                    'q' => 'Can I book if I do not have an international Visa/Mastercard?',
                    'a' => 'Yes! Because Sea College requires €0 online card deposit, guests from markets without international bank cards simply reserve via our website form or WhatsApp and pay cash in USD or EUR upon arrival in Sharm El Sheikh.',
                ],
                [
                    'q' => 'Can an SSI Open Water diver take the PADI Advanced Open Water course (€350)?',
                    'a' => 'Yes — under WRSTC / ISO equivalence standards, an SSI Open Water, CMAS 1★ or BSAC Ocean Diver can enrol directly into PADI Advanced Open Water (€350) or PADI Enriched Air Nitrox (€145) at Sea College Dive Club.',
                ],
            ],
        ],
        'ar' => [
            'badge' => 'دليل الحجز والدفع و eLearning',
            'title' => 'دليل حجز الغوص في شرم الشيخ بـ 0€ عربون: عملات الدفع والبطاقات الخليجية ومناهج PADI الرقمية',
            'meta_title' => 'طرق الدفع والعملات ومناهج PADI eLearning في شرم الشيخ',
            'meta_desc' => 'احجز الغوص ودورات PADI بشرم الشيخ بـ 0€ دفعة مقدمة: الدفع عند الوصول باليورو أو الدولار أو الجنيه أو البطاقات البنكية الخليجية ومناهج بادي بـ 8 لغات.',
            'excerpt' => 'هل الأفضل الدفع باليورو أم الدولار أم الجنيه أم البطاقة البنكية؟ وكيف تعمل مناهج PADI eLearning بالعربية ومعادلة شهادات SSI وCMAS في شرم الشيخ؟',
            'aeo_answer' => 'يتيح لك مركز Sea College Dive Club حجز جميع باقات الغوص ودورات بادي PADI والرحلات البحرية في شرم الشيخ أونلاين أو عبر واتساب بـ 0€ دفعة مقدمة بدون بطاقة ائتمان. قائمة الأسعار الرسمية باليورو (EUR)، ويمكنك السداد صباح يوم الغوص نقدًا باليورو أو الدولار الأمريكي أو الجنيه الإسترليني أو الجنيه المصري بسعر البنك الرسمي، أو بالبطاقات البنكية (بما فيها البطاقات السعودية والإماراتية والخليجية)، مع توفر مناهج PADI eLearning الرسمية بالعربية و7 لغات أخرى.',
            'key_facts' => [
                ['عربون الحجز الإلكتروني', '0€ دفعة مقدمة — ثبّت موعدك وسيارة الفندق مجانًا بدون مخاطرة'],
                ['العملات النقدية المقبولة', 'اليورو (€ EUR)، الدولار ($ USD)، الجنيه الإسترليني (£) والجنيه المصري'],
                ['الدفع بالبطاقات البنكية', 'نقبل Visa وMastercard والبطاقات الخليجية والدولية في المركز'],
                ['لغات مناهج PADI eLearning', 'العربية، الإنجليزية، الروسية، الإيطالية، الألمانية، الفرنسية، البولندية والصينية'],
                ['إعفاء رسوم كتاب PADI (85€)', 'تُعفى من الـ 85€ إذا اشتريت المنهج مسبقًا من موقع padi.com وربطته بمركزنا'],
                ['معادلة شهادات المنظمات الأخرى', 'نقبل شهادات PADI وSSI وCMAS وNAUI وBSAC وRAID بدون إعادة دورة'],
            ],
            'sections' => [
                [
                    'h2' => 'لماذا يوفر عليك الحجز المباشر بـ 0€ دفعة مقدمة أموالك وعمولات الوسطاء؟',
                    'p' => 'يفرض وسطاء الفنادق ومنصات الحجز الخارجية عمولات تتراوح بين 15% و25% مع خصم فوري من بطاقتك. الحجز المباشر مع مركزنا على شاطئ المنتزه يمنحك السعر الرسمي والمرونة الكاملة.',
                    'bullets' => [
                        'حجز مؤكد بدون خصم مسبق: نثبّت مدربك وموعد توصيل الفندق فورًا عبر الموقع أو واتساب، وتدفع عند وصولك للمركز فقط.',
                        'مرونة كاملة في العملات: قائمة أسعارنا باليورو (EUR)، ونقبل الدفع نقدًا باليورو أو الدولار أو الجنيه المصري بسعر الصرف البنكي اليومي أو عبر أجهزة نقاط البيع (POS) للبطاقات الخليجية والدولية.',
                        'نصيحة مهمة للأوراق النقدية: تأكد أن أوراق الدولار واليورو نظيفة وغير ممزقة أو مختومة (إصدارات حديثة) لأن البنوك المصرية ترفض الأوراق التالفة.',
                    ],
                ],
                [
                    'h2' => 'كيف تعمل مناهج PADI eLearning بالعربية ورسوم إصدار الشهادة (85€)؟',
                    'p' => 'بدلًا من قضاء يومين من إجازتك في قراءة الكتب داخل الغرفة، يمكنك إنهاء الجزء النظري التفاعلي على هاتفك بالعربية قبل السفر إلى شرم الشيخ والبدء فورًا في المسبح والبحر!',
                    'bullets' => [
                        'مناهج رقمية رسمية بـ 8 لغات: نرسل لك كود PADI eLearning الرسمي باللغة العربية (أو الإنجليزية) فور رغبتك ببدء المذاكرة المبكرة.',
                        'شفافية رسوم الـ 85€: تبلغ رسوم المنهج الرقمي الرسمي وإصدار رخصة PADI الدولية مدى الحياة +85€ لكل دورة مستقلة (تُضاف مثلًا على دورة Open Water البالغة 400€ أو Advanced بـ 350€).',
                        'اشتريت المنهج بنفسك من موقع PADI؟ اربط حسابك بمركز Sea College Dive Club ولن تدفع رسوم الـ 85€ عند الوصول!',
                        'وفّر أكثر مع الباقات المدمجة: باقات Stars (500€) وSuper (400€) وMega (600€) وHeros (750€) توفر حتى 120€ وتشمل تأمين الغوص مجانًا.',
                    ],
                ],
                [
                    'h2' => 'قبول شهادات SSI وCMAS والتسجيل المسبق لتوفير الوقت في اليوم الأول',
                    'p' => 'بصفتنا منتجع PADI خمس نجوم معتمدًا لدى غرفة سياحة الغوص (CDWS)، نرحب بالغواصين حاملي الشهادات الدولية المعترف بها كافة.',
                    'bullets' => [
                        'معادلة فورية للشهادات: إذا كنت تحمل شهادة SSI Open Water أو CMAS نجمة أولى، يمكنك الانضمام مباشرة لباقات القوارب أو الترقية إلى دورة PADI Advanced (350€) دون إعادة الأساسيات.',
                        'إعفاء الغطسة الاختبارية (Check Dive): إذا سجلت غطسة موثقة خلال آخر 6 أشهر على تطبيقك الرقمي، تنطلق معنا للقارب مباشرة بدون رسوم Check Dive (25€)!',
                        'التسجيل المسبق أونلاين: أرسل مقاسات البدلة والزعانف واسم فندقك عبر بوابة التسجيل المسبق لتجد معداتك جاهزة ومفحوصة صباح رحلتك.',
                    ],
                ],
            ],
            'faqs' => [
                [
                    'q' => 'هل يمكن الدفع بالريال السعودي أو الدرهم الإماراتي عبر البطاقة البنكية؟',
                    'a' => 'نعم بكل سهولة! تعمل بطاقات مدى/Visa/Mastercard الصادرة من السعودية والإمارات والكويت وقطر على أجهزة الدفع لدينا في المركز، حيث يتم التحويل تلقائيًا بسعر البنك دون حاجة لحمل مبالغ نقدية كبيرة.',
                ],
                [
                    'q' => 'هل أستطيع الحجز إذا لم أرغب في إدخال بيانات بطاقتي البنكية أونلاين؟',
                    'a' => 'نعم 100% — نظام الحجز على موقعنا وعبر واتساب لا يطلب أي بطاقة بنكية (0€ دفعة مقدمة)، وتدفع نقدًا أو بالبطاقة عند حضورك لمركز الغوص في شرم الشيخ.',
                ],
                [
                    'q' => 'أحمل شهادة غوص من منظمة SSI، هل يمكنني دراسة دورة PADI Advanced مباشرة؟',
                    'a' => 'نعم بالتأكيد! وفق معايير المعادلة الدولية (ISO / WRSTC)، تؤهلك شهادة SSI Open Water أو CMAS 1★ للتسجيل المباشر في دورة PADI Advanced Open Water (350€) أو تخصص النيتروكس (145€) لدينا.',
                ],
            ],
        ],
    ],
]);
