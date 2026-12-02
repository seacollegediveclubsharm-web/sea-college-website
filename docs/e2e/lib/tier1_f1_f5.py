"""Tier 1 Happy-Path Feature Coverage Tests for F1–F5 (25 tests, 5 per feature)."""
from __future__ import annotations

import csv
import io
import json
import sqlite3
import subprocess
import xml.etree.ElementTree as ET

from .admin_driver import AdminDriver
from .cms_actions import (
    save_catalog_item,
    save_faq_hub_entry,
    save_guide,
    save_item_seo,
    save_promo_banner,
    save_translations,
    submit_public_booking_lead,
)
from .harness import (
    ADMIN_TEST_PASSWORD,
    ALL_LANGS,
    E2EHarness,
    TestSpec,
    assert_no_php_errors,
    extract_json_ld_nodes,
    extract_meta_robots,
    node_has_type,
)


# ==============================================================================
# Feature F1 — /admin Routing, WAF Compliance & Local Router (5 Tests)
# ==============================================================================
def test_f1_t1_01(h: E2EHarness) -> None:
    c = h.new_client()
    r1 = c.get("/admin", follow_redirects=False)
    assert r1.status == 200, f"Expected GET /admin HTTP 200 without redirect loop, got {r1.status}"
    assert "text/html" in r1.header("content-type").lower()
    assert_no_php_errors(r1.text, "GET /admin")

    r2 = c.get("/admin/catalog", follow_redirects=False)
    assert r2.status == 200, f"Expected GET /admin/catalog HTTP 200, got {r2.status}"
    assert "text/html" in r2.header("content-type").lower()
    assert_no_php_errors(r2.text, "GET /admin/catalog")


def test_f1_t1_02(h: E2EHarness) -> None:
    c = h.new_client()
    r = c.get("/robots.txt", follow_redirects=False)
    assert r.status == 200, f"Expected GET /robots.txt HTTP 200, got {r.status}"
    assert "text/plain" in r.header("content-type").lower()
    body = r.text
    assert "Disallow: /admin" in body, f"robots.txt missing 'Disallow: /admin':\n{body}"
    assert "Disallow: /app" in body, f"robots.txt missing 'Disallow: /app':\n{body}"
    assert f"Sitemap: {h.base_url}/sitemap.xml" in body, f"robots.txt missing Sitemap URL:\n{body}"


def test_f1_t1_03(h: E2EHarness) -> None:
    c = h.new_client()
    routes = (
        "/",
        "/ru/",
        "/ar/",
        "/zh/",
        "/prices",
        "/de/prices",
        "/tours/quick-discover-scuba-diving-house-reef",
        "/it/courses/padi-open-water-diver-sharm-el-sheikh",
        "/faq",
        "/app",
    )
    for route in routes:
        r = c.get(route, follow_redirects=False)
        assert r.status == 200, f"Expected HTTP 200 on clean route {route}, got {r.status}"
        assert_no_php_errors(r.text, f"GET {route}")
        if route == "/ar/":
            assert 'lang="ar"' in r.text and 'dir="rtl"' in r.text


def test_f1_t1_04(h: E2EHarness) -> None:
    c = h.new_client()
    r1 = c.get("/en/prices?gclid=E2ETest123&utm_source=google", follow_redirects=False)
    assert r1.status == 301, f"Expected 301 on /en/prices, got {r1.status}"
    loc1 = r1.header("location")
    assert loc1.endswith("/prices?gclid=E2ETest123&utm_source=google"), f"Unexpected Location: {loc1!r}"

    r2 = c.get("/ru?gclid=RuTest99", follow_redirects=False)
    assert r2.status == 301, f"Expected 301 on /ru -> /ru/, got {r2.status}"
    loc2 = r2.header("location")
    assert loc2.endswith("/ru/?gclid=RuTest99"), f"Unexpected Location: {loc2!r}"


def test_f1_t1_05(h: E2EHarness) -> None:
    for ignored_rel in (
        "config/secrets.php",
        "storage/cms/cms.sqlite3",
        "assets/images/uploads/test_probe.webp",
    ):
        proc = subprocess.run(
            ["git", "-C", str(h.repo_root), "check-ignore", "-q", ignored_rel],
            check=False,
        )
        assert proc.returncode == 0, f"Expected {ignored_rel!r} to be git-ignored in .gitignore"

    gitkeep_rel = "assets/images/uploads/.gitkeep"
    proc_keep = subprocess.run(
        ["git", "-C", str(h.repo_root), "check-ignore", "-q", gitkeep_rel],
        check=False,
    )
    assert proc_keep.returncode != 0, f"{gitkeep_rel!r} MUST NOT be git-ignored (!assets/images/uploads/.gitkeep)"
    assert (h.repo_root / gitkeep_rel).is_file(), f"Expected {gitkeep_rel} to exist on disk"

    htaccess_txt = (h.repo_root / ".htaccess").read_text(encoding="utf-8")
    assert "admin.php" in htaccess_txt, "Expected .htaccess to route /admin -> admin.php"
    assert "sqlite" in htaccess_txt, "Expected .htaccess <FilesMatch> to block sqlite/sqlite3 files"


# ==============================================================================
# Feature F2 — Admin Authentication & Hardened Security (5 Tests)
# ==============================================================================
def test_f2_t1_01(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    with h.browser_page() as (ctx, page, diag):
        r0 = page.goto(f"{h.base_url}/admin", wait_until="domcontentloaded")
        assert r0 is not None and r0.status == 200
        pre_cookies = {ck["name"]: ck for ck in ctx.cookies()}
        pre_sid = pre_cookies.get("sc_sid", {}).get("value")

        sdk = admin.login_ui(page, ADMIN_TEST_PASSWORD)
        assert isinstance(sdk["csrfToken"], str) and len(sdk["csrfToken"]) >= 16
        assert set(sdk["langs"]) == set(ALL_LANGS), f"Unexpected SC_ADMIN.langs: {sdk['langs']}"
        assert "/handlers/admin_api.php" in str(sdk["apiUrl"])
        assert str(sdk["erpUrl"]).endswith("/app")
        assert sdk["hasApiGet"] and sdk["hasApiPost"] and sdk["hasApiUpload"]

        post_cookies = {ck["name"]: ck for ck in ctx.cookies()}
        assert "sc_sid" in post_cookies, "Expected sc_sid session cookie after admin login"
        assert post_cookies["sc_sid"]["httpOnly"] is True, "sc_sid cookie must be HttpOnly"
        if pre_sid is not None:
            assert post_cookies["sc_sid"]["value"] != pre_sid, (
                "Session ID (sc_sid) MUST regenerate on login to prevent session fixation"
            )
        assert not diag.page_errors, f"Uncaught JS errors on /admin: {diag.page_errors}"


def test_f2_t1_02(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c = h.new_client()

    r_pre = c.get("/handlers/admin_api.php?action=auth.status")
    assert r_pre.status == 200, f"Expected 200 from auth.status, got {r_pre.status}"
    pre_json = r_pre.json()
    admin.refresh_csrf_from_response(r_pre)
    is_auth_pre = bool(pre_json.get("authenticated") or pre_json.get("logged_in"))
    assert is_auth_pre is False, f"Fresh session should be unauthenticated: {pre_json!r}"

    c, csrf, r_login = admin.login_http(ADMIN_TEST_PASSWORD, client=c)
    assert r_login.status == 200, f"Expected 200 on auth.login, got {r_login.status}"

    r_mid = c.get("/handlers/admin_api.php?action=auth.status")
    assert r_mid.status == 200
    mid_json = r_mid.json()
    csrf = admin.refresh_csrf_from_response(r_mid) or csrf
    is_auth_mid = bool(mid_json.get("authenticated") or mid_json.get("logged_in"))
    assert is_auth_mid is True, f"Expected authenticated=True after login: {mid_json!r}"

    r_out = c.post_json(
        "/handlers/admin_api.php",
        {"action": "auth.logout", "csrf_token": csrf},
        headers={"X-CSRF-Token": csrf, "Origin": h.base_url},
    )
    assert r_out.status == 200, f"Expected 200 on auth.logout, got {r_out.status}"
    admin.refresh_csrf_from_response(r_out)

    r_post = c.get("/handlers/admin_api.php?action=auth.status")
    assert r_post.status == 200
    post_json = r_post.json()
    admin.refresh_csrf_from_response(r_post)
    is_auth_post = bool(post_json.get("authenticated") or post_json.get("logged_in"))
    assert is_auth_post is False, f"Expected authenticated=False after logout: {post_json!r}"


def test_f2_t1_03(h: E2EHarness) -> None:
    c = h.new_client()
    r_admin = c.get("/admin")
    assert r_admin.status == 200
    x_robots = r_admin.header("x-robots-tag").lower()
    assert "noindex" in x_robots and "nofollow" in x_robots, (
        f"Expected X-Robots-Tag: noindex, nofollow on /admin, got {x_robots!r}"
    )
    cc = r_admin.header("cache-control").lower()
    assert "no-store" in cc, f"Expected Cache-Control no-store on /admin, got {cc!r}"
    meta_r = extract_meta_robots(r_admin.text).lower()
    assert "noindex" in meta_r, f"Expected <meta name='robots' content='noindex...'> on /admin, got {meta_r!r}"

    r_home = c.get("/")
    assert r_home.status == 200
    assert "noindex" not in r_home.header("x-robots-tag").lower(), (
        "Public homepage in SITE_ENV=production MUST NOT emit X-Robots-Tag: noindex"
    )
    assert "noindex" not in extract_meta_robots(r_home.text).lower()


def test_f2_t1_04(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client(ADMIN_TEST_PASSWORD)
    new_pw = "NewRotated!Pass2026#Sc"

    r_chg = c.post_json(
        "/handlers/admin_api.php",
        {
            "action": "auth.change_password",
            "current_password": ADMIN_TEST_PASSWORD,
            "old_password": ADMIN_TEST_PASSWORD,
            "new_password": new_pw,
            "confirm_password": new_pw,
            "password": new_pw,
            "csrf_token": csrf,
        },
        headers={"X-CSRF-Token": csrf, "Origin": h.base_url},
    )
    assert r_chg.status == 200, f"auth.change_password returned {r_chg.status}: {r_chg.text}"
    assert r_chg.json().get("ok") is True
    admin.refresh_csrf_from_response(r_chg)

    secrets_txt = h.secrets_file.read_text(encoding="utf-8")
    assert "ta_live_sample_key_4236" in secrets_txt, "Existing TRIPADVISOR_API_KEY lost on password rotation!"
    assert "AIzaSySampleMaskedKeyForE2E9876" in secrets_txt, "Existing GEMINI_API_KEY lost on password rotation!"
    assert "$2y$" in secrets_txt

    _, _, r_old = admin.login_http(ADMIN_TEST_PASSWORD)
    assert r_old.status in (401, 403), f"Old password should fail after rotation, got {r_old.status}"

    _, _, r_new = admin.login_http(new_pw)
    assert r_new.status == 200, f"New rotated password failed login: {r_new.status} {r_new.text}"


def test_f2_t1_05(h: E2EHarness) -> None:
    cli_script = h.repo_root / "docs" / "admin_passwd.php"
    assert cli_script.is_file(), "Expected CLI password script docs/admin_passwd.php to exist"

    cli_pw = "CliProvisioned#Pass2026!"
    env = {
        **dict(subprocess.os.environ),
        "SC_SECRETS_FILE": str(h.secrets_file),
        "SC_CMS_STORAGE_DIR": str(h.cms_dir),
    }
    # Support both positional arg and --password=<pw> / stdin conventions cleanly
    proc = subprocess.run(
        ["php", str(cli_script), "--set", cli_pw],
        input=f"{cli_pw}\n{cli_pw}\n",
        text=True,
        capture_output=True,
        env=env,
        check=False,
        timeout=8.0,
    )
    if proc.returncode != 0:
        proc = subprocess.run(
            ["php", str(cli_script), cli_pw],
            input=f"{cli_pw}\n{cli_pw}\n",
            text=True,
            capture_output=True,
            env=env,
            check=False,
            timeout=8.0,
        )
    assert proc.returncode == 0, (
        f"docs/admin_passwd.php exited {proc.returncode}: stdout={proc.stdout!r} stderr={proc.stderr!r}"
    )

    secrets_txt = h.secrets_file.read_text(encoding="utf-8")
    assert "$2y$" in secrets_txt, "docs/admin_passwd.php did not write a $2y$ bcrypt hash to SC_SECRETS_FILE"

    admin = AdminDriver(h)
    _, _, r_login = admin.login_http(cli_pw)
    assert r_login.status == 200, f"Login with CLI-provisioned password failed: {r_login.status}"


# ==============================================================================
# Feature F3 — SQLite + JSON CMS Override Engine & LiteSpeed Purge (5 Tests)
# ==============================================================================
def test_f3_t1_01(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()
    r_dash = c.get("/handlers/admin_api.php?action=core.dashboard")
    assert r_dash.status == 200, f"Expected 200 from core.dashboard, got {r_dash.status}"
    r_purge = c.post_json(
        "/handlers/admin_api.php",
        {"action": "core.purge_cache", "csrf_token": csrf},
        headers={"X-CSRF-Token": csrf, "Origin": h.base_url},
    )
    assert r_purge.status == 200

    db_path = h.cms_dir / "cms.sqlite3"
    assert db_path.is_file(), f"Expected SQLite DB at {db_path}"
    conn = sqlite3.connect(str(db_path))
    try:
        mode = conn.execute("PRAGMA journal_mode;").fetchone()[0].lower()
        assert mode == "wal", f"Expected cms.sqlite3 journal_mode=='wal', got {mode!r}"
        tables = {
            row[0]
            for row in conn.execute(
                "SELECT name FROM sqlite_master WHERE type='table'"
            ).fetchall()
        }
        for required in ("cms_kv_store", "cms_audit_log", "cms_rate_limits"):
            assert required in tables, f"Missing SQLite table {required!r} in cms.sqlite3 (found {tables})"
    finally:
        conn.close()


def test_f3_t1_02(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    with h.browser_page() as (_, page, diag):
        admin.login_ui(page)
        purge_btn = page.locator(
            '[data-action*="purge"], button:has-text("Purge"), button:has-text("Cache"), #btn-purge-cache'
        ).first
        assert purge_btn.count() > 0, "Expected 1-click Purge Cache button on /admin dashboard"

        _, data = admin.intercept_admin_post(page, lambda: purge_btn.click())
        assert data.get("ok") is True, f"Expected ok:true from purge_cache, got {data!r}"
        assert data.get("purged_at") or (isinstance(data.get("data"), dict) and data["data"].get("purged_at")), (
            f"Expected purged_at timestamp in purge response: {data!r}"
        )
        assert not diag.page_errors, f"Page errors during dashboard purge: {diag.page_errors}"

    conn = sqlite3.connect(str(h.cms_dir / "cms.sqlite3"))
    try:
        cnt = conn.execute("SELECT COUNT(*) FROM cms_audit_log").fetchone()[0]
        assert cnt >= 1, "Expected cms_audit_log to record cache purge entry"
    finally:
        conn.close()


def test_f3_t1_03(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()
    r = save_translations(admin, c, csrf, "en", {"hero_eyebrow": "E2E Dual Persistence Verified"})
    assert r.status == 200, f"save_translations failed: {r.status} {r.text}"

    json_file = h.cms_dir / "translations_en.json"
    assert json_file.is_file(), "Expected atomic JSON snapshot translations_en.json"
    parsed = json.loads(json_file.read_text(encoding="utf-8"))
    assert "E2E Dual Persistence Verified" in json.dumps(parsed)

    tmp_leftovers = list(h.cms_dir.glob("*.tmp*"))
    assert not tmp_leftovers, f"Leftover atomic temp files found: {tmp_leftovers}"

    conn = sqlite3.connect(str(h.cms_dir / "cms.sqlite3"))
    try:
        row = conn.execute(
            "SELECT payload_json FROM cms_kv_store WHERE namespace = 'translations_en'"
        ).fetchone()
        assert row is not None, "Expected translations_en row in SQLite cms_kv_store"
        assert "E2E Dual Persistence Verified" in row[0]
    finally:
        conn.close()


def test_f3_t1_04(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    with h.browser_page() as (_, page, diag):
        admin.login_ui(page)
        assert not diag.csp_violations, f"CSP violations on /admin: {diag.csp_violations}"
        assert not diag.failed_assets, f"Failed asset loads on /admin: {diag.failed_assets}"
        assert not diag.page_errors, f"Uncaught JS errors on /admin: {diag.page_errors}"

        # Verify public main.min.js copy/contextmenu blocker is NOT active inside /admin
        not_blocked = page.evaluate(
            """() => {
                const ctxEv = new MouseEvent('contextmenu', { bubbles: true, cancelable: true });
                document.body.dispatchEvent(ctxEv);
                const copyEv = new Event('copy', { bubbles: true, cancelable: true });
                document.body.dispatchEvent(copyEv);
                return !ctxEv.defaultPrevented && !copyEv.defaultPrevented;
            }"""
        )
        assert not_blocked is True, "/admin MUST NOT attach the public copy/contextmenu blocker"


def test_f3_t1_05(h: E2EHarness) -> None:
    # Seed settings + translations_en + translations_ar snapshots in cms_dir and verify live propagation without restart
    (h.cms_dir / "settings.json").write_text(
        json.dumps(
            {
                "WHATSAPP_NUMBER": "201066778899",
                "BUSINESS": {"review_count": 3299, "rating": 4.9},
            },
            ensure_ascii=False,
        ),
        encoding="utf-8",
    )
    (h.cms_dir / "translations_en.json").write_text(
        json.dumps({"hero_title": "E2E Choke Point EN Hero"}, ensure_ascii=False),
        encoding="utf-8",
    )
    (h.cms_dir / "translations_ar.json").write_text(
        json.dumps({"hero_title": "عنوان تجريبي شرم الشيخ"}, ensure_ascii=False),
        encoding="utf-8",
    )

    c = h.new_client()
    r_en = c.get("/")
    assert r_en.status == 200
    assert "E2E Choke Point EN Hero" in r_en.text
    assert "201066778899" in r_en.text
    assert "3,299" in r_en.text

    r_ar = c.get("/ar/")
    assert r_ar.status == 200
    assert "عنوان تجريبي شرم الشيخ" in r_ar.text

    r_llms = c.get("/llms.txt")
    assert r_llms.status == 200
    assert "3,299" in r_llms.text

    r_meta = c.get("/feeds/meta-catalog.xml")
    assert r_meta.status == 200
    assert "3,299" in r_meta.text


# ==============================================================================
# Feature F4 — Catalog & Pricing Manager (8 Langs + live_prices.json) (5 Tests)
# ==============================================================================
def test_f4_t1_01(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    r_save = save_catalog_item(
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
    assert r_save.status == 200, f"Catalog price update failed: {r_save.status} {r_save.text}"

    # (a) Public item page & /prices show €360 + strike-through €400
    pub = h.new_client()
    r_item = pub.get("/courses/padi-open-water-diver-sharm-el-sheikh")
    assert r_item.status == 200
    assert 'data-eur="360"' in r_item.text, "Expected discounted €360 on OWD item page"
    assert 'class="price-old"' in r_item.text and 'data-eur="400"' in r_item.text, (
        "Expected strike-through <del class='price-old' data-eur='400'> on OWD item page"
    )

    r_prices = pub.get("/prices")
    assert r_prices.status == 200
    assert 'data-eur="360"' in r_prices.text

    # (b) live_prices.json updated in lockstep
    lp_file = h.storage_dir / "live_prices.json"
    assert lp_file.is_file(), "Expected storage/live_prices.json to sync on catalog pricing edit"
    lp_data = json.loads(lp_file.read_text(encoding="utf-8"))
    assert "owd" in (lp_data.get("items") or {}), "Expected 'owd' entry in synced live_prices.json"

    # (c) Meta XML feed & Google Ad Customizer CSV reflect 360
    r_xml = pub.get("/feeds/meta-catalog.xml")
    assert r_xml.status == 200
    root = ET.fromstring(r_xml.text)
    ns = {"g": "http://base.google.com/ns/1.0"}
    owd_nodes = [it for it in root.findall(".//item") if it.findtext("g:id", namespaces=ns) == "owd"]
    assert owd_nodes, "Expected owd in /feeds/meta-catalog.xml"
    owd_xml = ET.tostring(owd_nodes[0], encoding="unicode")
    assert "360.00 EUR" in owd_xml, f"Expected 360.00 EUR in Meta XML for owd, got: {owd_xml}"

    r_csv = pub.get("/feeds/google-ad-customizer.csv")
    assert r_csv.status == 200
    rows = {row["Item_ID"]: row for row in csv.DictReader(io.StringIO(r_csv.text))}
    assert rows["owd"]["Price_EUR"] in ("360", "360.00"), f"Expected 360 in ad customizer CSV: {rows['owd']}"

    # (d) Server-side cart re-pricing in handlers/lead_capture.php (2 x €360 = €720.00)
    _, r_lead = submit_public_booking_lead(
        h,
        name="Price Sync Buyer",
        cart=[{"id": "owd", "qty": 2}],
    )
    assert r_lead.status == 200, f"Lead capture failed: {r_lead.status} {r_lead.text}"
    leads_csv = (h.storage_dir / "leads.csv").read_text(encoding="utf-8")
    assert "720" in leads_csv, f"Expected server-repriced total 720 in leads.csv, got:\n{leads_csv}"


def test_f4_t1_02(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    i18n_payload = {
        lg: {
            "name": f"OWD Custom Title {lg.upper()}",
            "desc": f"OWD Custom Desc {lg.upper()}",
            "duration": f"3 Days ({lg.upper()})",
        }
        for lg in ALL_LANGS
    }
    badge_payload = {lg: f"Badge-{lg.upper()}" for lg in ALL_LANGS}

    r = save_catalog_item(
        admin,
        c,
        csrf,
        "owd",
        {
            "popular": True,
            "badge": badge_payload,
            "i18n": i18n_payload,
        },
    )
    assert r.status == 200, f"8-lang item save failed: {r.status} {r.text}"

    pub = h.new_client()
    for lg, prefix in (("en", ""), ("ru", "/ru"), ("ar", "/ar"), ("zh", "/zh")):
        r_p = pub.get(f"{prefix}/prices")
        assert r_p.status == 200
        assert f"OWD Custom Title {lg.upper()}" in r_p.text, f"Missing {lg} custom title on {prefix}/prices"

        r_home = pub.get(f"{prefix}/" if prefix else "/")
        assert r_home.status == 200
        assert f"Badge-{lg.upper()}" in r_home.text, f"Missing {lg} custom badge on {prefix or '/'}"


def test_f4_t1_03(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    slug = "red-sea-night-fluo-dive-sharm"
    r = save_catalog_item(
        admin,
        c,
        csrf,
        "e2e-fluo-dive",
        {
            "is_custom": True,
            "category": "dive-packages",
            "group": "certified-packages",
            "section": "tours",
            "slug": slug,
            "price": 95,
            "unit": "person",
            "popular": True,
            "hidden": False,
            "img": "hero.jpg",
            "i18n": {
                lg: {
                    "name": f"Red Sea UV Fluo Night Dive ({lg.upper()})",
                    "desc": "Guided fluorescent reef night dive in Sharm El Sheikh.",
                    "duration": "1 Night Dive",
                }
                for lg in ALL_LANGS
            },
        },
        is_new=True,
    )
    assert r.status == 200, f"Create custom item failed: {r.status} {r.text}"

    pub = h.new_client()
    r_prices = pub.get("/prices")
    assert r_prices.status == 200
    assert "Red Sea UV Fluo Night Dive (EN)" in r_prices.text

    r_hub = pub.get("/diving-trips-sharm-el-sheikh")
    assert r_hub.status == 200
    assert "Red Sea UV Fluo Night Dive (EN)" in r_hub.text

    r_item = pub.get(f"/tours/{slug}")
    assert r_item.status == 200, f"Standalone custom item route /tours/{slug} returned {r_item.status}"
    nodes = extract_json_ld_nodes(r_item.text)
    assert any(node_has_type(n, "Product") or node_has_type(n, "TouristTrip") for n in nodes), (
        "Expected Product or TouristTrip JSON-LD on custom item page"
    )


def test_f4_t1_04(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    # 1. Duplicate existing trip `dive-2`
    _, r_dup = admin.api_post(
        c,
        csrf,
        ["catalog.duplicate_item", "catalog.duplicate", "catalog.clone_item", "catalog.copy_item"],
        {"id": "dive-2", "source_id": "dive-2", "new_id": "dive-2-copy", "slug": "2-dives-vip-copy-sharm"},
    )
    assert r_dup.status == 200, f"Duplicate item failed: {r_dup.status} {r_dup.text}"

    # 2. Reorder certified packages so `dive-10` appears before `dive-2`
    _, r_ord = admin.api_post(
        c,
        csrf,
        ["catalog.reorder", "catalog.save_order", "catalog.reorder_group", "catalog.order"],
        {
            "category": "dive-packages",
            "group": "certified-packages",
            "group_key": "dive-packages:certified-packages",
            "order": ["dive-10", "dive-6", "dive-2"],
            "ids": ["dive-10", "dive-6", "dive-2"],
            "group_orders": {"dive-packages:certified-packages": ["dive-10", "dive-6", "dive-2"]},
        },
    )
    assert r_ord.status == 200, f"Reorder items failed: {r_ord.status} {r_ord.text}"

    pub = h.new_client()
    r_hub = pub.get("/diving-trips-sharm-el-sheikh")
    assert r_hub.status == 200
    pos_10 = r_hub.text.find("10-dives-package-sharm-el-sheikh")
    pos_2 = r_hub.text.find("2-dives-boat-or-shore-sharm-el-sheikh")
    assert pos_10 != -1 and pos_2 != -1 and pos_10 < pos_2, (
        f"Expected reordered dive-10 ({pos_10}) to appear before dive-2 ({pos_2}) on hub page"
    )


def test_f4_t1_05(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()
    target_slug = "ss-dunraven-wreck-dive-sharm-el-sheikh"

    r_hide = save_catalog_item(admin, c, csrf, "sup-dunraven", {"hidden": True})
    assert r_hide.status == 200

    pub = h.new_client()
    assert target_slug not in pub.get("/prices").text, "Hidden item must not appear on /prices"
    assert target_slug not in pub.get("/sitemap.xml").text, "Hidden item must not appear in /sitemap.xml"
    assert "sup-dunraven" not in pub.get("/feeds/meta-catalog.xml").text
    assert target_slug not in pub.get("/llms-full.txt").text

    # Still visible in /admin raw catalog
    _, r_admin_cat = admin.api_get(
        c, ["catalog.list", "catalog.get", "catalog.init", "catalog.items"]
    )
    assert r_admin_cat.status == 200
    assert "sup-dunraven" in r_admin_cat.text, "Hidden item MUST remain visible in /admin catalog"

    # Un-hide -> restored everywhere
    r_show = save_catalog_item(admin, c, csrf, "sup-dunraven", {"hidden": False})
    assert r_show.status == 200
    assert target_slug in pub.get("/prices").text
    assert target_slug in pub.get("/sitemap.xml").text


# ==============================================================================
# Feature F5 — Pages, Banners, Guides, FAQs & 8-Lang Translation Editor (5 Tests)
# ==============================================================================
def test_f5_t1_01(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    save_translations(
        admin,
        c,
        csrf,
        "en",
        {
            "hero_title": "E2E Hero EN Master Headline",
            "hero_sub": "E2E Hero EN Subtitle Verified",
            "hero_cta_primary": "Book Red Sea E2E",
            "trust_1": "PADI 5-Star E2E Verified",
        },
    )
    save_translations(
        admin,
        c,
        csrf,
        "ar",
        {
            "hero_title": "عنوان شرم الشيخ الرئيسي للاختبار",
            "hero_sub": "وصف فرعي بالعربية للاختبار",
            "hero_cta_primary": "احجز رحلتك الآن",
            "trust_1": "منتجع بادي 5 نجوم معتمد",
        },
    )

    pub = h.new_client()
    r_en = pub.get("/")
    assert r_en.status == 200
    assert "E2E Hero EN Master Headline" in r_en.text
    assert "E2E Hero EN Subtitle Verified" in r_en.text
    assert "Book Red Sea E2E" in r_en.text
    assert "PADI 5-Star E2E Verified" in r_en.text

    r_ar = pub.get("/ar/")
    assert r_ar.status == 200
    assert 'dir="rtl"' in r_ar.text
    assert "عنوان شرم الشيخ الرئيسي للاختبار" in r_ar.text
    assert "احجز رحلتك الآن" in r_ar.text


def test_f5_t1_02(h: E2EHarness) -> None:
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
            "badge": {"en": "E2E BUNDLE DEAL", "ar": "عرض الباقات"},
            "title": {"en": "Save €120 on E2E Combo Courses", "ar": "وفر 120 يورو على الباقات"},
            "desc": {"en": "Book Open Water + Advanced + Nitrox together.", "ar": "احجز الباقة المتكاملة."},
            "cta": {"en": "Claim Bundle E2E", "ar": "احصل على العرض"},
        },
    )
    save_promo_banner(
        admin,
        c,
        csrf,
        "dives",
        {
            "enabled": True,
            "href": "/diving-trips-sharm-el-sheikh",
            "badge": {"en": "E2E DIVE PACK"},
            "title": {"en": "E2E Ras Mohammed Daily Boat Promo"},
            "desc": {"en": "Small groups max 4 divers per guide."},
            "cta": {"en": "Explore Dive Packs E2E"},
        },
    )

    pub = h.new_client()
    r_home = pub.get("/")
    assert r_home.status == 200
    assert "Save €120 on E2E Combo Courses" in r_home.text
    assert "Claim Bundle E2E" in r_home.text

    r_prices = pub.get("/prices")
    assert r_prices.status == 200
    assert "E2E Ras Mohammed Daily Boat Promo" in r_prices.text


def test_f5_t1_03(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    slug = "e2e-ras-mohammed-wall-diving-guide"
    i18n_map = {}
    for lg in ALL_LANGS:
        i18n_map[lg] = {
            "title": f"Ras Mohammed Wall Diving Guide ({lg.upper()})",
            "badge": f"Guide {lg.upper()}",
            "meta_title": f"Ras Mohammed Wall Guide {lg.upper()}",
            "meta_desc": "Complete diver guide to Shark & Yolanda Reef walls.",
            "excerpt": "Depth profiles, currents, and marine life in Ras Mohammed.",
            "aeo_answer": "Shark and Yolanda Reef features vertical coral walls with 30m visibility.",
            "key_facts": [["Visibility", "25-35m"], ["Level", "Open Water+"]],
            "sections": [
                {
                    "h2": f"Shark & Yolanda Drift Profile ({lg.upper()})",
                    "p": ["Start at Anemone City and drift past Shark Reef to Yolanda wreck."],
                    "bullets": ["Max 4 divers per guide", "SMB deployed by guide"],
                }
            ],
            "faqs": [
                {
                    "q": f"Do I need Egypt Visa for Ras Mohammed ({lg.upper()})?",
                    "a": "Yes, the $25 full Egypt Visa stamp is required for Ras Mohammed National Park.",
                }
            ],
        }

    r = save_guide(
        admin,
        c,
        csrf,
        slug,
        {
            "hidden": False,
            "img": "images/hero.jpg",
            "read_min": 6,
            "updated": "2026-11-28",
            "related_ids": ["dive-6", "owd"],
            "i18n": i18n_map,
            **{lg: i18n_map[lg] for lg in ("en", "ru", "de", "ar", "zh")},
        },
    )
    assert r.status == 200, f"save_guide failed: {r.status} {r.text}"

    pub = h.new_client()
    assert slug in pub.get("/guides").text
    assert f"/guides/{slug}" in pub.get("/sitemap.xml").text

    for lg, prefix in (("en", ""), ("ru", "/ru"), ("ar", "/ar")):
        r_g = pub.get(f"{prefix}/guides/{slug}")
        assert r_g.status == 200, f"Guide route {prefix}/guides/{slug} returned {r_g.status}"
        assert f"Ras Mohammed Wall Diving Guide ({lg.upper()})" in r_g.text
        nodes = extract_json_ld_nodes(r_g.text)
        assert any(node_has_type(n, "Article") for n in nodes), f"Missing Article JSON-LD on {prefix}/guides/{slug}"
        assert any(node_has_type(n, "FAQPage") for n in nodes), f"Missing FAQPage JSON-LD on {prefix}/guides/{slug}"


def test_f5_t1_04(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    save_faq_hub_entry(
        admin,
        c,
        csrf,
        "courses",
        {
            "en": {
                "q": "Can I complete PADI eLearning theory before flying to Sharm E2E?",
                "a": "Yes, finish eLearning at home and spend 100% of your holiday in the Red Sea.",
            },
            "de": {
                "q": "Kann ich die PADI eLearning-Theorie vor dem Flug abschließen E2E?",
                "a": "Ja, schließen Sie die Theorie zu Hause ab.",
            },
        },
    )

    save_item_seo(
        admin,
        c,
        csrf,
        "owd",
        {
            "faqs": {
                "en": [
                    {
                        "q": "What is the E2E student-to-instructor ratio on Open Water?",
                        "a": "Maximum 4 students per PADI instructor for personalized buoyancy coaching.",
                    }
                ]
            }
        },
    )

    pub = h.new_client()
    r_faq = pub.get("/faq")
    assert r_faq.status == 200
    assert "Can I complete PADI eLearning theory before flying to Sharm E2E?" in r_faq.text
    faq_nodes = [n for n in extract_json_ld_nodes(r_faq.text) if node_has_type(n, "FAQPage")]
    assert faq_nodes and "eLearning theory before flying to Sharm E2E" in json.dumps(faq_nodes[0])

    r_faq_de = pub.get("/de/faq")
    assert r_faq_de.status == 200
    assert "PADI eLearning-Theorie vor dem Flug abschließen E2E" in r_faq_de.text

    r_owd = pub.get("/courses/padi-open-water-diver-sharm-el-sheikh")
    assert r_owd.status == 200
    assert "E2E student-to-instructor ratio on Open Water" in r_owd.text
    owd_faq = [n for n in extract_json_ld_nodes(r_owd.text) if node_has_type(n, "FAQPage")]
    assert owd_faq and "E2E student-to-instructor ratio on Open Water" in json.dumps(owd_faq[0])


def test_f5_t1_05(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    overrides = {
        "en": "About Sea College E2E Override EN",
        "it": "Chi Siamo Sea College E2E IT",
        "pl": "O Nas Sea College E2E PL",
        "fr": "À Propos Sea College E2E FR",
        "zh": "关于海院潜水俱乐部 E2E ZH",
    }
    for lg, text_val in overrides.items():
        r = save_translations(admin, c, csrf, lg, {"about_title": text_val})
        assert r.status == 200

    pub = h.new_client()
    for lg, text_val in overrides.items():
        path = "/about" if lg == "en" else f"/{lg}/about"
        r_ab = pub.get(path)
        assert r_ab.status == 200
        assert text_val in r_ab.text, f"Expected overridden about_title {text_val!r} on {path}"


TIER1_F1_F5_TESTS: list[TestSpec] = [
    TestSpec("F1-T1-01", 1, "F1", "GET /admin and /admin/catalog return 200 without redirect loop", test_f1_t1_01),
    TestSpec("F1-T1-02", 1, "F1", "GET /robots.txt emits Disallow: /admin, Disallow: /app, and Sitemap", test_f1_t1_02),
    TestSpec("F1-T1-03", 1, "F1", "Clean public routes render across all 8 languages and /app", test_f1_t1_03),
    TestSpec("F1-T1-04", 1, "F1", "Canonical 301 redirects preserve gclid and campaign query params", test_f1_t1_04),
    TestSpec("F1-T1-05", 1, "F1", "Git ignore and .htaccess rules protect secrets, CMS DB, and uploads", test_f1_t1_05),
    TestSpec("F2-T1-01", 1, "F2", "Playwright /admin login regenerates HttpOnly session and exposes SC_ADMIN", test_f2_t1_01),
    TestSpec("F2-T1-02", 1, "F2", "auth.status transitions cleanly across login and CSRF-protected logout", test_f2_t1_02),
    TestSpec("F2-T1-03", 1, "F2", "/admin emits noindex + no-store headers while public / stays indexable", test_f2_t1_03),
    TestSpec("F2-T1-04", 1, "F2", "auth.change_password rotates bcrypt hash atomically preserving secrets", test_f2_t1_04),
    TestSpec("F2-T1-05", 1, "F2", "CLI utility docs/admin_passwd.php provisions valid bcrypt hash", test_f2_t1_05),
    TestSpec("F3-T1-01", 1, "F3", "CMS initializes cms.sqlite3 in WAL mode with kv, audit, and rate_limit tables", test_f3_t1_01),
    TestSpec("F3-T1-02", 1, "F3", "Dashboard 1-click Purge Cache emits X-LiteSpeed-Purge: * and logs audit row", test_f3_t1_02),
    TestSpec("F3-T1-03", 1, "F3", "CMS writes dual-persistence SQLite + atomic JSON without leftover .tmp files", test_f3_t1_03),
    TestSpec("F3-T1-04", 1, "F3", "/admin loads with zero CSP/asset errors and no copy/contextmenu blocker", test_f3_t1_04),
    TestSpec("F3-T1-05", 1, "F3", "CMS overrides propagate immediately across HTML, RTL, XML feeds, and llms.txt", test_f3_t1_05),
    TestSpec("F4-T1-01", 1, "F4", "Catalog EUR price/discount edit syncs pages, live_prices.json, feeds, and cart checkout", test_f4_t1_01),
    TestSpec("F4-T1-02", 1, "F4", "8-language item titles, descriptions, and localized custom badges render", test_f4_t1_02),
    TestSpec("F4-T1-03", 1, "F4", "Creating custom trip renders on /prices, hub, and standalone item page with JSON-LD", test_f4_t1_03),
    TestSpec("F4-T1-04", 1, "F4", "Duplicating and reordering catalog items updates public hub card sequence", test_f4_t1_04),
    TestSpec("F4-T1-05", 1, "F4", "Hiding/showing item toggles public pages, sitemap, llms.txt, and feeds while keeping admin raw", test_f4_t1_05),
    TestSpec("F5-T1-01", 1, "F5", "Homepage hero, subtitle, CTA, and trust bullet overrides render in EN and AR RTL", test_f5_t1_01),
    TestSpec("F5-T1-02", 1, "F5", "Site-wide promo banner theme edits render updated copy and CTA links", test_f5_t1_02),
    TestSpec("F5-T1-03", 1, "F5", "Guides CRUD across 8 languages renders Article + FAQPage JSON-LD and updates sitemap", test_f5_t1_03),
    TestSpec("F5-T1-04", 1, "F5", "Standalone /faq Hub and Per-Trip FAQ edits sync HTML accordion and FAQPage JSON-LD", test_f5_t1_04),
    TestSpec("F5-T1-05", 1, "F5", "8-language UI translation overrides immediately update localized /about pages", test_f5_t1_05),
]
