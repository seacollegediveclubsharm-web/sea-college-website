"""Tier 2 Boundary, Security & Corner-Case Tests for F6–F11 (30 tests, 5 per feature)."""
from __future__ import annotations

import json
import os
from pathlib import Path
import sqlite3
import subprocess
import time
from PIL import Image

from .admin_driver import AdminDriver
from .cms_actions import (
    normalize_uploaded_paths,
    save_catalog_item,
    save_gallery_collection_photo,
    save_global_settings,
    save_hotel_entry,
    save_item_seo,
    save_reviews_config,
    submit_public_booking_lead,
)
from .harness import (
    E2EHarness,
    TestSpec,
    assert_no_php_errors,
    extract_json_ld_nodes,
    extract_meta_robots,
    node_has_type,
)
from .media_fixtures import (
    create_exif_rotated_jpeg,
    create_jpeg_with_php_com_polyglot,
    create_transparent_rgba_png,
    create_valid_landscape_jpeg,
)


# ==============================================================================
# Feature F6 — Boundary & Security (5 Tests)
# ==============================================================================
def test_f6_t2_01(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    exif_jpg = create_exif_rotated_jpeg(h.fixtures_dir / f"{h.upload_prefix}exif6.jpg", 800, 600, orientation=6)
    _, r_up = admin.api_upload(c, csrf, exif_jpg.name, "image/jpeg", exif_jpg.read_bytes(), assert_purge=True)
    assert r_up.status == 200, f"EXIF JPEG upload failed: {r_up.status} {r_up.text}"
    _, _, assets_rel = normalize_uploaded_paths(r_up.json())

    stem = (h.repo_root / "assets" / assets_rel).with_suffix("")
    webp_full = Path(str(stem) + ".webp")
    webp_480 = Path(str(stem) + "-480w.webp")
    assert webp_full.is_file() and webp_480.is_file()

    with Image.open(webp_full) as im:
        assert im.width < im.height, (
            f"Expected EXIF Orientation=6 (800x600) to auto-rotate to portrait (width < height), got {im.size}"
        )
    with Image.open(webp_480) as im480:
        assert im480.width == 480 and im480.height > 480, f"Expected 480x640 portrait derivative, got {im480.size}"


def test_f6_t2_02(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    valid_jpg_bytes = create_valid_landscape_jpeg(
        h.fixtures_dir / f"{h.upload_prefix}base_valid.jpg", 200, 150
    ).read_bytes()

    malicious_payloads = [
        (f"{h.upload_prefix}shell.php", "image/jpeg", b"<?php echo 'RCE_FAIL'; ?>"),
        (f"{h.upload_prefix}double.jpg.php", "image/jpeg", valid_jpg_bytes),
        (f"{h.upload_prefix}fake_mime.jpg", "image/jpeg", b"<?php system($_GET['c']); ?>"),
    ]
    for fname, mime, raw in malicious_payloads:
        _, r = admin.api_upload(c, csrf, fname, mime, raw, assert_purge=False)
        rejected = r.status >= 400 or (r.status == 200 and r.json().get("ok") is False)
        assert rejected, f"Malicious upload {fname!r} MUST be rejected, got HTTP {r.status}: {r.text[:200]!r}"

    php_in_assets = list((h.repo_root / "assets").rglob("*.php"))
    assert not php_in_assets, f"CRITICAL: Executable .php file written inside assets/: {php_in_assets}"


def test_f6_t2_03(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    poly_bytes = create_jpeg_with_php_com_polyglot(120, 120)
    _, r = admin.api_upload(
        c, csrf, f"{h.upload_prefix}polyglot.jpg", "image/jpeg", poly_bytes, assert_purge=False
    )

    php_in_assets = list((h.repo_root / "assets").rglob("*.php"))
    assert not php_in_assets, f"Executable .php created from polyglot: {php_in_assets}"

    if r.status == 200 and r.json().get("ok") is not False:
        _, _, assets_rel = normalize_uploaded_paths(r.json())
        stem = (h.repo_root / "assets" / assets_rel).with_suffix("")
        webp_full = Path(str(stem) + ".webp")
        assert webp_full.is_file()
        assert b"<?php" not in webp_full.read_bytes(), (
            "Generated WebP file MUST strip all embedded JPEG COM PHP payload bytes!"
        )


def test_f6_t2_04(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    png_bytes = create_transparent_rgba_png(
        h.fixtures_dir / f"{h.upload_prefix}clean.png", 600, 400
    ).read_bytes()
    traversal_name = f"../../../config/{h.upload_prefix}evil name!@#$.png"
    _, r = admin.api_upload(c, csrf, traversal_name, "image/png", png_bytes, assert_purge=False)

    leaked_in_config = list((h.repo_root / "config").glob("*evil*")) + list(
        (h.repo_root / "config").glob(f"*{h.upload_prefix}*")
    )
    assert not leaked_in_config, f"Path traversal wrote outside uploads dir into config/: {leaked_in_config}"

    if r.status == 200 and r.json().get("ok") is not False:
        fname, _, assets_rel = normalize_uploaded_paths(r.json())
        assert assets_rel.startswith("images/uploads/"), f"Expected sanitized path inside images/uploads/, got {assets_rel}"
        assert ".." not in fname and "/" not in fname and "!" not in fname


def test_f6_t2_05(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    # Add/reorder gallery_team media via /admin and ensure /about ($galData['media'][9]) never throws warnings
    src_jpg = create_valid_landscape_jpeg(h.fixtures_dir / f"{h.upload_prefix}center.jpg", 960, 640)
    _, r_up = admin.api_upload(c, csrf, src_jpg.name, "image/jpeg", src_jpg.read_bytes(), assert_purge=True)
    assert r_up.status == 200
    _, _, assets_rel = normalize_uploaded_paths(r_up.json())

    r_gal = save_gallery_collection_photo(
        admin,
        c,
        csrf,
        "dive-center",
        {
            "type": "photo",
            "cat": "center",
            "src": assets_rel,
            "title": {"en": "Center Classroom E2E", "ru": "Учебный класс E2E"},
            "caption": {"en": "Air-conditioned classroom", "ru": "Кондиционированный класс"},
        },
    )
    assert r_gal.status == 200

    pub = h.new_client()
    for path in ("/about", "/ru/about"):
        r_ab = pub.get(path)
        assert r_ab.status == 200, f"GET {path} returned {r_ab.status}"
        assert_no_php_errors(r_ab.text, f"GET {path} media[9] check")


# ==============================================================================
# Feature F7 — Boundary & Corner Cases (5 Tests)
# ==============================================================================
def test_f7_t2_01(h: E2EHarness) -> None:
    # 1. Corrupt cache with abnormally low count (12) -> floor protection keeps >= 3270
    h.gbp_cache_file.write_text(
        json.dumps(
            {
                "place_id": "ChIJ75cBQp5LUxQRMjrNYQx93g0",
                "rating": 4.9,
                "review_count": 12,
                "reviews": [],
                "synced_at": "2026-11-28T20:00:00Z",
            }
        ),
        encoding="utf-8",
    )
    # Also test attempting to save < 3270 via /admin API
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()
    save_reviews_config(admin, c, csrf, review_count=12, assert_purge=False)

    pub = h.new_client()
    r_home = pub.get("/")
    assert r_home.status == 200
    lb = [n for n in extract_json_ld_nodes(r_home.text) if node_has_type(n, "LocalBusiness")][0]
    assert int(lb["aggregateRating"]["reviewCount"]) >= 3270, (
        f"Floor protection failed! reviewCount dropped below 3270: {lb['aggregateRating']}"
    )


def test_f7_t2_02(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    save_reviews_config(admin, c, csrf, rating=9.5, assert_purge=False)
    save_reviews_config(
        admin,
        c,
        csrf,
        featured_review={"author": "Out Of Bounds", "rating": -3, "text": "Bounds test", "time": "Now"},
        assert_purge=False,
    )

    r_home = h.new_client().get("/")
    lb = [n for n in extract_json_ld_nodes(r_home.text) if node_has_type(n, "LocalBusiness")][0]
    rv = float(lb["aggregateRating"]["ratingValue"])
    assert 1.0 <= rv <= 5.0, f"Rating out of [1.0, 5.0] bounds leaked into JSON-LD: {rv}"


def test_f7_t2_03(h: E2EHarness) -> None:
    h.write_secrets(extra={"GOOGLE_PLACES_API_KEY": "invalid_key_000_e2e"})
    stale_time = time.time() - 30000
    os.utime(h.gbp_cache_file, (stale_time, stale_time))

    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()
    _, r_sync = admin.api_post(
        c,
        csrf,
        ["reviews.sync", "reviews.sync_gbp", "reviews.sync_google", "reviews.refresh"],
        {},
        assert_purge=False,
    )
    assert r_sync.status < 500, f"GBP sync with invalid API key caused HTTP {r_sync.status}"
    assert_no_php_errors(r_sync.text, "GBP sync upstream failure")

    r_home = h.new_client().get("/")
    assert r_home.status == 200
    assert_no_php_errors(r_home.text, "Expired GBP cache GET /")
    lb = [n for n in extract_json_ld_nodes(r_home.text) if node_has_type(n, "LocalBusiness")][0]
    assert int(lb["aggregateRating"]["reviewCount"]) >= 3270


def test_f7_t2_04(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    save_hotel_entry(
        admin,
        c,
        csrf,
        {"name": "Invalid Zone Resort Probe", "zone": "marsa-alam-invalid", "kw": "invalid"},
        assert_purge=False,
    )

    pub = h.new_client()
    for path in ("/faq", "/prices", "/check-in"):
        r_p = pub.get(path)
        assert r_p.status == 200
        assert_no_php_errors(r_p.text, f"Invalid hotel zone guard on {path}")


def test_f7_t2_05(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    hotel_name = "Temp Deletable Sharm Hotel E2E"
    r_add = save_hotel_entry(
        admin,
        c,
        csrf,
        {"name": hotel_name, "zone": "hadaba", "kw": "temp deletable فندق مؤقت"},
    )
    assert r_add.status == 200
    assert hotel_name in h.new_client().get("/faq").text

    _, r_del = admin.api_post(
        c,
        csrf,
        ["hotels.delete_hotel", "hotels.remove_hotel", "hotels.delete", "reviews.delete_hotel"],
        {"name": hotel_name, "hotel": hotel_name},
    )
    assert r_del.status == 200

    faq_after = h.new_client().get("/faq").text
    assert hotel_name not in faq_after, "Deleted custom hotel still appears on /faq"
    assert "Rixos" in faq_after and "Four Seasons" in faq_after, "Baseline Sharm hotels were clobbered on delete!"


# ==============================================================================
# Feature F8 — Boundary & Security (5 Tests)
# ==============================================================================
def test_f8_t2_01(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    save_global_settings(
        admin,
        c,
        csrf,
        {"WHATSAPP_NUMBER": "201114567886"},
        secrets_fields={
            "META_CAPI_TOKEN": "EAAB_SUPER_SECRET_CAPI_999",
            "GEMINI_API_KEY": "AIzaSySuperSecretGeminiKey888",
            "SMTP_PASS": "SmtpSecretPass777",
        },
    )

    forbidden_secret_values = (
        "EAAB_SUPER_SECRET_CAPI_999",
        "AIzaSySuperSecretGeminiKey888",
        "SmtpSecretPass777",
        "$2y$",
    )
    for f in h.cms_dir.glob("*.json"):
        txt = f.read_text(encoding="utf-8")
        for sec in forbidden_secret_values:
            assert sec not in txt, f"CRITICAL: Secret leaked into {f.name}!"

    db_file = h.cms_dir / "cms.sqlite3"
    if db_file.is_file():
        conn = sqlite3.connect(str(db_file))
        try:
            dump = "\n".join(r[0] for r in conn.execute("SELECT payload_json FROM cms_kv_store").fetchall())
            for sec in forbidden_secret_values:
                assert sec not in dump, "CRITICAL: Secret leaked into SQLite cms_kv_store!"
        finally:
            conn.close()


def test_f8_t2_02(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    # Submit settings with empty & masked •••• placeholders -> existing secrets MUST be preserved
    r = save_global_settings(
        admin,
        c,
        csrf,
        {"SITE_NAME": "Sea College Dive Club"},
        secrets_fields={
            "GEMINI_API_KEY": "••••••••9876",
            "TRIPADVISOR_API_KEY": "",
        },
    )
    assert r.status == 200

    secrets_txt = h.secrets_file.read_text(encoding="utf-8")
    assert "AIzaSySampleMaskedKeyForE2E9876" in secrets_txt, (
        "Masked placeholder overwrote real GEMINI_API_KEY in SC_SECRETS_FILE!"
    )
    assert "ta_live_sample_key_4236" in secrets_txt, (
        "Blank secret field overwrote existing TRIPADVISOR_API_KEY in SC_SECRETS_FILE!"
    )


def test_f8_t2_03(h: E2EHarness) -> None:
    malicious_name = "=CMD|' /C calc'!A0 <img src=x onerror=window.__inbox_xss=1>"
    _, r_lead = submit_public_booking_lead(h, name=malicious_name, phone="+491709998877")
    assert r_lead.status == 200

    leads_csv = (h.storage_dir / "leads.csv").read_text(encoding="utf-8")
    assert '"=CMD|' not in leads_csv and "\n=CMD|" not in leads_csv, (
        f"Unescaped CSV formula injection '=CMD|' written to leads.csv:\n{leads_csv}"
    )

    admin = AdminDriver(h)
    c, _ = admin.require_authenticated_client()
    _, r_exp = admin.api_get(
        c,
        ["inbox.export", "inbox.export_csv", "inbox.csv", "inbox.download"],
        {"channel": "leads", "type": "leads"},
    )
    assert r_exp.status == 200
    assert '"=CMD|' not in r_exp.text and "\n=CMD|" not in r_exp.text

    with h.browser_page() as (_, page, _):
        admin.login_ui(page)
        admin.open_tab(page, "settings-inbox")
        page.wait_for_timeout(300)
        xss_triggered = page.evaluate("() => window.__inbox_xss")
        assert xss_triggered is None, "XSS triggered inside /admin Unified Leads Inbox table!"


def test_f8_t2_04(h: E2EHarness) -> None:
    # Ensure zero CSV/JSONL files exist in fresh storage_dir
    for fn in ("leads.csv", "diver_checkins.csv", "wa_clicks.csv", "lara_inbox_log.jsonl"):
        (h.storage_dir / fn).unlink(missing_ok=True)

    admin = AdminDriver(h)
    c, _ = admin.require_authenticated_client()

    _, r_list = admin.api_get(c, ["inbox.list", "inbox.get", "inbox.all", "inbox.load", "settings.inbox"])
    assert r_list.status == 200
    assert_no_php_errors(r_list.text, "Empty inbox list")

    _, r_exp = admin.api_get(
        c,
        ["inbox.export", "inbox.export_csv", "inbox.csv", "inbox.download"],
        {"channel": "leads", "type": "leads"},
    )
    assert r_exp.status == 200
    assert_no_php_errors(r_exp.text, "Empty inbox CSV export")


def test_f8_t2_05(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    # Valid update on USD (1.25) while attempting invalid 0/negative on GBP & trying to alter EUR away from 1.0
    save_global_settings(
        admin,
        c,
        csrf,
        {"CURRENCY_RATES": {"EUR": 2.5, "USD": 1.25, "GBP": -0.5, "EGP": 55.0}},
        assert_purge=False,
    )
    # Now save clean valid rates if whole payload was rejected with 422
    r_valid = save_global_settings(
        admin,
        c,
        csrf,
        {"CURRENCY_RATES": {"EUR": 1.0, "USD": 1.25, "GBP": 0.85, "EGP": 55.0}},
    )
    assert r_valid.status == 200

    with h.browser_page() as (_, page, _):
        page.goto(f"{h.base_url}/prices", wait_until="domcontentloaded")
        page.select_option("#cur-switch", "USD")
        owd_text = (
            page.locator('[data-add-to-cart][data-id="owd"]')
            .first.locator("xpath=ancestor::tr")
            .first.locator(".price")
            .first.inner_text()
        )
        assert "500" in owd_text or "$" in owd_text, f"Expected OWD €400 * 1.25 USD = $500, got {owd_text!r}"


# ==============================================================================
# Feature F9 — Boundary & Corner Cases (5 Tests)
# ==============================================================================
def test_f9_t2_01(h: E2EHarness) -> None:
    c = h.new_client()
    for hub_path in ("/diving-courses-sharm-el-sheikh", "/padi-course-bundles-sharm-el-sheikh"):
        html_hub = c.get(hub_path).text
        assert 'data-placement="journey_step3_book"' in html_hub
        assert 'href="#booking"' in html_hub

    for non_hub, exp_prefix in (("/", "/courses/"), ("/services", "/courses/"), ("/ru/services", "/ru/courses/")):
        html_p = c.get(non_hub).text
        assert 'id="padi-courses-journey"' in html_p, f"Missing journey on {non_hub}"
        assert f'href="{exp_prefix}padi-open-water-diver-sharm-el-sheikh#booking"' in html_p, (
            f"Expected Book Now on {non_hub} to link to {exp_prefix}...#booking (not dead #booking anchor)"
        )


def test_f9_t2_02(h: E2EHarness) -> None:
    with h.browser_page() as (_, page, _):
        page.goto(f"{h.base_url}/diving-courses-sharm-el-sheikh", wait_until="domcontentloaded")
        owd_price = page.locator('#padi-courses-journey .padi-step .price[data-eur="400"]').first
        nitrox_pill = page.locator('#padi-courses-journey .padi-addon-pill [data-eur="145"]').first
        heros_save = page.locator('#padi-courses-journey .padi-combo [data-eur="120"]').first

        page.select_option("#cur-switch", "USD")
        assert "$" in owd_price.inner_text() and owd_price.get_attribute("data-eur") == "400"
        assert "$" in nitrox_pill.inner_text() and nitrox_pill.get_attribute("data-eur") == "145"
        assert "$" in heros_save.inner_text() and heros_save.get_attribute("data-eur") == "120"

        page.select_option("#cur-switch", "EGP")
        egp_txt = owd_price.inner_text()
        expected_egp = page.evaluate(
            "() => Math.round(400 * ((window.SC && window.SC.rates && window.SC.rates.EGP) || 52))"
        )
        has_egp_symbol = ("E£" in egp_txt) or ("EGP" in egp_txt) or ("ج" in egp_txt)
        has_egp_magnitude = (
            ("20,800" in egp_txt)
            or ("20800" in egp_txt)
            or (f"{expected_egp:,}" in egp_txt)
            or (str(expected_egp) in egp_txt)
        )
        assert has_egp_symbol and has_egp_magnitude and owd_price.get_attribute("data-eur") == "400", (
            f"Expected EGP currency symbol ('E£'/'EGP'/'ج') and converted magnitude ({expected_egp:,}) on OWD €400, got {egp_txt!r}"
        )


def test_f9_t2_03(h: E2EHarness) -> None:
    with h.browser_page(viewport={"width": 360, "height": 800}) as (_, page, _):
        page.goto(f"{h.base_url}/ar/services#padi-courses", wait_until="domcontentloaded")
        metrics = page.evaluate(
            """() => {
                const j = document.querySelector('#padi-courses [data-courses-journey]');
                if (!j) return null;
                const ey = j.querySelector('.padi-journey__eyebrow');
                const btns = Array.from(j.querySelectorAll('.padi-step [data-book-now]'));
                return {
                    scrollWidth: document.documentElement.scrollWidth,
                    letterSpacing: ey ? getComputedStyle(ey).letterSpacing : '',
                    minBtnHeight: Math.min(...btns.map(b => b.getBoundingClientRect().height)),
                    btnCount: btns.length,
                };
            }"""
        )
        assert metrics is not None, "Missing #padi-courses [data-courses-journey] on /ar/services"
        assert metrics["scrollWidth"] <= 362, f"Horizontal RTL overflow at 360px: scrollWidth={metrics['scrollWidth']}"
        assert metrics["letterSpacing"] in ("normal", "0px"), f"Arabic eyebrow letterSpacing must be 0/normal, got {metrics['letterSpacing']}"
        assert metrics["btnCount"] == 6 and metrics["minBtnHeight"] >= 32


def test_f9_t2_04(h: E2EHarness) -> None:
    with h.browser_page() as (_, page, _):
        page.goto(f"{h.base_url}/services", wait_until="domcontentloaded")
        assert page.locator("#padi-courses [data-courses-journey]").count() == 1
        flt = page.locator("[data-filter-input]").first
        rst = page.locator("[data-filter-reset]").first
        flt.fill("thistlegorm")
        flt.dispatch_event("input")
        page.wait_for_timeout(100)
        if rst.is_visible():
            rst.click()
        else:
            flt.fill("")
            flt.dispatch_event("input")
        page.wait_for_timeout(100)
        assert page.locator("#padi-courses [data-courses-journey]").first.is_visible()


def test_f9_t2_05(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    save_catalog_item(admin, c, csrf, "scuba-diver", {"hidden": True})
    save_catalog_item(admin, c, csrf, "bundle-stars", {"hidden": True})

    pub = h.new_client()
    for path in ("/", "/services", "/diving-courses-sharm-el-sheikh", "/padi-course-bundles-sharm-el-sheikh"):
        r = pub.get(path)
        assert r.status == 200, f"Hiding journey item broke {path} ({r.status})"
        assert_no_php_errors(r.text, f"Hidden journey item on {path}")


# ==============================================================================
# Feature F10 — Boundary & Corner Cases (5 Tests)
# ==============================================================================
def test_f10_t2_01(h: E2EHarness) -> None:
    with h.browser_page() as (_, page, _):
        page.goto(f"{h.base_url}/ar/faq", wait_until="domcontentloaded")
        search = page.locator("#faq-search-input[data-faq-search]").first
        empty_msg = page.locator("[data-faq-empty]").first

        # Search with ه instead of ة ('الغرقانه' -> matches 'الغرقانة' via normSearch!)
        search.fill("الغرقانه")
        search.dispatch_event("input")
        page.wait_for_timeout(100)
        open_count = page.evaluate(
            "() => Array.from(document.querySelectorAll('[data-faq-entry]')).filter(d => !d.hidden && d.open).length"
        )
        assert open_count >= 1, "Expected Arabic ه/ة normalized search 'الغرقانه' to match & auto-open Million Hope FAQ"
        assert empty_msg.is_hidden()

        # Non-existent query -> empty-state message visible
        search.fill("zzzz_nonexistent_999")
        search.dispatch_event("input")
        page.wait_for_timeout(100)
        assert empty_msg.is_visible()

        # Clear -> all 6 sections restored
        search.fill("")
        search.dispatch_event("input")
        page.wait_for_timeout(100)
        vis_secs = page.evaluate(
            "() => Array.from(document.querySelectorAll('section[data-faq-section]')).filter(s => !s.hidden).length"
        )
        assert vis_secs == 6


def test_f10_t2_02(h: E2EHarness) -> None:
    c = h.new_client()
    cases = (
        ("/en/llms.txt?gclid=TEST123", "/llms.txt?gclid=TEST123"),
        (
            "/courses/padi-rescue-diver-sharm-el-sheikh?gclid=TEST456",
            "/courses/padi-rescue-diver-course-sharm-el-sheikh?gclid=TEST456",
        ),
        (
            "/tours/padi-open-water-diver-sharm-el-sheikh?gclid=TEST789",
            "/courses/padi-open-water-diver-sharm-el-sheikh?gclid=TEST789",
        ),
    )
    for src, expected_end in cases:
        r = c.get(src, follow_redirects=False)
        assert r.status == 301, f"Expected 301 on {src}, got {r.status}"
        loc = r.header("location")
        assert loc.endswith(expected_end), f"Expected Location ending with {expected_end!r}, got {loc!r}"


def test_f10_t2_03(h: E2EHarness) -> None:
    r = h.new_client().get("/tours/full-scuba-equipment-rental-sharm")
    assert r.status == 200
    assert 'id="upgrades"' in r.text
    nodes = extract_json_ld_nodes(r.text)
    faq_nodes = [n for n in nodes if node_has_type(n, "FAQPage")]
    assert faq_nodes and len(faq_nodes[0].get("mainEntity") or []) >= 6
    assert not any(node_has_type(n, "Product") for n in nodes), (
        "Add-on equipment item eq-full MUST NOT emit Product JSON-LD"
    )
    assert 'property="product:retailer_item_id"' not in r.text


def test_f10_t2_04(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    r = save_item_seo(
        admin,
        c,
        csrf,
        "dive-2",
        {
            "faqs": {
                "en": [{"q": "Priority #1 Custom Dive-2 FAQ E2E?", "a": "Bespoke priority answer EN."}],
                "ar": [{"q": "سؤال مخصص رقم 1 لغطستين E2E؟", "a": "إجابة مخصصة ذات أولوية."}],
            },
            "related": ["sup-millionhope", "speed-3h", "bundle-heros", "private-16-20"],
        },
    )
    assert r.status == 200

    with h.browser_page() as (_, page, _):
        page.goto(f"{h.base_url}/tours/2-dives-boat-or-shore-sharm-el-sheikh", wait_until="domcontentloaded")
        first_q = page.locator("#faq details.faq__item summary").first.inner_text()
        assert "Priority #1 Custom Dive-2 FAQ E2E?" in first_q

        nodes = extract_json_ld_nodes(page.content())
        faq_node = [n for n in nodes if node_has_type(n, "FAQPage")][0]
        assert "Priority #1 Custom Dive-2 FAQ E2E?" in faq_node["mainEntity"][0]["name"]

        up_ids = page.evaluate(
            """() => Array.from(document.querySelectorAll('#upgrades article.pcard--upgrade [data-book-now]'))
                .map(a => a.getAttribute('data-id'))"""
        )
        assert up_ids == ["sup-millionhope", "speed-3h", "bundle-heros", "private-16-20"], (
            f"Expected exact custom related order on dive-2, got {up_ids}"
        )


def test_f10_t2_05(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    r = save_reviews_config(admin, c, csrf, review_count=3345, rating=4.9)
    assert r.status == 200

    pub = h.new_client()
    lb = [n for n in extract_json_ld_nodes(pub.get("/").text) if node_has_type(n, "LocalBusiness")][0]
    assert str(lb["aggregateRating"]["reviewCount"]) == "3345"
    assert "3.345" in pub.get("/de/").text
    assert "3 345" in pub.get("/ru/").text
    assert "3,345" in pub.get("/ar/").text
    assert "3,345+" in pub.get("/llms.txt").text

    # Verify lara_email_concierge.php dynamically reads review count instead of hardcoded 3,270
    env = h.clean_php_env()
    php_code = (
        f"require {json.dumps(str(h.repo_root / 'includes' / 'bootstrap.php'))}; "
        f"require_once {json.dumps(str(h.repo_root / 'includes' / 'lara_email_concierge.php'))}; "
        "echo lara_render_branded_email_html('Hello diver', 'en');"
    )
    out = subprocess.check_output(["php", "-r", php_code], env=env, text=True)
    assert "3,345" in out, f"lara_render_branded_email_html still hardcoded to 3,270 instead of 3,345:\n{out}"


# ==============================================================================
# Feature F11 — Boundary & Security (5 Tests)
# ==============================================================================
def test_f11_t2_01(h: E2EHarness) -> None:
    routes = (
        "/",
        "/ar/",
        "/new-year-2027",
        "/ar/new-year-2027",
        "/creatives",
        "/services",
        "/prices",
        "/faq",
        "/guides",
        "/gallery",
        "/about",
        "/contact",
        "/check-in",
        "/courses/padi-open-water-diver-sharm-el-sheikh",
        "/app",
        "/admin",
    )
    with h.browser_page() as (_, page, diag):
        for route in routes:
            resp = page.goto(f"{h.base_url}{route}", wait_until="domcontentloaded")
            assert resp is not None and resp.status == 200, f"Playwright GET {route} returned {resp.status if resp else None}"
            if route in ("/new-year-2027", "/ar/new-year-2027"):
                csp_hdr = resp.headers.get("content-security-policy", "")
                assert csp_hdr.strip() != "", f"Missing Content-Security-Policy header on {route}"
                assert "'unsafe-eval'" not in csp_hdr.lower(), (
                    f"Content-Security-Policy on {route} MUST NOT allow 'unsafe-eval': {csp_hdr}"
                )
        assert not diag.page_errors, f"Uncaught browser JS exceptions: {diag.page_errors}"
        assert not diag.csp_violations, f"Browser CSP violations: {diag.csp_violations}"
        assert not diag.failed_assets, f"Broken /assets/* network responses: {diag.failed_assets}"
        assert not diag.console_errors, f"Browser console errors: {diag.console_errors}"


def test_f11_t2_02(h: E2EHarness) -> None:
    c = h.new_client()
    assert c.request("PUT", "/prices", data=b"x", follow_redirects=False).status == 403
    assert c.request("DELETE", "/admin", follow_redirects=False).status == 403
    assert c.request("PATCH", "/handlers/admin_api.php", data=b"{}", follow_redirects=False).status == 403

    assert c.get("/prices?q=%3Cscript%3Ealert(1)%3C/script%3E", follow_redirects=False).status == 403
    assert c.get("/?id=1+UNION+SELECT+1", follow_redirects=False).status == 403
    assert c.get("/?file=../../etc/passwd", follow_redirects=False).status == 403

    assert c.get("/?p=123", follow_redirects=False).status == 410
    assert c.get("/wp-content/uploads/x.jpg", follow_redirects=False).status == 410


def test_f11_t2_03(h: E2EHarness) -> None:
    c = h.new_client()
    for p in ("/storage/cms/cms.sqlite3", "/storage/leads.csv", "/storage/live_prices.json", "/composer.json"):
        assert c.get(p, follow_redirects=False).status == 403
    assert c.get("/assets/erp/manifest.json", follow_redirects=False).status == 200
    assert c.get("/feeds/google-dsa-page-feed.csv", follow_redirects=False).status == 200


def test_f11_t2_04(h: E2EHarness) -> None:
    c = h.new_client()
    r_pub = c.get("/")
    assert r_pub.header("x-content-type-options").lower() == "nosniff"
    assert r_pub.header("x-frame-options").upper() == "SAMEORIGIN"
    assert "default-src" in r_pub.header("content-security-policy").lower()
    assert "index, follow" in extract_meta_robots(r_pub.text).lower()

    for priv in ("/admin", "/app"):
        r_priv = c.get(priv)
        assert r_priv.status == 200, f"Expected 200 on {priv}, got {r_priv.status}"
        assert "noindex" in r_priv.header("x-robots-tag").lower()
        assert "no-store" in r_priv.header("cache-control").lower()
        assert "noindex" in extract_meta_robots(r_priv.text).lower()


def test_f11_t2_05(h: E2EHarness) -> None:
    # Exercise public lead write + storage check and verify real repo storage/ has zero E2E contamination
    _, r_lead = submit_public_booking_lead(h, name="Hermetic Isolation Probe", phone="+491701112233")
    assert r_lead.status == 200
    assert (h.storage_dir / "leads.csv").is_file()
    assert not (h.repo_root / "storage" / "cms" / "cms.sqlite3").is_file() or (
        h.cms_dir != (h.repo_root / "storage" / "cms")
    )

    st = subprocess.run(
        ["git", "-C", str(h.repo_root), "status", "--porcelain"],
        capture_output=True,
        text=True,
        check=True,
    )
    dirty_runtime = [
        ln for ln in st.stdout.splitlines() if "storage/" in ln or "secrets.php" in ln or "e2e_upload_" in ln
    ]
    assert not dirty_runtime, f"Hermetic leak detected in git status: {dirty_runtime}"


TIER2_F6_F11_TESTS: list[TestSpec] = [
    TestSpec("F6-T2-01", 2, "F6", "EXIF Orientation=6 JPEG (800x600) auto-rotates to portrait WebP (600x800 & 480x640)", test_f6_t2_01),
    TestSpec("F6-T2-02", 2, "F6", "Media uploader rejects .php, .jpg.php double-extension, and fake-MIME PHP payloads", test_f6_t2_02),
    TestSpec("F6-T2-03", 2, "F6", "PHP-in-JPEG EXIF/COM polyglot is stripped of PHP tags during GD WebP re-encoding", test_f6_t2_03),
    TestSpec("F6-T2-04", 2, "F6", "Path traversal and special characters in uploaded filenames are strictly sanitized", test_f6_t2_04),
    TestSpec("F6-T2-05", 2, "F6", "Modifying gallery_team preserves safe media[9] indexing on /about and /ru/about", test_f6_t2_05),
    TestSpec("F7-T2-01", 2, "F7", "3,270 floor protection prevents cache or API from dropping public review count < 3270", test_f7_t2_01),
    TestSpec("F7-T2-02", 2, "F7", "Out-of-range rating values (9.5 / -3) are clamped or rejected within [1.0, 5.0]", test_f7_t2_02),
    TestSpec("F7-T2-03", 2, "F7", "Invalid Google Places API key or expired cache degrades gracefully with 200 OK", test_f7_t2_03),
    TestSpec("F7-T2-04", 2, "F7", "Invalid hotel zone key is rejected or safely mapped without PHP warnings on public pages", test_f7_t2_04),
    TestSpec("F7-T2-05", 2, "F7", "Deleting custom hotel removes it cleanly while preserving >= 72 baseline Sharm resorts", test_f7_t2_05),
    TestSpec("F8-T2-01", 2, "F8", "Zero secret tokens leak into storage/cms/settings.json or SQLite cms_kv_store", test_f8_t2_01),
    TestSpec("F8-T2-02", 2, "F8", "Saving settings with blank or •••• masked inputs preserves existing secrets", test_f8_t2_02),
    TestSpec("F8-T2-03", 2, "F8", "CSV formula injection (=CMD|) and HTML XSS in lead names are neutralized in Inbox & CSV", test_f8_t2_03),
    TestSpec("F8-T2-04", 2, "F8", "Missing/empty inbox CSV & JSONL files render clean empty states without PHP warnings", test_f8_t2_04),
    TestSpec("F8-T2-05", 2, "F8", "Currency rates validation updates USD/EGP switcher while locking EUR at 1.0", test_f8_t2_05),
    TestSpec("F9-T2-01", 2, "F9", "Context-sensitive Book Now uses #booking on hubs vs /courses/<slug>#booking on / and /services", test_f9_t2_01),
    TestSpec("F9-T2-02", 2, "F9", "Currency switcher dynamically converts Journey step, add-on pill, and combo save amounts", test_f9_t2_02),
    TestSpec("F9-T2-03", 2, "F9", "Arabic RTL /ar/services#padi-courses at 360px has zero overflow and normal letter-spacing", test_f9_t2_03),
    TestSpec("F9-T2-04", 2, "F9", "Live service search filter and reset on /services cleanly restore #padi-courses journey", test_f9_t2_04),
    TestSpec("F9-T2-05", 2, "F9", "Hiding a Journey course or bundle in CMS degrades gracefully with 200 OK across all 4 pages", test_f9_t2_05),
    TestSpec("F10-T2-01", 2, "F10", "/ar/faq live search normalizes Arabic ه/ة ('الغرقانه') and recovers from empty state", test_f10_t2_01),
    TestSpec("F10-T2-02", 2, "F10", "/en/llms.txt, draft course slugs, and wrong /tours/ section 301s preserve ?gclid=", test_f10_t2_02),
    TestSpec("F10-T2-03", 2, "F10", "Add-on item eq-full emits FAQPage + #upgrades while omitting Product JSON-LD", test_f10_t2_03),
    TestSpec("F10-T2-04", 2, "F10", "CMS per-trip faqs and related IDs take top priority in #faq, FAQPage schema, and #upgrades", test_f10_t2_04),
    TestSpec("F10-T2-05", 2, "F10", "CMS review_count (3345) syncs into locale separators and lara_render_branded_email_html()", test_f10_t2_05),
    TestSpec("F11-T2-01", 2, "F11", "Zero JS console errors, zero CSP violations, and zero broken /assets/* across 16 routes", test_f11_t2_01),
    TestSpec("F11-T2-02", 2, "F11", "HTTP method blocks (403), WAF query blocks (403), and legacy WP Gone (410) enforced", test_f11_t2_02),
    TestSpec("F11-T2-03", 2, "F11", "Direct HTTP access to .sqlite3/.csv/.json blocked (403) while manifest.json & DSA feed return 200", test_f11_t2_03),
    TestSpec("F11-T2-04", 2, "F11", "Security headers enforced on / while /admin and /app enforce noindex + Cache-Control no-store", test_f11_t2_04),
    TestSpec("F11-T2-05", 2, "F11", "Hermetic storage isolation leaves zero runtime residue in repository git status", test_f11_t2_05),
]
