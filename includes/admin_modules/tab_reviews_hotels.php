<?php
/**
 * Sea College Dive Club — Admin CMS Tab: Google Reviews (`3,270` Floor + Live Sync)
 * & 6-Zone Sharm El Sheikh Hotel Pickup Manager (`includes/admin_modules/tab_reviews_hotels.php`).
 */
declare(strict_types=1);

if (!defined('ROOT_DIR')) {
    http_response_code(403);
    exit('Forbidden');
}
?>
<div class="adm-subtabs" role="tablist" aria-label="Reviews & Hotels Sections" id="rh-subtabs">
  <button type="button" class="adm-subtab is-active" data-rh-subtab="reviews">⭐ Google Reviews (3,270+ Live Sync)</button>
  <button type="button" class="adm-subtab" data-rh-subtab="hotels">🏨 6-Zone Sharm Hotel Pickup Directory</button>
</div>

<!-- Subtab 1: Google Business Profile Reviews & Featured Quotes -->
<div data-rh-pane="reviews">
  <div class="adm-card">
    <div class="adm-card__head adm-card__head--between">
      <div>
        <h2 class="adm-card__title">⭐ Google Business Profile Reputation &amp; Floor Protection</h2>
        <p class="adm-card__sub">Enforces <code>&gt;= 3,270</code> floor protection across all 8 languages, <code>LocalBusiness</code> &amp; <code>Product</code> JSON-LD schemas, <code>llms.txt</code>, Meta XML feeds, and Lara Concierge emails.</p>
      </div>
      <div class="adm-actions">
        <button type="button" id="rh-btn-sync-gbp" class="adm-btn adm-btn--emerald adm-btn--sm" data-action="reviews.sync">🔄 Sync Google Places Live Now</button>
        <button type="button" id="rh-btn-save-cfg" class="adm-btn adm-btn--cyan adm-btn--sm" data-action="reviews.save_config">💾 Save Review Settings</button>
      </div>
    </div>

    <div id="rh-sync-banner" class="adm-alert adm-alert--info" hidden></div>

    <div class="adm-form-grid">
      <div class="adm-field">
        <label class="adm-label" for="rh-review-count">Displayed Total Google Reviews (Floor &gt;= 3,270)</label>
        <input type="number" id="rh-review-count" class="adm-input adm-num" min="3270" step="1" value="3270">
        <span class="adm-help">Automatically formatted per locale (e.g. <code>3,270</code> EN/AR/ZH, <code>3.270</code> DE/IT, <code>3 270</code> FR/PL/RU).</span>
      </div>

      <div class="adm-field">
        <label class="adm-label" for="rh-rating">Aggregate Star Rating (1.0 – 5.0)</label>
        <input type="number" id="rh-rating" class="adm-input adm-num" min="1.0" max="5.0" step="0.1" value="4.9">
        <span class="adm-help">Clamped safely within <code>[1.0, 5.0]</code> for Google Rich Results schema validity.</span>
      </div>

      <div class="adm-field">
        <label class="adm-label" for="rh-floor-count">Minimum Floor Guard (&gt;= 3,270)</label>
        <input type="number" id="rh-floor-count" class="adm-input adm-num" min="3270" step="1" value="3270">
      </div>

      <div class="adm-field">
        <label class="adm-label" for="rh-place-id">Google Maps Place ID</label>
        <input type="text" id="rh-place-id" class="adm-input" dir="ltr" value="ChIJ75cBQp5LUxQRMjrNYQx93g0">
      </div>

      <div class="adm-field">
        <label class="adm-checkbox">
          <input type="checkbox" id="rh-manual-override">
          <span><strong>Pin Manual Review Count &amp; Rating Override</strong> (takes priority over 6h cache)</span>
        </label>
      </div>

      <div class="adm-field">
        <label class="adm-checkbox">
          <input type="checkbox" id="rh-auto-sync" checked>
          <span><strong>Enable Automatic 6-Hour Background GBP Sync</strong></span>
        </label>
      </div>
    </div>
  </div>

  <!-- Featured 5-Star Guest Reviews CRUD -->
  <div class="adm-card">
    <div class="adm-card__head adm-card__head--between">
      <div>
        <h2 class="adm-card__title">💬 Featured Guest Reviews (Homepage Showcase)</h2>
        <p class="adm-card__sub">Curate verified 5-star Google &amp; Tripadvisor guest quotes displayed on the Homepage (top 4 shown).</p>
      </div>
      <button type="button" id="rh-btn-new-review" class="adm-btn adm-btn--emerald adm-btn--sm">＋ Add Featured Review</button>
    </div>

    <form id="rh-review-form" class="adm-card" style="background:var(--adm-surface-2);" hidden novalidate>
      <input type="hidden" id="rh-rev-id" value="">
      <div class="adm-form-grid">
        <div class="adm-field">
          <label class="adm-label" for="rh-rev-author">Guest Name</label>
          <input type="text" id="rh-rev-author" class="adm-input" required placeholder="e.g. Marco Bellini">
        </div>
        <div class="adm-field">
          <label class="adm-label" for="rh-rev-rating">Stars (1–5)</label>
          <select id="rh-rev-rating" class="adm-select">
            <option value="5" selected>5 ★ (★★★★★)</option>
            <option value="4">4 ★ (★★★★)</option>
            <option value="3">3 ★ (★★★)</option>
            <option value="2">2 ★ (★★)</option>
            <option value="1">1 ★ (★)</option>
          </select>
        </div>
        <div class="adm-field">
          <label class="adm-label" for="rh-rev-time">Source &amp; Date Label</label>
          <input type="text" id="rh-rev-time" class="adm-input" value="Google Review" placeholder="Google Review · Nov 2026">
        </div>
        <div class="adm-field">
          <label class="adm-label" for="rh-rev-url">Review Link URL (optional)</label>
          <input type="url" id="rh-rev-url" class="adm-input" dir="ltr" placeholder="https://maps.google.com/...">
        </div>
        <div class="adm-field adm-field--full">
          <label class="adm-label" for="rh-rev-text">Guest Review Quote</label>
          <textarea id="rh-rev-text" class="adm-textarea" required placeholder="Paste verified guest review quote..."></textarea>
        </div>
      </div>
      <div class="adm-card__foot">
        <button type="button" id="rh-rev-cancel" class="adm-btn adm-btn--ghost adm-btn--sm">Cancel</button>
        <button type="submit" class="adm-btn adm-btn--cyan adm-btn--sm">💾 Save Featured Review</button>
      </div>
    </form>

    <div class="adm-table-wrap">
      <table class="adm-table">
        <thead>
          <tr>
            <th>Author</th>
            <th>Rating</th>
            <th>Quote</th>
            <th>Label</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody id="rh-reviews-tbody">
          <tr><td colspan="5" class="adm-muted">Loading featured reviews…</td></tr>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Subtab 2: 6-Zone Sharm El Sheikh Hotel Pickup Manager -->
<div data-rh-pane="hotels" hidden>
  <!-- 6 Transfer Zones Timing & 8-Language Labels -->
  <div class="adm-card">
    <div class="adm-card__head adm-card__head--between">
      <div>
        <h2 class="adm-card__title">🚐 6 Complimentary Sharm El Sheikh Pickup Zones (8 Languages)</h2>
        <p class="adm-card__sub">Edit morning pickup windows, transfer drive durations, and localized zone names across all 8 languages.</p>
      </div>
      <button type="button" id="rh-btn-save-zones" class="adm-btn adm-btn--cyan adm-btn--sm" data-action="hotels.save_zones">💾 Save All 6 Zones</button>
    </div>

    <div id="rh-zones-lang-tabs" class="adm-lang-tabs"></div>

    <div id="rh-zones-pane" data-lang-pane="en" class="adm-table-wrap">
      <table class="adm-table">
        <thead>
          <tr>
            <th>Zone Key</th>
            <th>Morning Pickup Window</th>
            <th>Zone Label (<span data-rh-cur-lang>EN</span>)</th>
            <th>Drive Time (<span data-rh-cur-lang>EN</span>)</th>
          </tr>
        </thead>
        <tbody id="rh-zones-tbody"></tbody>
      </table>
    </div>
  </div>

  <!-- Sharm Hotels & Resorts CRUD -->
  <div class="adm-card">
    <div class="adm-card__head adm-card__head--between">
      <div>
        <h2 class="adm-card__title">🏨 Sharm Resorts Directory (<span id="rh-hotels-count">0</span> Resorts)</h2>
        <p class="adm-card__sub">Powers <code>[data-hotel-checker]</code> on <code>/prices</code>, <code>/faq</code>, <code>/check-in</code>, and Quick-Book hotel autofill.</p>
      </div>
      <button type="button" id="rh-btn-new-hotel" class="adm-btn adm-btn--emerald adm-btn--sm">＋ Add Sharm Resort</button>
    </div>

    <form id="rh-hotel-form" class="adm-card" style="background:var(--adm-surface-2);" hidden novalidate>
      <input type="hidden" id="rh-hotel-orig-name" value="">
      <div class="adm-form-grid">
        <div class="adm-field">
          <label class="adm-label" for="rh-hotel-name">Resort / Hotel Name</label>
          <input type="text" id="rh-hotel-name" class="adm-input" required placeholder="e.g. Rixos Radamis Sharm El Sheikh">
        </div>
        <div class="adm-field">
          <label class="adm-label" for="rh-hotel-zone">Transfer Pickup Zone</label>
          <select id="rh-hotel-zone" class="adm-select">
            <option value="montazah">montazah — Al Montazah &amp; Sharks Bay</option>
            <option value="soho">soho — SOHO Square &amp; White Knight</option>
            <option value="coral-bay">coral-bay — Coral Bay &amp; Gardens Bay</option>
            <option value="nabq">nabq — Nabq Bay</option>
            <option value="naama">naama — Naama Bay</option>
            <option value="hadaba">hadaba — Hadaba / Ras Um Sid / Old Market</option>
          </select>
        </div>
        <div class="adm-field">
          <label class="adm-label" for="rh-hotel-kw">Multilingual Search Keywords (Arabic / Russian / Aliases)</label>
          <input type="text" id="rh-hotel-kw" class="adm-input" placeholder="e.g. ريكسوس شرم الشيخ نبق rixos">
        </div>
        <div class="adm-field" style="justify-content:flex-end;">
          <label class="adm-checkbox">
            <input type="checkbox" id="rh-hotel-onsite">
            <span><strong>On-Site Base Resort</strong> (0 min walk — Cyrene Sharm)</span>
          </label>
        </div>
      </div>
      <div class="adm-card__foot">
        <button type="button" id="rh-hotel-cancel" class="adm-btn adm-btn--ghost adm-btn--sm">Cancel</button>
        <button type="submit" class="adm-btn adm-btn--cyan adm-btn--sm" data-action="hotels.save_hotel">💾 Save Resort</button>
      </div>
    </form>

    <div class="adm-toolbar">
      <input type="search" id="rh-hotel-search" class="adm-input" placeholder="Search hotel name or Arabic/English keyword (e.g. Swissôtel, Rixos, Four Seasons)...">
      <select id="rh-hotel-filter-zone" class="adm-select" aria-label="Filter by zone">
        <option value="all">All 6 Zones</option>
        <option value="montazah">Al Montazah &amp; Sharks Bay</option>
        <option value="soho">SOHO Square &amp; White Knight</option>
        <option value="coral-bay">Coral Bay &amp; Gardens Bay</option>
        <option value="nabq">Nabq Bay</option>
        <option value="naama">Naama Bay</option>
        <option value="hadaba">Hadaba / Ras Um Sid / Old Market</option>
      </select>
    </div>

    <div class="adm-table-wrap" style="max-height:58vh;overflow-y:auto;">
      <table class="adm-table">
        <thead>
          <tr>
            <th>Hotel / Resort Name</th>
            <th>Zone</th>
            <th>Pickup Window</th>
            <th>Search Keywords</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody id="rh-hotels-tbody">
          <tr><td colspan="5" class="adm-muted">Loading Sharm hotels…</td></tr>
        </tbody>
      </table>
    </div>
  </div>
</div>
