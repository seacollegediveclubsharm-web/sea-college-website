# E2E Test Readiness Report (`TEST_READY.md`)

- **Project**: Sea College Dive Club — New Year 2027 Theme & Campaign + Lara Customer Care (`lara_only` Cutover with `info@seacollegediveclub.com`)
- **Track**: Opaque-Box E2E Testing & Tier 5 Adversarial Hardening Track (`docs/e2e/` & `docs/pre_cutover_check.sh`)
- **Stage Mode Invariant**: `LARA_STAGE_MODE = 'lara_only'` and `LARA_RESERVATION_EMAIL = 'info@seacollegediveclub.com'` on disk (`config/site_config.php`), making **Lara** (`+201033991525`, `https://t.me/+201033991525`, `info@seacollegediveclub.com`) the sole active public contact (`reservation@seacollegediveclub.com` is reserved for future 1-line switch via `LARA_RESERVATION_EMAIL`; optional `'dual'` coexistence remains exercised ephemerally via env/CMS overrides in `F12-T1-12`, `F12-T2-04`, `F12-T2-13`, and `F12-T3-03`).

---

## Test Runner

### 1. Canonical 4-Tier Hermetic E2E Suite (`docs/e2e/run_e2e.py` / `docs/e2e/run_e2e.sh`)

Run from `/home/antigravity/seacollegediveclubsharm-web/sea-college-website` with an isolated non-`/tmp` `TMPDIR`:

```bash
export TMPDIR="/home/antigravity/.gemini/jetski/scratch/teamwork_tmp/e2e_run_$$"
export PYTHONDONTWRITEBYTECODE=1
mkdir -p "$TMPDIR"

# Full 4-tier suite (169 tests across F1–F12)
python3 -B docs/e2e/run_e2e.py --all --json-out "$TMPDIR/e2e_report.json"

# Wrapper script (auto-provisions & cleans non-/tmp TMPDIR if unset or /tmp)
bash docs/e2e/run_e2e.sh --all

# Targeted invocations
python3 -B docs/e2e/run_e2e.py --tier 1          # Tier 1 only (69 tests; also --tier 2 [68], 3 [23], 4 [9])
python3 -B docs/e2e/run_e2e.py --filter F12      # Feature F12 only (35 tests)
python3 -B docs/e2e/run_e2e.py --filter F12-T4   # Prefix/ID filter (e.g., F11-T1-03, F12-T2-07, F12-T3-07)
python3 -B docs/e2e/run_e2e.py --list            # Enumerate all 169 registered TestSpecs
# Additional flags: --verbose, --keep-going, --json-report <path>

rm -rf "$TMPDIR"
```

### 2. Pre-Cutover HTTP & Lara-Only Routing Smoke Script (`docs/pre_cutover_check.sh`)

- **Production / Staging Target**:
  ```bash
  bash docs/pre_cutover_check.sh https://seacollegediveclub.com
  ```
- **Hermetic Local `php -S` + `docs/dev_router.php` / `docs/e2e/e2e_router.php` Target (Zero Mutation of `storage/` or `/tmp`)**:
  ```bash
  export TMPDIR="/home/antigravity/.gemini/jetski/scratch/teamwork_tmp/smoke_$$"
  SMOKE_TMP="$TMPDIR/srv"
  mkdir -p "$SMOKE_TMP"/{cms,storage,erp,sessions,php_tmp}
  for lg in en ru it pl de fr ar zh; do
    cp -f storage/tripadvisor_reviews_seed.json "$SMOKE_TMP/storage/tripadvisor_reviews_cache_${lg}.json" 2>/dev/null || true
  done
  PORT=$(python3 -B -c 'import socket; s=socket.socket(); s.bind(("127.0.0.1",0)); print(s.getsockname()[1]); s.close()')
  SITE_ENV=production \
  SITE_URL="http://127.0.0.1:${PORT}" \
  PHP_CLI_SERVER_WORKERS=4 \
  SC_CMS_STORAGE_DIR="$SMOKE_TMP/cms" \
  LEADS_STORAGE_DIR="$SMOKE_TMP/storage" \
  GOOGLE_REVIEWS_CACHE_FILE="$SMOKE_TMP/storage/google_reviews_cache.json" \
  SC_ERP_DB_PATH="$SMOKE_TMP/erp/sea_college_bigdata.sqlite3" \
  SC_SECRETS_FILE="$SMOKE_TMP/secrets.php" \
  LARA_EMAIL_AUTOREPLY=0 LARA_WHATSAPP_AUTOREPLY=0 \
  TMPDIR="$SMOKE_TMP/php_tmp" \
  php -d="session.save_path=$SMOKE_TMP/sessions" \
      -d="sys_temp_dir=$SMOKE_TMP/php_tmp" \
      -d="upload_tmp_dir=$SMOKE_TMP/php_tmp" \
      -d="sendmail_path=/bin/true" \
      -d="opcache.enable=0" \
      -d="opcache.enable_cli=0" \
      -S "127.0.0.1:${PORT}" -t . docs/dev_router.php >"$SMOKE_TMP/php.log" 2>&1 &
  PHP_PID=$!
  sleep 0.6
  PACE_SEC=0 bash docs/pre_cutover_check.sh "http://127.0.0.1:${PORT}"
  kill -TERM "$PHP_PID" 2>/dev/null || true; wait "$PHP_PID" 2>/dev/null || true
  rm -rf "$TMPDIR"
  ```

### 3. Hermetic Isolation, Tier 5 Adversarial Hardening & Tooling Prerequisites

- **Zero-`/tmp` Isolation**: `E2EHarness` (`docs/e2e/lib/harness.py`), `docs/e2e/run_e2e.sh`, and `docs/pre_cutover_check.sh` reject empty or `/tmp*` `TMPDIR` values and isolate all temporary directories under `/home/antigravity/.gemini/jetski/scratch/teamwork_tmp/`. All per-test sandboxes (`sc_asset_check_*`, `sc_erp_mig_*`, `sc_erp_t307_*`) and PHP `sys_temp_dir` / `upload_tmp_dir` / `session.save_path` (`php_tmp_dir`, `sessions_dir`) live inside `E2EHarness.tmp_root` and are wiped on `close()`.
- **Host Environment Secret Scrubbing & OPcache Coherency**:
  - `E2EHarness.clean_php_env()` (`HERMETIC_SCRUBBED_SECRET_ENV_KEYS` — 28 external API/SMTP/CRM credential keys) scrubs inherited host secrets across both `php -S` workers and 100% of PHP CLI subprocess helpers (`_run_php_cli()`, `_read_php_data_json()`, `test_f2_t1_05`, `test_f10_t2_05`, `test_t3_12`), guaranteeing 100% offline execution (`GET /webhooks/meta-inbox` `token_present: false`, `F12-T2-12`).
  - `config/site_config.php` loads `$GLOBALS['SC_SECRETS']` through `sc_cms_load_secrets()` (`opcache_invalidate` + `clearstatcache`), and `E2EHarness.start()` passes `-d=opcache.enable=0` alongside `-d=opcache.enable_cli=0` so atomic `secrets.php` updates take effect immediately (`F12-T3-05`).
- **Sub-Second Float IP Rate Limiting, Non-Poisoned `422` Recovery, Pre-Write Upload Validation & 7-Bucket Handler Isolation**:
  - `sc_ip_rate_limit_exceeded(..., bool $consume = true)` (`includes/lead_lib.php`) uses float `microtime(true)` windowing, `trim()` non-empty proxy-IP fallback (`HTTP_CF_CONNECTING_IP` -> `HTTP_X_REAL_IP` -> `REMOTE_ADDR`), `is_array()` JSON corruption guards, and read-only `LOCK_SH` pre-checks in `require_post_and_csrf($bucket)` so `HTTP 422` validation errors never poison public-IP rate limits (`422 -> immediate 200 -> duplicate 429` across `ny2027_engage.php`, `lead_capture.php`, `diver_checkin.php`, `newsletter.php`; `F12-T2-08`, `F12-T2-09` incl. standalone cold-harness ERP DB pre-warm). `handlers/diver_checkin.php` splits read-only in-memory upload validation (`sc_validate_checkin_document()`, zero `mkdir`/disk writes) from persistence and consumes IP/session cooldowns before `sc_store_checkin_document()`, rolling back stored file + `.meta.json` on failure (`C1-R1`: 5x `422` -> `0` files, valid `200` -> `2`, dup `429` -> `2`, 6-thread race -> `1x 200 + 5x 429` and `0` orphans in `F12-T2-08`).
  - `handlers/wa_click_beacon.php` (`'wa_beacon'`), `handlers/newsletter.php` (`'newsletter'`), and `handlers/seller_link_booking.php` (`'seller_link'`, read-only pre-check + post-validation consume) use isolated rate-limit buckets so CTA beacons and newsletter opt-ins never block `lead_capture.php` (`'lead'`) bookings across single-session (`F12-T3-02`) or shared resort NAT public IPs (`F12-T3-06` — 7 distinct public-IP buckets `[204, 200, 200, 200, 200, 200, 200]`), and public brochure floods throttle at `[200, 429, 429, 429]` (`DEFECT-P2-12`, `F12-T2-10`).
- **Company Self-Phone, Newline/Digit-Bleed, Brochure Deposit Integrity & CSV/XLSX Formula Defense**:
  - `sc_crm_translit_digits()`, `sc_crm_strip_self_phones_from_text()`, `sc_crm_is_company_self_phone()` & `sc_crm_ingest_meta_dm_batch()` (`includes/omnichannel_crm.php`), `sc_erp_is_company_self_phone()` & expanded `$stripPhoneSql` (`'/'`, `'–'`, `'—'`, `"\u{00A0}"`) (`includes/erp_v3_extensions.php`), `lara_extract_email_lead_fields()` (`includes/lara_email_concierge.php` incl. `(?<![\p{L}\d])` word boundary against `"hotel"`, 8-lang unit/month & trailing `202\d(?:[\/.\-](?:0?[1-9]|1[0-2]))?` year trimming across `[:)/-年]`, line-start-anchored standalone `Lara – ...` signature & EN/DE Outlook separators, EOL-anchored quote-header colons `(?=\h*(?:\r?\n|\z))` across EN/DE/IT/FR/RU/PL, DE `<email>` and bare email bypass of the prose pronoun list & optional `(?:\r?\n\h*)?` before/after `\bschrieb\b`, `!?.`-excluded `Lara - ...` greeting guard adding `Concierge`, `{0,96}`, `\(?`/`\)?\.?` inside email branch, `\.(?=[\p{L}\p{N}]|\h*\|)` + trailing optional `(?:\b(?:Dept|Co|Inc|Ltd|Tel)\.)?`, and wrapped EN/IT/FR bare-email quote-header lookaheads; `DEFECT-P2-09`, `10`, `15`, `19`, `22`, `25`, `29`, `32`), and `\A...\z` `checkdate()` / 8-lang allowlist / unverified-deposit `OPEN_REST` / HTTP `422` validation in `handlers/seller_link_booking.php` (+ Iteration 10–12 RBAC, horizontal isolation, detach, atomic-ingest, overflow & state-transition closure across `handlers/omnichannel_crm_api.php`, `handlers/erp_api.php`, `includes/omnichannel_crm.php`, `includes/erp_v3_extensions.php`, and `includes/erp_v320_reservations_unification.php`: `SALES_REP`/`ONLINE_SELLER`/`lara.care`/`hossam.ads` blocked HTTP `403` on `update_stage`/`crm_update_stage`/`ingest_lead`/`crm_ingest_lead`/`mark_paid`/`crm_mark_paid` across all `PAID`/`PAID_COMPLETED`/`SETTLED`/`COMPLETED_SETTLED`/`CLOSED_WON` aliases and `final_paid_eur > 0`; `ONLINE_SELLER` horizontally scoped away from hotel sellers; `sc_crm_ingest_lead_unified()` pre-insert thread/contact/voucher ownership guards + nested-safe DB transaction preventing orphan PII rows & `linked_voucher_no` shadowing [`DEFECT-P2-35`]; `append_message`/`crm_append_message` `thread_id` & contact collision isolation; empty `"linked_voucher_no": ""` detach & `REJ-*` prefix reuse guards; `sc_erp_register_or_confirm_online_sale()` single & batch blocking `paid_amount > 0.5` on `REJECTED_TO_REST` [`422`]; `modify_voucher_settlement` entry-blocked (`403`) for `CUSTOMER_CARE`/`ONLINE_SELLER`/`MARKETING_DIRECTOR`, `CANCELLED` rejected (`422`), strict bounded integer/finite-money validation (`adults: 0..60`, `children: 0..40`, `infants: 0..20`, marine `0..99`, money `0..1e8`, EUR unit `0..1e6`, extra charge `[-1e8, 1e8]`, blocking `1e308` float/string/int64/`1e30`/`"1e0"` [`422`]), comparison-based `$modHasPriceOverride` (incl. `discount_currency` & `extra_charge_currency`), strict `JETTY_SUPERVISOR` allowlist (blocking discount metadata wipe, non-`SAFE_JETTY`, marine tampering & `safari_spec`/`excursion_items` [`403`]), `OPERATIONS_MANAGER` added to `$deskOnlySettle`, and `$modHasFinPerm` across all 8 financial mutation guards [`DEFECT-P2-33`, `DEFECT-P2-38`]; `update_reservation_full` removing `ops.view_manifests`, strict integer/finite-money/`checkdate()` validation (`422`), blocking edits to `CANCELLED` rows and any `booking_state`/`branch_code`/`booking_channel_mode`/`b2b_client_code`/`seller_username`/`supplier_code`/`trip`/`PAX`/`safari`/`attrs`/`trip_name`/`rest_collector_method` changes when `!$canEditFinance` (plus `executor`/`marine` for `SALES_REP`/`ONLINE_SELLER` and cross-seller `guest_phone` + embedded `guest_name` phone scan across all non-empty `referred_by_seller` rows [`403`]), guarding `sc_erp_quick_add_b2b_client()` and catalog recompute behind `$canEditFinance`, syncing `CANCELLED <-> EXECUTED` (`boarding_status`, `workflow_stage`, `cancelled_pax` TEXT `'1'` reset, `payment_status`) and `seller_commissions_ledger` (`source_channel` reuse, unconditional `UPDATE status` & stale/other-seller `DELETE` preventing duplicate rows on reassign), and requiring Treasury receipt or verified cash >= total before `PAID`/`EARNED_UNPAID` promotion [`DEFECT-P2-34`, `DEFECT-P2-36`, `DEFECT-P2-37`]; `seller_confirm_booking` `CANCELLED` guard [`422`], `send_guest_login_email` case-insensitive `UPPER(TRIM(voucher_no))`, `JSON_INVALID_UTF8_SUBSTITUTE` on CRM error outputs; `DEFECT-P2-17`, `18`, `20`, `23`, `27`, `30`, `31`, `32`, `33`, `34`, `35`, `36`, `37`, `38`).
  - Unified zero-side-effect `includes/csv_safety.php` (`sc_is_csv_formula()`) wired across **all 5 CSV writers (`17 CSV + 1 XLSX`, `18` calls / `19` incl. definition)** (`store_csv()` in `includes/lead_lib.php`, `GET /api/omnichannel-crm?action=export_oct&format=csv` in `handlers/omnichannel_crm_api.php`, all 13 `$csvSafe` / 51 `fputcsv(..., ',', '"', '')` exports in `handlers/erp_api.php`, `sc_erp_stream_csv()` in `includes/erp_db.php`, and `sc_si_safe_csv_cell()` / `inbox.export` in `includes/admin_api/api_settings_inbox.php`) **and reused inside `sc_erp_stream_xlsx()`** (`includes/erp_db.php`). Iteration 10 replaced the brittle invalid-UTF-8 Excel-grammar regex on lines `52–55` with the single-step root-cause invariant `preg_match('/\A' . $prefix . '[=+\-@\t\r]/u', $checkNoNul)` (`return $m2 !== 0;`, fail-closed on PCRE error, raw bytes untouched), neutralizing **all** invalid/truncated/over-range UTF-8 & invisible-prefix formula variants including all `challenger_9_1` (14) and `challenger_9_2` (8) live HTTP vectors (`\xC3-r1c1-1`, `\xC3-R1C1:R2C2+1`, `\xC3-R1C-1`, `\xC3-RC-1`, `\xC3-A:B-1`, `\xC3-Sheet1:Sheet3!A1`, `\xC3-A1 : B2 + 1`, `\xC3-A1:B2:C3+1`, `\xC3-MyRange#+1`, `\xC3-A1~B2+1`) while preserving all real valid-UTF-8 prose (`Caf\xE9-Bar`, `\xC3\xA9-mail`, `non-profit`, `\xC3\xA9=1+1`, `Alice`, `München-2027`, `القاهرة`, `'=1+1`) and numeric `-42.50` (`DEFECT-P2-11`, `14`, `16`, `21`, `24`, `28`, `31`; `F12-T2-07`, `F12-T3-07`).
  - `sea-college-erp-demo/index.html` wraps interpolated voucher/guest fields in `escHtml()` across `renderSales()`, `renderOps()`, and `renderJetty()` (`0` DOM XSS executions under Playwright Chromium).
- **Ephemeral State & Offline Safety**: Every run isolates `SC_CMS_STORAGE_DIR`, `SC_SECRETS_FILE`, `LEADS_STORAGE_DIR`, `GOOGLE_REVIEWS_CACHE_FILE`, and `SC_ERP_DB_PATH`; disables outbound auto-replies (`LARA_EMAIL_AUTOREPLY=0`, `LARA_WHATSAPP_AUTOREPLY=0`, `sendmail_path=/bin/true`); aborts external Playwright CDN requests; and uses an ephemeral loopback `_WebhookCaptureServer` (`127.0.0.1:<port>`) to verify Google Apps Script `CRM_WEBHOOK_URL` payloads.
- **Asset Build Parity Tooling**: `esbuild@0.28.2` is installed at `/home/antigravity/.local/esbuild-tool/node_modules/.bin/esbuild` (resolved automatically by `docs/build_perf_assets.py` `_LOCAL_ESB` for `F11-T1-03` 16-bundle byte-parity verification).

---

## Coverage Summary

### 1. Per-Tier Totals (`169` Tests + `264` Pre-Cutover Smoke Assertions)

| Tier | Scope | Suite Total (`F1`–`F12`) | `F1`–`F11` Existing | `F12` NY2027 & Lara Stage 1/2 (incl. Tier 5 Hardening) |
|---|---|---:|---:|---:|
| **Tier 1** | Happy Path, 8-Lang Routing, Seller Brochure, Concierge Brain, Schema/AEO & Asset Parity | **69** | 57 | 12 (`F12-T1-01`..`F12-T1-12`) |
| **Tier 2** | Boundary, CSRF/Origin/XSS/CSV-Injection/413/422 Security, Stage 2 `lara_only`, `360px` AR RTL | **68** | 55 | 13 (`F12-T2-01`..`F12-T2-13`) |
| **Tier 3** | Pairwise Cross-Feature Repricing (`€895`), Public-IP Rate Buckets, Meta->CRM RBAC & SQLite Migrations | **23** | 16 | 7 (`F12-T3-01`..`F12-T3-07`) |
| **Tier 4** | Multi-Step Real Playwright Chromium Desktop, Post-Epoch Rollover, Copy Guard Range & Mobile RTL | **9** | 6 | 3 (`F12-T4-01`..`F12-T4-03`) |
| **Total** | **Full 4-Tier Hermetic E2E Suite (`docs/e2e/run_e2e.py --all`)** | **169** | **134** | **35** |

*(Complemented by `docs/pre_cutover_check.sh`: **264** HTTP/SEO/NY2027/Lara-only routing checks.)*

### 2. Per-Feature Matrix (`F1`–`F12` × `T1`–`T4`)

| Suite Feature | Description | T1 | T2 | T3 | T4 | Total |
|---|---|---:|---:|---:|---:|---:|
| `F1` | Clean URLs, `.htaccess`/Router Parity, Redirects & File Guards | 5 | 5 | 0 | 0 | **10** |
| `F2` | Admin Auth, Stateless/Session CSRF, Brute-Force Lockout & CLI Rotation | 5 | 5 | 0 | 1 | **11** |
| `F3` | Dual-Persistence CMS (SQLite WAL + JSON), Cache Purge & Audit Log | 5 | 5 | 1 | 0 | **11** |
| `F4` | Catalog CRUD, Live Prices, Dive Calculator, Quiz & Combo Bundles | 5 | 5 | 3 | 1 | **14** |
| `F5` | Promo Banners, Guides CRUD & 8-Language Content/FAQ CMS | 5 | 5 | 3 | 0 | **13** |
| `F6` | Media WebP Upload, EXIF Rotation, Polyglot Strip & Fleet/Team Albums | 5 | 5 | 2 | 1 | **13** |
| `F7` | Reputation (`4.9★` / `3,270+` Floor), GBP/Tripadvisor & Hotel Pickup Zones | 5 | 5 | 2 | 1 | **13** |
| `F8` | Global Settings, Tracking Pixels, Secret Masking, Unified Inbox & `/app` | 5 | 5 | 2 | 1 | **13** |
| `F9` | 6-Step PADI Courses Journey & Combo Bundles Across 8 Languages | 6 | 5 | 0 | 0 | **11** |
| `F10` | Standalone `/faq` Hub, Course AEO/JSON-LD Schema, `#upgrades` & `llms.txt` | 6 | 5 | 3 | 1 | **15** |
| `F11` | PHP Lint, **16-Bundle Parity (`F11-T1-03`)**, Multi-Repo Cleanliness (`F11-T1-04`) & **16-Route CSP Sweep (`F11-T2-01`)** | 5 | 5 | 0 | 0 | **10** |
| `F12` | **New Year 2027 Theme & Campaign Hub (`/new-year-2027`) + Lara Stage 1/2 Omnichannel & Adversarial Suite** | 12 | 13 | 7 | 3 | **35** |
| **Total** | **All Registered Features (`F1`–`F12`)** | **69** | **68** | **23** | **9** | **169** |

---

## Feature Checklist

Mapping every `PROJECT.md § Feature Inventory` item (`1`–`12`) across Tiers 1–4 with full unambiguous test IDs:

| # | Feature (`PROJECT.md § Feature Inventory`) | Status | Tier 1 (Happy Path) | Tier 2 (Boundary / Security / RTL) | Tier 3 (Pairwise) | Tier 4 (Playwright E2E) |
|---:|---|:---:|---|---|---|---|
| 1 | NY2027 Global Theme & 8-Lang Sharm Branding (`/new-year-2027`, `/ny2027` 301s, `SpecialAnnouncement`/`FAQPage`/`Speakable`, `.ny2027-bar`, 9-item nav, AR `<bdi dir="ltr">`) | `[x]` | `F12-T1-01`, `F12-T1-02` | `F11-T2-01`, `F12-T2-06`, `F12-T2-09` | `F12-T3-04` | `F12-T4-01`, `F12-T4-02`, `F12-T4-03` |
| 2 | Core Theme: Fresh Starts & Resolutions (`dsd-quick-reef`, `check-dive`/`scuba-review`, `owd`, `/check-in` 60s readiness & upload guard) | `[x]` | `F12-T1-04`, `F12-T1-06` | `F12-T2-06`, `F12-T2-09` | `F12-T3-02`, `F12-T3-06` | `F12-T4-01`, `T4-S3` |
| 3 | Core Theme: 2026 Year-in-Review & Gratitude (`4.9★`, `3,270+`, Adopt the Blue, instructors preceding sales CTAs) | `[x]` | `F12-T1-03`, `F7-T1-01` | `F7-T2-01`, `F12-T2-06`, `F12-T2-11` | `T3-12` | `F12-T4-01`, `T4-S5` |
| 4 | Core Theme: Value & Smart Spending (`€0` deposit, genuine catalog `save` bundles, 0% fake discounts/strikethroughs) | `[x]` | `F12-T1-04`, `F4-T1-05` | `F4-T2-03`, `F12-T2-06` | `F12-T3-01`, `F12-T3-05`, `T3-02` | `F12-T4-01`, `F12-T4-03` |
| 5 | Element: Interactive Challenge, Poll & UGC (`@seacollege.diveclub`, `#SeaCollege2027`, `GET/POST /handlers/ny2027_engage.php`, 413/400/403/CSV safety) | `[x]` | `F12-T1-05`, `F12-T1-08`, `F12-T1-09` | `F12-T2-01`, `F12-T2-02`, `F12-T2-03`, `F12-T2-06`, `F12-T2-07`, `F12-T2-08` | `F12-T3-02`, `F12-T3-06` | `F12-T4-01` |
| 6 | Element: Curated "Start the Year Right" Starter Kits (4 `data/catalog.php`-backed kits, `[data-add-kit]` USD live sync & `€895` server repricing) | `[x]` | `F12-T1-05` | `F4-T2-03` | `F12-T3-01`, `F12-T3-05`, `T3-02` | `F12-T4-01`, `F12-T4-03` |
| 7 | Element: VIP & Post-Holiday Follow-Ups (loyalty `<6m` / `11th+ €30`, `vip_followup` 422 non-poisoned recovery + `newsletter.php` `ny2027_vip`) | `[x]` | `F12-T1-05`, `F12-T1-09` | `F12-T2-01`..`F12-T2-03`, `F12-T2-05`, `F12-T2-07`..`F12-T2-09` | `F12-T3-02`, `F12-T3-06` | `F12-T4-01` |
| 8 | Element: Ready-to-Share Social Assets & Countdowns (Cairo `2027` rollover, 5-way Copy Guard `Range` matrix, `1080×1350` EN/AR Canvas PNG) | `[x]` | `F12-T1-05` | `F11-T2-01`, `F12-T2-06` | `F12-T3-04` | `F12-T4-01`, `F12-T4-03` |
| 9 | Talk with Lara UI & Mobile / Beacon Polish (`#lara-drawer` 6 quick links, `topbar_lara`, `item.php` `.mobile-item-bar [data-lara-toggle]`, 18 `$keyPlacements` & 1s IP throttle) | `[x]` | `F12-T1-07`, `F12-T1-10` | `F12-T2-04`, `F12-T2-06`, `F12-T2-09` | `F12-T3-04`, `T3-15` | `F12-T4-01`, `F12-T4-02` |
| 10 | Stage 1/2 Coexistence & Bug Remediation (`SC_HAS_CMS_WA_OVERRIDE`, SQLite `lara.care`/`website.online`/`app_system_settings` migrations, self-phone guards, `seller_link_booking.php`, `lara_reviews_concierge.php`, zero Sayed leakage in `lara_only`) | `[x]` | `F12-T1-06`, `F12-T1-09`, `F12-T1-11`, `F12-T1-12`, `F8-T1-01` | `F12-T2-04`, `F12-T2-05`, `F12-T2-10`, `F12-T2-12`, `F12-T2-13` | `F12-T3-03`, `F12-T3-05`, `F12-T3-07`, `T3-14` | `F12-T4-01`, `F12-T4-02` |
| 11 | Lara Diving/Sharm/Seller Mastery, Email/Meta/CRM Gateways, Skills & Demo (`lara_concierge_brain.php` 23 null traps, `lara_email_concierge.php` 19-case precheck, `/webhooks/meta-inbox`, `/api/omnichannel-crm`, Apps Script `doPost()`, `.gemini/skills` & `sea-college-erp-demo`) | `[x]` | `F8-T1-05`, `F11-T1-04`, `F12-T1-06`, `F12-T1-11`, `F12-T1-12` | `F10-T2-05`, `F12-T2-05`, `F12-T2-11`..`F12-T2-13` | `F12-T3-03`, `F12-T3-07`, `T3-12`, `T3-16` | `T4-S6` |
| 12 | Perf Asset Rebuild (16 CSS/JS bundles), 18 Hadeer Banner Preservation, Independent 4-Tier E2E (`169/169`) + `pre_cutover_check.sh` (`264/264`) | `[x]` | `F11-T1-01`..`F11-T1-05`, `F12-T1-10` | `F11-T2-01`..`F11-T2-05`, `F12-T2-06` | `F12-T3-01`..`F12-T3-07` | `F12-T4-01`..`F12-T4-03` |

---

## Verified Run Results

### 1. Full 4-Tier Hermetic E2E Suite (`run_e2e.py --all`) — `2026-12-23` Gen-14 Lara-Only Cutover (`LARA_STAGE_MODE = 'lara_only'`, `LARA_RESERVATION_EMAIL = 'info@seacollegediveclub.com'`)
- **Full Suite Command**: `PYTHONDONTWRITEBYTECODE=1 LARA_EMAIL_AUTOREPLY=0 LARA_WHATSAPP_AUTOREPLY=0 python3 -B docs/e2e/run_e2e.py --all --json-out "$TMPDIR/e2e_report.json"`
- **Started / Completed (UTC)**: `2026-12-23T07:40:35Z` -> **`2026-12-23T07:45:07Z`** (**`271.51s`**, **single uninterrupted full run — zero retries, zero code edits during/after run**).
- **Overall Result**: **`OVERALL: ALL PASSED — 169 / 169 PASS` (`ASSERTION_FAIL = 0`, `HARNESS_ERROR = 0`)**
  - **Tier 1**: `69 / 69 PASS` (`0 FAIL`, `0 ERROR`) — incl. `F11-T1-03` (`1597ms`, 16/16 CSS/JS bundle byte-parity), `F12-T1-06` (`682ms`), `F12-T1-09` (`1499ms`), `F12-T1-11` (`2178ms`), `F12-T1-12` (`464ms`)
  - **Tier 2**: `68 / 68 PASS` (`0 FAIL`, `0 ERROR`) — incl. `F12-T2-04` (`558ms`), `F12-T2-05` (`2268ms`), `F12-T2-06` (`20560ms`, hardened with `e2e_router.php` `Connection: close` + `wait_until="load"`), `F12-T2-10` (`37842ms`), `F12-T2-11` (`242ms`), `F12-T2-12` (`555ms`), `F12-T2-13` (`771ms`)
  - **Tier 3**: `23 / 23 PASS` (`0 FAIL`, `0 ERROR`) — incl. `F12-T3-03` (`1345ms`), `F12-T3-04` (`351ms`), `F12-T3-07` (`14591ms`)
  - **Tier 4**: `9 / 9 PASS` (`0 FAIL`, `0 ERROR`) — incl. `F12-T4-01` (`5932ms`), `F12-T4-02` (`1394ms`), `F12-T4-03` (`3859ms`)
  - **Feature `F11`**: `10 / 10 PASS`; **Feature `F12`**: `35 / 35 PASS` (`T1 12/12`, `T2 13/13`, `T3 7/7`, `T4 3/3`).

### 2. Pre-Cutover Smoke Script, Static Lints, Frozen Specs & Hygiene (`2026-12-23T07:45:18Z`)
- **Pre-Cutover Smoke (`docs/pre_cutover_check.sh`)**: **`Summary: 264 passed, 0 failed` (exit code `0`)** completed `2026-12-23T07:45:18Z` against hermetic `$TMPDIR`-isolated `php -S 127.0.0.1:${PORT} -t . docs/dev_router.php` (defaults `LARA_STAGE_MODE=lara_only`, `LARA_RESERVATION_EMAIL=info@seacollegediveclub.com`, verifying zero `201114567886` or `reservation@seacollegediveclub.com` leaks on `/` or `/new-year-2027`).
- **PHP Syntax Lint (`php -l`)**: **`261 / 261` repository `.php` files checked, `0` errors**.
- **JavaScript Syntax (`node --check`)**: `assets/js/main.js`, `assets/js/admin_modules/settings_inbox.js`, `docs/apps_script_crm_webhook.js`, and `../sea-college-erp-demo/executive-report/app.js`: **`4 / 4 OK`**.
- **Python AST, JSON & Bash Syntax (bytecode-free)**: `python3 -B` `ast.parse()` on `docs/e2e/lib/f12_ny2027_lara.py` & `docs/build_hadeer_creatives.py` **`OK`** (zero `__pycache__`); `json.loads()` on `docs/Sea_College_Marketing_AI_Command_Center.ipynb` & `docs/sea_college_gemini_marketing_master_prompt.json` **`OK`**; `bash -n docs/pre_cutover_check.sh` **`OK`**.
- **Repository, Frozen-Spec & Hygiene**:
  - `includes/lara_concierge_brain.php` lines `59–135` SHA-256 verified unchanged (`3e86bc1319794e10feea7cbf54d6631c2c1f67d733b2c122e9e5e0d4a675448b`).
  - `PROJECT.md` (`f457e0bf2ce16beb4c2fe4dc6de5eb2215512e250bc8a9a721d3c23f0f9b5050`), `TEST_INFRA.md` (`d15469808493dcb5f151514a21c658dbe244403f74a993826b8427cf82c0ad84`), and `ORIGINAL_REQUEST.md` bytes `0..11840` (`a4fffec5a585c4b9cbe42e81405b1dd03151842cdb1a0244476eddd8dee41845`) verified unchanged.
  - `config/site_config.php` verified `LARA_STAGE_MODE = 'lara_only'` and `LARA_RESERVATION_EMAIL = 'info@seacollegediveclub.com'` on disk (`LEAD_NOTIFY_CC_EMAIL = ''`, `BUSINESS['phone_alt'] = []`, `BUSINESS['email_alt'] = ''`).
  - All 9 skills under `/home/antigravity/.gemini/skills/`, non-E2E `docs/`, `.env.template`, `includes/checkin_form.php`, and `sea-college-erp-demo` verified aligned with zero active `dual` / `reservation@` / `+201114567886` leaks.
  - `sea-college-website/storage/` verified clean (`git status -s storage/` empty; 6/6 Sentinel paths absent; `storage/erp/sea_college_bigdata.sqlite3` intact `3719168` bytes, SHA-256 `d3b8e2a974a3fd3d7b66c983bac66b8350df7e17a50877007432782305b707b0`, mtime `2026-12-23T07:34:15Z`, zero `-wal`/`-shm`); zero lingering `php -S` processes; `/home/antigravity/.gemini/jetski/scratch/teamwork_tmp/` empty; `/home/antigravity/.agents/teamwork/` contains only `.md` files (3 stray Dec 16 `probe.php` removed).
  - Hardcoded repo write removed from `docs/e2e/lib/tier1_f6_f11.py` (`F8-T1-04`); hermetic fallback guards present in `includes/admin_api/api_settings_inbox.php:352` and `includes/cms_bridge.php:3592`.
  - Prior `2026-12-23T04:00Z` run (`168/169` + `F12-T1-06` re-run) and Stage 1 (`dual`) baseline (`2026-12-22T23:26:43Z`) are superseded cleanly by this uninterrupted `2026-12-23T07:45Z` `169/169 PASS` run.
