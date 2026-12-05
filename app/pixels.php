<?php
/* Marketing pixels — printed into the storefront <head> from admin settings. */
declare(strict_types=1);

function pixels_head_html(): string {
    if (!is_installed()) return '';
    $out = '';
    try {
        foreach (['pixel_facebook', 'pixel_tiktok', 'pixel_snapchat', 'pixel_google', 'head_extra'] as $k) {
            $code = trim((string)setting($k, ''));
            if ($code === '') continue;
            if (mb_strlen($code) > 9000) continue;
            $out .= "<!-- $k -->\n$code\n";
        }
    } catch (Throwable $t) {
        error_log('[pixels] ' . $t->getMessage());
        return '';
    }
    return $out;
}
