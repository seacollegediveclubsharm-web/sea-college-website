<?php
/**
 * Tracking (head). Prints NOTHING for integrations whose ID is empty in site_config.php.
 * - Google Consent Mode v2 defaults to "denied" until the visitor accepts.
 * - GTM (preferred) or direct gtag.js for GA4 / Google Ads.
 * - Meta / TikTok / LinkedIn are NOT printed here: assets/js/consent.js injects them
 *   only after the visitor clicks "Accept all".
 */
declare(strict_types=1);

$sc_consent = consent_state();
$sc_granted = $sc_consent === 'all';

$sc_ads_direct = (!GOOGLE_ADS_VIA_GTM && GOOGLE_ADS_ID !== '');
$sc_ga4_direct = (!GA4_VIA_GTM && GA4_ID !== '');

$sc_sayed_active = function_exists('sc_is_dual_stage')
    && sc_is_dual_stage()
    && !(defined('SC_HAS_CMS_WA_OVERRIDE') && SC_HAS_CMS_WA_OVERRIDE);

$sc_client = [
    'lang'        => LANG,
    'page'        => $page['id'] ?? '',
    'consent'     => $sc_consent,
    'consentCookie' => CONSENT_COOKIE,
    'consentDays' => CONSENT_COOKIE_DAYS,
    'ga4'         => GA4_ID,
    'ga4Direct'   => $sc_ga4_direct,
    'adsId'       => GOOGLE_ADS_ID,
    'adsDirect'   => $sc_ads_direct,
    'gtg'         => defined('GTG_ENABLED') && GTG_ENABLED,
    'adsLeadLabel'=> GOOGLE_ADS_LEAD_LABEL,
    'adsWhatsappLabel' => GOOGLE_ADS_WHATSAPP_LABEL,
    'adsCallLabel'=> GOOGLE_ADS_CALL_LABEL,
    'metaPixel'   => (ENABLE_META_PIXEL ? META_PIXEL_ID : ''),
    'tiktokPixel' => (ENABLE_TIKTOK_PIXEL ? TIKTOK_PIXEL_ID : ''),
    'uetId'       => (defined('ENABLE_MICROSOFT_UET') && ENABLE_MICROSOFT_UET ? MICROSOFT_UET_ID : ''),
    'linkedin'    => (ENABLE_LINKEDIN_TAG ? LINKEDIN_PARTNER_ID : ''),
    'whatsapp'    => preg_replace('/\D/', '', WHATSAPP_NUMBER),
    'laraWhatsapp'  => defined('LARA_WHATSAPP_NUMBER') ? LARA_WHATSAPP_NUMBER : preg_replace('/\D/', '', WHATSAPP_NUMBER),
    'sayedWhatsapp' => $sc_sayed_active ? (defined('SAYED_WHATSAPP_NUMBER') ? SAYED_WHATSAPP_NUMBER : '201114567886') : '',
    'dualStage'     => $sc_sayed_active,
    'reservationEmail' => BUSINESS['email'],
    'telegramUrl'   => defined('LARA_TELEGRAM_URL') ? LARA_TELEGRAM_URL : 'https://t.me/+201033991525',
    'currencyRates'   => CURRENCY_RATES,
    'currencySymbols' => CURRENCY_SYMBOLS,
    'seller'          => (string) (attribution()['seller'] ?? ''),
    'item' => $page['item_track'] ?? null,
    'i18n' => [
        'added' => t('added'), 'add' => t('add_to_booking'), 'empty' => t('cart_empty'),
        'remove' => t('remove'), 'onRequest' => t('price_on_request'),
        'waGreeting' => t('wa_greeting'), 'interest' => t('form_interest'),
        'people' => t('form_people'), 'date' => t('form_date'), 'hotel' => t('form_hotel'),
        'name' => t('form_name'), 'level' => t('form_level'),
        'minicartItems' => t('minicart_items'),
        'qbTotal' => t('qb_est_total'), 'qbPickupTag' => t('qb_pickup_tag'),
        'checkinWaHeader' => t('checkin_wa_header'), 'checkinCopied' => t('checkin_copied'),
        'adviseRecent' => t('advise_recent') !== 'advise_recent' ? t('advise_recent') : t('checkin_advise_recent'),
        'adviseCheck' => t('checkin_advise_check'),
        'adviseReview' => t('checkin_advise_review'),
        'medYesNote' => t('checkin_med_yes_note'), 'medAllNo' => t('checkin_med_all_no'),
        'ciDocReady' => t('ci_doc_ready'), 'ciDocRemove' => t('ci_doc_remove'),
        'ciPickupDetected' => t('ci_pickup_detected'),
        'ciConfirmedTitle' => t('ci_confirmed_title'), 'ciOpenSayedWa' => t('ci_open_sayed_wa'),
    ],
];
$sc_eea_set = ['AT'=>1,'BE'=>1,'BG'=>1,'HR'=>1,'CY'=>1,'CZ'=>1,'DK'=>1,'EE'=>1,'FI'=>1,'FR'=>1,'DE'=>1,'GR'=>1,'HU'=>1,'IS'=>1,'IE'=>1,'IT'=>1,'LV'=>1,'LI'=>1,'LT'=>1,'LU'=>1,'MT'=>1,'NL'=>1,'NO'=>1,'PL'=>1,'PT'=>1,'RO'=>1,'SK'=>1,'SI'=>1,'ES'=>1,'SE'=>1,'GB'=>1,'CH'=>1];
$sc_visitor_cc = '';
foreach (['HTTP_CF_IPCOUNTRY', 'HTTP_X_HCDN_COUNTRY', 'HTTP_X_COUNTRY_CODE', 'HTTP_X_GEO_COUNTRY', 'GEOIP_COUNTRY_CODE', 'REDIRECT_GEOIP_COUNTRY_CODE'] as $sc_ck) {
    $sc_cv = strtoupper(trim((string) ($_SERVER[$sc_ck] ?? '')));
    if (preg_match('/^[A-Z]{2}$/', $sc_cv) && !in_array($sc_cv, ['XX', 'T1', 'ZZ'], true)) {
        $sc_visitor_cc = $sc_cv;
        break;
    }
}
if ($sc_visitor_cc === '') {
    $sc_cand_ip = trim(explode(',', (string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['HTTP_X_REAL_IP'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? ''))[0]);
    $sc_ip_long = ($sc_cand_ip !== '') ? ip2long($sc_cand_ip) : false;
    $sc_bin_f = ROOT_DIR . '/data/ip2country_v4.bin';
    if ($sc_ip_long !== false && filter_var($sc_cand_ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) && is_file($sc_bin_f)) {
        $sc_t = (int) sprintf('%u', $sc_ip_long);
        if ($sc_fp = @fopen($sc_bin_f, 'rb')) {
            $sc_lo = 0;
            $sc_hi = intdiv((int) filesize($sc_bin_f), 10) - 1;
            while ($sc_lo <= $sc_hi) {
                $sc_mid = ($sc_lo + $sc_hi) >> 1;
                if (fseek($sc_fp, $sc_mid * 10) !== 0) { break; }
                $sc_rec = fread($sc_fp, 10);
                if ($sc_rec === false || strlen($sc_rec) < 10) { break; }
                $sc_u = unpack('Nstart/Nend/a2cc', $sc_rec);
                $sc_st = (int) sprintf('%u', $sc_u['start']);
                $sc_en = (int) sprintf('%u', $sc_u['end']);
                if ($sc_t < $sc_st) { $sc_hi = $sc_mid - 1; }
                elseif ($sc_t > $sc_en) { $sc_lo = $sc_mid + 1; }
                else { $sc_cc2 = strtoupper((string) $sc_u['cc']); if (preg_match('/^[A-Z]{2}$/', $sc_cc2) && $sc_cc2 !== 'ZZ') { $sc_visitor_cc = $sc_cc2; } break; }
            }
            fclose($sc_fp);
        }
    }
}
$sc_client['eea'] = ($sc_visitor_cc !== '') ? (isset($sc_eea_set[$sc_visitor_cc]) ? 1 : 0) : -1;
$sc_client['i18n']['adviseRecent'] = t('checkin_advise_recent');
$sc_gtg_on = defined('GTG_ENABLED') && GTG_ENABLED;
$sc_gtm_primary = $sc_gtg_on ? (GTG_GTM_PATH . '/?id=' . rawurlencode(GTM_ID)) : ('https://www.googletagmanager.com/gtm.js?id=' . rawurlencode(GTM_ID));
$sc_gtm_fallback = $sc_gtg_on ? ('https://www.googletagmanager.com/gtm.js?id=' . rawurlencode(GTM_ID)) : '';
$sc_gtag_id = $sc_ads_direct ? GOOGLE_ADS_ID : GA4_ID;
$sc_gtag_primary = $sc_gtg_on ? (($sc_ads_direct ? GTG_ADS_PATH : GTG_GA4_PATH) . '/') : ('https://www.googletagmanager.com/gtag/js?id=' . rawurlencode($sc_gtag_id));
$sc_gtag_fallback = $sc_gtg_on ? ('https://www.googletagmanager.com/gtag/js?id=' . rawurlencode($sc_gtag_id)) : '';
$sc_json = json_encode($sc_client, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
?>
<?php if (GSC_VERIFICATION !== ''): ?>
<meta name="google-site-verification" content="<?= e(GSC_VERIFICATION) ?>">
<?php endif; ?>
<?php if (defined('FB_DOMAIN_VERIFICATION') && FB_DOMAIN_VERIFICATION !== ''): ?>
<meta name="facebook-domain-verification" content="<?= e(FB_DOMAIN_VERIFICATION) ?>" />
<?php endif; ?>
<script>window.SC=<?= $sc_json ?>;window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}(function(w,d){if(/^#check-?in$/i.test(location.hash)&&w.SC.page!=='checkin'&&w.SC.page!=='thanks'){var lp=(w.SC.lang&&w.SC.lang!=='en')?('/'+w.SC.lang):'';location.replace(lp+'/check-in'+(location.search||''));return;}var m=d.cookie.match(/(?:^|;\s*)<?= e(CONSENT_COOKIE) ?>=(all|granted|essential|denied|reject|rejected|none|0|false)(?:;|$)/i),rc=m?m[1].toLowerCase():(w.SC.consent||'unset'),c=(rc==='all'||rc==='granted')?'all':(/^(essential|denied|reject|rejected|none|0|false)$/.test(rc)?'essential':'unset'),off=-(new Date().getTimezoneOffset()),isEea=w.SC.eea===1||(w.SC.eea===-1&&off>=0&&off<=60),mg=(c==='all'||(c==='unset'&&!isEea));w.SC.consent=c;w.SC.metaGranted=mg;d.documentElement.setAttribute('data-consent-state',c);if(c==='unset'&&mg){d.documentElement.setAttribute('data-consent-auto','1');}if(c==='all'){gtag('consent','default',{ad_storage:'granted',ad_user_data:'granted',ad_personalization:'granted',analytics_storage:'granted',functionality_storage:'granted',security_storage:'granted'});}else if(c==='essential'){gtag('consent','default',{ad_storage:'denied',ad_user_data:'denied',ad_personalization:'denied',analytics_storage:'denied',functionality_storage:'granted',security_storage:'granted'});gtag('set','ads_data_redaction',true);}else{gtag('consent','default',{ad_storage:'denied',ad_user_data:'denied',ad_personalization:'denied',analytics_storage:'denied',region:['AT','BE','BG','HR','CY','CZ','DK','EE','FI','FR','DE','GR','HU','IS','IE','IT','LV','LI','LT','LU','MT','NL','NO','PL','PT','RO','SK','SI','ES','SE','GB','CH'],wait_for_update:500});gtag('consent','default',{ad_storage:'granted',ad_user_data:'granted',ad_personalization:'granted',analytics_storage:'granted',functionality_storage:'granted',security_storage:'granted'});}gtag('set','url_passthrough',true);gtag('js',new Date());<?php if ($sc_ga4_direct): ?>gtag('config','<?= e(GA4_ID) ?>',{language:w.SC.lang});<?php endif; ?><?php if ($sc_ads_direct): ?>gtag('config','<?= e(GOOGLE_ADS_ID) ?>',{allow_enhanced_conversions:true});<?php endif; ?>w.dataLayer.push({event:'sc_init',page_type:w.SC.page,site_language:w.SC.lang,consent_state:c});<?php if (defined('ENABLE_MICROSOFT_UET') && ENABLE_MICROSOFT_UET && MICROSOFT_UET_ID !== ''): ?>w.uetq=w.uetq||[];w.uetq.push('consent','default',{ad_storage:mg?'granted':'denied'});<?php endif; ?><?php if (ENABLE_META_PIXEL && META_PIXEL_ID !== ''): ?>!function(f,n){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[]}(w);fbq('consent',mg?'grant':'revoke');fbq('init','<?= e(META_PIXEL_ID) ?>');fbq('track','PageView');<?php endif; ?>var s1=false,s2=false,s3=false;function inject(u,fb){var s=d.createElement('script');s.async=true;s.src=u;if(fb){s.onerror=function(){s.onerror=null;inject(fb);};}d.head.appendChild(s);}function idle(fn,ms){if(w.requestIdleCallback){w.requestIdleCallback(fn,{timeout:ms||1200});}else{setTimeout(fn,ms||200);}}function run1(){if(s1)return;s1=true;<?php if ($sc_ads_direct || $sc_ga4_direct): ?>inject('<?= e($sc_gtag_primary) ?>'<?php if ($sc_gtag_fallback !== ''): ?>,'<?= e($sc_gtag_fallback) ?>'<?php endif; ?>);<?php endif; ?>}function run2(){if(s2)return;s2=true;<?php if (GTM_ID !== ''): ?>w.dataLayer.push({'gtm.start':new Date().getTime(),event:'gtm.js'});inject('<?= e($sc_gtm_primary) ?>'<?php if ($sc_gtm_fallback !== ''): ?>,'<?= e($sc_gtm_fallback) ?>'<?php endif; ?>);<?php endif; ?>}function run3(){if(s3)return;s3=true;<?php if (ENABLE_META_PIXEL && META_PIXEL_ID !== ''): ?>if(w.SC&&(w.SC.consent==='all'||w.SC.metaGranted)&&!w._scFbLoaded){w._scFbLoaded=true;inject('https://connect.facebook.net/en_US/fbevents.js');}<?php endif; ?>if(w.SCConsent&&w.SC&&(w.SC.consent==='all'||w.SC.metaGranted)&&w.SCConsent.loadMarketing){w.SCConsent.loadMarketing();}}function loadTags(urg){if(urg){run1();run2();run3();return;}if(!s1){idle(run1,150);}if(!s2){setTimeout(function(){idle(run2,600);},350);}if(!s3){setTimeout(function(){idle(run3,900);},700);}}w.scLoadTags=function(){loadTags(true);};var evs=['pointerdown','touchstart','mousemove','keydown','scroll','wheel'];function trig(){w._scUserInteracted=true;evs.forEach(function(e){w.removeEventListener(e,trig,{passive:true});});loadTags(false);w.dispatchEvent(new Event('sc:interact'));}evs.forEach(function(e){w.addEventListener(e,trig,{once:true,passive:true});});var fast=w.SC.page==='thanks'||!!w.__TAG_ASSISTANT||/[?&](gclid|gbraid|wbraid|fbclid|ttclid|msclkid|seller=|rep=|utm_|gtm_debug|__gsa|verify_tag)/i.test(location.search)||(w.SC.page==='checkin'&&/[?&]ref=(?!(?:lead_|ci_|WEB-|TRIAL-))[a-z0-9._-]+/i.test(location.search))||/(?:^|;\s*)(?:sc_attr|sc_seller|_gcl_aw|_gcl_gb|_gcl_dc)=/.test(d.cookie)||/(tagassistant\.google\.com|ads\.google\.com|googletagmanager\.com)/i.test(d.referrer||'');if(fast){if(d.readyState==='complete'){setTimeout(function(){loadTags(true);},25);}else{w.addEventListener('load',function(){setTimeout(function(){loadTags(true);},25);},{once:true});}}})(window,document);</script>

