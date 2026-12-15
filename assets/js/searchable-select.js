/*!
 * Sea College Dive Club — Universal CDWS-Style Searchable Dropdown Engine
 * Progressively enhances all <select> dropdowns across the ERP Application, Admin Portals,
 * Seller Brochure, and 8-Language Public Website with an embedded live search input inside
 * the open dropdown list (matching the Select Nationality UX) while keeping native <select>
 * value, options, selectedOptions, validation, and change/input events 100% intact.
 */
(function () {
  'use strict';

  if (
    typeof window === 'undefined' ||
    typeof document === 'undefined' ||
    typeof MutationObserver === 'undefined' ||
    typeof HTMLSelectElement === 'undefined'
  ) {
    return;
  }
  if (window.SCUniversalSelect) {
    return;
  }

  var SEARCH_PLACEHOLDERS = {
    en: 'Search...',
    ar: 'ابحث...',
    ru: 'Поиск...',
    it: 'Cerca...',
    de: 'Suchen...',
    fr: 'Rechercher...',
    pl: 'Szukaj...',
    zh: '搜索...'
  };

  var NO_RESULTS_LABELS = {
    en: 'No matching options',
    ar: 'لا توجد نتائج مطابقة',
    ru: 'Ничего не найдено',
    it: 'Nessun risultato',
    de: 'Keine Treffer',
    fr: 'Aucun résultat',
    pl: 'Brak wyników',
    zh: '无匹配选项'
  };

  var CSS_TEXT = [
    '.sc-ss-wrap{position:relative;display:block;width:100%;max-width:100%;box-sizing:border-box;}',
    '.sc-ss-wrap--auto{display:inline-block;width:auto;}',
    '.sc-ss-native-hidden{position:absolute!important;width:1px!important;height:1px!important;padding:0!important;margin:-1px!important;overflow:hidden!important;clip:rect(0,0,0,0)!important;white-space:nowrap!important;border:0!important;opacity:0!important;pointer-events:none!important;}',
    '.sc-ss-trigger{width:100%;min-height:36px;display:flex;align-items:center;justify-content:space-between;gap:8px;padding:7px 11px;border-radius:8px;border:1px solid var(--border, var(--line, rgba(148,163,184,0.38)));background:var(--bg, #ffffff);color:var(--text, var(--ink, #0f172a));font-family:inherit;font-size:13px;font-weight:600;line-height:1.3;cursor:pointer;text-align:start;box-sizing:border-box;transition:border-color .14s ease,box-shadow .14s ease,background-color .14s ease;}',
    '.sc-ss-trigger--dark{background:var(--bg, rgba(6,21,38,0.92));color:var(--text, #f1f5f9);border-color:var(--border, var(--line, rgba(125,211,252,0.28)));}',
    'body.sheet-paper-mode .sc-ss-trigger,body.sheet-paper-mode .sc-ss-trigger--dark{background:#ffffff;color:#0f172a;border-color:#cbd5e1;}',
    '.adm-select + .sc-ss-trigger,.inp.sc-ss-native-hidden + .sc-ss-trigger{background:rgba(6,18,34,0.88);color:#f1f5f9;border-color:rgba(148,163,184,0.28);}',
    '.sc-ss-wrap--auto .sc-ss-trigger{width:auto;white-space:nowrap;}',
    '.sc-ss-trigger:hover:not(:disabled){border-color:#38bdf8;}',
    '.sc-ss-trigger:focus-visible,.sc-ss-trigger.is-open{outline:none;border-color:#38bdf8!important;box-shadow:0 0 0 2px rgba(56,189,248,0.22)!important;}',
    '.sc-ss-trigger:disabled{opacity:.55;cursor:not-allowed;}',
    '.sc-ss-trigger.is-placeholder .sc-ss-trigger-text{opacity:.72;font-weight:500;}',
    '.sc-ss-trigger-text{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;flex:1 1 auto;min-width:0;}',
    '.sc-ss-chevron{font-size:11px;opacity:.75;transition:transform .15s ease;flex-shrink:0;line-height:1;}',
    '.sc-ss-trigger.is-open .sc-ss-chevron{transform:rotate(180deg);color:#38bdf8;opacity:1;}',
    '.sc-ss-wrap--switcher{display:inline-block;width:auto;}',
    '.sc-ss-wrap--switcher .sc-ss-trigger{min-height:34px;padding:5px 10px;border-radius:999px;font-size:.82rem;font-weight:700;background:rgba(11,29,44,0.06);color:inherit;border:1px solid rgba(11,29,44,0.16);}',
    '.sc-ss-portal{display:none;position:fixed;z-index:100050;border-radius:9px;overflow:hidden;box-sizing:border-box;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;}',
    '.sc-ss-portal.is-open{display:flex;flex-direction:column;}',
    '.sc-ss-portal--dark{background:#07192d;color:#f1f5f9;border:1px solid rgba(56,189,248,0.45);box-shadow:0 16px 36px rgba(0,0,0,0.55);}',
    '.sc-ss-portal--light{background:#ffffff;color:#0f172a;border:1px solid #cbd5e1;box-shadow:0 14px 32px rgba(15,23,42,0.16);}',
    '.sc-ss-search-wrap{padding:8px;border-bottom:1px solid rgba(148,163,184,0.18);flex-shrink:0;}',
    '.sc-ss-portal--dark .sc-ss-search-wrap{background:rgba(4,15,28,0.82);}',
    '.sc-ss-portal--light .sc-ss-search-wrap{background:#f8fafc;border-bottom-color:#e2e8f0;}',
    '.sc-ss-search{width:100%!important;box-sizing:border-box!important;padding:7px 10px!important;border-radius:6px!important;font-size:12.5px!important;line-height:1.3!important;outline:none!important;margin:0!important;}',
    '.sc-ss-portal--dark .sc-ss-search{background:#04101e!important;color:#f8fafc!important;border:1px solid rgba(148,163,184,0.34)!important;}',
    '.sc-ss-portal--light .sc-ss-search{background:#ffffff!important;color:#0f172a!important;border:1px solid #cbd5e1!important;}',
    '.sc-ss-search:focus{border-color:#38bdf8!important;box-shadow:0 0 0 2px rgba(56,189,248,0.2)!important;}',
    '.sc-ss-list{max-height:240px;overflow-y:auto;padding:4px 0;overscroll-behavior:contain;}',
    '.sc-ss-group{padding:6px 11px 3px;font-size:10.5px;font-weight:800;letter-spacing:.3px;text-transform:uppercase;opacity:.72;user-select:none;}',
    '.sc-ss-portal--dark .sc-ss-group{color:#7dd3fc;background:rgba(4,16,30,0.45);}',
    '.sc-ss-portal--light .sc-ss-group{color:#0369a1;background:#f1f5f9;}',
    '.sc-ss-opt{padding:7px 12px;font-size:13px;line-height:1.35;cursor:pointer;display:flex;align-items:center;justify-content:space-between;gap:8px;transition:background-color .08s ease;}',
    '.sc-ss-portal--dark .sc-ss-opt{color:#e2e8f0;}',
    '.sc-ss-portal--light .sc-ss-opt{color:#1e293b;}',
    '.sc-ss-portal--dark .sc-ss-opt:hover,.sc-ss-portal--dark .sc-ss-opt.is-highlighted{background:rgba(56,189,248,0.18);color:#ffffff;}',
    '.sc-ss-portal--light .sc-ss-opt:hover,.sc-ss-portal--light .sc-ss-opt.is-highlighted{background:#eef2f6;color:#0f172a;}',
    '.sc-ss-portal--dark .sc-ss-opt.is-selected{background:rgba(16,185,129,0.18);color:#6ee7b7;font-weight:800;}',
    '.sc-ss-portal--light .sc-ss-opt.is-selected{background:#e0f2fe;color:#0369a1;font-weight:700;}',
    '.sc-ss-opt.is-disabled{opacity:.45;cursor:not-allowed;pointer-events:none;}',
    '.sc-ss-empty{padding:10px 12px;font-size:12px;opacity:.7;text-align:center;}'
  ].join('\n');

  function ensureStyles() {
    if (document.getElementById('sc-universal-select-css')) return;
    var st = document.createElement('style');
    st.id = 'sc-universal-select-css';
    st.textContent = CSS_TEXT;
    (document.head || document.documentElement).appendChild(st);
  }

  function getLangKey() {
    var raw = String((document.documentElement && document.documentElement.lang) || 'en')
      .trim()
      .toLowerCase()
      .slice(0, 2);
    return SEARCH_PLACEHOLDERS[raw] ? raw : 'en';
  }

  function detectIsDarkTheme(anchorEl) {
    if (document.body && document.body.classList.contains('sheet-paper-mode')) {
      return false;
    }
    var probe = anchorEl || document.body;
    while (probe && probe !== document.documentElement) {
      var bg = window.getComputedStyle(probe).backgroundColor || '';
      var m = bg.match(/rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)(?:\s*,\s*([0-9.]+))?\s*\)/i);
      if (m) {
        var alpha = m[4] !== undefined ? parseFloat(m[4]) : 1;
        if (alpha > 0.15) {
          var lum = (0.299 * parseInt(m[1], 10) + 0.587 * parseInt(m[2], 10) + 0.114 * parseInt(m[3], 10));
          return lum < 135;
        }
      }
      probe = probe.parentElement;
    }
    return false;
  }

  function shouldEnhanceSelect(sel) {
    if (!sel || sel.tagName !== 'SELECT') return false;
    if (sel.multiple || Number(sel.size || 0) > 1) return false;
    if (sel.hasAttribute('data-no-search-dropdown')) return false;
    if (sel.classList.contains('ci27-sr-select') || sel.classList.contains('sr-only')) return false;
    if (sel.closest('.sc-nat-picker')) return false;
    return true;
  }

  var activeSelect = null;
  var activeHighlightIdx = -1;
  var portalEl = null;
  var portalSearchEl = null;
  var portalListEl = null;

  function ensurePortal() {
    if (portalEl) return portalEl;
    portalEl = document.createElement('div');
    portalEl.className = 'sc-ss-portal sc-ss-portal--dark';
    portalEl.setAttribute('role', 'listbox');

    var sWrap = document.createElement('div');
    sWrap.className = 'sc-ss-search-wrap';

    portalSearchEl = document.createElement('input');
    portalSearchEl.type = 'search';
    portalSearchEl.className = 'sc-ss-search';
    portalSearchEl.autocomplete = 'off';
    portalSearchEl.spellcheck = false;
    portalSearchEl.addEventListener('input', function () {
      if (activeSelect) renderPortalOptions(activeSelect, portalSearchEl.value);
    });
    portalSearchEl.addEventListener('keydown', onPortalSearchKeydown);
    portalSearchEl.addEventListener('click', function (e) {
      e.stopPropagation();
    });

    sWrap.appendChild(portalSearchEl);
    portalListEl = document.createElement('div');
    portalListEl.className = 'sc-ss-list';

    portalEl.appendChild(sWrap);
    portalEl.appendChild(portalListEl);
    document.body.appendChild(portalEl);
    return portalEl;
  }

  function positionPortalForTrigger(trig) {
    if (!portalEl || !trig) return;
    var rect = trig.getBoundingClientRect();
    var vw = window.innerWidth || document.documentElement.clientWidth || 1024;
    var vh = window.innerHeight || document.documentElement.clientHeight || 768;
    var minW = Math.min(vw - 16, Math.max(Math.round(rect.width), 220));
    portalEl.style.width = minW + 'px';

    var left = rect.left;
    if (left + minW > vw - 8) {
      left = Math.max(8, vw - minW - 8);
    }
    if (left < 8) left = 8;

    var menuH = Math.min(295, portalEl.offsetHeight || 260);
    var spaceBelow = vh - rect.bottom - 8;
    var spaceAbove = rect.top - 8;
    var top = rect.bottom + 3;
    if (spaceBelow < menuH && spaceAbove > spaceBelow && spaceAbove > 140) {
      top = Math.max(8, rect.top - menuH - 3);
    }
    portalEl.style.left = Math.round(left) + 'px';
    portalEl.style.top = Math.round(top) + 'px';
  }

  function closePortal() {
    if (activeSelect && activeSelect._scTrigger) {
      activeSelect._scTrigger.classList.remove('is-open');
      activeSelect._scTrigger.setAttribute('aria-expanded', 'false');
    }
    activeSelect = null;
    activeHighlightIdx = -1;
    if (portalEl) {
      portalEl.classList.remove('is-open');
    }
  }

  function selectOptionIndex(sel, optIndex) {
    if (!sel || optIndex < 0 || optIndex >= sel.options.length) return;
    var opt = sel.options[optIndex];
    if (!opt || opt.disabled) return;
    var changed = sel.selectedIndex !== optIndex;
    rawSelectedIndexSet(sel, optIndex);
    syncSelectDisplay(sel);
    closePortal();
    if (changed) {
      sel.dispatchEvent(new Event('input', { bubbles: true }));
      sel.dispatchEvent(new Event('change', { bubbles: true }));
    }
  }

  function renderPortalOptions(sel, rawQuery) {
    if (!portalListEl || !sel) return;
    var q = String(rawQuery || '').trim().toLowerCase();
    var curIdx = sel.selectedIndex;
    var entries = [];

    Array.prototype.forEach.call(sel.children, function (child) {
      if (child.tagName === 'OPTGROUP') {
        var grpLabel = child.getAttribute('label') || '';
        var grpItems = [];
        Array.prototype.forEach.call(child.children, function (opt) {
          if (opt.tagName !== 'OPTION') return;
          var item = matchOption(opt, grpLabel, q);
          if (item) grpItems.push(item);
        });
        if (grpItems.length) {
          entries.push({ type: 'group', label: grpLabel, items: grpItems });
        }
      } else if (child.tagName === 'OPTION') {
        var single = matchOption(child, '', q);
        if (single) entries.push({ type: 'option', item: single });
      }
    });

    portalListEl.innerHTML = '';
    var selectableEls = [];

    if (q) {
      // Rank prefix matches ahead of substring matches when actively searching
      var flat = [];
      entries.forEach(function (en) {
        if (en.type === 'group') {
          en.items.forEach(function (it) { flat.push(it); });
        } else {
          flat.push(en.item);
        }
      });
      flat.sort(function (a, b) {
        if (a.rank !== b.rank) return a.rank - b.rank;
        return a.opt.index - b.opt.index;
      });
      flat.forEach(function (it) {
        var row = createOptionRow(sel, it, curIdx, selectableEls.length);
        portalListEl.appendChild(row);
        if (!it.opt.disabled) selectableEls.push(row);
      });
    } else {
      entries.forEach(function (en) {
        if (en.type === 'group') {
          if (en.label) {
            var gEl = document.createElement('div');
            gEl.className = 'sc-ss-group';
            gEl.textContent = en.label;
            portalListEl.appendChild(gEl);
          }
          en.items.forEach(function (it) {
            var row = createOptionRow(sel, it, curIdx, selectableEls.length);
            portalListEl.appendChild(row);
            if (!it.opt.disabled) selectableEls.push(row);
          });
        } else {
          var row2 = createOptionRow(sel, en.item, curIdx, selectableEls.length);
          portalListEl.appendChild(row2);
          if (!en.item.opt.disabled) selectableEls.push(row2);
        }
      });
    }

    if (!portalListEl.children.length) {
      var empty = document.createElement('div');
      empty.className = 'sc-ss-empty';
      empty.textContent = NO_RESULTS_LABELS[getLangKey()] || NO_RESULTS_LABELS.en;
      portalListEl.appendChild(empty);
      activeHighlightIdx = -1;
      return;
    }

    if (q && selectableEls.length) {
      setHighlight(selectableEls, 0);
    } else {
      activeHighlightIdx = -1;
      var selRow = portalListEl.querySelector('.sc-ss-opt.is-selected');
      if (selRow && typeof selRow.scrollIntoView === 'function') {
        try { selRow.scrollIntoView({ block: 'nearest' }); } catch (_) {}
      }
    }
  }

  function matchOption(opt, grpLabel, q) {
    var txt = String(opt.textContent || '').trim();
    var val = String(opt.value || '').trim();
    var alpha = String((opt.dataset && opt.dataset.alpha) || '').trim();
    if (!q) {
      return { opt: opt, text: txt || val || '—', group: grpLabel, rank: 0 };
    }
    var cleanTxt = txt.replace(/^[^A-Za-z0-9\u0600-\u06FF\u0400-\u04FF]+/, '').trim().toLowerCase();
    var lowTxt = txt.toLowerCase();
    var lowVal = val.toLowerCase();
    var lowAlpha = alpha.toLowerCase();
    var lowGrp = String(grpLabel || '').toLowerCase();
    if (cleanTxt.indexOf(q) === 0 || (lowAlpha && lowAlpha.indexOf(q) === 0) || (lowVal && lowVal.indexOf(q) === 0)) {
      return { opt: opt, text: txt || val || '—', group: grpLabel, rank: 1 };
    }
    if (lowTxt.indexOf(q) !== -1 || lowAlpha.indexOf(q) !== -1 || lowVal.indexOf(q) !== -1 || lowGrp.indexOf(q) !== -1) {
      return { opt: opt, text: txt || val || '—', group: grpLabel, rank: 2 };
    }
    return null;
  }

  function createOptionRow(sel, it, curIdx, navIdx) {
    var opt = it.opt;
    var row = document.createElement('div');
    var isSel = opt.index === curIdx;
    row.className = 'sc-ss-opt' + (isSel ? ' is-selected' : '') + (opt.disabled ? ' is-disabled' : '');
    row.setAttribute('role', 'option');
    row.setAttribute('data-opt-index', String(opt.index));
    row.setAttribute('data-opt-value', String(opt.value || ''));
    if (!opt.disabled) {
      row.setAttribute('data-nav-idx', String(navIdx));
    }
    var span = document.createElement('span');
    span.textContent = it.text;
    row.appendChild(span);
    if (isSel) {
      var chk = document.createElement('span');
      chk.textContent = '✓';
      row.appendChild(chk);
    }
    if (!opt.disabled) {
      row.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        selectOptionIndex(sel, opt.index);
      });
    }
    return row;
  }

  function setHighlight(selectableEls, nextIdx) {
    if (!selectableEls.length) {
      activeHighlightIdx = -1;
      return;
    }
    var clamped = Math.max(0, Math.min(selectableEls.length - 1, nextIdx));
    activeHighlightIdx = clamped;
    selectableEls.forEach(function (el, idx) {
      if (idx === clamped) {
        el.classList.add('is-highlighted');
        try { el.scrollIntoView({ block: 'nearest' }); } catch (_) {}
      } else {
        el.classList.remove('is-highlighted');
      }
    });
  }

  function onPortalSearchKeydown(ev) {
    if (!activeSelect || !portalListEl) return;
    if (ev.key === 'Escape') {
      ev.preventDefault();
      var trig = activeSelect._scTrigger;
      closePortal();
      if (trig) {
        try { trig.focus(); } catch (_) {}
      }
      return;
    }
    if (ev.key === 'Tab') {
      closePortal();
      return;
    }
    var rows = Array.prototype.slice.call(portalListEl.querySelectorAll('.sc-ss-opt[data-nav-idx]'));
    if (!rows.length) return;
    if (ev.key === 'ArrowDown') {
      ev.preventDefault();
      setHighlight(rows, activeHighlightIdx < 0 ? 0 : activeHighlightIdx + 1);
    } else if (ev.key === 'ArrowUp') {
      ev.preventDefault();
      setHighlight(rows, activeHighlightIdx <= 0 ? 0 : activeHighlightIdx - 1);
    } else if (ev.key === 'Enter') {
      ev.preventDefault();
      var target = rows[activeHighlightIdx >= 0 ? activeHighlightIdx : 0];
      if (target) {
        selectOptionIndex(activeSelect, parseInt(target.getAttribute('data-opt-index') || '0', 10));
      }
    }
  }

  function openForSelect(sel) {
    if (!sel || sel.disabled || !sel._scTrigger) return;
    if (typeof window.closeAllScNatPickers === 'function') {
      window.closeAllScNatPickers();
    }
    if (activeSelect === sel && portalEl && portalEl.classList.contains('is-open')) {
      closePortal();
      return;
    }
    closePortal();
    ensurePortal();

    var mountRoot = (sel.closest && sel.closest('dialog[open]')) || document.body;
    if (portalEl.parentNode !== mountRoot) {
      mountRoot.appendChild(portalEl);
    }

    var isDark = detectIsDarkTheme(sel._scWrap || sel);
    portalEl.classList.toggle('sc-ss-portal--dark', isDark);
    portalEl.classList.toggle('sc-ss-portal--light', !isDark);

    var dir = sel.getAttribute('dir') ||
      (sel.closest('[dir]') && sel.closest('[dir]').getAttribute('dir')) ||
      document.documentElement.getAttribute('dir') ||
      'ltr';
    portalEl.setAttribute('dir', dir);

    activeSelect = sel;
    sel._scTrigger.classList.add('is-open');
    sel._scTrigger.setAttribute('aria-expanded', 'true');

    var lk = getLangKey();
    portalSearchEl.placeholder = SEARCH_PLACEHOLDERS[lk] || SEARCH_PLACEHOLDERS.en;
    portalSearchEl.value = '';
    renderPortalOptions(sel, '');

    portalEl.classList.add('is-open');
    positionPortalForTrigger(sel._scTrigger);

    setTimeout(function () {
      if (portalSearchEl && activeSelect === sel) {
        try { portalSearchEl.focus({ preventScroll: true }); } catch (_) {
          try { portalSearchEl.focus(); } catch (_2) {}
        }
      }
    }, 10);
  }

  function syncSelectDisplay(sel) {
    if (!sel || !sel._scWrap || !sel._scTrigger || !sel._scText) return;
    var opt = sel.options && sel.selectedIndex >= 0 ? sel.options[sel.selectedIndex] : null;
    var label = opt ? String(opt.textContent || '').trim() : '';
    if (!label && sel.options && sel.options.length) {
      label = String(sel.options[0].textContent || '').trim();
    }
    sel._scText.textContent = label || '—';
    var isPh = !opt || (String(opt.value || '') === '' && sel.selectedIndex === 0 && /^[—\-]|select|choose|اختر/i.test(label));
    sel._scTrigger.classList.toggle('is-placeholder', Boolean(isPh));
    sel._scTrigger.disabled = Boolean(sel.disabled);
    sel._scWrap.hidden = Boolean(sel.hidden);
    if (activeSelect === sel && portalEl && portalEl.classList.contains('is-open')) {
      renderPortalOptions(sel, portalSearchEl ? portalSearchEl.value : '');
    }
  }

  function copySizingStyles(sel, wrap, trig) {
    var inlineW = sel.style.width;
    var inlineMaxW = sel.style.maxWidth;
    var inlineMinW = sel.style.minWidth;
    var inlineFlex = sel.style.flex;
    var inlineGridCol = sel.style.gridColumn;
    var isSwitcher = sel.classList.contains('switcher');
    var isAuto = inlineW === 'auto' || isSwitcher;

    if (isAuto) wrap.classList.add('sc-ss-wrap--auto');
    if (isSwitcher) wrap.classList.add('sc-ss-wrap--switcher');
    if (inlineW && inlineW !== 'auto') wrap.style.width = inlineW;
    if (inlineMaxW) wrap.style.maxWidth = inlineMaxW;
    if (inlineMinW) {
      wrap.style.minWidth = inlineMinW;
      trig.style.minWidth = inlineMinW;
    }
    if (inlineFlex) wrap.style.flex = inlineFlex;
    if (inlineGridCol) wrap.style.gridColumn = inlineGridCol;
  }

  function enhanceSelect(sel) {
    if (!shouldEnhanceSelect(sel)) return;
    if (sel._scEnhanced && sel._scWrap && sel._scWrap.contains(sel)) {
      syncSelectDisplay(sel);
      return;
    }
    if (!sel.parentNode) return;

    if (sel.style.display === 'none') {
      return;
    }

    ensureStyles();

    var wrap = document.createElement('div');
    wrap.className = 'sc-ss-wrap';
    if (sel.id) wrap.setAttribute('data-for-select', sel.id);

    var trig = document.createElement('button');
    trig.type = 'button';
    trig.className = 'sc-ss-trigger' + (detectIsDarkTheme(sel.parentElement) ? ' sc-ss-trigger--dark' : '');
    trig.setAttribute('aria-haspopup', 'listbox');
    trig.setAttribute('aria-expanded', 'false');
    if (sel.getAttribute('aria-label')) {
      trig.setAttribute('aria-label', sel.getAttribute('aria-label'));
    }

    if (!sel.classList.contains('switcher')) {
      if (sel.style.fontSize) trig.style.fontSize = sel.style.fontSize;
      if (sel.style.fontWeight) trig.style.fontWeight = sel.style.fontWeight;
      if (sel.style.padding) trig.style.padding = sel.style.padding;
      if (sel.style.borderColor) trig.style.borderColor = sel.style.borderColor;
    }

    copySizingStyles(sel, wrap, trig);

    var txtSpan = document.createElement('span');
    txtSpan.className = 'sc-ss-trigger-text';

    var chev = document.createElement('span');
    chev.className = 'sc-ss-chevron';
    chev.textContent = '▾';

    trig.appendChild(txtSpan);
    trig.appendChild(chev);

    trig.addEventListener('click', function (e) {
      e.preventDefault();
      e.stopPropagation();
      openForSelect(sel);
    });

    trig.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowDown' || e.key === 'Enter' || e.key === ' ') {
        e.preventDefault();
        openForSelect(sel);
      } else if (e.key && e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) {
        e.preventDefault();
        openForSelect(sel);
        if (portalSearchEl) {
          portalSearchEl.value = e.key;
          renderPortalOptions(sel, e.key);
        }
      }
    });

    sel.parentNode.insertBefore(wrap, sel);
    wrap.appendChild(sel);
    wrap.appendChild(trig);

    sel.classList.add('sc-ss-native-hidden');
    sel.setAttribute('tabindex', '-1');

    sel._scEnhanced = true;
    sel._scWrap = wrap;
    sel._scTrigger = trig;
    sel._scText = txtSpan;

    syncSelectDisplay(sel);
  }

  function refreshAll(root) {
    var scope = root && root.querySelectorAll ? root : document;
    if (root && root.tagName === 'SELECT') {
      enhanceSelect(root);
      return;
    }
    var list = scope.querySelectorAll('select');
    for (var i = 0; i < list.length; i++) {
      enhanceSelect(list[i]);
    }
  }

  // Hook programmatic .value and .selectedIndex mutations on HTMLSelectElement.prototype
  var valDesc = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'value');
  var idxDesc = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'selectedIndex');

  function rawSelectedIndexSet(sel, idx) {
    if (idxDesc && idxDesc.set) {
      idxDesc.set.call(sel, idx);
    } else {
      sel.selectedIndex = idx;
    }
  }

  if (valDesc && valDesc.get && valDesc.set && valDesc.configurable) {
    Object.defineProperty(HTMLSelectElement.prototype, 'value', {
      configurable: true,
      enumerable: valDesc.enumerable,
      get: function () {
        return valDesc.get.call(this);
      },
      set: function (v) {
        valDesc.set.call(this, v);
        if (this._scEnhanced) syncSelectDisplay(this);
      }
    });
  }

  if (idxDesc && idxDesc.get && idxDesc.set && idxDesc.configurable) {
    Object.defineProperty(HTMLSelectElement.prototype, 'selectedIndex', {
      configurable: true,
      enumerable: idxDesc.enumerable,
      get: function () {
        return idxDesc.get.call(this);
      },
      set: function (v) {
        idxDesc.set.call(this, v);
        if (this._scEnhanced) syncSelectDisplay(this);
      }
    });
  }

  document.addEventListener('change', function (e) {
    if (e.target && e.target.tagName === 'SELECT' && e.target._scEnhanced) {
      syncSelectDisplay(e.target);
    }
  });

  document.addEventListener('reset', function (e) {
    var form = e.target;
    if (!form || !form.querySelectorAll) return;
    setTimeout(function () {
      var sels = form.querySelectorAll('select');
      for (var i = 0; i < sels.length; i++) {
        if (sels[i]._scEnhanced) syncSelectDisplay(sels[i]);
      }
    }, 0);
  });

  document.addEventListener('click', function (e) {
    var t = e.target;
    if (!t) return;
    if (portalEl && portalEl.contains(t)) return;
    if (t.closest && t.closest('.sc-ss-wrap')) return;
    var lbl = t.closest && t.closest('label[for]');
    if (lbl) {
      var forId = lbl.getAttribute('for');
      var targetSel = forId ? document.getElementById(forId) : null;
      if (targetSel && targetSel._scEnhanced && targetSel._scTrigger) {
        e.preventDefault();
        openForSelect(targetSel);
        return;
      }
    }
    closePortal();
  });

  window.addEventListener('resize', function () {
    if (activeSelect && activeSelect._scTrigger && portalEl && portalEl.classList.contains('is-open')) {
      positionPortalForTrigger(activeSelect._scTrigger);
    }
  });

  window.addEventListener(
    'scroll',
    function (e) {
      if (!activeSelect || !portalEl || !portalEl.classList.contains('is-open')) return;
      if (e.target && portalEl.contains(e.target)) return;
      positionPortalForTrigger(activeSelect._scTrigger);
    },
    true
  );

  var scanScheduled = false;
  function scheduleScan() {
    if (scanScheduled) return;
    scanScheduled = true;
    var run = window.requestAnimationFrame || function (fn) { return setTimeout(fn, 16); };
    run(function () {
      scanScheduled = false;
      refreshAll(document);
    });
  }

  var observer = new MutationObserver(function (mutations) {
    var needsFullScan = false;
    for (var i = 0; i < mutations.length; i++) {
      var m = mutations[i];
      if (m.type === 'attributes') {
        if (m.target && m.target.tagName === 'SELECT' && m.target._scEnhanced) {
          syncSelectDisplay(m.target);
        }
        continue;
      }
      if (m.target && (m.target.tagName === 'SELECT' || m.target.tagName === 'OPTGROUP')) {
        var ownerSel = m.target.tagName === 'SELECT' ? m.target : m.target.closest('select');
        if (ownerSel) {
          if (ownerSel._scEnhanced) syncSelectDisplay(ownerSel);
          else needsFullScan = true;
        }
        continue;
      }
      if (m.addedNodes && m.addedNodes.length) {
        for (var j = 0; j < m.addedNodes.length; j++) {
          var n = m.addedNodes[j];
          if (n && n.nodeType === 1) {
            if (n.classList && (n.classList.contains('sc-ss-wrap') || n.classList.contains('sc-ss-portal'))) {
              continue;
            }
            if (n.tagName === 'SELECT' || (n.querySelector && n.querySelector('select'))) {
              needsFullScan = true;
              break;
            }
          }
        }
      }
    }
    if (needsFullScan) scheduleScan();
  });

  function boot() {
    refreshAll(document);
    if (document.documentElement) {
      observer.observe(document.documentElement, {
        childList: true,
        subtree: true,
        attributes: true,
        attributeFilter: ['disabled', 'hidden']
      });
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }

  window.SCUniversalSelect = {
    refreshAll: refreshAll,
    syncSelect: syncSelectDisplay,
    openForSelect: openForSelect,
    closePortal: closePortal
  };
})();
