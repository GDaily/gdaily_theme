<?php
namespace GDaily\Cache;

defined('ABSPATH') || exit;

/**
 * Buffer the canonical homepage until the template confirms it rendered posts
 * and the complete document is available. Nginx requires this approval header.
 */
add_action('template_redirect', static function (): void {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET'
        || ($_SERVER['REQUEST_URI'] ?? '') !== '/'
        || !is_front_page() || is_user_logged_in() || is_preview()
        || !empty($_SERVER['HTTP_AUTHORIZATION']) || headers_sent()) {
        return;
    }

    $rendered = false;
    $flushed = false;
    add_action('gdaily_homepage_rendered', static function () use (&$rendered): void {
        $rendered = true;
    });

    ob_start(static function (string $html, int $phase) use (&$rendered, &$flushed): string {
        if (!($phase & PHP_OUTPUT_HANDLER_FINAL) || ($phase & PHP_OUTPUT_HANDLER_CLEAN)) {
            $flushed = true;
            return $html;
        }

        $error = error_get_last();
        $fatal = $error && in_array($error['type'], [
            E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR,
        ], true);
        if (!$flushed && $rendered && !$fatal && !headers_sent() && http_response_code() === 200
            && str_contains($html, 'id="gdaily-home-posts"')
            && str_contains($html, 'id="colophon"')
            && preg_match('~</body>\s*</html>\s*$~i', $html)) {
            header('X-Gdaily-Homepage-Cacheable: yes');
        }
        return $html;
    });
}, 0);
