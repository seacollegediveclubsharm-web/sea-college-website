<?php
/**
 * Sea College Dive Club — Admin CMS Tab: F4 Catalog & Pricing Manager (`includes/admin_modules/tab_catalog.php`).
 *
 * Full 8-language CRUD, hide/show, duplicate, group reorder, EUR standard/discount/On-Request
 * pricing, category/global batch discount controls (`storage/live_prices.json` Master EUR Sheet sync),
 * and per-item `items_seo` editor (H1, meta, AEO, overview, specs, steps, inclusions, exclusions,
 * ideal_for, per-trip FAQs, and related item IDs).
 */
declare(strict_types=1);
?>
<div class="adm-catalog-root" id="sc-cat-root">
  <!-- Top Action & Filter Toolbar -->
  <div class="adm-card">
    <div class="adm-card__head adm-card__head--between">
      <div>
        <h2 class="adm-card__title">🤿 Catalog &amp; EUR Pricing Manager (8 Languages)</h2>
        <p class="adm-card__sub">
          Synced in real time with <code>storage/live_prices.json</code> (Master EUR Sheet), booking cart re-pricing, PADI Journey, Meta XML, Google CSV, and <code>sitemap.xml</code>.
        </p>
      </div>
      <div class="adm-actions">
        <button type="button" class="adm-btn adm-btn--ghost adm-btn--sm" id="sc-cat-toggle-discounts">🏷️ Batch Discounts</button>
        <button type="button" class="adm-btn adm-btn--ghost adm-btn--sm" id="sc-cat-refresh">↻ Refresh</button>
        <button type="button" class="adm-btn adm-btn--cyan adm-btn--sm" id="sc-cat-btn-create">＋ New Trip / Course</button>
      </div>
    </div>

    <div class="adm-toolbar">
      <input type="search" id="sc-cat-search" class="adm-input" placeholder="Search by ID, title, slug, or group (e.g. owd, thistlegorm, dive-6, private)...">
      <select id="sc-cat-filter-cat" class="adm-select" aria-label="Filter category">
        <option value="all">All Categories</option>
      </select>
      <select id="sc-cat-filter-group" class="adm-select" aria-label="Filter group">
        <option value="all">All Groups</option>
      </select>
      <select id="sc-cat-filter-vis" class="adm-select" aria-label="Filter visibility">
        <option value="all">All Visibility</option>
        <option value="visible">Visible Only</option>
        <option value="hidden">Hidden Only</option>
        <option value="discounted">Active Discounts</option>
        <option value="custom">Custom Items</option>
      </select>
    </div>

    <!-- Collapsible Global & Category Batch Discount Panel -->
    <div id="sc-cat-discounts-drawer" class="adm-card" hidden>
      <div class="adm-card__head adm-card__head--between">
        <div>
          <h3 class="adm-card__title">🏷️ Global &amp; Category Batch EUR Discounts</h3>
          <p class="adm-card__sub">Applies across catalog items in <code>AUTO</code> discount mode and syncs directly to <code>storage/live_prices.json</code> (insurance baselines <code>ins-3/7/10/14</code> stay protected).</p>
        </div>
      </div>
      <form id="sc-cat-discounts-form" novalidate>
        <div class="adm-grid-3">
          <div class="adm-field">
            <label class="adm-label" for="sc-disc-global-act">Global Discount Mode</label>
            <select id="sc-disc-global-act" class="adm-select">
              <option value="AUTO">AUTO (Active if % &gt; 0)</option>
              <option value="YES">YES (Force Active)</option>
              <option value="NO">NO (Disabled)</option>
            </select>
          </div>
          <div class="adm-field">
            <label class="adm-label" for="sc-disc-global-pct">Global Discount % (0–95)</label>
            <input type="number" id="sc-disc-global-pct" class="adm-input" min="0" max="95" step="0.5" value="0">
          </div>
          <div class="adm-field">
            <label class="adm-label" for="sc-disc-promo-label">Campaign Label</label>
            <input type="text" id="sc-disc-promo-label" class="adm-input" maxlength="80" placeholder="e.g. Winter Red Sea Special">
          </div>
        </div>
        <div class="adm-grid-2 adm-mt-sm">
          <div class="adm-field">
            <label class="adm-label" for="sc-disc-cat-dives">Dive Packages % (<code>dive-packages</code>)</label>
            <input type="number" id="sc-disc-cat-dives" class="adm-input" min="0" max="95" step="0.5" value="0">
          </div>
          <div class="adm-field">
            <label class="adm-label" for="sc-disc-cat-courses">PADI Courses % (<code>padi-courses</code>)</label>
            <input type="number" id="sc-disc-cat-courses" class="adm-input" min="0" max="95" step="0.5" value="0">
          </div>
          <div class="adm-field">
            <label class="adm-label" for="sc-disc-cat-offers">Course Saver Bundles % (<code>offers</code>)</label>
            <input type="number" id="sc-disc-cat-offers" class="adm-input" min="0" max="95" step="0.5" value="0">
          </div>
          <div class="adm-field">
            <label class="adm-label" for="sc-disc-cat-snorkel">Snorkeling &amp; Boats % (<code>snorkeling</code>)</label>
            <input type="number" id="sc-disc-cat-snorkel" class="adm-input" min="0" max="95" step="0.5" value="0">
          </div>
        </div>
        <div class="adm-card__foot">
          <label class="adm-checkbox">
            <input type="checkbox" id="sc-disc-inc-addons">
            <span>Apply global % to rental gear, daily fees &amp; supplements</span>
          </label>
          <div class="adm-actions">
            <button type="button" class="adm-btn adm-btn--ghost adm-btn--sm" id="sc-disc-close">Close</button>
            <button type="submit" class="adm-btn adm-btn--emerald adm-btn--sm">💾 Save &amp; Sync Batch Discounts</button>
          </div>
        </div>
      </form>
    </div>

    <div class="adm-help" id="sc-cat-summary-bar">Loading catalog items…</div>
  </div>

  <!-- Grouped / Filtered Catalog Table Container -->
  <div id="sc-cat-groups-wrap"></div>

  <!-- Full 8-Language Item + Pricing + SEO/FAQs Editor Modal -->
  <div class="adm-modal adm-modal--xl" id="sc-cat-modal" role="dialog" aria-modal="true" aria-labelledby="sc-cat-modal-title" hidden>
    <div class="adm-modal__dialog">
      <div class="adm-modal__head">
        <h2 id="sc-cat-modal-title" class="adm-card__title">Edit Catalog Item</h2>
        <button type="button" class="adm-btn adm-btn--ghost adm-btn--sm" data-close-modal="sc-cat-modal" aria-label="Close">✕</button>
      </div>
      <form id="sc-cat-item-form" novalidate>
        <div class="adm-modal__body">
          <!-- Sub-tabs inside Item Editor -->
          <div class="adm-subtabs" id="sc-cat-modal-subtabs">
            <button type="button" class="adm-subtab is-active" data-cat-pane-btn="general">1. Core, Placement &amp; EUR Pricing</button>
            <button type="button" class="adm-subtab" data-cat-pane-btn="i18n">2. 8-Language Titles, Copy &amp; Badges</button>
            <button type="button" class="adm-subtab" data-cat-pane-btn="seo">3. Item Page SEO, Specs, Steps, FAQs &amp; Related</button>
          </div>

          <!-- Pane 1: Core, Placement & EUR Pricing -->
          <div data-cat-pane="general">
            <div class="adm-form-grid">
              <div class="adm-field">
                <label class="adm-label" for="sc-ci-id">Item ID (unique key)</label>
                <input type="text" id="sc-ci-id" class="adm-input" dir="ltr" required placeholder="e.g. fluo-night-dive">
                <span class="adm-help">Lowercase letters, numbers, and hyphens. Used in cart, feeds &amp; Master Sheet.</span>
              </div>
              <div class="adm-field">
                <label class="adm-label" for="sc-ci-slug">Clean URL Slug</label>
                <input type="text" id="sc-ci-slug" class="adm-input" dir="ltr" placeholder="e.g. red-sea-night-fluo-dive-sharm">
                <span class="adm-help">Standalone page route under <code>/tours/&lt;slug&gt;</code> or <code>/courses/&lt;slug&gt;</code>.</span>
              </div>
              <div class="adm-field">
                <label class="adm-label" for="sc-ci-category">Category</label>
                <select id="sc-ci-category" class="adm-select"></select>
              </div>
              <div class="adm-field">
                <label class="adm-label" for="sc-ci-group">Sub-Group</label>
                <select id="sc-ci-group" class="adm-select"></select>
              </div>
              <div class="adm-field">
                <label class="adm-label" for="sc-ci-section">URL Section</label>
                <select id="sc-ci-section" class="adm-select">
                  <option value="tours">/tours/&lt;slug&gt; (Trips, Packs, Boats, Gear)</option>
                  <option value="courses">/courses/&lt;slug&gt; (PADI Courses &amp; Bundles)</option>
                </select>
              </div>
              <div class="adm-field">
                <label class="adm-label" for="sc-ci-unit">Pricing Unit</label>
                <select id="sc-ci-unit" class="adm-select">
                  <option value="">Per Person (default)</option>
                  <option value="boat">Per Boat (/ boat)</option>
                  <option value="day">Per Day (/ day)</option>
                  <option value="dive">Per Dive (/ dive)</option>
                  <option value="hour_max5">Per Hour Max 5 (/ h)</option>
                </select>
              </div>
              <div class="adm-field adm-field--full">
                <label class="adm-label" for="sc-ci-img">Hero Image (relative to <code>assets/images/</code>)</label>
                <div class="adm-toolbar">
                  <input type="text" id="sc-ci-img" class="adm-input" dir="ltr" placeholder="items/sea-college-sharm-...">
                  <button type="button" class="adm-btn adm-btn--emerald adm-btn--sm" id="sc-ci-pick-img">🖼️ Media Picker</button>
                </div>
              </div>
            </div>

            <div class="adm-card adm-mt-sm">
              <div class="adm-card__head adm-card__head--between">
                <h3 class="adm-card__title">💶 EUR Pricing &amp; Discount Controls</h3>
                <label class="adm-checkbox">
                  <input type="checkbox" id="sc-ci-on-request">
                  <span><strong>Price On Request</strong> (<code>price: null</code> — excluded from Meta XML price feed)</span>
                </label>
              </div>
              <div class="adm-grid-3" id="sc-ci-price-fields">
                <div class="adm-field">
                  <label class="adm-label" for="sc-ci-std-eur">Standard / Regular EUR (€)</label>
                  <input type="number" id="sc-ci-std-eur" class="adm-input" min="0.5" max="1000000" step="0.5" placeholder="400">
                </div>
                <div class="adm-field">
                  <label class="adm-label" for="sc-ci-act-disc">Discount Mode</label>
                  <select id="sc-ci-act-disc" class="adm-select">
                    <option value="AUTO">AUTO (Use sale/category/global)</option>
                    <option value="YES">YES (Active Item Discount)</option>
                    <option value="NO">NO (No Discount / Standard Price)</option>
                  </select>
                </div>
                <div class="adm-field">
                  <label class="adm-label" for="sc-ci-disc-eur">Fixed Sale Price EUR (€, optional)</label>
                  <input type="number" id="sc-ci-disc-eur" class="adm-input" min="0" max="1000000" step="0.5" placeholder="e.g. 360">
                </div>
                <div class="adm-field">
                  <label class="adm-label" for="sc-ci-disc-pct">Or Item Discount % (0–95)</label>
                  <input type="number" id="sc-ci-disc-pct" class="adm-input" min="0" max="95" step="0.5" placeholder="0">
                </div>
                <div class="adm-field">
                  <label class="adm-label" for="sc-ci-save-eur">Bundle Base Save Badge (€)</label>
                  <input type="number" id="sc-ci-save-eur" class="adm-input" min="0" max="100000" step="1" placeholder="Optional e.g. 90">
                </div>
                <div class="adm-field">
                  <label class="adm-label" for="sc-ci-child-eur">Child Price EUR (€, optional)</label>
                  <input type="number" id="sc-ci-child-eur" class="adm-input" min="0" max="100000" step="0.5" placeholder="Optional e.g. 30">
                </div>
              </div>
              <div class="adm-toolbar adm-mt-sm">
                <label class="adm-checkbox">
                  <input type="checkbox" id="sc-ci-popular">
                  <span>⭐ Mark as <strong>Popular</strong> (featured badge)</span>
                </label>
                <label class="adm-checkbox">
                  <input type="checkbox" id="sc-ci-hidden">
                  <span>🙈 <strong>Hide from public website</strong> (404 on item URL, removed from hubs, sitemap &amp; feeds)</span>
                </label>
              </div>
            </div>
          </div>

          <!-- Pane 2: 8-Language Titles, Descriptions, Durations & Custom Badges -->
          <div data-cat-pane="i18n" hidden>
            <div class="adm-lang-tabs" id="sc-ci-lang-tabs"></div>
            <div id="sc-ci-lang-pane" data-lang-pane="en">
              <div class="adm-form-grid">
                <div class="adm-field adm-field--full">
                  <label class="adm-label" for="sc-ci-name">Title / Service Name (<span data-ci-cur-lang>EN</span>)</label>
                  <input type="text" id="sc-ci-name" class="adm-input" placeholder="e.g. PADI Open Water Diver">
                </div>
                <div class="adm-field adm-field--full">
                  <label class="adm-label" for="sc-ci-desc">Short Card Description (<span data-ci-cur-lang>EN</span>)</label>
                  <textarea id="sc-ci-desc" class="adm-textarea" rows="3" placeholder="Concise summary shown on /prices, /services, and category cards..."></textarea>
                </div>
                <div class="adm-field">
                  <label class="adm-label" for="sc-ci-duration">Duration Label (<span data-ci-cur-lang>EN</span>)</label>
                  <input type="text" id="sc-ci-duration" class="adm-input" placeholder="e.g. 3–4 days">
                </div>
                <div class="adm-field">
                  <label class="adm-label" for="sc-ci-badge">Custom Card Badge (<span data-ci-cur-lang>EN</span>, optional)</label>
                  <input type="text" id="sc-ci-badge" class="adm-input" placeholder="e.g. 🔥 Limited Offer">
                </div>
              </div>
            </div>
          </div>

          <!-- Pane 3: Rich Per-Item SEO, Specs, Steps, Inclusions, FAQs & Related IDs -->
          <div data-cat-pane="seo" hidden>
            <div class="adm-field">
              <label class="adm-label" for="sc-ci-related">Related / Recommended Upgrade Item IDs (comma-separated, top priority in <code>#upgrades</code>)</label>
              <input type="text" id="sc-ci-related" class="adm-input" dir="ltr" placeholder="e.g. sup-thistlegorm, speed-2h, bundle-heros, private-1-5">
            </div>

            <div class="adm-lang-tabs" id="sc-ci-seo-lang-tabs"></div>
            <div id="sc-ci-seo-pane" data-lang-pane="en">
              <div class="adm-form-grid">
                <div class="adm-field">
                  <label class="adm-label" for="sc-seo-h1">Page H1 Override (<span data-seo-cur-lang>EN</span>)</label>
                  <input type="text" id="sc-seo-h1" class="adm-input">
                </div>
                <div class="adm-field">
                  <label class="adm-label" for="sc-seo-meta-title">Meta Title (<span data-seo-cur-lang>EN</span>)</label>
                  <input type="text" id="sc-seo-meta-title" class="adm-input">
                </div>
                <div class="adm-field adm-field--full">
                  <label class="adm-label" for="sc-seo-meta-desc">Meta Description (<span data-seo-cur-lang>EN</span>)</label>
                  <textarea id="sc-seo-meta-desc" class="adm-textarea" rows="2"></textarea>
                </div>
                <div class="adm-field adm-field--full">
                  <label class="adm-label" for="sc-seo-aeo">AEO Quick Answer Box (<span data-seo-cur-lang>EN</span>)</label>
                  <textarea id="sc-seo-aeo" class="adm-textarea" rows="3"></textarea>
                </div>
                <div class="adm-field adm-field--full">
                  <label class="adm-label" for="sc-seo-overview">Experience Overview Paragraphs (one paragraph per line)</label>
                  <textarea id="sc-seo-overview" class="adm-textarea" rows="3"></textarea>
                </div>
                <div class="adm-field">
                  <label class="adm-label" for="sc-seo-specs">Specifications (one <code>Label | Value</code> per line)</label>
                  <textarea id="sc-seo-specs" class="adm-textarea" rows="4" placeholder="Max Depth | 18m&#10;Instructor Ratio | Max 4:1"></textarea>
                </div>
                <div class="adm-field">
                  <label class="adm-label" for="sc-seo-steps">Step-by-Step Progression (one <code>Step Title | Description</code> per line)</label>
                  <textarea id="sc-seo-steps" class="adm-textarea" rows="4" placeholder="Step 1: Briefing | Confined pool skills..."></textarea>
                </div>
                <div class="adm-field">
                  <label class="adm-label" for="sc-seo-included">What Is Included (one bullet per line)</label>
                  <textarea id="sc-seo-included" class="adm-textarea" rows="4"></textarea>
                </div>
                <div class="adm-field">
                  <label class="adm-label" for="sc-seo-excluded">Not Included &amp; Supplements (one bullet per line)</label>
                  <textarea id="sc-seo-excluded" class="adm-textarea" rows="4"></textarea>
                </div>
                <div class="adm-field adm-field--full">
                  <label class="adm-label" for="sc-seo-ideal">Who Is This For &amp; Requirements (one bullet per line)</label>
                  <textarea id="sc-seo-ideal" class="adm-textarea" rows="3"></textarea>
                </div>
              </div>

              <div class="adm-card adm-mt-sm">
                <div class="adm-card__head adm-card__head--between">
                  <div>
                    <h4 class="adm-card__title">❓ Per-Trip FAQ Accordion &amp; <code>FAQPage</code> JSON-LD (<span data-seo-cur-lang>EN</span>)</h4>
                    <p class="adm-card__sub">Synced 1:1 with visible <code>#faq</code> accordion and Schema.org <code>FAQPage</code> structured data on <code>item.php</code>.</p>
                  </div>
                  <button type="button" class="adm-btn adm-btn--ghost adm-btn--sm" id="sc-seo-add-faq">＋ Add FAQ Pair</button>
                </div>
                <div id="sc-seo-faqs-list"></div>
              </div>
            </div>
          </div>
        </div>

        <div class="adm-modal__foot">
          <div class="adm-actions">
            <button type="button" class="adm-btn adm-btn--danger adm-btn--sm" id="sc-ci-btn-delete" hidden>🗑️ Delete / Reset</button>
          </div>
          <div class="adm-actions">
            <button type="button" class="adm-btn adm-btn--ghost" data-close-modal="sc-cat-modal">Cancel</button>
            <button type="submit" class="adm-btn adm-btn--cyan" id="sc-ci-btn-save">💾 Save Item &amp; Purge Cache</button>
          </div>
        </div>
      </form>
    </div>
  </div>
</div>
