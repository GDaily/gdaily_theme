<?php
/** Related article shortcode and classic editor integration. */
namespace GDaily\RelatedArticles;

defined('ABSPATH') || exit;

require_once __DIR__ . '/includes/shortcode.php';

add_filter('mce_external_plugins', static function (array $plugins): array {
    $path = '/plugins/gdaily-related-articles/assets/editor.js';
    $plugins['gd_url_box'] = add_query_arg('ver', filemtime(get_template_directory() . $path), get_template_directory_uri() . $path);
    return $plugins;
});

add_filter('mce_buttons', static function (array $buttons): array {
    $buttons[] = 'gd_url_box_button';
    return $buttons;
});

add_action('admin_enqueue_scripts', static function (string $hook): void {
    if (!in_array($hook, ['post.php', 'post-new.php'], true)) {
        return;
    }
    $path = '/plugins/gdaily-related-articles/assets/editor.css';
    wp_enqueue_style('gdaily-related-articles', get_template_directory_uri() . $path, [], filemtime(get_template_directory() . $path));
    wp_register_script('gdaily-related-settings', false, [], null, true);
    wp_enqueue_script('gdaily-related-settings');
    wp_add_inline_script('gdaily-related-settings', 'window.gdailyRelatedArticles = ' . wp_json_encode([
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('gdaily_related_lookup'),
    ]) . ';');
});

function resolve_post_id(string $input): int
{
    $input = trim($input);
    if (ctype_digit($input)) {
        return (int) $input;
    }
    if (preg_match('~^(?:www\.)?gdaily\.org(?:[/?#]|$)~i', $input)) {
        $input = 'https://' . $input;
    }
    $parts = wp_parse_url($input);
    if (!is_array($parts) || empty($parts['host']) || empty($parts['scheme']) || !in_array(strtolower($parts['scheme']), ['http', 'https'], true) || isset($parts['user']) || isset($parts['pass'])) {
        return 0;
    }
    $host = strtolower($parts['host']);
    $home_host = strtolower((string) wp_parse_url(home_url(), PHP_URL_HOST));
    $site_host = strtolower((string) wp_parse_url(site_url(), PHP_URL_HOST));
    $normalize_host = static function (string $name): string { return preg_replace('/^www\./', '', $name); };
    if (!in_array($normalize_host($host), array_unique([$normalize_host($home_host), $normalize_host($site_host), 'gdaily.org']), true)) {
        return 0;
    }
    $path = $parts['path'] ?? '/';
    if (preg_match('~^/(\d+)(?:/|$)~', $path, $match)) {
        return (int) $match[1];
    }
    $relative = $path . (isset($parts['query']) ? '?' . $parts['query'] : '');
    return (int) url_to_postid(home_url($relative));
}

add_action('wp_ajax_gdaily_related_lookup', static function (): void {
    check_ajax_referer('gdaily_related_lookup', 'nonce');
    if (!current_user_can('edit_posts')) {
        wp_send_json_error(['message' => '沒有編輯文章的權限。'], 403);
    }
    $input = isset($_POST['input']) && is_string($_POST['input']) ? wp_unslash($_POST['input']) : '';
    if (strlen($input) > 2048) {
        wp_send_json_error(['message' => '輸入內容過長。'], 400);
    }
    $post_id = resolve_post_id($input);
    $post = $post_id ? get_post($post_id) : null;
    if (!$post || $post->post_status !== 'publish' || $post->post_password !== '' || !is_post_type_viewable($post->post_type)) {
        wp_send_json_error(['message' => '找不到可公開瀏覽的本站文章，請確認網址或文章 ID。'], 404);
    }
    wp_send_json_success([
        'id' => $post_id,
        'title' => html_entity_decode(wp_strip_all_tags(get_the_title($post_id)), ENT_QUOTES | ENT_HTML5, get_bloginfo('charset')),
    ]);
});
