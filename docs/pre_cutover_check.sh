#!/usr/bin/env bash
# Sea College Dive Club — Production & Cutover Automated Smoke Test
# Usage:
#   ./docs/pre_cutover_check.sh https://seacollegediveclub.com
#   ./docs/pre_cutover_check.sh https://127.0.0.1:8080 seacollegediveclub.com
set -euo pipefail

if [[ -z "${TMPDIR:-}" || "${TMPDIR}" == "/tmp" || "${TMPDIR}" == /tmp/* ]]; then
  if [[ -d "/home/antigravity/.gemini/jetski/scratch" ]]; then
    TMPDIR="/home/antigravity/.gemini/jetski/scratch/teamwork_tmp/sc_pre_cutover_$$"
  else
    TMPDIR="${XDG_CACHE_HOME:-$HOME/.cache}/sc_pre_cutover_$$"
  fi
  mkdir -p "$TMPDIR"
  export TMPDIR
  trap 'rm -rf "$TMPDIR"' EXIT
fi

BASE_URL="${1:-https://seacollegediveclub.com}"
BASE_URL="${BASE_URL%/}"
HOST_HEADER="${2:-}"
STAGE_MODE="${LARA_STAGE_MODE:-lara_only}"
EXPECTED_EMAIL="${LARA_RESERVATION_EMAIL:-info@seacollegediveclub.com}"
IS_LOOPBACK=0
if [[ "$BASE_URL" =~ ^https?://(127\.0\.0\.1|localhost|\[::1\])(:[0-9]+)?$ ]]; then
  IS_LOOPBACK=1
fi
CURL_ARGS=(-sS --max-time 12 -A "Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36")
if [[ -n "$HOST_HEADER" ]]; then
  CURL_ARGS+=(-H "Host: $HOST_HEADER")
fi

PACE_SEC="${PACE_SEC:-0.10}"
fetch_body() {
  local path="$1" out status attempt
  for attempt in 1 2 3 4; do
    [[ "$PACE_SEC" != "0" ]] && sleep "$PACE_SEC"
    out=$(curl "${CURL_ARGS[@]}" -w "\n__HTTP_STATUS__:%{http_code}" "${BASE_URL}${path}")
    status="${out##*__HTTP_STATUS__:}"
    out="${out%$'\n'__HTTP_STATUS__:*}"
    if [[ "$status" == "200" ]]; then
      printf '%s' "$out"
      return 0
    fi
    [[ "$status" != "429" && "$status" != "403" ]] && break
    sleep $((attempt * 3))
  done
  printf '%s' "$out"
}
pass=0; fail=0
check_code() {
  local path="$1" expect="$2" code attempt
  for attempt in 1 2 3 4; do
    [[ "$PACE_SEC" != "0" ]] && sleep "$PACE_SEC"
    code=$(curl "${CURL_ARGS[@]}" -o /dev/null -w "%{http_code}" "${BASE_URL}${path}")
    [[ "$code" == "$expect" ]] && break
    [[ "$code" != "429" && ! ( "$expect" != "403" && "$code" == "403" ) ]] && break
    sleep $((attempt * 3))
  done
  if [[ "$code" == "$expect" ]]; then
    echo "PASS [$code] $path"
    pass=$((pass + 1))
  else
    echo "FAIL [$code != $expect] $path"
    fail=$((fail + 1))
  fi
}

echo "=== 1. Core Routes, 4 Category Hubs, 13 Guides & Security Boundaries ($BASE_URL) ==="
for p in \
  "/" "/sitemap.xml" "/robots.txt" \
  "/services" "/prices" "/about" "/contact" "/faq" "/privacy-policy" "/terms" \
  "/guides" \
  "/guides/best-time-to-dive-sharm-el-sheikh" \
  "/guides/sharm-el-sheikh-scuba-diving-prices-guide" \
  "/guides/best-dive-center-sharm-el-sheikh-how-to-choose" \
  "/guides/diving-from-nabq-sharks-bay-naama-hadaba-hotels" \
  "/guides/white-island-ras-mohammed-tickets-visa-snorkeling-guide" \
  "/guides/couples-mixed-level-diving-snorkeling-boat-sharm" \
  "/guides/dahab-blue-hole-canyon-day-trip-from-sharm-el-sheikh" \
  "/guides/sharm-el-sheikh-diving-payment-currency-elearning-guide" \
  "/ru/guides/ss-thistlegorm-wreck-diving-guide" \
  "/ru/guides/sharm-el-sheikh-scuba-diving-prices-guide" \
  "/it/guides/best-dive-center-sharm-el-sheikh-how-to-choose" \
  "/check-in" \
  "/de/check-in" \
  "/de/faq" \
  "/zh/faq" \
  "/de/prices" \
  "/diving-trips-sharm-el-sheikh" \
  "/diving-courses-sharm-el-sheikh" \
  "/padi-course-bundles-sharm-el-sheikh" \
  "/snorkeling-and-boats-sharm-el-sheikh" \
  "/tours/discover-scuba-diving-2-dives-boat-sharm" \
  "/tours/ss-thistlegorm-wreck-dive-sharm-el-sheikh" \
  "/tours/6-dives-package-sharm-el-sheikh" \
  "/tours/white-island-ras-mohammed-boat-trip" \
  "/tours/full-scuba-equipment-rental-sharm" \
  "/courses/padi-open-water-diver-sharm-el-sheikh" \
  "/courses/mega-bundle-open-water-advanced-sharm" \
  "/dive-sites-sharm-el-sheikh" \
  "/gallery" \
  "/creatives" \
  "/new-year-2027" \
  "/ar/new-year-2027" \
  "/ar/" "/ru/" "/de/" "/it/" "/fr/" "/pl/" "/zh/" \
  "/ru/courses/padi-open-water-diver-sharm-el-sheikh?gclid=EAIaIQobChMI_test_ru" \
  "/it/diving-trips-sharm-el-sheikh" \
  "/fr/dive-sites-sharm-el-sheikh" \
  "/pl/tours/ss-thistlegorm-wreck-dive-sharm-el-sheikh" \
  "/ar/courses/padi-open-water-diver-sharm-el-sheikh" \
  "/zh/courses/padi-open-water-diver-sharm-el-sheikh?gclid=EAIaIQobChMI_test_zh" \
  "/assets/images/items/sea-college-sharm-padi-open-water-diver-sharm-el-sheikh.jpg" \
  "/assets/images/items/sea-college-sharm-ss-thistlegorm-wreck-dive-sharm-el-sheikh.jpg" \
  "/assets/images/items/sea-college-sharm-white-island-ras-mohammed-nizar-boat-nov2026.jpg" \
  "/assets/images/items/sea-college-sharm-private-boat-charter-1-5-omar4-nov2026.jpg" \
  "/assets/images/items/sea-college-sharm-private-yacht-charter-11-15-oceano-nov2026.jpg" \
  "/assets/images/items/sea-college-sharm-private-boat-charter-16-20-oceano-nov2026.jpg" \
  "/assets/images/gallery/sea-college-dive-club-sharm-el-sheikh-oceano-luxury-yacht-nov2026.jpg" \
  "/assets/images/clients/sea-college-real-guests-padi-certificates-sharm.jpg" \
  "/assets/images/clients/sea-college-real-guests-boat-group-red-sea.jpg"; do
  check_code "$p" "200"
done

# Verify single-hop 301 canonicalization for legacy .php URLs, /en/*, missing/trailing slashes & WP slugs
for r301 in \
  "/services.php" "/prices.php" "/about.php" "/contact.php" "/privacy-policy.php" "/terms.php" \
  "/sitemap.php" "/robots.php" "/llms.php" \
  "/de/prices.php" "/zh/prices.php" "/en/" "/en/prices" "/ru" "/prices/" \
  "/en/new-year-2027" "/new-year-2027.php" "/ar/new-year-2027.php" "/new-year-2027/" \
  "/st_tour/private-boat-snorkeling/" "/st_tour/ras-mohammed-diving/" \
  "/product/open-water-diver/" "/product/thistlegorm-wreck/" "/product/million-hope-jackson-reef/" \
  "/about-us/" "/checkout/" "/tours/padi-open-water-diver-sharm-el-sheikh"; do
  check_code "$r301" "301"
done
check_code "/tours/non-existent-slug-xyz" "404"

# Verify ?gclid= survives 301 redirects (.htaccess + PHP item.php) for active Google Ads continuity
for legacy_gclid in \
  "/de/prices.php?gclid=EAIaIQobChMI_test_de" \
  "/en/new-year-2027?gclid=EAIaIQobChMI_test_ny2027" \
  "/new-year-2027.php?gclid=EAIaIQobChMI_test_ny2027_php" \
  "/product/open-water-diver/?gclid=EAIaIQobChMI_test_legacy" \
  "/about-us/?gclid=EAIaIQobChMI_test_legacy"; do
  expected_qs="${legacy_gclid#*\?}"
  for attempt in 1 2 3 4; do
    [[ "$PACE_SEC" != "0" ]] && sleep "$PACE_SEC"
    probe_out=$(curl "${CURL_ARGS[@]}" -o /dev/null -w "%{http_code}|%{redirect_url}" "${BASE_URL}${legacy_gclid}")
    st_code="${probe_out%%|*}"
    loc_hdr="${probe_out#*|}"
    [[ "$st_code" != "429" ]] && break
    sleep $((attempt * 4))
  done
  if [[ "$st_code" == "301" ]] && grep -qF "$expected_qs" <<<"$loc_hdr"; then
    echo "PASS [301 gclid preserved] $legacy_gclid -> ${loc_hdr}"
    pass=$((pass + 1))
  else
    echo "FAIL [301 gclid lost] $legacy_gclid -> status=${st_code} ${loc_hdr}"
    fail=$((fail + 1))
  fi
done

for p in "/config/site_config.php" "/storage/" "/.env.template" "/docs/architecture_governance.md" "/docs/verify_integrations.php"; do
  check_code "$p" "403"
done

echo "=== 2. Unified Tracking, GBP, Tripadvisor, YouTube, Banners, Dropdown & Home SEO Checks ==="
html=$(fetch_body "/")
for needle in "GTM-PBVQ56XC" "G-99528RZN9Z" "AW-16728866067" "url_passthrough" "2980406819004765" "MUaOhb7KY5wwxWBDLVgRYIGRxrsU_cW2o36ihx1Kv1k" "ChIJ75cBQp5LUxQRMjrNYQx93g0" "AggregateRating" "GeoCoordinates" "data-dive-quiz" "data-courses-journey" "padi-combo" "data-book-now" "TA_cdswritereviewlgvi409" "locationId=26104236" "d26104236" "youtube.com/@seacollege.diveclub" "brand-svg--youtube" "brand-svg--tripadvisor" "promo-banner--top" "diveoneclub.com/Listing/sea-college-dive-club" "sea-college-real-guests-padi-certificates-sharm.jpg" 'hreflang="ru"' 'hreflang="it"' 'hreflang="pl"' 'hreflang="de"' 'hreflang="fr"' 'hreflang="ar"' 'hreflang="zh"' 'hreflang="x-default"'; do
  if grep -q "$needle" <<<"$html"; then
    echo "PASS [present] $needle"
    pass=$((pass + 1))
  else
    echo "FAIL [missing] $needle"
    fail=$((fail + 1))
  fi
done

ar_html=$(fetch_body "/ar/")
for needle in 'lang="ar" dir="rtl"' "TA_cdswritereviewlgvi969" "uniq=969" "lang=ar_EG" "tripadvisor.com.eg" 'href="/ar/prices"' "data-courses-journey"; do
  if grep -q "$needle" <<<"$ar_html"; then
    echo "PASS [ar clean URL & tripadvisor] $needle"
    pass=$((pass + 1))
  else
    echo "FAIL [ar clean URL & tripadvisor missing] $needle"
    fail=$((fail + 1))
  fi
done

echo "=== 3. 8-Language Zero-Drop & Google Ads Subdirectory Checks ==="
for lg in ru it pl de fr zh; do
  lg_html=$(fetch_body "/${lg}/courses/padi-open-water-diver-sharm-el-sheikh")
  for needle in "lang=\"${lg}\"" "href=\"/${lg}/prices\"" "\"inLanguage\":\"${lg}\"" "\"@type\":\"Course\""; do
    if grep -q "$needle" <<<"$lg_html"; then
      echo "PASS [${lg} course zero-drop] $needle"
      pass=$((pass + 1))
    else
      echo "FAIL [${lg} course zero-drop] $needle"
      fail=$((fail + 1))
    fi
  done
done

echo "=== 4. Item Page Gallery + VideoObject, Side Banners, Upgrades, FAQ, Journey, Calculator, Dive Map & Gallery Checks ==="
for chub in "/diving-courses-sharm-el-sheikh" "/padi-course-bundles-sharm-el-sheikh"; do
  chub_html=$(fetch_body "$chub")
  for needle in "data-courses-journey" "padi-combo" "data-book-now"; do
    if grep -q "$needle" <<<"$chub_html"; then
      echo "PASS [courses journey $chub] $needle"
      pass=$((pass + 1))
    else
      echo "FAIL [courses journey $chub] $needle missing"
      fail=$((fail + 1))
    fi
  done
done

course_html=$(fetch_body "/courses/padi-open-water-diver-sharm-el-sheikh")
for needle in '"@type":"Course"' '"@type":"Product"' '"@type":"VideoObject"' '"@type":"FAQPage"' 'SpeakableSpecification' 'quick-answer' 'data-item-gallery' 'promo-banner--side' 'data-quick-book' 'mobile-item-bar' 'data-hotel-checker' 'id="upgrades"' 'upgrade_details' 'upgrade_quickbook' 'upgrade_card_wa' 'faq-trust-pills'; do
  if grep -q "$needle" <<<"$course_html"; then
    echo "PASS [course AEO/gallery/quick-book/upgrades] $needle"
    pass=$((pass + 1))
  else
    echo "FAIL [course AEO/gallery/quick-book/upgrades] $needle"
    fail=$((fail + 1))
  fi
done

faq_html=$(fetch_body "/faq")
for needle in '"@type":"FAQPage"' 'SpeakableSpecification' 'data-faq-hub' 'data-hotel-checker'; do
  if grep -q "$needle" <<<"$faq_html"; then
    echo "PASS [standalone /faq hub] $needle"
    pass=$((pass + 1))
  else
    echo "FAIL [standalone /faq hub] $needle missing"
    fail=$((fail + 1))
  fi
done

prices_html=$(fetch_body "/prices")
for needle in "data-dive-calc" "data-dive-quiz" "data-hotel-checker" 'id="calculator"' 'id="quiz"'; do
  if grep -q "$needle" <<<"$prices_html"; then
    echo "PASS [prices widget] $needle"
    pass=$((pass + 1))
  else
    echo "FAIL [prices widget] $needle missing"
    fail=$((fail + 1))
  fi
done

guide_html=$(fetch_body "/guides/best-time-to-dive-sharm-el-sheikh")
for needle in '"@type":"Article"' '"@type":"FAQPage"' 'SpeakableSpecification' 'quick-answer'; do
  if grep -q "$needle" <<<"$guide_html"; then
    echo "PASS [guide article AEO] $needle"
    pass=$((pass + 1))
  else
    echo "FAIL [guide article AEO] $needle missing"
    fail=$((fail + 1))
  fi
done

checkin_html=$(fetch_body "/check-in")
for needle in "data-checkin-form" "data-med-check" "data-checkin-wa"; do
  if grep -q "$needle" <<<"$checkin_html"; then
    echo "PASS [check-in portal] $needle"
    pass=$((pass + 1))
  else
    echo "FAIL [check-in portal] $needle missing"
    fail=$((fail + 1))
  fi
done

sites_html=$(fetch_body "/dive-sites-sharm-el-sheikh")
for needle in "data-dive-map" "TouristAttraction" "conditions-chart"; do
  if grep -q "$needle" <<<"$sites_html"; then
    echo "PASS [dive-sites] $needle"
    pass=$((pass + 1))
  else
    echo "FAIL [dive-sites] $needle missing"
    fail=$((fail + 1))
  fi
done

gal_html=$(fetch_body "/gallery")
for needle in "data-gallery" "VideoObject" "ImageGallery" "team-card" "sea-college-oceano-yacht-01-exterior-nov2026.jpg" "sea-college-nizar-yacht-01-cruising-nov2026.jpg" "sea-college-omar4-yacht-01-exterior-nov2026.jpg" "sea-college-speedboat-tiran-island-suzuki-nov2026.jpg" "sea-college-dive-club-center-01-entrance-al-montazah-nov2026.jpg"; do
  if grep -q "$needle" <<<"$gal_html"; then
    echo "PASS [gallery & grouped fleet/center] $needle"
    pass=$((pass + 1))
  else
    echo "FAIL [gallery & grouped fleet/center] $needle missing"
    fail=$((fail + 1))
  fi
done

about_html=$(fetch_body "/about")
for needle in "sea-college-dive-club-center-01-entrance-al-montazah-nov2026.jpg" "sea-college-dive-club-center-04-equipment-room-lockers-nov2026.jpg" "sea-college-dive-club-center-05-branded-wetsuits-nov2026.jpg"; do
  if grep -q "$needle" <<<"$about_html"; then
    echo "PASS [about physical center] $needle"
    pass=$((pass + 1))
  else
    echo "FAIL [about physical center] $needle missing"
    fail=$((fail + 1))
  fi
done

boats_html=$(fetch_body "/snorkeling-and-boats-sharm-el-sheikh")
for needle in "sea-college-sharm-private-speedboat-1h-suzuki-rib-nov2026.jpg" "sea-college-sharm-tiran-island-private-speedboat-2h-suzuki-nov2026.jpg" "sea-college-sharm-tiran-island-private-speedboat-3h-suzuki-nov2026.jpg"; do
  if grep -q "$needle" <<<"$boats_html"; then
    echo "PASS [speedboats hub] $needle"
    pass=$((pass + 1))
  else
    echo "FAIL [speedboats hub] $needle missing"
    fail=$((fail + 1))
  fi
done

smap_xml=$(fetch_body "/sitemap.xml")
smap_count=$(grep -c "<loc>" <<<"$smap_xml" || true)
smap_img_count=$(grep -c "<image:loc>" <<<"$smap_xml" || true)
smap_php_count=$(grep -c "\.php</loc>" <<<"$smap_xml" || true)
if [[ "$smap_count" -ge 864 && "$smap_img_count" -ge 848 && "$smap_php_count" -eq 0 ]]; then
  echo "PASS [sitemap] $smap_count clean <loc> URLs + $smap_img_count <image:loc> URLs (0 .php URLs)"
  pass=$((pass + 1))
else
  echo "FAIL [sitemap] expected >= 864 clean <loc> URLs, >= 848 <image:loc> URLs & 0 .php URLs, got count=$smap_count img=$smap_img_count php=$smap_php_count"
  fail=$((fail + 1))
fi

echo "=== 5. M1 Feeds, 8-Language AEO /llms.txt, Clean Canonicals & 7 Legacy Draft Slugs ==="
check_clean_canonical() {
  local route="$1" body="$2" matched=0 origin
  local -a origins=("$BASE_URL")
  if [[ -n "$HOST_HEADER" ]]; then
    origins=("https://${HOST_HEADER}" "http://${HOST_HEADER}" "$BASE_URL")
  elif [[ "$IS_LOOPBACK" -eq 1 ]]; then
    origins=("$BASE_URL" "https://seacollegediveclub.com")
  fi
  for origin in "${origins[@]}"; do
    if grep -qF '<link rel="canonical" href="'"${origin}${route}"'">' <<<"$body"; then
      matched=1
      break
    fi
  done
  if [[ "$matched" -eq 1 ]]; then
    echo "PASS [clean canonical] $route"
    pass=$((pass + 1))
  else
    echo "FAIL [clean canonical] $route missing"
    fail=$((fail + 1))
  fi
}
check_clean_canonical "/prices" "$prices_html"
check_clean_canonical "/check-in" "$checkin_html"

for m1_ep in \
  "/llms.txt" \
  "/.well-known/llms.txt" \
  "/llms-full.txt" \
  "/ru/llms.txt" \
  "/it/llms.txt" \
  "/de/llms.txt" \
  "/pl/llms.txt" \
  "/fr/llms.txt" \
  "/ar/llms.txt" \
  "/zh/llms.txt" \
  "/ru/llms-full.txt" \
  "/it/llms-full.txt" \
  "/feeds/meta-catalog.xml" \
  "/feeds/meta-catalog-i18n.xml" \
  "/feeds/google-dsa-page-feed.csv" \
  "/feeds/google-ad-customizer.csv" \
  "/s-tm/healthy" \
  "/s-aw/healthy" \
  "/s-ga/healthy"; do
  check_code "$m1_ep" "200"
done

for draft_slug in \
  "/courses/padi-advanced-open-water-sharm" \
  "/courses/padi-rescue-diver-sharm-el-sheikh" \
  "/courses/padi-enriched-air-nitrox-sharm" \
  "/courses/padi-divemaster-sharm-el-sheikh" \
  "/courses/heros-bundle-owd-aowd-nitrox-sharm" \
  "/tours/private-speed-boat-2-hours-sharm" \
  "/tours/private-speed-boat-tiran-2-hours-sharm" \
  "/de/courses/padi-advanced-open-water-sharm"; do
  for attempt in 1 2 3 4; do
    [[ "$PACE_SEC" != "0" ]] && sleep "$PACE_SEC"
    probe_out=$(curl "${CURL_ARGS[@]}" -o /dev/null -w "%{http_code}|%{redirect_url}" "${BASE_URL}${draft_slug}?gclid=EAIaIQobChMI_m1_draft")
    st_code="${probe_out%%|*}"
    loc_val="${probe_out#*|}"
    [[ "$st_code" != "429" ]] && break
    sleep $((attempt * 4))
  done
  if [[ "$st_code" == "301" ]] && grep -q "gclid=EAIaIQobChMI_m1_draft" <<<"$loc_val"; then
    echo "PASS [301 draft slug + gclid] $draft_slug -> $loc_val"
    pass=$((pass + 1))
  else
    echo "FAIL [301 draft slug] $draft_slug (status=$st_code, loc=$loc_val)"
    fail=$((fail + 1))
  fi
done

echo "=== 6. New Year 2027 Campaign & Lara Routing Smoke (${STAGE_MODE}) ==="
ny_html=$(fetch_body "/new-year-2027")
for needle in "ny2027-" 'id="lara-drawer"' "+201033991525" "$EXPECTED_EMAIL"; do
  if grep -qF "$needle" <<<"$html"; then
    echo "PASS [home NY2027/Lara] $needle"
    pass=$((pass + 1))
  else
    echo "FAIL [home NY2027/Lara missing] $needle"
    fail=$((fail + 1))
  fi
  if grep -qF "$needle" <<<"$ny_html"; then
    echo "PASS [/new-year-2027] $needle"
    pass=$((pass + 1))
  else
    echo "FAIL [/new-year-2027 missing] $needle"
    fail=$((fail + 1))
  fi
done

ar_ny_html=$(fetch_body "/ar/new-year-2027")
for needle in 'dir="rtl"' "ny2027-"; do
  if grep -qF "$needle" <<<"$ar_ny_html"; then
    echo "PASS [/ar/new-year-2027 RTL] $needle"
    pass=$((pass + 1))
  else
    echo "FAIL [/ar/new-year-2027 RTL missing] $needle"
    fail=$((fail + 1))
  fi
done

if [[ "$STAGE_MODE" == "dual" ]]; then
  for needle in "+201114567886" "info@seacollegediveclub.com"; do
    if grep -qF "$needle" <<<"$html"; then
      echo "PASS [home Stage 1 Sayed coexistence] $needle"
      pass=$((pass + 1))
    else
      echo "FAIL [home Stage 1 Sayed coexistence missing] $needle"
      fail=$((fail + 1))
    fi
    if grep -qF "$needle" <<<"$ny_html"; then
      echo "PASS [/new-year-2027 Stage 1 Sayed coexistence] $needle"
      pass=$((pass + 1))
    else
      echo "FAIL [/new-year-2027 Stage 1 Sayed coexistence missing] $needle"
      fail=$((fail + 1))
    fi
  done
else
  for needle in "201114567886" "reservation@seacollegediveclub.com"; do
    if ! grep -qF "$needle" <<<"$html"; then
      echo "PASS [home lara_only clean] absent: $needle"
      pass=$((pass + 1))
    else
      echo "FAIL [home lara_only leak] found: $needle"
      fail=$((fail + 1))
    fi
    if ! grep -qF "$needle" <<<"$ny_html"; then
      echo "PASS [/new-year-2027 lara_only clean] absent: $needle"
      pass=$((pass + 1))
    else
      echo "FAIL [/new-year-2027 lara_only leak] found: $needle"
      fail=$((fail + 1))
    fi
  done
fi

echo "Summary: $pass passed, $fail failed"
[[ "$fail" -eq 0 ]]

