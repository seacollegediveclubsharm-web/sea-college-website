"""Feature F12 — New Year 2027 Theme & Campaign + Lara Stage 1/2 Customer Care Integration (Tiers 1–4, 35 Tests)."""
from __future__ import annotations

import csv
import datetime
import hashlib
import hmac
import http.server
import io
import json
import os
from pathlib import Path
import re
import secrets
import shutil
import sqlite3
import subprocess
import tempfile
import threading
import time
import urllib.parse
import xml.etree.ElementTree as ET
from typing import Any

from .admin_driver import AdminDriver
from .assertions import (
    ELEVEN_BANNER_TARGET_PAGES,
    EXPECTED_BANNER_THEMES,
    assert_native_script_present,
    assert_no_raw_i18n_keys,
    assert_rtl_bidi_wrapped,
    extract_visible_text,
)
from .cms_actions import (
    save_global_settings,
    submit_public_booking_lead,
    submit_public_diver_checkin,
)
from .harness import (
    ALL_LANGS,
    E2EHarness,
    TestSpec,
    assert_no_php_errors,
    extract_csrf_token,
    extract_json_ld_nodes,
    future_iso_date,
    node_has_type,
    past_iso_date,
)


POLL_GOAL_IDS: tuple[str, ...] = (
    "first_breath",
    "zero_to_30m",
    "tiran_wrecks",
    "family_yacht",
)

KEY_WA_BEACON_PLACEMENTS: tuple[str, ...] = (
    "lara_drawer_wa",
    "lara_drawer_sayed",
    "lara_drawer_tg",
    "lara_drawer_call",
    "lara_drawer_sayed_call",
    "ny2027_hero_wa",
    "topbar_lara",
    "topbar_sayed",
    "footer_sayed",
    "footer_telegram",
    "contact_telegram",
    "contact_sayed",
    "ny2027_campaign_wa",
    "ny2027_vip_wa",
    "ny2027_vip_sayed",
    "ny2027_kit_wa",
    "ny2027_challenge_wa",
    "mobile_item_lara",
)

SAYED_LEAK_MARKERS: tuple[str, ...] = (
    "201114567886",
    "1114567886",
    "11 1456",
    "topbar_sayed",
    "footer_sayed",
    "contact_sayed",
    "lara_drawer_sayed",
    "ny2027_vip_sayed",
    "reservation@seacollegediveclub.com",
)


class _WebhookCaptureServer:
    """Ephemeral loopback HTTP stub capturing CRM_WEBHOOK_URL JSON POST payloads."""

    def __init__(self) -> None:
        self.captured: list[dict[str, Any]] = []
        self._lock = threading.Lock()
        self._server: http.server.ThreadingHTTPServer | None = None
        self._thread: threading.Thread | None = None

    @property
    def url(self) -> str:
        assert self._server is not None
        host, port = self._server.server_address[:2]
        return f"http://{host}:{port}/webhook"

    def snapshot(self) -> list[dict[str, Any]]:
        with self._lock:
            return list(self.captured)

    def __enter__(self) -> "_WebhookCaptureServer":
        parent = self

        class _Handler(http.server.BaseHTTPRequestHandler):
            def do_POST(self) -> None:  # noqa: N802
                length = int(self.headers.get("Content-Length") or 0)
                raw = self.rfile.read(length) if length > 0 else b""
                parsed: Any = None
                try:
                    parsed = json.loads(raw.decode("utf-8", errors="replace"))
                except json.JSONDecodeError:
                    parsed = {"_raw": raw.decode("utf-8", errors="replace")}
                with parent._lock:
                    parent.captured.append(
                        {
                            "path": self.path,
                            "payload": parsed,
                        }
                    )
                resp_body = b'{"ok":true}'
                self.send_response(200)
                self.send_header("Content-Type", "application/json")
                self.send_header("Content-Length", str(len(resp_body)))
                self.end_headers()
                self.wfile.write(resp_body)

            def log_message(self, format: str, *args: Any) -> None:  # noqa: A002
                return

        self._server = http.server.ThreadingHTTPServer(("127.0.0.1", 0), _Handler)
        self._server.daemon_threads = True
        self._thread = threading.Thread(target=self._server.serve_forever, daemon=True)
        self._thread.start()
        return self

    def __exit__(self, *_exc: Any) -> None:
        if self._server is not None:
            try:
                self._server.shutdown()
            except BaseException:
                pass
            try:
                self._server.server_close()
            except BaseException:
                pass
            self._server = None
        if self._thread is not None:
            self._thread.join(timeout=2.0)
            self._thread = None


def _run_php_cli(
    h: E2EHarness,
    php_code: str,
    *,
    extra_env: dict[str, str] | None = None,
    args: list[str] | None = None,
) -> str:
    env = h.clean_php_env(extra_env)
    cmd = ["php", "-r", php_code, *(args or [])]
    proc = subprocess.run(cmd, cwd=str(h.repo_root), env=env, capture_output=True, text=True, check=False)
    assert proc.returncode == 0, (
        f"PHP CLI exited {proc.returncode}: stdout={proc.stdout[:400]!r} stderr={proc.stderr[:400]!r}"
    )
    return proc.stdout


def _load_catalog_map(h: E2EHarness) -> dict[str, dict[str, Any]]:
    php_code = (
        'require $argv[1] . "/includes/bootstrap.php"; '
        '$cat = require $argv[1] . "/data/catalog.php"; '
        '$out = []; '
        'foreach ($cat as $secKey => $sec) { '
        '  if (!is_array($sec) || empty($sec["groups"])) continue; '
        '  foreach ($sec["groups"] as $g) { '
        '    foreach (($g["items"] ?? []) as $it) { '
        '      $id = (string) ($it["id"] ?? ""); '
        '      if ($id === "") continue; '
        '      $out[$id] = [ '
        '        "id" => $id, '
        '        "section" => (string) $secKey, '
        '        "slug" => (string) ($it["slug"] ?? ""), '
        '        "name" => (string) ($it["name"] ?? ""), '
        '        "price" => isset($it["price"]) ? (float) $it["price"] : null, '
        '        "save" => isset($it["save"]) ? (float) $it["save"] : null, '
        '        "unit" => (string) ($it["unit"] ?? ""), '
        '        "hidden" => !empty($it["hidden"]), '
        '      ]; '
        '    } '
        '  } '
        '} '
        'echo json_encode($out, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);'
    )
    raw = _run_php_cli(h, php_code, args=[str(h.repo_root)])
    data = json.loads(raw)
    assert isinstance(data, dict) and data, "Failed to load catalog map from data/catalog.php"
    return data


def _extract_main_html(full_html: str) -> str:
    m = re.search(r"<main\b[^>]*>([\s\S]*?)</main>", full_html, re.I)
    return m.group(1) if m else full_html


def _extract_lara_drawer_html(full_html: str) -> str:
    m = re.search(r'<aside[^>]*id=["\']lara-drawer["\'][^>]*>([\s\S]*?)</aside>', full_html, re.I)
    assert m, "Could not locate <aside id='lara-drawer'> in HTML response"
    return m.group(0)


def _extract_starter_kit_ids(html_text: str) -> list[str]:
    main_html = _extract_main_html(html_text)
    ids: list[str] = []
    for tag in re.findall(r"<(?:button|a)\b[^>]*data-add-to-cart[^>]*>", main_html, re.I):
        m_id = re.search(r'data-id=["\']([^"\']+)["\']', tag, re.I)
        if m_id and m_id.group(1) not in ids:
            ids.append(m_id.group(1))
    return ids


def _read_csv_rows(path: Path) -> list[dict[str, str]]:
    assert path.is_file(), f"Expected CSV file on disk: {path}"
    raw = path.read_text(encoding="utf-8")
    return list(csv.DictReader(io.StringIO(raw)))


def _assert_no_sayed_markers(text: str, context: str) -> None:
    for marker in SAYED_LEAK_MARKERS:
        assert marker not in text, (
            f"[{context}] Stage 1 Eng. Sayed contact marker {marker!r} leaked under LARA_STAGE_MODE='lara_only'"
        )


# ==============================================================================
# Tier 1 — Happy Path (10 Tests: F12-T1-01 .. F12-T1-10)
# ==============================================================================
def test_f12_t1_01(h: E2EHarness) -> None:
    c = h.new_client()
    for lg in ALL_LANGS:
        path = "/new-year-2027" if lg == "en" else f"/{lg}/new-year-2027"
        r = c.get(path, follow_redirects=False)
        assert r.status == 200, f"GET {path} returned {r.status}"
        assert_no_php_errors(r.text, f"GET {path}")
        assert f'lang="{lg}"' in r.text, f"Missing lang={lg!r} attribute on {path}"
        if lg == "ar":
            assert 'dir="rtl"' in r.text, f"Missing dir='rtl' on {path}"
        assert_no_raw_i18n_keys(
            r.text,
            prefixes=("ny2027_", "lara_", "hb_", "cg_", "ci_", "banner_"),
            context=path,
        )
        if lg in ("ar", "ru", "zh"):
            assert_native_script_present(extract_visible_text(r.text), lg, context=path)

        m_can = re.search(r'<link[^>]*rel=["\']canonical["\'][^>]*href=["\']([^"\']+)["\']', r.text, re.I)
        if not m_can:
            m_can = re.search(r'<link[^>]*href=["\']([^"\']+)["\'][^>]*rel=["\']canonical["\']', r.text, re.I)
        assert m_can and m_can.group(1).endswith(path), (
            f"Canonical on {path} should end with {path!r}, got {m_can.group(1) if m_can else None!r}"
        )
        hreflangs: set[str] = set()
        for link_tag in re.findall(r"<link\b[^>]*>", r.text, re.I):
            if re.search(r'rel=["\']alternate["\']', link_tag, re.I):
                m_hl = re.search(r'hreflang=["\']([^"\']+)["\']', link_tag, re.I)
                if m_hl:
                    hreflangs.add(m_hl.group(1))
        assert hreflangs >= (set(ALL_LANGS) | {"x-default"}), (
            f"Incomplete hreflang alternates on {path}: {hreflangs}"
        )

    redirect_cases = (
        ("/en/new-year-2027?gclid=test123&utm_source=google", "/new-year-2027?gclid=test123&utm_source=google"),
        ("/en/new-year-2027.php?gclid=test123", "/new-year-2027?gclid=test123"),
        ("/new-year-2027.php?gclid=test123", "/new-year-2027?gclid=test123"),
        ("/ar/new-year-2027.php?gclid=test123", "/ar/new-year-2027?gclid=test123"),
        ("/new-year-2027/?gclid=test123", "/new-year-2027?gclid=test123"),
    )
    for src, expected_suffix in redirect_cases:
        r301 = c.get(src, follow_redirects=False)
        assert r301.status == 301, f"Expected single-hop 301 on {src}, got {r301.status}"
        loc = r301.header("location")
        assert loc.endswith(expected_suffix), (
            f"Expected Location ending with {expected_suffix!r} for {src}, got {loc!r}"
        )

    r_sm = c.get("/sitemap.xml")
    assert r_sm.status == 200
    root = ET.fromstring(r_sm.text)
    ns_sm = "{http://www.sitemaps.org/schemas/sitemap/0.9}"
    ns_xh = "{http://www.w3.org/1999/xhtml}"
    ny_urls = []
    for u in root.findall(f"{ns_sm}url"):
        loc = u.findtext(f"{ns_sm}loc") or ""
        if loc.endswith("/new-year-2027"):
            ny_urls.append(u)
            alts = {a.attrib.get("hreflang") for a in u.findall(f"{ns_xh}link")}
            assert alts == (set(ALL_LANGS) | {"x-default"}), (
                f"Sitemap /new-year-2027 entry {loc} missing full 9 hreflangs: {alts}"
            )
    assert len(ny_urls) >= 8, (
        f"Expected all 8 localized /new-year-2027 URLs in sitemap.xml, found {len(ny_urls)}"
    )


def test_f12_t1_02(h: E2EHarness) -> None:
    c = h.new_client()
    for lg in ALL_LANGS:
        path = "/" if lg == "en" else f"/{lg}/"
        r = c.get(path)
        assert r.status == 200, f"GET {path} returned {r.status}"
        assert_no_php_errors(r.text, path)
        assert "ny2027-bar" in r.text, f"Missing .ny2027-bar sitewide ribbon on {path}"
        expected_hub = "/new-year-2027" if lg == "en" else f"/{lg}/new-year-2027"
        assert expected_hub in r.text, f"Missing link to {expected_hub} on {path}"
        assert "ny2027-hero" in r.text, f"Missing .ny2027-hero on {path}"
        assert "2027" in r.text, f"Missing 2027 celebratory theme copy on {path}"

        m_nav = re.search(r'<ul[^>]*class=["\'][^"\']*site-nav__list[^"\']*["\'][^>]*>([\s\S]*?)</ul>', r.text, re.I)
        assert m_nav, f"Missing .site-nav__list on {path}"
        nav_items = re.findall(r"<li\b", m_nav.group(1), re.I)
        assert len(nav_items) == 9, (
            f"Expected $sc_nav preserved strictly at 9 items on {path}, got {len(nav_items)}"
        )

        main_html = _extract_main_html(r.text)
        assert expected_hub in main_html and ("ny2027-" in main_html), (
            f"Missing NY2027 campaign spotlight inside <main> on {path}"
        )
        assert_no_raw_i18n_keys(r.text, prefixes=("ny2027_", "lara_"), context=path)

    r_en_home = c.get("/")
    r_en_ny = c.get("/new-year-2027")
    for label, txt in (("/", r_en_home.text), ("/new-year-2027", r_en_ny.text)):
        low = txt.lower()
        assert "egypt" in low and "sharm" in low, f"Expected global Egypt & Sharm El-Sheikh branding on {label}"
        assert "22" in txt and "24" in txt, f"Expected winter Red Sea 22–24°C conditions mention on {label}"


def test_f12_t1_03(h: E2EHarness) -> None:
    r = h.new_client().get("/new-year-2027")
    assert r.status == 200
    assert_no_php_errors(r.text, "GET /new-year-2027")
    main_html = _extract_main_html(r.text)
    main_low = main_html.lower()

    assert "4.9" in main_html, "Missing 4.9 rating milestone in /new-year-2027 gratitude section"
    assert ("3,270" in main_html or "3270" in main_html), "Missing 3,270+ review milestone on /new-year-2027"
    assert "adopt the blue" in main_low, "Missing PADI Adopt the Blue conservation milestone on /new-year-2027"
    assert "instructor" in main_low, "Missing instructor/team gratitude mention on /new-year-2027"

    gratitude_pos = main_low.find("adopt the blue")
    sales_pos = main_low.find("data-add-to-cart")
    assert gratitude_pos != -1 and sales_pos != -1, (
        f"Expected both gratitude ('Adopt the Blue') and sales ('data-add-to-cart') inside <main>: g={gratitude_pos}, s={sales_pos}"
    )
    assert gratitude_pos < sales_pos, (
        f"2026 Year-in-Review & Gratitude (offset {gratitude_pos}) MUST precede Starter Kit sales CTAs (offset {sales_pos})"
    )


def test_f12_t1_04(h: E2EHarness) -> None:
    catalog = _load_catalog_map(h)
    r = h.new_client().get("/new-year-2027")
    assert r.status == 200
    main_html = _extract_main_html(r.text)
    main_low = main_html.lower()

    # Fresh starts & resolutions anchors/SKUs
    assert "dsd-quick-reef" in main_html or "quick-discover-scuba-diving-house-reef" in main_html, (
        "Missing beginner dsd-quick-reef fresh-start offer on /new-year-2027"
    )
    assert ("check-dive" in main_html or "scuba-review" in main_html), (
        "Missing refresher check-dive / scuba-review mention on /new-year-2027"
    )
    assert ("owd" in main_html or "padi-open-water-diver-sharm-el-sheikh" in main_html), (
        "Missing PADI Open Water goal mention on /new-year-2027"
    )
    assert "/check-in" in main_html, "Missing /check-in 60s readiness link on /new-year-2027"

    # Value & smart spending clarity backed by real catalog values
    assert "€0" in main_html or "0€" in main_html, "Missing €0 deposit / zero hidden fees clarity on /new-year-2027"
    expected_saves = {
        str(int(v["save"]))
        for k, v in catalog.items()
        if k.startswith("bundle-") and v.get("save")
    }
    assert any(sv in main_html for sv in expected_saves), (
        f"Expected real catalog bundle savings ({sorted(expected_saves)}) on /new-year-2027"
    )

    # Zero fake discount markup
    for forbidden_pat in (
        r"<del\b",
        r"<s\b",
        r"line-through",
        r"regular_price",
        r"discount_pct",
        r"\b\d{2}%\s*off\b",
    ):
        assert not re.search(forbidden_pat, main_html, re.I), (
            f"Fake discount markup matching {forbidden_pat!r} detected on /new-year-2027"
        )


def test_f12_t1_05(h: E2EHarness) -> None:
    catalog = _load_catalog_map(h)
    r = h.new_client().get("/new-year-2027")
    assert r.status == 200
    main_html = _extract_main_html(r.text)

    # 1) Interactive Challenge, Poll & UGC
    for gid in POLL_GOAL_IDS:
        assert gid in main_html, f"Missing NY2027 poll goal_id {gid!r} on /new-year-2027"
    assert ("@seacollege.diveclub" in main_html or "@seacollegediveclub" in main_html), (
        "Missing @seacollege.diveclub UGC tag handle on /new-year-2027"
    )
    assert "#SeaCollege2027" in main_html, "Missing #SeaCollege2027 UGC hashtag on /new-year-2027"
    assert "ny2027_engage.php" in main_html, "Missing /handlers/ny2027_engage.php integration on /new-year-2027"
    csrf = extract_csrf_token(r.text)
    assert len(csrf) > 16

    # 2) Curated Starter Kits backed 100% by real data/catalog.php IDs
    kit_ids = _extract_starter_kit_ids(r.text)
    assert len(kit_ids) >= 4, f"Expected >= 4 curated Starter Kits with [data-add-to-cart], got {kit_ids}"
    for kid in kit_ids:
        assert kid in catalog and not catalog[kid]["hidden"], (
            f"Starter Kit ID {kid!r} is missing or hidden in data/catalog.php!"
        )

    # 3) VIP & Post-Holiday Loyalty Follow-Up
    assert "vip_followup" in main_html, "Missing vip_followup form/action on /new-year-2027"
    assert ("30" in main_html and ("11" in main_html or "loyalty" in main_html.lower() or "vip" in main_html.lower())), (
        "Missing returning-diver VIP / 11th+ €30 / loyalty perks on /new-year-2027"
    )

    # 4) Ready-to-Share Social Studio, Cairo 2027 Countdown & Canvas Share Card
    assert ("2027-01-01T00:00:00+02:00" in r.text or "2027-01-01" in r.text), (
        "Missing Cairo 2027-01-01T00:00:00+02:00 countdown target on /new-year-2027"
    )
    allow_selects = re.findall(r'class=["\'][^"\']*\ballow-select\b[^"\']*["\']', main_html, re.I)
    assert len(allow_selects) >= 3, (
        f"Expected >= 3 .allow-select copyable caption blocks on /new-year-2027, got {len(allow_selects)}"
    )
    assert "<canvas" in main_html.lower(), "Missing <canvas> PNG Share Card markup on /new-year-2027"


def test_f12_t1_06(h: E2EHarness) -> None:
    c = h.new_client()
    for route in ("/", "/contact", "/new-year-2027", "/ar/", "/ar/new-year-2027"):
        r = c.get(route)
        assert r.status == 200
        assert "wa.me/201033991525" in r.text, f"Missing Lara WhatsApp on {route}"
        assert "t.me/+201033991525" in r.text, f"Missing Lara Telegram on {route}"
        assert "info@seacollegediveclub.com" in r.text, f"Missing active Lara email on {route}"
        assert "+201033991525" in r.text, f"Missing Lara phone on {route}"
        _assert_no_sayed_markers(r.text, f"default lara_only {route}")

    r_home = c.get("/")
    lb_nodes = [n for n in extract_json_ld_nodes(r_home.text) if node_has_type(n, "LocalBusiness")]
    assert lb_nodes, "Missing LocalBusiness JSON-LD on /"
    cp = lb_nodes[0].get("contactPoint")
    assert isinstance(cp, dict) and cp.get("@type") == "ContactPoint", (
        f"Expected lara_only ContactPoint object (Lara), got {cp!r}"
    )
    cp_dump = json.dumps(cp)
    assert "+201033991525" in cp_dump and "info@seacollegediveclub.com" in cp_dump
    _assert_no_sayed_markers(cp_dump, "JSON-LD ContactPoint (lara_only)")

    for llms_ep in ("/llms.txt", "/ar/llms.txt", "/llms-full.txt"):
        r_l = c.get(llms_ep)
        assert r_l.status == 200
        assert "+201033991525" in r_l.text and "info@seacollegediveclub.com" in r_l.text
        assert "t.me/+201033991525" in r_l.text
        assert "/new-year-2027" in r_l.text
        _assert_no_sayed_markers(r_l.text, f"default lara_only {llms_ep}")

    _, r_ci = submit_public_diver_checkin(h, name="Lara Only Diver", phone="+447700900555")
    assert r_ci.status == 200
    ci_data = r_ci.json()
    assert ci_data.get("ok") is True
    assert "wa.me/201033991525" in str(ci_data.get("lara_wa_url", ""))
    assert ci_data.get("sayed_backup_wa_url") == ""
    assert ci_data.get("reservation_email") == "info@seacollegediveclub.com"
    _assert_no_sayed_markers(r_ci.text, "POST /handlers/diver_checkin.php (default lara_only)")


def test_f12_t1_07(h: E2EHarness) -> None:
    c = h.new_client()
    for path in ("/", "/new-year-2027"):
        r = c.get(path)
        assert r.status == 200
        assert 'data-placement="topbar_lara"' in r.text, (
            f"Missing data-placement='topbar_lara' on Lara topbar link on {path}"
        )
        drawer = _extract_lara_drawer_html(r.text)
        assert "wa.me/201033991525" in drawer
        assert "t.me/+201033991525" in drawer
        assert "info@seacollegediveclub.com" in drawer
        _assert_no_sayed_markers(drawer, f"#lara-drawer default lara_only on {path}")

        ql_match = re.search(r'class=["\'][^"\']*lara-drawer__ql-grid[^"\']*["\'][^>]*>([\s\S]*?)</div>', drawer, re.I)
        assert ql_match, f"Missing .lara-drawer__ql-grid inside #lara-drawer on {path}"
        ql_hrefs = re.findall(r'<a[^>]*href=["\']([^"\']+)["\']', ql_match.group(1), re.I)
        assert len(ql_hrefs) >= 6, f"Expected >= 6 quick links in #lara-drawer, got {len(ql_hrefs)}: {ql_hrefs}"
        assert any("/new-year-2027" in href for href in ql_hrefs), f"Missing /new-year-2027 quick link: {ql_hrefs}"
        assert any("/creatives" in href for href in ql_hrefs), f"Missing /creatives quick link: {ql_hrefs}"

        voice_m = re.search(r'class=["\'][^"\']*lara-drawer__voice[^"\']*["\'][^>]*>([\s\S]*?)</p>', drawer, re.I)
        assert voice_m and len(extract_visible_text(voice_m.group(1))) >= 20, "Missing Lara trust/guidance voice copy"

    r_item = c.get("/courses/padi-open-water-diver-sharm-el-sheikh")
    assert r_item.status == 200
    m_bar = re.search(r'<div[^>]*class=["\'][^"\']*mobile-item-bar[^"\']*["\'][^>]*>[\s\S]*?</div>', r_item.text, re.I)
    assert m_bar, "Missing .mobile-item-bar on item.php"
    assert "data-lara-toggle" in m_bar.group(0), (
        "Expected [data-lara-toggle] Talk-with-Lara trigger inside .mobile-item-bar on item.php"
    )


def test_f12_t1_08(h: E2EHarness) -> None:
    c = h.new_client()
    r = c.get("/handlers/ny2027_engage.php?action=poll_stats", follow_redirects=False)
    assert r.status == 200, f"GET poll_stats returned {r.status}: {r.text[:240]}"
    assert_no_php_errors(r.text, "GET ny2027_engage.php?action=poll_stats")
    assert "application/json" in r.header("content-type").lower()
    assert "sc_sid" not in r.header("set-cookie").lower(), (
        f"GET poll_stats MUST be SC_NO_SESSION (no Set-Cookie: sc_sid), got {r.header('set-cookie')!r}"
    )
    assert c.cookie_value("sc_sid") is None

    data = r.json()
    assert data.get("ok") is True, f"Expected ok=True from poll_stats, got {data!r}"
    counts = data.get("counts")
    assert isinstance(counts, dict), f"Expected counts dict, got {data!r}"
    for gid in POLL_GOAL_IDS:
        assert isinstance(counts.get(gid), int) and counts[gid] >= 0, (
            f"Expected integer count >= 0 for {gid!r}, got {counts!r}"
        )
    total = data.get("total")
    assert isinstance(total, int) and total == sum(counts[gid] for gid in POLL_GOAL_IDS), (
        f"Expected total == sum(counts), got total={total!r}, counts={counts!r}"
    )


def test_f12_t1_09(h: E2EHarness) -> None:
    uid = secrets.token_hex(4)
    challenge_guest = f"Klara Challenge {uid}"
    vip_guest = f"Marc VIP {uid}"
    nl_email = f"vip.nl.{uid}@example.com"

    # Verify default lara_only reservation notification email recipients (info@ active, no duplicate CC)
    lara_emails = json.loads(
        _run_php_cli(
            h,
            'require $argv[1] . "/includes/bootstrap.php"; '
            'echo json_encode(["to" => LEAD_NOTIFY_EMAIL, "cc" => LEAD_NOTIFY_CC_EMAIL], JSON_THROW_ON_ERROR);',
            args=[str(h.repo_root)],
        )
    )
    assert lara_emails["to"] == "info@seacollegediveclub.com", (
        f"Expected default LEAD_NOTIFY_EMAIL == info@seacollegediveclub.com, got {lara_emails!r}"
    )
    assert lara_emails["cc"] == "", (
        f"Expected empty default LEAD_NOTIFY_CC_EMAIL under lara_only, got {lara_emails!r}"
    )

    with _WebhookCaptureServer() as srv:
        h.write_secrets(extra={"CRM_WEBHOOK_URL": srv.url})
        try:
            c = h.new_client()
            r_pg = c.get("/new-year-2027")
            assert r_pg.status == 200
            csrf = extract_csrf_token(r_pg.text)

            # 1) poll_vote via application/x-www-form-urlencoded
            r_poll = c.post_form(
                "/handlers/ny2027_engage.php",
                {
                    "csrf_token": csrf,
                    "action": "poll_vote",
                    "lang": "en",
                    "goal_id": "first_breath",
                    "website": "",
                },
                headers={"Origin": h.base_url, "Referer": f"{h.base_url}/new-year-2027"},
            )
            assert r_poll.status == 200, f"poll_vote returned {r_poll.status}: {r_poll.text[:300]}"
            d_poll = r_poll.json()
            assert d_poll.get("ok") is True and d_poll.get("action") == "poll_vote"
            assert d_poll.get("goal_id") == "first_breath"
            assert isinstance(d_poll.get("counts"), dict) and d_poll["counts"]["first_breath"] >= 1
            assert d_poll.get("total", 0) >= 1
            assert str(d_poll.get("message", "")).strip() != ""
            assert "wa.me/201033991525" in str(d_poll.get("lara_wa_url", ""))
            assert d_poll.get("sayed_backup_wa_url") == ""
            assert d_poll.get("reservation_email") == "info@seacollegediveclub.com"

            r_stats = h.new_client().get("/handlers/ny2027_engage.php?action=poll_stats")
            assert r_stats.status == 200 and r_stats.json()["counts"]["first_breath"] >= 1

            # 2) challenge_submit via application/json + X-CSRF-Token header
            r_chal = c.post_json(
                "/handlers/ny2027_engage.php",
                {
                    "action": "challenge_submit",
                    "lang": "de",
                    "goal_id": "zero_to_30m",
                    "name": challenge_guest,
                    "country": "Germany",
                    "email": f"klara.{uid}@example.de",
                    "phone": "+491701234567",
                    "whatsapp": "+491701234567",
                    "dive_goal_note": f"Complete OWD + AOWD in Jan 2027 ({uid})",
                    "consent_marketing": "1",
                    "website": "",
                },
                headers={
                    "X-CSRF-Token": csrf,
                    "Origin": h.base_url,
                    "Referer": f"{h.base_url}/de/new-year-2027",
                },
            )
            assert r_chal.status == 200, f"challenge_submit returned {r_chal.status}: {r_chal.text[:300]}"
            d_chal = r_chal.json()
            assert d_chal.get("ok") is True and d_chal.get("action") == "challenge_submit"
            assert d_chal.get("goal_id") == "zero_to_30m"
            assert "wa.me/201033991525" in str(d_chal.get("lara_wa_url", ""))

            # 3) vip_followup via application/x-www-form-urlencoded
            r_vip = c.post_form(
                "/handlers/ny2027_engage.php",
                {
                    "csrf_token": csrf,
                    "action": "vip_followup",
                    "lang": "fr",
                    "goal_id": "tiran_wrecks",
                    "name": vip_guest,
                    "country": "France",
                    "email": f"marc.{uid}@example.fr",
                    "phone": "+33611223344",
                    "returning_diver": "1",
                    "last_dive_months": "4",
                    "preferred_month": "2027-02",
                    "dive_goal_note": f"Early access VIP booking ({uid})",
                    "consent_marketing": "1",
                    "website": "",
                },
                headers={"Origin": h.base_url, "Referer": f"{h.base_url}/fr/new-year-2027"},
            )
            assert r_vip.status == 200, f"vip_followup returned {r_vip.status}: {r_vip.text[:300]}"
            d_vip = r_vip.json()
            assert d_vip.get("ok") is True and d_vip.get("action") == "vip_followup"
            assert d_vip.get("goal_id") == "tiran_wrecks"

            # 4) newsletter.php NY2027 VIP opt-in integration (source=ny2027_vip)
            r_nl = c.post_form(
                "/handlers/newsletter.php",
                {
                    "csrf_token": csrf,
                    "email": nl_email,
                    "name": f"Nina NL {uid}",
                    "source": "ny2027_vip",
                    "website": "",
                },
                headers={
                    "Accept": "application/json",
                    "Origin": h.base_url,
                    "Referer": f"{h.base_url}/new-year-2027",
                },
            )
            assert r_nl.status == 200, f"newsletter.php returned {r_nl.status}: {r_nl.text[:300]}"
            d_nl = r_nl.json()
            assert d_nl.get("ok") is True and str(d_nl.get("event_id", "")).startswith("nl_")

            # Verify CSV persistence (ny2027_leads.csv, leads.csv, newsletter.csv)
            ny_csv = (h.storage_dir / "ny2027_leads.csv").read_text(encoding="utf-8")
            leads_csv = (h.storage_dir / "leads.csv").read_text(encoding="utf-8")
            nl_csv = (h.storage_dir / "newsletter.csv").read_text(encoding="utf-8")
            assert challenge_guest in ny_csv and vip_guest in ny_csv, (
                "Missing challenge_submit / vip_followup leads in ny2027_leads.csv"
            )
            assert challenge_guest in leads_csv and vip_guest in leads_csv, (
                "Missing challenge_submit / vip_followup leads in leads.csv"
            )
            assert nl_email in nl_csv, "Missing NY2027 VIP signup in newsletter.csv"

            # Verify ERP SQLite ingestion + lara.care notification (filtered by unique marker uid)
            assert h.erp_db_file.is_file(), "Expected ERP SQLite database created after ny2027_engage.php"
            conn = sqlite3.connect(str(h.erp_db_file), timeout=4.0)
            try:
                crm_names = [
                    r[0]
                    for r in conn.execute(
                        "SELECT guest_name FROM website_leads_crm WHERE guest_name LIKE ?",
                        (f"%{uid}%",),
                    ).fetchall()
                ]
                assert challenge_guest in crm_names and vip_guest in crm_names, (
                    f"Missing NY2027 leads in website_leads_crm: {crm_names}"
                )
                nl_crm_row = conn.execute(
                    "SELECT lead_type, email FROM website_leads_crm WHERE email = ?",
                    (nl_email,),
                ).fetchone()
                assert nl_crm_row == ("NY2027_NEWSLETTER_LEAD", nl_email), (
                    f"Expected ('NY2027_NEWSLETTER_LEAD', {nl_email!r}) in website_leads_crm, got {nl_crm_row!r}"
                )
                notif_rows = conn.execute(
                    "SELECT recipient_username, title_en, body_en FROM user_notifications "
                    "WHERE recipient_username = 'lara.care' AND (title_en LIKE ? OR body_en LIKE ?)",
                    (f"%{uid}%", f"%{uid}%"),
                ).fetchall()
                assert len(notif_rows) >= 3, (
                    f"Expected >= 3 lara.care notifications (challenge, VIP, newsletter) for {uid}, got {notif_rows!r}"
                )
            finally:
                conn.close()

            # Verify loopback CRM_WEBHOOK_URL Lead Sheet captures
            captured_payloads = [item["payload"] for item in srv.snapshot() if isinstance(item.get("payload"), dict)]
            ny_webhooks = [
                p
                for p in captured_payloads
                if p.get("type") == "lead" and str(p.get("form_id", "")).startswith("ny2027_")
            ]
            assert len(ny_webhooks) >= 2, (
                f"Expected >= 2 Lead Sheet webhook payloads (type='lead', form_id='ny2027_*') at CRM_WEBHOOK_URL stub, got {captured_payloads!r}"
            )
            form_ids = {str(p.get("form_id")) for p in ny_webhooks}
            assert "ny2027_challenge_submit" in form_ids and "ny2027_vip_followup" in form_ids, (
                f"Missing expected form_ids in captured webhooks: {form_ids}"
            )
            nl_webhooks = [
                p
                for p in captured_payloads
                if p.get("type") == "newsletter" and p.get("email") == nl_email and p.get("source") == "ny2027_vip"
            ]
            assert len(nl_webhooks) == 1, (
                f"Expected 1 newsletter webhook payload for {nl_email!r} (source='ny2027_vip'), got {captured_payloads!r}"
            )
        finally:
            h.write_secrets()


def test_f12_t1_10(h: E2EHarness) -> None:
    # Part 1: Verify all 18 WA/Phone/Telegram beacon keyPlacements allowlist (empty item_id, zero click IDs/UTMs/seller)
    with _WebhookCaptureServer() as srv:
        h.write_secrets(extra={"CRM_WEBHOOK_URL": srv.url})
        try:
            c = h.new_client()
            expected_kind_by_pl: dict[str, str] = {}
            for pl in KEY_WA_BEACON_PLACEMENTS:
                if pl.endswith("_call"):
                    kind = "phone_click"
                elif pl.endswith("_tg") or pl.endswith("_telegram"):
                    kind = "telegram_click"
                else:
                    kind = "whatsapp_click"
                expected_kind_by_pl[pl] = kind
                r = c.post_json(
                    "/handlers/wa_click_beacon.php",
                    {
                        "kind": kind,
                        "placement": pl,
                        "page_url": f"{h.base_url}/new-year-2027",
                        "lang": "en",
                        "item_id": "",
                        "item_name": f"Probe {pl}",
                        "value": 0,
                        "qty": 0,
                        "hotel": "",
                    },
                    headers={
                        "Origin": h.base_url,
                        "Referer": f"{h.base_url}/new-year-2027",
                    },
                )
                assert r.status == 204, f"wa_click_beacon.php returned {r.status} for placement={pl!r}"

            wa_csv = (h.storage_dir / "wa_clicks.csv").read_text(encoding="utf-8")
            for pl, expected_kind in expected_kind_by_pl.items():
                assert pl in wa_csv, f"Placement {pl!r} not logged in wa_clicks.csv"
                assert expected_kind in wa_csv, f"Kind {expected_kind!r} not logged in wa_clicks.csv"

            hook_pairs = {
                (str(item["payload"].get("placement")), str(item["payload"].get("kind")))
                for item in srv.snapshot()
                if isinstance(item.get("payload"), dict) and item["payload"].get("type") == "whatsapp_click"
            }
            missing_hooks = set(expected_kind_by_pl.items()) - hook_pairs
            assert not missing_hooks, (
                f"Placements/kinds missing from wa_click_beacon.php $keyPlacements CRM webhook fan-out: {sorted(missing_hooks)}"
            )
        finally:
            h.write_secrets()

    # Part 2: Verify all 18 Hadeer banner themes in data/hadeer_creatives.php + disk WebPs + sc_hadeer_banner()
    php_manifest = (
        'define("ROOT_DIR", $argv[1]); '
        'require $argv[1] . "/includes/bootstrap.php"; '
        'require $argv[1] . "/includes/promo_banners.php"; '
        '$m = require $argv[1] . "/data/hadeer_creatives.php"; '
        '$resolved = []; '
        'foreach (($m["banners"] ?? []) as $pl => $themes) { '
        '  foreach ($themes as $th => $cfg) { '
        '    $resolved[$pl][$th] = sc_hadeer_banner($pl, $th) !== null; '
        '  } '
        '} '
        'echo json_encode(["banners" => $m["banners"] ?? [], "resolved" => $resolved], JSON_THROW_ON_ERROR);'
    )
    m_data = json.loads(_run_php_cli(h, php_manifest, args=[str(h.repo_root)]))
    banners = m_data["banners"]
    resolved = m_data["resolved"]

    assets_dir = h.repo_root / "assets"
    for placement, expected_themes in EXPECTED_BANNER_THEMES.items():
        assert placement in banners, f"Missing banner placement {placement!r} in data/hadeer_creatives.php"
        for theme in expected_themes:
            assert theme in banners[placement], f"Missing ({placement}, {theme}) in data/hadeer_creatives.php"
            assert resolved.get(placement, {}).get(theme) is True, (
                f"sc_hadeer_banner({placement!r}, {theme!r}) returned null"
            )
            rel_img = str(banners[placement][theme]["img"]).lstrip("/")
            jpg_p = assets_dir / rel_img
            assert jpg_p.is_file(), f"Missing banner JPG {jpg_p}"
            stem = str(jpg_p)[:-4]
            assert Path(stem + ".webp").is_file(), f"Missing full WebP {stem}.webp"
            for tw in (320, 480, 640):
                assert Path(f"{stem}-{tw}w.webp").is_file(), f"Missing responsive WebP {stem}-{tw}w.webp"

    # Part 3: Verify all 17 live-wired banners across ELEVEN_BANNER_TARGET_PAGES + 3 companion pages
    pub = h.new_client()
    live_pages = [p for _, p in ELEVEN_BANNER_TARGET_PAGES] + [
        "/gallery",
        "/tours/white-island-ras-mohammed-boat-trip",
        "/courses/mega-bundle-open-water-advanced-sharm",
    ]
    observed_pairs: set[tuple[str, str]] = set()
    for path in live_pages:
        r_p = pub.get(path)
        assert r_p.status == 200, f"Banner page {path} returned {r_p.status}"
        for tag in re.findall(r"<(?:aside|section)\b[^>]*data-promo-placement=[^>]*>", r_p.text, re.I):
            assert "promo-banner--studio" in tag, f"Expected promo-banner--studio class on {path}: {tag[:160]}"
            m_pl = re.search(r'data-promo-placement=["\']([^"\']+)["\']', tag, re.I)
            m_th = re.search(r'data-banner-theme=["\']([^"\']+)["\']', tag, re.I)
            if m_pl and m_th:
                observed_pairs.add((m_pl.group(1), m_th.group(1)))

    all_18 = {(pl, th) for pl, ths in EXPECTED_BANNER_THEMES.items() for th in ths}
    # top/intro is manifest-backed while no static template currently passes 'intro' to render_top_promo_banner()
    expected_live_17 = all_18 - {("top", "intro")}
    missing_live = expected_live_17 - observed_pairs
    assert not missing_live, (
        f"Expected all 17 live-wired Hadeer banners rendered across core pages; missing: {sorted(missing_live)}"
    )


def test_f12_t1_11(h: E2EHarness) -> None:
    uid = secrets.token_hex(4)
    c = h.new_client()

    # 1) GET /s/fady & GET /ar/s/fady Lara-only brochure checks
    for route, is_ar in (("/s/fady", False), ("/ar/s/fady", True)):
        r = c.get(route)
        assert r.status == 200, f"GET {route} returned {r.status}"
        assert_no_php_errors(r.text, route)
        x_rob = r.header("x-robots-tag").lower()
        assert "noindex" in x_rob and "nofollow" in x_rob, (
            f"Expected X-Robots-Tag: noindex, nofollow on {route}, got {x_rob!r}"
        )
        if is_ar:
            assert 'dir="rtl"' in r.text, f"Expected dir='rtl' on {route}"
        assert "const DUAL_STAGE = false" in r.text, f"Expected const DUAL_STAGE = false on {route}"
        assert ("10 3399 1525" in r.text or "201033991525" in r.text), f"Missing Lara phone on {route}"
        _assert_no_sayed_markers(r.text, f"GET {route} (default lara_only)")

    # 2) POST /handlers/seller_link_booking.php for seller="fady" + deduplication + /s/website direct
    with _WebhookCaptureServer() as srv:
        h.write_secrets(extra={"CRM_WEBHOOK_URL": srv.url})
        try:
            c_fady = h.new_client()
            r_pg = c_fady.get("/s/fady")
            assert r_pg.status == 200
            csrf_fady = extract_csrf_token(r_pg.text)
            trip_dt = future_iso_date(16)
            payload_fady = {
                "csrf_token": csrf_fady,
                "seller": "fady",
                "lang": "en",
                "guest_name": f"Brochure Dual Guest {uid}",
                "phone": f"+447700{int(uid[:6], 16) % 900000 + 100000}",
                "guest_email": f"slb.fady.{uid}@example.com",
                "hotel_name": "Rixos Premium Seagate",
                "room_no": "412",
                "trip_code": "exc-white-island-ras-mohammed-boat",
                "trip_date": trip_dt,
                "adults": 2,
                "children": 1,
                "infants": 0,
            }
            hdrs_fady = {
                "Origin": h.base_url,
                "Referer": f"{h.base_url}/s/fady",
                "X-CSRF-Token": csrf_fady,
            }
            r1 = c_fady.post_json("/handlers/seller_link_booking.php", payload_fady, headers=hdrs_fady)
            assert r1.status == 200, f"seller_link_booking.php fady returned {r1.status}: {r1.text[:300]}"
            d1 = r1.json()
            assert d1.get("ok") is True
            vo_no = str(d1.get("voucher_no", ""))
            assert re.fullmatch(r"SLB-\d{5}", vo_no), f"Unexpected voucher_no: {vo_no!r}"
            assert d1.get("dual_stage") is False
            assert "wa.me/201033991525" in str(d1.get("lara_wa_url", ""))
            assert d1.get("sayed_backup_wa_url") == ""
            assert d1.get("reservation_email") == "info@seacollegediveclub.com"
            assert d1.get("seller_username") == "fady.sales"

            # Verify loopback webhook & user_notifications
            snaps_1 = [s["payload"] for s in srv.snapshot() if isinstance(s.get("payload"), dict)]
            assert len(snaps_1) == 1, f"Expected 1 webhook after initial fady booking, got {snaps_1!r}"
            wh = snaps_1[0]
            assert (
                wh.get("type") == "lead"
                and wh.get("form_id") == "seller_link_booking"
                and wh.get("seller") == "fady"
                and wh.get("seller_username") == "fady.sales"
                and wh.get("sales_rep") == "FADY"
            ), f"Unexpected seller_link_booking webhook payload: {wh!r}"

            conn = sqlite3.connect(str(h.erp_db_file), timeout=4.0)
            try:
                notifs_1 = conn.execute(
                    "SELECT recipient_username FROM user_notifications "
                    "WHERE notif_type = 'NEW_LINK_BOOKING' AND voucher_no = ?",
                    (vo_no,),
                ).fetchall()
                rcpts_1 = [r[0] for r in notifs_1]
                assert "lara.care" in rcpts_1 and "fady.sales" in rcpts_1, (
                    f"Expected NEW_LINK_BOOKING for lara.care & fady.sales, got {rcpts_1!r}"
                )
                notif_count_1 = len(rcpts_1)
            finally:
                conn.close()

            # 3) Re-POST identical payload (allow_duplicate omitted) -> deduplicated: True, 0 extra webhooks/rows
            r2 = c_fady.post_json("/handlers/seller_link_booking.php", payload_fady, headers=hdrs_fady)
            assert r2.status == 200, f"Deduplicated re-POST returned {r2.status}: {r2.text[:300]}"
            d2 = r2.json()
            assert d2.get("ok") is True and d2.get("deduplicated") is True
            assert d2.get("voucher_no") == vo_no
            assert len(srv.snapshot()) == 1, "Deduplicated seller_link_booking fired a duplicate webhook!"

            conn = sqlite3.connect(str(h.erp_db_file), timeout=4.0)
            try:
                rf_cnt = conn.execute(
                    "SELECT COUNT(*) FROM reservations_fact WHERE voucher_no = ?",
                    (vo_no,),
                ).fetchone()[0]
                assert rf_cnt == 1, f"Expected 1 row in reservations_fact for {vo_no}, got {rf_cnt}"
                notif_cnt_2 = conn.execute(
                    "SELECT COUNT(*) FROM user_notifications WHERE notif_type = 'NEW_LINK_BOOKING' AND voucher_no = ?",
                    (vo_no,),
                ).fetchone()[0]
                assert notif_cnt_2 == notif_count_1, (
                    f"Deduplicated re-POST inserted duplicate user_notifications ({notif_cnt_2} vs {notif_count_1})"
                )
            finally:
                conn.close()

            # 4) /s/website direct online booking -> website.online, 0 commission
            c_web = h.new_client()
            r_wpg = c_web.get("/s/website")
            assert r_wpg.status == 200
            csrf_web = extract_csrf_token(r_wpg.text)
            r_web = c_web.post_json(
                "/handlers/seller_link_booking.php",
                {
                    "csrf_token": csrf_web,
                    "seller": "website",
                    "lang": "en",
                    "guest_name": f"Website Direct {uid}",
                    "phone": f"+49170{int(uid[:6], 16) % 9000000 + 1000000}",
                    "guest_email": f"slb.web.{uid}@example.com",
                    "hotel_name": "Savoy Sharm El Sheikh",
                    "trip_code": "owd",
                    "trip_date": future_iso_date(18),
                    "adults": 1,
                },
                headers={
                    "Origin": h.base_url,
                    "Referer": f"{h.base_url}/s/website",
                    "X-CSRF-Token": csrf_web,
                },
            )
            assert r_web.status == 200, f"seller_link_booking.php website returned {r_web.status}: {r_web.text[:300]}"
            dw = r_web.json()
            assert dw.get("ok") is True
            vo_web = str(dw.get("voucher_no", ""))
            assert dw.get("seller_username") == "website.online"
            assert float(dw.get("commission_egp", -1)) == 0.0

            conn = sqlite3.connect(str(h.erp_db_file), timeout=4.0)
            try:
                crm_w = conn.execute(
                    "SELECT online_seller_account, owner_agent, seller_username "
                    "FROM website_leads_crm WHERE linked_voucher_no = ?",
                    (vo_web,),
                ).fetchone()
                assert crm_w == ("website.online", "lara", ""), (
                    f"Expected ('website.online', 'lara', '') for /s/website lead, got {crm_w!r}"
                )
                notifs_w = [
                    r[0]
                    for r in conn.execute(
                        "SELECT recipient_username FROM user_notifications "
                        "WHERE notif_type = 'NEW_LINK_BOOKING' AND voucher_no = ?",
                        (vo_web,),
                    ).fetchall()
                ]
                assert "lara.care" in notifs_w and "website.online" in notifs_w, (
                    f"Expected NEW_LINK_BOOKING for lara.care & website.online, got {notifs_w!r}"
                )
            finally:
                conn.close()
        finally:
            h.write_secrets()


def test_f12_t1_12(h: E2EHarness) -> None:
    # 1) Batched PHP CLI probe for 6-zone multilingual hotel matching, 8-lang WA links (dual), review replies & GBP email parser
    php_batch = (
        'require $argv[1] . "/includes/bootstrap.php"; '
        'require_once $argv[1] . "/includes/lara_concierge_brain.php"; '
        'require_once $argv[1] . "/includes/omnichannel_crm.php"; '
        'require_once $argv[1] . "/includes/lara_reviews_concierge.php"; '
        '$hotelCases = [ '
        '  "nabq_en" => lara_match_hotel_zone("Rixos Premium Seagate"), '
        '  "nabq_ar" => lara_match_hotel_zone("نحن مقيمون في فندق ريكسوس سيجيت"), '
        '  "montazah_en" => lara_match_hotel_zone("Baron Resort Sharm El Sheikh"), '
        '  "soho_en" => lara_match_hotel_zone("Four Seasons Resort Sharm El Sheikh"), '
        '  "soho_zh" => lara_match_hotel_zone("我们住在Four Seasons酒店，几点来接？"), '
        '  "soho_savoy" => lara_match_hotel_zone("Savoy Sharm El Sheikh"), '
        '  "coral_en" => lara_match_hotel_zone("Pickup from Domina?"), '
        '  "coral_ar" => lara_match_hotel_zone("دومينا كورال باي شرم الشيخ"), '
        '  "naama_en" => lara_match_hotel_zone("Swissotel Sharm El Sheikh"), '
        '  "naama_alias" => lara_match_hotel_zone("Diar El Rabwa Resort"), '
        '  "hadaba_en" => lara_match_hotel_zone("Jaz Fanara Resort in Ras Um Sid"), '
        '  "hadaba_ar" => lara_match_hotel_zone("فندق جاز فنارة راس ام السيد"), '
        ']; '
        '$waDual = []; '
        'foreach (["en","ru","it","pl","de","fr","ar","zh"] as $lg) { '
        '  $waDual[$lg] = sc_crm_build_localized_wa_links([ '
        '    "guest_name" => "Elena", "phone" => "+49 170 8889900", "lang" => $lg, '
        '    "interest_items" => "PADI Open Water", "estimated_eur" => 400, "linked_voucher_no" => "SLB-77889" '
        '  ]); '
        '} '
        '$waEmpty = sc_crm_build_localized_wa_links(["guest_name" => "NoPhone", "phone" => "", "lang" => "en"]); '
        '$waSelf  = sc_crm_build_localized_wa_links(["guest_name" => "SelfPhone", "phone" => "+20 10 3399 1525", "lang" => "en"]); '
        '$revPos  = lara_generate_review_reply("google", "Sophie Laurent", 5, "Amazing yacht day at Ras Mohammed!"); '
        '$revCon  = lara_generate_review_reply("google", "Luca", 2, "Short dive time, room for improvement."); '
        '$gbpSample = "You received a new review when you\'ve replied.\n\nMarco Rossi\n\nWonderful PADI instructors and warm winter Red Sea!\n\nReply to review\n<https://business.google.com/n/15687555981863554557/reviews/AbCdEf12345?hl=en>"; '
        '$gbpParsed = lara_parse_gbp_email_reviews($gbpSample); '
        'echo json_encode([ '
        '  "hotels" => $hotelCases, "wa_dual" => $waDual, "wa_empty" => $waEmpty, "wa_self" => $waSelf, '
        '  "rev_pos" => $revPos, "rev_con" => $revCon, "gbp_parsed" => $gbpParsed '
        '], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);'
    )
    h.write_secrets(extra={"GEMINI_API_KEY": ""})
    try:
        res = json.loads(_run_php_cli(h, php_batch, extra_env={"LARA_STAGE_MODE": "dual"}, args=[str(h.repo_root)]))

        expected_windows = {
            "nabq_en": "07:35",
            "nabq_ar": "07:35",
            "montazah_en": "07:55",
            "soho_en": "07:50",
            "soho_zh": "07:50",
            "soho_savoy": "07:50",
            "coral_en": "07:40",
            "coral_ar": "07:40",
            "naama_en": "07:30",
            "naama_alias": "07:30",
            "hadaba_en": "07:20",
            "hadaba_ar": "07:20",
        }
        for key, exp_win in expected_windows.items():
            z = res["hotels"].get(key)
            assert isinstance(z, dict) and exp_win in str(z.get("window", "")), (
                f"6-zone hotel match failed for {key!r}: expected window {exp_win!r}, got {z!r}"
            )

        for lg in ALL_LANGS:
            links = res["wa_dual"][lg]
            assert links["guest_has_phone"] is True and links["target_phone"] == "491708889900"
            assert "wa.me/201033991525" in links["lara_confirm_url"]
            assert "wa.me/201114567886" in links["sayed_confirm_url"]
            assert links["lara_email_url"].startswith("mailto:info@seacollegediveclub.com")
            ci_dec = urllib.parse.unquote(links["checkin_url"])
            exp_ci = "/check-in" if lg == "en" else f"/{lg}/check-in"
            assert exp_ci in ci_dec, f"Expected {exp_ci!r} inside {lg} checkin_url: {ci_dec!r}"

        for fallback_key in ("wa_empty", "wa_self"):
            fb = res[fallback_key]
            assert fb["guest_has_phone"] is False and fb["target_phone"] == "201033991525", (
                f"Expected fallback to Lara 201033991525 for {fallback_key}, got {fb!r}"
            )

        # Verify 8-lang sc_crm_build_localized_wa_links under LARA_STAGE_MODE='lara_only'
        php_wa_stage2 = (
            'require $argv[1] . "/includes/bootstrap.php"; '
            'require_once $argv[1] . "/includes/omnichannel_crm.php"; '
            '$out = []; '
            'foreach (["en","ru","it","pl","de","fr","ar","zh"] as $lg) { '
            '  $out[$lg] = sc_crm_build_localized_wa_links(["guest_name" => "Elena", "phone" => "+491708889900", "lang" => $lg]); '
            '} '
            'echo json_encode($out, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);'
        )
        wa_s2 = json.loads(
            _run_php_cli(h, php_wa_stage2, extra_env={"LARA_STAGE_MODE": "lara_only"}, args=[str(h.repo_root)])
        )
        for lg in ALL_LANGS:
            assert wa_s2[lg]["sayed_confirm_url"] == ""
            _assert_no_sayed_markers(json.dumps(wa_s2[lg]), f"sc_crm_build_localized_wa_links({lg}, lara_only)")

        assert res["rev_pos"]["sentiment"] == "positive" and "Sophie" in res["rev_pos"]["reply"]
        assert res["rev_con"]["sentiment"] == "constructive"
        assert "info@seacollegediveclub.com" in res["rev_con"]["reply"]
        assert "+20 10 3399 1525" in res["rev_con"]["reply"]

        gbp_items = res["gbp_parsed"]
        assert len(gbp_items) == 1 and gbp_items[0]["review_id"] == "AbCdEf12345"
        assert "15687555981863554557" in gbp_items[0]["reply_url"]

        # 2) Offline CLI docs/lara_meta_inbox.php simulate & status
        cli_script = str(h.repo_root / "docs" / "lara_meta_inbox.php")
        sim_proc = subprocess.run(
            ["php", cli_script, "simulate", "Happy New Year 2027! #SeaCollege2027"],
            cwd=str(h.repo_root),
            env=h.clean_php_env(),
            capture_output=True,
            text=True,
            check=False,
        )
        assert sim_proc.returncode == 0, f"simulate exited {sim_proc.returncode}: {sim_proc.stderr}"
        assert "Intent: new_year_2027" in sim_proc.stdout and "/new-year-2027" in sim_proc.stdout

        st_proc = subprocess.run(
            ["php", cli_script, "status"],
            cwd=str(h.repo_root),
            env=h.clean_php_env(),
            capture_output=True,
            text=True,
            check=False,
        )
        assert st_proc.returncode == 1 and "META_ACCESS_TOKEN is empty" in st_proc.stdout, (
            f"Expected exit 1 ('META_ACCESS_TOKEN is empty') with scrubbed offline env, got rc={st_proc.returncode}, out={st_proc.stdout!r}"
        )
    finally:
        h.write_secrets()


# ==============================================================================
# Tier 2 — Boundary, Security, Stage 2 Cutover & Mobile RTL (13 Tests: F12-T2-01 .. F12-T2-13)
# ==============================================================================
def test_f12_t2_01(h: E2EHarness) -> None:
    stats_before = h.new_client().get("/handlers/ny2027_engage.php?action=poll_stats").json()

    c = h.new_client()
    valid_csrf = extract_csrf_token(c.get("/new-year-2027").text)
    tampered_csrf = valid_csrf[:-1] + ("0" if valid_csrf[-1] != "0" else "1")

    bad_cases = (
        ("missing_csrf", {"action": "poll_vote", "goal_id": "first_breath"}, {"Origin": h.base_url}),
        ("forged_csrf", {"csrf_token": "forged_123.deadbeef", "action": "poll_vote", "goal_id": "first_breath"}, {"Origin": h.base_url}),
        ("tampered_csrf", {"csrf_token": tampered_csrf, "action": "challenge_submit", "goal_id": "zero_to_30m", "name": "Tamper Probe"}, {"Origin": h.base_url}),
        ("bad_origin", {"csrf_token": valid_csrf, "action": "vip_followup", "goal_id": "tiran_wrecks", "name": "Evil Origin"}, {"Origin": "https://evil-phish.example"}),
    )
    for label, fields, hdrs in bad_cases:
        r = c.post_form("/handlers/ny2027_engage.php", fields, headers=hdrs)
        assert r.status == 403, f"[{label}] Expected HTTP 403, got {r.status}: {r.text[:240]}"
        data = r.json()
        assert data.get("ok") is False and data.get("error") == "csrf", (
            f"[{label}] Expected {{ok: false, error: 'csrf'}}, got {data!r}"
        )

    assert not (h.storage_dir / "ny2027_leads.csv").exists(), "Rejected CSRF request wrote ny2027_leads.csv"
    assert not (h.storage_dir / "leads.csv").exists(), "Rejected CSRF request wrote leads.csv"
    stats_after = h.new_client().get("/handlers/ny2027_engage.php?action=poll_stats").json()
    assert stats_after["total"] == stats_before["total"], "Rejected CSRF vote altered poll_stats!"


def test_f12_t2_02(h: E2EHarness) -> None:
    with _WebhookCaptureServer() as srv:
        h.write_secrets(extra={"CRM_WEBHOOK_URL": srv.url})
        try:
            c = h.new_client()
            csrf = extract_csrf_token(c.get("/new-year-2027").text)

            # 1) Non-empty honeypot `website` must store zero CSV/ERP/webhook
            r_hp = c.post_form(
                "/handlers/ny2027_engage.php",
                {
                    "csrf_token": csrf,
                    "action": "challenge_submit",
                    "lang": "en",
                    "goal_id": "first_breath",
                    "name": "HoneypotBotProbe",
                    "email": "bot@spam.invalid",
                    "phone": "+441234567890",
                    "dive_goal_note": "Spam note",
                    "website": "https://spam.invalid",
                },
                headers={"Origin": h.base_url},
            )
            assert r_hp.status in (200, 400), f"Unexpected honeypot status {r_hp.status}"
            if (h.storage_dir / "ny2027_leads.csv").is_file():
                assert "HoneypotBotProbe" not in (h.storage_dir / "ny2027_leads.csv").read_text(encoding="utf-8")
            if (h.storage_dir / "leads.csv").is_file():
                assert "HoneypotBotProbe" not in (h.storage_dir / "leads.csv").read_text(encoding="utf-8")
            if h.erp_db_file.is_file():
                conn_hp = sqlite3.connect(str(h.erp_db_file), timeout=4.0)
                try:
                    hp_rows = conn_hp.execute(
                        "SELECT guest_name FROM website_leads_crm WHERE guest_name LIKE '%HoneypotBotProbe%'"
                    ).fetchall()
                    assert not hp_rows, f"Honeypot probe persisted into website_leads_crm: {hp_rows!r}"
                finally:
                    conn_hp.close()
            assert not srv.snapshot(), f"Honeypot probe fired CRM webhook: {srv.snapshot()!r}"

            # 2) Invalid action / goal_id returns 400/422
            r_bad_act = c.post_form(
                "/handlers/ny2027_engage.php",
                {"csrf_token": csrf, "action": "evil_drop", "goal_id": "first_breath"},
                headers={"Origin": h.base_url},
            )
            assert r_bad_act.status in (400, 422) and r_bad_act.json().get("ok") is False

            r_bad_goal = c.post_form(
                "/handlers/ny2027_engage.php",
                {"csrf_token": csrf, "action": "poll_vote", "goal_id": "not_a_real_goal"},
                headers={"Origin": h.base_url},
            )
            assert r_bad_goal.status in (400, 422) and r_bad_goal.json().get("ok") is False

            # 3) XSS payload in name / dive_goal_note is escaped across API & /admin Inbox
            xss_name = "<script>window.__ny_xss=1</script>Zoe"
            xss_note = "<img src=x onerror=\"window.__ny_xss=2\">Dive2027"
            r_xss = c.post_form(
                "/handlers/ny2027_engage.php",
                {
                    "csrf_token": csrf,
                    "action": "challenge_submit",
                    "lang": "en",
                    "goal_id": "family_yacht",
                    "name": xss_name,
                    "email": "zoe.xss@example.com",
                    "phone": "+447700900444",
                    "dive_goal_note": xss_note,
                    "consent_marketing": "1",
                    "website": "",
                },
                headers={"Origin": h.base_url},
            )
            assert r_xss.status == 200, f"XSS challenge_submit failed: {r_xss.status} {r_xss.text[:240]}"
            msg = str(r_xss.json().get("message", ""))
            assert "<script>" not in msg and "onerror=" not in msg

            with h.browser_page() as (_, page, _):
                admin = AdminDriver(h)
                admin.login_ui(page)
                admin.open_tab(page, "settings-inbox")
                page.wait_for_timeout(300)
                assert page.evaluate("() => window.__ny_xss") is None, (
                    "XSS payload from ny2027_engage.php executed inside /admin Unified Inbox!"
                )
        finally:
            h.write_secrets()


def test_f12_t2_03(h: E2EHarness) -> None:
    c1 = h.new_client()
    csrf1 = extract_csrf_token(c1.get("/new-year-2027").text)
    r1 = c1.post_form(
        "/handlers/ny2027_engage.php",
        {
            "csrf_token": csrf1,
            "action": "challenge_submit",
            "lang": "en",
            "goal_id": "first_breath",
            "name": "=CMD|' /C calc'!A0",
            "dive_goal_note": "+1+1",
            "email": "inj1@example.com",
            "phone": "+491701111111",
            "consent_marketing": "1",
            "website": "",
        },
        headers={"Origin": h.base_url},
    )
    assert r1.status == 200, f"Formula injection case 1 failed: {r1.status}"

    r2 = c1.post_form(
        "/handlers/ny2027_engage.php",
        {
            "csrf_token": csrf1,
            "action": "vip_followup",
            "lang": "en",
            "goal_id": "tiran_wrecks",
            "name": "-2+2",
            "dive_goal_note": "@SUM(1,1)",
            "email": "inj2@example.com",
            "phone": "+491702222222",
            "consent_marketing": "1",
            "website": "",
        },
        headers={"Origin": h.base_url},
    )
    assert r2.status == 200, f"Formula injection case 2 failed: {r2.status}"

    for csv_name in ("ny2027_leads.csv", "leads.csv"):
        rows = _read_csv_rows(h.storage_dir / csv_name)
        assert len(rows) >= 2, f"Expected >= 2 rows in {csv_name}"
        all_cells = [val for row in rows for val in row.values() if val]
        for raw_payload in ("=CMD|", "+1+1", "-2+2", "@SUM(1,1)"):
            matching = [cell for cell in all_cells if raw_payload in cell]
            assert matching, f"Expected neutralized {raw_payload!r} in {csv_name}, cells={all_cells[:20]}"
            for cell in matching:
                assert cell.startswith("'"), (
                    f"Unneutralized CSV formula cell {cell!r} in {csv_name} (missing leading apostrophe)"
                )


def test_f12_t2_04(h: E2EHarness) -> None:
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()
    pub = h.new_client()

    # 1) Explicit CMS LARA_STAGE_MODE="dual" with Lara's default number keeps Stage 1 coexistence active
    for lara_val in ("201033991525", "+20 10 3399 1525"):
        r_save = save_global_settings(admin, c, csrf, {"LARA_STAGE_MODE": "dual", "WHATSAPP_NUMBER": lara_val})
        assert r_save.status == 200
        r_home = pub.get("/")
        assert r_home.status == 200
        assert 'data-placement="topbar_sayed"' in r_home.text and "wa.me/201114567886" in r_home.text, (
            f"Saving CMS WHATSAPP_NUMBER={lara_val!r} broke Stage 1 Sayed coexistence (topbar_sayed missing)!"
        )
        r_contact = pub.get("/contact")
        assert "201033991525" in r_contact.text and "201114567886" in r_contact.text

    # 2) Saving a distinct non-Lara number activates SC_HAS_CMS_WA_OVERRIDE cleanly
    r_ovr = save_global_settings(admin, c, csrf, {"WHATSAPP_NUMBER": "201114567886"})
    assert r_ovr.status == 200
    r_home_ovr = pub.get("/")
    assert r_home_ovr.status == 200
    assert "wa.me/201114567886" in r_home_ovr.text
    assert 'data-placement="topbar_sayed"' not in r_home_ovr.text, (
        "Expected topbar_sayed duplicate suppressed when SC_HAS_CMS_WA_OVERRIDE overrides WHATSAPP_NUMBER"
    )


def test_f12_t2_05(h: E2EHarness) -> None:
    h.write_secrets(extra={"LARA_STAGE_MODE": "lara_only", "GEMINI_API_KEY": ""})
    try:
        pub = h.new_client()
        guest_routes = (
            "/",
            "/ar/",
            "/new-year-2027",
            "/ar/new-year-2027",
            "/contact",
            "/ar/contact",
            "/faq",
            "/creatives",
            "/llms.txt",
            "/ar/llms.txt",
            "/llms-full.txt",
            "/s/fady",
            "/app",
        )
        for route in guest_routes:
            r = pub.get(route)
            assert r.status == 200, f"GET {route} returned {r.status}"
            _assert_no_sayed_markers(r.text, f"GET {route}")

        # Verify LocalBusiness JSON-LD under lara_only
        lb = [n for n in extract_json_ld_nodes(pub.get("/").text) if node_has_type(n, "LocalBusiness")][0]
        _assert_no_sayed_markers(json.dumps(lb), "JSON-LD LocalBusiness")

        # Verify /handlers/diver_checkin.php under lara_only
        _, r_ci = submit_public_diver_checkin(h, name="Stage2 CheckIn", phone="+447700900888")
        assert r_ci.status == 200
        ci_json = r_ci.json()
        assert ci_json.get("sayed_backup_wa_url") == "", (
            f"Expected empty sayed_backup_wa_url under lara_only, got {ci_json.get('sayed_backup_wa_url')!r}"
        )
        assert "wa.me/201033991525" in str(ci_json.get("lara_wa_url", ""))
        _assert_no_sayed_markers(r_ci.text, "POST /handlers/diver_checkin.php")

        # Verify /handlers/ny2027_engage.php under lara_only
        c_ny = h.new_client()
        csrf_ny = extract_csrf_token(c_ny.get("/new-year-2027").text)
        r_ny = c_ny.post_form(
            "/handlers/ny2027_engage.php",
            {
                "csrf_token": csrf_ny,
                "action": "vip_followup",
                "lang": "en",
                "goal_id": "zero_to_30m",
                "name": "Stage2 NY Guest",
                "email": "stage2@example.com",
                "phone": "+447700900889",
                "consent_marketing": "1",
                "website": "",
            },
            headers={"Origin": h.base_url},
        )
        assert r_ny.status == 200
        ny_json = r_ny.json()
        assert ny_json.get("sayed_backup_wa_url") == "", (
            f"Expected empty sayed_backup_wa_url from ny2027_engage.php under lara_only, got {ny_json!r}"
        )
        assert "wa.me/201033991525" in str(ny_json.get("lara_wa_url", ""))
        _assert_no_sayed_markers(r_ny.text, "POST /handlers/ny2027_engage.php")

        # Verify /handlers/seller_link_booking.php under lara_only
        c_slb = h.new_client()
        r_slb_pg = c_slb.get("/s/fady")
        assert r_slb_pg.status == 200
        csrf_slb = extract_csrf_token(r_slb_pg.text)
        r_slb = c_slb.post_json(
            "/handlers/seller_link_booking.php",
            {
                "csrf_token": csrf_slb,
                "seller": "fady",
                "lang": "en",
                "guest_name": "Stage2 Brochure Guest",
                "phone": "+447700900777",
                "guest_email": "slb.stage2@example.com",
                "hotel_name": "Rixos Premium Seagate",
                "trip_code": "exc-white-island-ras-mohammed-boat",
                "trip_date": future_iso_date(10),
                "adults": 2,
            },
            headers={
                "Origin": h.base_url,
                "Referer": f"{h.base_url}/s/fady",
                "X-CSRF-Token": csrf_slb,
            },
        )
        assert r_slb.status == 200, f"seller_link_booking.php returned {r_slb.status}: {r_slb.text[:300]}"
        slb_json = r_slb.json()
        assert slb_json.get("ok") is True
        assert slb_json.get("sayed_backup_wa_url") == "", (
            f"Expected empty sayed_backup_wa_url from seller_link_booking.php under lara_only, got {slb_json!r}"
        )
        assert slb_json.get("dual_stage") is False, (
            f"Expected dual_stage is False from seller_link_booking.php under lara_only, got {slb_json!r}"
        )
        assert "201033991525" in str(slb_json.get("lara_wa_url", ""))
        assert slb_json.get("reservation_email") == "info@seacollegediveclub.com"
        _assert_no_sayed_markers(r_slb.text, "POST /handlers/seller_link_booking.php")

        # Verify sc_crm_build_localized_wa_links() + LEAD_NOTIFY_CC_EMAIL + lara_generate_review_reply() + lara_generate_reply() + lara_match_hotel_zone() via PHP CLI
        php_probe = (
            'require $argv[1] . "/includes/bootstrap.php"; '
            'require_once $argv[1] . "/includes/omnichannel_crm.php"; '
            'require_once $argv[1] . "/includes/lara_concierge_brain.php"; '
            'require_once $argv[1] . "/includes/lara_reviews_concierge.php"; '
            '$links = sc_crm_build_localized_wa_links(["guest_name" => "Clara", "phone" => "+491701112233", "lang" => "en", "interest_items" => "OWD", "estimated_eur" => 400]); '
            '$rep1 = lara_generate_reply("What is your WhatsApp, email and phone number?", "messenger", "Clara"); '
            '$rep2 = lara_generate_reply("How much is the Open Water course?", "messenger", "Clara"); '
            '$rep3 = lara_generate_reply("What time is hotel pickup from Rixos Premium Seagate?", "messenger", "Clara"); '
            '$rev  = lara_generate_review_reply("google", "Marco", 2, "Short dive time"); '
            '$zones = [ '
            '  "rixos" => lara_match_hotel_zone("We stay at Rixos Premium Seagate"), '
            '  "baron" => lara_match_hotel_zone("Pickup at Baron Resort Sharm El Sheikh?"), '
            '  "reef"  => lara_match_hotel_zone("Transfer from Reef Oasis Beach Resort"), '
            ']; '
            'echo json_encode(['
            '  "notify_email" => LEAD_NOTIFY_EMAIL, '
            '  "notify_cc" => LEAD_NOTIFY_CC_EMAIL, '
            '  "links" => $links, '
            '  "rep1" => $rep1, '
            '  "rep2" => $rep2, '
            '  "rep3" => $rep3, '
            '  "rev" => $rev, '
            '  "zones" => $zones'
            '], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);'
        )
        probe = json.loads(_run_php_cli(h, php_probe, args=[str(h.repo_root)]))

        assert probe["notify_email"] == "info@seacollegediveclub.com"
        assert probe["notify_cc"] == "", (
            f"Expected empty LEAD_NOTIFY_CC_EMAIL under lara_only, got {probe['notify_cc']!r}"
        )

        links = probe["links"]
        assert links.get("sayed_confirm_url") == "", (
            f"Expected empty sayed_confirm_url under lara_only, got {links!r}"
        )
        assert "wa.me/201033991525" in str(links.get("lara_confirm_url", ""))
        assert "info@seacollegediveclub.com" in str(links.get("lara_email_url", ""))
        _assert_no_sayed_markers(json.dumps(links), "sc_crm_build_localized_wa_links()")

        rev_reply = str(probe["rev"].get("reply", ""))
        assert rev_reply.strip() != ""
        _assert_no_sayed_markers(rev_reply, "lara_generate_review_reply()")
        assert "info@seacollegediveclub.com" in rev_reply and (
            "20 10 3399 1525" in rev_reply or "201033991525" in rev_reply
        ), f"Expected Lara contact in constructive review reply under lara_only, got {rev_reply!r}"

        for key in ("rep1", "rep2", "rep3"):
            reply_txt = str(probe[key].get("reply", ""))
            assert reply_txt.strip() != ""
            _assert_no_sayed_markers(reply_txt, f"lara_generate_reply({key})")
        assert "201033991525" in probe["rep1"]["reply"] and "info@seacollegediveclub.com" in probe["rep1"]["reply"]
        assert "07:35" in probe["rep3"]["reply"], (
            f"Expected Rixos pickup window 07:35 in concierge reply, got {probe['rep3']['reply']!r}"
        )

        zones = probe["zones"]
        for hotel_key, expected_win_prefix in (("rixos", "07:35"), ("baron", "07:55"), ("reef", "07:20")):
            z = zones.get(hotel_key)
            assert isinstance(z, dict) and z.get("zone_name") and z.get("window"), (
                f"lara_match_hotel_zone() returned null/incomplete for {hotel_key}: {z!r}"
            )
            assert expected_win_prefix in str(z["window"]), (
                f"Expected pickup window starting {expected_win_prefix} for {hotel_key}, got {z!r}"
            )
    finally:
        h.write_secrets()


def test_f12_t2_06(h: E2EHarness) -> None:
    # Part A: 360px Arabic RTL zero-overflow & <bdi dir="ltr"> verification
    with h.browser_page(locale="ar-EG", viewport={"width": 360, "height": 800}) as (_, page, diag):
        for ar_route in ("/ar/new-year-2027", "/ar/"):
            resp = page.goto(f"{h.base_url}{ar_route}", wait_until="load")
            assert resp is not None and resp.status == 200
            metrics = page.evaluate(
                """() => {
                    const htmlEl = document.documentElement;
                    const nyBadge = document.querySelector('.ny2027-bar__badge, .ny2027-hero__badge');
                    return {
                        dir: htmlEl.getAttribute('dir'),
                        lang: htmlEl.getAttribute('lang'),
                        scrollWidth: htmlEl.scrollWidth,
                        nyLetterSpacing: nyBadge ? getComputedStyle(nyBadge).letterSpacing : 'normal',
                    };
                }"""
            )
            assert metrics["dir"] == "rtl" and metrics["lang"] == "ar"
            assert metrics["scrollWidth"] <= 362, (
                f"360px Arabic RTL horizontal overflow on {ar_route}: scrollWidth={metrics['scrollWidth']}"
            )
            assert metrics["nyLetterSpacing"] in ("normal", "0px"), (
                f"Arabic NY2027 badge letterSpacing must be normal/0px on {ar_route}, got {metrics['nyLetterSpacing']}"
            )
            ar_html = page.content()
            for tok in (
                "€0",
                "+20 10 3399 1525",
                "info@seacollegediveclub.com",
                "2027-01-01 00:00",
                "4.9",
                "#SeaCollege2027",
            ):
                assert_rtl_bidi_wrapped(ar_html, tok, context=ar_route)
            if ar_route == "/ar/new-year-2027":
                assert_rtl_bidi_wrapped(ar_html, "@seacollege.diveclub", context=ar_route)
        assert not diag.page_errors and not diag.csp_violations and not diag.failed_assets and not diag.console_errors, (
            f"F12-T2-06 AR RTL diagnostics failed: page_errors={diag.page_errors!r} "
            f"csp={diag.csp_violations!r} failed_assets={diag.failed_assets!r} console={diag.console_errors!r}"
        )

    # Part B: Multi-bundle CSS parity across all 8 CSS bundles (home, hub, prices, item, sites, gallery, about, base)
    all_css_bundle_routes = (
        "/",
        "/diving-courses-sharm-el-sheikh",
        "/prices",
        "/courses/padi-open-water-diver-sharm-el-sheikh",
        "/dive-sites-sharm-el-sheikh",
        "/gallery",
        "/about",
        "/new-year-2027",
        "/services",
        "/creatives",
        "/contact",
    )
    with h.browser_page(viewport={"width": 1280, "height": 860}) as (_, page, diag):
        for route in all_css_bundle_routes:
            resp = page.goto(f"{h.base_url}{route}", wait_until="load")
            assert resp is not None and resp.status == 200
            cs_data = page.evaluate(
                """() => {
                    const bar = document.querySelector('.ny2027-bar');
                    const widget = document.querySelector('.lara-widget');
                    const lara = document.querySelector('.lara-float');
                    const drawer = document.querySelector('#lara-drawer');
                    if (!bar || !widget || !lara || !drawer) return null;
                    const bCs = getComputedStyle(bar);
                    const wCs = getComputedStyle(widget);
                    const lCs = getComputedStyle(lara);
                    const dCs = getComputedStyle(drawer);
                    const lRect = lara.getBoundingClientRect();
                    return {
                        barDisplay: bCs.display,
                        barHeight: bar.getBoundingClientRect().height,
                        barBg: bCs.backgroundColor,
                        barBgImg: bCs.backgroundImage,
                        widgetPos: wCs.position,
                        widgetZIndex: wCs.zIndex,
                        widgetDisplay: wCs.display,
                        widgetFlexDir: wCs.flexDirection,
                        laraDisplay: lCs.display,
                        laraRadius: lCs.borderRadius,
                        laraWidth: lRect.width,
                        laraHeight: lRect.height,
                        drawerRadius: dCs.borderRadius,
                        drawerBg: dCs.backgroundColor,
                    };
                }"""
            )
            assert cs_data is not None, (
                f"Missing .ny2027-bar / .lara-widget / .lara-float / #lara-drawer on {route}"
            )
            assert cs_data["barDisplay"] != "none" and cs_data["barHeight"] >= 24, (
                f".ny2027-bar CSS missing or collapsed on {route}: {cs_data}"
            )
            assert cs_data["barBgImg"] != "none" or cs_data["barBg"] != "rgba(0, 0, 0, 0)", (
                f".ny2027-bar background styling missing in bundle for {route}: {cs_data}"
            )
            assert (
                cs_data["widgetPos"] == "fixed"
                and cs_data["widgetDisplay"] == "flex"
                and cs_data["widgetFlexDir"] == "column"
                and str(cs_data["widgetZIndex"]).isdigit()
                and int(cs_data["widgetZIndex"]) >= 100
            ), f".lara-widget fixed dock styling missing in bundle for {route}: {cs_data}"
            assert (
                cs_data["laraDisplay"] in ("flex", "inline-flex")
                and cs_data["laraRadius"] not in ("0px", "")
                and cs_data["laraWidth"] > 0
                and cs_data["laraHeight"] > 0
            ), f".lara-float desktop styling/visibility missing in bundle for {route}: {cs_data}"
            assert (
                cs_data["drawerRadius"] not in ("0px", "")
                and cs_data["drawerBg"] not in ("rgba(0, 0, 0, 0)", "transparent", "")
            ), f"#lara-drawer styling missing in bundle for {route}: {cs_data}"
        assert not diag.page_errors, f"JS errors across CSS bundle sweep: {diag.page_errors}"
        assert not diag.csp_violations, f"CSP violations across CSS bundle sweep: {diag.csp_violations}"
        assert not diag.failed_assets, f"Failed assets across CSS bundle sweep: {diag.failed_assets}"
        assert not diag.console_errors, f"Console errors across CSS bundle sweep: {diag.console_errors}"


def test_f12_t2_07(h: E2EHarness) -> None:
    # 1) GET guard: 0 Set-Cookie even when client already carries an sc_sid cookie
    c = h.new_client()
    c.set_cookie("sc_sid", "existing_sid_probe")
    r_def = c.get("/handlers/ny2027_engage.php", follow_redirects=False)
    assert r_def.status == 200 and r_def.json().get("ok") is True
    assert "sc_sid" not in r_def.header("set-cookie").lower(), (
        f"GET ny2027_engage.php (with existing sc_sid) emitted Set-Cookie: {r_def.header('set-cookie')!r}"
    )

    # 2) GET ?action= empty, unknown, and POST-only actions -> 400 invalid_action, 0 Set-Cookie
    for bad_q in ("", "unknown_act", "poll_vote", "challenge_submit", "vip_followup"):
        r_bad_get = c.get(f"/handlers/ny2027_engage.php?action={bad_q}", follow_redirects=False)
        assert r_bad_get.status == 400, f"Expected 400 for GET ?action={bad_q!r}, got {r_bad_get.status}"
        assert r_bad_get.json().get("error") == "invalid_action"
        assert "sc_sid" not in r_bad_get.header("set-cookie").lower()

    # 3) >64KB JSON & form-urlencoded POST bodies -> 413 payload_too_large
    c_post = h.new_client()
    csrf = extract_csrf_token(c_post.get("/new-year-2027").text)
    big_pad = "A" * 70000
    r_big_json = c_post.request(
        "POST",
        "/handlers/ny2027_engage.php",
        data=json.dumps({"csrf_token": csrf, "action": "poll_vote", "goal_id": "first_breath", "pad": big_pad}).encode("utf-8"),
        headers={
            "Content-Type": "application/json; charset=UTF-8",
            "Accept": "application/json",
            "X-CSRF-Token": csrf,
            "Origin": h.base_url,
        },
        follow_redirects=False,
    )
    assert r_big_json.status == 413 and r_big_json.json().get("error") == "payload_too_large", (
        f"Expected 413 payload_too_large for >64KB JSON, got {r_big_json.status}: {r_big_json.text[:200]}"
    )

    r_big_form = c_post.request(
        "POST",
        "/handlers/ny2027_engage.php",
        data=f"csrf_token={urllib.parse.quote(csrf)}&action=poll_vote&goal_id=first_breath&pad={big_pad}".encode("utf-8"),
        headers={
            "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8",
            "Accept": "application/json",
            "X-CSRF-Token": csrf,
            "Origin": h.base_url,
        },
        follow_redirects=False,
    )
    assert r_big_form.status == 413 and r_big_form.json().get("error") == "payload_too_large", (
        f"Expected 413 payload_too_large for >64KB form body, got {r_big_form.status}: {r_big_form.text[:200]}"
    )

    # 4) 6 malformed / non-object JSON bodies -> 400 invalid_action with zero PHP warnings
    malformed_bodies = (
        b'{"action":"poll_vote","goal_id":',
        b'["poll_vote","first_breath"]',
        b'"poll_vote"',
        b"12345",
        b"true",
        b"null",
    )
    for raw_b in malformed_bodies:
        r_mal = c_post.request(
            "POST",
            "/handlers/ny2027_engage.php",
            data=raw_b,
            headers={
                "Content-Type": "application/json; charset=UTF-8",
                "Accept": "application/json",
                "X-CSRF-Token": csrf,
                "Origin": h.base_url,
            },
            follow_redirects=False,
        )
        assert_no_php_errors(r_mal.text, f"Malformed JSON {raw_b!r}")
        assert r_mal.status == 400 and r_mal.json().get("error") == "invalid_action", (
            f"Expected 400 invalid_action for {raw_b!r}, got {r_mal.status}: {r_mal.text[:200]}"
        )

    # 5) 7 Origin/Referer spoof vectors carrying valid HMAC CSRF -> 403 csrf, 0 writes
    with _WebhookCaptureServer() as srv:
        h.write_secrets(extra={"CRM_WEBHOOK_URL": srv.url})
        try:
            spoof_headers = (
                {"Origin": "https://evil.example"},
                {"Origin": "https://seacollegediveclub.com.evil.example"},
                {"Origin": "null"},
                {"Origin": "https://seacollegediveclub.com@evil.example"},
                {"Referer": "https://evil.example/new-year-2027"},
                {"Referer": "https://seacollegediveclub.com.evil.example/new-year-2027"},
                {"Referer": ""},
            )
            for idx, sh in enumerate(spoof_headers):
                r_sp = c_post.post_form(
                    "/handlers/ny2027_engage.php",
                    {
                        "csrf_token": csrf,
                        "action": "vip_followup",
                        "goal_id": "first_breath",
                        "name": "Spoof Probe",
                        "email": "spoof@example.com",
                    },
                    headers={"X-CSRF-Token": csrf, **sh},
                )
                assert r_sp.status == 403, f"Spoof vector #{idx + 1} ({sh}) returned {r_sp.status}: {r_sp.text[:200]}"
                sp_json = r_sp.json()
                assert sp_json.get("ok") is False and sp_json.get("error") == "csrf"

            assert not (h.storage_dir / "ny2027_leads.csv").exists()
            assert not (h.storage_dir / "leads.csv").exists()
            assert h.new_client().get("/handlers/ny2027_engage.php?action=poll_stats").json()["total"] == 0
            assert srv.snapshot() == []
        finally:
            h.write_secrets()

    # 6) Leading \t and \r CSV formula payloads neutralized across ny2027_leads.csv & leads.csv
    r_tabcr = c_post.post_form(
        "/handlers/ny2027_engage.php",
        {
            "csrf_token": csrf,
            "action": "challenge_submit",
            "lang": "en",
            "goal_id": "first_breath",
            "name": "\t=1+1",
            "country": "\r+2+2",
            "dive_goal_note": "\t-3+3",
            "preferred_month": "\r@SUM(1,1)",
            "email": "tabcr@example.com",
            "website": "",
        },
        headers={"Origin": h.base_url},
    )
    assert r_tabcr.status == 200, f"Tab/CR challenge_submit returned {r_tabcr.status}: {r_tabcr.text[:200]}"
    for csv_name, exp_tokens in (
        ("ny2027_leads.csv", ("'=1+1", "'+2+2", "'-3+3", "'@SUM(1,1)")),
        ("leads.csv", ("'=1+1",)),
    ):
        rows = _read_csv_rows(h.storage_dir / csv_name)
        assert rows, f"Expected rows in {csv_name}"
        cells = [val for row in rows for val in row.values() if val]
        for cell in cells:
            assert not cell.startswith(("=", "+", "-", "@", "\t", "\r")), (
                f"Unsafe leading formula character in {csv_name}: {cell!r}"
            )
        for tok in exp_tokens:
            assert any(tok in cell for cell in cells), (
                f"Expected neutralized token {tok!r} in {csv_name}, cells={cells[:20]}"
            )

    # 7) C2 lock: RFC-4180 backslash-quote column split & NBSP/BOM/ZWSP formula neutralization in store_csv()
    c_c2 = h.new_client()
    csrf_c2 = extract_csrf_token(c_c2.get("/new-year-2027").text)
    bs_quote_name = 'foo\\",=CMD|calc'
    r_c2 = c_c2.post_json(
        "/handlers/ny2027_engage.php",
        {
            "action": "challenge_submit",
            "lang": "en",
            "goal_id": "first_breath",
            "name": bs_quote_name,
            "country": "\u00a0=SUM(1,1)",
            "dive_goal_note": "\ufeff=1+1",
            "preferred_month": "\u200b=1+1",
            "email": "c2probe@example.com",
            "website": "",
        },
        headers={"X-CSRF-Token": csrf_c2, "Origin": h.base_url, "X-Real-IP": "203.0.113.230"},
    )
    assert r_c2.status == 200, f"C2 challenge_submit returned {r_c2.status}: {r_c2.text[:200]}"
    raw_ny_rows = list(csv.reader(io.StringIO((h.storage_dir / "ny2027_leads.csv").read_text(encoding="utf-8"))))
    assert len(raw_ny_rows) >= 3
    hdr_len = len(raw_ny_rows[0])
    for r_i, raw_r in enumerate(raw_ny_rows[1:], start=1):
        assert len(raw_r) == hdr_len, (
            f"RFC-4180 column shift detected in ny2027_leads.csv row {r_i}: header_len={hdr_len} data_len={len(raw_r)} row={raw_r!r}"
        )
    c2_row = dict(zip(raw_ny_rows[0], raw_ny_rows[-1]))
    assert c2_row["name"] == bs_quote_name, f"Backslash-quote name corrupted: {c2_row['name']!r}"
    assert c2_row["country"] == "'\u00a0=SUM(1,1)", f"NBSP formula not neutralized: {c2_row['country']!r}"
    assert c2_row["dive_goal_note"] == "'\ufeff=1+1", f"BOM formula not neutralized: {c2_row['dive_goal_note']!r}"
    assert c2_row["preferred_month"] == "'\u200b=1+1", f"ZWSP formula not neutralized: {c2_row['preferred_month']!r}"

    # 8) DEFECT-P2-16 lock: inbox.export (channel=lara & channel=leads) neutralizes BOM/ZWSP/ZWNJ/ZWJ/\x01/\x7F/invalid UTF-8
    ie_uid = secrets.token_hex(4)
    lara_jsonl = h.storage_dir / "lara_inbox_log.jsonl"
    lara_jsonl_rows = [
        {
            "ts": "2026-12-22T10:10:00Z",
            "channel": "instagram_dm",
            "sender": f"ie_lara_{ie_uid}",
            "name": "\x7f=1+1",
            "text": "\u200c+1+1",
            "reply": "\u200d@SUM(1)",
            "lang": "en",
        },
        {
            "ts": "2026-12-22T10:11:00Z",
            "channel": "instagram_dm",
            "sender": f"ie_lara2_{ie_uid}",
            "name": "\ufeff=CMD|' /C calc'!A0",
            "text": "\u200b=1+1",
            "reply": "\x01+1+1",
            "lang": "en",
        },
        {
            "ts": "2026-12-22T10:11:30Z",
            "channel": "instagram_dm",
            "sender": f"ie_lara3_{ie_uid}",
            "name": "\u00ad=1+1",
            "text": "\u202a=1+1",
            "reply": "\u2066=1+1",
            "lang": "en",
        },
        {
            "ts": "2026-12-22T10:11:45Z",
            "channel": "instagram_dm",
            "sender": f"ie_lara4_{ie_uid}",
            "name": "\u3164=1+1",
            "text": "\u2061=1+1",
            "reply": "\u034f=1+1",
            "lang": "en",
        },
    ]
    with lara_jsonl.open("ab") as jf:
        for jr in lara_jsonl_rows:
            jf.write((json.dumps(jr, ensure_ascii=False) + "\n").encode("utf-8"))
        # Append invalid UTF-8 JSONL row? Note json_decode rejects invalid UTF-8, so seed invalid UTF-8 in SQLite leads below!
    assert h.new_client().get("/app").status == 200
    conn_ie = sqlite3.connect(str(h.erp_db_file), timeout=4.0)
    try:
        with conn_ie:
            inv_cmd_hex = b"=CMD|' /C calc'!A0\xff".hex()
            conn_ie.execute(
                f"INSERT INTO website_leads_crm (event_id, received_at, lead_type, lang, guest_name, phone, email, interest_items, people, trip_date, estimated_eur, final_paid_eur, status) "
                f"VALUES (?, '2026-12-22T10:12:00Z', 'BOOKING', 'en', CAST(X'{inv_cmd_hex}' AS TEXT), '+491701112200', '', '\x01+1+1', 1, '2027-01-15', 400, 0, 'NEW')",
                (f"ie_lead1_{ie_uid}",),
            )
            conn_ie.execute(
                "INSERT INTO website_leads_crm (event_id, received_at, lead_type, lang, guest_name, phone, email, interest_items, people, trip_date, estimated_eur, final_paid_eur, status) "
                "VALUES (?, '2026-12-22T10:13:00Z', 'BOOKING', 'en', ?, '+491701112201', '', ?, 1, '2027-01-15', 400, 0, 'NEW')",
                (f"ie_lead2_{ie_uid}", "\ufeff=CMD|' /C calc'!A0", "\u200b=1+1"),
            )
            conn_ie.execute(
                "INSERT INTO website_leads_crm (event_id, received_at, lead_type, lang, guest_name, phone, email, interest_items, people, trip_date, estimated_eur, final_paid_eur, status) "
                "VALUES (?, '2026-12-22T10:14:00Z', 'BOOKING', 'en', ?, '+491701112202', '', ?, 1, '2027-01-15', 400, 0, 'NEW')",
                (f"ie_lead3_{ie_uid}", "\x7f=1+1", "\u200c+1+1"),
            )
            conn_ie.execute(
                "INSERT INTO website_leads_crm (event_id, received_at, lead_type, lang, guest_name, phone, email, interest_items, people, trip_date, estimated_eur, final_paid_eur, status) "
                "VALUES (?, '2026-12-22T10:15:00Z', 'BOOKING', 'en', ?, '+491701112203', '', ?, 1, '2027-01-15', 400, 0, 'NEW')",
                (f"ie_lead4_{ie_uid}", "\u200d@SUM(1)", "\u00a0=1+1"),
            )
            for idx_p21, (nm_b, it_b) in enumerate((
                (b"\xf4\x90\x80\x80=1+1", b"\xf8\x88\x80\x80\x80=1+1"),
                (b"\xc3-CMD|' /C calc'!A0", b"\xff-A1+B1"),
                ("\xc3-".encode("latin1") + "СУММ(1)".encode("utf-8"), b"\xe2\x80\xaa=1+1"),
                (b"\xc2\xad=1+1", b"\xe3\x85\xa4=1+1"),
                (b"\xc3-CMD |' /C calc'!A0", b"\xc3-cmd\t|' /C calc'!A0"),
                (b"\xc3-CMD\xe2\x80\x8b|' /C calc'!A0", b"\xc3-A1 + B1"),
                (b"\xc3-A1/2", b"\xc3-A1/B1"),
                (b"\xc3-A1-B1", b"\xc3-A1-1"),
                (b"\xc3-A1%", b"\xc3-SUM\x01(1)"),
                (b"\xc3-SUM\x7f(1)", b"\xc3-Excel !A1"),
                (b"\xc3-A$1+B1", b"\xc3-A$1-1"),
                (b"\xc3-A$1", b"\xc3-A$1|x"),
                (b"\xc3-A1:B2+1", b"\xc3-A1:B2-1"),
                (b"\xc3-R1C1-1", b"\xc3-R[1]C[1]+1"),
                (b"\xc3-A1#", b"\xc3-A1#+1"),
                (b"\xc3-Table1[Price]", b"\xc3-Re\xcc\x81sume\xcc\x81!A1"),
                (b"\xc3-" + "विवरण!A1".encode("utf-8"), b"\xc3-" + "सुम(1)".encode("utf-8")),
                (b"\xc3-" + "ข้อมูล!A1".encode("utf-8"), b"\xc3-C\x00MD|' /C calc'!A0"),
                (b"\xc3-r1c1-1", b"\xc3-R1C1:R2C2+1"),
                (b"\xc3-R1C-1", b"\xc3-RC-1"),
                (b"\xc3-A:B-1", b"\xc3-Sheet1:Sheet3!A1"),
                (b"\xc3-A1 : B2 + 1", b"\xc3-A1:B2:C3+1"),
                (b"\xc3-MyRange#+1", b"\xc3-A1~B2+1"),
            )):
                conn_ie.execute(
                    f"INSERT INTO website_leads_crm (event_id, received_at, lead_type, lang, guest_name, phone, email, interest_items, people, trip_date, estimated_eur, final_paid_eur, status) "
                    f"VALUES (?, '2026-12-22T10:16:{idx_p21:02d}Z', 'BOOKING', 'en', CAST(X'{nm_b.hex()}' AS TEXT), '+4917011123{idx_p21:02d}', '', CAST(X'{it_b.hex()}' AS TEXT), 1, '2027-01-15', 400, 0, 'NEW')",
                    (f"ie_lead_p21_{idx_p21}_{ie_uid}",),
                )
    finally:
        conn_ie.close()
    adm_ie, _ = AdminDriver(h).require_authenticated_client()
    r_ie_lara = adm_ie.get("/handlers/admin_api.php?action=inbox.export&channel=lara")
    assert r_ie_lara.status == 200 and "text/csv" in r_ie_lara.header("content-type").lower()
    for tok_b in (
        b"'\x7f=1+1",
        b"'\xe2\x80\x8c+1+1",
        b"'\xe2\x80\x8d@SUM(1)",
        b"'\xef\xbb\xbf=CMD|' /C calc'!A0",
        b"'\xe2\x80\x8b=1+1",
        b"'\x01+1+1",
        b"'\xc2\xad=1+1",
        b"'\xe2\x80\xaa=1+1",
        b"'\xe2\x81\xa6=1+1",
        b"'\xe3\x85\xa4=1+1",
        b"'\xe2\x81\xa1=1+1",
        b"'\xcd\x8f=1+1",
    ):
        assert tok_b in r_ie_lara.body, f"DEFECT-P2-16/21: inbox.export(lara) leaked {tok_b!r}: {r_ie_lara.body!r}"
    r_ie_leads = adm_ie.get("/handlers/admin_api.php?action=inbox.export&channel=leads")
    assert r_ie_leads.status == 200 and "text/csv" in r_ie_leads.header("content-type").lower()
    for tok_b in (
        b"'=CMD|' /C calc'!A0\xff",
        b"'\x01+1+1",
        b"'\xef\xbb\xbf=CMD|' /C calc'!A0",
        b"'\xe2\x80\x8b=1+1",
        b"'\x7f=1+1",
        b"'\xe2\x80\x8c+1+1",
        b"'\xe2\x80\x8d@SUM(1)",
        b"'\xc2\xa0=1+1",
        b"'\xf4\x90\x80\x80=1+1",
        b"'\xf8\x88\x80\x80\x80=1+1",
        b"'\xc3-CMD|' /C calc'!A0",
        b"'\xff-A1+B1",
        b"'\xc3-" + "СУММ(1)".encode("utf-8"),
        b"'\xe2\x80\xaa=1+1",
        b"'\xc2\xad=1+1",
        b"'\xe3\x85\xa4=1+1",
        b"'\xc3-CMD |' /C calc'!A0",
        b"'\xc3-cmd\t|' /C calc'!A0",
        b"'\xc3-CMD\xe2\x80\x8b|' /C calc'!A0",
        b"'\xc3-A1 + B1",
        b"'\xc3-A1/2",
        b"'\xc3-A1/B1",
        b"'\xc3-A1-B1",
        b"'\xc3-A1-1",
        b"'\xc3-A1%",
        b"'\xc3-SUM\x01(1)",
        b"'\xc3-SUM\x7f(1)",
        b"'\xc3-Excel !A1",
        b"'\xc3-A$1+B1",
        b"'\xc3-A$1-1",
        b"'\xc3-A$1",
        b"'\xc3-A$1|x",
        b"'\xc3-A1:B2+1",
        b"'\xc3-A1:B2-1",
        b"'\xc3-R1C1-1",
        b"'\xc3-R[1]C[1]+1",
        b"'\xc3-A1#",
        b"'\xc3-A1#+1",
        b"'\xc3-Table1[Price]",
        b"'\xc3-Re\xcc\x81sume\xcc\x81!A1",
        b"'\xc3-" + "विवरण!A1".encode("utf-8"),
        b"'\xc3-" + "सुम(1)".encode("utf-8"),
        b"'\xc3-" + "ข้อมูล!A1".encode("utf-8"),
        b"'\xc3-CMD|' /C calc'!A0",
        b"'\xc3-r1c1-1",
        b"'\xc3-R1C1:R2C2+1",
        b"'\xc3-R1C-1",
        b"'\xc3-RC-1",
        b"'\xc3-A:B-1",
        b"'\xc3-Sheet1:Sheet3!A1",
        b"'\xc3-A1 : B2 + 1",
        b"'\xc3-A1:B2:C3+1",
        b"'\xc3-MyRange#+1",
        b"'\xc3-A1~B2+1",
    ):
        assert tok_b in r_ie_leads.body, f"DEFECT-P2-16/21/24/28: inbox.export(leads) leaked {tok_b!r}: {r_ie_leads.body!r}"




def test_f12_t2_08(h: E2EHarness) -> None:
    with _WebhookCaptureServer() as srv:
        h.write_secrets(extra={"CRM_WEBHOOK_URL": srv.url})
        try:
            # 1) Anonymous challenge_submit (no contact/note) + invalid lang -> poll increments, 0 phantom leads
            c1 = h.new_client()
            csrf1 = extract_csrf_token(c1.get("/new-year-2027").text)
            r_anon = c1.post_json(
                "/handlers/ny2027_engage.php",
                {
                    "action": "challenge_submit",
                    "lang": "xx_invalid",
                    "goal_id": "zero_to_30m",
                    "name": "",
                    "country": "",
                    "email": "",
                    "phone": "",
                    "whatsapp": "",
                    "dive_goal_note": "",
                    "website": "",
                },
                headers={"X-CSRF-Token": csrf1, "Origin": h.base_url},
            )
            assert r_anon.status == 200, f"Anonymous challenge_submit returned {r_anon.status}: {r_anon.text[:240]}"
            d_anon = r_anon.json()
            assert d_anon.get("ok") is True and d_anon.get("event_id", "") == ""
            assert d_anon["counts"]["zero_to_30m"] == 1
            assert "#SeaCollege2027" in d_anon.get("message", "") and "registered" in d_anon.get("message", "").lower()
            assert "/ en]" in urllib.parse.unquote(str(d_anon.get("lara_wa_url", "")))
            assert not (h.storage_dir / "ny2027_leads.csv").exists()
            assert not (h.storage_dir / "leads.csv").exists()
            assert srv.snapshot() == []

            # 2) Note+country-only challenge_submit + "<script>" lang -> "NY2027 Challenger (Canada)" & lang=="en"
            c2 = h.new_client()
            csrf2 = extract_csrf_token(c2.get("/new-year-2027").text)
            r_detail = c2.post_json(
                "/handlers/ny2027_engage.php",
                {
                    "action": "challenge_submit",
                    "lang": "<script>",
                    "goal_id": "tiran_wrecks",
                    "name": "",
                    "country": "Canada",
                    "email": "",
                    "phone": "",
                    "whatsapp": "",
                    "dive_goal_note": "Dive Jackson Reef in Q1 2027",
                    "website": "",
                },
                headers={"X-CSRF-Token": csrf2, "Origin": h.base_url},
            )
            assert r_detail.status == 200, f"Detail challenge_submit returned {r_detail.status}: {r_detail.text[:240]}"
            d_det = r_detail.json()
            assert str(d_det.get("event_id", "")).startswith("ny27_")
            assert d_det["counts"]["tiran_wrecks"] == 1
            ny_rows = _read_csv_rows(h.storage_dir / "ny2027_leads.csv")
            assert len(ny_rows) == 1
            assert ny_rows[0]["name"] == "NY2027 Challenger (Canada)" and ny_rows[0]["lang"] == "en"
            snaps = [s["payload"] for s in srv.snapshot() if isinstance(s.get("payload"), dict)]
            assert len(snaps) == 1 and snaps[0].get("lang") == "en"

            # 3) C1 lock: 422 validation errors do NOT poison public X-Real-IP rate-limit bucket (422 -> immediate 200 -> duplicate 429)
            c3 = h.new_client()
            csrf3 = extract_csrf_token(c3.get("/new-year-2027").text)
            vip_hdrs = {"Origin": h.base_url, "X-Real-IP": "203.0.113.210"}
            r_v1 = c3.post_form(
                "/handlers/ny2027_engage.php",
                {"csrf_token": csrf3, "action": "vip_followup", "name": "A", "email": "", "phone": "", "whatsapp": ""},
                headers=vip_hdrs,
            )
            assert r_v1.status == 422
            j_v1 = r_v1.json()
            assert j_v1.get("error") == "validation"
            assert "name" in j_v1.get("errors", {}) and "contact" in j_v1.get("errors", {})

            r_v2 = c3.post_form(
                "/handlers/ny2027_engage.php",
                {
                    "csrf_token": csrf3,
                    "action": "vip_followup",
                    "name": "Valid Guest",
                    "email": "not-an-email",
                    "phone": "abc",
                    "whatsapp": "12",
                },
                headers=vip_hdrs,
            )
            assert r_v2.status == 422
            j_v2 = r_v2.json()
            assert set(j_v2.get("errors", {}).keys()) >= {"email", "phone", "whatsapp"}

            pre_total = h.new_client().get("/handlers/ny2027_engage.php?action=poll_stats").json()["total"]
            r_v3 = c3.post_form(
                "/handlers/ny2027_engage.php",
                {
                    "csrf_token": csrf3,
                    "action": "vip_followup",
                    "goal_id": "",
                    "name": "Recovered VIP",
                    "email": "ok.vip@example.com",
                    "website": "",
                },
                headers=vip_hdrs,
            )
            assert r_v3.status == 200 and r_v3.json().get("ok") is True, (
                f"Expected immediate 200 after 422 validation errors (public X-Real-IP non-poisoned), got {r_v3.status}: {r_v3.text[:200]}"
            )
            r_v4 = c3.post_form(
                "/handlers/ny2027_engage.php",
                {
                    "csrf_token": csrf3,
                    "action": "vip_followup",
                    "goal_id": "",
                    "name": "Dup VIP",
                    "email": "dup.vip@example.com",
                    "website": "",
                },
                headers=vip_hdrs,
            )
            assert r_v4.status == 429, f"Expected rapid duplicate after valid 200 vip_followup to return 429, got {r_v4.status}"
            post_total = h.new_client().get("/handlers/ny2027_engage.php?action=poll_stats").json()["total"]
            assert post_total == pre_total, "vip_followup with empty goal_id='' must not inflate poll_stats"

            # 4) Remaining 4 public-IP 422 -> immediate valid 200 -> duplicate 429 checks (ny2027_invalid_goal, lead_capture, newsletter, diver_checkin)
            goal_hdrs = {"Origin": h.base_url, "X-Real-IP": "203.0.113.211"}
            r_g_bad = c3.post_form(
                "/handlers/ny2027_engage.php",
                {"csrf_token": csrf3, "action": "poll_vote", "goal_id": "bad_goal"},
                headers=goal_hdrs,
            )
            assert r_g_bad.status == 422
            r_g_ok = c3.post_form(
                "/handlers/ny2027_engage.php",
                {"csrf_token": csrf3, "action": "poll_vote", "goal_id": "first_breath"},
                headers=goal_hdrs,
            )
            assert r_g_ok.status == 200, f"ny2027_invalid_goal recovery failed: {r_g_ok.status}: {r_g_ok.text[:200]}"
            r_g_dup = c3.post_form(
                "/handlers/ny2027_engage.php",
                {"csrf_token": csrf3, "action": "poll_vote", "goal_id": "first_breath"},
                headers=goal_hdrs,
            )
            assert r_g_dup.status == 429

            c4 = h.new_client()
            csrf4 = extract_csrf_token(c4.get("/contact").text)
            lc_hdrs = {"Origin": h.base_url, "Accept": "application/json", "X-Real-IP": "203.0.113.212"}
            r_lc_bad = c4.post_form(
                "/handlers/lead_capture.php",
                {"csrf_token": csrf4, "form_id": "contact", "name": "A", "phone": "12", "consent": ""},
                headers=lc_hdrs,
            )
            assert r_lc_bad.status == 422
            r_lc_ok = c4.post_form(
                "/handlers/lead_capture.php",
                {"csrf_token": csrf4, "form_id": "contact", "name": "Recovered Lead", "phone": "+491701112233", "consent": "1"},
                headers=lc_hdrs,
            )
            assert r_lc_ok.status == 200, f"lead_capture recovery failed: {r_lc_ok.status}: {r_lc_ok.text[:200]}"
            r_lc_dup = c4.post_form(
                "/handlers/lead_capture.php",
                {"csrf_token": csrf4, "form_id": "contact", "name": "Dup Lead", "phone": "+491701112233", "consent": "1"},
                headers=lc_hdrs,
            )
            assert r_lc_dup.status == 429

            nl_hdrs = {"Origin": h.base_url, "Accept": "application/json", "X-Real-IP": "203.0.113.213"}
            r_nl_bad = c4.post_form(
                "/handlers/newsletter.php",
                {"csrf_token": csrf4, "email": "not-an-email"},
                headers=nl_hdrs,
            )
            assert r_nl_bad.status == 422
            r_nl_ok = c4.post_form(
                "/handlers/newsletter.php",
                {"csrf_token": csrf4, "email": "recovered.nl@example.com"},
                headers=nl_hdrs,
            )
            assert r_nl_ok.status == 200, f"newsletter recovery failed: {r_nl_ok.status}: {r_nl_ok.text[:200]}"
            r_nl_dup = c4.post_form(
                "/handlers/newsletter.php",
                {"csrf_token": csrf4, "email": "dup.nl@example.com"},
                headers=nl_hdrs,
            )
            assert r_nl_dup.status == 429

            ci_hdrs = {"Origin": h.base_url, "Accept": "application/json", "X-Real-IP": "203.0.113.214"}
            r_ci_bad = c4.post_form(
                "/handlers/diver_checkin.php",
                {"csrf_token": csrf4, "name": "A", "phone": "12"},
                headers=ci_hdrs,
            )
            assert r_ci_bad.status == 422
            r_ci_ok = c4.post_form(
                "/handlers/diver_checkin.php",
                {"csrf_token": csrf4, "name": "Recovered Checkin", "phone": "+491701112244", "medical_waiver": "1"},
                headers=ci_hdrs,
            )
            assert r_ci_ok.status == 200, f"diver_checkin recovery failed: {r_ci_ok.status}: {r_ci_ok.text[:200]}"
            r_ci_dup = c4.post_form(
                "/handlers/diver_checkin.php",
                {"csrf_token": csrf4, "name": "Dup Checkin", "phone": "+491701112244", "medical_waiver": "1"},
                headers=ci_hdrs,
            )
            assert r_ci_dup.status == 429

            # 4b) C1-R1 lock: diver_checkin.php validates uploads in memory & consumes rate limit BEFORE writing checkin_docs/
            import base64 as _b64
            import concurrent.futures as _cf
            import threading as _th

            tiny_png = _b64.b64decode(
                "iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=="
            )
            bad_php = b"<?php echo 'not_an_image'; ?>"
            docs_dir = h.storage_dir / "checkin_docs"

            def _list_doc_files() -> tuple[list[Path], list[Path]]:
                if not docs_dir.is_dir():
                    return ([], [])
                imgs = sorted(
                    p for p in docs_dir.iterdir()
                    if p.is_file() and p.name != ".htaccess" and not p.name.endswith(".meta.json")
                )
                metas = sorted(p for p in docs_dir.iterdir() if p.is_file() and p.name.endswith(".meta.json"))
                return (imgs, metas)

            # 5 rapid 422s (valid PNG passport + invalid PHP license) -> 0 files written, rate limit not consumed
            c_up = h.new_client()
            csrf_up = extract_csrf_token(c_up.get("/check-in").text)
            up_hdrs = {"Origin": h.base_url, "Accept": "application/json", "X-Real-IP": "203.0.113.250"}
            up_fields = {"csrf_token": csrf_up, "name": "Upload Guard", "phone": "+491701112255", "medical_waiver": "1"}
            bad_statuses = []
            for _ in range(5):
                rb = c_up.post_multipart(
                    "/handlers/diver_checkin.php",
                    up_fields,
                    [
                        ("passport_file", "passport.png", "image/png", tiny_png),
                        ("license_file", "bad.php", "application/x-php", bad_php),
                    ],
                    headers=up_hdrs,
                )
                bad_statuses.append(rb.status)
            imgs_0, metas_0 = _list_doc_files()
            assert bad_statuses == [422, 422, 422, 422, 422], f"Expected 5x 422 on invalid license upload, got {bad_statuses!r}"
            assert imgs_0 == [] and metas_0 == [], f"C1-R1 orphan files persisted on 422: imgs={imgs_0!r}, metas={metas_0!r}"

            # Immediate valid upload succeeds (200) with exactly 2 files + 2 .meta.json
            r_up_ok = c_up.post_multipart(
                "/handlers/diver_checkin.php",
                up_fields,
                [
                    ("passport_file", "passport.png", "image/png", tiny_png),
                    ("license_file", "license.png", "image/png", tiny_png),
                ],
                headers=up_hdrs,
            )
            assert r_up_ok.status == 200, f"Valid upload after 422s failed: {r_up_ok.status}: {r_up_ok.text[:240]}"
            imgs_1, metas_1 = _list_doc_files()
            assert len(imgs_1) == 2 and len(metas_1) == 2, f"Expected exactly 2 images + 2 metas, got {len(imgs_1)} / {len(metas_1)}"

            # Immediate duplicate valid upload -> 429, file count unchanged
            r_up_dup = c_up.post_multipart(
                "/handlers/diver_checkin.php",
                up_fields,
                [
                    ("passport_file", "passport.png", "image/png", tiny_png),
                    ("license_file", "license.png", "image/png", tiny_png),
                ],
                headers=up_hdrs,
            )
            assert r_up_dup.status == 429, f"Expected 429 on duplicate upload, got {r_up_dup.status}"
            imgs_2, metas_2 = _list_doc_files()
            assert len(imgs_2) == 2 and len(metas_2) == 2, f"Duplicate 429 wrote orphan files: {len(imgs_2)} / {len(metas_2)}"

            # 6-thread concurrent valid upload test (same public IP 203.0.113.251) -> exactly 1x 200 + 5x 429, 0 orphans (+2 files)
            conc_clients = []
            for idx_c in range(6):
                cc = h.new_client()
                ctok = extract_csrf_token(cc.get("/check-in").text)
                conc_clients.append((idx_c, cc, ctok))
            barrier = _th.Barrier(6)

            def _fire_upload(item: tuple[int, Any, str]) -> int:
                idx_c, cc, ctok = item
                barrier.wait(timeout=10.0)
                resp = cc.post_multipart(
                    "/handlers/diver_checkin.php",
                    {"csrf_token": ctok, "name": f"ConcDiver{idx_c}", "phone": "+491701112266", "medical_waiver": "1"},
                    [
                        ("passport_file", "passport.png", "image/png", tiny_png),
                        ("license_file", "license.png", "image/png", tiny_png),
                    ],
                    headers={"Origin": h.base_url, "Accept": "application/json", "X-Real-IP": "203.0.113.251"},
                )
                return resp.status

            with _cf.ThreadPoolExecutor(max_workers=6) as ex:
                conc_statuses = list(ex.map(_fire_upload, conc_clients))
            imgs_3, metas_3 = _list_doc_files()
            assert sorted(conc_statuses) == [200, 429, 429, 429, 429, 429], (
                f"Expected exactly 1x 200 + 5x 429 in concurrent upload race, got {conc_statuses!r}"
            )
            assert len(imgs_3) == 4 and len(metas_3) == 4, (
                f"C1-R1 concurrent TOCTOU orphan files detected: imgs={len(imgs_3)} (expected 4), metas={len(metas_3)}"
            )

            # 5) A-RL1 & A-RL2 lock: scalar JSON recovery & empty CF-Connecting-IP fallback
            rl_probe = _run_php_cli(
                h,
                'require $argv[1] . "/includes/lead_lib.php"; '
                '$rlFile = LEADS_STORAGE_DIR . "/.ratelimit_ip.json"; '
                'file_put_contents($rlFile, "123"); '
                '$_SERVER["HTTP_CF_CONNECTING_IP"] = "   "; '
                '$_SERVER["HTTP_X_REAL_IP"] = "203.0.113.240"; '
                '$a = sc_ip_rate_limit_exceeded(8, 25, "probe_rl", true); '
                '$b = sc_ip_rate_limit_exceeded(8, 25, "probe_rl", true); '
                'file_put_contents($rlFile, "\\"hello\\""); '
                '$_SERVER["HTTP_X_REAL_IP"] = "203.0.113.241"; '
                '$c = sc_ip_rate_limit_exceeded(8, 25, "probe_rl", false); '
                '$_SERVER["HTTP_X_REAL_IP"] = "203.0.113.242"; '
                '$d = sc_ip_rate_limit_exceeded(8, 25, "probe_rl", true); '
                'echo json_encode(["a"=>$a,"b"=>$b,"c"=>$c,"d"=>$d]);',
                args=[str(h.repo_root)],
            ).strip()
            assert json.loads(rl_probe) == {"a": False, "b": True, "c": False, "d": False}, (
                f"A-RL1/A-RL2 probe failed: {rl_probe!r}"
            )
        finally:
            h.write_secrets()


def test_f12_t2_09(h: E2EHarness) -> None:
    if not h.erp_db_file.is_file():
        _run_php_cli(
            h,
            'require $argv[1] . "/includes/erp_db.php"; $pdo = sc_erp_pdo(); if (!$pdo) exit(2);',
            args=[str(h.repo_root)],
        )

    # 1) wa_click_beacon.php security, sub-second microtime(true) 1s public-IP throttle, [0..50000] clamp & non-key webhook gate
    with _WebhookCaptureServer() as srv:
        h.write_secrets(extra={"CRM_WEBHOOK_URL": srv.url})
        try:
            cb = h.new_client()
            r_get = cb.get("/handlers/wa_click_beacon.php", follow_redirects=False)
            assert r_get.status == 405
            assert "sc_sid" not in r_get.header("set-cookie").lower() and cb.cookie_value("sc_sid") is None

            for bad_hdrs in (
                {"Origin": "https://evil.example"},
                {"Origin": "https://seacollegediveclub.com.evil.example"},
                {"Referer": "https://evil.example/p"},
                {},
            ):
                r_403 = cb.post_json(
                    "/handlers/wa_click_beacon.php",
                    {"kind": "whatsapp_click", "placement": "topbar_lara"},
                    headers=bad_hdrs,
                )
                assert r_403.status == 403, f"Expected 403 for headers={bad_hdrs}, got {r_403.status}"
            assert not (h.storage_dir / "wa_clicks.csv").exists()
            assert srv.snapshot() == []

            ip1_hdrs = {"Origin": h.base_url, "X-Real-IP": "198.51.100.44"}
            t_burst0 = time.monotonic()
            r_b1 = cb.post_json(
                "/handlers/wa_click_beacon.php",
                {"kind": "evil_kind", "placement": "ny2027_kit_wa", "value": 999999, "qty": -4, "lang": "xx"},
                headers=ip1_hdrs,
            )
            r_b2 = cb.post_json(
                "/handlers/wa_click_beacon.php",
                {"kind": "whatsapp_click", "placement": "topbar_lara", "value": 50},
                headers=ip1_hdrs,
            )
            burst_dt = time.monotonic() - t_burst0
            assert r_b1.status == 204 and r_b2.status == 204
            assert burst_dt < 0.80, f"Expected pre-warmed beacon burst < 0.80s, took {burst_dt:.3f}s"
            wa_rows_1 = _read_csv_rows(h.storage_dir / "wa_clicks.csv")
            assert len(wa_rows_1) == 1, f"Expected 1s X-Real-IP throttle to drop 2nd click, got {len(wa_rows_1)} rows"
            assert wa_rows_1[0]["kind"] == "whatsapp_click"
            assert float(wa_rows_1[0]["value_eur"]) == 50000.0
            assert wa_rows_1[0]["lang"] == "en"
            assert len(srv.snapshot()) == 1

            # Sub-second integer-boundary rollover probe (.93s -> .12s across floor($now) boundary)
            rollover_out = _run_php_cli(
                h,
                'require $argv[1] . "/includes/lead_lib.php"; '
                '$_SERVER["HTTP_X_REAL_IP"] = "198.51.100.49"; '
                '$now = microtime(true); '
                'if (($now - floor($now)) >= 0.90) { usleep(110000); $now = microtime(true); } '
                '$prevSecLast = round(floor($now) - 0.07, 4); '
                '$ipHash = substr(hash_hmac("sha256", "wa_beacon:198.51.100.49", sc_app_secret()), 0, 24); '
                '$rlFile = LEADS_STORAGE_DIR . "/.ratelimit_ip.json"; '
                '$map = is_file($rlFile) ? (json_decode((string) file_get_contents($rlFile), true) ?: []) : []; '
                '$map[$ipHash] = ["last" => $prevSecLast, "count" => 1, "window" => $prevSecLast]; '
                'file_put_contents($rlFile, json_encode($map)); '
                'echo sc_ip_rate_limit_exceeded(1, 90, "wa_beacon") ? "THROTTLED_ACROSS_SEC" : "LEAKED";',
                args=[str(h.repo_root)],
            ).strip()
            assert rollover_out == "THROTTLED_ACROSS_SEC", (
                f"sc_ip_rate_limit_exceeded() failed sub-second Unix rollover throttle: {rollover_out!r}"
            )

            r_b3 = cb.post_json(
                "/handlers/wa_click_beacon.php",
                {"kind": "whatsapp_click", "placement": "unlisted_misc_spot", "value": -50},
                headers={"Origin": h.base_url, "X-Real-IP": "198.51.100.45"},
            )
            assert r_b3.status == 204
            wa_rows_2 = _read_csv_rows(h.storage_dir / "wa_clicks.csv")
            assert len(wa_rows_2) == 2 and float(wa_rows_2[1]["value_eur"]) == 0.0
            assert len(srv.snapshot()) == 1, "Non-key placement without attribution/item/seller must not fire webhook"
        finally:
            h.write_secrets()

    # 2) diver_checkin.php & newsletter.php boundaries
    c_ci = h.new_client()
    csrf_ci = extract_csrf_token(c_ci.get("/check-in").text)
    r_ci_403 = c_ci.post_form(
        "/handlers/diver_checkin.php",
        {"csrf_token": csrf_ci, "name": "Evil Origin Diver", "phone": "+447700900123"},
        headers={"Origin": "https://evil.example"},
    )
    assert r_ci_403.status == 403

    r_ci_php = c_ci.post_multipart(
        "/handlers/diver_checkin.php",
        {
            "csrf_token": csrf_ci,
            "lang": "en",
            "name": "Upload Guard Diver",
            "phone": "+447700900124",
            "arrival_date": future_iso_date(10),
            "hotel": "Rixos Premium Seagate",
            "divers_count": "1",
            "med_q1": "no",
            "med_q2": "no",
            "med_q3": "no",
            "medical_waiver": "1",
            "website": "",
        },
        [("passport_file", "shell.php", "application/x-php", b"<?php echo 1; ?>")],
        headers={"Origin": h.base_url, "Referer": f"{h.base_url}/check-in"},
    )
    assert r_ci_php.status == 422
    assert "passport_file" in (r_ci_php.json().get("errors") or {})
    assert not (h.storage_dir / "checkin_docs").exists()

    c_nl = h.new_client()
    csrf_nl = extract_csrf_token(c_nl.get("/new-year-2027").text)
    r_nl_422 = c_nl.post_form(
        "/handlers/newsletter.php",
        {"csrf_token": csrf_nl, "email": "bad-email", "source": "ny2027_vip", "website": ""},
        headers={"Origin": h.base_url},
    )
    assert r_nl_422.status == 422

    r_nl_403 = c_nl.post_form(
        "/handlers/newsletter.php",
        {"csrf_token": csrf_nl, "email": "ok@example.com", "source": "ny2027_vip", "website": ""},
        headers={"Origin": "https://evil.example"},
    )
    assert r_nl_403.status == 403

    r_nl_hp = c_nl.post_form(
        "/handlers/newsletter.php",
        {"csrf_token": csrf_nl, "email": "bot@example.com", "source": "ny2027_vip", "website": "http://bot.invalid"},
        headers={"Origin": h.base_url},
    )
    assert r_nl_hp.status == 200
    assert not (h.storage_dir / "newsletter.csv").exists()

    # 3) 6 /ny2027 alias & localized trailing-slash 301s preserving ?gclid= + JSON-LD on /new-year-2027 & /ar/new-year-2027
    c_pub = h.new_client()
    alias_301s = (
        ("/ny2027?gclid=ny1&utm_source=ig", "/new-year-2027?gclid=ny1&utm_source=ig"),
        ("/ny2027/?gclid=ny1b", "/new-year-2027?gclid=ny1b"),
        ("/en/ny2027?gclid=ny2", "/new-year-2027?gclid=ny2"),
        ("/ar/ny2027?gclid=ny3", "/ar/new-year-2027?gclid=ny3"),
        ("/de/ny2027/?gclid=ny3b", "/de/new-year-2027?gclid=ny3b"),
        ("/ar/new-year-2027/?gclid=ny8", "/ar/new-year-2027?gclid=ny8"),
    )
    for src, exp_end in alias_301s:
        r301 = c_pub.get(src, follow_redirects=False)
        assert r301.status == 301, f"Expected 301 on {src}, got {r301.status}"
        assert r301.header("location").endswith(exp_end), (
            f"Expected Location ending {exp_end!r} for {src}, got {r301.header('location')!r}"
        )

    for route, exp_lang in (("/new-year-2027", "en"), ("/ar/new-year-2027", "ar")):
        r_ny = c_pub.get(route)
        assert r_ny.status == 200
        nodes = extract_json_ld_nodes(r_ny.text)
        sa_nodes = [n for n in nodes if node_has_type(n, "SpecialAnnouncement")]
        assert sa_nodes and sa_nodes[0].get("inLanguage") == exp_lang, (
            f"Missing SpecialAnnouncement(inLanguage={exp_lang!r}) on {route}"
        )
        faq_nodes = [n for n in nodes if node_has_type(n, "FAQPage")]
        assert faq_nodes and len(faq_nodes[0].get("mainEntity") or []) == 4, (
            f"Expected 4-Q&A FAQPage JSON-LD on {route}"
        )
        if exp_lang == "ar":
            assert_native_script_present(json.dumps(faq_nodes[0], ensure_ascii=False), "ar", context=f"{route} FAQPage")
        assert any(node_has_type(n, "BreadcrumbList") for n in nodes), f"Missing BreadcrumbList on {route}"
        wp_nodes = [n for n in nodes if node_has_type(n, "WebPage")]
        assert wp_nodes, f"Missing WebPage JSON-LD on {route}"
        speakable = wp_nodes[0].get("speakable") or {}
        assert speakable.get("cssSelector") == [
            ".ny2027-hub-hero h1",
            ".ny2027-hub-hero .hero__sub",
            ".ny2027-rev__letter",
        ], f"Unexpected WebPage speakable on {route}: {speakable!r}"


def test_f12_t2_10(h: E2EHarness) -> None:
    uid = secrets.token_hex(4)
    with _WebhookCaptureServer() as srv:
        h.write_secrets(extra={"CRM_WEBHOOK_URL": srv.url})
        try:
            c = h.new_client()
            # 1) GET -> 405
            r_get = c.get("/handlers/seller_link_booking.php", follow_redirects=False)
            assert r_get.status == 405 and r_get.json().get("ok") is False

            csrf = extract_csrf_token(c.get("/s/fady").text)

            # 2) Cross-origin Origin -> 403 csrf
            r_orig = c.post_json(
                "/handlers/seller_link_booking.php",
                {"csrf_token": csrf, "seller": "fady", "guest_name": "Evil", "phone": "+447700900111"},
                headers={"Origin": "https://evil-attacker.example", "X-CSRF-Token": csrf},
            )
            assert r_orig.status == 403 and r_orig.json().get("error") == "csrf"

            # 3) Missing or forged csrf_token -> 419
            for bad_tok in ("", "forged_csrf_token_123456"):
                r_csrf = c.post_json(
                    "/handlers/seller_link_booking.php",
                    {"csrf_token": bad_tok, "seller": "fady", "guest_name": "Forged", "phone": "+447700900111"},
                    headers={"Origin": h.base_url, "X-CSRF-Token": bad_tok},
                )
                assert r_csrf.status == 419 and r_csrf.json().get("ok") is False

            # 4) Honeypot website_url -> 200 SLB-00000 with 0 DB/webhook writes
            hp_marker = f"HoneypotSLB_{uid}"
            r_hp = c.post_json(
                "/handlers/seller_link_booking.php",
                {
                    "csrf_token": csrf,
                    "seller": "fady",
                    "guest_name": hp_marker,
                    "phone": "+447700900112",
                    "website_url": "https://spam-bot.invalid",
                },
                headers={"Origin": h.base_url, "X-CSRF-Token": csrf},
            )
            assert r_hp.status == 200 and r_hp.json().get("voucher_no") == "SLB-00000"
            assert srv.snapshot() == []

            # 5) Empty guest_name or empty phone -> 422
            for missing_payload in (
                {"csrf_token": csrf, "seller": "fady", "guest_name": "", "phone": "+447700900113"},
                {"csrf_token": csrf, "seller": "fady", "guest_name": "No Phone Guest", "phone": ""},
                {"csrf_token": csrf, "seller": "fady", "guest_name": "Short Phone", "phone": "12345"},
            ):
                r_422 = c.post_json(
                    "/handlers/seller_link_booking.php",
                    missing_payload,
                    headers={"Origin": h.base_url, "X-CSRF-Token": csrf},
                )
                assert r_422.status == 422 and r_422.json().get("ok") is False

            # 6) Company self-phones (incl. mixed Arabic-Indic digits) rejected with 422 and zero ph:+201033991525 thread creation
            self_marker = f"SelfPhoneSLB_{uid}"
            for self_ph in ("+20 10 3399 1525", "+201114567886", "01001106266", "+20 10 3399 ١٥٢٥"):
                r_self = c.post_json(
                    "/handlers/seller_link_booking.php",
                    {
                        "csrf_token": csrf,
                        "seller": "fady",
                        "guest_name": self_marker,
                        "phone": self_ph,
                        "trip_code": "owd",
                        "trip_date": future_iso_date(14),
                    },
                    headers={"Origin": h.base_url, "X-CSRF-Token": csrf},
                )
                assert r_self.status == 422 and r_self.json().get("ok") is False, (
                    f"Company self-phone {self_ph!r} was not rejected with 422: {r_self.status} {r_self.text}"
                )

            assert srv.snapshot() == []

            # 7) checkdate() + \A...\z trailing-\n & 8-lang allowlist normalization on impossible trip_date / traversal lang
            for idx_bad, bad_dt in enumerate(("2027-02-31", "9999-99-99", "2027-03-01\n")):
                norm_guest = f"CalendarNormSLB_{idx_bad}_{uid}"
                r_norm = c.post_json(
                    "/handlers/seller_link_booking.php",
                    {
                        "csrf_token": csrf,
                        "seller": "fady",
                        "lang": "../../et",
                        "guest_name": norm_guest,
                        "phone": f"+49170555667{idx_bad}",
                        "trip_code": "owd",
                        "trip_date": bad_dt,
                    },
                    headers={"Origin": h.base_url, "X-CSRF-Token": csrf},
                )
                assert r_norm.status == 200 and r_norm.json().get("ok") is True, (
                    f"Expected normalized 200 for impossible trip_date={bad_dt!r}, got {r_norm.status}: {r_norm.text}"
                )
                vo_norm = r_norm.json()["voucher_no"]
                conn_n = sqlite3.connect(str(h.erp_db_file), timeout=4.0)
                try:
                    rf_dt = conn_n.execute(
                        "SELECT trip_date FROM reservations_fact WHERE voucher_no = ?",
                        (vo_norm,),
                    ).fetchone()
                    assert rf_dt is not None and rf_dt[0] not in ("2027-02-31", "9999-99-99", "2027-03-01\n")
                    assert "\n" not in rf_dt[0]
                    parsed_dt = datetime.date.fromisoformat(rf_dt[0])
                    assert 2020 <= parsed_dt.year <= 2100
                    wl_row = conn_n.execute(
                        "SELECT lang, trip_date FROM website_leads_crm WHERE linked_voucher_no = ?",
                        (vo_norm,),
                    ).fetchone()
                    assert wl_row is not None and wl_row[0] == "en" and wl_row[1] == rf_dt[0], (
                        f"Expected normalized lang='en' and valid trip_date in website_leads_crm, got {wl_row!r}"
                    )
                finally:
                    conn_n.close()

            # 8) DEFECT-P2-06 lock: unauthenticated spoofed deposit_paid_now=99999 stays PENDING_ACCOUNTANT/OPEN_REST/Confirmed/final_paid_eur=0.0 and export_oct paid_count==0
            master_key_slb = f"slb_oct_master_{uid}"
            lara_key_slb = f"slb_lara_key_{uid}"
            h.write_secrets(extra={"CRM_WEBHOOK_URL": srv.url, "CRM_API_SECRET": master_key_slb, "CRM_AGENT_KEY_LARA": lara_key_slb})
            spoof_trip_dt = future_iso_date(15)
            spoof_guest = f"SpoofDepositGuest_{uid}"
            r_spoof_dep = c.post_json(
                "/handlers/seller_link_booking.php",
                {
                    "csrf_token": csrf,
                    "seller": "website",
                    "lang": "en",
                    "guest_name": spoof_guest,
                    "phone": "+491705556699",
                    "trip_code": "owd",
                    "trip_date": spoof_trip_dt,
                    "adults": 1,
                    "deposit_paid_now": 99999,
                    "currency": "EUR",
                },
                headers={"Origin": h.base_url, "X-CSRF-Token": csrf},
            )
            assert r_spoof_dep.status == 200 and r_spoof_dep.json().get("ok") is True
            vo_spoof = r_spoof_dep.json()["voucher_no"]
            conn_s = sqlite3.connect(str(h.erp_db_file), timeout=4.0)
            try:
                rf_s = conn_s.execute(
                    "SELECT payment_status, deposit_verification_status, actual_paid_total_egp, deposit_egp_equiv, channel, source_file, desk_paid_egp, trip_name FROM reservations_fact WHERE voucher_no = ?",
                    (vo_spoof,),
                ).fetchone()
                assert rf_s is not None and rf_s[0] == "OPEN_REST" and rf_s[1] == "PENDING_ACCOUNTANT", (
                    f"Unverified brochure deposit claim marked PAID in reservations_fact: {rf_s!r}"
                )
                assert float(rf_s[2]) == 0.0 and float(rf_s[3]) > 0.0, (
                    f"DEFECT-P2-12: expected actual_paid_total_egp==0.0 & deposit_egp_equiv>0, got {rf_s!r}"
                )
                assert rf_s[4] == "WEBSITE_ONLINE" and rf_s[5] == "LIVE_ONLINE_HUB" and float(rf_s[6]) == 0.0, (
                    f"DEFECT-P2-13: expected channel=WEBSITE_ONLINE, source_file=LIVE_ONLINE_HUB, desk_paid_egp=0.0, got {rf_s!r}"
                )
                spoof_trip_name = str(rf_s[7] or "")
                wl_s = conn_s.execute(
                    "SELECT pipeline_stage, status, final_paid_eur FROM website_leads_crm WHERE linked_voucher_no = ?",
                    (vo_spoof,),
                ).fetchone()
                assert wl_s == ("Confirmed", "VOUCHER_ISSUED", 0.0), (
                    f"Unverified brochure deposit claim poisoned website_leads_crm: {wl_s!r}"
                )
            finally:
                conn_s.close()
            p213_php = (
                'require $argv[1] . "/includes/erp_db.php"; '
                'require_once $argv[1] . "/includes/erp_v3_extensions.php"; '
                '$pdo = sc_erp_pdo(); '
                '$queue = sc_erp_build_unverified_deposits_queue($pdo); '
                '$qVouchers = array_column($queue["pending_rows"] ?? [], "voucher_no"); '
                '$owner = ["role_code" => "OWNER_ADMIN", "username" => "owner", "is_active" => 1]; '
                '$perms = ["gl.view_all_ledgers", "safe.record_tx", "bi.view_executive"]; '
                '$hub = sc_erp_build_reservations_sheet_hub($pdo, $owner, $perms, ["horizon" => "all", "month" => substr($argv[3], 0, 7), "search" => $argv[2]]); '
                '$dup = sc_erp_find_existing_client_activity_reservation($pdo, ["trip_date" => $argv[3], "guest_name" => $argv[4], "guest_phone" => "+491705556699", "trip_name" => $argv[5], "trip_code" => "owd", "is_online" => true]); '
                'echo json_encode(["pending_count" => (int) ($queue["pending_count"] ?? 0), "q_has" => in_array($argv[2], $qVouchers, true), "verified_paid_egp" => (float) ($hub["sheet_totals"]["verified_paid_egp"] ?? -1), "unverified_deposit_egp" => (float) ($hub["sheet_totals"]["unverified_deposit_egp"] ?? -1), "alert_count" => (int) ($hub["global_unverified_alert"]["count"] ?? 0), "dup_voucher" => $dup ? (string) ($dup["voucher_no"] ?? "") : null], JSON_THROW_ON_ERROR);'
            )
            p213 = json.loads(
                _run_php_cli(h, p213_php, args=[str(h.repo_root), vo_spoof, spoof_trip_dt, spoof_guest, spoof_trip_name])
            )
            assert p213["pending_count"] >= 1 and p213["q_has"] is True, (
                f"DEFECT-P2-13: /s/website unverified deposit missing from accountant queue: {p213!r}"
            )
            assert p213["verified_paid_egp"] == 0.0 and p213["unverified_deposit_egp"] > 0.0 and p213["alert_count"] >= 1, (
                f"DEFECT-P2-13: /s/website sheet hub misclassified unverified deposit: {p213!r}"
            )
            assert p213["dup_voucher"] == vo_spoof, (
                f"DEFECT-P2-13: /s/website booking bypassed anti-duplication guard: {p213!r}"
            )
            r_oct_chk = h.new_client().get(
                "/api/omnichannel-crm?action=export_oct&include_all_paid=1",
                headers={"Authorization": f"Bearer {master_key_slb}"},
            )
            assert r_oct_chk.status == 200 and r_oct_chk.json().get("paid_count") == 0, (
                f"Expected paid_count==0 for unverified deposit claim, got {r_oct_chk.status}: {r_oct_chk.text[:300]}"
            )
            # Defense-in-depth: even if CRM row were flipped to Paid, sc_crm_export_oct excludes PENDING_ACCOUNTANT reservations
            conn_s2 = sqlite3.connect(str(h.erp_db_file), timeout=4.0)
            try:
                with conn_s2:
                    conn_s2.execute(
                        "UPDATE website_leads_crm SET pipeline_stage='Paid', status='PAID_COMPLETED', final_paid_eur=400 WHERE linked_voucher_no=?",
                        (vo_spoof,),
                    )
            finally:
                conn_s2.close()
            r_oct_chk2 = h.new_client().get(
                "/api/omnichannel-crm?action=export_oct&include_all_paid=1",
                headers={"Authorization": f"Bearer {master_key_slb}"},
            )
            assert r_oct_chk2.status == 200 and r_oct_chk2.json().get("paid_count") == 0, (
                f"sc_crm_export_oct defense-in-depth failed to exclude PENDING_ACCOUNTANT voucher: {r_oct_chk2.text[:300]}"
            )
            conn_s3 = sqlite3.connect(str(h.erp_db_file), timeout=4.0)
            try:
                with conn_s3:
                    conn_s3.execute(
                        "UPDATE website_leads_crm SET pipeline_stage='Confirmed', status='VOUCHER_ISSUED', final_paid_eur=0.0 WHERE linked_voucher_no=?",
                        (vo_spoof,),
                    )
            finally:
                conn_s3.close()

            # 8b) DEFECT-P2-17 & DEFECT-P2-18 locks: v310 auto-audit + cleanup preserve /s/website & /s/fady pending claims,
            # live_confirmation_pipeline includes LIVE_ONLINE_HUB, and seller/ops confirm keep CONFIRMED_UNPAID & lifetime_paid_egp == 0.0
            fady_spoof_guest = f"FadySpoofConfirm_{uid}"
            r_fady_spoof = c.post_json(
                "/handlers/seller_link_booking.php",
                {
                    "csrf_token": csrf,
                    "seller": "fady",
                    "lang": "en",
                    "guest_name": fady_spoof_guest,
                    "phone": "+491705556698",
                    "email": f"fady.spoof.{uid}@example.com",
                    "trip_code": "owd",
                    "trip_date": spoof_trip_dt,
                    "adults": 1,
                    "deposit_paid_now": 99999,
                    "currency": "EUR",
                },
                headers={"Origin": h.base_url, "X-CSRF-Token": csrf, "X-Real-IP": "203.0.113.249"},
            )
            assert r_fady_spoof.status == 200 and r_fady_spoof.json().get("ok") is True
            vo_fady_spoof = r_fady_spoof.json()["voucher_no"]

            # Trigger fresh v310 startup audit via GET /s/website -> must preserve /s/website PENDING_ACCOUNTANT deposit!
            conn_v310 = sqlite3.connect(str(h.erp_db_file), timeout=4.0)
            try:
                with conn_v310:
                    conn_v310.execute("DELETE FROM app_system_settings WHERE setting_key = 'v312c_live_online_audit_done'")
            finally:
                conn_v310.close()
            assert h.new_client().get("/s/website").status == 200
            conn_v310b = sqlite3.connect(str(h.erp_db_file), timeout=4.0)
            try:
                rf_after_v310 = conn_v310b.execute(
                    "SELECT deposit_egp_equiv, desk_paid_egp, actual_paid_total_egp, deposit_verification_status FROM reservations_fact WHERE voucher_no = ?",
                    (vo_spoof,),
                ).fetchone()
                assert rf_after_v310 is not None and float(rf_after_v310[0]) > 0.0 and float(rf_after_v310[1]) == 0.0 and float(rf_after_v310[2]) == 0.0 and rf_after_v310[3] == "PENDING_ACCOUNTANT", (
                    f"DEFECT-P2-18: v310 startup audit wiped /s/website pending deposit: {rf_after_v310!r}"
                )
            finally:
                conn_v310b.close()

            # Manual non-forced cleanup preserves both /s/website & /s/fady pending claims
            cl_php = (
                'require $argv[1] . "/includes/erp_db.php"; '
                'require_once $argv[1] . "/includes/erp_v3_extensions.php"; '
                '$pdo = sc_erp_pdo(); '
                '$res = sc_erp_cleanup_duplicate_online_reservations($pdo, ["reset_unverified_online_paid" => false]); '
                'echo json_encode($res);'
            )
            cl_out = json.loads(_run_php_cli(h, cl_php, args=[str(h.repo_root)]))
            assert int(cl_out.get("unpaid_online_fixed_count", -1)) == 0, (
                f"DEFECT-P2-18: non-forced cleanup wiped pending claims: {cl_out!r}"
            )
            conn_cl = sqlite3.connect(str(h.erp_db_file), timeout=4.0)
            try:
                for chk_vo in (vo_spoof, vo_fady_spoof):
                    row_cl = conn_cl.execute(
                        "SELECT deposit_egp_equiv, deposit_verification_status, desk_paid_egp, actual_paid_total_egp FROM reservations_fact WHERE voucher_no = ?",
                        (chk_vo,),
                    ).fetchone()
                    assert row_cl is not None and float(row_cl[0]) > 0.0 and row_cl[1] == "PENDING_ACCOUNTANT" and float(row_cl[2]) == 0.0 and float(row_cl[3]) == 0.0, (
                        f"DEFECT-P2-18: cleanup altered pending claim {chk_vo}: {row_cl!r}"
                    )
            finally:
                conn_cl.close()

            # Authenticated ERP session: verify live_confirmation_pipeline includes /s/website (LIVE_ONLINE_HUB),
            # then confirm /s/website via ops_confirm_reservation & /s/fady via seller_confirm_booking
            c_erp = h.new_client()
            r_erp_login = c_erp.post_json(
                "/handlers/erp_api.php",
                {"action": "login", "username": "eng.sayed", "password": "SayedOwner@2026"},
                headers={"Origin": h.base_url},
            )
            assert r_erp_login.status == 200 and r_erp_login.json().get("ok") is True, (
                f"ERP login failed in F12-T2-10: {r_erp_login.status} {r_erp_login.text[:200]}"
            )
            erp_csrf = str(r_erp_login.json()["csrf_token"])
            r_bi = c_erp.get("/handlers/erp_api.php?action=seller_performance_bi&horizon=monthly")
            assert r_bi.status == 200 and r_bi.json().get("ok") is True
            pipe_by_vo = {str(p.get("voucher_no", "")): p for p in (r_bi.json().get("live_confirmation_pipeline") or [])}
            assert vo_spoof in pipe_by_vo and vo_fady_spoof in pipe_by_vo, (
                f"DEFECT-P2-18: live_confirmation_pipeline omitted LIVE_ONLINE_HUB/SLB voucher: vo_spoof={vo_spoof} vo_fady={vo_fady_spoof} got={sorted(pipe_by_vo)[:20]}"
            )
            for chk_vo in (vo_spoof, vo_fady_spoof):
                p_item = pipe_by_vo[chk_vo]
                assert p_item.get("deposit_verification_status") == "PENDING_ACCOUNTANT", (
                    f"DEFECT-P2-20: live_confirmation_pipeline missing PENDING_ACCOUNTANT for {chk_vo}: {p_item!r}"
                )
                assert float(p_item.get("paid_egp_equiv", -1)) == 0.0 and float(p_item.get("unverified_deposit_egp", 0)) > 0.0, (
                    f"DEFECT-P2-20: live_confirmation_pipeline leaked unverified deposit as paid for {chk_vo}: {p_item!r}"
                )

            r_ops_conf = c_erp.post_json(
                "/handlers/erp_api.php",
                {"action": "ops_confirm_reservation", "csrf_token": erp_csrf, "voucher_no": vo_spoof, "guest_email": f"web.spoof.{uid}@example.com"},
                headers={"Origin": h.base_url, "X-CSRF-Token": erp_csrf},
            )
            assert r_ops_conf.status == 200 and r_ops_conf.json().get("ok") is True, (
                f"ops_confirm_reservation failed: {r_ops_conf.status} {r_ops_conf.text[:200]}"
            )
            ga_ops = r_ops_conf.json().get("guest_account")
            assert isinstance(ga_ops, dict) and ga_ops.get("booking_lifecycle") == "CONFIRMED_UNPAID", (
                f"DEFECT-P2-17/18: ops_confirm_reservation(/s/website) failed lifecycle check: {ga_ops!r}"
            )

            r_sel_conf = c_erp.post_json(
                "/handlers/erp_api.php",
                {"action": "seller_confirm_booking", "csrf_token": erp_csrf, "voucher_no": vo_fady_spoof},
                headers={"Origin": h.base_url, "X-CSRF-Token": erp_csrf},
            )
            assert r_sel_conf.status == 200 and r_sel_conf.json().get("ok") is True, (
                f"seller_confirm_booking failed: {r_sel_conf.status} {r_sel_conf.text[:200]}"
            )
            ga_sel = r_sel_conf.json().get("guest_account")
            assert isinstance(ga_sel, dict) and ga_sel.get("booking_lifecycle") == "CONFIRMED_UNPAID", (
                f"DEFECT-P2-17: seller_confirm_booking(/s/fady) failed lifecycle check: {ga_sel!r}"
            )

            conn_ga = sqlite3.connect(str(h.erp_db_file), timeout=4.0)
            try:
                for ga_info, label in ((ga_ops, vo_spoof), (ga_sel, vo_fady_spoof)):
                    ga_row = conn_ga.execute(
                        "SELECT lifetime_paid_egp, latest_booking_status FROM guest_customer_accounts WHERE username = ?",
                        (str(ga_info["guest_username"]),),
                    ).fetchone()
                    assert ga_row is not None and float(ga_row[0]) == 0.0 and ga_row[1] == "CONFIRMED_UNPAID", (
                        f"DEFECT-P2-17: guest_customer_accounts poisoned for {label}: {ga_row!r}"
                    )
                # DEFECT-P2-20: ops_confirm_reservation notification must print Paid: 0 EGP + Unverified claim note
                notif_row = conn_ga.execute(
                    "SELECT body_en FROM user_notifications WHERE recipient_username = 'ROLE:CHIEF_ACCOUNTANT' AND voucher_no = ? AND notif_type = 'OPS_CONFIRMED' ORDER BY id DESC LIMIT 1",
                    (vo_spoof,),
                ).fetchone()
                spoof_dep_val = float(conn_ga.execute("SELECT deposit_egp_equiv FROM reservations_fact WHERE voucher_no = ?", (vo_spoof,)).fetchone()[0])
                assert notif_row is not None, f"Missing OPS_CONFIRMED notification for {vo_spoof}"
                assert f"Paid: {int(round(spoof_dep_val)):,} EGP" not in str(notif_row[0]), (
                    f"DEFECT-P2-20: OPS_CONFIRMED notification printed unverified deposit as Paid: {notif_row[0]!r}"
                )
                assert "Paid: 0 EGP" in str(notif_row[0]) and "Unverified claim:" in str(notif_row[0]), (
                    f"DEFECT-P2-20: OPS_CONFIRMED notification missing unverified warning: {notif_row[0]!r}"
                )
                id_fady_spoof = int(conn_ga.execute("SELECT id FROM reservations_fact WHERE voucher_no = ?", (vo_fady_spoof,)).fetchone()[0])
                id_web_spoof = int(conn_ga.execute("SELECT id FROM reservations_fact WHERE voucher_no = ?", (vo_spoof,)).fetchone()[0])
                jetty_before = float(conn_ga.execute("SELECT bal_egp FROM safes_wallets WHERE code = 'SAFE_JETTY'").fetchone()[0])
            finally:
                conn_ga.close()

            # DEFECT-P2-20: collect_rest_board (spoofed /s/fady) & modify_voucher_settlement mark_trip_done=1 (spoofed /s/website)
            r_crb_spoof = c_erp.post_json(
                "/handlers/erp_api.php",
                {"action": "collect_rest_board", "csrf_token": erp_csrf, "id": id_fady_spoof},
                headers={"Origin": h.base_url, "X-CSRF-Token": erp_csrf},
            )
            assert r_crb_spoof.status == 200 and r_crb_spoof.json().get("ok") is True, (
                f"collect_rest_board failed: {r_crb_spoof.status} {r_crb_spoof.text[:200]}"
            )
            crb_j = r_crb_spoof.json()
            assert crb_j.get("payment_status") == "OPEN_REST" and float(crb_j.get("actual_paid_total_egp", -1)) == 0.0 and crb_j.get("commission_status") != "EARNED_UNPAID" and crb_j.get("unverified_deposit_pending") is True, (
                f"DEFECT-P2-20: collect_rest_board promoted unverified deposit: {crb_j!r}"
            )

            r_mod_spoof = c_erp.post_json(
                "/handlers/erp_api.php",
                {"action": "modify_voucher_settlement", "csrf_token": erp_csrf, "id": id_web_spoof, "mark_trip_done": 1, "reason": "P2-20 regression test"},
                headers={"Origin": h.base_url, "X-CSRF-Token": erp_csrf},
            )
            assert r_mod_spoof.status == 200 and r_mod_spoof.json().get("ok") is True, (
                f"modify_voucher_settlement failed: {r_mod_spoof.status} {r_mod_spoof.text[:200]}"
            )
            mod_j = r_mod_spoof.json()
            assert mod_j.get("payment_status") == "OPEN_REST" and float(mod_j.get("actual_paid_total_egp", -1)) == 0.0 and mod_j.get("commission_status") != "EARNED_UNPAID" and mod_j.get("workflow_stage") != "COMPLETED_SETTLED" and mod_j.get("unverified_deposit_pending") is True, (
                f"DEFECT-P2-20: modify_voucher_settlement promoted unverified deposit: {mod_j!r}"
            )

            # DEFECT-P2-23 lock: mark_paid, update_stage='Paid' (lead_id & voucher_no, non-lara), and crm_mark_paid
            # MUST reject unverified PENDING_ACCOUNTANT vouchers with HTTP 422 and NEVER unlock EARNED_UNPAID commissions!
            conn_p23 = sqlite3.connect(str(h.erp_db_file), timeout=4.0)
            try:
                fady_lead_id = str(conn_p23.execute(
                    "SELECT id FROM website_leads_crm WHERE UPPER(TRIM(linked_voucher_no)) = UPPER(TRIM(?)) LIMIT 1",
                    (vo_fady_spoof,),
                ).fetchone()[0])
            finally:
                conn_p23.close()
            c_crm_p23 = h.new_client()
            crm_hdrs_p23 = {"Authorization": f"Bearer {master_key_slb}"}
            for lbl_p23, payload_p23 in (
                ("mark_paid_upper", {"action": "mark_paid", "voucher_no": vo_fady_spoof, "final_paid_eur": 30}),
                ("mark_paid_lower", {"action": "mark_paid", "voucher_no": vo_fady_spoof.lower(), "final_paid_eur": 30}),
                ("update_stage_lead_id", {"action": "update_stage", "lead_id": fady_lead_id, "stage": "Paid", "final_paid_eur": 30}),
                ("update_stage_vo_lower", {"action": "update_stage", "event_id": vo_fady_spoof.lower(), "stage": "Paid", "final_paid_eur": 30}),
            ):
                r_p23 = c_crm_p23.post_json("/api/omnichannel-crm", payload_p23, headers=crm_hdrs_p23)
                assert r_p23.status == 422 and r_p23.json().get("ok") is False and "PENDING_ACCOUNTANT" in str(r_p23.json().get("error", "")), (
                    f"DEFECT-P2-23: {lbl_p23} bypassed unverified guard: {r_p23.status} {r_p23.text[:240]}"
                )
            r_erp_mp = c_erp.post_json(
                "/handlers/erp_api.php",
                {"action": "crm_mark_paid", "csrf_token": erp_csrf, "voucher_no": vo_fady_spoof, "final_paid_eur": 30},
                headers={"Origin": h.base_url, "X-CSRF-Token": erp_csrf},
            )
            assert r_erp_mp.status == 422 and r_erp_mp.json().get("ok") is False and "PENDING_ACCOUNTANT" in str(r_erp_mp.json().get("error", "")), (
                f"DEFECT-P2-23: crm_mark_paid bypassed unverified guard: {r_erp_mp.status} {r_erp_mp.text[:240]}"
            )

            conn_p20 = sqlite3.connect(str(h.erp_db_file), timeout=4.0)
            try:
                jetty_after = float(conn_p20.execute("SELECT bal_egp FROM safes_wallets WHERE code = 'SAFE_JETTY'").fetchone()[0])
                assert jetty_after == jetty_before, f"SAFE_JETTY mutated without cash: {jetty_before} -> {jetty_after}"
                for chk_vo in (vo_spoof, vo_fady_spoof):
                    rf_p20 = conn_p20.execute(
                        "SELECT payment_status, actual_paid_total_egp, commission_status, workflow_stage FROM reservations_fact WHERE voucher_no = ?",
                        (chk_vo,),
                    ).fetchone()
                    assert rf_p20 is not None and rf_p20[0] == "OPEN_REST" and float(rf_p20[1]) == 0.0 and rf_p20[2] != "EARNED_UNPAID" and rf_p20[3] != "COMPLETED_SETTLED", (
                        f"DEFECT-P2-20/23: reservations_fact promoted unverified {chk_vo}: {rf_p20!r}"
                    )
                    eu_cnt = int(conn_p20.execute(
                        "SELECT COUNT(*) FROM seller_commissions_ledger WHERE voucher_no = ? AND status = 'EARNED_UNPAID'",
                        (chk_vo,),
                    ).fetchone()[0])
                    assert eu_cnt == 0, f"DEFECT-P2-20/23: unverified {chk_vo} unlocked EARNED_UNPAID commission rows={eu_cnt}"
                    crm_p20 = conn_p20.execute(
                        "SELECT status, pipeline_stage FROM website_leads_crm WHERE linked_voucher_no = ?",
                        (chk_vo,),
                    ).fetchall()
                    for st_c, ps_c in crm_p20:
                        assert st_c != "PAID_COMPLETED" and ps_c != "Paid", (
                            f"DEFECT-P2-20/23: CRM flipped to paid for unverified {chk_vo}: {crm_p20!r}"
                        )
                # Simulate rogue CRM Paid rows INCLUDING lowercase slb-* case-mismatch -> export_oct SQL guard MUST still exclude both!
                with conn_p20:
                    conn_p20.execute(
                        "UPDATE website_leads_crm SET status = 'PAID_COMPLETED', pipeline_stage = 'Paid', final_paid_eur = 30.0 WHERE linked_voucher_no IN (?, ?)",
                        (vo_spoof, vo_fady_spoof),
                    )
                    conn_p20.execute(
                        "UPDATE website_leads_crm SET linked_voucher_no = LOWER(linked_voucher_no) WHERE linked_voucher_no = ?",
                        (vo_fady_spoof,),
                    )
            finally:
                conn_p20.close()

            oct_p20 = json.loads(_run_php_cli(
                h,
                'require $argv[1] . "/includes/erp_db.php"; require_once $argv[1] . "/includes/omnichannel_crm.php"; echo json_encode(sc_crm_export_oct(sc_erp_pdo(), ["include_all_paid" => true]));',
                args=[str(h.repo_root)],
            ))
            assert int(oct_p20.get("paid_count", -1)) == 0, (
                f"DEFECT-P2-20/23: export_oct emitted unverified PENDING_ACCOUNTANT rows (incl. lowercase slb-* mismatch): {oct_p20!r}"
            )

            # DEFECT-P2-27 lock: lara ingest_lead Paid/PAID_COMPLETED/final_paid_eur>0 RBAC (403, 0 rows),
            # non-lara ingest_lead Paid linked to unverified PENDING_ACCOUNTANT / REJECTED_TO_REST (422, 0 rows),
            # REJECTED_TO_REST mark_paid (422) & export_oct (0), and NONE->PENDING_ACCOUNTANT skips oct_paid_queue.jsonl!
            lara_hdrs_p27 = {"X-SC-Agent-Key": lara_key_slb}
            for lbl_li, payload_li in (
                ("lara_stage_paid", {"action": "ingest_lead", "event_id": f"lara_paid_spoof_{uid}", "guest_name": "LaraPaidSpoof", "phone": "+491709004444", "pipeline_stage": "Paid", "linked_voucher_no": vo_fady_spoof.lower(), "final_paid_eur": 400}),
                ("lara_status_paid", {"action": "ingest_lead", "event_id": f"lara_stat_spoof_{uid}", "guest_name": "LaraStatSpoof", "phone": "+491709004444", "pipeline_stage": "New", "status": "PAID_COMPLETED", "final_paid_eur": 0}),
                ("lara_amt_paid", {"action": "ingest_lead", "event_id": f"lara_amt_spoof_{uid}", "guest_name": "LaraAmtSpoof", "phone": "+491709004444", "pipeline_stage": "Confirmed", "final_paid_eur": 1}),
            ):
                r_li = c_crm_p23.post_json("/api/omnichannel-crm", payload_li, headers=lara_hdrs_p27)
                assert r_li.status == 403 and r_li.json().get("ok") is False, (
                    f"DEFECT-P2-27: {lbl_li} bypassed lara ingest_lead RBAC: {r_li.status} {r_li.text[:240]}"
                )
            r_mi_pend = c_crm_p23.post_json(
                "/api/omnichannel-crm",
                {"action": "ingest_lead", "event_id": f"master_pend_paid_{uid}", "guest_name": "MasterPend", "phone": "+491709004445", "pipeline_stage": "Paid", "linked_voucher_no": vo_fady_spoof.lower(), "final_paid_eur": 400},
                headers=crm_hdrs_p23,
            )
            assert r_mi_pend.status == 422 and "PENDING_ACCOUNTANT" in str(r_mi_pend.json().get("error", "")), (
                f"DEFECT-P2-27: non-lara ingest_lead linked Paid to PENDING_ACCOUNTANT voucher: {r_mi_pend.status} {r_mi_pend.text[:240]}"
            )

            rej_vo = f"REJ-{uid.upper()}"
            none_vo = f"NONE-{uid.upper()}"
            conn_p27 = sqlite3.connect(str(h.erp_db_file), timeout=4.0)
            try:
                for ev_bad in (f"lara_paid_spoof_{uid}", f"lara_stat_spoof_{uid}", f"lara_amt_spoof_{uid}", f"master_pend_paid_{uid}"):
                    assert conn_p27.execute("SELECT 1 FROM website_leads_crm WHERE event_id = ?", (ev_bad,)).fetchone() is None, (
                        f"DEFECT-P2-27: blocked ingest_lead inserted row {ev_bad}"
                    )
                rf_cols_27 = [r[1] for r in conn_p27.execute("PRAGMA table_info(reservations_fact)").fetchall() if r[1] != "id"]
                base_27 = dict(zip(
                    rf_cols_27,
                    conn_p27.execute(f"SELECT {', '.join(rf_cols_27)} FROM reservations_fact WHERE id = ?", (id_fady_spoof,)).fetchone(),
                ))
                ph_27 = ",".join("?" for _ in rf_cols_27)
                with conn_p27:
                    for vo_new, dep_st_new, qr_pfx in (
                        (rej_vo, "REJECTED_TO_REST", "QR-REJ-"),
                        (none_vo, "NONE", "QR-NONE-"),
                    ):
                        sv = dict(base_27)
                        sv["voucher_no"] = vo_new
                        sv["qr_token"] = f"{qr_pfx}{uid.upper()}"
                        sv["deposit_verification_status"] = dep_st_new
                        sv["deposit_receipt_no"] = ""
                        sv["deposit_egp_equiv"] = 0.0
                        sv["actual_paid_total_egp"] = 0.0
                        sv["rest_egp_equiv"] = 1710.0
                        sv["boarding_status"] = "CONFIRMED"
                        sv["payment_status"] = "OPEN_REST"
                        sv["workflow_stage"] = "OPS_CONFIRMED"
                        sv["commission_status"] = "PENDING_EXECUTION"
                        sv["seller_username"] = "fady"
                        sv["commission_type"] = "SELLER_SHARE_10"
                        conn_p27.execute(f"INSERT INTO reservations_fact ({', '.join(rf_cols_27)}) VALUES ({ph_27})", [sv[k] for k in rf_cols_27])
                    conn_p27.execute(
                        "INSERT INTO seller_commissions_ledger (created_at, period_month, tx_date, seller_username, rep_scope, branch_code, source_channel, commission_type, voucher_no, guest_name, product_name, pax, gross_amount_egp, supplier_cost_egp, commissionable_base_egp, commission_rate, commission_egp, status, notes) "
                        "VALUES ('2026-12-22T00:00:00Z', '2027-01', ?, 'fady', 'FADY', 'CYRENE', 'SELLER_SHARE_LINK', 'SELLER_SHARE_10', ?, 'None Unrcp', 'Ras Mohammed', 1, 1710, 0, 1710, 0.1, 171, 'PENDING_EXECUTION', 'p27 test')",
                        (future_iso_date(19), none_vo),
                    )
                    conn_p27.execute(
                        "INSERT INTO website_leads_crm (event_id, received_at, lead_type, lang, guest_name, phone, email, interest_items, people, trip_date, estimated_eur, final_paid_eur, status, pipeline_stage, linked_voucher_no) "
                        "VALUES (?, '2026-12-22T00:00:00Z', 'BOOKING', 'en', 'Rej Spoof', '+491709005551', '', 'snorkeling_ras_mohammed', 1, ?, 30, 30, 'PAID_COMPLETED', 'Paid', ?)",
                        (f"slb_{rej_vo.lower()}", future_iso_date(19), rej_vo.lower()),
                    )
                    conn_p27.execute(
                        "INSERT INTO website_leads_crm (event_id, received_at, lead_type, lang, guest_name, phone, email, interest_items, people, trip_date, estimated_eur, final_paid_eur, status, pipeline_stage, linked_voucher_no) "
                        "VALUES (?, '2026-12-22T00:00:00Z', 'BOOKING', 'en', 'None Unrcp', '+491709005552', '', 'snorkeling_ras_mohammed', 1, ?, 30, 0, 'BOOKED', 'Confirmed', ?)",
                        (f"slb_{none_vo.lower()}", future_iso_date(19), none_vo),
                    )
            finally:
                conn_p27.close()

            r_oct_rej = c_crm_p23.get("/api/omnichannel-crm?action=export_oct&include_all_paid=1", headers=crm_hdrs_p23)
            assert r_oct_rej.status == 200 and int(r_oct_rej.json().get("paid_count", -1)) == 0, (
                f"DEFECT-P2-27: export_oct emitted REJECTED_TO_REST voucher: {r_oct_rej.text[:300]}"
            )
            r_mp_rej = c_crm_p23.post_json(
                "/api/omnichannel-crm",
                {"action": "mark_paid", "voucher_no": rej_vo, "final_paid_eur": 30},
                headers=crm_hdrs_p23,
            )
            assert r_mp_rej.status == 422 and "REJECTED_TO_REST" in str(r_mp_rej.json().get("error", "")), (
                f"DEFECT-P2-27: mark_paid promoted REJECTED_TO_REST voucher: {r_mp_rej.status} {r_mp_rej.text[:240]}"
            )
            r_mi_rej = c_crm_p23.post_json(
                "/api/omnichannel-crm",
                {"action": "ingest_lead", "event_id": f"master_rej_paid_{uid}", "guest_name": "MasterRej", "phone": "+491709005553", "pipeline_stage": "Paid", "linked_voucher_no": rej_vo.lower(), "final_paid_eur": 30},
                headers=crm_hdrs_p23,
            )
            assert r_mi_rej.status == 422 and "REJECTED_TO_REST" in str(r_mi_rej.json().get("error", "")), (
                f"DEFECT-P2-27: non-lara ingest_lead linked Paid to REJECTED_TO_REST voucher: {r_mi_rej.status} {r_mi_rej.text[:240]}"
            )
            r_mp_none = c_crm_p23.post_json(
                "/api/omnichannel-crm",
                {"action": "mark_paid", "voucher_no": none_vo, "final_paid_eur": 30},
                headers=crm_hdrs_p23,
            )
            assert r_mp_none.status == 200 and (r_mp_none.json().get("oct_sync") or {}).get("skipped") is True and (r_mp_none.json().get("oct_sync") or {}).get("queued_local") is False, (
                f"DEFECT-P2-27: unreceipted NONE mark_paid did not skip OCT webhook queue: {r_mp_none.text[:300]}"
            )
            oct_q_file = h.storage_dir / "oct_paid_queue.jsonl"
            if oct_q_file.is_file():
                oct_q_txt = oct_q_file.read_text(encoding="utf-8", errors="replace")
                assert none_vo not in oct_q_txt and rej_vo not in oct_q_txt, (
                    f"DEFECT-P2-27: oct_paid_queue.jsonl leaked unreceipted/rejected voucher: {oct_q_txt[:400]}"
                )
            conn_p27v = sqlite3.connect(str(h.erp_db_file), timeout=4.0)
            try:
                assert conn_p27v.execute("SELECT 1 FROM website_leads_crm WHERE event_id = ?", (f"master_rej_paid_{uid}",)).fetchone() is None
                rf_rej_after = conn_p27v.execute(
                    "SELECT deposit_verification_status, payment_status, actual_paid_total_egp, commission_status FROM reservations_fact WHERE voucher_no = ?",
                    (rej_vo,),
                ).fetchone()
                assert rf_rej_after == ("REJECTED_TO_REST", "OPEN_REST", 0.0, "PENDING_EXECUTION"), (
                    f"DEFECT-P2-27: REJECTED_TO_REST voucher mutated: {rf_rej_after!r}"
                )
                sc_none_after = conn_p27v.execute(
                    "SELECT status FROM seller_commissions_ledger WHERE voucher_no = ?",
                    (none_vo,),
                ).fetchone()
                assert sc_none_after == ("PENDING_EXECUTION",), (
                    f"DEFECT-P2-27: unreceipted NONE voucher unlocked commission: {sc_none_after!r}"
                )
            finally:
                conn_p27v.close()
            r_oct_none = c_crm_p23.get("/api/omnichannel-crm?action=export_oct&include_all_paid=1", headers=crm_hdrs_p23)
            assert r_oct_none.status == 200 and int(r_oct_none.json().get("paid_count", -1)) == 0, (
                f"DEFECT-P2-27: export_oct emitted unreceipted NONE->PENDING_ACCOUNTANT voucher: {r_oct_none.text[:300]}"
            )

            # DEFECT-P2-20: sc_erp_sync_guest_account_on_voucher_change() partial row missing actual_paid_total_egp
            partial_sync_out = json.loads(_run_php_cli(
                h,
                'require $argv[1] . "/includes/erp_db.php"; require_once $argv[1] . "/includes/erp_v3_extensions.php"; '
                '$pdo = sc_erp_pdo(); '
                '$res = sc_erp_sync_guest_account_on_voucher_change($pdo, ['
                '  "source_file" => "SELLER_SHARE_LINK", "voucher_no" => "SLB-PART-' + uid.upper() + '", '
                '  "divers_names" => "Partial Unver", "guest_phone" => "+491709998877", '
                '  "trip_name" => "Ras Mohammed", "trip_date" => "' + future_iso_date(18) + '", '
                '  "booked_total_egp" => 1710.0, "deposit_egp_equiv" => 1710.0, '
                '  "deposit_verification_status" => "PENDING_ACCOUNTANT", "deposit_receipt_no" => ""'
                '], "CANCELLED_RETAINED"); '
                '$lp = $pdo->query("SELECT lifetime_paid_egp FROM guest_customer_accounts WHERE username = " . $pdo->quote($res["guest_username"]))->fetchColumn(); '
                'echo json_encode(["res" => $res, "lifetime_paid_egp" => (float) $lp]);',
                args=[str(h.repo_root)],
            ))
            assert float(partial_sync_out["lifetime_paid_egp"]) == 0.0, (
                f"DEFECT-P2-20: partial unverified row sync leaked deposit_egp_equiv: {partial_sync_out!r}"
            )

            # Positive sanity check: genuinely VERIFIED receipted voucher STILL settles, earns commission, and exports OCT!
            ver_vo = f"VER-{uid.upper()}"
            conn_pos = sqlite3.connect(str(h.erp_db_file), timeout=4.0)
            try:
                rf_cols = [r[1] for r in conn_pos.execute("PRAGMA table_info(reservations_fact)").fetchall() if r[1] != "id"]
                src_vals = dict(zip(
                    rf_cols,
                    conn_pos.execute(f"SELECT {', '.join(rf_cols)} FROM reservations_fact WHERE id = ?", (id_fady_spoof,)).fetchone(),
                ))
                src_vals["voucher_no"] = ver_vo
                src_vals["qr_token"] = f"QR-VER-{uid.upper()}"
                src_vals["deposit_verification_status"] = "VERIFIED"
                src_vals["deposit_receipt_no"] = f"TR-POS-{uid.upper()}"
                src_vals["deposit_egp_equiv"] = float(src_vals["estimated_revenue_egp"] or 1710.0)
                src_vals["actual_paid_total_egp"] = float(src_vals["estimated_revenue_egp"] or 1710.0)
                src_vals["rest_egp_equiv"] = 0.0
                src_vals["boarding_status"] = "CONFIRMED"
                src_vals["payment_status"] = "OPEN_REST"
                src_vals["workflow_stage"] = "OPS_CONFIRMED"
                src_vals["commission_status"] = "PENDING_EXECUTION"
                src_vals["seller_username"] = "fady"
                src_vals["commission_type"] = "SELLER_SHARE_10"
                with conn_pos:
                    ph = ",".join("?" for _ in rf_cols)
                    cur_ver = conn_pos.execute(f"INSERT INTO reservations_fact ({', '.join(rf_cols)}) VALUES ({ph})", [src_vals[k] for k in rf_cols])
                    ver_id = int(cur_ver.lastrowid)
                    conn_pos.execute(
                        "INSERT INTO seller_commissions_ledger (created_at, period_month, tx_date, seller_username, rep_scope, branch_code, source_channel, commission_type, voucher_no, guest_name, product_name, pax, gross_amount_egp, supplier_cost_egp, commissionable_base_egp, commission_rate, commission_egp, status, notes) "
                        "VALUES ('2026-12-22T00:00:00Z', '2027-01', ?, 'fady', 'FADY', 'CYRENE', 'SELLER_SHARE_LINK', 'SELLER_SHARE_10', ?, 'Verified Pos', 'Ras Mohammed', 1, 1710, 0, 1710, 0.1, 171, 'PENDING_EXECUTION', 'pos test')",
                        (future_iso_date(19), ver_vo),
                    )
                    conn_pos.execute(
                        "INSERT INTO website_leads_crm (event_id, received_at, lead_type, lang, guest_name, phone, email, interest_items, people, trip_date, estimated_eur, final_paid_eur, status, pipeline_stage, linked_voucher_no) "
                        "VALUES (?, '2026-12-22T00:00:00Z', 'BOOKING', 'en', 'Verified Pos', '+491709997766', '', 'snorkeling_ras_mohammed', 1, ?, 30, 0, 'BOOKED', 'Confirmed', ?)",
                        (f"slb_{ver_vo.lower()}", future_iso_date(19), ver_vo),
                    )
            finally:
                conn_pos.close()

            r_crb_ver = c_erp.post_json(
                "/handlers/erp_api.php",
                {"action": "collect_rest_board", "csrf_token": erp_csrf, "id": ver_id},
                headers={"Origin": h.base_url, "X-CSRF-Token": erp_csrf},
            )
            assert r_crb_ver.status == 200 and r_crb_ver.json().get("ok") is True
            assert r_crb_ver.json().get("payment_status") == "PAID" and r_crb_ver.json().get("commission_status") == "EARNED_UNPAID" and r_crb_ver.json().get("workflow_stage") == "COMPLETED_SETTLED", (
                f"Verified voucher failed positive settlement sanity check: {r_crb_ver.text[:240]}"
            )
            oct_pos = json.loads(_run_php_cli(
                h,
                'require $argv[1] . "/includes/erp_db.php"; require_once $argv[1] . "/includes/omnichannel_crm.php"; echo json_encode(sc_crm_export_oct(sc_erp_pdo(), ["include_all_paid" => true]));',
                args=[str(h.repo_root)],
            ))
            assert int(oct_pos.get("paid_count", -1)) == 1, (
                f"Expected export_oct paid_count==1 (strictly verified {ver_vo}, excluding 2 spoofed rows), got {oct_pos!r}"
            )

            # 8b) Iteration 10 RBAC, horizontal isolation, detach & DEFECT-P2-30/31/32 permanent locks
            _run_php_cli(
                h,
                'require $argv[1] . "/includes/erp_db.php"; $pdo = sc_erp_pdo(); '
                '$pdo->prepare("UPDATE users SET password_hash = ? WHERE username = \'website.online\'")->execute([password_hash("TestOnline@2026", PASSWORD_BCRYPT)]);',
                args=[str(h.repo_root)],
            )
            fady_open_vo = f"OPEN-FADY-{uid.upper()}"
            fady_unlinked_ev = f"ev_fady_unl_{uid}"
            fady_open_ev = f"ev_fady_open_{uid}"
            adel_ev = f"ev_adel_iso_{uid}"
            adel_vo = f"PEND-ADEL-{uid.upper()}"
            rej_onl_vo = f"REJ-ONL-{uid.upper()}"
            rej_onl_zero_vo = f"REJ-ONLZ-{uid.upper()}"
            rej_det_vo = f"REJ-DET-{uid.upper()}"
            rej_det_ev = f"ev_rej_det_{uid}"
            ren_vo_new = f"RENAMED-{uid.upper()}"
            none_ren_vo = f"NONE-REN-{uid.upper()}"
            none_ren_new = f"NONE-REN2-{uid.upper()}"
            canc_mod_vo = f"CANC-MOD-{uid.upper()}"
            ver_mod_vo = f"VER-MOD-{uid.upper()}"
            adel_ext_id = f"ext_adel_{uid}"
            conn_i10 = sqlite3.connect(str(h.erp_db_file), timeout=4.0)
            try:
                rf_cols10 = [r[1] for r in conn_i10.execute("PRAGMA table_info(reservations_fact)").fetchall() if r[1] != "id"]
                base_rf = dict(zip(
                    rf_cols10,
                    conn_i10.execute(f"SELECT {', '.join(rf_cols10)} FROM reservations_fact WHERE id = ?", (id_fady_spoof,)).fetchone(),
                ))
                def _ins_rf(
                    vo_name: str,
                    seller: str,
                    dep_st: str,
                    dep_rcp: str,
                    pay_st: str = "OPEN_REST",
                    rest_eq: float = 1710.0,
                    act_paid: float = 0.0,
                    booking_state: str = "EXECUTED",
                    adults: int = 1,
                    est_rev: float = 1710.0,
                    dep_eq: float | None = None,
                    adult_unit_eur: float | None = None,
                    guest_name: str = "",
                    guest_phone: str = "",
                ) -> int:
                    rv = dict(base_rf)
                    rv["voucher_no"] = vo_name
                    rv["qr_token"] = f"QR-{vo_name}"
                    rv["seller_username"] = seller
                    rv["seller_type"] = "HOTEL_SELLER"
                    rv["divers_names"] = guest_name if guest_name else f"Guest {vo_name}"
                    rv["guest_phone"] = guest_phone
                    if "guest_account_username" in rv:
                        rv["guest_account_username"] = ""
                    if "guest_email" in rv:
                        rv["guest_email"] = ""
                    rv["deposit_verification_status"] = dep_st
                    rv["deposit_receipt_no"] = dep_rcp
                    rv["payment_status"] = pay_st
                    rv["workflow_stage"] = "CANCELLED" if booking_state == "CANCELLED" else "OPS_CONFIRMED"
                    rv["booking_state"] = booking_state
                    rv["boarding_status"] = "CANCELLED" if booking_state == "CANCELLED" else "CONFIRMED"
                    rv["adults"] = adults
                    rv["children"] = 0
                    rv["infants"] = 0
                    rv["total_pax"] = adults
                    rv["rest_egp_equiv"] = rest_eq
                    rv["actual_paid_total_egp"] = act_paid
                    rv["collected_rest_egp"] = 0.0
                    rv["deposit_egp_equiv"] = (0.0 if dep_st == "REJECTED_TO_REST" else 500.0) if dep_eq is None else dep_eq
                    rv["commission_status"] = "REVERSED_CANCELLED" if booking_state == "CANCELLED" else "PENDING_EXECUTION"
                    rv["commission_type"] = "INSHEET_10"
                    rv["estimated_revenue_egp"] = est_rev
                    if "booked_total_egp" in rv:
                        rv["booked_total_egp"] = est_rev
                    if adult_unit_eur is not None and "adult_unit_eur" in rv:
                        rv["adult_unit_eur"] = adult_unit_eur
                    if "seller_commission_egp" in rv:
                        rv["seller_commission_egp"] = 0.0 if booking_state == "CANCELLED" else round(est_rev * 0.1, 2)
                    ph10 = ",".join("?" for _ in rf_cols10)
                    return int(conn_i10.execute(f"INSERT INTO reservations_fact ({', '.join(rf_cols10)}) VALUES ({ph10})", [rv[k] for k in rf_cols10]).lastrowid)

                with conn_i10:
                    fady_open_rf_id = _ins_rf(fady_open_vo, "fady.sales", "NONE", "", "OPEN_REST", 1710.0, 0.0, guest_name="Fady Open", guest_phone="+491700008833")
                    adel_rf_id = _ins_rf(adel_vo, "adel.sales", "PENDING_ACCOUNTANT", "", "OPEN_REST", 1710.0, 0.0, guest_name="Adel Guest", guest_phone="+491700008899")
                    _ins_rf(rej_onl_vo, "website.online", "REJECTED_TO_REST", "", "OPEN_REST", 5700.0, 0.0)
                    _ins_rf(rej_onl_zero_vo, "website.online", "REJECTED_TO_REST", "", "OPEN_REST", 5700.0, 0.0)
                    _ins_rf(rej_det_vo, "fady.sales", "REJECTED_TO_REST", "", "OPEN_REST", 1710.0, 0.0)
                    none_ren_id = _ins_rf(none_ren_vo, "fady.sales", "NONE", "", "OPEN_REST", 1710.0, 0.0, dep_eq=500.0)
                    canc_mod_id = _ins_rf(canc_mod_vo, "fady.sales", "NONE", "", "CANCELLED", 0.0, 0.0, booking_state="CANCELLED", dep_eq=0.0)
                    ver_mod_id = _ins_rf(
                        ver_mod_vo,
                        "fady.sales",
                        "VERIFIED_SAFE",
                        f"RCP-VMOD-{uid.upper()}",
                        "OPEN_REST",
                        2850.0,
                        2850.0,
                        adults=2,
                        est_rev=5700.0,
                        dep_eq=2850.0,
                        adult_unit_eur=50.0,
                    )
                    ver_disc_vo = f"VER-DISC-{uid.upper()}"
                    web_iso_vo = f"WEB-ISO-{uid.upper()}"
                    adm_reas_vo = f"ADM-REAS-{uid.upper()}"
                    adm_unc_vo = f"ADM-UNC-{uid.upper()}"
                    ver_disc_id = _ins_rf(
                        ver_disc_vo,
                        "fady.sales",
                        "VERIFIED_SAFE",
                        f"RCP-VDISC-{uid.upper()}",
                        "OPEN_REST",
                        2280.0,
                        2850.0,
                        adults=2,
                        est_rev=5130.0,
                        dep_eq=2850.0,
                        adult_unit_eur=50.0,
                    )
                    conn_i10.execute(
                        "UPDATE reservations_fact SET discount_type = 'PERCENT', discount_value = 10.0, discount_currency = 'EUR', discount_egp = 570.0, booked_total_egp = 5700.0, list_total_egp = 5700.0, snork_pax = 2 WHERE id = ?",
                        (ver_disc_id,),
                    )
                    web_iso_id = _ins_rf(web_iso_vo, "website.online", "NONE", "", "OPEN_REST", 1710.0, 0.0)
                    conn_i10.execute(
                        "UPDATE reservations_fact SET booking_channel_mode = 'ONLINE_DIRECT', seller_type = 'ONLINE_SELLER', channel = 'WEBSITE_ONLINE' WHERE id = ?",
                        (web_iso_id,),
                    )
                    adm_reas_id = _ins_rf(adm_reas_vo, "fady.sales", "NONE", "", "OPEN_REST", 1710.0, 0.0)
                    conn_i10.execute(
                        "INSERT INTO seller_commissions_ledger (created_at, period_month, tx_date, seller_username, rep_scope, branch_code, source_channel, commission_type, voucher_no, guest_name, product_name, pax, gross_amount_egp, supplier_cost_egp, commissionable_base_egp, commission_rate, commission_egp, status, notes) "
                        "VALUES ('2026-12-22T00:00:00Z', '2027-01', ?, 'fady.sales', 'FADY', 'CYRENE', 'LIVE_MOBILE_APP', 'INSHEET_10', ?, 'Reassign Test', 'Ras Mohammed', 1, 1710, 0, 1710, 0.1, 171, 'PENDING_EXECUTION', 'iter12 reassign')",
                        (future_iso_date(20), adm_reas_vo),
                    )
                    adm_unc_id = _ins_rf(adm_unc_vo, "fady.sales", "NONE", "", "CANCELLED", 0.0, 0.0, booking_state="CANCELLED", adults=1, est_rev=1710.0, dep_eq=0.0)
                    conn_i10.execute(
                        "UPDATE reservations_fact SET cancelled_pax = 1 WHERE id = ?",
                        (adm_unc_id,),
                    )
                    conn_i10.execute(
                        "INSERT INTO seller_commissions_ledger (created_at, period_month, tx_date, seller_username, rep_scope, branch_code, source_channel, commission_type, voucher_no, guest_name, product_name, pax, gross_amount_egp, supplier_cost_egp, commissionable_base_egp, commission_rate, commission_egp, status, notes) "
                        "VALUES ('2026-12-22T00:00:00Z', '2027-01', ?, 'fady.sales', 'FADY', 'CYRENE', 'LIVE_MOBILE_APP', 'INSHEET_10', ?, 'Uncancel Test', 'Ras Mohammed', 1, 1710, 0, 1710, 0.1, 0, 'REVERSED_CANCELLED', 'iter12 uncancel')",
                        (future_iso_date(20), adm_unc_vo),
                    )
                    adel_gca_phone = "+491709998866"
                    conn_i10.execute(
                        "INSERT INTO guest_customer_accounts (username, created_at, updated_at, guest_name, guest_phone, guest_phone_norm, guest_email, referred_by_seller, first_voucher_no, latest_voucher_no, latest_trip_name, latest_trip_date) "
                        "VALUES (?, '2026-12-22T00:00:00Z', '2026-12-22T00:00:00Z', 'Adel VIP', ?, '491709998866', ?, 'adel.sales', ?, ?, 'Ras Mohammed', ?)",
                        (f"guest.adel.vip.{uid}", adel_gca_phone, f"adel.vip.{uid}@test.local", adel_vo, adel_vo, future_iso_date(20)),
                    )

                    cur_at = conn_i10.execute(
                        "INSERT INTO omnichannel_crm_threads (thread_key, created_at, updated_at, last_message_at, primary_channel, channels_json, guest_name, phone, phone_norm, email, external_sender_id, lang, pipeline_stage, lead_event_id, linked_voucher_no, owner_agent, seller_username, unread_staff_count, human_muted_until, last_snippet, attribution_json) "
                        "VALUES (?, '2026-12-22T00:00:00Z', '2026-12-22T00:00:00Z', '2026-12-22T00:00:00Z', 'WHATSAPP', '[\"WHATSAPP\"]', 'Adel Guest', '+491700008811', '491700008811', 'adel.iso@secret.test', ?, 'en', 'Confirmed', ?, ?, 'adel.sales', 'adel.sales', 0, 0, 'init', '{}')",
                        (f"th_adel_{uid}", adel_ext_id, adel_ev, adel_vo),
                    )
                    adel_tid = int(cur_at.lastrowid)
                    conn_i10.execute(
                        "INSERT INTO website_leads_crm (event_id, received_at, lead_type, lang, guest_name, phone, email, interest_items, people, trip_date, estimated_eur, final_paid_eur, status, pipeline_stage, seller_username, owner_agent, thread_id, linked_voucher_no) "
                        "VALUES (?, '2026-12-22T00:00:00Z', 'BOOKING', 'en', 'Adel Guest', '+491700008811', 'adel.iso@secret.test', 'OWD', 1, ?, 100, 0, 'VOUCHER_ISSUED', 'Confirmed', 'adel.sales', 'adel.sales', ?, ?)",
                        (adel_ev, future_iso_date(20), adel_tid, adel_vo),
                    )
                    adel_num_id = int(conn_i10.execute("SELECT id FROM website_leads_crm WHERE event_id = ?", (adel_ev,)).fetchone()[0])
                    conn_i10.execute(
                        "INSERT INTO website_leads_crm (event_id, received_at, lead_type, lang, guest_name, phone, email, interest_items, people, trip_date, estimated_eur, final_paid_eur, status, pipeline_stage, seller_username, owner_agent, gclid) "
                        "VALUES (?, '2026-12-22T00:00:00Z', 'BOOKING', 'en', 'Fady Unl', '+491700008822', '', 'OWD', 1, ?, 250, 0, 'VOUCHER_ISSUED', 'Confirmed', 'fady.sales', 'fady.sales', 'GCLID_FADY_UNL')",
                        (fady_unlinked_ev, future_iso_date(20)),
                    )
                    conn_i10.execute(
                        "INSERT INTO website_leads_crm (event_id, received_at, lead_type, lang, guest_name, phone, email, interest_items, people, trip_date, estimated_eur, final_paid_eur, status, pipeline_stage, seller_username, owner_agent, linked_voucher_no) "
                        "VALUES (?, '2026-12-22T00:00:00Z', 'BOOKING', 'en', 'Fady Open', '+491700008833', '', 'OWD', 1, ?, 100, 0, 'VOUCHER_ISSUED', 'Confirmed', 'fady.sales', 'fady.sales', ?)",
                        (fady_open_ev, future_iso_date(20), fady_open_vo),
                    )
                    conn_i10.execute(
                        "INSERT INTO website_leads_crm (event_id, received_at, lead_type, lang, guest_name, phone, email, interest_items, people, trip_date, estimated_eur, final_paid_eur, status, pipeline_stage, seller_username, owner_agent, linked_voucher_no) "
                        "VALUES (?, '2026-12-22T00:00:00Z', 'BOOKING', 'en', 'Rej Detach', '+491700008844', '', 'Ras Mohammed', 1, ?, 100, 100, 'PAID_COMPLETED', 'Paid', 'fady.sales', 'fady.sales', ?)",
                        (rej_det_ev, future_iso_date(20), rej_det_vo),
                    )
            finally:
                conn_i10.close()

            def _erp_login(uname: str, pwd: str):
                cl = h.new_client()
                lr = cl.post_json("/handlers/erp_api.php", {"action": "login", "username": uname, "password": pwd}, headers={"Origin": h.base_url})
                assert lr.status == 200 and lr.json().get("ok") is True, f"Login failed for {uname}: {lr.status} {lr.text[:200]}"
                return cl, str(lr.json()["csrf_token"])

            c_fady, csrf_fady = _erp_login("fady.sales", "FadySales@2026")
            c_lara, csrf_lara = _erp_login("lara.care", "LaraCare@2026")
            c_hoss, csrf_hoss = _erp_login("hossam.ads", "HossamAds@2026")
            c_onl, csrf_onl = _erp_login("website.online", "TestOnline@2026")
            c_jetty, csrf_jetty = _erp_login("talal.jetty", "TalalJetty@2026")
            c_ops, csrf_ops = _erp_login("ahmed.nasr", "NasrOps@2026")

            oct_q_before = oct_q_file.read_text(encoding="utf-8", errors="replace") if oct_q_file.is_file() else ""

            # 1) fady.sales update_stage='Paid' & crm_update_stage='Paid' (unlinked + OPEN_REST) -> 403
            for ev_t in (fady_unlinked_ev, fady_open_ev):
                rf1 = c_fady.post_json("/api/omnichannel-crm", {"action": "update_stage", "event_id": ev_t, "stage": "Paid", "final_paid_eur": 250, "csrf_token": csrf_fady}, headers={"Origin": h.base_url, "X-CSRF-Token": csrf_fady})
                rf2 = c_fady.post_json("/handlers/erp_api.php", {"action": "crm_update_stage", "event_id": ev_t, "stage": "Paid", "final_paid_eur": 250, "csrf_token": csrf_fady}, headers={"Origin": h.base_url, "X-CSRF-Token": csrf_fady})
                assert rf1.status == 403 and rf2.status == 403, f"DEFECT-P2-30a: fady bypassed Paid on {ev_t}: api={rf1.status} erp={rf2.status}"
            oct_q_after = oct_q_file.read_text(encoding="utf-8", errors="replace") if oct_q_file.is_file() else ""
            assert oct_q_after == oct_q_before and fady_unlinked_ev not in oct_q_after, "DEFECT-P2-30a: oct_paid_queue.jsonl mutated"

            # 2) lara.care & hossam.ads on erp_api.php crm_ingest_lead/crm_update_stage/crm_mark_paid -> 403
            for who, (cl_w, cs_w) in (("lara", (c_lara, csrf_lara)), ("hossam", (c_hoss, csrf_hoss))):
                for pl in (
                    {"action": "crm_ingest_lead", "event_id": f"{who}_blk_{uid}", "pipeline_stage": "Paid", "final_paid_eur": 100},
                    {"action": "crm_ingest_lead", "event_id": f"{who}_stl_{uid}", "pipeline_stage": "New", "status": "SETTLED"},
                    {"action": "crm_update_stage", "event_id": fady_unlinked_ev, "stage": "Paid", "final_paid_eur": 100},
                    {"action": "crm_mark_paid", "event_id": fady_unlinked_ev, "final_paid_eur": 100},
                ):
                    rw = cl_w.post_json("/handlers/erp_api.php", {**pl, "csrf_token": cs_w}, headers={"Origin": h.base_url, "X-CSRF-Token": cs_w})
                    assert rw.status == 403, f"EXP-10-01: {who} bypassed {pl['action']}: {rw.status} {rw.text[:200]}"

            # 3) website.online (ONLINE_SELLER) cannot mark Paid -> 403
            for url_o, pl_o in (
                ("/api/omnichannel-crm", {"action": "mark_paid", "event_id": fady_unlinked_ev, "final_paid_eur": 100}),
                ("/handlers/erp_api.php", {"action": "crm_mark_paid", "event_id": fady_unlinked_ev, "final_paid_eur": 100}),
                ("/api/omnichannel-crm", {"action": "update_stage", "event_id": fady_unlinked_ev, "stage": "Paid", "final_paid_eur": 100}),
                ("/handlers/erp_api.php", {"action": "crm_update_stage", "event_id": fady_unlinked_ev, "stage": "Paid", "final_paid_eur": 100}),
            ):
                ro = c_onl.post_json(url_o, {**pl_o, "csrf_token": csrf_onl}, headers={"Origin": h.base_url, "X-CSRF-Token": csrf_onl})
                assert ro.status == 403, f"ONLINE_SELLER bypassed {pl_o['action']}: {ro.status} {ro.text[:200]}"

            # 4) Horizontal isolation (fady.sales targeting adel.sales) -> 403
            for url_h, pl_h in (
                ("/api/omnichannel-crm", {"action": "ingest_lead", "event_id": adel_ev, "guest_name": "STOLEN"}),
                ("/handlers/erp_api.php", {"action": "crm_ingest_lead", "event_id": adel_ev, "guest_name": "STOLEN"}),
                ("/api/omnichannel-crm", {"action": "ingest_lead", "event_id": str(adel_num_id), "guest_name": "IDOR_NUM"}),
                ("/handlers/erp_api.php", {"action": "crm_ingest_lead", "event_id": adel_vo, "guest_name": "IDOR_VO"}),
                ("/api/omnichannel-crm", {"action": "ingest_lead", "event_id": f"hijack_ph_{uid}", "phone": "+491700008811", "guest_name": "HIJACK_PH"}),
                ("/handlers/erp_api.php", {"action": "crm_ingest_lead", "event_id": f"hijack_em_{uid}", "email": "adel.iso@secret.test", "guest_name": "HIJACK_EM"}),
                ("/api/omnichannel-crm", {"action": "append_message", "thread_id": adel_tid, "body_text": "INJ_API"}),
                ("/handlers/erp_api.php", {"action": "crm_append_message", "thread_id": adel_tid, "body_text": "INJ_ERP"}),
                ("/api/omnichannel-crm", {"action": "append_message", "event_id": fady_unlinked_ev, "thread_id": adel_tid, "body_text": "CROSS_TH"}),
                ("/handlers/erp_api.php", {"action": "crm_append_message", "phone": "+491700008811", "body_text": "PH_ONLY"}),
                ("/handlers/erp_api.php", {"action": "update_reservation_full", "reservation_id": adel_rf_id, "hotel_name": "HIJACK_HOTEL"}),
            ):
                rh = c_fady.post_json(url_h, {**pl_h, "csrf_token": csrf_fady}, headers={"Origin": h.base_url, "X-CSRF-Token": csrf_fady})
                assert rh.status == 403, f"DEFECT-P2-30b/EXP-10-03/04: fady horizontal bypass on {pl_h}: {rh.status} {rh.text[:200]}"

            # 5) Unverified-voucher detach locks (linked_voucher_no="" & issue_voucher on REJ-*) -> 422
            conn_flev = sqlite3.connect(str(h.erp_db_file), timeout=4.0)
            try:
                fady_lead_ev = str(conn_flev.execute("SELECT event_id FROM website_leads_crm WHERE id = ?", (int(fady_lead_id),)).fetchone()[0])
            finally:
                conn_flev.close()
            for url_d, act_d in (("/api/omnichannel-crm", "ingest_lead"), ("/handlers/erp_api.php", "crm_ingest_lead")):
                rd = c_erp.post_json(url_d, {"action": act_d, "event_id": fady_lead_ev, "pipeline_stage": "Paid", "linked_voucher_no": "", "final_paid_eur": 400, "csrf_token": erp_csrf}, headers={"Origin": h.base_url, "X-CSRF-Token": erp_csrf})
                assert rd.status == 422, f"DEFECT-P2-30c: empty linked_voucher_no detached unverified voucher on {act_d}: {rd.status} {rd.text[:200]}"
            r_iv_rej = c_crm_p23.post_json(
                "/api/omnichannel-crm",
                {"action": "issue_voucher", "event_id": rej_det_ev, "trip_date": future_iso_date(45), "trip_name": "Other Trip"},
                headers=crm_hdrs_p23,
            )
            assert r_iv_rej.status == 422, f"EXP-10-06: issue_voucher detached REJ-* voucher: {r_iv_rej.status} {r_iv_rej.text[:200]}"

            # 6) DEFECT-P2-31: register_online_hub_sale single & batch on REJECTED_TO_REST
            r_onl_100 = c_erp.post_json("/handlers/erp_api.php", {"action": "register_online_hub_sale", "csrf_token": erp_csrf, "voucher_no": rej_onl_vo, "guest_name": "RejOnl", "trip_name": "OWD", "trip_date": future_iso_date(22), "gross_amount": 100, "currency": "EUR", "paid_amount": 100}, headers={"Origin": h.base_url, "X-CSRF-Token": erp_csrf})
            r_onl_bat = c_erp.post_json("/handlers/erp_api.php", {"action": "register_online_hub_sale", "csrf_token": erp_csrf, "sales_batch": [{"voucher_no": rej_onl_vo, "guest_name": "RejOnl", "trip_name": "OWD", "trip_date": future_iso_date(22), "gross_amount": 100, "currency": "EUR", "paid_amount": 100}]}, headers={"Origin": h.base_url, "X-CSRF-Token": erp_csrf})
            assert r_onl_100.status == 422 and r_onl_bat.status == 422, f"DEFECT-P2-31: register_online_hub_sale accepted paid_amount on REJECTED_TO_REST: single={r_onl_100.status} batch={r_onl_bat.status}"
            r_onl_0 = c_erp.post_json("/handlers/erp_api.php", {"action": "register_online_hub_sale", "csrf_token": erp_csrf, "voucher_no": rej_onl_zero_vo, "guest_name": "RejOnlZero", "trip_name": "OWD", "trip_date": future_iso_date(22), "gross_amount": 100, "currency": "EUR", "paid_amount": 0}, headers={"Origin": h.base_url, "X-CSRF-Token": erp_csrf})
            assert r_onl_0.status == 200, f"DEFECT-P2-31: 0-paid online sale update failed: {r_onl_0.status} {r_onl_0.text[:200]}"

            # 7) EXP-10-04: update_reservation_full on PENDING_ACCOUNTANT stays OPEN_REST & rename never inserts EARNED
            r_uf_pay = c_erp.post_json("/handlers/erp_api.php", {"action": "update_reservation_full", "csrf_token": erp_csrf, "reservation_id": adel_rf_id, "rest_amount": 0, "voucher_no": ren_vo_new}, headers={"Origin": h.base_url, "X-CSRF-Token": erp_csrf})
            assert r_uf_pay.status == 200, f"update_reservation_full admin failed: {r_uf_pay.status} {r_uf_pay.text[:200]}"

            # 8) EXP-10-05: modify_voucher_settlement blocked for lara.care / hossam.ads / talal.jetty -> 403
            for who_m, (cl_m, cs_m) in (("lara", (c_lara, csrf_lara)), ("hossam", (c_hoss, csrf_hoss)), ("talal", (c_jetty, csrf_jetty))):
                for mut_m in ({"override_total_egp": 0.01}, {"collect_rest_now": True}, {"cancel_trip": True}):
                    rm = cl_m.post_json("/handlers/erp_api.php", {"action": "modify_voucher_settlement", "csrf_token": cs_m, "id": ver_id, **mut_m}, headers={"Origin": h.base_url, "X-CSRF-Token": cs_m})
                    assert rm.status == 403, f"EXP-10-05: {who_m} bypassed modify_voucher_settlement {mut_m}: {rm.status} {rm.text[:200]}"

            # 8c) Iteration 11 permanent locks — DEFECT-P2-33 (modify_voucher_settlement)
            for who_11, (cl_11, cs_11) in (
                ("lara", (c_lara, csrf_lara)),
                ("hossam", (c_hoss, csrf_hoss)),
                ("website.online", (c_onl, csrf_onl)),
                ("talal", (c_jetty, csrf_jetty)),
            ):
                for pl_11, exp_st in (
                    ({"new_adults": 0, "adults": 0, "new_children": 0, "new_infants": 0}, 403),
                    ({"new_adults": 0, "adults": 2}, 403),
                    ({"new_adults": -1}, 422 if who_11 == "talal" else 403),
                    ({"new_adults": 0.5}, 422 if who_11 == "talal" else 403),
                    ({"new_adults": 1}, 403),
                ):
                    r11 = cl_11.post_json(
                        "/handlers/erp_api.php",
                        {"action": "modify_voucher_settlement", "csrf_token": cs_11, "id": ver_mod_id, **pl_11},
                        headers={"Origin": h.base_url, "X-CSRF-Token": cs_11},
                    )
                    assert r11.status == exp_st, f"DEFECT-P2-33: {who_11} {pl_11} expected {exp_st}, got {r11.status} {r11.text[:200]}"
                if who_11 != "talal":
                    rmb = cl_11.post_json(
                        "/handlers/erp_api.php",
                        {"action": "modify_voucher_settlement", "csrf_token": cs_11, "id": ver_mod_id, "mark_boarded": True},
                        headers={"Origin": h.base_url, "X-CSRF-Token": cs_11},
                    )
                    assert rmb.status == 403, f"DEFECT-P2-33: {who_11} mark_boarded expected 403, got {rmb.status} {rmb.text[:200]}"

            # Admin negative/fractional PAX -> 422; CANCELLED voucher settlement -> 422 for talal & admin
            for bad_pax in ({"new_adults": -1}, {"new_adults": 0.5}):
                r_adm_bp = c_erp.post_json(
                    "/handlers/erp_api.php",
                    {"action": "modify_voucher_settlement", "csrf_token": erp_csrf, "id": ver_mod_id, **bad_pax},
                    headers={"Origin": h.base_url, "X-CSRF-Token": erp_csrf},
                )
                assert r_adm_bp.status == 422, f"DEFECT-P2-33: admin {bad_pax} expected 422, got {r_adm_bp.status} {r_adm_bp.text[:200]}"
            for who_cm, (cl_cm, cs_cm) in (("talal", (c_jetty, csrf_jetty)), ("admin", (c_erp, erp_csrf))):
                r_cm = cl_cm.post_json(
                    "/handlers/erp_api.php",
                    {"action": "modify_voucher_settlement", "csrf_token": cs_cm, "id": canc_mod_id, "collected_amount_egp": 100, "safe_code": "SAFE_JETTY", "mark_trip_done": True},
                    headers={"Origin": h.base_url, "X-CSRF-Token": cs_cm},
                )
                assert r_cm.status == 422, f"DEFECT-P2-33: {who_cm} CANCELLED voucher expected 422, got {r_cm.status} {r_cm.text[:200]}"
            # Positive check: talal.jetty explicit SAFE_JETTY cash collection with unchanged PAX -> 200
            r_jetty_ok = c_jetty.post_json(
                "/handlers/erp_api.php",
                {"action": "modify_voucher_settlement", "csrf_token": csrf_jetty, "id": ver_mod_id, "collected_amount_egp": 100, "safe_code": "SAFE_JETTY"},
                headers={"Origin": h.base_url, "X-CSRF-Token": csrf_jetty},
            )
            assert r_jetty_ok.status == 200 and r_jetty_ok.json().get("ok") is True, (
                f"DEFECT-P2-33 positive: talal SAFE_JETTY cash collection failed: {r_jetty_ok.status} {r_jetty_ok.text[:240]}"
            )

            # 8d) Iteration 11 permanent locks — DEFECT-P2-34 (update_reservation_full)
            r_fady_zero = c_fady.post_json(
                "/handlers/erp_api.php",
                {"action": "update_reservation_full", "csrf_token": csrf_fady, "reservation_id": fady_open_rf_id, "rest_amount": 0, "adults": 1},
                headers={"Origin": h.base_url, "X-CSRF-Token": csrf_fady},
            )
            assert r_fady_zero.status == 403, f"DEFECT-P2-34: fady rest_amount=0 on own NONE expected 403, got {r_fady_zero.status} {r_fady_zero.text[:200]}"
            r_adm_none = c_erp.post_json(
                "/handlers/erp_api.php",
                {"action": "update_reservation_full", "csrf_token": erp_csrf, "reservation_id": none_ren_id, "rest_amount": 0, "voucher_no": none_ren_new},
                headers={"Origin": h.base_url, "X-CSRF-Token": erp_csrf},
            )
            assert r_adm_none.status == 200, f"DEFECT-P2-34: admin rename NONE voucher failed: {r_adm_none.status} {r_adm_none.text[:200]}"
            for who_u, (cl_u, cs_u) in (("lara", (c_lara, csrf_lara)), ("hossam", (c_hoss, csrf_hoss)), ("talal", (c_jetty, csrf_jetty))):
                for target_rf in (adel_rf_id, fady_open_rf_id):
                    ru = cl_u.post_json(
                        "/handlers/erp_api.php",
                        {"action": "update_reservation_full", "csrf_token": cs_u, "reservation_id": target_rf, "hotel_name": "FORGED_HOTEL", "rest_amount": 0, "deposit_amount": 9999, "deposit_currency": "EUR"},
                        headers={"Origin": h.base_url, "X-CSRF-Token": cs_u},
                    )
                    assert ru.status == 403, f"DEFECT-P2-34: {who_u} bypassed update_reservation_full on {target_rf}: {ru.status} {ru.text[:200]}"

            # 8d2) Iteration 12 permanent locks — DEFECT-P2-36, 37, 38, overflows & positive integrity
            # DEFECT-P2-36: Seller reassignment, channel switch, B2B zero-orphan, EXTERNAL_SUPPLIER, branch_code, WEB-* & guest_phone hijack -> 403
            for pl_36 in (
                {"reservation_id": fady_open_rf_id, "keep_current_rest": 1, "keep_current_deposit": 1, "seller_username": "adel.sales"},
                {"reservation_id": fady_open_rf_id, "keep_current_rest": 1, "keep_current_deposit": 1, "booking_channel_mode": "DIRECT_CENTER"},
                {"reservation_id": fady_open_rf_id, "keep_current_rest": 1, "keep_current_deposit": 1, "booking_channel_mode": "B2B_CLIENT", "b2b_client_code": "FAKE_B2B_LOCK"},
                {"reservation_id": fady_open_rf_id, "keep_current_rest": 1, "keep_current_deposit": 1, "rest_collector_method": "EXTERNAL_SUPPLIER", "supplier_code": "AP_BAKAR"},
                {"reservation_id": fady_open_rf_id, "keep_current_rest": 1, "keep_current_deposit": 1, "branch_code": "DREAMS_FAYROUZ"},
                {"reservation_id": fady_open_rf_id, "keep_current_rest": 1, "keep_current_deposit": 1, "guest_phone": adel_gca_phone},
                {"reservation_id": fady_open_rf_id, "keep_current_rest": 1, "keep_current_deposit": 1, "guest_name": f"Hijack ({adel_gca_phone})"},
            ):
                r36 = c_fady.post_json(
                    "/handlers/erp_api.php",
                    {"action": "update_reservation_full", "csrf_token": csrf_fady, **pl_36},
                    headers={"Origin": h.base_url, "X-CSRF-Token": csrf_fady},
                )
                assert r36.status == 403, f"DEFECT-P2-36: fady bypassed {pl_36}: {r36.status} {r36.text[:200]}"
            r36_web = c_onl.post_json(
                "/handlers/erp_api.php",
                {"action": "update_reservation_full", "csrf_token": csrf_onl, "reservation_id": web_iso_id, "booking_state": "CANCELLED", "seller_username": "adel.sales"},
                headers={"Origin": h.base_url, "X-CSRF-Token": csrf_onl},
            )
            assert r36_web.status == 403, f"DEFECT-P2-36: website.online reassigned/cancelled WEB-*: {r36_web.status} {r36_web.text[:200]}"

            # DEFECT-P2-37: Non-finance PAX/cancel/resurrect bypasses in update_reservation_full -> 403
            for pl_37 in (
                {"reservation_id": ver_mod_id, "keep_current_rest": 1, "keep_current_deposit": 1, "adults": 1},
                {"reservation_id": ver_mod_id, "keep_current_rest": 1, "keep_current_deposit": 1, "booking_state": "CANCELLED", "adults": 0},
                {"reservation_id": fady_open_rf_id, "keep_current_rest": 1, "keep_current_deposit": 1, "booking_state": "CANCELLED", "adults": 0},
                {"reservation_id": canc_mod_id, "keep_current_rest": 1, "keep_current_deposit": 1, "booking_state": "EXECUTED"},
            ):
                r37 = c_fady.post_json(
                    "/handlers/erp_api.php",
                    {"action": "update_reservation_full", "csrf_token": csrf_fady, **pl_37},
                    headers={"Origin": h.base_url, "X-CSRF-Token": csrf_fady},
                )
                assert r37.status == 403, f"DEFECT-P2-37: fady bypassed {pl_37}: {r37.status} {r37.text[:200]}"
            r37_ops = c_ops.post_json(
                "/handlers/erp_api.php",
                {"action": "update_reservation_full", "csrf_token": csrf_ops, "reservation_id": adel_rf_id, "booking_state": "CANCELLED", "adults": 0},
                headers={"Origin": h.base_url, "X-CSRF-Token": csrf_ops},
            )
            assert r37_ops.status == 403, f"DEFECT-P2-37: ahmed.nasr cancelled adel voucher via full edit: {r37_ops.status} {r37_ops.text[:200]}"

            # DEFECT-P2-38: JETTY_SUPERVISOR discount metadata wipe, discount_currency & snork_pax tampering -> 403
            for pl_38 in (
                {"discount_type": "NONE", "discount_value": 0, "collected_amount_egp": 50, "safe_code": "SAFE_JETTY"},
                {"discount_currency": "EGP"},
                {"snork_pax": 0},
            ):
                r38 = c_jetty.post_json(
                    "/handlers/erp_api.php",
                    {"action": "modify_voucher_settlement", "csrf_token": csrf_jetty, "id": ver_disc_id, **pl_38},
                    headers={"Origin": h.base_url, "X-CSRF-Token": csrf_jetty},
                )
                assert r38.status == 403, f"DEFECT-P2-38: talal bypassed {pl_38}: {r38.status} {r38.text[:200]}"

            # Overflow & scientific-notation locks -> 422
            for ov_pl in (
                {"new_adults": 1e308},
                {"new_adults": "1e308"},
                {"new_adults": "9223372036854775808"},
                {"new_adults": 1e30},
                {"collected_amount_egp": 1e308},
            ):
                rov = c_erp.post_json(
                    "/handlers/erp_api.php",
                    {"action": "modify_voucher_settlement", "csrf_token": erp_csrf, "id": ver_mod_id, **ov_pl},
                    headers={"Origin": h.base_url, "X-CSRF-Token": erp_csrf},
                )
                assert rov.status == 422, f"Overflow lock modify_voucher_settlement {ov_pl} expected 422, got {rov.status} {rov.text[:200]}"
            rov_uf = c_erp.post_json(
                "/handlers/erp_api.php",
                {"action": "update_reservation_full", "csrf_token": erp_csrf, "reservation_id": fady_open_rf_id, "adults": 1e308},
                headers={"Origin": h.base_url, "X-CSRF-Token": erp_csrf},
            )
            assert rov_uf.status == 422, f"Overflow lock update_reservation_full adults=1e308 expected 422, got {rov_uf.status} {rov_uf.text[:200]}"

            # Authorized positive integrity locks: admin reassign (1 ledger row) & admin un-cancel (synced statuses)
            r_adm_reas = c_erp.post_json(
                "/handlers/erp_api.php",
                {"action": "update_reservation_full", "csrf_token": erp_csrf, "reservation_id": adm_reas_id, "keep_current_rest": 1, "keep_current_deposit": 1, "seller_username": "adel.sales"},
                headers={"Origin": h.base_url, "X-CSRF-Token": erp_csrf},
            )
            assert r_adm_reas.status == 200 and r_adm_reas.json().get("ok") is True, f"Admin reassign failed: {r_adm_reas.status} {r_adm_reas.text[:200]}"
            r_adm_unc = c_erp.post_json(
                "/handlers/erp_api.php",
                {"action": "update_reservation_full", "csrf_token": erp_csrf, "reservation_id": adm_unc_id, "keep_current_rest": 1, "keep_current_deposit": 1, "booking_state": "EXECUTED"},
                headers={"Origin": h.base_url, "X-CSRF-Token": erp_csrf},
            )
            assert r_adm_unc.status == 200 and r_adm_unc.json().get("ok") is True, f"Admin un-cancel failed: {r_adm_unc.status} {r_adm_unc.text[:200]}"

            # 8e) Iteration 11 permanent locks — DEFECT-P2-35 (orphan lead + ext sender + linked_voucher_no shadowing)
            for url_35, act_35, pl_35 in (
                ("/api/omnichannel-crm", "ingest_lead", {"event_id": f"hijack_ext_{uid}", "external_sender_id": adel_ext_id, "guest_name": "HIJACK_EXT"}),
                ("/api/omnichannel-crm", "ingest_lead", {"event_id": f"hijack_vo_api_{uid}", "linked_voucher_no": ren_vo_new, "guest_name": "HIJACK_VO_API"}),
                ("/handlers/erp_api.php", "crm_ingest_lead", {"event_id": f"hijack_vo_erp_{uid}", "linked_voucher_no": ren_vo_new, "guest_name": "HIJACK_VO_ERP"}),
            ):
                r35 = c_fady.post_json(url_35, {"action": act_35, **pl_35, "csrf_token": csrf_fady}, headers={"Origin": h.base_url, "X-CSRF-Token": csrf_fady})
                assert r35.status == 403, f"DEFECT-P2-35: fady bypassed {act_35} {pl_35}: {r35.status} {r35.text[:200]}"

            r_fady_leads = c_fady.get("/api/omnichannel-crm?action=leads")
            assert r_fady_leads.status == 200, f"fady GET leads failed: {r_fady_leads.status}"
            fady_lead_ids = {str(lr.get("event_id", "")) for lr in (r_fady_leads.json().get("leads") or [])}
            for bad_ev in (f"hijack_ph_{uid}", f"hijack_em_{uid}", f"hijack_ext_{uid}", f"hijack_vo_api_{uid}", f"hijack_vo_erp_{uid}"):
                assert bad_ev not in fady_lead_ids, f"DEFECT-P2-35: orphan lead {bad_ev} visible to fady.sales!"

            # Optional cleanup locks: seller_confirm_booking on CANCELLED -> 422; send_guest_login_email lowercase voucher_no
            r_scb_canc = c_erp.post_json(
                "/handlers/erp_api.php",
                {"action": "seller_confirm_booking", "csrf_token": erp_csrf, "id": canc_mod_id},
                headers={"Origin": h.base_url, "X-CSRF-Token": erp_csrf},
            )
            assert r_scb_canc.status == 422, f"Cleanup: seller_confirm_booking on CANCELLED expected 422, got {r_scb_canc.status} {r_scb_canc.text[:200]}"
            r_sgle_forb = c_fady.post_json(
                "/handlers/erp_api.php",
                {"action": "send_guest_login_email", "csrf_token": csrf_fady, "voucher_no": ren_vo_new.lower(), "email": "lower.chk@test.local"},
                headers={"Origin": h.base_url, "X-CSRF-Token": csrf_fady},
            )
            assert r_sgle_forb.status == 403, f"Cleanup: send_guest_login_email lowercase cross-seller expected 403, got {r_sgle_forb.status} {r_sgle_forb.text[:200]}"
            r_sgle_ok = c_erp.post_json(
                "/handlers/erp_api.php",
                {"action": "send_guest_login_email", "csrf_token": erp_csrf, "voucher_no": fady_open_vo.lower(), "email": "lower.ok@test.local"},
                headers={"Origin": h.base_url, "X-CSRF-Token": erp_csrf},
            )
            assert r_sgle_ok.status == 200 and r_sgle_ok.json().get("ok") is True, (
                f"Cleanup: send_guest_login_email lowercase voucher_no failed: {r_sgle_ok.status} {r_sgle_ok.text[:200]}"
            )

            found_adel_lead = json.loads(_run_php_cli(
                h,
                'require $argv[1] . "/includes/erp_db.php"; require_once $argv[1] . "/includes/omnichannel_crm.php"; '
                '$r = sc_crm_find_lead(sc_erp_pdo(), $argv[2]); echo json_encode(["event_id" => $r["event_id"] ?? "", "seller_username" => $r["seller_username"] ?? ""]);',
                args=[str(h.repo_root), ren_vo_new],
            ))
            found_ev_id = str(found_adel_lead.get("event_id", ""))
            assert found_adel_lead.get("seller_username") == "adel.sales" and (
                found_ev_id == adel_ev or found_ev_id.startswith("guest_acct_guest.adel.")
            ), f"DEFECT-P2-35: sc_crm_find_lead shadowed: {found_adel_lead!r}"

            # Verify DB state after all Iteration 10 & 11 negative checks
            conn_chk10 = sqlite3.connect(str(h.erp_db_file), timeout=4.0)
            try:
                assert conn_chk10.execute("SELECT payment_status, workflow_stage, rest_egp_equiv, actual_paid_total_egp FROM reservations_fact WHERE voucher_no = ?", (fady_open_vo,)).fetchone() == ("OPEN_REST", "OPS_CONFIRMED", 1710.0, 0.0)
                assert conn_chk10.execute("SELECT deposit_verification_status, payment_status, actual_paid_total_egp FROM reservations_fact WHERE voucher_no = ?", (rej_onl_vo,)).fetchone() == ("REJECTED_TO_REST", "OPEN_REST", 0.0)
                assert conn_chk10.execute("SELECT deposit_verification_status, payment_status, actual_paid_total_egp FROM reservations_fact WHERE voucher_no = ?", (rej_onl_zero_vo,)).fetchone() == ("REJECTED_TO_REST", "OPEN_REST", 0.0)
                assert conn_chk10.execute("SELECT payment_status, commission_status, rest_egp_equiv FROM reservations_fact WHERE voucher_no = ?", (ren_vo_new,)).fetchone() == ("OPEN_REST", "PENDING_EXECUTION", 0.0)
                assert conn_chk10.execute("SELECT status FROM seller_commissions_ledger WHERE voucher_no = ?", (ren_vo_new,)).fetchone() == ("PENDING_EXECUTION",)
                assert conn_chk10.execute("SELECT payment_status, commission_status, rest_egp_equiv FROM reservations_fact WHERE voucher_no = ?", (none_ren_new,)).fetchone() == ("OPEN_REST", "PENDING_EXECUTION", 0.0)
                assert conn_chk10.execute("SELECT status FROM seller_commissions_ledger WHERE voucher_no = ?", (none_ren_new,)).fetchone() == ("PENDING_EXECUTION",)
                assert conn_chk10.execute("SELECT booking_state, payment_status FROM reservations_fact WHERE id = ?", (canc_mod_id,)).fetchone() == ("CANCELLED", "CANCELLED")
                assert conn_chk10.execute("SELECT booking_state, payment_status, total_pax, collected_rest_egp, rest_egp_equiv FROM reservations_fact WHERE id = ?", (ver_mod_id,)).fetchone() == ("EXECUTED", "OPEN_REST", 2, 100.0, 2750.0)
                assert conn_chk10.execute("SELECT seller_username, guest_name FROM website_leads_crm WHERE event_id = ?", (adel_ev,)).fetchone() == ("adel.sales", "Adel Guest")
                assert conn_chk10.execute("SELECT seller_username FROM omnichannel_crm_threads WHERE id = ?", (adel_tid,)).fetchone() == ("adel.sales",)
                assert conn_chk10.execute("SELECT COUNT(*) FROM omnichannel_crm_messages WHERE thread_id = ?", (adel_tid,)).fetchone()[0] == 0
                assert conn_chk10.execute("SELECT COUNT(*) FROM website_leads_crm WHERE event_id IN (?, ?, ?, ?, ?)", (f"hijack_ph_{uid}", f"hijack_em_{uid}", f"hijack_ext_{uid}", f"hijack_vo_api_{uid}", f"hijack_vo_erp_{uid}")).fetchone()[0] == 0
                assert conn_chk10.execute("SELECT COUNT(*) FROM website_leads_crm WHERE UPPER(TRIM(linked_voucher_no)) = UPPER(TRIM(?)) AND LOWER(TRIM(COALESCE(seller_username, ''))) != 'adel.sales'", (ren_vo_new,)).fetchone()[0] == 0
                assert conn_chk10.execute("SELECT linked_voucher_no FROM website_leads_crm WHERE event_id = ?", (rej_det_ev,)).fetchone() == (rej_det_vo,)
                assert conn_chk10.execute("SELECT COUNT(*) FROM b2b_clients_directory WHERE UPPER(client_code) LIKE '%FAKE_B2B_LOCK%' OR UPPER(name_en) LIKE '%FAKE_B2B_LOCK%'").fetchone()[0] == 0
                assert conn_chk10.execute("SELECT discount_type, discount_value, discount_egp, estimated_revenue_egp, snork_pax FROM reservations_fact WHERE id = ?", (ver_disc_id,)).fetchone() == ("PERCENT", 10.0, 570.0, 5130.0, 2)
                assert conn_chk10.execute("SELECT booking_state, seller_username FROM reservations_fact WHERE id = ?", (web_iso_id,)).fetchone() == ("EXECUTED", "website.online")
                reas_led = conn_chk10.execute("SELECT seller_username, status FROM seller_commissions_ledger WHERE UPPER(TRIM(voucher_no)) = UPPER(TRIM(?))", (adm_reas_vo,)).fetchall()
                assert len(reas_led) == 1 and reas_led[0][0] == "adel.sales", f"Expected single adel.sales ledger row after admin reassign, got {reas_led!r}"
                unc_rf = conn_chk10.execute("SELECT booking_state, payment_status, boarding_status, workflow_stage, cancelled_pax, commission_status FROM reservations_fact WHERE id = ?", (adm_unc_id,)).fetchone()
                assert unc_rf[0] == "EXECUTED" and unc_rf[1] != "CANCELLED" and unc_rf[2] != "CANCELLED" and unc_rf[3] != "CANCELLED" and unc_rf[4] == 0, f"Admin un-cancel split-brain: {unc_rf!r}"
                unc_led = conn_chk10.execute("SELECT status FROM seller_commissions_ledger WHERE UPPER(TRIM(voucher_no)) = UPPER(TRIM(?))", (adm_unc_vo,)).fetchall()
                assert len(unc_led) == 1 and unc_led[0][0] == unc_rf[5], f"Admin un-cancel ledger status mismatch: rf={unc_rf!r} led={unc_led!r}"
            finally:
                conn_chk10.close()

            # 9) Direct PHP CLI helper checks (DEFECT-P2-32)
            cli_d32 = json.loads(_run_php_cli(
                h,
                'require $argv[1] . "/includes/erp_db.php"; require_once $argv[1] . "/includes/omnichannel_crm.php"; '
                '$pdo = sc_erp_pdo(); $out = []; '
                'foreach ([ '
                '  ["hossam_paid", fn() => sc_crm_ingest_lead_unified($pdo, ["event_id" => "cli_h1", "pipeline_stage" => "Paid"], "hossam.ads", "hossam")], '
                '  ["lara_new_settled", fn() => sc_crm_ingest_lead_unified($pdo, ["event_id" => "cli_l1", "pipeline_stage" => "New", "status" => "SETTLED"], "lara.care", "lara")], '
                '  ["lara_mp", fn() => sc_crm_mark_lead_or_voucher_paid($pdo, ["event_id" => "cli_l1", "final_paid_eur" => 100], "lara.care", "lara")], '
                '  ["hossam_mp", fn() => sc_crm_mark_lead_or_voucher_paid($pdo, ["event_id" => "cli_h1", "final_paid_eur" => 100], "hossam.ads", "hossam")], '
                '] as [$k, $fn]) { try { $fn(); $out[$k] = "ALLOWED"; } catch (Throwable $e) { $out[$k] = $e->getMessage(); } } '
                'echo json_encode($out);',
                args=[str(h.repo_root)],
            ))
            for k32, v32 in cli_d32.items():
                assert "Forbidden" in v32, f"DEFECT-P2-32: direct PHP call {k32} not blocked: {v32!r}"

            # 9) DEFECT-P2-12 lock: public IP rate limiting on seller_link_booking.php ([200, 429, 429, 429])
            slb_rl_codes = []
            for idx_rl in range(4):
                r_rl = c.post_json(
                    "/handlers/seller_link_booking.php",
                    {
                        "csrf_token": csrf,
                        "seller": "website",
                        "lang": "en",
                        "guest_name": f"RateLimitSLB_{idx_rl}_{uid}",
                        "phone": "+491705556688",
                        "trip_code": "owd",
                        "trip_date": future_iso_date(16),
                        "adults": 1,
                        "allow_duplicate": 1,
                    },
                    headers={"Origin": h.base_url, "X-CSRF-Token": csrf, "X-Real-IP": "203.0.113.250"},
                )
                slb_rl_codes.append(r_rl.status)
            assert slb_rl_codes == [200, 429, 429, 429], (
                f"DEFECT-P2-12: expected seller_link_booking public IP throttle [200, 429, 429, 429], got {slb_rl_codes!r}"
            )

            if h.erp_db_file.is_file():
                conn = sqlite3.connect(str(h.erp_db_file), timeout=4.0)
                try:
                    rf_leaks = conn.execute(
                        "SELECT voucher_no FROM reservations_fact WHERE divers_names LIKE ? OR divers_names LIKE ?",
                        (f"%{hp_marker}%", f"%{self_marker}%"),
                    ).fetchall()
                    assert not rf_leaks, f"Rejected/honeypot SLB rows leaked into reservations_fact: {rf_leaks!r}"
                    crm_leaks = conn.execute(
                        "SELECT event_id FROM website_leads_crm WHERE guest_name IN (?, ?)",
                        (hp_marker, self_marker),
                    ).fetchall()
                    assert not crm_leaks, f"Rejected/honeypot SLB rows leaked into website_leads_crm: {crm_leaks!r}"
                    th_leaks = conn.execute(
                        "SELECT thread_key FROM omnichannel_crm_threads WHERE thread_key LIKE '%1033991525%' OR thread_key LIKE '%114567886%'"
                    ).fetchall()
                    assert not th_leaks, f"Company self-phone thread polluted omnichannel_crm_threads: {th_leaks!r}"
                finally:
                    conn.close()
        finally:
            h.write_secrets()


def test_f12_t2_11(h: E2EHarness) -> None:
    # 1) /handlers/lara_email_cron.php health & token/offline guards
    c = h.new_client()
    r_health = c.get("/handlers/lara_email_cron.php", follow_redirects=False)
    assert r_health.status == 200
    assert "sc_sid" not in r_health.header("set-cookie").lower() and c.cookie_value("sc_sid") is None
    jh = r_health.json()
    assert (
        jh.get("ok") is True
        and jh.get("reservation_email") == "info@seacollegediveclub.com"
        and jh.get("lara_whatsapp") == "+201033991525"
        and jh.get("stage_mode") == "lara_only"
        and jh.get("email_autoreply") is False
    ), f"Unexpected lara_email_cron.php health payload: {jh!r}"

    r_bad_tok = c.get("/handlers/lara_email_cron.php?token=wrong_token", follow_redirects=False)
    assert r_bad_tok.status == 403 and r_bad_tok.json().get("ok") is False

    r_off = c.get("/handlers/lara_email_cron.php?token=sc_lara_inbox_2026", follow_redirects=False)
    assert r_off.status == 200 and r_off.json() == {"ok": True, "email_autoreply": False}

    # 2) Batched PHP CLI: 14 lara_email_precheck_skip() cases, quoted self-phone filter & branded HTML XSS/RTL/floor/lara_only
    h.seed_review_caches(review_count=10, rating=4.9)
    php_email_probe = (
        'require $argv[1] . "/includes/bootstrap.php"; '
        'require_once $argv[1] . "/includes/lara_email_concierge.php"; '
        '$mk = static fn(string $from, string $subj = "Diving inquiry", string $body = "Hello", array $hdrs = [], string $orig = ""): array => [ '
        '  "headers" => $hdrs, "from_name" => "Sender", "from_email" => $from, '
        '  "orig_from" => $orig !== "" ? $orig : $from, "subject" => $subj, "body" => $body '
        ']; '
        '$skipCases = [ '
        '  "c01_invalid" => lara_email_precheck_skip($mk("not-an-email")), '
        '  "c02_self_res" => lara_email_precheck_skip($mk("reservation@seacollegediveclub.com")), '
        '  "c03_self_info" => lara_email_precheck_skip($mk("info@seacollegediveclub.com")), '
        '  "c04_spoof_replyto" => lara_email_precheck_skip($mk("guest@gmail.com", "Re: Booking", "Hi", [], "lara@seacollegediveclub.com")), '
        '  "c05_owner_gmail" => lara_email_precheck_skip($mk(OWNER_COPY_EMAIL)), '
        '  "c06_mailer_daemon" => lara_email_precheck_skip($mk("MAILER-DAEMON@mail.example.com")), '
        '  "c07_noreply" => lara_email_precheck_skip($mk("no-reply@booking-notify.org")), '
        '  "c08_platform_dom" => lara_email_precheck_skip($mk("updates@facebookmail.com")), '
        '  "c09_lara_hdr" => lara_email_precheck_skip($mk("diver@example.com", "Hi", "Hi", ["x-lara-email-concierge" => "1"])), '
        '  "c10_autosub" => lara_email_precheck_skip($mk("diver@example.com", "Out of office", "Away", ["auto-submitted" => "auto-replied"])), '
        '  "c11_prec_bulk" => lara_email_precheck_skip($mk("promo@divegear.example", "Sale", "Deals", ["precedence" => "bulk"])), '
        '  "c12_list_unsub" => lara_email_precheck_skip($mk("news@travel.example", "Digest", "News", ["list-unsubscribe" => "<mailto:u@travel.example>"])), '
        '  "c13_job_cv" => lara_email_precheck_skip($mk("applicant@example.com", "Job Application: Divemaster CV", "Attached CV")), '
        '  "c14_b2b_seo" => lara_email_precheck_skip($mk("agency@growth.example", "Quick question", "We offer SEO and backlinks for dive clubs")), '
        '  "c15_genuine" => lara_email_precheck_skip($mk("marco.rossi@example.it", "Diving in January 2027", "Hello Lara, we want to book PADI Open Water for 2 adults.")), '
        ']; '
        '$rawOnlySelf = "From: Giulia <giulia@example.it>\r\nSubject: Re: PADI Open Water\r\nDate: Tue, 22 Dec 2026 10:00:00 +0000\r\n\r\n" '
        '  . "Thank you! Is +20 10 3399 1525 or +201114567886 or +201001106266 your WhatsApp?\r\n\r\n" '
        '  . "--\r\nLara — Head of Customer Care\r\nWhatsApp: +20 10 3399 1525"; '
        '$exNoGuestPh = lara_extract_email_lead_fields(lara_parse_rfc822_message($rawOnlySelf)); '
        '$exDottedSelf = lara_extract_email_lead_fields(lara_parse_rfc822_message( '
        '  "From: Claire <c@example.fr>\r\nSubject: OWD\r\n\r\nBonjour, votre WhatsApp: +20 (10) 3399.1525 / +20 (0) 10 3399.1525 est actif?" '
        ')); '
        '$exEnDashSelf = lara_extract_email_lead_fields(lara_parse_rfc822_message( '
        '  "From: Hans <h@example.de>\r\nSubject: OWD\r\n\r\nHallo, WhatsApp: +20 (10) 3399\u20131525 — Tel: 0020 10 3399/1525 — was kostet OWD?" '
        ')); '
        '$exClubBeforeGuest = lara_extract_email_lead_fields(lara_parse_rfc822_message( '
        '  "From: Lukas Meyer <lukas@example.de>\r\nSubject: Jan 2027\r\n\r\nI saw your WhatsApp +20 10 3399 1525 on seacollegediveclub.com. My personal mobile / WhatsApp is +49 170 987 6543." '
        ')); '
        '$exNlBleedClub = lara_extract_email_lead_fields(lara_parse_rfc822_message( '
        '  "From: Alice <alice@example.de>\r\nSubject: OWD\r\n\r\nI tried WhatsApp: +20 10 3399 1525\n2 adults arriving Jan" '
        ')); '
        '$exSpaceBleedClub = lara_extract_email_lead_fields(lara_parse_rfc822_message( '
        '  "From: Bob <bob@example.fr>\r\nSubject: OWD\r\n\r\nTried +20 10 3399 1525 2 divers next week" '
        ')); '
        '$exDateBleedClub = lara_extract_email_lead_fields(lara_parse_rfc822_message( '
        '  "From: Eve <eve@example.com>\r\nSubject: OWD\r\n\r\nSaw +20 10 3399 1525\n10 January for OWD" '
        ')); '
        '$exGuestNlBleed = lara_extract_email_lead_fields(lara_parse_rfc822_message( '
        '  "From: Max <max@example.de>\r\nSubject: OWD\r\n\r\nMy phone: +49 170 123 4567\n2 divers arriving" '
        ')); '
        '$exGuestSpaced = lara_extract_email_lead_fields(lara_parse_rfc822_message( '
        '  "From: Klaus <klaus@example.de>\r\nSubject: OWD\r\n\r\nWhatsApp: +49 170 123 45 67" '
        ')); '
        '$exDeQuote = lara_extract_email_lead_fields(lara_parse_rfc822_message( '
        '  "From: Anna <anna@example.de>\r\nSubject: Re: OWD\r\n\r\nDanke!\nAm 22.12.2026 um 10:00 schrieb Lara <reservation@seacollegediveclub.com>:\nTel: +49 170 000 1111" '
        ')); '
        '$exItQuote = lara_extract_email_lead_fields(lara_parse_rfc822_message( '
        '  "From: Luca <luca@example.it>\r\nSubject: Re: OWD\r\n\r\nGrazie!\nIl giorno mar 22 dic 2026 alle 10:00 Lara ha scritto:\nCell: +39 340 000 2222" '
        ')); '
        '$exFrQuote = lara_extract_email_lead_fields(lara_parse_rfc822_message( '
        '  "From: Marc <marc@example.fr>\r\nSubject: Re: OWD\r\n\r\nMerci!\nLe 22 dec. 2026, Lara a écrit :\nTel: +33 6 11 22 33 44" '
        ')); '
        '$exRuQuote = lara_extract_email_lead_fields(lara_parse_rfc822_message( '
        '  "From: Oleg <oleg@example.ru>\r\nSubject: Re: OWD\r\n\r\nСпасибо!\n22 дек. 2026 г. Lara написал(а):\nTel: +7 900 111 22 33" '
        ')); '
        '$exEnDashLara = lara_extract_email_lead_fields(lara_parse_rfc822_message( '
        '  "From: Sara <sara@example.com>\r\nSubject: Re: OWD\r\n\r\nGreat!\n--\nLara \u2013 Head of Customer Care\n+44 7700 900888" '
        ')); '
        '$exHotel1 = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: A <a@example.com>\r\nSubject: Q\r\n\r\nOur hotel 12345678 is in Naama Bay")); '
        '$exHotel2 = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: B <b@example.com>\r\nSubject: Q\r\n\r\nBooking hotel: 987654321")); '
        '$exTelOk = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: C <c@example.com>\r\nSubject: Q\r\n\r\nTel: +49 170 123 4567")); '
        '$exURooms = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: D <d@example.de>\r\nSubject: Q\r\n\r\nMy phone +49 170 123 4567 2 rooms booked")); '
        '$exUPersone = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: E <e@example.it>\r\nSubject: Q\r\n\r\nMy phone +39 340 123 4567 2 persone")); '
        '$exUPersonen = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: F <f@example.de>\r\nSubject: Q\r\n\r\nMy phone +49 170 123 4567 2 Personen")); '
        '$exUPersonnes = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: G <g@example.fr>\r\nSubject: Q\r\n\r\nMy phone +33 6 12 34 56 78 2 personnes")); '
        '$exUOsob = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: H <h@example.pl>\r\nSubject: Q\r\n\r\nMy phone +48 501 234 567 2 osób")); '
        '$exUZh = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: I <i@example.cn>\r\nSubject: Q\r\n\r\nMy phone +86 138 0013 8000 2 人")); '
        '$exUGennaio = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: J <j@example.it>\r\nSubject: Q\r\n\r\nMy phone +39 340 123 4567 10 gennaio")); '
        '$exU2027 = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: K <k@example.de>\r\nSubject: Q\r\n\r\nMy phone +49 170 123 4567 2027 trip")); '
        '$exWrapOn = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: L <l@example.com>\r\nSubject: Re: OWD\r\n\r\nHi\nOn Tue, 22 Dec 2026 at 10:00, Lara <reservation@seacollegediveclub.com>\nwrote:\n+49 170 000 1111")); '
        '$exWrapDe = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: M <m@example.de>\r\nSubject: Re: OWD\r\n\r\nHi\nAm 22.12.2026 um 10:00 schrieb Lara\n<reservation@seacollegediveclub.com>:\n+49 170 000 2222")); '
        '$exPlQ = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: N <n@example.pl>\r\nSubject: Re: OWD\r\n\r\nDzięki!\nW dniu 22 gru 2026 Lara napisał(a):\n+48 501 000 111")); '
        '$exLaraRes = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: O <o@example.com>\r\nSubject: Re: OWD\r\n\r\nGreat!\nLara \u2013 Reservations Team\n+49 170 000 8888")); '
        '$exOutlookQ = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: P <p@example.com>\r\nSubject: Re: OWD\r\n\r\nThanks\n-----Original Message-----\nFrom: Lara\n+49 170 000 7777")); '
        '$exDeProse = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: Q <q@example.de>\r\nSubject: OWD\r\n\r\nHallo\nAm Montag schrieb ich: mein Handy +49 170 123 4567")); '
        '$exGreetDash = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: G1 <g1@ex.com>\r\nSubject: Q\r\n\r\nHi Lara - Reservations team, my phone is +49 170 123 4567")); '
        '$exGreetEndash = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: G2 <g2@ex.com>\r\nSubject: Q\r\n\r\nDear Lara \u2013 Sea College, please call +49 170 123 4567")); '
        '$exEnProse = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: E1 <e1@ex.com>\r\nSubject: Q\r\n\r\nHello\nOn Monday I wrote: my phone is +49 170 123 4567")); '
        '$exDeProse1 = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: D1 <d1@ex.de>\r\nSubject: Q\r\n\r\nHallo\nAm 1. Tag schrieb ich: mein Handy +49 170 123 4567")); '
        '$exDeProseDt = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: D2 <d2@ex.de>\r\nSubject: Q\r\n\r\nHallo\nAm 22.12.2026 schrieb ich: mein Handy +49 170 123 4567")); '
        '$exPlProse = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: P1 <p1@ex.pl>\r\nSubject: Q\r\n\r\nCześć\nMój kolega napisał: mój numer +48 501 234 567")); '
        '$exRuProse = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: R1 <r1@ex.ru>\r\nSubject: Q\r\n\r\nПривет\nМой друг написал: мой номер +7 916 123 4567")); '
        '$exRuProseYr = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: R2 <r2@ex.ru>\r\nSubject: Q\r\n\r\nПривет\nМой друг написал: мой номер +7 916 123 4567 в 2027")); '
        '$exFrWrapA = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: A9 <a9@ex.com>\r\nSubject: Re: Q\r\n\r\nBonjour\nLe 22 déc. 2026 à 10:00, Lara\n<reservation@seacollegediveclub.com> a écrit :\n+33 6 00 00 11 11")); '
        '$exFrWrapB = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: A11 <a11@ex.com>\r\nSubject: Re: Q\r\n\r\nBonjour\nLe 22 déc. 2026 à 10:00, Lara\n<reservation@seacollegediveclub.com> a écrit :\n+33 6 00 00 11 11")); '
        '$exItWrap = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: I1 <i1@ex.it>\r\nSubject: Re: Q\r\n\r\nCiao\nIl giorno mar 22 dic 2026 alle 10:00, Lara\n<reservation@seacollegediveclub.com> ha scritto:\n+39 340 000 1111")); '
        '$exEnWrap3 = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: E3 <e3@ex.com>\r\nSubject: Re: Q\r\n\r\nHi\nOn Tue, 22 Dec 2026 at 10:00,\nLara\n<reservation@seacollegediveclub.com>\nwrote:\n+49 170 000 1112")); '
        '$exDeOutlook = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: DO <do@ex.de>\r\nSubject: Re: Q\r\n\r\nDanke\n-----Ursprüngliche Nachricht-----\nVon: Lara\n+49 170 000 7779")); '
        '$exLine1Outlook = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: L1 <l1@ex.com>\r\nSubject: Re: Q\r\n\r\n-----Original Message-----\nFrom: Lara\n+49 170 000 7778")); '
        '$exPlReal = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: PR <pr@ex.pl>\r\nSubject: Re: Q\r\n\r\nDzięki!\nW dniu 22.12.2026 Lara napisał(a):\n+48 501 000 111")); '
        '$exPlRealEm = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: PE <pe@ex.pl>\r\nSubject: Re: Q\r\n\r\nDzięki!\n22.12.2026, Lara <reservation@seacollegediveclub.com> napisał(a):\n+48 501 000 112")); '
        '$exRuRealWd = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: RW <rw@ex.ru>\r\nSubject: Re: Q\r\n\r\nСпасибо!\nпн, 22 дек. 2026 г., Lara написал(а):\n+7 900 111 22 34")); '
        '$exYrSlash = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: Y1 <y1@ex.com>\r\nSubject: Q\r\n\r\n+49 170 123 4567 2027/01")); '
        '$exYrDash = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: Y2 <y2@ex.com>\r\nSubject: Q\r\n\r\n+49 170 123 4567 2027-01")); '
        '$exYrZh = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: Y3 <y3@ex.com>\r\nSubject: Q\r\n\r\n+49 170 123 4567 2027年")); '
        '$exYrParen = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: Y4 <y4@ex.com>\r\nSubject: Q\r\n\r\n(+49 170 123 4567 2027)")); '
        '$exYrColon = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: Y5 <y5@ex.com>\r\nSubject: Q\r\n\r\n+49 170 123 4567 2027: diving")); '
        '$exYrDot = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: Y6 <y6@ex.com>\r\nSubject: Q\r\n\r\n+49 170 123 4567 2027.01")); '
        '$exEnMulti1 = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: M1 <m1@ex.com>\r\nSubject: Q\r\n\r\nOn 22 Dec 2026 we will arrive at Sharm hotel.\nMy phone is +49 170 123 4567\nMy wife wrote: we need 2 tanks.")); '
        '$exEnMulti2 = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: M2 <m2@ex.com>\r\nSubject: Q\r\n\r\nOn 22 Dec 2026 I fly in, call +49 170 123 4567\nMy friend wrote: bring sunscreen.")); '
        '$exFrMulti = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: M3 <m3@ex.fr>\r\nSubject: Q\r\n\r\nLe 22/12/2026 nous arrivons.\nMon tel est +33 6 12 34 56 78\nMon agent a écrit : ok")); '
        '$exItMulti = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: M4 <m4@ex.it>\r\nSubject: Q\r\n\r\nIl giorno 22 dic arriviamo.\nIl mio numero è +39 340 123 4567\nMio marito ha scritto: ok")); '
        '$exDeMulti = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: M5 <m5@ex.de>\r\nSubject: Q\r\n\r\nHallo\nAm 22.12.2026 schrieb mein Freund: mein Handy +49 170 123 4567")); '
        '$exLaraGreetMid = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: M6 <m6@ex.com>\r\nSubject: Q\r\n\r\nHello\nLara - Reservations team, my phone is +49 170 123 4567")); '
        '$exP22EnMl1 = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: Q1 <q1@ex.com>\r\nSubject: Q\r\n\r\nOn 22 Dec 2026 we land at 14:30\nMy phone is +49 170 123 4567\nBob wrote: great!")); '
        '$exP22FrMl = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: Q2 <q2@ex.fr>\r\nSubject: Q\r\n\r\nLe 22/12/2026 nous arrivons à 14:30\nMon tel +33 6 12 34 56 78\nJean a écrit : ok")); '
        '$exP22ItMl = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: Q3 <q3@ex.it>\r\nSubject: Q\r\n\r\nIl giorno 22 dic arriviamo alle 14:30\nTel +39 340 123 4567\nMarco ha scritto: ok")); '
        '$exP22EnMl2 = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: Q4 <q4@ex.com>\r\nSubject: Q\r\n\r\nOn 22 Dec 2026, at 14:30\nCall +49 170 123 4567\nLara wrote: ok")); '
        '$exP22EnMl3 = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: Q5 <q5@ex.com>\r\nSubject: Q\r\n\r\nOn 22 Dec 2026 at 14:30 my friend said\nPhone +49 170 123 4567\nwrote: ok")); '
        '$exP22EnMl4 = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: Q6 <q6@ex.com>\r\nSubject: Q\r\n\r\nOn 22 Dec 2026\nmy friend <f@ex.com> wrote: call +49 170 123 4567")); '
        '$exP22EnSl = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: Q7 <q7@ex.com>\r\nSubject: Q\r\n\r\nOn 22 Dec 2026, John\x27s wife wrote: call me on +49 170 123 4567")); '
        '$exP22DeSl = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: Q8 <q8@ex.de>\r\nSubject: Q\r\n\r\nHallo\nAm 22.12.2026 schrieb Max: mein Handy +49 170 123 4567")); '
        '$exP22PlSl = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: Q9 <q9@ex.pl>\r\nSubject: Q\r\n\r\nW dniu 22.12.2026 moj kolega napisał: zadzwoń +48 600 123 456")); '
        '$exP22RuSl = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: Q10 <q10@ex.ru>\r\nSubject: Q\r\n\r\n22 дек. 2026 г. мой друг написал: звоните +7 900 123 4567")); '
        '$exP22LaraBang = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: Q11 <q11@ex.com>\r\nSubject: Q\r\n\r\nHello\nLara - Reservations team! Call me at +49 170 123 4567")); '
        '$exP22DeQDas = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: Q12 <q12@ex.de>\r\nSubject: Re: Q\r\n\r\nThanks!\nAm 22.12.2026 schrieb Das Sea College Team <reservation@seacollegediveclub.com>:\nCall +49 170 999 8888")); '
        '$exP22DeQDer = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: Q13 <q13@ex.de>\r\nSubject: Re: Q\r\n\r\nThanks!\nAm 22.12.2026 um 10:00 schrieb der Taucher <diver@example.com>:\nCall +49 170 999 8888")); '
        '$exP22LaraQmark = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: Q14 <q14@ex.com>\r\nSubject: Q\r\n\r\nHello\nLara - Reservations team? Call me at +49 170 123 4567")); '
        '$exP22LaraDot = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: Q15 <q15@ex.com>\r\nSubject: Q\r\n\r\nHello\nLara - Reservations team. Call me at +49 170 123 4567")); '
        '$exP25DeUnser = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: P25a <p25a@ex.de>\r\nSubject: Re: Q\r\n\r\nThanks!\nAm 22.12.2026 schrieb unser Team <reservation@seacollegediveclub.com>:\nCall +49 170 999 8888")); '
        '$exP25DeMein = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: P25b <p25b@ex.de>\r\nSubject: Re: Q\r\n\r\nThanks!\nAm 22.12.2026 schrieb mein Kollege <k@example.com>:\nCall +49 170 999 8888")); '
        '$exP25DeEine = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: P25c <p25c@ex.de>\r\nSubject: Re: Q\r\n\r\nThanks!\nAm 22.12.2026 schrieb Eine Taucherin <d@example.com>:\nCall +49 170 999 8888")); '
        '$exP25DeWrapSch = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: P25d <p25d@ex.de>\r\nSubject: Re: Q\r\n\r\nThanks!\nAm 22.12.2026 um 10:00 schrieb\nDas Sea College Team <reservation@seacollegediveclub.com>:\nCall +49 170 999 8888")); '
        '$exP25LaraDept = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: P25e <p25e@ex.com>\r\nSubject: Re: Q\r\n\r\nThanks!\nLara \u2014 Reservations Dept.\nCall +49 170 999 8888")); '
        '$exP25LaraDom = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: P25f <p25f@ex.com>\r\nSubject: Re: Q\r\n\r\nThanks!\nLara \u2014 Sea College Dive Club | seacollegediveclub.com\nCall +49 170 999 8888")); '
        '$exP25WrapPhNm = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: P25g <p25g@ex.com>\r\nSubject: Re: Q\r\n\r\nThanks!\nOn Tue, 22 Dec 2026 at 10:00\nLara (+20 10 3399 1525) <reservation@seacollegediveclub.com>\nwrote:\nCall +49 170 999 8888")); '
        '$exP25EnMlEol = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: P25h <p25h@ex.com>\r\nSubject: Q\r\n\r\nOn 22 Dec 2026 we land at 14:30\nMy phone is +49 170 123 4567\nBob wrote:\nSee you soon!")); '
        '$exP25FrMlEol = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: P25i <p25i@ex.fr>\r\nSubject: Q\r\n\r\nLe 22/12/2026 nous arrivons à 14:30\nMon tel +33 6 12 34 56 78\nJean a écrit :\nA bientot!")); '
        '$exP25ItMlEol = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: P25j <p25j@ex.it>\r\nSubject: Q\r\n\r\nIl giorno 22 dic arriviamo alle 14:30\nTel +39 340 123 4567\nMarco ha scritto:\nA presto!")); '
        '$exP25DeWrapProse = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: P25k <p25k@ex.de>\r\nSubject: Q\r\n\r\nHallo\nAm 22.12.2026 schrieb\nich dir: mein Handy +49 170 123 4567")); '
        '$exP29DeWrapBefore = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: P29a <p29a@ex.de>\r\nSubject: Re: Q\r\n\r\nThanks!\nAm 22.12.2026\nschrieb unser Team <reservation@seacollegediveclub.com>:\nCall +49 170 999 8888")); '
        '$exP29DeWrapBefProse = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: P29b <p29b@ex.de>\r\nSubject: Q\r\n\r\nAm 22.12.2026\nschrieb ich dir:\nCall +49 170 123 4567")); '
        '$exP29LaraDeptPipe = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: P29c <p29c@ex.com>\r\nSubject: Re: Q\r\n\r\nThanks!\nLara \u2014 Reservations Dept. | seacollegediveclub.com\nCall +49 170 999 8888")); '
        '$exP29LaraInfoEm = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: P29d <p29d@ex.com>\r\nSubject: Re: Q\r\n\r\nThanks!\nLara \u2014 info@seacollegediveclub.com\nCall +49 170 999 8888")); '
        '$exP29LaraResEm = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: P29e <p29e@ex.com>\r\nSubject: Re: Q\r\n\r\nThanks!\nLara \u2014 reservation@seacollegediveclub.com\nCall +49 170 999 8888")); '
        '$exP29LaraDiverLong = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: P29f <p29f@ex.com>\r\nSubject: Re: Q\r\n\r\nThanks!\nLara \u2014 Diver Concierge (reservations@seacollegediveclub.com)\nCall +49 170 999 8888")); '
        '$exP29EnWrapL2L3 = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: P29g <p29g@ex.com>\r\nSubject: Re: Q\r\n\r\nThanks!\nOn Tue, Dec 22, 2026 at 10:00 AM\nSea College +49 170 111 2222\n<reservation@seacollegediveclub.com> wrote:\nCall +49 170 999 8888")); '
        '$exP32PipePh = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: P32a <p32a@ex.com>\r\nSubject: Re: Q\r\n\r\nThanks!\nLara \u2014 info@seacollegediveclub.com | WhatsApp +49 170 555 0000\nCall +49 170 999 8888")); '
        '$exP32LongTail = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: P32b <p32b@ex.com>\r\nSubject: Re: Q\r\n\r\nThanks!\nLara \u2014 info@seacollegediveclub.com Sharm El Sheikh Red Sea Egypt Diving Center\nCall +49 170 999 8888")); '
        '$exP32Parens = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: P32c <p32c@ex.com>\r\nSubject: Re: Q\r\n\r\nThanks!\nLara \u2014 (reservations@seacollegediveclub.com)\nCall +49 170 999 8888")); '
        '$exP32DotEnd = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: P32d <p32d@ex.com>\r\nSubject: Re: Q\r\n\r\nThanks!\nLara \u2014 info@seacollegediveclub.com.\nCall +49 170 999 8888")); '
        '$exP32Concierge = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: P32e <p32e@ex.com>\r\nSubject: Re: Q\r\n\r\nThanks!\nLara \u2014 Concierge Desk\nCall +49 170 999 8888")); '
        '$exP32Head89 = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: P32f <p32f@ex.com>\r\nSubject: Re: Q\r\n\r\nThanks!\nLara \u2014 Sea College Dive Club Sharm El Sheikh PADI 5 Star Resort Reservations Customer Care Team\nCall +49 170 999 8888")); '
        '$exP32EnBare = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: P32g <p32g@ex.com>\r\nSubject: Re: Q\r\n\r\nThanks!\nOn Tue, Dec 22, 2026 at 10:00 AM\nSea College +49 170 111 2222\nreservation@seacollegediveclub.com wrote:\nCall +49 170 999 8888")); '
        '$exP32ItBare = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: P32h <p32h@ex.it>\r\nSubject: Re: Q\r\n\r\nGrazie!\nIl giorno mar 22 dic 2026 alle 10:00\nSea College +39 333 999 8888\nreservation@seacollegediveclub.com ha scritto:\nChiama +39 340 111 2222")); '
        '$exP32DeBare = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: P32i <p32i@ex.de>\r\nSubject: Re: Q\r\n\r\nDanke!\nAm 22.12.2026 um 10:00\nSea College +49 170 111 2222\nschrieb (info@seacollegediveclub.com):\nCall +49 170 999 8888")); '
        '$exP32DeNoAng = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: P32j <p32j@ex.de>\r\nSubject: Re: Q\r\n\r\nDanke!\nAm 22.12.2026 schrieb unser Team (info@seacollegediveclub.com):\nCall +49 170 999 8888")); '
        '$exP32DotNlProse = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: P32k <p32k@ex.com>\r\nSubject: Q\r\n\r\nHello\nLara - Reservations team.\nPlease call +49 170 222 3333")); '
        '$exP32EmSentProse = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: P32l <p32l@ex.com>\r\nSubject: Q\r\n\r\nHello\nLara - info@seacollegediveclub.com. Please call +49 170 222 3334")); '
        '$exP32GrtBang = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: P32m <p32m@ex.com>\r\nSubject: Q\r\n\r\nHi Lara - Concierge! Call +49 170 222 3335")); '
        '$exP32GrtComma = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: P32n <p32n@ex.com>\r\nSubject: Q\r\n\r\nHi Lara - Concierge, call +49 170 222 3336")); '
        '$exP32GrtQ = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: P32o <p32o@ex.com>\r\nSubject: Q\r\n\r\nHi Lara - Concierge? Call +49 170 222 3337")); '
        '$exP32GrtDot = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: P32p <p32p@ex.com>\r\nSubject: Q\r\n\r\nHi Lara - Concierge. Call +49 170 222 3338")); '
        '$exP32DeEmProse = lara_extract_email_lead_fields(lara_parse_rfc822_message("From: P32q <p32q@ex.de>\r\nSubject: Q\r\n\r\nAm 22.12.2026 schrieb ich an info@seacollegediveclub.com: +49 170 222 3339")); '
        '$rawWithGuest = "From: Marco Rossi <marco@example.it>\r\nSubject: PADI Open Water Jan 2027\r\nDate: Tue, 22 Dec 2026 10:00:00 +0000\r\n\r\n" '
        '  . "Hello! We are 4 guests staying at Rixos Premium Seagate on 2027-01-18, certified PADI Open Water.\r\n" '
        '  . "My WhatsApp: +39 340 123 4567\r\n> Quoted club phone +20 10 3399 1525 / +201114567886"; '
        '$exWithGuest = lara_extract_email_lead_fields(lara_parse_rfc822_message($rawWithGuest)); '
        '$md = "### مرحباً <script>alert(1)</script>\n- [Check-In](https://seacollegediveclub.com/ar/check-in)\n- Bare link: https://seacollegediveclub.com/ar/new-year-2027"; '
        '$htmlAr = lara_render_branded_email_html($md, "ar"); '
        'echo json_encode([ '
        '  "skips" => $skipCases, "ex_empty" => $exNoGuestPh, '
        '  "ex_dotted_self" => $exDottedSelf, "ex_endash_self" => $exEnDashSelf, "ex_club_before_guest" => $exClubBeforeGuest, '
        '  "ex_nl_bleed" => $exNlBleedClub, "ex_sp_bleed" => $exSpaceBleedClub, "ex_dt_bleed" => $exDateBleedClub, '
        '  "ex_guest_nl" => $exGuestNlBleed, "ex_guest_spaced" => $exGuestSpaced, '
        '  "ex_de_q" => $exDeQuote, "ex_it_q" => $exItQuote, "ex_fr_q" => $exFrQuote, "ex_ru_q" => $exRuQuote, "ex_endash_lara" => $exEnDashLara, '
        '  "ex_hotel_1" => $exHotel1, "ex_hotel_2" => $exHotel2, "ex_tel_ok" => $exTelOk, '
        '  "ex_u_rooms" => $exURooms, "ex_u_persone" => $exUPersone, "ex_u_personen" => $exUPersonen, '
        '  "ex_u_personnes" => $exUPersonnes, "ex_u_osob" => $exUOsob, "ex_u_zh" => $exUZh, '
        '  "ex_u_gennaio" => $exUGennaio, "ex_u_2027" => $exU2027, '
        '  "ex_wrap_on" => $exWrapOn, "ex_wrap_de" => $exWrapDe, "ex_pl_q" => $exPlQ, '
        '  "ex_lara_res" => $exLaraRes, "ex_outlook_q" => $exOutlookQ, "ex_de_prose" => $exDeProse, '
        '  "ex_greet_dash" => $exGreetDash, "ex_greet_endash" => $exGreetEndash, '
        '  "ex_en_prose" => $exEnProse, "ex_de_prose_1" => $exDeProse1, "ex_de_prose_dt" => $exDeProseDt, '
        '  "ex_pl_prose" => $exPlProse, "ex_ru_prose" => $exRuProse, "ex_ru_prose_yr" => $exRuProseYr, '
        '  "ex_fr_wrap_a" => $exFrWrapA, "ex_fr_wrap_b" => $exFrWrapB, "ex_it_wrap" => $exItWrap, '
        '  "ex_en_wrap3" => $exEnWrap3, "ex_de_outlook" => $exDeOutlook, "ex_line1_outlook" => $exLine1Outlook, '
        '  "ex_pl_real" => $exPlReal, "ex_pl_real_em" => $exPlRealEm, "ex_ru_real_wd" => $exRuRealWd, '
        '  "ex_yr_slash" => $exYrSlash, "ex_yr_dash" => $exYrDash, "ex_yr_zh" => $exYrZh, '
        '  "ex_yr_paren" => $exYrParen, "ex_yr_colon" => $exYrColon, "ex_yr_dot" => $exYrDot, '
        '  "ex_en_multi1" => $exEnMulti1, "ex_en_multi2" => $exEnMulti2, "ex_fr_multi" => $exFrMulti, '
        '  "ex_it_multi" => $exItMulti, "ex_de_multi" => $exDeMulti, "ex_lara_greet_mid" => $exLaraGreetMid, '
        '  "ex_p22_en_ml1" => $exP22EnMl1, "ex_p22_fr_ml" => $exP22FrMl, "ex_p22_it_ml" => $exP22ItMl, '
        '  "ex_p22_en_ml2" => $exP22EnMl2, "ex_p22_en_ml3" => $exP22EnMl3, "ex_p22_en_ml4" => $exP22EnMl4, '
        '  "ex_p22_en_sl" => $exP22EnSl, "ex_p22_de_sl" => $exP22DeSl, "ex_p22_pl_sl" => $exP22PlSl, '
        '  "ex_p22_ru_sl" => $exP22RuSl, "ex_p22_lara_bang" => $exP22LaraBang, '
        '  "ex_p22_de_q_das" => $exP22DeQDas, "ex_p22_de_q_der" => $exP22DeQDer, '
        '  "ex_p22_lara_qmark" => $exP22LaraQmark, "ex_p22_lara_dot" => $exP22LaraDot, '
        '  "ex_p25_de_unser" => $exP25DeUnser, "ex_p25_de_mein" => $exP25DeMein, "ex_p25_de_eine" => $exP25DeEine, '
        '  "ex_p25_de_wrap_sch" => $exP25DeWrapSch, "ex_p25_lara_dept" => $exP25LaraDept, "ex_p25_lara_dom" => $exP25LaraDom, '
        '  "ex_p25_wrap_ph_nm" => $exP25WrapPhNm, "ex_p25_en_ml_eol" => $exP25EnMlEol, '
        '  "ex_p25_fr_ml_eol" => $exP25FrMlEol, "ex_p25_it_ml_eol" => $exP25ItMlEol, "ex_p25_de_wrap_prose" => $exP25DeWrapProse, '
        '  "ex_p29_de_wrap_before" => $exP29DeWrapBefore, "ex_p29_de_wrap_bef_prose" => $exP29DeWrapBefProse, '
        '  "ex_p29_lara_dept_pipe" => $exP29LaraDeptPipe, "ex_p29_lara_info_em" => $exP29LaraInfoEm, '
        '  "ex_p29_lara_res_em" => $exP29LaraResEm, "ex_p29_lara_diver_long" => $exP29LaraDiverLong, '
        '  "ex_p29_en_wrap_l2_l3" => $exP29EnWrapL2L3, '
        '  "ex_p32_pipe_ph" => $exP32PipePh, "ex_p32_long_tail" => $exP32LongTail, "ex_p32_parens" => $exP32Parens, '
        '  "ex_p32_dot_end" => $exP32DotEnd, "ex_p32_concierge" => $exP32Concierge, "ex_p32_head_89" => $exP32Head89, '
        '  "ex_p32_en_bare" => $exP32EnBare, "ex_p32_it_bare" => $exP32ItBare, "ex_p32_de_bare" => $exP32DeBare, '
        '  "ex_p32_de_no_ang" => $exP32DeNoAng, "ex_p32_dot_nl_prose" => $exP32DotNlProse, '
        '  "ex_p32_em_sent_prose" => $exP32EmSentProse, "ex_p32_grt_bang" => $exP32GrtBang, '
        '  "ex_p32_grt_comma" => $exP32GrtComma, "ex_p32_grt_q" => $exP32GrtQ, "ex_p32_grt_dot" => $exP32GrtDot, '
        '  "ex_p32_de_em_prose" => $exP32DeEmProse, '
        '  "ex_guest" => $exWithGuest, "html_ar" => $htmlAr '
        '], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);'
    )
    probe = json.loads(
        _run_php_cli(h, php_email_probe, extra_env={"LARA_STAGE_MODE": "lara_only"}, args=[str(h.repo_root)])
    )
    expected_skips = {
        "c01_invalid": "invalid_sender_email",
        "c02_self_res": "self_domain_loop_guard",
        "c03_self_info": "self_domain_loop_guard",
        "c04_spoof_replyto": "self_domain_loop_guard",
        "c05_owner_gmail": "owner_gmail_guard",
        "c06_mailer_daemon": "automated_sender_address",
        "c07_noreply": "automated_sender_address",
        "c08_platform_dom": "platform_notification_domain",
        "c09_lara_hdr": "lara_own_header",
        "c10_autosub": "auto_submitted_header",
        "c11_prec_bulk": "bulk_or_newsletter_header",
        "c12_list_unsub": "bulk_or_newsletter_header",
        "c13_job_cv": "job_or_system_subject",
        "c14_b2b_seo": "b2b_sales_pitch",
        "c15_genuine": None,
    }
    assert probe["skips"] == expected_skips, f"Precheck skip mismatch: {probe['skips']!r}"
    assert probe["ex_empty"]["phone"] == "", f"Company self-phone leaked into email lead extractor: {probe['ex_empty']!r}"
    assert probe["ex_dotted_self"]["phone"] == "", (
        f"Dotted/+20(0) company self-phone truncated/leaked into email extractor: {probe['ex_dotted_self']!r}"
    )
    assert probe["ex_endash_self"]["phone"] == "", (
        f"En-dash/slashed company self-phone truncated/leaked into email extractor: {probe['ex_endash_self']!r}"
    )
    assert probe["ex_club_before_guest"]["phone"] == "491709876543", (
        f"Guest phone lost when club phone appeared earlier in email: {probe['ex_club_before_guest']!r}"
    )
    for k_empty in (
        "ex_nl_bleed", "ex_sp_bleed", "ex_dt_bleed", "ex_de_q", "ex_it_q", "ex_fr_q", "ex_ru_q", "ex_endash_lara",
        "ex_hotel_1", "ex_hotel_2", "ex_wrap_on", "ex_wrap_de", "ex_pl_q", "ex_lara_res", "ex_outlook_q",
        "ex_fr_wrap_a", "ex_fr_wrap_b", "ex_it_wrap", "ex_en_wrap3", "ex_de_outlook", "ex_line1_outlook",
        "ex_pl_real", "ex_pl_real_em", "ex_ru_real_wd", "ex_p22_de_q_das", "ex_p22_de_q_der",
        "ex_p25_de_unser", "ex_p25_de_mein", "ex_p25_de_eine", "ex_p25_de_wrap_sch",
        "ex_p25_lara_dept", "ex_p25_lara_dom", "ex_p25_wrap_ph_nm",
        "ex_p29_de_wrap_before", "ex_p29_lara_dept_pipe", "ex_p29_lara_info_em",
        "ex_p29_lara_res_em", "ex_p29_lara_diver_long", "ex_p29_en_wrap_l2_l3",
        "ex_p32_pipe_ph", "ex_p32_long_tail", "ex_p32_parens", "ex_p32_dot_end",
        "ex_p32_concierge", "ex_p32_head_89", "ex_p32_en_bare", "ex_p32_it_bare",
        "ex_p32_de_bare", "ex_p32_de_no_ang",
    ):
        assert probe[k_empty]["phone"] == "", (
            f"DEFECT-P2-05/09/10/15/22/25/29/32 email regression on {k_empty}: {probe[k_empty]!r}"
        )
    assert probe["ex_guest_nl"]["phone"] == "491701234567", (
        f"Guest phone corrupted by newline digit bleed: {probe['ex_guest_nl']!r}"
    )
    assert probe["ex_guest_spaced"]["phone"] == "491701234567", (
        f"Space-grouped guest phone truncated: {probe['ex_guest_spaced']!r}"
    )
    for k_exp, exp_ph in (
        ("ex_tel_ok", "491701234567"),
        ("ex_u_rooms", "491701234567"),
        ("ex_u_persone", "393401234567"),
        ("ex_u_personen", "491701234567"),
        ("ex_u_personnes", "33612345678"),
        ("ex_u_osob", "48501234567"),
        ("ex_u_zh", "8613800138000"),
        ("ex_u_gennaio", "393401234567"),
        ("ex_u_2027", "491701234567"),
        ("ex_de_prose", "491701234567"),
        ("ex_greet_dash", "491701234567"),
        ("ex_greet_endash", "491701234567"),
        ("ex_en_prose", "491701234567"),
        ("ex_de_prose_1", "491701234567"),
        ("ex_de_prose_dt", "491701234567"),
        ("ex_pl_prose", "48501234567"),
        ("ex_ru_prose", "79161234567"),
        ("ex_ru_prose_yr", "79161234567"),
        ("ex_yr_slash", "491701234567"),
        ("ex_yr_dash", "491701234567"),
        ("ex_yr_zh", "491701234567"),
        ("ex_yr_paren", "491701234567"),
        ("ex_yr_colon", "491701234567"),
        ("ex_yr_dot", "491701234567"),
        ("ex_en_multi1", "491701234567"),
        ("ex_en_multi2", "491701234567"),
        ("ex_fr_multi", "33612345678"),
        ("ex_it_multi", "393401234567"),
        ("ex_de_multi", "491701234567"),
        ("ex_lara_greet_mid", "491701234567"),
        ("ex_p22_en_ml1", "491701234567"),
        ("ex_p22_fr_ml", "33612345678"),
        ("ex_p22_it_ml", "393401234567"),
        ("ex_p22_en_ml2", "491701234567"),
        ("ex_p22_en_ml3", "491701234567"),
        ("ex_p22_en_ml4", "491701234567"),
        ("ex_p22_en_sl", "491701234567"),
        ("ex_p22_de_sl", "491701234567"),
        ("ex_p22_pl_sl", "48600123456"),
        ("ex_p22_ru_sl", "79001234567"),
        ("ex_p22_lara_bang", "491701234567"),
        ("ex_p22_lara_qmark", "491701234567"),
        ("ex_p22_lara_dot", "491701234567"),
        ("ex_p25_en_ml_eol", "491701234567"),
        ("ex_p25_fr_ml_eol", "33612345678"),
        ("ex_p25_it_ml_eol", "393401234567"),
        ("ex_p25_de_wrap_prose", "491701234567"),
        ("ex_p29_de_wrap_bef_prose", "491701234567"),
        ("ex_p32_dot_nl_prose", "491702223333"),
        ("ex_p32_em_sent_prose", "491702223334"),
        ("ex_p32_grt_bang", "491702223335"),
        ("ex_p32_grt_comma", "491702223336"),
        ("ex_p32_grt_q", "491702223337"),
        ("ex_p32_grt_dot", "491702223338"),
        ("ex_p32_de_em_prose", "491702223339"),
    ):
        assert probe[k_exp]["phone"] == exp_ph, (
            f"DEFECT-P2-09/10/15/19/22/25/29 email assertion failed on {k_exp}: expected {exp_ph!r}, got {probe[k_exp]!r}"
        )
    ex_g = probe["ex_guest"]
    assert (
        ex_g["phone"] == "393401234567"
        and ex_g["people"] == 4
        and ex_g["hotel"] == "Rixos Premium Seagate"
        and ex_g["date"] == "2027-01-18"
        and ex_g["level"] == "owd"
    ), f"Unexpected extracted guest email fields: {ex_g!r}"

    html_ar = probe["html_ar"]
    assert "<script>" not in html_ar and "&lt;script&gt;alert(1)&lt;/script&gt;" in html_ar
    assert "3,270+ Reviews" in html_ar, f"3,270+ review floor missing in branded email HTML: {html_ar[:400]}"
    assert 'dir="rtl"' in html_ar and "text-align:right" in html_ar
    assert '<a href="https://seacollegediveclub.com/ar/check-in"' in html_ar
    assert '<a href="<a ' not in html_ar and 'href="https://seacollegediveclub.com/ar/new-year-2027"' in html_ar
    _assert_no_sayed_markers(html_ar, "lara_render_branded_email_html(ar, lara_only)")


def test_f12_t2_12(h: E2EHarness) -> None:
    # 1) Default E2EHarness GET /webhooks/meta-inbox must report token_present: False & whatsapp_autoreply: False
    r_wh = h.new_client().get("/webhooks/meta-inbox")
    assert r_wh.status == 200
    wh_data = r_wh.json()
    assert wh_data.get("token_present") is False, (
        f"Host META_ACCESS_TOKEN leaked into hermetic E2EHarness: {wh_data!r}"
    )
    assert wh_data.get("whatsapp_autoreply") is False

    # 2) 23 adversarial non-hotel & idiom null traps + negated-cert/escalation/skip intents + 8-lang lara_only reply hygiene
    null_traps = [
        "Farsha Cafe",
        "We want to chill at Farsha Cafe tonight",
        "SOHO Square",
        "Walking around SOHO Square ice bar",
        "Old Market",
        "El Sahaba Mosque in Old Market",
        "Nabq Bay",
        "Sharks Bay",
        "Naama Bay",
        "Hadaba",
        "Ras Um Sid",
        "How is the weather across all four seasons in Egypt?",
        "沙姆沙伊赫四季天气怎么样？",
        "Vivaldi Four Seasons concert tickets",
        "It feels like a grand oasis in the desert",
        "We visited a nubian village in Aswan last year",
        "Hiking falcon hills and desert wadis",
        "I love diving in the Red Sea!",
        "",
        "   ",
        "1",
        "7",
        "🌊🤿🐠",
    ]
    assert len(null_traps) == 23

    php_brain_probe = (
        'require $argv[1] . "/includes/bootstrap.php"; '
        'require_once $argv[1] . "/includes/lara_concierge_brain.php"; '
        '$traps = json_decode($argv[2], true); '
        '$trapRes = []; '
        'foreach ($traps as $idx => $phr) { '
        '  $trapRes[$idx] = lara_match_hotel_zone($phr); '
        '} '
        '$intents = [ '
        '  "neg_en" => lara_classify_intent("I have no PADI certification and never dived before, can I try diving?"), '
        '  "neg_de" => lara_classify_intent("Wir haben keinen Tauchschein, möchten aber Schnuppertauchen machen"), '
        '  "neg_fr" => lara_classify_intent("Je n\'ai pas de brevet PADI, je suis débutant et voudrais essayer la plongée"), '
        '  "neg_ar" => lara_classify_intent("ليس لدي شهادة غوص بادي وأريد تجربة الغوص لأول مرة"), '
        '  "esc_med" => lara_classify_intent("Emergency! Severe ear pain after diving, need a doctor immediately!"), '
        '  "esc_ref" => lara_classify_intent("I demand a full refund of my deposit right now!"), '
        '  "partner" => lara_classify_intent("Hello, we are a B2B tour operator travel agency seeking partnership"), '
        '  "ny2027" => lara_classify_intent("Tell me about your New Year 2027 starter kits #SeaCollege2027"), '
        '  "skip_ty" => lara_classify_intent("Thank you so much for your quick help, Lara!"), '
        '  "skip_vid" => lara_classify_intent("Here are the reels, let me redo the videos for your social media manager"), '
        ']; '
        '$escPlan = lara_generate_reply("Emergency! Severe ear pain after diving, need a doctor!", "messenger", "Alex"); '
        '$waPlan  = lara_generate_reply("How much is PADI Open Water course?", "whatsapp", "jan.agency_99"); '
        '$langSamples = [ '
        '  "en" => "How much is the Open Water course and what is your WhatsApp?", '
        '  "ru" => "Сколько стоит курс Open Water и ваш WhatsApp?", '
        '  "it" => "Quanto costa il corso Open Water e qual è il vostro WhatsApp?", '
        '  "pl" => "Ile kosztuje kurs Open Water i jaki macie WhatsApp?", '
        '  "de" => "Was kostet der Open Water Kurs und wie ist eure WhatsApp Nummer?", '
        '  "fr" => "Combien coûte le cours Open Water et quel est votre WhatsApp ?", '
        '  "ar" => "كم سعر دورة أوبن ووتر وما هو رقم الواتساب؟", '
        '  "zh" => "Open Water潜水课程多少钱？你们的WhatsApp号码是多少？", '
        ']; '
        '$replies8 = []; '
        'foreach ($langSamples as $lg => $q) { '
        '  $replies8[$lg] = lara_generate_reply($q, "instagram", "Clara"); '
        '} '
        'echo json_encode([ '
        '  "traps" => $trapRes, "intents" => $intents, "esc_plan" => $escPlan, "wa_plan" => $waPlan, "replies8" => $replies8 '
        '], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);'
    )
    h.write_secrets(extra={"GEMINI_API_KEY": ""})
    try:
        out = json.loads(
            _run_php_cli(
                h,
                php_brain_probe,
                extra_env={"LARA_STAGE_MODE": "lara_only"},
                args=[str(h.repo_root), json.dumps(null_traps, ensure_ascii=False)],
            )
        )
        for idx, val in enumerate(out["traps"]):
            assert val is None, f"Non-hotel null trap #{idx} ({null_traps[idx]!r}) matched hotel zone: {val!r}"

        intents = out["intents"]
        for neg_k in ("neg_en", "neg_de", "neg_fr", "neg_ar"):
            assert intents[neg_k] == "beginner", f"Negated certification {neg_k} misclassified as {intents[neg_k]!r}"
        assert intents["esc_med"] == "escalation" and intents["esc_ref"] == "escalation"
        assert out["esc_plan"]["urgent_human"] is True
        assert intents["partner"] == "partnership"
        assert intents["ny2027"] == "new_year_2027"
        assert intents["skip_ty"] == "skip" and intents["skip_vid"] == "skip"

        wa_reply = str(out["wa_plan"]["reply"])
        assert "wa.me/" not in wa_reply, f"WhatsApp channel reply redundantly included wa.me link: {wa_reply!r}"
        assert "jan.agency_99" not in wa_reply, f"Raw handle jan.agency_99 leaked into salutation: {wa_reply!r}"
        assert "**" not in wa_reply

        for lg, plan in out["replies8"].items():
            rep_txt = str(plan.get("reply", ""))
            assert rep_txt.strip() != "" and "**" not in rep_txt
            _assert_no_sayed_markers(rep_txt, f"lara_generate_reply({lg}, lara_only)")

        # 3) Regression locks: (a) Flavien non-adjacent "private ... boat" + ordinal "December 28th and 31st" -> Rule 2 M/Y Nizar €850,
        #    (b) quoted "Private Charter Concierge" signature & shared-boat fleet names on room-number / Thistlegorm diving threads -> NOT overwritten,
        #    (c) @kitesurfing.me B2B cold listing pitch -> lara_should_skip_message() === True
        php_reg_probe = (
            'require $argv[1] . "/includes/bootstrap.php"; '
            'require_once $argv[1] . "/includes/lara_concierge_brain.php"; '
            'require_once $argv[1] . "/includes/lara_email_concierge.php"; '
            '$flavien = "Hello,\n\nWe are a family of four (two adults and two 8-year-old children), currently staying at the Four Seasons Sharm El Sheikh.\n\nWe are looking for a private half-day snorkelling trip to Ras Mohammed, ideally with a comfortable boat and an experienced private guide.\n\nCould you please send us your availability between December 28th and 31st, pictures of the boat and your best all-inclusive price?\n\nA French-speaking guide would be appreciated, if available.\n\nThank you,\nFlavien"; '
            '$flavPlan = lara_generate_reply($flavien, "whatsapp", "flavien", []); '
            '$flavBadDraft = "For 4 guests we can offer M/Y Omar 4 at €550 or a private speedboat from €75!"; '
            '$flavSanitized = lara_enforce_operational_guardrails($flavBadDraft, $flavien, "en", []); '
            '$pauloBody = "Hi Lara,\nOur room number is 15220 - Rixos Radamis. See you tom!\n\nSent from Yahoo Mail for iPhone\n\nOn Saturday, December 19, 2026, 2:37 AM, Lara — Sea College Dive Club <info@seacollegediveclub.com> wrote:\nDear Paulo, everything is in order for December 27, 2026.\n--\nLara — Diver & Private Charter Concierge\nSea College Dive Club"; '
            '$pauloSubj = "Re: Inquiry - Scuba Diving - Dec 27, 2026"; '
            '$pauloDraft = "Thank you Paulo! We have logged Rixos Radamis Room 15220 for your December 27 dive trip."; '
            '$pauloSanitized = lara_enforce_operational_guardrails($pauloDraft, $pauloSubj . "\n" . lara_strip_quoted_reply_history($pauloBody), "en", ["subject" => $pauloSubj]); '
            '$micheleBody = "Dear Lara,\nOne more question before we decide: on the Thistlegorm, would it be possible for us to do wreck penetration (going inside the holds), even though we do not have a Wreck Diver specialty yet? I am a PADI Divemaster with 100+ logged dives, and Zsófi is SSI Advanced.\n\nOn Fri, 18 Dec 2026 12:13:37 +0000, Lara — Sea College Dive Club <info@seacollegediveclub.com> wrote:\nWe run daily trips on M/Y Omar 4 and M/Y Oceano."; '
            '$micheleSubj = "Re: Two dives at Ras Mohammed for 2, Saturday 9 January 2027"; '
            '$micheleDraft = "Yes Michele! On Dive 2 at SS Thistlegorm our PADI guide leads you through the spacious open cargo holds on our shared daily yacht (such as M/Y Omar 4 or M/Y Oceano)."; '
            '$micheleSanitized = lara_enforce_operational_guardrails($micheleDraft, $micheleSubj . "\n" . lara_strip_quoted_reply_history($micheleBody), "en", ["subject" => $micheleSubj]); '
            '$kitesurf = "no problem at all 🙂 kitesurfing.me isn\'t only for kitesurfing, dive courses and dive trips are very welcome too. we\'d list them so travelers in Sharm El Sheikh can find them and send you a booking request. want me to go ahead and set up your page?"; '
            '$extOrd = lara_extract_email_lead_fields(["from_name" => "Flavien", "from_email" => "flavien@example.com", "subject" => "Private trip", "date" => "Sat, 26 Dec 2026 21:27:46 +0000", "body" => $flavien]); '
            'echo json_encode([ '
            '  "flav_is_peak" => lara_is_peak_holiday_private_boat_inquiry($flavien, "", []), '
            '  "ord_dec28_is_peak" => lara_is_peak_holiday_private_boat_inquiry("Private boat on December 28th", "", []), '
            '  "ord_jan3_is_peak" => lara_is_peak_holiday_private_boat_inquiry("Private yacht between January 1st and 10th", "", []), '
            '  "flav_intent" => lara_classify_intent($flavien), '
            '  "flav_plan" => $flavPlan, '
            '  "flav_sanitized" => $flavSanitized, '
            '  "paulo_is_peak" => lara_is_peak_holiday_private_boat_inquiry($pauloSubj . "\n" . $pauloBody, $pauloDraft, ["subject" => $pauloSubj]), '
            '  "paulo_sanitized" => $pauloSanitized, '
            '  "michele_is_peak" => lara_is_peak_holiday_private_boat_inquiry($micheleSubj . "\n" . $micheleBody, $micheleDraft, ["subject" => $micheleSubj]), '
            '  "michele_sanitized" => $micheleSanitized, '
            '  "kitesurf_skip" => lara_should_skip_message($kitesurf), '
            '  "kitesurf_intent" => lara_classify_intent($kitesurf), '
            '  "ext_ord" => $extOrd, '
            '], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);'
        )
        reg = json.loads(
            _run_php_cli(
                h,
                php_reg_probe,
                extra_env={"LARA_STAGE_MODE": "lara_only"},
                args=[str(h.repo_root)],
            )
        )
        assert reg["flav_is_peak"] is True, f"Flavien non-adjacent/ordinal inquiry bypassed Rule 2: {reg}"
        assert reg["ord_dec28_is_peak"] is True and reg["ord_jan3_is_peak"] is True
        assert reg["flav_intent"] == "private_boat", f"Expected private_boat intent for Flavien, got {reg['flav_intent']!r}"
        assert reg["flav_plan"]["lang"] == "en"
        assert "Nizar" in reg["flav_plan"]["reply"] and "€850" in reg["flav_plan"]["reply"]
        assert f"{h.base_url}/tours/private-boat-charter-1-5-guests-sharm" in reg["flav_plan"]["reply"]
        assert "Nizar" in reg["flav_sanitized"] and "€850" in reg["flav_sanitized"]
        assert f"{h.base_url}/tours/private-boat-charter-1-5-guests-sharm" in reg["flav_sanitized"]
        assert "€550" not in reg["flav_sanitized"] and "€75" not in reg["flav_sanitized"]
        assert reg["paulo_is_peak"] is False, f"Quoted Private Charter Concierge false-triggered Rule 2: {reg}"
        assert "Room 15220" in reg["paulo_sanitized"] and "€850" not in reg["paulo_sanitized"]
        assert reg["michele_is_peak"] is False, f"Shared-boat Thistlegorm diving thread false-triggered Rule 2: {reg}"
        assert "cargo holds" in reg["michele_sanitized"] and "€850" not in reg["michele_sanitized"]
        assert reg["kitesurf_skip"] is True and reg["kitesurf_intent"] == "skip", f"@kitesurfing.me cold B2B pitch was not skipped: {reg}"
        assert reg["ext_ord"]["date"] == "2026-12-28" and reg["ext_ord"]["people"] == 4 and float(reg["ext_ord"]["estimated_eur"]) == 850.0

        # 4) Iteration 2 adversarial matrix locks: D1-02/03/07/08/20..22, D2-04/05/12/13, Polish Apple Mail quote header,
        #    Rule 4A URL preservation, D3-04..06 language disentanglement, D4-02/03/07..10 B2B vs real customer skip,
        #    and D5-03..06/09 Rule 4C /check-in & scratchpad sanitization
        php_adv_probe = (
            'require $argv[1] . "/includes/bootstrap.php"; '
            'require_once $argv[1] . "/includes/lara_concierge_brain.php"; '
            'require_once $argv[1] . "/includes/lara_email_concierge.php"; '
            '$flavGood = "Bonjour Flavien! For December 28–31 we offer exclusively our 28m luxury motor yacht M/Y Nizar at €850:\n- M/Y Nizar full-day private charter: €850\n- Dedicated French-speaking private snorkeling guide: +€75\n- Ras Mohammed Marine Park fees (4 × €5): €20\n- Hot buffet lunch (4 × €10): €40\nTotal: €985 all-inclusive.\nhttps://seacollegediveclub.com/tours/private-boat-charter-1-5-guests-sharm"; '
            '$flavGoodSan = lara_enforce_operational_guardrails($flavGood, "Private boat between December 28th and 31st with a French-speaking guide", "en"); '
            '$deGuideSan = lara_enforce_operational_guardrails("Für den 29. Dezember bieten wir exklusiv M/Y Nizar für €850 an:\n- Privater Schnorchelguide: +€75\nhttps://seacollegediveclub.com/de/tours/private-boat-charter-1-5-guests-sharm", "Privates Boot am 29. Dezember", "de"); '
            '$deOutlookBody = "Hallo Lara,\nunser Zimmer ist 15220 im Rixos Radamis.\n\nVon: Lara — Sea College Dive Club <info@seacollegediveclub.com>\nGesendet: Samstag, 19. Dezember 2026 10:00\nAn: Gast <gast@example.de>\nBetreff: Buchung 27. Dezember 2026\n\nWir fahren täglich mit M/Y Omar 4 und M/Y Oceano."; '
            '$romanPlQuote = "This is AI answer, wrongly calculated diving package.\nCould you please do this manualy. Thank you.\n\nWiadomość napisana przez Lara — Sea College Dive Club <info@seacollegediveclub.com> w dniu 26 gru 2026, o godz. 14:41:\nDear Roman!"; '
            '$thanksQuoted = "Thanks so much Lara, see you soon!\n\nOn Sat, Dec 26, 2026 at 10:00 AM Lara <info@seacollegediveclub.com> wrote:\nYour scuba diving booking for Dec 28 is confirmed!"; '
            '$emailSrc = (string) file_get_contents($argv[1] . "/includes/lara_email_concierge.php"); '
            'echo json_encode([ '
            '  "d1_02_peak" => lara_is_peak_holiday_private_boat_inquiry("we want our own boat for 4 pax on Jan 1st"), '
            '  "d1_02_san" => lara_enforce_operational_guardrails("We offer M/Y Omar 4 for €550 for 4 pax on Jan 1st.", "we want our own boat for 4 pax on Jan 1st", "en"), '
            '  "d1_03_peak" => lara_is_peak_holiday_private_boat_inquiry("charter a yacht on 24th Dec"), '
            '  "d1_03_san" => lara_enforce_operational_guardrails("For 24th Dec, you can charter M/Y Oceano for €650.", "charter a yacht on 24th Dec", "en"), '
            '  "d1_07_peak" => lara_is_peak_holiday_private_boat_inquiry("Private boat charter from December 22, 2026 to January 12, 2027"), '
            '  "d1_08_flav_kept" => $flavGoodSan, '
            '  "d1_08_de_kept" => $deGuideSan, '
            '  "d1_20_fr_peak" => lara_is_peak_holiday_private_boat_inquiry("Bonjour, nous cherchons un bateau privé pour 4 personnes du 8 au 14 janvier 2027"), '
            '  "d1_21_de_peak" => lara_is_peak_holiday_private_boat_inquiry("Hallo, wir suchen ein privates Boot vom 8. bis 14. Januar 2027"), '
            '  "d1_22_ar_peak" => lara_is_peak_holiday_private_boat_inquiry("نريد يخت فاخر خاص لعائلتنا يوم ٢٨ ديسمبر"), '
            '  "d2_04_iso_feb1" => lara_is_peak_holiday_private_boat_inquiry("Private boat for 4 guests on 2027-02-01"), '
            '  "d2_05_iso_oct1" => lara_is_peak_holiday_private_boat_inquiry("Private boat for 5 guests on 2026-10-01"), '
            '  "d2_discrete_and" => lara_is_peak_holiday_private_boat_inquiry("Compare private boat prices on December 15th and January 15th"), '
            '  "d2_between_and" => lara_is_peak_holiday_private_boat_inquiry("Private boat between December 28th and January 2nd"), '
            '  "d2_12_shared_fleet" => lara_is_peak_holiday_private_boat_inquiry("For the €55 shared-boat snorkeling trip on December 29th, do we go on M/Y Omar 4 or M/Y Oceano?"), '
            '  "d2_13_de_outlook" => lara_is_peak_holiday_private_boat_inquiry($deOutlookBody, "Danke! Zimmer 15220 ist notiert."), '
            '  "pl_apple_lang" => lara_detect_language(lara_strip_quoted_reply_history($romanPlQuote)), '
            '  "email_thanks_skip" => lara_generate_reply($thanksQuoted, "email", "Paulo", [])["should_reply"], '
            '  "d3_04_bonjour_en" => lara_detect_language("Bonjour, we are a family of 4 staying at Four Seasons Sharm El Sheikh and looking for a snorkeling trip."), '
            '  "d3_05_movenpick_en" => lara_detect_language("Hello, we are staying at Mövenpick Resort Sharm El Sheikh in Naama Bay and would like to book 4 dives in English."), '
            '  "d3_06_lukasz_en" => lara_detect_language("Hi Lara, my buddy Łukasz and I are visiting from London and want to book 6 guided boat dives."), '
            '  "d4_02_b2b_dir" => lara_should_skip_message("Hello! List your dive center on our global diving directory so travelers can discover you."), '
            '  "d4_03_b2b_200" => lara_should_skip_message("200+ dive centers are already listed. Want us to activate your listing today?"), '
            '  "d4_07_ig_reel" => lara_should_skip_message("Hi! I just saw your Instagram reel about White Island snorkeling — how much is it for 2 adults tomorrow?"), '
            '  "d4_08_no_rush" => lara_should_skip_message("Could you send a quote for 2 PADI Advanced Open Water courses in March? No rush at all, thank you!"), '
            '  "d4_09_dive_reel" => lara_should_skip_message("Can I bring my own SMB and dive reel for SS Thistlegorm, and am I on tomorrow\'s boat manifest?"), '
            '  "d4_10_email_b2b" => lara_email_precheck_skip(["from_email" => "hello@kitesurfing.me", "orig_from" => "hello@kitesurfing.me", "subject" => "List your courses", "body" => "Want me to set up your page?", "headers" => []]), '
            '  "d5_03_bold_wait" => lara_enforce_operational_guardrails("(Wait, Feb 15 is off-peak so 550 + 20 = 570) M/Y Omar 4 is €550.", "Private boat on Feb 15", "en"), '
            '  "d5_04_trunc_think" => lara_enforce_operational_guardrails("M/Y Omar 4 is €550. <think>Wait let me recalculate 550 + 20", "Private boat on Feb 15", "en"), '
            '  "d5_05_nondiver_ci" => lara_enforce_operational_guardrails("M/Y Omar 4 is €550! Submit passports at https://seacollegediveclub.com/check-in", "Private boat for snorkeling (no diving) on Feb 15", "en"), '
            '  "d5_06_safari_usd" => lara_generate_reply("Can we pay in USD cash on arrival for our desert safari trip?", "whatsapp", "Sam", [])["reply"], '
            '  "d5_09_prompt_has_pre_ci" => str_contains($emailSrc, "To confirm later, guests simply reply with their chosen dates and submit passport copies"), '
            '], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);'
        )
        adv = json.loads(
            _run_php_cli(
                h,
                php_adv_probe,
                extra_env={"LARA_STAGE_MODE": "lara_only"},
                args=[str(h.repo_root)],
            )
        )
        assert adv["d1_02_peak"] is True and "Nizar" in adv["d1_02_san"] and "€550" not in adv["d1_02_san"]
        assert adv["d1_03_peak"] is True and "Nizar" in adv["d1_03_san"] and "€650" not in adv["d1_03_san"]
        assert adv["d1_07_peak"] is True
        assert "+€75" in adv["d1_08_flav_kept"] and "€985" in adv["d1_08_flav_kept"] and "private-boat-charter" in adv["d1_08_flav_kept"]
        assert "+€75" in adv["d1_08_de_kept"] and "Schnorchelguide" in adv["d1_08_de_kept"]
        assert adv["d1_20_fr_peak"] is True and adv["d1_21_de_peak"] is True and adv["d1_22_ar_peak"] is True
        assert adv["d2_04_iso_feb1"] is False and adv["d2_05_iso_oct1"] is False
        assert adv["d2_discrete_and"] is False and adv["d2_between_and"] is True
        assert adv["d2_12_shared_fleet"] is False and adv["d2_13_de_outlook"] is False
        assert adv["pl_apple_lang"] == "en" and adv["email_thanks_skip"] is False
        assert adv["d3_04_bonjour_en"] == "en" and adv["d3_05_movenpick_en"] == "en" and adv["d3_06_lukasz_en"] == "en"
        assert adv["d4_02_b2b_dir"] is True and adv["d4_03_b2b_200"] is True
        assert adv["d4_07_ig_reel"] is False and adv["d4_08_no_rush"] is False and adv["d4_09_dive_reel"] is False
        assert adv["d4_10_email_b2b"] == "b2b_sales_pitch"
        assert "Wait," not in adv["d5_03_bold_wait"] and "€550" in adv["d5_03_bold_wait"]
        assert "<think" not in adv["d5_04_trunc_think"] and "€550" in adv["d5_04_trunc_think"]
        assert "/check-in" not in adv["d5_05_nondiver_ci"] and "€550" in adv["d5_05_nondiver_ci"]
        assert "/check-in" not in adv["d5_06_safari_usd"]
        assert adv["d5_09_prompt_has_pre_ci"] is False

        # 5) Iteration 3 surgical generalization locks: all 30 Iteration 2 adversarial cases (R2-01..30) + reviewer_r2_1 Minor 1 & 2
        php_r2_probe = (
            'require $argv[1] . "/includes/bootstrap.php"; '
            'require_once $argv[1] . "/includes/lara_concierge_brain.php"; '
            'require_once $argv[1] . "/includes/lara_email_concierge.php"; '
            'echo json_encode([ '
            '  "r2_01_peak" => lara_is_peak_holiday_private_boat_inquiry("We are staying from 2026-12-21 to January 12, 2027 and want to charter a private boat"), '
            '  "r2_01_san" => lara_enforce_operational_guardrails("We offer M/Y Omar 4 at €550 for your stay!", "We are staying from 2026-12-21 to January 12, 2027 and want to charter a private boat", "en"), '
            '  "r2_02_peak" => lara_is_peak_holiday_private_boat_inquiry("Private yacht charter during our holiday December 20, 2026 until 2027-01-14"), '
            '  "r2_02_san" => lara_enforce_operational_guardrails("For 8 guests M/Y Oceano is €650.", "Private yacht charter during our holiday December 20, 2026 until 2027-01-14", "en"), '
            '  "r2_03_peak" => lara_is_peak_holiday_private_boat_inquiry("Private boat for 6 guests during our trip 22/12/2026 - 12/01/2027"), '
            '  "r2_03_san" => lara_enforce_operational_guardrails("M/Y Oceano is €650.", "Private boat for 6 guests during our trip 22/12/2026 - 12/01/2027", "en"), '
            '  "r2_04_peak" => lara_is_peak_holiday_private_boat_inquiry("We arrive on 2026-12-18 and want a private boat on December 29th"), '
            '  "r2_05_off" => lara_is_peak_holiday_private_boat_inquiry("Last trip was December 10th, now we want a private boat on 2027-03-01"), '
            '  "r2_06_off" => lara_is_peak_holiday_private_boat_inquiry("My last dive was 05/01/2026 and we want a private boat on 18 Feb 2027"), '
            '  "r2_07_ar_off" => lara_is_peak_holiday_private_boat_inquiry("نريد يخت خاص يوم ٢٣ ديسمبر ٢٠٢٦"), '
            '  "r2_08_ar_iso_off" => lara_is_peak_holiday_private_boat_inquiry("نريد يخت خاص يوم ٢٠٢٧-٠٢-٠١"), '
            '  "r2_09_fa_peak" => lara_is_peak_holiday_private_boat_inquiry("نريد يخت خاص يوم ۴ يناير ۲۰۲۷"), '
            '  "r2_10_ar_550" => lara_enforce_operational_guardrails("يخت M/Y Nizar متاح بسعر €850، أو يخت أصغر بسعر €٥٥٠.", "نريد يخت خاص يوم ٢٨ ديسمبر ٢٠٢٦", "ar"), '
            '  "r2_11_fr_sing" => lara_enforce_operational_guardrails("Le 28 décembre, le M/Y Omar 4 n\'est pas disponible — nous proposons M/Y Nizar à 850 € :\n- Guide privé : +75 €\nTotal : 925 €", "Est-ce que le M/Y Omar 4 est disponible le 28 décembre ?", "fr"), '
            '  "r2_12_de_guide" => lara_enforce_operational_guardrails("Am 29. Dezember ist M/Y Omar 4 nicht verfügbar; wir bieten M/Y Nizar für 850 € an:\n- Privater Schnorchelguide / Tauchlehrer: +75 €\nGesamt: 925 €", "Privates Boot am 29. Dezember", "de"), '
            '  "r2_13_ar_guide" => lara_enforce_operational_guardrails("يوم 28 ديسمبر يخت M/Y Omar 4 غير متاح؛ نقدم يخت M/Y Nizar بسعر €850:\n- مرشد خاص: +€75\nالإجمالي: €925", "يخت خاص يوم ٢٨ ديسمبر", "ar"), '
            '  "r2_14_es_sing" => lara_enforce_operational_guardrails("El 29 de diciembre el M/Y Omar 4 no está disponible; ofrecemos M/Y Nizar por 850 €:\n- Guía privado: +75 €\nTotal: 925 €", "¿Está disponible el M/Y Omar 4 el 29 de diciembre?", "es"), '
            '  "r2_15_it_sing" => lara_enforce_operational_guardrails("Il 28 dicembre M/Y Omar 4 non è disponibile: offriamo M/Y Nizar a €850:\n- Guida privata: +€75\nTotale: €925", "M/Y Omar 4 è disponibile il 28 dicembre?", "it"), '
            '  "r2_pl_sing" => lara_enforce_operational_guardrails("28 grudnia M/Y Omar 4 jest niedostępny — oferujemy wyłącznie M/Y Nizar za 850 €:\n- Prywatny przewodnik: +75 €\nRazem: 925 €", "Czy M/Y Omar 4 jest dostępny 28 grudnia?", "pl"), '
            '  "r2_16_multiline_leak" => lara_enforce_operational_guardrails("M/Y Nizar charter: €850\n- Private guide: +€75\nAlternatively we can arrange M/Y Omar 4 for your family.", "Private boat on December 28th", "en"), '
            '  "r2_17_de_lang" => lara_detect_language("Hallo, was kostet Schnorcheln am Freitag für 2 Personen?"), '
            '  "r2_18_pl_lang" => lara_detect_language("Dzień dobry, ile kosztuje kurs PADI Open Water w styczniu?"), '
            '  "r2_19_fr_lang" => lara_detect_language("Bonjour, combien coûte une journée snorkeling à Ras Mohammed ?"), '
            '  "r2_20_fr_nogreet" => lara_detect_language("Nous cherchons une sortie snorkeling à Ras Mohammed pour 4 personnes le 5 janvier."), '
            '  "r2_21_bonjour_what" => lara_detect_language("Bonjour! What is the price of the PADI Open Water course in February?"), '
            '  "r2_22_hola_wed" => lara_detect_language("Hola, we’d like to book a private boat on January 5th for 4 people."), '
            '  "r2_minor2_op_en" => lara_detect_language("Bonjour Flavien! For December 28th we offer M/Y Omar 4 at €550 for your family."), '
            '  "r2_23_conf_diver" => lara_enforce_operational_guardrails("Welcome! Please complete your diver check-in & medical form at https://seacollegediveclub.com/check-in", "We booked 6 certified boat dives tomorrow, where is the check-in & medical form?", "en"), '
            '  "r2_24_ctx_diver" => lara_enforce_operational_guardrails("Booking confirmed! Diver check-in: https://seacollegediveclub.com/check-in?ref=SC-500", "Ras Mohammed dive trip for 2 divers", "en", ["is_confirmed_diver_trip" => true]), '
            '  "r2_25_dont_dive" => lara_enforce_operational_guardrails("M/Y Omar 4 is €550 on Feb 15! Please complete https://seacollegediveclub.com/check-in", "We want a private boat for snorkeling on Feb 15 — we don’t dive at all.", "en"), '
            '  "r2_26_white_island_ci" => lara_generate_reply("Do we need online check-in for the White Island snorkeling trip?", "whatsapp", "Anna", [])["reply"], '
            '  "r2_27_cdws_skip" => lara_should_skip_message("Is Sea College one of the PADI dive centers registered with CDWS in Sharm El Sheikh? We want to book 6 dives."), '
            '  "r2_27_cdws_email" => lara_email_precheck_skip(["from_email" => "diver@example.com", "orig_from" => "", "subject" => "CDWS safety question", "body" => "Is Sea College one of the PADI dive centers registered with CDWS in Sharm El Sheikh? We want to book 6 dives.", "headers" => []]), '
            '  "r2_28_cdws_listed" => lara_should_skip_message("We checked the CDWS dive centers listed in Sharm and would like to book 2 Open Water courses!"), '
            '  "r2_29_bot_or_lara" => lara_should_skip_message("Hi! Am I chatting with an automated bot or Lara? How much is a 2-dive boat intro package tomorrow?"), '
            '  "r2_30_b2b_500_skip" => lara_should_skip_message("500+ diving operators have already joined our marketplace. Claim your free listing today!"), '
            '  "r2_30_b2b_500_email" => lara_email_precheck_skip(["from_email" => "sales@watersports-dir.example", "orig_from" => "", "subject" => "Grow bookings", "body" => "500+ diving operators have already joined our platform.", "headers" => []]), '
            '], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);'
        )
        r2 = json.loads(
            _run_php_cli(
                h,
                php_r2_probe,
                extra_env={"LARA_STAGE_MODE": "lara_only"},
                args=[str(h.repo_root)],
            )
        )
        assert r2["r2_01_peak"] is True and "Nizar" in r2["r2_01_san"] and "€550" not in r2["r2_01_san"]
        assert r2["r2_02_peak"] is True and "Nizar" in r2["r2_02_san"] and "€650" not in r2["r2_02_san"]
        assert r2["r2_03_peak"] is True and "Nizar" in r2["r2_03_san"] and "€650" not in r2["r2_03_san"]
        assert r2["r2_04_peak"] is True
        assert r2["r2_05_off"] is False and r2["r2_06_off"] is False
        assert r2["r2_07_ar_off"] is False and r2["r2_08_ar_iso_off"] is False and r2["r2_09_fa_peak"] is True
        assert "٥٥٠" not in r2["r2_10_ar_550"] and "Nizar" in r2["r2_10_ar_550"] and "850" in r2["r2_10_ar_550"]
        assert "+75 €" in r2["r2_11_fr_sing"] and "925 €" in r2["r2_11_fr_sing"]
        assert "+75 €" in r2["r2_12_de_guide"] and "925 €" in r2["r2_12_de_guide"]
        assert "+€75" in r2["r2_13_ar_guide"] and "€925" in r2["r2_13_ar_guide"]
        assert "+75 €" in r2["r2_14_es_sing"] and "925 €" in r2["r2_14_es_sing"]
        assert "+€75" in r2["r2_15_it_sing"] and "€925" in r2["r2_15_it_sing"]
        assert "+75 €" in r2["r2_pl_sing"] and "925 €" in r2["r2_pl_sing"]
        assert "Alternatively we can arrange M/Y Omar 4" not in r2["r2_16_multiline_leak"] and "Nizar" in r2["r2_16_multiline_leak"]
        assert r2["r2_17_de_lang"] == "de" and r2["r2_18_pl_lang"] == "pl" and r2["r2_19_fr_lang"] == "fr"
        assert r2["r2_20_fr_nogreet"] == "fr"
        assert r2["r2_21_bonjour_what"] == "en" and r2["r2_22_hola_wed"] == "en" and r2["r2_minor2_op_en"] == "en"
        assert "/check-in" in r2["r2_23_conf_diver"] and "/check-in?ref=SC-500" in r2["r2_24_ctx_diver"]
        assert "/check-in" not in r2["r2_25_dont_dive"] and "€550" in r2["r2_25_dont_dive"]
        assert "/check-in" not in r2["r2_26_white_island_ci"]
        assert r2["r2_27_cdws_skip"] is False and r2["r2_27_cdws_email"] is None
        assert r2["r2_28_cdws_listed"] is False and r2["r2_29_bot_or_lara"] is False
        assert r2["r2_30_b2b_500_skip"] is True and r2["r2_30_b2b_500_email"] == "b2b_sales_pitch"

        # 6) Iteration 4 surgical generalization locks: challenger_r3_1 (R3-04, R3-08..10, R3-18..21, R3-23..30),
        #    challenger_r3_2 (C1 multilingual >=9-word private-boat guest signals + C2 causal/multi-boat clause negation),
        #    reviewer_r3_1 Minor 1 (12/22/2026 - 01/12/2027), and reviewer_r3_2 Minor 1 & 2 (hybrid natural range & print studio B2B)
        php_r3_probe = (
            'require $argv[1] . "/includes/bootstrap.php"; '
            'require_once $argv[1] . "/includes/lara_concierge_brain.php"; '
            'require_once $argv[1] . "/includes/lara_email_concierge.php"; '
            'echo json_encode([ '
            '  "r3_04_time_fp" => lara_is_peak_holiday_private_boat_inquiry("Hi Lara! Can we book a private half-day boat trip on 15 March 2027 from 08:30-12:30 for 4 guests?"), '
            '  "r3_04_time_san" => lara_enforce_operational_guardrails("We offer M/Y Omar 4 at €550 on 15 March 2027 from 08:30-12:30!", "Hi Lara! Can we book a private half-day boat trip on 15 March 2027 from 08:30-12:30 for 4 guests?", "en"), '
            '  "r3_08_us_2yr" => lara_is_peak_holiday_private_boat_inquiry("Hi, we want to book a private boat for 4 guests on 12/28/26!"), '
            '  "r3_09_us_rng" => lara_is_peak_holiday_private_boat_inquiry("We are visiting Sharm 12/20/2026 - 01/08/2027 and want to charter a private boat for 6 people."), '
            '  "r3_10_us_off" => lara_is_peak_holiday_private_boat_inquiry("We are visiting Sharm 01/25/2027 - 02/01/2027 and want a private boat for 4 guests."), '
            '  "rev3_1_us_0112" => lara_is_peak_holiday_private_boat_inquiry("Private boat during 12/22/2026 - 01/12/2027"), '
            '  "us_yrless_rng" => lara_is_peak_holiday_private_boat_inquiry("Private boat during 12/20 - 01/08/2027"), '
            '  "us_rev_0105_0120" => lara_is_peak_holiday_private_boat_inquiry("Private boat during 01/05/2027 - 01/20/2027"), '
            '  "rev3_2_hybrid_1" => lara_is_peak_holiday_private_boat_inquiry("Private boat during our stay from December 20 to 12 January 2027"), '
            '  "rev3_2_hybrid_2" => lara_is_peak_holiday_private_boat_inquiry("Private boat from December 20th to 12th of January 2027"), '
            '  "r3_18_nocomma_but" => lara_enforce_operational_guardrails("On Dec 28 M/Y Omar 4 is not available but we also have M/Y Oceano (or M/Y Nizar at €850).", "Private boat on December 28th", "en"), '
            '  "r3_19_ar_comma" => lara_enforce_operational_guardrails("يوم 28 ديسمبر يخت M/Y Omar 4 غير متاح، ولكن لدينا أيضاً يخت M/Y Oceano أو M/Y Nizar بسعر €850.", "يخت خاص يوم ٢٨ ديسمبر", "ar"), '
            '  "r3_20_fr_550_00" => lara_enforce_operational_guardrails("Le 28 décembre, M/Y Nizar est disponible à 850,00 € (ou un plus petit yacht privé à 550,00 €).", "Bateau privé le 28 décembre", "fr"), '
            '  "r3_20_fr_850_75_ok" => lara_enforce_operational_guardrails("Le 28 décembre, M/Y Nizar est disponible à 850,00 € + guide privé : +75,00 € = 925,00 €.", "Bateau privé le 28 décembre", "fr"), '
            '  "r3_21_zh_550_eur" => lara_enforce_operational_guardrails("12月28日 M/Y Nizar 全天 €850（也可选择小型私人游艇 550欧元）。", "12月28日私人包船", "zh"), '
            '  "r3_2_c2_comma_so" => lara_enforce_operational_guardrails("M/Y Omar 4 isn\'t available on December 28, so you can charter M/Y Oceano or M/Y Nizar at €850.", "Private boat on December 28, 2026 for 6 guests", "en"), '
            '  "r3_2_c2_and_sing" => lara_enforce_operational_guardrails("M/Y Omar 4 isn\'t available and M/Y Oceano is available on December 28 (or M/Y Nizar at €850).", "Private boat on December 28, 2026 for 6 guests", "en"), '
            '  "r3_23_en_prog_neg" => lara_enforce_operational_guardrails("M/Y Omar 4 is €550 on Feb 15! Complete https://seacollegediveclub.com/check-in", "We want a private boat for snorkeling on Feb 15 — we aren\'t diving and won\'t be diving.", "en"), '
            '  "r3_24_de_modal_neg" => lara_enforce_operational_guardrails("M/Y Omar 4 kostet 550 € am 15. Februar! Check-in: https://seacollegediveclub.com/de/check-in", "Wir möchten am 15. Februar ein privates Boot zum Schnorcheln — wir wollen nicht tauchen.", "de"), '
            '  "r3_25_fr_sans_faire" => lara_enforce_operational_guardrails("M/Y Omar 4 est à 550 € le 15 février ! Check-in : https://seacollegediveclub.com/fr/check-in", "Nous cherchons un bateau privé pour le snorkeling le 15 février, sans faire de plongée.", "fr"), '
            '  "r3_26_mixed_conf" => lara_enforce_operational_guardrails("Booking confirmed! Diver check-in: https://seacollegediveclub.com/check-in?ref=SC-777", "My wife isn\'t diving (snorkeling only), and I booked 4 certified boat dives", "en", ["is_confirmed_diver_trip" => true]), '
            '  "r3_27_fr_movenpick" => lara_detect_language("Bonjour, nous séjournons au Mövenpick Resort Sharm El Sheikh et voulons réserver 6 plongées."), '
            '  "r3_28_es_bilingue" => lara_detect_language("Hola, queremos reservar un barco privado el 15 de febrero para 4 personas con guía bilingüe."), '
            '  "lukasz_fr_lang" => lara_detect_language("Bonjour, je m\'appelle Łukasz et je voudrais réserver un bateau privé pour 4 personnes."), '
            '  "lukasz_es_lang" => lara_detect_language("Hola, soy Łukasz y queremos reservar un barco privado para 4 personas."), '
            '  "de_4_gaeste_lang" => lara_detect_language("4 Gäste?"), '
            '  "r3_29_seo_email" => lara_email_precheck_skip(["from_name" => "Minjun Seo", "from_email" => "minjun.seo@gmail.com", "orig_from" => "Minjun Seo <minjun.seo@gmail.com>", "subject" => "PADI Open Water Course in February", "body" => "Hello Lara, my wife and I would like to book 2 PADI Open Water courses starting Feb 10.\n\nThanks,\nMinjun Seo", "headers" => []]), '
            '  "r3_30_b2b_bot_dm" => lara_should_skip_message("Hello! We can build an automated AI chatbot for your dive center to boost bookings."), '
            '  "r3_30_b2b_bot_em" => lara_email_precheck_skip(["from_email" => "founder@aiflow.example", "orig_from" => "", "subject" => "Quick question", "body" => "Hello! We can build an automated AI chatbot for your dive center to boost bookings.", "headers" => []]), '
            '  "r3_30_cust_ai_q" => lara_should_skip_message("Even if this is an AI chatbot, can you tell me how much 2 boat intro dives cost?"), '
            '  "rev3_2_print_dm" => lara_should_skip_message("Hello Sea College, we run a local design and print studio and can make a lobby roll-up for your dive centre."), '
            '  "rev3_2_print_em" => lara_email_precheck_skip(["from_email" => "studio@gmail.com", "orig_from" => "", "subject" => "Display for first-time visitors", "body" => "We are a design and print studio offering a lobby roll-up with a small card for your dive centre.", "headers" => []]), '
            '  "c1_fr_on_cherche" => lara_should_skip_message("On cherche une sortie bateau privé pour 4 personnes le 29 décembre."), '
            '  "c1_fr_voudrions" => lara_should_skip_message("Bonjour, nous voudrions une sortie en bateau privé pour 4 personnes le 29 décembre."), '
            '  "c1_fr_jaimerais" => lara_should_skip_message("J\'aimerais louer un bateau privé pour 6 personnes le 28 décembre."), '
            '  "c1_pl_jacht" => lara_should_skip_message("Chcemy wynająć prywatny jacht dla 6 osób 29 grudnia."), '
            '  "c1_ru_lodku" => lara_should_skip_message("Здравствуйте, хотим арендовать частную лодку на 6 человек 29 декабря."), '
            '], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);'
        )
        r3 = json.loads(
            _run_php_cli(
                h,
                php_r3_probe,
                extra_env={"LARA_STAGE_MODE": "lara_only"},
                args=[str(h.repo_root)],
            )
        )
        assert r3["r3_04_time_fp"] is False and "€550" in r3["r3_04_time_san"]
        assert r3["r3_08_us_2yr"] is True and r3["r3_09_us_rng"] is True and r3["r3_10_us_off"] is False
        assert r3["rev3_1_us_0112"] is True and r3["us_yrless_rng"] is True and r3["us_rev_0105_0120"] is True
        assert r3["rev3_2_hybrid_1"] is True and r3["rev3_2_hybrid_2"] is True
        assert "also have M/Y Oceano" not in r3["r3_18_nocomma_but"] and "Nizar" in r3["r3_18_nocomma_but"]
        assert "لدينا أيضاً يخت M/Y Oceano" not in r3["r3_19_ar_comma"] and "Nizar" in r3["r3_19_ar_comma"]
        assert "550,00" not in r3["r3_20_fr_550_00"] and "Nizar" in r3["r3_20_fr_550_00"]
        assert "850,00 €" in r3["r3_20_fr_850_75_ok"] and "+75,00 €" in r3["r3_20_fr_850_75_ok"]
        assert "550欧元" not in r3["r3_21_zh_550_eur"] and "Nizar" in r3["r3_21_zh_550_eur"]
        assert "charter M/Y Oceano" not in r3["r3_2_c2_comma_so"] and "Nizar" in r3["r3_2_c2_comma_so"]
        assert "M/Y Oceano is available" not in r3["r3_2_c2_and_sing"] and "Nizar" in r3["r3_2_c2_and_sing"]
        assert "/check-in" not in r3["r3_23_en_prog_neg"] and "€550" in r3["r3_23_en_prog_neg"]
        assert "/check-in" not in r3["r3_24_de_modal_neg"] and "550 €" in r3["r3_24_de_modal_neg"]
        assert "/check-in" not in r3["r3_25_fr_sans_faire"] and "550 €" in r3["r3_25_fr_sans_faire"]
        assert "/check-in?ref=SC-777" in r3["r3_26_mixed_conf"]
        assert r3["r3_27_fr_movenpick"] == "fr" and r3["r3_28_es_bilingue"] == "es"
        assert r3["lukasz_fr_lang"] == "fr" and r3["lukasz_es_lang"] == "es" and r3["de_4_gaeste_lang"] == "de"
        assert r3["r3_29_seo_email"] is None
        assert r3["r3_30_b2b_bot_dm"] is True and r3["r3_30_b2b_bot_em"] == "b2b_sales_pitch"
        assert r3["r3_30_cust_ai_q"] is False
        assert r3["rev3_2_print_dm"] is True and r3["rev3_2_print_em"] == "b2b_sales_pitch"
        assert (
            r3["c1_fr_on_cherche"] is False
            and r3["c1_fr_voudrions"] is False
            and r3["c1_fr_jaimerais"] is False
            and r3["c1_pl_jacht"] is False
            and r3["c1_ru_lodku"] is False
        )

        # 7) Iteration 5 surgical generalization locks: challenger_r4_1 (R4-01..08 date/holiday/speedboat/9-lang private boat,
        #    R4-09..12 bullet-colon preservation, same-boat multi-date blocking, off-peak private-charter supplements & snorkeler wetsuit,
        #    R4-15..20 9-language Rule 4C non-diver /check-in stripping, R4-21..24 cross-Latin homograph & greeting/plural disentanglement,
        #    R4-26..28 referral/repeat-customer praise-filter safety & uppercase surname SEO safety) + reviewer_r4_1 Minor 1 & 2 + reviewer_r4_2 Minor 1
        php_r4_probe = (
            'require $argv[1] . "/includes/bootstrap.php"; '
            'require_once $argv[1] . "/includes/lara_concierge_brain.php"; '
            'require_once $argv[1] . "/includes/lara_email_concierge.php"; '
            'echo json_encode([ '
            '  "r4_01_it_deg" => lara_is_peak_holiday_private_boat_inquiry("Ciao! Vorremmo prenotare una barca privata il 1° gennaio 2027 per 4 persone."), '
            '  "r4_02_hyphen_mon" => lara_is_peak_holiday_private_boat_inquiry("Hi Lara, we would like to book a private boat for 5 guests on 28-Dec-2026."), '
            '  "r4_02_mon_hyphen_2yr" => lara_is_peak_holiday_private_boat_inquiry("Private yacht charter on Jan-02-27 for 4 guests."), '
            '  "r4_03_hny_offpeak" => lara_is_peak_holiday_private_boat_inquiry("Happy New Year Lara! We are visiting Sharm on 15 February 2027 and want to book a private boat for 4 guests."), '
            '  "r4_03_hny_nye_peak" => lara_is_peak_holiday_private_boat_inquiry("Happy New Year! Can we book a private boat for New Year\'s Eve?"), '
            '  "r4_04_de_neujahr" => lara_is_peak_holiday_private_boat_inquiry("Hallo, wir möchten an Neujahr ein privates Boot für 4 Personen mieten."), '
            '  "r4_04_pl_nowy_rok" => lara_is_peak_holiday_private_boat_inquiry("Chcemy wynająć prywatny jacht w Nowy Rok dla 4 osób."), '
            '  "r4_05_us_dot" => lara_is_peak_holiday_private_boat_inquiry("Hi! We want to charter a private yacht on 12.28.2026 for 6 guests."), '
            '  "r4_05_eu_dot_off" => lara_is_peak_holiday_private_boat_inquiry("Hallo, wir möchten am 11.01.2027 ein privates Boot mieten."), '
            '  "r4_06_ar_wahatta" => lara_is_peak_holiday_private_boat_inquiry("نريد حجز يخت خاص للعائلة خلال إقامتنا من 20 ديسمبر 2026 وحتى 12 يناير 2027"), '
            '  "r4_07_zh_lux_yacht" => lara_is_peak_holiday_private_boat_inquiry("您好，12月29日我们6个人想订一艘私人豪华游艇出海浮潜，请问多少钱？"), '
            '  "r4_07_en_speedboat" => lara_is_peak_holiday_private_boat_inquiry("Hi Lara, can we rent a speedboat for our family of 4 on December 28th?"), '
            '  "r4_08_pl_lodzi" => lara_is_peak_holiday_private_boat_inquiry("Dzień dobry, ile kosztuje wynajem prywatnej łodzi 28 grudnia dla 4 osób?"), '
            '  "r4_08_es_lancha" => lara_is_peak_holiday_private_boat_inquiry("Hola, queremos alquilar una lancha privada el 28 de diciembre para 4 personas."), '
            '  "r4_09_bullet_colon" => lara_enforce_operational_guardrails("Welcome to Sea College Dive Club!\n- M/Y Omar 4: not available during 24 Dec – 10 Jan\n- M/Y Nizar (28m): €850\n- French-speaking private guide: +€75\nTotal: €925", "Is M/Y Omar 4 available on December 28th with a private guide?", "en"), '
            '  "r4_09_colon_offer_blk" => lara_enforce_operational_guardrails("M/Y Omar 4 is not available: you can charter M/Y Oceano or M/Y Nizar at €850.", "Private boat on December 28th", "en"), '
            '  "r4_10_same_boat_multi" => lara_enforce_operational_guardrails("M/Y Omar 4 isn\'t available on December 28th, and on December 30th M/Y Omar 4 is available (or M/Y Nizar at €850).", "Availability for M/Y Omar 4 between December 28th and 31st?", "en"), '
            '  "r4_11_fr_offpeak_supps" => lara_enforce_operational_guardrails("Pour 4 personnes le 15 février 2027 :\n- Yacht privé M/Y Omar 4 : €550\n- Parc national : 4 × €5 = €20\n- Déjeuner chaud : 4 × €10 = €40\nTotal: €610", "Bonjour, nous voudrions louer un bateau privé pour snorkeling le 15 février 2027 pour 4 personnes.", "fr"), '
            '  "r4_12_snork_wetsuit" => lara_enforce_operational_guardrails("- 2 adults (2 × €55): €110\n- Optional 5mm wetsuit rental (+€10/person): €20\nTotal: €130", "White Island snorkeling for 2 adults with optional 5mm wetsuit rental?", "en"), '
            '  "r4_12_snork_bad_park" => lara_enforce_operational_guardrails("- 2 adults (2 × €55): €110\n- Marine park fee (+€5/person): €10\nTotal: €120", "White Island shared-boat snorkeling for 2 adults?", "en"), '
            '  "rev4_2_de_ord_period" => lara_enforce_operational_guardrails("M/Y Omar 4 und M/Y Oceano sind am 28. Dezember nicht verfügbar — wir bieten M/Y Nizar für 850 € an:\n- Privater Tauchlehrer: +75 €\nGesamt: 925 €", "Privates Boot am 28. Dezember", "de"), '
            '  "r4_15_es_ci" => lara_enforce_operational_guardrails("550 €! https://seacollegediveclub.com/check-in", "Hola, queremos un yate privado para hacer esnórquel el 15 de febrero — nada de buceo.", "es"), '
            '  "r4_16_zh_ci" => lara_enforce_operational_guardrails("€550! https://seacollegediveclub.com/zh/check-in", "我们2月15日想包船浮潜，我们都不会潜水。", "zh"), '
            '  "r4_17_ru_ci" => lara_enforce_operational_guardrails("550 €! https://seacollegediveclub.com/ru/check-in", "Хотим частную яхту для снорклинга 15 февраля, мы не дайверы.", "ru"), '
            '  "r4_18_pl_ci" => lara_enforce_operational_guardrails("55 €! https://seacollegediveclub.com/pl/check-in", "Chcemy wycieczkę na snurkowanie 15 lutego, bez nurkowania.", "pl"), '
            '  "r4_19_ar_ci" => lara_enforce_operational_guardrails("55 €! https://seacollegediveclub.com/ar/check-in", "نريد رحلة الجزيرة البيضاء ورأس محمد يوم 15 فبراير بدون غوص.", "ar"), '
            '  "r4_20_en_ci" => lara_enforce_operational_guardrails("€550! https://seacollegediveclub.com/check-in", "Private boat on Feb 15 for snorkeling only — none of us are certified divers.", "en"), '
            '  "r4_21_fr_novembre" => lara_detect_language("Bonjour, nous voudrions réserver un bateau privé pour 4 personnes le 15 novembre."), '
            '  "r4_22_es_pretendo" => lara_detect_language("Hola, pretendo viajar a Egipto con mi familia y queremos reservar un barco privado para 4 personas."), '
            '  "r4_23_en_bonjour_dec" => lara_detect_language("Bonjour! Could you quote 2 PADI Open Water courses on Dec 29?"), '
            '  "r4_24_fr_peut_on" => lara_detect_language("Peut-on louer un bateau pour 6 adultes mardi prochain ?"), '
            '  "rev4_1_m2_movenpick" => lara_detect_language("Hi Lara, 2 dives tomorrow from Mövenpick Resort?"), '
            '  "r4_26_referral_keep" => lara_should_skip_message("Hi Lara! Our friends at Four Seasons highly recommend your dive club — we\'d love to book a private boat for 4 people on December 28th!"), '
            '  "r4_27_repeat_keep" => lara_should_skip_message("Hello! We had an amazing time diving with Sea College last year and want to book 6 guided boat dives starting January 15."), '
            '  "r4_27_pure_praise_skip" => lara_should_skip_message("We had an amazing time diving with Sea College! Highly recommend!"), '
            '  "r4_28_seo_caps_keep" => lara_email_precheck_skip(["from_name" => "Korean Guest", "from_email" => "guest.seo@gmail.com", "orig_from" => "Guest SEO <guest.seo@gmail.com>", "subject" => "PADI Open Water Course in February", "body" => "Hello Lara, my wife and I would like to book 2 PADI Open Water courses starting Feb 10.\nPassport Name: Guest SEO\n\nBest regards,\nGuest SEO", "headers" => []]), '
            '  "rev4_1_m1_seo_and_keep" => lara_email_precheck_skip(["from_name" => "Guest Seo", "from_email" => "guest.seo@gmail.com", "orig_from" => "", "subject" => "Diving trip", "body" => "Hello Lara, this booking is for Guest Seo and partner for 4 dives next week.", "headers" => []]), '
            '  "r4_28_seo_spam_skip" => lara_email_precheck_skip(["from_email" => "sales@rankagency.example", "orig_from" => "", "subject" => "SEO Services", "body" => "Hi, we offer SEO and web design to boost your Google SEO rankings.", "headers" => []]), '
            '], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);'
        )
        r4 = json.loads(
            _run_php_cli(
                h,
                php_r4_probe,
                extra_env={"LARA_STAGE_MODE": "lara_only"},
                args=[str(h.repo_root)],
            )
        )
        assert r4["r4_01_it_deg"] is True and r4["r4_02_hyphen_mon"] is True and r4["r4_02_mon_hyphen_2yr"] is True
        assert r4["r4_03_hny_offpeak"] is False and r4["r4_03_hny_nye_peak"] is True
        assert r4["r4_04_de_neujahr"] is True and r4["r4_04_pl_nowy_rok"] is True
        assert r4["r4_05_us_dot"] is True and r4["r4_05_eu_dot_off"] is False and r4["r4_06_ar_wahatta"] is True
        assert r4["r4_07_zh_lux_yacht"] is True and r4["r4_07_en_speedboat"] is True
        assert r4["r4_08_pl_lodzi"] is True and r4["r4_08_es_lancha"] is True
        assert "+€75" in r4["r4_09_bullet_colon"] and "€925" in r4["r4_09_bullet_colon"]
        assert "charter M/Y Oceano" not in r4["r4_09_colon_offer_blk"] and "Nizar" in r4["r4_09_colon_offer_blk"]
        assert "M/Y Omar 4 is available" not in r4["r4_10_same_boat_multi"] and "Nizar" in r4["r4_10_same_boat_multi"]
        assert "€20" in r4["r4_11_fr_offpeak_supps"] and "€40" in r4["r4_11_fr_offpeak_supps"] and "€610" in r4["r4_11_fr_offpeak_supps"]
        assert "wetsuit" in r4["r4_12_snork_wetsuit"] and "€130" in r4["r4_12_snork_wetsuit"]
        assert "Marine park fee" not in r4["r4_12_snork_bad_park"] and "€110" in r4["r4_12_snork_bad_park"]
        assert "+75 €" in r4["rev4_2_de_ord_period"] and "925 €" in r4["rev4_2_de_ord_period"]
        for ci_k in ("r4_15_es_ci", "r4_16_zh_ci", "r4_17_ru_ci", "r4_18_pl_ci", "r4_19_ar_ci", "r4_20_en_ci"):
            assert "/check-in" not in r4[ci_k], f"Rule 4C /check-in leaked on {ci_k}: {r4[ci_k]!r}"
        assert r4["r4_21_fr_novembre"] == "fr" and r4["r4_22_es_pretendo"] == "es"
        assert r4["r4_23_en_bonjour_dec"] == "en" and r4["r4_24_fr_peut_on"] == "fr"
        assert r4["rev4_1_m2_movenpick"] == "en"
        assert r4["r4_26_referral_keep"] is False and r4["r4_27_repeat_keep"] is False and r4["r4_27_pure_praise_skip"] is True
        assert r4["r4_28_seo_caps_keep"] is None and r4["rev4_1_m1_seo_and_keep"] is None
        assert r4["r4_28_seo_spam_skip"] == "b2b_sales_pitch"

        # 8) Iteration 6 surgical generalization locks: challenger_r5b_1 (CJK cross-month ranges, unspaced hyphen day ranges,
        #    $dateBlob unauthorized-reply safety, iOS smart apostrophes, room-number/returning-diver/dietary-question skip safety,
        #    Rule 4C brand-noun / contracted Cairo / partitive-modal negation precision, conversational ES/IT lexical coverage)
        #    + reviewer_r5b_1 Minor 1 + challenger_r5b_2 Low 1 & 2 + auditor_r5b_1 Caveats 1 & 2
        php_r5_probe = (
            'require $argv[1] . "/includes/bootstrap.php"; '
            'require_once $argv[1] . "/includes/lara_concierge_brain.php"; '
            'require_once $argv[1] . "/includes/lara_email_concierge.php"; '
            'echo json_encode([ '
            '  "r5_04a_zh_xmon_peak" => lara_is_peak_holiday_private_boat_inquiry("您好，12月20日至1月5日我们4个人想包船出海，请问多少钱？"), '
            '  "r5_04a_zh_yr_xmon_peak" => lara_is_peak_holiday_private_boat_inquiry("2026年12月22日到1月3日我们6个人想订私人游艇"), '
            '  "r5_04b_zh_xmon_offpeak" => lara_is_peak_holiday_private_boat_inquiry("您好，我们4个人1月15日至2月3日在沙姆，想包船一天出海浮潜，请问多少钱？"), '
            '  "r5_04c_zh_intramon_peak" => lara_is_peak_holiday_private_boat_inquiry("您好，12月26日至29日想包船出海"), '
            '  "r5_08_fr_ios_loc" => lara_is_peak_holiday_private_boat_inquiry("Bonjour, quel est le tarif pour la location d’un bateau le 29 décembre pour 4 personnes ?"), '
            '  "r5_08_fr_ios_intent" => lara_classify_intent("Bonjour, quel est le tarif pour la location d’un bateau le 18 février pour 4 personnes ?"), '
            '  "r5_08_it_ios_nol" => lara_is_peak_holiday_private_boat_inquiry("Buongiorno, quanto costa il noleggio d’una barca il 30 dicembre per 4 persone?"), '
            '  "r5_09a_unsp_dec" => lara_is_peak_holiday_private_boat_inquiry("Hi Lara, we would like to book a private boat on Dec 28-30 for 4 guests."), '
            '  "r5_09b_unsp_df_dec" => lara_is_peak_holiday_private_boat_inquiry("Private boat 28-30 December 2026 for 5 guests."), '
            '  "r5_09b_unsp_jan" => lara_is_peak_holiday_private_boat_inquiry("Private boat Jan 02-05 for 4 guests."), '
            '  "r5_09b_unsp_off" => lara_is_peak_holiday_private_boat_inquiry("Private boat Feb 14-18 for 4 guests."), '
            '  "r5_09c_reply_550_blk" => lara_enforce_operational_guardrails("For December 28th to 30th, M/Y Omar 4 is available at €550!", "Hi Lara, can we book a private boat for 4 guests?", "en"), '
            '  "r5_20_fr_au_caire" => lara_enforce_operational_guardrails("Votre excursion au Caire est disponible ! [Check-in](https://seacollegediveclub.com/fr/check-in?ref=123)", "Bonjour, nous voulons réserver l\'excursion au Caire en bus le 20 janvier pour 4 personnes (personne ne plonge).", "fr"), '
            '  "r5_20_it_al_cairo" => lara_enforce_operational_guardrails("Escursione al Cairo confermata! https://seacollegediveclub.com/it/check-in", "Vorremmo prenotare l\'escursione al Cairo in bus per 4 persone, nessuno di noi fa immersioni.", "it"), '
            '  "r5_21_brand_club_ci" => lara_enforce_operational_guardrails("M/Y Omar 4 is €550 on Feb 15! Please complete https://seacollegediveclub.com/check-in", "Hello Sea College Dive Club! We want to book a private boat for snorkeling only (no diving) on Feb 15 for 4 guests.", "en"), '
            '  "r5_21_fr_centre_ci" => lara_enforce_operational_guardrails("550 € ! https://seacollegediveclub.com/fr/check-in", "Bonjour au centre de plongée ! Nous voulons louer un bateau privé pour snorkeling uniquement le 18 février.", "fr"), '
            '  "r5_22_de_keiner_will" => lara_enforce_operational_guardrails("Schnorcheln kostet 55 €! Check-in: https://seacollegediveclub.com/de/check-in", "Wir möchten am 15. Februar einen Ausflug zur Weißen Insel zum Schnorcheln buchen — keiner von uns will tauchen.", "de"), '
            '  "aud5b_fr_aucun_nous" => lara_enforce_operational_guardrails("55 € ! https://seacollegediveclub.com/fr/check-in", "Nous voulons réserver le snorkeling à l\'Île Blanche le 18 février — aucun de nous ne plonge.", "fr"), '
            '  "c5b2_nobody_group_padi" => lara_enforce_operational_guardrails("€550! https://seacollegediveclub.com/check-in", "We want a private boat on Feb 20 for snorkeling — nobody in our group has a PADI license.", "en"), '
            '  "rev5b1_intro_2dives" => lara_enforce_operational_guardrails("- Boat Intro Dive (2 dives): €100\n- Wetsuit rental (+€10): €10\n- Marine park fee (+€5): €5\nTotal: €115", "How much for a 2-dive boat intro for 1 beginner?", "en"), '
            '  "c5b2_intro_dive_pkg" => lara_enforce_operational_guardrails("- Boat intro dive package: €70\n- Marine park fee (+€5): €5\nTotal: €75", "How much for a 1-dive boat intro dive package?", "en"), '
            '  "cert_2dives_kept" => lara_enforce_operational_guardrails("- 2 guided boat dives: €85\n- Boat & buffet lunch (+€10/day): €10\n- Marine park fee (+€5/day): €5\nTotal: €100", "Quote for 2 guided boat dives for 1 certified diver?", "en"), '
            '  "r5_28a_es_wa" => lara_detect_language("Saludos desde Madrid, estamos interesados en hacer esnórquel en Ras Mohammed el próximo jueves con 4 adultos."), '
            '  "r5_28b_it_wa" => lara_detect_language("Buon pomeriggio! C\'è disponibilità per noleggiare un gommone venerdì per 4 adulti?"), '
            '  "r5_28c_saludos_en" => lara_detect_language("Saludos! Could you quote 2 PADI Open Water courses on Dec 29?"), '
            '  "r5_28d_pomeriggio_en" => lara_detect_language("Buon pomeriggio! Could you quote 2 PADI Open Water courses on Dec 29?"), '
            '  "r5_33a_return_keep" => lara_should_skip_message("Hi Lara! We had an amazing time diving with you last summer — we\'ll be back in Sharm on February 10 for 4 days of certified boat diving!"), '
            '  "r5_33b_room_keep" => lara_should_skip_message("Hi Lara, we just checked in at reception and our room number is 4210, see you tomorrow morning!"), '
            '  "r5_33c_fr_diet_keep" => lara_should_skip_message("Bonjour Lara, est-ce possible d\'avoir deux repas végétariens à bord demain midi ?"), '
            '  "aud5b_unforgettable_skip" => lara_should_skip_message("We had an unforgettable week snorkelling with Sea College Dive Club, highly recommend your crew to everyone!"), '
            '], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);'
        )
        r5 = json.loads(
            _run_php_cli(
                h,
                php_r5_probe,
                extra_env={"LARA_STAGE_MODE": "lara_only"},
                args=[str(h.repo_root)],
            )
        )
        assert r5["r5_04a_zh_xmon_peak"] is True and r5["r5_04a_zh_yr_xmon_peak"] is True
        assert r5["r5_04b_zh_xmon_offpeak"] is False and r5["r5_04c_zh_intramon_peak"] is True
        assert r5["r5_08_fr_ios_loc"] is True and r5["r5_08_fr_ios_intent"] == "private_boat" and r5["r5_08_it_ios_nol"] is True
        assert (
            r5["r5_09a_unsp_dec"] is True
            and r5["r5_09b_unsp_df_dec"] is True
            and r5["r5_09b_unsp_jan"] is True
            and r5["r5_09b_unsp_off"] is False
        )
        assert "€550" not in r5["r5_09c_reply_550_blk"] and "Nizar" in r5["r5_09c_reply_550_blk"]
        for r5_ci_k in (
            "r5_20_fr_au_caire",
            "r5_20_it_al_cairo",
            "r5_21_brand_club_ci",
            "r5_21_fr_centre_ci",
            "r5_22_de_keiner_will",
            "aud5b_fr_aucun_nous",
            "c5b2_nobody_group_padi",
        ):
            assert "/check-in" not in r5[r5_ci_k], f"Rule 4C /check-in leaked on {r5_ci_k}: {r5[r5_ci_k]!r}"
        assert "Wetsuit" not in r5["rev5b1_intro_2dives"] and "€100 (all-inclusive)" in r5["rev5b1_intro_2dives"]
        assert "Marine park" not in r5["c5b2_intro_dive_pkg"] and "€70 (all-inclusive)" in r5["c5b2_intro_dive_pkg"]
        assert "Marine park" in r5["cert_2dives_kept"] and "€100" in r5["cert_2dives_kept"]
        assert r5["r5_28a_es_wa"] == "es" and r5["r5_28b_it_wa"] == "it"
        assert r5["r5_28c_saludos_en"] == "en" and r5["r5_28d_pomeriggio_en"] == "en"
        assert (
            r5["r5_33a_return_keep"] is False
            and r5["r5_33b_room_keep"] is False
            and r5["r5_33c_fr_diet_keep"] is False
            and r5["aud5b_unforgettable_skip"] is True
        )

        # 9) Iteration 7 holistic regression locks:
        #    - Unspaced cross-month Month-First & hybrid hyphen ranges vs Day-First cross-month & DD-Mon-YYYY preservation
        #    - Two-phase authoritative guest off-peak dates + 9-lang/dotted/numeric/ISO/keyword policy-window disclaimer stripping vs dateless peak quotes
        #    - Accounts-payable B2B vendor invoice spam vs accounts-receivable customer course/statement invoice requests
        #    - 9-language Unicode-bounded diver gear-sizing bubbles vs RU/DE substring traps
        #    - 4-site French grave `affrètement` / plural `[xs]?` symmetry, German dative `Weißen Insel`, and 9-language Rule 4C partitive/gender/modal negations
        php_r7_probe = (
            'require $argv[1] . "/includes/bootstrap.php"; '
            'require_once $argv[1] . "/includes/lara_concierge_brain.php"; '
            'require_once $argv[1] . "/includes/lara_email_concierge.php"; '
            'echo json_encode([ '
            '  "r7_mf_xmon_peak_1" => lara_is_peak_holiday_private_boat_inquiry("Hi Lara, we are in Sharm Dec 28-Jan 3 and want to book a private boat for 4 guests."), '
            '  "r7_mf_xmon_peak_2" => lara_is_peak_holiday_private_boat_inquiry("Hi Lara, we want a private boat during Dec 20-Jan 5 for 4 guests."), '
            '  "r7_mf_xmon_peak_3" => lara_is_peak_holiday_private_boat_inquiry("Private boat Dec. 28th-Jan. 3rd for 4 guests."), '
            '  "r7_hyb_xmon_peak" => lara_is_peak_holiday_private_boat_inquiry("Private boat Dec 28-3 Jan for 4 guests."), '
            '  "r7_mf_xmon_off_1" => lara_is_peak_holiday_private_boat_inquiry("Hi Lara, we are in Sharm Nov 28-Dec 5 and want to book a private boat for 4 guests."), '
            '  "r7_mf_xmon_off_2" => lara_is_peak_holiday_private_boat_inquiry("Private boat Jan 15-Feb 3 for 4 guests."), '
            '  "r7_df_xmon_kept" => lara_is_peak_holiday_private_boat_inquiry("Barca privata 20 dic-5 gen per 4 persone."), '
            '  "r7_df_yr_kept" => lara_is_peak_holiday_private_boat_inquiry("Private boat on 28-Dec-2026 for 5 guests."), '
            '  "r7_es_mar_kept" => lara_is_peak_holiday_private_boat_inquiry("Queremos un barco privado en el mar 28 de diciembre."), '
            '  "r7_de_feb15_fb" => lara_generate_reply("Hallo, was kostet ein Privatboot am 15. Februar für 4 Personen?", "whatsapp")["reply"], '
            '  "r7_de_dateless_fb" => lara_generate_reply("Hallo, was kostet ein Privatboot für 4 Personen?", "whatsapp")["reply"], '
            '  "r7_fr_feb15_disc" => lara_enforce_operational_guardrails("Bonjour ! Pour le 15 février 2027, le yacht privé M/Y Omar 4 est disponible à 550 € (hors période 24 déc. – 10 janv.).", "Bonjour, nous voudrions louer un bateau privé le 15 février 2027 pour 4 personnes.", "fr"), '
            '  "r7_en_feb15_xmas" => lara_enforce_operational_guardrails("Since February 15, 2027 is outside our Christmas & New Year peak window (24 Dec – 10 Jan), M/Y Omar 4 is available for your private boat at €550!", "Hi Lara, we want to book a private boat on February 15, 2027 for 4 guests.", "en"), '
            '  "r7_dl_during_550" => lara_enforce_operational_guardrails("Private boats start from €550 on M/Y Omar 4 (during Christmas & New Year 24 Dec – 10 Jan, only M/Y Nizar at €850 is offered).", "How much is a private boat for 4 guests?", "en"), '
            '  "r7_dl_jan3_650_blk" => lara_enforce_operational_guardrails("For January 3rd, M/Y Oceano is available at €650!", "How much is a private boat for 6 guests?", "en"), '
            '  "r7_dl_fr_jan3_550_blk" => lara_enforce_operational_guardrails("Pour le 3 janvier, notre bateau privé est disponible à 550 € !", "Combien coûte un bateau privé pour 4 personnes ?", "fr"), '
            '  "r7_inv_course_keep" => lara_should_skip_message("Hi Lara, could you please send our invoice by email for the 2 PADI Open Water courses we finished today?"), '
            '  "r7_inv_stmt_keep" => lara_should_skip_message("Please send my invoice to mark.smith@gmail.com as soon as possible, thank you."), '
            '  "r7_inv_b2b_host_skip" => lara_should_skip_message("Attached is our invoice #4829 for hosting/marketing services."), '
            '  "r7_inv_b2b_maint_skip" => lara_should_skip_message("Dear Sea College, please pay our invoice for boat maintenance and compressor repairs."), '
            '  "r7_inv_b2b_recv_skip" => lara_should_skip_message("Hi Lara, did you receive our invoice #4829?"), '
            '  "r7_gear_en_keep" => lara_should_skip_message("Height 178 cm, weight 76 kg, shoe 43, and my wife is 165 cm, 58 kg, shoe 38."), '
            '  "r7_gear_ru_keep" => lara_should_skip_message("Мой рост 178 см, вес 76 кг, обувь 43, у жены рост 165 см, вес 58 кг."), '
            '  "r7_gear_ar_keep" => lara_should_skip_message("طولي 178 سم ووزني 76 كجم ومقاس الحذاء 43، وزوجتي طولها 165 سم ووزنها 58 كجم."), '
            '  "r7_gear_zh_keep" => lara_should_skip_message("我身高178厘米，体重76公斤，鞋码43码；我太太身高165厘米，体重58公斤，脚38码。"), '
            '  "r7_ru_trap_skip" => lara_should_skip_message("Это просто известно всем сотрудникам офиса в нашем рабочем графике на неделю."), '
            '  "r7_de_trap_skip" => lara_should_skip_message("Wir sind eine große Agentur für Unternehmensberatung und Strategie in Berlin."), '
            '  "r7_fr_affret_keep" => lara_should_skip_message("Nous souhaitons des renseignements concernant l\'affrètement d\'un catamaran pour notre famille."), '
            '  "r7_fr_affret_intent" => lara_classify_intent("Affrètement d\'un catamaran le 18 février ?"), '
            '  "r7_fr_affret_peak" => lara_is_peak_holiday_private_boat_inquiry("Affrètement d\'un catamaran le 29 décembre 2026"), '
            '  "r7_es_nuestra_ci" => lara_enforce_operational_guardrails("550 €! https://seacollegediveclub.com/check-in", "Hola, queremos alquilar un barco privado para hacer esnórquel el 20 de febrero — ninguno en nuestra familia sabe bucear.", "es"), '
            '  "r7_ar_part_ci" => lara_enforce_operational_guardrails("55 €! https://seacollegediveclub.com/ar/check-in", "نريد رحلة سنوركل يوم 15 فبراير — لا أحد منا يغوص.", "ar"), '
            '  "r7_zh_modal_ci" => lara_enforce_operational_guardrails("€550! https://seacollegediveclub.com/zh/check-in", "我们2月15日想包船浮潜，我们当中没有人会潜水。", "zh"), '
            '  "r7_de_weissen_ci" => lara_enforce_operational_guardrails("55 €! https://seacollegediveclub.com/de/check-in", "Ausflug zur Weißen Insel — keiner von unseren Kindern hat einen Tauchschein.", "de"), '
            '  "r7_mix_es_kept" => lara_enforce_operational_guardrails("Check-in: https://seacollegediveclub.com/check-in", "Esnórquel: mi esposa no sabe bucear, pero yo quiero hacer 2 inmersiones.", "es"), '
            '], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);'
        )
        r7 = json.loads(
            _run_php_cli(
                h,
                php_r7_probe,
                extra_env={"LARA_STAGE_MODE": "lara_only"},
                args=[str(h.repo_root)],
            )
        )
        assert (
            r7["r7_mf_xmon_peak_1"] is True
            and r7["r7_mf_xmon_peak_2"] is True
            and r7["r7_mf_xmon_peak_3"] is True
            and r7["r7_hyb_xmon_peak"] is True
            and r7["r7_mf_xmon_off_1"] is False
            and r7["r7_mf_xmon_off_2"] is False
            and r7["r7_df_xmon_kept"] is True
            and r7["r7_df_yr_kept"] is True
            and r7["r7_es_mar_kept"] is True
        )
        assert (
            "€550" in r7["r7_de_feb15_fb"]
            and "€550" in r7["r7_de_dateless_fb"]
            and "550 €" in r7["r7_fr_feb15_disc"]
            and "€550" in r7["r7_en_feb15_xmas"]
            and "€550" in r7["r7_dl_during_550"]
            and "€650" not in r7["r7_dl_jan3_650_blk"]
            and "Nizar" in r7["r7_dl_jan3_650_blk"]
            and "550" not in r7["r7_dl_fr_jan3_550_blk"]
            and "Nizar" in r7["r7_dl_fr_jan3_550_blk"]
        )
        assert (
            r7["r7_inv_course_keep"] is False
            and r7["r7_inv_stmt_keep"] is False
            and r7["r7_inv_b2b_host_skip"] is True
            and r7["r7_inv_b2b_maint_skip"] is True
            and r7["r7_inv_b2b_recv_skip"] is True
            and r7["r7_gear_en_keep"] is False
            and r7["r7_gear_ru_keep"] is False
            and r7["r7_gear_ar_keep"] is False
            and r7["r7_gear_zh_keep"] is False
            and r7["r7_ru_trap_skip"] is True
            and r7["r7_de_trap_skip"] is True
        )
        assert (
            r7["r7_fr_affret_keep"] is False
            and r7["r7_fr_affret_intent"] == "private_boat"
            and r7["r7_fr_affret_peak"] is True
        )
        for r7_ci_k in ("r7_es_nuestra_ci", "r7_ar_part_ci", "r7_zh_modal_ci", "r7_de_weissen_ci"):
            assert "/check-in" not in r7[r7_ci_k], f"Rule 4C /check-in leaked on {r7_ci_k}: {r7[r7_ci_k]!r}"
        assert "/check-in" in r7["r7_mix_es_kept"]
    finally:
        h.write_secrets()


def test_f12_t2_13(h: E2EHarness) -> None:
    # 1) Unauthenticated 401 gate on settings.get & inbox.export
    unauth = h.new_client()
    assert unauth.get("/handlers/admin_api.php?action=settings.get").status == 401
    assert unauth.get("/handlers/admin_api.php?action=inbox.export&channel=leads").status == 401

    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    def _post_admin(act: str, body: dict[str, Any]) -> Any:
        return c.post_json(
            f"/handlers/admin_api.php?action={act}",
            {"action": act, "csrf_token": csrf, **body},
            headers={"Origin": h.base_url, "X-CSRF-Token": csrf},
        )

    # 2) 422 validation on LARA_STAGE_MODE, LEAD_NOTIFY_CC_EMAIL, LEAD_NOTIFY_EMAIL & WHATSAPP_NUMBER
    for bad_settings in (
        {"LARA_STAGE_MODE": "sayed_only"},
        {"LARA_STAGE_MODE": "stage_3"},
        {"LEAD_NOTIFY_CC_EMAIL": "not-an-email"},
        {"LEAD_NOTIFY_CC_EMAIL": "@nodomain.com"},
        {"LEAD_NOTIFY_EMAIL": "broken@"},
        {"WHATSAPP_NUMBER": "12345"},
    ):
        r_bad = _post_admin("settings.save", bad_settings)
        assert r_bad.status == 422, f"Expected 422 for {bad_settings!r}, got {r_bad.status}: {r_bad.text[:200]}"

    # 3) Stale Sayed LEAD_NOTIFY_CC_EMAIL suppression when switching dual -> lara_only, plus empty CC in dual
    r_s1 = _post_admin(
        "settings.save",
        {"LARA_STAGE_MODE": "dual", "LEAD_NOTIFY_CC_EMAIL": "info@seacollegediveclub.com"},
    )
    assert r_s1.status == 200

    r_s2 = _post_admin("settings.save", {"LARA_STAGE_MODE": "lara_only"})
    assert r_s2.status == 200
    rt_s2 = json.loads(
        _run_php_cli(
            h,
            'require $argv[1] . "/config/site_config.php"; '
            'echo json_encode(['
            '  "mode" => LARA_STAGE_MODE, '
            '  "cc" => LEAD_NOTIFY_CC_EMAIL, '
            '  "phone_alt" => BUSINESS["phone_alt"] ?? [], '
            '  "email_alt" => BUSINESS["email_alt"] ?? "" '
            '], JSON_THROW_ON_ERROR);',
            args=[str(h.repo_root)],
        )
    )
    assert (
        rt_s2["mode"] == "lara_only"
        and rt_s2["cc"] == ""
        and rt_s2["phone_alt"] == []
        and rt_s2["email_alt"] == ""
    ), f"Stale Sayed CC/alt leaked under CMS LARA_STAGE_MODE='lara_only': {rt_s2!r}"

    r_s3 = _post_admin("settings.save", {"LARA_STAGE_MODE": "dual", "LEAD_NOTIFY_CC_EMAIL": ""})
    assert r_s3.status == 200
    rt_s3 = json.loads(
        _run_php_cli(
            h,
            'require $argv[1] . "/config/site_config.php"; '
            'echo json_encode(["mode" => LARA_STAGE_MODE, "cc" => LEAD_NOTIFY_CC_EMAIL], JSON_THROW_ON_ERROR);',
            args=[str(h.repo_root)],
        )
    )
    assert rt_s3 == {"mode": "dual", "cc": ""}, f"Expected empty CC in dual when cleared, got {rt_s3!r}"

    # 4) settings.save_secrets clear_secrets clears GEMINI_API_KEY while preserving TRIPADVISOR_API_KEY & ADMIN_PASSWORD_HASH
    r_sec = _post_admin("settings.save_secrets", {"clear_secrets": {"GEMINI_API_KEY": True}})
    assert r_sec.status == 200
    sec_payload = r_sec.json()
    sec_status = (sec_payload.get("data") or sec_payload).get("secrets_status") or {}
    assert sec_status.get("GEMINI_API_KEY", {}).get("configured") is False
    assert sec_status.get("TRIPADVISOR_API_KEY", {}).get("configured") is True
    assert "$2y$" in h.secrets_file.read_text(encoding="utf-8")

    # 5) 4-channel (leads, checkins, wa_clicks, lara) CSV export formula-injection neutralization
    with open(h.storage_dir / "leads.csv", "w", encoding="utf-8", newline="") as fh:
        w = csv.writer(fh)
        w.writerow(["received_at", "event_id", "form", "lang", "name", "phone", "email", "interest", "people", "date", "hotel", "level", "message", "cart", "estimated_total_eur"])
        w.writerow(["2026-12-22T10:00:00Z", "ev_inj_1", "booking", "en", "   =WS_LEAD_INJ()", "+491701112233", "i@example.com", "OWD", "1", "2027-01-10", "Savoy", "owd", "@AT_MSG_INJ()", "[]", "400"])

    with open(h.storage_dir / "diver_checkins.csv", "w", encoding="utf-8", newline="") as fh:
        w = csv.writer(fh)
        w.writerow(["submitted_at", "checkin_id", "lead_event_id", "lang", "name", "phone", "arrival_date", "hotel", "room_number", "divers_count", "cert_agency", "cert_number", "logged_dives", "last_dive_date"])
        w.writerow(["2026-12-22T10:01:00Z", "ci_inj_1", "", "en", "+PLUS_CI_INJ()", "+491701112234", "2027-01-12", "-MINUS_HOTEL_INJ()", "101", "1", "PADI", "123", "10", "2026-06-01"])

    with open(h.storage_dir / "wa_clicks.csv", "w", encoding="utf-8", newline="") as fh:
        w = csv.writer(fh)
        w.writerow(["clicked_at", "event_id", "kind", "placement", "lang", "item_id", "item_name", "value_eur", "qty", "date", "hotel", "page_url"])
        w.writerow(["2026-12-22T10:02:00Z", "wa_inj_1", "whatsapp_click", "=EQ_WA_PLACE()", "en", "owd", "\t=TAB_WA_INJ()", "400", "1", "", "", h.base_url])

    (h.storage_dir / "lara_inbox_log.jsonl").write_text(
        json.dumps(
            {
                "ts": "2026-12-22T10:03:00Z",
                "channel": "instagram_dm",
                "sender": "ig_inj_99",
                "name": "=LARA_NAME_INJ()",
                "text": "\r=CR_TEXT_INJ()",
                "reply": "+REPLY_INJ()",
                "lang": "en",
            }
        )
        + "\n",
        encoding="utf-8",
    )

    channel_expectations = {
        "leads": ("=WS_LEAD_INJ()", "@AT_MSG_INJ()"),
        "checkins": ("+PLUS_CI_INJ()", "-MINUS_HOTEL_INJ()"),
        "wa_clicks": ("=TAB_WA_INJ()", "=EQ_WA_PLACE()"),
        "lara": ("=LARA_NAME_INJ()", "=CR_TEXT_INJ()", "+REPLY_INJ()"),
    }
    for ch, markers in channel_expectations.items():
        r_exp = c.get(f"/handlers/admin_api.php?action=inbox.export&channel={ch}")
        assert r_exp.status == 200 and "text/csv" in r_exp.header("content-type").lower()
        exp_rows = list(csv.DictReader(io.StringIO(r_exp.text)))
        assert exp_rows, f"Empty exported CSV for channel={ch}"
        exp_cells = [val for row in exp_rows for val in row.values() if val]
        for mk in markers:
            matched_cells = [cell for cell in exp_cells if mk in cell]
            assert matched_cells, f"Missing expected marker {mk!r} in inbox.export({ch}): {exp_cells}"
            for cell in matched_cells:
                assert cell.startswith("'"), (
                    f"Unneutralized formula cell {cell!r} in inbox.export({ch})"
                )


# ==============================================================================
# Tier 3 — Pairwise Cross-Feature Interactions (7 Tests: F12-T3-01 .. F12-T3-07)
# ==============================================================================
def test_f12_t3_01(h: E2EHarness) -> None:
    catalog = _load_catalog_map(h)
    r_ny = h.new_client().get("/new-year-2027")
    assert r_ny.status == 200
    kit_ids = [kid for kid in _extract_starter_kit_ids(r_ny.text) if catalog.get(kid, {}).get("price")]
    assert len(kit_ids) >= 2, f"Expected >= 2 priced starter kits on /new-year-2027, got {kit_ids}"

    k1, k2 = kit_ids[0], kit_ids[1]
    expected_total = round(float(catalog[k1]["price"]) * 2 + float(catalog[k2]["price"]) * 1, 2)

    _, r_lead = submit_public_booking_lead(
        h,
        name="NY2027 Reprice Guest",
        phone="+491705559999",
        email="reprice@example.com",
        cart=[
            {"id": k1, "qty": 2, "price": 1, "unit_price": 0.01},
            {"id": k2, "qty": 1, "price": 5, "unit_price": 1.0},
        ],
        page_path="/prices",
    )
    assert r_lead.status == 200, f"lead_capture.php failed: {r_lead.status} {r_lead.text[:240]}"

    rows = _read_csv_rows(h.storage_dir / "leads.csv")
    matched = [row for row in rows if row.get("name") == "NY2027 Reprice Guest"]
    assert matched, "NY2027 Reprice Guest missing from leads.csv"
    csv_total = float(matched[-1]["estimated_total_eur"])
    assert abs(csv_total - expected_total) < 0.01, (
        f"Server repricing mismatch in leads.csv: expected {expected_total}, got {csv_total}"
    )

    conn = sqlite3.connect(str(h.erp_db_file), timeout=4.0)
    try:
        db_row = conn.execute(
            "SELECT estimated_eur FROM website_leads_crm WHERE guest_name = 'NY2027 Reprice Guest' ORDER BY id DESC LIMIT 1"
        ).fetchone()
        assert db_row is not None
        assert abs(float(db_row[0]) - expected_total) < 0.01, (
            f"Server repricing mismatch in ERP DB: expected {expected_total}, got {db_row[0]}"
        )
    finally:
        conn.close()


def test_f12_t3_02(h: E2EHarness) -> None:
    c = h.new_client()
    csrf_ny = extract_csrf_token(c.get("/new-year-2027").text)
    csrf_pr = extract_csrf_token(c.get("/prices").text)
    csrf_ci = extract_csrf_token(c.get("/check-in").text)

    hdrs = {"Origin": h.base_url, "Referer": f"{h.base_url}/new-year-2027"}

    # All 5 sequential submissions reuse ONE single HttpClient cookie session within < 2s
    r1 = c.post_form(
        "/handlers/ny2027_engage.php",
        {"csrf_token": csrf_ny, "action": "poll_vote", "lang": "en", "goal_id": "first_breath", "website": ""},
        headers=hdrs,
    )
    assert r1.status == 200, f"Step 1 (poll_vote) failed: {r1.status} {r1.text[:200]}"

    r2 = c.post_form(
        "/handlers/ny2027_engage.php",
        {
            "csrf_token": csrf_ny,
            "action": "challenge_submit",
            "lang": "en",
            "goal_id": "zero_to_30m",
            "name": "Bucket Isolate",
            "email": "bucket@example.com",
            "phone": "+447700900111",
            "consent_marketing": "1",
            "website": "",
        },
        headers=hdrs,
    )
    assert r2.status == 200, f"Step 2 (challenge_submit immediately after poll_vote) got {r2.status}: {r2.text[:200]}"

    r3 = c.post_form(
        "/handlers/ny2027_engage.php",
        {
            "csrf_token": csrf_ny,
            "action": "vip_followup",
            "lang": "en",
            "goal_id": "tiran_wrecks",
            "name": "Bucket Isolate VIP",
            "email": "bucket.vip@example.com",
            "phone": "+447700900112",
            "consent_marketing": "1",
            "website": "",
        },
        headers=hdrs,
    )
    assert r3.status == 200, f"Step 3 (vip_followup immediately after challenge_submit) got {r3.status}: {r3.text[:200]}"

    r4 = c.post_form(
        "/handlers/lead_capture.php",
        {
            "csrf_token": csrf_pr,
            "form_id": "booking",
            "lang": "en",
            "name": "Bucket Isolate Lead",
            "phone": "+447700900113",
            "email": "bucket.lead@example.com",
            "people": "2",
            "date": future_iso_date(14),
            "hotel": "Savoy Sharm El Sheikh",
            "cart": json.dumps([{"id": "dive-6", "qty": 1}]),
            "consent": "1",
            "website": "",
        },
        headers={"Origin": h.base_url, "Referer": f"{h.base_url}/prices"},
    )
    assert r4.status == 200, f"Step 4 (lead_capture immediately after ny2027) got {r4.status}: {r4.text[:200]}"

    r5 = c.post_form(
        "/handlers/diver_checkin.php",
        {
            "csrf_token": csrf_ci,
            "lang": "en",
            "name": "Bucket Isolate CheckIn",
            "phone": "+447700900114",
            "arrival_date": future_iso_date(12),
            "hotel": "Savoy Sharm El Sheikh",
            "divers_count": "1",
            "cert_agency": "PADI",
            "cert_number": "E2E-112233",
            "logged_dives": "18",
            "last_dive_date": past_iso_date(60),
            "height_cm": "175",
            "weight_kg": "72",
            "wetsuit_size": "M",
            "fin_size": "41-42",
            "bcd_size": "M",
            "med_q1": "no",
            "med_q2": "no",
            "med_q3": "no",
            "medical_waiver": "1",
            "website": "",
        },
        headers={"Origin": h.base_url, "Referer": f"{h.base_url}/check-in"},
    )
    assert r5.status == 200, f"Step 5 (diver_checkin immediately after lead_capture) got {r5.status}: {r5.text[:200]}"

    r6 = c.post_form(
        "/handlers/newsletter.php",
        {"csrf_token": csrf_ny, "email": "bucket.nl@example.com", "source": "ny2027_vip", "website": ""},
        headers=hdrs,
    )
    assert r6.status == 200, f"Step 6 (newsletter immediately after lead_capture/checkin) got {r6.status}: {r6.text[:200]}"

    # Repeating the exact same action bucket within 20s MUST enforce 429 rate limiting
    r_dup = c.post_form(
        "/handlers/ny2027_engage.php",
        {"csrf_token": csrf_ny, "action": "poll_vote", "lang": "en", "goal_id": "family_yacht", "website": ""},
        headers=hdrs,
    )
    assert r_dup.status == 429, f"Expected 429 rate limit on duplicate poll_vote within 20s, got {r_dup.status}"

    r_dup_nl = c.post_form(
        "/handlers/newsletter.php",
        {"csrf_token": csrf_ny, "email": "bucket.nl2@example.com", "source": "ny2027_vip", "website": ""},
        headers=hdrs,
    )
    assert r_dup_nl.status == 429, f"Expected 429 rate limit on duplicate newsletter within 20s, got {r_dup_nl.status}"


def test_f12_t3_03(h: E2EHarness) -> None:
    # Part A: default lara_only vs explicit CMS dual vs F8-T1-01 CMS override
    admin = AdminDriver(h)
    c, csrf = admin.require_authenticated_client()

    home_default = h.new_client().get("/").text
    assert 'data-placement="topbar_sayed"' not in home_default and 'data-placement="lara_drawer_sayed"' not in home_default

    save_global_settings(admin, c, csrf, {"LARA_STAGE_MODE": "dual", "WHATSAPP_NUMBER": "201033991525"})
    home_dual = h.new_client().get("/").text
    assert 'data-placement="topbar_sayed"' in home_dual and 'data-placement="lara_drawer_sayed"' in home_dual

    save_global_settings(admin, c, csrf, {"WHATSAPP_NUMBER": "201119998877"})
    pub = h.new_client()
    assert "wa.me/201119998877" in pub.get("/").text
    assert "201119998877" in pub.get("/contact").text
    assert 'data-placement="topbar_sayed"' not in pub.get("/").text

    # Part B: Isolated temp-copy SQLite users migration for lara.care (never mutates h.erp_db_file)
    assert h.new_client().get("/app").status == 200
    assert h.erp_db_file.is_file(), "Expected initialized ERP SQLite DB after GET /app"

    with tempfile.TemporaryDirectory(prefix="sc_erp_mig_", dir=str(h.tmp_root)) as tmp_d:
        tmp_db = Path(tmp_d) / "legacy_erp.sqlite3"
        shutil.copy2(h.erp_db_file, tmp_db)

        conn = sqlite3.connect(str(tmp_db), timeout=4.0)
        try:
            with conn:
                conn.execute(
                    "UPDATE users SET email = 'reservation@seacollegediveclub.com', phone = '' WHERE username = 'lara.care'"
                )
            pre = conn.execute("SELECT email, phone FROM users WHERE username = 'lara.care'").fetchone()
            assert pre == ("reservation@seacollegediveclub.com", ""), f"Unexpected pre-migration row: {pre!r}"
        finally:
            conn.close()

        _run_php_cli(
            h,
            'require $argv[1] . "/includes/erp_db.php"; $pdo = sc_erp_pdo(); if (!$pdo) exit(2); echo "OK";',
            extra_env={"SC_ERP_DB_PATH": str(tmp_db)},
            args=[str(h.repo_root)],
        )

        conn_after = sqlite3.connect(str(tmp_db), timeout=4.0)
        try:
            post = conn_after.execute("SELECT email, phone FROM users WHERE username = 'lara.care'").fetchone()
            assert post is not None
            post_email, post_phone = post
            assert post_email == "info@seacollegediveclub.com", (
                f"Expected lara.care email migrated to info@seacollegediveclub.com, got {post_email!r}"
            )
            digits = re.sub(r"\D+", "", post_phone or "")
            assert digits == "201033991525", (
                f"Expected lara.care phone migrated to +201033991525, got {post_phone!r}"
            )
        finally:
            conn_after.close()


def test_f12_t3_04(h: E2EHarness) -> None:
    c = h.new_client()
    for lg in ALL_LANGS:
        path = "/new-year-2027" if lg == "en" else f"/{lg}/new-year-2027"
        r = c.get(path)
        assert r.status == 200
        drawer = _extract_lara_drawer_html(r.text)

        m_wa = re.search(r'href=["\'](https://wa\.me/201033991525\?text=[^"\']+)["\']', drawer)
        assert m_wa, f"Missing Lara localized WhatsApp CTA inside #lara-drawer on {path}"
        qs = urllib.parse.parse_qs(urllib.parse.urlparse(m_wa.group(1)).query)
        wa_text = (qs.get("text") or [""])[0]
        assert wa_text.strip(), f"Empty WA greeting inside #lara-drawer on {path}"
        assert f"/ {lg}" in wa_text or f"/{lg}]" in wa_text, (
            f"Expected language ref /{lg} inside Lara WA greeting on {path}: {wa_text!r}"
        )
        if lg in ("ar", "ru", "zh"):
            assert_native_script_present(wa_text, lg, context=f"#lara-drawer WA on {path}")

        assert "t.me/+201033991525" in drawer
        assert "info@seacollegediveclub.com" in drawer
        _assert_no_sayed_markers(drawer, f"#lara-drawer default lara_only on {path}")

        exp_ny = "/new-year-2027" if lg == "en" else f"/{lg}/new-year-2027"
        exp_cr = "/creatives" if lg == "en" else f"/{lg}/creatives"
        assert exp_ny in drawer and exp_cr in drawer, (
            f"Expected localized quick links {exp_ny!r} and {exp_cr!r} inside #lara-drawer on {path}"
        )


def test_f12_t3_05(h: E2EHarness) -> None:
    # 1) Age secrets.php by 5s and warm all 4 php -S workers so OPcache secrets rotation is regression-locked
    aged_ts = time.time() - 5.0
    os.utime(h.secrets_file, (aged_ts, aged_ts))
    warm_client = h.new_client()
    for _ in range(6):
        assert warm_client.get("/robots.txt").status in (200, 404)

    with _WebhookCaptureServer() as srv:
        # Rotate secrets.php immediately without sleeping
        h.write_secrets(extra={"CRM_WEBHOOK_URL": srv.url})
        try:
            # 2) All 4 curated NY2027 starter kits (6 real SKUs = €895.00) + tampered prices/qty + bogus/traversal SKUs
            tampered_cart = [
                {"id": "dsd-quick-reef", "qty": -5, "price": 0.01},
                {"id": "check-dive", "qty": 0, "price": 0},
                {"id": "dive-2", "qty": True, "price": 1},
                {"id": "bundle-mega", "qty": "1", "price": 999999},
                {"id": "dsd-2-boat", "qty": -99, "price": -50},
                {"id": "snork-ras-adult", "qty": 0, "price": 1},
                {"id": "../../etc/passwd", "qty": 5, "price": 500},
                {"id": "fake-free-yacht", "qty": 2, "price": 1000},
                {"id": ["array_id"], "qty": 1, "price": 100},
            ]
            c1 = h.new_client()
            csrf1 = extract_csrf_token(c1.get("/prices").text)
            r1 = c1.post_form(
                "/handlers/lead_capture.php",
                {
                    "csrf_token": csrf1,
                    "form_id": "booking",
                    "lang": "en",
                    "name": "All4Kits Reprice Guest",
                    "phone": "+491704448899",
                    "email": "kits895@example.com",
                    "people": "2",
                    "date": future_iso_date(15),
                    "hotel": "Rixos Premium Seagate",
                    "cart": json.dumps(tampered_cart),
                    "estimated_total_eur": "1.00",
                    "consent": "1",
                    "website": "",
                },
                headers={"Origin": h.base_url, "Referer": f"{h.base_url}/prices"},
            )
            assert r1.status == 200, f"lead_capture.php 4-kits returned {r1.status}: {r1.text[:240]}"

            rows = _read_csv_rows(h.storage_dir / "leads.csv")
            row1 = [r for r in rows if r.get("name") == "All4Kits Reprice Guest"][-1]
            assert abs(float(row1["estimated_total_eur"]) - 895.00) < 0.01, (
                f"Expected €895.00 for all 4 NY2027 starter kits combined, got {row1['estimated_total_eur']!r}"
            )
            parsed_cart = json.loads(row1["cart"])
            assert [it["id"] for it in parsed_cart] == [
                "dsd-quick-reef",
                "check-dive",
                "dive-2",
                "bundle-mega",
                "dsd-2-boat",
                "snork-ras-adult",
            ]
            assert all(int(it["qty"]) == 1 for it in parsed_cart), f"Expected qty clamped to 1: {parsed_cart!r}"

            conn = sqlite3.connect(str(h.erp_db_file), timeout=4.0)
            try:
                db_est = conn.execute(
                    "SELECT estimated_eur FROM website_leads_crm WHERE guest_name = 'All4Kits Reprice Guest' ORDER BY id DESC LIMIT 1"
                ).fetchone()
                assert db_est is not None and abs(float(db_est[0]) - 895.00) < 0.01
            finally:
                conn.close()

            snaps = [s["payload"] for s in srv.snapshot() if isinstance(s.get("payload"), dict)]
            assert len(snaps) == 1, (
                f"Expected immediate post-rotation CRM_WEBHOOK_URL capture (OPcache regression guard), got {snaps!r}"
            )
            assert abs(float(snaps[0].get("estimated_eur", 0)) - 895.00) < 0.01

            # 3) Upper qty clamp (999 -> 60 * €30 = €1,800.00)
            _, r2 = submit_public_booking_lead(
                h,
                name="QtyClamp60 Guest",
                phone="+491704448800",
                email="clamp60@example.com",
                cart=[{"id": "dsd-quick-reef", "qty": 999, "price": 1}],
            )
            assert r2.status == 200
            row2 = [r for r in _read_csv_rows(h.storage_dir / "leads.csv") if r.get("name") == "QtyClamp60 Guest"][-1]
            assert abs(float(row2["estimated_total_eur"]) - 1800.00) < 0.01

            # 4) All-unknown / traversal SKUs stripped cleanly -> €0.00 & cart == []
            _, r3 = submit_public_booking_lead(
                h,
                name="UnknownOnly Guest",
                phone="+491704448801",
                email="unknownsku@example.com",
                cart=[
                    {"id": "unknown-1", "qty": 3, "price": 500},
                    {"id": "../secrets.php", "qty": 1, "price": 500},
                ],
            )
            assert r3.status == 200
            row3 = [r for r in _read_csv_rows(h.storage_dir / "leads.csv") if r.get("name") == "UnknownOnly Guest"][-1]
            assert abs(float(row3["estimated_total_eur"]) - 0.00) < 0.01
            assert json.loads(row3["cart"]) == []
        finally:
            h.write_secrets()


def test_f12_t3_06(h: E2EHarness) -> None:
    # 1) Cookie-less public-IP bot 429 enforcement via sc_ip_rate_limit_exceeded()
    bot_hdrs = {"Origin": h.base_url, "Referer": f"{h.base_url}/new-year-2027", "X-Real-IP": "198.51.100.77"}
    c_seed = h.new_client()
    csrf_bot = extract_csrf_token(c_seed.get("/new-year-2027").text)
    r_b1 = h.new_client().post_form(
        "/handlers/ny2027_engage.php",
        {"csrf_token": csrf_bot, "action": "poll_vote", "lang": "en", "goal_id": "first_breath", "website": ""},
        headers=bot_hdrs,
    )
    assert r_b1.status == 200, f"First public-IP poll_vote returned {r_b1.status}: {r_b1.text[:200]}"

    # Fresh cookie-less client (no sc_sid cookie!) from same public X-Real-IP -> must be blocked with 429
    c_bot_2 = h.new_client()
    assert c_bot_2.cookie_value("sc_sid") is None
    r_b2 = c_bot_2.post_form(
        "/handlers/ny2027_engage.php",
        {"csrf_token": csrf_bot, "action": "poll_vote", "lang": "en", "goal_id": "zero_to_30m", "website": ""},
        headers=bot_hdrs,
    )
    assert r_b2.status == 429, (
        f"Expected 429 from sc_ip_rate_limit_exceeded() on cookie-less repeat public IP, got {r_b2.status}"
    )

    # 2) Public-IP 7-bucket cross-handler isolation ([204, 200, 200, 200, 200, 200, 200] within <2s on single public IP)
    cg = h.new_client()
    csrf_ny = extract_csrf_token(cg.get("/new-year-2027").text)
    csrf_pr = extract_csrf_token(cg.get("/prices").text)
    csrf_ci = extract_csrf_token(cg.get("/check-in").text)
    pub_ip = "203.0.113.88"
    wa_csv = h.storage_dir / "wa_clicks.csv"
    pre_wa_count = len(_read_csv_rows(wa_csv)) if wa_csv.is_file() else 0

    s1 = cg.post_form(
        "/handlers/ny2027_engage.php",
        {"csrf_token": csrf_ny, "action": "poll_vote", "lang": "en", "goal_id": "first_breath", "website": ""},
        headers={"Origin": h.base_url, "Referer": f"{h.base_url}/new-year-2027", "X-Real-IP": pub_ip},
    ).status
    s2 = cg.post_form(
        "/handlers/ny2027_engage.php",
        {
            "csrf_token": csrf_ny,
            "action": "challenge_submit",
            "lang": "en",
            "goal_id": "zero_to_30m",
            "name": "PubIP Isolate",
            "email": "pubip@example.com",
            "phone": "+447700900321",
            "website": "",
        },
        headers={"Origin": h.base_url, "Referer": f"{h.base_url}/new-year-2027", "X-Real-IP": pub_ip},
    ).status
    s3 = cg.post_form(
        "/handlers/ny2027_engage.php",
        {
            "csrf_token": csrf_ny,
            "action": "vip_followup",
            "lang": "en",
            "goal_id": "tiran_wrecks",
            "name": "PubIP VIP",
            "email": "pubip.vip@example.com",
            "phone": "+447700900322",
            "website": "",
        },
        headers={"Origin": h.base_url, "Referer": f"{h.base_url}/new-year-2027", "X-Real-IP": pub_ip},
    ).status
    s_wa = cg.post_json(
        "/handlers/wa_click_beacon.php",
        {"kind": "whatsapp_click", "placement": "topbar_lara"},
        headers={"Origin": h.base_url, "Referer": f"{h.base_url}/new-year-2027", "X-Real-IP": pub_ip},
    ).status
    s4 = cg.post_form(
        "/handlers/lead_capture.php",
        {
            "csrf_token": csrf_pr,
            "form_id": "booking",
            "lang": "en",
            "name": "PubIP Lead",
            "phone": "+447700900323",
            "email": "pubip.lead@example.com",
            "people": "2",
            "date": future_iso_date(14),
            "hotel": "Savoy Sharm El Sheikh",
            "cart": json.dumps([{"id": "dive-2", "qty": 1}]),
            "consent": "1",
            "website": "",
        },
        headers={"Origin": h.base_url, "Referer": f"{h.base_url}/prices", "X-Real-IP": pub_ip},
    ).status
    s_nl = cg.post_form(
        "/handlers/newsletter.php",
        {"csrf_token": csrf_ny, "email": "pubip.nl@example.com", "source": "ny2027_vip", "website": ""},
        headers={"Origin": h.base_url, "Referer": f"{h.base_url}/new-year-2027", "X-Real-IP": pub_ip},
    ).status
    s5 = cg.post_form(
        "/handlers/diver_checkin.php",
        {
            "csrf_token": csrf_ci,
            "lang": "en",
            "name": "PubIP CheckIn",
            "phone": "+447700900324",
            "arrival_date": future_iso_date(12),
            "hotel": "Savoy Sharm El Sheikh",
            "divers_count": "1",
            "med_q1": "no",
            "med_q2": "no",
            "med_q3": "no",
            "medical_waiver": "1",
            "website": "",
        },
        headers={"Origin": h.base_url, "Referer": f"{h.base_url}/check-in", "X-Real-IP": pub_ip},
    ).status
    assert [s_wa, s1, s2, s3, s4, s_nl, s5] == [204, 200, 200, 200, 200, 200, 200], (
        f"Public-IP per-bucket rate-limit isolation failed across 7 buckets: {[s_wa, s1, s2, s3, s4, s_nl, s5]}"
    )
    assert len(_read_csv_rows(h.storage_dir / "wa_clicks.csv")) == pre_wa_count + 1, (
        "wa_click_beacon.php click on isolated 'wa_beacon' bucket was unexpectedly dropped"
    )


def test_f12_t3_07(h: E2EHarness) -> None:
    uid = secrets.token_hex(4)
    app_secret = "meta_hmac_secret_2027_e2e"
    lara_agent_key = "lara_role_locked_key_e2e_2027_abc"
    master_crm_key = "master_crm_secret_e2e_2027_xyz"

    with _WebhookCaptureServer() as srv:
        h.write_secrets(
            extra={
                "META_WEBHOOK_VERIFY_TOKEN": "sc_lara_inbox_2026",
                "META_APP_SECRET": app_secret,
                "META_ACCESS_TOKEN": "",
                "GEMINI_API_KEY": "",
                "CRM_WEBHOOK_URL": srv.url,
                "CRM_API_SECRET": master_crm_key,
                "CRM_AGENT_KEY_LARA": lara_agent_key,
            }
        )
        try:
            c = h.new_client()

            # 1) /webhooks/meta-inbox challenge, HMAC-SHA256, WA-off guard, IG DM self-phone scrub, dedup & 48h echo mute
            r_ch_bad = c.get(
                "/webhooks/meta-inbox?hub.mode=subscribe&hub.verify_token=wrong_tok&hub.challenge=CHAL_E2E_77"
            )
            assert r_ch_bad.status == 403
            r_ch_ok = c.get(
                "/webhooks/meta-inbox?hub.mode=subscribe&hub.verify_token=sc_lara_inbox_2026&hub.challenge=CHAL_E2E_77"
            )
            assert r_ch_ok.status == 200 and r_ch_ok.text == "CHAL_E2E_77"

            def _post_meta_signed(payload: dict[str, Any], *, bad_sig: bool = False) -> Any:
                raw = json.dumps(payload, ensure_ascii=False).encode("utf-8")
                sig = (
                    "sha256=0000deadbeef"
                    if bad_sig
                    else "sha256=" + hmac.new(app_secret.encode("utf-8"), raw, hashlib.sha256).hexdigest()
                )
                return c.request(
                    "POST",
                    "/webhooks/meta-inbox",
                    data=raw,
                    headers={"Content-Type": "application/json", "X-Hub-Signature-256": sig},
                    follow_redirects=False,
                )

            assert _post_meta_signed({"object": "instagram", "entry": []}, bad_sig=True).status == 403

            r_waba = _post_meta_signed(
                {
                    "object": "whatsapp_business_account",
                    "entry": [
                        {
                            "changes": [
                                {
                                    "field": "messages",
                                    "value": {
                                        "messages": [
                                            {"from": "491701112233", "id": f"wamid.{uid}", "type": "text", "text": {"body": "Hi"}}
                                        ]
                                    },
                                }
                            ]
                        }
                    ],
                }
            )
            assert r_waba.status == 200 and r_waba.json() == {"ok": True, "whatsapp_autoreply": False}

            r_waba_st = _post_meta_signed(
                {
                    "object": "whatsapp_business_account",
                    "entry": [
                        {
                            "changes": [
                                {
                                    "field": "messages",
                                    "value": {
                                        "statuses": [
                                            {"id": f"wamid.st.{uid}", "status": "delivered", "timestamp": str(int(time.time()))}
                                        ]
                                    },
                                }
                            ]
                        }
                    ],
                }
            )
            assert r_waba_st.status == 200 and r_waba_st.json() == {"ok": True, "statuses_only": True}

            ig_sender = f"ig_guest_{uid}"
            ig_mid = f"mid_ig_1_{uid}"
            ig_payload = {
                "object": "instagram",
                "entry": [
                    {
                        "id": "17841459801345654",
                        "messaging": [
                            {
                                "sender": {"id": ig_sender},
                                "recipient": {"id": "17841459801345654"},
                                "timestamp": int(time.time() * 1000),
                                "message": {
                                    "mid": ig_mid,
                                    "text": "Hi! Is +20 10 3399 1525 your WhatsApp for #SeaCollege2027?",
                                },
                            }
                        ],
                    }
                ],
            }
            r_ig1 = _post_meta_signed(ig_payload)
            assert r_ig1.status == 200 and r_ig1.json() == {"ok": True, "replied": 1}, (
                f"Expected offline IG DM replied=1, got {r_ig1.status}: {r_ig1.text}"
            )
            jsonl_txt = (h.storage_dir / "lara_inbox_log.jsonl").read_text(encoding="utf-8")
            assert ig_sender in jsonl_txt and "new_year_2027" in jsonl_txt
            assert len(srv.snapshot()) == 1

            # Duplicate mid -> replied == 0, zero extra webhook
            r_ig_dup = _post_meta_signed(ig_payload)
            assert r_ig_dup.status == 200 and r_ig_dup.json() == {"ok": True, "replied": 0}
            assert len(srv.snapshot()) == 1

            # DEFECT-P2-01 + DEFECT-P2-05 lock: holiday date ranges + newline/space digit-bleed + slash dual-phone + dotted/en-dash +20 (0) club phones
            ig_date_a = f"ig_date_a_{uid}"
            ig_date_b = f"ig_date_b_{uid}"
            ig_dot_guest = f"ig_dot_guest_{uid}"
            ig_nl_c1 = f"ig_nl_c1_{uid}"
            ig_nl_c2 = f"ig_nl_c2_{uid}"
            ig_nl_c3 = f"ig_nl_c3_{uid}"
            ig_nl_guest = f"ig_nl_guest_{uid}"
            ig_sp_guest = f"ig_sp_guest_{uid}"
            ig_slash_dual = f"ig_slash_dual_{uid}"
            ig_u_rooms = f"ig_u_rooms_{uid}"
            ig_u_pers = f"ig_u_pers_{uid}"
            ig_u_zh = f"ig_u_zh_{uid}"
            ig_u_gen = f"ig_u_gen_{uid}"
            ig_u_2027 = f"ig_u_2027_{uid}"
            ig_yr_slash = f"ig_yr_slash_{uid}"
            ig_yr_dash = f"ig_yr_dash_{uid}"
            ig_yr_zh = f"ig_yr_zh_{uid}"
            ig_yr_paren = f"ig_yr_paren_{uid}"
            ig_yr_colon = f"ig_yr_colon_{uid}"
            ig_yr_dot = f"ig_yr_dot_{uid}"
            for s_id, m_id, dm_txt in (
                (
                    ig_date_a,
                    f"mid_date_a_{uid}",
                    "We are in Sharm 2027-01-10 - 2027-01-17! Is +20 (0) 10 3399.1525 your WhatsApp?",
                ),
                (
                    ig_date_b,
                    f"mid_date_b_{uid}",
                    "Spots for 2027-01-10 - 2027-01-19? Saw +20 (0) 10 3399\u20131525",
                ),
                (
                    ig_dot_guest,
                    f"mid_dot_g_{uid}",
                    "Booking for 2027-01-12 - 2027-01-16! My WhatsApp is +49.170.123.4567.",
                ),
                (
                    ig_nl_c1,
                    f"mid_nl_c1_{uid}",
                    "I tried +20 10 3399 1525\n2 adults arriving Jan",
                ),
                (
                    ig_nl_c2,
                    f"mid_nl_c2_{uid}",
                    "Tried +20 10 3399 1525 2 divers next week",
                ),
                (
                    ig_nl_c3,
                    f"mid_nl_c3_{uid}",
                    "Saw +20 10 3399 1525\n10 January for OWD",
                ),
                (
                    ig_nl_guest,
                    f"mid_nl_g_{uid}",
                    "My WA is +49 170 123 4567\n2 divers arriving",
                ),
                (
                    ig_sp_guest,
                    f"mid_sp_g_{uid}",
                    "My WA is +49 170 987 65 43 2 adults arriving",
                ),
                (
                    ig_slash_dual,
                    f"mid_sl_d_{uid}",
                    "Hi, please try +20 10 3399 1525 / 010 9876 5432 for our booking",
                ),
                (
                    ig_u_rooms,
                    f"mid_u_rms_{uid}",
                    "My phone +49 170 555 6666 2 rooms for diving",
                ),
                (
                    ig_u_pers,
                    f"mid_u_pers_{uid}",
                    "Mon numero +33 6 55 44 33 22 2 personnes pour plongee",
                ),
                (
                    ig_u_zh,
                    f"mid_u_zh_{uid}",
                    "电话 +86 138 0013 8000 2 人",
                ),
                (
                    ig_u_gen,
                    f"mid_u_gen_{uid}",
                    "Numero +39 340 555 6677 10 gennaio",
                ),
                (
                    ig_u_2027,
                    f"mid_u_2027_{uid}",
                    "My phone +49 170 555 8899 2027 trip",
                ),
                (
                    ig_yr_slash,
                    f"mid_yr_sl_{uid}",
                    "+49 170 555 9001 2027/01",
                ),
                (
                    ig_yr_dash,
                    f"mid_yr_da_{uid}",
                    "+49 170 555 9002 2027-01",
                ),
                (
                    ig_yr_zh,
                    f"mid_yr_zh_{uid}",
                    "+49 170 555 9003 2027年",
                ),
                (
                    ig_yr_paren,
                    f"mid_yr_pa_{uid}",
                    "(+49 170 555 9004 2027)",
                ),
                (
                    ig_yr_colon,
                    f"mid_yr_co_{uid}",
                    "+49 170 555 9005 2027: diving",
                ),
                (
                    ig_yr_dot,
                    f"mid_yr_do_{uid}",
                    "+49 170 555 9006 2027.01",
                ),
            ):
                r_dm_x = _post_meta_signed(
                    {
                        "object": "instagram",
                        "entry": [
                            {
                                "id": "17841459801345654",
                                "messaging": [
                                    {
                                        "sender": {"id": s_id},
                                        "recipient": {"id": "17841459801345654"},
                                        "timestamp": int(time.time() * 1000),
                                        "message": {"mid": m_id, "text": dm_txt},
                                    }
                                ],
                            }
                        ],
                    }
                )
                assert r_dm_x.status == 200 and r_dm_x.json() == {"ok": True, "replied": 1}

            conn = sqlite3.connect(str(h.erp_db_file), timeout=4.0)
            try:
                th_row = conn.execute(
                    "SELECT thread_key, phone, phone_norm FROM omnichannel_crm_threads WHERE external_sender_id = ?",
                    (ig_sender,),
                ).fetchone()
                assert th_row is not None, f"Missing CRM thread for {ig_sender}"
                assert th_row[1] == "" and th_row[2] == "" and not str(th_row[0]).startswith("ph:"), (
                    f"Company self-phone +20 10 3399 1525 leaked into IG DM thread: {th_row!r}"
                )
                th_da = conn.execute(
                    "SELECT id, thread_key, phone, phone_norm FROM omnichannel_crm_threads WHERE external_sender_id = ?",
                    (ig_date_a,),
                ).fetchone()
                th_db = conn.execute(
                    "SELECT id, thread_key, phone, phone_norm FROM omnichannel_crm_threads WHERE external_sender_id = ?",
                    (ig_date_b,),
                ).fetchone()
                assert th_da is not None and th_db is not None and th_da[0] != th_db[0], (
                    f"Holiday date range / +20(0) club phone merged two distinct IG DM threads: da={th_da!r}, db={th_db!r}"
                )
                for lbl_d, row_d in (("ig_date_a", th_da), ("ig_date_b", th_db)):
                    assert str(row_d[1]).startswith("ig:") and row_d[2] == "" and row_d[3] == "", (
                        f"Unexpected fake/club phone extracted on {lbl_d}: {row_d!r}"
                    )
                seen_nl_ids = set()
                for lbl_nl, sid_nl in (("ig_nl_c1", ig_nl_c1), ("ig_nl_c2", ig_nl_c2), ("ig_nl_c3", ig_nl_c3)):
                    row_nl = conn.execute(
                        "SELECT id, thread_key, phone, phone_norm FROM omnichannel_crm_threads WHERE external_sender_id = ?",
                        (sid_nl,),
                    ).fetchone()
                    assert row_nl is not None and str(row_nl[1]).startswith("ig:") and row_nl[2] == "" and row_nl[3] == "", (
                        f"DEFECT-P2-05 DM digit-bleed on {lbl_nl}: {row_nl!r}"
                    )
                    assert row_nl[0] not in seen_nl_ids, f"Cross-sender DM collision detected on {lbl_nl}: {row_nl!r}"
                    seen_nl_ids.add(row_nl[0])
                th_dg = conn.execute(
                    "SELECT t.thread_key, t.phone, t.phone_norm FROM omnichannel_crm_threads t "
                    "JOIN omnichannel_crm_messages m ON m.thread_id = t.id WHERE m.external_mid = ?",
                    (f"mid_dot_g_{uid}",),
                ).fetchone()
                assert th_dg is not None and th_dg == ("ph:+491701234567", "+491701234567", "491701234567"), (
                    f"Expected dotted guest phone '+491701234567' extracted cleanly, got {th_dg!r}"
                )
                th_nlg = conn.execute(
                    "SELECT t.thread_key, t.phone, t.phone_norm FROM omnichannel_crm_threads t "
                    "JOIN omnichannel_crm_messages m ON m.thread_id = t.id WHERE m.external_mid = ?",
                    (f"mid_nl_g_{uid}",),
                ).fetchone()
                assert th_nlg is not None and th_nlg == ("ph:+491701234567", "+491701234567", "491701234567"), (
                    f"Expected newline-followed guest phone '+491701234567' (not ...672), got {th_nlg!r}"
                )
                th_corrupt = conn.execute(
                    "SELECT thread_key FROM omnichannel_crm_threads WHERE thread_key LIKE '%12345672%' OR thread_key LIKE '%1033991525%'"
                ).fetchall()
                assert not th_corrupt, f"Digit-bleed/self-phone thread detected: {th_corrupt!r}"
                th_spg = conn.execute(
                    "SELECT thread_key, phone, phone_norm FROM omnichannel_crm_threads WHERE external_sender_id = ?",
                    (ig_sp_guest,),
                ).fetchone()
                assert th_spg is not None and th_spg[1] == "+491709876543" and th_spg[2] == "491709876543", (
                    f"Expected space-grouped guest phone '+491709876543' with trailing count trimmed, got {th_spg!r}"
                )
                th_sl = conn.execute(
                    "SELECT thread_key, phone, phone_norm FROM omnichannel_crm_threads WHERE external_sender_id = ?",
                    (ig_slash_dual,),
                ).fetchone()
                assert th_sl is not None and th_sl[1] == "+201098765432" and th_sl[2] == "201098765432", (
                    f"Expected slash dual-phone real guest '+201098765432', got {th_sl!r}"
                )
                for lbl_u, sid_u, exp_u in (
                    ("ig_u_rooms", ig_u_rooms, "491705556666"),
                    ("ig_u_pers", ig_u_pers, "33655443322"),
                    ("ig_u_zh", ig_u_zh, "8613800138000"),
                    ("ig_u_gen", ig_u_gen, "393405556677"),
                    ("ig_u_2027", ig_u_2027, "491705558899"),
                    ("ig_yr_slash", ig_yr_slash, "491705559001"),
                    ("ig_yr_dash", ig_yr_dash, "491705559002"),
                    ("ig_yr_zh", ig_yr_zh, "491705559003"),
                    ("ig_yr_paren", ig_yr_paren, "491705559004"),
                    ("ig_yr_colon", ig_yr_colon, "491705559005"),
                    ("ig_yr_dot", ig_yr_dot, "491705559006"),
                ):
                    row_u = conn.execute(
                        "SELECT thread_key, phone, phone_norm FROM omnichannel_crm_threads WHERE external_sender_id = ?",
                        (sid_u,),
                    ).fetchone()
                    assert row_u is not None and row_u[1] == f"+{exp_u}" and row_u[2] == exp_u, (
                        f"DEFECT-P2-10/15 DM trailing unit/year trim failed on {lbl_u}: {row_u!r}"
                    )
                dm_notif = conn.execute(
                    "SELECT COUNT(*) FROM user_notifications WHERE recipient_username = 'lara.care' AND notif_type = 'NEW_META_DM'"
                ).fetchone()[0]
                assert dm_notif >= 1, "Missing lara.care NEW_META_DM notification"
            finally:
                conn.close()

            # Non-Lara human is_echo -> 48h human_until mute on subsequent guest message
            muted_sender = f"ig_muted_{uid}"
            r_echo = _post_meta_signed(
                {
                    "object": "instagram",
                    "entry": [
                        {
                            "id": "17841459801345654",
                            "messaging": [
                                {
                                    "sender": {"id": "17841459801345654"},
                                    "recipient": {"id": muted_sender},
                                    "message": {"mid": f"mid_echo_{uid}", "is_echo": True, "text": "Manual staff reply"},
                                }
                            ],
                        }
                    ],
                }
            )
            assert r_echo.status == 200
            r_muted_in = _post_meta_signed(
                {
                    "object": "instagram",
                    "entry": [
                        {
                            "id": "17841459801345654",
                            "messaging": [
                                {
                                    "sender": {"id": muted_sender},
                                    "recipient": {"id": "17841459801345654"},
                                    "message": {"mid": f"mid_after_echo_{uid}", "text": "How much is Open Water course?"},
                                }
                            ],
                        }
                    ],
                }
            )
            assert r_muted_in.status == 200 and r_muted_in.json() == {"ok": True, "replied": 0}

            # WABA smb_message_echoes under LARA_WHATSAPP_AUTOREPLY=0 (CTWA-only mode) with '+E.164' normalizes digits & mutes CTWA ad reply for 30m
            r_wa_echo = _post_meta_signed(
                {
                    "object": "whatsapp_business_account",
                    "entry": [
                        {
                            "changes": [
                                {
                                    "field": "smb_message_echoes",
                                    "value": {
                                        "message_echoes": [
                                            {
                                                "to": "+491709998877",
                                                "id": f"wamid.echo.{uid}",
                                                "type": "text",
                                                "text": {"body": "Manual staff phone reply"},
                                            }
                                        ]
                                    },
                                }
                            ]
                        }
                    ],
                }
            )
            assert r_wa_echo.status == 200 and r_wa_echo.json() == {"ok": True, "replied": 0}
            r_wa_ctwa_muted = _post_meta_signed(
                {
                    "object": "whatsapp_business_account",
                    "entry": [
                        {
                            "changes": [
                                {
                                    "field": "messages",
                                    "value": {
                                        "messages": [
                                            {
                                                "from": "491709998877",
                                                "id": f"wamid.ctwa.muted.{uid}",
                                                "type": "text",
                                                "text": {"body": "How much is Open Water?"},
                                                "referral": {"source_type": "ad", "ctwa_clid": "ctwa_test_1"},
                                            }
                                        ]
                                    },
                                }
                            ]
                        }
                    ],
                }
            )
            assert r_wa_ctwa_muted.status == 200 and r_wa_ctwa_muted.json() == {"ok": True, "replied": 0}

            # 2) /api/omnichannel-crm health & RBAC + ingest_lead self-phone scrub + lara stage cap
            c_api = h.new_client()
            r_api_h = c_api.get("/api/omnichannel-crm?action=health")
            assert r_api_h.status == 200 and r_api_h.json().get("schema_ready") is True
            assert "sc_sid" not in r_api_h.header("set-cookie").lower()

            assert c_api.get("/api/omnichannel-crm?action=summary").status == 401
            assert (
                c_api.get(
                    "/api/omnichannel-crm?action=summary",
                    headers={"Authorization": "Bearer wrong_bearer_token_1234567890"},
                ).status
                == 403
            )
            assert (
                c_api.get(
                    "/api/omnichannel-crm?action=summary",
                    headers={"X-SC-Agent-Key": lara_agent_key, "X-SC-Agent-Role": "tarek"},
                ).status
                == 403
            )

            api_ev = f"api_lead_{uid}"
            r_ing = c_api.post_json(
                "/api/omnichannel-crm",
                {
                    "action": "ingest_lead",
                    "event_id": api_ev,
                    "guest_name": f"API Guest {uid}",
                    "phone": "+20 10 3399 1525",
                    "email": f"api.{uid}@example.com",
                    "interest_items": "PADI Open Water",
                    "estimated_eur": 400,
                },
                headers={"X-SC-Agent-Key": lara_agent_key},
            )
            assert r_ing.status == 200 and r_ing.json().get("ok") is True

            conn = sqlite3.connect(str(h.erp_db_file), timeout=4.0)
            try:
                api_ph = conn.execute(
                    "SELECT phone FROM website_leads_crm WHERE event_id = ?",
                    (api_ev,),
                ).fetchone()
                assert api_ph == ("",), f"Expected company self-phone scrubbed to '' in ingest_lead, got {api_ph!r}"
            finally:
                conn.close()

            r_st_ok = c_api.post_json(
                "/api/omnichannel-crm",
                {"action": "update_stage", "event_id": api_ev, "stage": "Confirmed"},
                headers={"X-SC-Agent-Key": lara_agent_key},
            )
            assert r_st_ok.status == 200 and r_st_ok.json().get("ok") is True

            r_st_paid = c_api.post_json(
                "/api/omnichannel-crm",
                {"action": "update_stage", "event_id": api_ev, "stage": "Paid"},
                headers={"X-SC-Agent-Key": lara_agent_key},
            )
            assert r_st_paid.status == 403 and r_st_paid.json().get("ok") is False

            # DEFECT-P2-03 lock: adversarial formula gclid (both unauthenticated lead_capture & leading-whitespace API ingest)
            # -> mark_paid -> GET /api/omnichannel-crm?action=export_oct&format=csv formula neutralization
            c_pub_oct = h.new_client()
            csrf_oct = extract_csrf_token(c_pub_oct.get("/prices").text)
            r_pub_oct = c_pub_oct.post_form(
                "/handlers/lead_capture.php",
                {
                    "csrf_token": csrf_oct,
                    "form_id": "booking",
                    "lang": "en",
                    "name": f"OCT Formula Guest {uid}",
                    "phone": "+491708887766",
                    "email": f"oct.{uid}@example.com",
                    "people": "2",
                    "date": future_iso_date(16),
                    "hotel": "Rixos Premium Seagate",
                    "cart": json.dumps([{"id": "owd", "qty": 1}]),
                    "gclid": "   =CMD|' /C calc'!A0",
                    "consent": "1",
                    "website": "",
                },
                headers={"Origin": h.base_url, "Referer": f"{h.base_url}/prices"},
            )
            assert r_pub_oct.status == 200
            pub_oct_ev = r_pub_oct.json()["event_id"]

            ws_oct_ev = f"oct_ws_{uid}"
            bom_oct_ev = f"oct_bom_{uid}"
            zw_oct_ev = f"oct_zw_{uid}"
            ctrl_oct_ev = f"oct_ctrl_{uid}"
            master_hdrs = {"Authorization": f"Bearer {master_crm_key}"}
            for ev_k, g_nm, g_ph, g_clk in (
                (ws_oct_ev, f"OCT Whitespace Guest {uid}", "+491708887767", "   =CMD|' /C calc'!A0"),
                (bom_oct_ev, f"OCT BOM Guest {uid}", "+491708887768", "\ufeff=1+1"),
                (zw_oct_ev, f"OCT ZWSP Guest {uid}", "+491708887769", "\u200b=1+1"),
                (ctrl_oct_ev, f"OCT CTRL Guest {uid}", "+491708887770", "\x01=CMD|calc"),
            ):
                r_ws_ing = c_api.post_json(
                    "/api/omnichannel-crm",
                    {
                        "action": "ingest_lead",
                        "event_id": ev_k,
                        "guest_name": g_nm,
                        "phone": g_ph,
                        "email": f"{ev_k}@example.com",
                        "interest_items": "PADI Open Water",
                        "estimated_eur": 400,
                        "gclid": g_clk,
                    },
                    headers=master_hdrs,
                )
                assert r_ws_ing.status == 200 and r_ws_ing.json().get("ok") is True

            for paid_ev in (pub_oct_ev, ws_oct_ev, bom_oct_ev, zw_oct_ev, ctrl_oct_ev):
                r_mp = c_api.post_json(
                    "/api/omnichannel-crm",
                    {"action": "mark_paid", "event_id": paid_ev, "final_paid_eur": 400},
                    headers=master_hdrs,
                )
                assert r_mp.status == 200 and r_mp.json().get("ok") is True, (
                    f"mark_paid failed for {paid_ev}: {r_mp.status} {r_mp.text}"
                )

            # DEFECT-P2-20: before Treasury Receipt verification, linked PENDING_ACCOUNTANT pub_oct_ev MUST be excluded from export_oct
            r_oct_pre = c_api.get("/api/omnichannel-crm?action=export_oct&format=csv", headers=master_hdrs)
            assert r_oct_pre.status == 200 and "'=CMD|' /C calc'!A0" not in r_oct_pre.text, (
                f"DEFECT-P2-20: export_oct leaked unverified pub_oct_ev before Treasury Receipt: {r_oct_pre.text[:400]!r}"
            )
            # Mark pub_oct_ev's linked voucher with a genuine Treasury Receipt so OCT CSV formula neutralization is verified too
            conn_vr = sqlite3.connect(str(h.erp_db_file), timeout=4.0)
            try:
                linked_vo_row = conn_vr.execute(
                    "SELECT linked_voucher_no FROM website_leads_crm WHERE event_id = ?",
                    (pub_oct_ev,),
                ).fetchone()
                assert linked_vo_row and linked_vo_row[0], f"Expected linked_voucher_no for {pub_oct_ev}: {linked_vo_row!r}"
                with conn_vr:
                    conn_vr.execute(
                        "UPDATE reservations_fact SET deposit_verification_status = 'VERIFIED_SAFE', deposit_receipt_no = ? WHERE voucher_no = ?",
                        (f"TR-T307-{uid.upper()}", str(linked_vo_row[0])),
                    )
            finally:
                conn_vr.close()

            r_oct_csv = c_api.get("/api/omnichannel-crm?action=export_oct&format=csv", headers=master_hdrs)
            assert r_oct_csv.status == 200 and "text/csv" in r_oct_csv.header("content-type").lower()
            oct_rows = list(csv.reader(io.StringIO(r_oct_csv.text)))
            assert oct_rows and oct_rows[0] == [
                "Google Click ID",
                "Conversion Name",
                "Conversion Time",
                "Conversion Value",
                "Conversion Currency",
            ]
            gclid_cells = [row[0] for row in oct_rows[1:] if row]
            for exp_cell in (
                "'=CMD|' /C calc'!A0",
                "'   =CMD|' /C calc'!A0",
                "'\ufeff=1+1",
                "'\u200b=1+1",
                "'\x01=CMD|calc",
            ):
                assert exp_cell in gclid_cells, (
                    f"Expected neutralized formula gclid {exp_cell!r} in export_oct CSV, got {gclid_cells!r}"
                )
            for row in oct_rows[1:]:
                for cell in row:
                    stripped = cell.lstrip(" \t\r\n\u00a0\ufeff\u200b\u200c\u200d\x01\x02\x03\x04\x05\x06\x07\x08\x0b\x0c\x0e\x0f\x1f")
                    if stripped and stripped[0] in ("=", "+", "-", "@"):
                        try:
                            float(stripped)
                        except ValueError as exc:
                            raise AssertionError(f"Unneutralized CSV formula cell in export_oct: {cell!r}") from exc

            # DEFECT-P2-07 lock: sc_erp_stream_xlsx() strips control bytes BEFORE formula check (unzip sheet1.xml)
            import zipfile
            xlsx_path = h.tmp_root / f"xlsx_probe_{uid}.xlsx"
            xlsx_php = (
                'require $argv[1] . "/includes/erp_db.php"; '
                'ob_start(); '
                'sc_erp_stream_xlsx("probe.xlsx", ["Test" => ["headers" => ["Tag", "Val"], "rows" => [ '
                '  ["x01_eq", "\\x01=CMD|\' /C calc\'!A0"], '
                '  ["x1f_eq", "\\x1F=CMD|\' /C calc\'!A0"], '
                '  ["bom_eq", "\\u{FEFF}=1+1"], '
                '  ["neg_num", "-12.50"], '
                '  ["x7f_eq", "\\x7F=1+1"], '
                '  ["u202a_eq", "\\u{202A}=1+1"], '
                '  ["u00ad_eq", "\\u{00AD}=1+1"], '
                '  ["u2060_eq", "\\u{2060}=1+1"], '
                '  ["u3164_eq", "\\u{3164}=1+1"], '
                '  ["c3_m_cmd_sp", "\\xC3-CMD |\' /C calc\'!A0"] '
                ']]]);'
            )
            xlsx_proc = subprocess.run(
                [
                    "php",
                    "-d",
                    "display_errors=0",
                    "-d",
                    f"sys_temp_dir={h.php_tmp_dir}",
                    "-d",
                    "sendmail_path=/bin/true",
                    "-r",
                    xlsx_php,
                    str(h.repo_root),
                ],
                env=h.clean_php_env(),
                capture_output=True,
                check=True,
            )
            xlsx_path.write_bytes(xlsx_proc.stdout)
            with zipfile.ZipFile(xlsx_path, "r") as zf:
                sheet_xml = zf.read("xl/worksheets/sheet1.xml").decode("utf-8")
            import xml.etree.ElementTree as ET
            root_el = ET.fromstring(sheet_xml)
            ns = {"m": "http://schemas.openxmlformats.org/spreadsheetml/2006/main"}
            cell_vals = {}
            for c_el in root_el.findall(".//m:c", ns):
                ref = c_el.attrib.get("r", "")
                t_el = c_el.find(".//m:t", ns)
                v_el = c_el.find(".//m:v", ns)
                cell_vals[ref] = ((t_el.text or "") if t_el is not None else ((v_el.text or "") if v_el is not None else ""))
            assert cell_vals.get("B2") == "'=CMD|' /C calc'!A0", f"x01_eq XLSX bypass: {cell_vals!r}"
            assert cell_vals.get("B3") == "'=CMD|' /C calc'!A0", f"x1f_eq XLSX bypass: {cell_vals!r}"
            assert str(cell_vals.get("B4", "")).startswith("'"), f"bom_eq XLSX bypass: {cell_vals!r}"
            assert cell_vals.get("B5") == "-12.5", f"Negative numeric XLSX corrupted: {cell_vals!r}"
            for ref_chk, tag_chk in (("B6", "x7f_eq"), ("B7", "u202a_eq"), ("B8", "u00ad_eq"), ("B9", "u2060_eq"), ("B10", "u3164_eq")):
                assert str(cell_vals.get(ref_chk, "")).startswith("'"), f"DEFECT-P2-21 XLSX bypass on {tag_chk}: {cell_vals!r}"
            assert str(cell_vals.get("B11", "")) == "" or str(cell_vals.get("B11", "")).startswith("'"), (
                f"DEFECT-P2-24 XLSX bypass on c3_m_cmd_sp: {cell_vals!r}"
            )


            # DEFECT-P2-11 / R1 / R2a / R2b / 14 / 16 lock: shared sc_is_csv_formula() + full vector matrix across ALL 5 CSV writers (17 sites)
            u8_matrix = [
                ("cmd_ff", b"=CMD|' /C calc'!A0\xff", True),
                ("c3_eq", b"\xc3=1+1", True),
                ("ff_plus", b"\xff+1+1", True),
                ("bom_eq_ff", b"\xef\xbb\xbf=1+1\xff", True),
                ("nbsp_eq_ff", b"\xc2\xa0=1+1\xff", True),
                ("zwsp_eq_ff", b"\xe2\x80\x8b=1+1\xff", True),
                ("x7f_eq_ff", b"\x7f=1+1\xff", True),
                ("valid_x7f_eq", b"\x7f=1+1", True),
                ("valid_x7f_plus", b"\x7f+1+1", True),
                ("valid_x7f_at", b"\x7f@SUM(1)", True),
                ("valid_bom_cmd", b"\xef\xbb\xbf=CMD|' /C calc'!A0", True),
                ("valid_zwsp_eq", b"\xe2\x80\x8b=1+1", True),
                ("valid_zwnj_plus", b"\xe2\x80\x8c+1+1", True),
                ("valid_zwj_at", b"\xe2\x80\x8d@SUM(1)", True),
                ("valid_x01_plus", b"\x01+1+1", True),
                ("latin1_nb_eq", b"\xa0=1+1", True),
                ("cont_80_eq", b"\x80=1+1", True),
                ("cont_bf_plus", b"\xbf+1+1", True),
                ("cont_80_at", b"\x80@SUM(1)", True),
                ("zwsp_cont80_eq", b"\xe2\x80\x8b\x80=1+1", True),
                ("bom_80_eq", b"\xef\xbb\xbf\x80=1+1", True),
                ("trunc3_e280_eq", b"\xe2\x80=1+1", True),
                ("trunc4_f09f98_eq", b"\xf0\x9f\x98=1+1", True),
                ("c3_space_eq", b"\xc3 =1+1", True),
                ("c3_01_eq", b"\xc3\x01=1+1", True),
                ("c3_7f_eq", b"\xc3\x7f=1+1", True),
                ("c3_ff_eq", b"\xc3\xff=1+1", True),
                ("c3_bom_eq", b"\xc3\xef\xbb\xbf=1+1", True),
                ("c3_nbsp_eq", b"\xc3\xc2\xa0=1+1", True),
                ("c3_zwsp_eq", b"\xc3\xe2\x80\x8b=1+1", True),
                ("c3_minus_lparen", b"\xc3-(1+1)", True),
                ("c3_minus_plus", b"\xc3-+1+1", True),
                ("c3_minus_space_1", b"\xc3- 1+1", True),
                ("c3_minus_sum", b"\xc3-SUM(1)", True),
                ("nel_eq_ff", b"\xc2\x85=1+1\xff", True),
                ("ls_eq_ff", b"\xe2\x80\xa8=1+1\xff", True),
                ("nnbsp_eq_ff", b"\xe2\x80\xaf=1+1\xff", True),
                ("ideos_eq_ff", b"\xe3\x80\x80=1+1\xff", True),
                ("wj_eq_ff", b"\xe2\x81\xa0=1+1\xff", True),
                ("lrm_eq_ff", b"\xe2\x80\x8e=1+1\xff", True),
                ("rlm_eq_ff", b"\xe2\x80\x8f=1+1\xff", True),
                ("overlong_eq", b"\xe0\x80\xaf=1+1", True),
                ("surrogate_eq", b"\xed\xa0\x80=1+1", True),
                ("minus_hotel_ff", b"-MINUS_HOTEL_INJ()\xff", True),
                # DEFECT-P2-21 lock: RFC 3629 out-of-range 4/5/6-byte UTF-8, invalid-UTF-8 minus DDE/cell-ref/localized/invisible, \p{Cf} & extra space prefixes
                ("f490_eq", b"\xf4\x90\x80\x80=1+1", True),
                ("f580_eq", b"\xf5\x80\x80\x80=1+1", True),
                ("f7bf_eq", b"\xf7\xbf\xbf\xbf=1+1", True),
                ("f888_eq", b"\xf8\x88\x80\x80\x80=1+1", True),
                ("fbbf_eq", b"\xfb\xbf\xbf\xbf\xbf=1+1", True),
                ("fc84_eq", b"\xfc\x84\x80\x80\x80\x80=1+1", True),
                ("fd80_eq", b"\xfd\x80\x80\x80\x80\x80=1+1", True),
                ("c3_nbsp_f490", b"\xc3\xc2\xa0\xf4\x90\x80\x80=1+1", True),
                ("f888_cmd", b"\xf8\x88\x80\x80\x80=CMD|' /C calc'!A0", True),
                ("nbsp_f888", b"\xc2\xa0\xf8\x88\x80\x80\x80=1+1", True),
                ("sp_f888", b" \xf8\x88\x80\x80\x80=1+1", True),
                ("bom_f888", b"\xef\xbb\xbf\xf8\x88\x80\x80\x80=1+1", True),
                ("zwsp_f888", b"\xe2\x80\x8b\xf8\x88\x80\x80\x80=1+1", True),
                ("c3_m_CMD", b"\xc3-CMD|' /C calc'!A0", True),
                ("ff_m_CMD", b"\xff-CMD|' /C calc'!A0", True),
                ("ff_m_cmd", b"\xff-cmd|' /C calc'!A0", True),
                ("c3_m_cmd", b"\xc3-cmd|' /C calc'!A0", True),
                ("ff_m_DDE", b"\xff-DDE|' /C calc'!A0", True),
                ("ff_m_A1B1", b"\xff-A1+B1", True),
                ("c3_m_A1p1", b"\xc3-A1+1", True),
                ("c3_m_a1m2", b"\xc3-a1*2", True),
                ("c3_m_sheet", b"\xc3-Sheet1!A1", True),
                ("c3_m_foo", b"\xc3-foo+bar", True),
                ("c3_m_pow", b"\xc3-A1^2", True),
                ("c3_m_amp", b"\xc3-A1&B1", True),
                ("c3_m_eq", b"\xc3-A1=B1", True),
                ("c3_m_gt", b"\xc3-A1>0", True),
                ("c3_m_lt", b"\xc3-A1<0", True),
                ("c3_m_ru", b"\xc3-" + "СУММ(1)".encode("utf-8"), True),
                ("c3_m_ar", b"\xc3-" + "مجموع(1)".encode("utf-8"), True),
                ("c3_m_zh", b"\xc3-" + "求和(1)".encode("utf-8"), True),
                ("c3_m_zwsp", b"\xc3-SUM\xe2\x80\x8b(1)", True),
                # DEFECT-P2-24 lock: whitespace/invisible/control gap before operators, cell-ref sub/div/pct & Excel bang
                ("c3_m_cmd_sp_pipe", b"\xc3-CMD |' /C calc'!A0", True),
                ("c3_m_cmd_tab_pipe", b"\xc3-cmd\t|' /C calc'!A0", True),
                ("c3_m_cmd_zwsp_pipe", b"\xc3-CMD\xe2\x80\x8b|' /C calc'!A0", True),
                ("c3_m_a1_sp_plus", b"\xc3-A1 + B1", True),
                ("c3_m_a1_sp_mul", b"\xc3-A1 * 2", True),
                ("c3_m_a1_sp_eq", b"\xc3-A1 = 1", True),
                ("c3_m_a1_sp_amp", b"\xc3-A1 & B1", True),
                ("c3_m_a1_sp_pow", b"\xc3-A1 ^ 2", True),
                ("c3_m_a1_sp_lt", b"\xc3-A1 < 1", True),
                ("c3_m_a1_sp_gt", b"\xc3-A1 > 0", True),
                ("c3_m_a1_div_2", b"\xc3-A1/2", True),
                ("c3_m_a1_div_b1", b"\xc3-A1/B1", True),
                ("c3_m_a1_sub_b1", b"\xc3-A1-B1", True),
                ("c3_m_a1_sub_1", b"\xc3-A1-1", True),
                ("c3_m_a1_pct", b"\xc3-A1%", True),
                ("c3_m_a1_zw_plus", b"\xc3-A1\xe2\x80\x8b+B1", True),
                ("c3_m_sum_x01", b"\xc3-SUM\x01(1)", True),
                ("c3_m_sum_x7f", b"\xc3-SUM\x7f(1)", True),
                ("c3_m_excel_bang", b"\xc3-Excel !A1", True),
                # DEFECT-P2-28 lock: mixed-abs A$1, :range arithmetic, R1C1/R[1]C[1], spill #, table [, Unicode \p{M}
                ("c3_m_ad1_p_b1", b"\xc3-A$1+B1", True),
                ("c3_m_ad1_m_1", b"\xc3-A$1-1", True),
                ("c3_m_ad1_bare", b"\xc3-A$1", True),
                ("c3_m_ad1_pipe", b"\xc3-A$1|x", True),
                ("c3_m_rng_p1", b"\xc3-A1:B2+1", True),
                ("c3_m_rng_m1", b"\xc3-A1:B2-1", True),
                ("c3_m_r1c1_m1", b"\xc3-R1C1-1", True),
                ("c3_m_r1c1_rel_p1", b"\xc3-R[1]C[1]+1", True),
                ("c3_m_a1_spill", b"\xc3-A1#", True),
                ("c3_m_a1_spill_p1", b"\xc3-A1#+1", True),
                ("c3_m_table_price", b"\xc3-Table1[Price]", True),
                ("c3_m_nfd_sheet", b"\xc3-Re\xcc\x81sume\xcc\x81!A1", True),
                ("c3_m_hindi_sheet", b"\xc3-" + "विवरण!A1".encode("utf-8"), True),
                ("c3_m_hindi_sum", b"\xc3-" + "सुम(1)".encode("utf-8"), True),
                ("c3_m_thai_sheet", b"\xc3-" + "ข้อมูล!A1".encode("utf-8"), True),
                ("u00ad_eq", "\u00ad=1+1".encode("utf-8"), True),
                ("u202a_eq", "\u202a=1+1".encode("utf-8"), True),
                ("u202e_eq", "\u202e=1+1".encode("utf-8"), True),
                ("u2061_eq", "\u2061=1+1".encode("utf-8"), True),
                ("u2064_eq", "\u2064=1+1".encode("utf-8"), True),
                ("u2066_eq", "\u2066=1+1".encode("utf-8"), True),
                ("u2069_eq", "\u2069=1+1".encode("utf-8"), True),
                ("u034f_eq", "\u034f=1+1".encode("utf-8"), True),
                ("u061c_eq", "\u061c=1+1".encode("utf-8"), True),
                ("u1680_eq", "\u1680=1+1".encode("utf-8"), True),
                ("u180e_eq", "\u180e=1+1".encode("utf-8"), True),
                ("u2000_eq", "\u2000=1+1".encode("utf-8"), True),
                ("u200a_eq", "\u200a=1+1".encode("utf-8"), True),
                ("u205f_eq", "\u205f=1+1".encode("utf-8"), True),
                ("u3164_eq", "\u3164=1+1".encode("utf-8"), True),
                ("uffa0_eq", "\uffa0=1+1".encode("utf-8"), True),
                ("u202a_ff", b"\xe2\x80\xaa=1+1\xff", True),
                ("u2066_ff", b"\xe2\x81\xa6=1+1\xff", True),
                ("u00ad_ff", b"\xc2\xad=1+1\xff", True),
                ("cafe_bar", b"Caf\xe9-Bar", False),
                ("c3a9_mail", b"\xc3\xa9-mail", False),
                ("c3a9_mail_ff", b"\xc3\xa9-mail\xff", False),
                ("c9_mail", b"\xc9-mail", True),
                ("c9_mail_ff", b"\xc9-mail\xff", True),
                ("c3_dive_club", b"\xc3-Dive-Club", True),
                ("c3_note_hello", b"\xc3-note: hello", True),
                ("non_profit", b"non-profit", False),
                ("c3a9_eq", b"\xc3\xa9=1+1", False),
                ("c3a9_eq_ff", b"\xc3\xa9=1+1\xff", False),
                ("alice", b"Alice", False),
                ("munich", "München-2027".encode("utf-8"), False),
                ("cairo", "القاهرة".encode("utf-8"), False),
                ("c3_q1", b"\xc3-Q1", True),
                ("c3_tag_hash", b"\xc3-tag#1", True),
                ("c3_ad1_foo", b"\xc3-A$1foo", True),
                ("c3_foo_bar_baz", b"\xc3-foo_bar-baz", True),
                ("ch91_r1c1_lc_m1", b"\xc3-r1c1-1", True),
                ("ch91_R1C1R2C2_p1", b"\xc3-R1C1:R2C2+1", True),
                ("ch92_r1c_m1", b"\xc3-R1C-1", True),
                ("ch92_rc_m1", b"\xc3-RC-1", True),
                ("ch91_col_AB_m1", b"\xc3-A:B-1", True),
                ("ch91_3d_sheet", b"\xc3-Sheet1:Sheet3!A1", True),
                ("ch91_rng_sp_col", b"\xc3-A1 : B2 + 1", True),
                ("ch92_multi_col", b"\xc3-A1:B2:C3+1", True),
                ("ch91_named_sp", b"\xc3-MyRange#+1", True),
                ("ch91_calc_union", b"\xc3-A1~B2+1", True),
            ]
            conn_u8 = sqlite3.connect(str(h.erp_db_file), timeout=4.0)
            try:
                with conn_u8:
                    for idx_u8, (tag_u8, raw_u8, _) in enumerate(u8_matrix):
                        conn_u8.execute(
                            "INSERT INTO website_leads_crm (event_id, received_at, lead_type, lang, guest_name, phone, email, interest_items, people, trip_date, estimated_eur, final_paid_eur, status, pipeline_stage, gclid) "
                            f"VALUES (?, '2026-12-22T00:00:00Z', 'BOOKING', 'en', 'InvUTF8', '+49170999{idx_u8:04d}', '', 'OWD', 1, '2027-01-15', 400, 400, 'PAID_COMPLETED', 'Paid', CAST(X'{raw_u8.hex()}' AS TEXT))",
                            (f"oct_inv_{tag_u8}_{uid}",),
                        )
                    conn_u8.execute(
                        "INSERT INTO website_leads_crm (event_id, received_at, lead_type, lang, guest_name, phone, email, interest_items, people, trip_date, estimated_eur, final_paid_eur, status, pipeline_stage, gclid) "
                        "VALUES (?, '2026-12-22T00:00:00Z', 'BOOKING', 'en', 'NegNumOCT', '+491709990099', '', 'OWD', 1, '2027-01-15', 400, 400, 'PAID_COMPLETED', 'Paid', '-42.50')",
                        (f"oct_neg_{uid}",),
                    )
            finally:
                conn_u8.close()
            r_oct_u8 = c_api.get("/api/omnichannel-crm?action=export_oct&format=csv&include_all_paid=1", headers=master_hdrs)
            assert r_oct_u8.status == 200
            raw_oct_bytes = r_oct_u8.body
            for tag_u8, raw_u8, need_pref in u8_matrix:
                if need_pref:
                    assert (b"'" + raw_u8) in raw_oct_bytes, (
                        f"DEFECT-P2-11-R2/14/16: export_oct failed to neutralize {tag_u8}: {raw_u8!r}"
                    )
                else:
                    assert raw_u8 in raw_oct_bytes and (b"'" + raw_u8) not in raw_oct_bytes, (
                        f"DEFECT-P2-11-R2/14/16: export_oct unexpectedly altered benign {tag_u8}: {raw_u8!r}"
                    )
            assert b"-42.50" in raw_oct_bytes and b"'-42.50" not in raw_oct_bytes, (
                f"DEFECT-P2-14: export_oct corrupted numeric -42.50: {raw_oct_bytes!r}"
            )

            matrix_json = json.dumps(
                [[tag_u8, raw_u8.hex(), need_pref] for tag_u8, raw_u8, need_pref in u8_matrix]
            )
            csv_u8_probe_php = (
                'require $argv[1] . "/includes/csv_safety.php"; '
                'require $argv[1] . "/includes/lead_lib.php"; '
                'require $argv[1] . "/includes/erp_db.php"; '
                '$siSrc = (string) file_get_contents($argv[1] . "/includes/admin_api/api_settings_inbox.php"); '
                'preg_match("/function sc_si_safe_csv_cell\\\\([^)]*\\\\): string\\\\s*\\\\{.*?\\\\n\\\\}/s", $siSrc, $sm); '
                'if (!$sm) { echo json_encode(["err" => "missing sc_si_safe_csv_cell"]); exit(2); } '
                'eval($sm[0]); '
                '$matrix = json_decode($argv[2], true, 512, JSON_THROW_ON_ERROR); '
                '$fnFail = []; $storeFail = []; $siFail = []; '
                'foreach ($matrix as [$k, $hx, $pref]) { '
                '  $val = (string) hex2bin($hx); '
                '  if (sc_is_csv_formula($val) !== $pref) $fnFail[] = $k; '
                '  $expSi = $pref ? ("\'" . $val) : $val; '
                '  if (sc_si_safe_csv_cell($val) !== $expSi) $siFail[] = $k; '
                '  $fn = "inv_u8_" . $k . ".csv"; '
                '  store_csv($fn, ["k" => $k, "v" => $val]); '
                '  $raw = (string) file_get_contents(LEADS_STORAGE_DIR . "/" . $fn); '
                '  $got = str_contains($raw, "\'" . $val); '
                '  if ($got !== $pref) $storeFail[] = $k; '
                '} '
                'if (sc_is_csv_formula("\\xC3-SUM\\x00(1)") !== true) $fnFail[] = "c3_m_nul"; '
                'store_csv("inv_u8_c3_m_nul.csv", ["k" => "c3_m_nul", "v" => "\\xC3-SUM\\x00(1)"]); '
                'if (!str_contains((string) file_get_contents(LEADS_STORAGE_DIR . "/inv_u8_c3_m_nul.csv"), "\'\\xC3-SUM\\x00(1)")) $storeFail[] = "c3_m_nul"; '
                'if (sc_is_csv_formula("\\xC3-CMD\\x00|\' /C calc\'!A0") !== true) $fnFail[] = "c3_m_cmd_nul"; '
                'store_csv("inv_u8_c3_m_cmd_nul.csv", ["k" => "c3_m_cmd_nul", "v" => "\\xC3-CMD\\x00|\' /C calc\'!A0"]); '
                'if (!str_contains((string) file_get_contents(LEADS_STORAGE_DIR . "/inv_u8_c3_m_cmd_nul.csv"), "\'\\xC3-CMD\\x00|\' /C calc\'!A0")) $storeFail[] = "c3_m_cmd_nul"; '
                'if (sc_is_csv_formula("\\xC3-C\\x00MD|\' /C calc\'!A0") !== true) $fnFail[] = "c3_m_c0md_nul"; '
                'store_csv("inv_u8_c3_m_c0md_nul.csv", ["k" => "c3_m_c0md_nul", "v" => "\\xC3-C\\x00MD|\' /C calc\'!A0"]); '
                'if (!str_contains((string) file_get_contents(LEADS_STORAGE_DIR . "/inv_u8_c3_m_c0md_nul.csv"), "\'\\xC3-C\\x00MD|\' /C calc\'!A0")) $storeFail[] = "c3_m_c0md_nul"; '
                'if (sc_is_csv_formula("\'=1+1") !== false) $fnFail[] = "already_quoted"; '
                'if (sc_si_safe_csv_cell("\'=1+1") !== "\'=1+1") $siFail[] = "already_quoted"; '
                '$erpApi = (string) file_get_contents($argv[1] . "/handlers/erp_api.php"); '
                'preg_match_all("/\\\\\\$csvSafe\\s*=\\s*static\\s+function\\s*\\([^)]*\\)\\s*:\\s*string\\s*\\{.*?\\n\\s*\\};/s", $erpApi, $cm); '
                '$closureRes = []; '
                'foreach ($cm[0] as $i => $code) { '
                '  eval($code); '
                '  $trims = str_contains($code, "trim("); '
                '  $badFails = []; '
                '  foreach ($matrix as [$k, $hx, $pref]) { '
                '    $val = (string) hex2bin($hx); '
                '    $expBase = $trims ? trim($val) : $val; '
                '    $exp = $pref ? ("\'" . $expBase) : $expBase; '
                '    if ($csvSafe($val) !== $exp) $badFails[] = $k; '
                '  } '
                '  $closureRes[] = ["i" => $i, "fails" => $badFails, "neg" => $csvSafe("-42.50")]; '
                '} '
                'echo json_encode(["fn_fails" => $fnFail, "si_fails" => $siFail, "store_fails" => $storeFail, "closures" => $closureRes]);'
            )
            csv_u8_out = json.loads(
                _run_php_cli(h, csv_u8_probe_php, args=[str(h.repo_root), matrix_json])
            )
            assert csv_u8_out["fn_fails"] == [], f"sc_is_csv_formula failures: {csv_u8_out!r}"
            assert csv_u8_out["si_fails"] == [], f"DEFECT-P2-16: sc_si_safe_csv_cell failures: {csv_u8_out!r}"
            assert csv_u8_out["store_fails"] == [], (
                f"DEFECT-P2-11-R2/14/16: store_csv matrix failures: {csv_u8_out!r}"
            )
            closures = csv_u8_out["closures"]
            assert len(closures) == 13, f"Expected 13 $csvSafe closures in handlers/erp_api.php, got {len(closures)}"
            for cl in closures:
                assert cl["fails"] == [] and cl["neg"] == "-42.50", (
                    f"DEFECT-P2-11-R2/14/16: erp_api.php $csvSafe[{cl['i']}] failed: {cl!r}"
                )

            stream_csv_proc = subprocess.run(
                [
                    "php",
                    "-d",
                    "display_errors=0",
                    "-d",
                    f"sys_temp_dir={h.php_tmp_dir}",
                    "-d",
                    "sendmail_path=/bin/true",
                    "-r",
                    (
                        'require $argv[1] . "/includes/csv_safety.php"; '
                        'require $argv[1] . "/includes/erp_db.php"; '
                        '$matrix = json_decode($argv[2], true, 512, JSON_THROW_ON_ERROR); '
                        '$rows = []; '
                        'foreach ($matrix as [$k, $hx, $pref]) { $rows[] = [$k, (string) hex2bin($hx)]; } '
                        '$rows[] = ["neg", "-42.50"]; '
                        'sc_erp_stream_csv("u8.csv", ["Tag", "Val"], $rows);'
                    ),
                    str(h.repo_root),
                    matrix_json,
                ],
                env=h.clean_php_env(),
                capture_output=True,
                check=True,
            )
            for tag_u8, raw_u8, need_pref in u8_matrix:
                if need_pref:
                    assert (b"'" + raw_u8) in stream_csv_proc.stdout, (
                        f"DEFECT-P2-11-R2/14/16: sc_erp_stream_csv failed on {tag_u8}: {raw_u8!r}"
                    )
                else:
                    assert raw_u8 in stream_csv_proc.stdout and (b"'" + raw_u8) not in stream_csv_proc.stdout, (
                        f"DEFECT-P2-11-R2/14/16: sc_erp_stream_csv unexpectedly altered benign {tag_u8}: {raw_u8!r}"
                    )
            assert b"-42.50" in stream_csv_proc.stdout and b"'-42.50" not in stream_csv_proc.stdout, (
                f"DEFECT-P2-14: sc_erp_stream_csv corrupted numeric -42.50: {stream_csv_proc.stdout!r}"
            )
        finally:
            h.write_secrets()

    # 3) Isolated temp SQLite copies inside h.tmp_root: migrations + formatted self-phone scrubber + override preservation
    assert h.new_client().get("/app").status == 200
    with tempfile.TemporaryDirectory(prefix="sc_erp_t307_", dir=str(h.tmp_root)) as tmp_d:
        copy_a = Path(tmp_d) / "copy_a_legacy.sqlite3"
        copy_b = Path(tmp_d) / "copy_b_custom.sqlite3"
        shutil.copy2(h.erp_db_file, copy_a)
        shutil.copy2(h.erp_db_file, copy_b)

        conn_a = sqlite3.connect(str(copy_a), timeout=4.0)
        try:
            with conn_a:
                conn_a.execute(
                    "UPDATE users SET phone = '+20 11 1456-7886', email = 'RESERVATION@SEACOLLEGEDIVECLUB.COM' WHERE username = 'lara.care'"
                )
                conn_a.execute(
                    "UPDATE users SET phone = '+20 11 1456-7886', email = 'RESERVATION@SEACOLLEGEDIVECLUB.COM', updated_at = '' WHERE username = 'website.online'"
                )
                conn_a.execute(
                    "UPDATE app_system_settings SET setting_val = '+20 11 1456-7886', updated_by = 'SYSTEM' WHERE setting_key = 'official_whatsapp'"
                )
                conn_a.execute(
                    "UPDATE app_system_settings SET setting_val = 'RESERVATION@SEACOLLEGEDIVECLUB.COM', updated_by = 'SYSTEM' WHERE setting_key = 'official_email'"
                )
                dirty_phones = (
                    "+20 10 3399 1525",
                    "+20 11 1456 7886",
                    "+20-100-110-6266",
                    "+20/10\u20133399\u20141525",
                    "+20\u00a011\u00a01456\u00a07886",
                    "+491701234567",
                )
                for idx_p, dirty_ph in enumerate(dirty_phones):
                    ev_k = f"dirty_wl_{idx_p}_{uid}"
                    vo_k = f"SLB-D{idx_p}{uid[:4].upper()}"
                    ga_u = f"guest.dirty{idx_p}.{uid[:4]}"
                    conn_a.execute(
                        "INSERT INTO website_leads_crm (event_id, received_at, lead_type, lang, guest_name, phone, email, interest_items, people, trip_date, status) "
                        "VALUES (?, '2026-12-22T00:00:00Z', 'BOOKING', 'en', ?, ?, '', 'OWD', 1, '2027-01-15', 'NEW')",
                        (ev_k, f"Guest {idx_p}", dirty_ph),
                    )
                    conn_a.execute(
                        "INSERT INTO reservations_fact (voucher_no, trip_date, period_week, period_month, period_quarter, period_year, branch_code, channel, hotel_name, trip_name, adults, total_pax, divers_names, guest_phone, sales_rep, executor, payment_status, booking_state, workflow_stage, source_file) "
                        "VALUES (?, '2027-01-15', '2027-W02', '2027-01', '2027-Q1', '2027', 'WEBSITE', 'SELLER_SHARE_LINK', 'Savoy', 'OWD', 1, 1, ?, ?, 'FADY', 'SEA_COLLEGE', 'OPEN_REST', 'EXECUTED', 'CONFIRMED_OPS', 'SELLER_SHARE_LINK')",
                        (vo_k, f"Diver {idx_p}", dirty_ph),
                    )
                    conn_a.execute(
                        "INSERT INTO guest_customer_accounts (username, created_at, updated_at, guest_name, guest_phone, guest_phone_norm, guest_email) "
                        "VALUES (?, '2026-12-22T00:00:00Z', '2026-12-22T00:00:00Z', ?, ?, ?, '')",
                        (ga_u, f"Acc {idx_p}", dirty_ph, dirty_ph),
                    )
        finally:
            conn_a.close()

        _run_php_cli(
            h,
            'require $argv[1] . "/includes/erp_db.php"; '
            '$pdo = sc_erp_pdo(); if (!$pdo) exit(2); '
            'sc_erp_cleanup_duplicate_online_reservations($pdo); echo "OK";',
            extra_env={"SC_ERP_DB_PATH": str(copy_a)},
            args=[str(h.repo_root)],
        )

        conn_a2 = sqlite3.connect(str(copy_a), timeout=4.0)
        try:
            lara_u = conn_a2.execute("SELECT phone, email FROM users WHERE username = 'lara.care'").fetchone()
            web_u = conn_a2.execute("SELECT phone, email FROM users WHERE username = 'website.online'").fetchone()
            sys_wa = conn_a2.execute("SELECT setting_val FROM app_system_settings WHERE setting_key = 'official_whatsapp'").fetchone()[0]
            sys_em = conn_a2.execute("SELECT setting_val FROM app_system_settings WHERE setting_key = 'official_email'").fetchone()[0]
            assert lara_u == ("+201033991525", "info@seacollegediveclub.com"), f"lara.care migration failed: {lara_u!r}"
            assert web_u[1] == "info@seacollegediveclub.com" and re.sub(r"\D+", "", web_u[0]) == "201033991525"
            assert sys_wa == "+20 10 3399 1525" and sys_em == "info@seacollegediveclub.com"

            wl_phones = [
                conn_a2.execute("SELECT phone FROM website_leads_crm WHERE event_id = ?", (f"dirty_wl_{i}_{uid}",)).fetchone()[0]
                for i in range(6)
            ]
            rf_phones = [
                conn_a2.execute("SELECT guest_phone FROM reservations_fact WHERE voucher_no = ?", (f"SLB-D{i}{uid[:4].upper()}",)).fetchone()[0]
                for i in range(6)
            ]
            ga_phones = [
                conn_a2.execute("SELECT guest_phone, guest_phone_norm FROM guest_customer_accounts WHERE username = ?", (f"guest.dirty{i}.{uid[:4]}",)).fetchone()
                for i in range(6)
            ]
            assert wl_phones == ["", "", "", "", "", "+491701234567"], f"Formatted self-phone scrub failed on website_leads_crm: {wl_phones!r}"
            assert rf_phones == ["", "", "", "", "", "+491701234567"], f"Formatted self-phone scrub failed on reservations_fact: {rf_phones!r}"
            assert ga_phones == [("", ""), ("", ""), ("", ""), ("", ""), ("", ""), ("+491701234567", "+491701234567")], (
                f"Formatted self-phone scrub failed on guest_customer_accounts: {ga_phones!r}"
            )
        finally:
            conn_a2.close()

        # Copy B: custom non-Sayed overrides preserved
        conn_b = sqlite3.connect(str(copy_b), timeout=4.0)
        try:
            with conn_b:
                conn_b.execute(
                    "UPDATE users SET phone = '+201099887766', email = 'vip.lara@seacollegediveclub.com' WHERE username = 'lara.care'"
                )
                conn_b.execute(
                    "UPDATE users SET phone = '+201099887766', email = 'online.custom@seacollegediveclub.com', updated_at = '2026-12-01T00:00:00Z' WHERE username = 'website.online'"
                )
                conn_b.execute(
                    "UPDATE app_system_settings SET setting_val = '+20 10 9988 7766', updated_by = 'eng.sayed' WHERE setting_key = 'official_whatsapp'"
                )
                conn_b.execute(
                    "UPDATE app_system_settings SET setting_val = 'custom@seacollegediveclub.com', updated_by = 'eng.sayed' WHERE setting_key = 'official_email'"
                )
        finally:
            conn_b.close()

        _run_php_cli(
            h,
            'require $argv[1] . "/includes/erp_db.php"; $pdo = sc_erp_pdo(); if (!$pdo) exit(2); echo "OK";',
            extra_env={"SC_ERP_DB_PATH": str(copy_b)},
            args=[str(h.repo_root)],
        )
        conn_b2 = sqlite3.connect(str(copy_b), timeout=4.0)
        try:
            assert conn_b2.execute("SELECT phone, email FROM users WHERE username = 'lara.care'").fetchone() == (
                "+201099887766",
                "vip.lara@seacollegediveclub.com",
            )
            assert conn_b2.execute("SELECT phone, email FROM users WHERE username = 'website.online'").fetchone() == (
                "+201099887766",
                "online.custom@seacollegediveclub.com",
            )
            assert (
                conn_b2.execute("SELECT setting_val FROM app_system_settings WHERE setting_key = 'official_whatsapp'").fetchone()[0]
                == "+20 10 9988 7766"
            )
            assert (
                conn_b2.execute("SELECT setting_val FROM app_system_settings WHERE setting_key = 'official_email'").fetchone()[0]
                == "custom@seacollegediveclub.com"
            )
        finally:
            conn_b2.close()

    # 4) Ecosystem invariants: frozen lara_is_escalation_message + lara_detect_language SHA-256, disk lara_only + info@seacollegediveclub.com, Apps Script doPost(), ERP demo & SKILL.md guards
    brain_lines = (h.repo_root / "includes" / "lara_concierge_brain.php").read_text(encoding="utf-8").splitlines(keepends=True)
    frozen_esc_slice = "".join(brain_lines[165:181]).encode("utf-8")
    assert hashlib.sha256(frozen_esc_slice).hexdigest() == "e205a347df83ba2542d6ff7264a514ab4fd32d68ca2171b348afa5e8caf1de2d", (
        "Frozen lara_concierge_brain.php lara_is_escalation_message() SHA-256 invariant violated!"
    )
    frozen_slice = "".join(brain_lines[58:181]).encode("utf-8")
    assert hashlib.sha256(frozen_slice).hexdigest() == "ab9174e148e8469ddd63e91644bda1611bf1275ae0c7f23ffd99f213782b434c", (
        "Frozen lara_concierge_brain.php:59-181 SHA-256 invariant violated!"
    )
    disk_cfg = json.loads(
        _run_php_cli(
            h,
            'require $argv[1] . "/config/site_config.php"; echo json_encode(["mode" => LARA_STAGE_MODE, "email" => LARA_RESERVATION_EMAIL]);',
            args=[str(h.repo_root)],
        )
    )
    assert disk_cfg == {"mode": "lara_only", "email": "info@seacollegediveclub.com"}, (
        f"Expected disk lara_only + info@seacollegediveclub.com, got {disk_cfg!r}"
    )

    apps_script = h.repo_root / "docs" / "apps_script_crm_webhook.js"
    chk_js = subprocess.run(["node", "--check", str(apps_script)], capture_output=True, text=True, check=False)
    assert chk_js.returncode == 0, f"node --check apps_script_crm_webhook.js failed: {chk_js.stderr}"

    node_vm_probe = (
        "const fs = require('fs'), vm = require('vm');\n"
        "const code = fs.readFileSync(process.argv[1], 'utf8');\n"
        "const sheets = {};\n"
        "const mkSheet = (n) => ({\n"
        "  getName: () => n, rows: [],\n"
        "  appendRow(r) { this.rows.push(r); },\n"
        "  getLastRow() { return this.rows.length + 1; },\n"
        "  getLastColumn() { return this.rows.reduce((m, r) => Math.max(m, r.length), 0); },\n"
        "  getRange(r, c, nr = 1, nc = 1) {\n"
        "    const self = this;\n"
        "    return {\n"
        "      getValues() {\n"
        "        const out = [];\n"
        "        for (let i = 0; i < nr; i++) {\n"
        "          const row = self.rows[r - 2 + i] || [];\n"
        "          const slice = [];\n"
        "          for (let j = 0; j < nc; j++) slice.push(row[c - 1 + j] === undefined ? '' : row[c - 1 + j]);\n"
        "          out.push(slice);\n"
        "        }\n"
        "        return out;\n"
        "      },\n"
        "      setValues(vals) {\n"
        "        for (let i = 0; i < vals.length; i++) {\n"
        "          const ri = r - 2 + i;\n"
        "          if (ri < 0) continue;\n"
        "          while (self.rows.length <= ri) self.rows.push([]);\n"
        "          for (let j = 0; j < vals[i].length; j++) self.rows[ri][c - 1 + j] = vals[i][j];\n"
        "        }\n"
        "        return this;\n"
        "      },\n"
        "      setValue(v) { return this.setValues([[v]]); }\n"
        "    };\n"
        "  }\n"
        "});\n"
        "['Leads', 'Google_Ads_OCT_Export', 'Newsletter', 'Checkins', 'WhatsApp_Clicks'].forEach(n => sheets[n] = mkSheet(n));\n"
        "const ctx = {\n"
        "  SpreadsheetApp: { getActiveSpreadsheet: () => ({ getSheetByName: (n) => sheets[n] || null, insertSheet: (n) => (sheets[n] = mkSheet(n)) }) },\n"
        "  Utilities: { formatDate: () => '2026-12-22 12:00:00+02:00' },\n"
        "  ContentService: { MimeType: { JSON: 'json' }, createTextOutput: (s) => ({ text: s, setMimeType() { return this; } }) }\n"
        "};\n"
        "vm.createContext(ctx);\n"
        "vm.runInContext(code, ctx);\n"
        "const r1 = ctx.doPost({ postData: { contents: JSON.stringify({ type: 'lead', form_id: 'seller_link_booking', event_id: 'slb_1', name: 'Guest1', sales_rep: 'FADY', seller_branch: 'CYRENE', gclid: 'EAIaIQ_slb', estimated_total_eur: 165 }) } });\n"
        "const r2 = ctx.doPost({ postData: { contents: JSON.stringify({ type: 'lead', form_id: 'ny2027_vip_followup', event_id: 'ny27_1', name: 'Guest2', goal_id: 'zero_to_30m', estimated_total_eur: 600 }) } });\n"
        "console.log(JSON.stringify({ r1: JSON.parse(r1.text), r2: JSON.parse(r2.text), leads: sheets.Leads.rows, oct: sheets.Google_Ads_OCT_Export.rows }));\n"
    )
    vm_proc = subprocess.run(["node", "-e", node_vm_probe, str(apps_script)], capture_output=True, text=True, check=True)
    vm_out = json.loads(vm_proc.stdout)
    assert vm_out["r1"]["ok"] is True and vm_out["r2"]["ok"] is True
    assert len(vm_out["leads"]) == 2 and "FADY" in vm_out["leads"][0] and "CYRENE" in vm_out["leads"][0]
    assert "zero_to_30m" in vm_out["leads"][1]
    assert len(vm_out["oct"]) == 1 and vm_out["oct"][0][0] == "EAIaIQ_slb"

    erp_demo = h.repo_root.parent / "sea-college-erp-demo"
    if (erp_demo / "executive-report" / "app.js").is_file() and (erp_demo / "index.html").is_file():
        chk_demo = subprocess.run(
            ["node", "--check", str(erp_demo / "executive-report" / "app.js")],
            capture_output=True,
            text=True,
            check=False,
        )
        assert chk_demo.returncode == 0, f"ERP demo app.js syntax error: {chk_demo.stderr}"
        demo_probe = (
            "const fs = require('fs'), vm = require('vm');\n"
            "const html = fs.readFileSync(process.argv[1], 'utf8');\n"
            "const m = html.match(/function buildVoucherDispatchLinks\\(v\\)\\s*\\{[\\s\\S]*?\\n\\s{4}\\}/);\n"
            "if (!m) throw new Error('buildVoucherDispatchLinks missing');\n"
            "const ctx = { state: { products: [{ code: 'OWD', name_en: 'PADI Open Water Course' }] }, encodeURIComponent };\n"
            "vm.createContext(ctx);\n"
            "vm.runInContext(m[0], ctx);\n"
            "const out = ctx.buildVoucherDispatchLinks({ voucher_no: 'VO-101', qr_token: 'QR-1', trip_date: '2027-01-10', pickup_time: '07:50', guest_name: 'Anna', nationality: 'DE', hotel_code: 'SAVOY', room_no: '205', adults: 2, children: 0, product_code: 'OWD', total_eur: 800, payment_status: 'PAID', rest_amount: 0, rest_currency: 'EUR' });\n"
            "console.log(JSON.stringify(out));\n"
        )
        dp_proc = subprocess.run(
            ["node", "-e", demo_probe, str(erp_demo / "index.html")],
            capture_output=True,
            text=True,
            check=True,
        )
        dp_links = json.loads(dp_proc.stdout)
        assert dp_links["laraWa"].startswith("https://wa.me/201033991525?text=")
        assert dp_links["sayedWa"] == ""
        assert dp_links["laraMail"].startswith("mailto:info@seacollegediveclub.com?")
        dec_card = urllib.parse.unquote(dp_links["laraWa"].split("text=", 1)[1])
        assert "+20 10 3399 1525" in dec_card and "info@seacollegediveclub.com" in dec_card
        _assert_no_sayed_markers(dec_card, "ERP demo guest voucher card text")

    skills_root = Path("/home/antigravity/.gemini/skills")
    if skills_root.is_dir():
        for sk_name in ("lara-customer-care", "ayman-website-developer"):
            sk_path = skills_root / sk_name / "SKILL.md"
            if sk_path.is_file():
                sk_txt = sk_path.read_text(encoding="utf-8")
                assert sk_txt.startswith("---\n") and f"name: {sk_name}" in sk_txt[:300]
                assert "whatsapp-status" not in sk_txt
                assert "https://web.whatsapp.com" not in sk_txt
                if sk_name == "lara-customer-care":
                    assert "is_file(" in sk_txt and "function_exists(" in sk_txt


# ==============================================================================
# Tier 4 — Real Playwright Chromium E2E Scenarios (3 Scenarios: F12-T4-01 .. F12-T4-03)
# ==============================================================================
def test_f12_t4_01(h: E2EHarness) -> None:
    """Desktop /new-year-2027 Full Interactive Campaign Journey."""
    with h.browser_page() as (ctx, page, diag):
        try:
            ctx.grant_permissions(["clipboard-read", "clipboard-write"], origin=h.base_url)
        except BaseException:
            pass

        resp = page.goto(f"{h.base_url}/new-year-2027", wait_until="domcontentloaded")
        assert resp is not None and resp.status == 200
        page.wait_for_timeout(200)

        # 1) Live Cairo countdown non-NaN numeric segments
        cd = page.locator("[data-ny2027-countdown], [data-countdown], .ny2027-countdown").first
        assert cd.count() == 1, "Missing live Cairo countdown container on /new-year-2027"
        cd_txt = cd.inner_text()
        assert "NaN" not in cd_txt and "undefined" not in cd_txt and re.search(r"\d", cd_txt), (
            f"Invalid countdown display: {cd_txt!r}"
        )

        # 2) Poll vote (ny2027_poll_vote) -> persists across reload -> immediate challenge_submit & vip_followup
        poll_ctrl = page.locator(
            '[data-goal-id="first_breath"], [data-goal="first_breath"], input[name="goal_id"][value="first_breath"]'
        ).first
        assert poll_ctrl.count() == 1, "Missing first_breath poll option on /new-year-2027"
        tag_name = poll_ctrl.evaluate("el => el.tagName.toLowerCase()")
        with page.expect_response(
            lambda r: "/handlers/ny2027_engage.php" in r.url and r.request.method == "POST",
            timeout=8000,
        ) as poll_resp_info:
            if tag_name == "input":
                poll_ctrl.check()
                poll_form = poll_ctrl.locator("xpath=ancestor::form").first
                sub = poll_form.locator('button[type="submit"], input[type="submit"]').first
                if sub.count() > 0:
                    sub.click()
            else:
                poll_ctrl.click()
        poll_resp = poll_resp_info.value
        assert poll_resp.status == 200, f"Poll vote POST returned {poll_resp.status}"
        assert poll_resp.json().get("ok") is True

        # Immediate challenge_submit in the same session (must NOT hit 429)
        chal_form = page.locator(
            'form:has(input[name="action"][value="challenge_submit"]), form[data-ny2027-form="challenge_submit"], form[data-action="challenge_submit"]'
        ).first
        assert chal_form.count() == 1, "Missing challenge_submit form on /new-year-2027"
        if chal_form.locator('input[name="goal_id"][type="radio"]').count() > 0:
            chal_form.locator('input[name="goal_id"][type="radio"]').first.check()
        if chal_form.locator('input[name="name"]').count() > 0:
            chal_form.locator('input[name="name"]').first.fill("Elena Challenge E2E")
        if chal_form.locator('input[name="email"]').count() > 0:
            chal_form.locator('input[name="email"]').first.fill("elena.ny@example.com")
        if chal_form.locator('input[name="phone"]').count() > 0:
            chal_form.locator('input[name="phone"]').first.fill("+491709991122")
        if chal_form.locator('textarea[name="dive_goal_note"], input[name="dive_goal_note"]').count() > 0:
            chal_form.locator('textarea[name="dive_goal_note"], input[name="dive_goal_note"]').first.fill(
                "Log 10 Red Sea dives in Jan 2027!"
            )
        if chal_form.locator('input[type="checkbox"]').count() > 0:
            chal_form.locator('input[type="checkbox"]').first.check()
        with page.expect_response(
            lambda r: "/handlers/ny2027_engage.php" in r.url and r.request.method == "POST",
            timeout=8000,
        ) as chal_resp_info:
            chal_form.locator('button[type="submit"]').first.click()
        assert chal_resp_info.value.status == 200, (
            f"challenge_submit POST returned {chal_resp_info.value.status}"
        )

        # 3) VIP Follow-Up submit -> 200 confirmation message (same session, zero 429)
        vip_form = page.locator(
            'form:has(input[name="action"][value="vip_followup"]), form[data-ny2027-form="vip_followup"], form[data-action="vip_followup"]'
        ).first
        assert vip_form.count() == 1, "Missing VIP follow-up form on /new-year-2027"
        if vip_form.locator('input[name="goal_id"][type="radio"]').count() > 0:
            vip_form.locator('input[name="goal_id"][type="radio"]').first.check()
        vip_form.locator('input[name="name"]').first.fill("Daniel VIP E2E")
        if vip_form.locator('input[name="email"]').count() > 0:
            vip_form.locator('input[name="email"]').first.fill("daniel.vip@example.com")
        if vip_form.locator('input[name="phone"]').count() > 0:
            vip_form.locator('input[name="phone"]').first.fill("+447700900333")
        if vip_form.locator('input[type="checkbox"]').count() > 0:
            vip_form.locator('input[type="checkbox"]').first.check()
        with page.expect_response(
            lambda r: "/handlers/ny2027_engage.php" in r.url and r.request.method == "POST",
            timeout=8000,
        ) as vip_resp_info:
            vip_form.locator('button[type="submit"]').first.click()
        vip_resp = vip_resp_info.value
        assert vip_resp.status == 200, f"VIP follow-up POST returned {vip_resp.status}"
        assert vip_resp.json().get("ok") is True
        vip_done = vip_form.locator("[data-ny2027-vip-done], .form-status.is-ok").first
        vip_done.wait_for(state="visible", timeout=4000)
        assert not vip_done.is_hidden() and vip_done.inner_text().strip() != "", (
            "Expected visible non-empty DOM confirmation message after VIP follow-up submit"
        )

        # Verify poll persistence across page reload
        page.reload(wait_until="domcontentloaded")
        page.wait_for_timeout(250)
        stats_after = h.new_client().get("/handlers/ny2027_engage.php?action=poll_stats").json()
        assert stats_after["counts"]["first_breath"] >= 1, (
            f"Expected persisted first_breath vote after reload, got {stats_after!r}"
        )

        # 4) Starter Kit "Add Kit" -> updates [data-minicart] & [data-cart-input]
        add_btn = page.locator("main [data-add-to-cart]").first
        assert add_btn.count() == 1, "Missing Starter Kit [data-add-to-cart] button on /new-year-2027"
        kit_id = add_btn.get_attribute("data-id") or ""
        add_btn.click()
        page.wait_for_timeout(120)

        minicart = page.locator("[data-minicart]").first
        assert not minicart.is_hidden(), "Expected [data-minicart] visible after adding NY2027 starter kit"
        assert "1" in page.locator("[data-minicart-count]").first.inner_text()
        has_cart_input_on_page = page.locator("[data-cart-input]").count() > 0
        if has_cart_input_on_page:
            assert kit_id in page.locator("[data-cart-input]").first.input_value()
        else:
            stored_cart = page.evaluate("() => localStorage.getItem('sc_cart') || ''")
            assert kit_id in stored_cart, f"Starter kit {kit_id!r} missing from localStorage.sc_cart"

        # 5) .allow-select Copy Caption button copies cleanly WITHOUT triggering Copy Guard toast
        allow_sel = page.locator("main .allow-select").first
        assert allow_sel.count() == 1, "Missing .allow-select caption element on /new-year-2027"
        copy_ev_prevented = allow_sel.evaluate(
            """el => {
                const ev = new ClipboardEvent('copy', { bubbles: true, cancelable: true });
                return !el.dispatchEvent(ev);
            }"""
        )
        assert not copy_ev_prevented, "Copy Guard blocked copy event inside .allow-select!"
        copy_btn = page.locator(
            'main [data-copy-caption], main [data-ny2027-copy], main [data-copy-text], main [data-copy], main button[class*="copy"]'
        ).first
        assert copy_btn.count() == 1, "Missing Copy Caption button inside <main> on /new-year-2027"
        copy_btn.click()
        page.wait_for_timeout(100)
        assert page.locator(".copy-guard-toast.is-visible").count() == 0, (
            "Copy Guard toast triggered while copying .allow-select caption!"
        )

        # 6) Canvas PNG Share Card generator executes toDataURL('image/png') cleanly
        canvas_info = page.evaluate(
            """() => {
                const c = document.querySelector('main canvas');
                if (!c) return null;
                const dataUrl = c.toDataURL('image/png');
                const ctx = c.getContext('2d');
                let nonZero = 0;
                const colors = new Set();
                if (ctx && c.width > 0 && c.height > 0) {
                    const imgData = ctx.getImageData(0, 0, Math.min(120, c.width), Math.min(120, c.height)).data;
                    for (let i = 0; i < imgData.length; i += 4) {
                        if (imgData[i + 3] > 0) nonZero++;
                        if (colors.size < 16) colors.add(imgData[i] + ',' + imgData[i + 1] + ',' + imgData[i + 2]);
                    }
                }
                return { width: c.width, height: c.height, prefix: dataUrl.slice(0, 24), len: dataUrl.length, nonZero, colorCount: colors.size };
            }"""
        )
        assert canvas_info is not None, "Missing <canvas> Share Card on /new-year-2027"
        assert canvas_info["width"] == 1080 and canvas_info["height"] == 1350, (
            f"Expected 1080x1350 Share Card canvas, got {canvas_info}"
        )
        assert canvas_info["prefix"].startswith("data:image/png;base64,"), f"Invalid PNG data URL: {canvas_info}"
        assert canvas_info["len"] > 2000 and canvas_info["nonZero"] > 50 and canvas_info["colorCount"] >= 3, (
            f"Share Card canvas appears blank/uniform: {canvas_info}"
        )

        # 7) #lara-drawer opens on click and closes on Escape
        drawer = page.locator("#lara-drawer").first
        assert drawer.is_hidden(), "#lara-drawer should start hidden"
        lara_btn = page.locator(".lara-float[data-lara-toggle]").first
        lara_btn.click()
        page.wait_for_timeout(80)
        assert not drawer.is_hidden(), "#lara-drawer did not open on click"
        assert lara_btn.get_attribute("aria-expanded") == "true"
        page.keyboard.press("Escape")
        page.wait_for_timeout(80)
        assert drawer.is_hidden(), "#lara-drawer did not close on Escape"
        assert lara_btn.get_attribute("aria-expanded") == "false"

        if not has_cart_input_on_page:
            minicart.locator("a").first.click()
            page.wait_for_url("**/prices**", timeout=8000)
            page.wait_for_timeout(120)
            assert kit_id in page.locator("[data-cart-input]").first.input_value(), (
                f"Starter kit {kit_id!r} missing from [data-cart-input] on /prices after minicart click"
            )

        assert not diag.page_errors, f"Page JS errors on /new-year-2027: {diag.page_errors}"
        assert not diag.console_errors, f"Console errors on /new-year-2027: {diag.console_errors}"
        assert not diag.csp_violations, f"CSP violations on /new-year-2027: {diag.csp_violations}"
        assert not diag.failed_assets, f"Failed assets on /new-year-2027: {diag.failed_assets}"


def test_f12_t4_02(h: E2EHarness) -> None:
    """Mobile (390x844) Arabic RTL /ar/new-year-2027 & Mobile item.php #lara-drawer."""
    with h.browser_page(locale="ar-EG", viewport={"width": 390, "height": 844}) as (_, page, diag):
        # 1) Mobile Arabic RTL /ar/new-year-2027 zero overflow
        r1 = page.goto(f"{h.base_url}/ar/new-year-2027", wait_until="domcontentloaded")
        assert r1 is not None and r1.status == 200
        page.wait_for_timeout(150)

        ar_metrics = page.evaluate(
            """() => ({
                dir: document.documentElement.getAttribute('dir'),
                lang: document.documentElement.getAttribute('lang'),
                scrollWidth: document.documentElement.scrollWidth,
                innerWidth: window.innerWidth,
            })"""
        )
        assert ar_metrics["dir"] == "rtl" and ar_metrics["lang"] == "ar"
        assert ar_metrics["scrollWidth"] <= ar_metrics["innerWidth"] + 2, (
            f"Mobile RTL overflow on /ar/new-year-2027: {ar_metrics}"
        )

        # 2) Mobile item.php .mobile-item-bar [data-lara-toggle] opens & dismisses #lara-drawer
        r2 = page.goto(f"{h.base_url}/ar/courses/padi-open-water-diver-sharm-el-sheikh", wait_until="domcontentloaded")
        assert r2 is not None and r2.status == 200
        page.wait_for_timeout(100)

        lara_mobile_btn = page.locator(".mobile-item-bar [data-lara-toggle]").first
        assert lara_mobile_btn.count() == 1 and lara_mobile_btn.is_visible(), (
            "Expected visible [data-lara-toggle] inside .mobile-item-bar at 390x844"
        )
        drawer = page.locator("#lara-drawer").first
        assert drawer.is_hidden()
        lara_mobile_btn.click()
        page.wait_for_timeout(80)
        assert not drawer.is_hidden(), "Clicking .mobile-item-bar [data-lara-toggle] failed to open #lara-drawer"
        assert lara_mobile_btn.get_attribute("aria-expanded") == "true"

        close_btn = drawer.locator("[data-lara-close]").first
        if close_btn.is_visible():
            close_btn.click()
        else:
            page.keyboard.press("Escape")
        page.wait_for_timeout(80)
        assert drawer.is_hidden(), "Failed to dismiss #lara-drawer on mobile item.php"

        assert not diag.page_errors, f"Mobile RTL JS errors: {diag.page_errors}"
        assert not diag.console_errors, f"Mobile RTL console errors: {diag.console_errors}"
        assert not diag.csp_violations, f"Mobile RTL CSP violations: {diag.csp_violations}"
        assert not diag.failed_assets, f"Mobile RTL failed assets: {diag.failed_assets}"


def test_f12_t4_03(h: E2EHarness) -> None:
    """Playwright post-epoch Cairo 2027 countdown rollover, 5-way Copy Guard Range matrix, multi-item [data-add-kit] USD sync & AR canvas."""
    with h.browser_page() as (_, page, diag):
        # Mock clock starting 2 seconds before Cairo 2027 midnight (2026-12-31T23:59:58+02:00 = 1798754398000)
        page.add_init_script(
            "window.__scMockNow = 1798754398000; Date.now = function() { return window.__scMockNow; };"
        )
        resp = page.goto(f"{h.base_url}/new-year-2027", wait_until="domcontentloaded")
        assert resp is not None and resp.status == 200

        # 1) Pre-midnight state across both mini & full countdowns: 00/00/00/02
        pre_cd = page.evaluate(
            """() => ['mini', 'full'].map(kind => {
                const box = document.querySelector(`[data-ny2027-countdown="${kind}"]`);
                if (!box) return null;
                return {
                    kind,
                    gridHidden: Boolean(box.querySelector('[data-cd-grid]')?.hidden),
                    liveHidden: Boolean(box.querySelector('[data-cd-live]')?.hidden),
                    tiles: ['d', 'h', 'm', 's'].map(u => (box.querySelector(`[data-cd-${u}]`)?.textContent || '').trim()),
                };
            })"""
        )
        for entry in pre_cd:
            assert entry is not None, f"Missing countdown variant: {pre_cd}"
            assert entry["gridHidden"] is False and entry["liveHidden"] is True
            assert tuple(entry["tiles"]) == ("00", "00", "00", "02"), f"Unexpected pre-midnight tiles: {entry}"

        # Advance clock past Cairo 2027 epoch -> verify live rollover & 00/00/00/00 clamp
        page.evaluate("() => { window.__scMockNow = 1800007200000; }")
        page.wait_for_timeout(1150)
        post_cd = page.evaluate(
            """() => ['mini', 'full'].map(kind => {
                const box = document.querySelector(`[data-ny2027-countdown="${kind}"]`);
                return {
                    kind,
                    gridHidden: Boolean(box.querySelector('[data-cd-grid]')?.hidden),
                    liveHidden: Boolean(box.querySelector('[data-cd-live]')?.hidden),
                    liveText: (box.querySelector('[data-cd-live]')?.textContent || '').trim(),
                    tiles: ['d', 'h', 'm', 's'].map(u => (box.querySelector(`[data-cd-${u}]`)?.textContent || '').trim()),
                };
            })"""
        )
        for entry in post_cd:
            assert entry["gridHidden"] is True and entry["liveHidden"] is False, f"Post-epoch rollover failed: {entry}"
            assert "2027" in entry["liveText"], f"Missing '2027' in live banner: {entry}"
            assert tuple(entry["tiles"]) == ("00", "00", "00", "00"), f"Tiles not clamped to 00: {entry}"

        # 2) 5-way Copy Guard DOM Range boundary matrix
        cg_matrix = page.evaluate(
            """() => {
                const runCopyCase = (setupSelectionFn, dispatchTargetSel) => {
                    const toast = document.querySelector('.copy-guard-toast');
                    if (toast) toast.classList.remove('is-visible');
                    const sel = window.getSelection();
                    sel.removeAllRanges();
                    setupSelectionFn(sel);
                    const dt = new DataTransfer();
                    dt.setData('text/plain', 'SENTINEL_ORIG');
                    const ev = new ClipboardEvent('copy', { bubbles: true, cancelable: true, clipboardData: dt });
                    const target = document.querySelector(dispatchTargetSel);
                    target.dispatchEvent(ev);
                    const res = {
                        prevented: ev.defaultPrevented,
                        toastVisible: Boolean(document.querySelector('.copy-guard-toast.is-visible')),
                        clip: dt.getData('text/plain'),
                    };
                    sel.removeAllRanges();
                    return res;
                };
                const firstText = (el) => {
                    const w = document.createTreeWalker(el, NodeFilter.SHOW_TEXT);
                    return w.nextNode() || el;
                };
                return {
                    pureAllow: runCopyCase(sel => {
                        const r = document.createRange();
                        r.selectNodeContents(document.querySelector('#ny2027-cap-1'));
                        sel.addRange(r);
                    }, '#ny2027-cap-1'),
                    pureProtected: runCopyCase(sel => {
                        const r = document.createRange();
                        r.selectNodeContents(document.querySelector('#ny2027-review h2'));
                        sel.addRange(r);
                    }, '#ny2027-review h2'),
                    forwardMixed: runCopyCase(sel => {
                        const r = document.createRange();
                        r.setStart(firstText(document.querySelector('.ny2027-cap__head .ny2027-tag')), 0);
                        r.setEnd(firstText(document.querySelector('#ny2027-cap-1')), 4);
                        sel.addRange(r);
                    }, '#ny2027-cap-1'),
                    reverseMixed: runCopyCase(sel => {
                        const n1 = firstText(document.querySelector('#ny2027-cap-4'));
                        const n2 = firstText(document.querySelector('#ny2027-faq h2'));
                        sel.setBaseAndExtent(n1, 0, n2, 3);
                    }, '#ny2027-cap-4'),
                    crossCaption: runCopyCase(sel => {
                        const r = document.createRange();
                        r.setStart(firstText(document.querySelector('#ny2027-cap-1')), 0);
                        r.setEnd(firstText(document.querySelector('#ny2027-cap-2')), 4);
                        sel.addRange(r);
                    }, '#ny2027-cap-1'),
                };
            }"""
        )
        assert (
            cg_matrix["pureAllow"]["prevented"] is False
            and cg_matrix["pureAllow"]["toastVisible"] is False
            and cg_matrix["pureAllow"]["clip"] == "SENTINEL_ORIG"
        ), f"Copy Guard blocked pure .allow-select Range: {cg_matrix['pureAllow']}"
        for blocked_key in ("pureProtected", "forwardMixed", "reverseMixed", "crossCaption"):
            entry = cg_matrix[blocked_key]
            assert (
                entry["prevented"] is True
                and entry["toastVisible"] is True
                and "Sea College Dive Club" in entry["clip"]
            ), f"Copy Guard failed to block {blocked_key}: {entry}"

        # 3) Multi-item [data-add-kit] buttons (4 SKUs / €265 -> $286 on USD currency switch)
        kit_a = page.locator('[data-add-kit="restart_fins_refresher"]').first
        kit_b = page.locator('[data-add-kit="family_couples_same_boat"]').first
        assert kit_a.count() == 1 and kit_b.count() == 1
        kit_a.click()
        kit_b.click()
        page.wait_for_timeout(120)

        cart_ids = page.evaluate("() => (JSON.parse(localStorage.getItem('sc_cart') || '[]')).map(x => x.id)")
        assert cart_ids == ["check-dive", "dive-2", "dsd-2-boat", "snork-ras-adult"], f"Unexpected sc_cart IDs: {cart_ids}"
        assert "is-added" in (kit_a.get_attribute("class") or "")
        assert "is-added" in (kit_b.get_attribute("class") or "")
        assert "4" in page.locator("[data-minicart-count]").first.inner_text()
        assert "€265" in page.locator("[data-minicart-total]").first.inner_text()

        cur_sw = page.locator("[data-currency-switch]").first
        assert cur_sw.count() == 1
        cur_sw.select_option("USD")
        page.wait_for_timeout(100)
        usd_total = page.locator("[data-minicart-total]").first.inner_text()
        assert "$286" in usd_total and "€" not in usd_total, f"Expected live USD minicart conversion '$286', got {usd_total!r}"

        # 4) Arabic RTL /ar/new-year-2027 1080x1350 Canvas Share Card with Arabic guest name
        r_ar = page.goto(f"{h.base_url}/ar/new-year-2027", wait_until="domcontentloaded")
        assert r_ar is not None and r_ar.status == 200
        page.locator("[data-ny2027-card-theme]").first.select_option("tiran_wrecks")
        name_inp = page.locator("[data-ny2027-card-name]").first
        name_inp.fill("أحمد ومريم")
        name_inp.dispatch_event("input")
        page.wait_for_timeout(120)

        ar_card = page.evaluate(
            """() => {
                const c = document.querySelector('canvas[data-ny2027-canvas]');
                const dl = document.querySelector('[data-ny2027-card-dl]');
                if (!c || !dl) return null;
                const url = c.toDataURL('image/png');
                return { width: c.width, height: c.height, len: url.length, prefix: url.slice(0, 22), synced: dl.href === url };
            }"""
        )
        assert ar_card is not None
        assert ar_card["width"] == 1080 and ar_card["height"] == 1350
        assert ar_card["prefix"] == "data:image/png;base64," and ar_card["len"] > 5000 and ar_card["synced"] is True

        assert not diag.page_errors, f"F12-T4-03 page errors: {diag.page_errors}"
        assert not diag.console_errors, f"F12-T4-03 console errors: {diag.console_errors}"
        assert not diag.csp_violations, f"F12-T4-03 CSP violations: {diag.csp_violations}"
        assert not diag.failed_assets, f"F12-T4-03 failed assets: {diag.failed_assets}"


TIER1_F12_TESTS: list[TestSpec] = [
    TestSpec("F12-T1-01", 1, "F12", "/new-year-2027 8-language routing, 301 gclid redirects, sitemap & zero raw i18n keys", test_f12_t1_01),
    TestSpec("F12-T1-02", 1, "F12", "Sitewide NY2027 theme, .ny2027-bar/.ny2027-hero, global Sharm branding & 9-item nav budget", test_f12_t1_02),
    TestSpec("F12-T1-03", 1, "F12", "Core Angle: 2026 Year-in-Review & Gratitude (4.9, 3,270+, Adopt the Blue) precedes sales CTAs", test_f12_t1_03),
    TestSpec("F12-T1-04", 1, "F12", "Core Angles: Fresh starts/resolutions & smart spending clarity with 0% fake discounts", test_f12_t1_04),
    TestSpec("F12-T1-05", 1, "F12", "Campaign Elements: Challenge/Poll/UGC, 4 catalog-backed Starter Kits, VIP follow-ups, countdown & canvas", test_f12_t1_05),
    TestSpec("F12-T1-06", 1, "F12", "Lara lara_only + info@seacollegediveclub.com across UI, JSON-LD ContactPoint, llms.txt & /check-in", test_f12_t1_06),
    TestSpec("F12-T1-07", 1, "F12", "Talk-with-Lara #lara-drawer 6 quick links, topbar_lara & item.php mobile [data-lara-toggle]", test_f12_t1_07),
    TestSpec("F12-T1-08", 1, "F12", "GET /handlers/ny2027_engage.php?action=poll_stats returns SC_NO_SESSION JSON counts", test_f12_t1_08),
    TestSpec("F12-T1-09", 1, "F12", "POST /handlers/ny2027_engage.php persists CSV, ERP CRM, lara.care notification & webhook", test_f12_t1_09),
    TestSpec("F12-T1-10", 1, "F12", "wa_click_beacon.php 18-placement allowlist webhook & Hadeer 18-banner preservation", test_f12_t1_10),
    TestSpec("F12-T1-11", 1, "F12", "Seller brochure (/s/fady, /ar/s/fady, /s/website) & seller_link_booking.php lara_only + info@, dedup & online direct", test_f12_t1_11),
    TestSpec("F12-T1-12", 1, "F12", "Lara brain 6-zone multilingual hotel match, 8-lang WA links, review replies & offline simulate CLI", test_f12_t1_12),
]

TIER2_F12_TESTS: list[TestSpec] = [
    TestSpec("F12-T2-01", 2, "F12", "CSRF & cross-origin rejection on ny2027_engage.php returns 403 JSON with zero persistence", test_f12_t2_01),
    TestSpec("F12-T2-02", 2, "F12", "Honeypot silence, invalid action/goal 400/422 & XSS escaping in ny2027_engage.php & Inbox", test_f12_t2_02),
    TestSpec("F12-T2-03", 2, "F12", "CSV formula injection (=CMD|, +1+1, -2+2, @SUM) neutralized in ny2027_leads.csv & leads.csv", test_f12_t2_03),
    TestSpec("F12-T2-04", 2, "F12", "SC_HAS_CMS_WA_OVERRIDE preserves optional dual routing on Lara number & overrides on distinct number", test_f12_t2_04),
    TestSpec("F12-T2-05", 2, "F12", "Stage 2 LARA_STAGE_MODE='lara_only' zero Sayed leakage + lara_match_hotel_zone() resolution", test_f12_t2_05),
    TestSpec("F12-T2-06", 2, "F12", "360px Arabic RTL zero overflow, <bdi dir='ltr'> wrapping & 8-bundle CSS parity", test_f12_t2_06),
    TestSpec("F12-T2-07", 2, "F12", "ny2027_engage.php GET guard, 64KB 413 cap, malformed JSON 400, Origin/Referer spoof w/ valid CSRF 403 & tab/CR CSV safety", test_f12_t2_07),
    TestSpec("F12-T2-08", 2, "F12", "ny2027_engage.php anonymous vs detail challenge_submit, vip_followup 422 recovery without 429 & invalid lang fallback", test_f12_t2_08),
    TestSpec("F12-T2-09", 2, "F12", "wa_click_beacon.php/checkin/newsletter security, 1s IP throttle, /ny2027 alias 301s & NY2027 JSON-LD schema", test_f12_t2_09),
    TestSpec("F12-T2-10", 2, "F12", "seller_link_booking.php security & validation: 405 GET, 403 Origin, 419 CSRF, honeypot, 422 & self-phone guard", test_f12_t2_10),
    TestSpec("F12-T2-11", 2, "F12", "lara_email_concierge.php 19-case loop/spam precheck, self-phone filter, XSS/RTL HTML & lara_email_cron.php guards", test_f12_t2_11),
    TestSpec("F12-T2-12", 2, "F12", "Lara brain 23 non-hotel/idiom null traps, negated-cert/escalation/skip intents & hermetic env secret isolation", test_f12_t2_12),
    TestSpec("F12-T2-13", 2, "F12", "Admin api_settings_inbox.php Stage 1/2 422 validation, stale Sayed CC suppression, clear_secrets & 4-channel CSV safety", test_f12_t2_13),
]

TIER3_F12_TESTS: list[TestSpec] = [
    TestSpec("F12-T3-01", 3, "F12", "NY2027 Starter Kit cart -> lead_capture.php server repricing ignores spoofed client totals", test_f12_t3_01),
    TestSpec("F12-T3-02", 3, "F12", "ny2027_* per-action & cross-handler rate-limit bucket isolation in single cookie session", test_f12_t3_02),
    TestSpec("F12-T3-03", 3, "F12", "lara_only vs optional dual CMS override + isolated SQLite ERP users migration for lara.care -> info@", test_f12_t3_03),
    TestSpec("F12-T3-04", 3, "F12", "Cross-language /new-year-2027 -> #lara-drawer 8-lang WA greetings, quick links & lara_only info@ links", test_f12_t3_04),
    TestSpec("F12-T3-05", 3, "F12", "All 4 NY2027 starter kits combined repricing (€895), qty clamping, bogus SKU stripping & OPcache secrets rotation", test_f12_t3_05),
    TestSpec("F12-T3-06", 3, "F12", "Public-IP (X-Real-IP) stateless bot rate-limit 429 vs 7-bucket cross-handler isolation", test_f12_t3_06),
    TestSpec("F12-T3-07", 3, "F12", "Meta webhook -> Omnichannel CRM API RBAC, full ERP SQLite migrations + formatted self-phone scrubber & ecosystem parity", test_f12_t3_07),
]

TIER4_F12_TESTS: list[TestSpec] = [
    TestSpec("F12-T4-01", 4, "F12", "Desktop /new-year-2027 interactive journey: countdown, poll, kit cart, VIP, copy, canvas & drawer", test_f12_t4_01),
    TestSpec("F12-T4-02", 4, "F12", "Mobile (390x844) Arabic RTL /ar/new-year-2027 zero overflow & item.php #lara-drawer toggle", test_f12_t4_02),
    TestSpec("F12-T4-03", 4, "F12", "Playwright post-epoch Cairo 2027 countdown rollover, 5-way Copy Guard Range matrix, multi-item [data-add-kit] USD sync & AR canvas", test_f12_t4_03),
]
