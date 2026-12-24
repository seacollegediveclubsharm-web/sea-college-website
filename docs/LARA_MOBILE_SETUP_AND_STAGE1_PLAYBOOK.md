# Lara Mobile Phone Activation, App Ecosystem & Stage 1 → Stage 2 Transition Playbook

**Owner Persona:** Lara — Head of Customer Care, Diver Concierge & Reservations  
**Official Mobile / WhatsApp / Telegram:** `+20 10 3399 1525` (`+201033991525`)  
**Active Official Reservations Email:** `info@seacollegediveclub.com` *(kept active for now; `reservation@seacollegediveclub.com` reserved for future switch via `LARA_RESERVATION_EMAIL`)*  
**Optional Stage 1 Operations Backup (`dual` override only):** `+20 11 1456 7886` (`Eng. Sayed`)  
**Codebase Switch (`config/site_config.php`):** `LARA_STAGE_MODE = 'lara_only'` *(default active; set to `'dual'` only if coexistence is re-enabled)*

---

## 1. Stage 2 Active (`'lara_only'`) vs Optional Stage 1 (`'dual'`)
| Channel / Destination | Active (`'lara_only'` — Current Default) | Optional Coexistence (`'dual'`) |
|---|---|---|
| **Website UI ("Talk with Lara", Topbar, Footer, Contact, New Year 2027 Hub & Cards)** | Displays **Lara (`+20 10 3399 1525`, WhatsApp, Telegram, `info@seacollegediveclub.com`)** as the sole public contact | Adds Stage 1 Operations (`+20 11 1456 7886`) alongside Lara |
| **NY2027 Hub (`/new-year-2027` → `handlers/ny2027_engage.php`)** | Logs `poll_vote`, `challenge_submit`, and `vip_followup` to `ny2027_leads.csv` + `leads.csv` + Lead Sheet + ERP `lara.care` + emails `info@seacollegediveclub.com`; returns `lara_wa_url` only (`sayed_backup_wa_url` empty) | Same unified logging + CC's `SAYED_OFFICIAL_EMAIL` when distinct + returns `sayed_backup_wa_url` |
| **Reservation Confirmation Emails** | Sent solely to `LARA_RESERVATION_EMAIL` (`info@seacollegediveclub.com` for now) | Also CC's `SAYED_OFFICIAL_EMAIL` when distinct from `LEAD_NOTIFY_EMAIL` |
| **WhatsApp Cloud API Confirmations (`/check-in`)** | Pushes only to Lara (`201033991525`) | Pushes to **both** Lara (`201033991525`) and Sayed (`201114567886`) when configured |
| **Cloud ERP Mobile App (`/app`)** | Pushes to `lara.care` + displays **`📲 Lara`** button | Pushes alerts to `lara.care` + displays both **`📲 Lara`** and **`📲 Sayed`** 1-tap dispatch buttons |
| **Google Lead Sheet (`CRM_WEBHOOK_URL`)** | Logs **every** inquiry from Forms, NY2027 Challenge/VIP, Check-In, Meta DMs, Email, and Talk-with-Lara click beacons | Same continuous unified logging |

> **1-Line Future Email Switch:** When ready to activate `reservation@seacollegediveclub.com`, change `LARA_RESERVATION_EMAIL` (and `SMTP_USER` / `MAIL_FROM` in `config/secrets.php`) to `'reservation@seacollegediveclub.com'`. No template edits required.

---

## 2. Step-by-Step Phone Activation (`+201033991525`)

### A. SIM, Device & Security Hygiene
1. Insert the SIM for **`+20 10 3399 1525`** into Lara's dedicated smartphone.
2. Enable Screen Lock (PIN/Biometrics), Find My Device / Find My iPhone, and disable battery optimization for **WhatsApp Business**, **Meta Business Suite**, **Sea College ERP App**, and **Telegram**.
3. Save important internal contacts first: `Eng. Sayed Operations (+201114567886)`, `Sea College Jetty Dispatch`, `Master Admin`.

### B. WhatsApp Business App + Meta Business Suite Connection
> Because Meta Business Suite already powers Sea College Dive Club's Facebook Page, Instagram (`@seacollege.diveclub`), and website `/webhooks/meta-inbox` Cloud API, connect `+201033991525` cleanly:
1. Install **WhatsApp Business** from Google Play / App Store and verify **`+20 10 3399 1525`** via SMS/Call OTP.
2. Complete the **WhatsApp Business Profile**:
   - **Business Name:** `Sea College Dive Club — Reservations (Lara)`
   - **Category:** `Travel & Transportation / Diving Center`
   - **Description:** `Official PADI 5★ Dive Resort, Sharm El Sheikh · Happy New Year 2027! Diving, PADI Courses, Private Yachts & Snorkeling (€0 deposit).`
   - **Email:** `info@seacollegediveclub.com` *(reserved for future switch: `reservation@seacollegediveclub.com`)*
   - **Website:** `https://seacollegediveclub.com`
3. Install **Meta Business Suite** mobile app and sign in as Page Admin for **Sea College Dive Club**.
4. **Link WhatsApp +201033991525 in Meta Business Suite:**
   - Open *Meta Business Suite -> All Tools -> Business Settings / Accounts -> WhatsApp Accounts* (or Page Settings -> Linked Accounts -> WhatsApp).
   - Add `+201033991525` via **WhatsApp Business App Coexistence** (if keeping phone app active directly alongside Meta Business Suite unified inbox) OR add as an approved Cloud API phone number in the Meta App Dashboard.
   - **Optional `dual` Coexistence Note:** `+20 11 1456 7886` (Eng. Sayed) is retired from public/customer routing under `LARA_STAGE_MODE = 'lara_only'`, and can remain a backend Cloud API fallback only if needed during mailbox/phone transition.
   - Turn ON **Meta Business Suite Mobile Push Notifications** for: Facebook Page Messages, Instagram Direct DMs, Comments, and WhatsApp Inbox.
5. **Load WhatsApp Business Catalog (4 NY2027 Starter Kits + Flagship SKUs):**
   - Inside WhatsApp Business -> *Business tools -> Catalog -> Add new item*, publish verified EUR items matching `data/catalog.php` with canonical website URLs (`https://seacollegediveclub.com/...`):
     - `dsd-quick-reef`: **Quick Discover Scuba Diving — House Reef (`€30`)** (`/tours/quick-discover-scuba-diving-house-reef`)
     - `dsd-2-boat`: **Discover Scuba Diving — 2 Boat Dives (`€100`)** (`/tours/discover-scuba-diving-2-dives-boat-sharm`)
     - `dive-6`: **6 Dives Package — Ras Mohammed & Tiran (`€210`)** (`/tours/6-dives-package-sharm-el-sheikh`)
     - `bundle-mega`: **Mega Bundle — Open Water + Advanced (`€600`, Save `€90`)** (`/courses/mega-bundle-open-water-advanced-sharm`)
     - `snork-ras-adult`: **White Island & Ras Mohammed Boat Snorkeling (`€55` adult / `€30` child)** (`/tours/white-island-ras-mohammed-boat-trip`)
     - `private-1-5`: **Private Boat Charter 1–5 Guests (`€550`)** (`/tours/private-boat-charter-1-5-guests-sharm`)
   - Use WhatsApp **Opt-In VIP Broadcast Lists** strictly for guests who granted marketing consent (`consent_marketing = 1` via `/new-year-2027#vip` / `newsletter.php`) **AND** saved `+20 10 3399 1525` in their contacts.
6. **Activate Meta Business Suite Content Planner:**
   - Inside Meta Business Suite -> *Planner*, schedule New Year 2027 countdown cards, boat schedules, and guest `#SeaCollege2027` UGC Reels/Stories across **Facebook Page (`114089131683616`)** and **Instagram (`@seacollege.diveclub`)**.

### C. Official Reservations Email (`info@seacollegediveclub.com` Active; `reservation@` Reserved)
1. **Current Active Mailbox (`info@seacollegediveclub.com`):**
   - Keep **`info@seacollegediveclub.com`** active as `LARA_RESERVATION_EMAIL`, `LEAD_NOTIFY_EMAIL`, and `SMTP_USER` / `MAIL_FROM` for now.
   - When ready later, create **`reservation@seacollegediveclub.com`** in Hostinger hPanel -> *Emails -> Email Accounts* and switch `LARA_RESERVATION_EMAIL` (1 line).
2. **Add to Lara's Smartphone (Gmail App / Apple Mail / Spark / Outlook):**
   - **IMAP Incoming Server:** `imap.hostinger.com` · Port `993` · SSL/TLS
   - **SMTP Outgoing Server:** `smtp.hostinger.com` · Port `465` · SSL/TLS (or `587` STARTTLS)
   - **Username:** `info@seacollegediveclub.com` *(switch to `reservation@seacollegediveclub.com` when activated)*
3. **Server Auto-Responder Sync (`secrets.php`):**
   - Today (`lara_only` + `info@`), PHP website notifications and `lara_email_cron.php` use `info@seacollegediveclub.com` cleanly with no duplicate CC when `SAYED_OFFICIAL_EMAIL === LEAD_NOTIFY_EMAIL`.
   - When ready for `reservation@seacollegediveclub.com` later, update `LARA_RESERVATION_EMAIL` plus `SMTP_USER` / `SMTP_PASS` / `MAIL_FROM` in `config/secrets.php`.

### D. Sea College Cloud ERP Mobile App (`/app` & Android APK)
1. On Lara's phone, install either:
   - **Android Native APK:** Download `https://seacollegediveclub.com/downloads/sea-college-erp.apk`, OR
   - **iOS / Android PWA:** Open `https://seacollegediveclub.com/app` in Safari/Chrome and tap *Add to Home Screen*.
2. Sign in using Lara's provisioned ERP account:
   - **Username:** `lara.care` *(role: Reservations / Customer Care)*
   - Reset/set a private staff password on first login via Master Admin (`admin`) in ERP Settings -> Staff Accounts.
3. **Why it matters:** Every Website Form submission, `/check-in`, and Meta Webhook inquiry triggers an **in-app alert for `lara.care`** and shows a 1-tap **`📲 Lara`** WhatsApp confirmation button directly on each lead row *(while `dual` mode optionally adds `📲 Sayed`)*.

### E. Telegram Business (`+201033991525` → `https://t.me/+201033991525`)
> High-value Russian (`ru`), Polish (`pl`), German (`de`), and IT/international divers frequently prefer Telegram when roaming in Egypt.
1. Install **Telegram** on Lara's phone and register using **`+20 10 3399 1525`**.
2. Set Public Profile:
   - **Name:** `Lara · Sea College Dive Club`
   - **Bio:** `PADI 5★ Sharm El Sheikh 🤿 Official Concierge · WhatsApp +20 10 3399 1525 · info@seacollegediveclub.com`
   - Enable **Privacy -> Phone Number -> Find me by phone number: Everybody** (required so `https://t.me/+201033991525` links on the website open her chat directly!).
   - *(Optional)* Claim a matching Telegram username like `@SeaCollegeLara` and subscribe to Telegram Business for away messages and Quick Replies.

### F. Google Business Profile App / Google Maps (`+20 10 3399 1525`)
> **Warning — Avoid Suspension:** Changing the **primary** phone number + website + email simultaneously on an active 4.9★ Google Business Profile (`Place ID: ChIJ75cBQp5LUxQRMjrNYQx93g0`) can trigger an automated re-verification video check! Follow this safe 2-step sequence:
1. **Step 1 (Safe Addition if not yet added):**
   - Open Google Search / Maps logged in as the GBP Manager (or Google Business Profile app) -> *Edit Profile -> Contact -> Phone numbers*.
   - Add **`+20 10 3399 1525`** as **Additional Phone** first if `+20 11 1456 7886` is still listed as Primary.
2. **Step 2 (Cutover to Lara Primary):**
   - Swap **`+20 10 3399 1525`** to **Primary Phone** (keep `+20 11 1456 7886` as Secondary briefly, then remove secondary once verified live).
   - Enable Google Business Profile notifications so Lara answers Maps Q&A and messages immediately.

---

## 3. Recommended Integrated Mobile Applications for Lara's Smartphone

Install and organize these apps into two folders on Lara's phone home screen so every inquiry from any platform flows smoothly to conversion:

### Folder 1: Inbox, Sales & Booking Operations (Core Daily Stack)
| Mobile App | Role in Sea College Ecosystem | Priority |
|---|---|---|
| **WhatsApp Business** | Primary concierge & booking phone (`+201033991525`), **WhatsApp Business Catalog** (4 NY2027 Starter Kits + flagship SKUs), **Opt-In VIP Broadcast Lists** (`consent_marketing = 1` + saved contact), Quick Replies, Labels (`New Lead`, `Quoted`, `Pending Check-In`, `Confirmed`, `Paid`) | Must-Have |
| **Meta Business Suite (Inbox + Content Planner)** | Unified Facebook Page (`114089131683616`) & Instagram (`@seacollege.diveclub`) DMs, story replies, comment moderation, plus **Content Planner** for scheduling NY2027 countdowns & Reels | Must-Have |
| **Sea College ERP App (`/app` / APK)** | Live dashboard (`lara.care`), push alerts on Website, `/new-year-2027`, `/check-in` & Meta leads, pickup scheduling, 1-tap `📲 Lara` confirmation dispatch *(📲 Sayed in optional `dual` mode)* | Must-Have |
| **Hostinger Mail / Gmail / Outlook** | Live handling of `info@seacollegediveclub.com` (`imap.hostinger.com:993` / `smtp.hostinger.com:465`; `reservation@` reserved for future switch) for custom quotes, VIP follow-ups, yacht charters & B2B inquiries | Must-Have |
| **Telegram** | Direct high-converting channel (`t.me/+201033991525`) for Russian, Eastern European, and roaming guests | Must-Have |
| **Google Sheets** | Instant mobile access to Sea College's live CRM Lead Sheet (`1ItvQGWnrHwnSbyGDoGNtV2CkVwNJXIyU_aaIFxIOGbc`), updating lead status & `Final_Paid_EUR` for Hossam | Must-Have |
| **Google Maps / GBP Manager** | Answering Google Maps Q&A, monitoring Place Reviews (`ChIJ75cBQp5LUxQRMjrNYQx93g0`), updating holiday hours | Must-Have |

### Folder 2: Diving Intelligence, Weather, Creative UGC & Monitoring Stack
| Mobile App | Why Lara Uses It With Guests & Team | Priority |
|---|---|---|
| **Instagram Edits / CapCut** | Save, trim & caption guest `#SeaCollege2027` UGC reels & stories (`9:16` safe zones, 8-lang/Arabic RTL captions) for fast reposting alongside Hadeer's `/creatives` assets | High |
| **PADI App & PADI Pro Check** | Verify eLearning statuses, check diver certification cards cleanly when photos are blurry, verify PADI course standards | High |
| **Windy.com / Windguru** | Check real-time **Tiran Strait & Ras Mohammed marine wind knots/swell** so Lara proactively reassures anxious yacht guests or coordinates Captain reschedules early | High |
| **DeepL / Google Translate** | Camera/voice fallback sanity check for niche idioms alongside native AI across `en/ar/ru/it/pl/de/fr/zh` | High |
| **Google Ads & Google Analytics (GA4) Mobile Apps (Strict Read-Only Monitoring)** | Read-only monitoring of `AW-16728866067` (`365-126-5545`) & `G-99528RZN9Z` (`ny2027_*` events, language spikes) to alert Hossam on demand surges — **never modify campaigns or bids** | Medium |
| **Tripadvisor Owner & Viator Supplier** | Catch Tripadvisor/OTA DMs and direct review alerts (`d26104236`) immediately | Medium |
| **Canva Mobile** | Send quick branded visual flyers, New Year 2027 promos, and boat spec cards (*M/Y Oceano*, *Nizar*, *Omar 4*) straight from Hadeer's shared brand folders | Medium |
| **Google Authenticator** | Mandatory 2FA security codes for Meta Business Suite, Hostinger, Google Workspace, and Telegram Business | Must-Have |

---

## 4. WhatsApp Business Quick Replies to Pre-Load on `+201033991525`
Pre-save these shortcuts inside WhatsApp Business (*Settings -> Business tools -> Quick replies*):
- `/ny2027` -> Template 10 New Year 2027 Sharm welcome + `https://seacollegediveclub.com/new-year-2027` (plus `/ar/`, `/ru/`, `/it/`, `/pl/`, `/de/`, `/fr/`, `/zh/` variants) & `€0` online deposit clarity.
- `/kits` -> Summary of our 4 curated NY2027 "Start the Year Right" Starter Kits (`dsd-quick-reef` `€30`, `dsd-2-boat` `€100`, `dive-6` `€210`, `bundle-mega` `€600` Save `€90`, `snork-ras-adult` `€55`/`€30`) linking `https://seacollegediveclub.com/new-year-2027#kits`.
- `/vip` -> Template 11 Returning Diver & VIP smart-spending note (`<6m` skip `€25` check dive via `/check-in`, `11th+` dive `€30`, Course Saver Bundles, Q1 priority) linking `https://seacollegediveclub.com/new-year-2027#vip` *(consent-gated only)*.
- `/challenge` -> NY2027 Resolution Poll & Challenge invite linking `https://seacollegediveclub.com/new-year-2027#challenge` (`#SeaCollege2027`).
- `/social` -> Ready-to-share captions & official tags (`@seacollege.diveclub` IG/YouTube with dot; `@seacollegediveclub` TikTok & Facebook without dot; `#SeaCollege2027`) + zero-incentive review compliance reminder.
- `/checkin` -> `Please complete our 60-second Coastguard & gear size form here so our boat team prepares your tank & wetsuit: https://seacollegediveclub.com/check-in`
- `/pickup` -> `Your hotel pickup is waiting outside the main hotel gate by the main road at the exact morning time we confirm at 16:30 the afternoon before. Complimentary A/C return transfer is included!`
- `/pay` -> `All official prices are set in EUR (€0 online deposit). You pay on dive morning at reception or to our boat manager in EUR, USD, GBP, or EGP (cash or card) at that day's official bank rate.`
- `/boats` -> `Here is our fleet gallery (*M/Y Oceano*, *M/Y Nizar*, *M/Y Omar 4*) + boat specs: https://seacollegediveclub.com/gallery`

---

## 5. NY2027 Campaign Daily Operations & Guest UGC Repost SOP

### A. Handling `/new-year-2027` Leads (`handlers/ny2027_engage.php`)
1. Every `challenge_submit` (with contact/goal note) and `vip_followup` submission writes automatically to `storage/ny2027_leads.csv`, `storage/leads.csv`, Google Lead Sheet (`CRM_WEBHOOK_URL`), Cloud ERP (`website_leads_crm` + push alert to `lara.care`), and emails `LARA_RESERVATION_EMAIL` (`info@seacollegediveclub.com` active for now).
2. **<5-Minute Reply Ritual:** Open the lead alert in ERP `/app` (`lara.care`) or Hostinger Mail, inspect their selected `goal_id` (`first_breath`, `zero_to_30m`, `tiran_wrecks`, `family_yacht`) and language, and respond using **Template 12** (Challenge/Poll) or **Template 11** (VIP Follow-Up) in their native language.
3. Keep `GA4` / `Google Ads` mobile apps strictly **read-only** to watch which of the 8 languages (`en/ru/it/pl/de/fr/ar/zh`) spikes on `ny2027_*` events and alert Hossam.

### B. Opt-In VIP Broadcast List Rules (WhatsApp Compliance)
- Only add a contact to a WhatsApp Business Broadcast List if:
  1. They explicitly opted in (`consent_marketing = 1` from `/new-year-2027#vip`, `newsletter.php`, or `/check-in`), **AND**
  2. They have saved **`+20 10 3399 1525`** in their phone contacts (otherwise WhatsApp silently drops broadcast delivery).
- Always offer an effortless opt-out (`"Reply STOP anytime"`), maintain `0%` fake discounts, and never bundle gifts/discounts with review invitations.

### C. 4-Step Guest `#SeaCollege2027` UGC Repost SOP
1. **Ask Permission First:** Reply in native language (Template 12) thanking the diver for tagging `@seacollege.diveclub` / `@seacollegediveclub` (`#SeaCollege2027`) and requesting explicit permission to repost.
2. **Edit & Caption (`IG Edits` / `CapCut`):** Keep overlays inside the `9:16` safe zone (`x: 80..920`, `y: 260..1500`); for Arabic clips enforce RTL, `Cairo`/`Tajawal`, `letter-spacing: 0`, and `<bdi>` around EUR prices/handles.
3. **Schedule (`Meta Business Suite Content Planner`):** Queue Stories/Reels cross-posting on FB Page `114089131683616` and IG `@seacollege.diveclub`, coordinating hero visuals with Hadeer (`/creatives`).
4. **Credit & Convert:** Credit the guest's handle prominently and link `https://seacollegediveclub.com[/<lang>]/new-year-2027` in Stories/bio.

---

## 6. Stage 2 Cutover Status (`lara_only` Active; Future Email Switch Checklist)

`LARA_STAGE_MODE = 'lara_only'` is now **ACTIVE** as the codebase default, keeping **`info@seacollegediveclub.com`** as the active official email for now:
1. **Codebase Mode (`config/site_config.php`) — DONE:**
   - `LARA_STAGE_MODE` defaults to `'lara_only'` and `LARA_RESERVATION_EMAIL` defaults to `'info@seacollegediveclub.com'`.
   - Verify `WHATSAPP_NUMBER` resolves to `201033991525` (`SC_HAS_CMS_WA_OVERRIDE` remains `false` when using Lara's default number).
2. **Optional Future Mailbox Cutover (`reservation@seacollegediveclub.com`):**
   - When ready later, create the mailbox in Hostinger and update `LARA_RESERVATION_EMAIL`, `SMTP_USER`, `SMTP_PASS`, and `MAIL_FROM` in `config/secrets.php` (1-line config change).
3. **Swap Google Business Profile (`Place ID ChIJ75cBQp5LUxQRMjrNYQx93g0`) Primary Phone:**
   - In GBP Manager, promote **`+20 10 3399 1525`** to **Primary Phone** (after it has sat cleanly as Additional Phone), then remove `+20 11 1456 7886` once verified live.
4. **Confirm Meta Business Suite, WABA & Paid Ads Routing:**
   - Verify `META_WABA_ID` (`1838209064064576`), `META_WABA_PHONE_ID` (`1596950653490892`), `/webhooks/meta-inbox`, and `docs/meta_ads_campaigns.php` (`WHATSAPP_NUMBER`) route exclusively to `+201033991525`.
5. **Run Automated Verification:**
   - Execute `bash docs/pre_cutover_check.sh https://seacollegediveclub.com` (defaults to `lara_only` + `info@seacollegediveclub.com`) confirming neither `201114567886` nor `reservation@seacollegediveclub.com` appears on public pages.
