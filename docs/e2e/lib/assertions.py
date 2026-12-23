"""Shared opaque-box banner, i18n, native-script, and Arabic RTL BiDi assertion helpers."""
from __future__ import annotations

import html
import re


EXPECTED_BANNER_THEMES: dict[str, set[str]] = {
    "top": {"bundles", "dives", "intro", "boats", "brand"},
    "middle": {
        "couples_same_yacht",
        "small_group_4to1",
        "zero_to_30m_mega",
        "zero_deposit_multilang",
        "tiran_15min_speedboat",
    },
    "bottom": {
        "all_inclusive_promise",
        "express_checkin_skip_checkdive",
        "vip_private_yacht_charter",
    },
    "side": {"dives", "intro", "boats", "brand", "bundles"},
}

ELEVEN_BANNER_TARGET_PAGES: tuple[tuple[str, str], ...] = (
    ("index", "/"),
    ("category", "/diving-courses-sharm-el-sheikh"),
    ("item", "/courses/padi-open-water-diver-sharm-el-sheikh"),
    ("services", "/services"),
    ("prices", "/prices"),
    ("guides", "/guides"),
    ("guide", "/guides/sharm-el-sheikh-scuba-diving-prices-guide"),
    ("dive-sites", "/dive-sites-sharm-el-sheikh"),
    ("about", "/about"),
    ("contact", "/contact"),
    ("faq", "/faq"),
)


def extract_visible_text(html_fragment: str) -> str:
    cleaned = re.sub(r"<(script|style)\b[^>]*>[\s\S]*?</\1>", " ", html_fragment, flags=re.I)
    cleaned = re.sub(r"<[^>]+>", " ", cleaned)
    cleaned = html.unescape(cleaned)
    return re.sub(r"\s+", " ", cleaned).strip()


def assert_no_raw_i18n_keys(
    html_text: str,
    prefixes: tuple[str, ...] = ("ny2027_", "lara_", "hb_", "cg_", "ci_", "banner_"),
    *,
    context: str = "",
) -> None:
    visible = extract_visible_text(html_text)
    pat = re.compile(r"\b(?:" + "|".join(re.escape(p) for p in prefixes) + r")[a-z0-9_]{2,}\b")
    matches = pat.findall(visible)
    prefix_msg = f"[{context}] " if context else ""
    assert not matches, (
        f"{prefix_msg}Raw untranslated i18n key(s) leaked into visible HTML: {sorted(set(matches))[:10]}"
    )


def assert_native_script_present(text: str, lang: str, *, context: str = "") -> None:
    prefix = f"[{context} ({lang})] " if context else f"[{lang}] "
    assert isinstance(text, str) and text.strip(), f"{prefix}Empty localized string"
    if lang == "ar":
        assert re.search(r"[\u0600-\u06FF]", text), (
            f"{prefix}Expected Arabic script in {text[:120]!r}"
        )
    elif lang == "ru":
        assert re.search(r"[\u0400-\u04FF]", text), (
            f"{prefix}Expected Cyrillic script in {text[:120]!r}"
        )
    elif lang == "zh":
        assert re.search(r"[\u4e00-\u9fff]", text), (
            f"{prefix}Expected Chinese Han script in {text[:120]!r}"
        )


def assert_rtl_bidi_wrapped(html_fragment: str, token: str, *, context: str = "") -> None:
    """Verify an LTR token (price, rating, handle, phone) in RTL HTML is isolated via <bdi> or dir='ltr'."""
    prefix = f"[{context}] " if context else ""
    escaped = re.escape(token)
    patterns = (
        rf"<bdi\b[^>]*>[^<]*{escaped}[^<]*</bdi>",
        rf'dir=["\']ltr["\'][^>]*>[^<]*{escaped}',
        rf"<bdi\b[^>]*>[\s\S]{{0,120}}?{escaped}[\s\S]{{0,120}}?</bdi>",
        rf'<[a-z0-9]+\b[^>]*dir=["\']ltr["\'][^>]*>[\s\S]{{0,160}}?{escaped}[\s\S]{{0,160}}?</[a-z0-9]+>',
    )
    matched = any(re.search(p, html_fragment, re.I) for p in patterns)
    assert matched, (
        f"{prefix}Expected LTR token {token!r} to be wrapped in <bdi> or dir='ltr' inside Arabic RTL markup"
    )
