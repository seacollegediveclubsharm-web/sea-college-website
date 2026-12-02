/**
 * Sea College Dive Club — Admin CMS Module: Media Library, Auto-WebP Uploader,
 * Fleet/Center Collections, Team & Per-Item Galleries (`assets/js/admin_modules/media.js`).
 */
(function () {
  'use strict';

  function initMediaModule() {
    var SC = window.SC_ADMIN;
    if (!SC || !SC.authenticated) {
      return;
    }
    var esc = SC.esc;

    var state = {
      loaded: false,
      uploading: false,
      items: [],
      folders: [],
      selectedAsset: null,
      collections: [],
      activeColId: 'oceano',
      colLang: 'en',
      colDraft: null,
      itemGalleries: {},
      catalogItems: [],
      guides: [],
      activeItemId: 'owd',
      igPhotos: [],
      team: [],
      editingTeamIdx: null,
      teamLang: 'en',
      teamDraft: null
    };

    function fmtBytes(bytes) {
      var n = Number(bytes || 0);
      if (n < 1024) {
        return n + ' B';
      }
      if (n < 1048576) {
        return (n / 1024).toFixed(1) + ' KB';
      }
      return (n / 1048576).toFixed(2) + ' MB';
    }

    function cloneObj(o) {
      return JSON.parse(JSON.stringify(o || {}));
    }

    async function loadMediaData(filterOnly) {
      var qEl = document.getElementById('med-filter-q');
      var fEl = document.getElementById('med-filter-folder');
      var tEl = document.getElementById('med-filter-type');
      var params = {
        q: qEl ? qEl.value.trim() : '',
        folder: fEl ? fEl.value : 'all',
        type: tEl ? tEl.value : 'all'
      };

      try {
        if (filterOnly && state.loaded) {
          var lib = await SC.apiGet('core.media_list', params);
          state.items = Array.isArray(lib.items) ? lib.items : [];
          state.folders = Array.isArray(lib.folders) ? lib.folders : state.folders;
          renderLibraryGrid();
          return;
        }

        var data = await SC.apiGet('media.init', params);
        state.loaded = true;
        state.items = Array.isArray(data.items) ? data.items : [];
        state.folders = Array.isArray(data.folders) ? data.folders : [];
        state.collections = Array.isArray(data.collections) ? data.collections : [];
        state.itemGalleries = (data.item_galleries && typeof data.item_galleries === 'object') ? data.item_galleries : {};
        state.catalogItems = Array.isArray(data.catalog_items) ? data.catalog_items : [];
        state.guides = Array.isArray(data.guides) ? data.guides : [];
        state.team = Array.isArray(data.team) ? data.team : [];

        populateFolderFilter();
        populateTargetSelects();
        renderLibraryGrid();
        renderCollectionsSidebar();
        selectCollection(state.activeColId);
        loadItemGalleryIntoForm(state.activeItemId);
        renderTeamTable();
      } catch (err) {
        SC.toast(err.message || 'Failed to load Media module.', 'error');
      }
    }

    function populateFolderFilter() {
      var fEl = document.getElementById('med-filter-folder');
      if (!fEl) {
        return;
      }
      var cur = fEl.value || 'all';
      fEl.innerHTML = '<option value="all">All Folders</option>' +
        state.folders.map(function (f) {
          return '<option value="' + esc(f) + '">' + esc(f) + '</option>';
        }).join('');
      fEl.value = state.folders.indexOf(cur) >= 0 ? cur : 'all';
    }

    function populateTargetSelects() {
      var qItem = document.getElementById('med-quick-item');
      var igSel = document.getElementById('med-ig-item-select');
      var qGuide = document.getElementById('med-quick-guide');

      var itemOpts = state.catalogItems.map(function (it) {
        return '<option value="' + esc(it.id) + '">' + esc(it.name) + ' (' + esc(it.id) + ')</option>';
      }).join('');
      if (qItem) {
        qItem.innerHTML = itemOpts;
      }
      if (igSel) {
        igSel.innerHTML = itemOpts;
        if (state.activeItemId) {
          igSel.value = state.activeItemId;
        }
      }
      if (qGuide) {
        qGuide.innerHTML = state.guides.map(function (g) {
          return '<option value="' + esc(g.slug) + '">' + esc(g.title) + ' (' + esc(g.slug) + ')</option>';
        }).join('');
      }
    }

    function renderLibraryGrid() {
      var grid = document.getElementById('med-library-grid');
      if (!grid) {
        return;
      }
      if (state.items.length === 0) {
        grid.innerHTML = '<div class="adm-muted">No matching media assets found.</div>';
        return;
      }
      grid.innerHTML = state.items.map(function (it, idx) {
        var isSel = state.selectedAsset && state.selectedAsset.path === it.path;
        var thumb = it.type === 'video'
          ? '<video class="adm-media-tile__thumb" src="' + esc(it.url) + '" muted preload="metadata"></video>'
          : '<img class="adm-media-tile__thumb" src="' + esc(it.url) + '" alt="' + esc(it.filename) + '" loading="lazy">';
        var badges = '';
        if (it.hasWebp) {
          badges += '<span class="adm-badge adm-badge--emerald">WebP</span> ';
        }
        if (it.has480w) {
          badges += '<span class="adm-badge adm-badge--cyan">480w</span>';
        }
        return '<button type="button" class="adm-media-tile' + (isSel ? ' is-selected' : '') + '" data-med-idx="' + idx + '">' +
          thumb +
          '<div class="adm-media-tile__meta">' +
          '<span class="adm-media-tile__name" title="' + esc(it.path) + '">' + esc(it.filename) + '</span>' +
          '<span class="adm-muted">' + esc(it.folder) + ' · ' + esc(fmtBytes(it.size)) + '</span>' +
          '<span>' + badges + '</span>' +
          '</div></button>';
      }).join('');
    }

    function selectAsset(idx) {
      var it = state.items[idx] || null;
      state.selectedAsset = it;
      renderLibraryGrid();

      var card = document.getElementById('med-inspector-card');
      if (!card) {
        return;
      }
      if (!it) {
        card.hidden = true;
        return;
      }
      card.hidden = false;
      var nEl = document.getElementById('med-insp-name');
      var pEl = document.getElementById('med-insp-path');
      var delBtn = document.getElementById('med-insp-delete');
      if (nEl) {
        nEl.textContent = it.filename;
      }
      if (pEl) {
        pEl.textContent = it.path;
      }
      if (delBtn) {
        delBtn.hidden = (it.folder !== 'uploads');
      }
    }

    async function performFileUpload(fileObj) {
      if (!fileObj || state.uploading) {
        return;
      }
      state.uploading = true;
      var upBtn = document.getElementById('med-upload-submit');
      var upInp = document.getElementById('med-upload-input');
      if (upBtn) {
        upBtn.disabled = true;
      }
      try {
        var fd = new FormData();
        fd.append('file', fileObj);
        var res = await SC.apiUpload('media.upload', fd);
        if (upInp) {
          upInp.value = '';
        }
        var infoEl = document.getElementById('med-last-upload');
        if (infoEl && res.item) {
          infoEl.innerHTML = '<strong>Optimized to WebP:</strong> <code>' + esc(res.item.path) + '</code> (' +
            esc(res.item.width + '×' + res.item.height) + ' + <code>-480w.webp</code> ' +
            esc(res.item.width_480 + '×' + res.item.height_480) + ')';
          infoEl.hidden = false;
        }
        SC.toast('Photo uploaded & converted to WebP + 480w!', 'success');
        await loadMediaData(true);
        if (res.item) {
          state.selectedAsset = res.item;
          selectAsset(0);
        }
      } catch (err) {
        SC.toast(err.message || 'Image upload failed.', 'error');
      } finally {
        state.uploading = false;
        if (upBtn) {
          upBtn.disabled = false;
        }
      }
    }

    /* ---------------------------------------------------------------------
     * Fleet & Dive Center Collections Editor
     * ------------------------------------------------------------------- */
    function renderCollectionsSidebar() {
      var listEl = document.getElementById('med-col-list');
      if (!listEl) {
        return;
      }
      listEl.innerHTML = state.collections.map(function (c) {
        var isAct = c.id === state.activeColId;
        var titleEn = (c.title && c.title.en) ? c.title.en : c.id;
        var pCount = Array.isArray(c.photos) ? c.photos.length : 0;
        return '<button type="button" class="adm-nav__item' + (isAct ? ' is-active' : '') + '" data-med-col="' + esc(c.id) + '">' +
          '<span class="adm-nav__icon">' + esc(c.icon || '🛥️') + '</span>' +
          '<span class="adm-nav__label">' + esc(titleEn) + '</span>' +
          '<span class="adm-badge adm-badge--cyan">' + pCount + '</span>' +
          '</button>';
      }).join('');
    }

    function syncCollectionInputsToDraft() {
      if (!state.colDraft) {
        return;
      }
      var lg = state.colLang;
      var tInp = document.getElementById('med-col-title');
      var bInp = document.getElementById('med-col-badge');
      var sInp = document.getElementById('med-col-specs');
      var dInp = document.getElementById('med-col-desc');
      var itemInp = document.getElementById('med-col-item-id');

      state.colDraft.title = state.colDraft.title || {};
      state.colDraft.badge = state.colDraft.badge || {};
      state.colDraft.specs = state.colDraft.specs || {};
      state.colDraft.desc = state.colDraft.desc || {};

      if (tInp) {
        state.colDraft.title[lg] = tInp.value;
      }
      if (bInp) {
        state.colDraft.badge[lg] = bInp.value;
      }
      if (sInp) {
        state.colDraft.specs[lg] = sInp.value;
      }
      if (dInp) {
        state.colDraft.desc[lg] = dInp.value;
      }
      if (itemInp) {
        state.colDraft.item_id = itemInp.value.trim();
      }

      document.querySelectorAll('[data-col-ph-title]').forEach(function (inp) {
        var idx = parseInt(inp.getAttribute('data-col-ph-title') || '-1', 10);
        if (state.colDraft.photos && state.colDraft.photos[idx]) {
          state.colDraft.photos[idx].title = state.colDraft.photos[idx].title || {};
          state.colDraft.photos[idx].title[lg] = inp.value;
        }
      });
      document.querySelectorAll('[data-col-ph-cap]').forEach(function (inp) {
        var idx = parseInt(inp.getAttribute('data-col-ph-cap') || '-1', 10);
        if (state.colDraft.photos && state.colDraft.photos[idx]) {
          state.colDraft.photos[idx].caption = state.colDraft.photos[idx].caption || {};
          state.colDraft.photos[idx].caption[lg] = inp.value;
        }
      });
    }

    function renderCollectionDraft() {
      if (!state.colDraft) {
        return;
      }
      var lg = state.colLang;
      var pane = document.getElementById('med-col-lang-pane');
      if (pane) {
        pane.setAttribute('data-lang-pane', lg);
      }
      document.querySelectorAll('[data-med-cur-lang]').forEach(function (el) {
        el.textContent = lg.toUpperCase();
      });

      var hEl = document.getElementById('med-col-heading');
      if (hEl) {
        hEl.textContent = (state.colDraft.icon || '🛥️') + ' ' + ((state.colDraft.title && state.colDraft.title.en) || state.colDraft.id);
      }

      var setVal = function (id, map) {
        var el = document.getElementById(id);
        if (el) {
          el.value = (map && typeof map === 'object') ? (map[lg] || '') : '';
        }
      };
      setVal('med-col-title', state.colDraft.title);
      setVal('med-col-badge', state.colDraft.badge);
      setVal('med-col-specs', state.colDraft.specs);
      setVal('med-col-desc', state.colDraft.desc);

      var itemInp = document.getElementById('med-col-item-id');
      if (itemInp) {
        itemInp.value = state.colDraft.item_id || '';
      }

      var photos = Array.isArray(state.colDraft.photos) ? state.colDraft.photos : [];
      var cntEl = document.getElementById('med-col-photo-count');
      if (cntEl) {
        cntEl.textContent = String(photos.length);
      }

      var wrap = document.getElementById('med-col-photos-list');
      if (!wrap) {
        return;
      }
      if (photos.length === 0) {
        wrap.innerHTML = '<div class="adm-muted" style="padding:12px;">No photos in this album yet.</div>';
        return;
      }
      wrap.innerHTML = '<table class="adm-table"><thead><tr><th>Thumb</th><th>Title (' + esc(lg.toUpperCase()) + ')</th><th>Caption (' + esc(lg.toUpperCase()) + ')</th><th>Order</th></tr></thead><tbody>' +
        photos.map(function (ph, idx) {
          var tVal = (ph.title && typeof ph.title === 'object') ? (ph.title[lg] || ph.title.en || '') : (ph.title || '');
          var cVal = (ph.caption && typeof ph.caption === 'object') ? (ph.caption[lg] || ph.caption.en || '') : (ph.caption || '');
          var dirAttr = lg === 'ar' ? ' dir="rtl"' : '';
          return '<tr>' +
            '<td><img src="/assets/' + esc(ph.src || '') + '" alt="" style="width:68px;height:48px;object-fit:cover;border-radius:6px;"></td>' +
            '<td><input type="text" class="adm-input" data-col-ph-title="' + idx + '" value="' + esc(tVal) + '"' + dirAttr + '></td>' +
            '<td><input type="text" class="adm-input" data-col-ph-cap="' + idx + '" value="' + esc(cVal) + '"' + dirAttr + '></td>' +
            '<td class="adm-actions">' +
            '<button type="button" class="adm-btn adm-btn--ghost adm-btn--sm" data-col-ph-move="-1" data-idx="' + idx + '" ' + (idx === 0 ? 'disabled' : '') + '>↑</button>' +
            '<button type="button" class="adm-btn adm-btn--ghost adm-btn--sm" data-col-ph-move="1" data-idx="' + idx + '" ' + (idx === photos.length - 1 ? 'disabled' : '') + '>↓</button>' +
            '<button type="button" class="adm-btn adm-btn--danger adm-btn--sm" data-col-ph-del="' + idx + '">✕</button>' +
            '</td></tr>';
        }).join('') +
        '</tbody></table>';
    }

    function selectCollection(colId) {
      var found = null;
      state.collections.forEach(function (c) {
        if (c.id === colId) {
          found = c;
        }
      });
      if (!found && state.collections.length > 0) {
        found = state.collections[0];
      }
      if (!found) {
        return;
      }
      state.activeColId = found.id;
      state.colDraft = cloneObj(found);
      renderCollectionsSidebar();
      renderCollectionDraft();
    }

    /* ---------------------------------------------------------------------
     * Per-Item Gallery & Video Editor
     * ------------------------------------------------------------------- */
    function loadItemGalleryIntoForm(itemId) {
      state.activeItemId = itemId;
      var gal = state.itemGalleries[itemId] || {};
      state.igPhotos = Array.isArray(gal.photos) ? gal.photos.slice() : [];

      var catItem = null;
      state.catalogItems.forEach(function (it) {
        if (it.id === itemId) {
          catItem = it;
        }
      });

      var heroInp = document.getElementById('med-ig-hero');
      var vSrcInp = document.getElementById('med-ig-video-src');
      var vPosInp = document.getElementById('med-ig-video-poster');
      var vDurInp = document.getElementById('med-ig-video-dur');

      if (heroInp) {
        heroInp.value = catItem ? (catItem.img || '') : '';
      }
      var vid = (gal.video && typeof gal.video === 'object') ? gal.video : {};
      if (vSrcInp) {
        vSrcInp.value = vid.src || '';
      }
      if (vPosInp) {
        vPosInp.value = vid.poster || '';
      }
      if (vDurInp) {
        vDurInp.value = vid.dur || '0:20';
      }
      renderItemGalleryPhotos();
    }

    function renderItemGalleryPhotos() {
      var wrap = document.getElementById('med-ig-photos-wrap');
      if (!wrap) {
        return;
      }
      if (state.igPhotos.length === 0) {
        wrap.innerHTML = '<div class="adm-muted" style="padding:12px;">No custom gallery photos assigned yet (item uses baseline gallery or hero image).</div>';
        return;
      }
      wrap.innerHTML = '<table class="adm-table"><thead><tr><th>Preview</th><th>Asset Path</th><th>Actions</th></tr></thead><tbody>' +
        state.igPhotos.map(function (src, idx) {
          return '<tr>' +
            '<td><img src="/assets/' + esc(src) + '" alt="" style="width:68px;height:48px;object-fit:cover;border-radius:6px;"></td>' +
            '<td><code>' + esc(src) + '</code></td>' +
            '<td class="adm-actions">' +
            '<button type="button" class="adm-btn adm-btn--ghost adm-btn--sm" data-ig-move="-1" data-idx="' + idx + '" ' + (idx === 0 ? 'disabled' : '') + '>↑</button>' +
            '<button type="button" class="adm-btn adm-btn--ghost adm-btn--sm" data-ig-move="1" data-idx="' + idx + '" ' + (idx === state.igPhotos.length - 1 ? 'disabled' : '') + '>↓</button>' +
            '<button type="button" class="adm-btn adm-btn--danger adm-btn--sm" data-ig-del="' + idx + '">✕ Remove</button>' +
            '</td></tr>';
        }).join('') +
        '</tbody></table>';
    }

    /* ---------------------------------------------------------------------
     * Team Showcase Editor
     * ------------------------------------------------------------------- */
    function renderTeamTable() {
      var tbody = document.getElementById('med-team-tbody');
      if (!tbody) {
        return;
      }
      if (state.team.length === 0) {
        tbody.innerHTML = '<tr><td colspan="5" class="adm-muted">No instructors configured.</td></tr>';
        return;
      }
      tbody.innerHTML = state.team.map(function (m, idx) {
        var roleEn = (m.role && typeof m.role === 'object') ? (m.role.en || '') : (m.role || '');
        var quoteEn = (m.quote && typeof m.quote === 'object') ? (m.quote.en || '') : (m.quote || '');
        return '<tr>' +
          '<td><strong>' + esc(m.name || '') + '</strong>' + (m.name_ar ? ('<br><small class="adm-muted">' + esc(m.name_ar) + '</small>') : '') + '</td>' +
          '<td>' + esc(roleEn) + '</td>' +
          '<td><span class="adm-badge adm-badge--cyan">' + esc(m.langs || 'EN') + '</span></td>' +
          '<td class="adm-muted">' + esc(quoteEn.slice(0, 90)) + (quoteEn.length > 90 ? '…' : '') + '</td>' +
          '<td class="adm-actions">' +
          '<button type="button" class="adm-btn adm-btn--ghost adm-btn--sm" data-tm-edit="' + idx + '">Edit</button>' +
          '<button type="button" class="adm-btn adm-btn--danger adm-btn--sm" data-tm-del="' + idx + '">Delete</button>' +
          '</td></tr>';
      }).join('');
    }

    function syncTeamInputsToDraft() {
      if (!state.teamDraft) {
        return;
      }
      var lg = state.teamLang;
      state.teamDraft.name = (document.getElementById('med-tm-name') || {}).value || '';
      state.teamDraft.name_ar = (document.getElementById('med-tm-name-ar') || {}).value || '';
      state.teamDraft.langs = (document.getElementById('med-tm-langs') || {}).value || 'EN';
      state.teamDraft.img = (document.getElementById('med-tm-img') || {}).value || '';
      state.teamDraft.role = state.teamDraft.role || {};
      state.teamDraft.focus = state.teamDraft.focus || {};
      state.teamDraft.quote = state.teamDraft.quote || {};
      state.teamDraft.role[lg] = (document.getElementById('med-tm-role') || {}).value || '';
      state.teamDraft.focus[lg] = (document.getElementById('med-tm-focus') || {}).value || '';
      state.teamDraft.quote[lg] = (document.getElementById('med-tm-quote') || {}).value || '';
    }

    function renderTeamForm() {
      var card = document.getElementById('med-team-form-card');
      if (!card || !state.teamDraft) {
        return;
      }
      card.hidden = false;
      var lg = state.teamLang;
      var pane = document.getElementById('med-team-lang-pane');
      if (pane) {
        pane.setAttribute('data-lang-pane', lg);
      }
      document.querySelectorAll('[data-tm-cur-lang]').forEach(function (el) {
        el.textContent = lg.toUpperCase();
      });
      (document.getElementById('med-tm-name') || {}).value = state.teamDraft.name || '';
      (document.getElementById('med-tm-name-ar') || {}).value = state.teamDraft.name_ar || '';
      (document.getElementById('med-tm-langs') || {}).value = state.teamDraft.langs || 'EN · AR';
      (document.getElementById('med-tm-img') || {}).value = state.teamDraft.img || '';
      (document.getElementById('med-tm-role') || {}).value = (state.teamDraft.role && state.teamDraft.role[lg]) || '';
      (document.getElementById('med-tm-focus') || {}).value = (state.teamDraft.focus && state.teamDraft.focus[lg]) || '';
      (document.getElementById('med-tm-quote') || {}).value = (state.teamDraft.quote && state.teamDraft.quote[lg]) || '';
    }

    /* ---------------------------------------------------------------------
     * Event Listeners & Subtabs
     * ------------------------------------------------------------------- */
    SC.renderLangTabs(document.getElementById('med-col-lang-tabs'), function (pickedLang) {
      syncCollectionInputsToDraft();
      state.colLang = pickedLang;
      renderCollectionDraft();
    }, 'en');

    SC.renderLangTabs(document.getElementById('med-team-lang-tabs'), function (pickedLang) {
      syncTeamInputsToDraft();
      state.teamLang = pickedLang;
      renderTeamForm();
    }, 'en');

    var panel = document.getElementById('admin-tab-media');
    if (panel) {
      panel.addEventListener('click', async function (ev) {
        var subBtn = ev.target.closest('[data-med-subtab]');
        if (subBtn) {
          var targetPane = subBtn.getAttribute('data-med-subtab');
          panel.querySelectorAll('[data-med-subtab]').forEach(function (b) {
            b.classList.toggle('is-active', b === subBtn);
          });
          panel.querySelectorAll('[data-med-pane]').forEach(function (p) {
            p.hidden = p.getAttribute('data-med-pane') !== targetPane;
          });
          return;
        }

        var tile = ev.target.closest('[data-med-idx]');
        if (tile) {
          selectAsset(parseInt(tile.getAttribute('data-med-idx') || '-1', 10));
          return;
        }

        var colBtn = ev.target.closest('[data-med-col]');
        if (colBtn) {
          syncCollectionInputsToDraft();
          selectCollection(colBtn.getAttribute('data-med-col') || 'oceano');
          return;
        }

        var colMove = ev.target.closest('[data-col-ph-move]');
        if (colMove && state.colDraft && Array.isArray(state.colDraft.photos)) {
          syncCollectionInputsToDraft();
          var mIdx = parseInt(colMove.getAttribute('data-idx') || '-1', 10);
          var dir = parseInt(colMove.getAttribute('data-col-ph-move') || '0', 10);
          var swapIdx = mIdx + dir;
          if (mIdx >= 0 && swapIdx >= 0 && swapIdx < state.colDraft.photos.length) {
            var tmp = state.colDraft.photos[mIdx];
            state.colDraft.photos[mIdx] = state.colDraft.photos[swapIdx];
            state.colDraft.photos[swapIdx] = tmp;
            renderCollectionDraft();
          }
          return;
        }

        var colDel = ev.target.closest('[data-col-ph-del]');
        if (colDel && state.colDraft && Array.isArray(state.colDraft.photos)) {
          syncCollectionInputsToDraft();
          var dIdx = parseInt(colDel.getAttribute('data-col-ph-del') || '-1', 10);
          if (dIdx >= 0) {
            state.colDraft.photos.splice(dIdx, 1);
            renderCollectionDraft();
          }
          return;
        }

        var igMove = ev.target.closest('[data-ig-move]');
        if (igMove) {
          var iIdx = parseInt(igMove.getAttribute('data-idx') || '-1', 10);
          var iDir = parseInt(igMove.getAttribute('data-ig-move') || '0', 10);
          var iSwap = iIdx + iDir;
          if (iIdx >= 0 && iSwap >= 0 && iSwap < state.igPhotos.length) {
            var tmpSrc = state.igPhotos[iIdx];
            state.igPhotos[iIdx] = state.igPhotos[iSwap];
            state.igPhotos[iSwap] = tmpSrc;
            renderItemGalleryPhotos();
          }
          return;
        }

        var igDel = ev.target.closest('[data-ig-del]');
        if (igDel) {
          var rIdx = parseInt(igDel.getAttribute('data-ig-del') || '-1', 10);
          if (rIdx >= 0) {
            state.igPhotos.splice(rIdx, 1);
            renderItemGalleryPhotos();
          }
          return;
        }

        var tmEdit = ev.target.closest('[data-tm-edit]');
        if (tmEdit) {
          var tIdx = parseInt(tmEdit.getAttribute('data-tm-edit') || '-1', 10);
          if (state.team[tIdx]) {
            state.editingTeamIdx = tIdx;
            state.teamDraft = cloneObj(state.team[tIdx]);
            renderTeamForm();
          }
          return;
        }

        var tmDel = ev.target.closest('[data-tm-del]');
        if (tmDel) {
          var tdIdx = parseInt(tmDel.getAttribute('data-tm-del') || '-1', 10);
          try {
            var res = await SC.apiPost('media.delete_team_member', { index: tdIdx });
            state.team = Array.isArray(res.team) ? res.team : state.team;
            renderTeamTable();
            SC.toast('Instructor removed.', 'success');
          } catch (err) {
            SC.toast(err.message || 'Delete failed.', 'error');
          }
        }
      });
    }

    var uploadForm = document.getElementById('med-upload-form');
    var uploadInput = document.getElementById('med-upload-input');
    if (uploadInput) {
      uploadInput.addEventListener('change', function () {
        if (uploadInput.files && uploadInput.files[0]) {
          performFileUpload(uploadInput.files[0]);
        }
      });
    }
    if (uploadForm) {
      uploadForm.addEventListener('submit', function (ev) {
        ev.preventDefault();
        if (uploadInput && uploadInput.files && uploadInput.files[0]) {
          performFileUpload(uploadInput.files[0]);
        } else {
          SC.toast('Select a JPG, PNG, or WebP image file first.', 'info');
        }
      });
    }

    var refreshBtn = document.getElementById('med-refresh-btn');
    if (refreshBtn) {
      refreshBtn.addEventListener('click', function () {
        loadMediaData(false);
      });
    }

    var filterTimer = null;
    var qFilter = document.getElementById('med-filter-q');
    if (qFilter) {
      qFilter.addEventListener('input', function () {
        window.clearTimeout(filterTimer);
        filterTimer = window.setTimeout(function () { loadMediaData(true); }, 200);
      });
    }
    ['med-filter-folder', 'med-filter-type'].forEach(function (fid) {
      var el = document.getElementById(fid);
      if (el) {
        el.addEventListener('change', function () { loadMediaData(true); });
      }
    });

    var copyBtn = document.getElementById('med-insp-copy');
    if (copyBtn) {
      copyBtn.addEventListener('click', function () {
        if (state.selectedAsset && navigator.clipboard) {
          navigator.clipboard.writeText(state.selectedAsset.path);
          SC.toast('Copied path: ' + state.selectedAsset.path, 'success');
        }
      });
    }

    var delUploadBtn = document.getElementById('med-insp-delete');
    if (delUploadBtn) {
      delUploadBtn.addEventListener('click', async function () {
        if (!state.selectedAsset) {
          return;
        }
        try {
          await SC.apiPost('media.delete', { path: state.selectedAsset.path });
          state.selectedAsset = null;
          selectAsset(-1);
          await loadMediaData(true);
          SC.toast('Deleted uploaded WebP asset.', 'success');
        } catch (err) {
          SC.toast(err.message || 'Delete failed.', 'error');
        }
      });
    }

    var quickAssignItemBtn = document.getElementById('med-quick-assign-item');
    if (quickAssignItemBtn) {
      quickAssignItemBtn.addEventListener('click', async function () {
        var sel = document.getElementById('med-quick-item');
        if (!state.selectedAsset || !sel || !sel.value) {
          return;
        }
        try {
          await SC.apiPost('media.assign_item_media', {
            target_type: 'catalog_hero',
            item_id: sel.value,
            img: state.selectedAsset.catalogImg
          });
          SC.toast('Assigned hero image to ' + sel.value + '!', 'success');
        } catch (err) {
          SC.toast(err.message || 'Assignment failed.', 'error');
        }
      });
    }

    var quickAssignGuideBtn = document.getElementById('med-quick-assign-guide');
    if (quickAssignGuideBtn) {
      quickAssignGuideBtn.addEventListener('click', async function () {
        var sel = document.getElementById('med-quick-guide');
        if (!state.selectedAsset || !sel || !sel.value) {
          return;
        }
        try {
          await SC.apiPost('media.assign_item_media', {
            target_type: 'guide',
            guide_slug: sel.value,
            img: state.selectedAsset.path
          });
          SC.toast('Assigned hero image to guide ' + sel.value + '!', 'success');
        } catch (err) {
          SC.toast(err.message || 'Assignment failed.', 'error');
        }
      });
    }

    var colPickBtn = document.getElementById('med-col-pick-photo');
    if (colPickBtn) {
      colPickBtn.addEventListener('click', function () {
        SC.openMediaPicker(function (pickedPath) {
          if (!state.colDraft) {
            return;
          }
          syncCollectionInputsToDraft();
          state.colDraft.photos = Array.isArray(state.colDraft.photos) ? state.colDraft.photos : [];
          state.colDraft.photos.push({
            type: 'photo',
            cat: state.colDraft.cat || 'boats',
            src: pickedPath,
            title: { en: (state.colDraft.title && state.colDraft.title.en) || state.colDraft.id },
            caption: { en: '' }
          });
          renderCollectionDraft();
        }, { type: 'image' });
      });
    }

    var colSaveBtn = document.getElementById('med-col-save-btn');
    if (colSaveBtn) {
      colSaveBtn.addEventListener('click', async function () {
        if (!state.colDraft) {
          return;
        }
        syncCollectionInputsToDraft();
        try {
          var payload = {
            collection_id: state.colDraft.id,
            collections: {}
          };
          var draftCopy = cloneObj(state.colDraft);
          draftCopy._replace_photos = true;
          payload.collections[state.colDraft.id] = draftCopy;
          var res = await SC.apiPost('media.save_collection', payload);
          if (Array.isArray(res.collections)) {
            state.collections = res.collections;
            selectCollection(state.activeColId);
          }
          SC.toast('Fleet/Center album saved across all 8 languages!', 'success');
        } catch (err) {
          SC.toast(err.message || 'Failed to save album.', 'error');
        }
      });
    }

    var igSelect = document.getElementById('med-ig-item-select');
    if (igSelect) {
      igSelect.addEventListener('change', function () {
        loadItemGalleryIntoForm(igSelect.value);
      });
    }

    var igAddPhotoBtn = document.getElementById('med-ig-add-photo');
    if (igAddPhotoBtn) {
      igAddPhotoBtn.addEventListener('click', function () {
        SC.openMediaPicker(function (pickedPath) {
          if (state.igPhotos.indexOf(pickedPath) === -1) {
            state.igPhotos.push(pickedPath);
            renderItemGalleryPhotos();
          }
        }, { type: 'image' });
      });
    }

    var igPickHeroBtn = document.getElementById('med-ig-pick-hero');
    if (igPickHeroBtn) {
      igPickHeroBtn.addEventListener('click', function () {
        SC.openMediaPicker(function (catRel) {
          var el = document.getElementById('med-ig-hero');
          if (el) {
            el.value = catRel;
          }
        }, { type: 'image', format: 'catalog' });
      });
    }

    var igPickVideoBtn = document.getElementById('med-ig-pick-video');
    if (igPickVideoBtn) {
      igPickVideoBtn.addEventListener('click', function () {
        SC.openMediaPicker(function (vidRel) {
          var el = document.getElementById('med-ig-video-src');
          if (el) {
            el.value = vidRel;
          }
        }, { type: 'video' });
      });
    }

    var igPickPosterBtn = document.getElementById('med-ig-pick-poster');
    if (igPickPosterBtn) {
      igPickPosterBtn.addEventListener('click', function () {
        SC.openMediaPicker(function (imgRel) {
          var el = document.getElementById('med-ig-video-poster');
          if (el) {
            el.value = imgRel;
          }
        }, { type: 'image' });
      });
    }

    var igSaveBtn = document.getElementById('med-ig-save');
    if (igSaveBtn) {
      igSaveBtn.addEventListener('click', async function () {
        var itemId = state.activeItemId;
        var heroVal = ((document.getElementById('med-ig-hero') || {}).value || '').trim();
        var vSrc = ((document.getElementById('med-ig-video-src') || {}).value || '').trim();
        var vPos = ((document.getElementById('med-ig-video-poster') || {}).value || '').trim();
        var vDur = ((document.getElementById('med-ig-video-dur') || {}).value || '0:20').trim();

        var payload = {
          item_id: itemId,
          photos: state.igPhotos.slice(),
          video: vSrc ? { src: vSrc, poster: vPos || 'images/hero.jpg', dur: vDur || '0:20' } : null
        };
        if (heroVal) {
          payload.hero_img = heroVal;
        }
        try {
          var res = await SC.apiPost('media.save_item_gallery', payload);
          if (res.gallery) {
            state.itemGalleries[itemId] = res.gallery;
          }
          SC.toast('Saved item gallery & hero media for ' + itemId + '!', 'success');
        } catch (err) {
          SC.toast(err.message || 'Failed to save item gallery.', 'error');
        }
      });
    }

    var tmNewBtn = document.getElementById('med-team-new-btn');
    if (tmNewBtn) {
      tmNewBtn.addEventListener('click', function () {
        state.editingTeamIdx = null;
        state.teamDraft = {
          name: '',
          name_ar: '',
          langs: 'EN · AR',
          img: '',
          role: { en: 'PADI Scuba Instructor' },
          focus: { en: '' },
          quote: { en: '' }
        };
        renderTeamForm();
      });
    }

    var tmCancelBtn = document.getElementById('med-team-cancel-btn');
    if (tmCancelBtn) {
      tmCancelBtn.addEventListener('click', function () {
        var card = document.getElementById('med-team-form-card');
        if (card) {
          card.hidden = true;
        }
      });
    }

    var tmPickImgBtn = document.getElementById('med-tm-pick-img');
    if (tmPickImgBtn) {
      tmPickImgBtn.addEventListener('click', function () {
        SC.openMediaPicker(function (p) {
          var inp = document.getElementById('med-tm-img');
          if (inp) {
            inp.value = p;
          }
        }, { type: 'image' });
      });
    }

    var tmSaveBtn = document.getElementById('med-team-save-btn');
    if (tmSaveBtn) {
      tmSaveBtn.addEventListener('click', async function () {
        syncTeamInputsToDraft();
        if (!state.teamDraft || !state.teamDraft.name.trim()) {
          SC.toast('Instructor name is required.', 'error');
          return;
        }
        try {
          var payload = {
            team_member: state.teamDraft
          };
          if (state.editingTeamIdx !== null) {
            payload.index = state.editingTeamIdx;
          }
          var res = await SC.apiPost('media.save_team_member', payload);
          if (Array.isArray(res.team)) {
            state.team = res.team;
          }
          renderTeamTable();
          var card = document.getElementById('med-team-form-card');
          if (card) {
            card.hidden = true;
          }
          SC.toast('Instructor saved!', 'success');
        } catch (err) {
          SC.toast(err.message || 'Failed to save instructor.', 'error');
        }
      });
    }

    window.addEventListener('sc:admin:tabchange', function (ev) {
      if (ev.detail && ev.detail.tab === 'media' && !state.loaded) {
        loadMediaData(false);
      }
    });

    if (SC.activeTab === 'media') {
      loadMediaData(false);
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initMediaModule);
  } else {
    initMediaModule();
  }
})();
