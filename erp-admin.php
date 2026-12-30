<?php
/**
 * Sea College Dive Club — Master Backend Control Portal & Super-Admin Dashboard (`/admin`)
 * Full live control over App Settings, Android APK Distribution, Multi-Currency FX,
 * Master Trips & Prices, Suppliers & Safari Cost Matrix, Hotels & Pickup Zones,
 * Fleet Vessels & Branches, Staff/Sellers/Passwords/Commissions, RBAC Permissions,
 * Sales Targets/Discounts, Master Reservation Overrides, Audit Trail & SQLite Backups.
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/erp_db.php';

sc_ensure_session();
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('Cache-Control: no-store, no-cache, must-revalidate');

$csrfToken = csrf_token();
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl" id="adminHtml">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="robots" content="noindex, nofollow">
  <meta name="theme-color" content="#061527">
  <title>Sea College ERP — Master Backend Control Portal</title>
  <link rel="icon" type="image/png" sizes="192x192" href="/assets/erp/icon-192.png">
  <link rel="apple-touch-icon" href="/assets/erp/apple-touch-icon.png">
  <script src="/assets/erp/qrcode.js" defer></script>
  <style>
    :root {
      --bg-deep: #040d1a;
      --bg-panel: #0a192f;
      --bg-card: #0f2340;
      --bg-input: #071426;
      --border: rgba(56, 189, 248, 0.18);
      --border-strong: rgba(245, 158, 11, 0.4);
      --cyan: #0ea5e9;
      --teal: #14b8a6;
      --gold: #f59e0b;
      --green: #10b981;
      --red: #ef4444;
      --text: #f1f5f9;
      --muted: #94a3b8;
      --radius: 14px;
    }
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body {
      font-family: system-ui, -apple-system, "Segoe UI", Roboto, "Cairo", "Noto Sans Arabic", sans-serif;
      background: radial-gradient(circle at top right, #0d2847 0%, var(--bg-deep) 65%);
      color: var(--text);
      min-height: 100vh;
      line-height: 1.5;
    }
    a { color: var(--cyan); text-decoration: none; }
    button, input, select, textarea { font: inherit; color: inherit; }
    .hidden { display: none !important; }

    /* Auth Gate */
    .auth-wrap {
      min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 20px;
    }
    .auth-card {
      width: 100%; max-width: 430px; background: rgba(10, 25, 47, 0.95);
      border: 1px solid var(--border-strong); border-radius: 20px; padding: 28px 24px;
      box-shadow: 0 24px 60px rgba(0, 0, 0, 0.6); text-align: center;
    }
    .auth-crest {
      width: 84px; height: 84px; border-radius: 50%; object-fit: cover;
      border: 2px solid var(--gold); box-shadow: 0 0 24px rgba(245, 158, 11, 0.3); margin-bottom: 12px;
    }
    .auth-badge {
      display: inline-block; padding: 4px 12px; border-radius: 999px; font-size: 12px; font-weight: 700;
      background: rgba(245, 158, 11, 0.16); color: #fcd34d; border: 1px solid rgba(245, 158, 11, 0.35);
      margin-bottom: 10px;
    }

    /* Portal Shell */
    .portal-shell { display: grid; grid-template-columns: 270px 1fr; min-height: 100vh; }
    .sidebar {
      background: rgba(6, 18, 36, 0.96); border-inline-end: 1px solid var(--border);
      padding: 18px 14px; display: flex; flex-direction: column; gap: 6px;
      position: sticky; top: 0; height: 100vh; overflow-y: auto; z-index: 30;
    }
    .brand-box {
      display: flex; align-items: center; gap: 11px; padding: 8px 10px 16px;
      border-bottom: 1px solid var(--border); margin-bottom: 8px;
    }
    .brand-box img { width: 46px; height: 46px; border-radius: 50%; border: 2px solid var(--gold); }
    .brand-title { font-size: 14px; font-weight: 800; color: #fff; line-height: 1.25; }
    .brand-sub { font-size: 11px; color: #fcd34d; font-weight: 700; }

    .nav-btn {
      display: flex; align-items: center; gap: 10px; width: 100%; text-align: start;
      padding: 10px 12px; border-radius: 11px; border: 1px solid transparent;
      background: transparent; color: var(--muted); cursor: pointer; font-size: 13.5px; font-weight: 600;
      transition: all 0.16s ease;
    }
    .nav-btn:hover { background: rgba(14, 165, 233, 0.1); color: #fff; }
    .nav-btn.active {
      background: linear-gradient(135deg, rgba(14, 165, 233, 0.22), rgba(20, 184, 166, 0.16));
      color: #fff; border-color: rgba(56, 189, 248, 0.45); font-weight: 800;
    }
    .nav-cnt {
      margin-inline-start: auto; font-size: 11px; padding: 1px 7px; border-radius: 999px;
      background: rgba(255, 255, 255, 0.08); color: #bae6fd;
    }

    .main-area { display: flex; flex-direction: column; min-width: 0; }
    .topbar {
      display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;
      padding: 13px 22px; background: rgba(8, 22, 42, 0.92); backdrop-filter: blur(10px);
      border-bottom: 1px solid var(--border); position: sticky; top: 0; z-index: 20;
    }
    .topbar-actions { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
    .content-wrap { padding: 22px; max-width: 1480px; width: 100%; margin: 0 auto; }

    /* Buttons & Inputs */
    .btn {
      display: inline-flex; align-items: center; justify-content: center; gap: 6px;
      padding: 8px 14px; border-radius: 10px; border: 1px solid var(--border);
      background: rgba(15, 35, 64, 0.9); color: #fff; font-size: 13px; font-weight: 700;
      cursor: pointer; transition: 0.15s ease; white-space: nowrap;
    }
    .btn:hover { border-color: var(--cyan); transform: translateY(-1px); }
    .btn-primary { background: linear-gradient(135deg, #0284c7, #0d9488); border-color: #38bdf8; }
    .btn-gold { background: linear-gradient(135deg, #d97706, #b45309); border-color: #fbbf24; color: #fff; }
    .btn-green { background: linear-gradient(135deg, #059669, #047857); border-color: #34d399; }
    .btn-danger { background: rgba(239, 68, 68, 0.16); border-color: rgba(239, 68, 68, 0.45); color: #fca5a5; }
    .btn-sm { padding: 5px 10px; font-size: 12px; border-radius: 8px; }

    .inp, select.inp, textarea.inp {
      width: 100%; padding: 9px 12px; border-radius: 10px; border: 1px solid var(--border);
      background: var(--bg-input); color: #fff; font-size: 13.5px; outline: none;
    }
    .inp:focus { border-color: var(--cyan); box-shadow: 0 0 0 2px rgba(14, 165, 233, 0.2); }
    label.lbl { display: block; font-size: 12px; font-weight: 700; color: #cbd5e1; margin-bottom: 5px; }

    /* Cards & Grids */
    .kpi-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(195px, 1fr)); gap: 12px; margin-bottom: 20px; }
    .kpi-card {
      background: var(--bg-card); border: 1px solid var(--border); border-radius: var(--radius);
      padding: 14px 16px;
    }
    button.kpi-btn {
      width: 100%; text-align: start; cursor: pointer; position: relative;
      display: flex; flex-direction: column; justify-content: space-between; gap: 6px;
      background: linear-gradient(155deg, rgba(15, 35, 64, 0.96), rgba(8, 22, 44, 0.96));
      transition: transform 0.16s ease, border-color 0.16s ease, box-shadow 0.16s ease;
    }
    button.kpi-btn:hover {
      transform: translateY(-3px);
      border-color: var(--cyan);
      box-shadow: 0 10px 26px rgba(14, 165, 233, 0.22);
    }
    button.kpi-btn:active { transform: translateY(0); }
    .kpi-val {
      font-size: 24px; font-weight: 900; color: #fff; margin-top: 2px;
      direction: ltr; unicode-bidi: isolate; display: inline-block;
    }
    .kpi-lbl { font-size: 12px; color: var(--muted); font-weight: 700; }
    .kpi-cta {
      display: inline-flex; align-items: center; gap: 4px; margin-top: 4px;
      font-size: 11px; font-weight: 800; color: #38bdf8;
    }
    button.kpi-btn:hover .kpi-cta { color: #fcd34d; }
    @keyframes panelFlash {
      0% { box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.75); border-color: #fbbf24; }
      100% { box-shadow: none; }
    }
    .panel-flash { animation: panelFlash 1.4s ease; }

    .panel {
      background: rgba(15, 35, 64, 0.82); border: 1px solid var(--border);
      border-radius: 16px; padding: 18px; margin-bottom: 18px;
    }
    .panel-head {
      display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;
      margin-bottom: 14px; padding-bottom: 10px; border-bottom: 1px solid rgba(255,255,255,0.07);
    }
    .panel-title { font-size: 16px; font-weight: 800; color: #fff; display: flex; align-items: center; gap: 8px; }
    .grid-2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 14px; }
    .grid-3 { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; }

    /* Tables */
    .tbl-wrap { overflow-x: auto; border-radius: 12px; border: 1px solid var(--border); }
    table.tbl { width: 100%; border-collapse: collapse; font-size: 12.8px; }
    .tbl th {
      background: rgba(6, 18, 36, 0.9); color: #bae6fd; font-weight: 800;
      text-align: start; padding: 10px 11px; white-space: nowrap; border-bottom: 1px solid var(--border);
    }
    .tbl td { padding: 9px 11px; border-bottom: 1px solid rgba(255,255,255,0.05); vertical-align: middle; }
    .tbl tr:hover td { background: rgba(14, 165, 233, 0.06); }

    .pill {
      display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 11px; font-weight: 700;
      background: rgba(14, 165, 233, 0.16); color: #7dd3fc;
    }
    .pill-ok { background: rgba(16, 185, 129, 0.18); color: #6ee7b7; }
    .pill-off { background: rgba(239, 68, 68, 0.18); color: #fca5a5; }
    .pill-gold { background: rgba(245, 158, 11, 0.2); color: #fcd34d; }

    /* APK Hero */
    .apk-hero {
      background: linear-gradient(135deg, rgba(14, 165, 233, 0.18), rgba(245, 158, 11, 0.14));
      border: 1px solid var(--border-strong); border-radius: 18px; padding: 20px;
      display: grid; grid-template-columns: 1fr auto; gap: 20px; align-items: center; margin-bottom: 20px;
    }
    .qr-box {
      background: #fff; padding: 10px; border-radius: 12px; width: 148px; height: 148px;
      display: flex; align-items: center; justify-content: center;
    }

    /* Perm Matrix */
    .perm-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 10px; }
    .perm-item {
      display: flex; align-items: flex-start; gap: 9px; padding: 10px 12px; border-radius: 10px;
      background: rgba(7, 20, 38, 0.78); border: 1px solid var(--border); cursor: pointer;
    }
    .perm-item input { margin-top: 3px; transform: scale(1.15); accent-color: var(--cyan); }

    /* Modal */
    .modal-backdrop {
      position: fixed; inset: 0; background: rgba(2, 8, 18, 0.82); backdrop-filter: blur(5px);
      display: flex; align-items: center; justify-content: center; padding: 16px; z-index: 100;
    }
    .modal-box {
      width: 100%; max-width: 680px; max-height: 90vh; overflow-y: auto;
      background: var(--bg-panel); border: 1px solid var(--border-strong); border-radius: 18px;
      padding: 20px; box-shadow: 0 24px 64px rgba(0,0,0,0.65);
    }

    /* Toast */
    #toastBox {
      position: fixed; bottom: 20px; inset-inline-end: 20px; z-index: 200;
      padding: 12px 18px; border-radius: 12px; background: #059669; color: #fff;
      font-weight: 800; font-size: 13.5px; box-shadow: 0 12px 30px rgba(0,0,0,0.45);
    }

    .mob-menu-btn { display: none; }
    @media (max-width: 960px) {
      .portal-shell { grid-template-columns: 1fr; }
      .sidebar {
        position: fixed; inset-y: 0; inset-inline-start: 0; width: 275px;
        transform: translateX(110%); transition: transform 0.22s ease;
      }
      html[dir="ltr"] .sidebar { transform: translateX(-110%); }
      .sidebar.open { transform: translateX(0) !important; }
      .mob-menu-btn { display: inline-flex; }
      .apk-hero { grid-template-columns: 1fr; text-align: center; }
      .qr-box { margin: 0 auto; }
    }
  </style>
</head>
<body>

  <!-- PRE-LOGIN / RBAC GATE -->
  <div id="authScreen" class="auth-wrap">
    <div class="auth-card">
      <img src="/assets/erp/icon-192.png" alt="Sea College Dive Club" class="auth-crest">
      <div class="auth-badge" data-i18n="portal_badge">🛡️ بوابة التحكم المركزية للإدارة العليا</div>
      <h1 style="font-size:20px;margin-bottom:6px" data-i18n="login_title">Sea College — Backend Control Portal</h1>
      <p style="font-size:13px;color:var(--muted);margin-bottom:18px" data-i18n="login_sub">تحكم كامل في التطبيق، الأسعار، التكاليف، الفنادق، اليخوت، الموظفين والصلاحيات</p>

      <div id="rbacDeniedBox" class="hidden" style="background:rgba(239,68,68,0.14);border:1px solid rgba(239,68,68,0.4);padding:14px;border-radius:12px;margin-bottom:14px">
        <div style="font-weight:800;color:#fca5a5;margin-bottom:6px" data-i18n="rbac_denied_title">صلاحية الإدارة العليا مطلوبة</div>
        <div style="font-size:12.5px;color:#cbd5e1;margin-bottom:12px" data-i18n="rbac_denied_desc">هذه البوابة مخصصة لحسابات الملاك والإدارة التنفيذية فقط (Owner / Super-Admin).</div>
        <div style="display:flex;gap:8px;justify-content:center">
          <a href="/app" class="btn btn-primary" data-i18n="open_app">📱 فتح التطبيق (/app)</a>
          <button type="button" class="btn btn-danger" onclick="doLogout()" data-i18n="logout">تسجيل الخروج</button>
        </div>
      </div>

      <form id="loginForm" onsubmit="submitAdminLogin(event)" style="text-align:start;display:grid;gap:12px">
        <div>
          <label class="lbl" data-i18n="username">اسم المستخدم (Username)</label>
          <input type="text" id="loginUser" class="inp" required autocomplete="username" placeholder="admin">
        </div>
        <div>
          <label class="lbl" data-i18n="password">كلمة المرور (Password)</label>
          <div style="display:flex;gap:6px">
            <input type="password" id="loginPass" class="inp" required autocomplete="current-password" placeholder="••••••••••••">
            <button type="button" class="btn" style="padding:0 12px" onclick="const p=document.getElementById('loginPass');p.type=p.type==='password'?'text':'password'" title="Show / Hide Password">👁️</button>
          </div>
        </div>
        <div id="loginErr" class="hidden" style="color:#fca5a5;font-size:12.5px;font-weight:700"></div>
        <button type="submit" class="btn btn-gold" style="padding:11px;font-size:14px" data-i18n="sign_in">🔐 دخول لوحة التحكم الشاملة</button>
      </form>

      <div style="margin-top:16px;padding-top:14px;border-top:1px solid var(--border);display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap">
        <button type="button" class="btn btn-sm" onclick="toggleLang()">🌐 AR / EN</button>
        <a href="/downloads/sea-college-erp.apk" class="btn btn-sm btn-green">📲 Download Android APK</a>
        <a href="/app" class="btn btn-sm">📱 /app</a>
      </div>
    </div>
  </div>

  <!-- AUTHENTICATED SUPER-ADMIN PORTAL -->
  <div id="portalShell" class="portal-shell hidden">
    <aside id="sidebar" class="sidebar">
      <div class="brand-box">
        <img src="/assets/erp/icon-192.png" alt="Sea College Crest">
        <div>
          <div class="brand-title">SEA COLLEGE ERP</div>
          <div class="brand-sub" data-i18n="super_admin">Master Backend Portal v3.8</div>
        </div>
      </div>

      <button class="nav-btn active" data-sec="overview" onclick="switchSec('overview')">
        <span>📊</span> <span data-i18n="nav_overview">نظرة عامة وتطبيق APK</span>
      </button>
      <button class="nav-btn" data-sec="settings" onclick="switchSec('settings')">
        <span>⚙️</span> <span data-i18n="nav_settings">إعدادات التطبيق والإعلانات</span>
      </button>
      <button class="nav-btn" data-sec="fx" onclick="switchSec('fx')">
        <span>💱</span> <span data-i18n="nav_fx">أسعار صرف العملات (FX)</span>
      </button>
      <button class="nav-btn" data-sec="trips" onclick="switchSec('trips')">
        <span>🤿</span> <span data-i18n="nav_trips">الرحلات والأسعار والكتالوج</span> <span class="nav-cnt" id="cntTrips">0</span>
      </button>
      <button class="nav-btn" data-sec="suppliers" onclick="switchSec('suppliers')">
        <span>🤝</span> <span data-i18n="nav_suppliers">الموردون وتكاليف السفاري</span> <span class="nav-cnt" id="cntSup">0</span>
      </button>
      <button class="nav-btn" data-sec="hotels" onclick="switchSec('hotels')">
        <span>🏨</span> <span data-i18n="nav_hotels">الفنادق ومواعيد التحرك</span> <span class="nav-cnt" id="cntHotels">0</span>
      </button>
      <button class="nav-btn" data-sec="fleet" onclick="switchSec('fleet')">
        <span>🛥️</span> <span data-i18n="nav_fleet">اليخوت واللنشات والفروع</span> <span class="nav-cnt" id="cntVessels">0</span>
      </button>
      <button class="nav-btn" data-sec="users" onclick="switchSec('users')">
        <span>👥</span> <span data-i18n="nav_users">الموظفون والبائعون والعمولات</span> <span class="nav-cnt" id="cntUsers">0</span>
      </button>
      <button class="nav-btn" data-sec="rbac" onclick="switchSec('rbac')">
        <span>🔐</span> <span data-i18n="nav_rbac">الأدوار ومصفوفة الصلاحيات</span>
      </button>
      <button class="nav-btn" data-sec="reservations" onclick="switchSec('reservations')">
        <span>🧾</span> <span data-i18n="nav_res">الفوتشرات والتارجت والخصومات</span> <span class="nav-cnt" id="cntVouchers">0</span>
      </button>
      <button class="nav-btn" data-sec="online" onclick="openKpiDetail('online')">
        <span>🌐</span> <span data-i18n="nav_online">مبيعات الموقع والأونلاين</span> <span class="nav-cnt" id="cntOnline">0</span>
      </button>
      <button class="nav-btn" data-sec="guests" onclick="openKpiDetail('guests')">
        <span>🌟</span> <span data-i18n="nav_guests">حسابات العملاء المعتمدين</span> <span class="nav-cnt" id="cntGuests">0</span>
      </button>
      <button class="nav-btn" data-sec="audits" onclick="switchSec('audits')">
        <span>🛡️</span> <span data-i18n="nav_audits">سجل المراجعة والأمان</span> <span class="nav-cnt" id="cntAudits">0</span>
      </button>
      <button class="nav-btn" data-sec="warehouse" onclick="switchSec('warehouse')">
        <span>💾</span> <span data-i18n="nav_warehouse">قاعدة البيانات والجداول</span>
      </button>

      <div style="margin-top:auto;padding-top:12px;border-top:1px solid var(--border);display:grid;gap:6px">
        <a href="/app" class="btn btn-primary" style="width:100%" data-i18n="switch_to_app">📱 فتح تطبيق التشغيل (/app)</a>
        <a href="/downloads/sea-college-erp.apk" class="btn btn-green" style="width:100%">📲 SeaCollege-ERP.apk</a>
      </div>
    </aside>

    <div class="main-area">
      <header class="topbar">
        <div style="display:flex;align-items:center;gap:10px">
          <button type="button" class="btn btn-sm mob-menu-btn" onclick="document.getElementById('sidebar').classList.toggle('open')">☰</button>
          <div>
            <div style="font-weight:900;font-size:15px" id="activeAdminName">Super Admin</div>
            <div style="font-size:11.5px;color:var(--muted)" id="activeAdminRole">OWNER_ADMIN</div>
          </div>
        </div>
        <div class="topbar-actions">
          <button type="button" class="btn btn-sm" onclick="loadPortalData(true)">🔄 <span data-i18n="refresh">تحديث</span></button>
          <button type="button" class="btn btn-sm" onclick="toggleLang()">🌐 <span id="langLabel">English</span></button>
          <a href="/app" class="btn btn-sm btn-primary">📱 /app</a>
          <button type="button" class="btn btn-sm btn-danger" onclick="doLogout()" data-i18n="logout">خروج</button>
        </div>
      </header>

      <main class="content-wrap">
        <!-- SECTION 1: OVERVIEW, APK & BACKUPS -->
        <section id="sec-overview" class="adm-sec">
          <div class="apk-hero">
            <div>
              <span class="pill pill-gold" style="margin-bottom:8px">📲 ANDROID APK v3.8 — SIGNED RELEASE</span>
              <h2 style="font-size:21px;margin-bottom:6px" data-i18n="apk_title">تطبيق أندرويد الرسمي لـ Sea College Dive Club ERP</h2>
              <p style="font-size:13.5px;color:#cbd5e1;margin-bottom:12px" data-i18n="apk_desc">
                ملف APK أصلي موقع رقمياً جاهز للتثبيت المباشر على جميع هواتف وتابلت أندرويد لفريق المبيعات، الأونلاين، السقالة، المحاسبة والإدارة مع دعم الكاميرا ومسح QR والوصول السريع لبوابة التحكم.
              </p>
              <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:10px">
                <a href="/downloads/sea-college-erp.apk" class="btn btn-gold">⬇️ <span data-i18n="download_apk">تحميل ملف SeaCollege-ERP-v3.8.apk</span></a>
                <button type="button" class="btn" onclick="copyApkLink()">📋 <span data-i18n="copy_apk_link">نسخ رابط التحميل للفريق</span></button>
                <a href="/handlers/erp_api.php?action=admin_download_sqlite_backup" class="btn btn-green">💾 <span data-i18n="dl_sqlite">نسخة احتياطية كاملة للداتا (SQLite)</span></a>
              </div>
              <div style="font-size:11.5px;color:var(--muted)" id="apkMetaLine">Package: com.seacollegediveclub.erp</div>
            </div>
            <div style="text-align:center">
              <div id="apkQrCanvas" class="qr-box"></div>
              <div style="font-size:11px;color:#fcd34d;margin-top:6px;font-weight:700">Scan to Download APK</div>
            </div>
          </div>

          <div class="kpi-grid" id="overviewKpis"></div>

          <div class="grid-2">
            <div class="panel">
              <div class="panel-head">
                <div class="panel-title">⚡ <span data-i18n="quick_exports">التصدير والنسخ الاحتياطي الفوري</span></div>
              </div>
              <div style="display:grid;gap:9px">
                <a href="/handlers/erp_api.php?action=admin_download_sqlite_backup" class="btn" style="justify-content:space-between">
                  <span>💾 تحميل قاعدة البيانات الموحدة (SQLite3 Snapshot)</span> <span>⬇️</span>
                </a>
                <a href="/handlers/erp_api.php?action=export_suppliers_costs_csv" class="btn" style="justify-content:space-between">
                  <span>🤝 تصدير جدول الموردين وتكاليف الرحلات والسفاري (CSV/Excel)</span> <span>⬇️</span>
                </a>
                <a href="/handlers/erp_api.php?action=export_marketing_guests_csv" class="btn" style="justify-content:space-between">
                  <span>🌟 تصدير قاعدة بيانات حسابات وإيميلات العملاء الفعليين (CSV)</span> <span>⬇️</span>
                </a>
              </div>
            </div>

            <div class="panel">
              <div class="panel-head">
                <div class="panel-title">🛡️ <span data-i18n="recent_audit_title">أحدث حركات المراجعة والأمان (Audit Log)</span></div>
              </div>
              <div id="overviewAudits" style="max-height:210px;overflow-y:auto;font-size:12.5px;display:grid;gap:6px"></div>
            </div>
          </div>
        </section>

        <!-- SECTION 2: APP BRANDING & SYSTEM SETTINGS -->
        <section id="sec-settings" class="adm-sec hidden">
          <div class="panel">
            <div class="panel-head">
              <div class="panel-title">⚙️ <span data-i18n="nav_settings">إعدادات التطبيق والهوية والتنبيهات العامة</span></div>
              <button type="button" class="btn btn-primary" onclick="saveSettings()">💾 <span data-i18n="save_changes">حفظ الإعدادات</span></button>
            </div>
            <div class="grid-2" id="settingsFormGrid">
              <div>
                <label class="lbl">App Name (English)</label>
                <input class="inp" id="set_app_name_en">
              </div>
              <div>
                <label class="lbl">اسم التطبيق والمنظومة (عربي)</label>
                <input class="inp" id="set_app_name_ar">
              </div>
              <div>
                <label class="lbl">Official Online & WhatsApp Number</label>
                <input class="inp" id="set_official_whatsapp">
              </div>
              <div>
                <label class="lbl">Official Support / Booking Email</label>
                <input class="inp" id="set_official_email">
              </div>
              <div>
                <label class="lbl">Android APK Version</label>
                <input class="inp" id="set_apk_version">
              </div>
              <div>
                <label class="lbl">APK Direct Download URL</label>
                <input class="inp" id="set_apk_download_url">
              </div>
              <div>
                <label class="lbl">إظهار زر تحميل APK داخل التطبيق</label>
                <select class="inp" id="set_apk_banner_enabled">
                  <option value="1">مفعّل (Enabled)</option>
                  <option value="0">مخفي (Hidden)</option>
                </select>
              </div>
              <div>
                <label class="lbl">إنشاء حساب تلقائي للعميل بعد تأكيد الحجز</label>
                <select class="inp" id="set_guest_auto_account_enabled">
                  <option value="1">مفعّل تلقائياً (Enabled)</option>
                  <option value="0">موقوف (Disabled)</option>
                </select>
              </div>
              <div>
                <label class="lbl">إرسال بيانات الدخول لإيميل العميل تلقائياً</label>
                <select class="inp" id="set_guest_auto_email_enabled">
                  <option value="1">مفعّل تلقائياً (Enabled)</option>
                  <option value="0">موقوف (Disabled)</option>
                </select>
              </div>
              <div></div>
              <div>
                <label class="lbl">Global Staff Banner (English — Optional)</label>
                <input class="inp" id="set_global_announcement_en" placeholder="Optional announcement shown across /app">
              </div>
              <div>
                <label class="lbl">تنبيه إداري عام أعلى التطبيق (عربي — اختياري)</label>
                <input class="inp" id="set_global_announcement_ar" placeholder="اكتب تنبيهاً يظهر لجميع الموظفين أعلى التطبيق">
              </div>
            </div>
          </div>
        </section>

        <!-- SECTION 3: MULTI-CURRENCY FX RATES -->
        <section id="sec-fx" class="adm-sec hidden">
          <div class="panel">
            <div class="panel-head">
              <div class="panel-title">💱 <span data-i18n="nav_fx">أسعار صرف العملات الحية مقابل الجنيه المصري (EGP)</span></div>
              <button type="button" class="btn btn-primary" onclick="saveFxRates()">💾 <span data-i18n="save_fx">تحديث أسعار الصرف فوراً</span></button>
            </div>
            <p style="font-size:13px;color:var(--muted);margin-bottom:16px">
              أي تعديل هنا يُطبّق فوراً على شاشة البائعين (Seller Pitch)، حاسبة الفوتشر، تسعير الدولار والإسترليني، وتقارير الإيرادات.
            </p>
            <div class="grid-3">
              <div class="kpi-card">
                <label class="lbl">🇪🇺 1 EUR (يورو) = ? EGP</label>
                <input type="number" step="0.01" min="1" class="inp" id="fx_EUR" oninput="updateFxPreview()">
                <div style="font-size:12px;color:#7dd3fc;margin-top:6px" id="prev_EUR"></div>
              </div>
              <div class="kpi-card">
                <label class="lbl">🇺🇸 1 USD (دولار) = ? EGP</label>
                <input type="number" step="0.01" min="1" class="inp" id="fx_USD" oninput="updateFxPreview()">
                <div style="font-size:12px;color:#6ee7b7;margin-top:6px" id="prev_USD"></div>
              </div>
              <div class="kpi-card">
                <label class="lbl">🇬🇧 1 GBP (إسترليني) = ? EGP</label>
                <input type="number" step="0.01" min="1" class="inp" id="fx_GBP" oninput="updateFxPreview()">
                <div style="font-size:12px;color:#fcd34d;margin-top:6px" id="prev_GBP"></div>
              </div>
            </div>
          </div>
        </section>

        <!-- SECTION 4: MASTER TRIPS, COURSES & PRICES -->
        <section id="sec-trips" class="adm-sec hidden">
          <div class="panel">
            <div class="panel-head">
              <div class="panel-title">🤿 <span data-i18n="nav_trips">إدارة كافة الرحلات والكورسات والأسعار والتكاليف</span></div>
              <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
                <button type="button" class="btn btn-sm btn-danger hidden" id="admBulkDeleteTripsBtn" onclick="adminBulkDeleteTrips()">🗑️ حذف الرحلات المحددة (<span id="admSelTripsCnt">0</span>)</button>
                <input class="inp" style="width:220px" id="tripSearch" placeholder="🔍 بحث بالاسم أو الكود..." oninput="renderTrips()">
                <button type="button" class="btn btn-gold" onclick="openTripModal(null)">➕ إضافة رحلة / برنامج جديد</button>
              </div>
            </div>
            <div class="tbl-wrap">
              <table class="tbl">
                <thead>
                  <tr>
                    <th style="width:28px"><input type="checkbox" id="admTripSelAll" onchange="toggleAdminSelectAllTrips(this.checked)"></th>
                    <th>الكود</th>
                    <th>الرحلة / البرنامج</th>
                    <th>القسم / المورد</th>
                    <th>نظام البيع</th>
                    <th>سعر البيع (€ Adl/Chd)</th>
                    <th>التكلفة (EGP Adl/Chd)</th>
                    <th>الحالة</th>
                    <th>تحكم</th>
                  </tr>
                </thead>
                <tbody id="tripsTbody"></tbody>
              </table>
            </div>
          </div>
        </section>

        <!-- SECTION 5: SUPPLIERS & SAFARI COST MATRIX -->
        <section id="sec-suppliers" class="adm-sec hidden">
          <div class="panel" id="suppliersPanel">
            <div class="panel-head">
              <div class="panel-title">🤝 دليل الموردين والوكلاء المنفذين (Suppliers & Vendors)</div>
              <div style="display:flex;gap:8px;flex-wrap:wrap">
                <a href="/handlers/erp_api.php?action=export_suppliers_costs_csv" class="btn">⬇️ تصدير Excel/CSV</a>
                <button type="button" class="btn btn-gold" onclick="openSupplierModal(null)">➕ إضافة مورد جديد</button>
              </div>
            </div>
            <div class="tbl-wrap">
              <table class="tbl">
                <thead>
                  <tr>
                    <th>كود المورد</th>
                    <th>اسم المورد</th>
                    <th>التصنيف</th>
                    <th>التواصل</th>
                    <th>عملة التسوية</th>
                    <th>الرصيد الحالي (EGP)</th>
                    <th>كشف الحساب / تعديل</th>
                  </tr>
                </thead>
                <tbody id="suppliersTbody"></tbody>
              </table>
            </div>
          </div>

          <div class="panel" id="costMatrixPanel">
            <div class="panel-head">
              <div class="panel-title">🏜️ مصفوفة تكاليف الرحلات والسفاري التفصيلية (Quad / Buggy / Camel / Dinner / Pax)</div>
              <div style="display:flex;gap:8px;flex-wrap:wrap">
                <input class="inp" style="width:220px" id="costSearch" placeholder="🔍 بحث في بنود التكلفة..." oninput="renderCostItems()">
                <button type="button" class="btn btn-primary" onclick="openCostItemModal(null)">➕ إضافة بند تكلفة</button>
              </div>
            </div>
            <div class="tbl-wrap">
              <table class="tbl">
                <thead>
                  <tr>
                    <th>الكود</th>
                    <th>البند / المركبة / الرحلة</th>
                    <th>المورد</th>
                    <th>أساس التسعير</th>
                    <th>التكلفة الأصلية</th>
                    <th>التكلفة بالجنيه (Adl / Chd / Unit)</th>
                    <th>سعر البيع (€)</th>
                    <th>تعديل</th>
                  </tr>
                </thead>
                <tbody id="costItemsTbody"></tbody>
              </table>
            </div>
          </div>
        </section>

        <!-- SECTION 6: HOTELS & PICKUP ZONES -->
        <section id="sec-hotels" class="adm-sec hidden">
          <div class="panel">
            <div class="panel-head">
              <div class="panel-title">🏨 دليل فنادق شرم الشيخ ومواعيد التحرك (Hotels & Pickup Windows)</div>
              <div style="display:flex;gap:8px;flex-wrap:wrap">
                <input class="inp" style="width:220px" id="hotelSearch" placeholder="🔍 بحث باسم الفندق أو المنطقة..." oninput="renderHotels()">
                <button type="button" class="btn btn-gold" onclick="openHotelModal(null)">➕ إضافة فندق جديد</button>
              </div>
            </div>
            <div class="tbl-wrap">
              <table class="tbl">
                <thead>
                  <tr>
                    <th>الكود</th>
                    <th>اسم الفندق</th>
                    <th>المنطقة (Zone)</th>
                    <th>موعد الباص (Pickup)</th>
                    <th>المسافة</th>
                    <th>داخل الفرع</th>
                    <th>تحكم</th>
                  </tr>
                </thead>
                <tbody id="hotelsTbody"></tbody>
              </table>
            </div>
          </div>
        </section>

        <!-- SECTION 7: FLEET VESSELS & COMPANY BRANCHES -->
        <section id="sec-fleet" class="adm-sec hidden">
          <div class="panel">
            <div class="panel-head">
              <div class="panel-title">🛥️ أسطول اليخوت واللنشات السريعة (Vessels & Speedboats)</div>
              <button type="button" class="btn btn-gold" onclick="openVesselModal(null)">➕ إضافة يخت / لنش</button>
            </div>
            <div class="tbl-wrap">
              <table class="tbl">
                <thead>
                  <tr>
                    <th>الكود</th>
                    <th>الاسم</th>
                    <th>النوع</th>
                    <th>السعة القصوى</th>
                    <th>الشريك / الملكية (قيراط)</th>
                    <th>الإيجار الشهري الثابت</th>
                    <th>الحالة</th>
                    <th>تعديل</th>
                  </tr>
                </thead>
                <tbody id="vesselsTbody"></tbody>
              </table>
            </div>
          </div>

          <div class="panel">
            <div class="panel-head">
              <div class="panel-title">🏢 فروع ومواقع الشركة (Branches)</div>
              <button type="button" class="btn btn-primary" onclick="openBranchModal(null)">➕ إضافة فرع</button>
            </div>
            <div class="tbl-wrap">
              <table class="tbl">
                <thead>
                  <tr>
                    <th>كود الفرع</th>
                    <th>الاسم (EN / AR)</th>
                    <th>الموقع</th>
                    <th>الحالة</th>
                    <th>تعديل</th>
                  </tr>
                </thead>
                <tbody id="branchesTbody"></tbody>
              </table>
            </div>
          </div>
        </section>

        <!-- SECTION 8: STAFF, SELLERS, PASSWORDS & COMMISSIONS -->
        <section id="sec-users" class="adm-sec hidden">
          <div class="panel" id="usersPanel">
            <div class="panel-head">
              <div class="panel-title">👥 حسابات الموظفين والبائعين وكلمات المرور ونسب العمولات</div>
              <div style="display:flex;gap:8px;flex-wrap:wrap">
                <select class="inp" style="width:210px" id="userRoleFilter" onchange="renderUsers()">
                  <option value="ALL">👥 كل الموظفين والحسابات</option>
                  <option value="RES_OPS">🎫🛥️ موظفو الحجز والتشغيل (Reservation &amp; Operation)</option>
                  <option value="SELLERS">🏷️ البائعون والأونلاين فقط (Sellers)</option>
                  <option value="EXEC_FIN">👑 الملاك والمحاسبة والخزينة</option>
                  <option value="OPS_CREW">🛥️ التشغيل والسقالة والطاقم</option>
                </select>
                <input class="inp" style="width:210px" id="userSearch" placeholder="🔍 بحث بالاسم أو الحساب..." oninput="renderUsers()">
                <button type="button" class="btn btn-gold" onclick="openUserModal(null)">➕ إنشاء حساب موظف / بائع</button>
              </div>
            </div>
            <div class="tbl-wrap">
              <table class="tbl">
                <thead>
                  <tr>
                    <th>Username</th>
                    <th>الاسم والمسمى الوظيفي</th>
                    <th>الدور الوظيفي</th>
                    <th>الفرع / كود المبيعات</th>
                    <th>عمولة In-Sheet / Outside</th>
                    <th>الحالة</th>
                    <th>كشف الحساب / كلمة المرور</th>
                  </tr>
                </thead>
                <tbody id="usersTbody"></tbody>
              </table>
            </div>
          </div>
        </section>

        <!-- SECTION 9: ROLES & PERMISSIONS RBAC MATRIX -->
        <section id="sec-rbac" class="adm-sec hidden">
          <div class="panel">
            <div class="panel-head">
              <div class="panel-title">🔐 مصفوفة الأدوار والصلاحيات الأمنية (RBAC Permissions Control)</div>
              <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
                <select class="inp" style="width:260px" id="rbacRoleSelect" onchange="renderRbacMatrix()"></select>
                <button type="button" class="btn btn-primary" onclick="saveRbacPermissions()">💾 حفظ صلاحيات هذا الدور</button>
              </div>
            </div>
            <div class="perm-grid" id="rbacPermGrid"></div>
          </div>
        </section>

        <!-- SECTION 10: TARGETS, DISCOUNT CAPS & FULL 15,856-ROW VOUCHERS EXPLORER -->
        <section id="sec-reservations" class="adm-sec hidden">
          <div class="panel" id="vouchersExplorerPanel">
            <div class="panel-head">
              <div class="panel-title">🧾 شيت الحجوزات اليومي وسجل الرحلات (الحالية • القادمة • السابقة — Full Reservation Sheet & Override)</div>
              <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center">
                <button type="button" class="btn btn-sm" id="admHzBtn_all" onclick="setAdminResHorizon('all')">🗂️ الكل</button>
                <button type="button" class="btn btn-sm" id="admHzBtn_current" onclick="setAdminResHorizon('current')">🟢 الحالية (اليوم)</button>
                <button type="button" class="btn btn-sm" id="admHzBtn_future" onclick="setAdminResHorizon('future')">🔵 القادمة (المستقبلية)</button>
                <button type="button" class="btn btn-sm" id="admHzBtn_past" onclick="setAdminResHorizon('past')">⚪ السابقة (الأرشيف)</button>
                <input type="date" class="inp" style="width:148px" id="resDateFilter" onchange="if(this.value)setAdminResHorizon('day_sheet', this.value)">
                <button type="button" class="btn btn-sm btn-danger hidden" id="admBulkDeleteResBtn" onclick="adminBulkDeleteReservations()">🗑️ حذف الحجوزات المحددة (<span id="admSelResCnt">0</span>)</button>
                <button type="button" class="btn btn-sm" style="background:rgba(245,158,11,0.18);border:1px solid rgba(245,158,11,0.45);color:#fde68a" onclick="adminRunDeduplicate()">🧹 دمج الحجوزات المكررة</button>
                <button type="button" class="btn btn-sm btn-gold" onclick="exportAdminSheetCsv()">⬇️ تصدير الشيت CSV</button>
              </div>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:12px">
              <input class="inp" style="width:220px" id="resSearch" placeholder="🔍 فوتشر، عميل، فندق، رحلة، مركب، غرفة..." oninput="debouncedLoadVouchers()">
              <select class="inp" style="width:140px" id="resMonthFilter" onchange="loadVouchersPage(1)">
                <option value="ALL">📅 كل الشهور</option>
              </select>
              <select class="inp" style="width:215px" id="resStateFilter" onchange="loadVouchersPage(1)">
                <option value="ALL">كل الحالات (All)</option>
                <option value="EXECUTED">✅ منفذ (EXECUTED)</option>
                <option value="OPEN_REST">💵 عليه باقي (Open Rest)</option>
                <option value="UNVERIFIED_DEPOSIT">⚠️ عربون بدون إيصال محاسب</option>
                <option value="CANCELLED">❌ ملغي (CANCELLED)</option>
                <option value="LIVE_ONLY">⚡ حجوزات التطبيق الحية</option>
              </select>
              <select class="inp" style="width:165px" id="resSellerFilter" onchange="loadVouchersPage(1)">
                <option value="ALL">👤 كل البائعين</option>
                <option value="ONLINE_ALL">🌐 مبيعات الأونلاين الموحدة</option>
              </select>
            </div>
            <div class="kpi-grid" id="vouchersSummaryBar" style="margin-bottom:14px"></div>
            <div class="tbl-wrap">
              <table class="tbl" style="font-size:12px">
                <thead>
                  <tr>
                    <th style="width:26px"><input type="checkbox" id="admResSelAll" onchange="toggleAdminSelectAllRes(this.checked)"></th>
                    <th>Vou</th>
                    <th>التاريخ</th>
                    <th>Adl</th>
                    <th>CH</th>
                    <th>Inf</th>
                    <th>Hotel (الفندق)</th>
                    <th>Trip (الرحلة)</th>
                    <th>Room / الضيف</th>
                    <th>Nat</th>
                    <th>Pick Up</th>
                    <th>Snk</th>
                    <th>1 Intro</th>
                    <th>2 Intro</th>
                    <th>Diver</th>
                    <th>Rest (الباقي)</th>
                    <th>EXCUTER</th>
                    <th>Sales</th>
                    <th>NOTS (مدفوع/ملاحظات)</th>
                    <th>الحالة</th>
                    <th>تعديل</th>
                  </tr>
                </thead>
                <tbody id="resTbody"></tbody>
              </table>
            </div>
            <div id="vouchersPager" style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-top:12px"></div>
          </div>

          <div class="panel">
            <div class="panel-head">
              <div class="panel-title">🎯 سياسات التارجت وحدود الخصم المسموحة للبائعين (Targets & Max Discount Caps)</div>
              <button type="button" class="btn btn-gold" onclick="openTargetModal(null)">⚙️ تعديل التارجت / سقف الخصم</button>
            </div>
            <div class="tbl-wrap">
              <table class="tbl">
                <thead>
                  <tr>
                    <th>البائع / النطاق</th>
                    <th>حالة التارجت</th>
                    <th>يومي (EGP)</th>
                    <th>أسبوعي (EGP)</th>
                    <th>شهري (EGP)</th>
                    <th>الخصم مسموح؟</th>
                    <th>أقصى خصم (%) / (€)</th>
                    <th>تعديل</th>
                  </tr>
                </thead>
                <tbody id="targetsTbody"></tbody>
              </table>
            </div>
          </div>
        </section>

        <!-- SECTION 11: ONLINE SALES & WEBSITE LEADS HUB -->
        <section id="sec-online" class="adm-sec hidden">
          <div class="panel">
            <div class="panel-head">
              <div class="panel-title">🌐 تفاصيل مبيعات الموقع الإلكتروني ومنصات الأونلاين الموحدة (@website.online)</div>
              <div style="display:flex;gap:8px;flex-wrap:wrap">
                <button type="button" class="btn btn-sm" onclick="openEntityDossierModal('SALES_REP','website.online')">📒 كشف الحساب المالي للأونلاين</button>
                <button type="button" class="btn btn-sm btn-primary" onclick="loadOnlineHub(true)">🔄 تحديث مبيعات الأونلاين</button>
              </div>
            </div>
            <div class="kpi-grid" id="onlineHubKpis"></div>
            <div id="onlineHubChannels" class="grid-3" style="margin-bottom:16px"></div>
            <h3 style="font-size:14.5px;margin-bottom:8px;color:#7dd3fc">✅ الحجوزات والمبيعات المؤكدة من الموقع ومنصات الأونلاين</h3>
            <div class="tbl-wrap">
              <table class="tbl">
                <thead>
                  <tr>
                    <th>الفوتشر</th>
                    <th>التاريخ</th>
                    <th>العميل / الجنسية</th>
                    <th>الرحلة (Pax)</th>
                    <th>المنصة (Hub)</th>
                    <th>الإيراد (EGP)</th>
                    <th>المتبقي</th>
                    <th>التفاصيل</th>
                  </tr>
                </thead>
                <tbody id="onlineConfirmedTbody"></tbody>
              </table>
            </div>
          </div>
        </section>

        <!-- SECTION 12: VERIFIED CLUB GUESTS & EMAIL VAULT -->
        <section id="sec-guests" class="adm-sec hidden">
          <div class="panel">
            <div class="panel-head">
              <div class="panel-title">🌟 حسابات العملاء الفعليين وسجل إرسال بيانات الدخول بالتفصيل (Verified Club Guests)</div>
              <div style="display:flex;gap:8px;flex-wrap:wrap">
                <input class="inp" style="width:220px" id="guestSearch" placeholder="🔍 بحث باسم العميل أو الإيميل..." oninput="renderGuestsVault()">
                <a href="/handlers/erp_api.php?action=export_marketing_guests_csv" class="btn btn-green">⬇️ تصدير العملاء (CSV)</a>
              </div>
            </div>
            <div class="kpi-grid" id="guestsKpis"></div>
            <div class="tbl-wrap">
              <table class="tbl">
                <thead>
                  <tr>
                    <th>حساب العميل</th>
                    <th>اسم الضيف والهاتف</th>
                    <th>البريد الإلكتروني</th>
                    <th>الفندق / الغرفة</th>
                    <th>البائع المحيل</th>
                    <th>آخر رحلة وحالة الحجز</th>
                    <th>إيميل الدخول</th>
                    <th>تحكم</th>
                  </tr>
                </thead>
                <tbody id="guestsTbody"></tbody>
              </table>
            </div>
          </div>
        </section>

        <!-- SECTION 13: FULL SECURITY AUDIT LOGS -->
        <section id="sec-audits" class="adm-sec hidden">
          <div class="panel">
            <div class="panel-head">
              <div class="panel-title">🛡️ سجل المراجعة والأمان الكامل (Full Security & Operations Audit Trail)</div>
              <input class="inp" style="width:250px" id="auditSearch" placeholder="🔍 بحث بالمستخدم أو الحركة أو الكود..." oninput="renderAuditsFull()">
            </div>
            <div class="tbl-wrap">
              <table class="tbl">
                <thead>
                  <tr>
                    <th>#</th>
                    <th>التوقيت (UTC)</th>
                    <th>المستخدم</th>
                    <th>الدور</th>
                    <th>نوع العملية</th>
                    <th>الكيان / المرجع</th>
                    <th>IP</th>
                    <th>التفاصيل</th>
                  </tr>
                </thead>
                <tbody id="auditsFullTbody"></tbody>
              </table>
            </div>
          </div>
        </section>

        <!-- SECTION 14: SQLITE DATA WAREHOUSE & TABLES INSPECTOR -->
        <section id="sec-warehouse" class="adm-sec hidden">
          <div class="panel">
            <div class="panel-head">
              <div class="panel-title">💾 تفاصيل مستودع البيانات الموحد والجداول والشيتات المستوردة (SQLite Data Warehouse)</div>
              <div style="display:flex;gap:8px;flex-wrap:wrap">
                <a href="/handlers/erp_api.php?action=admin_download_sqlite_backup" class="btn btn-green">💾 تحميل نسخة احتياطية كاملة (.sqlite3)</a>
              </div>
            </div>
            <div class="kpi-grid" id="warehouseKpis"></div>
            <div class="grid-2">
              <div>
                <h3 style="font-size:14.5px;margin-bottom:10px;color:#7dd3fc">📊 الجداول الحية في قاعدة البيانات وعدد السجلات</h3>
                <div class="tbl-wrap">
                  <table class="tbl">
                    <thead>
                      <tr>
                        <th>اسم الجدول (SQLite Table)</th>
                        <th>الوصف</th>
                        <th>عدد السجلات</th>
                      </tr>
                    </thead>
                    <tbody id="whTablesTbody"></tbody>
                  </table>
                </div>
              </div>
              <div>
                <h3 style="font-size:14.5px;margin-bottom:10px;color:#fcd34d">📑 ملفات وشيتات الإكسيل المحاسبية المدمجة (ETL Workbooks)</h3>
                <div class="tbl-wrap">
                  <table class="tbl">
                    <thead>
                      <tr>
                        <th>الملف / الشيت</th>
                        <th>التصنيف</th>
                        <th>الصفوف</th>
                        <th>الحالة</th>
                      </tr>
                    </thead>
                    <tbody id="whWorkbooksTbody"></tbody>
                  </table>
                </div>
              </div>
            </div>
          </div>
        </section>
      </main>
    </div>
  </div>

  <!-- UNIVERSAL MODAL -->
  <div id="modalBackdrop" class="modal-backdrop hidden" onclick="if(event.target===this)closeModal()">
    <div class="modal-box">
      <div class="panel-head">
        <div class="panel-title" id="modalTitle">Edit</div>
        <button type="button" class="btn btn-sm btn-danger" onclick="closeModal()">✕</button>
      </div>
      <div id="modalBody"></div>
    </div>
  </div>

  <div id="toastBox" class="hidden"></div>

<script>
const API_URL = '/handlers/erp_api.php';
let CSRF_TOKEN = <?= json_encode($csrfToken) ?>;
let LANG = localStorage.getItem('sc_admin_lang') || 'ar';
let STATE = null;

const I18N = {
  ar: {
    portal_badge: '🛡️ بوابة التحكم المركزية للإدارة العليا',
    login_title: 'Sea College — لوحة التحكم الخلفية الشاملة',
    login_sub: 'تحكم كامل في التطبيق، الأسعار، التكاليف، الفنادق، اليخوت، الموظفين والصلاحيات',
    sign_in: '🔐 دخول لوحة التحكم الشاملة',
    nav_overview: 'نظرة عامة وتطبيق APK',
    nav_settings: 'إعدادات التطبيق والإعلانات',
    nav_fx: 'أسعار صرف العملات (FX)',
    nav_trips: 'الرحلات والأسعار والكتالوج',
    nav_suppliers: 'الموردون وتكاليف السفاري',
    nav_hotels: 'الفنادق ومواعيد التحرك',
    nav_fleet: 'اليخوت واللنشات والفروع',
    nav_users: 'الموظفون والبائعون والعمولات',
    nav_rbac: 'الأدوار ومصفوفة الصلاحيات',
    nav_res: 'الفوتشرات والتارجت والخصومات',
    nav_online: 'مبيعات الموقع والأونلاين',
    nav_guests: 'حسابات العملاء المعتمدين',
    nav_audits: 'سجل المراجعة والأمان',
    nav_warehouse: 'قاعدة البيانات والجداول',
    switch_to_app: '📱 فتح تطبيق التشغيل (/app)',
    refresh: 'تحديث',
    logout: 'خروج'
  },
  en: {
    portal_badge: '🛡️ Executive Master Backend Control Portal',
    login_title: 'Sea College — Master Backend Control Portal',
    login_sub: 'Edit & control everything in the app: trips, prices, Safari costs, hotels, fleet, staff & RBAC',
    sign_in: '🔐 Sign In to Backend Portal',
    nav_overview: 'Overview, APK & Backups',
    nav_settings: 'App Settings & Banners',
    nav_fx: 'Live Currency FX Rates',
    nav_trips: 'Trips, Courses & Prices',
    nav_suppliers: 'Suppliers & Safari Costs',
    nav_hotels: 'Hotels & Pickup Zones',
    nav_fleet: 'Fleet Vessels & Branches',
    nav_users: 'Staff, Sellers & Passwords',
    nav_rbac: 'Roles & Permissions RBAC',
    nav_res: 'Vouchers, Targets & Caps',
    nav_online: 'Website & Online Sales',
    nav_guests: 'Verified Club Guests',
    nav_audits: 'Security Audit Logs',
    nav_warehouse: 'Warehouse & SQLite Tables',
    switch_to_app: '📱 Open Operations App (/app)',
    refresh: 'Refresh',
    logout: 'Logout'
  }
};

let ONLINE_HUB_DATA = null;
let GUESTS_VAULT_DATA = null;
let VOUCHERS_CACHE = [];
let _voucherTimer = null;

function esc(s) {
  return String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}

function toast(msg, isErr = false) {
  const el = document.getElementById('toastBox');
  el.textContent = msg;
  el.style.background = isErr ? '#dc2626' : '#059669';
  el.classList.remove('hidden');
  clearTimeout(window._toastTimer);
  window._toastTimer = setTimeout(() => el.classList.add('hidden'), 3400);
}

function applyLang() {
  const html = document.getElementById('adminHtml');
  html.lang = LANG;
  html.dir = LANG === 'ar' ? 'rtl' : 'ltr';
  document.getElementById('langLabel').textContent = LANG === 'ar' ? 'English' : 'العربية';
  const dict = I18N[LANG] || I18N.ar;
  document.querySelectorAll('[data-i18n]').forEach(el => {
    const k = el.getAttribute('data-i18n');
    if (dict[k]) el.textContent = dict[k];
  });
}

function toggleLang() {
  LANG = LANG === 'ar' ? 'en' : 'ar';
  localStorage.setItem('sc_admin_lang', LANG);
  applyLang();
  if (STATE) renderAll();
}

async function apiGet(action, params = {}) {
  const qs = new URLSearchParams({ action, portal: 'admin', ...params });
  const res = await fetch(`${API_URL}?${qs.toString()}`, {
    credentials: 'same-origin',
    headers: { 'X-ERP-Portal': 'admin' }
  });
  const data = await res.json().catch(() => ({ ok: false, error: 'Invalid response' }));
  if (data.csrf_token) CSRF_TOKEN = data.csrf_token;
  return { status: res.status, data };
}

async function apiPost(action, payload = {}) {
  const res = await fetch(API_URL, {
    method: 'POST',
    credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF_TOKEN, 'X-ERP-Portal': 'admin' },
    body: JSON.stringify({ action, portal: 'admin', csrf_token: CSRF_TOKEN, ...payload })
  });
  const data = await res.json().catch(() => ({ ok: false, error: 'Invalid JSON response' }));
  if (data.csrf_token) CSRF_TOKEN = data.csrf_token;
  if (!res.ok || !data.ok) {
    throw new Error(data.error || `HTTP ${res.status}`);
  }
  return data;
}

async function checkBootSession() {
  applyLang();
  const { data } = await apiGet('me');
  if (!data.authenticated) {
    document.getElementById('authScreen').classList.remove('hidden');
    document.getElementById('portalShell').classList.add('hidden');
    return;
  }
  const isOwner = String(data.user?.role_code || '').toUpperCase() === 'OWNER_ADMIN';
  if (!isOwner) {
    document.getElementById('loginForm').classList.add('hidden');
    document.getElementById('rbacDeniedBox').classList.remove('hidden');
    document.getElementById('authScreen').classList.remove('hidden');
    return;
  }
  await enterPortal();
}

async function submitAdminLogin(ev) {
  ev.preventDefault();
  const errEl = document.getElementById('loginErr');
  errEl.classList.add('hidden');
  try {
    const data = await apiPost('login', {
      username: document.getElementById('loginUser').value.trim(),
      password: document.getElementById('loginPass').value
    });
    if (String(data.user?.role_code || '').toUpperCase() !== 'OWNER_ADMIN') {
      document.getElementById('loginForm').classList.add('hidden');
      document.getElementById('rbacDeniedBox').classList.remove('hidden');
      return;
    }
    await enterPortal();
  } catch (e) {
    errEl.textContent = e.message;
    errEl.classList.remove('hidden');
  }
}

async function doLogout() {
  try { await fetch(`${API_URL}?action=logout&portal=admin`, { credentials: 'same-origin', headers: { 'X-ERP-Portal': 'admin' } }); } catch (_) {}
  window.location.reload();
}

async function enterPortal() {
  document.getElementById('authScreen').classList.add('hidden');
  document.getElementById('portalShell').classList.remove('hidden');
  await loadPortalData(false);
}

async function loadPortalData(showToast) {
  const { status, data } = await apiGet('admin_control_portal');
  if (status !== 200 || !data.ok) {
    toast(data.error || 'Failed to load portal data', true);
    return;
  }
  STATE = data;
  VOUCHERS_CACHE = data.recent_vouchers || [];
  const u = data.current_user || {};
  document.getElementById('activeAdminName').textContent = LANG === 'ar' ? (u.display_name_ar || u.display_name_en) : u.display_name_en;
  document.getElementById('activeAdminRole').textContent = `@${u.username} · ${u.role_code}`;
  renderAll();
  if (showToast) toast(LANG === 'ar' ? '✅ تم تحديث جميع البيانات الحية' : '✅ Live data refreshed');
}

function flashPanel(panelId) {
  const el = document.getElementById(panelId);
  if (!el) return;
  el.scrollIntoView({ behavior: 'smooth', block: 'start' });
  el.classList.remove('panel-flash');
  void el.offsetWidth;
  el.classList.add('panel-flash');
}

function switchSec(sec) {
  document.querySelectorAll('.adm-sec').forEach(s => s.classList.add('hidden'));
  const target = document.getElementById(`sec-${sec}`);
  if (target) target.classList.remove('hidden');
  document.querySelectorAll('.nav-btn').forEach(b => b.classList.toggle('active', b.dataset.sec === sec));
  document.getElementById('sidebar').classList.remove('open');
  window.scrollTo({ top: 0, behavior: 'smooth' });
  if (sec === 'reservations' && !window._vouchersLoadedOnce) {
    loadVouchersPage(1);
  }
}

async function openKpiDetail(key) {
  if (key === 'staff') {
    const rf = document.getElementById('userRoleFilter');
    const us = document.getElementById('userSearch');
    if (rf) rf.value = 'ALL';
    if (us) us.value = '';
    renderUsers();
    switchSec('users');
    flashPanel('usersPanel');
  } else if (key === 'sellers') {
    const rf = document.getElementById('userRoleFilter');
    const us = document.getElementById('userSearch');
    if (rf) rf.value = 'SELLERS';
    if (us) us.value = '';
    renderUsers();
    switchSec('users');
    flashPanel('usersPanel');
  } else if (key === 'trips') {
    const ts = document.getElementById('tripSearch');
    if (ts) ts.value = '';
    renderTrips();
    switchSec('trips');
  } else if (key === 'suppliers') {
    switchSec('suppliers');
    setTimeout(() => flashPanel('suppliersPanel'), 60);
  } else if (key === 'costs') {
    const cs = document.getElementById('costSearch');
    if (cs) cs.value = '';
    renderCostItems();
    switchSec('suppliers');
    setTimeout(() => flashPanel('costMatrixPanel'), 80);
  } else if (key === 'hotels') {
    const hs = document.getElementById('hotelSearch');
    if (hs) hs.value = '';
    renderHotels();
    switchSec('hotels');
  } else if (key === 'fleet') {
    switchSec('fleet');
  } else if (key === 'vouchers') {
    const rs = document.getElementById('resSearch');
    const rm = document.getElementById('resMonthFilter');
    const rst = document.getElementById('resStateFilter');
    const rsl = document.getElementById('resSellerFilter');
    if (rs) rs.value = '';
    if (rm) rm.value = 'ALL';
    if (rst) rst.value = 'ALL';
    if (rsl) rsl.value = 'ALL';
    switchSec('reservations');
    await loadVouchersPage(1);
    flashPanel('vouchersExplorerPanel');
  } else if (key === 'online') {
    switchSec('online');
    await loadOnlineHub(false);
  } else if (key === 'guests') {
    switchSec('guests');
    await loadGuestsVault(false);
  } else if (key === 'audits') {
    const as = document.getElementById('auditSearch');
    if (as) as.value = '';
    renderAuditsFull();
    switchSec('audits');
  } else if (key === 'warehouse') {
    renderWarehouse();
    switchSec('warehouse');
  }
}

function renderAll() {
  if (!STATE) return;
  const k = STATE.system_kpis || {};
  document.getElementById('cntTrips').textContent = (STATE.master_trips || []).length;
  document.getElementById('cntSup').textContent = (STATE.suppliers || []).length;
  document.getElementById('cntHotels').textContent = (STATE.hotels || []).length;
  document.getElementById('cntVessels').textContent = (STATE.vessels || []).length;
  document.getElementById('cntUsers').textContent = (STATE.users || []).length;
  document.getElementById('cntVouchers').textContent = Number(k.reservations_count || 0).toLocaleString();
  document.getElementById('cntOnline').textContent = k.online_sales_count || 0;
  document.getElementById('cntGuests').textContent = k.guest_accounts_count || 0;
  document.getElementById('cntAudits').textContent = k.audit_logs_count || 0;

  const ctaTxt = LANG === 'ar' ? 'فتح التفاصيل الكاملة ↗' : 'Open Full Details ↗';
  const kpiList = [
    ['staff',     '👥 الموظفون النشطون / Staff', k.active_users_count],
    ['sellers',   '🏷️ البائعون والأونلاين / Sellers', k.sellers_count],
    ['trips',     '🤿 الرحلات النشطة / Active Trips', `${k.active_trips_count} / ${k.trips_count}`],
    ['suppliers', '🤝 الموردون / Suppliers', k.suppliers_count],
    ['costs',     '🏜️ بنود التكلفة / Cost Items', k.cost_items_count],
    ['hotels',    '🏨 الفنادق / Sharm Hotels', k.hotels_count],
    ['fleet',     '🛥️ اليخوت واللنشات / Fleet', k.vessels_count],
    ['vouchers',  '🧾 إجمالي الفوتشرات / Vouchers', Number(k.reservations_count || 0).toLocaleString()],
    ['online',    '🌐 مبيعات الأونلاين / Online', k.online_sales_count],
    ['guests',    '🌟 حسابات العملاء / Club Guests', k.guest_accounts_count],
    ['audits',    '🛡️ سجل المراجعة / Audit Logs', Number(k.audit_logs_count || 0).toLocaleString()],
    ['warehouse', '💾 حجم الداتا / Warehouse MB', `${k.db_size_mb} MB`]
  ];
  document.getElementById('overviewKpis').innerHTML = kpiList.map(([key, l, v]) => `
    <button type="button" class="kpi-card kpi-btn" onclick="openKpiDetail('${key}')">
      <div>
        <div class="kpi-lbl">${esc(l)}</div>
        <div class="kpi-val">${esc(v)}</div>
      </div>
      <div class="kpi-cta">${esc(ctaTxt)}</div>
    </button>
  `).join('');

  document.getElementById('apkMetaLine').textContent =
    `Package: ${k.apk_package} · Size: ${k.apk_size_kb} KB · SHA-256: ${(k.apk_sha256 || '').slice(0, 16)}…`;

  const qrEl = document.getElementById('apkQrCanvas');
  if (qrEl && window.SCQR && typeof window.SCQR.toSvg === 'function') {
    const apkUrl = k.apk_download_url || 'https://seacollegediveclub.com/downloads/sea-college-erp.apk';
    qrEl.innerHTML = window.SCQR.toSvg(apkUrl, { size: 128 });
  }

  document.getElementById('overviewAudits').innerHTML = (STATE.recent_audits || []).slice(0, 20).map((a, idx) => `
    <button type="button" onclick="openAuditJsonModal(${idx})" style="width:100%;text-align:start;cursor:pointer;padding:7px 10px;border-radius:8px;background:rgba(7,20,38,0.7);border:1px solid rgba(255,255,255,0.08);display:flex;justify-content:space-between;gap:8px">
      <span><strong>@${esc(a.username)}</strong> · <span class="pill">${esc(a.action_type)}</span> · ${esc(a.entity_type)} #${esc(a.entity_id)}</span>
      <span style="color:var(--muted);font-size:11px">${esc((a.created_at || '').slice(0, 16).replace('T', ' '))} ↗</span>
    </button>
  `).join('');

  // Settings
  const st = STATE.settings || {};
  Object.keys(st).forEach(key => {
    const inp = document.getElementById(`set_${key}`);
    if (inp) inp.value = st[key];
  });

  // FX
  (STATE.fx_rates_rows || []).forEach(r => {
    const inp = document.getElementById(`fx_${r.currency}`);
    if (inp) inp.value = r.rate_to_egp;
  });
  updateFxPreview();

  renderTrips();
  renderSuppliers();
  renderCostItems();
  renderHotels();
  renderVesselsAndBranches();
  renderUsers();
  populateRbacDropdown();
  renderTargets();
  populateVoucherSellerDropdown();
  renderVoucherRows(VOUCHERS_CACHE);
  renderAuditsFull();
  renderWarehouse();
}

function copyApkLink() {
  const url = (STATE?.system_kpis?.apk_download_url) || 'https://seacollegediveclub.com/downloads/sea-college-erp.apk';
  navigator.clipboard?.writeText(url);
  toast('📋 تم نسخ رابط تحميل APK بنجاح!');
}

async function saveSettings() {
  const keys = [
    'app_name_en','app_name_ar','official_whatsapp','official_email',
    'apk_version','apk_download_url','apk_banner_enabled',
    'guest_auto_account_enabled','guest_auto_email_enabled',
    'global_announcement_en','global_announcement_ar'
  ];
  const settings = {};
  keys.forEach(k => { const el = document.getElementById(`set_${k}`); if (el) settings[k] = el.value; });
  try {
    await apiPost('admin_save_settings', { settings });
    toast('✅ تم حفظ إعدادات التطبيق بنجاح');
    await loadPortalData(false);
  } catch (e) { toast(e.message, true); }
}

function updateFxPreview() {
  ['EUR','USD','GBP'].forEach(c => {
    const v = parseFloat(document.getElementById(`fx_${c}`)?.value || 0);
    const el = document.getElementById(`prev_${c}`);
    if (el && v > 0) el.textContent = `100 ${c} = ${Math.round(v * 100).toLocaleString()} EGP`;
  });
}

async function saveFxRates() {
  try {
    await apiPost('admin_save_fx_rates', {
      EUR: parseFloat(document.getElementById('fx_EUR').value),
      USD: parseFloat(document.getElementById('fx_USD').value),
      GBP: parseFloat(document.getElementById('fx_GBP').value)
    });
    toast('💱 تم تحديث أسعار صرف العملات في كامل المنظومة!');
    await loadPortalData(false);
  } catch (e) { toast(e.message, true); }
}

/* ---------------- TRIPS CRUD + INDIVIDUAL & BULK DELETE ---------------- */
let ADM_SELECTED_TRIPS = {};

function syncAdminTripsBulkBar() {
  const codes = Object.keys(ADM_SELECTED_TRIPS).filter(k => ADM_SELECTED_TRIPS[k]);
  const btn = document.getElementById('admBulkDeleteTripsBtn');
  const cnt = document.getElementById('admSelTripsCnt');
  if (cnt) cnt.textContent = String(codes.length);
  if (btn) btn.classList.toggle('hidden', codes.length === 0);
}

function toggleAdminTripCheck(code, checked) {
  if (checked) ADM_SELECTED_TRIPS[code] = true;
  else delete ADM_SELECTED_TRIPS[code];
  syncAdminTripsBulkBar();
}

function toggleAdminSelectAllTrips(checked) {
  document.querySelectorAll('.adm-trip-chk').forEach(chk => {
    chk.checked = checked;
    if (checked) ADM_SELECTED_TRIPS[chk.value] = true;
    else delete ADM_SELECTED_TRIPS[chk.value];
  });
  syncAdminTripsBulkBar();
}

async function adminDeleteSingleTrip(trip_code) {
  if (!confirm(`🗑️ هل تريد حذف هذه الرحلة (${trip_code}) من الكتالوج؟`)) return;
  try {
    await apiPost('delete_trips', { trip_codes: [trip_code] });
    delete ADM_SELECTED_TRIPS[trip_code];
    closeModal();
    toast(`🗑️ تم حذف الرحلة (${trip_code})`);
    await loadPortalData(false);
  } catch (e) { toast(e.message, true); }
}

async function adminBulkDeleteTrips() {
  const codes = Object.keys(ADM_SELECTED_TRIPS).filter(k => ADM_SELECTED_TRIPS[k]);
  if (!codes.length) return;
  if (!confirm(`🗑️ هل تريد حذف (${codes.length}) رحلة محددة دفعة واحدة؟`)) return;
  try {
    const res = await apiPost('delete_trips', { trip_codes: codes });
    ADM_SELECTED_TRIPS = {};
    const sa = document.getElementById('admTripSelAll');
    if (sa) sa.checked = false;
    syncAdminTripsBulkBar();
    toast(`🗑️ تم حذف ${res.deleted_count || codes.length} رحلة بنجاح`);
    await loadPortalData(false);
  } catch (e) { toast(e.message, true); }
}

function renderTrips() {
  const q = (document.getElementById('tripSearch')?.value || '').trim().toLowerCase();
  const rows = (STATE.master_trips || []).filter(t =>
    !q || `${t.trip_code} ${t.unified_name_en} ${t.unified_name_ar} ${t.category_code} ${t.supplier_code}`.toLowerCase().includes(q)
  );
  document.getElementById('tripsTbody').innerHTML = rows.map(t => {
    const act = Number(t.is_active ?? 1) === 1;
    const isChk = Boolean(ADM_SELECTED_TRIPS[t.trip_code]);
    return `<tr>
      <td><input type="checkbox" class="adm-trip-chk" value="${esc(t.trip_code)}" ${isChk ? 'checked' : ''} onchange='toggleAdminTripCheck(${JSON.stringify(t.trip_code)}, this.checked)'></td>
      <td><code>${esc(t.trip_code)}</code> ${Number(t.is_custom_trip) ? '<span class="pill pill-gold">Custom</span>' : ''}</td>
      <td><strong>${esc(t.unified_name_en)}</strong><div style="font-size:11.5px;color:var(--muted)">${esc(t.unified_name_ar)}</div></td>
      <td><span class="pill">${esc(t.category_code)}</span><div style="font-size:11px;color:var(--muted)">${esc(t.supplier_code)}</div></td>
      <td><span class="pill">${esc(t.sale_mode)}</span> (${Math.round((t.comm_rate||0.1)*100)}%)</td>
      <td><strong>€${Number(t.adult_sell_eur).toFixed(0)}</strong> / €${Number(t.child_sell_eur).toFixed(0)}</td>
      <td>${Number(t.adult_cost_egp).toLocaleString()} / ${Number(t.child_cost_egp).toLocaleString()} ج.م</td>
      <td><span class="pill ${act ? 'pill-ok' : 'pill-off'}">${act ? 'نشط' : 'مخفي'}</span></td>
      <td style="display:flex;gap:5px;flex-wrap:wrap">
        <button class="btn btn-sm" onclick='openTripModal(${JSON.stringify(t.trip_code)})'>✏️ تعديل</button>
        <button class="btn btn-sm ${act ? 'btn-gold' : 'btn-green'}" onclick='toggleTripActive(${JSON.stringify(t.trip_code)}, ${act ? 0 : 1})'>${act ? 'إخفاء' : 'تفعيل'}</button>
        <button class="btn btn-sm btn-danger" onclick='adminDeleteSingleTrip(${JSON.stringify(t.trip_code)})'>🗑️ حذف</button>
      </td>
    </tr>`;
  }).join('');
  syncAdminTripsBulkBar();
}

async function toggleTripActive(trip_code, is_active) {
  try {
    await apiPost('admin_save_master_trip', { op: 'toggle_active', trip_code, is_active });
    toast('✅ تم تحديث حالة الرحلة');
    await loadPortalData(false);
  } catch (e) { toast(e.message, true); }
}

function openTripModal(code) {
  const t = code ? (STATE.master_trips || []).find(x => x.trip_code === code) : null;
  openModal(t ? `✏️ تعديل رحلة: ${t.unified_name_en}` : '➕ إضافة رحلة / برنامج جديد للتطبيق', `
    <form onsubmit="submitTripModal(event)" style="display:grid;gap:12px">
      <div class="grid-2">
        <div><label class="lbl">كود الرحلة (Trip Code)</label><input class="inp" id="m_trip_code" required value="${esc(t?.trip_code || '')}" ${t ? 'readonly' : ''} placeholder="vip-sunset-yacht"></div>
        <div><label class="lbl">التصنيف (Category)</label><input class="inp" id="m_cat" value="${esc(t?.category_code || 'EXCURSIONS')}"></div>
        <div><label class="lbl">الاسم بالإنجليزية (English Name)</label><input class="inp" id="m_name_en" required value="${esc(t?.unified_name_en || '')}"></div>
        <div><label class="lbl">الاسم بالعربية (Arabic Name)</label><input class="inp" id="m_name_ar" required value="${esc(t?.unified_name_ar || '')}"></div>
        <div><label class="lbl">كود المورد المنفذ (Supplier Code)</label><input class="inp" id="m_sup_code" value="${esc(t?.supplier_code || 'SEA_COLLEGE')}"></div>
        <div><label class="lbl">اسم المورد (Supplier Name)</label><input class="inp" id="m_sup_name" value="${esc(t?.supplier_name || 'Sea College Dive Club')}"></div>
        <div><label class="lbl">نظام العمولة (Sale Mode)</label>
          <select class="inp" id="m_sale_mode">
            <option value="INSHEET" ${t?.sale_mode !== 'OUT_SIDE' ? 'selected' : ''}>INSHEET (10% Gross)</option>
            <option value="OUT_SIDE" ${t?.sale_mode === 'OUT_SIDE' ? 'selected' : ''}>OUT_SIDE (25% Net Profit)</option>
          </select>
        </div>
        <div><label class="lbl">نسبة العمولة (0.10 = 10%)</label><input type="number" step="0.01" class="inp" id="m_comm" value="${esc(t?.comm_rate ?? 0.10)}"></div>
        <div><label class="lbl">سعر البيع بالغ (€ Adult EUR)</label><input type="number" step="0.5" class="inp" id="m_adl_eur" required value="${esc(t?.adult_sell_eur ?? 35)}"></div>
        <div><label class="lbl">سعر البيع طفل (€ Child EUR)</label><input type="number" step="0.5" class="inp" id="m_chd_eur" value="${esc(t?.child_sell_eur ?? 18)}"></div>
        <div><label class="lbl">تكلفة البالغ (EGP Adult Cost)</label><input type="number" step="1" class="inp" id="m_adl_cost" value="${esc(t?.adult_cost_egp ?? 0)}"></div>
        <div><label class="lbl">تكلفة الطفل (EGP Child Cost)</label><input type="number" step="1" class="inp" id="m_chd_cost" value="${esc(t?.child_cost_egp ?? 0)}"></div>
      </div>
      <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:8px">
        ${t ? `<button type="button" class="btn btn-danger" onclick='adminDeleteSingleTrip(${JSON.stringify(t.trip_code)})'>🗑️ حذف نهائي</button>` : ''}
        <button type="submit" class="btn btn-primary">💾 حفظ وتزامن مع الكتالوج</button>
      </div>
    </form>
  `);
}

async function submitTripModal(ev) {
  ev.preventDefault();
  try {
    await apiPost('admin_save_master_trip', {
      trip_code: document.getElementById('m_trip_code').value,
      category_code: document.getElementById('m_cat').value,
      unified_name_en: document.getElementById('m_name_en').value,
      unified_name_ar: document.getElementById('m_name_ar').value,
      supplier_code: document.getElementById('m_sup_code').value,
      supplier_name: document.getElementById('m_sup_name').value,
      sale_mode: document.getElementById('m_sale_mode').value,
      comm_rate: parseFloat(document.getElementById('m_comm').value),
      adult_sell_eur: parseFloat(document.getElementById('m_adl_eur').value),
      child_sell_eur: parseFloat(document.getElementById('m_chd_eur').value),
      adult_cost_egp: parseFloat(document.getElementById('m_adl_cost').value),
      child_cost_egp: parseFloat(document.getElementById('m_chd_cost').value)
    });
    closeModal();
    toast('🤿 تم حفظ الرحلة ومزامنة شاشة البائعين فوراً!');
    await loadPortalData(false);
  } catch (e) { toast(e.message, true); }
}

async function deleteCustomTrip(trip_code) {
  return adminDeleteSingleTrip(trip_code);
}

/* ---------------- SUPPLIERS & SAFARI COST MATRIX ---------------- */
function renderSuppliers() {
  document.getElementById('suppliersTbody').innerHTML = (STATE.suppliers || []).map(s => `
    <tr>
      <td><code>${esc(s.supplier_code)}</code></td>
      <td><strong>${esc(s.name_en)}</strong><div style="font-size:11.5px;color:var(--muted)">${esc(s.name_ar)}</div></td>
      <td><span class="pill">${esc(s.category_code)}</span></td>
      <td>${esc(s.contact_person || '—')} ${s.phone ? `· ${esc(s.phone)}` : ''}</td>
      <td>${esc(s.settlement_currency)}</td>
      <td><strong>${Number(s.current_balance_egp || 0).toLocaleString()} ج.م</strong></td>
      <td style="display:flex;gap:5px;flex-wrap:wrap">
        <button class="btn btn-sm btn-green" onclick='openEntityDossierModal("SUPPLIER", ${JSON.stringify(s.supplier_code)})'>📒 كشف الحساب</button>
        <button class="btn btn-sm" onclick='openSupplierModal(${JSON.stringify(s.supplier_code)})'>✏️ تعديل</button>
      </td>
    </tr>
  `).join('');
}

function openSupplierModal(code) {
  const s = code ? (STATE.suppliers || []).find(x => x.supplier_code === code) : null;
  openModal(s ? `✏️ تعديل المورد: ${s.name_en}` : '➕ إضافة مورد / وكيل منفذ جديد', `
    <form onsubmit="submitSupplierModal(event)" style="display:grid;gap:12px">
      <div class="grid-2">
        <div><label class="lbl">كود المورد (Supplier Code)</label><input class="inp" id="ms_code" value="${esc(s?.supplier_code || '')}" ${s ? 'readonly' : ''} placeholder="AP_NEW_SAFARI"></div>
        <div><label class="lbl">التصنيف</label><input class="inp" id="ms_cat" value="${esc(s?.category_code || 'DESERT_SAFARI')}"></div>
        <div><label class="lbl">الاسم بالإنجليزية</label><input class="inp" id="ms_en" required value="${esc(s?.name_en || '')}"></div>
        <div><label class="lbl">الاسم بالعربية</label><input class="inp" id="ms_ar" value="${esc(s?.name_ar || '')}"></div>
        <div><label class="lbl">مسؤول التواصل</label><input class="inp" id="ms_contact" value="${esc(s?.contact_person || '')}"></div>
        <div><label class="lbl">الهاتف / واتساب</label><input class="inp" id="ms_phone" value="${esc(s?.phone || '')}"></div>
        <div><label class="lbl">عملة التسوية</label>
          <select class="inp" id="ms_curr">
            ${['EGP','EUR','USD','GBP'].map(c => `<option value="${c}" ${s?.settlement_currency===c?'selected':''}>${c}</option>`).join('')}
          </select>
        </div>
        <div><label class="lbl">الرصيد الافتتاحي (EGP)</label><input type="number" step="1" class="inp" id="ms_open" value="${esc(s?.opening_balance_egp ?? 0)}"></div>
      </div>
      <div style="text-align:end"><button type="submit" class="btn btn-primary">💾 حفظ بيانات المورد</button></div>
    </form>
  `);
}

async function submitSupplierModal(ev) {
  ev.preventDefault();
  try {
    await apiPost('save_supplier', {
      supplier_code: document.getElementById('ms_code').value,
      category_code: document.getElementById('ms_cat').value,
      name_en: document.getElementById('ms_en').value,
      name_ar: document.getElementById('ms_ar').value,
      contact_person: document.getElementById('ms_contact').value,
      phone: document.getElementById('ms_phone').value,
      settlement_currency: document.getElementById('ms_curr').value,
      opening_balance_egp: parseFloat(document.getElementById('ms_open').value || 0)
    });
    closeModal();
    toast('🤝 تم حفظ بيانات المورد بنجاح');
    await loadPortalData(false);
  } catch (e) { toast(e.message, true); }
}

function renderCostItems() {
  const q = (document.getElementById('costSearch')?.value || '').trim().toLowerCase();
  const rows = (STATE.cost_items || []).filter(c =>
    !q || `${c.item_code} ${c.name_en} ${c.name_ar} ${c.category_group} ${c.supplier_code}`.toLowerCase().includes(q)
  );
  document.getElementById('costItemsTbody').innerHTML = rows.map(c => `
    <tr>
      <td><code>${esc(c.item_code)}</code></td>
      <td><strong>${esc(c.name_en)}</strong><div style="font-size:11.5px;color:var(--muted)">${esc(c.name_ar)}</div></td>
      <td><span class="pill">${esc(c.supplier_code)}</span></td>
      <td>${esc(c.pricing_basis)} (${c.capacity_pax} Pax)</td>
      <td>${esc(c.cost_currency)} (A:${c.adult_cost_orig} / U:${c.unit_cost_orig})</td>
      <td><strong>A:${Number(c.adult_cost_egp).toLocaleString()} · C:${Number(c.child_cost_egp).toLocaleString()} · U:${Number(c.unit_cost_egp).toLocaleString()} ج.م</strong></td>
      <td>€${Number(c.unit_sell_eur > 0 ? c.unit_sell_eur : c.adult_sell_eur).toFixed(0)}</td>
      <td><button class="btn btn-sm" onclick='openCostItemModal(${JSON.stringify(c.item_code)})'>✏️ تعديل التكلفة</button></td>
    </tr>
  `).join('');
}

function openCostItemModal(code) {
  const c = code ? (STATE.cost_items || []).find(x => x.item_code === code) : null;
  openModal(c ? `✏️ تعديل تكلفة: ${c.name_en}` : '➕ إضافة بند تكلفة رحلة / سفاري جديد', `
    <form onsubmit="submitCostItemModal(event)" style="display:grid;gap:12px">
      <div class="grid-2">
        <div><label class="lbl">كود البند (Item Code)</label><input class="inp" id="mc_code" value="${esc(c?.item_code || '')}" ${c ? 'readonly' : ''} placeholder="SAF-VIP-QUAD"></div>
        <div><label class="lbl">المورد (Supplier Code)</label><input class="inp" id="mc_sup" value="${esc(c?.supplier_code || 'AP_SAFARI_BEDOUIN')}"></div>
        <div><label class="lbl">الاسم بالإنجليزية</label><input class="inp" id="mc_en" required value="${esc(c?.name_en || '')}"></div>
        <div><label class="lbl">الاسم بالعربية</label><input class="inp" id="mc_ar" value="${esc(c?.name_ar || '')}"></div>
        <div><label class="lbl">المجموعة</label><input class="inp" id="mc_grp" value="${esc(c?.category_group || 'DESERT_SAFARI')}"></div>
        <div><label class="lbl">أساس التسعير</label>
          <select class="inp" id="mc_basis">
            <option value="PER_PAX" ${c?.pricing_basis==='PER_PAX'?'selected':''}>PER_PAX (بالفرد بالغ/طفل/رضيع)</option>
            <option value="PER_VEHICLE" ${c?.pricing_basis==='PER_VEHICLE'?'selected':''}>PER_VEHICLE (بالمركبة كواد/بيتش باجي)</option>
            <option value="PER_GROUP" ${c?.pricing_basis==='PER_GROUP'?'selected':''}>PER_GROUP (للمجموعة / خاص)</option>
          </select>
        </div>
        <div><label class="lbl">عملة التكلفة</label>
          <select class="inp" id="mc_curr">
            ${['EGP','USD','EUR','GBP'].map(cr => `<option value="${cr}" ${c?.cost_currency===cr?'selected':''}>${cr}</option>`).join('')}
          </select>
        </div>
        <div><label class="lbl">سعة الأفراد للمركبة (Capacity Pax)</label><input type="number" class="inp" id="mc_cap" value="${esc(c?.capacity_pax ?? 1)}"></div>
        <div><label class="lbl">تكلفة البالغ (Adult Cost)</label><input type="number" step="0.5" class="inp" id="mc_adl" value="${esc(c?.adult_cost_orig ?? 0)}"></div>
        <div><label class="lbl">تكلفة الطفل (Child Cost)</label><input type="number" step="0.5" class="inp" id="mc_chd" value="${esc(c?.child_cost_orig ?? 0)}"></div>
        <div><label class="lbl">تكلفة الرضيع (Infant Cost)</label><input type="number" step="0.5" class="inp" id="mc_inf" value="${esc(c?.infant_cost_orig ?? 0)}"></div>
        <div><label class="lbl">تكلفة المركبة / الوحدة (Unit Cost)</label><input type="number" step="0.5" class="inp" id="mc_unit" value="${esc(c?.unit_cost_orig ?? 0)}"></div>
        <div><label class="lbl">سعر البيع بالغ (€ Adult Sell)</label><input type="number" step="0.5" class="inp" id="mc_sell_adl" value="${esc(c?.adult_sell_eur ?? 0)}"></div>
        <div><label class="lbl">سعر بيع المركبة (€ Unit Sell)</label><input type="number" step="0.5" class="inp" id="mc_sell_unit" value="${esc(c?.unit_sell_eur ?? 0)}"></div>
      </div>
      <div style="text-align:end"><button type="submit" class="btn btn-primary">💾 حفظ وتحديث التكلفة</button></div>
    </form>
  `);
}

async function submitCostItemModal(ev) {
  ev.preventDefault();
  try {
    await apiPost('save_trip_cost', {
      item_code: document.getElementById('mc_code').value,
      supplier_code: document.getElementById('mc_sup').value,
      name_en: document.getElementById('mc_en').value,
      name_ar: document.getElementById('mc_ar').value,
      category_group: document.getElementById('mc_grp').value,
      pricing_basis: document.getElementById('mc_basis').value,
      cost_currency: document.getElementById('mc_curr').value,
      capacity_pax: parseInt(document.getElementById('mc_cap').value || '1', 10),
      adult_cost_orig: parseFloat(document.getElementById('mc_adl').value || 0),
      child_cost_orig: parseFloat(document.getElementById('mc_chd').value || 0),
      infant_cost_orig: parseFloat(document.getElementById('mc_inf').value || 0),
      unit_cost_orig: parseFloat(document.getElementById('mc_unit').value || 0),
      adult_sell_eur: parseFloat(document.getElementById('mc_sell_adl').value || 0),
      unit_sell_eur: parseFloat(document.getElementById('mc_sell_unit').value || 0)
    });
    closeModal();
    toast('🏜️ تم تحديث مصفوفة التكاليف بنجاح');
    await loadPortalData(false);
  } catch (e) { toast(e.message, true); }
}

/* ---------------- HOTELS CRUD ---------------- */
function renderHotels() {
  const q = (document.getElementById('hotelSearch')?.value || '').trim().toLowerCase();
  const rows = (STATE.hotels || []).filter(h =>
    !q || `${h.code} ${h.name_en} ${h.zone_code} ${h.zone_label_en} ${h.pickup_window}`.toLowerCase().includes(q)
  );
  document.getElementById('hotelsTbody').innerHTML = rows.map(h => `
    <tr>
      <td><code>${esc(h.code)}</code></td>
      <td><strong>${esc(h.name_en)}</strong></td>
      <td><span class="pill">${esc(h.zone_label_en)}</span></td>
      <td><strong>⏰ ${esc(h.pickup_window)}</strong></td>
      <td>${esc(h.drive_duration_en)}</td>
      <td>${Number(h.is_onsite) ? '<span class="pill pill-gold">On-Site</span>' : '—'}</td>
      <td style="display:flex;gap:5px">
        <button class="btn btn-sm" onclick='openHotelModal(${JSON.stringify(h.code)})'>✏️ تعديل</button>
        <button class="btn btn-sm btn-danger" onclick='deleteHotel(${JSON.stringify(h.code)})'>🗑️</button>
      </td>
    </tr>
  `).join('');
}

function openHotelModal(code) {
  const h = code ? (STATE.hotels || []).find(x => x.code === code) : null;
  openModal(h ? `✏️ تعديل فندق: ${h.name_en}` : '➕ إضافة فندق جديد وموعد التحرك', `
    <form onsubmit="submitHotelModal(event)" style="display:grid;gap:12px">
      <div class="grid-2">
        <div><label class="lbl">كود الفندق (اختياري عند الإضافة)</label><input class="inp" id="mh_code" value="${esc(h?.code || '')}" ${h ? 'readonly' : ''}></div>
        <div><label class="lbl">اسم الفندق (Hotel Name)</label><input class="inp" id="mh_name" required value="${esc(h?.name_en || '')}"></div>
        <div><label class="lbl">المنطقة الجغرافية (Zone)</label>
          <select class="inp" id="mh_zone">
            ${['montazah','sharks_bay','nabq','naama_bay','hadaba','old_market'].map(z => `<option value="${z}" ${h?.zone_code===z?'selected':''}>${z}</option>`).join('')}
          </select>
        </div>
        <div><label class="lbl">موعد الباص (Pickup Window)</label><input class="inp" id="mh_pick" value="${esc(h?.pickup_window || '08:00–08:15')}"></div>
        <div><label class="lbl">مدة الوصول للمرسى</label><input class="inp" id="mh_drive" value="${esc(h?.drive_duration_en || '10 min')}"></div>
        <div><label class="lbl">داخل مقر فرع للشركة؟</label>
          <select class="inp" id="mh_onsite"><option value="0">لا</option><option value="1" ${Number(h?.is_onsite)?'selected':''}>نعم (On-Site Desk)</option></select>
        </div>
      </div>
      <div style="text-align:end"><button type="submit" class="btn btn-primary">💾 حفظ الفندق</button></div>
    </form>
  `);
}

async function submitHotelModal(ev) {
  ev.preventDefault();
  try {
    await apiPost('admin_save_hotel', {
      code: document.getElementById('mh_code').value,
      name_en: document.getElementById('mh_name').value,
      zone_code: document.getElementById('mh_zone').value,
      pickup_window: document.getElementById('mh_pick').value,
      drive_duration_en: document.getElementById('mh_drive').value,
      is_onsite: parseInt(document.getElementById('mh_onsite').value, 10)
    });
    closeModal();
    toast('🏨 تم حفظ الفندق وتحديث قائمة الفنادق للبائعين');
    await loadPortalData(false);
  } catch (e) { toast(e.message, true); }
}

async function deleteHotel(code) {
  try {
    await apiPost('admin_delete_hotel', { code });
    toast('🗑️ تم حذف الفندق');
    await loadPortalData(false);
  } catch (e) { toast(e.message, true); }
}

/* ---------------- FLEET VESSELS & BRANCHES ---------------- */
function renderVesselsAndBranches() {
  document.getElementById('vesselsTbody').innerHTML = (STATE.vessels || []).map(v => `
    <tr>
      <td><code>${esc(v.code)}</code></td>
      <td><strong>${esc(v.name_en)}</strong> · ${esc(v.name_ar)}</td>
      <td><span class="pill">${esc(v.vessel_type)}</span></td>
      <td>${v.max_pax} Pax</td>
      <td>${esc(v.partner_name)} (SC: ${v.sea_college_qirat}q / Partner: ${v.partner_qirat}q)</td>
      <td>${Number(v.monthly_fixed_rent_egp || 0).toLocaleString()} ج.م</td>
      <td><span class="pill ${v.status==='ACTIVE'?'pill-ok':'pill-gold'}">${esc(v.status)}</span></td>
      <td><button class="btn btn-sm" onclick='openVesselModal(${JSON.stringify(v.code)})'>✏️ تعديل</button></td>
    </tr>
  `).join('');

  document.getElementById('branchesTbody').innerHTML = (STATE.branches || []).map(b => `
    <tr>
      <td><code>${esc(b.code)}</code></td>
      <td><strong>${esc(b.name_en)}</strong> · ${esc(b.name_ar)}</td>
      <td>${esc(b.location)}</td>
      <td><span class="pill ${Number(b.is_active)?'pill-ok':'pill-off'}">${Number(b.is_active)?'نشط':'موقوف'}</span></td>
      <td><button class="btn btn-sm" onclick='openBranchModal(${JSON.stringify(b.code)})'>✏️ تعديل</button></td>
    </tr>
  `).join('');
}

function openVesselModal(code) {
  const v = code ? (STATE.vessels || []).find(x => x.code === code) : null;
  openModal(v ? `🛥️ تعديل اليخت / اللنش: ${v.name_en}` : '➕ إضافة يخت أو لنش جديد للأسطول', `
    <form onsubmit="submitVesselModal(event)" style="display:grid;gap:12px">
      <div class="grid-2">
        <div><label class="lbl">كود اليخت (Code)</label><input class="inp" id="mv_code" required value="${esc(v?.code || '')}" ${v ? 'readonly' : ''} placeholder="YACHT_NEW"></div>
        <div><label class="lbl">النوع</label>
          <select class="inp" id="mv_type">
            ${['YACHT','SPEEDBOAT','ZODIAC','CHARTER'].map(tp => `<option value="${tp}" ${v?.vessel_type===tp?'selected':''}>${tp}</option>`).join('')}
          </select>
        </div>
        <div><label class="lbl">الاسم بالإنجليزية</label><input class="inp" id="mv_en" required value="${esc(v?.name_en || '')}"></div>
        <div><label class="lbl">الاسم بالعربية</label><input class="inp" id="mv_ar" value="${esc(v?.name_ar || '')}"></div>
        <div><label class="lbl">أقصى حمولة (Max Pax)</label><input type="number" class="inp" id="mv_pax" value="${esc(v?.max_pax ?? 38)}"></div>
        <div><label class="lbl">اسم الشريك</label><input class="inp" id="mv_partner" value="${esc(v?.partner_name || 'Sea College')}"></div>
        <div><label class="lbl">حصة سي كوليدج (من 24 قيراط)</label><input type="number" class="inp" id="mv_sc_q" value="${esc(v?.sea_college_qirat ?? 24)}"></div>
        <div><label class="lbl">حصة الشريك (من 24 قيراط)</label><input type="number" class="inp" id="mv_pt_q" value="${esc(v?.partner_qirat ?? 0)}"></div>
        <div><label class="lbl">الإيجار الشهري الثابت (EGP)</label><input type="number" class="inp" id="mv_rent" value="${esc(v?.monthly_fixed_rent_egp ?? 0)}"></div>
        <div><label class="lbl">الحالة التشغيلية</label>
          <select class="inp" id="mv_status">
            ${['ACTIVE','DRYDOCK','INACTIVE'].map(st => `<option value="${st}" ${v?.status===st?'selected':''}>${st}</option>`).join('')}
          </select>
        </div>
      </div>
      <div style="text-align:end"><button type="submit" class="btn btn-primary">💾 حفظ بيانات اليخت</button></div>
    </form>
  `);
}

async function submitVesselModal(ev) {
  ev.preventDefault();
  try {
    await apiPost('admin_save_vessel', {
      code: document.getElementById('mv_code').value,
      vessel_type: document.getElementById('mv_type').value,
      name_en: document.getElementById('mv_en').value,
      name_ar: document.getElementById('mv_ar').value,
      max_pax: parseInt(document.getElementById('mv_pax').value, 10),
      partner_name: document.getElementById('mv_partner').value,
      sea_college_qirat: parseInt(document.getElementById('mv_sc_q').value, 10),
      partner_qirat: parseInt(document.getElementById('mv_pt_q').value, 10),
      monthly_fixed_rent_egp: parseFloat(document.getElementById('mv_rent').value || 0),
      status: document.getElementById('mv_status').value
    });
    closeModal();
    toast('🛥️ تم تحديث بيانات الأسطول');
    await loadPortalData(false);
  } catch (e) { toast(e.message, true); }
}

function openBranchModal(code) {
  const b = code ? (STATE.branches || []).find(x => x.code === code) : null;
  openModal(b ? `🏢 تعديل الفرع: ${b.name_en}` : '➕ إضافة فرع جديد', `
    <form onsubmit="submitBranchModal(event)" style="display:grid;gap:12px">
      <div class="grid-2">
        <div><label class="lbl">كود الفرع</label><input class="inp" id="mb_code" required value="${esc(b?.code || '')}" ${b ? 'readonly' : ''}></div>
        <div><label class="lbl">الموقع</label><input class="inp" id="mb_loc" value="${esc(b?.location || 'Sharm El Sheikh')}"></div>
        <div><label class="lbl">الاسم بالإنجليزية</label><input class="inp" id="mb_en" required value="${esc(b?.name_en || '')}"></div>
        <div><label class="lbl">الاسم بالعربية</label><input class="inp" id="mb_ar" value="${esc(b?.name_ar || '')}"></div>
        <div><label class="lbl">الحالة</label>
          <select class="inp" id="mb_act"><option value="1">نشط</option><option value="0" ${b && !Number(b.is_active)?'selected':''}>موقوف</option></select>
        </div>
      </div>
      <div style="text-align:end"><button type="submit" class="btn btn-primary">💾 حفظ الفرع</button></div>
    </form>
  `);
}

async function submitBranchModal(ev) {
  ev.preventDefault();
  try {
    await apiPost('admin_save_branch', {
      code: document.getElementById('mb_code').value,
      location: document.getElementById('mb_loc').value,
      name_en: document.getElementById('mb_en').value,
      name_ar: document.getElementById('mb_ar').value,
      is_active: parseInt(document.getElementById('mb_act').value, 10)
    });
    closeModal();
    toast('🏢 تم حفظ الفرع');
    await loadPortalData(false);
  } catch (e) { toast(e.message, true); }
}

/* ---------------- USERS, STAFF, SELLERS & PASSWORDS ---------------- */
function renderUsers() {
  const q = (document.getElementById('userSearch')?.value || '').trim().toLowerCase();
  const rf = document.getElementById('userRoleFilter')?.value || 'ALL';
  const rows = (STATE.users || []).filter(u => {
    const rc = String(u.role_code || '').toUpperCase();
    if (rf === 'RES_OPS' && !['RESERVATION_AGENT', 'OPERATION_AGENT', 'RESERVATION_OPERATION', 'OPERATIONS_MANAGER', 'TECHNICAL_MANAGER'].includes(rc)) return false;
    if (rf === 'SELLERS' && !['SALES_REP', 'ONLINE_SELLER'].includes(rc)) return false;
    if (rf === 'EXEC_FIN' && !['OWNER_ADMIN', 'GENERAL_MANAGER', 'CHIEF_ACCOUNTANT', 'ACCOUNTING_MANAGER', 'CASHIER_TREASURY', 'HR_ADMIN', 'FLEET_PARTNER'].includes(rc)) return false;
    if (rf === 'OPS_CREW' && !['RESERVATION_AGENT', 'OPERATION_AGENT', 'RESERVATION_OPERATION', 'OPERATIONS_MANAGER', 'TECHNICAL_MANAGER', 'JETTY_SUPERVISOR', 'DIVE_INSTRUCTOR', 'BOAT_CAPTAIN', 'BOAT_CAPTAIN_CREW', 'CUSTOMER_CARE'].includes(rc)) return false;
    return !q || `${u.username} ${u.display_name_en} ${u.display_name_ar} ${u.role_code} ${u.rep_scope}`.toLowerCase().includes(q);
  });
  document.getElementById('usersTbody').innerHTML = rows.map(u => {
    const act = Number(u.is_active) === 1;
    const isSeller = ['SALES_REP', 'ONLINE_SELLER'].includes(String(u.role_code || '').toUpperCase());
    const dType = isSeller ? 'SALES_REP' : 'STAFF';
    const exPerms = Array.isArray(u.extra_permissions) ? u.extra_permissions : [];
    const exBadge = exPerms.length
      ? `<div style="margin-top:3px;font-size:10.5px;color:#34d399;font-weight:800;">+ ${esc(exPerms.join(', '))}</div>`
      : '';
    return `<tr>
      <td><code>@${esc(u.username)}</code></td>
      <td><strong>${esc(u.display_name_en)}</strong><div style="font-size:11.5px;color:var(--muted)">${esc(u.display_name_ar)} · ${esc(u.job_title_en)}</div></td>
      <td><span class="pill ${u.role_code==='OWNER_ADMIN'?'pill-gold':''}">${esc(u.role_code)}</span>${exBadge}</td>
      <td>${esc(u.branch_scope)} ${u.rep_scope ? `· <code>${esc(u.rep_scope)}</code>` : ''}</td>
      <td>${Math.round((u.default_comm_insheet_pct||0)*100)}% / ${Math.round((u.default_comm_outside_pct||0)*100)}%</td>
      <td><span class="pill ${act?'pill-ok':'pill-off'}">${act?'نشط':'موقوف'}</span></td>
      <td style="display:flex;gap:5px;flex-wrap:wrap">
        <button class="btn btn-sm btn-green" onclick='openEntityDossierModal("${dType}", ${JSON.stringify(u.username)})'>📒 كشف الحساب</button>
        ${act && String(u.role_code || '').toUpperCase() !== 'GUEST_CUSTOMER' ? `<button type="button" class="btn btn-sm btn-primary" onclick='switchAndOpenAppAsUser(${JSON.stringify(u.username)})'>📱 فتح التطبيق كـ @${esc(u.username)}</button>` : ''}
        <button class="btn btn-sm" onclick='openUserModal(${JSON.stringify(u.username)})'>🔑 تعديل / كلمة المرور</button>
      </td>
    </tr>`;
  }).join('');
}

async function switchAndOpenAppAsUser(username) {
  try {
    await apiPost('admin_switch_app_user', { username });
    toast(`📱 تم التبديل إلى حساب @${username} — جاري فتح التطبيق...`);
    window.open('/app', '_blank');
  } catch (e) {
    toast(e.message, true);
  }
}

function openUserModal(username) {
  const u = username ? (STATE.users || []).find(x => x.username === username) : null;
  const rolesOpts = (STATE.roles || []).map(r => `<option value="${esc(r.role_code)}" ${u?.role_code===r.role_code?'selected':(!u && r.role_code==='DIVE_INSTRUCTOR'?'selected':'')}>${esc(r.role_code)} — ${esc(r.name_en)}</option>`).join('');
  const exPerms = Array.isArray(u?.extra_permissions) ? u.extra_permissions : [];
  const pOvr = (u && u.permission_overrides) ? u.permission_overrides : {};
  const resDelOvr = pOvr['res.delete_reservations'] || 'INHERIT_ROLE';
  const trpDelOvr = pOvr['trips.delete_catalog'] || 'INHERIT_ROLE';
  const hasResEx = exPerms.includes('res.manage_bookings');
  const hasOpsEx = exPerms.includes('ops.allocate_divers_extras');
  const curCombo = (hasResEx && hasOpsEx)
    ? 'GRANT_BOTH_RES_AND_OPS'
    : (hasResEx ? 'GRANT_RESERVATION' : (hasOpsEx ? 'GRANT_OPERATION' : 'SEPARATE_DEFAULT'));
  openModal(u ? `🔑 تحكم بحساب: @${u.username}` : '➕ إنشاء حساب موظف أو بائع جديد', `
    <form onsubmit="submitUserModal(event, ${u ? "'update'" : "'create'"})" style="display:grid;gap:12px">
      <div class="grid-2">
        <div><label class="lbl">Username</label><input class="inp" id="mu_user" required value="${esc(u?.username || '')}" ${u ? 'readonly' : ''} placeholder="ahmed.ops"></div>
        <div><label class="lbl">${u ? 'كلمة مرور جديدة (اتركها فارغة لعدم التغيير)' : 'كلمة المرور الابتدائية (6 أحرف+)'}</label>
          <input type="text" class="inp" id="mu_pass" ${u ? '' : 'required'} placeholder="${u ? 'أدخل كلمة مرور جديدة لإعادة التعيين' : 'Pass#2026'}">
        </div>
        <div><label class="lbl">الاسم بالإنجليزية</label><input class="inp" id="mu_en" required value="${esc(u?.display_name_en || '')}"></div>
        <div><label class="lbl">الاسم بالعربية</label><input class="inp" id="mu_ar" value="${esc(u?.display_name_ar || '')}"></div>
        <div><label class="lbl">المسمى الوظيفي (EN)</label><input class="inp" id="mu_ten" value="${esc(u?.job_title_en || '')}"></div>
        <div><label class="lbl">المسمى الوظيفي (AR)</label><input class="inp" id="mu_tar" value="${esc(u?.job_title_ar || '')}"></div>
        <div><label class="lbl">الدور والصلاحية (Role)</label><select class="inp" id="mu_role">${rolesOpts}</select></div>
        <div><label class="lbl">نطاق الفرع (Branch Scope)</label><input class="inp" id="mu_branch" value="${esc(u?.branch_scope || 'CYRENE')}"></div>
        <div style="grid-column:1/-1">
          <label class="lbl">تخصيص صلاحيات الحجز والتشغيل (فصل الدورين أو دمجهما لموظف واحد بدون أي بيانات مالية أو تكلفة)</label>
          <select class="inp" id="mu_role_combo">
            <option value="SEPARATE_DEFAULT" ${curCombo==='SEPARATE_DEFAULT'?'selected':''}>🔒 فصل الأدوار — استخدام صلاحيات الدور الأساسي فقط (SEPARATE_DEFAULT)</option>
            <option value="GRANT_BOTH_RES_AND_OPS" ${curCombo==='GRANT_BOTH_RES_AND_OPS'?'selected':''}>🔄 دمج صلاحيتي الحجز + التشغيل معاً لهذا الموظف (بدون تكلفة أو حسابات)</option>
            <option value="GRANT_RESERVATION" ${curCombo==='GRANT_RESERVATION'?'selected':''}>🎫 إضافة صلاحية الحجز وإدخال الفوتشرات السريعة</option>
            <option value="GRANT_OPERATION" ${curCombo==='GRANT_OPERATION'?'selected':''}>🛥️ إضافة صلاحية التشغيل وتوزيع المراكب والغواصين والإكسترا</option>
          </select>
        </div>
        <div>
          <label class="lbl">🗑️ صلاحية حذف الحجوزات (فردي / جماعي) لهذا المستخدم</label>
          <select class="inp" id="mu_res_del_ovr">
            <option value="INHERIT_ROLE" ${resDelOvr==='INHERIT_ROLE'?'selected':''}>⚙️ حسب إعداد الدور الوظيفي (Inherit Role)</option>
            <option value="ALLOW" ${resDelOvr==='ALLOW'?'selected':''}>✅ تفعيل الحذف الفردي والجماعي لهذا المستخدم (Allow)</option>
            <option value="DENY" ${resDelOvr==='DENY'?'selected':''}>🚫 إيقاف ومنع الحذف لهذا المستخدم (Deny)</option>
          </select>
        </div>
        <div>
          <label class="lbl">🗑️ صلاحية حذف الرحلات من الكتالوج لهذا المستخدم</label>
          <select class="inp" id="mu_trp_del_ovr">
            <option value="INHERIT_ROLE" ${trpDelOvr==='INHERIT_ROLE'?'selected':''}>⚙️ حسب إعداد الدور الوظيفي (Inherit Role)</option>
            <option value="ALLOW" ${trpDelOvr==='ALLOW'?'selected':''}>✅ تفعيل حذف الرحلات لهذا المستخدم (Allow)</option>
            <option value="DENY" ${trpDelOvr==='DENY'?'selected':''}>🚫 إيقاف ومنع حذف الرحلات لهذا المستخدم (Deny)</option>
          </select>
        </div>
        <div><label class="lbl">كود المبيعات في الشيت (Rep Scope)</label><input class="inp" id="mu_rep" value="${esc(u?.rep_scope || '')}" placeholder="FADY"></div>
        <div><label class="lbl">كود رابط الـ QR (Referral Slug)</label><input class="inp" id="mu_ref" value="${esc(u?.referral_code || '')}" placeholder="fady"></div>
        <div><label class="lbl">عمولة In-Sheet (0.10 = 10%)</label><input type="number" step="0.01" class="inp" id="mu_in_pct" value="${esc(u?.default_comm_insheet_pct ?? 0.10)}"></div>
        <div><label class="lbl">عمولة Outside (0.25 = 25%)</label><input type="number" step="0.01" class="inp" id="mu_out_pct" value="${esc(u?.default_comm_outside_pct ?? 0.25)}"></div>
        <div><label class="lbl">الهاتف</label><input class="inp" id="mu_phone" value="${esc(u?.phone || '')}"></div>
        <div><label class="lbl">الحالة</label>
          <select class="inp" id="mu_act"><option value="1">نشط (Active)</option><option value="0" ${u && !Number(u.is_active)?'selected':''}>موقوف (Suspended)</option></select>
        </div>
      </div>
      <div style="text-align:end"><button type="submit" class="btn btn-primary">💾 حفظ بيانات الحساب والصلاحيات</button></div>
    </form>
  `);
}

async function submitUserModal(ev, mode) {
  ev.preventDefault();
  try {
    await apiPost('admin_manage_user', {
      mode,
      username: document.getElementById('mu_user').value,
      new_password: document.getElementById('mu_pass').value,
      display_name_en: document.getElementById('mu_en').value,
      display_name_ar: document.getElementById('mu_ar').value,
      job_title_en: document.getElementById('mu_ten').value,
      job_title_ar: document.getElementById('mu_tar').value,
      role_code: document.getElementById('mu_role').value,
      role_combo: document.getElementById('mu_role_combo') ? document.getElementById('mu_role_combo').value : 'SEPARATE_DEFAULT',
      res_delete_override: document.getElementById('mu_res_del_ovr') ? document.getElementById('mu_res_del_ovr').value : 'INHERIT_ROLE',
      trips_delete_override: document.getElementById('mu_trp_del_ovr') ? document.getElementById('mu_trp_del_ovr').value : 'INHERIT_ROLE',
      branch_scope: document.getElementById('mu_branch').value,
      rep_scope: document.getElementById('mu_rep').value,
      referral_code: document.getElementById('mu_ref').value,
      default_comm_insheet_pct: parseFloat(document.getElementById('mu_in_pct').value || 0.10),
      default_comm_outside_pct: parseFloat(document.getElementById('mu_out_pct').value || 0.25),
      phone: document.getElementById('mu_phone').value,
      is_active: parseInt(document.getElementById('mu_act').value, 10)
    });
    closeModal();
    toast('👥 تم حفظ الحساب وتحديث الصلاحيات');
    await loadPortalData(false);
  } catch (e) { toast(e.message, true); }
}

/* ---------------- RBAC MATRIX ---------------- */
function populateRbacDropdown() {
  const sel = document.getElementById('rbacRoleSelect');
  const prev = sel.value;
  sel.innerHTML = (STATE.roles || []).map(r =>
    `<option value="${esc(r.role_code)}">${esc(r.role_code)} — ${esc(r.name_ar || r.name_en)}</option>`
  ).join('');
  if (prev && [...sel.options].some(o => o.value === prev)) sel.value = prev;
  renderRbacMatrix();
}

function renderRbacMatrix() {
  const rc = document.getElementById('rbacRoleSelect').value;
  const activeSet = new Set((STATE.role_permissions_map || {})[rc] || []);
  document.getElementById('rbacPermGrid').innerHTML = (STATE.permissions || []).map(p => `
    <label class="perm-item">
      <input type="checkbox" class="rbac-chk" value="${esc(p.perm_code)}" ${activeSet.has(p.perm_code) ? 'checked' : ''} ${rc==='OWNER_ADMIN' && p.perm_code==='bi.view_executive' ? 'disabled' : ''}>
      <div>
        <div style="font-weight:800;font-size:12.5px"><code>${esc(p.perm_code)}</code></div>
        <div style="font-size:11.5px;color:var(--muted)">${esc(p.description_en)}</div>
      </div>
    </label>
  `).join('');
}

async function saveRbacPermissions() {
  const role_code = document.getElementById('rbacRoleSelect').value;
  const perm_codes = [...document.querySelectorAll('.rbac-chk:checked')].map(c => c.value);
  try {
    await apiPost('admin_save_role_permissions', { role_code, perm_codes });
    toast(`🔐 تم تحديث صلاحيات الدور ${role_code}`);
    await loadPortalData(false);
  } catch (e) { toast(e.message, true); }
}

/* ---------------- TARGETS, DISCOUNTS & FULL 15,856-ROW VOUCHERS EXPLORER ---------------- */
function renderTargets() {
  document.getElementById('targetsTbody').innerHTML = (STATE.seller_targets || []).map(t => `
    <tr>
      <td><strong>${t.seller_username === '__GLOBAL__' ? '🌍 السياسة العامة لكل البائعين (__GLOBAL__)' : `@${esc(t.seller_username)}`}</strong></td>
      <td><span class="pill ${Number(t.is_target_active)?'pill-ok':'pill-off'}">${Number(t.is_target_active)?'مفعّل':'موقوف'}</span></td>
      <td>${Number(t.daily_target_egp).toLocaleString()}</td>
      <td>${Number(t.weekly_target_egp).toLocaleString()}</td>
      <td>${Number(t.monthly_target_egp).toLocaleString()}</td>
      <td><span class="pill ${Number(t.is_discount_enabled)?'pill-ok':'pill-off'}">${Number(t.is_discount_enabled)?'مسموح':'مغلق'}</span></td>
      <td><strong>${t.max_discount_pct}%</strong> / <strong>€${t.max_discount_eur}</strong></td>
      <td><button class="btn btn-sm" onclick='openTargetModal(${JSON.stringify(t.seller_username)})'>✏️ تعديل</button></td>
    </tr>
  `).join('');
}

function openTargetModal(sellerUser) {
  const t = sellerUser ? (STATE.seller_targets || []).find(x => x.seller_username === sellerUser) : null;
  openModal('🎯 ضبط التارجت وسقف الخصم المسموح', `
    <form onsubmit="submitTargetModal(event)" style="display:grid;gap:12px">
      <div class="grid-2">
        <div><label class="lbl">البائع (__GLOBAL__ للجميع أو username)</label><input class="inp" id="mt_user" required value="${esc(t?.seller_username || '__GLOBAL__')}"></div>
        <div><label class="lbl">تفعيل التارجت</label><select class="inp" id="mt_act"><option value="1">مفعّل</option><option value="0" ${t && !Number(t.is_target_active)?'selected':''}>موقوف</option></select></div>
        <div><label class="lbl">التارجت اليومي (EGP)</label><input type="number" class="inp" id="mt_d" value="${esc(t?.daily_target_egp ?? 15000)}"></div>
        <div><label class="lbl">التارجت الأسبوعي (EGP)</label><input type="number" class="inp" id="mt_w" value="${esc(t?.weekly_target_egp ?? 95000)}"></div>
        <div><label class="lbl">التارجت الشهري (EGP)</label><input type="number" class="inp" id="mt_m" value="${esc(t?.monthly_target_egp ?? 380000)}"></div>
        <div><label class="lbl">السماح بمنح خصم للعميل؟</label><select class="inp" id="mt_disc"><option value="1">مسموح ضمن السقف</option><option value="0" ${t && !Number(t.is_discount_enabled)?'selected':''}>ممنوع تماماً</option></select></div>
        <div><label class="lbl">أقصى نسبة خصم (%)</label><input type="number" step="1" class="inp" id="mt_pct" value="${esc(t?.max_discount_pct ?? 20)}"></div>
        <div><label class="lbl">أقصى قيمة خصم باليورو (€)</label><input type="number" step="1" class="inp" id="mt_eur" value="${esc(t?.max_discount_eur ?? 50)}"></div>
      </div>
      <div style="text-align:end"><button type="submit" class="btn btn-primary">💾 حفظ السياسة</button></div>
    </form>
  `);
}

async function submitTargetModal(ev) {
  ev.preventDefault();
  try {
    await apiPost('save_seller_targets', {
      seller_username: document.getElementById('mt_user').value.trim(),
      is_target_active: parseInt(document.getElementById('mt_act').value, 10),
      daily_target_egp: parseFloat(document.getElementById('mt_d').value),
      weekly_target_egp: parseFloat(document.getElementById('mt_w').value),
      monthly_target_egp: parseFloat(document.getElementById('mt_m').value),
      is_discount_enabled: parseInt(document.getElementById('mt_disc').value, 10),
      max_discount_pct: parseFloat(document.getElementById('mt_pct').value),
      max_discount_eur: parseFloat(document.getElementById('mt_eur').value)
    });
    closeModal();
    toast('🎯 تم تحديث سياسة التارجت والخصومات');
    await loadPortalData(false);
  } catch (e) { toast(e.message, true); }
}

function populateVoucherSellerDropdown() {
  const sel = document.getElementById('resSellerFilter');
  if (!sel || !STATE) return;
  const prev = sel.value || 'ALL';
  const sellers = (STATE.users || []).filter(u => ['SALES_REP', 'ONLINE_SELLER'].includes(String(u.role_code || '').toUpperCase()));
  sel.innerHTML = `<option value="ALL">👤 كل البائعين</option><option value="ONLINE_ALL">🌐 مبيعات الأونلاين الموحدة</option>`
    + sellers.map(s => `<option value="${esc(s.username)}">@${esc(s.username)} (${esc(s.rep_scope || s.display_name_en)})</option>`).join('');
  if ([...sel.options].some(o => o.value === prev)) sel.value = prev;
}

let ADMIN_RES_HORIZON = 'all';
let ADMIN_RES_DATE = '';

function setAdminResHorizon(hz, dateStr = '') {
  ADMIN_RES_HORIZON = hz || 'all';
  ADMIN_RES_DATE = dateStr || (hz === 'day_sheet' ? (document.getElementById('resDateFilter')?.value || '') : '');
  const dtInp = document.getElementById('resDateFilter');
  if (dtInp && hz !== 'day_sheet') dtInp.value = '';
  ['all', 'current', 'future', 'past'].forEach(k => {
    const b = document.getElementById('admHzBtn_' + k);
    if (b) b.classList.toggle('btn-primary', ADMIN_RES_HORIZON === k);
  });
  loadVouchersPage(1);
}

function exportAdminSheetCsv() {
  const q = (document.getElementById('resSearch')?.value || '').trim();
  const month = document.getElementById('resMonthFilter')?.value || 'ALL';
  const state = document.getElementById('resStateFilter')?.value || 'ALL';
  const seller = document.getElementById('resSellerFilter')?.value || 'ALL';
  const qs = new URLSearchParams({
    action: 'export_reservations_sheet_csv',
    horizon: ADMIN_RES_HORIZON,
    date: ADMIN_RES_DATE,
    q, month, state, seller
  }).toString();
  window.open('/handlers/erp_api.php?' + qs, '_blank', 'noopener');
}

function debouncedLoadVouchers() {
  clearTimeout(_voucherTimer);
  _voucherTimer = setTimeout(() => loadVouchersPage(1), 240);
}

async function loadVouchersPage(page = 1) {
  window._vouchersLoadedOnce = true;
  const q = (document.getElementById('resSearch')?.value || '').trim();
  const month = document.getElementById('resMonthFilter')?.value || 'ALL';
  const state = document.getElementById('resStateFilter')?.value || 'ALL';
  const seller = document.getElementById('resSellerFilter')?.value || 'ALL';
  ['all', 'current', 'future', 'past'].forEach(k => {
    const b = document.getElementById('admHzBtn_' + k);
    if (b) b.classList.toggle('btn-primary', ADMIN_RES_HORIZON === k);
  });
  const { status, data } = await apiGet('admin_vouchers_list', {
    horizon: ADMIN_RES_HORIZON,
    date: ADMIN_RES_DATE,
    q, month, state, seller, page, per_page: ADMIN_RES_HORIZON === 'day_sheet' ? 150 : 60
  });
  if (status !== 200 || !data.ok) return;

  VOUCHERS_CACHE = data.rows || [];
  const mSel = document.getElementById('resMonthFilter');
  if (mSel && mSel.options.length <= 1 && (data.available_months || []).length) {
    mSel.innerHTML = `<option value="ALL">📅 كل الشهور</option>`
      + data.available_months.map(m => `<option value="${esc(m)}" ${m===month?'selected':''}>${esc(m)}</option>`).join('');
  }

  const s = data.summary || {};
  const tl = data.timeline_summary || {};
  const sumBar = document.getElementById('vouchersSummaryBar');
  if (sumBar) {
    const unverCnt = Number(s.unverified_count || 0);
    const unverEgp = Number(s.unverified_deposit_egp || 0);
    sumBar.innerHTML = `
      <div class="kpi-card clickable" onclick="setAdminResHorizon('current')"><div class="kpi-lbl">🟢 رحلات اليوم (${esc(data.ref_today || '')})</div><div class="kpi-val">${Number(tl.cur_cnt || 0).toLocaleString()} <span style="font-size:12px;color:var(--muted)">(${Number(tl.cur_pax || 0)} PAX)</span></div></div>
      <div class="kpi-card clickable" onclick="setAdminResHorizon('future')"><div class="kpi-lbl">🔵 الرحلات القادمة (المستقبلية)</div><div class="kpi-val">${Number(tl.fut_cnt || 0).toLocaleString()} <span style="font-size:12px;color:var(--muted)">(${Number(tl.fut_pax || 0)} PAX)</span></div></div>
      <div class="kpi-card clickable" onclick="setAdminResHorizon('past')"><div class="kpi-lbl">⚪ الرحلات السابقة (${esc(tl.latest_past_date || '')})</div><div class="kpi-val">${Number(tl.past_cnt || 0).toLocaleString()} <span style="font-size:12px;color:var(--muted)">(${Number(tl.past_pax || 0).toLocaleString()} PAX)</span></div></div>
      <div class="kpi-card"><div class="kpi-lbl">PAX الفلتر (Adl/CH/Inf)</div><div class="kpi-val">${Number(s.adl||0)}+${Number(s.ch||0)}+${Number(s.inf||0)} = ${Number(s.total_pax || 0).toLocaleString()}</div></div>
      <div class="kpi-card clickable" style="${unverCnt > 0 ? 'border-color:rgba(245,158,11,0.6);background:rgba(245,158,11,0.1)' : ''}" onclick="document.getElementById('resStateFilter').value='UNVERIFIED_DEPOSIT';setAdminResHorizon('all')"><div class="kpi-lbl">🏦 مؤكد بالخزينة / ⚠️ بدون إيصال</div><div class="kpi-val" style="font-size:15px"><span style="color:#34d399">${Number(s.verified_paid_egp || 0).toLocaleString()}</span> / <span style="color:${unverCnt > 0 ? '#fbbf24' : 'var(--muted)'}">${unverEgp.toLocaleString()} (${unverCnt})</span></div></div>
      <div class="kpi-card"><div class="kpi-lbl">الإيراد / المتبقي (Rest EGP)</div><div class="kpi-val" style="font-size:16px">${Number(s.total_rev_egp || 0).toLocaleString()} / <span style="color:#fda4af">${Number(s.total_rest_egp || 0).toLocaleString()}</span></div></div>
    `;
  }

  renderVoucherRows(VOUCHERS_CACHE);

  const pager = document.getElementById('vouchersPager');
  if (pager) {
    const pg = Number(data.page || 1);
    const totPg = Number(data.total_pages || 1);
    pager.innerHTML = `
      <div style="font-size:12.5px;color:var(--muted)">صفحة <strong>${pg}</strong> من <strong>${totPg}</strong> (إجمالي ${Number(s.matched_count || 0).toLocaleString()} فوتشر — منفذ ${Number(s.executed_count || 0).toLocaleString()} / ملغي ${Number(s.cancelled_count || 0).toLocaleString()})</div>
      <div style="display:flex;gap:6px">
        <button type="button" class="btn btn-sm" ${pg <= 1 ? 'disabled' : ''} onclick="loadVouchersPage(${pg - 1})">◀ السابق</button>
        <button type="button" class="btn btn-sm" ${pg >= totPg ? 'disabled' : ''} onclick="loadVouchersPage(${pg + 1})">التالي ▶</button>
      </div>
    `;
  }
}

let ADM_SELECTED_RES = {};

function syncAdminResBulkBar() {
  const ids = Object.keys(ADM_SELECTED_RES).map(Number).filter(n => n > 0 && ADM_SELECTED_RES[n]);
  const btn = document.getElementById('admBulkDeleteResBtn');
  const cnt = document.getElementById('admSelResCnt');
  if (cnt) cnt.textContent = String(ids.length);
  if (btn) btn.classList.toggle('hidden', ids.length === 0);
}

function toggleAdminResCheck(id, checked) {
  if (checked) ADM_SELECTED_RES[Number(id)] = true;
  else delete ADM_SELECTED_RES[Number(id)];
  syncAdminResBulkBar();
}

function toggleAdminSelectAllRes(checked) {
  document.querySelectorAll('.adm-res-chk').forEach(chk => {
    chk.checked = checked;
    const id = Number(chk.value);
    if (checked && id > 0) ADM_SELECTED_RES[id] = true;
    else delete ADM_SELECTED_RES[id];
  });
  syncAdminResBulkBar();
}

async function adminDeleteSingleReservation(id, voucherNo = '') {
  if (!confirm(`🗑️ هل تريد حذف الحجز (${voucherNo || '#' + id}) نهائياً؟ سيتم تسجيل العملية في سجل المراجعة.`)) return;
  try {
    await apiPost('delete_reservations', { ids: [Number(id)] });
    delete ADM_SELECTED_RES[Number(id)];
    syncAdminResBulkBar();
    toast(`🗑️ تم حذف الحجز (${voucherNo || '#' + id})`);
    await loadVouchersPage(1);
    await loadPortalData(false);
  } catch (e) { toast(e.message, true); }
}

async function adminBulkDeleteReservations() {
  const ids = Object.keys(ADM_SELECTED_RES).map(Number).filter(n => n > 0 && ADM_SELECTED_RES[n]);
  if (!ids.length) return;
  if (!confirm(`🗑️ هل تريد حذف (${ids.length}) حجز محدد دفعة واحدة؟`)) return;
  try {
    const res = await apiPost('delete_reservations', { ids });
    ADM_SELECTED_RES = {};
    const sa = document.getElementById('admResSelAll');
    if (sa) sa.checked = false;
    syncAdminResBulkBar();
    toast(`🗑️ تم حذف ${res.deleted_count || ids.length} حجز بنجاح`);
    await loadVouchersPage(1);
    await loadPortalData(false);
  } catch (e) { toast(e.message, true); }
}

function renderVoucherRows(rows) {
  const numTd = (v) => Number(v || 0) > 0 ? `<td style="text-align:center;font-weight:800">${Number(v)}</td>` : `<td style="text-align:center;color:rgba(148,163,184,0.35)">·</td>`;
  document.getElementById('resTbody').innerHTML = (rows || []).map(r => {
    const isCancel = String(r.booking_state || '').startsWith('CANCEL');
    const isUnver = Boolean(r.is_deposit_unverified);
    const restDisp = r.rest_sheet_display || (Number(r.rest_egp_equiv || 0) > 0.5 ? `${Number(r.rest_egp_equiv).toLocaleString()} LE` : 'PAID');
    const roomGuest = (r.divers_names && r.divers_names !== r.room_no)
      ? `${r.room_no ? '#' + r.room_no + ' · ' : ''}${r.divers_names}`
      : (r.room_no || r.divers_names || '—');
    const isChk = Boolean(ADM_SELECTED_RES[Number(r.id)]);
    return `
      <tr style="${isCancel ? 'background:rgba(239,68,68,0.14)' : (isUnver ? 'background:rgba(245,158,11,0.11)' : '')}">
        <td><input type="checkbox" class="adm-res-chk" value="${Number(r.id)}" ${isChk ? 'checked' : ''} onchange="toggleAdminResCheck(${Number(r.id)}, this.checked)"></td>
        <td><code>${esc(r.voucher_no)}</code></td>
        <td style="white-space:nowrap">${esc(r.trip_date)}${r.weekday_ar ? `<div style="font-size:10px;color:var(--muted)">${esc(r.weekday_ar)}</div>` : ''}</td>
        ${numTd(r.adults)}
        ${numTd(r.children)}
        ${numTd(r.infants)}
        <td><strong>${esc(r.hotel_name || '—')}</strong></td>
        <td><strong>${esc(r.trip_name || '—')}</strong></td>
        <td>${esc(roomGuest)}</td>
        <td style="text-align:center;font-weight:700">${esc(r.nat_short || r.nationality || '—')}</td>
        <td style="text-align:center;font-weight:800;color:#fde68a;white-space:nowrap">${esc(r.pickup_time || '—')}</td>
        ${numTd(r.snork_pax)}
        ${numTd(r.intro1_pax)}
        ${numTd(r.intro2_pax)}
        ${numTd(r.dives_pax)}
        <td style="text-align:center;font-weight:800;white-space:nowrap;color:${isUnver ? '#fbbf24' : (restDisp === 'PAID' ? '#34d399' : '#fda4af')}">${esc(restDisp)}</td>
        <td style="text-align:center;font-weight:800;color:#7dd3fc">${esc(r.executor_display || r.executor || r.vessel_code || '—')}</td>
        <td style="text-align:center"><span class="pill">${esc(r.sales_display || r.sales_rep || r.seller_username || 'DIRECT')}</span></td>
        <td style="font-size:11.5px;color:${isUnver ? '#fbbf24;font-weight:800' : '#fde68a'}">${esc(r.notes_sheet_display || '—')}</td>
        <td><span class="pill ${!isCancel?'pill-ok':'pill-off'}">${esc(r.booking_state)}</span></td>
        <td style="white-space:nowrap;display:flex;gap:4px">
          ${isUnver ? `<button class="btn btn-sm btn-gold" onclick='openAdminVerifyDepositModal(${r.id})'>🏦 إيصال خزينة</button>` : ''}
          <button class="btn btn-sm btn-primary" onclick='openResModal(${r.id})'>✏️ تعديل</button>
          <button class="btn btn-sm btn-danger" onclick='adminDeleteSingleReservation(${Number(r.id)}, ${JSON.stringify(r.voucher_no || '')})'>🗑️</button>
        </td>
      </tr>
    `;
  }).join('');
  syncAdminResBulkBar();
}

function openAdminVerifyDepositModal(id) {
  const pool = [...VOUCHERS_CACHE, ...(STATE?.recent_vouchers || []), ...(ONLINE_HUB_DATA?.confirmed_sales || [])];
  const r = pool.find(x => Number(x.id) === Number(id));
  if (!r) return;
  const claimed = Math.round(Number(r.deposit_claimed_egp || r.desk_paid_egp || r.deposit_egp_equiv || 0));
  openModal(`🏦 تأكيد استلام عربون الفوتشر بالخزينة: ${r.voucher_no}`, `
    <div style="padding:10px 12px;border-radius:10px;background:rgba(245,158,11,0.12);border:1px solid rgba(245,158,11,0.4);margin-bottom:12px;font-size:12.5px">
      <div><strong>العميل:</strong> ${esc(r.divers_names || '—')} • <strong>الرحلة:</strong> ${esc(r.trip_name || '—')} (${esc(r.trip_date)})</div>
      <div><strong>البائع:</strong> ${esc(r.sales_display || r.sales_rep || '—')} • <strong>العربون المعلن بدون إيصال:</strong> <span style="color:#fde68a;font-weight:900">${claimed.toLocaleString()} ج.م</span></div>
    </div>
    <form onsubmit="submitAdminVerifyDeposit(event, ${r.id})" style="display:grid;gap:10px">
      <div>
        <label class="lbl">قرار الخزينة والمحاسبة *</label>
        <select class="inp" id="adm_dep_dec" onchange="document.getElementById('adm_dep_safe_box').style.display=this.value==='VERIFY_SAFE'?'grid':'none'">
          <option value="VERIFY_SAFE">✅ تأكيد استلام المبلغ فعلياً وإصدار إيصال خزينة (#TR-...)</option>
          <option value="REJECT_TO_REST">❌ المبلغ لم يصل للخزينة — إلغاء العربون وتحويله إلى الباقي (Rest)</option>
        </select>
      </div>
      <div id="adm_dep_safe_box" class="grid-2">
        <div><label class="lbl">الخزينة / البنك المستلم *</label>
          <select class="inp" id="adm_dep_safe">
            <option value="SAFE_CYRENE">SAFE_CYRENE (خزينة سيرين)</option>
            <option value="SAFE_JETTY">SAFE_JETTY (خزينة السقالة)</option>
            <option value="BANK_CIB">BANK_CIB (بنك CIB / إنستا باي)</option>
            <option value="BANK_QNB">BANK_QNB (بنك QNB / فيزا POS)</option>
            <option value="SAFE_MAIN">SAFE_MAIN (الخزينة الرئيسية)</option>
          </select>
        </div>
        <div><label class="lbl">طريقة الدفع *</label>
          <select class="inp" id="adm_dep_mth">
            <option value="CASH_SAFE">CASH_SAFE (نقدي)</option>
            <option value="INSTAPAY">INSTAPAY (إنستا باي)</option>
            <option value="BANK_TRANSFER">BANK_TRANSFER (تحويل بنكي)</option>
            <option value="VISA_POS">VISA_POS (ماكينة فيزا)</option>
            <option value="ONLINE_GATEWAY">ONLINE_GATEWAY (أونلاين)</option>
          </select>
        </div>
        <div><label class="lbl">المبلغ المستلم فعلياً (EGP) *</label><input type="number" step="0.01" class="inp" id="adm_dep_amt" value="${claimed > 0 ? claimed : Number(r.estimated_revenue_egp || 0)}"></div>
        <div><label class="lbl">رقم إيصال الاستلام / مرجع البنك * (إلزامي)</label><input class="inp" id="adm_dep_ref" value="${esc(r.deposit_evidence_ref || '')}" placeholder="مثال: إيصال #412 أو INSTA-8841"></div>
      </div>
      <div><label class="lbl">ملاحظات المحاسبة</label><input class="inp" id="adm_dep_notes" placeholder="تم مطابقة المبلغ وإيداعه بالخزينة"></div>
      <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:6px">
        <button type="submit" class="btn btn-gold">🏦 اعتماد قرار الخزينة وحفظ الدليل</button>
      </div>
    </form>
  `);
}

async function submitAdminVerifyDeposit(ev, id) {
  ev.preventDefault();
  const decision = document.getElementById('adm_dep_dec').value;
  const evidence_ref = document.getElementById('adm_dep_ref')?.value.trim() || '';
  if (decision === 'VERIFY_SAFE' && !evidence_ref) {
    toast('يرجى إدخال رقم إيصال الاستلام أو مرجع التحويل البنكي كدليل إلزامي', true);
    return;
  }
  try {
    const res = await apiPost('verify_reservation_deposit', {
      id,
      decision,
      safe_code: document.getElementById('adm_dep_safe')?.value || 'SAFE_CYRENE',
      payment_method: document.getElementById('adm_dep_mth')?.value || 'CASH_SAFE',
      received_amount: parseFloat(document.getElementById('adm_dep_amt')?.value || '0'),
      currency: 'EGP',
      evidence_ref,
      notes: document.getElementById('adm_dep_notes')?.value || ''
    });
    closeModal();
    toast(decision === 'REJECT_TO_REST'
      ? `⚠️ تم إلغاء العربون غير المستلم وتحويل ${Number(res.new_rest_egp||0).toLocaleString()} ج.م إلى الباقي`
      : `✅ تم إصدار إيصال الخزينة ${res.receipt_no} بنجاح!`);
    await loadVouchersPage(1);
    await loadPortal();
  } catch (err) {
    toast(err.message || 'فشل اعتماد قرار الخزينة', true);
  }
}

async function adminRunDeduplicate() {
  try {
    const res = await apiPost('deduplicate_reservations', {});
    toast(`🧹 تم فحص الحجوزات: دمج ${res.merged_count || 0} حجز مكرر!`);
    await loadVouchersPage(1);
    await loadPortal();
  } catch (err) {
    toast(err.message || 'فشل دمج الحجوزات المكررة', true);
  }
}

function openResModal(id) {
  const pool = [...VOUCHERS_CACHE, ...(STATE?.recent_vouchers || []), ...(ONLINE_HUB_DATA?.confirmed_sales || [])];
  const r = pool.find(x => Number(x.id) === Number(id));
  if (!r) return;
  const isLive = String(r.source_file || '').startsWith('LIVE_') || r.source_file === 'SELLER_SHARE_LINK';
  openModal(`🧾 تفاصيل وتعديل الفوتشر بالشيت: ${r.voucher_no}`, `
    <div style="padding:10px 12px;border-radius:10px;background:rgba(14,165,233,0.1);border:1px solid var(--border);margin-bottom:12px;font-size:12.5px;display:grid;grid-template-columns:repeat(auto-fit,minmax(175px,1fr));gap:6px">
      <div><strong>البائع (Sales):</strong> ${esc(r.sales_display || r.sales_rep || r.seller_username || 'DIRECT')}</div>
      <div><strong>المنفذ (EXCUTER):</strong> ${esc(r.executor_display || r.executor || 'Sea College')}</div>
      <div><strong>الهاتف:</strong> ${esc(r.guest_phone || '—')}</div>
      <div><strong>الباقي بالشيت:</strong> ${esc(r.rest_sheet_display || '—')}</div>
      <div><strong>عمولة البائع:</strong> ${Number(r.seller_commission_egp || 0).toLocaleString()} ج.م</div>
      <div><strong>المصدر:</strong> <code>${esc(r.source_file || '')}</code></div>
    </div>
    <form onsubmit="submitResModal(event, ${r.id})" style="display:grid;gap:12px">
      <div class="grid-2">
        <div><label class="lbl">تاريخ الرحلة</label><input type="date" class="inp" id="mr_date" value="${esc(r.trip_date)}"></div>
        <div><label class="lbl">اسم العميل / الغواصين</label><input class="inp" id="mr_guest" value="${esc(r.divers_names || '')}"></div>
        <div><label class="lbl">اسم الرحلة (Trip)</label><input class="inp" id="mr_trip" value="${esc(r.trip_name || '')}"></div>
        <div><label class="lbl">الفندق (Hotel)</label><input class="inp" id="mr_hotel" value="${esc(r.hotel_name || '')}"></div>
        <div><label class="lbl">الغرفة (Room)</label><input class="inp" id="mr_room" value="${esc(r.room_no || '')}"></div>
        <div><label class="lbl">موعد التحرك (Pick Up)</label><input class="inp" id="mr_pickup" value="${esc(r.pickup_time || '')}" placeholder="07:30"></div>
        <div><label class="lbl">الجنسية (Nat)</label><input class="inp" id="mr_nat" value="${esc(r.nationality || '')}" placeholder="ITALY / RUS / ENG"></div>
        <div><label class="lbl">المركب / المنفذ (EXCUTER)</label><input class="inp" id="mr_executor" value="${esc(r.executor || r.vessel_code || '')}" placeholder="OMAR 4 / OCEANO / NIZAR"></div>
        <div><label class="lbl">البالغين / الأطفال / الرضع (Adl / CH / Inf)</label>
          <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:6px">
            <input type="number" class="inp" id="mr_adl" value="${Number(r.adults||0)}" title="Adults">
            <input type="number" class="inp" id="mr_chd" value="${Number(r.children||0)}" title="Children">
            <input type="number" class="inp" id="mr_inf" value="${Number(r.infants||0)}" title="Infants">
          </div>
        </div>
        <div><label class="lbl">توزيع الأنشطة (Snk / 1-Intro / 2-Intro / Diver)</label>
          <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:6px">
            <input type="number" class="inp" id="mr_snk" value="${Number(r.snork_pax||0)}" title="Snk" placeholder="Snk">
            <input type="number" class="inp" id="mr_int1" value="${Number(r.intro1_pax||0)}" title="1 Intro" placeholder="1-Int">
            <input type="number" class="inp" id="mr_int2" value="${Number(r.intro2_pax||0)}" title="2 Intro" placeholder="2-Int">
            <input type="number" class="inp" id="mr_div" value="${Number(r.dives_pax||0)}" title="Diver" placeholder="Div">
          </div>
        </div>
        <div><label class="lbl">إجمالي الإيراد (Revenue EGP)</label><input type="number" step="1" class="inp" id="mr_rev" value="${r.estimated_revenue_egp}"></div>
        <div><label class="lbl">المدفوع مقدم بالشيت (NOTS / Paid EGP)</label><input type="number" step="1" class="inp" id="mr_desk" value="${Number(r.desk_paid_egp || r.deposit_egp_equiv || 0)}"></div>
        <div><label class="lbl">المتبقي للتحصيل (Rest EGP)</label><input type="number" step="1" class="inp" id="mr_rest" value="${r.rest_egp_equiv}"></div>
        <div><label class="lbl">تكلفة المورد (Cost EGP)</label><input type="number" step="1" class="inp" id="mr_cost" value="${r.supplier_cost_egp}"></div>
        <div style="grid-column:1/-1"><label class="lbl">حالة الحجز (Booking State)</label>
          <select class="inp" id="mr_state">
            <option value="EXECUTED" ${r.booking_state==='EXECUTED'?'selected':''}>EXECUTED (منفذ / مؤكد)</option>
            <option value="CANCELLED" ${String(r.booking_state).startsWith('CANCEL')?'selected':''}>CANCELLED (ملغي)</option>
          </select>
        </div>
      </div>
      <div style="display:flex;justify-content:space-between;gap:8px;margin-top:8px">
        ${isLive ? `<button type="button" class="btn btn-danger" onclick="deleteLiveRes(${r.id})">🗑️ حذف الحجز التجريبي نهائياً</button>` : '<span></span>'}
        <button type="submit" class="btn btn-primary">💾 حفظ تعديلات الفوتشر والشيت</button>
      </div>
    </form>
  `);
}

async function submitResModal(ev, id) {
  ev.preventDefault();
  try {
    await apiPost('admin_override_reservation', {
      id,
      trip_date: document.getElementById('mr_date').value,
      divers_names: document.getElementById('mr_guest').value,
      trip_name: document.getElementById('mr_trip').value,
      hotel_name: document.getElementById('mr_hotel').value,
      room_no: document.getElementById('mr_room').value,
      pickup_time: document.getElementById('mr_pickup').value,
      nationality: document.getElementById('mr_nat').value,
      executor: document.getElementById('mr_executor').value,
      adults: parseInt(document.getElementById('mr_adl').value || '0', 10),
      children: parseInt(document.getElementById('mr_chd').value || '0', 10),
      infants: parseInt(document.getElementById('mr_inf').value || '0', 10),
      snork_pax: parseInt(document.getElementById('mr_snk').value || '0', 10),
      intro1_pax: parseInt(document.getElementById('mr_int1').value || '0', 10),
      intro2_pax: parseInt(document.getElementById('mr_int2').value || '0', 10),
      dives_pax: parseInt(document.getElementById('mr_div').value || '0', 10),
      estimated_revenue_egp: parseFloat(document.getElementById('mr_rev').value || 0),
      desk_paid_egp: parseFloat(document.getElementById('mr_desk').value || 0),
      rest_egp_equiv: parseFloat(document.getElementById('mr_rest').value || 0),
      supplier_cost_egp: parseFloat(document.getElementById('mr_cost').value || 0),
      booking_state: document.getElementById('mr_state').value
    });
    closeModal();
    toast('🧾 تم تعديل الفوتشر وتحديث شيت الحجوزات بنجاح');
    await loadPortalData(false);
    await loadVouchersPage(1);
  } catch (e) { toast(e.message, true); }
}

async function deleteLiveRes(id) {
  try {
    await apiPost('admin_override_reservation', { id, op: 'delete_live' });
    closeModal();
    toast('🗑️ تم حذف الحجز التجريبي');
    await loadPortalData(false);
    await loadVouchersPage(1);
  } catch (e) { toast(e.message, true); }
}

/* ---------------- ONLINE SALES HUB DRILL-DOWN ---------------- */
async function loadOnlineHub(showToast) {
  const { status, data } = await apiGet('online_sales_hub', { month: 'ALL', hub: 'ALL' });
  if (status !== 200 || !data.ok) return;
  ONLINE_HUB_DATA = data;
  const k = data.kpis || {};
  document.getElementById('onlineHubKpis').innerHTML = `
    <div class="kpi-card"><div class="kpi-lbl">إجمالي حجوزات الأونلاين المؤكدة</div><div class="kpi-val">${Number(k.confirmed_vouchers_count || 0).toLocaleString()}</div></div>
    <div class="kpi-card"><div class="kpi-lbl">إجمالي الأفراد (PAX)</div><div class="kpi-val">${Number(k.total_pax || 0).toLocaleString()}</div></div>
    <div class="kpi-card"><div class="kpi-lbl">إجمالي مبيعات الأونلاين (EGP)</div><div class="kpi-val">${Number(k.gross_revenue_egp || 0).toLocaleString()}</div></div>
    <div class="kpi-card"><div class="kpi-lbl">ما يعادله باليورو (€)</div><div class="kpi-val">€${Number(k.gross_revenue_eur_equiv || 0).toLocaleString()}</div></div>
    <div class="kpi-card"><div class="kpi-lbl">طلبات الموقع قيد المتابعة</div><div class="kpi-val">${Number(k.pending_leads_count || 0).toLocaleString()}</div></div>
  `;
  document.getElementById('onlineHubChannels').innerHTML = (data.hubs_breakdown || []).filter(h => h.vouchers_count > 0).map(h => `
    <div class="kpi-card">
      <div class="kpi-lbl">${esc(h.icon || '🌐')} ${esc(h.label_ar || h.label_en)}</div>
      <div class="kpi-val" style="font-size:18px">${h.vouchers_count} حجز · ${Number(h.gross_egp || 0).toLocaleString()} EGP</div>
    </div>
  `).join('');
  document.getElementById('onlineConfirmedTbody').innerHTML = (data.confirmed_sales || []).map(r => `
    <tr>
      <td><code>${esc(r.voucher_no)}</code></td>
      <td>${esc(r.trip_date)}</td>
      <td><strong>${esc(r.divers_names || '—')}</strong><div style="font-size:11px;color:var(--muted)">${esc(r.hotel_name || '')} ${r.nationality ? `· ${esc(r.nationality)}` : ''}</div></td>
      <td>${esc(r.trip_name)} (${r.total_pax} Pax)</td>
      <td><span class="pill">${esc(r.online_hub_icon || '🌐')} ${esc(r.online_hub_en || r.online_hub_source || 'WEBSITE')}</span></td>
      <td><strong>${Number(r.gross_egp || r.estimated_revenue_egp || 0).toLocaleString()} ج.م</strong></td>
      <td>${Number(r.open_rest_egp || r.rest_egp_equiv || 0).toLocaleString()}</td>
      <td><button class="btn btn-sm" onclick="openResModal(${r.id})">🔍 التفاصيل / تعديل</button></td>
    </tr>
  `).join('');
  if (showToast) toast('🌐 تم تحديث بيانات مبيعات الموقع والأونلاين');
}

/* ---------------- VERIFIED CLUB GUESTS VAULT DRILL-DOWN ---------------- */
async function loadGuestsVault(showToast) {
  const { status, data } = await apiGet('marketing_guest_accounts', { filter: 'all' });
  if (status !== 200 || !data.ok) return;
  GUESTS_VAULT_DATA = data;
  renderGuestsVault();
  if (showToast) toast('🌟 تم تحديث حسابات العملاء الفعليين');
}

function renderGuestsVault() {
  if (!GUESTS_VAULT_DATA) return;
  const k = GUESTS_VAULT_DATA.kpis || {};
  document.getElementById('guestsKpis').innerHTML = `
    <div class="kpi-card"><div class="kpi-lbl">إجمالي حسابات العملاء</div><div class="kpi-val">${k.total_verified_guests || 0}</div></div>
    <div class="kpi-card"><div class="kpi-lbl">عملاء لديهم بريد إلكتروني</div><div class="kpi-val">${k.guests_with_email || 0}</div></div>
    <div class="kpi-card"><div class="kpi-lbl">إيميلات دخول مرسلة</div><div class="kpi-val">${k.credentials_emails_sent || 0}</div></div>
    <div class="kpi-card"><div class="kpi-lbl">عملاء دافعون / VIP</div><div class="kpi-val">${k.paid_vip_guests || 0}</div></div>
    <div class="kpi-card"><div class="kpi-lbl">غير مدفوع / إلغاء (إعادة استهداف)</div><div class="kpi-val">${(k.unpaid_open_guests || 0) + (k.cancelled_winback_guests || 0)}</div></div>
  `;
  const q = (document.getElementById('guestSearch')?.value || '').trim().toLowerCase();
  const rows = (GUESTS_VAULT_DATA.guests || []).filter(g =>
    !q || `${g.username} ${g.guest_name} ${g.guest_email} ${g.guest_phone} ${g.hotel_name}`.toLowerCase().includes(q)
  );
  document.getElementById('guestsTbody').innerHTML = rows.map(g => `
    <tr>
      <td><code>@${esc(g.username)}</code></td>
      <td><strong>${esc(g.guest_name)}</strong><div style="font-size:11.5px;color:var(--muted)">${esc(g.guest_phone || '—')} · ${esc(g.nationality || '')}</div></td>
      <td>${g.guest_email ? `<a href="mailto:${esc(g.guest_email)}">${esc(g.guest_email)}</a>` : '<span style="color:var(--muted)">لم يُضف بعد</span>'}</td>
      <td>${esc(g.hotel_name || '—')} ${g.room_no ? `#${esc(g.room_no)}` : ''}</td>
      <td><span class="pill">@${esc(g.referred_by_seller || 'website.online')}</span></td>
      <td>${esc(g.latest_trip_name || '—')}<div style="font-size:11px;color:var(--muted)">${esc(g.latest_booking_status || '')}</div></td>
      <td><span class="pill ${Number(g.credentials_email_sent) ? 'pill-ok' : 'pill-gold'}">${Number(g.credentials_email_sent) ? 'تم الإرسال ✅' : 'لم يُرسل'}</span></td>
      <td><button class="btn btn-sm" onclick='promptSendGuestEmail(${JSON.stringify(g.username)}, ${JSON.stringify(g.guest_email || "")})'>📧 إرسال بيانات الدخول</button></td>
    </tr>
  `).join('') || `<tr><td colspan="8" style="text-align:center;color:var(--muted);padding:20px">لا توجد حسابات مطابقة</td></tr>`;
}

async function promptSendGuestEmail(guestUsername, currentEmail) {
  const em = window.prompt('أدخل البريد الإلكتروني للعميل لإرسال اسم المستخدم وكلمة المرور:', currentEmail || '');
  if (!em || !em.trim()) return;
  try {
    await apiPost('send_guest_login_email', { guest_username: guestUsername, guest_email: em.trim() });
    toast('📧 تم إرسال بيانات الدخول لبريد العميل بنجاح!');
    await loadGuestsVault(false);
  } catch (e) { toast(e.message, true); }
}

/* ---------------- FULL SECURITY AUDIT TRAIL & WAREHOUSE INSPECTOR ---------------- */
function renderAuditsFull() {
  const q = (document.getElementById('auditSearch')?.value || '').trim().toLowerCase();
  const all = STATE?.recent_audits || [];
  const rows = all.map((a, idx) => ({ a, idx })).filter(({ a }) =>
    !q || `${a.username} ${a.role_code} ${a.action_type} ${a.entity_type} ${a.entity_id} ${a.details_json}`.toLowerCase().includes(q)
  );
  document.getElementById('auditsFullTbody').innerHTML = rows.map(({ a, idx }) => `
    <tr>
      <td>${a.id}</td>
      <td style="font-size:12px;color:var(--muted)">${esc((a.created_at || '').replace('T', ' ').replace('Z', ''))}</td>
      <td><strong>@${esc(a.username)}</strong></td>
      <td><span class="pill">${esc(a.role_code)}</span></td>
      <td><span class="pill pill-gold">${esc(a.action_type)}</span></td>
      <td>${esc(a.entity_type)} · <code>${esc(a.entity_id)}</code></td>
      <td style="font-size:11.5px;color:var(--muted)">${esc(a.ip_address || '—')}</td>
      <td><button class="btn btn-sm" onclick="openAuditJsonModal(${idx})">🔍 التفاصيل</button></td>
    </tr>
  `).join('');
}

function openAuditJsonModal(idx) {
  const a = (STATE?.recent_audits || [])[idx];
  if (!a) return;
  let pretty = a.details_json || '{}';
  try { pretty = JSON.stringify(JSON.parse(pretty), null, 2); } catch (_) {}
  openModal(`🛡️ تفاصيل حركة المراجعة #${a.id} — ${a.action_type}`, `
    <div style="display:grid;gap:8px;font-size:13px">
      <div><strong>المستخدم:</strong> @${esc(a.username)} (${esc(a.role_code)})</div>
      <div><strong>التوقيت:</strong> ${esc(a.created_at)} · <strong>IP:</strong> ${esc(a.ip_address || '—')}</div>
      <div><strong>الكيان:</strong> ${esc(a.entity_type)} #${esc(a.entity_id)}</div>
      <pre style="background:#040d1a;padding:12px;border-radius:10px;border:1px solid var(--border);overflow-x:auto;direction:ltr;text-align:left;font-size:12px;color:#7dd3fc">${esc(pretty)}</pre>
    </div>
  `);
}

function renderWarehouse() {
  if (!STATE) return;
  const k = STATE.system_kpis || {};
  const tables = STATE.warehouse_tables || [];
  const totalRows = tables.reduce((acc, t) => acc + Number(t.rows_count || 0), 0);
  document.getElementById('warehouseKpis').innerHTML = `
    <div class="kpi-card"><div class="kpi-lbl">حجم قاعدة البيانات (SQLite3)</div><div class="kpi-val">${k.db_size_mb} MB</div></div>
    <div class="kpi-card"><div class="kpi-lbl">عدد الجداول الرئيسية</div><div class="kpi-val">${tables.length}</div></div>
    <div class="kpi-card"><div class="kpi-lbl">إجمالي السجلات المخزنة</div><div class="kpi-val">${totalRows.toLocaleString()}</div></div>
    <div class="kpi-card"><div class="kpi-lbl">ملفات الإكسيل المدمجة (ETL)</div><div class="kpi-val">${(STATE.etl_workbooks || []).length}</div></div>
  `;
  document.getElementById('whTablesTbody').innerHTML = tables.map(t => `
    <tr>
      <td><code>${esc(t.table_name)}</code></td>
      <td>${esc(LANG === 'ar' ? t.desc_ar : t.desc_en)}</td>
      <td><strong style="direction:ltr;display:inline-block">${Number(t.rows_count || 0).toLocaleString()}</strong></td>
    </tr>
  `).join('');
  document.getElementById('whWorkbooksTbody').innerHTML = (STATE.etl_workbooks || []).map(w => `
    <tr>
      <td style="font-size:12px"><code>${esc(w.rel_path)}</code></td>
      <td><span class="pill">${esc(w.category)}</span></td>
      <td>${Number(w.rows_ingested || 0).toLocaleString()} (${w.sheet_count} tabs)</td>
      <td><span class="pill pill-ok">${esc(w.status)}</span></td>
    </tr>
  `).join('') || `<tr><td colspan="4" style="text-align:center;color:var(--muted)">Ready</td></tr>`;
}

/* ---------------- 360° COUNTERPARTY & STAFF FINANCIAL STATEMENT MODAL ---------------- */
async function openEntityDossierModal(entityType, entityCode) {
  const { status, data } = await apiGet('entity_financial_dossier', { entity_type: entityType, entity_code: entityCode });
  if (status !== 200 || !data.ok || !data.dossier) {
    toast(data?.error || 'تعذر تحميل كشف الحساب', true);
    return;
  }
  const d = data.dossier;
  const p = d.profile || {};
  const s = d.summary || {};
  const lines = d.statement_lines || [];
  const csvUrl = `/handlers/erp_api.php?action=export_entity_statement_csv&entity_type=${encodeURIComponent(p.entity_type)}&entity_code=${encodeURIComponent(p.entity_code)}`;
  openModal(`📒 كشف الحساب المالي الكامل: ${p.name_ar || p.name_en} (${p.entity_code})`, `
    <div class="kpi-grid" style="margin-bottom:12px">
      <div class="kpi-card"><div class="kpi-lbl">إجمالي المستحق / المبيعات</div><div class="kpi-val" style="font-size:18px">${Number(s.total_accrued_egp || 0).toLocaleString()} EGP</div></div>
      <div class="kpi-card"><div class="kpi-lbl">إجمالي الدفعات / المسحوبات</div><div class="kpi-val" style="font-size:18px">${Number(s.total_installments_egp || 0).toLocaleString()} EGP</div></div>
      <div class="kpi-card"><div class="kpi-lbl">الرصيد النهائي الصافي</div><div class="kpi-val" style="font-size:18px;color:#fcd34d">${Number(s.final_balance_egp || 0).toLocaleString()} EGP</div><div style="font-size:11px;color:var(--muted)">${esc(s.balance_label_ar || s.balance_label_en)}</div></div>
    </div>
    <div style="display:flex;justify-content:flex-end;margin-bottom:10px">
      <a href="${esc(csvUrl)}" class="btn btn-sm btn-green">⬇️ تحميل كشف الحساب (CSV/Excel)</a>
    </div>
    <div class="tbl-wrap" style="max-height:360px;overflow-y:auto">
      <table class="tbl">
        <thead>
          <tr><th>التاريخ</th><th>البيان</th><th>مستحق (+)</th><th>دفعات (-)</th><th>الرصيد التراكمي</th></tr>
        </thead>
        <tbody>
          ${lines.slice().reverse().slice(0, 80).map(ln => `
            <tr>
              <td>${esc(ln.tx_date)}</td>
              <td><strong>${esc(ln.badge_ar || ln.badge_en)}</strong><div style="font-size:11px;color:var(--muted)">${esc(ln.description_ar || ln.description_en)}</div></td>
              <td style="color:#6ee7b7">${ln.plus_egp ? Number(ln.plus_egp).toLocaleString() : '—'}</td>
              <td style="color:#fca5a5">${ln.minus_egp ? Number(ln.minus_egp).toLocaleString() : '—'}</td>
              <td><strong>${Number(ln.running_balance_egp || 0).toLocaleString()}</strong></td>
            </tr>
          `).join('') || '<tr><td colspan="5" style="text-align:center;color:var(--muted)">لا توجد حركات مسجلة</td></tr>'}
        </tbody>
      </table>
    </div>
  `);
}

function openModal(title, html) {
  document.getElementById('modalTitle').textContent = title;
  document.getElementById('modalBody').innerHTML = html;
  document.getElementById('modalBackdrop').classList.remove('hidden');
}

function closeModal() {
  document.getElementById('modalBackdrop').classList.add('hidden');
}

window.addEventListener('DOMContentLoaded', checkBootSession);
</script>
<script src="/assets/js/searchable-select.js" defer></script>
</body>
</html>
