<?php
/**
 * Sea College Dive Club — Shared CSV Formula-Injection Defense (`includes/csv_safety.php`).
 *
 * Pure, zero-side-effect helper (no DB, no globals, no session) reused across all 5 CSV writers
 * (17 sites) and `sc_erp_stream_xlsx()` so valid-UTF-8 control/DEL/BOM/invisible-format prefixes,
 * Unicode separators, and invalid/truncated/over-range UTF-8 byte sequences are neutralized without
 * corrupting raw cell bytes.
 */
declare(strict_types=1);

if (!function_exists('sc_is_csv_formula')) {
    function sc_is_csv_formula(string $v): bool
    {
        if ($v === '' || $v[0] === "'") {
            return false;
        }
        // Covers ASCII whitespace/controls, DEL (\x7F), all Unicode format chars (\p{Cf}: BOM, SHY,
        // ALM, ZWSP/ZWNJ/ZWJ/LRM/RLM, bidi LRE..RLO/LRI..PDI, WJ, invisible operators U+2061..2064),
        // CGJ (U+034F), Ogham/Mongolian/typographic/ideographic spaces, and Hangul/halfwidth fillers.
        $prefix = '[\s\p{Cf}\x00-\x08\x0B\x0C\x0E-\x1F\x7F\x{034F}\x{1680}\x{180E}\x{2000}-\x{200F}\x{2028}-\x{202F}\x{205F}\x{2060}-\x{2069}\x{3000}\x{3164}\x{FFA0}]*';
        $m = preg_match('/\A' . $prefix . '[=+\-@\t\r]/u', $v);
        if ($m === 1) {
            return true;
        }
        if ($m === false && preg_last_error() === PREG_BAD_UTF8_ERROR) {
            $rawPrefix = '(?:[\s\x00-\x1F\x7F]|\xEF\xBB\xBF|\xC2[\x85\xA0\xAD]|\xCD\x8F|\xD8\x9C|\xE1\x9A\x80|\xE1\xA0\x8E|\xE2\x80[\x80-\x8F\xA8-\xAF]|\xE2\x81[\x9F-\xA9]|\xE3\x80\x80|\xE3\x85\xA4|\xEF\xBE\xA0)*';
            if (preg_match('/\A' . $rawPrefix . '[=+\-@\t\r]/', $v) === 1) {
                return true;
            }
            // Check-only strict RFC-3629 UTF-8 copy (glibc iconv passes >U+10FFFF 4/5/6-byte UTF-8
            // verbatim). Raw $v bytes are NEVER modified.
            if (function_exists('mb_convert_encoding') && function_exists('mb_substitute_character')) {
                $oldSub = mb_substitute_character();
                try {
                    mb_substitute_character('none');
                    $check = mb_convert_encoding($v, 'UTF-8', 'UTF-8');
                } finally {
                    mb_substitute_character($oldSub);
                }
                if (!is_string($check)) {
                    return true;
                }
            } else {
                // Fail closed if mbstring is unavailable: retain only valid RFC-3629 sequences
                if (preg_match_all('/(?:[\x00-\x7F]|[\xC2-\xDF][\x80-\xBF]|\xE0[\xA0-\xBF][\x80-\xBF]|[\xE1-\xEC\xEE\xEF][\x80-\xBF]{2}|\xED[\x80-\x9F][\x80-\xBF]|\xF0[\x90-\xBF][\x80-\xBF]{2}|[\xF1-\xF3][\x80-\xBF]{3}|\xF4[\x80-\x8F][\x80-\xBF]{2})+/', $v, $vm) === false) {
                    return true;
                }
                $check = implode('', $vm[0]);
            }
            $checkNoNul = str_replace("\0", '', $check);
            $m2 = preg_match('/\A' . $prefix . '[=+\-@\t\r]/u', $checkNoNul);
            return $m2 !== 0; // fail closed if preg_match returns false
        }
        return $m === false; // fail closed on any other PCRE error
    }
}

