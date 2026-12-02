"""Tier 2 Boundary, Security & Corner-Case Tests for F1–F5 (25 tests, 5 per feature)."""
from __future__ import annotations

from concurrent.futures import ThreadPoolExecutor
import json
import re
import sqlite3
import urllib.parse

from .admin_driver import AdminDriver
from .cms_actions import (
    save_catalog_item,
    save_faq_hub_entry,
    save_guide,
    save_item_seo,
    save_promo_banner,
    save_translations,
)
from .harness import (
    ADMIN_TEST_PASSWORD,
    E2EHarness,
    TestSpec,
    assert_no_php_errors,
    extract_json_ld_blocks,
)


# ==============================================================================
# Feature F1 — Boundary & Security (5 Tests)
# ==============================================================================
def test_f1_t2_01(h: E2EHarness) -> None:
    c = h.new_client()
    for method in ("PUT", "PATCH", "DELETE", "TRACE"):
        for path in ("/admin", "/handlers/admin_api.php"):
            r = c.request(method, path, data=b"{}" if method != "TRACE" else None, follow_redirects=False)
            assert r.status == 403, f"Expected 403 for {method} {path}, got {r.status}"


def test_f1_t2_02(h: E2EHarness) -> None:
    c = h.new_client()
    probes = (
        "/admin?q=%3Cscript%3Ealert(1)%3C/script%3E",
        "/admin?id=1+UNION+SELECT+1",
        "/admin?f=../../etc/passwd",
        "/admin?x=base64_encode(1)",
    )
    for probe in probes:
        r = c.get(probe, follow_redirects=False)
        assert r.status == 403, f"Expected WAF 403 on {probe}, got {r.status}"


def test_f1_t2_03(h: E2EHarness) -> None:
    c = h.new_client()
    blocked_paths = (
        "/config/site_config.php",
        "/includes/cms_bridge.php",
        "/storage/cms/settings.json",
        "/docs/admin_passwd.php",
        "/.env",
        "/.git/HEAD",
    )
    for p in blocked_paths:
        r = c.get(p, follow_redirects=False)
        assert r.status == 403, f"Expected 403 on internal/dotfile path {p}, got {r.status}"


def test_f1_t2_04(h: E2EHarness) -> None:
    c = h.new_client()
    for blocked in (
        "/storage/cms/cms.sqlite3",
        "/test_probe.sqlite3",
        "/test_probe.sqlite",
        "/test_probe.db",
        "/test_probe.jsonl",
        "/composer.json",
        "/package.json",
        "/README.md",
    ):
        r = c.get(blocked, follow_redirects=False)
        assert r.status == 403, f"Expected <FilesMatch> 403 on {blocked}, got {r.status}"

    r_man = c.get("/assets/erp/manifest.json", follow_redirects=False)
    assert r_man.status == 200, f"Expected 200 on allowed /assets/erp/manifest.json, got {r_man.status}"

    r_csv = c.get("/feeds/google-ad-customizer.csv", follow_redirects=False)
    assert r_csv.status == 200, f"Expected 200 on allowed Google CSV feed, got {r_csv.status}"


def test_f1_t2_05(h: E2EHarness) -> None:
    c = h.new_client()
    r_evil = c.get(
        "/assets/images/hero.jpg",
        headers={"Referer": "https://evil-scraper.example/steal"},
        follow_redirects=False,
    )
    assert r_evil.status == 403, f"Expected 403 on hotlinked image, got {r_evil.status}"

    for allowed_ref in ("", "https://www.google.com/", f"{h.base_url}/admin"):
        hdrs = {"Referer": allowed_ref} if allowed_ref else {}
        r_ok = c.get("/assets/images/hero.jpg", headers=hdrs, follow_redirects=False)
        assert r_ok.status == 200, f"Expected 200 on /assets/images/hero.jpg with Referer={allowed_ref!r}, got {r_ok.status}"


# ==============================================================================
# Feature F2 — Boundary & Security (5 Tests)
# ==============================================================================
def test_f2_t2_01(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, _ = admin.require_authenticated_client()

    # Missing CSRF token
    r_missing = c.post_json(
        "/handlers/admin_api.php",
        {"action": "core.purge_cache"},
        headers={"Origin": h.base_url},
    )
    assert r_missing.status in (403, 419), f"Expected 403/419 without CSRF, got {r_missing.status}"

    # Tampered CSRF token on password change
    r_tampered = c.post_json(
        "/handlers/admin_api.php",
        {
            "action": "auth.change_password",
            "current_password": ADMIN_TEST_PASSWORD,
            "new_password": "TamperedPassword!99",
            "csrf_token": "0000000000." + ("a" * 64),
        },
        headers={"X-CSRF-Token": "0000000000." + ("a" * 64), "Origin": h.base_url},
    )
    assert r_tampered.status in (403, 419), f"Expected 403/419 with tampered CSRF, got {r_tampered.status}"

    # Verify password was NOT changed
    _, _, r_still_valid = admin.login_http(ADMIN_TEST_PASSWORD)
    assert r_still_valid.status == 200


def test_f2_t2_02(h: E2EHarness) -> None:
    c = h.new_client()
    r_dash = c.get("/handlers/admin_api.php?action=core.dashboard")
    assert r_dash.status in (401, 403), (
        f"Unauthenticated core.dashboard must return 401/403, got {r_dash.status}: {r_dash.text[:200]!r}"
    )

    for act in ("core.purge_cache", "catalog.save", "settings.save"):
        r_post = c.post_json(
            "/handlers/admin_api.php",
            {"action": act},
            headers={"Origin": h.base_url},
        )
        assert r_post.status in (401, 403), (
            f"Unauthenticated POST {act} must return 401/403, got {r_post.status}"
        )


def test_f2_t2_03(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    ip_hdrs = {
        "X-Real-IP": "198.51.100.77",
        "X-Forwarded-For": "198.51.100.77",
    }
    try:
        for attempt in range(1, 6):
            _, _, r_bad = admin.login_http("WrongPassword#" + str(attempt), extra_headers=ip_hdrs)
            assert r_bad.status in (401, 403, 429), (
                f"Attempt {attempt} wrong password expected 401/403, got {r_bad.status}"
            )

        # 6th attempt — even with the VALID password — must be locked out with HTTP 429!
        _, _, r_locked = admin.login_http(ADMIN_TEST_PASSWORD, extra_headers=ip_hdrs)
        assert r_locked.status == 429, (
            f"Expected HTTP 429 brute-force lockout on 6th attempt, got {r_locked.status}: {r_locked.text[:200]!r}"
        )

        db_file = h.cms_dir / "cms.sqlite3"
        assert db_file.is_file(), "Expected cms.sqlite3 to record brute-force rate limit"
        conn = sqlite3.connect(str(db_file))
        try:
            cnt = conn.execute("SELECT COUNT(*) FROM cms_rate_limits").fetchone()[0]
            assert cnt >= 1, "Expected lock entry in cms_rate_limits table"
        finally:
            conn.close()
    finally:
        h.clear_cms_rate_limits()


def test_f2_t2_04(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, _ = admin.require_authenticated_client()
    sid = c.cookie_value("sc_sid")
    assert sid, "Expected sc_sid cookie on authenticated session"

    sess_file = h.sessions_dir / f"sess_{sid}"
    assert sess_file.is_file(), f"Expected PHP session file at {sess_file}"
    raw_sess = sess_file.read_text(encoding="latin-1")

    # Backdate all integer unix timestamps (`i:17...;` / `i:18...;`) by 1860s (31 minutes)
    def _backdate_match(m: re.Match[str]) -> str:
        ts = int(m.group(1))
        return f"i:{ts - 1860};"

    aged_sess, count = re.subn(r"i:(1[6-9]\d{8});", _backdate_match, raw_sess)
    assert count >= 1, f"Expected admin activity timestamp in session file, got: {raw_sess!r}"
    sess_file.write_text(aged_sess, encoding="latin-1")

    r_api = c.get("/handlers/admin_api.php?action=core.dashboard")
    assert r_api.status in (401, 403), (
        f"Expected expired 31m idle session to return 401/403 on core.dashboard, got {r_api.status}"
    )

    r_html = c.get("/admin")
    assert r_html.status == 200
    assert 'type="password"' in r_html.text.lower(), (
        "Expected /admin to render password login form after 30-minute idle timeout"
    )


def test_f2_t2_05(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c = h.new_client()
    csrf = admin.fetch_preauth_csrf(c)

    # (a) When ADMIN_PASSWORD_HASH is already set, auth.setup MUST be rejected
    r_already = c.post_json(
        "/handlers/admin_api.php",
        {
            "action": "auth.setup",
            "password": "AttackerPassword!123",
            "new_password": "AttackerPassword!123",
            "setup_token": "sc_e2e_setup_guard_token_2026",
            "csrf_token": csrf,
        },
        headers={"X-CSRF-Token": csrf, "Origin": h.base_url},
    )
    assert r_already.status in (400, 401, 403), (
        f"auth.setup must fail when ADMIN_PASSWORD_HASH is already set, got {r_already.status}"
    )

    # (b) When ADMIN_PASSWORD_HASH is empty, auth.setup WITHOUT valid secret token MUST be rejected
    h.write_secrets(password=None)
    c2 = h.new_client()
    csrf2 = admin.fetch_preauth_csrf(c2)
    r_no_tok = c2.post_json(
        "/handlers/admin_api.php",
        {
            "action": "auth.setup",
            "password": "AttackerTakeover!123",
            "new_password": "AttackerTakeover!123",
            "setup_token": "wrong_guessed_token",
            "token": "wrong_guessed_token",
            "csrf_token": csrf2,
        },
        headers={"X-CSRF-Token": csrf2, "Origin": h.base_url},
    )
    assert r_no_tok.status in (400, 401, 403), (
        f"Unauthenticated auth.setup without valid secret token MUST fail (anti-takeover), got {r_no_tok.status}"
    )

    # (c) Web access to docs/admin_passwd.php is blocked
    assert c2.get("/docs/admin_passwd.php", follow_redirects=False).status == 403


# ==============================================================================
# Feature F3 — Boundary & Corner Cases (5 Tests)
# ==============================================================================
def test_f3_t2_01(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()
    r = save_translations(admin, c, csrf, "en", {"hero_title": "SQLite Fallback Hero Survivor"})
    assert r.status == 200

    json_snap = h.cms_dir / "translations_en.json"
    assert json_snap.is_file()
    json_snap.unlink()
    assert not json_snap.exists()

    pub = h.new_client()
    r_home = pub.get("/")
    assert r_home.status == 200
    assert_no_php_errors(r_home.text, "SQLite fallback GET /")
    assert "SQLite Fallback Hero Survivor" in r_home.text, (
        "Expected sc_cms_get('translations_en') to fall back to SQLite cms_kv_store when JSON snapshot is missing"
    )


def test_f3_t2_02(h: E2EHarness) -> None:
    (h.cms_dir / "banners.json").write_text("{broken_truncated_json", encoding="utf-8")
    (h.cms_dir / "translations_en.json").write_text("[invalid", encoding="utf-8")

    pub = h.new_client()
    r_home = pub.get("/")
    assert r_home.status == 200, f"Corrupted JSON caused HTTP {r_home.status} on /"
    assert_no_php_errors(r_home.text, "Corrupted JSON GET /")


def test_f3_t2_03(h: E2EHarness) -> None:
    assert not list(h.cms_dir.iterdir()), "Expected completely empty fresh SC_CMS_STORAGE_DIR"
    pub = h.new_client()
    for path in ("/", "/ru/", "/ar/", "/zh/", "/prices", "/faq", "/gallery", "/guides", "/sitemap.xml"):
        r = pub.get(path)
        assert r.status == 200, f"Fresh empty CMS dir broke {path} ({r.status})"
        assert_no_php_errors(r.text, f"Fresh empty GET {path}")


def test_f3_t2_04(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    save_translations(admin, c, csrf, "ar", {"hero_sub": "العربية — غوص شرم الشيخ 🤿"})
    save_translations(admin, c, csrf, "zh", {"hero_sub": "中文潜水课程 €400"})
    save_translations(admin, c, csrf, "ru", {"hero_sub": 'Русский дайвинг "Sea College" & <Reef>'})

    json_ar = (h.cms_dir / "translations_ar.json").read_text(encoding="utf-8")
    assert "غوص شرم الشيخ" in json_ar, "Expected JSON_UNESCAPED_UNICODE in translations_ar.json"

    pub = h.new_client()
    assert "العربية — غوص شرم الشيخ 🤿" in pub.get("/ar/").text
    assert "中文潜水课程 €400" in pub.get("/zh/").text

    ru_html = pub.get("/ru/").text
    assert "&lt;Reef&gt;" in ru_html and "<Reef>" not in ru_html, (
        "Expected <Reef> to be HTML-escaped as &lt;Reef&gt; on public /ru/"
    )


def test_f3_t2_05(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    def _worker(idx: int) -> int:
        wc = h.new_client()
        sid = c.cookie_value("sc_sid")
        if sid:
            wc.set_cookie("sc_sid", sid)
        r = save_translations(admin, wc, csrf, "en", {f"trust_{(idx % 4) + 1}": f"Concurrent Write #{idx}"})
        return r.status

    with ThreadPoolExecutor(max_workers=6) as pool:
        statuses = list(pool.map(_worker, range(6)))

    assert all(st == 200 for st in statuses), f"Concurrent CMS writes returned non-200 statuses: {statuses}"
    parsed = json.loads((h.cms_dir / "translations_en.json").read_text(encoding="utf-8"))
    assert isinstance(parsed, dict)


# ==============================================================================
# Feature F4 — Boundary & Corner Cases (5 Tests)
# ==============================================================================
def test_f4_t2_01(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    # Trigger catalog pricing save that syncs storage/live_prices.json
    r = save_catalog_item(admin, c, csrf, "owd", {"price": 385, "regular_price": 400})
    assert r.status == 200

    pub = h.new_client()
    r_prices = pub.get("/prices")
    assert r_prices.status == 200
    assert_no_php_errors(r_prices.text, "Insurance baseline check /prices")

    with h.browser_page() as (_, page, _):
        page.goto(f"{h.base_url}/prices", wait_until="domcontentloaded")
        ins_prices = page.evaluate(
            """() => ['ins-3', 'ins-7', 'ins-10', 'ins-14'].map(id => {
                const btn = document.querySelector(`[data-add-to-cart][data-id="${id}"]`);
                return btn ? Number(btn.getAttribute('data-price')) : null;
            })"""
        )
        assert all(p is not None and p > 0 for p in ins_prices), (
            f"Insurance baseline EUR prices must not become null/0 after live_prices sync! Got {ins_prices}"
        )


def test_f4_t2_02(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    r = save_catalog_item(
        admin,
        c,
        csrf,
        "e2e-vip-charter-req",
        {
            "is_custom": True,
            "category": "snorkeling",
            "group": "private-charters",
            "section": "tours",
            "slug": "e2e-superyacht-on-request",
            "price": None,
            "unit": "boat",
            "hidden": False,
            "img": "hero.jpg",
            "i18n": {"en": {"name": "E2E Bespoke Superyacht", "desc": "Custom multi-day charter", "duration": "Custom"}},
        },
        is_new=True,
    )
    assert r.status == 200

    pub = h.new_client()
    r_prices = pub.get("/prices")
    assert r_prices.status == 200
    assert_no_php_errors(r_prices.text, "Null price charter on /prices")
    assert "E2E Bespoke Superyacht" in r_prices.text

    r_meta = pub.get("/feeds/meta-catalog.xml")
    assert r_meta.status == 200
    assert "e2e-vip-charter-req" not in r_meta.text, (
        "Null-priced 'On Request' item must be excluded from Meta XML product feed"
    )


def test_f4_t2_03(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    # 1. 0% discount -> no .price-old strike-through
    r0 = save_catalog_item(
        admin,
        c,
        csrf,
        "aowd",
        {"price": 350, "regular_price": 350, "discount_pct": 0, "activate_discount": "NO"},
    )
    assert r0.status == 200
    r_aowd = h.new_client().get("/courses/padi-advanced-open-water-diver-sharm-el-sheikh")
    assert r_aowd.status == 200
    m_card = re.search(r'class="book-card__price".*?</div>', r_aowd.text, re.S)
    assert m_card is not None, "Expected .book-card__price block on AOWD item page"
    assert "price-old" not in m_card.group(0), "0% discount must not render <del class='price-old'>"

    # 2. Negative price -> rejected (4xx / ok:false) OR safely clamped >= 0 (never €-50 on /prices)
    r_neg = save_catalog_item(
        admin,
        c,
        csrf,
        "dive-2",
        {"price": -50, "standard_eur": -50},
        assert_purge=False,
    )
    prices_html = h.new_client().get("/prices").text
    assert "€-50" not in prices_html and 'data-eur="-50"' not in prices_html, (
        f"Negative price €-50 leaked onto public /prices! (API status {r_neg.status})"
    )


def test_f4_t2_04(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    r = save_catalog_item(
        admin,
        c,
        csrf,
        "e2e-dirty-slug",
        {
            "is_custom": True,
            "category": "dive-packages",
            "group": "intro-dives",
            "section": "tours",
            "slug": "My New Dive!! <script>alert(1)</script>",
            "price": 80,
            "hidden": False,
            "img": "hero.jpg",
            "i18n": {"en": {"name": "Sanitized Slug Dive", "desc": "Test", "duration": "1 Day"}},
        },
        is_new=True,
        assert_purge=False,
    )
    pub = h.new_client()
    prices_html = pub.get("/prices").text
    assert "<script>alert(1)</script>" not in prices_html, "Raw <script> in slug leaked onto /prices!"
    if r.status == 200 and r.json().get("ok") is not False:
        m = re.search(r'href="[^"]*/tours/([a-z0-9-]+)"[^>]*>\s*Sanitized Slug Dive', prices_html)
        if m:
            clean_slug = m.group(1)
            assert pub.get(f"/tours/{clean_slug}").status == 200


def test_f4_t2_05(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    r = save_item_seo(
        admin,
        c,
        csrf,
        "owd",
        {
            "specs": {"en": [["Max Depth E2E", "18 Meters PADI"], ["Ratio E2E", "Max 4:1"]]},
            "included": {"en": ["E2E Custom ScubaPro Gear Included"]},
            "excluded": {"en": ["E2E Custom Underwater Photo Pack Optional"]},
            "related": ["sup-thistlegorm", "speed-2h", "bundle-heros", "private-1-5"],
        },
    )
    assert r.status == 200

    with h.browser_page() as (_, page, _):
        page.goto(f"{h.base_url}/courses/padi-open-water-diver-sharm-el-sheikh", wait_until="domcontentloaded")
        body_txt = page.locator("main").first.inner_text()
        assert "Max Depth E2E" in body_txt or "18 Meters PADI" in body_txt
        assert "E2E Custom ScubaPro Gear Included" in body_txt
        assert "E2E Custom Underwater Photo Pack Optional" in body_txt

        up_ids = page.evaluate(
            """() => Array.from(document.querySelectorAll('#upgrades article.pcard--upgrade [data-book-now]'))
                .map(a => a.getAttribute('data-id'))"""
        )
        assert up_ids[:4] == ["sup-thistlegorm", "speed-2h", "bundle-heros", "private-1-5"], (
            f"Expected CMS related IDs to take top priority in #upgrades, got {up_ids}"
        )


# ==============================================================================
# Feature F5 — Boundary & Corner Cases (5 Tests)
# ==============================================================================
def test_f5_t2_01(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    r = save_promo_banner(admin, c, csrf, "bundles", {"enabled": False})
    assert r.status == 200

    pub = h.new_client()
    r_home = pub.get("/")
    assert r_home.status == 200
    assert_no_php_errors(r_home.text, "Disabled banner GET /")
    assert "promo-banner--bundles" not in r_home.text, (
        "Disabled bundles banner (enabled: false) must not render <aside class='promo-banner--bundles'> on /"
    )


def test_f5_t2_02(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    slug = "best-time-to-dive-sharm-el-sheikh"
    r_hide = save_guide(admin, c, csrf, slug, {"hidden": True})
    assert r_hide.status == 200

    pub = h.new_client()
    assert f"/guides/{slug}" not in pub.get("/guides").text
    assert f"/guides/{slug}" not in pub.get("/sitemap.xml").text
    assert f"/guides/{slug}" not in pub.get("/llms.txt").text
    assert pub.get(f"/guides/{slug}", follow_redirects=False).status == 404

    # Still editable in /admin
    _, r_adm = admin.api_get(
        c, ["content.get_guides", "content.guides", "content.list_guides", "content.init", "content.get"]
    )
    assert r_adm.status == 200
    assert slug in r_adm.text


def test_f5_t2_03(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    r = save_translations(
        admin,
        c,
        csrf,
        "en",
        {"rating_badge": "PADI 5-Star · {rating}★ Verified ({count} Diver Reviews)"},
    )
    assert r.status == 200

    r_about = h.new_client().get("/about")
    assert r_about.status == 200
    assert "4.9★ Verified (3,270 Diver Reviews)" in r_about.text, (
        "Expected {rating} and {count} placeholders in overridden string to interpolate dynamically on /about"
    )


def test_f5_t2_04(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    slug = "e2e-partial-i18n-fallback-guide"
    en_data = {
        "title": "English Fallback Guide Title E2E",
        "badge": "Guide",
        "meta_title": "English Fallback Guide",
        "meta_desc": "Fallback description.",
        "excerpt": "Fallback excerpt.",
        "aeo_answer": "Fallback quick answer.",
        "key_facts": [["Depth", "18m"]],
        "sections": [{"h2": "Section One", "p": ["Detailed reef briefing paragraph for divers."]}],
        "faqs": [{"q": "Is gear available?", "a": "Yes, full ScubaPro rental gear."}],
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
            "i18n": {"en": en_data, "pl": {"title": ""}},
            "en": en_data,
        },
    )
    assert r.status == 200

    r_pl = h.new_client().get(f"/pl/guides/{slug}")
    assert r_pl.status == 200
    assert_no_php_errors(r_pl.text, f"GET /pl/guides/{slug}")
    assert "<h1></h1>" not in r_pl.text and ">Array<" not in r_pl.text
    assert "English Fallback Guide Title E2E" in r_pl.text


def test_f5_t2_05(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    xss_payload = '"><script>window.__xss=1</script>'
    save_translations(admin, c, csrf, "en", {"hero_sub": f"Safe Hero {xss_payload}"})
    save_faq_hub_entry(
        admin,
        c,
        csrf,
        "beginners",
        {"en": {"q": f"XSS Probe {xss_payload}?", "a": f"Escaped Answer </script><script>window.__xss=2</script>"}},
    )

    with h.browser_page() as (_, page, _):
        for route in ("/", "/faq"):
            page.goto(f"{h.base_url}{route}", wait_until="domcontentloaded")
            xss_val = page.evaluate("() => window.__xss")
            assert xss_val is None, f"XSS executed on {route}! window.__xss={xss_val!r}"
            html_content = page.content()
            blocks = extract_json_ld_blocks(html_content)
            assert len(blocks) >= 1, f"Expected valid parseable JSON-LD blocks on {route}"


TIER2_F1_F5_TESTS: list[TestSpec] = [
    TestSpec("F1-T2-01", 2, "F1", "PUT, PATCH, DELETE, and TRACE to /admin and admin_api return 403", test_f1_t2_01),
    TestSpec("F1-T2-02", 2, "F1", "WAF blocks SQLi, XSS, traversal, and base64_encode query strings with 403", test_f1_t2_02),
    TestSpec("F1-T2-03", 2, "F1", "Direct HTTP requests to config/, includes/, storage/, docs/, and dotfiles return 403", test_f1_t2_03),
    TestSpec("F1-T2-04", 2, "F1", "<FilesMatch> blocks .sqlite3/.db/.jsonl/.json while allowing manifest.json and Google CSV", test_f1_t2_04),
    TestSpec("F1-T2-05", 2, "F1", "Image hotlink protection blocks foreign referers (403) and allows same-origin/Google (200)", test_f1_t2_05),
    TestSpec("F2-T2-01", 2, "F2", "CSRF enforcement rejects missing or tampered tokens on state-changing admin POSTs", test_f2_t2_01),
    TestSpec("F2-T2-02", 2, "F2", "Unauthenticated requests to core.dashboard and module POST actions return 401/403", test_f2_t2_02),
    TestSpec("F2-T2-03", 2, "F2", "Brute-force rate limiter locks out 6th login attempt with HTTP 429 and logs cms_rate_limits", test_f2_t2_03),
    TestSpec("F2-T2-04", 2, "F2", "30-minute idle session timeout invalidates admin session and re-renders login screen", test_f2_t2_04),
    TestSpec("F2-T2-05", 2, "F2", "First-time auth.setup anti-takeover guard rejects unauthenticated or already-configured setup", test_f2_t2_05),
    TestSpec("F3-T2-01", 2, "F3", "Deleting JSON snapshot falls back seamlessly to SQLite cms_kv_store without data loss", test_f3_t2_01),
    TestSpec("F3-T2-02", 2, "F3", "Truncated/corrupted JSON snapshot gracefully falls back without PHP 500 or warnings", test_f3_t2_02),
    TestSpec("F3-T2-03", 2, "F3", "Empty fresh SC_CMS_STORAGE_DIR renders all 8-lang public routes with zero regressions", test_f3_t2_03),
    TestSpec("F3-T2-04", 2, "F3", "Multi-script UTF-8 (Arabic, CJK, Russian, emoji) persists unescaped and HTML-escapes <tags>", test_f3_t2_04),
    TestSpec("F3-T2-05", 2, "F3", "6 concurrent parallel admin saves complete cleanly under WAL + LOCK_EX without 500s", test_f3_t2_05),
    TestSpec("F4-T2-01", 2, "F4", "Insurance items (ins-3/7/10/14) preserve baseline EUR prices across live_prices.json sync", test_f4_t2_01),
    TestSpec("F4-T2-02", 2, "F4", "Null-price 'On Request' charter renders safely on /prices and is excluded from Meta XML feed", test_f4_t2_02),
    TestSpec("F4-T2-03", 2, "F4", "0% discount suppresses strike-through and negative prices never leak onto public /prices", test_f4_t2_03),
    TestSpec("F4-T2-04", 2, "F4", "Dirty/XSS catalog slugs are sanitized or rejected without script injection", test_f4_t2_04),
    TestSpec("F4-T2-05", 2, "F4", "Per-item specs, inclusions, exclusions, and CMS related IDs take top priority on item.php", test_f4_t2_05),
    TestSpec("F5-T2-01", 2, "F5", "Setting promo banner enabled=false cleanly suppresses <aside> markup on public pages", test_f5_t2_01),
    TestSpec("F5-T2-02", 2, "F5", "Hiding a guide returns 404 publicly and removes it from /guides, sitemap.xml, and llms.txt", test_f5_t2_02),
    TestSpec("F5-T2-03", 2, "F5", "Translation overrides preserve dynamic {rating} and {count} variable interpolation", test_f5_t2_03),
    TestSpec("F5-T2-04", 2, "F5", "Partial i18n guide falls back cleanly to English when a target language is blank", test_f5_t2_04),
    TestSpec("F5-T2-05", 2, "F5", "Script/XSS payloads in translations and FAQs are safely escaped in both HTML and JSON-LD", test_f5_t2_05),
]
