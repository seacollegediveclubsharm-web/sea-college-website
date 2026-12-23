<?php
/**
 * Markdown Content Negotiation for AI Agents (Accept: text/markdown or ?format=md).
 * Serves a clean, low-token Markdown representation of public pages when requested by AI agents.
 */
declare(strict_types=1);

if (!function_exists('sc_agent_wants_markdown')) {
    function sc_agent_wants_markdown(): bool
    {
        if (PHP_SAPI === 'cli') {
            return false;
        }
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if (!in_array($method, ['GET', 'HEAD'], true)) {
            return false;
        }
        $script = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        $excluded = [
            'llms.php', 'robots.php', 'sitemap.php', 'admin.php',
            'erp-app.php', 'erp-admin.php', 'seller-brochure.php',
        ];
        if (in_array($script, $excluded, true)) {
            return false;
        }
        if (strtolower((string) ($_GET['format'] ?? '')) === 'md') {
            return true;
        }
        $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
        if ($accept === '' || !str_contains($accept, 'text/markdown')) {
            return false;
        }
        // Only serve Markdown when text/markdown is explicitly preferred over or equal to text/html
        $mdQ = 1.0;
        $htmlQ = 0.0;
        if (preg_match('/text\/markdown(?:;[^,]*)?;\s*q=([0-9.]+)/', $accept, $m)) {
            $mdQ = (float) $m[1];
        }
        if (str_contains($accept, 'text/html')) {
            $htmlQ = 1.0;
            if (preg_match('/text\/html(?:;[^,]*)?;\s*q=([0-9.]+)/', $accept, $m)) {
                $htmlQ = (float) $m[1];
            }
        }
        return $mdQ >= $htmlQ;
    }
}

if (!function_exists('sc_serve_agent_markdown_if_requested')) {
    function sc_serve_agent_markdown_if_requested(): void
    {
        if (!sc_agent_wants_markdown()) {
            return;
        }

        $canonical = function_exists('canonical_url') ? canonical_url() : (SITE_URL . '/');
        $title = function_exists('t') ? t('meta_home_title') : SITE_NAME;
        $desc = function_exists('t') ? t('meta_home_desc') : '';
        $lang = defined('LANG') ? LANG : 'en';

        $lines = [
            '# ' . SITE_NAME . ' — ' . BUSINESS['padi_level'],
            '',
            '> ' . $desc,
            '',
            '- **Canonical URL**: ' . $canonical,
            '- **Language**: ' . strtoupper($lang) . ' (8 languages: EN, RU, IT, DE, PL, FR, AR, ZH)',
            '- **Location**: ' . BUSINESS['street'] . ', ' . BUSINESS['city'] . ', ' . BUSINESS['region'] . ', Egypt',
            '- **Opening Hours**: ' . BUSINESS['hours_display'],
            '- **Phone / WhatsApp**: ' . BUSINESS['phone_display'] . ' (https://wa.me/' . preg_replace('/\D/', '', WHATSAPP_NUMBER) . ')',
            '- **Email**: ' . BUSINESS['email'],
            '- **Deposit Policy**: €0 upfront online deposit — reserve online, pay on arrival (EUR, USD, GBP, EGP, or card)',
            '- **Transparent Fees**: €5/day Marine Park fee; optional €25/day full scuba gear; optional €8/tank 32% Nitrox',
            '',
            '## Key Pages',
            '- [Home](' . SITE_URL . page_link('/') . ')',
            '- [Diving Trips in Sharm El Sheikh](' . SITE_URL . page_link('/diving-trips-sharm-el-sheikh') . ')',
            '- [PADI Diving Courses](' . SITE_URL . page_link('/diving-courses-sharm-el-sheikh') . ')',
            '- [PADI Course Bundles](' . SITE_URL . page_link('/padi-course-bundles-sharm-el-sheikh') . ')',
            '- [Snorkeling & Private Boats](' . SITE_URL . page_link('/snorkeling-and-boats-sharm-el-sheikh') . ')',
            '- [Full EUR Price List & Calculator](' . SITE_URL . page_link('/prices') . ')',
            '- [Dive Sites](' . SITE_URL . page_link('/dive-sites-sharm-el-sheikh') . ')',
            '- [About Sea College Dive Club](' . SITE_URL . page_link('/about') . ')',
            '- [Contact & Booking](' . SITE_URL . page_link('/contact') . ')',
            '- [FAQ](' . SITE_URL . page_link('/faq') . ')',
            '- [Privacy Policy](' . SITE_URL . page_link('/privacy-policy') . ')',
            '- [Terms & Conditions](' . SITE_URL . page_link('/terms') . ')',
            '',
            '## Machine-Readable Discovery',
            '- [llms.txt (Concise Summary)](' . SITE_URL . '/llms.txt)',
            '- [llms-full.txt (Complete Catalog & FAQs)](' . SITE_URL . '/llms-full.txt)',
            '- [MCP Server Card](' . SITE_URL . '/.well-known/mcp/server-card.json)',
            '- [XML Sitemap](' . SITE_URL . '/sitemap.xml)',
            '',
        ];

        $md = implode("\n", $lines);
        $approxTokens = (int) ceil(strlen($md) / 4);

        if (!headers_sent()) {
            @header_remove('X-Powered-By');
            header('Content-Type: text/markdown; charset=UTF-8');
            header('Vary: Accept');
            header('Content-Signal: search=yes, ai-input=yes, ai-train=no');
            header('X-Markdown-Tokens: ' . $approxTokens);
            header('Cache-Control: public, max-age=300, s-maxage=900');
        }

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'HEAD') {
            echo $md;
        }
        exit;
    }
}
