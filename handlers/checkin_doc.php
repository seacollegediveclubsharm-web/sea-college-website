<?php
/**
 * GET /v/<32-hex-token> -> /handlers/checkin_doc.php?t=<32-hex-token>
 * Secure, unguessable 128-bit tokenized document viewer for diver Passport & Diving License
 * attachments sent to Eng. Sayed on WhatsApp (+20 11 14567886) and Coastguard Operations.
 */
declare(strict_types=1);

define('SC_NO_SESSION', true);
require_once dirname(__DIR__) . '/config/site_config.php';

@header_remove('X-Powered-By');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: SAMEORIGIN');
header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; frame-ancestors 'self'; sandbox");

$token = strtolower(trim((string) ($_GET['t'] ?? '')));
if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Document not found.');
}

$docsDir  = LEADS_STORAGE_DIR . '/checkin_docs';
$metaPath = $docsDir . '/' . $token . '.meta.json';
if (!is_file($metaPath)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Document not found or expired.');
}

$meta = json_decode((string) @file_get_contents($metaPath), true);
if (!is_array($meta)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Invalid document metadata.');
}

$expiresAt = (int) ($meta['expires_at'] ?? 0);
if ($expiresAt > 0 && time() > $expiresAt) {
    http_response_code(410);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Document link has expired.');
}

$allowedMimes = [
    'image/jpeg'      => 'jpg',
    'image/png'       => 'png',
    'image/webp'      => 'webp',
    'application/pdf' => 'pdf',
];
$mime = (string) ($meta['mime'] ?? '');
$ext  = (string) ($meta['ext'] ?? '');
if (!isset($allowedMimes[$mime]) || $allowedMimes[$mime] !== $ext) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Unsupported document format.');
}

$binPath = $docsDir . '/' . $token . '.' . $ext;
if (!is_file($binPath)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Document file missing.');
}

$kindSlug  = preg_replace('/[^a-z0-9\-]/', '', strtolower((string) ($meta['kind'] ?? 'doc'))) ?: 'doc';
$guestSlug = preg_replace('/[^a-z0-9\-]+/', '-', strtolower((string) ($meta['guest_name'] ?? 'guest'))) ?: 'guest';
$guestSlug = trim($guestSlug, '-') ?: 'guest';
$safeFilename = 'sea-college-' . $kindSlug . '-' . substr($guestSlug, 0, 32) . '.' . $ext;

$size = (int) filesize($binPath);
header('Content-Type: ' . $mime);
header('Content-Length: ' . $size);
header('Cache-Control: private, max-age=3600');
header('Content-Disposition: inline; filename="' . $safeFilename . '"');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'HEAD') {
    exit;
}

readfile($binPath);
exit;
