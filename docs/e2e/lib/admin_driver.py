"""Opaque-Box Admin CMS (`/admin` & `/handlers/admin_api.php`) Playwright + HTTP Driver."""
from __future__ import annotations

import json
import re
from typing import Any, Callable
import urllib.parse

from playwright.sync_api import Error as PlaywrightError, Page, Response

from .harness import ADMIN_TEST_PASSWORD, E2EHarness, HttpClient, HttpResponse, assert_no_php_errors


NON_PROMOTABLE_CATCHALL_ACTIONS = frozenset(
    {
        "catalog.save_item",
        "catalog.save",
        "catalog.update",
        "content.save",
        "settings.save",
        "settings.update",
        "media.save",
        "reviews.save",
        "reviews.update",
        "hotels.save",
    }
)


class AdminDriver:
    """Drives `/admin` via real Playwright UI interactions and authenticated HTTP API calls."""

    def __init__(self, harness: E2EHarness) -> None:
        self.harness = harness
        self.csrf_token: str = ""
        self._discovered_actions: dict[str, list[str]] = {}

    # ------------------------------------------------------------------
    # HTTP Session Authentication & CSRF Discovery / Rotation
    # ------------------------------------------------------------------
    def _extract_json_csrf(self, json_text: str) -> str:
        try:
            parsed = json.loads(json_text)
        except json.JSONDecodeError:
            return ""
        if not isinstance(parsed, dict):
            return ""
        for key in ("csrf_token", "csrfToken", "csrf"):
            val = parsed.get(key)
            if isinstance(val, str) and len(val) >= 16:
                return val
        data = parsed.get("data")
        if isinstance(data, dict):
            for key in ("csrf_token", "csrfToken", "csrf"):
                val = data.get(key)
                if isinstance(val, str) and len(val) >= 16:
                    return val
        return ""

    def refresh_csrf_from_response(self, resp_or_text: HttpResponse | str) -> str:
        raw = resp_or_text.text if isinstance(resp_or_text, HttpResponse) else resp_or_text
        tok = self._extract_json_csrf(raw)
        if tok:
            self.csrf_token = tok
        return tok

    def _extract_any_csrf(self, html_or_json: str) -> str:
        # 1. Try JSON payload keys
        tok = self._extract_json_csrf(html_or_json)
        if tok:
            return tok

        # 2. Try HTML input[name="csrf_token"], meta[name="csrf-token"], or SC_ADMIN.csrfToken
        patterns = (
            r'name=["\']csrf_token["\'][^>]*value=["\']([^"\']+)["\']',
            r'value=["\']([^"\']+)["\'][^>]*name=["\']csrf_token["\']',
            r'name=["\']csrf-token["\'][^>]*content=["\']([^"\']+)["\']',
            r'csrfToken["\']?\s*:\s*["\']([^"\']+)["\']',
            r'csrf_token["\']?\s*:\s*["\']([^"\']+)["\']',
        )
        for pat in patterns:
            m = re.search(pat, html_or_json, re.I)
            if m and len(m.group(1)) >= 12:
                return m.group(1)
        return ""

    def fetch_preauth_csrf(self, client: HttpClient) -> str:
        r_admin = client.get("/admin", follow_redirects=True)
        assert r_admin.status == 200, (
            f"Expected GET /admin to return HTTP 200, got {r_admin.status} (admin.php not yet deployed?)"
        )
        assert_no_php_errors(r_admin.text, "GET /admin")
        token = self._extract_any_csrf(r_admin.text)

        if not token:
            r_status = client.get("/handlers/admin_api.php?action=auth.status")
            if r_status.status == 200:
                token = self._extract_any_csrf(r_status.text)

        if token:
            self.csrf_token = token
        return token

    def login_http(
        self,
        password: str = ADMIN_TEST_PASSWORD,
        *,
        client: HttpClient | None = None,
        extra_headers: dict[str, str] | None = None,
    ) -> tuple[HttpClient, str, HttpResponse]:
        c = client or self.harness.new_client()
        pre_csrf = self.fetch_preauth_csrf(c)
        hdrs = dict(extra_headers or {})
        if pre_csrf:
            hdrs["X-CSRF-Token"] = pre_csrf
        hdrs.setdefault("Origin", self.harness.base_url)

        payload: dict[str, Any] = {
            "action": "auth.login",
            "password": password,
        }
        if pre_csrf:
            payload["csrf_token"] = pre_csrf

        resp = c.post_json("/handlers/admin_api.php", payload, headers=hdrs)
        assert resp.status != 404, (
            "POST /handlers/admin_api.php returned 404 (handlers/admin_api.php not yet deployed)"
        )
        assert_no_php_errors(resp.text, "POST auth.login")

        post_csrf = self.refresh_csrf_from_response(resp) or self._extract_any_csrf(resp.text)
        if not post_csrf and resp.status == 200:
            r_st = c.get("/handlers/admin_api.php?action=auth.status")
            if r_st.status == 200:
                post_csrf = self.refresh_csrf_from_response(r_st)
        if not post_csrf and resp.status == 200:
            r_dash = c.get("/admin")
            post_csrf = self._extract_any_csrf(r_dash.text)

        final_csrf = post_csrf or pre_csrf
        if final_csrf:
            self.csrf_token = final_csrf
        return c, final_csrf, resp

    def require_authenticated_client(
        self, password: str = ADMIN_TEST_PASSWORD
    ) -> tuple[HttpClient, str]:
        c, csrf, resp = self.login_http(password=password)
        assert resp.status == 200, (
            f"Admin HTTP login failed with status {resp.status}: {resp.text[:240]!r}"
        )
        body = resp.json()
        assert body.get("ok") is True or body.get("authenticated") is True, (
            f"Expected auth.login ok=True, got: {body!r}"
        )
        assert csrf, "Authenticated admin session did not expose a CSRF token"
        self.csrf_token = csrf
        return c, csrf

    # ------------------------------------------------------------------
    # Dynamic Opaque-Box Action Discovery from Publicly Served JS Bundles
    # ------------------------------------------------------------------
    def discover_prefix_actions(self, prefix: str, client: HttpClient | None = None) -> list[str]:
        if prefix in self._discovered_actions:
            return list(self._discovered_actions[prefix])

        c = client or self.harness.new_client()
        bundle_map = {
            "catalog": ("/assets/js/admin_modules/catalog.js", "/assets/js/admin_core.js"),
            "content": ("/assets/js/admin_modules/content_i18n.js", "/assets/js/admin_core.js"),
            "media": ("/assets/js/admin_modules/media.js", "/assets/js/admin_core.js"),
            "reviews": ("/assets/js/admin_modules/reviews_hotels.js", "/assets/js/admin_core.js"),
            "hotels": ("/assets/js/admin_modules/reviews_hotels.js", "/assets/js/admin_core.js"),
            "settings": ("/assets/js/admin_modules/settings_inbox.js", "/assets/js/admin_core.js"),
            "inbox": ("/assets/js/admin_modules/settings_inbox.js", "/assets/js/admin_core.js"),
        }
        found: list[str] = []
        pat = re.compile(rf'["\']({re.escape(prefix)}\.[a-z0-9_]+)["\']')
        for js_path in bundle_map.get(prefix, ("/assets/js/admin_core.js",)):
            r = c.get(js_path)
            if r.status == 200:
                for m in pat.finditer(r.text):
                    act = m.group(1)
                    if act not in found:
                        found.append(act)
        if found:
            self._discovered_actions[prefix] = found
        return found

    def _order_candidates(
        self,
        candidates: list[str],
        client: HttpClient,
        *,
        extra_read_discovery: bool = False,
        extra_upload_discovery: bool = False,
    ) -> list[str]:
        prefixes = list(dict.fromkeys(a.split(".", 1)[0] for a in candidates if "." in a))
        discovered_all: list[str] = []
        for pfx in prefixes:
            for act in self.discover_prefix_actions(pfx, client):
                if act not in discovered_all:
                    discovered_all.append(act)
        discovered_set = set(discovered_all)

        # Preserve candidate specificity: never promote generic catch-all actions ahead of specific candidates
        ordered: list[str] = [
            a for a in candidates if a in discovered_set and a not in NON_PROMOTABLE_CATCHALL_ACTIONS
        ]
        for a in candidates:
            if a not in ordered:
                ordered.append(a)

        if extra_read_discovery:
            for a in discovered_all:
                if (
                    a not in ordered
                    and a not in NON_PROMOTABLE_CATCHALL_ACTIONS
                    and any(k in a for k in ("get", "list", "init", "load", "overview", "export", "csv"))
                ):
                    ordered.append(a)

        if extra_upload_discovery:
            for a in discovered_all:
                if a not in ordered and a not in NON_PROMOTABLE_CATCHALL_ACTIONS and "upload" in a:
                    ordered.append(a)

        return ordered

    @staticmethod
    def _is_unknown_action_response(resp: HttpResponse) -> bool:
        if resp.status in (401, 403, 429, 501):
            return False
        if "module_pending" in resp.text:
            return False
        if resp.status == 404:
            return True
        txt = resp.text.lower()
        if "missing or invalid action parameter" in txt:
            return False
        markers = (
            "unknown action",
            "unsupported action",
            "invalid action",
            "unrecognized action",
            "action not found",
            "unknown api action",
            "no handler for action",
            "not implemented",
        )
        if any(m in txt for m in markers):
            return True
        if resp.status >= 400 or '"ok":false' in txt.replace(" ", ""):
            if re.search(
                r"\b(unknown|unsupported|unrecognized|unhandled|invalid|no handler)\b[^.\n]{0,50}\b(action|sub-?action|endpoint|command)\b",
                txt,
                re.I,
            ):
                return True
            if re.search(
                r"\b(action|sub-?action)\b[^.\n]{0,40}\b(not found|not supported|is unknown|is invalid|unrecognized|unhandled)\b",
                txt,
                re.I,
            ):
                return True
        return False

    def api_get(
        self,
        client: HttpClient,
        candidates: list[str],
        params: dict[str, Any] | None = None,
    ) -> tuple[str, HttpResponse]:
        assert candidates, "api_get requires at least one candidate action"
        ordered = self._order_candidates(candidates, client, extra_read_discovery=True)

        last_resp: HttpResponse | None = None
        last_act = ordered[0]
        for act in ordered:
            q = {"action": act}
            if params:
                q.update({k: str(v) for k, v in params.items() if v is not None})
            url = "/handlers/admin_api.php?" + urllib.parse.urlencode(q)
            resp = client.get(url)
            assert_no_php_errors(resp.text, f"GET {act}")
            self.refresh_csrf_from_response(resp)
            last_resp = resp
            last_act = act
            if not self._is_unknown_action_response(resp):
                assert resp.status != 501 and "module_pending" not in resp.text, (
                    f"GET {act} hit uninstalled module (HTTP 501): {resp.text[:240]!r}"
                )
                return act, resp

        assert last_resp is not None
        raise AssertionError(
            f"None of candidate GET actions {ordered} succeeded; last ({last_act}) HTTP {last_resp.status}: {last_resp.text[:240]!r}"
        )

    def api_post(
        self,
        client: HttpClient,
        csrf: str,
        candidates: list[str],
        payload: dict[str, Any],
        *,
        assert_purge: bool = True,
    ) -> tuple[str, HttpResponse]:
        assert candidates, "api_post requires at least one candidate action"
        ordered = self._order_candidates(candidates, client)
        effective_csrf = csrf or self.csrf_token

        prefixes = {a.split(".", 1)[0] for a in ordered if "." in a}
        if prefixes & {"reviews", "hotels", "inbox", "settings"}:
            self.harness.mark_hardcoded_storage_dirty()

        last_resp: HttpResponse | None = None
        last_act = ordered[0]
        hdrs = {
            "X-CSRF-Token": effective_csrf,
            "Origin": self.harness.base_url,
            "Referer": f"{self.harness.base_url}/admin",
        }
        for act in ordered:
            body = {"action": act, "csrf_token": effective_csrf, **payload}
            resp = client.post_json("/handlers/admin_api.php", body, headers=hdrs)
            assert_no_php_errors(resp.text, f"POST {act}")
            new_tok = self.refresh_csrf_from_response(resp)
            if new_tok:
                effective_csrf = new_tok
                hdrs["X-CSRF-Token"] = effective_csrf
            last_resp = resp
            last_act = act
            if not self._is_unknown_action_response(resp):
                assert resp.status != 501 and "module_pending" not in resp.text, (
                    f"POST {act} hit uninstalled module (HTTP 501): {resp.text[:240]!r}"
                )
                if assert_purge:
                    assert resp.status == 200, (
                        f"POST {act} failed with HTTP {resp.status}: {resp.text[:240]!r}"
                    )
                    purge_hdr = resp.header("x-litespeed-purge")
                    assert purge_hdr == "*", (
                        f"Expected X-LiteSpeed-Purge: * header on POST {act}, got {purge_hdr!r}"
                    )
                return act, resp

        assert last_resp is not None
        raise AssertionError(
            f"None of candidate POST actions {ordered} succeeded; last ({last_act}) HTTP {last_resp.status}: {last_resp.text[:240]!r}"
        )

    def api_upload(
        self,
        client: HttpClient,
        csrf: str,
        filename: str,
        content_type: str,
        file_bytes: bytes,
        *,
        extra_fields: dict[str, Any] | None = None,
        candidates: list[str] | None = None,
        file_field_names: tuple[str, ...] = ("file", "image", "upload", "media"),
        assert_purge: bool = False,
    ) -> tuple[str, HttpResponse]:
        cands = candidates or ["media.upload", "media.upload_image", "media.add"]
        ordered = self._order_candidates(cands, client, extra_upload_discovery=True)
        effective_csrf = csrf or self.csrf_token

        hdrs = {
            "X-CSRF-Token": effective_csrf,
            "Origin": self.harness.base_url,
            "Referer": f"{self.harness.base_url}/admin",
        }
        last_resp: HttpResponse | None = None
        last_act = ordered[0]
        saw_known_action = False
        for act in ordered:
            for ff in file_field_names:
                fields: dict[str, Any] = {"action": act, "csrf_token": effective_csrf}
                if extra_fields:
                    fields.update(extra_fields)
                resp = client.post_multipart(
                    "/handlers/admin_api.php",
                    fields,
                    [(ff, filename, content_type, file_bytes)],
                    headers=hdrs,
                )
                assert_no_php_errors(resp.text, f"UPLOAD {act} ({ff})")
                new_tok = self.refresh_csrf_from_response(resp)
                if new_tok:
                    effective_csrf = new_tok
                    hdrs["X-CSRF-Token"] = effective_csrf
                last_resp = resp
                last_act = act
                if self._is_unknown_action_response(resp):
                    break
                saw_known_action = True
                assert resp.status != 501 and "module_pending" not in resp.text, (
                    f"UPLOAD {act} hit uninstalled module (HTTP 501): {resp.text[:240]!r}"
                )
                # If server rejected only because it expected a different $_FILES key (e.g. "no file uploaded"), try next field name
                low = resp.text.lower()
                if resp.status >= 400 and ("no file" in low or "missing file" in low or "select a file" in low or "select an image" in low):
                    continue
                if assert_purge and resp.status == 200:
                    purge_hdr = resp.header("x-litespeed-purge")
                    assert purge_hdr == "*", (
                        f"Expected X-LiteSpeed-Purge: * on media upload ({act}), got {purge_hdr!r}"
                    )
                return act, resp

        assert last_resp is not None
        if not saw_known_action:
            raise AssertionError(
                f"None of candidate UPLOAD actions {ordered} succeeded; last ({last_act}) HTTP {last_resp.status}: {last_resp.text[:240]!r}"
            )
        return last_act, last_resp

    # ------------------------------------------------------------------
    # Playwright Real UI Helpers (`/admin`)
    # ------------------------------------------------------------------
    def login_ui(self, page: Page, password: str = ADMIN_TEST_PASSWORD) -> dict[str, Any]:
        try:
            resp = page.goto(f"{self.harness.base_url}/admin", wait_until="domcontentloaded", timeout=10000)
        except PlaywrightError as exc:
            raise AssertionError(f"Failed navigating to /admin: {exc}") from exc

        assert resp is not None, "page.goto('/admin') returned None response"
        assert resp.status == 200, (
            f"Expected GET /admin HTTP 200, got {resp.status} (admin.php not yet deployed?)"
        )
        hdrs = {k.lower(): v for k, v in resp.headers.items()}
        assert "noindex" in hdrs.get("x-robots-tag", "").lower(), (
            f"/admin missing X-Robots-Tag noindex header: {hdrs.get('x-robots-tag')!r}"
        )
        assert "no-store" in hdrs.get("cache-control", "").lower(), (
            f"/admin missing Cache-Control no-store header: {hdrs.get('cache-control')!r}"
        )

        pw_loc = page.locator('input[type="password"]').first
        assert pw_loc.count() > 0 or pw_loc.is_visible(), (
            "Expected visible <input type='password'> login field on unauthenticated /admin"
        )
        pw_loc.fill(password)

        submit_loc = page.locator(
            '#adm-login-submit, form button[type="submit"], form input[type="submit"], button[type="submit"]'
        ).first
        assert submit_loc.count() > 0, "Expected submit button on /admin login form"
        submit_loc.click()

        try:
            page.wait_for_function(
                """() => Boolean(
                    window.SC_ADMIN &&
                    window.SC_ADMIN.csrfToken &&
                    (document.querySelector('#adm-layout, [data-admin-tab], #adm-btn-logout') ||
                     !document.querySelector('#adm-login-form'))
                )""",
                timeout=8000,
            )
        except PlaywrightError as exc:
            body_preview = page.locator("body").inner_text()[:300]
            raise AssertionError(
                f"Login on /admin did not reach authenticated workspace within 8s. Page text: {body_preview!r}"
            ) from exc

        sdk_info = page.evaluate(
            """() => ({
                csrfToken: window.SC_ADMIN.csrfToken,
                langs: window.SC_ADMIN.langs,
                apiUrl: window.SC_ADMIN.apiUrl,
                erpUrl: window.SC_ADMIN.erpUrl,
                hasApiGet: typeof window.SC_ADMIN.apiGet === 'function',
                hasApiPost: typeof window.SC_ADMIN.apiPost === 'function',
                hasApiUpload: typeof window.SC_ADMIN.apiUpload === 'function',
                hasOpenMediaPicker: typeof window.SC_ADMIN.openMediaPicker === 'function',
            })"""
        )
        if isinstance(sdk_info.get("csrfToken"), str) and sdk_info["csrfToken"]:
            self.csrf_token = sdk_info["csrfToken"]
        return sdk_info

    def open_tab(self, page: Page, tab_slug: str) -> None:
        selectors = [
            f'[data-tab="{tab_slug}"]',
            f'[data-admin-tab="{tab_slug}"]',
            f'[data-module="{tab_slug}"]',
            f'a[href$="/admin/{tab_slug}"]',
            f'a[href*="tab={tab_slug}"]',
            f'a[href="#{tab_slug}"]',
            f'button[aria-controls*="{tab_slug}"]',
        ]
        clicked = False
        for sel in selectors:
            loc = page.locator(sel).first
            if loc.count() > 0 and loc.is_visible():
                loc.click()
                clicked = True
                break
        if not clicked:
            resp = page.goto(
                f"{self.harness.base_url}/admin/{tab_slug}",
                wait_until="domcontentloaded",
                timeout=8000,
            )
            assert resp is not None and resp.status == 200, (
                f"Could not open /admin tab {tab_slug!r} via selector or /admin/{tab_slug}"
            )
        page.wait_for_timeout(250)

    def intercept_admin_post(self, page: Page, trigger_fn: Callable[[], None]) -> tuple[Response, Any]:
        try:
            with page.expect_response(
                lambda r: "/handlers/admin_api.php" in r.url and r.request.method == "POST",
                timeout=10000,
            ) as resp_info:
                trigger_fn()
            resp = resp_info.value
        except PlaywrightError as exc:
            raise AssertionError(
                f"Expected POST /handlers/admin_api.php network call during UI action: {exc}"
            ) from exc

        assert resp.status == 200, (
            f"Admin POST returned HTTP {resp.status}: {resp.text()[:240]!r}"
        )
        hdrs = {k.lower(): v for k, v in resp.headers.items()}
        assert hdrs.get("x-litespeed-purge") == "*", (
            f"Expected X-LiteSpeed-Purge: * on Admin POST, got {hdrs.get('x-litespeed-purge')!r}"
        )
        return resp, resp.json()
