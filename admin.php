<?php
/**
 * Sea College Dive Club — Standalone Admin Backend CMS (`/admin` -> `admin.php`).
 *
 * Strictly `noindex, nofollow, noarchive`, CSP-compliant (zero external CDNs, zero public
 * `main.js` copy-guard), session + CSRF + rate-limit hardened, 8-language ready
 * (`en, ru, it, pl, de, fr, ar [RTL], zh`), with instant `X-LiteSpeed-Purge: *` cache control
 * and direct integration link to `/app` (`erp-app.php`).
 */
declare(strict_types=1);

define('SITE_NOINDEX', true);
define('SC_CMS_ADMIN_RAW', true);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/cms_bridge.php';
require_once __DIR__ . '/includes/cms_auth.php';

sc_ensure_session();
sc_cms_send_admin_headers();

$isAuthenticated   = sc_cms_is_authenticated();
$hasPasswordConfig = sc_cms_has_password_configured();
$canWebSetup       = !$hasPasswordConfig && sc_cms_can_web_setup();
$csrfToken         = sc_cms_csrf_token();

$validTabs = ['dashboard', 'catalog', 'content', 'media', 'reviews-hotels', 'settings-inbox'];
$reqTab = strtolower(sc_get_str('tab', ''));
if ($reqTab === '') {
    $reqUriPath = sc_request_path(is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '/admin');
    if (preg_match('#^/admin/([a-z0-9\-]+)/?$#i', $reqUriPath, $m)) {
        $reqTab = strtolower($m[1]);
    }
}
$activeTab = in_array($reqTab, $validTabs, true) ? $reqTab : 'dashboard';

$scAdminModules = [
    'catalog' => [
        'icon'  => '🤿',
        'label' => 'Catalog & Pricing',
        'badge' => '8 Langs · EUR',
        'desc'  => 'Create, edit, hide/show, duplicate, and reorder trips, PADI courses, saver bundles, and boat charters across 8 languages with live Master EUR Sheet sync.',
        'php'   => ROOT_DIR . '/includes/admin_modules/tab_catalog.php',
        'js'    => 'js/admin_modules/catalog.js',
    ],
    'content' => [
        'icon'  => '🌐',
        'label' => 'Pages, Banners & i18n',
        'badge' => 'SEO · AEO',
        'desc'  => 'Edit Homepage hero copy/CTAs, 5 site-wide promo banners, About Us, Red Sea Diving Guides (/guides), /faq Hub, Per-Trip FAQs, and 8-language UI translations.',
        'php'   => ROOT_DIR . '/includes/admin_modules/tab_content_i18n.php',
        'js'    => 'js/admin_modules/content_i18n.js',
    ],
    'media' => [
        'icon'  => '🖼️',
        'label' => 'Media & Gallery',
        'badge' => 'Auto WebP',
        'desc'  => 'Upload JPG/PNG/WebP photos with automatic PHP GD WebP + 480w responsive optimization, manage Oceano/Nizar/Omar 4 fleet albums, and assign item galleries.',
        'php'   => ROOT_DIR . '/includes/admin_modules/tab_media.php',
        'js'    => 'js/admin_modules/media.js',
    ],
    'reviews-hotels' => [
        'icon'  => '⭐',
        'label' => 'Reviews & Hotel Zones',
        'badge' => '3,270+ GBP',
        'desc'  => 'Manage Google Business Profile live review count (3,270+ floor, Place ID ChIJ75cBQp5LUxQRMjrNYQx93g0), featured reviews, and 6 Sharm hotel transfer zones.',
        'php'   => ROOT_DIR . '/includes/admin_modules/tab_reviews_hotels.php',
        'js'    => 'js/admin_modules/reviews_hotels.js',
    ],
    'settings-inbox' => [
        'icon'  => '⚙️',
        'label' => 'Settings, Pixels & Inbox',
        'badge' => 'NAP · Leads',
        'desc'  => 'Control NAP contact details, WhatsApp, currency rates, Google Ads/GA4/GTM/Meta CAPI/TikTok pixels & secrets, and view Website Leads, Check-Ins & Lara Inbox.',
        'php'   => ROOT_DIR . '/includes/admin_modules/tab_settings_inbox.php',
        'js'    => 'js/admin_modules/settings_inbox.js',
    ],
];

$tabTitles = [
    'dashboard'      => 'Executive Overview & Cache Control',
    'catalog'        => 'Catalog & Pricing Manager (8 Languages)',
    'content'        => 'Pages, Promo Banners, Guides, FAQs & 8-Lang Translations',
    'media'          => 'Media Library, WebP Optimizer & Fleet Galleries',
    'reviews-hotels' => 'Google Reviews (3,270+ Sync) & 6 Sharm Hotel Pickup Zones',
    'settings-inbox' => 'Global Settings, Ad Pixels, Secrets & Unified Leads Inbox',
];

$dashData = $isAuthenticated ? sc_cms_collect_dashboard_data(20) : null;
$kpis = $dashData['kpis'] ?? [];
$cacheStatus = $dashData['cache_status'] ?? [];
$auditLog = $dashData['audit_log'] ?? [];
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow, noarchive">
  <meta name="referrer" content="same-origin">
  <title>Admin CMS — <?= e(SITE_NAME) ?></title>
  <link rel="icon" type="image/png" href="<?= e(asset('images/favicon.png')) ?>">
  <link rel="apple-touch-icon" href="<?= e(asset('images/apple-touch-icon.png')) ?>">
  <link rel="stylesheet" href="<?= e(asset('css/admin.css')) ?>">
</head>
<body class="adm-body">
<?php if (!$isAuthenticated): ?>
  <main class="adm-auth-shell">
    <section class="adm-auth-card" aria-labelledby="adm-auth-heading">
      <div class="adm-auth-brand">
        <picture>
          <source srcset="<?= e(asset('images/erp-brand-crest.webp')) ?>" type="image/webp">
          <img src="<?= e(asset('images/logo-192.png')) ?>" alt="<?= e(SITE_NAME) ?>" class="adm-brand-crest" width="56" height="56">
        </picture>
        <div>
          <span class="adm-overline">⚓ PADI 5★ DIVE RESORT · SHARM EL SHEIKH</span>
          <h1 id="adm-auth-heading" class="adm-auth-title"><?= e(SITE_NAME) ?> — Admin CMS</h1>
        </div>
      </div>

      <?php $initialAuthErr = sc_get_str('auth_error', ''); ?>
      <div id="adm-auth-alert" class="adm-alert adm-alert--error" role="alert"<?= $initialAuthErr === '' ? ' hidden' : '' ?>><?= e($initialAuthErr) ?></div>

      <?php if ($hasPasswordConfig): ?>
        <p class="adm-auth-lead">Sign in with your administrator password to manage trips, 8-language content, EUR pricing, media galleries, reviews, and leads.</p>
        <form id="adm-login-form" method="post" action="/handlers/admin_api.php" novalidate>
          <input type="hidden" name="action" value="auth.login">
          <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
          <div class="adm-field">
            <label class="adm-label" for="adm-login-password">Administrator Password</label>
            <div class="adm-pass-wrap">
              <input id="adm-login-password" name="password" type="password" class="adm-input" autocomplete="current-password" required autofocus placeholder="Enter admin password">
              <button type="button" class="adm-btn adm-btn--ghost adm-btn--sm" data-toggle-pass="adm-login-password" aria-label="Show or hide password">Show</button>
            </div>
          </div>
          <div class="adm-auth-actions">
            <button type="submit" id="adm-login-submit" class="adm-btn adm-btn--cyan adm-btn--block">Sign In to Admin CMS</button>
          </div>
        </form>
      <?php elseif ($canWebSetup): ?>
        <div class="adm-alert adm-alert--info">
          <strong>Protected First-Time Admin Setup</strong><br>
          Verify ownership using an existing secret key from <code>config/secrets.php</code> (such as <code>PRICE_SYNC_SECRET</code>, <code>META_CAPI_TOKEN</code>, <code>GEMINI_API_KEY</code>, or <code>SMTP_PASS</code>) to set your bcrypt administrator password.
        </div>
        <form id="adm-setup-form" method="post" action="/handlers/admin_api.php" novalidate>
          <input type="hidden" name="action" value="auth.setup">
          <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
          <div class="adm-field">
            <label class="adm-label" for="adm-setup-secret">Verification Secret from <code>config/secrets.php</code></label>
            <input id="adm-setup-secret" name="setup_secret" type="password" class="adm-input" autocomplete="off" required placeholder="Paste existing secret token">
          </div>
          <div class="adm-field">
            <label class="adm-label" for="adm-setup-pass">New Admin Password (8–72 characters)</label>
            <input id="adm-setup-pass" name="new_password" type="password" class="adm-input" minlength="8" maxlength="72" autocomplete="new-password" required placeholder="Choose a strong password">
          </div>
          <div class="adm-field">
            <label class="adm-label" for="adm-setup-confirm">Confirm Admin Password</label>
            <input id="adm-setup-confirm" name="confirm_password" type="password" class="adm-input" minlength="8" maxlength="72" autocomplete="new-password" required placeholder="Re-enter password">
          </div>
          <div class="adm-auth-actions">
            <button type="submit" id="adm-setup-submit" class="adm-btn adm-btn--emerald adm-btn--block">Verify &amp; Activate Admin CMS</button>
          </div>
        </form>
        <p class="adm-help adm-mt-sm">Or provision via SSH CLI: <code>php docs/admin_passwd.php --set '&lt;StrongPassword&gt;'</code></p>
      <?php else: ?>
        <div class="adm-alert adm-alert--warning">
          <strong>Administrator Password Not Provisioned Yet</strong><br>
          For zero-trust security, unauthenticated web setup is locked until <code>config/secrets.php</code> is provisioned on the server.
        </div>
        <div class="adm-cli-box">
          <span class="adm-label">Option 1 — Provision via SSH CLI (Recommended):</span>
          <pre class="adm-code">php docs/admin_passwd.php --set '&lt;YourStrongPassword&gt;'</pre>
          <span class="adm-label adm-mt-sm">Option 2 — Hostinger hPanel File Manager:</span>
          <p class="adm-help">Copy <code>config/secrets.example.php</code> to <code>config/secrets.php</code>, add a bcrypt hash in <code>ADMIN_PASSWORD_HASH</code> (or set <code>PRICE_SYNC_SECRET</code> / <code>META_CAPI_TOKEN</code>), then refresh <code>/admin</code>.</p>
        </div>
      <?php endif; ?>

      <div class="adm-auth-foot">
        <a href="/" class="adm-link">← Back to Website</a>
        <span class="adm-dot">·</span>
        <a href="/app" class="adm-link">Unified ERP (/app) →</a>
      </div>
    </section>
  </main>
<?php else: ?>
  <div class="adm-layout" id="adm-layout">
    <div class="adm-sidebar-backdrop" id="adm-sidebar-backdrop" hidden></div>

    <aside class="adm-sidebar" id="adm-sidebar" aria-label="Admin Sidebar">
      <div class="adm-sidebar__brand">
        <picture>
          <source srcset="<?= e(asset('images/erp-brand-crest.webp')) ?>" type="image/webp">
          <img src="<?= e(asset('images/logo-192.png')) ?>" alt="<?= e(SITE_NAME) ?>" class="adm-brand-crest" width="42" height="42">
        </picture>
        <div class="adm-sidebar__brand-text">
          <strong>Sea College CMS</strong>
          <small>seacollegediveclub.com</small>
        </div>
      </div>

      <nav class="adm-nav" aria-label="CMS Sections">
        <button type="button"
                class="adm-nav__item<?= $activeTab === 'dashboard' ? ' is-active' : '' ?>"
                data-admin-tab="dashboard"
                data-tab-title="<?= e($tabTitles['dashboard']) ?>"
                aria-selected="<?= $activeTab === 'dashboard' ? 'true' : 'false' ?>">
          <span class="adm-nav__icon">📊</span>
          <span class="adm-nav__label">Dashboard</span>
          <span class="adm-badge adm-badge--muted">Live</span>
        </button>

        <?php foreach ($scAdminModules as $tabSlug => $mod):
            $isAct = ($activeTab === $tabSlug);
        ?>
          <button type="button"
                  class="adm-nav__item<?= $isAct ? ' is-active' : '' ?>"
                  data-admin-tab="<?= e($tabSlug) ?>"
                  data-tab-title="<?= e($tabTitles[$tabSlug] ?? $mod['label']) ?>"
                  aria-selected="<?= $isAct ? 'true' : 'false' ?>">
            <span class="adm-nav__icon"><?= e($mod['icon']) ?></span>
            <span class="adm-nav__label"><?= e($mod['label']) ?></span>
            <span class="adm-badge adm-badge--cyan"><?= e($mod['badge']) ?></span>
          </button>
        <?php endforeach; ?>
      </nav>

      <div class="adm-sidebar__foot">
        <a href="/app" class="adm-erp-card">
          <span class="adm-erp-card__title">🚀 Unified Cloud ERP</span>
          <span class="adm-erp-card__sub">Boats, Reservations, Cashier, Accounting &amp; 18 Sellers (/app) →</span>
        </a>
        <div class="adm-sec-note">🔒 30m idle lock · CSRF &amp; WAL active</div>
      </div>
    </aside>

    <div class="adm-main-wrap">
      <header class="adm-topbar">
        <div class="adm-topbar__left">
          <button type="button" class="adm-btn adm-btn--ghost adm-btn--icon adm-mobile-only" id="adm-sidebar-toggle" aria-label="Toggle navigation">☰</button>
          <div>
            <h1 class="adm-topbar__title" id="adm-active-tab-title"><?= e($tabTitles[$activeTab] ?? 'Admin CMS') ?></h1>
          </div>
        </div>

        <div class="adm-topbar__actions">
          <div class="adm-cache-pill" id="adm-cache-pill" title="Every save automatically emits X-LiteSpeed-Purge: * and invalidates PHP OPcache">
            <span class="adm-pulse-dot"></span>
            <span id="adm-last-purge-label">
              <?= !empty($cacheStatus['last_purge_at']) ? ('Purged ' . e((string) $cacheStatus['last_purge_at'])) : 'LiteSpeed Cache Ready' ?>
            </span>
          </div>
          <button type="button" id="adm-btn-purge" class="adm-btn adm-btn--cyan adm-btn--sm">⚡ Purge Cache</button>
          <a href="/app" class="adm-btn adm-btn--emerald adm-btn--sm">🚀 Open ERP (/app)</a>
          <a href="/erp-admin" class="adm-btn adm-btn--ghost adm-btn--sm">⚙️ ERP Control</a>
          <a href="/" target="_blank" rel="noopener" class="adm-btn adm-btn--ghost adm-btn--sm">🌐 Website ↗</a>
          <button type="button" id="adm-btn-passwd" class="adm-btn adm-btn--ghost adm-btn--sm">🔑 Password</button>
          <button type="button" id="adm-btn-logout" class="adm-btn adm-btn--amber adm-btn--sm">Sign Out</button>
        </div>
      </header>

      <main class="adm-main" id="adm-main">
        <!-- Tab 1: Built-In Executive Dashboard -->
        <section id="admin-tab-dashboard"
                 class="adm-tab-panel<?= $activeTab === 'dashboard' ? ' is-active' : '' ?>"
                 data-tab-panel="dashboard"<?= $activeTab === 'dashboard' ? '' : ' hidden' ?>>

          <div class="adm-kpi-grid">
            <article class="adm-kpi-card">
              <span class="adm-kpi-label">🤿 Catalog &amp; Pricing</span>
              <strong class="adm-kpi-val adm-num" data-kpi="catalog_visible"><?= (int) ($kpis['catalog_visible'] ?? 0) ?></strong>
              <span class="adm-kpi-sub">
                <span data-kpi="catalog_standalone"><?= (int) ($kpis['catalog_standalone'] ?? 0) ?></span> standalone ·
                <span data-kpi="catalog_hidden"><?= (int) ($kpis['catalog_hidden'] ?? 0) ?></span> hidden
              </span>
            </article>

            <article class="adm-kpi-card">
              <span class="adm-kpi-label">🌍 Active Languages</span>
              <strong class="adm-kpi-val adm-num" data-kpi="languages_count"><?= (int) ($kpis['languages_count'] ?? 8) ?></strong>
              <span class="adm-kpi-sub">EN · RU · IT · PL · DE · FR · AR (RTL) · ZH</span>
            </article>

            <article class="adm-kpi-card">
              <span class="adm-kpi-label">⭐ Google Reviews</span>
              <strong class="adm-kpi-val adm-num" data-kpi="review_count"><?= number_format((int) ($kpis['review_count'] ?? 3270)) ?></strong>
              <span class="adm-kpi-sub"><span data-kpi="review_rating"><?= number_format((float) ($kpis['review_rating'] ?? 4.9), 1) ?></span>★ · Place <code><?= e(substr((string) ($kpis['place_id'] ?? GOOGLE_PLACE_ID), 0, 14)) ?>…</code></span>
            </article>

            <article class="adm-kpi-card">
              <span class="adm-kpi-label">🏨 Sharm Hotel Pickup</span>
              <strong class="adm-kpi-val adm-num" data-kpi="hotels_count"><?= (int) ($kpis['hotels_count'] ?? 72) ?></strong>
              <span class="adm-kpi-sub">Resorts across <span data-kpi="zones_count"><?= (int) ($kpis['zones_count'] ?? 6) ?></span> Transfer Zones</span>
            </article>

            <article class="adm-kpi-card">
              <span class="adm-kpi-label">📖 Red Sea Guides</span>
              <strong class="adm-kpi-val adm-num" data-kpi="guides_visible"><?= (int) ($kpis['guides_visible'] ?? 0) ?></strong>
              <span class="adm-kpi-sub">Published of <span data-kpi="guides_total"><?= (int) ($kpis['guides_total'] ?? 0) ?></span> total guides</span>
            </article>

            <article class="adm-kpi-card">
              <span class="adm-kpi-label">📥 Website Leads &amp; Check-Ins</span>
              <strong class="adm-kpi-val adm-num" data-kpi="leads_count"><?= (int) ($kpis['leads_count'] ?? 0) ?></strong>
              <span class="adm-kpi-sub"><span data-kpi="checkins_count"><?= (int) ($kpis['checkins_count'] ?? 0) ?></span> Pre-Arrival Diver Check-Ins</span>
            </article>

            <article class="adm-kpi-card">
              <span class="adm-kpi-label">💬 WhatsApp &amp; Lara Inbox</span>
              <strong class="adm-kpi-val adm-num" data-kpi="wa_clicks_count"><?= (int) ($kpis['wa_clicks_count'] ?? 0) ?></strong>
              <span class="adm-kpi-sub">WA/Call Clicks · <span data-kpi="lara_inbox_count"><?= (int) ($kpis['lara_inbox_count'] ?? 0) ?></span> Lara Replies</span>
            </article>

            <article class="adm-kpi-card">
              <span class="adm-kpi-label">💶 Master EUR Sheet Sync</span>
              <strong class="adm-kpi-val" data-kpi="live_prices_state"><?= !empty($kpis['live_prices']['synced']) ? 'Synced' : 'Baseline' ?></strong>
              <span class="adm-kpi-sub" data-kpi="live_prices_sub">
                <?= !empty($kpis['live_prices']['synced_at']) ? ('Updated ' . e((string) $kpis['live_prices']['synced_at'])) : 'Catalog EUR defaults active' ?>
              </span>
            </article>
          </div>

          <div class="adm-quick-grid">
            <?php foreach ($scAdminModules as $tabSlug => $mod): ?>
              <div class="adm-card adm-quick-card">
                <div class="adm-card__head">
                  <span class="adm-badge adm-badge--cyan"><?= e($mod['icon'] . ' ' . $mod['badge']) ?></span>
                </div>
                <h2 class="adm-card__title"><?= e($mod['label']) ?></h2>
                <p class="adm-muted"><?= e($mod['desc']) ?></p>
                <div class="adm-card__foot">
                  <button type="button" class="adm-btn adm-btn--primary adm-btn--sm" data-jump-tab="<?= e($tabSlug) ?>">Open <?= e($mod['label']) ?> →</button>
                </div>
              </div>
            <?php endforeach; ?>

            <div class="adm-card adm-quick-card adm-quick-card--erp">
              <div class="adm-card__head">
                <span class="adm-badge adm-badge--emerald">🚀 Cloud ERP &amp; Mobile App</span>
              </div>
              <h2 class="adm-card__title">Operations, Fleet, Treasury &amp; Accounting</h2>
              <p class="adm-muted">Launch the connected Sea College Dive Club ERP workspace for daily boat manifests, dive gear, cashier, and 18-seller commissions.</p>
              <div class="adm-card__foot">
                <a href="/app" class="adm-btn adm-btn--emerald adm-btn--sm">Launch Unified ERP (/app) →</a>
              </div>
            </div>
          </div>

          <div class="adm-card">
            <div class="adm-card__head adm-card__head--between">
              <div>
                <h2 class="adm-card__title">Recent CMS Audit &amp; LiteSpeed Cache Purge Log</h2>
                <p class="adm-card__sub">Backed by SQLite WAL (<code>storage/cms/cms.sqlite3</code>) — persists cleanly across Git deployments.</p>
              </div>
              <button type="button" id="adm-btn-refresh-dashboard" class="adm-btn adm-btn--ghost adm-btn--sm">↻ Refresh</button>
            </div>
            <div class="adm-table-wrap">
              <table class="adm-table">
                <thead>
                  <tr>
                    <th>Time (UTC)</th>
                    <th>Action</th>
                    <th>Namespace</th>
                    <th>Actor</th>
                    <th>Summary</th>
                  </tr>
                </thead>
                <tbody id="adm-audit-tbody">
                  <?php if (!$auditLog): ?>
                    <tr>
                      <td colspan="5" class="adm-muted">No CMS edits or manual cache purges recorded yet.</td>
                    </tr>
                  <?php else: ?>
                    <?php foreach ($auditLog as $row): ?>
                      <tr>
                        <td class="adm-num"><?= e((string) ($row['created_at'] ?? '')) ?></td>
                        <td><span class="adm-badge adm-badge--cyan"><?= e((string) ($row['action'] ?? '')) ?></span></td>
                        <td><code><?= e((string) ($row['namespace'] ?? '—')) ?></code></td>
                        <td><?= e((string) ($row['actor'] ?? 'admin')) ?></td>
                        <td><?= e((string) ($row['summary'] ?? '')) ?></td>
                      </tr>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
          </div>
        </section>

        <!-- Tabs 2–6: Dynamic M2 & M3 Feature Module Containers -->
        <?php foreach ($scAdminModules as $tabSlug => $mod):
            $isAct = ($activeTab === $tabSlug);
        ?>
          <section id="admin-tab-<?= e($tabSlug) ?>"
                   class="adm-tab-panel<?= $isAct ? ' is-active' : '' ?>"
                   data-tab-panel="<?= e($tabSlug) ?>"<?= $isAct ? '' : ' hidden' ?>>
            <?php if (is_file($mod['php'])): ?>
              <?php require $mod['php']; ?>
            <?php else: ?>
              <div class="adm-card adm-module-placeholder">
                <span class="adm-badge adm-badge--cyan"><?= e($mod['icon'] . ' ' . $mod['badge']) ?></span>
                <h2 class="adm-card__title adm-mt-sm"><?= e($mod['label']) ?></h2>
                <p class="adm-muted"><?= e($mod['desc']) ?></p>
              </div>
            <?php endif; ?>
          </section>
        <?php endforeach; ?>
      </main>
    </div>
  </div>

  <!-- Change Admin Password Modal -->
  <div class="adm-modal" id="sc-passwd-modal" role="dialog" aria-modal="true" aria-labelledby="sc-passwd-title" hidden>
    <div class="adm-modal__dialog">
      <div class="adm-modal__head">
        <h2 id="sc-passwd-title" class="adm-card__title">🔑 Change Administrator Password</h2>
        <button type="button" class="adm-btn adm-btn--ghost adm-btn--sm" data-close-modal="sc-passwd-modal" aria-label="Close">✕</button>
      </div>
      <form id="adm-passwd-form" novalidate>
        <div class="adm-modal__body">
          <div class="adm-field">
            <label class="adm-label" for="adm-cur-pass">Current Password</label>
            <input id="adm-cur-pass" name="current_password" type="password" class="adm-input" autocomplete="current-password" required>
          </div>
          <div class="adm-field">
            <label class="adm-label" for="adm-new-pass">New Password (8–72 characters)</label>
            <input id="adm-new-pass" name="new_password" type="password" class="adm-input" minlength="8" maxlength="72" autocomplete="new-password" required>
          </div>
          <div class="adm-field">
            <label class="adm-label" for="adm-conf-pass">Confirm New Password</label>
            <input id="adm-conf-pass" name="confirm_password" type="password" class="adm-input" minlength="8" maxlength="72" autocomplete="new-password" required>
          </div>
        </div>
        <div class="adm-modal__foot">
          <button type="button" class="adm-btn adm-btn--ghost" data-close-modal="sc-passwd-modal">Cancel</button>
          <button type="submit" class="adm-btn adm-btn--cyan">Update Password</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Cross-Module Media Picker Modal (`SC_ADMIN.openMediaPicker(callback, opts)`) -->
  <div class="adm-modal adm-modal--xl" id="sc-media-picker-modal" role="dialog" aria-modal="true" aria-labelledby="sc-mp-title" hidden>
    <div class="adm-modal__dialog">
      <div class="adm-modal__head">
        <h2 id="sc-mp-title" class="adm-card__title">🖼️ Select Media Asset</h2>
        <button type="button" class="adm-btn adm-btn--ghost adm-btn--sm" data-close-modal="sc-media-picker-modal" aria-label="Close">✕</button>
      </div>
      <div class="adm-modal__body">
        <div class="adm-toolbar">
          <input type="search" id="sc-mp-search" class="adm-input" placeholder="Search filename (e.g. oceano, thistlegorm, owd)...">
          <select id="sc-mp-folder" class="adm-select" aria-label="Filter folder">
            <option value="all">All Folders</option>
          </select>
          <select id="sc-mp-type" class="adm-select" aria-label="Filter media type">
            <option value="image">Images Only</option>
            <option value="video">Videos (.mp4)</option>
            <option value="all">Images &amp; Videos</option>
          </select>
          <label class="adm-btn adm-btn--emerald adm-btn--sm" id="sc-mp-upload-label">
            ⬆ Upload Photo
            <input type="file" id="sc-mp-upload-input" accept="image/jpeg,image/png,image/webp" hidden>
          </label>
          <button type="button" class="adm-btn adm-btn--ghost adm-btn--sm" data-jump-tab="media" data-close-modal="sc-media-picker-modal">Open Media Tab</button>
        </div>
        <div id="sc-mp-grid" class="adm-media-grid" aria-live="polite"></div>
      </div>
      <div class="adm-modal__foot">
        <span class="adm-muted" id="sc-mp-selected-label">Click any photo or video tile to select it.</span>
        <div class="adm-actions">
          <button type="button" class="adm-btn adm-btn--ghost" data-close-modal="sc-media-picker-modal">Cancel</button>
          <button type="button" class="adm-btn adm-btn--cyan" id="sc-mp-confirm" disabled>Use Selected Media</button>
        </div>
      </div>
    </div>
  </div>
<?php endif; ?>

  <div id="sc-toast-stack" class="adm-toast-stack" aria-live="polite"></div>

  <script>
    window.SC_ADMIN_BOOT = <?= json_encode([
        'authenticated' => $isAuthenticated,
        'csrfToken'     => $csrfToken,
        'activeTab'     => $activeTab,
        'langs'         => array_keys(SUPPORTED_LANGS),
        'langLabels'    => SUPPORTED_LANGS,
        'rtlLangs'      => RTL_LANGS,
        'apiUrl'        => '/handlers/admin_api.php',
        'erpUrl'        => '/app',
        'siteUrl'       => SITE_URL,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
  </script>
  <script src="<?= e(asset('js/admin_core.js')) ?>"></script>
<?php if ($isAuthenticated): ?>
  <?php foreach ($scAdminModules as $mod): ?>
    <?php if (is_file(ROOT_DIR . '/assets/' . $mod['js'])): ?>
  <script src="<?= e(asset($mod['js'])) ?>"></script>
    <?php endif; ?>
  <?php endforeach; ?>
<?php endif; ?>
  <script src="<?= e(asset('js/searchable-select.js')) ?>" defer></script>
</body>
</html>
