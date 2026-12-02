<?php
/**
 * Sea College Dive Club — Admin CMS Tab: F5 Pages, Promo Banners, Guides, FAQs
 * & 8-Language UI Translation Editor (`includes/admin_modules/tab_content_i18n.php`).
 */
declare(strict_types=1);
?>
<div class="adm-content-root" id="sc-cnt-root">
  <!-- Section Navigation Sub-Tabs -->
  <div class="adm-card">
    <div class="adm-card__head adm-card__head--between">
      <div>
        <h2 class="adm-card__title">🌐 Pages, Promo Banners, Guides, FAQs &amp; 8-Language Translations</h2>
        <p class="adm-card__sub">
          Edit Homepage hero/CTAs, About Us, all 5 promo banners, Red Sea Diving Guides (<code>/guides</code>), standalone <code>/faq</code> Hub, Per-Trip FAQs, 6-Step PADI Journey, and UI strings across EN · RU · IT · PL · DE · FR · AR (RTL) · ZH.
        </p>
      </div>
      <button type="button" class="adm-btn adm-btn--ghost adm-btn--sm" id="sc-cnt-refresh">↻ Reload Content</button>
    </div>

    <div class="adm-subtabs" id="sc-cnt-subtabs" style="margin-bottom:0;border-bottom:none;padding-bottom:0;">
      <button type="button" class="adm-subtab is-active" data-cnt-tab="pages">🏠 Hero &amp; About Us</button>
      <button type="button" class="adm-subtab" data-cnt-tab="banners">📣 Promo Banners (5)</button>
      <button type="button" class="adm-subtab" data-cnt-tab="guides">📖 Red Sea Guides (/guides)</button>
      <button type="button" class="adm-subtab" data-cnt-tab="faqs">❓ /faq Hub &amp; Per-Trip FAQs</button>
      <button type="button" class="adm-subtab" data-cnt-tab="journey">🤿 6-Step PADI Journey</button>
      <button type="button" class="adm-subtab" data-cnt-tab="strings">🔤 8-Lang UI Strings</button>
    </div>
  </div>

  <!-- 1. Homepage Hero, Sections & About Us -->
  <div data-cnt-panel="pages">
    <div class="adm-card">
      <div class="adm-card__head adm-card__head--between">
        <div>
          <h3 class="adm-card__title">🏠 Homepage Hero, Trust Badges &amp; About Us (8 Languages)</h3>
          <p class="adm-card__sub">Select a language tab below to edit localized copy. Placeholders like <code>{rating}</code> and <code>{count}</code> interpolate live review metrics automatically.</p>
        </div>
        <button type="button" class="adm-btn adm-btn--cyan adm-btn--sm" id="sc-cnt-save-pages">💾 Save Page Copy (All Edited Langs)</button>
      </div>
      <div class="adm-lang-tabs" id="sc-pages-lang-tabs"></div>
      <div id="sc-pages-groups-wrap" data-lang-pane="en"></div>
    </div>
  </div>

  <!-- 2. Promo Banners Manager -->
  <div data-cnt-panel="banners" hidden>
    <div class="adm-card">
      <div class="adm-card__head adm-card__head--between">
        <div>
          <h3 class="adm-card__title">📣 Site-Wide Promo Banners &amp; Sidebar Perks</h3>
          <p class="adm-card__sub">Toggle visibility, customize links/WhatsApp topics, pick WebP photos, and edit 8-language copy for all 5 banner themes.</p>
        </div>
        <button type="button" class="adm-btn adm-btn--cyan adm-btn--sm" id="sc-bnr-save-btn">💾 Save Banner Theme</button>
      </div>

      <div class="adm-toolbar">
        <label class="adm-label" for="sc-bnr-theme-select">Banner Theme:</label>
        <select id="sc-bnr-theme-select" class="adm-select" style="max-width:420px;">
          <option value="bundles">bundles — Course Saver Bundles (Home, FAQ, Courses)</option>
          <option value="dives">dives — Certified Dive Packages (/prices, /services)</option>
          <option value="intro">intro — Beginner Intro Dives</option>
          <option value="boats">boats — Private Boats &amp; Snorkeling</option>
          <option value="brand">brand — Sea College Direct Trust (/about, /contact)</option>
        </select>
        <label class="adm-checkbox">
          <input type="checkbox" id="sc-bnr-enabled" checked>
          <span><strong>Enable this banner theme</strong> on public pages</span>
        </label>
        <label class="adm-checkbox">
          <input type="checkbox" id="sc-bnr-ext">
          <span>External / WhatsApp link (<code>target="_blank"</code>)</span>
        </label>
      </div>

      <div class="adm-form-grid">
        <div class="adm-field">
          <label class="adm-label" for="sc-bnr-href">CTA Destination Path or URL</label>
          <input type="text" id="sc-bnr-href" class="adm-input" dir="ltr" placeholder="/padi-course-bundles-sharm-el-sheikh">
        </div>
        <div class="adm-field">
          <label class="adm-label" for="sc-bnr-wa">WhatsApp Pre-Filled Topic</label>
          <input type="text" id="sc-bnr-wa" class="adm-input" placeholder="PADI Course Saver Bundle">
        </div>
        <div class="adm-field adm-field--full">
          <label class="adm-label" for="sc-bnr-img">Banner Image (relative to <code>assets/</code>)</label>
          <div class="adm-toolbar">
            <input type="text" id="sc-bnr-img" class="adm-input" dir="ltr" placeholder="images/...">
            <button type="button" class="adm-btn adm-btn--emerald adm-btn--sm" id="sc-bnr-pick-img">🖼️ Media Picker</button>
          </div>
        </div>
      </div>

      <div class="adm-lang-tabs" id="sc-bnr-lang-tabs"></div>
      <div id="sc-bnr-lang-pane" data-lang-pane="en">
        <div class="adm-form-grid">
          <div class="adm-field">
            <label class="adm-label" for="sc-bnr-badge">Eyebrow Badge (<span data-bnr-cur-lang>EN</span>)</label>
            <input type="text" id="sc-bnr-badge" class="adm-input">
          </div>
          <div class="adm-field">
            <label class="adm-label" for="sc-bnr-cta">CTA Button Label (<span data-bnr-cur-lang>EN</span>)</label>
            <input type="text" id="sc-bnr-cta" class="adm-input">
          </div>
          <div class="adm-field adm-field--full">
            <label class="adm-label" for="sc-bnr-title">Banner Headline (<span data-bnr-cur-lang>EN</span>)</label>
            <input type="text" id="sc-bnr-title" class="adm-input">
          </div>
          <div class="adm-field adm-field--full">
            <label class="adm-label" for="sc-bnr-desc">Banner Supporting Copy (<span data-bnr-cur-lang>EN</span>)</label>
            <textarea id="sc-bnr-desc" class="adm-textarea" rows="2"></textarea>
          </div>
          <div class="adm-field adm-field--full">
            <label class="adm-label" for="sc-bnr-perks">Sidebar Promo Card Perks (<span data-bnr-cur-lang>EN</span>, one bullet per line)</label>
            <textarea id="sc-bnr-perks" class="adm-textarea" rows="3"></textarea>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- 3. Red Sea Guides Manager (/guides) -->
  <div data-cnt-panel="guides" hidden>
    <div class="adm-card">
      <div class="adm-card__head adm-card__head--between">
        <div>
          <h3 class="adm-card__title">📖 Red Sea Diving Guides Hub (<code>/guides</code> — 8 Languages)</h3>
          <p class="adm-card__sub">Published guides automatically emit <code>Article</code> + <code>FAQPage</code> JSON-LD and register across all 8 language URLs in <code>sitemap.xml</code> &amp; <code>llms.txt</code>.</p>
        </div>
        <button type="button" class="adm-btn adm-btn--cyan adm-btn--sm" id="sc-gde-btn-create">＋ New Diving Guide</button>
      </div>
      <div class="adm-table-wrap">
        <table class="adm-table">
          <thead>
            <tr>
              <th>Slug</th>
              <th>English Title &amp; Badge</th>
              <th>Read / Updated</th>
              <th>Related Items</th>
              <th>Status</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody id="sc-gde-tbody">
            <tr><td colspan="6" class="adm-muted">Loading guides…</td></tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- 4. Standalone `/faq` Hub & Per-Trip FAQs -->
  <div data-cnt-panel="faqs" hidden>
    <div class="adm-grid-2">
      <!-- Standalone /faq Hub Editor -->
      <div class="adm-card">
        <div class="adm-card__head adm-card__head--between">
          <div>
            <h3 class="adm-card__title">❓ Standalone <code>/faq</code> Hub Categories &amp; Q&amp;As</h3>
            <p class="adm-card__sub">Synced with <code>/faq</code> live search, category pills &amp; 8-language <code>FAQPage</code> schema.</p>
          </div>
          <button type="button" class="adm-btn adm-btn--cyan adm-btn--sm" id="sc-faq-btn-add">＋ Add Hub Q&amp;A</button>
        </div>
        <div class="adm-toolbar">
          <label class="adm-label" for="sc-faq-cat-select">Category:</label>
          <select id="sc-faq-cat-select" class="adm-select"></select>
        </div>
        <div id="sc-faq-hub-list"></div>
      </div>

      <!-- Per-Trip FAQs & Related Upgrades Quick Editor -->
      <div class="adm-card">
        <div class="adm-card__head adm-card__head--between">
          <div>
            <h3 class="adm-card__title">🤿 Per-Trip FAQs &amp; Related Upgrades (<code>item.php</code>)</h3>
            <p class="adm-card__sub">Customize per-trip <code>#faq</code> + <code>FAQPage</code> JSON-LD and top-priority <code>#upgrades</code> IDs.</p>
          </div>
          <button type="button" class="adm-btn adm-btn--emerald adm-btn--sm" id="sc-tripfaq-save">💾 Save Trip FAQs</button>
        </div>
        <div class="adm-toolbar">
          <select id="sc-tripfaq-item-select" class="adm-select"></select>
          <button type="button" class="adm-btn adm-btn--ghost adm-btn--sm" id="sc-tripfaq-add">＋ Add Q&amp;A</button>
        </div>
        <div class="adm-field">
          <label class="adm-label" for="sc-tripfaq-related">Related / Upgrade Item IDs (comma-separated)</label>
          <input type="text" id="sc-tripfaq-related" class="adm-input" dir="ltr" placeholder="e.g. bundle-mega, owd, speed-2h, private-1-5">
        </div>
        <div class="adm-lang-tabs" id="sc-tripfaq-lang-tabs"></div>
        <div id="sc-tripfaq-pane" data-lang-pane="en">
          <div id="sc-tripfaq-rows"></div>
        </div>
      </div>
    </div>
  </div>

  <!-- 5. 6-Step PADI Courses Journey Copy -->
  <div data-cnt-panel="journey" hidden>
    <div class="adm-card">
      <div class="adm-card__head adm-card__head--between">
        <div>
          <h3 class="adm-card__title">🤿 6-Step PADI Diving Courses Journey Copy (8 Languages)</h3>
          <p class="adm-card__sub">Controls headings, step descriptions, depth badges, and Combo Saver banner text across <code>/</code>, <code>/services#padi-courses</code>, <code>/diving-courses-sharm-el-sheikh</code>, and <code>/padi-course-bundles-sharm-el-sheikh</code>. Keep <code>{n}</code> and <code>{amt}</code> intact.</p>
        </div>
        <button type="button" class="adm-btn adm-btn--cyan adm-btn--sm" id="sc-jrn-save">💾 Save Journey Copy</button>
      </div>
      <div class="adm-lang-tabs" id="sc-jrn-lang-tabs"></div>
      <div id="sc-jrn-fields-wrap" data-lang-pane="en"></div>
    </div>
  </div>

  <!-- 6. Searchable 8-Language UI Translation Table -->
  <div data-cnt-panel="strings" hidden>
    <div class="adm-card">
      <div class="adm-card__head adm-card__head--between">
        <div>
          <h3 class="adm-card__title">🔤 Searchable 8-Language UI String Dictionary (<code>lang/*.php</code>)</h3>
          <p class="adm-card__sub">Search any key or phrase across all 8 languages. Keep dynamic tokens like <code>{rating}</code>, <code>{count}</code>, <code>{n}</code>, and <code>{topic}</code> intact.</p>
        </div>
        <button type="button" class="adm-btn adm-btn--cyan adm-btn--sm" id="sc-str-save-batch">💾 Save Visible Edits</button>
      </div>
      <div class="adm-toolbar">
        <input type="search" id="sc-str-search" class="adm-input" placeholder="Search key or text (e.g. hero_title, rating_badge, about_title, cta_whatsapp)...">
        <select id="sc-str-lang-select" class="adm-select" style="max-width:200px;" aria-label="Target language"></select>
        <select id="sc-str-mode-select" class="adm-select" style="max-width:210px;" aria-label="Filter override status">
          <option value="all">All Dictionary Keys</option>
          <option value="overridden">Customized Overrides Only</option>
        </select>
      </div>
      <div class="adm-help" id="sc-str-count-label" style="margin-bottom:10px;"></div>
      <div class="adm-table-wrap">
        <table class="adm-table">
          <thead>
            <tr>
              <th style="width:220px;">String Key</th>
              <th>English Reference (<code>en</code>)</th>
              <th>Target Translation (<span id="sc-str-col-lang">EN</span>)</th>
              <th style="width:150px;">Actions</th>
            </tr>
          </thead>
          <tbody id="sc-str-tbody"></tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Guide 8-Language Full Editor Modal -->
  <div class="adm-modal adm-modal--xl" id="sc-guide-modal" role="dialog" aria-modal="true" aria-labelledby="sc-guide-modal-title" hidden>
    <div class="adm-modal__dialog">
      <div class="adm-modal__head">
        <h2 id="sc-guide-modal-title" class="adm-card__title">Edit Red Sea Diving Guide</h2>
        <button type="button" class="adm-btn adm-btn--ghost adm-btn--sm" data-close-modal="sc-guide-modal" aria-label="Close">✕</button>
      </div>
      <form id="sc-guide-form" novalidate>
        <div class="adm-modal__body">
          <div class="adm-form-grid">
            <div class="adm-field">
              <label class="adm-label" for="sc-gm-slug">Guide URL Slug (<code>/guides/&lt;slug&gt;</code>)</label>
              <input type="text" id="sc-gm-slug" class="adm-input" dir="ltr" required placeholder="ras-mohammed-wall-diving-guide">
            </div>
            <div class="adm-field">
              <label class="adm-label" for="sc-gm-related">Related Catalog Item IDs (comma-separated)</label>
              <input type="text" id="sc-gm-related" class="adm-input" dir="ltr" placeholder="dive-6, owd, snork-ras-adult">
            </div>
            <div class="adm-field">
              <label class="adm-label" for="sc-gm-read">Reading Time (minutes)</label>
              <input type="number" id="sc-gm-read" class="adm-input" min="1" max="60" value="6">
            </div>
            <div class="adm-field">
              <label class="adm-label" for="sc-gm-updated">Last Updated Date (YYYY-MM-DD)</label>
              <input type="date" id="sc-gm-updated" class="adm-input" dir="ltr">
            </div>
            <div class="adm-field adm-field--full">
              <label class="adm-label" for="sc-gm-img">Hero Image (relative to <code>assets/</code>)</label>
              <div class="adm-toolbar">
                <input type="text" id="sc-gm-img" class="adm-input" dir="ltr" placeholder="images/hero.jpg">
                <button type="button" class="adm-btn adm-btn--emerald adm-btn--sm" id="sc-gm-pick-img">🖼️ Media Picker</button>
                <label class="adm-checkbox">
                  <input type="checkbox" id="sc-gm-hidden">
                  <span>🙈 Hide Guide (404 publicly &amp; excluded from sitemap)</span>
                </label>
              </div>
            </div>
          </div>

          <p class="adm-help" style="margin-bottom:8px;">Leave non-English fields blank if untranslated — public routes automatically fall back cleanly to English.</p>
          <div class="adm-lang-tabs" id="sc-gm-lang-tabs"></div>
          <div id="sc-gm-lang-pane" data-lang-pane="en">
            <div class="adm-form-grid">
              <div class="adm-field">
                <label class="adm-label" for="sc-gm-badge">Category Badge (<span data-gm-cur-lang>EN</span>)</label>
                <input type="text" id="sc-gm-badge" class="adm-input" placeholder="e.g. Reef &amp; Wall Guide">
              </div>
              <div class="adm-field">
                <label class="adm-label" for="sc-gm-meta-title">SEO Meta Title (<span data-gm-cur-lang>EN</span>)</label>
                <input type="text" id="sc-gm-meta-title" class="adm-input">
              </div>
              <div class="adm-field adm-field--full">
                <label class="adm-label" for="sc-gm-title">Article H1 Title (<span data-gm-cur-lang>EN</span>)</label>
                <input type="text" id="sc-gm-title" class="adm-input">
              </div>
              <div class="adm-field adm-field--full">
                <label class="adm-label" for="sc-gm-excerpt">Card Excerpt (<span data-gm-cur-lang>EN</span>)</label>
                <textarea id="sc-gm-excerpt" class="adm-textarea" rows="2"></textarea>
              </div>
              <div class="adm-field adm-field--full">
                <label class="adm-label" for="sc-gm-meta-desc">SEO Meta Description (<span data-gm-cur-lang>EN</span>)</label>
                <textarea id="sc-gm-meta-desc" class="adm-textarea" rows="2"></textarea>
              </div>
              <div class="adm-field adm-field--full">
                <label class="adm-label" for="sc-gm-aeo">AEO Quick Answer Summary (<span data-gm-cur-lang>EN</span>)</label>
                <textarea id="sc-gm-aeo" class="adm-textarea" rows="3"></textarea>
              </div>
              <div class="adm-field adm-field--full">
                <label class="adm-label" for="sc-gm-facts">Key Facts Table (one <code>Label | Value</code> per line)</label>
                <textarea id="sc-gm-facts" class="adm-textarea" rows="3" placeholder="Visibility | 25–35m&#10;Required Level | Open Water+"></textarea>
              </div>
            </div>

            <div class="adm-card adm-mt-sm">
              <div class="adm-card__head adm-card__head--between">
                <h4 class="adm-card__title">📑 Article Sections (<span data-gm-cur-lang>EN</span>)</h4>
                <button type="button" class="adm-btn adm-btn--ghost adm-btn--sm" id="sc-gm-add-sec">＋ Add Section</button>
              </div>
              <div id="sc-gm-sections-list"></div>
            </div>

            <div class="adm-card adm-mt-sm">
              <div class="adm-card__head adm-card__head--between">
                <h4 class="adm-card__title">❓ Guide FAQs (<code>FAQPage</code> JSON-LD — <span data-gm-cur-lang>EN</span>)</h4>
                <button type="button" class="adm-btn adm-btn--ghost adm-btn--sm" id="sc-gm-add-faq">＋ Add Guide FAQ</button>
              </div>
              <div id="sc-gm-faqs-list"></div>
            </div>
          </div>
        </div>
        <div class="adm-modal__foot">
          <div>
            <button type="button" class="adm-btn adm-btn--danger adm-btn--sm" id="sc-gm-btn-delete" hidden>🗑️ Delete Guide</button>
          </div>
          <div class="adm-actions">
            <button type="button" class="adm-btn adm-btn--ghost" data-close-modal="sc-guide-modal">Cancel</button>
            <button type="submit" class="adm-btn adm-btn--cyan" id="sc-gm-btn-save">💾 Save Guide &amp; Purge Cache</button>
          </div>
        </div>
      </form>
    </div>
  </div>

  <!-- Standalone `/faq` Hub 8-Language Entry Modal -->
  <div class="adm-modal adm-modal--lg" id="sc-faq-modal" role="dialog" aria-modal="true" aria-labelledby="sc-faq-modal-title" hidden>
    <div class="adm-modal__dialog">
      <div class="adm-modal__head">
        <h2 id="sc-faq-modal-title" class="adm-card__title">Edit /faq Hub Q&amp;A (8 Languages)</h2>
        <button type="button" class="adm-btn adm-btn--ghost adm-btn--sm" data-close-modal="sc-faq-modal" aria-label="Close">✕</button>
      </div>
      <form id="sc-faq-modal-form" novalidate>
        <div class="adm-modal__body">
          <div class="adm-lang-tabs" id="sc-fm-lang-tabs"></div>
          <div id="sc-fm-pane" data-lang-pane="en">
            <div class="adm-field">
              <label class="adm-label" for="sc-fm-q">Question (<span data-fm-cur-lang>EN</span>)</label>
              <input type="text" id="sc-fm-q" class="adm-input" placeholder="Enter question...">
            </div>
            <div class="adm-field">
              <label class="adm-label" for="sc-fm-a">Answer (<span data-fm-cur-lang>EN</span>)</label>
              <textarea id="sc-fm-a" class="adm-textarea" rows="4" placeholder="Enter detailed answer..."></textarea>
            </div>
          </div>
        </div>
        <div class="adm-modal__foot">
          <span class="adm-help">Category: <code id="sc-fm-cat-badge">pricing</code></span>
          <div class="adm-actions">
            <button type="button" class="adm-btn adm-btn--ghost" data-close-modal="sc-faq-modal">Cancel</button>
            <button type="submit" class="adm-btn adm-btn--cyan">💾 Save FAQ Entry</button>
          </div>
        </div>
      </form>
    </div>
  </div>
</div>
