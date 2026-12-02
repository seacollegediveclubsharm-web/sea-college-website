<?php
/**
 * Sea College Dive Club — Admin CMS Tab: Media Library, Auto-WebP Uploader,
 * Fleet/Center Collections (`oceano`, `nizar`, `omar4`, `speedboats`, `dive-center`),
 * Instructor Team & Per-Item Galleries (`includes/admin_modules/tab_media.php`).
 */
declare(strict_types=1);

if (!defined('ROOT_DIR')) {
    http_response_code(403);
    exit('Forbidden');
}
?>
<div class="adm-subtabs" role="tablist" aria-label="Media Sections" id="med-subtabs">
  <button type="button" class="adm-subtab is-active" data-med-subtab="library">🖼️ Media Library &amp; WebP Upload</button>
  <button type="button" class="adm-subtab" data-med-subtab="collections">🛥️ Fleet &amp; Dive Center Albums</button>
  <button type="button" class="adm-subtab" data-med-subtab="item-galleries">🤿 Per-Item Galleries &amp; Hero Assign</button>
  <button type="button" class="adm-subtab" data-med-subtab="team">👨‍🏫 PADI Instructor Team (8 Langs)</button>
</div>

<!-- Subtab 1: Media Library & Automatic PHP GD WebP Uploader -->
<div data-med-pane="library">
  <div class="adm-card">
    <div class="adm-card__head adm-card__head--between">
      <div>
        <h2 class="adm-card__title">⬆ Upload &amp; Auto-Optimize Photos (PHP GD WebP + 480w Responsive)</h2>
        <p class="adm-card__sub">Accepts JPG, PNG (RGBA preserved), and WebP up to 20 MB. Auto-rotates EXIF orientation, strips metadata/polyglots, generates <code>.webp</code> + <code>-480w.webp</code> for <code>sc_picture()</code>, and purges LiteSpeed cache.</p>
      </div>
    </div>

    <form id="med-upload-form" class="adm-toolbar" novalidate>
      <input type="file" id="med-upload-input" name="file" accept="image/jpeg,image/png,image/webp" class="adm-input">
      <button type="submit" id="med-upload-submit" class="adm-btn adm-btn--emerald" data-action="media.upload">⬆ Upload &amp; Optimize WebP</button>
      <button type="button" id="med-refresh-btn" class="adm-btn adm-btn--ghost adm-btn--sm">↻ Refresh Library</button>
    </form>

    <div id="med-last-upload" class="adm-alert adm-alert--info" hidden></div>

    <div class="adm-toolbar">
      <input type="search" id="med-filter-q" class="adm-input" placeholder="Search media filename or folder (e.g. uploads, oceano, owd, ras-mohammed)...">
      <select id="med-filter-folder" class="adm-select" aria-label="Filter folder">
        <option value="all">All Folders</option>
        <option value="uploads">uploads (Admin Uploads)</option>
      </select>
      <select id="med-filter-type" class="adm-select" aria-label="Filter media type">
        <option value="all">Images &amp; Videos</option>
        <option value="image">Images Only</option>
        <option value="video">Videos (.mp4)</option>
      </select>
    </div>

    <div id="med-library-grid" class="adm-media-grid" style="max-height:64vh;" aria-live="polite">
      <div class="adm-muted">Loading media assets…</div>
    </div>
  </div>

  <!-- Selected Asset Quick Inspector & Assigner -->
  <div class="adm-card" id="med-inspector-card" hidden>
    <div class="adm-card__head adm-card__head--between">
      <div>
        <h3 class="adm-card__title" id="med-insp-name">Selected Asset</h3>
        <p class="adm-card__sub"><code id="med-insp-path"></code></p>
      </div>
      <div class="adm-actions">
        <button type="button" class="adm-btn adm-btn--ghost adm-btn--sm" id="med-insp-copy">📋 Copy Path</button>
        <button type="button" class="adm-btn adm-btn--danger adm-btn--sm" id="med-insp-delete" hidden>🗑️ Delete Upload</button>
      </div>
    </div>
    <div class="adm-grid-2">
      <div class="adm-field">
        <label class="adm-label" for="med-quick-item">Quick Assign as Catalog Item Hero Image</label>
        <div class="adm-pass-wrap">
          <select id="med-quick-item" class="adm-select"></select>
          <button type="button" id="med-quick-assign-item" class="adm-btn adm-btn--cyan adm-btn--sm">Assign Hero</button>
        </div>
      </div>
      <div class="adm-field">
        <label class="adm-label" for="med-quick-guide">Quick Assign as Diving Guide Hero Image</label>
        <div class="adm-pass-wrap">
          <select id="med-quick-guide" class="adm-select"></select>
          <button type="button" id="med-quick-assign-guide" class="adm-btn adm-btn--cyan adm-btn--sm">Assign Guide</button>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Subtab 2: Fleet & Dive Center Collections (8 Languages) -->
<div data-med-pane="collections" hidden>
  <div class="adm-split">
    <div class="adm-card">
      <h2 class="adm-card__title">🛥️ Vessel &amp; Center Albums</h2>
      <p class="adm-card__sub">Oceano, Nizar, Omar 4, Speedboats &amp; Al Montazah Dive Center (<code>/gallery</code> &amp; <code>/about</code>).</p>
      <div id="med-col-list" class="adm-nav adm-mt-sm"></div>
    </div>

    <div class="adm-card" id="med-col-editor">
      <div class="adm-card__head adm-card__head--between">
        <div>
          <h2 class="adm-card__title" id="med-col-heading">Album Editor</h2>
          <p class="adm-card__sub">Edit 8-language album titles/descriptions and manage vessel photos.</p>
        </div>
        <div class="adm-actions">
          <button type="button" id="med-col-pick-photo" class="adm-btn adm-btn--emerald adm-btn--sm">＋ Add Photo from Library</button>
          <button type="button" id="med-col-save-btn" class="adm-btn adm-btn--cyan adm-btn--sm">💾 Save Album</button>
        </div>
      </div>

      <div id="med-col-lang-tabs" class="adm-lang-tabs"></div>

      <div id="med-col-lang-pane" data-lang-pane="en">
        <div class="adm-form-grid">
          <div class="adm-field">
            <label class="adm-label" for="med-col-title">Album Title (<span data-med-cur-lang>EN</span>)</label>
            <input type="text" id="med-col-title" class="adm-input">
          </div>
          <div class="adm-field">
            <label class="adm-label" for="med-col-badge">Badge (<span data-med-cur-lang>EN</span>)</label>
            <input type="text" id="med-col-badge" class="adm-input">
          </div>
          <div class="adm-field">
            <label class="adm-label" for="med-col-specs">Vessel Specs (<span data-med-cur-lang>EN</span>)</label>
            <input type="text" id="med-col-specs" class="adm-input">
          </div>
          <div class="adm-field">
            <label class="adm-label" for="med-col-item-id">Linked Catalog Item ID</label>
            <input type="text" id="med-col-item-id" class="adm-input" dir="ltr">
          </div>
          <div class="adm-field adm-field--full">
            <label class="adm-label" for="med-col-desc">Album Description (<span data-med-cur-lang>EN</span>)</label>
            <textarea id="med-col-desc" class="adm-textarea"></textarea>
          </div>
        </div>
      </div>

      <h3 class="adm-card__title adm-mt-sm">Album Photos (<span id="med-col-photo-count">0</span>)</h3>
      <div id="med-col-photos-list" class="adm-table-wrap adm-mt-sm"></div>
    </div>
  </div>
</div>

<!-- Subtab 3: Per-Item Galleries & Video Assignment -->
<div data-med-pane="item-galleries" hidden>
  <div class="adm-card">
    <div class="adm-card__head adm-card__head--between">
      <div>
        <h2 class="adm-card__title">🤿 Per-Item Gallery Photos, Hero &amp; Video Poster</h2>
        <p class="adm-card__sub">Manage gallery thumbnails and MP4 video + poster image displayed on each trip/course page (<code>item.php</code>) and Meta Catalog XML feed.</p>
      </div>
      <div class="adm-actions">
        <button type="button" id="med-ig-add-photo" class="adm-btn adm-btn--emerald adm-btn--sm">＋ Add Gallery Photo</button>
        <button type="button" id="med-ig-save" class="adm-btn adm-btn--cyan adm-btn--sm">💾 Save Item Media</button>
      </div>
    </div>

    <div class="adm-form-grid">
      <div class="adm-field">
        <label class="adm-label" for="med-ig-item-select">Select Catalog Trip / PADI Course</label>
        <select id="med-ig-item-select" class="adm-select"></select>
      </div>
      <div class="adm-field">
        <label class="adm-label" for="med-ig-hero">Primary Card / Hero Image (relative to <code>assets/images/</code>)</label>
        <div class="adm-pass-wrap">
          <input type="text" id="med-ig-hero" class="adm-input" dir="ltr" placeholder="uploads/your-photo.webp">
          <button type="button" id="med-ig-pick-hero" class="adm-btn adm-btn--ghost adm-btn--sm">Pick</button>
        </div>
      </div>
      <div class="adm-field">
        <label class="adm-label" for="med-ig-video-src">Optional Video MP4 (<code>videos/*.mp4</code>)</label>
        <div class="adm-pass-wrap">
          <input type="text" id="med-ig-video-src" class="adm-input" dir="ltr" placeholder="videos/sea-college-boat-dive-entry-red-sea.mp4">
          <button type="button" id="med-ig-pick-video" class="adm-btn adm-btn--ghost adm-btn--sm">Pick Video</button>
        </div>
      </div>
      <div class="adm-field">
        <label class="adm-label" for="med-ig-video-poster">Video Poster Image &amp; Duration</label>
        <div class="adm-pass-wrap">
          <input type="text" id="med-ig-video-poster" class="adm-input" dir="ltr" placeholder="images/uploads/poster.webp">
          <input type="text" id="med-ig-video-dur" class="adm-input" dir="ltr" style="max-width:90px;" placeholder="0:20">
          <button type="button" id="med-ig-pick-poster" class="adm-btn adm-btn--ghost adm-btn--sm">Poster</button>
        </div>
      </div>
    </div>

    <h3 class="adm-card__title adm-mt-sm">Gallery Photo Sequence</h3>
    <div id="med-ig-photos-wrap" class="adm-table-wrap adm-mt-sm"></div>
  </div>
</div>

<!-- Subtab 4: Instructor & Crew Team Showcase -->
<div data-med-pane="team" hidden>
  <div class="adm-card">
    <div class="adm-card__head adm-card__head--between">
      <div>
        <h2 class="adm-card__title">👨‍🏫 PADI Instructors &amp; Crew Showcase (8 Languages)</h2>
        <p class="adm-card__sub">Displayed on Homepage, <code>/gallery#instructors</code>, and <code>/about</code>.</p>
      </div>
      <button type="button" id="med-team-new-btn" class="adm-btn adm-btn--emerald adm-btn--sm">＋ Add Instructor</button>
    </div>

    <div class="adm-table-wrap">
      <table class="adm-table">
        <thead>
          <tr>
            <th>Name</th>
            <th>Role (EN)</th>
            <th>Languages</th>
            <th>Guest Quote (EN)</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody id="med-team-tbody"></tbody>
      </table>
    </div>
  </div>

  <div class="adm-card" id="med-team-form-card" hidden>
    <div class="adm-card__head adm-card__head--between">
      <h3 class="adm-card__title" id="med-team-form-title">Edit Instructor</h3>
      <button type="button" id="med-team-cancel-btn" class="adm-btn adm-btn--ghost adm-btn--sm">Cancel</button>
    </div>
    <div id="med-team-lang-tabs" class="adm-lang-tabs"></div>
    <div id="med-team-lang-pane" data-lang-pane="en" class="adm-form-grid">
      <div class="adm-field">
        <label class="adm-label" for="med-tm-name">Instructor Name (EN / Primary)</label>
        <input type="text" id="med-tm-name" class="adm-input">
      </div>
      <div class="adm-field">
        <label class="adm-label" for="med-tm-name-ar">Arabic Name (<code>name_ar</code>)</label>
        <input type="text" id="med-tm-name-ar" class="adm-input" dir="rtl">
      </div>
      <div class="adm-field">
        <label class="adm-label" for="med-tm-langs">Spoken Languages Badge</label>
        <input type="text" id="med-tm-langs" class="adm-input" placeholder="EN · AR · RU · IT · DE">
      </div>
      <div class="adm-field">
        <label class="adm-label" for="med-tm-img">Photo (optional)</label>
        <div class="adm-pass-wrap">
          <input type="text" id="med-tm-img" class="adm-input" dir="ltr">
          <button type="button" id="med-tm-pick-img" class="adm-btn adm-btn--ghost adm-btn--sm">Pick</button>
        </div>
      </div>
      <div class="adm-field">
        <label class="adm-label" for="med-tm-role">PADI Role (<span data-tm-cur-lang>EN</span>)</label>
        <input type="text" id="med-tm-role" class="adm-input">
      </div>
      <div class="adm-field">
        <label class="adm-label" for="med-tm-focus">Specialty Focus (<span data-tm-cur-lang>EN</span>)</label>
        <input type="text" id="med-tm-focus" class="adm-input">
      </div>
      <div class="adm-field adm-field--full">
        <label class="adm-label" for="med-tm-quote">Verified Guest Review Quote (<span data-tm-cur-lang>EN</span>)</label>
        <textarea id="med-tm-quote" class="adm-textarea"></textarea>
      </div>
    </div>
    <div class="adm-card__foot">
      <span></span>
      <button type="button" id="med-team-save-btn" class="adm-btn adm-btn--cyan">💾 Save Instructor</button>
    </div>
  </div>
</div>
