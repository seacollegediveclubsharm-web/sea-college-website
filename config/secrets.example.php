<?php
/**
 * Sea College Dive Club — Production Secrets Template (`config/secrets.example.php`).
 *
 * Usage on Hostinger (hPanel):
 *   1. Copy this file to `config/secrets.php` (git-ignored) via hPanel File Manager or SSH.
 *   2. Fill in the live tokens/passwords below. Leave any unused key as `''`.
 *   3. Run `php docs/verify_integrations.php` via SSH to verify live connectivity.
 */
declare(strict_types=1);

return [
    // 1. Environment ('production' on seacollegediveclub.com, 'staging' on preview hosts)
    'SITE_ENV' => 'production',
    'SITE_URL' => 'https://seacollegediveclub.com',

    // 2. Google Business Profile (Places API New v1 — optional; zero-key GBP 6h auto-sync of 4.9★ & 3,270+ reviews runs automatically)
    'GOOGLE_PLACES_API_KEY' => '',

    // 3. Tripadvisor Content API (optional — falls back to verified #26104236 seed + official widget)
    'TRIPADVISOR_API_KEY' => '',

    // 4. Meta Business Suite, Marketing API, Official WABA & Server-Side CAPI (Business 660290192579947 · Catalog 555610010235756 · Pixel 2980406819004765)
    'META_APP_ID'                => '1547970967215250',
    'META_CAPI_TOKEN'            => '', // Meta System User Access Token (powers Server-Side CAPI & Graph API via Authorization: Bearer)
    'META_ACCESS_TOKEN'          => '', // Optional separate Marketing/Catalog/WABA API token (defaults to META_CAPI_TOKEN or META_PAGE_ACCESS_TOKEN if empty)
    'META_PAGE_ACCESS_TOKEN'     => '', // Optional separate Facebook Page / IG Moderation token (sent strictly via Authorization: Bearer)
    'META_WABA_ID'               => '1838209064064576', // Active Owned WABA: Lara Online & Ads (+20 10 33991525)
    'META_WABA_PHONE_ID'         => '1596950653490892', // Active Owned WABA Cloud Phone ID (+20 10 33991525)
    'META_CAPI_TEST_CODE'        => '',
    'GEMINI_API_KEY'             => '', // Recommended: Google AI Studio API key so Lara understands context & replies naturally in 2-4 human sentences
    'LARA_STAGE_MODE'            => 'dual', // 'dual' = Stage 1 coexistence (Lara +20 10 33991525 + Eng. Sayed +20 11 1456 7886); 'lara_only' = Stage 2
    'LARA_WHATSAPP_AUTOREPLY'    => '0', // Keep '0' when team uses physical office/mobile app directly with captains/vendors/guests
    'LARA_WHATSAPP_AD_AUTOREPLY' => '1', // Instant <3s reply to Click-to-WhatsApp Meta Ad leads
    'LARA_COMMENTS_AUTOREPLY'    => '1', // Instant public reply + Private DM on Facebook & Instagram post/ad comments
    'ENG_SAYED_WHATSAPP_NUMBER'  => '201114567886',
    'ENG_SAYED_WHATSAPP_DISPLAY' => '+20 11 1456 7886',
    'ENG_SAYED_WA_WEBHOOK_URL'   => '',
    'ENG_SAYED_WA_CLOUD_ENABLED' => '0',
    'ENG_SAYED_WA_CLOUD_TEMPLATE'=> '',
    'TIKTOK_PIXEL_ID'            => '', // Optional TikTok Ads Pixel ID
    'MICROSOFT_UET_ID'           => '', // Optional Microsoft/Bing Ads UET Tag ID

    // 5. Hostinger SMTPS & Stage 1 Dual Email Routing (smtp.hostinger.com:465 implicit TLS — falls back to PHP mail() if empty)
    'LARA_RESERVATION_EMAIL' => 'reservation@seacollegediveclub.com',
    'LEAD_NOTIFY_EMAIL'      => 'info@seacollegediveclub.com',
    'LEAD_NOTIFY_CC_EMAIL'   => 'reservation@seacollegediveclub.com',
    'SMTP_HOST' => 'smtp.hostinger.com',
    'SMTP_PORT' => '465',
    'SMTP_USER' => 'info@seacollegediveclub.com', // Active Official Reservations Mailbox (switch to reservation@seacollegediveclub.com later when activated)
    'SMTP_PASS' => '',
    'MAIL_FROM' => 'info@seacollegediveclub.com',

    // 6. Google Sheets Leads, Google Ads OCT CRM Webhook & Unified Omnichannel CRM API (/api/omnichannel-crm)
    'CRM_WEBHOOK_URL'      => 'https://script.google.com/macros/s/AKfycbwu3oBfPJ8394AYuoBTB5FjPO5lTmlJMz-jVxK8BaWJ1-YOX3sSrvFd-YBDQDgUFx3C/exec',
    'CRM_API_SECRET'       => '', // 32+ char master Bearer / X-SC-Agent-Key secret for AI agents & Hub sync
    'CRM_API_TOKEN_SHA256' => '', // Optional SHA-256 hex hash of master token (alternative to plaintext CRM_API_SECRET)
    'CRM_AGENT_KEY_LARA'           => '', // Optional role-locked key for lara-customer-care
    'CRM_AGENT_KEY_HOSSAM'         => '', // Optional role-locked key for hossam-digital-marketer
    'CRM_AGENT_KEY_AYMAN'          => '', // Optional role-locked key for ayman-website-developer
    'CRM_AGENT_KEY_KARIM'          => '', // Optional role-locked key for karim-erp-mobile-architect
    'CRM_AGENT_KEY_NADIA'          => '', // Optional role-locked key for nadia-chief-accountant-auditor
    'CRM_AGENT_KEY_TAREK'          => '', // Optional role-locked key for tarek-chief-financial-officer
    'CRM_AGENT_KEY_VIDEO_DIRECTOR' => '', // Optional role-locked key for sea-college-video-director (PII-minimized)
    'CRM_AGENT_KEY_SALES_TEAM'     => '', // Optional role-locked key for Online Sales Team automation

    // 7. SEO & AEO Search Intelligence Sync (php docs/gsc_semrush_sync.php)
    'SEMRUSH_API_KEY'          => '', // Semrush API v3 key for Position Tracking & Domain Organic sync
    'GSC_SERVICE_ACCOUNT_JSON' => '', // Absolute path or raw JSON of Google Cloud Service Account granted Viewer on https://seacollegediveclub.com/

    // 8. Website Admin Backend CMS (/admin) & Instant EUR Price Sync
    'ADMIN_PASSWORD_HASH' => '', // Bcrypt hash; set via: php docs/admin_passwd.php --set '<strong-password>' (or /admin initial setup)
    'PRICE_SYNC_SECRET'   => '', // Optional raw Bearer token for /handlers/price_sync_webhook.php & /admin first-time setup gate
];

