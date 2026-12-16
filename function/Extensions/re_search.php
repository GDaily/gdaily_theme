<?php
/*自定義搜尋功能 - 使用 gs 參數*/

// 前台舊搜尋網址統一導向自訂搜尋；後台文章列表仍使用 WordPress 的 s。
function block_default_search()
{
    if (!is_admin() && isset($_GET['s']) && !isset($_GET['gs']) && is_string($_GET['s'])) {
        $term = sanitize_text_field(wp_unslash($_GET['s']));
        if ($term === '') return;
        $args = ['gs' => $term];
        $paged = (int) get_query_var('paged');
        if ($paged > 1) $args['paged'] = $paged;
        wp_safe_redirect(add_query_arg($args, home_url('/')), 302);
        exit;
    }
}
add_action('template_redirect', 'block_default_search', 1);

// WordPress 官方前台工具列的搜尋框也使用 gs，不修改核心程式。
add_action('admin_bar_menu', static function ($admin_bar): void {
    if (is_admin()) return;
    $node = $admin_bar->get_node('search');
    if (!$node) return;
    $node->title = str_replace('name="s"', 'name="gs"', $node->title);
    $admin_bar->add_node((array) $node);
}, 10000);

// 攔截並處理 gs 參數的搜尋請求
function intercept_custom_search()
{
    // 只在主頁且有 gs 參數時觸發
    if (is_home() && isset($_GET['gs']) && get_custom_search_query() !== '') {
        $search_term = get_custom_search_query();

        // 載入搜尋模板
        global $wp_query;
        $wp_query = new WP_Query(array(
            's' => $search_term,
            'posts_per_page' => get_option('posts_per_page'),
            'paged' => get_query_var('paged') ? get_query_var('paged') : 1
        ));

        // 設置搜尋狀態
        $wp_query->is_search = true;
        $wp_query->is_home = false;

        // 載入搜尋模板
        include(get_template_directory() . '/search.php');
        exit;
    }
}
add_action('template_redirect', 'intercept_custom_search');

// 獲取自定義搜尋關鍵字
function get_custom_search_query()
{
    if (isset($_GET['gs'])) {
        return is_string($_GET['gs']) ? sanitize_text_field(wp_unslash($_GET['gs'])) : '';
    }
    return get_search_query();
}
