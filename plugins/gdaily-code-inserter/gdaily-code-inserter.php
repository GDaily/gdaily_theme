<?php
/** Classic editor button for inserting code blocks. */
namespace GDaily\CodeInserter;

defined('ABSPATH') || exit;

add_filter('mce_external_plugins', static function (array $plugins): array {
    $path = '/plugins/gdaily-code-inserter/assets/editor.js';
    $file = get_template_directory() . $path;
    $plugins['gdaily_code_inserter'] = add_query_arg('ver', filemtime($file), get_template_directory_uri() . $path);
    return $plugins;
});

add_filter('mce_buttons', static function (array $buttons): array {
    $buttons[] = 'gdaily_code_inserter';
    return $buttons;
});

add_filter('mce_css', static function (string $styles): string {
    $path = '/plugins/gdaily-code-inserter/assets/content.css';
    $url = add_query_arg('ver', filemtime(get_template_directory() . $path), get_template_directory_uri() . $path);
    return $styles === '' ? $url : $styles . ',' . $url;
});

add_action('wp_enqueue_scripts', static function (): void {
    $base = '/plugins/gdaily-code-inserter/assets/';
    $dir = get_template_directory() . $base;
    $url = get_template_directory_uri() . $base;
    wp_enqueue_style('gdaily-code-block', $url . 'frontend.css', [], filemtime($dir . 'frontend.css'));
    wp_enqueue_script('gdaily-code-block', $url . 'frontend.js', [], filemtime($dir . 'frontend.js'), true);
});

add_action('admin_enqueue_scripts', static function (string $hook): void {
    if (!in_array($hook, ['post.php', 'post-new.php'], true)) {
        return;
    }
    $base = '/plugins/gdaily-code-inserter/assets/';
    wp_enqueue_style('gdaily-code-inserter', get_template_directory_uri() . $base . 'editor.css', [], filemtime(get_template_directory() . $base . 'editor.css'));
    wp_register_script('gdaily-code-settings', false, [], null, true);
    wp_enqueue_script('gdaily-code-settings');
    wp_add_inline_script('gdaily-code-settings', 'window.gdailyCodeInserter = ' . wp_json_encode([
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('gdaily_code_highlight'),
        'formatterUrl' => get_template_directory_uri() . $base . 'prettier/',
    ]) . ';');
});

require_once __DIR__ . '/includes/highlight.php';
