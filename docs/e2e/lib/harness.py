"""Hermetic local PHP server, HTTP client, Playwright manager, and state isolation."""
from __future__ import annotations

import atexit
from contextlib import contextmanager
from dataclasses import dataclass, field
import datetime as dt
import html
import http.cookiejar
import json
import os
from pathlib import Path
import re
import secrets
import shutil
import signal
import socket
import sqlite3
import subprocess
import tempfile
import threading
import time
from typing import Any, Callable, Iterator
import urllib.error
import urllib.parse
import urllib.request

os.environ.setdefault("PLAYWRIGHT_BROWSERS_PATH", "/opt/ms-playwright")

from playwright.sync_api import Browser, BrowserContext, Error as PlaywrightError, Page, Playwright, sync_playwright


ADMIN_TEST_PASSWORD = "ScAdmin!2026#RedSea99"
PRICE_SYNC_TEST_SECRET = "e2e_price_sync_secret_token_2026_abcd"
CRM_DISABLED_SENTINEL = "http://127.0.0.1:9/e2e-disabled"
ALL_LANGS = ("en", "ru", "it", "pl", "de", "fr", "ar", "zh")

HARDCODED_STORAGE_REL_PATHS = (
    "storage/google_reviews_seed.json",
    "storage/lara_inbox_log.jsonl",
    "storage/lara_inbox_seen.json",
    "storage/lara_inbox_seen.lock",
    "storage/lara_email_state.json",
    "storage/lara_email_state.lock",
    "storage/lara_email_log.jsonl",
)

HERMETIC_SCRUBBED_SECRET_ENV_KEYS: tuple[str, ...] = (
    "META_ACCESS_TOKEN",
    "META_PAGE_ACCESS_TOKEN",
    "META_CAPI_TOKEN",
    "META_APP_SECRET",
    "META_WEBHOOK_VERIFY_TOKEN",
    "GEMINI_API_KEY",
    "GOOGLE_PLACES_API_KEY",
    "TRIPADVISOR_API_KEY",
    "SMTP_USER",
    "SMTP_PASS",
    "MAIL_FROM",
    "CRM_API_SECRET",
    "CRM_API_TOKEN_SHA256",
    "GBP_CLIENT_ID",
    "GBP_CLIENT_SECRET",
    "GBP_REFRESH_TOKEN",
    "GBP_ACCOUNT_ID",
    "SEMRUSH_API_KEY",
    "GSC_SERVICE_ACCOUNT_JSON",
    "CRM_AGENT_KEY_LARA",
    "CRM_AGENT_KEY_HOSSAM",
    "CRM_AGENT_KEY_AYMAN",
    "CRM_AGENT_KEY_KARIM",
    "CRM_AGENT_KEY_NADIA",
    "CRM_AGENT_KEY_TAREK",
    "CRM_AGENT_KEY_HADEER",
    "CRM_AGENT_KEY_VIDEO_DIRECTOR",
    "CRM_AGENT_KEY_SALES_TEAM",
)


@dataclass(frozen=True)
class TestSpec:
    test_id: str
    tier: int
    feature: str
    title: str
    fn: Callable[["E2EHarness"], None]


@dataclass
class HttpResponse:
    status: int
    headers: dict[str, str]
    body: bytes
    url: str

    @property
    def text(self) -> str:
        return self.body.decode("utf-8", errors="replace")

    def json(self) -> Any:
        try:
            return json.loads(self.text)
        except json.JSONDecodeError as exc:
            snippet = self.text[:320].replace("\n", " ")
            raise AssertionError(
                f"Expected JSON response from {self.url} (HTTP {self.status}), got non-JSON: {snippet!r}"
            ) from exc

    def header(self, name: str, default: str = "") -> str:
        return self.headers.get(name.lower(), default)


class _NoRedirectHandler(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req: Any, fp: Any, code: int, msg: str, headers: Any, newurl: str) -> None:
        return None


class HttpClient:
    """Zero-dependency HTTP client backed by urllib + isolated CookieJar."""

    def __init__(self, base_url: str) -> None:
        self.base_url = base_url.rstrip("/")
        self.cookie_jar = http.cookiejar.CookieJar()
        self._opener_follow = urllib.request.build_opener(
            urllib.request.HTTPCookieProcessor(self.cookie_jar)
        )
        self._opener_no_follow = urllib.request.build_opener(
            urllib.request.HTTPCookieProcessor(self.cookie_jar),
            _NoRedirectHandler(),
        )

    def _resolve_url(self, path_or_url: str) -> str:
        if path_or_url.startswith(("http://", "https://")):
            return path_or_url
        if not path_or_url.startswith("/"):
            path_or_url = "/" + path_or_url
        return self.base_url + path_or_url

    def cookie_value(self, name: str) -> str | None:
        for cookie in self.cookie_jar:
            if cookie.name == name:
                return cookie.value
        return None

    def set_cookie(self, name: str, value: str, domain: str = "127.0.0.1", path: str = "/") -> None:
        # Remove any existing cookie with the same name so rotated Set-Cookie values never collide
        for existing in list(self.cookie_jar):
            if existing.name == name:
                try:
                    self.cookie_jar.clear(existing.domain, existing.path, existing.name)
                except KeyError:
                    pass
        cookie = http.cookiejar.Cookie(
            version=0,
            name=name,
            value=value,
            port=None,
            port_specified=False,
            domain=domain,
            domain_specified=False,
            domain_initial_dot=False,
            path=path,
            path_specified=True,
            secure=False,
            expires=None,
            discard=True,
            comment=None,
            comment_url=None,
            rest={},
            rfc2109=False,
        )
        self.cookie_jar.set_cookie(cookie)

    def request(
        self,
        method: str,
        path_or_url: str,
        *,
        data: bytes | None = None,
        headers: dict[str, str] | None = None,
        follow_redirects: bool = True,
        timeout: float = 12.0,
    ) -> HttpResponse:
        url = self._resolve_url(path_or_url)
        req_headers = {"User-Agent": "SeaCollegeE2E/1.0"}
        if headers:
            req_headers.update(headers)
        req = urllib.request.Request(url=url, data=data, headers=req_headers, method=method.upper())
        opener = self._opener_follow if follow_redirects else self._opener_no_follow
        try:
            with opener.open(req, timeout=timeout) as resp:
                raw_body = resp.read()
                hdrs = {k.lower(): v for k, v in resp.headers.items()}
                return HttpResponse(
                    status=int(resp.status),
                    headers=hdrs,
                    body=raw_body,
                    url=str(resp.geturl()),
                )
        except urllib.error.HTTPError as err:
            raw_body = err.read() if err.fp is not None else b""
            hdrs = {k.lower(): v for k, v in err.headers.items()} if err.headers else {}
            return HttpResponse(
                status=int(err.code),
                headers=hdrs,
                body=raw_body,
                url=str(err.geturl() or url),
            )
        except urllib.error.URLError as exc:
            raise AssertionError(f"HTTP {method} {url} connection failed: {exc}") from exc

    def get(
        self,
        path_or_url: str,
        *,
        headers: dict[str, str] | None = None,
        follow_redirects: bool = True,
        timeout: float = 12.0,
    ) -> HttpResponse:
        return self.request(
            "GET",
            path_or_url,
            headers=headers,
            follow_redirects=follow_redirects,
            timeout=timeout,
        )

    def post_form(
        self,
        path_or_url: str,
        fields: dict[str, Any],
        *,
        headers: dict[str, str] | None = None,
        follow_redirects: bool = False,
        ajax: bool = True,
        timeout: float = 12.0,
    ) -> HttpResponse:
        encoded = urllib.parse.urlencode(
            {k: "" if v is None else str(v) for k, v in fields.items()}
        ).encode("utf-8")
        hdrs = {"Content-Type": "application/x-www-form-urlencoded; charset=UTF-8"}
        if ajax:
            hdrs["X-Requested-With"] = "XMLHttpRequest"
            hdrs["Accept"] = "application/json"
        if headers:
            hdrs.update(headers)
        return self.request(
            "POST",
            path_or_url,
            data=encoded,
            headers=hdrs,
            follow_redirects=follow_redirects,
            timeout=timeout,
        )

    def post_json(
        self,
        path_or_url: str,
        payload: Any,
        *,
        headers: dict[str, str] | None = None,
        follow_redirects: bool = False,
        timeout: float = 12.0,
    ) -> HttpResponse:
        raw = json.dumps(payload, ensure_ascii=False).encode("utf-8")
        hdrs = {
            "Content-Type": "application/json; charset=UTF-8",
            "Accept": "application/json",
            "X-Requested-With": "XMLHttpRequest",
        }
        if headers:
            hdrs.update(headers)
        return self.request(
            "POST",
            path_or_url,
            data=raw,
            headers=hdrs,
            follow_redirects=follow_redirects,
            timeout=timeout,
        )

    def post_multipart(
        self,
        path_or_url: str,
        fields: dict[str, Any],
        files: list[tuple[str, str, str, bytes]],
        *,
        headers: dict[str, str] | None = None,
        timeout: float = 15.0,
    ) -> HttpResponse:
        boundary = "----ScE2EBoundary" + secrets.token_hex(12)
        chunks: list[bytes] = []
        for key, val in fields.items():
            chunks.append(f"--{boundary}\r\n".encode("utf-8"))
            chunks.append(f'Content-Disposition: form-data; name="{key}"\r\n\r\n'.encode("utf-8"))
            chunks.append(str(val).encode("utf-8") + b"\r\n")
        for field_name, filename, content_type, file_bytes in files:
            chunks.append(f"--{boundary}\r\n".encode("utf-8"))
            disp = f'Content-Disposition: form-data; name="{field_name}"; filename="{filename}"\r\n'
            chunks.append(disp.encode("utf-8"))
            chunks.append(f"Content-Type: {content_type}\r\n\r\n".encode("utf-8"))
            chunks.append(file_bytes + b"\r\n")
        chunks.append(f"--{boundary}--\r\n".encode("utf-8"))
        body = b"".join(chunks)
        hdrs = {
            "Content-Type": f"multipart/form-data; boundary={boundary}",
            "Accept": "application/json",
            "X-Requested-With": "XMLHttpRequest",
        }
        if headers:
            hdrs.update(headers)
        return self.request("POST", path_or_url, data=body, headers=hdrs, follow_redirects=False, timeout=timeout)


@dataclass
class PageDiagnostics:
    page_errors: list[str] = field(default_factory=list)
    csp_violations: list[str] = field(default_factory=list)
    failed_assets: list[str] = field(default_factory=list)
    console_errors: list[str] = field(default_factory=list)


def php_var_export(val: Any) -> str:
    if val is None:
        return "null"
    if isinstance(val, bool):
        return "true" if val else "false"
    if isinstance(val, (int, float)):
        return repr(val)
    if isinstance(val, str):
        escaped = val.replace("\\", "\\\\").replace("'", "\\'")
        return f"'{escaped}'"
    if isinstance(val, dict):
        items = [f"{php_var_export(str(k))} => {php_var_export(v)}" for k, v in val.items()]
        return "[\n  " + ",\n  ".join(items) + "\n]"
    if isinstance(val, (list, tuple)):
        items = [php_var_export(v) for v in val]
        return "[" + ", ".join(items) + "]"
    return php_var_export(str(val))


def extract_json_ld_blocks(html_text: str) -> list[Any]:
    pattern = re.compile(
        r'<script[^>]*type=["\']application/ld\+json["\'][^>]*>(.*?)</script>',
        re.IGNORECASE | re.DOTALL,
    )
    blocks: list[Any] = []
    for idx, match in enumerate(pattern.finditer(html_text)):
        raw = match.group(1).strip()
        if not raw:
            continue
        try:
            blocks.append(json.loads(raw))
        except json.JSONDecodeError as exc:
            raise AssertionError(f"Invalid JSON-LD block #{idx + 1}: {exc}: {raw[:240]!r}") from exc
    return blocks


def extract_json_ld_nodes(html_text: str) -> list[dict[str, Any]]:
    nodes: list[dict[str, Any]] = []
    for block in extract_json_ld_blocks(html_text):
        if isinstance(block, dict):
            if isinstance(block.get("@graph"), list):
                for item in block["@graph"]:
                    if isinstance(item, dict):
                        nodes.append(item)
            else:
                nodes.append(block)
        elif isinstance(block, list):
            for item in block:
                if isinstance(item, dict):
                    nodes.append(item)
    return nodes


def node_has_type(node: dict[str, Any], expected_type: str) -> bool:
    t = node.get("@type")
    if isinstance(t, str):
        return t == expected_type
    if isinstance(t, list):
        return expected_type in t
    return False


def extract_csrf_token(html_text: str) -> str:
    m = re.search(r'name=["\']csrf_token["\'][^>]*value=["\']([^"\']+)["\']', html_text, re.I)
    if not m:
        m = re.search(r'value=["\']([^"\']+)["\'][^>]*name=["\']csrf_token["\']', html_text, re.I)
    assert m, "Could not locate input[name='csrf_token'] in HTML response"
    return html.unescape(m.group(1))


def extract_meta_robots(html_text: str) -> str:
    m = re.search(r'<meta[^>]*name=["\']robots["\'][^>]*content=["\']([^"\']*)["\']', html_text, re.I)
    if not m:
        m = re.search(r'<meta[^>]*content=["\']([^"\']*)["\'][^>]*name=["\']robots["\']', html_text, re.I)
    return m.group(1).strip() if m else ""


def assert_no_php_errors(text: str, context: str = "") -> None:
    bad_markers = (
        "Fatal error:",
        "Parse error:",
        "Uncaught Error:",
        "Uncaught TypeError:",
        "Uncaught ValueError:",
        "Uncaught PDOException:",
        "Undefined array key",
        "Undefined variable $",
        "Warning: ",
        "Deprecated: ",
    )
    for marker in bad_markers:
        if marker in text:
            idx = text.find(marker)
            snippet = text[max(0, idx - 80) : idx + 220].replace("\n", " ")
            prefix = f"[{context}] " if context else ""
            raise AssertionError(f"{prefix}PHP runtime error marker {marker!r} detected: {snippet!r}")


def future_iso_date(days_ahead: int = 14) -> str:
    return (dt.date.today() + dt.timedelta(days=days_ahead)).isoformat()


def past_iso_date(days_ago: int = 30) -> str:
    return (dt.date.today() - dt.timedelta(days=days_ago)).isoformat()


def _find_free_port() -> int:
    with socket.socket(socket.AF_INET, socket.SOCK_STREAM) as sock:
        sock.bind(("127.0.0.1", 0))
        return int(sock.getsockname()[1])


DEFAULT_SCRATCH_BASE = Path("/home/antigravity/.gemini/jetski/scratch/teamwork_tmp/e2e_harness_default")


def _resolve_scratch_base() -> tuple[Path, bool]:
    raw = (os.environ.get("TMPDIR") or "").strip()
    if raw:
        cand = Path(raw).resolve()
        if cand != Path("/tmp") and not str(cand).startswith("/tmp/"):
            cand.mkdir(parents=True, exist_ok=True)
            return cand, False
    if Path("/home/antigravity/.gemini/jetski/scratch").exists():
        fallback = DEFAULT_SCRATCH_BASE
    else:
        cache_root = Path(os.environ.get("XDG_CACHE_HOME") or (Path.home() / ".cache"))
        fallback = (cache_root / "e2e_harness_default").resolve()
    fallback.mkdir(parents=True, exist_ok=True)
    os.environ["TMPDIR"] = str(fallback)
    return fallback, True


class E2EHarness:
    """Manages ephemeral PHP cli-server, temp directories, Playwright browser, and zero-residue cleanup."""

    def __init__(self, repo_root: Path, verbose: bool = False) -> None:
        self.repo_root = repo_root.resolve()
        self.router_path = self.repo_root / "docs" / "e2e" / "e2e_router.php"
        self.verbose = verbose
        self.run_id = secrets.token_hex(4)
        self.upload_prefix = f"e2e_upload_{self.run_id}_"
        self.port = _find_free_port()
        self.base_url = f"http://127.0.0.1:{self.port}"
        self.http = HttpClient(self.base_url)

        self._scratch_base, self._used_default_scratch = _resolve_scratch_base()
        self.tmp_root = Path(tempfile.mkdtemp(prefix="sc_e2e_", dir=str(self._scratch_base)))
        os.chmod(self.tmp_root, 0o700)
        self.cms_dir = self.tmp_root / "cms"
        self.storage_dir = self.tmp_root / "storage"
        self.erp_dir = self.tmp_root / "erp"
        self.sessions_dir = self.tmp_root / "sessions"
        self.fixtures_dir = self.tmp_root / "fixtures"
        self.php_tmp_dir = self.tmp_root / "php_tmp"
        self.secrets_file = self.tmp_root / "secrets.php"
        self.gbp_cache_file = self.storage_dir / "google_reviews_cache.json"
        self.erp_db_file = self.erp_dir / "sea_college_bigdata.sqlite3"

        for d in (
            self.cms_dir,
            self.storage_dir,
            self.erp_dir,
            self.sessions_dir,
            self.fixtures_dir,
            self.php_tmp_dir,
        ):
            d.mkdir(parents=True, exist_ok=True)

        self._uploads_dir = self.repo_root / "assets" / "images" / "uploads"
        self._uploads_dir_existed_before = self._uploads_dir.exists()
        self._hardcoded_snapshots: dict[Path, bytes | None] = self._read_hardcoded_storage()
        self._per_test_hardcoded_baseline: dict[Path, bytes | None] = dict(self._hardcoded_snapshots)
        self._dirty_hardcoded_paths: set[Path] = set()

        self._default_pw_hash = self.hash_password_bcrypt(ADMIN_TEST_PASSWORD)
        self._ta_seed_bytes = self._load_ta_seed_bytes()
        self._proc: subprocess.Popen[bytes] | None = None
        self._server_log_fh: Any = None
        self._pw: Playwright | None = None
        self._browser: Browser | None = None
        self._active_contexts: list[BrowserContext] = []
        self._interrupted = False
        self._closed = False

        atexit.register(self.close)

    def mark_interrupted(self) -> None:
        """Signal-safe flag set by SIGINT/SIGTERM handler before raising SystemExit."""
        self._interrupted = True

    def mark_hardcoded_storage_dirty(self, *rel_paths: str) -> None:
        """Record that the current test may have mutated specific repo_root/storage/ runtime files."""
        if not rel_paths:
            for rel in HARDCODED_STORAGE_REL_PATHS:
                self._dirty_hardcoded_paths.add(self.repo_root / rel)
        else:
            for rel in rel_paths:
                self._dirty_hardcoded_paths.add(self.repo_root / rel)

    def _read_hardcoded_storage(self) -> dict[Path, bytes | None]:
        state: dict[Path, bytes | None] = {}
        for rel in HARDCODED_STORAGE_REL_PATHS:
            abs_p = self.repo_root / rel
            try:
                state[abs_p] = abs_p.read_bytes() if abs_p.is_file() else None
            except OSError:
                state[abs_p] = None
        return state

    def _restore_hardcoded_storage(self) -> None:
        """Only restore/unlink hardcoded repo_root/storage/ files if mutated during the test AND/OR touched by this harness."""
        current = self._read_hardcoded_storage()
        for abs_p, orig_raw in self._hardcoded_snapshots.items():
            pre_raw = self._per_test_hardcoded_baseline.get(abs_p)
            cur_raw = current.get(abs_p)
            was_touched = abs_p in self._dirty_hardcoded_paths
            changed_in_test = cur_raw != pre_raw

            # Never touch unchanged files; only restore if this harness touched it (or if mutated during an active dirty test)
            if not was_touched or (not changed_in_test and cur_raw == orig_raw):
                continue
            if cur_raw == orig_raw:
                continue

            try:
                if orig_raw is None:
                    if abs_p.exists():
                        abs_p.unlink(missing_ok=True)
                else:
                    abs_p.parent.mkdir(parents=True, exist_ok=True)
                    abs_p.write_bytes(orig_raw)
            except OSError:
                pass

        self._dirty_hardcoded_paths.clear()
        self._per_test_hardcoded_baseline = self._read_hardcoded_storage()

    def _cleanup_test_uploads(self) -> None:
        if self._uploads_dir.is_dir():
            for child in list(self._uploads_dir.iterdir()):
                if child.name.startswith(self.upload_prefix) or self.upload_prefix in child.name:
                    try:
                        if child.is_dir():
                            shutil.rmtree(child, ignore_errors=True)
                        else:
                            child.unlink(missing_ok=True)
                    except OSError:
                        pass

    def _load_ta_seed_bytes(self) -> bytes:
        seed_path = self.repo_root / "storage" / "tripadvisor_reviews_seed.json"
        if seed_path.is_file():
            data = json.loads(seed_path.read_text(encoding="utf-8"))
        else:
            data = {
                "location_id": "26104236",
                "rating": 4.9,
                "review_count": 129,
                "ranking": "#31 Boat Tours & Water Sports in Sharm El Sheikh",
                "reviews": [],
            }
        data["synced_at"] = dt.datetime.now(dt.timezone.utc).isoformat()
        data["source"] = "e2e_seed"
        return json.dumps(data, ensure_ascii=False, indent=2).encode("utf-8")

    @staticmethod
    def hash_password_bcrypt(password: str) -> str:
        out = subprocess.check_output(
            ["php", "-r", "echo password_hash($argv[1], PASSWORD_BCRYPT);", password],
            text=True,
        )
        return out.strip()

    def write_secrets(
        self,
        *,
        password: str | None = ADMIN_TEST_PASSWORD,
        password_hash: str | None = None,
        extra: dict[str, Any] | None = None,
    ) -> str:
        if password_hash is not None:
            pw_hash = password_hash
        elif password == ADMIN_TEST_PASSWORD:
            pw_hash = self._default_pw_hash
        elif password is None:
            pw_hash = ""
        else:
            pw_hash = self.hash_password_bcrypt(password)

        payload: dict[str, Any] = {
            "SITE_ENV": "production",
            "SITE_URL": self.base_url,
            "ADMIN_PASSWORD_HASH": pw_hash,
            "ADMIN_SETUP_TOKEN": "sc_e2e_setup_guard_token_2026",
            "META_CAPI_TOKEN": "",
            "META_ACCESS_TOKEN": "",
            "GOOGLE_PLACES_API_KEY": "",
            "TRIPADVISOR_API_KEY": "ta_live_sample_key_4236",
            "GEMINI_API_KEY": "AIzaSySampleMaskedKeyForE2E9876",
            "PRICE_SYNC_SECRET": PRICE_SYNC_TEST_SECRET,
            "CRM_WEBHOOK_URL": CRM_DISABLED_SENTINEL,
            "LEADS_STORAGE_DIR": str(self.storage_dir),
            "GOOGLE_REVIEWS_CACHE_FILE": str(self.gbp_cache_file),
            "SMTP_HOST": "127.0.0.1",
            "SMTP_PORT": "9",
            "SMTP_USER": "",
            "SMTP_PASS": "",
            "LARA_WHATSAPP_AUTOREPLY": "0",
            "LARA_EMAIL_AUTOREPLY": "0",
        }
        if extra:
            payload.update(extra)

        code = "<?php\ndeclare(strict_types=1);\nreturn " + php_var_export(payload) + ";\n"
        tmp_s = self.secrets_file.with_suffix(".php.tmp")
        tmp_s.write_text(code, encoding="utf-8")
        os.chmod(tmp_s, 0o600)
        tmp_s.replace(self.secrets_file)
        return pw_hash

    def seed_review_caches(self, review_count: int = 3270, rating: float = 4.9) -> None:
        self.storage_dir.mkdir(parents=True, exist_ok=True)
        gbp_payload = {
            "place_id": "ChIJ75cBQp5LUxQRMjrNYQx93g0",
            "rating": rating,
            "review_count": review_count,
            "reviews": [],
            "synced_at": dt.datetime.now(dt.timezone.utc).isoformat(),
            "source": "e2e_cache",
        }
        self.gbp_cache_file.write_text(
            json.dumps(gbp_payload, ensure_ascii=False, indent=2), encoding="utf-8"
        )
        for lang in ALL_LANGS:
            ta_file = self.storage_dir / f"tripadvisor_reviews_cache_{lang}.json"
            ta_file.write_bytes(self._ta_seed_bytes)

    def reset_state(self) -> None:
        """Reset all mutable CMS, storage, session, secret, and upload artifacts between tests."""
        self.close_active_contexts()

        for d in (self.cms_dir, self.sessions_dir, self.php_tmp_dir):
            if d.is_dir():
                for child in list(d.iterdir()):
                    if child.is_dir():
                        shutil.rmtree(child, ignore_errors=True)
                    else:
                        child.unlink(missing_ok=True)
            else:
                d.mkdir(parents=True, exist_ok=True)

        if self.storage_dir.is_dir():
            for child in list(self.storage_dir.iterdir()):
                if child.is_dir():
                    shutil.rmtree(child, ignore_errors=True)
                else:
                    child.unlink(missing_ok=True)
        else:
            self.storage_dir.mkdir(parents=True, exist_ok=True)

        if self.erp_db_file.is_file():
            try:
                conn = sqlite3.connect(str(self.erp_db_file), timeout=2.0)
                with conn:
                    for tbl in ("website_leads_crm", "diver_checkins"):
                        try:
                            conn.execute(f"DELETE FROM {tbl}")
                        except sqlite3.Error:
                            pass
                conn.close()
            except sqlite3.Error:
                pass

        self.write_secrets()
        self.seed_review_caches()
        self._cleanup_test_uploads()
        self._restore_hardcoded_storage()

    def clean_php_env(self, extra_env: dict[str, str] | None = None) -> dict[str, str]:
        """Build a hermetic environment dict for PHP processes with host external API credentials scrubbed."""
        env = os.environ.copy()
        for key in HERMETIC_SCRUBBED_SECRET_ENV_KEYS:
            env.pop(key, None)
        env.update(
            {
                "TMPDIR": str(self.php_tmp_dir),
                "SITE_ENV": "production",
                "SITE_URL": self.base_url,
                "SC_CMS_STORAGE_DIR": str(self.cms_dir),
                "SC_SECRETS_FILE": str(self.secrets_file),
                "LEADS_STORAGE_DIR": str(self.storage_dir),
                "GOOGLE_REVIEWS_CACHE_FILE": str(self.gbp_cache_file),
                "SC_ERP_DB_PATH": str(self.erp_db_file),
                "CRM_WEBHOOK_URL": CRM_DISABLED_SENTINEL,
                "LARA_EMAIL_AUTOREPLY": "0",
                "LARA_WHATSAPP_AUTOREPLY": "0",
                "PRICE_SYNC_SECRET": PRICE_SYNC_TEST_SECRET,
                "PLAYWRIGHT_BROWSERS_PATH": os.environ.get(
                    "PLAYWRIGHT_BROWSERS_PATH", "/opt/ms-playwright"
                ),
            }
        )
        if extra_env:
            env.update(extra_env)
        return env

    def start(self) -> None:
        self.reset_state()
        server_log = self.tmp_root / "php_server.log"
        last_err = ""

        for attempt in range(5):
            if attempt > 0:
                self.port = _find_free_port()
                self.base_url = f"http://127.0.0.1:{self.port}"
                self.http.base_url = self.base_url
                self.write_secrets()

            if self._server_log_fh is not None:
                try:
                    self._server_log_fh.close()
                except BaseException:
                    pass
            self._server_log_fh = open(server_log, "wb")

            env = self.clean_php_env({"PHP_CLI_SERVER_WORKERS": "4"})

            cmd = [
                "php",
                f"-d=session.save_path={self.sessions_dir}",
                f"-d=sys_temp_dir={self.php_tmp_dir}",
                f"-d=upload_tmp_dir={self.php_tmp_dir}",
                "-d=sendmail_path=/bin/true",
                "-d=opcache.enable=0",
                "-d=opcache.enable_cli=0",
                "-d=upload_max_filesize=20M",
                "-d=post_max_size=25M",
                "-S",
                f"127.0.0.1:{self.port}",
                "-t",
                str(self.repo_root),
                str(self.router_path),
            ]
            self._proc = subprocess.Popen(
                cmd,
                cwd=str(self.repo_root),
                env=env,
                stdout=self._server_log_fh,
                stderr=subprocess.STDOUT,
                start_new_session=True,
            )

            # Fast pre-check so immediate EADDRINUSE bind failures retry in ~50ms without blocking on socket read
            for _ in range(4):
                if self._proc.poll() is not None:
                    break
                time.sleep(0.015)

            if self._proc.poll() is not None:
                log_tail = server_log.read_text(encoding="utf-8", errors="replace")[-800:]
                last_err = f"php -S exited prematurely ({self._proc.returncode}) on port {self.port}: {log_tail}"
                self._proc = None
                continue

            deadline = time.monotonic() + 6.0
            probe = self.new_client()
            started_ok = False
            while time.monotonic() < deadline:
                if self._proc.poll() is not None:
                    log_tail = server_log.read_text(encoding="utf-8", errors="replace")[-800:]
                    last_err = f"php -S exited prematurely ({self._proc.returncode}) on port {self.port}: {log_tail}"
                    self._proc = None
                    break
                try:
                    resp = probe.get("/robots.txt", timeout=1.5)
                    if resp.status in (200, 404) and ("Disallow: /admin" in resp.text or resp.status == 404):
                        started_ok = True
                        break
                except BaseException as exc:
                    last_err = str(exc)
                time.sleep(0.06)

            if started_ok:
                return

            self._terminate_php_proc()

        raise RuntimeError(f"Failed to start php -S after 5 attempts (last URL {self.base_url}): {last_err}")

    def new_client(self) -> HttpClient:
        return HttpClient(self.base_url)

    @property
    def browser(self) -> Browser:
        if self._browser is None:
            self._pw = sync_playwright().start()
            self._browser = self._pw.chromium.launch(headless=True)
        return self._browser

    def new_context(
        self,
        *,
        locale: str = "en-US",
        viewport: dict[str, int] | None = None,
        extra_http_headers: dict[str, str] | None = None,
    ) -> BrowserContext:
        vp = viewport or {"width": 1280, "height": 860}
        ctx = self.browser.new_context(
            locale=locale,
            viewport=vp,
            extra_http_headers=extra_http_headers or {},
        )
        # Abort external third-party analytics/widget CDN requests so tests never block on internet latency
        def _route_guard(route: Any) -> None:
            req_url = route.request.url
            if req_url.startswith((self.base_url, "data:", "blob:", "about:")):
                route.continue_()
            else:
                route.abort()

        ctx.route("**/*", _route_guard)
        self._active_contexts.append(ctx)
        return ctx

    @contextmanager
    def browser_page(
        self,
        *,
        locale: str = "en-US",
        viewport: dict[str, int] | None = None,
        extra_http_headers: dict[str, str] | None = None,
    ) -> Iterator[tuple[BrowserContext, Page, PageDiagnostics]]:
        ctx = self.new_context(
            locale=locale,
            viewport=viewport,
            extra_http_headers=extra_http_headers,
        )
        page = ctx.new_page()
        diag = PageDiagnostics()

        page.add_init_script(
            """
            window.__scCspViolations = [];
            document.addEventListener('securitypolicyviolation', function(e) {
                var entry = (e.violatedDirective || e.effectiveDirective || 'csp') + ' -> ' + (e.blockedURI || '');
                window.__scCspViolations.push(entry);
                console.error('[CSP_VIOLATION] ' + entry);
            });
            """
        )

        page.on("pageerror", lambda err: diag.page_errors.append(str(err)))

        def _on_console(msg: Any) -> None:
            txt = msg.text or ""
            low = txt.lower()
            if (
                "content security policy" in low
                or "refused to frame" in low
                or "[csp_violation]" in low
            ):
                diag.csp_violations.append(txt)
            elif msg.type == "error" and "net::err_failed" not in low and "net::err_aborted" not in low:
                diag.console_errors.append(txt)

        page.on("console", _on_console)

        def _on_response(resp: Any) -> None:
            u = resp.url
            if u.startswith(self.base_url + "/assets/") and resp.status >= 400:
                diag.failed_assets.append(f"{resp.status} {u}")

        page.on("response", _on_response)
        try:
            yield ctx, page, diag
        except PlaywrightError as exc:
            raise AssertionError(f"Playwright browser assertion/timeout failure: {exc}") from exc
        finally:
            if not self._interrupted and not self._closed:
                try:
                    ctx.close()
                except BaseException:
                    pass
            if ctx in self._active_contexts:
                self._active_contexts.remove(ctx)

    def close_active_contexts(self) -> None:
        if self._interrupted:
            self._active_contexts.clear()
            return
        while self._active_contexts:
            ctx = self._active_contexts.pop()
            try:
                ctx.close()
            except BaseException:
                pass

    def clear_cms_rate_limits(self) -> None:
        db_file = self.cms_dir / "cms.sqlite3"
        if db_file.is_file():
            try:
                conn = sqlite3.connect(str(db_file), timeout=2.0)
                with conn:
                    conn.execute("DELETE FROM cms_rate_limits")
                conn.close()
            except sqlite3.Error:
                pass

    def _terminate_php_proc(self) -> None:
        proc = self._proc
        self._proc = None
        if proc is not None:
            pgid: int | None = None
            try:
                pgid = os.getpgid(proc.pid)
            except OSError:
                pgid = None

            if pgid is not None:
                try:
                    os.killpg(pgid, signal.SIGTERM)
                except OSError:
                    pass
            else:
                try:
                    proc.terminate()
                except OSError:
                    pass

            try:
                proc.wait(timeout=0.5)
            except BaseException:
                if pgid is not None:
                    try:
                        os.killpg(pgid, signal.SIGKILL)
                    except OSError:
                        pass
                try:
                    proc.kill()
                except OSError:
                    pass
                try:
                    proc.wait(timeout=0.5)
                except BaseException:
                    pass

        if self._server_log_fh is not None:
            try:
                self._server_log_fh.close()
            except BaseException:
                pass
            self._server_log_fh = None

    def _cleanup_filesystem(self) -> None:
        try:
            self._cleanup_test_uploads()
            if not self._uploads_dir_existed_before and self._uploads_dir.is_dir():
                try:
                    if not any(self._uploads_dir.iterdir()):
                        self._uploads_dir.rmdir()
                except OSError:
                    pass
        finally:
            try:
                self._restore_hardcoded_storage()
            finally:
                shutil.rmtree(self.tmp_root, ignore_errors=True)

    @staticmethod
    def _collect_descendant_pids(root_pid: int, exclude_roots: set[int] | None = None) -> list[int]:
        excluded = exclude_roots or set()
        children_map: dict[int, list[int]] = {}
        proc_root = Path("/proc")
        if not proc_root.is_dir():
            return []
        for entry in proc_root.iterdir():
            name = entry.name
            if not name.isdigit():
                continue
            pid = int(name)
            try:
                stat_raw = (entry / "stat").read_text(encoding="latin-1")
                rparen = stat_raw.rfind(")")
                if rparen == -1:
                    continue
                fields = stat_raw[rparen + 2 :].split()
                ppid = int(fields[1])
                children_map.setdefault(ppid, []).append(pid)
            except (OSError, ValueError, IndexError):
                continue

        descendants: list[int] = []
        stack = [c for c in children_map.get(root_pid, []) if c not in excluded]
        seen: set[int] = set()
        while stack:
            cur = stack.pop()
            if cur in seen or cur in excluded:
                continue
            seen.add(cur)
            descendants.append(cur)
            for ch in children_map.get(cur, []):
                if ch not in seen and ch not in excluded:
                    stack.append(ch)
        return descendants

    @staticmethod
    def _force_kill_pids(pids: list[int]) -> None:
        alive: list[int] = []
        for pid in pids:
            try:
                os.kill(pid, signal.SIGTERM)
                alive.append(pid)
            except OSError:
                pass
        if not alive:
            return
        deadline = time.monotonic() + 0.25
        while time.monotonic() < deadline:
            still: list[int] = []
            for pid in alive:
                try:
                    wpid, _ = os.waitpid(pid, os.WNOHANG)
                    if wpid == 0:
                        os.kill(pid, 0)
                        still.append(pid)
                except ChildProcessError:
                    try:
                        os.kill(pid, 0)
                        still.append(pid)
                    except OSError:
                        pass
                except OSError:
                    pass
            if not still:
                return
            alive = still
            time.sleep(0.02)
        for pid in alive:
            try:
                os.kill(pid, signal.SIGKILL)
            except OSError:
                pass
            try:
                os.waitpid(pid, os.WNOHANG)
            except OSError:
                pass

    def _teardown_playwright(self) -> None:
        pw_pids = self._collect_descendant_pids(os.getpid())
        try:
            driver_proc = getattr(
                getattr(getattr(self._pw, "_impl_obj", None), "_connection", None),
                "_transport",
                None,
            )
            inner_proc = getattr(driver_proc, "_proc", None)
            if inner_proc is not None and getattr(inner_proc, "pid", None):
                dpid = int(inner_proc.pid)
                if dpid not in pw_pids:
                    pw_pids.append(dpid)
        except BaseException:
            pass

        if self._interrupted:
            self._active_contexts.clear()
            self._browser = None
            self._pw = None
            if pw_pids:
                self._force_kill_pids(pw_pids)
            return

        if self._browser is None and self._pw is None and not self._active_contexts:
            return

        watchdog: threading.Timer | None = None
        if pw_pids:
            watchdog = threading.Timer(1.0, self._force_kill_pids, args=(pw_pids,))
            watchdog.daemon = True
            watchdog.start()

        try:
            self.close_active_contexts()
            if self._browser is not None:
                try:
                    self._browser.close()
                except BaseException:
                    pass
                self._browser = None
            if self._pw is not None:
                try:
                    self._pw.stop()
                except BaseException:
                    pass
                self._pw = None
        finally:
            if watchdog is not None:
                watchdog.cancel()
            self._active_contexts.clear()
            self._browser = None
            self._pw = None
            stragglers = self._collect_descendant_pids(os.getpid())
            if stragglers:
                self._force_kill_pids(stragglers)

    def close(self) -> None:
        if self._closed:
            return
        self._closed = True

        try:
            self._terminate_php_proc()
        finally:
            try:
                self._cleanup_filesystem()
            finally:
                try:
                    self._teardown_playwright()
                finally:
                    shutil.rmtree(self.tmp_root, ignore_errors=True)
                    if self._used_default_scratch and self._scratch_base.is_dir():
                        try:
                            self._scratch_base.rmdir()
                        except OSError:
                            pass
