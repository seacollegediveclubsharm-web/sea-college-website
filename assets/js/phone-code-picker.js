/**
 * Searchable Country Code + Flag Picker for Phone & WhatsApp Inputs.
 * Enhances any <input type="tel" data-phone-code-picker> so clients always
 * submit a valid international dial code + phone number.
 */
(function () {
  'use strict';

  var COUNTRIES = [
    { iso: 'EG', name: 'Egypt', code: '+20', flag: '🇪🇬' },
    { iso: 'GB', name: 'United Kingdom', code: '+44', flag: '🇬🇧' },
    { iso: 'IT', name: 'Italy', code: '+39', flag: '🇮🇹' },
    { iso: 'DE', name: 'Germany', code: '+49', flag: '🇩🇪' },
    { iso: 'RU', name: 'Russia', code: '+7', flag: '🇷🇺' },
    { iso: 'PL', name: 'Poland', code: '+48', flag: '🇵🇱' },
    { iso: 'FR', name: 'France', code: '+33', flag: '🇫🇷' },
    { iso: 'CN', name: 'China', code: '+86', flag: '🇨🇳' },
    { iso: 'SA', name: 'Saudi Arabia', code: '+966', flag: '🇸🇦' },
    { iso: 'AE', name: 'United Arab Emirates', code: '+971', flag: '🇦🇪' },
    { iso: 'US', name: 'United States / Canada', code: '+1', flag: '🇺🇸' },
    { iso: 'NL', name: 'Netherlands', code: '+31', flag: '🇳🇱' },
    { iso: 'ES', name: 'Spain', code: '+34', flag: '🇪🇸' },
    { iso: 'CH', name: 'Switzerland', code: '+41', flag: '🇨🇭' },
    { iso: 'AT', name: 'Austria', code: '+43', flag: '🇦🇹' },
    { iso: 'BE', name: 'Belgium', code: '+32', flag: '🇧🇪' },
    { iso: 'UA', name: 'Ukraine', code: '+380', flag: '🇺🇦' },
    { iso: 'CZ', name: 'Czechia', code: '+420', flag: '🇨🇿' },
    { iso: 'RO', name: 'Romania', code: '+40', flag: '🇷🇴' },
    { iso: 'SE', name: 'Sweden', code: '+46', flag: '🇸🇪' },
    { iso: 'NO', name: 'Norway', code: '+47', flag: '🇳🇴' },
    { iso: 'DK', name: 'Denmark', code: '+45', flag: '🇩🇰' },
    { iso: 'FI', name: 'Finland', code: '+358', flag: '🇫🇮' },
    { iso: 'IE', name: 'Ireland', code: '+353', flag: '🇮🇪' },
    { iso: 'PT', name: 'Portugal', code: '+351', flag: '🇵🇹' },
    { iso: 'GR', name: 'Greece', code: '+30', flag: '🇬🇷' },
    { iso: 'TR', name: 'Turkey', code: '+90', flag: '🇹🇷' },
    { iso: 'KW', name: 'Kuwait', code: '+965', flag: '🇰🇼' },
    { iso: 'QA', name: 'Qatar', code: '+974', flag: '🇶🇦' },
    { iso: 'BH', name: 'Bahrain', code: '+973', flag: '🇧🇭' },
    { iso: 'OM', name: 'Oman', code: '+968', flag: '🇴🇲' },
    { iso: 'JO', name: 'Jordan', code: '+962', flag: '🇯🇴' },
    { iso: 'LB', name: 'Lebanon', code: '+961', flag: '🇱🇧' },
    { iso: 'MA', name: 'Morocco', code: '+212', flag: '🇲🇦' },
    { iso: 'TN', name: 'Tunisia', code: '+216', flag: '🇹🇳' },
    { iso: 'DZ', name: 'Algeria', code: '+213', flag: '🇩🇿' },
    { iso: 'KZ', name: 'Kazakhstan', code: '+7', flag: '🇰🇿' },
    { iso: 'BY', name: 'Belarus', code: '+375', flag: '🇧🇾' },
    { iso: 'HU', name: 'Hungary', code: '+36', flag: '🇭🇺' },
    { iso: 'SK', name: 'Slovakia', code: '+421', flag: '🇸🇰' },
    { iso: 'BG', name: 'Bulgaria', code: '+359', flag: '🇧🇬' },
    { iso: 'HR', name: 'Croatia', code: '+385', flag: '🇭🇷' },
    { iso: 'RS', name: 'Serbia', code: '+381', flag: '🇷🇸' },
    { iso: 'SI', name: 'Slovenia', code: '+386', flag: '🇸🇮' },
    { iso: 'LT', name: 'Lithuania', code: '+370', flag: '🇱🇹' },
    { iso: 'LV', name: 'Latvia', code: '+371', flag: '🇱🇻' },
    { iso: 'EE', name: 'Estonia', code: '+372', flag: '🇪🇪' },
    { iso: 'AU', name: 'Australia', code: '+61', flag: '🇦🇺' },
    { iso: 'NZ', name: 'New Zealand', code: '+64', flag: '🇳🇿' },
    { iso: 'IN', name: 'India', code: '+91', flag: '🇮🇳' },
    { iso: 'JP', name: 'Japan', code: '+81', flag: '🇯🇵' },
    { iso: 'KR', name: 'South Korea', code: '+82', flag: '🇰🇷' },
    { iso: 'SG', name: 'Singapore', code: '+65', flag: '🇸🇬' },
    { iso: 'MY', name: 'Malaysia', code: '+60', flag: '🇲🇾' },
    { iso: 'TH', name: 'Thailand', code: '+66', flag: '🇹🇭' },
    { iso: 'PH', name: 'Philippines', code: '+63', flag: '🇵🇭' },
    { iso: 'BR', name: 'Brazil', code: '+55', flag: '🇧🇷' },
    { iso: 'MX', name: 'Mexico', code: '+52', flag: '🇲🇽' },
    { iso: 'AR', name: 'Argentina', code: '+54', flag: '🇦🇷' },
    { iso: 'ZA', name: 'South Africa', code: '+27', flag: '🇿🇦' },
    { iso: 'CY', name: 'Cyprus', code: '+357', flag: '🇨🇾' },
    { iso: 'MT', name: 'Malta', code: '+356', flag: '🇲🇹' },
    { iso: 'LU', name: 'Luxembourg', code: '+352', flag: '🇱🇺' },
    { iso: 'IS', name: 'Iceland', code: '+354', flag: '🇮🇸' }
  ];

  var LANG_DEFAULT = {
    ar: 'EG', en: 'GB', it: 'IT', de: 'DE', ru: 'RU', pl: 'PL', fr: 'FR', zh: 'CN'
  };

  function injectStyles() {
    if (document.getElementById('sc-phone-picker-css')) return;
    var st = document.createElement('style');
    st.id = 'sc-phone-picker-css';
    st.textContent =
      '.sc-phone-wrap{position:relative;display:flex;align-items:stretch;width:100%;direction:ltr}' +
      '.sc-phone-btn{display:inline-flex;align-items:center;gap:6px;padding:0 10px;border:1px solid var(--border,#cbd5e1);border-right:0;border-radius:10px 0 0 10px;background:var(--surface,#f8fafc);color:inherit;font:inherit;font-size:.92rem;cursor:pointer;white-space:nowrap;flex-shrink:0}' +
      '.sc-phone-btn:hover{background:var(--surface-2,#eef2f7)}' +
      '.sc-phone-flag{font-size:1.15rem;line-height:1}' +
      '.sc-phone-code{font-weight:600;font-variant-numeric:tabular-nums}' +
      '.sc-phone-caret{font-size:.7rem;opacity:.7}' +
      '.sc-phone-local{flex:1;min-width:0;border-radius:0 10px 10px 0!important}' +
      '.sc-phone-menu{position:absolute;top:calc(100% + 4px);left:0;z-index:999;width:280px;max-width:90vw;background:#fff;color:#0f172a;border:1px solid #cbd5e1;border-radius:12px;box-shadow:0 12px 32px rgba(15,23,42,.18);overflow:hidden}' +
      '.sc-phone-menu[hidden]{display:none}' +
      '.sc-phone-search-wrap{padding:8px;border-bottom:1px solid #e2e8f0;background:#f8fafc}' +
      '.sc-phone-search{width:100%;padding:8px 10px;border:1px solid #cbd5e1;border-radius:8px;font:inherit;font-size:.9rem;outline:none}' +
      '.sc-phone-search:focus{border-color:#0ea5e9}' +
      '.sc-phone-list{list-style:none;margin:0;padding:4px 0;max-height:220px;overflow-y:auto}' +
      '.sc-phone-opt{display:flex;align-items:center;gap:8px;padding:8px 12px;cursor:pointer;font-size:.9rem}' +
      '.sc-phone-opt:hover,.sc-phone-opt.is-selected{background:#e0f2fe}' +
      '.sc-phone-opt-name{flex:1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}' +
      '.sc-phone-opt-code{font-weight:600;color:#475569;font-variant-numeric:tabular-nums}' +
      '.sc-phone-empty{padding:12px;text-align:center;color:#64748b;font-size:.88rem}';
    document.head.appendChild(st);
  }

  function findByIso(iso) {
    for (var i = 0; i < COUNTRIES.length; i++) {
      if (COUNTRIES[i].iso === iso) return COUNTRIES[i];
    }
    return COUNTRIES[0];
  }

  function detectFromValue(val) {
    var clean = String(val || '').trim();
    if (!clean.startsWith('+') && !clean.startsWith('00')) return null;
    var norm = clean.startsWith('00') ? '+' + clean.slice(2) : clean;
    var best = null;
    for (var i = 0; i < COUNTRIES.length; i++) {
      var c = COUNTRIES[i];
      if (norm.startsWith(c.code) && (!best || c.code.length > best.code.length)) {
        best = c;
      }
    }
    return best;
  }

  function initInput(origInput) {
    if (origInput.dataset.scPhoneInit === '1') return;
    origInput.dataset.scPhoneInit = '1';

    var pageLang = (document.documentElement.lang || 'en').slice(0, 2).toLowerCase();
    var defaultIso = origInput.dataset.defaultCountry || LANG_DEFAULT[pageLang] || 'EG';
    var selected = findByIso(defaultIso);

    var initialRaw = (origInput.value || '').trim();
    var localInitial = initialRaw;
    var detected = detectFromValue(initialRaw);
    if (detected) {
      selected = detected;
      var norm = initialRaw.startsWith('00') ? '+' + initialRaw.slice(2) : initialRaw;
      localInitial = norm.slice(detected.code.length).trim();
    }

    var wrap = document.createElement('div');
    wrap.className = 'sc-phone-wrap';

    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'sc-phone-btn';
    btn.setAttribute('aria-haspopup', 'listbox');
    btn.setAttribute('aria-expanded', 'false');
    btn.setAttribute('aria-label', 'Select country code');

    var flagSpan = document.createElement('span');
    flagSpan.className = 'sc-phone-flag';
    var codeSpan = document.createElement('span');
    codeSpan.className = 'sc-phone-code';
    var caretSpan = document.createElement('span');
    caretSpan.className = 'sc-phone-caret';
    caretSpan.textContent = '▾';
    btn.appendChild(flagSpan);
    btn.appendChild(codeSpan);
    btn.appendChild(caretSpan);

    var localInput = document.createElement('input');
    localInput.type = 'tel';
    localInput.className = (origInput.className ? origInput.className + ' ' : '') + 'sc-phone-local';
    localInput.placeholder = origInput.getAttribute('data-local-ph') || '10 3399 1525';
    localInput.autocomplete = 'tel-national';
    localInput.dir = 'ltr';
    localInput.required = origInput.required;
    localInput.maxLength = 22;
    localInput.value = localInitial;

    var menu = document.createElement('div');
    menu.className = 'sc-phone-menu';
    menu.hidden = true;

    var searchWrap = document.createElement('div');
    searchWrap.className = 'sc-phone-search-wrap';
    var searchInput = document.createElement('input');
    searchInput.type = 'search';
    searchInput.className = 'sc-phone-search';
    searchInput.placeholder = 'Search country or code (+20, UK, Italy...)';
    searchInput.setAttribute('aria-label', 'Search country code');
    searchWrap.appendChild(searchInput);

    var list = document.createElement('ul');
    list.className = 'sc-phone-list';
    list.setAttribute('role', 'listbox');

    menu.appendChild(searchWrap);
    menu.appendChild(list);

    origInput.type = 'hidden';
    origInput.removeAttribute('required');
    origInput.parentNode.insertBefore(wrap, origInput);
    wrap.appendChild(btn);
    wrap.appendChild(localInput);
    wrap.appendChild(menu);
    wrap.appendChild(origInput);

    function syncHidden() {
      var raw = localInput.value.trim();
      var pasted = detectFromValue(raw);
      if (pasted) {
        selected = pasted;
        updateBtn();
        var norm = raw.startsWith('00') ? '+' + raw.slice(2) : raw;
        raw = norm.slice(pasted.code.length).trim();
        localInput.value = raw;
      }
      var digits = raw.replace(/[^\d]/g, '');
      if (digits.startsWith('0') && digits.length >= 8) {
        digits = digits.replace(/^0+/, '');
      }
      origInput.value = digits ? (selected.code + ' ' + digits) : '';
      origInput.dispatchEvent(new Event('input', { bubbles: true }));
    }

    function updateBtn() {
      flagSpan.textContent = selected.flag;
      codeSpan.textContent = selected.code;
    }

    function renderList(query) {
      var q = String(query || '').trim().toLowerCase();
      list.innerHTML = '';
      var count = 0;
      for (var i = 0; i < COUNTRIES.length; i++) {
        var c = COUNTRIES[i];
        if (q && c.name.toLowerCase().indexOf(q) === -1 && c.iso.toLowerCase().indexOf(q) === -1 && c.code.indexOf(q) === -1 && c.code.slice(1).indexOf(q) === -1) {
          continue;
        }
        count++;
        var li = document.createElement('li');
        li.className = 'sc-phone-opt' + (c.iso === selected.iso ? ' is-selected' : '');
        li.setAttribute('role', 'option');
        li.innerHTML =
          '<span class="sc-phone-flag">' + c.flag + '</span>' +
          '<span class="sc-phone-opt-name">' + c.name + '</span>' +
          '<span class="sc-phone-opt-code">' + c.code + '</span>';
        (function (country) {
          li.addEventListener('click', function () {
            selected = country;
            updateBtn();
            syncHidden();
            closeMenu();
            localInput.focus();
          });
        })(c);
        list.appendChild(li);
      }
      if (count === 0) {
        var empty = document.createElement('li');
        empty.className = 'sc-phone-empty';
        empty.textContent = 'No matching country';
        list.appendChild(empty);
      }
    }

    function openMenu() {
      menu.hidden = false;
      btn.setAttribute('aria-expanded', 'true');
      searchInput.value = '';
      renderList('');
      setTimeout(function () { searchInput.focus(); }, 10);
    }

    function closeMenu() {
      menu.hidden = true;
      btn.setAttribute('aria-expanded', 'false');
    }

    btn.addEventListener('click', function (e) {
      e.preventDefault();
      if (menu.hidden) openMenu(); else closeMenu();
    });

    searchInput.addEventListener('input', function () {
      renderList(searchInput.value);
    });

    localInput.addEventListener('input', syncHidden);
    localInput.addEventListener('blur', syncHidden);

    document.addEventListener('click', function (e) {
      if (!wrap.contains(e.target)) closeMenu();
    });

    wrap.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && !menu.hidden) {
        closeMenu();
        btn.focus();
      }
    });

    updateBtn();
    syncHidden();
  }

  function boot() {
    injectStyles();
    var inputs = document.querySelectorAll('input[data-phone-code-picker]');
    for (var i = 0; i < inputs.length; i++) {
      initInput(inputs[i]);
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
