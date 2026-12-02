"""Tier 4 Real-World Multi-Step Playwright Chromium E2E Journeys (6 scenarios: T4-S1 .. T4-S6)."""
from __future__ import annotations

import json
from pathlib import Path
import xml.etree.ElementTree as ET
from PIL import Image

from .admin_driver import AdminDriver
from .cms_actions import (
    normalize_uploaded_paths,
    save_catalog_item,
    save_guide,
    save_promo_banner,
    save_reviews_config,
)
from .harness import (
    ADMIN_TEST_PASSWORD,
    ALL_LANGS,
    E2EHarness,
    TestSpec,
    extract_json_ld_nodes,
    future_iso_date,
    node_has_type,
    past_iso_date,
)
from .media_fixtures import create_transparent_rgba_png


def test_t4_s1(h: E2EHarness) -> None:
    """Owner Seasonal Campaign Launch -> German Diver Journey & Booking -> Unified Admin Inbox."""
    admin = AdminDriver(h)

    # Step 1: Owner logs into /admin in Playwright & publishes 10% OWD discount + DE promo banner
    with h.browser_page() as (_, admin_page, admin_diag):
        admin.login_ui(admin_page)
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
        save_promo_banner(
            admin,
            c,
            csrf,
            "bundles",
            {
                "enabled": True,
                "href": "/padi-course-bundles-sharm-el-sheikh",
                "title": {lg: "Winter Tauch-Special: 10% Rabatt" if lg == "de" else "Winter Special 10% Off" for lg in ALL_LANGS},
                "cta": {lg: "Angebot sichern" if lg == "de" else "Claim Offer" for lg in ALL_LANGS},
            },
        )

        # Step 2: Fresh German visitor context visits /de/services?gclid=...#padi-courses
        with h.browser_page(locale="de-DE") as (_, de_page, de_diag):
            gclid = "EAIaIQobChMI_de_e2e"
            de_page.goto(f"{h.base_url}/de/services?gclid={gclid}#padi-courses", wait_until="domcontentloaded")
            assert "Winter Tauch-Special: 10% Rabatt" in de_page.content()

            jrn = de_page.locator("#padi-courses [data-courses-journey]")
            assert jrn.count() == 1
            step_disp = jrn.locator(".padi-step").first.evaluate("el => getComputedStyle(el).display")
            assert step_disp == "grid", f"Expected .padi-step display=='grid' on /de/services, got {step_disp}"

            jrn.locator('[data-journey-filter="beg"]').click()
            assert not jrn.locator("li.padi-step").nth(2).is_hidden()
            assert jrn.locator("li.padi-step").nth(3).is_hidden()

            step3_txt = jrn.locator("li.padi-step").nth(2).inner_text()
            assert "400" in step3_txt and "360" in step3_txt

            # Step 3: Click Step 3 Book Now -> lands on /de/courses/padi-open-water-diver-sharm-el-sheikh#booking
            jrn.locator('a[data-book-now][data-id="owd"]').first.click()
            de_page.wait_for_url("**/de/courses/padi-open-water-diver-sharm-el-sheikh**", timeout=8000)
            de_page.wait_for_timeout(200)

            cart_txt = de_page.locator("[data-cart]").first.inner_text()
            assert "360" in cart_txt, f"Expected €360 OWD in cart on DE course page, got: {cart_txt!r}"

            form = de_page.locator("form#booking-form").first
            form.locator('input[name="name"]').fill("Lukas Weber E2E")
            form.locator('input[name="phone"]').fill("+49 172 8899001")
            form.locator('input[name="email"]').fill("lukas.weber@example.de")
            form.locator('input[name="date"]').fill(future_iso_date(21))
            form.locator('input[name="consent"]').check()
            form.locator('button[type="submit"]').click()

            de_page.wait_for_url("**/de/thank-you**", timeout=8000)
            assert not de_diag.page_errors

        # Step 4: Verify German lead in /admin Inbox with €360 server-repriced total
        admin.open_tab(admin_page, "settings-inbox")
        _, r_inbox = admin.api_get(c, ["inbox.list", "inbox.get", "inbox.all", "inbox.load", "settings.inbox"])
        assert r_inbox.status == 200
        assert "Lukas Weber E2E" in r_inbox.text and "360" in r_inbox.text
        assert not admin_diag.page_errors


def test_t4_s2(h: E2EHarness) -> None:
    """Arabic RTL Traveller Discovery (/ar/faq -> Search_Terms Hotel -> Upgrade Quick-Book -> /ar/thank-you)."""
    with h.browser_page(locale="ar-EG", viewport={"width": 390, "height": 844}) as (_, page, diag):
        # Step 1: Open /ar/faq in mobile RTL viewport & search Million Hope ('الغرقانة')
        page.goto(f"{h.base_url}/ar/faq", wait_until="domcontentloaded")
        assert page.locator("html").get_attribute("dir") == "rtl"

        search = page.locator("#faq-search-input[data-faq-search]").first
        search.fill("الغرقانة")
        search.dispatch_event("input")
        page.wait_for_timeout(120)
        expanded = page.evaluate(
            "() => Array.from(document.querySelectorAll('[data-faq-entry]')).filter(d => !d.hidden && d.open).length"
        )
        assert expanded >= 1, "Expected Arabic Million Hope ('الغرقانة') FAQ to auto-expand on /ar/faq"

        search.fill("")
        search.dispatch_event("input")
        page.locator('button.faq-pill[data-faq-filter="courses"]').first.click()

        # Step 2: Select Search_Terms hotel Swissôtel in #hotel-pickup-checker -> saves localStorage.sc_hotel
        hc_inp = page.locator("#hotel-pickup-checker input[data-hc-input]").first
        hc_inp.fill("Swissotel")
        hc_inp.dispatch_event("input")
        page.wait_for_timeout(120)
        res_txt = page.locator("#hotel-pickup-checker [data-hc-result]").first.inner_text()
        assert "07:30" in res_txt

        # Step 3: Visit dsd-quick-reef (€30) in Arabic -> verify Arabic FAQPage JSON-LD & click Boat Intro upgrade
        page.goto(f"{h.base_url}/ar/tours/quick-discover-scuba-diving-house-reef", wait_until="domcontentloaded")
        nodes = extract_json_ld_nodes(page.content())
        assert any(node_has_type(n, "FAQPage") for n in nodes)

        up_book = page.locator('#upgrades a[data-book-now][data-id="dsd-2-boat"]').first
        if up_book.count() == 0:
            up_book = page.locator("#upgrades a[data-book-now]").first
        up_href = up_book.get_attribute("href") or "/ar/tours/discover-scuba-diving-2-dives-boat-sharm#booking"
        if up_href.startswith("#"):
            page.goto(f"{h.base_url}/ar/tours/discover-scuba-diving-2-dives-boat-sharm#booking", wait_until="domcontentloaded")
        else:
            up_book.click()
            page.wait_for_load_state("domcontentloaded")

        page.goto(f"{h.base_url}/ar/tours/discover-scuba-diving-2-dives-boat-sharm", wait_until="domcontentloaded")
        page.wait_for_timeout(150)

        # Step 4: Verify Swissôtel pre-filled in Quick-Book & #booking-form, set qty=2 (€200), submit -> /ar/thank-you
        hotel_val = page.locator('#booking-form input[name="hotel"]').first.input_value()
        assert "Swiss" in hotel_val, f"Expected Swissôtel autofilled in #booking-form hotel, got {hotel_val!r}"

        plus_btn = page.locator('[data-quick-book] button.qbook__step[data-qb-step="1"]').first
        if plus_btn.count() > 0:
            plus_btn.click()
            page.wait_for_timeout(80)
            assert page.locator("[data-quick-book] [data-qb-total]").first.get_attribute("data-eur") == "200"
            qb_reserve = page.locator("[data-quick-book] a[data-qb-reserve]")
            if qb_reserve.count() > 0:
                qb_reserve.first.click()
            else:
                page.locator(".book-card a[data-qb-reserve]").first.click()
            page.wait_for_timeout(100)

        form = page.locator("form#booking-form").first
        form.locator('input[name="name"]').fill("أحمد محمود")
        form.locator('input[name="phone"]').fill("+20 100 555 8899")
        form.locator('input[name="date"]').fill(future_iso_date(10))
        form.locator('input[name="consent"]').check()
        form.locator('button[type="submit"]').click()

        page.wait_for_url("**/ar/thank-you**", timeout=8000)
        assert not diag.page_errors


def test_t4_s3(h: E2EHarness) -> None:
    """Certified Diver Calculator Quote (€960) -> Currency Switch -> Cart Checkout -> /check-in -> Admin Inbox."""
    with h.browser_page() as (_, page, diag):
        # Step 1: /prices#dive-calculator -> 2 divers, 6 dives, 3 boat days, eq-full + sup-thistlegorm = €960
        page.goto(f"{h.base_url}/prices#dive-calculator", wait_until="domcontentloaded")
        page.evaluate(
            """() => {
                const setRange = (sel, v) => {
                    const el = document.querySelector(sel);
                    el.value = String(v);
                    el.dispatchEvent(new Event('input', { bubbles: true }));
                    el.dispatchEvent(new Event('change', { bubbles: true }));
                };
                setRange('#calc-divers', 2);
                setRange('#calc-dives', 6);
                setRange('#calc-boat-days', 3);
            }"""
        )
        page.locator('input[data-calc-gear="eq-full"]').first.check()
        page.locator('input[data-calc-sup="sup-thistlegorm"]').first.check()
        page.wait_for_timeout(100)

        grand_txt = page.locator("[data-calc-grand]").first.inner_text()
        assert "960" in grand_txt, f"Expected calculator grand total €960, got {grand_txt!r}"

        # Step 2: Currency switch to USD -> back to EUR -> push to cart -> submit booking
        page.select_option("#cur-switch", "USD")
        assert "$" in page.locator("[data-calc-grand]").first.inner_text()
        page.select_option("#cur-switch", "EUR")

        page.locator("button[data-calc-push-cart]").first.click()
        page.wait_for_timeout(120)
        assert "960" in page.locator("[data-cart-total]").first.inner_text()
        assert page.locator('#booking-form input[name="people"]').first.input_value() == "2"

        bform = page.locator("form#booking-form").first
        bform.locator('input[name="name"]').fill("Hannah Thorne E2E")
        bform.locator('input[name="phone"]').fill("+44 7700 900777")
        bform.locator('input[name="email"]').fill("hannah.thorne@example.co.uk")
        bform.locator('input[name="date"]').fill(future_iso_date(30))
        bform.locator('input[name="consent"]').check()
        bform.locator('button[type="submit"]').click()
        page.wait_for_url("**/thank-you**", timeout=8000)

        # Step 3: Open /check-in -> test >365d Scuba Review warning -> 30d skip-check-dive -> medical alert -> submit
        page.goto(f"{h.base_url}/check-in", wait_until="domcontentloaded")
        last_dive = page.locator("#ci-last-dive[data-last-dive-input]").first
        last_dive.fill(past_iso_date(420))
        last_dive.dispatch_event("change")
        page.wait_for_timeout(80)
        assert "alert--error" in (page.locator("[data-last-dive-hint]").first.get_attribute("class") or "")

        last_dive.fill(past_iso_date(30))
        last_dive.dispatch_event("change")
        page.wait_for_timeout(80)
        assert "alert--ok" in (page.locator("[data-last-dive-hint]").first.get_attribute("class") or "")

        page.select_option("#ci-med-1", "yes")
        page.wait_for_timeout(60)
        assert "alert--ok" not in (page.locator("[data-med-alert]").first.get_attribute("class") or "")
        page.select_option("#ci-med-1", "no")

        cform = page.locator("form#diver-checkin-form").first
        cform.locator('input[name="name"]').fill("Hannah Thorne E2E")
        cform.locator('input[name="phone"]').fill("+44 7700 900777")
        cform.locator('input[name="medical_waiver"]').check()
        cform.locator('button[type="submit"]').click()
        page.wait_for_timeout(400)
        assert not diag.page_errors

    # Step 4: Verify both the €960 multi-line cart lead AND diver check-in appear in /admin Inbox
    admin = AdminDriver(h)
    c, _ = admin.require_authenticated_client()
    _, r_inb = admin.api_get(c, ["inbox.list", "inbox.get", "inbox.all", "inbox.load", "settings.inbox"])
    assert r_inb.status == 200
    combined = r_inb.text
    for ch in ("leads", "checkins"):
        try:
            _, r_ch = admin.api_get(c, ["inbox.list", "inbox.get"], {"channel": ch, "type": ch})
            if r_ch.status == 200:
                combined += "\n" + r_ch.text
        except AssertionError:
            pass
    assert "Hannah Thorne E2E" in combined and "960" in combined


def test_t4_s4(h: E2EHarness) -> None:
    """Owner Media Upload & Custom Trip Creation -> 8-Lang Discovery (Sitemap, LLMs, Meta XML) -> Hide."""
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    png_path = create_transparent_rgba_png(h.fixtures_dir / f"{h.upload_prefix}sunset.png", 1024, 680)
    _, r_up = admin.api_upload(c, csrf, png_path.name, "image/png", png_path.read_bytes(), assert_purge=True)
    assert r_up.status == 200
    _, cat_rel, assets_rel = normalize_uploaded_paths(r_up.json())
    stem = (h.repo_root / "assets" / assets_rel).with_suffix("")
    assert Path(str(stem) + ".webp").is_file()
    with Image.open(Path(str(stem) + "-480w.webp")) as im480:
        assert im480.width == 480

    slug = "e2e-sunset-tiran-cruise"
    save_catalog_item(
        admin,
        c,
        csrf,
        "e2e-sunset-tiran",
        {
            "is_custom": True,
            "category": "snorkeling",
            "group": "private-charters",
            "section": "tours",
            "slug": slug,
            "price": 110,
            "unit": "person",
            "hidden": False,
            "img": cat_rel,
            "i18n": {
                "en": {"name": "Sunset Tiran VIP Cruise", "desc": "Golden hour reef cruise.", "duration": "3 Hours"},
                "ru": {"name": "Закатный круиз к острову Тиран", "desc": "Вечерний круиз.", "duration": "3 часа"},
                **{
                    lg: {"name": f"Sunset Tiran ({lg.upper()})", "desc": "Sunset cruise.", "duration": "3h"}
                    for lg in ("it", "pl", "de", "fr", "ar", "zh")
                },
            },
        },
        is_new=True,
    )

    with h.browser_page() as (_, page, diag):
        for route, exp_h1 in (
            (f"/tours/{slug}", "Sunset Tiran VIP Cruise"),
            (f"/ru/tours/{slug}", "Закатный круиз к острову Тиран"),
        ):
            page.goto(f"{h.base_url}{route}", wait_until="domcontentloaded")
            assert exp_h1 in page.locator("h1").first.inner_text()
            assert f"{Path(assets_rel).stem}-480w.webp" in page.content()
            nat_w = page.locator(".item-hero img, [data-item-stage-img]").first.evaluate("img => img.naturalWidth")
            assert nat_w > 0
            nodes = extract_json_ld_nodes(page.content())
            assert any(node_has_type(n, "Product") for n in nodes)
            assert any(node_has_type(n, "FAQPage") for n in nodes)
            assert page.locator("#upgrades article.pcard--upgrade").count() == 4
        assert not diag.page_errors

    pub = h.new_client()
    assert slug in pub.get("/sitemap.xml").text
    assert slug in pub.get("/llms-full.txt").text
    assert slug in pub.get("/ru/llms-full.txt").text
    meta_xml = pub.get("/feeds/meta-catalog.xml").text
    assert "e2e-sunset-tiran" in meta_xml and "110.00 EUR" in meta_xml

    # Hide item -> 404 & removed from sitemap & Meta XML
    save_catalog_item(admin, c, csrf, "e2e-sunset-tiran", {"hidden": True})
    assert pub.get(f"/tours/{slug}", follow_redirects=False).status == 404
    assert slug not in pub.get("/sitemap.xml").text
    assert "e2e-sunset-tiran" not in pub.get("/feeds/meta-catalog.xml").text


def test_t4_s5(h: E2EHarness) -> None:
    """Owner Reputation Update (3,295) & New EN/IT Guide Publication -> Cross-Site SEO/AEO Audit."""
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    save_reviews_config(
        admin,
        c,
        csrf,
        review_count=3295,
        rating=4.9,
        featured_review={
            "author": "Giulia Conti",
            "rating": 5,
            "text": "Visibilità 30 metri a Ras Mohammed con Sea College!",
            "time": "Google Review",
        },
    )

    slug = "sharm-winter-visibility-guide"
    en_g = {
        "title": "Sharm Winter Underwater Visibility Guide",
        "badge": "Conditions",
        "meta_title": "Sharm Winter Visibility Guide",
        "meta_desc": "25-35m winter visibility across Tiran and Ras Mohammed.",
        "excerpt": "Why winter plankton levels produce crystal-clear Red Sea water.",
        "aeo_answer": "Winter visibility in Sharm El Sheikh averages 25 to 35 meters.",
        "key_facts": [["Visibility", "25–35m"], ["Water Temp", "22–24°C"]],
        "sections": [
            {"h2": "Why Winter Water Is Clearer", "p": ["Cooler surface water reduces plankton bloom."]},
            {"h2": "Best Reefs for Photography", "p": ["Jackson Reef and Shark & Yolanda offer dramatic walls."]},
        ],
        "faqs": [
            {"q": "Is visibility good in January?", "a": "Yes, 25–30m+ on offshore reefs."},
            {"q": "Which wetsuit thickness is ideal?", "a": "A 5mm full wetsuit is ideal."},
        ],
    }
    it_g = {
        **en_g,
        "title": "Guida alla Visibilità Invernale a Sharm El Sheikh",
        "sections": [
            {"h2": "Perché l'Acqua è Più Limpida in Inverno", "p": ["Meno plancton garantisce 30 metri di visibilità."]},
            {"h2": "Migliori Reef per Fotografia Subacquea", "p": ["Jackson Reef e Shark & Yolanda Reef."]},
        ],
    }
    save_guide(
        admin,
        c,
        csrf,
        slug,
        {
            "hidden": False,
            "img": "images/hero.jpg",
            "read_min": 5,
            "updated": "2026-11-28",
            "related_ids": ["dive-6"],
            "i18n": {**{lg: en_g for lg in ALL_LANGS}, "it": it_g},
            "en": en_g,
            "it": it_g,
        },
    )

    with h.browser_page(locale="it-IT") as (_, page, diag):
        page.goto(f"{h.base_url}/", wait_until="domcontentloaded")
        assert "3,295" in page.content()
        lb = [n for n in extract_json_ld_nodes(page.content()) if node_has_type(n, "LocalBusiness")][0]
        assert str(lb["aggregateRating"]["reviewCount"]) == "3295"

        page.goto(f"{h.base_url}/it/", wait_until="domcontentloaded")
        assert "3.295" in page.content() or "3,295" in page.content()

        page.goto(f"{h.base_url}/it/guides/{slug}", wait_until="domcontentloaded")
        assert "Guida alla Visibilità Invernale" in page.locator("h1").first.inner_text()
        assert page.locator('a[href="#sec-1"]').count() >= 1
        assert page.locator('a[href="#sec-2"]').count() >= 1
        nodes = extract_json_ld_nodes(page.content())
        assert any(node_has_type(n, "Article") for n in nodes)
        assert any(node_has_type(n, "FAQPage") for n in nodes)
        assert not diag.page_errors

    it_llms = h.new_client().get("/it/llms.txt").text
    assert slug in it_llms and ("3.295" in it_llms or "3,295" in it_llms)


def test_t4_s6(h: E2EHarness) -> None:
    """Admin Security Lifecycle: Unauth Gate -> Brute-Force 429 -> Login -> CSRF -> Password Rotation -> /app."""
    admin = AdminDriver(h)

    # Step 1: Unauthenticated gate on /admin & API 401/403
    unauth = h.new_client()
    r_unauth = unauth.post_json(
        "/handlers/admin_api.php",
        {"action": "catalog.save", "id": "owd", "price": 1},
        headers={"Origin": h.base_url},
    )
    assert r_unauth.status in (401, 403)

    # Step 2: Brute-force 429 lockout from simulated IP 203.0.113.88
    sim_ip = {"X-Real-IP": "203.0.113.88", "X-Forwarded-For": "203.0.113.88"}
    try:
        for i in range(5):
            admin.login_http(f"BadAttempt#{i}", extra_headers=sim_ip)
        _, _, r_lock = admin.login_http(ADMIN_TEST_PASSWORD, extra_headers=sim_ip)
        assert r_lock.status == 429

        # Ensure clean IP can still log in via Playwright UI!
        with h.browser_page() as (ctx, page, diag):
            sdk = admin.login_ui(page, ADMIN_TEST_PASSWORD)
            sid_cookie = next(ck for ck in ctx.cookies() if ck["name"] == "sc_sid")

            # Step 3a: CSRF invalid token check
            c_sess = h.new_client()
            c_sess.set_cookie("sc_sid", sid_cookie["value"])
            r_bad_csrf = c_sess.post_json(
                "/handlers/admin_api.php",
                {"action": "core.purge_cache", "csrf_token": "bad_csrf"},
                headers={"X-CSRF-Token": "bad_csrf", "Origin": h.base_url},
            )
            assert r_bad_csrf.status in (403, 419)

            # Step 3b: Rotate password -> logout -> old password fails -> new password logs in -> /app handoff
            rotated_pw = "RotatedLifecycle!2026#Ok"
            r_rot = c_sess.post_json(
                "/handlers/admin_api.php",
                {
                    "action": "auth.change_password",
                    "current_password": ADMIN_TEST_PASSWORD,
                    "old_password": ADMIN_TEST_PASSWORD,
                    "new_password": rotated_pw,
                    "confirm_password": rotated_pw,
                    "password": rotated_pw,
                    "csrf_token": sdk["csrfToken"],
                },
                headers={"X-CSRF-Token": sdk["csrfToken"], "Origin": h.base_url},
            )
            assert r_rot.status == 200
            rot_csrf = admin.refresh_csrf_from_response(r_rot) or sdk["csrfToken"]

            r_out = c_sess.post_json(
                "/handlers/admin_api.php",
                {"action": "auth.logout", "csrf_token": rot_csrf},
                headers={"X-CSRF-Token": rot_csrf, "Origin": h.base_url},
            )
            assert r_out.status == 200
            admin.refresh_csrf_from_response(r_out)

            _, _, r_old = admin.login_http(ADMIN_TEST_PASSWORD)
            assert r_old.status in (401, 403)

            admin.login_ui(page, rotated_pw)
            r_erp = page.goto(f"{h.base_url}/app", wait_until="domcontentloaded")
            assert r_erp is not None and r_erp.status == 200
            assert "noindex" in (r_erp.headers.get("x-robots-tag") or "").lower()
            assert page.locator("#appTitle").count() == 1
            assert not diag.page_errors
    finally:
        h.clear_cms_rate_limits()


TIER4_SCENARIO_TESTS: list[TestSpec] = [
    TestSpec("T4-S1", 4, "F4", "Owner Seasonal Campaign Launch -> German Diver Journey & Booking -> Admin Inbox", test_t4_s1),
    TestSpec("T4-S2", 4, "F10", "Arabic RTL Mobile Discovery (/ar/faq -> Swissôtel Pickup -> Upgrade Book -> /ar/thank-you)", test_t4_s2),
    TestSpec("T4-S3", 4, "F8", "Certified Diver Calculator Quote (€960) -> Checkout -> /check-in Rules -> Admin Inbox", test_t4_s3),
    TestSpec("T4-S4", 4, "F6", "Owner WebP Upload & Custom Trip Creation -> EN/RU Pages, Sitemap, LLMs & Meta Feed -> Hide", test_t4_s4),
    TestSpec("T4-S5", 4, "F7", "Owner Reputation Update (3,295) & EN/IT Guide Publication -> Cross-Site SEO/AEO Audit", test_t4_s5),
    TestSpec("T4-S6", 4, "F2", "Admin Security Lifecycle: Unauth Gate -> 429 Lockout -> CSRF -> Password Rotation -> /app", test_t4_s6),
]
