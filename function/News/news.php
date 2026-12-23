<?php
/** Independent news posts. */
defined('ABSPATH') || exit;

add_action('init', static function (): void {
    register_post_type('gdaily_news', [
        'labels' => [
            'name' => '新聞',
            'singular_name' => '新聞',
            'add_new' => '新增新聞',
            'add_new_item' => '新增新聞',
            'edit_item' => '編輯新聞',
            'all_items' => '所有新聞',
        ],
        'public' => true,
        'show_in_rest' => true,
        'has_archive' => false,
        'rewrite' => ['slug' => 'news', 'with_front' => false],
        'supports' => ['title', 'editor', 'author', 'thumbnail', 'excerpt', 'comments', 'revisions'],
        'taxonomies' => ['category', 'post_tag'],
        'menu_icon' => 'dashicons-media-document',
    ]);
});

// Register the new permalink rules once, after the post type has been registered.
add_action('admin_init', static function (): void {
    if (get_option('gdaily_news_rewrite_version') !== '1' && current_user_can('manage_options')) {
        flush_rewrite_rules(false);
        update_option('gdaily_news_rewrite_version', '1');
    }
});

// News belongs alongside posts in the site's public lists and search results.
add_action('pre_get_posts', static function (WP_Query $query): void {
    if (is_admin() || !$query->is_main_query() || !($query->is_home() || $query->is_category() || $query->is_tag() || $query->is_search() || $query->is_author())) return;
    if (!$query->get('post_type')) $query->set('post_type', ['post', 'gdaily_news']);
});
