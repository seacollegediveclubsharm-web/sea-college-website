<?php
/**
 * Sea College Dive Club — Central site configuration.
 *
 * Every tracking ID, social URL, webhook and contact detail lives here ONLY.
 * Empty string = integration disabled (no script is printed).
 * Secrets (tokens, SMTP passwords) should be supplied as environment variables
 * on Hostinger (hPanel → Advanced → PHP Configuration / .htaccess SetEnv) rather
 * than committed to Git. Each constant reads env first, then the fallback.
 */
declare(strict_types=1);

if (!defined('ROOT_DIR')) {
    define('ROOT_DIR', dirname(__DIR__));
}
require_once ROOT_DIR . '/includes/cms_bridge.php';

/* Optional, git-ignored: config/secrets.php returning ['META_CAPI_TOKEN' => '...', ...].
 * Respects SC_SECRETS_FILE in CLI / cli-server and invalidates Zend OPcache via sc_cms_load_secrets(). */
$GLOBALS['SC_SECRETS'] = sc_cms_load_secrets();

if (!function_exists('sc_env')) {
    function sc_env(string $key, string $default = ''): string
    {
        if ((PHP_SAPI === 'cli' || PHP_SAPI === 'cli-server') && in_array($key, ['SITE_URL', 'SITE_ENV'], true)) {
            $cliEnv = getenv($key);
            if (is_string($cliEnv) && trim($cliEnv) !== '') {
                return trim($cliEnv);
            }
        }
        $v = $GLOBALS['SC_SECRETS'][$key] ?? null;
        if (is_bool($v)) {
            $v = $v ? '1' : '0';
        } elseif (!is_scalar($v)) {
            $v = null;
        }
        if ($v === null || $v === '') {
            $v = getenv($key);
        }
        if ($v === false || $v === null || $v === '') {
            $cand = $_SERVER[$key] ?? $_ENV[$key] ?? null;
            if (is_bool($cand)) {
                $v = $cand ? '1' : '0';
            } elseif (is_scalar($cand)) {
                $v = $cand;
            } else {
                $v = $default;
            }
        }
        return is_scalar($v) ? trim((string) $v) : $default;
    }
}

if (!function_exists('sc_secret')) {
    function sc_secret(string $key, string $default = ''): string
    {
        return sc_env($key, $default);
    }
}

/* ---------------------------------------------------------------
 * CMS Settings & Reviews Override Closures (`storage/cms/settings.json` & `reviews.json`)
 * ------------------------------------------------------------- */
$sc_cms_cfg = sc_cms_settings();
$sc_cms_rev = sc_cms_reviews_config();
$sc_cfg_nonempty = static function (string $key, string $fallback) use ($sc_cms_cfg): string {
    if (isset($sc_cms_cfg[$key]) && is_scalar($sc_cms_cfg[$key]) && !is_bool($sc_cms_cfg[$key])) {
        $v = trim((string) $sc_cms_cfg[$key]);
        if ($v !== '') {
            return $v;
        }
    }
    return $fallback;
};
$sc_cfg_opt = static function (string $key, string $fallback) use ($sc_cms_cfg): string {
    if (array_key_exists($key, $sc_cms_cfg) && is_scalar($sc_cms_cfg[$key]) && !is_bool($sc_cms_cfg[$key])) {
        return trim((string) $sc_cms_cfg[$key]);
    }
    return $fallback;
};
$sc_cfg_bool = static function (string $key, bool $fallback) use ($sc_cms_cfg): bool {
    if (!array_key_exists($key, $sc_cms_cfg)) {
        return $fallback;
    }
    $v = $sc_cms_cfg[$key];
    if (is_bool($v)) {
        return $v;
    }
    if (is_int($v) || is_float($v)) {
        return (bool) $v;
    }
    if (!is_string($v)) {
        return $fallback;
    }
    $s = strtolower(trim($v));
    if (in_array($s, ['1', 'true', 'yes', 'on'], true)) {
        return true;
    }
    if (in_array($s, ['0', 'false', 'no', 'off', ''], true)) {
        return false;
    }
    return $fallback;
};

/* ---------------------------------------------------------------
 * Site basics
 * ------------------------------------------------------------- */
define('SITE_NAME', $sc_cfg_nonempty('SITE_NAME', 'Sea College Dive Club'));
$sc_raw_host = $_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? '';
$sc_req_host = is_string($sc_raw_host) ? strtolower((string) preg_replace('/:\d+$/', '', $sc_raw_host)) : '';
$sc_is_staging_host = ($sc_req_host !== '') && (str_contains($sc_req_host, 'hostingersite.com') || in_array($sc_req_host, ['localhost', '127.0.0.1'], true));
define('SITE_ENV', sc_env('SITE_ENV', $sc_is_staging_host ? 'staging' : 'production')); // production | staging
define('SITE_URL', rtrim(sc_env('SITE_URL', 'https://seacollegediveclub.com'), '/'));
if (!defined('SITE_NOINDEX')) {
    define('SITE_NOINDEX', SITE_ENV !== 'production'); // keep staging out of Google, index production automatically
}
define('DEFAULT_LANG', 'en');
define('SUPPORTED_LANGS', [
    'en' => 'English',
    'ru' => 'Русский',
    'it' => 'Italiano',
    'pl' => 'Polski',
    'de' => 'Deutsch',
    'fr' => 'Français',
    'ar' => 'العربية',
    'zh' => '中文',
]);
define('RTL_LANGS', ['ar']);
define('PRIMARY_CURRENCY', 'EUR');
// Indicative conversion rates for the currency switcher (display only; checkout locked in EUR).
$sc_currency_rates = ['EUR' => 1.0, 'USD' => 1.08, 'GBP' => 0.85, 'PLN' => 4.30, 'AED' => 3.97, 'SAR' => 4.05, 'CNY' => 7.85, 'EGP' => 52.0];
if (isset($sc_cms_cfg['CURRENCY_RATES']) && is_array($sc_cms_cfg['CURRENCY_RATES'])) {
    foreach ($sc_cms_cfg['CURRENCY_RATES'] as $curCode => $curRate) {
        $cc = strtoupper(trim((string) $curCode));
        if ($cc !== 'EUR' && isset($sc_currency_rates[$cc]) && is_numeric($curRate) && (float) $curRate > 0) {
            $sc_currency_rates[$cc] = round((float) $curRate, 4);
        }
    }
    $sc_currency_rates['EUR'] = 1.0;
}
define('CURRENCY_RATES', $sc_currency_rates);
define('CURRENCY_SYMBOLS', ['EUR' => '€', 'USD' => '$', 'GBP' => '£', 'PLN' => 'zł', 'AED' => 'د.إ', 'SAR' => 'ر.س', 'CNY' => '¥', 'EGP' => 'E£']);
define('PRICE_VALIDITY_NOTE', 'Prices in EUR per person unless stated. Final price confirmed at booking.');

/* ---------------------------------------------------------------
 * Customer Care Contacts & Stage Mode (Lara Only active; Stage 1 dual optional)
 * Stage 2 (`lara_only`, default): Lara (+201033991525) is sole public phone/WhatsApp/Telegram;
 *   `LARA_RESERVATION_EMAIL` currently kept on `info@seacollegediveclub.com` until `reservation@` mailbox is activated.
 * Stage 1 (`dual`): Set LARA_STAGE_MODE='dual' to re-enable Eng. Sayed (+201114567886) coexistence.
 * ------------------------------------------------------------- */
$sc_cli_stage = (PHP_SAPI === 'cli' || PHP_SAPI === 'cli-server') ? getenv('LARA_STAGE_MODE') : false;
$sc_stage_raw = (is_string($sc_cli_stage) && trim($sc_cli_stage) !== '')
    ? strtolower(trim($sc_cli_stage))
    : strtolower($sc_cfg_nonempty('LARA_STAGE_MODE', sc_env('LARA_STAGE_MODE', 'lara_only')));
define('LARA_STAGE_MODE', in_array($sc_stage_raw, ['dual', 'lara_only'], true) ? $sc_stage_raw : 'lara_only');
define('LARA_PHONE', sc_env('LARA_PHONE', '+201033991525'));
define('LARA_PHONE_DISPLAY', sc_env('LARA_PHONE_DISPLAY', '+20 10 3399 1525'));
$sc_lara_wa_digits = preg_replace('/\D+/', '', sc_env('LARA_WHATSAPP_NUMBER', '201033991525'));
define('LARA_WHATSAPP_NUMBER', ($sc_lara_wa_digits !== null && $sc_lara_wa_digits !== '') ? $sc_lara_wa_digits : '201033991525');
define('LARA_RESERVATION_EMAIL', sc_env('LARA_RESERVATION_EMAIL', 'info@seacollegediveclub.com'));
define('LARA_TELEGRAM_URL', sc_env('LARA_TELEGRAM_URL', 'https://t.me/+201033991525'));

define('SAYED_PHONE', sc_env('SAYED_PHONE', '+201114567886'));
define('SAYED_PHONE_DISPLAY', sc_env('SAYED_PHONE_DISPLAY', '+20 11 1456 7886'));
$sc_sayed_wa_digits = preg_replace('/\D+/', '', sc_env('SAYED_WHATSAPP_NUMBER', '201114567886'));
define('SAYED_WHATSAPP_NUMBER', ($sc_sayed_wa_digits !== null && $sc_sayed_wa_digits !== '') ? $sc_sayed_wa_digits : '201114567886');
define('SAYED_OFFICIAL_EMAIL', sc_env('SAYED_OFFICIAL_EMAIL', 'info@seacollegediveclub.com'));

/* ---------------------------------------------------------------
 * Business / NAP (Name-Address-Phone) — keep identical to Google Business Profile
 * ------------------------------------------------------------- */
$sc_business_defaults = [
    'legal_name'    => 'Sea College Dive Club',
    'street'        => 'Cyrene Sharm Hotel / Ivy Cyrene Island Aqua Park Resort, Al Montazah',
    'postal_code'   => '46619',
    'city'          => 'Sharm El Sheikh',
    'region'        => 'South Sinai',
    'country'       => 'EG',
    'lat'           => 27.9805263, // Verified GBP pin latitude
    'lng'           => 34.4239091, // Verified GBP pin longitude
    'phone'         => LARA_PHONE,
    'phone_display' => LARA_PHONE_DISPLAY,
    'phone_alt'     => (LARA_STAGE_MODE === 'dual' ? [SAYED_PHONE] : []),
    'email'         => LARA_RESERVATION_EMAIL,
    'email_alt'     => (LARA_STAGE_MODE === 'dual' && strtolower(SAYED_OFFICIAL_EMAIL) !== strtolower(LARA_RESERVATION_EMAIL) ? SAYED_OFFICIAL_EMAIL : ''),
    'hours'         => 'Mo-Su 08:00-18:00',
    'hours_display' => 'Mon–Sun · 08:00–18:00',
    'rating'        => 4.9,
    'review_count'  => 3270,
    'padi_level'    => 'PADI 5 Star Dive Resort',
    'founded'       => '2019',
    'price_range'   => '€€',
];
if (isset($sc_cms_cfg['BUSINESS']) && is_array($sc_cms_cfg['BUSINESS'])) {
    foreach (['legal_name', 'street', 'postal_code', 'city', 'region', 'country', 'phone', 'phone_display', 'email', 'hours', 'hours_display', 'padi_level', 'founded', 'price_range'] as $bk) {
        if (isset($sc_cms_cfg['BUSINESS'][$bk]) && is_scalar($sc_cms_cfg['BUSINESS'][$bk]) && !is_bool($sc_cms_cfg['BUSINESS'][$bk])) {
            $bv = trim((string) $sc_cms_cfg['BUSINESS'][$bk]);
            if ($bv !== '') {
                $sc_business_defaults[$bk] = $bv;
            }
        }
    }
    if (isset($sc_cms_cfg['BUSINESS']['lat']) && is_numeric($sc_cms_cfg['BUSINESS']['lat'])) {
        $sc_business_defaults['lat'] = (float) $sc_cms_cfg['BUSINESS']['lat'];
    }
    if (isset($sc_cms_cfg['BUSINESS']['lng']) && is_numeric($sc_cms_cfg['BUSINESS']['lng'])) {
        $sc_business_defaults['lng'] = (float) $sc_cms_cfg['BUSINESS']['lng'];
    }
    if (isset($sc_cms_cfg['BUSINESS']['phone_alt']) && is_array($sc_cms_cfg['BUSINESS']['phone_alt'])) {
        $sc_business_defaults['phone_alt'] = sc_cms_str_list($sc_cms_cfg['BUSINESS']['phone_alt']);
    }
}
$sc_cfg_rev_candidate = $sc_cms_rev['review_count']
    ?? (isset($sc_cms_cfg['BUSINESS']['review_count']) && is_numeric($sc_cms_cfg['BUSINESS']['review_count']) ? (int) $sc_cms_cfg['BUSINESS']['review_count'] : 3270);
$sc_business_defaults['review_count'] = max(3270, is_numeric($sc_cfg_rev_candidate) ? (int) $sc_cfg_rev_candidate : 3270);
$sc_business_defaults['rating'] = (float) (
    $sc_cms_rev['rating']
    ?? (isset($sc_cms_cfg['BUSINESS']['rating']) && is_numeric($sc_cms_cfg['BUSINESS']['rating']) ? round((float) $sc_cms_cfg['BUSINESS']['rating'], 1) : 4.9)
);
define('BUSINESS', $sc_business_defaults);

define('MAPS_URL', $sc_cfg_nonempty('MAPS_URL', 'https://maps.app.goo.gl/JweBzniP2hS1VpgK7'));
define('MAPS_EMBED_QUERY', $sc_cfg_nonempty('MAPS_EMBED_QUERY', 'Sea College Dive Club, Sharm El Sheikh'));
define('GOOGLE_PLACE_ID', $sc_cfg_nonempty('GOOGLE_PLACE_ID', (string) ($sc_cms_rev['place_id'] ?? sc_env('GOOGLE_PLACE_ID', 'ChIJ75cBQp5LUxQRMjrNYQx93g0')))); // GBP Place ID (0x14534b9e420197ef:0x0dde7d0c61cd3a32)
define('GBP_LOCATION_ID', sc_env('GBP_LOCATION_ID', '15687555981863554557'));       // Verified Google Business Profile Location ID
define('GBP_FID', sc_env('GBP_FID', '999373659456748082'));
define('GBP_ACCOUNT_ID', sc_secret('GBP_ACCOUNT_ID', ''));                          // Auto-discovered via GBP v4 accounts.list if empty
define('GBP_CLIENT_ID', sc_secret('GBP_CLIENT_ID', ''));                            // OAuth 2.0 Client ID (scope: business.manage)
define('GBP_CLIENT_SECRET', sc_secret('GBP_CLIENT_SECRET', ''));
define('GBP_REFRESH_TOKEN', sc_secret('GBP_REFRESH_TOKEN', ''));
define('GOOGLE_PLACES_API_KEY', sc_env('GOOGLE_PLACES_API_KEY', '')); // optional Places API key; zero-key GBP live sync runs automatically
define('GOOGLE_REVIEWS_CACHE_TTL', 21600); // 6 hours server-side cache (storage/google_reviews_cache.json)
define('GOOGLE_REVIEWS_URL', 'https://www.google.com/maps/place/sea+college+dive+club/@27.9805263,34.4239091,17z/data=!4m8!3m7!1s0x14534b9e420197ef:0xdde7d0c61cd3a32!8m2!3d27.9805263!4d34.4239091!9m1!1b1!16s%2Fg%2F11kjd4n05q');
define('GOOGLE_WRITE_REVIEW_URL', 'https://search.google.com/local/writereview?placeid=' . GOOGLE_PLACE_ID);
define('PADI_PROFILE_URL', 'https://www.padi.com/dive-center/egypt/sea-college-dive-club/');
define('CDWS_PROFILE_URL', 'https://www.diveoneclub.com/Listing/sea-college-dive-club/');

/* ---------------------------------------------------------------
 * Tripadvisor Official Listing & Review Sync (Location ID 26104236)
 * ------------------------------------------------------------- */
define('TRIPADVISOR_LOCATION_ID', sc_env('TRIPADVISOR_LOCATION_ID', '26104236'));
define('TRIPADVISOR_UNIQ_ID', sc_env('TRIPADVISOR_UNIQ_ID', '409'));
define('TRIPADVISOR_UNIQ_ID_AR', sc_env('TRIPADVISOR_UNIQ_ID_AR', '969'));
define('TRIPADVISOR_URL', 'https://www.tripadvisor.com/Attraction_Review-g297555-d26104236-Reviews-Sea_college_dive_club-Sharm_El_Sheikh_South_Sinai_Red_Sea_and_Sinai.html');
define('TRIPADVISOR_WRITE_REVIEW_URL', 'https://www.tripadvisor.com/UserReview-g297555-d26104236-Sea_college_dive_club-Sharm_El_Sheikh_South_Sinai_Red_Sea_and_Sinai.html');
define('TRIPADVISOR_OWNER_URL', 'https://www.tripadvisor.com/ManageListing-g297555-d26104236');
define('TRIPADVISOR_URL_AR', 'https://www.tripadvisor.com.eg/Attraction_Review-g297555-d26104236-Reviews-Sea_college_dive_club-Sharm_El_Sheikh_South_Sinai_Red_Sea_and_Sinai.html');
define('TRIPADVISOR_WRITE_REVIEW_URL_AR', 'https://www.tripadvisor.com.eg/UserReview-g297555-d26104236-Sea_college_dive_club-Sharm_El_Sheikh_South_Sinai_Red_Sea_and_Sinai.html');
define('TRIPADVISOR_API_KEY', sc_env('TRIPADVISOR_API_KEY', '')); // optional Content/Terra API key in config/secrets.php
define('TRIPADVISOR_CACHE_TTL', 21600); // 6 hours server-side cache

/* ---------------------------------------------------------------
 * Social profiles (empty = hidden)
 * ------------------------------------------------------------- */
$sc_social_defaults = [
    'youtube'     => sc_env('SOCIAL_YOUTUBE', 'https://www.youtube.com/@seacollege.diveclub'),
    'instagram'   => 'https://www.instagram.com/seacollege.diveclub/',
    'facebook'    => 'https://www.facebook.com/seacollegediveclub',
    'tiktok'      => sc_env('SOCIAL_TIKTOK', 'https://www.tiktok.com/@seacollegediveclub'),
    'telegram'    => sc_env('SOCIAL_TELEGRAM', LARA_TELEGRAM_URL),
    'tripadvisor' => sc_env('SOCIAL_TRIPADVISOR', TRIPADVISOR_URL),
];
if (isset($sc_cms_cfg['SOCIAL']) && is_array($sc_cms_cfg['SOCIAL'])) {
    foreach ($sc_social_defaults as $sKey => $sDef) {
        if (array_key_exists($sKey, $sc_cms_cfg['SOCIAL']) && is_scalar($sc_cms_cfg['SOCIAL'][$sKey]) && !is_bool($sc_cms_cfg['SOCIAL'][$sKey])) {
            $sc_social_defaults[$sKey] = trim((string) $sc_cms_cfg['SOCIAL'][$sKey]);
        }
    }
}
define('SOCIAL', $sc_social_defaults);

/* ---------------------------------------------------------------
 * WhatsApp click-to-chat (Online Website, Online Ads & Lara Concierge = +20 10 33991525;
 * On-ground Dive Center / Offline Operations = +20 111 456 7886 kept active in parallel)
 * ------------------------------------------------------------- */
$sc_cms_wa_raw = (isset($sc_cms_cfg['WHATSAPP_NUMBER']) && is_scalar($sc_cms_cfg['WHATSAPP_NUMBER']) && !is_bool($sc_cms_cfg['WHATSAPP_NUMBER']))
    ? trim((string) $sc_cms_cfg['WHATSAPP_NUMBER'])
    : '';
$sc_cms_wa_digits = $sc_cms_wa_raw !== '' ? (preg_replace('/\D+/', '', $sc_cms_wa_raw) ?? '') : '';
define('SC_HAS_CMS_WA_OVERRIDE', $sc_cms_wa_digits !== '' && $sc_cms_wa_digits !== LARA_WHATSAPP_NUMBER);
$sc_wa_digits = preg_replace('/\D+/', '', $sc_cfg_nonempty('WHATSAPP_NUMBER', LARA_WHATSAPP_NUMBER));
define('WHATSAPP_NUMBER', ($sc_wa_digits !== null && $sc_wa_digits !== '') ? $sc_wa_digits : LARA_WHATSAPP_NUMBER); // digits only, intl format (+201033991525)
define('WHATSAPP_DISPLAY', WHATSAPP_NUMBER === '201033991525' ? '+20 10 3399 1525' : ('+' . WHATSAPP_NUMBER));
define('WHATSAPP_OPERATIONS_NUMBER', sc_env('WHATSAPP_OPERATIONS_NUMBER', '201114567886')); // Optional backend operations WhatsApp (+20 11 1456 7886)

/* ---------------------------------------------------------------
 * Eng. Sayed Direct WhatsApp Confirmation Routing (dual mode only)
 * ------------------------------------------------------------- */
$sc_sayed_wa_digits = preg_replace('/\D+/', '', $sc_cfg_nonempty('ENG_SAYED_WHATSAPP_NUMBER', sc_env('ENG_SAYED_WHATSAPP_NUMBER', '201114567886')));
define('ENG_SAYED_WHATSAPP_NUMBER', ($sc_sayed_wa_digits !== null && $sc_sayed_wa_digits !== '') ? $sc_sayed_wa_digits : '201114567886');
define('ENG_SAYED_WHATSAPP_DISPLAY', $sc_cfg_nonempty('ENG_SAYED_WHATSAPP_DISPLAY', sc_env('ENG_SAYED_WHATSAPP_DISPLAY', '+20 11 1456 7886')));
define('ENG_SAYED_WA_NOTIFY_ENABLED', $sc_cfg_bool('ENG_SAYED_WA_NOTIFY_ENABLED', sc_env('ENG_SAYED_WA_NOTIFY_ENABLED', '1') === '1'));
define('ENG_SAYED_WA_WEBHOOK_URL', $sc_cfg_opt('ENG_SAYED_WA_WEBHOOK_URL', sc_secret('ENG_SAYED_WA_WEBHOOK_URL', '')));
define('ENG_SAYED_WA_CLOUD_ENABLED', $sc_cfg_bool('ENG_SAYED_WA_CLOUD_ENABLED', sc_env('ENG_SAYED_WA_CLOUD_ENABLED', '0') === '1'));
define('ENG_SAYED_WA_CLOUD_TEMPLATE', $sc_cfg_opt('ENG_SAYED_WA_CLOUD_TEMPLATE', sc_env('ENG_SAYED_WA_CLOUD_TEMPLATE', '')));

/* ---------------------------------------------------------------
 * Google ecosystem
 * ------------------------------------------------------------- */
define('GTM_ID', $sc_cfg_opt('GTM_ID', sc_env('GTM_ID', 'GTM-PBVQ56XC')));           // Google Tag / GTM container ID
define('GA4_ID', $sc_cfg_opt('GA4_ID', sc_env('GA4_ID', 'G-99528RZN9Z')));           // GA4 Web Stream Measurement ID
define('GA4_VIA_GTM', $sc_cfg_bool('GA4_VIA_GTM', sc_env('GA4_VIA_GTM', '') === '1'));     // set '1' only if firing GA4 inside GTM
define('GOOGLE_ADS_ID', $sc_cfg_opt('GOOGLE_ADS_ID', sc_env('GOOGLE_ADS_ID', 'AW-16728866067'))); // Google Ads account 365-126-5545
define('GOOGLE_ADS_LEAD_LABEL', $sc_cfg_opt('GOOGLE_ADS_LEAD_LABEL', sc_env('GOOGLE_ADS_LEAD_LABEL', 'LCPWCKD0vOIcEJP6-Kg-'))); // Reservation Form Submitted
define('GOOGLE_ADS_WHATSAPP_LABEL', $sc_cfg_opt('GOOGLE_ADS_WHATSAPP_LABEL', sc_env('GOOGLE_ADS_WHATSAPP_LABEL', 'rh4WCOXW4d8cEJP6-Kg-'))); // WhatsApp Lead
define('GOOGLE_ADS_CALL_LABEL', $sc_cfg_opt('GOOGLE_ADS_CALL_LABEL', sc_env('GOOGLE_ADS_CALL_LABEL', '8hA2CLrgqd4cEJP6-Kg-'))); // Click to call
define('GOOGLE_ADS_VIA_GTM', $sc_cfg_bool('GOOGLE_ADS_VIA_GTM', sc_env('GOOGLE_ADS_VIA_GTM', '') === '1')); // set '1' only if firing Ads conversions inside GTM
define('GSC_VERIFICATION', $sc_cfg_opt('GSC_VERIFICATION', sc_env('GSC_VERIFICATION', 'MUaOhb7KY5wwxWBDLVgRYIGRxrsU_cW2o36ihx1Kv1k'))); // Search Console meta token
define('GTG_ENABLED', $sc_cfg_bool('GTG_ENABLED', sc_env('GTG_ENABLED', '1') === '1'));    // Google Tag Gateway (First-Party Mode via *.fps.goog)
define('GTG_GTM_PATH', '/s-tm');                              // First-party path for GTM-PBVQ56XC
define('GTG_ADS_PATH', '/s-aw');                              // First-party path for unified Google Tag (AW-16728866067 + G-99528RZN9Z)
define('GTG_GA4_PATH', '/s-ga');                              // First-party path for standalone GA4 (G-99528RZN9Z)

/* ---------------------------------------------------------------
 * Paid social pixels
 * ------------------------------------------------------------- */
define('META_PIXEL_ID', $sc_cfg_opt('META_PIXEL_ID', sc_env('META_PIXEL_ID', '2980406819004765')));
define('FB_DOMAIN_VERIFICATION', $sc_cfg_opt('FB_DOMAIN_VERIFICATION', sc_env('FB_DOMAIN_VERIFICATION', 'hgespqg872v6rcmkb8zglk4jx9y61v'))); // Meta Business Suite domain verification meta tag
define('META_BUSINESS_ID', $sc_cfg_opt('META_BUSINESS_ID', sc_env('META_BUSINESS_ID', '660290192579947')));   // Meta Business Portfolio: seacollegediveclub
define('META_AD_ACCOUNT_ID', $sc_cfg_opt('META_AD_ACCOUNT_ID', sc_env('META_AD_ACCOUNT_ID', 'act_1810425550247894'))); // Meta Ad Account: Sea College Ad acc (EGP)
define('META_PAGE_ID', $sc_cfg_opt('META_PAGE_ID', sc_env('META_PAGE_ID', '114089131683616')));           // Facebook Page: sea college dive club
define('META_CATALOG_ID', $sc_cfg_opt('META_CATALOG_ID', sc_env('META_CATALOG_ID', '555610010235756')));     // Meta Catalog: SEA COLLEGE TRIPS
define('META_APP_ID', $sc_cfg_opt('META_APP_ID', sc_env('META_APP_ID', '1547970967215250')));               // Meta App: Sea College Marketing
define('META_CAPI_TOKEN', sc_env('META_CAPI_TOKEN', ''));     // secret: env/secrets.php only (System User token)
define('META_PAGE_ACCESS_TOKEN', sc_env('META_PAGE_ACCESS_TOKEN', '')); // Optional separate Page/Moderation token
define('META_ACCESS_TOKEN', sc_env('META_ACCESS_TOKEN', META_CAPI_TOKEN !== '' ? META_CAPI_TOKEN : META_PAGE_ACCESS_TOKEN)); // System User or Page token for Meta Graph API
define('META_CAPI_TEST_CODE', $sc_cfg_opt('META_CAPI_TEST_CODE', sc_env('META_CAPI_TEST_CODE', '')));
define('META_IG_ID', $sc_cfg_opt('META_IG_ID', sc_env('META_IG_ID', '17841459801345654')));             // Instagram Business Account: @seacollege.diveclub
$sc_waba_id_cand = $sc_cfg_opt('META_WABA_ID', sc_env('META_WABA_ID', '1838209064064576'));
if ($sc_waba_id_cand === '1466166818696930' && sc_env('META_WABA_ID', '') === '') {
    $sc_waba_id_cand = '1838209064064576';
}
define('META_WABA_ID', $sc_waba_id_cand); // Active Owned WABA: Lara Online & Ads (+20 10 33991525)
define('META_LARA_MESSAGING_ACCOUNT_ID', $sc_cfg_opt('META_LARA_MESSAGING_ACCOUNT_ID', sc_env('META_LARA_MESSAGING_ACCOUNT_ID', '1838209064064576'))); // Lara Online & Ads WhatsApp Business Account (+20 10 33991525)
$sc_waba_phone_cand = $sc_cfg_opt('META_WABA_PHONE_ID', sc_env('META_WABA_PHONE_ID', '1596950653490892'));
if ($sc_waba_phone_cand === '1394410417097578' && sc_env('META_WABA_PHONE_ID', '') === '') {
    $sc_waba_phone_cand = '1596950653490892';
}
define('META_WABA_PHONE_ID', $sc_waba_phone_cand); // Active Owned WABA Cloud Phone ID (+20 10 33991525)
define('META_WEBHOOK_VERIFY_TOKEN', sc_env('META_WEBHOOK_VERIFY_TOKEN', sc_env('LARA_WEBHOOK_VERIFY_TOKEN', 'sc_lara_inbox_2026')));
define('LARA_WEBHOOK_VERIFY_TOKEN', META_WEBHOOK_VERIFY_TOKEN);
define('META_APP_SECRET', sc_secret('META_APP_SECRET', ''));
define('META_GRAPH_VERSION', 'v21.0');
define('LARA_WHATSAPP_AUTOREPLY', $sc_cfg_bool('LARA_WHATSAPP_AUTOREPLY', sc_env('LARA_WHATSAPP_AUTOREPLY', '1') === '1')); // ON: Lara Official WhatsApp Business Cloud API (+20 10 3399 1525) — all client chats + ads
define('LARA_WHATSAPP_AD_AUTOREPLY', $sc_cfg_bool('LARA_WHATSAPP_AD_AUTOREPLY', sc_env('LARA_WHATSAPP_AD_AUTOREPLY', '1') !== '0')); // ON by default: instant <3s reply to Click-to-WhatsApp Meta Ad leads (`referral.source_type=ad`)
define('LARA_COMMENTS_AUTOREPLY', $sc_cfg_bool('LARA_COMMENTS_AUTOREPLY', sc_env('LARA_COMMENTS_AUTOREPLY', '1') !== '0')); // ON by default: instant public reply + Private DM on Facebook & Instagram post/ad comments
define('GEMINI_API_KEY', sc_secret('GEMINI_API_KEY', '')); // Optional Gemini 2.5 Flash key for natural contextual multi-turn concierge replies
define('TIKTOK_PIXEL_ID', $sc_cfg_opt('TIKTOK_PIXEL_ID', sc_secret('TIKTOK_PIXEL_ID', '')));
define('MICROSOFT_UET_ID', $sc_cfg_opt('MICROSOFT_UET_ID', sc_secret('MICROSOFT_UET_ID', '')));
define('LINKEDIN_PARTNER_ID', $sc_cfg_opt('LINKEDIN_PARTNER_ID', sc_env('LINKEDIN_PARTNER_ID', '')));

/* Feature flags (allow switching a pixel off without deleting its ID) */
define('ENABLE_META_PIXEL', $sc_cfg_bool('ENABLE_META_PIXEL', true));
define('ENABLE_TIKTOK_PIXEL', $sc_cfg_bool('ENABLE_TIKTOK_PIXEL', true));
define('ENABLE_MICROSOFT_UET', $sc_cfg_bool('ENABLE_MICROSOFT_UET', true));
define('ENABLE_LINKEDIN_TAG', $sc_cfg_bool('ENABLE_LINKEDIN_TAG', false));

/* ---------------------------------------------------------------
 * Consent
 * ------------------------------------------------------------- */
define('CONSENT_COOKIE', 'sc_consent');       // values: all | essential
define('CONSENT_COOKIE_DAYS', 180);

/* ---------------------------------------------------------------
 * Leads: email, SMTP, CRM webhook, storage
 * ------------------------------------------------------------- */
define('LEAD_NOTIFY_EMAIL', $sc_cfg_nonempty('LEAD_NOTIFY_EMAIL', sc_env('LEAD_NOTIFY_EMAIL', LARA_RESERVATION_EMAIL)));
$sc_cc_default = (LARA_STAGE_MODE === 'dual' && strtolower(SAYED_OFFICIAL_EMAIL) !== strtolower(LEAD_NOTIFY_EMAIL))
    ? SAYED_OFFICIAL_EMAIL
    : '';
$sc_cc_raw = $sc_cfg_opt('LEAD_NOTIFY_CC_EMAIL', sc_env('LEAD_NOTIFY_CC_EMAIL', $sc_cc_default));
if (LARA_STAGE_MODE !== 'dual' && strtolower($sc_cc_raw) === strtolower(SAYED_OFFICIAL_EMAIL)) {
    $sc_cc_raw = '';
}
define('LEAD_NOTIFY_CC_EMAIL', $sc_cc_raw);
define('SMTP_HOST', sc_env('SMTP_HOST', 'smtp.hostinger.com'));
define('SMTP_PORT', (int) sc_env('SMTP_PORT', '465'));
define('SMTP_USER', sc_env('SMTP_USER', ''));
define('SMTP_PASS', sc_env('SMTP_PASS', ''));                // secret: env/secrets.php only
define('MAIL_FROM', sc_env('MAIL_FROM', SMTP_USER !== '' ? SMTP_USER : 'no-reply@seacollegediveclub.com'));
define('IMAP_HOST', sc_env('IMAP_HOST', 'imap.hostinger.com'));
define('IMAP_PORT', (int) sc_env('IMAP_PORT', '993'));
define('LARA_EMAIL_AUTOREPLY', sc_env('LARA_EMAIL_AUTOREPLY', '1') === '1');
define('OWNER_COPY_EMAIL', sc_env('OWNER_COPY_EMAIL', 'seacollegediveclubsharm@gmail.com'));
define('CRM_WEBHOOK_URL', $sc_cfg_opt('CRM_WEBHOOK_URL', sc_env('CRM_WEBHOOK_URL', 'https://script.google.com/macros/s/AKfycbwu3oBfPJ8394AYuoBTB5FjPO5lTmlJMz-jVxK8BaWJ1-YOX3sSrvFd-YBDQDgUFx3C/exec'))); // Leads & OCT CRM Sheet webhook
define('CRM_API_SECRET', sc_secret('CRM_API_SECRET', ''));           // Master Bearer / X-SC-Agent-Key secret for /api/omnichannel-crm
define('CRM_API_TOKEN_SHA256', sc_env('CRM_API_TOKEN_SHA256', ''));  // Optional SHA-256 hex digest of master agent token
$sc_default_storage_dir = dirname(__DIR__) . '/storage';
if ((PHP_SAPI === 'cli' || PHP_SAPI === 'cli-server') && is_string(getenv('SC_CMS_STORAGE_DIR')) && trim((string) getenv('SC_CMS_STORAGE_DIR')) !== '') {
    $sc_cms_env_dir = rtrim(trim((string) getenv('SC_CMS_STORAGE_DIR')), '/');
    $sc_cms_parent_dir = dirname($sc_cms_env_dir);
    $sc_cms_base_name = basename($sc_cms_env_dir) ?: 'cms';
    $sc_sys_tmp = rtrim(sys_get_temp_dir(), '/');
    $sc_parent_is_shared_tmp = ($sc_cms_parent_dir === '' || $sc_cms_parent_dir === '/' || $sc_cms_parent_dir === '/tmp' || $sc_cms_parent_dir === $sc_sys_tmp);
    if ($sc_cms_base_name === 'cms' && !$sc_parent_is_shared_tmp) {
        $sc_default_storage_dir = $sc_cms_parent_dir;
    } elseif (!$sc_parent_is_shared_tmp) {
        $sc_default_storage_dir = $sc_cms_parent_dir . '/.' . $sc_cms_base_name . '_leads';
    } else {
        $sc_default_storage_dir = ($sc_cms_parent_dir === '/' || $sc_cms_parent_dir === '' ? '/tmp' : $sc_cms_parent_dir) . '/.' . $sc_cms_base_name . '_leads';
    }
}
define('LEADS_STORAGE_DIR', sc_env('LEADS_STORAGE_DIR', $sc_default_storage_dir));
define('GOOGLE_REVIEWS_CACHE_FILE', sc_env('GOOGLE_REVIEWS_CACHE_FILE', LEADS_STORAGE_DIR . '/google_reviews_cache.json'));
define('RATE_LIMIT_SECONDS', 20);                             // min seconds between submissions per session

/* ---------------------------------------------------------------
 * Attribution & Canonical 18-Seller Directory (Zero-DB Public Resolver)
 * ------------------------------------------------------------- */
define('UTM_KEYS', ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid', 'gbraid', 'wbraid', 'fbclid', 'ttclid', 'msclkid', 'seller', 'rep']);
define('UTM_COOKIE_DAYS', 90);

define('SC_SELLERS_DIRECTORY', [
    'fady' => [
        'username' => 'fady.sales', 'referral_code' => 'fady', 'rep_scope' => 'FADY', 'branch_scope' => 'CYRENE',
        'name_en' => 'Fady', 'name_ar' => 'فادي',
        'default_comm_insheet_pct' => 0.10, 'default_comm_outside_pct' => 0.25,
        'aliases' => ['fady', 'fadysales', 'فادى', 'فادي'],
    ],
    'adel' => [
        'username' => 'adel.sales', 'referral_code' => 'adel', 'rep_scope' => 'ADEL', 'branch_scope' => 'DREAMS_FAYROUZ',
        'name_en' => 'Adel', 'name_ar' => 'عادل',
        'default_comm_insheet_pct' => 0.10, 'default_comm_outside_pct' => 0.25,
        'aliases' => ['adel', 'adelsales', 'عادل'],
    ],
    'moali' => [
        'username' => 'moali.sales', 'referral_code' => 'moali', 'rep_scope' => 'MO.ALI', 'branch_scope' => 'CYRENE',
        'name_en' => 'Mohamed Ali', 'name_ar' => 'محمد علي',
        'default_comm_insheet_pct' => 0.10, 'default_comm_outside_pct' => 0.25,
        'aliases' => ['moali', 'moalisales', 'mali', 'mohamedali', 'mohammedali', 'محمدعلى', 'محمدعلي'],
    ],
    'sqran' => [
        'username' => 'sqran.sales', 'referral_code' => 'sqran', 'rep_scope' => 'SQRAN', 'branch_scope' => 'CYRENE',
        'name_en' => 'Ahmed El-Sakran', 'name_ar' => 'أحمد السكران',
        'default_comm_insheet_pct' => 0.10, 'default_comm_outside_pct' => 0.25,
        'aliases' => ['sqran', 'sqransales', 'saqran', 'sakran', 'ssqran', 'elsakran', 'سكران', 'السكران'],
    ],
    'zola' => [
        'username' => 'zola.sales', 'referral_code' => 'zola', 'rep_scope' => 'ZOLA', 'branch_scope' => 'CYRENE',
        'name_en' => 'Zola', 'name_ar' => 'زولا',
        'default_comm_insheet_pct' => 0.10, 'default_comm_outside_pct' => 0.25,
        'aliases' => ['zola', 'zolasales', 'zonfol', 'زولا', 'زنفل'],
    ],
    'edy' => [
        'username' => 'edy.sales', 'referral_code' => 'edy', 'rep_scope' => 'EDY', 'branch_scope' => 'CYRENE',
        'name_en' => 'Edy', 'name_ar' => 'إيدي',
        'default_comm_insheet_pct' => 0.10, 'default_comm_outside_pct' => 0.25,
        'aliases' => ['edy', 'edysales', 'edward', 'ادي', 'إيدي', 'ادوارد', 'إدوارد'],
    ],
    'yassin' => [
        'username' => 'yassin.sales', 'referral_code' => 'yassin', 'rep_scope' => 'YASSIN', 'branch_scope' => 'CYRENE',
        'name_en' => 'Yassin', 'name_ar' => 'ياسين',
        'default_comm_insheet_pct' => 0.10, 'default_comm_outside_pct' => 0.25,
        'aliases' => ['yassin', 'yassinsales', 'yassen', 'yaseen', 'ياسين', 'يس'],
    ],
    'alishawky' => [
        'username' => 'alishawky.sales', 'referral_code' => 'alishawky', 'rep_scope' => 'ALI SHAWKY', 'branch_scope' => 'CYRENE',
        'name_en' => 'Ali Shawky', 'name_ar' => 'علي شوقي',
        'default_comm_insheet_pct' => 0.10, 'default_comm_outside_pct' => 0.25,
        'aliases' => ['alishawky', 'alishawkysales', 'علىشوقى', 'عليشوقي'],
    ],
    'ammar' => [
        'username' => 'ammar.sales', 'referral_code' => 'ammar', 'rep_scope' => 'AMMAR', 'branch_scope' => 'CYRENE',
        'name_en' => 'Ammar', 'name_ar' => 'عمار',
        'default_comm_insheet_pct' => 0.10, 'default_comm_outside_pct' => 0.25,
        'aliases' => ['ammar', 'ammarsales', 'amar', 'عمار'],
    ],
    'moabdo' => [
        'username' => 'moabdo.sales', 'referral_code' => 'moabdo', 'rep_scope' => 'MO.ABDO', 'branch_scope' => 'CYRENE',
        'name_en' => 'Mohamed Abdo', 'name_ar' => 'محمد عبده',
        'default_comm_insheet_pct' => 0.10, 'default_comm_outside_pct' => 0.25,
        'aliases' => ['moabdo', 'moabdosales', 'mabdo', 'abdo', 'mohamedabdo', 'محمدعبده', 'محمدعبدالرحمن'],
    ],
    'mando' => [
        'username' => 'mando.sales', 'referral_code' => 'mando', 'rep_scope' => 'MANDO', 'branch_scope' => 'DREAMS_FAYROUZ',
        'name_en' => 'Mando', 'name_ar' => 'ماندو',
        'default_comm_insheet_pct' => 0.10, 'default_comm_outside_pct' => 0.25,
        'aliases' => ['mando', 'mandosales', 'ماندو'],
    ],
    'chicago' => [
        'username' => 'chicago.sales', 'referral_code' => 'chicago', 'rep_scope' => 'CHICAGO', 'branch_scope' => 'DREAMS_FAYROUZ',
        'name_en' => 'Ali Chicago', 'name_ar' => 'علي شيكاغو',
        'default_comm_insheet_pct' => 0.10, 'default_comm_outside_pct' => 0.25,
        'aliases' => ['chicago', 'chicagosales', 'chacago', 'chikago', 'alichicago', 'alichacago', 'شيكاغو', 'شيكاجو'],
    ],
    'khairy' => [
        'username' => 'khairy.sales', 'referral_code' => 'khairy', 'rep_scope' => 'KHAIRY', 'branch_scope' => 'DREAMS_FAYROUZ',
        'name_en' => 'Khairy', 'name_ar' => 'خيري',
        'default_comm_insheet_pct' => 0.10, 'default_comm_outside_pct' => 0.25,
        'aliases' => ['khairy', 'khairysales', 'khiry', 'خيرى', 'خيري'],
    ],
    'eldeeb' => [
        'username' => 'eldeeb.sales', 'referral_code' => 'eldeeb', 'rep_scope' => 'ELDEEB', 'branch_scope' => 'DREAMS_FAYROUZ',
        'name_en' => 'Eldeeb', 'name_ar' => 'الديب',
        'default_comm_insheet_pct' => 0.10, 'default_comm_outside_pct' => 0.25,
        'aliases' => ['eldeeb', 'eldeebsales', 'eldib', 'deeb', 'الديب'],
    ],
    'fawzy' => [
        'username' => 'fawzy.sales', 'referral_code' => 'fawzy', 'rep_scope' => 'FAWZY', 'branch_scope' => 'DREAMS_FAYROUZ',
        'name_en' => 'Fawzy', 'name_ar' => 'فوزي',
        'default_comm_insheet_pct' => 0.10, 'default_comm_outside_pct' => 0.25,
        'aliases' => ['fawzy', 'fawzysales', 'fawzi', 'فوزى', 'فوزي'],
    ],
    'lemo' => [
        'username' => 'lemo.sales', 'referral_code' => 'lemo', 'rep_scope' => 'LEMO', 'branch_scope' => 'DREAMS_FAYROUZ',
        'name_en' => 'Lemo', 'name_ar' => 'ليمو',
        'default_comm_insheet_pct' => 0.10, 'default_comm_outside_pct' => 0.25,
        'aliases' => ['lemo', 'lemosales', 'limo', 'ليمو'],
    ],
    'shaldm' => [
        'username' => 'shaldm.sales', 'referral_code' => 'shaldm', 'rep_scope' => 'SHALDM', 'branch_scope' => 'CYRENE',
        'name_en' => 'Ahmed Shaldm', 'name_ar' => 'أحمد شلضم',
        'default_comm_insheet_pct' => 0.10, 'default_comm_outside_pct' => 0.25,
        'aliases' => ['shaldm', 'shaldmsales', 'shaldam', 'shaltam', 'شلضم', 'شلطم'],
    ],
    'amrhesham' => [
        'username' => 'amrhesham.sales', 'referral_code' => 'amrhesham', 'rep_scope' => 'AMR HESHAM', 'branch_scope' => 'JETTY',
        'name_en' => 'Amr Hesham', 'name_ar' => 'عمرو هشام',
        'default_comm_insheet_pct' => 0.10, 'default_comm_outside_pct' => 0.25,
        'aliases' => ['amrhesham', 'amrheshamsales', 'amr', 'عمروهشام'],
    ],
]);

if (!function_exists('sc_resolve_seller_public')) {
    function sc_resolve_seller_public(?string $raw): ?array
    {
        if ($raw === null) {
            return null;
        }
        $s = trim($raw);
        if ($s === '') {
            return null;
        }
        static $lookup = null;
        if ($lookup === null) {
            $lookup = [];
            foreach (SC_SELLERS_DIRECTORY as $code => $info) {
                $lookup[$code] = $info;
                $lookup[strtolower($info['username'])] = $info;
                $lookup[preg_replace('/[\s._\-]+/u', '', strtolower($info['rep_scope']))] = $info;
                foreach ($info['aliases'] as $al) {
                    $lookup[preg_replace('/[\s._\-]+/u', '', mb_strtolower($al, 'UTF-8'))] = $info;
                }
            }
        }
        $clean = preg_replace('/^(?:out|os|rep|seller)[\s._\-:]+/iu', '', $s) ?? $s;
        $clean = preg_replace('/\.sales$/i', '', trim($clean)) ?? trim($clean);
        $candidates = [$clean];
        if (preg_match('/[\-\/]/', $clean)) {
            foreach (preg_split('/[\-\/]+/', $clean) ?: [] as $part) {
                if (trim($part) !== '') {
                    $candidates[] = trim($part);
                }
            }
        }
        foreach ($candidates as $cand) {
            $key = preg_replace('/[\s._\-]+/u', '', mb_strtolower($cand, 'UTF-8')) ?? '';
            if ($key !== '' && isset($lookup[$key])) {
                return $lookup[$key];
            }
        }
        return null;
    }
}

if (!function_exists('sc_normalize_seller_token')) {
    function sc_normalize_seller_token(?string $raw): string
    {
        if ($raw === null) {
            return '';
        }
        $resolved = sc_resolve_seller_public($raw);
        if ($resolved !== null) {
            return (string) $resolved['referral_code'];
        }
        $fallback = strtolower(trim((string) preg_replace('/[^a-zA-Z0-9._\-]/', '', $raw), '._-'));
        return substr($fallback, 0, 64);
    }
}

/* ---------------------------------------------------------------
 * Live Google Sheet EUR Price & Instant Discount Sync
 * Sheet: https://docs.google.com/spreadsheets/d/1qFlbTo8EXccEZOt2zgmAP7bUjMVLJrPbSd9NqaVty4g/edit
 * ------------------------------------------------------------- */
define('PRICE_SHEET_ID', sc_env('PRICE_SHEET_ID', '1qFlbTo8EXccEZOt2zgmAP7bUjMVLJrPbSd9NqaVty4g'));
define('PRICE_SHEET_CSV_URL', sc_env('PRICE_SHEET_CSV_URL', '')); // Optional Published-to-Web CSV URL for pull fallback
define('PRICE_SHEET_PULL_TTL', (int) sc_env('PRICE_SHEET_PULL_TTL', '5')); // 5s micro-cache when CSV pull is used
define('PRICE_SYNC_TOKEN_SHA256', sc_env('PRICE_SYNC_TOKEN_SHA256', 'ed545145ecdb0d9996a5202e977dfd49b1a70acb4d049e0131e7473fe9669a76'));

