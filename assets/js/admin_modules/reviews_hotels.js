/**
 * Sea College Dive Club — Admin CMS Module: Google Reviews (`3,270` Floor + Live Sync)
 * & 6-Zone Sharm El Sheikh Hotel Pickup Manager (`assets/js/admin_modules/reviews_hotels.js`).
 */
(function () {
  'use strict';

  function initReviewsHotelsModule() {
    var SC = window.SC_ADMIN;
    if (!SC || !SC.authenticated) {
      return;
    }
    var esc = SC.esc;

    var state = {
      loaded: false,
      reviewsConfig: {},
      reviews: [],
      zones: {},
      hotels: [],
      zoneLang: 'en'
    };

    async function loadData() {
      try {
        var data = await SC.apiGet('reviews.get');
        state.loaded = true;
        state.reviewsConfig = data.reviews_config || {};
        state.reviews = Array.isArray(data.reviews) ? data.reviews : [];
        state.zones = (data.zones && typeof data.zones === 'object') ? data.zones : {};
        state.hotels = Array.isArray(data.hotels) ? data.hotels : [];

        renderReviewsConfig();
        renderReviewsTable();
        renderZonesTable();
        renderHotelsTable();
      } catch (err) {
        SC.toast(err.message || 'Failed to load Reviews & Hotel Zones.', 'error');
      }
    }

    function renderReviewsConfig() {
      var cfg = state.reviewsConfig;
      var setVal = function (id, val) {
        var el = document.getElementById(id);
        if (el && val !== undefined && val !== null) {
          el.value = String(val);
        }
      };
      setVal('rh-review-count', Math.max(3270, Number(cfg.review_count || 3270)));
      setVal('rh-rating', Number(cfg.rating || 4.9).toFixed(1));
      setVal('rh-floor-count', Math.max(3270, Number(cfg.floor_count || 3270)));
      setVal('rh-place-id', cfg.place_id || 'ChIJ75cBQp5LUxQRMjrNYQx93g0');

      var mo = document.getElementById('rh-manual-override');
      if (mo) {
        mo.checked = !!cfg.manual_override;
      }
      var as = document.getElementById('rh-auto-sync');
      if (as) {
        as.checked = cfg.auto_sync !== false;
      }

      var banner = document.getElementById('rh-sync-banner');
      if (banner) {
        banner.innerHTML = '<strong>Active GBP Status:</strong> <code>' +
          esc(Number(cfg.review_count || 3270).toLocaleString('en-US')) + '</code> reviews · <code>' +
          esc(Number(cfg.rating || 4.9).toFixed(1)) + '★</code> · Source: <code>' +
          esc(cfg.source || 'seed') + '</code>' +
          (cfg.synced_at ? (' · Last synced: <code>' + esc(cfg.synced_at) + '</code>') : '');
        banner.hidden = false;
      }
    }

    function renderReviewsTable() {
      var tbody = document.getElementById('rh-reviews-tbody');
      if (!tbody) {
        return;
      }
      if (state.reviews.length === 0) {
        tbody.innerHTML = '<tr><td colspan="5" class="adm-muted">No featured reviews configured.</td></tr>';
        return;
      }
      tbody.innerHTML = state.reviews.map(function (r, idx) {
        var stars = Math.max(1, Math.min(5, Number(r.rating || 5)));
        return '<tr>' +
          '<td><strong>' + esc(r.author || 'Google Guest') + '</strong></td>' +
          '<td><span class="adm-badge adm-badge--amber">' + '★'.repeat(stars) + '</span></td>' +
          '<td>' + esc(r.text || '') + '</td>' +
          '<td class="adm-muted">' + esc(r.time || 'Google Review') + '</td>' +
          '<td class="adm-actions">' +
          '<button type="button" class="adm-btn adm-btn--ghost adm-btn--sm" data-rh-edit-rev="' + idx + '">Edit</button>' +
          '<button type="button" class="adm-btn adm-btn--danger adm-btn--sm" data-rh-del-rev="' + idx + '">Delete</button>' +
          '</td></tr>';
      }).join('');
    }

    function syncZonesDomToState() {
      var lg = state.zoneLang;
      document.querySelectorAll('[data-zone-pickup]').forEach(function (inp) {
        var zk = inp.getAttribute('data-zone-pickup');
        if (zk && state.zones[zk]) {
          state.zones[zk].pickup = inp.value.trim();
        }
      });
      document.querySelectorAll('[data-zone-label]').forEach(function (inp) {
        var zk = inp.getAttribute('data-zone-label');
        if (zk && state.zones[zk]) {
          state.zones[zk].label = state.zones[zk].label || {};
          state.zones[zk].label[lg] = inp.value;
        }
      });
      document.querySelectorAll('[data-zone-drive]').forEach(function (inp) {
        var zk = inp.getAttribute('data-zone-drive');
        if (zk && state.zones[zk]) {
          state.zones[zk].drive = state.zones[zk].drive || {};
          state.zones[zk].drive[lg] = inp.value;
        }
      });
    }

    function renderZonesTable() {
      var tbody = document.getElementById('rh-zones-tbody');
      var pane = document.getElementById('rh-zones-pane');
      var lg = state.zoneLang;
      if (pane) {
        pane.setAttribute('data-lang-pane', lg);
      }
      document.querySelectorAll('[data-rh-cur-lang]').forEach(function (el) {
        el.textContent = lg.toUpperCase();
      });
      if (!tbody) {
        return;
      }
      var zKeys = Object.keys(state.zones);
      if (zKeys.length === 0) {
        tbody.innerHTML = '<tr><td colspan="4" class="adm-muted">No pickup zones found.</td></tr>';
        return;
      }
      var dirAttr = lg === 'ar' ? ' dir="rtl"' : '';
      tbody.innerHTML = zKeys.map(function (zk) {
        var z = state.zones[zk] || {};
        var lbl = (z.label && typeof z.label === 'object') ? (z.label[lg] || z.label.en || '') : '';
        var drv = (z.drive && typeof z.drive === 'object') ? (z.drive[lg] || z.drive.en || '') : '';
        return '<tr>' +
          '<td><code>' + esc(zk) + '</code></td>' +
          '<td><input type="text" class="adm-input adm-num" dir="ltr" data-zone-pickup="' + esc(zk) + '" value="' + esc(z.pickup || '') + '"></td>' +
          '<td><input type="text" class="adm-input" data-zone-label="' + esc(zk) + '" value="' + esc(lbl) + '"' + dirAttr + '></td>' +
          '<td><input type="text" class="adm-input" data-zone-drive="' + esc(zk) + '" value="' + esc(drv) + '"' + dirAttr + '></td>' +
          '</tr>';
      }).join('');
    }

    function renderHotelsTable() {
      var cntEl = document.getElementById('rh-hotels-count');
      if (cntEl) {
        cntEl.textContent = String(state.hotels.length);
      }
      var tbody = document.getElementById('rh-hotels-tbody');
      if (!tbody) {
        return;
      }
      var q = ((document.getElementById('rh-hotel-search') || {}).value || '').trim().toLowerCase();
      var zFilter = ((document.getElementById('rh-hotel-filter-zone') || {}).value || 'all');

      var filtered = [];
      state.hotels.forEach(function (h, idx) {
        if (zFilter !== 'all' && h.zone !== zFilter) {
          return;
        }
        if (q) {
          var hay = ((h.name || '') + ' ' + (h.kw || '') + ' ' + (h.zone || '')).toLowerCase();
          if (hay.indexOf(q) === -1) {
            return;
          }
        }
        filtered.push({ hotel: h, idx: idx });
      });

      if (filtered.length === 0) {
        tbody.innerHTML = '<tr><td colspan="5" class="adm-muted">No matching Sharm resorts found.</td></tr>';
        return;
      }

      tbody.innerHTML = filtered.map(function (entry) {
        var h = entry.hotel;
        var zObj = state.zones[h.zone] || {};
        var pickup = zObj.pickup || '—';
        var onsiteBadge = h.onsite ? ' <span class="adm-badge adm-badge--emerald">On-Site Base</span>' : '';
        return '<tr>' +
          '<td><strong>' + esc(h.name || '') + '</strong>' + onsiteBadge + '</td>' +
          '<td><span class="adm-badge adm-badge--cyan">' + esc(h.zone || '') + '</span></td>' +
          '<td class="adm-num">' + esc(pickup) + '</td>' +
          '<td class="adm-muted">' + esc(h.kw || '') + '</td>' +
          '<td class="adm-actions">' +
          '<button type="button" class="adm-btn adm-btn--ghost adm-btn--sm" data-rh-edit-hotel="' + entry.idx + '">Edit</button>' +
          '<button type="button" class="adm-btn adm-btn--danger adm-btn--sm" data-rh-del-hotel="' + entry.idx + '">Delete</button>' +
          '</td></tr>';
      }).join('');
    }

    SC.renderLangTabs(document.getElementById('rh-zones-lang-tabs'), function (pickedLang) {
      syncZonesDomToState();
      state.zoneLang = pickedLang;
      renderZonesTable();
    }, 'en');

    var panel = document.getElementById('admin-tab-reviews-hotels');
    if (panel) {
      panel.addEventListener('click', async function (ev) {
        var subBtn = ev.target.closest('[data-rh-subtab]');
        if (subBtn) {
          var targetPane = subBtn.getAttribute('data-rh-subtab');
          panel.querySelectorAll('[data-rh-subtab]').forEach(function (b) {
            b.classList.toggle('is-active', b === subBtn);
          });
          panel.querySelectorAll('[data-rh-pane]').forEach(function (p) {
            p.hidden = p.getAttribute('data-rh-pane') !== targetPane;
          });
          return;
        }

        var editRev = ev.target.closest('[data-rh-edit-rev]');
        if (editRev) {
          var rIdx = parseInt(editRev.getAttribute('data-rh-edit-rev') || '-1', 10);
          var r = state.reviews[rIdx];
          var form = document.getElementById('rh-review-form');
          if (r && form) {
            form.hidden = false;
            (document.getElementById('rh-rev-id') || {}).value = r.id || '';
            (document.getElementById('rh-rev-author') || {}).value = r.author || '';
            (document.getElementById('rh-rev-rating') || {}).value = String(r.rating || 5);
            (document.getElementById('rh-rev-time') || {}).value = r.time || 'Google Review';
            (document.getElementById('rh-rev-url') || {}).value = r.url || '';
            (document.getElementById('rh-rev-text') || {}).value = r.text || '';
          }
          return;
        }

        var delRev = ev.target.closest('[data-rh-del-rev]');
        if (delRev) {
          var drIdx = parseInt(delRev.getAttribute('data-rh-del-rev') || '-1', 10);
          var targetRev = state.reviews[drIdx];
          if (!targetRev) {
            return;
          }
          try {
            var res = await SC.apiPost('reviews.delete_review', { id: targetRev.id || '', index: drIdx });
            state.reviews = Array.isArray(res.reviews) ? res.reviews : state.reviews;
            renderReviewsTable();
            SC.toast('Featured review removed.', 'success');
          } catch (err) {
            SC.toast(err.message || 'Failed to delete review.', 'error');
          }
          return;
        }

        var editHotel = ev.target.closest('[data-rh-edit-hotel]');
        if (editHotel) {
          var hIdx = parseInt(editHotel.getAttribute('data-rh-edit-hotel') || '-1', 10);
          var h = state.hotels[hIdx];
          var hForm = document.getElementById('rh-hotel-form');
          if (h && hForm) {
            hForm.hidden = false;
            (document.getElementById('rh-hotel-orig-name') || {}).value = h.name || '';
            (document.getElementById('rh-hotel-name') || {}).value = h.name || '';
            (document.getElementById('rh-hotel-zone') || {}).value = h.zone || 'montazah';
            (document.getElementById('rh-hotel-kw') || {}).value = h.kw || '';
            (document.getElementById('rh-hotel-onsite') || {}).checked = !!h.onsite;
          }
          return;
        }

        var delHotel = ev.target.closest('[data-rh-del-hotel]');
        if (delHotel) {
          var dhIdx = parseInt(delHotel.getAttribute('data-rh-del-hotel') || '-1', 10);
          var targetHotel = state.hotels[dhIdx];
          if (!targetHotel) {
            return;
          }
          try {
            var delRes = await SC.apiPost('hotels.delete_hotel', { name: targetHotel.name });
            if (Array.isArray(delRes.hotels)) {
              state.hotels = delRes.hotels;
            }
            renderHotelsTable();
            SC.toast('Deleted resort: ' + targetHotel.name, 'success');
          } catch (err) {
            SC.toast(err.message || 'Failed to delete hotel.', 'error');
          }
        }
      });
    }

    var saveCfgBtn = document.getElementById('rh-btn-save-cfg');
    if (saveCfgBtn) {
      saveCfgBtn.addEventListener('click', async function () {
        var cnt = Math.max(3270, parseInt((document.getElementById('rh-review-count') || {}).value || '3270', 10) || 3270);
        var rat = parseFloat((document.getElementById('rh-rating') || {}).value || '4.9') || 4.9;
        var flr = Math.max(3270, parseInt((document.getElementById('rh-floor-count') || {}).value || '3270', 10) || 3270);
        var pid = ((document.getElementById('rh-place-id') || {}).value || '').trim();
        var mo = !!((document.getElementById('rh-manual-override') || {}).checked);
        var as = !!((document.getElementById('rh-auto-sync') || {}).checked);

        try {
          var res = await SC.apiPost('reviews.save_config', {
            review_count: cnt,
            rating: rat,
            floor_count: flr,
            place_id: pid,
            manual_override: mo,
            auto_sync: as
          });
          if (res.reviews_config) {
            state.reviewsConfig = res.reviews_config;
            renderReviewsConfig();
          }
          SC.toast('Saved Google Reviews settings (3,270+ floor active)!', 'success');
        } catch (err) {
          SC.toast(err.message || 'Failed to save reviews settings.', 'error');
        }
      });
    }

    var syncBtn = document.getElementById('rh-btn-sync-gbp');
    if (syncBtn) {
      syncBtn.addEventListener('click', async function () {
        syncBtn.disabled = true;
        var pid = ((document.getElementById('rh-place-id') || {}).value || '').trim();
        try {
          var res = await SC.apiPost('reviews.sync', { place_id: pid });
          state.reviewsConfig.review_count = res.review_count || state.reviewsConfig.review_count;
          state.reviewsConfig.rating = res.rating || state.reviewsConfig.rating;
          state.reviewsConfig.source = res.source || 'sync';
          state.reviewsConfig.synced_at = res.synced_at || '';
          renderReviewsConfig();
          SC.toast('Synced GBP: ' + Number(res.review_count || 3270).toLocaleString('en-US') + ' reviews (' + res.rating + '★)!', 'success');
        } catch (err) {
          SC.toast(err.message || 'GBP sync failed.', 'error');
        } finally {
          syncBtn.disabled = false;
        }
      });
    }

    var newRevBtn = document.getElementById('rh-btn-new-review');
    var revForm = document.getElementById('rh-review-form');
    if (newRevBtn && revForm) {
      newRevBtn.addEventListener('click', function () {
        revForm.reset();
        (document.getElementById('rh-rev-id') || {}).value = '';
        (document.getElementById('rh-rev-time') || {}).value = 'Google Review';
        revForm.hidden = false;
      });
    }
    var cancelRevBtn = document.getElementById('rh-rev-cancel');
    if (cancelRevBtn && revForm) {
      cancelRevBtn.addEventListener('click', function () {
        revForm.hidden = true;
      });
    }
    if (revForm) {
      revForm.addEventListener('submit', async function (ev) {
        ev.preventDefault();
        var reviewObj = {
          id: ((document.getElementById('rh-rev-id') || {}).value || '').trim(),
          author: ((document.getElementById('rh-rev-author') || {}).value || '').trim(),
          rating: parseInt((document.getElementById('rh-rev-rating') || {}).value || '5', 10) || 5,
          time: ((document.getElementById('rh-rev-time') || {}).value || 'Google Review').trim(),
          url: ((document.getElementById('rh-rev-url') || {}).value || '').trim(),
          text: ((document.getElementById('rh-rev-text') || {}).value || '').trim()
        };
        if (!reviewObj.text) {
          SC.toast('Please enter the guest review quote.', 'error');
          return;
        }
        try {
          var res = await SC.apiPost('reviews.add_review', { featured_review: reviewObj });
          if (Array.isArray(res.reviews)) {
            state.reviews = res.reviews;
          }
          revForm.hidden = true;
          renderReviewsTable();
          SC.toast('Featured 5★ guest review published!', 'success');
        } catch (err) {
          SC.toast(err.message || 'Failed to save featured review.', 'error');
        }
      });
    }

    var saveZonesBtn = document.getElementById('rh-btn-save-zones');
    if (saveZonesBtn) {
      saveZonesBtn.addEventListener('click', async function () {
        syncZonesDomToState();
        try {
          var res = await SC.apiPost('hotels.save_zones', { zones: state.zones });
          if (res.zones) {
            state.zones = res.zones;
          }
          renderZonesTable();
          renderHotelsTable();
          SC.toast('Saved all 6 Sharm transfer zones across 8 languages!', 'success');
        } catch (err) {
          SC.toast(err.message || 'Failed to save zones.', 'error');
        }
      });
    }

    var newHotelBtn = document.getElementById('rh-btn-new-hotel');
    var hotelForm = document.getElementById('rh-hotel-form');
    if (newHotelBtn && hotelForm) {
      newHotelBtn.addEventListener('click', function () {
        hotelForm.reset();
        (document.getElementById('rh-hotel-orig-name') || {}).value = '';
        hotelForm.hidden = false;
      });
    }
    var cancelHotelBtn = document.getElementById('rh-hotel-cancel');
    if (cancelHotelBtn && hotelForm) {
      cancelHotelBtn.addEventListener('click', function () {
        hotelForm.hidden = true;
      });
    }
    if (hotelForm) {
      hotelForm.addEventListener('submit', async function (ev) {
        ev.preventDefault();
        var hotelObj = {
          original_name: ((document.getElementById('rh-hotel-orig-name') || {}).value || '').trim(),
          name: ((document.getElementById('rh-hotel-name') || {}).value || '').trim(),
          zone: ((document.getElementById('rh-hotel-zone') || {}).value || 'montazah').trim(),
          kw: ((document.getElementById('rh-hotel-kw') || {}).value || '').trim(),
          onsite: !!((document.getElementById('rh-hotel-onsite') || {}).checked)
        };
        if (!hotelObj.name) {
          SC.toast('Resort name is required.', 'error');
          return;
        }
        try {
          var res = await SC.apiPost('hotels.save_hotel', { hotel: hotelObj });
          if (Array.isArray(res.hotels)) {
            state.hotels = res.hotels;
          }
          hotelForm.hidden = true;
          renderHotelsTable();
          SC.toast('Saved Sharm resort: ' + hotelObj.name + '!', 'success');
        } catch (err) {
          SC.toast(err.message || 'Failed to save resort.', 'error');
        }
      });
    }

    var hSearch = document.getElementById('rh-hotel-search');
    if (hSearch) {
      hSearch.addEventListener('input', renderHotelsTable);
    }
    var hZoneFilter = document.getElementById('rh-hotel-filter-zone');
    if (hZoneFilter) {
      hZoneFilter.addEventListener('change', renderHotelsTable);
    }

    window.addEventListener('sc:admin:tabchange', function (ev) {
      if (ev.detail && ev.detail.tab === 'reviews-hotels' && !state.loaded) {
        loadData();
      }
    });

    if (SC.activeTab === 'reviews-hotels') {
      loadData();
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initReviewsHotelsModule);
  } else {
    initReviewsHotelsModule();
  }
})();
