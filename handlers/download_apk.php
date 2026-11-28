<?php
/**
 * Sea College Dive Club — Signed Android APK Download Endpoint (`/downloads/sea-college-erp.apk`)
 * Serves `assets/erp/downloads/sea-college-erp.apk` with proper Android package-archive headers.
 */
declare(strict_types=1);

$apkPath = dirname(__DIR__) . '/assets/erp/downloads/sea-college-erp.apk';
if (!is_file($apkPath)) {
    http_response_code(404);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'APK binary not found']);
    exit;
}

$size = (int) filesize($apkPath);
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Content-Type: application/vnd.android.package-archive');
header('Content-Disposition: attachment; filename="SeaCollege-ERP-v3.8.apk"');
header('Content-Length: ' . $size);
header('X-Content-Type-Options: nosniff');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') {
    exit;
}

readfile($apkPath);
exit;
