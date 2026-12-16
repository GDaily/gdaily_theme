<?php
/** Download archive routes; loaded by the GDaily theme. */
defined('ABSPATH') || exit;

add_action('init', static function (): void {
    register_post_type('gdaily_download', [
        'labels' => [
            'name' => '下載頁',
            'singular_name' => '下載頁',
            'add_new_item' => '新增下載頁',
            'edit_item' => '編輯下載頁',
        ],
        'public' => true,
        'hierarchical' => false,
        'show_in_rest' => true,
        'exclude_from_search' => true,
        'rewrite' => false,
        'supports' => ['title', 'editor', 'author', 'thumbnail', 'excerpt', 'revisions'],
        'taxonomies' => ['category'],
    ]);
});

function gdaily_file_legacy_download_id(string $path): int {
    $posts = get_posts([
        'post_type' => ['post', 'page'],
        'post_status' => 'publish',
        'meta_key' => '_gdaily_file_legacy_path',
        'meta_value' => $path,
        'posts_per_page' => 1,
        'fields' => 'ids',
    ]);
    return (int) ($posts[0] ?? 0);
}

function gdaily_file_numeric_alias_id(string $path): int {
    if (!preg_match('~^[0-9]+-[1-9][0-9]*$~D', $path)) {
        return 0;
    }
    $posts = get_posts([
        'post_type' => 'gdaily_download',
        'post_status' => 'publish',
        'meta_key' => '_gdaily_file_previous_numeric_slug',
        'meta_value' => $path,
        'posts_per_page' => 1,
        'fields' => 'ids',
    ]);
    return (int) ($posts[0] ?? 0);
}

// Keep new URLs routable and reserve paths still serving unconverted posts.
add_filter('wp_unique_post_slug', static function (string $slug, int $id, string $status, string $type): string {
    if ($type !== 'gdaily_download') {
        return $slug;
    }

    $base = preg_match('~^[a-z0-9][a-z0-9-]*$~D', $slug) && !in_array($slug, ['wp-admin', 'wp-json'], true)
        ? $slug
        : 'download';
    $candidate = $base;
    $suffix = 2;
    while (true) {
        $post = get_page_by_path($candidate, OBJECT, ['gdaily_download']);
        $legacyId = gdaily_file_legacy_download_id($candidate) ?: gdaily_file_numeric_alias_id($candidate);
        if ((!$post || (int) $post->ID === $id) && (!$legacyId || $legacyId === $id)) {
            return $candidate;
        }
        $ending = '-' . $suffix++;
        $candidate = wp_truncate_slug($base, 200 - strlen($ending)) . $ending;
    }
}, 10, 4);

add_action('wp_after_insert_post', static function (int $id, WP_Post $post): void {
    if ($post->post_type === 'gdaily_download' && $post->post_status === 'publish') {
        $category = get_category_by_slug('file');
        if ($category && !has_category((int) $category->term_id, $id)) {
            wp_set_post_categories($id, [(int) $category->term_id], true);
        }
    }
}, 10, 2);

add_action('parse_request', static function (WP $wp): void {
    // Preserve main-site links that used the original post ID and slug.
    if (($_SERVER['HTTP_X_GDAILY_FILE_ACCESS'] ?? '') !== 'public'
        && preg_match('~^([1-9][0-9]*)(?:/([^/]+))?$~D', $wp->request, $original)) {
        $post = get_post((int) $original[1]);
        if ($post && $post->post_type === 'gdaily_download' && $post->post_status === 'publish') {
            $slugs = get_post_meta($post->ID, '_wp_old_slug', false);
            $slugs[] = $post->post_name;
            if (!isset($original[2]) || in_array(rawurldecode($original[2]), array_map('rawurldecode', $slugs), true)) {
                $wp->query_vars = ['post_type' => 'gdaily_download', 'p' => $post->ID];
                return;
            }
        }
    }

    if ($wp->request === 'file' || preg_match('~^file/page/([1-9][0-9]*)$~D', $wp->request, $page)) {
        $wp->query_vars = [
            'category_name' => 'file',
            'post_type' => ['post', 'gdaily_download'],
            'paged' => (int) ($page[1] ?? 1),
        ];
        add_filter('redirect_canonical', '__return_false');
        return;
    }
    if (!preg_match('~^file/([a-z0-9][a-z0-9-]*)$~D', $wp->request, $match)) {
        return;
    }

    $id = gdaily_file_legacy_download_id($match[1]);
    if (!$id) {
        $download = get_page_by_path($match[1], OBJECT, ['gdaily_download']);
        if ((!$download || $download->post_status !== 'publish')
            && ($aliasId = gdaily_file_numeric_alias_id($match[1]))) {
            $download = get_post($aliasId);
        }
        if ($download && $download->post_status === 'publish') {
            $wp->query_vars = ['post_type' => 'gdaily_download', 'p' => (int) $download->ID];
            add_filter('redirect_canonical', '__return_false');
            return;
        }

        $wp->query_vars = ['error' => '404'];
        return;
    }

    $wp->query_vars = get_post_type($id) === 'page' ? ['page_id' => $id] : ['p' => $id];
    add_filter('redirect_canonical', '__return_false');
});

$gdaily_file_permalink = static function (string $url, $post): string {
    $legacyPath = get_post_meta(get_post($post)->ID, '_gdaily_file_legacy_path', true);
    return $legacyPath !== '' ? "https://file.gdaily.org/$legacyPath/" : $url;
};
add_filter('post_link', $gdaily_file_permalink, 10, 2);
add_filter('page_link', $gdaily_file_permalink, 10, 2);
add_filter('post_type_link', static function (string $url, WP_Post $post, bool $leaveName, bool $sample): string {
    if ($post->post_type !== 'gdaily_download' || (!$sample && $post->post_status !== 'publish')) {
        return $url;
    }
    $slug = $leaveName ? '%postname%' : $post->post_name;
    $oldSlug = get_post_meta($post->ID, '_gdaily_file_previous_numeric_slug', true);
    $trailingSlash = $oldSlug !== '' && preg_match('~^' . preg_quote($post->post_name, '~') . '-[1-9][0-9]*$~D', $oldSlug)
        ? ''
        : '/';
    return "https://file.gdaily.org/$slug$trailingSlash";
}, 10, 4);

add_filter('preview_post_link', static function (string $url, WP_Post $post): string {
    if ($post->post_type !== 'gdaily_download') {
        return $url;
    }
    parse_str(wp_parse_url($url, PHP_URL_QUERY) ?: '', $query);
    return add_query_arg(array_merge($query, [
        'post_type' => 'gdaily_download',
        'p' => $post->ID,
        'preview' => 'true',
    ]), home_url('/'));
}, 10, 2);

add_filter('category_link', static function (string $url, int $id): string {
    $term = get_term($id, 'category');
    return $term instanceof WP_Term && $term->slug === 'file' ? 'https://file.gdaily.org/' : $url;
}, 10, 2);

add_action('template_redirect', static function (): void {
    $request = $GLOBALS['wp']->request;
    if ($request === 'file' || str_starts_with($request, 'file/')) {
        // Only the file.gdaily.org virtual host sets this marker; the main host overwrites it.
        $publicProxy = ($_SERVER['HTTP_X_GDAILY_FILE_ACCESS'] ?? '') === 'public';
        if (is_singular('gdaily_download')) {
            $id = get_queried_object_id();
            $slug = get_post_field('post_name', $id);
            $oldSlug = get_post_meta($id, '_gdaily_file_previous_numeric_slug', true);
            if ($oldSlug !== '' && $request === "file/$oldSlug") {
                wp_redirect($publicProxy ? get_permalink($id) : "https://gdaily.org/file/$slug", 301);
                exit;
            }
        }
        if ($publicProxy) {
            return;
        }

        nocache_headers();
        $user = wp_get_current_user();
        $administrator = in_array('administrator', $user->roles, true)
            || (is_multisite() && is_super_admin($user->ID));
        if ($administrator) {
            return;
        }

        if (is_singular('gdaily_download')) {
            wp_redirect(get_permalink(), 302);
            exit;
        }

        $path = substr($request, strlen('file'));
        if (!preg_match('~^/[a-z0-9][a-z0-9-]*$|^/page/[1-9][0-9]*$~D', $path)) {
            $path = '';
        }
        wp_redirect('https://file.gdaily.org' . $path . '/', 302);
        exit;
    }

    if (is_404() && preg_match('~^[a-z0-9][a-z0-9-]*$~D', $request)) {
        $formerPages = get_posts([
            'post_type' => 'gdaily_download',
            'post_status' => 'publish',
            'meta_key' => '_gdaily_file_former_main_page_slug',
            'meta_value' => $request,
            'posts_per_page' => 1,
            'fields' => 'ids',
        ]);
        if ($formerPages) {
            wp_redirect(get_permalink($formerPages[0]), 302);
            exit;
        }
    }
    if (is_singular('gdaily_download') && !is_preview() && get_post_status() === 'publish') {
        wp_redirect(get_permalink(), 302);
        exit;
    }
    if (is_singular(['post', 'page'])) {
        $path = get_post_meta(get_queried_object_id(), '_gdaily_file_legacy_path', true);
        if ($path !== '') {
            wp_redirect('https://file.gdaily.org/' . rawurlencode($path) . '/', 302);
            exit;
        }
    }
    if (is_category('file')) {
        wp_redirect('https://file.gdaily.org/', 302);
        exit;
    }
}, -10);
