<?php
/**
 * Sea College Dive Club — Admin CMS Tab: Global Settings, Ad Pixels, Masked Secrets,
 * Unified Leads/Check-Ins/WhatsApp/Lara Inbox & Cloud ERP Link (`includes/admin_modules/tab_settings_inbox.php`).
 */
declare(strict_types=1);

if (!defined('ROOT_DIR')) {
    http_response_code(403);
    exit('Forbidden');
}
?>
<!-- Prominent Direct Handoff to Unified Cloud ERP (/app -> erp-app.php) -->
<div class="adm-card adm-quick-card--erp" style="display:flex;align-items:center;justify-content:space-between;gap:14px;flex-wrap:wrap;">
  <div>
    <span class="adm-badge adm-badge--emerald">🚀 Connected Cloud ERP &amp; Operations Platform</span>
    <h2 class="adm-card__title adm-mt-sm">Sea College Unified ERP Workspace (<code>/app</code>)</h2>
    <p class="adm-card__sub">Jump directly to Boats &amp; Manifests, Reservations, Jetty Gear, Multi-Currency Cashier, Accounting &amp; 18-Seller Commissions.</p>
  </div>
  <div class="adm-actions">
    <a href="/app" class="adm-btn adm-btn--emerald">🚀 Launch Unified ERP (/app) →</a>
  </div>
</div>

<div class="adm-subtabs" role="tablist" aria-label="Settings & Inbox Sections" id="sinb-subtabs">
  <button type="button" class="adm-subtab is-active" data-sinb-subtab="inbox">📥 Unified Leads &amp; Concierge Inbox</button>
  <button type="button" class="adm-subtab" data-sinb-subtab="general">🏢 NAP Contact, Social &amp; Currencies</button>
  <button type="button" class="adm-subtab" data-sinb-subtab="pixels">📈 Google / Meta / TikTok Pixels &amp; GTG</button>
  <button type="button" class="adm-subtab" data-sinb-subtab="secrets">🔐 Masked API Secrets Vault (<code>secrets.php</code>)</button>
</div>

<!-- Pane 1: Unified Leads, Diver Check-Ins, WhatsApp Clicks & Lara Concierge Inbox -->
<div data-sinb-pane="inbox">
  <div class="adm-kpi-grid">
    <article class="adm-kpi-card">
      <span class="adm-kpi-label">📋 Website Booking Leads</span>
      <strong class="adm-kpi-val adm-num" id="sinb-cnt-leads">0</strong>
      <span class="adm-kpi-sub"><code>leads.csv</code> + ERP Warehouse</span>
    </article>
    <article class="adm-kpi-card">
      <span class="adm-kpi-label">🤿 Diver Pre-Arrival Check-Ins</span>
      <strong class="adm-kpi-val adm-num" id="sinb-cnt-checkins">0</strong>
      <span class="adm-kpi-sub"><code>diver_checkins.csv</code></span>
    </article>
    <article class="adm-kpi-card">
      <span class="adm-kpi-label">💬 WhatsApp &amp; Call Beacons</span>
      <strong class="adm-kpi-val adm-num" id="sinb-cnt-wa">0</strong>
      <span class="adm-kpi-sub">Attributed GCLID / FBCLID clicks</span>
    </article>
    <article class="adm-kpi-card">
      <span class="adm-kpi-label">🤖 Lara Concierge Logs</span>
      <strong class="adm-kpi-val adm-num" id="sinb-cnt-lara">0</strong>
      <span class="adm-kpi-sub">Meta WABA &amp; Email JSONL</span>
    </article>
  </div>

  <div class="adm-card">
    <div class="adm-card__head adm-card__head--between">
      <div class="adm-actions" id="sinb-channel-tabs">
        <button type="button" class="adm-btn adm-btn--cyan adm-btn--sm" data-sinb-channel="leads">📋 Booking Leads</button>
        <button type="button" class="adm-btn adm-btn--ghost adm-btn--sm" data-sinb-channel="checkins">🤿 Diver Check-Ins</button>
        <button type="button" class="adm-btn adm-btn--ghost adm-btn--sm" data-sinb-channel="wa_clicks">💬 WhatsApp Clicks</button>
        <button type="button" class="adm-btn adm-btn--ghost adm-btn--sm" data-sinb-channel="lara">🤖 Lara Inbox</button>
      </div>
      <div class="adm-actions">
        <button type="button" id="sinb-btn-refresh-inbox" class="adm-btn adm-btn--ghost adm-btn--sm">↻ Refresh</button>
        <a id="sinb-btn-export-csv" href="/handlers/admin_api.php?action=inbox.export&amp;channel=leads" class="adm-btn adm-btn--emerald adm-btn--sm">⬇ Export Formula-Safe CSV</a>
      </div>
    </div>

    <div class="adm-toolbar">
      <input type="search" id="sinb-inbox-search" class="adm-input" placeholder="Search guest name, phone, email, hotel, item ID, or language...">
    </div>

    <div class="adm-table-wrap" style="max-height:60vh;overflow-y:auto;">
      <table class="adm-table" id="sinb-inbox-table">
        <thead id="sinb-inbox-thead"></thead>
        <tbody id="sinb-inbox-tbody">
          <tr><td colspan="6" class="adm-muted">Loading unified inbox…</td></tr>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Pane 2: Global NAP Contact, Social Links & Currency Switcher Rates -->
<div data-sinb-pane="general" hidden>
  <form id="sinb-general-form" novalidate>
    <div class="adm-card">
      <div class="adm-card__head adm-card__head--between">
        <div>
          <h2 class="adm-card__title">🏢 Business NAP (Name, Address, Phone), WhatsApp &amp; Maps</h2>
          <p class="adm-card__sub">Synchronized sitewide across header, footer, WhatsApp CTAs, Contact page, and <code>LocalBusiness</code> JSON-LD.</p>
        </div>
        <button type="submit" class="adm-btn adm-btn--cyan adm-btn--sm" data-action="settings.save">💾 Save NAP &amp; Currencies</button>
      </div>

      <div class="adm-form-grid">
        <div class="adm-field">
          <label class="adm-label" for="sinb-site-name">Site / Brand Name</label>
          <input type="text" id="sinb-site-name" class="adm-input">
        </div>
        <div class="adm-field">
          <label class="adm-label" for="sinb-wa-number">WhatsApp Number (Digits Only, e.g. <code>201033991525</code>)</label>
          <input type="text" id="sinb-wa-number" class="adm-input adm-num" dir="ltr">
        </div>
        <div class="adm-field">
          <label class="adm-label" for="sinb-biz-phone">Primary Phone (E.164)</label>
          <input type="text" id="sinb-biz-phone" class="adm-input adm-num" dir="ltr">
        </div>
        <div class="adm-field">
          <label class="adm-label" for="sinb-biz-phone-disp">Phone Display Label</label>
          <input type="text" id="sinb-biz-phone-disp" class="adm-input" dir="ltr">
        </div>
        <div class="adm-field">
          <label class="adm-label" for="sinb-biz-email">Public Contact Email</label>
          <input type="email" id="sinb-biz-email" class="adm-input" dir="ltr">
        </div>
        <div class="adm-field">
          <label class="adm-label" for="sinb-lead-email">Lead Notification Recipient Email</label>
          <input type="email" id="sinb-lead-email" class="adm-input" dir="ltr">
        </div>
        <div class="adm-field">
          <label class="adm-label" for="sinb-lead-cc-email">Lead Notification CC Email (Stage 1 Backup)</label>
          <input type="email" id="sinb-lead-cc-email" class="adm-input" dir="ltr" placeholder="info@seacollegediveclub.com (leave blank to disable CC)">
        </div>
        <div class="adm-field">
          <label class="adm-label" for="sinb-lara-stage">Lara Stage Mode (<code>dual</code> = Coexistence / <code>lara_only</code> = Cutover)</label>
          <select id="sinb-lara-stage" class="adm-input">
            <option value="dual">Stage 1: Dual Coexistence (Lara + Eng. Sayed)</option>
            <option value="lara_only">Stage 2: Lara Only (Full Cutover)</option>
          </select>
        </div>
        <div class="adm-field adm-field--full">
          <label class="adm-label" for="sinb-biz-street">Physical Dive Center Street Address</label>
          <input type="text" id="sinb-biz-street" class="adm-input">
        </div>
        <div class="adm-field">
          <label class="adm-label" for="sinb-biz-city">City</label>
          <input type="text" id="sinb-biz-city" class="adm-input">
        </div>
        <div class="adm-field">
          <label class="adm-label" for="sinb-biz-hours-disp">Opening Hours Display</label>
          <input type="text" id="sinb-biz-hours-disp" class="adm-input">
        </div>
        <div class="adm-field">
          <label class="adm-label" for="sinb-maps-url">Google Maps Share URL</label>
          <input type="url" id="sinb-maps-url" class="adm-input" dir="ltr">
        </div>
        <div class="adm-field">
          <label class="adm-label" for="sinb-place-id">Google Place ID</label>
          <input type="text" id="sinb-place-id" class="adm-input" dir="ltr">
        </div>
      </div>
    </div>

    <div class="adm-grid-2">
      <div class="adm-card">
        <h3 class="adm-card__title">🌐 Social Profile Links</h3>
        <div class="adm-field adm-mt-sm">
          <label class="adm-label" for="sinb-soc-ig">Instagram URL</label>
          <input type="url" id="sinb-soc-ig" class="adm-input" dir="ltr">
        </div>
        <div class="adm-field">
          <label class="adm-label" for="sinb-soc-fb">Facebook URL</label>
          <input type="url" id="sinb-soc-fb" class="adm-input" dir="ltr">
        </div>
        <div class="adm-field">
          <label class="adm-label" for="sinb-soc-yt">YouTube URL</label>
          <input type="url" id="sinb-soc-yt" class="adm-input" dir="ltr">
        </div>
        <div class="adm-field">
          <label class="adm-label" for="sinb-soc-tt">TikTok URL</label>
          <input type="url" id="sinb-soc-tt" class="adm-input" dir="ltr">
        </div>
        <div class="adm-field">
          <label class="adm-label" for="sinb-soc-tg">Telegram URL</label>
          <input type="url" id="sinb-soc-tg" class="adm-input" dir="ltr">
        </div>
        <div class="adm-field">
          <label class="adm-label" for="sinb-soc-ta">Tripadvisor URL</label>
          <input type="url" id="sinb-soc-ta" class="adm-input" dir="ltr">
        </div>
      </div>

      <div class="adm-card">
        <h3 class="adm-card__title">💶 Display Currency Conversion Rates (<code>EUR = 1.0</code> Locked)</h3>
        <p class="adm-card__sub">Used by the header currency switcher across all pages (checkout remains locked in EUR).</p>
        <div class="adm-form-grid adm-mt-sm">
          <div class="adm-field">
            <label class="adm-label" for="sinb-cur-eur">EUR (€ Base — Locked)</label>
            <input type="number" id="sinb-cur-eur" class="adm-input adm-num" value="1" disabled>
          </div>
          <div class="adm-field">
            <label class="adm-label" for="sinb-cur-usd">USD ($)</label>
            <input type="number" id="sinb-cur-usd" class="adm-input adm-num" step="0.01" min="0.01">
          </div>
          <div class="adm-field">
            <label class="adm-label" for="sinb-cur-gbp">GBP (£)</label>
            <input type="number" id="sinb-cur-gbp" class="adm-input adm-num" step="0.01" min="0.01">
          </div>
          <div class="adm-field">
            <label class="adm-label" for="sinb-cur-egp">EGP (E£)</label>
            <input type="number" id="sinb-cur-egp" class="adm-input adm-num" step="0.1" min="0.01">
          </div>
          <div class="adm-field">
            <label class="adm-label" for="sinb-cur-pln">PLN (zł)</label>
            <input type="number" id="sinb-cur-pln" class="adm-input adm-num" step="0.01" min="0.01">
          </div>
          <div class="adm-field">
            <label class="adm-label" for="sinb-cur-aed">AED (د.إ)</label>
            <input type="number" id="sinb-cur-aed" class="adm-input adm-num" step="0.01" min="0.01">
          </div>
          <div class="adm-field">
            <label class="adm-label" for="sinb-cur-sar">SAR (ر.س)</label>
            <input type="number" id="sinb-cur-sar" class="adm-input adm-num" step="0.01" min="0.01">
          </div>
          <div class="adm-field">
            <label class="adm-label" for="sinb-cur-cny">CNY (¥)</label>
            <input type="number" id="sinb-cur-cny" class="adm-input adm-num" step="0.01" min="0.01">
          </div>
        </div>
      </div>
    </div>
  </form>
</div>

<!-- Pane 3: Analytics, Ad Pixels, Consent Mode v2 & First-Party GTG -->
<div data-sinb-pane="pixels" hidden>
  <form id="sinb-pixels-form" class="adm-card" novalidate>
    <div class="adm-card__head adm-card__head--between">
      <div>
        <h2 class="adm-card__title">📈 Google Tag Gateway, GA4, Google Ads, Meta, TikTok &amp; CRM Webhook</h2>
        <p class="adm-card__sub">Empty ID or unchecked toggle disables script injection cleanly without code edits.</p>
      </div>
      <button type="submit" class="adm-btn adm-btn--cyan adm-btn--sm">💾 Save Pixels &amp; Tracking</button>
    </div>

    <div class="adm-form-grid">
      <div class="adm-field">
        <label class="adm-label" for="sinb-gtm-id">Google Tag Manager ID (<code>GTM-XXXX</code>)</label>
        <input type="text" id="sinb-gtm-id" class="adm-input" dir="ltr">
      </div>
      <div class="adm-field">
        <label class="adm-label" for="sinb-ga4-id">GA4 Measurement ID (<code>G-XXXX</code>)</label>
        <input type="text" id="sinb-ga4-id" class="adm-input" dir="ltr">
      </div>
      <div class="adm-field">
        <label class="adm-label" for="sinb-gads-id">Google Ads Conversion ID (<code>AW-XXXX</code>)</label>
        <input type="text" id="sinb-gads-id" class="adm-input" dir="ltr">
      </div>
      <div class="adm-field">
        <label class="adm-label" for="sinb-gads-lead">Google Ads Lead Label</label>
        <input type="text" id="sinb-gads-lead" class="adm-input" dir="ltr">
      </div>
      <div class="adm-field">
        <label class="adm-label" for="sinb-gads-wa">Google Ads WhatsApp Label</label>
        <input type="text" id="sinb-gads-wa" class="adm-input" dir="ltr">
      </div>
      <div class="adm-field">
        <label class="adm-label" for="sinb-gads-call">Google Ads Call Label</label>
        <input type="text" id="sinb-gads-call" class="adm-input" dir="ltr">
      </div>
      <div class="adm-field">
        <label class="adm-label" for="sinb-meta-pixel">Meta Pixel ID</label>
        <input type="text" id="sinb-meta-pixel" class="adm-input" dir="ltr">
      </div>
      <div class="adm-field">
        <label class="adm-label" for="sinb-meta-cat">Meta Catalog ID</label>
        <input type="text" id="sinb-meta-cat" class="adm-input" dir="ltr">
      </div>
      <div class="adm-field">
        <label class="adm-label" for="sinb-tiktok-pixel">TikTok Pixel ID</label>
        <input type="text" id="sinb-tiktok-pixel" class="adm-input" dir="ltr">
      </div>
      <div class="adm-field">
        <label class="adm-label" for="sinb-uet-id">Microsoft UET Tag ID</label>
        <input type="text" id="sinb-uet-id" class="adm-input" dir="ltr">
      </div>
      <div class="adm-field">
        <label class="adm-label" for="sinb-linkedin-id">LinkedIn Partner ID</label>
        <input type="text" id="sinb-linkedin-id" class="adm-input" dir="ltr">
      </div>
      <div class="adm-field">
        <label class="adm-label" for="sinb-crm-webhook">Google Sheets CRM Webhook URL</label>
        <input type="url" id="sinb-crm-webhook" class="adm-input" dir="ltr">
      </div>
    </div>

    <div class="adm-grid-2 adm-mt-sm">
      <label class="adm-checkbox"><input type="checkbox" id="sinb-gtg-enabled"> <span><strong>First-Party Google Tag Gateway (<code>/s-tm</code>, <code>/s-aw</code>)</strong></span></label>
      <label class="adm-checkbox"><input type="checkbox" id="sinb-ga4-via-gtm"> <span>Fire GA4 inside GTM only (<code>GA4_VIA_GTM</code>)</span></label>
      <label class="adm-checkbox"><input type="checkbox" id="sinb-ads-via-gtm"> <span>Fire Google Ads inside GTM only (<code>GOOGLE_ADS_VIA_GTM</code>)</span></label>
      <label class="adm-checkbox"><input type="checkbox" id="sinb-en-meta"> <span><strong>Enable Meta Pixel &amp; CAPI</strong></span></label>
      <label class="adm-checkbox"><input type="checkbox" id="sinb-en-tiktok"> <span><strong>Enable TikTok Pixel</strong></span></label>
      <label class="adm-checkbox"><input type="checkbox" id="sinb-en-uet"> <span><strong>Enable Microsoft UET</strong></span></label>
      <label class="adm-checkbox"><input type="checkbox" id="sinb-en-linkedin"> <span><strong>Enable LinkedIn Insight Tag</strong></span></label>
      <label class="adm-checkbox"><input type="checkbox" id="sinb-lara-wa"> <span>Lara WhatsApp Cloud Auto-Reply</span></label>
    </div>
  </form>
</div>

<!-- Pane 4: Masked Secrets Vault (`config/secrets.php`) -->
<div data-sinb-pane="secrets" hidden>
  <form id="sinb-secrets-form" class="adm-card" novalidate>
    <div class="adm-card__head adm-card__head--between">
      <div>
        <h2 class="adm-card__title">🔐 Server-Only Masked Secrets Vault (<code>config/secrets.php</code>)</h2>
        <p class="adm-card__sub">Secrets are NEVER stored in <code>settings.json</code> or SQLite and NEVER sent in plaintext to the browser. Leave a field blank or <code>••••••••••••</code> to keep its existing value.</p>
      </div>
      <button type="submit" class="adm-btn adm-btn--emerald adm-btn--sm" data-action="settings.save_secrets">🔒 Rotate Non-Empty Secrets</button>
    </div>

    <div id="sinb-secrets-grid" class="adm-form-grid"></div>
  </form>
</div>
