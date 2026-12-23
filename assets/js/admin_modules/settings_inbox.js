/**
 * Sea College Dive Club — Admin CMS Module: Global Settings, Ad Pixels,
 * Masked Secrets Vault & Unified Leads/Check-Ins/WA/Lara Inbox (`assets/js/admin_modules/settings_inbox.js`).
 */
(function () {
  'use strict';

  function initSettingsInboxModule() {
    var SC = window.SC_ADMIN;
    if (!SC || !SC.authenticated) {
      return;
    }
    var esc = SC.esc;

    var SECRET_KEYS_META = [
      { key: 'META_CAPI_TOKEN', label: 'Meta Conversions API (CAPI) System User Token' },
      { key: 'META_ACCESS_TOKEN', label: 'Meta Graph / Catalog Access Token' },
      { key: 'GOOGLE_PLACES_API_KEY', label: 'Google Places API Key (Optional Tier-1 Sync)' },
      { key: 'TRIPADVISOR_API_KEY', label: 'Tripadvisor Content API Key' },
      { key: 'GEMINI_API_KEY', label: 'Google Gemini API Key (Lara Multilingual Concierge)' },
      { key: 'SMTP_PASS', label: 'Hostinger SMTP Password (info@seacollegediveclub.com)' },
      { key: 'PRICE_SYNC_SECRET', label: 'Master EUR Google Sheet Webhook Secret' },
      { key: 'META_WEBHOOK_VERIFY_TOKEN', label: 'Meta WhatsApp Webhook Verify Token' },
      { key: 'META_APP_SECRET', label: 'Meta App Secret (HMAC Signature Verification)' }
    ];

    var state = {
      loadedSettings: false,
      loadedInbox: false,
      settings: {},
      secretsStatus: {},
      activeChannel: 'leads',
      inboxData: {
        leads: [],
        checkins: [],
        wa_clicks: [],
        lara: [],
        counts: { leads: 0, checkins: 0, wa_clicks: 0, lara: 0 }
      }
    };

    async function loadSettings() {
      try {
        var res = await SC.apiGet('settings.get');
        state.loadedSettings = true;
        state.settings = res.settings || {};
        state.secretsStatus = res.secrets_status || {};
        populateGeneralAndPixelsForms();
        renderSecretsGrid();
      } catch (err) {
        SC.toast(err.message || 'Failed to load Global Settings.', 'error');
      }
    }

    async function loadInbox() {
      var q = ((document.getElementById('sinb-inbox-search') || {}).value || '').trim();
      try {
        var res = await SC.apiGet('inbox.list', { channel: state.activeChannel, q: q });
        state.loadedInbox = true;
        state.inboxData.leads = Array.isArray(res.leads) ? res.leads : [];
        state.inboxData.checkins = Array.isArray(res.checkins) ? res.checkins : [];
        state.inboxData.wa_clicks = Array.isArray(res.wa_clicks) ? res.wa_clicks : [];
        state.inboxData.lara = Array.isArray(res.lara) ? res.lara : [];
        state.inboxData.counts = res.counts || { leads: 0, checkins: 0, wa_clicks: 0, lara: 0 };

        updateInboxCountsAndExportHref(q);
        renderInboxTable();
      } catch (err) {
        SC.toast(err.message || 'Failed to load Unified Inbox.', 'error');
      }
    }

    function updateInboxCountsAndExportHref(q) {
      var c = state.inboxData.counts || {};
      var setTxt = function (id, val) {
        var el = document.getElementById(id);
        if (el) {
          el.textContent = String(val || 0);
        }
      };
      setTxt('sinb-cnt-leads', c.leads);
      setTxt('sinb-cnt-checkins', c.checkins);
      setTxt('sinb-cnt-wa', c.wa_clicks);
      setTxt('sinb-cnt-lara', c.lara);

      var expLink = document.getElementById('sinb-btn-export-csv');
      if (expLink) {
        var qs = new URLSearchParams();
        qs.set('action', 'inbox.export');
        qs.set('channel', state.activeChannel);
        if (q) {
          qs.set('q', q);
        }
        expLink.href = '/handlers/admin_api.php?' + qs.toString();
      }
    }

    function renderInboxTable() {
      var thead = document.getElementById('sinb-inbox-thead');
      var tbody = document.getElementById('sinb-inbox-tbody');
      if (!thead || !tbody) {
        return;
      }

      var ch = state.activeChannel;
      if (ch === 'checkins') {
        thead.innerHTML = '<tr><th>Submitted</th><th>Diver Name</th><th>Phone</th><th>Arrival &amp; Hotel</th><th>Cert &amp; Logged</th><th>Sizes &amp; Medical</th></tr>';
        var ciRows = state.inboxData.checkins;
        if (ciRows.length === 0) {
          tbody.innerHTML = '<tr><td colspan="6" class="adm-muted">No diver check-ins recorded yet.</td></tr>';
          return;
        }
        tbody.innerHTML = ciRows.map(function (r) {
          return '<tr>' +
            '<td class="adm-num">' + esc(r.submitted_at || '') + '</td>' +
            '<td><strong>' + esc(r.name || '') + '</strong> <span class="adm-badge adm-badge--muted">' + esc((r.lang || 'en').toUpperCase()) + '</span></td>' +
            '<td class="adm-num">' + esc(r.phone || '') + '</td>' +
            '<td>' + esc(r.arrival_date || '—') + '<br><small class="adm-muted">' + esc(r.hotel || '') + '</small></td>' +
            '<td>' + esc((r.cert_agency || '') + ' ' + (r.cert_number || '')) + '<br><small class="adm-muted">' + esc((r.logged_dives || '0') + ' dives · last ' + (r.last_dive_date || '—')) + '</small></td>' +
            '<td><small>Wetsuit: ' + esc(r.wetsuit_size || '—') + ' · BCD: ' + esc(r.bcd_size || '—') + ' · Fins: ' + esc(r.fin_size || '—') + '<br>Med: ' + esc(r.medical_flags || 'all_no') + '</small></td>' +
            '</tr>';
        }).join('');
        return;
      }

      if (ch === 'wa_clicks') {
        thead.innerHTML = '<tr><th>Clicked At</th><th>Placement</th><th>Trip / Item</th><th>Est. EUR</th><th>Lang</th><th>Attribution</th></tr>';
        var waRows = state.inboxData.wa_clicks;
        if (waRows.length === 0) {
          tbody.innerHTML = '<tr><td colspan="6" class="adm-muted">No WhatsApp or Call beacon clicks recorded yet.</td></tr>';
          return;
        }
        tbody.innerHTML = waRows.map(function (r) {
          var attrBits = [];
          if (r.gclid) { attrBits.push('GCLID'); }
          if (r.fbclid) { attrBits.push('FBCLID'); }
          if (r.seller) { attrBits.push('Seller: ' + r.seller); }
          return '<tr>' +
            '<td class="adm-num">' + esc(r.clicked_at || '') + '</td>' +
            '<td><code>' + esc(r.placement || '') + '</code></td>' +
            '<td><strong>' + esc(r.item_name || r.item_id || 'General WA') + '</strong></td>' +
            '<td class="adm-num">€' + esc(r.value_eur || '0') + '</td>' +
            '<td><span class="adm-badge adm-badge--cyan">' + esc((r.lang || 'en').toUpperCase()) + '</span></td>' +
            '<td class="adm-muted">' + esc(attrBits.join(' · ') || 'Direct') + '</td>' +
            '</tr>';
        }).join('');
        return;
      }

      if (ch === 'lara') {
        thead.innerHTML = '<tr><th>Time</th><th>Channel</th><th>Guest / Sender</th><th>Guest Message</th><th>Lara Reply</th></tr>';
        var lRows = state.inboxData.lara;
        if (lRows.length === 0) {
          tbody.innerHTML = '<tr><td colspan="5" class="adm-muted">No Lara Meta/Email concierge logs recorded yet.</td></tr>';
          return;
        }
        tbody.innerHTML = lRows.map(function (r) {
          return '<tr>' +
            '<td class="adm-num">' + esc(r.ts || '') + '</td>' +
            '<td><span class="adm-badge adm-badge--emerald">' + esc(r.channel || 'whatsapp') + '</span></td>' +
            '<td><strong>' + esc(r.name || '') + '</strong><br><small class="adm-muted">' + esc(r.sender || '') + '</small></td>' +
            '<td>' + esc(r.text || '') + '</td>' +
            '<td class="adm-muted">' + esc(r.reply || '—') + '</td>' +
            '</tr>';
        }).join('');
        return;
      }

      // Default: Website Booking & Contact Leads (`leads`)
      thead.innerHTML = '<tr><th>Received At</th><th>Guest</th><th>Contact</th><th>Trip / Cart Interest</th><th>Date &amp; Hotel</th><th>Est. Total</th></tr>';
      var leadRows = state.inboxData.leads;
      if (leadRows.length === 0) {
        tbody.innerHTML = '<tr><td colspan="6" class="adm-muted">No website booking leads recorded yet.</td></tr>';
        return;
      }
      tbody.innerHTML = leadRows.map(function (r) {
        return '<tr>' +
          '<td class="adm-num">' + esc(r.received_at || '') + '</td>' +
          '<td><strong>' + esc(r.name || '') + '</strong> <span class="adm-badge adm-badge--cyan">' + esc((r.lang || 'en').toUpperCase()) + '</span></td>' +
          '<td class="adm-num">' + esc(r.phone || '') + (r.email ? ('<br><small class="adm-muted">' + esc(r.email) + '</small>') : '') + '</td>' +
          '<td>' + esc(r.interest || 'General Inquiry') + (r.people ? (' <small class="adm-muted">(' + esc(r.people) + ' pax)</small>') : '') + '</td>' +
          '<td>' + esc(r.date || '—') + (r.hotel ? ('<br><small class="adm-muted">' + esc(r.hotel) + '</small>') : '') + '</td>' +
          '<td class="adm-num"><strong>€' + esc(r.estimated_total_eur || '0') + '</strong></td>' +
          '</tr>';
      }).join('');
    }

    function populateGeneralAndPixelsForms() {
      var s = state.settings || {};
      var biz = s.BUSINESS || {};
      var soc = s.SOCIAL || {};
      var rates = s.CURRENCY_RATES || {};

      var setVal = function (id, v) {
        var el = document.getElementById(id);
        if (el && v !== undefined && v !== null) {
          el.value = String(v);
        }
      };
      var setChk = function (id, v) {
        var el = document.getElementById(id);
        if (el) {
          el.checked = !!v;
        }
      };

      setVal('sinb-site-name', s.SITE_NAME);
      setVal('sinb-wa-number', s.WHATSAPP_NUMBER);
      setVal('sinb-biz-phone', biz.phone);
      setVal('sinb-biz-phone-disp', biz.phone_display);
      setVal('sinb-biz-email', biz.email);
      setVal('sinb-lead-email', s.LEAD_NOTIFY_EMAIL);
      setVal('sinb-lead-cc-email', s.LEAD_NOTIFY_CC_EMAIL !== undefined ? s.LEAD_NOTIFY_CC_EMAIL : '');
      setVal('sinb-lara-stage', s.LARA_STAGE_MODE || 'lara_only');
      setVal('sinb-biz-street', biz.street);
      setVal('sinb-biz-city', biz.city);
      setVal('sinb-biz-hours-disp', biz.hours_display);
      setVal('sinb-maps-url', s.MAPS_URL);
      setVal('sinb-place-id', s.GOOGLE_PLACE_ID);

      setVal('sinb-soc-ig', soc.instagram);
      setVal('sinb-soc-fb', soc.facebook);
      setVal('sinb-soc-yt', soc.youtube);
      setVal('sinb-soc-tt', soc.tiktok);
      setVal('sinb-soc-tg', soc.telegram);
      setVal('sinb-soc-ta', soc.tripadvisor);

      setVal('sinb-cur-eur', 1.0);
      setVal('sinb-cur-usd', rates.USD);
      setVal('sinb-cur-gbp', rates.GBP);
      setVal('sinb-cur-egp', rates.EGP);
      setVal('sinb-cur-pln', rates.PLN);
      setVal('sinb-cur-aed', rates.AED);
      setVal('sinb-cur-sar', rates.SAR);
      setVal('sinb-cur-cny', rates.CNY);

      setVal('sinb-gtm-id', s.GTM_ID);
      setVal('sinb-ga4-id', s.GA4_ID);
      setVal('sinb-gads-id', s.GOOGLE_ADS_ID);
      setVal('sinb-gads-lead', s.GOOGLE_ADS_LEAD_LABEL);
      setVal('sinb-gads-wa', s.GOOGLE_ADS_WHATSAPP_LABEL);
      setVal('sinb-gads-call', s.GOOGLE_ADS_CALL_LABEL);
      setVal('sinb-meta-pixel', s.META_PIXEL_ID);
      setVal('sinb-meta-cat', s.META_CATALOG_ID);
      setVal('sinb-tiktok-pixel', s.TIKTOK_PIXEL_ID);
      setVal('sinb-uet-id', s.MICROSOFT_UET_ID);
      setVal('sinb-linkedin-id', s.LINKEDIN_PARTNER_ID);
      setVal('sinb-crm-webhook', s.CRM_WEBHOOK_URL);

      setChk('sinb-gtg-enabled', s.GTG_ENABLED);
      setChk('sinb-ga4-via-gtm', s.GA4_VIA_GTM);
      setChk('sinb-ads-via-gtm', s.GOOGLE_ADS_VIA_GTM);
      setChk('sinb-en-meta', s.ENABLE_META_PIXEL);
      setChk('sinb-en-tiktok', s.ENABLE_TIKTOK_PIXEL);
      setChk('sinb-en-uet', s.ENABLE_MICROSOFT_UET);
      setChk('sinb-en-linkedin', s.ENABLE_LINKEDIN_TAG);
      setChk('sinb-lara-wa', s.LARA_WHATSAPP_AUTOREPLY);
    }

    function renderSecretsGrid() {
      var grid = document.getElementById('sinb-secrets-grid');
      if (!grid) {
        return;
      }
      grid.innerHTML = SECRET_KEYS_META.map(function (item) {
        var st = state.secretsStatus[item.key] || { configured: false, masked: '' };
        var badge = st.configured
          ? '<span class="adm-badge adm-badge--emerald">Configured</span>'
          : '<span class="adm-badge adm-badge--muted">Empty</span>';
        var inpId = 'sinb-sec-' + item.key.toLowerCase();
        return '<div class="adm-field">' +
          '<label class="adm-label" for="' + esc(inpId) + '">' + esc(item.label) + ' ' + badge + '<br><code>' + esc(item.key) + '</code></label>' +
          '<div class="adm-pass-wrap">' +
          '<input type="password" id="' + esc(inpId) + '" data-secret-key="' + esc(item.key) + '" class="adm-input" dir="ltr" autocomplete="new-password" value="' + esc(st.masked || '') + '" placeholder="Leave blank to preserve current secret">' +
          '<button type="button" class="adm-btn adm-btn--ghost adm-btn--sm" data-toggle-pass="' + esc(inpId) + '">Show</button>' +
          '</div></div>';
      }).join('');
    }

    var panel = document.getElementById('admin-tab-settings-inbox');
    if (panel) {
      panel.addEventListener('click', function (ev) {
        var subBtn = ev.target.closest('[data-sinb-subtab]');
        if (subBtn) {
          var targetPane = subBtn.getAttribute('data-sinb-subtab');
          panel.querySelectorAll('[data-sinb-subtab]').forEach(function (b) {
            b.classList.toggle('is-active', b === subBtn);
          });
          panel.querySelectorAll('[data-sinb-pane]').forEach(function (p) {
            p.hidden = p.getAttribute('data-sinb-pane') !== targetPane;
          });
          return;
        }

        var chBtn = ev.target.closest('[data-sinb-channel]');
        if (chBtn) {
          state.activeChannel = chBtn.getAttribute('data-sinb-channel') || 'leads';
          document.querySelectorAll('[data-sinb-channel]').forEach(function (b) {
            var act = b === chBtn;
            b.classList.toggle('adm-btn--cyan', act);
            b.classList.toggle('adm-btn--ghost', !act);
          });
          updateInboxCountsAndExportHref(((document.getElementById('sinb-inbox-search') || {}).value || '').trim());
          renderInboxTable();
        }
      });
    }

    var refreshInboxBtn = document.getElementById('sinb-btn-refresh-inbox');
    if (refreshInboxBtn) {
      refreshInboxBtn.addEventListener('click', loadInbox);
    }

    var searchTimer = null;
    var inboxSearch = document.getElementById('sinb-inbox-search');
    if (inboxSearch) {
      inboxSearch.addEventListener('input', function () {
        window.clearTimeout(searchTimer);
        searchTimer = window.setTimeout(loadInbox, 200);
      });
    }

    var genForm = document.getElementById('sinb-general-form');
    if (genForm) {
      genForm.addEventListener('submit', async function (ev) {
        ev.preventDefault();
        var val = function (id) { return ((document.getElementById(id) || {}).value || '').trim(); };
        var num = function (id) { return parseFloat(val(id)); };
        var payload = {
          SITE_NAME: val('sinb-site-name'),
          WHATSAPP_NUMBER: val('sinb-wa-number'),
          LEAD_NOTIFY_EMAIL: val('sinb-lead-email'),
          LEAD_NOTIFY_CC_EMAIL: val('sinb-lead-cc-email'),
          LARA_STAGE_MODE: val('sinb-lara-stage') || 'lara_only',
          MAPS_URL: val('sinb-maps-url'),
          GOOGLE_PLACE_ID: val('sinb-place-id'),
          BUSINESS: {
            phone: val('sinb-biz-phone'),
            phone_display: val('sinb-biz-phone-disp'),
            email: val('sinb-biz-email'),
            street: val('sinb-biz-street'),
            city: val('sinb-biz-city'),
            hours_display: val('sinb-biz-hours-disp')
          },
          SOCIAL: {
            instagram: val('sinb-soc-ig'),
            facebook: val('sinb-soc-fb'),
            youtube: val('sinb-soc-yt'),
            tiktok: val('sinb-soc-tt'),
            telegram: val('sinb-soc-tg'),
            tripadvisor: val('sinb-soc-ta')
          },
          CURRENCY_RATES: {
            EUR: 1.0,
            USD: num('sinb-cur-usd'),
            GBP: num('sinb-cur-gbp'),
            EGP: num('sinb-cur-egp'),
            PLN: num('sinb-cur-pln'),
            AED: num('sinb-cur-aed'),
            SAR: num('sinb-cur-sar'),
            CNY: num('sinb-cur-cny')
          }
        };
        try {
          var res = await SC.apiPost('settings.save', payload);
          if (res.settings) {
            state.settings = res.settings;
            populateGeneralAndPixelsForms();
          }
          SC.toast('Saved NAP contact details, social links & currency rates!', 'success');
        } catch (err) {
          SC.toast(err.message || 'Failed to save general settings.', 'error');
        }
      });
    }

    var pixForm = document.getElementById('sinb-pixels-form');
    if (pixForm) {
      pixForm.addEventListener('submit', async function (ev) {
        ev.preventDefault();
        var val = function (id) { return ((document.getElementById(id) || {}).value || '').trim(); };
        var chk = function (id) { return !!((document.getElementById(id) || {}).checked); };
        var payload = {
          GTM_ID: val('sinb-gtm-id'),
          GA4_ID: val('sinb-ga4-id'),
          GOOGLE_ADS_ID: val('sinb-gads-id'),
          GOOGLE_ADS_LEAD_LABEL: val('sinb-gads-lead'),
          GOOGLE_ADS_WHATSAPP_LABEL: val('sinb-gads-wa'),
          GOOGLE_ADS_CALL_LABEL: val('sinb-gads-call'),
          META_PIXEL_ID: val('sinb-meta-pixel'),
          META_CATALOG_ID: val('sinb-meta-cat'),
          TIKTOK_PIXEL_ID: val('sinb-tiktok-pixel'),
          MICROSOFT_UET_ID: val('sinb-uet-id'),
          LINKEDIN_PARTNER_ID: val('sinb-linkedin-id'),
          CRM_WEBHOOK_URL: val('sinb-crm-webhook'),
          GTG_ENABLED: chk('sinb-gtg-enabled'),
          GA4_VIA_GTM: chk('sinb-ga4-via-gtm'),
          GOOGLE_ADS_VIA_GTM: chk('sinb-ads-via-gtm'),
          ENABLE_META_PIXEL: chk('sinb-en-meta'),
          ENABLE_TIKTOK_PIXEL: chk('sinb-en-tiktok'),
          ENABLE_MICROSOFT_UET: chk('sinb-en-uet'),
          ENABLE_LINKEDIN_TAG: chk('sinb-en-linkedin'),
          LARA_WHATSAPP_AUTOREPLY: chk('sinb-lara-wa')
        };
        try {
          var res = await SC.apiPost('settings.save', payload);
          if (res.settings) {
            state.settings = res.settings;
            populateGeneralAndPixelsForms();
          }
          SC.toast('Saved analytics & ad pixel configuration!', 'success');
        } catch (err) {
          SC.toast(err.message || 'Failed to save pixels.', 'error');
        }
      });
    }

    var secForm = document.getElementById('sinb-secrets-form');
    if (secForm) {
      secForm.addEventListener('submit', async function (ev) {
        ev.preventDefault();
        var secrets = {};
        document.querySelectorAll('[data-secret-key]').forEach(function (inp) {
          var k = inp.getAttribute('data-secret-key');
          if (k) {
            secrets[k] = inp.value;
          }
        });
        try {
          var res = await SC.apiPost('settings.save_secrets', { secrets: secrets });
          if (res.secrets_status) {
            state.secretsStatus = res.secrets_status;
            renderSecretsGrid();
          }
          SC.toast('Secrets vault updated atomically (untouched secrets preserved)!', 'success');
        } catch (err) {
          SC.toast(err.message || 'Failed to update secrets.', 'error');
        }
      });
    }

    function bootTab() {
      if (!state.loadedInbox) {
        loadInbox();
      }
      if (!state.loadedSettings) {
        loadSettings();
      }
    }

    window.addEventListener('sc:admin:tabchange', function (ev) {
      if (ev.detail && ev.detail.tab === 'settings-inbox') {
        bootTab();
      }
    });

    if (SC.activeTab === 'settings-inbox') {
      bootTab();
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initSettingsInboxModule);
  } else {
    initSettingsInboxModule();
  }
})();
