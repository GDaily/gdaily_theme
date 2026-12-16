<?php
/**
 * Plugin Name: GDaily Editorial Foundation
 * Description: Article metadata, editorial checks and an opt-in news sitemap.
 */
defined('ABSPATH') || exit;

function gdaily_editorial_author_url($id): string {
    return get_permalink($id) . '#gdaily-author-' . (int) get_post_field('post_author', $id);
}

function gdaily_editorial_article($id): bool {
    return get_post_type($id) === 'post'
        && !(int) get_post_meta($id, '_gdaily_file_source_id', true);
}

add_action('add_meta_boxes', static function (): void {
    add_meta_box('gdaily-editorial', '文章資料與新聞資格', static function ($post): void {
        wp_nonce_field('gdaily_editorial', 'gdaily_editorial_nonce');
        $news = get_post_meta($post->ID, '_gdaily_news', true);
        echo '<p><label><input type="checkbox" name="gdaily_news" value="1" ' . checked($news, '1', false) . '> 本文為原創、具時效性的新聞報導</label></p>';
        echo '<p>軟體下載、教學與常青文章請勿勾選。勾選後才使用 NewsArticle 並納入最近兩日的新聞 sitemap。</p>';
        foreach (['source' => '參考來源網址（選填）', 'correction' => '更正說明（選填）'] as $key => $label) {
            echo '<p><label>' . esc_html($label) . '<br><input class="widefat" name="gdaily_' . esc_attr($key) . '" value="' . esc_attr(get_post_meta($post->ID, '_gdaily_' . $key, true)) . '"></label></p>';
        }
        $missing = [];
        if (!has_post_thumbnail($post)) $missing[] = '特色圖片（請確認授權及解析度）';
        if (!trim($post->post_excerpt)) $missing[] = '人工摘要（目前使用內文摘要）';
        if (!get_the_author_meta('description', $post->post_author)) $missing[] = '作者簡介';
        if (!get_the_author_meta('display_name', $post->post_author)) $missing[] = '作者署名';
        echo '<p>' . esc_html($missing ? '待補：' . implode('、', $missing) : '基本欄位已具備；請再確認內容與作者資訊真實。') . '</p>';
    }, 'post', 'normal', 'high');
});

add_action('save_post_post', static function ($id): void {
    if (wp_is_post_revision($id) || wp_is_post_autosave($id)
        || !current_user_can('edit_post', $id)
        || !isset($_POST['gdaily_editorial_nonce'])
        || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['gdaily_editorial_nonce'])), 'gdaily_editorial')) return;
    update_post_meta($id, '_gdaily_news', isset($_POST['gdaily_news']) ? '1' : '0');
    foreach (['source', 'correction'] as $key) {
        $value = isset($_POST['gdaily_' . $key]) ? wp_unslash($_POST['gdaily_' . $key]) : '';
        update_post_meta($id, '_gdaily_' . $key, $key === 'source' ? esc_url_raw($value, ['https', 'http']) : sanitize_textarea_field($value));
    }
});

function gdaily_editorial_description($id): string {
    $post = get_post($id);
    $text = $post->post_excerpt ?: strip_shortcodes($post->post_content);
    return wp_trim_words(wp_strip_all_tags($text, true), 55, '…');
}

function gdaily_editorial_schema($id): array {
    $post = get_post($id);
    $url = get_permalink($id);
    $data = [
        '@context' => 'https://schema.org',
        '@type' => get_post_meta($id, '_gdaily_news', true) === '1' ? 'NewsArticle' : 'Article',
        '@id' => $url . '#article', 'mainEntityOfPage' => $url,
        'headline' => wp_strip_all_tags(get_the_title($id)),
        'description' => gdaily_editorial_description($id),
        'datePublished' => get_post_time(DATE_W3C, true, $post),
        'dateModified' => get_post_modified_time(DATE_W3C, true, $post),
        'author' => [['@type' => 'Person', 'name' => get_the_author_meta('display_name', $post->post_author), 'url' => gdaily_editorial_author_url($id)]],
        'publisher' => ['@type' => 'Organization', 'name' => get_bloginfo('name'), 'url' => home_url('/')],
        'inLanguage' => get_bloginfo('language'),
    ];
    $image = wp_get_attachment_image_url(get_post_thumbnail_id($id), 'full');
    if ($image) $data['image'] = [$image];
    $logo = wp_get_attachment_image_url((int) get_theme_mod('custom_logo'), 'full');
    if ($logo) $data['publisher']['logo'] = ['@type' => 'ImageObject', 'url' => $logo];
    $categories = wp_get_post_categories($id, ['fields' => 'names']);
    if (!is_wp_error($categories) && $categories) $data['articleSection'] = implode(', ', $categories);
    return $data;
}

// Let existing SEO plugins own their graph; preserve their canonical and social tags.
add_filter('wpseo_schema_article', static function ($data) {
    $id = get_queried_object_id();
    if (gdaily_editorial_article($id)) $data['@type'] = get_post_meta($id, '_gdaily_news', true) === '1' ? 'NewsArticle' : 'Article';
    return $data;
});
add_filter('rank_math/json_ld', static function ($data) {
    $id = get_queried_object_id();
    if (is_singular('post') && gdaily_editorial_article($id)) {
        foreach ($data as &$node) {
            if (is_array($node) && in_array($node['@type'] ?? '', ['Article', 'BlogPosting', 'NewsArticle'], true)) {
                $node['@type'] = get_post_meta($id, '_gdaily_news', true) === '1' ? 'NewsArticle' : 'Article';
            }
        }
        unset($node);
    }
    return $data;
}, 99);
add_action('wp_head', static function (): void {
    $id = get_queried_object_id();
    if (!is_singular('post') || !gdaily_editorial_article($id) || post_password_required($id)) return;
    if (function_exists('gd_output_json_ld') || defined('WPSEO_VERSION') || defined('RANK_MATH_VERSION') || defined('AIOSEO_VERSION') || defined('SEOPRESS_VERSION')) return;
    echo '<script type="application/ld+json">' . wp_json_encode(gdaily_editorial_schema($id), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) . '</script>' . "\n";
});

function gdaily_editorial_render_info($id, bool $include_dates = true): string {
    if (!gdaily_editorial_article($id) || post_password_required($id)) return '';
    $author = (int) get_post_field('post_author', $id);
    $meta = '<aside class="gdaily-editorial" aria-label="文章資訊"><span>作者 <a rel="author" href="' . esc_url(gdaily_editorial_author_url($id)) . '">' . esc_html(get_the_author_meta('display_name', $author)) . '</a></span><span>發布 <time datetime="' . esc_attr(get_post_time(DATE_W3C, true, $id)) . '">' . esc_html(get_the_date('Y/m/d H:i', $id)) . '</time></span>';
    if (get_post_modified_time('U', true, $id) > get_post_time('U', true, $id)) {
        $meta .= '<span>更新 <time datetime="' . esc_attr(get_post_modified_time(DATE_W3C, true, $id)) . '">' . esc_html(get_post_modified_time('Y/m/d H:i', false, $id)) . '</time></span>';
    }
    $meta .= '</aside>';
    $footer = '';
    $source = get_post_meta($id, '_gdaily_source', true);
    $correction = get_post_meta($id, '_gdaily_correction', true);
    if ($source) $footer .= '<p>參考來源：<a href="' . esc_url($source) . '" rel="external">' . esc_html(wp_parse_url($source, PHP_URL_HOST)) . '</a></p>';
    if ($correction) $footer .= '<p>更正說明：' . esc_html($correction) . '</p>';
    $footer .= '<p id="gdaily-author-' . $author . '"><strong>作者：' . esc_html(get_the_author_meta('display_name', $author)) . '</strong></p>';
    $bio = get_the_author_meta('description', $author);
    if ($bio) $footer .= '<p class="gdaily-editorial-bio">關於作者：' . esc_html($bio) . '</p>';
    return ($include_dates ? $meta : '') . ($footer ? '<aside class="gdaily-editorial-footer" aria-label="作者與來源">' . $footer . '</aside>' : '');
}

add_filter('the_content', static function ($content) {
    // The active theme renders metadata after the body, ads and category/date row.
    if (get_template() === 'gdaily_theme') return $content;
    $id = get_the_ID();
    if (!is_singular('post') || !in_the_loop() || !is_main_query() || !gdaily_editorial_article($id) || post_password_required($id) || is_feed()) return $content;
    return $content . gdaily_editorial_render_info($id);
}, 40);

add_action('wp_head', static function (): void {
    if (!is_singular('post') || !gdaily_editorial_article(get_queried_object_id())) return;
    echo '<style id="gdaily-editorial-css">.gdaily-editorial{letter-spacing:normal;overflow-wrap:anywhere;display:flex;flex-wrap:wrap;gap:.5rem 1.25rem;font-size:.875rem;line-height:1.8;color:#4b5563;border-block:1px solid #d9dee5;padding:1rem 0;margin:0 0 1.75rem}.gdaily-editorial a,.gdaily-editorial-footer a{text-decoration:underline;text-underline-offset:.2em}.gdaily-editorial-footer{letter-spacing:normal;margin-top:.75rem;font-size:.875rem;line-height:1.8;color:#4b5563;overflow-wrap:anywhere}.gdaily-editorial-footer p{margin:.5rem 0}@media(max-width:600px){.gdaily-editorial{flex-direction:column;gap:.25rem}}.gdaily-article-meta{display:flex;align-items:center;gap:.5rem 1.25rem}.gdaily-article-meta>div:first-child{display:contents}.gdaily-meta-category{flex-shrink:0}.gdaily-meta-dates{gap:1rem;white-space:nowrap;flex-shrink:0}.gdaily-article-meta .gdaily-editorial-footer{display:flex;align-items:center;gap:.5rem 1rem;margin:0;min-width:0}.gdaily-article-meta .gdaily-editorial-footer p{margin:0}@media(max-width:767px){.gdaily-article-meta{flex-wrap:wrap;gap:.5rem 1rem}.gdaily-meta-dates{order:0;flex-basis:100%;gap:.75rem;font-size:12px}.gdaily-meta-category{order:1}.gdaily-article-meta .gdaily-editorial-footer{order:2;flex:1;flex-wrap:wrap}.gdaily-meta-dates>span{white-space:nowrap}.gdaily-meta-dates svg{flex-shrink:0}}</style>';
}, 99);

// No rewrite flush needed. Only explicitly classified news published in the last 48h.
add_action('template_redirect', static function (): void {
    if (wp_parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) !== wp_parse_url(home_url('/news-sitemap.xml'), PHP_URL_PATH)) return;
    if ((string) get_option('blog_public') !== '1') { status_header(404); exit; }
    $posts = get_posts([
        'post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => 1000,
        'has_password' => false, 'orderby' => 'date', 'order' => 'DESC',
        'meta_query' => [['key' => '_gdaily_news', 'value' => '1']],
        'date_query' => [['column' => 'post_date_gmt', 'after' => gmdate('Y-m-d H:i:s', time() - 48 * HOUR_IN_SECONDS), 'before' => gmdate('Y-m-d H:i:s')]],
    ]);
    status_header(200);
    nocache_headers();
    header('Content-Type: application/xml; charset=UTF-8');
    $xml = static fn($value) => htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:news="http://www.google.com/schemas/sitemap-news/0.9">';
    foreach ($posts as $post) {
        if (!gdaily_editorial_article($post->ID)) continue;
        if (get_post_meta($post->ID, '_yoast_wpseo_meta-robots-noindex', true) === '1'
            || in_array('noindex', (array) get_post_meta($post->ID, 'rank_math_robots', true), true)
            || get_post_meta($post->ID, '_seopress_robots_index', true) === 'yes') continue;
        $lang = strtolower(str_replace('_', '-', get_bloginfo('language')));
        $lang = str_starts_with($lang, 'zh') ? (preg_match('/(tw|hk|hant)/', $lang) ? 'zh-tw' : 'zh-cn') : explode('-', $lang)[0];
        echo '<url><loc>' . $xml(get_permalink($post)) . '</loc><news:news><news:publication><news:name>' . $xml(get_bloginfo('name')) . '</news:name><news:language>' . $xml($lang) . '</news:language></news:publication><news:publication_date>' . $xml(get_post_time(DATE_W3C, true, $post)) . '</news:publication_date><news:title>' . $xml(get_the_title($post)) . '</news:title></news:news></url>';
    }
    echo '</urlset>';
    exit;
}, 0);

// Integrate the active theme's graph instead of emitting a second Article.
add_filter('gdaily_seo_graph', static function ($graph) {
    $id = get_queried_object_id();
    if (!is_singular('post') || !gdaily_editorial_article($id) || post_password_required($id)) return $graph;
    $schema = gdaily_editorial_schema($id);
    unset($schema['@context']);
    foreach ($graph as &$node) {
        if (($node['@type'] ?? '') === 'Person') {
            $node['@id'] = gdaily_editorial_author_url($id);
            $node['url'] = gdaily_editorial_author_url($id);
        }
        if (($node['@type'] ?? '') === 'WebPage') $node['author'] = ['@id' => gdaily_editorial_author_url($id)];
    }
    unset($node);
    $graph[] = $schema;
    return $graph;
});
add_action('after_setup_theme', static function (): void {
    if (function_exists('gd_output_meta_tags')) remove_action('wp_head', 'rel_canonical');
}, 99);
