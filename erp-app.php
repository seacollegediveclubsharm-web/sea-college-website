<?php
/**
 * Sea College Dive Club — Unified Role-Based Mobile App & Big-Data Command Center (`/app` -> `erp-app.php`)
 * Strictly `noindex, nofollow` internal company PWA connected to `handlers/erp_api.php` & `handlers/erp_export.php`.
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/erp_db.php';

sc_ensure_session();
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store, must-revalidate');
$csrf = csrf_token();
?>
<!DOCTYPE html>
<html lang="en" dir="ltr" id="htmlRoot">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=5">
  <meta name="robots" content="noindex, nofollow">
  <meta name="theme-color" content="#0a3d62">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
  <link rel="manifest" href="/assets/erp/manifest.json">
  <link rel="icon" href="/assets/images/logo.png" type="image/png">
  <link rel="apple-touch-icon" href="/assets/images/logo.png">
  <title>Sea College Dive Club — Official Ecosystem &amp; Mobile App</title>
  <style>
    :root {
      --bg: #051322;
      --surface: #0a2138;
      --surface-2: #102e4c;
      --border: rgba(56, 189, 248, 0.2);
      --text: #f0f9ff;
      --muted: #94a3b8;
      --cyan: #00d2ff;
      --teal: #10b981;
      --amber: #f59e0b;
      --gold: #fbbf24;
      --rose: #f43f5e;
      --indigo: #6366f1;
    }
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body {
      font-family: system-ui, -apple-system, "Segoe UI", Roboto, "Cairo", Tahoma, sans-serif;
      background:
        radial-gradient(circle at 88% 0%, rgba(0, 210, 255, 0.16) 0%, transparent 42%),
        radial-gradient(circle at 10% 12%, rgba(245, 158, 11, 0.09) 0%, transparent 36%),
        linear-gradient(180deg, #081e36 0%, var(--bg) 65%);
      color: var(--text);
      min-height: 100vh;
      padding-bottom: 84px;
    }
    .topbar {
      position: sticky; top: 0; z-index: 50;
      background: linear-gradient(90deg, rgba(5, 19, 34, 0.96) 0%, rgba(9, 33, 58, 0.94) 55%, rgba(5, 19, 34, 0.96) 100%);
      backdrop-filter: blur(14px);
      border-bottom: 1px solid rgba(0, 210, 255, 0.28);
      box-shadow: 0 6px 24px rgba(0, 0, 0, 0.35);
      padding: 10px 16px;
      display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap;
    }
    .brand { display: flex; align-items: center; gap: 12px; text-decoration: none; color: inherit; }
    .brand-crest-wrap {
      width: 48px; height: 48px; border-radius: 50%; flex-shrink: 0;
      padding: 2px;
      background: conic-gradient(from 140deg, #00d2ff, #fbbf24, #10b981, #00d2ff);
      box-shadow: 0 0 18px rgba(0, 210, 255, 0.38), 0 3px 10px rgba(0, 0, 0, 0.45);
      display: grid; place-items: center;
    }
    .brand-crest-img {
      width: 100%; height: 100%; border-radius: 50%; object-fit: cover; display: block; background: #fff;
    }
    .brand-overline {
      display: flex; align-items: center; gap: 6px; flex-wrap: wrap;
      font-size: 10px; font-weight: 900; letter-spacing: 0.9px; text-transform: uppercase;
      color: #fde68a; margin-bottom: 2px;
    }
    .brand h1 { font-size: 15.5px; font-weight: 900; letter-spacing: 0.25px; color: #f8fafc; display: flex; align-items: center; gap: 7px; flex-wrap: wrap; }
    .brand p { font-size: 11px; color: #93c5fd; }
    .login-hero-brand {
      display: flex; flex-direction: column; align-items: center; text-align: center;
      padding: 14px 12px 14px; margin-bottom: 12px; border-radius: 14px;
      background: linear-gradient(145deg, rgba(0, 210, 255, 0.13), rgba(245, 158, 11, 0.09), rgba(6, 21, 38, 0.85));
      border: 1px solid rgba(0, 210, 255, 0.32);
    }
    .login-hero-crest {
      width: 84px; height: 84px; border-radius: 50%; padding: 3px; margin-bottom: 8px;
      background: conic-gradient(from 140deg, #00d2ff, #fbbf24, #10b981, #00d2ff);
      box-shadow: 0 0 26px rgba(0, 210, 255, 0.42);
    }
    .login-hero-crest img { width: 100%; height: 100%; border-radius: 50%; object-fit: cover; background: #fff; display: block; }
    .container { max-width: 1280px; margin: 0 auto; padding: 16px; }
    .btn {
      border: 1px solid var(--border); background: var(--surface-2); color: var(--text);
      padding: 8px 13px; border-radius: 9px; font-size: 12px; font-weight: 700;
      cursor: pointer; transition: 0.15s; display: inline-flex; align-items: center; gap: 6px; text-decoration: none;
    }
    .btn:hover { border-color: var(--cyan); transform: translateY(-1px); }
    .btn-primary { background: linear-gradient(135deg, #00d2ff, #0284c7); color: #041322; border: none; }
    .btn-emerald { background: linear-gradient(135deg, #10b981, #059669); color: #fff; border: none; }
    .btn-amber { background: rgba(245,158,11,0.16); color: #fcd34d; border-color: rgba(245,158,11,0.4); }
    .pill {
      display: inline-block; padding: 3px 9px; border-radius: 999px; font-size: 11px; font-weight: 700;
      background: rgba(0, 210, 255, 0.14); color: var(--cyan); border: 1px solid rgba(0,210,255,0.3);
    }
    .grid { display: grid; gap: 14px; }
    .grid-kpi { grid-template-columns: repeat(auto-fit, minmax(185px, 1fr)); }
    .grid-2 { grid-template-columns: repeat(auto-fit, minmax(340px, 1fr)); }
    .grid-3 { grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); }
    .card {
      background: rgba(11, 34, 57, 0.86);
      border: 1px solid var(--border);
      border-radius: 14px;
      padding: 15px;
      box-shadow: 0 10px 28px rgba(0,0,0,0.25);
    }
    .kpi-label { font-size: 11px; color: var(--muted); text-transform: uppercase; letter-spacing: 0.5px; }
    .kpi-val { font-size: 22px; font-weight: 900; margin-top: 5px; font-variant-numeric: tabular-nums; }
    .kpi-sub { font-size: 11px; color: var(--teal); margin-top: 4px; }
    .tabs {
      display: flex; gap: 8px; overflow-x: auto; padding-bottom: 8px; margin-bottom: 14px;
      border-bottom: 1px solid var(--border);
    }
    .tab-btn {
      padding: 8px 14px; border-radius: 10px; font-size: 12px; font-weight: 700; white-space: nowrap;
      background: transparent; color: var(--muted); border: 1px solid transparent; cursor: pointer;
    }
    .tab-btn.active { background: rgba(0,210,255,0.16); color: var(--cyan); border-color: rgba(0,210,255,0.4); }
    .horizon-bar {
      display: flex; flex-wrap: wrap; gap: 8px; align-items: center; justify-content: space-between;
      margin-bottom: 14px; padding: 12px; border-radius: 12px; background: rgba(17,46,74,0.65); border: 1px solid var(--border);
    }
    .seg-group { display: inline-flex; background: var(--bg); padding: 3px; border-radius: 9px; border: 1px solid var(--border); flex-wrap: wrap; }
    .seg-btn {
      border: none; background: transparent; color: var(--muted); padding: 6px 11px; border-radius: 7px;
      font-size: 12px; font-weight: 700; cursor: pointer;
    }
    .seg-btn.active { background: var(--cyan); color: #041322; }
    select, input {
      background: var(--bg); color: var(--text); border: 1px solid var(--border);
      padding: 8px 10px; border-radius: 8px; font-size: 13px; width: 100%;
    }
    label { font-size: 12px; color: var(--muted); display: block; margin-bottom: 4px; }
    .table-wrap { overflow-x: auto; border-radius: 10px; border: 1px solid var(--border); }
    table { width: 100%; border-collapse: collapse; font-size: 12px; }
    th, td { padding: 9px 10px; text-align: start; border-bottom: 1px solid rgba(148,163,184,0.12); white-space: nowrap; }
    th { background: rgba(6,21,38,0.85); color: var(--cyan); font-weight: 800; position: sticky; top: 0; }
    tr:hover td { background: rgba(255,255,255,0.03); }
    .num { font-variant-numeric: tabular-nums; font-weight: 700; }
    .pos { color: #34d399; }
    .neg { color: #fb7185; }
    .login-box { max-width: 480px; margin: 36px auto; }
    .export-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 10px; margin-top: 10px; }
    .export-item {
      background: rgba(6,21,38,0.65); border: 1px solid var(--border); border-radius: 11px; padding: 11px;
      display: flex; flex-direction: column; justify-content: space-between; gap: 8px;
    }
    .toast {
      position: fixed; bottom: 20px; right: 20px; z-index: 100;
      background: #065f46; color: #fff; padding: 11px 16px; border-radius: 10px;
      font-size: 13px; font-weight: 700; display: none; box-shadow: 0 8px 24px rgba(0,0,0,0.4);
    }
    .avatar-circle {
      border-radius: 50%; object-fit: cover; object-position: center;
      border: 2px solid rgba(0, 210, 255, 0.45);
      background: linear-gradient(135deg, #0284c7, #0f172a);
      color: #f0f9ff; font-weight: 800; display: inline-flex; align-items: center; justify-content: center;
      flex-shrink: 0; overflow: hidden; text-transform: uppercase;
    }
    .profile-card {
      background: rgba(11, 34, 57, 0.9); border: 1px solid var(--border); border-radius: 14px;
      padding: 14px; display: flex; flex-direction: column; justify-content: space-between; gap: 10px;
      transition: 0.15s;
    }
    .profile-card:hover { border-color: rgba(0, 210, 255, 0.45); transform: translateY(-1px); }
    .contact-chip {
      display: inline-flex; align-items: center; gap: 5px; font-size: 11.5px; font-weight: 600;
      padding: 4px 9px; border-radius: 8px; background: rgba(6, 21, 38, 0.78);
      border: 1px solid var(--border); color: var(--text); text-decoration: none;
    }
    .contact-chip:hover { border-color: var(--cyan); color: var(--cyan); }
    .pitch-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(305px, 1fr)); gap: 14px; }
    .pitch-card {
      background: rgba(11, 34, 57, 0.94); border: 1px solid var(--border); border-radius: 16px;
      overflow: hidden; display: flex; flex-direction: column; justify-content: space-between;
      box-shadow: 0 12px 28px rgba(0,0,0,0.32); transition: 0.16s;
    }
    .pitch-card:hover { border-color: rgba(0,210,255,0.5); transform: translateY(-2px); }
    .pitch-media { position: relative; height: 184px; background: #04101d; overflow: hidden; }
    .pitch-media img { width: 100%; height: 100%; object-fit: cover; display: block; }
    .pitch-price-tag {
      position: absolute; bottom: 10px; right: 10px; padding: 5px 11px; border-radius: 10px;
      background: rgba(4, 19, 34, 0.92); border: 1px solid rgba(0,210,255,0.55);
      color: var(--cyan); font-weight: 900; font-size: 15px; backdrop-filter: blur(6px);
    }
    .pitch-cat-tag {
      position: absolute; top: 10px; left: 10px; padding: 4px 9px; border-radius: 999px;
      background: rgba(4, 19, 34, 0.85); color: #e2e8f0; font-size: 10.5px; font-weight: 800;
      border: 1px solid rgba(255,255,255,0.18);
    }
    .info-badges { display: flex; flex-wrap: wrap; gap: 5px; margin: 9px 0; }
    .info-badge {
      display: inline-flex; align-items: center; gap: 4px; padding: 3px 8px; border-radius: 7px;
      background: rgba(6, 21, 38, 0.82); border: 1px solid rgba(125,211,252,0.18);
      font-size: 11px; color: #cbd5e1; font-weight: 600;
    }
    .qr-box {
      background: #ffffff; padding: 12px; border-radius: 14px; display: inline-flex;
      align-items: center; justify-content: center; box-shadow: 0 8px 24px rgba(0,0,0,0.35);
    }
    .qr-box svg { display: block; max-width: 100%; height: auto; }
    .modal-backdrop {
      display: none; position: fixed; inset: 0; z-index: 140; background: rgba(3, 12, 24, 0.86);
      padding: 14px; align-items: center; justify-content: center; overflow-y: auto;
    }
    .xp-pill {
      display: inline-flex; align-items: center; gap: 6px; padding: 4px 11px; border-radius: 999px;
      background: linear-gradient(135deg, rgba(99,102,241,0.28), rgba(0,210,255,0.22));
      border: 1px solid rgba(0,210,255,0.45); color: #e0f2fe; font-size: 11.5px; font-weight: 800;
    }
    .award-medal {
      display: inline-flex; align-items: center; gap: 5px; padding: 5px 11px; border-radius: 999px;
      background: linear-gradient(135deg, rgba(245,158,11,0.28), rgba(234,88,12,0.2));
      border: 1px solid rgba(251,191,36,0.55); color: #fde68a; font-size: 11.5px; font-weight: 800;
      box-shadow: 0 4px 12px rgba(245,158,11,0.18);
    }
    .target-track {
      width: 100%; height: 12px; border-radius: 999px; background: rgba(6,21,38,0.85);
      border: 1px solid var(--border); overflow: hidden; margin-top: 6px;
    }
    .target-fill {
      height: 100%; border-radius: 999px;
      background: linear-gradient(90deg, #00d2ff, #10b981, #fbbf24);
      transition: width 0.35s ease;
    }
    .podium-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; }
    .podium-card {
      background: linear-gradient(145deg, rgba(17,46,74,0.92), rgba(11,34,57,0.95));
      border: 1px solid rgba(251,191,36,0.38); border-radius: 15px; padding: 13px;
      position: relative; overflow: hidden;
    }
    .notif-badge {
      background: #f43f5e; color: #fff; font-size: 10.5px; font-weight: 900;
      padding: 1px 6px; border-radius: 999px; margin-inline-start: 3px;
    }
    .bottom-dock {
      display: none; position: fixed; bottom: 0; left: 0; right: 0; z-index: 85;
      background: rgba(6, 21, 38, 0.98); backdrop-filter: blur(14px);
      border-top: 1px solid var(--border); padding: 6px 8px calc(6px + env(safe-area-inset-bottom));
      justify-content: space-around; gap: 4px;
    }
    .dock-btn {
      flex: 1; border: none; background: transparent; color: var(--muted);
      display: flex; flex-direction: column; align-items: center; gap: 2px; position: relative;
      font-size: 11px; font-weight: 800; padding: 6px 4px; border-radius: 11px; cursor: pointer;
    }
    .dock-btn.active { background: rgba(0,210,255,0.18); color: var(--cyan); }
    .dock-btn .ico { font-size: 19px; line-height: 1.1; }
    .stepper-wrap {
      display: inline-flex; align-items: center; gap: 6px;
      background: rgba(6,21,38,0.92); border: 1px solid var(--border); border-radius: 11px; padding: 3px;
    }
    .stepper-btn {
      width: 36px; height: 36px; border-radius: 9px; border: 1px solid rgba(125,211,252,0.28);
      background: var(--surface-2); color: #fff; font-size: 19px; font-weight: 900;
      display: inline-grid; place-items: center; cursor: pointer; user-select: none; line-height: 1;
    }
    .stepper-btn:active { transform: scale(0.95); background: var(--cyan); color: #041322; }
    .easy-cat-strip {
      display: flex; gap: 8px; overflow-x: auto; padding-bottom: 6px;
      scrollbar-width: thin; -webkit-overflow-scrolling: touch;
    }
    .easy-cat-tile {
      min-width: 96px; padding: 8px 10px; border-radius: 13px; border: 1px solid var(--border);
      background: rgba(11,34,57,0.92); color: var(--text); cursor: pointer; flex-shrink: 0;
      display: flex; flex-direction: column; align-items: center; gap: 3px; text-align: center;
      font-size: 11.5px; font-weight: 800; transition: 0.14s;
    }
    .easy-cat-tile .ico { font-size: 21px; line-height: 1.1; }
    .easy-cat-tile.active {
      background: linear-gradient(135deg, #00d2ff, #0284c7); color: #041322;
      border-color: transparent; box-shadow: 0 6px 18px rgba(0,210,255,0.28);
    }
    .seller-login-grid {
      display: grid; grid-template-columns: repeat(auto-fill, minmax(136px, 1fr)); gap: 8px;
    }
    .seller-login-tile {
      padding: 9px 8px; border-radius: 12px; border: 1px solid var(--border);
      background: rgba(6,21,38,0.82); color: var(--text); cursor: pointer;
      display: flex; align-items: center; gap: 8px; text-align: start; transition: 0.14s;
    }
    .seller-login-tile:hover, .seller-login-tile.selected {
      border-color: var(--cyan); background: rgba(0,210,255,0.15);
    }
    .react-chip {
      border: 1px solid var(--border); background: rgba(6,21,38,0.85); color: var(--text);
      padding: 5px 10px; border-radius: 999px; font-size: 13px; font-weight: 800;
      cursor: pointer; display: inline-flex; align-items: center; gap: 4px; transition: 0.12s;
    }
    .react-chip.active {
      border-color: var(--cyan); background: rgba(0,210,255,0.22); color: #fff; transform: scale(1.04);
    }
    .trip-mobile-card {
      background: rgba(11,34,57,0.94); border: 1px solid var(--border); border-radius: 14px;
      padding: 13px; display: grid; gap: 9px;
    }
    /* ERP v3.9 — Official 17-Column Sea College Daily Reservation Sheet & Timeline Styles */
    .res-horizon-grid {
      display: grid; grid-template-columns: repeat(auto-fit, minmax(205px, 1fr)); gap: 10px; margin-bottom: 12px;
    }
    .res-horizon-card {
      text-align: start; cursor: pointer; border-radius: 14px; padding: 12px 14px;
      background: rgba(11,34,57,0.9); border: 1px solid var(--border); color: var(--text);
      transition: 0.16s ease; display: flex; flex-direction: column; gap: 4px; position: relative;
    }
    .res-horizon-card:hover { transform: translateY(-2px); border-color: rgba(0,210,255,0.6); }
    .res-horizon-card.active {
      border-width: 2px; border-color: var(--cyan);
      background: linear-gradient(135deg, rgba(0,210,255,0.18), rgba(11,34,57,0.96));
      box-shadow: 0 8px 22px rgba(0,210,255,0.18);
    }
    .res-date-strip {
      display: flex; gap: 6px; overflow-x: auto; padding: 4px 2px 8px; scrollbar-width: thin;
    }
    .res-date-chip {
      flex-shrink: 0; cursor: pointer; padding: 6px 10px; border-radius: 10px;
      background: rgba(6,21,38,0.86); border: 1px solid var(--border); color: var(--text);
      font-size: 11.5px; font-weight: 800; display: flex; flex-direction: column; align-items: center; gap: 2px;
    }
    .res-date-chip:hover { border-color: var(--cyan); }
    .res-date-chip.active {
      background: linear-gradient(135deg, #00d2ff, #0284c7); color: #041322; border-color: transparent;
    }
    .container { max-width: 1540px; }
    .res-sheet-wrap {
      overflow-x: auto; border: 1px solid rgba(125,211,252,0.28); border-radius: 10px;
      background: rgba(4,16,30,0.96);
    }
    /* Freeze-Pane Viewport Container so 2-row Column Headlines ALWAYS stay visible while scrolling! */
    .res-sheet-wrap.res-freeze-pane {
      max-height: calc(100vh - 150px);
      min-height: 360px;
      overflow-y: auto;
      overflow-x: auto;
      position: relative;
      scroll-behavior: smooth;
    }
    body.res-focus-sheet #workbookDeskSlot,
    body.res-focus-sheet #roleBanner,
    body.res-focus-sheet #navTabs,
    body.res-focus-sheet .res-horizon-grid { display: none !important; }
    body.res-focus-sheet .res-sheet-wrap.res-freeze-pane { max-height: calc(100vh - 96px); }

    .res-sheet-table {
      width: 100%; border-collapse: separate; border-spacing: 0; font-size: 12px; min-width: 1040px;
    }
    .res-sheet-table th {
      background: #08223c; color: #e0f2fe; font-weight: 900; font-size: 11px;
      padding: 6px 5px; border-bottom: 1px solid rgba(125,211,252,0.32); border-right: 1px solid rgba(125,211,252,0.2);
      text-align: center; white-space: nowrap;
      position: sticky; top: 0; z-index: 8;
    }
    .res-sheet-table thead tr.res-th-row1 th {
      top: 0; z-index: 9; height: 36px; box-sizing: border-box;
    }
    .res-sheet-table thead tr.res-th-row2 th {
      top: 36px; z-index: 8; height: 24px; padding: 3px 3px; font-size: 10px;
      box-shadow: 0 3px 8px rgba(0,0,0,0.45);
    }
    .res-sheet-table th .th-sub {
      display: block; font-size: 9.5px; font-weight: 700; opacity: 0.88; line-height: 1.1; margin-top: 1px;
    }
    .res-sheet-table th.grp-pax { background: #0c3b5e; color: #7dd3fc; }
    .res-sheet-table th.grp-act { background: #064e3b; color: #6ee7b7; }
    .res-sheet-table th.grp-cyr { background: #1e3a5f; color: #93c5fd; }
    .res-sheet-table th.grp-jet { background: #064e3b; color: #6ee7b7; }
    .res-sheet-table th.grp-inc { background: #065f46; color: #a7f3d0; }
    .res-sheet-table th.grp-exp { background: #7f1d1d; color: #fecaca; }
    .res-sheet-table th.grp-bal { background: #3b2f0c; color: #fde68a; }
    .res-sheet-table td {
      padding: 5px 6px; border-bottom: 1px solid rgba(148,163,184,0.16); border-right: 1px solid rgba(148,163,184,0.12);
      vertical-align: middle;
    }
    .res-sheet-table tbody tr:nth-child(even) td { background: rgba(15, 39, 66, 0.38); }
    .res-sheet-table tbody tr:hover td { background: rgba(0, 210, 255, 0.09); }
    .res-sheet-table tr.res-sec-banner td {
      background: linear-gradient(90deg, rgba(245,158,11,0.25), rgba(0,210,255,0.16)) !important;
      color: #fde68a; font-weight: 900; font-size: 11.5px; padding: 6px 9px;
      border-top: 2px solid rgba(251,191,36,0.48); border-bottom: 1px solid rgba(251,191,36,0.38);
    }
    .res-sheet-table tr.res-sec-banner.is-today-banner td {
      background: linear-gradient(90deg, rgba(16,185,129,0.34), rgba(0,210,255,0.22)) !important;
      border-top: 2px solid #10b981; border-bottom: 2px solid #10b981; color: #ecfdf5;
    }
    .res-date-collapse-btn {
      display: inline-flex; align-items: center; gap: 5px; cursor: pointer;
      padding: 2px 8px; border-radius: 6px; border: 1px solid rgba(251,191,36,0.45);
      background: rgba(4,16,30,0.65); color: #fde68a; font-size: 11px; font-weight: 900;
      transition: 0.12s;
    }
    .res-date-collapse-btn:hover { background: rgba(0,210,255,0.22); border-color: var(--cyan); color: #fff; }
    .res-sheet-table tr.res-row-cancelled td {
      background: rgba(239,68,68,0.16) !important; color: #fecaca;
    }
    .res-sheet-table tr.res-row-b2b td:first-child { border-inline-start: 3px solid #38bdf8; }
    .res-sheet-table tr.res-row-online td:first-child { border-inline-start: 3px solid #10b981; }
    .res-sheet-table tr.res-row-awaiting td { background: rgba(245,158,11,0.14) !important; }
    .res-sheet-table td.c-center { text-align: center; font-variant-numeric: tabular-nums; }
    .res-sheet-table td.c-num { text-align: end; font-variant-numeric: tabular-nums; font-weight: 700; white-space: nowrap; }
    .res-sheet-table td.c-zero { color: rgba(148,163,184,0.35); text-align: center; }
    .res-sheet-table tfoot tr td {
      background: #071e36 !important; color: #f8fafc; font-weight: 900;
      border-top: 2px solid #38bdf8; padding: 7px 6px; font-variant-numeric: tabular-nums;
      position: sticky; bottom: 0; z-index: 6;
    }

    /* Desktop One-Screen Fit: All 14 Column Headlines (19 physical columns) fit cleanly in 1 screen with zero horizontal cutoff! */
    @media (min-width: 1060px) {
      .container { max-width: 100%; padding: 8px 12px; }
      .res-sheet-table.res-fit-desktop {
        min-width: 0 !important; width: 100%; font-size: 11px; table-layout: auto;
      }
      .res-sheet-table.res-fit-desktop th {
        padding: 3px 3px; font-size: 10.5px; white-space: normal; line-height: 1.12;
      }
      .res-sheet-table.res-fit-desktop thead tr.res-th-row1 th { height: 36px; }
      .res-sheet-table.res-fit-desktop thead tr.res-th-row2 th { top: 36px; height: 22px; font-size: 9.5px; padding: 2px 2px; white-space: nowrap; }
      .res-sheet-table.res-fit-desktop td {
        padding: 4px 4px; font-size: 11px; line-height: 1.22;
      }
      .res-sheet-table.res-fit-desktop td.col-wrap {
        white-space: normal; word-break: break-word; overflow-wrap: anywhere;
      }
      .res-sheet-table.res-fit-desktop td.col-num-mini,
      .res-sheet-table.res-fit-desktop th.col-num-mini {
        width: 25px; min-width: 23px; max-width: 32px; padding-left: 2px; padding-right: 2px;
      }
      .res-sheet-table.res-fit-desktop .row-act-wrap .btn {
        padding: 2px 5px !important; font-size: 10px !important; border-radius: 6px;
      }
    }

    /* Interactive Reservations Month Calendar Grid */
    .res-cal-drawer {
      margin-top: 8px; padding: 10px; border-radius: 12px;
      background: rgba(5, 19, 35, 0.94); border: 1px solid rgba(0, 210, 255, 0.38);
    }
    .res-cal-grid {
      display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 5px; margin-top: 8px;
    }
    .res-cal-dow {
      text-align: center; font-size: 10.5px; font-weight: 900; color: var(--muted); padding: 4px 2px;
    }
    .res-cal-cell {
      min-height: 54px; padding: 5px 6px; border-radius: 9px; border: 1px solid rgba(148,163,184,0.16);
      background: rgba(11, 34, 57, 0.55); color: var(--text); cursor: pointer;
      display: flex; flex-direction: column; justify-content: space-between; align-items: flex-start;
      text-align: start; transition: 0.13s;
    }
    .res-cal-cell:hover { border-color: var(--cyan); transform: translateY(-1px); background: rgba(0,210,255,0.14); }
    .res-cal-cell.is-empty { background: transparent; border-color: transparent; cursor: default; pointer-events: none; min-height: 24px; }
    .res-cal-cell.has-trips { background: rgba(12, 52, 84, 0.82); border-color: rgba(56, 189, 248, 0.42); }
    .res-cal-cell.is-today {
      border: 2px solid #10b981 !important;
      background: linear-gradient(135deg, rgba(16,185,129,0.28), rgba(6,78,59,0.75)) !important;
      box-shadow: 0 0 14px rgba(16,185,129,0.28);
    }
    .res-cal-cell.is-active {
      border: 2px solid #fbbf24 !important;
      background: linear-gradient(135deg, rgba(245,158,11,0.26), rgba(12,52,84,0.92)) !important;
    }

    /* ERP v3.11 — Familiar Excel Workbook Desk Bar, Formula Strip & Sheet Tabs */
    .wb-desk-grid {
      display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 8px; margin-bottom: 10px;
    }
    .wb-desk-btn {
      display: flex; align-items: center; gap: 10px; padding: 10px 12px; border-radius: 11px;
      border: 1px solid var(--border); background: rgba(9, 28, 48, 0.9); color: var(--text);
      cursor: pointer; text-align: start; transition: 0.15s ease;
    }
    .wb-desk-btn:hover { border-color: var(--cyan); transform: translateY(-1px); }
    .wb-desk-btn.active {
      background: linear-gradient(135deg, rgba(16,185,129,0.22), rgba(0,210,255,0.16));
      border: 2px solid #10b981; box-shadow: 0 6px 18px rgba(16,185,129,0.16);
    }
    .wb-desk-ico {
      width: 36px; height: 36px; border-radius: 9px; display: grid; place-items: center;
      background: rgba(0,210,255,0.14); font-size: 18px; flex-shrink: 0;
    }
    .excel-formula-bar {
      display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap;
      padding: 7px 11px; border-radius: 9px 9px 0 0;
      background: #071b30; border: 1px solid rgba(125,211,252,0.26); border-bottom: none;
      font-size: 12px;
    }
    .excel-fx-tag {
      display: inline-flex; align-items: center; gap: 5px; padding: 2px 8px; border-radius: 5px;
      background: rgba(16,185,129,0.18); border: 1px solid rgba(16,185,129,0.4);
      color: #6ee7b7; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-weight: 900; font-size: 11.5px;
    }
    .excel-tabs-bar {
      display: flex; align-items: stretch; gap: 3px; overflow-x: auto;
      padding: 5px 8px 0; background: #061628;
      border: 1px solid rgba(125,211,252,0.24); border-radius: 0 0 10px 10px;
      scrollbar-width: thin;
    }
    .excel-tabs-bar.top-attached {
      border-radius: 0; border-bottom: none; padding-top: 6px;
    }
    .excel-sheet-tab {
      border: 1px solid rgba(148,163,184,0.22); border-bottom: none;
      background: rgba(15, 38, 64, 0.82); color: #cbd5e1;
      padding: 7px 13px; border-radius: 8px 8px 0 0;
      font-size: 12px; font-weight: 800; white-space: nowrap; cursor: pointer;
      display: inline-flex; align-items: center; gap: 6px; transition: 0.12s;
    }
    .excel-sheet-tab:hover { background: rgba(0,210,255,0.14); color: #fff; }
    .excel-sheet-tab.active {
      background: #0d3328; color: #6ee7b7;
      border-color: #10b981; border-top: 3px solid #10b981;
      font-weight: 900;
    }
    .quick-sheet-tiles {
      display: grid; grid-template-columns: repeat(auto-fit, minmax(175px, 1fr)); gap: 8px;
    }
    .quick-sheet-tile {
      padding: 9px 11px; border-radius: 10px; border: 1px solid var(--border);
      background: rgba(6,21,38,0.82); color: var(--text); cursor: pointer;
      text-align: start; display: flex; flex-direction: column; gap: 3px; transition: 0.14s;
    }
    .quick-sheet-tile:hover { border-color: #10b981; background: rgba(16,185,129,0.12); transform: translateY(-1px); }

    /* Classic Light Excel Paper Sheet Theme (`body.sheet-paper-mode`) for Daytime Office Accounting & Reservations */
    body.sheet-paper-mode {
      --bg: #eef2f6;
      --surface: #ffffff;
      --surface-2: #f8fafc;
      --border: #cbd5e1;
      --text: #0f172a;
      --muted: #475569;
      --cyan: #0369a1;
      --teal: #047857;
      background: #eef2f6;
      color: #0f172a;
    }
    body.sheet-paper-mode .topbar {
      background: #0f3d2e; color: #ffffff; border-bottom: 2px solid #059669;
    }
    body.sheet-paper-mode .topbar .btn { background: rgba(255,255,255,0.13); color: #fff; border-color: rgba(255,255,255,0.28); }
    body.sheet-paper-mode .topbar .btn-primary { background: #38bdf8; color: #041322; }
    body.sheet-paper-mode .topbar .btn-emerald { background: #10b981; color: #fff; }
    body.sheet-paper-mode .topbar .btn-amber { background: #f59e0b; color: #0f172a; }
    body.sheet-paper-mode .card,
    body.sheet-paper-mode .profile-card,
    body.sheet-paper-mode .trip-mobile-card,
    body.sheet-paper-mode .res-horizon-card,
    body.sheet-paper-mode .wb-desk-btn,
    body.sheet-paper-mode .quick-sheet-tile,
    body.sheet-paper-mode .res-cal-drawer {
      background: #ffffff !important; color: #0f172a !important;
      border-color: #cbd5e1 !important; box-shadow: 0 2px 8px rgba(15,23,42,0.06);
    }
    body.sheet-paper-mode .res-cal-cell {
      background: #f8fafc; color: #0f172a; border-color: #cbd5e1;
    }
    body.sheet-paper-mode .res-cal-cell.has-trips {
      background: #e0f2fe; border-color: #38bdf8;
    }
    body.sheet-paper-mode .wb-desk-btn.active,
    body.sheet-paper-mode .res-horizon-card.active {
      background: #ecfdf5 !important; border-color: #059669 !important;
    }
    body.sheet-paper-mode select,
    body.sheet-paper-mode input {
      background: #ffffff; color: #0f172a; border-color: #94a3b8;
    }
    body.sheet-paper-mode .pos { color: #047857 !important; }
    body.sheet-paper-mode .neg { color: #be123c !important; }
    body.sheet-paper-mode .pill { background: #e0f2fe; color: #0369a1; border-color: #7dd3fc; }
    body.sheet-paper-mode .excel-formula-bar { background: #f1f5f9; border-color: #94a3b8; color: #0f172a; }
    body.sheet-paper-mode .excel-fx-tag { background: #dcfce7; color: #166534; border-color: #86efac; }
    body.sheet-paper-mode .excel-tabs-bar { background: #e2e8f0; border-color: #94a3b8; }
    body.sheet-paper-mode .excel-sheet-tab { background: #cbd5e1; color: #1e293b; border-color: #94a3b8; }
    body.sheet-paper-mode .excel-sheet-tab.active { background: #ffffff; color: #065f46; border-color: #059669; border-top: 3px solid #059669; }
    body.sheet-paper-mode .res-sheet-wrap,
    body.sheet-paper-mode .table-wrap { background: #ffffff; border-color: #94a3b8; }
    body.sheet-paper-mode .res-sheet-table th,
    body.sheet-paper-mode table th {
      background: #14532d; color: #ffffff; border: 1px solid #166534;
    }
    body.sheet-paper-mode .res-sheet-table th.grp-pax,
    body.sheet-paper-mode .res-sheet-table th.grp-cyr { background: #1e3a8a; color: #ffffff; }
    body.sheet-paper-mode .res-sheet-table th.grp-act,
    body.sheet-paper-mode .res-sheet-table th.grp-jet,
    body.sheet-paper-mode .res-sheet-table th.grp-inc { background: #065f46; color: #ffffff; }
    body.sheet-paper-mode .res-sheet-table th.grp-exp { background: #991b1b; color: #ffffff; }
    body.sheet-paper-mode .res-sheet-table th.grp-bal { background: #92400e; color: #ffffff; }
    body.sheet-paper-mode .res-sheet-table td,
    body.sheet-paper-mode table td {
      color: #0f172a !important; border: 1px solid #cbd5e1; background: #ffffff;
    }
    body.sheet-paper-mode .res-sheet-table tbody tr:nth-child(even) td { background: #f8fafc; }
    body.sheet-paper-mode .res-sheet-table tbody tr:hover td { background: #e0f2fe !important; }
    body.sheet-paper-mode .res-sheet-table tr.res-sec-banner td {
      background: #fef3c7 !important; color: #78350f !important; border-color: #f59e0b;
    }
    body.sheet-paper-mode .res-date-collapse-btn {
      background: #ffffff; color: #78350f; border-color: #d97706;
    }
    body.sheet-paper-mode .res-sheet-table tr.res-row-cancelled td {
      background: #fee2e2 !important; color: #991b1b !important;
    }
    body.sheet-paper-mode .res-sheet-table tfoot tr td {
      background: #dcfce7 !important; color: #064e3b !important; border-top: 2px solid #059669;
    }

    body.role-seller #appSub,
    body.role-seller #permPills,
    body.role-seller #roleBannerExtraBtns,
    body.role-seller #fabFeedback,
    body.role-seller #workbookDeskSlot { display: none !important; }
    body.role-seller #roleBanner { padding: 10px 13px; margin-bottom: 10px; }

    /* Enhanced Mobile & Tablet Responsive UX */
    .mob-only-flex { display: none; }
    @media (max-width: 920px) {
      .bottom-dock.ready { display: flex; box-shadow: 0 -8px 24px rgba(0,0,0,0.45); }
      body { padding-bottom: 108px; }
      body.role-seller #navTabs { display: none; }
      #fabFeedback { bottom: 74px !important; right: 12px !important; padding: 8px 12px !important; font-size: 11.5px !important; }
      .res-horizon-grid {
        display: flex; overflow-x: auto; gap: 8px; padding-bottom: 6px; scroll-snap-type: x mandatory;
      }
      .res-horizon-card {
        min-width: 205px; flex-shrink: 0; scroll-snap-align: start; padding: 10px 12px;
      }
      .wb-desk-grid {
        display: flex; overflow-x: auto; gap: 8px; padding-bottom: 4px;
      }
      .wb-desk-btn { min-width: 215px; flex-shrink: 0; padding: 8px 10px; }
      .res-sheet-wrap.res-freeze-pane { max-height: 74vh; }
    }
    @media (max-width: 680px) {
      .mob-only-flex { display: flex; }
      .hide-on-mob { display: none !important; }
      .topbar { padding: 8px 10px; gap: 8px; }
      .brand h1 { font-size: 13px; line-height: 1.2; }
      #appSub, #permPills, #siteBtn, #installTopBtn { display: none !important; }
      .topbar > div:last-child {
        width: 100%; overflow-x: auto; flex-wrap: nowrap !important; padding-bottom: 2px; gap: 5px !important;
      }
      .topbar .btn { padding: 6px 9px; font-size: 11px; flex-shrink: 0; }
      #roleBanner { padding: 9px 11px !important; margin-bottom: 8px !important; }
      #welcomeScope { font-size: 11px !important; }
      .kpi-val { font-size: 18px; }
      .container { padding: 8px; }
      .card { padding: 11px; border-radius: 12px; }
      .grid-2, .grid-3 { grid-template-columns: 1fr; }
      .res-cal-cell { min-height: 46px; padding: 4px; }
      .trip-mobile-card { padding: 12px; gap: 8px; border-radius: 13px; }
      .trip-mobile-card .btn { min-height: 36px; padding: 6px 10px !important; font-size: 11.5px !important; }
      .res-filters-collapsible.mob-collapsed { display: none !important; }
      select, input { font-size: 15px; min-height: 40px; }
    }

    /* Universal Clickable Report & Schedule Ledger Rows (ERP v3.16) */
    .clickable-schedule-title {
      cursor: pointer; display: inline-flex; align-items: center; gap: 6px;
      transition: color 0.14s ease;
    }
    .clickable-schedule-title:hover { color: #38bdf8 !important; text-decoration: underline; }
    tr.clickable-report-row { cursor: pointer; transition: background 0.12s ease; }
    tr.clickable-report-row:hover td { background: rgba(0, 210, 255, 0.15) !important; }
    body.sheet-paper-mode tr.clickable-report-row:hover td { background: #dbeafe !important; }
    .ledger-open-hint {
      display: inline-flex; align-items: center; gap: 3px; font-size: 10px; font-weight: 800;
      padding: 1px 6px; border-radius: 999px; border: 1px solid rgba(56,189,248,0.45);
      background: rgba(14,165,233,0.14); color: #7dd3fc; white-space: nowrap;
    }
    body.sheet-paper-mode .ledger-open-hint {
      background: #e0f2fe; color: #0369a1; border-color: #38bdf8;
    }

    /* ERP v3.17 — Unified 2-Level Departmental Pillar Navigation, Breadcrumbs & Clickable Dashboard */
    .erp-nav-hub {
      margin-bottom: 8px; padding: 10px 12px; border-radius: 13px;
      background: linear-gradient(135deg, rgba(6, 22, 40, 0.94), rgba(10, 34, 58, 0.88));
      border: 1px solid rgba(56, 189, 248, 0.28);
      box-shadow: 0 6px 18px rgba(0, 0, 0, 0.22);
    }
    body.sheet-paper-mode .erp-nav-hub {
      background: #ffffff !important; border-color: #cbd5e1 !important;
      box-shadow: 0 2px 8px rgba(15, 23, 42, 0.06);
    }
    .erp-breadcrumb-bar {
      display: flex; justify-content: space-between; align-items: center; gap: 8px;
      flex-wrap: wrap; padding-bottom: 8px; margin-bottom: 9px;
      border-bottom: 1px solid rgba(148, 163, 184, 0.16);
    }
    body.sheet-paper-mode .erp-breadcrumb-bar { border-bottom-color: #e2e8f0; }
    .erp-pillar-bar {
      display: grid; grid-template-columns: repeat(auto-fit, minmax(185px, 1fr)); gap: 7px;
    }
    .erp-pillar-btn {
      display: flex; align-items: center; gap: 9px; padding: 9px 11px; border-radius: 11px;
      border: 1px solid rgba(148, 163, 184, 0.22); background: rgba(9, 29, 50, 0.88);
      color: var(--text); cursor: pointer; text-align: start; transition: 0.15s ease;
      position: relative;
    }
    .erp-pillar-btn:hover {
      border-color: var(--cyan); background: rgba(0, 210, 255, 0.13); transform: translateY(-1px);
    }
    .erp-pillar-btn.active {
      background: linear-gradient(135deg, rgba(16, 185, 129, 0.25), rgba(0, 210, 255, 0.18));
      border: 2px solid #10b981; box-shadow: 0 5px 15px rgba(16, 185, 129, 0.18);
    }
    body.sheet-paper-mode .erp-pillar-btn {
      background: #f8fafc !important; color: #0f172a !important; border-color: #cbd5e1 !important;
    }
    body.sheet-paper-mode .erp-pillar-btn:hover {
      background: #e0f2fe !important; border-color: #0284c7 !important;
    }
    body.sheet-paper-mode .erp-pillar-btn.active {
      background: #ecfdf5 !important; border-color: #059669 !important;
    }
    .erp-pillar-ico {
      width: 34px; height: 34px; border-radius: 9px; display: grid; place-items: center;
      background: rgba(0, 210, 255, 0.14); font-size: 17px; flex-shrink: 0;
    }
    body.sheet-paper-mode .erp-pillar-ico { background: #e0f2fe; }
    .tabs.subtabs-focused {
      padding: 6px 8px; border-radius: 11px; margin-bottom: 11px;
      background: rgba(6, 20, 36, 0.78); border: 1px solid rgba(125, 211, 252, 0.2);
      align-items: center;
    }
    body.sheet-paper-mode .tabs.subtabs-focused {
      background: #f1f5f9 !important; border-color: #cbd5e1 !important;
    }
    body.sheet-paper-mode .tab-btn {
      background: #ffffff; color: #1e293b; border-color: #cbd5e1;
    }
    body.sheet-paper-mode .tab-btn.active {
      background: #059669; color: #ffffff; border-color: #047857;
    }
    .dash-click-card {
      cursor: pointer; position: relative;
      transition: transform 0.15s ease, border-color 0.15s ease, box-shadow 0.15s ease;
    }
    .dash-click-card:hover {
      transform: translateY(-2px);
      border-color: var(--cyan) !important;
      box-shadow: 0 8px 22px rgba(0, 210, 255, 0.16);
    }
    body.sheet-paper-mode .dash-click-card:hover {
      border-color: #0284c7 !important;
      box-shadow: 0 6px 16px rgba(2, 132, 199, 0.15);
    }
    .dash-open-chip {
      display: inline-flex; align-items: center; gap: 3px; font-size: 10px; font-weight: 800;
      padding: 2px 7px; border-radius: 999px; background: rgba(0, 210, 255, 0.14);
      border: 1px solid rgba(56, 189, 248, 0.38); color: #7dd3fc; white-space: nowrap;
    }
    body.sheet-paper-mode .dash-open-chip {
      background: #e0f2fe; color: #0369a1; border-color: #7dd3fc;
    }
    .dash-hub-grid {
      display: grid; grid-template-columns: repeat(auto-fit, minmax(225px, 1fr)); gap: 9px; margin-bottom: 14px;
    }
    .dash-cell-link {
      cursor: pointer; text-decoration: underline; text-decoration-style: dotted;
      text-underline-offset: 3px;
    }
    .dash-cell-link:hover { color: #38bdf8 !important; }
    .quick-jump-item {
      display: flex; justify-content: space-between; align-items: center; gap: 10px;
      width: 100%; padding: 9px 12px; border-radius: 10px; border: 1px solid var(--border);
      background: rgba(8, 27, 46, 0.85); color: var(--text); cursor: pointer; text-align: start;
      transition: 0.12s ease;
    }
    .quick-jump-item:hover {
      border-color: var(--cyan); background: rgba(0, 210, 255, 0.14);
    }
    body.sheet-paper-mode .quick-jump-item {
      background: #f8fafc; color: #0f172a; border-color: #cbd5e1;
    }
    body.sheet-paper-mode .quick-jump-item:hover {
      background: #e0f2fe; border-color: #0284c7;
    }
    @media (max-width: 920px) {
      .erp-pillar-bar {
        display: flex; overflow-x: auto; gap: 7px; padding-bottom: 4px; scroll-snap-type: x mandatory;
      }
      .erp-pillar-btn { min-width: 195px; flex-shrink: 0; scroll-snap-align: start; padding: 8px 10px; }
    }
  </style>
</head>
<body>

<header class="topbar">
  <div class="brand" style="cursor:pointer;" onclick="if(STATE.user){goHomeErpNav();}" title="Click to return to Main Dashboard / Home">
    <div class="brand-crest-wrap" title="Sea College Dive Club — Official Sharm El Sheikh Crest">
      <img src="/assets/images/erp-brand-crest.webp" onerror="this.onerror=null;this.src='/assets/images/logo.png';" alt="Sea College Dive Club Logo" class="brand-crest-img" width="44" height="44">
    </div>
    <div>
      <div class="brand-overline">
        <span>⚓ PADI 5★ DIVE RESORT • CDWS SHARM EL SHEIKH</span>
        <span class="pill" style="padding:1px 7px;font-size:10px;background:rgba(16,185,129,0.2);color:#34d399;border-color:rgba(16,185,129,0.45);">📗 SHEETS v3.17 LIVE</span>
      </div>
      <h1 id="appTitle">SEA COLLEGE DIVE CLUB — Reservations &amp; Accounting Sheets</h1>
      <p id="appSub">RESERVATION • OPERTION • TRANSFIR • الخزينة • اجمالى الايراد • ACC P&amp;L</p>
    </div>
  </div>
  <div style="display:flex;align-items:center;gap:7px;flex-wrap:wrap;">
    <button type="button" id="quickJumpTopBtn" class="btn btn-primary" style="display:none;font-weight:900;" onclick="openQuickJumpModal()" title="Quick Jump to Any Screen, Sheet, Client or Supplier (Ctrl+K)">🔍 <span id="quickJumpTopLbl">Quick Jump</span></button>
    <a href="/erp-admin" id="adminPortalTopBtn" class="btn btn-amber" style="display:none;border-color:rgba(251,191,36,0.65);">⚙️ Control Portal</a>
    <button type="button" id="sheetThemeBtn" class="btn" style="font-weight:800;border-color:rgba(16,185,129,0.5);" onclick="toggleSheetPaperTheme()" title="Switch between Classic Excel Light Sheet & Night Mode">☀️ شيت فاتح / Excel</button>
    <button type="button" id="inboxTopBtn" class="btn" style="display:none;position:relative;border-color:rgba(251,191,36,0.45);" onclick="openCompanyInboxTab()">📨 <span id="inboxTopLbl">Inbox</span> <span id="inboxCountBadge" class="notif-badge" style="display:none;">0</span></button>
    <button type="button" id="notifBtn" class="btn" style="display:none;position:relative;" onclick="openNotificationsModal()">🔔 <span id="notifCountBadge" class="notif-badge" style="display:none;">0</span></button>
    <button type="button" id="userBadge" class="btn" style="display:none;padding:5px 11px;border-radius:999px;" onclick="navigateErpTab('my_profile')"></button>
    <a href="/downloads/sea-college-erp.apk" id="apkTopBtn" class="btn btn-emerald" title="Download Official Signed Android APK">📲 APK</a>
    <button type="button" id="installTopBtn" class="btn btn-emerald" onclick="triggerInstallApp()">📲 Install</button>
    <button type="button" class="btn" id="langBtn" style="font-weight:900;border-color:rgba(0,210,255,0.45);" onclick="toggleLang()">🇪🇬 عربي / AR</button>
    <a href="/" class="btn" id="siteBtn">🌐 Website</a>
    <button type="button" class="btn btn-amber" id="logoutBtn" style="display:none;" onclick="doLogout()">Logout</button>
  </div>
</header>

<main class="container">
  <!-- ================= LOGIN VIEW (1-TAP EASY PHOTO LOGIN FOR SELLERS & STAFF) ================= -->
  <section id="loginView" class="login-box card" style="display:none;max-width:560px;">
    <div class="login-hero-brand">
      <div class="login-hero-crest">
        <img src="/assets/images/erp-brand-crest.webp" onerror="this.onerror=null;this.src='/assets/images/logo.png';" alt="Sea College Dive Club Official Emblem" width="80" height="80">
      </div>
      <div style="font-size:10.5px;font-weight:900;letter-spacing:1.1px;color:#fde68a;text-transform:uppercase;">⚓ EST. SHARM EL SHEIKH • PADI 5★ DIVE RESORT</div>
      <div style="font-size:19px;font-weight:900;color:#f8fafc;margin-top:2px;">SEA COLLEGE DIVE CLUB</div>
      <div style="font-size:11.5px;color:#93c5fd;margin-top:2px;">نادي سي كوليدج للغوص والرحلات البحرية والسفاري — شرم الشيخ</div>
    </div>
    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:8px;">
      <h2 style="font-size:17.5px;" id="loginHeading">👋 تسجيل الدخول السريع • Staff &amp; Verified Guest Sign In</h2>
      <div style="display:flex;gap:6px;flex-wrap:wrap;">
        <a href="/downloads/sea-college-erp.apk" class="btn btn-emerald">📲 Android APK</a>
        <button type="button" class="btn" onclick="toggleLang()">🌍 عربي / EN</button>
      </div>
    </div>
    <p style="font-size:12.5px;color:var(--muted);margin-bottom:8px;" id="loginDesc">
      اضغط على اسمك بالأسفل أو اكتب اسم المستخدم / بريد العميل المؤكد • Tap your staff profile or sign in with your Verified Guest Email!
    </p>
    <div style="margin-bottom:11px;padding:7px 11px;border-radius:9px;background:rgba(16,185,129,0.1);border:1px solid rgba(16,185,129,0.32);font-size:11.5px;color:#a7f3d0;">
      🔒 <b>Verified Club Members &amp; Team Only:</b> Guest accounts are created automatically when your Sea College booking is confirmed (no public spam sign-ups).
    </div>
    <form onsubmit="doLogin(event)" class="grid" style="gap:11px;">
      <div>
        <label id="lblUser" style="font-weight:700;color:var(--text);">👤 اسم المستخدم أو إيميل الضيف • Username or Verified Guest Email</label>
        <input type="text" id="inpUser" required autocomplete="username" style="font-size:15px;padding:11px;font-weight:700;" placeholder="Tap your name below or enter username / guest email">
      </div>
      <div>
        <label id="lblPass" style="font-weight:700;color:var(--text);">🔑 كلمة المرور • Password</label>
        <div style="display:flex;gap:6px;">
          <input type="password" id="inpPass" required autocomplete="current-password" style="font-size:15px;padding:11px;" placeholder="••••••••••••">
          <button type="button" class="btn" style="padding:0 13px;font-size:15px;" onclick="const p=document.getElementById('inpPass');p.type=p.type==='password'?'text':'password';" title="Show / Hide Password">👁️</button>
        </div>
      </div>
      <div id="loginErr" style="color:var(--rose);font-size:13px;font-weight:700;display:none;"></div>
      <button type="submit" class="btn btn-primary" style="justify-content:center;padding:13px;font-size:15px;font-weight:900;border-radius:12px;" id="btnSignIn">
        🔐 دخول الآن • Sign In
      </button>
    </form>

    <div style="margin-top:15px;border-top:1px solid var(--border);padding-top:12px;">
      <div style="font-size:12.5px;color:var(--cyan);font-weight:800;margin-bottom:8px;">
        ⚡ اضغط على اسمك للدخول السريع • 1-Tap Select Your Account:
      </div>
      <div id="roleDirectoryList" style="display:grid;gap:8px;max-height:310px;overflow-y:auto;"></div>
    </div>
  </section>

  <!-- ================= AUTHENTICATED APP SHELL ================= -->
  <section id="appView" style="display:none;">
    <div id="roleBanner" class="card" style="margin-bottom:10px;padding:11px 14px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;background:linear-gradient(90deg,rgba(0,210,255,0.12),rgba(16,185,129,0.08));">
      <div style="display:flex;align-items:center;gap:11px;flex-wrap:wrap;">
        <div id="welcomeAvatar"></div>
        <div>
          <div style="font-size:15.5px;font-weight:800;" id="welcomeName"></div>
          <div style="font-size:11.5px;color:var(--muted);margin-top:2px;" id="welcomeScope"></div>
          <div id="welcomeContacts" style="display:flex;gap:6px;flex-wrap:wrap;margin-top:5px;"></div>
        </div>
      </div>
      <div id="roleBannerExtraBtns" style="display:flex;flex-direction:column;align-items:flex-end;gap:6px;">
        <div id="roleBannerStaffQuickBtns" style="display:flex;gap:6px;flex-wrap:wrap;">
          <a href="/erp-admin" class="btn btn-amber" id="btnBannerAdminPortal" style="display:none;border-color:rgba(251,191,36,0.65);">⚙️ لوحة التحكم الشاملة (/erp-admin)</a>
          <button type="button" class="btn btn-emerald" id="btnBannerMyStatement" onclick="openMyOwnStatement()">📒 My Statement &amp; Balance</button>
          <button type="button" class="btn btn-amber" id="btnBannerRewards" onclick="openStaffRewardsTab()">🎁 Bonus &amp; Allowances</button>
          <button type="button" class="btn" id="btnBannerInbox" onclick="openCompanyInboxTab()">📨 Inbox</button>
          <button type="button" class="btn" onclick="STATE.activeTab='my_profile';renderApp();">👤 My Profile</button>
          <button type="button" class="btn" id="btnBannerTeamDir" onclick="STATE.activeTab='team_profiles';renderApp();">👥 Team Directory</button>
        </div>
        <div id="permPills" style="display:flex;gap:5px;flex-wrap:wrap;"></div>
      </div>
    </div>

    <div id="globalSystemAnnouncementSlot"></div>
    <div id="pinnedInboxBannerSlot"></div>
    <div id="workbookDeskSlot"></div>
    <nav id="navTabs" class="tabs"></nav>
    <div id="tabContent"></div>
  </section>
</main>

<!-- User Profile Edit / Create Modal -->
<div id="profileEditModal" style="display:none;position:fixed;inset:0;z-index:130;background:rgba(3,12,24,0.85);padding:14px;align-items:center;justify-content:center;overflow-y:auto;">
  <div class="card" style="width:100%;max-width:540px;max-height:92vh;overflow-y:auto;">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
      <h3 style="font-size:16px;" id="profModalTitle">👤 Edit User Profile</h3>
      <button type="button" class="btn" onclick="closeProfileModal()">✕</button>
    </div>
    <form onsubmit="submitProfileForm(event)" class="grid" style="gap:10px;">
      <input type="hidden" id="pfMode" value="update">
      <input type="hidden" id="pfTargetUser" value="">
      <input type="hidden" id="pfAvatarDataUrl" value="">

      <div style="display:flex;align-items:center;gap:14px;padding:10px;border-radius:11px;background:rgba(6,21,38,0.65);border:1px solid var(--border);">
        <div id="pfPreviewBox"></div>
        <div style="flex:1;">
          <label style="color:var(--cyan);font-weight:700;">📷 Profile Photo (Camera or Gallery)</label>
          <input type="file" id="pfPhotoInput" accept="image/*" onchange="previewProfilePhoto(this)" style="font-size:12px;padding:6px;">
          <div style="font-size:11px;color:var(--muted);margin-top:4px;">Auto-crops &amp; optimizes square portrait cleanly for mobile speed.</div>
        </div>
      </div>

      <div id="pfCreateUsernameRow" style="display:none;grid-template-columns:1fr 1fr;gap:8px;">
        <div>
          <label>Username (Login ID) *</label>
          <input type="text" id="pfNewUsername" placeholder="e.g. rami.sales">
        </div>
        <div>
          <label>Initial Password *</label>
          <input type="text" id="pfInitPass" placeholder="Min 6 chars (e.g. Rami@2026)">
        </div>
      </div>

      <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
        <div>
          <label>Full Name (English) *</label>
          <input type="text" id="pfNameEn" required placeholder="e.g. Islam Samir">
        </div>
        <div>
          <label>Full Name (Arabic)</label>
          <input type="text" id="pfNameAr" dir="rtl" placeholder="مثال: إسلام سمير">
        </div>
      </div>

      <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
        <div>
          <label>Job Title (English)</label>
          <input type="text" id="pfTitleEn" placeholder="e.g. Founder & Managing Owner">
        </div>
        <div>
          <label>Job Title (Arabic)</label>
          <input type="text" id="pfTitleAr" dir="rtl" placeholder="مثال: المؤسس والشريك المالك">
        </div>
      </div>

      <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
        <div>
          <label>📞 Phone / WhatsApp Number</label>
          <input type="tel" id="pfPhone" placeholder="+20 10 00344544">
        </div>
        <div>
          <label>✉️ Email Address</label>
          <input type="email" id="pfEmail" placeholder="name@seacollegediveclub.com">
        </div>
      </div>

      <div id="pfAdminScopeBox" style="display:none;padding:10px;border-radius:10px;background:rgba(0,210,255,0.06);border:1px solid var(--border);">
        <div style="font-size:11px;font-weight:800;color:var(--cyan);margin-bottom:8px;">🛡️ ROLE &amp; DATA ACCESS AUTHORITIES (OWNER / ADMIN)</div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
          <div>
            <label>Role Authority</label>
            <select id="pfRoleCode"></select>
          </div>
          <div>
            <label>Branch Scope</label>
            <select id="pfBranchScope">
              <option value="ALL">ALL BRANCHES</option>
              <option value="CYRENE">CYRENE</option>
              <option value="DREAMS_FAYROUZ">DREAMS_FAYROUZ</option>
              <option value="JETTY">JETTY</option>
              <option value="JAZ">JAZ</option>
              <option value="WEBSITE">WEBSITE</option>
            </select>
          </div>
          <div>
            <label>Vessel Scope (ALL or CSV)</label>
            <input type="text" id="pfVesselScope" placeholder="ALL or OCEANO,OMAR_4">
          </div>
          <div>
            <label>Sales Rep Filter Code</label>
            <input type="text" id="pfRepScope" placeholder="e.g. ADEL, FADY (or empty)">
          </div>
        </div>
      </div>

      <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
        <div>
          <label>Bio / Shift / Certification Notes</label>
          <input type="text" id="pfBio" placeholder="Optional PADI #, shift, or contact note">
        </div>
        <div id="pfPassResetCol">
          <label>Change Password (Optional)</label>
          <input type="password" id="pfNewPass" autocomplete="new-password" placeholder="Leave blank to keep current">
        </div>
      </div>

      <div id="pfErr" style="color:var(--rose);font-size:12px;display:none;"></div>
      <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:4px;">
        <button type="button" class="btn" onclick="closeProfileModal()">Cancel</button>
        <button type="submit" id="pfSaveBtn" class="btn btn-primary">💾 Save User Profile</button>
      </div>
    </form>
  </div>
</div>

<!-- Floating Staff Trial Feedback Button -->
<button type="button" id="fabFeedback" onclick="openFeedbackModal()" style="display:none;position:fixed;bottom:18px;left:18px;z-index:90;background:linear-gradient(135deg,#6366f1,#0284c7);color:#fff;border:none;padding:11px 16px;border-radius:999px;font-weight:800;font-size:13px;cursor:pointer;box-shadow:0 8px 24px rgba(0,0,0,0.45);">
  🧪 Send Trial Note / Improve
</button>

<!-- Trial Feedback Modal -->
<div id="feedbackModal" style="display:none;position:fixed;inset:0;z-index:120;background:rgba(3,12,24,0.82);padding:16px;align-items:center;justify-content:center;">
  <div class="card" style="width:100%;max-width:460px;">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
      <h3 style="font-size:16px;">🧪 Pilot Trial Feedback & Improvement</h3>
      <button type="button" class="btn" onclick="document.getElementById('feedbackModal').style.display='none'">✕</button>
    </div>
    <p style="font-size:12px;color:var(--muted);margin-bottom:12px;">
      Spotted an issue, missing price/hotel rule, or idea to make your daily work faster? Send it directly to Management & the AI Engineering Team!
    </p>
    <form onsubmit="submitTrialFeedback(event)" class="grid" style="gap:10px;">
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
        <div>
          <label>Feedback Type</label>
          <select id="fbType">
            <option value="IMPROVEMENT">💡 Feature / Workflow Idea</option>
            <option value="BUG">🐞 Bug / Error</option>
            <option value="ACCOUNTING_RULE">⚖️ Accounting / Price Rule</option>
            <option value="UX_SPEED">📱 Mobile Screen / Speed</option>
          </select>
        </div>
        <div>
          <label>Priority</label>
          <select id="fbPrio">
            <option value="NORMAL">Normal</option>
            <option value="HIGH">🔥 Urgent / Blocker</option>
          </select>
        </div>
      </div>
      <div>
        <label>Your Note (Arabic or English)</label>
        <input type="text" id="fbMsg" required placeholder="اكتب ملاحظتك أو اقتراحك هنا / Describe what to improve...">
      </div>
      <button type="submit" class="btn btn-primary" style="justify-content:center;padding:10px;">🚀 Submit Feedback to Pilot Log</button>
    </form>
  </div>
</div>

<!-- Install to Phone Guide Modal -->
<div id="installModal" style="display:none;position:fixed;inset:0;z-index:120;background:rgba(3,12,24,0.82);padding:16px;align-items:center;justify-content:center;">
  <div class="card" style="width:100%;max-width:460px;">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
      <h3 style="font-size:16px;">📲 Install Sea College App on Your Phone</h3>
      <button type="button" class="btn" onclick="document.getElementById('installModal').style.display='none'">✕</button>
    </div>
    <div style="font-size:13px;line-height:1.6;display:grid;gap:10px;">
      <div style="padding:12px;border-radius:11px;background:linear-gradient(135deg,rgba(16,185,129,0.18),rgba(245,158,11,0.12));border:1px solid rgba(16,185,129,0.5);">
        <div style="font-weight:900;color:#6ee7b7;margin-bottom:5px;">🤖 Android Direct APK (تثبيت مباشر لأندرويد):</div>
        <div style="font-size:12px;color:#e2e8f0;margin-bottom:8px;">Download &amp; install the signed native Android app (<code>SeaCollege-ERP-v3.8.apk</code>) with QR camera &amp; instant notifications:</div>
        <a href="/downloads/sea-college-erp.apk" class="btn btn-emerald" style="width:100%;justify-content:center;padding:10px;font-weight:900;">⬇️ Download SeaCollege-ERP-v3.8.apk</a>
      </div>
      <div style="padding:10px;border-radius:9px;background:rgba(0,210,255,0.08);border:1px solid var(--border);">
        <b>🍎 iPhone / iPad (Safari):</b><br>
        1. Tap the <b>Share</b> icon (⬆️) at the bottom of Safari.<br>
        2. Scroll down and tap <b>"Add to Home Screen" (إضافة إلى الشاشة الرئيسية)</b>.<br>
        3. Tap <b>Add</b> — the <b>SeaCollege ERP</b> icon launches full-screen like a native app!
      </div>
      <div style="padding:10px;border-radius:9px;background:rgba(16,185,129,0.08);border:1px solid var(--border);">
        <b>🤖 Android (Chrome Web App):</b><br>
        Or tap the <b>⋮ Menu</b> in Chrome &rarr; <b>"Install App"</b>.
      </div>
    </div>
  </div>
</div>

<!-- Product / Client QR & Social Media Share Modal -->
<div id="productQrModal" class="modal-backdrop">
  <div class="card" style="width:100%;max-width:490px;text-align:center;">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
      <h3 style="font-size:15px;" id="pqrTitle">📱 Scan or Share Personal Booking Link</h3>
      <button type="button" class="btn" onclick="document.getElementById('productQrModal').style.display='none'">✕</button>
    </div>
    <p style="font-size:12px;color:var(--muted);margin-bottom:10px;" id="pqrSub"></p>
    <input type="hidden" id="pqrItemCode" value="">
    <div id="pqrPromoControls" style="margin-bottom:12px;padding:9px 10px;border-radius:10px;background:rgba(245,158,11,0.09);border:1px solid rgba(245,158,11,0.35);text-align:left;">
      <div style="font-size:11.5px;font-weight:800;color:#fde68a;margin-bottom:6px;">🎁 Attach Special Discount to Share Link &amp; QR (Optional)</div>
      <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;">
        <select id="pqrDiscType" style="width:128px;padding:6px;" onchange="if(this.value==='NONE'){document.getElementById('pqrDiscVal').value='0';applyPromoToProductQrModal();}">
          <option value="NONE">No Discount</option>
          <option value="PERCENT">Percentage (%)</option>
          <option value="AMOUNT">Fixed Amount (€)</option>
        </select>
        <input type="number" step="0.5" min="0" id="pqrDiscVal" value="0" style="width:86px;padding:6px;" placeholder="e.g. 10">
        <button type="button" class="btn btn-amber" onclick="applyPromoToProductQrModal()">✨ Apply Promo</button>
      </div>
    </div>
    <div id="pqrSvgWrap" class="qr-box" style="margin:0 auto 12px;"></div>
    <div style="font-size:11.5px;word-break:break-all;color:var(--cyan);margin-bottom:12px;font-weight:700;" id="pqrUrlTxt"></div>
    <div style="display:flex;gap:7px;justify-content:center;flex-wrap:wrap;">
      <a id="pqrWaBtn" href="https://wa.me/" target="_blank" rel="noopener" class="btn btn-emerald">💬 WhatsApp</a>
      <a id="pqrFbBtn" href="https://www.facebook.com/sharer/sharer.php" target="_blank" rel="noopener" class="btn" style="border-color:#3b82f6;color:#93c5fd;">📘 Facebook</a>
      <a id="pqrTgBtn" href="https://t.me/share/url" target="_blank" rel="noopener" class="btn" style="border-color:#38bdf8;color:#7dd3fc;">✈️ Telegram</a>
      <button type="button" class="btn btn-primary" onclick="shareNativeOrCopy(document.getElementById('pqrUrlTxt').textContent, document.getElementById('pqrTitle').textContent)">📲 Share / Instagram Copy</button>
    </div>
  </div>
</div>

<!-- 1-Tap Guest-Safe Tablet Booking Modal (Zero Commission Shown to Guest) -->
<div id="fastBookModal" class="modal-backdrop">
  <div class="card" style="width:100%;max-width:600px;max-height:92vh;overflow-y:auto;">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
      <h3 style="font-size:16px;" id="fbkTitle">⚡ Guest Booking &amp; Instant Boarding Pass</h3>
      <button type="button" class="btn" onclick="document.getElementById('fastBookModal').style.display='none'">✕</button>
    </div>
    <form onsubmit="submitFastBookForm(event)" class="grid grid-2" style="gap:10px;">
      <input type="hidden" id="fbkProdCode" value="">
      <div>
        <label style="font-weight:700;color:var(--text);">👤 اسم الضيف • Guest Name *</label>
        <input type="text" id="fbkGuest" required style="padding:10px;font-size:14px;font-weight:700;" placeholder="e.g. Marco Rossi">
      </div>
      <div>
        <label style="font-weight:700;color:var(--text);">📱 واتساب / تليفون • WhatsApp</label>
        <input type="tel" id="fbkPhone" style="padding:10px;font-size:14px;" placeholder="+39 333 1234567">
      </div>
      <div style="grid-column:1/-1;">
        <label style="font-weight:700;color:#7dd3fc;">✉️ إيميل الضيف (اختياري — يُرسل له حساب التطبيق تلقائياً) • Guest Email (Optional — Auto-Send VIP App Login)</label>
        <input type="email" id="fbkEmail" style="padding:10px;font-size:14px;" placeholder="Optional: guest@example.com (creates real customer account & emails login!)">
      </div>
      <div>
        <div style="display:flex;justify-content:space-between;align-items:center;gap:4px;margin-bottom:4px;">
          <label style="margin:0;font-weight:700;color:var(--text);">📅 الموعد • Date</label>
          <div style="display:flex;gap:4px;">
            <button type="button" class="btn" style="padding:3px 7px;font-size:11px;" onclick="setFastBookQuickDate(0)">☀️ Today</button>
            <button type="button" class="btn btn-primary" style="padding:3px 7px;font-size:11px;" onclick="setFastBookQuickDate(1)">🌅 Tomorrow</button>
          </div>
        </div>
        <input type="date" id="fbkDate" required value="<?= gmdate('Y-m-d') ?>">
      </div>
      <div>
        <div style="display:flex;justify-content:space-between;align-items:center;gap:3px;margin-bottom:4px;flex-wrap:wrap;">
          <label style="margin:0;">🌍 Nationality</label>
          <div style="display:flex;gap:3px;">
            <button type="button" class="btn" style="padding:2px 5px;font-size:12px;" onclick="document.getElementById('fbkNat').value='ITALY'">🇮🇹</button>
            <button type="button" class="btn" style="padding:2px 5px;font-size:12px;" onclick="document.getElementById('fbkNat').value='RUSSIA'">🇷🇺</button>
            <button type="button" class="btn" style="padding:2px 5px;font-size:12px;" onclick="document.getElementById('fbkNat').value='UK'">🇬🇧</button>
            <button type="button" class="btn" style="padding:2px 5px;font-size:12px;" onclick="document.getElementById('fbkNat').value='GERMANY'">🇩🇪</button>
            <button type="button" class="btn" style="padding:2px 5px;font-size:12px;" onclick="document.getElementById('fbkNat').value='POLAND'">🇵🇱</button>
            <button type="button" class="btn" style="padding:2px 5px;font-size:12px;" onclick="document.getElementById('fbkNat').value='EGYPT'">🇪🇬</button>
          </div>
        </div>
        <input type="text" id="fbkNat" value="ITALY">
      </div>
      <div>
        <label style="font-weight:700;color:var(--text);">🏨 الفندق • Hotel (Auto Pickup)</label>
        <select id="fbkHotel" onchange="const o=this.selectedOptions[0];if(o&&o.dataset.pick)document.getElementById('fbkPick').value=o.dataset.pick;"></select>
      </div>
      <div>
        <label style="font-weight:700;color:var(--text);">🚪 الغرفة والتحرك • Room &amp; Pickup</label>
        <div style="display:flex;gap:6px;">
          <input type="text" id="fbkRoom" placeholder="Room 312">
          <input type="text" id="fbkPick" value="07:55–08:10">
        </div>
      </div>
      <div style="grid-column:1/-1;padding:10px;border-radius:12px;background:rgba(6,21,38,0.72);border:1px solid var(--border);">
        <label style="font-weight:800;color:var(--cyan);margin-bottom:7px;">👨‍👩‍👧 عدد الضيوف بلمسة واحدة • Tap − / + for Guests (Infants &lt;3 FREE)</label>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(145px,1fr));gap:8px;">
          <div style="display:flex;align-items:center;justify-content:space-between;gap:6px;">
            <span style="font-size:12px;font-weight:800;">👤 كبار Adults</span>
            <div class="stepper-wrap">
              <button type="button" class="stepper-btn" onclick="stepFastBookField('fbkAdl',-1,1,true)">−</button>
              <input type="number" id="fbkAdl" value="2" min="1" max="60" style="width:46px;text-align:center;padding:5px;border:none;font-weight:900;" oninput="recalcFastBookGuestTotal(true)">
              <button type="button" class="stepper-btn" onclick="stepFastBookField('fbkAdl',1,1,true)">+</button>
            </div>
          </div>
          <div style="display:flex;align-items:center;justify-content:space-between;gap:6px;">
            <span style="font-size:12px;font-weight:800;">🧒 أطفال Kids</span>
            <div class="stepper-wrap">
              <button type="button" class="stepper-btn" onclick="stepFastBookField('fbkCh',-1,0,true)">−</button>
              <input type="number" id="fbkCh" value="0" min="0" max="40" style="width:46px;text-align:center;padding:5px;border:none;font-weight:900;" oninput="recalcFastBookGuestTotal(true)">
              <button type="button" class="stepper-btn" onclick="stepFastBookField('fbkCh',1,0,true)">+</button>
            </div>
          </div>
          <div style="display:flex;align-items:center;justify-content:space-between;gap:6px;">
            <span style="font-size:12px;font-weight:800;color:var(--teal);">👶 رضع Free</span>
            <div class="stepper-wrap">
              <button type="button" class="stepper-btn" onclick="stepFastBookField('fbkInf',-1,0,false)">−</button>
              <input type="number" id="fbkInf" value="0" min="0" max="20" style="width:46px;text-align:center;padding:5px;border:none;font-weight:900;" oninput="recalcFastBookGuestTotal(false)">
              <button type="button" class="stepper-btn" onclick="stepFastBookField('fbkInf',1,0,false)">+</button>
            </div>
          </div>
        </div>
      </div>
      <div id="fbkSafariBuilderRow" style="display:none;grid-column:1/-1;padding:11px 12px;border-radius:12px;background:linear-gradient(135deg,rgba(245,158,11,0.12),rgba(0,210,255,0.08));border:1px solid rgba(251,191,36,0.4);">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;flex-wrap:wrap;margin-bottom:8px;">
          <label style="margin:0;font-weight:900;color:#fde68a;font-size:12.5px;">🏜️ خيارات السفاري السريعة (موتوسيكل / باجي / جمل / نجوم / عشاء) • Safari Vehicles &amp; Add-Ons</label>
          <button type="button" class="btn" style="padding:3px 8px;font-size:10.5px;" onclick="resetFastBookSafariSpec()">↺ Reset</button>
        </div>
        <div id="fbkSafariBuilderGrid" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:7px;"></div>
      </div>
      <div id="fbkDiscountRow" style="grid-column:1/-1;padding:10px 12px;border-radius:10px;background:rgba(245,158,11,0.08);border:1px solid rgba(245,158,11,0.32);">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:6px;margin-bottom:6px;">
          <label style="margin:0;color:#fde68a;font-weight:800;">🎁 خصم خاص للضيف • Special Discount</label>
          <div style="display:flex;gap:5px;flex-wrap:wrap;">
            <button type="button" class="btn" style="padding:4px 9px;font-size:11.5px;" onclick="setFastBookPresetDiscount('NONE', 0)">بدون 0%</button>
            <button type="button" class="btn btn-amber" style="padding:4px 9px;font-size:11.5px;" onclick="setFastBookPresetDiscount('PERCENT', 5)">-5%</button>
            <button type="button" class="btn btn-amber" style="padding:4px 9px;font-size:11.5px;" onclick="setFastBookPresetDiscount('PERCENT', 10)">-10%</button>
            <button type="button" class="btn btn-amber" style="padding:4px 9px;font-size:11.5px;" onclick="setFastBookPresetDiscount('PERCENT', 15)">-15%</button>
          </div>
        </div>
        <div style="display:grid;grid-template-columns:1.1fr 0.9fr 1.4fr;gap:7px;">
          <select id="fbkDiscType" onchange="if(this.value==='NONE')document.getElementById('fbkDiscVal').value='0';recalcFastBookGuestTotal(true)">
            <option value="NONE">No Discount</option>
            <option value="PERCENT">Percentage (%)</option>
            <option value="AMOUNT">Fixed Amount</option>
          </select>
          <input type="number" step="0.5" min="0" id="fbkDiscVal" value="0" placeholder="0" oninput="recalcFastBookGuestTotal(true)">
          <input type="text" id="fbkDiscReason" placeholder="Optional note (e.g. Family / Repeat Guest)">
        </div>
      </div>
      <div>
        <div style="display:flex;justify-content:space-between;align-items:center;gap:4px;margin-bottom:4px;flex-wrap:wrap;">
          <label style="margin:0;font-weight:700;color:var(--text);">💵 المدفوع الآن • Deposit Now</label>
          <div style="display:flex;gap:3px;">
            <button type="button" class="btn btn-emerald" style="padding:2px 6px;font-size:10.5px;" onclick="setFastBookQuickDeposit('FULL')">Full</button>
            <button type="button" class="btn" style="padding:2px 6px;font-size:10.5px;" onclick="setFastBookQuickDeposit(20)">20</button>
            <button type="button" class="btn" style="padding:2px 6px;font-size:10.5px;" onclick="setFastBookQuickDeposit(0)">0 (At Bus)</button>
          </div>
        </div>
        <div style="display:flex;gap:6px;">
          <input type="number" step="0.01" min="0" id="fbkDepAmt" value="40" oninput="recalcFastBookRestFromDeposit()">
          <select id="fbkDepCur" style="width:92px;" onchange="syncFastBookCurrency(this.value)">
            <option value="EUR">EUR</option>
            <option value="USD">USD</option>
            <option value="GBP">GBP</option>
            <option value="EGP">EGP</option>
          </select>
        </div>
      </div>
      <div>
        <label style="font-weight:700;color:var(--text);">🚐 الباقي عند الباص • Rest at Pickup</label>
        <div style="display:flex;gap:6px;">
          <input type="number" step="0.01" min="0" id="fbkRestAmt" value="0" oninput="recalcFastBookSummaryBox()">
          <select id="fbkRestCur" style="width:92px;" onchange="recalcFastBookSummaryBox()">
            <option value="EUR">EUR</option>
            <option value="USD">USD</option>
            <option value="GBP">GBP</option>
            <option value="EGP">EGP</option>
          </select>
        </div>
      </div>
      <div style="grid-column:1/-1;display:grid;grid-template-columns:1.1fr 1fr;gap:8px;padding:9px 11px;border-radius:10px;background:rgba(245,158,11,0.08);border:1px solid rgba(245,158,11,0.32);">
        <div>
          <label style="color:#fde68a;font-size:11.5px;font-weight:800;">🏦 جهة استلام العربون • Where Was Deposit Paid?</label>
          <select id="fbkDepMethod">
            <option value="HELD_BY_SELLER">👤 مع المندوب (Held by Seller — Pending Handover)</option>
            <option value="SAFE_CYRENE">🏦 خزينة فرع سيرين (Cyrene Safe)</option>
            <option value="SAFE_JETTY">⚓ خزينة السقالة (Jetty Safe)</option>
            <option value="INSTAPAY">📱 إنستا باي / تحويل بنكي (InstaPay / Bank)</option>
            <option value="VISA_POS">💳 ماكينة فيزا (VISA POS Slip)</option>
            <option value="ONLINE_GATEWAY">🌐 دفع أونلاين (Online Payment)</option>
          </select>
        </div>
        <div>
          <label style="color:#fde68a;font-size:11.5px;font-weight:800;">🧾 رقم إيصال / مرجع التحويل • Slip / Transfer Ref #</label>
          <input type="text" id="fbkDepRef" placeholder="اختياري للمندوب • يلزم لتأكيد المحاسب">
        </div>
        <div style="grid-column:1/-1;font-size:11px;color:#fcd34d;">
          ⚠️ <b>رقابة الخزينة:</b> أي عربون يظهر بالشيت كـ (عربون غير مؤكد بدون إيصال) حتى يؤكد المحاسب استلامه الفعلي بالخزينة أو البنك.
        </div>
      </div>
      <div id="fbkGuestSummary" style="grid-column:1/-1;padding:11px 13px;border-radius:11px;background:rgba(0,210,255,0.09);border:1px solid rgba(0,210,255,0.35);font-size:12.5px;line-height:1.55;"></div>
      <div id="fbkResultBox" style="display:none;grid-column:1/-1;padding:12px;border-radius:12px;background:rgba(16,185,129,0.12);border:1px solid rgba(16,185,129,0.45);text-align:center;"></div>
      <div style="grid-column:1/-1;display:flex;gap:8px;justify-content:flex-end;">
        <button type="button" class="btn" onclick="document.getElementById('fastBookModal').style.display='none'">Close</button>
        <button type="submit" id="fbkSubmitBtn" class="btn btn-primary" style="padding:11px 18px;font-size:14px;font-weight:900;">🎫 تأكيد الحجز وإصدار الباركود • Confirm Booking</button>
      </div>
    </form>
  </div>
</div>

<!-- Accountant / Treasury Official Deposit Receipt Verification Modal (ERP v3.10) -->
<div id="depositVerifyModal" class="modal-backdrop">
  <div class="card" style="width:100%;max-width:580px;max-height:92vh;overflow-y:auto;border-color:rgba(245,158,11,0.5);">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
      <h3 style="font-size:16px;color:#fde68a;" id="depVerTitle">🏦 تأكيد استلام العربون بالخزينة وإصدار إيصال محاسبي</h3>
      <button type="button" class="btn" onclick="document.getElementById('depositVerifyModal').style.display='none'">✕</button>
    </div>
    <div id="depVerInfoBox" style="padding:10px 12px;border-radius:10px;background:rgba(245,158,11,0.1);border:1px solid rgba(245,158,11,0.35);font-size:12.5px;margin-bottom:12px;line-height:1.6;"></div>
    <form onsubmit="submitVerifyDepositForm(event)" class="grid grid-2" style="gap:10px;">
      <input type="hidden" id="depVerVid" value="">
      <div style="grid-column:1/-1;">
        <label style="font-weight:800;color:#fde68a;">⚖️ قرار المحاسب / أمين الخزينة • Treasury Decision *</label>
        <select id="depVerDecision" onchange="toggleDepositVerifyFields()">
          <option value="VERIFY_SAFE">✅ تأكيد استلام المبلغ فعلياً بالخزينة/البنك وإصدار إيصال رسمي (#TR-...)</option>
          <option value="REJECT_TO_REST">❌ لم يتم استلام المبلغ بالخزينة — إلغاء العربون وتحويل كامل المبلغ إلى الباقي (Rest)</option>
        </select>
      </div>
      <div id="depVerSafeFields" style="grid-column:1/-1;display:grid;grid-template-columns:1fr 1fr;gap:10px;">
        <div>
          <label>🏦 الخزينة أو الحساب البنكي المستلم • Target Safe / Bank *</label>
          <select id="depVerSafeCode">
            <option value="SAFE_CYRENE">🏦 خزينة فرع سيرين (SAFE_CYRENE)</option>
            <option value="SAFE_JETTY">⚓ خزينة السقالة (SAFE_JETTY)</option>
            <option value="BANK_CIB">🏛️ بنك CIB / إنستا باي (BANK_CIB)</option>
            <option value="BANK_QNB">🏛️ بنك QNB / ماكينة POS (BANK_QNB)</option>
            <option value="SAFE_MAIN">🔐 الخزينة الرئيسية للإدارة (SAFE_MAIN)</option>
          </select>
        </div>
        <div>
          <label>💳 طريقة الدفع الفعلية • Payment Method *</label>
          <select id="depVerMethod">
            <option value="CASH_SAFE">💵 نقدي بالخزينة (Cash in Safe)</option>
            <option value="INSTAPAY">📱 إنستا باي (InstaPay Transfer)</option>
            <option value="BANK_TRANSFER">🏛️ تحويل بنكي (Bank Transfer)</option>
            <option value="VISA_POS">💳 ماكينة فيزا (VISA / MasterCard POS)</option>
            <option value="ONLINE_GATEWAY">🌐 بوابة دفع أونلاين (Online Gateway)</option>
          </select>
        </div>
        <div>
          <label>💵 المبلغ المستلم فعلياً • Actual Received Amount *</label>
          <div style="display:flex;gap:6px;">
            <input type="number" step="0.01" min="0.01" id="depVerAmount" value="0">
            <select id="depVerCurrency" style="width:94px;">
              <option value="EGP">EGP</option>
              <option value="EUR">EUR</option>
              <option value="USD">USD</option>
              <option value="GBP">GBP</option>
            </select>
          </div>
        </div>
        <div>
          <label style="color:#6ee7b7;font-weight:800;">🧾 رقم الدليل / إيصال الاستلام / مرجع البنك * (إلزامي)</label>
          <input type="text" id="depVerEvidenceRef" placeholder="مثال: إيصال دفتر #412 أو INSTA-99281">
        </div>
        <div>
          <label>👤 مستلم من (المندوب / الضيف) • Collected From</label>
          <input type="text" id="depVerCollectedFrom" placeholder="e.g. FADY / WEBSITE / Guest Direct">
        </div>
        <div>
          <label>📝 ملاحظات المحاسبة • Accounting Note</label>
          <input type="text" id="depVerNotes" placeholder="تم مطابقة المبلغ وإيداعه بالخزينة">
        </div>
      </div>
      <div style="grid-column:1/-1;display:flex;gap:8px;justify-content:flex-end;margin-top:4px;">
        <button type="button" class="btn" onclick="document.getElementById('depositVerifyModal').style.display='none'">إلغاء / Cancel</button>
        <button type="submit" class="btn btn-emerald" id="depVerSubmitBtn">🏦 اعتماد قرار الخزينة وحفظ الدليل المحاسبي</button>
      </div>
    </form>
  </div>
</div>

<!-- Live Notifications Drawer Modal -->
<div id="notifModal" class="modal-backdrop">
  <div class="card" style="width:100%;max-width:560px;max-height:90vh;overflow-y:auto;">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
      <h3 style="font-size:16px;">🔔 Live Booking, Confirmation &amp; Audit Notifications</h3>
      <div style="display:flex;gap:6px;">
        <button type="button" class="btn" onclick="markAllNotifsRead()">✓ Mark All Read</button>
        <button type="button" class="btn" onclick="document.getElementById('notifModal').style.display='none'">✕</button>
      </div>
    </div>
    <div id="notifListBox" style="display:grid;gap:8px;"></div>
  </div>
</div>

<!-- Flexible Voucher PAX / Age Upgrade / Partial Cancel / REST Settlement Modal -->
<div id="adjustVoucherModal" class="modal-backdrop">
  <div class="card" style="width:100%;max-width:600px;max-height:92vh;overflow-y:auto;">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
      <h3 style="font-size:16px;" id="adjTitle">✏️ Flexible Reservation &amp; Financial Settlement</h3>
      <button type="button" class="btn" onclick="document.getElementById('adjustVoucherModal').style.display='none'">✕</button>
    </div>
    <p style="font-size:12px;color:var(--muted);margin-bottom:10px;">
      Adjust actual guest count (e.g. Infant ≥3 yrs upgraded to Child, or 1 guest cancelled), collect extra charge / remaining REST, and auto-recalculate seller commission &amp; audit trail.
    </p>
    <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:12px;">
      <button type="button" class="btn btn-amber" onclick="applyAdjPreset('INFANT_TO_CHILD')">🎂 Infant ≥3 yrs → Child (+Extra Fare)</button>
      <button type="button" class="btn" onclick="applyAdjPreset('MINUS_1_ADULT')">➖ 1 Adult Cancelled / No-Show</button>
      <button type="button" class="btn" style="border-color:var(--rose);color:#fda4af;" onclick="applyAdjPreset('FULL_CANCEL')">❌ Cancel Entire Trip (&lt;N&gt;)</button>
    </div>
    <form onsubmit="submitAdjustVoucherForm(event)" class="grid grid-2" style="gap:10px;">
      <input type="hidden" id="adjVid" value="">
      <input type="hidden" id="adjFullCancel" value="0">
      <div style="grid-column:1/-1;display:grid;grid-template-columns:1fr 1fr 1fr;gap:8px;">
        <div>
          <label>Actual Adults</label>
          <input type="number" id="adjAdl" min="0" max="80" value="2" oninput="recalcAdjustPreview()">
        </div>
        <div>
          <label>Actual Children</label>
          <input type="number" id="adjCh" min="0" max="60" value="0" oninput="recalcAdjustPreview()">
        </div>
        <div>
          <label>Actual Infants (&lt;3 Free)</label>
          <input type="number" id="adjInf" min="0" max="30" value="0" oninput="recalcAdjustPreview()">
        </div>
      </div>
      <div id="adjFinWrap" style="grid-column:1/-1;display:grid;grid-template-columns:1fr 1fr;gap:10px;">
        <div>
          <label>Adult Unit Price (EUR)</label>
          <input type="number" step="0.5" min="0" id="adjAdultEur" value="30" oninput="recalcAdjustPreview()">
        </div>
        <div>
          <label>Child Unit Price (EUR)</label>
          <input type="number" step="0.5" min="0" id="adjChildEur" value="15" oninput="recalcAdjustPreview()">
        </div>
        <div>
          <label>Deposit Already Paid (EGP Equiv)</label>
          <input type="number" step="1" min="0" id="adjPaidEgp" readonly style="opacity:0.8;">
        </div>
        <div>
          <label>Extra / Remaining Collected Now (EGP)</label>
          <input type="number" step="1" min="0" id="adjCollectNowEgp" value="0">
        </div>
        <div style="grid-column:1/-1;padding:9px 11px;border-radius:10px;background:rgba(6,21,38,0.7);border:1px solid var(--border);">
          <label style="display:inline-flex;align-items:center;gap:7px;margin:0;color:var(--text);cursor:pointer;">
            <input type="checkbox" id="adjCollectRestChk" style="width:auto;" checked onchange="recalcAdjustPreview()">
            💵 Collect All Remaining Balance / Extra Charge Now (100% Paid)
          </label>
        </div>
      </div>
      <div style="grid-column:1/-1;display:flex;gap:14px;flex-wrap:wrap;padding:9px 11px;border-radius:10px;background:rgba(6,21,38,0.7);border:1px solid var(--border);">
        <label style="display:inline-flex;align-items:center;gap:7px;margin:0;color:var(--text);cursor:pointer;">
          <input type="checkbox" id="adjBoardedChk" style="width:auto;" checked>
          🛥️ Guest Completed / Boarded Trip
        </label>
      </div>
      <div style="grid-column:1/-1;">
        <label>Audit Reason / Note (Visible to Accounting, Audit &amp; Owners) *</label>
        <input type="text" id="adjReason" required placeholder="e.g. Jetty age check: infant is 3 yrs -> upgraded to child (+15 EUR collected)">
      </div>
      <div id="adjPreviewBox" style="grid-column:1/-1;padding:10px 12px;border-radius:10px;background:rgba(0,210,255,0.08);border:1px solid var(--border);font-size:12px;"></div>
      <div style="grid-column:1/-1;display:flex;gap:8px;justify-content:flex-end;">
        <button type="button" class="btn" onclick="document.getElementById('adjustVoucherModal').style.display='none'">Cancel</button>
        <button type="submit" class="btn btn-emerald">💾 Save Actual Settlement &amp; Sync Accounting</button>
      </div>
    </form>
  </div>
</div>

<!-- Mid-Month Commission Allowance / Installment Modal -->
<div id="allowanceModal" class="modal-backdrop">
  <div class="card" style="width:100%;max-width:440px;">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
      <h3 style="font-size:16px;">💸 Request Mid-Month Commission Allowance</h3>
      <button type="button" class="btn" onclick="document.getElementById('allowanceModal').style.display='none'">✕</button>
    </div>
    <p style="font-size:12px;color:var(--muted);margin-bottom:12px;" id="alwAvailableHint"></p>
    <form onsubmit="submitAllowanceRequest(event)" class="grid" style="gap:10px;">
      <div>
        <label>Requested Allowance / Installment Amount (EGP) *</label>
        <input type="number" step="50" min="50" id="alwAmount" required placeholder="e.g. 2500">
      </div>
      <div>
        <label>Note for Accounting / Cashier</label>
        <input type="text" id="alwNotes" placeholder="Mid-month installment against actual completed & paid trips">
      </div>
      <div style="display:flex;gap:8px;justify-content:flex-end;">
        <button type="button" class="btn" onclick="document.getElementById('allowanceModal').style.display='none'">Cancel</button>
        <button type="submit" class="btn btn-primary">🚀 Submit Allowance Request</button>
      </div>
    </form>
  </div>
</div>

<!-- Verified Club Guest Future-Trip Booking Modal -->
<div id="guestBookModal" class="modal-backdrop">
  <div class="card" style="width:100%;max-width:520px;max-height:92vh;overflow-y:auto;">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
      <h3 style="font-size:16px;" id="gbkTitle">🌴 Book Your Next Sea College Trip</h3>
      <button type="button" class="btn" onclick="document.getElementById('guestBookModal').style.display='none'">✕</button>
    </div>
    <form onsubmit="submitGuestFutureBooking(event)" class="grid grid-2" style="gap:10px;">
      <input type="hidden" id="gbkTripCode" value="">
      <div>
        <label>📅 Preferred Trip Date *</label>
        <input type="date" id="gbkDate" required value="<?= gmdate('Y-m-d', time() + 86400) ?>">
      </div>
      <div>
        <label>📱 WhatsApp / Phone *</label>
        <input type="tel" id="gbkPhone" required placeholder="+39 333 1234567">
      </div>
      <div>
        <label>🏨 Hotel in Sharm El Sheikh</label>
        <input type="text" id="gbkHotel" list="gbkHotelsList" placeholder="Your Sharm hotel">
        <datalist id="gbkHotelsList"></datalist>
      </div>
      <div>
        <label>🚪 Room # (Optional)</label>
        <input type="text" id="gbkRoom" placeholder="e.g. 312">
      </div>
      <div>
        <label>👤 Adults (12+)</label>
        <input type="number" id="gbkAdl" min="1" max="50" value="2" oninput="recalcGuestBookModalTotal()">
      </div>
      <div>
        <label>🧒 Children (3–11 yrs)</label>
        <input type="number" id="gbkCh" min="0" max="30" value="0" oninput="recalcGuestBookModalTotal()">
      </div>
      <div style="grid-column:1/-1;display:grid;grid-template-columns:1fr 1.6fr;gap:8px;">
        <div>
          <label>👶 Infants (&lt;3 FREE)</label>
          <input type="number" id="gbkInf" min="0" max="15" value="0" oninput="recalcGuestBookModalTotal()">
        </div>
        <div>
          <label>📝 Special Request (Optional)</label>
          <input type="text" id="gbkNotes" placeholder="Vegetarian lunch, gear size, etc.">
        </div>
      </div>
      <div id="gbkTotalBar" style="grid-column:1/-1;padding:11px 13px;border-radius:11px;background:rgba(0,210,255,0.1);border:1px solid rgba(0,210,255,0.35);display:flex;justify-content:space-between;align-items:center;font-weight:800;"></div>
      <div id="gbkSuccessBox" style="display:none;grid-column:1/-1;padding:12px;border-radius:12px;background:rgba(16,185,129,0.15);border:1px solid rgba(16,185,129,0.45);text-align:center;"></div>
      <div style="grid-column:1/-1;display:flex;gap:8px;justify-content:flex-end;">
        <button type="button" class="btn" onclick="document.getElementById('guestBookModal').style.display='none'">Close</button>
        <button type="submit" id="gbkSubmitBtn" class="btn btn-primary" style="padding:11px 18px;font-weight:900;">✅ Confirm Future Trip (Pay at Pickup)</button>
      </div>
    </form>
  </div>
</div>

<!-- Accounting Trip & Safari Variant Cost Create / Edit Modal -->
<div id="tripCostModal" class="modal-backdrop">
  <div class="card" style="width:100%;max-width:640px;max-height:92vh;overflow-y:auto;">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
      <h3 style="font-size:16px;" id="tcmTitle">💰 Update Trip / Safari Variant Supplier Cost</h3>
      <button type="button" class="btn" onclick="document.getElementById('tripCostModal').style.display='none'">✕</button>
    </div>
    <form onsubmit="submitTripCostForm(event)" class="grid grid-2" style="gap:10px;">
      <div>
        <label>Item Code (Unique Cost SKU) *</label>
        <input type="text" id="tcmItemCode" required placeholder="e.g. SAF-QUAD-SINGLE">
      </div>
      <div>
        <label>Linked Master Trip (Optional Sync)</label>
        <select id="tcmLinkedTrip"></select>
      </div>
      <div>
        <label>Trip / Variant Name (English) *</label>
        <input type="text" id="tcmNameEn" required placeholder="e.g. Single Quad Bike Safari (1 Rider)">
      </div>
      <div>
        <label>الاسم بالعربي (Arabic Name) *</label>
        <input type="text" id="tcmNameAr" dir="rtl" required placeholder="مثال: سفاري موتوسيكل فردي">
      </div>
      <div>
        <label>Category Group *</label>
        <select id="tcmCatGrp">
          <option value="DESERT_SAFARI">🏜️ Desert Safari &amp; Bedouin (Quad/Buggy/Camel/Star/Dinner)</option>
          <option value="YACHT_SNORKELING">🏝️ Yacht &amp; Snorkeling Cruises</option>
          <option value="CAIRO_LUXOR">✈️ Cairo, Luxor &amp; Petra</option>
          <option value="SINAI_DAHAB">⛰️ St. Catherine, Moses, Dahab &amp; Ras Mohammed Bus</option>
          <option value="DOLPHIN_SUB_DINNER">🐬 Dolphin, Submarine &amp; Dinner Cruise</option>
          <option value="WATERSPORTS">🪂 Watersports &amp; Speedboats</option>
          <option value="DIVING_CHARTER">🤿 Diving &amp; SS Thistlegorm</option>
          <option value="BOAT_SHARING">⛵ External Boat Sharing (Sphinx / El-Nahas)</option>
          <option value="TRANSFERS">🚐 Bus &amp; Hotel Transfers</option>
          <option value="DIVING_COURSES">🎓 PADI Courses &amp; Packages</option>
        </select>
      </div>
      <div>
        <label>Assigned Supplier / Vendor *</label>
        <select id="tcmSupplier"></select>
      </div>
      <div>
        <label>Pricing Basis (PAX vs Safari Vehicle / Add-On) *</label>
        <select id="tcmBasis" onchange="syncTripCostBasisFields()">
          <option value="PER_PAX">👨‍👩‍👧 Per PAX (Adult / Child / Infant)</option>
          <option value="SINGLE_QUAD">🏍️ Single Quad (1 Rider Vehicle)</option>
          <option value="DOUBLE_QUAD">🏍️🏍️ Double Quad (2 Riders Vehicle)</option>
          <option value="BUGGY_2PAX">🏎️ Buggy for 2 People (Double Buggy)</option>
          <option value="BUGGY_4PAX">🚙 Buggy for 4 People (Family Buggy)</option>
          <option value="CAMEL_ADDON">🐪 Camel Riding with Safari (Add-On per PAX)</option>
          <option value="CAMEL_1HR">🐪⏱️ Camel Riding 1-Hour Standalone Tour</option>
          <option value="STAR_GAZING">🔭 Star Gazing Safari (Per PAX)</option>
          <option value="BEDOUIN_DINNER">🍖 Standard Bedouin Dinner (Per PAX)</option>
          <option value="VIP_BEDOUIN_DINNER">👑 VIP Bedouin Dinner (Per PAX)</option>
          <option value="PRIVATE_GROUP">🧭 Private Safari Guide Surcharge</option>
          <option value="PER_UNIT">🎯 Per Activity / Charter Unit</option>
          <option value="PER_VEHICLE_LEG">🚐 Per Transfer Bus / Van Leg</option>
        </select>
      </div>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
        <div>
          <label>Capacity (PAX)</label>
          <input type="number" id="tcmCapPax" min="1" max="60" value="1">
        </div>
        <div>
          <label>Cost Currency</label>
          <select id="tcmCurr">
            <option value="EGP">EGP (ج.م)</option>
            <option value="USD">USD ($)</option>
            <option value="EUR">EUR (€)</option>
            <option value="GBP">GBP (£)</option>
          </select>
        </div>
      </div>

      <div style="grid-column:1/-1;padding:10px 12px;border-radius:11px;background:rgba(0,210,255,0.08);border:1px solid rgba(0,210,255,0.32);">
        <div style="font-size:12px;font-weight:900;color:var(--cyan);margin-bottom:8px;">💵 Supplier Cost Input (In Selected Cost Currency — Auto-Converts to EGP)</div>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(125px,1fr));gap:8px;">
          <div>
            <label>👤 Adult Cost *</label>
            <input type="number" step="0.01" min="0" id="tcmAdultCost" value="0" required>
          </div>
          <div>
            <label>🧒 Child Cost</label>
            <input type="number" step="0.01" min="0" id="tcmChildCost" value="0">
          </div>
          <div>
            <label>👶 Infant Cost</label>
            <input type="number" step="0.01" min="0" id="tcmInfantCost" value="0">
          </div>
          <div>
            <label>🏍️/🚙 Vehicle/Unit Cost</label>
            <input type="number" step="0.01" min="0" id="tcmUnitCost" value="0">
          </div>
        </div>
      </div>

      <div style="grid-column:1/-1;padding:10px 12px;border-radius:11px;background:rgba(16,185,129,0.08);border:1px solid rgba(16,185,129,0.3);">
        <div style="font-size:12px;font-weight:900;color:#34d399;margin-bottom:8px;">🏷️ Guest Selling Tariff Reference (EUR) &amp; Commission Formula</div>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(125px,1fr));gap:8px;">
          <div>
            <label>Adult / Unit Sell (€)</label>
            <input type="number" step="0.5" min="0" id="tcmAdultEur" value="0">
          </div>
          <div>
            <label>Child Sell (€)</label>
            <input type="number" step="0.5" min="0" id="tcmChildEur" value="0">
          </div>
          <div>
            <label>Infant Sell (€)</label>
            <input type="number" step="0.5" min="0" id="tcmInfantEur" value="0">
          </div>
          <div>
            <label>Accounting Mode</label>
            <select id="tcmSaleMode">
              <option value="OUT_SIDE">OUT_SIDE (25% Net)</option>
              <option value="INSHEET">INSHEET (10% Gross)</option>
            </select>
          </div>
        </div>
      </div>

      <div style="grid-column:1/-1;display:flex;align-items:center;gap:14px;flex-wrap:wrap;">
        <label style="display:inline-flex;align-items:center;gap:7px;margin:0;cursor:pointer;color:#fde68a;font-weight:700;">
          <input type="checkbox" id="tcmIsSafariComp" style="width:auto;">
          🏜️ Show as Modular Option in Seller Safari Builder
        </label>
      </div>

      <div>
        <label>Spreadsheet Formula / Note</label>
        <input type="text" id="tcmFormulaNote" placeholder="e.g. BAKAR Sheet Col SGL = 400 EGP">
      </div>
      <div>
        <label>Audit Reason for Cost Update *</label>
        <input type="text" id="tcmReason" required value="Accounting supplier tariff update">
      </div>

      <div style="grid-column:1/-1;display:flex;gap:8px;justify-content:flex-end;">
        <button type="button" class="btn" onclick="document.getElementById('tripCostModal').style.display='none'">Cancel</button>
        <button type="submit" class="btn btn-emerald" style="padding:10px 18px;font-weight:900;">💾 Save Supplier Cost &amp; Sync ERP</button>
      </div>
    </form>
  </div>
</div>

<!-- Supplier / Vendor Directory Create / Edit Modal -->
<div id="supplierEditModal" class="modal-backdrop">
  <div class="card" style="width:100%;max-width:560px;max-height:92vh;overflow-y:auto;">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
      <h3 style="font-size:16px;" id="semTitle">🏭 Add / Edit Supplier or Vendor</h3>
      <button type="button" class="btn" onclick="document.getElementById('supplierEditModal').style.display='none'">✕</button>
    </div>
    <form onsubmit="submitSupplierForm(event)" class="grid grid-2" style="gap:10px;">
      <div>
        <label>Supplier Code (AP_*) *</label>
        <input type="text" id="semCode" placeholder="e.g. AP_BAKAR (auto if blank)">
      </div>
      <div>
        <label>Category *</label>
        <select id="semCat">
          <option value="DESERT_SAFARI">🏜️ Desert Safari &amp; Horse</option>
          <option value="CAIRO_SINAI">⛰️ Cairo, St. Catherine &amp; Dahab</option>
          <option value="AVIATION_VIP">✈️ Flight Excursions (Cairo/Luxor/Petra)</option>
          <option value="DOLPHIN_SUB_DINNER">🐬 Dolphin, Submarine &amp; Dinner Boat</option>
          <option value="WATERSPORTS">🪂 Watersports &amp; Glass Boat</option>
          <option value="DIVING_CHARTER">🤿 Diving &amp; Wreck Charter</option>
          <option value="BOAT_SHARING">⛵ External Boat Sharing</option>
          <option value="BEACH_ACCESS">🏖️ Reef &amp; Beach Entry</option>
          <option value="TRANSFERS">🚐 Bus &amp; Van Transfers</option>
          <option value="INHOUSE_FLEET">⚓ In-House Sea College Fleet</option>
        </select>
      </div>
      <div>
        <label>Supplier Name (English) *</label>
        <input type="text" id="semNameEn" required placeholder="e.g. Bakar Desert Safari Center">
      </div>
      <div>
        <label>اسم المورد بالعربي *</label>
        <input type="text" id="semNameAr" dir="rtl" required placeholder="مثال: بكار للسفاري والعشاء البدوي">
      </div>
      <div>
        <label>Contact Person</label>
        <input type="text" id="semContact" placeholder="e.g. Capt. Bakar">
      </div>
      <div>
        <label>📞 Phone / WhatsApp</label>
        <input type="tel" id="semPhone" placeholder="+20 100 450 9911">
      </div>
      <div>
        <label>Settlement Currency</label>
        <select id="semCurr">
          <option value="EGP">EGP</option>
          <option value="USD">USD</option>
          <option value="EUR">EUR</option>
          <option value="GBP">GBP</option>
        </select>
      </div>
      <div>
        <label>Accounting Sheet Tab Name</label>
        <input type="text" id="semSheetTab" placeholder="e.g. BAKAR">
      </div>
      <div>
        <label>Opening Balance (EGP)</label>
        <input type="number" step="0.01" id="semOpenBal" value="0">
      </div>
      <div>
        <label>Current Ledger Balance (EGP, - = Payable)</label>
        <input type="number" step="0.01" id="semCurrBal" value="0">
      </div>
      <div style="grid-column:1/-1;">
        <label>Payment Terms &amp; Contracted Rates Summary</label>
        <input type="text" id="semNotes" placeholder="Contracted rates, settlement day, bank/cash notes">
      </div>
      <div style="grid-column:1/-1;display:flex;gap:8px;justify-content:flex-end;">
        <button type="button" class="btn" onclick="document.getElementById('supplierEditModal').style.display='none'">Cancel</button>
        <button type="submit" class="btn btn-primary" style="padding:10px 18px;font-weight:900;">💾 Save Supplier</button>
      </div>
    </form>
  </div>
</div>

<!-- Staff Bonus & Allowance / Advance Modal -->
<div id="staffRewardModal" class="modal-backdrop">
  <div class="card" style="width:100%;max-width:540px;max-height:92vh;overflow-y:auto;">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
      <h3 style="font-size:16px;" id="srmTitle">🎁 Staff Bonus &amp; Allowance</h3>
      <button type="button" class="btn" onclick="document.getElementById('staffRewardModal').style.display='none'">✕</button>
    </div>
    <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:10px;" id="srmPresetBar">
      <button type="button" class="btn btn-amber" style="padding:4px 9px;font-size:11px;" onclick="applyStaffRewardPreset('BONUS','PERFORMANCE_BONUS','Outstanding Performance & Guest Care Bonus','مكافأة أداء متميز وخدمة ضيوف رائعة')">🏆 Performance Bonus</button>
      <button type="button" class="btn btn-amber" style="padding:4px 9px;font-size:11px;" onclick="applyStaffRewardPreset('BONUS','GUEST_REVIEW_5STAR','5-Star Guest Review Recognition Bonus','مكافأة تقييم 5 نجوم من الضيوف')">⭐ 5★ Review Bonus</button>
      <button type="button" class="btn btn-emerald" style="padding:4px 9px;font-size:11px;" onclick="applyStaffRewardPreset('ALLOWANCE','TRANSPORT_ALLOWANCE','Hotel / Jetty Transport Allowance','بدل انتقالات التشغيل والفنادق')">🚐 Transport Allowance</button>
      <button type="button" class="btn btn-emerald" style="padding:4px 9px;font-size:11px;" onclick="applyStaffRewardPreset('ALLOWANCE','MEAL_ALLOWANCE','Extra Shift & Meal Allowance','بدل وجبة وساعات عمل إضافية')">🍽️ Meal / Shift Allowance</button>
      <button type="button" class="btn" style="padding:4px 9px;font-size:11px;" onclick="applyStaffRewardPreset('ADVANCE','SALARY_ADVANCE','Mid-Month Salary Advance','سلفة موظف على المرتب الشهري')">💵 Salary Advance</button>
    </div>
    <form onsubmit="submitStaffRewardForm(event)" class="grid grid-2" style="gap:10px;">
      <div id="srmEmpWrap">
        <label>👤 Staff Member *</label>
        <select id="srmEmpUser"></select>
      </div>
      <div>
        <label>Entry Type *</label>
        <select id="srmEntryType" onchange="syncStaffRewardTypeUI()">
          <option value="BONUS">🎁 Bonus / Reward (مكافأة تشجيعية)</option>
          <option value="ALLOWANCE">🍱 Allowance (بدل انتقال / وجبة / إقامة)</option>
          <option value="ADVANCE">💵 Salary Advance (سلفة على المرتب)</option>
        </select>
      </div>
      <div>
        <label>Category</label>
        <select id="srmCategory">
          <option value="PERFORMANCE_BONUS">🏆 Performance Bonus</option>
          <option value="GUEST_REVIEW_5STAR">⭐ 5-Star Guest Review</option>
          <option value="TARGET_ACHIEVEMENT">🎯 Target Achievement</option>
          <option value="TRANSPORT_ALLOWANCE">🚐 Transport Allowance (بدل انتقال)</option>
          <option value="MEAL_ALLOWANCE">🍽️ Meal / Shift Allowance (بدل وجبة / إضافي)</option>
          <option value="HOUSING_ALLOWANCE">🏠 Housing / Mobile Allowance (بدل سكن / اتصالات)</option>
          <option value="SALARY_ADVANCE">💵 Salary Advance (سلفة)</option>
        </select>
      </div>
      <div style="display:grid;grid-template-columns:1.3fr 0.9fr;gap:6px;">
        <div>
          <label>💵 Amount *</label>
          <input type="number" step="50" min="50" id="srmAmount" required placeholder="e.g. 1500">
        </div>
        <div>
          <label>Currency</label>
          <select id="srmCurr">
            <option value="EGP">EGP</option>
            <option value="EUR">EUR</option>
            <option value="USD">USD</option>
          </select>
        </div>
      </div>
      <div id="srmSafeWrap">
        <label>🏦 Payout Source / Safe</label>
        <select id="srmSafeCode">
          <option value="NONE_PAYROLL">📋 Add to Monthly Payroll Sheet</option>
          <option value="SAFE_CYRENE">💵 Pay Cash — Cyrene Safe</option>
          <option value="SAFE_JETTY">💵 Pay Cash — Jetty Safe</option>
        </select>
      </div>
      <div>
        <label>📅 Date</label>
        <input type="date" id="srmDate" value="<?= gmdate('Y-m-d') ?>">
      </div>
      <div style="grid-column:1/-1;">
        <label>📝 Reason / Note (English &amp; Arabic) *</label>
        <input type="text" id="srmReasonEn" required placeholder="e.g. Great guest service & extra effort this week">
      </div>
      <div style="grid-column:1/-1;">
        <input type="text" id="srmReasonAr" dir="rtl" placeholder="مثال: مكافأة التميز والمجهود الرائع مع الضيوف">
      </div>
      <div id="srmInboxCelebrateWrap" style="grid-column:1/-1;padding:8px 11px;border-radius:10px;background:rgba(245,158,11,0.12);border:1px solid rgba(251,191,36,0.38);">
        <label style="display:inline-flex;align-items:center;gap:8px;margin:0;cursor:pointer;color:#fde68a;font-weight:800;">
          <input type="checkbox" id="srmBroadcastInbox" style="width:auto;" checked>
          🎉 Post Congratulations in Company Inbox so the whole team celebrates!
        </label>
      </div>
      <div style="grid-column:1/-1;display:flex;gap:8px;justify-content:flex-end;">
        <button type="button" class="btn" onclick="document.getElementById('staffRewardModal').style.display='none'">Cancel</button>
        <button type="submit" id="srmSubmitBtn" class="btn btn-primary" style="padding:10px 18px;font-weight:900;">✅ Save Bonus / Allowance</button>
      </div>
    </form>
  </div>
</div>

<!-- v3.6 Counterparty & Staff Deposit / Installment / Settlement Modal -->
<div id="partyTransactionModal" class="modal-backdrop">
  <div class="card" style="width:100%;max-width:580px;max-height:92vh;overflow-y:auto;">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
      <h3 style="font-size:16px;" id="ptmTitle">💵 Record Deposit / Installment / Settlement</h3>
      <button type="button" class="btn" onclick="document.getElementById('partyTransactionModal').style.display='none'">✕</button>
    </div>

    <div id="ptmAccountSummaryBanner" style="margin-bottom:12px;padding:10px 12px;border-radius:11px;background:rgba(0,210,255,0.09);border:1px solid rgba(0,210,255,0.34);display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;"></div>

    <form onsubmit="submitPartyTxForm(event)" class="grid grid-2" style="gap:10px;">
      <input type="hidden" id="ptmEntityType" value="">
      <input type="hidden" id="ptmEntityCode" value="">
      <input type="hidden" id="ptmCurrentBalEgp" value="0">

      <div>
        <label>Transaction Type / نوع الحركة *</label>
        <select id="ptmTxKind" onchange="syncPartyTxKindUI()">
          <option value="INSTALLMENT">💵 Installment / دفعة قسط من الحساب</option>
          <option value="DEPOSIT">🏦 Deposit / عربون أو دفعة مقدمة</option>
          <option value="FULL_SETTLEMENT">✅ Full Settlement / تقفيل وسداد كامل الرصيد</option>
          <option value="ADVANCE_GIVEN">💸 Advance Given / صرف سلفة نقدية</option>
          <option value="ADVANCE_REPAID">↩️ Advance Repaid / توريد وسداد سلفة</option>
          <option value="INVOICE_CHARGE">🧾 New Invoice / إضافة فاتورة أو استحقاق</option>
          <option value="CREDIT_NOTE">✂️ Credit / خصم أو إشعار تسوية</option>
        </select>
      </div>

      <div>
        <label>Payment / Settlement Channel *</label>
        <select id="ptmMethod">
          <option value="SAFE_CYRENE">💵 Cyrene Safe (خزينة سيرين)</option>
          <option value="SAFE_JETTY">⚓ Travco Jetty Safe (خزينة السقالة)</option>
          <option value="BANK_MISR_EGP">🏦 Banque Misr EGP (بنك مصر ج.م)</option>
          <option value="BANK_MISR_USD">🏦 Banque Misr USD (بنك مصر دولار)</option>
          <option value="BANK_MISR_EUR">🏦 Banque Misr EUR (بنك مصر يورو)</option>
          <option value="INSTAPAY_TRANSFER">📲 InstaPay / Bank Transfer (إنستا باي)</option>
          <option value="OFFSET_SETTLEMENT">⚖️ Account Offset (مقاصة / تسوية)</option>
          <option value="PAYROLL_DEDUCTION">📋 Payroll Deduction (خصم شيت المرتبات)</option>
        </select>
      </div>

      <div>
        <label>Amount / المبلغ *</label>
        <input type="number" step="0.01" min="0.01" id="ptmAmount" required placeholder="e.g. 15000">
      </div>

      <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
        <div>
          <label>Currency / العملة</label>
          <select id="ptmCurrency">
            <option value="EGP">EGP (ج.م)</option>
            <option value="USD">USD ($)</option>
            <option value="EUR">EUR (€)</option>
            <option value="GBP">GBP (£)</option>
          </select>
        </div>
        <div>
          <label>Date / التاريخ</label>
          <input type="date" id="ptmDate" value="<?= gmdate('Y-m-d') ?>">
        </div>
      </div>

      <div>
        <label>Receipt / Voucher # (رقم الإيصال)</label>
        <input type="text" id="ptmReceiptNo" placeholder="Auto-generated if left blank">
      </div>

      <div style="display:flex;align-items:flex-end;">
        <label style="display:inline-flex;align-items:center;gap:7px;margin:0;cursor:pointer;color:#34d399;font-weight:700;padding-bottom:8px;">
          <input type="checkbox" id="ptmSyncCashbox" checked style="width:auto;">
          🧾 Post Live Safe Voucher (إذن خزينة)
        </label>
      </div>

      <div>
        <label>Description (English)</label>
        <input type="text" id="ptmDescEn" placeholder="e.g. Second installment on Safari statement">
      </div>
      <div>
        <label>البيان بالعربي</label>
        <input type="text" id="ptmDescAr" dir="rtl" placeholder="مثال: دفعة قسط تحت حساب رحلات الشهر">
      </div>

      <div style="grid-column:1/-1;display:flex;gap:8px;justify-content:flex-end;">
        <button type="button" class="btn" onclick="document.getElementById('partyTransactionModal').style.display='none'">Cancel</button>
        <button type="submit" class="btn btn-emerald" style="padding:10px 18px;font-weight:900;">💾 Save &amp; Update Final Balance</button>
      </div>
    </form>
  </div>
</div>

<!-- v3.7 Unified Website & All Online Hubs Confirmed Sale Modal -->
<div id="onlineSaleModal" class="modal-backdrop">
  <div class="card" style="width:100%;max-width:640px;max-height:92vh;overflow-y:auto;">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
      <h3 style="font-size:16px;" id="osmTitle">🌐 Register Confirmed Online Sale (Seller: WEBSITE)</h3>
      <button type="button" class="btn" onclick="document.getElementById('onlineSaleModal').style.display='none'">✕</button>
    </div>
    <p style="font-size:11.5px;color:#93c5fd;margin-bottom:11px;padding:7px 10px;border-radius:9px;background:rgba(0,210,255,0.09);border:1px solid rgba(0,210,255,0.3);">
      🌐 <b>Unified Online Seller (`@website.online` / `WEBSITE`):</b> All confirmed bookings from Website, WhatsApp, Instagram/Facebook, Google Ads, Tripadvisor, Viator &amp; GetYourGuide are registered under one Online Seller (0% rep commission — 100% Company Direct + auto VIP Guest Account).
    </p>
    <form onsubmit="submitOnlineSaleForm(event)" class="grid grid-2" style="gap:9px;">
      <input type="hidden" id="osmEventId" value="">
      <input type="hidden" id="osmVoucherNo" value="">

      <div>
        <label>🌐 Originating Online Hub / المنصة الأونلاين *</label>
        <select id="osmHub">
          <option value="WEBSITE_DIRECT">🌐 Official Website Direct (seacollegediveclub.com)</option>
          <option value="WHATSAPP_ONLINE">💬 WhatsApp Online Concierge (+201114567886)</option>
          <option value="META_INSTAGRAM_FB">📱 Instagram &amp; Facebook Inbox / Meta Ads</option>
          <option value="GOOGLE_ADS">🔍 Google Search, Ads &amp; Google Maps</option>
          <option value="TRIPADVISOR">🦉 Tripadvisor</option>
          <option value="VIATOR">🧭 Viator</option>
          <option value="GETYOURGUIDE">🎟️ GetYourGuide</option>
          <option value="TIKTOK_YOUTUBE">🎬 TikTok &amp; YouTube</option>
          <option value="KLOOK_OTA">🌍 Klook / Booking.com / Other OTA Hub</option>
          <option value="EMAIL_CONCIERGE">✉️ Direct Email Concierge</option>
        </select>
      </div>
      <div>
        <label>📅 Trip Date / تاريخ الرحلة *</label>
        <input type="date" id="osmDate" required value="<?= gmdate('Y-m-d') ?>">
      </div>

      <div>
        <label>👤 Guest Full Name / اسم العميل *</label>
        <input type="text" id="osmGuestName" required placeholder="e.g. Elena Conti">
      </div>
      <div>
        <label>📞 Phone / WhatsApp</label>
        <input type="text" id="osmPhone" placeholder="+39 347 123 4567">
      </div>

      <div>
        <label>✉️ Guest Email (Optional — Auto-Sends VIP Login!)</label>
        <input type="email" id="osmEmail" placeholder="guest@example.com">
      </div>
      <div>
        <label>🌍 Language / اللغة</label>
        <select id="osmLang">
          <option value="en">🇬🇧 English (en)</option>
          <option value="ru">🇷🇺 Русский (ru)</option>
          <option value="it">🇮🇹 Italiano (it)</option>
          <option value="de">🇩🇪 Deutsch (de)</option>
          <option value="pl">🇵🇱 Polski (pl)</option>
          <option value="fr">🇫🇷 Français (fr)</option>
          <option value="ar">🇪🇬 العربية (ar)</option>
          <option value="zh">🇨🇳 中文 (zh)</option>
        </select>
      </div>

      <div>
        <label>🤿 Select Catalog Trip / اختر الرحلة من الكتالوج</label>
        <select id="osmProdSelect" onchange="onOnlineSaleCatalogChange()"></select>
      </div>
      <div>
        <label>✏️ Trip Title (or Custom Online Package)</label>
        <input type="text" id="osmTripName" required placeholder="Ras Mohammed & White Island Boat Trip">
      </div>

      <div>
        <label>👥 PAX (Adults / Children / Infants)</label>
        <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:6px;">
          <input type="number" id="osmAdults" min="1" value="2" oninput="recalcOnlineSalePreview()" title="Adults">
          <input type="number" id="osmChildren" min="0" value="0" oninput="recalcOnlineSalePreview()" title="Children">
          <input type="number" id="osmInfants" min="0" value="0" oninput="recalcOnlineSalePreview()" title="Infants">
        </div>
      </div>
      <div>
        <label>🏨 Sharm Hotel &amp; Room #</label>
        <div style="display:grid;grid-template-columns:2fr 1fr;gap:6px;">
          <input type="text" id="osmHotel" list="osmHotelsDatalist" placeholder="Cyrene Sharm / Savoy / Online Direct">
          <input type="text" id="osmRoom" placeholder="Rm 205">
        </div>
        <datalist id="osmHotelsDatalist"></datalist>
      </div>

      <div>
        <label>💶 Total Confirmed Sale Price *</label>
        <div style="display:grid;grid-template-columns:2fr 1fr;gap:6px;">
          <input type="number" step="0.01" min="0" id="osmTotalAmt" required value="90" oninput="if(document.getElementById('osmFullPaidChk').checked){document.getElementById('osmPaidAmt').value=this.value;}recalcOnlineSalePreview();">
          <select id="osmCurr" onchange="document.getElementById('osmPaidCurr').value=this.value;recalcOnlineSalePreview();">
            <option value="EUR">EUR (€)</option>
            <option value="USD">USD ($)</option>
            <option value="GBP">GBP (£)</option>
            <option value="EGP">EGP</option>
          </select>
        </div>
      </div>
      <div>
        <label>💳 Paid Online / Deposit Received</label>
        <div style="display:grid;grid-template-columns:2fr 1fr;gap:6px;">
          <input type="number" step="0.01" min="0" id="osmPaidAmt" value="90" oninput="recalcOnlineSalePreview()">
          <select id="osmPaidCurr" onchange="recalcOnlineSalePreview()">
            <option value="EUR">EUR (€)</option>
            <option value="USD">USD ($)</option>
            <option value="GBP">GBP (£)</option>
            <option value="EGP">EGP</option>
          </select>
        </div>
      </div>

      <div style="grid-column:1/-1;display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;padding:8px 11px;border-radius:10px;background:rgba(16,185,129,0.11);border:1px solid rgba(16,185,129,0.38);">
        <label style="margin:0;display:inline-flex;align-items:center;gap:8px;cursor:pointer;color:#6ee7b7;font-weight:800;">
          <input type="checkbox" id="osmFullPaidChk" checked style="width:auto;" onchange="if(this.checked){document.getElementById('osmPaidCurr').value=document.getElementById('osmCurr').value;document.getElementById('osmPaidAmt').value=document.getElementById('osmTotalAmt').value;}recalcOnlineSalePreview();">
          💯 Paid 100% Online (0 REST Remaining) / مدفوع بالكامل أونلاين
        </label>
        <span id="osmRestPreview" style="font-size:12px;font-weight:800;color:#fde68a;"></span>
      </div>

      <div style="grid-column:1/-1;display:flex;gap:8px;justify-content:flex-end;">
        <button type="button" class="btn" onclick="document.getElementById('onlineSaleModal').style.display='none'">Cancel</button>
        <button type="submit" class="btn btn-emerald" style="padding:10px 20px;font-weight:900;">✅ Confirm &amp; Register Under Seller WEBSITE</button>
      </div>
    </form>
  </div>
</div>

<!-- v3.7 Unified Omnichannel CRM Thread & Timeline Modal -->
<div id="omniThreadModal" class="modal-backdrop">
  <div class="card" style="width:100%;max-width:680px;max-height:92vh;overflow-y:auto;">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
      <h3 style="font-size:16px;">🧵 Unified Omnichannel Thread &amp; Audit Timeline</h3>
      <button type="button" class="btn" onclick="document.getElementById('omniThreadModal').style.display='none'">✕</button>
    </div>
    <div id="omniThreadBody"></div>
  </div>
</div>

<!-- v3.14 Connected Ledgers, Supplier Rest-Cut Invoices, Nationality Reports & Salaries/Commissions Modal -->
<div id="v314ReportModal" class="modal-backdrop">
  <div class="card" style="width:100%;max-width:1120px;max-height:93vh;overflow-y:auto;">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:10px;border-bottom:1px solid var(--border);padding-bottom:8px;">
      <h3 id="v314ReportTitle" style="font-size:16px;color:#7dd3fc;margin:0;">📊 Connected Sheet Report</h3>
      <div style="display:flex;gap:6px;align-items:center;">
        <button type="button" class="btn" onclick="window.print()">🖨️ Print</button>
        <button type="button" class="btn" onclick="document.getElementById('v314ReportModal').style.display='none'">✕</button>
      </div>
    </div>
    <div id="v314ReportBody"></div>
  </div>
</div>

<!-- v3.18 Divers Directory, Boat Diver Allocation & Onboard Extra Dives Modal -->
<div id="v318OpsModal" class="modal-backdrop" onclick="if(event.target===this)this.style.display='none'">
  <div class="card" style="width:100%;max-width:900px;max-height:92vh;overflow-y:auto;">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:10px;border-bottom:1px solid var(--border);padding-bottom:8px;">
      <h3 id="v318OpsModalTitle" style="font-size:16px;color:#6ee7b7;margin:0;">🛥️🤿 Divers &amp; Boat Operations</h3>
      <button type="button" class="btn" onclick="document.getElementById('v318OpsModal').style.display='none'">✕</button>
    </div>
    <div id="v318OpsModalBody"></div>
  </div>
</div>

<!-- v3.15/v3.17 Mobile Categorized Quick-Navigation Bottom Sheet Drawer -->
<div id="mobileMoreDrawerModal" class="modal-backdrop" onclick="if(event.target===this)this.style.display='none'">
  <div class="card" style="width:100%;max-width:520px;max-height:88vh;overflow-y:auto;align-self:flex-end;border-radius:18px 18px 10px 10px;">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;border-bottom:1px solid var(--border);padding-bottom:8px;">
      <h3 id="mobileMoreTitle" style="font-size:15px;color:var(--cyan);margin:0;">📱 All Sections &amp; Sheets</h3>
      <button type="button" class="btn" onclick="document.getElementById('mobileMoreDrawerModal').style.display='none'">✕</button>
    </div>
    <div id="mobileMoreBody" style="display:flex;flex-direction:column;gap:10px;"></div>
  </div>
</div>

<!-- v3.17 Instant Quick-Jump & Global Workspace Command Modal (Ctrl+K) -->
<div id="quickJumpModal" class="modal-backdrop" onclick="if(event.target===this)this.style.display='none'">
  <div class="card" style="width:100%;max-width:680px;max-height:86vh;overflow-y:auto;">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:10px;">
      <h3 id="quickJumpTitle" style="font-size:15.5px;color:var(--cyan);margin:0;">🔍 انتقال وبحث سريع في كل الشيتات والحسابات • Quick Jump</h3>
      <button type="button" class="btn" onclick="document.getElementById('quickJumpModal').style.display='none'">✕</button>
    </div>
    <input type="search" id="quickJumpInput" placeholder="ابحث عن شيت، حجز، خزينة، درويش، مورد، تقرير... / Search sheet, client, supplier, report..." style="width:100%;padding:11px 13px;font-size:14.5px;font-weight:700;margin-bottom:10px;" oninput="renderQuickJumpResults(this.value)">
    <div id="quickJumpBody" style="display:flex;flex-direction:column;gap:7px;max-height:60vh;overflow-y:auto;"></div>
  </div>
</div>

<nav id="mobileBottomNav" class="bottom-dock"></nav>

<div id="toast" class="toast"></div>

<script src="/assets/erp/qrcode.js"></script>
<script>
let STATE = {
  lang: 'en',
  csrf: <?= json_encode($csrf) ?>,
  user: null,
  perms: [],
  activeTab: '',
  navHistory: [],
  navShowAllTabs: false,
  compactBanner: false,
  quickJumpQuery: '',
  horizon: 'monthly',
  yearFilter: '',
  monthFilter: '',
  reportMonth: '2026-10',
  walletMonth: '2026-10',
  walletSeller: '',
  suppliersHub: null,
  suppliersSubTab: 'costs',
  suppliersCat: 'ALL',
  suppliersFilterSup: 'ALL',
  suppliersSearch: '',
  staffRewards: null,
  staffRewardsType: 'ALL',
  staffRewardsMonth: 'ALL',
  accountsDir: null,
  accountsFilterType: 'ALL',
  accountsSearch: '',
  activeDossier: null,
  dossierTargetType: '',
  dossierTargetCode: '',
  dossierLineFilter: 'ALL',
  prevTabBeforeDossier: '',
  onlineSalesHub: null,
  onlineHubMonth: 'ALL',
  onlineHubFilter: 'ALL',
  onlineSubView: 'all',
  fbkSafariSpec: {},
  pnlViewMode: 'consolidated',
  bankViewMode: 'all3',
  pitchLang: 'en',
  pitchCurr: 'EUR',
  pitchCat: 'ALL',
  pitchQuery: '',
  pitchHotel: 'Cyrene Sharm Hotel',
  pitchHotelSearch: '',
  pitchDrawerOpen: false,
  pitchPickup: '07:55–08:10',
  pitchSaleMode: 'INSHEET',
  pitchSupplierCost: 0,
  pitchPax: 2,
  pitchChildren: 0,
  pitchInfants: 0,
  pitchDiscType: 'NONE',
  pitchDiscVal: 0,
  walletPromoType: 'PERCENT',
  walletPromoVal: 10,
  walletPromoUrl: '',
  sellerBiHorizon: 'monthly',
  sellerBiFrom: '2026-10-01',
  sellerBiTo: '2026-10-31',
  sellerBi: null,
  notifications: [],
  unreadNotifs: 0,
  inboxData: null,
  inboxFilter: 'all',
  unreadInbox: 0,
  dismissedPinId: 0,
  inboxDraft: {
    msg_type: 'CONGRATULATIONS',
    priority: 'CELEBRATION',
    audience_type: 'ALL',
    audience_target: '',
    spotlight_username: '',
    badge_icon: '🎉',
    title_en: '',
    title_ar: '',
    body_en: '',
    body_ar: '',
    action_tab: '',
    is_pinned: true
  },
  bi: null,
  ws: null,
  sellerCatalog: null,
  sellerWallet: null,
  monthlyPack: null,
  guestCatalog: null,
  guestPortal: null,
  guestLang: 'en',
  guestCurr: 'EUR',
  guestCat: 'ALL',
  guestQuery: '',
  guestCrm: null,
  guestCrmFilter: 'all',
  guestCrmSearch: '',
  omniCrm: null,
  omniFilterStage: 'ALL',
  omniFilterChannel: 'ALL',
  omniFilterLang: 'all',
  omniSearch: '',
  omniSubView: 'pipeline',
  omniActiveThread: null,
  resSheetData: null,
  resHorizon: 'auto',
  resDate: '',
  resDateFrom: '',
  resDateTo: '',
  resMonth: 'ALL',
  resSection: 'ALL',
  resExecutor: 'ALL',
  resSeller: 'ALL',
  resState: 'ALL',
  resSearch: '',
  resDrillLabel: null,
  resPage: 1,
  resSubView: 'sheet',
  resDisplayMode: 'auto',
  resCalendarOpen: false,
  resCalendarMonth: '',
  collapsedResDates: {},
  collapsedSheetDates: {},
  resFocusSheet: false,
  mobileFiltersOpen: false,
  sheetPaperMode: false,
  workbookData: null,
  wbMonth: '2026-10',
  wbCostCenter: 'ALL',
  wbVessel: 'ALL',
  wbExpQuery: '',
  accSheetTab: 'all',
  arApSubFilter: 'ALL',
  wbLoading: false,
  resGroupBy: 'date',
  collapsedResGroups: {},
  nvCategoryFilter: 'ALL',
  nvStickyDate: '',
  nvStickySeller: '',
  boatOpsBoard: null,
  boatOpsDate: '',
  boatOpsMonth: '2026-11',
  boatOpsHorizon: 'day',
  boatOpsBoat: 'ALL',
  diverLedgersData: null,
  diverLedgersTab: 'permanent',
  diverLedgersMonth: '2026-11',
  diverLedgersDiver: 'ALL',
  directory: []
};

function isGuestCustomerUser() {
  return Boolean(STATE.user && STATE.user.role_code === 'GUEST_CUSTOMER');
}

function canViewTripCosts() {
  const u = STATE.user || {};
  const rc = String(u.role_code || '').toUpperCase();
  if (['OWNER_ADMIN', 'GENERAL_MANAGER', 'CHIEF_ACCOUNTANT', 'ACCOUNTING_MANAGER'].includes(rc)) {
    return true;
  }
  return hasPerm('finance.view_costs');
}

function isResOrOpsDeskOnly() {
  if (canViewTripCosts()) return false;
  const u = STATE.user || {};
  const rc = String(u.role_code || '').toUpperCase();
  if (['RESERVATION_AGENT', 'OPERATION_AGENT', 'RESERVATION_OPERATION', 'OPERATIONS_MANAGER', 'TECHNICAL_MANAGER'].includes(rc)) {
    return true;
  }
  return hasPerm('res.manage_bookings', 'ops.allocate_divers_extras');
}

function hasReservationDeskPerm() {
  return hasPerm('res.manage_bookings', 'sales.create_voucher');
}

function hasOperationDeskPerm() {
  return hasPerm('ops.allocate_divers_extras', 'ops.assign_boat_driver', 'ops.view_manifests');
}

function isSalesRepUser() {
  const u = STATE.user || {};
  const rc = String(u.role_code || '').toUpperCase();
  if (['RESERVATION_AGENT', 'OPERATION_AGENT', 'RESERVATION_OPERATION', 'TECHNICAL_MANAGER'].includes(rc)) return false;
  return u.role_code === 'SALES_REP' || (
    hasPerm('sales.create_voucher', 'sales.view_own_sales') &&
    !hasPerm('bi.view_executive', 'gl.view_all_ledgers', 'ops.view_manifests', 'safe.view_balances', 'bi.view_partner_fleet', 'crew.view_own_manifest', 'res.manage_bookings', 'ops.allocate_divers_extras', 'finance.view_costs')
  );
}

function syncSheetThemeButton() {
  const ar = STATE.lang === 'ar';
  if (document.body) {
    const cls = [];
    if (STATE.user && isSalesRepUser()) cls.push('role-seller');
    if (STATE.sheetPaperMode) cls.push('sheet-paper-mode');
    document.body.className = cls.join(' ');
  }
  const btn = document.getElementById('sheetThemeBtn');
  if (btn) {
    btn.innerHTML = STATE.sheetPaperMode
      ? (ar ? '🌙 وضع ليلي / Dark' : '🌙 Night Mode')
      : (ar ? '☀️ شيت فاتح / Excel' : '☀️ Paper Sheet Mode');
  }
}

function toggleSheetPaperTheme() {
  STATE.sheetPaperMode = !STATE.sheetPaperMode;
  try {
    if (typeof localStorage !== 'undefined' && localStorage) {
      localStorage.setItem('sc_erp_sheet_paper_mode', STATE.sheetPaperMode ? '1' : '0');
    }
  } catch (_) {}
  syncSheetThemeButton();
  if (STATE.activeTab === 'exec_bi') drawTrendChart();
}

function buildWorkbookQueryParams(overrides = {}) {
  if (overrides.month !== undefined) STATE.wbMonth = overrides.month;
  if (overrides.cost_center !== undefined) STATE.wbCostCenter = overrides.cost_center;
  if (overrides.vessel !== undefined) STATE.wbVessel = overrides.vessel;
  if (overrides.exp_q !== undefined) STATE.wbExpQuery = overrides.exp_q;
  return {
    action: 'workbook_sheets_dashboard',
    month: STATE.wbMonth || '2026-10',
    cost_center: STATE.wbCostCenter || 'ALL',
    vessel: STATE.wbVessel || 'ALL',
    exp_q: STATE.wbExpQuery || ''
  };
}

async function reloadWorkbookSheets(overrides = {}) {
  const qp = buildWorkbookQueryParams(overrides);
  STATE.wbLoading = true;
  try {
    const res = await apiGet(qp);
    if (res && res.ok) {
      STATE.workbookData = res;
      if (res.active_month) STATE.wbMonth = res.active_month;
    }
  } catch (_) {}
  STATE.wbLoading = false;
  return renderApp();
}

function ensureWorkbookSheetsLoaded() {
  if (STATE.workbookData || STATE.wbLoading) return;
  if (!hasPerm('gl.view_all_ledgers', 'bi.view_executive', 'safe.view_balances', 'safe.record_tx')) return;
  STATE.wbLoading = true;
  apiGet(buildWorkbookQueryParams()).then((res) => {
    STATE.wbLoading = false;
    if (res && res.ok) {
      STATE.workbookData = res;
      if (res.active_month) STATE.wbMonth = res.active_month;
      if (STATE.activeTab === 'accounting_gl' || STATE.activeTab === 'treasury_safe' || STATE.activeTab === 'exec_bi') {
        renderApp();
      }
    }
  }).catch(() => { STATE.wbLoading = false; });
}

function pushErpNavSnapshot() {
  if (!STATE.user || !STATE.activeTab) return;
  const snap = {
    tab: STATE.activeTab,
    accSheetTab: STATE.accSheetTab || 'all',
    arApSubFilter: STATE.arApSubFilter || 'ALL',
    resSubView: STATE.resSubView || 'sheet'
  };
  if (!Array.isArray(STATE.navHistory)) STATE.navHistory = [];
  const last = STATE.navHistory[STATE.navHistory.length - 1];
  if (last && last.tab === snap.tab && last.accSheetTab === snap.accSheetTab && last.resSubView === snap.resSubView) {
    return;
  }
  STATE.navHistory.push(snap);
  if (STATE.navHistory.length > 18) STATE.navHistory.shift();
}

function navigateErpTab(targetTab, opts = {}) {
  if (!targetTab) return renderApp();
  const changing = STATE.activeTab !== targetTab
    || (opts.accSheetTab && opts.accSheetTab !== STATE.accSheetTab)
    || (opts.resSubView && opts.resSubView !== STATE.resSubView);
  if (changing && !opts.skipHistory) {
    pushErpNavSnapshot();
  }
  STATE.activeTab = targetTab;
  if (opts.accSheetTab !== undefined) STATE.accSheetTab = opts.accSheetTab;
  if (opts.arApSubFilter !== undefined) STATE.arApSubFilter = opts.arApSubFilter;
  if (opts.resSubView !== undefined) STATE.resSubView = opts.resSubView;
  if (opts.accountsFilterType !== undefined) {
    STATE.accountsFilterType = opts.accountsFilterType;
    STATE.accountsDir = null;
  }
  if (targetTab === 'accounting_gl' || targetTab === 'treasury_safe' || targetTab === 'exec_bi') {
    ensureWorkbookSheetsLoaded();
  }
  return renderApp();
}

function goBackErpNav() {
  if (!Array.isArray(STATE.navHistory) || !STATE.navHistory.length) {
    return goHomeErpNav();
  }
  const prev = STATE.navHistory.pop();
  if (!prev || !prev.tab) return goHomeErpNav();
  STATE.activeTab = prev.tab;
  if (prev.accSheetTab) STATE.accSheetTab = prev.accSheetTab;
  if (prev.arApSubFilter) STATE.arApSubFilter = prev.arApSubFilter;
  if (prev.resSubView) STATE.resSubView = prev.resSubView;
  return renderApp();
}

function goHomeErpNav() {
  const tabs = buildTabsForUser();
  const homeId = tabs[0] ? tabs[0].id : 'exec_bi';
  if (STATE.activeTab && STATE.activeTab !== homeId) {
    pushErpNavSnapshot();
  }
  STATE.activeTab = homeId;
  return renderApp();
}

function getDepartmentPillarsForTabs(tabs, ar) {
  const tabMap = {};
  (tabs || []).forEach((t) => { tabMap[t.id] = t; });
  const unverCnt = Number((STATE.resSheetData && STATE.resSheetData.global_unverified_alert && STATE.resSheetData.global_unverified_alert.count) || 0);
  const defs = [
    {
      id: 'dashboard_bi',
      ico: '📊',
      title: ar ? 'القيادة والملاك' : 'Dashboard & BI',
      sub: ar ? 'الملخص المالي • التقارير • الربحية • التصدير' : 'Executive Summary • Monthly Pack • ROI • Exports',
      tabIds: ['exec_bi', 'monthly_reports', 'profitability', 'exports_hub'],
      extraActiveIds: [],
      badge: 0
    },
    {
      id: 'reservations_ops',
      ico: '🎫',
      title: ar ? 'الحجوزات والتشغيل' : 'Reservations & Trips',
      sub: ar ? 'شيت الحجوزات • المراكب والغواصين • الباصات • حجز جديد' : '5-Sheet Reservations • Boats & Divers • Transfers • Book',
      tabIds: ['vouchers_ops', 'new_voucher', 'boat_divers_ops', 'seller_pitch', 'gear_assets', 'partner_fleet'],
      extraActiveIds: [],
      badge: isResOrOpsDeskOnly() ? 0 : unverCnt
    },
    {
      id: 'accounting_safe',
      ico: '📗',
      title: ar ? 'الحسابات والخزينة' : 'Accounting & Safe',
      sub: ar ? 'دفتر الحسابات • دفاتر الغواصين • الخزينة • كشوف العملاء' : '8-Sheet GL • Diver Ledgers • Safe • 360° Ledgers',
      tabIds: ['accounting_gl', 'diver_ledgers', 'treasury_safe', 'accounts_hub', 'suppliers_costs_hub', 'staff_rewards'],
      extraActiveIds: ['entity_dossier'],
      badge: 0
    },
    {
      id: 'online_crm',
      ico: '🌐',
      title: ar ? 'الأونلاين والمبيعات' : 'Online & Sellers',
      sub: ar ? 'حجوزات الموقع • CRM الذكي • محافظ المناديب' : 'Website Bookings • AI CRM • Seller Wallets',
      tabIds: ['website_crm', 'omnichannel_crm', 'seller_wallet', 'guest_crm_vault'],
      extraActiveIds: [],
      badge: 0
    },
    {
      id: 'team_inbox',
      ico: '👥',
      title: ar ? 'الفريق والرسائل' : 'Team & Inbox',
      sub: ar ? 'صندوق الرسائل • دليل الفريق • ملفي الشخصي' : 'Inbox Broadcasts • Team Directory • Profile',
      tabIds: ['company_inbox', 'team_profiles', 'trial_pilot', 'my_profile'],
      extraActiveIds: [],
      badge: Number(STATE.unreadInbox || 0)
    }
  ];

  const assigned = {};
  const pillars = [];
  defs.forEach((d) => {
    const matched = d.tabIds.map((id) => tabMap[id]).filter(Boolean);
    matched.forEach((m) => { assigned[m.id] = true; });
    if (matched.length > 0) {
      pillars.push({ ...d, tabs: matched, primaryTab: matched[0].id });
    }
  });
  const leftover = (tabs || []).filter((t) => !assigned[t.id]);
  if (leftover.length > 0 && pillars.length > 0) {
    pillars[pillars.length - 1].tabs.push(...leftover);
  }
  return pillars;
}

function getQuickJumpCatalog(ar) {
  const tabs = buildTabsForUser();
  const items = [];
  tabs.forEach((t) => {
    items.push({
      ico: t.ico || '📋',
      title: t.label,
      cat: ar ? 'قسم رئيسي' : 'Main Screen',
      keywords: `${t.id} ${t.short || ''} ${t.label}`,
      run: () => navigateErpTab(t.id)
    });
  });

  if (hasPerm('ops.view_manifests', 'jetty.scan_boarding_collect_rest', 'sales.view_own_sales', 'crew.view_own_manifest', 'res.manage_bookings', 'ops.allocate_divers_extras')) {
    items.push(
      { ico: '🟢', title: ar ? 'رحلات اليوم في شيت الحجوزات' : "Today's Trips in Reservation Sheet", cat: ar ? 'شيت الحجوزات' : 'Reservations', keywords: 'today current يوم رحلات اليوم reservation', run: () => jumpToTodayReservations() },
      { ico: '📗', title: ar ? 'شيت حجوزات شهر نوفمبر 2026 بالكامل' : 'November 2026 Full Month Reservation Sheet', cat: ar ? 'شيت الحجوزات' : 'Reservations', keywords: 'november 2026-11 نوفمبر شيت الشهر', run: () => openFullMonthReservationSheet('2026-11') },
      { ico: '🛥️', title: ar ? 'شيت OPERTION (توزيع المراكب والتنكات)' : 'OPERTION Sheet (Boats & Dive Tanks)', cat: ar ? 'شيت الحجوزات' : 'Reservations', keywords: 'opertion operation boats tanks مراكب تنكات', run: () => openOfficialWorkbookSheet('reservations', 'operation') },
      { ico: '🚌', title: ar ? 'شيت TRANSFIR (تحرك الباصات ومواعيد الفنادق)' : 'TRANSFIR Sheet (Bus Hotel Pickups)', cat: ar ? 'شيت الحجوزات' : 'Reservations', keywords: 'transfir transfer bus pickup باصات تحرك فنادق', run: () => openOfficialWorkbookSheet('reservations', 'transfer') },
      { ico: '🏜️', title: ar ? 'شيت RESERV (السفاري والرحلات الخارجية)' : 'RESERV Sheet (Safari & External Excursions)', cat: ar ? 'شيت الحجوزات' : 'Reservations', keywords: 'reserv safari quad cairo سفاري رحلات خارجية', run: () => openOfficialWorkbookSheet('reservations', 'excursions') }
    );
  }
  if (hasOperationDeskPerm() || canViewTripCosts()) {
    items.push(
      { ico: '🛥️🤿', title: ar ? 'تشغيل المراكب وتوزيع الغواصين والإكسترا' : 'Boat Daily Ops, Diver Allocation & Extra Dives', cat: ar ? 'التشغيل والغواصين' : 'Operations', keywords: 'boat divers permanent freelance extra dive مراكب غواصين اكسترا', run: () => navigateErpTab('boat_divers_ops') }
    );
  }
  if (canViewTripCosts()) {
    items.push(
      { ico: '🤿📒', title: ar ? 'دفاتر عمولات الغواصين (الدائمين مقابل الفري لانس)' : 'Separated Diver Commission Ledgers (Permanent vs Freelance)', cat: ar ? 'دفتر الحسابات' : 'Accounting Sheet', keywords: 'diver commission permanent freelance غواصين عمولات دائم فري لانس', run: () => navigateErpTab('diver_ledgers') }
    );
  }
  if (hasPerm('gl.view_all_ledgers', 'bi.view_executive')) {
    items.push(
      { ico: '💵', title: ar ? 'شيت إجمالي الإيرادات اليومية (سيرين + السقالة)' : 'Daily Revenue Sheet (Cyrene + Jetty 5-Currency)', cat: ar ? 'دفتر الحسابات' : 'Accounting Sheet', keywords: 'daily revenue ايراد سيرين السقالة', run: () => openOfficialWorkbookSheet('accounting', 'daily_rev') },
      { ico: '🏦', title: ar ? 'شيت الخزينة والعُهد اليومية (5 عملات)' : 'Daily Cashbox & Safe Sheet (5 Currencies)', cat: ar ? 'دفتر الحسابات' : 'Accounting Sheet', keywords: 'cashbox safe خزينة عهدة', run: () => openOfficialWorkbookSheet('accounting', 'cashbox') },
      { ico: '🧾', title: ar ? 'شيت أذون الصرف والمصروفات (اذن صرف)' : 'Expense Vouchers Sheet (اذن صرف)', cat: ar ? 'دفتر الحسابات' : 'Accounting Sheet', keywords: 'expenses vouchers اذن صرف مصروفات', run: () => openOfficialWorkbookSheet('accounting', 'expenses') },
      { ico: '📊', title: ar ? 'قائمة الأرباح والخسائر الموحدة والفروع (ACC P&L)' : 'Branch & Consolidated P&L Sheet (ACC)', cat: ar ? 'دفتر الحسابات' : 'Accounting Sheet', keywords: 'pnl profit loss ارباح خسائر acc', run: () => openOfficialWorkbookSheet('accounting', 'pnl') },
      { ico: '🏢', title: ar ? 'شيت عملاء الشركات B2B والموردين والأرصدة' : 'B2B Clients (AR), Suppliers (AP) & Masked Banks Sheet', cat: ar ? 'دفتر الحسابات' : 'Accounting Sheet', keywords: 'ar ap balances banks عملاء موردين بنوك ارصدة', run: () => openOfficialWorkbookSheet('accounting', 'ar_ap') },
      { ico: '⚓', title: ar ? 'شيت حسابات المراكب والشركاء (أوشينو • عمر 4 • نزار)' : 'Fleet Boats & Partner Equity Sheet', cat: ar ? 'دفتر الحسابات' : 'Accounting Sheet', keywords: 'boats partners oceano omar nizar مراكب شركاء اوشينو نزار', run: () => openOfficialWorkbookSheet('accounting', 'boats') },
      { ico: '👥', title: ar ? 'شيت المرتبات والعمولات الشهري (SALERY)' : 'Monthly Staff Payroll & Commissions Sheet (SALERY)', cat: ar ? 'دفتر الحسابات' : 'Accounting Sheet', keywords: 'payroll salary commissions مرتبات عمولات موظفين', run: () => openOfficialWorkbookSheet('accounting', 'payroll') },
      { ico: '🏢', title: ar ? 'فاتورة وكشف حساب عملاء درويش B2B (نحصل منه)' : 'Darwish B2B Receivable Trips Invoice (AR_DARWISH)', cat: ar ? 'عملاء الشركات B2B' : 'B2B Receivable', keywords: 'darwish darweish درويش عملاء شركات فاتورة b2b', run: () => openB2bClientInvoiceModal('AR_DARWISH', 'ALL') },
      { ico: '⚓', title: ar ? 'كشف حساب شراكة وإيجار المراكب — م درويش' : 'Eng. Darwish Yacht Partner Statement (PA_م_درويش)', cat: ar ? 'حسابات الشركاء' : 'Partner Account', keywords: 'darwish partner م درويش شراكة مراكب', run: () => openEntityDossier('PARTNER', 'PA_م_درويش') },
      { ico: '⚓', title: ar ? 'كشف حساب شراكة المركب نزار — م فريد' : 'Mr. Farid Yacht Partner Statement (PA_م_فريد)', cat: ar ? 'حسابات الشركاء' : 'Partner Account', keywords: 'farid partner م فريد نزار شراكة', run: () => openEntityDossier('PARTNER', 'PA_م_فريد') },
      { ico: '🏭', title: ar ? 'فاتورة وكشف حساب مورد السفاري — بكار (AP_BAKAR)' : 'Supplier Invoice & Statement — Bakkar Safari (AP_BAKAR)', cat: ar ? 'الموردين' : 'Suppliers', keywords: 'bakar bakkar بكار سفاري مورد', run: () => openEntityDossier('SUPPLIER', 'AP_BAKAR') }
    );
  }
  return items;
}

let QUICK_JUMP_ACTIONS = [];
function openQuickJumpModal(prefill = '') {
  const modal = document.getElementById('quickJumpModal');
  const inp = document.getElementById('quickJumpInput');
  const ttl = document.getElementById('quickJumpTitle');
  if (!modal || !inp) return;
  const ar = STATE.lang === 'ar';
  if (ttl) {
    ttl.textContent = ar ? '🔍 بحث وانتقال سريع لكل الأقسام والشيتات والحسابات' : '🔍 Quick Jump — Any Screen, Excel Sheet, B2B Client or Supplier';
  }
  inp.value = prefill || '';
  renderQuickJumpResults(inp.value);
  modal.style.display = 'flex';
  setTimeout(() => { try { inp.focus(); } catch (_) {} }, 30);
}

function runQuickJumpAction(idx) {
  const fn = QUICK_JUMP_ACTIONS[idx];
  const modal = document.getElementById('quickJumpModal');
  if (modal) modal.style.display = 'none';
  if (typeof fn === 'function') fn();
}

function renderQuickJumpResults(queryStr = '') {
  const body = document.getElementById('quickJumpBody');
  if (!body) return;
  const ar = STATE.lang === 'ar';
  const q = String(queryStr || '').trim().toLowerCase();
  const all = getQuickJumpCatalog(ar);
  const filtered = q
    ? all.filter((it) => `${it.title} ${it.cat} ${it.keywords}`.toLowerCase().includes(q))
    : all;
  QUICK_JUMP_ACTIONS = filtered.map((it) => it.run);
  if (!filtered.length) {
    body.innerHTML = `<div style="padding:14px;text-align:center;color:var(--muted);font-size:13px;">${ar ? 'لا توجد شاشة مطابقة — اضغط للبحث في شيت الحجوزات مباشرة:' : 'No direct screen match — search Reservations directly:'} <button type="button" class="btn btn-primary" style="margin-inline-start:6px;" onclick="document.getElementById('quickJumpModal').style.display='none';drillDownToReservations({q:'${esc(queryStr)}', labelEn:'Search: ${esc(queryStr)}', labelAr:'بحث: ${esc(queryStr)}'});">🔍 ${esc(queryStr)}</button></div>`;
    return;
  }
  body.innerHTML = filtered.slice(0, 24).map((it, idx) => `
    <button type="button" class="quick-jump-item" onclick="runQuickJumpAction(${idx})">
      <div style="display:flex;align-items:center;gap:10px;min-width:0;">
        <span style="font-size:18px;flex-shrink:0;">${esc(it.ico)}</span>
        <span style="font-weight:800;font-size:13px;overflow:hidden;text-overflow:ellipsis;">${esc(it.title)}</span>
      </div>
      <span class="dash-open-chip">${esc(it.cat)} ↗</span>
    </button>
  `).join('');
}

if (typeof window !== 'undefined' && typeof window.addEventListener === 'function') {
  window.addEventListener('keydown', (ev) => {
    if ((ev.ctrlKey || ev.metaKey) && String(ev.key || '').toLowerCase() === 'k') {
      if (STATE && STATE.user) {
        ev.preventDefault();
        openQuickJumpModal('');
      }
    }
  });
}

function openOfficialWorkbookSheet(workbook, subSheet = '') {
  pushErpNavSnapshot();
  if (workbook === 'owners') {
    STATE.activeTab = 'exec_bi';
    return renderApp();
  }
  if (workbook === 'reservations') {
    STATE.activeTab = 'vouchers_ops';
    if (subSheet) {
      if (subSheet === 'cards') {
        STATE.resSubView = 'sheet';
        STATE.resDisplayMode = 'cards';
      } else {
        STATE.resSubView = subSheet;
        STATE.resDisplayMode = 'table';
      }
    }
    return renderApp();
  }
  if (workbook === 'accounting') {
    if (hasPerm('gl.view_all_ledgers')) {
      STATE.activeTab = 'accounting_gl';
      if (subSheet) STATE.accSheetTab = subSheet;
    } else if (hasPerm('safe.view_balances')) {
      STATE.activeTab = 'treasury_safe';
    } else if (hasPerm('bi.view_executive')) {
      STATE.activeTab = 'monthly_reports';
    }
    ensureWorkbookSheetsLoaded();
    return renderApp();
  }
  if (workbook === 'online_team') {
    if (subSheet) {
      STATE.activeTab = subSheet;
    } else if (hasPerm('crm.manage_leads_ads', 'bi.view_executive', 'gl.view_all_ledgers')) {
      STATE.activeTab = 'website_crm';
    } else if (hasPerm('ops.view_manifests')) {
      STATE.activeTab = 'suppliers_costs_hub';
    } else {
      STATE.activeTab = 'company_inbox';
    }
    return renderApp();
  }
  return renderApp();
}

function fillAccount(uname) {
  document.getElementById('inpUser').value = uname;
  renderDirectory();
  const pw = document.getElementById('inpPass');
  pw.value = '';
  pw.focus();
}

function fmt(n, dec = 0) {
  const raw = Number(n);
  const v = Number.isFinite(raw) ? raw : 0;
  return v.toLocaleString('en-US', { minimumFractionDigits: dec, maximumFractionDigits: dec });
}
function esc(s) {
  const d = document.createElement('div');
  d.textContent = s == null ? '' : String(s);
  return d.innerHTML;
}
function showToast(msg) {
  const el = document.getElementById('toast');
  el.textContent = msg;
  el.style.display = 'block';
  setTimeout(() => { el.style.display = 'none'; }, 3200);
}
function hasPerm(...codes) {
  return codes.some((c) => STATE.perms.includes(c));
}

function toggleLang() {
  STATE.lang = STATE.lang === 'en' ? 'ar' : 'en';
  const root = document.getElementById('htmlRoot');
  root.lang = STATE.lang;
  root.dir = STATE.lang === 'ar' ? 'rtl' : 'ltr';
  document.getElementById('langBtn').textContent = STATE.lang === 'ar' ? '🇬🇧 English' : '🇪🇬 عربي / AR';
  document.getElementById('appTitle').textContent = STATE.lang === 'ar'
    ? 'سي كولدج دايف كلوب — دفاتر شيتات الحجوزات والحسابات والخزينة'
    : 'SEA COLLEGE DIVE CLUB — Reservations & Accounting Sheets';
  syncSheetThemeButton();
  return renderApp();
}

async function apiGet(params) {
  const qs = new URLSearchParams(params).toString();
  const r = await fetch('/handlers/erp_api.php?' + qs, { credentials: 'same-origin' });
  return r.json();
}
async function apiPost(payload) {
  const r = await fetch('/handlers/erp_api.php', {
    method: 'POST',
    credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': STATE.csrf },
    body: JSON.stringify({ ...payload, csrf_token: STATE.csrf })
  });
  return r.json();
}

async function boot() {
  try {
    if (typeof localStorage !== 'undefined' && localStorage && localStorage.getItem('sc_erp_sheet_paper_mode') === '1') {
      STATE.sheetPaperMode = true;
    }
  } catch (_) {}
  syncSheetThemeButton();
  if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('/assets/erp/sw.js').catch(() => {});
  }
  const dirRes = await apiGet({ action: 'directory_roles' });
  if (dirRes && dirRes.ok) {
    STATE.directory = dirRes.accounts || [];
    if (dirRes.csrf_token) STATE.csrf = dirRes.csrf_token;
    renderDirectory();
  }
  const me = await apiGet({ action: 'me' });
  if (me && me.csrf_token) STATE.csrf = me.csrf_token;
  if (me && me.authenticated) {
    STATE.user = me.user;
    STATE.perms = me.permissions || [];
    STATE.systemSettings = me.system_settings || {};
    STATE.unreadInbox = Number(me.unread_inbox_count || 0);
    await loadUserData();
  } else {
    document.getElementById('loginView').style.display = 'block';
    document.getElementById('appView').style.display = 'none';
  }
}

function renderAvatarHtml(u, size = 44) {
  const name = String((u && (u.display_name_en || u.username)) || 'SC').trim();
  const initials = name.split(/\s+/).slice(0, 2).map((w) => (w[0] || '')).join('').toUpperCase() || 'SC';
  const fSize = Math.max(11, Math.round(size * 0.36));
  if (u && u.avatar_url) {
    return `<img src="${esc(u.avatar_url)}" alt="${esc(name)}" class="avatar-circle" style="width:${size}px;height:${size}px;" onerror="this.outerHTML='<span class=\\'avatar-circle\\' style=\\'width:${size}px;height:${size}px;font-size:${fSize}px;\\'>${esc(initials)}</span>'">`;
  }
  return `<span class="avatar-circle" style="width:${size}px;height:${size}px;font-size:${fSize}px;">${esc(initials)}</span>`;
}

function waDigits(phone) {
  return String(phone || '').replace(/[^0-9]/g, '');
}

function renderDirectory() {
  const box = document.getElementById('roleDirectoryList');
  if (!box) return;
  const curVal = (document.getElementById('inpUser') && document.getElementById('inpUser').value) || '';
  const sellers = STATE.directory.filter((a) => a.role_code === 'SALES_REP');
  const others = STATE.directory.filter((a) => a.role_code !== 'SALES_REP');
  const tileHtml = (a) => {
    const shortEn = String(a.display_name_en || a.username).replace(/\s*\(.*?\)\s*/g, '');
    const shortAr = String(a.display_name_ar || '').replace(/\s*\(.*?\)\s*/g, '');
    const sel = curVal && curVal.toLowerCase() === String(a.username || '').toLowerCase();
    return `
      <button type="button" class="seller-login-tile ${sel ? 'selected' : ''}" onclick="fillAccount('${esc(a.username)}')">
        ${renderAvatarHtml(a, 38)}
        <div style="min-width:0;overflow:hidden;">
          <div style="font-size:12.5px;font-weight:900;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${esc(STATE.lang === 'ar' ? (shortAr || shortEn) : shortEn)}</div>
          <div style="font-size:10.5px;color:var(--muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">@${esc(a.username)}</div>
        </div>
      </button>
    `;
  };
  box.innerHTML = `
    ${sellers.length ? `
      <div style="font-size:11.5px;font-weight:800;color:#34d399;margin-bottom:2px;">💼 ${STATE.lang === 'ar' ? 'فريق المبيعات (اضغط على اسمك):' : 'Sales Team (Tap Your Name):'}</div>
      <div class="seller-login-grid">${sellers.map(tileHtml).join('')}</div>
    ` : ''}
    ${others.length ? `
      <details style="margin-top:6px;padding-top:6px;border-top:1px solid var(--border);">
        <summary style="cursor:pointer;font-size:12px;font-weight:800;color:var(--cyan);">👑 ${STATE.lang === 'ar' ? 'الملاك والحسابات والتشغيل والمراكب' : 'Owners, Accounting, Ops & Boat Crew'} (${others.length})</summary>
        <div class="seller-login-grid" style="margin-top:8px;">${others.map(tileHtml).join('')}</div>
      </details>
    ` : ''}
  `;
}

async function doLogin(e) {
  e.preventDefault();
  const errEl = document.getElementById('loginErr');
  errEl.style.display = 'none';
  const username = document.getElementById('inpUser').value.trim();
  const password = document.getElementById('inpPass').value;
  const res = await apiPost({ action: 'login', username, password });
  if (!res.ok) {
    errEl.textContent = res.error || 'Login failed';
    errEl.style.display = 'block';
    return;
  }
  STATE.user = res.user;
  STATE.perms = res.permissions || [];
  STATE.csrf = res.csrf_token || STATE.csrf;
  STATE.activeTab = '';
  STATE.sellerCatalog = null;
  STATE.sellerWallet = null;
  STATE.monthlyPack = null;
  STATE.inboxData = null;
  STATE.resSheetData = null;
  STATE.workbookData = null;
  STATE.accSheetTab = 'all';
  STATE.resHorizon = 'auto';
  STATE.resDate = '';
  await loadUserData();
}

async function doLogout() {
  await apiGet({ action: 'logout' });
  STATE.user = null;
  STATE.perms = [];
  STATE.bi = null;
  STATE.ws = null;
  STATE.sellerBi = null;
  STATE.sellerCatalog = null;
  STATE.sellerWallet = null;
  STATE.monthlyPack = null;
  STATE.inboxData = null;
  STATE.resSheetData = null;
  STATE.workbookData = null;
  STATE.accSheetTab = 'all';
  STATE.suppliersHub = null;
  STATE.staffRewards = null;
  STATE.accountsDir = null;
  STATE.activeDossier = null;
  STATE.notifications = [];
  STATE.unreadNotifs = 0;
  STATE.unreadInbox = 0;
  syncSheetThemeButton();
  document.getElementById('userBadge').style.display = 'none';
  document.getElementById('notifBtn').style.display = 'none';
  const admTop = document.getElementById('adminPortalTopBtn');
  if (admTop) admTop.style.display = 'none';
  const ib = document.getElementById('inboxTopBtn');
  if (ib) ib.style.display = 'none';
  const wbDesk = document.getElementById('workbookDeskSlot');
  if (wbDesk) wbDesk.innerHTML = '';
  document.getElementById('logoutBtn').style.display = 'none';
  document.getElementById('fabFeedback').style.display = 'none';
  document.getElementById('mobileBottomNav').className = 'bottom-dock';
  document.getElementById('appView').style.display = 'none';
  document.getElementById('loginView').style.display = 'block';
  renderDirectory();
}

function syncNotifBadge() {
  const nb = document.getElementById('notifBtn');
  const badge = document.getElementById('notifCountBadge');
  const ib = document.getElementById('inboxTopBtn');
  const ibLbl = document.getElementById('inboxTopLbl');
  const ibBadge = document.getElementById('inboxCountBadge');
  if (!STATE.user) {
    if (nb) nb.style.display = 'none';
    if (ib) ib.style.display = 'none';
    return;
  }
  if (nb && badge) {
    nb.style.display = 'inline-flex';
    const cnt = Number(STATE.unreadNotifs || 0);
    badge.textContent = String(cnt);
    badge.style.display = cnt > 0 ? 'inline-block' : 'none';
  }
  if (ib && ibBadge) {
    ib.style.display = 'inline-flex';
    if (ibLbl) ibLbl.textContent = STATE.lang === 'ar' ? 'الرسائل' : 'Inbox';
    const icnt = Number(STATE.unreadInbox || 0);
    ibBadge.textContent = String(icnt);
    ibBadge.style.display = icnt > 0 ? 'inline-block' : 'none';
  }
}

async function openCompanyInboxTab() {
  STATE.activeTab = 'company_inbox';
  const res = await apiGet({ action: 'inbox_messages', filter: STATE.inboxFilter || 'all' });
  if (res && res.ok) {
    STATE.inboxData = res;
    STATE.unreadInbox = Number(res.unread_count || 0);
    syncNotifBadge();
  }
  return renderApp();
}

async function openNotificationsModal() {
  const res = await apiGet({ action: 'notifications' });
  if (res && res.ok) {
    STATE.notifications = res.notifications || [];
    STATE.unreadNotifs = Number(res.unread_count || 0);
    if (res.unread_inbox_count !== undefined) STATE.unreadInbox = Number(res.unread_inbox_count || 0);
    syncNotifBadge();
  }
  const box = document.getElementById('notifListBox');
  const list = STATE.notifications || [];
  if (!list.length) {
    box.innerHTML = `<div style="padding:18px;text-align:center;color:var(--muted);font-size:13px;">No notifications yet — new shareable link bookings, confirmations &amp; settlements appear here instantly!</div>`;
  } else {
    box.innerHTML = list.map((n) => {
      const unread = Number(n.is_read || 0) === 0;
      const vno = String(n.related_voucher_no || '');
      const isNewLink = String(n.notif_type || '') === 'NEW_LINK_BOOKING';
      const isInboxMsg = String(n.notif_type || '').startsWith('INBOX_');
      return `
        <div style="padding:11px 12px;border-radius:11px;background:${unread ? 'rgba(0,210,255,0.11)' : 'rgba(6,21,38,0.68)'};border:1px solid ${unread ? 'rgba(0,210,255,0.45)' : 'var(--border)'};">
          <div style="display:flex;justify-content:space-between;gap:8px;align-items:center;">
            <b style="font-size:13px;color:${unread ? 'var(--cyan)' : 'var(--text)'};">${esc(n.title)}</b>
            <span style="font-size:10.5px;color:var(--muted);">${esc(String(n.created_at || '').slice(0, 16))}</span>
          </div>
          <div style="font-size:12px;color:#cbd5e1;margin-top:4px;line-height:1.45;">${esc(n.body)}</div>
          <div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:8px;">
            ${isNewLink && vno ? `<button type="button" class="btn btn-emerald" onclick="sellerConfirmByVoucher('${esc(vno)}')">✅ Confirm Booking to Reservations</button>` : ''}
            ${vno ? `<button type="button" class="btn" onclick="document.getElementById('notifModal').style.display='none';STATE.activeTab='vouchers_ops';renderApp();">🎫 Open Voucher ${esc(vno)}</button>` : ''}
            ${isInboxMsg ? `<button type="button" class="btn btn-amber" onclick="document.getElementById('notifModal').style.display='none';openCompanyInboxTab();">📨 Open Inbox</button>` : ''}
          </div>
        </div>
      `;
    }).join('');
  }
  document.getElementById('notifModal').style.display = 'flex';
}

async function markAllNotifsRead() {
  await apiPost({ action: 'mark_notifications_read' });
  STATE.unreadNotifs = 0;
  STATE.notifications = (STATE.notifications || []).map((n) => ({ ...n, is_read: 1 }));
  syncNotifBadge();
  openNotificationsModal();
}

async function loadUserData() {
  document.getElementById('loginView').style.display = 'none';
  document.getElementById('appView').style.display = 'block';
  document.getElementById('logoutBtn').style.display = 'inline-flex';
  const isGuest = isGuestCustomerUser();
  document.getElementById('fabFeedback').style.display = isGuest ? 'none' : 'block';
  const ub = document.getElementById('userBadge');
  ub.style.display = 'inline-flex';
  const dispName = STATE.lang === 'ar'
    ? (STATE.user.display_name_ar || STATE.user.display_name_en || STATE.user.username)
    : (STATE.user.display_name_en || STATE.user.username);
  ub.innerHTML = `${renderAvatarHtml(STATE.user, 24)} <span>${esc(dispName)}</span>`;

  if (isGuest) {
    await Promise.all([
      apiGet({ action: 'role_workspace' }).then((r) => {
        if (r && r.ok) {
          STATE.ws = r;
          STATE.notifications = r.notifications || [];
          STATE.unreadNotifs = Number(r.unread_notifications_count || 0);
          STATE.unreadInbox = Number(r.unread_inbox_count || 0);
        }
      }),
      apiGet({ action: 'guest_portal_data' }).then((r) => {
        if (r && r.ok) {
          STATE.guestPortal = r;
          if (r.guest_account && r.guest_account.preferred_lang) {
            STATE.guestLang = r.guest_account.preferred_lang;
          }
        }
      })
    ]);
    const gcRes = await apiGet({ action: 'guest_catalog', lang: STATE.guestLang || 'en' });
    if (gcRes && gcRes.ok) STATE.guestCatalog = gcRes;
    syncNotifBadge();
    await renderApp();
    return;
  }

  // Land each office department directly on their familiar daily Excel sheet workbook!
  if (!STATE.activeTab && STATE.user) {
    const rc = String(STATE.user.role_code || '').toUpperCase();
    if ((rc === 'CHIEF_ACCOUNTANT' || rc === 'ACCOUNTING_MANAGER' || rc === 'ACCOUNTANT' || rc === 'CFO') && hasPerm('gl.view_all_ledgers')) {
      STATE.activeTab = 'accounting_gl';
    } else if (rc === 'GENERAL_MANAGER') {
      STATE.activeTab = hasPerm('bi.view_executive') ? 'exec_bi' : 'accounting_gl';
    } else if (rc === 'CASHIER_TREASURY' && hasPerm('safe.view_balances')) {
      STATE.activeTab = 'treasury_safe';
    } else if (rc === 'OPERATION_AGENT' && !hasPerm('res.manage_bookings') && hasOperationDeskPerm()) {
      STATE.activeTab = 'boat_divers_ops';
    } else if (rc === 'TECHNICAL_MANAGER' && hasOperationDeskPerm()) {
      STATE.activeTab = 'boat_divers_ops';
    } else if (['RESERVATION_AGENT', 'RESERVATION_OPERATION', 'OPERATIONS_MANAGER', 'JETTY_SUPERVISOR', 'JETTY_DISPATCH', 'BOAT_CAPTAIN_CREW', 'DIVE_INSTRUCTOR'].includes(rc) && (hasPerm('ops.view_manifests', 'jetty.scan_boarding_collect_rest', 'crew.view_own_manifest', 'res.manage_bookings', 'ops.allocate_divers_extras'))) {
      STATE.activeTab = 'vouchers_ops';
    }
  }

  const jobs = [
    apiGet({ action: 'role_workspace' }).then((r) => {
      if (r && r.ok) {
        STATE.ws = r;
        STATE.notifications = r.notifications || [];
        STATE.unreadNotifs = Number(r.unread_notifications_count || 0);
        if (r.unread_inbox_count !== undefined) STATE.unreadInbox = Number(r.unread_inbox_count || 0);
      }
    }),
    apiGet({ action: 'inbox_messages', filter: STATE.inboxFilter || 'all' }).then((r) => {
      if (r && r.ok) {
        STATE.inboxData = r;
        STATE.unreadInbox = Number(r.unread_count || 0);
      }
    })
  ];
  if (hasPerm('bi.view_executive')) {
    jobs.push(apiGet({ action: 'executive_bi', horizon: STATE.horizon, year: STATE.yearFilter, month: STATE.monthFilter }).then((r) => { if (r && r.ok) STATE.bi = r; }));
  }
  if (hasPerm('bi.view_executive', 'gl.view_all_ledgers')) {
    jobs.push(apiGet({ action: 'monthly_report_pack', month: STATE.reportMonth }).then((r) => { if (r && r.ok) STATE.monthlyPack = r; }));
    jobs.push(apiGet({ action: 'seller_performance_bi', horizon: STATE.sellerBiHorizon, date_from: STATE.sellerBiFrom, date_to: STATE.sellerBiTo }).then((r) => { if (r && r.ok) STATE.sellerBi = r; }));
  }
  if (hasPerm('gl.view_all_ledgers', 'bi.view_executive', 'safe.view_balances', 'safe.record_tx') && !isSalesRepUser()) {
    jobs.push(apiGet(buildWorkbookQueryParams()).then((r) => {
      if (r && r.ok) {
        STATE.workbookData = r;
        if (r.active_month) STATE.wbMonth = r.active_month;
      }
    }).catch(() => {}));
  }
  if (hasPerm('sales.create_voucher', 'sales.view_own_sales', 'res.manage_bookings')) {
    jobs.push(apiGet({ action: 'seller_catalog', lang: STATE.pitchLang }).then((r) => { if (r && r.ok) STATE.sellerCatalog = r; }));
  }
  if (hasPerm('sales.view_own_sales', 'bi.view_executive', 'gl.view_all_ledgers', 'hr.manage_payroll')) {
    const wParams = { action: 'seller_wallet', month: STATE.walletMonth };
    if (STATE.walletSeller) wParams.seller = STATE.walletSeller;
    jobs.push(apiGet(wParams).then((r) => { if (r && r.ok) STATE.sellerWallet = r; }));
  }
  if (hasPerm('crm.manage_leads_ads', 'bi.view_executive')) {
    jobs.push(apiGet({ action: 'marketing_guest_accounts', filter: STATE.guestCrmFilter || 'all' }).then((r) => { if (r && r.ok) STATE.guestCrm = r; }));
  }
  if (hasPerm('crm.manage_leads_ads', 'bi.view_executive', 'gl.view_all_ledgers') && !isSalesRepUser()) {
    jobs.push(apiGet({ action: 'online_sales_hub', month: STATE.onlineHubMonth || 'ALL', hub: STATE.onlineHubFilter || 'ALL' }).then((r) => { if (r && r.ok) STATE.onlineSalesHub = r; }));
    jobs.push(apiGet({ action: 'omnichannel_crm_workspace' }).then((r) => { if (r && r.ok) STATE.omniCrm = r; }));
  }
  if (hasOperationDeskPerm() || canViewTripCosts()) {
    jobs.push(apiGet({
      action: 'boat_daily_ops_board',
      horizon: STATE.boatOpsHorizon || 'day',
      month: STATE.boatOpsMonth || '2026-11',
      date: STATE.boatOpsDate || '',
      boat: STATE.boatOpsBoat || 'ALL'
    }).then((r) => { if (r && r.ok) STATE.boatOpsBoard = r; }).catch(() => {}));
  }
  if (canViewTripCosts()) {
    jobs.push(apiGet({
      action: 'diver_commissions_ledgers',
      month: STATE.diverLedgersMonth || '2026-11',
      diver: STATE.diverLedgersDiver || 'ALL'
    }).then((r) => { if (r && r.ok) STATE.diverLedgersData = r; }).catch(() => {}));
  }
  jobs.push(apiGet(buildResSheetQueryParams()).then((r) => {
    if (r && r.ok) {
      STATE.resSheetData = r;
      if (r.horizon) STATE.resHorizon = r.horizon;
      if (r.active_date !== undefined) STATE.resDate = r.active_date || '';
      if (r.active_month && r.horizon === 'month_sheet') STATE.resMonth = r.active_month;
    }
  }));
  await Promise.all(jobs);
  syncNotifBadge();
  await renderApp();
}

async function changeHorizon(h, yr = null, mo = null) {
  if (h) STATE.horizon = h;
  if (yr !== null) { STATE.yearFilter = yr; STATE.monthFilter = ''; }
  if (mo !== null) { STATE.monthFilter = mo; }
  const biRes = await apiGet({ action: 'executive_bi', horizon: STATE.horizon, year: STATE.yearFilter, month: STATE.monthFilter });
  if (biRes.ok) {
    STATE.bi = biRes;
    renderApp();
  }
}

async function changeSellerBiHorizon(h, fromDt = null, toDt = null) {
  if (h) STATE.sellerBiHorizon = h;
  if (fromDt !== null) STATE.sellerBiFrom = fromDt;
  if (toDt !== null) STATE.sellerBiTo = toDt;
  const res = await apiGet({
    action: 'seller_performance_bi',
    horizon: STATE.sellerBiHorizon,
    date_from: STATE.sellerBiFrom,
    date_to: STATE.sellerBiTo
  });
  if (res && res.ok) {
    STATE.sellerBi = res;
    renderApp();
  }
}

async function saveOwnerTargets(toggleActive = null) {
  const curCfg = (STATE.sellerBi && STATE.sellerBi.target_config) || { is_active: true, target_daily_egp: 15000, target_weekly_egp: 90000, target_monthly_egp: 350000 };
  const nextActive = toggleActive !== null ? Boolean(toggleActive) : Boolean(curCfg.is_active);
  const dEl = document.getElementById('tgtDailyInp');
  const wEl = document.getElementById('tgtWeeklyInp');
  const mEl = document.getElementById('tgtMonthlyInp');
  const res = await apiPost({
    action: 'save_seller_targets',
    seller_username: '*',
    is_active: nextActive ? 1 : 0,
    target_daily_egp: dEl ? Number(dEl.value || curCfg.target_daily_egp) : curCfg.target_daily_egp,
    target_weekly_egp: wEl ? Number(wEl.value || curCfg.target_weekly_egp) : curCfg.target_weekly_egp,
    target_monthly_egp: mEl ? Number(mEl.value || curCfg.target_monthly_egp) : curCfg.target_monthly_egp
  });
  if (res && res.ok) {
    showToast(nextActive ? '🎯 Seller Targets Activated!' : '⏸ Seller Targets Hidden from Profiles');
    await changeSellerBiHorizon(STATE.sellerBiHorizon);
    if (STATE.sellerWallet) {
      const wp = { action: 'seller_wallet', month: STATE.walletMonth };
      if (STATE.walletSeller) wp.seller = STATE.walletSeller;
      const wRes = await apiGet(wp);
      if (wRes && wRes.ok) STATE.sellerWallet = wRes;
    }
    renderApp();
  }
}

async function saveOwnerDiscountPolicy(toggleEnabled = null) {
  const curPol = (STATE.sellerBi && STATE.sellerBi.discount_policy) || { is_enabled: true, max_discount_pct: 20, max_discount_eur: 50 };
  const nextEnabled = toggleEnabled !== null ? Boolean(toggleEnabled) : Boolean(curPol.is_enabled);
  const pEl = document.getElementById('discMaxPctInp');
  const eEl = document.getElementById('discMaxEurInp');
  const res = await apiPost({
    action: 'save_seller_discount_policy',
    seller_username: '*',
    is_discount_enabled: nextEnabled ? 1 : 0,
    max_discount_pct: pEl ? Number(pEl.value || curPol.max_discount_pct) : curPol.max_discount_pct,
    max_discount_eur: eEl ? Number(eEl.value || curPol.max_discount_eur) : curPol.max_discount_eur
  });
  if (res && res.ok) {
    showToast(nextEnabled ? '🎁 Seller Special Discounts Enabled!' : '⏸ Seller Special Discounts Disabled');
    await changeSellerBiHorizon(STATE.sellerBiHorizon);
    if (STATE.sellerCatalog) {
      const cRes = await apiGet({ action: 'seller_catalog', lang: STATE.pitchLang });
      if (cRes && cRes.ok) STATE.sellerCatalog = cRes;
    }
    if (STATE.sellerWallet) {
      const wp = { action: 'seller_wallet', month: STATE.walletMonth };
      if (STATE.walletSeller) wp.seller = STATE.walletSeller;
      const wRes = await apiGet(wp);
      if (wRes && wRes.ok) STATE.sellerWallet = wRes;
    }
    renderApp();
  }
}

function exportUrl(report, format, extra = {}) {
  const qs = new URLSearchParams({
    report,
    format,
    horizon: STATE.horizon,
    year: STATE.yearFilter,
    month: extra.month || STATE.monthFilter || STATE.reportMonth || '2026-10',
    ...extra
  });
  return '/handlers/erp_export.php?' + qs.toString();
}

function buildTabsForUser() {
  const ar = STATE.lang === 'ar';
  if (isGuestCustomerUser()) {
    return [
      { id: 'guest_book_trips', ico: '🌴', short: ar ? 'احجز رحلة' : 'Book Trips', label: ar ? '🌴 احجز رحلات شرم الشيخ القادمة' : '🌴 Book Future Trips' },
      { id: 'guest_my_trips', ico: '🎫', short: ar ? 'حجوزاتي' : 'My Trips', label: ar ? '🎫 حجوزاتي ومواعيد الباص' : '🎫 My Bookings & Pickup' },
      { id: 'my_profile', ico: '👤', short: ar ? 'حسابي' : 'Profile', label: ar ? '👤 بياناتي وكلمة المرور' : '👤 My VIP Profile' }
    ];
  }
  const isSalesRepPrimary = isSalesRepUser();
  const isOnlineSellerPrimary = Boolean(STATE.user && String(STATE.user.role_code || '').toUpperCase() === 'ONLINE_SELLER');
  const inbBadgeTxt = STATE.unreadInbox > 0 ? ` (${STATE.unreadInbox})` : '';

  if (isOnlineSellerPrimary) {
    return [
      { id: 'website_crm', ico: '🌐', short: ar ? 'مبيعات الأونلاين' : 'Online Hub', label: ar ? '🌐 مبيعات الموقع ومنصات الأونلاين الموحدة' : '🌐 Website & All Online Hubs Seller' },
      { id: 'omnichannel_crm', ico: '🤖', short: ar ? 'CRM الذكي' : 'Omni CRM', label: ar ? '🤖 منظومة CRM الموحدة والذكاء الاصطناعي' : '🤖 Omnichannel CRM & AI Hub' },
      { id: 'vouchers_ops', ico: '🎫', short: ar ? 'حجوزات الأونلاين' : 'Bookings', label: ar ? '🎫 حجوزات الموقع والأونلاين والتشغيل' : '🎫 Online Bookings & Dispatch' },
      { id: 'seller_pitch', ico: '⚡', short: ar ? 'كتالوج الرحلات' : 'Catalog', label: ar ? '⚡ كتالوج الرحلات والحجز السريع' : '⚡ Trips Catalog & Fast Book' },
      { id: 'seller_wallet', ico: '💰', short: ar ? 'روابط وإحصائيات' : 'Links & KPIs', label: ar ? '💰 روابط الـ 8 لغات وإجمالي الأونلاين' : '💰 8-Lang Links & Online KPIs' },
      { id: 'company_inbox', ico: '📨', short: ar ? 'الرسائل' : 'Inbox', badge: STATE.unreadInbox, label: (ar ? '📨 رسائل الإدارة' : '📨 Company Inbox') + inbBadgeTxt },
      { id: 'my_profile', ico: '👤', short: ar ? 'الحساب' : 'Profile', label: ar ? '👤 حساب الأونلاين الموحد' : '👤 Unified Online Profile' }
    ];
  }

  if (isSalesRepPrimary) {
    return [
      { id: 'seller_pitch', ico: '⚡', short: ar ? 'بيع رحلة' : 'Pitch', label: ar ? '⚡ بيع رحلة للضيف (Pitch)' : '⚡ Seller Pitch & Fast Book' },
      { id: 'seller_wallet', ico: '💰', short: ar ? 'عمولتي و QR' : 'QR & Cash', label: ar ? '💰 عمولتي وباركود QR' : '💰 My QR & Commissions' },
      { id: 'vouchers_ops', ico: '🎫', short: ar ? 'حجوزاتي' : 'My Trips', label: ar ? '🎫 حجوزاتي وتأكيدها' : '🎫 My Trips & Confirmations' },
      { id: 'company_inbox', ico: '📨', short: ar ? 'الرسائل' : 'Inbox', badge: STATE.unreadInbox, label: (ar ? '📨 رسائل الإدارة والتهاني' : '📨 Inbox & Announcements') + inbBadgeTxt },
      { id: 'my_profile', ico: '👤', short: ar ? 'حسابي' : 'Profile', label: ar ? '👤 صورتي وأرقام الفريق' : '👤 My Photo & Settings' }
    ];
  }

  const rcUpper = String((STATE.user && STATE.user.role_code) || '').toUpperCase();
  if (['RESERVATION_AGENT', 'OPERATION_AGENT', 'RESERVATION_OPERATION'].includes(rcUpper) && !canViewTripCosts()) {
    const rTabs = [
      { id: 'vouchers_ops', ico: '🎫', short: ar ? 'شيت الحجوزات' : 'Reservations', label: ar ? '🎫 شيت الحجوزات والرحلات' : '🎫 Reservations & Trips Sheet' }
    ];
    if (hasReservationDeskPerm()) {
      rTabs.push({ id: 'new_voucher', ico: '➕', short: ar ? 'حجز جديد' : 'New Booking', label: ar ? '➕ حجز جديد / إدخال فوتشر سريع' : '➕ Fast New Reservation / Voucher' });
    }
    if (hasOperationDeskPerm()) {
      rTabs.push({ id: 'boat_divers_ops', ico: '🛥️', short: ar ? 'المراكب والغواصين' : 'Boats & Divers', label: ar ? '🛥️🤿 توزيع المراكب والغواصين والإكسترا' : '🛥️🤿 Boats, Divers & Extra Dives' });
    }
    rTabs.push(
      { id: 'company_inbox', ico: '📨', short: ar ? 'الرسائل' : 'Inbox', badge: STATE.unreadInbox, label: (ar ? '📨 صندوق الرسائل والتنبيهات' : '📨 Company Inbox') + inbBadgeTxt },
      { id: 'team_profiles', ico: '👥', short: ar ? 'الفريق' : 'Team', label: ar ? '👥 دليل أرقام الفريق' : '👥 Team Contacts Directory' },
      { id: 'my_profile', ico: '👤', short: ar ? 'ملفي' : 'Profile', label: ar ? '👤 ملفي الشخصي' : '👤 My Profile' }
    );
    return rTabs;
  }

  if (rcUpper === 'TECHNICAL_MANAGER' && !canViewTripCosts()) {
    return [
      { id: 'boat_divers_ops', ico: '🛥️', short: ar ? 'المراكب والغواصين' : 'Boats & Divers', label: ar ? '🛥️🤿 توزيع المراكب والغواصين والإكسترا' : '🛥️🤿 Boats, Divers & Extra Dives' },
      { id: 'vouchers_ops', ico: '🎫', short: ar ? 'شيت الحجوزات' : 'Reservations', label: ar ? '🎫 شيت الحجوزات ورحلات الغوص' : '🎫 Reservations, Dive Trips & Jetty' },
      { id: 'gear_assets', ico: '🤿', short: ar ? 'معدات الغوص' : 'Dive Gear', label: ar ? '🤿 جرد معدات مركز الغوص S.C#' : '🤿 Dive Center Gear Assets (S.C #)' },
      { id: 'new_voucher', ico: '➕', short: ar ? 'حجز جديد' : 'New Booking', label: ar ? '➕ حجز جديد / دورات وغوص' : '➕ Fast New Dive / Trip Booking' },
      { id: 'seller_pitch', ico: '⚡', short: ar ? 'كتالوج الغوص' : 'Catalog', label: ar ? '⚡ كتالوج دورات الغوص والرحلات' : '⚡ Diving Courses & Trips Catalog' },
      { id: 'company_inbox', ico: '📨', short: ar ? 'الرسائل' : 'Inbox', badge: STATE.unreadInbox, label: (ar ? '📨 صندوق الرسائل والتنبيهات' : '📨 Company Inbox') + inbBadgeTxt },
      { id: 'team_profiles', ico: '👥', short: ar ? 'الفريق' : 'Team', label: ar ? '👥 دليل أرقام الفريق' : '👥 Team Contacts Directory' },
      { id: 'my_profile', ico: '👤', short: ar ? 'ملفي' : 'Profile', label: ar ? '👤 ملفي الشخصي' : '👤 My Profile' }
    ];
  }

  const tabs = [];
  if (hasPerm('bi.view_executive')) {
    tabs.push({ id: 'exec_bi', ico: '📊', short: 'Owner BI', label: ar ? '📊 لوحة الملاك وأداء المناديب' : '📊 Owner BI & Seller Awards' });
  }
  tabs.push({ id: 'company_inbox', ico: '📨', short: ar ? 'الرسائل' : 'Inbox', badge: STATE.unreadInbox, label: (ar ? '📨 صندوق الرسائل وإعلانات الإدارة' : '📨 Company Inbox & Broadcasts') + inbBadgeTxt });
  if (hasPerm('crm.manage_leads_ads', 'bi.view_executive', 'gl.view_all_ledgers', 'ops.assign_boat_driver')) {
    tabs.push({ id: 'website_crm', ico: '🌐', short: ar ? 'أونلاين والموقع' : 'Online Hub', label: ar ? '🌐 مبيعات الموقع والأونلاين الموحدة (WEBSITE)' : '🌐 Website & All Online Hubs Seller' });
  }
  if (hasPerm('crm.manage_leads_ads', 'bi.view_executive', 'gl.view_all_ledgers')) {
    tabs.push({ id: 'omnichannel_crm', ico: '🤖', short: ar ? 'CRM الذكي' : 'Omni CRM', label: ar ? '🤖 منظومة CRM الموحدة والذكاء الاصطناعي' : '🤖 Omnichannel CRM & AI Hub' });
  }
  if (hasPerm('bi.view_executive', 'gl.view_all_ledgers')) {
    tabs.push({ id: 'monthly_reports', ico: '📑', short: 'Monthly', label: ar ? '📑 التقارير الشهرية الختامية (Monthly)' : '📑 Monthly Reports Pack' });
  }
  if (hasPerm('gl.view_all_ledgers')) {
    tabs.push({ id: 'accounting_gl', ico: '📚', short: 'Accounting', label: ar ? '📚 الحسابات والتسويات والمرتبات' : '📚 Accounting, Settlements & Payroll' });
  }
  if (canViewTripCosts()) {
    tabs.push({ id: 'diver_ledgers', ico: '🤿', short: ar ? 'عمولات الغواصين' : 'Diver Ledgers', label: ar ? '🤿 دفاتر عمولات الغواصين (دائمين وفري لانس)' : '🤿 Separated Diver Commission Ledgers' });
  }
  if (canViewTripCosts() || hasPerm('hr.manage_payroll', 'safe.view_balances')) {
    tabs.push({ id: 'accounts_hub', ico: '📒', short: ar ? 'كشوف الحساب' : 'Accounts', label: ar ? '📒 كشوف حسابات الموردين والمبيعات والموظفين والدفعات' : '📒 Accounts, Installments & Final Balances' });
  }
  if (canViewTripCosts()) {
    tabs.push({ id: 'suppliers_costs_hub', ico: '🏭', short: ar ? 'الموردين والتكلفة' : 'Suppliers', label: ar ? '🏭 الموردين وتكلفة الرحلات والسفاري' : '🏭 Suppliers & Trip Cost Matrix' });
  }
  if (hasPerm('bi.view_executive', 'gl.view_all_ledgers', 'hr.manage_payroll', 'safe.record_tx')) {
    tabs.push({ id: 'staff_rewards', ico: '🎁', short: ar ? 'مكافآت وبدلات' : 'Bonuses', label: ar ? '🎁 مكافآت وبدلات وسلف الموظفين' : '🎁 Staff Bonus & Allowances' });
  }
  if (hasPerm('bi.view_executive')) {
    tabs.push({ id: 'profitability', ico: '🏆', short: 'ROI', label: ar ? '🏆 الأعلى مبيعاً وربحية الرحلات والمراكب' : '🏆 Best Sellers, Trips & Boats ROI' });
    tabs.push({ id: 'exports_hub', ico: '📥', short: 'Exports', label: ar ? '📥 تصدير الشيتات والتقارير' : '📥 Export Sheets (.xlsx / .csv)' });
  }
  if (hasPerm('bi.view_partner_fleet') && !hasPerm('bi.view_executive')) {
    tabs.push({ id: 'partner_fleet', ico: '🛥️', short: 'Vessels', label: ar ? '🛥️ حصص المراكب وعمرة الازق' : '🛥️ My Partner Vessels & Drydock' });
  }
  if (hasPerm('safe.view_balances')) {
    tabs.push({ id: 'treasury_safe', ico: '💵', short: 'Safe', label: ar ? '💵 الخزينة والعهد متعددة العملات' : '💵 Multi-Currency Safe & Cashbox' });
  }
  if (hasPerm('ops.view_manifests', 'jetty.scan_boarding_collect_rest', 'sales.view_own_sales', 'crew.view_own_manifest', 'res.manage_bookings', 'ops.allocate_divers_extras')) {
    tabs.push({ id: 'vouchers_ops', ico: '🎫', short: 'Reservations', label: ar ? '🎫 الحجوزات والتشغيل والسقالة' : '🎫 Reservations, Dispatch & Jetty' });
  }
  if (hasOperationDeskPerm() || canViewTripCosts()) {
    tabs.push({ id: 'boat_divers_ops', ico: '🛥️', short: ar ? 'المراكب والغواصين' : 'Boats & Divers', label: ar ? '🛥️🤿 توزيع المراكب والغواصين والإكسترا' : '🛥️🤿 Boat Daily Ops, Divers & Extra Dives' });
  }
  if (hasPerm('sales.create_voucher')) {
    tabs.push({ id: 'seller_pitch', ico: '⚡', short: 'Pitch', label: ar ? '⚡ عرض المبيعات الذكي (Pitch)' : '⚡ Seller Pitch & Fast Book' });
  }
  if (hasReservationDeskPerm()) {
    tabs.push({ id: 'new_voucher', ico: '➕', short: 'Voucher', label: ar ? '➕ إصدار فوتشر / حجز جديد' : '➕ Issue Reservation Voucher' });
  }
  if (hasPerm('sales.view_own_sales', 'bi.view_executive', 'gl.view_all_ledgers', 'hr.manage_payroll')) {
    tabs.push({ id: 'seller_wallet', ico: '💰', short: 'Wallets', label: ar ? '💰 محافظ عمولات المناديب و QR' : '💰 Seller QR & Commissions' });
  }
  if (hasPerm('jetty.manage_gear_photo')) {
    tabs.push({ id: 'gear_assets', ico: '🤿', short: 'Gear', label: ar ? '🤿 جرد معدات الغوص S.C#' : '🤿 Dive Gear Assets (S.C #)' });
  }
  if (hasPerm('crm.manage_leads_ads', 'bi.view_executive')) {
    tabs.push({ id: 'guest_crm_vault', ico: '🎯', short: ar ? 'عملاء فعليون' : 'Real Guests', label: ar ? '🎯 حسابات وإيميلات العملاء الفعليين (Marketing)' : '🎯 Real Guests Accounts & Marketing CRM' });
  }
  if (hasPerm('bi.view_executive')) {
    tabs.push({ id: 'team_profiles', ico: '👥', short: 'Team', label: ar ? '👥 ملفات فريق العمل (34)' : '👥 Team Profiles & Directory' });
    tabs.push({ id: 'trial_pilot', ico: '🧪', short: 'Feedback', label: ar ? '🧪 إدارة النسخة التجريبية والملاحظات' : '🧪 Trial Launch & Feedback' });
  } else {
    if (hasPerm('gl.view_all_ledgers')) {
      tabs.push({ id: 'trial_pilot', ico: '🧪', short: 'Feedback', label: ar ? '🧪 ملاحظات النسخة التجريبية' : '🧪 Trial Feedback Inbox' });
    }
    tabs.push({ id: 'team_profiles', ico: '👥', short: 'Team', label: ar ? '👥 دليل أرقام وإيميلات الفريق' : '👥 Team Contacts Directory' });
  }
  tabs.push({ id: 'my_profile', ico: '👤', short: 'Profile', label: ar ? '👤 ملفي الشخصي وصورتي' : '👤 My Profile' });
  return tabs;
}

function renderPinnedInboxBanner(ar) {
  const slot = document.getElementById('pinnedInboxBannerSlot');
  if (!slot) return;
  // Never display internal company announcements on guest-facing tabs!
  if (isGuestCustomerUser() || STATE.activeTab === 'seller_pitch' || STATE.activeTab === 'company_inbox') {
    slot.innerHTML = '';
    return;
  }
  const pin = (STATE.inboxData && STATE.inboxData.pinned_banner) || (STATE.ws && STATE.ws.inbox_pinned_banner) || null;
  if (!pin || Number(pin.id) === Number(STATE.dismissedPinId)) {
    slot.innerHTML = '';
    return;
  }
  const title = ar ? (pin.title_ar || pin.title_en) : (pin.title_en || pin.title_ar);
  const body = ar ? (pin.body_ar || pin.body_en) : (pin.body_en || pin.body_ar);
  const sName = ar ? (pin.sender_name_ar || pin.sender_name_en) : (pin.sender_name_en || pin.sender_name_ar);
  const quickReacts = ['👏', '🎉', '🔥', '❤️', '👍'];
  slot.innerHTML = `
    <div class="card" style="margin-bottom:12px;padding:11px 14px;background:linear-gradient(135deg,rgba(245,158,11,0.16),rgba(0,210,255,0.11));border-color:rgba(251,191,36,0.5);">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;">
        <div style="display:flex;align-items:center;gap:10px;flex:1;min-width:220px;">
          <span style="font-size:24px;line-height:1;">${esc(pin.badge_icon || '🎉')}</span>
          <div style="min-width:0;">
            <div style="font-size:13.5px;font-weight:900;color:#fde68a;">${esc(title)}</div>
            <div style="font-size:12px;color:#e2e8f0;margin-top:2px;">${esc(String(body || '').slice(0, 140))} <span style="color:var(--muted);">— ${esc(sName)}</span></div>
          </div>
        </div>
        <div style="display:flex;align-items:center;gap:5px;flex-wrap:wrap;">
          ${quickReacts.map((em) => `<button type="button" class="react-chip ${pin.my_reaction === em ? 'active' : ''}" style="padding:4px 8px;font-size:12px;" onclick="reactToInboxMessage(${Number(pin.id)}, '${em}')">${em}</button>`).join('')}
          <button type="button" class="btn btn-amber" style="padding:5px 10px;" onclick="openCompanyInboxTab()">📨 ${ar ? 'افتح الرسائل' : 'Inbox'}</button>
          <button type="button" class="btn" style="padding:5px 8px;" onclick="STATE.dismissedPinId=${Number(pin.id)};renderPinnedInboxBanner(STATE.lang==='ar');">✕</button>
        </div>
      </div>
    </div>
  `;
}

function renderWorkbookDeskBar(ar) {
  const slot = document.getElementById('workbookDeskSlot');
  if (!slot) return;
  if (!STATE.user || isSalesRepUser() || isGuestCustomerUser()) {
    slot.innerHTML = '';
    return;
  }
  const tabs = buildTabsForUser();
  const pillars = getDepartmentPillarsForTabs(tabs, ar);
  const act = STATE.activeTab || '';
  const homeId = tabs[0] ? tabs[0].id : 'exec_bi';
  const activePillar = pillars.find((p) => p.tabs.some((t) => t.id === act) || (p.extraActiveIds || []).includes(act)) || pillars[0] || null;
  const activeTabObj = tabs.find((t) => t.id === act) || (act === 'entity_dossier' ? { ico: '📒', label: ar ? '📒 كشف الحساب والملف المالي 360°' : '📒 360° Financial Account Dossier' } : null);
  const hasHistory = Array.isArray(STATE.navHistory) && STATE.navHistory.length > 0;

  let subSheetCrumb = '';
  if (act === 'accounting_gl' && STATE.accSheetTab && STATE.accSheetTab !== 'all') {
    const accMap = {
      daily_rev: ar ? 'اجمالى الايراد' : 'Daily Revenue',
      cashbox: ar ? 'الخزينة' : 'Cashbox',
      expenses: ar ? 'أذون الصرف' : 'Expenses',
      pnl: 'ACC P&L',
      ar_ap: ar ? 'العملاء والموردين' : 'AR/AP & Banks',
      boats: ar ? 'المراكب والشركاء' : 'Boats & Partners',
      payroll: ar ? 'المرتبات' : 'Payroll',
      gl_recon: ar ? 'القيود' : 'GL Audit'
    };
    if (accMap[STATE.accSheetTab]) subSheetCrumb = ` <span style="opacity:0.55;">▸</span> <span class="pill" style="font-weight:900;">${esc(accMap[STATE.accSheetTab])}</span>`;
  } else if (act === 'vouchers_ops' && STATE.resSubView) {
    const resMap = {
      sheet: 'RESERVATION',
      operation: 'OPERTION',
      transfer: 'TRANSFIR',
      excursions: 'RESERV',
      crew: ar ? 'الطاقم' : 'Crew'
    };
    if (resMap[STATE.resSubView]) subSheetCrumb = ` <span style="opacity:0.55;">▸</span> <span class="pill" style="font-weight:900;">${esc(resMap[STATE.resSubView])}</span>`;
  }

  slot.innerHTML = `
    <div class="erp-nav-hub">
      <div class="erp-breadcrumb-bar">
        <div style="display:flex;align-items:center;gap:7px;flex-wrap:wrap;min-width:0;">
          <button type="button" class="btn ${act === homeId ? 'btn-emerald' : ''}" style="padding:4px 10px;font-size:11.5px;font-weight:900;" onclick="goHomeErpNav()">
            🏠 ${ar ? 'الرئيسية' : 'Dashboard'}
          </button>
          ${hasHistory ? `<button type="button" class="btn" style="padding:4px 10px;font-size:11.5px;font-weight:800;border-color:rgba(56,189,248,0.45);" onclick="goBackErpNav()">← ${ar ? 'رجوع' : 'Back'}</button>` : ''}
          <div style="font-size:12px;font-weight:800;display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
            ${activePillar ? `<span style="color:var(--cyan);">${esc(activePillar.ico)} ${esc(activePillar.title)}</span>` : ''}
            ${activeTabObj ? `<span style="opacity:0.55;">▸</span> <span style="font-weight:900;">${esc(activeTabObj.label)}</span>` : ''}
            ${subSheetCrumb}
          </div>
        </div>
        <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
          <button type="button" class="btn btn-primary" style="padding:4px 10px;font-size:11.5px;font-weight:900;" onclick="openQuickJumpModal('')">
            🔍 ${ar ? 'بحث وانتقال سريع (Ctrl+K)' : 'Quick Jump (Ctrl+K)'}
          </button>
          ${hasReservationDeskPerm() ? `<button type="button" class="btn btn-emerald" style="padding:6px 13px;font-size:12.5px;font-weight:900;" onclick="navigateErpTab('new_voucher')">➕ ${ar ? 'حجز جديد' : 'New Reservation'}</button>` : ''}
          <button type="button" class="btn" style="padding:4px 9px;font-size:11px;" onclick="toggleSheetPaperTheme()">
            ${STATE.sheetPaperMode ? (ar ? '🌙 ليلي' : '🌙 Dark') : (ar ? '☀️ شيت فاتح' : '☀️ Excel Light')}
          </button>
          <button type="button" class="btn" style="padding:4px 8px;font-size:11px;" onclick="STATE.compactBanner=!STATE.compactBanner;renderApp();" title="${ar ? 'إخفاء أو إظهار شريط الترحيب العلوي لتوسيع الشاشة' : 'Toggle Welcome Header'}">
            ${STATE.compactBanner ? `▾ ${ar ? 'الترحيب' : 'Header'}` : '▴'}
          </button>
        </div>
      </div>

      <div class="erp-pillar-bar">
        ${pillars.map((p) => {
          const isAct = activePillar && activePillar.id === p.id;
          return `
            <button type="button" class="erp-pillar-btn ${isAct ? 'active' : ''}" onclick="STATE.navShowAllTabs=false;navigateErpTab('${esc(p.primaryTab)}')">
              <span class="erp-pillar-ico">${esc(p.ico)}</span>
              <div style="min-width:0;flex:1;">
                <div style="font-size:12.5px;font-weight:900;color:${isAct ? (STATE.sheetPaperMode ? '#065f46' : '#6ee7b7') : 'var(--text)'};display:flex;align-items:center;justify-content:space-between;gap:5px;">
                  <span style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${esc(p.title)}</span>
                  <span style="display:inline-flex;align-items:center;gap:4px;flex-shrink:0;">
                    ${p.badge > 0 ? `<span class="pill" style="padding:1px 6px;font-size:10px;background:rgba(245,158,11,0.24);color:#fde68a;border-color:#f59e0b;">${Number(p.badge)}</span>` : ''}
                    <span style="font-size:10px;opacity:0.7;">(${p.tabs.length})</span>
                  </span>
                </div>
                <div style="font-size:10.5px;color:var(--muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;margin-top:1px;">${esc(p.sub)}</div>
              </div>
            </button>
          `;
        }).join('')}
      </div>
    </div>
  `;
}

function renderApp() {
  if (!STATE.user) {
    renderDirectory();
    return;
  }
  const ar = STATE.lang === 'ar';
  const u = STATE.user;
  const sellerMode = isSalesRepUser();
  const guestMode = isGuestCustomerUser();
  syncSheetThemeButton();
  syncNotifBadge();
  const qjTop = document.getElementById('quickJumpTopBtn');
  const qjLbl = document.getElementById('quickJumpTopLbl');
  if (qjTop) qjTop.style.display = guestMode ? 'none' : 'inline-flex';
  if (qjLbl) qjLbl.textContent = ar ? 'انتقال سريع' : 'Quick Jump';
  const roleBannerEl = document.getElementById('roleBanner');
  if (roleBannerEl && !sellerMode && !guestMode) {
    roleBannerEl.style.display = STATE.compactBanner ? 'none' : 'flex';
  } else if (roleBannerEl) {
    roleBannerEl.style.display = 'flex';
  }
  const isExecAdmin = String(u.role_code || '').toUpperCase() === 'OWNER_ADMIN';
  const admTop = document.getElementById('adminPortalTopBtn');
  if (admTop) {
    admTop.style.display = isExecAdmin ? 'inline-flex' : 'none';
    admTop.innerHTML = ar ? '⚙️ لوحة التحكم' : '⚙️ Control Portal';
  }
  const btnBanAdm = document.getElementById('btnBannerAdminPortal');
  if (btnBanAdm) {
    btnBanAdm.style.display = isExecAdmin ? 'inline-flex' : 'none';
    btnBanAdm.innerHTML = ar ? '⚙️ لوحة التحكم الشاملة (/erp-admin)' : '⚙️ Backend Control Portal (/erp-admin)';
  }
  const sysSet = STATE.systemSettings || {};
  const apkTop = document.getElementById('apkTopBtn');
  if (apkTop) {
    apkTop.style.display = sysSet.apk_banner_enabled === '0' ? 'none' : 'inline-flex';
  }
  const annSlot = document.getElementById('globalSystemAnnouncementSlot');
  if (annSlot) {
    const annTxt = ar ? (sysSet.global_announcement_ar || sysSet.global_announcement_en || '') : (sysSet.global_announcement_en || sysSet.global_announcement_ar || '');
    annSlot.innerHTML = annTxt
      ? `<div class="card" style="margin-bottom:10px;padding:10px 14px;background:rgba(14,165,233,0.14);border-color:rgba(56,189,248,0.45);font-weight:800;font-size:13px;color:#e0f2fe;">📢 ${esc(annTxt)}</div>`
      : '';
  }
  const ibTop = document.getElementById('inboxTopBtn');
  if (ibTop && guestMode) ibTop.style.display = 'none';
  const btnBanStmt = document.getElementById('btnBannerMyStatement');
  const btnBanRew = document.getElementById('btnBannerRewards');
  const btnBanInb = document.getElementById('btnBannerInbox');
  const btnBanDir = document.getElementById('btnBannerTeamDir');
  const hideFinBtns = guestMode || isResOrOpsDeskOnly();
  if (btnBanStmt) {
    btnBanStmt.style.display = hideFinBtns ? 'none' : 'inline-flex';
    btnBanStmt.innerHTML = ar ? '📒 كشف حسابي والرصيد' : '📒 My Statement &amp; Balance';
  }
  if (btnBanRew) {
    btnBanRew.style.display = hideFinBtns ? 'none' : 'inline-flex';
    btnBanRew.innerHTML = ar ? '🎁 المكافآت والبدلات' : '🎁 Bonus &amp; Allowances';
  }
  if (btnBanInb) btnBanInb.style.display = guestMode ? 'none' : 'inline-flex';
  if (btnBanDir) btnBanDir.style.display = guestMode ? 'none' : 'inline-flex';

  const dispName = ar ? (u.display_name_ar || u.display_name_en || u.username || '') : (u.display_name_en || u.username || '');
  document.getElementById('userBadge').innerHTML = `${renderAvatarHtml(u, 24)} <span>${esc(dispName)}</span>`;
  document.getElementById('welcomeAvatar').innerHTML = renderAvatarHtml(u, (sellerMode || guestMode) ? 44 : 62);
  document.getElementById('welcomeName').textContent = dispName;

  if (guestMode) {
    const gp = (STATE.guestPortal && STATE.guestPortal.guest_account) || {};
    const waNum = (STATE.guestPortal && STATE.guestPortal.whatsapp_phone) || '201001106266';
    const conc = ar ? (gp.concierge_name_ar || 'مستشار رحلات سي كوليدج') : (gp.concierge_name_en || 'Sea College VIP Concierge');
    document.getElementById('welcomeScope').textContent = ar
      ? `🌟 عميل سي كوليدج المعتمد • مستشارك: ${conc}`
      : `🌟 Verified Sea College Club Member • Personal Concierge: ${conc}`;
    document.getElementById('welcomeContacts').innerHTML = `
      <button type="button" class="btn btn-primary" style="padding:6px 12px;font-size:12px;" onclick="navigateErpTab('guest_book_trips')">🌴 ${ar ? 'احجز رحلة جديدة' : 'Book Future Trip'}</button>
      <a class="btn btn-emerald" style="padding:6px 12px;font-size:12px;" href="https://wa.me/${esc(waNum)}" target="_blank" rel="noopener">💬 ${ar ? 'تواصل مع المستشار واتساب' : 'WhatsApp Concierge'}</a>
    `;
    document.getElementById('permPills').innerHTML = `<span class="pill" style="border-color:rgba(16,185,129,0.5);color:#34d399;">✅ Verified Club Member</span>`;
  } else if (sellerMode) {
    const slug = u.referral_code || String(u.username || 'fady').replace(/\.sales$/i, '');
    const myBrochureUrl = 'https://seacollegediveclub.com/s/' + encodeURIComponent(slug);
    document.getElementById('welcomeScope').textContent = ar
      ? `مندوب مبيعات معتمد • فرع ${u.branch_scope || 'CYRENE'}`
      : `Official Concierge Seller • ${u.branch_scope || 'CYRENE'}`;
    document.getElementById('welcomeContacts').innerHTML = `
      <a class="btn btn-emerald" style="padding:6px 11px;font-size:12px;" href="https://wa.me/?text=${encodeURIComponent('🌴 Explore all Sharm El Sheikh Diving, Boat, Safari & Cairo Trips with me: ' + myBrochureUrl)}" target="_blank" rel="noopener">💬 ${ar ? 'ابعت الكتالوج واتساب' : 'WhatsApp My Trips'}</a>
      <button type="button" class="btn btn-primary" style="padding:6px 11px;font-size:12px;" onclick="navigateErpTab('seller_wallet')">📱 ${ar ? 'باركودي وفلوسي' : 'My QR & Cash'}</button>
      <button type="button" class="btn btn-emerald" style="padding:6px 11px;font-size:12px;" onclick="openMyOwnStatement()">📒 ${ar ? 'كشف حسابي والرصيد' : 'My Statement'}</button>
      <button type="button" class="btn btn-amber" style="padding:6px 11px;font-size:12px;" onclick="openStaffRewardsTab()">🎁 ${ar ? 'مكافآتي وبدلاتي' : 'Bonuses & Allowances'}</button>
      <button type="button" class="btn" style="padding:6px 11px;font-size:12px;" onclick="openCompanyInboxTab()">📨 ${ar ? 'الرسائل' : 'Inbox'}${STATE.unreadInbox > 0 ? ` (${STATE.unreadInbox})` : ''}</button>
    `;
    document.getElementById('permPills').innerHTML = STATE.perms.slice(0, 5).map((p) => `<span class="pill">${esc(p)}</span>`).join('');
  } else {
    const titleTxt = ar
      ? (u.job_title_ar || u.role_name_ar || u.job_title_en || u.role_code || '')
      : (u.job_title_en || u.role_name_en || u.role_code || '');
    document.getElementById('welcomeScope').textContent =
      `${titleTxt} • Role: ${u.role_code || 'STAFF'} • Branch: ${u.branch_scope || 'ALL'} • Vessels: ${u.vessel_scope || 'ALL'}`;

    const cChips = [];
    if (u.phone) {
      cChips.push(`<a class="contact-chip" href="tel:${esc(String(u.phone).replace(/\s+/g, ''))}">📞 ${esc(u.phone)}</a>`);
      const wd = waDigits(u.phone);
      if (wd.length >= 8) {
        cChips.push(`<a class="contact-chip" href="https://wa.me/${esc(wd)}" target="_blank" rel="noopener">💬 WhatsApp</a>`);
      }
    }
    if (u.email) {
      cChips.push(`<a class="contact-chip" href="mailto:${esc(u.email)}">✉️ ${esc(u.email)}</a>`);
    }
    if (u.referral_code) {
      const myBrochureUrl = 'https://seacollegediveclub.com/s/' + encodeURIComponent(u.referral_code);
      cChips.push(`<a class="contact-chip" href="${esc(myBrochureUrl)}" target="_blank" rel="noopener" style="border-color:rgba(16,185,129,0.5);color:#34d399;">📲 Share All-Trips Link: ${esc(myBrochureUrl)}</a>`);
    }
    document.getElementById('welcomeContacts').innerHTML = cChips.join('');
    document.getElementById('permPills').innerHTML = STATE.perms.slice(0, 5).map((p) => `<span class="pill">${esc(p)}</span>`).join('')
      + (STATE.perms.length > 5 ? `<span class="pill">+${STATE.perms.length - 5} more</span>` : '');
  }

  const tabs = buildTabsForUser();
  const allowSecondaryStaffViews = !guestMode && (STATE.activeTab === 'staff_rewards' || STATE.activeTab === 'entity_dossier');
  if (!STATE.activeTab || (!tabs.some((t) => t.id === STATE.activeTab) && !allowSecondaryStaffViews)) {
    STATE.activeTab = tabs[0] ? tabs[0].id : '';
  }
  if (document.body && document.body.classList) {
    document.body.classList.toggle('res-focus-sheet', Boolean(STATE.resFocusSheet && STATE.activeTab === 'vouchers_ops'));
  }
  renderPinnedInboxBanner(ar);
  renderWorkbookDeskBar(ar);

  const navEl = document.getElementById('navTabs');
  const useTwoLevelNav = !sellerMode && !guestMode && tabs.length > 6;
  if (useTwoLevelNav) {
    const pillars = getDepartmentPillarsForTabs(tabs, ar);
    const activePillar = pillars.find((p) => p.tabs.some((t) => t.id === STATE.activeTab) || (p.extraActiveIds || []).includes(STATE.activeTab)) || pillars[0];
    const visibleTabs = STATE.navShowAllTabs ? tabs : ((activePillar && activePillar.tabs) || tabs);
    navEl.className = 'tabs subtabs-focused';
    navEl.innerHTML = (activePillar && !STATE.navShowAllTabs
      ? `<span style="font-size:11.5px;font-weight:900;color:var(--cyan);padding:0 6px;white-space:nowrap;">${esc(activePillar.ico)} ${esc(activePillar.title)}:</span>`
      : '')
      + visibleTabs.map((t) => `
        <button type="button" class="tab-btn ${STATE.activeTab === t.id ? 'active' : ''}" onclick="navigateErpTab('${t.id}')">${esc(t.label)}</button>
      `).join('')
      + `<button type="button" class="tab-btn" style="margin-inline-start:auto;border-style:dashed;opacity:0.92;" onclick="STATE.navShowAllTabs=!STATE.navShowAllTabs;renderApp();">
          ${STATE.navShowAllTabs ? `▴ ${ar ? 'عرض قسمي فقط' : 'Focus Pillar'}` : `🗂️ ${ar ? `كل الأقسام (${tabs.length})` : `All Tabs (${tabs.length})`}`}
        </button>`;
  } else {
    navEl.className = 'tabs';
    navEl.innerHTML = tabs.map((t) => `
      <button type="button" class="tab-btn ${STATE.activeTab === t.id ? 'active' : ''}" onclick="navigateErpTab('${t.id}')">${esc(t.label)}</button>
    `).join('');
  }

  const dock = document.getElementById('mobileBottomNav');
  if (dock) {
    dock.className = 'bottom-dock ready';
    const hasMore = !sellerMode && !guestMode && tabs.length > 5;
    let dockTabs = tabs.slice(0, 5);
    if (hasMore) {
      const preferredIds = ['exec_bi', 'vouchers_ops', 'accounting_gl', 'treasury_safe', 'new_voucher', 'accounts_hub'];
      const picked = [];
      preferredIds.forEach((pid) => {
        const found = tabs.find((x) => x.id === pid);
        if (found && picked.length < 4 && !picked.some((p) => p.id === found.id)) picked.push(found);
      });
      tabs.forEach((t) => {
        if (picked.length < 4 && !picked.some((p) => p.id === t.id)) picked.push(t);
      });
      dockTabs = picked;
    }
    const isActiveInMore = hasMore && !dockTabs.some((t) => t.id === STATE.activeTab);
    dock.innerHTML = dockTabs.map((t) => `
      <button type="button" class="dock-btn ${STATE.activeTab === t.id ? 'active' : ''}" onclick="navigateErpTab('${t.id}')">
        <span class="ico">${esc(t.ico || '•')}${Number(t.badge || 0) > 0 ? `<span class="notif-badge" style="position:absolute;top:2px;right:14%;font-size:9.5px;padding:0 5px;">${Number(t.badge)}</span>` : ''}</span>
        <span>${esc(t.short || t.label.slice(0, 9))}</span>
      </button>
    `).join('') + (hasMore ? `
      <button type="button" class="dock-btn ${isActiveInMore ? 'active' : ''}" onclick="openMobileMoreDrawer()">
        <span class="ico">☰</span>
        <span>${ar ? 'القائمة' : 'Menu'}</span>
      </button>
    ` : '');
  }

  const box = document.getElementById('tabContent');
  if (STATE.activeTab === 'accounts_hub') {
    if (STATE.accountsDir) {
      box.innerHTML = renderAccountsHubTab(ar);
      return;
    }
    box.innerHTML = `<div class="card">⏳ ${ar ? 'جاري تحميل كشوف الحسابات والأرصدة والدفعات لجميع الموردين والمبيعات والموظفين والعملاء...' : 'Loading 360° Counterparty & Staff Accounts, Installments & Final Balances...'}</div>`;
    return apiGet({ action: 'accounts_directory', filter_type: STATE.accountsFilterType || 'ALL', q: STATE.accountsSearch || '' }).then((res) => {
      if (res && res.ok) STATE.accountsDir = res;
      box.innerHTML = renderAccountsHubTab(STATE.lang === 'ar');
    });
  } else if (STATE.activeTab === 'entity_dossier') {
    if (STATE.activeDossier && STATE.activeDossier.dossier) {
      box.innerHTML = renderEntityDossierTab(ar);
      return;
    }
    box.innerHTML = `<div class="card">⏳ ${ar ? 'جاري فتح كشف الحساب الشامل والدفعات والرصيد النهائي...' : 'Opening Full Financial Statement, Installments & Final Balance...'}</div>`;
    const qp = { action: 'entity_financial_dossier' };
    if (STATE.dossierTargetType) qp.entity_type = STATE.dossierTargetType;
    if (STATE.dossierTargetCode) qp.entity_code = STATE.dossierTargetCode;
    return apiGet(qp).then((res) => {
      if (res && res.ok) {
        STATE.activeDossier = res;
        box.innerHTML = renderEntityDossierTab(STATE.lang === 'ar');
      } else {
        const backT = STATE.prevTabBeforeDossier || 'accounting_gl';
        box.innerHTML = `<div class="card" style="color:#fda4af;display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;"><span>⚠️ ${esc((res && res.error) || 'Unable to load financial dossier')}</span><button type="button" class="btn" onclick="STATE.activeTab='${esc(backT)}';renderApp();">← ${STATE.lang === 'ar' ? 'رجوع' : 'Back'}</button></div>`;
      }
    });
  } else if (STATE.activeTab === 'suppliers_costs_hub') {
    if (STATE.suppliersHub) {
      box.innerHTML = renderSuppliersCostsHubTab(ar);
      return;
    }
    box.innerHTML = `<div class="card">⏳ ${ar ? 'جاري تحميل الموردين ومصفوفة تكاليف الرحلات والسفاري...' : 'Loading Suppliers & Trip/Safari Cost Matrix...'}</div>`;
    return apiGet({ action: 'suppliers_hub', category: STATE.suppliersCat || 'ALL', supplier: STATE.suppliersFilterSup || 'ALL', q: STATE.suppliersSearch || '' }).then((res) => {
      if (res && res.ok) STATE.suppliersHub = res;
      box.innerHTML = renderSuppliersCostsHubTab(STATE.lang === 'ar');
    });
  } else if (STATE.activeTab === 'staff_rewards') {
    if (STATE.staffRewards) {
      box.innerHTML = renderStaffRewardsTab(ar);
      return;
    }
    box.innerHTML = `<div class="card">⏳ ${ar ? 'جاري تحميل المكافآت والبدلات وسلف الموظفين...' : 'Loading Staff Bonuses, Allowances & Advances...'}</div>`;
    return apiGet({ action: 'staff_bonuses_allowances', type: STATE.staffRewardsType || 'ALL', month: STATE.staffRewardsMonth || 'ALL' }).then((res) => {
      if (res && res.ok) STATE.staffRewards = res;
      box.innerHTML = renderStaffRewardsTab(STATE.lang === 'ar');
    });
  } else if (STATE.activeTab === 'guest_book_trips') {
    if (STATE.guestCatalog) {
      box.innerHTML = renderGuestBookTripsTab(ar);
      return;
    }
    box.innerHTML = `<div class="card">⏳ ${ar ? 'جاري تحميل رحلات شرم الشيخ...' : 'Loading Sharm El Sheikh Trips...'}</div>`;
    return apiGet({ action: 'guest_catalog', lang: STATE.guestLang || 'en' }).then((res) => {
      if (res && res.ok) STATE.guestCatalog = res;
      box.innerHTML = renderGuestBookTripsTab(STATE.lang === 'ar');
    });
  } else if (STATE.activeTab === 'guest_my_trips') {
    if (STATE.guestPortal) {
      box.innerHTML = renderGuestMyTripsTab(ar);
      return;
    }
    box.innerHTML = `<div class="card">⏳ ${ar ? 'جاري تحميل حجوزاتك...' : 'Loading Your Bookings...'}</div>`;
    return apiGet({ action: 'guest_portal_data' }).then((res) => {
      if (res && res.ok) STATE.guestPortal = res;
      box.innerHTML = renderGuestMyTripsTab(STATE.lang === 'ar');
    });
  } else if (STATE.activeTab === 'guest_crm_vault') {
    if (STATE.guestCrm) {
      box.innerHTML = renderGuestCrmVaultTab(ar);
      return;
    }
    box.innerHTML = `<div class="card">⏳ ${ar ? 'جاري تحميل سجل العملاء الفعليين للتسويق...' : 'Loading Verified Real-Customers CRM Vault...'}</div>`;
    return apiGet({ action: 'marketing_guest_accounts', filter: STATE.guestCrmFilter || 'all' }).then((res) => {
      if (res && res.ok) STATE.guestCrm = res;
      box.innerHTML = renderGuestCrmVaultTab(STATE.lang === 'ar');
    });
  } else if (STATE.activeTab === 'company_inbox') {
    if (STATE.inboxData) {
      box.innerHTML = renderCompanyInboxTab(ar);
      return;
    }
    box.innerHTML = `<div class="card">⏳ ${ar ? 'جاري فتح صندوق الرسائل والتهاني...' : 'Loading Company Inbox & Recognition Feed...'}</div>`;
    return apiGet({ action: 'inbox_messages', filter: STATE.inboxFilter || 'all' }).then((res) => {
      if (res && res.ok) {
        STATE.inboxData = res;
        STATE.unreadInbox = Number(res.unread_count || 0);
        syncNotifBadge();
      }
      box.innerHTML = renderCompanyInboxTab(STATE.lang === 'ar');
    });
  } else if (STATE.activeTab === 'seller_pitch') {
    if (STATE.sellerCatalog) {
      box.innerHTML = renderSellerPitchTab(ar);
      return;
    }
    box.innerHTML = `<div class="card">⏳ ${ar ? 'جاري تحميل كتالوج العروض والفيديوهات...' : 'Loading Smart Seller Pitch Catalog...'}</div>`;
    return apiGet({ action: 'seller_catalog', lang: STATE.pitchLang }).then((res) => {
      if (res && res.ok) STATE.sellerCatalog = res;
      box.innerHTML = renderSellerPitchTab(STATE.lang === 'ar');
    });
  } else if (STATE.activeTab === 'seller_wallet') {
    if (STATE.sellerWallet) {
      box.innerHTML = renderSellerWalletTab(ar);
      return;
    }
    box.innerHTML = `<div class="card">⏳ ${ar ? 'جاري تحميل باركود QR ومحفظة العمولات...' : 'Loading Seller QR & Commission Wallet...'}</div>`;
    const wp = { action: 'seller_wallet', month: STATE.walletMonth };
    if (STATE.walletSeller) wp.seller = STATE.walletSeller;
    return apiGet(wp).then((res) => {
      if (res && res.ok) STATE.sellerWallet = res;
      box.innerHTML = renderSellerWalletTab(STATE.lang === 'ar');
    });
  } else if (STATE.activeTab === 'monthly_reports') {
    if (STATE.monthlyPack) {
      box.innerHTML = renderMonthlyReportsPack(ar);
      return;
    }
    box.innerHTML = `<div class="card">⏳ ${ar ? 'جاري تحميل حزمة التقارير الشهرية الختامية...' : 'Loading Monthly Management Closing Pack...'}</div>`;
    return apiGet({ action: 'monthly_report_pack', month: STATE.reportMonth }).then((res) => {
      if (res && res.ok) STATE.monthlyPack = res;
      box.innerHTML = renderMonthlyReportsPack(STATE.lang === 'ar');
    });
  } else if (STATE.activeTab === 'exec_bi' && STATE.bi) {
    box.innerHTML = renderExecBi(ar);
    drawTrendChart();
    if (!STATE.sellerBi) {
      apiGet({ action: 'seller_performance_bi', horizon: STATE.sellerBiHorizon, date_from: STATE.sellerBiFrom, date_to: STATE.sellerBiTo }).then((r) => {
        if (r && r.ok) { STATE.sellerBi = r; if (STATE.activeTab === 'exec_bi') { box.innerHTML = renderExecBi(STATE.lang === 'ar'); drawTrendChart(); } }
      });
    }
  } else if (STATE.activeTab === 'team_profiles') {
    box.innerHTML = renderTeamProfilesTab(ar);
  } else if (STATE.activeTab === 'my_profile') {
    box.innerHTML = renderMyProfileTab(ar) + (sellerMode ? `<div style="margin-top:12px;display:flex;gap:8px;flex-wrap:wrap;"><button type="button" class="btn btn-primary" onclick="STATE.activeTab='team_profiles';renderApp();">👥 ${ar ? 'دليل أرقام الفريق والإدارة' : 'Open Team Phone Directory'}</button><button type="button" class="btn" onclick="openFeedbackModal()">🧪 ${ar ? 'إرسال ملاحظة للإدارة' : 'Send Note / Idea'}</button></div>` : '');
  } else if (STATE.activeTab === 'trial_pilot') {
    box.innerHTML = renderTrialPilotTab(ar);
  } else if (STATE.activeTab === 'exports_hub') {
    box.innerHTML = renderExportsHub(ar);
  } else if (STATE.activeTab === 'profitability' && STATE.bi) {
    box.innerHTML = renderProfitabilityTab(ar);
  } else if (STATE.activeTab === 'partner_fleet') {
    box.innerHTML = renderPartnerFleet(ar);
  } else if (STATE.activeTab === 'accounting_gl') {
    box.innerHTML = renderAccountingGl(ar);
  } else if (STATE.activeTab === 'treasury_safe') {
    box.innerHTML = renderTreasurySafe(ar);
  } else if (STATE.activeTab === 'vouchers_ops') {
    box.innerHTML = renderVouchersOps(ar);
  } else if (STATE.activeTab === 'new_voucher') {
    box.innerHTML = renderNewVoucherForm(ar);
  } else if (STATE.activeTab === 'boat_divers_ops') {
    box.innerHTML = renderBoatDiversOpsTab(ar);
  } else if (STATE.activeTab === 'diver_ledgers') {
    box.innerHTML = renderDiverCommissionsLedgersTab(ar);
  } else if (STATE.activeTab === 'gear_assets') {
    box.innerHTML = renderGearAssets(ar);
  } else if (STATE.activeTab === 'website_crm') {
    if (STATE.onlineSalesHub) {
      box.innerHTML = renderWebsiteCrm(ar);
      return;
    }
    box.innerHTML = renderWebsiteCrm(ar);
    return apiGet({ action: 'online_sales_hub', month: STATE.onlineHubMonth || 'ALL', hub: STATE.onlineHubFilter || 'ALL' }).then((res) => {
      if (res && res.ok) {
        STATE.onlineSalesHub = res;
        if (STATE.activeTab === 'website_crm') {
          box.innerHTML = renderWebsiteCrm(STATE.lang === 'ar');
        }
      }
    });
  } else if (STATE.activeTab === 'omnichannel_crm') {
    box.innerHTML = renderOmnichannelCrmHub(ar);
  }
}

/* ================= COMPANY-WIDE INBOX, CONGRATULATIONS & BROADCAST STUDIO ================= */
function applyInboxPreset(presetKey) {
  const d = STATE.inboxDraft;
  if (presetKey === 'CONGRATS_SELLER') {
    d.msg_type = 'CONGRATULATIONS';
    d.priority = 'CELEBRATION';
    d.audience_type = 'ROLE';
    d.audience_target = 'SALES_REP';
    d.badge_icon = '🏆';
    d.title_en = '🏆 Congratulations to Our Star Seller — Outstanding Performance!';
    d.title_ar = '🏆 ألف مبروك لنجم المبيعات — أداء مشرّف ومجهود رائع!';
    d.body_en = 'Proud of your energy, honesty with guests, and strong bookings! Keep shining — your bonus & Best-Seller medal are active in your wallet.';
    d.body_ar = 'فخورين جداً بمجهودك وأمانتك مع الضيوف وأرقام مبيعاتك القوية! استمر بنفس الحماس — وسام التفوق وعمولتك جاهزين في حسابك.';
    d.action_tab = 'seller_wallet';
    d.is_pinned = true;
  } else if (presetKey === 'ANNOUNCE_ALL') {
    d.msg_type = 'ANNOUNCEMENT';
    d.priority = 'IMPORTANT';
    d.audience_type = 'ALL';
    d.audience_target = '';
    d.spotlight_username = '';
    d.badge_icon = '📢';
    d.title_en = '📢 Important Update from Sea College Management';
    d.title_ar = '📢 إعلان هام من إدارة سي كوليدج لكل الفريق';
    d.body_en = 'Please review today’s schedule and pickup windows carefully so every guest enjoys a smooth 5-star Red Sea experience.';
    d.body_ar = 'يرجى مراجعة مواعيد التحرك والتشغيل اليوم بدقة عشان نضمن لكل ضيف رحلة ممتازة وتجربة 5 نجوم.';
    d.action_tab = '';
    d.is_pinned = true;
  } else if (presetKey === 'TARGET_BONUS') {
    d.msg_type = 'TARGET_ALERT';
    d.priority = 'IMPORTANT';
    d.audience_type = 'ROLE';
    d.audience_target = 'SALES_REP';
    d.spotlight_username = '';
    d.badge_icon = '🎯';
    d.title_en = '🎯 Special Sales Target & Extra Bonus Challenge!';
    d.title_ar = '🎯 تحدي المبيعات ومكافأة إضافية لأبطال الحجز!';
    d.body_en = 'Special reward unlocked this week for top Safari, White Island & Diving bookings! Check your live rank and progress bar in your account.';
    d.body_ar = 'مكافأة خاصة هذا الأسبوع لأعلى مبيعات في رحلات السفاري، وايت أيلاند والغطس! تابع ترتيبك والتارجت في حسابك الآن.';
    d.action_tab = 'seller_wallet';
    d.is_pinned = true;
  } else if (presetKey === 'URGENT_OPS') {
    d.msg_type = 'POLICY_UPDATE';
    d.priority = 'URGENT';
    d.audience_type = 'ALL';
    d.audience_target = '';
    d.spotlight_username = '';
    d.badge_icon = '🚨';
    d.title_en = '🚨 Urgent Operations & Jetty Schedule Notice';
    d.title_ar = '🚨 تنبيه عاجل بخصوص مواعيد السقالة والتحرك';
    d.body_en = 'Please check updated boat and transfer assignments immediately with Operations.';
    d.body_ar = 'يرجى مراجعة تحديث توزيع المراكب والباصات فوراً مع قسم التشغيل.';
    d.action_tab = 'vouchers_ops';
    d.is_pinned = false;
  }
  renderApp();
}

function openQuickCongratsToSeller(username, nameEn, nameAr) {
  STATE.inboxDraft = {
    msg_type: 'CONGRATULATIONS',
    priority: 'CELEBRATION',
    audience_type: 'ROLE',
    audience_target: 'SALES_REP',
    spotlight_username: username,
    badge_icon: '🏆',
    title_en: `🎉 Congratulations ${nameEn} — Star Seller Recognition!`,
    title_ar: `🎉 ألف مبروك يا ${nameAr || nameEn} — تكريم خاص من الإدارة!`,
    body_en: `Big applause from Management to ${nameEn} for outstanding guest bookings and teamwork! Keep leading by example!`,
    body_ar: `تحية كبيرة وشكر خاص من الإدارة للزميل ${nameAr || nameEn} على الأداء المميز والمبيعات القوية! استمر يا بطل!`,
    action_tab: 'seller_wallet',
    is_pinned: true
  };
  openCompanyInboxTab();
}

async function changeInboxFilter(flt) {
  STATE.inboxFilter = flt;
  const res = await apiGet({ action: 'inbox_messages', filter: flt });
  if (res && res.ok) {
    STATE.inboxData = res;
    STATE.unreadInbox = Number(res.unread_count || 0);
    syncNotifBadge();
  }
  renderApp();
}

async function submitCompanyInboxMessage(e) {
  e.preventDefault();
  const audSel = document.getElementById('inbAudQuick').value;
  let audType = 'ALL';
  let audTarget = '';
  if (audSel === 'ALL_SELLERS') {
    audType = 'ROLE';
    audTarget = 'SALES_REP';
  } else if (audSel.startsWith('ROLE:')) {
    audType = 'ROLE';
    audTarget = audSel.slice(5);
  } else if (audSel.startsWith('BRANCH:')) {
    audType = 'BRANCH';
    audTarget = audSel.slice(7);
  } else if (audSel === 'DIRECT_USER') {
    audType = 'DIRECT';
    audTarget = document.getElementById('inbDirectUser').value;
  }
  const msgType = document.getElementById('inbMsgType').value;
  const spotUser = document.getElementById('inbSpotlightUser') ? document.getElementById('inbSpotlightUser').value : '';
  const titleTxt = document.getElementById('inbTitleEn').value.trim();
  const titleAr = document.getElementById('inbTitleAr').value.trim() || titleTxt;
  const bodyTxt = document.getElementById('inbBodyEn').value.trim();
  const bodyAr = document.getElementById('inbBodyAr').value.trim() || bodyTxt;
  const isPin = document.getElementById('inbPinChk').checked ? 1 : 0;

  const res = await apiPost({
    action: 'send_inbox_message',
    msg_type: msgType,
    priority: msgType === 'CONGRATULATIONS' ? 'CELEBRATION' : 'IMPORTANT',
    audience_type: audType,
    audience_target: audTarget,
    spotlight_username: spotUser,
    title_en: titleTxt || titleAr,
    title_ar: titleAr,
    body_en: bodyTxt || bodyAr,
    body_ar: bodyAr,
    is_pinned: isPin
  });
  if (!res || !res.ok) {
    alert((res && res.error) || 'Could not send message');
    return;
  }
  showToast(STATE.lang === 'ar' ? '🚀 تم إرسال الرسالة لصندوق الفريق فوراً!' : '🚀 Sent to Staff Inbox!');
  STATE.inboxDraft.title_en = '';
  STATE.inboxDraft.title_ar = '';
  STATE.inboxDraft.body_en = '';
  STATE.inboxDraft.body_ar = '';
  await openCompanyInboxTab();
}

async function reactToInboxMessage(messageId, emoji) {
  const res = await apiPost({ action: 'react_inbox_message', message_id: messageId, emoji });
  if (res && res.ok) {
    const fresh = await apiGet({ action: 'inbox_messages', filter: STATE.inboxFilter || 'all' });
    if (fresh && fresh.ok) {
      STATE.inboxData = fresh;
      STATE.unreadInbox = Number(fresh.unread_count || 0);
      syncNotifBadge();
    }
    renderApp();
  }
}

async function markSingleInboxRead(messageId) {
  const res = await apiPost({ action: 'mark_inbox_read', message_id: messageId });
  if (res && res.ok) {
    STATE.unreadInbox = Number(res.unread_count || 0);
    if (STATE.inboxData && Array.isArray(STATE.inboxData.messages)) {
      STATE.inboxData.messages = STATE.inboxData.messages.map((m) => (Number(m.id) === Number(messageId) ? { ...m, is_read: true } : m));
    }
    syncNotifBadge();
    renderApp();
  }
}

async function markAllInboxRead() {
  const res = await apiPost({ action: 'mark_inbox_read', mark_all: 1 });
  if (res && res.ok) {
    STATE.unreadInbox = 0;
    if (STATE.inboxData && Array.isArray(STATE.inboxData.messages)) {
      STATE.inboxData.messages = STATE.inboxData.messages.map((m) => ({ ...m, is_read: true }));
    }
    syncNotifBadge();
    showToast(STATE.lang === 'ar' ? '✓ تم تعليم كل الرسائل كمقروءة' : '✓ All messages marked read');
    renderApp();
  }
}

async function togglePinInboxMsg(messageId) {
  const res = await apiPost({ action: 'toggle_pin_inbox_message', message_id: messageId });
  if (res && res.ok) {
    showToast(res.is_pinned ? '📌 Message pinned to top' : 'Unpinned message');
    await openCompanyInboxTab();
  }
}

async function deleteInboxMsg(messageId) {
  if (!confirm('Delete this message from Company Inbox?')) return;
  const res = await apiPost({ action: 'delete_inbox_message', message_id: messageId });
  if (res && res.ok) {
    showToast('🗑️ Message deleted');
    await openCompanyInboxTab();
  }
}

function renderCompanyInboxTab(ar) {
  const data = STATE.inboxData || { can_send: hasPerm('bi.view_executive'), messages: [], allowed_reactions: ['👏', '🎉', '🔥', '❤️', '🏆', '🫡', '👍'], recipients_directory: { users: [], roles: [], branches: [] } };
  const canSend = Boolean(data.can_send);
  const canPinDel = Boolean(data.can_pin_delete);
  const msgs = data.messages || [];
  const reacts = data.allowed_reactions || ['👏', '🎉', '🔥', '❤️', '🏆', '🫡', '👍'];
  const dirUsers = (data.recipients_directory && data.recipients_directory.users) || [];
  const d = STATE.inboxDraft || {};

  const curAudQuick = d.audience_type === 'DIRECT'
    ? 'DIRECT_USER'
    : (d.audience_type === 'ROLE' && d.audience_target === 'SALES_REP'
        ? 'ALL_SELLERS'
        : (d.audience_type === 'ROLE' ? 'ROLE:' + d.audience_target : (d.audience_type === 'BRANCH' ? 'BRANCH:' + d.audience_target : 'ALL')));

  const filters = [
    ['all', ar ? '📬 كل الرسائل' : '📬 All Messages'],
    ['unread', ar ? `🔴 غير مقروء (${STATE.unreadInbox || 0})` : `🔴 Unread (${STATE.unreadInbox || 0})`],
    ['congratulations', ar ? '🎉 التهاني والجوائز' : '🎉 Congratulations'],
    ['target_alerts', ar ? '🎯 التارجت والمكافآت' : '🎯 Targets & Bonuses'],
    ['direct', ar ? '💌 رسائل خاصة لي' : '💌 Direct to Me']
  ];

  const audBadgeLabel = (m) => {
    if (m.audience_type === 'ALL') return ar ? '🌍 لكل الشركة (34)' : '🌍 Everyone (All Staff)';
    if (m.audience_type === 'DIRECT') return ar ? `💌 رسالة خاصة (@${m.audience_target})` : `💌 Private Direct (@${m.audience_target})`;
    if (m.audience_type === 'ROLE' && m.audience_target === 'SALES_REP') return ar ? '💼 كل المناديب (18)' : '💼 All 18 Sellers';
    if (m.audience_type === 'ROLE') return `🏢 ${m.audience_target}`;
    if (m.audience_type === 'BRANCH') return `🏨 ${m.audience_target}`;
    return m.audience_type;
  };

  return `
    ${canSend ? `
      <div class="card" style="margin-bottom:14px;background:linear-gradient(135deg,rgba(245,158,11,0.14),rgba(0,210,255,0.1));border-color:rgba(251,191,36,0.42);">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:10px;">
          <div>
            <h3 style="font-size:16px;color:#fde68a;">👑 ${ar ? 'إرسال تهنئة، مكافأة أو إعلان رسمي من الملاك والإدارة' : 'Owner & Admin Broadcast, Congratulations & Direct Message Studio'}</h3>
            <p style="font-size:11.5px;color:var(--muted);">${ar ? 'اختر قالباً جاهزاً بلمسة واحدة أو اكتب رسالتك لكل الشركة أو للمناديب أو لموظف محدد' : 'Pick a 1-tap preset below or send an announcement / personal recognition to Everyone, All Sellers, a Branch, or 1 Person.'}</p>
          </div>
          <div style="display:flex;gap:6px;flex-wrap:wrap;">
            <button type="button" class="btn btn-amber" onclick="applyInboxPreset('CONGRATS_SELLER')">🎉 ${ar ? 'قالب تهنئة نجم' : 'Congrats Preset'}</button>
            <button type="button" class="btn btn-primary" onclick="applyInboxPreset('ANNOUNCE_ALL')">📢 ${ar ? 'قالب إعلان عام' : 'Announcement'}</button>
            <button type="button" class="btn btn-emerald" onclick="applyInboxPreset('TARGET_BONUS')">🎯 ${ar ? 'قالب مكافأة وتارجت' : 'Bonus Alert'}</button>
            <button type="button" class="btn" onclick="applyInboxPreset('URGENT_OPS')">🚨 ${ar ? 'تنبيه عاجل' : 'Urgent Notice'}</button>
          </div>
        </div>

        <form onsubmit="submitCompanyInboxMessage(event)" class="grid grid-2" style="gap:10px;">
          <div>
            <label style="font-weight:700;color:var(--text);">🎯 ${ar ? 'لمن ترسل الرسالة؟' : 'Send To Audience'}</label>
            <select id="inbAudQuick" onchange="document.getElementById('inbDirectWrap').style.display=this.value==='DIRECT_USER'?'block':'none';">
              <option value="ALL" ${curAudQuick === 'ALL' ? 'selected' : ''}>🌍 ${ar ? 'كل الموظفين والشركاء (34 حساب)' : 'Everyone — All 34 Staff & Partners'}</option>
              <option value="ALL_SELLERS" ${curAudQuick === 'ALL_SELLERS' ? 'selected' : ''}>💼 ${ar ? 'كل مناديب المبيعات فقط (18 مندوب)' : 'All 18 Sales Representatives Only'}</option>
              <option value="DIRECT_USER" ${curAudQuick === 'DIRECT_USER' ? 'selected' : ''}>👤 ${ar ? 'رسالة خاصة لموظف واحد بالاسم' : 'Specific Person (Private Direct Message)'}</option>
              <option value="BRANCH:CYRENE" ${curAudQuick === 'BRANCH:CYRENE' ? 'selected' : ''}>🏨 Branch: Cyrene</option>
              <option value="BRANCH:DREAMS_FAYROUZ" ${curAudQuick === 'BRANCH:DREAMS_FAYROUZ' ? 'selected' : ''}>🏨 Branch: Dreams &amp; Fayrouz</option>
              <option value="BRANCH:JETTY" ${curAudQuick === 'BRANCH:JETTY' ? 'selected' : ''}>🛥️ Branch: Travco Jetty</option>
              <option value="ROLE:OPERATIONS_MANAGER" ${curAudQuick === 'ROLE:OPERATIONS_MANAGER' ? 'selected' : ''}>🚐 Role: Operations &amp; Dispatch</option>
              <option value="ROLE:DIVE_INSTRUCTOR" ${curAudQuick === 'ROLE:DIVE_INSTRUCTOR' ? 'selected' : ''}>🤿 Role: Dive Instructors &amp; Boat Captains</option>
              <option value="ROLE:CASHIER_TREASURY" ${curAudQuick === 'ROLE:CASHIER_TREASURY' ? 'selected' : ''}>💵 Role: Cashiers &amp; Safe</option>
            </select>
          </div>

          <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
            <div>
              <label style="font-weight:700;color:var(--text);">🏷️ ${ar ? 'نوع الرسالة' : 'Message Type'}</label>
              <select id="inbMsgType">
                <option value="CONGRATULATIONS" ${d.msg_type === 'CONGRATULATIONS' ? 'selected' : ''}>🎉 Congratulations / Award</option>
                <option value="ANNOUNCEMENT" ${d.msg_type === 'ANNOUNCEMENT' ? 'selected' : ''}>📢 Official Announcement</option>
                <option value="TARGET_ALERT" ${d.msg_type === 'TARGET_ALERT' ? 'selected' : ''}>🎯 Sales Target / Bonus</option>
                <option value="POLICY_UPDATE" ${d.msg_type === 'POLICY_UPDATE' ? 'selected' : ''}>📋 Price / Policy Update</option>
                <option value="DIRECT" ${d.msg_type === 'DIRECT' ? 'selected' : ''}>💌 Personal Note</option>
              </select>
            </div>
            <div>
              <label style="font-weight:700;color:#fde68a;">🌟 ${ar ? 'تكريم اسم موظف (اختياري)' : 'Spotlight Star (Optional)'}</label>
              <select id="inbSpotlightUser">
                <option value="">— ${ar ? 'بدون تحديد' : 'None'} —</option>
                ${dirUsers.map((u) => `<option value="${esc(u.username)}" ${d.spotlight_username === u.username ? 'selected' : ''}>${esc(ar ? (u.display_name_ar || u.display_name_en) : u.display_name_en)} (@${esc(u.username)})</option>`).join('')}
              </select>
            </div>
          </div>

          <div id="inbDirectWrap" style="display:${curAudQuick === 'DIRECT_USER' ? 'block' : 'none'};grid-column:1/-1;">
            <label style="font-weight:700;color:var(--cyan);">👤 ${ar ? 'اختر الموظف المستلم للرسالة الخاصة:' : 'Choose Direct Recipient:'}</label>
            <select id="inbDirectUser">
              ${dirUsers.map((u) => `<option value="${esc(u.username)}" ${d.audience_target === u.username ? 'selected' : ''}>${esc(ar ? (u.display_name_ar || u.display_name_en) : u.display_name_en)} — ${esc(u.role_code)} (@${esc(u.username)})</option>`).join('')}
            </select>
          </div>

          <div>
            <label>${ar ? 'العنوان (إنجليزي أو عربي) *' : 'Headline (English or Arabic) *'}</label>
            <input type="text" id="inbTitleEn" required value="${esc(d.title_en || '')}" placeholder="e.g. 🎉 Bravo Fady — #1 Seller Today!">
          </div>
          <div>
            <label>${ar ? 'العنوان بالعربي (اختياري — يُملأ تلقائياً)' : 'Arabic Headline (Optional — auto-fills if blank)'}</label>
            <input type="text" id="inbTitleAr" dir="rtl" value="${esc(d.title_ar || '')}" placeholder="مثال: 🎉 ألف مبروك يا فادي — نجم مبيعات اليوم!">
          </div>
          <div>
            <label>${ar ? 'نص الرسالة *' : 'Message Text *'}</label>
            <input type="text" id="inbBodyEn" required value="${esc(d.body_en || '')}" placeholder="Write a short, clear message...">
          </div>
          <div>
            <label>${ar ? 'النص بالعربي (اختياري)' : 'Arabic Message (Optional)'}</label>
            <input type="text" id="inbBodyAr" dir="rtl" value="${esc(d.body_ar || '')}" placeholder="اكتب رسالة قصيرة وواضحة للفريق...">
          </div>

          <div style="grid-column:1/-1;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
            <label style="margin:0;display:inline-flex;align-items:center;gap:7px;color:#fde68a;font-weight:800;cursor:pointer;">
              <input type="checkbox" id="inbPinChk" style="width:auto;" ${d.is_pinned ? 'checked' : ''}>
              📌 ${ar ? 'تثبيت الرسالة في أعلى شاشة الموظفين' : 'Pin at Top of Staff Screens'}
            </label>
            <button type="submit" class="btn btn-primary" style="padding:11px 22px;font-size:14px;font-weight:900;">🚀 ${ar ? 'إرسال الرسالة الآن' : 'Send to Inbox Now'}</button>
          </div>
        </form>
      </div>
    ` : ''}

    <div class="horizon-bar" style="margin-bottom:12px;">
      <div style="display:flex;gap:6px;flex-wrap:wrap;">
        ${filters.map(([fk, flbl]) => `<button type="button" class="btn ${(STATE.inboxFilter || 'all') === fk ? 'btn-primary' : ''}" onclick="changeInboxFilter('${fk}')">${esc(flbl)}</button>`).join('')}
      </div>
      <button type="button" class="btn btn-emerald" onclick="markAllInboxRead()">✓ ${ar ? 'تعليم الكل كمقروء' : 'Mark All Read'}</button>
    </div>

    ${!msgs.length ? `
      <div class="card" style="text-align:center;padding:28px;color:var(--muted);">
        📭 ${ar ? 'لا توجد رسائل في هذا القسم حالياً.' : 'No messages in this filter right now.'}
      </div>
    ` : `
      <div style="display:grid;gap:12px;">
        ${msgs.map((m) => {
          const isCeleb = m.msg_type === 'CONGRATULATIONS' || m.priority === 'CELEBRATION';
          const isUrg = m.priority === 'URGENT';
          const borderCol = isCeleb ? 'rgba(251,191,36,0.55)' : (isUrg ? 'rgba(244,63,94,0.55)' : (!m.is_read ? 'rgba(0,210,255,0.55)' : 'var(--border)'));
          const bgGrad = isCeleb
            ? 'linear-gradient(135deg,rgba(245,158,11,0.14),rgba(11,34,57,0.95))'
            : (!m.is_read ? 'linear-gradient(135deg,rgba(0,210,255,0.13),rgba(11,34,57,0.95))' : 'rgba(11,34,57,0.92)');
          const mTitle = ar ? (m.title_ar || m.title_en) : (m.title_en || m.title_ar);
          const mBody = ar ? (m.body_ar || m.body_en) : (m.body_en || m.body_ar);
          const sName = ar ? (m.sender_name_ar || m.sender_name_en) : (m.sender_name_en || m.sender_name_ar);
          const sTitle = ar ? (m.sender_title_ar || m.sender_title_en) : (m.sender_title_en || m.sender_title_ar);
          const sp = m.spotlight_user;
          return `
            <article class="card" style="border-color:${borderCol};background:${bgGrad};" onclick="if(${!m.is_read ? 'true' : 'false'})markSingleInboxRead(${Number(m.id)})">
              <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;flex-wrap:wrap;margin-bottom:8px;">
                <div style="display:flex;align-items:center;gap:10px;">
                  ${renderAvatarHtml({ display_name_en: m.sender_name_en, avatar_url: m.sender_avatar_url }, 42)}
                  <div>
                    <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                      <b style="font-size:13.5px;">${esc(sName)}</b>
                      <span class="pill" style="font-size:10.5px;">👑 ${esc(sTitle || m.sender_role_code)}</span>
                      <span class="pill" style="background:rgba(16,185,129,0.14);color:#34d399;border-color:rgba(16,185,129,0.35);font-size:10.5px;">${esc(audBadgeLabel(m))}</span>
                      ${m.is_pinned ? `<span class="award-medal" style="padding:2px 8px;font-size:10.5px;">📌 ${ar ? 'مثبت' : 'Pinned'}</span>` : ''}
                      ${!m.is_read ? `<span class="notif-badge">${ar ? 'جديد' : 'NEW'}</span>` : ''}
                    </div>
                    <div style="font-size:11px;color:var(--muted);margin-top:2px;">🕒 ${esc(String(m.created_at || '').slice(0, 16).replace('T', ' '))}</div>
                  </div>
                </div>
                ${canPinDel ? `
                  <div style="display:flex;gap:6px;align-items:center;">
                    <span class="pill" title="Staff who opened this message">👁️ ${fmt(m.read_count || 0)}</span>
                    <button type="button" class="btn" style="padding:4px 8px;font-size:11px;" onclick="event.stopPropagation();togglePinInboxMsg(${Number(m.id)})">${m.is_pinned ? 'Unpin' : '📌 Pin'}</button>
                    <button type="button" class="btn" style="padding:4px 8px;font-size:11px;border-color:var(--rose);color:#fda4af;" onclick="event.stopPropagation();deleteInboxMsg(${Number(m.id)})">🗑️</button>
                  </div>
                ` : ''}
              </div>

              ${sp ? `
                <div style="display:inline-flex;align-items:center;gap:9px;padding:7px 12px;border-radius:12px;background:rgba(245,158,11,0.16);border:1px solid rgba(251,191,36,0.45);margin-bottom:8px;">
                  ${renderAvatarHtml(sp, 34)}
                  <div>
                    <div style="font-size:11px;color:#fde68a;font-weight:800;">🌟 ${ar ? 'لوحة الشرف والتكريم' : 'Star Recognition Spotlight'}</div>
                    <div style="font-size:13px;font-weight:900;">${esc(ar ? (sp.display_name_ar || sp.display_name_en) : sp.display_name_en)}</div>
                  </div>
                </div>
              ` : ''}

              <div style="font-size:16px;font-weight:900;line-height:1.35;margin-bottom:5px;color:${isCeleb ? '#fde68a' : 'var(--text)'};">
                ${esc(m.badge_icon || '📢')} ${esc(mTitle)}
              </div>
              <p style="font-size:13.5px;line-height:1.6;color:#e2e8f0;white-space:pre-line;">${esc(mBody)}</p>

              <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-top:11px;padding-top:9px;border-top:1px solid rgba(148,163,184,0.14);">
                <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;">
                  <span style="font-size:11.5px;color:var(--muted);font-weight:700;">${ar ? 'تفاعل بلمسة:' : 'Tap to react:'}</span>
                  ${reacts.map((em) => {
                    const cnt = Number((m.reactions_summary && m.reactions_summary[em]) || 0);
                    const active = m.my_reaction === em;
                    return `<button type="button" class="react-chip ${active ? 'active' : ''}" onclick="event.stopPropagation();reactToInboxMessage(${Number(m.id)}, '${em}')">${em}${cnt > 0 ? ` <span style="font-size:11.5px;">${cnt}</span>` : ''}</button>`;
                  }).join('')}
                </div>
                <div style="display:flex;gap:6px;">
                  ${m.action_tab ? `<button type="button" class="btn btn-primary" onclick="event.stopPropagation();markSingleInboxRead(${Number(m.id)});STATE.activeTab='${esc(m.action_tab)}';renderApp();">🚀 ${ar ? 'افتح القسم' : 'Open Now'}</button>` : ''}
                  ${!m.is_read ? `<button type="button" class="btn btn-emerald" onclick="event.stopPropagation();markSingleInboxRead(${Number(m.id)})">✓ ${ar ? 'تمت القراءة' : 'Got It'}</button>` : ''}
                </div>
              </div>
            </article>
          `;
        }).join('')}
      </div>
    `}
  `;
}

function renderHorizonBar(ar) {
  const bi = STATE.bi || { available_months: [] };
  const horizons = [
    ['daily', ar ? 'يومي' : 'Daily'],
    ['weekly', ar ? 'أسبوعي' : 'Weekly'],
    ['monthly', ar ? 'شهري' : 'Monthly'],
    ['quarterly', ar ? 'ربع سنوي' : 'Quarterly'],
    ['yearly', ar ? 'سنوي' : 'Yearly']
  ];
  return `
    <div class="horizon-bar">
      <div class="seg-group">
        ${horizons.map(([k, lbl]) => `<button type="button" class="seg-btn ${STATE.horizon === k ? 'active' : ''}" onclick="changeHorizon('${k}')">${lbl}</button>`).join('')}
      </div>
      <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
        <select style="width:auto;" onchange="changeHorizon(null, this.value, '')">
          <option value="" ${STATE.yearFilter === '' ? 'selected' : ''}>${ar ? 'كل السنوات (2024–2026)' : 'All Years (2024–2026)'}</option>
          <option value="2025" ${STATE.yearFilter === '2025' ? 'selected' : ''}>2025</option>
          <option value="2026" ${STATE.yearFilter === '2026' ? 'selected' : ''}>2026</option>
        </select>
        <select style="width:auto;" onchange="changeHorizon(null, null, this.value)">
          <option value="" ${STATE.monthFilter === '' ? 'selected' : ''}>${ar ? 'كل الشهور' : 'All Months'}</option>
          ${(bi.available_months || []).map((m) => `<option value="${esc(m)}" ${STATE.monthFilter === m ? 'selected' : ''}>${esc(m)}</option>`).join('')}
        </select>
      </div>
    </div>
  `;
}

function renderOwnerSellerCommandCenter(ar) {
  const sb = STATE.sellerBi;
  if (!sb) {
    return `<div class="card" style="margin-bottom:14px;">⏳ ${ar ? 'جاري تحميل لوحة أداء المناديب والجوائز...' : 'Loading Seller Performance, Best-Seller Awards & Audit Feed...'}</div>`;
  }
  const aw = (sb.awards && sb.awards.winners) || {};
  const tCfg = sb.target_config || { is_active: true, target_daily_egp: 15000, target_weekly_egp: 90000, target_monthly_egp: 350000 };
  const rows = sb.sellers_leaderboard || [];
  const mods = sb.voucher_modifications_audit || [];
  const tot = sb.totals || {};

  const podiumSlots = [
    ['daily', aw.daily, ar ? '🥇 نجم اليوم (Daily Best)' : '🥇 Best Seller Today (Daily)'],
    ['weekly', aw.weekly, ar ? '🏆 بطل الأسبوع (Weekly Best)' : '🏆 Best Seller This Week'],
    ['monthly', aw.monthly, ar ? '👑 ملك الشهر (Monthly Best)' : '👑 Best Seller This Month'],
    ['yearly', aw.yearly, ar ? '💎 أسطورة العام (Yearly Best)' : '💎 Best Seller of the Year']
  ];

  const sHorizons = [
    ['daily', ar ? 'يومي' : 'Daily'],
    ['weekly', ar ? 'أسبوعي' : 'Weekly'],
    ['monthly', ar ? 'شهري' : 'Monthly'],
    ['yearly', ar ? 'سنوي' : 'Yearly'],
    ['custom', ar ? 'فترة مخصصة' : 'Custom Range']
  ];

  return `
    <div class="card" style="margin-bottom:14px;border-color:rgba(251,191,36,0.4);background:linear-gradient(135deg,rgba(11,34,57,0.95),rgba(17,46,74,0.88));">
      <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:12px;">
        <div>
          <h3 class="clickable-schedule-title" onclick="navigateErpTab('seller_wallet')" style="font-size:16px;color:#fde68a;">🏆 ${ar ? 'لوحة الملاك لمتابعة أداء المناديب، جوائز الأفضل، والتارجت' : 'Owners Seller Performance, Best-Seller Awards & Target Center'} <span class="dash-open-chip">${ar ? 'محافظ المناديب ↗' : 'Wallets ↗'}</span></h3>
          <div style="font-size:11.5px;color:var(--muted);margin-top:2px;">
            Window: <b>${esc(sb.date_from)} → ${esc(sb.date_to)}</b> •
            <span class="dash-cell-link" onclick="drillDownToReservations({horizon:'date_range', date_from:'${esc(sb.date_from || '')}', date_to:'${esc(sb.date_to || '')}', labelEn:'Seller Window Trips (${esc(sb.date_from)} → ${esc(sb.date_to)})', labelAr:'رحلات فترة المناديب (${esc(sb.date_from)} → ${esc(sb.date_to)})'})">Trips Sold: <b>${fmt(tot.trips_sold)}</b> • Actual PAX: <b>${fmt(tot.actual_pax)}</b></span> •
            Actual Sales: <b class="pos">${fmt(tot.actual_sales_egp)} EGP</b> • Collected: <b>${fmt(tot.collected_egp)} EGP</b>
          </div>
        </div>
        <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
          <div class="seg-group">
            ${sHorizons.map(([hk, hlbl]) => `<button type="button" class="seg-btn ${STATE.sellerBiHorizon === hk ? 'active' : ''}" onclick="changeSellerBiHorizon('${hk}')">${esc(hlbl)}</button>`).join('')}
          </div>
          ${STATE.sellerBiHorizon === 'custom' ? `
            <div style="display:flex;gap:6px;align-items:center;">
              <input type="date" id="sbiFrom" value="${esc(STATE.sellerBiFrom)}" style="width:142px;padding:6px;">
              <span style="color:var(--muted);">→</span>
              <input type="date" id="sbiTo" value="${esc(STATE.sellerBiTo)}" style="width:142px;padding:6px;">
              <button type="button" class="btn btn-primary" onclick="changeSellerBiHorizon('custom', document.getElementById('sbiFrom').value, document.getElementById('sbiTo').value)">Apply</button>
            </div>
          ` : ''}
        </div>
      </div>

      <!-- 4 Best Seller Award Podium Cards (100% Clickable to Seller Statement & Filtered Trips) -->
      <div class="podium-grid" style="margin-bottom:14px;">
        ${podiumSlots.map(([_pk, win, pTitle]) => {
          const winCode = win ? String(win.username || win.rep_code || '') : '';
          return `
          <div class="podium-card ${win ? 'dash-click-card' : ''}" ${win ? `onclick="openSellerOrAgencyFromDashboard('${esc(winCode)}')"` : ''}>
            <div style="display:flex;justify-content:space-between;align-items:center;gap:4px;margin-bottom:6px;">
              <span style="font-size:11px;font-weight:800;color:#fde68a;">${esc(pTitle)}</span>
              ${win ? `<span class="dash-open-chip">📒 ${ar ? 'كشفه' : 'Ledger'} ↗</span>` : ''}
            </div>
            ${win ? `
              <div style="font-size:16px;font-weight:900;color:#fff;">${esc(win.icon)} ${esc(win.rep_code)}</div>
              <div style="font-size:12.5px;color:var(--teal);font-weight:800;margin-top:3px;">${fmt(win.sales_egp)} EGP</div>
              <div style="font-size:11px;color:var(--muted);margin-top:2px;">${fmt(win.trips_count)} Trips • ${fmt(win.pax)} PAX (${esc(win.window_start)} → ${esc(win.window_end)})</div>
              <div style="display:flex;gap:5px;margin-top:7px;flex-wrap:wrap;" onclick="event.stopPropagation();">
                <button type="button" class="btn" style="padding:3px 7px;font-size:10.5px;font-weight:800;" onclick="drillDownToReservations({seller:'${esc(win.rep_code || winCode)}', horizon:'date_range', date_from:'${esc(win.window_start || '')}', date_to:'${esc(win.window_end || '')}', labelEn:'Trips Sold by ${esc(win.rep_code)}', labelAr:'حجوزات المندوب ${esc(win.rep_code)}'})">🎫 ${ar ? 'رحلاته' : 'Trips'}</button>
                <button type="button" class="btn btn-emerald" style="padding:3px 7px;font-size:10.5px;font-weight:800;" onclick="openSellerOrAgencyFromDashboard('${esc(winCode)}')">📒 ${ar ? 'الكشف' : 'Statement'}</button>
              </div>
            ` : `<div style="font-size:12px;color:var(--muted);">No trips in window</div>`}
          </div>
          `;
        }).join('')}
      </div>

      <!-- Owner Target Activation & Threshold Controls -->
      <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between;padding:10px 12px;border-radius:11px;background:rgba(6,21,38,0.75);border:1px solid var(--border);margin-bottom:8px;">
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
          <span style="font-size:12px;font-weight:800;color:var(--cyan);">🎯 ${ar ? 'تارجت المناديب داخل حساباتهم:' : 'Seller Account Target Bar:'}</span>
          <button type="button" class="btn ${tCfg.is_active ? 'btn-emerald' : 'btn-amber'}" onclick="saveOwnerTargets(${tCfg.is_active ? 'false' : 'true'})">
            ${tCfg.is_active ? '✅ ACTIVE (Shown in Seller Profiles)' : '⏸ DEACTIVATED (Hidden from Sellers)'}
          </button>
        </div>
        <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;font-size:11.5px;">
          <span>Daily: <input type="number" id="tgtDailyInp" value="${Number(tCfg.target_daily_egp || 15000)}" style="width:92px;padding:5px;"></span>
          <span>Weekly: <input type="number" id="tgtWeeklyInp" value="${Number(tCfg.target_weekly_egp || 90000)}" style="width:98px;padding:5px;"></span>
          <span>Monthly: <input type="number" id="tgtMonthlyInp" value="${Number(tCfg.target_monthly_egp || 350000)}" style="width:106px;padding:5px;"></span>
          <button type="button" class="btn btn-primary" onclick="saveOwnerTargets(null)">💾 Save Targets</button>
        </div>
      </div>

      <!-- Owner Seller Special Discounts Policy Controls (% or Fixed Amount) -->
      <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between;padding:10px 12px;border-radius:11px;background:rgba(245,158,11,0.08);border:1px solid rgba(245,158,11,0.35);margin-bottom:12px;">
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
          <span style="font-size:12px;font-weight:800;color:#fde68a;">🎁 ${ar ? 'صلاحية الخصم الخاص للمناديب (% أو مبلغ ثابت):' : 'Seller Special Discounts (% or Amount):'}</span>
          <button type="button" class="btn ${(sb.discount_policy ? sb.discount_policy.is_enabled : true) ? 'btn-emerald' : 'btn-amber'}" onclick="saveOwnerDiscountPolicy(${(sb.discount_policy ? sb.discount_policy.is_enabled : true) ? 'false' : 'true'})">
            ${(sb.discount_policy ? sb.discount_policy.is_enabled : true) ? '✅ ENABLED (Protected Above Vendor Cost)' : '⏸ DISABLED'}
          </button>
          <span style="font-size:11px;color:var(--muted);">Window Discounts: <b>${fmt(tot.discounts_granted_egp || 0)} EGP</b></span>
        </div>
        <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;font-size:11.5px;">
          <span>Max %: <input type="number" step="1" min="0" max="80" id="discMaxPctInp" value="${Number((sb.discount_policy && sb.discount_policy.max_discount_pct) ?? 20)}" style="width:74px;padding:5px;"></span>
          <span>Max Fixed (€): <input type="number" step="1" min="0" max="500" id="discMaxEurInp" value="${Number((sb.discount_policy && sb.discount_policy.max_discount_eur) ?? 50)}" style="width:82px;padding:5px;"></span>
          <button type="button" class="btn btn-amber" onclick="saveOwnerDiscountPolicy(null)">💾 Save Discount Policy</button>
        </div>
      </div>

      <!-- Full 18-Seller Leaderboard (Every Metric Cell Clickable) -->
      <div class="table-wrap" style="max-height:360px;margin-bottom:${mods.length ? '12px' : '0'};">
        <table>
          <thead>
            <tr>
              <th>#</th><th>Seller</th><th>Awards</th><th>Branch</th><th>Trips</th><th>Actual PAX</th>
              <th>Actual Total (EGP)</th><th>🎁 Discounts</th><th>Collected Paid</th><th>Open REST</th>
              <th>Actual Due Comm</th><th>Allowances Paid</th><th>Net Payable</th>
              ${tCfg.is_active ? '<th>Target %</th>' : ''}
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            ${rows.map((s) => {
              const medals = (s.awards || []).map((a) => `<span title="${esc(a.title_en)}">${esc(a.icon)}</span>`).join(' ');
              const dGrant = Number(s.discounts_granted_egp || 0);
              const cleanEn = String(s.display_name_en || s.username).replace(/\s*\(.*?\)\s*/g, '');
              const cleanAr = String(s.display_name_ar || '').replace(/\s*\(.*?\)\s*/g, '');
              const selFilter = s.username === 'website.online' ? 'ONLINE_ALL' : (s.username || s.rep_code || cleanEn);
              return `
                <tr class="clickable-report-row" onclick="openEntityDossier('SALES_REP', '${esc(s.username)}')">
                  <td class="num"><b>#${s.rank || '—'}</b></td>
                  <td>
                    <div style="display:flex;align-items:center;gap:8px;cursor:pointer;" onclick="event.stopPropagation();openEntityDossier('SALES_REP', '${esc(s.username)}')" title="${ar ? 'اضغط لفتح كشف الحساب الكامل والدفعات والرصيد النهائي' : 'Click to open full Financial Statement & Installments'}">
                      ${renderAvatarHtml(s, 28)}
                      <div><b style="text-decoration:underline;text-decoration-color:rgba(0,210,255,0.45);">${esc(ar ? (s.display_name_ar || s.display_name_en) : s.display_name_en)}</b><div style="font-size:10px;color:var(--muted);">@${esc(s.username)}</div></div>
                    </div>
                  </td>
                  <td style="font-size:15px;">${medals || '—'}</td>
                  <td onclick="event.stopPropagation();drillDownToReservations({section:'${esc(String(s.branch_scope || '').toUpperCase().includes('CYRENE') ? 'CYRENE' : 'ALL')}', seller:'${esc(selFilter)}', labelEn:'Branch ${esc(s.branch_scope)} — ${esc(cleanEn)}', labelAr:'فرع ${esc(s.branch_scope)} — ${esc(cleanAr || cleanEn)}'})"><span class="pill" style="cursor:pointer;">${esc(s.branch_scope)}</span></td>
                  <td class="num dash-cell-link" onclick="event.stopPropagation();drillDownToReservations({seller:'${esc(selFilter)}', labelEn:'Trips Sold by ${esc(cleanEn)}', labelAr:'حجوزات ${esc(cleanAr || cleanEn)}'})" title="${ar ? 'افتح حجوزات المندوب في شيت الحجوزات' : 'Open Seller Trips in Reservation Sheet'}"><b>${fmt(s.trips_sold)}</b></td>
                  <td class="num dash-cell-link" onclick="event.stopPropagation();drillDownToReservations({seller:'${esc(selFilter)}', labelEn:'Trips Sold by ${esc(cleanEn)}', labelAr:'حجوزات ${esc(cleanAr || cleanEn)}'})">${fmt(s.actual_pax)}</td>
                  <td class="num"><b>${fmt(s.actual_total_egp)}</b></td>
                  <td class="num" style="color:${dGrant > 0 ? '#fcd34d' : 'var(--muted)'};">${dGrant > 0 ? '-' + fmt(dGrant) + ` (${s.discounted_trips || 1})` : '—'}</td>
                  <td class="num pos">${fmt(s.actual_paid_egp)}</td>
                  <td class="num ${s.open_rest_egp > 0 ? 'neg dash-cell-link' : ''}" onclick="event.stopPropagation();${s.open_rest_egp > 0 ? `drillDownToReservations({seller:'${esc(selFilter)}', state:'OPEN_REST', labelEn:'Open REST Due — ${esc(cleanEn)}', labelAr:'الباقي المفتوح للتحصيل — ${esc(cleanAr || cleanEn)}'})` : `openEntityDossier('SALES_REP', '${esc(s.username)}')`}">${fmt(s.open_rest_egp)}</td>
                  <td class="num pos dash-cell-link" onclick="event.stopPropagation();openEntityDossier('SALES_REP', '${esc(s.username)}')"><b>${fmt(s.actual_due_comm_egp)}</b></td>
                  <td class="num neg dash-cell-link" onclick="event.stopPropagation();openEntityDossier('SALES_REP', '${esc(s.username)}')">${fmt(s.allowances_paid_egp)}</td>
                  <td class="num dash-cell-link" style="color:var(--cyan);" onclick="event.stopPropagation();openEntityDossier('SALES_REP', '${esc(s.username)}')"><b>${fmt(s.net_payable_comm_egp)}</b></td>
                  ${tCfg.is_active ? `<td class="num"><span class="pill">${fmt(s.target_pct, 1)}%</span></td>` : ''}
                  <td style="display:flex;gap:5px;flex-wrap:wrap;" onclick="event.stopPropagation();">
                    <button type="button" class="btn btn-emerald" style="padding:5px 8px;font-size:11px;" onclick="openEntityDossier('SALES_REP', '${esc(s.username)}')">📒 ${ar ? 'كشف الحساب' : 'Statement'}</button>
                    <button type="button" class="btn" style="padding:5px 8px;font-size:11px;" onclick="drillDownToReservations({seller:'${esc(selFilter)}', labelEn:'Trips Sold by ${esc(cleanEn)}', labelAr:'حجوزات ${esc(cleanAr || cleanEn)}'})">🎫 ${ar ? 'رحلاته' : 'Trips'}</button>
                    <button type="button" class="btn btn-amber" style="padding:5px 8px;font-size:11px;" onclick="openQuickCongratsToSeller('${esc(s.username)}', '${esc(cleanEn)}', '${esc(cleanAr)}')">🎉 ${ar ? 'تهنئة' : 'Congrats'}</button>
                    <button type="button" class="btn" style="padding:5px 8px;font-size:11px;" onclick="STATE.walletSeller='${esc(s.username)}';STATE.sellerWallet=null;navigateErpTab('seller_wallet');">🔍 Wallet</button>
                  </td>
                </tr>
              `;
            }).join('')}
          </tbody>
        </table>
      </div>

      ${mods.length ? `
        <div style="padding:10px 12px;border-radius:11px;background:rgba(245,158,11,0.08);border:1px solid rgba(245,158,11,0.35);">
          <div style="font-size:12.5px;font-weight:800;color:#fcd34d;margin-bottom:6px;">🛡️ Audit Feed: Field PAX / Infant-to-Child Upgrades &amp; Partial Cancellations (${mods.length}) — ${ar ? 'اضغط على رقم الفوتشر لفتحه' : 'Click any VO.NO to inspect'}</div>
          <div class="table-wrap" style="max-height:185px;">
            <table>
              <thead><tr><th>Time</th><th>VO.NO</th><th>Change Type</th><th>PAX Before → After</th><th>Total Before → After</th><th>Delta EGP</th><th>Reason</th><th>By</th></tr></thead>
              <tbody>
                ${mods.slice(0, 15).map((m) => `
                  <tr class="clickable-report-row" onclick="drillDownToReservations({q:'${esc(m.voucher_no)}', labelEn:'Voucher ${esc(m.voucher_no)}', labelAr:'فوتشر ${esc(m.voucher_no)}'})">
                    <td>${esc(String(m.created_at || '').slice(0, 16))}</td>
                    <td><b style="color:var(--cyan);text-decoration:underline;">${esc(m.voucher_no)}</b></td>
                    <td><span class="pill">${esc(m.change_type)}</span></td>
                    <td>${m.old_adults}A+${m.old_children}C+${m.old_infants}I → <b>${m.new_adults}A+${m.new_children}C+${m.new_infants}I</b></td>
                    <td class="num">${fmt(m.old_total_egp)} → <b>${fmt(m.new_total_egp)}</b></td>
                    <td class="num ${Number(m.extra_charge_egp || 0) >= 0 ? 'pos' : 'neg'}"><b>${Number(m.extra_charge_egp || 0) >= 0 ? '+' : ''}${fmt(m.extra_charge_egp)} EGP</b></td>
                    <td>${esc(m.reason)}</td>
                    <td class="dash-cell-link" onclick="event.stopPropagation();openSellerOrAgencyFromDashboard('${esc(m.actor_username)}')">@${esc(m.actor_username)}</td>
                  </tr>
                `).join('')}
              </tbody>
            </table>
          </div>
        </div>
      ` : ''}
    </div>
  `;
}

function renderOwnerTripsTimelineWidget(ar) {
  const tl = (STATE.resSheetData && STATE.resSheetData.timeline_summary)
    || (STATE.bi && STATE.bi.reservations_timeline)
    || (STATE.ws && STATE.ws.reservations_timeline)
    || null;
  if (!tl) return '';
  const cur = tl.current_today || {};
  const fut = tl.future_upcoming || {};
  const past = tl.past_completed || {};
  const lastSheetDt = past.latest_date || cur.date || '';
  return `
    <div class="card" style="margin-bottom:14px;background:linear-gradient(135deg,rgba(0,210,255,0.11),rgba(16,185,129,0.08));border-color:rgba(0,210,255,0.38);">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:10px;">
        <div>
          <div style="font-size:14.5px;font-weight:900;color:var(--cyan);">📋 ${ar ? 'متابعة الرحلات للملاك (الحالية • القادمة • السابقة) وشيت الحجوزات اليومي' : 'Owner Trips Timeline (Current • Future • Past) & Official Daily Reservation Sheet'}</div>
          <div style="font-size:11.5px;color:var(--muted);">${ar ? 'اضغط على أي بطاقة لفتح شيت الحجوزات الكامل (Vou • PAX • Hotel • Trip • Room • Nat • Pick Up • Activity • Rest • EXCUTER • Sales • NOTS)' : 'Tap any card to open the exact 17-column Sea College Reservation, Boat Operation & Bus Transfer Sheet'}</div>
        </div>
        <div style="display:flex;gap:6px;flex-wrap:wrap;">
          <button type="button" class="btn btn-emerald" onclick="openFullMonthReservationSheet('2026-11')">📗 ${ar ? 'شيت شهر نوفمبر 2026 بالكامل' : 'November 2026 Full Month Sheet'}</button>
          <button type="button" class="btn btn-primary" onclick="jumpToReservationsHorizon('day_sheet', '${esc(lastSheetDt)}')">📋 ${ar ? 'افتح شيت الحجوزات اليومي' : 'Open Daily Reservation Sheet'}</button>
        </div>
      </div>
      <div class="res-horizon-grid" style="margin-bottom:0;">
        <button type="button" class="res-horizon-card" onclick="jumpToReservationsHorizon('current', '${esc(cur.date || '')}')">
          <div style="font-size:11.5px;font-weight:900;color:#34d399;">🟢 ${ar ? 'رحلات اليوم (الحالية)' : 'Current / Today Trips'} ${cur.date ? `(${esc(cur.date)})` : ''}</div>
          <div style="font-size:21px;font-weight:900;">${fmt(cur.vouchers_count)} <span style="font-size:12px;color:var(--muted);">${ar ? 'حجز' : 'Vouchers'} • ${fmt(cur.total_pax)} PAX</span></div>
          <div style="font-size:11px;color:#a7f3d0;">${ar ? 'الباقي للتحصيل:' : 'Rest Due:'} <b>${fmt(cur.rest_egp)} EGP</b></div>
        </button>
        <button type="button" class="res-horizon-card" onclick="jumpToReservationsHorizon('future', '')">
          <div style="font-size:11.5px;font-weight:900;color:#38bdf8;">🔵 ${ar ? 'الرحلات القادمة والمستقبلية' : 'Future & Upcoming Trips'}</div>
          <div style="font-size:21px;font-weight:900;">${fmt(fut.vouchers_count)} <span style="font-size:12px;color:var(--muted);">${ar ? 'حجز' : 'Vouchers'} • ${fmt(fut.total_pax)} PAX</span></div>
          <div style="font-size:11px;color:#bae6fd;">${fut.next_date ? `${ar ? 'أقرب رحلة:' : 'Next Trip:'} <b>${esc(fut.next_date)}</b>` : (ar ? 'جاهز لاستقبال حجوزات المستقبل' : 'Ready for upcoming bookings')}</div>
        </button>
        <button type="button" class="res-horizon-card" onclick="jumpToReservationsHorizon('past', '')">
          <div style="font-size:11.5px;font-weight:900;color:#fcd34d;">⚪ ${ar ? 'الرحلات السابقة والأرشيف' : 'Past & Completed Archive'}</div>
          <div style="font-size:21px;font-weight:900;">${fmt(past.vouchers_count)} <span style="font-size:12px;color:var(--muted);">${ar ? 'حجز' : 'Vouchers'} • ${fmt(past.total_pax)} PAX</span></div>
          <div style="font-size:11px;color:#fde68a;">${ar ? 'إجمالي الإيراد:' : 'Executed Rev:'} <b>${fmt(past.rev_egp)} EGP</b></div>
        </button>
        <button type="button" class="res-horizon-card" onclick="openFullMonthReservationSheet('2026-11')">
          <div style="font-size:11.5px;font-weight:900;color:#6ee7b7;">📗 ${ar ? 'شيت شهر نوفمبر 2026 بالكامل' : 'November 2026 Full Month Sheet'}</div>
          <div style="font-size:19px;font-weight:900;">2026-11 (1 → 30)</div>
          <div style="font-size:11px;color:#a7f3d0;">${ar ? 'كل رحلات شهر نوفمبر يومياً + المراكب والباصات' : 'All November Trips • Boats • Transfers'}</div>
        </button>
      </div>
    </div>
  `;
}

function renderOwnerQuickSheetsLauncher(ar) {
  const wb = STATE.workbookData || {};
  const revTot = (wb.daily_revenue_sheet && wb.daily_revenue_sheet.totals) || {};
  const cbTot  = (wb.cashbox_sheet && wb.cashbox_sheet.totals) || {};
  const expTot = (wb.expense_vouchers_sheet && wb.expense_vouchers_sheet.totals) || {};
  const pnlCon = (wb.acc_pnl_sheet && wb.acc_pnl_sheet.branch_summary && wb.acc_pnl_sheet.branch_summary.CONSOLIDATED) || {};
  const resTot = (STATE.resSheetData && STATE.resSheetData.sheet_totals) || {};
  const activeMo = wb.active_month || STATE.wbMonth || '2026-10';

  return `
    <div class="card" style="margin-bottom:14px;padding:13px;border-color:rgba(16,185,129,0.45);background:linear-gradient(135deg,rgba(6,78,59,0.18),rgba(8,34,60,0.52));">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:10px;">
        <div>
          <h3 style="font-size:15px;color:#6ee7b7;">📗 ${ar ? 'فتح شيتات العمل اليومية مباشرة (بنفس تفاصيل شيتات الحجوزات والمحاسبة)' : 'Official Daily Excel Sheets Launcher — Reservations & Accounting Workbooks'}</h3>
          <div style="font-size:11.5px;color:var(--muted);margin-top:2px;">
            ${ar ? 'اضغط على أي شيت لفتحه فوراً بنفس أعمدة وتفاصيل ملفات الإكسيل المعتمدة في الشركة:' : 'Tap any official sheet below to open the exact multi-column spreadsheet familiar to Owners, Accounting & Reservations:'}
          </div>
        </div>
        <div style="display:flex;gap:6px;flex-wrap:wrap;">
          <button type="button" class="btn btn-amber" style="padding:5px 10px;font-size:11.5px;font-weight:900;" onclick="openFullMonthReservationSheet('2026-11')">📅 ${ar ? 'شيت حجوزات نوفمبر 2026 بالكامل' : 'Nov 2026 All-Month Sheet'}</button>
          <button type="button" class="btn btn-emerald" style="padding:5px 10px;font-size:11.5px;" onclick="openOfficialWorkbookSheet('reservations','sheet')">📋 ${ar ? 'دفتر الحجوزات (5 شيتات)' : 'Reservations (5 Sheets)'}</button>
          <button type="button" class="btn btn-primary" style="padding:5px 10px;font-size:11.5px;" onclick="openOfficialWorkbookSheet('accounting','daily_rev')">📚 ${ar ? 'دفتر الحسابات (8 شيتات)' : 'Accounting (8 Sheets)'}</button>
        </div>
      </div>
      <div class="quick-sheet-tiles">
        <button type="button" class="quick-sheet-tile" onclick="openOfficialWorkbookSheet('reservations','sheet')">
          <div style="font-size:12px;font-weight:900;color:#38bdf8;">📋 RESERVATION (${ar ? 'شيت الحجوزات' : 'Daily Sheet'})</div>
          <div style="font-size:11px;color:var(--muted);">Vou • PAX • Hotel • Trip • Snk/Intro/Diver • Rest • NOTS</div>
          <div style="font-size:11.5px;font-weight:800;color:#fde68a;margin-top:2px;">${fmt(resTot.active_vouchers || 0)} Vou • ${fmt(resTot.total_pax || 0)} PAX</div>
        </button>
        <button type="button" class="quick-sheet-tile" onclick="openOfficialWorkbookSheet('reservations','operation')">
          <div style="font-size:12px;font-weight:900;color:#34d399;">🛥️ OPERTION (${ar ? 'المراكب والتنكات' : 'Boats & Tanks'})</div>
          <div style="font-size:11px;color:var(--muted);">${ar ? 'توزيع المراكب + جدول التنكات والمعدات' : 'Boat PAX + TANKS / BCD / REG / O2'}</div>
          <div style="font-size:11.5px;font-weight:800;color:#6ee7b7;margin-top:2px;">🤿 Snk:${fmt(resTot.snk || 0)} • Div:${fmt((resTot.intro1 || 0) + (resTot.intro2 || 0) + (resTot.diver || 0))}</div>
        </button>
        <button type="button" class="quick-sheet-tile" onclick="openOfficialWorkbookSheet('reservations','transfer')">
          <div style="font-size:12px;font-weight:900;color:#fcd34d;">🚌 TRANSFIR (${ar ? 'تحرك الباصات' : 'Hotel Pickups'})</div>
          <div style="font-size:11px;color:var(--muted);">${ar ? 'مواعيد الاستلام من الفنادق والغرف والباقي' : 'Chronological Pick Up • Hotel • Room • Rest'}</div>
          <div style="font-size:11.5px;font-weight:800;color:#fef08a;margin-top:2px;">Rest: ${fmt(resTot.rest_egp || 0)} LE</div>
        </button>
        <button type="button" class="quick-sheet-tile" onclick="openOfficialWorkbookSheet('reservations','excursions')">
          <div style="font-size:12px;font-weight:900;color:#f472b6;">🏜️ RESERV (${ar ? 'سفاري ورحلات خارجية' : 'Safari & Excursions'})</div>
          <div style="font-size:11px;color:var(--muted);">BAKKAR • A.SAAD • DOLPHIN • SUBMARINE</div>
          <div style="font-size:11.5px;font-weight:800;color:#fbcfe8;margin-top:2px;">${ar ? 'ملخص الموردين + كشف الرحلات' : 'Vendor Tally + Excursion Sheet'}</div>
        </button>
        <button type="button" class="quick-sheet-tile" onclick="openOfficialWorkbookSheet('accounting','daily_rev')">
          <div style="font-size:12px;font-weight:900;color:#6ee7b7;">💵 ${ar ? 'اجمالى الايراد (سيرين + السقالة)' : 'Daily Revenue (Cyrene + Jetty)'}</div>
          <div style="font-size:11px;color:var(--muted);">${ar ? 'مصرى • $ • € • £ • فيزا لكل فرع يومياً' : '5-Currency Cyrene + Jetty Daily Sheet'}</div>
          <div style="font-size:11.5px;font-weight:800;color:#34d399;margin-top:2px;">${esc(activeMo)}: ${fmt(revTot.combined_total_egp || 0)} LE</div>
        </button>
        <button type="button" class="quick-sheet-tile" onclick="openOfficialWorkbookSheet('accounting','cashbox')">
          <div style="font-size:12px;font-weight:900;color:#38bdf8;">🏦 ${ar ? 'شيت الخزينة والعُهد (5 عملات)' : 'Cashbox & Safe Sheet (5 Currencies)'}</div>
          <div style="font-size:11px;color:var(--muted);">${ar ? 'الوارد • المنصرف • الرصيد المتبقي يومياً' : 'Daily Inflow • Outflow • Closing Balances'}</div>
          <div style="font-size:11.5px;font-weight:800;color:#7dd3fc;margin-top:2px;">LE ${fmt(cbTot.closing_le || 0)} • $${fmt(cbTot.closing_usd || 0)} • €${fmt(cbTot.closing_eur || 0)}</div>
        </button>
        <button type="button" class="quick-sheet-tile" onclick="openOfficialWorkbookSheet('accounting','expenses')">
          <div style="font-size:12px;font-weight:900;color:#fda4af;">🧾 ${ar ? 'أذون الصرف والمصروفات' : 'Expense Vouchers Sheet (اذن صرف)'}</div>
          <div style="font-size:11px;color:var(--muted);">${ar ? 'فلتر مراكز التكلفة: السقالة • سيرين • المراكب' : 'Filter by Jetty • Cyrene • Boats • Jaz'}</div>
          <div style="font-size:11.5px;font-weight:800;color:#fecdd3;margin-top:2px;">${fmt(expTot.count || 0)} ${ar ? 'إذن' : 'Vou'} • ${fmt(expTot.total_egp || 0)} LE</div>
        </button>
        <button type="button" class="quick-sheet-tile" onclick="openOfficialWorkbookSheet('accounting','pnl')">
          <div style="font-size:12px;font-weight:900;color:#fde68a;">📊 ${ar ? 'أرباح وخسائر الفروع ACC' : 'Branch & Consolidated P&L (ACC)'}</div>
          <div style="font-size:11px;color:var(--muted);">${ar ? 'سيرين • السقالة • جاز • الموحد + المراكب والمرتبات' : 'Cyrene • Jetty • Jaz • Consolidated P&L'}</div>
          <div style="font-size:11.5px;font-weight:800;color:#fef08a;margin-top:2px;">Net: ${fmt(pnlCon.net || 0)} LE</div>
        </button>
      </div>
    </div>
  `;
}

function openSellerOrAgencyFromDashboard(rawCodeOrName) {
  const raw = String(rawCodeOrName || '').trim();
  if (!raw) return;
  const up = raw.toUpperCase();
  if (up === 'WEBSITE' || up === 'WEBSITE.ONLINE' || up.includes('ONLINE')) {
    return openEntityDossier('SALES_REP', 'website.online');
  }
  const lb = (STATE.sellerBi && STATE.sellerBi.leaderboard) || [];
  const foundLb = lb.find((s) =>
    String(s.username || '').toLowerCase() === raw.toLowerCase()
    || String(s.rep_code || '').toUpperCase() === up
    || String(s.display_name_en || '').toUpperCase() === up
    || String(s.display_name_ar || '').trim() === raw
  );
  if (foundLb && foundLb.username) {
    return openEntityDossier('SALES_REP', foundLb.username);
  }
  const dir = STATE.directory || [];
  const foundDir = dir.find((u) =>
    String(u.username || '').toLowerCase() === raw.toLowerCase()
    || String(u.display_name_en || '').toUpperCase().includes(up)
    || String(u.display_name_ar || '').includes(raw)
  );
  if (foundDir && foundDir.username) {
    const rc = String(foundDir.role_code || '').toUpperCase();
    if (rc === 'SALES_REP' || rc === 'ONLINE_SELLER') return openEntityDossier('SALES_REP', foundDir.username);
    if (rc === 'FLEET_PARTNER') return openEntityDossier('PARTNER', String(foundDir.username).includes('farid') ? 'PA_م_فريد' : 'PA_م_درويش');
    return openEntityDossier('STAFF', foundDir.username);
  }
  // Known B2B Business Clients & Tour Agencies
  const b2bMap = [
    [['DARWISH', 'DARWEISH', 'درويش'], 'AR_DARWISH'],
    [['SHARM GATE', 'شرم جيت'], 'AR_SHARM_GATE'],
    [['PALMA', 'بالما'], 'AR_PALMA_TOURS'],
    [['DISCOVERY', 'ديسكفر'], 'AR_DISCOVERY'],
    [['BLUE DREAM', 'I DIVE', 'بلو دريم'], 'AR_I_DIVE'],
    [['ODEON', 'OUT SIDE', 'اوديون'], 'AR_ODEON'],
    [['SHARM DIVER', 'JAZ', 'جاز'], 'AR_SHARM_DIVER'],
    [['EDWARD', 'EDY', 'ادوارد'], 'AR_EDWARD'],
    [['SPEED', 'سبيد'], 'AR_SPEED'],
    [['SAMAHA', 'سماحة'], 'AR_SAMAHA']
  ];
  for (const [keys, code] of b2bMap) {
    if (keys.some((k) => up.includes(k) || raw.includes(k))) {
      return openEntityDossier('CLIENT_AR', code);
    }
  }
  return drillDownToReservations({ seller: raw, labelEn: 'Seller / Agency: ' + raw, labelAr: 'مبيعات: ' + raw });
}

function drillDownDashboardPeriod(periodKey, mode = 'daily_rev', branchCode = 'ALL') {
  const pk = String(periodKey || '').trim();
  const activeMo = (STATE.workbookData && STATE.workbookData.active_month) || STATE.wbMonth || '2026-10';
  if (/^\d{4}-\d{2}-\d{2}$/.test(pk)) {
    return drillDownToReservations({ horizon: 'day_sheet', date: pk, labelEn: 'Date: ' + pk, labelAr: 'رحلات يوم: ' + pk });
  }
  const mo = /^\d{4}-\d{2}$/.test(pk) ? pk : activeMo;
  if (mode === 'pnl_branch') {
    return openReportScheduleLedgerModal('pnl', mo, branchCode || 'ALL', 'ALL', '');
  }
  if (mode === 'rev_ledger') {
    return openReportScheduleLedgerModal('schedule_1_daily_rev', mo, 'ALL', 'ALL', '');
  }
  if (mode === 'monthly_pack') {
    STATE.reportMonth = mo;
    STATE.monthlyPack = null;
    return navigateErpTab('monthly_reports');
  }
  if (/^\d{4}-\d{2}$/.test(pk)) {
    STATE.wbMonth = pk;
    STATE.workbookData = null;
  }
  return openOfficialWorkbookSheet('accounting', mode || 'daily_rev');
}

function renderDashboardIntegratedHubStrip(ar) {
  const wb = STATE.workbookData || {};
  const activeMo = wb.active_month || STATE.wbMonth || '2026-10';
  const cbTot = (wb.cashbox_sheet && wb.cashbox_sheet.totals) || {};
  const unverQ = (wb.cashbox_sheet && wb.cashbox_sheet.unverified_deposits) || {};
  const arSh = wb.ar_ap_balances_sheet || {};
  const arList = arSh.ar_clients || [];
  const apList = arSh.ap_suppliers || [];
  const paList = arSh.partners || [];
  const boatsSum = (wb.boats_partners_sheet && wb.boats_partners_sheet.vessels_summary) || [];
  const resTot = (STATE.resSheetData && STATE.resSheetData.sheet_totals) || {};
  const unverCnt = Number(unverQ.pending_count || (STATE.resSheetData && STATE.resSheetData.global_unverified_alert && STATE.resSheetData.global_unverified_alert.count) || 0);
  const unverEgp = Number(unverQ.pending_total_egp || 0);
  const sumCp = (arr) => arr.reduce((s, x) => s + Number(x.current_balance_egp || 0), 0);

  return `
    <div class="dash-hub-grid">
      <div class="card dash-click-card" style="padding:11px 12px;border-color:rgba(56,189,248,0.38);" onclick="openOfficialWorkbookSheet('accounting','cashbox')">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;">
          <span style="font-size:12px;font-weight:900;color:#38bdf8;">🏦 ${ar ? 'الخزينة والبنوك (5 عملات)' : 'Safe Cashbox & Banks'}</span>
          <span class="dash-open-chip">${ar ? 'افتح الخزينة ↗' : 'Safe ↗'}</span>
        </div>
        <div style="font-size:14px;font-weight:900;margin-top:5px;">LE ${fmt(cbTot.closing_le || 0)} • $${fmt(cbTot.closing_usd || 0)} • €${fmt(cbTot.closing_eur || 0)}</div>
        <div style="display:flex;gap:5px;flex-wrap:wrap;margin-top:7px;" onclick="event.stopPropagation();">
          <button type="button" class="btn" style="padding:3px 8px;font-size:10.5px;font-weight:800;" onclick="openReportScheduleLedgerModal('schedule_6_cashbox', '${esc(activeMo)}', 'ALL', 'ALL', '')">🔐 ${ar ? 'دفتر الخزينة' : 'Safe Ledger'}</button>
          <button type="button" class="btn" style="padding:3px 8px;font-size:10.5px;font-weight:800;" onclick="openReportScheduleLedgerModal('schedule_14_banks', '${esc(activeMo)}', 'ALL', 'ALL', '')">🏦 ${ar ? 'البنوك ****' : 'Banks ****'}</button>
        </div>
      </div>

      <div class="card dash-click-card" style="padding:11px 12px;border-color:rgba(16,185,129,0.45);" onclick="STATE.arApSubFilter='AR';openOfficialWorkbookSheet('accounting','ar_ap')">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;">
          <span style="font-size:12px;font-weight:900;color:#34d399;">🏢 ${ar ? 'عملاء الشركات B2B (نحصل منهم)' : 'B2B Business Clients (AR)'}</span>
          <span class="dash-open-chip">${arList.length || 23} ${ar ? 'شركة ↗' : 'Clients ↗'}</span>
        </div>
        <div style="font-size:14px;font-weight:900;margin-top:5px;" class="pos">${arList.length ? `${fmt(sumCp(arList))} EGP` : (ar ? 'درويش • شرم جيت • بالما • شركات' : 'Darwish • Sharm Gate • Agencies')}</div>
        <div style="display:flex;gap:5px;flex-wrap:wrap;margin-top:7px;" onclick="event.stopPropagation();">
          <button type="button" class="btn btn-emerald" style="padding:3px 8px;font-size:10.5px;font-weight:900;" onclick="openB2bClientInvoiceModal('AR_DARWISH', 'ALL')">🧾 ${ar ? 'فاتورة درويش B2B' : 'Darwish Invoice'}</button>
          <button type="button" class="btn" style="padding:3px 8px;font-size:10.5px;font-weight:800;" onclick="STATE.accountsFilterType='CLIENT_AR';STATE.accountsDir=null;navigateErpTab('accounts_hub')">📒 ${ar ? 'كل العملاء' : 'All B2B'}</button>
        </div>
      </div>

      <div class="card dash-click-card" style="padding:11px 12px;border-color:rgba(245,158,11,0.42);" onclick="STATE.arApSubFilter='AP';openOfficialWorkbookSheet('accounting','ar_ap')">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;">
          <span style="font-size:12px;font-weight:900;color:#fcd34d;">🏭 ${ar ? 'الموردين والسفاري (نسدد لهم)' : 'External Suppliers (AP)'}</span>
          <span class="dash-open-chip">${apList.length || 18} ${ar ? 'مورد ↗' : 'Vendors ↗'}</span>
        </div>
        <div style="font-size:14px;font-weight:900;margin-top:5px;color:#fde68a;">${apList.length ? `${fmt(sumCp(apList))} EGP` : (ar ? 'بكار • أحمد سعد • الباصات' : 'Bakkar • Safari • Transfers')}</div>
        <div style="display:flex;gap:5px;flex-wrap:wrap;margin-top:7px;" onclick="event.stopPropagation();">
          <button type="button" class="btn btn-amber" style="padding:3px 8px;font-size:10.5px;font-weight:800;" onclick="navigateErpTab('suppliers_costs_hub')">🏭 ${ar ? 'التكاليف والفواتير' : 'Costs & Invoices'}</button>
          <button type="button" class="btn" style="padding:3px 8px;font-size:10.5px;font-weight:800;" onclick="openSupplierInvoiceModal('AP_BAKAR', 'ALL')">🧾 ${ar ? 'فاتورة بكار' : 'Bakkar'}</button>
        </div>
      </div>

      <div class="card dash-click-card" style="padding:11px 12px;border-color:rgba(125,211,252,0.4);" onclick="openOfficialWorkbookSheet('accounting','boats')">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;">
          <span style="font-size:12px;font-weight:900;color:#7dd3fc;">⚓ ${ar ? 'المراكب وحسابات الشركاء' : 'Fleet Boats & Partners'}</span>
          <span class="dash-open-chip">${boatsSum.length || 6} ${ar ? 'مراكب ↗' : 'Boats ↗'}</span>
        </div>
        <div style="font-size:14px;font-weight:900;margin-top:5px;">${paList.length ? `${fmt(sumCp(paList))} EGP` : (ar ? 'أوشينو • عمر 4 • نزار • سحس' : 'Oceano • Omar 4 • Nizar')}</div>
        <div style="display:flex;gap:5px;flex-wrap:wrap;margin-top:7px;" onclick="event.stopPropagation();">
          <button type="button" class="btn btn-primary" style="padding:3px 8px;font-size:10.5px;font-weight:800;" onclick="openEntityDossier('PARTNER', 'PA_م_درويش')">⚓ ${ar ? 'م درويش' : 'Darwish'}</button>
          <button type="button" class="btn" style="padding:3px 8px;font-size:10.5px;font-weight:800;" onclick="openEntityDossier('PARTNER', 'PA_م_فريد')">⚓ ${ar ? 'م فريد' : 'Farid'}</button>
        </div>
      </div>

      <div class="card dash-click-card" style="padding:11px 12px;border-color:rgba(244,63,94,0.42);" onclick="drillDownToReservations({state:'${unverCnt > 0 ? 'UNVERIFIED_DEPOSIT' : 'OPEN_REST'}', labelEn:'${unverCnt > 0 ? 'Unverified Deposits Pending Safe Receipt' : 'Bookings with Open REST Due'}', labelAr:'${unverCnt > 0 ? 'حجوزات بعربون معلق بانتظار إيصال الخزينة' : 'حجوزات عليها باقي للتحصيل (REST)'}'})">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;">
          <span style="font-size:12px;font-weight:900;color:#fda4af;">⚠️ ${ar ? 'الباقي وعرابين قيد المراجعة' : 'Open REST & Pending Deposits'}</span>
          <span class="dash-open-chip">${ar ? 'مراجعة ↗' : 'Audit ↗'}</span>
        </div>
        <div style="font-size:14px;font-weight:900;margin-top:5px;color:#fecdd3;">${unverCnt > 0 ? `${fmt(unverCnt)} ${ar ? 'عربون معلق' : 'Pending'} (${fmt(unverEgp)} LE)` : `REST: ${fmt(resTot.rest_egp || 0)} LE`}</div>
        <div style="display:flex;gap:5px;flex-wrap:wrap;margin-top:7px;" onclick="event.stopPropagation();">
          <button type="button" class="btn" style="padding:3px 8px;font-size:10.5px;font-weight:800;" onclick="drillDownToReservations({state:'OPEN_REST', labelEn:'Open REST Due Bookings', labelAr:'حجوزات عليها باقي للتحصيل'})">💵 ${ar ? 'الباقي REST' : 'Open REST'}</button>
          <button type="button" class="btn" style="padding:3px 8px;font-size:10.5px;font-weight:800;" onclick="openOfficialWorkbookSheet('accounting','cashbox')">🏦 ${ar ? 'اعتماد الخزينة' : 'Verify Safe'}</button>
        </div>
      </div>

      <div class="card dash-click-card" style="padding:11px 12px;border-color:rgba(168,85,247,0.42);" onclick="navigateErpTab('website_crm')">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;">
          <span style="font-size:12px;font-weight:900;color:#d8b4fe;">🌐 ${ar ? 'حجوزات الموقع والأونلاين' : 'Website & Online Direct'}</span>
          <span class="dash-open-chip">WEBSITE ↗</span>
        </div>
        <div style="font-size:14px;font-weight:900;margin-top:5px;">${ar ? '8 لغات • واتساب • إنستجرام' : '8-Lang Web • WhatsApp • Meta'}</div>
        <div style="display:flex;gap:5px;flex-wrap:wrap;margin-top:7px;" onclick="event.stopPropagation();">
          <button type="button" class="btn btn-primary" style="padding:3px 8px;font-size:10.5px;font-weight:800;" onclick="openEntityDossier('SALES_REP', 'website.online')">📒 ${ar ? 'كشف الأونلاين' : 'Online Ledger'}</button>
          <button type="button" class="btn" style="padding:3px 8px;font-size:10.5px;font-weight:800;" onclick="navigateErpTab('omnichannel_crm')">🤖 CRM</button>
        </div>
      </div>
    </div>
  `;
}

function renderExecBi(ar) {
  ensureWorkbookSheetsLoaded();
  const k = STATE.bi.kpis || {};
  const wh = STATE.bi.warehouse_counts || {};
  const marginPct = k.total_revenue_egp > 0 ? ((k.net_profit_egp / k.total_revenue_egp) * 100).toFixed(1) : '0.0';
  const series = STATE.bi.trend_series || [];
  const activeMo = (STATE.workbookData && STATE.workbookData.active_month) || STATE.wbMonth || '2026-10';
  let sumRev = 0, sumExp = 0, sumNet = 0, sumCyr = 0, sumJet = 0;
  series.forEach((r) => {
    sumRev += Number(r.revenue_egp || 0);
    sumExp += Number(r.expense_egp || 0);
    sumNet += Number(r.net_profit_egp || 0);
    sumCyr += Number(r.cyrene_profit_egp || 0);
    sumJet += Number(r.jetty_profit_egp || 0);
  });
  return `
    ${renderOwnerQuickSheetsLauncher(ar)}
    ${renderOwnerTripsTimelineWidget(ar)}
    ${renderHorizonBar(ar)}
    <div class="grid grid-kpi" style="margin-bottom:12px;">
      <div class="card dash-click-card" onclick="openOfficialWorkbookSheet('accounting','daily_rev')" title="${ar ? 'اضغط لفتح شيت إجمالي الإيرادات اليومية' : 'Click to open Daily Revenue Sheet'}">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:4px;">
          <div class="kpi-label">${ar ? 'إجمالي الإيرادات (P&L)' : 'Total Revenue (P&L)'}</div>
          <span class="dash-open-chip">💵 ${ar ? 'الشيت ↗' : 'Sheet ↗'}</span>
        </div>
        <div class="kpi-val">${fmt(k.total_revenue_egp)} <span style="font-size:12px;color:var(--muted);">EGP</span></div>
        <div class="kpi-sub" style="display:flex;justify-content:space-between;align-items:center;gap:4px;flex-wrap:wrap;">
          <span>≈ €${fmt((k.total_revenue_egp || 0) / 54)} EUR Equiv</span>
          <button type="button" class="pill" style="cursor:pointer;font-weight:800;" onclick="event.stopPropagation();openReportScheduleLedgerModal('schedule_1_daily_rev', '${esc(activeMo)}', 'ALL', 'ALL', '')">📒 ${ar ? 'الدفتر' : 'Ledger'}</button>
        </div>
      </div>

      <div class="card dash-click-card" onclick="openOfficialWorkbookSheet('accounting','expenses')" title="${ar ? 'اضغط لفتح شيت أذون الصرف والمصروفات' : 'Click to open Expense Vouchers Sheet'}">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:4px;">
          <div class="kpi-label">${ar ? 'إجمالي المصروفات والتكاليف' : 'Total Operating Expenses'}</div>
          <span class="dash-open-chip">🧾 ${ar ? 'أذون الصرف ↗' : 'Expenses ↗'}</span>
        </div>
        <div class="kpi-val" style="color:#fcd34d;">${fmt(k.total_expense_egp)} <span style="font-size:12px;color:var(--muted);">EGP</span></div>
        <div class="kpi-sub" style="display:flex;justify-content:space-between;align-items:center;gap:4px;flex-wrap:wrap;">
          <span>${fmt(wh.expense_vouchers)} ${ar ? 'إذن صرف مسجل' : 'Expense Vouchers'}</span>
          <button type="button" class="pill" style="cursor:pointer;font-weight:800;" onclick="event.stopPropagation();navigateErpTab('suppliers_costs_hub')">🏭 ${ar ? 'الموردين' : 'Vendors'}</button>
        </div>
      </div>

      <div class="card dash-click-card" onclick="openOfficialWorkbookSheet('accounting','pnl')" title="${ar ? 'اضغط لفتح قائمة الأرباح والخسائر الموحدة والفروع' : 'Click to open Branch & Consolidated P&L'}">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:4px;">
          <div class="kpi-label">${ar ? 'صافي الربح التشغيلي' : 'Net Operating Profit'}</div>
          <span class="dash-open-chip">📊 P&amp;L ↗</span>
        </div>
        <div class="kpi-val ${k.net_profit_egp >= 0 ? 'pos' : 'neg'}">${fmt(k.net_profit_egp)} <span style="font-size:12px;color:var(--muted);">EGP</span></div>
        <div class="kpi-sub" style="display:flex;justify-content:space-between;align-items:center;gap:4px;flex-wrap:wrap;">
          <span>${ar ? 'هامش صافي الربح:' : 'Net Margin:'} ${marginPct}%</span>
          <button type="button" class="pill" style="cursor:pointer;font-weight:800;" onclick="event.stopPropagation();navigateErpTab('monthly_reports')">📑 ${ar ? 'التقارير' : 'Closing Pack'}</button>
        </div>
      </div>

      <div class="card dash-click-card" onclick="openOfficialWorkbookSheet('reservations','sheet')" title="${ar ? 'اضغط لفتح شيت الحجوزات والتشغيل الكامل' : 'Click to open Full Reservations Sheet'}">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:4px;">
          <div class="kpi-label">${ar ? 'إجمالي الحجوزات والأفراد' : 'Total Vouchers & PAX'}</div>
          <span class="dash-open-chip">🎫 ${ar ? 'الحجوزات ↗' : 'Trips ↗'}</span>
        </div>
        <div class="kpi-val">${fmt(k.total_pax)} <span style="font-size:12px;color:var(--muted);">PAX</span></div>
        <div class="kpi-sub" style="display:flex;justify-content:space-between;align-items:center;gap:4px;flex-wrap:wrap;">
          <span>${fmt(k.vouchers_count)} Vouchers (VO.NO)</span>
          <button type="button" class="pill" style="cursor:pointer;font-weight:800;" onclick="event.stopPropagation();navigateErpTab('profitability')">🏆 ${ar ? 'ربحية الرحلات' : 'Trips ROI'}</button>
        </div>
      </div>

      <div class="card dash-click-card" onclick="navigateErpTab('accounts_hub')" title="${ar ? 'اضغط لفتح دليل كشوف الحسابات والدفعات 360°' : 'Click to open 360° Accounts & Ledgers Hub'}">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:4px;">
          <div class="kpi-label">${ar ? 'مستودع البيانات وكشوف الحساب' : 'Unified SQL & 360° Accounts'}</div>
          <span class="dash-open-chip">📒 ${ar ? 'الحسابات ↗' : 'Accounts ↗'}</span>
        </div>
        <div class="kpi-val" style="color:var(--cyan);">${fmt(wh.raw_rows_archived)}</div>
        <div class="kpi-sub" style="display:flex;justify-content:space-between;align-items:center;gap:4px;flex-wrap:wrap;">
          <span>${fmt(wh.workbooks_ingested)} Sheets + Live Sync</span>
          <button type="button" class="pill" style="cursor:pointer;font-weight:800;" onclick="event.stopPropagation();navigateErpTab('exports_hub')">📥 ${ar ? 'تصدير Excel' : 'Exports'}</button>
        </div>
      </div>
    </div>

    ${renderDashboardIntegratedHubStrip(ar)}

    <div class="card" style="margin-bottom:14px;">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;flex-wrap:wrap;gap:8px;">
        <div>
          <h3 class="clickable-schedule-title" onclick="openOfficialWorkbookSheet('accounting','pnl')" style="font-size:14px;">📗 ${ar ? 'شيت ملخص الأداء المالي حسب الفترة والفروع (اضغط على أي رقم لفتح الدفتر التفصيلي)' : 'Period-by-Period Financial Summary Sheet (Click Any Cell to Open Detailed Ledger)'} <span class="ledger-open-hint">📒 P&amp;L</span></h3>
        </div>
        <div style="display:flex;gap:6px;flex-wrap:wrap;">
          <button type="button" class="btn btn-primary" style="padding:5px 10px;font-size:11.5px;" onclick="navigateErpTab('monthly_reports')">📑 ${ar ? 'حزمة التقارير الختامية' : 'Monthly Reports Pack'}</button>
          <a class="btn btn-emerald" href="${exportUrl('pnl', 'xlsx')}">⬇ P&amp;L .xlsx</a>
          <a class="btn" href="${exportUrl('cashflow', 'xlsx')}">⬇ Cash Flow .xlsx</a>
        </div>
      </div>
      <div class="res-sheet-wrap">
        <table class="res-sheet-table" style="min-width:740px;">
          <thead>
            <tr>
              <th>${ar ? 'الفترة / الشهر' : 'Period'}</th>
              <th class="grp-inc">${ar ? 'إجمالي الإيرادات (EGP)' : 'Revenue (EGP)'}</th>
              <th class="grp-exp">${ar ? 'إجمالي المصروفات (EGP)' : 'Expenses (EGP)'}</th>
              <th class="grp-cyr">${ar ? 'ربح فرع سيرين (Cyrene)' : 'Cyrene Profit'}</th>
              <th class="grp-jet">${ar ? 'ربح السقالة (Travco Jetty)' : 'Travco Jetty Profit'}</th>
              <th class="grp-bal">${ar ? 'صافي الربح الموحد (EGP)' : 'Consolidated Net Profit'}</th>
              <th>${ar ? 'فتح الشيت / التقرير' : 'Open Sheet / Pack'}</th>
            </tr>
          </thead>
          <tbody>
            ${series.map((r) => {
              const pk = String(r.period_key || '');
              const isDayKey = /^\d{4}-\d{2}-\d{2}$/.test(pk);
              const moTarget = /^\d{4}-\d{2}$/.test(pk) ? pk : (isDayKey ? pk.slice(0, 7) : activeMo);
              return `
                <tr class="clickable-report-row" onclick="drillDownDashboardPeriod('${esc(pk)}', 'daily_rev')">
                  <td class="c-center" style="font-weight:900;color:var(--cyan);text-decoration:underline;">${esc(pk)}</td>
                  <td class="c-num pos dash-cell-link" onclick="event.stopPropagation();drillDownDashboardPeriod('${esc(moTarget)}', 'rev_ledger')" title="${ar ? 'افتح دفتر الإيرادات اليومية' : 'Open Daily Revenue Ledger'}">${fmt(r.revenue_egp)}</td>
                  <td class="c-num neg dash-cell-link" onclick="event.stopPropagation();drillDownDashboardPeriod('${esc(moTarget)}', 'expenses')" title="${ar ? 'افتح شيت أذون الصرف والمصروفات' : 'Open Expense Vouchers Sheet'}">${fmt(r.expense_egp)}</td>
                  <td class="c-num dash-cell-link" onclick="event.stopPropagation();drillDownDashboardPeriod('${esc(moTarget)}', 'pnl_branch', 'CYRENE')" title="${ar ? 'افتح دفتر أرباح وخسائر فرع سيرين' : 'Open Cyrene Branch P&L Ledger'}">${fmt(r.cyrene_profit_egp)}</td>
                  <td class="c-num dash-cell-link" onclick="event.stopPropagation();drillDownDashboardPeriod('${esc(moTarget)}', 'pnl_branch', 'TRAVCO_JETTY')" title="${ar ? 'افتح دفتر أرباح وخسائر السقالة' : 'Open Travco Jetty P&L Ledger'}">${fmt(r.jetty_profit_egp)}</td>
                  <td class="c-num ${r.net_profit_egp >= 0 ? 'pos' : 'neg'} dash-cell-link" onclick="event.stopPropagation();drillDownDashboardPeriod('${esc(moTarget)}', 'pnl')"><b>${fmt(r.net_profit_egp)}</b></td>
                  <td class="c-center" onclick="event.stopPropagation();" style="display:flex;gap:4px;justify-content:center;flex-wrap:wrap;">
                    <button type="button" class="btn btn-emerald" style="padding:3px 8px;font-size:11px;" onclick="drillDownDashboardPeriod('${esc(pk)}', 'daily_rev')">📗 ${isDayKey ? (ar ? 'حجوزات اليوم' : 'Day Trips') : (ar ? 'شيتات الشهر' : 'Sheets')}</button>
                    <button type="button" class="btn" style="padding:3px 7px;font-size:11px;" onclick="openFullMonthReservationSheet('${esc(moTarget)}')">🎫 ${ar ? 'حجوزات' : 'Trips'}</button>
                  </td>
                </tr>
              `;
            }).join('')}
          </tbody>
          <tfoot>
            <tr>
              <td class="c-center">${ar ? 'الإجمالي الكلي' : 'GRAND TOTAL'} (${series.length})</td>
              <td class="c-num pos dash-cell-link" onclick="openOfficialWorkbookSheet('accounting','daily_rev')">${fmt(sumRev)}</td>
              <td class="c-num neg dash-cell-link" onclick="openOfficialWorkbookSheet('accounting','expenses')">${fmt(sumExp)}</td>
              <td class="c-num dash-cell-link" onclick="drillDownDashboardPeriod('${esc(activeMo)}', 'pnl_branch', 'CYRENE')">${fmt(sumCyr)}</td>
              <td class="c-num dash-cell-link" onclick="drillDownDashboardPeriod('${esc(activeMo)}', 'pnl_branch', 'TRAVCO_JETTY')">${fmt(sumJet)}</td>
              <td class="c-num ${sumNet >= 0 ? 'pos' : 'neg'} dash-cell-link" onclick="openOfficialWorkbookSheet('accounting','pnl')">${fmt(sumNet)}</td>
              <td class="c-center"><button type="button" class="btn btn-primary" style="padding:3px 8px;font-size:11px;" onclick="navigateErpTab('monthly_reports')">📑 ${ar ? 'التقارير' : 'Pack'}</button></td>
            </tr>
          </tfoot>
        </table>
      </div>
    </div>

    <div class="card" style="margin-bottom:14px;">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:8px;">
        <h3 style="font-size:14px;margin:0;">📈 ${ar ? 'منحنى اتجاه الإيرادات والمصروفات وصافي الربح (اضغط على أي عمود لفتح تفاصيل الفترة)' : 'Interactive Performance Trend — Click Any Bar to Open Period Sheets'} (${STATE.horizon.toUpperCase()})</h3>
        <div id="trendChartHoverHint" style="font-size:11.5px;font-weight:800;color:var(--cyan);">
          ${ar ? '👆 مرر أو اضغط على أي فترة في الرسم البياني لفتح الشيت مباشرة' : '👆 Hover or click any bar to drill into that period'}
        </div>
      </div>
      <canvas id="trendCanvas" height="230" style="width:100%;height:230px;display:block;cursor:pointer;"></canvas>
    </div>

    ${renderOwnerSellerCommandCenter(ar)}
  `;
}

function drawTrendChart() {
  const c = document.getElementById('trendCanvas');
  if (!c || !STATE.bi) return;
  const data = STATE.bi.trend_series || [];
  if (!data.length) return;
  const dpr = window.devicePixelRatio || 1;
  const w = c.clientWidth || 760;
  const h = 230;
  c.width = w * dpr;
  c.height = h * dpr;
  const padL = 58, padR = 18, padT = 18, padB = 34;
  const plotW = w - padL - padR;
  const plotH = h - padT - padB;
  const step = plotW / Math.max(1, data.length);

  const pickIndexFromEvent = (ev) => {
    if (!c.getBoundingClientRect) return -1;
    const rect = c.getBoundingClientRect();
    const x = ev.clientX - rect.left;
    if (x < padL || x > w - padR) return -1;
    const idx = Math.floor((x - padL) / Math.max(1, step));
    return idx >= 0 && idx < data.length ? idx : -1;
  };
  c.onmousemove = (ev) => {
    const idx = pickIndexFromEvent(ev);
    const hint = document.getElementById('trendChartHoverHint');
    if (!hint || idx < 0) return;
    const d = data[idx];
    const ar = STATE.lang === 'ar';
    hint.innerHTML = `📅 <b>${esc(d.period_key)}</b> • ${ar ? 'الإيراد:' : 'Rev:'} <b class="pos">${fmt(d.revenue_egp)}</b> • ${ar ? 'المصروف:' : 'Exp:'} <b style="color:#fcd34d;">${fmt(d.expense_egp)}</b> • ${ar ? 'الصافي:' : 'Net:'} <b>${fmt(d.net_profit_egp)} EGP</b> — <span style="text-decoration:underline;">${ar ? 'اضغط للفتح ↗' : 'Click to open ↗'}</span>`;
  };
  c.onclick = (ev) => {
    const idx = pickIndexFromEvent(ev);
    if (idx >= 0 && data[idx] && data[idx].period_key) {
      drillDownDashboardPeriod(data[idx].period_key, 'daily_rev');
    }
  };

  const ctx = c.getContext && c.getContext('2d');
  if (!ctx || typeof ctx.scale !== 'function') return;
  ctx.scale(dpr, dpr);
  ctx.clearRect(0, 0, w, h);

  const vals = data.flatMap((d) => [Number(d.revenue_egp || 0), Number(d.expense_egp || 0), Number(d.net_profit_egp || 0)]);
  const maxV = Math.max(1, ...vals);
  const minV = Math.min(0, ...vals);
  const yOf = (v) => padT + plotH - ((v - minV) / (maxV - minV || 1)) * plotH;

  ctx.strokeStyle = 'rgba(148,163,184,0.16)';
  ctx.fillStyle = '#94a3b8';
  ctx.font = '10px system-ui';
  for (let i = 0; i <= 4; i++) {
    const gv = minV + ((maxV - minV) * i) / 4;
    const gy = yOf(gv);
    ctx.beginPath(); ctx.moveTo(padL, gy); ctx.lineTo(w - padR, gy); ctx.stroke();
    ctx.fillText((gv / 1e6).toFixed(1) + 'M', 6, gy + 3);
  }

  const bw = Math.max(4, Math.min(22, step * 0.32));
  data.forEach((d, idx) => {
    const cx = padL + idx * step + step * 0.5;
    const y0 = yOf(0);
    const yr = yOf(Number(d.revenue_egp || 0));
    const ye = yOf(Number(d.expense_egp || 0));
    ctx.fillStyle = 'rgba(0, 210, 255, 0.75)';
    ctx.fillRect(cx - bw - 1, Math.min(y0, yr), bw, Math.abs(y0 - yr));
    ctx.fillStyle = 'rgba(245, 158, 11, 0.68)';
    ctx.fillRect(cx + 1, Math.min(y0, ye), bw, Math.abs(y0 - ye));
    if (data.length <= 18 || idx % Math.ceil(data.length / 12) === 0) {
      ctx.fillStyle = '#94a3b8';
      ctx.fillText(String(d.period_key).slice(-5), cx - 14, h - 10);
    }
  });

  ctx.strokeStyle = '#10b981';
  ctx.lineWidth = 2.5;
  ctx.beginPath();
  data.forEach((d, idx) => {
    const cx = padL + idx * step + step * 0.5;
    const yn = yOf(Number(d.net_profit_egp || 0));
    if (idx === 0) ctx.moveTo(cx, yn); else ctx.lineTo(cx, yn);
  });
  ctx.stroke();
}

function renderExportsHub(ar) {
  const reports = [
    { key: 'monthly_pack', icon: '📑', title: ar ? 'حزمة التقارير الشهرية الختامية (14 شيت مطابق للإدارة)' : 'Monthly Management Closing Pack (14-Sheet Workbook)', openTab: 'monthly_reports', desc: ar ? 'مطابق تماماً لتقارير الإدارة الشهرية (أكتوبر 2026): الإيرادات، العمولات، P&L الموحد، الخزينة، المرتبات، السوبر ماركت، الشركاء، البنوك والأرصدة المفتوحة' : 'Complete 14-tab monthly closing workbook: Daily Cash, Seller Commissions, Branch & Consolidated P&L, Cashbox, Payroll, Supermarket, Charters, Partners, Masked Banks & Open Balances' },
    { key: 'seller_commissions', icon: '💰', title: ar ? 'كشف حساب عمولات المناديب وحجوزات QR' : 'Seller Commissions & QR Attribution Ledger', openTab: 'seller_wallet', desc: ar ? 'عمولات 10% داخل الشيت + 10% موقع QR + 25% صافي ربح خارجي لكل مندوب' : '10% In-Sheet, 10% Website QR & 25% Net Outside commission ledger + payroll reconciliation' },
    { key: 'res_accounting_2026', icon: '🔗', title: ar ? 'ربط حجوزات مايو–نوفمبر 2026 بالحسابات والقيود' : 'May–Nov 2026 Reservations-to-Accounting & GL Pack', openTab: 'vouchers_ops', desc: ar ? 'مطابقة الـ 7 شهور الفعلية + قيود يومية مزدوجة متوازنة + طاقم البحر' : '7-month audit bridge + all executed rows + balanced GL journals + Crew' },
    { key: 'pnl', icon: '📊', title: ar ? 'قائمة الأرباح والخسائر المستمرة (18 شهر)' : 'Continuous 18-Month Profit & Loss (Jun 25–Nov 26)', openSheet: 'pnl', desc: ar ? 'ملخص الفروع + كافة بنود الإيراد والمصروف النقدي والمستحق' : 'Period summary + all Cash & Accrued P&L lines through Nov 2026' },
    { key: 'cashflow', icon: '💵', title: ar ? 'التدفقات النقدية وإذون الصرف' : 'Multi-Currency Cash Flow & Expenses', openSheet: 'cashbox', desc: ar ? 'حركة الخزينة اليومية (LE/$/€/£/VISA) + إذون الصرف' : 'Daily multi-currency cashbox + expense vouchers' },
    { key: 'best_sellers', icon: '🏆', title: ar ? 'الأعلى مبيعاً في الشهر والفترة' : 'Best Sellers of the Month / Period', openTab: 'profitability', desc: ar ? 'ترتيب مناديب المبيعات والشركات والجنسيات وأعلى 100 فندق' : 'Hotel Desk Sellers vs B2B Agencies, Nationalities & Top 100 Hotels' },
    { key: 'profitable_trips', icon: '🤿', title: ar ? 'أكثر الرحلات والكورسات ربحية' : 'Most Profitable Trips, Tours & Courses', openTab: 'profitability', desc: ar ? 'الإيراد الفعلي مقابل التكلفة المباشرة وصافي هامش الربح %' : 'Revenue vs Direct COGS, Net Margin EGP & Margin % per activity' },
    { key: 'profitable_boats', icon: '🛥️', title: ar ? 'ربحية المراكب وعمرة الازق والأصول' : 'Most Profitable Boats, Drydock & Assets', openSheet: 'boats', desc: ar ? 'أوشينو، عمر 4، نزار، سحس، الاسبيد + رحلات المراكب حتى نوفمبر 2026' : 'Fleet ROI + daily boat trips through Nov 2026 + Drydock + 119 Gear tags' },
    { key: 'full_data_pack', icon: '🗂️', title: ar ? 'سجل الحجوزات الكامل والعملاء والمرتبات' : 'Full Row-Level Reservations, AR/AP & Payroll', openTab: 'accounts_hub', desc: ar ? 'حجوزات مربوطة بالحسابات + عملاء وموردين + سجل مرتبات' : 'GL-linked reservations + AR/AP accounts + payroll records' },
    { key: 'team_profiles', icon: '👥', title: ar ? 'دليل ملفات وصور وأرقام وإيميلات فريق العمل' : 'Team User Profiles, Phones & Emails Directory', openTab: 'team_profiles', desc: ar ? 'بيانات وصور وأرقام واتساب وإيميلات وصلاحيات الـ 34 مستخدم' : 'Complete 34-user profile sheet with phones, emails, QR slugs & RBAC scopes' }
  ];
  return `
    ${renderHorizonBar(ar)}
    <div class="card">
      <h3 style="font-size:16px;margin-bottom:6px;">${ar ? 'مركز تصدير الشيتات والتقارير التنفيذية بضغطة واحدة' : '1-Click Executive & Row-Level Sheet Exports (.xlsx & .csv)'}</h3>
      <p style="font-size:12px;color:var(--muted);">
        ${ar ? 'اختر الفترة الزمنية من الأعلى ثم اضغط لفتح الشيت داخل التطبيق أو تحميل ملف Excel متعدد التبويبات أو CSV.' : 'Filter by Horizon, Year, or Month above, then open live inside the app or download Microsoft Excel (.xlsx) / UTF-8 CSV.'}
      </p>
      <div class="export-grid">
        ${reports.map((r) => `
          <div class="export-item">
            <div>
              <div style="font-size:14px;font-weight:800;cursor:pointer;color:var(--cyan);" onclick="${r.openSheet ? `openOfficialWorkbookSheet('accounting','${r.openSheet}')` : `navigateErpTab('${r.openTab || 'exec_bi'}')`}">${r.icon} ${esc(r.title)} ↗</div>
              <div style="font-size:11px;color:var(--muted);margin-top:4px;">${esc(r.desc)}</div>
            </div>
            <div style="display:flex;gap:6px;margin-top:6px;flex-wrap:wrap;">
              <button type="button" class="btn btn-primary" style="justify-content:center;" onclick="${r.openSheet ? `openOfficialWorkbookSheet('accounting','${r.openSheet}')` : `navigateErpTab('${r.openTab || 'exec_bi'}')`}">👁️ ${ar ? 'فتح بالتطبيق' : 'Open'}</button>
              <a class="btn btn-emerald" style="flex:1;justify-content:center;" href="${exportUrl(r.key, 'xlsx')}">⬇ Excel (.xlsx)</a>
              <a class="btn" style="justify-content:center;" href="${exportUrl(r.key, 'csv')}">⬇ CSV</a>
            </div>
          </div>
        `).join('')}
      </div>
    </div>
  `;
}

function renderProfitabilityTab(ar) {
  const trips = STATE.bi.profitable_trips || [];
  const sellers = STATE.bi.best_sellers || [];
  const boats = STATE.bi.fleet_assets || [];
  const nats = STATE.bi.top_nationalities || [];
  const activeMo = (STATE.workbookData && STATE.workbookData.active_month) || STATE.wbMonth || '2026-10';
  return `
    ${renderHorizonBar(ar)}
    <div class="grid grid-2" style="margin-bottom:14px;">
      <div class="card">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;gap:6px;flex-wrap:wrap;">
          <h3 class="clickable-schedule-title" onclick="navigateErpTab('suppliers_costs_hub')" style="font-size:14px;">🤿 ${ar ? 'أكثر الرحلات والأنشطة ربحية (اضغط لعرض حجوزاتها)' : 'Most Profitable Trips, Tours & Courses (Click Any Trip)'} <span class="ledger-open-hint">🏭 ${ar ? 'التكاليف' : 'Costs'}</span></h3>
          <a class="btn btn-emerald" href="${exportUrl('profitable_trips', 'xlsx')}">⬇ .xlsx</a>
        </div>
        <div class="table-wrap">
          <table>
            <thead><tr><th>Activity</th><th>Revenue (EGP)</th><th>COGS</th><th>Net Margin</th><th>Margin %</th></tr></thead>
            <tbody>
              ${trips.map((t) => {
                const tripQ = String(t.name_en || t.name_ar || '').split('(')[0].trim();
                return `
                <tr class="clickable-report-row" onclick="drillDownToReservations({q:'${esc(tripQ)}', labelEn:'Activity: ${esc(t.name_en)}', labelAr:'رحلات نشاط: ${esc(t.name_ar || t.name_en)}'})">
                  <td><b style="color:var(--cyan);text-decoration:underline;">${esc(ar ? t.name_ar : t.name_en)}</b></td>
                  <td class="num">${fmt(t.revenue_egp)}</td>
                  <td class="num dash-cell-link" onclick="event.stopPropagation();STATE.suppliersSearch='${esc(tripQ)}';STATE.suppliersHub=null;navigateErpTab('suppliers_costs_hub')">${fmt(t.direct_cogs_egp)}</td>
                  <td class="num pos">${fmt(t.net_margin_egp)}</td>
                  <td class="num"><span class="pill">${t.margin_pct}%</span></td>
                </tr>
                `;
              }).join('')}
            </tbody>
          </table>
        </div>
      </div>

      <div class="card">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;gap:6px;flex-wrap:wrap;">
          <h3 class="clickable-schedule-title" onclick="navigateErpTab('accounts_hub')" style="font-size:14px;">🏆 ${ar ? 'الأعلى مبيعاً (اضغط لفتح كشف المندوب أو الشركة)' : 'Best Sellers (Click Any Sales Rep or B2B Agency)'} <span class="ledger-open-hint">📒 360°</span></h3>
          <a class="btn btn-emerald" href="${exportUrl('best_sellers', 'xlsx')}">⬇ .xlsx</a>
        </div>
        <div class="table-wrap">
          <table>
            <thead><tr><th>Seller / Rep</th><th>Vouchers</th><th>PAX</th><th>Est. Revenue</th><th>Est. Margin</th></tr></thead>
            <tbody>
              ${sellers.map((s) => `
                <tr class="clickable-report-row" onclick="openSellerOrAgencyFromDashboard('${esc(s.seller_name)}')">
                  <td><b style="color:var(--cyan);text-decoration:underline;">${esc(s.seller_name)}</b></td>
                  <td class="num dash-cell-link" onclick="event.stopPropagation();drillDownToReservations({seller:'${esc(s.seller_name)}', labelEn:'Bookings by ${esc(s.seller_name)}', labelAr:'حجوزات: ${esc(s.seller_name)}'})">${fmt(s.vouchers)}</td>
                  <td class="num">${fmt(s.pax)}</td>
                  <td class="num">${fmt(s.est_revenue_egp)}</td>
                  <td class="num pos">${fmt(s.est_profit_egp)}</td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <div class="grid grid-2">
      <div class="card">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;gap:6px;flex-wrap:wrap;">
          <h3 class="clickable-schedule-title" onclick="openOfficialWorkbookSheet('accounting','boats')" style="font-size:14px;">🛥️ ${ar ? 'ربحية المراكب والاسبيد وعمرة الازق (اضغط لفتح دفتر المركب)' : 'Boats, Speedboats & Drydock Performance (Click Boat Ledger)'} <span class="ledger-open-hint">🛥️</span></h3>
          <a class="btn btn-emerald" href="${exportUrl('profitable_boats', 'xlsx')}">⬇ .xlsx</a>
        </div>
        <div class="table-wrap">
          <table>
            <thead><tr><th>Asset</th><th>Trips</th><th>PAX</th><th>Direct Cost</th><th>Operating Margin</th><th>Drydock CapEx</th></tr></thead>
            <tbody>
              ${boats.map((b) => {
                const vCode = String(b.code || b.vessel_code || b.name_en || '').replace(/^M\/Y\s+/i, '').trim().toUpperCase().replace(/\s+/g, '_');
                return `
                <tr class="clickable-report-row" onclick="openExecutorLedgerModal('${esc(vCode)}', '${esc(activeMo)}')">
                  <td><b style="color:var(--cyan);text-decoration:underline;">${esc(ar ? b.name_ar : b.name_en)}</b><br><span style="font-size:10px;color:var(--muted);">${esc(b.ownership_structure)}</span></td>
                  <td class="num">${fmt(b.sea_days)}</td>
                  <td class="num">${fmt(b.total_pax)}</td>
                  <td class="num">${fmt(b.direct_trip_cost_egp)}</td>
                  <td class="num ${b.operating_margin_egp >= 0 ? 'pos' : 'neg'}">${fmt(b.operating_margin_egp)}</td>
                  <td class="num">${fmt(b.drydock_capex_total_egp)}</td>
                </tr>
                `;
              }).join('')}
            </tbody>
          </table>
        </div>
      </div>

      <div class="card">
        <h3 class="clickable-schedule-title" onclick="openNationalityReportModal('ALL')" style="font-size:14px;margin-bottom:10px;">🌍 ${ar ? 'أعلى جنسيات الضيوف (اضغط لعرض حجوزات الجنسية)' : 'Top Guest Source Nationalities (Click Any Nationality)'} <span class="ledger-open-hint">📊 ${ar ? 'تقرير الجنسيات' : 'Report'}</span></h3>
        <div class="table-wrap">
          <table>
            <thead><tr><th>Nationality</th><th>Vouchers</th><th>Total PAX</th><th>Est. Revenue (EGP)</th></tr></thead>
            <tbody>
              ${nats.map((n) => `
                <tr class="clickable-report-row" onclick="drillDownToReservations({q:'${esc(n.nationality)}', labelEn:'Guest Nationality: ${esc(n.nationality)}', labelAr:'حجوزات جنسية: ${esc(n.nationality)}'})">
                  <td><b style="color:var(--cyan);text-decoration:underline;">${esc(n.nationality)}</b></td>
                  <td class="num">${fmt(n.vouchers)}</td>
                  <td class="num">${fmt(n.pax)}</td>
                  <td class="num">${fmt(n.est_revenue_egp)}</td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
      </div>
    </div>
  `;
}

function renderPartnerFleet(ar) {
  const ws = STATE.ws || {};
  const vessels = ws.partner_vessels || [];
  const trips = ws.partner_trips || [];
  const drydock = ws.partner_drydock || [];
  return `
    <div class="card" style="margin-bottom:14px;">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
        <h3 style="font-size:15px;">🛥️ ${ar ? 'مراكب الشراكة وحصص القيراط المخصصة لك فقط' : 'Your Scoped Partner Vessels & Qirat Equity'}</h3>
        <a class="btn btn-emerald" href="${exportUrl('profitable_boats', 'xlsx')}">⬇ Export My Vessels .xlsx</a>
      </div>
      <div class="grid grid-3">
        ${vessels.map((v) => `
          <div class="card" style="background:rgba(6,21,38,0.7);">
            <div style="font-weight:800;font-size:15px;">${esc(ar ? v.name_ar : v.name_en)}</div>
            <div style="font-size:11px;color:var(--cyan);margin:4px 0;">${esc(v.ownership_structure)}</div>
            <div style="font-size:12px;">Monthly Fixed Charter: <b>${fmt(v.monthly_fixed_rent_egp)} EGP</b></div>
            <div style="font-size:12px;margin-top:4px;">2026 Drydock Total: <b>${fmt(v.drydock_capex_total_egp)} EGP</b></div>
            <div style="font-size:12px;color:var(--amber);">Partner Drydock Share: <b>${fmt(v.drydock_partner_share_egp)} EGP</b></div>
          </div>
        `).join('')}
      </div>
    </div>
    <div class="grid grid-2">
      <div class="card">
        <h3 style="font-size:14px;margin-bottom:8px;">📅 Recent Daily Vessel Trips</h3>
        <div class="table-wrap">
          <table>
            <thead><tr><th>Date</th><th>Vessel</th><th>PAX</th><th>Launch + Catering</th></tr></thead>
            <tbody>
              ${trips.slice(0, 30).map((t) => `
                <tr><td>${esc(t.trip_date)}</td><td>${esc(t.vessel_code)}</td><td class="num">${fmt(t.total_pax)}</td><td class="num">${fmt(t.total_direct_cost_egp)} EGP</td></tr>
              `).join('')}
            </tbody>
          </table>
        </div>
      </div>
      <div class="card">
        <h3 style="font-size:14px;margin-bottom:8px;">🔧 Shipyard Drydock Overhaul Lines (الازق)</h3>
        <div class="table-wrap">
          <table>
            <thead><tr><th>Date</th><th>Vessel</th><th>Description</th><th>Total EGP</th><th>Partner Share</th></tr></thead>
            <tbody>
              ${drydock.slice(0, 30).map((d) => `
                <tr><td>${esc(d.tx_date)}</td><td>${esc(d.vessel_code)}</td><td>${esc(d.item_description)}</td><td class="num">${fmt(d.total_egp)}</td><td class="num">${fmt(d.partner_share_egp)}</td></tr>
              `).join('')}
            </tbody>
          </table>
        </div>
      </div>
    </div>
  `;
}

function fmtSheetNum(n, cls = 'c-num', prefix = '', dec = 0) {
  const v = Number(n || 0);
  if (!Number.isFinite(v) || Math.abs(v) < 0.005) {
    return `<td class="c-zero">·</td>`;
  }
  return `<td class="${cls}">${prefix}${fmt(v, dec)}</td>`;
}

function renderAccWorkbookTabsBar(ar, positionCls = 'top-attached') {
  const cur = STATE.accSheetTab || 'all';
  const wb = STATE.workbookData || {};
  const pendCnt = Number((wb.cashbox_sheet && wb.cashbox_sheet.unverified_deposits && wb.cashbox_sheet.unverified_deposits.pending_count) || 0);
  const tabs = [
    ['all',       '🗂️', ar ? 'ملخص المحاسب الشامل' : 'All Sheets Summary'],
    ['daily_rev', '💵', ar ? 'اجمالى الايراد (سيرين + السقالة)' : 'Daily Revenue (Cyrene + Jetty)'],
    ['cashbox',   '🏦', (ar ? 'الخزينة والعُهد' : 'Cashbox & Safe') + (pendCnt > 0 ? ` (${pendCnt})` : '')],
    ['expenses',  '🧾', ar ? 'أذون الصرف والمصروفات' : 'Expense Vouchers (اذن صرف)'],
    ['pnl',       '📊', ar ? 'أرباح وخسائر ACC' : 'Branch & Consolidated P&L'],
    ['ar_ap',     '🤝', ar ? 'العملاء والموردين والارصده' : 'AR Clients, AP & Balances'],
    ['boats',     '🛥️', ar ? 'حسابات المراكب والازق' : 'Boats & Partner Statements'],
    ['payroll',   '👥', ar ? 'المرتبات والعمولات (SALERY)' : 'Staff Payroll (SALERY)']
  ];
  return `
    <div class="excel-tabs-bar ${positionCls}">
      ${tabs.map(([id, ico, lbl]) => `
        <button type="button" class="excel-sheet-tab ${cur === id ? 'active' : ''}" onclick="STATE.accSheetTab='${id}';ensureWorkbookSheetsLoaded();renderApp();">
          <span>${ico}</span><span>${esc(lbl)}</span>
        </button>
      `).join('')}
    </div>
  `;
}

function renderPendingDepositVerificationCard(ar, unvObj) {
  if (!unvObj || !hasPerm('gl.view_all_ledgers', 'safe.record_tx', 'bi.view_executive')) return '';
  const pRows = unvObj.pending_rows || [];
  const recRows = unvObj.recent_receipts || [];
  if (!pRows.length && !recRows.length) return '';
  return `
    <div class="card" style="margin-bottom:12px;border-color:${pRows.length ? 'rgba(245,158,11,0.55)' : 'rgba(16,185,129,0.4)'};">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:8px;">
        <h3 style="font-size:14px;color:${pRows.length ? '#fde68a' : '#6ee7b7'};">
          ${pRows.length
            ? `⚠️ ${ar ? `مبالغ عربون/مدفوع معلنة بانتظار إيصال استلام الخزينة (${pRows.length} حجز — ${fmt(unvObj.pending_total_egp)} ج.م)` : `Claimed Paid Deposits Pending Accountant Treasury Receipt (${pRows.length} — ${fmt(unvObj.pending_total_egp)} EGP)`}`
            : `✅ ${ar ? 'سجل إيصالات استلام العربون المعتمدة بالخزينة (#TR-...)' : 'Verified Treasury Deposit Receipts Log (#TR-...)'}`}
        </h3>
        ${recRows.length ? `<span class="pill" style="color:#6ee7b7;border-color:rgba(16,185,129,0.45);">🧾 ${recRows.length} ${ar ? 'إيصال معتمد' : 'Verified Receipts'}</span>` : ''}
      </div>
      ${pRows.length ? `
        <div class="res-sheet-wrap" style="margin-bottom:${recRows.length ? '10px' : '0'};">
          <table class="res-sheet-table" style="min-width:820px;">
            <thead>
              <tr>
                <th>Vou</th><th>${ar ? 'التاريخ' : 'Date'}</th><th>${ar ? 'الضيف / الفندق' : 'Guest / Hotel'}</th>
                <th>${ar ? 'الرحلة' : 'Trip'}</th><th>${ar ? 'البائع / القناة' : 'Seller'}</th>
                <th class="grp-bal">${ar ? 'العربون المعلن (بدون إيصال)' : 'Claimed Deposit'}</th>
                <th>${ar ? 'إجمالي الفوتشر' : 'Total EGP'}</th><th>${ar ? 'اعتماد الخزينة' : 'Treasury Action'}</th>
              </tr>
            </thead>
            <tbody>
              ${pRows.slice(0, 20).map((r) => `
                <tr class="res-row-awaiting">
                  <td class="c-center" style="font-weight:900;color:var(--cyan);">${esc(r.voucher_no)}</td>
                  <td class="c-center">${esc(r.trip_date)}</td>
                  <td><b>${esc(r.guest_name || r.divers_names || '—')}</b> ${r.hotel_name ? `• ${esc(r.hotel_name)}` : ''}</td>
                  <td>${esc(r.trip_name || '—')}</td>
                  <td class="c-center">${esc(r.sales_rep || '—')}</td>
                  <td class="c-num" style="color:#fbbf24;font-weight:900;">⚠️ ${fmt(r.claimed_egp || r.paid_egp_equiv)} LE</td>
                  <td class="c-num">${fmt(r.gross_amount_egp)} LE</td>
                  <td class="c-center">
                    <button type="button" class="btn btn-amber" style="padding:4px 9px;font-size:11px;font-weight:900;" onclick="openVerifyDepositModal(${Number(r.id)})">
                      🧾 ${ar ? 'إصدار إيصال استلام أو رفض' : 'Verify Receipt / Reject'}
                    </button>
                  </td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
      ` : ''}
      ${recRows.length ? `
        <div style="font-size:11.5px;color:var(--muted);display:flex;gap:6px;flex-wrap:wrap;align-items:center;">
          <b>🧾 ${ar ? 'آخر إيصالات الخزينة المعتمدة:' : 'Latest Verified Safe Receipts:'}</b>
          ${recRows.slice(0, 6).map((rc) => `
            <span class="pill" style="color:#6ee7b7;border-color:rgba(16,185,129,0.4);">
              ${esc(rc.receipt_no)} • Vou ${esc(rc.voucher_no)} • ${fmt(rc.amount_egp_equiv)} LE (${esc(rc.safe_code)})
            </span>
          `).join('')}
        </div>
      ` : ''}
    </div>
  `;
}

// =========================================================================
// ERP v3.16 — Universal Standardized Per-Date Grouping & Collapse / Expand
// Used across Expense Vouchers (اذن صرف), TRANSFIR, RESERV, Boat Trips,
// Executor Ledgers, Supplier Invoices, B2B Client Invoices, and Report Ledgers!
// =========================================================================
function groupRowsByDate(rows, dateField = 'trip_date') {
  const groups = [];
  const idxMap = {};
  (rows || []).forEach((r) => {
    const dt = String((r && r[dateField]) || 'UNSPECIFIED').trim() || 'UNSPECIFIED';
    if (idxMap[dt] === undefined) {
      idxMap[dt] = groups.length;
      groups.push({ date: dt, rows: [] });
    }
    groups[idxMap[dt]].rows.push(r);
  });
  return groups;
}

function isUniversalSheetDateCollapsed(scopeKey, dateIso) {
  return Boolean(STATE.collapsedSheetDates && STATE.collapsedSheetDates[`${scopeKey}:${dateIso}`]);
}

function toggleUniversalSheetDateCollapse(scopeKey, dateIso) {
  if (!scopeKey || !dateIso) return;
  if (!STATE.collapsedSheetDates) STATE.collapsedSheetDates = {};
  const key = `${scopeKey}:${dateIso}`;
  const nextCollapsed = !STATE.collapsedSheetDates[key];
  STATE.collapsedSheetDates[key] = nextCollapsed;

  const domRows = typeof document.querySelectorAll === 'function'
    ? document.querySelectorAll(`[data-u-day-row="${key}"]`)
    : [];
  if (domRows.length > 0) {
    domRows.forEach((el) => { el.style.display = nextCollapsed ? 'none' : ''; });
    const btn = document.getElementById(`u-collapse-btn-${scopeKey}-${dateIso}`);
    if (btn) {
      const cnt = btn.getAttribute('data-cnt') || String(domRows.length);
      const ar = STATE.lang === 'ar';
      btn.innerHTML = nextCollapsed
        ? `▶ ${ar ? `عرض (${cnt})` : `Expand (${cnt})`}`
        : `▼ ${ar ? 'طي اليوم' : 'Collapse'}`;
    }
    return;
  }
  renderApp();
}

function collapseAllUniversalSheetDates(scopeKey, shouldCollapse, datesCsv = '') {
  if (!STATE.collapsedSheetDates) STATE.collapsedSheetDates = {};
  const dates = String(datesCsv || '').split(',').map((s) => s.trim()).filter(Boolean);
  dates.forEach((d) => {
    const key = `${scopeKey}:${d}`;
    STATE.collapsedSheetDates[key] = Boolean(shouldCollapse);
    const domRows = typeof document.querySelectorAll === 'function'
      ? document.querySelectorAll(`[data-u-day-row="${key}"]`)
      : [];
    domRows.forEach((el) => { el.style.display = shouldCollapse ? 'none' : ''; });
    const btn = document.getElementById(`u-collapse-btn-${scopeKey}-${d}`);
    if (btn) {
      const cnt = btn.getAttribute('data-cnt') || String(domRows.length);
      const ar = STATE.lang === 'ar';
      btn.innerHTML = shouldCollapse
        ? `▶ ${ar ? `عرض (${cnt})` : `Expand (${cnt})`}`
        : `▼ ${ar ? 'طي اليوم' : 'Collapse'}`;
    }
  });
  if (!dates.length) renderApp();
}

function renderUniversalDateControlsHtml(scopeKey, dateGroups, ar) {
  const groups = dateGroups || [];
  if (!groups.length) return '';
  const datesCsv = groups.map((g) => g.date).join(',');
  return `
    <span style="display:inline-flex;gap:5px;flex-wrap:wrap;align-items:center;">
      <button type="button" class="btn" style="padding:4px 9px;font-size:11px;font-weight:800;" onclick="collapseAllUniversalSheetDates('${esc(scopeKey)}', true, '${esc(datesCsv)}')" title="${ar ? 'طي جميع التواريخ في هذا الشيت' : 'Collapse all dates in this sheet'}">📁 ${ar ? 'طي التواريخ' : 'Collapse Dates'}</button>
      <button type="button" class="btn" style="padding:4px 9px;font-size:11px;font-weight:800;" onclick="collapseAllUniversalSheetDates('${esc(scopeKey)}', false, '${esc(datesCsv)}')" title="${ar ? 'فتح جميع التواريخ في هذا الشيت' : 'Expand all dates in this sheet'}">📂 ${ar ? 'فتح التواريخ' : 'Expand Dates'}</button>
    </span>
  `;
}

function renderUniversalDateBannerTrHtml(scopeKey, dateIso, rowsCount, summaryRightHtml, colSpan, ar) {
  const isCollapsed = isUniversalSheetDateCollapsed(scopeKey, dateIso);
  const todayIso = '<?= gmdate('Y-m-d') ?>';
  const isToday = dateIso === todayIso;
  return `
    <tr class="res-sec-banner ${isToday ? 'is-today-banner' : ''}" style="cursor:pointer;" onclick="toggleUniversalSheetDateCollapse('${esc(scopeKey)}', '${esc(dateIso)}')">
      <td colspan="${Number(colSpan || 10)}">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;">
          <span>
            📅 <b>DATE : ${esc(dateIso)}</b>
            ${isToday ? `<span style="margin-inline-start:6px;padding:1px 7px;border-radius:999px;background:#10b981;color:#041322;font-size:10.5px;font-weight:900;">🟢 ${ar ? 'اليوم' : 'TODAY'}</span>` : ''}
          </span>
          <span style="display:inline-flex;align-items:center;gap:8px;flex-wrap:wrap;">
            <span style="font-size:11px;color:#e0f2fe;">${summaryRightHtml}</span>
            <button type="button" id="u-collapse-btn-${esc(scopeKey)}-${esc(dateIso)}" data-cnt="${Number(rowsCount || 0)}" class="res-date-collapse-btn" onclick="event.stopPropagation();toggleUniversalSheetDateCollapse('${esc(scopeKey)}', '${esc(dateIso)}')">
              ${isCollapsed ? `▶ ${ar ? `عرض (${rowsCount})` : `Expand (${rowsCount})`}` : `▼ ${ar ? 'طي اليوم' : 'Collapse'}`}
            </button>
          </span>
        </div>
      </td>
    </tr>
  `;
}

function renderSheetDailyRevenue(ar, wb) {
  const sheet = wb.daily_revenue_sheet || {};
  const rows  = sheet.rows || [];
  const tot   = sheet.totals || {};
  const mo    = wb.active_month || STATE.wbMonth || '2026-10';
  if (!rows.length) {
    return `<div class="card" style="padding:20px;text-align:center;color:var(--muted);">⏳ ${ar ? `لا توجد صفوف مسجلة في شيت اجمالى الايراد لشهر ${esc(mo)} (اختر شهراً من الشريط العلوي).` : `No daily revenue sheet rows for ${esc(mo)} (select another month above).`}</div>`;
  }
  return `
    <div class="card" style="padding:12px;">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:10px;">
        <div>
          <h3 class="clickable-schedule-title" onclick="openReportScheduleLedgerModal('schedule_1_daily_rev', '${esc(mo)}', 'ALL', 'ALL', '')" style="font-size:15px;color:#6ee7b7;">💵 ${ar ? `شيت اجمالى الايراد اليومي متعدد العملات (فرع سيرين + فرع السقالة) — شهر ${esc(mo)}` : `Daily Multi-Currency Revenue Sheet (Cyrene + Travco Jetty) — ${esc(mo)}`} <span class="ledger-open-hint">📒 ${ar ? 'فتح الدفتر' : 'Open Ledger'}</span></h3>
          <div style="font-size:11.5px;color:var(--muted);">${ar ? 'اضغط على أي تاريخ لفتح دفتر أستاذ اليوم وحجوزاته وتفاصيل النقدية والفيزا:' : 'Click any date row to open that day’s full Revenue & Reservations Ledger:'}</div>
        </div>
        <div style="font-size:12.5px;font-weight:900;color:#34d399;">
          Σ ${ar ? 'إجمالي الشهر:' : 'Month Total:'} ${fmt(tot.combined_total_egp)} EGP (${tot.days_count || rows.length} ${ar ? 'يوم' : 'Days'})
        </div>
      </div>
      <div class="res-sheet-wrap res-freeze-pane">
        <table class="res-sheet-table" style="min-width:1180px;">
          <thead>
            <tr class="res-th-row1">
              <th rowspan="2">${ar ? 'التاريخ' : 'Date'}</th>
              <th rowspan="2">${ar ? 'اليوم' : 'Day'}</th>
              <th rowspan="2">${ar ? 'المعامل $/€/£' : 'FX $/€/£'}</th>
              <th colspan="6" class="grp-cyr">🏨 ${ar ? 'إيراد فرع سيرين (CYRENE REVENUE)' : 'CYRENE BRANCH REVENUE'}</th>
              <th colspan="6" class="grp-jet">⚓ ${ar ? 'إيراد فرع السقالة (TRAVCO JETTY REVENUE)' : 'TRAVCO JETTY REVENUE'}</th>
              <th rowspan="2" class="grp-bal">${ar ? 'الإجمالي اليومي المجمع (EGP)' : 'Combined Daily Total (EGP)'}</th>
            </tr>
            <tr class="res-th-row2">
              <th class="grp-cyr">${ar ? 'مصرى LE' : 'LE'}</th>
              <th class="grp-cyr">$ USD</th>
              <th class="grp-cyr">€ EUR</th>
              <th class="grp-cyr">£ GBP</th>
              <th class="grp-cyr">💳 VISA</th>
              <th class="grp-cyr">${ar ? 'إجمالي سيرين' : 'Cyrene EGP'}</th>
              <th class="grp-jet">${ar ? 'مصرى LE' : 'LE'}</th>
              <th class="grp-jet">$ USD</th>
              <th class="grp-jet">€ EUR</th>
              <th class="grp-jet">£ GBP</th>
              <th class="grp-jet">💳 VISA</th>
              <th class="grp-jet">${ar ? 'إجمالي السقالة' : 'Jetty EGP'}</th>
            </tr>
          </thead>
          <tbody>
            ${rows.map((r) => `
              <tr class="clickable-report-row" onclick="openReportScheduleLedgerModal('schedule_1_daily_rev', '${esc(mo)}', 'ALL', '', '${esc(r.rev_date)}')">
                <td class="c-center" style="font-weight:900;color:var(--cyan);text-decoration:underline;">${esc(r.rev_date)}</td>
                <td class="c-center">${esc(r.weekday_ar || '—')}</td>
                <td class="c-center" style="font-size:10.5px;color:var(--muted);">${fmt(r.fx_usd || 50)}/${fmt(r.fx_eur || 57)}/${fmt(r.fx_gbp || 65)}</td>
                ${fmtSheetNum(r.cyrene_le)}
                ${fmtSheetNum(r.cyrene_usd, 'c-num', '$')}
                ${fmtSheetNum(r.cyrene_eur, 'c-num', '€')}
                ${fmtSheetNum(r.cyrene_gbp, 'c-num', '£')}
                ${fmtSheetNum(r.cyrene_visa)}
                <td class="c-num" style="font-weight:900;color:#93c5fd;">${fmt(r.cyrene_total_egp)}</td>
                ${fmtSheetNum(r.jetty_le)}
                ${fmtSheetNum(r.jetty_usd, 'c-num', '$')}
                ${fmtSheetNum(r.jetty_eur, 'c-num', '€')}
                ${fmtSheetNum(r.jetty_gbp, 'c-num', '£')}
                ${fmtSheetNum(r.jetty_visa)}
                <td class="c-num" style="font-weight:900;color:#6ee7b7;">${fmt(r.jetty_total_egp)}</td>
                <td class="c-num pos" style="font-weight:900;">${fmt(r.combined_total_egp)}</td>
              </tr>
            `).join('')}
          </tbody>
          <tfoot>
            <tr>
              <td colspan="3" class="c-center">${ar ? 'إجمالي الشهر' : 'MONTHLY TOTAL'} (${rows.length} ${ar ? 'يوم' : 'Days'})</td>
              <td class="c-num">${fmt(tot.cyrene_le)}</td>
              <td class="c-num">$${fmt(tot.cyrene_usd)}</td>
              <td class="c-num">€${fmt(tot.cyrene_eur)}</td>
              <td class="c-num">£${fmt(tot.cyrene_gbp)}</td>
              <td class="c-num">${fmt(tot.cyrene_visa)}</td>
              <td class="c-num" style="color:#93c5fd;">${fmt(tot.cyrene_total_egp)}</td>
              <td class="c-num">${fmt(tot.jetty_le)}</td>
              <td class="c-num">$${fmt(tot.jetty_usd)}</td>
              <td class="c-num">€${fmt(tot.jetty_eur)}</td>
              <td class="c-num">£${fmt(tot.jetty_gbp)}</td>
              <td class="c-num">${fmt(tot.jetty_visa)}</td>
              <td class="c-num" style="color:#6ee7b7;">${fmt(tot.jetty_total_egp)}</td>
              <td class="c-num pos">${fmt(tot.combined_total_egp)}</td>
            </tr>
          </tfoot>
        </table>
      </div>
    </div>
  `;
}

function renderSheetCashbox(ar, wb, includeTxForm = true) {
  const ws = STATE.ws || {};
  const cbSheet = (wb && wb.cashbox_sheet) || {};
  const safes   = (cbSheet.safes && cbSheet.safes.length) ? cbSheet.safes : (ws.safes || []);
  const rows    = (cbSheet.rows && cbSheet.rows.length) ? cbSheet.rows : (ws.cashbox_recent || []);
  const tot     = cbSheet.totals || {};
  const unv     = cbSheet.unverified_deposits || null;
  const mo      = (wb && wb.active_month) || STATE.wbMonth || '2026-10';

  return `
    ${renderPendingDepositVerificationCard(ar, unv)}

    <div class="grid grid-3" style="margin-bottom:12px;">
      ${safes.map((s) => `
        <div class="card" style="padding:11px;">
          <div style="display:flex;justify-content:space-between;align-items:center;"><span class="kpi-label">${esc(s.safe_type)}</span><span class="pill">${esc(s.branch_code)}</span></div>
          <div style="font-size:14.5px;font-weight:900;margin:5px 0;">🏦 ${esc(ar ? (s.name_ar || s.name_en) : (s.name_en || s.name_ar))}</div>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:5px;font-size:12.5px;margin-top:6px;">
            <div>🇪🇬 LE: <b class="pos">${fmt(s.bal_egp)}</b></div>
            <div>🇺🇸 USD: <b>$${fmt(s.bal_usd)}</b></div>
            <div>🇪🇺 EUR: <b>€${fmt(s.bal_eur)}</b></div>
            <div>🇬🇧 GBP: <b>£${fmt(s.bal_gbp)}</b></div>
          </div>
        </div>
      `).join('')}
    </div>

    ${includeTxForm && hasPerm('safe.record_tx', 'gl.view_all_ledgers') && safes.length ? `
      <div class="card" style="margin-bottom:12px;padding:12px;border-color:rgba(16,185,129,0.4);">
        <h3 style="font-size:14px;margin-bottom:8px;color:#34d399;">➕ ${ar ? 'تسجيل حركة خزينة فورية (توريد نقدية / إذن صرف)' : 'Record Live Cashbox Income / Expense Voucher'}</h3>
        <form onsubmit="submitSafeTx(event)" class="grid grid-kpi" style="align-items:end;">
          <div><label>${ar ? 'الخزينة / العهدة' : 'Safe'}</label><select id="txSafe">${safes.map((s) => `<option value="${esc(s.code)}">${esc(ar ? (s.name_ar || s.name_en) : s.name_en)}</option>`).join('')}</select></div>
          <div><label>${ar ? 'نوع الحركة' : 'Type'}</label><select id="txType"><option value="EXPENSE">${ar ? 'إذن صرف (منصرف)' : 'Expense Outflow (إذن صرف)'}</option><option value="INCOME">${ar ? 'توريد نقدية (وارد)' : 'Cash Inflow (توريد نقدية)'}</option></select></div>
          <div><label>${ar ? 'العملة' : 'Currency'}</label><select id="txCurr"><option>EGP</option><option>USD</option><option>EUR</option><option>GBP</option></select></div>
          <div><label>${ar ? 'المبلغ' : 'Amount'}</label><input type="number" step="0.01" id="txAmt" required placeholder="1500"></div>
          <div><label>${ar ? 'البيان / رقم الإذن' : 'Description'}</label><input type="text" id="txDesc" required placeholder="${ar ? 'محمية / سولار / تموين / توريد...' : 'Marine Park / Fuel / Deposit'}"></div>
          <button type="submit" class="btn btn-primary" style="height:36px;justify-content:center;">💾 ${ar ? 'حفظ بالخزينة' : 'Save Entry'}</button>
        </form>
      </div>
    ` : ''}

    <div class="card" style="padding:12px;">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:10px;">
        <div>
          <h3 class="clickable-schedule-title" onclick="openReportScheduleLedgerModal('schedule_6_cashbox', '${esc(mo)}', 'ALL', 'ALL', '')" style="font-size:15px;color:#38bdf8;">🏦 ${ar ? `شيت الخزينة اليومي متعدد العملات (الوارد • المنصرف • الرصيد المتبقي) — ${esc(mo)}` : `Daily 5-Currency Cashbox Sheet (Inflow • Outflow • Running Balance) — ${esc(mo)}`} <span class="ledger-open-hint">📒 ${ar ? 'فتح الدفتر' : 'Open Ledger'}</span></h3>
          <div style="font-size:11.5px;color:var(--muted);">${ar ? 'اضغط على أي يوم لعرض تفاصيل الوارد والمنصرف وأذون الصرف في هذا اليوم:' : 'Click any day row to open itemized inflows, outflows, and expense slips for that date:'}</div>
        </div>
      </div>
      <div class="res-sheet-wrap res-freeze-pane">
        <table class="res-sheet-table" style="min-width:1160px;">
          <thead>
            <tr class="res-th-row1">
              <th rowspan="2">${ar ? 'التاريخ' : 'Date'}</th>
              <th rowspan="2">${ar ? 'اليوم' : 'Day'}</th>
              <th colspan="5" class="grp-inc">⬇️ ${ar ? 'الوارد للخزينة (CASH INFLOW)' : 'DAILY INFLOW'}</th>
              <th colspan="4" class="grp-exp">⬆️ ${ar ? 'المنصرف من الخزينة (CASH OUTFLOW)' : 'DAILY OUTFLOW'}</th>
              <th colspan="4" class="grp-bal">🏦 ${ar ? 'رصيد الخزينة المتبقي (CLOSING BALANCE)' : 'CLOSING SAFE BALANCE'}</th>
            </tr>
            <tr class="res-th-row2">
              <th class="grp-inc">${ar ? 'مصرى LE' : 'In LE'}</th>
              <th class="grp-inc">$ USD</th>
              <th class="grp-inc">€ EUR</th>
              <th class="grp-inc">£ GBP</th>
              <th class="grp-inc">💳 VISA</th>
              <th class="grp-exp">${ar ? 'مصرى LE' : 'Out LE'}</th>
              <th class="grp-exp">$ USD</th>
              <th class="grp-exp">€ EUR</th>
              <th class="grp-exp">£ GBP</th>
              <th class="grp-bal">${ar ? 'رصيد LE' : 'Bal LE'}</th>
              <th class="grp-bal">${ar ? 'رصيد $' : 'Bal $'}</th>
              <th class="grp-bal">${ar ? 'رصيد €' : 'Bal €'}</th>
              <th class="grp-bal">${ar ? 'رصيد £' : 'Bal £'}</th>
            </tr>
          </thead>
          <tbody>
            ${rows.map((r) => `
              <tr class="clickable-report-row" onclick="openReportScheduleLedgerModal('schedule_6_cashbox', '${esc(mo)}', 'ALL', '', '${esc(r.tx_date)}')">
                <td class="c-center" style="font-weight:900;color:var(--cyan);text-decoration:underline;">${esc(r.tx_date)}</td>
                <td class="c-center">${esc(r.weekday_ar || '—')}</td>
                ${fmtSheetNum(r.inc_le, 'c-num pos')}
                ${fmtSheetNum(r.inc_usd, 'c-num pos', '$')}
                ${fmtSheetNum(r.inc_eur, 'c-num pos', '€')}
                ${fmtSheetNum(r.inc_gbp, 'c-num pos', '£')}
                ${fmtSheetNum(r.inc_visa, 'c-num pos')}
                ${fmtSheetNum(r.exp_le, 'c-num neg')}
                ${fmtSheetNum(r.exp_usd, 'c-num neg', '$')}
                ${fmtSheetNum(r.exp_eur, 'c-num neg', '€')}
                ${fmtSheetNum(r.exp_gbp, 'c-num neg', '£')}
                <td class="c-num" style="font-weight:900;">${fmt(r.bal_le)}</td>
                <td class="c-num" style="font-weight:800;color:#7dd3fc;">$${fmt(r.bal_usd)}</td>
                <td class="c-num" style="font-weight:800;color:#6ee7b7;">€${fmt(r.bal_eur)}</td>
                <td class="c-num" style="font-weight:800;color:#fde68a;">£${fmt(r.bal_gbp)}</td>
              </tr>
            `).join('')}
          </tbody>
          ${cbSheet.totals ? `
            <tfoot>
              <tr>
                <td colspan="2" class="c-center">${ar ? 'إجمالي الحركة / الإقفال' : 'TOTAL FLOW / CLOSING'}</td>
                <td class="c-num pos">${fmt(tot.inc_le)}</td>
                <td class="c-num pos">$${fmt(tot.inc_usd)}</td>
                <td class="c-num pos">€${fmt(tot.inc_eur)}</td>
                <td class="c-num pos">£${fmt(tot.inc_gbp)}</td>
                <td class="c-num pos">${fmt(tot.inc_visa)}</td>
                <td class="c-num neg">${fmt(tot.exp_le)}</td>
                <td class="c-num neg">$${fmt(tot.exp_usd)}</td>
                <td class="c-num neg">€${fmt(tot.exp_eur)}</td>
                <td class="c-num neg">£${fmt(tot.exp_gbp)}</td>
                <td class="c-num">${fmt(tot.closing_le)}</td>
                <td class="c-num">$${fmt(tot.closing_usd)}</td>
                <td class="c-num">€${fmt(tot.closing_eur)}</td>
                <td class="c-num">£${fmt(tot.closing_gbp)}</td>
              </tr>
            </tfoot>
          ` : ''}
        </table>
      </div>
    </div>
  `;
}

function renderSheetExpenses(ar, wb) {
  const sh = wb.expense_vouchers_sheet || {};
  const centers = sh.centers_summary || [];
  const rows    = sh.rows || [];
  const tot     = sh.totals || {};
  const curCc   = STATE.wbCostCenter || sh.active_cost_center || 'ALL';
  const mo      = wb.active_month || STATE.wbMonth || '2026-10';
  const expScope = 'exp_sheet_' + mo;
  const dateGroups = groupRowsByDate(rows, 'exp_date');

  return `
    <div class="card" style="margin-bottom:12px;padding:12px;">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:10px;">
        <div>
          <h3 style="font-size:15px;color:#fda4af;">🧾 ${ar ? `شيت أذون الصرف اليومية وتحليل مراكز التكلفة (اذن صرف) — شهر ${esc(mo)}` : `Daily Expense Vouchers & Cost-Center Sheet (اذن صرف) — ${esc(mo)}`}</h3>
          <div style="font-size:11.5px;color:var(--muted);">${ar ? 'اضغط على أي مركز تكلفة لفلترة أذون الصرف فوراً أو اضغط زر (طي اليوم ▼) على أي تاريخ لطي/فتح أذون ذلك اليوم:' : 'Click any cost center chip to filter, or click Collapse/Expand on any Date banner:'}</div>
        </div>
        <div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;">
          ${renderUniversalDateControlsHtml(expScope, dateGroups, ar)}
          <input type="search" value="${esc(STATE.wbExpQuery || '')}" placeholder="🔍 ${ar ? 'بحث في البيان أو رقم الإذن...' : 'Search voucher # or description...'}" style="width:220px;padding:6px 10px;" onkeydown="if(event.key==='Enter')reloadWorkbookSheets({exp_q:this.value})" onchange="reloadWorkbookSheets({exp_q:this.value})">
          ${STATE.wbCostCenter !== 'ALL' || STATE.wbExpQuery ? `<button type="button" class="btn" onclick="reloadWorkbookSheets({cost_center:'ALL', exp_q:''})">↺ ${ar ? 'عرض الكل' : 'Reset'}</button>` : ''}
        </div>
      </div>

      <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:10px;">
        <button type="button" class="btn ${curCc === 'ALL' ? 'btn-primary' : ''}" style="padding:5px 10px;font-size:11.5px;" onclick="reloadWorkbookSheets({cost_center:'ALL'})">
          🗂️ ${ar ? 'كل مراكز التكلفة' : 'All Cost Centers'}
        </button>
        ${centers.map((c) => {
          const cc = String(c.cost_center || 'OTHER').toUpperCase();
          return `
            <button type="button" class="btn ${curCc === cc ? 'btn-amber' : ''}" style="padding:5px 10px;font-size:11.5px;" onclick="reloadWorkbookSheets({cost_center:'${esc(cc)}'})">
              🏷️ <b>${esc(cc)}</b> (${c.cnt}) • ${fmt(c.tot_egp)} LE
            </button>
          `;
        }).join('')}
      </div>

      <div class="res-sheet-wrap res-freeze-pane">
        <table class="res-sheet-table" style="min-width:960px;">
          <thead>
            <tr class="res-th-row1">
              <th>${ar ? 'التاريخ' : 'Date'}</th>
              <th>${ar ? 'رقم الإذن' : 'Voucher #'}</th>
              <th>${ar ? 'البيان / تفاصيل الصرف' : 'Expense Description (البيان)'}</th>
              <th>${ar ? 'مركز التكلفة' : 'Cost Center'}</th>
              <th class="grp-exp">${ar ? 'مصرى LE' : 'LE'}</th>
              <th class="grp-exp">$ USD</th>
              <th class="grp-exp">€ EUR</th>
              <th class="grp-exp">£ GBP</th>
              <th class="grp-bal">${ar ? 'الإجمالي بالجنيه (EGP)' : 'Total Equiv (EGP)'}</th>
            </tr>
          </thead>
          <tbody>
            ${dateGroups.map((grp) => {
              const daySumEgp = grp.rows.reduce((s, r) => s + Number(r.total_egp || 0), 0);
              const isHidden = isUniversalSheetDateCollapsed(expScope, grp.date);
              const rightInfo = `<b>${fmt(grp.rows.length)}</b> ${ar ? 'إذن صرف' : 'Vouchers'} • ${ar ? 'الإجمالي:' : 'Total:'} <b style="color:#fda4af;">${fmt(daySumEgp)} LE</b>`;
              return renderUniversalDateBannerTrHtml(expScope, grp.date, grp.rows.length, rightInfo, 9, ar)
                + grp.rows.map((x) => `
                  <tr data-u-day-row="${esc(expScope)}:${esc(grp.date)}" style="${isHidden ? 'display:none;' : ''}">
                    <td class="c-center" style="font-weight:800;">${esc(x.exp_date)}</td>
                    <td class="c-center" style="color:var(--cyan);font-weight:900;">${esc(x.voucher_seq || x.id)}</td>
                    <td style="font-weight:700;">${esc(x.description)}</td>
                    <td class="c-center"><span class="pill" style="cursor:pointer;" onclick="reloadWorkbookSheets({cost_center:'${esc(String(x.cost_center || 'GENERAL').toUpperCase())}'})">${esc(x.cost_center || 'GENERAL')}</span></td>
                    ${fmtSheetNum(x.amount_le, 'c-num')}
                    ${fmtSheetNum(x.amount_usd, 'c-num', '$')}
                    ${fmtSheetNum(x.amount_eur, 'c-num', '€')}
                    ${fmtSheetNum(x.amount_gbp, 'c-num', '£')}
                    <td class="c-num neg" style="font-weight:900;">${fmt(x.total_egp)}</td>
                  </tr>
                `).join('');
            }).join('')}
          </tbody>
          <tfoot>
            <tr>
              <td colspan="4" class="c-center">${ar ? 'إجمالي أذون الصرف المعروضة' : 'DISPLAYED VOUCHERS TOTAL'} (${fmt(tot.count || rows.length)})</td>
              <td class="c-num">${fmt(tot.amount_le)}</td>
              <td class="c-num">$${fmt(tot.amount_usd)}</td>
              <td class="c-num">€${fmt(tot.amount_eur)}</td>
              <td class="c-num">£${fmt(tot.amount_gbp)}</td>
              <td class="c-num neg">${fmt(tot.total_egp)}</td>
            </tr>
          </tfoot>
        </table>
      </div>
    </div>
  `;
}

function renderSheetAccPnl(ar, wb) {
  const sh = wb.acc_pnl_sheet || {};
  const bs = sh.branch_summary || {};
  const lines = sh.lines || [];
  const mo = wb.active_month || STATE.wbMonth || '2026-10';
  const cyr = bs.CYRENE || {};
  const jet = bs.JETTY || {};
  const jaz = bs.JAZ || {};
  const elm = bs.ELIMINATION || {};
  const con = bs.CONSOLIDATED || {};

  return `
    <div class="card" style="margin-bottom:12px;padding:12px;">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:10px;">
        <div>
          <h3 class="clickable-schedule-title" onclick="openReportScheduleLedgerModal('pnl', '${esc(mo)}', 'ALL', 'ALL', '')" style="font-size:15px;color:#fde68a;">📊 ${ar ? `شيت أرباح وخسائر الفروع والموحد (شيت ACC) — شهر ${esc(mo)}` : `Branch & Consolidated Profit & Loss Sheet (ACC) — ${esc(mo)}`} <span class="ledger-open-hint">📒 ${ar ? 'فتح الدفتر' : 'Open Ledger'}</span></h3>
          <div style="font-size:11.5px;color:var(--muted);">${ar ? 'اضغط على أي بند من بنود شيت ACC بالأسفل لفتح دفتر الأستاذ التفصيلي وحركات الحجوزات أو المصروفات الخاصة به:' : 'Click any ACC P&L line item below to open its full Detailed Ledger with underlying bookings or expense slips:'}</div>
        </div>
        <a class="btn btn-emerald" href="${exportUrl('pnl', 'xlsx')}">⬇ Export 18M P&amp;L (.xlsx)</a>
      </div>

      <div class="res-sheet-wrap" style="margin-bottom:14px;">
        <table class="res-sheet-table" style="min-width:820px;">
          <thead>
            <tr>
              <th>${ar ? 'البند الرئيسي (ملخص ACC)' : 'P&L Summary Line'}</th>
              <th class="grp-cyr">🏨 ${ar ? 'فرع سيرين (Cyrene)' : 'Cyrene Branch'}</th>
              <th class="grp-jet">⚓ ${ar ? 'فرع السقالة (Jetty)' : 'Travco Jetty'}</th>
              <th>🌴 ${ar ? 'فرع جاز (Jaz)' : 'Jaz Desk'}</th>
              <th>🔄 ${ar ? 'استبعاد داخلي (Elimination)' : 'Inter-Branch Elim.'}</th>
              <th class="grp-bal">👑 ${ar ? 'الموحد الصافي (Consolidated)' : 'Consolidated Net'}</th>
            </tr>
          </thead>
          <tbody>
            <tr class="clickable-report-row" onclick="openReportScheduleLedgerModal('pnl', '${esc(mo)}', 'ALL', 'ALL', '')">
              <td style="font-weight:900;">💵 ${ar ? 'إجمالي الإيرادات (Total Revenue)' : 'Total Revenue'}</td>
              <td class="c-num pos">${fmt(cyr.rev)}</td>
              <td class="c-num pos">${fmt(jet.rev)}</td>
              <td class="c-num pos">${fmt(jaz.rev)}</td>
              <td class="c-num" style="color:#fcd34d;">${fmt(elm.rev)}</td>
              <td class="c-num pos" style="font-weight:900;">${fmt(con.rev)}</td>
            </tr>
            <tr class="clickable-report-row" onclick="openReportScheduleLedgerModal('pnl', '${esc(mo)}', 'ALL', 'ALL', '')">
              <td style="font-weight:900;">🧾 ${ar ? 'إجمالي المصروفات والتشغيل (Total Expenses)' : 'Total Operating Expenses'}</td>
              <td class="c-num neg">${fmt(cyr.exp)}</td>
              <td class="c-num neg">${fmt(jet.exp)}</td>
              <td class="c-num neg">${fmt(jaz.exp)}</td>
              <td class="c-num" style="color:#fcd34d;">${fmt(elm.exp)}</td>
              <td class="c-num neg" style="font-weight:900;">${fmt(con.exp)}</td>
            </tr>
          </tbody>
          <tfoot>
            <tr>
              <td>🏆 ${ar ? 'صافي الربح / الخسارة (NET PROFIT)' : 'NET OPERATING PROFIT'}</td>
              <td class="c-num ${(cyr.net || 0) >= 0 ? 'pos' : 'neg'}">${fmt(cyr.net)}</td>
              <td class="c-num ${(jet.net || 0) >= 0 ? 'pos' : 'neg'}">${fmt(jet.net)}</td>
              <td class="c-num ${(jaz.net || 0) >= 0 ? 'pos' : 'neg'}">${fmt(jaz.net)}</td>
              <td class="c-center">0</td>
              <td class="c-num ${(con.net || 0) >= 0 ? 'pos' : 'neg'}">${fmt(con.net)} EGP</td>
            </tr>
          </tfoot>
        </table>
      </div>

      <h4 style="font-size:13.5px;margin-bottom:8px;color:var(--cyan);">📋 ${ar ? 'بنود شيت ACC التفصيلية — اضغط على أي بند لفتح دفتر الأستاذ التفصيلي' : 'Detailed ACC Line Items by Branch — Click Any Line for Detailed Ledger'} (${lines.length})</h4>
      <div class="res-sheet-wrap res-freeze-pane">
        <table class="res-sheet-table" style="min-width:780px;">
          <thead>
            <tr>
              <th>#</th>
              <th>${ar ? 'الفرع' : 'Branch'}</th>
              <th>${ar ? 'التصنيف' : 'Section'}</th>
              <th>${ar ? 'البند بالعربي (شيت ACC)' : 'Arabic Line Item'}</th>
              <th>${ar ? 'البند بالإنجليزي' : 'English Line Item'}</th>
              <th class="grp-bal">${ar ? 'القيمة بالجنيه (EGP)' : 'Amount (EGP)'}</th>
            </tr>
          </thead>
          <tbody>
            ${lines.map((l, idx) => {
              const st = String(l.section_type || '').toUpperCase();
              const isTot = st.startsWith('TOTAL_') || st === 'NET_PROFIT';
              const rk = l.id ? String(l.id) : String(l.line_name_ar || '');
              return `
                <tr class="clickable-report-row" style="${isTot ? 'font-weight:900;background:rgba(16,185,129,0.12);' : ''}" onclick="openReportScheduleLedgerModal('pnl', '${esc(mo)}', '${esc(l.branch_code || 'ALL')}', '${esc(rk)}', '')">
                  <td class="c-center">${idx + 1}</td>
                  <td class="c-center"><span class="pill">${esc(l.branch_code)}</span></td>
                  <td class="c-center">${esc(st)}</td>
                  <td style="font-weight:${isTot ? '900' : '700'};color:var(--cyan);text-decoration:underline;">${esc(l.line_name_ar)}</td>
                  <td>${esc(l.line_name_en)}</td>
                  <td class="c-num ${st.includes('EXP') ? 'neg' : 'pos'}">${fmt(l.amount_egp)}</td>
                </tr>
              `;
            }).join('')}
          </tbody>
        </table>
      </div>
    </div>
  `;
}

function renderSheetArApBalances(ar, wb) {
  const sh = wb.ar_ap_balances_sheet || {};
  const arList = sh.ar_clients || [];
  const apList = sh.ap_suppliers || [];
  const paList = sh.partners || [];
  const obList = sh.open_balances || [];
  const bkList = sh.banks_masked || [];
  const subF   = STATE.arApSubFilter || 'ALL';
  const mo     = (wb && wb.active_month) || STATE.wbMonth || '2026-10';

  const sumBal = (arr) => arr.reduce((a, x) => a + Number(x.current_balance_egp || 0), 0);
  const renderCpSheet = (title, list, entityType) => `
    <div class="card" style="margin-bottom:12px;padding:12px;">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:8px;">
        <h3 style="font-size:14.5px;color:var(--cyan);">${title} (${list.length})</h3>
        <div style="display:flex;align-items:center;gap:8px;">
          ${entityType === 'CLIENT_AR' ? `<button type="button" class="btn btn-emerald" style="padding:4px 10px;font-size:11.5px;font-weight:900;" onclick="openB2bClientInvoiceModal('AR_DARWISH', 'ALL')">🏢 ${ar ? 'فواتير عملاء الشركات B2B (درويش / شرم جيت / شركات)' : 'B2B Receivable Invoices (Darwish & Partners)'}</button>` : ''}
          <span style="font-size:12px;font-weight:900;">Σ ${ar ? 'إجمالي الرصيد:' : 'Total Balance:'} <b>${fmt(sumBal(list))} EGP</b></span>
        </div>
      </div>
      <div class="res-sheet-wrap">
        <table class="res-sheet-table" style="min-width:780px;">
          <thead>
            <tr>
              <th>Code</th>
              <th>${ar ? 'اسم الحساب (اضغط لفتح كشف الحساب والدفعات)' : 'Account Name (Click for Statement & Installments)'}</th>
              <th>${ar ? 'التصنيف' : 'Category'}</th>
              <th class="grp-inc">${ar ? 'إجمالي المدين (Debit)' : 'Total Debit (EGP)'}</th>
              <th class="grp-exp">${ar ? 'إجمالي الدائن (Credit)' : 'Total Credit (EGP)'}</th>
              <th class="grp-bal">${ar ? 'الرصيد النهائي (Balance)' : 'Final Balance (EGP)'}</th>
              <th>${ar ? 'الكشف / الفاتورة' : 'Dossier / Invoice'}</th>
            </tr>
          </thead>
          <tbody>
            ${list.map((c) => {
              const codeStr = String(c.code || '');
              const isDarwishPa = entityType === 'PARTNER' && (codeStr.includes('درويش') || codeStr.toUpperCase().includes('DARW'));
              return `
              <tr class="clickable-report-row" onclick="openEntityDossier('${entityType}', '${esc(codeStr)}')">
                <td class="c-center" style="font-family:monospace;font-size:11px;">${esc(codeStr)}</td>
                <td><b style="color:var(--cyan);text-decoration:underline;">${esc(ar ? (c.name_ar || c.name_en) : (c.name_en || c.name_ar))}</b></td>
                <td class="c-center"><span class="pill">${esc(c.party_type)}</span></td>
                <td class="c-num">${fmt(c.total_debit_egp)}</td>
                <td class="c-num">${fmt(c.total_credit_egp)}</td>
                <td class="c-num ${Number(c.current_balance_egp || 0) >= 0 ? 'pos' : 'neg'}"><b>${fmt(c.current_balance_egp)}</b></td>
                <td class="c-center" onclick="event.stopPropagation();" style="display:flex;gap:4px;justify-content:center;flex-wrap:wrap;">
                  <button type="button" class="btn btn-emerald" style="padding:3px 8px;font-size:11px;" onclick="openEntityDossier('${entityType}', '${esc(codeStr)}')">📒 ${ar ? 'الكشف' : 'Ledger'}</button>
                  ${entityType === 'CLIENT_AR' ? `<button type="button" class="btn btn-primary" style="padding:3px 8px;font-size:11px;" onclick="openB2bClientInvoiceModal('${esc(codeStr)}', 'ALL')">🧾 ${ar ? 'فاتورة تحصيل' : 'Invoice'}</button>` : (entityType === 'SUPPLIER' ? `<button type="button" class="btn btn-amber" style="padding:3px 8px;font-size:11px;" onclick="openSupplierInvoiceModal('${esc(codeStr)}', 'ALL')">🧾 ${ar ? 'فاتورة' : 'Invoice'}</button>` : (isDarwishPa ? `<button type="button" class="btn btn-primary" style="padding:3px 8px;font-size:11px;" onclick="openB2bClientInvoiceModal('AR_DARWISH', 'ALL')">🏢 ${ar ? 'فاتورة رحلات B2B' : 'B2B Invoice'}</button>` : ''))}
                </td>
              </tr>
              `;
            }).join('')}
          </tbody>
        </table>
      </div>
    </div>
  `;

  return `
    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:10px;">
      <div style="display:flex;gap:6px;flex-wrap:wrap;">
        <button type="button" class="btn ${subF === 'ALL' ? 'btn-primary' : ''}" onclick="STATE.arApSubFilter='ALL';renderApp();">🗂️ ${ar ? 'كل شيتات الأرصدة' : 'All AR/AP & Balances'}</button>
        <button type="button" class="btn ${subF === 'AR' ? 'btn-primary' : ''}" onclick="STATE.arApSubFilter='AR';renderApp();">🏢 ${ar ? 'عملاء الشركات وشركات السياحة (مدينون AR)' : 'B2B Receivable Clients (AR)'} (${arList.length})</button>
        <button type="button" class="btn ${subF === 'AP' ? 'btn-primary' : ''}" onclick="STATE.arApSubFilter='AP';renderApp();">🏭 ${ar ? 'شيت الموردين (دائنون AP)' : 'AP Suppliers'} (${apList.length})</button>
        ${paList.length ? `<button type="button" class="btn ${subF === 'PA' ? 'btn-primary' : ''}" onclick="STATE.arApSubFilter='PA';renderApp();">⚓ ${ar ? 'حسابات الشركاء (م درويش / م فريد)' : 'Fleet Partners'} (${paList.length})</button>` : ''}
        <button type="button" class="btn ${subF === 'BAL' ? 'btn-primary' : ''}" onclick="STATE.arApSubFilter='BAL';renderApp();">🏦 ${ar ? 'شيت الارصده والبنوك' : 'Liquidity & Masked Banks'}</button>
      </div>
      <div style="display:flex;gap:6px;flex-wrap:wrap;">
        <button type="button" class="btn btn-primary" onclick="openB2bClientInvoiceModal('AR_DARWISH', 'ALL')">🏢 ${ar ? 'فواتير عملاء الشركات B2B (نحصل منهم)' : 'B2B Client Invoices (We Collect)'}</button>
        <button type="button" class="btn btn-emerald" onclick="STATE.activeTab='accounts_hub';renderApp();">📒 ${ar ? 'دليل كشوف الحسابات والدفعات (360°)' : 'Open 360° Accounts & Installments Hub'}</button>
      </div>
    </div>

    ${(subF === 'ALL' || subF === 'AR') ? renderCpSheet(ar ? '🏢 شيت عملاء الشركات والوكلاء B2B (ننفذ رحلات عملائهم ونحصل منهم الفواتير — مدينون AR)' : '🏢 B2B Business Clients & Tour Operators Sub-Ledger (We Execute Trips & Collect Invoices — AR)', arList, 'CLIENT_AR') : ''}
    ${(subF === 'ALL' || subF === 'AP') ? renderCpSheet(ar ? '🏭 شيت الموردين الخارجيين والسفاري (نسدد لهم الفواتير بعد خصم الباقي المحصل — دائنون AP)' : '🏭 External Suppliers & Vendors Sub-Ledger (We Pay Invoices Less Rest Cut — AP)', apList, 'SUPPLIER') : ''}
    ${paList.length && (subF === 'ALL' || subF === 'PA') ? renderCpSheet(ar ? '⚓ شيت حسابات الشركاء وحصص المراكب (م درويش / م فريد)' : '⚓ Fleet Equity & Yacht Lease Partners Sub-Ledger (Eng. Darwish / Mr. Farid)', paList, 'PARTNER') : ''}

    ${(subF === 'ALL' || subF === 'BAL') ? `
      <div class="grid grid-2">
        <div class="card" style="padding:12px;">
          <h3 class="clickable-schedule-title" onclick="openReportScheduleLedgerModal('schedule_15_16_open_balances', '${esc(mo)}', 'ALL', 'ALL', '')" style="font-size:14px;margin-bottom:8px;color:#fde68a;">📊 ${ar ? 'شيت الارصده والمركز المالي الشهري' : 'Monthly Open Balances Sheet (الارصده)'} <span class="ledger-open-hint">📒</span></h3>
          <div class="res-sheet-wrap">
            <table class="res-sheet-table" style="min-width:460px;">
              <thead><tr><th>${ar ? 'التصنيف' : 'Group'}</th><th>${ar ? 'البند' : 'Item'}</th><th class="grp-bal">${ar ? 'الرصيد (EGP)' : 'Amount (EGP)'}</th></tr></thead>
              <tbody>
                ${obList.map((o) => `
                  <tr class="clickable-report-row" onclick="openReportScheduleLedgerModal('schedule_15_16_open_balances', '${esc(mo)}', 'ALL', 'ALL', '')">
                    <td class="c-center"><span class="pill">${esc(o.section_group)}</span></td>
                    <td style="font-weight:800;">${esc(ar ? (o.item_name_ar || o.item_name_en) : (o.item_name_en || o.item_name_ar))}</td>
                    <td class="c-num ${Number(o.amount_egp || 0) >= 0 ? 'pos' : 'neg'}"><b>${fmt(o.amount_egp)}</b></td>
                  </tr>
                `).join('')}
              </tbody>
            </table>
          </div>
        </div>
        <div class="card" style="padding:12px;">
          <h3 class="clickable-schedule-title" onclick="openReportScheduleLedgerModal('schedule_14_banks', '${esc(mo)}', 'ALL', 'ALL', '')" style="font-size:14px;margin-bottom:8px;color:#6ee7b7;">🏦 ${ar ? 'أرصدة البنوك المعتمدة (أرقام حسابات مشفرة ****)' : 'Operating Bank Balances (Strictly Masked ****)'} <span class="ledger-open-hint">📒</span></h3>
          <div class="res-sheet-wrap">
            <table class="res-sheet-table" style="min-width:520px;">
              <thead><tr><th>${ar ? 'البنك' : 'Bank'}</th><th>Account</th><th>LE</th><th>$</th><th>€</th><th class="grp-bal">${ar ? 'الإجمالي EGP' : 'Total EGP'}</th></tr></thead>
              <tbody>
                ${bkList.map((b) => `
                  <tr class="clickable-report-row" onclick="openReportScheduleLedgerModal('schedule_14_banks', '${esc(mo)}', 'ALL', '${esc(b.bank_code || b.bank_name_en || '')}', '')">
                    <td style="font-weight:800;color:var(--cyan);text-decoration:underline;">${esc(ar ? (b.bank_name_ar || b.bank_name_en) : (b.bank_name_en || b.bank_name_ar))}</td>
                    <td class="c-center" style="font-family:monospace;">${esc(b.account_masked)}</td>
                    ${fmtSheetNum(b.bal_egp)}
                    ${fmtSheetNum(b.bal_usd, 'c-num', '$')}
                    ${fmtSheetNum(b.bal_eur, 'c-num', '€')}
                    <td class="c-num pos"><b>${fmt(b.total_egp_equiv)}</b></td>
                  </tr>
                `).join('')}
              </tbody>
            </table>
          </div>
        </div>
      </div>
    ` : ''}
  `;
}

function renderSheetBoatsPartners(ar, wb) {
  const sh = wb.boats_partners_sheet || {};
  const vSum = sh.vessels_summary || [];
  const trips = sh.daily_trips || [];
  const pStmts = sh.partner_statements || [];
  const curV = STATE.wbVessel || sh.active_vessel || 'ALL';
  const mo = wb.active_month || STATE.wbMonth || '2026-10';
  const boatScope = 'boat_trips_' + mo;
  const boatDateGroups = groupRowsByDate(trips.slice(0, 120), 'trip_date');

  return `
    <div class="card" style="margin-bottom:12px;padding:12px;">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:10px;">
        <h3 style="font-size:15px;color:#38bdf8;">🛥️ ${ar ? `شيتات حسابات المراكب وحصص الشركاء — شهر ${esc(mo)}` : `Fleet Vessels Operating Sheets & Partner Equity — ${esc(mo)}`}</h3>
        <div style="display:flex;gap:6px;flex-wrap:wrap;">
          <button type="button" class="btn ${curV === 'ALL' ? 'btn-primary' : ''}" onclick="reloadWorkbookSheets({vessel:'ALL'})">${ar ? 'كل المراكب' : 'All Vessels'}</button>
          ${vSum.map((v) => `<button type="button" class="btn ${curV === String(v.vessel_code).toUpperCase() ? 'btn-amber' : ''}" onclick="reloadWorkbookSheets({vessel:'${esc(v.vessel_code)}'})">🛥️ ${esc(v.vessel_name_ar || v.vessel_code)} (${v.trips_count})</button>`).join('')}
        </div>
      </div>

      <div class="res-sheet-wrap" style="margin-bottom:12px;">
        <table class="res-sheet-table" style="min-width:860px;">
          <thead>
            <tr>
              <th>${ar ? 'المركب' : 'Vessel'}</th><th>${ar ? 'الطلعات' : 'Trips'}</th>
              <th class="grp-pax">Adl</th><th class="grp-pax">CH</th><th class="grp-pax">Total PAX</th>
              <th class="grp-exp">${ar ? 'رسوم السروح / الطلعة' : 'Launch Fee'}</th>
              <th class="grp-exp">${ar ? 'الأكل والتموين' : 'Food & Catering'}</th>
              <th class="grp-exp">${ar ? 'سوبر ماركت ومشروبات' : 'Supermarket'}</th>
              <th class="grp-exp">${ar ? 'إجمالي التكلفة المباشرة' : 'Total Direct Cost'}</th>
              <th class="grp-inc">${ar ? 'الإيراد التقديري' : 'Est. Revenue'}</th>
              <th class="grp-bal">${ar ? 'صافي التشغيل' : 'Operating Net'}</th>
            </tr>
          </thead>
          <tbody>
            ${vSum.map((v) => `
              <tr class="clickable-report-row" onclick="openExecutorLedgerModal('${esc(v.vessel_code)}', '${esc(mo)}')">
                <td style="font-weight:900;color:var(--cyan);text-decoration:underline;">🛥️ ${esc(v.vessel_name_ar || v.vessel_code)} (${esc(v.vessel_code)})</td>
                <td class="c-center"><b>${fmt(v.trips_count)}</b></td>
                <td class="c-center">${fmt(v.adl)}</td>
                <td class="c-center">${fmt(v.ch)}</td>
                <td class="c-center" style="font-weight:900;color:#fde68a;">${fmt(v.total_pax)}</td>
                <td class="c-num">${fmt(v.launch_egp)}</td>
                <td class="c-num">${fmt(v.food_egp)}</td>
                <td class="c-num">${fmt(v.supermarket_egp)}</td>
                <td class="c-num neg">${fmt(v.direct_cost_egp)}</td>
                <td class="c-num pos">${fmt(v.est_rev_egp)}</td>
                <td class="c-num ${Number(v.est_net_egp || 0) >= 0 ? 'pos' : 'neg'}"><b>${fmt(v.est_net_egp)}</b></td>
              </tr>
            `).join('')}
          </tbody>
        </table>
      </div>

      ${pStmts.length ? `
        <h4 class="clickable-schedule-title" onclick="openEntityDossier('PARTNER', 'PA_م_درويش')" style="font-size:13.5px;margin-bottom:6px;color:#fde68a;">🤝 ${ar ? 'شيت حسابات الشركاء وحصص المراكب (م درويش / م فريد)' : 'Partner Equity Statements (Eng. Darwish / Mr. Farid)'} <span class="ledger-open-hint">📒 ${ar ? 'كشف الشركاء' : 'Ledger'}</span></h4>
        <div class="res-sheet-wrap" style="margin-bottom:12px;">
          <table class="res-sheet-table" style="min-width:680px;">
            <thead><tr><th>${ar ? 'الشريك / الكشف' : 'Partner / Schedule'}</th><th>${ar ? 'الكود' : 'Code'}</th><th>${ar ? 'البيان' : 'Line Item'}</th><th class="grp-bal">${ar ? 'القيمة / الرصيد (EGP)' : 'Amount / Balance (EGP)'}</th></tr></thead>
            <tbody>
              ${pStmts.map((ps) => {
                const rawSched = String(ps.schedule_code || ps.partner_code || '').toUpperCase();
                const pTarget = rawSched.includes('FARID') || String(ps.schedule_title_ar || '').includes('فريد') ? 'PA_FARID_LEASE' : 'PA_DARWISH_LEASE';
                const pVal = Number(ps.balance_egp ?? ps.amount_egp ?? ps.credit_egp ?? 0);
                return `
                <tr class="clickable-report-row" onclick="openEntityDossier('PARTNER', '${pTarget}')">
                  <td style="font-weight:800;color:var(--cyan);text-decoration:underline;">${esc(ps.schedule_title_ar || ps.partner_name_ar || ps.schedule_code || ps.partner_code || '—')}</td>
                  <td class="c-center"><span class="pill">${esc(ps.schedule_code || ps.vessel_code || 'FLEET')}</span></td>
                  <td>${esc(ar ? (ps.line_description_ar || ps.line_label_ar || ps.line_description_en || ps.line_type || '—') : (ps.line_description_en || ps.line_description_ar || ps.line_label_ar || ps.line_type || '—'))}</td>
                  <td class="c-num ${pVal >= 0 ? 'pos' : 'neg'}"><b>${fmt(pVal)}</b></td>
                </tr>
                `;
              }).join('')}
            </tbody>
          </table>
        </div>
      ` : ''}

      <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:6px;">
        <h4 style="font-size:13.5px;margin:0;color:#6ee7b7;">📋 ${ar ? 'سجل رحلات المراكب اليومي التفصيلي' : 'Daily Boat Trips Operating Sheet'} (${trips.length})</h4>
        ${renderUniversalDateControlsHtml(boatScope, boatDateGroups, ar)}
      </div>
      <div class="res-sheet-wrap res-freeze-pane">
        <table class="res-sheet-table" style="min-width:860px;">
          <thead>
            <tr>
              <th>${ar ? 'التاريخ' : 'Date'}</th><th>${ar ? 'المركب' : 'Vessel'}</th>
              <th class="grp-pax">Adl</th><th class="grp-pax">CH</th><th class="grp-pax">PAX</th>
              <th>${ar ? 'طلعة المركب' : 'Launch'}</th><th>${ar ? 'الأكل' : 'Food'}</th><th>${ar ? 'سوبر ماركت' : 'Market'}</th>
              <th class="grp-exp">${ar ? 'التكلفة' : 'Direct Cost'}</th><th class="grp-bal">${ar ? 'صافي الرحلة' : 'Trip Net'}</th>
            </tr>
          </thead>
          <tbody>
            ${boatDateGroups.map((grp) => {
              const dayPax = grp.rows.reduce((s, x) => s + Number(x.total_pax || 0), 0);
              const dayNet = grp.rows.reduce((s, x) => s + Number(x.estimated_trip_net_egp || 0), 0);
              const isHidden = isUniversalSheetDateCollapsed(boatScope, grp.date);
              const rightInfo = `<b>${fmt(grp.rows.length)}</b> ${ar ? 'مركب' : 'Boats'} • <b>${fmt(dayPax)}</b> PAX • Net: <b>${fmt(dayNet)} LE</b>`;
              return renderUniversalDateBannerTrHtml(boatScope, grp.date, grp.rows.length, rightInfo, 10, ar)
                + grp.rows.map((t) => `
                  <tr data-u-day-row="${esc(boatScope)}:${esc(grp.date)}" style="${isHidden ? 'display:none;' : ''}">
                    <td class="c-center">${esc(t.trip_date)}</td>
                    <td class="c-center" style="font-weight:800;color:var(--cyan);">${esc(t.vessel_name_ar || t.vessel_code)}</td>
                    <td class="c-center">${fmt(t.adults)}</td>
                    <td class="c-center">${fmt(t.children)}</td>
                    <td class="c-center" style="font-weight:900;">${fmt(t.total_pax)}</td>
                    ${fmtSheetNum(t.launch_fee_egp)}
                    ${fmtSheetNum(t.food_catering_egp)}
                    ${fmtSheetNum(t.supermarket_egp)}
                    <td class="c-num neg">${fmt(t.total_direct_cost_egp)}</td>
                    <td class="c-num ${Number(t.estimated_trip_net_egp || 0) >= 0 ? 'pos' : 'neg'}"><b>${fmt(t.estimated_trip_net_egp)}</b></td>
                  </tr>
                `).join('');
            }).join('')}
          </tbody>
        </table>
      </div>
    </div>
  `;
}

function renderSheetPayroll(ar, wb) {
  const ws = STATE.ws || {};
  const sh = (wb && wb.payroll_sheet) || {};
  const rows = (sh.rows && sh.rows.length) ? sh.rows : (ws.payroll_recent || []);
  const tot = sh.totals || {};
  const mo = (wb && wb.active_month) || STATE.wbMonth || '2026-10';

  return `
    <div class="card" style="padding:12px;">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:10px;">
        <div>
          <h3 style="font-size:15px;color:#6ee7b7;">👥 ${ar ? `شيت المرتبات والأجور والعمولات والسلف (شيت SALERY) — شهر ${esc(mo)}` : `Monthly Staff Payroll, Commissions & Advances Sheet (SALERY) — ${esc(mo)}`}</h3>
          <div style="font-size:11.5px;color:var(--muted);">${ar ? 'اضغط على اسم أي موظف لفتح كشف حسابه الكامل (المرتب • العمولات • البدلات • المكافآت • السلف والرصيد المتبقي):' : 'Click any staff member row to open their full 360° statement, bonuses, allowances, advances & final balance:'}</div>
        </div>
        <div style="display:flex;gap:6px;flex-wrap:wrap;">
          ${canViewTripCosts() ? `<button type="button" class="btn btn-primary" onclick="navigateErpTab('diver_ledgers')">🤿 ${ar ? 'دفاتر عمولات الغواصين (دائم / فري لانس)' : 'Diver Commission Ledgers (Perm / Freelance)'}</button>` : ''}
          <button type="button" class="btn btn-emerald" onclick="openSalariesCommissionsModal('${esc(mo)}')">💼 ${ar ? 'شيت المرتبات وعمولات الحجوزات الموحد' : 'Connected Salaries & Sales Commissions'}</button>
          <a class="btn" href="/handlers/erp_api.php?action=export_salaries_commissions_csv&amp;month=${encodeURIComponent(mo)}">📥 CSV</a>
          <button type="button" class="btn btn-amber" onclick="openStaffRewardsTab()">🎁 ${ar ? 'إضافة مكافأة / بدل / سلفة' : 'Add Bonus / Allowance'}</button>
          <button type="button" class="btn btn-primary" onclick="STATE.accountsFilterType='STAFF';STATE.accountsDir=null;STATE.activeTab='accounts_hub';renderApp();">👷 ${ar ? 'كشوف حسابات الموظفين' : 'Staff Statements'}</button>
        </div>
      </div>

      <div class="res-sheet-wrap">
        <table class="res-sheet-table" style="min-width:1040px;">
          <thead>
            <tr>
              <th>#</th>
              <th>${ar ? 'الشهر' : 'Month'}</th>
              <th>${ar ? 'الفرع' : 'Branch'}</th>
              <th>${ar ? 'اسم الموظف' : 'Employee'}</th>
              <th>${ar ? 'الوظيفة' : 'Role'}</th>
              <th>${ar ? 'أيام العمل' : 'Days'}</th>
              <th>${ar ? 'المرتب الأساسي' : 'Base Salary'}</th>
              <th>${ar ? 'الأجر الفعلي' : 'Actual Wage'}</th>
              <th class="grp-inc">${ar ? 'العمولات' : 'Commission'}</th>
              <th class="grp-inc">${ar ? 'البدلات والمكافآت' : 'Allowances & Bonus'}</th>
              <th class="grp-exp">${ar ? 'السلف والخصومات' : 'Advances / Deductions'}</th>
              <th class="grp-bal">${ar ? 'الصافي المستحق (EGP)' : 'Net Pay (EGP)'}</th>
            </tr>
          </thead>
          <tbody>
            ${rows.map((p, idx) => `
              <tr style="${p.id ? 'cursor:pointer;' : ''}" ${p.id ? `onclick="openPayrollRowDossier(${Number(p.id)}, '${esc(p.emp_name_ar || '')}')"` : ''}>
                <td class="c-center">${idx + 1}</td>
                <td class="c-center">${esc(p.period_month)}</td>
                <td class="c-center"><span class="pill">${esc(p.branch_code || 'HQ')}</span></td>
                <td><b style="${p.id ? 'color:var(--cyan);text-decoration:underline;' : ''}">${esc(p.emp_name_ar)}</b></td>
                <td>${esc(p.job_title_ar)}</td>
                <td class="c-center">${fmt(p.worked_days)}</td>
                <td class="c-num">${fmt(p.base_salary_egp)}</td>
                ${fmtSheetNum(p.actual_wage_egp ?? p.base_salary_egp)}
                ${fmtSheetNum(p.commission_egp, 'c-num pos')}
                ${fmtSheetNum(Number(p.allowances_egp || 0) + Number(p.bonuses_egp || 0), 'c-num pos')}
                ${fmtSheetNum(p.advances_deductions_egp, 'c-num neg')}
                <td class="c-num pos" style="font-weight:900;">${fmt(p.net_pay_egp)}</td>
              </tr>
            `).join('')}
          </tbody>
          ${sh.totals ? `
            <tfoot>
              <tr>
                <td colspan="6" class="c-center">${ar ? 'إجمالي مسير المرتبات' : 'PAYROLL TOTAL'} (${fmt(tot.staff_count || rows.length)})</td>
                <td class="c-num">${fmt(tot.base_salary_egp)}</td>
                <td class="c-num">${fmt(tot.actual_wage_egp)}</td>
                <td class="c-num pos">${fmt(tot.commission_egp)}</td>
                <td class="c-num pos">${fmt(Number(tot.allowances_egp || 0) + Number(tot.bonuses_egp || 0))}</td>
                <td class="c-num neg">${fmt(tot.advances_deductions_egp)}</td>
                <td class="c-num pos">${fmt(tot.net_pay_egp)}</td>
              </tr>
            </tfoot>
          ` : ''}
        </table>
      </div>
    </div>
  `;
}

function renderAccountingGl(ar) {
  ensureWorkbookSheetsLoaded();
  const ws = STATE.ws || {};
  const wb = STATE.workbookData || {};
  const sb = STATE.sellerBi || {};
  const cps = ws.counterparties || [];
  const exps = ws.recent_expenses || [];
  const pay = ws.payroll_recent || [];
  const etl = ws.etl_catalog || [];
  const resAudit = ws.res_acc_audit || [];
  const glJ = ws.gl_journals || [];
  const pipeline = sb.live_confirmation_pipeline || (ws.vouchers || []).slice(0, 25);
  const allowances = sb.commission_allowances || [];
  const modLogs = sb.voucher_modifications_audit || ws.voucher_audit_recent || [];
  const curTab = STATE.accSheetTab || 'all';
  const availMonths = (wb.available_months && wb.available_months.length)
    ? wb.available_months
    : ['2026-11', '2026-10', '2026-09', '2026-08', '2026-07', '2026-06', '2026-05'];
  const activeMo = wb.active_month || STATE.wbMonth || '2026-10';
  const fx = wb.fx_rates || { USD: 50, EUR: 57, GBP: 65 };
  const unvObj = (wb.cashbox_sheet && wb.cashbox_sheet.unverified_deposits) || null;

  let activeSheetHtml = '';
  if (curTab !== 'all' && !STATE.workbookData) {
    activeSheetHtml = `<div class="card" style="padding:20px;text-align:center;">⏳ ${ar ? 'جاري تحميل شيتات المحاسبة والخزينة التفصيلية...' : 'Loading official Accounting & Cashbox Excel workbook sheets...'}</div>`;
  } else if (curTab === 'daily_rev') {
    activeSheetHtml = renderSheetDailyRevenue(ar, wb);
  } else if (curTab === 'cashbox') {
    activeSheetHtml = renderSheetCashbox(ar, wb, true);
  } else if (curTab === 'expenses') {
    activeSheetHtml = renderSheetExpenses(ar, wb);
  } else if (curTab === 'pnl') {
    activeSheetHtml = renderSheetAccPnl(ar, wb);
  } else if (curTab === 'ar_ap') {
    activeSheetHtml = renderSheetArApBalances(ar, wb);
  } else if (curTab === 'boats') {
    activeSheetHtml = renderSheetBoatsPartners(ar, wb);
  } else if (curTab === 'payroll') {
    activeSheetHtml = renderSheetPayroll(ar, wb);
  } else {
    // Default 'all' — Comprehensive Accountant Overview (100% synchronous with STATE.ws + Quick Sheet Tiles)
    activeSheetHtml = `
      ${renderPendingDepositVerificationCard(ar, unvObj)}

      <!-- Live Confirmed Reservations Financial & REST Collection Board -->
      <div class="card" style="margin-bottom:14px;border-color:rgba(16,185,129,0.4);">
        <h3 style="font-size:15px;margin-bottom:6px;color:#34d399;">📋 ${ar ? 'لوحة متابعة الحجوزات المؤكدة والمحصل الفعلي والباقي (REST) والتعديلات' : 'Confirmed Reservations Financial Board — Actual Total, Paid Deposit & Remaining REST'}</h3>
        <p style="font-size:11.5px;color:var(--muted);margin-bottom:10px;">
          Shows reservations confirmed by Sellers &amp; Reservations Manager, actual guest counts (Adults / Kids / Infants), actual collected amounts, remaining pickup/jetty REST, and 1-click flexible settlement.
        </p>
        <div class="res-sheet-wrap" style="max-height:290px;overflow-y:auto;">
          <table class="res-sheet-table" style="min-width:960px;">
            <thead>
              <tr>
                <th>VO.NO</th><th>Date</th><th>Seller</th><th>Guest / Hotel</th><th>Trip</th>
                <th class="grp-pax">Actual PAX</th><th>Actual Total (EGP)</th><th class="grp-inc">Actual Paid</th><th class="grp-bal">Remaining REST</th>
                <th>Workflow / Status</th><th>Settle / Adjust</th>
              </tr>
            </thead>
            <tbody>
              ${pipeline.map((v) => {
                const totEgp = Number(v.actual_total_egp || v.gross_amount_egp || (Number(v.paid_egp_equiv || 0) + Number(v.rest_egp_equiv || 0)));
                const paidEgp = Number(v.paid_egp_equiv || 0);
                const restEgp = Number(v.rest_egp_equiv || 0);
                const adl = Number(v.adults ?? v.total_pax ?? 1);
                const ch = Number(v.children ?? 0);
                const inf = Number(v.infants ?? 0);
                const wf = String(v.workflow_status || v.boarding_status || 'CONFIRMED');
                return `
                  <tr>
                    <td class="c-center"><b>${esc(v.voucher_no)}</b></td>
                    <td class="c-center">${esc(v.trip_date)}</td>
                    <td class="c-center"><b>${esc(v.sales_rep)}</b></td>
                    <td>${esc(v.guest_name || v.hotel_name || '—')}</td>
                    <td>${esc(v.trip_name)}${Number(v.discount_egp || 0) > 0 ? `<div style="font-size:10px;color:#fcd34d;">🎁 Special Discount: -${fmt(v.discount_egp)} EGP (${v.discount_type === 'PERCENT' ? '-' + esc(v.discount_value) + '%' : '-' + esc(v.discount_value) + ' ' + esc(v.discount_currency || 'EUR')})</div>` : ''}</td>
                    <td class="c-center">${adl}A + ${ch}C${inf > 0 ? ' + ' + inf + 'I' : ''}</td>
                    <td class="c-num">${Number(v.discount_egp || 0) > 0 ? `<s style="opacity:0.6;font-size:10.5px;">${fmt(Number(v.list_total_egp || (totEgp + Number(v.discount_egp))))}</s> ` : ''}<b>${fmt(totEgp)}</b></td>
                    <td class="c-num pos">${fmt(paidEgp)}</td>
                    <td class="c-num ${restEgp > 0.5 ? 'neg' : 'pos'}"><b>${restEgp > 0.5 ? fmt(restEgp) + ' EGP' : 'PAID 100%'}</b></td>
                    <td class="c-center"><span class="pill">${esc(wf)}</span></td>
                    <td class="c-center">
                      <button type="button" class="btn btn-amber" onclick='openAdjustVoucherModalById(${Number(v.id)})'>✏️ Adjust / Collect REST</button>
                    </td>
                  </tr>
                `;
              }).join('')}
            </tbody>
          </table>
        </div>
      </div>

      ${(allowances.length || modLogs.length) ? `
        <div class="grid grid-2" style="margin-bottom:14px;">
          <div class="card">
            <h3 style="font-size:14px;margin-bottom:8px;color:var(--cyan);">💸 ${ar ? 'طلبات سلف ودفعات عمولات المناديب خلال الشهر' : 'Seller Mid-Month Commission Allowances / Installments'} (${allowances.length})</h3>
            <div class="table-wrap" style="max-height:240px;">
              <table>
                <thead><tr><th>Date</th><th>Seller</th><th>Amount (EGP)</th><th>Status</th><th>Notes</th><th>Action</th></tr></thead>
                <tbody>
                  ${allowances.length ? allowances.map((a) => `
                    <tr>
                      <td>${esc(a.request_date)}</td>
                      <td><b>@${esc(a.seller_username)}</b> (${esc(a.rep_code)})</td>
                      <td class="num"><b>${fmt(a.amount_egp)} EGP</b></td>
                      <td><span class="pill">${esc(a.status)}</span></td>
                      <td>${esc(a.notes || '—')}</td>
                      <td>
                        ${a.status === 'REQUESTED' ? `
                          <button type="button" class="btn btn-emerald" onclick="decideAllowance(${Number(a.id)}, 'PAID')">✅ Pay</button>
                          <button type="button" class="btn" onclick="decideAllowance(${Number(a.id)}, 'REJECTED')">✕</button>
                        ` : `<span style="font-size:11px;color:var(--muted);">${esc(a.approved_by || 'Settled')}</span>`}
                      </td>
                    </tr>
                  `).join('') : `<tr><td colspan="6" style="color:var(--muted);text-align:center;">No mid-month allowance requests yet</td></tr>`}
                </tbody>
              </table>
            </div>
          </div>

          <div class="card">
            <h3 style="font-size:14px;margin-bottom:8px;color:#fcd34d;">🛡️ ${ar ? 'سجل المراجعة لتعديلات الأفراد وفروق الأعمار والإلغاء الجزئي' : 'Audit Log: PAX / Infant-to-Child Upgrades & Partial Cancellations'} (${modLogs.length})</h3>
            <div class="table-wrap" style="max-height:240px;">
              <table>
                <thead><tr><th>VO.NO</th><th>Change</th><th>PAX</th><th>Delta EGP</th><th>Reason</th><th>By</th></tr></thead>
                <tbody>
                  ${modLogs.length ? modLogs.map((m) => `
                    <tr>
                      <td><b>${esc(m.voucher_no)}</b></td>
                      <td><span class="pill">${esc(m.change_type)}</span></td>
                      <td>${m.old_adults}A+${m.old_children}C+${m.old_infants}I → <b>${m.new_adults}A+${m.new_children}C+${m.new_infants}I</b></td>
                      <td class="num ${Number(m.extra_charge_egp || 0) >= 0 ? 'pos' : 'neg'}"><b>${Number(m.extra_charge_egp || 0) >= 0 ? '+' : ''}${fmt(m.extra_charge_egp)}</b></td>
                      <td>${esc(m.reason)}</td>
                      <td>@${esc(m.actor_username)}</td>
                    </tr>
                  `).join('') : `<tr><td colspan="6" style="color:var(--muted);text-align:center;">No voucher modifications recorded yet</td></tr>`}
                </tbody>
              </table>
            </div>
          </div>
        </div>
      ` : ''}

      ${resAudit.length ? `
      <div class="card" style="margin-bottom:14px;">
        <h3 style="font-size:15px;margin-bottom:6px;">🔗 ${ar ? 'مطابقة وربط حجوزات 2026 الفعلية (مايو – نوفمبر 2026) بالحسابات والأستاذ العام' : 'Actual 2026 Reservations-to-Accounting & Double-Entry GL Reconciliation (May – Nov 2026)'}</h3>
        <p style="font-size:11px;color:var(--muted);margin-bottom:10px;">
          Every executed reservation across Cyrene, Dreams &amp; El Fayrouz, Out Side B2B Agencies, and Discovery is linked 1:1 to Cashbox, VISA POS, B2B AR, Supplier AP, Fleet Boats, and balanced Double-Entry GL Journals (DR == CR = 63,207,105.80 EGP).
        </p>
        <div class="res-sheet-wrap">
          <table class="res-sheet-table" style="min-width:1040px;">
            <thead>
              <tr>
                <th>Month</th><th>Days</th><th>Executed</th><th>&lt;N&gt; Cancelled</th><th class="grp-pax">Executed PAX</th>
                <th>Cyrene</th><th>Dreams/Fayrouz</th><th>Out Side B2B</th><th>Discovery</th>
                <th class="grp-inc">Desk Cash</th><th class="grp-inc">Jetty REST</th><th>AR Credit</th>
                <th class="grp-bal">Total Revenue</th><th class="grp-exp">Direct COGS</th><th class="grp-inc">Gross Margin</th><th>GL Journals</th>
              </tr>
            </thead>
            <tbody>
              ${resAudit.map((m) => `
                <tr>
                  <td class="c-center"><b style="cursor:pointer;color:var(--cyan);text-decoration:underline;" onclick="STATE.accSheetTab='daily_rev';reloadWorkbookSheets({month:'${esc(m.period_month)}'})">${esc(m.period_month)}</b></td>
                  <td class="c-center">${m.days_covered}</td>
                  <td class="c-num pos">${fmt(m.executed_vouchers)}</td>
                  <td class="c-num neg">${fmt(m.cancelled_vouchers)} (${fmt(m.cancelled_pax)}p)</td>
                  <td class="c-num"><b>${fmt(m.executed_pax)}</b></td>
                  <td class="c-num">${fmt(m.cyrene_pax)}</td>
                  <td class="c-num">${fmt(m.dreams_fayrouz_pax)}</td>
                  <td class="c-num">${fmt(m.outside_b2b_pax)}</td>
                  <td class="c-num">${fmt(m.discovery_pax)}</td>
                  <td class="c-num">${fmt(m.cash_paid_at_desk_egp)}</td>
                  <td class="c-num">${fmt(m.jetty_rest_cash_egp)}</td>
                  <td class="c-num" style="color:#fcd34d;">${fmt(m.ar_b2b_credit_egp)}</td>
                  <td class="c-num"><b>${fmt(m.total_accrued_rev_egp)}</b></td>
                  <td class="c-num">${fmt(m.direct_trip_cogs_egp)}</td>
                  <td class="c-num pos"><b>${fmt(m.gross_operating_margin_egp)}</b></td>
                  <td class="c-center"><span class="pill">${m.gl_journal_entries_count} JEs ✓</span></td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
      </div>` : ''}

      ${glJ.length ? `
      <div class="card" style="margin-bottom:14px;">
        <h3 style="font-size:14px;margin-bottom:8px;">⚖️ ${ar ? 'دفتر القيود اليومية المزدوجة المتوازنة (Double-Entry General Ledger)' : 'Balanced Double-Entry General Ledger Journals (DR == CR Verified)'}</h3>
        <div class="table-wrap" style="max-height:240px;">
          <table>
            <thead><tr><th>Journal #</th><th>Date</th><th>Description</th><th>Lines</th><th>Total Debit (EGP)</th><th>Total Credit (EGP)</th></tr></thead>
            <tbody>
              ${glJ.map((j) => `
                <tr>
                  <td><b>${esc(j.entry_no)}</b></td><td>${esc(j.entry_date)}</td><td>${esc(j.description_en)}</td>
                  <td class="num">${j.lines_count}</td>
                  <td class="num pos">${fmt(j.total_debit_egp, 2)}</td>
                  <td class="num pos">${fmt(j.total_credit_egp, 2)}</td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
      </div>` : ''}

      <div class="grid grid-2" style="margin-bottom:14px;">
        <div class="card">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:8px;">
            <h3 style="font-size:14px;">🤝 AR Clients &amp; AP Suppliers Sub-Ledgers (63 Accounts)</h3>
            <div style="display:flex;gap:5px;">
              <button type="button" class="btn" style="padding:4px 8px;font-size:11px;" onclick="STATE.accSheetTab='ar_ap';renderApp();">📗 ${ar ? 'شيت العملاء والموردين' : 'Full Sheet'}</button>
              <button type="button" class="btn btn-emerald" style="padding:4px 9px;font-size:11px;" onclick="STATE.activeTab='accounts_hub';renderApp();">📒 ${ar ? 'دليل الأرصدة' : 'All Accounts'}</button>
            </div>
          </div>
          <div class="table-wrap" style="max-height:310px;">
            <table>
              <thead><tr><th>Party</th><th>Type</th><th>Total Debit</th><th>Total Credit</th><th>Balance (EGP)</th></tr></thead>
              <tbody>
                ${cps.map((c) => {
                  const cCode = String(c.code || '');
                  const mappedType = cCode.startsWith('AP_') ? 'SUPPLIER' : (cCode.startsWith('PA_') ? 'PARTNER' : 'CLIENT_AR');
                  return `
                  <tr style="cursor:pointer;" onclick="openEntityDossier('${mappedType}', '${esc(cCode)}')" title="Click to open Statement &amp; Installments">
                    <td><b style="color:var(--cyan);text-decoration:underline;">${esc(c.name_ar)}</b></td>
                    <td><span class="pill">${esc(c.party_type)}</span></td>
                    <td class="num">${fmt(c.total_debit_egp)}</td>
                    <td class="num">${fmt(c.total_credit_egp)}</td>
                    <td class="num ${c.current_balance_egp >= 0 ? 'pos' : 'neg'}">${fmt(c.current_balance_egp)}</td>
                  </tr>
                `;
                }).join('')}
              </tbody>
            </table>
          </div>
        </div>

        <div class="card">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:8px;">
            <h3 style="font-size:14px;">👥 Monthly Staff Payroll &amp; Commissions (SALERY)</h3>
            <div style="display:flex;gap:5px;">
              <button type="button" class="btn" style="padding:4px 8px;font-size:11px;" onclick="STATE.accSheetTab='payroll';renderApp();">📗 ${ar ? 'شيت المرتبات الكامل' : 'Full SALERY Sheet'}</button>
              <button type="button" class="btn btn-primary" style="padding:4px 9px;font-size:11px;" onclick="STATE.accountsFilterType='STAFF';STATE.accountsDir=null;STATE.activeTab='accounts_hub';renderApp();">👷 ${ar ? 'كشوف الموظفين' : 'Staff Statements'}</button>
            </div>
          </div>
          <div class="table-wrap" style="max-height:310px;">
            <table>
              <thead>
                <tr>
                  <th>Month</th><th>Employee</th><th>Role</th><th>Days</th>
                  <th>Base Salary</th><th>Commission</th><th>Advances / Deductions</th><th>Net Pay (EGP)</th>
                </tr>
              </thead>
              <tbody>
                ${pay.map((p) => `
                  <tr style="${p.id ? 'cursor:pointer;' : ''}" ${p.id ? `onclick="openPayrollRowDossier(${Number(p.id)}, '${esc(p.emp_name_ar || '')}')"` : ''}>
                    <td>${esc(p.period_month)}</td>
                    <td><b style="${p.id ? 'color:var(--cyan);text-decoration:underline;' : ''}">${esc(p.emp_name_ar)}</b></td>
                    <td>${esc(p.job_title_ar)}</td>
                    <td class="num">${fmt(p.worked_days)}</td>
                    <td class="num">${fmt(p.base_salary_egp)}</td>
                    <td class="num" style="color:var(--cyan);">${fmt(p.commission_egp)}</td>
                    <td class="num neg">${fmt(p.advances_deductions_egp)}</td>
                    <td class="num pos"><b>${fmt(p.net_pay_egp)}</b></td>
                  </tr>
                `).join('')}
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <div class="grid grid-2">
        <div class="card">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
            <h3 style="font-size:14px;">🧾 Latest Daily Expense Vouchers (اذن صرف)</h3>
            <button type="button" class="btn" style="padding:3px 8px;font-size:11px;" onclick="STATE.accSheetTab='expenses';renderApp();">📗 ${ar ? 'شيت أذون الصرف' : 'Open Sheet'}</button>
          </div>
          <div class="table-wrap" style="max-height:280px;">
            <table>
              <thead><tr><th>Date</th><th>#</th><th>Description</th><th>Total EGP</th></tr></thead>
              <tbody>
                ${exps.map((x) => `
                  <tr><td>${esc(x.exp_date)}</td><td>${esc(x.voucher_seq)}</td><td>${esc(x.description)}</td><td class="num">${fmt(x.total_egp)}</td></tr>
                `).join('')}
              </tbody>
            </table>
          </div>
        </div>
        <div class="card">
          <h3 style="font-size:14px;margin-bottom:8px;">🗄️ Ingested Google Drive Workbooks Catalog (${etl.length})</h3>
          <div class="table-wrap" style="max-height:280px;">
            <table>
              <thead><tr><th>Workbook</th><th>Category</th><th>Rows</th><th>Status</th></tr></thead>
              <tbody>
                ${etl.map((w) => `
                  <tr>
                    <td style="max-width:220px;overflow:hidden;text-overflow:ellipsis;">${esc(w.rel_path)}</td>
                    <td>${esc(w.category)}</td>
                    <td class="num">${fmt(w.rows_ingested)}</td>
                    <td><span class="pill" style="${w.status.includes('RESTRICTED') ? 'color:#fcd34d;border-color:#f59e0b;' : ''}">${esc(w.status)}</span></td>
                  </tr>
                `).join('')}
              </tbody>
            </table>
          </div>
        </div>
      </div>
    `;
  }

  return `
    <!-- Excel Workbook Formula & Month Control Header -->
    <div class="excel-formula-bar">
      <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
        <span class="excel-fx-tag">fx =SUM(ACCOUNTING_WORKBOOK)</span>
        <label style="margin:0;font-weight:900;color:var(--text);">📅 ${ar ? 'دفتر شهر:' : 'Workbook Month:'}</label>
        <select style="width:auto;padding:5px 10px;font-weight:900;" onchange="reloadWorkbookSheets({month:this.value})">
          ${availMonths.map((m) => `<option value="${esc(m)}" ${activeMo === m ? 'selected' : ''}>${esc(m)}</option>`).join('')}
        </select>
        <span style="font-size:11.5px;color:var(--muted);font-weight:700;">
          💱 1$ = <b>${fmt(fx.USD || 50)}</b> LE • 1€ = <b>${fmt(fx.EUR || 57)}</b> LE • 1£ = <b>${fmt(fx.GBP || 65)}</b> LE
        </span>
      </div>
      <div style="display:flex;gap:6px;flex-wrap:wrap;">
        <a class="btn btn-primary" style="padding:5px 9px;font-size:11.5px;" href="${exportUrl('res_accounting_2026', 'xlsx')}">🔗 May–Nov GL (.xlsx)</a>
        <a class="btn btn-emerald" style="padding:5px 9px;font-size:11.5px;" href="${exportUrl('pnl', 'xlsx')}">⬇ P&amp;L (.xlsx)</a>
        <a class="btn btn-emerald" style="padding:5px 9px;font-size:11.5px;" href="${exportUrl('cashflow', 'xlsx')}">⬇ Cashbox (.xlsx)</a>
        <a class="btn" style="padding:5px 9px;font-size:11.5px;" href="${exportUrl('full_data_pack', 'xlsx')}">⬇ AR/AP &amp; Payroll (.xlsx)</a>
      </div>
    </div>

    ${renderAccWorkbookTabsBar(ar, 'top-attached')}

    <div style="margin-top:10px;margin-bottom:10px;">
      ${activeSheetHtml}
    </div>

    ${renderAccWorkbookTabsBar(ar, '')}
  `;
}

function renderTreasurySafe(ar) {
  ensureWorkbookSheetsLoaded();
  const wb = STATE.workbookData || {};
  const availMonths = (wb.available_months && wb.available_months.length)
    ? wb.available_months
    : ['2026-11', '2026-10', '2026-09', '2026-08', '2026-07', '2026-06', '2026-05'];
  const activeMo = wb.active_month || STATE.wbMonth || '2026-10';
  const fx = wb.fx_rates || { USD: 50, EUR: 57, GBP: 65 };

  return `
    <div class="excel-formula-bar" style="border-radius:9px;border-bottom:1px solid rgba(125,211,252,0.26);margin-bottom:10px;">
      <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
        <span class="excel-fx-tag">fx =CASHBOX_SAFE(${esc(activeMo)})</span>
        <label style="margin:0;font-weight:900;color:var(--text);">📅 ${ar ? 'شيت خزينة شهر:' : 'Cashbox Month:'}</label>
        <select style="width:auto;padding:5px 10px;font-weight:900;" onchange="reloadWorkbookSheets({month:this.value})">
          ${availMonths.map((m) => `<option value="${esc(m)}" ${activeMo === m ? 'selected' : ''}>${esc(m)}</option>`).join('')}
        </select>
        <span style="font-size:11.5px;color:var(--muted);font-weight:700;">
          💱 1$ = <b>${fmt(fx.USD || 50)}</b> LE • 1€ = <b>${fmt(fx.EUR || 57)}</b> LE • 1£ = <b>${fmt(fx.GBP || 65)}</b> LE
        </span>
      </div>
      ${hasPerm('gl.view_all_ledgers') ? `
        <button type="button" class="btn btn-emerald" style="padding:5px 10px;font-size:11.5px;" onclick="openOfficialWorkbookSheet('accounting','daily_rev')">
          📗 ${ar ? 'فتح باقي شيتات المحاسبة (8 شيتات)' : 'Open Full 8-Sheet Accounting Workbook'}
        </button>
      ` : ''}
    </div>
    ${renderSheetCashbox(ar, wb, true)}
  `;
}

async function submitSafeTx(e) {
  e.preventDefault();
  const res = await apiPost({
    action: 'record_safe_tx',
    safe_code: document.getElementById('txSafe').value,
    tx_type: document.getElementById('txType').value,
    currency: document.getElementById('txCurr').value,
    amount: document.getElementById('txAmt').value,
    description: document.getElementById('txDesc').value
  });
  if (res.ok) {
    STATE.workbookData = null;
    showToast('Safe balance & expense ledger updated!');
    await loadUserData();
  }
}

function openMobileMoreDrawer() {
  const modal = document.getElementById('mobileMoreDrawerModal');
  const title = document.getElementById('mobileMoreTitle');
  const body = document.getElementById('mobileMoreBody');
  if (!modal || !body) return;
  const ar = STATE.lang === 'ar';
  const tabs = buildTabsForUser();
  const pillars = getDepartmentPillarsForTabs(tabs, ar);
  if (title) title.textContent = ar ? '📱 القائمة السريعة — جميع الأقسام والشيتات' : '📱 Quick Menu — All Departments & Sheets';

  const quickSearchBtnHtml = `
    <div style="display:flex;gap:6px;flex-wrap:wrap;">
      <button type="button" class="btn btn-primary" style="flex:1;justify-content:center;padding:9px 12px;font-weight:900;" onclick="document.getElementById('mobileMoreDrawerModal').style.display='none';openQuickJumpModal('');">
        🔍 ${ar ? 'بحث وانتقال فوري لأي شيت أو حساب' : 'Instant Search & Quick Jump'}
      </button>
      ${Array.isArray(STATE.navHistory) && STATE.navHistory.length > 0 ? `<button type="button" class="btn" style="padding:9px 12px;font-weight:800;" onclick="document.getElementById('mobileMoreDrawerModal').style.display='none';goBackErpNav();">← ${ar ? 'رجوع' : 'Back'}</button>` : ''}
    </div>
  `;

  if (pillars.length > 1) {
    body.innerHTML = quickSearchBtnHtml + pillars.map((p) => `
      <div style="padding:9px 10px;border-radius:12px;border:1px solid var(--border);background:rgba(8,26,45,0.55);">
        <div style="font-size:12px;font-weight:900;color:var(--cyan);margin-bottom:7px;display:flex;justify-content:space-between;align-items:center;">
          <span>${esc(p.ico)} ${esc(p.title)}</span>
          <span style="font-size:10.5px;color:var(--muted);">${esc(p.sub)}</span>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:6px;">
          ${p.tabs.map((t) => `
            <button type="button" class="btn ${STATE.activeTab === t.id ? 'btn-primary' : ''}" style="justify-content:flex-start;padding:9px 10px;font-size:12px;font-weight:800;border-radius:10px;" onclick="document.getElementById('mobileMoreDrawerModal').style.display='none';navigateErpTab('${esc(t.id)}');">
              <span style="font-size:16px;">${esc(t.ico || '📋')}</span>
              <span style="text-align:start;white-space:normal;line-height:1.2;">${esc(t.short || t.label)}</span>
            </button>
          `).join('')}
        </div>
      </div>
    `).join('');
  } else {
    body.innerHTML = quickSearchBtnHtml + `<div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">` + tabs.map((t) => `
      <button type="button" class="btn ${STATE.activeTab === t.id ? 'btn-primary' : ''}" style="justify-content:flex-start;padding:11px 12px;font-size:12.5px;font-weight:800;border-radius:12px;" onclick="document.getElementById('mobileMoreDrawerModal').style.display='none';navigateErpTab('${esc(t.id)}');">
        <span style="font-size:17px;">${esc(t.ico || '📋')}</span>
        <span style="text-align:start;white-space:normal;line-height:1.2;">${esc(t.short || t.label)}</span>
      </button>
    `).join('') + `</div>`;
  }
  modal.style.display = 'flex';
}

function toggleResFocusSheet() {
  STATE.resFocusSheet = !STATE.resFocusSheet;
  if (document.body && document.body.classList) {
    document.body.classList.toggle('res-focus-sheet', Boolean(STATE.resFocusSheet && STATE.activeTab === 'vouchers_ops'));
  }
  renderApp();
}

function toggleResDateCollapse(dateIso) {
  if (!dateIso) return;
  if (!STATE.collapsedResDates) STATE.collapsedResDates = {};
  const nextCollapsed = !STATE.collapsedResDates[dateIso];
  STATE.collapsedResDates[dateIso] = nextCollapsed;
  const rows = typeof document.querySelectorAll === 'function' ? document.querySelectorAll(`[data-res-day-row="${dateIso}"]`) : [];
  if (rows.length > 0) {
    rows.forEach((el) => { el.style.display = nextCollapsed ? 'none' : ''; });
    const btn = document.getElementById('res-collapse-btn-' + dateIso);
    if (btn) {
      const cnt = btn.getAttribute('data-cnt') || '';
      const ar = STATE.lang === 'ar';
      btn.innerHTML = nextCollapsed
        ? `▶ ${ar ? `عرض (${cnt})` : `Expand (${cnt})`}`
        : `▼ ${ar ? 'طي اليوم' : 'Collapse'}`;
    }
    return;
  }
  renderApp();
}

function collapseAllResDates(shouldCollapse) {
  const data = STATE.resSheetData || {};
  const days = data.days_grouped || [];
  const nextMap = {};
  if (shouldCollapse) {
    days.forEach((d) => { if (d && d.date) nextMap[d.date] = true; });
  }
  STATE.collapsedResDates = nextMap;
  renderApp();
}

function jumpToTodayReservations() {
  const data = STATE.resSheetData || {};
  const todayIso = data.ref_today || '<?= gmdate('Y-m-d') ?>';
  STATE.activeTab = 'vouchers_ops';
  STATE.resSubView = 'sheet';
  STATE.resDateFrom = '';
  STATE.resDateTo = '';
  if (STATE.collapsedResDates && STATE.collapsedResDates[todayIso]) {
    delete STATE.collapsedResDates[todayIso];
  }
  return reloadReservationsSheet({ horizon: 'current', date: todayIso, date_from: '', date_to: '', month: 'ALL', page: 1 });
}

function applyResDateRangeFilter() {
  const df = (document.getElementById('resFilterDateFrom') && document.getElementById('resFilterDateFrom').value) || '';
  const dt = (document.getElementById('resFilterDateTo') && document.getElementById('resFilterDateTo').value) || '';
  if (!df && !dt) return;
  STATE.collapsedResDates = {};
  reloadReservationsSheet({ horizon: 'date_range', date: '', date_from: df, date_to: dt, month: 'ALL', page: 1 });
}

function stepCalendarMonth(ymOrDelta, maybeDelta) {
  if (typeof ymOrDelta === 'number' && maybeDelta === undefined) {
    const cur = (STATE.resCalendarMonth && /^\d{4}-\d{2}$/.test(STATE.resCalendarMonth)) ? STATE.resCalendarMonth : '2026-11';
    STATE.resCalendarMonth = stepCalendarMonth(cur, ymOrDelta);
    renderApp();
    return STATE.resCalendarMonth;
  }
  const m = /^(\d{4})-(\d{2})$/.exec(String(ymOrDelta || ''));
  const baseY = m ? Number(m[1]) : 2026;
  const baseM = m ? (Number(m[2]) - 1) : 10;
  const d = new Date(Date.UTC(baseY, baseM + Number(maybeDelta || 0), 1));
  return `${d.getUTCFullYear()}-${String(d.getUTCMonth() + 1).padStart(2, '0')}`;
}

function renderInteractiveResCalendarHtml(data, ar) {
  const todayIso = data.ref_today || '<?= gmdate('Y-m-d') ?>';
  const defaultMo = (data.active_date && data.active_date.length >= 7)
    ? data.active_date.slice(0, 7)
    : (data.active_month || todayIso.slice(0, 7));
  const calMo = (STATE.resCalendarMonth && /^\d{4}-\d{2}$/.test(STATE.resCalendarMonth))
    ? STATE.resCalendarMonth
    : defaultMo;

  const calMap = data.calendar_days_map || {};
  // Fallback merge from `month_days_strip` if `calendar_days_map` wasn't populated yet
  (data.month_days_strip || []).forEach((d) => {
    if (d && d.date && !calMap[d.date]) {
      calMap[d.date] = { date: d.date, rows_count: d.rows_count, active_count: d.rows_count, pax_count: d.pax_count, time_bucket: d.time_bucket };
    }
  });

  const [yrNum, moNum] = calMo.split('-').map(Number);
  const firstDow = new Date(Date.UTC(yrNum, moNum - 1, 1)).getUTCDay(); // 0=Sun..6=Sat
  const daysInMo = new Date(Date.UTC(yrNum, moNum, 0)).getUTCDate();
  const monthNamesEn = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
  const monthNamesAr = ['يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];
  const dowLabels = ar
    ? ['الأحد', 'الإثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت']
    : ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

  const prevMo = stepCalendarMonth(calMo, -1);
  const nextMo = stepCalendarMonth(calMo, 1);

  const cells = [];
  for (let b = 0; b < firstDow; b++) {
    cells.push(`<div class="res-cal-cell is-empty"></div>`);
  }
  let moBookings = 0;
  let moPax = 0;
  for (let day = 1; day <= daysInMo; day++) {
    const dIso = `${calMo}-${String(day).padStart(2, '0')}`;
    const info = calMap[dIso] || null;
    const cnt = info ? Number(info.active_count ?? info.rows_count ?? 0) : 0;
    const totalCnt = info ? Number(info.rows_count || 0) : 0;
    const pax = info ? Number(info.pax_count || 0) : 0;
    moBookings += totalCnt;
    moPax += pax;
    const isToday = dIso === todayIso;
    const isSelected = data.active_date === dIso && (data.horizon === 'day_sheet' || data.horizon === 'current');
    const cls = [
      'res-cal-cell',
      totalCnt > 0 ? 'has-trips' : '',
      isToday ? 'is-today' : '',
      isSelected ? 'is-active' : ''
    ].filter(Boolean).join(' ');
    cells.push(`
      <button type="button" class="${cls}" onclick="STATE.resCalendarMonth='${esc(calMo)}';reloadReservationsSheet({horizon:'day_sheet', date:'${esc(dIso)}', date_from:'', date_to:'', page:1})">
        <div style="display:flex;justify-content:space-between;align-items:center;width:100%;gap:2px;">
          <span style="font-size:12.5px;font-weight:900;color:${isToday ? '#6ee7b7' : (totalCnt > 0 ? '#f8fafc' : 'var(--muted)')};">${day}</span>
          ${isToday ? `<span style="font-size:8.5px;font-weight:900;padding:1px 4px;border-radius:4px;background:#10b981;color:#041322;">${ar ? 'اليوم' : 'TODAY'}</span>` : ''}
        </div>
        ${totalCnt > 0 ? `
          <div style="width:100%;margin-top:3px;">
            <div style="font-size:10.5px;font-weight:900;color:#fde68a;line-height:1.15;">🎫 ${fmt(cnt || totalCnt)} ${ar ? 'حجز' : 'Vou'}</div>
            <div style="font-size:9.5px;font-weight:800;color:#7dd3fc;line-height:1.15;">👥 ${fmt(pax)} PAX</div>
          </div>
        ` : `<div style="font-size:9.5px;color:var(--muted);opacity:0.45;">—</div>`}
      </button>
    `);
  }

  return `
    <div class="res-cal-drawer">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;">
        <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
          <button type="button" class="btn" style="padding:5px 10px;font-size:11.5px;" onclick="STATE.resCalendarMonth='${esc(prevMo)}';renderApp();">◀ ${esc(prevMo)}</button>
          <span style="font-size:14px;font-weight:900;color:#7dd3fc;padding:0 6px;">
            📅 ${esc(ar ? monthNamesAr[moNum - 1] : monthNamesEn[moNum - 1])} ${yrNum}
            <span style="font-size:11.5px;color:#fde68a;">(${fmt(moBookings)} ${ar ? 'حجز' : 'Vou'} • ${fmt(moPax)} PAX)</span>
          </span>
          <button type="button" class="btn" style="padding:5px 10px;font-size:11.5px;" onclick="STATE.resCalendarMonth='${esc(nextMo)}';renderApp();">${esc(nextMo)} ▶</button>
        </div>
        <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
          <button type="button" class="btn btn-emerald" style="padding:5px 10px;font-size:11.5px;font-weight:900;" onclick="STATE.resCalendarMonth='${esc(todayIso.slice(0, 7))}';jumpToTodayReservations();">🟢 ${ar ? `رحلات اليوم (${esc(todayIso)})` : `Today (${esc(todayIso)})`}</button>
          <button type="button" class="btn btn-primary" style="padding:5px 10px;font-size:11.5px;" onclick="openFullMonthReservationSheet('${esc(calMo)}')">📗 ${ar ? `فتح شيت شهر ${esc(calMo)} بالكامل` : `Open Full ${esc(calMo)} Sheet`}</button>
          <button type="button" class="btn" style="padding:5px 9px;font-size:11px;" onclick="STATE.resCalendarOpen=false;renderApp();">✕ ${ar ? 'إغلاق التقويم' : 'Close'}</button>
        </div>
      </div>
      <div class="res-cal-grid">
        ${dowLabels.map((d) => `<div class="res-cal-dow">${esc(d)}</div>`).join('')}
        ${cells.join('')}
      </div>
    </div>
  `;
}

function buildResSheetQueryParams(overrides = {}) {
  const q = {
    action: 'reservations_sheet_hub',
    horizon: STATE.resHorizon || 'auto',
    date: STATE.resDate || '',
    date_from: STATE.resDateFrom || '',
    date_to: STATE.resDateTo || '',
    month: STATE.resMonth || 'ALL',
    section: STATE.resSection || 'ALL',
    executor: STATE.resExecutor || 'ALL',
    seller: STATE.resSeller || 'ALL',
    state: STATE.resState || 'ALL',
    q: STATE.resSearch || '',
    page: STATE.resPage || 1,
    ...overrides
  };
  return q;
}

let RES_SHEET_FETCH_SEQ = 0;
async function reloadReservationsSheet(overrides = {}) {
  if (overrides.horizon !== undefined) STATE.resHorizon = overrides.horizon;
  if (overrides.date !== undefined) STATE.resDate = overrides.date;
  if (overrides.date_from !== undefined) STATE.resDateFrom = overrides.date_from;
  if (overrides.date_to !== undefined) STATE.resDateTo = overrides.date_to;
  if (overrides.month !== undefined) STATE.resMonth = overrides.month;
  if (overrides.section !== undefined) STATE.resSection = overrides.section;
  if (overrides.executor !== undefined) STATE.resExecutor = overrides.executor;
  if (overrides.seller !== undefined) STATE.resSeller = overrides.seller;
  if (overrides.state !== undefined) STATE.resState = overrides.state;
  if (overrides.q !== undefined) STATE.resSearch = overrides.q;
  if (overrides.page !== undefined) STATE.resPage = overrides.page;
  if (overrides.drillLabel !== undefined) STATE.resDrillLabel = overrides.drillLabel;
  if (overrides.horizon && overrides.horizon !== 'date_range' && overrides.date_from === undefined) {
    STATE.resDateFrom = '';
    STATE.resDateTo = '';
  }
  const seq = ++RES_SHEET_FETCH_SEQ;
  const res = await apiGet(buildResSheetQueryParams());
  if (seq !== RES_SHEET_FETCH_SEQ) return;
  if (res && res.ok) {
    STATE.resSheetData = res;
    if (res.horizon) STATE.resHorizon = res.horizon;
    if (res.active_date !== undefined) STATE.resDate = res.active_date || '';
    if (res.active_month && res.horizon === 'month_sheet') STATE.resMonth = res.active_month;
    if (res.active_date && res.active_date.length >= 7) {
      STATE.resCalendarMonth = res.active_date.slice(0, 7);
    } else if (res.active_month && /^\d{4}-\d{2}$/.test(res.active_month)) {
      STATE.resCalendarMonth = res.active_month;
    }
  }
  renderApp();
}

function drillDownToReservations(opts = {}) {
  pushErpNavSnapshot();
  STATE.activeTab = 'vouchers_ops';
  STATE.resSubView = opts.subView || 'sheet';
  STATE.collapsedResDates = {};
  const labelObj = (opts.labelEn || opts.labelAr) ? { en: opts.labelEn || opts.labelAr, ar: opts.labelAr || opts.labelEn } : null;
  return reloadReservationsSheet({
    horizon: opts.horizon || (opts.date ? 'day_sheet' : (opts.month && opts.month !== 'ALL' ? 'month_sheet' : 'all')),
    date: opts.date || '',
    date_from: opts.date_from || '',
    date_to: opts.date_to || '',
    month: opts.month || 'ALL',
    section: opts.section || 'ALL',
    executor: opts.executor || 'ALL',
    seller: opts.seller || 'ALL',
    state: opts.state || 'ALL',
    q: opts.q || '',
    drillLabel: labelObj,
    page: 1
  });
}

function clearReservationsDrillDown() {
  STATE.resDrillLabel = null;
  return reloadReservationsSheet({
    horizon: 'month_sheet',
    month: STATE.resMonth && STATE.resMonth !== 'ALL' ? STATE.resMonth : '2026-11',
    date: '',
    date_from: '',
    date_to: '',
    section: 'ALL',
    executor: 'ALL',
    seller: 'ALL',
    state: 'ALL',
    q: '',
    drillLabel: null,
    page: 1
  });
}

function jumpToReservationsHorizon(horizon, dateStr = '') {
  pushErpNavSnapshot();
  STATE.activeTab = 'vouchers_ops';
  STATE.resPage = 1;
  STATE.resSubView = 'sheet';
  STATE.resDateFrom = '';
  STATE.resDateTo = '';
  STATE.resDrillLabel = null;
  return reloadReservationsSheet({ horizon, date: dateStr, date_from: '', date_to: '', seller: 'ALL', q: '', drillLabel: null, page: 1 });
}

function openFullMonthReservationSheet(monthCode = '2026-11') {
  pushErpNavSnapshot();
  STATE.activeTab = 'vouchers_ops';
  STATE.resPage = 1;
  STATE.resSubView = 'sheet';
  STATE.resDateFrom = '';
  STATE.resDateTo = '';
  STATE.collapsedResDates = {};
  STATE.resCalendarMonth = monthCode;
  STATE.resDrillLabel = null;
  return reloadReservationsSheet({ horizon: 'month_sheet', month: monthCode, date: '', date_from: '', date_to: '', seller: 'ALL', q: '', drillLabel: null, page: 1 });
}

function exportCurrentResSheetCsv() {
  const qp = buildResSheetQueryParams({ action: 'export_reservations_sheet_csv' });
  const qs = new URLSearchParams(qp).toString();
  window.open('/handlers/erp_api.php?' + qs, '_blank', 'noopener');
}

function synthesizeSheetFallbackFromWs(ws, ar) {
  const rawList = (ws && ws.vouchers) || [];
  const todayIso = '<?= gmdate('Y-m-d') ?>';
  const rows = rawList.map((v) => {
    const adl = Number(v.adults ?? v.total_pax ?? 1);
    const ch = Number(v.children ?? 0);
    const inf = Number(v.infants ?? 0);
    const restEgp = Number(v.rest_egp_equiv || 0);
    const paidEgp = Number(v.paid_egp_equiv || v.desk_paid_egp || v.deposit_egp_equiv || 0);
    const bState = String(v.booking_state || 'EXECUTED').toUpperCase();
    const isCancel = bState.startsWith('CANCEL');
    const tDate = String(v.trip_date || todayIso);
    return {
      ...v,
      adults: adl,
      children: ch,
      infants: inf,
      total_pax: Number(v.total_pax ?? (adl + ch + inf)),
      snork_pax: Number(v.snork_pax || 0),
      intro1_pax: Number(v.intro1_pax || 0),
      intro2_pax: Number(v.intro2_pax || 0),
      dives_pax: Number(v.dives_pax || 0),
      nat_short: v.nat_short || (v.nationality ? String(v.nationality).slice(0, 7).toUpperCase() : '—'),
      rest_sheet_display: v.rest_sheet_display || (restEgp > 0.5 ? `${fmt(restEgp)} LE` : 'PAID'),
      executor_display: v.executor_display || v.executor || v.vessel_code || 'SEA COLLEGE',
      sales_display: v.sales_display || v.sales_rep || 'CENTER',
      notes_sheet_display: v.notes_sheet_display || (paidEgp > 0.5 ? `${fmt(paidEgp)} LE` : (v.modification_note || '—')),
      sheet_section_key: v.sheet_section_key || 'CYRENE_ISLAND',
      sheet_section_icon: v.sheet_section_icon || '⚓',
      sheet_section_en: v.sheet_section_en || 'RESERVATIONS SHEET',
      sheet_section_ar: v.sheet_section_ar || 'شيت الحجوزات والتشغيل',
      row_style: v.row_style || (isCancel ? 'CANCELLED' : (String(v.workflow_status || '') === 'AWAITING_SELLER_CONFIRM' ? 'AWAITING_SELLER_CONFIRM' : 'NORMAL')),
      time_bucket: v.time_bucket || (tDate < todayIso ? 'PAST' : (tDate > todayIso ? 'FUTURE' : 'CURRENT'))
    };
  });

  const activeRows = rows.filter((r) => r.row_style !== 'CANCELLED');
  const curRows = activeRows.filter((r) => r.time_bucket === 'CURRENT');
  const futRows = activeRows.filter((r) => r.time_bucket === 'FUTURE');
  const pastRows = activeRows.filter((r) => r.time_bucket === 'PAST');
  const sumPax = (arr) => arr.reduce((acc, x) => acc + Number(x.total_pax || 0), 0);
  const sumRest = (arr) => arr.reduce((acc, x) => acc + Number(x.rest_egp_equiv || 0), 0);
  const sumRev = (arr) => arr.reduce((acc, x) => acc + Number(x.actual_total_egp || x.estimated_revenue_egp || 0), 0);

  const tl = (ws && ws.reservations_timeline) || {
    current_today: { date: todayIso, vouchers_count: curRows.length, total_pax: sumPax(curRows), rest_egp: sumRest(curRows), rev_egp: sumRev(curRows) },
    future_upcoming: { vouchers_count: futRows.length, total_pax: sumPax(futRows), rest_egp: sumRest(futRows), rev_egp: sumRev(futRows), next_date: futRows[0] ? futRows[0].trip_date : '' },
    past_completed: { vouchers_count: pastRows.length, total_pax: sumPax(pastRows), rest_egp: sumRest(pastRows), rev_egp: sumRev(pastRows), latest_date: pastRows[0] ? pastRows[0].trip_date : '' }
  };

  const exMap = {};
  activeRows.forEach((r) => {
    const ex = r.executor_display || 'SEA COLLEGE';
    if (!exMap[ex]) {
      exMap[ex] = { executor: ex, vouchers_count: 0, adl: 0, ch: 0, inf: 0, total_pax: 0, snk: 0, intro1: 0, intro2: 0, diver: 0, rest_egp: 0, rows: [] };
    }
    exMap[ex].vouchers_count += 1;
    exMap[ex].adl += Number(r.adults || 0);
    exMap[ex].ch += Number(r.children || 0);
    exMap[ex].inf += Number(r.infants || 0);
    exMap[ex].total_pax += Number(r.total_pax || 0);
    exMap[ex].snk += Number(r.snork_pax || 0);
    exMap[ex].intro1 += Number(r.intro1_pax || 0);
    exMap[ex].intro2 += Number(r.intro2_pax || 0);
    exMap[ex].diver += Number(r.dives_pax || 0);
    exMap[ex].rest_egp += Number(r.rest_egp_equiv || 0);
    exMap[ex].rows.push(r);
  });

  const transfers = [...activeRows].sort((a, b) => String(a.pickup_time || '99:99').localeCompare(String(b.pickup_time || '99:99')));

  return {
    ref_today: todayIso,
    horizon: STATE.resHorizon === 'auto' ? 'all' : STATE.resHorizon,
    active_date: STATE.resDate || todayIso,
    active_weekday_ar: '',
    prev_active_date: '',
    next_active_date: '',
    page: 1,
    total_pages: 1,
    timeline_summary: tl,
    sheet_totals: {
      total_rows: rows.length,
      active_vouchers: activeRows.length,
      cancelled_vouchers: rows.length - activeRows.length,
      adl: activeRows.reduce((s, r) => s + Number(r.adults || 0), 0),
      ch: activeRows.reduce((s, r) => s + Number(r.children || 0), 0),
      inf: activeRows.reduce((s, r) => s + Number(r.infants || 0), 0),
      total_pax: sumPax(activeRows),
      snk: activeRows.reduce((s, r) => s + Number(r.snork_pax || 0), 0),
      intro1: activeRows.reduce((s, r) => s + Number(r.intro1_pax || 0), 0),
      intro2: activeRows.reduce((s, r) => s + Number(r.intro2_pax || 0), 0),
      diver: activeRows.reduce((s, r) => s + Number(r.dives_pax || 0), 0),
      rev_egp: sumRev(activeRows),
      paid_egp: activeRows.reduce((s, r) => s + Number(r.paid_egp_equiv || 0), 0),
      rest_egp: sumRest(activeRows)
    },
    recent_dates: [],
    available_months: [],
    available_executors: Object.keys(exMap),
    rows,
    sections_grouped: rows.length ? [{
      section_key: 'CYRENE_ISLAND',
      icon: '⚓',
      label_en: 'ALL RESERVATIONS',
      label_ar: 'شيت الحجوزات',
      active_count: activeRows.length,
      cancel_count: rows.length - activeRows.length,
      adl: activeRows.reduce((s, r) => s + Number(r.adults || 0), 0),
      ch: activeRows.reduce((s, r) => s + Number(r.children || 0), 0),
      inf: activeRows.reduce((s, r) => s + Number(r.infants || 0), 0),
      total_pax: sumPax(activeRows),
      snk: activeRows.reduce((s, r) => s + Number(r.snork_pax || 0), 0),
      intro1: activeRows.reduce((s, r) => s + Number(r.intro1_pax || 0), 0),
      intro2: activeRows.reduce((s, r) => s + Number(r.intro2_pax || 0), 0),
      diver: activeRows.reduce((s, r) => s + Number(r.dives_pax || 0), 0),
      rest_egp: sumRest(activeRows),
      rows
    }] : [],
    executors_manifest: Object.values(exMap),
    transfers_manifest: transfers
  };
}

function formatCompactPickupTime(rawPick) {
  const s = String(rawPick || '').trim();
  if (!s) return '—';
  // Turn `07:30:00` into compact `07:30` so desktop columns stay slim
  return s.replace(/^(\d{1,2}:\d{2}):00$/, '$1');
}

function renderSheetRowActionsHtml(v, ar, canOpsConfirm, canAdjust) {
  const wf = String(v.workflow_status || v.boarding_status || 'CONFIRMED');
  const canVerifyDep = !isSalesRepUser() && hasPerm('gl.view_all_ledgers', 'safe.record_tx', 'bi.view_executive');
  const btns = [];
  if (!isResOrOpsDeskOnly() && v.is_deposit_unverified && canVerifyDep) {
    btns.push(`<button type="button" class="btn btn-amber" style="padding:3px 6px;font-size:10px;font-weight:900;" title="${ar ? 'تأكيد استلام العربون بالخزينة وإصدار إيصال محاسبي' : 'Verify Deposit Receipt in Treasury'}" onclick="openVerifyDepositModal(${Number(v.id)})">🏦</button>`);
  }
  if (wf === 'AWAITING_SELLER_CONFIRM') {
    btns.push(`<button type="button" class="btn btn-emerald" style="padding:3px 6px;font-size:10px;" onclick="sellerConfirmBooking(${Number(v.id)})">✅</button>`);
  }
  if (canOpsConfirm && (wf === 'SELLER_CONFIRMED_PENDING_OPS' || wf === 'AWAITING_SELLER_CONFIRM')) {
    btns.push(`<button type="button" class="btn btn-primary" style="padding:3px 6px;font-size:10px;" title="Confirm Dispatch" onclick="opsConfirmReservation(${Number(v.id)})">📋</button>`);
  }
  if (hasOperationDeskPerm()) {
    btns.push(`<button type="button" class="btn" style="padding:3px 6px;font-size:10px;" title="${ar ? 'تعيين / تغيير المركب أو المنفذ' : 'Assign Boat / Executor'}" onclick="assignBoat(${Number(v.id)})">🛥️</button>`);
    if (v.trip_date && v.executor_display && v.executor_display !== '—') {
      btns.push(`<button type="button" class="btn" style="padding:3px 6px;font-size:10px;border-color:rgba(16,185,129,0.5);color:#6ee7b7;" title="${ar ? 'توزيع الغواصين والإكسترا على هذا المركب' : 'Allocate Boat Divers & Extra Dives'}" onclick="jumpToBoatDiversOpsDate('${esc(v.trip_date)}','${esc(v.executor_display)}')">🤿</button>`);
    }
  }
  if (hasPerm('jetty.scan_boarding_collect_rest') && v.boarding_status !== 'BOARDED' && v.row_style !== 'CANCELLED') {
    btns.push(`<button type="button" class="btn btn-emerald" style="padding:3px 6px;font-size:10px;" title="Collect Rest & Board" onclick="boardGuest(${Number(v.id)})">💵</button>`);
  }
  if (canAdjust) {
    btns.push(`<button type="button" class="btn btn-amber" style="padding:3px 6px;font-size:10px;" title="Edit / Adjust PAX" onclick="openAdjustVoucherModalById(${Number(v.id)})">✏️</button>`);
  }
  if (hasPerm('sales.create_voucher', 'crm.manage_leads_ads', 'bi.view_executive')) {
    btns.push(`<button type="button" class="btn" style="padding:3px 6px;font-size:10px;border-color:rgba(56,189,248,0.45);color:#7dd3fc;" title="Send VIP Guest App Login" onclick="promptAndSendGuestLoginEmail('${esc(v.voucher_no)}', '${esc(v.guest_account_username || '')}', '${esc(v.guest_email || '')}')">📧</button>`);
  }
  return btns.join('');
}

function renderSingleMobileResCard(v, ar, canOpsConfirm, canAdjust, dayAttr = '') {
  const wf = String(v.workflow_status || v.boarding_status || 'CONFIRMED');
  const adl = Number(v.adults ?? 0);
  const ch = Number(v.children ?? 0);
  const inf = Number(v.infants ?? 0);
  const snk = Number(v.snork_pax || 0);
  const int1 = Number(v.intro1_pax || 0);
  const int2 = Number(v.intro2_pax || 0);
  const divP = Number(v.dives_pax || 0);
  const restEgp = Number(v.rest_egp_equiv || 0);
  const isCancel = v.row_style === 'CANCELLED' || String(v.booking_state || '').startsWith('CANCEL');
  const needsMe = wf === 'AWAITING_SELLER_CONFIRM';
  const isUnverDep = !isResOrOpsDeskOnly() && Boolean(v.is_deposit_unverified);
  const isDone = !isCancel && !isUnverDep && (v.boarding_status === 'BOARDED' || v.boarding_status === 'EXECUTED' || v.time_bucket === 'PAST') && restEgp <= 0.5;
  const timePill = v.time_bucket === 'CURRENT'
    ? (ar ? '🟢 اليوم' : '🟢 Today')
    : (v.time_bucket === 'FUTURE' ? (ar ? '🔵 قادمة' : '🔵 Future') : (ar ? '⚪ سابقة' : '⚪ Past'));
  const actBits = [];
  if (snk > 0) actBits.push(`Snk:${snk}`);
  if (int1 > 0) actBits.push(`1-Int:${int1}`);
  if (int2 > 0) actBits.push(`2-Int:${int2}`);
  if (divP > 0) actBits.push(`Div:${divP}`);
  const wd = waDigits(v.guest_phone || '');
  const isHidden = dayAttr && STATE.collapsedResDates && STATE.collapsedResDates[dayAttr];

  return `
    <div class="trip-mobile-card" ${dayAttr ? `data-res-day-row="${esc(dayAttr)}"` : ''} style="${isHidden ? 'display:none;' : ''}border-color:${isCancel ? 'rgba(239,68,68,0.6)' : (isUnverDep ? '#f59e0b' : (needsMe ? '#f59e0b' : (isDone ? 'rgba(16,185,129,0.5)' : 'var(--border)')))};background:${isCancel ? 'rgba(127,29,29,0.22)' : (isUnverDep ? 'rgba(245,158,11,0.11)' : (needsMe ? 'rgba(245,158,11,0.12)' : 'rgba(11,34,57,0.94)'))};">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;flex-wrap:wrap;">
        <div style="display:flex;align-items:center;gap:6px;">
          <span style="font-size:13.5px;font-weight:900;color:var(--cyan);">🎫 #${esc(v.voucher_no)}</span>
          <span class="pill" style="font-size:11px;background:rgba(245,158,11,0.18);color:#fde68a;border-color:rgba(245,158,11,0.42);">🚌 ${esc(formatCompactPickupTime(v.pickup_time))}</span>
        </div>
        <div style="display:flex;gap:4px;align-items:center;flex-wrap:wrap;">
          <span class="pill" style="font-size:10.5px;">${timePill} • ${esc(v.trip_date)}${v.weekday_ar ? ' ' + esc(v.weekday_ar) : ''}</span>
          ${isUnverDep ? `<span class="pill" style="border-color:#f59e0b;color:#fde68a;">⚠️ ${ar ? 'عربون معلن' : 'Unverified'}</span>` : ''}
          ${isCancel ? `<span class="pill" style="border-color:#ef4444;color:#fca5a5;">❌ CANCEL</span>` : ''}
        </div>
      </div>

      <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:8px;">
        <div style="font-size:15px;font-weight:900;color:#fff;line-height:1.25;">${esc(v.trip_name || '—')}</div>
        <span class="${isUnverDep ? '' : (restEgp > 0.5 && !String(v.rest_sheet_display || '').includes('PAID') ? 'neg' : 'pos')}" style="font-weight:900;font-size:13.5px;white-space:nowrap;${isUnverDep ? 'color:#fbbf24;' : ''}">${esc(v.rest_sheet_display || 'PAID')}</span>
      </div>

      <div style="display:grid;grid-template-columns:1fr 1fr;gap:6px;font-size:12px;color:#e2e8f0;background:rgba(4,16,30,0.55);padding:8px 9px;border-radius:10px;">
        <div>🏨 <b>${esc(v.hotel_name || '—')}</b></div>
        <div>🚪 ${ar ? 'غرفة:' : 'Room:'} <b>${esc(v.room_no || '—')}</b></div>
        <div>👨‍👩‍👧 PAX: <b style="color:#fde68a;">${adl} Adl${ch > 0 ? ` + ${ch} CH` : ''}${inf > 0 ? ` + ${inf} Inf` : ''}</b></div>
        <div>🌍 Nat: <b>${esc(v.nat_short || v.nationality || '—')}</b></div>
        <div onclick="if('${esc(v.executor_display || '')}')openExecutorLedgerModal('${esc(v.executor_display || '')}')" style="cursor:pointer;">🛥️ <b style="color:#7dd3fc;text-decoration:underline;">${esc(v.executor_display || v.executor || '—')}</b></div>
        <div>🏷️ Sales: <b>${esc(v.sales_display || v.sales_rep || '—')}</b></div>
      </div>

      ${(v.guest_name || v.guest_phone) ? `
        <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;flex-wrap:wrap;font-size:12px;color:#cbd5e1;">
          <span>👤 <b>${esc(v.guest_name || 'Guest')}</b></span>
          <span style="display:inline-flex;gap:5px;">
            ${v.guest_phone ? `<a class="contact-chip" href="tel:${esc(v.guest_phone)}">📞 ${ar ? 'اتصال' : 'Call'}</a>` : ''}
            ${wd.length >= 8 ? `<a class="contact-chip" style="color:#34d399;border-color:rgba(16,185,129,0.45);" href="https://wa.me/${esc(wd)}" target="_blank" rel="noopener">💬 WA</a>` : ''}
          </span>
        </div>
      ` : ''}

      <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;flex-wrap:wrap;padding-top:6px;border-top:1px solid rgba(148,163,184,0.14);font-size:11.5px;">
        <span style="color:#6ee7b7;font-weight:800;">🤿 ${actBits.length ? esc(actBits.join(' • ')) : (ar ? 'رحلة / نشاط' : 'Trip / Excursion')}</span>
        <span style="color:${isUnverDep ? '#fbbf24' : '#fde68a'};font-weight:700;">📝 ${esc(v.notes_sheet_display || '—')}</span>
      </div>

      <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;flex-wrap:wrap;">
        <span style="font-size:11px;color:#93c5fd;">${v.guest_account_username ? `🔐 @${esc(v.guest_account_username)}` : ''}</span>
        <div style="display:flex;gap:5px;flex-wrap:wrap;">${renderSheetRowActionsHtml(v, ar, canOpsConfirm, canAdjust)}</div>
      </div>
      ${needsMe ? `
        <button type="button" class="btn btn-emerald" style="width:100%;justify-content:center;padding:11px;font-size:13.5px;font-weight:900;" onclick="sellerConfirmBooking(${Number(v.id)})">
          ✅ ${ar ? 'تأكيد الحجز وتفعيل حساب الضيف الآن' : 'Confirm Booking & Activate Guest Account'}
        </button>
      ` : ''}
    </div>
  `;
}

function renderSheetMobileCardsGrid(rows, ar, canOpsConfirm, canAdjust, dataObj = null) {
  if (!rows.length) {
    return `<div class="card" style="text-align:center;padding:24px;color:var(--muted);">🎫 ${ar ? 'لا توجد حجوزات مطابقة لهذا الفلتر أو اليوم — اختر تاريخاً من التقويم أو افتح شيت الشهر بالكامل.' : 'No reservations match this date/filter — pick any date on the Calendar or open Full Month Sheet.'}</div>`;
  }
  const d = dataObj || STATE.resSheetData || {};
  const todayIso = d.ref_today || '<?= gmdate('Y-m-d') ?>';
  const groupMode = STATE.resGroupBy || 'date';
  const customGroups = (groupMode === 'category' && (d.categories_grouped || []).length > 0)
    ? d.categories_grouped
    : ((groupMode === 'supplier' && (d.suppliers_grouped || []).length > 0) ? d.suppliers_grouped : null);
  const daysGrouped = !customGroups && (d.days_grouped && d.days_grouped.length > 1) ? d.days_grouped : null;

  if (customGroups) {
    return `
      <div style="display:grid;gap:10px;">
        ${customGroups.map((cg) => {
          const gk = groupMode + ':' + cg.group_key;
          const isCol = Boolean(STATE.collapsedResGroups && STATE.collapsedResGroups[gk]);
          return `
            <div>
              <div class="card res-mob-day-head" style="padding:9px 12px;margin-bottom:8px;cursor:pointer;display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;background:linear-gradient(90deg,rgba(14,165,233,0.22),rgba(11,34,57,0.94));border-color:rgba(56,189,248,0.45);" onclick="toggleResGroupCollapse('${esc(gk)}')">
                <div style="font-size:13px;font-weight:900;color:#7dd3fc;">
                  ${esc(cg.icon || '📦')} ${esc(ar ? (cg.label_ar || cg.label_en) : cg.label_en)}
                </div>
                <div style="display:flex;align-items:center;gap:7px;font-size:11px;flex-wrap:wrap;">
                  <span style="color:#e0f2fe;font-weight:800;"><b>${fmt(cg.active_count)}</b> ${ar ? 'حجز' : 'Vou'} • <b>${fmt(cg.total_pax)}</b> PAX • Intro: <b>${fmt(cg.total_intro_dives)}</b></span>
                  <button type="button" class="res-date-collapse-btn" onclick="event.stopPropagation();toggleResGroupCollapse('${esc(gk)}')">
                    ${isCol ? `▶ (${(cg.rows || []).length})` : `▼ ${ar ? 'طي' : 'Collapse'}`}
                  </button>
                </div>
              </div>
              <div style="${isCol ? 'display:none;' : 'display:grid;grid-template-columns:repeat(auto-fit,minmax(290px,1fr));gap:10px;'}">
                ${(cg.rows || []).map((v) => renderSingleMobileResCard(v, ar, canOpsConfirm, canAdjust, '')).join('')}
              </div>
            </div>
          `;
        }).join('')}
      </div>
    `;
  }

  if (daysGrouped) {
    return `
      <div style="display:grid;gap:10px;">
        ${daysGrouped.map((dy) => {
          const isCollapsed = Boolean(STATE.collapsedResDates && STATE.collapsedResDates[dy.date]);
          const isToday = dy.date === todayIso;
          return `
            <div>
              <div class="card res-mob-day-head" style="padding:9px 12px;margin-bottom:8px;cursor:pointer;display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;background:${isToday ? 'linear-gradient(90deg,rgba(16,185,129,0.26),rgba(6,78,59,0.65))' : 'linear-gradient(90deg,rgba(245,158,11,0.2),rgba(11,34,57,0.94))'};border-color:${isToday ? '#10b981' : 'rgba(251,191,36,0.45)'};" onclick="toggleResDateCollapse('${esc(dy.date)}')">
                <div style="font-size:13px;font-weight:900;color:#fde68a;">
                  📅 ${esc(dy.date)} ${dy.weekday_ar ? `— ${esc(dy.weekday_ar)}` : ''}
                  ${isToday ? `<span class="pill" style="background:#10b981;color:#041322;border:none;margin-inline-start:4px;">${ar ? 'اليوم' : 'TODAY'}</span>` : ''}
                </div>
                <div style="display:flex;align-items:center;gap:7px;font-size:11.5px;">
                  <span style="color:#e0f2fe;font-weight:800;"><b>${fmt(dy.active_count)}</b> ${ar ? 'حجز' : 'Vou'} • <b>${fmt(dy.total_pax)}</b> PAX</span>
                  <button type="button" id="res-collapse-btn-${esc(dy.date)}" data-cnt="${(dy.rows || []).length}" class="res-date-collapse-btn" onclick="event.stopPropagation();toggleResDateCollapse('${esc(dy.date)}')">
                    ${isCollapsed ? `▶ ${ar ? `عرض (${(dy.rows || []).length})` : `Expand (${(dy.rows || []).length})`}` : `▼ ${ar ? 'طي اليوم' : 'Collapse'}`}
                  </button>
                </div>
              </div>
              <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(290px,1fr));gap:10px;">
                ${(dy.rows || []).map((v) => renderSingleMobileResCard(v, ar, canOpsConfirm, canAdjust, dy.date)).join('')}
              </div>
            </div>
          `;
        }).join('')}
      </div>
    `;
  }

  return `
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(290px,1fr));gap:10px;">
      ${rows.map((v) => renderSingleMobileResCard(v, ar, canOpsConfirm, canAdjust, '')).join('')}
    </div>
  `;
}

function renderOfficialSheetColumnsTheadHtml() {
  // Always renders all 14 official bilingual column headlines (19 physical columns) and freezes both rows at the top!
  return `
    <thead>
      <tr class="res-th-row1">
        <th rowspan="2">Vou</th>
        <th rowspan="2">التاريخ<span class="th-sub">Date</span></th>
        <th colspan="3" class="grp-pax">PAX<span class="th-sub">(الأفراد)</span></th>
        <th rowspan="2">Hotel<span class="th-sub">(الفندق)</span></th>
        <th rowspan="2">Trip<span class="th-sub">(الرحلة)</span></th>
        <th rowspan="2">Room<span class="th-sub">(الغرفة / الضيف)</span></th>
        <th rowspan="2">Nat</th>
        <th rowspan="2">Pick Up</th>
        <th colspan="4" class="grp-act">Activity<span class="th-sub">(توزيع الأنشطة البحرية)</span></th>
        <th rowspan="2">Rest<span class="th-sub">(الباقي)</span></th>
        <th rowspan="2">EXCUTER<span class="th-sub">(المركب/المنفذ)</span></th>
        <th rowspan="2">Sales<span class="th-sub">(البائع)</span></th>
        <th rowspan="2">NOTS<span class="th-sub">(مدفوع/ملاحظات)</span></th>
        <th rowspan="2">إجراء</th>
      </tr>
      <tr class="res-th-row2">
        <th class="grp-pax col-num-mini">Adl</th>
        <th class="grp-pax col-num-mini">CH</th>
        <th class="grp-pax col-num-mini">Inf</th>
        <th class="grp-act col-num-mini">Snk</th>
        <th class="grp-act col-num-mini">1 Intro</th>
        <th class="grp-act col-num-mini">2 Intro</th>
        <th class="grp-act col-num-mini">Diver</th>
      </tr>
    </thead>
  `;
}

function renderOfficialSheetTable(data, ar, canOpsConfirm, canAdjust) {
  const rows = data.rows || [];
  const todayIso = data.ref_today || '<?= gmdate('Y-m-d') ?>';
  const colSpanTotal = 19; // All 14 headline groups (19 physical columns incl. Date) ALWAYS visible!

  if (!rows.length) {
    const fallbackMo = data.active_month || data.latest_full_sheet_month || '2026-11';
    const nextFutDt = (data.timeline_summary && data.timeline_summary.future_upcoming && data.timeline_summary.future_upcoming.next_date) || '';
    const prevDt = data.prev_active_date || (data.timeline_summary && data.timeline_summary.past_completed && data.timeline_summary.past_completed.latest_date) || '2026-11-01';
    const isLookingAtToday = (data.horizon === 'current' || data.active_date === todayIso);
    return `
      <div class="res-sheet-wrap res-freeze-pane">
        <table class="res-sheet-table res-fit-desktop">
          ${renderOfficialSheetColumnsTheadHtml(ar)}
          <tbody>
            <tr>
              <td colspan="${colSpanTotal}" style="text-align:center;padding:28px 16px;">
                <div style="font-size:14.5px;font-weight:900;color:var(--text);margin-bottom:8px;">
                  ${isLookingAtToday
                    ? `🟢 ${ar ? `رحلات اليوم (${esc(todayIso)}): لا توجد رحلات مسجلة بتاريخ اليوم حتى الآن.` : `Today's Trips (${esc(todayIso)}): No trips scheduled for today yet.`}`
                    : `📋 ${ar ? 'لا توجد حجوزات مسجلة في هذا اليوم / الفلتر المحدد.' : 'No reservations recorded on this specific day/filter.'}`}
                </div>
                <div style="display:flex;justify-content:center;gap:8px;flex-wrap:wrap;margin-top:10px;">
                  ${hasPerm('sales.create_voucher') ? `
                    <button type="button" class="btn btn-primary" onclick="STATE.activeTab='new_voucher';renderApp();">
                      ➕ ${ar ? 'إضافة حجز جديد لليوم' : 'Add New Booking for Today'}
                    </button>
                  ` : ''}
                  <button type="button" class="btn btn-amber" onclick="STATE.resCalendarOpen=true;renderApp();">
                    📅 ${ar ? 'اختر أي تاريخ من تقويم الحجوزات' : 'Pick Any Date from Reservations Calendar'}
                  </button>
                  ${nextFutDt ? `
                    <button type="button" class="btn" style="border-color:#38bdf8;color:#7dd3fc;" onclick="reloadReservationsSheet({horizon:'day_sheet', date:'${esc(nextFutDt)}', page:1})">
                      🔵 ${ar ? `أقرب رحلة قادمة (${esc(nextFutDt)})` : `Next Upcoming Trip (${esc(nextFutDt)})`}
                    </button>
                  ` : ''}
                  <button type="button" class="btn btn-emerald" onclick="openFullMonthReservationSheet('${esc(fallbackMo)}')">
                    📗 ${ar ? `شيت شهر ${esc(fallbackMo)} بالكامل` : `Open Full ${esc(fallbackMo)} Month Sheet`}
                  </button>
                  ${prevDt ? `
                    <button type="button" class="btn" onclick="reloadReservationsSheet({horizon:'day_sheet', date:'${esc(prevDt)}', page:1})">
                      📋 ${ar ? `افتح يوم ${esc(prevDt)}` : `Open Day ${esc(prevDt)}`}
                    </button>
                  ` : ''}
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    `;
  }

  const groupMode = STATE.resGroupBy || 'date';
  const useCustomGroupBanners = (groupMode === 'category' && (data.categories_grouped || []).length > 0)
    || (groupMode === 'supplier' && (data.suppliers_grouped || []).length > 0);
  const isSingleDayHorizon = (data.horizon === 'day_sheet' || data.horizon === 'current');
  const useSectionBanners = !useCustomGroupBanners && isSingleDayHorizon && (data.sections_grouped || []).length > 0;
  const useDayBanners = !useCustomGroupBanners && !isSingleDayHorizon && (data.days_grouped || []).length > 0;
  const deskHiddenFin = isResOrOpsDeskOnly();

  const numCell = (val, cls = '') => {
    const n = Number(val || 0);
    return n > 0 ? `<td class="c-center col-num-mini ${cls}"><b>${n}</b></td>` : `<td class="c-zero col-num-mini">·</td>`;
  };

  const renderTr = (v, dayGroupIso = '', customGrpKey = '') => {
    const rowCls = v.row_style === 'CANCELLED'
      ? 'res-row-cancelled'
      : (v.row_style === 'AWAITING_CONFIRM'
        ? 'res-row-awaiting'
        : (v.row_style === 'OUTSIDE_B2B' ? 'res-row-b2b' : (v.row_style === 'ONLINE' ? 'res-row-online' : '')));
    const restStr = String(v.rest_sheet_display || 'PAID');
    const isUnver = !deskHiddenFin && Boolean(v.is_deposit_unverified);
    const isPaid = restStr === 'PAID' && !isUnver;
    const roomTitle = v.guest_name && v.guest_name !== v.room_no
      ? `${v.room_no ? '#' + v.room_no + ' · ' : ''}${v.guest_name}`
      : (v.room_no || v.guest_name || '—');
    const isCollapsed = (dayGroupIso && STATE.collapsedResDates && STATE.collapsedResDates[dayGroupIso])
      || (customGrpKey && STATE.collapsedResGroups && STATE.collapsedResGroups[customGrpKey]);
    const rowStyle = `${isCollapsed ? 'display:none;' : ''}${isUnver ? 'background:rgba(245,158,11,0.11);' : ''}`;
    return `
      <tr class="${rowCls}"${dayGroupIso ? ` data-res-day-row="${esc(dayGroupIso)}"` : ''}${customGrpKey ? ` data-res-grp-row="${esc(customGrpKey)}"` : ''} style="${rowStyle}">
        <td style="font-weight:900;white-space:nowrap;color:${v.row_style === 'CANCELLED' ? '#fca5a5' : 'var(--cyan)'};">
          ${esc(v.voucher_no)}
          ${v.row_style === 'CANCELLED' ? `<span class="pill" style="padding:0 4px;font-size:9px;border-color:#ef4444;color:#fca5a5;">CANCEL</span>` : ''}
        </td>
        <td style="white-space:nowrap;font-size:10.5px;" class="c-center">
          <b>${esc(v.trip_date)}</b>${v.weekday_ar ? `<div style="font-size:9px;color:var(--muted);line-height:1.05;">${esc(v.weekday_ar)}</div>` : ''}
        </td>
        ${numCell(v.adults)}
        ${numCell(v.children)}
        ${numCell(v.infants)}
        <td class="col-wrap" style="font-weight:700;max-width:128px;">${esc(v.hotel_name || '—')}</td>
        <td class="col-wrap" style="font-weight:800;color:#fff;max-width:146px;">${esc(v.trip_name || '—')}</td>
        <td class="col-wrap" style="max-width:112px;font-size:10.5px;">${esc(roomTitle)}</td>
        <td class="c-center" style="font-weight:800;font-size:10.5px;cursor:pointer;text-decoration:underline;text-decoration-color:rgba(125,211,252,0.35);" onclick="openNationalityReportModal()" title="${ar ? 'افتح تقرير الجنسيات خلال الفترة' : 'Open Nationality Period Report'}">${esc(v.nat_short || '—')}</td>
        <td class="c-center" style="font-weight:900;color:#fde68a;white-space:nowrap;">${esc(formatCompactPickupTime(v.pickup_time))}</td>
        ${numCell(v.snork_pax)}
        ${numCell(v.intro1_pax)}
        ${numCell(v.intro2_pax)}
        ${numCell(v.dives_pax)}
        <td class="c-center" style="font-weight:900;white-space:nowrap;color:${isUnver ? '#fbbf24' : (isPaid ? '#34d399' : '#fda4af')};">${esc(restStr)}</td>
        <td class="c-center col-wrap" style="font-weight:800;color:#7dd3fc;max-width:94px;${v.executor_display && v.executor_display !== '—' ? 'cursor:pointer;text-decoration:underline;' : ''}" ${v.executor_display && v.executor_display !== '—' ? `onclick="openExecutorLedgerModal('${esc(v.executor_display)}')" title="${ar ? 'افتح كشف وشيت هذا المركب / المنفذ' : 'Open Executor Sheet & Ledger'}"` : ''}>${esc(v.executor_display || '—')}</td>
        <td class="c-center col-wrap" style="font-weight:800;max-width:74px;">${esc(v.sales_display || '—')}</td>
        <td class="col-wrap" style="font-size:10.5px;color:${isUnver ? '#fbbf24;font-weight:800' : '#fde68a'};max-width:136px;">${esc(v.notes_sheet_display || '—')}</td>
        <td style="white-space:nowrap;"><div class="row-act-wrap" style="display:flex;gap:2px;flex-wrap:wrap;justify-content:center;">${renderSheetRowActionsHtml(v, ar, canOpsConfirm, canAdjust)}</div></td>
      </tr>
    `;
  };

  let tbodyHtml = '';
  if (useCustomGroupBanners) {
    const groupsArr = groupMode === 'category' ? (data.categories_grouped || []) : (data.suppliers_grouped || []);
    tbodyHtml = groupsArr.map((grp) => {
      const gk = groupMode + ':' + String(grp.group_key || '');
      const isCol = Boolean(STATE.collapsedResGroups && STATE.collapsedResGroups[gk]);
      const rowCnt = (grp.rows || []).length;
      const boatKeyClean = groupMode === 'supplier' && grp.group_key && grp.group_key !== 'UNASSIGNED' ? String(grp.group_key) : '';
      return `
        <tr class="res-sec-banner" style="background:linear-gradient(90deg,rgba(14,165,233,0.24),rgba(6,78,59,0.45));">
          <td colspan="${colSpanTotal}">
            <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;">
              <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;cursor:pointer;" onclick="toggleResGroupCollapse('${esc(gk)}')">
                <button type="button" id="res-grp-btn-${esc(gk)}" data-cnt="${rowCnt}" class="res-date-collapse-btn" onclick="event.stopPropagation();toggleResGroupCollapse('${esc(gk)}')">
                  ${isCol ? `▶ ${ar ? `عرض (${rowCnt})` : `Expand (${rowCnt})`}` : `▼ ${ar ? 'طي المجموعة' : 'Collapse'}`}
                </button>
                <span style="font-size:12.5px;font-weight:900;color:#7dd3fc;">
                  ${esc(grp.icon || '📦')} ${esc(ar ? (grp.label_ar || grp.label_en) : grp.label_en)}
                </span>
              </div>
              <span style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;font-size:11px;color:#e0f2fe;">
                <span>
                  <b>${fmt(grp.active_count)}</b> ${ar ? 'حجز' : 'Vou'}${grp.cancel_count > 0 ? ` (${grp.cancel_count} ❌)` : ''}
                  • PAX: <b>${grp.adl} Adl + ${grp.ch} CH + ${grp.inf} Inf = <span style="color:#fde68a;">${grp.total_pax} PAX</span></b>
                  • 🤿 Snk:<b>${grp.snk}</b> | 1-Int:<b>${grp.intro1}</b> | 2-Int:<b>${grp.intro2}</b> | <b style="color:#6ee7b7;">${ar ? 'إجمالي الإنترو' : 'Total Intro'}: ${grp.total_intro_dives}</b> | Div:<b>${grp.diver}</b>
                  ${Number(grp.rest_egp || 0) > 0.5 ? ` • Rest: <b>${fmt(grp.rest_egp)} LE</b>` : ''}
                </span>
                ${boatKeyClean && hasOperationDeskPerm() ? `<button type="button" class="btn btn-emerald" style="padding:2px 8px;font-size:10.5px;" onclick="jumpToBoatDiversOpsDate('${esc(data.active_date || todayIso)}','${esc(boatKeyClean)}')">🛥️🤿 ${ar ? 'توزيع الغواصين' : 'Allocate Divers'}</button>` : ''}
              </span>
            </div>
          </td>
        </tr>
        ${(grp.rows || []).map((r) => renderTr(r, '', gk)).join('')}
      `;
    }).join('');
  } else if (useDayBanners) {
    tbodyHtml = (data.days_grouped || []).map((dy) => {
      const isCollapsed = Boolean(STATE.collapsedResDates && STATE.collapsedResDates[dy.date]);
      const isTodayDate = dy.date === todayIso;
      const rowCnt = (dy.rows || []).length;
      return `
        <tr class="res-sec-banner ${isTodayDate ? 'is-today-banner' : ''}" id="res-day-banner-${esc(dy.date)}">
          <td colspan="${colSpanTotal}">
            <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;">
              <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;cursor:pointer;" onclick="toggleResDateCollapse('${esc(dy.date)}')">
                <button type="button" id="res-collapse-btn-${esc(dy.date)}" data-cnt="${rowCnt}" class="res-date-collapse-btn" onclick="event.stopPropagation();toggleResDateCollapse('${esc(dy.date)}')">
                  ${isCollapsed ? `▶ ${ar ? `عرض (${rowCnt})` : `Expand (${rowCnt})`}` : `▼ ${ar ? 'طي اليوم' : 'Collapse'}`}
                </button>
                <span style="font-size:12.5px;font-weight:900;">
                  📅 DATE : ${esc(dy.date)} ${dy.weekday_ar ? `— ${esc(dy.weekday_ar)}` : ''}
                </span>
                ${isTodayDate ? `<span class="pill" style="background:#10b981;color:#041322;border:none;font-weight:900;">🟢 ${ar ? 'رحلات اليوم (TODAY)' : 'TODAY'}</span>` : ''}
              </div>
              <span style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;font-size:11px;color:#e0f2fe;">
                <span>
                  <b>${fmt(dy.active_count)}</b> ${ar ? 'حجز نشط' : 'Active'}${dy.cancel_count > 0 ? ` (${dy.cancel_count} ${ar ? 'ملغي' : 'Cancel'})` : ''}
                  • PAX: <b>${dy.adl} Adl + ${dy.ch} CH + ${dy.inf} Inf = ${dy.total_pax}</b>
                  ${(dy.snk + dy.intro1 + dy.intro2 + dy.diver) > 0 ? ` • 🤿 Snk:${dy.snk} | 1-Int:${dy.intro1} | 2-Int:${dy.intro2} | Div:${dy.diver}` : ''}
                  ${Number(dy.rest_egp || 0) > 0.5 ? ` • Rest: <b>${fmt(dy.rest_egp)} LE</b>` : ''}
                </span>
                <button type="button" class="btn btn-emerald" style="padding:2px 8px;font-size:10.5px;" onclick="reloadReservationsSheet({horizon:'day_sheet', date:'${esc(dy.date)}', page:1})">
                  📋 ${ar ? 'فتح شيت اليوم منفرداً' : 'Open Day Sheet'}
                </button>
              </span>
            </div>
          </td>
        </tr>
        ${(dy.rows || []).map((r) => renderTr(r, dy.date, '')).join('')}
      `;
    }).join('');
  } else if (useSectionBanners) {
    tbodyHtml = (data.sections_grouped || []).map((sec) => `
      <tr class="res-sec-banner">
        <td colspan="${colSpanTotal}">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;">
            <span>${esc(sec.icon)} ${esc(ar ? sec.label_ar : sec.label_en)}</span>
            <span style="font-size:11px;color:#e0f2fe;">
              ${fmt(sec.active_count)} ${ar ? 'حجز نشط' : 'Active'}${sec.cancel_count > 0 ? ` (${sec.cancel_count} ${ar ? 'ملغي' : 'Cancel'})` : ''}
              • PAX: <b>${sec.adl} Adl + ${sec.ch} CH + ${sec.inf} Inf = ${sec.total_pax}</b>
              ${(sec.snk + sec.intro1 + sec.intro2 + sec.diver) > 0 ? ` • 🤿 Snk:${sec.snk} | 1-Int:${sec.intro1} | 2-Int:${sec.intro2} | Div:${sec.diver}` : ''}
            </span>
          </div>
        </td>
      </tr>
      ${(sec.rows || []).map((r) => renderTr(r, '', '')).join('')}
    `).join('');
  } else {
    tbodyHtml = rows.map((r) => renderTr(r, '', '')).join('');
  }

  const tot = data.sheet_totals || {};
  return `
    <div class="res-sheet-wrap res-freeze-pane">
      <table class="res-sheet-table res-fit-desktop">
        ${renderOfficialSheetColumnsTheadHtml(ar)}
        <tbody>${tbodyHtml}</tbody>
        <tfoot>
          <tr style="background:#071c33;font-weight:900;color:#fff;">
            <td colspan="2">${ar ? 'الإجمالي النشط' : 'ACTIVE TOTAL'} (${fmt(tot.active_vouchers)})</td>
            <td class="c-center col-num-mini" style="color:#7dd3fc;">${fmt(tot.adl)}</td>
            <td class="c-center col-num-mini" style="color:#7dd3fc;">${fmt(tot.ch)}</td>
            <td class="c-center col-num-mini" style="color:#7dd3fc;">${fmt(tot.inf)}</td>
            <td colspan="5" style="color:#fde68a;">👨‍👩‍👧 Total Active PAX: ${fmt(tot.total_pax)} ${tot.cancelled_vouchers > 0 ? `• (${fmt(tot.cancelled_vouchers)} Cancelled excluded)` : ''}</td>
            <td class="c-center col-num-mini" style="color:#6ee7b7;">${fmt(tot.snk)}</td>
            <td class="c-center col-num-mini" style="color:#6ee7b7;">${fmt(tot.intro1)}</td>
            <td class="c-center col-num-mini" style="color:#6ee7b7;">${fmt(tot.intro2)}</td>
            <td class="c-center col-num-mini" style="color:#6ee7b7;">${fmt(tot.diver)}</td>
            <td class="c-center neg">${fmt(tot.rest_egp)} LE</td>
            <td colspan="4" style="color:#a7f3d0;">${deskHiddenFin
              ? `📋 ${ar ? 'شيت الحجوزات والتشغيل (بدون بيانات مالية)' : 'Reservations & Operations View (Finance Hidden)'}`
              : `✅ ${ar ? 'مؤكد بالخزينة:' : 'Verified Safe:'} ${fmt(tot.verified_paid_egp ?? tot.paid_egp)} LE${Number(tot.unverified_deposit_egp || 0) > 0.5 ? ` • <span style="color:#fbbf24;">⚠️ ${ar ? 'عربون بدون إيصال:' : 'Unverified:'} ${fmt(tot.unverified_deposit_egp)} LE</span>` : ''} • ${ar ? 'إيراد:' : 'Rev:'} ${fmt(tot.rev_egp)} LE`
            }</td>
          </tr>
        </tfoot>
      </table>
    </div>
  `;
}

function renderBoatOperationManifest(data, ar) {
  const list = data.executors_manifest || [];
  const gearList = data.operation_gear_loadout || [];
  if (!list.length) {
    return `<div class="card" style="text-align:center;padding:22px;color:var(--muted);">🛥️ ${ar ? 'لا توجد مراكب أو جهات منفذة في هذا الفلتر.' : 'No boat/executor manifest rows in this filter.'}</div>`;
  }
  let gTotTanks = 0, gUsed = 0, gFull = 0, gReg = 0, gBcd = 0, gSuit = 0, gMask = 0, gFins = 0, gBelt = 0;
  gearList.forEach((g) => {
    gTotTanks += Number(g.tanks_total || 0);
    gUsed += Number(g.tanks_used || 0);
    gFull += Number(g.tanks_full || 0);
    gReg += Number(g.reg || 0);
    gBcd += Number(g.bcd || 0);
    gSuit += Number(g.suit || 0);
    gMask += Number(g.mask || 0);
    gFins += Number(g.fins || 0);
    gBelt += Number(g.weight_belt || 0);
  });

  return `
    <div class="card" style="margin-bottom:12px;">
      <h3 style="font-size:14px;margin-bottom:10px;">🛥️ ${ar ? 'شيت التشغيل وتوزيع المراكب والأنشطة (OPERATION Sheet — إجمالي كل مركب ومنفذ)' : 'OPERATION Sheet — Boat & Executor PAX + Activity Breakdown'}</h3>
      <div class="res-sheet-wrap">
        <table class="res-sheet-table" style="min-width:760px;">
          <thead>
            <tr>
              <th>EXCUTER (${ar ? 'المركب / المنفذ' : 'Boat / Vendor'})</th>
              <th>Vouchers</th>
              <th class="grp-pax">Adl</th>
              <th class="grp-pax">CH</th>
              <th class="grp-pax">Inf</th>
              <th class="grp-pax">Total PAX</th>
              <th class="grp-act">Snk</th>
              <th class="grp-act">1 Intro</th>
              <th class="grp-act">2 Intro</th>
              <th class="grp-act">Diver</th>
              <th>Rest Due (EGP)</th>
            </tr>
          </thead>
          <tbody>
            ${list.map((ex) => `
              <tr style="cursor:pointer;" onclick="openExecutorLedgerModal('${esc(ex.executor)}')" title="${ar ? 'اضغط لفتح كشف وشيت هذا المركب / المنفذ' : 'Click to open Executor Sheet & Financial Ledger'}">
                <td style="font-weight:900;color:var(--cyan);text-decoration:underline;">🛥️ ${esc(ex.executor)}</td>
                <td class="c-center"><b>${fmt(ex.vouchers_count)}</b></td>
                <td class="c-center">${fmt(ex.adl)}</td>
                <td class="c-center">${fmt(ex.ch)}</td>
                <td class="c-center">${fmt(ex.inf)}</td>
                <td class="c-center" style="font-weight:900;color:#fde68a;">${fmt(ex.total_pax)}</td>
                <td class="c-center" style="color:#6ee7b7;font-weight:800;">${fmt(ex.snk)}</td>
                <td class="c-center" style="color:#6ee7b7;font-weight:800;">${fmt(ex.intro1)}</td>
                <td class="c-center" style="color:#6ee7b7;font-weight:800;">${fmt(ex.intro2)}</td>
                <td class="c-center" style="color:#6ee7b7;font-weight:800;">${fmt(ex.diver)}</td>
                <td class="c-center ${ex.rest_egp > 0.5 ? 'neg' : 'pos'}"><b>${ex.rest_egp > 0.5 ? fmt(ex.rest_egp) + ' LE' : 'PAID'}</b></td>
              </tr>
            `).join('')}
          </tbody>
        </table>
      </div>
    </div>

    ${gearList.length ? `
      <div class="card" style="margin-bottom:12px;border-color:rgba(16,185,129,0.42);">
        <h3 style="font-size:14px;margin-bottom:8px;color:#6ee7b7;">🤿 ${ar ? 'جدول تحميل التنكات ومعدات الغوص لكل مركب (أسفل شيت OPERTION الأصلي)' : 'OPERTION Bottom Table — Boat Tanks & Dive Equipment Loadout (TANKS / REG / B.C.D / SUIT / O2)'}</h3>
        <div class="res-sheet-wrap">
          <table class="res-sheet-table" style="min-width:860px;">
            <thead>
              <tr>
                <th rowspan="2">BOAT (${ar ? 'المركب' : 'Vessel'})</th>
                <th colspan="3" class="grp-pax">TANKS (${ar ? 'التنكات' : 'Cylinders'})</th>
                <th rowspan="2" class="grp-act">REG</th>
                <th rowspan="2" class="grp-act">B.C.D</th>
                <th rowspan="2" class="grp-act">SUIT</th>
                <th rowspan="2" class="grp-act">MASK</th>
                <th rowspan="2" class="grp-act">FINS</th>
                <th rowspan="2" class="grp-act">WIGHT / BELT</th>
                <th rowspan="2">O2 KIT</th>
                <th rowspan="2">FIRST AID (MID)</th>
              </tr>
              <tr>
                <th class="grp-pax">TOTAL</th>
                <th class="grp-pax">USED</th>
                <th class="grp-pax">FULL (SPARE)</th>
              </tr>
            </thead>
            <tbody>
              ${gearList.map((g) => `
                <tr>
                  <td style="font-weight:900;color:var(--cyan);">⚓ ${esc(g.boat)}</td>
                  <td class="c-center" style="font-weight:900;">${fmt(g.tanks_total)}</td>
                  <td class="c-center">${fmt(g.tanks_used)}</td>
                  <td class="c-center pos">${fmt(g.tanks_full)}</td>
                  <td class="c-center">${fmt(g.reg)}</td>
                  <td class="c-center">${fmt(g.bcd)}</td>
                  <td class="c-center">${fmt(g.suit)}</td>
                  <td class="c-center">${fmt(g.mask)}</td>
                  <td class="c-center">${fmt(g.fins)}</td>
                  <td class="c-center">${fmt(g.weight_belt)}</td>
                  <td class="c-center">✅ ${fmt(g.o2_kit)}</td>
                  <td class="c-center">➕ ${fmt(g.first_aid)}</td>
                </tr>
              `).join('')}
            </tbody>
            <tfoot>
              <tr>
                <td>${ar ? 'إجمالي المعدات المحملة' : 'TOTAL GEAR LOADOUT'}</td>
                <td class="c-center">${fmt(gTotTanks)}</td>
                <td class="c-center">${fmt(gUsed)}</td>
                <td class="c-center">${fmt(gFull)}</td>
                <td class="c-center">${fmt(gReg)}</td>
                <td class="c-center">${fmt(gBcd)}</td>
                <td class="c-center">${fmt(gSuit)}</td>
                <td class="c-center">${fmt(gMask)}</td>
                <td class="c-center">${fmt(gFins)}</td>
                <td class="c-center">${fmt(gBelt)}</td>
                <td class="c-center">${gearList.length}</td>
                <td class="c-center">${gearList.length}</td>
              </tr>
            </tfoot>
          </table>
        </div>
      </div>
    ` : ''}

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(310px,1fr));gap:10px;">
      ${list.map((ex) => `
        <div class="card" style="padding:12px;">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
            <b style="font-size:14px;color:var(--cyan);">🛥️ ${esc(ex.executor)}</b>
            <span class="pill" style="color:#fde68a;border-color:rgba(251,191,36,0.4);">${fmt(ex.total_pax)} PAX (${ex.adl}A/${ex.ch}C/${ex.inf}I)</span>
          </div>
          <div style="font-size:11.5px;color:#6ee7b7;margin-bottom:8px;font-weight:800;">
            🤿 Snk: ${ex.snk} • 1-Intro: ${ex.intro1} • 2-Intro: ${ex.intro2} • Diver: ${ex.diver}
          </div>
          <div style="display:grid;gap:5px;font-size:11.5px;">
            ${(ex.rows || []).map((r) => `
              <div style="display:flex;justify-content:space-between;gap:6px;padding:5px 7px;border-radius:8px;background:rgba(4,16,30,0.65);">
                <span><b>${esc(r.voucher_no)}</b> • ${esc(r.hotel_name)} ${r.room_no ? '#' + esc(r.room_no) : ''} (${r.adults}+${r.children}+${r.infants})</span>
                <span style="font-weight:800;color:${r.rest_sheet_display === 'PAID' ? '#34d399' : '#fda4af'};">${esc(r.rest_sheet_display)}</span>
              </div>
            `).join('')}
          </div>
        </div>
      `).join('')}
    </div>
  `;
}

function renderBusTransferManifest(data, ar) {
  const list = data.transfers_manifest || [];
  if (!list.length) {
    return `<div class="card" style="text-align:center;padding:22px;color:var(--muted);">🚌 ${ar ? 'لا توجد تحركات باصات مسجلة في هذا الفلتر.' : 'No transfer pickups in this filter.'}</div>`;
  }
  const trScope = 'transfir_sheet';
  const trGroups = groupRowsByDate(list, 'trip_date');
  return `
    <div class="card">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:10px;">
        <h3 style="font-size:14px;margin:0;">🚌 ${ar ? 'كشف تحرك الباصات والاستلام من الفنادق مرتب زمنياً (TRANSFER Sheet)' : 'TRANSFER Sheet — Chronological Hotel Bus Pickup Manifest'}</h3>
        ${renderUniversalDateControlsHtml(trScope, trGroups, ar)}
      </div>
      <div class="res-sheet-wrap res-freeze-pane">
        <table class="res-sheet-table" style="min-width:860px;">
          <thead>
            <tr class="res-th-row1">
              <th>Pick Up</th>
              <th>Hotel (${ar ? 'الفندق' : 'Resort'})</th>
              <th>Room / Guest</th>
              <th>Vou</th>
              <th class="grp-pax">Adl</th>
              <th class="grp-pax">CH</th>
              <th class="grp-pax">Inf</th>
              <th>Nat</th>
              <th>Trip (${ar ? 'الرحلة' : 'Program'})</th>
              <th>EXCUTER</th>
              <th>Rest</th>
              <th>Sales</th>
            </tr>
          </thead>
          <tbody>
            ${trGroups.map((grp) => {
              const dayPax = grp.rows.reduce((s, x) => s + Number(x.adults || 0) + Number(x.children || 0) + Number(x.infants || 0), 0);
              const isHidden = isUniversalSheetDateCollapsed(trScope, grp.date);
              const rightInfo = `<b>${fmt(grp.rows.length)}</b> ${ar ? 'استلام فندق' : 'Pickups'} • <b>${fmt(dayPax)}</b> PAX`;
              return renderUniversalDateBannerTrHtml(trScope, grp.date, grp.rows.length, rightInfo, 12, ar)
                + grp.rows.map((v) => `
                  <tr data-u-day-row="${esc(trScope)}:${esc(grp.date)}" style="${isHidden ? 'display:none;' : ''}">
                    <td class="c-center" style="font-weight:900;color:#fde68a;font-size:13px;">🚌 ${esc(v.pickup_time || '—')}</td>
                    <td style="font-weight:800;">${esc(v.hotel_name || '—')}</td>
                    <td>${esc(v.room_no || '—')}${v.guest_name && v.guest_name !== v.room_no ? ` · ${esc(v.guest_name)}` : ''}</td>
                    <td style="font-weight:900;color:var(--cyan);">${esc(v.voucher_no)}</td>
                    <td class="c-center"><b>${Number(v.adults || 0)}</b></td>
                    <td class="c-center">${Number(v.children || 0) || '·'}</td>
                    <td class="c-center">${Number(v.infants || 0) || '·'}</td>
                    <td class="c-center">${esc(v.nat_short || '—')}</td>
                    <td>${esc(v.trip_name || '—')}</td>
                    <td class="c-center" style="color:#7dd3fc;font-weight:800;">${esc(v.executor_display || '—')}</td>
                    <td class="c-center" style="font-weight:900;color:${v.rest_sheet_display === 'PAID' ? '#34d399' : '#fda4af'};">${esc(v.rest_sheet_display || 'PAID')}</td>
                    <td class="c-center">${esc(v.sales_display || '—')}</td>
                  </tr>
                `).join('');
            }).join('')}
          </tbody>
        </table>
      </div>
    </div>
  `;
}

function renderExcursionsReservSheet(data, ar) {
  const rows = data.excursions_manifest || [];
  const vendors = data.excursions_vendors || [];
  let totV = 0, totPax = 0, totRest = 0;
  vendors.forEach((v) => {
    totV += Number(v.vouchers || 0);
    totPax += Number(v.pax || 0);
    totRest += Number(v.rest_egp || 0);
  });
  const excScope = 'reserv_exc_sheet';
  const excGroups = groupRowsByDate(rows, 'trip_date');

  return `
    <div style="display:grid;grid-template-columns:2.1fr 1fr;gap:12px;align-items:start;" class="grid">
      <div class="card" style="padding:12px;">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:8px;">
          <h3 style="font-size:14.5px;margin:0;color:#f472b6;">🏜️ ${ar ? 'شيت الرحلات الخارجية والسفاري والغواصة والدولفين (شيت RESERV)' : 'RESERV Sheet — Safari, Cairo, Submarine, Dolphin & Water Excursions'} (${rows.length})</h3>
          ${renderUniversalDateControlsHtml(excScope, excGroups, ar)}
        </div>
        ${rows.length ? `
          <div class="res-sheet-wrap res-freeze-pane">
            <table class="res-sheet-table" style="min-width:820px;">
              <thead>
                <tr class="res-th-row1">
                  <th>Vou</th>
                  <th class="grp-pax">Adl</th><th class="grp-pax">CH</th><th class="grp-pax">Inf</th>
                  <th>Hotel</th><th>Trip (${ar ? 'الرحلة / السفاري' : 'Excursion'})</th>
                  <th>Room / Guest</th><th>Nat</th><th>Pick Up</th>
                  <th>Rest</th><th>EXCUTER (${ar ? 'المورد' : 'Vendor'})</th><th>Sales</th>
                </tr>
              </thead>
              <tbody>
                ${excGroups.map((grp) => {
                  const dayPax = grp.rows.reduce((s, x) => s + Number(x.adults || 0) + Number(x.children || 0) + Number(x.infants || 0), 0);
                  const isHidden = isUniversalSheetDateCollapsed(excScope, grp.date);
                  const rightInfo = `<b>${fmt(grp.rows.length)}</b> ${ar ? 'رحلة خارجية' : 'Excursions'} • <b>${fmt(dayPax)}</b> PAX`;
                  return renderUniversalDateBannerTrHtml(excScope, grp.date, grp.rows.length, rightInfo, 12, ar)
                    + grp.rows.map((r) => `
                      <tr data-u-day-row="${esc(excScope)}:${esc(grp.date)}" style="${isHidden ? 'display:none;' : ''}">
                        <td class="c-center" style="font-weight:900;color:var(--cyan);">${esc(r.voucher_no)}</td>
                        <td class="c-center"><b>${Number(r.adults || 0)}</b></td>
                        <td class="c-center">${Number(r.children || 0) || '·'}</td>
                        <td class="c-center">${Number(r.infants || 0) || '·'}</td>
                        <td style="font-weight:800;">${esc(r.hotel_name || '—')}</td>
                        <td><b>${esc(r.trip_name || '—')}</b></td>
                        <td>${esc(r.room_no || r.guest_name || '—')}</td>
                        <td class="c-center">${esc(r.nat_short || '—')}</td>
                        <td class="c-center" style="color:#fde68a;font-weight:800;">${esc(r.pickup_time || '—')}</td>
                        <td class="c-center ${r.rest_sheet_display === 'PAID' ? 'pos' : 'neg'}"><b>${esc(r.rest_sheet_display || 'PAID')}</b></td>
                        <td class="c-center" style="font-weight:900;color:#f472b6;">${esc(r.executor_display || '—')}</td>
                        <td class="c-center">${esc(r.sales_display || '—')}</td>
                      </tr>
                    `).join('');
                }).join('')}
              </tbody>
            </table>
          </div>
        ` : `<div style="padding:18px;text-align:center;color:var(--muted);">🏜️ ${ar ? 'لا توجد رحلات سفاري أو خارجية في هذا التاريخ — اختر تاريخاً آخر أو (كل التواريخ).' : 'No external excursion/safari bookings in this date filter.'}</div>`}
      </div>

      <div class="card" style="padding:12px;border-color:rgba(244,114,182,0.45);">
        <h3 style="font-size:14px;margin-bottom:8px;color:#fbcfe8;">📊 ${ar ? 'ملخص موردي السفاري والخارجي (صندوق شيت RESERV)' : 'Vendor Summary Tally Box (RESERV)'}</h3>
        <div class="res-sheet-wrap">
          <table class="res-sheet-table" style="min-width:340px;">
            <thead>
              <tr>
                <th>VENDOR (${ar ? 'المورد' : 'Supplier'})</th>
                <th>Vou</th>
                <th class="grp-pax">PAX</th>
                <th class="grp-bal">Rest (LE)</th>
              </tr>
            </thead>
            <tbody>
              ${vendors.map((v) => `
                <tr>
                  <td style="font-weight:900;">${esc(v.vendor)}</td>
                  <td class="c-center">${v.vouchers || '·'}</td>
                  <td class="c-center" style="font-weight:900;color:#fde68a;">${v.pax || '·'}</td>
                  <td class="c-num ${Number(v.rest_egp || 0) > 0.5 ? 'neg' : 'c-zero'}">${Number(v.rest_egp || 0) > 0.5 ? fmt(v.rest_egp) : '·'}</td>
                </tr>
              `).join('')}
            </tbody>
            <tfoot>
              <tr>
                <td>${ar ? 'الإجمالي' : 'TOTAL'}</td>
                <td class="c-center">${fmt(totV)}</td>
                <td class="c-center">${fmt(totPax)}</td>
                <td class="c-num">${fmt(totRest)} LE</td>
              </tr>
            </tfoot>
          </table>
        </div>
        ${canViewTripCosts() ? `
          <button type="button" class="btn btn-emerald" style="width:100%;justify-content:center;margin-top:8px;" onclick="STATE.activeTab='suppliers_costs_hub';renderApp();">
            🏭 ${ar ? 'فتح مصفوفة أسعار وتكلفة الموردين والسفاري' : 'Open Suppliers & Safari Cost Matrix'}
          </button>
        ` : ''}
      </div>
    </div>
  `;
}

function renderMarineCrewRosterSheet(data, ar) {
  const mc = data.marine_crew_roster || {};
  const cols = [
    ['DIVE_GUIDE',       '🤿 DIVER (مرشدين غطس)'],
    ['SNORKEL_GUIDE',    '🏊 SNK (مرشدين سنوركل)'],
    ['HELPER',           '🛟 HALPER (هلابر مساعدة)'],
    ['PHOTO_SURFACE',    '📸 مصورين سيرفس'],
    ['PHOTO_UNDERWATER', '🎥 مصورين اندر ووتر'],
    ['BOAT_CREW',        '⚓ طاقم المراكب والبحرية']
  ];
  const maxLen = Math.max(1, ...cols.map(([k]) => (mc[k] || []).length));
  const rowIndices = Array.from({ length: maxLen }, (_, i) => i);

  return `
    <div class="card" style="padding:12px;">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:10px;">
        <div>
          <h3 style="font-size:15px;color:#6ee7b7;">🤿 ${ar ? 'شيت الجياد والهلابر والمصورين وطاقم المراكب المعتمد (شيت جياد-هلابر-طقم)' : 'Marine Dive Guides, Snorkel Guides, Helpers, Photographers & Boat Crew Sheet (جياد-هلابر-طقم)'}</h3>
          <div style="font-size:11.5px;color:var(--muted);">${ar ? 'مطابق تماماً لتبويب (جياد-هلابر-طقم) في شيت الحجوزات مع تشفير أرقام البطاقات وتصاريح CDWS لحماية الخصوصية:' : 'Exact 6-Column Roster matching Tab 5 of the Reservations Workbook (IDs/CDWS numbers strictly masked):'}</div>
        </div>
      </div>
      <div class="res-sheet-wrap">
        <table class="res-sheet-table" style="min-width:1060px;">
          <thead>
            <tr>
              <th>#</th>
              ${cols.map(([, title]) => `<th>${esc(title)}</th>`).join('')}
            </tr>
          </thead>
          <tbody>
            ${rowIndices.map((idx) => `
              <tr>
                <td class="c-center" style="font-weight:800;color:var(--muted);">${idx + 1}</td>
                ${cols.map(([k]) => {
                  const item = (mc[k] || [])[idx];
                  if (!item) return `<td class="c-zero">·</td>`;
                  return `
                    <td>
                      <div style="font-weight:800;">${esc(item.name_ar)}</div>
                      <div style="font-size:10.5px;color:var(--muted);display:flex;justify-content:space-between;gap:4px;">
                        ${item.code ? `<span style="font-family:monospace;">${esc(item.code)}</span>` : ''}
                        ${item.vessel ? `<span style="color:var(--cyan);font-weight:800;">🛥️ ${esc(item.vessel)}</span>` : ''}
                      </div>
                    </td>
                  `;
                }).join('')}
              </tr>
            `).join('')}
          </tbody>
        </table>
      </div>
    </div>
  `;
}

function renderResWorkbookTabsBar(ar, data, sellerOnlyView, subView, dispMode, positionCls = 'top-attached') {
  if (sellerOnlyView) return '';
  const tot = data.sheet_totals || {};
  const exCnt = (data.executors_manifest || []).length;
  const trCnt = (data.transfers_manifest || []).length;
  const excCnt = (data.excursions_manifest || []).length;
  const tabs = [
    ['sheet',      '📋', `${ar ? 'RESERVATION (شيت الحجوزات)' : 'RESERVATION Sheet'} (${fmt(tot.active_vouchers || 0)})`, subView === 'sheet' && dispMode !== 'cards'],
    ['operation',  '🛥️', `${ar ? 'OPERTION (المراكب والتنكات)' : 'OPERTION (Boats & Tanks)'} (${exCnt})`, subView === 'operation'],
    ['transfer',   '🚌', `${ar ? 'TRANSFIR (كشف الباصات)' : 'TRANSFIR (Bus Pickups)'} (${trCnt})`, subView === 'transfer'],
    ['excursions', '🏜️', `${ar ? 'RESERV (سفاري وخارجي)' : 'RESERV (Safari & Excursions)'} (${excCnt})`, subView === 'excursions'],
    ['crew',       '🤿', ar ? 'جياد-هلابر-طقم (الطاقم البحري)' : 'Marine Crew (جياد-هلابر-طقم)', subView === 'crew'],
    ['cards',      '📱', ar ? 'بطاقات الموبايل' : 'Mobile Cards', subView === 'sheet' && dispMode === 'cards']
  ];
  return `
    <div class="excel-tabs-bar ${positionCls}">
      ${tabs.map(([id, ico, lbl, isAct]) => `
        <button type="button" class="excel-sheet-tab ${isAct ? 'active' : ''}" onclick="openOfficialWorkbookSheet('reservations','${id}')">
          <span>${ico}</span><span>${esc(lbl)}</span>
        </button>
      `).join('')}
    </div>
  `;
}

function renderVouchersOps(ar) {
  const ws = STATE.ws || {};
  const myStats = ws.my_sales_stats;
  const sellerOnlyView = isSalesRepUser();
  const deskHiddenFin = isResOrOpsDeskOnly();
  const showCostReports = canViewTripCosts();
  const canAdjust = hasPerm('ops.view_manifests', 'ops.assign_boat_driver', 'ops.allocate_divers_extras', 'res.manage_bookings', 'jetty.scan_boarding_collect_rest', 'safe.record_tx', 'gl.view_all_ledgers', 'bi.view_executive');
  const canOpsConfirm = hasPerm('ops.view_manifests', 'ops.assign_boat_driver', 'ops.allocate_divers_extras', 'res.manage_bookings', 'bi.view_executive');

  const data = STATE.resSheetData || synthesizeSheetFallbackFromWs(ws, ar);
  const tl = data.timeline_summary || {};
  const cur = tl.current_today || {};
  const fut = tl.future_upcoming || {};
  const past = tl.past_completed || {};
  const tot = data.sheet_totals || {};
  const hz = data.horizon || 'day_sheet';
  const todayIso = cur.date || data.ref_today || '<?= gmdate('Y-m-d') ?>';
  const isNarrowMobile = (typeof window !== 'undefined' && Number(window.innerWidth || 0) > 0 && Number(window.innerWidth) < 768);
  const dispMode = STATE.resDisplayMode === 'auto' ? ((sellerOnlyView || isNarrowMobile) ? 'cards' : 'table') : STATE.resDisplayMode;
  const nextDispMode = dispMode === 'cards' ? 'table' : 'cards';
  const subView = STATE.resSubView || 'sheet';
  const groupMode = STATE.resGroupBy || 'date';
  const multiDatesCount = (data.days_grouped || []).length;
  const catGroups = data.categories_grouped || [];
  const supGroups = data.suppliers_grouped || [];

  const sectionOpts = [
    ['ALL', ar ? 'كل أقسام الشيت' : 'All Sheet Sections'],
    ['CYRENE_ISLAND', ar ? '⚓ سيرين وآيلاند والمركز' : '⚓ Cyrene & Island Boats'],
    ['DREAMS_FAYROUZ', ar ? '🌴 دريمز والفيروز' : '🌴 Dreams & El Fayrouz'],
    ['OUT_SIDE_B2B', ar ? '🤝 شركات السياحة (Out Side)' : '🤝 Out Side & B2B'],
    ['PRIVATE_SHARING_BOAT', ar ? '🛥️ يخوت خاصة ومشتركة' : '🛥️ Private & Sharing Boats'],
    ['DIVING_BEACH', ar ? '🏖️ غطس الشاطئ والفنار' : '🏖️ Diving Beach'],
    ['OUT_CITY_TRIPS', ar ? '🚌 رحلات خارجية وغواصة وقاهرة' : '🚌 Out City / Submarine / Cairo'],
    ['SAFARI', ar ? '🏜️ رحلات السفاري والبدوي' : '🏜️ Safari (Quad/Buggy/Camel)'],
    ['WATER_SPORTS', ar ? '🚤 الألعاب المائية واللنشات' : '🚤 Water Sports & Speedboat']
  ];

  const waitingConfirm = (ws.vouchers || []).filter((v) => String(v.workflow_status || '') === 'AWAITING_SELLER_CONFIRM').length;

  let activeSheetBody = '';
  if (subView === 'operation') {
    activeSheetBody = renderBoatOperationManifest(data, ar);
  } else if (subView === 'transfer') {
    activeSheetBody = renderBusTransferManifest(data, ar);
  } else if (subView === 'excursions') {
    activeSheetBody = renderExcursionsReservSheet(data, ar);
  } else if (subView === 'crew') {
    activeSheetBody = renderMarineCrewRosterSheet(data, ar);
  } else if (dispMode === 'cards') {
    activeSheetBody = renderSheetMobileCardsGrid(data.rows || [], ar, canOpsConfirm, canAdjust, data);
  } else {
    activeSheetBody = renderOfficialSheetTable(data, ar, canOpsConfirm, canAdjust);
  }

  const activeMo = data.active_month || (STATE.resMonth && STATE.resMonth !== 'ALL' ? STATE.resMonth : '') || data.latest_full_sheet_month || '2026-11';
  const monthsSum = (data.available_months_summary && data.available_months_summary.length)
    ? data.available_months_summary
    : ((data.available_months || []).map((m) => ({ month: m, rows_count: 0, days_count: 0, pax_count: 0 })));
  const activeMoMeta = monthsSum.find((x) => x.month === activeMo) || { month: activeMo, rows_count: Number(tot.total_rows || 0), days_count: (data.month_days_strip || []).length, pax_count: Number(tot.total_pax || 0) };
  const quickMonths = monthsSum.filter((x) => Number(x.rows_count || 0) >= 10 || x.month === '2026-11' || x.month === '2026-10' || x.month === '2026-12').slice(0, 5);
  const daysStrip = (data.month_days_strip && data.month_days_strip.length) ? data.month_days_strip : (data.recent_dates || []);
  const activeFiltersCount = (STATE.resSection !== 'ALL' ? 1 : 0) + (STATE.resExecutor !== 'ALL' ? 1 : 0) + (STATE.resState !== 'ALL' ? 1 : 0) + (hz === 'date_range' ? 1 : 0);

  return `
    ${sellerOnlyView ? `
      <div class="grid grid-3" style="margin-bottom:10px;">
        <div class="card" style="padding:11px;"><div class="kpi-label">${ar ? 'إجمالي حجوزاتي' : 'My Bookings'}</div><div class="kpi-val">${fmt(myStats ? myStats.total_vouchers : (ws.vouchers || []).length)}</div></div>
        <div class="card" style="padding:11px;"><div class="kpi-label">${ar ? 'بانتظار تأكيدي' : 'Need My Confirm'}</div><div class="kpi-val" style="color:${waitingConfirm > 0 ? '#fcd34d' : 'var(--teal)'};">${fmt(waitingConfirm)}</div></div>
        <div class="card" style="padding:11px;"><div class="kpi-label">${ar ? 'إجمالي مبيعاتي المنفذة' : 'Completed Sales'}</div><div class="kpi-val pos">${fmt(myStats ? myStats.est_rev_egp : 0)} EGP</div></div>
      </div>
    ` : `
      <!-- Prominent Hero CTA + Category & Supplier Grouping Switcher -->
      <div class="card" style="margin-bottom:10px;padding:12px 14px;background:linear-gradient(135deg,rgba(16,185,129,0.16),rgba(14,165,233,0.12));border-color:rgba(16,185,129,0.48);display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
        <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
          ${hasReservationDeskPerm() ? `
            <button type="button" id="bigNewReservationBtn" class="btn btn-emerald" style="padding:13px 24px;font-size:15.5px;font-weight:900;border-radius:12px;box-shadow:0 6px 20px rgba(16,185,129,0.32);" onclick="STATE.activeTab='new_voucher';renderApp();">
              ➕ ${ar ? 'إضافة حجز جديد / إدخال فوتشر سريع' : 'New Reservation / Fast Voucher Entry'}
            </button>
          ` : ''}
          ${hasOperationDeskPerm() ? `
            <button type="button" class="btn btn-primary" style="padding:10px 16px;font-size:13px;font-weight:900;border-radius:10px;" onclick="navigateErpTab('boat_divers_ops')">
              🛥️🤿 ${ar ? 'تشغيل المراكب وتوزيع الغواصين والإكسترا' : 'Boats, Divers & Extra Dives Ops'}
            </button>
          ` : ''}
        </div>
        <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
          <span style="font-size:11.5px;font-weight:900;color:#7dd3fc;">🗂️ ${ar ? 'تجميع الشيت حسب:' : 'Group Trips By:'}</span>
          <button type="button" class="btn ${groupMode === 'date' ? 'btn-primary' : ''}" style="padding:6px 11px;font-size:12px;font-weight:800;" onclick="STATE.resGroupBy='date';renderApp();">
            📅 ${ar ? 'التاريخ / الأقسام' : 'Date / Sections'}
          </button>
          <button type="button" id="grpByCategoryBtn" class="btn ${groupMode === 'category' ? 'btn-emerald' : ''}" style="padding:6px 11px;font-size:12px;font-weight:800;" onclick="STATE.resGroupBy='category';STATE.resSubView='sheet';renderApp();">
            🧭 ${ar ? 'تصنيف الرحلة (وايت آيلاند / سفاري...)' : 'Trip Category'} (${catGroups.length})
          </button>
          <button type="button" id="grpBySupplierBtn" class="btn ${groupMode === 'supplier' ? 'btn-amber' : ''}" style="padding:6px 11px;font-size:12px;font-weight:800;" onclick="STATE.resGroupBy='supplier';STATE.resSubView='sheet';renderApp();">
            🛥️ ${ar ? 'المركب / المورد المنفذ' : 'Boat / Supplier'} (${supGroups.length})
          </button>
        </div>
      </div>
    `}

    <!-- Full Month / Current / Future / Past & Daily Sheet Horizon Cards -->
    <div class="res-horizon-grid">
      <button type="button" class="res-horizon-card ${hz === 'month_sheet' ? 'active' : ''}" onclick="openFullMonthReservationSheet('${esc(activeMo)}')">
        <div style="font-size:11.5px;font-weight:900;color:#6ee7b7;">📗 ${ar ? `شيت شهر ${esc(activeMo)} بالكامل (كل الأيام)` : `Full Month Sheet (${esc(activeMo)})`}</div>
        <div style="font-size:20px;font-weight:900;">${fmt(activeMoMeta.rows_count || tot.total_rows || 0)} <span style="font-size:12px;color:var(--muted);">${ar ? 'حجز' : 'Vouchers'} • ${fmt(activeMoMeta.pax_count || tot.total_pax || 0)} PAX</span></div>
        <div style="font-size:11px;color:#a7f3d0;">📅 ${ar ? `كل رحلات الشهر (${fmt(activeMoMeta.days_count || daysStrip.length)} يوم تشغيل)` : `All Month Trips (${fmt(activeMoMeta.days_count || daysStrip.length)} Operating Days)`}</div>
      </button>

      <button type="button" class="res-horizon-card ${hz === 'current' ? 'active' : ''}" onclick="jumpToTodayReservations()">
        <div style="font-size:11.5px;font-weight:900;color:#34d399;">🟢 ${ar ? 'رحلات اليوم (الحالية)' : 'Current / Today Trips'}</div>
        <div style="font-size:20px;font-weight:900;">${fmt(cur.vouchers_count)} <span style="font-size:12px;color:var(--muted);">${ar ? 'حجز' : 'Vouchers'} • ${fmt(cur.total_pax)} PAX</span></div>
        <div style="font-size:11px;color:#a7f3d0;">📅 ${esc(todayIso)} • Rest: <b>${fmt(cur.rest_egp)} LE</b></div>
      </button>

      <button type="button" class="res-horizon-card ${hz === 'future' ? 'active' : ''}" onclick="reloadReservationsSheet({horizon:'future', date:'', month:'ALL', page:1})">
        <div style="font-size:11.5px;font-weight:900;color:#38bdf8;">🔵 ${ar ? 'الرحلات القادمة والمستقبلية' : 'Future & Upcoming Trips'}</div>
        <div style="font-size:20px;font-weight:900;">${fmt(fut.vouchers_count)} <span style="font-size:12px;color:var(--muted);">${ar ? 'حجز' : 'Vouchers'} • ${fmt(fut.total_pax)} PAX</span></div>
        <div style="font-size:11px;color:#bae6fd;">${fut.next_date ? `${ar ? 'أقرب موعد:' : 'Next Date:'} <b>${esc(fut.next_date)}</b>` : (ar ? 'حجوزات الأيام القادمة' : 'Upcoming scheduled trips')}</div>
      </button>

      <button type="button" class="res-horizon-card ${hz === 'past' ? 'active' : ''}" onclick="reloadReservationsSheet({horizon:'past', date:'', month:'ALL', page:1})">
        <div style="font-size:11.5px;font-weight:900;color:#fcd34d;">⚪ ${ar ? 'الرحلات السابقة والأرشيف' : 'Past & Completed Trips'}</div>
        <div style="font-size:20px;font-weight:900;">${fmt(past.vouchers_count)} <span style="font-size:12px;color:var(--muted);">${ar ? 'حجز' : 'Vouchers'} • ${fmt(past.total_pax)} PAX</span></div>
        <div style="font-size:11px;color:#fde68a;">${past.latest_date ? `${ar ? 'آخر شيت:' : 'Latest:'} <b>${esc(past.latest_date)}</b>` : ''}${!deskHiddenFin && past.rev_egp !== undefined ? ` • ${fmt(past.rev_egp)} LE` : ''}</div>
      </button>

      <button type="button" class="res-horizon-card ${hz === 'day_sheet' ? 'active' : ''}" onclick="reloadReservationsSheet({horizon:'day_sheet', date:'${esc(data.active_date || past.latest_date || '2026-11-01')}', page:1})">
        <div style="font-size:11.5px;font-weight:900;color:#f472b6;">📋 ${ar ? 'شيت الحجوزات ليوم محدد' : 'Daily Reservation Sheet'}</div>
        <div style="font-size:18px;font-weight:900;">${esc(data.active_date || past.latest_date || '2026-11-01')} ${data.active_weekday_ar ? `<span style="font-size:12px;color:#fbcfe8;">(${esc(data.active_weekday_ar)})</span>` : ''}</div>
        <div style="font-size:11px;color:#fbcfe8;">${ar ? 'نفس تصميم شيت الإكسيل اليومي (5 شيتات)' : 'Exact 5-Tab Excel Daily Workbook'}</div>
      </button>
    </div>

    <!-- Unverified Deposit & Anti-Duplication Alert Bar (ERP v3.10 — Hidden for Res/Ops Desk-Only Roles) -->
    ${!deskHiddenFin && ((data.global_unverified_alert && Number(data.global_unverified_alert.count || 0) > 0) || !sellerOnlyView) ? `
      <div class="card" style="margin-bottom:10px;padding:10px 13px;background:${(data.global_unverified_alert && Number(data.global_unverified_alert.count || 0) > 0) ? 'rgba(245,158,11,0.14)' : 'rgba(14,165,233,0.08)'};border-color:${(data.global_unverified_alert && Number(data.global_unverified_alert.count || 0) > 0) ? 'rgba(245,158,11,0.48)' : 'var(--border)'};display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;">
        <div style="font-size:12.5px;line-height:1.5;">
          ${(data.global_unverified_alert && Number(data.global_unverified_alert.count || 0) > 0)
            ? `<b style="color:#fde68a;">⚠️ ${ar ? 'تنبيه رقابة الخزينة والمحاسبة:' : 'Treasury & Accounting Audit Alert:'}</b>
               <span style="color:#fef3c7;">${ar
                 ? `يوجد <b>${fmt(data.global_unverified_alert.count)}</b> حجز بمبالغ عربون/مدفوع معلنة (<b>${fmt(data.global_unverified_alert.amount_egp)} ج.م</b>) بدون إيصال استلام من المحاسب!`
                 : `<b>${fmt(data.global_unverified_alert.count)}</b> reservation(s) claim <b>${fmt(data.global_unverified_alert.amount_egp)} EGP</b> paid deposit with NO Accountant Treasury Receipt!`}</span>`
            : `<b style="color:#6ee7b7;">🛡️ ${ar ? 'رقابة الخزينة ومنع تكرار الحجوزات نشطة:' : 'Treasury Receipt Audit & Anti-Duplication Active:'}</b>
               <span style="color:var(--muted);">${ar ? 'جميع مبالغ العربون مؤكدة بإيصالات، ومنع تكرار حجوزات نفس العميل مفعل.' : 'All claimed deposits verified & online client/activity deduplication active.'}</span>`}
        </div>
        <div style="display:flex;gap:6px;flex-wrap:wrap;">
          ${(data.global_unverified_alert && Number(data.global_unverified_alert.count || 0) > 0) ? `
            <button type="button" class="btn btn-amber" style="padding:5px 10px;font-size:11.5px;font-weight:900;" onclick="STATE.resState='UNVERIFIED_DEPOSIT';reloadReservationsSheet({horizon:'all', date:'', state:'UNVERIFIED_DEPOSIT', page:1})">
              🏦 ${ar ? 'مراجعة العربون بدون إيصال' : 'Review Unverified Deposits'} (${fmt(data.global_unverified_alert.count)})
            </button>
          ` : ''}
          ${!sellerOnlyView && hasPerm('bi.view_executive', 'gl.view_all_ledgers', 'ops.view_manifests', 'crm.manage_leads_ads') ? `
            <button type="button" class="btn" style="padding:5px 10px;font-size:11.5px;" onclick="runDeduplicateReservations()">
              🧹 ${ar ? 'دمج الحجوزات المكررة' : 'Merge Duplicate Bookings'}
            </button>
          ` : ''}
        </div>
      </div>
    ` : ''}

    <!-- Month Workbook Bar, Today Finder, Interactive Calendar, Date Range & Sheet Filters (ERP v3.15) -->
    <div class="card" style="margin-bottom:10px;padding:12px;">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:10px;">
        <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
          ${!sellerOnlyView ? `<span class="excel-fx-tag">fx =RESERVATION_SHEET(${esc(hz === 'month_sheet' ? (activeMo + '_ALL_MONTH') : (hz === 'date_range' ? ((data.date_from || '') + '..' + (data.date_to || '')) : (data.active_date || hz)))})</span>` : ''}
          <button type="button" class="btn ${hz === 'current' || data.active_date === todayIso ? 'btn-emerald' : ''}" style="padding:6px 11px;font-size:12px;font-weight:900;border-color:rgba(16,185,129,0.6);" onclick="jumpToTodayReservations()">
            🟢 ${ar ? `رحلات اليوم (${esc(todayIso.slice(5))})` : `Today Trips (${esc(todayIso.slice(5))})`} [${fmt(cur.vouchers_count || 0)}]
          </button>
          <button type="button" class="btn ${STATE.resCalendarOpen ? 'btn-primary' : ''}" style="padding:6px 11px;font-size:12px;font-weight:900;border-color:rgba(0,210,255,0.55);" onclick="STATE.resCalendarOpen=!STATE.resCalendarOpen;renderApp();">
            📅 ${ar ? 'تقويم الحجوزات' : 'Calendar'} ${STATE.resCalendarOpen ? '▴' : '▾'}
          </button>
          ${monthsSum.length ? `
            <select style="width:auto;padding:6px 10px;font-weight:900;border-color:rgba(16,185,129,0.55);" onchange="if(this.value==='ALL'){reloadReservationsSheet({horizon:'all',month:'ALL',date:'',page:1});}else{openFullMonthReservationSheet(this.value);}">
              <option value="ALL" ${hz === 'all' && STATE.resMonth === 'ALL' ? 'selected' : ''}>📅 ${ar ? 'كل الشهور' : 'All Months'}</option>
              ${monthsSum.map((ms) => `<option value="${esc(ms.month)}" ${(hz === 'month_sheet' && activeMo === ms.month) || (STATE.resMonth === ms.month && hz !== 'all') ? 'selected' : ''}>📅 ${esc(ms.month)}${ms.rows_count ? ` (${fmt(ms.rows_count)} ${ar ? 'حجز' : 'Trips'})` : ''}</option>`).join('')}
            </select>
          ` : ''}
          ${quickMonths.map((qm) => `
            <button type="button" class="btn ${(hz === 'month_sheet' && activeMo === qm.month) ? 'btn-emerald' : ''}" style="padding:5px 9px;font-size:11.5px;font-weight:800;" onclick="openFullMonthReservationSheet('${esc(qm.month)}')">
              📗 ${esc(qm.month)} ${ar ? 'كل الشهر' : 'Full Month'}${qm.rows_count ? ` (${fmt(qm.rows_count)})` : ''}
            </button>
          `).join('')}
          ${data.prev_active_date ? `<button type="button" class="btn" style="padding:6px 9px;" onclick="reloadReservationsSheet({horizon:'day_sheet', date:'${esc(data.prev_active_date)}', page:1})">◀ ${ar ? 'السابق' : 'Prev'} (${esc(data.prev_active_date.slice(5))})</button>` : ''}
          <input type="date" aria-label="${ar ? 'اختر تاريخ الرحلات' : 'Jump to Date'}" value="${esc(data.active_date || '')}" style="width:auto;padding:6px 10px;font-weight:800;" onchange="if(this.value)reloadReservationsSheet({horizon:'day_sheet', date:this.value, page:1})">
          ${data.next_active_date ? `<button type="button" class="btn" style="padding:6px 9px;" onclick="reloadReservationsSheet({horizon:'day_sheet', date:'${esc(data.next_active_date)}', page:1})">${ar ? 'التالي' : 'Next'} (${esc(data.next_active_date.slice(5))}) ▶</button>` : ''}
          <button type="button" class="btn ${hz === 'all' ? 'btn-primary' : ''}" style="padding:6px 9px;" onclick="reloadReservationsSheet({horizon:'all', month:'ALL', date:'', page:1})">🗂️ ${ar ? 'كل التواريخ' : 'All Dates'}</button>
        </div>

        <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
          ${multiDatesCount > 1 && groupMode === 'date' ? `
            <button type="button" class="btn" style="padding:5px 9px;font-size:11.5px;font-weight:800;" onclick="collapseAllResDates(true)" title="${ar ? 'طي جميع التواريخ لسهولة الوصول لأي يوم' : 'Collapse all dates to scan days quickly'}">📁 ${ar ? 'طي التواريخ' : 'Collapse Dates'}</button>
            <button type="button" class="btn" style="padding:5px 9px;font-size:11.5px;font-weight:800;" onclick="collapseAllResDates(false)" title="${ar ? 'فتح جميع التواريخ' : 'Expand all dates'}">📂 ${ar ? 'فتح التواريخ' : 'Expand Dates'}</button>
          ` : ''}
          <button type="button" class="btn ${dispMode === 'cards' ? 'btn-amber' : ''}" style="padding:5px 10px;font-size:11.5px;font-weight:800;" onclick="STATE.resSubView='sheet';STATE.resDisplayMode='${nextDispMode}';renderApp();">
            ${dispMode === 'cards' ? `📋 ${ar ? 'عرض الجدول' : 'Sheet View'}` : `📱 ${ar ? 'بطاقات موبايل' : 'Mobile Cards'}`}
          </button>
          <button type="button" class="btn ${STATE.resFocusSheet ? 'btn-primary' : ''} desktop-only-inline" style="padding:5px 10px;font-size:11.5px;font-weight:800;" onclick="toggleResFocusSheet()" title="${ar ? 'عرض الشيت بملء الشاشة على الكمبيوتر' : 'Fit full-screen sheet mode on desktop'}">
            🖥️ ${STATE.resFocusSheet ? (ar ? 'وضع عادي' : 'Exit Focus') : (ar ? 'ملء الشاشة' : 'Full-Screen')}
          </button>
          <button type="button" class="btn btn-emerald" style="padding:5px 10px;font-size:11.5px;" onclick="exportCurrentResSheetCsv()">⬇️ ${ar ? 'تصدير Excel/CSV' : 'Export CSV'}</button>
          ${hasReservationDeskPerm() ? `<button type="button" class="btn btn-primary" style="padding:5px 11px;font-size:11.5px;" onclick="STATE.activeTab='${sellerOnlyView ? 'seller_pitch' : 'new_voucher'}';renderApp();">➕ ${ar ? 'حجز جديد' : 'New Booking'}</button>` : ''}
        </div>
      </div>

      ${STATE.resCalendarOpen ? renderInteractiveResCalendarHtml(data, ar) : ''}

      ${daysStrip.length ? `
        <div class="res-date-strip">
          <button type="button" class="res-date-chip ${hz === 'month_sheet' ? 'active' : ''}" style="border-color:rgba(16,185,129,0.55);" onclick="openFullMonthReservationSheet('${esc(activeMo)}')">
            <span>📗 ${ar ? `كل أيام ${esc(activeMo)} بالكامل` : `All ${esc(activeMo)} Days`}</span>
            <span style="font-size:10px;opacity:0.9;">${fmt(activeMoMeta.rows_count || tot.total_rows || 0)} ${ar ? 'حجز' : 'Vou'} • ${fmt(activeMoMeta.pax_count || tot.total_pax || 0)} PAX</span>
          </button>
          <button type="button" class="res-date-chip ${hz === 'current' || data.active_date === todayIso ? 'active' : ''}" style="border-color:rgba(52,211,153,0.65);" onclick="jumpToTodayReservations()">
            <span>🟢 ${ar ? 'اليوم' : 'Today'} (${esc(todayIso.slice(5))})</span>
            <span style="font-size:10px;opacity:0.9;">${fmt(cur.vouchers_count || 0)} ${ar ? 'حجز' : 'Vou'} • ${fmt(cur.total_pax || 0)} PAX</span>
          </button>
          ${daysStrip.map((d) => {
            const isAct = (hz === 'day_sheet' || hz === 'current') && data.active_date === d.date;
            const dot = d.time_bucket === 'CURRENT' ? '🟢' : (d.time_bucket === 'FUTURE' ? '🔵' : '📋');
            return `
              <button type="button" class="res-date-chip ${isAct ? 'active' : ''}" onclick="reloadReservationsSheet({horizon:'day_sheet', date:'${esc(d.date)}', page:1})">
                <span>${dot} ${esc(d.date.slice(5))} ${d.weekday_ar ? esc(d.weekday_ar) : ''}</span>
                <span style="font-size:10px;opacity:0.86;">${d.rows_count} ${ar ? 'حجز' : 'Vou'} • ${d.pax_count} PAX</span>
              </button>
            `;
          }).join('')}
        </div>
      ` : ''}

      ${(STATE.resDrillLabel || (STATE.resSeller && STATE.resSeller !== 'ALL') || STATE.resSearch || (STATE.resState && STATE.resState !== 'ALL') || (STATE.resExecutor && STATE.resExecutor !== 'ALL')) ? `
        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-top:6px;padding:7px 11px;border-radius:9px;background:rgba(16,185,129,0.14);border:1px solid rgba(16,185,129,0.42);">
          <div style="font-size:12px;font-weight:900;color:#6ee7b7;display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
            <span>🎯 ${ar ? 'فلتر نشط:' : 'Active Filter:'}</span>
            <span>${esc(STATE.resDrillLabel ? (ar ? STATE.resDrillLabel.ar : STATE.resDrillLabel.en) : [STATE.resSeller !== 'ALL' ? STATE.resSeller : '', STATE.resExecutor !== 'ALL' ? STATE.resExecutor : '', STATE.resState !== 'ALL' ? STATE.resState : '', STATE.resSearch].filter(Boolean).join(' • '))}</span>
          </div>
          <div style="display:flex;gap:6px;flex-wrap:wrap;">
            <button type="button" class="btn" style="padding:3px 9px;font-size:11px;font-weight:800;" onclick="clearReservationsDrillDown()">✕ ${ar ? 'إلغاء الفلتر وعرض الكل' : 'Clear Filter'}</button>
            ${Array.isArray(STATE.navHistory) && STATE.navHistory.length > 0 ? `<button type="button" class="btn btn-primary" style="padding:3px 9px;font-size:11px;font-weight:800;" onclick="goBackErpNav()">← ${ar ? 'رجوع' : 'Back'}</button>` : ''}
          </div>
        </div>
      ` : ''}

      <!-- Instant Search + Mobile Filter Toggle + Collapsible Advanced Filters & Custom Date Range -->
      <div style="display:flex;gap:8px;align-items:center;margin-top:6px;flex-wrap:wrap;">
        <input type="search" style="flex:1;min-width:210px;" placeholder="🔍 ${ar ? 'ابحث برقم الفوتشر، الفندق، الرحلة، الغرفة، الضيف، البائع...' : 'Search Vou, Hotel, Trip, Room, Guest, Sales...'}" value="${esc(STATE.resSearch || '')}" onkeydown="if(event.key==='Enter'){reloadReservationsSheet({q:this.value, page:1});}" onchange="reloadReservationsSheet({q:this.value, page:1})">
        <button type="button" class="btn mobile-filter-toggle-btn ${STATE.mobileFiltersOpen || activeFiltersCount > 0 ? 'btn-primary' : ''}" onclick="STATE.mobileFiltersOpen=!STATE.mobileFiltersOpen;renderApp();">
          ⚙️ ${ar ? 'فلاتر وتاريخ' : 'Filters & Dates'}${activeFiltersCount > 0 ? ` (${activeFiltersCount})` : ''} ${STATE.mobileFiltersOpen ? '▴' : '▾'}
        </button>
      </div>

      <div class="res-filters-collapsible ${STATE.mobileFiltersOpen || activeFiltersCount > 0 ? '' : 'mob-collapsed'}" style="margin-top:8px;">
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(155px,1fr));gap:8px;">
          <select onchange="reloadReservationsSheet({section:this.value, page:1})">
            ${sectionOpts.map(([k, lbl]) => `<option value="${k}" ${STATE.resSection === k ? 'selected' : ''}>${esc(lbl)}</option>`).join('')}
          </select>
          <select onchange="reloadReservationsSheet({executor:this.value, page:1})">
            <option value="ALL">${ar ? '🛥️ كل المراكب والمنفذين (EXCUTER)' : '🛥️ All Boats / Executors'}</option>
            ${(data.available_executors || []).map((ex) => `<option value="${esc(ex)}" ${STATE.resExecutor === ex ? 'selected' : ''}>${esc(ex)}</option>`).join('')}
          </select>
          <select onchange="reloadReservationsSheet({state:this.value, page:1})">
            <option value="ALL" ${STATE.resState === 'ALL' ? 'selected' : ''}>${ar ? 'كل الحالات (شامل الملغي)' : 'All Statuses (incl. Cancel)'}</option>
            <option value="EXECUTED" ${STATE.resState === 'EXECUTED' ? 'selected' : ''}>✅ ${ar ? 'المنفذ والمؤكد فقط' : 'Active / Executed Only'}</option>
            <option value="OPEN_REST" ${STATE.resState === 'OPEN_REST' ? 'selected' : ''}>💵 ${ar ? 'عليه باقي للتحصيل (Rest)' : 'Has Open Rest Due'}</option>
            ${!deskHiddenFin ? `<option value="UNVERIFIED_DEPOSIT" ${STATE.resState === 'UNVERIFIED_DEPOSIT' ? 'selected' : ''}>⚠️ ${ar ? 'عربون بدون إيصال محاسب' : 'Unverified Deposit (No Receipt)'}</option>` : ''}
            <option value="CANCELLED" ${STATE.resState === 'CANCELLED' ? 'selected' : ''}>❌ ${ar ? 'الملغي فقط (CANCEL)' : 'Cancelled Only'}</option>
          </select>
          <div style="display:flex;align-items:center;gap:4px;grid-column:span 2;min-width:265px;">
            <span style="font-size:11px;color:var(--muted);font-weight:800;white-space:nowrap;">📅 ${ar ? 'فترة:' : 'Range:'}</span>
            <input type="date" id="resFilterDateFrom" value="${esc(data.date_from || STATE.resDateFrom || '')}" title="${ar ? 'من تاريخ' : 'From Date'}" style="padding:6px 7px;font-size:11.5px;">
            <span style="color:var(--muted);font-size:11px;">→</span>
            <input type="date" id="resFilterDateTo" value="${esc(data.date_to || STATE.resDateTo || '')}" title="${ar ? 'إلى تاريخ' : 'To Date'}" style="padding:6px 7px;font-size:11.5px;">
            <button type="button" class="btn ${hz === 'date_range' ? 'btn-primary' : ''}" style="padding:6px 9px;font-size:11.5px;white-space:nowrap;" onclick="applyResDateRangeFilter()">🔍 ${ar ? 'عرض' : 'Go'}</button>
          </div>
        </div>
      </div>

      <!-- Live Sheet Totals Strip matching Excel Top Summary -->
      <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-top:10px;padding:8px 11px;border-radius:10px;background:rgba(4,16,30,0.72);border:1px solid rgba(125,211,252,0.18);font-size:12px;">
        <div style="color:#f8fafc;">
          🎫 <b>${fmt(tot.active_vouchers)}</b> ${ar ? 'حجز نشط' : 'Active Vouchers'}
          ${Number(tot.cancelled_vouchers || 0) > 0 ? `<span style="color:#fca5a5;"> • ❌ ${fmt(tot.cancelled_vouchers)} ${ar ? 'ملغي' : 'Cancelled'}</span>` : ''}
        </div>
        <div style="color:#7dd3fc;font-weight:800;">
          👨‍👩‍👧 PAX: <b>${fmt(tot.adl)}</b> Adl + <b>${fmt(tot.ch)}</b> CH + <b>${fmt(tot.inf)}</b> Inf = <b style="color:#fde68a;">${fmt(tot.total_pax)} PAX</b>
        </div>
        <div style="color:#6ee7b7;font-weight:800;">
          🤿 Snk: <b>${fmt(tot.snk)}</b> | 1-Intro: <b>${fmt(tot.intro1)}</b> | 2-Intro: <b>${fmt(tot.intro2)}</b> | <b>Total Intro: ${fmt(Number(tot.intro1 || 0) + 2 * Number(tot.intro2 || 0))}</b> | Diver: <b>${fmt(tot.diver)}</b>
        </div>
        <div style="color:#f8fafc;">
          ${deskHiddenFin ? '' : `✅ ${ar ? 'مؤكد بالخزينة:' : 'Verified Safe:'} <b style="color:#34d399;">${fmt(tot.verified_paid_egp ?? tot.paid_egp)} LE</b>${Number(tot.unverified_deposit_egp || 0) > 0.5 ? ` • <span style="color:#fbbf24;font-weight:900;">⚠️ ${ar ? 'عربون بدون إيصال:' : 'Unverified:'} ${fmt(tot.unverified_deposit_egp)} LE</span>` : ''} • `}
          Rest: <b style="color:${Number(tot.rest_egp || 0) > 0.5 ? '#fda4af' : '#34d399'};">${fmt(tot.rest_egp)} LE</b>
        </div>
      </div>

      <!-- Connected Reports & Boat Operations Strip (Strict Cost/Finance Gate Applied) -->
      <div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:8px;align-items:center;">
        <button type="button" class="btn" style="padding:5px 10px;font-size:11.5px;border-color:rgba(0,210,255,0.45);color:#7dd3fc;" onclick="openNationalityReportModal(STATE.resMonth !== 'ALL' ? STATE.resMonth : '2026-11')">🌍 ${ar ? 'تقرير الجنسيات خلال الفترة' : 'Nationality Period Report'}</button>
        <button type="button" class="btn" style="padding:5px 10px;font-size:11.5px;border-color:rgba(16,185,129,0.45);color:#6ee7b7;" onclick="openExecutorLedgerModal(STATE.resExecutor && STATE.resExecutor !== 'ALL' ? STATE.resExecutor : 'OCEANO', STATE.resMonth !== 'ALL' ? STATE.resMonth : '2026-11')">🛥️ ${ar ? 'شيت وكشف المركب / المنفذ' : 'Boat / Executor Sheet'}</button>
        ${hasOperationDeskPerm() ? `<button type="button" class="btn btn-primary" style="padding:5px 10px;font-size:11.5px;" onclick="navigateErpTab('boat_divers_ops')">🤿 ${ar ? 'توزيع الغواصين والإكسترا على المراكب' : 'Allocate Divers & Extra Dives'}</button>` : ''}
        ${!sellerOnlyView && (showCostReports || hasPerm('safe.view_balances')) ? `<button type="button" class="btn" style="padding:5px 10px;font-size:11.5px;background:rgba(16,185,129,0.14);border-color:rgba(16,185,129,0.62);color:#34d399;font-weight:900;" onclick="openB2bClientInvoiceModal('AR_DARWISH', STATE.resMonth !== 'ALL' ? STATE.resMonth : 'ALL')">🏢 ${ar ? 'فواتير عملاء الشركات B2B (نحصل منهم)' : 'B2B Clients Receivable Invoices (Darwish & Partners)'}</button>` : ''}
        ${showCostReports ? `<button type="button" class="btn" style="padding:5px 10px;font-size:11.5px;border-color:rgba(245,158,11,0.45);color:#fde68a;" onclick="openSupplierInvoiceModal('AP_BAKAR', STATE.resMonth !== 'ALL' ? STATE.resMonth : '2026-11')">🧾 ${ar ? 'فواتير الموردين الخارجيين (التكلفة)' : 'Supplier Invoices (Trip Costs)'}</button>` : ''}
        ${showCostReports || hasPerm('hr.manage_payroll') ? `<button type="button" class="btn" style="padding:5px 10px;font-size:11.5px;border-color:rgba(168,85,247,0.45);color:#e9d5ff;" onclick="openSalariesCommissionsModal(STATE.resMonth !== 'ALL' ? STATE.resMonth : '2026-10')">💼 ${ar ? 'مرتبات الموظفين وعمولات البائعين' : 'Staff Salaries & Seller Commissions'}</button>` : ''}
      </div>
    </div>

    ${renderResWorkbookTabsBar(ar, data, sellerOnlyView, subView, dispMode, 'top-attached')}

    <div style="margin-top:8px;margin-bottom:8px;">
      ${activeSheetBody}
    </div>


    ${renderResWorkbookTabsBar(ar, data, sellerOnlyView, subView, dispMode, '')}

    ${Number(data.total_pages || 1) > 1 ? `
      <div style="display:flex;justify-content:center;align-items:center;gap:10px;margin-top:12px;">
        <button type="button" class="btn" ${data.page <= 1 ? 'disabled' : ''} onclick="reloadReservationsSheet({page:${Math.max(1, Number(data.page || 1) - 1)}})">◀ ${ar ? 'السابق' : 'Prev'}</button>
        <span style="font-size:12.5px;font-weight:800;">${ar ? 'صفحة' : 'Page'} ${data.page} / ${data.total_pages}</span>
        <button type="button" class="btn" ${data.page >= data.total_pages ? 'disabled' : ''} onclick="reloadReservationsSheet({page:${Math.min(Number(data.total_pages || 1), Number(data.page || 1) + 1)}})">${ar ? 'التالي' : 'Next'} ▶</button>
      </div>
    ` : ''}
  `;
}

let CURRENT_VERIFY_DEP_VOUCHER = null;
function openVerifyDepositModal(id) {
  const sheetList = (STATE.resSheetData && STATE.resSheetData.rows) || [];
  const wsList = (STATE.ws && STATE.ws.vouchers) || [];
  const onlList = (STATE.onlineSalesHub && STATE.onlineSalesHub.confirmed_sales) || (STATE.onlineHub && STATE.onlineHub.confirmed_sales) || [];
  const wbPendList = (STATE.workbookData && STATE.workbookData.cashbox_sheet && STATE.workbookData.cashbox_sheet.unverified_deposits && STATE.workbookData.cashbox_sheet.unverified_deposits.pending_rows) || [];
  const v = [...sheetList, ...wbPendList, ...wsList, ...onlList].find((x) => Number(x.id) === Number(id));
  if (!v) return;
  CURRENT_VERIFY_DEP_VOUCHER = v;
  const claimedEgp = Math.round(Number(v.deposit_claimed_egp || v.claimed_egp || v.paid_egp_equiv || v.deposit_egp_equiv || 0));
  document.getElementById('depVerVid').value = String(v.id);
  document.getElementById('depVerDecision').value = 'VERIFY_SAFE';
  document.getElementById('depVerAmount').value = String(claimedEgp > 0 ? claimedEgp : Number(v.gross_amount_egp || 0));
  document.getElementById('depVerCurrency').value = 'EGP';
  document.getElementById('depVerEvidenceRef').value = v.deposit_evidence_ref || '';
  document.getElementById('depVerCollectedFrom').value = v.sales_display || v.sales_rep || 'GUEST_DIRECT';
  document.getElementById('depVerNotes').value = '';
  const mth = String(v.deposit_payment_method || '').toUpperCase();
  if (mth === 'SAFE_JETTY') document.getElementById('depVerSafeCode').value = 'SAFE_JETTY';
  else if (mth === 'INSTAPAY' || mth === 'BANK_TRANSFER') document.getElementById('depVerSafeCode').value = 'BANK_CIB';
  else if (mth === 'VISA_POS') document.getElementById('depVerSafeCode').value = 'BANK_QNB';
  else document.getElementById('depVerSafeCode').value = 'SAFE_CYRENE';

  document.getElementById('depVerInfoBox').innerHTML = `
    <div>🎫 <b>Voucher:</b> <code>${esc(v.voucher_no)}</code> • <b>Trip:</b> ${esc(v.trip_name || '—')} (${esc(v.trip_date)})</div>
    <div>👤 <b>Guest:</b> ${esc(v.guest_name || v.divers_names || '—')} • 🏨 <b>Hotel:</b> ${esc(v.hotel_name || '—')} ${v.room_no ? '#' + esc(v.room_no) : ''}</div>
    <div>🏷️ <b>Seller / Channel:</b> ${esc(v.sales_display || v.sales_rep || '—')} ${v.deposit_payment_method ? `• <b>Declared Method:</b> ${esc(v.deposit_payment_method)}` : ''}</div>
    <div style="margin-top:4px;color:#fde68a;font-weight:900;">⚠️ المبلغ المعلن كعربون/مدفوع بدون إيصال محاسب: ${fmt(claimedEgp)} EGP (من إجمالي ${fmt(v.gross_amount_egp || v.estimated_revenue_egp || claimedEgp)} EGP)</div>
  `;
  toggleDepositVerifyFields();
  document.getElementById('depositVerifyModal').style.display = 'flex';
}

function toggleDepositVerifyFields() {
  const dec = document.getElementById('depVerDecision').value;
  const box = document.getElementById('depVerSafeFields');
  if (box) box.style.display = dec === 'VERIFY_SAFE' ? 'grid' : 'none';
}

async function submitVerifyDepositForm(e) {
  e.preventDefault();
  const decision = document.getElementById('depVerDecision').value;
  const evid = document.getElementById('depVerEvidenceRef').value.trim();
  if (decision === 'VERIFY_SAFE' && !evid) {
    alert(STATE.lang === 'ar' ? 'يرجى إدخال رقم إيصال الاستلام أو مرجع التحويل البنكي كدليل محاسبي إلزامي!' : 'Please enter the Treasury Receipt / Bank Transfer Reference # as mandatory accounting evidence!');
    return;
  }
  const res = await apiPost({
    action: 'verify_reservation_deposit',
    id: Number(document.getElementById('depVerVid').value),
    decision,
    safe_code: document.getElementById('depVerSafeCode').value,
    payment_method: document.getElementById('depVerMethod').value,
    received_amount: Number(document.getElementById('depVerAmount').value || 0),
    currency: document.getElementById('depVerCurrency').value,
    evidence_ref: evid,
    collected_from: document.getElementById('depVerCollectedFrom').value.trim(),
    notes: document.getElementById('depVerNotes').value.trim()
  });
  if (!res || !res.ok) {
    alert((res && res.error) || 'Failed to verify deposit');
    return;
  }
  document.getElementById('depositVerifyModal').style.display = 'none';
  STATE.workbookData = null;
  if (res.decision === 'REJECT_TO_REST') {
    showToast(`⚠️ Deposit on ${res.voucher_no} marked NOT received — ${fmt(res.new_rest_egp)} EGP moved back to Rest!`);
  } else {
    showToast(`✅ Treasury Receipt ${res.receipt_no} issued for ${res.voucher_no} (${fmt(res.verified_amount_egp)} EGP in ${res.safe_code})!`);
  }
  await loadUserData();
}

async function runDeduplicateReservations(resetUnpaidOnline = true) {
  const ar = STATE.lang === 'ar';
  const res = await apiPost({
    action: 'deduplicate_reservations',
    reset_unverified_online_paid: resetUnpaidOnline ? 1 : 0
  });
  if (!res || !res.ok) {
    alert((res && res.error) || 'Deduplication failed');
    return;
  }
  STATE.workbookData = null;
  STATE.onlineSalesHub = null;
  showToast(ar
    ? `🧹 تم التنظيف: دمج ${res.merged_count || 0} حجز مكرر وتصحيح ${res.unpaid_online_fixed_count || 0} حجز أونلاين غير مدفوع إلى REST!`
    : `🧹 Audit complete: merged ${res.merged_count || 0} duplicate(s) & moved ${res.unpaid_online_fixed_count || 0} unpaid online booking(s) to Open REST!`);
  await loadUserData();
}

async function promptAndSendGuestLoginEmail(voucherNo, guestUsername, currentEmail = '') {
  const ar = STATE.lang === 'ar';
  const entered = prompt(
    ar
      ? 'أدخل البريد الإلكتروني للضيف لإرسال بيانات دخول تطبيق VIP للرحلات القادمة:'
      : 'Enter Guest Email to send their Verified Club App Login Details:',
    currentEmail || ''
  );
  if (entered === null) return;
  const email = entered.trim();
  if (!email) return;
  const res = await apiPost({
    action: 'send_guest_login_email',
    voucher_no: voucherNo,
    guest_username: guestUsername,
    guest_email: email
  });
  if (!res || !res.ok) {
    alert((res && res.error) || 'Could not send login email');
    return;
  }
  showToast(`📧 Login credentials sent to ${res.guest_email} (@${res.guest_username})!`);
  await loadUserData();
}

async function sellerConfirmBooking(id) {
  const res = await apiPost({ action: 'seller_confirm_booking', id });
  if (res && res.ok) {
    const ga = res.guest_account || {};
    const extra = ga.email_sent
      ? ` & Login Emailed to ${ga.guest_email}!`
      : (ga.guest_username ? ` (VIP Account @${ga.guest_username} Active!)` : '!');
    showToast(`✅ Confirmed ${res.voucher_no}${extra}`);
    document.getElementById('notifModal').style.display = 'none';
    await loadUserData();
  } else {
    alert((res && res.error) || 'Could not confirm booking');
  }
}

async function sellerConfirmByVoucher(voucherNo) {
  const res = await apiPost({ action: 'seller_confirm_booking', voucher_no: voucherNo });
  if (res && res.ok) {
    const ga = res.guest_account || {};
    const extra = ga.email_sent
      ? ` & Login Emailed to ${ga.guest_email}!`
      : (ga.guest_username ? ` (VIP Account @${ga.guest_username} Active!)` : '!');
    showToast(`✅ Confirmed ${res.voucher_no}${extra}`);
    document.getElementById('notifModal').style.display = 'none';
    await loadUserData();
  } else {
    alert((res && res.error) || 'Could not confirm booking');
  }
}

async function opsConfirmReservation(id) {
  const vessel = prompt('Optional Vessel / Bus Assignment (e.g. OCEANO, OMAR_4, BUS_SAFARI) or leave blank:', 'OCEANO') || '';
  const res = await apiPost({ action: 'ops_confirm_reservation', id, vessel_code: vessel.toUpperCase(), pickup_time: '07:55–08:10' });
  if (res && res.ok) {
    showToast(`📋 Reservation ${res.voucher_no} Confirmed! Sent to Accounting & Jetty.`);
    await loadUserData();
  } else {
    alert((res && res.error) || 'Could not confirm reservation');
  }
}

let CURRENT_ADJ_VOUCHER = null;
function openAdjustVoucherModalById(id) {
  const sheetList = (STATE.resSheetData && STATE.resSheetData.rows) || [];
  const wsList = (STATE.ws && STATE.ws.vouchers) || [];
  const pipeList = (STATE.sellerBi && STATE.sellerBi.live_confirmation_pipeline) || [];
  const v = [...sheetList, ...wsList, ...pipeList].find((x) => Number(x.id) === Number(id));
  if (!v) return;
  CURRENT_ADJ_VOUCHER = v;
  const hideAdjFin = isResOrOpsDeskOnly();
  const finWrap = document.getElementById('adjFinWrap');
  if (finWrap) finWrap.style.display = hideAdjFin ? 'none' : 'grid';
  document.getElementById('adjVid').value = String(v.id);
  document.getElementById('adjFullCancel').value = '0';
  document.getElementById('adjTitle').textContent = hideAdjFin
    ? `✏️ Adjust Guests / PAX: ${v.voucher_no} — ${v.trip_name}`
    : `✏️ Adjust / Settle ${v.voucher_no} — ${v.trip_name}`;
  const adl = Number(v.adults ?? v.total_pax ?? 1);
  const ch = Number(v.children ?? 0);
  const inf = Number(v.infants ?? 0);
  document.getElementById('adjAdl').value = String(adl);
  document.getElementById('adjCh').value = String(ch);
  document.getElementById('adjInf').value = String(inf);

  const fxEur = 57;
  const curTotEgp = Number(v.actual_total_egp || v.gross_amount_egp || (Number(v.paid_egp_equiv || 0) + Number(v.rest_egp_equiv || 0)));
  const effUnits = Math.max(0.5, adl + ch * 0.5);
  const estAdultEur = hideAdjFin ? 0 : Math.max(5, Math.round(((curTotEgp / fxEur) / effUnits) * 2) / 2);
  document.getElementById('adjAdultEur').value = String(estAdultEur);
  document.getElementById('adjChildEur').value = String(hideAdjFin ? 0 : Math.round(estAdultEur * 0.5 * 2) / 2);
  document.getElementById('adjPaidEgp').value = String(hideAdjFin ? 0 : Math.round(Number(v.paid_egp_equiv || 0)));
  document.getElementById('adjCollectRestChk').checked = !hideAdjFin;
  document.getElementById('adjBoardedChk').checked = true;
  document.getElementById('adjReason').value = '';
  recalcAdjustPreview();
  document.getElementById('adjustVoucherModal').style.display = 'flex';
}

function applyAdjPreset(preset) {
  if (preset === 'INFANT_TO_CHILD') {
    const curInf = Math.max(0, Number(document.getElementById('adjInf').value || 0));
    const curCh = Math.max(0, Number(document.getElementById('adjCh').value || 0));
    document.getElementById('adjInf').value = String(Math.max(0, curInf - 1));
    document.getElementById('adjCh').value = String(curCh + 1);
    document.getElementById('adjFullCancel').value = '0';
    document.getElementById('adjReason').value = 'Jetty age check: infant found ≥3 years -> upgraded to child fare';
  } else if (preset === 'MINUS_1_ADULT') {
    const curAdl = Math.max(0, Number(document.getElementById('adjAdl').value || 1));
    document.getElementById('adjAdl').value = String(Math.max(0, curAdl - 1));
    document.getElementById('adjFullCancel').value = '0';
    document.getElementById('adjReason').value = '1 guest cancelled trip / did not come — adjusted to actual guests';
  } else if (preset === 'FULL_CANCEL') {
    document.getElementById('adjAdl').value = '0';
    document.getElementById('adjCh').value = '0';
    document.getElementById('adjInf').value = '0';
    document.getElementById('adjFullCancel').value = '1';
    document.getElementById('adjCollectRestChk').checked = false;
    document.getElementById('adjBoardedChk').checked = false;
    document.getElementById('adjReason').value = 'Full group cancellation (<N>)';
  }
  recalcAdjustPreview();
}

function recalcAdjustPreview() {
  const hideAdjFin = isResOrOpsDeskOnly();
  const adl = Math.max(0, Number(document.getElementById('adjAdl').value || 0));
  const ch = Math.max(0, Number(document.getElementById('adjCh').value || 0));
  const inf = Math.max(0, Number(document.getElementById('adjInf').value || 0));
  const adlEur = Math.max(0, Number(document.getElementById('adjAdultEur').value || 0));
  const chEur = Math.max(0, Number(document.getElementById('adjChildEur').value || 0));
  const paidEgp = Math.max(0, Number(document.getElementById('adjPaidEgp').value || 0));
  const fullCancel = document.getElementById('adjFullCancel').value === '1' || (adl + ch) === 0;
  const newEur = fullCancel ? 0 : (adl * adlEur + ch * chEur);
  const newTotalEgp = Math.round(newEur * 57);
  const remNeedEgp = Math.max(0, newTotalEgp - paidEgp);
  const collectAll = !hideAdjFin && document.getElementById('adjCollectRestChk').checked;
  document.getElementById('adjCollectNowEgp').value = collectAll ? String(remNeedEgp) : '0';
  if (hideAdjFin) {
    document.getElementById('adjPreviewBox').innerHTML = fullCancel
      ? `<span class="neg"><b>❌ Full Cancellation (&lt;N&gt;)</b></span>`
      : `👥 <b>Actual Guests:</b> ${adl} Adults + ${ch} Children + ${inf} Infants (&lt;3 Free)`;
    return;
  }
  document.getElementById('adjPreviewBox').innerHTML = fullCancel
    ? `<span class="neg"><b>❌ Full Cancellation (&lt;N&gt;):</b> New Total = 0 EGP • Seller Commission = 0 EGP (Reversed).</span>`
    : `👥 <b>Actual Guests:</b> ${adl} Adults + ${ch} Children + ${inf} Infants (&lt;3 Free) = <b>€${fmt(newEur, 1)} EUR (${fmt(newTotalEgp)} EGP)</b><br>`
      + `💵 Deposit Already Paid: <b>${fmt(paidEgp)} EGP</b> • Remaining / Extra Charge Due: <b class="${remNeedEgp > 0 ? 'pos' : ''}">${fmt(remNeedEgp)} EGP</b>`;
}

async function submitAdjustVoucherForm(e) {
  e.preventDefault();
  const fullCancel = document.getElementById('adjFullCancel').value === '1';
  const res = await apiPost({
    action: 'modify_voucher_settlement',
    id: Number(document.getElementById('adjVid').value),
    new_adults: Number(document.getElementById('adjAdl').value || 0),
    new_children: Number(document.getElementById('adjCh').value || 0),
    new_infants: Number(document.getElementById('adjInf').value || 0),
    adult_price_eur: Number(document.getElementById('adjAdultEur').value || 0),
    child_price_eur: Number(document.getElementById('adjChildEur').value || 0),
    extra_collected_egp: Number(document.getElementById('adjCollectNowEgp').value || 0),
    collect_all_remaining_rest: document.getElementById('adjCollectRestChk').checked ? 1 : 0,
    mark_boarded: document.getElementById('adjBoardedChk').checked ? 1 : 0,
    cancel_trip: fullCancel ? 1 : 0,
    reason: document.getElementById('adjReason').value.trim()
  });
  if (!res || !res.ok) {
    alert((res && res.error) || 'Failed to update settlement');
    return;
  }
  document.getElementById('adjustVoucherModal').style.display = 'none';
  showToast(`✅ Updated ${res.voucher_no} (${res.change_type})! Logged to Audit & Accounting.`);
  await loadUserData();
}

async function decideAllowance(advanceId, decision) {
  const res = await apiPost({ action: 'decide_commission_advance', advance_id: advanceId, decision });
  if (res && res.ok) {
    showToast(`Allowance #${advanceId} marked ${decision}!`);
    await loadUserData();
  } else {
    alert((res && res.error) || 'Failed to process allowance');
  }
}

async function assignBoat(id) {
  const vessel = prompt('Enter Boat / Executor (OCEANO, OMAR_4, NIZAR, SOHS, YOUANA, FANAR, BAKAR):', 'OCEANO');
  if (!vessel) return;
  const res = await apiPost({ action: 'assign_dispatch', id, vessel_code: vessel.toUpperCase(), pickup_time: '07:45' });
  if (res.ok) { showToast('Assigned to ' + vessel.toUpperCase()); await loadUserData(); }
}

async function boardGuest(id) {
  const res = await apiPost({ action: 'collect_rest_board', id });
  if (res.ok) { showToast('Guest boarded! Collected REST: ' + fmt(res.collected_egp) + ' EGP'); await loadUserData(); }
}

function renderNewVoucherForm(ar) {
  const ws = STATE.ws || {};
  const canSeeCost = canViewTripCosts();
  const deskOnly = isResOrOpsDeskOnly();
  const unifiedTrips = (ws.unified_trips_catalog && ws.unified_trips_catalog.length) ? ws.unified_trips_catalog : (ws.catalog || []);
  const catFilter = STATE.nvCategoryFilter || 'ALL';
  const classifyNvCat = (c) => {
    const blob = (String(c.code || '') + ' ' + String(c.name_en || '') + ' ' + String(c.category_group || '')).toUpperCase();
    if (/SAFARI|QUAD|BUGGY|MOTO|CAMEL|BEDOUIN|HORSE|STAR/.test(blob)) return 'SAFARI_DESERT';
    if (/WHITE|RAS.?MO.*BOAT|ISLAND/.test(blob) && !/TIRAN|BUS/.test(blob)) return 'WHITE_ISLAND_RAS_MO';
    if (/TIRAN/.test(blob)) return 'TIRAN_BOAT';
    if (/SPEED|ZODIAC|PARASAIL|SUBMARIN|SEASCOPE|GLASS|DOLPHIN|DINNER/.test(blob)) return 'WATERSPORTS_SPEED';
    if (/DAHAB|CANYON|CAIRO|LUXOR|PETRA|CATHERIN|BUS/.test(blob)) return 'CAIRO_DAHAB_LAND';
    if (/DIV|INTRO|DSD|OWD|AOWD|PADI|COURSE|THISTLEGORM/.test(blob) || String(c.category_group || '').toUpperCase().includes('COURSE')) return 'DIVING_COURSES';
    return 'WHITE_ISLAND_RAS_MO';
  };
  const filteredTrips = unifiedTrips.filter((c) => catFilter === 'ALL' || classifyNvCat(c) === catFilter);
  const seaTrips = filteredTrips.filter((c) => !c.is_external_trip);
  const extTrips = filteredTrips.filter((c) => !!c.is_external_trip);
  const topSelling = (ws.top_selling_trips && ws.top_selling_trips.length) ? ws.top_selling_trips : [];
  const sellersDir = (ws.sellers_directory && ws.sellers_directory.length) ? ws.sellers_directory : [];
  const hotels = ws.hotels || [];
  const nats = (ws.ranked_nationalities && ws.ranked_nationalities.length)
    ? ws.ranked_nationalities
    : [
        { rank: 1, code: 'RUSSIA', short: 'RUS', label_en: 'Russia', label_ar: 'روسيا', total_pax: 1180 },
        { rank: 2, code: 'ITALY', short: 'ITALY', label_en: 'Italy', label_ar: 'إيطاليا', total_pax: 890 },
        { rank: 3, code: 'UK', short: 'ENG', label_en: 'United Kingdom (UK)', label_ar: 'بريطانيا', total_pax: 610 },
        { rank: 4, code: 'UKRAINE', short: 'UKR', label_en: 'Ukraine', label_ar: 'أوكرانيا', total_pax: 420 },
        { rank: 5, code: 'POLAND', short: 'POL', label_en: 'Poland', label_ar: 'بولندا', total_pax: 290 },
        { rank: 6, code: 'EGYPT', short: 'EGY', label_en: 'Egypt', label_ar: 'مصر', total_pax: 260 }
      ];
  const executors = ws.executors_directory || [];
  const fleetExecs = executors.filter((x) => !x.is_external_supplier);
  const extExecs = executors.filter((x) => !!x.is_external_supplier);
  const collectors = (ws.collector_places && ws.collector_places.length)
    ? ws.collector_places
    : [
        { code: 'HELD_BY_SELLER', icon: '👤', label_en: 'Held by Seller / Sales Rep', label_ar: 'مع البائع / مندوب الحجز' },
        { code: 'SAFE_JETTY', icon: '⚓', label_en: 'Jetty / Marina Cashier', label_ar: 'السقالة / المارينا' },
        { code: 'SAFE_CYRENE', icon: '🏦', label_en: 'Cyrene Main Branch', label_ar: 'فرع سيرين' },
        { code: 'EXTERNAL_SUPPLIER', icon: '✂️', label_en: 'External Trip Supplier / Driver Collects Rest', label_ar: 'المورد الخارجي / المنفذ يحصل الباقي' },
        { code: 'BUS_DRIVER_TRANSFER', icon: '🚐', label_en: 'Transfer Bus Driver / Escort Guide', label_ar: 'سائق الباص / مشرف الترانسفير' },
        { code: 'BOAT_CAPTAIN_GUIDE', icon: '🛥️', label_en: 'Boat Captain / Snorkel & Dive Guide', label_ar: 'كابتن المركب / مرشد الرحلة' },
        { code: 'VISA_POS', icon: '💳', label_en: 'Bank Card Machine (VISA / POS)', label_ar: 'ماكينة فيزا البنك (VISA / POS)' },
        { code: 'INSTAPAY', icon: '📱', label_en: 'InstaPay / Bank Transfer', label_ar: 'إنستا باي / تحويل بنكي' },
        { code: 'B2B_AGENCY_INVOICE', icon: '🏢', label_en: 'Tour Operator / B2B Agency', label_ar: 'شركة سياحة / وكالة B2B' },
        { code: 'ONLINE_GATEWAY', icon: '🌐', label_en: 'Online Gateway / Website', label_ar: 'بوابة الدفع أونلاين' }
      ];
  const subitems = ws.excursion_subitems || [];
  const suppliers = ws.suppliers_list || [];
  const b2bClients = (ws.b2b_clients_directory && ws.b2b_clients_directory.length)
    ? ws.b2b_clients_directory
    : [
        { client_code: 'AR_DARWISH', name_en: 'Darwish Diving & Yacht Clients (B2B)', name_ar: 'درويش — عملاء ورحلات درويش (عميل تجاري B2B)' },
        { client_code: 'AR_SHARM_GATE', name_en: 'Sharm Gate (Ayman) — B2B Clients', name_ar: 'شرم جيت (أيمن) — عميل تجاري B2B' },
        { client_code: 'AR_RED_SEA_MARINE', name_en: 'Red Sea Marine — B2B Clients', name_ar: 'رد سي مارين — عميل تجاري B2B' },
        { client_code: 'AR_I_DIVE', name_en: 'I-Dive / Blue Dream — B2B Clients', name_ar: 'آي دايف (I-Dive) — عميل تجاري B2B' },
        { client_code: 'AR_ODEON', name_en: 'Odeon Tours (OS-ODEON B2B)', name_ar: 'أوديون تورز للسياحة (OS-ODEON B2B)' }
      ];

  const counterSubs = subitems.filter((s) => s.control === 'counter');
  const checkSubs = subitems.filter((s) => s.control !== 'counter');
  const defaultDateVal = STATE.nvStickyDate || STATE.resDate || '<?= gmdate('Y-m-d') ?>';
  const stickySellerVal = STATE.nvStickySeller || (sellersDir[0] ? sellersDir[0].username : 'CENTER');

  const nvCatTabs = [
    ['ALL', '🧭', ar ? 'كل الأنشطة' : 'All Trips'],
    ['WHITE_ISLAND_RAS_MO', '🏝️', ar ? 'وايت آيلاند ورأس محمد' : 'White Island / Ras Mo'],
    ['TIRAN_BOAT', '⛵', ar ? 'جزيرة تيران' : 'Tiran Island'],
    ['SAFARI_DESERT', '🏜️', ar ? 'سفاري وموتوسيكل' : 'Desert Safari'],
    ['DIVING_COURSES', '🤿', ar ? 'غطس ودورات PADI' : 'Diving & PADI'],
    ['WATERSPORTS_SPEED', '🚤', ar ? 'لنشات وألعاب وغواصة' : 'Watersports / Sub'],
    ['CAIRO_DAHAB_LAND', '🚌', ar ? 'دهب والقاهرة وباص' : 'Dahab / Cairo / Land']
  ];

  return `
    <div class="card" style="max-width:960px;">
      <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;flex-wrap:wrap;margin-bottom:10px;">
        <div>
          <h3 style="font-size:16.5px;margin-bottom:4px;color:#6ee7b7;">
            ➕ ${deskOnly
              ? (ar ? 'إدخال حجز / فوتشر سريع (بنفس خطوات شيت الإكسيل — الحجوزات والتنفيذ)' : 'Fast Offline Voucher & Reservation Entry (Sheet Workflow)')
              : (ar ? 'إصدار فوتشر حجز متصل بشيت الحجوزات وعملاء الشركات (B2B) والموردين والمرتبات' : 'Issue Connected Reservation Voucher (Sheet + B2B Invoices + Supplier Invoices + Commissions)')}
          </h3>
          <p style="font-size:12px;color:var(--muted);margin:0;">
            ${deskOnly
              ? (ar ? 'اختر التصنيف أو أكثر الرحلات مبيعاً بضغطة واحدة، وسجّل الفوتشر، الأفراد، توزيع الغوص، البائع، والباقي (Rest) بأقصى سرعة.' : '1-tap Category filter & Most-Selling Trips quick-pick for ultra-fast daily voucher input (no finance/cost clutter).')
              : (ar ? 'يربط الحجز تلقائياً بشيت الحجوزات وفاتورة تحصيل العميل التجاري B2B أو فاتورة المورد الخارجي وكشف المنفذ.' : 'Automatically syncs RESERVATION Sheet, B2B Receivable Invoice, External Supplier Invoice, and Executor Ledger.')}
          </p>
        </div>
        <div style="display:flex;gap:6px;flex-wrap:wrap;">
          <button type="button" class="btn" style="padding:5px 9px;font-size:11px;" onclick="STATE.activeTab='vouchers_ops';renderApp();">📋 ${ar ? 'شيت الحجوزات' : 'Back to Sheet'}</button>
          <button type="button" class="btn" style="padding:5px 9px;font-size:11px;" onclick="openNationalityReportModal()">🌍 ${ar ? 'تقرير الجنسيات' : 'Nat Report'}</button>
          <button type="button" class="btn" style="padding:5px 9px;font-size:11px;" onclick="openExecutorLedgerFromForm()">🛥️ ${ar ? 'كشف المنفذ' : 'Executor Sheet'}</button>
          ${!deskOnly && (canSeeCost || hasPerm('safe.view_balances')) ? `<button type="button" class="btn" style="padding:5px 9px;font-size:11px;color:#34d399;border-color:rgba(16,185,129,0.55);font-weight:900;" onclick="openB2bClientInvoiceFromForm()">🏢 ${ar ? 'فواتير عملاء B2B' : 'B2B Invoices'}</button>` : ''}
          ${canSeeCost ? `<button type="button" class="btn" style="padding:5px 9px;font-size:11px;color:#fde68a;" onclick="openSupplierInvoiceModal('AP_BAKAR')">🧾 ${ar ? 'فواتير الموردين' : 'Supplier Invoices'}</button>` : ''}
        </div>
      </div>

      <!-- Fast Entry Category Filter Pills & Most-Selling 1-Tap Quick-Pick Bar -->
      <div style="margin-bottom:12px;padding:10px 12px;border-radius:11px;background:rgba(4,16,30,0.72);border:1px solid rgba(56,189,248,0.32);">
        <div style="font-size:11.5px;font-weight:900;color:#7dd3fc;margin-bottom:6px;">⚡ ${ar ? '١- اختر التصنيف أو اضغط مباشرة على أكثر الرحلات مبيعاً للتسجيل الفوري:' : 'Step 1 — Filter Category or 1-Tap Most-Selling Trips:'}</div>
        <div style="display:flex;gap:5px;flex-wrap:wrap;margin-bottom:8px;">
          ${nvCatTabs.map(([ck, ico, lbl]) => `
            <button type="button" class="btn ${catFilter === ck ? 'btn-primary' : ''}" style="padding:5px 10px;font-size:11.5px;font-weight:800;" onclick="setNvCategoryFilter('${ck}')">
              ${ico} ${esc(lbl)}
            </button>
          `).join('')}
        </div>
        ${topSelling.length ? `
          <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:6px;">
            ${topSelling.map((ts) => `
              <button type="button" class="btn" style="padding:6px 9px;font-size:11px;justify-content:flex-start;text-align:start;background:rgba(16,185,129,0.10);border-color:rgba(16,185,129,0.35);color:#ecfdf5;font-weight:800;"
                onclick="quickPickTopTrip('${esc(ts.code)}','${esc(ts.cat)}',${Number(ts.snk || 0)},${Number(ts.int1 || 0)},${Number(ts.int2 || 0)},${Number(ts.div || 0)})">
                <span>${esc(ts.icon || '🌟')}</span>
                <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">${esc(ar ? (ts.label_ar || ts.label_en) : ts.label_en)}</span>
              </button>
            `).join('')}
          </div>
        ` : ''}
      </div>

      <form onsubmit="submitNewVoucher(event)" class="grid grid-2">
        <!-- Step 2: Paper Voucher #, Trip Date (Sticky), Guest Name, Seller (Sticky) -->
        <div>
          <label>🎫 ${ar ? 'رقم الفوتشر الورقي / الدفتر (اختياري) • Paper Vou #' : 'Paper / Offline Voucher # (Optional)'}</label>
          <input type="text" id="nvOfflineVouNo" placeholder="${ar ? 'مثال: 1141 أو اتركه فارغاً للترقيم التلقائي' : 'e.g. 1141 (leave blank to auto-number)'}">
        </div>
        <div>
          <label>📅 ${ar ? 'تاريخ الرحلة • Trip Date' : 'Trip Date'}</label>
          <input type="date" id="nvDate" required value="${esc(defaultDateVal)}" onchange="STATE.nvStickyDate=this.value;">
        </div>

        <div>
          <label>👤 ${ar ? 'اسم الضيف • Guest Name' : 'Guest Name'}</label>
          <input type="text" id="nvGuest" required placeholder="Marco Rossi">
        </div>
        ${!isSalesRepUser() ? `
          <div>
            <label>🏷️ ${ar ? 'البائع / المندوب • Seller (Sales)' : 'Seller / Sales Attribution'}</label>
            <select id="nvSellerUser" onchange="STATE.nvStickySeller=this.value;">
              <option value="CENTER" ${stickySellerVal === 'CENTER' ? 'selected' : ''}>🏢 CENTER (مبيعات السنتر / حجز مباشر)</option>
              ${sellersDir.map((sl) => `<option value="${esc(sl.username)}" ${stickySellerVal === sl.username ? 'selected' : ''}>🏷️ ${esc(sl.rep_scope || sl.username)} — ${esc(ar ? (sl.display_name_ar || sl.display_name_en) : sl.display_name_en)} (${esc(sl.branch_scope || 'MAIN')})</option>`).join('')}
            </select>
          </div>
        ` : '<div></div>'}

        <!-- Smart Sharm Resort / Hotel with Typo Auto-Correction + Add Other Hotel -->
        <div>
          <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;">
            <label style="margin-bottom:4px;">🏨 ${ar ? 'الفندق (تصحيح تلقائي للاسم + موعد الباص)' : 'Sharm Resort / Hotel (Auto Pickup & Typo Fix)'}</label>
            <button type="button" class="btn" style="padding:2px 7px;font-size:10.5px;color:#34d399;" onclick="toggleNvInlineBox('nvAddHotelBox')">➕ ${ar ? 'إضافة فندق' : 'Add Hotel'}</button>
          </div>
          <select id="nvHotel" onchange="onNvHotelSelectChange(this)">
            ${hotels.map((h) => `<option value="${esc(h.name_en)}" data-pick="${esc(h.pickup_window || '08:00')}">${esc(h.name_en)} (${esc(h.pickup_window || '08:00')})</option>`).join('')}
            <option value="__ADD_HOTEL__">➕ ${ar ? 'إضافة فندق جديد...' : 'Add Other Hotel...'}</option>
          </select>
          <div style="display:flex;gap:5px;margin-top:5px;">
            <input type="text" id="nvHotelTyped" style="font-size:11.5px;padding:6px 9px;" placeholder="✍️ ${ar ? 'أو اكتب اسم الفندق (يصحح الأخطاء تلقائياً)' : 'Or type hotel name (auto-corrects typos)'}" onchange="autoCorrectTypedHotel(this.value)">
            <button type="button" class="btn" style="padding:5px 9px;font-size:11px;white-space:nowrap;" onclick="autoCorrectTypedHotel(document.getElementById('nvHotelTyped').value)">✨ ${ar ? 'تصحيح' : 'Fix'}</button>
          </div>
          <div id="nvHotelFixHint" style="display:none;margin-top:4px;font-size:11px;font-weight:800;color:#34d399;"></div>
          <div id="nvAddHotelBox" style="display:none;margin-top:6px;padding:8px;border-radius:9px;background:rgba(16,185,129,0.09);border:1px solid rgba(16,185,129,0.35);">
            <div style="font-size:11px;font-weight:800;color:#6ee7b7;margin-bottom:5px;">🏨 ${ar ? 'إضافة فندق جديد لدليل شرم الشيخ' : 'Add New Sharm Hotel'}</div>
            <input type="text" id="qaHotelName" placeholder="${ar ? 'اسم الفندق بالإنجليزية' : 'Canonical Hotel Name'}" style="margin-bottom:5px;">
            <div style="display:grid;grid-template-columns:1.2fr 1fr auto;gap:5px;">
              <select id="qaHotelZone">
                <option value="sharks_bay">Sharks Bay (07:50–08:05)</option>
                <option value="nabq">Nabq Bay (07:35–07:50)</option>
                <option value="naama_bay">Naama Bay (08:00–08:15)</option>
                <option value="hadaba">Hadaba / Old Market (08:05–08:20)</option>
              </select>
              <input type="text" id="qaHotelPick" placeholder="07:50–08:05">
              <button type="button" class="btn btn-emerald" style="padding:5px 10px;font-size:11px;" onclick="quickAddHotelInline()">💾 ${ar ? 'حفظ' : 'Save'}</button>
            </div>
          </div>
        </div>

        <div>
          <label>${ar ? 'الغرفة وموعد الباص • Room & Pick Up' : 'Room # & Pick Up'}</label>
          <div style="display:flex;gap:6px;">
            <input type="text" id="nvRoom" placeholder="314">
            <input type="text" id="nvPick" value="${esc((hotels[0] && hotels[0].pickup_window) || '07:55–08:10')}">
          </div>
        </div>

        <!-- Official Catalog Trip / Course + External Supplier Excursions + Add Other Trip -->
        <div>
          <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;">
            <label style="margin-bottom:4px;">🧭 ${ar ? 'الرحلة / النشاط • Trip / Activity' : 'Selected Trip / Course'}</label>
            <button type="button" class="btn" style="padding:2px 7px;font-size:10.5px;color:#fde68a;" onclick="toggleNvInlineBox('nvAddTripBox')">➕ ${ar ? 'إضافة رحلة' : 'Add Trip'}</button>
          </div>
          <select id="nvProd" onchange="onNvTripChange()">
            <optgroup label="🤿 ${ar ? 'رحلات البحر والغوص ودورات PADI (Sea College)' : 'Sea College Diving, Courses & Marine Trips'}">
              ${seaTrips.map((c) => `<option value="${esc(c.code)}" data-eur="${Number(c.price_eur || 0)}" data-ch-eur="${Number(c.child_eur || (Number(c.price_eur || 0) * 0.5))}" data-ext="0" data-safari="${c.is_safari_family ? '1' : '0'}" data-sup="${esc(c.supplier_code || 'SEA_COLLEGE')}" data-exec="${esc(c.default_executor || '')}">${esc(ar ? (c.name_ar || c.name_en) : c.name_en)}${deskOnly ? '' : ` — €${c.price_eur}`}</option>`).join('')}
            </optgroup>
            ${extTrips.length ? `
              <optgroup label="🏜️✈️ ${ar ? 'رحلات السفاري والخارجية (القاهرة / دهب / دولفين / غواصة)' : 'Safari & Land / Sea Excursions'}">
                ${extTrips.map((c) => `<option value="${esc(c.code)}" data-eur="${Number(c.price_eur || 0)}" data-ch-eur="${Number(c.child_eur || (Number(c.price_eur || 0) * 0.5))}" data-ext="1" data-safari="${c.is_safari_family ? '1' : '0'}" data-sup="${esc(c.supplier_code || '')}" data-exec="${esc(c.default_executor || c.supplier_name || '')}">${esc(ar ? (c.name_ar || c.name_en) : c.name_en)}${deskOnly ? '' : ` — €${c.price_eur}`}${c.supplier_name ? ` [${esc(c.supplier_name)}]` : ''}</option>`).join('')}
              </optgroup>
            ` : ''}
            <option value="__ADD_TRIP__">➕ ${ar ? 'إضافة رحلة جديدة للقائمة...' : 'Add Other Trip...'}</option>
          </select>
          <div id="nvTripVendorHint" style="display:none;margin-top:4px;font-size:11px;font-weight:800;color:#fde68a;"></div>

          <div id="nvAddTripBox" style="display:none;margin-top:6px;padding:9px;border-radius:9px;background:rgba(245,158,11,0.09);border:1px solid rgba(245,158,11,0.38);">
            <div style="font-size:11.5px;font-weight:900;color:#fde68a;margin-bottom:6px;">➕ ${ar ? 'إضافة رحلة جديدة للكتالوج' : 'Add New Trip to Catalog'}</div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:5px;margin-bottom:5px;">
              <input type="text" id="qaTripNameEn" placeholder="${ar ? 'اسم الرحلة EN' : 'Trip Name EN'}">
              <input type="text" id="qaTripNameAr" placeholder="${ar ? 'اسم الرحلة بالعربي' : 'Trip Name AR (optional)'}">
            </div>
            <div style="display:grid;grid-template-columns:${canSeeCost ? '1fr 1fr 1fr' : '1fr 1fr'};gap:5px;margin-bottom:5px;">
              <input type="number" step="0.5" min="0" id="qaTripSellEur" placeholder="${ar ? 'سعر البالغ €' : 'Adult Sell €'}">
              <input type="number" step="0.5" min="0" id="qaTripChildEur" placeholder="${ar ? 'سعر الطفل €' : 'Child Sell €'}">
              ${canSeeCost ? `<input type="number" step="1" min="0" id="qaTripCostEgp" placeholder="${ar ? 'تكلفة المورد EGP' : 'Vendor Cost EGP'}">` : ''}
            </div>
            <div style="display:grid;grid-template-columns:1.5fr auto;gap:5px;align-items:center;">
              <select id="qaTripSup" onchange="const ns=document.getElementById('qaNewSupSubBox');if(ns)ns.style.display=(this.value==='NEW_SUPPLIER'?'grid':'none');">
                ${suppliers.map((s) => `<option value="${esc(s.supplier_code)}">🏭 ${esc(ar ? (s.name_ar || s.name_en) : s.name_en)}</option>`).join('')}
                ${canSeeCost ? `<option value="NEW_SUPPLIER">➕ ${ar ? 'إنشاء مورد خارجي جديد...' : 'Create New External Supplier...'}</option>` : ''}
              </select>
              <button type="button" class="btn btn-amber" style="padding:6px 11px;font-size:11px;font-weight:900;" onclick="quickAddTripWithSupplierInline()">💾 ${ar ? 'حفظ الرحلة' : 'Save Trip'}</button>
            </div>
            ${canSeeCost ? `
              <div id="qaNewSupSubBox" style="display:none;grid-template-columns:1.2fr 1fr;gap:5px;margin-top:5px;">
                <input type="text" id="qaNewSupName" placeholder="${ar ? 'اسم المورد الخارجي الجديد' : 'New External Supplier Name'}">
                <input type="text" id="qaNewSupPhone" placeholder="${ar ? 'تليفون / واتساب المورد' : 'Supplier Phone'}">
              </div>
            ` : ''}
          </div>
        </div>

        <!-- Ranked Nationality (Nat) Dropdown -->
        <div>
          <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;">
            <label style="margin-bottom:4px;">🌍 ${ar ? 'الجنسية (مرتبة من الأكثر للأقل) • Nat' : 'Nationality (Ranked Highest → Lowest)'}</label>
            <button type="button" class="btn" style="padding:2px 7px;font-size:10.5px;color:#7dd3fc;" onclick="openNationalityReportModal()">📊 ${ar ? 'تقرير' : 'Report'}</button>
          </div>
          <select id="nvNat" onchange="document.getElementById('nvNatOther').style.display=(this.value==='__OTHER__'?'block':'none');">
            ${nats.map((n) => `<option value="${esc(n.code)}">#${Number(n.rank || 1)} ${esc(ar ? (n.label_ar || n.label_en) : n.label_en)} (${esc(n.short || n.code)})${Number(n.total_pax || 0) > 0 ? ` — ${fmt(n.total_pax)} PAX` : ''}</option>`).join('')}
            <option value="__OTHER__">➕ ${ar ? 'جنسية أخرى (كتابة يدوية)...' : 'Other Nationality (Write-in)...'}</option>
          </select>
          <input type="text" id="nvNatOther" style="display:none;margin-top:5px;" placeholder="${ar ? 'اكتب الجنسية (مثال: BRAZIL / JAPAN)' : 'Type Nationality (e.g. BRAZIL / JAPAN)'}">
        </div>

        <div>
          <label>${ar ? 'عدد الأفراد • PAX (Adl / CH / Inf)' : 'PAX (Adl / CH / Inf)'}</label>
          <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:6px;">
            <input type="number" id="nvAdl" value="2" min="1" placeholder="Adl" title="Adults" oninput="recalcNvExcursionSubitems()">
            <input type="number" id="nvCh" value="0" min="0" placeholder="CH" title="Children" oninput="recalcNvExcursionSubitems()">
            <input type="number" id="nvInf" value="0" min="0" placeholder="Inf" title="Infants" oninput="recalcNvExcursionSubitems()">
          </div>
        </div>

        <!-- Boat / Executor (EXCUTER) -->
        <div>
          <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;">
            <label style="margin-bottom:4px;">🛥️ ${ar ? 'المركب / المنفذ • EXCUTER' : 'Boat / Executor (EXCUTER)'}</label>
            <div style="display:flex;gap:4px;">
              <button type="button" class="btn" style="padding:2px 7px;font-size:10.5px;color:#34d399;" onclick="toggleNvInlineBox('nvAddExecBox')">➕ ${ar ? 'إضافة منفذ' : 'Add Other'}</button>
              <button type="button" class="btn" style="padding:2px 7px;font-size:10.5px;color:#7dd3fc;" onclick="openExecutorLedgerFromForm()">📒 ${ar ? 'الشيت' : 'Sheet'}</button>
            </div>
          </div>
          <select id="nvExecutor" onchange="if(this.value==='__ADD_EXEC__'){document.getElementById('nvAddExecBox').style.display='block';}">
            <option value="">🔄 ${ar ? 'يوزع لاحقاً بالتشغيل أو تلقائياً' : 'Assign Later by Operations / Auto'}</option>
            ${fleetExecs.length ? `
              <optgroup label="⛵ ${ar ? 'مراكب ويخوت ولنشات سي كوليدج والشركاء' : 'Yachts, Speedboats & Diving Centers'}">
                ${fleetExecs.map((ex) => `<option value="${esc(ex.display_name)}" data-sup="${esc(ex.linked_supplier_code || '')}" data-ext="0">${esc(ex.display_name)}${Number(ex.total_pax || 0) > 0 ? ` (${fmt(ex.total_pax)} PAX)` : ''}</option>`).join('')}
              </optgroup>
            ` : ''}
            ${extExecs.length ? `
              <optgroup label="🏭 ${ar ? 'جهات تنفيذ السفاري والرحلات الخارجية' : 'External Excursion Executors'}">
                ${extExecs.map((ex) => `<option value="${esc(ex.display_name)}" data-sup="${esc(ex.linked_supplier_code || '')}" data-ext="1">🏭 ${esc(ex.display_name)}</option>`).join('')}
              </optgroup>
            ` : ''}
            <option value="__ADD_EXEC__">➕ ${ar ? 'إضافة مركب أو جهة تنفيذ جديدة...' : 'Add Other Boat / Executor...'}</option>
          </select>
          <div id="nvAddExecBox" style="display:none;margin-top:6px;padding:8px;border-radius:9px;background:rgba(0,210,255,0.08);border:1px solid rgba(0,210,255,0.35);">
            <div style="font-size:11px;font-weight:800;color:#7dd3fc;margin-bottom:5px;">🛥️ ${ar ? 'إضافة مركب أو جهة تنفيذ جديدة' : 'Add New Boat or External Executor'}</div>
            <div style="display:grid;grid-template-columns:1.2fr 1fr auto;gap:5px;">
              <input type="text" id="qaExecName" placeholder="${ar ? 'الاسم بالشيت (مثال: LIBERTY / LUXOR)' : 'Sheet Name'}">
              <select id="qaExecType">
                <option value="EXTERNAL_BOAT">${ar ? '⛵ مركب خارجي' : '⛵ External Boat'}</option>
                <option value="PARTNER_BOAT">${ar ? '⚓ مركب شريك' : '⚓ Partner Yacht'}</option>
                <option value="SPEEDBOAT">${ar ? '🚤 لانش سريع' : '🚤 Speedboat'}</option>
                <option value="EXTERNAL_LAND_SUPPLIER">${ar ? '🏜️✈️ منفذ رحلات خارجية' : '🏜️✈️ External Supplier'}</option>
              </select>
              <button type="button" class="btn btn-primary" style="padding:5px 10px;font-size:11px;" onclick="quickAddExecutorInline()">💾 ${ar ? 'حفظ' : 'Save'}</button>
            </div>
          </div>
        </div>

        <!-- Sea / Diving Sheet Activity Breakdown -->
        <div style="grid-column:1/-1;padding:9px 11px;border-radius:10px;background:rgba(16,185,129,0.08);border:1px solid rgba(16,185,129,0.28);">
          <label style="color:#6ee7b7;margin-bottom:6px;">🤿 ${ar ? 'توزيع الأنشطة البحرية بالشيت (Snk / 1 Intro / 2 Intro / Diver) — اتركها فارغة للتحديد التلقائي' : 'Marine Sheet Activity Breakdown (Snk / 1 Intro / 2 Intro / Diver)'}</label>
          <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:6px;">
            <input type="number" id="nvSnk" min="0" placeholder="Snk (${ar ? 'سنوركل' : 'Snorkel'})">
            <input type="number" id="nvInt1" min="0" placeholder="1 Intro">
            <input type="number" id="nvInt2" min="0" placeholder="2 Intro">
            <input type="number" id="nvDiv" min="0" placeholder="Diver (${ar ? 'رخصة' : 'Cert'})">
          </div>
        </div>

        <!-- Safari, Quad Bike & External Excursion Sub-Items Breakdown -->
        <div id="nvExcursionSubitemsCard" style="grid-column:1/-1;padding:10px 12px;border-radius:10px;background:rgba(245,158,11,0.08);border:1px solid rgba(245,158,11,0.34);">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:8px;">
            <label style="color:#fde68a;margin:0;font-weight:900;">🏜️🏍️ ${ar ? 'تفاصيل السفاري والرحلات الخارجية (موتوسيكل سنجل/دبل + علامة ☑ جمل • خيل • عشاء بدوي • نجوم)' : 'Safari & Excursion Sub-Items (Single/Double Quad + Camel • Horse • Bedouin Dinner • Stargazing)'}</label>
            <select id="nvAddonMode" style="width:auto;font-size:11px;padding:4px 8px;" onchange="recalcNvExcursionSubitems()">
              <option value="STANDALONE_SAFARI">${ar ? '🏜️ باقة سفاري متكاملة' : '🏜️ Standalone Safari Package'}</option>
              <option value="ADD_TO_BASE_TRIP">${ar ? '➕ إضافات فوق الرحلة المختارة أعلاه' : '➕ Add-Ons on Top of Base Trip'}</option>
            </select>
          </div>

          <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(165px,1fr));gap:7px;margin-bottom:8px;">
            ${counterSubs.map((s) => `
              <div style="padding:6px 8px;border-radius:8px;background:rgba(4,16,30,0.62);border:1px solid rgba(255,255,255,0.1);">
                <div style="font-size:11px;font-weight:800;color:#f8fafc;margin-bottom:4px;">${esc(s.icon)} ${esc(ar ? (s.name_ar || s.name_en) : s.name_en)}${deskOnly ? '' : ` <span style="color:#34d399;">(€${s.unit_sell_eur})</span>`}${canSeeCost && s.unit_cost_egp !== undefined ? ` <span style="font-size:10px;color:#fca5a5;">[${fmt(s.unit_cost_egp)} LE]</span>` : ''}</div>
                <input type="number" min="0" max="40" value="0" class="nv-sub-counter" data-field="${esc(s.field)}" data-sell="${Number(s.unit_sell_eur || 0)}" data-cost="${Number(s.unit_cost_egp || 0)}" data-label="${esc(s.name_en)}" oninput="recalcNvExcursionSubitems()" placeholder="0">
              </div>
            `).join('')}
          </div>

          <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(195px,1fr));gap:6px;">
            ${checkSubs.map((s) => `
              <label style="margin:0;display:flex;align-items:center;justify-content:space-between;gap:6px;padding:6px 9px;border-radius:8px;background:rgba(4,16,30,0.58);border:1px solid rgba(255,255,255,0.1);cursor:pointer;font-size:11.5px;color:#f8fafc;">
                <span style="display:inline-flex;align-items:center;gap:6px;">
                  <input type="checkbox" class="nv-sub-check" style="width:auto;" data-field="${esc(s.field)}" data-basis="${esc(s.pricing_basis)}" data-sell="${Number(s.unit_sell_eur || 0)}" data-cost="${Number(s.unit_cost_egp || 0)}" data-label="${esc(s.name_en)}" onchange="recalcNvExcursionSubitems()">
                  <span>${esc(s.icon)} <b>${esc(ar ? (s.name_ar || s.name_en) : s.name_en)}</b></span>
                </span>
                ${deskOnly ? '' : `<span style="font-size:10.5px;white-space:nowrap;color:#34d399;">+€${s.unit_sell_eur}${canSeeCost && s.unit_cost_egp !== undefined ? ` <span style="color:#fca5a5;">(${fmt(s.unit_cost_egp)} LE)</span>` : ''}</span>`}
              </label>
            `).join('')}
          </div>

          <div style="display:grid;grid-template-columns:${canSeeCost ? '1.6fr 0.6fr 0.8fr 0.9fr' : (deskOnly ? '2fr 0.8fr' : '1.6fr 0.6fr 0.8fr')};gap:6px;margin-top:8px;">
            <input type="text" id="nvCustomSubName" placeholder="➕ ${ar ? 'بند إضافي آخر (اختياري — مثال: فلوكة / تصوير)' : 'Optional Custom Item'}" oninput="recalcNvExcursionSubitems()">
            <input type="number" min="0" id="nvCustomSubQty" placeholder="Qty" oninput="recalcNvExcursionSubitems()">
            ${!deskOnly ? `<input type="number" step="0.5" min="0" id="nvCustomSubSellEur" placeholder="Sell €" oninput="recalcNvExcursionSubitems()">` : ''}
            ${canSeeCost ? `<input type="number" step="1" min="0" id="nvCustomSubCostEgp" placeholder="${ar ? 'تكلفة المورد LE' : 'Vendor Cost LE'}" oninput="recalcNvExcursionSubitems()">` : ''}
          </div>

          <div id="nvExcursionSubPreview" style="display:none;margin-top:8px;padding:7px 10px;border-radius:8px;background:rgba(16,185,129,0.13);border:1px solid rgba(16,185,129,0.4);font-size:11.5px;color:#ecfdf5;"></div>
        </div>

        <!-- Remaining Rest to Collect from Guest Later + Collector Place -->
        <div>
          <label>💵 ${ar ? 'الباقي للتحصيل من الضيف (Rest)' : 'Remaining Rest Due (to Collect from Guest)'}</label>
          <div style="display:flex;gap:6px;">
            <input type="number" step="0.01" min="0" id="nvRest" value="0" placeholder="0 = PAID">
            <select id="nvRestCurr" style="max-width:92px;"><option value="EUR">EUR</option><option value="USD">USD</option><option value="GBP">GBP</option><option value="EGP">EGP</option></select>
          </div>
        </div>
        <div>
          <label>📍 ${ar ? 'جهة تحصيل الباقي (Rest Collector)' : 'Rest Collected By / Where?'}</label>
          <select id="nvRestCollector" onchange="onNvRestCollectorChange()">
            ${collectors.map((c) => `<option value="${esc(c.code)}" ${c.code === 'SAFE_JETTY' ? 'selected' : ''}>${esc(c.icon)} ${esc(ar ? c.label_ar : c.label_en)}</option>`).join('')}
          </select>
          <div id="nvRestCutCallout" style="display:none;margin-top:4px;padding:5px 8px;border-radius:7px;background:rgba(16,185,129,0.14);border:1px solid rgba(16,185,129,0.42);font-size:11px;font-weight:800;color:#6ee7b7;">
            ✂️ ${ar ? 'سيحصل المنفذ / المورد مبلغ الباقي من الضيف' : 'External Supplier collects Rest directly from guest.'}
          </div>
        </div>

        <div style="grid-column:1/-1;">
          <label>📝 ${ar ? 'ملاحظات الشيت والباص • Sheet Notes (NOTS)' : 'Sheet Notes (NOTS)'}</label>
          <input type="text" id="nvNotes" placeholder="${ar ? 'أي ملاحظات للتشغيل أو الباص أو المدفوع...' : 'Notes for operations, pickup, mask size, etc...'}">
        </div>

        ${!deskOnly ? `
          <div>
            <label>${ar ? 'المدفوع مقدم • Deposit Paid (NOTS)' : 'Deposit Paid Now'}</label>
            <div style="display:flex;gap:6px;">
              <input type="number" step="0.01" min="0" id="nvDepAmt" value="0" placeholder="0">
              <select id="nvDepCurr" style="max-width:92px;"><option value="EGP">EGP</option><option value="EUR">EUR</option><option value="USD">USD</option><option value="GBP">GBP</option></select>
            </div>
          </div>
          <div>
            <label>🏦 ${ar ? 'جهة استلام العربون • Deposit Held / Paid Where?' : 'Deposit Held / Paid Where?'}</label>
            <select id="nvDepMethod">
              ${collectors.map((c) => `<option value="${esc(c.code)}">${esc(c.icon)} ${esc(ar ? c.label_ar : c.label_en)}</option>`).join('')}
            </select>
          </div>
          <div style="grid-column:1/-1;">
            <label>🧾 ${ar ? 'رقم إيصال / مرجع العربون (يؤكده المحاسب)' : 'Deposit Receipt / Transfer Ref # (Verified by Accountant)'}</label>
            <input type="text" id="nvDepRef" placeholder="${ar ? 'اختياري — رقم إيصال الخزينة أو مرجع إنستا باي / الفيزا' : 'Optional slip / InstaPay / POS ref #'}">
          </div>

          <div style="grid-column:1/-1;padding:10px 12px;border-radius:10px;background:rgba(16,185,129,0.08);border:1px solid rgba(16,185,129,0.42);">
            <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:7px;">
              <label style="color:#6ee7b7;margin:0;font-weight:900;">🏢 ${ar ? 'عميل تجاري / شركة B2B (درويش • شرم جيت • رد سي مارين)' : 'B2B Business Client / Partner Company (Darwish, Sharm Gate, Red Sea Marine)'}</label>
              <div style="display:flex;gap:5px;">
                <button type="button" class="btn" style="padding:2px 8px;font-size:10.5px;color:#34d399;" onclick="toggleNvInlineBox('nvAddB2bBox')">➕ ${ar ? 'إضافة عميل B2B' : 'Add B2B Client'}</button>
                <button type="button" class="btn" style="padding:2px 8px;font-size:10.5px;color:#7dd3fc;" onclick="openB2bClientInvoiceFromForm()">🧾 ${ar ? 'فتح فاتورة التحصيل' : 'Open B2B Invoice'}</button>
              </div>
            </div>
            <div style="display:grid;grid-template-columns:1.8fr 1fr 0.7fr;gap:6px;align-items:center;">
              <select id="nvB2bClient" onchange="onNvB2bClientChange(this)">
                <option value="">— ${ar ? 'حجز مباشر لضيف / مندوب سي كوليدج' : 'Direct Guest / Sales Rep Booking'} —</option>
                ${b2bClients.map((bc) => `<option value="${esc(bc.client_code)}">🏢 ${esc(ar ? (bc.name_ar || bc.name_en) : bc.name_en)} [${esc(bc.client_code)}]</option>`).join('')}
                <option value="__ADD_B2B__">➕ ${ar ? 'إضافة عميل تجاري B2B جديد...' : 'Add New B2B Client...'}</option>
              </select>
              <input type="number" step="0.5" min="0" id="nvB2bAgreedAmt" placeholder="${ar ? 'سعر التنفيذ المتفق عليه' : 'Agreed B2B Total'}">
              <select id="nvB2bAgreedCurr"><option value="EGP">EGP (ج.م)</option><option value="EUR">EUR (€)</option></select>
            </div>
            <div id="nvB2bHint" style="display:none;margin-top:5px;font-size:11px;font-weight:800;color:#6ee7b7;">
              💰 ${ar ? 'سيُقيد هذا الحجز في فاتورة تحصيل العميل التجاري B2B لصالح سي كوليدج.' : 'Billed on the B2B Client Receivable Invoice owed TO Sea College.'}
            </div>
            <div id="nvAddB2bBox" style="display:none;margin-top:7px;padding:9px;border-radius:9px;background:rgba(4,16,30,0.75);border:1px solid rgba(16,185,129,0.45);">
              <div style="display:grid;grid-template-columns:1fr 1fr 1fr auto;gap:5px;">
                <input type="text" id="qaB2bNameEn" placeholder="Client Name EN">
                <input type="text" id="qaB2bNameAr" placeholder="الاسم بالعربي">
                <input type="text" id="qaB2bPhone" placeholder="Phone / WhatsApp">
                <button type="button" class="btn btn-emerald" style="padding:5px 11px;font-size:11px;font-weight:900;" onclick="quickAddB2bClientInline()">💾 ${ar ? 'حفظ' : 'Save B2B'}</button>
              </div>
            </div>
          </div>

          <div style="grid-column:1/-1;display:grid;grid-template-columns:1fr 1fr;gap:8px;padding:9px 11px;border-radius:10px;background:rgba(245,158,11,0.08);border:1px solid rgba(245,158,11,0.32);">
            <div>
              <label style="color:#fde68a;">🎁 ${ar ? 'نوع الخصم' : 'Discount Type'}</label>
              <select id="nvDiscType">
                <option value="NONE">No Discount</option>
                <option value="PERCENT">Percentage (%)</option>
                <option value="AMOUNT">Fixed Amount (EUR)</option>
              </select>
            </div>
            <div>
              <label style="color:#fde68a;">${ar ? 'قيمة الخصم' : 'Discount Value'}</label>
              <input type="number" step="0.5" min="0" id="nvDiscVal" value="0" placeholder="0">
            </div>
          </div>
        ` : ''}

        <div style="grid-column:1/-1;display:grid;grid-template-columns:1.2fr 1fr;gap:10px;">
          <button type="submit" class="btn btn-emerald" style="justify-content:center;padding:13px;font-size:14.5px;font-weight:900;" onclick="window._nvSaveNext=true;">
            ⚡ ${ar ? 'حفظ وإدخال الفوتشر التالي فوراً' : 'Save & Enter Next Voucher'}
          </button>
          <button type="submit" class="btn btn-primary" style="justify-content:center;padding:13px;font-size:14px;font-weight:900;" onclick="window._nvSaveNext=false;">
            🎫 ${ar ? 'حفظ وعرض شيت الحجوزات' : 'Save & Open Reservation Sheet'}
          </button>
        </div>
      </form>
    </div>
  `;
}

function toggleNvInlineBox(id) {
  const el = document.getElementById(id);
  if (!el) return;
  el.style.display = (el.style.display === 'none' || !el.style.display) ? 'block' : 'none';
}

function onNvHotelSelectChange(sel) {
  if (!sel) return;
  if (sel.value === '__ADD_HOTEL__') {
    const box = document.getElementById('nvAddHotelBox');
    if (box) box.style.display = 'block';
    return;
  }
  const o = sel.selectedOptions[0];
  if (o && o.dataset.pick) {
    const pickEl = document.getElementById('nvPick');
    if (pickEl) pickEl.value = o.dataset.pick;
  }
  const typed = document.getElementById('nvHotelTyped');
  if (typed) typed.value = '';
  const hint = document.getElementById('nvHotelFixHint');
  if (hint) hint.style.display = 'none';
}

async function autoCorrectTypedHotel(rawVal) {
  const txt = String(rawVal || '').trim();
  const hint = document.getElementById('nvHotelFixHint');
  if (!txt) {
    if (hint) hint.style.display = 'none';
    return null;
  }
  const res = await apiGet({ action: 'autocorrect_hotel', hotel_name: txt });
  if (res && res.ok && res.hotel_name) {
    const sel = document.getElementById('nvHotel');
    if (sel) {
      let found = false;
      Array.from(sel.options).forEach((opt) => {
        if (opt.value.toLowerCase() === String(res.hotel_name).toLowerCase()) {
          sel.value = opt.value;
          found = true;
        }
      });
      if (!found && res.matched) {
        const opt = document.createElement('option');
        opt.value = res.hotel_name;
        opt.dataset.pick = res.pickup_window || '08:00';
        opt.textContent = `${res.hotel_name} (${res.pickup_window || '08:00'})`;
        sel.insertBefore(opt, sel.lastElementChild);
        sel.value = res.hotel_name;
      }
    }
    if (res.pickup_window && document.getElementById('nvPick')) {
      document.getElementById('nvPick').value = res.pickup_window;
    }
    const typed = document.getElementById('nvHotelTyped');
    if (typed && res.matched) {
      typed.value = res.hotel_name;
    }
    if (hint) {
      hint.style.display = 'block';
      if (res.matched && res.was_corrected) {
        hint.style.color = '#34d399';
        hint.textContent = `✨ Auto-corrected "${txt}" → "${res.hotel_name}" (Pickup ${res.pickup_window})`;
      } else if (res.matched) {
        hint.style.color = '#7dd3fc';
        hint.textContent = `✅ Matched "${res.hotel_name}" (Pickup ${res.pickup_window})`;
      } else {
        hint.style.color = '#fde68a';
        hint.innerHTML = `⚠️ "${esc(txt)}" not in directory — click <b>➕ Add Other Hotel</b> above to save it permanently.`;
      }
    }
    return res;
  }
  return null;
}

async function quickAddHotelInline() {
  const nameEn = (document.getElementById('qaHotelName') && document.getElementById('qaHotelName').value.trim()) || '';
  const zoneCode = (document.getElementById('qaHotelZone') && document.getElementById('qaHotelZone').value) || 'sharks_bay';
  const pickupWin = (document.getElementById('qaHotelPick') && document.getElementById('qaHotelPick').value.trim()) || '';
  if (!nameEn) {
    alert('Please enter the hotel name.');
    return;
  }
  const res = await apiPost({ action: 'quick_add_hotel', name_en: nameEn, zone_code: zoneCode, pickup_window: pickupWin });
  if (!res || !res.ok) {
    alert((res && res.error) || 'Could not add hotel');
    return;
  }
  if (STATE.ws && res.hotels_directory) {
    STATE.ws.hotels = res.hotels_directory;
  }
  const sel = document.getElementById('nvHotel');
  if (sel && res.hotel) {
    const opt = document.createElement('option');
    opt.value = res.hotel.name_en;
    opt.dataset.pick = res.hotel.pickup_window;
    opt.textContent = `${res.hotel.name_en} (${res.hotel.pickup_window})`;
    sel.insertBefore(opt, sel.lastElementChild);
    sel.value = res.hotel.name_en;
  }
  if (res.hotel && document.getElementById('nvPick')) {
    document.getElementById('nvPick').value = res.hotel.pickup_window;
  }
  if (document.getElementById('nvHotelTyped')) document.getElementById('nvHotelTyped').value = '';
  document.getElementById('nvAddHotelBox').style.display = 'none';
  showToast(`🏨 Added "${res.hotel.name_en}" (${res.hotel.pickup_window})!`);
}

async function quickAddExecutorInline() {
  const disp = (document.getElementById('qaExecName') && document.getElementById('qaExecName').value.trim()) || '';
  const exType = (document.getElementById('qaExecType') && document.getElementById('qaExecType').value) || 'EXTERNAL_BOAT';
  if (!disp) {
    alert('Please enter Boat / Executor name.');
    return;
  }
  const res = await apiPost({ action: 'quick_add_executor', display_name: disp, executor_type: exType });
  if (!res || !res.ok) {
    alert((res && res.error) || 'Could not add executor');
    return;
  }
  if (STATE.ws) {
    if (res.executors_directory) STATE.ws.executors_directory = res.executors_directory;
    if (res.suppliers_list) STATE.ws.suppliers_list = res.suppliers_list;
  }
  const sel = document.getElementById('nvExecutor');
  if (sel && res.executor) {
    const opt = document.createElement('option');
    opt.value = res.executor.display_name;
    opt.dataset.sup = res.executor.linked_supplier_code || '';
    opt.textContent = res.executor.display_name;
    sel.insertBefore(opt, sel.lastElementChild);
    sel.value = res.executor.display_name;
  }
  document.getElementById('nvAddExecBox').style.display = 'none';
  showToast(`🛥️ Added Executor "${res.executor.display_name}" & initialized its Ledger Sheet!`);
}

async function quickAddTripWithSupplierInline() {
  const nameEn = (document.getElementById('qaTripNameEn') && document.getElementById('qaTripNameEn').value.trim()) || '';
  const nameAr = (document.getElementById('qaTripNameAr') && document.getElementById('qaTripNameAr').value.trim()) || '';
  const adlEur = Number((document.getElementById('qaTripSellEur') && document.getElementById('qaTripSellEur').value) || 0);
  const chdInput = document.getElementById('qaTripChildEur') ? document.getElementById('qaTripChildEur').value : '';
  const costEgp = Number((document.getElementById('qaTripCostEgp') && document.getElementById('qaTripCostEgp').value) || 0);
  const supCode = (document.getElementById('qaTripSup') && document.getElementById('qaTripSup').value) || 'SEA_COLLEGE';
  const newSupName = (document.getElementById('qaNewSupName') && document.getElementById('qaNewSupName').value.trim()) || '';
  const newSupPhone = (document.getElementById('qaNewSupPhone') && document.getElementById('qaNewSupPhone').value.trim()) || '';
  if (!nameEn) {
    alert('Please enter Trip Name.');
    return;
  }
  if (supCode === 'NEW_SUPPLIER' && !newSupName) {
    alert('Please enter the New External Supplier Name.');
    return;
  }
  const res = await apiPost({
    action: 'quick_add_catalog_trip',
    name_en: nameEn,
    name_ar: nameAr || nameEn,
    category_code: supCode === 'SEA_COLLEGE' ? 'BOAT_DIVING' : 'EXCURSIONS',
    adult_sell_eur: adlEur > 0 ? adlEur : 50,
    child_sell_eur: chdInput !== '' ? Number(chdInput) : '',
    adult_cost_egp: costEgp,
    supplier_code: supCode,
    new_supplier_name_en: newSupName,
    new_supplier_phone: newSupPhone
  });
  if (!res || !res.ok) {
    alert((res && res.error) || 'Could not add catalog trip');
    return;
  }
  if (STATE.ws) {
    if (res.unified_trips_catalog) STATE.ws.unified_trips_catalog = res.unified_trips_catalog;
    if (res.suppliers_list) STATE.ws.suppliers_list = res.suppliers_list;
    if (res.executors_directory) STATE.ws.executors_directory = res.executors_directory;
  }
  const sel = document.getElementById('nvProd');
  if (sel && res.trip) {
    const opt = document.createElement('option');
    opt.value = res.trip.trip_code;
    opt.dataset.eur = String(res.trip.adult_sell_eur || 50);
    opt.dataset.chEur = String(res.trip.child_sell_eur || 25);
    opt.dataset.ext = res.trip.is_external_trip ? '1' : '0';
    opt.dataset.sup = res.trip.supplier_code || '';
    opt.dataset.exec = res.trip.is_external_trip ? (res.trip.supplier_name || '') : '';
    opt.textContent = isResOrOpsDeskOnly() ? `${res.trip.name_en} [${res.trip.supplier_name}]` : `${res.trip.name_en} — €${res.trip.adult_sell_eur} [${res.trip.supplier_name}]`;
    sel.insertBefore(opt, sel.lastElementChild);
    sel.value = res.trip.trip_code;
    onNvTripChange();
  }
  document.getElementById('nvAddTripBox').style.display = 'none';
  showToast(`🧭 Added "${res.trip.name_en}" connected to Supplier "${res.trip.supplier_name}"!`);
}

function onNvTripChange() {
  const sel = document.getElementById('nvProd');
  if (!sel) return;
  if (sel.value === '__ADD_TRIP__') {
    const box = document.getElementById('nvAddTripBox');
    if (box) box.style.display = 'block';
    return;
  }
  const opt = sel.selectedOptions[0];
  if (!opt) return;
  const isExt = opt.dataset.ext === '1';
  const sup = opt.dataset.sup || '';
  const defExec = opt.dataset.exec || '';
  const isSafari = opt.dataset.safari === '1';

  // Auto-select executor if external supplier trip
  const exSel = document.getElementById('nvExecutor');
  if (exSel && defExec) {
    const matchOpt = Array.from(exSel.options).find((o) => o.value.toUpperCase() === defExec.toUpperCase() || (sup && o.dataset.sup === sup));
    if (matchOpt) exSel.value = matchOpt.value;
  }

  // Auto-select Rest Collector = EXTERNAL_SUPPLIER for External Trips (so Rest cuts from Supplier Invoice automatically!)
  const rcSel = document.getElementById('nvRestCollector');
  if (rcSel) {
    rcSel.value = isExt ? 'EXTERNAL_SUPPLIER' : 'SAFE_JETTY';
    onNvRestCollectorChange();
  }

  // Set Add-On Mode smartly: Standalone Safari for Safari trips, Add-To-Base for non-safari trips
  const modeSel = document.getElementById('nvAddonMode');
  if (modeSel) {
    modeSel.value = isSafari ? 'STANDALONE_SAFARI' : 'ADD_TO_BASE_TRIP';
  }

  const hint = document.getElementById('nvTripVendorHint');
  if (hint) {
    if (isExt) {
      hint.style.display = 'block';
      hint.textContent = `🏭 Connected External Supplier: ${defExec || sup} • Any Rest collected by Supplier is auto-deducted from Monthly Supplier Invoice.`;
    } else {
      hint.style.display = 'none';
    }
  }
  recalcNvExcursionSubitems();
}

function onNvRestCollectorChange() {
  const rcSel = document.getElementById('nvRestCollector');
  const callout = document.getElementById('nvRestCutCallout');
  if (!rcSel || !callout) return;
  callout.style.display = rcSel.value === 'EXTERNAL_SUPPLIER' ? 'block' : 'none';
}

function collectNvExcursionSpec() {
  const spec = {};
  let hasAny = false;
  document.querySelectorAll('.nv-sub-counter').forEach((inp) => {
    const q = Math.max(0, Number(inp.value || 0));
    if (q > 0 && inp.dataset.field) {
      spec[inp.dataset.field] = q;
      hasAny = true;
    }
  });
  const adl = Math.max(1, Number((document.getElementById('nvAdl') && document.getElementById('nvAdl').value) || 1));
  const ch = Math.max(0, Number((document.getElementById('nvCh') && document.getElementById('nvCh').value) || 0));
  const billPax = adl + ch;
  document.querySelectorAll('.nv-sub-check').forEach((chk) => {
    if (chk.checked && chk.dataset.field) {
      spec[chk.dataset.field] = chk.dataset.field === 'private_guide' ? 1 : Math.max(1, billPax);
      hasAny = true;
    }
  });
  const cName = (document.getElementById('nvCustomSubName') && document.getElementById('nvCustomSubName').value.trim()) || '';
  const cQty = Math.max(0, Number((document.getElementById('nvCustomSubQty') && document.getElementById('nvCustomSubQty').value) || 0));
  const cSell = Math.max(0, Number((document.getElementById('nvCustomSubSellEur') && document.getElementById('nvCustomSubSellEur').value) || 0));
  const cCost = Math.max(0, Number((document.getElementById('nvCustomSubCostEgp') && document.getElementById('nvCustomSubCostEgp').value) || 0));
  if (cName && cQty > 0) {
    spec.custom_items = [{ name_en: cName, qty: cQty, unit_sell_eur: cSell, unit_cost_egp: cCost }];
    hasAny = true;
  }
  if (hasAny) {
    const modeSel = document.getElementById('nvAddonMode');
    spec.addon_mode = modeSel ? modeSel.value : 'STANDALONE_SAFARI';
  }
  return { hasAny, spec };
}

function recalcNvExcursionSubitems() {
  const adl = Math.max(1, Number((document.getElementById('nvAdl') && document.getElementById('nvAdl').value) || 1));
  const ch = Math.max(0, Number((document.getElementById('nvCh') && document.getElementById('nvCh').value) || 0));
  const billPax = adl + ch;
  const prodSel = document.getElementById('nvProd');
  const prodOpt = prodSel && prodSel.selectedOptions ? prodSel.selectedOptions[0] : null;
  const baseAdlEur = prodOpt ? Number(prodOpt.dataset.eur || 0) : 0;
  const baseChEur = prodOpt ? Number(prodOpt.dataset.chEur || (baseAdlEur * 0.5)) : 0;
  const baseEur = adl * baseAdlEur + ch * baseChEur;

  let subEur = 0;
  let subCostEgp = 0;
  const parts = [];

  document.querySelectorAll('.nv-sub-counter').forEach((inp) => {
    const q = Math.max(0, Number(inp.value || 0));
    if (q > 0) {
      subEur += q * Number(inp.dataset.sell || 0);
      subCostEgp += q * Number(inp.dataset.cost || 0);
      parts.push(`${q}× ${inp.dataset.label}`);
    }
  });
  document.querySelectorAll('.nv-sub-check').forEach((chk) => {
    if (chk.checked) {
      const q = chk.dataset.field === 'private_guide' ? 1 : Math.max(1, billPax);
      subEur += q * Number(chk.dataset.sell || 0);
      subCostEgp += q * Number(chk.dataset.cost || 0);
      parts.push(`${q}× ${chk.dataset.label}`);
    }
  });
  const cName = (document.getElementById('nvCustomSubName') && document.getElementById('nvCustomSubName').value.trim()) || '';
  const cQty = Math.max(0, Number((document.getElementById('nvCustomSubQty') && document.getElementById('nvCustomSubQty').value) || 0));
  const cSell = Math.max(0, Number((document.getElementById('nvCustomSubSellEur') && document.getElementById('nvCustomSubSellEur').value) || 0));
  const cCost = Math.max(0, Number((document.getElementById('nvCustomSubCostEgp') && document.getElementById('nvCustomSubCostEgp').value) || 0));
  if (cName && cQty > 0) {
    subEur += cQty * cSell;
    subCostEgp += cQty * cCost;
    parts.push(`${cQty}× ${cName}`);
  }

  const mode = (document.getElementById('nvAddonMode') && document.getElementById('nvAddonMode').value) || 'STANDALONE_SAFARI';
  const totalEur = parts.length ? (mode === 'ADD_TO_BASE_TRIP' ? (baseEur + subEur) : subEur) : baseEur;

  const restEl = document.getElementById('nvRest');
  const restCurrEl = document.getElementById('nvRestCurr');
  const depEl = document.getElementById('nvDepAmt');
  if (restEl && restCurrEl && restCurrEl.value === 'EUR' && Number((depEl && depEl.value) || 0) === 0 && totalEur > 0) {
    restEl.value = String(Math.round(totalEur * 100) / 100);
  }

  if (parts.length > 0) {
    const rcSel = document.getElementById('nvRestCollector');
    if (rcSel && mode === 'STANDALONE_SAFARI') {
      rcSel.value = 'EXTERNAL_SUPPLIER';
      onNvRestCollectorChange();
    }
  }

  const box = document.getElementById('nvExcursionSubPreview');
  if (box) {
    if (!parts.length) {
      box.style.display = 'none';
    } else {
      const canSeeCost = canViewTripCosts();
      const deskOnly = isResOrOpsDeskOnly();
      box.style.display = 'block';
      box.innerHTML = deskOnly
        ? `✅ <b>Selected Items:</b> ${esc(parts.join(' + '))}`
        : `✅ <b>Selected Items:</b> ${esc(parts.join(' + '))} • <b>Suggested Guest Total: €${fmt(totalEur, 1)}</b>`
          + (canSeeCost && subCostEgp > 0 ? ` • <span style="color:#fde68a;"><b>Connected Vendor Sub-Items Cost: ${fmt(subCostEgp)} EGP</b> (+ Eco Tax if Safari)</span>` : '');
    }
  }
}

function openExecutorLedgerFromForm() {
  const exSel = document.getElementById('nvExecutor');
  const chosen = (exSel && exSel.value && exSel.value !== '__ADD_EXEC__') ? exSel.value : 'OCEANO';
  const dt = (document.getElementById('nvDate') && document.getElementById('nvDate').value) || '';
  const mo = dt && dt.length >= 7 ? dt.slice(0, 7) : '2026-11';
  openExecutorLedgerModal(chosen, mo);
}

function onNvB2bClientChange(sel) {
  if (!sel) return;
  if (sel.value === '__ADD_B2B__') {
    const box = document.getElementById('nvAddB2bBox');
    if (box) box.style.display = 'block';
    return;
  }
  const hint = document.getElementById('nvB2bHint');
  if (hint) hint.style.display = sel.value ? 'block' : 'none';
  if (sel.value) {
    const rcSel = document.getElementById('nvRestCollector');
    if (rcSel && rcSel.value !== 'EXTERNAL_SUPPLIER') {
      rcSel.value = 'B2B_AGENCY_INVOICE';
      onNvRestCollectorChange();
    }
  }
}

function openB2bClientInvoiceFromForm() {
  const bSel = document.getElementById('nvB2bClient');
  const chosen = (bSel && bSel.value && bSel.value !== '__ADD_B2B__') ? bSel.value : 'AR_DARWISH';
  const dt = (document.getElementById('nvDate') && document.getElementById('nvDate').value) || '';
  const mo = dt && dt.length >= 7 ? dt.slice(0, 7) : 'ALL';
  openB2bClientInvoiceModal(chosen, mo);
}

async function quickAddB2bClientInline(fromModal = false) {
  const nameEnId = fromModal ? 'modQaB2bNameEn' : 'qaB2bNameEn';
  const nameArId = fromModal ? 'modQaB2bNameAr' : 'qaB2bNameAr';
  const phoneId  = fromModal ? 'modQaB2bPhone' : 'qaB2bPhone';
  const nameEn = (document.getElementById(nameEnId) && document.getElementById(nameEnId).value.trim()) || '';
  const nameAr = (document.getElementById(nameArId) && document.getElementById(nameArId).value.trim()) || '';
  const phone  = (document.getElementById(phoneId) && document.getElementById(phoneId).value.trim()) || '';
  if (!nameEn && !nameAr) {
    alert(STATE.lang === 'ar' ? 'يرجى إدخال اسم العميل التجاري / شركة B2B' : 'Please enter the B2B Business Client / Company name');
    return;
  }
  const res = await apiPost({ action: 'quick_add_b2b_client', name_en: nameEn, name_ar: nameAr, phone });
  if (!res || !res.ok) {
    alert((res && res.error) || 'Could not add B2B Business Client');
    return;
  }
  if (STATE.ws && res.b2b_clients_directory) {
    STATE.ws.b2b_clients_directory = res.b2b_clients_directory;
  }
  STATE.accountsDir = null;
  const created = res.b2b_client;
  showToast(`🏢 Added B2B Receivable Client "${created.name_en}" (${created.client_code})!`);
  if (fromModal) {
    openB2bClientInvoiceModal(created.client_code, 'ALL');
    return;
  }
  const sel = document.getElementById('nvB2bClient');
  if (sel && created) {
    const opt = document.createElement('option');
    opt.value = created.client_code;
    opt.textContent = `🏢 ${STATE.lang === 'ar' ? (created.name_ar || created.name_en) : created.name_en} [${created.client_code}]`;
    sel.insertBefore(opt, sel.lastElementChild);
    sel.value = created.client_code;
    onNvB2bClientChange(sel);
  }
  const box = document.getElementById('nvAddB2bBox');
  if (box) box.style.display = 'none';
}

function setNvCategoryFilter(catKey) {
  STATE.nvCategoryFilter = catKey || 'ALL';
  renderApp();
}

function quickPickTopTrip(code, catKey, defSnk, defI1, defI2, defDiv) {
  const selectTripNow = () => {
    const prodSel = document.getElementById('nvProd');
    if (prodSel) {
      let opt = Array.from(prodSel.options).find((o) => o.value === code);
      if (!opt) {
        opt = Array.from(prodSel.options).find((o) => o.value.toLowerCase().includes(code.toLowerCase()));
      }
      if (opt) {
        prodSel.value = opt.value;
        onNvTripChange();
      }
    }
    const adlN = Math.max(1, Number((document.getElementById('nvAdl') && document.getElementById('nvAdl').value) || 2));
    const snkEl = document.getElementById('nvSnk');
    const i1El = document.getElementById('nvInt1');
    const i2El = document.getElementById('nvInt2');
    const dvEl = document.getElementById('nvDiv');
    if (snkEl && i1El && i2El && dvEl) {
      snkEl.value = defSnk > 0 ? String(adlN) : '';
      i1El.value = defI1 > 0 ? String(adlN) : '';
      i2El.value = defI2 > 0 ? String(adlN) : '';
      dvEl.value = defDiv > 0 ? String(adlN) : '';
    }
    const guestEl = document.getElementById('nvGuest');
    if (guestEl && !guestEl.value.trim()) guestEl.focus();
  };
  if (STATE.nvCategoryFilter && STATE.nvCategoryFilter !== 'ALL') {
    STATE.nvCategoryFilter = 'ALL';
    renderApp();
    setTimeout(selectTripNow, 15);
  } else {
    selectTripNow();
  }
}

function toggleResGroupCollapse(grpKey) {
  if (!STATE.collapsedResGroups) STATE.collapsedResGroups = {};
  STATE.collapsedResGroups[grpKey] = !STATE.collapsedResGroups[grpKey];
  renderApp();
}

async function submitNewVoucher(e) {
  e.preventDefault();
  const tripDt = document.getElementById('nvDate').value;
  STATE.nvStickyDate = tripDt;
  const sellerSel = document.getElementById('nvSellerUser');
  if (sellerSel && sellerSel.value) {
    STATE.nvStickySeller = sellerSel.value;
  }
  const offVoEl = document.getElementById('nvOfflineVouNo');
  const offVo = offVoEl ? offVoEl.value.trim() : '';

  const typedHotel = (document.getElementById('nvHotelTyped') && document.getElementById('nvHotelTyped').value.trim()) || '';
  const selHotelVal = (document.getElementById('nvHotel') && document.getElementById('nvHotel').value) || '';
  const hotelToSend = typedHotel !== '' ? typedHotel : (selHotelVal !== '__ADD_HOTEL__' ? selHotelVal : 'Cyrene Sharm Hotel');

  const natSelVal = (document.getElementById('nvNat') && document.getElementById('nvNat').value) || 'ITALY';
  const natOtherVal = (document.getElementById('nvNatOther') && document.getElementById('nvNatOther').value.trim()) || '';
  const natToSend = natSelVal === '__OTHER__' ? (natOtherVal || 'OTHER') : natSelVal;

  const prodVal = (document.getElementById('nvProd') && document.getElementById('nvProd').value) || 'dsd-2-boat';
  if (prodVal === '__ADD_TRIP__') {
    alert('Please save your new trip first or select a trip from the list.');
    return;
  }

  const execRaw = (document.getElementById('nvExecutor') && document.getElementById('nvExecutor').value) || '';
  const execToSend = execRaw === '__ADD_EXEC__' ? '' : execRaw.trim();
  const b2bRaw = (document.getElementById('nvB2bClient') && document.getElementById('nvB2bClient').value) || '';
  const b2bCodeToSend = b2bRaw === '__ADD_B2B__' ? '' : b2bRaw.trim();
  const b2bAgreedAmt = Number((document.getElementById('nvB2bAgreedAmt') && document.getElementById('nvB2bAgreedAmt').value) || 0);
  const b2bAgreedCurr = (document.getElementById('nvB2bAgreedCurr') && document.getElementById('nvB2bAgreedCurr').value) || 'EGP';

  const payload = {
    action: 'create_voucher',
    deduplicate_client_activity: 1,
    guest_name: document.getElementById('nvGuest').value,
    trip_date: tripDt,
    hotel_name: hotelToSend,
    room_no: document.getElementById('nvRoom').value,
    pickup_time: document.getElementById('nvPick').value,
    product_code: prodVal,
    nationality: natToSend,
    adults: document.getElementById('nvAdl').value,
    children: document.getElementById('nvCh').value,
    infants: document.getElementById('nvInf') ? document.getElementById('nvInf').value : 0,
    deposit_amount: document.getElementById('nvDepAmt') ? Number(document.getElementById('nvDepAmt').value || 0) : 0,
    deposit_currency: document.getElementById('nvDepCurr') ? document.getElementById('nvDepCurr').value : 'EGP',
    deposit_payment_method: document.getElementById('nvDepMethod') ? document.getElementById('nvDepMethod').value : 'HELD_BY_SELLER',
    deposit_evidence_ref: document.getElementById('nvDepRef') ? document.getElementById('nvDepRef').value.trim() : '',
    rest_amount: Number((document.getElementById('nvRest') && document.getElementById('nvRest').value) || 0),
    rest_currency: document.getElementById('nvRestCurr') ? document.getElementById('nvRestCurr').value : 'EUR',
    rest_collector_method: document.getElementById('nvRestCollector') ? document.getElementById('nvRestCollector').value : 'SAFE_JETTY',
    executor: execToSend,
    b2b_client_code: b2bCodeToSend,
    notes: document.getElementById('nvNotes') ? document.getElementById('nvNotes').value.trim() : '',
    discount_type: document.getElementById('nvDiscType') ? document.getElementById('nvDiscType').value : 'NONE',
    discount_value: document.getElementById('nvDiscVal') ? Number(document.getElementById('nvDiscVal').value || 0) : 0,
    discount_currency: 'EUR'
  };
  if (offVo) payload.offline_voucher_no = offVo;
  if (sellerSel && sellerSel.value && sellerSel.value !== 'CENTER') {
    payload.seller_username = sellerSel.value;
  } else if (sellerSel && sellerSel.value === 'CENTER') {
    payload.sale_mode = 'CENTER';
  }
  if (b2bCodeToSend && b2bAgreedAmt > 0) {
    if (b2bAgreedCurr === 'EUR') payload.b2b_agreed_total_eur = b2bAgreedAmt;
    else payload.b2b_agreed_total_egp = b2bAgreedAmt;
  }

  const { hasAny, spec } = collectNvExcursionSpec();
  if (hasAny) {
    payload.safari_spec = spec;
    payload.addon_mode = spec.addon_mode || 'STANDALONE_SAFARI';
  }

  const snkEl = document.getElementById('nvSnk');
  const i1El = document.getElementById('nvInt1');
  const i2El = document.getElementById('nvInt2');
  const dvEl = document.getElementById('nvDiv');
  if ((snkEl && snkEl.value !== '') || (i1El && i1El.value !== '') || (i2El && i2El.value !== '') || (dvEl && dvEl.value !== '')) {
    payload.snork_pax = Number((snkEl && snkEl.value) || 0);
    payload.intro1_pax = Number((i1El && i1El.value) || 0);
    payload.intro2_pax = Number((i2El && i2El.value) || 0);
    payload.dives_pax = Number((dvEl && dvEl.value) || 0);
  }
  const stayForNext = Boolean(window._nvSaveNext);
  window._nvSaveNext = false;
  const res = await apiPost(payload);
  if (res && res.ok) {
    const canSeeCost = canViewTripCosts();
    const deskOnly = isResOrOpsDeskOnly();
    const autoHotelNote = res.hotel_autocorrected ? ` • ✨ Hotel fixed to "${res.hotel_name}"` : '';
    const restCutNote = !deskOnly && canSeeCost && Number(res.rest_cut_from_supplier_egp || 0) > 0
      ? ` • ✂️ ${fmt(res.rest_cut_from_supplier_egp)} EGP Rest deducted from ${res.supplier_code} Invoice`
      : '';
    const b2bNote = !deskOnly && res.b2b_client_code
      ? ` • 🏢 Billed ${fmt(res.b2b_net_receivable_egp)} EGP Receivable to ${res.b2b_client_name}`
      : '';
    showToast(res.deduplicated
      ? `♻️ Reused existing reservation ${res.voucher_no} (prevented duplicate booking)!`
      : `✅ Saved Voucher ${res.voucher_no}${autoHotelNote}${restCutNote}${b2bNote}!`);
    STATE.resHorizon = 'day_sheet';
    STATE.resDate = tripDt;
    if (stayForNext) {
      STATE.activeTab = 'new_voucher';
      await loadUserData();
      const nextFocus = document.getElementById('nvOfflineVouNo') || document.getElementById('nvGuest');
      if (nextFocus) nextFocus.focus();
    } else {
      STATE.activeTab = 'vouchers_ops';
      await loadUserData();
    }
  } else {
    alert((res && res.error) || 'Failed to create voucher');
  }
}

/* ================= v3.18 BOATS DAILY DIVER ALLOCATION, EXTRA DIVES & SEPARATED DIVER LEDGERS ================= */
function jumpToBoatDiversOpsDate(dateIso, boatCode = 'ALL') {
  STATE.boatOpsHorizon = 'day';
  STATE.boatOpsDate = dateIso || '';
  STATE.boatOpsBoat = boatCode || 'ALL';
  STATE.activeTab = 'boat_divers_ops';
  reloadBoatDiversOps();
}

async function reloadBoatDiversOps(patch = {}) {
  if (patch.horizon !== undefined) STATE.boatOpsHorizon = patch.horizon;
  if (patch.date !== undefined) STATE.boatOpsDate = patch.date;
  if (patch.month !== undefined) STATE.boatOpsMonth = patch.month;
  if (patch.boat !== undefined) STATE.boatOpsBoat = patch.boat;
  const r = await apiGet({
    action: 'boat_daily_ops_board',
    horizon: STATE.boatOpsHorizon || 'day',
    date: STATE.boatOpsDate || '',
    month: STATE.boatOpsMonth || '2026-11',
    boat: STATE.boatOpsBoat || 'ALL'
  });
  if (r && r.ok) {
    STATE.boatOpsBoard = r;
  }
  renderApp();
}

async function reloadDiverCommissionsLedgers(patch = {}) {
  if (patch.month !== undefined) STATE.diverLedgersMonth = patch.month;
  if (patch.diver !== undefined) STATE.diverLedgersDiver = patch.diver;
  if (patch.tab !== undefined) STATE.diverLedgersTab = patch.tab;
  const r = await apiGet({
    action: 'diver_commissions_ledgers',
    month: STATE.diverLedgersMonth || '2026-11',
    diver: STATE.diverLedgersDiver || 'ALL'
  });
  if (r && r.ok) {
    STATE.diverLedgersData = r;
  }
  renderApp();
}

function renderBoatDiversOpsTab(ar) {
  if (!STATE.boatOpsBoard && !STATE._boatOpsFetching) {
    STATE._boatOpsFetching = true;
    apiGet({
      action: 'boat_daily_ops_board',
      horizon: STATE.boatOpsHorizon || 'day',
      date: STATE.boatOpsDate || '',
      month: STATE.boatOpsMonth || '2026-11',
      boat: STATE.boatOpsBoat || 'ALL'
    }).then((r) => {
      STATE._boatOpsFetching = false;
      if (r && r.ok) {
        STATE.boatOpsBoard = r;
        if (STATE.activeTab === 'boat_divers_ops') renderApp();
      }
    }).catch(() => { STATE._boatOpsFetching = false; });
    return `<div class="card" style="padding:26px;text-align:center;">⏳ ${ar ? 'جاري تحميل لوحة تشغيل المراكب والغواصين والإكسترا...' : 'Loading Boat Daily Ops, Divers & Extra Dives...'}</div>`;
  }
  const board = STATE.boatOpsBoard || {};
  const canSeeCost = Boolean(board.can_view_trip_costs) && canViewTripCosts();
  const days = board.days || [];
  const flt = board.filters || {};
  const sum = board.summary || {};
  const boats = board.available_boats || [];
  const divers = board.divers || ((STATE.ws && STATE.ws.divers_directory) || []);
  const permCount = divers.filter((d) => String(d.employment_type || '').toUpperCase() === 'PERMANENT').length;
  const freeCount = divers.filter((d) => String(d.employment_type || '').toUpperCase() === 'FREELANCE').length;

  return `
    <div class="card" style="margin-bottom:12px;padding:13px;">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:10px;">
        <div>
          <h3 style="font-size:16px;color:#6ee7b7;margin-bottom:3px;">🛥️🤿 ${ar ? 'تشغيل المراكب واللنشات والغواصين (معينين وفري لانس) وغطسات الإكسترا اليومية' : 'Boat Daily Ops, Permanent/Freelance Diver Allocation & Onboard Extra Dives'}</h3>
          <div style="font-size:12px;color:var(--muted);">
            ${ar
              ? 'القاعدة المعتمدة: الغواص المعين (بمرتب) حده الأقصى ٤ إنترو أو ٢ دبل إنترو يومياً وتبدأ عمولته من الإنترو الخامس، أما الغواص الفري لانس فتُحسب عمولته من أول إنترو — وغطسات الإكسترا يسجلها التشغيل وتُراجع مالياً لدى المحاسبة فقط.'
              : 'Permanent salaried divers cover up to 4 intro units (or 2 double intros) per day with commission from the 5th intro; Freelance divers earn commission from the 1st intro. Extra dive prices stay strictly in Accounting/GM/Owners.'}
          </div>
        </div>
        <div style="display:flex;gap:7px;flex-wrap:wrap;">
          <button type="button" class="btn btn-primary" onclick="openDiversDirectoryModal()">🤿 ${ar ? `دليل الغواصين (${permCount} دائم • ${freeCount} فري لانس)` : `Divers Directory (${permCount} Perm · ${freeCount} Freelance)`}</button>
          <button type="button" class="btn btn-emerald" onclick="openAllocateDiverModal('${esc(flt.date || '2026-11-01')}','${esc(flt.boat && flt.boat !== 'ALL' ? flt.boat : (boats[0] || 'OCEANO'))}')">➕ ${ar ? 'توزيع غواص على مركب' : 'Allocate Diver'}</button>
          <button type="button" class="btn btn-amber" onclick="openExtraDiveModal('${esc(flt.date || '2026-11-01')}','${esc(flt.boat && flt.boat !== 'ALL' ? flt.boat : (boats[0] || 'OCEANO'))}')">➕ ${ar ? 'تسجيل إكسترا على المركب' : 'Log Extra Dive'}</button>
          ${canSeeCost ? `<button type="button" class="btn" style="border-color:#a855f7;color:#e9d5ff;" onclick="navigateErpTab('diver_ledgers')">📒 ${ar ? 'دفاتر عمولات الغواصين المنفصلة' : 'Separated Diver Ledgers'}</button>` : ''}
        </div>
      </div>

      <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:flex-end;margin-bottom:10px;">
        <div>
          <label>${ar ? 'نطاق العرض' : 'View Range'}</label>
          <select style="width:auto;" onchange="reloadBoatDiversOps({horizon:this.value})">
            <option value="day" ${flt.horizon !== 'month' ? 'selected' : ''}>📋 ${ar ? 'يوم تشغيل محدد' : 'Single Day'}</option>
            <option value="month" ${flt.horizon === 'month' ? 'selected' : ''}>📅 ${ar ? 'كل أيام الشهر' : 'Full Month'}</option>
          </select>
        </div>
        <div>
          <label>${ar ? 'التاريخ' : 'Date'}</label>
          <input type="date" value="${esc(flt.date || '')}" style="width:auto;" onchange="reloadBoatDiversOps({horizon:'day', date:this.value})">
        </div>
        <div>
          <label>${ar ? 'الشهر' : 'Month'}</label>
          <select style="width:auto;" onchange="reloadBoatDiversOps({horizon:'month', month:this.value, date:''})">
            <option value="2026-11" ${flt.month === '2026-11' ? 'selected' : ''}>2026-11 (Nov)</option>
            <option value="2026-12" ${flt.month === '2026-12' ? 'selected' : ''}>2026-12 (Dec)</option>
            <option value="2026-10" ${flt.month === '2026-10' ? 'selected' : ''}>2026-10 (Oct)</option>
          </select>
        </div>
        <div>
          <label>${ar ? 'المركب / الزودياك / اللنش' : 'Boat / Zodiac / Speedboat'}</label>
          <select style="width:auto;" onchange="reloadBoatDiversOps({boat:this.value})">
            <option value="ALL">${ar ? '🛥️ كل المراكب واللنشات' : '🛥️ All Boats & Vessels'}</option>
            ${boats.map((b) => `<option value="${esc(b)}" ${String(flt.boat || 'ALL').toUpperCase() === String(b).toUpperCase() ? 'selected' : ''}>${esc(b)}</option>`).join('')}
          </select>
        </div>
        <button type="button" class="btn" onclick="reloadBoatDiversOps({horizon:'day', date:'2026-11-01', month:'2026-11', boat:'ALL'})">📋 2026-11-01</button>
        <button type="button" class="btn" onclick="reloadBoatDiversOps({horizon:'day', date:'<?= gmdate('Y-m-d') ?>'})">🟢 ${ar ? 'اليوم' : 'Today'}</button>
      </div>

      <!-- Operational KPIs (Monetary values shown ONLY when canSeeCost) -->
      <div class="grid grid-kpi">
        <div class="card"><div class="kpi-label">${ar ? 'المراكب / أيام' : 'Boat-Days'}</div><div class="kpi-val" style="color:var(--cyan);">${fmt(sum.boat_days || 0)}</div></div>
        <div class="card"><div class="kpi-label">${ar ? 'إجمالي الأفراد بالحجز' : 'Booked PAX'}</div><div class="kpi-val">${fmt(sum.booked_pax || 0)}</div><div class="kpi-sub">Snk: ${fmt(sum.booked_snk || 0)} • Div: ${fmt(sum.booked_divers || 0)}</div></div>
        <div class="card"><div class="kpi-label">${ar ? 'إنترو الحجز (1+2×2)' : 'Booked Intro Units'}</div><div class="kpi-val" style="color:#6ee7b7;">${fmt(sum.booked_total_intro_dives || 0)}</div><div class="kpi-sub">1-Int: ${fmt(sum.booked_intro1 || 0)} · 2-Int: ${fmt(sum.booked_intro2 || 0)}</div></div>
        <div class="card"><div class="kpi-label">${ar ? 'تعيينات الغواصين' : 'Diver Allocations'}</div><div class="kpi-val" style="color:#fde68a;">${fmt(sum.allocations_count || 0)}</div><div class="kpi-sub">🟢 Perm: ${fmt(sum.permanent_alloc_count || 0)} · 🟠 Free: ${fmt(sum.freelance_alloc_count || 0)}</div></div>
        <div class="card"><div class="kpi-label">${ar ? 'غطسات الإكسترا بالمركب' : 'Onboard Extra Dives'}</div><div class="kpi-val" style="color:#f472b6;">${fmt(sum.extra_dives_count || 0)}</div><div class="kpi-sub">${canSeeCost ? `${fmt(sum.extra_dives_rev_egp || 0)} EGP (33% Comm: ${fmt(sum.extra_dives_comm_egp || 0)})` : (ar ? 'العدد والغواص المنفذ فقط' : 'Count & Diver Only (Finance Hidden)')}</div></div>
      </div>
    </div>

    ${!days.length ? `<div class="card" style="padding:26px;text-align:center;color:var(--muted);">🛥️ ${ar ? 'لا توجد رحلات مراكب أو توزيعات غواصين في هذا الفلتر.' : 'No boat trips or diver allocations in this date/boat filter.'}</div>` : days.map((dy) => `
      <div class="card" style="margin-bottom:14px;padding:12px;border-color:rgba(56,189,248,0.42);">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;padding-bottom:8px;margin-bottom:10px;border-bottom:1px solid var(--border);">
          <div style="font-size:15px;font-weight:900;color:#7dd3fc;">📅 ${esc(dy.date)} ${dy.weekday_ar ? `— ${esc(dy.weekday_ar)}` : ''}</div>
          <div style="font-size:12px;color:#e0f2fe;font-weight:800;">
            🛥️ ${(dy.boats || []).length} ${ar ? 'مراكب' : 'Boats'} • 👥 ${fmt(dy.totals && dy.totals.booked_pax)} PAX • 🤿 Total Intro: ${fmt(dy.totals && dy.totals.booked_total_intro_dives)} • ⚡ Extra: ${fmt(dy.totals && dy.totals.extra_dives_count)}
          </div>
        </div>

        <div style="display:grid;gap:12px;">
          ${(dy.boats || []).map((bt) => `
            <div style="padding:11px;border-radius:11px;background:rgba(4,16,30,0.68);border:1px solid rgba(16,185,129,0.35);">
              <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:8px;">
                <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                  <button type="button" class="btn btn-primary" style="padding:4px 10px;font-size:12.5px;font-weight:900;" onclick="openExecutorLedgerModal('${esc(bt.boat_code)}','${esc(dy.date.slice(0, 7))}')">
                    🛥️ ${esc(bt.boat_code)}
                  </button>
                  <span style="font-size:12px;color:#e2e8f0;font-weight:800;">
                    👥 ${fmt(bt.booked_pax)} PAX • Snk:${fmt(bt.booked_snk)} | 1-Int:${fmt(bt.booked_intro1)} | 2-Int:${fmt(bt.booked_intro2)} | <b style="color:#6ee7b7;">Total Intro:${fmt(bt.booked_total_intro_dives)}</b> | Div:${fmt(bt.booked_divers)}
                  </span>
                </div>
                <div style="display:flex;gap:6px;flex-wrap:wrap;">
                  <button type="button" class="btn btn-emerald" style="padding:4px 10px;font-size:11.5px;font-weight:800;" onclick="openAllocateDiverModal('${esc(dy.date)}','${esc(bt.boat_code)}')">➕ ${ar ? 'توزيع غواص' : 'Allocate Diver'}</button>
                  <button type="button" class="btn btn-amber" style="padding:4px 10px;font-size:11.5px;font-weight:800;" onclick="openExtraDiveModal('${esc(dy.date)}','${esc(bt.boat_code)}')">⚡➕ ${ar ? 'تسجيل إكسترا' : 'Add Extra Dive'}</button>
                </div>
              </div>

              <!-- Divers Allocated on this Boat + Date -->
              <div style="margin-bottom:8px;">
                <div style="font-size:11.5px;font-weight:900;color:#6ee7b7;margin-bottom:5px;">🤿 ${ar ? 'الغواصون الموزعون على المركب:' : 'Allocated Divers on Boat:'} (${(bt.allocations || []).length})</div>
                ${!(bt.allocations || []).length ? `<div style="font-size:11.5px;color:var(--muted);padding:4px 0;">${ar ? 'لم يتم توزيع غواصين على هذا المركب بعد — اضغط (+ توزيع غواص).' : 'No divers allocated yet.'}</div>` : `
                  <div class="res-sheet-wrap">
                    <table class="res-sheet-table" style="min-width:${canSeeCost ? '860px' : '640px'};">
                      <thead>
                        <tr>
                          <th>${ar ? 'الغواص' : 'Diver'}</th>
                          <th>${ar ? 'التصنيف (معين / فري لانس)' : 'Type (Perm / Freelance)'}</th>
                          <th>Snk</th><th>1-Int</th><th>2-Int</th><th>Total Intro</th><th>Quota</th><th>Paid Units</th>
                          ${canSeeCost ? '<th>Daily Wage</th><th>Intro Comm</th><th>Total EGP</th>' : ''}
                          <th>${ar ? 'ملاحظات' : 'Notes'}</th>
                          <th>${ar ? 'تعديل' : 'Actions'}</th>
                        </tr>
                      </thead>
                      <tbody>
                        ${(bt.allocations || []).map((al) => {
                          const isFree = String(al.employment_type || '').toUpperCase() === 'FREELANCE';
                          return `
                            <tr>
                              <td style="font-weight:900;color:#fff;">${esc(al.diver_name_ar || al.diver_name_en || al.diver_code)}</td>
                              <td class="c-center">
                                <span class="pill" style="border-color:${isFree ? '#f59e0b' : '#10b981'};color:${isFree ? '#fde68a' : '#6ee7b7'};font-weight:900;">
                                  ${isFree ? (ar ? '🟠 فري لانس (من الـ 1)' : '🟠 FREELANCE (1st+)') : (ar ? '🟢 معين بمرتب (من الـ 5)' : '🟢 PERMANENT (5th+)')}
                                </span>
                              </td>
                              <td class="c-center">${fmt(al.snk_guided_pax)}</td>
                              <td class="c-center">${fmt(al.intro1_executed)}</td>
                              <td class="c-center">${fmt(al.intro2_executed)}</td>
                              <td class="c-center" style="font-weight:900;color:#7dd3fc;">${fmt(al.total_intro_units)}</td>
                              <td class="c-center">${fmt(al.free_intro_quota)}</td>
                              <td class="c-center" style="font-weight:900;color:#fde68a;">${fmt(al.paid_intro_units)}</td>
                              ${canSeeCost ? `<td class="c-num">${fmt(al.daily_wage_egp)}</td><td class="c-num pos">${fmt(al.intro_comm_egp)}</td><td class="c-num" style="font-weight:900;color:#6ee7b7;">${fmt(al.line_total_egp)}</td>` : ''}
                              <td style="font-size:10.5px;">${esc(al.notes || '—')}</td>
                              <td class="c-center" style="white-space:nowrap;">
                                <button type="button" class="btn" style="padding:2px 7px;font-size:10.5px;" onclick='openAllocateDiverModal(${JSON.stringify(dy.date)}, ${JSON.stringify(bt.boat_code)}, ${JSON.stringify(al)})'>✏️</button>
                                <button type="button" class="btn" style="padding:2px 7px;font-size:10.5px;color:#fda4af;" onclick="deleteBoatDiverAlloc(${Number(al.id)})">🗑️</button>
                              </td>
                            </tr>
                          `;
                        }).join('')}
                      </tbody>
                    </table>
                  </div>
                `}
              </div>

              <!-- Onboard Extra Dives on this Boat + Date -->
              <div>
                <div style="font-size:11.5px;font-weight:900;color:#fde68a;margin-bottom:5px;">⚡ ${ar ? 'غطسات الإكسترا المضافة على المركب (ترقية ضيوف أون بورد):' : 'Onboard Extra Dives:'} (${(bt.extra_dives || []).length})</div>
                ${!(bt.extra_dives || []).length ? `<div style="font-size:11.5px;color:var(--muted);padding:2px 0;">${ar ? 'لا توجد إكسترا مسجلة على هذا المركب.' : 'No onboard extra dives recorded.'}</div>` : `
                  <div class="res-sheet-wrap">
                    <table class="res-sheet-table" style="min-width:${canSeeCost ? '860px' : '620px'};">
                      <thead>
                        <tr>
                          <th>${ar ? 'الضيف / الغرفة' : 'Guest / Room'}</th>
                          <th>${ar ? 'الفوتشر' : 'Voucher #'}</th>
                          <th>${ar ? 'نوع الإكسترا' : 'Extra Type'}</th>
                          <th>${ar ? 'العدد' : 'Count'}</th>
                          <th>${ar ? 'الغواص المنفذ' : 'Executing Diver'}</th>
                          ${canSeeCost ? '<th>Collected</th><th>EGP Equiv</th><th>Diver 33%</th><th>Status</th>' : '<th>Status</th>'}
                          <th>${ar ? 'إجراء' : 'Actions'}</th>
                        </tr>
                      </thead>
                      <tbody>
                        ${(bt.extra_dives || []).map((ed) => `
                          <tr>
                            <td><b>${esc(ed.guest_name || '—')}</b> ${ed.room_no ? `<span style="color:var(--muted);">(#${esc(ed.room_no)})</span>` : ''}</td>
                            <td class="c-center">${esc(ed.voucher_no || '—')}</td>
                            <td>${esc(ed.extra_activity_type)}</td>
                            <td class="c-center" style="font-weight:900;color:#f472b6;">${fmt(ed.extra_dives_count)}</td>
                            <td><b>${esc(ed.diver_name_ar || ed.diver_code)}</b> <span class="pill" style="font-size:9.5px;">${esc(ed.diver_employment_type || '')}</span></td>
                            ${canSeeCost ? `<td class="c-center">${fmt(ed.collected_amount_orig)} ${esc(ed.collected_currency)}</td><td class="c-num">${fmt(ed.collected_egp_equiv)}</td><td class="c-num pos">${fmt(ed.diver_comm_egp)}</td>` : ''}
                            <td class="c-center"><span class="pill" style="border-color:${ed.pricing_status === 'PRICED_BY_ACCOUNTING' ? '#10b981' : '#f59e0b'};">${esc(ed.pricing_status || 'PENDING_ACCOUNTING')}</span></td>
                            <td class="c-center" style="white-space:nowrap;">
                              <button type="button" class="btn btn-amber" style="padding:2px 7px;font-size:10.5px;" onclick='openExtraDiveModal(${JSON.stringify(dy.date)}, ${JSON.stringify(bt.boat_code)}, ${JSON.stringify(ed)})'>✏️${canSeeCost ? ' Price/Edit' : ''}</button>
                              <button type="button" class="btn" style="padding:2px 7px;font-size:10.5px;color:#fda4af;" onclick="deleteBoatExtraDive(${Number(ed.id)})">🗑️</button>
                            </td>
                          </tr>
                        `).join('')}
                      </tbody>
                    </table>
                  </div>
                `}
              </div>
            </div>
          `).join('')}
        </div>
      </div>
    `).join('')}
  `;
}

async function openDiversDirectoryModal() {
  const ar = STATE.lang === 'ar';
  const modal = document.getElementById('v318OpsModal');
  const title = document.getElementById('v318OpsModalTitle');
  const body = document.getElementById('v318OpsModalBody');
  if (!modal || !body) return;
  title.textContent = ar ? '🤿 دليل الغواصين (معينين بمرتب مقابل فري لانس باليومية)' : '🤿 Divers Directory (Permanent Salaried vs Freelance)';
  body.innerHTML = `<div style="padding:18px;text-align:center;">⏳ Loading divers...</div>`;
  modal.style.display = 'flex';
  const res = await apiGet({ action: 'divers_directory_list' });
  const divers = (res && res.divers) || [];
  const canSeeCost = canViewTripCosts();
  if (STATE.ws) STATE.ws.divers_directory = divers;

  body.innerHTML = `
    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:10px;">
      <div style="font-size:12px;color:var(--muted);">
        ${ar ? 'يمكن للتشغيل أو المحاسبة إضافة غواص جديد أو تعديل حالته بين معين (بمرتب · حد ٤ إنترو أو ٢ دبل يومياً) أو فري لانس (عمولة من الإنترو الـ ١).' : 'Add or edit divers cleanly between PERMANENT (4 free intro units/day, comm starts 5th) and FREELANCE (comm starts 1st intro).'}
      </div>
      <button type="button" class="btn btn-emerald" onclick="openEditDiverModal('')">➕ ${ar ? 'إضافة غواص جديد' : 'Add New Diver'}</button>
    </div>
    <div class="res-sheet-wrap" style="max-height:520px;">
      <table class="res-sheet-table" style="min-width:660px;">
        <thead>
          <tr>
            <th>Code</th><th>${ar ? 'الاسم' : 'Diver Name'}</th><th>${ar ? 'التصنيف' : 'Employment Type'}</th>
            <th>Quota/Day</th>
            ${canSeeCost ? '<th>Daily Wage</th><th>Intro Rate</th><th>Extra %</th>' : ''}
            <th>${ar ? 'الفرع' : 'Branch'}</th><th>${ar ? 'تعديل' : 'Edit'}</th>
          </tr>
        </thead>
        <tbody>
          ${divers.map((d) => {
            const isFree = String(d.employment_type || '').toUpperCase() === 'FREELANCE';
            return `
              <tr>
                <td><code>${esc(d.diver_code)}</code></td>
                <td><b>${esc(d.name_ar)}</b><div style="font-size:10.5px;color:var(--muted);">${esc(d.name_en)}</div></td>
                <td class="c-center"><span class="pill" style="border-color:${isFree ? '#f59e0b' : '#10b981'};color:${isFree ? '#fde68a' : '#6ee7b7'};">${esc(d.employment_type)}</span></td>
                <td class="c-center">${fmt(d.daily_free_intro_quota)}</td>
                ${canSeeCost ? `<td class="c-num">${fmt(d.daily_wage_egp)}</td><td class="c-num">${fmt(d.intro_comm_rate_egp)}</td><td class="c-center">${Math.round(Number(d.extra_dive_comm_pct || 0.33) * 100)}%</td>` : ''}
                <td class="c-center">${esc(d.branch_code || 'ALL')}</td>
                <td class="c-center"><button type="button" class="btn btn-primary" style="padding:3px 9px;font-size:11px;" onclick="openEditDiverModal('${esc(d.diver_code)}')">✏️ ${ar ? 'تعديل' : 'Edit'}</button></td>
              </tr>
            `;
          }).join('')}
        </tbody>
      </table>
    </div>
  `;
}

function openEditDiverModal(diverCode = '') {
  const ar = STATE.lang === 'ar';
  const divers = (STATE.boatOpsBoard && STATE.boatOpsBoard.divers) || (STATE.ws && STATE.ws.divers_directory) || [];
  const d = divers.find((x) => String(x.diver_code) === String(diverCode)) || null;
  const canSeeCost = canViewTripCosts();
  const modal = document.getElementById('v318OpsModal');
  const title = document.getElementById('v318OpsModalTitle');
  const body = document.getElementById('v318OpsModalBody');
  if (!modal || !body) return;
  title.textContent = d ? (ar ? `✏️ تعديل بيانات الغواص: ${d.name_ar}` : `✏️ Edit Diver: ${d.name_en}`) : (ar ? '➕ إضافة غواص جديد' : '➕ Add New Diver');
  modal.style.display = 'flex';
  body.innerHTML = `
    <form onsubmit="submitDiverProfileForm(event)" class="grid grid-2" style="gap:10px;">
      <div>
        <label>Diver Code</label>
        <input type="text" id="dvCode" value="${esc(d ? d.diver_code : '')}" ${d ? 'readonly' : ''} placeholder="${ar ? 'اختياري عند الإضافة' : 'Optional on create'}">
      </div>
      <div>
        <label>${ar ? 'نوع التعاقد (معين بمرتب / فري لانس)' : 'Employment Type'}</label>
        <select id="dvEmpType" onchange="const q=document.getElementById('dvQuota');if(q)q.value=(this.value==='FREELANCE'?'0':'4');">
          <option value="PERMANENT" ${!d || d.employment_type === 'PERMANENT' ? 'selected' : ''}>🟢 PERMANENT — ${ar ? 'معين بمرتب (٤ إنترو أو ٢ دبل مشمولة، والعمولة من الإنترو الـ ٥)' : 'Salaried (4 intro quota/day, comm starts 5th)'}</option>
          <option value="FREELANCE" ${d && d.employment_type === 'FREELANCE' ? 'selected' : ''}>🟠 FREELANCE — ${ar ? 'فري لانس (العمولة من أول إنترو + يومية)' : 'Freelance (comm starts 1st intro)'}</option>
        </select>
      </div>
      <div>
        <label>${ar ? 'الاسم بالعربية *' : 'Arabic Name *'}</label>
        <input type="text" id="dvNameAr" required value="${esc(d ? d.name_ar : '')}" placeholder="مثال: ك/ خالد غطاس">
      </div>
      <div>
        <label>${ar ? 'الاسم بالإنجليزية' : 'English Name'}</label>
        <input type="text" id="dvNameEn" value="${esc(d ? d.name_en : '')}" placeholder="Capt. Khaled">
      </div>
      <div>
        <label>${ar ? 'الحد اليومي للإنترو بدون عمولة (4 للدائم / 0 للفري لانس)' : 'Daily Free Intro Quota (4 Permanent / 0 Freelance)'}</label>
        <input type="number" id="dvQuota" min="0" max="12" value="${Number(d ? d.daily_free_intro_quota : 4)}">
      </div>
      <div>
        <label>${ar ? 'الفرع / النطاق' : 'Branch'}</label>
        <select id="dvBranch">
          <option value="ALL" ${!d || d.branch_code === 'ALL' ? 'selected' : ''}>ALL</option>
          <option value="JETTY" ${d && d.branch_code === 'JETTY' ? 'selected' : ''}>JETTY</option>
          <option value="CYRENE" ${d && d.branch_code === 'CYRENE' ? 'selected' : ''}>CYRENE</option>
          <option value="DREAMS" ${d && d.branch_code === 'DREAMS' ? 'selected' : ''}>DREAMS</option>
        </select>
      </div>
      ${canSeeCost ? `
        <div><label>Daily Boat Wage (EGP)</label><input type="number" id="dvWage" step="10" min="0" value="${Number(d ? d.daily_wage_egp : 0)}"></div>
        <div><label>Intro Comm Rate / Unit (EGP)</label><input type="number" id="dvIntroRate" step="5" min="0" value="${Number(d ? d.intro_comm_rate_egp : 100)}"></div>
        <div><label>Extra Dive Comm Share (0.33 = 33%)</label><input type="number" id="dvExtraPct" step="0.01" min="0" max="1" value="${Number(d ? d.extra_dive_comm_pct : 0.33)}"></div>
      ` : ''}
      <div style="grid-column:1/-1;"><label>Notes</label><input type="text" id="dvNotes" value="${esc(d ? d.notes : '')}"></div>
      <div style="grid-column:1/-1;display:flex;gap:8px;justify-content:flex-end;">
        <button type="button" class="btn" onclick="openDiversDirectoryModal()">← ${ar ? 'عودة للدليل' : 'Back'}</button>
        <button type="submit" class="btn btn-emerald">💾 ${ar ? 'حفظ الغواص' : 'Save Diver'}</button>
      </div>
    </form>
  `;
}

async function submitDiverProfileForm(e) {
  e.preventDefault();
  const payload = {
    action: 'save_diver_profile',
    diver_code: document.getElementById('dvCode').value.trim(),
    employment_type: document.getElementById('dvEmpType').value,
    name_ar: document.getElementById('dvNameAr').value.trim(),
    name_en: document.getElementById('dvNameEn').value.trim(),
    daily_free_intro_quota: Number(document.getElementById('dvQuota').value || 0),
    branch_code: document.getElementById('dvBranch').value,
    notes: document.getElementById('dvNotes').value.trim()
  };
  if (canViewTripCosts()) {
    payload.daily_wage_egp = Number((document.getElementById('dvWage') && document.getElementById('dvWage').value) || 0);
    payload.intro_comm_rate_egp = Number((document.getElementById('dvIntroRate') && document.getElementById('dvIntroRate').value) || 100);
    payload.extra_dive_comm_pct = Number((document.getElementById('dvExtraPct') && document.getElementById('dvExtraPct').value) || 0.33);
  }
  const r = await apiPost(payload);
  if (!r || !r.ok) {
    alert((r && r.error) || 'Failed to save diver');
    return;
  }
  if (STATE.ws && r.divers) STATE.ws.divers_directory = r.divers;
  showToast(`✅ Saved diver ${r.diver.name_ar} (${r.diver.employment_type})!`);
  await reloadBoatDiversOps();
  await openDiversDirectoryModal();
}

function openAllocateDiverModal(dateIso, boatCode, allocObj = null) {
  const ar = STATE.lang === 'ar';
  const divers = (STATE.boatOpsBoard && STATE.boatOpsBoard.divers) || (STATE.ws && STATE.ws.divers_directory) || [];
  const boats = (STATE.boatOpsBoard && STATE.boatOpsBoard.available_boats) || ['OCEANO', 'OMAR 4', 'NIZAR', 'SOHS', 'SPEEDBOAT', 'ZODIAC'];
  const canSeeCost = canViewTripCosts();
  const modal = document.getElementById('v318OpsModal');
  const title = document.getElementById('v318OpsModalTitle');
  const body = document.getElementById('v318OpsModalBody');
  if (!modal || !body) return;
  title.textContent = allocObj
    ? (ar ? `✏️ تعديل توزيع غواص (${boatCode} · ${dateIso})` : `✏️ Edit Diver Allocation (${boatCode} · ${dateIso})`)
    : (ar ? `➕ توزيع غواص على مركب / لانش` : `➕ Allocate Diver to Boat / Speedboat`);
  modal.style.display = 'flex';
  const curBoat = (allocObj && allocObj.boat_code) || boatCode || 'OCEANO';

  body.innerHTML = `
    <form onsubmit="submitBoatDiverAllocForm(event)" class="grid grid-2" style="gap:10px;">
      <input type="hidden" id="alId" value="${allocObj ? Number(allocObj.id) : 0}">
      <div>
        <label>📅 ${ar ? 'التاريخ' : 'Trip Date'}</label>
        <input type="date" id="alDate" required value="${esc((allocObj && allocObj.trip_date) || dateIso || '2026-11-01')}">
      </div>
      <div>
        <label>🛥️ ${ar ? 'المركب / الزودياك / اللنش' : 'Boat / Zodiac / Speedboat'}</label>
        <input type="text" id="alBoat" list="alBoatOpts" required value="${esc(curBoat)}">
        <datalist id="alBoatOpts">${boats.map((b) => `<option value="${esc(b)}">`).join('')}</datalist>
      </div>
      <div style="grid-column:1/-1;">
        <div style="display:flex;justify-content:space-between;align-items:center;">
          <label>🤿 ${ar ? 'الغواص (دائم بمرتب أو فري لانس)' : 'Select Diver (Permanent or Freelance)'}</label>
          <button type="button" class="btn" style="padding:2px 8px;font-size:10.5px;" onclick="openEditDiverModal('')">➕ ${ar ? 'إضافة / تعديل غواص' : 'Add/Edit Diver'}</button>
        </div>
        <select id="alDiver" required>
          ${divers.map((d) => `<option value="${esc(d.diver_code)}" ${allocObj && allocObj.diver_code === d.diver_code ? 'selected' : ''}>${d.employment_type === 'FREELANCE' ? '🟠 فري لانس' : '🟢 معين بمرتب'} — ${esc(d.name_ar)} (${esc(d.name_en)})</option>`).join('')}
        </select>
      </div>
      <div><label>🏊 Snk Guided PAX</label><input type="number" id="alSnk" min="0" value="${Number(allocObj ? allocObj.snk_guided_pax : 0)}"></div>
      <div><label>🤿 1-Intro Guests</label><input type="number" id="alInt1" min="0" value="${Number(allocObj ? allocObj.intro1_executed : 0)}"></div>
      <div><label>🤿🤿 2-Intro Guests (=2 units each)</label><input type="number" id="alInt2" min="0" value="${Number(allocObj ? allocObj.intro2_executed : 0)}"></div>
      <div><label>🏅 Cert Dives</label><input type="number" id="alCert" min="0" value="${Number(allocObj ? allocObj.cert_dives_executed : 0)}"></div>
      ${canSeeCost ? `
        <div><label>Other Adj (EGP)</label><input type="number" id="alAdj" step="10" value="${Number(allocObj ? allocObj.other_adj_egp : 0)}"></div>
        <div><label>Paid (EGP)</label><input type="number" id="alPaid" step="10" min="0" value="${Number(allocObj ? allocObj.paid_egp : 0)}"></div>
      ` : ''}
      <div style="grid-column:1/-1;"><label>📝 Notes</label><input type="text" id="alNotes" value="${esc(allocObj ? allocObj.notes : '')}"></div>
      <div style="grid-column:1/-1;display:flex;gap:8px;justify-content:flex-end;">
        <button type="button" class="btn" onclick="document.getElementById('v318OpsModal').style.display='none'">Cancel</button>
        <button type="submit" class="btn btn-emerald">💾 ${ar ? 'حفظ التوزيع على المركب' : 'Save Diver Allocation'}</button>
      </div>
    </form>
  `;
}

async function submitBoatDiverAllocForm(e) {
  e.preventDefault();
  const payload = {
    action: 'save_boat_diver_allocation',
    id: Number(document.getElementById('alId').value || 0),
    trip_date: document.getElementById('alDate').value,
    boat_code: document.getElementById('alBoat').value.trim(),
    diver_code: document.getElementById('alDiver').value,
    snk_guided_pax: Number(document.getElementById('alSnk').value || 0),
    intro1_executed: Number(document.getElementById('alInt1').value || 0),
    intro2_executed: Number(document.getElementById('alInt2').value || 0),
    cert_dives_executed: Number(document.getElementById('alCert').value || 0),
    notes: document.getElementById('alNotes').value.trim()
  };
  if (canViewTripCosts()) {
    payload.other_adj_egp = Number((document.getElementById('alAdj') && document.getElementById('alAdj').value) || 0);
    payload.paid_egp = Number((document.getElementById('alPaid') && document.getElementById('alPaid').value) || 0);
  }
  const r = await apiPost(payload);
  if (!r || !r.ok) {
    alert((r && r.error) || 'Failed to save allocation');
    return;
  }
  document.getElementById('v318OpsModal').style.display = 'none';
  showToast(`✅ Allocated ${r.allocation.diver_name_ar} to ${r.allocation.boat_code} (${r.allocation.total_intro_units} Intro Units)!`);
  await reloadBoatDiversOps({ horizon: 'day', date: payload.trip_date });
}

async function deleteBoatDiverAlloc(id) {
  if (!confirm('Remove this diver allocation?')) return;
  const r = await apiPost({ action: 'delete_boat_diver_allocation', id });
  if (r && r.ok) {
    showToast('Deleted diver allocation.');
    await reloadBoatDiversOps();
  }
}

function openExtraDiveModal(dateIso, boatCode, extraObj = null) {
  const ar = STATE.lang === 'ar';
  const divers = (STATE.boatOpsBoard && STATE.boatOpsBoard.divers) || (STATE.ws && STATE.ws.divers_directory) || [];
  const boats = (STATE.boatOpsBoard && STATE.boatOpsBoard.available_boats) || ['OCEANO', 'OMAR 4', 'NIZAR', 'SOHS', 'SPEEDBOAT', 'ZODIAC'];
  const canSeeCost = canViewTripCosts();
  const modal = document.getElementById('v318OpsModal');
  const title = document.getElementById('v318OpsModalTitle');
  const body = document.getElementById('v318OpsModalBody');
  if (!modal || !body) return;
  title.textContent = ar
    ? (canSeeCost ? '⚡ تسجيل / تسعير غطسة إكسترا أون بورد (محاسبة + تشغيل)' : '⚡ تسجيل / تعديل عدد غطسات الإكسترا والغواص المنفذ')
    : (canSeeCost ? '⚡ Log / Price Onboard Extra Dive' : '⚡ Log / Edit Onboard Extra Dive (Count & Diver)');
  modal.style.display = 'flex';
  const curBoat = (extraObj && extraObj.boat_code) || boatCode || 'OCEANO';

  body.innerHTML = `
    <form onsubmit="submitBoatExtraDiveForm(event)" class="grid grid-2" style="gap:10px;">
      <input type="hidden" id="edId" value="${extraObj ? Number(extraObj.id) : 0}">
      <div><label>📅 Date</label><input type="date" id="edDate" required value="${esc((extraObj && extraObj.trip_date) || dateIso || '2026-11-01')}"></div>
      <div>
        <label>🛥️ Boat</label>
        <input type="text" id="edBoat" list="edBoatOpts" required value="${esc(curBoat)}">
        <datalist id="edBoatOpts">${boats.map((b) => `<option value="${esc(b)}">`).join('')}</datalist>
      </div>
      <div><label>🎫 Voucher #</label><input type="text" id="edVou" value="${esc(extraObj ? extraObj.voucher_no : '')}" placeholder="1141"></div>
      <div><label>👤 Guest Name</label><input type="text" id="edGuest" value="${esc(extraObj ? extraObj.guest_name : '')}" placeholder="Room Guest"></div>
      <div><label>🏨 Hotel</label><input type="text" id="edHotel" value="${esc(extraObj ? extraObj.hotel_name : '')}"></div>
      <div><label>🚪 Room #</label><input type="text" id="edRoom" value="${esc(extraObj ? extraObj.room_no : '')}"></div>
      <div>
        <label>⚡ Extra Activity Type</label>
        <select id="edType">
          <option value="EXTRA_1_INTRO" ${!extraObj || extraObj.extra_activity_type === 'EXTRA_1_INTRO' ? 'selected' : ''}>🤿 Extra 1-Intro Dive (Onboard Upgrade)</option>
          <option value="EXTRA_2_INTRO" ${extraObj && extraObj.extra_activity_type === 'EXTRA_2_INTRO' ? 'selected' : ''}>🤿🤿 Extra 2-Intro Dives</option>
          <option value="EXTRA_CERT_DIVE" ${extraObj && extraObj.extra_activity_type === 'EXTRA_CERT_DIVE' ? 'selected' : ''}>🏅 Extra Certified Dive</option>
        </select>
      </div>
      <div><label>🔢 Extra Dives Count *</label><input type="number" id="edCount" min="1" max="30" required value="${Number(extraObj ? extraObj.extra_dives_count : 1)}"></div>
      <div style="grid-column:1/-1;">
        <label>🤿 ${ar ? 'الغواص الذي نفذ الإكسترا *' : 'Executing Diver *'}</label>
        <select id="edDiver" required>
          ${divers.map((d) => `<option value="${esc(d.diver_code)}" ${extraObj && extraObj.diver_code === d.diver_code ? 'selected' : ''}>${d.employment_type === 'FREELANCE' ? '🟠 فري لانس' : '🟢 معين بمرتب'} — ${esc(d.name_ar)} (${esc(d.name_en)})</option>`).join('')}
        </select>
      </div>
      ${canSeeCost ? `
        <div style="grid-column:1/-1;padding:9px;border-radius:9px;background:rgba(16,185,129,0.09);border:1px solid rgba(16,185,129,0.35);display:grid;grid-template-columns:1fr 1fr 1fr;gap:8px;">
          <div>
            <label>💵 Collected Price (Accounting Only)</label>
            <input type="number" step="0.5" min="0" id="edPriceOrig" value="${Number((extraObj && extraObj.collected_amount_orig) || 0)}">
          </div>
          <div>
            <label>Currency</label>
            <select id="edCurr">
              <option value="EUR" ${!extraObj || extraObj.collected_currency === 'EUR' ? 'selected' : ''}>EUR</option>
              <option value="USD" ${extraObj && extraObj.collected_currency === 'USD' ? 'selected' : ''}>USD</option>
              <option value="GBP" ${extraObj && extraObj.collected_currency === 'GBP' ? 'selected' : ''}>GBP</option>
              <option value="EGP" ${extraObj && extraObj.collected_currency === 'EGP' ? 'selected' : ''}>EGP</option>
            </select>
          </div>
          <div>
            <label>Collected By</label>
            <select id="edCollector">
              <option value="BOAT_CAPTAIN_GUIDE">🛥️ Boat Captain / Guide</option>
              <option value="SAFE_JETTY">⚓ Jetty Cashier Safe</option>
              <option value="SAFE_CYRENE">🏦 Cyrene Main Safe</option>
            </select>
          </div>
        </div>
      ` : ''}
      <div style="grid-column:1/-1;"><label>📝 Notes</label><input type="text" id="edNotes" value="${esc(extraObj ? extraObj.notes : '')}"></div>
      <div style="grid-column:1/-1;display:flex;gap:8px;justify-content:flex-end;">
        <button type="button" class="btn" onclick="document.getElementById('v318OpsModal').style.display='none'">Cancel</button>
        <button type="submit" class="btn btn-amber">💾 ${ar ? 'حفظ غطسة الإكسترا' : 'Save Extra Dive'}</button>
      </div>
    </form>
  `;
}

async function submitBoatExtraDiveForm(e) {
  e.preventDefault();
  const payload = {
    action: 'save_boat_extra_dive',
    id: Number(document.getElementById('edId').value || 0),
    trip_date: document.getElementById('edDate').value,
    boat_code: document.getElementById('edBoat').value.trim(),
    voucher_no: document.getElementById('edVou').value.trim(),
    guest_name: document.getElementById('edGuest').value.trim(),
    hotel_name: document.getElementById('edHotel').value.trim(),
    room_no: document.getElementById('edRoom').value.trim(),
    extra_activity_type: document.getElementById('edType').value,
    extra_dives_count: Number(document.getElementById('edCount').value || 1),
    diver_code: document.getElementById('edDiver').value,
    notes: document.getElementById('edNotes').value.trim()
  };
  if (canViewTripCosts() && document.getElementById('edPriceOrig')) {
    payload.collected_amount_orig = Number(document.getElementById('edPriceOrig').value || 0);
    payload.collected_currency = document.getElementById('edCurr').value;
    payload.payment_collector = document.getElementById('edCollector').value;
  }
  const r = await apiPost(payload);
  if (!r || !r.ok) {
    alert((r && r.error) || 'Failed to save extra dive');
    return;
  }
  document.getElementById('v318OpsModal').style.display = 'none';
  showToast(`⚡ Saved ${r.extra_dive.extra_dives_count} Extra Dive(s) on ${r.extra_dive.boat_code} (${r.extra_dive.diver_name_ar})!`);
  await reloadBoatDiversOps({ horizon: 'day', date: payload.trip_date });
}

async function deleteBoatExtraDive(id) {
  if (!confirm('Delete this onboard extra dive entry?')) return;
  const r = await apiPost({ action: 'delete_boat_extra_dive', id });
  if (r && r.ok) {
    showToast('Deleted extra dive entry.');
    await reloadBoatDiversOps();
  }
}

function renderDiverCommissionsLedgersTab(ar) {
  if (!canViewTripCosts()) {
    return `<div class="card" style="padding:24px;color:#fca5a5;">🔒 ${ar ? 'غير مصرح — دفاتر عمولات الغواصين للملاك والمدير العام والإدارة المالية فقط.' : 'Restricted to Owners, General Manager, Chief Accountant, and Accounting Manager.'}</div>`;
  }
  if (!STATE.diverLedgersData && !STATE._diverLedgersFetching) {
    STATE._diverLedgersFetching = true;
    apiGet({ action: 'diver_commissions_ledgers', month: STATE.diverLedgersMonth || '2026-11', diver: STATE.diverLedgersDiver || 'ALL' }).then((r) => {
      STATE._diverLedgersFetching = false;
      if (r && r.ok) {
        STATE.diverLedgersData = r;
        if (STATE.activeTab === 'diver_ledgers') renderApp();
      }
    }).catch(() => { STATE._diverLedgersFetching = false; });
    return `<div class="card" style="padding:26px;text-align:center;">⏳ ${ar ? 'جاري تحميل دفاتر عمولات الغواصين المنفصلة...' : 'Loading Separated Permanent & Freelance Diver Commission Ledgers...'}</div>`;
  }
  const data = STATE.diverLedgersData || {};
  const perm = data.permanent_ledger || { rows: [], diver_summary: [], totals: {} };
  const free = data.freelance_ledger || { rows: [], diver_summary: [], totals: {} };
  const pt = perm.totals || {};
  const ft = free.totals || {};
  const curTab = STATE.diverLedgersTab || 'permanent';
  const curMo = STATE.diverLedgersMonth || '2026-11';
  const divers = data.divers || [];
  const csvUrl = `/handlers/erp_api.php?action=export_diver_commissions_csv&tab=${encodeURIComponent(curTab)}&month=${encodeURIComponent(curMo)}`;

  const renderLedgerBlock = (titleTxt, badgeColor, ledObj, ruleNote) => {
    const sumList = ledObj.diver_summary || [];
    const lines = ledObj.rows || [];
    const lt = ledObj.totals || {};
    return `
      <div class="card" style="margin-bottom:14px;border-color:${badgeColor};">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:8px;">
          <div>
            <h3 style="font-size:15.5px;margin-bottom:3px;color:${badgeColor};">${titleTxt}</h3>
            <div style="font-size:11.5px;color:var(--muted);">${ruleNote}</div>
          </div>
          <div style="font-size:12.5px;font-weight:900;color:#fff;">
            ${ar ? 'الإجمالي المستحق:' : 'Total Payable:'} <span style="color:#34d399;">${fmt(lt.gross_payable_egp)} EGP</span> • ${ar ? 'المتبقي:' : 'Rest:'} <span style="color:#fde68a;">${fmt(lt.rest_payable_egp)} EGP</span>
          </div>
        </div>

        <div class="res-sheet-wrap" style="margin-bottom:10px;">
          <table class="res-sheet-table" style="min-width:860px;">
            <thead>
              <tr>
                <th>${ar ? 'الغواص' : 'Diver'}</th><th>${ar ? 'أيام' : 'Days'}</th>
                <th>Total Intro</th><th>Quota</th><th>Paid Intros</th>
                <th>Daily Wage</th><th>Intro Comm</th><th>Cert Comm</th>
                <th>Extra #</th><th>Extra 33% Comm</th>
                <th class="grp-bal">Total Payable</th><th>Paid</th><th>Rest</th>
              </tr>
            </thead>
            <tbody>
              ${!sumList.length ? `<tr><td colspan="13" class="c-center" style="padding:14px;color:var(--muted);">No entries in this period.</td></tr>` : sumList.map((s) => `
                <tr>
                  <td><b>${esc(s.name_ar)}</b><div style="font-size:10px;color:var(--muted);">${esc(s.name_en)}</div></td>
                  <td class="c-center">${fmt(s.days_worked)}</td>
                  <td class="c-center">${fmt(s.total_intro_units)}</td>
                  <td class="c-center">${fmt(s.free_quota_units)}</td>
                  <td class="c-center" style="font-weight:900;color:#fde68a;">${fmt(s.paid_intro_units)}</td>
                  <td class="c-num">${fmt(s.daily_wages_egp)}</td>
                  <td class="c-num pos">${fmt(s.intro_comm_egp)}</td>
                  <td class="c-num">${fmt(s.cert_course_comm_egp)}</td>
                  <td class="c-center">${fmt(s.extra_dives_count)}</td>
                  <td class="c-num pos">${fmt(s.extra_dives_comm_egp)}</td>
                  <td class="c-num" style="font-weight:900;color:#34d399;">${fmt(s.gross_payable_egp)}</td>
                  <td class="c-num">${fmt(s.paid_egp)}</td>
                  <td class="c-num" style="font-weight:900;color:#fda4af;">${fmt(s.rest_payable_egp)}</td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>

        <details open>
          <summary style="cursor:pointer;font-size:12px;font-weight:900;color:#7dd3fc;margin-bottom:6px;">📋 ${ar ? 'تفاصيل التشغيل اليومية لكل مركب وغواص' : 'Itemized Boat-by-Day Diver Commission Lines'} (${lines.length})</summary>
          <div class="res-sheet-wrap" style="max-height:360px;">
            <table class="res-sheet-table" style="min-width:920px;">
              <thead>
                <tr>
                  <th>Date</th><th>Boat</th><th>Diver</th><th>Snk</th><th>1-Int</th><th>2-Int</th><th>Total Int</th><th>Quota</th><th>Paid Int</th>
                  <th>Daily Wage</th><th>Intro Comm</th><th>Extra #</th><th>Extra 33%</th><th>Line Total</th><th>Notes</th>
                </tr>
              </thead>
              <tbody>
                ${lines.map((r) => `
                  <tr>
                    <td><b>${esc(r.trip_date)}</b></td>
                    <td class="c-center"><b>${esc(r.boat_code)}</b></td>
                    <td><b>${esc(r.diver_name_ar)}</b></td>
                    <td class="c-center">${fmt(r.snk_guided_pax)}</td>
                    <td class="c-center">${fmt(r.intro1_executed)}</td>
                    <td class="c-center">${fmt(r.intro2_executed)}</td>
                    <td class="c-center"><b>${fmt(r.total_intro_units)}</b></td>
                    <td class="c-center">${fmt(r.free_intro_quota)}</td>
                    <td class="c-center" style="color:#fde68a;font-weight:900;">${fmt(r.paid_intro_units)}</td>
                    <td class="c-num">${fmt(r.daily_wage_egp)}</td>
                    <td class="c-num pos">${fmt(r.intro_comm_egp)}</td>
                    <td class="c-center">${fmt(r.extra_dives_count)}</td>
                    <td class="c-num pos">${fmt(r.extra_dives_comm_egp)}</td>
                    <td class="c-num" style="font-weight:900;color:#34d399;">${fmt(r.line_total_egp)}</td>
                    <td style="font-size:10.5px;">${esc(r.notes || '—')}</td>
                  </tr>
                `).join('')}
              </tbody>
            </table>
          </div>
        </details>
      </div>
    `;
  };

  return `
    <div class="card" style="margin-bottom:12px;padding:12px;">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:10px;">
        <div>
          <h3 style="font-size:16px;color:#6ee7b7;margin-bottom:3px;">🤿📒 ${ar ? 'دفاتر عمولات الغواصين المنفصلة (المعينين الدائمين مقابل الفري لانس)' : 'Separated Diver Commission Ledgers (Permanent Salaried vs Freelance)'}</h3>
          <div style="font-size:12px;color:var(--muted);">${ar ? 'دفتر مستقل لعمولات المعينين (بعد الـ ٤ إنترو المجانية يومياً) ودفتر مستقل للفري لانس (من الإنترو الأول + اليومية) + ٣٣٪ غطسات الإكسترا.' : 'Strictly separated Sheet1 (Permanent Salaried — commission from 5th intro unit) & Sheet2 (Freelance — commission from 1st intro + daily boat wage) + 33% Extra Dive Commission.'}</div>
        </div>
        <div style="display:flex;gap:7px;flex-wrap:wrap;">
          <select style="width:auto;" onchange="reloadDiverCommissionsLedgers({month:this.value})">
            <option value="ALL" ${curMo === 'ALL' ? 'selected' : ''}>All Months</option>
            <option value="2026-11" ${curMo === '2026-11' ? 'selected' : ''}>2026-11 (Nov)</option>
            <option value="2026-12" ${curMo === '2026-12' ? 'selected' : ''}>2026-12 (Dec)</option>
            <option value="2026-10" ${curMo === '2026-10' ? 'selected' : ''}>2026-10 (Oct)</option>
          </select>
          <select style="width:auto;" onchange="reloadDiverCommissionsLedgers({diver:this.value})">
            <option value="ALL">${ar ? 'كل الغواصين' : 'All Divers'}</option>
            ${divers.map((d) => `<option value="${esc(d.diver_code)}" ${STATE.diverLedgersDiver === d.diver_code ? 'selected' : ''}>${esc(d.name_ar)} (${esc(d.employment_type)})</option>`).join('')}
          </select>
          <a class="btn btn-emerald" href="${esc(csvUrl)}">📥 CSV</a>
        </div>
      </div>

      <div style="display:flex;gap:8px;flex-wrap:wrap;">
        <button type="button" class="btn ${curTab === 'permanent' ? 'btn-emerald' : ''}" onclick="STATE.diverLedgersTab='permanent';renderApp();">🟢 ${ar ? 'دفتر الغواصين الدائمين (بمرتب)' : 'Permanent Salaried Ledger'} (${fmt(pt.gross_payable_egp)} LE)</button>
        <button type="button" class="btn ${curTab === 'freelance' ? 'btn-amber' : ''}" onclick="STATE.diverLedgersTab='freelance';renderApp();">🟠 ${ar ? 'دفتر الغواصين الفري لانس' : 'Freelance Divers Ledger'} (${fmt(ft.gross_payable_egp)} LE)</button>
        <button type="button" class="btn ${curTab === 'both' ? 'btn-primary' : ''}" onclick="STATE.diverLedgersTab='both';renderApp();">📊 ${ar ? 'عرض الدفترين معاً' : 'Side-by-Side Both Ledgers'}</button>
      </div>
    </div>

    ${curTab !== 'freelance' ? renderLedgerBlock(
      ar ? '🟢 دفتر عمولات الغواصين المعينين الدائمين (Sheet1 — بحد ٤ إنترو أو ٢ دبل مشمولة بالمرتب يومياً والعمولة من الخامس)' : '🟢 Permanent Salaried Divers Commission Ledger (Commission Starts From 5th Intro Unit)',
      '#10b981',
      perm,
      ar ? 'المعادلة: Paid Intros = MAX(0, Total Intro Units − 4) × 100 ج.م + 33% من غطسات الإكسترا.' : 'Formula: Paid Intros = MAX(0, Total Intro Units − 4) × Rate + 33% Onboard Extra Dives.'
    ) : ''}

    ${curTab !== 'permanent' ? renderLedgerBlock(
      ar ? '🟠 دفتر يوميات وعمولات الغواصين الفري لانس (Sheet2 — العمولة تبدأ من أول إنترو + اليومية)' : '🟠 Freelance Divers Commission & Daily Wage Ledger (Commission Starts From 1st Intro)',
      '#f59e0b',
      free,
      ar ? 'المعادلة: اليومية (1000/1200 ج.م) + كل إنترو من الإنترو الأول (100 ج.م) + 33% من غطسات الإكسترا.' : 'Formula: Daily Boat Wage + All Intro Units from #1 × Rate + 33% Onboard Extra Dives.'
    ) : ''}
  `;
}

function renderGearAssets(ar) {
  const assets = (STATE.ws && STATE.ws.gear_assets) || [];
  return `
    <div class="card">
      <h3 style="font-size:14px;margin-bottom:10px;">🤿 Serialized Dive Gear & Fixed Assets Register (جرد أصول 2026 — ${assets.length} Items)</h3>
      <div class="table-wrap">
        <table>
          <thead><tr><th>S.C Tag #</th><th>Branch</th><th>Category</th><th>Qty</th><th>Brand / Model</th><th>Size / Serial</th><th>Status</th></tr></thead>
          <tbody>
            ${assets.map((a) => `
              <tr>
                <td><b>${esc(a.sc_tag)}</b></td><td>${esc(a.location_branch)}</td><td>${esc(a.item_category)}</td>
                <td class="num">${fmt(a.qty)}</td><td>${esc(a.brand_description)}</td><td>${esc(a.serial_or_size)}</td>
                <td><span class="pill">${esc(a.status)}</span></td>
              </tr>
            `).join('')}
          </tbody>
        </table>
      </div>
    </div>
  `;
}

async function reloadOnlineSalesHub(month = null, hub = null) {
  if (month !== null) STATE.onlineHubMonth = month;
  if (hub !== null) STATE.onlineHubFilter = hub;
  const res = await apiGet({
    action: 'online_sales_hub',
    month: STATE.onlineHubMonth || 'ALL',
    hub: STATE.onlineHubFilter || 'ALL'
  });
  if (res && res.ok) {
    STATE.onlineSalesHub = res;
  }
  renderApp();
}

function populateOnlineSaleModalLists() {
  const ws = STATE.ws || {};
  const catalog = ws.catalog || [];
  const hotels = ws.hotels || [];
  const prodSel = document.getElementById('osmProdSelect');
  if (prodSel) {
    prodSel.innerHTML = `<option value="">— Custom / Select Catalog Trip —</option>`
      + catalog.map((c) => `<option value="${esc(c.code)}" data-eur="${Number(c.price_eur || 0)}" data-name="${esc(c.name_en)}">${esc(c.name_en)} (€${fmt(c.price_eur, 0)})</option>`).join('');
  }
  const hDl = document.getElementById('osmHotelsDatalist');
  if (hDl) {
    hDl.innerHTML = `<option value="Online Direct"></option>`
      + hotels.map((h) => `<option value="${esc(h.name_en)}"></option>`).join('');
  }
}

function onOnlineSaleCatalogChange() {
  const sel = document.getElementById('osmProdSelect');
  if (!sel) return;
  const opt = sel.selectedOptions && sel.selectedOptions[0];
  if (!opt || !opt.value) return;
  const nm = opt.getAttribute('data-name') || '';
  const unitEur = Number(opt.getAttribute('data-eur') || 0);
  if (nm) document.getElementById('osmTripName').value = nm;
  if (unitEur > 0) {
    const adl = Math.max(1, Number(document.getElementById('osmAdults').value || 1));
    const chd = Math.max(0, Number(document.getElementById('osmChildren').value || 0));
    const totEur = Math.round((adl * unitEur + chd * unitEur * 0.5) * 100) / 100;
    document.getElementById('osmCurr').value = 'EUR';
    document.getElementById('osmTotalAmt').value = String(totEur);
    if (document.getElementById('osmFullPaidChk').checked) {
      document.getElementById('osmPaidCurr').value = 'EUR';
      document.getElementById('osmPaidAmt').value = String(totEur);
    }
    recalcOnlineSalePreview();
  }
}

function recalcOnlineSalePreview() {
  const hub = STATE.onlineSalesHub || {};
  const fx = hub.fx_rates || { EUR: 57, USD: 50, GBP: 65, EGP: 1 };
  const totAmt = Math.max(0, Number(document.getElementById('osmTotalAmt').value || 0));
  const totCurr = document.getElementById('osmCurr').value || 'EUR';
  const paidAmt = Math.max(0, Number(document.getElementById('osmPaidAmt').value || 0));
  const paidCurr = document.getElementById('osmPaidCurr').value || totCurr;
  const totEgp = Math.round(totAmt * Number(fx[totCurr] || 57));
  const paidEgp = Math.min(totEgp, Math.round(paidAmt * Number(fx[paidCurr] || 57)));
  const restEgp = Math.max(0, totEgp - paidEgp);
  const restEur = Math.round((restEgp / Number(fx.EUR || 57)) * 10) / 10;
  const prv = document.getElementById('osmRestPreview');
  if (prv) {
    prv.innerHTML = restEgp <= 1
      ? `✅ Total: ${fmt(totEgp)} EGP • Paid in Full (0 REST)`
      : `⚡ Total: ${fmt(totEgp)} EGP • Paid: ${fmt(paidEgp)} EGP • Open REST: €${fmt(restEur, 1)} (${fmt(restEgp)} EGP)`;
  }
}

function openOnlineSaleModal(presetHub = 'WEBSITE_DIRECT') {
  populateOnlineSaleModalLists();
  const ar = STATE.lang === 'ar';
  document.getElementById('osmTitle').textContent = ar
    ? '🌐 تسجيل بيعة أونلاين مؤكدة تحت البائع الموحد (WEBSITE)'
    : '🌐 Register Confirmed Online Hub Sale (Seller: WEBSITE)';
  document.getElementById('osmEventId').value = '';
  document.getElementById('osmVoucherNo').value = '';
  document.getElementById('osmHub').value = presetHub || 'WEBSITE_DIRECT';
  document.getElementById('osmDate').value = new Date().toISOString().slice(0, 10);
  document.getElementById('osmGuestName').value = '';
  document.getElementById('osmPhone').value = '';
  document.getElementById('osmEmail').value = '';
  document.getElementById('osmLang').value = 'en';
  document.getElementById('osmProdSelect').value = '';
  document.getElementById('osmTripName').value = 'Ras Mohammed & White Island Boat Trip';
  document.getElementById('osmAdults').value = '2';
  document.getElementById('osmChildren').value = '0';
  document.getElementById('osmInfants').value = '0';
  document.getElementById('osmHotel').value = 'Online Direct';
  document.getElementById('osmRoom').value = '';
  document.getElementById('osmCurr').value = 'EUR';
  document.getElementById('osmTotalAmt').value = '90';
  document.getElementById('osmPaidCurr').value = 'EUR';
  document.getElementById('osmPaidAmt').value = '0';
  document.getElementById('osmFullPaidChk').checked = false;
  recalcOnlineSalePreview();
  document.getElementById('onlineSaleModal').style.display = 'flex';
}

function openConfirmLeadByEventId(evId) {
  const hubData = STATE.onlineSalesHub || {};
  const leads = hubData.website_leads || (STATE.ws && STATE.ws.crm_leads) || [];
  const lead = leads.find((x) => String(x.event_id || '') === String(evId || ''));
  if (!lead) {
    openOnlineSaleModal('WEBSITE_DIRECT');
    return;
  }
  populateOnlineSaleModalLists();
  const ar = STATE.lang === 'ar';
  document.getElementById('osmTitle').textContent = ar
    ? `✅ تأكيد حجز / طلب الموقع كبيعة ناجحة (${lead.linked_voucher_no || lead.event_id})`
    : `✅ Confirm Website / Online Lead as Success Sale (${lead.linked_voucher_no || lead.event_id})`;
  document.getElementById('osmEventId').value = String(lead.event_id || '');
  document.getElementById('osmVoucherNo').value = String(lead.linked_voucher_no || '');
  document.getElementById('osmHub').value = String(lead.online_hub_code || lead.online_hub_source || 'WEBSITE_DIRECT');
  document.getElementById('osmDate').value = /^\d{4}-\d{2}-\d{2}$/.test(String(lead.trip_date || '')) ? lead.trip_date : new Date().toISOString().slice(0, 10);
  const rawGuest = String(lead.guest_name || '');
  document.getElementById('osmGuestName').value = rawGuest.startsWith('WhatsApp Visitor') ? '' : rawGuest;
  document.getElementById('osmPhone').value = String(lead.phone || '');
  document.getElementById('osmEmail').value = String(lead.email || '');
  document.getElementById('osmLang').value = String(lead.lang || 'en').toLowerCase();
  document.getElementById('osmProdSelect').value = '';
  document.getElementById('osmTripName').value = String(lead.interest_items || 'Website Booking').replace(/^(?:(?:re|fwd?|aw)\s*:\s*)+/i, '').trim();
  const pCnt = Math.max(1, Number(lead.adults || lead.people || 1));
  document.getElementById('osmAdults').value = String(pCnt);
  document.getElementById('osmChildren').value = String(lead.children || 0);
  document.getElementById('osmInfants').value = String(lead.infants || 0);
  document.getElementById('osmHotel').value = String(lead.hotel || 'Online Direct');
  document.getElementById('osmRoom').value = String(lead.room_no || '');
  const estEur = Number(lead.estimated_eur || 0) > 0 ? Number(lead.estimated_eur) : (45 * pCnt);
  document.getElementById('osmCurr').value = 'EUR';
  document.getElementById('osmTotalAmt').value = String(estEur);
  // Website & email bookings are NOT paid online — default Paid = 0 (100% Open REST due on trip day)!
  document.getElementById('osmPaidCurr').value = 'EUR';
  document.getElementById('osmPaidAmt').value = '0';
  document.getElementById('osmFullPaidChk').checked = false;
  recalcOnlineSalePreview();
  document.getElementById('onlineSaleModal').style.display = 'flex';
}

function openUpdateOnlineVoucherModal(voNo) {
  const hubData = STATE.onlineSalesHub || {};
  const row = (hubData.confirmed_sales || []).find((x) => String(x.voucher_no || '') === String(voNo || ''));
  if (!row) return;
  populateOnlineSaleModalLists();
  const ar = STATE.lang === 'ar';
  document.getElementById('osmTitle').textContent = ar
    ? `✏️ تحديث حجز الأونلاين (${row.voucher_no})`
    : `✏️ Update Online Booking (${row.voucher_no})`;
  document.getElementById('osmEventId').value = '';
  document.getElementById('osmVoucherNo').value = String(row.voucher_no || '');
  document.getElementById('osmHub').value = String(row.online_hub_code || row.online_hub_source || 'WEBSITE_DIRECT');
  document.getElementById('osmDate').value = String(row.trip_date || new Date().toISOString().slice(0, 10));
  document.getElementById('osmGuestName').value = String(row.guest_name || row.divers_names || '');
  document.getElementById('osmPhone').value = String(row.guest_phone || '');
  document.getElementById('osmEmail').value = String(row.guest_email || '');
  document.getElementById('osmLang').value = 'en';
  document.getElementById('osmProdSelect').value = String(row.unified_trip_code || '');
  document.getElementById('osmTripName').value = String(row.trip_name || '');
  document.getElementById('osmAdults').value = String(Math.max(1, Number(row.adults || row.total_pax || 1)));
  document.getElementById('osmChildren').value = String(Number(row.children || 0));
  document.getElementById('osmInfants').value = String(Number(row.infants || 0));
  document.getElementById('osmHotel').value = String(row.hotel_name || 'Online Direct');
  document.getElementById('osmRoom').value = String(row.room_no || '');
  const grossVal = Math.round(Number(row.gross_egp || 0));
  const verifiedPaidVal = Math.round(Number(row.paid_egp || 0));
  document.getElementById('osmCurr').value = 'EGP';
  document.getElementById('osmTotalAmt').value = String(grossVal);
  document.getElementById('osmPaidCurr').value = 'EGP';
  document.getElementById('osmPaidAmt').value = String(verifiedPaidVal);
  document.getElementById('osmFullPaidChk').checked = Boolean(verifiedPaidVal > 0 && verifiedPaidVal >= grossVal - 1 && !row.is_deposit_unverified);
  recalcOnlineSalePreview();
  document.getElementById('onlineSaleModal').style.display = 'flex';
}

async function submitOnlineSaleForm(e) {
  e.preventDefault();
  const evId = document.getElementById('osmEventId').value.trim();
  const voNo = document.getElementById('osmVoucherNo').value.trim();
  const payload = {
    action: evId ? 'confirm_website_lead_sale' : 'register_online_hub_sale',
    event_id: evId,
    voucher_no: voNo,
    online_hub_source: document.getElementById('osmHub').value,
    trip_date: document.getElementById('osmDate').value,
    guest_name: document.getElementById('osmGuestName').value.trim(),
    guest_phone: document.getElementById('osmPhone').value.trim(),
    guest_email: document.getElementById('osmEmail').value.trim(),
    lang: document.getElementById('osmLang').value,
    product_code: document.getElementById('osmProdSelect').value,
    trip_name: document.getElementById('osmTripName').value.trim(),
    adults: Number(document.getElementById('osmAdults').value || 1),
    children: Number(document.getElementById('osmChildren').value || 0),
    infants: Number(document.getElementById('osmInfants').value || 0),
    hotel_name: document.getElementById('osmHotel').value.trim(),
    room_no: document.getElementById('osmRoom').value.trim(),
    currency: document.getElementById('osmCurr').value,
    total_amount: Number(document.getElementById('osmTotalAmt').value || 0),
    paid_currency: document.getElementById('osmPaidCurr').value,
    paid_amount: Number(document.getElementById('osmPaidAmt').value || 0),
    mark_fully_paid: document.getElementById('osmFullPaidChk').checked ? 1 : 0
  };
  const res = await apiPost(payload);
  if (!res || !res.ok) {
    alert((res && res.error) || 'Failed to register online sale');
    return;
  }
  document.getElementById('onlineSaleModal').style.display = 'none';
  STATE.accountsDir = null;
  STATE.activeDossier = null;
  STATE.workbookData = null;
  showToast(`🌐 Confirmed Online Sale ${res.voucher_no} (${fmt(res.gross_egp)} EGP) registered under Seller WEBSITE!`);
  await loadUserData();
}

function renderWebsiteCrm(ar) {
  const hubData = STATE.onlineSalesHub;
  const fallbackLeads = (STATE.ws && STATE.ws.crm_leads) || [];
  const k = (hubData && hubData.kpis) || {
    confirmed_vouchers_count: 0,
    historical_online_count: 0,
    live_confirmed_count: 0,
    total_pax: 0,
    gross_revenue_egp: 0,
    gross_revenue_eur_equiv: 0,
    collected_paid_egp: 0,
    unverified_claimed_egp: 0,
    open_rest_egp: 0,
    net_company_margin_egp: 0,
    pending_leads_count: fallbackLeads.length,
    confirmed_leads_count: 0
  };
  const hubsBreakdown = (hubData && hubData.hubs_breakdown) || [];
  const confirmedSales = (hubData && hubData.confirmed_sales) || [];
  const leads = (hubData && hubData.website_leads) || fallbackLeads;
  const canConfirm = !hubData || hubData.can_confirm_online_sales !== false;
  const canVerifyDep = hasPerm('gl.view_all_ledgers', 'safe.record_tx', 'bi.view_executive');
  const curMonth = STATE.onlineHubMonth || 'ALL';
  const curHub = STATE.onlineHubFilter || 'ALL';
  const subView = STATE.onlineSubView || 'all';

  return `
    <div class="card" style="margin-bottom:14px;background:linear-gradient(135deg,rgba(0,210,255,0.16),rgba(16,185,129,0.13),rgba(11,34,57,0.96));border-color:rgba(0,210,255,0.48);">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
        <div>
          <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
            <span class="award-medal" style="font-size:11.5px;">🌐 ${ar ? 'بائع أونلاين موحد واحد' : 'ONE UNIFIED ONLINE SELLER'}</span>
            <code style="color:var(--cyan);font-weight:900;">@website.online • SELLER: WEBSITE</code>
          </div>
          <h3 style="font-size:17px;margin-top:6px;">
            ${ar ? '🌐 مركز مبيعات الموقع الرسمي وجميع منصات الأونلاين الموحد' : '🌐 Website &amp; All Online Hubs Unified Seller Command Center'}
          </h3>
          <p style="font-size:12px;color:#cbd5e1;margin-top:3px;">
            ${ar
              ? 'أي حجز مؤكد من الموقع (8 لغات) أو الواتساب أو انستجرام/فيسبوك أو جوجل أو تريب أدفايزور أو فياتور أو جيت يور جايد يُسجل تحت بائع واحد موحد (WEBSITE) بدون عمولة مندوب — ولا يُحتسب أي مبلغ مدفوع إلا بإيصال خزينة معتمد من المحاسب.'
              : 'Every confirmed booking on seacollegediveclub.com (8 languages), WhatsApp, Instagram/Facebook, Google Ads, Tripadvisor, Viator &amp; GetYourGuide registers under ONE seller: WEBSITE (0% rep comm — Paid requires verified Accountant Treasury Receipt).'}
          </p>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
          ${canConfirm ? `<button type="button" class="btn btn-emerald" style="padding:10px 16px;font-weight:900;" onclick="openOnlineSaleModal('WEBSITE_DIRECT')">➕ ${ar ? 'تسجيل بيعة أونلاين مؤكدة' : 'Register Confirmed Online Sale'}</button>` : ''}
          ${canConfirm ? `<button type="button" class="btn btn-amber" style="padding:10px 14px;font-weight:900;" onclick="runDeduplicateReservations(true)">🧹 ${ar ? 'دمج التكرارات وتصحيح غير المدفوع' : 'Merge Duplicates &amp; Fix Unpaid REST'}</button>` : ''}
          <button type="button" class="btn" style="padding:10px 14px;font-weight:900;border-color:rgba(0,210,255,0.55);" onclick="STATE.activeTab='omnichannel_crm';renderApp();">🤖 ${ar ? 'منظومة CRM والذكاء الاصطناعي' : 'Omnichannel CRM &amp; AI Hub'}</button>
          <button type="button" class="btn btn-primary" style="padding:10px 14px;font-weight:900;" onclick="openEntityDossier('SALES_REP', 'website.online')">📒 ${ar ? 'كشف حساب مبيعات الأونلاين والرصيد' : 'Online Seller Statement &amp; Balance'}</button>
          <a class="btn" style="padding:10px 13px;font-weight:800;" href="https://seacollegediveclub.com/s/website" target="_blank" rel="noopener">📲 ${ar ? 'كتالوج الأونلاين (/s/website)' : 'Online Brochure (/s/website)'}</a>
        </div>
      </div>
    </div>

    <div class="grid grid-kpi" style="margin-bottom:14px;">
      <div class="card">
        <div class="kpi-label">🎫 ${ar ? 'إجمالي حجوزات الأونلاين المؤكدة' : 'Confirmed Online Bookings'}</div>
        <div class="kpi-val">${fmt(k.confirmed_vouchers_count)}</div>
        <div class="kpi-sub">${fmt(k.total_pax)} PAX • ${fmt(k.live_confirmed_count)} Live + ${fmt(k.historical_online_count)} Audited</div>
      </div>
      <div class="card">
        <div class="kpi-label">💶 ${ar ? 'إجمالي إيرادات بائع الأونلاين (WEBSITE)' : 'Total Online Seller Revenue'}</div>
        <div class="kpi-val pos">${fmt(k.gross_revenue_egp)} EGP</div>
        <div class="kpi-sub">≈ €${fmt(k.gross_revenue_eur_equiv, 0)} EUR Unified</div>
      </div>
      <div class="card">
        <div class="kpi-label">💳 ${ar ? 'المحصل الفعلي المؤكد بالخزينة' : 'Verified Collected &amp; Settled'}</div>
        <div class="kpi-val" style="color:#34d399;">${fmt(k.collected_paid_egp)} EGP</div>
        <div class="kpi-sub">${Number(k.unverified_claimed_egp || 0) > 0.5 ? `<span style="color:#fbbf24;font-weight:800;">⚠️ ${fmt(k.unverified_claimed_egp)} EGP ${ar ? 'بانتظار إيصال محاسب' : 'Pending Receipt'}</span>` : (ar ? 'مؤكد بإيصالات الخزينة / فيزا' : 'Verified Safe + POS')}</div>
      </div>
      <div class="card">
        <div class="kpi-label">⏳ ${ar ? 'متبقي REST للتحصيل عند التنفيذ' : 'Open Uncollected REST'}</div>
        <div class="kpi-val" style="color:${Number(k.open_rest_egp || 0) > 0 ? '#fde68a' : '#94a3b8'};">${fmt(k.open_rest_egp)} EGP</div>
        <div class="kpi-sub">${ar ? 'يُحصل بالسقالة أو الفندق يوم الرحلة' : 'Collect at Jetty / Pickup on Trip Day'}</div>
      </div>
      <div class="card">
        <div class="kpi-label">🏆 ${ar ? 'صافي ربح الشركة المباشر (0% عمولة)' : 'Net Direct Margin (0% Rep Comm)'}</div>
        <div class="kpi-val" style="color:var(--cyan);">${fmt(k.net_company_margin_egp)} EGP</div>
        <div class="kpi-sub">${ar ? 'بعد خصم تكلفة الموردين' : 'After Supplier COGS'}</div>
      </div>
      <div class="card">
        <div class="kpi-label">🔔 ${ar ? 'طلبات الموقع والواتساب للتأكيد' : 'Website &amp; WA Leads'}</div>
        <div class="kpi-val" style="color:#fbbf24;">${fmt(k.pending_leads_count)}</div>
        <div class="kpi-sub">${fmt(k.confirmed_leads_count)} ${ar ? 'تم تأكيدها كبيعة' : 'Confirmed Sales'}</div>
      </div>
    </div>

    ${hubsBreakdown.length ? `
      <div class="card" style="margin-bottom:14px;">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:10px;">
          <b style="font-size:13.5px;">🌍 ${ar ? 'تفصيل منصات الأونلاين (تصب كلها في بائع واحد: WEBSITE)' : 'Online Hubs Breakdown (All Rolled Into One Seller: WEBSITE)'}</b>
          <div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;">
            <select style="width:auto;padding:5px 10px;" onchange="reloadOnlineSalesHub(this.value, null)">
              <option value="ALL" ${curMonth === 'ALL' ? 'selected' : ''}>📅 ${ar ? 'كل الشهور' : 'All Months'}</option>
              <option value="2026-12" ${curMonth === '2026-12' ? 'selected' : ''}>2026-12</option>
              <option value="2026-11" ${curMonth === '2026-11' ? 'selected' : ''}>2026-11</option>
              <option value="2026-10" ${curMonth === '2026-10' ? 'selected' : ''}>2026-10</option>
              <option value="2026-09" ${curMonth === '2026-09' ? 'selected' : ''}>2026-09</option>
              <option value="2026-08" ${curMonth === '2026-08' ? 'selected' : ''}>2026-08</option>
            </select>
            <button type="button" class="btn ${subView === 'all' ? 'btn-primary' : ''}" style="padding:5px 10px;font-size:11.5px;" onclick="STATE.onlineSubView='all';renderApp();">${ar ? 'الكل' : 'All'}</button>
            <button type="button" class="btn ${subView === 'sales' ? 'btn-primary' : ''}" style="padding:5px 10px;font-size:11.5px;" onclick="STATE.onlineSubView='sales';renderApp();">🎫 ${ar ? 'المبيعات المؤكدة' : 'Confirmed Sales'}</button>
            <button type="button" class="btn ${subView === 'leads' ? 'btn-primary' : ''}" style="padding:5px 10px;font-size:11.5px;" onclick="STATE.onlineSubView='leads';renderApp();">💬 ${ar ? 'الطلبات والرسائل' : 'Website &amp; WA Leads'}</button>
          </div>
        </div>
        <div style="display:flex;gap:7px;flex-wrap:wrap;">
          <button type="button" class="btn ${curHub === 'ALL' ? 'btn-primary' : ''}" style="padding:6px 11px;font-size:11.5px;" onclick="reloadOnlineSalesHub(null, 'ALL')">
            🌐 ${ar ? 'كل منصات الأونلاين' : 'All Online Hubs'} (${fmt(k.confirmed_vouchers_count)})
          </button>
          ${hubsBreakdown.map((hb) => `
            <button type="button" class="btn ${curHub === hb.code ? 'btn-primary' : ''}" style="padding:6px 11px;font-size:11.5px;" onclick="reloadOnlineSalesHub(null, '${esc(hb.code)}')">
              ${esc(hb.icon)} ${esc(ar ? hb.short_ar : hb.short_en)}: <b>${fmt(hb.vouchers_count)}</b> (${fmt(hb.gross_revenue_egp)} EGP)
            </button>
          `).join('')}
        </div>
      </div>
    ` : ''}

    ${(subView === 'all' || subView === 'sales') ? `
      <div class="card" style="margin-bottom:14px;">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:10px;">
          <div>
            <h3 style="font-size:14.5px;">✅ ${ar ? `حجوزات ومبيعات الأونلاين المؤكدة المسجلة تحت البائع WEBSITE (${confirmedSales.length})` : `Confirmed Website &amp; Online Hub Sales Registered Under Seller WEBSITE (${confirmedSales.length})`}</h3>
            <p style="font-size:11.5px;color:var(--muted);">${ar ? 'تشمل الحجوزات المؤكدة فقط (حجز واحد لكل عميل بدون تكرار) • المبلغ يبقى في المتبقي REST حتى يتم التحصيل الفعلي وإصدار إيصال خزينة' : 'Deduplicated confirmed online bookings • Unpaid/future trips stay in Open REST until verified with an Accountant Treasury Receipt.'}</p>
          </div>
          ${canConfirm ? `
            <div style="display:flex;gap:6px;flex-wrap:wrap;">
              <button type="button" class="btn btn-emerald" style="padding:6px 11px;font-size:11.5px;" onclick="openOnlineSaleModal('WHATSAPP_ONLINE')">💬 + ${ar ? 'بيعة واتساب' : 'WhatsApp Sale'}</button>
              <button type="button" class="btn btn-emerald" style="padding:6px 11px;font-size:11.5px;" onclick="openOnlineSaleModal('META_INSTAGRAM_FB')">📱 + ${ar ? 'بيعة انستجرام/فيسبوك' : 'IG / FB Sale'}</button>
              <button type="button" class="btn btn-emerald" style="padding:6px 11px;font-size:11.5px;" onclick="openOnlineSaleModal('TRIPADVISOR')">🦉 + ${ar ? 'بيعة تريب أدفايزور / OTA' : 'Tripadvisor / OTA'}</button>
            </div>
          ` : ''}
        </div>
        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>${ar ? 'رقم الفوتشر' : 'Voucher'}</th>
                <th>${ar ? 'التاريخ' : 'Trip Date'}</th>
                <th>${ar ? 'منصة الأونلاين' : 'Online Hub'}</th>
                <th>${ar ? 'العميل وحسابه' : 'Guest &amp; VIP Acc'}</th>
                <th>${ar ? 'الفندق والباص' : 'Hotel &amp; Pickup'}</th>
                <th>${ar ? 'الرحلة والأفراد' : 'Trip &amp; PAX'}</th>
                <th class="num">${ar ? 'الإجمالي' : 'Gross Sale'}</th>
                <th class="num">${ar ? 'المدفوع (بإيصال)' : 'Verified Paid'}</th>
                <th class="num">${ar ? 'المتبقي REST' : 'Open REST'}</th>
                <th>${ar ? 'تحديث' : 'Action'}</th>
              </tr>
            </thead>
            <tbody>
              ${!confirmedSales.length ? `<tr><td colspan="10" style="text-align:center;color:var(--muted);padding:18px;">${ar ? 'لا توجد مبيعات أونلاين في هذا الفلتر حالياً.' : 'No confirmed online sales in this filter yet.'}</td></tr>` : confirmedSales.map((s) => {
                const verPaid = Number(s.paid_egp || 0);
                const unvClaim = Number(s.claimed_unverified_egp || 0);
                const openRest = Number(s.open_rest_egp || 0);
                return `
                <tr>
                  <td><b style="color:var(--cyan);">${esc(s.voucher_no)}</b><div style="font-size:10px;color:var(--muted);">SELLER: WEBSITE</div></td>
                  <td>${esc(s.trip_date)}</td>
                  <td><span class="pill" style="border-color:rgba(0,210,255,0.4);color:#7dd3fc;">${esc(s.online_hub_icon || '🌐')} ${esc(ar ? (s.online_hub_ar || 'أونلاين') : (s.online_hub_en || 'Online'))}</span></td>
                  <td>
                    <b>${esc(s.guest_name || s.divers_names || 'Online Guest')}</b>
                    ${s.guest_phone ? `<div style="font-size:11px;color:var(--muted);">${esc(s.guest_phone)}</div>` : ''}
                    ${s.guest_account_username ? `<div style="font-size:10.5px;color:#34d399;">🎯 @${esc(s.guest_account_username)}</div>` : ''}
                  </td>
                  <td>${esc(s.hotel_name || 'Online Direct')}${s.pickup_time ? `<div style="font-size:10.5px;color:#fde68a;">🚐 ${esc(s.pickup_time)}</div>` : ''}</td>
                  <td style="max-width:210px;overflow:hidden;text-overflow:ellipsis;"><b>${esc(s.trip_name)}</b><div style="font-size:11px;color:var(--muted);">${Number(s.total_pax || 1)} PAX</div></td>
                  <td class="num pos"><b>${fmt(s.gross_egp)} EGP</b><div style="font-size:10.5px;color:var(--muted);">≈ €${fmt(s.gross_eur_equiv, 0)}</div></td>
                  <td class="num" style="color:${verPaid > 0.5 ? '#34d399' : 'var(--muted)'};">
                    ${verPaid > 0.5
                      ? `<b>${fmt(verPaid)} EGP</b>${s.deposit_receipt_no ? `<div style="font-size:10px;color:#6ee7b7;">🧾 #${esc(s.deposit_receipt_no)}</div>` : ''}`
                      : `0 EGP`}
                    ${unvClaim > 0.5 ? `<div style="font-size:10px;color:#fbbf24;font-weight:800;margin-top:2px;">⚠️ ${ar ? `معلن ${fmt(unvClaim)} بدون إيصال` : `Claimed ${fmt(unvClaim)} (No Receipt)`}</div>` : ''}
                  </td>
                  <td class="num" style="color:${openRest > 0.5 ? '#fde68a' : '#94a3b8'};font-weight:900;">${fmt(openRest)} EGP</td>
                  <td>
                    <div style="display:flex;gap:5px;flex-wrap:wrap;">
                      ${unvClaim > 0.5 && canVerifyDep ? `<button type="button" class="btn btn-amber" style="padding:4px 8px;font-size:11px;font-weight:900;" onclick="openVerifyDepositModal(${Number(s.id)})">🧾 ${ar ? 'اعتماد / رفض' : 'Verify / Reject'}</button>` : ''}
                      ${canConfirm ? `<button type="button" class="btn" style="padding:4px 9px;font-size:11px;" onclick="openUpdateOnlineVoucherModal('${esc(s.voucher_no)}')">✏️ ${ar ? 'تعديل' : 'Edit'}</button>` : '—'}
                    </div>
                  </td>
                </tr>
              `;
              }).join('')}
            </tbody>
          </table>
        </div>
      </div>
    ` : ''}

    ${(subView === 'all' || subView === 'leads') ? `
      <div class="card">
        <h3 style="font-size:14px;margin-bottom:6px;">🌐 ${ar ? `سجل رسائل وحجوزات الموقع والـ Check-In ونقرات الواتساب (${leads.length})` : `Live Website Bookings, /check-in Forms &amp; Attributed WhatsApp Clicks (${leads.length})`}</h3>
        <p style="font-size:12px;color:var(--muted);margin-bottom:10px;">${ar ? 'تصل تلقائياً فور قيام أي زائر بالحجز أو الضغط على واتساب في seacollegediveclub.com — اضغط (تأكيد كبيعة ناجحة) لتسجيلها فوراً في التطبيق.' : 'Automatically populated in real time from seacollegediveclub.com — tap Confirm Success Sale on any inquiry to register it under Seller WEBSITE.'}</p>
        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>Time</th>
                <th>Hub / Type</th>
                <th>Lang</th>
                <th>Guest</th>
                <th>Phone / Email</th>
                <th>Interest / Gear</th>
                <th class="num">EUR</th>
                <th>Voucher</th>
                <th>Status / Action</th>
              </tr>
            </thead>
            <tbody>
              ${leads.map((l) => {
                const isConf = Boolean(l.is_confirmed_sale) || String(l.status || '').includes('CONFIRMED') || String(l.linked_voucher_no || '').startsWith('WEB-') || String(l.linked_voucher_no || '').startsWith('ONL-');
                return `
                  <tr>
                    <td>${esc(String(l.received_at || '').slice(0, 16))}</td>
                    <td><span class="pill">${esc((l.online_hub_icon ? l.online_hub_icon + ' ' : '') + (l.online_hub_en || l.lead_type || 'WEBSITE'))}</span></td>
                    <td>${esc(l.lang)}</td>
                    <td><b>${esc(l.guest_name)}</b></td>
                    <td>${esc(l.phone || l.email || '—')}</td>
                    <td style="max-width:230px;overflow:hidden;text-overflow:ellipsis;">${esc(l.interest_items)}</td>
                    <td class="num pos">€${fmt(l.estimated_eur, 2)}</td>
                    <td><b style="color:var(--cyan);">${esc(l.linked_voucher_no || '—')}</b></td>
                    <td>
                      <div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;">
                        <span class="pill" style="border-color:${isConf ? '#10b981' : '#f59e0b'};color:${isConf ? '#34d399' : '#fde68a'};">${esc(l.status || 'NEW')}</span>
                        ${canConfirm ? `<button type="button" class="btn ${isConf ? '' : 'btn-emerald'}" style="padding:4px 9px;font-size:11px;" onclick="openConfirmLeadByEventId('${esc(l.event_id)}')">${isConf ? (ar ? '💳 تحديث الدفع' : '💳 Update Paid') : (ar ? '✅ تأكيد كبيعة ناجحة' : '✅ Confirm Sale')}</button>` : ''}
                      </div>
                    </td>
                  </tr>
                `;
              }).join('')}
            </tbody>
          </table>
        </div>
      </div>
    ` : ''}
  `;
}

async function refreshOmniCrm() {
  const res = await apiGet({
    action: 'omnichannel_crm_workspace',
    stage: STATE.omniFilterStage || 'ALL',
    channel: STATE.omniFilterChannel || 'ALL',
    lang: STATE.omniFilterLang || 'all',
    q: STATE.omniSearch || ''
  });
  if (res && res.ok) {
    STATE.omniCrm = res;
    renderApp();
  }
}

function setOmniStageFilter(st) {
  STATE.omniFilterStage = st;
  refreshOmniCrm();
}

async function changeOmniLeadStage(eventId, newStage) {
  if (newStage === 'Paid') {
    return markOmniLeadPaid(eventId, '');
  }
  const res = await apiPost({ action: 'crm_update_stage', event_id: eventId, stage: newStage });
  if (res && res.ok) {
    showToast((STATE.lang === 'ar' ? '✅ تم تحديث المرحلة إلى: ' : '✅ Stage updated to: ') + newStage);
    await refreshOmniCrm();
  } else {
    showToast('❌ ' + ((res && res.error) || 'Update failed'));
  }
}

async function assignOmniLead(eventId, ownerAgent) {
  const res = await apiPost({ action: 'crm_assign_lead', event_id: eventId, owner_agent: ownerAgent });
  if (res && res.ok) {
    showToast((STATE.lang === 'ar' ? '👤 تم إسناد العميل إلى: ' : '👤 Assigned to: ') + ownerAgent);
    await refreshOmniCrm();
  } else {
    showToast('❌ ' + ((res && res.error) || 'Assign failed'));
  }
}

async function issueOmniVoucher(eventId) {
  const res = await apiPost({ action: 'crm_issue_voucher', event_id: eventId });
  if (res && res.ok) {
    showToast((STATE.lang === 'ar' ? '🎫 تم إصدار وربط الفوتشر: ' : '🎫 Issued & linked voucher: ') + res.voucher_no);
    await refreshOmniCrm();
  } else {
    showToast('❌ ' + ((res && res.error) || 'Voucher creation failed'));
  }
}

async function markOmniLeadPaid(eventId, defaultEur) {
  const promptMsg = STATE.lang === 'ar'
    ? 'أدخل إجمالي المبلغ المحصّل باليورو (Final_Paid_EUR) لإغلاق الصفقة وإرسال إشارة الإعلانات OCT/CAPI:'
    : 'Enter verified Final Paid EUR (€) to settle this booking & sync Google Ads OCT / Meta CAPI:';
  const raw = window.prompt(promptMsg, defaultEur && Number(defaultEur) > 0 ? String(defaultEur) : '100');
  if (raw === null) return;
  const val = Number(raw);
  if (!Number.isFinite(val) || val <= 0) {
    showToast(STATE.lang === 'ar' ? '⚠️ يرجى إدخال مبلغ صحيح أكبر من صفر' : '⚠️ Enter a valid EUR amount > 0');
    return;
  }
  const res = await apiPost({ action: 'crm_mark_paid', event_id: eventId, final_paid_eur: val });
  if (res && res.ok) {
    showToast((STATE.lang === 'ar' ? '💶 تم التحصيل والتقفيل (Paid €' : '💶 Settled Paid (€') + fmt(val, 2) + ')');
    await refreshOmniCrm();
  } else {
    showToast('❌ ' + ((res && res.error) || 'Settlement failed'));
  }
}

async function openOmniThreadModal(threadId, eventId = '') {
  const modal = document.getElementById('omniThreadModal');
  const body = document.getElementById('omniThreadBody');
  if (!modal || !body) return;
  modal.style.display = 'flex';
  body.innerHTML = `<div style="padding:18px;color:var(--muted);">${STATE.lang === 'ar' ? '⏳ جاري تحميل سجل المحادثة الموحد...' : '⏳ Loading unified conversation timeline...'}</div>`;
  if (!threadId && eventId) {
    await apiPost({ action: 'crm_append_message', event_id: eventId, direction: 'INTERNAL_NOTE', body_text: 'Thread initialized by staff' });
    await refreshOmniCrm();
    const found = ((STATE.omniCrm && STATE.omniCrm.leads) || []).find((x) => x.event_id === eventId);
    threadId = found ? Number(found.thread_id || 0) : 0;
  }
  const res = await apiGet({ action: 'omnichannel_crm_thread', thread_id: threadId });
  if (!res || !res.ok) {
    body.innerHTML = `<div style="padding:14px;color:#f87171;">❌ ${esc((res && res.error) || 'Unable to load thread')}</div>`;
    return;
  }
  STATE.omniActiveThread = res;
  renderOmniThreadModalContent();
}

function renderOmniThreadModalContent() {
  const ar = STATE.lang === 'ar';
  const body = document.getElementById('omniThreadBody');
  const d = STATE.omniActiveThread;
  if (!body || !d || !d.thread) return;
  const th = d.thread;
  const msgs = d.messages || [];
  const evs = d.events || [];
  const wa = d.wa_links || {};
  const mutedActive = Number(th.human_muted_until || 0) > Math.floor(Date.now() / 1000);

  body.innerHTML = `
    <div style="padding:10px 12px;border-radius:10px;background:rgba(0,210,255,0.08);border:1px solid rgba(0,210,255,0.3);margin-bottom:12px;display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;">
      <div>
        <div style="font-weight:900;font-size:14px;">${esc(th.guest_name || th.thread_key)} <span class="pill">${esc(th.primary_channel)}</span> <span class="pill">${esc(th.pipeline_stage)}</span></div>
        <div style="font-size:11px;color:var(--muted);margin-top:3px;">
          ${esc(th.phone || '—')} · ${esc(th.email || '—')} · Lang: <b>${esc(String(th.lang || 'en').toUpperCase())}</b>
          ${th.linked_voucher_no ? ` · Voucher: <b>${esc(th.linked_voucher_no)}</b>` : ''}
          ${mutedActive ? ` · <span style="color:#fbbf24;">🔇 Human Takeover Active (48h)</span>` : ''}
        </div>
      </div>
      <div style="display:flex;gap:6px;flex-wrap:wrap;">
        ${wa.quote_url ? `<a href="${esc(wa.quote_url)}" target="_blank" rel="noopener" class="btn btn-emerald" style="font-size:11px;padding:5px 9px;">📲 ${ar ? 'عرض سعر واتساب' : 'Quote WA'}</a>` : ''}
        ${wa.checkin_url ? `<a href="${esc(wa.checkin_url)}" target="_blank" rel="noopener" class="btn" style="font-size:11px;padding:5px 9px;">📋 ${ar ? 'رابط Check-In' : 'Check-In WA'}</a>` : ''}
        ${wa.review_url ? `<a href="${esc(wa.review_url)}" target="_blank" rel="noopener" class="btn" style="font-size:11px;padding:5px 9px;">⭐ ${ar ? 'طلب تقييم' : 'Review WA'}</a>` : ''}
      </div>
    </div>

    <div style="max-height:290px;overflow-y:auto;display:flex;flex-direction:column;gap:8px;margin-bottom:12px;padding:4px;">
      ${msgs.length === 0 ? `<div style="color:var(--muted);font-size:12px;">${ar ? 'لا توجد رسائل مسجلة بعد.' : 'No messages recorded yet.'}</div>` : msgs.map((m) => {
        const isGuest = m.direction === 'INBOUND';
        const isNote = m.direction === 'INTERNAL_NOTE';
        const bg = isNote ? 'rgba(251,191,36,0.12)' : (isGuest ? 'rgba(255,255,255,0.06)' : 'rgba(16,185,129,0.13)');
        const bd = isNote ? 'rgba(251,191,36,0.4)' : (isGuest ? 'rgba(255,255,255,0.14)' : 'rgba(16,185,129,0.4)');
        return `
          <div style="padding:9px 11px;border-radius:10px;background:${bg};border:1px solid ${bd};">
            <div style="display:flex;justify-content:space-between;font-size:10px;color:var(--muted);margin-bottom:4px;">
              <span><b>${esc(m.sender_name || m.sender_role)}</b> · ${esc(m.channel)} · ${esc(m.direction)}</span>
              <span>${esc(String(m.created_at || '').slice(0, 19).replace('T', ' '))}</span>
            </div>
            <div style="font-size:12.5px;white-space:pre-wrap;">${esc(m.body_text)}</div>
          </div>
        `;
      }).join('')}
    </div>

    <form onsubmit="submitOmniThreadMsg(event)" style="display:grid;grid-template-columns:160px 1fr auto;gap:8px;margin-bottom:12px;">
      <select id="omniMsgDir">
        <option value="INTERNAL_NOTE">📝 ${ar ? 'ملاحظة داخلية' : 'Internal Note'}</option>
        <option value="OUTBOUND_HUMAN">📤 ${ar ? 'تواصل واتساب/هاتف' : 'Log Outbound Reply'}</option>
      </select>
      <input type="text" id="omniMsgText" required placeholder="${ar ? 'اكتب ملاحظة للمبيعات أو ملخص رد العميل...' : 'Write sales note or logged WhatsApp/call summary...'}">
      <button type="submit" class="btn btn-emerald">${ar ? 'إرسال' : 'Save'}</button>
    </form>

    ${evs.length > 0 ? `
      <details style="font-size:11px;color:var(--muted);">
        <summary style="cursor:pointer;font-weight:700;">📜 ${ar ? 'سجل الحركات والمراحل' : 'Audit & Stage Events'} (${evs.length})</summary>
        <div style="margin-top:6px;display:flex;flex-direction:column;gap:4px;">
          ${evs.slice(0, 12).map((ev) => `<div>• <b>${esc(ev.event_type)}</b> ${ev.new_stage ? `→ <span class="pill">${esc(ev.new_stage)}</span>` : ''} ${ev.voucher_no ? `[${esc(ev.voucher_no)}]` : ''} ${Number(ev.amount_eur) > 0 ? `(€${fmt(ev.amount_eur, 2)})` : ''} — ${esc(ev.actor)} (${esc(String(ev.created_at || '').slice(0, 16))})</div>`).join('')}
        </div>
      </details>
    ` : ''}
  `;
}

async function submitOmniThreadMsg(ev) {
  ev.preventDefault();
  const d = STATE.omniActiveThread;
  if (!d || !d.thread) return;
  const dir = document.getElementById('omniMsgDir').value;
  const txt = document.getElementById('omniMsgText').value.trim();
  if (!txt) return;
  const res = await apiPost({
    action: 'crm_append_message',
    thread_id: d.thread.id,
    event_id: d.thread.lead_event_id || '',
    direction: dir,
    channel: dir === 'INTERNAL_NOTE' ? 'INTERNAL_NOTE' : 'WHATSAPP',
    body_text: txt
  });
  if (res && res.ok) {
    document.getElementById('omniMsgText').value = '';
    await openOmniThreadModal(d.thread.id);
    await refreshOmniCrm();
  } else {
    showToast('❌ ' + ((res && res.error) || 'Failed to save message'));
  }
}

async function submitNewOmniLead(ev) {
  ev.preventDefault();
  const payload = {
    action: 'crm_ingest_lead',
    guest_name: document.getElementById('omNewName').value.trim(),
    phone: document.getElementById('omNewPhone').value.trim(),
    email: document.getElementById('omNewEmail').value.trim(),
    channel: document.getElementById('omNewChannel').value,
    lang: document.getElementById('omNewLang').value,
    interest_items: document.getElementById('omNewInterest').value.trim(),
    people: Number(document.getElementById('omNewPeople').value || 2),
    trip_date: document.getElementById('omNewDate').value,
    hotel: document.getElementById('omNewHotel').value.trim(),
    estimated_eur: Number(document.getElementById('omNewEur').value || 0),
    notes: document.getElementById('omNewNotes').value.trim()
  };
  const res = await apiPost(payload);
  if (res && res.ok) {
    showToast(STATE.lang === 'ar' ? '✅ تم تسجيل العميل بنجاح في منظومة CRM الموحدة!' : '✅ Lead added to Unified Omnichannel CRM!');
    STATE.omniSubView = 'pipeline';
    await refreshOmniCrm();
  } else {
    showToast('❌ ' + ((res && res.error) || 'Could not save lead'));
  }
}

function renderOmnichannelCrmHub(ar) {
  const data = STATE.omniCrm;
  if (!data) {
    refreshOmniCrm();
    return `<div class="card"><h3>🌐 ${ar ? 'جاري تحميل منظومة CRM الموحدة والذكاء الاصطناعي v3.7...' : 'Loading Unified Omnichannel CRM & AI Hub v3.7...'}</h3></div>`;
  }

  const s = data.summary || {};
  const byStage = s.by_stage || {};
  const leads = data.leads || [];
  const threads = data.threads || [];
  const agents = data.agents_status || [];
  const attr = data.attribution || {};
  const sub = STATE.omniSubView || 'pipeline';
  const stageList = ['New', 'Contacted', 'Qualified', 'Confirmed', 'Paid'];
  const stageLabelAr = { New: 'جديد New', Contacted: 'تم التواصل Contacted', Qualified: 'مؤهل / Check-In', Confirmed: 'مؤكد بفوتشر Confirmed', Paid: 'مدفوع Paid' };

  return `
    <div class="card" style="margin-bottom:12px;border-color:rgba(0,210,255,0.35);">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:10px;">
        <div>
          <h3 style="font-size:16px;margin-bottom:3px;">
            ${ar ? '🤖 منظومة CRM الموحدة عبر القنوات وبوابة وكلاء الذكاء الاصطناعي (v3.7)' : '🤖 Unified Omnichannel CRM & 8-Agent AI Gateway (v3.7)'}
          </h3>
          <p style="font-size:12px;color:var(--muted);margin:0;">
            ${ar
              ? 'تجمع تلقائياً: حجوزات الموقع • واتساب (+201114567886) • رسائل إنستجرام وفيسبوك • الإيميل • باركود المناديب • Check-In • وربط الخزينة Paid بإعلانات جوجل وميتا.'
              : 'Real-time hub unifying Website Forms • WhatsApp (+201114567886) • Instagram & Messenger DMs • Email • Seller QR Links • /check-in • Closed-Loop Cashier Paid → Google OCT & Meta CAPI.'}
          </p>
        </div>
        <div style="display:flex;gap:6px;flex-wrap:wrap;">
          <button type="button" class="btn ${sub === 'pipeline' ? 'btn-emerald' : ''}" onclick="STATE.omniSubView='pipeline';renderApp();">📋 ${ar ? 'مراحل المبيعات (5)' : '5-Stage Pipeline'}</button>
          <button type="button" class="btn ${sub === 'inbox' ? 'btn-emerald' : ''}" onclick="STATE.omniSubView='inbox';renderApp();">💬 ${ar ? 'صندوق المحادثات الموحد' : 'Unified Inbox'} (${fmt(s.threads_total || 0)})</button>
          <button type="button" class="btn ${sub === 'agents' ? 'btn-emerald' : ''}" onclick="STATE.omniSubView='agents';renderApp();">🤖 ${ar ? 'بوابة وكلاء الذكاء الاصطناعي (8)' : 'AI Agent Gateway (8)'}</button>
          <button type="button" class="btn ${sub === 'new_lead' ? 'btn-amber' : ''}" onclick="STATE.omniSubView='new_lead';renderApp();">➕ ${ar ? 'إضافة عميل' : 'Add Lead'}</button>
          <button type="button" class="btn" onclick="refreshOmniCrm()">🔄</button>
        </div>
      </div>

      <div class="grid grid-3" style="gap:9px;">
        <div class="kpi-box" style="padding:10px 12px;border-radius:10px;background:rgba(255,255,255,0.04);border:1px solid rgba(255,255,255,0.1);">
          <div style="font-size:11px;color:var(--muted);">${ar ? 'إجمالي العملاء المحتملين' : 'Total Omnichannel Leads'}</div>
          <div style="font-size:20px;font-weight:900;">${fmt(s.total_leads || 0)} <span style="font-size:12px;color:#38bdf8;">(€${fmt(s.total_estimated_eur || 0, 0)} est.)</span></div>
        </div>
        <div class="kpi-box" style="padding:10px 12px;border-radius:10px;background:rgba(251,191,36,0.08);border:1px solid rgba(251,191,36,0.28);">
          <div style="font-size:11px;color:var(--muted);">${ar ? 'عملاء جدد (SLA أقل من 5 دقائق)' : 'New Leads (<5m SLA Queue)'}</div>
          <div style="font-size:20px;font-weight:900;color:#fbbf24;">${fmt(s.new_leads || 0)} <span style="font-size:11px;color:#f87171;">(${fmt(s.sla_overdue_new || 0)} ${ar ? 'متأخر' : 'overdue'})</span></div>
        </div>
        <div class="kpi-box" style="padding:10px 12px;border-radius:10px;background:rgba(56,189,248,0.08);border:1px solid rgba(56,189,248,0.28);">
          <div style="font-size:11px;color:var(--muted);">${ar ? 'المحادثات النشطة (IG/FB/WA/Web)' : 'Active Threads & Messages'}</div>
          <div style="font-size:20px;font-weight:900;color:#38bdf8;">${fmt(s.threads_total || 0)} <span style="font-size:11px;color:var(--muted);">(${fmt(s.messages_total || 0)} msgs)</span></div>
        </div>
        <div class="kpi-box" style="padding:10px 12px;border-radius:10px;background:rgba(167,139,250,0.09);border:1px solid rgba(167,139,250,0.3);">
          <div style="font-size:11px;color:var(--muted);">${ar ? 'فوتشرات رقمية مصدرة (WEB/SLB)' : 'Confirmed Digital Vouchers'}</div>
          <div style="font-size:20px;font-weight:900;color:#c4b5fd;">${fmt(s.confirmed_vouchers || 0)}</div>
        </div>
        <div class="kpi-box" style="padding:10px 12px;border-radius:10px;background:rgba(16,185,129,0.11);border:1px solid rgba(16,185,129,0.35);">
          <div style="font-size:11px;color:var(--muted);">${ar ? 'إيرادات محصلة ومؤكدة (Paid EUR)' : 'Closed-Loop Paid Revenue (€)'}</div>
          <div style="font-size:20px;font-weight:900;color:#34d399;">€${fmt(s.total_paid_eur || 0, 2)} <span style="font-size:11px;">(${fmt(s.paid_leads || 0)} paid)</span></div>
        </div>
        <div class="kpi-box" style="padding:10px 12px;border-radius:10px;background:rgba(244,114,182,0.09);border:1px solid rgba(244,114,182,0.3);">
          <div style="font-size:11px;color:var(--muted);">${ar ? 'عملاء الإعلانات الممولة (Click IDs)' : 'Attributed Paid Ads Leads'}</div>
          <div style="font-size:20px;font-weight:900;color:#f472b6;">${fmt(s.attributed_ads_leads || 0)} <span style="font-size:11px;color:var(--muted);">GCLID/FBCLID/TTCLID</span></div>
        </div>
      </div>
    </div>

    ${sub === 'pipeline' ? `
      <div class="card">
        <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:10px;">
          <button type="button" class="btn ${(STATE.omniFilterStage || 'ALL') === 'ALL' ? 'btn-emerald' : ''}" onclick="setOmniStageFilter('ALL')">
            ${ar ? 'الكل' : 'All Stages'} (${fmt(s.total_leads || 0)})
          </button>
          ${stageList.map((st) => {
            const stInfo = byStage[st] || { count: 0, estimated_eur: 0, paid_eur: 0 };
            const active = STATE.omniFilterStage === st;
            return `<button type="button" class="btn ${active ? 'btn-emerald' : ''}" onclick="setOmniStageFilter('${st}')">
              ${esc(ar ? stageLabelAr[st] : st)}: <b>${fmt(stInfo.count)}</b> (€${fmt(st === 'Paid' ? stInfo.paid_eur : stInfo.estimated_eur, 0)})
            </button>`;
          }).join('')}
        </div>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:8px;margin-bottom:12px;">
          <select onchange="STATE.omniFilterChannel=this.value;refreshOmniCrm();">
            <option value="ALL">${ar ? 'كل القنوات (All Channels)' : 'All Channels'}</option>
            ${(data.channels || []).map((ch) => `<option value="${esc(ch)}" ${STATE.omniFilterChannel === ch ? 'selected' : ''}>${esc(ch)}</option>`).join('')}
          </select>
          <select onchange="STATE.omniFilterLang=this.value;refreshOmniCrm();">
            <option value="all">${ar ? 'كل اللغات (8 Languages)' : 'All 8 Languages'}</option>
            ${['en','ru','it','pl','de','fr','ar','zh'].map((lg) => `<option value="${lg}" ${STATE.omniFilterLang === lg ? 'selected' : ''}>${lg.toUpperCase()}</option>`).join('')}
          </select>
          <input type="search" value="${esc(STATE.omniSearch || '')}" placeholder="${ar ? 'بحث بالاسم، الهاتف، الإيميل، الفوتشر...' : 'Search guest, phone, email, voucher...'}" onkeydown="if(event.key==='Enter'){STATE.omniSearch=this.value;refreshOmniCrm();}">
          <button type="button" class="btn" onclick="const inp=this.previousElementSibling;STATE.omniSearch=inp?inp.value:'';refreshOmniCrm();">🔍 ${ar ? 'تصفية' : 'Filter'}</button>
        </div>

        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>${ar ? 'التوقيت' : 'Received'}</th>
                <th>${ar ? 'القناة / الإعلانات' : 'Channel & Attribution'}</th>
                <th>${ar ? 'اللغة' : 'Lang'}</th>
                <th>${ar ? 'العميل والتواصل' : 'Guest & Contact'}</th>
                <th>${ar ? 'الرحلة / الفندق' : 'Interest & Hotel'}</th>
                <th>${ar ? 'القيمة (€)' : 'Value (€)'}</th>
                <th>${ar ? 'المرحلة (Stage)' : 'Pipeline Stage'}</th>
                <th>${ar ? 'المسؤول' : 'Owner'}</th>
                <th>${ar ? 'الفوتشر' : 'Voucher'}</th>
                <th>${ar ? 'إجراءات سريعة' : '1-Click Actions'}</th>
              </tr>
            </thead>
            <tbody>
              ${leads.length === 0 ? `<tr><td colspan="10" style="text-align:center;color:var(--muted);padding:18px;">${ar ? 'لا توجد سجلات مطابقة للبحث الحالي.' : 'No leads match current filters.'}</td></tr>` : leads.map((l) => {
                const wa = l.wa_links || {};
                return `
                  <tr>
                    <td style="font-size:11px;">
                      ${esc(String(l.received_at || '').slice(0, 16).replace('T', ' '))}
                      ${l.sla_overdue ? `<br><span style="color:#f87171;font-size:10px;font-weight:800;">⏰ SLA >5m</span>` : ''}
                    </td>
                    <td>
                      <span class="pill">${esc(l.channel || l.lead_type)}</span>
                      <div style="font-size:10px;color:var(--muted);margin-top:2px;">${esc(l.attribution_badge || 'Direct')}</div>
                    </td>
                    <td><b>${esc(String(l.lang || 'en').toUpperCase())}</b></td>
                    <td>
                      <b>${esc(l.guest_name || 'Visitor')}</b>
                      <div style="font-size:11px;color:var(--muted);">${esc(l.phone || l.email || '—')}</div>
                    </td>
                    <td style="max-width:210px;">
                      <div style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="${esc(l.interest_items)}">${esc(l.interest_items || '—')}</div>
                      <div style="font-size:10px;color:var(--muted);">${esc(l.hotel || '')} ${l.trip_date ? `· ${esc(l.trip_date)}` : ''} (${fmt(l.people || 1)} PAX)</div>
                    </td>
                    <td class="num">
                      ${Number(l.final_paid_eur) > 0
                        ? `<b class="pos">€${fmt(l.final_paid_eur, 2)}</b><div style="font-size:10px;color:#34d399;">PAID</div>`
                        : `€${fmt(l.estimated_eur || 0, 2)}`}
                    </td>
                    <td>
                      <select style="padding:4px 6px;font-size:11px;min-width:112px;" onchange="changeOmniLeadStage('${esc(l.event_id)}', this.value)">
                        ${stageList.map((st) => `<option value="${st}" ${l.pipeline_stage === st ? 'selected' : ''}>${st}</option>`).join('')}
                      </select>
                    </td>
                    <td>
                      <select style="padding:4px 6px;font-size:11px;min-width:96px;" onchange="assignOmniLead('${esc(l.event_id)}', this.value)">
                        ${['lara', 'sales_team', 'karim', 'hossam', ...(l.owner_agent && !['lara','sales_team','karim','hossam'].includes(l.owner_agent) ? [l.owner_agent] : [])].map((ag) => `<option value="${esc(ag)}" ${l.owner_agent === ag ? 'selected' : ''}>${esc(ag)}</option>`).join('')}
                      </select>
                    </td>
                    <td>
                      ${l.linked_voucher_no
                        ? `<span class="pill" style="border-color:rgba(16,185,129,0.5);color:#34d399;">${esc(l.linked_voucher_no)}</span>`
                        : `<button type="button" class="btn" style="font-size:10.5px;padding:4px 7px;" onclick="issueOmniVoucher('${esc(l.event_id)}')">🎫 +WEB</button>`}
                    </td>
                    <td>
                      <div style="display:flex;gap:4px;flex-wrap:wrap;">
                        ${wa.quote_url ? `<a href="${esc(wa.quote_url)}" target="_blank" rel="noopener" class="btn btn-emerald" style="font-size:10.5px;padding:4px 7px;" title="8-Lang WhatsApp Quote">💬 WA</a>` : ''}
                        ${wa.checkin_url ? `<a href="${esc(wa.checkin_url)}" target="_blank" rel="noopener" class="btn" style="font-size:10.5px;padding:4px 7px;" title="Send /check-in Link">📋 CI</a>` : ''}
                        <button type="button" class="btn" style="font-size:10.5px;padding:4px 7px;" onclick="openOmniThreadModal(${Number(l.thread_id || 0)}, '${esc(l.event_id)}')">🧵 ${ar ? 'محادثة' : 'Thread'}</button>
                        ${l.pipeline_stage !== 'Paid' ? `<button type="button" class="btn btn-amber" style="font-size:10.5px;padding:4px 7px;" onclick="markOmniLeadPaid('${esc(l.event_id)}', '${esc(l.estimated_eur || 100)}')">💶 Paid</button>` : ''}
                      </div>
                    </td>
                  </tr>
                `;
              }).join('')}
            </tbody>
          </table>
        </div>
      </div>
    ` : ''}

    ${sub === 'inbox' ? `
      <div class="card">
        <h3 style="font-size:14px;margin-bottom:8px;">💬 ${ar ? 'صندوق المحادثات الموحد (إنستجرام • ماسنجر • واتساب • إيميل • الموقع)' : 'Unified Omnichannel Conversation Threads (IG • FB • WA • Email • Web)'}</h3>
        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>${ar ? 'آخر رسالة' : 'Last Activity'}</th>
                <th>${ar ? 'القنوات' : 'Channels'}</th>
                <th>${ar ? 'العميل' : 'Guest'}</th>
                <th>${ar ? 'اللغة' : 'Lang'}</th>
                <th>${ar ? 'المرحلة' : 'Stage'}</th>
                <th>${ar ? 'مقتطف آخر رسالة' : 'Latest Message Snippet'}</th>
                <th>${ar ? 'الفوتشر' : 'Voucher'}</th>
                <th>${ar ? 'فتح' : 'Open'}</th>
              </tr>
            </thead>
            <tbody>
              ${threads.length === 0 ? `<tr><td colspan="8" style="text-align:center;color:var(--muted);padding:16px;">${ar ? 'لا توجد محادثات بعد.' : 'No conversation threads yet.'}</td></tr>` : threads.map((t) => `
                <tr>
                  <td style="font-size:11px;">${esc(String(t.last_message_at || '').slice(0, 16).replace('T', ' '))}</td>
                  <td><span class="pill">${esc(t.primary_channel)}</span> ${Number(t.unread_staff_count) > 0 ? `<span class="pill" style="color:#fbbf24;">${fmt(t.unread_staff_count)} new</span>` : ''}</td>
                  <td><b>${esc(t.guest_name || t.thread_key)}</b><div style="font-size:10.5px;color:var(--muted);">${esc(t.phone || t.email || t.external_sender_id || '')}</div></td>
                  <td>${esc(String(t.lang || 'en').toUpperCase())}</td>
                  <td><span class="pill">${esc(t.pipeline_stage)}</span></td>
                  <td style="max-width:280px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">${esc(t.last_snippet || '—')}</td>
                  <td>${esc(t.linked_voucher_no || '—')}</td>
                  <td><button type="button" class="btn btn-emerald" style="font-size:11px;padding:4px 9px;" onclick="openOmniThreadModal(${Number(t.id)})">🧵 ${ar ? 'فتح السجل' : 'Open Timeline'}</button></td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
      </div>
    ` : ''}

    ${sub === 'agents' ? `
      <div class="card">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:10px;">
          <div>
            <h3 style="font-size:14px;margin-bottom:2px;">🤖 ${ar ? 'بوابة REST API الموحدة للوكلاء الثمانية وفريق المبيعات' : 'Role-Based AI Agent REST API Gateway (8 Roles)'}</h3>
            <div style="font-size:11.5px;color:var(--muted);">Endpoint: <code>${esc(data.endpoint || '/api/omnichannel-crm')}</code> · Auth: <code>Bearer / X-SC-Agent-Key / ERP Session+CSRF</code></div>
          </div>
          <a href="/api/omnichannel-crm?action=export_oct&format=csv" target="_blank" class="btn btn-emerald" style="font-size:11px;">📥 ${ar ? 'تصدير Google Ads OCT CSV' : 'Export Google Ads OCT (.csv)'}</a>
        </div>
        <div class="table-wrap" style="margin-bottom:14px;">
          <table>
            <thead>
              <tr>
                <th>Role Code</th>
                <th>${ar ? 'الوكيل والمهمة' : 'AI Agent / Team Role'}</th>
                <th>${ar ? 'نطاق الصلاحيات والخصوصية' : 'Least-Privilege Scope'}</th>
                <th>${ar ? 'الحالة' : 'Gateway Status'}</th>
                <th>${ar ? 'طلبات API' : 'API Calls'}</th>
              </tr>
            </thead>
            <tbody>
              ${agents.map((ag) => `
                <tr>
                  <td><code>${esc(ag.role)}</code></td>
                  <td><b>${esc(ar ? ag.name_ar : ag.name_en)}</b></td>
                  <td><span class="pill">${esc(ag.pii_scope)}</span></td>
                  <td><span class="pill" style="color:#34d399;border-color:rgba(16,185,129,0.45);">🟢 v3.7 ACTIVE ${ag.key_configured ? '(Token + Session)' : '(Session Ready)'}</span></td>
                  <td>${fmt(ag.api_calls || 0)} ${ag.last_call_at ? `<span style="font-size:10px;color:var(--muted);">(${esc(String(ag.last_call_at).slice(0, 16))})</span>` : ''}</td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
        <h4 style="font-size:13px;margin-bottom:6px;">📈 ${ar ? 'أداء القنوات التسويقية والعائد المحصل' : 'Channel Attribution & Closed-Loop Paid EUR'}</h4>
        <div class="table-wrap">
          <table>
            <thead><tr><th>Channel</th><th>Leads</th><th>Confirmed/Paid</th><th>Paid Orders</th><th>Pipeline (€)</th><th>Paid Revenue (€)</th></tr></thead>
            <tbody>
              ${((attr && attr.by_channel) || []).map((c) => `
                <tr>
                  <td><b>${esc(c.channel)}</b></td>
                  <td>${fmt(c.leads_count)}</td>
                  <td>${fmt(c.confirmed_or_paid)}</td>
                  <td>${fmt(c.paid_count)}</td>
                  <td>€${fmt(c.pipeline_eur, 2)}</td>
                  <td class="pos"><b>€${fmt(c.paid_eur, 2)}</b></td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
      </div>
    ` : ''}

    ${sub === 'new_lead' ? `
      <div class="card">
        <h3 style="font-size:14px;margin-bottom:10px;">➕ ${ar ? 'إدخال عميل جديد يدوياً (واتساب / مكالمة / ووك إن / سوشيال)' : 'Log Manual WhatsApp / Phone / Social Lead'}</h3>
        <form onsubmit="submitNewOmniLead(event)" class="grid grid-2" style="gap:10px;">
          <div><label>${ar ? 'اسم العميل *' : 'Guest Name *'}</label><input type="text" id="omNewName" required placeholder="e.g. Marco Rossi"></div>
          <div><label>${ar ? 'رقم الهاتف / واتساب' : 'Phone / WhatsApp'}</label><input type="text" id="omNewPhone" placeholder="+39 333 1234567"></div>
          <div><label>${ar ? 'البريد الإلكتروني' : 'Email'}</label><input type="email" id="omNewEmail" placeholder="guest@example.com"></div>
          <div>
            <label>${ar ? 'القناة' : 'Channel'}</label>
            <select id="omNewChannel">
              ${(data.channels || ['WHATSAPP','INSTAGRAM_DM','MESSENGER_DM','WEBSITE_FORM','DIRECT_EMAIL','SELLER_QR_LINK']).map((c) => `<option value="${esc(c)}">${esc(c)}</option>`).join('')}
            </select>
          </div>
          <div>
            <label>${ar ? 'اللغة' : 'Guest Language'}</label>
            <select id="omNewLang">
              ${['en','ru','it','pl','de','fr','ar','zh'].map((lg) => `<option value="${lg}">${lg.toUpperCase()}</option>`).join('')}
            </select>
          </div>
          <div><label>${ar ? 'الرحلة أو الكورس المطلوب *' : 'Requested Course / Dive Trip *'}</label><input type="text" id="omNewInterest" required placeholder="PADI Open Water Diver (€400)"></div>
          <div><label>${ar ? 'عدد الأفراد' : 'PAX'}</label><input type="number" id="omNewPeople" min="1" max="60" value="2"></div>
          <div><label>${ar ? 'تاريخ الرحلة' : 'Preferred Trip Date'}</label><input type="date" id="omNewDate" value="<?= gmdate('Y-m-d') ?>"></div>
          <div><label>${ar ? 'الفندق في شرم الشيخ' : 'Sharm Hotel'}</label><input type="text" id="omNewHotel" placeholder="Cyrene / Domina / Rixos..."></div>
          <div><label>${ar ? 'القيمة التقديرية باليورو (€)' : 'Estimated Total EUR (€)'}</label><input type="number" step="0.01" min="0" id="omNewEur" value="400"></div>
          <div style="grid-column:1/-1;"><label>${ar ? 'ملاحظات المبيعات' : 'Initial Notes'}</label><input type="text" id="omNewNotes" placeholder="Max 4/guide requested, recent logbook photo..."></div>
          <div style="grid-column:1/-1;display:flex;justify-content:flex-end;gap:8px;">
            <button type="button" class="btn" onclick="STATE.omniSubView='pipeline';renderApp();">${ar ? 'إلغاء' : 'Cancel'}</button>
            <button type="submit" class="btn btn-emerald">💾 ${ar ? 'حفظ في منظومة CRM الموحدة' : 'Save Lead to Omnichannel CRM'}</button>
          </div>
        </form>
      </div>
    ` : ''}
  `;
}

let deferredInstallPrompt = null;
if (typeof window.addEventListener === 'function') {
  window.addEventListener('beforeinstallprompt', (e) => {
    e.preventDefault();
    deferredInstallPrompt = e;
  });
}

function triggerInstallApp() {
  if (deferredInstallPrompt) {
    deferredInstallPrompt.prompt();
    deferredInstallPrompt.userChoice.finally(() => { deferredInstallPrompt = null; });
  } else {
    document.getElementById('installModal').style.display = 'flex';
  }
}

function openFeedbackModal() {
  document.getElementById('feedbackModal').style.display = 'flex';
  document.getElementById('fbMsg').focus();
}

async function submitTrialFeedback(e) {
  e.preventDefault();
  const res = await apiPost({
    action: 'submit_trial_feedback',
    feedback_type: document.getElementById('fbType').value,
    priority: document.getElementById('fbPrio').value,
    module_tab: STATE.activeTab || 'general',
    device_info: navigator.userAgent.slice(0, 100),
    message: document.getElementById('fbMsg').value
  });
  if (res.ok) {
    document.getElementById('fbMsg').value = '';
    document.getElementById('feedbackModal').style.display = 'none';
    showToast('Thank you! Trial feedback logged for Management & AI Team.');
    await loadUserData();
  }
}

function renderTrialPilotTab(ar) {
  const ws = STATE.ws || {};
  const st = ws.trial_stats || {};
  const fbList = ws.trial_feedback || [];
  const audits = ws.recent_audits || [];
  const whReady = !!st.full_warehouse_loaded;
  return `
    <div class="grid grid-kpi" style="margin-bottom:14px;">
      <div class="card">
        <div class="kpi-label">${ar ? 'حالة مستودع البيانات الكامل' : 'Warehouse Sync State'}</div>
        <div class="kpi-val ${whReady ? 'pos' : ''}" style="font-size:17px;">${whReady ? '✅ Full 165K+ Rows Active' : '⚡ Summary Seed Active'}</div>
        <div class="kpi-sub">${fmt(st.raw_rows_count)} Raw Sheet Rows Loaded</div>
      </div>
      <div class="card">
        <div class="kpi-label">${ar ? 'دخول الموظفين في التجربة' : 'Staff Pilot Logins'}</div>
        <div class="kpi-val">${fmt(st.logins_count)}</div>
        <div class="kpi-sub">Across 24 Role Accounts</div>
      </div>
      <div class="card">
        <div class="kpi-label">${ar ? 'فوتشرات التدريب التجريبية' : 'Practice TRIAL- Vouchers'}</div>
        <div class="kpi-val" style="color:var(--cyan);">${fmt(st.trial_vouchers_count)}</div>
        <div class="kpi-sub">Isolated from Historical GL</div>
      </div>
      <div class="card">
        <div class="kpi-label">${ar ? 'ملاحظات واقتراحات الفريق' : 'Open Staff Feedback'}</div>
        <div class="kpi-val" style="color:#fcd34d;">${fmt(st.open_feedback_count)}</div>
        <div class="kpi-sub"><a href="/handlers/erp_export.php?report=trial_feedback&format=xlsx" style="color:var(--cyan);">⬇ Export Feedback .xlsx</a></div>
      </div>
    </div>

    ${hasPerm('bi.view_executive') ? `
    <div class="grid grid-2" style="margin-bottom:14px;">
      <div class="card">
        <h3 style="font-size:14px;margin-bottom:6px;">📦 ${ar ? 'رفع قاعدة البيانات التاريخية الكاملة بضغطة واحدة (بدون cPanel)' : '1-Click Full Historical Warehouse Hydrator (No cPanel Needed!)'}</h3>
        <p style="font-size:12px;color:var(--muted);margin-bottom:10px;">
          Select <b>sea_college_bigdata_dump.sql.gz</b> (5.4 MB from your Google Drive AI Outputs folder) to hydrate all 160,163 raw rows, 15,667 vouchers, 5,692 expense vouchers & 209 GL journals directly through your browser!
        </p>
        <form onsubmit="uploadWarehouseDump(event)" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
          <input type="file" id="whFile" accept=".gz,.sqlite3,.sqlite,.db" required style="flex:1;">
          <button type="submit" id="btnWhUp" class="btn btn-primary">⬆ Hydrate Full SQL Warehouse</button>
        </form>
      </div>

      <div class="card">
        <h3 style="font-size:14px;margin-bottom:6px;">🧹 ${ar ? 'تصفير حركات التدريب التجريبية (Sandbox Reset)' : 'Trial Practice Sandbox Reset (Safe Go-Live Clean)'}</h3>
        <p style="font-size:12px;color:var(--muted);margin-bottom:10px;">
          During the trial week, let Fady, Adel, Ahmed Nasr, Talal & Cashiers create practice <b>TRIAL-*</b> vouchers freely. Click below anytime to wipe only practice entries while keeping 100% of historical accounting intact!
        </p>
        <button type="button" class="btn btn-amber" onclick="resetSandbox()">🧹 Clear Practice TRIAL-* Entries Only</button>
      </div>
    </div>` : ''}

    <div class="grid grid-2">
      <div class="card">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
          <h3 style="font-size:14px;">🧪 ${ar ? 'صندوق ملاحظات واقتراحات الموظفين أثناء التجربة' : 'Live Staff Trial Feedback & Improvement Queue'}</h3>
          <a class="btn btn-emerald" href="/handlers/erp_export.php?report=trial_feedback&format=xlsx">⬇ .xlsx</a>
        </div>
        <div class="table-wrap" style="max-height:320px;">
          <table>
            <thead><tr><th>Time</th><th>Staff / Role</th><th>Type</th><th>Tab</th><th>Note / Request</th><th>Status</th></tr></thead>
            <tbody>
              ${fbList.map((f) => `
                <tr>
                  <td>${esc(f.created_at)}</td>
                  <td><b>${esc(f.username)}</b><br><span style="font-size:10px;color:var(--muted);">${esc(f.role_code)}</span></td>
                  <td><span class="pill" style="${f.priority === 'HIGH' ? 'color:#fb7185;border-color:#f43f5e;' : ''}">${esc(f.feedback_type)}</span></td>
                  <td>${esc(f.module_tab)}</td>
                  <td style="white-space:normal;min-width:200px;">${esc(f.message)}</td>
                  <td>
                    ${f.status === 'RESOLVED'
                      ? '<span class="pos">✓ RESOLVED</span>'
                      : `<button class="btn" onclick="markFeedbackResolved(${f.id})">✓ Resolve</button>`}
                  </td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
      </div>

      <div class="card">
        <h3 style="font-size:14px;margin-bottom:8px;">🛡️ ${ar ? 'سجل نشاط الموظفين المباشر (Audit Trail)' : 'Live Pilot Activity & Role Audit Log'}</h3>
        <div class="table-wrap" style="max-height:320px;">
          <table>
            <thead><tr><th>UTC Time</th><th>User</th><th>Role</th><th>Action</th><th>Ref</th></tr></thead>
            <tbody>
              ${audits.map((a) => `
                <tr>
                  <td>${esc(String(a.created_at).slice(0, 19).replace('T', ' '))}</td>
                  <td><b>${esc(a.username)}</b></td>
                  <td><span class="pill">${esc(a.role_code)}</span></td>
                  <td>${esc(a.action_type)}</td>
                  <td>${esc(a.entity_id)}</td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
      </div>
    </div>
  `;
}

async function markFeedbackResolved(id) {
  const res = await apiPost({ action: 'update_feedback_status', id, status: 'RESOLVED' });
  if (res.ok) { showToast('Feedback marked resolved!'); await loadUserData(); }
}

async function resetSandbox() {
  if (!confirm('Clear all TRIAL-* practice vouchers & safe entries created during mobile testing? (Historical 2024–2026 accounting stays 100% untouched)')) return;
  const res = await apiPost({ action: 'reset_trial_sandbox' });
  if (res.ok) {
    showToast(`Cleared ${res.deleted_vouchers} practice vouchers & ${res.deleted_expenses} practice safe entries!`);
    await loadUserData();
  }
}

async function uploadWarehouseDump(e) {
  e.preventDefault();
  const fInput = document.getElementById('whFile');
  if (!fInput.files || !fInput.files[0]) return;
  const btn = document.getElementById('btnWhUp');
  btn.disabled = true;
  btn.textContent = '⏳ Importing SQL Warehouse...';
  const fd = new FormData();
  fd.append('action', 'upload_warehouse_gz');
  fd.append('csrf_token', STATE.csrf);
  fd.append('warehouse_file', fInput.files[0]);
  try {
    const r = await fetch('/handlers/erp_api.php?action=upload_warehouse_gz', {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'X-CSRF-Token': STATE.csrf },
      body: fd
    });
    const res = await r.json();
    if (res.ok) {
      showToast('Full 2-Year SQL Warehouse imported successfully!');
      await loadUserData();
    } else {
      alert(res.error || 'Import failed');
    }
  } catch (err) {
    alert('Upload error: ' + err.message);
  } finally {
    btn.disabled = false;
    btn.textContent = '⬆ Hydrate Full SQL Warehouse';
  }
}

/* ================= USER PROFILES & TEAM DIRECTORY ================= */
let PROFILE_FILTER = { q: '', role: '' };

function renderTeamProfilesTab(ar) {
  const ws = STATE.ws || {};
  const list = ws.team_profiles || [];
  const isAdmin = hasPerm('bi.view_executive');
  const photosCnt = list.filter((p) => !!p.avatar_url).length;
  const phonesCnt = list.filter((p) => !!p.phone).length;
  const emailsCnt = list.filter((p) => !!p.email).length;

  const filtered = list.filter((p) => {
    if (PROFILE_FILTER.role && p.role_code !== PROFILE_FILTER.role) return false;
    if (!PROFILE_FILTER.q) return true;
    const hay = `${p.username} ${p.display_name_en} ${p.display_name_ar} ${p.job_title_en} ${p.job_title_ar} ${p.phone} ${p.email} ${p.branch_scope}`.toLowerCase();
    return hay.includes(PROFILE_FILTER.q.toLowerCase());
  });

  const uniqueRoles = [...new Set(list.map((p) => p.role_code))];

  return `
    <div class="grid grid-kpi" style="margin-bottom:14px;">
      <div class="card">
        <div class="kpi-label">${ar ? 'إجمالي حسابات الفريق' : 'Active Team Profiles'}</div>
        <div class="kpi-val">${fmt(list.length)}</div>
        <div class="kpi-sub">${ar ? 'ملفات شخصية بصلاحيات محددة' : 'Role-Scoped Company Accounts'}</div>
      </div>
      <div class="card">
        <div class="kpi-label">${ar ? 'صور شخصية مرفوعة' : 'Verified Profile Photos'}</div>
        <div class="kpi-val" style="color:var(--cyan);">${fmt(photosCnt)} / ${fmt(list.length)}</div>
        <div class="kpi-sub">${ar ? 'ارفع صورة أي موظف بضغطة واحدة' : 'Tap Edit on any card to upload photo'}</div>
      </div>
      <div class="card">
        <div class="kpi-label">${ar ? 'أرقام الهاتف والواتساب' : 'Direct Phone / WhatsApp'}</div>
        <div class="kpi-val pos">${fmt(phonesCnt)} / ${fmt(list.length)}</div>
        <div class="kpi-sub">${ar ? 'اتصال مباشر أو واتساب بضغطة' : '1-Tap Call & WhatsApp Ready'}</div>
      </div>
      <div class="card">
        <div class="kpi-label">${ar ? 'البريد الإلكتروني الرسمي' : 'Corporate Emails'}</div>
        <div class="kpi-val">${fmt(emailsCnt)} / ${fmt(list.length)}</div>
        <div class="kpi-sub">@seacollegediveclub.com</div>
      </div>
    </div>

    <div class="card" style="margin-bottom:14px;">
      <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:12px;">
        <div>
          <h3 style="font-size:16px;">👥 ${ar ? 'دليل ملفات فريق العمل والملاك والشركاء' : 'Sea College Team Profiles — Photos, Phones & Emails'}</h3>
          <p style="font-size:12px;color:var(--muted);">
            ${ar ? 'اضغط للتواصل المباشر عبر الهاتف أو الواتساب أو الإيميل، أو اضغط تعديل لإضافة الصورة والرقم.' : 'Tap Call, WhatsApp, or Email for instant contact — or click Edit Profile to upload a staff photo & phone number.'}
          </p>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
          ${isAdmin ? `<button type="button" class="btn btn-primary" onclick="openProfileModal(null, 'create')">➕ ${ar ? 'إضافة مستخدم جديد' : 'Add Staff Profile'}</button>` : ''}
          ${hasPerm('bi.view_executive', 'gl.view_all_ledgers') ? `<a class="btn btn-emerald" href="/handlers/erp_export.php?report=team_profiles&format=xlsx">⬇ ${ar ? 'تصدير Excel' : 'Export .xlsx'}</a>` : ''}
        </div>
      </div>

      <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px;">
        <input type="text" style="max-width:280px;" placeholder="${ar ? 'بحث بالاسم أو الرقم أو الإيميل...' : 'Search name, phone, email, branch...'}" value="${esc(PROFILE_FILTER.q)}" oninput="PROFILE_FILTER.q=this.value;renderApp();">
        <select style="max-width:240px;" onchange="PROFILE_FILTER.role=this.value;renderApp();">
          <option value="">${ar ? 'كل الأدوار الوظيفية' : 'All Roles'}</option>
          ${uniqueRoles.map((rc) => `<option value="${esc(rc)}" ${PROFILE_FILTER.role === rc ? 'selected' : ''}>${esc(rc)}</option>`).join('')}
        </select>
      </div>

      <div class="grid grid-3">
        ${filtered.map((p) => {
          const canEdit = isAdmin || (STATE.user && STATE.user.username === p.username);
          const wd = waDigits(p.phone);
          return `
            <div class="profile-card">
              <div>
                <div style="display:flex;align-items:center;gap:12px;">
                  ${renderAvatarHtml(p, 60)}
                  <div style="min-width:0;flex:1;">
                    <div style="font-size:14.5px;font-weight:800;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
                      ${esc(ar ? p.display_name_ar : p.display_name_en)}
                    </div>
                    <div style="font-size:12px;color:var(--cyan);font-weight:700;margin-top:1px;">
                      ${esc(ar ? (p.job_title_ar || p.role_ar) : (p.job_title_en || p.role_en))}
                    </div>
                    <div style="font-size:11px;color:var(--muted);margin-top:2px;">
                      @${esc(p.username)} • <span class="pill" style="padding:1px 7px;font-size:10px;">${esc(p.branch_scope)}</span>
                    </div>
                  </div>
                </div>

                <div style="margin-top:11px;display:grid;gap:5px;font-size:12px;">
                  <div>
                    <span style="color:var(--muted);">📞 ${ar ? 'الهاتف:' : 'Phone:'}</span>
                    ${p.phone
                      ? `<a href="tel:${esc(p.phone.replace(/\s+/g, ''))}" style="color:var(--text);font-weight:700;text-decoration:none;margin-inline-start:4px;">${esc(p.phone)}</a>`
                      : `<span style="color:#f59e0b;font-size:11px;margin-inline-start:4px;">${ar ? 'بانتظار إضافة الرقم' : 'Pending phone #'}</span>`}
                  </div>
                  <div style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
                    <span style="color:var(--muted);">✉️ ${ar ? 'الإيميل:' : 'Email:'}</span>
                    ${p.email
                      ? `<a href="mailto:${esc(p.email)}" style="color:#93c5fd;text-decoration:none;margin-inline-start:4px;">${esc(p.email)}</a>`
                      : `<span style="color:var(--muted);margin-inline-start:4px;">—</span>`}
                  </div>
                  ${p.bio_notes ? `<div style="font-size:11px;color:var(--muted);margin-top:2px;">📝 ${esc(p.bio_notes)}</div>` : ''}
                </div>
              </div>

              <div style="display:flex;gap:6px;flex-wrap:wrap;border-top:1px solid rgba(148,163,184,0.12);padding-top:9px;">
                ${p.phone ? `<a class="btn" style="padding:5px 9px;font-size:11px;" href="tel:${esc(p.phone.replace(/\s+/g, ''))}">📞 Call</a>` : ''}
                ${wd.length >= 8 ? `<a class="btn btn-emerald" style="padding:5px 9px;font-size:11px;" href="https://wa.me/${esc(wd)}" target="_blank" rel="noopener">💬 WhatsApp</a>` : ''}
                ${p.email ? `<a class="btn" style="padding:5px 9px;font-size:11px;" href="mailto:${esc(p.email)}">✉️ Email</a>` : ''}
                ${(hasPerm('bi.view_executive', 'gl.view_all_ledgers', 'hr.manage_payroll', 'safe.view_balances') || (STATE.user && STATE.user.username === p.username)) ? `<button type="button" class="btn btn-primary" style="padding:5px 9px;font-size:11px;" onclick="openTeamProfileDossier('${esc(p.username)}', '${esc(p.role_code)}')">📒 ${ar ? 'كشف الحساب' : 'Statement'}</button>` : ''}
                ${canEdit ? `<button type="button" class="btn btn-amber" style="padding:5px 9px;font-size:11px;margin-inline-start:auto;" onclick="openProfileModal('${esc(p.username)}', 'update')">✏️ ${ar ? 'تعديل / صورة' : 'Edit / Photo'}</button>` : ''}
              </div>
            </div>
          `;
        }).join('')}
      </div>
    </div>
  `;
}

function renderMyProfileTab(ar) {
  const u = STATE.user || {};
  const wd = waDigits(u.phone);
  return `
    <div class="grid grid-2">
      <div class="card">
        <div style="display:flex;align-items:center;gap:16px;flex-wrap:wrap;margin-bottom:14px;">
          ${renderAvatarHtml(u, 92)}
          <div>
            <span class="pill">${esc(u.role_code)}</span>
            <h2 style="font-size:20px;margin-top:6px;">${esc(ar ? u.display_name_ar : u.display_name_en)}</h2>
            <div style="font-size:13px;color:var(--cyan);font-weight:700;margin-top:2px;">
              ${esc(ar ? (u.job_title_ar || u.role_name_ar) : (u.job_title_en || u.role_name_en))}
            </div>
            <div style="font-size:12px;color:var(--muted);margin-top:3px;">@${esc(u.username)} • Employee ID: ${esc(u.emp_code || 'SC-STAFF')}</div>
          </div>
        </div>

        <div class="grid" style="gap:9px;padding:12px;border-radius:11px;background:rgba(6,21,38,0.65);border:1px solid var(--border);margin-bottom:14px;">
          <div><b>📞 ${ar ? 'رقم الهاتف / واتساب:' : 'Phone / WhatsApp:'}</b> ${u.phone ? `<span class="pos">${esc(u.phone)}</span>` : '<span style="color:#f59e0b;">Not set yet — tap Edit below</span>'}</div>
          <div><b>✉️ ${ar ? 'البريد الإلكتروني:' : 'Email Address:'}</b> ${esc(u.email || '—')}</div>
          <div><b>🏢 ${ar ? 'نطاق الفروع والمراكب:' : 'Branch & Vessel Scope:'}</b> Branch: <code>${esc(u.branch_scope)}</code> • Vessels: <code>${esc(u.vessel_scope)}</code> ${u.rep_scope ? `• Sales Code: <code>${esc(u.rep_scope)}</code>` : ''}</div>
          ${u.bio_notes ? `<div><b>📝 ${ar ? 'ملاحظات:' : 'Notes:'}</b> ${esc(u.bio_notes)}</div>` : ''}
        </div>

        <div style="display:flex;gap:8px;flex-wrap:wrap;">
          <button type="button" class="btn btn-primary" onclick="openProfileModal('${esc(u.username)}', 'update')">📷 ${ar ? 'تعديل بياناتي وصورتي الشخصية' : 'Edit My Profile, Photo & Password'}</button>
          ${wd.length >= 8 ? `<a class="btn btn-emerald" href="https://wa.me/${esc(wd)}" target="_blank" rel="noopener">💬 Test My WhatsApp Link</a>` : ''}
        </div>
      </div>

      <div class="card">
        <h3 style="font-size:15px;margin-bottom:8px;">🛡️ ${ar ? 'الصلاحيات المفعلة لحسابك' : 'Your Active Role Authorities & Permissions'}</h3>
        <p style="font-size:12px;color:var(--muted);margin-bottom:10px;">
          ${ar ? 'تحدد هذه الصلاحيات اللوحات والتقارير والعمليات المتاحة لك داخل تطبيق سي كوليدج:' : 'These RBAC permissions govern which dashboards, sheets, and operational actions your account can access:'}
        </p>
        <div style="display:flex;gap:7px;flex-wrap:wrap;">
          ${STATE.perms.map((p) => `<span class="pill" style="padding:5px 10px;">✓ ${esc(p)}</span>`).join('')}
        </div>
      </div>
    </div>
  `;
}

function openProfileModal(username, mode = 'update') {
  const ws = STATE.ws || {};
  const isAdmin = hasPerm('bi.view_executive');
  const modal = document.getElementById('profileEditModal');
  document.getElementById('pfErr').style.display = 'none';
  document.getElementById('pfMode').value = mode;
  document.getElementById('pfAvatarDataUrl').value = '';
  document.getElementById('pfPhotoInput').value = '';
  document.getElementById('pfNewPass').value = '';

  const rolesList = ws.all_roles || [
    { role_code: 'OWNER_ADMIN', name_en: 'Owner / Executive & CFO' },
    { role_code: 'FLEET_PARTNER', name_en: 'Yacht Equity Partner' },
    { role_code: 'CHIEF_ACCOUNTANT', name_en: 'Chief Accountant & Auditor' },
    { role_code: 'CASHIER_TREASURY', name_en: 'Cashier & Multi-Currency Safe' },
    { role_code: 'TECHNICAL_MANAGER', name_en: 'Technical Manager — Diving Center' },
    { role_code: 'OPERATIONS_MANAGER', name_en: 'Operations & Boat Dispatch' },
    { role_code: 'JETTY_SUPERVISOR', name_en: 'Jetty Supervisor, Gear & Photo' },
    { role_code: 'DIVE_INSTRUCTOR', name_en: 'PADI Instructor / Boat Captain' },
    { role_code: 'SALES_REP', name_en: 'Hotel Desk Sales Representative' },
    { role_code: 'CUSTOMER_CARE', name_en: 'Multilingual Concierge & CRM' }
  ];
  const roleSel = document.getElementById('pfRoleCode');
  roleSel.innerHTML = rolesList.map((r) => `<option value="${esc(r.role_code)}">${esc(r.role_code)} — ${esc(r.name_en)}</option>`).join('');

  document.getElementById('pfAdminScopeBox').style.display = isAdmin ? 'block' : 'none';

  if (mode === 'create') {
    document.getElementById('profModalTitle').textContent = '➕ Create New Staff User Profile';
    document.getElementById('pfCreateUsernameRow').style.display = 'grid';
    document.getElementById('pfPassResetCol').style.display = 'none';
    document.getElementById('pfTargetUser').value = '';
    document.getElementById('pfNewUsername').value = '';
    document.getElementById('pfInitPass').value = '';
    document.getElementById('pfNameEn').value = '';
    document.getElementById('pfNameAr').value = '';
    document.getElementById('pfTitleEn').value = '';
    document.getElementById('pfTitleAr').value = '';
    document.getElementById('pfPhone').value = '+20 ';
    document.getElementById('pfEmail').value = '';
    document.getElementById('pfBio').value = '';
    roleSel.value = 'SALES_REP';
    document.getElementById('pfBranchScope').value = 'CYRENE';
    document.getElementById('pfVesselScope').value = 'ALL';
    document.getElementById('pfRepScope').value = '';
    document.getElementById('pfPreviewBox').innerHTML = renderAvatarHtml({ display_name_en: 'New User' }, 64);
  } else {
    const target = ((ws.team_profiles || []).find((p) => p.username === username))
      || (STATE.user && STATE.user.username === username ? STATE.user : null);
    if (!target) return;
    document.getElementById('profModalTitle').textContent = `✏️ Edit Profile — @${target.username}`;
    document.getElementById('pfCreateUsernameRow').style.display = 'none';
    document.getElementById('pfPassResetCol').style.display = 'block';
    document.getElementById('pfTargetUser').value = target.username;
    document.getElementById('pfNameEn').value = target.display_name_en || '';
    document.getElementById('pfNameAr').value = target.display_name_ar || '';
    document.getElementById('pfTitleEn').value = target.job_title_en || '';
    document.getElementById('pfTitleAr').value = target.job_title_ar || '';
    document.getElementById('pfPhone').value = target.phone || '';
    document.getElementById('pfEmail').value = target.email || '';
    document.getElementById('pfBio').value = target.bio_notes || '';
    if (isAdmin) {
      roleSel.value = target.role_code || 'SALES_REP';
      document.getElementById('pfBranchScope').value = target.branch_scope || 'ALL';
      document.getElementById('pfVesselScope').value = target.vessel_scope || 'ALL';
      document.getElementById('pfRepScope').value = target.rep_scope || '';
    }
    document.getElementById('pfPreviewBox').innerHTML = renderAvatarHtml(target, 64);
  }

  modal.style.display = 'flex';
}

function closeProfileModal() {
  document.getElementById('profileEditModal').style.display = 'none';
}

function previewProfilePhoto(input) {
  if (!input.files || !input.files[0]) return;
  const file = input.files[0];
  const reader = new FileReader();
  reader.onload = (ev) => {
    const img = new Image();
    img.onload = () => {
      const size = 480;
      const canvas = document.createElement('canvas');
      canvas.width = size;
      canvas.height = size;
      const ctx = canvas.getContext('2d');
      const minSide = Math.min(img.width, img.height);
      const sx = Math.floor((img.width - minSide) / 2);
      const sy = Math.floor((img.height - minSide) * 0.25); // bias slightly toward top for portrait faces
      ctx.drawImage(img, sx, Math.max(0, sy), minSide, minSide, 0, 0, size, size);
      const dataUrl = canvas.toDataURL('image/jpeg', 0.88);
      document.getElementById('pfAvatarDataUrl').value = dataUrl;
      document.getElementById('pfPreviewBox').innerHTML = `<img src="${dataUrl}" class="avatar-circle" style="width:64px;height:64px;" alt="Preview">`;
    };
    img.src = ev.target.result;
  };
  reader.readAsDataURL(file);
}

async function submitProfileForm(e) {
  e.preventDefault();
  const errEl = document.getElementById('pfErr');
  errEl.style.display = 'none';
  const mode = document.getElementById('pfMode').value;
  const btn = document.getElementById('pfSaveBtn');
  btn.disabled = true;
  btn.textContent = '⏳ Saving...';

  const payload = {
    action: 'save_user_profile',
    mode,
    target_username: document.getElementById('pfTargetUser').value,
    username: document.getElementById('pfNewUsername').value.trim().toLowerCase(),
    display_name_en: document.getElementById('pfNameEn').value.trim(),
    display_name_ar: document.getElementById('pfNameAr').value.trim(),
    job_title_en: document.getElementById('pfTitleEn').value.trim(),
    job_title_ar: document.getElementById('pfTitleAr').value.trim(),
    phone: document.getElementById('pfPhone').value.trim(),
    email: document.getElementById('pfEmail').value.trim(),
    bio_notes: document.getElementById('pfBio').value.trim(),
    avatar_data_url: document.getElementById('pfAvatarDataUrl').value,
    new_password: mode === 'create'
      ? document.getElementById('pfInitPass').value
      : document.getElementById('pfNewPass').value
  };

  if (hasPerm('bi.view_executive')) {
    payload.role_code = document.getElementById('pfRoleCode').value;
    payload.branch_scope = document.getElementById('pfBranchScope').value;
    payload.vessel_scope = document.getElementById('pfVesselScope').value.trim() || 'ALL';
    payload.rep_scope = document.getElementById('pfRepScope').value.trim().toUpperCase();
  }

  try {
    const res = await apiPost(payload);
    if (!res.ok) {
      errEl.textContent = res.error || 'Could not save profile';
      errEl.style.display = 'block';
      return;
    }
    if (res.me) {
      STATE.user = res.me;
    }
    closeProfileModal();
    showToast(mode === 'create' ? `Created profile @${res.username}!` : `Saved profile @${res.username}!`);
    await loadUserData();
  } catch (err) {
    errEl.textContent = 'Network error: ' + err.message;
    errEl.style.display = 'block';
  } finally {
    btn.disabled = false;
    btn.textContent = '💾 Save User Profile';
  }
}

/* ================= F12: GUEST-SAFE TABLET PITCH, ALL SHARM/EGYPT TRIPS & 1-TAP BOOKING ================= */
function getSellerReferralSlug() {
  const u = STATE.user || {};
  if (u.referral_code) return String(u.referral_code);
  if (u.username && String(u.username).endsWith('.sales')) return String(u.username).replace(/\.sales$/i, '');
  return 'fady';
}

function copyTextPrompt(txt) {
  const val = String(txt || '');
  if (navigator.clipboard && navigator.clipboard.writeText) {
    navigator.clipboard.writeText(val).then(() => showToast('📋 Copied link to clipboard!')).catch(() => {});
  } else {
    showToast('Link ready: ' + val);
  }
}

function shareNativeOrCopy(url, titleTxt) {
  const cleanUrl = String(url || '');
  if (navigator.share) {
    navigator.share({ title: String(titleTxt || 'Sea College Sharm Trips'), url: cleanUrl }).catch(() => copyTextPrompt(cleanUrl));
  } else {
    copyTextPrompt(cleanUrl);
  }
}

function getUnifiedPitchItems(catObj) {
  const cat = catObj || STATE.sellerCatalog || {};
  const seen = new Set();
  const out = [];
  const pushItem = (raw, sourceTag) => {
    const code = String(raw.code || raw.id || '');
    if (!code || seen.has(code)) return;
    seen.add(code);
    out.push({ ...raw, code, _sourceTag: sourceTag });
  };
  (cat.excursions || []).forEach((x) => pushItem(x, 'EXCURSION'));
  (cat.items || []).forEach((x) => pushItem(x, 'DIVING'));
  (cat.operational_skus || []).forEach((x) => pushItem(x, 'OPS'));
  return out;
}

async function changePitchLang(lg) {
  STATE.pitchLang = lg;
  const res = await apiGet({ action: 'seller_catalog', lang: lg });
  if (res && res.ok) {
    STATE.sellerCatalog = res;
    renderApp();
  }
}

function getAdultChildUnitInCurr(item, curr) {
  const cat = STATE.sellerCatalog || {};
  const fx = cat.fx_rates || { EUR: 57, USD: 50, GBP: 65, EGP: 1 };
  const c = curr || STATE.pitchCurr || 'EUR';
  const adlEur = Number(item.adult_price_eur ?? item.price_eur ?? 35);
  const chEur = Number(item.child_price_eur ?? Math.round(adlEur * 0.5 * 2) / 2);
  const factor = c === 'EUR' ? 1 : (c === 'EGP' ? Number(fx.EUR || 57) : (Number(fx.EUR || 57) / Number(fx[c] || 50)));
  return {
    adult: Math.round(adlEur * factor * 100) / 100,
    child: Math.round(chEur * factor * 100) / 100,
    curr: c,
    sym: c === 'EUR' ? '€' : (c === 'USD' ? '$' : (c === 'GBP' ? '£' : ''))
  };
}

function formatPitchPrice(item) {
  const cur = STATE.pitchCurr || 'EUR';
  const u = getAdultChildUnitInCurr(item, cur);
  if (cur === 'EGP') return fmt(u.adult, 0) + ' EGP';
  return u.sym + fmt(u.adult, 0) + ' ' + cur;
}

function getSellerDiscountPolicy() {
  const isOwner = hasPerm('bi.view_executive');
  const p = (STATE.sellerCatalog && STATE.sellerCatalog.discount_policy)
    || (STATE.sellerWallet && STATE.sellerWallet.discount_policy)
    || { is_enabled: true, max_discount_pct: 20, max_discount_eur: 50 };
  return {
    is_enabled: isOwner ? true : Boolean(p.is_enabled),
    max_discount_pct: isOwner ? 80 : Number(p.max_discount_pct ?? 20),
    max_discount_eur: isOwner ? 500 : Number(p.max_discount_eur ?? 50)
  };
}

function calcClientDiscountForTrip(item, adl, ch, curr, discType, discVal) {
  const cat = STATE.sellerCatalog || {};
  const fx = cat.fx_rates || { EUR: 57, USD: 50, GBP: 65, EGP: 1 };
  const pol = getSellerDiscountPolicy();
  const u = getAdultChildUnitInCurr(item, curr);
  const listInCurr = Math.round((adl * u.adult + ch * u.child) * 100) / 100;
  const rawType = String(discType || 'NONE').toUpperCase();
  const rawVal = Math.max(0, Number(discVal || 0));
  if (!pol.is_enabled || listInCurr <= 0 || rawType === 'NONE' || rawVal <= 0) {
    return { listTotal: listInCurr, netTotal: listInCurr, discInCurr: 0, appliedType: 'NONE', appliedVal: 0, badge: '', clamped: false };
  }
  const currRateEgp = Number(fx[u.curr] || fx.EUR || 57);
  const fxEur = Number(fx.EUR || 57);
  const listEgp = listInCurr * currRateEgp;
  const isOutside = String(item.default_sale_mode || '').toUpperCase().includes('OUT');
  const supCostEgp = isOutside
    ? (adl * Number(item.adult_cost_egp || item.default_supplier_cost_egp || 0) + ch * Number(item.child_cost_egp || 0))
    : 0;
  const maxAboveVendorInCurr = Math.max(0, (listEgp - supCostEgp) / currRateEgp);

  let discInCurr = 0;
  let appliedVal = rawVal;
  let clamped = false;
  if (rawType === 'PERCENT') {
    if (appliedVal > pol.max_discount_pct) {
      appliedVal = pol.max_discount_pct;
      clamped = true;
    }
    discInCurr = listInCurr * (appliedVal / 100);
    if (discInCurr > maxAboveVendorInCurr) {
      discInCurr = maxAboveVendorInCurr;
      appliedVal = listInCurr > 0 ? Math.round((discInCurr / listInCurr) * 1000) / 10 : 0;
      clamped = true;
    }
  } else {
    const maxAllowedInCurr = (pol.max_discount_eur * fxEur) / currRateEgp;
    const halfCapInCurr = hasPerm('bi.view_executive') ? listInCurr : (listInCurr * 0.5);
    const ceilInCurr = Math.min(maxAllowedInCurr, halfCapInCurr, maxAboveVendorInCurr);
    discInCurr = Math.min(rawVal, Math.max(0, ceilInCurr));
    if (rawVal > discInCurr + 0.01) clamped = true;
    appliedVal = Math.round(discInCurr * 100) / 100;
  }
  discInCurr = Math.round(Math.max(0, discInCurr) * 100) / 100;
  const netTotal = Math.round(Math.max(0, listInCurr - discInCurr) * 100) / 100;
  if (discInCurr <= 0) {
    return { listTotal: listInCurr, netTotal: listInCurr, discInCurr: 0, appliedType: 'NONE', appliedVal: 0, badge: '', clamped };
  }
  const badge = rawType === 'PERCENT'
    ? `🎁 -${appliedVal}%`
    : `🎁 -${u.curr === 'EGP' ? fmt(appliedVal, 0) + ' EGP' : u.sym + fmt(appliedVal, 1)}`;
  return { listTotal: listInCurr, netTotal, discInCurr, appliedType: rawType, appliedVal, badge, clamped };
}

function buildAttributedProductUrl(item) {
  const slug = getSellerReferralSlug();
  const code = String((item && (item.code || item.id)) || '');
  const lg = STATE.pitchLang && STATE.pitchLang !== 'en' ? ('/' + encodeURIComponent(STATE.pitchLang)) : '';
  return `https://seacollegediveclub.com${lg}/s/${encodeURIComponent(slug)}${code ? '/' + encodeURIComponent(code) : ''}`;
}

function syncProductQrModalShareTargets(item, url, promoLabel = '') {
  const uPrice = getAdultChildUnitInCurr(item, STATE.pitchCurr);
  const chTxt = uPrice.curr === 'EGP' ? `${fmt(uPrice.child, 0)} EGP` : `${uPrice.sym}${fmt(uPrice.child, 0)}`;
  document.getElementById('pqrUrlTxt').textContent = url;
  const svgHtml = (window.SCQR && typeof window.SCQR.toSvg === 'function')
    ? window.SCQR.toSvg(url, { size: 220 })
    : `<div style="color:#041322;padding:16px;font-weight:700;">${esc(url)}</div>`;
  document.getElementById('pqrSvgWrap').innerHTML = svgHtml;
  const promoLine = promoLabel ? `\n🎁 *Special VIP Discount Included: ${promoLabel}*` : '';
  const msg = `🌊 *Sea College Sharm El Sheikh — Official Concierge Offer*\n✨ *${item.name || item.name_en}*${promoLine}\n👤 Adult: ${formatPitchPrice(item)} | 🧒 Child: ${chTxt} | 👶 Infant (<3 yrs): FREE\n🚐 Hotel Pickup (${STATE.pitchHotel || 'Hotel'}): ${STATE.pitchPickup || '07:55–08:10'}\n✅ View photos & confirm your booking anytime:\n${url}`;
  document.getElementById('pqrWaBtn').href = 'https://wa.me/?text=' + encodeURIComponent(msg);
  const fbBtn = document.getElementById('pqrFbBtn');
  if (fbBtn) fbBtn.href = 'https://www.facebook.com/sharer/sharer.php?u=' + encodeURIComponent(url);
  const tgBtn = document.getElementById('pqrTgBtn');
  if (tgBtn) tgBtn.href = 'https://t.me/share/url?url=' + encodeURIComponent(url) + '&text=' + encodeURIComponent((item.name || item.name_en || '') + (promoLabel ? ` (${promoLabel})` : ''));
}

function openProductQrModal(itemCode) {
  const all = getUnifiedPitchItems(STATE.sellerCatalog);
  const item = all.find((x) => String(x.code || x.id) === String(itemCode)) || all[0];
  if (!item) return;
  const code = String(item.code || item.id || '');
  document.getElementById('pqrItemCode').value = code;
  const pol = getSellerDiscountPolicy();
  const promoRow = document.getElementById('pqrPromoControls');
  if (promoRow) promoRow.style.display = pol.is_enabled ? 'block' : 'none';

  const dTypeEl = document.getElementById('pqrDiscType');
  const dValEl = document.getElementById('pqrDiscVal');
  if (dTypeEl && dValEl) {
    dTypeEl.value = pol.is_enabled && STATE.pitchDiscType !== 'NONE' ? STATE.pitchDiscType : 'NONE';
    dValEl.value = pol.is_enabled && STATE.pitchDiscType !== 'NONE' ? String(STATE.pitchDiscVal || 0) : '0';
  }

  const url = buildAttributedProductUrl(item);
  const uPrice = getAdultChildUnitInCurr(item, STATE.pitchCurr);
  const chTxt = uPrice.curr === 'EGP' ? `${fmt(uPrice.child, 0)} EGP` : `${uPrice.sym}${fmt(uPrice.child, 0)}`;
  document.getElementById('pqrTitle').textContent = '📱 ' + (item.name || item.name_en || 'Scan or Share Booking Link');
  document.getElementById('pqrSub').textContent = `Adult: ${formatPitchPrice(item)} • Child: ${chTxt} • Infant (<3): FREE • Pickup: ${STATE.pitchPickup || '07:55–08:10'}`;
  syncProductQrModalShareTargets(item, url, '');
  document.getElementById('productQrModal').style.display = 'flex';
  if (pol.is_enabled && STATE.pitchDiscType !== 'NONE' && Number(STATE.pitchDiscVal || 0) > 0) {
    applyPromoToProductQrModal();
  }
}

async function applyPromoToProductQrModal() {
  const code = document.getElementById('pqrItemCode').value;
  const all = getUnifiedPitchItems(STATE.sellerCatalog);
  const item = all.find((x) => String(x.code || x.id) === String(code)) || all[0];
  if (!item) return;
  const dType = document.getElementById('pqrDiscType').value || 'NONE';
  const dVal = Math.max(0, Number(document.getElementById('pqrDiscVal').value || 0));
  if (dType === 'NONE' || dVal <= 0) {
    syncProductQrModalShareTargets(item, buildAttributedProductUrl(item), '');
    return;
  }
  const res = await apiPost({
    action: 'create_promo_share_link',
    trip_code: code,
    lang: STATE.pitchLang || 'en',
    discount_type: dType,
    discount_value: dVal,
    discount_currency: 'EUR'
  });
  if (!res || !res.ok) {
    alert((res && res.error) || 'Could not generate promo link');
    return;
  }
  if (res.was_clamped) {
    document.getElementById('pqrDiscVal').value = String(res.discount_value);
    showToast(`ℹ️ Capped to policy max: ${res.discount_type === 'PERCENT' ? res.discount_value + '%' : '€' + res.discount_value}`);
  } else {
    showToast('🎁 Signed Special Promo QR & Link Ready!');
  }
  const lbl = res.discount_type === 'PERCENT' ? `-${res.discount_value}% Off` : `-€${res.discount_value} Off`;
  syncProductQrModalShareTargets(item, res.promo_url, lbl);
}

async function sharePitchWhatsApp(itemCode) {
  const all = getUnifiedPitchItems(STATE.sellerCatalog);
  const item = all.find((x) => String(x.code || x.id) === String(itemCode));
  if (!item) return;
  const code = String(item.code || item.id || '');
  let url = buildAttributedProductUrl(item);
  const adl = Math.max(1, Number(STATE.pitchPax || 2));
  const ch = Math.max(0, Number(STATE.pitchChildren || 0));
  const inf = Math.max(0, Number(STATE.pitchInfants || 0));
  const uPrice = getAdultChildUnitInCurr(item, STATE.pitchCurr);
  const dCalc = calcClientDiscountForTrip(item, adl, ch, STATE.pitchCurr, STATE.pitchDiscType, STATE.pitchDiscVal);
  if (dCalc.discInCurr > 0) {
    const pRes = await apiPost({
      action: 'create_promo_share_link',
      trip_code: code,
      lang: STATE.pitchLang || 'en',
      discount_type: dCalc.appliedType,
      discount_value: dCalc.appliedVal,
      discount_currency: STATE.pitchCurr
    });
    if (pRes && pRes.ok && pRes.promo_url) url = pRes.promo_url;
  }
  const totTxt = uPrice.curr === 'EGP' ? `${fmt(dCalc.netTotal, 0)} EGP` : `${uPrice.sym}${fmt(dCalc.netTotal, 0)} ${uPrice.curr}`;
  const promoNote = dCalc.discInCurr > 0 ? ` (${dCalc.badge} Special Offer!)` : '';
  const msg = `🌊 *Sea College Sharm El Sheikh — Personal Trip Proposal*\n`
    + `✨ *${item.name || item.name_en}*\n`
    + `👥 Group: ${adl} Adults${ch > 0 ? ` + ${ch} Kids` : ''}${inf > 0 ? ` + ${inf} Infants (FREE)` : ''} • Total: *${totTxt}*${promoNote}\n`
    + `🏨 Hotel: ${STATE.pitchHotel || 'Sharm Resort'} (Pickup: ${STATE.pitchPickup || '07:55–08:10'})\n`
    + `📲 Take your time & confirm your booking directly via my link:\n${url}`;
  window.open('https://wa.me/?text=' + encodeURIComponent(msg), '_blank', 'noopener');
}

let CURRENT_FBK_ITEM = null;
function setFastBookQuickDate(offsetDays) {
  const dt = new Date(Date.now() + Number(offsetDays || 0) * 86400000);
  const iso = dt.toISOString().slice(0, 10);
  const el = document.getElementById('fbkDate');
  if (el) el.value = iso;
}

function stepFastBookField(elId, delta, minVal = 0, resetDeposit = true) {
  const el = document.getElementById(elId);
  if (!el) return;
  const nxt = Math.max(minVal, Math.min(60, Number(el.value || 0) + delta));
  el.value = String(nxt);
  recalcFastBookGuestTotal(resetDeposit);
}

function setFastBookQuickDeposit(mode) {
  if (!CURRENT_FBK_ITEM) return;
  const dCalc = getFastBookComputedDiscount();
  const depEl = document.getElementById('fbkDepAmt');
  if (!depEl) return;
  if (mode === 'FULL') {
    depEl.value = String(dCalc.netTotal);
  } else {
    depEl.value = String(Math.min(dCalc.netTotal, Math.max(0, Number(mode || 0))));
  }
  recalcFastBookRestFromDeposit();
}

function setFastBookPresetDiscount(dType, dVal) {
  const tEl = document.getElementById('fbkDiscType');
  const vEl = document.getElementById('fbkDiscVal');
  if (tEl) tEl.value = dType;
  if (vEl) vEl.value = String(dVal);
  recalcFastBookGuestTotal(true);
}

function stepPitchPax(kind, delta) {
  if (kind === 'adl') STATE.pitchPax = Math.max(1, Math.min(40, Number(STATE.pitchPax || 2) + delta));
  if (kind === 'ch') STATE.pitchChildren = Math.max(0, Math.min(30, Number(STATE.pitchChildren || 0) + delta));
  if (kind === 'inf') STATE.pitchInfants = Math.max(0, Math.min(15, Number(STATE.pitchInfants || 0) + delta));
  renderApp();
}

function selectQuickPitchHotel(hName, pickWin) {
  STATE.pitchHotel = hName;
  if (pickWin) STATE.pitchPickup = pickWin;
  renderApp();
}

function isSafariPitchItem(item) {
  if (!item) return false;
  const cg = String(item.category_group || item.category_key || '').toLowerCase();
  const cd = String(item.code || item.id || '').toLowerCase();
  return (cg.includes('safari') || cd.includes('safari')) && !cd.includes('horse');
}

function getActiveSafariSpecFromState() {
  const sp = STATE.fbkSafariSpec || {};
  const out = {};
  let hasAny = false;
  Object.keys(sp).forEach((k) => {
    const q = Math.max(0, Math.floor(Number(sp[k] || 0)));
    if (q > 0) {
      out[k] = q;
      hasAny = true;
    }
  });
  return hasAny ? out : null;
}

function renderFastBookSafariBuilder() {
  const row = document.getElementById('fbkSafariBuilderRow');
  const grid = document.getElementById('fbkSafariBuilderGrid');
  if (!row || !grid) return;
  if (!isSafariPitchItem(CURRENT_FBK_ITEM)) {
    row.style.display = 'none';
    return;
  }
  row.style.display = 'block';
  const cat = STATE.sellerCatalog || {};
  const variants = cat.safari_variants || [];
  const ar = STATE.lang === 'ar';
  const icons = {
    single_quad: '🏍️',
    double_quad: '🏍️🏍️',
    buggy_2pax: '🏎️',
    buggy_4pax: '🚙',
    camel_safari: '🐪',
    camel_1hr: '🐪⏱️',
    star_gazing: '🔭',
    bedouin_dinner: '🍖',
    vip_bedouin_dinner: '👑',
    private_guide: '🧭'
  };
  grid.innerHTML = variants.map((v) => {
    const fld = String(v.spec_field || '');
    const qty = Math.max(0, Number((STATE.fbkSafariSpec || {})[fld] || 0));
    const lbl = ar
      ? String(v.name_ar || v.name_en).split('(')[0].trim()
      : String(v.name_en || v.item_code).split('(')[0].trim();
    return `
      <div style="display:flex;align-items:center;justify-content:space-between;gap:6px;padding:6px 8px;border-radius:9px;background:${qty > 0 ? 'rgba(245,158,11,0.18)' : 'rgba(6,21,38,0.75)'};border:1px solid ${qty > 0 ? 'rgba(251,191,36,0.6)' : 'var(--border)'};">
        <div style="min-width:0;">
          <div style="font-size:11.5px;font-weight:800;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${icons[fld] || '🏜️'} ${esc(lbl)}</div>
          <div style="font-size:10.5px;color:#7dd3fc;">€${fmt(v.unit_sell_eur, 0)}</div>
        </div>
        <div class="stepper-wrap" style="padding:1px 3px;">
          <button type="button" class="stepper-btn" style="width:26px;height:26px;font-size:14px;" onclick="stepFastBookSafari('${esc(fld)}', -1)">−</button>
          <span style="min-width:20px;text-align:center;font-size:12.5px;font-weight:900;">${qty}</span>
          <button type="button" class="stepper-btn" style="width:26px;height:26px;font-size:14px;" onclick="stepFastBookSafari('${esc(fld)}', 1)">+</button>
        </div>
      </div>
    `;
  }).join('');
}

function stepFastBookSafari(field, delta) {
  if (!STATE.fbkSafariSpec) STATE.fbkSafariSpec = {};
  const next = Math.max(0, Math.min(30, Number(STATE.fbkSafariSpec[field] || 0) + delta));
  STATE.fbkSafariSpec[field] = next;
  renderFastBookSafariBuilder();
  recalcFastBookGuestTotal(true);
}

function resetFastBookSafariSpec() {
  STATE.fbkSafariSpec = {};
  renderFastBookSafariBuilder();
  recalcFastBookGuestTotal(true);
}

function openFastBookModal(itemCode) {
  const cat = STATE.sellerCatalog || {};
  const all = getUnifiedPitchItems(cat);
  const item = all.find((x) => String(x.code || x.id) === String(itemCode)) || all[0];
  if (!item) return;
  CURRENT_FBK_ITEM = item;
  STATE.fbkSafariSpec = {};
  document.getElementById('fbkResultBox').style.display = 'none';
  document.getElementById('fbkTitle').textContent = `⚡ Guest Booking: ${item.name || item.name_en}`;
  document.getElementById('fbkProdCode').value = String(item.code || item.id);
  const hotels = cat.hotels || [];
  const hSel = document.getElementById('fbkHotel');
  hSel.innerHTML = hotels.map((h) => `<option value="${esc(h.name)}" data-pick="${esc(h.pickup_window)}" ${h.name === STATE.pitchHotel ? 'selected' : ''}>${esc(h.name)} (${esc(h.pickup_window)})</option>`).join('');
  document.getElementById('fbkPick').value = STATE.pitchPickup || '07:55–08:10';
  document.getElementById('fbkAdl').value = String(Math.max(1, Number(STATE.pitchPax || 2)));
  document.getElementById('fbkCh').value = String(Math.max(0, Number(STATE.pitchChildren || 0)));
  document.getElementById('fbkInf').value = String(Math.max(0, Number(STATE.pitchInfants || 0)));
  const cur = STATE.pitchCurr || 'EUR';
  document.getElementById('fbkDepCur').value = cur;
  document.getElementById('fbkRestCur').value = cur;

  const pol = getSellerDiscountPolicy();
  const dRow = document.getElementById('fbkDiscountRow');
  if (dRow) dRow.style.display = pol.is_enabled ? 'block' : 'none';
  const emEl = document.getElementById('fbkEmail');
  if (emEl) emEl.value = '';
  document.getElementById('fbkDiscType').value = pol.is_enabled ? (STATE.pitchDiscType || 'NONE') : 'NONE';
  document.getElementById('fbkDiscVal').value = pol.is_enabled && STATE.pitchDiscType !== 'NONE' ? String(STATE.pitchDiscVal || 0) : '0';
  document.getElementById('fbkDiscReason').value = '';

  renderFastBookSafariBuilder();
  recalcFastBookGuestTotal(true);
  document.getElementById('fastBookModal').style.display = 'flex';
}

function syncFastBookCurrency(newCur) {
  document.getElementById('fbkRestCur').value = newCur;
  recalcFastBookGuestTotal(true);
}

function getFastBookComputedDiscount() {
  const cur = document.getElementById('fbkDepCur').value || 'EUR';
  const adl = Math.max(1, Number(document.getElementById('fbkAdl').value || 1));
  const ch = Math.max(0, Number(document.getElementById('fbkCh').value || 0));
  const dType = document.getElementById('fbkDiscType') ? document.getElementById('fbkDiscType').value : 'NONE';
  const dVal = document.getElementById('fbkDiscVal') ? Number(document.getElementById('fbkDiscVal').value || 0) : 0;

  const activeSaf = getActiveSafariSpecFromState();
  if (activeSaf && isSafariPitchItem(CURRENT_FBK_ITEM)) {
    const variants = (STATE.sellerCatalog && STATE.sellerCatalog.safari_variants) || [];
    let safEur = 0;
    variants.forEach((v) => {
      const q = Number(activeSaf[v.spec_field] || 0);
      if (q > 0) safEur += q * Number(v.unit_sell_eur || 0);
    });
    if (safEur > 0) {
      const synthItem = Object.assign({}, CURRENT_FBK_ITEM, { price_eur: safEur, child_price_eur: 0 });
      return calcClientDiscountForTrip(synthItem, 1, 0, cur, dType, dVal);
    }
  }
  return calcClientDiscountForTrip(CURRENT_FBK_ITEM, adl, ch, cur, dType, dVal);
}

function recalcFastBookGuestTotal(resetDepositFull = false) {
  if (!CURRENT_FBK_ITEM) return;
  const dCalc = getFastBookComputedDiscount();
  const tot = dCalc.netTotal;
  if (resetDepositFull) {
    document.getElementById('fbkDepAmt').value = String(tot);
    document.getElementById('fbkRestAmt').value = '0';
  } else {
    recalcFastBookRestFromDeposit();
    return;
  }
  recalcFastBookSummaryBox();
}

function recalcFastBookRestFromDeposit() {
  if (!CURRENT_FBK_ITEM) return;
  const cur = document.getElementById('fbkDepCur').value || 'EUR';
  const dCalc = getFastBookComputedDiscount();
  const tot = dCalc.netTotal;
  const dep = Math.max(0, Number(document.getElementById('fbkDepAmt').value || 0));
  const rest = Math.max(0, Math.round((tot - dep) * 100) / 100);
  document.getElementById('fbkRestCur').value = cur;
  document.getElementById('fbkRestAmt').value = String(rest);
  recalcFastBookSummaryBox();
}

function recalcFastBookSummaryBox() {
  if (!CURRENT_FBK_ITEM) return;
  const cur = document.getElementById('fbkDepCur').value || 'EUR';
  const restCur = document.getElementById('fbkRestCur').value || cur;
  const u = getAdultChildUnitInCurr(CURRENT_FBK_ITEM, cur);
  const adl = Math.max(1, Number(document.getElementById('fbkAdl').value || 1));
  const ch = Math.max(0, Number(document.getElementById('fbkCh').value || 0));
  const inf = Math.max(0, Number(document.getElementById('fbkInf').value || 0));
  const dCalc = getFastBookComputedDiscount();
  const dep = Math.max(0, Number(document.getElementById('fbkDepAmt').value || 0));
  const rest = Math.max(0, Number(document.getElementById('fbkRestAmt').value || 0));
  const activeSaf = getActiveSafariSpecFromState();
  let safLine = '';
  if (activeSaf && isSafariPitchItem(CURRENT_FBK_ITEM)) {
    const variants = (STATE.sellerCatalog && STATE.sellerCatalog.safari_variants) || [];
    const parts = [];
    variants.forEach((v) => {
      const q = Number(activeSaf[v.spec_field] || 0);
      if (q > 0) parts.push(`${q}× ${String(v.name_en || v.item_code).split('(')[0].trim()}`);
    });
    if (parts.length) safLine = `<div style="color:#fde68a;font-weight:800;">🏜️ Safari Selection: ${esc(parts.join(' + '))}</div>`;
  }
  const priceLine = dCalc.discInCurr > 0
    ? ` = <s style="opacity:0.65;">${u.sym}${fmt(dCalc.listTotal, 1)}</s> <b class="pos">${u.sym}${fmt(dCalc.netTotal, 1)} ${esc(cur)}</b> <span style="color:#fcd34d;font-weight:800;">(${esc(dCalc.badge)} Special Offer!)</span>`
    : ` = <b>${u.sym}${fmt(dCalc.netTotal, 1)} ${esc(cur)}</b>`;
  document.getElementById('fbkGuestSummary').innerHTML =
    safLine
    + `🌊 <b>Trip Summary:</b> ${adl} Adult` + (!activeSaf ? ` (${u.sym}${fmt(u.adult, 0)})` : '')
    + (ch > 0 ? ` + ${ch} Child` + (!activeSaf ? ` (${u.sym}${fmt(u.child, 0)})` : '') : '')
    + ` + ${inf} Infant (<span class="pos">FREE &lt;3 yrs</span>)`
    + `${priceLine}<br>`
    + `✅ Deposit Paid Now: <b class="pos">${fmt(dep, 1)} ${esc(cur)}</b> • Remaining at Pickup Time: <b style="color:${rest > 0 ? '#fcd34d' : '#34d399'};">${fmt(rest, 1)} ${esc(restCur)}</b>`;
}

async function submitFastBookForm(e) {
  e.preventDefault();
  const btn = document.getElementById('fbkSubmitBtn');
  btn.disabled = true;
  btn.textContent = '⏳ Issuing Boarding Pass...';
  try {
    const dCalc = getFastBookComputedDiscount();
    const cur = document.getElementById('fbkDepCur').value || 'EUR';
    const guestName = document.getElementById('fbkGuest').value.trim();
    const guestPhone = document.getElementById('fbkPhone').value.trim();
    const guestEmail = document.getElementById('fbkEmail') ? document.getElementById('fbkEmail').value.trim() : '';
    const tripDate = document.getElementById('fbkDate').value;
    const hotelName = document.getElementById('fbkHotel').value;
    const roomNo = document.getElementById('fbkRoom').value.trim();
    const pickWin = document.getElementById('fbkPick').value.trim();
    const depNow = Number(document.getElementById('fbkDepAmt').value || 0);
    const restLater = Number(document.getElementById('fbkRestAmt').value || 0);
    const restCurr = document.getElementById('fbkRestCur').value;
    const activeSaf = isSafariPitchItem(CURRENT_FBK_ITEM) ? getActiveSafariSpecFromState() : null;
    const payload = {
      action: 'create_voucher',
      deduplicate_client_activity: 1,
      guest_name: guestName,
      guest_phone: guestPhone,
      guest_email: guestEmail,
      lang: STATE.pitchLang || 'en',
      trip_date: tripDate,
      nationality: document.getElementById('fbkNat').value.trim(),
      hotel_name: hotelName,
      room_no: roomNo,
      pickup_time: pickWin,
      product_code: document.getElementById('fbkProdCode').value,
      adults: Number(document.getElementById('fbkAdl').value || 1),
      children: Number(document.getElementById('fbkCh').value || 0),
      infants: Number(document.getElementById('fbkInf').value || 0),
      discount_type: dCalc.appliedType,
      discount_value: dCalc.appliedVal,
      discount_currency: cur,
      discount_reason: document.getElementById('fbkDiscReason') ? document.getElementById('fbkDiscReason').value.trim() : '',
      deposit_amount: depNow,
      deposit_currency: cur,
      deposit_payment_method: document.getElementById('fbkDepMethod') ? document.getElementById('fbkDepMethod').value : 'HELD_BY_SELLER',
      deposit_evidence_ref: document.getElementById('fbkDepRef') ? document.getElementById('fbkDepRef').value.trim() : '',
      rest_amount: restLater,
      rest_currency: restCurr
    };
    if (activeSaf) {
      payload.safari_spec = activeSaf;
    }
    const res = await apiPost(payload);
    if (!res.ok) {
      alert(res.error || 'Could not create voucher');
      return;
    }
    const rBox = document.getElementById('fbkResultBox');
    const ga = res.guest_account || {};
    const qrSvg = (window.SCQR && typeof window.SCQR.toSvg === 'function')
      ? `<div class="qr-box" style="margin:8px auto;">${window.SCQR.toSvg(String(res.qr_token || res.voucher_no), { size: 150 })}</div>`
      : '';
    const waDigitsGuest = waDigits(guestPhone);
    const passMsg = `🌊 *Sea College Sharm El Sheikh — Official Boarding Voucher*\n`
      + `🎫 Voucher: *${res.voucher_no}* (${res.qr_token})\n`
      + `✨ Trip: *${(CURRENT_FBK_ITEM && (CURRENT_FBK_ITEM.name || CURRENT_FBK_ITEM.name_en)) || 'Sharm Trip'}*\n`
      + `📅 Date: *${tripDate}* • 🚐 Pickup: *${pickWin}* (${hotelName}${roomNo ? ' #' + roomNo : ''})\n`
      + `💵 Paid Deposit: *${fmt(depNow, 1)} ${cur}* • Balance at Pickup: *${fmt(restLater, 1)} ${restCurr}*`
      + (ga.guest_username && ga.initial_password ? `\n\n🔐 *Your VIP Club App Account (Book Future Trips):*\n🔗 https://seacollegediveclub.com/app\n👤 Login: *${ga.guest_email || ga.guest_username}*\n🔑 Password: *${ga.initial_password}*` : '');
    const waHref = `https://wa.me/${waDigitsGuest.length >= 8 ? waDigitsGuest : ''}?text=${encodeURIComponent(passMsg)}`;
    rBox.style.display = 'block';
    rBox.innerHTML = `
      <div style="font-size:15px;font-weight:900;color:var(--teal);">✅ Booking Confirmed — Voucher ${esc(res.voucher_no)}</div>
      <div style="font-size:12px;margin-top:4px;">Pickup Window: <b>${esc(pickWin)}</b> • Guests: <b>${Number(res.adults || 1)} Adults${Number(res.children || 0) > 0 ? ` + ${res.children} Kids` : ''}${Number(res.infants || 0) > 0 ? ` + ${res.infants} Infants` : ''}</b>${Number(res.discount_egp || 0) > 0 ? ` • <span style="color:#fcd34d;">🎁 Special Discount Applied</span>` : ''}</div>
      ${ga.guest_username ? `
        <div style="margin-top:7px;padding:7px 10px;border-radius:9px;background:rgba(0,210,255,0.1);border:1px solid rgba(0,210,255,0.35);font-size:11.5px;color:#e0f2fe;">
          🔐 <b>Verified Guest Account Active:</b> <code>@${esc(ga.guest_username)}</code>
          ${ga.email_sent
            ? ` • <span style="color:#34d399;font-weight:800;">📧 Login Emailed to ${esc(ga.guest_email)}!</span>`
            : ` • <button type="button" class="btn" style="padding:2px 8px;font-size:11px;margin-left:4px;" onclick="promptAndSendGuestLoginEmail('${esc(res.voucher_no)}', '${esc(ga.guest_username)}', '')">📧 Add Email &amp; Send Login</button>`}
        </div>
      ` : ''}
      ${qrSvg}
      <div style="font-size:11px;color:var(--muted);margin-bottom:8px;">Digital Boarding Pass: ${esc(res.qr_token)}</div>
      <a href="${esc(waHref)}" target="_blank" rel="noopener" class="btn btn-emerald" style="justify-content:center;padding:10px 16px;font-size:13.5px;font-weight:900;">💬 Send Boarding Pass &amp; VIP Login on WhatsApp</a>
    `;
    showToast(`✅ Booking ${res.voucher_no} Confirmed${ga.email_sent ? ' + Login Email Sent!' : '!'}`);
    STATE.sellerWallet = null;
    const wp = { action: 'seller_wallet', month: STATE.walletMonth };
    if (STATE.walletSeller) wp.seller = STATE.walletSeller;
    apiGet(wp).then((w) => { if (w && w.ok) STATE.sellerWallet = w; });
    apiGet({ action: 'role_workspace' }).then((w) => { if (w && w.ok) STATE.ws = w; });
    if (hasPerm('crm.manage_leads_ads', 'bi.view_executive')) {
      apiGet({ action: 'marketing_guest_accounts', filter: STATE.guestCrmFilter || 'all' }).then((g) => { if (g && g.ok) STATE.guestCrm = g; });
    }
  } finally {
    btn.disabled = false;
    btn.textContent = '🎫 تأكيد الحجز وإصدار الباركود • Confirm Booking';
  }
}

function setPitchDiscount(dType, dVal) {
  STATE.pitchDiscType = dType;
  STATE.pitchDiscVal = Math.max(0, Number(dVal || 0));
  renderApp();
}

function renderSellerPitchTab(ar) {
  const cat = STATE.sellerCatalog || {};
  const hotels = cat.hotels || [];
  const langs = cat.languages || ['en', 'ru', 'it', 'pl', 'de', 'fr', 'ar', 'zh'];
  const langLabels = { en: '🇬🇧 EN', ru: '🇷🇺 RU', it: '🇮🇹 IT', pl: '🇵🇱 PL', de: '🇩🇪 DE', fr: '🇫🇷 FR', ar: '🇪🇬 AR', zh: '🇨🇳 ZH' };
  const discPol = getSellerDiscountPolicy();

  const selectedHotelObj = hotels.find((h) => h.name === STATE.pitchHotel) || hotels[0] || { name: 'Cyrene Sharm Hotel', pickup_window: '07:55–08:10', zone_label: 'Montazah / Ras Nasrani' };
  STATE.pitchPickup = selectedHotelObj.pickup_window || '07:55–08:10';

  const combined = getUnifiedPitchItems(cat);

  const catTiles = [
    ['ALL', '🌟', ar ? `الكل (${combined.length})` : `All (${combined.length})`],
    ['snorkeling', '🏝️', ar ? 'مراكب ووايت' : 'Boat & White'],
    ['desert-safari', '🏜️', ar ? 'سفاري وباجي' : 'Quad Safari'],
    ['intro-diving', '🤿', ar ? 'غطس مبتدئ' : 'Intro Dive'],
    ['cairo-luxor', '✈️', ar ? 'القاهرة والأقصر' : 'Cairo & Luxor'],
    ['sinai-dahab', '⛰️', ar ? 'كاترين ودهب' : 'Moses & Dahab'],
    ['marine-family', '🐬', ar ? 'دولفين وغواصة' : 'Dolphin & Sub'],
    ['watersports', '🪂', ar ? 'ألعاب مائية' : 'Watersports'],
    ['daily-diving', '🚤', ar ? 'غطس محترفين' : 'Pro Dives'],
    ['padi-courses', '🎓', ar ? 'كورسات PADI' : 'PADI Courses'],
    ['equipment', '🤿', ar ? 'معدات الغوص' : 'Dive Gear']
  ];

  const qLow = String(STATE.pitchQuery || '').trim().toLowerCase();
  const filtered = combined.filter((it) => {
    const itemCat = String(it.category || it.category_group || it.category_key || '');
    if (STATE.pitchCat !== 'ALL' && itemCat !== STATE.pitchCat) return false;
    if (!qLow) return true;
    const hay = `${it.name || ''} ${it.name_en || ''} ${it.name_ar || ''} ${it.summary || ''} ${it.category_label || ''} ${it.code || ''}`.toLowerCase();
    return hay.includes(qLow);
  });

  const slug = getSellerReferralSlug();
  const brochureUrl = 'https://seacollegediveclub.com' + (STATE.pitchLang && STATE.pitchLang !== 'en' ? '/' + encodeURIComponent(STATE.pitchLang) : '') + '/s/' + encodeURIComponent(slug);
  const adlCount = Math.max(1, Number(STATE.pitchPax || 2));
  const chCount = Math.max(0, Number(STATE.pitchChildren || 0));
  const infCount = Math.max(0, Number(STATE.pitchInfants || 0));

  const quickHotels = hotels.filter((h) => /cyrene|dreams|fayrouz|jaz|sunrise|rixos/i.test(String(h.name || ''))).slice(0, 5);
  const hQueryLow = String(STATE.pitchHotelSearch || '').trim().toLowerCase();
  const visibleHotels = hQueryLow
    ? hotels.filter((h) => String(h.name || '').toLowerCase().includes(hQueryLow))
    : hotels;

  return `
    <!-- ZERO-SCROLL COMPACT CONCIERGE BAR (Trips Appear Immediately Above the Fold!) -->
    <div class="card" style="padding:11px 13px;margin-bottom:10px;background:linear-gradient(135deg,rgba(0,210,255,0.14),rgba(16,185,129,0.09));">
      <!-- Row 1: Guest Language Flags + Currency + 1-Tap WhatsApp Brochure -->
      <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:8px;">
        <div class="seg-group" style="gap:2px;">
          ${langs.map((lg) => `<button type="button" class="seg-btn ${STATE.pitchLang === lg ? 'active' : ''}" style="padding:5px 8px;font-size:11.5px;" onclick="changePitchLang('${esc(lg)}')">${langLabels[lg] || esc(lg.toUpperCase())}</button>`).join('')}
        </div>
        <div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;">
          <div class="seg-group">
            ${['EUR', 'USD', 'GBP', 'EGP'].map((c) => `<button type="button" class="seg-btn ${STATE.pitchCurr === c ? 'active' : ''}" style="padding:5px 9px;font-size:11.5px;" onclick="STATE.pitchCurr='${c}';renderApp();">${c}</button>`).join('')}
          </div>
          <a class="btn btn-emerald" style="padding:6px 11px;" href="https://wa.me/?text=${encodeURIComponent('🌴 Explore all Sharm El Sheikh Boat, Diving, Safari & Cairo Trips and confirm your booking anytime with me: ' + brochureUrl)}" target="_blank" rel="noopener">💬 ${ar ? 'إرسال الكتالوج واتساب' : 'WhatsApp All Trips'}</a>
        </div>
      </div>

      <!-- Row 2: 1-Tap Summary Pills + Special Discount Presets + Expandable Hotel/Guest Touch Drawer -->
      <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;">
        <div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;">
          <button type="button" class="btn ${STATE.pitchDrawerOpen ? 'btn-primary' : ''}" style="padding:6px 11px;font-size:12px;" onclick="STATE.pitchDrawerOpen=!STATE.pitchDrawerOpen;renderApp();">
            🏨 ${esc(selectedHotelObj.name)} (🕒 ${esc(STATE.pitchPickup)}) • 👨‍👩‍👧 ${adlCount}A${chCount > 0 ? `+${chCount}C` : ''}${infCount > 0 ? `+${infCount}I` : ''} ▾
          </button>
          <div class="stepper-wrap">
            <button type="button" class="stepper-btn" style="width:30px;height:30px;font-size:16px;" onclick="stepPitchPax('adl', -1)">−</button>
            <span style="font-size:12px;font-weight:900;padding:0 4px;">👤 ${adlCount}</span>
            <button type="button" class="stepper-btn" style="width:30px;height:30px;font-size:16px;" onclick="stepPitchPax('adl', 1)">+</button>
          </div>
          <div class="stepper-wrap">
            <button type="button" class="stepper-btn" style="width:30px;height:30px;font-size:16px;" onclick="stepPitchPax('ch', -1)">−</button>
            <span style="font-size:12px;font-weight:900;padding:0 4px;">🧒 ${chCount}</span>
            <button type="button" class="stepper-btn" style="width:30px;height:30px;font-size:16px;" onclick="stepPitchPax('ch', 1)">+</button>
          </div>
        </div>

        ${discPol.is_enabled ? `
          <div id="pitchSpecialDiscountBar" style="display:flex;gap:5px;align-items:center;flex-wrap:wrap;">
            <span style="font-size:11.5px;font-weight:800;color:#fde68a;">🎁 ${ar ? 'خصم سريع:' : 'Offer:'}</span>
            <button type="button" class="btn ${STATE.pitchDiscType === 'NONE' ? 'btn-primary' : ''}" style="padding:4px 9px;font-size:11.5px;" onclick="setPitchDiscount('NONE', 0)">${ar ? 'عادي' : '0%'}</button>
            <button type="button" class="btn ${STATE.pitchDiscType === 'PERCENT' && Number(STATE.pitchDiscVal) === 5 ? 'btn-amber' : ''}" style="padding:4px 9px;font-size:11.5px;" onclick="setPitchDiscount('PERCENT', 5)">🎁 -5%</button>
            <button type="button" class="btn ${STATE.pitchDiscType === 'PERCENT' && Number(STATE.pitchDiscVal) === 10 ? 'btn-amber' : ''}" style="padding:4px 9px;font-size:11.5px;" onclick="setPitchDiscount('PERCENT', 10)">🎁 -10%</button>
            <button type="button" class="btn ${STATE.pitchDiscType === 'PERCENT' && Number(STATE.pitchDiscVal) === 15 ? 'btn-amber' : ''}" style="padding:4px 9px;font-size:11.5px;" onclick="setPitchDiscount('PERCENT', 15)">🎁 -15%</button>
          </div>
        ` : ''}
      </div>

      ${STATE.pitchDrawerOpen ? `
        <div style="margin-top:10px;padding:11px;border-radius:12px;background:rgba(6,21,38,0.88);border:1px solid var(--border);display:grid;gap:10px;">
          <div>
            <label style="font-weight:800;color:var(--cyan);">🏨 ${ar ? 'اختر الفندق بلمسة أو من القائمة (72 فندق):' : 'Quick Select Hotel & Pickup Window (72 Resorts):'}</label>
            <div style="display:flex;gap:5px;flex-wrap:wrap;margin-bottom:7px;">
              ${quickHotels.map((qh) => `<button type="button" class="btn ${qh.name === selectedHotelObj.name ? 'btn-primary' : ''}" style="padding:4px 9px;font-size:11px;" onclick="selectQuickPitchHotel('${esc(qh.name)}', '${esc(qh.pickup_window)}')">🏨 ${esc(qh.name)} (${esc(qh.pickup_window)})</button>`).join('')}
            </div>
            <div style="display:grid;grid-template-columns:1fr 1.4fr;gap:7px;">
              <input type="search" placeholder="${ar ? 'ابحث باسم الفندق...' : 'Filter hotel name...'}" value="${esc(STATE.pitchHotelSearch || '')}" oninput="STATE.pitchHotelSearch=this.value;renderApp();">
              <select onchange="STATE.pitchHotel=this.value;const o=this.selectedOptions[0];if(o&&o.dataset.pick)STATE.pitchPickup=o.dataset.pick;renderApp();">
                ${(visibleHotels.length ? visibleHotels : hotels).map((h) => `<option value="${esc(h.name)}" data-pick="${esc(h.pickup_window)}" ${h.name === selectedHotelObj.name ? 'selected' : ''}>${esc(h.name)} (${esc(h.pickup_window)})</option>`).join('')}
              </select>
            </div>
          </div>

          <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
            <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
              <span style="font-size:12px;font-weight:800;color:var(--teal);">👶 ${ar ? 'رضع تحت 3 سنوات (مجاناً):' : 'Infants <3 yrs (FREE):'}</span>
              <div class="stepper-wrap">
                <button type="button" class="stepper-btn" style="width:32px;height:32px;" onclick="stepPitchPax('inf', -1)">−</button>
                <span style="font-size:13px;font-weight:900;padding:0 6px;">${infCount}</span>
                <button type="button" class="stepper-btn" style="width:32px;height:32px;" onclick="stepPitchPax('inf', 1)">+</button>
              </div>
            </div>

            ${discPol.is_enabled ? `
              <div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;">
                <span style="font-size:11.5px;color:#fde68a;font-weight:800;">🎁 ${ar ? 'خصم مخصص (% أو مبلغ):' : 'Custom Discount:'}</span>
                <select style="width:auto;padding:5px 8px;" onchange="STATE.pitchDiscType=this.value;if(this.value==='NONE')STATE.pitchDiscVal=0;else if(!STATE.pitchDiscVal)STATE.pitchDiscVal=10;renderApp();">
                  <option value="NONE" ${STATE.pitchDiscType === 'NONE' ? 'selected' : ''}>Standard</option>
                  <option value="PERCENT" ${STATE.pitchDiscType === 'PERCENT' ? 'selected' : ''}>% (Max ${discPol.max_discount_pct}%)</option>
                  <option value="AMOUNT" ${STATE.pitchDiscType === 'AMOUNT' ? 'selected' : ''}>Fixed (${esc(STATE.pitchCurr)})</option>
                </select>
                ${STATE.pitchDiscType !== 'NONE' ? `<input type="number" step="0.5" min="0" value="${Number(STATE.pitchDiscVal || 0)}" style="width:80px;padding:5px;" onchange="STATE.pitchDiscVal=Math.max(0,Number(this.value||0));renderApp();">` : ''}
              </div>
            ` : ''}
          </div>
        </div>
      ` : ''}
    </div>

    <!-- Single-Row Swipeable Big Visual Category Tiles + Instant Search -->
    <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-bottom:10px;">
      <div class="easy-cat-strip" style="flex:1;min-width:240px;">
        ${catTiles.map(([ck, ico, cl]) => `
          <button type="button" class="easy-cat-tile ${STATE.pitchCat === ck ? 'active' : ''}" onclick="STATE.pitchCat='${ck}';renderApp();">
            <span class="ico">${ico}</span>
            <span>${esc(cl)}</span>
          </button>
        `).join('')}
      </div>
      <input type="search" style="max-width:240px;padding:9px 11px;" placeholder="${ar ? '🔍 ابحث سريعاً: وايت، سفاري، القاهرة...' : '🔍 Quick search trip...'}" value="${esc(STATE.pitchQuery)}" oninput="STATE.pitchQuery=this.value;renderApp();">
    </div>

    <div class="pitch-grid">
      ${filtered.slice(0, 120).map((it) => {
        const code = String(it.code || it.id || '');
        const isGear = /^(eq|ins)-/.test(code);
        const info = it.infographics || {};
        const uPrice = getAdultChildUnitInCurr(it, STATE.pitchCurr);
        const unitCurrTxt = formatPitchPrice(it);
        const childCurrTxt = uPrice.curr === 'EGP' ? `${fmt(uPrice.child, 0)} EGP` : `${uPrice.sym}${fmt(uPrice.child, 0)}`;
        const dCalc = calcClientDiscountForTrip(it, adlCount, isGear ? 0 : chCount, STATE.pitchCurr, STATE.pitchDiscType, STATE.pitchDiscVal);
        const listGroupTxt = uPrice.curr === 'EGP' ? `${fmt(dCalc.listTotal, 0)} EGP` : `${uPrice.sym}${fmt(dCalc.listTotal, 0)} ${uPrice.curr}`;
        const netGroupTxt = uPrice.curr === 'EGP' ? `${fmt(dCalc.netTotal, 0)} EGP` : `${uPrice.sym}${fmt(dCalc.netTotal, 0)} ${uPrice.curr}`;
        const coverImg = it.cover_webp || '/assets/images/pitch/ras-mohammed-boat.webp';
        const vidSrc = it.video_src || '/assets/videos/sea-college-tiran-dive-briefing-sharm.mp4';
        const vidPoster = it.video_poster || coverImg;
        return `
          <article class="pitch-card">
            <div>
              <div class="pitch-media">
                <img src="${esc(coverImg)}" alt="${esc(it.name || it.name_en)}" loading="lazy" onerror="this.onerror=null;this.src='/assets/images/pitch/ras-mohammed-boat.webp';">
                <span class="pitch-cat-tag">${esc(it.category_label || 'Sharm Experience')}</span>
                <span class="pitch-price-tag">${esc(unitCurrTxt)}</span>
              </div>
              <div style="padding:12px 13px;">
                <div style="font-size:15.5px;font-weight:900;line-height:1.3;">${esc(it.name || it.name_en)}</div>
                <p style="font-size:11.5px;color:var(--muted);margin-top:4px;line-height:1.42;">${esc(String(it.summary || '').slice(0, 120))}</p>

                <div class="info-badges">
                  ${isGear ? `
                    <span class="info-badge">🔧 Rate: ${esc(unitCurrTxt)}</span>
                    <span class="info-badge" style="color:#34d399;">✅ Sanitised &amp; Tested S.C Gear</span>
                    <span class="info-badge">⏱ ${esc(it.duration || 'Per Dive Day')}</span>
                    <span class="info-badge">🤿 ${esc(info.max_depth || 'Pro Scuba Rental')}</span>
                    <span class="info-badge">🚤 Ready on Boat / Dive Center</span>
                  ` : `
                    <span class="info-badge">👤 Adult: ${esc(unitCurrTxt)}</span>
                    <span class="info-badge">🧒 Child: ${esc(childCurrTxt)}</span>
                    <span class="info-badge" style="color:#34d399;">👶 Infant &lt;3: FREE</span>
                    <span class="info-badge">⏱ Duration: ${esc(it.duration || 'Full Day')}</span>
                    <span class="info-badge">🌊 Depth: ${esc(info.max_depth || 'Surface / Guided')}</span>
                    <span class="info-badge">🎂 Age: ${esc(info.min_age || 'All Ages')}</span>
                    <span class="info-badge">🚐 Pickup: ${esc(STATE.pitchPickup)}</span>
                  `}
                </div>

                <details style="margin-top:6px;border-radius:9px;background:rgba(6,21,38,0.72);border:1px solid var(--border);padding:6px 9px;">
                  <summary style="cursor:pointer;font-size:11.5px;font-weight:800;color:var(--cyan);">🎬 ${ar ? 'شاهد فيديو الرحلة' : 'Watch Video Preview'}</summary>
                  <video controls preload="none" playsinline poster="${esc(vidPoster)}" src="${esc(vidSrc)}" style="width:100%;max-height:240px;border-radius:8px;margin-top:8px;background:#000;"></video>
                </details>
              </div>
            </div>

            <div style="padding:10px 13px 13px;border-top:1px solid rgba(148,163,184,0.14);background:rgba(6,21,38,0.5);">
              <div style="display:flex;justify-content:space-between;align-items:center;font-size:12.5px;margin-bottom:8px;gap:6px;flex-wrap:wrap;">
                <span>${isGear ? `Total (${adlCount} ${adlCount === 1 ? 'Diver' : 'Divers'}):` : `Group (${adlCount}A${chCount > 0 ? `+${chCount}C` : ''}${infCount > 0 ? `+${infCount}I` : ''}):`}</span>
                ${dCalc.discInCurr > 0
                  ? `<span><s style="opacity:0.65;font-size:11.5px;margin-right:4px;">${esc(listGroupTxt)}</s><b style="font-size:15px;color:#34d399;">${esc(netGroupTxt)}</b> <span style="font-size:11px;color:#fcd34d;font-weight:800;">(${esc(dCalc.badge)})</span></span>`
                  : `<b style="font-size:15px;color:var(--cyan);">${esc(netGroupTxt)}</b>`
                }
              </div>
              <div style="display:flex;gap:6px;flex-wrap:wrap;">
                <button type="button" class="btn btn-primary" style="flex:1.5;justify-content:center;padding:10px 12px;font-size:13.5px;font-weight:900;" onclick="openFastBookModal('${esc(code)}')">⚡ ${ar ? 'احجز الآن' : 'Book Now'}</button>
                <button type="button" class="btn" style="padding:10px 11px;" onclick="openProductQrModal('${esc(code)}')">📱 QR</button>
                <button type="button" class="btn btn-emerald" style="padding:10px 11px;" onclick="sharePitchWhatsApp('${esc(code)}')">💬 ${ar ? 'واتساب' : 'WhatsApp'}</button>
              </div>
            </div>
          </article>
        `;
      }).join('')}
    </div>
  `;
}

/* ================= F13: PRIVATE GAMIFIED SELLER PROFILE, QR, ACTUAL COMMISSIONS & ALLOWANCES ================= */
async function changeWalletFilter(monthVal, sellerVal) {
  if (monthVal !== null) STATE.walletMonth = monthVal;
  if (sellerVal !== null) {
    STATE.walletSeller = sellerVal;
    STATE.walletPromoUrl = '';
  }
  const wp = { action: 'seller_wallet', month: STATE.walletMonth };
  if (STATE.walletSeller) wp.seller = STATE.walletSeller;
  const res = await apiGet(wp);
  if (res && res.ok) {
    STATE.sellerWallet = res;
    renderApp();
  }
}

async function generateWalletPromoShareLink() {
  const w = STATE.sellerWallet || {};
  const prof = w.seller_profile || {};
  const dType = document.getElementById('walPromoType') ? document.getElementById('walPromoType').value : 'PERCENT';
  const dVal = document.getElementById('walPromoVal') ? Math.max(0, Number(document.getElementById('walPromoVal').value || 0)) : 0;
  STATE.walletPromoType = dType;
  STATE.walletPromoVal = dVal;
  const res = await apiPost({
    action: 'create_promo_share_link',
    seller_username: prof.username || '',
    trip_code: '',
    lang: STATE.lang === 'ar' ? 'ar' : 'en',
    discount_type: dType,
    discount_value: dVal,
    discount_currency: 'EUR'
  });
  if (!res || !res.ok) {
    alert((res && res.error) || 'Could not generate promo share link');
    return;
  }
  STATE.walletPromoVal = Number(res.discount_value || 0);
  STATE.walletPromoUrl = String(res.promo_url || '');
  showToast(res.promo_token ? '🎁 Signed VIP Promo Brochure Link & QR Ready!' : 'Reset to standard brochure link');
  renderApp();
}

function downloadSellerQrPng(qrUrl, slug) {
  if (!window.SCQR || typeof window.SCQR.toDataUrl !== 'function') {
    showToast('QR generator ready');
    return;
  }
  const dataUrl = window.SCQR.toDataUrl(String(qrUrl), { size: 512 });
  const a = document.createElement('a');
  a.href = dataUrl;
  a.download = `SeaCollege_Seller_QR_${slug || 'badge'}.png`;
  document.body.appendChild(a);
  a.click();
  a.remove();
  showToast('Downloaded printable PNG QR badge!');
}

function openAllowanceModal() {
  const w = STATE.sellerWallet || {};
  const brk = w.actual_due_breakdown || {};
  const netNow = Number(brk.net_due_now_egp ?? 0);
  document.getElementById('alwAvailableHint').innerHTML =
    `✅ Your Actual Due Commission (Completed &amp; 100% Paid Trips) minus past allowances = <b class="pos">${fmt(netNow)} EGP</b> available right now.`;
  document.getElementById('alwAmount').value = netNow > 500 ? String(Math.min(2000, Math.floor(netNow / 100) * 100)) : '500';
  document.getElementById('alwNotes').value = '';
  document.getElementById('allowanceModal').style.display = 'flex';
}

async function submitAllowanceRequest(e) {
  e.preventDefault();
  const amt = Number(document.getElementById('alwAmount').value || 0);
  const notes = document.getElementById('alwNotes').value.trim();
  const res = await apiPost({
    action: 'request_commission_advance',
    amount_egp: amt,
    month: STATE.walletMonth === 'ALL' ? '2026-10' : STATE.walletMonth,
    notes
  });
  if (!res || !res.ok) {
    alert((res && res.error) || 'Could not submit allowance request');
    return;
  }
  document.getElementById('allowanceModal').style.display = 'none';
  showToast(`💸 Requested ${fmt(amt)} EGP mid-month allowance! Sent to Accounting.`);
  await changeWalletFilter(STATE.walletMonth, STATE.walletSeller || null);
}

function renderSellerWalletTab(ar) {
  const w = STATE.sellerWallet || {};
  const prof = w.seller_profile || {};
  const k = w.kpis || {};
  const brk = w.actual_due_breakdown || {};
  const tgt = w.target_progress || { is_active: false };
  const discPol = w.discount_policy || { is_enabled: true, max_discount_pct: 20, max_discount_eur: 50 };
  const discSum = w.discounts_summary || { discounted_trips_count: 0, total_discount_egp: 0 };
  const myAwards = w.awards || [];
  const myTrips = w.my_trips || [];
  const advRows = w.advances_rows || [];
  const rows = w.ledger_rows || [];
  const leads = w.attributed_leads || [];
  const allSellers = w.all_sellers || [];
  const slug = prof.referral_code || getSellerReferralSlug();
  const qrUrl = prof.qr_url || ('https://seacollegediveclub.com/r/' + encodeURIComponent(slug));
  const baseBrochureUrl = prof.share_brochure_url || ('https://seacollegediveclub.com/s/' + encodeURIComponent(slug));
  const activeShareBrochure = STATE.walletPromoUrl || baseBrochureUrl;
  const qrTargetUrl = STATE.walletPromoUrl || qrUrl;
  const locUrls = prof.localized_brochure_urls || prof.localized_urls || { en: baseBrochureUrl };
  const svgQr = (window.SCQR && typeof window.SCQR.toSvg === 'function')
    ? window.SCQR.toSvg(qrTargetUrl, { size: 196 })
    : `<div style="color:#041322;padding:14px;font-weight:800;">${esc(qrTargetUrl)}</div>`;

  const expParams = new URLSearchParams({
    report: 'seller_commissions',
    format: 'xlsx',
    month: w.month || STATE.walletMonth || '2026-10'
  });
  if (prof.username) expParams.set('seller', prof.username);
  const walletExportHref = '/handlers/erp_export.php?' + expParams.toString();

  const monthsOpts = ['2026-10', 'ALL', '2026-11', '2026-09', '2026-08', '2026-07', '2026-06', '2026-05'];

  const actualDueComm = Number(brk.actual_done_paid_commission_egp ?? (Number(k.earned_commission_egp || 0) + Number(k.paid_commission_egp || 0)));
  const settledAndAllowances = Number(brk.settled_and_allowances_egp ?? Number(k.payroll_deductions_egp || 0));
  const netDueNow = Number(brk.net_due_now_egp ?? Math.max(0, actualDueComm - settledAndAllowances));
  const waitingRestOrTrip = Number(brk.waiting_rest_or_trip_comm_egp ?? Number(k.pending_commission_egp || 0));
  const urgentConfirms = myTrips.filter((t) => String(t.workflow_status || '') === 'AWAITING_SELLER_CONFIRM');

  return `
    ${urgentConfirms.length ? `
      <div class="card" style="margin-bottom:12px;border-color:#f59e0b;background:rgba(245,158,11,0.14);">
        <div style="font-size:14px;font-weight:900;color:#fde68a;margin-bottom:8px;">🔔 ${ar ? `لديك (${urgentConfirms.length}) حجز جديد من الرابط يحتاج ضغطة تأكيد الآن!` : `${urgentConfirms.length} New Client Link Booking(s) Need Your 1-Tap Confirm!`}</div>
        <div style="display:grid;gap:8px;">
          ${urgentConfirms.map((ut) => `
            <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;padding:9px 11px;border-radius:10px;background:rgba(6,21,38,0.8);border:1px solid var(--border);">
              <div><b>${esc(ut.voucher_no)}</b> • ${esc(ut.guest_name)} — ${esc(ut.trip_name)} (${esc(ut.trip_date)})</div>
              <button type="button" class="btn btn-emerald" style="padding:8px 14px;font-size:13px;font-weight:900;" onclick="sellerConfirmBooking(${Number(ut.id)})">✅ ${ar ? 'تأكيد الحجز الآن' : 'Confirm Now'}</button>
            </div>
          `).join('')}
        </div>
      </div>
    ` : ''}

    <div class="horizon-bar" style="margin-bottom:12px;">
      <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
        <span style="font-weight:900;color:var(--cyan);">💰 ${ar ? 'عمولتي وباركود QR والجوائز' : 'My Cash Wallet, QR & Awards'}</span>
        ${allSellers.length ? `
          <select style="width:auto;" onchange="changeWalletFilter(null, this.value)">
            ${allSellers.map((s) => `<option value="${esc(s.username)}" ${s.username === prof.username ? 'selected' : ''}>${esc(s.display_name_en)} (@${esc(s.username)} • ${esc(s.branch_scope)})</option>`).join('')}
          </select>
        ` : ''}
        <select style="width:auto;" onchange="changeWalletFilter(this.value, null)">
          ${monthsOpts.map((m) => `<option value="${esc(m)}" ${(w.month || STATE.walletMonth) === m ? 'selected' : ''}>${m === 'ALL' ? (ar ? 'كل الشهور' : 'All Months') : esc(m)}</option>`).join('')}
        </select>
      </div>
      <div style="display:flex;gap:8px;flex-wrap:wrap;">
        <button type="button" class="btn btn-primary" style="padding:9px 14px;font-weight:900;" onclick="openEntityDossier('SALES_REP', '${esc(prof.username || (STATE.user && STATE.user.username) || '')}')">📒 ${ar ? 'كشف الحساب الكامل والدفعات والرصيد' : 'Full Statement &amp; Installments'}</button>
        <button type="button" class="btn btn-amber" style="padding:9px 14px;font-weight:900;" onclick="openAllowanceModal()">💸 ${ar ? 'اطلب سلفة / دفعة عمولة' : 'Request Cash Allowance'}</button>
        <a class="btn btn-emerald" href="${esc(walletExportHref)}">⬇ .xlsx</a>
      </div>
    </div>

    <!-- 3 GIANT COLOR-CODED PLAIN-LANGUAGE MONEY CARDS (Zero Accounting Jargon!) -->
    <div class="grid grid-3" style="margin-bottom:12px;">
      <div class="card" style="border-color:rgba(16,185,129,0.55);background:linear-gradient(135deg,rgba(16,185,129,0.16),rgba(11,34,57,0.95));">
        <div class="kpi-label" style="color:#6ee7b7;font-weight:800;">🟢 ${ar ? 'جاهز للصرف الآن (بعد السلف)' : 'Ready Cash to Take Now'}</div>
        <div class="kpi-val pos" style="font-size:26px;">${fmt(netDueNow)} <span style="font-size:12px;color:var(--muted);">EGP</span></div>
        <div class="kpi-sub">${ar ? `السلف المسحوبة: ${fmt(settledAndAllowances)} ج` : `Past Allowances Taken: ${fmt(settledAndAllowances)} EGP`}</div>
      </div>

      <div class="card" style="border-color:rgba(245,158,11,0.5);background:linear-gradient(135deg,rgba(245,158,11,0.13),rgba(11,34,57,0.95));">
        <div class="kpi-label" style="color:#fde68a;font-weight:800;">🟡 ${ar ? 'عمولة منتظرة (الرحلة أو الباقي)' : 'Waiting Guest Trip or Rest'}</div>
        <div class="kpi-val" style="color:#fcd34d;font-size:26px;">${fmt(waitingRestOrTrip)} <span style="font-size:12px;color:var(--muted);">EGP</span></div>
        <div class="kpi-sub">${ar ? 'تنزل في الجاهز فور انتهاء الرحلة وتحصيل الباقي' : 'Unlocks automatically once guest completes trip & pays rest'}</div>
      </div>

      <div class="card" style="border-color:rgba(0,210,255,0.5);">
        <div class="kpi-label" style="color:var(--cyan);font-weight:800;">🔵 ${ar ? 'إجمالي عمولتي المؤكدة' : 'Total Confirmed Commission'}</div>
        <div class="kpi-val" style="color:var(--cyan);font-size:26px;">${fmt(actualDueComm)} <span style="font-size:12px;color:var(--muted);">EGP</span></div>
        <div class="kpi-sub">${fmt(k.entries_count)} ${ar ? 'رحلة' : 'Trips'} • ${ar ? 'مبيعات:' : 'Sales:'} ${fmt(k.gross_sales_egp)} EGP</div>
      </div>
    </div>

    <!-- Gamification XP, Earned Best-Seller Awards & Toggleable Target Bar -->
    <div class="card" style="margin-bottom:12px;background:linear-gradient(135deg,rgba(99,102,241,0.14),rgba(0,210,255,0.1));">
      <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
          <span class="xp-pill">⚡ ${esc(prof.level_title || '🌊 Rising Star')} • ${fmt(prof.xp_points || 0)} XP</span>
          ${myAwards.length
            ? myAwards.map((a) => `<span class="award-medal">${esc(a.icon)} ${esc(ar ? a.title_ar : a.title_en)}</span>`).join('')
            : `<span class="pill" style="opacity:0.9;">🎯 ${ar ? 'احجز أكثر لتفوز بوسام نجم اليوم 🥇 وبطل الأسبوع 🏆!' : 'Book trips to win 🥇 Daily & 🏆 Weekly Best-Seller Medals!'}</span>`
          }
        </div>
        <span style="font-size:11.5px;color:var(--muted);">🎁 ${ar ? 'خصومات ممنوحة:' : 'Discounts:'} ${fmt(discSum.total_discount_egp || 0)} EGP</span>
      </div>

      ${tgt && tgt.is_active ? `
        <div style="margin-top:12px;padding-top:10px;border-top:1px solid var(--border);">
          <div style="display:flex;justify-content:space-between;font-size:12px;font-weight:800;">
            <span>🎯 ${ar ? 'التارجت الشهري والمرحلة المحققة:' : 'Active Monthly Performance Target:'} <b class="pos">${fmt(tgt.achieved_monthly_egp)} EGP</b> / ${fmt(tgt.target_monthly_egp)} EGP</span>
            <span style="color:var(--cyan);">${fmt(tgt.pct_monthly, 1)}%</span>
          </div>
          <div class="target-track"><div class="target-fill" style="width:${Math.min(100, Math.max(2, Number(tgt.pct_monthly || 0)))}%;"></div></div>
        </div>
      ` : ''}
    </div>

    <!-- Shareable Personal QR & 1-Tap WhatsApp Brochure Card -->
    <div class="card" style="margin-bottom:12px;display:flex;gap:16px;align-items:center;flex-wrap:wrap;">
      <div class="qr-box">${svgQr}</div>
      <div style="flex:1;min-width:230px;">
        <span class="pill">${esc(prof.branch_scope || 'CYRENE')} • REP: ${esc(prof.rep_scope || slug.toUpperCase())}</span>
        <h3 style="font-size:18px;margin-top:5px;">${esc(ar ? (prof.display_name_ar || prof.display_name_en) : (prof.display_name_en || prof.username))}</h3>
        <div style="font-size:11.5px;color:#34d399;word-break:break-all;margin:4px 0 2px;font-weight:800;">📲 ${ar ? 'رابط كل الرحلات لعميلك:' : 'All-Trips Client Link:'} ${esc(activeShareBrochure)}</div>
        <div style="font-size:11px;color:var(--cyan);word-break:break-all;margin-bottom:8px;">🤿 Diving QR: ${esc(qrUrl)}</div>

        <div style="display:flex;gap:7px;flex-wrap:wrap;margin-bottom:8px;">
          <a class="btn btn-emerald" style="padding:9px 14px;font-size:13px;font-weight:900;" href="https://wa.me/?text=${encodeURIComponent('🌴 Explore all Sharm El Sheikh Diving, Boat, Safari & Cairo Trips and confirm your booking directly with me: ' + activeShareBrochure)}" target="_blank" rel="noopener">💬 ${ar ? 'ابعت على واتساب' : 'Share on WhatsApp'}</a>
          <button type="button" class="btn btn-primary" style="padding:9px 13px;" onclick="downloadSellerQrPng('${esc(qrTargetUrl)}', '${esc(slug)}')">⬇ ${ar ? 'تحميل صورة QR' : 'Download PNG QR'}</button>
          <button type="button" class="btn" style="padding:9px 12px;" onclick="shareNativeOrCopy('${esc(activeShareBrochure)}', 'Sea College Trips')">📲 ${ar ? 'نسخ الرابط' : 'Copy Link'}</button>
          <a class="btn" style="border-color:#3b82f6;color:#93c5fd;" href="https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(activeShareBrochure)}" target="_blank" rel="noopener">📘 FB</a>
          <a class="btn" style="border-color:#38bdf8;color:#7dd3fc;" href="https://t.me/share/url?url=${encodeURIComponent(activeShareBrochure)}" target="_blank" rel="noopener">✈️ TG</a>
        </div>

        ${discPol.is_enabled ? `
          <div style="padding:8px 10px;border-radius:10px;background:rgba(245,158,11,0.09);border:1px solid rgba(245,158,11,0.34);">
            <div style="font-size:11.5px;font-weight:800;color:#fde68a;margin-bottom:5px;">🎁 ${ar ? 'إنشاء رابط خصم VIP خاص لعميلك (% أو €):' : 'Create VIP Discount Link & QR (% or €):'}</div>
            <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;">
              <select id="walPromoType" style="width:auto;padding:5px 7px;font-size:11.5px;">
                <option value="PERCENT" ${STATE.walletPromoType === 'PERCENT' ? 'selected' : ''}>% (Max ${discPol.max_discount_pct}%)</option>
                <option value="AMOUNT" ${STATE.walletPromoType === 'AMOUNT' ? 'selected' : ''}>€ (Max €${discPol.max_discount_eur})</option>
              </select>
              <input type="number" step="0.5" min="0" id="walPromoVal" value="${Number(STATE.walletPromoVal || 10)}" style="width:74px;padding:5px;font-size:11.5px;">
              <button type="button" class="btn btn-amber" style="padding:5px 10px;font-size:11.5px;" onclick="generateWalletPromoShareLink()">✨ ${ar ? 'تفعيل خصم الرابط' : 'Create VIP Link'}</button>
              ${STATE.walletPromoUrl ? `<button type="button" class="btn" style="padding:5px 8px;font-size:11px;" onclick="STATE.walletPromoUrl='';renderApp();">Reset</button>` : ''}
            </div>
          </div>
        ` : ''}

        <div style="display:flex;gap:5px;flex-wrap:wrap;margin-top:8px;">
          ${Object.entries(locUrls).map(([lg, uLink]) => `<button type="button" class="contact-chip" style="cursor:pointer;" onclick="copyTextPrompt('${esc(uLink)}')">🌐 ${esc(lg.toUpperCase())}</button>`).join('')}
        </div>
      </div>
    </div>

    <!-- Collapsible Detailed Tables (Zero Scroll Clutter by Default!) -->
    <details class="card" style="margin-bottom:10px;">
      <summary style="cursor:pointer;font-size:13.5px;font-weight:800;color:var(--cyan);">🎫 ${ar ? `قائمة رحلاتي وحالة التحصيل (${myTrips.length})` : `My Trips & Payment Status (${myTrips.length})`}</summary>
      <div class="table-wrap" style="max-height:310px;margin-top:10px;">
        <table>
          <thead>
            <tr>
              <th>Date</th><th>VO.NO</th><th>Guest &amp; Hotel</th><th>Trip</th><th>PAX</th>
              <th>Actual Net Total</th><th>Paid</th><th>REST Due</th><th>Status</th><th>Action</th>
            </tr>
          </thead>
          <tbody>
            ${myTrips.map((t) => {
              const wf = String(t.workflow_status || t.boarding_status || 'CONFIRMED');
              const restEgp = Number(t.rest_egp_equiv || 0);
              const totEgp = Number(t.actual_total_egp || (Number(t.paid_egp_equiv || 0) + restEgp));
              const dEgp = Number(t.discount_egp || 0);
              const listEgp = Number(t.list_total_egp || (totEgp + dEgp));
              const isDonePaid = (t.boarding_status === 'BOARDED' || t.boarding_status === 'EXECUTED') && restEgp <= 0.5;
              return `
                <tr>
                  <td>${esc(t.trip_date)}</td>
                  <td><b>${esc(t.voucher_no)}</b></td>
                  <td><b>${esc(t.guest_name || 'Guest')}</b><div style="font-size:10.5px;color:var(--muted);">${esc(t.hotel_name || '')} ${t.room_no ? '#' + esc(t.room_no) : ''}</div></td>
                  <td>
                    ${esc(t.trip_name)}
                    ${dEgp > 0 ? `<div style="font-size:10px;color:#fcd34d;">🎁 Special Discount: -${fmt(dEgp)} EGP (${t.discount_type === 'PERCENT' ? '-' + esc(t.discount_value) + '%' : '-' + esc(t.discount_value) + ' ' + esc(t.discount_currency || 'EUR')})</div>` : ''}
                    ${t.modification_note ? `<div style="font-size:10px;color:#fcd34d;">✏️ ${esc(t.modification_note)}</div>` : ''}
                  </td>
                  <td class="num">${Number(t.adults || 1)}A${Number(t.children || 0) > 0 ? `+${t.children}C` : ''}${Number(t.infants || 0) > 0 ? `+${t.infants}I` : ''}</td>
                  <td class="num">${dEgp > 0 ? `<s style="opacity:0.6;font-size:10.5px;">${fmt(listEgp)}</s> ` : ''}<b>${fmt(totEgp)} EGP</b></td>
                  <td class="num pos">${fmt(t.paid_egp_equiv)}</td>
                  <td class="num ${restEgp > 0.5 ? 'neg' : 'pos'}">${restEgp > 0.5 ? fmt(restEgp) + ' EGP' : 'PAID 100%'}</td>
                  <td><span class="pill" style="${isDonePaid ? 'border-color:#10b981;color:#34d399;' : ''}">${isDonePaid ? '✅ DONE & PAID' : esc(wf)}</span></td>
                  <td>
                    ${wf === 'AWAITING_SELLER_CONFIRM' ? `<button type="button" class="btn btn-emerald" onclick="sellerConfirmBooking(${Number(t.id)})">✅ Confirm to Reservations</button>` : '—'}
                  </td>
                </tr>
              `;
            }).join('')}
          </tbody>
        </table>
      </div>
    </details>

    ${advRows.length ? `
      <details class="card" style="margin-bottom:10px;">
        <summary style="cursor:pointer;font-size:13.5px;font-weight:800;color:#fde68a;">💸 ${ar ? `سجل السلف والدفعات (${advRows.length})` : `My Allowances & Installments (${advRows.length})`}</summary>
        <div class="table-wrap" style="max-height:200px;margin-top:10px;">
          <table>
            <thead><tr><th>Date</th><th>Month</th><th>Amount (EGP)</th><th>Status</th><th>Approved By</th><th>Notes</th></tr></thead>
            <tbody>
              ${advRows.map((a) => `
                <tr>
                  <td>${esc(a.request_date)}</td>
                  <td>${esc(a.period_month)}</td>
                  <td class="num"><b>${fmt(a.amount_egp)} EGP</b></td>
                  <td><span class="pill">${esc(a.status)}</span></td>
                  <td>${esc(a.approved_by || 'Pending Accounting')}</td>
                  <td>${esc(a.notes || '—')}</td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
      </details>
    ` : ''}

    <details class="card" style="margin-bottom:10px;">
      <summary style="cursor:pointer;font-size:13.5px;font-weight:800;color:var(--muted);">📋 ${ar ? `تفاصيل الحساب المحاسبي للعمولات (${rows.length})` : `Detailed Accounting Ledger — INSHEET 10% vs OUT_SIDE 25% (${rows.length})`}</summary>
      <div class="table-wrap" style="max-height:340px;margin-top:10px;">
        <table>
          <thead>
            <tr>
              <th>Date</th><th>VO.NO</th><th>Channel</th><th>Rule</th><th>Actual Collected / Gross (EGP)</th>
              <th>Vendor Cost</th><th>Net Base</th><th>Rate</th><th>Commission (EGP)</th><th>Status</th>
            </tr>
          </thead>
          <tbody>
            ${rows.map((r) => `
              <tr>
                <td>${esc(r.tx_date)}</td>
                <td><b>${esc(r.voucher_no)}</b></td>
                <td>${esc(r.source_channel)}</td>
                <td><span class="pill">${esc(r.commission_type)}</span></td>
                <td class="num">${fmt(r.gross_amount_egp)}</td>
                <td class="num">${fmt(r.supplier_cost_egp)}</td>
                <td class="num">${fmt(r.commissionable_base_egp)}</td>
                <td class="num">${fmt(Number(r.commission_rate || 0) * 100, 1)}%</td>
                <td class="num pos"><b>${fmt(r.commission_egp, 2)}</b></td>
                <td><span class="pill" style="${r.status === 'REVERSED_CANCELLED' ? 'color:#fb7185;border-color:#f43f5e;' : ''}">${esc(r.status)}</span></td>
              </tr>
            `).join('')}
          </tbody>
        </table>
      </div>
    </details>

    ${leads.length ? `
      <details class="card">
        <summary style="cursor:pointer;font-size:13.5px;font-weight:800;color:var(--muted);">🌐 ${ar ? `عملاء الروابط والباركود (${leads.length})` : `Shareable Link & QR Leads (${leads.length})`}</summary>
        <div class="table-wrap" style="max-height:240px;margin-top:10px;">
          <table>
            <thead><tr><th>Received</th><th>Type</th><th>Lang</th><th>Guest</th><th>Trip Date</th><th>Interest</th><th>Est. EUR</th><th>Voucher</th></tr></thead>
            <tbody>
              ${leads.map((l) => `
                <tr>
                  <td>${esc(String(l.received_at || '').slice(0, 16))}</td>
                  <td><span class="pill">${esc(l.lead_type)}</span></td>
                  <td>${esc(l.lang)}</td>
                  <td><b>${esc(l.guest_name || 'WhatsApp Visitor')}</b></td>
                  <td>${esc(l.trip_date || '—')}</td>
                  <td>${esc(l.interest_items || '—')}</td>
                  <td class="num pos">€${fmt(l.estimated_eur, 2)}</td>
                  <td><b>${esc(l.linked_voucher_no || '—')}</b></td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
      </details>
    ` : ''}
  `;
}

/* ================= F14: MONTHLY MANAGEMENT REPORTS PACK (ALL 12 SCHEDULES) ================= */
async function changeReportMonth(m) {
  STATE.reportMonth = m || '2026-10';
  const res = await apiGet({ action: 'monthly_report_pack', month: STATE.reportMonth });
  if (res && res.ok) {
    STATE.monthlyPack = res;
    renderApp();
  }
}

function renderMonthlyReportsPack(ar) {
  const pack = STATE.monthlyPack || {};
  const m = pack.month || STATE.reportMonth || '2026-10';
  const months = pack.available_months || ['2026-10'];
  const fx = pack.fx_rates || { USD: 50, EUR: 57, GBP: 65, EGP: 1 };
  const k = pack.kpis || {};
  const sc = pack.schedules || {};

  const dcr = sc.daily_cash_revenue || { totals: {}, rows: [] };
  const scomm = sc.seller_commissions || { totals: {}, rows: [] };
  const pCyr = sc.pnl_cyrene || { totals: {}, rows: [] };
  const pJet = sc.pnl_jetty || { totals: {}, rows: [] };
  const pCon = sc.pnl_consolidated || { totals: {}, rows: [] };
  const cbox = sc.treasury_cashbox || { totals: {}, rows: [] };
  const prCyr = sc.payroll_cyrene || { totals: {}, rows: [] };
  const prJet = sc.payroll_jetty_boats || { totals: {}, rows: [] };
  const sm = sc.supermarket || { totals: {}, rows: [] };
  const chIn = sc.charters_in || { totals: {}, rows: [] };
  const chOut = sc.charters_out || { totals: {}, rows: [] };
  const pStmt = sc.partner_statements || { rows: [] };
  const ytd = sc.profit_share_ytd || { rows: [] };
  const banks = sc.bank_balances || { totals: {}, rows: [] };
  const ob = sc.open_balances || { totals: {}, receivables: [], payables: [], liquidity_bridge: [] };
  const bridge = (sc.res_accounting_bridge && sc.res_accounting_bridge.summary) || {};

  const xlsxPackUrl = `/handlers/erp_export.php?report=monthly_pack&format=xlsx&month=${encodeURIComponent(m)}`;
  const csvPackUrl = `/handlers/erp_export.php?report=monthly_pack&format=csv&month=${encodeURIComponent(m)}`;
  const commXlsxUrl = `/handlers/erp_export.php?report=seller_commissions&format=xlsx&month=${encodeURIComponent(m)}`;

  const showConsolidated = STATE.pnlViewMode !== 'branch';
  const showAll3Banks = STATE.bankViewMode !== 'operating';
  const shownBankTotal = showAll3Banks ? banks.totals.all_3_banks_egp : banks.totals.operating_banks_egp;

  return `
    <div class="horizon-bar" style="margin-bottom:14px;">
      <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
        <span style="font-size:14px;font-weight:900;color:var(--cyan);">📑 ${ar ? 'الحزمة الشهرية الختامية الموحدة للإدارة' : 'Monthly Management Closing & Reconciliation Pack'}</span>
        <select style="width:auto;font-weight:800;" onchange="changeReportMonth(this.value)">
          ${months.map((mo) => `<option value="${esc(mo)}" ${mo === m ? 'selected' : ''}>📅 ${esc(mo)}</option>`).join('')}
        </select>
        <span class="pill">FX: $1=${fmt(fx.USD)} • €1=${fmt(fx.EUR)} • £1=${fmt(fx.GBP)} EGP</span>
      </div>
      <div style="display:flex;gap:8px;flex-wrap:wrap;">
        <a class="btn btn-emerald" href="${esc(xlsxPackUrl)}">⬇ 14-Sheet Monthly Pack (.xlsx)</a>
        <a class="btn" href="${esc(csvPackUrl)}">⬇ Summary (.csv)</a>
        <a class="btn" href="${esc(commXlsxUrl)}">⬇ Seller Commissions (.xlsx)</a>
      </div>
    </div>

    <div class="grid grid-kpi" style="margin-bottom:14px;">
      <div class="card">
        <div class="kpi-label">${ar ? 'إجمالي النقدية اليومية (سيرين + السقالة)' : 'Combined Daily Cash Rev'}</div>
        <div class="kpi-val">${fmt(k.combined_cash_rev_egp)} <span style="font-size:11px;color:var(--muted);">EGP</span></div>
        <div class="kpi-sub">Cyrene: ${fmt(k.cyrene_cash_rev_egp)} • Jetty: ${fmt(k.jetty_cash_rev_egp)}</div>
      </div>
      <div class="card">
        <div class="kpi-label">${ar ? 'مقبوضات الفيزا + عمولات سيرين' : 'Combined VISA & Cyrene Comm'}</div>
        <div class="kpi-val" style="color:var(--cyan);">${fmt(k.combined_visa_egp)} <span style="font-size:11px;color:var(--muted);">VISA</span></div>
        <div class="kpi-sub">Cyrene Seller Comm: <b>${fmt(k.cyrene_commissions_egp)} EGP</b></div>
      </div>
      <div class="card">
        <div class="kpi-label">${ar ? 'صافي ربح التشغيل الموحد' : 'Consolidated Net Profit'}</div>
        <div class="kpi-val ${Number(k.consolidated_net_profit_egp || 0) >= 0 ? 'pos' : 'neg'}">${fmt(k.consolidated_net_profit_egp)} <span style="font-size:11px;color:var(--muted);">EGP</span></div>
        <div class="kpi-sub">Cyrene: ${fmt(k.cyrene_net_profit_egp)} • Jetty: +${fmt(k.jetty_net_profit_egp)}</div>
      </div>
      <div class="card">
        <div class="kpi-label">${ar ? 'صافي المرتبات (سيرين + السقالة والمراكب)' : 'Combined Net Payroll'}</div>
        <div class="kpi-val">${fmt(k.combined_net_payroll_egp)} <span style="font-size:11px;color:var(--muted);">EGP</span></div>
        <div class="kpi-sub">Cyrene: ${fmt(prCyr.totals.net_pay_egp)} • Jetty/Boats: ${fmt(prJet.totals.net_pay_egp)}</div>
      </div>
      <div class="card">
        <div class="kpi-label">${ar ? 'إجمالي البنوك المؤمنة' : 'Corporate Bank Treasury'}</div>
        <div class="kpi-val pos">${fmt(shownBankTotal, 2)} <span style="font-size:11px;color:var(--muted);">EGP</span></div>
        <div class="kpi-sub">Operating (2): ${fmt(banks.totals.operating_banks_egp, 2)} • All 3: ${fmt(banks.totals.all_3_banks_egp, 2)}</div>
      </div>
      <div class="card">
        <div class="kpi-label">${ar ? 'الأرصدة المفتوحة وصافي السيولة' : 'Open AR / AP & Free Liquidity'}</div>
        <div class="kpi-val" style="font-size:16px;">AR ${fmt(k.open_receivables_egp)} / AP ${fmt(k.open_payables_egp)}</div>
        <div class="kpi-sub">Net Free Liquidity: <b>${fmt(k.net_free_liquidity_egp)} EGP</b></div>
      </div>
    </div>

    <!-- Schedule 3/4/5: Branch vs Consolidated P&L Toggle -->
    <div class="card" style="margin-bottom:14px;">
      <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:10px;">
        <h3 class="clickable-schedule-title" style="font-size:15px;" onclick="openReportScheduleLedgerModal('pnl', '${esc(m)}', 'ALL', 'ALL', '')" title="${ar ? 'اضغط لفتح دفتر الأستاذ التفصيلي لقائمة الأرباح والخسائر' : 'Click to open full P&L Detailed Ledger'}">⚖️ ${ar ? 'قائمة الأرباح والخسائر الموحدة واستبعاد التحويلات المتبادلة' : 'Schedule 3–5: Branch vs Consolidated Profit & Loss (Inter-Branch Eliminated)'} <span class="ledger-open-hint">📒 ${ar ? 'افتح الدفتر التفصيلي' : 'Open Ledger'}</span></h3>
        <div class="seg-group">
          <button type="button" class="seg-btn ${showConsolidated ? 'active' : ''}" onclick="STATE.pnlViewMode='consolidated';renderApp();">Consolidated (Eliminate ${fmt(pCon.totals.interbranch_elimination_egp)} Interbranch)</button>
          <button type="button" class="seg-btn ${!showConsolidated ? 'active' : ''}" onclick="STATE.pnlViewMode='branch';renderApp();">Uneliminated Branch Gross (${fmt(pCon.totals.gross_branch_rev_egp)})</button>
        </div>
      </div>
      <div style="font-size:12px;color:var(--muted);margin-bottom:10px;">
        Gross Branch Revenue: <b>${fmt(pCon.totals.gross_branch_rev_egp)} EGP</b> − Interbranch Elimination: <b>${fmt(pCon.totals.interbranch_elimination_egp)} EGP</b> = Consolidated External Revenue: <b>${fmt(pCon.totals.consolidated_ext_rev_egp)} EGP</b> • External Expenses: <b>${fmt(pCon.totals.consolidated_ext_exp_egp)} EGP</b> • Consolidated Net Profit: <b class="pos">${fmt(pCon.totals.consolidated_net_profit_egp)} EGP</b>
      </div>
      <div class="grid grid-2">
        <div class="table-wrap" style="max-height:290px;">
          <table>
            <thead><tr style="cursor:pointer;" onclick="openReportScheduleLedgerModal('pnl', '${esc(m)}', 'CYRENE', 'ALL', '')"><th>Cyrene P&amp;L Line 📒</th><th>Type</th><th>Amount (EGP)</th></tr></thead>
            <tbody>
              ${(pCyr.rows || []).map((r) => `
                <tr class="clickable-report-row" onclick="openReportScheduleLedgerModal('pnl', '${esc(m)}', 'CYRENE', '${esc(String(r.id || r.line_name_ar || ''))}', '')">
                  <td><span style="color:var(--cyan);text-decoration:underline;">${esc(ar ? r.line_name_ar : (r.line_name_en || r.line_name_ar))}</span> ${r.is_interbranch ? '<span class="pill">Interbranch</span>' : ''}</td>
                  <td>${esc(r.section_type)}</td>
                  <td class="num ${r.section_type === 'NET_PROFIT' ? (r.amount_egp >= 0 ? 'pos' : 'neg') : ''}">${fmt(r.amount_egp)}</td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
        <div class="table-wrap" style="max-height:290px;">
          <table>
            <thead><tr style="cursor:pointer;" onclick="openReportScheduleLedgerModal('pnl', '${esc(m)}', 'TRAVCO_JETTY', 'ALL', '')"><th>Travco Jetty P&amp;L Line 📒</th><th>Type</th><th>Amount (EGP)</th></tr></thead>
            <tbody>
              ${(pJet.rows || []).map((r) => `
                <tr class="clickable-report-row" onclick="openReportScheduleLedgerModal('pnl', '${esc(m)}', 'TRAVCO_JETTY', '${esc(String(r.id || r.line_name_ar || ''))}', '')">
                  <td><span style="color:var(--cyan);text-decoration:underline;">${esc(ar ? r.line_name_ar : (r.line_name_en || r.line_name_ar))}</span> ${r.is_interbranch ? '<span class="pill">Interbranch</span>' : ''}</td>
                  <td>${esc(r.section_type)}</td>
                  <td class="num ${r.section_type === 'NET_PROFIT' ? (r.amount_egp >= 0 ? 'pos' : 'neg') : ''}">${fmt(r.amount_egp)}</td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- Schedule 1 & Schedule 2: Daily Cash Revenue & Seller Commissions -->
    <div class="grid grid-2" style="margin-bottom:14px;">
      <div class="card">
        <h3 class="clickable-schedule-title" style="font-size:14px;margin-bottom:8px;" onclick="openReportScheduleLedgerModal('schedule_1_daily_rev', '${esc(m)}', 'ALL', 'ALL', '')">💵 Schedule 1: ${esc(ar ? dcr.title_ar : dcr.title_en)} (Total: ${fmt(dcr.totals.combined_cash_egp)} EGP) <span class="ledger-open-hint">📒 ${ar ? 'تفاصيل الدفتر' : 'Ledger'}</span></h3>
        <div class="table-wrap" style="max-height:270px;">
          <table>
            <thead><tr><th>Date</th><th>Cyrene Cash</th><th>Jetty Cash</th><th>Combined Cash</th><th>VISA</th></tr></thead>
            <tbody>
              ${(dcr.rows || []).map((r) => `
                <tr class="clickable-report-row" onclick="openReportScheduleLedgerModal('schedule_1_daily_rev', '${esc(m)}', 'ALL', '', '${esc(r.rev_date)}')">
                  <td><b style="color:var(--cyan);text-decoration:underline;">${esc(r.rev_date)}</b></td>
                  <td class="num">${fmt(r.cyrene_total_egp)}</td>
                  <td class="num">${fmt(r.jetty_total_egp)}</td>
                  <td class="num pos"><b>${fmt(r.combined_total_egp)}</b></td>
                  <td class="num">${fmt(Number(r.cyrene_visa || 0) + Number(r.jetty_visa || 0))}</td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
      </div>

      <div class="card">
        <h3 class="clickable-schedule-title" style="font-size:14px;margin-bottom:8px;" onclick="openReportScheduleLedgerModal('schedule_2_seller_comm', '${esc(m)}', 'ALL', 'ALL', '')">🏆 Schedule 2: ${esc(ar ? scomm.title_ar : scomm.title_en)} (Cyrene: ${fmt(scomm.totals.cyrene_comm_rounded_egp)} EGP on ${fmt(scomm.totals.cyrene_sales_egp)} Sales) <span class="ledger-open-hint">📒 ${ar ? 'دفتر العمولات' : 'Ledger'}</span></h3>
        <div class="table-wrap" style="max-height:270px;">
          <table>
            <thead><tr><th>Rep</th><th>Branch</th><th>In-Sheet 10%</th><th>Outside 25%</th><th>QR 10%</th><th>Total Sales</th><th>Total Comm</th></tr></thead>
            <tbody>
              ${(scomm.rows || []).map((r) => `
                <tr class="clickable-report-row" onclick="openReportScheduleLedgerModal('schedule_2_seller_comm', '${esc(m)}', '${esc(r.branch_code || 'CYRENE')}', '${esc(r.rep_scope)}', '')">
                  <td><b style="color:var(--cyan);text-decoration:underline;">${esc(r.rep_scope)}</b></td>
                  <td><span class="pill">${esc(r.branch_code || 'CYRENE')}</span></td>
                  <td class="num">${fmt(r.insheet_comm_egp)}</td>
                  <td class="num">${fmt(r.outside_comm_egp)}</td>
                  <td class="num">${fmt(r.qr_comm_egp)}</td>
                  <td class="num">${fmt(r.total_sales_egp)}</td>
                  <td class="num pos"><b>${fmt(r.total_comm_rounded_egp ?? r.total_comm_egp)}</b></td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- Schedule 6 & Schedule 14: Cashbox Movement & Masked Bank Balances -->
    <div class="grid grid-2" style="margin-bottom:14px;">
      <div class="card">
        <h3 class="clickable-schedule-title" style="font-size:14px;margin-bottom:8px;" onclick="openReportScheduleLedgerModal('schedule_6_cashbox', '${esc(m)}', 'ALL', 'ALL', '')">🔐 Schedule 6: ${esc(ar ? cbox.title_ar : cbox.title_en)} <span class="ledger-open-hint">📒 ${ar ? 'دفتر الخزينة' : 'Ledger'}</span></h3>
        <div style="font-size:11.5px;color:var(--muted);margin-bottom:8px;">
          Closing Cashbox: <b>${fmt(cbox.totals.closing_le)} LE</b> • <b>$${fmt(cbox.totals.closing_usd)}</b> • <b>€${fmt(cbox.totals.closing_eur)}</b> • <b>£${fmt(cbox.totals.closing_gbp)}</b> • VISA Cumulative: <b>${fmt(cbox.totals.inc_visa)} EGP</b>
        </div>
        <div class="table-wrap" style="max-height:240px;">
          <table>
            <thead><tr><th>Date</th><th>Bal LE</th><th>Bal $</th><th>Bal €</th><th>Bal £</th><th>In VISA</th></tr></thead>
            <tbody>
              ${(cbox.rows || []).map((r) => `
                <tr class="clickable-report-row" onclick="openReportScheduleLedgerModal('schedule_6_cashbox', '${esc(m)}', 'ALL', '', '${esc(r.tx_date)}')">
                  <td><b style="color:var(--cyan);text-decoration:underline;">${esc(r.tx_date)}</b></td>
                  <td class="num ${Number(r.bal_le || 0) < 0 ? 'neg' : ''}">${fmt(r.bal_le)}</td>
                  <td class="num">${fmt(r.bal_usd)}</td>
                  <td class="num">${fmt(r.bal_eur)}</td>
                  <td class="num">${fmt(r.bal_gbp)}</td>
                  <td class="num">${fmt(r.inc_visa)}</td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
      </div>

      <div class="card">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:6px;margin-bottom:8px;">
          <h3 class="clickable-schedule-title" style="font-size:14px;" onclick="openReportScheduleLedgerModal('schedule_14_banks', '${esc(m)}', 'ALL', 'ALL', '')">🏦 Schedule 14: ${esc(ar ? banks.title_ar : banks.title_en)} <span class="ledger-open-hint">📒 ${ar ? 'دفتر البنوك' : 'Ledger'}</span></h3>
          <div class="seg-group">
            <button type="button" class="seg-btn ${showAll3Banks ? 'active' : ''}" onclick="STATE.bankViewMode='all3';renderApp();">All 3 Banks (${fmt(banks.totals.all_3_banks_egp, 2)})</button>
            <button type="button" class="seg-btn ${!showAll3Banks ? 'active' : ''}" onclick="STATE.bankViewMode='operating';renderApp();">Operating (${fmt(banks.totals.operating_banks_egp, 2)})</button>
          </div>
        </div>
        <div class="table-wrap">
          <table>
            <thead><tr><th>Bank</th><th>Masked Account</th><th>EGP</th><th>USD</th><th>EUR</th><th>GBP</th><th>Total EGP Equiv</th></tr></thead>
            <tbody>
              ${(banks.rows || []).filter((b) => showAll3Banks || Number(b.is_operating_bank || 0) === 1).map((b) => `
                <tr class="clickable-report-row" onclick="openReportScheduleLedgerModal('schedule_14_banks', '${esc(m)}', 'ALL', '${esc(b.bank_code || b.bank_name_en || '')}', '')">
                  <td><b style="color:var(--cyan);text-decoration:underline;">${esc(ar ? (b.bank_name_ar || b.bank_code) : (b.bank_name_en || b.bank_code))}</b></td>
                  <td><code>${esc(b.account_masked || '****')}</code></td>
                  <td class="num">${fmt(b.bal_egp, 2)}</td>
                  <td class="num">$${fmt(b.bal_usd, 2)}</td>
                  <td class="num">€${fmt(b.bal_eur, 2)}</td>
                  <td class="num">£${fmt(b.bal_gbp, 2)}</td>
                  <td class="num pos"><b>${fmt(b.total_egp_equiv, 2)}</b></td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- Schedule 7/8 Payroll & Schedule 9/10/11 Supermarket + Charters -->
    <div class="grid grid-2" style="margin-bottom:14px;">
      <div class="card">
        <h3 class="clickable-schedule-title" style="font-size:14px;margin-bottom:8px;" onclick="openSalariesCommissionsModal('${esc(m)}')">👥 Schedule 7–8: Staff Payroll (Combined Net: ${fmt(k.combined_net_payroll_egp)} EGP) <span class="ledger-open-hint">📒 ${ar ? 'مسير المرتبات' : 'Payroll'}</span></h3>
        <div style="font-size:11.5px;color:var(--muted);margin-bottom:8px;">
          Cyrene Net: <b>${fmt(prCyr.totals.net_pay_egp)} EGP</b> (Gross ${fmt(prCyr.totals.gross_egp)}) • Jetty &amp; Boats Net: <b>${fmt(prJet.totals.net_pay_egp)} EGP</b> (Gross ${fmt(prJet.totals.gross_egp)})
        </div>
        <div class="table-wrap" style="max-height:250px;">
          <table>
            <thead><tr><th>Branch</th><th>Employee</th><th>Base</th><th>Comm</th><th>Ded.</th><th>Net Pay</th></tr></thead>
            <tbody>
              ${[...(prCyr.rows || []), ...(prJet.rows || [])].map((p) => `
                <tr class="clickable-report-row" onclick="${p.id ? `openPayrollRowDossier(${Number(p.id)}, '${esc(p.emp_name_ar || p.emp_name_en || '')}')` : `openSalariesCommissionsModal('${esc(m)}')`}">
                  <td><span class="pill">${esc(p.branch_code || 'STAFF')}</span></td>
                  <td><b style="color:var(--cyan);text-decoration:underline;">${esc(p.emp_name_ar || p.emp_name_en || '—')}</b></td>
                  <td class="num">${fmt(p.base_salary_egp)}</td>
                  <td class="num">${fmt(p.commission_egp)}</td>
                  <td class="num neg">${fmt(p.advances_deductions_egp)}</td>
                  <td class="num pos"><b>${fmt(p.net_pay_egp)}</b></td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
      </div>

      <div class="card">
        <h3 class="clickable-schedule-title" style="font-size:14px;margin-bottom:8px;" onclick="openReportScheduleLedgerModal('schedule_9_11_charters', '${esc(m)}', 'ALL', 'ALL', '')">🛒🛥️ Schedules 9–11: Supermarket Catering &amp; Boat Charters IN / OUT <span class="ledger-open-hint">📒 ${ar ? 'الدفتر' : 'Ledger'}</span></h3>
        <div class="grid grid-3" style="gap:8px;margin-bottom:10px;">
          <div style="padding:9px;border-radius:9px;background:rgba(6,21,38,0.72);border:1px solid var(--border);cursor:pointer;" onclick="openEntityDossier('SUPPLIER', 'AP_SUPERMARKET')">
            <div class="kpi-label">Supermarket Total</div>
            <div style="font-size:15px;font-weight:800;margin-top:3px;">${fmt(sm.totals.total_egp)} EGP</div>
            <div style="font-size:11px;color:var(--muted);">Paid ${fmt(sm.totals.paid_egp)} • Due ${fmt(sm.totals.payable_egp)}</div>
          </div>
          <div style="padding:9px;border-radius:9px;background:rgba(6,21,38,0.72);border:1px solid var(--border);cursor:pointer;" onclick="openReportScheduleLedgerModal('schedule_9_11_charters', '${esc(m)}', 'ALL', 'IN', '')">
            <div class="kpi-label">Charters IN (${fmt(chIn.totals.trips_count)} Trips)</div>
            <div style="font-size:15px;font-weight:800;margin-top:3px;">${fmt(chIn.totals.total_egp)} EGP</div>
            <div style="font-size:11px;color:var(--muted);">Paid ${fmt(chIn.totals.paid_or_collected_egp)} • AP ${fmt(chIn.totals.remaining_egp)}</div>
          </div>
          <div style="padding:9px;border-radius:9px;background:rgba(6,21,38,0.72);border:1px solid var(--border);cursor:pointer;" onclick="openReportScheduleLedgerModal('schedule_9_11_charters', '${esc(m)}', 'ALL', 'OUT', '')">
            <div class="kpi-label">Charters OUT (${fmt(chOut.totals.trips_count)} Trips)</div>
            <div style="font-size:15px;font-weight:800;margin-top:3px;" class="pos">${fmt(chOut.totals.total_egp)} EGP</div>
            <div style="font-size:11px;color:var(--muted);">Coll. ${fmt(chOut.totals.paid_or_collected_egp)} • AR ${fmt(chOut.totals.remaining_egp)}</div>
          </div>
        </div>
        <div class="table-wrap" style="max-height:175px;">
          <table>
            <thead><tr><th>Dir</th><th>Date</th><th>Boat / Counterparty</th><th>PAX</th><th>Total EGP</th><th>Remaining</th></tr></thead>
            <tbody>
              ${[...(chIn.rows || []), ...(chOut.rows || [])].map((c) => `
                <tr class="clickable-report-row" onclick="openReportScheduleLedgerModal('schedule_9_11_charters', '${esc(m)}', 'ALL', '${esc(c.direction || 'ALL')}', '${esc(c.trip_date || '')}')">
                  <td><span class="pill">${esc(c.direction)}</span></td>
                  <td>${esc(c.trip_date)}</td>
                  <td><b style="color:var(--cyan);text-decoration:underline;">${esc(c.boat_name)} — ${esc(c.counterparty_name)}</b></td>
                  <td class="num">${fmt(Number(c.adults || 0) + Number(c.children || 0))}</td>
                  <td class="num">${fmt(c.total_egp)}</td>
                  <td class="num">${fmt(c.remaining_egp)}</td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- Schedule 12 Partner Statements, Schedule 13 YTD Profit Share & Schedule 15/16 Open Balances + Res Bridge -->
    <div class="grid grid-2" style="margin-bottom:14px;">
      <div class="card">
        <h3 class="clickable-schedule-title" style="font-size:14px;margin-bottom:8px;" onclick="openEntityDossier('PARTNER', 'PA_DARWISH_LEASE')">🤝 Schedule 12–13: Partner Yacht Statements &amp; YTD 10% Profit Pool <span class="ledger-open-hint">📒 ${ar ? 'كشف الشركاء' : 'Ledger'}</span></h3>
        <div class="table-wrap" style="max-height:260px;">
          <table>
            <thead><tr><th>Schedule</th><th>Description</th><th>Credit / Pool</th><th>Debit / Share</th><th>Balance (EGP)</th></tr></thead>
            <tbody>
              ${[...(ytd.rows || []), ...(pStmt.rows || [])].map((p) => {
                const pCode = String(p.schedule_code || '').toUpperCase().includes('FARID') ? 'PA_FARID_LEASE' : 'PA_DARWISH_LEASE';
                return `
                  <tr class="clickable-report-row" onclick="openEntityDossier('PARTNER', '${pCode}')">
                    <td><span class="pill">${esc(p.schedule_code)}</span></td>
                    <td><span style="color:var(--cyan);text-decoration:underline;">${esc(ar ? (p.line_description_ar || p.line_description_en) : (p.line_description_en || p.line_description_ar || '—'))}</span></td>
                    <td class="num">${fmt(p.credit_egp)}</td>
                    <td class="num">${fmt(p.debit_egp)}</td>
                    <td class="num ${Number(p.balance_egp || 0) >= 0 ? 'pos' : 'neg'}"><b>${fmt(p.balance_egp)}</b></td>
                  </tr>
                `;
              }).join('')}
            </tbody>
          </table>
        </div>
      </div>

      <div class="card">
        <h3 class="clickable-schedule-title" style="font-size:14px;margin-bottom:8px;" onclick="openReportScheduleLedgerModal('schedule_15_16_open_balances', '${esc(m)}', 'ALL', 'ALL', '')">📊 Schedule 15–16: Open Balances (${fmt(ob.totals.receivables_advances_egp)} AR vs ${fmt(ob.totals.payables_accruals_egp)} AP) &amp; Reservations Bridge <span class="ledger-open-hint">📒 ${ar ? 'الدفتر' : 'Ledger'}</span></h3>
        <div style="font-size:11.5px;color:var(--muted);margin-bottom:8px;">
          Executed Vouchers: <b>${fmt(bridge.executed_vouchers)}</b> (Cancelled &lt;N&gt;: ${fmt(bridge.cancelled_vouchers)}) • Net Free Liquidity: <b class="pos">${fmt(ob.totals.net_free_liquidity_egp)} EGP</b>
        </div>
        <div class="table-wrap" style="max-height:230px;">
          <table>
            <thead><tr><th>Side</th><th>Counterparty / Item</th><th>Amount (EGP)</th></tr></thead>
            <tbody>
              ${[...(ob.receivables || []), ...(ob.payables || []), ...(ob.liquidity_bridge || [])].map((o) => {
                const sideUp = String(o.side || '').toUpperCase();
                const pc = String(o.party_code || '').trim();
                const rowClick = (sideUp.includes('RECEIVABLE') && pc.startsWith('AR_'))
                  ? `openB2bClientInvoiceModal('${esc(pc)}', '${esc(m)}')`
                  : ((sideUp.includes('PAYABLE') && pc.startsWith('AP_'))
                    ? `openSupplierInvoiceModal('${esc(pc)}', '${esc(m)}')`
                    : `openReportScheduleLedgerModal('schedule_15_16_open_balances', '${esc(m)}', 'ALL', '${esc(pc || o.side || 'ALL')}', '')`);
                return `
                  <tr class="clickable-report-row" onclick="${rowClick}">
                    <td><span class="pill">${esc(o.side)}</span></td>
                    <td><b style="color:var(--cyan);text-decoration:underline;">${esc(ar ? (o.party_name_ar || o.party_name_en) : (o.party_name_en || o.party_name_ar))}</b></td>
                    <td class="num">${fmt(o.amount_egp)}</td>
                  </tr>
                `;
              }).join('')}
            </tbody>
          </table>
        </div>
      </div>
    </div>
  `;
}

/* ================= VERIFIED REAL-CUSTOMER VIP PORTAL & MARKETING GUEST VAULT ================= */
let ACTIVE_GUEST_TRIP = null;

async function changeGuestCatalogLang(nextLang) {
  STATE.guestLang = nextLang;
  const res = await apiGet({ action: 'guest_catalog', lang: nextLang });
  if (res && res.ok) STATE.guestCatalog = res;
  renderApp();
}

function fmtGuestMoney(eurVal) {
  const fx = (STATE.guestCatalog && STATE.guestCatalog.fx_rates) || { EUR: 57, USD: 50, GBP: 65, EGP: 1 };
  const eurEgp = Number(fx.EUR || 57);
  const c = STATE.guestCurr || 'EUR';
  if (c === 'EUR') return '€' + fmt(eurVal, 0);
  if (c === 'USD') return '$' + fmt((eurVal * eurEgp) / Number(fx.USD || 50), 0);
  if (c === 'GBP') return '£' + fmt((eurVal * eurEgp) / Number(fx.GBP || 65), 0);
  return fmt(eurVal * eurEgp, 0) + ' EGP';
}

function renderGuestBookTripsTab(ar) {
  const cat = STATE.guestCatalog || {};
  const trips = cat.trips || [];
  const gp = (STATE.guestPortal && STATE.guestPortal.guest_account) || {};
  const counts = { ALL: trips.length };
  const labels = { ALL: ar ? '🌟 كل الرحلات' : '🌟 All Trips' };
  trips.forEach((t) => {
    counts[t.category_group] = (counts[t.category_group] || 0) + 1;
    labels[t.category_group] = t.category_label;
  });
  const q = String(STATE.guestQuery || '').trim().toLowerCase();
  const visible = trips.filter((t) => (STATE.guestCat === 'ALL' || t.category_group === STATE.guestCat) && (!q || `${t.name} ${t.summary} ${t.category_label}`.toLowerCase().includes(q)));

  const langOpts = [
    ['en', '🇬🇧 EN'], ['ar', '🇪🇬 AR'], ['ru', '🇷🇺 RU'], ['de', '🇩🇪 DE'],
    ['it', '🇮🇹 IT'], ['fr', '🇫🇷 FR'], ['pl', '🇵🇱 PL'], ['zh', '🇨🇳 中文']
  ];

  return `
    <div class="card" style="margin-bottom:12px;background:linear-gradient(135deg,rgba(0,210,255,0.14),rgba(16,185,129,0.1));">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;">
        <div>
          <h3 style="font-size:16px;">🌊 ${ar ? 'مرحباً بعودتك في نادي عملاء سي كوليدج شرم الشيخ!' : 'Welcome Back to Sea College Dive Club Sharm El Sheikh!'}</h3>
          <p style="font-size:12px;color:var(--muted);margin-top:3px;">
            ${ar ? 'اختر أي رحلة بحرية أو غوص أو سفاري أو القاهرة واحجز بلمسة واحدة بدون عربون مسبق (الدفع عند التحرك من الفندق).' : 'Browse all Red Sea diving, boat, safari & Egypt excursions — book in 1 tap and pay at hotel pickup.'}
          </p>
        </div>
        <div style="display:flex;gap:7px;flex-wrap:wrap;align-items:center;">
          <select style="width:auto;" onchange="STATE.guestCurr=this.value;renderApp();">
            ${['EUR', 'USD', 'GBP', 'EGP'].map((cc) => `<option value="${cc}" ${STATE.guestCurr === cc ? 'selected' : ''}>${cc}</option>`).join('')}
          </select>
          <select style="width:auto;" onchange="changeGuestCatalogLang(this.value)">
            ${langOpts.map(([lc, lbl]) => `<option value="${lc}" ${STATE.guestLang === lc ? 'selected' : ''}>${lbl}</option>`).join('')}
          </select>
        </div>
      </div>
      ${!gp.guest_email ? `
        <div style="margin-top:9px;padding:8px 11px;border-radius:9px;background:rgba(245,158,11,0.12);border:1px solid rgba(245,158,11,0.38);font-size:12px;display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;">
          <span>✉️ ${ar ? 'أضف بريدك الإلكتروني في حسابك لاستلام العروض الحصرية وتأكيدات الرحلات القادمة!' : 'Add your email in My Profile to receive exclusive Red Sea VIP offers & trip confirmations!'}</span>
          <button type="button" class="btn btn-amber" style="padding:4px 10px;font-size:11.5px;" onclick="STATE.activeTab='my_profile';renderApp();">➕ ${ar ? 'إضافة الإيميل' : 'Add Email'}</button>
        </div>
      ` : ''}
    </div>

    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:10px;">
      <div class="easy-cat-strip" style="flex:1;min-width:220px;">
        ${Object.keys(counts).map((k) => `
          <button type="button" class="easy-cat-tile ${STATE.guestCat === k ? 'active' : ''}" onclick="STATE.guestCat='${esc(k)}';renderApp();">
            <span>${esc(labels[k])} (${counts[k]})</span>
          </button>
        `).join('')}
      </div>
      <input type="search" style="max-width:240px;" placeholder="${ar ? '🔍 ابحث عن رحلة...' : '🔍 Search trip...'}" value="${esc(STATE.guestQuery || '')}" oninput="STATE.guestQuery=this.value;renderApp();">
    </div>

    <div class="pitch-grid">
      ${visible.map((t) => `
        <article class="pitch-card">
          <div>
            <div class="pitch-media">
              <img src="${esc(t.cover_webp || '/assets/images/pitch/ras-mohammed-boat.webp')}" alt="${esc(t.name)}" loading="lazy" onerror="this.onerror=null;this.src='/assets/images/pitch/ras-mohammed-boat.webp';">
              <span class="pitch-cat-tag">${esc(t.category_label)}</span>
              <span class="pitch-price-tag">${esc(fmtGuestMoney(t.adult_eur))}</span>
            </div>
            <div style="padding:12px 13px;">
              <div style="font-size:15.5px;font-weight:900;line-height:1.3;">${esc(t.name)}</div>
              <p style="font-size:11.5px;color:var(--muted);margin-top:4px;line-height:1.45;">${esc(String(t.summary || '').slice(0, 130))}</p>
              <div class="info-badges">
                <span class="info-badge">👤 Adult: ${esc(fmtGuestMoney(t.adult_eur))}</span>
                <span class="info-badge">🧒 Child: ${t.child_eur > 0 ? esc(fmtGuestMoney(t.child_eur)) : 'Included'}</span>
                <span class="info-badge" style="color:#34d399;">👶 Infant &lt;3: FREE</span>
                <span class="info-badge">⏱ ${esc(t.duration || 'Full Day')}</span>
                <span class="info-badge">🚐 ${esc(t.pickup || 'Free Hotel Pickup')}</span>
              </div>
            </div>
          </div>
          <div style="padding:10px 13px 13px;border-top:1px solid rgba(148,163,184,0.14);background:rgba(6,21,38,0.5);">
            <button type="button" class="btn btn-primary" style="width:100%;justify-content:center;padding:11px;font-size:13.5px;font-weight:900;" onclick="openGuestBookModal('${esc(t.id)}')">
              ⚡ ${ar ? 'احجز هذه الرحلة الآن' : 'Book This Trip Now'}
            </button>
          </div>
        </article>
      `).join('')}
    </div>
  `;
}

function openGuestBookModal(tripId) {
  const cat = STATE.guestCatalog || {};
  const trips = cat.trips || [];
  const hotels = cat.hotels || [];
  const gp = (STATE.guestPortal && STATE.guestPortal.guest_account) || {};
  const trip = trips.find((x) => String(x.id) === String(tripId)) || trips[0];
  if (!trip) return;
  ACTIVE_GUEST_TRIP = trip;
  document.getElementById('gbkTitle').textContent = `🌴 ${trip.name}`;
  document.getElementById('gbkTripCode').value = String(trip.id);
  document.getElementById('gbkPhone').value = gp.guest_phone || (STATE.user && STATE.user.phone) || '';
  document.getElementById('gbkHotel').value = gp.hotel_name || '';
  document.getElementById('gbkRoom').value = gp.room_no || '';
  document.getElementById('gbkNotes').value = '';
  document.getElementById('gbkSuccessBox').style.display = 'none';
  document.getElementById('gbkSubmitBtn').style.display = 'inline-flex';
  const dl = document.getElementById('gbkHotelsList');
  if (dl) {
    dl.innerHTML = hotels.map((h) => `<option value="${esc(h.name)}">Pickup ~${esc(h.pickup)}</option>`).join('');
  }
  recalcGuestBookModalTotal();
  document.getElementById('guestBookModal').style.display = 'flex';
}

function recalcGuestBookModalTotal() {
  if (!ACTIVE_GUEST_TRIP) return;
  const a = Math.max(1, Number(document.getElementById('gbkAdl').value || 1));
  const c = Math.max(0, Number(document.getElementById('gbkCh').value || 0));
  const i = Math.max(0, Number(document.getElementById('gbkInf').value || 0));
  const totEur = a * Number(ACTIVE_GUEST_TRIP.adult_eur || 0) + c * Number(ACTIVE_GUEST_TRIP.child_eur || 0) + i * Number(ACTIVE_GUEST_TRIP.infant_eur || 0);
  document.getElementById('gbkTotalBar').innerHTML = `
    <span>Total (${a} Adult${c > 0 ? ` + ${c} Child` : ''}${i > 0 ? ` + ${i} Infant Free` : ''}):</span>
    <span style="font-size:18px;color:var(--cyan);">${esc(fmtGuestMoney(totEur))} (€${fmt(totEur, 0)})</span>
  `;
}

async function submitGuestFutureBooking(e) {
  e.preventDefault();
  if (!ACTIVE_GUEST_TRIP) return;
  const btn = document.getElementById('gbkSubmitBtn');
  btn.disabled = true;
  try {
    const hVal = document.getElementById('gbkHotel').value.trim();
    const hotels = (STATE.guestCatalog && STATE.guestCatalog.hotels) || [];
    const matchedH = hotels.find((h) => String(h.name || '').toLowerCase() === hVal.toLowerCase());
    const res = await apiPost({
      action: 'guest_create_booking',
      trip_code: document.getElementById('gbkTripCode').value,
      trip_date: document.getElementById('gbkDate').value,
      guest_phone: document.getElementById('gbkPhone').value.trim(),
      hotel_name: hVal,
      room_no: document.getElementById('gbkRoom').value.trim(),
      pickup_time: matchedH ? matchedH.pickup : '08:00',
      adults: Number(document.getElementById('gbkAdl').value || 2),
      children: Number(document.getElementById('gbkCh').value || 0),
      infants: Number(document.getElementById('gbkInf').value || 0),
      notes: document.getElementById('gbkNotes').value.trim()
    });
    if (!res || !res.ok) {
      alert((res && res.error) || 'Could not confirm booking');
      return;
    }
    const sBox = document.getElementById('gbkSuccessBox');
    const waMsg = encodeURIComponent(`Hello Sea College! Confirmed VIP App booking ${res.voucher_no}: ${res.trip_name} on ${res.trip_date} (€${res.total_eur})`);
    sBox.style.display = 'block';
    sBox.innerHTML = `
      <div style="font-size:15px;font-weight:900;color:#34d399;">✅ Trip Confirmed — Ref ${esc(res.voucher_no)}!</div>
      <div style="font-size:12px;margin-top:4px;">Pickup: <b>~${esc(res.pickup_time)}</b> • Total at Pickup: <b>€${fmt(res.total_eur, 0)}</b></div>
      <a class="btn btn-emerald" style="margin-top:8px;justify-content:center;width:100%;" target="_blank" rel="noopener" href="https://wa.me/${esc(res.whatsapp_phone || '201001106266')}?text=${waMsg}">💬 Message Concierge on WhatsApp</a>
    `;
    btn.style.display = 'none';
    showToast(`🎉 Future Trip ${res.voucher_no} Confirmed!`);
    const gpRes = await apiGet({ action: 'guest_portal_data' });
    if (gpRes && gpRes.ok) STATE.guestPortal = gpRes;
  } finally {
    btn.disabled = false;
  }
}

function renderGuestMyTripsTab(ar) {
  const gp = STATE.guestPortal || {};
  const list = gp.bookings || [];
  const waNum = gp.whatsapp_phone || '201001106266';
  if (!list.length) {
    return `
      <div class="card" style="text-align:center;padding:28px;">
        <h3 style="font-size:16px;margin-bottom:8px;">🎫 ${ar ? 'لا توجد حجوزات مسجلة بعد' : 'No Trips Yet'}</h3>
        <button type="button" class="btn btn-primary" onclick="STATE.activeTab='guest_book_trips';renderApp();">🌴 ${ar ? 'استعرض رحلات شرم الشيخ واحجز الآن' : 'Browse Trips & Book Now'}</button>
      </div>
    `;
  }
  return `
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(295px,1fr));gap:12px;">
      ${list.map((b) => {
        const isCancelled = String(b.booking_state || '').includes('CANCEL');
        const qrSvg = (!isCancelled && window.SCQR && typeof window.SCQR.toSvg === 'function')
          ? `<div class="qr-box" style="margin:6px auto;">${window.SCQR.toSvg(String(b.qr_token || b.voucher_no), { size: 120 })}</div>`
          : '';
        return `
          <div class="trip-mobile-card" style="border-color:${isCancelled ? 'rgba(244,63,94,0.45)' : 'rgba(0,210,255,0.4)'};">
            <div style="display:flex;justify-content:space-between;align-items:center;">
              <b style="color:var(--cyan);">🎫 ${esc(b.voucher_no)}</b>
              <span class="pill" style="${isCancelled ? 'color:#fda4af;border-color:#f43f5e;' : 'color:#34d399;border-color:#10b981;'}">${isCancelled ? (ar ? 'ملغى — احجز موعداً جديداً' : 'Cancelled — Rebook Anytime') : esc(b.boarding_status)}</span>
            </div>
            <div style="font-size:15.5px;font-weight:900;">${esc(b.trip_name)}</div>
            <div style="font-size:12.5px;color:#cbd5e1;">
              📅 <b>${esc(b.trip_date)}</b> • 🚐 Pickup: <b>${esc(b.pickup_time)}</b><br>
              🏨 ${esc(b.hotel_name || 'Sharm Hotel')} ${b.room_no ? '#' + esc(b.room_no) : ''} • 👥 ${Number(b.adults || 1)} Adults${Number(b.children || 0) > 0 ? ` + ${b.children} Kids` : ''}${Number(b.infants || 0) > 0 ? ` + ${b.infants} Infants` : ''}
            </div>
            ${qrSvg}
            <div style="display:flex;justify-content:space-between;align-items:center;font-size:12.5px;border-top:1px solid rgba(148,163,184,0.14);padding-top:8px;">
              <span>Total: <b>€${fmt(b.total_eur, 0)}</b></span>
              <span class="${Number(b.rest_egp || 0) > 1 ? '' : 'pos'}" style="font-weight:800;">${isCancelled ? '—' : (Number(b.rest_egp || 0) > 1 ? `Due at Pickup: €${fmt(b.rest_eur, 0)}` : '✅ Paid')}</span>
            </div>
            <div style="display:flex;gap:6px;">
              <button type="button" class="btn btn-primary" style="flex:1;justify-content:center;" onclick="STATE.activeTab='guest_book_trips';renderApp();">🌴 ${ar ? 'احجز رحلة أخرى' : 'Book Another Trip'}</button>
              <a class="btn btn-emerald" target="_blank" rel="noopener" href="https://wa.me/${esc(waNum)}?text=${encodeURIComponent('Hi Sea College! Question about my booking ' + b.voucher_no)}">💬 WhatsApp</a>
            </div>
          </div>
        `;
      }).join('')}
    </div>
  `;
}

async function changeGuestCrmFilter(nextFilter) {
  STATE.guestCrmFilter = nextFilter;
  const res = await apiGet({ action: 'marketing_guest_accounts', filter: nextFilter, q: STATE.guestCrmSearch || '' });
  if (res && res.ok) STATE.guestCrm = res;
  renderApp();
}

let GUEST_CRM_SEARCH_TIMER = null;
function onGuestCrmSearchInput(val) {
  STATE.guestCrmSearch = val;
  if (GUEST_CRM_SEARCH_TIMER) clearTimeout(GUEST_CRM_SEARCH_TIMER);
  GUEST_CRM_SEARCH_TIMER = setTimeout(async () => {
    const res = await apiGet({ action: 'marketing_guest_accounts', filter: STATE.guestCrmFilter || 'all', q: STATE.guestCrmSearch || '' });
    if (res && res.ok) {
      STATE.guestCrm = res;
      renderApp();
    }
  }, 240);
}

function renderGuestCrmVaultTab(ar) {
  const data = STATE.guestCrm || {};
  const k = data.kpis || {};
  const guests = data.guests || [];
  const dispatches = data.email_dispatches || [];
  const curFilter = STATE.guestCrmFilter || 'all';
  const csvHref = `/handlers/erp_api.php?action=export_marketing_guests_csv&filter=${encodeURIComponent(curFilter)}`;

  const filters = [
    ['all', ar ? `🌟 كل العملاء الفعليين (${fmt(k.total_verified_guests)})` : `🌟 All Verified Guests (${fmt(k.total_verified_guests)})`],
    ['with_email', ar ? `✉️ لديهم إيميل (${fmt(k.guests_with_email)})` : `✉️ With Email (${fmt(k.guests_with_email)})`],
    ['without_email', ar ? '📭 بدون إيميل بعد' : '📭 Missing Email'],
    ['unpaid', ar ? `⏳ مؤكد بدون عربون (${fmt(k.unpaid_open_guests)})` : `⏳ Confirmed / 0 Deposit (${fmt(k.unpaid_open_guests)})`],
    ['cancelled', ar ? `🔄 ألغى الحجز — إعادة استهداف (${fmt(k.cancelled_winback_guests)})` : `🔄 Cancelled Win-Back (${fmt(k.cancelled_winback_guests)})`],
    ['paid', ar ? `💰 عملاء دافعون (${fmt(k.paid_vip_guests)})` : `💰 Paid VIPs (${fmt(k.paid_vip_guests)})`],
    ['repeat', ar ? `🔁 حجزوا أكثر من مرة (${fmt(k.repeat_app_bookers)})` : `🔁 Repeat Bookers (${fmt(k.repeat_app_bookers)})`]
  ];

  return `
    <div class="grid grid-kpi" style="margin-bottom:12px;">
      <div class="card">
        <div class="kpi-label">🔐 ${ar ? 'إجمالي حسابات العملاء الفعليين' : 'Verified Real Customer Accounts'}</div>
        <div class="kpi-val" style="color:var(--cyan);">${fmt(k.total_verified_guests)}</div>
        <div class="kpi-sub">${ar ? 'عملاء حقيقيون فقط بعد تأكيد الحجز (صفر حسابات وهمية)' : '100% Real Confirmed Customers (Zero Public Spam)'}</div>
      </div>
      <div class="card">
        <div class="kpi-label">✉️ ${ar ? 'إيميلات مسجلة للتسويق' : 'Captured Guest Emails'}</div>
        <div class="kpi-val pos">${fmt(k.guests_with_email)}</div>
        <div class="kpi-sub">📨 ${fmt(k.credentials_emails_sent)} ${ar ? 'رسالة بيانات دخول مرسلة' : 'App Login Emails Sent'}</div>
      </div>
      <div class="card">
        <div class="kpi-label">⏳ ${ar ? 'مؤكد بدون دفع / عربون صفر' : 'Confirmed Unpaid (0 Deposit)'}</div>
        <div class="kpi-val" style="color:#fcd34d;">${fmt(k.unpaid_open_guests)}</div>
        <div class="kpi-sub">${ar ? 'حسابهم نشط وجاهز لحجز رحلات قادمة' : 'Active app accounts retained pre-payment'}</div>
      </div>
      <div class="card">
        <div class="kpi-label">🔄 ${ar ? 'ألغوا الحجز (Win-Back CRM)' : 'Cancelled (Retained for Win-Back)'}</div>
        <div class="kpi-val" style="color:#fb7185;">${fmt(k.cancelled_winback_guests)}</div>
        <div class="kpi-sub">🔁 ${fmt(k.repeat_app_bookers)} ${ar ? 'عميل كرر الحجز من التطبيق' : 'Repeat App Bookers'}</div>
      </div>
    </div>

    <div class="card" style="margin-bottom:14px;">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:10px;">
        <div>
          <h3 style="font-size:15.5px;">🎯 ${ar ? 'قاعدة بيانات العملاء الفعليين وحسابات تطبيق VIP للتسويق وإعادة الاستهداف' : 'Real-Customers App Vault — Emails, Win-Back Segments & Repeat Bookings'}</h3>
          <p style="font-size:12px;color:var(--muted);">
            ${ar ? 'يتم إنشاء حساب العميل والاحتفاظ به نشطاً بمجرد تأكيد المسوق للحجز حتى لو لم يدفع عربوناً أو ألغى الرحلة، لاستخدام البيانات لاحقاً بواسطة فريق التسويق.' : 'Accounts are created automatically when a Seller confirms a booking — and stay active even if the guest paid 0 deposit or cancelled, giving Marketing clean 1st-party customer data.'}
          </p>
        </div>
        <a class="btn btn-emerald" href="${esc(csvHref)}">📥 ${ar ? 'تصدير CSV لحملات التسويق' : 'Export Marketing CSV'}</a>
      </div>

      <div style="display:flex;gap:7px;flex-wrap:wrap;align-items:center;margin-bottom:12px;">
        ${filters.map(([fk, fl]) => `
          <button type="button" class="btn ${curFilter === fk ? 'btn-primary' : ''}" style="padding:6px 11px;font-size:12px;" onclick="changeGuestCrmFilter('${fk}')">${esc(fl)}</button>
        `).join('')}
        <input type="search" style="max-width:250px;margin-inline-start:auto;" placeholder="${ar ? '🔍 بحث بالاسم، الإيميل، الهاتف، الفندق...' : '🔍 Search guest, email, phone, hotel...'}" value="${esc(STATE.guestCrmSearch || '')}" oninput="onGuestCrmSearchInput(this.value)">
      </div>

      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>Guest &amp; App Login</th><th>Email &amp; WhatsApp</th><th>Hotel &amp; Nat.</th><th>Seller</th>
              <th>Latest Trip / Voucher</th><th>Segment / Lifecycle</th><th>Bookings</th><th>Booked / Paid (EGP)</th><th>Login Email</th>
            </tr>
          </thead>
          <tbody>
            ${!guests.length ? `<tr><td colspan="9" style="text-align:center;color:var(--muted);padding:18px;">No verified guest accounts match this filter yet.</td></tr>` : guests.map((g) => {
              const seg = String(g.segment || g.latest_booking_status || '');
              const isCanc = seg.includes('CANCEL');
              const isPaid = seg === 'PAID_VIP' || String(g.latest_booking_status || '') === 'CONFIRMED_PAID';
              const wd = waDigits(g.guest_phone);
              return `
                <tr>
                  <td>
                    <b>${esc(g.guest_name)}</b>
                    <div style="font-size:10.5px;color:#34d399;"><code>@${esc(g.username)}</code> • ${Number(g.account_is_active ?? 1) === 1 ? 'ACTIVE' : 'OFF'}</div>
                  </td>
                  <td>
                    ${g.guest_email ? `<div style="color:#93c5fd;font-weight:700;">✉️ ${esc(g.guest_email)}</div>` : `<div style="color:#f59e0b;font-size:11px;">📭 Optional email not added</div>`}
                    <div style="font-size:11px;color:var(--muted);">${esc(g.guest_phone || '—')} ${wd.length >= 8 ? `<a href="https://wa.me/${esc(wd)}" target="_blank" rel="noopener" style="color:#34d399;">💬 WA</a>` : ''}</div>
                  </td>
                  <td>${esc(g.hotel_name || '—')} ${g.room_no ? '#' + esc(g.room_no) : ''}<div style="font-size:10.5px;color:var(--muted);">${esc(g.nationality || '—')} (${esc(g.preferred_lang || 'en')})</div></td>
                  <td>${esc(g.seller_display_name || g.referred_by_seller || 'Direct')}</td>
                  <td><b>${esc(g.latest_voucher_no || '—')}</b><div style="font-size:10.5px;color:var(--muted);">${esc(g.latest_trip_name || '')} (${esc(g.latest_trip_date || '')})</div></td>
                  <td>
                    <span class="pill" style="${isCanc ? 'border-color:#f43f5e;color:#fda4af;' : (isPaid ? 'border-color:#10b981;color:#34d399;' : 'border-color:#f59e0b;color:#fde68a;')}">
                      ${esc(g.latest_booking_status || seg)}
                    </span>
                  </td>
                  <td class="num"><b>${fmt(g.total_bookings_count)}</b>${Number(g.cancelled_bookings_count || 0) > 0 ? `<div style="font-size:10px;color:#fb7185;">(${fmt(g.cancelled_bookings_count)} canc)</div>` : ''}</td>
                  <td class="num">${fmt(g.lifetime_booked_egp)} / <b class="pos">${fmt(g.lifetime_paid_egp)}</b></td>
                  <td>
                    <button type="button" class="btn ${Number(g.credentials_email_sent || 0) === 1 ? '' : 'btn-primary'}" style="padding:5px 9px;font-size:11px;" onclick="promptAndSendGuestLoginEmail('${esc(g.latest_voucher_no || '')}', '${esc(g.username)}', '${esc(g.guest_email || '')}')">
                      ${Number(g.credentials_email_sent || 0) === 1 ? '✅ Resend Login' : '📧 Add / Send Login'}
                    </button>
                  </td>
                </tr>
              `;
            }).join('')}
          </tbody>
        </table>
      </div>
    </div>

    <div class="card">
      <h3 style="font-size:14px;margin-bottom:8px;">📨 ${ar ? 'سجل إرسال إيميلات بيانات الدخول للعملاء' : 'Recent Guest Login Credentials Email Dispatch Log'} (${dispatches.length})</h3>
      <div class="table-wrap" style="max-height:220px;">
        <table>
          <thead><tr><th>Sent UTC</th><th>Guest Account</th><th>Recipient Email</th><th>Voucher</th><th>Subject</th></tr></thead>
          <tbody>
            ${!dispatches.length ? `<tr><td colspan="5" style="text-align:center;color:var(--muted);">No login credential emails dispatched yet.</td></tr>` : dispatches.map((d) => `
              <tr>
                <td>${esc(String(d.sent_at || '').slice(0, 19).replace('T', ' '))}</td>
                <td><code>@${esc(d.guest_username)}</code></td>
                <td style="color:#93c5fd;">${esc(d.recipient_email)}</td>
                <td><b>${esc(d.voucher_no || '—')}</b></td>
                <td>${esc(d.subject)}</td>
              </tr>
            `).join('')}
          </tbody>
        </table>
      </div>
    </div>
  `;
}

/* ================= v3.5 SUPPLIERS / VENDORS HUB & GRANULAR TRIP/SAFARI COST MATRIX ================= */
async function reloadSuppliersHub() {
  const res = await apiGet({
    action: 'suppliers_hub',
    category: STATE.suppliersCat || 'ALL',
    supplier: STATE.suppliersFilterSup || 'ALL',
    q: STATE.suppliersSearch || ''
  });
  if (res && res.ok) {
    STATE.suppliersHub = res;
  }
  renderApp();
}

function setSuppliersFilter(cat, sup) {
  if (cat !== null && cat !== undefined) STATE.suppliersCat = cat;
  if (sup !== null && sup !== undefined) STATE.suppliersFilterSup = sup;
  reloadSuppliersHub();
}

function renderSuppliersCostsHubTab(ar) {
  const d = STATE.suppliersHub || {};
  const k = d.kpis || {};
  const canEdit = !!d.can_edit_costs;
  const suppliers = d.suppliers || [];
  const costs = d.cost_items || [];
  const audits = d.audit_logs || [];
  const sub = STATE.suppliersSubTab || 'costs';

  const cats = [
    ['ALL', ar ? '🌐 كل الرحلات' : '🌐 All Trips & Variants'],
    ['DESERT_SAFARI', ar ? '🏜️ سفاري (موتوسيكل/باجي/جمل/نجوم/عشاء)' : '🏜️ Safari (Quad/Buggy/Camel/Star/Dinner)'],
    ['YACHT_SNORKELING', ar ? '🏝️ اليخوت والسنوركل' : '🏝️ Yachts & Snorkeling'],
    ['CAIRO_LUXOR', ar ? '✈️ القاهرة والأقصر والبتراء' : '✈️ Cairo, Luxor & Petra'],
    ['SINAI_DAHAB', ar ? '⛰️ كاترين ودهب ورأس محمد بر' : '⛰️ Catherine, Dahab & RM Bus'],
    ['DOLPHIN_SUB_DINNER', ar ? '🐬 الدولفين والغواصة والعشاء' : '🐬 Dolphin, Sub & Dinner Boat'],
    ['WATERSPORTS', ar ? '🪂 الألعاب المائية والباراشوت' : '🪂 Watersports & Parasailing'],
    ['DIVING_CHARTER', ar ? '🤿 الغوص وسيسل جورم' : '🤿 Diving & SS Thistlegorm'],
    ['BOAT_SHARING', ar ? '⛵ شيرنج المراكب' : '⛵ Boat Sharing'],
    ['TRANSFERS', ar ? '🚐 الترانسفير والباصات' : '🚐 Transfers'],
    ['DIVING_COURSES', ar ? '🎓 دورات PADI' : '🎓 PADI Courses']
  ];

  const basisLabel = (b, cap) => {
    const map = {
      PER_PAX: ar ? '👨‍👩‍👧 للفرد (بالغ/طفل/رضيع)' : '👨‍👩‍👧 Per PAX (Adl/Ch/Inf)',
      SINGLE_QUAD: ar ? '🏍️ موتوسيكل فردي (1 راكب)' : '🏍️ Single Quad (1P)',
      DOUBLE_QUAD: ar ? '🏍️🏍️ موتوسيكل زوجي (2 راكب)' : '🏍️🏍️ Double Quad (2P)',
      BUGGY_2PAX: ar ? '🏎️ باجي كار لشخصين (2P)' : '🏎️ Buggy 2-People',
      BUGGY_4PAX: ar ? '🚙 باجي عائلي 4 أفراد (4P)' : '🚙 Buggy 4-People',
      CAMEL_ADDON: ar ? '🐪 جمل مع السفاري (للفرد)' : '🐪 Camel w/ Safari',
      CAMEL_1HR: ar ? '🐪⏱️ جولة جمل ساعة' : '🐪⏱️ Camel 1h Tour',
      STAR_GAZING: ar ? '🔭 مراقبة النجوم' : '🔭 Star Gazing',
      BEDOUIN_DINNER: ar ? '🍖 عشاء بدوي عادي' : '🍖 Bedouin Dinner',
      VIP_BEDOUIN_DINNER: ar ? '👑 عشاء بدوي VIP' : '👑 VIP Bedouin Dinner',
      PRIVATE_GROUP: ar ? '🧭 جروب سفاري خاص' : '🧭 Private Guide',
      ECO_FEE_PAX: ar ? '🎫 رسم بيئة 1$ للفرد' : '🎫 $1/PAX Eco Fee',
      PER_UNIT: ar ? `🎯 للوحدة (${cap || 1} أفراد)` : `🎯 Per Unit (${cap || 1}P)`,
      PER_VEHICLE_LEG: ar ? `🚐 للباص / النقلة (${cap || 14} راكب)` : `🚐 Per Shuttle (${cap || 14}P)`
    };
    return map[b] || b;
  };

  let bodyHtml = '';
  if (sub === 'costs') {
    bodyHtml = `
      <div class="card" style="margin-bottom:12px;">
        <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:10px;">
          ${cats.map(([cId, cLbl]) => `
            <button type="button" class="btn ${(STATE.suppliersCat || 'ALL') === cId ? 'btn-primary' : ''}" style="padding:6px 10px;font-size:11.5px;" onclick="setSuppliersFilter('${cId}', null)">${esc(cLbl)}</button>
          `).join('')}
        </div>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:8px;align-items:center;">
          <select onchange="setSuppliersFilter(null, this.value)">
            <option value="ALL">${ar ? '🏭 كل الموردين (All Suppliers)' : '🏭 All Suppliers / Vendors'}</option>
            ${suppliers.map((s) => `<option value="${esc(s.supplier_code)}" ${(STATE.suppliersFilterSup || 'ALL') === s.supplier_code ? 'selected' : ''}>${esc(ar ? (s.name_ar || s.name_en) : s.name_en)} (${esc(s.supplier_code)})</option>`).join('')}
          </select>
          <div style="display:flex;gap:6px;">
            <input type="search" id="supCostSearchInp" value="${esc(STATE.suppliersSearch || '')}" placeholder="${ar ? 'ابحث باسم الرحلة أو Quad أو Buggy أو Camel...' : 'Search Quad, Buggy, Camel, Star, Cairo, Supplier...'}" onkeydown="if(event.key==='Enter'){STATE.suppliersSearch=this.value;reloadSuppliersHub();}">
            <button type="button" class="btn" onclick="STATE.suppliersSearch=document.getElementById('supCostSearchInp').value;reloadSuppliersHub();">🔍</button>
          </div>
          <div style="display:flex;gap:6px;justify-content:flex-end;flex-wrap:wrap;">
            ${canEdit ? `<button type="button" class="btn btn-emerald" onclick="openTripCostModal(null)">➕ ${ar ? 'إضافة تكلفة رحلة / سفاري' : 'Add Trip / Safari Cost'}</button>` : ''}
            ${canEdit ? `<a class="btn" href="/handlers/erp_api.php?action=export_suppliers_costs_csv">📥 CSV</a>` : ''}
          </div>
        </div>
      </div>

      <div class="card">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:10px;">
          <h3 style="font-size:15px;">📋 ${ar ? 'مصفوفة تكاليف الرحلات والسفاري المعتمدة من شيتات الحجز والحسابات' : 'Audited Trip & Desert Safari Supplier Cost Matrix'} (${costs.length})</h3>
          <span style="font-size:11.5px;color:#fde68a;">${canEdit ? (ar ? '✅ صلاحية المحاسبة مفعّلة: اضغط ✏️ لتحديث أي تكلفة فوراً' : '✅ Accounting Authority Active: Tap ✏️ Edit to update any cost live') : (ar ? '👁️ عرض فقط (التعديل متاح لقسم الحسابات والإدارة)' : '👁️ Read-Only (Cost updates restricted to Accounting & Owners)')}</span>
        </div>
        <div class="table-wrap" style="max-height:560px;">
          <table>
            <thead>
              <tr>
                <th>${ar ? 'الرحلة / نوع السفاري' : 'Trip / Safari Variant'}</th>
                <th>${ar ? 'المورد' : 'Supplier'}</th>
                <th>${ar ? 'وحدة التسعير' : 'Pricing Basis'}</th>
                <th class="num">${ar ? 'تكلفة البالغ / الوحدة' : 'Adult / Unit Cost'}</th>
                <th class="num">${ar ? 'تكلفة الطفل' : 'Child Cost'}</th>
                <th class="num">${ar ? 'تكلفة الرضيع' : 'Infant Cost'}</th>
                <th class="num">${ar ? 'سعر البيع (€)' : 'Sell Tariff (€)'}</th>
                <th>${ar ? 'نظام العمولة' : 'Mode'}</th>
                ${canEdit ? `<th>${ar ? 'تحديث المحاسبة' : 'Update'}</th>` : ''}
              </tr>
            </thead>
            <tbody>
              ${!costs.length ? `<tr><td colspan="9" style="text-align:center;color:var(--muted);padding:18px;">No matching cost items found.</td></tr>` : costs.map((c) => {
                const origBadge = c.cost_currency && c.cost_currency !== 'EGP'
                  ? `<div style="font-size:10.5px;color:#7dd3fc;">(${fmt(c.adult_cost_orig || c.unit_cost_orig, 1)} ${esc(c.cost_currency)})</div>`
                  : '';
                const mainCostEgp = Number(c.pricing_basis !== 'PER_PAX' && Number(c.unit_cost_egp) > 0 ? c.unit_cost_egp : c.adult_cost_egp);
                const encoded = encodeURIComponent(JSON.stringify(c));
                return `
                  <tr>
                    <td>
                      <div style="font-weight:800;color:#f8fafc;">${esc(ar ? (c.name_ar || c.name_en) : c.name_en)}</div>
                      <div style="font-size:10.5px;color:var(--muted);"><code>${esc(c.item_code)}</code> ${c.sheet_formula_note ? '• ' + esc(c.sheet_formula_note) : ''}</div>
                    </td>
                    <td>
                      <button type="button" class="pill" style="font-size:10.5px;cursor:pointer;background:rgba(0,210,255,0.12);border-color:rgba(0,210,255,0.4);color:#7dd3fc;" onclick="openEntityDossier('SUPPLIER', '${esc(c.supplier_code)}')" title="${ar ? 'افتح كشف حساب المورد والدفعات' : 'Open Supplier Statement & Installments'}">📒 ${esc(ar ? (c.supplier_name_ar || c.supplier_name_en) : c.supplier_name_en)}</button>
                    </td>
                    <td style="font-size:11.5px;font-weight:700;color:#fde68a;">${esc(basisLabel(c.pricing_basis, c.capacity_pax))}</td>
                    <td class="num"><b style="color:#fca5a5;">${fmt(mainCostEgp)} EGP</b>${origBadge}</td>
                    <td class="num">${Number(c.child_cost_egp) > 0 ? `${fmt(c.child_cost_egp)} EGP` : '<span style="color:var(--muted);">0</span>'}</td>
                    <td class="num">${Number(c.infant_cost_egp) > 0 ? `${fmt(c.infant_cost_egp)} EGP` : '<span class="pos">FREE (0)</span>'}</td>
                    <td class="num"><b class="pos">€${fmt(c.adult_sell_eur || c.unit_sell_eur, 0)}</b>${Number(c.child_sell_eur) > 0 ? `<div style="font-size:10px;color:var(--muted);">Ch €${fmt(c.child_sell_eur, 0)}</div>` : ''}</td>
                    <td><span class="pill" style="${c.sale_mode === 'OUT_SIDE' ? 'border-color:#f59e0b;color:#fde68a;' : ''}">${esc(c.sale_mode)}</span></td>
                    ${canEdit ? `<td><button type="button" class="btn btn-amber" style="padding:5px 10px;font-size:11.5px;" onclick="openTripCostModal('${encoded}')">✏️ ${ar ? 'تعديل' : 'Edit'}</button></td>` : ''}
                  </tr>
                `;
              }).join('')}
            </tbody>
          </table>
        </div>
      </div>
    `;
  } else if (sub === 'vendors') {
    bodyHtml = `
      <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:12px;">
        <h3 style="font-size:15px;">🏭 ${ar ? 'دليل الموردين وشركات التنفيذ وحساباتهم والدفعات المسددة (شيت الموردين 2026)' : 'Active Suppliers & Vendors — Click Any Supplier for Full Statement & Installments'} (${suppliers.length})</h3>
        ${canEdit ? `<button type="button" class="btn btn-primary" onclick="openSupplierModal(null)">➕ ${ar ? 'إضافة مورد جديد' : 'Add New Supplier'}</button>` : ''}
      </div>
      <div class="grid grid-2">
        ${suppliers.map((s) => {
          const finalBal = Number(s.final_balance_egp !== undefined ? s.final_balance_egp : -Number(s.current_balance_egp || 0));
          const instPaid = Number(s.total_installments_egp || 0);
          const totAcc = Number(s.total_accrued_egp || s.booked_cogs_egp || 0);
          const wd = waDigits(s.whatsapp || s.phone || '');
          const encS = encodeURIComponent(JSON.stringify(s));
          const isInternal = s.supplier_code === 'SEA_COLLEGE';
          return `
            <div class="card" style="display:flex;flex-direction:column;justify-content:space-between;gap:10px;border-color:${finalBal > 0 ? 'rgba(245,158,11,0.38)' : 'var(--border)'};">
              <div>
                <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:8px;">
                  <div style="${!isInternal ? 'cursor:pointer;' : ''}" ${!isInternal ? `onclick="openEntityDossier('SUPPLIER', '${esc(s.supplier_code)}')"` : ''}>
                    <div style="font-size:15px;font-weight:900;color:#f8fafc;${!isInternal ? 'text-decoration:underline;text-decoration-color:rgba(0,210,255,0.5);' : ''}">${esc(ar ? (s.name_ar || s.name_en) : s.name_en)}</div>
                    <div style="font-size:11px;color:var(--cyan);"><code>${esc(s.supplier_code)}</code> • Sheet Tab: <b>${esc(s.sheet_tab_name || '—')}</b> • Currency: <b>${esc(s.settlement_currency || 'EGP')}</b></div>
                  </div>
                  <span class="pill">${esc(s.category_code)}</span>
                </div>
                <div style="font-size:12px;color:#cbd5e1;margin-top:8px;line-height:1.45;">${esc(s.notes || '—')}</div>
                <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin-top:10px;padding:8px;border-radius:10px;background:rgba(6,21,38,0.68);border:1px solid var(--border);">
                  <div>
                    <div style="font-size:10px;color:var(--muted);">${ar ? 'إجمالي المستحق' : 'Total Billed'}</div>
                    <div style="font-size:13px;font-weight:800;color:#fde68a;">${fmt(totAcc)} EGP</div>
                  </div>
                  <div>
                    <div style="font-size:10px;color:var(--muted);">${ar ? 'العربون والأقساط المسددة' : 'Deposits & Installments'}</div>
                    <div style="font-size:13px;font-weight:800;color:#34d399;">${fmt(instPaid)} EGP</div>
                  </div>
                  <div>
                    <div style="font-size:10px;color:var(--muted);">${ar ? 'الرصيد النهائي الصافي' : 'Final Net Balance'}</div>
                    <div style="font-size:13.5px;font-weight:900;color:${finalBal > 0 ? '#fda4af' : '#34d399'};">${fmt(finalBal)} EGP</div>
                  </div>
                </div>
              </div>
              <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;flex-wrap:wrap;border-top:1px solid var(--border);padding-top:8px;">
                <div style="display:flex;gap:6px;flex-wrap:wrap;">
                  ${!isInternal ? `<button type="button" class="btn btn-amber" style="padding:5px 10px;font-size:11.5px;font-weight:900;" onclick="openSupplierInvoiceModal('${esc(s.supplier_code)}', '2026-11')">🧾 ${ar ? 'فاتورة المورد الشهرية (خصم الباقي المحصل)' : 'Monthly Invoice (Less Rest Cut)'}</button>` : ''}
                  ${!isInternal ? `<button type="button" class="btn btn-primary" style="padding:5px 10px;font-size:11.5px;font-weight:900;" onclick="openEntityDossier('SUPPLIER', '${esc(s.supplier_code)}')">📒 ${ar ? 'كشف الحساب والدفعات' : 'Statement & Installments'}</button>` : ''}
                  ${s.sheet_tab_name ? `<button type="button" class="btn" style="padding:4px 9px;font-size:11px;color:#7dd3fc;" onclick="openExecutorLedgerModal('${esc(s.sheet_tab_name)}', '2026-11')">🛥️ ${ar ? 'شيت المنفذ' : 'Executor Sheet'}</button>` : ''}
                  ${s.phone ? `<a class="btn" style="padding:4px 9px;font-size:11px;" href="tel:${esc(s.phone)}">📞 ${esc(s.contact_person || s.phone)}</a>` : ''}
                  ${wd.length >= 8 ? `<a class="btn btn-emerald" style="padding:4px 9px;font-size:11px;" href="https://wa.me/${esc(wd)}" target="_blank" rel="noopener">💬 WhatsApp</a>` : ''}
                  <button type="button" class="btn" style="padding:4px 9px;font-size:11px;" onclick="STATE.suppliersSubTab='costs';setSuppliersFilter('ALL','${esc(s.supplier_code)}');">📋 ${ar ? 'أسعار المورد' : 'View Rates'}</button>
                </div>
                ${canEdit ? `<button type="button" class="btn btn-amber" style="padding:4px 9px;font-size:11px;" onclick="openSupplierModal('${encS}')">✏️ ${ar ? 'تعديل' : 'Edit'}</button>` : ''}
              </div>
            </div>
          `;
        }).join('')}
      </div>
    `;
  } else {
    bodyHtml = `
      <div class="card">
        <h3 style="font-size:15px;margin-bottom:10px;">🛡️ ${ar ? 'سجل الرقابة المحاسبية لتعديلات تكاليف الرحلات والموردين' : 'Immutable Accounting Cost Update Audit Log'} (${audits.length})</h3>
        <div class="table-wrap" style="max-height:480px;">
          <table>
            <thead>
              <tr>
                <th>UTC Timestamp</th>
                <th>Changed By</th>
                <th>Item / Trip</th>
                <th>Supplier</th>
                <th class="num">Adult / Unit Cost (Prev → New)</th>
                <th class="num">Child Cost (Prev → New)</th>
                <th>Reason</th>
              </tr>
            </thead>
            <tbody>
              ${!audits.length ? `<tr><td colspan="7" style="text-align:center;color:var(--muted);padding:16px;">No cost changes logged yet — initial tariff seeded from 2026 الموردين &amp; RESERVATION sheets.</td></tr>` : audits.map((a) => `
                <tr>
                  <td>${esc(String(a.changed_at || '').slice(0, 19).replace('T', ' '))}</td>
                  <td><b>@${esc(a.changed_by)}</b> <span style="font-size:10px;color:var(--muted);">(${esc(a.changed_by_role)})</span></td>
                  <td><b>${esc(a.item_name_en || a.item_code)}</b><div style="font-size:10px;color:var(--muted);"><code>${esc(a.item_code)}</code></div></td>
                  <td><span class="pill">${esc(a.supplier_code)}</span></td>
                  <td class="num">${fmt(a.prev_adult_cost_egp || a.prev_unit_cost_egp)} → <b class="pos">${fmt(a.new_adult_cost_egp || a.new_unit_cost_egp)} EGP</b></td>
                  <td class="num">${fmt(a.prev_child_cost_egp)} → <b>${fmt(a.new_child_cost_egp)} EGP</b></td>
                  <td>${esc(a.reason_notes || '')}</td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
      </div>
    `;
  }

  return `
    <div class="grid grid-kpi" style="margin-bottom:14px;">
      <div class="card">
        <div class="kpi-label">🏭 ${ar ? 'الموردين المعتمدين' : 'Active Suppliers & Vendors'}</div>
        <div class="kpi-val">${fmt(k.total_suppliers || 0)}</div>
        <div class="kpi-sub">Bakar Safari • A.Saad • One Tour • Dolphin • Sub • Sharmina</div>
      </div>
      <div class="card">
        <div class="kpi-label">📋 ${ar ? 'بنود تكلفة الرحلات' : 'Trip & Variant Cost SKUs'}</div>
        <div class="kpi-val" style="color:var(--cyan);">${fmt(k.total_cost_items || 0)}</div>
        <div class="kpi-sub">${ar ? 'بالغ / طفل / رضيع + وحدات السفاري' : 'Adult / Child / Infant + Vehicle Units'}</div>
      </div>
      <div class="card">
        <div class="kpi-label">🏜️ ${ar ? 'خيارات السفاري والبدوي' : 'Safari & Bedouin Variants'}</div>
        <div class="kpi-val" style="color:#fde68a;">${fmt(k.safari_variants_count || 0)}</div>
        <div class="kpi-sub">1S/2D Quad • Buggy 2P/4P • Camel • 1h • Star • VIP Dinner</div>
      </div>
      <div class="card">
        <div class="kpi-label">💳 ${ar ? 'إجمالي مستحقات الموردين (AP)' : 'Net Suppliers Payable (AP)'}</div>
        <div class="kpi-val" style="color:#fda4af;">${fmt(k.net_ap_payable_egp || 0)} EGP</div>
        <div class="kpi-sub">${ar ? 'مربوط بشيت الموردين والحسابات' : 'Synced with AP Counterparties'}</div>
      </div>
    </div>

    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px;">
      <button type="button" class="btn ${sub === 'costs' ? 'btn-primary' : ''}" onclick="STATE.suppliersSubTab='costs';renderApp();">🏜️🛥️ ${ar ? 'مصفوفة تكاليف الرحلات والسفاري (تحديث المحاسبة)' : 'Trip & Safari Cost Matrix (Accounting Editable)'}</button>
      <button type="button" class="btn ${sub === 'vendors' ? 'btn-primary' : ''}" onclick="STATE.suppliersSubTab='vendors';renderApp();">🏭 ${ar ? 'دليل وحسابات الموردين' : 'Suppliers & Vendors Directory'} (${suppliers.length})</button>
      <button type="button" class="btn ${sub === 'audit' ? 'btn-primary' : ''}" onclick="STATE.suppliersSubTab='audit';renderApp();">🛡️ ${ar ? 'سجل تعديلات التكلفة' : 'Cost Update Audit Log'} (${audits.length})</button>
    </div>

    ${bodyHtml}
  `;
}

function syncTripCostBasisFields() {
  const b = document.getElementById('tcmBasis').value;
  const capEl = document.getElementById('tcmCapPax');
  if (b === 'DOUBLE_QUAD' || b === 'BUGGY_2PAX') capEl.value = '2';
  else if (b === 'BUGGY_4PAX') capEl.value = '4';
  else if (b === 'SINGLE_QUAD' || b === 'PER_PAX' || b === 'CAMEL_ADDON' || b === 'CAMEL_1HR' || b === 'STAR_GAZING' || b === 'BEDOUIN_DINNER' || b === 'VIP_BEDOUIN_DINNER') capEl.value = '1';
}

function openTripCostModal(encodedRow) {
  const d = STATE.suppliersHub || {};
  const sups = d.suppliers || [];
  const mt = d.master_trips || [];
  const row = encodedRow ? JSON.parse(decodeURIComponent(encodedRow)) : null;

  const supSel = document.getElementById('tcmSupplier');
  supSel.innerHTML = sups.map((s) => `<option value="${esc(s.supplier_code)}">${esc(s.name_en)} (${esc(s.supplier_code)})</option>`).join('');

  const mtSel = document.getElementById('tcmLinkedTrip');
  mtSel.innerHTML = `<option value="">— Standalone Safari Variant / Add-On (No Master Link) —</option>`
    + mt.map((m) => `<option value="${esc(m.trip_code)}">${esc(m.unified_name_en)} [${esc(m.trip_code)}]</option>`).join('');

  document.getElementById('tcmTitle').textContent = row
    ? `✏️ Update Supplier Cost: ${row.name_en}`
    : '➕ Add New Trip or Safari Variant Cost';

  document.getElementById('tcmItemCode').value = row ? row.item_code : '';
  document.getElementById('tcmItemCode').readOnly = !!row;
  mtSel.value = row ? (row.linked_trip_code || '') : '';
  document.getElementById('tcmNameEn').value = row ? row.name_en : '';
  document.getElementById('tcmNameAr').value = row ? row.name_ar : '';
  document.getElementById('tcmCatGrp').value = row ? row.category_group : 'DESERT_SAFARI';
  supSel.value = row ? row.supplier_code : 'AP_BAKAR';
  document.getElementById('tcmBasis').value = row ? row.pricing_basis : 'PER_PAX';
  document.getElementById('tcmCapPax').value = String(row ? (row.capacity_pax || 1) : 1);
  document.getElementById('tcmCurr').value = row ? (row.cost_currency || 'EGP') : 'EGP';

  const curr = row ? (row.cost_currency || 'EGP') : 'EGP';
  document.getElementById('tcmAdultCost').value = String(row ? (curr !== 'EGP' && Number(row.adult_cost_orig) > 0 ? row.adult_cost_orig : row.adult_cost_egp) : 0);
  document.getElementById('tcmChildCost').value = String(row ? (curr !== 'EGP' && Number(row.child_cost_orig) > 0 ? row.child_cost_orig : row.child_cost_egp) : 0);
  document.getElementById('tcmInfantCost').value = String(row ? (curr !== 'EGP' && Number(row.infant_cost_orig) > 0 ? row.infant_cost_orig : row.infant_cost_egp) : 0);
  document.getElementById('tcmUnitCost').value = String(row ? (curr !== 'EGP' && Number(row.unit_cost_orig) > 0 ? row.unit_cost_orig : row.unit_cost_egp) : 0);

  document.getElementById('tcmAdultEur').value = String(row ? (row.adult_sell_eur || row.unit_sell_eur || 0) : 0);
  document.getElementById('tcmChildEur').value = String(row ? (row.child_sell_eur || 0) : 0);
  document.getElementById('tcmInfantEur').value = String(row ? (row.infant_sell_eur || 0) : 0);
  document.getElementById('tcmSaleMode').value = row ? (row.sale_mode || 'OUT_SIDE') : 'OUT_SIDE';
  document.getElementById('tcmIsSafariComp').checked = row ? Number(row.is_safari_component || 0) === 1 : false;
  document.getElementById('tcmFormulaNote').value = row ? (row.sheet_formula_note || '') : '';
  document.getElementById('tcmReason').value = 'Updated by Accounting per latest supplier tariff';

  document.getElementById('tripCostModal').style.display = 'flex';
}

async function submitTripCostForm(e) {
  e.preventDefault();
  const curr = document.getElementById('tcmCurr').value || 'EGP';
  const adVal = Number(document.getElementById('tcmAdultCost').value || 0);
  const chVal = Number(document.getElementById('tcmChildCost').value || 0);
  const inVal = Number(document.getElementById('tcmInfantCost').value || 0);
  const unVal = Number(document.getElementById('tcmUnitCost').value || adVal);
  const payload = {
    action: 'save_trip_cost',
    item_code: document.getElementById('tcmItemCode').value.trim(),
    linked_trip_code: document.getElementById('tcmLinkedTrip').value,
    name_en: document.getElementById('tcmNameEn').value.trim(),
    name_ar: document.getElementById('tcmNameAr').value.trim(),
    category_group: document.getElementById('tcmCatGrp').value,
    supplier_code: document.getElementById('tcmSupplier').value,
    pricing_basis: document.getElementById('tcmBasis').value,
    capacity_pax: Number(document.getElementById('tcmCapPax').value || 1),
    cost_currency: curr,
    adult_cost_orig: adVal,
    child_cost_orig: chVal,
    infant_cost_orig: inVal,
    unit_cost_orig: unVal,
    adult_sell_eur: Number(document.getElementById('tcmAdultEur').value || 0),
    child_sell_eur: Number(document.getElementById('tcmChildEur').value || 0),
    infant_sell_eur: Number(document.getElementById('tcmInfantEur').value || 0),
    unit_sell_eur: Number(document.getElementById('tcmAdultEur').value || 0),
    sale_mode: document.getElementById('tcmSaleMode').value,
    is_safari_component: document.getElementById('tcmIsSafariComp').checked ? 1 : 0,
    sheet_formula_note: document.getElementById('tcmFormulaNote').value.trim(),
    reason_notes: document.getElementById('tcmReason').value.trim()
  };
  if (curr === 'EGP') {
    payload.adult_cost_egp = adVal;
    payload.child_cost_egp = chVal;
    payload.infant_cost_egp = inVal;
    payload.unit_cost_egp = unVal;
  }
  const res = await apiPost(payload);
  if (!res || !res.ok) {
    alert((res && res.error) || 'Failed to save supplier cost');
    return;
  }
  document.getElementById('tripCostModal').style.display = 'none';
  STATE.sellerCatalog = null; // refresh live catalog costs too!
  showToast('✅ Supplier cost saved & synced across ERP!');
  await reloadSuppliersHub();
}

function openSupplierModal(encodedSup) {
  const s = encodedSup ? JSON.parse(decodeURIComponent(encodedSup)) : null;
  document.getElementById('semTitle').textContent = s ? `✏️ Edit Supplier: ${s.name_en}` : '➕ Add New Supplier / Vendor';
  document.getElementById('semCode').value = s ? s.supplier_code : '';
  document.getElementById('semCode').readOnly = !!s;
  document.getElementById('semCat').value = s ? (s.category_code || 'DESERT_SAFARI') : 'DESERT_SAFARI';
  document.getElementById('semNameEn').value = s ? s.name_en : '';
  document.getElementById('semNameAr').value = s ? s.name_ar : '';
  document.getElementById('semContact').value = s ? (s.contact_person || '') : '';
  document.getElementById('semPhone').value = s ? (s.phone || '') : '';
  document.getElementById('semCurr').value = s ? (s.settlement_currency || 'EGP') : 'EGP';
  document.getElementById('semSheetTab').value = s ? (s.sheet_tab_name || '') : '';
  document.getElementById('semOpenBal').value = String(s ? (s.opening_balance_egp || 0) : 0);
  document.getElementById('semCurrBal').value = String(s ? (s.current_balance_egp || 0) : 0);
  document.getElementById('semNotes').value = s ? (s.notes || '') : '';
  document.getElementById('supplierEditModal').style.display = 'flex';
}

async function submitSupplierForm(e) {
  e.preventDefault();
  const res = await apiPost({
    action: 'save_supplier',
    supplier_code: document.getElementById('semCode').value.trim(),
    category_code: document.getElementById('semCat').value,
    name_en: document.getElementById('semNameEn').value.trim(),
    name_ar: document.getElementById('semNameAr').value.trim(),
    contact_person: document.getElementById('semContact').value.trim(),
    phone: document.getElementById('semPhone').value.trim(),
    settlement_currency: document.getElementById('semCurr').value,
    sheet_tab_name: document.getElementById('semSheetTab').value.trim(),
    opening_balance_egp: Number(document.getElementById('semOpenBal').value || 0),
    current_balance_egp: Number(document.getElementById('semCurrBal').value || 0),
    notes: document.getElementById('semNotes').value.trim()
  });
  if (!res || !res.ok) {
    alert((res && res.error) || 'Failed to save supplier');
    return;
  }
  document.getElementById('supplierEditModal').style.display = 'none';
  showToast('🏭 Supplier saved to directory & AP ledger!');
  await reloadSuppliersHub();
}

/* ================= v3.5 STAFF BONUS & ALLOWANCE / ADVANCE MODULE ================= */
async function openStaffRewardsTab() {
  STATE.activeTab = 'staff_rewards';
  STATE.staffRewards = null;
  return renderApp();
}

async function reloadStaffRewards() {
  const res = await apiGet({
    action: 'staff_bonuses_allowances',
    type: STATE.staffRewardsType || 'ALL',
    month: STATE.staffRewardsMonth || 'ALL'
  });
  if (res && res.ok) {
    STATE.staffRewards = res;
  }
  renderApp();
}

function renderStaffRewardsTab(ar) {
  const d = STATE.staffRewards || {};
  const k = d.kpis || {};
  const canManage = !!d.can_manage_all;
  const canBonus = !!d.can_award_bonus;
  const rows = d.items || [];
  const tf = STATE.staffRewardsType || 'ALL';

  return `
    <div class="grid grid-kpi" style="margin-bottom:14px;">
      <div class="card" style="border-color:rgba(251,191,36,0.4);">
        <div class="kpi-label">🎁 ${ar ? 'إجمالي المكافآت المعتمدة (Bonuses)' : 'Approved Staff Bonuses'}</div>
        <div class="kpi-val" style="color:#fde68a;">${fmt(k.total_bonuses_egp || 0)} EGP</div>
        <div class="kpi-sub">${ar ? 'مكافآت التميز والتارجت وتقييم الضيوف' : 'Performance, 5★ Reviews & Target Rewards'}</div>
      </div>
      <div class="card" style="border-color:rgba(16,185,129,0.4);">
        <div class="kpi-label">🍱 ${ar ? 'البدلات المعتمدة (Allowances)' : 'Approved Staff Allowances'}</div>
        <div class="kpi-val" style="color:#34d399;">${fmt(k.total_allowances_egp || 0)} EGP</div>
        <div class="kpi-sub">${ar ? 'بدل انتقالات • وجبات • سكن • شيفت إضافي' : 'Transport • Meals • Housing • Extra Shifts'}</div>
      </div>
      <div class="card">
        <div class="kpi-label">💵 ${ar ? 'السلف المنصرفة (Advances)' : 'Approved Salary Advances'}</div>
        <div class="kpi-val" style="color:var(--cyan);">${fmt(k.total_advances_egp || 0)} EGP</div>
        <div class="kpi-sub">${ar ? 'مرتبطة تلقائياً بشيت المرتبات والخزينة' : 'Linked to Monthly Payroll & Cash Safe'}</div>
      </div>
      <div class="card">
        <div class="kpi-label">⏳ ${ar ? 'طلبات بانتظار الاعتماد' : 'Pending Staff Requests'}</div>
        <div class="kpi-val" style="color:${Number(k.pending_count || 0) > 0 ? '#f59e0b' : '#94a3b8'};">${fmt(k.pending_count || 0)}</div>
        <div class="kpi-sub">${fmt(k.approved_count || 0)} ${ar ? 'عملية معتمدة' : 'approved records'}</div>
      </div>
    </div>

    <div class="card" style="margin-bottom:12px;display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;">
      <div style="display:flex;gap:6px;flex-wrap:wrap;">
        <button type="button" class="btn ${tf === 'ALL' ? 'btn-primary' : ''}" onclick="STATE.staffRewardsType='ALL';reloadStaffRewards();">${ar ? 'الكل' : 'All'}</button>
        <button type="button" class="btn ${tf === 'BONUS' ? 'btn-primary' : ''}" onclick="STATE.staffRewardsType='BONUS';reloadStaffRewards();">🎁 ${ar ? 'المكافآت (Bonus)' : 'Bonuses'}</button>
        <button type="button" class="btn ${tf === 'ALLOWANCE' ? 'btn-primary' : ''}" onclick="STATE.staffRewardsType='ALLOWANCE';reloadStaffRewards();">🍱 ${ar ? 'البدلات (Allowance)' : 'Allowances'}</button>
        <button type="button" class="btn ${tf === 'ADVANCE' ? 'btn-primary' : ''}" onclick="STATE.staffRewardsType='ADVANCE';reloadStaffRewards();">💵 ${ar ? 'السلف (Advance)' : 'Advances'}</button>
      </div>
      <div style="display:flex;gap:8px;flex-wrap:wrap;">
        ${canBonus ? `<button type="button" class="btn btn-amber" onclick="openStaffRewardModal('BONUS')">🏆 ${ar ? '+ صرف مكافأة لموظف (Bonus)' : '+ Award Staff Bonus'}</button>` : ''}
        <button type="button" class="btn btn-emerald" onclick="openStaffRewardModal('ALLOWANCE')">🍱 ${canManage ? (ar ? '+ تسجيل بدل / سلفة موظف' : '+ Record Allowance / Advance') : (ar ? '+ طلب بدل أو سلفة' : '+ Request Allowance / Advance')}</button>
      </div>
    </div>

    <div class="card">
      <h3 style="font-size:15px;margin-bottom:10px;">📋 ${canManage ? (ar ? 'سجل مكافآت وبدلات وسلف جميع الموظفين' : 'All Staff Bonuses, Allowances & Salary Advances Ledger') : (ar ? 'سجل مكافآتي وبدلاتي الخاصة' : 'My Personal Bonuses & Allowances')} (${rows.length})</h3>
      <div class="table-wrap" style="max-height:520px;">
        <table>
          <thead>
            <tr>
              <th>${ar ? 'التاريخ' : 'Date'}</th>
              <th>${ar ? 'الموظف' : 'Staff Member'}</th>
              <th>${ar ? 'النوع' : 'Type'}</th>
              <th>${ar ? 'التصنيف والسبب' : 'Category & Reason'}</th>
              <th class="num">${ar ? 'المبلغ (EGP)' : 'Amount (EGP)'}</th>
              <th>${ar ? 'طريقة الصرف' : 'Payout Safe'}</th>
              <th>${ar ? 'الحالة' : 'Status'}</th>
              ${canManage ? `<th>${ar ? 'اعتماد المحاسبة' : 'Action'}</th>` : ''}
            </tr>
          </thead>
          <tbody>
            ${!rows.length ? `<tr><td colspan="8" style="text-align:center;color:var(--muted);padding:18px;">${ar ? 'لا توجد مكافآت أو بدلات مسجلة بعد.' : 'No staff bonuses or allowances recorded yet.'}</td></tr>` : rows.map((r) => {
              const isPend = r.status === 'REQUESTED';
              const isRej = r.status === 'REJECTED';
              const typeBadge = r.entry_type === 'BONUS'
                ? `<span class="pill" style="background:rgba(245,158,11,0.18);border-color:#f59e0b;color:#fde68a;">🎁 BONUS</span>`
                : (r.entry_type === 'ALLOWANCE'
                    ? `<span class="pill" style="background:rgba(16,185,129,0.16);border-color:#10b981;color:#34d399;">🍱 ALLOWANCE</span>`
                    : `<span class="pill">💵 ADVANCE</span>`);
              return `
                <tr>
                  <td><b>${esc(r.tx_date)}</b><div style="font-size:10px;color:var(--muted);">${esc(r.period_month)}</div></td>
                  <td>
                    <div style="font-weight:800;cursor:pointer;color:#7dd3fc;text-decoration:underline;" onclick="openTeamProfileDossier('${esc(r.emp_username)}', '${esc(r.role_code || 'STAFF')}')" title="${ar ? 'افتح كشف حساب الموظف الكامل' : 'Open full financial statement'}">${esc(ar ? (r.emp_name_ar || r.emp_name_en) : r.emp_name_en)}</div>
                    <div style="font-size:10.5px;color:var(--muted);">@${esc(r.emp_username)} • ${esc(r.branch_code)}</div>
                  </td>
                  <td>${typeBadge}</td>
                  <td>
                    <div style="font-size:11px;font-weight:800;color:#7dd3fc;">${esc(r.category)}</div>
                    <div style="font-size:12px;">${esc(ar ? (r.reason_ar || r.reason_en) : r.reason_en)}</div>
                  </td>
                  <td class="num"><b style="font-size:14px;color:${r.entry_type === 'BONUS' ? '#fde68a' : '#34d399'};">${fmt(r.amount_egp)} EGP</b></td>
                  <td style="font-size:11.5px;">${esc(r.safe_code === 'NONE_PAYROLL' ? (ar ? 'شيت المرتبات' : 'Monthly Payroll') : r.safe_code)}</td>
                  <td>
                    <span class="pill" style="${isPend ? 'border-color:#f59e0b;color:#fde68a;' : (isRej ? 'border-color:#f43f5e;color:#fda4af;' : 'border-color:#10b981;color:#34d399;')}">
                      ${esc(r.status)}
                    </span>
                    ${r.approved_by ? `<div style="font-size:10px;color:var(--muted);">by @${esc(r.approved_by)}</div>` : ''}
                  </td>
                  ${canManage ? `
                    <td>
                      ${isPend ? `
                        <div style="display:flex;gap:4px;flex-wrap:wrap;">
                          <button type="button" class="btn btn-emerald" style="padding:4px 8px;font-size:11px;" onclick="decideStaffReward(${Number(r.id)}, 'APPROVED_PAID', '${esc(r.safe_code || 'SAFE_CYRENE')}')">✅ Pay</button>
                          <button type="button" class="btn" style="padding:4px 8px;font-size:11px;" onclick="decideStaffReward(${Number(r.id)}, 'POSTED_TO_PAYROLL', 'NONE_PAYROLL')">📋 Payroll</button>
                          <button type="button" class="btn" style="padding:4px 8px;font-size:11px;border-color:#f43f5e;color:#fda4af;" onclick="decideStaffReward(${Number(r.id)}, 'REJECTED', 'NONE_PAYROLL')">✕</button>
                        </div>
                      ` : '<span style="font-size:11px;color:var(--muted);">✓ Done</span>'}
                    </td>
                  ` : ''}
                </tr>
              `;
            }).join('')}
          </tbody>
        </table>
      </div>
    </div>
  `;
}

function syncStaffRewardTypeUI() {
  const d = STATE.staffRewards || {};
  const canManage = !!d.can_manage_all;
  const canBonus = !!d.can_award_bonus;
  const tEl = document.getElementById('srmEntryType');
  if (!canBonus && tEl.value === 'BONUS') {
    tEl.value = 'ALLOWANCE';
  }
  const isBonus = tEl.value === 'BONUS';
  const celWrap = document.getElementById('srmInboxCelebrateWrap');
  if (celWrap) {
    celWrap.style.display = (isBonus && hasPerm('bi.view_executive')) ? 'block' : 'none';
  }
  const safeWrap = document.getElementById('srmSafeWrap');
  if (safeWrap) {
    safeWrap.style.display = canManage ? 'block' : 'none';
  }
}

function applyStaffRewardPreset(eType, cat, rEn, rAr) {
  const d = STATE.staffRewards || {};
  if (eType === 'BONUS' && !d.can_award_bonus) return;
  document.getElementById('srmEntryType').value = eType;
  document.getElementById('srmCategory').value = cat;
  document.getElementById('srmReasonEn').value = rEn;
  document.getElementById('srmReasonAr').value = rAr;
  syncStaffRewardTypeUI();
}

function openStaffRewardModal(defaultType) {
  const d = STATE.staffRewards || {};
  const canManage = !!d.can_manage_all;
  const canBonus = !!d.can_award_bonus;
  const staff = d.staff_directory || [];
  const empSel = document.getElementById('srmEmpUser');
  empSel.innerHTML = staff.map((s) => `<option value="${esc(s.username)}">${esc(s.display_name_en)} (${esc(s.role_code)} • ${esc(s.branch_scope || 'ALL')})</option>`).join('');
  document.getElementById('srmEmpWrap').style.display = canManage ? 'block' : 'none';

  const typeSel = document.getElementById('srmEntryType');
  Array.from(typeSel.options).forEach((opt) => {
    if (opt.value === 'BONUS') opt.disabled = !canBonus;
  });
  typeSel.value = (defaultType === 'BONUS' && canBonus) ? 'BONUS' : 'ALLOWANCE';
  document.getElementById('srmPresetBar').style.display = canManage ? 'flex' : 'none';
  document.getElementById('srmAmount').value = typeSel.value === 'BONUS' ? '1500' : '800';
  document.getElementById('srmReasonEn').value = typeSel.value === 'BONUS' ? 'Performance & Guest Care Bonus' : 'Operational Transport / Shift Allowance';
  document.getElementById('srmReasonAr').value = typeSel.value === 'BONUS' ? 'مكافأة تميز وأداء رائع مع الضيوف' : 'بدل انتقالات وتشغيل';
  document.getElementById('srmTitle').textContent = canManage
    ? (typeSel.value === 'BONUS' ? '🏆 Award Staff Bonus (صرف مكافأة موظف)' : '🍱 Record Staff Allowance / Advance')
    : '📝 Request Staff Allowance / Salary Advance';
  syncStaffRewardTypeUI();
  document.getElementById('staffRewardModal').style.display = 'flex';
}

async function submitStaffRewardForm(e) {
  e.preventDefault();
  const payload = {
    action: 'save_staff_bonus_allowance',
    emp_username: document.getElementById('srmEmpUser').value,
    entry_type: document.getElementById('srmEntryType').value,
    category: document.getElementById('srmCategory').value,
    amount_orig: Number(document.getElementById('srmAmount').value || 0),
    currency: document.getElementById('srmCurr').value,
    safe_code: document.getElementById('srmSafeCode').value,
    tx_date: document.getElementById('srmDate').value,
    reason_en: document.getElementById('srmReasonEn').value.trim(),
    reason_ar: document.getElementById('srmReasonAr').value.trim(),
    broadcast_inbox: document.getElementById('srmBroadcastInbox').checked ? 1 : 0
  };
  const res = await apiPost(payload);
  if (!res || !res.ok) {
    alert((res && res.error) || 'Could not save staff bonus/allowance');
    return;
  }
  document.getElementById('staffRewardModal').style.display = 'none';
  STATE.inboxData = null;
  STATE.accountsDir = null;
  STATE.activeDossier = null;
  showToast(res.status === 'REQUESTED' ? '📝 Request sent to Accounting for approval!' : '🎉 Staff Bonus / Allowance saved!');
  await reloadStaffRewards();
}

async function decideStaffReward(id, decision, safeCode) {
  const res = await apiPost({
    action: 'decide_staff_bonus_allowance',
    id,
    decision,
    safe_code: safeCode
  });
  if (!res || !res.ok) {
    alert((res && res.error) || 'Failed to update status');
    return;
  }
  STATE.accountsDir = null;
  STATE.activeDossier = null;
  showToast(`✅ Updated: ${res.status}`);
  await reloadStaffRewards();
}

/* ================= v3.6 360° ACCOUNTS, INSTALLMENTS & ENTITY FINANCIAL DOSSIERS ================= */
async function reloadAccountsHub(filterType = null, searchQ = null) {
  if (filterType !== null) STATE.accountsFilterType = filterType;
  if (searchQ !== null) STATE.accountsSearch = searchQ;
  const res = await apiGet({
    action: 'accounts_directory',
    filter_type: STATE.accountsFilterType || 'ALL',
    q: STATE.accountsSearch || ''
  });
  if (res && res.ok) {
    STATE.accountsDir = res;
  }
  renderApp();
}

async function openEntityDossier(entityType, entityCode) {
  if (!entityCode) return;
  if (STATE.activeTab && STATE.activeTab !== 'entity_dossier') {
    STATE.prevTabBeforeDossier = STATE.activeTab;
    pushErpNavSnapshot();
  }
  STATE.dossierTargetType = entityType || 'SUPPLIER';
  STATE.dossierTargetCode = entityCode;
  STATE.dossierLineFilter = 'ALL';
  STATE.activeDossier = null;
  STATE.activeTab = 'entity_dossier';
  renderApp();
}

function openMyOwnStatement() {
  const u = STATE.user || {};
  const uname = String(u.username || '');
  if (!uname) return;
  if (u.role_code === 'SALES_REP' || u.role_code === 'ONLINE_SELLER') {
    return openEntityDossier('SALES_REP', uname);
  }
  if (u.role_code === 'FLEET_PARTNER') {
    const pCode = uname.includes('darwish') ? 'PA_DARWISH_LEASE' : (uname.includes('farid') ? 'PA_FARID_LEASE' : 'PA_PARTNERS_LEASES');
    return openEntityDossier('PARTNER', pCode);
  }
  return openEntityDossier('STAFF', uname);
}

function openTeamProfileDossier(uname, roleCode) {
  const rc = String(roleCode || '').toUpperCase();
  const un = String(uname || '');
  if (rc === 'SALES_REP' || rc === 'ONLINE_SELLER') return openEntityDossier('SALES_REP', un);
  if (rc === 'FLEET_PARTNER') {
    const pCode = un.toLowerCase().includes('darwish') ? 'PA_DARWISH_LEASE' : 'PA_FARID_LEASE';
    return openEntityDossier('PARTNER', pCode);
  }
  return openEntityDossier('STAFF', un);
}

function openPayrollRowDossier(payId, empNameAr) {
  const arName = String(empNameAr || '');
  if (arName.includes('فادى صالح')) return openEntityDossier('SALES_REP', 'fady.sales');
  if (arName === 'عمار') return openEntityDossier('SALES_REP', 'ammar.sales');
  if (arName === 'محمد على') return openEntityDossier('SALES_REP', 'moali.sales');
  if (arName === 'محمد عبدالرحمن') return openEntityDossier('SALES_REP', 'moabdo.sales');
  if (arName.includes('السكران')) return openEntityDossier('SALES_REP', 'sqran.sales');
  if (arName === 'زنفل') return openEntityDossier('SALES_REP', 'zola.sales');
  if (arName.includes('عمرو هشام')) return openEntityDossier('SALES_REP', 'amrhesham.sales');
  if (arName === 'اسلام صابر') return openEntityDossier('STAFF', 'islam.saber');
  if (arName.includes('طلال ابوالريش')) return openEntityDossier('STAFF', 'talal.jetty');
  return openEntityDossier('STAFF', 'PAY_EMP_' + Number(payId));
}

function entityTypeBadgeHtml(eType, ar) {
  const t = String(eType || '').toUpperCase();
  if (t === 'SUPPLIER') return `<span class="pill" style="border-color:#f59e0b;color:#fde68a;">🏭 ${ar ? 'مورد / مقاول' : 'Supplier'}</span>`;
  if (t === 'SALES_REP') return `<span class="pill" style="border-color:#10b981;color:#34d399;">💼 ${ar ? 'مندوب مبيعات' : 'Sales Rep'}</span>`;
  if (t === 'STAFF') return `<span class="pill" style="border-color:#00d2ff;color:#7dd3fc;">👷 ${ar ? 'موظف / طاقم' : 'Staff & Crew'}</span>`;
  if (t === 'CLIENT_AR') return `<span class="pill" style="border-color:#a855f7;color:#d8b4fe;">🏢 ${ar ? 'شركة سياحة / عميل' : 'B2B Client'}</span>`;
  return `<span class="pill" style="border-color:#fb7185;color:#fda4af;">⚓ ${ar ? 'شريك مراكب' : 'Fleet Partner'}</span>`;
}

function balanceStatusColor(statusCode) {
  if (statusCode === 'SETTLED_ZERO') return { fg: '#94a3b8', bg: 'rgba(148,163,184,0.12)', bd: 'rgba(148,163,184,0.4)' };
  if (statusCode === 'OWED_TO_COMPANY') return { fg: '#34d399', bg: 'rgba(16,185,129,0.14)', bd: 'rgba(16,185,129,0.5)' };
  if (statusCode === 'OWED_TO_PARTY') return { fg: '#fde68a', bg: 'rgba(245,158,11,0.15)', bd: 'rgba(245,158,11,0.55)' };
  return { fg: '#7dd3fc', bg: 'rgba(0,210,255,0.14)', bd: 'rgba(0,210,255,0.5)' };
}

function renderAccountsHubTab(ar) {
  const d = STATE.accountsDir || {};
  const k = d.kpis || {};
  const items = d.items || [];
  const canRec = !!d.can_record_payment;
  const fType = STATE.accountsFilterType || 'ALL';

  const catPills = [
    { id: 'ALL', lbl: ar ? `الكل (${k.total_entities || items.length})` : `All (${k.total_entities || items.length})` },
    { id: 'SUPPLIER', lbl: ar ? `🏭 الموردين (${k.suppliers_count || 0})` : `🏭 Suppliers (${k.suppliers_count || 0})` },
    { id: 'SALES_REP', lbl: ar ? `💼 المبيعات (${k.sellers_count || 0})` : `💼 Sales Reps (${k.sellers_count || 0})` },
    { id: 'STAFF', lbl: ar ? `👷 الموظفين والطقم (${k.staff_count || 0})` : `👷 Staff & Crew (${k.staff_count || 0})` },
    { id: 'CLIENT_AR', lbl: ar ? `🏢 شركات السياحة والعملاء (${k.clients_count || 0})` : `🏢 B2B Clients (${k.clients_count || 0})` },
    { id: 'PARTNER', lbl: ar ? `⚓ الشركاء والمراكب (${k.partners_count || 0})` : `⚓ Partners (${k.partners_count || 0})` }
  ];

  return `
    <div class="grid grid-kpi" style="margin-bottom:14px;">
      <div class="card" style="border-color:rgba(245,158,11,0.42);">
        <div class="kpi-label">🏭 ${ar ? 'صافي مستحقات الموردين (Suppliers AP)' : 'Suppliers Net Payable'}</div>
        <div class="kpi-val" style="color:#fde68a;">${fmt(k.suppliers_net_payable_egp || 0)} EGP</div>
        <div class="kpi-sub">${fmt(k.suppliers_count || 0)} ${ar ? 'مورد نشط • اضغط لفتح كشف الحساب' : 'active vendors • tap any row'}</div>
      </div>
      <div class="card" style="border-color:rgba(16,185,129,0.42);">
        <div class="kpi-label">💼 ${ar ? 'صافي مستحقات المبيعات (Sellers Net)' : 'Sales Reps Net Payable'}</div>
        <div class="kpi-val pos">${fmt(k.sellers_net_payable_egp || 0)} EGP</div>
        <div class="kpi-sub">${fmt(k.sellers_count || 0)} ${ar ? 'مندوب مبيعات (العمولات بعد السلف)' : 'sellers (earned minus installments)'}</div>
      </div>
      <div class="card" style="border-color:rgba(0,210,255,0.42);">
        <div class="kpi-label">👷 ${ar ? 'صافي مستحقات وسلف الموظفين والطقم' : 'Staff Payable / Advances'}</div>
        <div class="kpi-val" style="color:var(--cyan);">${fmt(k.staff_net_payable_egp || 0)} EGP</div>
        <div class="kpi-sub">${ar ? `سلف مرحلة على الموظفين: ${fmt(k.staff_advances_owed_egp || 0)} ج.م` : `Carried staff advances: ${fmt(k.staff_advances_owed_egp || 0)} EGP`}</div>
      </div>
      <div class="card" style="border-color:rgba(168,85,247,0.42);">
        <div class="kpi-label">🏢 ${ar ? 'مديونيات العملاء وشركات السياحة (AR)' : 'B2B Clients Net Receivable'}</div>
        <div class="kpi-val" style="color:#d8b4fe;">${fmt(k.clients_net_receivable_egp || 0)} EGP</div>
        <div class="kpi-sub">${fmt(k.total_installments_tracked || 0)} ${ar ? 'حركة دفعات وأقساط مسجلة' : 'tracked deposit/installment entries'}</div>
      </div>
    </div>

    <div class="card" style="margin-bottom:12px;">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:10px;">
        <div>
          <h3 style="font-size:16px;">📒 ${ar ? 'دليل كشوف الحسابات والأرصدة والدفعات الشامل (360° Financial Situation)' : '360° Counterparty & Staff Accounts — Deposits, Installments & Final Balances'}</h3>
          <p style="font-size:12px;color:var(--muted);margin-top:2px;">
            ${ar ? 'اضغط على أي مورد أو مندوب مبيعات أو موظف أو عميل تجاري B2B (مثل درويش) لفتح صفحته المالية الكاملة ومعرفة كل دفعة أو تحصيل والرصيد النهائي الصافي.' : 'Select any Supplier, Sales Rep, Staff/Crew Member, B2B Business Client (e.g. Darwish), or Partner to open their dedicated statement & period invoices.'}
          </p>
        </div>
        <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
          <button type="button" class="btn btn-emerald" style="font-weight:900;" onclick="openB2bClientInvoiceModal('AR_DARWISH', 'ALL')">
            🏢 ${ar ? 'فواتير تحصيل عملاء الشركات B2B (درويش / شرم جيت / شركات)' : 'B2B Business Clients Receivable Invoices (Darwish)'}
          </button>
          <input type="text" style="max-width:270px;" placeholder="${ar ? '🔍 ابحث بالاسم أو الكود أو التليفون...' : '🔍 Search supplier, seller, staff, agency...'}" value="${esc(STATE.accountsSearch || '')}" oninput="STATE.accountsSearch=this.value;reloadAccountsHub(null, this.value);">
        </div>
      </div>

      <div style="display:flex;gap:6px;flex-wrap:wrap;">
        ${catPills.map((cp) => `<button type="button" class="btn ${fType === cp.id ? 'btn-primary' : ''}" style="padding:6px 12px;font-size:12px;" onclick="reloadAccountsHub('${cp.id}', null)">${esc(cp.lbl)}</button>`).join('')}
      </div>
    </div>

    <div class="card">
      <div class="table-wrap" style="max-height:620px;">
        <table>
          <thead>
            <tr>
              <th>${ar ? 'الاسم والحساب' : 'Counterparty / Staff'}</th>
              <th>${ar ? 'التصنيف' : 'Category'}</th>
              <th class="num">${ar ? 'إجمالي الفواتير / المستحقات (+)' : 'Total Accrued / Billed (+)'}</th>
              <th class="num">${ar ? 'العربون والدفعات والأقساط (-)' : 'Deposits & Installments (-)'}</th>
              <th class="num">${ar ? 'الرصيد النهائي الصافي' : 'Final Net Balance'}</th>
              <th>${ar ? 'الموقف المالي الحالي' : 'Financial Status'}</th>
              <th>${ar ? 'فتح الصفحة / فاتورة / دفعة' : 'Open / Invoice / Pay'}</th>
            </tr>
          </thead>
          <tbody>
            ${!items.length ? `<tr><td colspan="7" style="text-align:center;color:var(--muted);padding:20px;">${ar ? 'لا توجد حسابات مطابقة للبحث.' : 'No matching financial accounts found.'}</td></tr>` : items.map((it) => {
              const col = balanceStatusColor(it.status_code);
              const encItem = encodeURIComponent(JSON.stringify({
                entity_type: it.entity_type,
                entity_code: it.entity_code,
                name_en: it.name_en,
                name_ar: it.name_ar,
                final_balance_egp: it.final_balance_egp,
                balance_label_en: it.balance_label_en,
                balance_label_ar: it.balance_label_ar,
                settlement_currency: it.settlement_currency || 'EGP'
              }));
              return `
                <tr style="cursor:pointer;" onclick="openEntityDossier('${esc(it.entity_type)}', '${esc(it.entity_code)}')">
                  <td>
                    <div style="font-weight:900;font-size:13.5px;color:#f8fafc;text-decoration:underline;text-decoration-color:rgba(0,210,255,0.45);">${esc(ar ? (it.name_ar || it.name_en) : it.name_en)}</div>
                    <div style="font-size:11px;color:var(--muted);"><code>${esc(it.entity_code)}</code> • ${esc(ar ? (it.subtitle_ar || it.subtitle_en) : it.subtitle_en)}</div>
                  </td>
                  <td>${entityTypeBadgeHtml(it.entity_type, ar)}</td>
                  <td class="num"><b>${fmt(it.total_accrued_egp)} EGP</b></td>
                  <td class="num" style="color:#34d399;">
                    <b>${fmt(it.total_installments_egp)} EGP</b>
                    <div style="font-size:10px;color:var(--muted);">${fmt(it.installments_count || 0)} ${ar ? 'دفعة/قسط' : 'installment(s)'}</div>
                  </td>
                  <td class="num">
                    <span style="font-size:14.5px;font-weight:900;color:${col.fg};">${fmt(it.final_balance_egp)} EGP</span>
                  </td>
                  <td>
                    <span class="pill" style="background:${col.bg};border-color:${col.bd};color:${col.fg};font-weight:800;">
                      ${esc(ar ? it.balance_label_ar : it.balance_label_en)}
                    </span>
                  </td>
                  <td onclick="event.stopPropagation();" style="display:flex;gap:5px;flex-wrap:wrap;">
                    <button type="button" class="btn btn-primary" style="padding:5px 10px;font-size:11.5px;font-weight:800;" onclick="openEntityDossier('${esc(it.entity_type)}', '${esc(it.entity_code)}')">📒 ${ar ? 'فتح الصفحة' : 'Open Page'}</button>
                    ${it.entity_type === 'CLIENT_AR' ? `<button type="button" class="btn btn-emerald" style="padding:5px 9px;font-size:11.5px;font-weight:800;" onclick="openB2bClientInvoiceModal('${esc(it.entity_code)}', 'ALL')">🧾 ${ar ? 'فاتورة تحصيل' : 'AR Invoice'}</button>` : ''}
                    ${it.entity_type === 'SUPPLIER' ? `<button type="button" class="btn btn-amber" style="padding:5px 9px;font-size:11.5px;" onclick="openSupplierInvoiceModal('${esc(it.entity_code)}', '2026-11')">🧾 ${ar ? 'فاتورة مورد' : 'AP Invoice'}</button>` : ''}
                    ${canRec && !(it.entity_type === 'PARTNER' && !hasPerm('bi.view_executive', 'gl.view_all_ledgers')) ? `<button type="button" class="btn btn-emerald" style="padding:5px 9px;font-size:11.5px;" onclick="openPartyTxModal('${encItem}')">➕ ${ar ? (it.entity_type === 'CLIENT_AR' ? 'تحصيل' : 'دفعة') : (it.entity_type === 'CLIENT_AR' ? 'Collect' : 'Pay')}</button>` : ''}
                  </td>
                </tr>
              `;
            }).join('')}
          </tbody>
        </table>
      </div>
    </div>
  `;
}

function renderEntityDossierTab(ar) {
  const wrap = STATE.activeDossier || {};
  const dos = wrap.dossier || {};
  const p = dos.profile || {};
  const s = dos.summary || {};
  const instList = dos.installments_ledger || [];
  const allLines = dos.statement_lines || [];
  const ctx = dos.context || {};
  const canRec = !!wrap.can_record_payment;
  const col = balanceStatusColor(s.status_code);
  const lf = STATE.dossierLineFilter || 'ALL';

  const filteredLines = allLines.filter((ln) => {
    if (lf === 'INSTALLMENT') return ln.line_group === 'INSTALLMENT' || Number(ln.minus_egp) > 0;
    if (lf === 'ACCRUAL') return ln.line_group === 'ACCRUAL' && Number(ln.plus_egp) > 0;
    return true;
  });

  const wd = waDigits(p.whatsapp || p.phone || '');
  const csvHref = `/handlers/erp_api.php?action=export_entity_statement_csv&entity_type=${encodeURIComponent(p.entity_type || '')}&entity_code=${encodeURIComponent(p.entity_code || '')}`;
  const backTab = STATE.prevTabBeforeDossier || (hasPerm('gl.view_all_ledgers', 'bi.view_executive', 'safe.view_balances') ? 'accounts_hub' : '');

  const encParty = encodeURIComponent(JSON.stringify({
    entity_type: p.entity_type,
    entity_code: p.entity_code,
    name_en: p.name_en,
    name_ar: p.name_ar,
    final_balance_egp: s.final_balance_egp,
    balance_label_en: s.balance_label_en,
    balance_label_ar: s.balance_label_ar,
    settlement_currency: p.settlement_currency || 'EGP'
  }));

  const isClientAr = p.entity_type === 'CLIENT_AR';
  const plusColLabel = isClientAr
    ? (ar ? 'مسحوبات وفواتير على العميل (+)' : 'Billed to Client (+)')
    : (ar ? 'مستحق له / فواتير وعمولات ومرتبات (+)' : 'Earned / Billed to Company (+)');
  const minusColLabel = isClientAr
    ? (ar ? 'عربون وأقساط وتحصيلات مستلمة (-)' : 'Deposits & Installments Collected (-)')
    : (ar ? 'عربون ودفعات وأقساط وسلف مستلمة (-)' : 'Deposits, Installments & Advances Paid (-)');

  // Contextual bottom section per entity type
  let contextHtml = '';
  if (p.entity_type === 'SUPPLIER') {
    const cItems = ctx.cost_items || [];
    const rVos = ctx.recent_vouchers || [];
    const canEditCost = hasPerm('gl.view_all_ledgers', 'bi.view_executive');
    contextHtml = `
      <div class="grid grid-2" style="margin-top:14px;">
        <div class="card">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
            <h3 style="font-size:14px;">🏷️ ${ar ? 'قائمة أسعار تكلفة الرحلات المعتمدة مع المورد' : 'Contracted Trip & Safari Unit Costs'} (${cItems.length})</h3>
            ${canEditCost ? `<button type="button" class="btn btn-amber" style="padding:4px 9px;font-size:11px;" onclick="STATE.activeTab='suppliers_costs_hub';STATE.suppliersSubTab='costs';setSuppliersFilter('ALL','${esc(p.entity_code)}');">✏️ ${ar ? 'تعديل التكاليف' : 'Manage Costs'}</button>` : ''}
          </div>
          <div class="table-wrap" style="max-height:280px;">
            <table>
              <thead><tr><th>${ar ? 'الرحلة / البند' : 'Item'}</th><th>Basis</th><th class="num">Adult / Unit</th><th class="num">Child</th><th class="num">Infant</th></tr></thead>
              <tbody>
                ${!cItems.length ? `<tr><td colspan="5" style="text-align:center;color:var(--muted);">${ar ? 'تسوية شهرية إجمالية' : 'Monthly statement settlement'}</td></tr>` : cItems.map((ci) => `
                  <tr>
                    <td><b>${esc(ar ? (ci.name_ar || ci.name_en) : ci.name_en)}</b><div style="font-size:10px;color:var(--muted);"><code>${esc(ci.item_code)}</code></div></td>
                    <td>${esc(ci.pricing_basis)}</td>
                    <td class="num"><b style="color:#fca5a5;">${fmt(ci.pricing_basis !== 'PER_PAX' && Number(ci.unit_cost_egp) > 0 ? ci.unit_cost_egp : ci.adult_cost_egp)} EGP</b></td>
                    <td class="num">${fmt(ci.child_cost_egp)} EGP</td>
                    <td class="num">${fmt(ci.infant_cost_egp)} EGP</td>
                  </tr>
                `).join('')}
              </tbody>
            </table>
          </div>
        </div>
        <div class="card">
          <h3 style="font-size:14px;margin-bottom:8px;">🎫 ${ar ? 'أحدث الفوتشرات والرحلات المنفذة مع المورد' : 'Recent Executed Vouchers with Supplier'} (${rVos.length})</h3>
          <div class="table-wrap" style="max-height:280px;">
            <table>
              <thead><tr><th>VO.NO</th><th>Date</th><th>Trip</th><th>PAX</th><th class="num">Supplier Cost</th></tr></thead>
              <tbody>
                ${!rVos.length ? `<tr><td colspan="5" style="text-align:center;color:var(--muted);">No individual trip vouchers linked</td></tr>` : rVos.map((v) => `
                  <tr>
                    <td><b>${esc(v.voucher_no)}</b></td>
                    <td>${esc(v.trip_date)}</td>
                    <td>${esc(v.trip_name)}</td>
                    <td>${v.adults}A+${v.children}C</td>
                    <td class="num"><b>${fmt(v.supplier_cost_egp)} EGP</b></td>
                  </tr>
                `).join('')}
              </tbody>
            </table>
          </div>
        </div>
      </div>
    `;
  } else if (p.entity_type === 'SALES_REP') {
    const rComms = ctx.recent_commissions || [];
    contextHtml = `
      <div class="card" style="margin-top:14px;">
        <h3 style="font-size:14px;margin-bottom:8px;">💼 ${ar ? 'تفاصيل عمولات الحجوزات المنفذة للمندوب' : 'Detailed Voucher Commissions Breakdown'} (${rComms.length})</h3>
        <div class="table-wrap" style="max-height:300px;">
          <table>
            <thead><tr><th>Date</th><th>VO.NO</th><th>Guest / Product</th><th>Mode</th><th class="num">Gross EGP</th><th class="num">Supplier Cost</th><th class="num">Commission EGP</th><th>Status</th></tr></thead>
            <tbody>
              ${!rComms.length ? `<tr><td colspan="8" style="text-align:center;color:var(--muted);">No commission vouchers recorded</td></tr>` : rComms.map((rc) => `
                <tr>
                  <td>${esc(rc.tx_date)}</td>
                  <td><b>${esc(rc.voucher_no)}</b></td>
                  <td>${esc(rc.product_name)} <span style="color:var(--muted);">(${esc(rc.guest_name)})</span></td>
                  <td><span class="pill">${esc(rc.commission_type)}</span></td>
                  <td class="num">${fmt(rc.gross_amount_egp)}</td>
                  <td class="num">${fmt(rc.supplier_cost_egp)}</td>
                  <td class="num pos"><b>${fmt(rc.commission_egp)} EGP</b></td>
                  <td><span class="pill">${esc(rc.status)}</span></td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
      </div>
    `;
  } else if (p.entity_type === 'STAFF') {
    const pHist = ctx.payroll_history || [];
    if (pHist.length) {
      contextHtml = `
        <div class="card" style="margin-top:14px;">
          <h3 style="font-size:14px;margin-bottom:8px;">📋 ${ar ? 'سجل المرتبات الشهري وأيام العمل والسلف المخصومة (SALERY)' : 'Monthly Payroll, Worked Days & Advances History (SALERY)'} (${pHist.length})</h3>
          <div class="table-wrap" style="max-height:280px;">
            <table>
              <thead><tr><th>Month</th><th>Days</th><th class="num">Base Salary</th><th class="num">Actual Wage</th><th class="num">Commission</th><th class="num">Bonuses/Allow.</th><th class="num">Advances Deducted</th><th class="num">Net Pay</th></tr></thead>
              <tbody>
                ${pHist.map((pr) => `
                  <tr>
                    <td><b>${esc(pr.period_month)}</b></td>
                    <td class="num">${fmt(pr.worked_days)}</td>
                    <td class="num">${fmt(pr.base_salary_egp)}</td>
                    <td class="num">${fmt(pr.actual_wage_egp)}</td>
                    <td class="num" style="color:var(--cyan);">${fmt(pr.commission_egp)}</td>
                    <td class="num" style="color:#fde68a;">${fmt(Number(pr.bonuses_egp || 0) + Number(pr.allowances_egp || 0))}</td>
                    <td class="num neg">${fmt(pr.advances_deductions_egp)}</td>
                    <td class="num pos"><b>${fmt(pr.net_pay_egp)} EGP</b></td>
                  </tr>
                `).join('')}
              </tbody>
            </table>
          </div>
        </div>
      `;
    }
  } else if (p.entity_type === 'PARTNER') {
    const vList = ctx.vessels_owned || [];
    if (vList.length) {
      contextHtml = `
        <div class="card" style="margin-top:14px;">
          <h3 style="font-size:14px;margin-bottom:8px;">🛥️ ${ar ? 'حصص الشريك بالمراكب وعمرة الازق (قيراط)' : 'Partner Yacht Qirat Ownership & Drydock CapEx Shares'}</h3>
          <div class="table-wrap">
            <table>
              <thead><tr><th>Vessel</th><th>Partner Qirat</th><th>Sea College Qirat</th><th class="num">Monthly Lease</th><th class="num">Drydock Partner Share</th></tr></thead>
              <tbody>
                ${vList.map((v) => `
                  <tr>
                    <td><b>${esc(ar ? v.name_ar : v.name_en)}</b></td>
                    <td class="num"><b>${v.partner_qirat} / 24 قيراط</b></td>
                    <td class="num">${v.sea_college_qirat} / 24 قيراط</td>
                    <td class="num">${fmt(v.monthly_fixed_rent_egp)} EGP</td>
                    <td class="num">${fmt(v.drydock_partner_share_egp)} EGP</td>
                  </tr>
                `).join('')}
              </tbody>
            </table>
          </div>
        </div>
      `;
    }
  }

  return `
    <!-- Top Action & Navigation Bar -->
    <div class="card" style="margin-bottom:12px;display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;background:linear-gradient(135deg,rgba(6,24,44,0.96),rgba(12,38,66,0.92));border-color:${col.bd};">
      <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
        ${backTab ? `<button type="button" class="btn" onclick="STATE.activeTab='${esc(backTab)}';renderApp();">← ${ar ? 'رجوع' : 'Back'}</button>` : ''}
        <div>
          <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
            ${entityTypeBadgeHtml(p.entity_type, ar)}
            <h2 style="font-size:18px;font-weight:900;margin:0;color:#f8fafc;">${esc(ar ? (p.name_ar || p.name_en) : p.name_en)}</h2>
            <code style="font-size:11.5px;color:var(--cyan);">${esc(p.entity_code)}</code>
          </div>
          <div style="font-size:12px;color:#cbd5e1;margin-top:4px;">${esc(ar ? (p.subtitle_ar || p.subtitle_en) : p.subtitle_en)}</div>
          ${p.notes ? `<div style="font-size:11px;color:var(--muted);margin-top:2px;">📌 ${esc(p.notes)}</div>` : ''}
        </div>
      </div>

      <div style="display:flex;gap:7px;flex-wrap:wrap;">
        ${p.entity_type === 'SUPPLIER' ? `<button type="button" class="btn btn-primary" style="font-weight:900;" onclick="openSupplierInvoiceModal('${esc(p.entity_code)}', '2026-11')">🧾 ${ar ? 'فاتورة المورد الشهرية (خصم الباقي المحصل)' : 'Monthly Supplier Invoice (Less Rest Cut)'}</button>` : ''}
        ${p.entity_type === 'CLIENT_AR' ? `<button type="button" class="btn btn-emerald" style="font-weight:900;" onclick="openB2bClientInvoiceModal('${esc(p.entity_code)}', 'ALL')">🧾 ${ar ? 'فاتورة المطالبة والتحصيل لصالح سي كولاج (B2B Invoice)' : 'B2B Receivable Period Invoice (Collect from Client)'}</button>` : ''}
        ${p.entity_type === 'CLIENT_AR' && String(p.entity_code || '').toUpperCase() === 'AR_DARWISH' && (hasPerm('bi.view_executive') || hasPerm('gl.view_all_ledgers')) ? `<button type="button" class="btn" style="font-weight:800;border-color:rgba(56,189,248,0.45);color:#7dd3fc;" onclick="openEntityDossier('PARTNER', 'PA_م_درويش')">⚓ ${ar ? 'كشف شراكة المراكب (م درويش)' : 'Darwish Yacht Partner Account'}</button>` : ''}
        ${p.entity_type === 'PARTNER' && (String(p.entity_code || '').includes('درويش') || String(p.entity_code || '').toUpperCase().includes('DARW')) && (hasPerm('bi.view_executive') || hasPerm('gl.view_all_ledgers') || hasPerm('safe.record_tx') || hasPerm('res.view_all_branches')) ? `<button type="button" class="btn btn-emerald" style="font-weight:900;" onclick="openB2bClientInvoiceModal('AR_DARWISH', 'ALL')">🏢 ${ar ? 'فاتورة رحلات عملاء درويش B2B (نحصل منه)' : 'Darwish B2B Receivable Trips Invoice'}</button><button type="button" class="btn btn-primary" style="font-weight:800;" onclick="openEntityDossier('CLIENT_AR', 'AR_DARWISH')">📒 ${ar ? 'كشف حساب عملاء درويش (AR)' : 'Darwish B2B Client Ledger'}</button>` : ''}
        ${p.phone ? `<a class="btn" href="tel:${esc(p.phone)}">📞 ${esc(p.phone)}</a>` : ''}
        ${wd.length >= 8 ? `<a class="btn btn-emerald" href="https://wa.me/${esc(wd)}" target="_blank" rel="noopener">💬 WhatsApp</a>` : ''}
        ${canRec ? `<button type="button" class="btn btn-amber" style="font-weight:900;padding:8px 14px;" onclick="openPartyTxModal('${encParty}')">➕ ${ar ? (p.entity_type === 'CLIENT_AR' ? 'تسجيل تحصيل مبلغ مستلم من العميل التجاري' : 'تسجيل عربون / قسط / دفعة / تسوية') : (p.entity_type === 'CLIENT_AR' ? 'Record Collection Received from B2B Client' : 'Record Deposit / Installment / Payout')}</button>` : ''}
        <a class="btn" href="${esc(csvHref)}">📥 ${ar ? 'تصدير CSV' : 'Export CSV'}</a>
      </div>
    </div>

    <!-- 4 Big Financial Situation KPI Cards -->
    <div class="grid grid-kpi" style="margin-bottom:14px;">
      <div class="card">
        <div class="kpi-label">🧾 ${plusColLabel}</div>
        <div class="kpi-val" style="color:#fde68a;">${fmt(s.total_accrued_egp || 0)} EGP</div>
        <div class="kpi-sub">${ar ? 'إجمالي الفواتير أو العمولات والمرتبات المستحقة' : 'Cumulative Invoices, Wages & Commissions'}</div>
      </div>

      <div class="card" style="border-color:rgba(16,185,129,0.45);">
        <div class="kpi-label">💵 ${minusColLabel}</div>
        <div class="kpi-val pos">${fmt(s.total_installments_egp || 0)} EGP</div>
        <div class="kpi-sub">${fmt(s.installments_count || 0)} ${ar ? 'دفعة / عربون / قسط / سلفة مسجلة' : 'recorded deposits, installments & advances'}</div>
      </div>

      <div class="card">
        <div class="kpi-label">${p.entity_type === 'SALES_REP' ? (ar ? '⏳ عمولات رحلات لم تنفذ بعد' : '⏳ Pending Unboarded Comm.') : (ar ? '📑 إجمالي حركات الكشف' : '📑 Total Ledger Entries')}</div>
        <div class="kpi-val" style="color:var(--cyan);">${p.entity_type === 'SALES_REP' ? fmt(s.pending_unboarded_egp || 0) + ' EGP' : fmt(allLines.length)}</div>
        <div class="kpi-sub">${ar ? `عملة التسوية: ${p.settlement_currency || 'EGP'} • ${p.payment_terms || ''}` : `Currency: ${p.settlement_currency || 'EGP'} • ${p.payment_terms || ''}`}</div>
      </div>

      <div class="card" style="background:${col.bg};border:2px solid ${col.bd};">
        <div class="kpi-label" style="color:${col.fg};font-weight:900;">⚖️ ${ar ? 'الرصيد النهائي الصافي (Final Balance)' : 'FINAL NET BALANCE'}</div>
        <div class="kpi-val" style="font-size:25px;color:${col.fg};">${fmt(s.final_balance_egp || 0)} EGP</div>
        <div class="kpi-sub" style="color:#f8fafc;font-weight:800;">${esc(ar ? s.balance_label_ar : s.balance_label_en)}</div>
      </div>
    </div>

    <!-- Dedicated Deposits, Installments & Advances Quick Box -->
    <div class="card" style="margin-bottom:14px;border-color:rgba(16,185,129,0.38);">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:8px;">
        <h3 style="font-size:14.5px;color:#34d399;">💵 ${ar ? 'سجل العربون والأقساط والدفعات والسلف المستلمة / المسددة' : 'Deposits, Installments, Advances & Payouts Received / Paid'} (${instList.length})</h3>
        ${canRec ? `<button type="button" class="btn btn-emerald" style="padding:5px 11px;font-size:11.5px;" onclick="openPartyTxModal('${encParty}')">➕ ${ar ? 'إضافة دفعة / قسط جديد' : 'Add Installment / Deposit'}</button>` : ''}
      </div>
      ${!instList.length ? `<div style="font-size:12.5px;color:var(--muted);padding:8px 0;">${ar ? 'لم يتم تسجيل دفعات أو أقساط بعد لهذا الحساب.' : 'No deposits or installments recorded yet on this account.'}</div>` : `
        <div class="table-wrap" style="max-height:230px;">
          <table>
            <thead>
              <tr>
                <th>${ar ? 'التاريخ' : 'Date'}</th>
                <th>${ar ? 'رقم الإيصال / المرجع' : 'Ref #'}</th>
                <th>${ar ? 'نوع الدفعة' : 'Installment Type'}</th>
                <th>${ar ? 'البيان والتفاصيل' : 'Description'}</th>
                <th>${ar ? 'طريقة الدفع / الخزينة' : 'Channel / Safe'}</th>
                <th class="num">${ar ? 'المبلغ المسدد / المستلم' : 'Installment Amount'}</th>
                <th class="num">${ar ? 'الرصيد بعد الدفعة' : 'Balance After'}</th>
              </tr>
            </thead>
            <tbody>
              ${instList.map((il) => `
                <tr>
                  <td><b>${esc(il.tx_date)}</b></td>
                  <td><code>${esc(il.ref_no)}</code></td>
                  <td><span class="pill" style="border-color:#10b981;color:#34d399;">${esc(ar ? il.badge_ar : il.badge_en)}</span></td>
                  <td>${esc(ar ? il.description_ar : il.description_en)}</td>
                  <td><span class="pill">${esc(il.payment_method || 'SAFE')}</span></td>
                  <td class="num"><b class="pos">${fmt(il.minus_egp > 0 ? il.minus_egp : il.plus_egp)} EGP</b>${il.orig_currency && il.orig_currency !== 'EGP' ? `<div style="font-size:10px;color:#7dd3fc;">(${fmt(il.orig_amount, 2)} ${esc(il.orig_currency)})</div>` : ''}</td>
                  <td class="num"><b>${fmt(il.running_balance_egp)} EGP</b></td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
      `}
    </div>

    <!-- Complete Chronological Running-Balance Statement -->
    <div class="card">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:10px;">
        <h3 style="font-size:15px;">📊 ${ar ? 'كشف الحساب التفصيلي الكامل بالرصيد التراكمي' : 'Complete Chronological Account Statement & Running Balance'} (${filteredLines.length})</h3>
        <div style="display:flex;gap:6px;flex-wrap:wrap;">
          <button type="button" class="btn ${lf === 'ALL' ? 'btn-primary' : ''}" style="padding:5px 10px;font-size:11.5px;" onclick="STATE.dossierLineFilter='ALL';renderApp();">${ar ? 'كل الحركات' : 'All Entries'} (${allLines.length})</button>
          <button type="button" class="btn ${lf === 'INSTALLMENT' ? 'btn-primary' : ''}" style="padding:5px 10px;font-size:11.5px;" onclick="STATE.dossierLineFilter='INSTALLMENT';renderApp();">💵 ${ar ? 'الدفعات والأقساط فقط' : 'Deposits & Installments'} (${instList.length})</button>
          <button type="button" class="btn ${lf === 'ACCRUAL' ? 'btn-primary' : ''}" style="padding:5px 10px;font-size:11.5px;" onclick="STATE.dossierLineFilter='ACCRUAL';renderApp();">🧾 ${ar ? 'الفواتير والمستحقات فقط' : 'Invoices / Accruals'}</button>
        </div>
      </div>

      <div class="table-wrap" style="max-height:480px;">
        <table>
          <thead>
            <tr>
              <th>#</th>
              <th>${ar ? 'التاريخ' : 'Date'}</th>
              <th>${ar ? 'المرجع' : 'Ref'}</th>
              <th>${ar ? 'النوع' : 'Type'}</th>
              <th>${ar ? 'البيان' : 'Description'}</th>
              <th class="num">${plusColLabel}</th>
              <th class="num">${minusColLabel}</th>
              <th class="num">${ar ? 'الرصيد التراكمي (EGP)' : 'Running Balance (EGP)'}</th>
            </tr>
          </thead>
          <tbody>
            ${!filteredLines.length ? `<tr><td colspan="8" style="text-align:center;color:var(--muted);padding:18px;">${ar ? 'لا توجد حركات مسجلة.' : 'No statement entries found.'}</td></tr>` : filteredLines.map((ln) => `
              <tr>
                <td class="num" style="color:var(--muted);">${ln.line_no}</td>
                <td><b>${esc(ln.tx_date)}</b></td>
                <td><code>${esc(ln.ref_no)}</code></td>
                <td><span class="pill" style="${ln.minus_egp > 0 ? 'border-color:#10b981;color:#34d399;' : 'border-color:#f59e0b;color:#fde68a;'}">${esc(ar ? ln.badge_ar : ln.badge_en)}</span></td>
                <td>
                  <div>${esc(ar ? ln.description_ar : ln.description_en)}</div>
                  <div style="font-size:10px;color:var(--muted);">${esc(ln.payment_method || '')}${ln.recorded_by ? ' • by ' + esc(ln.recorded_by) : ''}</div>
                </td>
                <td class="num">${ln.plus_egp > 0 ? `<b style="color:#fde68a;">+${fmt(ln.plus_egp)}</b>` : '—'}</td>
                <td class="num">${ln.minus_egp > 0 ? `<b class="pos">-${fmt(ln.minus_egp)}</b>` : '—'}</td>
                <td class="num"><b style="font-size:13.5px;color:${ln.running_balance_egp > 0 ? '#fde68a' : (ln.running_balance_egp < 0 ? '#7dd3fc' : '#94a3b8')};">${fmt(ln.running_balance_egp)} EGP</b></td>
              </tr>
            `).join('')}
          </tbody>
          <tfoot>
            <tr style="background:rgba(0,210,255,0.09);font-weight:900;">
              <td colspan="5" style="text-align:end;">${ar ? 'الإجمالي والرصيد النهائي الصافي:' : 'Totals & Final Net Balance:'}</td>
              <td class="num" style="color:#fde68a;">+${fmt(s.total_accrued_egp || 0)} EGP</td>
              <td class="num pos">-${fmt(s.total_installments_egp || 0)} EGP</td>
              <td class="num" style="font-size:14.5px;color:${col.fg};">${fmt(s.final_balance_egp || 0)} EGP</td>
            </tr>
          </tfoot>
        </table>
      </div>
    </div>

    ${contextHtml}
  `;
}

function openPartyTxModal(encodedParty) {
  const p = encodedParty ? JSON.parse(decodeURIComponent(encodedParty)) : null;
  if (!p) return;
  const ar = STATE.lang === 'ar';
  const curBal = Number(p.final_balance_egp || 0);
  document.getElementById('ptmEntityType').value = p.entity_type || 'SUPPLIER';
  document.getElementById('ptmEntityCode').value = p.entity_code || '';
  document.getElementById('ptmCurrentBalEgp').value = String(curBal);

  document.getElementById('ptmTitle').textContent = ar
    ? `💵 تسجيل دفعة / عربون / قسط: ${p.name_ar || p.name_en}`
    : `💵 Record Deposit / Installment: ${p.name_en}`;

  document.getElementById('ptmAccountSummaryBanner').innerHTML = `
    <div>
      <div style="font-size:13.5px;font-weight:900;color:#f8fafc;">${esc(ar ? (p.name_ar || p.name_en) : p.name_en)} <code style="color:var(--cyan);">${esc(p.entity_code)}</code></div>
      <div style="font-size:11.5px;color:#fde68a;margin-top:2px;">${ar ? 'الرصيد الحالي:' : 'Current Balance:'} <b>${fmt(curBal)} EGP</b> (${esc(ar ? p.balance_label_ar : p.balance_label_en)})</div>
    </div>
    ${Math.abs(curBal) > 0.5 ? `<button type="button" class="btn btn-amber" style="padding:5px 10px;font-size:11.5px;" onclick="document.getElementById('ptmTxKind').value='FULL_SETTLEMENT';document.getElementById('ptmCurrency').value='EGP';document.getElementById('ptmAmount').value='${Math.abs(curBal).toFixed(2)}';syncPartyTxKindUI();">✅ ${ar ? 'تقفيل كامل الرصيد' : 'Settle Exact Balance'} (${fmt(Math.abs(curBal))} EGP)</button>` : ''}
  `;

  document.getElementById('ptmTxKind').value = 'INSTALLMENT';
  document.getElementById('ptmCurrency').value = 'EGP';
  document.getElementById('ptmAmount').value = Math.abs(curBal) > 0 ? String(Math.min(Math.abs(curBal), 10000)) : '5000';
  document.getElementById('ptmReceiptNo').value = '';
  syncPartyTxKindUI();
  document.getElementById('partyTransactionModal').style.display = 'flex';
}

function syncPartyTxKindUI() {
  const kind = document.getElementById('ptmTxKind').value;
  const eType = document.getElementById('ptmEntityType').value;
  const dEn = document.getElementById('ptmDescEn');
  const dAr = document.getElementById('ptmDescAr');
  if (kind === 'DEPOSIT') {
    dEn.value = eType === 'CLIENT_AR' ? 'Advance deposit received from client' : 'On-account deposit paid to counterparty';
    dAr.value = eType === 'CLIENT_AR' ? 'عربون / دفعة مقدمة مستلمة من العميل' : 'دفعة مقدمة (عربون من تحت الحساب)';
  } else if (kind === 'FULL_SETTLEMENT') {
    const curBal = Math.abs(Number(document.getElementById('ptmCurrentBalEgp').value || 0));
    if (curBal > 0 && document.getElementById('ptmCurrency').value === 'EGP') {
      document.getElementById('ptmAmount').value = curBal.toFixed(2);
    }
    dEn.value = 'Full account balance settlement';
    dAr.value = 'تقفيل وسداد كامل الرصيد المتبقي بالحساب';
  } else if (kind === 'ADVANCE_GIVEN') {
    dEn.value = 'Cash advance disbursed';
    dAr.value = 'صرف سلفة نقدية على الحساب';
  } else if (kind === 'ADVANCE_REPAID') {
    dEn.value = 'Cash advance repayment received';
    dAr.value = 'توريد وسداد من رصيد السلفة';
  } else if (kind === 'INVOICE_CHARGE') {
    dEn.value = 'New statement invoice / entitlement';
    dAr.value = 'إضافة فاتورة / استحقاق جديد بكشف الحساب';
  } else {
    dEn.value = eType === 'CLIENT_AR' ? 'Installment collected on account' : 'Installment payment disbursed on account';
    dAr.value = eType === 'CLIENT_AR' ? 'تحصيل دفعة قسط من حساب العميل' : 'سداد دفعة / قسط من الحساب';
  }
}

async function submitPartyTxForm(e) {
  e.preventDefault();
  const payload = {
    action: 'record_party_transaction',
    entity_type: document.getElementById('ptmEntityType').value,
    entity_code: document.getElementById('ptmEntityCode').value,
    tx_kind: document.getElementById('ptmTxKind').value,
    payment_method: document.getElementById('ptmMethod').value,
    orig_amount: Number(document.getElementById('ptmAmount').value || 0),
    orig_currency: document.getElementById('ptmCurrency').value,
    tx_date: document.getElementById('ptmDate').value,
    voucher_or_receipt_no: document.getElementById('ptmReceiptNo').value.trim(),
    sync_cashbox: document.getElementById('ptmSyncCashbox').checked ? 1 : 0,
    description_en: document.getElementById('ptmDescEn').value.trim(),
    description_ar: document.getElementById('ptmDescAr').value.trim()
  };
  const res = await apiPost(payload);
  if (!res || !res.ok) {
    alert((res && res.error) || 'Failed to record financial transaction');
    return;
  }
  document.getElementById('partyTransactionModal').style.display = 'none';
  STATE.accountsDir = null;
  STATE.suppliersHub = null;
  showToast(`✅ Recorded ${fmt(res.amount_egp)} EGP • New Final Balance: ${fmt(res.final_balance_egp)} EGP`);

  if (STATE.activeTab === 'entity_dossier' && res.dossier) {
    STATE.activeDossier = {
      ok: true,
      can_record_payment: true,
      dossier: res.dossier
    };
    renderApp();
  } else if (STATE.activeTab === 'accounts_hub') {
    await reloadAccountsHub();
  } else {
    renderApp();
  }
}

// =========================================================================
// ERP v3.14 — Connected Nationality Reports, Executor Ledgers, Supplier Rest-Cut Invoices & Salaries/Commissions
// =========================================================================
function v314MonthsOptionsHtml(selectedMonth, ar) {
  const months = [
    ['ALL', ar ? '🌐 كل الشهور (All Months)' : '🌐 All Months'],
    ['2026-12', '2026-12 (December)'],
    ['2026-11', '2026-11 (November)'],
    ['2026-10', '2026-10 (October)'],
    ['2026-09', '2026-09 (September)'],
    ['2026-08', '2026-08 (August)'],
    ['2026-07', '2026-07 (July)'],
    ['2026-06', '2026-06 (June)'],
    ['2026-05', '2026-05 (May)']
  ];
  return months.map(([m, lbl]) => `<option value="${esc(m)}" ${String(selectedMonth || '2026-11') === m ? 'selected' : ''}>${esc(lbl)}</option>`).join('');
}

async function openNationalityReportModal(month = '2026-11', dateFrom = '', dateTo = '') {
  const ar = STATE.lang === 'ar';
  const modal = document.getElementById('v314ReportModal');
  const title = document.getElementById('v314ReportTitle');
  const body = document.getElementById('v314ReportBody');
  if (!modal || !body) return;
  title.textContent = ar ? '🌍 تقرير الجنسيات المرتب (من الأعلى للأقل) خلال الفترة' : '🌍 Ranked Nationality Analytics Report (Highest → Lowest PAX)';
  body.innerHTML = `<div style="padding:20px;text-align:center;color:var(--muted);">⏳ Loading Nationality Report...</div>`;
  modal.style.display = 'flex';

  const res = await apiGet({ action: 'nationality_period_report', month: month || 'ALL', date_from: dateFrom || '', date_to: dateTo || '' });
  if (!res || !res.ok) {
    body.innerHTML = `<div style="padding:18px;color:#fca5a5;">${esc((res && res.error) || 'Failed to load nationality report')}</div>`;
    return;
  }
  const nats = res.nationalities || [];
  const csvUrl = `/handlers/erp_api.php?action=export_nationality_report_csv&month=${encodeURIComponent(res.month || 'ALL')}&date_from=${encodeURIComponent(res.date_from || '')}&date_to=${encodeURIComponent(res.date_to || '')}`;

  body.innerHTML = `
    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:flex-end;margin-bottom:12px;padding:10px;border-radius:10px;background:rgba(4,16,30,0.65);border:1px solid var(--border);">
      <div>
        <label>${ar ? 'الشهر' : 'Month'}</label>
        <select id="v314NatMo" onchange="openNationalityReportModal(this.value, '', '')">${v314MonthsOptionsHtml(res.month, ar)}</select>
      </div>
      <div>
        <label>${ar ? 'من تاريخ' : 'From Date'}</label>
        <input type="date" id="v314NatFrom" value="${esc(res.date_from || '')}">
      </div>
      <div>
        <label>${ar ? 'إلى تاريخ' : 'To Date'}</label>
        <input type="date" id="v314NatTo" value="${esc(res.date_to || '')}">
      </div>
      <button type="button" class="btn btn-primary" onclick="openNationalityReportModal(document.getElementById('v314NatMo').value, document.getElementById('v314NatFrom').value, document.getElementById('v314NatTo').value)">🔍 ${ar ? 'عرض الفترة' : 'Apply Filter'}</button>
      <a class="btn btn-emerald" style="margin-inline-start:auto;" href="${esc(csvUrl)}">📥 ${ar ? 'تصدير شيت CSV' : 'Export CSV'}</a>
    </div>

    <div class="grid grid-kpi" style="margin-bottom:12px;">
      <div class="card"><div class="kpi-label">${ar ? 'عدد الجنسيات' : 'Active Nationalities'}</div><div class="kpi-val" style="color:var(--cyan);">${fmt(nats.length)}</div></div>
      <div class="card"><div class="kpi-label">${ar ? 'إجمالي الفوتشرات' : 'Total Vouchers'}</div><div class="kpi-val">${fmt(res.total_vouchers || 0)}</div></div>
      <div class="card"><div class="kpi-label">${ar ? 'إجمالي الأفراد (PAX)' : 'Total Guests (PAX)'}</div><div class="kpi-val" style="color:#fde68a;">${fmt(res.total_pax || 0)} PAX</div></div>
      <div class="card"><div class="kpi-label">${ar ? 'إجمالي الإيراد' : 'Gross Revenue'}</div><div class="kpi-val pos">${fmt(res.total_revenue_egp || 0)} EGP</div></div>
    </div>

    <div class="res-sheet-wrap" style="max-height:520px;">
      <table class="res-sheet-table" style="min-width:860px;">
        <thead>
          <tr>
            <th>#</th>
            <th>${ar ? 'الجنسية (Nat)' : 'Nationality'}</th>
            <th>Code</th>
            <th>${ar ? 'الفوتشرات' : 'Vouchers'}</th>
            <th class="grp-pax">Adl</th>
            <th class="grp-pax">CH</th>
            <th class="grp-pax">Inf</th>
            <th class="grp-pax">Total PAX</th>
            <th>${ar ? 'النسبة %' : 'PAX Share %'}</th>
            <th>${ar ? 'الإيراد (EGP)' : 'Revenue (EGP)'}</th>
            <th>${ar ? 'الرحلة الأكثر طلباً' : 'Top Booked Trip'}</th>
          </tr>
        </thead>
        <tbody>
          ${!nats.length ? `<tr><td colspan="11" class="c-center" style="padding:18px;color:var(--muted);">No reservations in selected period.</td></tr>` : nats.map((n) => `
            <tr>
              <td class="c-center"><b>#${Number(n.rank)}</b></td>
              <td><b>${esc(ar ? (n.label_ar || n.label_en) : n.label_en)}</b></td>
              <td class="c-center"><span class="pill">${esc(n.short || n.code)}</span></td>
              <td class="c-center">${fmt(n.vouchers_count)}</td>
              <td class="c-center">${fmt(n.adults)}</td>
              <td class="c-center">${fmt(n.children)}</td>
              <td class="c-center">${fmt(n.infants)}</td>
              <td class="c-center" style="font-weight:900;color:#fde68a;">${fmt(n.total_pax)}</td>
              <td class="c-center" style="color:#34d399;font-weight:800;">${fmt(n.pax_share_pct, 1)}%</td>
              <td class="c-num pos">${fmt(n.revenue_egp)}</td>
              <td>${esc(n.top_trip || '—')}</td>
            </tr>
          `).join('')}
        </tbody>
      </table>
    </div>
  `;
}

async function openExecutorLedgerModal(executorCode = 'OCEANO', month = '2026-11', dateFrom = '', dateTo = '') {
  const ar = STATE.lang === 'ar';
  const modal = document.getElementById('v314ReportModal');
  const title = document.getElementById('v314ReportTitle');
  const body = document.getElementById('v314ReportBody');
  if (!modal || !body) return;
  const exClean = String(executorCode || 'OCEANO').trim() || 'OCEANO';
  title.textContent = ar ? `🛥️ شيت وكشف حساب المركب / المنفذ: ${exClean}` : `🛥️ Dedicated Boat / Executor Sheet & Financial Ledger: ${exClean}`;
  body.innerHTML = `<div style="padding:20px;text-align:center;color:var(--muted);">⏳ Loading Executor Sheet & Ledger...</div>`;
  modal.style.display = 'flex';

  const res = await apiGet({ action: 'executor_ledger_report', executor: exClean, month: month || 'ALL', date_from: dateFrom || '', date_to: dateTo || '' });
  if (!res || !res.ok) {
    body.innerHTML = `<div style="padding:18px;color:#fca5a5;">${esc((res && res.error) || 'Failed to load executor ledger')}</div>`;
    return;
  }
  const ex = res.executor || {};
  const tot = res.totals || {};
  const trips = res.trips || [];
  const dailyBoard = Array.isArray(res.daily_boat_ledger) ? res.daily_boat_ledger : [];
  const flt = res.filters || {};
  const canSeeCost = Boolean(res.can_view_trip_costs) && canViewTripCosts();
  const canOpsAlloc = hasOperationDeskPerm() || canSeeCost;
  const allExecs = (STATE.ws && STATE.ws.executors_directory) || [];
  const csvUrl = `/handlers/erp_api.php?action=export_executor_ledger_csv&executor=${encodeURIComponent(ex.display_name || exClean)}&month=${encodeURIComponent(flt.month || 'ALL')}&date_from=${encodeURIComponent(flt.date_from || '')}&date_to=${encodeURIComponent(flt.date_to || '')}`;
  const colSpanCount = canSeeCost ? 13 : 10;

  body.innerHTML = `
    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:flex-end;margin-bottom:12px;padding:10px;border-radius:10px;background:rgba(4,16,30,0.65);border:1px solid var(--border);">
      <div>
        <label>${ar ? 'المركب / المنفذ (EXCUTER)' : 'Boat / Executor'}</label>
        <select id="v314ExecSel" onchange="openExecutorLedgerModal(this.value, document.getElementById('v314ExecMo').value, '', '')">
          ${allExecs.map((e) => `<option value="${esc(e.display_name)}" ${String(e.display_name).toUpperCase() === String(ex.display_name || exClean).toUpperCase() ? 'selected' : ''}>${esc(e.display_name)} (${esc(e.executor_type)})</option>`).join('')}
          ${!allExecs.some((e) => String(e.display_name).toUpperCase() === String(ex.display_name || exClean).toUpperCase()) ? `<option value="${esc(ex.display_name || exClean)}" selected>${esc(ex.display_name || exClean)}</option>` : ''}
        </select>
      </div>
      <div>
        <label>${ar ? 'الشهر' : 'Month'}</label>
        <select id="v314ExecMo" onchange="openExecutorLedgerModal(document.getElementById('v314ExecSel').value, this.value, '', '')">${v314MonthsOptionsHtml(flt.month, ar)}</select>
      </div>
      <div>
        <label>${ar ? 'من تاريخ' : 'From Date'}</label>
        <input type="date" id="v314ExecFrom" value="${esc(flt.date_from || '')}">
      </div>
      <div>
        <label>${ar ? 'إلى تاريخ' : 'To Date'}</label>
        <input type="date" id="v314ExecTo" value="${esc(flt.date_to || '')}">
      </div>
      <button type="button" class="btn btn-primary" onclick="openExecutorLedgerModal(document.getElementById('v314ExecSel').value, document.getElementById('v314ExecMo').value, document.getElementById('v314ExecFrom').value, document.getElementById('v314ExecTo').value)">🔍 ${ar ? 'تحديث' : 'Filter'}</button>
      ${canSeeCost && ex.linked_supplier_code && ex.linked_supplier_code !== 'SEA_COLLEGE' ? `<button type="button" class="btn btn-amber" onclick="openSupplierInvoiceModal('${esc(ex.linked_supplier_code)}', '${esc(flt.month || '2026-11')}')">🧾 ${ar ? 'فاتورة المورد المرتبط' : 'Supplier Invoice'}</button>` : ''}
      <a class="btn btn-emerald" style="margin-inline-start:auto;" href="${esc(csvUrl)}">📥 ${ar ? 'تصدير شيت CSV' : 'Export Sheet CSV'}</a>
    </div>

    <div class="grid grid-kpi" style="margin-bottom:12px;">
      <div class="card">
        <div class="kpi-label">${ar ? 'الفوتشرات وأيام التشغيل' : 'Active Trips & Operating Days'}</div>
        <div class="kpi-val" style="color:var(--cyan);">${fmt(tot.active_vouchers || 0)}</div>
        <div class="kpi-sub">📅 ${fmt(tot.operating_days || 0)} ${ar ? 'يوم عمل' : 'Operating Days'} • 👨‍👩‍👧 ${fmt(tot.total_pax || 0)} PAX</div>
      </div>
      <div class="card">
        <div class="kpi-label">${ar ? 'الأنشطة البحرية' : 'Water Activities'}</div>
        <div class="kpi-val" style="color:#6ee7b7;font-size:16px;">Snk ${fmt(tot.snk)} • 1-Int ${fmt(tot.intro1)} • 2-Int ${fmt(tot.intro2)} • Div ${fmt(tot.diver)}</div>
        ${canSeeCost
          ? `<div class="kpi-sub">${ar ? 'إجمالي الإيراد المحقق:' : 'Gross Guest Sales:'} ${fmt(tot.gross_revenue_egp || 0)} EGP</div>`
          : `<div class="kpi-sub">🤿 ${ar ? 'وحدات الإنترو المحجوزة:' : 'Booked Intro Units:'} <b>${fmt(tot.booked_intro_units || (Number(tot.intro1 || 0) + 2 * Number(tot.intro2 || 0)))}</b> • ⚡ ${ar ? 'إكسترا:' : 'Extras:'} <b>${fmt(tot.extra_dives_count || 0)}</b></div>`}
      </div>
      ${canSeeCost ? `
        <div class="card">
          <div class="kpi-label">${ar ? 'تكلفة التنفيذ المستحقة' : 'Gross Executor Cost'}</div>
          <div class="kpi-val" style="color:#fde68a;">${fmt(tot.executor_cost_egp || 0)} EGP</div>
          <div class="kpi-sub">✂️ ${ar ? 'باقي محصل بالمنفذ:' : 'Rest Cut Collected:'} <b>-${fmt(tot.rest_collected_cut_egp || 0)} EGP</b></div>
        </div>
        <div class="card">
          <div class="kpi-label">${ar ? 'الصافي بعد خصم الباقي المحصل' : 'Net Payable After Rest Cut'}</div>
          <div class="kpi-val ${Number(tot.net_payable_egp || 0) >= 0 ? 'pos' : 'neg'}">${fmt(tot.net_payable_egp || 0)} EGP</div>
          <div class="kpi-sub">${ar ? 'شامل كل رحلات الفترة المختارة' : 'Period Net Settlement'}</div>
        </div>
      ` : `
        <div class="card">
          <div class="kpi-label">⚡ ${ar ? 'غطسات الإكسترا على المركب' : 'Onboard Extra Dives'}</div>
          <div class="kpi-val" style="color:#fde68a;">${fmt(tot.extra_dives_count || 0)}</div>
          <div class="kpi-sub">${ar ? 'بيانات تشغيل بدون أسعار/تكاليف' : 'Operations count & diver view (Costs hidden)'}</div>
        </div>
      `}
    </div>

    ${dailyBoard.length ? `
      <div style="margin-bottom:12px;padding:10px;border-radius:10px;background:rgba(15,23,42,0.75);border:1px solid rgba(56,189,248,0.3);">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:8px;">
          <span style="font-size:12.5px;font-weight:900;color:#7dd3fc;">🤿 ${ar ? 'توزيع الغواصين اليومي والإكسترا على المركب حسب التاريخ' : 'Daily Boat Diver Allocations & Onboard Extra Dives by Date'} (${dailyBoard.length})</span>
        </div>
        <div style="display:flex;flex-direction:column;gap:8px;max-height:260px;overflow-y:auto;">
          ${dailyBoard.map((d) => {
            const allocs = Array.isArray(d.allocated_divers) ? d.allocated_divers : [];
            const extras = Array.isArray(d.extra_dives) ? d.extra_dives : [];
            const boatDisp = ex.display_name || exClean;
            return `
              <div style="padding:8px 10px;border-radius:8px;background:rgba(2,6,23,0.7);border:1px solid var(--border);">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:5px;">
                  <div style="font-size:12px;">
                    <b>📅 ${esc(d.trip_date)}</b> •
                    👨‍👩‍👧 <b>${fmt(d.total_pax || 0)}</b> PAX (${d.adl || 0}+${d.ch || 0}+${d.inf || 0}) •
                    Snk <b>${fmt(d.snk || 0)}</b> · 1-Int <b>${fmt(d.intro1 || 0)}</b> · 2-Int <b>${fmt(d.intro2 || 0)}</b>
                    (<b>${fmt(d.booked_intro_units || 0)}</b> ${ar ? 'إجمالي إنترو' : 'Intro Units'}) ·
                    Div <b>${fmt(d.diver || 0)}</b> · ⚡ Extra <b>${fmt(d.extra_dives_count || 0)}</b>
                  </div>
                  ${canOpsAlloc ? `
                    <div style="display:flex;gap:6px;flex-wrap:wrap;">
                      <button type="button" class="btn btn-emerald" style="padding:3px 9px;font-size:11px;" onclick="openAllocateDiverModal('${esc(d.trip_date)}', '${esc(boatDisp)}')">➕ ${ar ? 'غواص' : 'Diver'}</button>
                      <button type="button" class="btn btn-amber" style="padding:3px 9px;font-size:11px;" onclick="openExtraDiveModal('${esc(d.trip_date)}', '${esc(boatDisp)}')">⚡ ${ar ? 'إكسترا دايف' : 'Extra Dive'}</button>
                    </div>
                  ` : ''}
                </div>
                ${allocs.length ? `
                  <div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:4px;">
                    ${allocs.map((al) => `<span style="font-size:11px;padding:2px 8px;border-radius:999px;background:rgba(16,185,129,0.14);border:1px solid rgba(16,185,129,0.35);">${al.employment_type === 'FREELANCE' ? '🟠 Freelance' : '🟢 Perm'}: <b>${esc(ar ? al.diver_name_ar : (al.diver_name_en || al.diver_name_ar))}</b> (${fmt(al.total_intro_units || 0)}u · ${fmt(al.snk_guided_pax || 0)}s)</span>`).join('')}
                  </div>
                ` : ''}
                ${extras.length ? `
                  <div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:4px;">
                    ${extras.map((ed) => `<span style="font-size:11px;padding:2px 8px;border-radius:999px;background:rgba(245,158,11,0.14);border:1px solid rgba(245,158,11,0.35);">⚡ ${fmt(ed.extra_dives_count || 1)}× ${esc(ed.extra_activity_type || 'EXTRA')} · <b>${esc(ar ? ed.diver_name_ar : (ed.diver_name_en || ed.diver_name_ar))}</b>${canSeeCost && Number(ed.collected_egp_equiv || 0) > 0 ? ` · ${fmt(ed.collected_egp_equiv)} EGP` : ''}</span>`).join('')}
                  </div>
                ` : ''}
              </div>
            `;
          }).join('')}
        </div>
      </div>
    ` : ''}

    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:6px;">
      <span style="font-size:12.5px;font-weight:900;color:#7dd3fc;">📋 ${ar ? 'تفاصيل رحلات المركب / المنفذ مجمعة بالتاريخ' : 'Itemized Executor Trips Grouped by Date'} (${trips.length})</span>
      ${renderUniversalDateControlsHtml('exec_mod_' + (ex.executor_code || exClean), groupRowsByDate(trips, 'trip_date'), ar)}
    </div>
    <div class="res-sheet-wrap" style="max-height:500px;">
      <table class="res-sheet-table" style="min-width:${canSeeCost ? '1040px' : '820px'};">
        <thead>
          <tr>
            <th>Date</th><th>Vou</th><th>Hotel</th><th>Trip</th><th>Room / Guest</th><th>Nat</th>
            <th class="grp-pax">PAX</th><th class="grp-act">Snk/Int/Div</th>
            <th>Rest on Sheet</th>
            ${canSeeCost ? '<th>Cost (EGP)</th><th>✂️ Rest Cut (EGP)</th><th>Net Payable</th>' : ''}
            <th>Sales</th>
          </tr>
        </thead>
        <tbody>
          ${!trips.length ? `<tr><td colspan="${colSpanCount}" class="c-center" style="padding:18px;color:var(--muted);">No trips assigned to ${esc(ex.display_name || exClean)} in this period.</td></tr>` : (() => {
            const exScope = 'exec_mod_' + (ex.executor_code || exClean);
            return groupRowsByDate(trips, 'trip_date').map((grp) => {
              const isHidden = isUniversalSheetDateCollapsed(exScope, grp.date);
              const dPax = grp.rows.reduce((s, x) => s + Number(x.total_pax || 0), 0);
              const dNet = grp.rows.reduce((s, x) => s + Number(x.net_line_payable_egp || 0), 0);
              const rightInfo = canSeeCost
                ? `<b>${fmt(grp.rows.length)}</b> ${ar ? 'حجز' : 'Trips'} • <b>${fmt(dPax)}</b> PAX • Net: <b>${fmt(dNet)} EGP</b>`
                : `<b>${fmt(grp.rows.length)}</b> ${ar ? 'حجز' : 'Trips'} • <b>${fmt(dPax)}</b> PAX`;
              return renderUniversalDateBannerTrHtml(exScope, grp.date, grp.rows.length, rightInfo, colSpanCount, ar)
                + grp.rows.map((t) => `
                  <tr data-u-day-row="${esc(exScope)}:${esc(grp.date)}" style="${isHidden ? 'display:none;' : ''}" class="${t.row_style === 'CANCELLED' ? 'res-row-cancelled' : ''}">
                    <td style="white-space:nowrap;"><b>${esc(t.trip_date)}</b></td>
                    <td style="font-weight:900;color:var(--cyan);">${esc(t.voucher_no)}</td>
                    <td>${esc(t.hotel_name || '—')}</td>
                    <td><b>${esc(t.trip_name || '—')}</b></td>
                    <td>${esc(t.room_sheet_label || t.guest_name || '—')}</td>
                    <td class="c-center">${esc(t.nat_short || '—')}</td>
                    <td class="c-center"><b>${fmt(t.total_pax)}</b> (${t.adults}+${t.children}+${t.infants})</td>
                    <td class="c-center" style="color:#6ee7b7;">${t.snork_pax}/${t.intro1_pax}/${t.intro2_pax}/${t.dives_pax}</td>
                    <td class="c-center">${esc(t.rest_sheet_display || 'PAID')}</td>
                    ${canSeeCost ? `
                      <td class="c-num">${fmt(t.executor_cost_egp || 0)}</td>
                      <td class="c-num pos">${Number(t.rest_collected_cut_egp || 0) > 0 ? '-' + fmt(t.rest_collected_cut_egp) : '0'}</td>
                      <td class="c-num" style="font-weight:900;color:#fde68a;">${fmt(t.net_line_payable_egp || 0)}</td>
                    ` : ''}
                    <td class="c-center">${esc(t.sales_display || '—')}</td>
                  </tr>
                `).join('');
            }).join('');
          })()}
        </tbody>
      </table>
    </div>
  `;
}

async function openSupplierInvoiceModal(supplierCode = 'AP_BAKAR', month = '2026-11', dateFrom = '', dateTo = '') {
  const ar = STATE.lang === 'ar';
  const modal = document.getElementById('v314ReportModal');
  const title = document.getElementById('v314ReportTitle');
  const body = document.getElementById('v314ReportBody');
  if (!modal || !body) return;
  const supClean = String(supplierCode || 'AP_BAKAR').trim() || 'AP_BAKAR';
  title.textContent = ar ? `🧾 فاتورة المورد عن الفترة (ندفع له بعد خصم الباقي المحصل Rest): ${supClean}` : `🧾 Official External Supplier Payable Invoice (with Collected Rest Auto-Deduction): ${supClean}`;
  body.innerHTML = `<div style="padding:20px;text-align:center;color:var(--muted);">⏳ Calculating Supplier Period Invoice...</div>`;
  modal.style.display = 'flex';

  const res = await apiGet({ action: 'supplier_period_invoice', supplier_code: supClean, month: month || 'ALL', date_from: dateFrom || '', date_to: dateTo || '' });
  if (!res || !res.ok) {
    body.innerHTML = `<div style="padding:18px;color:#fca5a5;">${esc((res && res.error) || 'Failed to build supplier invoice')}</div>`;
    return;
  }
  const sup = res.supplier || {};
  const sm = res.summary || {};
  const prd = res.period || {};
  const lines = res.invoice_lines || [];
  const subTally = res.sub_items_breakdown || [];
  const pays = res.payment_installments || [];
  const allSups = ((STATE.ws && STATE.ws.suppliers_list) || []).filter((s) => s.supplier_code !== 'SEA_COLLEGE');
  const csvUrl = `/handlers/erp_api.php?action=export_supplier_invoice_csv&supplier_code=${encodeURIComponent(sup.supplier_code || supClean)}&month=${encodeURIComponent(prd.month || 'ALL')}&date_from=${encodeURIComponent(prd.date_from || '')}&date_to=${encodeURIComponent(prd.date_to || '')}`;
  const supScope = 'sup_inv_' + (sup.supplier_code || supClean);
  const supGroups = groupRowsByDate(lines, 'trip_date');

  body.innerHTML = `
    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:flex-end;margin-bottom:12px;padding:10px;border-radius:10px;background:rgba(4,16,30,0.65);border:1px solid var(--border);">
      <div>
        <label>${ar ? 'المورد الخارجي (ندفع له AP)' : 'External Supplier / Vendor (AP)'}</label>
        <select id="v314SupSel" onchange="openSupplierInvoiceModal(this.value, document.getElementById('v314SupMo').value, '', '')">
          ${allSups.map((s) => `<option value="${esc(s.supplier_code)}" ${String(s.supplier_code).toUpperCase() === String(sup.supplier_code || supClean).toUpperCase() ? 'selected' : ''}>${esc(ar ? (s.name_ar || s.name_en) : s.name_en)} (${esc(s.supplier_code)})</option>`).join('')}
          ${!allSups.some((s) => String(s.supplier_code).toUpperCase() === String(sup.supplier_code || supClean).toUpperCase()) ? `<option value="${esc(sup.supplier_code || supClean)}" selected>${esc(sup.name_en || supClean)}</option>` : ''}
        </select>
      </div>
      <div>
        <label>${ar ? 'الشهر' : 'Month'}</label>
        <select id="v314SupMo" onchange="openSupplierInvoiceModal(document.getElementById('v314SupSel').value, this.value, '', '')">${v314MonthsOptionsHtml(prd.month, ar)}</select>
      </div>
      <div>
        <label>${ar ? 'من تاريخ' : 'From Date'}</label>
        <input type="date" id="v314SupFrom" value="${esc(prd.date_from || '')}">
      </div>
      <div>
        <label>${ar ? 'إلى تاريخ' : 'To Date'}</label>
        <input type="date" id="v314SupTo" value="${esc(prd.date_to || '')}">
      </div>
      <button type="button" class="btn btn-primary" onclick="openSupplierInvoiceModal(document.getElementById('v314SupSel').value, document.getElementById('v314SupMo').value, document.getElementById('v314SupFrom').value, document.getElementById('v314SupTo').value)">🔍 ${ar ? 'حساب الفاتورة' : 'Calculate Invoice'}</button>
      <button type="button" class="btn btn-amber" onclick="document.getElementById('v314ReportModal').style.display='none';openEntityDossier('SUPPLIER', '${esc(sup.supplier_code)}');">📒 ${ar ? 'فتح كشف الحساب وتسجيل دفعة' : '360° Statement & Pay'}</button>
      <a class="btn btn-emerald" style="margin-inline-start:auto;" href="${esc(csvUrl)}">📥 ${ar ? 'تصدير الفاتورة CSV' : 'Export Invoice CSV'}</a>
    </div>

    <div style="padding:10px 13px;border-radius:10px;background:rgba(245,158,11,0.1);border:1px solid rgba(245,158,11,0.38);margin-bottom:12px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;">
      <div>
        <div style="font-size:14.5px;font-weight:900;color:#f8fafc;">🧾 ${esc(res.invoice_no)} — ${esc(ar ? (sup.name_ar || sup.name_en) : sup.name_en)} <code style="color:var(--cyan);">${esc(sup.supplier_code)}</code></div>
        <div style="font-size:11.5px;color:#fde68a;">${esc(ar ? sm.status_ar : sm.status_en)} • ${fmt(sm.vouchers_count || 0)} ${ar ? 'حجز' : 'Vouchers'} (${fmt(sm.total_pax || 0)} PAX)</div>
      </div>
      <div style="font-size:13px;font-weight:900;color:${Number(sm.net_period_invoice_due_egp || 0) > 0 ? '#fda4af' : '#34d399'};">
        ${ar ? 'صافي الفاتورة المستحقة للمورد:' : 'Net Payable Due to Supplier:'} ${fmt(sm.net_period_invoice_due_egp || 0)} EGP
      </div>
    </div>

    <div class="grid grid-kpi" style="margin-bottom:12px;">
      <div class="card">
        <div class="kpi-label">1️⃣ ${ar ? 'إجمالي تكلفة الرحلات والبنود' : 'Gross Trip & Sub-Items Cost'}</div>
        <div class="kpi-val" style="color:#fde68a;">${fmt(sm.gross_supplier_cost_egp || 0)} EGP</div>
        <div class="kpi-sub">${ar ? 'مبيعات الضيوف:' : 'Guest Sales:'} ${fmt(sm.guest_gross_sales_egp || 0)} EGP</div>
      </div>
      <div class="card">
        <div class="kpi-label">2️⃣ ✂️ ${ar ? 'يُخصم: باقي (Rest) محصل بالمورد' : 'Less: Rest Collected by Supplier'}</div>
        <div class="kpi-val pos">-${fmt(sm.rest_collected_by_supplier_egp || 0)} EGP</div>
        <div class="kpi-sub">${ar ? 'بعد خصم الباقي:' : 'Net After Rest Cut:'} <b>${fmt(sm.net_after_rest_deduction_egp || 0)} EGP</b></div>
      </div>
      <div class="card">
        <div class="kpi-label">3️⃣ ${ar ? 'يُخصم: دفعات وأقساط مسددة بالفترة' : 'Less: Period Installments Paid'}</div>
        <div class="kpi-val pos">-${fmt(sm.installments_paid_period_egp || 0)} EGP</div>
        <div class="kpi-sub">${fmt(pays.length)} ${ar ? 'دفعة خزينة/بنك' : 'Treasury Payout(s)'}</div>
      </div>
      <div class="card">
        <div class="kpi-label">4️⃣ ${ar ? 'صافي فاتورة الفترة المستحقة' : 'Final Net Period Invoice Due'}</div>
        <div class="kpi-val" style="color:${Number(sm.net_period_invoice_due_egp || 0) > 0 ? '#fda4af' : '#34d399'};">${fmt(sm.net_period_invoice_due_egp || 0)} EGP</div>
        <div class="kpi-sub">${ar ? 'الرصيد التراكمي الدفتري:' : 'Cumulative Ledger Bal:'} <b>${fmt(sm.cumulative_ledger_balance_egp || 0)} EGP</b></div>
      </div>
    </div>

    ${subTally.length ? `
      <div class="card" style="margin-bottom:12px;padding:10px;border-color:rgba(16,185,129,0.35);">
        <h4 style="font-size:13px;color:#6ee7b7;margin:0 0 8px 0;">🏜️🏍️ ${ar ? 'ملخص بنود السفاري والإضافات المحتسبة بالفاتورة (موتوسيكل سنجل/دبل • جمل • خيل • عشاء • نجوم)' : 'Itemized Safari & Excursion Sub-Items Tally Included in Invoice'}</h4>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
          ${subTally.map((st) => `
            <span class="pill" style="padding:5px 10px;font-size:11.5px;background:rgba(16,185,129,0.12);border-color:rgba(16,185,129,0.4);color:#ecfdf5;">
              <b>${fmt(st.total_qty)}×</b> ${esc(ar ? (st.name_ar || st.name_en) : st.name_en)} = <b style="color:#fde68a;">${fmt(st.total_cost_egp)} EGP</b>
            </span>
          `).join('')}
        </div>
      </div>
    ` : ''}

    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:6px;">
      <span style="font-size:12.5px;font-weight:900;color:#fde68a;">📋 ${ar ? 'بنود الفاتورة مجمعة بالتاريخ' : 'Invoice Reservations Grouped by Date'} (${lines.length})</span>
      ${renderUniversalDateControlsHtml(supScope, supGroups, ar)}
    </div>
    <div class="res-sheet-wrap" style="max-height:460px;">
      <table class="res-sheet-table" style="min-width:1040px;">
        <thead>
          <tr>
            <th>Date</th><th>Vou</th><th>Guest</th><th>Hotel</th><th>Trip &amp; Sub-Items</th>
            <th class="grp-pax">PAX</th><th>Gross Supplier Cost</th><th>✂️ Less: Rest Collected by Supplier</th><th>Net Voucher Payable</th><th>Sales</th>
          </tr>
        </thead>
        <tbody>
          ${!lines.length ? `<tr><td colspan="10" class="c-center" style="padding:18px;color:var(--muted);">No reservations billed to this supplier in the selected period.</td></tr>` : supGroups.map((grp) => {
            const isHidden = isUniversalSheetDateCollapsed(supScope, grp.date);
            const dCost = grp.rows.reduce((s, x) => s + Number(x.supplier_gross_cost_egp || 0), 0);
            const dNet  = grp.rows.reduce((s, x) => s + Number(x.net_voucher_payable_egp || 0), 0);
            const rightInfo = `<b>${fmt(grp.rows.length)}</b> ${ar ? 'حجز' : 'Vouchers'} • Cost: <b>${fmt(dCost)} EGP</b> • Net: <b>${fmt(dNet)} EGP</b>`;
            return renderUniversalDateBannerTrHtml(supScope, grp.date, grp.rows.length, rightInfo, 10, ar)
              + grp.rows.map((ln) => `
                <tr data-u-day-row="${esc(supScope)}:${esc(grp.date)}" style="${isHidden ? 'display:none;' : ''}">
                  <td style="white-space:nowrap;"><b>${esc(ln.trip_date)}</b></td>
                  <td style="font-weight:900;color:var(--cyan);">${esc(ln.voucher_no)}</td>
                  <td>${esc(ln.guest_name)}</td>
                  <td>${esc(ln.hotel_name || '—')}</td>
                  <td>
                    <b>${esc(ln.trip_name)}</b>
                    ${ln.sub_items_summary ? `<div style="font-size:10.5px;color:#fde68a;">🏜️ ${esc(ln.sub_items_summary)}</div>` : ''}
                  </td>
                  <td class="c-center"><b>${fmt(ln.total_pax)}</b> (${ln.adults}+${ln.children}+${ln.infants})</td>
                  <td class="c-num" style="color:#fde68a;font-weight:800;">${fmt(ln.supplier_gross_cost_egp)} EGP</td>
                  <td class="c-num pos" style="font-weight:900;">${Number(ln.rest_cut_from_invoice_egp || 0) > 0 ? `-${fmt(ln.rest_cut_from_invoice_egp)} EGP` : '0'}</td>
                  <td class="c-num" style="font-weight:900;color:${Number(ln.net_voucher_payable_egp || 0) >= 0 ? '#f8fafc' : '#34d399'};">${fmt(ln.net_voucher_payable_egp)} EGP</td>
                  <td class="c-center">${esc(ln.sales_rep || '—')}</td>
                </tr>
              `).join('');
          }).join('')}
        </tbody>
      </table>
    </div>
  `;
}

async function openSalariesCommissionsModal(month = '2026-11') {
  const ar = STATE.lang === 'ar';
  const modal = document.getElementById('v314ReportModal');
  const title = document.getElementById('v314ReportTitle');
  const body = document.getElementById('v314ReportBody');
  if (!modal || !body) return;
  title.textContent = ar ? `💼 شيت المرتبات وعمولات البائعين المتصل بالحجوزات والحسابات (${month})` : `💼 Connected Staff Salaries & Seller Reservations Commissions Statement (${month})`;
  body.innerHTML = `<div style="padding:20px;text-align:center;color:var(--muted);">⏳ Calculating Connected Salaries & Commissions...</div>`;
  modal.style.display = 'flex';

  const res = await apiGet({ action: 'salaries_commissions_report', month: month || '2026-11' });
  if (!res || !res.ok) {
    body.innerHTML = `<div style="padding:18px;color:#fca5a5;">${esc((res && res.error) || 'Failed to load salaries & commissions report')}</div>`;
    return;
  }
  const sm = res.summary || {};
  const sellers = res.sellers_rows || [];
  const staff = res.staff_rows || [];
  const csvUrl = `/handlers/erp_api.php?action=export_salaries_commissions_csv&month=${encodeURIComponent(res.month || '2026-11')}`;

  const renderRows = (arr) => arr.map((r, i) => `
    <tr style="cursor:pointer;" onclick="document.getElementById('v314ReportModal').style.display='none';openEntityDossier('${esc(r.entity_type)}', '${esc(r.entity_code)}');">
      <td class="c-center">${i + 1}</td>
      <td><b style="color:var(--cyan);text-decoration:underline;">${esc(ar ? (r.name_ar || r.name_en) : r.name_en)}</b><div style="font-size:10px;color:var(--muted);"><code>${esc(r.entity_code)}</code></div></td>
      <td>${esc(r.group_label)}</td>
      <td class="c-center"><span class="pill">${esc(r.branch_code || 'ALL')}</span></td>
      <td class="c-center">${fmt(r.trips_count)} (${fmt(r.total_pax)} PAX)</td>
      <td class="c-num">${fmt(r.base_salary_egp)}</td>
      <td class="c-num pos"><b>+${fmt(r.commissions_egp)}</b></td>
      <td class="c-num pos">+${fmt(r.bonuses_egp)}</td>
      <td class="c-num neg">-${fmt(r.advances_paid_egp)}</td>
      <td class="c-num" style="font-weight:900;color:#fde68a;">${fmt(r.net_payable_egp)} EGP</td>
    </tr>
  `).join('');

  body.innerHTML = `
    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:flex-end;margin-bottom:12px;padding:10px;border-radius:10px;background:rgba(4,16,30,0.65);border:1px solid var(--border);">
      <div>
        <label>${ar ? 'شهر المرتبات والعمولات' : 'Payroll & Commissions Month'}</label>
        <select id="v314SalMo" onchange="openSalariesCommissionsModal(this.value)">${v314MonthsOptionsHtml(res.month, ar)}</select>
      </div>
      <div style="font-size:11.5px;color:#cbd5e1;padding-bottom:6px;">
        💡 ${ar ? 'اضغط على أي بائع أو موظف لفتح كشف حسابه وصرف المرتب أو العمولة أو السلفة.' : 'Click any Seller or Staff row to open their 360° Statement & record payout/advance.'}
      </div>
      <a class="btn btn-emerald" style="margin-inline-start:auto;" href="${esc(csvUrl)}">📥 ${ar ? 'تصدير المسير والعمولات CSV' : 'Export Payroll & Commissions CSV'}</a>
    </div>

    <div class="grid grid-kpi" style="margin-bottom:12px;">
      <div class="card"><div class="kpi-label">${ar ? 'إجمالي المرتبات الأساسية' : 'Total Base Salaries'}</div><div class="kpi-val">${fmt(sm.total_base_salary_egp || 0)} EGP</div><div class="kpi-sub">👥 ${fmt(sm.headcount || 0)} ${ar ? 'موظف وبائع' : 'Staff & Sellers'}</div></div>
      <div class="card"><div class="kpi-label">${ar ? 'عمولات الحجوزات المستحقة' : 'Reservations Commissions'}</div><div class="kpi-val pos">+${fmt(sm.total_commissions_egp || 0)} EGP</div><div class="kpi-sub">10% In-Sheet • 25% Net Margin</div></div>
      <div class="card"><div class="kpi-label">${ar ? 'المكافآت والبدلات / السلف' : 'Bonuses vs Advances Paid'}</div><div class="kpi-val" style="font-size:16px;"><span class="pos">+${fmt(sm.total_bonuses_egp || 0)}</span> / <span class="neg">-${fmt(sm.total_advances_paid_egp || 0)}</span></div></div>
      <div class="card"><div class="kpi-label">${ar ? 'صافي المستحق للصرف' : 'Total Net Payable'}</div><div class="kpi-val" style="color:#fde68a;">${fmt(sm.total_net_payable_egp || 0)} EGP</div></div>
    </div>

    <h4 style="font-size:13.5px;color:#7dd3fc;margin:8px 0;">🎯 ${ar ? 'أولاً: بائعو الفنادق والمبيعات (المرتب + عمولات الحجوزات الفعلية − المسحوبات)' : '1. Sales Reps & Online Channel (Base Salary + Live Reservations Commissions − Advances)'} (${sellers.length})</h4>
    <div class="res-sheet-wrap" style="max-height:320px;margin-bottom:14px;">
      <table class="res-sheet-table" style="min-width:980px;">
        <thead>
          <tr><th>#</th><th>Seller</th><th>Role</th><th>Branch</th><th>Trips (PAX)</th><th>Base Salary</th><th class="grp-inc">Commissions</th><th class="grp-inc">Bonuses</th><th class="grp-exp">Advances Paid</th><th class="grp-bal">Net Payable</th></tr>
        </thead>
        <tbody>${renderRows(sellers)}</tbody>
      </table>
    </div>

    <h4 style="font-size:13.5px;color:#6ee7b7;margin:8px 0;">⚓ ${ar ? 'ثانياً: موظفو التشغيل والمدربين والبحارة والحسابات والسقالة' : '2. Operations, Dive Instructors, Boat Crew, Jetty & Accounting Staff'} (${staff.length})</h4>
    <div class="res-sheet-wrap" style="max-height:320px;">
      <table class="res-sheet-table" style="min-width:980px;">
        <thead>
          <tr><th>#</th><th>Staff Member</th><th>Job Title</th><th>Branch</th><th>Trips</th><th>Base Salary</th><th class="grp-inc">Commissions</th><th class="grp-inc">Bonuses / Allow.</th><th class="grp-exp">Advances Paid</th><th class="grp-bal">Net Payable</th></tr>
        </thead>
        <tbody>${renderRows(staff)}</tbody>
      </table>
    </div>
  `;
}

// =========================================================================
// ERP v3.16 — B2B BUSINESS CLIENTS RECEIVABLE INVOICES MODAL (e.g. Darwish درويش)
// Sea College executes trips FOR B2B Clients & COLLECTS MONEY FROM THEM (AR)
// =========================================================================
async function openB2bClientInvoiceModal(clientCode = 'AR_DARWISH', month = 'ALL', dateFrom = '', dateTo = '') {
  const ar = STATE.lang === 'ar';
  const modal = document.getElementById('v314ReportModal');
  const title = document.getElementById('v314ReportTitle');
  const body = document.getElementById('v314ReportBody');
  if (!modal || !body) return;
  const clClean = String(clientCode || 'AR_DARWISH').trim() || 'AR_DARWISH';
  title.textContent = ar
    ? `🏢💰 فاتورة مطالبة وتحصيل عميل تجاري B2B لصالح سي كولاج (ننفذ رحلاتهم ونأخذ الأموال منهم): ${clClean}`
    : `🏢💰 Official B2B Business Client Receivable Invoice — Sea College Executes Trips & Collects Payment (AR): ${clClean}`;
  body.innerHTML = `<div style="padding:20px;text-align:center;color:var(--muted);">⏳ Calculating B2B Client Receivable Invoice & Collections...</div>`;
  modal.style.display = 'flex';

  // Ensure B2B clients list is loaded
  let allB2b = (STATE.ws && STATE.ws.b2b_clients_directory) || [];
  if (!allB2b.length) {
    const dirRes = await apiGet({ action: 'b2b_clients_list' });
    if (dirRes && dirRes.ok) {
      allB2b = dirRes.b2b_clients_directory || dirRes.clients || [];
      if (STATE.ws) STATE.ws.b2b_clients_directory = allB2b;
    }
  }

  const res = await apiGet({ action: 'b2b_client_period_invoice', client_code: clClean, month: month || 'ALL', date_from: dateFrom || '', date_to: dateTo || '' });
  if (!res || !res.ok) {
    body.innerHTML = `<div style="padding:18px;color:#fca5a5;">${esc((res && res.error) || 'Failed to load B2B Client Receivable Invoice')}</div>`;
    return;
  }

  const cl = res.client || {};
  const sm = res.summary || {};
  const prd = res.period || {};
  const lines = res.invoice_lines || [];
  const tBreak = res.trips_breakdown || [];
  const cols = res.collections_ledger || [];
  const canRec = hasPerm('safe.record_tx', 'gl.view_all_ledgers', 'bi.view_executive');
  const csvUrl = `/handlers/erp_api.php?action=export_b2b_client_invoice_csv&client_code=${encodeURIComponent(cl.client_code || clClean)}&month=${encodeURIComponent(prd.month || 'ALL')}&date_from=${encodeURIComponent(prd.date_from || '')}&date_to=${encodeURIComponent(prd.date_to || '')}`;
  const b2bScope = 'b2b_inv_' + (cl.client_code || clClean);
  const b2bGroups = groupRowsByDate(lines, 'trip_date');
  const todayIso = (STATE.resSheetData && STATE.resSheetData.ref_today) || '<?= gmdate('Y-m-d') ?>';

  body.innerHTML = `
    <!-- Clear Receivable (AR) vs External Supplier (AP) Distinction Banner -->
    <div style="padding:10px 14px;border-radius:11px;background:linear-gradient(135deg,rgba(6,78,59,0.52),rgba(15,23,42,0.92));border:1.5px solid rgba(16,185,129,0.55);margin-bottom:12px;display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;">
      <div>
        <div style="font-size:13.5px;font-weight:900;color:#6ee7b7;">
          💰 ${ar ? 'عملاء الشركات والوكلاء التجاريون (B2B Receivable — مثل درويش Darwish وشرم جيت ورد سي مارين)' : 'B2B Business Clients Receivable (AR — e.g. Darwish, Sharm Gate, Red Sea Marine)'}
        </div>
        <div style="font-size:11.5px;color:#d1fae5;margin-top:2px;">
          ${ar
            ? '✅ سي كولاج تنفذ الرحلات لعملائهم وتُصدر لهم فاتورة مطالبة وتأخذ الأموال منهم (بعكس الموردين الخارجيين الذين ندفع لهم).'
            : '✅ Sea College executes trips for their guests, issues Receivable Invoices TO them, and COLLECTS MONEY FROM THEM (opposite of External Suppliers whom we pay).'}
        </div>
      </div>
      <button type="button" class="btn btn-emerald" style="padding:6px 11px;font-size:11.5px;font-weight:900;" onclick="const b=document.getElementById('modAddB2bBox');if(b)b.style.display=b.style.display==='none'?'block':'none';">
        ➕ ${ar ? 'إضافة عميل تجاري / شركة B2B جديدة' : 'Add New B2B Business Client'}
      </button>
    </div>

    <!-- Inline Quick Add B2B Business Client Box -->
    <div id="modAddB2bBox" style="display:none;margin-bottom:12px;padding:11px;border-radius:10px;background:rgba(16,185,129,0.1);border:1px dashed rgba(16,185,129,0.55);">
      <div style="font-size:12px;font-weight:900;color:#6ee7b7;margin-bottom:8px;">🏢 ${ar ? 'تسجيل عميل تجاري / شركة أو مكتب B2B جديد (ننفذ رحلاته ونحصل منه)' : 'Register New B2B Business Client / Operator (We Execute & Collect Payment)'}</div>
      <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:flex-end;">
        <div style="flex:1;min-width:170px;">
          <label>${ar ? 'الاسم بالإنجليزي' : 'Company / Operator Name (EN)'}</label>
          <input type="text" id="modQaB2bNameEn" placeholder="e.g. Sinai Star Diving B2B">
        </div>
        <div style="flex:1;min-width:170px;">
          <label>${ar ? 'الاسم بالعربي' : 'Arabic Name'}</label>
          <input type="text" id="modQaB2bNameAr" placeholder="مثال: سيناء ستار للغوص">
        </div>
        <div style="width:160px;">
          <label>${ar ? 'التليفون / واتساب' : 'Phone / WhatsApp'}</label>
          <input type="text" id="modQaB2bPhone" placeholder="+2010...">
        </div>
        <button type="button" class="btn btn-emerald" style="font-weight:900;" onclick="quickAddB2bClientInline(true)">💾 ${ar ? 'حفظ وفتح فاتورته' : 'Save & Open Invoice'}</button>
      </div>
    </div>

    <!-- Filter & Actions Toolbar -->
    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:flex-end;margin-bottom:12px;padding:10px;border-radius:10px;background:rgba(4,16,30,0.65);border:1px solid var(--border);">
      <div style="min-width:230px;">
        <label>${ar ? 'العميل التجاري / الشركة (B2B Client — مدين لسي كولاج)' : 'B2B Business Client / Company (AR)'}</label>
        <select id="v316B2bSel" onchange="openB2bClientInvoiceModal(this.value, document.getElementById('v316B2bMo').value, '', '')">
          ${allB2b.map((c) => `<option value="${esc(c.client_code)}" ${String(c.client_code).toUpperCase() === String(cl.client_code || clClean).toUpperCase() ? 'selected' : ''}>🏢 ${esc(ar ? (c.name_ar || c.name_en) : c.name_en)} (${esc(c.client_code)}) — ${fmt(c.vouchers_count || 0)} Vou</option>`).join('')}
          ${!allB2b.some((c) => String(c.client_code).toUpperCase() === String(cl.client_code || clClean).toUpperCase()) ? `<option value="${esc(cl.client_code || clClean)}" selected>🏢 ${esc(cl.name_ar || cl.name_en || clClean)}</option>` : ''}
        </select>
      </div>
      <div>
        <label>${ar ? 'الشهر' : 'Month'}</label>
        <select id="v316B2bMo" onchange="openB2bClientInvoiceModal(document.getElementById('v316B2bSel').value, this.value, '', '')">${v314MonthsOptionsHtml(prd.month, ar)}</select>
      </div>
      <div>
        <label>${ar ? 'من تاريخ' : 'From Date'}</label>
        <input type="date" id="v316B2bFrom" value="${esc(prd.date_from || '')}">
      </div>
      <div>
        <label>${ar ? 'إلى تاريخ' : 'To Date'}</label>
        <input type="date" id="v316B2bTo" value="${esc(prd.date_to || '')}">
      </div>
      <button type="button" class="btn btn-primary" onclick="openB2bClientInvoiceModal(document.getElementById('v316B2bSel').value, document.getElementById('v316B2bMo').value, document.getElementById('v316B2bFrom').value, document.getElementById('v316B2bTo').value)">🔍 ${ar ? 'حساب الفاتورة' : 'Calculate Invoice'}</button>
      <button type="button" class="btn btn-amber" onclick="document.getElementById('v314ReportModal').style.display='none';openEntityDossier('CLIENT_AR', '${esc(cl.client_code)}');">📒 ${ar ? 'كشف الحساب الكامل 360°' : '360° AR Statement'}</button>
      <a class="btn btn-emerald" style="margin-inline-start:auto;" href="${esc(csvUrl)}">📥 ${ar ? 'تصدير فاتورة المطالبة CSV' : 'Export Receivable CSV'}</a>
    </div>

    <!-- Invoice Number & Status Header -->
    <div style="padding:11px 14px;border-radius:10px;background:rgba(16,185,129,0.12);border:1px solid rgba(16,185,129,0.45);margin-bottom:12px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;">
      <div>
        <div style="font-size:15px;font-weight:900;color:#f8fafc;">🧾 ${esc(res.invoice_no)} — ${esc(ar ? (cl.name_ar || cl.name_en) : cl.name_en)} <code style="color:var(--cyan);">${esc(cl.client_code)}</code></div>
        <div style="font-size:11.5px;color:#6ee7b7;">${esc(ar ? sm.status_ar : sm.status_en)} • ${fmt(sm.vouchers_count || 0)} ${ar ? 'حجز منفذ' : 'Executed Vouchers'} (${fmt(sm.total_pax || 0)} PAX)</div>
      </div>
      <div style="font-size:14.5px;font-weight:900;color:#34d399;">
        💰 ${ar ? 'صافي المستحق تحصيله لسي كولاج:' : 'Net Receivable Due TO Sea College:'} ${fmt(sm.net_receivable_due_to_sc_egp || 0)} EGP
      </div>
    </div>

    <!-- 4 Receivable Accounting KPI Cards -->
    <div class="grid grid-kpi" style="margin-bottom:12px;">
      <div class="card" style="border-color:rgba(0,210,255,0.4);">
        <div class="kpi-label">1️⃣ ${ar ? 'إجمالي الرحلات المنفذة للعميل (+)' : 'Gross Trips Executed for Client (+)'}</div>
        <div class="kpi-val" style="color:var(--cyan);">${fmt(sm.gross_executed_billed_egp || 0)} EGP</div>
        <div class="kpi-sub">${fmt(sm.vouchers_count || 0)} ${ar ? 'رحلة نفذتها سي كولاج' : 'trips executed by Sea College'}</div>
      </div>
      <div class="card">
        <div class="kpi-label">2️⃣ ${ar ? 'يُخصم: نقدية محصلة مباشرة من الضيف (−)' : 'Less: Direct Cash Collected from Guest (−)'}</div>
        <div class="kpi-val" style="color:#fde68a;">-${fmt(sm.direct_guest_cash_deducted_egp || 0)} EGP</div>
        <div class="kpi-sub">${ar ? 'الصافي على الشركة:' : 'Net Billed to B2B:'} <b>${fmt(sm.net_after_direct_cash_egp || 0)} EGP</b></div>
      </div>
      <div class="card" style="border-color:rgba(16,185,129,0.45);">
        <div class="kpi-label">3️⃣ ${ar ? 'يُخصم: تحصيلات مستلمة بالخزينة / البنك (−)' : 'Less: Collections Received in Safe/Bank (−)'}</div>
        <div class="kpi-val pos">-${fmt(sm.collections_received_egp || 0)} EGP</div>
        <div class="kpi-sub">${fmt(sm.collections_count || 0)} ${ar ? 'إيصال تحصيل مستلم من الشركة' : 'collection receipt(s) received'}</div>
      </div>
      <div class="card" style="background:rgba(16,185,129,0.12);border:1.5px solid rgba(16,185,129,0.55);">
        <div class="kpi-label" style="color:#6ee7b7;font-weight:900;">4️⃣ ${ar ? 'صافي المستحق تحصيله لصالح سي كولاج (=)' : 'NET RECEIVABLE DUE TO SEA COLLEGE (=)'}</div>
        <div class="kpi-val pos">${fmt(sm.net_receivable_due_to_sc_egp || 0)} EGP</div>
        <div class="kpi-sub">${ar ? 'الرصيد التراكمي بكشف الحساب:' : '360° Cumulative AR Balance:'} <b>${fmt(sm.cumulative_ledger_balance_egp || 0)} EGP</b></div>
      </div>
    </div>

    ${canRec ? `
      <!-- Inline Record Payment Collected FROM B2B Client into Treasury Safe / Bank -->
      <div class="card" style="margin-bottom:12px;padding:11px;background:rgba(6,28,48,0.85);border:1px solid rgba(16,185,129,0.45);">
        <div style="font-size:12.5px;font-weight:900;color:#34d399;margin-bottom:8px;">💵 ${ar ? `تسجيل تحصيل دفعة نقدية أو تحويل بنكي مستلم من (${cl.name_ar || cl.name_en}) لصالح خزينة / بنك سي كولاج` : `Record Payment Collection Received FROM (${cl.name_en}) into Sea College Treasury / Bank`}</div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:flex-end;">
          <div style="width:135px;">
            <label>${ar ? 'تاريخ التحصيل' : 'Collection Date'}</label>
            <input type="date" id="b2bColDate" value="${esc(todayIso)}">
          </div>
          <div style="width:135px;">
            <label>${ar ? 'المبلغ المستلم' : 'Amount Received'}</label>
            <input type="number" id="b2bColAmt" min="1" step="0.01" placeholder="e.g. 25000">
          </div>
          <div style="width:95px;">
            <label>${ar ? 'العملة' : 'Currency'}</label>
            <select id="b2bColCurr">
              <option value="EGP">EGP (ج.م)</option>
              <option value="EUR">EUR (€)</option>
              <option value="USD">USD ($)</option>
              <option value="GBP">GBP (£)</option>
            </select>
          </div>
          <div style="width:185px;">
            <label>${ar ? 'أين دخل المبلغ؟ (الخزينة / البنك)' : 'Deposited Into Safe / Bank'}</label>
            <select id="b2bColMethod">
              <option value="SAFE_JETTY">${ar ? '⚓ خزينة السقالة (Travco Jetty Safe)' : '⚓ Travco Jetty Safe'}</option>
              <option value="SAFE_CYRENE">${ar ? '🏨 خزينة سيرين الرئيسية (Cyrene Safe)' : '🏨 Cyrene Main Safe'}</option>
              <option value="BANK_CIB">${ar ? '🏦 بنك CIB (تحويل بنكي)' : '🏦 CIB Corporate Bank'}</option>
              <option value="BANK_QNB">${ar ? '🏦 بنك QNB (تحويل / فيزا)' : '🏦 QNB Corporate Bank'}</option>
              <option value="VISA_POS">${ar ? '💳 ماكينة فيزا POS' : '💳 VISA POS Terminal'}</option>
              <option value="INSTAPAY">${ar ? '📱 إنستاباي InstaPay' : '📱 InstaPay'}</option>
            </select>
          </div>
          <div style="width:125px;">
            <label>${ar ? 'رقم الإيصال' : 'Receipt No.'}</label>
            <input type="text" id="b2bColReceipt" placeholder="REC-B2B-...">
          </div>
          <div style="flex:1;min-width:170px;">
            <label>${ar ? 'البيان / ملاحظات التحصيل' : 'Collection Note'}</label>
            <input type="text" id="b2bColNote" placeholder="${ar ? 'دفعة تحصيل من حساب رحلات الفترة' : 'B2B invoice collection installment'}">
          </div>
          <button type="button" class="btn btn-emerald" style="font-weight:900;" onclick="submitB2bCollectionInline('${esc(cl.client_code)}', '${esc(prd.month || 'ALL')}', '${esc(prd.date_from || '')}', '${esc(prd.date_to || '')}')">
            ✅ ${ar ? 'اعتماد التحصيل بالخزينة' : 'Confirm Collection'}
          </button>
        </div>
      </div>
    ` : ''}

    ${tBreak.length ? `
      <div class="card" style="margin-bottom:12px;padding:10px;">
        <h4 style="font-size:12.5px;color:#7dd3fc;margin:0 0 8px 0;">🤿🛥️ ${ar ? 'ملخص البرامج والرحلات المنفذة لصالح العميل التجاري بالفاتورة' : 'Executed Trips & Programs Summary Included in Receivable Invoice'}</h4>
        <div style="display:flex;gap:7px;flex-wrap:wrap;">
          ${tBreak.slice(0, 12).map((tb) => `
            <span class="pill" style="padding:5px 10px;font-size:11.5px;background:rgba(0,210,255,0.1);border-color:rgba(0,210,255,0.35);">
              <b>${esc(tb.trip_name)}</b>: ${fmt(tb.vouchers)} Vou (${fmt(tb.pax)} PAX) = <b style="color:#6ee7b7;">${fmt(tb.billed_egp)} EGP</b>
            </span>
          `).join('')}
        </div>
      </div>
    ` : ''}

    ${cols.length ? `
      <div class="card" style="margin-bottom:12px;padding:10px;border-color:rgba(16,185,129,0.4);">
        <h4 style="font-size:12.5px;color:#34d399;margin:0 0 8px 0;">💵 ${ar ? 'سجل التحصيلات والدفعات المستلمة من العميل التجاري B2B' : 'Recorded Collections & Installments Received from B2B Client'} (${cols.length})</h4>
        <div class="res-sheet-wrap" style="max-height:170px;">
          <table class="res-sheet-table" style="min-width:740px;">
            <thead><tr><th>Date</th><th>Receipt No</th><th>Safe / Bank</th><th>Orig Amount</th><th>Collected (EGP)</th><th>Description</th></tr></thead>
            <tbody>
              ${cols.map((c) => `
                <tr>
                  <td><b>${esc(c.tx_date)}</b></td>
                  <td style="color:var(--cyan);font-weight:800;">${esc(c.receipt_no)}</td>
                  <td><span class="pill">${esc(c.payment_method)}</span></td>
                  <td class="c-num">${fmt(c.orig_amount)} ${esc(c.orig_currency)}</td>
                  <td class="c-num pos"><b>-${fmt(c.amount_egp)} EGP</b></td>
                  <td>${esc(ar ? (c.description_ar || c.description_en) : (c.description_en || c.description_ar))}</td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
      </div>
    ` : ''}

    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:6px;">
      <span style="font-size:12.5px;font-weight:900;color:#6ee7b7;">📋 ${ar ? 'تفاصيل الفوتشرات والرحلات المنفذة للعميل التجاري مجمعة بالتاريخ' : 'Itemized Trips Executed for B2B Client Grouped by Date'} (${lines.length})</span>
      ${renderUniversalDateControlsHtml(b2bScope, b2bGroups, ar)}
    </div>
    <div class="res-sheet-wrap" style="max-height:460px;">
      <table class="res-sheet-table" style="min-width:1040px;">
        <thead>
          <tr>
            <th>Date</th><th>Vou</th><th>Guest / Room</th><th>Hotel</th><th>Executed Trip</th>
            <th class="grp-pax">PAX</th><th class="grp-act">Snk/Int/Div</th><th>Boat / Executor</th>
            <th class="grp-inc">Billed to B2B (+)</th><th>Direct Guest Cash (−)</th><th class="grp-bal">Net Receivable Due</th>
          </tr>
        </thead>
        <tbody>
          ${!lines.length ? `<tr><td colspan="11" class="c-center" style="padding:18px;color:var(--muted);">${ar ? 'لا توجد حجوزات مسجلة لهذا العميل التجاري في هذه الفترة.' : 'No executed trips found for this B2B client in the selected period.'}</td></tr>` : b2bGroups.map((grp) => {
            const isHidden = isUniversalSheetDateCollapsed(b2bScope, grp.date);
            const dPax = grp.rows.reduce((s, x) => s + Number(x.total_pax || 0), 0);
            const dNet = grp.rows.reduce((s, x) => s + Number(x.net_client_receivable_egp || 0), 0);
            const rightInfo = `<b>${fmt(grp.rows.length)}</b> ${ar ? 'رحلة منفذة' : 'Trips'} • <b>${fmt(dPax)}</b> PAX • Receivable: <b>${fmt(dNet)} EGP</b>`;
            return renderUniversalDateBannerTrHtml(b2bScope, grp.date, grp.rows.length, rightInfo, 11, ar)
              + grp.rows.map((ln) => `
                <tr data-u-day-row="${esc(b2bScope)}:${esc(grp.date)}" style="${isHidden ? 'display:none;' : ''}">
                  <td style="white-space:nowrap;"><b>${esc(ln.trip_date)}</b></td>
                  <td style="font-weight:900;color:var(--cyan);">${esc(ln.voucher_no)}</td>
                  <td>${esc(ln.guest_name)}</td>
                  <td>${esc(ln.hotel_name || '—')}</td>
                  <td><b>${esc(ln.trip_name)}</b></td>
                  <td class="c-center"><b>${fmt(ln.total_pax)}</b> (${ln.adults}+${ln.children}+${ln.infants})</td>
                  <td class="c-center" style="color:#6ee7b7;">${ln.snork_pax}/${ln.intro1_pax}/${ln.intro2_pax}/${ln.dives_pax}</td>
                  <td class="c-center">${esc(ln.executor || 'SEA COLLEGE')}</td>
                  <td class="c-num" style="font-weight:800;color:#7dd3fc;">${fmt(ln.gross_b2b_billed_egp)} EGP</td>
                  <td class="c-num" style="color:#fde68a;">${Number(ln.direct_guest_collected_egp || 0) > 0 ? '-' + fmt(ln.direct_guest_collected_egp) : '0'}</td>
                  <td class="c-num pos" style="font-weight:900;">${fmt(ln.net_client_receivable_egp)} EGP</td>
                </tr>
              `).join('');
          }).join('')}
        </tbody>
      </table>
    </div>
  `;
}

async function submitB2bCollectionInline(clientCode, month = 'ALL', dateFrom = '', dateTo = '') {
  const amt = Number((document.getElementById('b2bColAmt') && document.getElementById('b2bColAmt').value) || 0);
  if (!(amt > 0)) {
    alert(STATE.lang === 'ar' ? 'يرجى إدخال مبلغ التحصيل المستلم من العميل التجاري' : 'Please enter a positive collection amount received from the B2B client');
    return;
  }
  const txDate = (document.getElementById('b2bColDate') && document.getElementById('b2bColDate').value) || '';
  const curr   = (document.getElementById('b2bColCurr') && document.getElementById('b2bColCurr').value) || 'EGP';
  const method = (document.getElementById('b2bColMethod') && document.getElementById('b2bColMethod').value) || 'SAFE_JETTY';
  const recNo  = (document.getElementById('b2bColReceipt') && document.getElementById('b2bColReceipt').value.trim()) || '';
  const note   = (document.getElementById('b2bColNote') && document.getElementById('b2bColNote').value.trim()) || 'B2B Client Receivable Collection';

  const res = await apiPost({
    action: 'record_party_transaction',
    entity_type: 'CLIENT_AR',
    entity_code: clientCode,
    tx_kind: 'INSTALLMENT',
    tx_date: txDate,
    orig_amount: amt,
    orig_currency: curr,
    payment_method: method,
    voucher_or_receipt_no: recNo,
    description_en: note,
    description_ar: note
  });
  if (!res || !res.ok) {
    alert((res && res.error) || 'Failed to record B2B collection');
    return;
  }
  STATE.accountsDir = null;
  STATE.workbookData = null;
  showToast(STATE.lang === 'ar' ? '✅ تم تسجيل تحصيل الدفعة من العميل التجاري بالخزينة وتحديث الفاتورة!' : '✅ B2B Client payment collection recorded in Treasury & Receivable Invoice updated!');
  openB2bClientInvoiceModal(clientCode, month, dateFrom, dateTo);
}

// =========================================================================
// ERP v3.16 — UNIVERSAL CLICKABLE REPORT & SCHEDULE DETAILED LEDGER MODAL
// Opens full itemized underlying ledgers for:
// - Consolidated / Cyrene / Travco Jetty P&L (`pnl`)
// - Schedule 1 Daily Cash & VISA Revenue (`schedule_1_daily_rev`)
// - Schedule 2 Marketing & Sales Reps Commissions (`schedule_2_seller_comm`)
// - Schedule 6 Daily Multi-Currency Treasury Cashbox (`schedule_6_cashbox`)
// - Schedule 14 Corporate Masked Bank Accounts (`schedule_14_banks`)
// - Schedules 9–11 Charters & Supermarket / Schedules 15–16 Open AR/AP
// =========================================================================
async function openReportScheduleLedgerModal(schedule = 'pnl', month = '2026-10', branch = 'ALL', rowKey = 'ALL', dateKey = '') {
  const ar = STATE.lang === 'ar';
  const modal = document.getElementById('v314ReportModal');
  const title = document.getElementById('v314ReportTitle');
  const body = document.getElementById('v314ReportBody');
  if (!modal || !body) return;

  title.textContent = ar ? `📒 جاري فتح دفتر الأستاذ التفصيلي للتقرير...` : `📒 Opening Detailed Report Ledger...`;
  body.innerHTML = `<div style="padding:22px;text-align:center;color:var(--muted);">⏳ Loading Detailed Ledger & Underlying Transactions...</div>`;
  modal.style.display = 'flex';

  const res = await apiGet({
    action: 'report_schedule_ledger_detail',
    schedule: schedule || 'pnl',
    month: month || '2026-10',
    branch: branch || 'ALL',
    row_key: rowKey || '',
    date: dateKey || ''
  });

  if (!res || !res.ok) {
    body.innerHTML = `<div style="padding:18px;color:#fca5a5;">${esc((res && res.error) || 'Unable to load detailed report ledger')}</div>`;
    return;
  }

  title.textContent = `📒 ${ar ? (res.title_ar || res.title_en) : (res.title_en || res.title_ar)}`;
  const csvUrl = `/handlers/erp_api.php?action=export_report_schedule_ledger_csv&schedule=${encodeURIComponent(res.schedule || schedule)}&month=${encodeURIComponent(res.month || month)}&branch=${encodeURIComponent(branch || 'ALL')}&row_key=${encodeURIComponent(rowKey || '')}&date=${encodeURIComponent(dateKey || '')}`;
  const kpis = res.kpis || [];
  const vouchers = res.vouchers_drilldown || [];
  const expenses = res.expenses_drilldown || [];

  // Primary schedule breakdown table depending on schedule type
  let primaryHtml = '';

  if ((res.primary_rows || []).length) {
    primaryHtml += `
      <div class="card" style="margin-bottom:12px;padding:10px;">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:8px;">
          <h4 style="font-size:13px;color:var(--cyan);margin:0;">⚖️ ${ar ? 'بنود قائمة الأرباح والخسائر (اضغط على أي بند لتصفية حركاته التفصيلية)' : 'Audited P&L Ledger Lines (Click Any Row to Filter Underlying Vouchers/Expenses)'} (${res.primary_rows.length})</h4>
          ${(rowKey && rowKey !== 'ALL') ? `<button type="button" class="btn" style="padding:4px 9px;font-size:11px;" onclick="openReportScheduleLedgerModal('pnl', '${esc(res.month)}', '${esc(branch || 'ALL')}', 'ALL', '')">🔄 ${ar ? 'عرض كل بنود القائمة' : 'Show All P&L Lines'}</button>` : ''}
        </div>
        <div class="res-sheet-wrap" style="max-height:280px;">
          <table class="res-sheet-table" style="min-width:780px;">
            <thead><tr><th>Branch</th><th>Type</th><th>Arabic Line (شيت ACC)</th><th>English Line</th><th>Cost / Rev Group</th><th class="grp-bal">Amount (EGP)</th></tr></thead>
            <tbody>
              ${res.primary_rows.map((r) => `
                <tr class="clickable-report-row" onclick="openReportScheduleLedgerModal('pnl', '${esc(res.month)}', '${esc(r.branch_code)}', '${esc(String(r.id))}', '')">
                  <td class="c-center"><span class="pill">${esc(r.branch_code)}</span></td>
                  <td class="c-center">${esc(r.section_type)}</td>
                  <td><b style="color:var(--cyan);text-decoration:underline;">${esc(r.line_name_ar)}</b> ${r.is_interbranch ? '<span class="pill">Interbranch</span>' : ''}</td>
                  <td>${esc(r.line_name_en)}</td>
                  <td class="c-center"><code>${esc(r.group_code || '—')}</code></td>
                  <td class="c-num ${String(r.section_type).includes('EXP') ? 'neg' : 'pos'}"><b>${fmt(r.amount_egp)} EGP</b></td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
      </div>
    `;
  }

  if ((res.daily_rev_rows || []).length) {
    primaryHtml += `
      <div class="card" style="margin-bottom:12px;padding:10px;">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:8px;">
          <h4 style="font-size:13px;color:#6ee7b7;margin:0;">💵 ${ar ? 'تفصيل الإيراد اليومي بالعملات والفيزا (سيرين + السقالة) — اضغط أي يوم لعرض فوتشراته' : 'Daily Multi-Currency Cash & VISA Breakdown (Cyrene + Travco Jetty) — Click Any Date'} (${res.daily_rev_rows.length})</h4>
          ${res.focus_date ? `<button type="button" class="btn" style="padding:4px 9px;font-size:11px;" onclick="openReportScheduleLedgerModal('schedule_1_daily_rev', '${esc(res.month)}', 'ALL', 'ALL', '')">📅 ${ar ? 'عرض كل أيام الشهر' : 'Show Full Month'}</button>` : ''}
        </div>
        <div class="res-sheet-wrap" style="max-height:280px;">
          <table class="res-sheet-table" style="min-width:980px;">
            <thead>
              <tr>
                <th>Date</th>
                <th>Cyr LE</th><th>Cyr $</th><th>Cyr €</th><th>Cyr £</th><th>Cyr VISA</th><th class="grp-inc">Cyrene Total</th>
                <th>Jetty LE</th><th>Jetty $</th><th>Jetty €</th><th>Jetty £</th><th>Jetty VISA</th><th class="grp-inc">Jetty Total</th>
                <th class="grp-bal">Combined Cash EGP</th>
              </tr>
            </thead>
            <tbody>
              ${res.daily_rev_rows.map((d) => `
                <tr class="clickable-report-row" onclick="openReportScheduleLedgerModal('schedule_1_daily_rev', '${esc(res.month)}', 'ALL', '', '${esc(d.rev_date)}')">
                  <td class="c-center"><b style="color:var(--cyan);text-decoration:underline;">${esc(d.rev_date)}</b></td>
                  <td class="c-num">${fmt(d.cyrene_le)}</td><td class="c-num">${fmt(d.cyrene_usd)}</td><td class="c-num">${fmt(d.cyrene_eur)}</td><td class="c-num">${fmt(d.cyrene_gbp)}</td><td class="c-num">${fmt(d.cyrene_visa)}</td>
                  <td class="c-num" style="font-weight:800;color:#7dd3fc;">${fmt(d.cyrene_total_egp)}</td>
                  <td class="c-num">${fmt(d.jetty_le)}</td><td class="c-num">${fmt(d.jetty_usd)}</td><td class="c-num">${fmt(d.jetty_eur)}</td><td class="c-num">${fmt(d.jetty_gbp)}</td><td class="c-num">${fmt(d.jetty_visa)}</td>
                  <td class="c-num" style="font-weight:800;color:#fde68a;">${fmt(d.jetty_total_egp)}</td>
                  <td class="c-num pos" style="font-weight:900;">${fmt(d.combined_total_egp)} EGP</td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
      </div>
    `;
  }

  if ((res.commissions_rows || []).length) {
    const cScope = 'rep_comm_' + (res.rep_filter || 'ALL');
    const cGroups = groupRowsByDate(res.commissions_rows, 'tx_date');
    primaryHtml += `
      <div class="card" style="margin-bottom:12px;padding:10px;">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:8px;">
          <h4 style="font-size:13px;color:#34d399;margin:0;">🏆 ${ar ? 'دفتر قيود عمولات مندوبي المبيعات والتسويق التفصيلي' : 'Itemized Marketing & Sales Reps Commission Ledger Entries'} (${res.commissions_rows.length})</h4>
          <div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;">
            ${(res.rep_filter && res.rep_filter !== 'ALL') ? `<button type="button" class="btn" style="padding:4px 9px;font-size:11px;" onclick="openReportScheduleLedgerModal('schedule_2_seller_comm', '${esc(res.month)}', 'ALL', 'ALL', '')">👥 ${ar ? 'عرض كل المندوبين' : 'Show All Reps'}</button>` : ''}
            ${renderUniversalDateControlsHtml(cScope, cGroups, ar)}
          </div>
        </div>
        <div class="res-sheet-wrap" style="max-height:300px;">
          <table class="res-sheet-table" style="min-width:940px;">
            <thead><tr><th>Date</th><th>Vou</th><th>Rep</th><th>Branch</th><th>Guest / Product</th><th>PAX</th><th>Mode</th><th>Gross Sales</th><th>Supplier Cost</th><th class="grp-bal">Commission EGP</th></tr></thead>
            <tbody>
              ${cGroups.map((grp) => {
                const isHidden = isUniversalSheetDateCollapsed(cScope, grp.date);
                const dComm = grp.rows.reduce((s, x) => s + Number(x.commission_egp || 0), 0);
                const rightInfo = `<b>${fmt(grp.rows.length)}</b> ${ar ? 'حركة عمولة' : 'Entries'} • Comm: <b>${fmt(dComm)} EGP</b>`;
                return renderUniversalDateBannerTrHtml(cScope, grp.date, grp.rows.length, rightInfo, 10, ar)
                  + grp.rows.map((cr) => `
                    <tr data-u-day-row="${esc(cScope)}:${esc(grp.date)}" style="${isHidden ? 'display:none;' : ''}" class="clickable-report-row" onclick="openReportScheduleLedgerModal('schedule_2_seller_comm', '${esc(res.month)}', '${esc(cr.branch_code || 'CYRENE')}', '${esc(cr.rep_scope)}', '')">
                      <td class="c-center">${esc(cr.tx_date)}</td>
                      <td style="font-weight:900;color:var(--cyan);">${esc(cr.voucher_no)}</td>
                      <td><b>${esc(cr.rep_scope)}</b></td>
                      <td class="c-center"><span class="pill">${esc(cr.branch_code || 'CYRENE')}</span></td>
                      <td>${esc(cr.product_name || '—')} <span style="color:var(--muted);">(${esc(cr.guest_name || '—')})</span></td>
                      <td class="c-center">${fmt(cr.pax)}</td>
                      <td class="c-center"><span class="pill">${esc(cr.commission_type)}</span></td>
                      <td class="c-num">${fmt(cr.gross_amount_egp)}</td>
                      <td class="c-num">${fmt(cr.supplier_cost_egp)}</td>
                      <td class="c-num pos"><b>${fmt(cr.commission_egp)} EGP</b></td>
                    </tr>
                  `).join('');
              }).join('')}
            </tbody>
          </table>
        </div>
      </div>
    `;
  }

  if ((res.cashbox_rows || []).length) {
    primaryHtml += `
      <div class="card" style="margin-bottom:12px;padding:10px;">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:8px;">
          <h4 style="font-size:13px;color:#fde68a;margin:0;">🔐 ${ar ? 'دفتر حركة الخزينة اليومية بالعملات (وارد / منصرف / رصيد)' : 'Daily Multi-Currency Treasury Cashbox Inflows, Outflows & Running Balances'} (${res.cashbox_rows.length})</h4>
          ${res.focus_date ? `<button type="button" class="btn" style="padding:4px 9px;font-size:11px;" onclick="openReportScheduleLedgerModal('schedule_6_cashbox', '${esc(res.month)}', 'ALL', 'ALL', '')">📅 ${ar ? 'عرض كل أيام الشهر' : 'Show Full Month'}</button>` : ''}
        </div>
        <div class="res-sheet-wrap" style="max-height:260px;">
          <table class="res-sheet-table" style="min-width:980px;">
            <thead>
              <tr>
                <th>Date</th>
                <th class="grp-inc">In LE</th><th class="grp-inc">In $</th><th class="grp-inc">In €</th><th class="grp-inc">In £</th><th class="grp-inc">In VISA</th>
                <th class="grp-exp">Out LE</th><th class="grp-exp">Out $</th><th class="grp-exp">Out €</th><th class="grp-exp">Out £</th>
                <th class="grp-bal">Bal LE</th><th class="grp-bal">Bal $</th><th class="grp-bal">Bal €</th><th class="grp-bal">Bal £</th>
              </tr>
            </thead>
            <tbody>
              ${res.cashbox_rows.map((c) => `
                <tr class="clickable-report-row" onclick="openReportScheduleLedgerModal('schedule_6_cashbox', '${esc(res.month)}', 'ALL', '', '${esc(c.tx_date)}')">
                  <td class="c-center"><b style="color:var(--cyan);text-decoration:underline;">${esc(c.tx_date)}</b></td>
                  <td class="c-num pos">${fmt(c.inc_le)}</td><td class="c-num pos">${fmt(c.inc_usd)}</td><td class="c-num pos">${fmt(c.inc_eur)}</td><td class="c-num pos">${fmt(c.inc_gbp)}</td><td class="c-num" style="color:var(--cyan);">${fmt(c.inc_visa)}</td>
                  <td class="c-num neg">${fmt(c.exp_le)}</td><td class="c-num neg">${fmt(c.exp_usd)}</td><td class="c-num neg">${fmt(c.exp_eur)}</td><td class="c-num neg">${fmt(c.exp_gbp)}</td>
                  <td class="c-num" style="font-weight:900;">${fmt(c.bal_le)}</td><td class="c-num">${fmt(c.bal_usd)}</td><td class="c-num">${fmt(c.bal_eur)}</td><td class="c-num">${fmt(c.bal_gbp)}</td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
      </div>
    `;
  }

  if ((res.bank_rows || []).length) {
    primaryHtml += `
      <div class="card" style="margin-bottom:12px;padding:10px;">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:8px;">
          <h4 style="font-size:13px;color:#34d399;margin:0;">🏦 ${ar ? 'دفتر الحسابات البنكية المؤمنة (****) والأرصدة بالعملات' : 'Corporate Masked Bank Accounts (****) & Multi-Currency Balances'} (${res.bank_rows.length})</h4>
          ${(res.bank_filter && res.bank_filter !== 'ALL') ? `<button type="button" class="btn" style="padding:4px 9px;font-size:11px;" onclick="openReportScheduleLedgerModal('schedule_14_banks', '${esc(res.month)}', 'ALL', 'ALL', '')">🏦 ${ar ? 'عرض البنوك الثلاثة' : 'Show All 3 Banks'}</button>` : ''}
        </div>
        <div class="res-sheet-wrap" style="margin-bottom:10px;">
          <table class="res-sheet-table" style="min-width:780px;">
            <thead><tr><th>Bank</th><th>Masked Account</th><th>Scope</th><th>EGP</th><th>USD ($)</th><th>EUR (€)</th><th>GBP (£)</th><th class="grp-bal">Total EGP Equiv</th></tr></thead>
            <tbody>
              ${res.bank_rows.map((b) => `
                <tr>
                  <td><b>${esc(ar ? (b.bank_name_ar || b.bank_name_en) : b.bank_name_en)}</b></td>
                  <td class="c-center"><code>${esc(b.account_masked || '****')}</code></td>
                  <td class="c-center"><span class="pill">${Number(b.is_operating_bank || 0) === 1 ? 'Operating' : 'Treasury'}</span></td>
                  <td class="c-num">${fmt(b.bal_egp, 2)}</td>
                  <td class="c-num">$${fmt(b.bal_usd, 2)}</td>
                  <td class="c-num">€${fmt(b.bal_eur, 2)}</td>
                  <td class="c-num">£${fmt(b.bal_gbp, 2)}</td>
                  <td class="c-num pos"><b>${fmt(b.total_egp_equiv, 2)} EGP</b></td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
        ${(res.visa_pos_settlements || []).length ? `
          <h5 style="font-size:12px;color:#7dd3fc;margin:8px 0 6px 0;">💳 ${ar ? 'تدفقات ماكينات الفيزا اليومية للبنوك التشغيلية خلال الشهر (VISA POS Stream)' : 'Daily VISA POS Card Settlements into Operating Corporate Banks'} (${res.visa_pos_settlements.length})</h5>
          <div class="res-sheet-wrap" style="max-height:210px;">
            <table class="res-sheet-table" style="min-width:620px;">
              <thead><tr><th>Date</th><th>Cyrene VISA POS</th><th>Travco Jetty VISA POS</th><th class="grp-bal">Combined Daily VISA (EGP)</th></tr></thead>
              <tbody>
                ${res.visa_pos_settlements.map((vp) => `
                  <tr class="clickable-report-row" onclick="openReportScheduleLedgerModal('schedule_1_daily_rev', '${esc(res.month)}', 'ALL', '', '${esc(vp.rev_date)}')">
                    <td class="c-center"><b style="color:var(--cyan);text-decoration:underline;">${esc(vp.rev_date)}</b></td>
                    <td class="c-num">${fmt(vp.cyrene_visa)}</td>
                    <td class="c-num">${fmt(vp.jetty_visa)}</td>
                    <td class="c-num pos"><b>${fmt(vp.total_visa_egp)} EGP</b></td>
                  </tr>
                `).join('')}
              </tbody>
            </table>
          </div>
        ` : ''}
      </div>
    `;
  }

  if ((res.charter_rows || []).length || (res.supermarket_rows || []).length) {
    const chScope = 'rep_charters_' + (res.month || '2026-10');
    const chGroups = groupRowsByDate(res.charter_rows || [], 'trip_date');
    primaryHtml += `
      <div class="card" style="margin-bottom:12px;padding:10px;">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:8px;">
          <h4 style="font-size:13px;color:#7dd3fc;margin:0;">🛥️ ${ar ? 'تفاصيل إيجارات المراكب الخارجية والداخلية (Charters IN / OUT)' : 'Boat Charters IN / OUT Ledger'} (${(res.charter_rows || []).length})</h4>
          ${renderUniversalDateControlsHtml(chScope, chGroups, ar)}
        </div>
        <div class="res-sheet-wrap" style="max-height:250px;">
          <table class="res-sheet-table" style="min-width:780px;">
            <thead><tr><th>Dir</th><th>Date</th><th>Boat</th><th>Counterparty</th><th>PAX</th><th>Total EGP</th><th>Paid / Collected</th><th>Remaining</th></tr></thead>
            <tbody>
              ${chGroups.map((grp) => {
                const isHidden = isUniversalSheetDateCollapsed(chScope, grp.date);
                return renderUniversalDateBannerTrHtml(chScope, grp.date, grp.rows.length, `<b>${fmt(grp.rows.length)}</b> Charters`, 8, ar)
                  + grp.rows.map((c) => `
                    <tr data-u-day-row="${esc(chScope)}:${esc(grp.date)}" style="${isHidden ? 'display:none;' : ''}">
                      <td class="c-center"><span class="pill">${esc(c.direction)}</span></td>
                      <td class="c-center">${esc(c.trip_date)}</td>
                      <td><b>${esc(c.boat_name)}</b></td>
                      <td>${esc(c.counterparty_name)}</td>
                      <td class="c-center">${fmt(Number(c.adults || 0) + Number(c.children || 0))}</td>
                      <td class="c-num">${fmt(c.total_egp)}</td>
                      <td class="c-num pos">${fmt(c.paid_or_collected_egp)}</td>
                      <td class="c-num neg"><b>${fmt(c.remaining_egp)}</b></td>
                    </tr>
                  `).join('');
              }).join('')}
            </tbody>
          </table>
        </div>
      </div>
    `;
  }

  if ((res.open_balance_rows || []).length) {
    primaryHtml += `
      <div class="card" style="margin-bottom:12px;padding:10px;">
        <h4 style="font-size:13px;color:#d8b4fe;margin:0 0 8px 0;">📊 ${ar ? 'تفاصيل الأرصدة المفتوحة لعملاء الشركات B2B (AR) والموردين (AP) — اضغط لفتح الفاتورة أو الكشف' : 'Open Receivables (B2B AR) & Payables (Suppliers AP) — Click Any Row for Invoice / Statement'} (${res.open_balance_rows.length})</h4>
        <div class="res-sheet-wrap" style="max-height:300px;">
          <table class="res-sheet-table" style="min-width:760px;">
            <thead><tr><th>Side</th><th>Code</th><th>Party Name (AR)</th><th>Party Name (EN)</th><th class="grp-bal">Open Balance (EGP)</th><th>Action</th></tr></thead>
            <tbody>
              ${res.open_balance_rows.map((o) => {
                const pc = String(o.party_code || '');
                const isAr = String(o.side || '').toUpperCase().includes('RECEIVABLE') && pc.startsWith('AR_');
                const isAp = String(o.side || '').toUpperCase().includes('PAYABLE') && pc.startsWith('AP_');
                return `
                  <tr class="clickable-report-row" onclick="${isAr ? `openB2bClientInvoiceModal('${esc(pc)}', 'ALL')` : (isAp ? `openSupplierInvoiceModal('${esc(pc)}', 'ALL')` : '')}">
                    <td class="c-center"><span class="pill">${esc(o.side)}</span></td>
                    <td class="c-center"><code>${esc(pc || '—')}</code></td>
                    <td><b>${esc(o.party_name_ar)}</b></td>
                    <td>${esc(o.party_name_en)}</td>
                    <td class="c-num ${isAr ? 'pos' : 'neg'}"><b>${fmt(o.amount_egp)} EGP</b></td>
                    <td class="c-center">
                      ${isAr ? `<span class="ledger-open-hint">🏢 ${ar ? 'فاتورة تحصيل B2B' : 'B2B AR Invoice'}</span>` : (isAp ? `<span class="ledger-open-hint">🧾 ${ar ? 'فاتورة مورد' : 'Supplier Invoice'}</span>` : '—')}
                    </td>
                  </tr>
                `;
              }).join('')}
            </tbody>
          </table>
        </div>
      </div>
    `;
  }

  // Underlying Reservations Vouchers Drilldown with Per-Date Collapse / Expand
  let vouchersHtml = '';
  if (vouchers.length) {
    const vScope = 'rep_vou_' + (res.schedule || 'sc');
    const vGroups = groupRowsByDate(vouchers, 'trip_date');
    vouchersHtml = `
      <div class="card" style="margin-bottom:12px;padding:10px;">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:8px;">
          <h4 style="font-size:13px;color:#6ee7b7;margin:0;">🎫 ${ar ? 'الفوتشرات والحجوزات التفصيلية المرتبطة بالتقرير (مجمعة بالتاريخ)' : 'Underlying Executed Reservation Vouchers (Grouped by Date)'} (${vouchers.length})</h4>
          ${renderUniversalDateControlsHtml(vScope, vGroups, ar)}
        </div>
        <div class="res-sheet-wrap" style="max-height:340px;">
          <table class="res-sheet-table" style="min-width:920px;">
            <thead><tr><th>Date</th><th>Vou</th><th>Hotel</th><th>Trip</th><th>Guest</th><th>PAX</th><th>Executor</th><th>Sales</th><th class="grp-bal">Amount (EGP)</th></tr></thead>
            <tbody>
              ${vGroups.map((grp) => {
                const isHidden = isUniversalSheetDateCollapsed(vScope, grp.date);
                const dPax = grp.rows.reduce((s, x) => s + Number(x.total_pax || 0), 0);
                const dAmt = grp.rows.reduce((s, x) => s + Number(x.amount_egp || 0), 0);
                const rightInfo = `<b>${fmt(grp.rows.length)}</b> ${ar ? 'حجز' : 'Vouchers'} • <b>${fmt(dPax)}</b> PAX • Σ <b>${fmt(dAmt)} EGP</b>`;
                return renderUniversalDateBannerTrHtml(vScope, grp.date, grp.rows.length, rightInfo, 9, ar)
                  + grp.rows.map((v) => `
                    <tr data-u-day-row="${esc(vScope)}:${esc(grp.date)}" style="${isHidden ? 'display:none;' : ''}">
                      <td class="c-center"><b>${esc(v.trip_date)}</b></td>
                      <td style="font-weight:900;color:var(--cyan);">${esc(v.voucher_no)}</td>
                      <td>${esc(v.hotel_name || '—')}</td>
                      <td><b>${esc(v.trip_name || '—')}</b></td>
                      <td>${esc(v.divers_names || '—')}</td>
                      <td class="c-center"><b>${fmt(v.total_pax)}</b></td>
                      <td class="c-center">${esc(v.executor || '—')}</td>
                      <td class="c-center">${esc(v.sales_rep || '—')}</td>
                      <td class="c-num pos"><b>${fmt(v.amount_egp)} EGP</b></td>
                    </tr>
                  `).join('');
              }).join('')}
            </tbody>
          </table>
        </div>
      </div>
    `;
  }

  // Underlying Expense Vouchers Drilldown with Per-Date Collapse / Expand
  let expensesHtml = '';
  if (expenses.length) {
    const eScope = 'rep_exp_' + (res.schedule || 'sc');
    const eGroups = groupRowsByDate(expenses, 'exp_date');
    expensesHtml = `
      <div class="card" style="margin-bottom:12px;padding:10px;">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:8px;">
          <h4 style="font-size:13px;color:#fda4af;margin:0;">🧾 ${ar ? 'أذون الصرف والمصروفات اليومية المرتبطة بالتقرير (مجمعة بالتاريخ)' : 'Underlying Daily Expense Vouchers Grouped by Date (اذن صرف)'} (${expenses.length})</h4>
          ${renderUniversalDateControlsHtml(eScope, eGroups, ar)}
        </div>
        <div class="res-sheet-wrap" style="max-height:320px;">
          <table class="res-sheet-table" style="min-width:860px;">
            <thead><tr><th>Date</th><th>Slip #</th><th>Description (البيان)</th><th>Cost Center</th><th>LE</th><th>USD</th><th>EUR</th><th>GBP</th><th class="grp-exp">Total EGP</th></tr></thead>
            <tbody>
              ${eGroups.map((grp) => {
                const isHidden = isUniversalSheetDateCollapsed(eScope, grp.date);
                const dTot = grp.rows.reduce((s, x) => s + Number(x.total_egp || 0), 0);
                const rightInfo = `<b>${fmt(grp.rows.length)}</b> ${ar ? 'إذن صرف' : 'Slips'} • Σ <b>${fmt(dTot)} EGP</b>`;
                return renderUniversalDateBannerTrHtml(eScope, grp.date, grp.rows.length, rightInfo, 9, ar)
                  + grp.rows.map((e) => `
                    <tr data-u-day-row="${esc(eScope)}:${esc(grp.date)}" style="${isHidden ? 'display:none;' : ''}">
                      <td class="c-center"><b>${esc(e.exp_date)}</b></td>
                      <td class="c-center" style="font-weight:900;color:#fde68a;">#${esc(e.voucher_seq || '—')}</td>
                      <td><b>${esc(e.description)}</b></td>
                      <td class="c-center"><span class="pill">${esc(e.cost_center || 'OPEX')}</span></td>
                      <td class="c-num">${fmt(e.amount_le)}</td>
                      <td class="c-num">${fmt(e.amount_usd)}</td>
                      <td class="c-num">${fmt(e.amount_eur)}</td>
                      <td class="c-num">${fmt(e.amount_gbp)}</td>
                      <td class="c-num neg"><b>${fmt(e.total_egp)} EGP</b></td>
                    </tr>
                  `).join('');
              }).join('')}
            </tbody>
          </table>
        </div>
      </div>
    `;
  }

  body.innerHTML = `
    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;justify-content:space-between;margin-bottom:12px;padding:10px 12px;border-radius:10px;background:rgba(4,16,30,0.7);border:1px solid var(--border);">
      <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
        <span class="pill" style="border-color:var(--cyan);color:var(--cyan);font-weight:900;">📅 ${esc(res.month || month)}</span>
        ${res.linked_b2b_client_code ? `
          <button type="button" class="btn btn-emerald" style="font-weight:900;" onclick="openB2bClientInvoiceModal('${esc(res.linked_b2b_client_code)}', 'ALL')">
            🏢💰 ${ar ? `فتح فاتورة مطالبة وتحصيل العميل التجاري B2B (${res.linked_b2b_client_code})` : `Open B2B Client Receivable Invoice (${res.linked_b2b_client_code})`}
          </button>
          <button type="button" class="btn btn-amber" onclick="document.getElementById('v314ReportModal').style.display='none';openEntityDossier('CLIENT_AR', '${esc(res.linked_b2b_client_code)}');">
            📒 ${ar ? 'كشف حساب الشركة 360°' : '360° B2B Statement'}
          </button>
        ` : ''}
        ${res.linked_seller_username ? `
          <button type="button" class="btn btn-amber" style="font-weight:900;" onclick="document.getElementById('v314ReportModal').style.display='none';openEntityDossier('SALES_REP', '${esc(res.linked_seller_username)}');">
            📒 ${ar ? `فتح الملف المالي والعمولات للمندوب (${res.linked_seller_username})` : `Open 360° Sales Rep Statement (${res.linked_seller_username})`}
          </button>
        ` : ''}
        ${res.focus_date ? `
          <button type="button" class="btn btn-primary" onclick="document.getElementById('v314ReportModal').style.display='none';STATE.activeTab='vouchers_ops';STATE.resSubView='sheet';reloadReservationsSheet({horizon:'day_sheet', date:'${esc(res.focus_date)}', page:1});">
            📋 ${ar ? `فتح شيت حجوزات يوم ${res.focus_date}` : `Open ${res.focus_date} Reservation Sheet`}
          </button>
        ` : ''}
      </div>
      <a class="btn btn-emerald" href="${esc(csvUrl)}">📥 ${ar ? 'تصدير الدفتر التفصيلي CSV' : 'Export Detailed Ledger CSV'}</a>
    </div>

    ${kpis.length ? `
      <div class="grid grid-kpi" style="margin-bottom:12px;">
        ${kpis.map((kp) => `
          <div class="card">
            <div class="kpi-label">${esc(ar ? (kp.label_ar || kp.label_en) : kp.label_en)}</div>
            <div class="kpi-val" style="color:var(--cyan);font-size:19px;">
              ${kp.value_egp !== undefined ? `${fmt(kp.value_egp)} <span style="font-size:11px;color:var(--muted);">EGP</span>` : (kp.count !== undefined ? fmt(kp.count) : esc(kp.text || '—'))}
            </div>
          </div>
        `).join('')}
      </div>
    ` : ''}

    ${primaryHtml}
    ${vouchersHtml}
    ${expensesHtml}
  `;
}

boot();
</script>
</body>
</html>
