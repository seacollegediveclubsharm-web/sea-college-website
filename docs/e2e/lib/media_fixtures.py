"""Synthetic Pillow image & security polyglot fixture generator for F6 Media Uploader E2E tests."""
from __future__ import annotations

import io
from pathlib import Path
from PIL import Image, ImageDraw


def create_valid_landscape_jpeg(dest: Path, width: int = 1200, height: int = 800) -> Path:
    img = Image.new("RGB", (width, height), (8, 65, 119))
    draw = ImageDraw.Draw(img)
    for y in range(0, height, 20):
        shade = min(255, 40 + (y * 180) // max(1, height))
        draw.rectangle([0, y, width, min(height, y + 20)], fill=(12, shade // 2, shade))
    draw.ellipse([width // 4, height // 4, (3 * width) // 4, (3 * height) // 4], fill=(242, 140, 40))
    img.save(dest, format="JPEG", quality=88)
    return dest


def create_exif_rotated_jpeg(dest: Path, raw_width: int = 800, raw_height: int = 600, orientation: int = 6) -> Path:
    """Create an 800x600 raw JPEG tagged with EXIF Orientation=6 (90° CW -> 600x800 portrait)."""
    img = Image.new("RGB", (raw_width, raw_height), (14, 98, 168))
    draw = ImageDraw.Draw(img)
    draw.rectangle([0, 0, raw_width, raw_height // 3], fill=(235, 94, 40))
    draw.rectangle([0, (2 * raw_height) // 3, raw_width, raw_height], fill=(16, 185, 129))
    exif = img.getexif()
    exif[0x0112] = orientation
    img.save(dest, format="JPEG", quality=88, exif=exif.tobytes())
    return dest


def create_transparent_rgba_png(dest: Path, width: int = 960, height: int = 640) -> Path:
    img = Image.new("RGBA", (width, height), (0, 0, 0, 0))
    draw = ImageDraw.Draw(img)
    draw.rounded_rectangle([60, 60, width - 60, height - 60], radius=48, fill=(2, 132, 199, 220))
    draw.ellipse([260, 160, width - 260, height - 160], fill=(250, 204, 21, 255))
    img.save(dest, format="PNG")
    return dest


def create_valid_webp(dest: Path, width: int = 1000, height: int = 750) -> Path:
    img = Image.new("RGB", (width, height), (15, 118, 110))
    draw = ImageDraw.Draw(img)
    draw.polygon([(80, height - 80), (width // 2, 90), (width - 80, height - 80)], fill=(56, 189, 248))
    img.save(dest, format="WEBP", quality=85)
    return dest


def create_jpeg_with_php_com_polyglot(width: int = 120, height: int = 120) -> bytes:
    """Generate a valid JPEG with a JPEG COM (0xFFFE) segment containing PHP source text."""
    buf = io.BytesIO()
    img = Image.new("RGB", (width, height), (30, 64, 175))
    img.save(buf, format="JPEG", quality=82)
    raw = buf.getvalue()
    assert raw.startswith(b"\xff\xd8")
    payload = b"<?php echo 'E2E_POLYGLOT_EXEC'; ?>"
    seg_len = len(payload) + 2
    com_segment = b"\xff\xfe" + seg_len.to_bytes(2, "big") + payload
    return raw[:2] + com_segment + raw[2:]
