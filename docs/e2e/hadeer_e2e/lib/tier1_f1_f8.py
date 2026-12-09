"""Tier 1 Happy-Path Opaque-Box Contract Verification Tests for Features F1–F8 (48 Tests)."""
from __future__ import annotations

import ast
import json
from pathlib import Path
import py_compile
import re
import stat
import subprocess
import sys
from typing import Any

sys.dont_write_bytecode = True

from .assertions import (
    EXPECTED_BANNER_THEMES,
    FLAGSHIP_12_ITEM_KEYS,
    assert_mp4_faststart,
    assert_mp4_stream_and_keyframes,
    assert_native_script_present,
    assert_responsive_image_set,
    load_catalog_items_map,
    load_dive_sites_map,
    load_hadeer_manifest,
    parse_skill_frontmatter,
    sha256_file,
)
from .harness import (
    ALL_LANGS,
    CRM_HADEER_ROLE_KEY,
    CRM_MASTER_TEST_SECRET,
    EIGHT_SIBLING_SKILLS,
    HadeerE2EHarness,
    NINE_SKILLS,
    TestSpec,
    assert_no_php_errors,
)


# ==============================================================================
# Feature F1 — Hire & Install Hadeer Permanent Skill (6 Tests)
# ==============================================================================
def test_f1_t1_01(h: HadeerE2EHarness) -> None:
    skill_md = h.gemini_skills_dir / "hadeer-creative-director" / "SKILL.md"
    assert skill_md.exists(), f"Missing primary Hadeer SKILL.md: {skill_md}"
    assert skill_md.is_file(), f"Expected regular file at {skill_md}"
    assert not skill_md.is_symlink(), f"Expected non-symlink regular file at {skill_md}"
    st = skill_md.lstat()
    assert st.st_size >= 1800, f"Hadeer SKILL.md too small ({st.st_size} B < 1800 B)"
    mode = stat.S_IMODE(st.st_mode)
    assert mode == 0o644, f"Expected 0644 (420) mode on {skill_md}, got {oct(mode)} ({mode})"
    text = h.read_text_required(skill_md, "Hadeer SKILL.md")
    assert len(text.strip()) >= 1600, "Decoded Hadeer SKILL.md content too short"


def test_f1_t1_02(h: HadeerE2EHarness) -> None:
    skill_md = h.gemini_skills_dir / "hadeer-creative-director" / "SKILL.md"
    fm, _ = parse_skill_frontmatter(skill_md)
    assert fm["name"] == "hadeer-creative-director", (
        f"Expected frontmatter name='hadeer-creative-director', got {fm['name']!r}"
    )
    desc = fm["description"]
    assert len(desc) >= 80, f"Frontmatter description too short ({len(desc)} chars): {desc!r}"
    assert "Hadeer" in desc, "Frontmatter description must identify Hadeer"
    assert "Sea College Dive Club" in desc, "Frontmatter description must mention Sea College Dive Club"
    low = desc.lower()
    assert any(w in low for w in ("banner", "creative", "design")), (
        "Frontmatter description must mention creative/banner/design scope"
    )
    assert any(w in low for w in ("reel", "video")), (
        "Frontmatter description must mention reels/video scope"
    )


def test_f1_t1_03(h: HadeerE2EHarness) -> None:
    skill_md = h.gemini_skills_dir / "hadeer-creative-director" / "SKILL.md"
    _, body = parse_skill_frontmatter(skill_md)
    assert re.search(r"^#\s+Hadeer\b", body, re.M), "SKILL.md body missing '# Hadeer' heading"
    for sib in EIGHT_SIBLING_SKILLS:
        assert sib in body, f"Hadeer SKILL.md body missing sibling skill reference {sib!r}"
    assert "1ZO_hPjyxhq893YSM6hk_sPvFhnrUF0Um" in body, (
        "SKILL.md missing Drive Media (Source) folder ID 1ZO_hPjyxhq893YSM6hk_sPvFhnrUF0Um"
    )
    assert "1lL3GctMcG7La2tIh7Ag7UlEDoHK603xW" in body, (
        "SKILL.md missing Drive Creatives folder ID 1lL3GctMcG7La2tIh7Ag7UlEDoHK603xW"
    )
    for ref_name in (
        "references/diving-business-bible.md",
        "references/lead-learning-playbook.md",
        "references/google-ultra-creative-pipelines.md",
    ):
        assert ref_name in body, f"SKILL.md body missing reference citation {ref_name!r}"


def test_f1_t1_04(h: HadeerE2EHarness) -> None:
    ref_dir = h.gemini_skills_dir / "hadeer-creative-director" / "references"
    assert ref_dir.is_dir(), f"Missing Hadeer references directory: {ref_dir}"
    for fname in (
        "diving-business-bible.md",
        "lead-learning-playbook.md",
        "google-ultra-creative-pipelines.md",
    ):
        fpath = ref_dir / fname
        assert fpath.is_file() and not fpath.is_symlink(), (
            f"Expected regular reference file: {fpath}"
        )
        size = fpath.stat().st_size
        assert size >= 2500, f"Reference {fname} too small ({size} B < 2500 B)"
        content = h.read_text_required(fpath, fname)
        assert re.search(r"^#{1,2}\s+\S+", content, re.M), (
            f"Reference {fname} missing structured Markdown headings"
        )


def test_f1_t1_05(h: HadeerE2EHarness) -> None:
    gem_base = h.gemini_skills_dir / "hadeer-creative-director"
    agt_base = h.agents_skills_dir / "hadeer-creative-director"
    assert gem_base.is_dir(), f"Missing primary skill dir: {gem_base}"
    assert agt_base.is_dir(), f"Missing project mirror skill dir: {agt_base}"

    rel_files = (
        "SKILL.md",
        "references/diving-business-bible.md",
        "references/lead-learning-playbook.md",
        "references/google-ultra-creative-pipelines.md",
    )
    for rel in rel_files:
        gp = gem_base / rel
        ap = agt_base / rel
        assert gp.is_file() and not gp.is_symlink(), f"Missing primary file: {gp}"
        assert ap.is_file() and not ap.is_symlink(), f"Missing mirrored file: {ap}"
        assert sha256_file(gp) == sha256_file(ap), (
            f"SHA-256 mismatch between {gp} and project mirror {ap}"
        )


def test_f1_t1_06(h: HadeerE2EHarness) -> None:
    raw = h.read_text_required(h.skills_manifest_path, ".skills-sync-manifest.json")
    try:
        manifest = json.loads(raw)
    except json.JSONDecodeError as exc:
        raise AssertionError(f"Invalid JSON in {h.skills_manifest_path}: {exc}") from exc

    assert isinstance(manifest, dict), "Sync manifest must be a JSON object"
    files_map = manifest.get("files")
    modes_map = manifest.get("modes")
    assert isinstance(files_map, dict) and isinstance(modes_map, dict), (
        "Sync manifest must contain 'files' and 'modes' dictionaries"
    )
    key = "skills/hadeer-creative-director/SKILL.md"
    assert key in files_map, f"Missing {key!r} in .skills-sync-manifest.json['files']"
    assert key in modes_map, f"Missing {key!r} in .skills-sync-manifest.json['modes']"

    skill_md = h.gemini_skills_dir / "hadeer-creative-director" / "SKILL.md"
    actual_sha = sha256_file(skill_md)
    assert files_map[key] == actual_sha, (
        f"Sync manifest SHA-256 {files_map[key]!r} != live SHA-256 {actual_sha!r}"
    )
    assert modes_map[key] == 420, f"Expected mode 420 (0644) for {key}, got {modes_map[key]!r}"


# ==============================================================================
# Feature F2 — Diving Business Domain Mastery (6 Tests)
# ==============================================================================
def _read_bible(h: HadeerE2EHarness) -> str:
    return h.read_text_required(
        h.gemini_skills_dir / "hadeer-creative-director" / "references" / "diving-business-bible.md",
        "references/diving-business-bible.md",
    )


def test_f2_t1_01(h: HadeerE2EHarness) -> None:
    txt = _read_bible(h)
    assert "PADI 5" in txt and "CDWS" in txt, "Missing PADI 5★ or CDWS accreditation"
    assert "Montazah" in txt, "Missing Al Montazah beachfront location"
    assert re.search(r"<\s*2\s*m", txt, re.I), "Missing <2m private training pool mastery"
    assert "House Reef" in txt, "Missing sandy-entry House Reef mastery"
    assert re.search(r"15[–-]25\s*min", txt, re.I), "Missing 15–25 min Tiran boat run mastery"
    assert "4.9" in txt and ("3,270" in txt or "3270" in txt), (
        "Missing verified 4.9★ · 3,270+ Google review count"
    )
    assert "26104236" in txt or "Tripadvisor" in txt, "Missing Tripadvisor accreditation details"


def test_f2_t1_02(h: HadeerE2EHarness) -> None:
    txt = _read_bible(h)
    for yacht in ("Oceano", "Omar 4", "Nizar"):
        assert yacht in txt, f"Missing flagship yacht {yacht!r} in diving-business-bible.md"
    assert re.search(r"(speedboat|RIB|Youana|Sharm Reeb)", txt, re.I), (
        "Missing private speedboat / RIB fleet details"
    )
    assert re.search(r"Max\s*4", txt, re.I), "Missing Max 4 Divers Per PADI Guide ratio"
    assert "145" in txt and "45" in txt and "100" in txt, (
        "Missing Mixed Couples on Same Yacht (€100 + €45 = €145) USP"
    )


def test_f2_t1_03(h: HadeerE2EHarness) -> None:
    txt = _read_bible(h)
    required_sites = (
        "House Reef",
        "Ras Nasrani",
        "Jackson",
        "Thomas",
        "Gordon",
        "Yolanda",
        "Jackfish",
        "Thistlegorm",
        "Million Hope",
        "Dunraven",
        "Blue Hole",
    )
    for s in required_sites:
        assert s.lower() in txt.lower(), f"Missing dive site {s!r} in diving-business-bible.md"
    assert re.search(r"2[12][–-]2[89]\s*°?\s*C", txt) or ("22" in txt and "29" in txt), (
        "Missing Red Sea seasonal water temperature range"
    )
    assert re.search(r"20[–-]40\s*m", txt) or ("visibility" in txt.lower()), (
        "Missing Red Sea underwater visibility range"
    )


def test_f2_t1_04(h: HadeerE2EHarness) -> None:
    txt = _read_bible(h)
    for price_tok in (
        "€30",
        "€70",
        "€100",
        "€400",
        "€350",
        "€145",
        "€394",
        "€850",
        "€500",
        "€600",
        "€750",
        "€210",
        "€150",
        "€55",
        "€75",
        "€225",
        "€550",
    ):
        assert price_tok in txt, f"Missing official EUR price {price_tok} in diving-business-bible.md"
    assert "€0" in txt and "deposit" in txt.lower(), "Missing €0 upfront online deposit policy"
    assert "0%" in txt and "discount" in txt.lower(), "Missing 0% fake discount governance rule"
    for cur in ("EUR", "USD", "GBP", "EGP"):
        assert cur in txt, f"Missing accepted dive-morning currency {cur}"


def test_f2_t1_05(h: HadeerE2EHarness) -> None:
    txt = _read_bible(h)
    for zone in ("Montazah", "SOHO", "Coral Bay", "Nabq", "Naama", "Hadaba"):
        assert zone.lower() in txt.lower(), f"Missing Sharm hotel pickup zone {zone!r}"
    assert "16:30" in txt, "Missing 16:30 afternoon pickup confirmation time"
    assert "main hotel gate" in txt.lower() or "main gate" in txt.lower(), (
        "Missing 'outside the main hotel gate by the main road' pickup rule"
    )


def test_f2_t1_06(h: HadeerE2EHarness) -> None:
    txt = _read_bible(h)
    low = txt.lower()
    for hex_tok in ("#0b1d2c", "#0a84a8", "#f6f4ef", "#e05a36", "#f28c28", "#25d366"):
        assert hex_tok in low, f"Missing brand hex token {hex_tok.upper()} in diving-business-bible.md"
    assert "Inter" in txt and "Cairo" in txt, "Missing Inter / Cairo typography rules"
    assert "sea-college-dive-club-sharm-el-sheikh-" in txt, "Missing SEO filename prefix standard"
    for lg in ALL_LANGS:
        assert re.search(rf"\b{lg}\b", low), f"Missing language code {lg!r} in diving-business-bible.md"
    assert 'dir="rtl"' in txt or "rtl" in low, "Missing Arabic RTL directionality rule"
    assert "letter-spacing" in low and "bdi" in low, "Missing Sacred Arabic letter-spacing:0 / <bdi> rules"
    assert "الـ" in txt, "Missing Arabic tatweel compound rule (الـPADI)"


# ==============================================================================
# Feature F3 — Lead & Client Learning Loop + CRM 'hadeer' Role (6 Tests)
# ==============================================================================
def _read_playbook(h: HadeerE2EHarness) -> str:
    return h.read_text_required(
        h.gemini_skills_dir / "hadeer-creative-director" / "references" / "lead-learning-playbook.md",
        "references/lead-learning-playbook.md",
    )


def test_f3_t1_01(h: HadeerE2EHarness) -> None:
    txt = _read_playbook(h)
    required_markers = (
        "1ItvQGWnrHwnSbyGDoGNtV2CkVwNJXIyU_aaIFxIOGbc",
        "/api/omnichannel-crm",
        "agent_brief",
        "hadeer",
        "wa_clicks.csv",
        "1,206",
        "15vrkKvIO9dGbIKOOvHy2MtSf7uKViyvSq8PWb4EINMY",
        "15IkDV14kxGAbr8DSGOB6auNe4paTNOa5UXmw9d5kVtk",
    )
    for m in required_markers:
        assert m in txt, f"lead-learning-playbook.md missing signal stream marker {m!r}"


def test_f3_t1_02(h: HadeerE2EHarness) -> None:
    txt = _read_playbook(h)
    low = txt.lower()
    assert "pool" in low and ("beginner" in low or "first-time" in low), (
        "Playbook missing Persona A (First-Time / Nervous Beginners <2m pool)"
    )
    assert "couple" in low and "145" in txt, (
        "Playbook missing Persona B (Mixed Couples on Same Yacht €100+€45=€145)"
    )
    assert "max 4" in low and "check dive" in low, (
        "Playbook missing Persona C (Certified / Wreck Divers Max 4:1 & Skip Check Dive)"
    )
    assert ("+86" in txt or "mandarin" in low or "zh" in low) and "€0" in txt, (
        "Playbook missing Persona D (Course/Bundle Learners & Mandarin +86 / €0 Deposit)"
    )
    assert "white island" in low and "550" in txt, (
        "Playbook missing Persona E (Families & VIP Private Speedboat/Yacht Charters)"
    )


def test_f3_t1_03(h: HadeerE2EHarness) -> None:
    h.php_lint(h.repo_root / "includes" / "omnichannel_crm.php")
    h.php_lint(h.repo_root / "handlers" / "omnichannel_crm_api.php")

    resp = h.http.get("/api/omnichannel-crm?action=health")
    assert resp.status == 200, f"GET /api/omnichannel-crm?action=health returned {resp.status}"
    assert_no_php_errors(resp.text, "CRM health")
    data = resp.json()
    assert data.get("ok") is True, f"Expected ok=True on CRM health: {data}"
    assert data.get("schema_ready") is True, f"Expected schema_ready=True: {data}"
    agents = data.get("supported_agents")
    assert isinstance(agents, list), f"Expected supported_agents list: {data}"
    for role in (
        "hadeer",
        "video_director",
        "lara",
        "hossam",
        "ayman",
        "karim",
        "nadia",
        "tarek",
        "sales_team",
    ):
        assert role in agents, f"Role {role!r} missing from supported_agents: {agents}"


def test_f3_t1_04(h: HadeerE2EHarness) -> None:
    c = h.new_client()
    r_bearer = c.get(
        "/api/omnichannel-crm?action=agent_brief&role=hadeer",
        headers={"Authorization": f"Bearer {CRM_MASTER_TEST_SECRET}"},
    )
    r_locked = c.get(
        "/api/omnichannel-crm?action=agent_brief",
        headers={"X-SC-Agent-Key": CRM_HADEER_ROLE_KEY},
    )

    for label, resp in (("Bearer+role=hadeer", r_bearer), ("X-SC-Agent-Key", r_locked)):
        assert resp.status == 200, f"{label} expected HTTP 200, got {resp.status}: {resp.text[:240]}"
        data = resp.json()
        assert data.get("ok") is True, f"{label}: expected ok=True, got {data}"
        assert data.get("pii_redacted") is True, f"{label}: expected pii_redacted=True, got {data}"
        assert data.get("agent_role") == "hadeer" or data.get("role") == "hadeer", (
            f"{label}: expected role='hadeer', got {data}"
        )
        hooks = data.get("winning_hooks_focus")
        assert isinstance(hooks, list) and len(hooks) >= 3, (
            f"{label}: expected non-empty winning_hooks_focus list, got {hooks}"
        )
        assert isinstance(data.get("sku_language_demand"), list), (
            f"{label}: missing sku_language_demand list"
        )
        assert isinstance(data.get("channel_performance"), list), (
            f"{label}: missing channel_performance list"
        )
        assert data.get("drive_source_media_folder_id") == "1ZO_hPjyxhq893YSM6hk_sPvFhnrUF0Um", (
            f"{label}: wrong drive_source_media_folder_id: {data.get('drive_source_media_folder_id')!r}"
        )
        assert data.get("drive_creatives_folder_id") == "1lL3GctMcG7La2tIh7Ag7UlEDoHK603xW", (
            f"{label}: wrong drive_creatives_folder_id: {data.get('drive_creatives_folder_id')!r}"
        )
        tabs = data.get("hub_creative_tabs")
        assert isinstance(tabs, list), f"{label}: missing hub_creative_tabs list"
        for expected_tab in (
            "16_Designs_Reels_Production_Plan",
            "17_NanoBananaPro_Image_JSON",
            "18_Veo31_Ultra_Video_JSON",
            "19_VideoDirector_Agent_JSON",
        ):
            assert expected_tab in tabs, f"{label}: missing tab {expected_tab!r} in {tabs}"


def test_f3_t1_05(h: HadeerE2EHarness) -> None:
    c = h.new_client()
    hdrs = {"X-SC-Agent-Key": CRM_HADEER_ROLE_KEY}

    r_attr = c.get("/api/omnichannel-crm?action=attribution", headers=hdrs)
    assert r_attr.status == 200, f"attribution returned {r_attr.status}: {r_attr.text[:240]}"
    d_attr = r_attr.json()
    assert d_attr.get("ok") is True and d_attr.get("role") == "hadeer"
    assert d_attr.get("pii_redacted") is True
    for k in ("by_channel", "click_id_totals", "top_sku_lang", "utm_campaigns"):
        assert k in d_attr, f"attribution missing key {k!r}"

    r_sum = c.get("/api/omnichannel-crm?action=summary", headers=hdrs)
    assert r_sum.status == 200, f"summary returned {r_sum.status}: {r_sum.text[:240]}"
    d_sum = r_sum.json()
    assert d_sum.get("ok") is True and d_sum.get("role") == "hadeer"
    summary_obj = d_sum.get("summary")
    assert isinstance(summary_obj, dict), f"Expected summary dict: {d_sum}"
    for k in ("total_leads", "by_stage", "by_channel", "by_language"):
        assert k in summary_obj, f"summary_obj missing key {k!r}: {summary_obj}"


def test_f3_t1_06(h: HadeerE2EHarness) -> None:
    c = h.new_client()
    karim_hdrs = {
        "Authorization": f"Bearer {CRM_MASTER_TEST_SECRET}",
        "X-SC-Agent-Role": "karim",
    }
    seeds = [
        {
            "action": "ingest_lead",
            "event_id": "e2e_seed_zh_owd",
            "lang": "zh",
            "guest_name": "Lin Test Diver",
            "phone": "+8613800138000",
            "interest_items": "owd",
            "estimated_eur": 400.0,
            "final_paid_eur": 400.0,
            "pipeline_stage": "Paid",
            "gclid": "GCLID_ZH_1",
        },
        {
            "action": "ingest_lead",
            "event_id": "e2e_seed_ar_yacht",
            "lang": "ar",
            "guest_name": "Fahad VIP Test",
            "phone": "+966501112233",
            "interest_items": "private-1-5",
            "estimated_eur": 550.0,
            "final_paid_eur": 0.0,
            "pipeline_stage": "Confirmed",
        },
        {
            "action": "ingest_lead",
            "event_id": "e2e_seed_de_wreck",
            "lang": "de",
            "guest_name": "Lukas Wreck Test",
            "phone": "+4915123456789",
            "interest_items": "sup-thistlegorm",
            "estimated_eur": 150.0,
            "final_paid_eur": 150.0,
            "pipeline_stage": "Paid",
            "fbclid": "FB_DE_1",
        },
    ]
    for payload in seeds:
        r_in = c.post_json("/api/omnichannel-crm", payload, headers=karim_hdrs)
        assert r_in.status == 200 and r_in.json().get("ok") is True, (
            f"Seed ingest_lead failed ({r_in.status}): {r_in.text[:240]}"
        )

    hadeer_hdrs = {"X-SC-Agent-Key": CRM_HADEER_ROLE_KEY}
    r_brief = c.get("/api/omnichannel-crm?action=agent_brief", headers=hadeer_hdrs)
    assert r_brief.status == 200
    brief = r_brief.json()
    kpi = brief.get("kpi_summary") or {}
    assert int(kpi.get("total_leads", 0)) == 3, f"Expected total_leads=3, got {kpi}"
    assert abs(float(kpi.get("total_paid_eur", 0.0)) - 550.0) < 0.01, (
        f"Expected total_paid_eur=550.0, got {kpi}"
    )

    demand = brief.get("sku_language_demand") or []
    by_pair = {(str(d.get("sku_interest")), str(d.get("lang"))): d for d in demand}
    assert ("owd", "zh") in by_pair and float(by_pair[("owd", "zh")].get("paid_eur", 0)) == 400.0
    assert (
        "sup-thistlegorm",
        "de",
    ) in by_pair and float(by_pair[("sup-thistlegorm", "de")].get("paid_eur", 0)) == 150.0
    assert ("private-1-5", "ar") in by_pair


# ==============================================================================
# Feature F4 — Google Ultra Plan Creative Tooling Workflows (6 Tests)
# ==============================================================================
def _read_pipelines(h: HadeerE2EHarness) -> str:
    return h.read_text_required(
        h.gemini_skills_dir
        / "hadeer-creative-director"
        / "references"
        / "google-ultra-creative-pipelines.md",
        "references/google-ultra-creative-pipelines.md",
    )


def test_f4_t1_01(h: HadeerE2EHarness) -> None:
    txt = _read_pipelines(h)
    for tok in (
        "Nano Banana",
        "gemini-3-pro-image",
        "gemini-nano-banana-2.1",
        "sea_college_nano_banana_pro_v1",
        "generativelanguage.googleapis.com",
        "1ZO_hPjyxhq893YSM6hk_sPvFhnrUF0Um",
    ):
        assert tok in txt, f"google-ultra-creative-pipelines.md missing Nano Banana marker {tok!r}"


def test_f4_t1_02(h: HadeerE2EHarness) -> None:
    txt = _read_pipelines(h)
    for tok in (
        "Flow",
        "Veo 3.1",
        "veo-3.1-generate-001",
        "gemini-omni-1.2-flash",
        "sea_college_ultra_video_v1",
        "9:16",
        "1080",
        "1920",
        "16:9",
    ):
        assert tok in txt, f"google-ultra-creative-pipelines.md missing Flow/Veo marker {tok!r}"


def test_f4_t1_03(h: HadeerE2EHarness) -> None:
    txt = _read_pipelines(h)
    for tok in (
        "Whisk",
        "ImageFX",
        "1ItoRYMy9BXf95ZCXKKDey2KvJmIs_4z6",
        "15vrkKvIO9dGbIKOOvHy2MtSf7uKViyvSq8PWb4EINMY",
        "16_Designs_Reels_Production_Plan",
        "17_NanoBananaPro_Image_JSON",
        "18_Veo31_Ultra_Video_JSON",
        "19_VideoDirector_Agent_JSON",
    ):
        assert tok in txt, f"google-ultra-creative-pipelines.md missing ecosystem/tab marker {tok!r}"


def test_f4_t1_04(h: HadeerE2EHarness) -> None:
    txt = _read_pipelines(h)
    assert "credential-card" in txt, "Missing <credential-card> onboarding protocol"
    assert "http_secret" in txt and "GEMINI_API_KEY" in txt, (
        "Missing kind='http_secret' / GEMINI_API_KEY credential-card specification"
    )
    assert "generativelanguage.googleapis.com" in txt


def test_f4_t1_05(h: HadeerE2EHarness) -> None:
    txt = _read_pipelines(h)
    low = txt.lower()
    assert "playwright" in low and ("device_scale_factor" in low or "2x" in low), (
        "Missing Playwright 2x-DPR artboard compositing documentation"
    )
    assert "pillow" in low and ("raqm" in low or "libraqm" in low), (
        "Missing Pillow libraqm RTL shaping documentation"
    )
    for tier in ("-320w.webp", "-480w.webp", "-640w.webp"):
        assert tier in txt, f"Missing responsive WebP derivative {tier!r} in pipeline docs"
    assert ("ffmpeg" in low or "pyav" in low) and "yuv420p" in low and "faststart" in low, (
        "Missing FFmpeg/PyAV libx264 yuv420p +faststart mastering rules"
    )


def test_f4_t1_06(h: HadeerE2EHarness) -> None:
    txt = _read_pipelines(h)
    assert "1_T7JZ6WdgdnJL8X2yIb9lju7tbK2kXYg" in txt and "transpose=1" in txt, (
        "Missing V6 (1_T7JZ6WdgdnJL8X2yIb9lju7tbK2kXYg) 90° CW transpose=1 rule"
    )
    assert "1FYk_dYxBTqkcvx44_V6XuJcwgPpfZGW3" in txt and (
        "hflip" in txt or "vflip" in txt or "180" in txt
    ), "Missing V8 (1FYk_dYxBTqkcvx44_V6XuJcwgPpfZGW3) 180° flip rule"
    assert "11JLY84UXt45xi8AEhhZB2SOh1VOywUU5" in txt and "crop" in txt.lower(), (
        "Missing V4 (11JLY84UXt45xi8AEhhZB2SOh1VOywUU5) bottom-left board crop/avoidance rule"
    )
    assert "1SrgAv5-E4Qlb7OScxR6PmEl-cfn5VVzo" in txt, (
        "Missing V2 4K vertical source footage ID (1SrgAv5-E4Qlb7OScxR6PmEl-cfn5VVzo)"
    )


# ==============================================================================
# Feature F5 — 9-Skill Ecosystem Cross-Agent Coordination (6 Tests)
# ==============================================================================
def test_f5_t1_01(h: HadeerE2EHarness) -> None:
    for slug in NINE_SKILLS:
        md_path = h.gemini_skills_dir / slug / "SKILL.md"
        fm, _ = parse_skill_frontmatter(md_path)
        assert fm["name"] == slug, f"{md_path}: expected frontmatter name={slug!r}, got {fm['name']!r}"


def test_f5_t1_02(h: HadeerE2EHarness) -> None:
    for slug in ("ayman-website-developer", "hossam-digital-marketer", "lara-customer-care"):
        txt = h.read_text_required(h.gemini_skills_dir / slug / "SKILL.md", f"{slug}/SKILL.md")
        assert "Hadeer" in txt and "hadeer-creative-director" in txt, (
            f"{slug}/SKILL.md must cross-reference both 'Hadeer' and 'hadeer-creative-director'"
        )


def test_f5_t1_03(h: HadeerE2EHarness) -> None:
    for slug in ("sea-college-video-director", "sea-college-marketing-director"):
        txt = h.read_text_required(h.gemini_skills_dir / slug / "SKILL.md", f"{slug}/SKILL.md")
        assert "Hadeer" in txt and "hadeer-creative-director" in txt, (
            f"{slug}/SKILL.md must cross-reference both 'Hadeer' and 'hadeer-creative-director'"
        )


def test_f5_t1_04(h: HadeerE2EHarness) -> None:
    for slug in (
        "karim-erp-mobile-architect",
        "nadia-chief-accountant-auditor",
        "tarek-chief-financial-officer",
    ):
        txt = h.read_text_required(h.gemini_skills_dir / slug / "SKILL.md", f"{slug}/SKILL.md")
        assert "Hadeer" in txt and "hadeer-creative-director" in txt, (
            f"{slug}/SKILL.md must cross-reference both 'Hadeer' and 'hadeer-creative-director'"
        )


def test_f5_t1_05(h: HadeerE2EHarness) -> None:
    vid_txt = h.read_text_required(
        h.gemini_skills_dir / "sea-college-video-director" / "SKILL.md",
        "sea-college-video-director/SKILL.md",
    )
    assert "sea-college-website-data" not in vid_txt, (
        "sea-college-video-director/SKILL.md still cites dead legacy path sea-college-website-data"
    )

    ayman_txt = h.read_text_required(
        h.gemini_skills_dir / "ayman-website-developer" / "SKILL.md",
        "ayman-website-developer/SKILL.md",
    )
    assert "seacollegediveclubsharm-web/sea-college-website" in ayman_txt or str(h.repo_root) in ayman_txt, (
        "ayman-website-developer/SKILL.md must cite mounted repo path seacollegediveclubsharm-web/sea-college-website"
    )
    assert not re.search(r"/antigravity/sea-college-website(?![A-Za-z0-9_-])", ayman_txt), (
        "ayman-website-developer/SKILL.md still cites unmounted bare .../antigravity/sea-college-website path"
    )


def test_f5_t1_06(h: HadeerE2EHarness) -> None:
    hadeer_txt = h.read_text_required(
        h.gemini_skills_dir / "hadeer-creative-director" / "SKILL.md",
        "hadeer-creative-director/SKILL.md",
    )
    directed_edges = 0
    for sib in EIGHT_SIBLING_SKILLS:
        assert sib in hadeer_txt, f"Missing directed edge hadeer-creative-director -> {sib}"
        directed_edges += 1
        sib_txt = h.read_text_required(h.gemini_skills_dir / sib / "SKILL.md", f"{sib}/SKILL.md")
        assert "hadeer-creative-director" in sib_txt, (
            f"Missing directed edge {sib} -> hadeer-creative-director"
        )
        directed_edges += 1
    assert directed_edges == 16, f"Expected 16/16 bidirectional star edges, got {directed_edges}"


# ==============================================================================
# Feature F6 — Studio Smart Banner Visuals & Campaign Posters (6 Tests)
# ==============================================================================
def test_f6_t1_01(h: HadeerE2EHarness) -> None:
    manifest_file = h.repo_root / "data" / "hadeer_creatives.php"
    h.php_lint(manifest_file)
    manifest = load_hadeer_manifest(h)

    for top_key in (
        "agent",
        "banners",
        "posters",
        "reels",
        "item_photos",
        "social_accounts",
        "ultra_prompts",
    ):
        assert top_key in manifest, f"hadeer_creatives.php missing top-level key {top_key!r}"

    agent = manifest["agent"]
    assert isinstance(agent, dict), f"Expected agent dict, got {agent!r}"
    assert agent.get("name") == "Hadeer"
    assert agent.get("skill") == "hadeer-creative-director"
    assert agent.get("source_drive_id") == "1ZO_hPjyxhq893YSM6hk_sPvFhnrUF0Um"
    assert agent.get("creatives_drive_id") == "1lL3GctMcG7La2tIh7Ag7UlEDoHK603xW"


def test_f6_t1_02(h: HadeerE2EHarness) -> None:
    manifest = load_hadeer_manifest(h)
    banners = manifest.get("banners")
    assert isinstance(banners, dict), "manifest['banners'] must be a dict"
    assert set(banners.keys()) >= {"top", "middle", "bottom", "side"}, (
        f"Expected placements top/middle/bottom/side, got {list(banners.keys())}"
    )

    total_entries = 0
    for placement, expected_themes in EXPECTED_BANNER_THEMES.items():
        slot_map = banners.get(placement)
        assert isinstance(slot_map, dict), f"banners[{placement!r}] must be a dict"
        assert set(slot_map.keys()) >= expected_themes, (
            f"banners[{placement!r}] missing themes: {expected_themes - set(slot_map.keys())}"
        )
        for theme in expected_themes:
            entry = slot_map[theme]
            assert isinstance(entry, dict), f"banners[{placement!r}][{theme!r}] must be a dict"
            for str_field in (
                "img",
                "i18n_prefix",
                "cta_route",
                "wa_topic",
                "persona",
                "source_drive_file_id",
            ):
                val = entry.get(str_field)
                assert isinstance(val, str) and val.strip(), (
                    f"banners[{placement!r}][{theme!r}][{str_field!r}] must be non-empty string"
                )
            assert isinstance(entry.get("width"), int) and entry["width"] > 0
            assert isinstance(entry.get("height"), int) and entry["height"] > 0
            total_entries += 1
    assert total_entries == 18


def test_f6_t1_03(h: HadeerE2EHarness) -> None:
    manifest = load_hadeer_manifest(h)
    banners = manifest["banners"]
    assets_dir = h.repo_root / "assets"

    for placement, expected_themes in EXPECTED_BANNER_THEMES.items():
        for theme in expected_themes:
            entry = banners[placement][theme]
            rel_img = str(entry["img"])
            assert rel_img.startswith("images/creatives/"), (
                f"banners[{placement!r}][{theme!r}]['img'] expected under images/creatives/, got {rel_img!r}"
            )
            assert_responsive_image_set(
                assets_dir,
                rel_img,
                expected_size=(int(entry["width"]), int(entry["height"])),
                min_size=(640, 400),
            )


def test_f6_t1_04(h: HadeerE2EHarness) -> None:
    manifest = load_hadeer_manifest(h)
    banners = manifest["banners"]
    for placement in ("top", "middle", "bottom"):
        for theme in EXPECTED_BANNER_THEMES[placement]:
            entry = banners[placement][theme]
            w, hh = int(entry["width"]), int(entry["height"])
            assert w >= 1000 and hh >= 400 and w > hh, (
                f"{placement}/{theme}: expected landscape studio dimensions (>=1000x400, w>h), got {w}x{hh}"
            )
    for theme in EXPECTED_BANNER_THEMES["side"]:
        entry = banners["side"][theme]
        w, hh = int(entry["width"]), int(entry["height"])
        assert w >= 640 and hh >= 400, (
            f"side/{theme}: expected >=640x400 card artboard, got {w}x{hh}"
        )


def test_f6_t1_05(h: HadeerE2EHarness) -> None:
    manifest = load_hadeer_manifest(h)
    posters = manifest.get("posters")
    assert isinstance(posters, list) and len(posters) >= 8, (
        f"Expected >= 8 posters in manifest['posters'], got {len(posters or [])}"
    )
    seen_ids: set[str] = set()
    for idx, p in enumerate(posters):
        assert isinstance(p, dict), f"posters[{idx}] must be a dict"
        pid = str(p.get("id", "")).strip()
        assert pid and pid not in seen_ids, f"Duplicate or empty poster id at [{idx}]: {pid!r}"
        seen_ids.add(pid)
        assert p.get("category") in ("posters", "banners", "underwater"), (
            f"Poster {pid} invalid category: {p.get('category')!r}"
        )
        for req_k in (
            "img",
            "aspect",
            "cta_route",
            "persona",
            "ultra_tool",
            "source_drive_file_id",
        ):
            assert isinstance(p.get(req_k), str) and p[req_k].strip(), (
                f"Poster {pid} missing {req_k!r}"
            )
        assert isinstance(p.get("width"), int) and p["width"] >= 800
        assert isinstance(p.get("height"), int) and p["height"] >= 600
        assert "price_eur" in p

        for map_key in ("title", "caption"):
            lmap = p.get(map_key)
            assert isinstance(lmap, dict), f"Poster {pid}[{map_key!r}] must be an 8-lang dict"
            for lg in ALL_LANGS:
                assert isinstance(lmap.get(lg), str) and lmap[lg].strip(), (
                    f"Poster {pid}[{map_key!r}][{lg!r}] empty"
                )
            assert_native_script_present(lmap["ar"], "ar", context=f"poster {pid} {map_key}")
            assert_native_script_present(lmap["zh"], "zh", context=f"poster {pid} {map_key}")


def test_f6_t1_06(h: HadeerE2EHarness) -> None:
    manifest = load_hadeer_manifest(h)
    posters = manifest["posters"]
    assert isinstance(posters, list) and len(posters) >= 8
    assets_dir = h.repo_root / "assets"
    for p in posters:
        assert_responsive_image_set(
            assets_dir,
            str(p["img"]),
            expected_size=(int(p["width"]), int(p["height"])),
            min_size=(800, 600),
        )


# ==============================================================================
# Feature F7 — Upgraded 2026 Item & Underwater Photos (6 Tests)
# ==============================================================================
def test_f7_t1_01(h: HadeerE2EHarness) -> None:
    manifest = load_hadeer_manifest(h)
    item_photos = manifest.get("item_photos")
    assert isinstance(item_photos, dict) and len(item_photos) >= 12, (
        f"Expected >= 12 entries in manifest['item_photos'], got {len(item_photos or {})}"
    )
    for req_sku in FLAGSHIP_12_ITEM_KEYS:
        assert req_sku in item_photos, f"Flagship SKU {req_sku!r} missing from item_photos"

    cat_map = load_catalog_items_map(h)
    ds_map = load_dive_sites_map(h)
    valid_ids = set(cat_map.keys()) | set(ds_map.keys())
    for key in item_photos:
        assert key in valid_ids, (
            f"item_photos key {key!r} does not match any catalog.php SKU or dive_sites.php ID"
        )


def test_f7_t1_02(h: HadeerE2EHarness) -> None:
    manifest = load_hadeer_manifest(h)
    item_photos = manifest["item_photos"]
    assert isinstance(item_photos, dict) and len(item_photos) >= 12
    for key, entry in item_photos.items():
        assert isinstance(entry, dict), f"item_photos[{key!r}] must be a dict"
        prim = entry.get("primary_img")
        assert isinstance(prim, str) and prim.strip().endswith(".jpg"), (
            f"item_photos[{key!r}]['primary_img'] invalid: {prim!r}"
        )
        gal = entry.get("gallery_imgs")
        assert isinstance(gal, list) and len(gal) >= 1, (
            f"item_photos[{key!r}]['gallery_imgs'] must be a non-empty list"
        )
        for g in gal:
            assert isinstance(g, str) and g.startswith("images/") and g.endswith(".jpg"), (
                f"item_photos[{key!r}] gallery_imgs entry must start with 'images/' and end with '.jpg': {g!r}"
            )


def test_f7_t1_03(h: HadeerE2EHarness) -> None:
    manifest = load_hadeer_manifest(h)
    item_photos = manifest["item_photos"]
    items_dir = h.repo_root / "assets" / "images" / "items"
    assert items_dir.is_dir(), f"Missing directory: {items_dir}"

    on_disk = sorted(
        p.name
        for p in items_dir.glob("sea-college-dive-club-sharm-el-sheikh-2026-*.jpg")
        if p.is_file()
    )
    assert len(on_disk) >= 12, (
        f"Expected >= 12 'sea-college-dive-club-sharm-el-sheikh-2026-*.jpg' files in {items_dir}, found {len(on_disk)}"
    )

    referenced_2026: set[str] = set()
    for entry in item_photos.values():
        p_name = Path(str(entry["primary_img"])).name
        if p_name.startswith("sea-college-dive-club-sharm-el-sheikh-2026-"):
            referenced_2026.add(p_name)
        for g in entry.get("gallery_imgs", []):
            g_name = Path(str(g)).name
            if g_name.startswith("sea-college-dive-club-sharm-el-sheikh-2026-"):
                referenced_2026.add(g_name)
    assert len(referenced_2026) >= 12, (
        f"Expected >= 12 distinct 2026 item JPEGs wired in manifest['item_photos'], found {len(referenced_2026)}"
    )


def test_f7_t1_04(h: HadeerE2EHarness) -> None:
    manifest = load_hadeer_manifest(h)
    assets_dir = h.repo_root / "assets"
    for key, entry in manifest["item_photos"].items():
        rel_from_assets = "images/" + str(entry["primary_img"]).lstrip("/")
        w, hh, _ = assert_responsive_image_set(
            assets_dir, rel_from_assets, min_size=(800, 600)
        )
        assert w >= 800 and hh >= 600, f"{key}: primary_img too small ({w}x{hh})"


def test_f7_t1_05(h: HadeerE2EHarness) -> None:
    manifest = load_hadeer_manifest(h)
    assets_dir = h.repo_root / "assets"
    checked = 0
    for key, entry in manifest["item_photos"].items():
        assert_responsive_image_set(
            assets_dir, "images/" + str(entry["primary_img"]).lstrip("/"), min_size=(800, 600)
        )
        checked += 1
        for g_rel in entry["gallery_imgs"]:
            assert_responsive_image_set(assets_dir, str(g_rel), min_size=(640, 400))
            checked += 1
    assert checked >= 24, f"Expected >= 24 responsive photo sets validated, checked {checked}"


def test_f7_t1_06(h: HadeerE2EHarness) -> None:
    manifest = load_hadeer_manifest(h)
    prim_list = [str(v["primary_img"]) for v in manifest["item_photos"].values()]
    php_code = (
        'if (!defined("ROOT_DIR")) { define("ROOT_DIR", $argv[1]); } '
        'require_once $argv[1] . "/includes/bootstrap.php"; '
        '$imgs = json_decode($argv[2], true); '
        '$out = []; '
        'foreach ($imgs as $rel) { '
        '  $out[$rel] = sc_picture("images/" . ltrim($rel, "/"), "Sea College 2026", 960, 720); '
        '} '
        "echo json_encode($out, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);"
    )
    rendered = h.eval_php_json(php_code, [str(h.repo_root), json.dumps(prim_list)])
    assert isinstance(rendered, dict) and len(rendered) == len(prim_list)
    for rel, html_snip in rendered.items():
        assert "<picture>" in html_snip and 'type="image/webp"' in html_snip, (
            f"sc_picture() did not emit WebP <picture> for {rel}: {html_snip[:200]!r}"
        )
        for tier_tok in ("-320w.webp 320w", "-480w.webp 480w", "-640w.webp 640w", ".webp 960w"):
            assert tier_tok in html_snip, (
                f"sc_picture({rel}) missing {tier_tok!r} in srcset: {html_snip[:260]!r}"
            )


# ==============================================================================
# Feature F8 — Branded 9:16 Reels & 16:9 Videos, Manifest & Build Script (6 Tests)
# ==============================================================================
def test_f8_t1_01(h: HadeerE2EHarness) -> None:
    manifest = load_hadeer_manifest(h)
    reels = manifest.get("reels")
    assert isinstance(reels, list) and len(reels) >= 7, (
        f"Expected >= 7 reels in manifest['reels'], got {len(reels or [])}"
    )

    seen_ids: set[str] = set()
    n_9_16 = 0
    n_16_9 = 0
    for idx, r in enumerate(reels):
        assert isinstance(r, dict), f"reels[{idx}] must be a dict"
        rid = str(r.get("id", "")).strip()
        assert rid and rid not in seen_ids, f"Duplicate or empty reel id at [{idx}]: {rid!r}"
        seen_ids.add(rid)
        assert r.get("category") in ("reels", "videos"), f"Reel {rid} invalid category"
        aspect = r.get("aspect")
        assert aspect in ("9:16", "16:9"), f"Reel {rid} invalid aspect {aspect!r}"
        if aspect == "9:16":
            assert (r.get("width"), r.get("height")) == (1080, 1920), (
                f"Reel {rid} (9:16) expected 1080x1920, got {(r.get('width'), r.get('height'))}"
            )
            n_9_16 += 1
        else:
            assert (r.get("width"), r.get("height")) == (1920, 1080), (
                f"Video {rid} (16:9) expected 1920x1080, got {(r.get('width'), r.get('height'))}"
            )
            n_16_9 += 1

        src = str(r.get("src", ""))
        assert src.startswith("videos/reels/") and src.endswith(".mp4"), (
            f"Reel {rid} src must be under videos/reels/*.mp4, got {src!r}"
        )
        poster = str(r.get("poster", ""))
        assert poster.startswith("images/") and poster.endswith(".jpg"), (
            f"Reel {rid} poster must be under images/*.jpg, got {poster!r}"
        )
        assert float(r.get("duration_sec", 0)) >= 5.0
        assert re.fullmatch(r"PT(?:\d+M)?\d+S", str(r.get("duration_iso", ""))), (
            f"Reel {rid} invalid duration_iso: {r.get('duration_iso')!r}"
        )
        assert re.fullmatch(r"\d{4}-\d{2}-\d{2}", str(r.get("upload_date", ""))), (
            f"Reel {rid} invalid upload_date: {r.get('upload_date')!r}"
        )
        for str_k in ("cta_route", "sku_id", "ultra_tool", "source_drive_file_id"):
            assert isinstance(r.get(str_k), str) and r[str_k].strip(), (
                f"Reel {rid} missing {str_k!r}"
            )
        for map_k in ("title", "caption"):
            lmap = r.get(map_k)
            assert isinstance(lmap, dict), f"Reel {rid}[{map_k!r}] must be 8-lang dict"
            for lg in ALL_LANGS:
                assert isinstance(lmap.get(lg), str) and lmap[lg].strip(), (
                    f"Reel {rid}[{map_k!r}][{lg!r}] empty"
                )

    assert n_9_16 >= 5, f"Expected >= 5 vertical 9:16 reels, got {n_9_16}"
    assert n_16_9 >= 2, f"Expected >= 2 widescreen 16:9 videos, got {n_16_9}"


def test_f8_t1_02(h: HadeerE2EHarness) -> None:
    manifest = load_hadeer_manifest(h)
    assets_dir = h.repo_root / "assets"
    for r in manifest["reels"]:
        mp4_path = assets_dir / str(r["src"]).lstrip("/")
        assert_mp4_stream_and_keyframes(
            mp4_path,
            expected_w=int(r["width"]),
            expected_h=int(r["height"]),
            expected_dur=float(r["duration_sec"]),
            decode_keyframes=False,
        )


def test_f8_t1_03(h: HadeerE2EHarness) -> None:
    manifest = load_hadeer_manifest(h)
    assets_dir = h.repo_root / "assets"
    for r in manifest["reels"]:
        mp4_path = assets_dir / str(r["src"]).lstrip("/")
        boxes = assert_mp4_faststart(mp4_path)
        assert len(boxes) >= 3, f"{mp4_path}: expected >= 3 ISO-BMFF atoms, got {boxes}"


def test_f8_t1_04(h: HadeerE2EHarness) -> None:
    manifest = load_hadeer_manifest(h)
    assets_dir = h.repo_root / "assets"
    for r in manifest["reels"]:
        aspect_str = str(r["aspect"])
        target_aspect = (9.0 / 16.0) if aspect_str == "9:16" else (16.0 / 9.0)
        assert_responsive_image_set(
            assets_dir,
            str(r["poster"]),
            expected_aspect=target_aspect,
            aspect_tol=0.05,
            min_size=(540, 540),
        )


def test_f8_t1_05(h: HadeerE2EHarness) -> None:
    manifest = load_hadeer_manifest(h)
    socials = manifest.get("social_accounts")
    assert isinstance(socials, dict), "manifest['social_accounts'] must be a dict"
    for plat in ("instagram", "facebook", "youtube", "tiktok"):
        assert plat in socials, f"social_accounts missing platform {plat!r}"

    ser_socials = json.dumps(socials, ensure_ascii=False)
    for expected_tok in (
        "https://www.instagram.com/seacollege.diveclub/",
        "17841459801345654",
        "https://www.facebook.com/seacollegediveclub",
        "114089131683616",
        "https://www.youtube.com/@seacollege.diveclub",
        "https://www.tiktok.com/@seacollegediveclub",
    ):
        assert expected_tok in ser_socials, (
            f"social_accounts missing official constant {expected_tok!r}"
        )

    prompts = manifest.get("ultra_prompts")
    assert isinstance(prompts, list) and len(prompts) >= 4, (
        f"Expected >= 4 entries in manifest['ultra_prompts'], got {len(prompts or [])}"
    )
    ser_prompts = json.dumps(prompts, ensure_ascii=False)
    assert "sea_college_nano_banana_pro_v1" in ser_prompts, (
        "ultra_prompts missing sea_college_nano_banana_pro_v1 schema object"
    )
    assert "sea_college_ultra_video_v1" in ser_prompts, (
        "ultra_prompts missing sea_college_ultra_video_v1 schema object"
    )


def test_f8_t1_06(h: HadeerE2EHarness) -> None:
    script_path = h.repo_root / "docs" / "build_hadeer_creatives.py"
    src = h.read_text_required(script_path, "docs/build_hadeer_creatives.py")

    try:
        tree = ast.parse(src, filename=str(script_path))
    except SyntaxError as exc:
        raise AssertionError(f"SyntaxError in {script_path}: {exc}") from exc

    tmp_pyc = h.php_tmp_dir / "build_hadeer_creatives_check.pyc"
    try:
        py_compile.compile(str(script_path), cfile=str(tmp_pyc), doraise=True)
    except py_compile.PyCompileError as exc:
        raise AssertionError(f"Bytecode compile failed for {script_path}: {exc}") from exc

    fn_names = [n.name for n in ast.walk(tree) if isinstance(n, ast.FunctionDef)]
    assert len(fn_names) >= 2, f"Expected >= 2 functions in {script_path}, found {fn_names}"
    assert "__main__" in src, f"{script_path} missing if __name__ == '__main__': guard"

    low = src.lower()
    assert any(mod in low for mod in ("pil", "av", "playwright", "ffmpeg")), (
        f"{script_path} missing real media pipeline imports (PIL/av/playwright/ffmpeg)"
    )
    assert "320" in src and "480" in src and "640" in src and "webp" in low, (
        f"{script_path} missing 320w/480w/640w responsive WebP generation logic"
    )
    assert "faststart" in low, f"{script_path} missing +faststart MP4 mastering flag"

    imports_argparse = any(
        (isinstance(n, ast.Import) and any(a.name == "argparse" for a in n.names))
        or (isinstance(n, ast.ImportFrom) and n.module == "argparse")
        for n in ast.walk(tree)
    )
    if imports_argparse and "--help" not in low:
        proc = subprocess.run(
            [sys.executable, "-B", str(script_path), "--help"],
            capture_output=True,
            text=True,
            cwd=str(h.tmp_root),
            env=h.hermetic_env(),
            timeout=5.0,
        )
        assert proc.returncode == 0, (
            f"build_hadeer_creatives.py --help exited {proc.returncode}: {proc.stderr[:240]}"
        )


TIER1_F1_F8_TESTS: list[TestSpec] = [
    TestSpec("F1-T1-01", 1, "F1", "Primary Hadeer SKILL.md installation, size, UTF-8 & 0644 permissions", test_f1_t1_01),
    TestSpec("F1-T1-02", 1, "F1", "Strict 2-key YAML frontmatter (name, description) on Hadeer SKILL.md", test_f1_t1_02),
    TestSpec("F1-T1-03", 1, "F1", "Hadeer persona identity, 8 sibling skills, Drive IDs & 3 reference citations", test_f1_t1_03),
    TestSpec("F1-T1-04", 1, "F1", "Bundled self-contained references/*.md present, non-symlink & substantive", test_f1_t1_04),
    TestSpec("F1-T1-05", 1, "F1", "Project-level mirror SHA-256 parity in .agents/skills/hadeer-creative-director", test_f1_t1_05),
    TestSpec("F1-T1-06", 1, "F1", ".skills-sync-manifest.json registration with live SHA-256 & mode 420", test_f1_t1_06),
    TestSpec("F2-T1-01", 1, "F2", "Accreditations (PADI 5★/CDWS), Al Montazah <2m pool/House Reef/15-25m Tiran & 3,270+ rating", test_f2_t1_01),
    TestSpec("F2-T1-02", 1, "F2", "Fleet (Oceano, Omar 4, Nizar, RIBs), Max 4:1 guide ratio & Couples €100+€45 USP", test_f2_t1_02),
    TestSpec("F2-T1-03", 1, "F2", "Complete 10 Sharm/Dahab dive sites & seasonal water temp/visibility mastery", test_f2_t1_03),
    TestSpec("F2-T1-04", 1, "F2", "Official EUR catalog pricing anchors, €0 upfront deposit & 0% fake discount policy", test_f2_t1_04),
    TestSpec("F2-T1-05", 1, "F2", "All 6 Sharm hotel pickup zones & 16:30 outside main hotel gate protocol", test_f2_t1_05),
    TestSpec("F2-T1-06", 1, "F2", "Brand hex tokens, Inter/Cairo fonts, SEO filename prefix & 8-lang Sacred Arabic RTL rules", test_f2_t1_06),
    TestSpec("F3-T1-01", 1, "F3", "lead-learning-playbook.md covers all 5 PII-redacted signal streams & sheet IDs", test_f3_t1_01),
    TestSpec("F3-T1-02", 1, "F3", "lead-learning-playbook.md codifies all 5 empirical diver personas & visual antidotes", test_f3_t1_02),
    TestSpec("F3-T1-03", 1, "F3", "CRM PHP lint & GET /api/omnichannel-crm?action=health lists 'hadeer' role", test_f3_t1_03),
    TestSpec("F3-T1-04", 1, "F3", "GET /api/omnichannel-crm?action=agent_brief&role=hadeer contract (Bearer & Agent Key)", test_f3_t1_04),
    TestSpec("F3-T1-05", 1, "F3", "GET /api/omnichannel-crm?action=attribution & action=summary HTTP 200 for 'hadeer'", test_f3_t1_05),
    TestSpec("F3-T1-06", 1, "F3", "Live non-PII multi-language SKU demand aggregation in Hadeer brief after lead seeding", test_f3_t1_06),
    TestSpec("F4-T1-01", 1, "F4", "Nano Banana / Nano Banana Pro image pipeline & sea_college_nano_banana_pro_v1 schema", test_f4_t1_01),
    TestSpec("F4-T1-02", 1, "F4", "Google Flow & Veo 3.1 video pipeline & sea_college_ultra_video_v1 schema", test_f4_t1_02),
    TestSpec("F4-T1-03", 1, "F4", "Whisk, ImageFX, Colab Command Center & Master Hub Tabs 16–19 documentation", test_f4_t1_03),
    TestSpec("F4-T1-04", 1, "F4", "Secure <credential-card kind='http_secret'> GEMINI_API_KEY onboarding protocol", test_f4_t1_04),
    TestSpec("F4-T1-05", 1, "F4", "Deterministic local Playwright 2x-DPR + Pillow libraqm WebP + FFmpeg/PyAV finishing docs", test_f4_t1_05),
    TestSpec("F4-T1-06", 1, "F4", "Mandatory raw Drive video orientation (V6 CW, V8 180°), V4 crop & V2 4K rules", test_f4_t1_06),
    TestSpec("F5-T1-01", 1, "F5", "All 9 Sea College SKILL.md files present with valid 2-key YAML frontmatter", test_f5_t1_01),
    TestSpec("F5-T1-02", 1, "F5", "Web, Paid Media & Customer Care skills (ayman, hossam, lara) cross-reference Hadeer", test_f5_t1_02),
    TestSpec("F5-T1-03", 1, "F5", "Video & Marketing Director skills cross-reference Hadeer", test_f5_t1_03),
    TestSpec("F5-T1-04", 1, "F5", "ERP, Chief Accountant & CFO skills (karim, nadia, tarek) cross-reference Hadeer", test_f5_t1_04),
    TestSpec("F5-T1-05", 1, "F5", "Broken legacy path remediation in sea-college-video-director & ayman-website-developer", test_f5_t1_05),
    TestSpec("F5-T1-06", 1, "F5", "Complete 9-skill bidirectional star graph closure (16/16 directed edges)", test_f5_t1_06),
    TestSpec("F6-T1-01", 1, "F6", "data/hadeer_creatives.php PHP lint, top-level keys & 'agent' contract", test_f6_t1_01),
    TestSpec("F6-T1-02", 1, "F6", "All 4 banner placements & exact 18 theme keys + required entry schema", test_f6_t1_02),
    TestSpec("F6-T1-03", 1, "F6", "All 18 banner artboards & 4-tier responsive WebP sets validate in Pillow", test_f6_t1_03),
    TestSpec("F6-T1-04", 1, "F6", "Banner placement landscape/card aspect-ratio & studio resolution contract", test_f6_t1_04),
    TestSpec("F6-T1-05", 1, "F6", "Campaign posters manifest (>= 8 posters, required fields & 8-language title/caption)", test_f6_t1_05),
    TestSpec("F6-T1-06", 1, "F6", "All >= 8 campaign poster JPEGs & 4-tier responsive WebP sets validate in Pillow", test_f6_t1_06),
    TestSpec("F7-T1-01", 1, "F7", "item_photos coverage (>= 12 valid catalog / dive-site keys including 12 flagships)", test_f7_t1_01),
    TestSpec("F7-T1-02", 1, "F7", "Non-empty primary_img & gallery_imgs schema across all item_photos entries", test_f7_t1_02),
    TestSpec("F7-T1-03", 1, "F7", "SEO 2026 filename convention (sea-college-dive-club-sharm-el-sheikh-2026-*.jpg)", test_f7_t1_03),
    TestSpec("F7-T1-04", 1, "F7", "primary_img high-resolution (>=800x600) RGB JPEG verification in Pillow", test_f7_t1_04),
    TestSpec("F7-T1-05", 1, "F7", "Complete 4-tier responsive WebP derivatives for all primary_img & gallery_imgs", test_f7_t1_05),
    TestSpec("F7-T1-06", 1, "F7", "Live sc_picture() HTML <picture> WebP srcset rendering parity for all item_photos", test_f7_t1_06),
    TestSpec("F8-T1-01", 1, "F8", "Reels manifest count (>= 7), aspect split (>= 5 9:16 + >= 2 16:9) & schema", test_f8_t1_01),
    TestSpec("F8-T1-02", 1, "F8", "PyAV H.264 yuv420p + AAC stream, rotate=0 & exact resolution verification", test_f8_t1_02),
    TestSpec("F8-T1-03", 1, "F8", "Pure-Python ISO-BMFF +faststart (ftyp first, moov offset < mdat offset) verification", test_f8_t1_03),
    TestSpec("F8-T1-04", 1, "F8", "Reel poster .jpg & 4-tier responsive WebP sets match reel aspect ratio in Pillow", test_f8_t1_04),
    TestSpec("F8-T1-05", 1, "F8", "social_accounts (IG, FB, YT, TikTok IDs/URLs) & ultra_prompts manifest contracts", test_f8_t1_05),
    TestSpec("F8-T1-06", 1, "F8", "Reproducible docs/build_hadeer_creatives.py syntax, bytecode & non-stub AST verification", test_f8_t1_06),
]
