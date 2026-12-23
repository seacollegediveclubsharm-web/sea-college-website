<?php
/**
 * Shared lead-processing library for /handlers/*.
 * Validation, storage (CSV outside public reach), email (SMTP or mail()),
 * CRM webhook and Meta Conversions API (server-side, consent-aware).
 */
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/csv_safety.php';
require_once __DIR__ . '/eng_sayed_wa_confirm.php';

function is_ajax(): bool
{
    return (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest')
        || str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
}

/** Sanitize redirect targets to same-origin relative paths only (prevents Open Redirect attacks). */
function safe_redirect_target(string $target, string $default = '/'): string
{
    $target = trim($target, " \t");
    if ($target === '' || preg_match('/[\x00-\x1f\x7f\\\\@]/', $target)) {
        return $default;
    }
    if ($target[0] === '/') {
        return (!str_starts_with($target, '//') && !str_starts_with($target, '/\\')) ? $target : $default;
    }
    if (preg_match('#^https?://([^/?\#]+)(/[^?\#]*)?(?:\?([^\#]*))?(?:\#.*)?$#i', $target, $m)) {
        $host = sc_parse_http_authority_host($m[1]);
        $allowed = sc_allowed_origin_hosts();
        if ($host !== null && $allowed !== [] && in_array($host, $allowed, true)) {
            $path = ($m[2] ?? '') !== '' ? $m[2] : '/';
            if ($path[0] !== '/' || str_starts_with($path, '//') || str_starts_with($path, '/\\')) {
                return $default;
            }
            $query = $m[3] ?? '';
            return $path . ($query !== '' ? '?' . $query : '');
        }
    }
    return $default;
}

/** Finish request: JSON for fetch(), redirect for classic form posts. */
function respond(bool $ok, array $data = [], string $fallback = '/'): never
{
    $safeFallback = safe_redirect_target($fallback, '/');
    if (isset($data['redirect'])) {
        $data['redirect'] = safe_redirect_target((string) $data['redirect'], $safeFallback);
    }
    if (is_ajax()) {
        http_response_code($ok ? 200 : (int) ($data['status'] ?? 422));
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode(['ok' => $ok] + $data, JSON_UNESCAPED_UNICODE);
        exit;
    }
    if (!$ok) {
        $_SESSION['form_error'] = $data['message'] ?? t('form_error_generic');
        $_SESSION['form_old'] = array_map(static fn($v) => is_string($v) ? substr($v, 0, 500) : '', $_POST);
        unset($_SESSION['form_old']['csrf_token']);
    }
    header('Location: ' . ($data['redirect'] ?? $safeFallback), true, 303);
    exit;
}

/** Per-IP file-backed rate limiter so cookie-less bots cannot flood POST handlers. */
function sc_ip_rate_limit_exceeded(int $minIntervalSec = RATE_LIMIT_SECONDS, int $maxPerHour = 25, string $bucket = 'lead', bool $consume = true): bool
{
    $ip = '';
    foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP', 'REMOTE_ADDR'] as $hdr) {
        $cand = isset($_SERVER[$hdr]) && is_string($_SERVER[$hdr]) ? trim($_SERVER[$hdr]) : '';
        if ($cand !== '') {
            $ip = $cand;
            break;
        }
    }
    if ($ip === '') {
        $ip = '0.0.0.0';
    }
    if (in_array($ip, ['127.0.0.1', '::1', '0.0.0.0'], true)) {
        return false;
    }
    $ipHash = substr(hash_hmac('sha256', $bucket . ':' . $ip, sc_app_secret()), 0, 24);
    $file = LEADS_STORAGE_DIR . '/.ratelimit_ip.json';
    $now = microtime(true);
    $minGap = (float) max(1, min($minIntervalSec, 8));
    if (!$consume) {
        if (!is_file($file)) {
            return false;
        }
        $fh = @fopen($file, 'rb');
        if ($fh === false) {
            return false;
        }
        flock($fh, LOCK_SH);
        $raw = stream_get_contents($fh);
        flock($fh, LOCK_UN);
        fclose($fh);
        $dec = (is_string($raw) && $raw !== '') ? json_decode($raw, true) : null;
        $map = is_array($dec) ? $dec : [];
        $rec = (isset($map[$ipHash]) && is_array($map[$ipHash])) ? $map[$ipHash] : ['last' => 0.0, 'count' => 0, 'window' => $now];
        if (($now - (float) ($rec['window'] ?? 0)) > 3600.0) {
            $rec = ['last' => 0.0, 'count' => 0, 'window' => $now];
        }
        return (($now - (float) ($rec['last'] ?? 0)) < $minGap) || ((int) ($rec['count'] ?? 0) >= $maxPerHour);
    }
    $fh = @fopen($file, 'c+');
    if ($fh === false) {
        return false;
    }
    flock($fh, LOCK_EX);
    $raw = stream_get_contents($fh);
    $dec = (is_string($raw) && $raw !== '') ? json_decode($raw, true) : null;
    $map = is_array($dec) ? $dec : [];
    foreach ($map as $k => $entry) {
        if (!is_array($entry) || ($now - (float) ($entry['last'] ?? 0)) > 3600.0) {
            unset($map[$k]);
        }
    }
    $rec = (isset($map[$ipHash]) && is_array($map[$ipHash])) ? $map[$ipHash] : ['last' => 0.0, 'count' => 0, 'window' => $now];
    if (($now - (float) ($rec['window'] ?? 0)) > 3600.0) {
        $rec = ['last' => 0.0, 'count' => 0, 'window' => $now];
    }
    $blocked = (($now - (float) ($rec['last'] ?? 0)) < $minGap) || ((int) ($rec['count'] ?? 0) >= $maxPerHour);
    if (!$blocked) {
        $rec['last'] = round($now, 4);
        $rec['window'] = round((float) ($rec['window'] ?? $now), 4);
        $rec['count'] = (int) ($rec['count'] ?? 0) + 1;
        $map[$ipHash] = $rec;
    }
    ftruncate($fh, 0);
    rewind($fh);
    fwrite($fh, (string) json_encode($map));
    flock($fh, LOCK_UN);
    fclose($fh);
    return $blocked;
}

/** Strictly validate an untrimmed HTTP authority (`host[:port]` or `[IPv6][:port]`) and return canonical host (`[ipv6]` or `host`), or null if malformed. */
function sc_parse_http_authority_host(string $rawAuthority): ?string
{
    if ($rawAuthority === '' || preg_match('/[\x00-\x20\x7f]/', $rawAuthority)) {
        return null;
    }
    if (str_contains($rawAuthority, '@')
        || str_contains($rawAuthority, '\\')
        || str_contains($rawAuthority, '/')
        || str_contains($rawAuthority, '?')
        || str_contains($rawAuthority, '#')
    ) {
        return null;
    }
    if ($rawAuthority[0] === '[') {
        if (!preg_match('/^\[([0-9a-fA-F:.]+)\](?::([1-9][0-9]{0,4}))?$/', $rawAuthority, $m)) {
            return null;
        }
        if (isset($m[2]) && $m[2] !== '') {
            $port = (int) $m[2];
            if ($port < 1 || $port > 65535) {
                return null;
            }
        }
        if (filter_var($m[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false) {
            return null;
        }
        $packed = @inet_pton($m[1]);
        $canonIp6 = is_string($packed) ? (string) inet_ntop($packed) : strtolower($m[1]);
        return '[' . strtolower($canonIp6) . ']';
    }
    if (!preg_match('/^([a-zA-Z0-9.-]+)(?::([1-9][0-9]{0,4}))?$/', $rawAuthority, $m)) {
        return null;
    }
    if (isset($m[2]) && $m[2] !== '') {
        $port = (int) $m[2];
        if ($port < 1 || $port > 65535) {
            return null;
        }
    }
    $host = strtolower($m[1]);
    if (strlen($host) > 253 || $host[0] === '.' || str_ends_with($host, '.') || str_contains($host, '..')) {
        return null;
    }
    $labels = explode('.', $host);
    $lastLabel = $labels[count($labels) - 1];
    if (preg_match('/^\d+$/', $lastLabel)) {
        return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false ? $host : null;
    }
    foreach ($labels as $lbl) {
        if (!preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/', $lbl)) {
            return null;
        }
    }
    return $host;
}

/** Return sanitized list of allowed same-origin hostnames (strictly rejects malformed HTTP_HOST headers such as double ports). */
function sc_allowed_origin_hosts(): array
{
    $hasHostHeader = array_key_exists('HTTP_HOST', $_SERVER);
    $rawReqHost = ($hasHostHeader && is_string($_SERVER['HTTP_HOST'])) ? $_SERVER['HTTP_HOST'] : null;
    if ($hasHostHeader && ($rawReqHost === null || (PHP_SAPI !== 'cli' && $rawReqHost === '') || ($rawReqHost !== '' && sc_parse_http_authority_host($rawReqHost) === null))) {
        return [];
    }
    $reqHost = ($rawReqHost !== null && $rawReqHost !== '') ? (sc_parse_http_authority_host($rawReqHost) ?? '') : '';
    $siteHost = preg_match('#^https?://([^/?\#]+)(?:[/?\#]|$)#i', SITE_URL, $sm)
        ? (sc_parse_http_authority_host($sm[1]) ?? '')
        : '';
    return array_values(array_unique(array_filter([
        $reqHost,
        'seacollegediveclub.com',
        'www.seacollegediveclub.com',
        $siteHost,
    ])));
}

/** Validate raw untrimmed HTTP_ORIGIN header against strict http(s) scheme, single-port/clean authority, and allowlisted host. */
function sc_is_valid_http_origin(string $rawOrigin): bool
{
    if ($rawOrigin === '' || preg_match('/[\x00-\x20\x7f]/', $rawOrigin)) {
        return false;
    }
    if (str_contains($rawOrigin, '@') || str_contains($rawOrigin, '\\') || str_contains($rawOrigin, '?') || str_contains($rawOrigin, '#')) {
        return false;
    }
    if (!preg_match('#^(https?)://([^/?\#]+)$#i', $rawOrigin, $origAuth)) {
        return false;
    }
    $host = sc_parse_http_authority_host($origAuth[2]);
    if ($host === null) {
        return false;
    }
    $allowed = sc_allowed_origin_hosts();
    return $allowed !== [] && in_array($host, $allowed, true);
}

/** Validate raw untrimmed HTTP_REFERER header against strict http(s) scheme, single-port/clean authority, and allowlisted host. */
function sc_is_valid_http_referer(string $rawReferer): bool
{
    if ($rawReferer === '' || preg_match('/[\x00-\x20\x7f]/', $rawReferer)) {
        return false;
    }
    if (!preg_match('#^(https?)://([^/?\#]+)(?:[/?\#]|$)#i', $rawReferer, $refAuth)) {
        return false;
    }
    $host = sc_parse_http_authority_host($refAuth[2]);
    if ($host === null) {
        return false;
    }
    $allowed = sc_allowed_origin_hosts();
    return $allowed !== [] && in_array($host, $allowed, true);
}

/** Validate HTTP_HOST authority and same-origin HTTP_ORIGIN / HTTP_REFERER on state-changing POST endpoints. */
function sc_has_valid_post_origin_and_host(): bool
{
    if (sc_allowed_origin_hosts() === []) {
        return false;
    }
    if (array_key_exists('HTTP_ORIGIN', $_SERVER)) {
        return is_string($_SERVER['HTTP_ORIGIN']) && sc_is_valid_http_origin($_SERVER['HTTP_ORIGIN']);
    }
    if (array_key_exists('HTTP_REFERER', $_SERVER)) {
        if (!is_string($_SERVER['HTTP_REFERER'])) {
            return false;
        }
        if ($_SERVER['HTTP_REFERER'] === '') {
            return PHP_SAPI === 'cli';
        }
        return sc_is_valid_http_referer($_SERVER['HTTP_REFERER']);
    }
    return true;
}

function require_post_and_csrf(string $bucket = 'lead'): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        http_response_code(405);
        header('Allow: POST');
        exit('Method Not Allowed');
    }
    if (!sc_has_valid_post_origin_and_host()) {
        if (is_ajax()) {
            respond(false, ['message' => t('form_error_csrf'), 'status' => 403], '/');
        }
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: no-store');
        exit(t('form_error_csrf'));
    }
    $rawCsrf = $_POST['csrf_token'] ?? null;
    if (!csrf_verify(is_string($rawCsrf) ? $rawCsrf : null)) {
        respond(false, ['message' => t('form_error_csrf'), 'status' => 419], $_SERVER['HTTP_REFERER'] ?? '/');
    }
    // Honeypot: bots fill hidden "website" field → pretend success, store nothing.
    if (!empty($_POST['website'])) {
        respond(true, ['redirect' => page_link('/thank-you')]);
    }
    $sessKey = ($bucket === 'lead') ? 'last_submit' : ('last_submit_' . $bucket);
    $last = (int) ($_SESSION[$sessKey] ?? 0);
    if (($last && (time() - $last) < RATE_LIMIT_SECONDS) || sc_ip_rate_limit_exceeded(RATE_LIMIT_SECONDS, 25, $bucket, false)) {
        respond(false, ['message' => t('form_error_rate'), 'status' => 429], $_SERVER['HTTP_REFERER'] ?? '/');
    }
}

/** Trim, strip control chars, cap length. */
function clean(mixed $v, int $max = 200): string
{
    $v = is_string($v) ? $v : '';
    $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $v) ?? '';
    return mb_substr(trim($v), 0, $max);
}

function clean_line(mixed $v, int $max = 200): string
{
    return str_replace(["\r", "\n"], ' ', clean($v, $max));
}

/**
 * Normalize & resolve raw seller token against SC_SELLERS_DIRECTORY (via sc_resolve_seller_public)
 * while preserving sanitized custom slugs for dynamic DB sellers in M3.
 *
 * @return array{seller:string, seller_username:string, sales_rep:string, seller_branch:string}
 */
function sc_resolve_seller_attribution(?string $raw): array
{
    $clean = trim((string) preg_replace('/[^a-zA-Z0-9._\- ]/', '', (string) $raw));
    $clean = substr($clean, 0, 64);
    if ($clean === '') {
        return ['seller' => '', 'seller_username' => '', 'sales_rep' => '', 'seller_branch' => ''];
    }
    if (function_exists('sc_resolve_seller_public')) {
        $resolved = sc_resolve_seller_public($clean);
        if (is_array($resolved)) {
            return [
                'seller'          => (string) ($resolved['referral_code'] ?? strtolower($clean)),
                'seller_username' => (string) ($resolved['username'] ?? ''),
                'sales_rep'       => (string) ($resolved['rep_scope'] ?? ''),
                'seller_branch'   => (string) ($resolved['branch_scope'] ?? ''),
            ];
        }
    }
    return [
        'seller'          => strtolower(str_replace(' ', '', $clean)),
        'seller_username' => '',
        'sales_rep'       => '',
        'seller_branch'   => '',
    ];
}

function collect_attribution_from_post(): array
{
    $out = [];
    foreach ([...UTM_KEYS, 'landing_page', 'referrer'] as $k) {
        $out[$k] = clean_line($_POST[$k] ?? '', 300);
    }
    // Server-side session/cookie attribution wins if the hidden fields were stripped.
    foreach (attribution() as $k => $v) {
        if (($out[$k] ?? '') === '' && is_string($v)) {
            $out[$k] = $v;
        }
    }
    $rawSeller = (string) ($out['seller'] ?? '');
    if ($rawSeller === '') {
        $rawSeller = (string) ($out['rep'] ?? '');
    }
    if ($rawSeller === '') {
        $rawSeller = clean_line($_COOKIE['sc_seller'] ?? '', 64);
    }
    if ($rawSeller === '') {
        $a = attribution();
        $rawSeller = (string) ($a['seller'] ?? $a['rep'] ?? '');
    }
    $out = array_merge($out, sc_resolve_seller_attribution($rawSeller));
    $out['fbc'] = sc_resolve_fbc($out, clean_line($_POST['fbc'] ?? '', 300));
    $out['fbp'] = sc_resolve_fbp($out, clean_line($_POST['fbp'] ?? '', 300));
    return $out;
}

/** Append a row to storage/<file>.csv (CSV-injection safe). */
function store_csv(string $file, array $row): bool
{
    $dir = LEADS_STORAGE_DIR;
    if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
        return false;
    }
    $path = $dir . '/' . basename($file);
    $new = !is_file($path);
    $fh = fopen($path, 'ab');
    if ($fh === false) {
        return false;
    }
    flock($fh, LOCK_EX);
    if ($new) {
        fputcsv($fh, array_keys($row), ',', '"', '');
    }
    $safe = array_map(static function ($v): string {
        $v = is_scalar($v) ? (string) $v : (string) json_encode($v, JSON_UNESCAPED_UNICODE);
        return sc_is_csv_formula($v) ? "'" . $v : $v;
    }, $row);
    fputcsv($fh, $safe, ',', '"', '');
    flock($fh, LOCK_UN);
    fclose($fh);
    return true;
}

/**
 * Send an email via SMTP (if credentials set) or PHP mail().
 * Supports Stage 1 dual auto-CC (`LEAD_NOTIFY_EMAIL` -> `LEAD_NOTIFY_CC_EMAIL` / `reservation@seacollegediveclub.com`),
 * explicit `$cc` recipients (with SMTP `RCPT TO`), and optional `multipart/alternative` HTML body.
 *
 * @param list<string> $cc
 */
function send_mail(string $to, string $subject, string $body, string $replyTo = '', array $cc = [], string $htmlBody = ''): bool
{
    $to = trim($to);
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    if (
        $cc === []
        && defined('LEAD_NOTIFY_EMAIL')
        && strcasecmp($to, trim((string) LEAD_NOTIFY_EMAIL)) === 0
        && (!function_exists('sc_is_dual_stage') || sc_is_dual_stage())
    ) {
        $dualCc = defined('LEAD_NOTIFY_CC_EMAIL')
            ? trim((string) LEAD_NOTIFY_CC_EMAIL)
            : (defined('LARA_RESERVATION_EMAIL') ? trim((string) LARA_RESERVATION_EMAIL) : 'reservation@seacollegediveclub.com');
        if ($dualCc !== '' && filter_var($dualCc, FILTER_VALIDATE_EMAIL) && strcasecmp($dualCc, $to) !== 0) {
            $cc = [$dualCc];
        }
    }

    $validCc = [];
    $seenCc = [strtolower($to) => true];
    foreach ($cc as $ccCandidate) {
        $addr = trim((string) $ccCandidate);
        $low  = strtolower($addr);
        if ($addr !== '' && !isset($seenCc[$low]) && filter_var($addr, FILTER_VALIDATE_EMAIL)) {
            $seenCc[$low] = true;
            $validCc[] = $addr;
        }
    }

    $encodedSubject = '=?UTF-8?B?' . base64_encode(clean_line($subject, 200)) . '?=';
    $replyTo = filter_var($replyTo, FILTER_VALIDATE_EMAIL) ? $replyTo : '';
    $headers = [
        'From: ' . SITE_NAME . ' <' . MAIL_FROM . '>',
        'MIME-Version: 1.0',
    ];
    if ($replyTo !== '') {
        $headers[] = 'Reply-To: ' . $replyTo;
    }
    if ($validCc !== []) {
        $headers[] = 'Cc: ' . implode(', ', $validCc);
    }

    if ($htmlBody !== '') {
        $boundary = 'sc_alt_' . bin2hex(random_bytes(8));
        $headers[] = 'Content-Type: multipart/alternative; boundary="' . $boundary . '"';
        $mimeBody = "--{$boundary}\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: 8bit\r\n\r\n"
            . $body . "\r\n\r\n"
            . "--{$boundary}\r\n"
            . "Content-Type: text/html; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: 8bit\r\n\r\n"
            . $htmlBody . "\r\n\r\n"
            . "--{$boundary}--\r\n";
    } else {
        $headers[] = 'Content-Type: text/plain; charset=UTF-8';
        $headers[] = 'Content-Transfer-Encoding: 8bit';
        $mimeBody = $body;
    }

    if (SMTP_USER !== '' && SMTP_PASS !== '') {
        return smtp_send($to, $encodedSubject, $mimeBody, $headers, $validCc);
    }
    return @mail($to, $encodedSubject, $mimeBody, implode("\r\n", $headers));
}

/**
 * Send reservation/lead confirmation emails to Lara (`reservation@seacollegediveclub.com`),
 * configured `LEAD_NOTIFY_EMAIL`, and (in Stage 1 coexistence) `LEAD_NOTIFY_CC_EMAIL`.
 */
function sc_send_reservation_notification(string $subject, string $body, string $replyTo = ''): bool
{
    $recipients = [];
    if (defined('LEAD_NOTIFY_EMAIL') && filter_var(LEAD_NOTIFY_EMAIL, FILTER_VALIDATE_EMAIL)) {
        $recipients[] = strtolower(trim(LEAD_NOTIFY_EMAIL));
    }
    if (defined('LARA_RESERVATION_EMAIL') && filter_var(LARA_RESERVATION_EMAIL, FILTER_VALIDATE_EMAIL)) {
        $recipients[] = strtolower(trim(LARA_RESERVATION_EMAIL));
    }
    if (function_exists('sc_is_dual_stage') && sc_is_dual_stage() && defined('LEAD_NOTIFY_CC_EMAIL') && filter_var(LEAD_NOTIFY_CC_EMAIL, FILTER_VALIDATE_EMAIL)) {
        $recipients[] = strtolower(trim(LEAD_NOTIFY_CC_EMAIL));
    }
    $recipients = array_values(array_unique($recipients));
    if ($recipients === []) {
        return false;
    }
    $allOk = true;
    foreach ($recipients as $rcpt) {
        if (!send_mail($rcpt, $subject, $body, $replyTo)) {
            $allOk = false;
        }
    }
    return $allOk;
}

/** Minimal SMTPS (implicit TLS, AUTH LOGIN) client — no external dependencies. */
function smtp_send(string $to, string $subject, string $body, array $headers): bool
{
    $fp = @stream_socket_client('ssl://' . SMTP_HOST . ':' . SMTP_PORT, $errno, $errstr, 10);
    if (!$fp) {
        error_log("SMTP connect failed: $errstr");
        return false;
    }
    stream_set_timeout($fp, 10);
    $read = static function () use ($fp): string {
        $data = '';
        while (($line = fgets($fp, 515)) !== false) {
            $data .= $line;
            if (isset($line[3]) && $line[3] === ' ') {
                break;
            }
        }
        return $data;
    };
    $cmd = static function (string $c, string $expect) use ($fp, $read): bool {
        fwrite($fp, $c . "\r\n");
        return str_starts_with($read(), $expect);
    };
    $read();
    $host = parse_url(SITE_URL, PHP_URL_HOST) ?: 'localhost';
    $ok = $cmd('EHLO ' . $host, '250')
        && $cmd('AUTH LOGIN', '334')
        && $cmd(base64_encode(SMTP_USER), '334')
        && $cmd(base64_encode(SMTP_PASS), '235')
        && $cmd('MAIL FROM:<' . MAIL_FROM . '>', '250')
        && $cmd('RCPT TO:<' . $to . '>', '250');
    if ($ok) {
        foreach ($ccList as $ccAddr) {
            $ccClean = trim((string) $ccAddr);
            if ($ccClean !== '' && filter_var($ccClean, FILTER_VALIDATE_EMAIL)) {
                @$cmd('RCPT TO:<' . $ccClean . '>', '250');
            }
        }
        $ok = $cmd('DATA', '354');
    }
    if ($ok) {
        $msg = implode("\r\n", [...$headers, 'To: <' . $to . '>', 'Subject: ' . $subject, 'Date: ' . date('r')])
            . "\r\n\r\n" . preg_replace('/^\./m', '..', str_replace(["\r\n", "\n"], ["\n", "\r\n"], $body));
        $ok = $cmd($msg . "\r\n.", '250');
    }
    $cmd('QUIT', '221');
    fclose($fp);
    return $ok;
}

/**
 * Send branded Sea College Dive Club client booking confirmation email with ordered Rule 3A CTAs:
 *  - 1st CTA (always): Full Booking Details (`/booking-details`)
 *  - 2nd CTA (ONLY for diver trips): Online Diver Check-In (`/check-in`)
 * Safely no-ops when `SMTP_USER === '' || SMTP_PASS === ''` (hermetic E2E / local dev without live SMTP).
 *
 * @param array<string,mixed> $booking
 * @param array<string,mixed> $clientCtas
 */
function sc_send_client_booking_confirmation_email(array $booking, array $clientCtas): bool
{
    $guestEmail = trim((string) ($booking['email'] ?? $booking['guest_email'] ?? ''));
    if ($guestEmail === '' || !filter_var($guestEmail, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    if (SMTP_USER === '' || SMTP_PASS === '') {
        return false;
    }

    $guestName = clean_line((string) ($booking['guest_name'] ?? $booking['name'] ?? 'Guest'), 120);
    $ref       = clean_line((string) ($booking['booking_ref'] ?? $booking['voucher_no'] ?? $booking['event_id'] ?? ''), 60);
    $trip      = clean_line((string) ($booking['trip_name'] ?? $booking['interest'] ?? 'Sea College Red Sea Experience'), 200);
    $date      = clean_line((string) ($booking['trip_date'] ?? $booking['date'] ?? ''), 32);
    $hotel     = clean_line((string) ($booking['hotel_name'] ?? $booking['hotel'] ?? ''), 120);
    $adults    = (int) ($booking['adults'] ?? $booking['people'] ?? 1);
    $totalEur  = (float) ($booking['total_eur'] ?? $booking['estimated_total_eur'] ?? 0.0);

    $isDiver      = !empty($clientCtas['is_diver_trip']);
    $primaryLbl   = (string) ($clientCtas['primary']['label'] ?? 'View Full Booking Details');
    $primaryUrl   = (string) ($clientCtas['primary']['url'] ?? '');
    $secondaryLbl = ($isDiver && is_array($clientCtas['secondary'] ?? null)) ? (string) ($clientCtas['secondary']['label'] ?? '') : '';
    $secondaryUrl = ($isDiver && is_array($clientCtas['secondary'] ?? null)) ? (string) ($clientCtas['secondary']['url'] ?? '') : '';

    $laraEmail   = defined('LARA_RESERVATION_EMAIL') ? trim((string) LARA_RESERVATION_EMAIL) : 'reservation@seacollegediveclub.com';
    $laraWaDisp  = defined('WHATSAPP_DISPLAY') ? trim((string) WHATSAPP_DISPLAY) : '+20 10 33991525';
    $laraWaNum   = defined('WHATSAPP_NUMBER') ? (preg_replace('/\D+/', '', (string) WHATSAPP_NUMBER) ?: '201033991525') : '201033991525';
    $laraWaLink  = 'https://wa.me/' . $laraWaNum;

    $subject = ($ref !== '' ? "Booking Confirmation {$ref} — " : 'Booking Confirmation — ') . SITE_NAME;

    $plainLines = [
        "Dear {$guestName},",
        '',
        'Thank you for choosing ' . SITE_NAME . ' (PADI 5-Star Dive Resort, Sharm El Sheikh)!',
        $ref !== '' ? "Booking Reference: {$ref}" : '',
        $trip !== '' ? "Trip / Service: {$trip}" : '',
        $date !== '' ? "Date: {$date}" : '',
        "Guests: {$adults}",
        $hotel !== '' ? "Hotel Pickup: {$hotel} (outside main security gate)" : '',
        $totalEur > 0 ? ('Estimated Total: EUR ' . number_format($totalEur, floor($totalEur) == $totalEur ? 0 : 2)) : '',
        '',
        '1) ' . $primaryLbl . ': ' . $primaryUrl,
    ];
    if ($isDiver && $secondaryUrl !== '') {
        $plainLines[] = '2) ' . $secondaryLbl . ': ' . $secondaryUrl;
    }
    $plainLines[] = '';
    $plainLines[] = "Lara Customer Care WhatsApp: {$laraWaDisp} ({$laraWaLink})";
    $plainLines[] = "Reservations Email: {$laraEmail}";
    $plain = implode("\n", array_filter($plainLines, static fn($l): bool => $l !== null));

    $esc = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $html = '<div style="font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;max-width:600px;margin:0 auto;border:1px solid #cbd5e1;border-radius:14px;overflow:hidden;color:#0f172a;">'
        . '<div style="background:linear-gradient(135deg,#082f49,#0369a1);color:#fff;padding:20px 24px;">'
        . '<div style="font-size:12px;text-transform:uppercase;letter-spacing:1px;color:#7dd3fc;font-weight:700;">Official Booking Confirmation</div>'
        . '<h2 style="margin:6px 0 2px;font-size:20px;color:#fff;">' . $esc(SITE_NAME) . '</h2>'
        . ($ref !== '' ? '<div style="font-size:14px;color:#bae6fd;">Ref: <strong>' . $esc($ref) . '</strong></div>' : '')
        . '</div>'
        . '<div style="padding:22px 24px;line-height:1.6;font-size:15px;">'
        . '<p>Dear <strong>' . $esc($guestName) . '</strong>,</p>'
        . '<p>We have received your booking with <strong>' . $esc(SITE_NAME) . '</strong> in Sharm El Sheikh:</p>'
        . '<ul style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:14px 18px 14px 34px;margin:14px 0;">'
        . ($trip !== '' ? '<li><strong>Trip:</strong> ' . $esc($trip) . '</li>' : '')
        . ($date !== '' ? '<li><strong>Date:</strong> ' . $esc($date) . '</li>' : '')
        . '<li><strong>Guests:</strong> ' . $adults . '</li>'
        . ($hotel !== '' ? '<li><strong>Hotel:</strong> ' . $esc($hotel) . '</li>' : '')
        . ($totalEur > 0 ? '<li><strong>Total:</strong> &euro;' . $esc(number_format($totalEur, floor($totalEur) == $totalEur ? 0 : 2)) . '</li>' : '')
        . '</ul>'
        . '<div style="margin:20px 0;">'
        . ($primaryUrl !== '' ? '<p style="margin:0 0 12px;"><a href="' . $esc($primaryUrl) . '" style="display:inline-block;background:#082f49;color:#ffffff;font-weight:700;padding:13px 20px;border-radius:10px;text-decoration:none;">1. ' . $esc($primaryLbl) . '</a></p>' : '')
        . (($isDiver && $secondaryUrl !== '') ? '<p style="margin:0 0 12px;"><a href="' . $esc($secondaryUrl) . '" style="display:inline-block;background:#0284c7;color:#ffffff;font-weight:700;padding:13px 20px;border-radius:10px;text-decoration:none;">2. ' . $esc($secondaryLbl) . '</a></p>' : '')
        . '</div>'
        . '<p style="font-size:13px;color:#475569;border-top:1px solid #e2e8f0;padding-top:14px;">Need help with pickup time or trip details? Message <strong>Lara Customer Care</strong> on WhatsApp at <a href="' . $esc($laraWaLink) . '">' . $esc($laraWaDisp) . '</a> or reply to <a href="mailto:' . $esc($laraEmail) . '">' . $esc($laraEmail) . '</a>.</p>'
        . '</div></div>';

    return send_mail($guestEmail, $subject, $plain, $laraEmail, [], $html);
}

/** Fast SSRF guard for external HTTPS URLs: blocks internal names, non-canonical numeric IPs, private/CGNAT/link-local/IPv4-mapped IPv6 literals. */
function sc_is_blocked_https_ssrf_host(string $host): bool
{
    if ($host === '' || str_contains($host, '@') || str_contains($host, '\\') || preg_match('/[\x00-\x20\x7f]/', $host)) {
        return true;
    }
    $bare = strtolower(trim($host, '[]'));
    $bareNoDot = rtrim($bare, '.');
    if ($bareNoDot === '') {
        return true;
    }

    if ($bareNoDot === 'localhost'
        || str_ends_with($bareNoDot, '.localhost')
        || str_ends_with($bareNoDot, '.local')
        || str_ends_with($bareNoDot, '.internal')
        || str_ends_with($bareNoDot, '.arpa')
        || str_ends_with($bareNoDot, '.lan')
        || str_ends_with($bareNoDot, '.home')
        || (!str_contains($bareNoDot, '.') && !str_contains($bareNoDot, ':'))
    ) {
        return true;
    }

    $isUnsafeIpv4 = static function (string $ip4): bool {
        if (filter_var($ip4, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return true;
        }
        $packed = @inet_pton($ip4);
        if ($packed === false || strlen($packed) !== 4) {
            return true;
        }
        $u = unpack('Naddr', $packed);
        $n = (int) ($u['addr'] ?? 0);
        return (($n & 0xFF000000) === 0x00000000)   // 0.0.0.0/8
            || (($n & 0xFF000000) === 0x0A000000)   // 10.0.0.0/8
            || (($n & 0xFFC00000) === 0x64400000)   // 100.64.0.0/10 (CGNAT)
            || (($n & 0xFF000000) === 0x7F000000)   // 127.0.0.0/8
            || (($n & 0xFFFF0000) === 0xA9FE0000)   // 169.254.0.0/16 (link-local / metadata)
            || (($n & 0xFFF00000) === 0xAC100000)   // 172.16.0.0/12
            || (($n & 0xFFFFFF00) === 0xC0000000)   // 192.0.0.0/24
            || (($n & 0xFFFF0000) === 0xC0A80000)   // 192.168.0.0/16
            || (($n & 0xFFFE0000) === 0xC6120000)   // 198.18.0.0/15
            || (($n & 0xE0000000) === 0xE0000000);  // 224.0.0.0/3 (multicast + reserved)
    };

    if (str_contains($bareNoDot, ':')) {
        if (filter_var($bareNoDot, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false) {
            return true;
        }
        if (filter_var($bareNoDot, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return true;
        }
        $packed6 = @inet_pton($bareNoDot);
        if ($packed6 === false || strlen($packed6) !== 16) {
            return true;
        }
        if (substr($packed6, 0, 2) === "\x20\x02"                     // 2002::/16 (6to4)
            || substr($packed6, 0, 6) === "\x00\x64\xff\x9b\x00\x01"  // 64:ff9b:1::/48 (NAT64 local)
            || substr($packed6, 0, 8) === "\x01\x00\x00\x00\x00\x00\x00\x00" // 100::/64 (RFC 6666 discard-only)
            || substr($packed6, 0, 4) === "\x20\x01\x00\x00"          // 2001::/32 (RFC 4380 Teredo)
        ) {
            return true;
        }
        $prefix12 = substr($packed6, 0, 12);
        if ($prefix12 === "\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\xff\xff"
            || $prefix12 === "\x00\x00\x00\x00\x00\x00\x00\x00\xff\xff\x00\x00"
            || $prefix12 === "\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00"
            || $prefix12 === "\x00\x64\xff\x9b\x00\x00\x00\x00\x00\x00\x00\x00"
        ) {
            $embedded4 = @inet_ntop(substr($packed6, 12, 4));
            return $embedded4 === false || $isUnsafeIpv4($embedded4);
        }
        $b0 = ord($packed6[0]);
        $b1 = ord($packed6[1]);
        if (($b0 & 0xfe) === 0xfc || ($b0 === 0xfe && ($b1 & 0x80) === 0x80) || $b0 === 0xff) { // ULA fc00::/7, link/site-local fe80::/10 + fec0::/10, multicast ff00::/8
            return true;
        }
        return false;
    }

    if (preg_match('/^(?:0x[0-9a-f]+|0[0-7]+|\d+)(?:\.(?:0x[0-9a-f]+|0[0-7]+|\d+)){0,3}$/i', $bareNoDot)) {
        if (filter_var($bareNoDot, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            return true;
        }
        return $isUnsafeIpv4($bareNoDot);
    }

    if (filter_var($bareNoDot, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
        return $isUnsafeIpv4($bareNoDot);
    }

    return false;
}

/** POST JSON to an external HTTPS endpoint or strict local loopback test webhook. */
function post_json(string $endpoint, array $payload, int $timeout = 5, array $extraHeaders = []): bool
{
    $endpoint = trim($endpoint);
    if ($endpoint === '' || preg_match('/[\x00-\x20\x7f]/', $endpoint)) {
        return false;
    }
    if (preg_match('#^[a-z][a-z0-9+.\-]*://([^/?\#]*)#i', $endpoint, $epAuth)) {
        if (str_contains($epAuth[1], '@') || str_contains($epAuth[1], '\\')) {
            return false;
        }
    }
    $parts = parse_url($endpoint);
    if (!is_array($parts)) {
        return false;
    }
    $scheme = strtolower((string) ($parts['scheme'] ?? ''));
    $host   = strtolower((string) ($parts['host'] ?? ''));
    if ($host === '' || isset($parts['user']) || isset($parts['pass'])) {
        return false;
    }
    $isHttps = ($scheme === 'https');
    $isStrictLoopbackHttp = ($scheme === 'http')
        && in_array($host, ['127.0.0.1', 'localhost', '[::1]', '::1'], true)
        && (bool) preg_match('#^http://(?:127\.0\.0\.1|localhost|\[::1\])(?::\d+)?(?:/|\?|$)#i', $endpoint);
    if (!$isHttps && !$isStrictLoopbackHttp) {
        return false;
    }
    if ($isHttps && sc_is_blocked_https_ssrf_host($host)) {
        return false;
    }

    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $headers = array_merge(['Content-Type: application/json'], $extraHeaders);
    if (function_exists('curl_init')) {
        $ch = curl_init($endpoint);
        $curlOpts = [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $json,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => $isHttps,
            CURLOPT_MAXREDIRS => $isHttps ? 3 : 0,
            CURLOPT_CONNECTTIMEOUT => min(2, max(1, $timeout)),
            CURLOPT_TIMEOUT => $timeout,
        ];
        if (defined('CURLOPT_PROTOCOLS_STR')) {
            $curlOpts[CURLOPT_PROTOCOLS_STR] = $isHttps ? 'https' : 'http';
        } elseif (defined('CURLOPT_PROTOCOLS')) {
            $curlOpts[CURLOPT_PROTOCOLS] = $isHttps ? CURLPROTO_HTTPS : CURLPROTO_HTTP;
        }
        if ($isHttps) {
            if (defined('CURLOPT_REDIR_PROTOCOLS_STR')) {
                $curlOpts[CURLOPT_REDIR_PROTOCOLS_STR] = 'https';
            } elseif (defined('CURLOPT_REDIR_PROTOCOLS')) {
                $curlOpts[CURLOPT_REDIR_PROTOCOLS] = CURLPROTO_HTTPS;
            }
        }
        curl_setopt_array($ch, $curlOpts);
        $res = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($res === false || $code >= 400) {
            $uParts  = parse_url($endpoint);
            $safeUrl = (is_array($uParts) && isset($uParts['scheme'], $uParts['host']))
                ? ($uParts['scheme'] . '://' . $uParts['host'] . (isset($uParts['port']) ? ':' . $uParts['port'] : '') . ($uParts['path'] ?? ''))
                : 'https://invalid-endpoint';
            error_log("post_json {$safeUrl} failed ({$code})");
            return false;
        }
        return true;
    }
    $ctx = stream_context_create(['http' => [
        'method' => 'POST',
        'header' => implode("\r\n", $headers) . "\r\n",
        'content' => $json,
        'timeout' => $timeout,
        'follow_location' => $isHttps ? 1 : 0,
        'max_redirects' => $isHttps ? 3 : 0,
    ]]);
    return @file_get_contents($endpoint, false, $ctx) !== false;
}

function sha256_norm(string $v): string
{
    $v = strtolower(trim($v));
    return $v === '' ? '' : hash('sha256', $v);
}

function phone_digits(string $p): string
{
    return preg_replace('/\D/', '', $p) ?? '';
}

if (!defined('SC_EEA_UK_CH_COUNTRIES')) {
    define('SC_EEA_UK_CH_COUNTRIES', [
        'AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE',
        'FI', 'FR', 'DE', 'GR', 'HU', 'IS', 'IE', 'IT',
        'LV', 'LI', 'LT', 'LU', 'MT', 'NL', 'NO', 'PL',
        'PT', 'RO', 'SK', 'SI', 'ES', 'SE', 'GB', 'CH',
    ]);
}

function sc_visitor_ip(): string
{
    $candidates = [];
    foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_TRUE_CLIENT_IP', 'HTTP_X_REAL_IP', 'HTTP_X_CLIENT_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'] as $k) {
        $raw = (string) ($_SERVER[$k] ?? '');
        if ($raw === '') {
            continue;
        }
        foreach (explode(',', $raw) as $part) {
            $ip = trim($part);
            if ($ip !== '') {
                $candidates[] = $ip;
            }
        }
    }
    foreach ($candidates as $ip) {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false) {
            return $ip;
        }
    }
    foreach ($candidates as $ip) {
        if (filter_var($ip, FILTER_VALIDATE_IP) !== false) {
            return $ip;
        }
    }
    return '';
}

function sc_lookup_ipv4_country(string $ip, string $binFile): string
{
    if (!is_file($binFile) || filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
        return '';
    }
    $long = ip2long($ip);
    if ($long === false) {
        return '';
    }
    $target = (int) sprintf('%u', $long);
    $size = (int) @filesize($binFile);
    if ($size < 6 || ($size % 6) !== 0) {
        return '';
    }
    $fh = @fopen($binFile, 'rb');
    if ($fh === false) {
        return '';
    }
    $lo = 0;
    $hi = intdiv($size, 6) - 1;
    $found = '';
    while ($lo <= $hi) {
        $mid = ($lo + $hi) >> 1;
        if (fseek($fh, $mid * 6) !== 0) {
            break;
        }
        $rec = fread($fh, 6);
        if ($rec === false || strlen($rec) !== 6) {
            break;
        }
        $u = unpack('Nstart', substr($rec, 0, 4));
        $start = (int) ($u['start'] ?? 0);
        if ($start <= $target) {
            $found = substr($rec, 4, 2);
            $lo = $mid + 1;
        } else {
            $hi = $mid - 1;
        }
    }
    fclose($fh);
    $cc = strtoupper(trim($found));
    return (preg_match('/^[A-Z]{2}$/', $cc) && !in_array($cc, ['XX', 'ZZ'], true)) ? $cc : '';
}

function sc_visitor_country(): string
{
    $invalid = ['XX', 'ZZ', 'T1', 'A1', 'A2', 'O1'];
    $headers = [
        'HTTP_CF_IPCOUNTRY',
        'HTTP_X_HCDN_COUNTRY',
        'HTTP_X_COUNTRY_CODE',
        'HTTP_X_GEO_COUNTRY',
        'HTTP_X_VIEWER_COUNTRY',
        'HTTP_CLOUDFRONT_VIEWER_COUNTRY',
        'GEOIP_COUNTRY_CODE',
        'REDIRECT_GEOIP_COUNTRY_CODE',
        'MM_COUNTRY_CODE',
        'REDIRECT_MM_COUNTRY_CODE',
    ];
    foreach ($headers as $k) {
        $v = strtoupper(trim((string) ($_SERVER[$k] ?? getenv($k) ?: '')));
        if (preg_match('/^[A-Z]{2}$/', $v) && !in_array($v, $invalid, true)) {
            return $v;
        }
    }
    $ip = sc_visitor_ip();
    if ($ip !== '') {
        $cc = sc_lookup_ipv4_country($ip, ROOT_DIR . '/data/ip2country_v4.bin');
        if ($cc !== '') {
            return $cc;
        }
    }
    return '';
}

/**
 * Regional Consent Mode v2 parity for Server-Side Meta CAPI:
 * - 'all' (explicit accept) -> true everywhere
 * - 'essential' / 'denied' (explicit opt-out) -> false everywhere
 * - 'unset' -> true ONLY when visitor GeoIP resolves to a valid ISO-2 country outside EEA/UK/CH; fail-closed otherwise
 */
function sc_marketing_consent_allowed(?string $countryOverride = null): bool
{
    $state = consent_state();
    if ($state === 'all') {
        return true;
    }
    if ($state !== 'unset') {
        return false;
    }
    $cc = strtoupper(trim($countryOverride ?? sc_visitor_country()));
    if (!preg_match('/^[A-Z]{2}$/', $cc)) {
        return false;
    }
    if (in_array($cc, [...SC_EEA_UK_CH_COUNTRIES, 'UK', 'EU', 'XX', 'ZZ', 'T1', 'A1', 'A2', 'O1'], true)) {
        return false;
    }
    return true;
}

/**
 * Meta Conversions API — sends the same event_id as the browser pixel for de-duplication.
 * Fires when a token + pixel are configured AND sc_marketing_consent_allowed() permits it.
 */
function meta_capi_event(string $eventName, string $eventId, array $user, array $custom = []): bool
{
    if (META_PIXEL_ID === '' || META_CAPI_TOKEN === '' || !sc_marketing_consent_allowed()) {
        return false;
    }
    $normPhone = '';
    if (isset($user['phone']) && $user['phone'] !== '') {
        $normPhone = preg_replace('/^00/', '', phone_digits((string) $user['phone'])) ?? '';
    }
    $resolvedFbp = sc_resolve_fbp($user, (string) ($user['fbp'] ?? ''));
    $resolvedFbc = sc_resolve_fbc($user, (string) ($user['fbc'] ?? ''));
    $clientIp = sc_visitor_ip();
    $ud = array_filter([
        'em' => isset($user['email']) && $user['email'] !== '' ? [sha256_norm((string) $user['email'])] : null,
        'ph' => $normPhone !== '' ? [hash('sha256', $normPhone)] : null,
        'fn' => isset($user['first_name']) && $user['first_name'] !== '' ? [sha256_norm((string) $user['first_name'])] : null,
        'client_ip_address' => $clientIp !== '' ? $clientIp : ($_SERVER['REMOTE_ADDR'] ?? null),
        'client_user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
        'fbp' => $resolvedFbp !== '' ? $resolvedFbp : null,
        'fbc' => $resolvedFbc !== '' ? $resolvedFbc : null,
    ]);
    if (isset($custom['content_ids']) && is_array($custom['content_ids'])) {
        $filteredIds = array_values(array_filter(
            array_map('strval', $custom['content_ids']),
            'sc_is_catalog_product_id'
        ));
        if ($filteredIds !== []) {
            $custom['content_ids'] = $filteredIds;
        } else {
            unset($custom['content_ids'], $custom['content_type']);
        }
    }
    $payload = ['data' => [[
        'event_name' => $eventName,
        'event_time' => time(),
        'event_id' => $eventId,
        'action_source' => 'website',
        'event_source_url' => $_SERVER['HTTP_REFERER'] ?? SITE_URL,
        'user_data' => $ud,
        'custom_data' => $custom,
    ]]];
    if (META_CAPI_TEST_CODE !== '') {
        $payload['test_event_code'] = META_CAPI_TEST_CODE;
    }
    $endpoint = 'https://graph.facebook.com/' . META_GRAPH_VERSION . '/' . rawurlencode(META_PIXEL_ID) . '/events';
    return post_json($endpoint, $payload, 5, ['Authorization: Bearer ' . META_CAPI_TOKEN]);
}

/** Map catalog id → item (flattened) for server-side cart validation. */
function catalog_index(): array
{
    static $idx = null;
    if ($idx === null) {
        $idx = [];
        foreach (require ROOT_DIR . '/data/catalog.php' as $catKey => $cat) {
            foreach ($cat['groups'] as $g) {
                foreach ($g['items'] as $it) {
                    $idx[$it['id']] = $it + ['category' => $catKey];
                }
            }
        }
    }
    return $idx;
}
