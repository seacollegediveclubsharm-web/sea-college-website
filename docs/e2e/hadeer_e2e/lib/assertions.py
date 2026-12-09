"""Pure-Python YAML frontmatter, Pillow 5-tier WebP, ISO-BMFF/PyAV MP4, RTL, CRM & 2027 assertions."""
from __future__ import annotations

import hashlib
import html
import json
from pathlib import Path
import re
import struct
import sys
from typing import Any

sys.dont_write_bytecode = True

import av
from PIL import Image, ImageStat

from .harness import (
    ALL_LANGS,
    HadeerE2EHarness,
    HttpClient,
    HttpResponse,
    NON_EN_LANGS,
    assert_no_php_errors,
    extract_csrf_token,
    future_iso_date,
)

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

FLAGSHIP_12_ITEM_KEYS: tuple[str, ...] = (
    "owd",
    "aowd",
    "dsd-2-boat",
    "dsd-quick-reef",
    "bundle-mega",
    "dive-6",
    "dive-10",
    "snork-ras-adult",
    "speed-2h",
    "private-1-5",
    "sup-thistlegorm",
    "bubblemaker",
)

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


def sha256_file(path: Path) -> str:
    assert path.is_file(), f"Missing file for SHA-256: {path}"
    return hashlib.sha256(path.read_bytes()).hexdigest()


def parse_skill_frontmatter(skill_md_path: Path) -> tuple[dict[str, str], str]:
    """Deterministic pure-Python strict 2-key ('name', 'description') YAML frontmatter parser."""
    assert skill_md_path.is_file(), f"Missing SKILL.md: {skill_md_path}"
    raw = skill_md_path.read_bytes()
    assert not raw.startswith(b"\xef\xbb\xbf"), f"{skill_md_path} must not start with UTF-8 BOM"
    assert b"\x00" not in raw, f"{skill_md_path} contains NUL bytes"
    try:
        text = raw.decode("utf-8")
    except UnicodeDecodeError as exc:
        raise AssertionError(f"{skill_md_path} is not valid UTF-8: {exc}") from exc
    assert "\ufffd" not in text, f"{skill_md_path} contains Unicode replacement characters"

    m = re.match(r"\A---\r?\n(.*?)\r?\n---\r?\n([\s\S]+)\Z", text)
    assert m, f"{skill_md_path} missing valid opening/closing '---' YAML frontmatter block"
    fm_raw, body = m.group(1), m.group(2)
    assert body.strip(), f"{skill_md_path} markdown body after frontmatter is empty"
    assert not re.match(r"\A\s*---\r?\n", body), (
        f"{skill_md_path} has duplicate YAML frontmatter block at start of body"
    )

    keys_order: list[str] = []
    parsed: dict[str, str] = {}
    current_key: str | None = None
    block_mode: str = ""

    for idx, line in enumerate(fm_raw.splitlines(), start=2):
        if not line.strip() or line.lstrip().startswith("#"):
            continue
        if line[0] in (" ", "\t"):
            assert line[0] != "\t", f"{skill_md_path}:{idx}: tab indentation forbidden in YAML frontmatter"
            assert current_key is not None, (
                f"{skill_md_path}:{idx}: unexpected leading indentation before any key"
            )
            sep = "\n" if block_mode == "|" else " "
            prev = parsed[current_key]
            parsed[current_key] = (prev + sep + line.strip()).strip() if prev else line.strip()
            continue

        km = re.match(r"^([A-Za-z0-9_-]+)\s*:\s*(.*)$", line)
        assert km, f"{skill_md_path}:{idx}: malformed YAML frontmatter line: {line!r}"
        k, v = km.group(1), km.group(2).strip()
        assert k not in parsed, f"{skill_md_path}:{idx}: duplicate YAML key {k!r}"
        block_mode = ""
        if v in (">", ">-", "|", "|-"):
            block_mode = "|" if v.startswith("|") else ">"
            v = ""
        elif len(v) >= 2 and v[0] == v[-1] and v[0] in ("'", '"'):
            q = v[0]
            v = v[1:-1].replace("''", "'") if q == "'" else v[1:-1].replace('\\"', '"')
        keys_order.append(k)
        parsed[k] = v
        current_key = k

    assert set(keys_order) == {"name", "description"} and len(keys_order) == 2, (
        f"{skill_md_path}: expected strictly 2 frontmatter keys ('name', 'description'), got {keys_order}"
    )
    assert parsed["name"].strip(), f"{skill_md_path}: frontmatter 'name' must be non-empty"
    assert parsed["description"].strip(), f"{skill_md_path}: frontmatter 'description' must be non-empty"
    return parsed, body


def extract_fenced_json_blocks(markdown_text: str) -> list[Any]:
    blocks: list[Any] = []
    pattern = re.compile(r"```json\s*\r?\n([\s\S]*?)\r?\n```", re.IGNORECASE)
    for idx, m in enumerate(pattern.finditer(markdown_text), start=1):
        raw = m.group(1).strip()
        try:
            blocks.append(json.loads(raw))
        except json.JSONDecodeError as exc:
            raise AssertionError(
                f"Invalid JSON in fenced ```json block #{idx}: {exc} | snippet={raw[:220]!r}"
            ) from exc
    return blocks


def load_hadeer_manifest(
    h: HadeerE2EHarness, *, preload_site_config: bool = True
) -> dict[str, Any]:
    manifest_path = h.repo_root / "data" / "hadeer_creatives.php"
    assert manifest_path.is_file(), f"Missing Hadeer creatives manifest: {manifest_path}"
    php_code = (
        'if (!defined("ROOT_DIR")) { define("ROOT_DIR", $argv[1]); } '
        'if ($argv[2] === "1") { require_once $argv[1] . "/config/site_config.php"; } '
        '$d = require $argv[1] . "/data/hadeer_creatives.php"; '
        'if (!is_array($d)) { fwrite(STDERR, "MANIFEST_NOT_ARRAY"); exit(3); } '
        "echo json_encode($d, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);"
    )
    data = h.eval_php_json(
        php_code, [str(h.repo_root), "1" if preload_site_config else "0"]
    )
    assert isinstance(data, dict), f"Expected dict from hadeer_creatives.php, got {type(data).__name__}"
    return data


def load_catalog_items_map(h: HadeerE2EHarness) -> dict[str, dict[str, Any]]:
    cat_path = h.repo_root / "data" / "catalog.php"
    assert cat_path.is_file(), f"Missing data/catalog.php: {cat_path}"
    php_code = (
        'if (!defined("ROOT_DIR")) { define("ROOT_DIR", $argv[1]); } '
        'require_once $argv[1] . "/includes/bootstrap.php"; '
        '$cat = require $argv[1] . "/data/catalog.php"; '
        '$out = []; '
        'foreach ($cat as $secKey => $sec) { '
        '  if (!is_array($sec) || empty($sec["groups"])) continue; '
        '  foreach ($sec["groups"] as $grp) { '
        '    foreach (($grp["items"] ?? []) as $it) { '
        '      $id = (string) ($it["id"] ?? ""); '
        '      if ($id === "") continue; '
        '      $out[$id] = [ '
        '        "id" => $id, '
        '        "section" => (string) $secKey, '
        '        "slug" => (string) ($it["slug"] ?? ""), '
        '        "price" => $it["price"] ?? null, '
        '        "img" => (string) ($it["img"] ?? ""), '
        '        "is_standalone" => sc_is_catalog_item($it), '
        '        "url" => sc_is_catalog_item($it) ? item_url($it) : "", '
        '      ]; '
        '    } '
        '  } '
        '} '
        "echo json_encode($out, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);"
    )
    res = h.eval_php_json(php_code, [str(h.repo_root)])
    assert isinstance(res, dict) and res, "data/catalog.php returned empty catalog map"
    return res


def load_dive_sites_map(h: HadeerE2EHarness) -> dict[str, dict[str, Any]]:
    ds_path = h.repo_root / "data" / "dive_sites.php"
    assert ds_path.is_file(), f"Missing data/dive_sites.php: {ds_path}"
    php_code = (
        'if (!defined("ROOT_DIR")) { define("ROOT_DIR", $argv[1]); } '
        'require_once $argv[1] . "/includes/bootstrap.php"; '
        '$ds = require $argv[1] . "/data/dive_sites.php"; '
        '$out = []; '
        'foreach (($ds["sites"] ?? []) as $s) { '
        '  $id = (string) ($s["id"] ?? ""); '
        '  if ($id !== "") { $out[$id] = ["id" => $id, "img" => (string) ($s["img"] ?? "")]; } '
        '} '
        "echo json_encode($out, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);"
    )
    res = h.eval_php_json(php_code, [str(h.repo_root)])
    assert isinstance(res, dict) and res, "data/dive_sites.php returned empty sites map"
    return res


def load_item_galleries_map(h: HadeerE2EHarness) -> dict[str, Any]:
    ig_path = h.repo_root / "data" / "item_galleries.php"
    assert ig_path.is_file(), f"Missing data/item_galleries.php: {ig_path}"
    php_code = (
        'if (!defined("ROOT_DIR")) { define("ROOT_DIR", $argv[1]); } '
        'require_once $argv[1] . "/includes/bootstrap.php"; '
        '$ig = require $argv[1] . "/data/item_galleries.php"; '
        "echo json_encode($ig, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);"
    )
    res = h.eval_php_json(php_code, [str(h.repo_root)])
    assert isinstance(res, dict) and res, "data/item_galleries.php returned empty galleries map"
    return res


def assert_responsive_image_set(
    assets_dir: Path,
    rel_from_assets: str,
    *,
    expected_size: tuple[int, int] | None = None,
    expected_aspect: float | None = None,
    aspect_tol: float = 0.05,
    min_size: tuple[int, int] = (640, 400),
    min_stddev: float = 15.0,
) -> tuple[int, int, str]:
    """Validate <stem>.jpg + <stem>.webp + -320w.webp + -480w.webp + -640w.webp via Pillow."""
    assert isinstance(rel_from_assets, str) and rel_from_assets.strip(), (
        f"Empty image path: {rel_from_assets!r}"
    )
    clean = rel_from_assets.lstrip("/")
    assert ".." not in clean and "\\" not in clean and clean.endswith(".jpg"), (
        f"Invalid relative .jpg path: {rel_from_assets!r}"
    )
    jpg_path = assets_dir / clean
    assert jpg_path.is_file(), f"Missing JPEG file on disk: {jpg_path}"
    jpg_size = jpg_path.stat().st_size
    assert jpg_size >= 4096, f"Suspiciously small JPEG ({jpg_size} B < 4096 B): {jpg_path}"

    try:
        with Image.open(jpg_path) as v_im:
            v_im.verify()
        with Image.open(jpg_path) as im:
            assert im.format == "JPEG", f"{jpg_path}: expected JPEG format, got {im.format}"
            assert im.mode == "RGB", f"{jpg_path}: expected RGB mode, got {im.mode}"
            w, h = im.size
            if expected_size is not None:
                assert (w, h) == expected_size, (
                    f"{jpg_path}: expected dimensions {expected_size}, got {(w, h)}"
                )
            assert w >= min_size[0] and h >= min_size[1], (
                f"{jpg_path}: size {(w, h)} below minimum {min_size}"
            )
            aspect = w / h
            if expected_aspect is not None:
                assert abs(aspect - expected_aspect) <= aspect_tol, (
                    f"{jpg_path}: aspect ratio {aspect:.4f} differs from expected {expected_aspect:.4f} (tol={aspect_tol})"
                )
            stat = ImageStat.Stat(im)
            mean_lum = sum(stat.mean[:3]) / 3.0
            assert 10.0 <= mean_lum <= 245.0, (
                f"{jpg_path}: blank/extreme luminance {mean_lum:.1f}"
            )
            assert max(stat.stddev[:3]) >= min_stddev, (
                f"{jpg_path}: low pixel stddev {stat.stddev} < {min_stddev} (solid/placeholder image)"
            )
            colors = im.resize((64, 64)).getcolors(maxcolors=4096)
            assert colors is None or len(colors) >= 64, (
                f"{jpg_path}: too few distinct colors ({len(colors or [])} < 64)"
            )
    except (OSError, ValueError, SyntaxError) as exc:
        raise AssertionError(f"Corrupt or unreadable JPEG {jpg_path}: {exc}") from exc

    stem_str = str(jpg_path)[:-4]
    full_webp = Path(stem_str + ".webp")
    assert full_webp.is_file() and full_webp.stat().st_size >= 1024, (
        f"Missing or tiny full WebP sibling: {full_webp}"
    )
    try:
        with Image.open(full_webp) as wv:
            wv.verify()
        with Image.open(full_webp) as wim:
            assert wim.format == "WEBP", f"{full_webp}: expected WEBP, got {wim.format}"
            assert wim.width >= min(w, 640), (
                f"{full_webp}: width {wim.width} < {min(w, 640)}"
            )
            assert abs((wim.width / wim.height) - aspect) < 0.035, (
                f"{full_webp}: aspect mismatch {wim.size} vs {(w, h)}"
            )
    except (OSError, ValueError, SyntaxError) as exc:
        raise AssertionError(f"Corrupt full WebP {full_webp}: {exc}") from exc

    for tier_w in (320, 480, 640):
        tier_path = Path(f"{stem_str}-{tier_w}w.webp")
        assert tier_path.is_file() and tier_path.stat().st_size >= 512, (
            f"Missing or tiny responsive WebP tier: {tier_path}"
        )
        try:
            with Image.open(tier_path) as tv:
                tv.verify()
            with Image.open(tier_path) as tim:
                assert tim.format == "WEBP", f"{tier_path}: expected WEBP, got {tim.format}"
                expected_tw = min(tier_w, w)
                assert tim.width == expected_tw, (
                    f"{tier_path}: expected width {expected_tw}, got {tim.width}"
                )
                assert abs((tim.width / tim.height) - aspect) < 0.04, (
                    f"{tier_path}: aspect mismatch {tim.size} vs {(w, h)}"
                )
        except (OSError, ValueError, SyntaxError) as exc:
            raise AssertionError(f"Corrupt tier WebP {tier_path}: {exc}") from exc

    return w, h, hashlib.sha256(jpg_path.read_bytes()).hexdigest()


def parse_iso_bmff_top_boxes(mp4_path: Path) -> list[tuple[str, int, int]]:
    """Pure-Python ISO-BMFF top-level box parser verifying atom structure & +faststart layout."""
    assert mp4_path.is_file(), f"Missing MP4 file: {mp4_path}"
    total = mp4_path.stat().st_size
    assert total >= 32768, f"{mp4_path}: MP4 file suspiciously small ({total} B < 32768 B)"
    boxes: list[tuple[str, int, int]] = []
    off = 0
    try:
        with mp4_path.open("rb") as fh:
            while off < total:
                fh.seek(off)
                hdr = fh.read(8)
                assert len(hdr) == 8, f"{mp4_path}: truncated MP4 atom header at offset {off}"
                bsize, btype_raw = struct.unpack(">I4s", hdr)
                btype = btype_raw.decode("latin1")
                if bsize == 1:
                    ext = fh.read(8)
                    assert len(ext) == 8, f"{mp4_path}: truncated 64-bit atom largesize at {off}"
                    bsize = struct.unpack(">Q", ext)[0]
                    assert bsize >= 16, f"{mp4_path}: invalid 64-bit box size {bsize}"
                elif bsize == 0:
                    bsize = total - off
                else:
                    assert bsize >= 8, (
                        f"{mp4_path}: invalid box size {bsize} for {btype!r} at {off}"
                    )
                assert off + bsize <= total, (
                    f"{mp4_path}: box {btype!r} at {off} overflows file size ({off + bsize} > {total})"
                )
                boxes.append((btype, off, bsize))
                off += bsize
    except OSError as exc:
        raise AssertionError(f"Failed reading MP4 boxes from {mp4_path}: {exc}") from exc

    assert off == total, f"{mp4_path}: parsed boxes sum to {off}, expected {total}"
    assert boxes, f"{mp4_path}: zero ISO-BMFF boxes parsed"
    return boxes


def assert_mp4_faststart(mp4_path: Path) -> list[tuple[str, int, int]]:
    boxes = parse_iso_bmff_top_boxes(mp4_path)
    names = [b[0] for b in boxes]
    assert names[0] == "ftyp", f"{mp4_path}: first atom must be 'ftyp', got {names[0]!r}"
    assert "moov" in names and "mdat" in names, (
        f"{mp4_path}: missing 'moov' or 'mdat' atoms in top-level boxes {names}"
    )
    moov_off = next(off for name, off, _ in boxes if name == "moov")
    mdat_off = next(off for name, off, _ in boxes if name == "mdat")
    assert moov_off < mdat_off, (
        f"{mp4_path}: NOT +faststart! moov offset ({moov_off}) >= mdat offset ({mdat_off})"
    )
    return boxes


def assert_mp4_stream_and_keyframes(
    mp4_path: Path,
    expected_w: int,
    expected_h: int,
    expected_dur: float | None = None,
    *,
    decode_keyframes: bool = True,
) -> dict[str, Any]:
    """Verify MP4 +faststart, H.264 yuv420p + AAC stream metadata, rotate=0, and multi-timestamp motion."""
    boxes = assert_mp4_faststart(mp4_path)

    try:
        container = av.open(str(mp4_path))
    except (av.AVError, OSError, ValueError) as exc:
        raise AssertionError(f"PyAV failed to open MP4 {mp4_path}: {exc}") from exc

    with container:
        assert len(container.streams.video) >= 1, f"{mp4_path}: no video stream"
        vs = container.streams.video[0]
        codec_name = vs.codec_context.name
        assert codec_name == "h264", f"{mp4_path}: expected h264 video codec, got {codec_name}"
        assert vs.pix_fmt == "yuv420p", f"{mp4_path}: expected yuv420p pix_fmt, got {vs.pix_fmt}"
        assert (vs.width, vs.height) == (expected_w, expected_h), (
            f"{mp4_path}: expected {(expected_w, expected_h)}, got {(vs.width, vs.height)}"
        )
        rot = str(vs.metadata.get("rotate", "0")).strip()
        assert rot in ("", "0"), (
            f"{mp4_path}: unapplied rotation metadata tag rotate={rot!r} (must be baked upright)"
        )

        fps = float(vs.average_rate) if vs.average_rate else 30.0
        assert 15.0 <= fps <= 62.0, f"{mp4_path}: unexpected frame rate {fps:.2f} fps"

        if container.duration:
            dur = float(container.duration / av.time_base)
        elif vs.duration and vs.time_base:
            dur = float(vs.duration * vs.time_base)
        else:
            dur = 0.0
        assert dur >= 5.0, f"{mp4_path}: video duration too short ({dur:.2f}s < 5.0s)"
        if expected_dur is not None:
            assert abs(dur - float(expected_dur)) <= 2.5, (
                f"{mp4_path}: manifest duration_sec={expected_dur} vs actual stream duration={dur:.2f}s"
            )

        audio_codec = ""
        if container.streams.audio:
            audio_codec = container.streams.audio[0].codec_context.name
            assert audio_codec == "aac", f"{mp4_path}: expected AAC audio codec, got {audio_codec}"

        frame_hashes: list[str] = []
        if decode_keyframes:
            for frac in (0.15, 0.50, 0.85):
                target_ts = int(max(0.0, dur * frac) * av.time_base)
                try:
                    container.seek(target_ts, any_frame=False, backward=True)
                    decoded_img = None
                    for frame in container.decode(video=0):
                        decoded_img = frame.to_image().convert("RGB")
                        break
                except (av.AVError, OSError, ValueError) as exc:
                    raise AssertionError(
                        f"{mp4_path}: failed decoding frame at {frac*100:.0f}%: {exc}"
                    ) from exc

                assert decoded_img is not None, (
                    f"{mp4_path}: no decodable frame at {frac*100:.0f}% ({dur*frac:.2f}s)"
                )
                assert decoded_img.size == (expected_w, expected_h), (
                    f"{mp4_path}: decoded frame size {decoded_img.size} != {(expected_w, expected_h)}"
                )
                st = ImageStat.Stat(decoded_img)
                lum = sum(st.mean[:3]) / 3.0
                assert 8.0 < lum < 248.0, (
                    f"{mp4_path}: black/white frame at {frac*100:.0f}% (lum={lum:.1f})"
                )
                assert max(st.stddev[:3]) > 12.0, (
                    f"{mp4_path}: flat/corrupt frame at {frac*100:.0f}% (stddev={st.stddev})"
                )
                frame_hashes.append(hashlib.sha256(decoded_img.tobytes()).hexdigest())

            assert len(set(frame_hashes)) >= 2, (
                f"{mp4_path}: zero temporal motion across 15%/50%/85% timestamps"
            )

    return {
        "boxes": [b[0] for b in boxes],
        "width": expected_w,
        "height": expected_h,
        "duration_sec": dur,
        "fps": fps,
        "audio_codec": audio_codec,
        "frame_hashes": frame_hashes,
    }


def parse_iso8601_duration_seconds(iso_dur: str) -> float:
    m = re.fullmatch(r"PT(?:(\d+)H)?(?:(\d+)M)?(?:(\d+(?:\.\d+)?)S)?", iso_dur.strip())
    assert m and any(m.groups()), f"Invalid ISO-8601 duration string: {iso_dur!r}"
    hours = float(m.group(1) or 0)
    mins = float(m.group(2) or 0)
    secs = float(m.group(3) or 0)
    return hours * 3600.0 + mins * 60.0 + secs


def parse_csp_directives(csp_header: str) -> dict[str, list[str]]:
    assert csp_header.strip(), "Empty Content-Security-Policy header"
    directives: dict[str, list[str]] = {}
    for raw_part in csp_header.split(";"):
        part = raw_part.strip()
        if not part:
            continue
        tokens = part.split()
        directives[tokens[0].lower()] = tokens[1:]
    return directives


def extract_visible_text(html_fragment: str) -> str:
    cleaned = re.sub(r"<(script|style)\b[^>]*>[\s\S]*?</\1>", " ", html_fragment, flags=re.I)
    cleaned = re.sub(r"<[^>]+>", " ", cleaned)
    cleaned = html.unescape(cleaned)
    return re.sub(r"\s+", " ", cleaned).strip()


def assert_no_raw_i18n_keys(
    html_text: str,
    prefixes: tuple[str, ...] = ("hb_", "cg_", "ci_", "banner_"),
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


def assert_crm_hadeer_forbidden_403(
    resp: HttpResponse, *, expected_action: str = ""
) -> dict[str, Any]:
    """Anti-false-pass CRM 403 assertion: distinguishes post-M1 PII enforcement from pre-M1 unknown role."""
    assert resp.status == 403, (
        f"Expected HTTP 403 for hadeer forbidden action {expected_action!r}, got {resp.status}: {resp.text[:240]}"
    )
    data = resp.json()
    assert isinstance(data, dict), f"Expected JSON object on 403, got {data!r}"
    assert data.get("ok") is False, f"Expected ok=False on 403, got {data!r}"
    assert data.get("role") == "hadeer", (
        f"Expected role='hadeer' in 403 payload (pre-M1 unsupported-role false-pass guard!), got {data!r}"
    )
    err = str(data.get("error", "")).lower()
    assert "not authorized" in err, (
        f"Expected 'not authorized' least-privilege error in 403 payload, got {data!r}"
    )
    if expected_action:
        assert expected_action.lower() in err, (
            f"Expected action {expected_action!r} mentioned in 403 error, got {data!r}"
        )
    allowed = data.get("allowed")
    if isinstance(allowed, list):
        assert "hadeer" not in allowed, f"Role 'hadeer' must not appear in allowed list: {allowed}"
    return data


def lang_prefix(lang: str) -> str:
    return "" if lang == "en" else f"/{lang}"


def lang_route(lang: str, clean_path: str) -> str:
    p = "/" + clean_path.lstrip("/")
    if lang == "en":
        return p
    if p == "/":
        return f"/{lang}/"
    return f"/{lang}{p}"


def submit_booking_lead(
    h: HadeerE2EHarness,
    client: HttpClient,
    *,
    page_path: str = "/prices",
    name: str = "Nour 2027 E2E",
    phone: str = "+20 111 222 3344",
    email: str = "nour.2027.e2e@example.com",
    hotel: str = "Rixos Premium Seagate",
    level: str = "owd",
    cart: list[dict[str, Any]] | None = None,
    interest: str = "",
    people: int = 1,
    lang: str = "en",
    extra_fields: dict[str, Any] | None = None,
    headers: dict[str, str] | None = None,
) -> tuple[HttpResponse, dict[str, Any]]:
    r_page = client.get(page_path)
    assert r_page.status == 200, f"GET {page_path} expected 200, got {r_page.status}"
    assert_no_php_errors(r_page.text, f"GET {page_path}")
    csrf = extract_csrf_token(r_page.text)

    fields: dict[str, Any] = {
        "csrf_token": csrf,
        "form_id": "booking",
        "lang": lang,
        "name": name,
        "phone": phone,
        "email": email,
        "people": str(people),
        "date": future_iso_date(14),
        "hotel": hotel,
        "level": level,
        "cart": json.dumps(cart if cart is not None else [{"id": "dive-6", "qty": 1}]),
        "interest": interest,
        "consent": "1",
        "website": "",
    }
    if extra_fields:
        fields.update(extra_fields)

    req_hdrs = {"Referer": h.base_url + page_path, "Origin": h.base_url}
    if headers:
        req_hdrs.update(headers)
    resp = client.post_form("/handlers/lead_capture.php", fields, headers=req_hdrs)
    assert_no_php_errors(resp.text, "POST /handlers/lead_capture.php")
    return resp, resp.json()


def submit_diver_checkin(
    h: HadeerE2EHarness,
    client: HttpClient,
    *,
    page_path: str = "/thank-you",
    name: str = "Nour 2027 E2E",
    phone: str = "+20 111 222 3344",
    hotel: str = "Domina Coral Bay",
    room_number: str = "412",
    lead_event_id: str = "",
    lang: str = "en",
    passport_file: tuple[str, str, bytes] | None = None,
    license_file: tuple[str, str, bytes] | None = None,
    extra_fields: dict[str, Any] | None = None,
) -> tuple[HttpResponse, dict[str, Any]]:
    r_page = client.get(page_path)
    assert r_page.status == 200, f"GET {page_path} expected 200, got {r_page.status}"
    assert_no_php_errors(r_page.text, f"GET {page_path}")
    csrf = extract_csrf_token(r_page.text)

    fields: dict[str, Any] = {
        "csrf_token": csrf,
        "lead_event_id": lead_event_id,
        "lang": lang,
        "name": name,
        "phone": phone,
        "booking_summary": "6-Dive Certified Pack (€210)",
        "arrival_date": future_iso_date(14),
        "divers_count": "1",
        "cert_agency": "PADI",
        "cert_number": "PADI-2027-E2E",
        "logged_dives": "42",
        "last_dive_date": (future_iso_date(-45)),
        "height_cm": "180",
        "weight_kg": "80",
        "wetsuit_size": "L",
        "bcd_size": "L",
        "fin_size": "43-44",
        "hotel": hotel,
        "room_number": room_number,
        "med_q1": "no",
        "med_q2": "no",
        "med_q3": "no",
        "medical_waiver": "1",
        "website": "",
    }
    if extra_fields:
        fields.update(extra_fields)

    files: list[tuple[str, str, str, bytes]] = []
    if passport_file is not None:
        files.append(("passport_file", passport_file[0], passport_file[1], passport_file[2]))
    if license_file is not None:
        files.append(("license_file", license_file[0], license_file[1], license_file[2]))

    req_hdrs = {"Referer": h.base_url + page_path, "Origin": h.base_url}
    if files:
        resp = client.post_multipart(
            "/handlers/diver_checkin.php", fields, files, headers=req_hdrs
        )
    else:
        resp = client.post_form("/handlers/diver_checkin.php", fields, headers=req_hdrs)
    assert_no_php_errors(resp.text, "POST /handlers/diver_checkin.php")
    return resp, resp.json()


def assert_2027_structural_invariants(
    h: HadeerE2EHarness, *, check_dev_router_v_token: bool = True
) -> None:
    """Collision-proof semantic checks for the protected 2027 Express Booking working tree."""
    checkin_doc = h.repo_root / "handlers" / "checkin_doc.php"
    checkin_i18n = h.repo_root / "lang" / "checkin_2027_i18n.php"
    h.php_lint(checkin_doc)
    h.php_lint(checkin_i18n)

    doc_src = h.read_text_required(checkin_doc, "handlers/checkin_doc.php")
    assert "SC_NO_SESSION" in doc_src and "sandbox" in doc_src, (
        "handlers/checkin_doc.php missing SC_NO_SESSION or sandbox CSP"
    )

    i18n_data = h.eval_php_json(
        '$d = require $argv[1] . "/lang/checkin_2027_i18n.php"; '
        "echo json_encode($d, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);",
        [str(h.repo_root)],
    )
    assert isinstance(i18n_data, dict), "checkin_2027_i18n.php must return an array"
    for lg in ALL_LANGS:
        sub = i18n_data.get(lg)
        assert isinstance(sub, dict) and len(sub) >= 35, (
            f"checkin_2027_i18n.php[{lg!r}] expected >= 35 keys, got {len(sub or {})}"
        )
        for req_k in ("ci_express_badge", "ci_confirm_sayed_btn", "ci_cam_modal_title"):
            assert str(sub.get(req_k, "")).strip(), (
                f"checkin_2027_i18n.php[{lg!r}] missing {req_k!r}"
            )

    fv2_src = h.read_text_required(
        h.repo_root / "lang" / "features_v2_i18n.php", "lang/features_v2_i18n.php"
    )
    assert "checkin_2027_i18n.php" in fv2_src, (
        "lang/features_v2_i18n.php lost its checkin_2027_i18n.php merge!"
    )

    boot_src = h.read_text_required(
        h.repo_root / "includes" / "bootstrap.php", "includes/bootstrap.php"
    )
    assert "camera=(self)" in boot_src, (
        "includes/bootstrap.php lost Permissions-Policy camera=(self)!"
    )

    htaccess_src = h.read_text_required(h.repo_root / ".htaccess", ".htaccess")
    assert "checkin_doc.php" in htaccess_src and "[a-f0-9]{32}" in htaccess_src, (
        ".htaccess lost /v/<32-hex> -> handlers/checkin_doc.php rule!"
    )

    e2e_router_src = h.read_text_required(
        h.repo_root / "docs" / "e2e" / "e2e_router.php", "docs/e2e/e2e_router.php"
    )
    assert "checkin_doc.php" in e2e_router_src and "[a-f0-9]{32}" in e2e_router_src, (
        "docs/e2e/e2e_router.php lost /v/<32-hex> -> handlers/checkin_doc.php rule!"
    )

    if check_dev_router_v_token:
        dev_router_src = h.read_text_required(
            h.repo_root / "docs" / "dev_router.php", "docs/dev_router.php"
        )
        assert "checkin_doc.php" in dev_router_src and "[a-f0-9]{32}" in dev_router_src, (
            "docs/dev_router.php missing /v/<32-hex> -> handlers/checkin_doc.php sync (M4 F13/F14 contract)"
        )

    form_src = h.read_text_required(
        h.repo_root / "includes" / "checkin_form.php", "includes/checkin_form.php"
    )
    for marker in (
        "checkin-2027",
        'data-doc-box="passport"',
        'data-doc-box="license"',
        "ci27-cam-modal",
    ):
        assert marker in form_src, f"includes/checkin_form.php missing 2027 marker {marker!r}"

    base_css = h.read_text_required(
        h.repo_root / "assets" / "css" / "dist" / "base.min.css",
        "assets/css/dist/base.min.css",
    )
    assert ".ci27-cam-modal" in base_css and ".ci27-docbox" in base_css, (
        "assets/css/dist/base.min.css lost compiled 2027 .ci27-* styles!"
    )

    main_js = h.read_text_required(
        h.repo_root / "assets" / "js" / "main.js", "assets/js/main.js"
    )
    assert "_scDocFiles" in main_js and "data-autofit-h" in main_js, (
        "assets/js/main.js lost 2027 _scDocFiles / data-autofit-h check-in helpers!"
    )
    base_js = h.read_text_required(
        h.repo_root / "assets" / "js" / "dist" / "base.min.js",
        "assets/js/dist/base.min.js",
    )
    assert "data-autofit-h" in base_js and "data-ci-cam-modal" in base_js, (
        "assets/js/dist/base.min.js lost compiled 2027 check-in logic!"
    )
