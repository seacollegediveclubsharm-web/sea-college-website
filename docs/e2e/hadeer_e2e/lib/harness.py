"""Hermetic PHP 8.3 server, HTTP client, Playwright browser manager, and isolated storage harness."""
from __future__ import annotations

import atexit
from contextlib import contextmanager
from dataclasses import dataclass, field
import datetime as dt
import html
import http.cookiejar
import io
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
import sys
import tempfile
import threading
import time
from typing import Any, Callable, Iterator
import urllib.error
import urllib.parse
import urllib.request

os.environ.setdefault("PLAYWRIGHT_BROWSERS_PATH", "/opt/ms-playwright")
sys.dont_write_bytecode = True

from PIL import Image, ImageDraw
from playwright.sync_api import (
    Browser,
    BrowserContext,
    Error as PlaywrightError,
    Page,
    Playwright,
    sync_playwright,
)

ADMIN_TEST_PASSWORD = "ScAdmin!2026#RedSea99"
CRM_MASTER_TEST_SECRET = "sc_e2e_crm_master_bearer_secret_2026_xyz"
CRM_HADEER_ROLE_KEY = "sc_e2e_crm_hadeer_locked_agent_key_2026"
CRM_VIDEO_DIRECTOR_KEY = "sc_e2e_crm_viddir_locked_agent_key_2026"
CRM_LARA_ROLE_KEY = "sc_e2e_crm_lara_locked_agent_key_2026_ab"
PRICE_SYNC_TEST_SECRET = "e2e_price_sync_secret_token_2026_abcd"
CRM_DISABLED_SENTINEL = "http://127.0.0.1:9/e2e-disabled"

ALL_LANGS: tuple[str, ...] = ("en", "ru", "it", "pl", "de", "fr", "ar", "zh")
NON_EN_LANGS: tuple[str, ...] = ("ru", "it", "pl", "de", "fr", "ar", "zh")

NINE_SKILLS: tuple[str, ...] = (
    "hadeer-creative-director",
    "ayman-website-developer",
    "hossam-digital-marketer",
    "lara-customer-care",
    "sea-college-video-director",
    "sea-college-marketing-director",
    "karim-erp-mobile-architect",
    "nadia-chief-accountant-auditor",
    "tarek-chief-financial-officer",
)
EIGHT_SIBLING_SKILLS: tuple[str, ...] = NINE_SKILLS[1:]

SOCIAL_EMBED_HOSTS: tuple[str, ...] = (
    "https://www.instagram.com/",
    "https://www.facebook.com/",
    "https://web.facebook.com/",
    "https://www.youtube.com/",
    "https://www.youtube-nocookie.com/",
    "https://www.tiktok.com/",
)

HARDCODED_STORAGE_REL_PATHS: tuple[str, ...] = (
    "storage/google_reviews_seed.json",
    "storage/lara_inbox_log.jsonl",
    "storage/lara_inbox_seen.json",
    "storage/lara_inbox_seen.lock",
    "storage/lara_email_state.json",
    "storage/lara_email_state.lock",
    "storage/lara_email_log.jsonl",
)

SUITE_DIR = Path(__file__).resolve().parent.parent
DEFAULT_REPO_ROOT = SUITE_DIR.parent.parent
DEFAULT_ERP_REPO_ROOT = DEFAULT_REPO_ROOT.parent / "sea-college-erp-demo"
DEFAULT_HOME_DIR = Path(os.path.expanduser("~"))
DEFAULT_GEMINI_SKILLS_DIR = DEFAULT_HOME_DIR / ".gemini" / "skills"
DEFAULT_AGENTS_SKILLS_DIR = DEFAULT_HOME_DIR / ".agents" / "skills"


@dataclass(frozen=True)
class TestSpec:
    test_id: str
    tier: int
    feature: str
    title: str
    fn: Callable[["HadeerE2EHarness"], None]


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
    def redirect_request(
        self, req: Any, fp: Any, code: int, msg: str, headers: Any, newurl: str
    ) -> None:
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

    def set_cookie(
        self, name: str, value: str, domain: str = "127.0.0.1", path: str = "/"
    ) -> None:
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
        req_headers = {"User-Agent": "SeaCollegeHadeerE2E/1.0"}
        if headers:
            req_headers.update(headers)
        req = urllib.request.Request(
            url=url, data=data, headers=req_headers, method=method.upper()
        )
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
        boundary = "----ScHadeerE2EBoundary" + secrets.token_hex(12)
        chunks: list[bytes] = []
        for key, val in fields.items():
            chunks.append(f"--{boundary}\r\n".encode("utf-8"))
            chunks.append(f'Content-Disposition: form-data; name="{key}"\r\n\r\n'.encode("utf-8"))
            chunks.append(str(val).encode("utf-8") + b"\r\n")
        for field_name, filename, content_type, file_bytes in files:
            chunks.append(f"--{boundary}\r\n".encode("utf-8"))
            disp = (
                f'Content-Disposition: form-data; name="{field_name}"; filename="{filename}"\r\n'
            )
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
        return self.request(
            "POST",
            path_or_url,
            data=body,
            headers=hdrs,
            follow_redirects=False,
            timeout=timeout,
        )


@dataclass
class PageDiagnostics:
    page_errors: list[str] = field(default_factory=list)
    csp_violations: list[str] = field(default_factory=list)
    failed_assets: list[str] = field(default_factory=list)
    console_errors: list[str] = field(default_factory=list)
    aborted_urls: list[str] = field(default_factory=list)
    social_stub_hits: list[str] = field(default_factory=list)

    def assert_clean(self, context: str = "") -> None:
        prefix = f"[{context}] " if context else ""
        assert not self.page_errors, f"{prefix}Uncaught JS page errors: {self.page_errors}"
        assert not self.csp_violations, f"{prefix}CSP violations detected: {self.csp_violations}"
        assert not self.failed_assets, f"{prefix}Failed /assets/ HTTP responses: {self.failed_assets}"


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
            raise AssertionError(
                f"Invalid JSON-LD block #{idx + 1}: {exc}: {raw[:240]!r}"
            ) from exc
    return blocks


def extract_json_ld_nodes(html_text: str) -> list[dict[str, Any]]:
    nodes: list[dict[str, Any]] = []

    def _collect(item: Any) -> None:
        if isinstance(item, dict):
            if isinstance(item.get("@graph"), list):
                for sub in item["@graph"]:
                    _collect(sub)
            else:
                nodes.append(item)
                if isinstance(item.get("hasPart"), list):
                    for sub in item["hasPart"]:
                        _collect(sub)
                elif isinstance(item.get("hasPart"), dict):
                    _collect(item["hasPart"])
        elif isinstance(item, list):
            for sub in item:
                _collect(sub)

    for block in extract_json_ld_blocks(html_text):
        _collect(block)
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
        m = re.search(
            r'<meta[^>]*content=["\']([^"\']*)["\'][^>]*name=["\']robots["\']', html_text, re.I
        )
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
        "Notice: ",
    )
    for marker in bad_markers:
        if marker in text:
            idx = text.find(marker)
            snippet = text[max(0, idx - 80) : idx + 220].replace("\n", " ")
            prefix = f"[{context}] " if context else ""
            raise AssertionError(
                f"{prefix}PHP runtime error marker {marker!r} detected: {snippet!r}"
            )


def future_iso_date(days_ahead: int = 14) -> str:
    return (dt.date.today() + dt.timedelta(days=days_ahead)).isoformat()


def past_iso_date(days_ago: int = 30) -> str:
    return (dt.date.today() - dt.timedelta(days=days_ago)).isoformat()


def make_synthetic_jpeg_bytes(width: int = 640, height: int = 420, label: str = "PASSPORT E2E") -> bytes:
    im = Image.new("RGB", (width, height), (11, 29, 44))
    draw = ImageDraw.Draw(im)
    for y in range(0, height, 20):
        c = (10 + (y % 90), 100 + (y % 80), 168)
        draw.rectangle([0, y, width, min(height, y + 14)], fill=c)
    draw.rectangle([24, 24, width - 24, height - 24], outline=(242, 140, 40), width=4)
    draw.text((48, 56), label, fill=(246, 244, 239))
    buf = io.BytesIO()
    im.save(buf, format="JPEG", quality=86)
    return buf.getvalue()


def make_synthetic_png_bytes(width: int = 480, height: int = 320, label: str = "PADI CARD E2E") -> bytes:
    im = Image.new("RGB", (width, height), (10, 132, 168))
    draw = ImageDraw.Draw(im)
    draw.rectangle([16, 16, width - 16, height - 16], outline=(246, 244, 239), width=3)
    draw.text((36, 48), label, fill=(255, 255, 255))
    buf = io.BytesIO()
    im.save(buf, format="PNG")
    return buf.getvalue()


def make_synthetic_pdf_bytes(title: str = "PADI License PDF E2E") -> bytes:
    safe = re.sub(r"[^A-Za-z0-9 _.-]", "", title)
    body = (
        "%PDF-1.4\n"
        "1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n"
        "2 0 obj << /Type /Pages /Kids [3 0 R] /Count 1 >> endobj\n"
        "3 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 300 200] /Contents 4 0 R >> endobj\n"
        f"4 0 obj << /Length {len(safe) + 32} >> stream\n"
        f"BT /F1 12 Tf 24 120 Td ({safe}) Tj ET\n"
        "endstream endobj\n"
        "xref\n0 5\n0000000000 65535 f \n"
        "trailer << /Root 1 0 R /Size 5 >>\nstartxref\n240\n%%EOF\n"
    )
    return body.encode("ascii")


def _find_free_port() -> int:
    with socket.socket(socket.AF_INET, socket.SOCK_STREAM) as sock:
        sock.bind(("127.0.0.1", 0))
        return int(sock.getsockname()[1])


def _abspath_preserve_symlink(p: str | Path) -> Path:
    return Path(os.path.abspath(os.path.expanduser(str(p))))


class HadeerE2EHarness:
    """Hermetic PHP cli-server, isolated storage/SQLite workspace, and Playwright manager."""

    def __init__(
        self,
        *,
        repo_root: str | Path | None = None,
        erp_repo_root: str | Path | None = None,
        gemini_skills_dir: str | Path | None = None,
        agents_skills_dir: str | Path | None = None,
        skills_manifest_path: str | Path | None = None,
        verbose: bool = False,
    ) -> None:
        raw_repo = repo_root or os.environ.get("SC_E2E_REPO_ROOT") or DEFAULT_REPO_ROOT
        self.repo_root: Path = _abspath_preserve_symlink(raw_repo)

        raw_erp = (
            erp_repo_root
            or os.environ.get("SC_E2E_ERP_REPO_ROOT")
            or (self.repo_root.parent / "sea-college-erp-demo")
        )
        self.erp_repo_root: Path = _abspath_preserve_symlink(raw_erp)

        raw_gemini = (
            gemini_skills_dir
            or os.environ.get("SC_E2E_GEMINI_SKILLS_DIR")
            or DEFAULT_GEMINI_SKILLS_DIR
        )
        self.gemini_skills_dir: Path = _abspath_preserve_symlink(raw_gemini)

        raw_agents = (
            agents_skills_dir
            or os.environ.get("SC_E2E_AGENTS_SKILLS_DIR")
            or DEFAULT_AGENTS_SKILLS_DIR
        )
        self.agents_skills_dir: Path = _abspath_preserve_symlink(raw_agents)

        raw_manifest = skills_manifest_path or os.environ.get("SC_E2E_SKILLS_MANIFEST") or ""
        if str(raw_manifest).strip():
            self.skills_manifest_path: Path = _abspath_preserve_symlink(raw_manifest)
        else:
            self.skills_manifest_path = self.gemini_skills_dir.parent / ".skills-sync-manifest.json"

        self.suite_dir: Path = SUITE_DIR
        candidate_bridge = self.repo_root / "docs" / "e2e" / "hadeer_e2e" / "router_bridge.php"
        self.router_path: Path = (
            candidate_bridge if candidate_bridge.is_file() else (SUITE_DIR / "router_bridge.php")
        )

        self.verbose = verbose
        self.run_id = secrets.token_hex(4)
        self.port = _find_free_port()
        self.base_url = f"http://127.0.0.1:{self.port}"
        self.http = HttpClient(self.base_url)

        self.tmp_root = Path(tempfile.mkdtemp(prefix="sc_hadeer_e2e_"))
        os.chmod(self.tmp_root, 0o700)
        self.cms_dir = self.tmp_root / "cms"
        self.storage_dir = self.tmp_root / "storage"
        self.erp_dir = self.tmp_root / "erp"
        self.sessions_dir = self.tmp_root / "sessions"
        self.php_tmp_dir = self.tmp_root / "php_tmp"
        self.fixtures_dir = self.tmp_root / "fixtures"
        self.secrets_file = self.tmp_root / "secrets.php"
        self.gbp_cache_file = self.storage_dir / "google_reviews_cache.json"
        self.erp_db_file = self.erp_dir / "sea_college_bigdata.sqlite3"

        for d in (
            self.cms_dir,
            self.storage_dir,
            self.erp_dir,
            self.sessions_dir,
            self.php_tmp_dir,
            self.fixtures_dir,
        ):
            d.mkdir(parents=True, exist_ok=True)

        self._hardcoded_snapshots: dict[Path, bytes | None] = self._read_hardcoded_storage()
        self._per_test_hardcoded_baseline: dict[Path, bytes | None] = dict(
            self._hardcoded_snapshots
        )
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

    @property
    def gemini_root(self) -> Path:
        return self.skills_manifest_path.parent

    def mark_interrupted(self) -> None:
        self._interrupted = True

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
        current = self._read_hardcoded_storage()
        for abs_p, orig_raw in self._hardcoded_snapshots.items():
            pre_raw = self._per_test_hardcoded_baseline.get(abs_p)
            cur_raw = current.get(abs_p)
            was_touched = abs_p in self._dirty_hardcoded_paths
            changed_in_test = cur_raw != pre_raw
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

    def _load_ta_seed_bytes(self) -> bytes:
        seed_path = self.repo_root / "storage" / "tripadvisor_reviews_seed.json"
        if seed_path.is_file():
            try:
                data = json.loads(seed_path.read_text(encoding="utf-8"))
            except (OSError, json.JSONDecodeError):
                data = {}
        else:
            data = {}
        if not isinstance(data, dict) or not data:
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
            "CRM_API_SECRET": CRM_MASTER_TEST_SECRET,
            "CRM_AGENT_KEY_HADEER": CRM_HADEER_ROLE_KEY,
            "CRM_AGENT_KEY_VIDEO_DIRECTOR": CRM_VIDEO_DIRECTOR_KEY,
            "CRM_AGENT_KEY_LARA": CRM_LARA_ROLE_KEY,
            "META_CAPI_TOKEN": "",
            "META_ACCESS_TOKEN": "",
            "GOOGLE_PLACES_API_KEY": "",
            "TRIPADVISOR_API_KEY": "ta_live_sample_key_4236",
            "GEMINI_API_KEY": "",
            "PRICE_SYNC_SECRET": PRICE_SYNC_TEST_SECRET,
            "CRM_WEBHOOK_URL": CRM_DISABLED_SENTINEL,
            "SC_CRM_SKIP_LIVE_WEBHOOK": "1",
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
        os.chmod(self.secrets_file, 0o600)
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

    def hermetic_env(self, *, base_url: str | None = None) -> dict[str, str]:
        env = os.environ.copy()
        env.update(
            {
                "PHP_CLI_SERVER_WORKERS": "4",
                "PYTHONDONTWRITEBYTECODE": "1",
                "PLAYWRIGHT_BROWSERS_PATH": os.environ.get(
                    "PLAYWRIGHT_BROWSERS_PATH", "/opt/ms-playwright"
                ),
                "SC_E2E_REPO_ROOT": str(self.repo_root),
                "SITE_ENV": "production",
                "SITE_URL": base_url or self.base_url,
                "SC_CMS_STORAGE_DIR": str(self.cms_dir),
                "SC_SECRETS_FILE": str(self.secrets_file),
                "LEADS_STORAGE_DIR": str(self.storage_dir),
                "GOOGLE_REVIEWS_CACHE_FILE": str(self.gbp_cache_file),
                "SC_ERP_DB_PATH": str(self.erp_db_file),
                "SC_CRM_SKIP_LIVE_WEBHOOK": "1",
                "CRM_WEBHOOK_URL": CRM_DISABLED_SENTINEL,
                "CRM_API_SECRET": CRM_MASTER_TEST_SECRET,
                "CRM_AGENT_KEY_HADEER": CRM_HADEER_ROLE_KEY,
                "CRM_AGENT_KEY_VIDEO_DIRECTOR": CRM_VIDEO_DIRECTOR_KEY,
                "CRM_AGENT_KEY_LARA": CRM_LARA_ROLE_KEY,
                "LARA_EMAIL_AUTOREPLY": "0",
                "LARA_WHATSAPP_AUTOREPLY": "0",
                "PRICE_SYNC_SECRET": PRICE_SYNC_TEST_SECRET,
                "TMPDIR": str(self.php_tmp_dir),
            }
        )
        return env

    def reset_state(self) -> None:
        """Reset all mutable CMS, storage, session, secret, and CRM SQLite rows between tests."""
        self.close_active_contexts()
        self.http = HttpClient(self.base_url)

        for d in (self.cms_dir, self.sessions_dir, self.storage_dir, self.php_tmp_dir):
            if d.is_dir():
                for child in list(d.iterdir()):
                    if child.is_dir():
                        shutil.rmtree(child, ignore_errors=True)
                    else:
                        child.unlink(missing_ok=True)
            else:
                d.mkdir(parents=True, exist_ok=True)

        if self.erp_db_file.is_file():
            try:
                conn = sqlite3.connect(str(self.erp_db_file), timeout=3.0)
                with conn:
                    for tbl in (
                        "website_leads_crm",
                        "diver_checkins",
                        "omnichannel_crm_threads",
                        "omnichannel_crm_messages",
                        "omnichannel_crm_events",
                        "ai_agent_api_audit",
                    ):
                        try:
                            conn.execute(f"DELETE FROM {tbl}")
                        except sqlite3.Error:
                            pass
                    try:
                        conn.execute("DELETE FROM reservations_fact WHERE voucher_no LIKE 'WEB-%'")
                    except sqlite3.Error:
                        pass
                conn.close()
            except sqlite3.Error:
                pass

        self.write_secrets()
        self.seed_review_caches()
        self._restore_hardcoded_storage()

    def start(self) -> None:
        self.reset_state()
        server_log = self.tmp_root / "php_server.log"
        last_err = ""

        for attempt in range(5):
            if attempt > 0:
                self.port = _find_free_port()
                self.base_url = f"http://127.0.0.1:{self.port}"
                self.http = HttpClient(self.base_url)
                self.write_secrets()

            if self._server_log_fh is not None:
                try:
                    self._server_log_fh.close()
                except BaseException:
                    pass
            self._server_log_fh = open(server_log, "wb")

            env = self.hermetic_env()
            cmd = [
                "php",
                f"-d=session.save_path={self.sessions_dir}",
                f"-d=sys_temp_dir={self.php_tmp_dir}",
                f"-d=upload_tmp_dir={self.php_tmp_dir}",
                "-d=sendmail_path=/bin/true",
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

            for _ in range(4):
                if self._proc.poll() is not None:
                    break
                time.sleep(0.015)

            if self._proc.poll() is not None:
                log_tail = server_log.read_text(encoding="utf-8", errors="replace")[-800:]
                last_err = (
                    f"php -S exited prematurely ({self._proc.returncode}) on port {self.port}: {log_tail}"
                )
                self._proc = None
                continue

            deadline = time.monotonic() + 6.0
            probe = self.new_client()
            started_ok = False
            while time.monotonic() < deadline:
                if self._proc.poll() is not None:
                    log_tail = server_log.read_text(encoding="utf-8", errors="replace")[-800:]
                    last_err = (
                        f"php -S exited prematurely ({self._proc.returncode}) on port {self.port}: {log_tail}"
                    )
                    self._proc = None
                    break
                try:
                    resp = probe.get("/robots.txt", timeout=1.5)
                    if resp.status in (200, 404):
                        started_ok = True
                        break
                except BaseException as exc:
                    last_err = str(exc)
                time.sleep(0.06)

            if started_ok:
                return

            self._terminate_php_proc()

        raise RuntimeError(
            f"Failed to start php -S after 5 attempts (last URL {self.base_url}): {last_err}"
        )

    @contextmanager
    def ephemeral_php_server(self, router_script: Path) -> Iterator[HttpClient]:
        """Launch a short-lived hermetic php -S instance (e.g. docs/dev_router.php) on a free port."""
        assert router_script.is_file(), f"Missing router script: {router_script}"
        proc: subprocess.Popen[bytes] | None = None
        log_fh: Any = None
        log_path = self.tmp_root / f"ephemeral_{router_script.stem}_{secrets.token_hex(3)}.log"

        try:
            started_client: HttpClient | None = None
            last_err = ""
            for _ in range(5):
                ep_port = _find_free_port()
                ep_url = f"http://127.0.0.1:{ep_port}"
                if log_fh is not None:
                    try:
                        log_fh.close()
                    except BaseException:
                        pass
                log_fh = open(log_path, "wb")
                env = self.hermetic_env(base_url=ep_url)
                cmd = [
                    "php",
                    f"-d=session.save_path={self.sessions_dir}",
                    f"-d=sys_temp_dir={self.php_tmp_dir}",
                    f"-d=upload_tmp_dir={self.php_tmp_dir}",
                    "-d=sendmail_path=/bin/true",
                    "-d=opcache.enable_cli=0",
                    "-S",
                    f"127.0.0.1:{ep_port}",
                    "-t",
                    str(self.repo_root),
                    str(router_script),
                ]
                proc = subprocess.Popen(
                    cmd,
                    cwd=str(self.repo_root),
                    env=env,
                    stdout=log_fh,
                    stderr=subprocess.STDOUT,
                    start_new_session=True,
                )
                for _ in range(3):
                    if proc.poll() is not None:
                        break
                    time.sleep(0.015)
                if proc.poll() is not None:
                    last_err = log_path.read_text(encoding="utf-8", errors="replace")[-500:]
                    proc = None
                    continue

                client = HttpClient(ep_url)
                deadline = time.monotonic() + 5.0
                while time.monotonic() < deadline:
                    if proc.poll() is not None:
                        break
                    try:
                        r = client.get("/robots.txt", timeout=1.5)
                        if r.status in (200, 404):
                            started_client = client
                            break
                    except BaseException as exc:
                        last_err = str(exc)
                    time.sleep(0.05)

                if started_client is not None:
                    break
                self._kill_subproc_group(proc)
                proc = None

            assert started_client is not None, (
                f"Failed to boot ephemeral php -S for {router_script}: {last_err}"
            )
            yield started_client
        finally:
            self._kill_subproc_group(proc)
            if log_fh is not None:
                try:
                    log_fh.close()
                except BaseException:
                    pass

    @staticmethod
    def _kill_subproc_group(proc: subprocess.Popen[bytes] | None) -> None:
        if proc is None:
            return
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

    def new_client(self) -> HttpClient:
        return HttpClient(self.base_url)

    def require_file(self, path: Path, desc: str = "file") -> Path:
        assert path.is_file(), f"Missing expected {desc}: {path}"
        return path

    def read_text_required(self, path: Path, desc: str = "file") -> str:
        self.require_file(path, desc)
        try:
            return path.read_text(encoding="utf-8")
        except UnicodeDecodeError as exc:
            raise AssertionError(f"Invalid UTF-8 in {desc} ({path}): {exc}") from exc
        except OSError as exc:
            raise AssertionError(f"Cannot read {desc} ({path}): {exc}") from exc

    def php_lint(self, path: Path) -> None:
        self.require_file(path, "PHP file")
        proc = subprocess.run(
            ["php", "-l", str(path)],
            capture_output=True,
            text=True,
            cwd=str(self.repo_root),
            env=self.hermetic_env(),
            timeout=10.0,
        )
        assert proc.returncode == 0, (
            f"php -l failed on {path} (rc={proc.returncode}): {proc.stdout} {proc.stderr}"
        )

    def eval_php_json(
        self,
        php_code: str,
        args: list[str] | None = None,
        *,
        timeout: float = 10.0,
    ) -> Any:
        """Run an isolated read-only PHP CLI probe and decode its JSON output into Python."""
        cmd = [
            "php",
            "-d",
            "display_errors=1",
            "-d",
            "error_reporting=32767",
            f"-d=session.save_path={self.sessions_dir}",
            f"-d=sys_temp_dir={self.php_tmp_dir}",
            "-r",
            php_code,
            *(args or []),
        ]
        try:
            proc = subprocess.run(
                cmd,
                capture_output=True,
                text=True,
                cwd=str(self.repo_root),
                env=self.hermetic_env(),
                timeout=timeout,
            )
        except subprocess.TimeoutExpired as exc:
            raise AssertionError(f"PHP CLI probe timed out after {timeout}s") from exc

        assert proc.returncode == 0, (
            f"PHP CLI probe failed (rc={proc.returncode}): stderr={proc.stderr[:400]!r} stdout={proc.stdout[:400]!r}"
        )
        for bad in ("Warning:", "Deprecated:", "Notice:", "Fatal error:", "Parse error:"):
            assert bad not in proc.stderr, f"PHP CLI stderr diagnostic {bad!r}: {proc.stderr[:400]!r}"
            assert bad not in proc.stdout, f"PHP CLI stdout diagnostic {bad!r}: {proc.stdout[:400]!r}"

        try:
            return json.loads(proc.stdout)
        except json.JSONDecodeError as exc:
            raise AssertionError(
                f"PHP CLI probe emitted invalid JSON: {proc.stdout[:360]!r} (stderr={proc.stderr[:240]!r})"
            ) from exc

    def admin_login_http(
        self, password: str = ADMIN_TEST_PASSWORD
    ) -> tuple[HttpClient, str]:
        """Authenticate an HttpClient session against /handlers/admin_api.php without repo mutations."""
        c = self.new_client()
        r_admin = c.get("/admin", follow_redirects=True)
        assert r_admin.status == 200, f"GET /admin expected 200, got {r_admin.status}"
        assert_no_php_errors(r_admin.text, "GET /admin")

        csrf = ""
        for pat in (
            r'name=["\']csrf_token["\'][^>]*value=["\']([^"\']+)["\']',
            r'name=["\']csrf-token["\'][^>]*content=["\']([^"\']+)["\']',
            r'csrfToken["\']?\s*:\s*["\']([^"\']+)["\']',
            r'csrf_token["\']?\s*:\s*["\']([^"\']+)["\']',
        ):
            m = re.search(pat, r_admin.text, re.I)
            if m and len(m.group(1)) >= 12:
                csrf = m.group(1)
                break
        if not csrf:
            r_st = c.get("/handlers/admin_api.php?action=auth.status")
            if r_st.status == 200:
                d_st = r_st.json()
                csrf = str(d_st.get("csrf_token") or d_st.get("csrf") or "")

        hdrs: dict[str, str] = {"Origin": self.base_url}
        if csrf:
            hdrs["X-CSRF-Token"] = csrf
        payload: dict[str, Any] = {"action": "auth.login", "password": password}
        if csrf:
            payload["csrf_token"] = csrf
        r_login = c.post_json("/handlers/admin_api.php", payload, headers=hdrs)
        assert r_login.status == 200, f"Admin login failed ({r_login.status}): {r_login.text[:240]}"
        body = r_login.json()
        assert body.get("ok") is True or body.get("authenticated") is True, f"Admin login rejected: {body}"

        new_csrf = str(
            body.get("csrf_token")
            or (body.get("data") or {}).get("csrf_token")
            or csrf
        )
        if not new_csrf:
            r_st2 = c.get("/handlers/admin_api.php?action=auth.status")
            if r_st2.status == 200:
                new_csrf = str(r_st2.json().get("csrf_token") or "")
        assert new_csrf, "Admin login did not return a valid CSRF token"
        return c, new_csrf

    def admin_api_post(
        self,
        client: HttpClient,
        csrf: str,
        candidate_actions: list[str],
        payload: dict[str, Any],
    ) -> tuple[str, HttpResponse]:
        cur_csrf = csrf
        last_resp: HttpResponse | None = None
        for act in candidate_actions:
            body = {"action": act, "csrf_token": cur_csrf, **payload}
            hdrs = {"Origin": self.base_url, "X-CSRF-Token": cur_csrf}
            resp = client.post_json("/handlers/admin_api.php", body, headers=hdrs)
            last_resp = resp
            if resp.status == 200:
                data = resp.json()
                rot = data.get("csrf_token") or (
                    data.get("data", {}).get("csrf_token")
                    if isinstance(data.get("data"), dict)
                    else ""
                )
                if isinstance(rot, str) and len(rot) >= 12:
                    cur_csrf = rot
                if data.get("ok") is True:
                    return cur_csrf, resp
            elif resp.status not in (400, 404):
                break
        detail = last_resp.text[:280] if last_resp is not None else "no response"
        raise AssertionError(
            f"Admin API POST actions {candidate_actions} did not succeed: {detail}"
        )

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
        strict_abort_external: bool = False,
        diag: PageDiagnostics | None = None,
    ) -> BrowserContext:
        vp = viewport or {"width": 1280, "height": 860}
        ctx = self.browser.new_context(
            locale=locale,
            viewport=vp,
            extra_http_headers=extra_http_headers or {},
        )

        def _route_guard(route: Any) -> None:
            req_url = route.request.url
            if req_url.startswith((self.base_url, "data:", "blob:", "about:")):
                route.continue_()
            elif (not strict_abort_external) and req_url.startswith(SOCIAL_EMBED_HOSTS):
                # Reached ONLY after Blink Content-Security-Policy frame-src/script-src permitted the request!
                if diag is not None:
                    diag.social_stub_hits.append(req_url)
                if route.request.resource_type in ("iframe", "document", "sub_frame"):
                    route.fulfill(
                        status=200,
                        content_type="text/html; charset=utf-8",
                        body="<!doctype html><html><head><meta charset='utf-8'><title>Social Embed Stub</title></head><body>Social Embed Hermetic Stub</body></html>",
                    )
                elif route.request.resource_type == "script":
                    route.fulfill(
                        status=200,
                        content_type="application/javascript; charset=utf-8",
                        body="/* social embed hermetic stub */",
                    )
                else:
                    route.fulfill(status=204, body="")
            else:
                if diag is not None:
                    diag.aborted_urls.append(req_url)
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
        strict_abort_external: bool = False,
        cookies: list[dict[str, Any]] | None = None,
        init_scripts: list[str] | None = None,
    ) -> Iterator[tuple[BrowserContext, Page, PageDiagnostics]]:
        diag = PageDiagnostics()
        ctx = self.new_context(
            locale=locale,
            viewport=viewport,
            extra_http_headers=extra_http_headers,
            strict_abort_external=strict_abort_external,
            diag=diag,
        )
        if cookies:
            ctx.add_cookies(cookies)

        page = ctx.new_page()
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
        if init_scripts:
            for script in init_scripts:
                page.add_init_script(script)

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

    def _terminate_php_proc(self) -> None:
        proc = self._proc
        self._proc = None
        self._kill_subproc_group(proc)
        if self._server_log_fh is not None:
            try:
                self._server_log_fh.close()
            except BaseException:
                pass
            self._server_log_fh = None

    def _cleanup_filesystem(self) -> None:
        try:
            self._restore_hardcoded_storage()
        finally:
            shutil.rmtree(self.tmp_root, ignore_errors=True)

    @staticmethod
    def _collect_descendant_pids(
        root_pid: int, exclude_roots: set[int] | None = None
    ) -> list[int]:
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
