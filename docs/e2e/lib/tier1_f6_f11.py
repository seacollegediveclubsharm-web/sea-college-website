"""Tier 1 Happy-Path Feature Coverage Tests for F6–F11 (32 tests, >= 5 per feature)."""
from __future__ import annotations

import csv
import io
import json
from pathlib import Path
import re
import shutil
import subprocess
import tempfile
import xml.etree.ElementTree as ET
from PIL import Image

from .admin_driver import AdminDriver
from .cms_actions import (
    normalize_uploaded_paths,
    save_catalog_item,
    save_gallery_collection_photo,
    save_global_settings,
    save_hotel_entry,
    save_reviews_config,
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
from .media_fixtures import (
    create_transparent_rgba_png,
    create_valid_landscape_jpeg,
    create_valid_webp,
)


# ==============================================================================
# Feature F6 — Media & Gallery Uploader with Automatic PHP GD WebP (5 Tests)
# ==============================================================================
def test_f6_t1_01(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    src_jpg = create_valid_landscape_jpeg(h.fixtures_dir / f"{h.upload_prefix}reef.jpg", 1200, 800)

    # Attempt real Playwright <input type="file"> upload in /admin media tab; verify POST + X-LiteSpeed-Purge: *
    upload_json = None
    with h.browser_page() as (_, page, diag):
        admin.login_ui(page)
        admin.open_tab(page, "media")
        file_input = page.locator('[data-tab-panel="media"] input[type="file"], #admin-tab-media input[type="file"]').first
        if file_input.count() > 0:
            def _do_upload() -> None:
                file_input.set_input_files(str(src_jpg))
                # If upload requires an explicit submit/upload click rather than auto-change, click it
                page.wait_for_timeout(200)
                up_btn = page.locator(
                    'button:has-text("Upload"), [data-action*="upload"], form button[type="submit"]'
                ).first
                if up_btn.count() > 0 and up_btn.is_visible():
                    up_btn.click()

            try:
                _, upload_json = admin.intercept_admin_post(page, _do_upload)
            except AssertionError:
                upload_json = None
        assert not diag.page_errors, f"Uncaught JS errors in Media tab: {diag.page_errors}"

    if upload_json is None:
        c, csrf = admin.require_authenticated_client()
        _, r_up = admin.api_upload(
            c,
            csrf,
            src_jpg.name,
            "image/jpeg",
            src_jpg.read_bytes(),
            assert_purge=True,
        )
        assert r_up.status == 200, f"JPEG upload failed: {r_up.status} {r_up.text}"
        upload_json = r_up.json()

    fname, _, assets_rel = normalize_uploaded_paths(upload_json)
    abs_saved = h.repo_root / "assets" / assets_rel
    stem = abs_saved.with_suffix("")
    webp_full = Path(str(stem) + ".webp")
    webp_480 = Path(str(stem) + "-480w.webp")

    assert webp_full.is_file(), f"Expected automatic PHP GD full WebP at {webp_full}"
    assert webp_480.is_file(), f"Expected automatic PHP GD 480w WebP at {webp_480}"

    with Image.open(webp_full) as im_full:
        assert im_full.format == "WEBP"
        assert im_full.width <= 1200
    with Image.open(webp_480) as im_480:
        assert im_480.format == "WEBP"
        assert im_480.width == 480, f"Expected -480w.webp width==480, got {im_480.width}"


def test_f6_t1_02(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    png_path = create_transparent_rgba_png(h.fixtures_dir / f"{h.upload_prefix}badge.png", 960, 640)
    webp_path = create_valid_webp(h.fixtures_dir / f"{h.upload_prefix}boat.webp", 1000, 750)

    for src, mime in ((png_path, "image/png"), (webp_path, "image/webp")):
        _, r_up = admin.api_upload(c, csrf, src.name, mime, src.read_bytes(), assert_purge=True)
        assert r_up.status == 200, f"Upload {src.name} failed: {r_up.status} {r_up.text}"
        _, _, assets_rel = normalize_uploaded_paths(r_up.json())
        stem_rel = assets_rel.rsplit(".", 1)[0]
        r_get = c.get(f"/assets/{stem_rel}.webp")
        assert r_get.status == 200, f"GET /assets/{stem_rel}.webp returned {r_get.status}"
        assert "image/webp" in r_get.header("content-type").lower()
        assert (h.repo_root / "assets" / f"{stem_rel}-480w.webp").is_file()


def test_f6_t1_03(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    src_jpg = create_valid_landscape_jpeg(h.fixtures_dir / f"{h.upload_prefix}card.jpg", 1080, 720)
    _, r_up = admin.api_upload(c, csrf, src_jpg.name, "image/jpeg", src_jpg.read_bytes(), assert_purge=True)
    assert r_up.status == 200
    _, cat_rel, assets_rel = normalize_uploaded_paths(r_up.json())
    stem_name = Path(assets_rel).stem

    r_assign = save_catalog_item(admin, c, csrf, "dsd-quick-reef", {"img": cat_rel})
    assert r_assign.status == 200

    pub = h.new_client()
    r_item = pub.get("/tours/quick-discover-scuba-diving-house-reef")
    assert r_item.status == 200
    assert f"{stem_name}-480w.webp 480w" in r_item.text, (
        f"Expected sc_picture() responsive <source srcset='...{stem_name}-480w.webp 480w'> on item page"
    )
    assert f"{stem_name}.webp" in r_item.text


def test_f6_t1_04(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    src_jpg = create_valid_landscape_jpeg(h.fixtures_dir / f"{h.upload_prefix}oceano.jpg", 1200, 800)
    _, r_up = admin.api_upload(c, csrf, src_jpg.name, "image/jpeg", src_jpg.read_bytes(), assert_purge=True)
    assert r_up.status == 200
    _, _, assets_rel = normalize_uploaded_paths(r_up.json())

    new_media_item = {
        "type": "photo",
        "cat": "boats",
        "vessel": "oceano",
        "collection": "oceano",
        "src": assets_rel,
        "title": {lg: f"Oceano Sun Deck E2E ({lg.upper()})" for lg in ALL_LANGS},
        "caption": {lg: f"Shaded VIP upper deck ({lg.upper()})" for lg in ALL_LANGS},
    }
    new_team_member = {
        "name": "Capt. E2E Red Sea",
        "name_ar": "كابتن بحر الأحمر E2E",
        "role": {lg: "Master Scuba Diver Trainer" for lg in ALL_LANGS},
        "langs": "EN · AR · DE · RU",
        "focus": {lg: "Deep Wall & Wreck Specialist" for lg in ALL_LANGS},
        "quote": {lg: "Safety and calm trim on every reef." for lg in ALL_LANGS},
        "reviewer": "Google Review 5★",
        "img": assets_rel,
    }

    r_gal = save_gallery_collection_photo(
        admin,
        c,
        csrf,
        "oceano",
        new_media_item,
        team_member=new_team_member,
    )
    assert r_gal.status == 200, f"Fleet album update failed: {r_gal.status} {r_gal.text}"

    # Also test team save if separate action exists
    try:
        admin.api_post(
            c,
            admin.csrf_token or csrf,
            ["media.add_team_member", "media.save_team_member", "media.save_team"],
            {"member": new_team_member, "team_member": new_team_member, **new_team_member},
        )
    except AssertionError as exc:
        if not str(exc).startswith("None of candidate POST actions"):
            raise

    pub = h.new_client()
    r_en = pub.get("/gallery")
    assert r_en.status == 200
    assert_no_php_errors(r_en.text, "GET /gallery")
    assert "Oceano Sun Deck E2E (EN)" in r_en.text or assets_rel in r_en.text

    r_ar = pub.get("/ar/gallery")
    assert r_ar.status == 200
    assert_no_php_errors(r_ar.text, "GET /ar/gallery")
    assert "Oceano Sun Deck E2E (AR)" in r_ar.text or assets_rel in r_ar.text

    for ab_path in ("/about", "/ar/about"):
        r_ab = pub.get(ab_path)
        assert r_ab.status == 200
        assert_no_php_errors(r_ab.text, f"GET {ab_path}")


def test_f6_t1_05(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    src_jpg = create_valid_landscape_jpeg(h.fixtures_dir / f"{h.upload_prefix}owdgal.jpg", 1200, 800)
    _, r_up = admin.api_upload(c, csrf, src_jpg.name, "image/jpeg", src_jpg.read_bytes(), assert_purge=True)
    assert r_up.status == 200
    _, _, assets_rel = normalize_uploaded_paths(r_up.json())

    gallery_payload = {
        "id": "owd",
        "item_id": "owd",
        "photos": [
            assets_rel,
            "images/items/gallery/sea-college-sharm-courses-gallery-01.jpg",
        ],
        "video": {
            "src": "videos/sea-college-boat-dive-entry-red-sea.mp4",
            "poster": assets_rel,
            "dur": "0:24",
        },
    }
    _, r_save = admin.api_post(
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
        gallery_payload,
    )
    assert r_save.status == 200, f"Per-item gallery save failed: {r_save.status} {r_save.text}"

    pub = h.new_client()
    r_owd = pub.get("/courses/padi-open-water-diver-sharm-el-sheikh")
    assert r_owd.status == 200
    assert Path(assets_rel).stem in r_owd.text, "Expected assigned item gallery photo/poster on OWD page"


# ==============================================================================
# Feature F7 — Reviews (3,270 Live Sync) & Hotel Pickup Zones Manager (5 Tests)
# ==============================================================================
def test_f7_t1_01(h: E2EHarness) -> None:
    pub = h.new_client()
    r_en = pub.get("/")
    assert r_en.status == 200
    assert "3,270" in r_en.text
    nodes = extract_json_ld_nodes(r_en.text)
    lb_nodes = [n for n in nodes if node_has_type(n, "LocalBusiness")]
    assert lb_nodes, "Expected LocalBusiness JSON-LD node on /"
    agg = lb_nodes[0].get("aggregateRating") or {}
    assert int(agg.get("reviewCount", 0)) >= 3270, f"Expected reviewCount >= 3270, got {agg!r}"
    assert str(agg.get("ratingValue")) == "4.9"

    for path, expected_sub in (
        ("/de/", ("3.270", "3,270")),
        ("/fr/", ("3 270", "3,270")),
        ("/ar/", ("3,270",)),
        ("/zh/", ("3,270",)),
    ):
        r_lg = pub.get(path)
        assert r_lg.status == 200
        assert any(s in r_lg.text for s in expected_sub), f"Missing 3,270 formatted count on {path}"


def test_f7_t1_02(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    r = save_reviews_config(admin, c, csrf, review_count=3315, rating=4.9)
    assert r.status == 200, f"save_reviews_config failed: {r.status} {r.text}"

    pub = h.new_client()
    r_en = pub.get("/")
    assert "3,315" in r_en.text, "Expected updated 3,315 review count on /"
    lb = [n for n in extract_json_ld_nodes(r_en.text) if node_has_type(n, "LocalBusiness")][0]
    assert str(lb["aggregateRating"]["reviewCount"]) == "3315"

    assert "3,315" in pub.get("/about").text
    assert "3.315" in pub.get("/de/").text
    assert "3 315" in pub.get("/fr/").text


def test_f7_t1_03(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    _, r_sync = admin.api_post(
        c,
        csrf,
        ["reviews.sync", "reviews.sync_gbp", "reviews.sync_google", "reviews.refresh"],
        {"place_id": "ChIJ75cBQp5LUxQRMjrNYQx93g0"},
        assert_purge=False,
    )
    assert r_sync.status == 200, f"1-click GBP sync crashed with HTTP {r_sync.status}: {r_sync.text}"
    sync_json = r_sync.json()
    assert isinstance(sync_json, dict)

    pub = h.new_client()
    r_home = pub.get("/")
    lb = [n for n in extract_json_ld_nodes(r_home.text) if node_has_type(n, "LocalBusiness")][0]
    assert int(lb["aggregateRating"]["reviewCount"]) >= 3270


def test_f7_t1_04(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    review_quote = "E2E Verified 5-Star Drift Dive at Shark & Yolanda Reef!"
    r = save_reviews_config(
        admin,
        c,
        csrf,
        featured_review={
            "author": "Marco Bellini E2E",
            "rating": 5,
            "text": review_quote,
            "time": "Google Review · Nov 2026",
        },
    )
    assert r.status == 200, f"Featured review save failed: {r.status} {r.text}"

    pub = h.new_client()
    r_home = pub.get("/")
    assert review_quote in r_home.text, "Expected newly added featured review quote on public homepage"


def test_f7_t1_05(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    r = save_hotel_entry(
        admin,
        c,
        csrf,
        {
            "name": "E2E Red Sea Grand Resort",
            "zone": "nabq",
            "onsite": False,
            "kw": "e2e red sea grand resort جراند ريزورت نبق",
        },
        zone_updates={"nabq": {"pickup": "07:30–07:45"}},
    )
    assert r.status == 200, f"Hotel pickup zone save failed: {r.status} {r.text}"

    pub = h.new_client()
    for path in ("/faq", "/prices", "/check-in"):
        r_p = pub.get(path)
        assert r_p.status == 200
        assert "E2E Red Sea Grand Resort" in r_p.text, f"Expected E2E Red Sea Grand Resort in hotel widget on {path}"


# ==============================================================================
# Feature F8 — Global Settings, Pixels, Secrets, Unified Inbox & ERP (5 Tests)
# ==============================================================================
def test_f8_t1_01(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    r = save_global_settings(
        admin,
        c,
        csrf,
        {
            "WHATSAPP_NUMBER": "201119998877",
            "BUSINESS": {
                "phone": "+201119998877",
                "phone_display": "+20 111 999 8877",
                "email": "e2e-desk@seacollegediveclub.com",
            },
            "SOCIAL": {
                "instagram": "https://www.instagram.com/seacollege_e2e_test/",
            },
        },
    )
    assert r.status == 200, f"NAP settings save failed: {r.status} {r.text}"

    pub = h.new_client()
    r_home = pub.get("/")
    assert "wa.me/201119998877" in r_home.text
    assert "e2e-desk@seacollegediveclub.com" in r_home.text
    assert "seacollege_e2e_test" in r_home.text

    r_contact = pub.get("/contact")
    assert "201119998877" in r_contact.text


def test_f8_t1_02(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    r = save_global_settings(
        admin,
        c,
        csrf,
        {
            "GA4_ID": "G-E2ETEST999",
            "GA4_VIA_GTM": False,
            "META_PIXEL_ID": "999888777666555",
            "ENABLE_META_PIXEL": True,
            "TIKTOK_PIXEL_ID": "TT_E2E_DISABLED_777",
            "ENABLE_TIKTOK_PIXEL": False,
        },
    )
    assert r.status == 200

    pub = h.new_client()
    pub.set_cookie("sc_consent", "all")
    r_home = pub.get("/")
    assert r_home.status == 200
    assert "G-E2ETEST999" in r_home.text or "999888777666555" in r_home.text
    assert "TT_E2E_DISABLED_777" not in r_home.text, "Disabled TikTok pixel ID must not fire in <head>"


def test_f8_t1_03(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    _, r_get = admin.api_get(c, ["settings.get", "settings.init", "settings.load"])
    assert r_get.status == 200
    raw_get = r_get.text
    assert "AIzaSySampleMaskedKeyForE2E9876" not in raw_get, (
        "GET settings API MUST mask secrets — full GEMINI_API_KEY leaked in response!"
    )
    assert "ta_live_sample_key_4236" not in raw_get, (
        "GET settings API MUST mask secrets — full TRIPADVISOR_API_KEY leaked in response!"
    )

    _, r_sec = admin.api_post(
        c,
        csrf,
        ["settings.save_secrets", "settings.update_secrets", "settings.secrets", "settings.save"],
        {
            "secrets": {"TRIPADVISOR_API_KEY": "ta_rotated_secret_key_8899"},
            "TRIPADVISOR_API_KEY": "ta_rotated_secret_key_8899",
        },
    )
    assert r_sec.status == 200

    secrets_txt = h.secrets_file.read_text(encoding="utf-8")
    assert "ta_rotated_secret_key_8899" in secrets_txt, "Updated secret not written to SC_SECRETS_FILE"
    assert "AIzaSySampleMaskedKeyForE2E9876" in secrets_txt, "Untouched GEMINI_API_KEY was lost!"
    assert "$2y$" in secrets_txt, "ADMIN_PASSWORD_HASH was lost!"


def test_f8_t1_04(h: E2EHarness) -> None:
    # Seed all 4 unified inbox channels
    _, r_lead = submit_public_booking_lead(
        h, name="Inbox Lead Sophia", phone="+4915123456789", cart=[{"id": "owd", "qty": 1}]
    )
    assert r_lead.status == 200

    _, r_ci = submit_public_diver_checkin(h, name="Inbox CheckIn Liam", phone="+447911123456")
    assert r_ci.status == 200

    r_wa = submit_public_wa_beacon(h, item_id="dive-6", item_name="6 Dives Package", value=210.0)
    assert r_wa.status == 204

    lara_entry = json.dumps(
        {
            "ts": "2026-11-28T20:45:00Z",
            "channel": "whatsapp",
            "sender": "+39340112233",
            "name": "Inbox Lara Giulia",
            "text": "Ciao! Vorrei prenotare immersioni a Ras Mohammed",
        },
        ensure_ascii=False,
    ) + "\n"
    (h.storage_dir / "lara_inbox_log.jsonl").write_text(lara_entry, encoding="utf-8")

    admin = AdminDriver(h)
    c, _ = admin.require_authenticated_client()

    _, r_inbox = admin.api_get(
        c, ["inbox.list", "inbox.get", "inbox.all", "inbox.load", "settings.inbox"]
    )
    assert r_inbox.status == 200
    combined_inbox = r_inbox.text
    # If channels are queried per-channel (`channel=checkins`, `channel=wa_clicks`, `channel=lara`), fetch those too
    for ch in ("leads", "checkins", "wa_clicks", "lara"):
        try:
            _, r_ch = admin.api_get(c, ["inbox.list", "inbox.get"], {"channel": ch, "type": ch})
            if r_ch.status == 200:
                combined_inbox += "\n" + r_ch.text
        except AssertionError:
            pass

    assert "Inbox Lead Sophia" in combined_inbox, "Missing seeded booking lead in unified inbox"
    assert "Inbox CheckIn Liam" in combined_inbox, "Missing seeded diver check-in in unified inbox"
    assert "dive-6" in combined_inbox or "6 Dives" in combined_inbox, "Missing WA click beacon in unified inbox"
    assert "Giulia" in combined_inbox or "Ras Mohammed" in combined_inbox, "Missing Lara log in unified inbox"

    _, r_csv = admin.api_get(
        c,
        ["inbox.export", "inbox.export_csv", "inbox.csv", "inbox.download"],
        {"channel": "leads", "type": "leads"},
    )
    assert r_csv.status == 200
    assert "csv" in r_csv.header("content-type").lower() or "Sophia" in r_csv.text


def test_f8_t1_05(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    with h.browser_page() as (_, page, _):
        sdk = admin.login_ui(page)
        assert str(sdk["erpUrl"]).endswith("/app")
        erp_links = page.locator('a[href="/app"], a[href$="/app"]')
        assert erp_links.count() >= 1, "Expected prominent direct link to /app on /admin"

    r_app = h.new_client().get("/app")
    assert r_app.status == 200
    assert "noindex" in r_app.header("x-robots-tag").lower()
    assert 'id="appTitle"' in r_app.text


# ==============================================================================
# Feature F9 — Interactive 6-Step PADI Diving Courses Journey Infographic (6 Tests)
# ==============================================================================
def test_f9_t1_01(h: E2EHarness) -> None:
    c = h.new_client()
    for path in (
        "/",
        "/diving-courses-sharm-el-sheikh",
        "/padi-course-bundles-sharm-el-sheikh",
        "/services",
    ):
        r = c.get(path)
        assert r.status == 200, f"GET {path} returned {r.status}"
        assert 'id="padi-courses-journey"' in r.text and "data-courses-journey" in r.text, (
            f"Missing #padi-courses-journey[data-courses-journey] on {path}"
        )
        if path == "/services":
            idx_sec = r.text.find('id="padi-courses"')
            idx_jrn = r.text.find('id="padi-courses-journey"')
            assert idx_sec != -1 and idx_jrn > idx_sec, (
                "Expected #padi-courses-journey inside section#padi-courses on /services"
            )


def test_f9_t1_02(h: E2EHarness) -> None:
    with h.browser_page() as (_, page, _):
        page.goto(f"{h.base_url}/diving-courses-sharm-el-sheikh", wait_until="domcontentloaded")
        steps = page.evaluate(
            """() => Array.from(document.querySelectorAll('#padi-courses-journey ol.padi-journey__list > li.padi-step')).map(li => {
                const book = li.querySelector('[data-book-now]');
                const priceEl = li.querySelector('.padi-step__price .price[data-eur], .price[data-eur]');
                const addons = Array.from(li.querySelectorAll('a.padi-addon-pill')).map(a => a.textContent.trim());
                return {
                    stage: li.getAttribute('data-journey-stage'),
                    cls: li.className,
                    id: book ? book.getAttribute('data-id') : null,
                    eur: priceEl ? priceEl.getAttribute('data-eur') : null,
                    text: li.textContent,
                    addons,
                };
            })"""
        )
        assert len(steps) == 6, f"Expected 6 chronological PADI steps, got {len(steps)}"
        expected = [
            ("beg", "dsd", "85", "12m"),
            ("beg", "scuba-diver", "250", "12m"),
            ("beg", "owd", "400", "18m"),
            ("adv", "aowd", "350", "30m"),
            ("adv", "rescue", "394", "30m"),
            ("adv", "divemaster", "850", "40m"),
        ]
        for idx, (st_stage, st_id, st_eur, depth) in enumerate(expected):
            actual = steps[idx]
            assert actual["stage"] == st_stage, f"Step {idx + 1} stage mismatch: {actual}"
            assert actual["id"] == st_id, f"Step {idx + 1} catalog ID mismatch: {actual}"
            assert actual["eur"] == st_eur, f"Step {idx + 1} EUR price mismatch: {actual}"
            assert depth in actual["text"], f"Step {idx + 1} missing depth {depth}"

        # Verify add-on pills (€30, €70 on Step 1; €100 on Step 2; €145 Nitrox on Step 4; €143 EFR on Step 5)
        assert len(steps[0]["addons"]) >= 2
        assert any("145" in a for a in steps[3]["addons"]), f"Step 4 missing €145 Nitrox pill: {steps[3]['addons']}"
        assert any("143" in a for a in steps[4]["addons"]), f"Step 5 missing €143 EFR pill: {steps[4]['addons']}"


def test_f9_t1_03(h: E2EHarness) -> None:
    c = h.new_client()
    with h.browser_page() as (_, page, _):
        page.goto(f"{h.base_url}/diving-courses-sharm-el-sheikh", wait_until="domcontentloaded")
        for step_num in range(1, 7):
            det = page.locator(f'a.padi-btn--details[data-placement="journey_step{step_num}_details"]')
            bk = page.locator(f'a[data-book-now][data-placement="journey_step{step_num}_book"]')
            assert det.count() == 1, f"Missing Course Details button on Step {step_num}"
            assert bk.count() == 1, f"Missing Book Now button on Step {step_num}"
            href = det.get_attribute("href") or ""
            assert "/courses/" in href
            r_det = c.get(href)
            assert r_det.status == 200, f"Step {step_num} Course Details link {href} returned {r_det.status}"

        combos = page.evaluate(
            """() => Array.from(document.querySelectorAll('.padi-combo .padi-combo__card')).map(card => ({
                id: card.querySelector('[data-book-now]')?.getAttribute('data-id'),
                eur: card.querySelector('.padi-combo__price .price[data-eur]')?.getAttribute('data-eur'),
                hasDetails: Boolean(card.querySelector('a.padi-btn--details')),
            }))"""
        )
        expected_combos = [
            ("bundle-super", "400"),
            ("bundle-stars", "500"),
            ("bundle-mega", "600"),
            ("bundle-heros", "750"),
        ]
        assert len(combos) == 4, f"Expected 4 combo bundle cards, got {len(combos)}"
        for idx, (bid, beur) in enumerate(expected_combos):
            assert combos[idx]["id"] == bid and combos[idx]["eur"] == beur and combos[idx]["hasDetails"]


def test_f9_t1_04(h: E2EHarness) -> None:
    c = h.new_client()
    en_html = c.get("/services").text
    assert 'id="padi-courses-journey"' in en_html, "Missing #padi-courses-journey on /services"

    en_title_m = re.search(r'class="padi-journey__title"[^>]*>([^<]+)<', en_html)
    en_title = en_title_m.group(1).strip() if en_title_m else ""

    for lg in ALL_LANGS:
        for base_route in ("/diving-courses-sharm-el-sheikh", "/services"):
            route = base_route if lg == "en" else f"/{lg}{base_route}"
            r = c.get(route)
            assert r.status == 200, f"GET {route} returned {r.status}"
            assert 'id="padi-courses-journey"' in r.text, f"Missing #padi-courses-journey on {route}"
            if lg == "ar":
                assert 'lang="ar"' in r.text and 'dir="rtl"' in r.text
            if lg != "en":
                m_t = re.search(r'class="padi-journey__title"[^>]*>([^<]+)<', r.text)
                assert m_t and m_t.group(1).strip() != en_title, (
                    f"Expected localized .padi-journey__title on {route}, got {m_t.group(1) if m_t else None!r}"
                )
                assert f"/{lg}/courses/" in r.text


def test_f9_t1_05(h: E2EHarness) -> None:
    with h.browser_page() as (_, page, diag):
        page.goto(f"{h.base_url}/services#padi-courses", wait_until="domcontentloaded")
        jrn = page.locator("#padi-courses [data-courses-journey]")
        assert jrn.count() == 1, "Expected #padi-courses [data-courses-journey] on /services"

        jrn.locator('[data-journey-filter="beg"]').click()
        vis_beg = jrn.evaluate(
            """el => Array.from(el.querySelectorAll('li.padi-step')).map(li => !li.hidden)"""
        )
        assert vis_beg == [True, True, True, False, False, False], f"Unexpected beg filter state: {vis_beg}"
        assert jrn.locator('[data-journey-filter="beg"]').get_attribute("aria-selected") == "true"

        jrn.locator('[data-journey-filter="adv"]').click()
        vis_adv = jrn.evaluate(
            """el => Array.from(el.querySelectorAll('li.padi-step')).map(li => !li.hidden)"""
        )
        assert vis_adv == [False, False, False, True, True, True], f"Unexpected adv filter state: {vis_adv}"

        jrn.locator('[data-journey-filter="all"]').click()
        vis_all = jrn.evaluate(
            """el => Array.from(el.querySelectorAll('li.padi-step')).map(li => !li.hidden)"""
        )
        assert vis_all == [True] * 6
        assert not diag.page_errors


def test_f9_t1_06(h: E2EHarness) -> None:
    with h.browser_page() as (_, page, _):
        page.goto(f"{h.base_url}/services", wait_until="domcontentloaded")
        styles = page.evaluate(
            """() => {
                const j = document.querySelector('#padi-courses [data-courses-journey]');
                if (!j) return null;
                const cs = getComputedStyle(j);
                const step = j.querySelector('.padi-step');
                const stepCs = step ? getComputedStyle(step) : null;
                return {
                    width: j.offsetWidth,
                    height: j.offsetHeight,
                    position: cs.position,
                    overflow: cs.overflow,
                    bgImage: cs.backgroundImage,
                    stepDisplay: stepCs ? stepCs.display : null,
                };
            }"""
        )
        assert styles is not None, "Missing #padi-courses [data-courses-journey] on /services"
        assert styles["width"] > 200 and styles["height"] > 200
        assert styles["position"] == "relative", (
            f"Expected .padi-journey position=='relative' in base.min.css, got {styles['position']!r}"
        )
        assert styles["overflow"] == "hidden", f"Expected overflow=='hidden', got {styles['overflow']!r}"
        assert "gradient" in styles["bgImage"], f"Expected gradient background, got {styles['bgImage']!r}"
        assert styles["stepDisplay"] == "grid", f"Expected .padi-step display=='grid', got {styles['stepDisplay']!r}"


# ==============================================================================
# Feature F10 — Per-Trip FAQPage + /faq + #upgrades + Search_Terms + Sitemap/LLMs (6 Tests)
# ==============================================================================
def test_f10_t1_01(h: E2EHarness) -> None:
    c = h.new_client()
    for base_path in (
        "/courses/padi-open-water-diver-sharm-el-sheikh",
        "/tours/white-island-ras-mohammed-boat-trip",
    ):
        for lg in ALL_LANGS:
            path = base_path if lg == "en" else f"/{lg}{base_path}"
            r = c.get(path)
            assert r.status == 200, f"GET {path} returned {r.status}"
            assert 'id="faq"' in r.text
            summaries = re.findall(
                r'<details[^>]*class="[^"]*faq__item[^"]*"[^>]*>\s*<summary[^>]*>(.*?)</summary>',
                r.text,
                re.S,
            )
            assert len(summaries) >= 6, f"Expected >= 6 per-trip FAQs on {path}, got {len(summaries)}"
            assert re.search(r'<details[^>]*class="[^"]*faq__item[^"]*"[^>]*open', r.text), (
                f"Expected first <details> open on {path}"
            )
            faq_nodes = [n for n in extract_json_ld_nodes(r.text) if node_has_type(n, "FAQPage")]
            assert faq_nodes, f"Missing FAQPage JSON-LD on {path}"
            entities = faq_nodes[0].get("mainEntity") or []
            assert len(entities) == len(summaries), (
                f"1:1 FAQPage JSON-LD mismatch on {path}: {len(entities)} schema vs {len(summaries)} HTML"
            )


def test_f10_t1_02(h: E2EHarness) -> None:
    with h.browser_page() as (_, page, _):
        for slug_path, self_id in (
            ("/courses/padi-open-water-diver-sharm-el-sheikh", "owd"),
            ("/tours/quick-discover-scuba-diving-house-reef", "dsd-quick-reef"),
            ("/tours/2-dives-boat-or-shore-sharm-el-sheikh", "dive-2"),
            ("/tours/white-island-ras-mohammed-boat-trip", "snork-ras-adult"),
            ("/tours/private-speedboat-snorkeling-1-hour-sharm", "speed-1h"),
        ):
            page.goto(f"{h.base_url}{slug_path}", wait_until="domcontentloaded")
            cards = page.evaluate(
                """() => Array.from(document.querySelectorAll('section#upgrades article.pcard--upgrade')).map(el => ({
                    id: el.querySelector('[data-book-now]')?.getAttribute('data-id'),
                    hasBadge: Boolean(el.querySelector('.pcard__badge--upgrade')),
                    hasDetails: Boolean(el.querySelector('a[data-placement="upgrade_details"]')),
                    hasBook: Boolean(el.querySelector('a[data-placement="upgrade_quickbook"]')),
                    hasWa: Boolean(el.querySelector('a[data-placement="upgrade_card_wa"]')),
                }))"""
            )
            assert len(cards) == 4, f"Expected 4 upgrade cards on {slug_path}, got {len(cards)}"
            for card in cards:
                assert card["id"] != self_id, f"Self-linking upgrade card {self_id} on {slug_path}"
                assert card["hasBadge"] and card["hasDetails"] and card["hasBook"] and card["hasWa"]


def test_f10_t1_03(h: E2EHarness) -> None:
    c = h.new_client()
    for lg in ALL_LANGS:
        path = "/faq" if lg == "en" else f"/{lg}/faq"
        r = c.get(path)
        assert r.status == 200, f"GET {path} returned {r.status}"
        assert "data-faq-hub" in r.text
        for cat in ("pricing", "pickup", "beginners", "courses", "certified", "equipment"):
            assert f'data-faq-section="{cat}"' in r.text, f"Missing FAQ category {cat} on {path}"

        faq_nodes = [n for n in extract_json_ld_nodes(r.text) if node_has_type(n, "FAQPage")]
        assert faq_nodes, f"Missing FAQPage JSON-LD on {path}"
        entities = faq_nodes[0].get("mainEntity") or []
        assert len(entities) >= 26, (
            f"Expected >= 26 Q&As on {path} (24 baseline + 2 Search_Terms clusters), got {len(entities)}"
        )

        # Cluster 1: Winter / December water temp (22–24°C + 5mm wetsuit)
        assert ("22" in r.text and "24" in r.text) and (
            "5mm" in r.text or "5 mm" in r.text or "5 мм" in r.text or "5 مم" in r.text
        ), f"Missing Winter 22-24C / 5mm wetsuit Search_Terms cluster on {path}"

        # Cluster 2: Reef sharks + Million Hope / Dunraven wrecks
        low = r.text.lower()
        assert "dunraven" in low or "دانرافن" in r.text, f"Missing Dunraven wreck FAQ cluster on {path}"
        if lg == "ar":
            assert "الغرقانة" in r.text, "Expected Arabic Million Hope ('منطقة الغرقانة') in /ar/faq"
        else:
            assert "million hope" in low, f"Expected Million Hope wreck mention on {path}"


def test_f10_t1_04(h: E2EHarness) -> None:
    queries = (
        "Pickalbatros Luxury Suites",
        "Swissotel",
        "Edge by Rotana",
        "Charmillion Sea Club",
        "Dreams Vacation",
        "Sharks Bay Oasis",
        "Eden Rock",
        "Aida Hotel",
        "Falcon Hills",
        "Dive Inn",
        "Diar El Rabwa",
    )
    with h.browser_page() as (_, page, _):
        page.goto(f"{h.base_url}/faq", wait_until="domcontentloaded")
        inp = page.locator("[data-hotel-checker] input[data-hc-input]").first
        res = page.locator("[data-hotel-checker] [data-hc-result]").first
        for q in queries:
            inp.fill("")
            inp.fill(q)
            inp.dispatch_event("input")
            page.wait_for_timeout(80)
            info = res.evaluate(
                """el => ({
                    hidden: el.hidden,
                    hotel: el.querySelector('[data-hc-hotel]')?.textContent?.trim() || '',
                    zone: el.querySelector('[data-hc-zname]')?.textContent?.trim() || '',
                    pickup: el.querySelector('[data-hc-pickup]')?.textContent?.trim() || '',
                })"""
            )
            assert not info["hidden"] and info["zone"] and info["pickup"], (
                f"Search_Terms hotel {q!r} did not resolve a pickup zone in [data-hotel-checker]: {info!r}"
            )
            assert q.split()[0].lower() in info["hotel"].lower() or "rotana" in info["hotel"].lower() or "sea beach" in info["hotel"].lower() or "swiss" in info["hotel"].lower(), (
                f"Hotel checker matched wrong hotel for {q!r}: {info!r}"
            )


def test_f10_t1_05(h: E2EHarness) -> None:
    r = h.new_client().get("/sitemap.xml")
    assert r.status == 200
    assert "xml" in r.header("content-type").lower()
    root = ET.fromstring(r.text)
    ns_sm = "{http://www.sitemaps.org/schemas/sitemap/0.9}"
    ns_xh = "{http://www.w3.org/1999/xhtml}"
    urls = root.findall(f"{ns_sm}url")
    assert len(urls) >= 840, f"Expected >= 840 <url> entries in sitemap.xml, got {len(urls)}"

    locs: list[str] = []
    for u in urls:
        loc = u.findtext(f"{ns_sm}loc") or ""
        locs.append(loc)
        assert ".php" not in loc, f"Non-clean .php URL leaked into sitemap.xml: {loc}"
        for forbidden in ("/admin", "/app", "/check-in", "/thank-you"):
            assert not loc.endswith(forbidden) and f"{forbidden}/" not in loc, (
                f"Noindex route {forbidden} leaked into sitemap.xml: {loc}"
            )
        alts = u.findall(f"{ns_xh}link")
        hreflangs = {a.attrib.get("hreflang") for a in alts}
        assert hreflangs == set(ALL_LANGS) | {"x-default"}, f"Incomplete hreflang set on {loc}: {hreflangs}"

    assert any(l.endswith("/faq") for l in locs)
    assert any(l.endswith("/ar/faq") for l in locs)


def test_f10_t1_06(h: E2EHarness) -> None:
    c = h.new_client()
    endpoints = [
        ("/llms.txt", "en"),
        ("/.well-known/llms.txt", "en"),
        ("/llms-full.txt", "en"),
    ]
    for lg in ("ru", "it", "pl", "de", "fr", "ar", "zh"):
        endpoints.append((f"/{lg}/llms.txt", lg))
        endpoints.append((f"/{lg}/llms-full.txt", lg))

    for ep, exp_lang in endpoints:
        r = c.get(ep, follow_redirects=False)
        assert r.status == 200, f"GET {ep} returned {r.status}"
        assert "text/plain" in r.header("content-type").lower()
        assert r.header("content-language").lower().startswith(exp_lang)
        assert "ChIJ75cBQp5LUxQRMjrNYQx93g0" in r.text
        assert "3,270" in r.text or "3.270" in r.text or "3 270" in r.text

    # Verify Arabic base & overlay alignment (8 languages, zero stale '7 لغات')
    for ar_path in ("/ar/", "/ar/about", "/ar/gallery"):
        r_ar = c.get(ar_path)
        assert r_ar.status == 200
        assert "7 لغات" not in r_ar.text, f"Stale '7 لغات' found on {ar_path}"
    ar_lang_php = (h.repo_root / "lang" / "ar.php").read_text(encoding="utf-8")
    assert "7 لغات" not in ar_lang_php, "Stale 'ندرب بـ 7 لغات' still present in lang/ar.php"


# ==============================================================================
# Feature F11 — Asset Minification, PHP Lints, Cutover Smoke & Git Hygiene (5 Tests)
# ==============================================================================
def test_f11_t1_01(h: E2EHarness) -> None:
    php_files: list[Path] = []
    for p in h.repo_root.rglob("*.php"):
        if ".git" in p.parts:
            continue
        php_files.append(p)

    assert len(php_files) >= 40
    failures: list[str] = []
    for pf in sorted(php_files):
        proc = subprocess.run(["php", "-l", str(pf)], capture_output=True, text=True, check=False)
        if proc.returncode != 0:
            failures.append(f"{pf.relative_to(h.repo_root)}: {proc.stdout.strip()} {proc.stderr.strip()}")
    assert not failures, "PHP syntax errors found:\n" + "\n".join(failures)


def test_f11_t1_02(h: E2EHarness) -> None:
    required_files = [
        "assets/css/main.min.css",
        *(f"assets/css/dist/{k}.min.css" for k in ("home", "hub", "prices", "item", "sites", "gallery", "about", "base")),
        *(f"assets/js/dist/{k}.min.js" for k in ("home", "prices", "item", "sites", "gallery", "base", "full")),
        "assets/css/admin.css",
        "assets/js/admin_core.js",
    ]
    for rel in required_files:
        fp = h.repo_root / rel
        assert fp.is_file() and fp.stat().st_size > 100, f"Missing or empty asset bundle: {rel}"

    base_css = (h.repo_root / "assets" / "css" / "dist" / "base.min.css").read_text(encoding="utf-8")
    for token in (".padi-journey", ".faq-hub__search", ".hcheck"):
        assert token in base_css, f"Expected {token!r} inside assets/css/dist/base.min.css"


def test_f11_t1_03(h: E2EHarness) -> None:
    # Copy build_perf_assets.py + assets/css + assets/js into a hermetic TMPDIR sandbox and verify committed dist/ matches fresh build!
    with tempfile.TemporaryDirectory(prefix="sc_asset_check_", dir=str(h.tmp_root)) as tmp_d:
        sandbox = Path(tmp_d)
        (sandbox / "docs").mkdir(parents=True)
        shutil.copy2(h.repo_root / "docs" / "build_perf_assets.py", sandbox / "docs" / "build_perf_assets.py")
        shutil.copytree(h.repo_root / "assets" / "css", sandbox / "assets" / "css")
        shutil.copytree(h.repo_root / "assets" / "js", sandbox / "assets" / "js")

        proc = subprocess.run(
            ["python3", str(sandbox / "docs" / "build_perf_assets.py")],
            cwd=str(sandbox),
            capture_output=True,
            text=True,
            check=False,
        )
        err_last = (proc.stderr.strip().splitlines() or ["unknown error"])[-1]
        assert proc.returncode == 0, (
            f"docs/build_perf_assets.py exited {proc.returncode} in sandbox: {err_last}"
        )

        all_bundles = (
            "assets/css/main.min.css",
            *(
                f"assets/css/dist/{k}.min.css"
                for k in ("home", "hub", "prices", "item", "sites", "gallery", "about", "base")
            ),
            *(
                f"assets/js/dist/{k}.min.js"
                for k in ("home", "prices", "item", "sites", "gallery", "base", "full")
            ),
        )
        for rel in all_bundles:
            committed = (h.repo_root / rel).read_bytes()
            rebuilt = (sandbox / rel).read_bytes()
            assert committed == rebuilt, (
                f"Committed bundle {rel} is out of sync with build_perf_assets.py! Re-run python3 docs/build_perf_assets.py"
            )


def test_f11_t1_04(h: E2EHarness) -> None:
    assert not (h.repo_root / ".agents").exists(), ".agents/ directory MUST NOT exist inside git repo"

    ls_proc = subprocess.run(
        ["git", "-C", str(h.repo_root), "ls-files"],
        capture_output=True,
        text=True,
        check=True,
    )
    tracked = set(ls_proc.stdout.splitlines())
    assert "config/secrets.php" not in tracked, "config/secrets.php MUST NEVER be tracked in git"
    assert "config/secrets.example.php" in tracked, "config/secrets.example.php MUST be tracked in git"
    for tr in tracked:
        assert not tr.startswith("storage/cms/"), f"CMS runtime file tracked in git: {tr}"
        assert not tr.startswith(".agents/"), f".agents file tracked in git: {tr}"

    erp_demo_root = h.repo_root.parent / "sea-college-erp-demo"
    if (erp_demo_root / ".git").exists():
        assert not (erp_demo_root / ".agents").exists(), (
            ".agents/ directory MUST NOT exist inside sea-college-erp-demo git repo"
        )
        erp_ls = subprocess.run(
            ["git", "-C", str(erp_demo_root), "ls-files"],
            capture_output=True,
            text=True,
            check=True,
        )
        for tr_erp in erp_ls.stdout.splitlines():
            assert not tr_erp.startswith(".agents/"), (
                f".agents file tracked in sea-college-erp-demo git: {tr_erp}"
            )

    example_txt = (h.repo_root / "config" / "secrets.example.php").read_text(encoding="utf-8")
    assert "$2y$" not in example_txt, "config/secrets.example.php MUST NOT contain a bcrypt password hash"


def test_f11_t1_05(h: E2EHarness) -> None:
    c = h.new_client()
    for ok_route in ("/", "/services", "/prices", "/guides", "/gallery", "/faq", "/about", "/contact"):
        assert c.get(ok_route, follow_redirects=False).status == 200

    for old_path, new_suffix in (
        ("/prices.php?gclid=Cutover1", "/prices?gclid=Cutover1"),
        ("/en/faq?gclid=Cutover2", "/faq?gclid=Cutover2"),
        ("/about-us?gclid=Cutover3", "/about?gclid=Cutover3"),
    ):
        r301 = c.get(old_path, follow_redirects=False)
        assert r301.status == 301 and r301.header("location").endswith(new_suffix)

    for blocked in (
        "/config/site_config.php",
        "/storage/live_prices.json",
        "/.env.template",
        "/docs/architecture_governance.md",
        "/storage/cms/cms.sqlite3",
    ):
        assert c.get(blocked, follow_redirects=False).status == 403, f"Expected 403 on {blocked}"

    assert c.get("/tours/non-existent-slug-xyz-999", follow_redirects=False).status == 404


TIER1_F6_F11_TESTS: list[TestSpec] = [
    TestSpec("F6-T1-01", 1, "F6", "Upload 1200x800 JPEG generates .webp and -480w.webp via PHP GD with purge header", test_f6_t1_01),
    TestSpec("F6-T1-02", 1, "F6", "Upload RGBA PNG and native WebP generates accessible .webp + -480w.webp derivatives", test_f6_t1_02),
    TestSpec("F6-T1-03", 1, "F6", "Assigning uploaded image to catalog item renders responsive sc_picture() WebP srcset", test_f6_t1_03),
    TestSpec("F6-T1-04", 1, "F6", "Fleet album (oceano) and team member edits render on /gallery and /ar/gallery", test_f6_t1_04),
    TestSpec("F6-T1-05", 1, "F6", "Per-item gallery photo and video poster assignment updates item.php", test_f6_t1_05),
    TestSpec("F7-T1-01", 1, "F7", "Baseline 3,270 review count and 4.9 rating render across 8 languages and JSON-LD", test_f7_t1_01),
    TestSpec("F7-T1-02", 1, "F7", "Manual review_count override (3315) dynamically updates KPIs, JSON-LD, and 8-lang copy", test_f7_t1_02),
    TestSpec("F7-T1-03", 1, "F7", "1-click Google Places sync (ChIJ75cBQp5LUxQRMjrNYQx93g0) completes gracefully >= 3270", test_f7_t1_03),
    TestSpec("F7-T1-04", 1, "F7", "Adding featured 5-star guest review in /admin renders quote on public homepage", test_f7_t1_04),
    TestSpec("F7-T1-05", 1, "F7", "6-zone hotel pickup CRUD adds resort and updates pickup window across public widgets", test_f7_t1_05),
    TestSpec("F8-T1-01", 1, "F8", "NAP contact, WhatsApp number, email, and social link updates propagate sitewide", test_f8_t1_01),
    TestSpec("F8-T1-02", 1, "F8", "Analytics/ad pixel ID updates and enable/disable toggles reflect in consented <head>", test_f8_t1_02),
    TestSpec("F8-T1-03", 1, "F8", "Secret tokens are masked in GET API and updated atomically in SC_SECRETS_FILE", test_f8_t1_03),
    TestSpec("F8-T1-04", 1, "F8", "Unified Inbox displays booking leads, check-ins, WA clicks, and Lara logs with CSV export", test_f8_t1_04),
    TestSpec("F8-T1-05", 1, "F8", "/admin exposes prominent direct link to /app (erp-app.php) returning 200 OK", test_f8_t1_05),
    TestSpec("F9-T1-01", 1, "F9", "6-Step PADI Courses Journey renders on /, courses hub, bundles hub, and /services#padi-courses", test_f9_t1_01),
    TestSpec("F9-T1-02", 1, "F9", "Chronological 6-step sequence, EUR prices (€85..€850), depths, and add-on pills match spec", test_f9_t1_02),
    TestSpec("F9-T1-03", 1, "F9", "Every step and all 4 Combo Bundle cards expose working Course Details and Book Now CTAs", test_f9_t1_03),
    TestSpec("F9-T1-04", 1, "F9", "PADI Courses Journey localizes across all 8 languages and RTL on hubs and /services", test_f9_t1_04),
    TestSpec("F9-T1-05", 1, "F9", "Playwright stage filter tabs (all / beg / adv) toggle steps 1-3 vs 4-6 on /services", test_f9_t1_05),
    TestSpec("F9-T1-06", 1, "F9", "Playwright computed styles verify .padi-journey CSS is bundled into base.min.css on /services", test_f9_t1_06),
    TestSpec("F10-T1-01", 1, "F10", "Per-trip #faq accordion and 1:1 FAQPage JSON-LD render across all 8 languages", test_f10_t1_01),
    TestSpec("F10-T1-02", 1, "F10", "Per-trip #upgrades Related Trips renders 4 non-self cards with badges and CTAs", test_f10_t1_02),
    TestSpec("F10-T1-03", 1, "F10", "Standalone /faq Hub includes >= 26 Q&As + Winter 22-24C & Sharks/Million Hope/Dunraven clusters in 8 langs", test_f10_t1_03),
    TestSpec("F10-T1-04", 1, "F10", "All 11 Search_Terms Sharm hotels resolve pickup zones in [data-hotel-checker] on /faq", test_f10_t1_04),
    TestSpec("F10-T1-05", 1, "F10", "sitemap.xml serves >= 840 clean URLs with 9 hreflangs and excludes .php and /admin", test_f10_t1_05),
    TestSpec("F10-T1-06", 1, "F10", "llms.txt and llms-full.txt serve all 8 languages + .well-known and aligned ar.php", test_f10_t1_06),
    TestSpec("F11-T1-01", 1, "F11", "Zero PHP syntax errors (php -l) across all repository PHP files", test_f11_t1_01),
    TestSpec("F11-T1-02", 1, "F11", "All route-split CSS/JS bundles + admin.css/admin_core.js exist and base.min.css has .padi-journey", test_f11_t1_02),
    TestSpec("F11-T1-03", 1, "F11", "docs/build_perf_assets.py rebuild produces byte-identical bundles to committed dist/", test_f11_t1_03),
    TestSpec("F11-T1-04", 1, "F11", "Git hygiene check confirms secrets, runtime CMS files, and .agents are untracked", test_f11_t1_04),
    TestSpec("F11-T1-05", 1, "F11", "Cutover smoke matrix verifies 200 clean routes, 301 gclid preservation, 403 blocks, and 404", test_f11_t1_05),
]
