/**
 * Sea College Dive Club — Admin CMS Module: F5 Pages, Promo Banners, Guides,
 * `/faq` Hub, Per-Trip FAQs, PADI Courses Journey & 8-Lang Translations (`assets/js/admin_modules/content_i18n.js`).
 */
(function () {
  'use strict';

  var st = {
    loaded: false,
    loading: false,
    activeSubtab: 'pages',
    pageGroups: [],
    translations: { keys: [], baseline: {}, overrides: {}, effective: {} },
    pagesLang: 'en',
    pagesDirty: {}, // { lang: { key: val } }

    banners: { global_enabled: true, themes: {}, side_perks: {} },
    activeBannerTheme: 'bundles',
    bannerLang: 'en',
    draftBanner: null,
    draftSidePerks: {},

    guides: [],
    guideModalMode: 'edit',
    guideLang: 'en',
    draftGuide: null,

    faqCategories: {},
    activeFaqCat: 'pricing',
    faqModalIdx: null,
    faqModalLang: 'en',
    draftFaqEntry: null,

    catalogItems: [],
    activeTripId: 'owd',
    tripFaqLang: 'en',
    draftTripSeo: null,

    journey: { i18n: {}, keys: [] },
    journeyLang: 'en',
    draftJourney: {},

    stringsTargetLang: 'en',
    stringsDirty: {} // { lang: { key: val } }
  };

  function esc(v) {
    return window.SC_ADMIN ? window.SC_ADMIN.esc(v) : String(v == null ? '' : v);
  }

  function langs() {
    return (window.SC_ADMIN && Array.isArray(window.SC_ADMIN.langs))
      ? window.SC_ADMIN.langs
      : ['en', 'ru', 'it', 'pl', 'de', 'fr', 'ar', 'zh'];
  }

  function clone(o) {
    return JSON.parse(JSON.stringify(o || {}));
  }

  function linesToArr(txt) {
    return String(txt || '').split(/\r?\n/).map(function (s) { return s.trim(); }).filter(Boolean);
  }

  async function loadContentState(force) {
    if (st.loading || (st.loaded && !force)) {
      return;
    }
    st.loading = true;
    try {
      var data = await window.SC_ADMIN.apiGet('content.init');
      st.pageGroups = Array.isArray(data.page_groups) ? data.page_groups : [];
      st.translations = data.translations || st.translations;
      st.banners = data.banners || st.banners;
      st.guides = Array.isArray(data.guides) ? data.guides : [];
      st.faqCategories = data.categories || (data.faq_hub && data.faq_hub.categories) || {};
      st.journey = data.courses_journey || st.journey;
      st.draftJourney = clone(st.journey.i18n || {});
      st.catalogItems = Array.isArray(data.catalog_items) ? data.catalog_items : [];
      st.pagesDirty = {};
      st.stringsDirty = {};
      st.loaded = true;

      renderPagesEditor();
      loadBannerThemeIntoDraft(st.activeBannerTheme);
      renderGuidesTable();
      populateFaqCategorySelect();
      renderFaqHubList();
      populateTripFaqItemSelect();
      renderJourneyEditor();
      populateStringsLangSelect();
      renderStringsTable();
    } catch (err) {
      window.SC_ADMIN.toast(err.message || 'Failed to load content state.', 'error');
    } finally {
      st.loading = false;
    }
  }

  /* -----------------------------------------------------------------------
   * 1. Homepage Hero, Sections & About Us
   * --------------------------------------------------------------------- */
  function flushPagesDomToDirty() {
    var lg = st.pagesLang || 'en';
    var inputs = document.querySelectorAll('#sc-pages-groups-wrap [data-page-key]');
    inputs.forEach(function (inp) {
      var k = inp.getAttribute('data-page-key');
      if (!k) {
        return;
      }
      var curEff = (st.translations.effective[lg] && st.translations.effective[lg][k]) || '';
      if (inp.value !== curEff) {
        if (!st.pagesDirty[lg]) {
          st.pagesDirty[lg] = {};
        }
        st.pagesDirty[lg][k] = inp.value;
      }
    });
  }

  function renderPagesEditor() {
    var wrap = document.getElementById('sc-pages-groups-wrap');
    if (!wrap) {
      return;
    }
    var lg = st.pagesLang || 'en';
    wrap.setAttribute('data-lang-pane', lg);

    wrap.innerHTML = st.pageGroups.map(function (grp) {
      var fieldsHtml = (grp.fields || []).map(function (f) {
        var k = f.key;
        var val = (st.pagesDirty[lg] && st.pagesDirty[lg][k] !== undefined)
          ? st.pagesDirty[lg][k]
          : ((st.translations.effective[lg] && st.translations.effective[lg][k]) || '');
        var enRef = (st.translations.baseline.en && st.translations.baseline.en[k]) || '';
        var isOv = !!(st.translations.overrides[lg] && st.translations.overrides[lg][k]);
        var badge = isOv ? ' <span class="adm-badge adm-badge--emerald">Customized</span>' : '';
        var ctrl = f.type === 'textarea'
          ? '<textarea class="adm-textarea" rows="2" data-page-key="' + esc(k) + '">' + esc(val) + '</textarea>'
          : '<input type="text" class="adm-input" data-page-key="' + esc(k) + '" value="' + esc(val) + '">';
        var refHint = lg !== 'en' ? ('<span class="adm-help">EN: ' + esc(enRef) + '</span>') : '';
        return '<div class="adm-field' + (f.type === 'textarea' ? ' adm-field--full' : '') + '">' +
          '<label class="adm-label">' + esc(f.label) + ' <code>' + esc(k) + '</code>' + badge + '</label>' +
          ctrl + refHint +
        '</div>';
      }).join('');

      return '<div class="adm-card">' +
        '<h4 class="adm-card__title" style="margin-bottom:12px;">' + esc(grp.title) + ' (' + esc(lg.toUpperCase()) + ')</h4>' +
        '<div class="adm-form-grid">' + fieldsHtml + '</div>' +
      '</div>';
    }).join('');
  }

  async function savePagesCopy() {
    flushPagesDomToDirty();
    // Always capture active language values so clicking Save persists any edited fields
    var byLang = clone(st.pagesDirty);
    if (Object.keys(byLang).length === 0) {
      var curLg = st.pagesLang || 'en';
      byLang[curLg] = {};
      document.querySelectorAll('#sc-pages-groups-wrap [data-page-key]').forEach(function (inp) {
        var k = inp.getAttribute('data-page-key');
        if (k) {
          byLang[curLg][k] = inp.value;
        }
      });
    }
    try {
      await window.SC_ADMIN.apiPost('content.save_translations', { by_lang: byLang });
      window.SC_ADMIN.toast('Homepage & About Us copy saved & LiteSpeed cache purged!', 'success');
      await loadContentState(true);
    } catch (err) {
      window.SC_ADMIN.toast(err.message || 'Failed to save page copy.', 'error');
    }
  }

  /* -----------------------------------------------------------------------
   * 2. Site-Wide Promo Banners (5 Themes + Side Perks)
   * --------------------------------------------------------------------- */
  function loadBannerThemeIntoDraft(themeKey) {
    st.activeBannerTheme = themeKey;
    var src = (st.banners.themes && st.banners.themes[themeKey]) || null;
    if (!src) {
      return;
    }
    st.draftBanner = clone(src);
    st.draftSidePerks = clone(st.banners.side_perks || {});

    var sel = document.getElementById('sc-bnr-theme-select');
    if (sel) {
      sel.value = themeKey;
    }
    var enChk = document.getElementById('sc-bnr-enabled');
    if (enChk) {
      enChk.checked = !!st.draftBanner.enabled;
    }
    var extChk = document.getElementById('sc-bnr-ext');
    if (extChk) {
      extChk.checked = !!st.draftBanner.ext;
    }
    var setV = function (id, v) {
      var el = document.getElementById(id);
      if (el) {
        el.value = v || '';
      }
    };
    setV('sc-bnr-href', st.draftBanner.href);
    setV('sc-bnr-wa', st.draftBanner.wa);
    setV('sc-bnr-img', st.draftBanner.img);
    renderBannerLangInputs();
  }

  function flushBannerLangToDraft() {
    if (!st.draftBanner) {
      return;
    }
    var lg = st.bannerLang || 'en';
    if (!st.draftBanner.i18n[lg]) {
      st.draftBanner.i18n[lg] = {};
    }
    var val = function (id) {
      var el = document.getElementById(id);
      return el ? el.value : '';
    };
    st.draftBanner.i18n[lg].badge = val('sc-bnr-badge');
    st.draftBanner.i18n[lg].cta = val('sc-bnr-cta');
    st.draftBanner.i18n[lg].title = val('sc-bnr-title');
    st.draftBanner.i18n[lg].desc = val('sc-bnr-desc');
    st.draftSidePerks[lg] = linesToArr(val('sc-bnr-perks'));
  }

  function renderBannerLangInputs() {
    if (!st.draftBanner) {
      return;
    }
    var lg = st.bannerLang || 'en';
    var pane = document.getElementById('sc-bnr-lang-pane');
    if (pane) {
      pane.setAttribute('data-lang-pane', lg);
    }
    document.querySelectorAll('[data-bnr-cur-lang]').forEach(function (el) {
      el.textContent = lg.toUpperCase();
    });
    var blk = (st.draftBanner.i18n && st.draftBanner.i18n[lg]) || {};
    var setV = function (id, v) {
      var el = document.getElementById(id);
      if (el) {
        el.value = v || '';
      }
    };
    setV('sc-bnr-badge', blk.badge);
    setV('sc-bnr-cta', blk.cta);
    setV('sc-bnr-title', blk.title);
    setV('sc-bnr-desc', blk.desc);
    setV('sc-bnr-perks', (st.draftSidePerks[lg] || []).join('\n'));
  }

  async function saveActiveBanner() {
    if (!st.draftBanner) {
      return;
    }
    flushBannerLangToDraft();
    var payload = {
      theme: st.activeBannerTheme,
      enabled: !!((document.getElementById('sc-bnr-enabled') || {}).checked),
      ext: !!((document.getElementById('sc-bnr-ext') || {}).checked),
      href: ((document.getElementById('sc-bnr-href') || {}).value || '').trim(),
      wa: ((document.getElementById('sc-bnr-wa') || {}).value || '').trim(),
      img: ((document.getElementById('sc-bnr-img') || {}).value || '').trim(),
      i18n: st.draftBanner.i18n,
      side_perks: st.draftSidePerks
    };
    try {
      var res = await window.SC_ADMIN.apiPost('content.save_banner', payload);
      if (res && res.banners) {
        st.banners = res.banners;
        loadBannerThemeIntoDraft(st.activeBannerTheme);
      }
      window.SC_ADMIN.toast('Promo banner "' + st.activeBannerTheme + '" saved & cache purged!', 'success');
    } catch (err) {
      window.SC_ADMIN.toast(err.message || 'Failed to save promo banner.', 'error');
    }
  }

  /* -----------------------------------------------------------------------
   * 3. Red Sea Diving Guides Manager (/guides)
   * --------------------------------------------------------------------- */
  function renderGuidesTable() {
    var tbody = document.getElementById('sc-gde-tbody');
    if (!tbody) {
      return;
    }
    if (st.guides.length === 0) {
      tbody.innerHTML = '<tr><td colspan="6" class="adm-muted">No guides found.</td></tr>';
      return;
    }
    tbody.innerHTML = st.guides.map(function (g, idx) {
      var en = (g.i18n && g.i18n.en) || {};
      var statusBadge = g.hidden
        ? '<span class="adm-badge adm-badge--rose">Hidden (404)</span>'
        : '<span class="adm-badge adm-badge--emerald">Published</span>';
      return '<tr>' +
        '<td><code>' + esc(g.slug) + '</code></td>' +
        '<td><strong>' + esc(en.title || g.slug) + '</strong>' +
          (en.badge ? (' <span class="adm-badge adm-badge--cyan">' + esc(en.badge) + '</span>') : '') +
        '</td>' +
        '<td class="adm-num">' + esc(g.read_min) + ' min · ' + esc(g.updated) + '</td>' +
        '<td><code>' + esc((g.related_ids || []).join(', ') || '—') + '</code></td>' +
        '<td>' + statusBadge + '</td>' +
        '<td><div class="adm-actions">' +
          '<button type="button" class="adm-btn adm-btn--ghost adm-btn--sm" data-gde-move="up" data-slug="' + esc(g.slug) + '"' + (idx === 0 ? ' disabled' : '') + '>↑</button>' +
          '<button type="button" class="adm-btn adm-btn--ghost adm-btn--sm" data-gde-move="down" data-slug="' + esc(g.slug) + '"' + (idx === st.guides.length - 1 ? ' disabled' : '') + '>↓</button>' +
          '<button type="button" class="adm-btn adm-btn--primary adm-btn--sm" data-gde-edit="' + esc(g.slug) + '">✏️ Edit</button>' +
          '<button type="button" class="adm-btn adm-btn--amber adm-btn--sm" data-gde-vis="' + esc(g.slug) + '" data-hidden="' + (g.hidden ? '1' : '0') + '">' + (g.hidden ? '👁️ Show' : '🙈 Hide') + '</button>' +
          (!g.hidden ? ('<a href="/guides/' + esc(g.slug) + '" target="_blank" rel="noopener" class="adm-btn adm-btn--ghost adm-btn--sm">↗</a>') : '') +
        '</div></td>' +
      '</tr>';
    }).join('');
  }

  function flushGuideLangToDraft() {
    if (!st.draftGuide) {
      return;
    }
    var lg = st.guideLang || 'en';
    var blk = st.draftGuide.i18n[lg] || {};
    var val = function (id) {
      var el = document.getElementById(id);
      return el ? el.value : '';
    };
    blk.badge = val('sc-gm-badge').trim();
    blk.meta_title = val('sc-gm-meta-title').trim();
    blk.title = val('sc-gm-title').trim();
    blk.excerpt = val('sc-gm-excerpt').trim();
    blk.meta_desc = val('sc-gm-meta-desc').trim();
    blk.aeo_answer = val('sc-gm-aeo').trim();
    blk.key_facts = linesToArr(val('sc-gm-facts')).map(function (ln) {
      var p = ln.split('|');
      return p.length >= 2 ? [p[0].trim(), p.slice(1).join('|').trim()] : null;
    }).filter(Boolean);

    var secs = [];
    document.querySelectorAll('#sc-gm-sections-list [data-gm-sec-row]').forEach(function (r) {
      var h2 = (r.querySelector('[data-gm-sec-h2]') || {}).value || '';
      var pTxt = (r.querySelector('[data-gm-sec-p]') || {}).value || '';
      var bTxt = (r.querySelector('[data-gm-sec-b]') || {}).value || '';
      var paras = linesToArr(pTxt);
      var bullets = linesToArr(bTxt);
      if (h2.trim() || paras.length || bullets.length) {
        secs.push({ h2: h2.trim(), p: paras, bullets: bullets });
      }
    });
    blk.sections = secs;

    var faqs = [];
    document.querySelectorAll('#sc-gm-faqs-list [data-gm-faq-row]').forEach(function (r) {
      var q = ((r.querySelector('[data-gm-faq-q]') || {}).value || '').trim();
      var a = ((r.querySelector('[data-gm-faq-a]') || {}).value || '').trim();
      if (q && a) {
        faqs.push({ q: q, a: a });
      }
    });
    blk.faqs = faqs;
    st.draftGuide.i18n[lg] = blk;
  }

  function renderGuideSectionsList(secs) {
    var el = document.getElementById('sc-gm-sections-list');
    if (!el) {
      return;
    }
    var arr = Array.isArray(secs) ? secs : [];
    if (arr.length === 0) {
      el.innerHTML = '<p class="adm-help">No sections defined in this language yet.</p>';
      return;
    }
    el.innerHTML = arr.map(function (s, i) {
      var paras = Array.isArray(s.p) ? s.p.join('\n') : (s.p || '');
      var bullets = Array.isArray(s.bullets) ? s.bullets.join('\n') : '';
      return '<div class="adm-card" data-gm-sec-row="' + i + '">' +
        '<div class="adm-card__head--between" style="margin-bottom:8px;">' +
          '<strong class="adm-label">Section #' + (i + 1) + '</strong>' +
          '<button type="button" class="adm-btn adm-btn--danger adm-btn--sm" data-gm-rm-sec="' + i + '">✕ Remove</button>' +
        '</div>' +
        '<div class="adm-field"><label class="adm-label">H2 Heading</label><input type="text" class="adm-input" data-gm-sec-h2 value="' + esc(s.h2 || '') + '"></div>' +
        '<div class="adm-field"><label class="adm-label">Paragraphs (one per line)</label><textarea class="adm-textarea" rows="3" data-gm-sec-p>' + esc(paras) + '</textarea></div>' +
        '<div class="adm-field"><label class="adm-label">Bullet Points (optional, one per line)</label><textarea class="adm-textarea" rows="2" data-gm-sec-b>' + esc(bullets) + '</textarea></div>' +
      '</div>';
    }).join('');
  }

  function renderGuideFaqsList(faqs) {
    var el = document.getElementById('sc-gm-faqs-list');
    if (!el) {
      return;
    }
    var arr = Array.isArray(faqs) ? faqs : [];
    if (arr.length === 0) {
      el.innerHTML = '<p class="adm-help">No FAQs defined in this language yet.</p>';
      return;
    }
    el.innerHTML = arr.map(function (f, i) {
      return '<div class="adm-card" data-gm-faq-row="' + i + '">' +
        '<div class="adm-card__head--between" style="margin-bottom:6px;">' +
          '<strong class="adm-label">FAQ #' + (i + 1) + '</strong>' +
          '<button type="button" class="adm-btn adm-btn--danger adm-btn--sm" data-gm-rm-faq="' + i + '">✕ Remove</button>' +
        '</div>' +
        '<div class="adm-field"><input type="text" class="adm-input" data-gm-faq-q value="' + esc(f.q || '') + '" placeholder="Question..."></div>' +
        '<div class="adm-field"><textarea class="adm-textarea" rows="2" data-gm-faq-a placeholder="Answer...">' + esc(f.a || '') + '</textarea></div>' +
      '</div>';
    }).join('');
  }

  function renderGuideLangInputs() {
    if (!st.draftGuide) {
      return;
    }
    var lg = st.guideLang || 'en';
    var pane = document.getElementById('sc-gm-lang-pane');
    if (pane) {
      pane.setAttribute('data-lang-pane', lg);
    }
    document.querySelectorAll('[data-gm-cur-lang]').forEach(function (el) {
      el.textContent = lg.toUpperCase();
    });
    var blk = (st.draftGuide.i18n && st.draftGuide.i18n[lg]) || {};
    var setV = function (id, v) {
      var el = document.getElementById(id);
      if (el) {
        el.value = v || '';
      }
    };
    setV('sc-gm-badge', blk.badge);
    setV('sc-gm-meta-title', blk.meta_title);
    setV('sc-gm-title', blk.title);
    setV('sc-gm-excerpt', blk.excerpt);
    setV('sc-gm-meta-desc', blk.meta_desc);
    setV('sc-gm-aeo', blk.aeo_answer);
    var factsStr = (blk.key_facts || []).map(function (kf) {
      return (kf[0] || '') + ' | ' + (kf[1] || '');
    }).join('\n');
    setV('sc-gm-facts', factsStr);
    renderGuideSectionsList(blk.sections || []);
    renderGuideFaqsList(blk.faqs || []);
  }

  function openGuideModal(mode, slug) {
    st.guideModalMode = mode;
    st.guideLang = 'en';
    var slugInp = document.getElementById('sc-gm-slug');
    var delBtn = document.getElementById('sc-gm-btn-delete');
    var titleEl = document.getElementById('sc-guide-modal-title');

    if (mode === 'create') {
      var i18n = {};
      langs().forEach(function (lg) {
        i18n[lg] = { badge: '', title: '', meta_title: '', meta_desc: '', excerpt: '', aeo_answer: '', key_facts: [], sections: [], faqs: [] };
      });
      st.draftGuide = {
        slug: '',
        is_custom: true,
        hidden: false,
        read_min: 6,
        updated: new Date().toISOString().slice(0, 10),
        img: 'images/hero.jpg',
        related_ids: ['dive-6', 'owd'],
        i18n: i18n
      };
      if (slugInp) {
        slugInp.readOnly = false;
      }
      if (delBtn) {
        delBtn.hidden = true;
      }
      if (titleEl) {
        titleEl.textContent = '＋ Create New Red Sea Diving Guide';
      }
    } else {
      var g = st.guides.find(function (x) { return x.slug === slug; });
      if (!g) {
        return;
      }
      st.draftGuide = clone(g);
      if (slugInp) {
        slugInp.readOnly = !g.is_custom;
      }
      if (delBtn) {
        delBtn.hidden = !g.is_custom;
      }
      if (titleEl) {
        titleEl.textContent = '✏️ Edit Guide: ' + g.slug;
      }
    }

    var d = st.draftGuide;
    var setV = function (id, v) {
      var el = document.getElementById(id);
      if (el) {
        el.value = v == null ? '' : String(v);
      }
    };
    setV('sc-gm-slug', d.slug);
    setV('sc-gm-related', (d.related_ids || []).join(', '));
    setV('sc-gm-read', d.read_min || 6);
    setV('sc-gm-updated', d.updated || '');
    setV('sc-gm-img', d.img || 'images/hero.jpg');
    var hidChk = document.getElementById('sc-gm-hidden');
    if (hidChk) {
      hidChk.checked = !!d.hidden;
    }

    window.SC_ADMIN.renderLangTabs(document.getElementById('sc-gm-lang-tabs'), function (picked) {
      flushGuideLangToDraft();
      st.guideLang = picked;
      renderGuideLangInputs();
    }, 'en');

    renderGuideLangInputs();
    window.SC_ADMIN.openModal('sc-guide-modal');
  }

  async function saveGuideModal(ev) {
    ev.preventDefault();
    flushGuideLangToDraft();
    var slugVal = ((document.getElementById('sc-gm-slug') || {}).value || '').trim();
    var relVal = ((document.getElementById('sc-gm-related') || {}).value || '');
    var readVal = Number(((document.getElementById('sc-gm-read') || {}).value || 6));
    var updVal = ((document.getElementById('sc-gm-updated') || {}).value || '').trim();
    var imgVal = ((document.getElementById('sc-gm-img') || {}).value || 'images/hero.jpg').trim();
    var hiddenVal = !!((document.getElementById('sc-gm-hidden') || {}).checked);

    try {
      var res = await window.SC_ADMIN.apiPost('content.save_guide', {
        slug: slugVal,
        is_custom: st.guideModalMode === 'create' ? true : !!st.draftGuide.is_custom,
        hidden: hiddenVal,
        read_min: readVal,
        updated: updVal,
        img: imgVal,
        related_ids: relVal.split(',').map(function (s) { return s.trim(); }).filter(Boolean),
        i18n: st.draftGuide.i18n
      });
      if (res && Array.isArray(res.guides)) {
        st.guides = res.guides;
      }
      window.SC_ADMIN.closeModal('sc-guide-modal');
      renderGuidesTable();
      window.SC_ADMIN.toast('Guide "' + (res.slug || slugVal) + '" saved & cache purged!', 'success');
    } catch (err) {
      window.SC_ADMIN.toast(err.message || 'Failed to save guide.', 'error');
    }
  }

  /* -----------------------------------------------------------------------
   * 4A. Standalone `/faq` Hub Editor
   * --------------------------------------------------------------------- */
  function populateFaqCategorySelect() {
    var sel = document.getElementById('sc-faq-cat-select');
    if (!sel) {
      return;
    }
    var keys = Object.keys(st.faqCategories || {});
    if (keys.length === 0) {
      sel.innerHTML = '';
      return;
    }
    if (!st.faqCategories[st.activeFaqCat]) {
      st.activeFaqCat = keys[0];
    }
    sel.innerHTML = keys.map(function (ck) {
      var c = st.faqCategories[ck] || {};
      var lbl = (c.label && c.label.en) ? c.label.en : ck;
      var cnt = Array.isArray(c.faqs) ? c.faqs.length : 0;
      return '<option value="' + esc(ck) + '">' + esc((c.icon || '❓') + ' ' + lbl + ' (' + cnt + ')') + '</option>';
    }).join('');
    sel.value = st.activeFaqCat;
  }

  function renderFaqHubList() {
    var wrap = document.getElementById('sc-faq-hub-list');
    if (!wrap) {
      return;
    }
    var catObj = st.faqCategories[st.activeFaqCat];
    if (!catObj || !Array.isArray(catObj.faqs) || catObj.faqs.length === 0) {
      wrap.innerHTML = '<p class="adm-muted">No FAQs in this category yet.</p>';
      return;
    }
    wrap.innerHTML = catObj.faqs.map(function (f, idx) {
      var enQ = (f.q && f.q.en) ? f.q.en : '';
      var enA = (f.a && f.a.en) ? f.a.en : '';
      return '<div class="adm-card" style="padding:12px 14px;margin-bottom:10px;">' +
        '<div class="adm-card__head--between">' +
          '<strong>' + esc(enQ) + '</strong>' +
          '<div class="adm-actions">' +
            '<button type="button" class="adm-btn adm-btn--ghost adm-btn--sm" data-faq-edit="' + idx + '">✏️ Edit</button>' +
            '<button type="button" class="adm-btn adm-btn--danger adm-btn--sm" data-faq-del="' + idx + '">✕</button>' +
          '</div>' +
        '</div>' +
        '<p class="adm-help" style="margin-top:6px;">' + esc(enA.slice(0, 180)) + (enA.length > 180 ? '…' : '') + '</p>' +
      '</div>';
    }).join('');
  }

  function flushFaqModalToDraft() {
    if (!st.draftFaqEntry) {
      return;
    }
    var lg = st.faqModalLang || 'en';
    var qEl = document.getElementById('sc-fm-q');
    var aEl = document.getElementById('sc-fm-a');
    if (qEl) {
      st.draftFaqEntry.q[lg] = qEl.value;
    }
    if (aEl) {
      st.draftFaqEntry.a[lg] = aEl.value;
    }
  }

  function renderFaqModalLang() {
    if (!st.draftFaqEntry) {
      return;
    }
    var lg = st.faqModalLang || 'en';
    var pane = document.getElementById('sc-fm-pane');
    if (pane) {
      pane.setAttribute('data-lang-pane', lg);
    }
    document.querySelectorAll('[data-fm-cur-lang]').forEach(function (el) {
      el.textContent = lg.toUpperCase();
    });
    var qEl = document.getElementById('sc-fm-q');
    var aEl = document.getElementById('sc-fm-a');
    if (qEl) {
      qEl.value = st.draftFaqEntry.q[lg] || '';
    }
    if (aEl) {
      aEl.value = st.draftFaqEntry.a[lg] || '';
    }
  }

  function openFaqHubModal(editIdx) {
    st.faqModalIdx = (typeof editIdx === 'number' && editIdx >= 0) ? editIdx : null;
    st.faqModalLang = 'en';
    var catBadge = document.getElementById('sc-fm-cat-badge');
    if (catBadge) {
      catBadge.textContent = st.activeFaqCat;
    }

    var catObj = st.faqCategories[st.activeFaqCat] || { faqs: [] };
    if (st.faqModalIdx !== null && catObj.faqs[st.faqModalIdx]) {
      st.draftFaqEntry = clone(catObj.faqs[st.faqModalIdx]);
      st.draftFaqEntry.q = st.draftFaqEntry.q || {};
      st.draftFaqEntry.a = st.draftFaqEntry.a || {};
    } else {
      var qMap = {};
      var aMap = {};
      langs().forEach(function (lg) { qMap[lg] = ''; aMap[lg] = ''; });
      st.draftFaqEntry = { q: qMap, a: aMap };
    }

    window.SC_ADMIN.renderLangTabs(document.getElementById('sc-fm-lang-tabs'), function (picked) {
      flushFaqModalToDraft();
      st.faqModalLang = picked;
      renderFaqModalLang();
    }, 'en');

    renderFaqModalLang();
    window.SC_ADMIN.openModal('sc-faq-modal');
  }

  /* -----------------------------------------------------------------------
   * 4B. Per-Trip FAQs & Related Upgrades Quick Editor
   * --------------------------------------------------------------------- */
  function populateTripFaqItemSelect() {
    var sel = document.getElementById('sc-tripfaq-item-select');
    if (!sel || st.catalogItems.length === 0) {
      return;
    }
    if (!st.catalogItems.some(function (x) { return x.id === st.activeTripId; })) {
      st.activeTripId = st.catalogItems[0].id;
    }
    sel.innerHTML = st.catalogItems.map(function (it) {
      return '<option value="' + esc(it.id) + '">' + esc(it.name + ' (' + it.id + ')') + '</option>';
    }).join('');
    sel.value = st.activeTripId;

    window.SC_ADMIN.renderLangTabs(document.getElementById('sc-tripfaq-lang-tabs'), function (picked) {
      flushTripFaqDomToDraft();
      st.tripFaqLang = picked;
      renderTripFaqRows();
    }, 'en');

    loadTripFaqData(st.activeTripId);
  }

  async function loadTripFaqData(itemId) {
    st.activeTripId = itemId;
    try {
      var res = await window.SC_ADMIN.apiGet('catalog.get_item', { id: itemId });
      st.draftTripSeo = (res && res.seo) ? res.seo : { id: itemId, related: [], i18n: {} };
      var relInp = document.getElementById('sc-tripfaq-related');
      if (relInp) {
        relInp.value = (st.draftTripSeo.related || []).join(', ');
      }
      renderTripFaqRows();
    } catch (err) {
      window.SC_ADMIN.toast(err.message || 'Failed to load per-trip FAQs.', 'error');
    }
  }

  function flushTripFaqDomToDraft() {
    if (!st.draftTripSeo) {
      return;
    }
    var relInp = document.getElementById('sc-tripfaq-related');
    if (relInp) {
      st.draftTripSeo.related = relInp.value.split(',').map(function (s) { return s.trim(); }).filter(Boolean);
    }
    var lg = st.tripFaqLang || 'en';
    if (!st.draftTripSeo.i18n[lg]) {
      st.draftTripSeo.i18n[lg] = {};
    }
    var faqs = [];
    document.querySelectorAll('#sc-tripfaq-rows [data-tf-row]').forEach(function (r) {
      var q = ((r.querySelector('[data-tf-q]') || {}).value || '').trim();
      var a = ((r.querySelector('[data-tf-a]') || {}).value || '').trim();
      if (q && a) {
        faqs.push({ q: q, a: a });
      }
    });
    st.draftTripSeo.i18n[lg].faqs = faqs;
  }

  function renderTripFaqRows() {
    var wrap = document.getElementById('sc-tripfaq-rows');
    var pane = document.getElementById('sc-tripfaq-pane');
    if (!wrap || !st.draftTripSeo) {
      return;
    }
    var lg = st.tripFaqLang || 'en';
    if (pane) {
      pane.setAttribute('data-lang-pane', lg);
    }
    var faqs = (st.draftTripSeo.i18n && st.draftTripSeo.i18n[lg] && st.draftTripSeo.i18n[lg].faqs) || [];
    if (faqs.length === 0) {
      wrap.innerHTML = '<p class="adm-help">Using automatic localized Search_Terms traveller FAQs for ' + esc(lg.toUpperCase()) + '. Click "＋ Add Q&amp;A" to set custom priority FAQs.</p>';
      return;
    }
    wrap.innerHTML = faqs.map(function (f, i) {
      var q = Array.isArray(f) ? f[0] : (f.q || '');
      var a = Array.isArray(f) ? f[1] : (f.a || '');
      return '<div class="adm-card" style="padding:10px 12px;margin-bottom:8px;" data-tf-row="' + i + '">' +
        '<div class="adm-card__head--between" style="margin-bottom:6px;">' +
          '<span class="adm-label">Q&amp;A #' + (i + 1) + ' (' + esc(lg.toUpperCase()) + ')</span>' +
          '<button type="button" class="adm-btn adm-btn--danger adm-btn--sm" data-tf-rm="' + i + '">✕</button>' +
        '</div>' +
        '<div class="adm-field"><input type="text" class="adm-input" data-tf-q value="' + esc(q) + '" placeholder="Question..."></div>' +
        '<div class="adm-field" style="margin-bottom:0;"><textarea class="adm-textarea" rows="2" data-tf-a placeholder="Answer...">' + esc(a) + '</textarea></div>' +
      '</div>';
    }).join('');
  }

  /* -----------------------------------------------------------------------
   * 5. 6-Step PADI Courses Journey Copy
   * --------------------------------------------------------------------- */
  function flushJourneyDomToDraft() {
    var lg = st.journeyLang || 'en';
    if (!st.draftJourney[lg]) {
      st.draftJourney[lg] = {};
    }
    document.querySelectorAll('#sc-jrn-fields-wrap [data-jrn-key]').forEach(function (inp) {
      var k = inp.getAttribute('data-jrn-key');
      if (k) {
        st.draftJourney[lg][k] = inp.value;
      }
    });
  }

  function renderJourneyEditor() {
    var wrap = document.getElementById('sc-jrn-fields-wrap');
    if (!wrap) {
      return;
    }
    var lg = st.journeyLang || 'en';
    wrap.setAttribute('data-lang-pane', lg);
    var keys = Array.isArray(st.journey.keys) ? st.journey.keys : Object.keys((st.journey.i18n && st.journey.i18n.en) || {});
    var lgData = (st.draftJourney && st.draftJourney[lg]) || {};
    var enData = (st.journey.i18n && st.journey.i18n.en) || {};

    wrap.innerHTML = '<div class="adm-form-grid">' + keys.map(function (k) {
      var val = lgData[k] != null ? lgData[k] : '';
      var isLong = k.indexOf('_desc') !== -1 || k === 'sub' || k === 'combo_sub';
      var ctrl = isLong
        ? '<textarea class="adm-textarea" rows="2" data-jrn-key="' + esc(k) + '">' + esc(val) + '</textarea>'
        : '<input type="text" class="adm-input" data-jrn-key="' + esc(k) + '" value="' + esc(val) + '">';
      var hint = lg !== 'en' ? ('<span class="adm-help">EN: ' + esc(enData[k] || '') + '</span>') : '';
      return '<div class="adm-field' + (isLong ? ' adm-field--full' : '') + '">' +
        '<label class="adm-label"><code>' + esc(k) + '</code> (' + esc(lg.toUpperCase()) + ')</label>' +
        ctrl + hint +
      '</div>';
    }).join('') + '</div>';
  }

  /* -----------------------------------------------------------------------
   * 6. Searchable 8-Language UI String Dictionary
   * --------------------------------------------------------------------- */
  function populateStringsLangSelect() {
    var sel = document.getElementById('sc-str-lang-select');
    if (!sel) {
      return;
    }
    var labels = (window.SC_ADMIN && window.SC_ADMIN.langLabels) || {};
    sel.innerHTML = langs().map(function (lg) {
      return '<option value="' + esc(lg) + '">' + esc(lg.toUpperCase() + ' — ' + (labels[lg] || lg)) + '</option>';
    }).join('');
    sel.value = st.stringsTargetLang || 'en';
  }

  function renderStringsTable() {
    var tbody = document.getElementById('sc-str-tbody');
    var colLbl = document.getElementById('sc-str-col-lang');
    var countLbl = document.getElementById('sc-str-count-label');
    if (!tbody) {
      return;
    }
    var lg = st.stringsTargetLang || 'en';
    var isRtl = lg === 'ar';
    if (colLbl) {
      colLbl.textContent = lg.toUpperCase() + (isRtl ? ' · RTL' : '');
    }

    var q = ((document.getElementById('sc-str-search') || {}).value || '').trim().toLowerCase();
    var mode = ((document.getElementById('sc-str-mode-select') || {}).value || 'all');

    var keys = (st.translations.keys || []).filter(function (k) {
      var isOv = !!(st.translations.overrides[lg] && st.translations.overrides[lg][k]);
      if (mode === 'overridden' && !isOv) {
        return false;
      }
      if (!q) {
        return true;
      }
      var enV = (st.translations.effective.en && st.translations.effective.en[k]) || '';
      var lgV = (st.translations.effective[lg] && st.translations.effective[lg][k]) || '';
      return k.toLowerCase().indexOf(q) !== -1 ||
        enV.toLowerCase().indexOf(q) !== -1 ||
        lgV.toLowerCase().indexOf(q) !== -1;
    });

    var totalMatched = keys.length;
    var sliced = keys.slice(0, 120);
    if (countLbl) {
      countLbl.textContent = 'Showing ' + sliced.length + ' of ' + totalMatched + ' matching keys (' + Object.keys(st.translations.overrides[lg] || {}).length + ' active overrides in ' + lg.toUpperCase() + ').';
    }

    if (sliced.length === 0) {
      tbody.innerHTML = '<tr><td colspan="4" class="adm-muted">No UI translation keys match your filter.</td></tr>';
      return;
    }

    tbody.innerHTML = sliced.map(function (k) {
      var enVal = (st.translations.baseline.en && st.translations.baseline.en[k]) || '';
      var effVal = (st.stringsDirty[lg] && st.stringsDirty[lg][k] !== undefined)
        ? st.stringsDirty[lg][k]
        : ((st.translations.effective[lg] && st.translations.effective[lg][k]) || '');
      var isOv = !!(st.translations.overrides[lg] && st.translations.overrides[lg][k]);
      return '<tr>' +
        '<td><code>' + esc(k) + '</code>' + (isOv ? '<br><span class="adm-badge adm-badge--emerald">Override</span>' : '') + '</td>' +
        '<td class="adm-muted" style="max-width:340px;">' + esc(enVal) + '</td>' +
        '<td><textarea class="adm-textarea" rows="2" style="min-height:54px;"' + (isRtl ? ' dir="rtl"' : '') + ' data-str-input="' + esc(k) + '">' + esc(effVal) + '</textarea></td>' +
        '<td><div class="adm-actions">' +
          '<button type="button" class="adm-btn adm-btn--cyan adm-btn--sm" data-str-save-one="' + esc(k) + '">Save</button>' +
          (isOv ? ('<button type="button" class="adm-btn adm-btn--ghost adm-btn--sm" data-str-reset-one="' + esc(k) + '" title="Restore baseline">↺</button>') : '') +
        '</div></td>' +
      '</tr>';
    }).join('');
  }

  /* -----------------------------------------------------------------------
   * DOM Wiring
   * --------------------------------------------------------------------- */
  function initContentI18nModule() {
    var root = document.getElementById('sc-cnt-root');
    if (!root || !window.SC_ADMIN || !window.SC_ADMIN.authenticated) {
      return;
    }

    // Render top-level language tabs for Pages, Banners, and Journey
    window.SC_ADMIN.renderLangTabs(document.getElementById('sc-pages-lang-tabs'), function (picked) {
      flushPagesDomToDirty();
      st.pagesLang = picked;
      renderPagesEditor();
    }, 'en');

    window.SC_ADMIN.renderLangTabs(document.getElementById('sc-bnr-lang-tabs'), function (picked) {
      flushBannerLangToDraft();
      st.bannerLang = picked;
      renderBannerLangInputs();
    }, 'en');

    window.SC_ADMIN.renderLangTabs(document.getElementById('sc-jrn-lang-tabs'), function (picked) {
      flushJourneyDomToDraft();
      st.journeyLang = picked;
      renderJourneyEditor();
    }, 'en');

    // Subtab switcher
    document.getElementById('sc-cnt-subtabs').addEventListener('click', function (ev) {
      var btn = ev.target.closest('[data-cnt-tab]');
      if (!btn) {
        return;
      }
      var target = btn.getAttribute('data-cnt-tab') || 'pages';
      st.activeSubtab = target;
      document.querySelectorAll('[data-cnt-tab]').forEach(function (b) {
        b.classList.toggle('is-active', b === btn);
      });
      document.querySelectorAll('[data-cnt-panel]').forEach(function (p) {
        p.hidden = p.getAttribute('data-cnt-panel') !== target;
      });
    });

    // Reload button
    var refreshBtn = document.getElementById('sc-cnt-refresh');
    if (refreshBtn) {
      refreshBtn.addEventListener('click', function () {
        loadContentState(true);
      });
    }

    // 1. Save Pages button
    var savePagesBtn = document.getElementById('sc-cnt-save-pages');
    if (savePagesBtn) {
      savePagesBtn.addEventListener('click', savePagesCopy);
    }

    // 2. Promo Banners controls
    var bnrSel = document.getElementById('sc-bnr-theme-select');
    if (bnrSel) {
      bnrSel.addEventListener('change', function () {
        loadBannerThemeIntoDraft(bnrSel.value);
      });
    }
    var bnrSaveBtn = document.getElementById('sc-bnr-save-btn');
    if (bnrSaveBtn) {
      bnrSaveBtn.addEventListener('click', saveActiveBanner);
    }
    var bnrPickImg = document.getElementById('sc-bnr-pick-img');
    if (bnrPickImg) {
      bnrPickImg.addEventListener('click', function () {
        window.SC_ADMIN.openMediaPicker(function (pickedPath) {
          var inp = document.getElementById('sc-bnr-img');
          if (inp && pickedPath) {
            inp.value = pickedPath;
          }
        }, { type: 'image' });
      });
    }

    // 3. Guides controls
    var gdeCreateBtn = document.getElementById('sc-gde-btn-create');
    if (gdeCreateBtn) {
      gdeCreateBtn.addEventListener('click', function () {
        openGuideModal('create', '');
      });
    }
    var gmPickImg = document.getElementById('sc-gm-pick-img');
    if (gmPickImg) {
      gmPickImg.addEventListener('click', function () {
        window.SC_ADMIN.openMediaPicker(function (pickedPath) {
          var inp = document.getElementById('sc-gm-img');
          if (inp && pickedPath) {
            inp.value = pickedPath;
          }
        }, { type: 'image' });
      });
    }
    var gmAddSec = document.getElementById('sc-gm-add-sec');
    if (gmAddSec) {
      gmAddSec.addEventListener('click', function () {
        flushGuideLangToDraft();
        var lg = st.guideLang || 'en';
        st.draftGuide.i18n[lg].sections.push({ h2: '', p: [], bullets: [] });
        renderGuideSectionsList(st.draftGuide.i18n[lg].sections);
      });
    }
    var gmAddFaq = document.getElementById('sc-gm-add-faq');
    if (gmAddFaq) {
      gmAddFaq.addEventListener('click', function () {
        flushGuideLangToDraft();
        var lg = st.guideLang || 'en';
        st.draftGuide.i18n[lg].faqs.push({ q: '', a: '' });
        renderGuideFaqsList(st.draftGuide.i18n[lg].faqs);
      });
    }
    var gmForm = document.getElementById('sc-guide-form');
    if (gmForm) {
      gmForm.addEventListener('submit', saveGuideModal);
    }
    var gmDelBtn = document.getElementById('sc-gm-btn-delete');
    if (gmDelBtn) {
      gmDelBtn.addEventListener('click', async function () {
        if (!st.draftGuide || !st.draftGuide.slug) {
          return;
        }
        if (!window.confirm('Delete custom guide "' + st.draftGuide.slug + '"?')) {
          return;
        }
        try {
          var res = await window.SC_ADMIN.apiPost('content.delete_guide', { slug: st.draftGuide.slug });
          st.guides = Array.isArray(res.guides) ? res.guides : st.guides;
          window.SC_ADMIN.closeModal('sc-guide-modal');
          renderGuidesTable();
          window.SC_ADMIN.toast('Guide deleted & cache purged.', 'success');
        } catch (err) {
          window.SC_ADMIN.toast(err.message || 'Delete failed.', 'error');
        }
      });
    }

    // 4. `/faq` Hub & Per-Trip FAQs controls
    var faqCatSel = document.getElementById('sc-faq-cat-select');
    if (faqCatSel) {
      faqCatSel.addEventListener('change', function () {
        st.activeFaqCat = faqCatSel.value;
        renderFaqHubList();
      });
    }
    var faqAddBtn = document.getElementById('sc-faq-btn-add');
    if (faqAddBtn) {
      faqAddBtn.addEventListener('click', function () {
        openFaqHubModal(null);
      });
    }
    var faqModalForm = document.getElementById('sc-faq-modal-form');
    if (faqModalForm) {
      faqModalForm.addEventListener('submit', async function (ev) {
        ev.preventDefault();
        flushFaqModalToDraft();
        try {
          var payload = {
            category: st.activeFaqCat,
            q: st.draftFaqEntry.q,
            a: st.draftFaqEntry.a
          };
          if (st.faqModalIdx !== null) {
            payload.faq_index = st.faqModalIdx;
          }
          var res = await window.SC_ADMIN.apiPost('content.save_faq_hub_item', payload);
          st.faqCategories = res.categories || (res.faq_hub && res.faq_hub.categories) || st.faqCategories;
          window.SC_ADMIN.closeModal('sc-faq-modal');
          populateFaqCategorySelect();
          renderFaqHubList();
          window.SC_ADMIN.toast('/faq Hub entry saved & cache purged!', 'success');
        } catch (err) {
          window.SC_ADMIN.toast(err.message || 'Failed to save FAQ entry.', 'error');
        }
      });
    }

    var tripSel = document.getElementById('sc-tripfaq-item-select');
    if (tripSel) {
      tripSel.addEventListener('change', function () {
        loadTripFaqData(tripSel.value);
      });
    }
    var tripAddBtn = document.getElementById('sc-tripfaq-add');
    if (tripAddBtn) {
      tripAddBtn.addEventListener('click', function () {
        flushTripFaqDomToDraft();
        var lg = st.tripFaqLang || 'en';
        if (!st.draftTripSeo.i18n[lg]) {
          st.draftTripSeo.i18n[lg] = {};
        }
        if (!Array.isArray(st.draftTripSeo.i18n[lg].faqs)) {
          st.draftTripSeo.i18n[lg].faqs = [];
        }
        st.draftTripSeo.i18n[lg].faqs.push({ q: '', a: '' });
        renderTripFaqRows();
      });
    }
    var tripSaveBtn = document.getElementById('sc-tripfaq-save');
    if (tripSaveBtn) {
      tripSaveBtn.addEventListener('click', async function () {
        flushTripFaqDomToDraft();
        try {
          await window.SC_ADMIN.apiPost('content.save_item_seo', {
            id: st.activeTripId,
            related: st.draftTripSeo.related || [],
            i18n: st.draftTripSeo.i18n || {}
          });
          window.SC_ADMIN.toast('Per-trip FAQs & related upgrades saved for "' + st.activeTripId + '"!', 'success');
        } catch (err) {
          window.SC_ADMIN.toast(err.message || 'Failed to save per-trip FAQs.', 'error');
        }
      });
    }

    // 5. PADI Journey Save
    var jrnSaveBtn = document.getElementById('sc-jrn-save');
    if (jrnSaveBtn) {
      jrnSaveBtn.addEventListener('click', async function () {
        flushJourneyDomToDraft();
        try {
          await window.SC_ADMIN.apiPost('content.save_courses_journey', {
            i18n: st.draftJourney
          });
          window.SC_ADMIN.toast('6-Step PADI Courses Journey copy saved & cache purged!', 'success');
          await loadContentState(true);
        } catch (err) {
          window.SC_ADMIN.toast(err.message || 'Failed to save journey copy.', 'error');
        }
      });
    }

    // 6. Searchable 8-Language UI Strings controls
    var strSearch = document.getElementById('sc-str-search');
    var strLangSel = document.getElementById('sc-str-lang-select');
    var strModeSel = document.getElementById('sc-str-mode-select');
    var strSaveBatch = document.getElementById('sc-str-save-batch');

    if (strSearch) {
      strSearch.addEventListener('input', renderStringsTable);
    }
    if (strLangSel) {
      strLangSel.addEventListener('change', function () {
        st.stringsTargetLang = strLangSel.value;
        renderStringsTable();
      });
    }
    if (strModeSel) {
      strModeSel.addEventListener('change', renderStringsTable);
    }
    root.addEventListener('input', function (ev) {
      if (ev.target && ev.target.hasAttribute('data-str-input')) {
        var k = ev.target.getAttribute('data-str-input');
        var lg = st.stringsTargetLang || 'en';
        if (!st.stringsDirty[lg]) {
          st.stringsDirty[lg] = {};
        }
        st.stringsDirty[lg][k] = ev.target.value;
      }
    });
    if (strSaveBatch) {
      strSaveBatch.addEventListener('click', async function () {
        var lg = st.stringsTargetLang || 'en';
        var dirty = st.stringsDirty[lg] || {};
        if (Object.keys(dirty).length === 0) {
          window.SC_ADMIN.toast('No modified strings to save in ' + lg.toUpperCase() + '.', 'info');
          return;
        }
        try {
          await window.SC_ADMIN.apiPost('content.save_translations', {
            lang: lg,
            strings: dirty
          });
          window.SC_ADMIN.toast('Saved ' + Object.keys(dirty).length + ' UI string(s) in ' + lg.toUpperCase() + '!', 'success');
          await loadContentState(true);
        } catch (err) {
          window.SC_ADMIN.toast(err.message || 'Failed to save UI strings.', 'error');
        }
      });
    }

    // Delegated clicks for Guides, FAQ Hub, Trip FAQs & UI Strings rows
    root.addEventListener('click', async function (ev) {
      var gdeEdit = ev.target.closest('[data-gde-edit]');
      if (gdeEdit) {
        openGuideModal('edit', gdeEdit.getAttribute('data-gde-edit') || '');
        return;
      }

      var gdeVis = ev.target.closest('[data-gde-vis]');
      if (gdeVis) {
        var gSlug = gdeVis.getAttribute('data-gde-vis') || '';
        var wasHid = gdeVis.getAttribute('data-hidden') === '1';
        try {
          var vRes = await window.SC_ADMIN.apiPost('content.save_guide', { slug: gSlug, hidden: !wasHid });
          if (vRes && Array.isArray(vRes.guides)) {
            st.guides = vRes.guides;
          }
          renderGuidesTable();
          window.SC_ADMIN.toast((!wasHid ? 'Hidden guide "' : 'Published guide "') + gSlug + '"!', 'success');
        } catch (err) {
          window.SC_ADMIN.toast(err.message || 'Visibility update failed.', 'error');
        }
        return;
      }

      var gdeMove = ev.target.closest('[data-gde-move]');
      if (gdeMove) {
        var mSlug = gdeMove.getAttribute('data-slug') || '';
        var dir = gdeMove.getAttribute('data-gde-move') || 'up';
        var slugs = st.guides.map(function (x) { return x.slug; });
        var idx = slugs.indexOf(mSlug);
        var tIdx = dir === 'up' ? idx - 1 : idx + 1;
        if (idx >= 0 && tIdx >= 0 && tIdx < slugs.length) {
          var tmp = slugs[idx];
          slugs[idx] = slugs[tIdx];
          slugs[tIdx] = tmp;
          try {
            var rOrd = await window.SC_ADMIN.apiPost('content.reorder_guides', { order: slugs });
            st.guides = Array.isArray(rOrd.guides) ? rOrd.guides : st.guides;
            renderGuidesTable();
            window.SC_ADMIN.toast('Guide order saved!', 'success');
          } catch (err) {
            window.SC_ADMIN.toast(err.message || 'Reorder failed.', 'error');
          }
        }
        return;
      }

      var rmSec = ev.target.closest('[data-gm-rm-sec]');
      if (rmSec) {
        flushGuideLangToDraft();
        var sIdx = parseInt(rmSec.getAttribute('data-gm-rm-sec') || '-1', 10);
        var lgS = st.guideLang || 'en';
        st.draftGuide.i18n[lgS].sections.splice(sIdx, 1);
        renderGuideSectionsList(st.draftGuide.i18n[lgS].sections);
        return;
      }

      var rmGdeFaq = ev.target.closest('[data-gm-rm-faq]');
      if (rmGdeFaq) {
        flushGuideLangToDraft();
        var fIdx = parseInt(rmGdeFaq.getAttribute('data-gm-rm-faq') || '-1', 10);
        var lgF = st.guideLang || 'en';
        st.draftGuide.i18n[lgF].faqs.splice(fIdx, 1);
        renderGuideFaqsList(st.draftGuide.i18n[lgF].faqs);
        return;
      }

      var faqEdit = ev.target.closest('[data-faq-edit]');
      if (faqEdit) {
        openFaqHubModal(parseInt(faqEdit.getAttribute('data-faq-edit') || '0', 10));
        return;
      }

      var faqDel = ev.target.closest('[data-faq-del]');
      if (faqDel) {
        var delIdx = parseInt(faqDel.getAttribute('data-faq-del') || '-1', 10);
        if (!window.confirm('Remove this FAQ entry from "' + st.activeFaqCat + '"?')) {
          return;
        }
        try {
          var delRes = await window.SC_ADMIN.apiPost('content.delete_faq_hub_item', {
            category: st.activeFaqCat,
            faq_index: delIdx
          });
          st.faqCategories = delRes.categories || st.faqCategories;
          populateFaqCategorySelect();
          renderFaqHubList();
          window.SC_ADMIN.toast('FAQ entry deleted.', 'success');
        } catch (err) {
          window.SC_ADMIN.toast(err.message || 'Delete failed.', 'error');
        }
        return;
      }

      var tfRm = ev.target.closest('[data-tf-rm]');
      if (tfRm) {
        flushTripFaqDomToDraft();
        var tfIdx = parseInt(tfRm.getAttribute('data-tf-rm') || '-1', 10);
        var tLg = st.tripFaqLang || 'en';
        if (st.draftTripSeo && st.draftTripSeo.i18n[tLg] && Array.isArray(st.draftTripSeo.i18n[tLg].faqs)) {
          st.draftTripSeo.i18n[tLg].faqs.splice(tfIdx, 1);
          renderTripFaqRows();
        }
        return;
      }

      var strSaveOne = ev.target.closest('[data-str-save-one]');
      if (strSaveOne) {
        var sKey = strSaveOne.getAttribute('data-str-save-one') || '';
        var rowTa = root.querySelector('[data-str-input="' + sKey + '"]');
        var sVal = rowTa ? rowTa.value : '';
        var sLg = st.stringsTargetLang || 'en';
        try {
          await window.SC_ADMIN.apiPost('content.save_translations', {
            lang: sLg,
            key: sKey,
            value: sVal
          });
          window.SC_ADMIN.toast('Saved "' + sKey + '" (' + sLg.toUpperCase() + ')!', 'success');
          await loadContentState(true);
        } catch (err) {
          window.SC_ADMIN.toast(err.message || 'Save failed.', 'error');
        }
        return;
      }

      var strResetOne = ev.target.closest('[data-str-reset-one]');
      if (strResetOne) {
        var rKey = strResetOne.getAttribute('data-str-reset-one') || '';
        var rLg = st.stringsTargetLang || 'en';
        try {
          await window.SC_ADMIN.apiPost('content.reset_translation', {
            lang: rLg,
            key: rKey
          });
          window.SC_ADMIN.toast('Reset "' + rKey + '" (' + rLg.toUpperCase() + ') to baseline.', 'success');
          await loadContentState(true);
        } catch (err) {
          window.SC_ADMIN.toast(err.message || 'Reset failed.', 'error');
        }
      }
    });

    window.addEventListener('sc:admin:tabchange', function (ev) {
      if (ev.detail && ev.detail.tab === 'content') {
        loadContentState(false);
      }
    });

    if (window.SC_ADMIN.activeTab === 'content') {
      loadContentState(false);
    }
  }

  if (document.getElementById('sc-cnt-root')) {
    initContentI18nModule();
  } else if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initContentI18nModule);
  } else {
    initContentI18nModule();
  }
})();
