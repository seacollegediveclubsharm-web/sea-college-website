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

function doPost(e) {
  try {
    const data = JSON.parse((e && e.postData && e.postData.contents) || '{}');
    const ss = SpreadsheetApp.getActiveSpreadsheet();
    const type = String(data.type || 'lead').toLowerCase();
    const chSource = inferChannel(data);
    const firstCh = String(data.first_channel || chSource);
    const journey = String(data.journey_path || chSource);

    const sellerTag = String(data.sales_rep || data.seller_username || data.seller || '').trim();
    const formId = String(data.form_id || data.form || data.action || type).trim();
    const ny2027Goal = String(data.ny2027_goal || data.goal_id || '').trim();
    const sellerBranch = String(data.seller_branch || '').trim();

    if (type === 'newsletter') {
      const sh = ss.getSheetByName('Newsletter') || ss.insertSheet('Newsletter');
      sh.appendRow([
        data.subscribed_at || new Date().toISOString(),
        data.event_id || '',
        data.email || '',
        data.lang || 'en',
        data.utm_source || '',
        data.utm_campaign || '',
        data.consent_state || '',
        data.seller || '',
        data.source || ''
      ]);
    } else if (type === 'checkin') {
      const sh = ss.getSheetByName('Checkins') || ss.insertSheet('Checkins');
      sh.appendRow([
        data.submitted_at || new Date().toISOString(),
        data.lead_event_id || data.checkin_id || '',
        data.name || '',
        data.phone || '',
        data.arrival_date || '',
        data.hotel || '',
        data.room_number || '',
        data.divers_count || 1,
        data.cert_agency || '',
        data.cert_number || '',
        data.logged_dives || '',
        data.last_dive_date || '',
        data.height_cm || '',
        data.weight_kg || '',
        data.wetsuit_size || '',
        data.fin_size || '',
        data.bcd_size || '',
        data.nitrox_request || 'no',
        data.medical_flags || 'all_no',
        data.medical_waiver || 'yes',
        data.gear_notes || '',
        data.lang || 'en',
        data.gclid || data.gbraid || data.wbraid || '',
        data.fbclid || '',
        data.ttclid || '',
        data.msclkid || '',
        sellerTag,
        sellerBranch
      ]);
    } else if (type === 'whatsapp_click') {
      const waSheet = ss.getSheetByName('WhatsApp_Clicks');
      if (waSheet) {
        waSheet.appendRow([
          data.received_at || new Date().toISOString(),
          data.event_id || '',
          data.kind || 'whatsapp_click',
          data.placement || '',
          data.lang || 'en',
          data.interest || '',
          data.people || 1,
          data.date || '',
          data.hotel || '',
          data.estimated_total_eur || 0,
          data.gclid || data.gbraid || data.wbraid || '',
          data.fbclid || '',
          data.ttclid || '',
          data.msclkid || '',
          data.fbc || data._fbc || '',
          data.fbp || data._fbp || '',
          data.utm_source || '',
          data.utm_medium || '',
          data.utm_campaign || '',
          data.page_url || '',
          chSource,
          journey,
          sellerTag,
          sellerBranch
        ]);
      }
      // Preserves exact columns A..Y (1..25) and appends Channel_Source, First_Touch_Channel, Journey_Path in Z..AB (26..28)
      const sh = ss.getSheetByName('Leads');
      if (sh && (data.gclid || data.gbraid || data.wbraid || data.fbclid || data.fbc || data._fbc || data.ttclid || data.msclkid || !waSheet)) {
        sh.appendRow([
          data.received_at || new Date().toISOString(),
          data.event_id || '',
          'WhatsApp_Clicked',
          '',
          '(WhatsApp Click — ' + (data.placement || 'site') + ')',
          '',
          '',
          data.interest || '',
          data.people || 1,
          data.date || '',
          data.hotel || '',
          '',
          data.lang || 'en',
          data.estimated_total_eur || 0,
          JSON.stringify([{ item_id: data.item_id || '', page: data.page_url || '' }]),
          data.gclid || data.gbraid || data.wbraid || '',
          data.fbclid || '',
          data.utm_source || '',
          data.utm_medium || '',
          data.utm_campaign || '',
          '',
          data.ttclid || '',
          data.msclkid || '',
          data.fbc || data._fbc || '',
          data.fbp || data._fbp || '',
          chSource,
          firstCh,
          journey,
          sellerTag,
          formId,
          ny2027Goal,
          sellerBranch
        ]);
      }
    } else if (type === 'paid_update' || type === 'paid' || type === 'status_update') {
      const sh = ss.getSheetByName('Leads');
      let updatedRow = 0;
      const targetEv = String(data.event_id || '').trim();
      const targetPh = String(data.phone || '').replace(/\D+/g, '');
      const targetEm = String(data.email || '').trim().toLowerCase();
      const newStatus = String(data.status || (type === 'status_update' ? 'Confirmed' : 'Paid')).trim();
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
              const rowGclid = String(allVals[i][15] || data.gclid || data.gbraid || data.wbraid || '').trim();
              const rowFbclid = String(allVals[i][16] || data.fbclid || '').trim();
              const rowFbc = String(allVals[i][23] || data.fbc || '').trim();
              const rowFbp = String(allVals[i][24] || data.fbp || '').trim();
              const rowPhone = String(allVals[i][5] || data.phone || '').trim();
              const rowEmail = String(allVals[i][6] || data.email || '').trim();
              const rowInterest = String(allVals[i][7] || data.interest || '').trim();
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
                metaOct.appendRow([convTime, rEv || targetEv, 'Purchase', effEur, 'EUR', rowFbclid, rowFbc, rowFbp, rowEmail, rowPhone, rowInterest, 'READY_FOR_CAPI']);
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
        const gId = String(data.gclid || data.gbraid || data.wbraid || '').trim();
        const fbId = String(data.fbclid || '').trim();
        const fbcV = String(data.fbc || '').trim();
        const fbpV = String(data.fbp || '').trim();
        const effEur = paidEurVal > 0 ? paidEurVal : 50;
        if (gId) {
          const oct = ss.getSheetByName('Google_Ads_OCT_Export');
          if (oct) {
            oct.appendRow([gId, 'Reservation Form Submitted', convTime, effEur, 'EUR']);
            tags.push('GADS');
          }
        }
        if (fbId || fbcV || data.email || data.phone) {
          const metaOct = ss.getSheetByName('Meta_Offline_CAPI_Export') || ss.insertSheet('Meta_Offline_CAPI_Export');
          metaOct.appendRow([convTime, targetEv, 'Purchase', effEur, 'EUR', fbId, fbcV, fbpV, data.email || '', data.phone || '', data.interest || '', 'READY_FOR_CAPI']);
          tags.push('META');
        }
        sh.appendRow([
          data.queued_at || new Date().toISOString(),
          targetEv,
          'Paid',
          effEur,
          data.name || '',
          data.phone || '',
          data.email || '',
          data.interest || '',
          data.people || 1,
          data.date || '',
          data.hotel || '',
          '',
          data.lang || 'en',
          effEur,
          '[]',
          gId,
          fbId,
          data.utm_source || '',
          '',
          data.utm_campaign || '',
          tags.length > 0 ? ('QUEUED(' + tags.join('+') + ') ' + convTime) : '',
          data.ttclid || '',
          data.msclkid || '',
          fbcV,
          fbpV,
          chSource,
          firstCh,
          journey,
          sellerTag,
          formId,
          ny2027Goal,
          sellerBranch
        ]);
      }
    } else {
      const sh = ss.getSheetByName('Leads');
      sh.appendRow([
        data.received_at || new Date().toISOString(),
        data.event_id || '',
        'New',
        '',
        data.name || '',
        data.phone || '',
        data.email || '',
        data.interest || '',
        data.people || 1,
        data.date || '',
        data.hotel || '',
        data.level || '',
        data.lang || 'en',
        data.estimated_total_eur || 0,
        JSON.stringify(data.cart || []),
        data.gclid || data.gbraid || data.wbraid || '',
        data.fbclid || '',
        data.utm_source || '',
        data.utm_medium || '',
        data.utm_campaign || '',
        '',
        data.ttclid || '',
        data.msclkid || '',
        data.fbc || data._fbc || '',
        data.fbp || data._fbp || '',
        chSource,
        firstCh,
        journey,
        sellerTag,
        formId,
        ny2027Goal,
        sellerBranch
      ]);
    }

    // Automatically log every server-captured gclid lead (WhatsApp Click or Reservation Form) to Google_Ads_OCT_Export
    // so Google Ads Data Manager recovers 100% of conversions even when EU/UK mobile visitors skip the cookie banner!
    const liveGclid = String(data.gclid || '').trim();
    if (liveGclid && (type === 'whatsapp_click' || type === 'lead' || type.indexOf('ny2027_') === 0)) {
      const oct = ss.getSheetByName('Google_Ads_OCT_Export');
      if (oct) {
        const convName = type === 'whatsapp_click' ? 'WhatsApp Lead' : 'Reservation Form Submitted';
        const defEur = type === 'whatsapp_click' ? 45 : 120;
        const valEur = Number(data.estimated_total_eur || 0) > 0 ? Number(data.estimated_total_eur) : defEur;
        const convTime = Utilities.formatDate(new Date(), 'Africa/Cairo', 'yyyy-MM-dd HH:mm:ss+02:00');
        oct.appendRow([liveGclid, convName, convTime, valEur, 'EUR']);
      }
    }

    return ContentService.createTextOutput(JSON.stringify({ ok: true }))
      .setMimeType(ContentService.MimeType.JSON);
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
  const eventId = String(vals[1] || '').trim();
  const status = String(vals[2] || '').trim();
  const paidEur = parseFloat(vals[3] || vals[13] || 0);
  const phone = String(vals[5] || '').trim();
  const email = String(vals[6] || '').trim();
  const interest = String(vals[7] || '').trim();
  const gclid = String(vals[15] || '').trim();
  const fbclid = String(vals[16] || '').trim();
  const exported = String(vals[20] || '').trim();
  const fbc = String(vals[23] || '').trim();
  const fbp = String(vals[24] || '').trim();

  if (status === 'Paid' && !exported) {
    const convTime = Utilities.formatDate(new Date(), 'Africa/Cairo', 'yyyy-MM-dd HH:mm:ss+02:00');
    const tags = [];
    if (gclid) {
      const oct = e.source.getSheetByName('Google_Ads_OCT_Export');
      if (oct) {
        const convName = eventId.indexOf('wa_') === 0 ? 'WhatsApp Lead' : 'Reservation Form Submitted';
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
