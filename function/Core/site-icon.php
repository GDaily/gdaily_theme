<?php
namespace GDaily\SiteIcon;

defined('ABSPATH') || exit;

// WordPress uses this URL for browser icons, touch icons and /favicon.ico.
add_filter('get_site_icon_url', static function (string $url, int $size, int $blog_id): string {
    if ($blog_id && $blog_id !== get_current_blog_id()) {
        return $url;
    }
    foreach ([32, 180, 192, 512] as $available) {
        if ($size <= $available) {
            break;
        }
    }
    $path = 'resources/icons/site-icon-' . $available . '.png';
    return add_query_arg('ver', filemtime(get_theme_file_path($path)), get_theme_file_uri($path));
}, 10, 3);

add_action('wp_head', static function (): void {
    $path = 'resources/icons/gdaily-flower.svg';
    $url = add_query_arg('ver', filemtime(get_theme_file_path($path)), get_theme_file_uri($path));
    printf('<link rel="icon" type="image/svg+xml" href="%s">', esc_url($url));
}, 100);
