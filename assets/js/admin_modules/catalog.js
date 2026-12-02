/**
 * Sea College Dive Club — Admin CMS Module: F4 Catalog & Pricing Manager (`assets/js/admin_modules/catalog.js`).
 *
 * Strictly vanilla JS, zero inline handlers, full 8-language (`en,ru,it,pl,de,fr,ar,zh`) support,
 * cross-module Media Picker integration, and instant LiteSpeed cache purge feedback.
 */
(function () {
  'use strict';

  var state = {
    loaded: false,
    loading: false,
    categories: [],
    items: [],
    groupOrders: {},
    globalDiscount: { discount_pct: 0, activate: 'AUTO', include_addons: false, promo_label: '' },
    categoryDiscounts: {},
    editMode: 'edit', // 'create' | 'edit'
    currentId: '',
    activeLang: 'en',
    activeSeoLang: 'en',
    draftItem: null,
    draftSeo: null
  };

  function esc(v) {
    return window.SC_ADMIN ? window.SC_ADMIN.esc(v) : String(v == null ? '' : v);
  }

  function langs() {
    return (window.SC_ADMIN && Array.isArray(window.SC_ADMIN.langs))
      ? window.SC_ADMIN.langs
      : ['en', 'ru', 'it', 'pl', 'de', 'fr', 'ar', 'zh'];
  }

  function deepClone(obj) {
    return JSON.parse(JSON.stringify(obj || {}));
  }

  async function loadCatalogState(force) {
    if (state.loading || (state.loaded && !force)) {
      return;
    }
    var summaryBar = document.getElementById('sc-cat-summary-bar');
    if (summaryBar) {
      summaryBar.textContent = 'Loading catalog & EUR pricing…';
    }
    state.loading = true;
    try {
      var data = await window.SC_ADMIN.apiGet('catalog.init');
      state.categories = Array.isArray(data.categories) ? data.categories : [];
      state.items = Array.isArray(data.items) ? data.items : [];
      state.groupOrders = data.group_orders || {};
      state.globalDiscount = data.global_discount || state.globalDiscount;
      state.categoryDiscounts = data.category_discounts || {};
      state.loaded = true;

      populateCategoryFilters();
      populateBatchDiscountForm();
      renderCatalogGroups();
    } catch (err) {
      if (summaryBar) {
        summaryBar.textContent = 'Failed to load catalog: ' + (err.message || 'Error');
      }
      window.SC_ADMIN.toast(err.message || 'Failed to load catalog.', 'error');
    } finally {
      state.loading = false;
    }
  }

  function populateCategoryFilters() {
    var catSel = document.getElementById('sc-cat-filter-cat');
    var grpSel = document.getElementById('sc-cat-filter-group');
    var modalCatSel = document.getElementById('sc-ci-category');
    if (catSel) {
      var prevCat = catSel.value || 'all';
      catSel.innerHTML = '<option value="all">All Categories</option>' +
        state.categories.map(function (c) {
          var lbl = (c.label && c.label.en) ? c.label.en : c.id;
          return '<option value="' + esc(c.id) + '">' + esc(c.icon + ' ' + lbl) + '</option>';
        }).join('');
      catSel.value = prevCat;
    }
    if (modalCatSel) {
      modalCatSel.innerHTML = state.categories.map(function (c) {
        var lbl = (c.label && c.label.en) ? c.label.en : c.id;
        return '<option value="' + esc(c.id) + '">' + esc(lbl + ' (' + c.id + ')') + '</option>';
      }).join('');
    }
    syncGroupFilterDropdown(grpSel, catSel ? catSel.value : 'all');
  }

  function syncGroupFilterDropdown(grpSel, selectedCat) {
    if (!grpSel) {
      return;
    }
    var prev = grpSel.value || 'all';
    var opts = ['<option value="all">All Groups</option>'];
    state.categories.forEach(function (c) {
      if (selectedCat && selectedCat !== 'all' && c.id !== selectedCat) {
        return;
      }
      (c.groups || []).forEach(function (g) {
        var gTitle = (g.title && g.title.en) ? g.title.en : g.id;
        opts.push('<option value="' + esc(c.id + ':' + g.id) + '">' + esc(gTitle) + '</option>');
      });
    });
    grpSel.innerHTML = opts.join('');
    if (Array.from(grpSel.options).some(function (o) { return o.value === prev; })) {
      grpSel.value = prev;
    }
  }

  function syncModalGroupDropdown(catId, preferredGrp) {
    var modalGrp = document.getElementById('sc-ci-group');
    if (!modalGrp) {
      return;
    }
    var catObj = state.categories.find(function (c) { return c.id === catId; }) || state.categories[0];
    if (!catObj) {
      modalGrp.innerHTML = '';
      return;
    }
    modalGrp.innerHTML = (catObj.groups || []).map(function (g) {
      var gTitle = (g.title && g.title.en) ? g.title.en : g.id;
      return '<option value="' + esc(g.id) + '">' + esc(gTitle + ' (' + g.id + ')') + '</option>';
    }).join('');
    if (preferredGrp && Array.from(modalGrp.options).some(function (o) { return o.value === preferredGrp; })) {
      modalGrp.value = preferredGrp;
    }
  }

  function populateBatchDiscountForm() {
    var g = state.globalDiscount || {};
    var c = state.categoryDiscounts || {};
    var setVal = function (id, val) {
      var el = document.getElementById(id);
      if (el) {
        el.value = val != null ? String(val) : '';
      }
    };
    setVal('sc-disc-global-act', g.activate || 'AUTO');
    setVal('sc-disc-global-pct', g.discount_pct != null ? g.discount_pct : 0);
    setVal('sc-disc-promo-label', g.promo_label || '');
    var incEl = document.getElementById('sc-disc-inc-addons');
    if (incEl) {
      incEl.checked = !!g.include_addons;
    }
    setVal('sc-disc-cat-dives', c['dive-packages'] || 0);
    setVal('sc-disc-cat-courses', c['padi-courses'] || 0);
    setVal('sc-disc-cat-offers', c['offers'] || 0);
    setVal('sc-disc-cat-snorkel', c['snorkeling'] || 0);
  }

  function renderCatalogGroups() {
    var wrap = document.getElementById('sc-cat-groups-wrap');
    var summaryBar = document.getElementById('sc-cat-summary-bar');
    if (!wrap) {
      return;
    }

    var searchQ = ((document.getElementById('sc-cat-search') || {}).value || '').trim().toLowerCase();
    var filterCat = ((document.getElementById('sc-cat-filter-cat') || {}).value || 'all');
    var filterGrp = ((document.getElementById('sc-cat-filter-group') || {}).value || 'all');
    var filterVis = ((document.getElementById('sc-cat-filter-vis') || {}).value || 'all');

    var itemById = {};
    state.items.forEach(function (it) {
      itemById[it.id] = it;
    });

    var matchedCount = 0;
    var hiddenCount = 0;
    state.items.forEach(function (it) {
      if (it.hidden) {
        hiddenCount++;
      }
    });

    var htmlBlocks = [];

    state.categories.forEach(function (cat) {
      if (filterCat !== 'all' && cat.id !== filterCat) {
        return;
      }
      var catTitle = (cat.label && cat.label.en) ? cat.label.en : cat.id;

      (cat.groups || []).forEach(function (grp) {
        var grpKey = cat.id + ':' + grp.id;
        if (filterGrp !== 'all' && grpKey !== filterGrp) {
          return;
        }

        var grpItems = [];
        (grp.item_ids || []).forEach(function (iid) {
          var it = itemById[iid];
          if (!it) {
            return;
          }
          if (filterVis === 'visible' && it.hidden) {
            return;
          }
          if (filterVis === 'hidden' && !it.hidden) {
            return;
          }
          if (filterVis === 'discounted' && !(it.regular_price && it.price != null && Number(it.regular_price) > Number(it.price))) {
            return;
          }
          if (filterVis === 'custom' && !it.is_custom) {
            return;
          }
          if (searchQ) {
            var hay = [
              it.id,
              it.slug,
              it.category,
              it.group,
              it.i18n && it.i18n.en ? it.i18n.en.name : '',
              it.i18n && it.i18n.ar ? it.i18n.ar.name : '',
              it.i18n && it.i18n.ru ? it.i18n.ru.name : '',
              it.badge && it.badge.en ? it.badge.en : ''
            ].join(' ').toLowerCase();
            if (hay.indexOf(searchQ) === -1) {
              return;
            }
          }
          grpItems.push(it);
          matchedCount++;
        });

        if (grpItems.length === 0) {
          return;
        }

        var grpTitle = (grp.title && grp.title.en) ? grp.title.en : grp.id;
        var rowsHtml = grpItems.map(function (it, idx) {
          var enName = (it.i18n && it.i18n.en && it.i18n.en.name) ? it.i18n.en.name : it.id;
          var enDur = (it.i18n && it.i18n.en && it.i18n.en.duration) ? it.i18n.en.duration : '';
          var priceCell = '';
          if (it.price === null || it.price_on_request) {
            priceCell = '<span class="adm-badge adm-badge--muted">On Request</span>';
          } else if (it.regular_price && Number(it.regular_price) > Number(it.price)) {
            priceCell = '<strong class="adm-num">€' + esc(it.price) + '</strong> ' +
              '<del class="adm-muted adm-num">€' + esc(it.regular_price) + '</del> ' +
              '<span class="adm-badge adm-badge--emerald">-' + esc(it.discount_pct || '') + '%</span>';
          } else {
            priceCell = '<strong class="adm-num">€' + esc(it.price) + '</strong>';
          }
          if (it.unit) {
            priceCell += ' <small class="adm-muted">/' + esc(it.unit) + '</small>';
          }

          var badges = [];
          if (it.hidden) {
            badges.push('<span class="adm-badge adm-badge--rose">Hidden</span>');
          } else {
            badges.push('<span class="adm-badge adm-badge--emerald">Live</span>');
          }
          if (it.popular) {
            badges.push('<span class="adm-badge adm-badge--amber">★ Popular</span>');
          }
          if (it.badge && it.badge.en) {
            badges.push('<span class="adm-badge adm-badge--cyan">' + esc(it.badge.en) + '</span>');
          }
          if (it.is_custom) {
            badges.push('<span class="adm-badge adm-badge--muted">Custom</span>');
          }

          var pubHref = it.slug ? ('/' + (it.section === 'courses' ? 'courses' : 'tours') + '/' + it.slug) : '/prices';

          return '<tr data-cat-item-row="' + esc(it.id) + '" data-cat-grp-key="' + esc(grpKey) + '">' +
            '<td><code>' + esc(it.id) + '</code></td>' +
            '<td>' +
              '<strong>' + esc(enName) + '</strong>' +
              (it.slug ? ('<div class="adm-help"><code>/' + esc(it.section) + '/' + esc(it.slug) + '</code></div>') : '') +
            '</td>' +
            '<td>' + priceCell + '</td>' +
            '<td>' + esc(enDur || '—') + '</td>' +
            '<td><div class="adm-actions">' + badges.join('') + '</div></td>' +
            '<td>' +
              '<div class="adm-actions">' +
                '<button type="button" class="adm-btn adm-btn--ghost adm-btn--sm" data-cat-move="up" data-id="' + esc(it.id) + '" data-grp="' + esc(grpKey) + '"' + (idx === 0 ? ' disabled' : '') + ' title="Move Up">↑</button>' +
                '<button type="button" class="adm-btn adm-btn--ghost adm-btn--sm" data-cat-move="down" data-id="' + esc(it.id) + '" data-grp="' + esc(grpKey) + '"' + (idx === grpItems.length - 1 ? ' disabled' : '') + ' title="Move Down">↓</button>' +
                '<button type="button" class="adm-btn adm-btn--primary adm-btn--sm" data-cat-edit="' + esc(it.id) + '">✏️ Edit</button>' +
                '<button type="button" class="adm-btn adm-btn--ghost adm-btn--sm" data-cat-dup="' + esc(it.id) + '" title="Duplicate">⧉ Copy</button>' +
                '<button type="button" class="adm-btn adm-btn--amber adm-btn--sm" data-cat-vis="' + esc(it.id) + '" data-hidden="' + (it.hidden ? '1' : '0') + '">' + (it.hidden ? '👁️ Show' : '🙈 Hide') + '</button>' +
                (!it.hidden ? ('<a href="' + esc(pubHref) + '" target="_blank" rel="noopener" class="adm-btn adm-btn--ghost adm-btn--sm" title="View on site">↗</a>') : '') +
              '</div>' +
            '</td>' +
          '</tr>';
        }).join('');

        htmlBlocks.push(
          '<div class="adm-card" data-cat-group-card="' + esc(grpKey) + '">' +
            '<div class="adm-card__head adm-card__head--between">' +
              '<div>' +
                '<span class="adm-overline">' + esc(cat.icon + ' ' + catTitle) + '</span>' +
                '<h3 class="adm-card__title">' + esc(grpTitle) + ' <small class="adm-muted">(' + grpItems.length + ')</small></h3>' +
              '</div>' +
              '<button type="button" class="adm-btn adm-btn--ghost adm-btn--sm" data-cat-add-in-grp="' + esc(grpKey) + '">＋ Add Here</button>' +
            '</div>' +
            '<div class="adm-table-wrap">' +
              '<table class="adm-table">' +
                '<thead><tr><th>ID</th><th>Service / Slug</th><th>EUR Price</th><th>Duration</th><th>Status &amp; Badges</th><th>Actions</th></tr></thead>' +
                '<tbody>' + rowsHtml + '</tbody>' +
              '</table>' +
            '</div>' +
          '</div>'
        );
      });
    });

    wrap.innerHTML = htmlBlocks.length > 0
      ? htmlBlocks.join('')
      : '<div class="adm-card"><p class="adm-muted">No catalog items match your current filter.</p></div>';

    if (summaryBar) {
      summaryBar.textContent = 'Showing ' + matchedCount + ' of ' + state.items.length + ' total items (' + hiddenCount + ' hidden) · 8 languages active.';
    }
  }

  /* -----------------------------------------------------------------------
   * Item Editor Modal State & Multi-Language Sync
   * --------------------------------------------------------------------- */
  function emptySeoDraft(id) {
    var i18n = {};
    langs().forEach(function (lg) {
      i18n[lg] = {
        h1: '', meta_title: '', meta_desc: '', aeo_answer: '',
        overview: [], specs: [], steps: [], included: [], excluded: [], ideal_for: [], faqs: []
      };
    });
    return { id: id || '', related: [], i18n: i18n };
  }

  function flushCurrentLangInputsToDraft() {
    if (!state.draftItem) {
      return;
    }
    var lg = state.activeLang || 'en';
    if (!state.draftItem.i18n[lg]) {
      state.draftItem.i18n[lg] = { name: '', desc: '', duration: '' };
    }
    var nameEl = document.getElementById('sc-ci-name');
    var descEl = document.getElementById('sc-ci-desc');
    var durEl = document.getElementById('sc-ci-duration');
    var badgeEl = document.getElementById('sc-ci-badge');
    if (nameEl) {
      state.draftItem.i18n[lg].name = nameEl.value;
    }
    if (descEl) {
      state.draftItem.i18n[lg].desc = descEl.value;
    }
    if (durEl) {
      state.draftItem.i18n[lg].duration = durEl.value;
    }
    if (badgeEl) {
      state.draftItem.badge[lg] = badgeEl.value;
    }
  }

  function renderActiveLangInputs() {
    if (!state.draftItem) {
      return;
    }
    var lg = state.activeLang || 'en';
    var pane = document.getElementById('sc-ci-lang-pane');
    if (pane) {
      pane.setAttribute('data-lang-pane', lg);
    }
    document.querySelectorAll('[data-ci-cur-lang]').forEach(function (el) {
      el.textContent = lg.toUpperCase();
    });
    var blk = (state.draftItem.i18n && state.draftItem.i18n[lg]) || { name: '', desc: '', duration: '' };
    var setV = function (id, v) {
      var el = document.getElementById(id);
      if (el) {
        el.value = v || '';
      }
    };
    setV('sc-ci-name', blk.name);
    setV('sc-ci-desc', blk.desc);
    setV('sc-ci-duration', blk.duration);
    setV('sc-ci-badge', (state.draftItem.badge && state.draftItem.badge[lg]) || '');
  }

  function parseLines(txt) {
    return String(txt || '')
      .split(/\r?\n/)
      .map(function (s) { return s.trim(); })
      .filter(Boolean);
  }

  function parsePairs(txt) {
    return parseLines(txt).map(function (line) {
      var parts = line.split('|');
      if (parts.length < 2) {
        return null;
      }
      var left = parts[0].trim();
      var right = parts.slice(1).join('|').trim();
      return (left && right) ? [left, right] : null;
    }).filter(Boolean);
  }

  function formatPairs(arr) {
    if (!Array.isArray(arr)) {
      return '';
    }
    return arr.map(function (p) {
      if (Array.isArray(p)) {
        return (p[0] || '') + ' | ' + (p[1] || '');
      }
      if (p && typeof p === 'object') {
        return (p.label || p.title || '') + ' | ' + (p.val || p.value || p.text || '');
      }
      return '';
    }).filter(Boolean).join('\n');
  }

  function flushCurrentSeoInputsToDraft() {
    if (!state.draftSeo) {
      return;
    }
    var relEl = document.getElementById('sc-ci-related');
    if (relEl) {
      state.draftSeo.related = relEl.value.split(',').map(function (s) { return s.trim(); }).filter(Boolean);
    }
    var lg = state.activeSeoLang || 'en';
    var blk = state.draftSeo.i18n[lg] || {};
    var val = function (id) {
      var el = document.getElementById(id);
      return el ? el.value : '';
    };
    blk.h1 = val('sc-seo-h1').trim();
    blk.meta_title = val('sc-seo-meta-title').trim();
    blk.meta_desc = val('sc-seo-meta-desc').trim();
    blk.aeo_answer = val('sc-seo-aeo').trim();
    blk.overview = parseLines(val('sc-seo-overview'));
    blk.specs = parsePairs(val('sc-seo-specs'));
    blk.steps = parsePairs(val('sc-seo-steps'));
    blk.included = parseLines(val('sc-seo-included'));
    blk.excluded = parseLines(val('sc-seo-excluded'));
    blk.ideal_for = parseLines(val('sc-seo-ideal'));

    var faqRows = document.querySelectorAll('#sc-seo-faqs-list [data-seo-faq-row]');
    var faqs = [];
    faqRows.forEach(function (r) {
      var qInp = r.querySelector('[data-seo-faq-q]');
      var aInp = r.querySelector('[data-seo-faq-a]');
      var q = qInp ? qInp.value.trim() : '';
      var a = aInp ? aInp.value.trim() : '';
      if (q && a) {
        faqs.push({ q: q, a: a });
      }
    });
    blk.faqs = faqs;
    state.draftSeo.i18n[lg] = blk;
  }

  function renderSeoFaqRows(faqs) {
    var listEl = document.getElementById('sc-seo-faqs-list');
    if (!listEl) {
      return;
    }
    var items = Array.isArray(faqs) ? faqs : [];
    if (items.length === 0) {
      listEl.innerHTML = '<p class="adm-help">No custom FAQ overrides set for this language (smart localized Search_Terms FAQs remain active until customized).</p>';
      return;
    }
    listEl.innerHTML = items.map(function (f, i) {
      var q = Array.isArray(f) ? (f[0] || '') : (f.q || '');
      var a = Array.isArray(f) ? (f[1] || '') : (f.a || '');
      return '<div class="adm-card" data-seo-faq-row="' + i + '">' +
        '<div class="adm-field">' +
          '<div class="adm-card__head--between">' +
            '<label class="adm-label">Question #' + (i + 1) + '</label>' +
            '<button type="button" class="adm-btn adm-btn--danger adm-btn--sm" data-remove-seo-faq="' + i + '">✕ Remove</button>' +
          '</div>' +
          '<input type="text" class="adm-input" data-seo-faq-q value="' + esc(q) + '" placeholder="Traveller question...">' +
        '</div>' +
        '<div class="adm-field">' +
          '<label class="adm-label">Answer #' + (i + 1) + '</label>' +
          '<textarea class="adm-textarea" rows="2" data-seo-faq-a placeholder="Direct factual answer...">' + esc(a) + '</textarea>' +
        '</div>' +
      '</div>';
    }).join('');
  }

  function renderActiveSeoInputs() {
    if (!state.draftSeo) {
      return;
    }
    var lg = state.activeSeoLang || 'en';
    var pane = document.getElementById('sc-ci-seo-pane');
    if (pane) {
      pane.setAttribute('data-lang-pane', lg);
    }
    document.querySelectorAll('[data-seo-cur-lang]').forEach(function (el) {
      el.textContent = lg.toUpperCase();
    });
    var relEl = document.getElementById('sc-ci-related');
    if (relEl) {
      relEl.value = (state.draftSeo.related || []).join(', ');
    }
    var blk = (state.draftSeo.i18n && state.draftSeo.i18n[lg]) || {};
    var setV = function (id, v) {
      var el = document.getElementById(id);
      if (el) {
        el.value = v || '';
      }
    };
    setV('sc-seo-h1', blk.h1 || '');
    setV('sc-seo-meta-title', blk.meta_title || '');
    setV('sc-seo-meta-desc', blk.meta_desc || '');
    setV('sc-seo-aeo', blk.aeo_answer || '');
    setV('sc-seo-overview', (blk.overview || []).join('\n'));
    setV('sc-seo-specs', formatPairs(blk.specs));
    setV('sc-seo-steps', formatPairs(blk.steps));
    setV('sc-seo-included', (blk.included || []).join('\n'));
    setV('sc-seo-excluded', (blk.excluded || []).join('\n'));
    setV('sc-seo-ideal', (blk.ideal_for || []).join('\n'));
    renderSeoFaqRows(blk.faqs || []);
  }

  function switchModalPane(paneName) {
    document.querySelectorAll('[data-cat-pane]').forEach(function (p) {
      p.hidden = p.getAttribute('data-cat-pane') !== paneName;
    });
    document.querySelectorAll('[data-cat-pane-btn]').forEach(function (b) {
      b.classList.toggle('is-active', b.getAttribute('data-cat-pane-btn') === paneName);
    });
  }

  function syncPriceInputsDisabled() {
    var onReq = document.getElementById('sc-ci-on-request');
    var wrap = document.getElementById('sc-ci-price-fields');
    if (!onReq || !wrap) {
      return;
    }
    var disabled = !!onReq.checked;
    wrap.querySelectorAll('input, select').forEach(function (inp) {
      if (inp.id !== 'sc-ci-child-eur') {
        inp.disabled = disabled;
      }
    });
  }

  async function openItemModal(mode, itemId, presetGroupKey) {
    state.editMode = mode;
    state.activeLang = 'en';
    state.activeSeoLang = 'en';
    switchModalPane('general');

    var titleEl = document.getElementById('sc-cat-modal-title');
    var idInp = document.getElementById('sc-ci-id');
    var delBtn = document.getElementById('sc-ci-btn-delete');

    if (mode === 'create') {
      var defaultCat = 'dive-packages';
      var defaultGrp = 'intro-dives';
      if (presetGroupKey && presetGroupKey.indexOf(':') !== -1) {
        var sp = presetGroupKey.split(':');
        defaultCat = sp[0];
        defaultGrp = sp[1];
      }
      var emptyI18n = {};
      var emptyBadge = {};
      langs().forEach(function (lg) {
        emptyI18n[lg] = { name: '', desc: '', duration: '' };
        emptyBadge[lg] = '';
      });
      state.currentId = '';
      state.draftItem = {
        id: '',
        is_custom: true,
        category: defaultCat,
        group: defaultGrp,
        section: (defaultCat === 'padi-courses' || defaultCat === 'offers') ? 'courses' : 'tours',
        slug: '',
        unit: '',
        img: 'hero.jpg',
        price: 85,
        standard_eur: 85,
        discount_price_eur: null,
        discount_pct: 0,
        activate_discount: 'AUTO',
        price_on_request: false,
        save: null,
        child_price: null,
        popular: false,
        hidden: false,
        badge: emptyBadge,
        i18n: emptyI18n
      };
      state.draftSeo = emptySeoDraft('');
      if (titleEl) {
        titleEl.textContent = '＋ Create New Trip / Course / Charter';
      }
      if (idInp) {
        idInp.readOnly = false;
      }
      if (delBtn) {
        delBtn.hidden = true;
      }
    } else {
      var found = state.items.find(function (x) { return x.id === itemId; });
      if (!found) {
        window.SC_ADMIN.toast('Item not found.', 'error');
        return;
      }
      state.currentId = found.id;
      state.draftItem = deepClone(found);
      state.draftSeo = emptySeoDraft(found.id);
      if (titleEl) {
        titleEl.textContent = '✏️ Edit Item: ' + ((found.i18n && found.i18n.en && found.i18n.en.name) || found.id);
      }
      if (idInp) {
        idInp.readOnly = true;
      }
      if (delBtn) {
        delBtn.hidden = !(found.is_custom || found.has_cms_override);
        delBtn.textContent = found.is_custom ? '🗑️ Delete Custom Item' : '↺ Reset to Default';
      }

      try {
        var seoRes = await window.SC_ADMIN.apiGet('catalog.get_item', { id: found.id });
        if (seoRes && seoRes.seo) {
          state.draftSeo = seoRes.seo;
        }
      } catch (_) {
        // Keep baseline empty draft if offline
      }
    }

    // Populate General fields
    var d = state.draftItem;
    var setVal = function (id, v) {
      var el = document.getElementById(id);
      if (el) {
        el.value = v == null ? '' : String(v);
      }
    };
    setVal('sc-ci-id', d.id);
    setVal('sc-ci-slug', d.slug);
    setVal('sc-ci-category', d.category);
    syncModalGroupDropdown(d.category, d.group);
    setVal('sc-ci-section', d.section || 'tours');
    setVal('sc-ci-unit', d.unit || '');
    setVal('sc-ci-img', d.img || 'hero.jpg');
    setVal('sc-ci-std-eur', d.standard_eur != null ? d.standard_eur : (d.price != null ? d.price : ''));
    setVal('sc-ci-act-disc', d.activate_discount || 'AUTO');
    setVal('sc-ci-disc-eur', d.discount_price_eur != null ? d.discount_price_eur : '');
    setVal('sc-ci-disc-pct', d.discount_pct || 0);
    setVal('sc-ci-save-eur', d.save != null ? d.save : '');
    setVal('sc-ci-child-eur', d.child_price != null ? d.child_price : '');

    var onReqEl = document.getElementById('sc-ci-on-request');
    if (onReqEl) {
      onReqEl.checked = !!(d.price_on_request || d.price === null);
    }
    var popEl = document.getElementById('sc-ci-popular');
    if (popEl) {
      popEl.checked = !!d.popular;
    }
    var hidEl = document.getElementById('sc-ci-hidden');
    if (hidEl) {
      hidEl.checked = !!d.hidden;
    }
    syncPriceInputsDisabled();

    // Render 8-lang switchers
    window.SC_ADMIN.renderLangTabs(document.getElementById('sc-ci-lang-tabs'), function (picked) {
      flushCurrentLangInputsToDraft();
      state.activeLang = picked;
      renderActiveLangInputs();
    }, 'en');

    window.SC_ADMIN.renderLangTabs(document.getElementById('sc-ci-seo-lang-tabs'), function (picked) {
      flushCurrentSeoInputsToDraft();
      state.activeSeoLang = picked;
      renderActiveSeoInputs();
    }, 'en');

    renderActiveLangInputs();
    renderActiveSeoInputs();
    window.SC_ADMIN.openModal('sc-cat-modal');
  }

  async function saveModalItem(ev) {
    ev.preventDefault();
    flushCurrentLangInputsToDraft();
    flushCurrentSeoInputsToDraft();

    var idVal = ((document.getElementById('sc-ci-id') || {}).value || '').trim();
    var slugVal = ((document.getElementById('sc-ci-slug') || {}).value || '').trim();
    var catVal = ((document.getElementById('sc-ci-category') || {}).value || 'dive-packages');
    var grpVal = ((document.getElementById('sc-ci-group') || {}).value || '');
    var secVal = ((document.getElementById('sc-ci-section') || {}).value || 'tours');
    var unitVal = ((document.getElementById('sc-ci-unit') || {}).value || '');
    var imgVal = ((document.getElementById('sc-ci-img') || {}).value || 'hero.jpg').trim();
    var onReq = !!((document.getElementById('sc-ci-on-request') || {}).checked);
    var stdRaw = ((document.getElementById('sc-ci-std-eur') || {}).value || '').trim();
    var actDisc = ((document.getElementById('sc-ci-act-disc') || {}).value || 'AUTO');
    var discEurRaw = ((document.getElementById('sc-ci-disc-eur') || {}).value || '').trim();
    var discPctRaw = ((document.getElementById('sc-ci-disc-pct') || {}).value || '').trim();
    var saveRaw = ((document.getElementById('sc-ci-save-eur') || {}).value || '').trim();
    var childRaw = ((document.getElementById('sc-ci-child-eur') || {}).value || '').trim();
    var popular = !!((document.getElementById('sc-ci-popular') || {}).checked);
    var hidden = !!((document.getElementById('sc-ci-hidden') || {}).checked);

    var payload = {
      id: idVal,
      is_custom: state.editMode === 'create' ? true : !!state.draftItem.is_custom,
      category: catVal,
      group: grpVal,
      section: secVal,
      slug: slugVal,
      unit: unitVal,
      img: imgVal,
      popular: popular,
      hidden: hidden,
      badge: state.draftItem.badge,
      i18n: state.draftItem.i18n,
      save: saveRaw !== '' ? Number(saveRaw) : null,
      child_price: childRaw !== '' ? Number(childRaw) : null
    };

    if (onReq) {
      payload.price = null;
      payload.price_on_request = true;
      payload.activate_discount = 'NO';
    } else {
      if (stdRaw === '' || Number(stdRaw) <= 0) {
        window.SC_ADMIN.toast('Enter a positive Standard EUR price or check "Price On Request".', 'error');
        return;
      }
      var stdNum = Number(stdRaw);
      var discEurNum = discEurRaw !== '' ? Number(discEurRaw) : null;
      var discPctNum = discPctRaw !== '' ? Number(discPctRaw) : 0;
      payload.price_on_request = false;
      payload.standard_eur = stdNum;
      payload.regular_price = stdNum;
      payload.activate_discount = actDisc;
      payload.discount_price_eur = (discEurNum !== null && discEurNum > 0) ? discEurNum : null;
      payload.discount_pct = discPctNum > 0 ? discPctNum : 0;
      if (actDisc !== 'NO' && discEurNum !== null && discEurNum > 0 && discEurNum < stdNum) {
        payload.price = discEurNum;
      } else if (actDisc !== 'NO' && discPctNum > 0) {
        payload.price = Math.max(1, Math.round(stdNum * (1 - discPctNum / 100)));
      } else {
        payload.price = stdNum;
      }
    }

    var saveBtn = document.getElementById('sc-ci-btn-save');
    if (saveBtn) {
      saveBtn.disabled = true;
    }
    try {
      var actionName = state.editMode === 'create' ? 'catalog.create_item' : 'catalog.save_item';
      var res = await window.SC_ADMIN.apiPost(actionName, payload);
      var savedId = (res && res.id) ? res.id : idVal;

      if (state.draftSeo && savedId) {
        await window.SC_ADMIN.apiPost('catalog.save_item_seo', {
          id: savedId,
          related: state.draftSeo.related || [],
          i18n: state.draftSeo.i18n || {}
        });
      }

      window.SC_ADMIN.closeModal('sc-cat-modal');
      window.SC_ADMIN.toast('Catalog item "' + savedId + '" saved & LiteSpeed cache purged!', 'success');
      await loadCatalogState(true);
    } catch (err) {
      window.SC_ADMIN.toast(err.message || 'Failed to save catalog item.', 'error');
    } finally {
      if (saveBtn) {
        saveBtn.disabled = false;
      }
    }
  }

  async function handleMoveItem(itemId, grpKey, direction) {
    var parts = grpKey.split(':');
    var cat = state.categories.find(function (c) { return c.id === parts[0]; });
    if (!cat) {
      return;
    }
    var grp = (cat.groups || []).find(function (g) { return g.id === parts[1]; });
    if (!grp || !Array.isArray(grp.item_ids)) {
      return;
    }
    var ids = grp.item_ids.slice();
    var idx = ids.indexOf(itemId);
    if (idx === -1) {
      return;
    }
    var targetIdx = direction === 'up' ? idx - 1 : idx + 1;
    if (targetIdx < 0 || targetIdx >= ids.length) {
      return;
    }
    var tmp = ids[idx];
    ids[idx] = ids[targetIdx];
    ids[targetIdx] = tmp;

    try {
      await window.SC_ADMIN.apiPost('catalog.reorder', {
        category: parts[0],
        group: parts[1],
        group_key: grpKey,
        order: ids
      });
      window.SC_ADMIN.toast('Group order updated & cache purged.', 'success');
      await loadCatalogState(true);
    } catch (err) {
      window.SC_ADMIN.toast(err.message || 'Reorder failed.', 'error');
    }
  }

  /* -----------------------------------------------------------------------
   * Event Wiring
   * --------------------------------------------------------------------- */
  function initCatalogModule() {
    var root = document.getElementById('sc-cat-root');
    if (!root || !window.SC_ADMIN || !window.SC_ADMIN.authenticated) {
      return;
    }

    // Search & Filters
    var searchInp = document.getElementById('sc-cat-search');
    var catSel = document.getElementById('sc-cat-filter-cat');
    var grpSel = document.getElementById('sc-cat-filter-group');
    var visSel = document.getElementById('sc-cat-filter-vis');

    if (searchInp) {
      searchInp.addEventListener('input', renderCatalogGroups);
    }
    if (catSel) {
      catSel.addEventListener('change', function () {
        syncGroupFilterDropdown(grpSel, catSel.value);
        renderCatalogGroups();
      });
    }
    if (grpSel) {
      grpSel.addEventListener('change', renderCatalogGroups);
    }
    if (visSel) {
      visSel.addEventListener('change', renderCatalogGroups);
    }

    var modalCat = document.getElementById('sc-ci-category');
    if (modalCat) {
      modalCat.addEventListener('change', function () {
        syncModalGroupDropdown(modalCat.value, '');
        var secEl = document.getElementById('sc-ci-section');
        if (secEl && state.editMode === 'create') {
          secEl.value = (modalCat.value === 'padi-courses' || modalCat.value === 'offers') ? 'courses' : 'tours';
        }
      });
    }

    var onReqEl = document.getElementById('sc-ci-on-request');
    if (onReqEl) {
      onReqEl.addEventListener('change', syncPriceInputsDisabled);
    }

    // Batch Discounts Drawer
    var discDrawer = document.getElementById('sc-cat-discounts-drawer');
    var discToggle = document.getElementById('sc-cat-toggle-discounts');
    var discClose = document.getElementById('sc-disc-close');
    var discForm = document.getElementById('sc-cat-discounts-form');
    if (discToggle && discDrawer) {
      discToggle.addEventListener('click', function () {
        discDrawer.hidden = !discDrawer.hidden;
      });
    }
    if (discClose && discDrawer) {
      discClose.addEventListener('click', function () {
        discDrawer.hidden = true;
      });
    }
    if (discForm) {
      discForm.addEventListener('submit', async function (ev) {
        ev.preventDefault();
        try {
          await window.SC_ADMIN.apiPost('catalog.save_discounts', {
            global_discount: {
              activate: (document.getElementById('sc-disc-global-act') || {}).value || 'AUTO',
              discount_pct: Number((document.getElementById('sc-disc-global-pct') || {}).value || 0),
              promo_label: (document.getElementById('sc-disc-promo-label') || {}).value || '',
              include_addons: !!((document.getElementById('sc-disc-inc-addons') || {}).checked)
            },
            category_discounts: {
              'dive-packages': Number((document.getElementById('sc-disc-cat-dives') || {}).value || 0),
              'padi-courses': Number((document.getElementById('sc-disc-cat-courses') || {}).value || 0),
              'offers': Number((document.getElementById('sc-disc-cat-offers') || {}).value || 0),
              'snorkeling': Number((document.getElementById('sc-disc-cat-snorkel') || {}).value || 0)
            }
          });
          window.SC_ADMIN.toast('Batch EUR discounts saved & synced to live_prices.json!', 'success');
          await loadCatalogState(true);
        } catch (err) {
          window.SC_ADMIN.toast(err.message || 'Batch discount save failed.', 'error');
        }
      });
    }

    // Refresh & Create Buttons
    var refreshBtn = document.getElementById('sc-cat-refresh');
    if (refreshBtn) {
      refreshBtn.addEventListener('click', function () {
        loadCatalogState(true);
      });
    }
    var createBtn = document.getElementById('sc-cat-btn-create');
    if (createBtn) {
      createBtn.addEventListener('click', function () {
        openItemModal('create', '', '');
      });
    }

    // Media Picker button inside modal
    var pickImgBtn = document.getElementById('sc-ci-pick-img');
    if (pickImgBtn) {
      pickImgBtn.addEventListener('click', function () {
        window.SC_ADMIN.openMediaPicker(function (pickedCatalogImg) {
          var imgInp = document.getElementById('sc-ci-img');
          if (imgInp && pickedCatalogImg) {
            imgInp.value = pickedCatalogImg;
          }
        }, { format: 'catalog', type: 'image' });
      });
    }

    // Add FAQ row inside SEO pane
    var addFaqBtn = document.getElementById('sc-seo-add-faq');
    if (addFaqBtn) {
      addFaqBtn.addEventListener('click', function () {
        flushCurrentSeoInputsToDraft();
        var lg = state.activeSeoLang || 'en';
        if (!state.draftSeo.i18n[lg].faqs) {
          state.draftSeo.i18n[lg].faqs = [];
        }
        state.draftSeo.i18n[lg].faqs.push({ q: '', a: '' });
        renderSeoFaqRows(state.draftSeo.i18n[lg].faqs);
        var rows = document.querySelectorAll('#sc-seo-faqs-list [data-seo-faq-q]');
        if (rows.length > 0) {
          rows[rows.length - 1].focus();
        }
      });
    }

    // Delete / Reset Item button inside modal
    var delBtn = document.getElementById('sc-ci-btn-delete');
    if (delBtn) {
      delBtn.addEventListener('click', async function () {
        if (!state.currentId) {
          return;
        }
        var label = state.draftItem && state.draftItem.is_custom
          ? ('Delete custom item "' + state.currentId + '"?')
          : ('Reset overrides for "' + state.currentId + '" back to factory baseline?');
        if (!window.confirm(label)) {
          return;
        }
        try {
          await window.SC_ADMIN.apiPost('catalog.delete_item', { id: state.currentId });
          window.SC_ADMIN.closeModal('sc-cat-modal');
          window.SC_ADMIN.toast('Updated "' + state.currentId + '" & purged cache.', 'success');
          await loadCatalogState(true);
        } catch (err) {
          window.SC_ADMIN.toast(err.message || 'Action failed.', 'error');
        }
      });
    }

    // Modal form submit
    var itemForm = document.getElementById('sc-cat-item-form');
    if (itemForm) {
      itemForm.addEventListener('submit', saveModalItem);
    }

    // Delegated clicks inside Catalog root & modal
    root.addEventListener('click', async function (ev) {
      var paneBtn = ev.target.closest('[data-cat-pane-btn]');
      if (paneBtn) {
        flushCurrentLangInputsToDraft();
        flushCurrentSeoInputsToDraft();
        switchModalPane(paneBtn.getAttribute('data-cat-pane-btn') || 'general');
        return;
      }

      var rmFaq = ev.target.closest('[data-remove-seo-faq]');
      if (rmFaq) {
        var rIdx = parseInt(rmFaq.getAttribute('data-remove-seo-faq') || '-1', 10);
        flushCurrentSeoInputsToDraft();
        var lg = state.activeSeoLang || 'en';
        if (state.draftSeo && state.draftSeo.i18n[lg] && Array.isArray(state.draftSeo.i18n[lg].faqs)) {
          state.draftSeo.i18n[lg].faqs.splice(rIdx, 1);
          renderSeoFaqRows(state.draftSeo.i18n[lg].faqs);
        }
        return;
      }

      var addGrpBtn = ev.target.closest('[data-cat-add-in-grp]');
      if (addGrpBtn) {
        openItemModal('create', '', addGrpBtn.getAttribute('data-cat-add-in-grp') || '');
        return;
      }

      var editBtn = ev.target.closest('[data-cat-edit]');
      if (editBtn) {
        openItemModal('edit', editBtn.getAttribute('data-cat-edit') || '', '');
        return;
      }

      var dupBtn = ev.target.closest('[data-cat-dup]');
      if (dupBtn) {
        var srcId = dupBtn.getAttribute('data-cat-dup') || '';
        try {
          var dupRes = await window.SC_ADMIN.apiPost('catalog.duplicate_item', { source_id: srcId });
          window.SC_ADMIN.toast('Duplicated "' + srcId + '" -> "' + (dupRes.id || '') + '"!', 'success');
          await loadCatalogState(true);
        } catch (err) {
          window.SC_ADMIN.toast(err.message || 'Duplicate failed.', 'error');
        }
        return;
      }

      var visBtn = ev.target.closest('[data-cat-vis]');
      if (visBtn) {
        var vid = visBtn.getAttribute('data-cat-vis') || '';
        var wasHidden = visBtn.getAttribute('data-hidden') === '1';
        try {
          await window.SC_ADMIN.apiPost('catalog.toggle_visibility', { id: vid, hidden: !wasHidden });
          window.SC_ADMIN.toast((!wasHidden ? 'Hidden "' : 'Restored "') + vid + '" & purged cache.', 'success');
          await loadCatalogState(true);
        } catch (err) {
          window.SC_ADMIN.toast(err.message || 'Visibility update failed.', 'error');
        }
        return;
      }

      var moveBtn = ev.target.closest('[data-cat-move]');
      if (moveBtn) {
        handleMoveItem(
          moveBtn.getAttribute('data-id') || '',
          moveBtn.getAttribute('data-grp') || '',
          moveBtn.getAttribute('data-cat-move') || 'up'
        );
      }
    });

    window.addEventListener('sc:admin:tabchange', function (ev) {
      if (ev.detail && ev.detail.tab === 'catalog') {
        loadCatalogState(false);
      }
    });

    if (window.SC_ADMIN.activeTab === 'catalog') {
      loadCatalogState(false);
    }
  }

  if (document.getElementById('sc-cat-root')) {
    initCatalogModule();
  } else if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initCatalogModule);
  } else {
    initCatalogModule();
  }
})();
