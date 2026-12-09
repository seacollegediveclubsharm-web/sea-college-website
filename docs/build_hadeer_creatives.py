#!/usr/bin/env python3
"""
Hadeer Studio Creative Production Pipeline (Milestone M2 — F6, F7, F8)
Sea College Dive Club (https://seacollegediveclub.com — PADI 5 Star Dive Resort & CDWS)

Reproducibly builds all Milestone M2 creative assets from authentic Google Drive
`Media (Source)` (1ZO_hPjyxhq893YSM6hk_sPvFhnrUF0Um) and `Creatives`
(1lL3GctMcG7La2tIh7Ag7UlEDoHK603xW) media:
  - F6: 18 Smart Banner Artboards (top 1200x675, middle 1400x700, bottom 1400x560,
        side 800x1000) x 5 responsive files = 90 files in assets/images/creatives/
  - F6: 8 Standalone Studio Campaign Posters (1080x1350 4:5, incl. Sacred Arabic RTL
        Cairo + Mandarin/English CJK) x 5 responsive files = 40 files in assets/images/creatives/
  - F7: 18 Color-Mastered 2026 Item & Underwater Photo Sets (960x720 4:3, with
        mandatory 0.94*h bottom pre-crop on all Dec-2026 stills) x 5 responsive files
        = 90 files in assets/images/items/
  - F8: 7 Mastered Streaming H.264 yuv420p +faststart Stereo 48kHz AAC MP4 Reels &
        Showreels (5 x 9:16 1080x1920 + 2 x 16:9 1920x1080) in assets/videos/reels/
        + 7 x 5 companion poster files = 35 files in assets/images/creatives/
"""
import sys

sys.dont_write_bytecode = True

import argparse
import base64
import html
import io
import os
import shutil
import struct
import subprocess
import tempfile
from pathlib import Path
from typing import Any, Dict, List, Optional, Tuple

from PIL import Image, ImageEnhance, ImageFilter, ImageOps, ImageStat

os.environ.setdefault("PYTHONDONTWRITEBYTECODE", "1")
os.environ.setdefault("PLAYWRIGHT_BROWSERS_PATH", "/opt/ms-playwright")

REPO_ROOT_DEFAULT = Path(__file__).resolve().parent.parent

GOOGLE_FONTS_HEAD = """
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@600;700;800;900&family=Inter:wght@500;600;700;800;900&display=swap" rel="stylesheet">
"""

# ---------------------------------------------------------------------------
# 1. Source Media Inventory (Google Drive File IDs)
# ---------------------------------------------------------------------------

DEC_2026_PHOTO_IDS = {
    "1ftzfuF2OVZ6ayCA18-BAOHK81k_fgsm1",
    "1FB7yDBSvIqYCAeJAp7lPnMryLW5Iplup",
    "1o8U7lVqdzczDzGdaA58CJQOsWn3oMguu",
    "10b7t0lQ19phJEX68G_CyvafdmNRuTpGl",
    "1QHvkHIMm2DAT5SIFeCadFGy_3B0l4KXz",
    "1rFcLmM1F03mVqAe6FzflNBJ-cdT1FYEO",
    "1kFH8sCFfEPQRdglZRz3o3kZK46bmfvYH",
    "1vAOC1YkO-6EGCPiakaoq-WrFvjKsSWrt",
    "1Nrf1rJ9h16px_tHpoAnrnnRI9W1YJkLa",
    "1ZTSULYG_k01P5CJxio8d_c5c-VTUnMZA",
    "1mEKkpjdxXPsR-CNfJnVJTRy5lFwb0bFI",
    "1BYj_5tHQsIitTi5JPXli8ADSzo_sZz7M",
    "1wH14QYlzBPuuyrITZ4NsUubMbQwrKe1l",
    "1mmPCwOSUrFwY-mFCid83MHa7zIYfXKJt",
}

UNDERWATER_PHOTO_IDS = DEC_2026_PHOTO_IDS | {
    "14--49XbHYEfENHgGusonqgb2QISovjyx",
}

ALL_PHOTO_IDS = sorted(
    DEC_2026_PHOTO_IDS
    | {
        "1LHso_vISJiz0TNGSaax8ndWbe532sVYl",
        "1KQpBgMwMgkGshx390QMDIisQ9sd12C9l",
        "1qIMspbvD5FBEEmQlkQwKsGYjZ4h1wdjE",
        "1HlwQ-78Iv8gwe4fN46NEQnCJv000yIuO",
        "1Geu4jrqMbI7x1K9_ui_bxs6x-DpOvyRM",
        "1arG60EM4VmqCzZTkUT44rJ1QVwqPklq9",
        "14f-nICxDlf_XnzGFqAswFY6w_7RKn_4M",
        "1DaG4W-jY55nNej1M1BNIz3qprlVEOsxM",
        "1dqG5_WNlVA-kEloclGEGSRCN4ge6MExZ",
        "1r3LrmoDNmd2R1YX5Ag_0u4V4rCwTe2Bp",
        "1CfZVB_tGqJLj-QJ7d_bubHdgUmPDWZBc",
        "1PSFh5EoJ067u0gxORK4S058UYlJrM6ne",
        "1FJDftipj0zIE2_BTf0SMV7c61no2fq-r",
        "1YXEZKj0K1-fefbfl-Fez5ve1eBDa_1lH",
        "1ZYox4nAfIIzgwfjhPV26S9stGC4Fdtbh",
        "1vMTf4FX9lPF8knOwQxWBuIkgQ8RB9Drw",
        "1pZiZsoca7pPQnGHZvZ86mE3VUz5SzbyS",
        "1qV-vzcb159RbyPEGeiOiG6jd9riLCBNq",
        "14--49XbHYEfENHgGusonqgb2QISovjyx",
        "1iq8BmqG56I4X524CbX7ELNY47Mns1dTK",
    }
)

VIDEO_SOURCES = {
    "CR_V1.mp4": "13yt0JNt1p_NrfTU6vzkceu2ULuznKxlP",
    "CR_V2.mp4": "19scWgjxzVl57QBpyIdOLRzYo3jOpjY9Y",
    "CR_V3.mp4": "11QHSr_Xe_ekeJu_zOLfiMHhfyPNBrJXK",
    "CR_V4.mp4": "15V9YEYOmRCDyrFKqbEBIA6vxymwpQ6VY",
    "V2.mov": "1SrgAv5-E4Qlb7OScxR6PmEl-cfn5VVzo",
    "V6.mp4": "1_T7JZ6WdgdnJL8X2yIb9lju7tbK2kXYg",
    "V7.mp4": "1bTgZOacXh5cQAIvcs48ATK_M2TV79JF5",
    "V8.mp4": "1FYk_dYxBTqkcvx44_V6XuJcwgPpfZGW3",
    "V1.mp4": "1D0l2iCezP-nQ2E3xGAYqxHMGXpinqneX",
}

# ---------------------------------------------------------------------------
# 2. Asset Specifications (F6 Banners, F6 Posters, F7 Item Photos, F8 Reels)
# ---------------------------------------------------------------------------

ITEM_PHOTOS_SPEC: List[Dict[str, Any]] = [
    {
        "code": "I01",
        "filename": "sea-college-dive-club-sharm-el-sheikh-2026-spotted-eagle-ray-tiran-blue.jpg",
        "drive_id": "1BYj_5tHQsIitTi5JPXli8ADSzo_sZz7M",
        "centering": (0.45, 0.50),
    },
    {
        "code": "I02",
        "filename": "sea-college-dive-club-sharm-el-sheikh-2026-barracuda-vortex-shark-reef.jpg",
        "drive_id": "1kFH8sCFfEPQRdglZRz3o3kZK46bmfvYH",
        "centering": (0.50, 0.45),
    },
    {
        "code": "I03",
        "filename": "sea-college-dive-club-sharm-el-sheikh-2026-sunbeam-glassfish-reef-cavern.jpg",
        "drive_id": "1QHvkHIMm2DAT5SIFeCadFGy_3B0l4KXz",
        "centering": (0.50, 0.45),
    },
    {
        "code": "I04",
        "filename": "sea-college-dive-club-sharm-el-sheikh-2026-red-soft-coral-anthias-wall.jpg",
        "drive_id": "1ftzfuF2OVZ6ayCA18-BAOHK81k_fgsm1",
        "centering": (0.50, 0.50),
    },
    {
        "code": "I05",
        "filename": "sea-college-dive-club-sharm-el-sheikh-2026-red-sea-clownfish-anemone.jpg",
        "drive_id": "1wH14QYlzBPuuyrITZ4NsUubMbQwrKe1l",
        "centering": (0.50, 0.50),
    },
    {
        "code": "I06",
        "filename": "sea-college-dive-club-sharm-el-sheikh-2026-neutral-buoyancy-trim-diver-reef.jpg",
        "drive_id": "10b7t0lQ19phJEX68G_CyvafdmNRuTpGl",
        "centering": (0.50, 0.50),
    },
    {
        "code": "I07",
        "filename": "sea-college-dive-club-sharm-el-sheikh-2026-small-group-3-divers-boat-platform.jpg",
        "drive_id": "1ZYox4nAfIIzgwfjhPV26S9stGC4Fdtbh",
        "centering": (0.50, 0.42),
    },
    {
        "code": "I08",
        "filename": "sea-college-dive-club-sharm-el-sheikh-2026-tiran-follow-me-padi-instructor.jpg",
        "drive_id": "1r3LrmoDNmd2R1YX5Ag_0u4V4rCwTe2Bp",
        "centering": (0.50, 0.35),
    },
    {
        "code": "I09",
        "filename": "sea-college-dive-club-sharm-el-sheikh-2026-padi-graduates-diplomas-beachfront.jpg",
        "drive_id": "1LHso_vISJiz0TNGSaax8ndWbe532sVYl",
        "centering": (0.50, 0.40),
    },
    {
        "code": "I10",
        "filename": "sea-college-dive-club-sharm-el-sheikh-2026-padi-advanced-graduates-center-crest.jpg",
        "drive_id": "1iq8BmqG56I4X524CbX7ELNY47Mns1dTK",
        "centering": (0.50, 0.35),
    },
    {
        "code": "I11",
        "filename": "sea-college-dive-club-sharm-el-sheikh-2026-oceano-luxury-yacht-cruising.jpg",
        "drive_id": "1KQpBgMwMgkGshx390QMDIisQ9sd12C9l",
        "centering": (0.50, 0.50),
    },
    {
        "code": "I12",
        "filename": "sea-college-dive-club-sharm-el-sheikh-2026-oceano-yacht-teak-lounge-deck.jpg",
        "drive_id": "1DaG4W-jY55nNej1M1BNIz3qprlVEOsxM",
        "centering": (0.50, 0.50),
    },
    {
        "code": "I13",
        "filename": "sea-college-dive-club-sharm-el-sheikh-2026-al-montazah-beachfront-dive-center.jpg",
        "drive_id": "1qIMspbvD5FBEEmQlkQwKsGYjZ4h1wdjE",
        "centering": (0.50, 0.50),
    },
    {
        "code": "I14",
        "filename": "sea-college-dive-club-sharm-el-sheikh-2026-yolanda-wreck-coral-cargo-reef.jpg",
        "drive_id": "1mEKkpjdxXPsR-CNfJnVJTRy5lFwb0bFI",
        "centering": (0.50, 0.50),
    },
    {
        "code": "I15",
        "filename": "sea-college-dive-club-sharm-el-sheikh-2026-giant-gorgonian-fan-deep-wall.jpg",
        "drive_id": "1mmPCwOSUrFwY-mFCid83MHa7zIYfXKJt",
        "centering": (0.50, 0.50),
    },
    {
        "code": "I16",
        "filename": "sea-college-dive-club-sharm-el-sheikh-2026-golden-butterflyfish-shallow-reef.jpg",
        "drive_id": "1ZTSULYG_k01P5CJxio8d_c5c-VTUnMZA",
        "centering": (0.50, 0.50),
    },
    {
        "code": "I17",
        "filename": "sea-college-dive-club-sharm-el-sheikh-2026-tiran-private-rib-speedboat-lagoon.jpg",
        "drive_id": "1arG60EM4VmqCzZTkUT44rJ1QVwqPklq9",
        "centering": (0.50, 0.52),
    },
    {
        "code": "I18",
        "filename": "sea-college-dive-club-sharm-el-sheikh-2026-ss-thistlegorm-wwii-wreck-cargo-hold.jpg",
        "drive_id": "14--49XbHYEfENHgGusonqgb2QISovjyx",
        "centering": (0.50, 0.50),
    },
]

BANNERS_SPEC: List[Dict[str, Any]] = [
    # TOP (1200x675)
    {
        "placement": "top",
        "theme": "bundles",
        "filename": "sea-college-dive-club-sharm-el-sheikh-banner-top-padi-bundles-1200x675.jpg",
        "size": (1200, 675),
        "drive_id": "1LHso_vISJiz0TNGSaax8ndWbe532sVYl",
        "centering": (0.50, 0.38),
        "padi_chip": "PADI 5★",
        "pill_bg": "#E05A36",
        "pill_accent": "#F6F4EF",
        "pill_main": "€500–€750",
        "pill_sub": "-€120",
    },
    {
        "placement": "top",
        "theme": "dives",
        "filename": "sea-college-dive-club-sharm-el-sheikh-banner-top-certified-dives-1200x675.jpg",
        "size": (1200, 675),
        "drive_id": "1ftzfuF2OVZ6ayCA18-BAOHK81k_fgsm1",
        "centering": (0.50, 0.50),
        "padi_chip": "PADI 5★",
        "pill_bg": "#0A84A8",
        "pill_accent": "#F28C28",
        "pill_main": "€35",
        "pill_sub": "≤ 4:1",
    },
    {
        "placement": "top",
        "theme": "intro",
        "filename": "sea-college-dive-club-sharm-el-sheikh-banner-top-beginner-intro-1200x675.jpg",
        "size": (1200, 675),
        "drive_id": "1FB7yDBSvIqYCAeJAp7lPnMryLW5Iplup",
        "centering": (0.50, 0.50),
        "padi_chip": "PADI 5★",
        "pill_bg": "#E05A36",
        "pill_accent": "#F6F4EF",
        "pill_main": "€30",
        "pill_sub": "€100",
    },
    {
        "placement": "top",
        "theme": "boats",
        "filename": "sea-college-dive-club-sharm-el-sheikh-banner-top-private-boats-1200x675.jpg",
        "size": (1200, 675),
        "drive_id": "1KQpBgMwMgkGshx390QMDIisQ9sd12C9l",
        "centering": (0.50, 0.52),
        "padi_chip": "PADI 5★",
        "pill_bg": "#E05A36",
        "pill_accent": "#F6F4EF",
        "pill_main": "€75 · €150",
        "pill_sub": "€550",
    },
    {
        "placement": "top",
        "theme": "brand",
        "filename": "sea-college-dive-club-sharm-el-sheikh-banner-top-direct-brand-1200x675.jpg",
        "size": (1200, 675),
        "drive_id": "1qIMspbvD5FBEEmQlkQwKsGYjZ4h1wdjE",
        "centering": (0.50, 0.48),
        "padi_chip": "PADI 5★ · CDWS",
        "pill_bg": "#15803D",
        "pill_accent": "#F6F4EF",
        "pill_main": "€0",
        "pill_sub": "+20 111 456 7886",
    },
    # MIDDLE (1400x700)
    {
        "placement": "middle",
        "theme": "couples_same_yacht",
        "filename": "sea-college-dive-club-sharm-el-sheikh-banner-middle-couples-same-yacht-1400x700.jpg",
        "size": (1400, 700),
        "drive_id": "1HlwQ-78Iv8gwe4fN46NEQnCJv000yIuO",
        "inset_drive_id": "1Geu4jrqMbI7x1K9_ui_bxs6x-DpOvyRM",
        "centering": (0.50, 0.50),
        "padi_chip": "PADI 5★",
        "pill_bg": "#E05A36",
        "pill_accent": "#F6F4EF",
        "pill_main": "€100 + €45",
        "pill_sub": "= €145",
    },
    {
        "placement": "middle",
        "theme": "small_group_4to1",
        "filename": "sea-college-dive-club-sharm-el-sheikh-banner-middle-small-group-4to1-1400x700.jpg",
        "size": (1400, 700),
        "drive_id": "1o8U7lVqdzczDzGdaA58CJQOsWn3oMguu",
        "centering": (0.50, 0.46),
        "padi_chip": "PADI 5★",
        "pill_bg": "#0A84A8",
        "pill_accent": "#F28C28",
        "pill_main": "≤ 4 : 1",
        "pill_sub": "€35",
    },
    {
        "placement": "middle",
        "theme": "zero_to_30m_mega",
        "filename": "sea-college-dive-club-sharm-el-sheikh-banner-middle-zero-to-30m-mega-1400x700.jpg",
        "size": (1400, 700),
        "drive_id": "10b7t0lQ19phJEX68G_CyvafdmNRuTpGl",
        "centering": (0.50, 0.48),
        "padi_chip": "PADI 5★",
        "pill_bg": "#E05A36",
        "pill_accent": "#F6F4EF",
        "pill_main": "0 → 30m",
        "pill_sub": "€600 (-€90)",
    },
    {
        "placement": "middle",
        "theme": "zero_deposit_multilang",
        "filename": "sea-college-dive-club-sharm-el-sheikh-banner-middle-zero-deposit-8lang-1400x700.jpg",
        "size": (1400, 700),
        "drive_id": "1QHvkHIMm2DAT5SIFeCadFGy_3B0l4KXz",
        "centering": (0.50, 0.44),
        "padi_chip": "PADI 5★",
        "pill_bg": "#0A84A8",
        "pill_accent": "#F6F4EF",
        "pill_main": "€0",
        "pill_sub": "EN · RU · IT · PL · DE · FR · AR · 中文",
    },
    {
        "placement": "middle",
        "theme": "tiran_15min_speedboat",
        "filename": "sea-college-dive-club-sharm-el-sheikh-banner-middle-tiran-15min-speedboat-1400x700.jpg",
        "size": (1400, 700),
        "drive_id": "1arG60EM4VmqCzZTkUT44rJ1QVwqPklq9",
        "centering": (0.50, 0.52),
        "padi_chip": "PADI 5★",
        "pill_bg": "#E05A36",
        "pill_accent": "#F6F4EF",
        "pill_main": "15'",
        "pill_sub": "€75 / €150",
    },
    # BOTTOM (1400x560)
    {
        "placement": "bottom",
        "theme": "all_inclusive_promise",
        "filename": "sea-college-dive-club-sharm-el-sheikh-banner-bottom-transparent-eur-promise-1400x560.jpg",
        "size": (1400, 560),
        "drive_id": "1rFcLmM1F03mVqAe6FzflNBJ-cdT1FYEO",
        "centering": (0.50, 0.50),
        "padi_chip": "PADI 5★ · CDWS",
        "pill_bg": "#E05A36",
        "pill_accent": "#F6F4EF",
        "pill_main": "€0%",
        "pill_sub": "+€10 · +€5",
    },
    {
        "placement": "bottom",
        "theme": "express_checkin_skip_checkdive",
        "filename": "sea-college-dive-club-sharm-el-sheikh-banner-bottom-express-checkin-1400x560.jpg",
        "size": (1400, 560),
        "drive_id": "14f-nICxDlf_XnzGFqAswFY6w_7RKn_4M",
        "centering": (0.50, 0.50),
        "padi_chip": "PADI 5★",
        "pill_bg": "#0A84A8",
        "pill_accent": "#F28C28",
        "pill_main": "60s ✓",
        "pill_sub": "<6M → €0",
    },
    {
        "placement": "bottom",
        "theme": "vip_private_yacht_charter",
        "filename": "sea-college-dive-club-sharm-el-sheikh-banner-bottom-vip-private-yacht-1400x560.jpg",
        "size": (1400, 560),
        "drive_id": "1DaG4W-jY55nNej1M1BNIz3qprlVEOsxM",
        "centering": (0.50, 0.50),
        "padi_chip": "PADI 5★",
        "pill_bg": "#E05A36",
        "pill_accent": "#F6F4EF",
        "pill_main": "VIP 1–20",
        "pill_sub": "€550–€1,100",
    },
    # SIDE (800x1000)
    {
        "placement": "side",
        "theme": "dives",
        "filename": "sea-college-dive-club-sharm-el-sheikh-banner-side-certified-dives-800x1000.jpg",
        "size": (800, 1000),
        "drive_id": "1kFH8sCFfEPQRdglZRz3o3kZK46bmfvYH",
        "centering": (0.50, 0.45),
        "padi_chip": "PADI 5★",
        "pill_bg": "#E05A36",
        "pill_accent": "#F6F4EF",
        "pill_main": "€35",
        "pill_sub": "≤ 4:1",
    },
    {
        "placement": "side",
        "theme": "intro",
        "filename": "sea-college-dive-club-sharm-el-sheikh-banner-side-beginner-intro-800x1000.jpg",
        "size": (800, 1000),
        "drive_id": "1vAOC1YkO-6EGCPiakaoq-WrFvjKsSWrt",
        "centering": (0.50, 0.46),
        "padi_chip": "PADI 5★",
        "pill_bg": "#E05A36",
        "pill_accent": "#F6F4EF",
        "pill_main": "€30",
        "pill_sub": "1 : 1",
    },
    {
        "placement": "side",
        "theme": "boats",
        "filename": "sea-college-dive-club-sharm-el-sheikh-banner-side-private-boats-800x1000.jpg",
        "size": (800, 1000),
        "drive_id": "1dqG5_WNlVA-kEloclGEGSRCN4ge6MExZ",
        "centering": (0.50, 0.50),
        "padi_chip": "PADI 5★",
        "pill_bg": "#E05A36",
        "pill_accent": "#F6F4EF",
        "pill_main": "€75 · €150",
        "pill_sub": "€550",
    },
    {
        "placement": "side",
        "theme": "brand",
        "filename": "sea-college-dive-club-sharm-el-sheikh-banner-side-direct-brand-800x1000.jpg",
        "size": (800, 1000),
        "drive_id": "1r3LrmoDNmd2R1YX5Ag_0u4V4rCwTe2Bp",
        "centering": (0.50, 0.35),
        "padi_chip": "PADI 5★ · CDWS",
        "pill_bg": "#15803D",
        "pill_accent": "#F6F4EF",
        "pill_main": "€0",
        "pill_sub": "8 LANG",
    },
    {
        "placement": "side",
        "theme": "bundles",
        "filename": "sea-college-dive-club-sharm-el-sheikh-banner-side-padi-bundles-800x1000.jpg",
        "size": (800, 1000),
        "drive_id": "1CfZVB_tGqJLj-QJ7d_bubHdgUmPDWZBc",
        "centering": (0.50, 0.38),
        "padi_chip": "PADI 5★",
        "pill_bg": "#E05A36",
        "pill_accent": "#F6F4EF",
        "pill_main": "€600",
        "pill_sub": "-€90",
    },
]

POSTERS_SPEC: List[Dict[str, Any]] = [
    {
        "id": "poster-gcc-vip-yacht-speedboat-ar",
        "filename": "sea-college-dive-club-sharm-el-sheikh-poster-vip-private-yacht-tiran-speedboat-arabic-4x5.jpg",
        "drive_id": "1PSFh5EoJ067u0gxORK4S058UYlJrM6ne",
        "inset_drive_id": "1FJDftipj0zIE2_BTf0SMV7c61no2fq-r",
        "centering": (0.50, 0.50),
        "rtl": True,
        "lang": "ar",
        "eyebrow_html": "خصوصية تامة للعائلات والأزواج · المنتزه شرم الشيخ",
        "headline_html": 'يخت خاص ليوم كامل أو سبيد بوت جزيرة تيران مع مدربي الـ<bdi dir="ltr" style="margin-inline-start:3px">PADI</bdi>',
        "price_badge_html": 'سبيد بوت تيران ساعتان: <bdi dir="ltr">€150</bdi> · يخت خاص ليوم كامل: <bdi dir="ltr">€550</bdi>',
        "perks_html": [
            'انطلاق مباشر من شاطئ المنتزه إلى بحيرات تيران في <bdi dir="ltr">15–25</bdi> دقيقة فقط',
            'تقييم رسمي <bdi dir="ltr">4.9★ · 3,270+</bdi> · منتجع الـ<bdi dir="ltr" style="margin-inline-start:3px">PADI</bdi> خمس نجوم وعضو <bdi dir="ltr">CDWS</bdi>',
            'حجز أونلاين فوري بدون عربون (<bdi dir="ltr">€0</bdi>) وتوصيل مجاني من جميع فنادق شرم الشيخ',
        ],
        "cta_html": 'احجز رحلتك الخاصة الآن · <bdi dir="ltr">seacollegediveclub.com</bdi> · <bdi dir="ltr">+20 111 456 7886</bdi>',
    },
    {
        "id": "poster-mandarin-intl-padi-owd-400eur",
        "filename": "sea-college-dive-club-sharm-el-sheikh-poster-padi-open-water-course-400eur-multilingual-4x5.jpg",
        "drive_id": "1Nrf1rJ9h16px_tHpoAnrnnRI9W1YJkLa",
        "inset_drive_id": "1YXEZKj0K1-fefbfl-Fez5ve1eBDa_1lH",
        "centering": (0.50, 0.50),
        "rtl": False,
        "lang": "zh",
        "cjk": True,
        "eyebrow_html": "红海沙姆沙伊赫 · PADI 五星潜水度假村 · PADI 5★ RESORT",
        "headline_html": "PADI 开放水域潜水员课程<br><span style='font-size:29px;font-weight:700;color:#7FD4F5;'>Open Water Diver (OWD · 18m License)</span>",
        "price_badge_html": "€400 · 零定金直订 (€0 Upfront Online Deposit)",
        "perks_html": [
            "3.5 Days · Private &lt;2m Training Pool + 4 Red Sea Dives · 全套潜水装备免费包含",
            "中文 PADI 线上教材支持 · Strict Max 4 Students / Divers Per PADI Instructor",
            "Free Sharm Hotel Transfers · Transparent +€85 PADI Manual/PIC (+€10 Boat / +€5 Park)",
        ],
        "cta_html": "立即零定金预订 Book Direct (€0 Deposit) → seacollegediveclub.com",
    },
    {
        "id": "poster-couples-same-yacht-145eur",
        "filename": "sea-college-dive-club-sharm-el-sheikh-poster-couples-same-yacht-oceano-145eur-4x5.jpg",
        "drive_id": "1Geu4jrqMbI7x1K9_ui_bxs6x-DpOvyRM",
        "centering": (0.50, 0.35),
        "rtl": False,
        "lang": "en",
        "eyebrow_html": "MIXED-EXPERIENCE COUPLES · LUXURY YACHT M/Y OCEANO",
        "headline_html": "Stay Together All Day on the Same Luxury Red Sea Yacht",
        "price_badge_html": "Diver €100 + Partner Intro +€45 = €145 Couple Total",
        "perks_html": [
            "Certified Diver enjoys 2 guided boat dives (Max 4:1 ratio, tanks, weights, boat &amp; park included)",
            "Non-diver partner joins the exact same yacht with a 1-on-1 PADI Intro Dive &amp; snorkel gear",
            "Freshly cooked Egyptian BBQ buffet lunch, soft drinks &amp; free Sharm hotel pickup included",
        ],
        "cta_html": "Reserve Couple Yacht Day (€0 Deposit) → seacollegediveclub.com",
    },
    {
        "id": "poster-max-4to1-certified-35eur",
        "filename": "sea-college-dive-club-sharm-el-sheikh-poster-max-4to1-certified-dive-packages-35eur-4x5.jpg",
        "drive_id": "1ZYox4nAfIIzgwfjhPV26S9stGC4Fdtbh",
        "centering": (0.50, 0.40),
        "rtl": False,
        "lang": "en",
        "eyebrow_html": "STRICT SMALL-GROUP GUARANTEE · RAS MOHAMMED &amp; TIRAN",
        "headline_html": "Max 4 Divers Per PADI Guide — Never 12-Diver Crowds",
        "price_badge_html": "€35 / Dive · 6-Dive Pack €210 · 10-Dive Pack €350",
        "perks_html": [
            "15–25 min boat run from Al Montazah to Tiran Island reefs (skip 75-min southern queues)",
            "Includes 12L tanks, weights, PADI guide &amp; hotel transfers (11th+ dive drops to €30/dive)",
            "Transparent daily boat (+€10 w/ buffet lunch) &amp; park (+€5) · Logged &lt;6m skips €25 check dive",
        ],
        "cta_html": "Calculate Exact Dive Pack (€0 Deposit) → seacollegediveclub.com",
    },
    {
        "id": "poster-zero-to-30m-mega-bundle-600eur",
        "filename": "sea-college-dive-club-sharm-el-sheikh-poster-padi-mega-bundle-zero-to-30m-600eur-4x5.jpg",
        "drive_id": "1vMTf4FX9lPF8knOwQxWBuIkgQ8RB9Drw",
        "centering": (0.50, 0.34),
        "rtl": False,
        "lang": "en",
        "eyebrow_html": "6-DAY RED SEA CERTIFICATION TRACK · BUILT-IN SAVE €90",
        "headline_html": "Zero Experience to 30m PADI Advanced Open Water Diver",
        "price_badge_html": "MEGA Bundle (OWD + AOWD) · €600 (Save €90)",
        "perks_html": [
            "Earn two lifelong PADI certifications in 6 sunny Red Sea days (18m OWD + 30m AOWD)",
            "Full Scubapro/Mares scuba gear rental, hyperbaric dive insurance &amp; sales tax INCLUDED",
            "€0 upfront online deposit · Free hotel transfers (+€85/course PADI eLearning/PIC fee)",
        ],
        "cta_html": "Start Zero-to-30m Track (€0 Deposit) → seacollegediveclub.com",
    },
    {
        "id": "poster-beginner-pool-house-reef-30eur",
        "filename": "sea-college-dive-club-sharm-el-sheikh-poster-beginner-house-reef-30eur-boat-100eur-4x5.jpg",
        "drive_id": "1pZiZsoca7pPQnGHZvZ86mE3VUz5SzbyS",
        "centering": (0.50, 0.38),
        "rtl": False,
        "lang": "en",
        "eyebrow_html": "FIRST TIME BREATHING UNDERWATER? · AL MONTAZAH RESORT",
        "headline_html": "Start in Our &lt;2m Pool &amp; Calm Sandy House Reef",
        "price_badge_html": "House Reef Try Dive €30 · Full-Day 2-Dive Yacht DSD €100",
        "perks_html": [
            "No swimming certificate or prior experience required — patient 1-on-1 PADI 5★ instructor",
            "2h Quick House Reef Intro (€30): calm sandy entry, full scuba gear &amp; €0 marine park fee",
            "8h All-Inclusive Yacht 2-Dive DSD (€100): buffet lunch, drinks, park fee, gear &amp; pickup",
        ],
        "cta_html": "Book Your First Dive (€0 Deposit) → seacollegediveclub.com",
    },
    {
        "id": "poster-ras-mohammed-white-island-family-55eur",
        "filename": "sea-college-dive-club-sharm-el-sheikh-poster-white-island-ras-mohammed-family-55eur-4x5.jpg",
        "drive_id": "1qV-vzcb159RbyPEGeiOiG6jd9riLCBNq",
        "inset_drive_id": "1ZTSULYG_k01P5CJxio8d_c5c-VTUnMZA",
        "centering": (0.50, 0.38),
        "rtl": False,
        "lang": "en",
        "eyebrow_html": "100% ALL-INCLUSIVE FAMILY YACHT CRUISE · FULL DAY",
        "headline_html": "White Island Turquoise Sandbar &amp; Ras Mohammed Park",
        "price_badge_html": "Adult €55 · Child (5–12) €30 · 100% All-Inclusive",
        "perks_html": [
            "Guided snorkeling stops over Ras Mohammed coral gardens &amp; the famous White Island sandbar",
            "Mask, snorkel, buoyancy vest, freshly cooked onboard buffet lunch &amp; soft drinks included",
            "€5 National Park fee &amp; free air-conditioned Sharm resort transfers included — zero extras",
        ],
        "cta_html": "Reserve Family Yacht Seats (€0 Deposit) → seacollegediveclub.com",
    },
    {
        "id": "poster-ss-thistlegorm-wwii-wreck-150eur",
        "filename": "sea-college-dive-club-sharm-el-sheikh-poster-ss-thistlegorm-wwii-wreck-150eur-4x5.jpg",
        "drive_id": "14--49XbHYEfENHgGusonqgb2QISovjyx",
        "inset_drive_id": "1mEKkpjdxXPsR-CNfJnVJTRy5lFwb0bFI",
        "centering": (0.50, 0.48),
        "rtl": False,
        "lang": "en",
        "eyebrow_html": "WORLD'S #1 WWII SHIPWRECK EXPEDITION · SHA'AB ALI (16–30M)",
        "headline_html": "SS Thistlegorm Guided 2-Dive WWII Wreck Expedition",
        "price_badge_html": "€150 · 2 Guided Wreck Dives · Max 4:1 PADI Ratio",
        "perks_html": [
            "Explore the 128m 1941 British armed merchant ship: exterior structure &amp; historic cargo holds",
            "See intact BSA motorcycles, Bedford trucks, aircraft wings, locomotives &amp; swarming anthias",
            "Requires AOWD (30m) + 20 logged dives + full $25 USD Egypt Entry Visa (book 72h ahead)",
        ],
        "cta_html": "Book SS Thistlegorm Wreck (€0 Deposit) → seacollegediveclub.com",
    },
]

REELS_BUILD_SPEC: List[Dict[str, Any]] = [
    {
        "id": "reel-beginner-boat-entry-bilingual",
        "mp4_name": "sea-college-dive-club-sharm-el-sheikh-beginner-boat-dive-entry-red-sea-reel.mp4",
        "poster_name": "sea-college-dive-club-sharm-el-sheikh-beginner-boat-dive-entry-red-sea-reel-poster.jpg",
        "size": (1080, 1920),
        "duration_sec": 29.50,
        "poster_ts": 18.50,
    },
    {
        "id": "reel-red-sea-coral-wall-max4to1",
        "mp4_name": "sea-college-dive-club-sharm-el-sheikh-red-sea-coral-wall-scuba-diving-reel.mp4",
        "poster_name": "sea-college-dive-club-sharm-el-sheikh-red-sea-coral-wall-scuba-diving-reel-poster.jpg",
        "size": (1080, 1920),
        "duration_sec": 26.01,
        "poster_ts": 11.00,
    },
    {
        "id": "reel-tiran-thomas-jackson-briefing",
        "mp4_name": "sea-college-dive-club-sharm-el-sheikh-tiran-dive-briefing-thomas-jackson-reef-shorts.mp4",
        "poster_name": "sea-college-dive-club-sharm-el-sheikh-tiran-dive-briefing-thomas-jackson-reef-shorts-poster.jpg",
        "size": (1080, 1920),
        "duration_sec": 54.21,
        "poster_ts": 4.50,
    },
    {
        "id": "reel-2026-tiran-lagoon-sunset-speedboat",
        "mp4_name": "sea-college-dive-club-sharm-el-sheikh-2026-tiran-lagoon-sunset-speedboat-reel.mp4",
        "poster_name": "sea-college-dive-club-sharm-el-sheikh-2026-tiran-lagoon-sunset-speedboat-reel-poster.jpg",
        "size": (1080, 1920),
        "duration_sec": 20.00,
        "poster_ts": 17.50,
    },
    {
        "id": "reel-2026-briefing-giant-stride-coral-wall",
        "mp4_name": "sea-college-dive-club-sharm-el-sheikh-2026-briefing-giant-stride-coral-wall-reel.mp4",
        "poster_name": "sea-college-dive-club-sharm-el-sheikh-2026-briefing-giant-stride-coral-wall-reel-poster.jpg",
        "size": (1080, 1920),
        "duration_sec": 21.00,
        "poster_ts": 2.50,
    },
    {
        "id": "video-red-sea-coral-reef-promo-16x9",
        "mp4_name": "sea-college-dive-club-sharm-el-sheikh-red-sea-underwater-coral-reef-promo-16x9.mp4",
        "poster_name": "sea-college-dive-club-sharm-el-sheikh-red-sea-underwater-coral-reef-promo-16x9-poster.jpg",
        "size": (1920, 1080),
        "duration_sec": 32.00,
        "poster_ts": 20.50,
    },
    {
        "id": "video-2026-red-sea-fleet-brand-showreel-16x9",
        "mp4_name": "sea-college-dive-club-sharm-el-sheikh-2026-red-sea-fleet-brand-showreel-16x9.mp4",
        "poster_name": "sea-college-dive-club-sharm-el-sheikh-2026-red-sea-fleet-brand-showreel-16x9-poster.jpg",
        "size": (1920, 1080),
        "duration_sec": 22.00,
        "poster_ts": 15.80,
    },
]


# ---------------------------------------------------------------------------
# 3. Source Resolution & Color-Mastering Helpers
# ---------------------------------------------------------------------------


def ensure_sources_downloaded(source_dir: Path) -> None:
    """Ensure all 34 source stills and 9 source videos exist in source_dir."""
    source_dir.mkdir(parents=True, exist_ok=True)
    for pid in ALL_PHOTO_IDS:
        dest = source_dir / f"{pid}.jpg"
        if not dest.is_file() or dest.stat().st_size == 0:
            print(f"[gdrive] Downloading photo {pid} -> {dest.name}")
            subprocess.run(
                ["gdrive", "readonly", "download", pid, "--out", str(dest)],
                check=True,
                stdout=subprocess.DEVNULL,
            )
        if not dest.is_file() or dest.stat().st_size == 0:
            raise RuntimeError(f"Failed to download non-empty photo {pid}")

    for vname, vid in VIDEO_SOURCES.items():
        dest = source_dir / vname
        alt = source_dir / f"{vid}.bin"
        if not dest.is_file() or dest.stat().st_size == 0:
            if alt.is_file() and alt.stat().st_size > 0:
                shutil.copy2(alt, dest)
            else:
                print(f"[gdrive] Downloading video {vid} -> {vname}")
                subprocess.run(
                    ["gdrive", "readonly", "download", vid, "--out", str(dest)],
                    check=True,
                    stdout=subprocess.DEVNULL,
                )
        if not dest.is_file() or dest.stat().st_size == 0:
            raise RuntimeError(f"Failed to download non-empty video {vname} ({vid})")


def master_2026_photo(
    src_path: Path,
    drive_id: str,
    target_wh: Tuple[int, int] = (960, 720),
    centering: Tuple[float, float] = (0.5, 0.45),
) -> Image.Image:
    """
    Deterministic Pillow color-mastering & Dec-2026 watermark trim recipe:
      1. EXIF transpose -> RGB
      2. Mandatory 0.94*h bottom crop on all Dec-2026 photos to strip "Shibuya" 100%
      3. Adaptive underwater red-channel lift when cyan/blue dominates red
      4. Smart LANCZOS cover fit + gentle UnsharpMask
    """
    is_dec2026 = drive_id in DEC_2026_PHOTO_IDS
    is_underwater = drive_id in UNDERWATER_PHOTO_IDS

    with Image.open(src_path) as raw:
        im = ImageOps.exif_transpose(raw).convert("RGB")
    w, h = im.size
    if is_dec2026:
        im = im.crop((0, 0, w, int(h * 0.94)))

    if is_underwater:
        r, g, b = im.split()
        r_mean, g_mean, b_mean = ImageStat.Stat(im).mean
        red_gain = min(1.22, max(1.04, 1.0 + max(0.0, (g_mean - r_mean) / 255.0) * 0.38))
        blue_trim = 0.96 if b_mean > 145 else 0.99
        r_offset = 4 if r_mean < 65 else 0
        r = r.point(lambda p: min(255, int(p * red_gain + r_offset)))
        b = b.point(lambda p: min(255, int(p * blue_trim)))
        im = Image.merge("RGB", (r, g, b))
        im = ImageEnhance.Color(im).enhance(1.12)
        im = ImageEnhance.Contrast(im).enhance(1.07)
    else:
        im = ImageEnhance.Color(im).enhance(1.05)
        im = ImageEnhance.Contrast(im).enhance(1.04)

    im = ImageOps.fit(im, target_wh, method=Image.Resampling.LANCZOS, centering=centering)
    im = im.filter(ImageFilter.UnsharpMask(radius=1.3, percent=112, threshold=3))
    return im


def export_5_tier_responsive_set(im: Image.Image, jpg_dest: Path) -> List[Path]:
    """
    Write <stem>.jpg + <stem>.webp + <stem>-640w.webp + <stem>-480w.webp + <stem>-320w.webp
    matching includes/bootstrap.php sc_picture() / sc_webp_srcset_for_stem().
    """
    jpg_dest.parent.mkdir(parents=True, exist_ok=True)
    rgb = im.convert("RGB")
    w, h = rgb.size
    stem = jpg_dest.with_suffix("")

    written: List[Path] = []
    rgb.save(jpg_dest, format="JPEG", quality=85, progressive=True, optimize=True)
    written.append(jpg_dest)

    webp_full = Path(f"{stem}.webp")
    rgb.save(webp_full, format="WEBP", quality=84, method=6)
    written.append(webp_full)

    for tier_w, q in ((640, 82), (480, 82), (320, 80)):
        tier_h = max(1, int(round(tier_w * h / float(w))))
        resized = rgb.resize((tier_w, tier_h), resample=Image.Resampling.LANCZOS)
        tier_path = Path(f"{stem}-{tier_w}w.webp")
        resized.save(tier_path, format="WEBP", quality=q, method=6)
        written.append(tier_path)

    return written


def pil_to_data_uri(im: Image.Image, fmt: str = "JPEG", quality: int = 92) -> str:
    buf = io.BytesIO()
    if fmt.upper() == "PNG":
        im.save(buf, format="PNG")
        mime = "image/png"
    else:
        im.convert("RGB").save(buf, format="JPEG", quality=quality)
        mime = "image/jpeg"
    b64 = base64.b64encode(buf.getvalue()).decode("ascii")
    return f"data:{mime};base64,{b64}"


def file_to_data_uri(path: Path, mime: str = "image/png") -> str:
    b64 = base64.b64encode(path.read_bytes()).decode("ascii")
    return f"data:{mime};base64,{b64}"


# ---------------------------------------------------------------------------
# 4. Playwright HTML Artboard Builders (Banners, Posters, Video Overlays)
# ---------------------------------------------------------------------------

STAR_SVG = (
    '<svg width="16" height="16" viewBox="0 0 24 24" fill="#F28C28" '
    'xmlns="http://www.w3.org/2000/svg" style="flex-shrink:0;">'
    '<path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/>'
    "</svg>"
)

CHECK_SVG = (
    '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" '
    'xmlns="http://www.w3.org/2000/svg" style="flex-shrink:0;margin-top:3px;">'
    '<circle cx="12" cy="12" r="11" fill="#0A84A8" fill-opacity="0.28" stroke="#7FD4F5" stroke-width="1.5"/>'
    '<path d="M7.5 12.5L10.5 15.5L16.5 9.5" stroke="#7FD4F5" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"/>'
    "</svg>"
)


def build_banner_html(
    spec: Dict[str, Any],
    bg_uri: str,
    logo_uri: str,
    inset_uri: Optional[str] = None,
) -> str:
    w, h = spec["size"]
    is_side = spec["placement"] == "side"
    pad = 26 if is_side else 32
    logo_px = 34 if is_side else 40
    brand_fs = 14 if is_side else 16
    chip_fs = 12 if is_side else 13
    pill_main_fs = 24 if is_side else 28
    pill_sub_fs = 16 if is_side else 19

    inset_html = ""
    if inset_uri:
        inset_html = f"""
        <div style="position:absolute;left:{pad + 6}px;bottom:{pad}px;width:146px;height:146px;
                    border-radius:999px;overflow:hidden;border:3px solid #F6F4EF;
                    box-shadow:0 12px 30px rgba(11,29,44,0.55);z-index:4;">
          <img src="{inset_uri}" style="width:100%;height:100%;object-fit:cover;object-position:50% 32%;">
        </div>
        """

    return f"""<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
{GOOGLE_FONTS_HEAD}
<style>
  * {{ box-sizing: border-box; margin: 0; padding: 0; }}
  html, body {{
    width: {w}px;
    height: {h}px;
    overflow: hidden;
    font-family: 'Inter', 'Noto Sans CJK SC', 'Noto Sans CJK JP', system-ui, sans-serif;
    background: #0B1D2C;
    -webkit-font-smoothing: antialiased;
  }}
  .stage {{
    position: relative;
    width: {w}px;
    height: {h}px;
    overflow: hidden;
  }}
  .photo {{
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    object-fit: cover;
  }}
  .scrim {{
    position: absolute;
    inset: 0;
    background:
      linear-gradient(135deg, rgba(11,29,44,0.62) 0%, rgba(11,29,44,0.10) 46%, rgba(10,132,168,0.26) 100%),
      linear-gradient(180deg, rgba(11,29,44,0.34) 0%, rgba(11,29,44,0.0) 32%, rgba(11,29,44,0.0) 68%, rgba(11,29,44,0.48) 100%);
  }}
  .frame {{
    position: absolute;
    inset: 14px;
    border-radius: 18px;
    border: 1.5px solid rgba(246, 244, 239, 0.24);
    pointer-events: none;
  }}
  .top-row {{
    position: absolute;
    top: {pad}px;
    left: {pad}px;
    right: {pad}px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    z-index: 4;
  }}
  .crest-pill {{
    display: inline-flex;
    align-items: center;
    gap: 10px;
    background: rgba(11, 29, 44, 0.88);
    border: 1.5px solid rgba(242, 140, 40, 0.62);
    border-radius: 999px;
    padding: 6px 14px 6px 7px;
    box-shadow: 0 8px 24px rgba(11, 29, 44, 0.42);
  }}
  .crest-pill img {{
    width: {logo_px}px;
    height: {logo_px}px;
    border-radius: 999px;
    background: #FFFFFF;
  }}
  .brand-txt {{
    color: #FFFFFF;
    font-weight: 800;
    font-size: {brand_fs}px;
    letter-spacing: 0.04em;
    white-space: nowrap;
  }}
  .padi-chip {{
    background: linear-gradient(135deg, #F28C28 0%, #E05A36 100%);
    color: #FFFFFF;
    font-weight: 800;
    font-size: {chip_fs}px;
    padding: 4px 10px;
    border-radius: 999px;
    letter-spacing: 0.03em;
    white-space: nowrap;
  }}
  .rating-pill {{
    display: inline-flex;
    align-items: center;
    gap: 7px;
    background: rgba(11, 29, 44, 0.86);
    border: 1.5px solid rgba(127, 212, 245, 0.48);
    border-radius: 999px;
    padding: 8px 15px;
    color: #F6F4EF;
    font-weight: 800;
    font-size: {brand_fs}px;
    box-shadow: 0 8px 24px rgba(11, 29, 44, 0.42);
    white-space: nowrap;
  }}
  .anchor-pill {{
    position: absolute;
    right: {pad}px;
    bottom: {pad}px;
    z-index: 4;
    display: inline-flex;
    align-items: center;
    gap: 12px;
    background: rgba(11, 29, 44, 0.90);
    border: 2px solid {spec['pill_bg']};
    border-radius: 999px;
    padding: 7px 18px 7px 8px;
    box-shadow: 0 12px 32px rgba(11, 29, 44, 0.52);
  }}
  .anchor-main {{
    background: {spec['pill_bg']};
    color: #FFFFFF;
    font-weight: 900;
    font-size: {pill_main_fs}px;
    line-height: 1;
    padding: 10px 18px;
    border-radius: 999px;
    white-space: nowrap;
  }}
  .anchor-sub {{
    color: {spec['pill_accent']};
    font-weight: 800;
    font-size: {pill_sub_fs}px;
    line-height: 1.1;
    padding-right: 4px;
    white-space: nowrap;
  }}
</style>
</head>
<body>
  <div class="stage">
    <img class="photo" src="{bg_uri}" alt="">
    <div class="scrim"></div>
    <div class="frame"></div>
    <div class="top-row">
      <div class="crest-pill">
        <img src="{logo_uri}" alt="">
        <span class="brand-txt">SEA COLLEGE</span>
        <span class="padi-chip">{html.escape(spec['padi_chip'])}</span>
      </div>
      <div class="rating-pill">
        {STAR_SVG}
        <span>4.9 · 3,270+</span>
      </div>
    </div>
    {inset_html}
    <div class="anchor-pill">
      <span class="anchor-main">{html.escape(spec['pill_main'])}</span>
      <span class="anchor-sub">{html.escape(spec['pill_sub'])}</span>
    </div>
  </div>
</body>
</html>"""


def build_poster_html(
    spec: Dict[str, Any],
    hero_uri: str,
    logo_uri: str,
    inset_uri: Optional[str] = None,
) -> str:
    rtl = bool(spec.get("rtl", False))
    lang = spec.get("lang", "en")
    dir_attr = "rtl" if rtl else "ltr"
    font_stack = (
        "'Cairo', 'Amiri', sans-serif"
        if rtl
        else "'Inter', 'Noto Sans CJK SC', 'Noto Sans CJK JP', system-ui, sans-serif"
    )
    eyebrow_ls = "0" if (rtl or spec.get("cjk")) else "0.06em"
    eyebrow_tt = "none" if (rtl or spec.get("cjk")) else "uppercase"
    headline_lh = "1.30" if rtl else ("1.25" if spec.get("cjk") else "1.12")
    headline_fs = "40px" if rtl else ("38px" if spec.get("cjk") else "41px")

    brand_title_html = (
        'سي كوليدج دايف كلوب · المنتزه شرم الشيخ'
        if rtl
        else "SEA COLLEGE DIVE CLUB · SHARM EL SHEIKH"
    )
    brand_sub_html = (
        'منتجع الـ<bdi dir="ltr" style="margin-inline-start:3px">PADI</bdi> خمس نجوم · عضو <bdi dir="ltr">CDWS</bdi>'
        if rtl
        else "OFFICIAL PADI 5★ DIVE RESORT &amp; CDWS MEMBER · AL MONTAZAH"
    )
    rating_html = (
        '<bdi dir="ltr">★ 4.9 · 3,270+</bdi>'
        if rtl
        else "★ 4.9 · 3,270+ REVIEWS"
    )

    inset_side = "left: 44px;" if rtl else "right: 44px;"
    inset_html = ""
    if inset_uri:
        inset_html = f"""
        <div style="position:absolute;top:515px;{inset_side}width:196px;height:196px;
                    border-radius:999px;overflow:hidden;border:4px solid #F6F4EF;
                    box-shadow:0 16px 38px rgba(11,29,44,0.68);z-index:5;">
          <img src="{inset_uri}" style="width:100%;height:100%;object-fit:cover;">
        </div>
        """

    perks_items = "".join(
        f'<li class="perk">{CHECK_SVG}<span>{p}</span></li>' for p in spec["perks_html"]
    )

    return f"""<!DOCTYPE html>
<html lang="{lang}" dir="{dir_attr}">
<head>
<meta charset="utf-8">
{GOOGLE_FONTS_HEAD}
<style>
  * {{ box-sizing: border-box; margin: 0; padding: 0; }}
  html, body {{
    width: 1080px;
    height: 1350px;
    overflow: hidden;
    background: #0B1D2C;
    color: #FFFFFF;
    font-family: {font_stack};
    letter-spacing: 0;
    -webkit-font-smoothing: antialiased;
  }}
  .poster {{
    position: relative;
    width: 1080px;
    height: 1350px;
    background: #0B1D2C;
    overflow: hidden;
  }}
  .hero-wrap {{
    position: absolute;
    top: 0;
    left: 0;
    width: 1080px;
    height: 820px;
    overflow: hidden;
  }}
  .hero-wrap img {{
    width: 100%;
    height: 100%;
    object-fit: cover;
  }}
  .hero-fade {{
    position: absolute;
    inset: 0;
    background: linear-gradient(
      180deg,
      rgba(11,29,44,0.66) 0%,
      rgba(11,29,44,0.08) 26%,
      rgba(11,29,44,0.12) 58%,
      rgba(11,29,44,0.95) 88%,
      #0B1D2C 100%
    );
  }}
  .topbar {{
    position: absolute;
    top: 34px;
    left: 42px;
    right: 42px;
    z-index: 6;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
  }}
  .brand-lockup {{
    display: flex;
    align-items: center;
    gap: 14px;
    background: rgba(11, 29, 44, 0.86);
    border: 1.5px solid rgba(246, 244, 239, 0.28);
    border-radius: 999px;
    padding: 8px 20px 8px 10px;
    box-shadow: 0 10px 28px rgba(11, 29, 44, 0.45);
  }}
  html[dir="rtl"] .brand-lockup {{
    padding: 8px 10px 8px 20px;
  }}
  .brand-lockup img {{
    width: 56px;
    height: 56px;
    border-radius: 999px;
    background: #FFFFFF;
    flex-shrink: 0;
  }}
  .brand-name {{
    font-size: 19px;
    font-weight: 800;
    color: #FFFFFF;
    line-height: 1.2;
  }}
  .brand-sub {{
    font-size: 13.5px;
    font-weight: 700;
    color: #7FD4F5;
    line-height: 1.25;
  }}
  .rating-badge {{
    background: linear-gradient(135deg, #F28C28 0%, #E05A36 100%);
    color: #FFFFFF;
    font-weight: 800;
    font-size: 18px;
    padding: 12px 22px;
    border-radius: 999px;
    box-shadow: 0 10px 26px rgba(11, 29, 44, 0.48);
    white-space: nowrap;
  }}
  .body-card {{
    position: absolute;
    left: 40px;
    right: 40px;
    bottom: 36px;
    z-index: 6;
    background: linear-gradient(165deg, rgba(18, 48, 74, 0.94) 0%, rgba(11, 29, 44, 0.98) 100%);
    border: 1.5px solid rgba(10, 132, 168, 0.60);
    border-radius: 28px;
    padding: 30px 36px 28px;
    box-shadow: 0 20px 50px rgba(0, 0, 0, 0.48);
  }}
  .eyebrow {{
    display: inline-block;
    background: rgba(10, 132, 168, 0.28);
    border: 1px solid rgba(127, 212, 245, 0.50);
    color: #F28C28;
    font-weight: 800;
    font-size: 16px;
    letter-spacing: {eyebrow_ls};
    text-transform: {eyebrow_tt};
    padding: 6px 16px;
    border-radius: 999px;
    margin-bottom: 14px;
  }}
  .headline {{
    font-size: {headline_fs};
    font-weight: 800;
    line-height: {headline_lh};
    color: #FFFFFF;
    margin-bottom: 16px;
    letter-spacing: 0;
    text-transform: none;
  }}
  .price-bar {{
    display: inline-block;
    background: #F6F4EF;
    color: #0B1D2C;
    font-weight: 800;
    font-size: 23px;
    line-height: 1.3;
    padding: 11px 22px;
    border-radius: 16px;
    border-inline-start: 6px solid #E05A36;
    margin-bottom: 18px;
  }}
  .perks {{
    list-style: none;
    display: flex;
    flex-direction: column;
    gap: 10px;
    margin-bottom: 22px;
  }}
  .perk {{
    display: flex;
    align-items: flex-start;
    gap: 11px;
    font-size: 18.5px;
    font-weight: 600;
    line-height: 1.38;
    color: #F6F4EF;
  }}
  .cta-strip {{
    background: linear-gradient(135deg, #E05A36 0%, #D94826 100%);
    color: #FFFFFF;
    font-weight: 800;
    font-size: 21px;
    text-align: center;
    padding: 16px 24px;
    border-radius: 999px;
    box-shadow: 0 10px 24px rgba(224, 90, 54, 0.36);
  }}
</style>
</head>
<body>
  <div class="poster">
    <div class="hero-wrap">
      <img src="{hero_uri}" alt="">
      <div class="hero-fade"></div>
    </div>
    <div class="topbar">
      <div class="brand-lockup">
        <img src="{logo_uri}" alt="">
        <div>
          <div class="brand-name">{brand_title_html}</div>
          <div class="brand-sub">{brand_sub_html}</div>
        </div>
      </div>
      <div class="rating-badge">{rating_html}</div>
    </div>
    {inset_html}
    <div class="body-card">
      <div class="eyebrow">{spec['eyebrow_html']}</div>
      <h1 class="headline">{spec['headline_html']}</h1>
      <div class="price-bar">{spec['price_badge_html']}</div>
      <ul class="perks">
        {perks_items}
      </ul>
      <div class="cta-strip">{spec['cta_html']}</div>
    </div>
  </div>
</body>
</html>"""


def render_html_to_png_bytes(page: Any, html_doc: str, width: int, height: int, transparent: bool = False) -> bytes:
    page.set_viewport_size({"width": width, "height": height})
    page.set_content(html_doc, wait_until="load")
    page.evaluate("() => document.fonts && document.fonts.ready ? document.fonts.ready : Promise.resolve()")
    return page.screenshot(type="png", omit_background=transparent)


def render_video_overlays(page: Any, logo_uri: str, out_dir: Path) -> Dict[str, Path]:
    """Render all Playwright transparent RGBA UI-card overlays & 3,270+ patch cards for Videos 1..7."""
    out_dir.mkdir(parents=True, exist_ok=True)
    paths: Dict[str, Path] = {}

    def save_ov(key: str, w: int, h: int, body_css: str, body_html: str, transparent: bool = True) -> Path:
        doc = f"""<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8">{GOOGLE_FONTS_HEAD}
<style>
  * {{ box-sizing: border-box; margin: 0; padding: 0; }}
  html, body {{
    width: {w}px; height: {h}px; overflow: hidden;
    background: {'transparent' if transparent else '#081B2C'};
    font-family: 'Inter', system-ui, sans-serif;
    -webkit-font-smoothing: antialiased;
  }}
  {body_css}
</style></head><body>{body_html}</body></html>"""
        png_bytes = render_html_to_png_bytes(page, doc, w, h, transparent=transparent)
        # Downsample 2x DPR screenshot to exact target w x h RGBA if needed
        with Image.open(io.BytesIO(png_bytes)) as im:
            rgba = im.convert("RGBA")
            if rgba.size != (w, h):
                rgba = rgba.resize((w, h), resample=Image.Resampling.LANCZOS)
            dest = out_dir / f"{key}.png"
            rgba.save(dest, format="PNG")
        paths[key] = dest
        return dest

    # 1. CR-V1 patch (956x132 at x=62, y=346)
    save_ov(
        "patch_cr_v1",
        956,
        132,
        """
        .card {
          width: 956px; height: 132px; border-radius: 24px;
          background: #F6F8FB; padding: 18px 28px;
          display: flex; flex-direction: column; justify-content: center; align-items: flex-start;
        }
        .pill {
          background: #157347; color: #FFFFFF; font: 700 18px/1 'Inter', sans-serif;
          padding: 8px 16px; border-radius: 999px; letter-spacing: 0.03em;
        }
        .hl {
          margin-top: 12px; color: #0B1D2C; font: 800 30.5px/1.15 'Inter', sans-serif;
          white-space: nowrap;
        }
        """,
        '<div class="card"><span class="pill">CALM TURQUOISE RED SEA LAGOON</span>'
        '<div class="hl">1-on-1 PADI 5★ Supervision • 4.9★ (3,270+ Reviews)</div></div>',
    )

    # 2. CR-V2 patch (956x102 at x=62, y=1268)
    save_ov(
        "patch_cr_v2",
        956,
        102,
        """
        .pillbox {
          width: 956px; height: 102px; border-radius: 26px;
          background: #FFFFFF; border: 2.5px solid #DA6641;
          display: flex; align-items: center; gap: 20px; padding: 0 26px;
        }
        .tag {
          background: #E05A36; color: #FFFFFF; font: 800 18px/1 'Inter', sans-serif;
          padding: 13px 18px; border-radius: 999px; white-space: nowrap;
        }
        .txt {
          color: #0B1D2C; font: 800 28px/1.1 'Inter', sans-serif; white-space: nowrap;
        }
        """,
        '<div class="pillbox"><span class="tag">02 TOP RATED</span>'
        '<span class="txt">4.9★ (3,270+ Verified Google Reviews)</span></div>',
    )

    # 3. CR-V3 patch (254x48 at x=704, y=78)
    save_ov(
        "patch_cr_v3",
        254,
        48,
        """
        .wrap {
          width: 254px; height: 48px; background: #062B42;
          display: flex; align-items: center; justify-content: center;
        }
        .gold {
          width: 250px; height: 44px; border-radius: 22px;
          background: #FFD364; color: #0B1D2C;
          font: 800 18.5px/44px 'Inter', sans-serif;
          text-align: center; letter-spacing: 0.01em; white-space: nowrap;
        }
        """,
        '<div class="wrap"><div class="gold">4.9★ · 3,270+ REVIEWS</div></div>',
        transparent=False,
    )

    # 4. CR-V4 patch (580x44 at x=186, y=1120)
    save_ov(
        "patch_cr_v4",
        580,
        44,
        """
        .line {
          width: 580px; height: 44px; background: #081B2C;
          display: flex; align-items: center;
          color: #F6C453; font: 700 24px/1 'Inter', sans-serif; white-space: nowrap;
        }
        """,
        '<div class="line">4.9★ (3,270+ Google Reviews) • PADI 5★ Resort</div>',
        transparent=False,
    )

    # Shared 9:16 Header CSS (safe-zone compliant x=80..920 or centered header pill)
    header_9x16_css = """
      .hdr {
        position: absolute; left: 68px; top: 96px; width: 944px; height: 102px;
        background: rgba(11, 29, 44, 0.90);
        border: 1.5px solid rgba(10, 132, 168, 0.65);
        border-radius: 999px;
        display: flex; align-items: center; justify-content: space-between;
        padding: 0 22px 0 14px;
        box-shadow: 0 12px 32px rgba(0, 0, 0, 0.42);
      }
      .hdr-l { display: flex; align-items: center; gap: 14px; }
      .hdr-l img { width: 70px; height: 70px; border-radius: 999px; background: #FFFFFF; }
      .hdr-t1 { color: #FFFFFF; font: 800 23px/1.15 'Inter', sans-serif; letter-spacing: 0.02em; }
      .hdr-t2 { color: #7FD4F5; font: 700 16px/1.2 'Inter', sans-serif; letter-spacing: 0.04em; }
      .hdr-r {
        background: #FFD364; color: #0B1D2C; font: 800 21px/1 'Inter', sans-serif;
        padding: 13px 20px; border-radius: 999px; white-space: nowrap;
      }
    """

    # Video 4 (Reel A — Tiran Lagoon & Sunset Speedboat) overlays
    save_ov(
        "ov_r4_header",
        1080,
        1920,
        header_9x16_css,
        f'<div class="hdr"><div class="hdr-l"><img src="{logo_uri}">'
        '<div><div class="hdr-t1">SEA COLLEGE DIVE CLUB</div>'
        '<div class="hdr-t2">PADI 5★ RESORT · AL MONTAZAH · TIRAN</div></div></div>'
        '<div class="hdr-r">4.9★ · 3,270+</div></div>',
    )

    card_9x16_css = """
      .bcard {
        position: absolute; left: 74px; top: 1390px; width: 932px;
        border-radius: 28px; padding: 26px 32px;
        box-shadow: 0 18px 44px rgba(0, 0, 0, 0.48);
      }
      .bcard--navy {
        background: rgba(11, 29, 44, 0.92);
        border: 2px solid rgba(10, 132, 168, 0.72);
        color: #FFFFFF;
      }
      .bcard--sand {
        background: rgba(246, 244, 239, 0.96);
        border: 2px solid #0A84A8;
        color: #0B1D2C;
      }
      .bcard--cta {
        background: rgba(11, 29, 44, 0.94);
        border: 2.5px solid #E05A36;
        color: #FFFFFF;
        top: 1365px;
      }
      .ey {
        display: inline-block; font: 800 17px/1 'Inter', sans-serif;
        padding: 8px 16px; border-radius: 999px; letter-spacing: 0.04em; margin-bottom: 14px;
      }
      .hl { font: 800 35px/1.16 'Inter', sans-serif; margin-bottom: 14px; }
      .sub {
        display: inline-block; font: 800 23px/1.25 'Inter', sans-serif;
        padding: 11px 20px; border-radius: 16px;
      }
    """

    save_ov(
        "ov_r4_card1",
        1080,
        1920,
        card_9x16_css,
        '<div class="bcard bcard--navy">'
        '<span class="ey" style="background:#0A84A8;color:#FFFFFF;">15-MIN BOAT RUN TO STRAITS OF TIRAN</span>'
        '<div class="hl">Crystal Lagoons &amp; 1-on-1 Guided Reefs</div>'
        '<div class="sub" style="background:rgba(246,244,239,0.14);color:#F6F4EF;">'
        "House Reef Intro €30 · All-In 2-Dive Boat DSD €100</div></div>",
    )

    save_ov(
        "ov_r4_card2",
        1080,
        1920,
        card_9x16_css,
        '<div class="bcard bcard--sand">'
        '<span class="ey" style="background:#0A84A8;color:#FFFFFF;">DECEMBER 2026 · PADI 5★ DIVE RESORT</span>'
        '<div class="hl">Cathedral Sunbeam Reefs · Max 4:1 Ratio</div>'
        '<div class="sub" style="background:#0B1D2C;color:#FFD364;">'
        "PADI Open Water €400 · Mega Bundle €600 (Save €90)</div></div>",
    )

    save_ov(
        "ov_r4_card3",
        1080,
        1920,
        card_9x16_css,
        '<div class="bcard bcard--cta">'
        '<span class="ey" style="background:#F28C28;color:#0B1D2C;">GOLDEN-HOUR PRIVATE TIRAN SPEEDBOAT</span>'
        '<div class="hl">2h Private Speedboat €150 (2 Pax, Max 5)</div>'
        '<div class="sub" style="background:#E05A36;color:#FFFFFF;">'
        "€0 Online Deposit → seacollegediveclub.com</div></div>",
    )

    # Video 5 (Reel B — Briefing -> Giant Stride -> Coral Wall) overlays
    save_ov(
        "ov_r5_header",
        1080,
        1920,
        header_9x16_css,
        f'<div class="hdr"><div class="hdr-l"><img src="{logo_uri}">'
        '<div><div class="hdr-t1">SEA COLLEGE DIVE CLUB</div>'
        '<div class="hdr-t2">PADI 5★ &amp; CDWS · MAX 4 DIVERS / GUIDE</div></div></div>'
        '<div class="hdr-r">4.9★ · 3,270+</div></div>',
    )

    save_ov(
        "ov_r5_card1",
        1080,
        1920,
        card_9x16_css,
        '<div class="bcard bcard--navy">'
        '<span class="ey" style="background:#0A84A8;color:#FFFFFF;">STEP 01 · AL MONTAZAH REEF BRIEFING</span>'
        '<div class="hl">Detailed Reef-Map Briefing Before Every Boat</div>'
        '<div class="sub" style="background:rgba(246,244,239,0.15);color:#7FD4F5;">'
        "Strict Max 4 Divers Per PADI Guide</div></div>",
    )

    save_ov(
        "ov_r5_card2",
        1080,
        1920,
        card_9x16_css,
        '<div class="bcard bcard--sand">'
        '<span class="ey" style="background:#E05A36;color:#FFFFFF;">STEP 02 · EFFORTLESS YACHT ENTRY</span>'
        '<div class="hl">Crew Assist With Gear, Fins &amp; Dive Platform</div>'
        '<div class="sub" style="background:#0B1D2C;color:#F6F4EF;">'
        "Logged Dive &lt;6 Months Skips €25 Check Dive</div></div>",
    )

    save_ov(
        "ov_r5_card3",
        1080,
        1920,
        """
        .stack {
          position: absolute; left: 68px; top: 965px; width: 944px;
          display: flex; flex-direction: column; gap: 18px;
        }
        .wcard {
          background: #FFFFFF; border: 2.5px solid #0A84A8; border-radius: 24px;
          padding: 20px 26px; display: flex; align-items: center; gap: 18px;
          box-shadow: 0 12px 28px rgba(0,0,0,0.36);
        }
        .num {
          background: #0A84A8; color: #FFFFFF; font: 800 18px/1 'Inter', sans-serif;
          padding: 12px 16px; border-radius: 999px; white-space: nowrap;
        }
        .wtxt { color: #0B1D2C; font: 800 26px/1.2 'Inter', sans-serif; }
        .ncard {
          background: rgba(11, 29, 44, 0.95); border: 2.5px solid #E05A36;
          border-radius: 26px; padding: 24px 28px; color: #FFFFFF;
          box-shadow: 0 16px 36px rgba(0,0,0,0.48);
        }
        .nsub { color: #F6F4EF; font: 600 21px/1.35 'Inter', sans-serif; margin-bottom: 14px; }
        .ncta {
          display: inline-block; background: #E05A36; color: #FFFFFF;
          font: 800 24px/1.2 'Inter', sans-serif; padding: 13px 24px; border-radius: 999px;
        }
        """,
        '<div class="stack">'
        '<div class="wcard"><span class="num">01 SMALL GROUPS</span>'
        '<span class="wtxt">Max 4 Divers / Guide (4.9★ · 3,270+)</span></div>'
        '<div class="wcard" style="border-color:#E05A36;"><span class="num" style="background:#E05A36;">02 EUR TARIFF</span>'
        '<span class="wtxt">6-Dive €210 · 10-Dive €350 (€35/Dive)</span></div>'
        '<div class="ncard">'
        '<div class="nsub">Includes 12L Tanks, Weights, Guide &amp; Free Sharm Pickup (+€10/d boat · +€5/d park)</div>'
        '<div class="ncta">Book Direct (€0 Deposit) → seacollegediveclub.com</div>'
        "</div></div>",
    )

    # Video 7 (Showreel C — 16:9 1920x1080) overlays
    lt_16x9_css = """
      .topbar {
        position: absolute; left: 80px; top: 48px; height: 80px;
        background: rgba(11, 29, 44, 0.90); border: 1.5px solid rgba(10, 132, 168, 0.68);
        border-radius: 999px; padding: 0 24px 0 14px;
        display: inline-flex; align-items: center; gap: 16px;
        box-shadow: 0 12px 30px rgba(0,0,0,0.40);
      }
      .topbar img { width: 56px; height: 56px; border-radius: 999px; background: #FFFFFF; }
      .tb-txt { color: #FFFFFF; font: 800 20px/1.2 'Inter', sans-serif; letter-spacing: 0.02em; }
      .tb-gold {
        background: #FFD364; color: #0B1D2C; font: 800 18px/1 'Inter', sans-serif;
        padding: 11px 18px; border-radius: 999px;
      }
      .lt {
        position: absolute; left: 80px; top: 874px; width: 1760px; height: 146px;
        background: rgba(11, 29, 44, 0.91); border: 1.5px solid rgba(10, 132, 168, 0.68);
        border-radius: 24px; padding: 0 36px;
        display: flex; align-items: center; justify-content: space-between; gap: 24px;
        box-shadow: 0 18px 42px rgba(0,0,0,0.48);
      }
      .lt-ey { color: #F28C28; font: 800 15.5px/1.2 'Inter', sans-serif; letter-spacing: 0.06em; margin-bottom: 8px; }
      .lt-hl { color: #FFFFFF; font: 800 31px/1.18 'Inter', sans-serif; }
      .lt-chips { display: flex; align-items: center; gap: 14px; }
      .chip-sand {
        background: #F6F4EF; color: #0B1D2C; font: 800 21px/1 'Inter', sans-serif;
        padding: 15px 22px; border-radius: 16px; white-space: nowrap;
      }
      .chip-cta {
        background: #E05A36; color: #FFFFFF; font: 800 21px/1 'Inter', sans-serif;
        padding: 15px 24px; border-radius: 999px; white-space: nowrap;
      }
    """

    save_ov(
        "ov_v7_header",
        1920,
        1080,
        lt_16x9_css,
        f'<div class="topbar"><img src="{logo_uri}">'
        '<span class="tb-txt">SEA COLLEGE DIVE CLUB · PADI 5★ RESORT · AL MONTAZAH</span>'
        '<span class="tb-gold">4.9★ · 3,270+ REVIEWS</span></div>',
    )

    save_ov(
        "ov_v7_lt1",
        1920,
        1080,
        lt_16x9_css,
        '<div class="lt"><div>'
        '<div class="lt-ey">2026 RED SEA SIGNATURES · RAS MOHAMMED &amp; STRAITS OF TIRAN</div>'
        '<div class="lt-hl">Pelagic Eagle Rays &amp; Schooling Reef Fish</div></div>'
        '<div class="lt-chips"><span class="chip-sand">Max 4 Divers / Guide</span>'
        '<span class="chip-cta">6-Dive €210 · 10-Dive €350</span></div></div>',
    )

    save_ov(
        "ov_v7_lt2",
        1920,
        1080,
        lt_16x9_css,
        '<div class="lt"><div>'
        '<div class="lt-ey">OFFICIAL PADI 5★ COURSES &amp; SAVER BUNDLES · FULL GEAR FREE</div>'
        '<div class="lt-hl">From &lt;2m Private Pool to 30m Coral Drop-Offs</div></div>'
        '<div class="lt-chips"><span class="chip-sand">PADI Open Water €400</span>'
        '<span class="chip-cta">MEGA Bundle €600 (Save €90)</span></div></div>',
    )

    save_ov(
        "ov_v7_lt3",
        1920,
        1080,
        lt_16x9_css,
        '<div class="lt" style="border-color:#E05A36;"><div>'
        '<div class="lt-ey">PRIVATE TIRAN SPEEDBOATS &amp; LUXURY MOTOR YACHTS</div>'
        '<div class="lt-hl">15-Min Run from Al Montazah · €0 Online Deposit</div></div>'
        '<div class="lt-chips"><span class="chip-sand">2h Tiran Speedboat €150</span>'
        '<span class="chip-cta">Book Direct → seacollegediveclub.com</span></div></div>',
    )

    return paths


# ---------------------------------------------------------------------------
# 5. FFmpeg Video Mastering Pipeline (All 7 Reels & Showreels)
# ---------------------------------------------------------------------------

COMMON_X264_AAC = [
    "-c:v",
    "libx264",
    "-preset",
    "medium",
    "-crf",
    "22",
    "-profile:v",
    "high",
    "-level",
    "4.1",
    "-pix_fmt",
    "yuv420p",
    "-r",
    "30",
    "-g",
    "60",
    "-movflags",
    "+faststart",
    "-metadata:s:v:0",
    "rotate=0",
    "-c:a",
    "aac",
    "-b:a",
    "128k",
    "-ar",
    "48000",
    "-ac",
    "2",
]


def run_ffmpeg(args: List[str], label: str) -> None:
    cmd = ["/usr/bin/ffmpeg", "-hide_banner", "-loglevel", "error", "-y"] + args
    print(f"[ffmpeg] Mastering {label} ...")
    subprocess.run(cmd, check=True)


def extract_frame_pil(mp4_path: Path, timestamp_sec: float, work_dir: Path, tag: str) -> Image.Image:
    tmp_png = work_dir / f"frame_{tag}.png"
    subprocess.run(
        [
            "/usr/bin/ffmpeg",
            "-hide_banner",
            "-loglevel",
            "error",
            "-y",
            "-ss",
            f"{timestamp_sec:.3f}",
            "-i",
            str(mp4_path),
            "-frames:v",
            "1",
            str(tmp_png),
        ],
        check=True,
    )
    with Image.open(tmp_png) as im:
        return im.convert("RGB")


def build_all_7_videos(
    source_dir: Path,
    overlays: Dict[str, Path],
    reels_out_dir: Path,
    creatives_out_dir: Path,
    work_dir: Path,
    proof_dir: Optional[Path] = None,
) -> None:
    reels_out_dir.mkdir(parents=True, exist_ok=True)
    creatives_out_dir.mkdir(parents=True, exist_ok=True)

    # Pre-crop Dec-2026 stills (0.94*h) + color-restore for Video 4 & Video 7 Ken Burns clips
    still_cavern = work_dir / "still_cavern_clean.jpg"
    master_2026_photo(
        source_dir / "1QHvkHIMm2DAT5SIFeCadFGy_3B0l4KXz.jpg",
        "1QHvkHIMm2DAT5SIFeCadFGy_3B0l4KXz",
        target_wh=(1600, 1128),
        centering=(0.50, 0.45),
    ).save(still_cavern, format="JPEG", quality=94)

    still_eagleray = work_dir / "still_eagleray_clean.jpg"
    master_2026_photo(
        source_dir / "1BYj_5tHQsIitTi5JPXli8ADSzo_sZz7M.jpg",
        "1BYj_5tHQsIitTi5JPXli8ADSzo_sZz7M",
        target_wh=(1600, 926),
        centering=(0.45, 0.50),
    ).save(still_eagleray, format="JPEG", quality=94)

    still_softcoral = work_dir / "still_softcoral_clean.jpg"
    master_2026_photo(
        source_dir / "1ftzfuF2OVZ6ayCA18-BAOHK81k_fgsm1.jpg",
        "1ftzfuF2OVZ6ayCA18-BAOHK81k_fgsm1",
        target_wh=(1600, 1034),
        centering=(0.50, 0.50),
    ).save(still_softcoral, format="JPEG", quality=94)

    # 1. CR-V1 Patched (9:16)
    v1_out = reels_out_dir / "sea-college-dive-club-sharm-el-sheikh-beginner-boat-dive-entry-red-sea-reel.mp4"
    run_ffmpeg(
        [
            "-i",
            str(source_dir / "CR_V1.mp4"),
            "-loop",
            "1",
            "-t",
            "30",
            "-i",
            str(overlays["patch_cr_v1"]),
            "-filter_complex",
            "[1:v]format=rgba,fade=t=in:st=16.800:d=0.233:alpha=1[p];"
            "[0:v][p]overlay=62:346:enable='between(t,16.800,21.968)':shortest=1[vout]",
            "-map",
            "[vout]",
            "-map",
            "0:a:0",
            *COMMON_X264_AAC,
            str(v1_out),
        ],
        "Video 1 (CR-V1 Patched 3,270+)",
    )

    # 2. CR-V2 Patched (9:16)
    v2_out = reels_out_dir / "sea-college-dive-club-sharm-el-sheikh-red-sea-coral-wall-scuba-diving-reel.mp4"
    run_ffmpeg(
        [
            "-i",
            str(source_dir / "CR_V2.mp4"),
            "-loop",
            "1",
            "-t",
            "27",
            "-i",
            str(overlays["patch_cr_v2"]),
            "-filter_complex",
            "[1:v]format=rgba,fade=t=in:st=7.867:d=0.267:alpha=1[p];"
            "[0:v][p]overlay=62:1268:enable='between(t,7.867,12.968)':shortest=1[vout]",
            "-map",
            "[vout]",
            "-map",
            "0:a:0",
            *COMMON_X264_AAC,
            str(v2_out),
        ],
        "Video 2 (CR-V2 Patched 3,270+)",
    )

    # 3. CR-V4 Patched (9:16)
    v3_out = reels_out_dir / "sea-college-dive-club-sharm-el-sheikh-tiran-dive-briefing-thomas-jackson-reef-shorts.mp4"
    run_ffmpeg(
        [
            "-i",
            str(source_dir / "CR_V4.mp4"),
            "-loop",
            "1",
            "-t",
            "55",
            "-i",
            str(overlays["patch_cr_v4"]),
            "-filter_complex",
            "[1:v]format=rgba,fade=t=in:st=46.533:d=0.267:alpha=1[p];"
            "[0:v][p]overlay=186:1120:enable='gte(t,46.533)':shortest=1[vout]",
            "-map",
            "[vout]",
            "-map",
            "0:a:0",
            *COMMON_X264_AAC,
            str(v3_out),
        ],
        "Video 3 (CR-V4 Patched 3,270+)",
    )

    # 4. NEW 2026 Reel A — Tiran Lagoon, Sunbeam Cavern & Sunset Speedboat (20.0s, 9:16)
    v4_out = reels_out_dir / "sea-college-dive-club-sharm-el-sheikh-2026-tiran-lagoon-sunset-speedboat-reel.mp4"
    fc_v4 = (
        "[0:v]trim=6.10:9.50,setpts=PTS-STARTPTS,scale=1080:1920:flags=lanczos,fps=30,setsar=1,format=yuv420p[s1];"
        "[0:v]trim=11.95:16.55,setpts=PTS-STARTPTS,scale=1080:1920:flags=lanczos,fps=30,setsar=1,format=yuv420p[s2];"
        "[1:v]scale=-2:2240:flags=lanczos,crop=1260:2240:(iw-1260)/2:0,"
        "zoompan=z='min(zoom+0.0010,1.12)':x='iw/2-(iw/zoom/2)':y='ih/2-(ih/zoom/2)':d=120:s=1080x1920:fps=30,"
        "setsar=1,format=yuv420p[s3];"
        "[0:v]trim=19.80:23.80,setpts=PTS-STARTPTS,scale=1080:1920:flags=lanczos,fps=30,setsar=1,format=yuv420p[s4];"
        "[0:v]trim=24.00:28.00,setpts=PTS-STARTPTS,scale=1080:1920:flags=lanczos,fps=30,setsar=1,format=yuv420p[s5];"
        "[s1][s2][s3][s4][s5]concat=n=5:v=1:a=0[vbase];"
        "[vbase][2:v]overlay=0:0:shortest=1[vh];"
        "[vh][3:v]overlay=0:0:enable='between(t,0.15,7.95)':shortest=1[vc1];"
        "[vc1][4:v]overlay=0:0:enable='between(t,8.00,15.80)':shortest=1[vc2];"
        "[vc2][5:v]overlay=0:0:enable='gte(t,15.85)':shortest=1[vout];"
        "[0:a]atrim=6.00:26.00,asetpts=PTS-STARTPTS,"
        "aresample=48000,aformat=sample_fmts=fltp:channel_layouts=stereo,"
        "loudnorm=I=-14:TP=-1.5:LRA=11,"
        "afade=t=in:st=0:d=0.5,afade=t=out:st=19.2:d=0.8[aout]"
    )
    run_ffmpeg(
        [
            "-i",
            str(source_dir / "V2.mov"),
            "-loop",
            "1",
            "-t",
            "5",
            "-i",
            str(still_cavern),
            "-loop",
            "1",
            "-t",
            "21",
            "-i",
            str(overlays["ov_r4_header"]),
            "-loop",
            "1",
            "-t",
            "21",
            "-i",
            str(overlays["ov_r4_card1"]),
            "-loop",
            "1",
            "-t",
            "21",
            "-i",
            str(overlays["ov_r4_card2"]),
            "-loop",
            "1",
            "-t",
            "21",
            "-i",
            str(overlays["ov_r4_card3"]),
            "-filter_complex",
            fc_v4,
            "-map",
            "[vout]",
            "-map",
            "[aout]",
            "-t",
            "20.0",
            *COMMON_X264_AAC,
            str(v4_out),
        ],
        "Video 4 (NEW 2026 Tiran Lagoon & Sunset Speedboat 9:16)",
    )

    # 5. NEW 2026 Reel B — Briefing (V6 transpose=1) -> Giant Stride (V7) -> Coral Wall (V8 hflip,vflip) (21.0s, 9:16)
    v5_out = reels_out_dir / "sea-college-dive-club-sharm-el-sheikh-2026-briefing-giant-stride-coral-wall-reel.mp4"
    fc_v5 = (
        "[0:v]trim=80.0:86.5,setpts=PTS-STARTPTS,transpose=1,"
        "scale=1080:1920:force_original_aspect_ratio=increase:flags=lanczos,crop=1080:1920,"
        "eq=contrast=1.05:saturation=1.08,unsharp=5:5:0.5:3:3:0.0,fps=30,setsar=1,format=yuv420p[act1];"
        "[1:v]trim=18.0:24.5,setpts=PTS-STARTPTS,"
        "scale=1080:1920:force_original_aspect_ratio=increase:flags=lanczos,crop=1080:1920,"
        "eq=contrast=1.06:saturation=1.12,unsharp=5:5:0.6:3:3:0.0,fps=30,setsar=1,format=yuv420p[act2];"
        "[2:v]trim=13.5:21.5,setpts=PTS-STARTPTS,hflip,vflip,"
        "colorchannelmixer=rr=1.14:rg=0.24:rb=0.0:gr=0.0:gg=1.00:gb=0.0:br=0.0:bg=-0.05:bb=0.88,"
        "colorbalance=rm=0.12:gm=0.02:bm=-0.08,eq=contrast=1.12:saturation=1.22,"
        "fps=30,split=2[v8bg][v8fg];"
        "[v8bg]scale=1080:1920:force_original_aspect_ratio=increase:flags=bilinear,crop=1080:1920,"
        "boxblur=28:4,eq=brightness=-0.22[bg];"
        "[v8fg]scale=1020:578:flags=lanczos,pad=1028:586:4:4:color=#0A84A8[fg];"
        "[bg][fg]overlay=26:330,setsar=1,format=yuv420p[act3];"
        "[act1][act2][act3]concat=n=3:v=1:a=0[vbase];"
        "[vbase][3:v]overlay=0:0:shortest=1[vh];"
        "[vh][4:v]overlay=0:0:enable='between(t,0.15,6.45)':shortest=1[vc1];"
        "[vc1][5:v]overlay=0:0:enable='between(t,6.50,12.95)':shortest=1[vc2];"
        "[vc2][6:v]overlay=0:0:enable='gte(t,13.00)':shortest=1[vout];"
        "[0:a]atrim=80.0:86.5,asetpts=PTS-STARTPTS,aresample=48000,aformat=sample_fmts=fltp:channel_layouts=stereo[a1];"
        "[1:a]atrim=18.0:24.5,asetpts=PTS-STARTPTS,aresample=48000,aformat=sample_fmts=fltp:channel_layouts=stereo[a2];"
        "[2:a]atrim=13.5:21.5,asetpts=PTS-STARTPTS,aresample=48000,aformat=sample_fmts=fltp:channel_layouts=stereo[a3];"
        "[a1][a2][a3]concat=n=3:v=0:a=1,loudnorm=I=-14:TP=-1.5:LRA=11,"
        "afade=t=in:st=0:d=0.4,afade=t=out:st=20.2:d=0.8[aout]"
    )
    run_ffmpeg(
        [
            "-i",
            str(source_dir / "V6.mp4"),
            "-i",
            str(source_dir / "V7.mp4"),
            "-i",
            str(source_dir / "V8.mp4"),
            "-loop",
            "1",
            "-t",
            "22",
            "-i",
            str(overlays["ov_r5_header"]),
            "-loop",
            "1",
            "-t",
            "22",
            "-i",
            str(overlays["ov_r5_card1"]),
            "-loop",
            "1",
            "-t",
            "22",
            "-i",
            str(overlays["ov_r5_card2"]),
            "-loop",
            "1",
            "-t",
            "22",
            "-i",
            str(overlays["ov_r5_card3"]),
            "-filter_complex",
            fc_v5,
            "-map",
            "[vout]",
            "-map",
            "[aout]",
            "-t",
            "21.0",
            *COMMON_X264_AAC,
            str(v5_out),
        ],
        "Video 5 (NEW 2026 Briefing [V6 90CW] + Giant Stride + Coral Wall [V8 180] 9:16)",
    )

    # 6. CR-V3 Patched (16:9)
    v6_out = reels_out_dir / "sea-college-dive-club-sharm-el-sheikh-red-sea-underwater-coral-reef-promo-16x9.mp4"
    run_ffmpeg(
        [
            "-i",
            str(source_dir / "CR_V3.mp4"),
            "-loop",
            "1",
            "-t",
            "33",
            "-i",
            str(overlays["patch_cr_v3"]),
            "-filter_complex",
            "[1:v]format=rgba[p];[0:v][p]overlay=704:78:shortest=1[vout]",
            "-map",
            "[vout]",
            "-map",
            "0:a:0",
            *COMMON_X264_AAC,
            str(v6_out),
        ],
        "Video 6 (CR-V3 Patched 3,270+ 16:9)",
    )

    # 7. NEW 2026 Showreel C — 16:9 Red Sea Pelagics, Coral Walls & Fleet Brand Showreel (22.0s, 1920x1080)
    v7_out = reels_out_dir / "sea-college-dive-club-sharm-el-sheikh-2026-red-sea-fleet-brand-showreel-16x9.mp4"
    fc_v7 = (
        "[0:v]trim=25.5:31.0,setpts=PTS-STARTPTS,"
        "colorchannelmixer=rr=1.05:rg=0.30:rb=0.0:gr=0.0:gg=0.98:gb=0.0:br=0.0:bg=-0.06:bb=0.88,"
        "colorbalance=rm=0.14:rs=0.06:bm=-0.10,eq=contrast=1.10:saturation=1.18,"
        "scale=1920:1080:flags=lanczos,unsharp=5:5:0.6:3:3:0.0,fps=30,setsar=1,format=yuv420p[c1];"
        "[3:v]scale=2240:-2:flags=lanczos,crop=2240:1260:0:(ih-1260)/2,"
        "zoompan=z='min(zoom+0.0011,1.12)':x='iw/2-(iw/zoom/2)':y='ih/2-(ih/zoom/2)':d=105:s=1920x1080:fps=30,"
        "setsar=1,format=yuv420p[c2];"
        "[1:v]trim=29.5:35.0,setpts=PTS-STARTPTS,hflip,vflip,"
        "colorchannelmixer=rr=1.14:rg=0.24:rb=0.0:gr=0.0:gg=1.00:gb=0.0:br=0.0:bg=-0.05:bb=0.88,"
        "colorbalance=rm=0.12:gm=0.02:bm=-0.08,eq=contrast=1.12:saturation=1.22,"
        "scale=1920:1080:flags=lanczos,unsharp=5:5:0.6:3:3:0.0,fps=30,setsar=1,format=yuv420p[c3];"
        "[4:v]scale=2240:-2:flags=lanczos,crop=2240:1260:0:(ih-1260)/2,"
        "zoompan=z='min(zoom+0.0011,1.12)':x='iw/2-(iw/zoom/2)':y='ih/2-(ih/zoom/2)':d=105:s=1920x1080:fps=30,"
        "setsar=1,format=yuv420p[c4];"
        "[2:v]trim=25.0:27.1,setpts=PTS-STARTPTS,crop=2160:1215:0:1480,"
        "scale=1920:1080:flags=lanczos,fps=30,setsar=1,format=yuv420p[c5a];"
        "[2:v]trim=27.1:28.0,setpts=2.111*(PTS-STARTPTS),crop=2160:1215:0:1100,"
        "scale=1920:1080:flags=lanczos,fps=30,setsar=1,format=yuv420p[c5b];"
        "[c1][c2][c3][c4][c5a][c5b]concat=n=6:v=1:a=0[vbase];"
        "[vbase][5:v]overlay=0:0:shortest=1[vh];"
        "[vh][6:v]overlay=0:0:enable='between(t,0.15,8.95)':shortest=1[vlt1];"
        "[vlt1][7:v]overlay=0:0:enable='between(t,9.00,17.95)':shortest=1[vlt2];"
        "[vlt2][8:v]overlay=0:0:enable='gte(t,18.00)':shortest=1[vout];"
        "[0:a]atrim=20.0:38.0,asetpts=PTS-STARTPTS,aresample=48000,aformat=sample_fmts=fltp:channel_layouts=stereo[a1];"
        "[2:a]atrim=24.0:28.0,asetpts=PTS-STARTPTS,aresample=48000,aformat=sample_fmts=fltp:channel_layouts=stereo[a2];"
        "[a1][a2]concat=n=2:v=0:a=1,loudnorm=I=-14:TP=-1.5:LRA=11,"
        "afade=t=in:st=0:d=0.6,afade=t=out:st=21.0:d=1.0[aout]"
    )
    run_ffmpeg(
        [
            "-i",
            str(source_dir / "V1.mp4"),
            "-i",
            str(source_dir / "V8.mp4"),
            "-i",
            str(source_dir / "V2.mov"),
            "-loop",
            "1",
            "-t",
            "5",
            "-i",
            str(still_eagleray),
            "-loop",
            "1",
            "-t",
            "5",
            "-i",
            str(still_softcoral),
            "-loop",
            "1",
            "-t",
            "23",
            "-i",
            str(overlays["ov_v7_header"]),
            "-loop",
            "1",
            "-t",
            "23",
            "-i",
            str(overlays["ov_v7_lt1"]),
            "-loop",
            "1",
            "-t",
            "23",
            "-i",
            str(overlays["ov_v7_lt2"]),
            "-loop",
            "1",
            "-t",
            "23",
            "-i",
            str(overlays["ov_v7_lt3"]),
            "-filter_complex",
            fc_v7,
            "-map",
            "[vout]",
            "-map",
            "[aout]",
            "-t",
            "22.0",
            *COMMON_X264_AAC,
            str(v7_out),
        ],
        "Video 7 (NEW 2026 Red Sea Pelagics, Coral Walls & Fleet Showreel 16:9)",
    )

    # Extract all 7 companion 5-file poster sets FROM THE MASTERED OUTPUT MP4s!
    for rspec in REELS_BUILD_SPEC:
        mp4_path = reels_out_dir / rspec["mp4_name"]
        poster_jpg = creatives_out_dir / rspec["poster_name"]
        frame_im = extract_frame_pil(mp4_path, float(rspec["poster_ts"]), work_dir, rspec["id"])
        if frame_im.size != rspec["size"]:
            frame_im = frame_im.resize(rspec["size"], resample=Image.Resampling.LANCZOS)
        export_5_tier_responsive_set(frame_im, poster_jpg)
        print(f"[poster] Exported 5-file poster set -> {poster_jpg.name}")

    # Optional extra proof frames (e.g. CR-V4 patched CTA at t=48.0s, Reel B Act 3 upright V8 at t=16.5s)
    if proof_dir is not None:
        proof_dir.mkdir(parents=True, exist_ok=True)
        extract_frame_pil(v3_out, 48.0, work_dir, "proof_cr_v4_48s").save(
            proof_dir / "proof_cr_v4_patched_48s.jpg", format="JPEG", quality=90
        )
        extract_frame_pil(v5_out, 16.5, work_dir, "proof_v5_16_5s").save(
            proof_dir / "proof_reel_b_v8_upright_16_5s.jpg", format="JPEG", quality=90
        )
        extract_frame_pil(v7_out, 11.5, work_dir, "proof_v7_11_5s").save(
            proof_dir / "proof_showreel_c_v8_upright_11_5s.jpg", format="JPEG", quality=90
        )
        extract_frame_pil(v7_out, 19.2, work_dir, "proof_v7_19_2s").save(
            proof_dir / "proof_showreel_c_v2_rib_19_2s.jpg", format="JPEG", quality=90
        )


# ---------------------------------------------------------------------------
# 6. Verification & Self-Audit Suite (--check-only and Post-Build Gate)
# ---------------------------------------------------------------------------


def parse_mp4_top_boxes(mp4_path: Path) -> List[Tuple[str, int, int]]:
    boxes: List[Tuple[str, int, int]] = []
    size_total = mp4_path.stat().st_size
    with mp4_path.open("rb") as f:
        offset = 0
        while offset + 8 <= size_total:
            f.seek(offset)
            hdr = f.read(8)
            if len(hdr) < 8:
                break
            bsize, btype_raw = struct.unpack(">I4s", hdr)
            btype = btype_raw.decode("latin1", errors="replace")
            if bsize == 1:
                ext = f.read(8)
                if len(ext) < 8:
                    break
                bsize = struct.unpack(">Q", ext)[0]
            elif bsize == 0:
                bsize = size_total - offset
            if bsize < 8:
                break
            boxes.append((btype, offset, bsize))
            offset += bsize
    return boxes


def verify_5_file_image_set(jpg_path: Path, expected_wh: Tuple[int, int]) -> None:
    if not jpg_path.is_file() or jpg_path.stat().st_size < 1024:
        raise AssertionError(f"Missing or tiny JPEG: {jpg_path}")
    w, h = expected_wh
    stem = jpg_path.with_suffix("")
    expected_files = [
        (jpg_path, "JPEG", (w, h)),
        (Path(f"{stem}.webp"), "WEBP", (w, h)),
        (Path(f"{stem}-640w.webp"), "WEBP", (640, max(1, int(round(640 * h / float(w)))))),
        (Path(f"{stem}-480w.webp"), "WEBP", (480, max(1, int(round(480 * h / float(w)))))),
        (Path(f"{stem}-320w.webp"), "WEBP", (320, max(1, int(round(320 * h / float(w)))))),
    ]
    for fpath, fmt, wh in expected_files:
        if not fpath.is_file() or fpath.stat().st_size < 512:
            raise AssertionError(f"Missing or tiny responsive derivative: {fpath}")
        with Image.open(fpath) as im:
            im.verify()
        with Image.open(fpath) as im2:
            if im2.format != fmt:
                raise AssertionError(f"{fpath}: expected format {fmt}, got {im2.format}")
            if im2.size != wh:
                raise AssertionError(f"{fpath}: expected size {wh}, got {im2.size}")
            stddev = sum(ImageStat.Stat(im2.convert("RGB")).stddev) / 3.0
            if stddev < 12.0:
                raise AssertionError(f"{fpath}: suspiciously low visual entropy ({stddev:.2f})")


def verify_mp4_stream(mp4_path: Path, expected_wh: Tuple[int, int], expected_dur: float) -> None:
    import av

    if not mp4_path.is_file() or mp4_path.stat().st_size < 500_000:
        raise AssertionError(f"Missing or <500KB MP4: {mp4_path}")

    boxes = parse_mp4_top_boxes(mp4_path)
    names = [b[0] for b in boxes]
    if not names or names[0] != "ftyp":
        raise AssertionError(f"{mp4_path.name}: first ISO-BMFF box is not ftyp ({names})")
    moov_off = next((off for name, off, _ in boxes if name == "moov"), None)
    mdat_off = next((off for name, off, _ in boxes if name == "mdat"), None)
    if moov_off is None or mdat_off is None or not (moov_off < mdat_off):
        raise AssertionError(
            f"{mp4_path.name}: +faststart check failed (moov={moov_off}, mdat={mdat_off})"
        )

    with av.open(str(mp4_path)) as container:
        vstreams = [s for s in container.streams if s.type == "video"]
        astreams = [s for s in container.streams if s.type == "audio"]
        if not vstreams or not astreams:
            raise AssertionError(f"{mp4_path.name}: missing video or audio stream")
        vs = vstreams[0]
        as_ = astreams[0]
        if vs.codec_context.name != "h264":
            raise AssertionError(f"{mp4_path.name}: video codec {vs.codec_context.name} != h264")
        if vs.codec_context.pix_fmt != "yuv420p":
            raise AssertionError(f"{mp4_path.name}: pix_fmt {vs.codec_context.pix_fmt} != yuv420p")
        if (vs.codec_context.width, vs.codec_context.height) != expected_wh:
            raise AssertionError(
                f"{mp4_path.name}: size {(vs.codec_context.width, vs.codec_context.height)} != {expected_wh}"
            )
        rot = int(vs.metadata.get("rotate", "0") or "0")
        if rot != 0:
            raise AssertionError(f"{mp4_path.name}: non-zero rotation metadata {rot}")
        if as_.codec_context.name != "aac":
            raise AssertionError(f"{mp4_path.name}: audio codec {as_.codec_context.name} != aac")
        if as_.codec_context.rate != 48000 or as_.codec_context.channels != 2:
            raise AssertionError(
                f"{mp4_path.name}: audio {as_.codec_context.rate}Hz ch={as_.codec_context.channels} != 48000Hz stereo"
            )
        dur = float(container.duration) / 1_000_000.0 if container.duration else 0.0
        if abs(dur - expected_dur) > 1.2:
            raise AssertionError(f"{mp4_path.name}: duration {dur:.2f}s != expected {expected_dur:.2f}s")

        # Decode 3 temporal checkpoints (15%, 50%, 85%) to prove real non-black motion
        samples = []
        for frac in (0.15, 0.50, 0.85):
            target_ts = int((dur * frac) / float(vs.time_base))
            container.seek(target_ts, stream=vs)
            for frame in container.decode(vs):
                pil_f = frame.to_image().convert("RGB")
                mean_luma = sum(ImageStat.Stat(pil_f).mean) / 3.0
                if mean_luma < 12.0:
                    raise AssertionError(f"{mp4_path.name}: near-black frame at {frac*100:.0f}% ({mean_luma:.1f})")
                samples.append(pil_f.resize((64, 64)))
                break
        if len(samples) == 3:
            b0 = samples[0].tobytes()
            b1 = samples[1].tobytes()
            b2 = samples[2].tobytes()
            diff01 = sum(abs(x - y) for x, y in zip(b0, b1)) / float(len(b0))
            diff12 = sum(abs(x - y) for x, y in zip(b1, b2)) / float(len(b1))
            if max(diff01, diff12) < 2.0:
                raise AssertionError(f"{mp4_path.name}: zero temporal motion across checkpoints")


def verify_all_outputs(repo_root: Path) -> None:
    items_dir = repo_root / "assets" / "images" / "items"
    creatives_dir = repo_root / "assets" / "images" / "creatives"
    reels_dir = repo_root / "assets" / "videos" / "reels"

    for ispec in ITEM_PHOTOS_SPEC:
        verify_5_file_image_set(items_dir / ispec["filename"], (960, 720))

    for bspec in BANNERS_SPEC:
        verify_5_file_image_set(creatives_dir / bspec["filename"], bspec["size"])

    for pspec in POSTERS_SPEC:
        verify_5_file_image_set(creatives_dir / pspec["filename"], (1080, 1350))

    for rspec in REELS_BUILD_SPEC:
        verify_mp4_stream(reels_dir / rspec["mp4_name"], rspec["size"], float(rspec["duration_sec"]))
        verify_5_file_image_set(creatives_dir / rspec["poster_name"], rspec["size"])

    print(
        "[verify] 100% PASS — Verified 18x5 item photos (90), 18x5 smart banners (90), "
        "8x5 campaign posters (40), 7x5 reel posters (35), and 7 H.264 +faststart AAC MP4 reels!"
    )


# ---------------------------------------------------------------------------
# 7. Main Orchestration Entrypoint
# ---------------------------------------------------------------------------


def run_pipeline(
    repo_root: Path,
    source_dir: Path,
    work_dir: Path,
    only: str = "all",
    proof_dir: Optional[Path] = None,
) -> None:
    from playwright.sync_api import sync_playwright

    ensure_sources_downloaded(source_dir)

    items_out_dir = repo_root / "assets" / "images" / "items"
    creatives_out_dir = repo_root / "assets" / "images" / "creatives"
    reels_out_dir = repo_root / "assets" / "videos" / "reels"
    logo_path = repo_root / "assets" / "images" / "logo.png"
    if not logo_path.is_file():
        raise FileNotFoundError(f"Missing Sea College logo crest: {logo_path}")
    logo_uri = file_to_data_uri(logo_path, "image/png")

    # Step A: F7 — 18 Color-Mastered 2026 Item & Underwater Photo Sets (960x720)
    if only in ("all", "items"):
        for ispec in ITEM_PHOTOS_SPEC:
            src_file = source_dir / f"{ispec['drive_id']}.jpg"
            master_im = master_2026_photo(
                src_file,
                ispec["drive_id"],
                target_wh=(960, 720),
                centering=ispec["centering"],
            )
            export_5_tier_responsive_set(master_im, items_out_dir / ispec["filename"])
            print(f"[F7 item] {ispec['code']} -> {ispec['filename']} (+4 WebP tiers)")

    # Launch single shared Playwright Chromium 2x-DPR context for F6 banners, F6 posters & F8 overlays
    if only in ("all", "banners", "posters", "reels"):
        with sync_playwright() as pw:
            browser = pw.chromium.launch(headless=True)
            context = browser.new_context(device_scale_factor=2)
            page = context.new_page()

            # Step B: F6 — 18 Smart Banner Artboards
            if only in ("all", "banners"):
                for bspec in BANNERS_SPEC:
                    w, h = bspec["size"]
                    bg_im = master_2026_photo(
                        source_dir / f"{bspec['drive_id']}.jpg",
                        bspec["drive_id"],
                        target_wh=(w, h),
                        centering=bspec["centering"],
                    )
                    bg_uri = pil_to_data_uri(bg_im, "JPEG", quality=92)
                    inset_uri = None
                    if bspec.get("inset_drive_id"):
                        ins_id = bspec["inset_drive_id"]
                        ins_im = master_2026_photo(
                            source_dir / f"{ins_id}.jpg",
                            ins_id,
                            target_wh=(360, 360),
                            centering=(0.50, 0.32),
                        )
                        inset_uri = pil_to_data_uri(ins_im, "JPEG", quality=90)

                    html_doc = build_banner_html(bspec, bg_uri, logo_uri, inset_uri=inset_uri)
                    png_bytes = render_html_to_png_bytes(page, html_doc, w, h, transparent=False)
                    with Image.open(io.BytesIO(png_bytes)) as shot:
                        art = shot.convert("RGB").resize((w, h), resample=Image.Resampling.LANCZOS)
                    export_5_tier_responsive_set(art, creatives_out_dir / bspec["filename"])
                    print(f"[F6 banner] {bspec['placement']}/{bspec['theme']} -> {bspec['filename']}")

            # Step C: F6 — 8 Standalone Studio Campaign Posters (1080x1350)
            if only in ("all", "posters"):
                for pspec in POSTERS_SPEC:
                    hero_im = master_2026_photo(
                        source_dir / f"{pspec['drive_id']}.jpg",
                        pspec["drive_id"],
                        target_wh=(1080, 820),
                        centering=pspec["centering"],
                    )
                    hero_uri = pil_to_data_uri(hero_im, "JPEG", quality=93)
                    inset_uri = None
                    if pspec.get("inset_drive_id"):
                        ins_id = pspec["inset_drive_id"]
                        ins_im = master_2026_photo(
                            source_dir / f"{ins_id}.jpg",
                            ins_id,
                            target_wh=(420, 420),
                            centering=(0.50, 0.40),
                        )
                        inset_uri = pil_to_data_uri(ins_im, "JPEG", quality=91)

                    html_doc = build_poster_html(pspec, hero_uri, logo_uri, inset_uri=inset_uri)
                    png_bytes = render_html_to_png_bytes(page, html_doc, 1080, 1350, transparent=False)
                    with Image.open(io.BytesIO(png_bytes)) as shot:
                        poster_art = shot.convert("RGB").resize((1080, 1350), resample=Image.Resampling.LANCZOS)
                    export_5_tier_responsive_set(poster_art, creatives_out_dir / pspec["filename"])
                    print(f"[F6 poster] {pspec['id']} -> {pspec['filename']}")

            # Step D: F8 — Video RGBA Overlays + 7 Mastered H.264/AAC +faststart MP4s
            if only in ("all", "reels"):
                ov_dir = work_dir / "overlays"
                overlays = render_video_overlays(page, logo_uri, ov_dir)
                context.close()
                browser.close()
                build_all_7_videos(
                    source_dir=source_dir,
                    overlays=overlays,
                    reels_out_dir=reels_out_dir,
                    creatives_out_dir=creatives_out_dir,
                    work_dir=work_dir,
                    proof_dir=proof_dir,
                )
            else:
                context.close()
                browser.close()


def main() -> int:
    parser = argparse.ArgumentParser(description="Build & verify Hadeer 2026 Studio Creatives (M2)")
    parser.add_argument("--repo-root", type=Path, default=REPO_ROOT_DEFAULT, help="Website repository root")
    parser.add_argument(
        "--source-dir",
        type=Path,
        default=None,
        help="Optional directory with pre-downloaded Google Drive source media",
    )
    parser.add_argument(
        "--only",
        choices=["all", "items", "banners", "posters", "reels"],
        default="all",
        help="Subset of studio pipeline to build",
    )
    parser.add_argument(
        "--check-only",
        action="store_true",
        help="Verify all output images, responsive WebP sets, and MP4 streams without rebuilding",
    )
    parser.add_argument(
        "--proof-dir",
        type=Path,
        default=None,
        help="Optional scratch directory for extra video keyframe proofs",
    )
    args = parser.parse_args()
    repo_root = args.repo_root.resolve()

    if args.check_only:
        verify_all_outputs(repo_root)
        return 0

    tmp_ctx = tempfile.TemporaryDirectory(prefix="m2_hadeer_build_")
    try:
        work_root = Path(tmp_ctx.name)
        os.chmod(work_root, 0o700)
        src_dir = args.source_dir.resolve() if args.source_dir else (work_root / "sources")
        run_pipeline(
            repo_root=repo_root,
            source_dir=src_dir,
            work_dir=work_root / "work",
            only=args.only,
            proof_dir=args.proof_dir.resolve() if args.proof_dir else None,
        )
        if args.only == "all":
            verify_all_outputs(repo_root)
    finally:
        tmp_ctx.cleanup()

    return 0


if __name__ == "__main__":
    raise SystemExit(main())
