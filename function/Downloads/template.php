<?php
/** Download archive template; loaded by the GDaily theme. */
defined('ABSPATH') || exit;

function gdaily_file_is_archive_item(int $postId): bool {
    return $postId > 0 && (get_post_type($postId) === 'gdaily_download'
        || (int) get_post_meta($postId, '_gdaily_file_source_id', true) > 0);
}

function gdaily_file_theme_template(): string {
    if (is_embed()) {
        return '';
    }
    if (is_category('file')) {
        return locate_template('gdaily-file/archive.php');
    }
    if (is_singular(['post', 'page', 'gdaily_download']) && gdaily_file_is_archive_item(get_queried_object_id())) {
        return locate_template('gdaily-file/single.php');
    }
    return '';
}

add_filter('template_include', static function (string $template): string {
    return gdaily_file_theme_template() ?: $template;
}, 99);

add_action('wp_enqueue_scripts', static function (): void {
    if (!gdaily_file_theme_template()) {
        return;
    }

    $styles = wp_styles();
    $themePaths = [
        wp_parse_url(get_stylesheet_directory_uri(), PHP_URL_PATH),
        wp_parse_url(get_template_directory_uri(), PHP_URL_PATH),
    ];
    foreach ($styles->queue as $handle) {
        $source = $styles->registered[$handle]->src ?? '';
        $path = is_string($source) ? wp_parse_url($source, PHP_URL_PATH) : null;
        foreach ($themePaths as $directory) {
            if ($directory && $path && str_starts_with($path, rtrim($directory, '/') . '/')) {
                wp_dequeue_style($handle);
                break;
            }
        }
    }
    wp_dequeue_style('global-styles');
    wp_dequeue_style('wp-block-library-theme');
}, 100);

$gdailyFileDisableDiscussion = static function (bool $open, int $postId): bool {
    return gdaily_file_is_archive_item($postId) ? false : $open;
};
add_filter('comments_open', $gdailyFileDisableDiscussion, 100, 2);
add_filter('pings_open', $gdailyFileDisableDiscussion, 100, 2);

// Content imported before the domain cutover can still contain internal main-site URLs.
add_filter('the_content', static function (string $content): string {
    if (!is_singular(['post', 'page', 'gdaily_download']) || !gdaily_file_is_archive_item(get_the_ID())) {
        return $content;
    }
    return preg_replace('~https?://(?:www\.gdaily\.org|gdaily\.org)/file/(?=[a-z0-9/]|$)~i',
        'https://file.gdaily.org/', $content) ?? $content;
}, 30);
