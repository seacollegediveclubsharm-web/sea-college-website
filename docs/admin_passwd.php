#!/usr/bin/env php
<?php
/**
 * Sea College Dive Club — CLI Admin Password Provisioning & Verification Tool.
 *
 * Usage:
 *   php docs/admin_passwd.php --set '<strong-password>'
 *   php docs/admin_passwd.php --check '<password>'
 *   php docs/admin_passwd.php --hash '<password>'
 *   php docs/admin_passwd.php --status
 *   php docs/admin_passwd.php --help
 *
 * Respects `SC_SECRETS_FILE` environment variable in CLI mode for hermetic testing.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Forbidden: CLI only.\n");
}

define('SC_CMS_ADMIN_RAW', true);
define('SC_NO_SESSION', true);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/cms_bridge.php';
require_once dirname(__DIR__) . '/includes/cms_auth.php';

$usage = <<<'TXT'
Sea College Dive Club — Admin CMS Password Manager (CLI)

Usage:
  php docs/admin_passwd.php --set '<password>'    Save bcrypt ADMIN_PASSWORD_HASH into config/secrets.php
  php docs/admin_passwd.php --check '<password>'  Verify candidate password against stored ADMIN_PASSWORD_HASH
  php docs/admin_passwd.php --hash '<password>'   Print raw bcrypt hash to STDOUT without modifying files
  php docs/admin_passwd.php --status              Check whether ADMIN_PASSWORD_HASH is configured
  php docs/admin_passwd.php --help                Show this help message

Password length: 8 to 72 characters.
TXT;

$args = array_slice($argv ?? [], 1);
if ($args === [] || in_array($args[0], ['-h', '--help'], true)) {
    $stream = ($args !== [] && in_array($args[0], ['-h', '--help'], true)) ? STDOUT : STDERR;
    fwrite($stream, $usage . "\n");
    exit($stream === STDOUT ? 0 : 1);
}

$flag = $args[0];
$value = null;
if (str_contains($flag, '=')) {
    [$flag, $value] = explode('=', $flag, 2);
} elseif (isset($args[1])) {
    $value = $args[1];
}

switch ($flag) {
    case '--set':
        if (!is_string($value) || str_contains($value, "\0")) {
            fwrite(STDERR, "ERROR: Password must not contain null characters.\n");
            exit(1);
        }
        if (trim($value) === '' || strlen($value) < SC_CMS_MIN_PASSWORD_LEN || strlen($value) > SC_CMS_MAX_PASSWORD_LEN) {
            fwrite(STDERR, 'ERROR: Password must be between ' . SC_CMS_MIN_PASSWORD_LEN . ' and ' . SC_CMS_MAX_PASSWORD_LEN . " characters.\n");
            exit(1);
        }
        $hash = password_hash($value, PASSWORD_BCRYPT, ['cost' => 12]);
        if (!sc_cms_update_secrets(['ADMIN_PASSWORD_HASH' => $hash])) {
            fwrite(STDERR, 'ERROR: Failed to write ADMIN_PASSWORD_HASH to ' . sc_cms_secrets_path() . "\n");
            exit(2);
        }
        fwrite(STDOUT, 'OK: ADMIN_PASSWORD_HASH updated in ' . sc_cms_secrets_path() . "\n");
        exit(0);

    case '--hash':
        if (!is_string($value) || str_contains($value, "\0")) {
            fwrite(STDERR, "ERROR: Password must not contain null characters.\n");
            exit(1);
        }
        if (trim($value) === '' || strlen($value) < SC_CMS_MIN_PASSWORD_LEN || strlen($value) > SC_CMS_MAX_PASSWORD_LEN) {
            fwrite(STDERR, 'ERROR: Password must be between ' . SC_CMS_MIN_PASSWORD_LEN . ' and ' . SC_CMS_MAX_PASSWORD_LEN . " characters.\n");
            exit(1);
        }
        fwrite(STDOUT, password_hash($value, PASSWORD_BCRYPT, ['cost' => 12]) . "\n");
        exit(0);

    case '--check':
        if (!is_string($value) || $value === '') {
            fwrite(STDERR, "ERROR: Missing password argument for --check.\n");
            exit(1);
        }
        if (str_contains($value, "\0")) {
            fwrite(STDERR, "FAIL: Password must not contain null characters.\n");
            exit(1);
        }
        $stored = sc_cms_get_password_hash();
        if (sc_cms_has_password_configured() && password_verify($value, $stored)) {
            fwrite(STDOUT, "OK: Password verified.\n");
            exit(0);
        }
        fwrite(STDERR, "FAIL: Password mismatch or ADMIN_PASSWORD_HASH not configured.\n");
        exit(1);

    case '--status':
        $configured = sc_cms_has_password_configured();
        $target = sc_cms_secrets_path();
        fwrite(STDOUT, ($configured ? 'CONFIGURED' : 'UNCONFIGURED') . ': ' . $target . "\n");
        exit($configured ? 0 : 1);

    default:
        fwrite(STDERR, "ERROR: Unknown flag '{$flag}'.\n\n" . $usage . "\n");
        exit(1);
}
