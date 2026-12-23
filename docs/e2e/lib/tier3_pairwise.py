"""Tier 3 Cross-Feature Pairwise Integration Matrix (16 tests: T3-01 .. T3-16)."""
from __future__ import annotations

import json
import os
from pathlib import Path
import sqlite3
import subprocess

from .admin_driver import AdminDriver
from .cms_actions import (
    normalize_uploaded_paths,
    save_catalog_item,
    save_faq_hub_entry,
    save_gallery_collection_photo,
    save_global_settings,
    save_guide,
    save_hotel_entry,
    save_item_seo,
    save_promo_banner,
    save_reviews_config,
    save_translations,
    submit_public_booking_lead,
    submit_public_diver_checkin,
    submit_public_wa_beacon,
)
from .harness import (
    ALL_LANGS,
    E2EHarness,
    TestSpec,
    assert_no_php_errors,
    extract_json_ld_nodes,
    node_has_type,
)
from .media_fixtures import create_valid_landscape_jpeg


def test_t3_01(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    save_catalog_item(
        admin,
        c,
        csrf,
        "owd",
        {
            "price": 360,
            "regular_price": 400,
            "standard_eur": 400,
            "discount_price_eur": 360,
            "discount_pct": 10,
            "activate_discount": "YES",
        },
    )
    save_catalog_item(admin, c, csrf, "nitrox", {"price": 135, "standard_eur": 135})

    pub = h.new_client()
    for path in (
        "/",
        "/services",
        "/diving-courses-sharm-el-sheikh",
        "/padi-course-bundles-sharm-el-sheikh",
    ):
        r = pub.get(path)
        assert r.status == 200
        assert 'id="padi-courses-journey"' in r.text, f"Missing journey on {path}"
        assert 'data-eur="360"' in r.text, f"Expected discounted OWD €360 in journey on {path}"
        assert 'data-eur="135"' in r.text, f"Expected updated Nitrox €135 pill in journey on {path}"
        assert 'data-id="owd"' in r.text and 'data-price="360"' in r.text


def test_t3_02(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    save_catalog_item(
        admin,
        c,
        csrf,
        "owd",
        {
            "price": 360,
            "regular_price": 400,
            "standard_eur": 400,
            "discount_price_eur": 360,
            "discount_pct": 10,
            "activate_discount": "YES",
        },
    )

    with h.browser_page() as (_, page, _):
        page.goto(f"{h.base_url}/prices#dive-calculator", wait_until="domcontentloaded")
        page.locator('[data-calc-mode="course"]').first.click()
        page.select_option("#calc-course", "owd")
        lines_txt = page.locator("[data-calc-lines]").first.inner_text()
        assert "360" in lines_txt, f"Expected calculator course mode to use €360 for OWD, got:\n{lines_txt}"

    # Tampered client price=1 in cart JSON MUST be ignored in favor of server-verified 2 * €360 = €720
    _, r_lead = submit_public_booking_lead(
        h,
        name="Tamper Check Diver",
        cart=[{"id": "owd", "qty": 2, "price": 1}],
    )
    assert r_lead.status == 200
    leads_csv = (h.storage_dir / "leads.csv").read_text(encoding="utf-8")
    assert "720" in leads_csv

    _, r_inbox = admin.api_get(c, ["inbox.list", "inbox.get", "inbox.all", "inbox.load", "settings.inbox"])
    assert r_inbox.status == 200 and "Tamper Check Diver" in r_inbox.text and "720" in r_inbox.text


def test_t3_03(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    slug = "cms-fluo-night-course-sharm"
    save_catalog_item(
        admin,
        c,
        csrf,
        "cms-fluo-dive",
        {
            "is_custom": True,
            "category": "padi-courses",
            "group": "specialty-courses",
            "section": "courses",
            "slug": slug,
            "price": 95,
            "unit": "person",
            "hidden": False,
            "img": "hero.jpg",
            "i18n": {
                lg: {"name": f"CMS Fluo Specialty ({lg.upper()})", "desc": "UV night dive specialty.", "duration": "1 Day"}
                for lg in ALL_LANGS
            },
        },
        is_new=True,
    )
    save_catalog_item(admin, c, csrf, "sup-dunraven", {"hidden": True})

    pub = h.new_client()
    sm_txt = pub.get("/sitemap.xml").text
    assert sm_txt.count(slug) >= 8, f"Expected 8 localized URLs for {slug} in sitemap.xml"
    assert "ss-dunraven-wreck-dive-sharm-el-sheikh" not in sm_txt

    for ep in (
        "/llms-full.txt",
        "/ru/llms-full.txt",
        "/feeds/meta-catalog.xml",
        "/feeds/google-ad-customizer.csv",
        "/feeds/google-dsa-page-feed.csv",
    ):
        txt = pub.get(ep).text
        assert slug in txt or "cms-fluo-dive" in txt, f"New custom item missing from {ep}"
        assert "ss-dunraven-wreck-dive-sharm-el-sheikh" not in txt and "sup-dunraven" not in txt, (
            f"Hidden item sup-dunraven leaked into {ep}"
        )


def test_t3_04(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    save_catalog_item(
        admin,
        c,
        csrf,
        "dive-6",
        {
            "popular": True,
            "badge": {
                "en": "🔥 Limited Offer",
                "ar": "🔥 عرض محدود",
                **{lg: f"🔥 Offer {lg.upper()}" for lg in ("ru", "it", "pl", "de", "fr", "zh")},
            },
        },
    )
    admin.api_post(
        c,
        csrf,
        ["catalog.reorder", "catalog.save_order", "catalog.reorder_group", "catalog.order"],
        {
            "category": "dive-packages",
            "group": "certified-packages",
            "group_key": "dive-packages:certified-packages",
            "order": ["dive-6", "dive-2", "dive-10"],
            "ids": ["dive-6", "dive-2", "dive-10"],
            "group_orders": {"dive-packages:certified-packages": ["dive-6", "dive-2", "dive-10"]},
        },
    )

    pub = h.new_client()
    for path, exp_badge in (
        ("/services", "🔥 Limited Offer"),
        ("/diving-trips-sharm-el-sheikh", "🔥 Limited Offer"),
        ("/ar/diving-trips-sharm-el-sheikh", "🔥 عرض محدود"),
    ):
        txt = pub.get(path).text
        assert exp_badge in txt, f"Expected custom badge {exp_badge!r} on {path}"
        p6 = txt.find("6-dives-package-sharm-el-sheikh")
        p2 = txt.find("2-dives-boat-or-shore-sharm-el-sheikh")
        assert p6 != -1 and p2 != -1 and p6 < p2, f"Expected dive-6 before dive-2 on {path}"


def test_t3_05(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    save_item_seo(
        admin,
        c,
        csrf,
        "dsd-2-boat",
        {
            "faqs": {
                "en": [{"q": "T3 Custom DSD Boat FAQ EN?", "a": "Includes 2 guided coral reef dives."}],
                "de": [{"q": "T3 Eigene DSD Boot FAQ DE?", "a": "Inklusive 2 geführter Tauchgänge."}],
            },
            "related": ["bundle-mega", "owd", "speed-2h", "private-1-5"],
        },
    )

    pub = h.new_client()
    for path, exp_q in (
        ("/tours/discover-scuba-diving-2-dives-boat-sharm", "T3 Custom DSD Boat FAQ EN?"),
        ("/de/tours/discover-scuba-diving-2-dives-boat-sharm", "T3 Eigene DSD Boot FAQ DE?"),
    ):
        r = pub.get(path)
        assert exp_q in r.text
        faq_node = [n for n in extract_json_ld_nodes(r.text) if node_has_type(n, "FAQPage")][0]
        assert exp_q in json.dumps(faq_node, ensure_ascii=False)

    # Now hide speed-2h in F4 -> it MUST be filtered out of #upgrades automatically!
    save_catalog_item(admin, c, csrf, "speed-2h", {"hidden": True})
    with h.browser_page() as (_, page, _):
        page.goto(f"{h.base_url}/tours/discover-scuba-diving-2-dives-boat-sharm", wait_until="domcontentloaded")
        up_ids = page.evaluate(
            """() => Array.from(document.querySelectorAll('#upgrades article.pcard--upgrade [data-book-now]'))
                .map(a => a.getAttribute('data-id'))"""
        )
        assert "speed-2h" not in up_ids, f"Hidden item speed-2h leaked into #upgrades: {up_ids}"
        assert "bundle-mega" in up_ids and "owd" in up_ids


def test_t3_06(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    save_promo_banner(
        admin,
        c,
        csrf,
        "bundles",
        {
            "enabled": True,
            "href": "/padi-course-bundles-sharm-el-sheikh",
            "title": {"en": "T3 Multi-Surface Bundle Headline", "ar": "عنوان باقات متعدد الصفحات"},
            "cta": {"en": "Grab T3 Bundle", "ar": "احجز باقة T3"},
        },
    )

    pub = h.new_client()
    for p in ("/", "/services", "/prices"):
        txt = pub.get(p).text
        if "promo-banner--bundles" in txt:
            assert "T3 Multi-Surface Bundle Headline" in txt

    assert "عنوان باقات متعدد الصفحات" in pub.get("/ar/").text

    # Disable bundles banner -> completely absent across all pages
    save_promo_banner(admin, c, csrf, "bundles", {"enabled": False})
    for p in ("/", "/services", "/prices"):
        assert "promo-banner--bundles" not in pub.get(p).text, f"Disabled banner still rendered on {p}"


def test_t3_07(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    slug = "winter-wetsuit-packing-sharm"
    i18n_g = {
        lg: {
            "title": f"Winter Wetsuit Packing Sharm ({lg.upper()})",
            "badge": "Packing",
            "meta_title": f"Winter Wetsuit Sharm {lg.upper()}",
            "meta_desc": "5mm wetsuit tips for Red Sea winter diving.",
            "excerpt": "What exposure protection to pack for December–February.",
            "aeo_answer": "Pack or rent a 5mm full wetsuit for 22–24°C winter water.",
            "key_facts": [["Water Temp", "22–24°C"]],
            "sections": [{"h2": "Exposure Suit Guide", "p": ["Sea College provides 5mm full ScubaPro wetsuits."]}],
            "faqs": [{"q": "Are hoods available?", "a": "Yes, neoprene hoods and vests are available on board."}],
        }
        for lg in ALL_LANGS
    }

    r = save_guide(
        admin,
        c,
        csrf,
        slug,
        {
            "hidden": False,
            "img": "images/hero.jpg",
            "read_min": 5,
            "updated": "2026-11-28",
            "related_ids": ["owd"],
            "i18n": i18n_g,
            **{lg: i18n_g[lg] for lg in ("en", "it")},
        },
    )
    assert r.status == 200

    pub = h.new_client()
    assert pub.get(f"/guides/{slug}").status == 200
    r_it = pub.get(f"/it/guides/{slug}")
    assert r_it.status == 200
    assert any(node_has_type(n, "Article") for n in extract_json_ld_nodes(r_it.text))
    assert slug in pub.get("/guides").text
    assert pub.get("/sitemap.xml").text.count(f"/guides/{slug}") >= 8
    assert slug in pub.get("/llms.txt").text
    assert slug in pub.get("/courses/padi-open-water-diver-sharm-el-sheikh").text

    # Hide guide -> 404 & removed from /guides and /sitemap.xml
    save_guide(admin, c, csrf, slug, {"hidden": True})
    assert pub.get(f"/guides/{slug}", follow_redirects=False).status == 404
    assert slug not in pub.get("/guides").text
    assert slug not in pub.get("/sitemap.xml").text


def test_t3_08(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    for lg, h_title, wa_lbl in (
        ("en", "T3 Speakable Hero EN", "WhatsApp Desk T3 EN"),
        ("ru", "T3 Главный Заголовок RU", "WhatsApp T3 RU"),
        ("ar", "T3 العنوان الرئيسي بالعربية", "واتساب T3 AR"),
    ):
        save_translations(admin, c, csrf, lg, {"hero_title": h_title, "cta_whatsapp": wa_lbl})

    pub = h.new_client()
    assert "T3 Speakable Hero EN" in pub.get("/").text and "WhatsApp Desk T3 EN" in pub.get("/").text
    assert "T3 Главный Заголовок RU" in pub.get("/ru/").text
    r_ar = pub.get("/ar/")
    assert 'dir="rtl"' in r_ar.text and "T3 العنوان الرئيسي بالعربية" in r_ar.text


def test_t3_09(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    save_faq_hub_entry(
        admin,
        c,
        csrf,
        "courses",
        {
            "en": {
                "q": "Do you support TrimixCCR2026 technical sidemount setups?",
                "a": "Contact our technical diving desk in advance for TrimixCCR2026 cylinder logistics.",
            },
            "zh": {
                "q": "你们支持 TrimixCCR2026 技术侧挂潜水配置吗？",
                "a": "请提前联系我们的技术潜水团队安排 TrimixCCR2026 气瓶。",
            },
        },
    )

    with h.browser_page() as (_, page, _):
        for path in ("/faq", "/zh/faq"):
            page.goto(f"{h.base_url}{path}", wait_until="domcontentloaded")
            faq_nodes = [n for n in extract_json_ld_nodes(page.content()) if node_has_type(n, "FAQPage")]
            assert faq_nodes and "TrimixCCR2026" in json.dumps(faq_nodes[0], ensure_ascii=False)

            inp = page.locator("#faq-search-input[data-faq-search]").first
            inp.fill("TrimixCCR2026")
            inp.dispatch_event("input")
            page.wait_for_timeout(100)
            matched = page.evaluate(
                """() => Array.from(document.querySelectorAll('[data-faq-entry]'))
                    .filter(d => !d.hidden && d.open).map(d => d.textContent)"""
            )
            assert len(matched) >= 1 and "TrimixCCR2026" in matched[0]


def test_t3_10(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    src_jpg = create_valid_landscape_jpeg(h.fixtures_dir / f"{h.upload_prefix}t3dive2.jpg", 1200, 800)
    _, r_up = admin.api_upload(c, csrf, src_jpg.name, "image/jpeg", src_jpg.read_bytes(), assert_purge=True)
    assert r_up.status == 200
    _, cat_rel, assets_rel = normalize_uploaded_paths(r_up.json())
    stem_name = Path(assets_rel).stem

    save_catalog_item(admin, c, csrf, "dive-2", {"img": cat_rel})
    admin.api_post(
        c,
        csrf,
        [
            "media.save_item_gallery",
            "media.item_gallery_save",
            "media.assign_item_media",
            "catalog.save_item_gallery",
            "media.assign",
            "media.save",
        ],
        {
            "id": "dive-2",
            "item_id": "dive-2",
            "photos": [
                "images/items/gallery/sea-college-sharm-courses-gallery-01.jpg",
                assets_rel,
            ],
        },
    )

    pub = h.new_client()
    assert stem_name in pub.get("/feeds/meta-catalog.xml").text

    with h.browser_page() as (_, page, _):
        page.goto(f"{h.base_url}/tours/2-dives-boat-or-shore-sharm-el-sheikh", wait_until="domcontentloaded")
        html_txt = page.content()
        assert f"{stem_name}-480w.webp 480w" in html_txt
        thumbs = page.locator(".item-media-thumbs button.item-thumb[data-item-thumb='photo']")
        if thumbs.count() >= 2:
            thumbs.nth(1).click()
            page.wait_for_timeout(120)
            stage_src = page.locator("[data-item-stage-img]").first.get_attribute("src") or ""
            assert stem_name in stage_src or "gallery" in stage_src


def test_t3_11(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    src_jpg = create_valid_landscape_jpeg(h.fixtures_dir / f"{h.upload_prefix}t3fleet.jpg", 1200, 800)
    _, r_up = admin.api_upload(c, csrf, src_jpg.name, "image/jpeg", src_jpg.read_bytes(), assert_purge=True)
    assert r_up.status == 200
    _, _, assets_rel = normalize_uploaded_paths(r_up.json())

    save_gallery_collection_photo(
        admin,
        c,
        csrf,
        "oceano",
        {
            "type": "photo",
            "cat": "boats",
            "vessel": "oceano",
            "src": assets_rel,
            "title": {lg: f"T3 Oceano Dive Deck ({lg.upper()})" for lg in ALL_LANGS},
            "caption": {lg: "Spacious tank racks and rinse showers" for lg in ALL_LANGS},
        },
    )

    with h.browser_page() as (_, page, diag):
        page.goto(f"{h.base_url}/gallery", wait_until="domcontentloaded")
        first_btn = page.locator("#fleet button.gal-item__btn[data-gal-open]").first
        assert first_btn.count() == 1
        first_btn.click()
        page.wait_for_timeout(150)
        assert page.locator("dialog.lightbox[data-lightbox]").first.is_visible()
        assert not diag.page_errors

    r_about = h.new_client().get("/about")
    assert r_about.status == 200
    assert_no_php_errors(r_about.text, "T3-11 /about array index check")


def test_t3_12(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    quote = "Incredible Ras Mohammed wall dive! T3 Verified"
    save_reviews_config(
        admin,
        c,
        csrf,
        review_count=3380,
        rating=4.9,
        featured_review={
            "author": "Elena Rostova",
            "rating": 5,
            "text": quote,
            "time": "Google Review",
        },
    )

    pub = h.new_client()
    r_home = pub.get("/")
    assert "3,380" in r_home.text and quote in r_home.text
    lb = [n for n in extract_json_ld_nodes(r_home.text) if node_has_type(n, "LocalBusiness")][0]
    assert str(lb["aggregateRating"]["reviewCount"]) == "3380"

    r_owd = pub.get("/courses/padi-open-water-diver-sharm-el-sheikh")
    prod = [n for n in extract_json_ld_nodes(r_owd.text) if node_has_type(n, "Product")][0]
    assert str(prod["aggregateRating"]["reviewCount"]) == "3380"

    assert "3,380" in pub.get("/feeds/meta-catalog.xml").text
    assert "3,380" in pub.get("/llms.txt").text

    env = h.clean_php_env(
        {
            "SC_CMS_STORAGE_DIR": str(h.cms_dir),
            "SC_SECRETS_FILE": str(h.secrets_file),
            "LEADS_STORAGE_DIR": str(h.storage_dir),
            "GOOGLE_REVIEWS_CACHE_FILE": str(h.gbp_cache_file),
        }
    )
    php_code = (
        f"require {json.dumps(str(h.repo_root / 'includes' / 'bootstrap.php'))}; "
        f"require_once {json.dumps(str(h.repo_root / 'includes' / 'lara_email_concierge.php'))}; "
        "echo lara_render_branded_email_html('Test', 'en');"
    )
    out = subprocess.check_output(["php", "-r", php_code], env=env, text=True)
    assert "3,380" in out


def test_t3_13(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    save_hotel_entry(
        admin,
        c,
        csrf,
        {
            "name": "Coral Horizon Test Resort",
            "zone": "soho",
            "onsite": False,
            "kw": "coral horizon soho",
        },
        zone_updates={"soho": {"pickup": "07:50–08:05"}},
    )

    with h.browser_page() as (_, page, _):
        page.goto(f"{h.base_url}/faq", wait_until="domcontentloaded")
        inp = page.locator("[data-hotel-checker] input[data-hc-input]").first

        # Verify M4 Search_Terms hotel Swissôtel was NOT clobbered by CMS hotel save!
        inp.fill("Swissotel")
        inp.dispatch_event("input")
        page.wait_for_timeout(80)
        assert not page.locator("[data-hotel-checker] [data-hc-result]").first.is_hidden(), (
            "Adding hotel in CMS clobbered M4 Search_Terms hotel Swissôtel!"
        )

        # Now select Coral Horizon Test Resort -> persists to localStorage.sc_hotel
        inp.fill("Coral Horizon")
        inp.dispatch_event("input")
        page.wait_for_timeout(100)
        res_txt = page.locator("[data-hotel-checker] [data-hc-result]").first.inner_text()
        assert "07:50–08:05" in res_txt

        # Navigate to OWD -> verify Quick-Book hotel badge & #booking hotel input autofill
        page.goto(f"{h.base_url}/courses/padi-open-water-diver-sharm-el-sheikh", wait_until="domcontentloaded")
        page.wait_for_timeout(120)
        qb_txt = page.locator("[data-qb-hotel-text]").first.inner_text()
        assert "Coral Horizon Test Resort" in qb_txt
        assert "Coral Horizon Test Resort" in page.locator('#booking-form input[name="hotel"]').first.input_value()

        # Navigate to /check-in -> verify #diver-checkin-form hotel input autofill
        page.goto(f"{h.base_url}/check-in", wait_until="domcontentloaded")
        page.wait_for_timeout(120)
        assert "Coral Horizon Test Resort" in page.locator('#diver-checkin-form input[name="hotel"]').first.input_value()


def test_t3_14(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    save_global_settings(
        admin,
        c,
        csrf,
        {
            "WHATSAPP_NUMBER": "201099887766",
            "GTM_ID": "GTM-E2ETEST9",
        },
    )

    pub = h.new_client()
    pub.set_cookie("sc_consent", "all")
    r_home = pub.get("/")
    assert "wa.me/201099887766" in r_home.text
    assert "GTM-E2ETEST9" in r_home.text
    lb = [n for n in extract_json_ld_nodes(r_home.text) if node_has_type(n, "LocalBusiness")][0]
    assert "201099887766" in json.dumps(lb)

    r_ar_contact = pub.get("/ar/contact")
    assert "wa.me/201099887766" in r_ar_contact.text


def test_t3_15(h: E2EHarness) -> None:
    _, r1 = submit_public_booking_lead(
        h,
        name="T3 Pairwise Lead",
        phone="+33612345678",
        lang="fr",
        hotel="Eden Rock Hotel",
        cart=[{"id": "dive-6", "qty": 1}],
    )
    assert r1.status == 200

    _, r2 = submit_public_diver_checkin(
        h,
        name="T3 Pairwise CheckIn",
        phone="+39333998877",
        lang="it",
        hotel="Swissôtel Sharm El Sheikh",
    )
    assert r2.status == 200

    r3 = submit_public_wa_beacon(h, item_id="bundle-heros", item_name="Heros Bundle", value=750.0, lang="de")
    assert r3.status == 204

    admin = AdminDriver(h)
    c, _ = admin.require_authenticated_client()
    _, r_inb = admin.api_get(c, ["inbox.list", "inbox.get", "inbox.all", "inbox.load", "settings.inbox"])
    assert r_inb.status == 200
    all_txt = r_inb.text
    for ch in ("leads", "checkins", "wa_clicks"):
        try:
            _, r_ch = admin.api_get(c, ["inbox.list", "inbox.get"], {"channel": ch, "type": ch})
            if r_ch.status == 200:
                all_txt += "\n" + r_ch.text
        except AssertionError:
            pass

    assert "T3 Pairwise Lead" in all_txt and "210" in all_txt
    assert "T3 Pairwise CheckIn" in all_txt
    assert "bundle-heros" in all_txt or "750" in all_txt

    _, r_csv = admin.api_get(
        c, ["inbox.export", "inbox.export_csv", "inbox.csv", "inbox.download"], {"channel": "leads", "type": "leads"}
    )
    assert r_csv.status == 200 and "T3 Pairwise Lead" in r_csv.text


def test_t3_16(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    r_cat = save_catalog_item(admin, c, csrf, "dive-2", {"price": 82})
    r_cnt = save_translations(admin, c, csrf, "en", {"hero_eyebrow": "Audit Log Check"})
    r_rev = save_reviews_config(admin, c, csrf, review_count=3280)
    r_set = save_global_settings(admin, c, csrf, {"WHATSAPP_NUMBER": "201114567886"})

    for r in (r_cat, r_cnt, r_rev, r_set):
        assert r.status == 200
        assert r.header("x-litespeed-purge") == "*"

    conn = sqlite3.connect(str(h.cms_dir / "cms.sqlite3"))
    try:
        audit_rows = conn.execute("SELECT COUNT(*) FROM cms_audit_log").fetchone()[0]
        assert audit_rows >= 4, f"Expected >= 4 audit log rows after 4 saves, got {audit_rows}"
    finally:
        conn.close()

    r_dash = c.get("/handlers/admin_api.php?action=core.dashboard")
    assert r_dash.status == 200

    r_erp = c.get("/app")
    assert r_erp.status == 200 and "noindex" in r_erp.header("x-robots-tag").lower()


TIER3_PAIRWISE_TESTS: list[TestSpec] = [
    TestSpec("T3-01", 3, "F4", "F4 Catalog Pricing x F9 Courses Journey updates all 4 Journey pages & pills", test_t3_01),
    TestSpec("T3-02", 3, "F4", "F4 Catalog Pricing x Dive Calculator & Server Cart Re-Pricing ignores spoofed client price", test_t3_02),
    TestSpec("T3-03", 3, "F10", "F4 Create/Hide Item x F10 Sitemap, LLMs.txt, Meta XML, and Google CSV feeds", test_t3_03),
    TestSpec("T3-04", 3, "F4", "F4 8-Lang Custom Badge & Group Reorder x Services & EN/AR Category Hubs", test_t3_04),
    TestSpec("T3-05", 3, "F10", "F5 Per-Trip FAQ & Related x F10 JSON-LD & #upgrades auto-excluding hidden items", test_t3_05),
    TestSpec("T3-06", 3, "F5", "F5 Promo Banner Edit & Disable Toggle x Multi-Page Top and Sidebar Banners", test_t3_06),
    TestSpec("T3-07", 3, "F5", "F5 Guides CRUD & Hide x F10 Sitemap (+8 URLs), LLMs.txt, and Item #related-guides", test_t3_07),
    TestSpec("T3-08", 3, "F5", "F5 8-Lang UI String & Hero Overrides x Speakable Home Hero and AR RTL", test_t3_08),
    TestSpec("T3-09", 3, "F10", "F5 Standalone /faq Hub Editor x F10 Playwright Live Search & FAQPage Schema (EN/ZH)", test_t3_09),
    TestSpec("T3-10", 3, "F6", "F6 WebP Upload x Item Hero, Gallery Thumbs Swap, sc_picture() 480w, and Meta Feed", test_t3_10),
    TestSpec("T3-11", 3, "F6", "F6 Fleet Album Upload x /gallery Lightbox and /about media[9] Safety", test_t3_11),
    TestSpec("T3-12", 3, "F7", "F7 Review Count (3380) & Featured Review x KPIs, JSON-LD, Feeds, LLMs & Lara Email", test_t3_12),
    TestSpec("T3-13", 3, "F7", "F7 Hotel Zones CRUD x Search_Terms Non-Clobber & [data-hotel-checker] Autofill", test_t3_13),
    TestSpec("T3-14", 3, "F8", "F8 Global Settings WhatsApp & GTM x Sitewide Links, Tracking Head & JSON-LD", test_t3_14),
    TestSpec("T3-15", 3, "F8", "Public Booking + Diver Check-In + WA Beacon x F8 Unified Inbox & CSV Export", test_t3_15),
    TestSpec("T3-16", 3, "F3", "Multi-Module Admin Saves x X-LiteSpeed-Purge: *, SQLite Audit Log & /app Handoff", test_t3_16),
]
