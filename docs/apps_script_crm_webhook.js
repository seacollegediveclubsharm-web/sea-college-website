/**
 * Sea College Dive Club — Google Sheets CRM & Cross-Channel (Google + Meta) Offline Conversion Webhook
 * ----------------------------------------------------------------------------------------------------
 * Setup (takes 60 seconds):
 *   1. Open the Sheet: https://docs.google.com/spreadsheets/d/1ItvQGWnrHwnSbyGDoGNtV2CkVwNJXIyU_aaIFxIOGbc/edit
 *   2. Extensions -> Apps Script -> delete placeholder code -> paste this ENTIRE file -> Save.
 *   3. Deploy -> Manage deployments -> Edit -> New version -> Deploy (or New deployment -> Web app).
 */

function inferChannel(data) {
  const gclid = String(data.gclid || data.gbraid || data.wbraid || '').trim();
  const fbclid = String(data.fbclid || data.fbc || data._fbc || '').trim();
  const ttclid = String(data.ttclid || '').trim();
  const msclkid = String(data.msclkid || '').trim();
  const src = String(data.utm_source || '').trim().toLowerCase();

  if (data.channel_source) return String(data.channel_source);
  if (gclid && fbclid) return 'Cross-Channel (Google + Meta)';
  if (gclid || src === 'google') return 'Google Ads';
  if (fbclid || src === 'meta' || src === 'facebook' || src === 'instagram' || src === 'ig' || src === 'fb') return 'Meta Ads';
  if (ttclid || src === 'tiktok') return 'TikTok Ads';
  if (msclkid || src === 'bing' || src === 'microsoft') return 'Microsoft Ads';
  if (src) return src.toUpperCase();
  return 'Organic / Direct';
}

function sanitizeSheetPhone_(rawPhone) {
  const rawPh = String(rawPhone || '').trim();
  if (!rawPh) return '';
  const digits = rawPh.replace(/\D+/g, '');
  const norm = (rawPh.charAt(0) === '+' && digits.length >= 7) ? digits : rawPh;
  return /^[=+\-@\t\r]/.test(norm) ? ("'" + norm) : norm;
}

function sanitizeSheetText_(val) {
  if (val === null || val === undefined) return '';
  const s = String(val).trim();
  if (!s) return '';
  return /^[=+\-@\t\r]/.test(s) ? ("'" + s) : s;
}

function escapeNonFormulaLeadRow_(row, maxCol) {
  const limit = Math.min(row.length, maxCol);
  for (let c = 0; c < limit; c++) {
    if (typeof row[c] !== 'string' || row[c] === '') continue;
    if (c === 29 && /^=HYPERLINK\(/i.test(row[c])) continue;
    if (/^[=+\-@\t\r]/.test(row[c])) {
      row[c] = "'" + row[c];
    }
  }
  return row;
}

function ensureSheetColumns_(sh, minCols) {
  if (!sh || typeof sh.getMaxColumns !== 'function' || typeof sh.insertColumnsAfter !== 'function') return;
  const maxCols = sh.getMaxColumns();
  if (maxCols < minCols) {
    sh.insertColumnsAfter(maxCols, minCols - maxCols);
  }
}

function buildConciergeCell_(data) {
  const laraUrl = String(data.lara_wa_url || '').trim();
  const sayedUrl = String(data.eng_sayed_wa_url || '').trim();
  const isDual = String(data.stage_mode || '').toLowerCase() === 'dual';
  if (laraUrl && /^https:\/\//i.test(laraUrl)) {
    return '=HYPERLINK("' + laraUrl.replace(/"/g, '""') + '", "📲 Send to Lara (+20 10 3399 1525)")';
  }
  if ((isDual || !laraUrl) && sayedUrl && /^https:\/\//i.test(sayedUrl)) {
    return '=HYPERLINK("' + sayedUrl.replace(/"/g, '""') + '", "📲 Send to Eng. Sayed (+20 11 1456 7886)")';
  }
  return 'https://wa.me/201033991525';
}

function buildWaClickNote_(data) {
  const isDual = String(data.stage_mode || '').toLowerCase() === 'dual' || Boolean(String(data.eng_sayed_wa_url || '').trim());
  return isDual
    ? 'WhatsApp Click — Lara (+20 10 33991525) / Ops (+20 11 1456 7886) ✅'
    : 'WhatsApp Click — Lara (+20 10 3399 1525) ✅';
}

/**
 * Deduplicate Leads!B2:B (`Event_ID`): if `eventId` already exists in `Leads`,
 * update non-empty fields in place (preserving existing Paid/Confirmed Status,
 * Final_Paid_EUR, OCT_Exported, First_Touch_Channel, Done status, real guest/cart/link,
 * live staff cols AE:AG [Client_FollowUp_Link, Lead_Final_Status, Lara_Last_Update],
 * and sheet formulas in Col AD & Cols AE:AK) while re-escaping any non-formula leading
 * `[=+\-@]` strings stripped by `getValues()`.
 * Returns `{ inserted: boolean, row: number }`.
 */
function upsertLeadRowByEventId_(sh, eventId, newRow) {
  if (!sh) return { inserted: false, row: 0 };
  ensureSheetColumns_(sh, newRow.length);
  const ev = String(eventId || '').trim();
  const lastRow = sh.getLastRow();
  const isWaClickRow = String(newRow[2] || '').trim() === 'WhatsApp_Clicked';
  if (ev && lastRow >= 2) {
    const evCol = sh.getRange(2, 2, lastRow - 1, 1).getValues();
    for (let i = evCol.length - 1; i >= 0; i--) {
      if (String(evCol[i][0] || '').trim() === ev) {
        const targetRow = i + 2;
        const width = Math.max(newRow.length, sh.getLastColumn(), 37);
        ensureSheetColumns_(sh, width);
        const range = sh.getRange(targetRow, 1, 1, width);
        const existing = range.getValues()[0];
        const existingFormulas = (typeof range.getFormulas === 'function')
          ? ((range.getFormulas() && range.getFormulas()[0]) || [])
          : [];
        const merged = existing.slice(0, width);
        if (existingFormulas[29]) {
          merged[29] = existingFormulas[29];
        }
        for (let fc = 30; fc < width; fc++) {
          if (existingFormulas[fc]) {
            merged[fc] = existingFormulas[fc];
          }
        }
        for (let c = 0; c < newRow.length; c++) {
          const incoming = newRow[c];
          const cur = merged[c];
          const curTrim = String(cur === null || cur === undefined ? '' : cur).trim();
          const incTrim = String(incoming === null || incoming === undefined ? '' : incoming).trim();
          // Preserve Received_At (A=0), Paid/Confirmed status (C=2), Final_Paid_EUR (D=3),
          // OCT_Exported (U=20), First_Touch_Channel (AA=26), 'Done' status (AC=28),
          // and live CRM workflow cols AE=30 (Client_FollowUp_Link), AF=31 (Lead_Final_Status), AG=32 (Lara_Last_Update)
          if (c === 0 && curTrim !== '') continue;
          if (c === 2 && /^(Paid|Confirmed)$/i.test(curTrim)) continue;
          if (c === 2 && incTrim === 'WhatsApp_Clicked' && curTrim !== '') continue;
          if (c === 3 && curTrim !== '') continue;
          if (c === 4 && incTrim.indexOf('(WhatsApp Click') === 0 && curTrim !== '' && curTrim.indexOf('(WhatsApp Click') !== 0) continue;
          if (c === 14 && isWaClickRow && curTrim !== '' && curTrim !== '[]') continue;
          if (c === 20 && curTrim !== '') continue;
          if (c === 26 && curTrim !== '') continue;
          if (c === 28 && (curTrim === 'Done' || (isWaClickRow && curTrim !== ''))) continue;
          if (c === 29 && (isWaClickRow || incTrim.indexOf('WhatsApp Click —') === 0) && curTrim !== '') continue;
          if ((c === 30 || c === 31 || c === 32) && curTrim !== '' && incTrim === '') continue;
          if (incoming !== '' && incoming !== null && incoming !== undefined && incoming !== '[]') {
            merged[c] = incoming;
          }
        }
        // Re-escape non-formula user columns (0..29, except intentional =HYPERLINK in Col AD=29)
        // because Google Sheets Range.getValues() strips leading "'" text-escape prefixes!
        escapeNonFormulaLeadRow_(merged, 30);
        sh.getRange(targetRow, 1, 1, merged.length).setValues([merged]);
        return { inserted: false, row: targetRow };
      }
    }
  }
  const safeNewRow = escapeNonFormulaLeadRow_(newRow.slice(), 30);
  sh.appendRow(safeNewRow);
  return { inserted: true, row: sh.getLastRow() };
}

function doGet(e) {
  return ContentService.createTextOutput(JSON.stringify({
    ok: true,
    version: 'v4-lara-only-safe-cols',
    stage_default: 'lara_only',
    lara_whatsapp: '201033991525',
    preserved_cols: 'AE:AG (Client_FollowUp_Link, Lead_Final_Status, Lara_Last_Update)',
    meta_cols: 'AH:AK (Seller_Tag, Form_ID, NY2027_Goal, Seller_Branch)',
    ts: new Date().toISOString()
  })).setMimeType(ContentService.MimeType.JSON);
}

function doPost(e) {
  try {
    const data = JSON.parse((e && e.postData && e.postData.contents) || '{}');
    const ss = SpreadsheetApp.getActiveSpreadsheet();
    const type = String(data.type || 'lead').toLowerCase();
    const chSource = sanitizeSheetText_(inferChannel(data));
    const firstCh = sanitizeSheetText_(data.first_channel || chSource);
    const journey = sanitizeSheetText_(data.journey_path || chSource);
    let leadWrite = null;

    const sellerTag = String(data.sales_rep || data.seller_username || data.seller || '').trim();
    const formId = String(data.form_id || data.form || data.action || type).trim();
    const ny2027Goal = String(data.ny2027_goal || data.goal_id || '').trim();
    const sellerBranch = String(data.seller_branch || '').trim();

    if (type === 'newsletter') {
      const sh = ss.getSheetByName('Newsletter') || ss.insertSheet('Newsletter');
      sh.appendRow([
        data.subscribed_at || new Date().toISOString(),
        sanitizeSheetText_(data.event_id),
        sanitizeSheetText_(data.email),
        sanitizeSheetText_(data.lang || 'en'),
        sanitizeSheetText_(data.utm_source),
        sanitizeSheetText_(data.utm_campaign),
        sanitizeSheetText_(data.consent_state),
        sanitizeSheetText_(data.seller),
        sanitizeSheetText_(data.source)
      ]);
    } else if (type === 'checkin') {
      const sh = ss.getSheetByName('Checkins') || ss.insertSheet('Checkins');
      sh.appendRow([
        data.submitted_at || new Date().toISOString(),
        sanitizeSheetText_(data.lead_event_id || data.checkin_id),
        sanitizeSheetText_(data.name),
        sanitizeSheetPhone_(data.phone),
        sanitizeSheetText_(data.arrival_date),
        sanitizeSheetText_(data.hotel),
        sanitizeSheetText_(data.room_number),
        data.divers_count || 1,
        sanitizeSheetText_(data.cert_agency),
        sanitizeSheetText_(data.cert_number),
        sanitizeSheetText_(data.logged_dives),
        sanitizeSheetText_(data.last_dive_date),
        sanitizeSheetText_(data.height_cm),
        sanitizeSheetText_(data.weight_kg),
        sanitizeSheetText_(data.wetsuit_size),
        sanitizeSheetText_(data.fin_size),
        sanitizeSheetText_(data.bcd_size),
        sanitizeSheetText_(data.nitrox_request || 'no'),
        sanitizeSheetText_(data.medical_flags || 'all_no'),
        sanitizeSheetText_(data.medical_waiver || 'yes'),
        sanitizeSheetText_(data.gear_notes),
        sanitizeSheetText_(data.lang || 'en'),
        sanitizeSheetText_(data.gclid || data.gbraid || data.wbraid),
        sanitizeSheetText_(data.fbclid),
        sanitizeSheetText_(data.ttclid),
        sanitizeSheetText_(data.msclkid),
        sanitizeSheetText_(sellerTag),
        sanitizeSheetText_(sellerBranch)
      ]);
    } else if (type === 'whatsapp_click') {
      const waSheet = ss.getSheetByName('WhatsApp_Clicks');
      if (waSheet) {
        waSheet.appendRow([
          data.received_at || new Date().toISOString(),
          sanitizeSheetText_(data.event_id),
          sanitizeSheetText_(data.kind || 'whatsapp_click'),
          sanitizeSheetText_(data.placement),
          sanitizeSheetText_(data.lang || 'en'),
          sanitizeSheetText_(data.interest),
          data.people || 1,
          sanitizeSheetText_(data.date),
          sanitizeSheetText_(data.hotel),
          data.estimated_total_eur || 0,
          sanitizeSheetText_(data.gclid || data.gbraid || data.wbraid),
          sanitizeSheetText_(data.fbclid),
          sanitizeSheetText_(data.ttclid),
          sanitizeSheetText_(data.msclkid),
          sanitizeSheetText_(data.fbc || data._fbc),
          sanitizeSheetText_(data.fbp || data._fbp),
          sanitizeSheetText_(data.utm_source),
          sanitizeSheetText_(data.utm_medium),
          sanitizeSheetText_(data.utm_campaign),
          sanitizeSheetText_(data.page_url),
          chSource,
          journey,
          sellerTag,
          sellerBranch
        ]);
      }
      // Preserves exact columns A..Y (1..25), Channel_Source..Journey_Path in Z..AB (26..28), and Eng. Sayed cols in AC..AD (29..30)
      const sh = ss.getSheetByName('Leads');
      if (sh && (data.gclid || data.gbraid || data.wbraid || data.fbclid || data.fbc || data._fbc || data.ttclid || data.msclkid || !waSheet)) {
        leadWrite = upsertLeadRowByEventId_(sh, data.event_id, [
          data.received_at || new Date().toISOString(),
          sanitizeSheetText_(data.event_id),
          'WhatsApp_Clicked',
          '',
          '(WhatsApp Click — ' + String(data.placement || 'site') + ')',
          '',
          '',
          sanitizeSheetText_(data.interest),
          data.people || 1,
          sanitizeSheetText_(data.date),
          sanitizeSheetText_(data.hotel),
          '',
          sanitizeSheetText_(data.lang || 'en'),
          data.estimated_total_eur || 0,
          JSON.stringify([{ item_id: data.item_id || '', page: data.page_url || '' }]),
          sanitizeSheetText_(data.gclid || data.gbraid || data.wbraid),
          sanitizeSheetText_(data.fbclid),
          sanitizeSheetText_(data.utm_source),
          sanitizeSheetText_(data.utm_medium),
          sanitizeSheetText_(data.utm_campaign),
          '',
          sanitizeSheetText_(data.ttclid),
          sanitizeSheetText_(data.msclkid),
          sanitizeSheetText_(data.fbc || data._fbc),
          sanitizeSheetText_(data.fbp || data._fbp),
          chSource,
          firstCh,
          journey,
          'Done',
          buildWaClickNote_(data),
          '',
          '',
          '',
          sanitizeSheetText_(sellerTag),
          sanitizeSheetText_(formId),
          sanitizeSheetText_(ny2027Goal),
          sanitizeSheetText_(sellerBranch)
        ]);
      }
    } else if (type === 'paid_update' || type === 'paid' || type === 'status_update') {
      const sh = ss.getSheetByName('Leads');
      let updatedRow = 0;
      const targetEv = String(data.event_id || '').trim();
      const targetPh = String(data.phone || '').replace(/\D+/g, '');
      const targetEm = String(data.email || '').trim().toLowerCase();
      const newStatus = sanitizeSheetText_(data.status || (type === 'status_update' ? 'Confirmed' : 'Paid')) || 'Paid';
      const paidEurVal = Number(data.final_paid_eur || data.estimated_total_eur || 0);

      if (sh && sh.getLastRow() >= 2) {
        const allVals = sh.getRange(2, 1, sh.getLastRow() - 1, 28).getValues();
        for (let i = allVals.length - 1; i >= 0; i--) {
          const rEv = String(allVals[i][1] || '').trim();
          const rPh = String(allVals[i][5] || '').replace(/\D+/g, '');
          const rEm = String(allVals[i][6] || '').trim().toLowerCase();
          if ((targetEv && rEv === targetEv) || (targetPh.length >= 8 && rPh === targetPh) || (targetEm && rEm === targetEm)) {
            updatedRow = i + 2;
            sh.getRange(updatedRow, 3).setValue(newStatus);
            if (paidEurVal > 0) {
              sh.getRange(updatedRow, 4).setValue(paidEurVal);
            }
            const alreadyExported = String(allVals[i][20] || '').trim();
            if (newStatus === 'Paid' && !alreadyExported) {
              const convTime = Utilities.formatDate(new Date(), 'Africa/Cairo', 'yyyy-MM-dd HH:mm:ss+02:00');
              const rowGclid = sanitizeSheetText_(allVals[i][15] || data.gclid || data.gbraid || data.wbraid || '');
              const rowFbclid = sanitizeSheetText_(allVals[i][16] || data.fbclid || '');
              const rowFbc = sanitizeSheetText_(allVals[i][23] || data.fbc || '');
              const rowFbp = sanitizeSheetText_(allVals[i][24] || data.fbp || '');
              const rowPhone = sanitizeSheetPhone_(allVals[i][5] || data.phone || '');
              const rowEmail = sanitizeSheetText_(allVals[i][6] || data.email || '');
              const rowInterest = sanitizeSheetText_(allVals[i][7] || data.interest || '');
              const effEur = paidEurVal > 0 ? paidEurVal : (parseFloat(allVals[i][13] || 0) || 50);
              const tags = [];
              if (rowGclid) {
                const oct = ss.getSheetByName('Google_Ads_OCT_Export');
                if (oct) {
                  const convName = rEv.indexOf('wa_') === 0 ? 'WhatsApp Lead' : 'Reservation Form Submitted';
                  oct.appendRow([rowGclid, convName, convTime, effEur, 'EUR']);
                  tags.push('GADS');
                }
              }
              if (rowFbclid || rowFbc || rowEmail || rowPhone) {
                const metaOct = ss.getSheetByName('Meta_Offline_CAPI_Export') || ss.insertSheet('Meta_Offline_CAPI_Export');
                metaOct.appendRow([convTime, sanitizeSheetText_(rEv || targetEv), 'Purchase', effEur, 'EUR', rowFbclid, rowFbc, rowFbp, rowEmail, rowPhone, rowInterest, 'READY_FOR_CAPI']);
                tags.push('META');
              }
              if (tags.length > 0) {
                sh.getRange(updatedRow, 21).setValue('QUEUED(' + tags.join('+') + ') ' + convTime);
              }
            }
            break;
          }
        }
      }

      if (sh && updatedRow === 0 && newStatus === 'Paid') {
        const convTime = Utilities.formatDate(new Date(), 'Africa/Cairo', 'yyyy-MM-dd HH:mm:ss+02:00');
        const tags = [];
        const gId = sanitizeSheetText_(data.gclid || data.gbraid || data.wbraid || '');
        const fbId = sanitizeSheetText_(data.fbclid || '');
        const fbcV = sanitizeSheetText_(data.fbc || '');
        const fbpV = sanitizeSheetText_(data.fbp || '');
        const effEur = paidEurVal > 0 ? paidEurVal : 50;
        const safePaidPh = sanitizeSheetPhone_(data.phone);
        const safePaidEm = sanitizeSheetText_(data.email);
        const safePaidName = sanitizeSheetText_(data.name);
        const safePaidInt = sanitizeSheetText_(data.interest);
        if (gId) {
          const oct = ss.getSheetByName('Google_Ads_OCT_Export');
          if (oct) {
            oct.appendRow([gId, 'Reservation Form Submitted', convTime, effEur, 'EUR']);
            tags.push('GADS');
          }
        }
        if (fbId || fbcV || safePaidEm || safePaidPh) {
          const metaOct = ss.getSheetByName('Meta_Offline_CAPI_Export') || ss.insertSheet('Meta_Offline_CAPI_Export');
          metaOct.appendRow([convTime, sanitizeSheetText_(targetEv), 'Purchase', effEur, 'EUR', fbId, fbcV, fbpV, safePaidEm, safePaidPh, safePaidInt, 'READY_FOR_CAPI']);
          tags.push('META');
        }
        const paidConciergeCell = buildConciergeCell_(data);
        upsertLeadRowByEventId_(sh, targetEv, [
          data.queued_at || new Date().toISOString(),
          sanitizeSheetText_(targetEv),
          'Paid',
          effEur,
          safePaidName,
          safePaidPh,
          safePaidEm,
          safePaidInt,
          data.people || 1,
          sanitizeSheetText_(data.date),
          sanitizeSheetText_(data.hotel),
          '',
          sanitizeSheetText_(data.lang || 'en'),
          effEur,
          '[]',
          gId,
          fbId,
          sanitizeSheetText_(data.utm_source),
          '',
          sanitizeSheetText_(data.utm_campaign),
          tags.length > 0 ? ('QUEUED(' + tags.join('+') + ') ' + convTime) : '',
          sanitizeSheetText_(data.ttclid),
          sanitizeSheetText_(data.msclkid),
          fbcV,
          fbpV,
          chSource,
          firstCh,
          journey,
          'Pending',
          paidConciergeCell,
          '',
          '',
          '',
          sanitizeSheetText_(sellerTag),
          sanitizeSheetText_(formId),
          sanitizeSheetText_(ny2027Goal),
          sanitizeSheetText_(sellerBranch)
        ]);
      }
    } else {
      const sh = ss.getSheetByName('Leads');
      const safePh = sanitizeSheetPhone_(data.phone);
      const conciergeCell = buildConciergeCell_(data);
      leadWrite = upsertLeadRowByEventId_(sh, data.event_id, [
        data.received_at || new Date().toISOString(),
        sanitizeSheetText_(data.event_id),
        sanitizeSheetText_(data.status || 'New') || 'New',
        '',
        sanitizeSheetText_(data.name),
        safePh,
        sanitizeSheetText_(data.email),
        sanitizeSheetText_(data.interest),
        data.people || 1,
        sanitizeSheetText_(data.date),
        sanitizeSheetText_(data.hotel),
        sanitizeSheetText_(data.level),
        sanitizeSheetText_(data.lang || 'en'),
        data.estimated_total_eur || 0,
        JSON.stringify(data.cart || []),
        sanitizeSheetText_(data.gclid || data.gbraid || data.wbraid),
        sanitizeSheetText_(data.fbclid),
        sanitizeSheetText_(data.utm_source),
        sanitizeSheetText_(data.utm_medium),
        sanitizeSheetText_(data.utm_campaign),
        '',
        sanitizeSheetText_(data.ttclid),
        sanitizeSheetText_(data.msclkid),
        sanitizeSheetText_(data.fbc || data._fbc),
        sanitizeSheetText_(data.fbp || data._fbp),
        chSource,
        firstCh,
        journey,
        'Pending',
        conciergeCell,
        '',
        '',
        '',
        sanitizeSheetText_(sellerTag),
        sanitizeSheetText_(formId),
        sanitizeSheetText_(ny2027Goal),
        sanitizeSheetText_(sellerBranch)
      ]);
    }

    // Automatically log every server-captured gclid lead (WhatsApp Click or Reservation Form) to Google_Ads_OCT_Export
    // ONLY when newly inserted (so duplicate Event_ID webhook retries never double-export conversions)!
    const liveGclid = sanitizeSheetText_(data.gclid || '');
    if (liveGclid && (type === 'whatsapp_click' || type === 'lead' || type.indexOf('ny2027_') === 0) && (!leadWrite || leadWrite.inserted)) {
      const oct = ss.getSheetByName('Google_Ads_OCT_Export');
      if (oct) {
        const convName = type === 'whatsapp_click' ? 'WhatsApp Lead' : 'Reservation Form Submitted';
        const defEur = type === 'whatsapp_click' ? 45 : 120;
        const valEur = Number(data.estimated_total_eur || 0) > 0 ? Number(data.estimated_total_eur) : defEur;
        const convTime = Utilities.formatDate(new Date(), 'Africa/Cairo', 'yyyy-MM-dd HH:mm:ss+02:00');
        oct.appendRow([liveGclid, convName, convTime, valEur, 'EUR']);
      }
    }

    return ContentService.createTextOutput(JSON.stringify({
      ok: true,
      deduplicated: Boolean(leadWrite && !leadWrite.inserted),
      row: leadWrite ? leadWrite.row : 0
    })).setMimeType(ContentService.MimeType.JSON);
  } catch (err) {
    return ContentService.createTextOutput(JSON.stringify({ ok: false, error: String(err) }))
      .setMimeType(ContentService.MimeType.JSON);
  }
}

/**
 * Trigger automatically when staff change Leads!C (Status) to "Paid"
 * and fill Leads!D (Final_Paid_EUR): queues row in BOTH Google_Ads_OCT_Export (if gclid)
 * AND Meta_Offline_CAPI_Export (if fbclid / _fbc / email / phone)!
 */
function onEdit(e) {
  if (!e || !e.range) return;
  const sh = e.range.getSheet();
  if (sh.getName() !== 'Leads') return;
  const row = e.range.getRow();
  if (row < 2) return;

  const vals = sh.getRange(row, 1, 1, 28).getValues()[0];
  const eventId = sanitizeSheetText_(vals[1] || '');
  const status = String(vals[2] || '').trim();
  const paidEur = parseFloat(vals[3] || vals[13] || 0);
  const phone = sanitizeSheetPhone_(vals[5] || '');
  const email = sanitizeSheetText_(vals[6] || '');
  const interest = sanitizeSheetText_(vals[7] || '');
  const gclid = sanitizeSheetText_(vals[15] || '');
  const fbclid = sanitizeSheetText_(vals[16] || '');
  const exported = String(vals[20] || '').trim();
  const fbc = sanitizeSheetText_(vals[23] || '');
  const fbp = sanitizeSheetText_(vals[24] || '');

  if (status === 'Paid' && !exported) {
    const convTime = Utilities.formatDate(new Date(), 'Africa/Cairo', 'yyyy-MM-dd HH:mm:ss+02:00');
    const tags = [];
    if (gclid) {
      const oct = e.source.getSheetByName('Google_Ads_OCT_Export');
      if (oct) {
        const convName = String(vals[1] || '').trim().indexOf('wa_') === 0 ? 'WhatsApp Lead' : 'Reservation Form Submitted';
        oct.appendRow([gclid, convName, convTime, paidEur > 0 ? paidEur : 50, 'EUR']);
        tags.push('GADS');
      }
    }
    if (fbclid || fbc || email || phone) {
      const metaOct = e.source.getSheetByName('Meta_Offline_CAPI_Export') || e.source.insertSheet('Meta_Offline_CAPI_Export');
      metaOct.appendRow([convTime, eventId, 'Purchase', paidEur > 0 ? paidEur : 50, 'EUR', fbclid, fbc, fbp, email, phone, interest, 'READY_FOR_CAPI']);
      tags.push('META');
    }
    if (tags.length > 0) {
      sh.getRange(row, 21).setValue('QUEUED(' + tags.join('+') + ') ' + convTime);
    }
  }
}
