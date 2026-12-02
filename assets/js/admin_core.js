/**
 * Sea College Dive Club — Standalone Admin CMS Core SDK (`assets/js/admin_core.js`).
 *
 * Exposes `window.SC_ADMIN` for all Admin tabs and M2/M3 feature modules.
 * Strictly uses `GET` and `POST` (`application/json` or `multipart/form-data`)
 * with automatic CSRF rotation, LiteSpeed cache status updates, 8-language helpers,
 * and cross-module `SC_ADMIN.openMediaPicker(callback, opts)`.
 */
(function () {
  'use strict';

  var boot = window.SC_ADMIN_BOOT || {};

  function esc(val) {
    return String(val == null ? '' : val)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  var SC_ADMIN = {
    authenticated: !!boot.authenticated,
    csrfToken: String(boot.csrfToken || ''),
    langs: Array.isArray(boot.langs) ? boot.langs : ['en', 'ru', 'it', 'pl', 'de', 'fr', 'ar', 'zh'],
    langLabels: boot.langLabels || {
      en: 'English', ru: 'Русский', it: 'Italiano', pl: 'Polski',
      de: 'Deutsch', fr: 'Français', ar: 'العربية', zh: '中文'
    },
    rtlLangs: Array.isArray(boot.rtlLangs) ? boot.rtlLangs : ['ar'],
    apiUrl: String(boot.apiUrl || '/handlers/admin_api.php'),
    erpUrl: String(boot.erpUrl || '/app'),
    siteUrl: String(boot.siteUrl || ''),
    activeTab: String(boot.activeTab || 'dashboard'),
    mediaPickerProvider: null,
    esc: esc
  };

  function syncCsrfToken(nextToken) {
    if (!nextToken) {
      return;
    }
    var clean = String(nextToken);
    SC_ADMIN.csrfToken = clean;
    if (window.SC_ADMIN_BOOT && typeof window.SC_ADMIN_BOOT === 'object') {
      window.SC_ADMIN_BOOT.csrfToken = clean;
    }
    document.querySelectorAll('input[name="csrf_token"]').forEach(function (inp) {
      inp.value = clean;
    });
  }

  function updatePurgeBadge(label) {
    var el = document.getElementById('adm-last-purge-label');
    if (el) {
      el.textContent = label || 'Purged just now';
    }
  }

  function handleAuthExpired() {
    SC_ADMIN.toast('Session expired (30m idle lock). Reloading sign-in...', 'warning');
    window.setTimeout(function () {
      window.location.href = '/admin';
    }, 1100);
  }

  SC_ADMIN.toast = function (msg, type) {
    var stack = document.getElementById('sc-toast-stack');
    if (!stack) {
      return;
    }
    var kind = type || 'success';
    var item = document.createElement('div');
    item.className = 'adm-toast adm-toast--' + kind;
    item.textContent = String(msg || '');
    stack.appendChild(item);
    window.setTimeout(function () {
      if (item.parentNode) {
        item.parentNode.removeChild(item);
      }
    }, 4200);
  };

  SC_ADMIN.apiGet = async function (action, params) {
    var qs = new URLSearchParams();
    qs.set('action', String(action || ''));
    if (params && typeof params === 'object') {
      Object.keys(params).forEach(function (k) {
        var v = params[k];
        if (v !== undefined && v !== null) {
          qs.set(k, String(v));
        }
      });
    }
    var res = await fetch(SC_ADMIN.apiUrl + '?' + qs.toString(), {
      method: 'GET',
      credentials: 'same-origin',
      headers: { 'Accept': 'application/json' }
    });
    var data = {};
    try {
      data = await res.json();
    } catch (_) {
      data = { ok: false, error: 'Invalid JSON response from server.' };
    }
    if (data && data.csrf_token) {
      syncCsrfToken(data.csrf_token);
    }
    if (res.status === 401 && data && data.auth_required && SC_ADMIN.authenticated) {
      handleAuthExpired();
    }
    if (!res.ok || !data.ok) {
      var err = new Error((data && data.error) ? data.error : ('HTTP ' + res.status));
      err.status = res.status;
      err.payload = data;
      throw err;
    }
    return data;
  };

  SC_ADMIN.apiPost = async function (action, payload) {
    var bodyObj = Object.assign({}, payload || {}, {
      action: String(action || ''),
      csrf_token: SC_ADMIN.csrfToken
    });
    var res = await fetch(SC_ADMIN.apiUrl, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-CSRF-Token': SC_ADMIN.csrfToken
      },
      body: JSON.stringify(bodyObj)
    });
    var data = {};
    try {
      data = await res.json();
    } catch (_) {
      data = { ok: false, error: 'Invalid JSON response from server.' };
    }
    if (data && data.csrf_token) {
      syncCsrfToken(data.csrf_token);
    }
    if (res.status === 401 && data && data.auth_required && SC_ADMIN.authenticated) {
      handleAuthExpired();
    }
    if (!res.ok || !data.ok) {
      var err = new Error((data && data.error) ? data.error : ('HTTP ' + res.status));
      err.status = res.status;
      err.payload = data;
      throw err;
    }
    if (data.cache_purged) {
      updatePurgeBadge('Purged just now');
    }
    return data;
  };

  SC_ADMIN.apiUpload = async function (action, formData) {
    var fd = (formData instanceof FormData) ? formData : new FormData();
    fd.set('action', String(action || ''));
    fd.set('csrf_token', SC_ADMIN.csrfToken);
    var res = await fetch(SC_ADMIN.apiUrl, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Accept': 'application/json',
        'X-CSRF-Token': SC_ADMIN.csrfToken
      },
      body: fd
    });
    var data = {};
    try {
      data = await res.json();
    } catch (_) {
      data = { ok: false, error: 'Invalid JSON response from server.' };
    }
    if (data && data.csrf_token) {
      syncCsrfToken(data.csrf_token);
    }
    if (res.status === 401 && data && data.auth_required && SC_ADMIN.authenticated) {
      handleAuthExpired();
    }
    if (!res.ok || !data.ok) {
      var err = new Error((data && data.error) ? data.error : ('HTTP ' + res.status));
      err.status = res.status;
      err.payload = data;
      throw err;
    }
    if (data.cache_purged) {
      updatePurgeBadge('Purged just now');
    }
    return data;
  };

  SC_ADMIN.openModal = function (modalId) {
    var el = document.getElementById(modalId);
    if (el) {
      el.hidden = false;
      el.classList.add('is-open');
    }
  };

  SC_ADMIN.closeModal = function (modalId) {
    var el = document.getElementById(modalId);
    if (el) {
      el.classList.remove('is-open');
      el.hidden = true;
    }
  };

  function closeSidebarDrawer() {
    var sb = document.getElementById('adm-sidebar');
    var bd = document.getElementById('adm-sidebar-backdrop');
    if (sb) {
      sb.classList.remove('is-open');
    }
    if (bd) {
      bd.hidden = true;
    }
  }

  SC_ADMIN.switchTab = function (tabSlug, pushUrl) {
    var slug = String(tabSlug || 'dashboard');
    var panels = document.querySelectorAll('[data-tab-panel]');
    var found = false;
    panels.forEach(function (p) {
      var match = p.getAttribute('data-tab-panel') === slug;
      if (match) {
        found = true;
        p.hidden = false;
        p.classList.add('is-active');
      } else {
        p.classList.remove('is-active');
        p.hidden = true;
      }
    });
    if (!found) {
      return;
    }
    SC_ADMIN.activeTab = slug;

    var navBtns = document.querySelectorAll('[data-admin-tab]');
    var activeTitle = '';
    navBtns.forEach(function (btn) {
      var isAct = btn.getAttribute('data-admin-tab') === slug;
      btn.classList.toggle('is-active', isAct);
      btn.setAttribute('aria-selected', isAct ? 'true' : 'false');
      if (isAct) {
        activeTitle = btn.getAttribute('data-tab-title') || btn.textContent.trim();
      }
    });

    var titleEl = document.getElementById('adm-active-tab-title');
    if (titleEl && activeTitle) {
      titleEl.textContent = activeTitle;
    }

    if (pushUrl !== false && window.history && window.history.replaceState) {
      var targetUrl = slug === 'dashboard' ? '/admin' : ('/admin?tab=' + encodeURIComponent(slug));
      window.history.replaceState(null, '', targetUrl);
    }

    closeSidebarDrawer();

    window.dispatchEvent(new CustomEvent('sc:admin:tabchange', {
      detail: { tab: slug }
    }));
  };

  SC_ADMIN.renderLangTabs = function (containerEl, onSelectLang, initialLang) {
    if (!containerEl) {
      return;
    }
    var cur = initialLang || 'en';
    containerEl.innerHTML = SC_ADMIN.langs.map(function (lg) {
      var lbl = lg.toUpperCase() + (lg === 'ar' ? ' (RTL)' : '');
      return '<button type="button" class="adm-lang-tab' + (lg === cur ? ' is-active' : '') + '" data-adm-lang-tab="' + esc(lg) + '" title="' + esc(SC_ADMIN.langLabels[lg] || lg) + '">' + esc(lbl) + '</button>';
    }).join('');
    containerEl.addEventListener('click', function (ev) {
      var btn = ev.target.closest('[data-adm-lang-tab]');
      if (!btn) {
        return;
      }
      var picked = btn.getAttribute('data-adm-lang-tab') || 'en';
      containerEl.querySelectorAll('[data-adm-lang-tab]').forEach(function (b) {
        b.classList.toggle('is-active', b === btn);
      });
      if (typeof onSelectLang === 'function') {
        onSelectLang(picked);
      }
    });
  };

  SC_ADMIN.refreshDashboard = async function () {
    try {
      var data = await SC_ADMIN.apiGet('core.dashboard');
      var k = data.kpis || {};
      var setKpi = function (key, val) {
        var el = document.querySelector('[data-kpi="' + key + '"]');
        if (el && val !== undefined && val !== null) {
          el.textContent = String(val);
        }
      };
      setKpi('catalog_visible', k.catalog_visible);
      setKpi('catalog_standalone', k.catalog_standalone);
      setKpi('catalog_hidden', k.catalog_hidden);
      setKpi('languages_count', k.languages_count);
      setKpi('review_count', Number(k.review_count || 3270).toLocaleString('en-US'));
      setKpi('review_rating', Number(k.review_rating || 4.9).toFixed(1));
      setKpi('hotels_count', k.hotels_count);
      setKpi('zones_count', k.zones_count);
      setKpi('guides_visible', k.guides_visible);
      setKpi('guides_total', k.guides_total);
      setKpi('leads_count', k.leads_count);
      setKpi('checkins_count', k.checkins_count);
      setKpi('wa_clicks_count', k.wa_clicks_count);
      setKpi('lara_inbox_count', k.lara_inbox_count);
      if (k.live_prices) {
        setKpi('live_prices_state', k.live_prices.synced ? 'Synced' : 'Baseline');
        setKpi('live_prices_sub', k.live_prices.synced_at ? ('Updated ' + k.live_prices.synced_at) : 'Catalog EUR defaults active');
      }
      if (data.cache_status && data.cache_status.last_purge_at) {
        updatePurgeBadge('Purged ' + data.cache_status.last_purge_at);
      }

      var tbody = document.getElementById('adm-audit-tbody');
      if (tbody && Array.isArray(data.audit_log)) {
        if (data.audit_log.length === 0) {
          tbody.innerHTML = '<tr><td colspan="5" class="adm-muted">No CMS edits or manual cache purges recorded yet.</td></tr>';
        } else {
          tbody.innerHTML = data.audit_log.map(function (r) {
            return '<tr>' +
              '<td class="adm-num">' + esc(r.created_at || '') + '</td>' +
              '<td><span class="adm-badge adm-badge--cyan">' + esc(r.action || '') + '</span></td>' +
              '<td><code>' + esc(r.namespace || '—') + '</code></td>' +
              '<td>' + esc(r.actor || 'admin') + '</td>' +
              '<td>' + esc(r.summary || '') + '</td>' +
              '</tr>';
          }).join('');
        }
      }
    } catch (err) {
      SC_ADMIN.toast(err.message || 'Failed to refresh dashboard.', 'error');
    }
  };

  SC_ADMIN.purgeCache = async function () {
    var btn = document.getElementById('adm-btn-purge');
    if (btn) {
      btn.disabled = true;
    }
    try {
      var res = await SC_ADMIN.apiPost('core.purge_cache', {});
      updatePurgeBadge('Purged ' + (res.purged_at || 'just now'));
      SC_ADMIN.toast('LiteSpeed Cache & PHP OPcache purged (X-LiteSpeed-Purge: *).', 'success');
      if (SC_ADMIN.activeTab === 'dashboard') {
        SC_ADMIN.refreshDashboard();
      }
    } catch (err) {
      SC_ADMIN.toast(err.message || 'Cache purge failed.', 'error');
    } finally {
      if (btn) {
        btn.disabled = false;
      }
    }
  };

  SC_ADMIN.logout = async function () {
    try {
      await SC_ADMIN.apiPost('auth.logout', {});
      window.location.href = '/admin';
    } catch (err) {
      SC_ADMIN.toast(err.message || 'Sign out failed.', 'error');
    }
  };

  /* -----------------------------------------------------------------------
   * Cross-Module Media Picker (`SC_ADMIN.openMediaPicker(callback, opts)`)
   * --------------------------------------------------------------------- */
  var mpState = {
    callback: null,
    opts: {},
    selectedItem: null,
    items: [],
    wired: false
  };

  async function loadMediaPickerItems() {
    var grid = document.getElementById('sc-mp-grid');
    var folderSel = document.getElementById('sc-mp-folder');
    var typeSel = document.getElementById('sc-mp-type');
    var searchInp = document.getElementById('sc-mp-search');
    if (!grid) {
      return;
    }
    grid.innerHTML = '<div class="adm-muted">Loading media library…</div>';
    try {
      var params = {
        folder: folderSel ? folderSel.value : 'all',
        type: typeSel ? typeSel.value : 'image',
        q: searchInp ? searchInp.value.trim() : ''
      };
      var data = await SC_ADMIN.apiGet('core.media_list', params);
      mpState.items = Array.isArray(data.items) ? data.items : [];

      if (folderSel && Array.isArray(data.folders) && folderSel.options.length <= 1) {
        var curFolder = folderSel.value;
        folderSel.innerHTML = '<option value="all">All Folders</option>' +
          data.folders.map(function (f) {
            return '<option value="' + esc(f) + '">' + esc(f) + '</option>';
          }).join('');
        folderSel.value = curFolder || 'all';
      }

      if (mpState.items.length === 0) {
        grid.innerHTML = '<div class="adm-muted">No matching media files found.</div>';
        return;
      }

      grid.innerHTML = mpState.items.map(function (it, idx) {
        var thumb = it.type === 'video'
          ? '<video class="adm-media-tile__thumb" src="' + esc(it.url) + '" muted preload="metadata"></video>'
          : '<img class="adm-media-tile__thumb" src="' + esc(it.url) + '" alt="' + esc(it.filename) + '" loading="lazy">';
        var webpTag = it.hasWebp ? '<span class="adm-badge adm-badge--emerald">WebP</span>' : '';
        return '<button type="button" class="adm-media-tile" data-mp-idx="' + idx + '">' +
          thumb +
          '<div class="adm-media-tile__meta">' +
          '<span class="adm-media-tile__name" title="' + esc(it.path) + '">' + esc(it.filename) + '</span>' +
          '<span class="adm-muted">' + esc(it.folder) + ' ' + webpTag + '</span>' +
          '</div></button>';
      }).join('');
    } catch (err) {
      grid.innerHTML = '<div class="adm-alert adm-alert--error">' + esc(err.message || 'Failed to load media.') + '</div>';
    }
  }

  function wireMediaPickerOnce() {
    if (mpState.wired) {
      return;
    }
    mpState.wired = true;

    var grid = document.getElementById('sc-mp-grid');
    var confirmBtn = document.getElementById('sc-mp-confirm');
    var selLabel = document.getElementById('sc-mp-selected-label');
    var searchInp = document.getElementById('sc-mp-search');
    var folderSel = document.getElementById('sc-mp-folder');
    var typeSel = document.getElementById('sc-mp-type');
    var uploadInp = document.getElementById('sc-mp-upload-input');

    if (grid) {
      grid.addEventListener('click', function (ev) {
        var tile = ev.target.closest('[data-mp-idx]');
        if (!tile) {
          return;
        }
        var idx = parseInt(tile.getAttribute('data-mp-idx') || '-1', 10);
        var picked = mpState.items[idx] || null;
        mpState.selectedItem = picked;
        grid.querySelectorAll('[data-mp-idx]').forEach(function (t) {
          t.classList.toggle('is-selected', t === tile);
        });
        if (confirmBtn) {
          confirmBtn.disabled = !picked;
        }
        if (selLabel && picked) {
          selLabel.textContent = 'Selected: ' + picked.path;
        }
      });

      grid.addEventListener('dblclick', function (ev) {
        var tile = ev.target.closest('[data-mp-idx]');
        if (tile && confirmBtn && !confirmBtn.disabled) {
          confirmBtn.click();
        }
      });
    }

    if (confirmBtn) {
      confirmBtn.addEventListener('click', function () {
        if (!mpState.selectedItem || typeof mpState.callback !== 'function') {
          return;
        }
        var item = mpState.selectedItem;
        var outPath = (mpState.opts && mpState.opts.format === 'catalog') ? item.catalogImg : item.path;
        var cb = mpState.callback;
        SC_ADMIN.closeModal('sc-media-picker-modal');
        cb(outPath, item);
      });
    }

    var debounceTimer = null;
    if (searchInp) {
      searchInp.addEventListener('input', function () {
        window.clearTimeout(debounceTimer);
        debounceTimer = window.setTimeout(loadMediaPickerItems, 220);
      });
    }
    if (folderSel) {
      folderSel.addEventListener('change', loadMediaPickerItems);
    }
    if (typeSel) {
      typeSel.addEventListener('change', loadMediaPickerItems);
    }
    if (uploadInp) {
      uploadInp.addEventListener('change', async function () {
        if (!uploadInp.files || !uploadInp.files[0]) {
          return;
        }
        var fd = new FormData();
        fd.append('file', uploadInp.files[0]);
        try {
          var res = await SC_ADMIN.apiUpload('media.upload', fd);
          SC_ADMIN.toast('Uploaded & optimized to WebP!', 'success');
          uploadInp.value = '';
          await loadMediaPickerItems();
          if (res && res.item && typeof mpState.callback === 'function') {
            mpState.selectedItem = res.item;
            if (confirmBtn) {
              confirmBtn.disabled = false;
            }
            if (selLabel) {
              selLabel.textContent = 'Uploaded: ' + (res.item.path || '');
            }
          }
        } catch (err) {
          uploadInp.value = '';
          if (err && err.status === 501) {
            SC_ADMIN.toast('Media uploader module loads in the Media tab.', 'info');
          } else {
            SC_ADMIN.toast(err.message || 'Upload failed.', 'error');
          }
        }
      });
    }
  }

  SC_ADMIN.openMediaPicker = function (callback, opts) {
    if (typeof SC_ADMIN.mediaPickerProvider === 'function') {
      SC_ADMIN.mediaPickerProvider(callback, opts || {});
      return;
    }
    wireMediaPickerOnce();
    mpState.callback = callback;
    mpState.opts = opts || {};
    mpState.selectedItem = null;

    var confirmBtn = document.getElementById('sc-mp-confirm');
    var selLabel = document.getElementById('sc-mp-selected-label');
    var typeSel = document.getElementById('sc-mp-type');
    if (confirmBtn) {
      confirmBtn.disabled = true;
    }
    if (selLabel) {
      selLabel.textContent = 'Click any photo or video tile to select it.';
    }
    if (typeSel && mpState.opts.type) {
      typeSel.value = mpState.opts.type;
    }
    SC_ADMIN.openModal('sc-media-picker-modal');
    loadMediaPickerItems();
  };

  window.SC_ADMIN = SC_ADMIN;

  /* -----------------------------------------------------------------------
   * DOM Event Wiring (Pre-Auth Forms + Authenticated Workspace)
   * --------------------------------------------------------------------- */
  var _coreWired = false;
  function initAdminCore() {
    if (_coreWired) {
      return;
    }
    _coreWired = true;
    // Show/hide password toggle
    document.addEventListener('click', function (ev) {
      var toggleBtn = ev.target.closest('[data-toggle-pass]');
      if (toggleBtn) {
        var targetId = toggleBtn.getAttribute('data-toggle-pass');
        var inp = targetId ? document.getElementById(targetId) : null;
        if (inp) {
          var isPass = inp.type === 'password';
          inp.type = isPass ? 'text' : 'password';
          toggleBtn.textContent = isPass ? 'Hide' : 'Show';
        }
        return;
      }

      var navBtn = ev.target.closest('[data-admin-tab]');
      if (navBtn) {
        SC_ADMIN.switchTab(navBtn.getAttribute('data-admin-tab') || 'dashboard', true);
        return;
      }

      var jumpBtn = ev.target.closest('[data-jump-tab]');
      if (jumpBtn) {
        var jumpSlug = jumpBtn.getAttribute('data-jump-tab') || 'dashboard';
        var closeId = jumpBtn.getAttribute('data-close-modal');
        if (closeId) {
          SC_ADMIN.closeModal(closeId);
        }
        SC_ADMIN.switchTab(jumpSlug, true);
        return;
      }

      var closeModalBtn = ev.target.closest('[data-close-modal]');
      if (closeModalBtn) {
        SC_ADMIN.closeModal(closeModalBtn.getAttribute('data-close-modal') || '');
        return;
      }

      // Backdrop click closes modal
      if (ev.target && ev.target.classList && ev.target.classList.contains('adm-modal')) {
        SC_ADMIN.closeModal(ev.target.id);
      }
    });

    document.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape') {
        document.querySelectorAll('.adm-modal.is-open').forEach(function (m) {
          SC_ADMIN.closeModal(m.id);
        });
        closeSidebarDrawer();
      }
    });

    // Pre-auth Login Form
    var loginForm = document.getElementById('adm-login-form');
    var authAlert = document.getElementById('adm-auth-alert');
    function showAuthError(msg) {
      if (authAlert) {
        authAlert.textContent = msg;
        authAlert.hidden = false;
      }
    }

    if (loginForm) {
      loginForm.addEventListener('submit', async function (ev) {
        ev.preventDefault();
        if (authAlert) {
          authAlert.hidden = true;
        }
        var passInp = document.getElementById('adm-login-password');
        var submitBtn = document.getElementById('adm-login-submit');
        var password = passInp ? passInp.value : '';
        if (!password) {
          showAuthError('Please enter your administrator password.');
          return;
        }
        if (submitBtn) {
          submitBtn.disabled = true;
        }
        try {
          await SC_ADMIN.apiPost('auth.login', { password: password });
          window.location.reload();
        } catch (err) {
          var msg = err.message || 'Sign in failed.';
          if (err.payload && typeof err.payload.retry_after === 'number' && err.payload.retry_after > 0) {
            msg += ' (Locked for ' + Math.ceil(err.payload.retry_after / 60) + ' min)';
          }
          showAuthError(msg);
        } finally {
          if (submitBtn) {
            submitBtn.disabled = false;
          }
        }
      });
    }

    // Protected First-Time Web Setup Form
    var setupForm = document.getElementById('adm-setup-form');
    if (setupForm) {
      setupForm.addEventListener('submit', async function (ev) {
        ev.preventDefault();
        if (authAlert) {
          authAlert.hidden = true;
        }
        var sec = (document.getElementById('adm-setup-secret') || {}).value || '';
        var np = (document.getElementById('adm-setup-pass') || {}).value || '';
        var cp = (document.getElementById('adm-setup-confirm') || {}).value || '';
        var submitBtn = document.getElementById('adm-setup-submit');
        if (np.length < 8) {
          showAuthError('Password must be at least 8 characters.');
          return;
        }
        if (np !== cp) {
          showAuthError('Password confirmation does not match.');
          return;
        }
        if (submitBtn) {
          submitBtn.disabled = true;
        }
        try {
          await SC_ADMIN.apiPost('auth.setup', {
            setup_secret: sec,
            new_password: np,
            confirm_password: cp
          });
          window.location.reload();
        } catch (err) {
          showAuthError(err.message || 'Verification failed.');
        } finally {
          if (submitBtn) {
            submitBtn.disabled = false;
          }
        }
      });
    }

    if (!SC_ADMIN.authenticated) {
      return;
    }

    // Authenticated Topbar & Sidebar Controls
    var sbToggle = document.getElementById('adm-sidebar-toggle');
    var sb = document.getElementById('adm-sidebar');
    var sbBackdrop = document.getElementById('adm-sidebar-backdrop');
    if (sbToggle && sb) {
      sbToggle.addEventListener('click', function () {
        var open = !sb.classList.contains('is-open');
        sb.classList.toggle('is-open', open);
        if (sbBackdrop) {
          sbBackdrop.hidden = !open;
        }
      });
    }
    if (sbBackdrop) {
      sbBackdrop.addEventListener('click', closeSidebarDrawer);
    }

    var purgeBtn = document.getElementById('adm-btn-purge');
    if (purgeBtn) {
      purgeBtn.addEventListener('click', function () {
        SC_ADMIN.purgeCache();
      });
    }

    var refreshBtn = document.getElementById('adm-btn-refresh-dashboard');
    if (refreshBtn) {
      refreshBtn.addEventListener('click', function () {
        SC_ADMIN.refreshDashboard();
      });
    }

    var logoutBtn = document.getElementById('adm-btn-logout');
    if (logoutBtn) {
      logoutBtn.addEventListener('click', function () {
        SC_ADMIN.logout();
      });
    }

    var passwdBtn = document.getElementById('adm-btn-passwd');
    if (passwdBtn) {
      passwdBtn.addEventListener('click', function () {
        SC_ADMIN.openModal('sc-passwd-modal');
      });
    }

    var passwdForm = document.getElementById('adm-passwd-form');
    if (passwdForm) {
      passwdForm.addEventListener('submit', async function (ev) {
        ev.preventDefault();
        var curP = (document.getElementById('adm-cur-pass') || {}).value || '';
        var newP = (document.getElementById('adm-new-pass') || {}).value || '';
        var confP = (document.getElementById('adm-conf-pass') || {}).value || '';
        if (newP.length < 8) {
          SC_ADMIN.toast('New password must be at least 8 characters.', 'error');
          return;
        }
        if (newP !== confP) {
          SC_ADMIN.toast('New password confirmation does not match.', 'error');
          return;
        }
        try {
          await SC_ADMIN.apiPost('auth.change_password', {
            current_password: curP,
            new_password: newP,
            confirm_password: confP
          });
          passwdForm.reset();
          SC_ADMIN.closeModal('sc-passwd-modal');
          SC_ADMIN.toast('Administrator password updated.', 'success');
        } catch (err) {
          SC_ADMIN.toast(err.message || 'Password update failed.', 'error');
        }
      });
    }

    // Notify any active M2/M3 module if deep-linked directly via ?tab=<slug> or /admin/<slug>
    if (SC_ADMIN.activeTab && SC_ADMIN.activeTab !== 'dashboard') {
      window.dispatchEvent(new CustomEvent('sc:admin:tabchange', {
        detail: { tab: SC_ADMIN.activeTab }
      }));
    }
  }

  if (document.getElementById('adm-login-form') || document.getElementById('adm-setup-form') || document.getElementById('adm-layout')) {
    initAdminCore();
  } else if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initAdminCore);
  } else {
    initAdminCore();
  }
})();
