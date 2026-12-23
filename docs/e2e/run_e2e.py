#!/usr/bin/env python3
"""Sea College Dive Club — Hermetic Opaque-Box 4-Tier E2E Test Runner."""
from __future__ import annotations

import argparse
import datetime as dt
import json
import os
from pathlib import Path
import re
import signal
import sys
import time
import traceback
from typing import Any

os.environ.setdefault("PLAYWRIGHT_BROWSERS_PATH", "/opt/ms-playwright")
sys.dont_write_bytecode = True

SCRIPT_DIR = Path(__file__).resolve().parent
REPO_ROOT = SCRIPT_DIR.parent.parent
if str(SCRIPT_DIR) not in sys.path:
    sys.path.insert(0, str(SCRIPT_DIR))

from lib.harness import E2EHarness, TestSpec
from lib.tier1_f1_f5 import TIER1_F1_F5_TESTS
from lib.tier1_f6_f11 import TIER1_F6_F11_TESTS
from lib.tier2_f1_f5 import TIER2_F1_F5_TESTS
from lib.tier2_f6_f11 import TIER2_F6_F11_TESTS
from lib.tier3_pairwise import TIER3_PAIRWISE_TESTS
from lib.tier4_scenarios import TIER4_SCENARIO_TESTS
from lib.f12_ny2027_lara import (
    TIER1_F12_TESTS,
    TIER2_F12_TESTS,
    TIER3_F12_TESTS,
    TIER4_F12_TESTS,
)

ALL_TESTS: list[TestSpec] = [
    *TIER1_F1_F5_TESTS,
    *TIER1_F6_F11_TESTS,
    *TIER1_F12_TESTS,
    *TIER2_F1_F5_TESTS,
    *TIER2_F6_F11_TESTS,
    *TIER2_F12_TESTS,
    *TIER3_PAIRWISE_TESTS,
    *TIER3_F12_TESTS,
    *TIER4_SCENARIO_TESTS,
    *TIER4_F12_TESTS,
]

FEATURE_ORDER = [f"F{i}" for i in range(1, 13)]


def parse_args(argv: list[str] | None = None) -> argparse.Namespace:
    parser = argparse.ArgumentParser(
        description="Hermetic 4-Tier Opaque-Box E2E Test Suite for Sea College Dive Club (/admin & 8-Lang Website)"
    )
    parser.add_argument(
        "--tier",
        type=int,
        choices=(1, 2, 3, 4),
        action="append",
        help="Run specific tier(s): 1 (Happy Path), 2 (Boundary/Security), 3 (Pairwise), 4 (E2E Scenarios)",
    )
    parser.add_argument(
        "--all",
        action="store_true",
        help="Run all Tiers 1–4 sequentially",
    )
    parser.add_argument(
        "--filter",
        type=str,
        default="",
        help="Case-insensitive substring filter against test ID, feature (e.g. F9), or title",
    )
    parser.add_argument(
        "--json-out",
        "--json-report",
        dest="json_out",
        type=str,
        default="",
        help="Optional file path to write structured JSON report",
    )
    parser.add_argument(
        "--verbose",
        action="store_true",
        help="Print detailed stack traces for assertion failures",
    )
    parser.add_argument(
        "--keep-going",
        action="store_true",
        help="Continue executing remaining tests after failures (default behavior)",
    )
    parser.add_argument(
        "--list",
        action="store_true",
        help="List matching tests and exit without starting server",
    )
    return parser.parse_args(argv)


def select_tests(args: argparse.Namespace) -> list[TestSpec]:
    tiers: set[int]
    if args.all or not args.tier:
        tiers = {1, 2, 3, 4}
    else:
        tiers = set(args.tier)

    needle = args.filter.strip().lower()
    is_exact_feature = bool(re.fullmatch(r"f\d+", needle))
    selected: list[TestSpec] = []
    for spec in ALL_TESTS:
        if spec.tier not in tiers:
            continue
        if needle:
            if is_exact_feature:
                if spec.feature.lower() != needle:
                    continue
            else:
                haystack = f"{spec.test_id} {spec.feature} {spec.title}".lower()
                if needle not in haystack:
                    continue
        selected.append(spec)
    return selected


def main(argv: list[str] | None = None) -> int:
    args = parse_args(argv)
    selected = select_tests(args)

    if args.list:
        for s in selected:
            print(f"[Tier {s.tier}] [{s.feature}] {s.test_id}: {s.title}")
        print(f"\nTotal selected: {len(selected)}")
        return 0 if selected else 1

    if not selected:
        print("ERROR: No tests matched the requested --tier / --filter criteria.", file=sys.stderr)
        return 1

    harness = E2EHarness(REPO_ROOT, verbose=args.verbose)
    in_sig = False

    def _sig_handler(signum: int, _frame: Any) -> None:
        nonlocal in_sig
        if in_sig:
            return
        in_sig = True
        harness.mark_interrupted()
        raise SystemExit(128 + signum)

    old_sigint = signal.signal(signal.SIGINT, _sig_handler)
    old_sigterm = signal.signal(signal.SIGTERM, _sig_handler)

    results: list[dict[str, Any]] = []
    suite_t0 = time.monotonic()

    try:
        harness.start()
        print(
            f"=== Sea College E2E Suite | Base URL: {harness.base_url} | Temp Workspace: {harness.tmp_root} | Tests: {len(selected)} ===",
            flush=True,
        )

        for idx, spec in enumerate(selected, start=1):
            harness.reset_state()
            t0 = time.monotonic()
            status = "PASS"
            message = ""
            tb_str = ""
            try:
                spec.fn(harness)
            except AssertionError as exc:
                status = "ASSERTION_FAIL"
                message = str(exc) or "AssertionError"
                tb_str = traceback.format_exc()
            except Exception as exc:
                status = "HARNESS_ERROR"
                message = f"{type(exc).__name__}: {exc}"
                tb_str = traceback.format_exc()

            dur_ms = round((time.monotonic() - t0) * 1000.0, 1)
            results.append(
                {
                    "test_id": spec.test_id,
                    "tier": spec.tier,
                    "feature": spec.feature,
                    "title": spec.title,
                    "status": status,
                    "duration_ms": dur_ms,
                    "message": message,
                }
            )

            badge = "PASS" if status == "PASS" else status
            line = f"[{idx:03d}/{len(selected):03d}] {badge:<14} {spec.test_id:<10} (T{spec.tier}/{spec.feature:<3}) {spec.title} [{dur_ms:.0f}ms]"
            if status != "PASS":
                first_line = message.splitlines()[0] if message else status
                line += f"\n      -> {first_line[:240]}"
                if status == "HARNESS_ERROR" or args.verbose:
                    line += "\n" + "\n".join("         " + ln for ln in tb_str.strip().splitlines()[-8:])
            print(line, flush=True)
    finally:
        harness.close()
        signal.signal(signal.SIGINT, old_sigint)
        signal.signal(signal.SIGTERM, old_sigterm)

    total_s = round(time.monotonic() - suite_t0, 2)
    n_pass = sum(1 for r in results if r["status"] == "PASS")
    n_fail = sum(1 for r in results if r["status"] == "ASSERTION_FAIL")
    n_err = sum(1 for r in results if r["status"] == "HARNESS_ERROR")

    print("\n" + "=" * 86)
    print("PER-TIER SUMMARY")
    print("-" * 86)
    tier_summary: dict[str, dict[str, int]] = {}
    for tier_num in (1, 2, 3, 4):
        tr = [r for r in results if r["tier"] == tier_num]
        if not tr:
            continue
        tp = sum(1 for r in tr if r["status"] == "PASS")
        tf = sum(1 for r in tr if r["status"] == "ASSERTION_FAIL")
        te = sum(1 for r in tr if r["status"] == "HARNESS_ERROR")
        tier_summary[f"tier_{tier_num}"] = {
            "total": len(tr),
            "pass": tp,
            "assertion_fail": tf,
            "harness_error": te,
        }
        print(f"  Tier {tier_num}: total={len(tr):3d} | PASS={tp:3d} | ASSERTION_FAIL={tf:3d} | HARNESS_ERROR={te:3d}")

    print("-" * 86)
    print("PER-FEATURE SUMMARY (F1–F12)")
    print("-" * 86)
    feature_summary: dict[str, dict[str, int]] = {}
    for feat in FEATURE_ORDER:
        fr = [r for r in results if r["feature"] == feat]
        if not fr:
            continue
        fp = sum(1 for r in fr if r["status"] == "PASS")
        ff = sum(1 for r in fr if r["status"] == "ASSERTION_FAIL")
        fe = sum(1 for r in fr if r["status"] == "HARNESS_ERROR")
        feature_summary[feat] = {
            "total": len(fr),
            "pass": fp,
            "assertion_fail": ff,
            "harness_error": fe,
        }
        print(f"  {feat:<4}:   total={len(fr):3d} | PASS={fp:3d} | ASSERTION_FAIL={ff:3d} | HARNESS_ERROR={fe:3d}")

    print("=" * 86)
    overall_ok = (len(results) > 0) and (n_pass == len(results)) and (n_fail == 0) and (n_err == 0)
    verdict = "ALL PASSED" if overall_ok else "FAILURES DETECTED"
    print(
        f"OVERALL: {verdict} | Executed={len(results)} | PASS={n_pass} | ASSERTION_FAIL={n_fail} | HARNESS_ERROR={n_err} | Time={total_s}s"
    )
    print("=" * 86, flush=True)

    if args.json_out:
        out_path = Path(args.json_out)
        out_path.parent.mkdir(parents=True, exist_ok=True)
        report_payload = {
            "generated_at": dt.datetime.now(dt.timezone.utc).isoformat(),
            "overall_pass": overall_ok,
            "total": len(results),
            "pass": n_pass,
            "assertion_fail": n_fail,
            "harness_error": n_err,
            "duration_seconds": total_s,
            "by_tier": tier_summary,
            "by_feature": feature_summary,
            "results": results,
        }
        out_path.write_text(json.dumps(report_payload, ensure_ascii=False, indent=2), encoding="utf-8")

    return 0 if overall_ok else 1


if __name__ == "__main__":
    raise SystemExit(main())
