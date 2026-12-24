<?php
namespace GDaily\Comments;

defined('ABSPATH') || exit;

require_once __DIR__ . '/includes/social-login.php';
require_once __DIR__ . '/includes/telegram-oidc.php';
require_once __DIR__ . '/includes/telegram-qr.php';

add_action('wp_enqueue_scripts', static function (): void {
    if (!is_singular() || post_password_required() || (!comments_open() && !get_comments_number())) {
        return;
    }

    if (comments_open() && get_option('thread_comments')) {
        wp_enqueue_script('comment-reply');
    }

    wp_enqueue_style(
        'gdaily-comments',
        get_theme_file_uri('plugins/gdaily-comments/assets/comments.css'),
        [],
        (string) filemtime(__DIR__ . '/assets/comments.css')
    );
});

add_filter('style_loader_tag', static function (string $html, string $handle): string {
    if ($handle !== 'gdaily-comments') {
        return $html;
    }

    $tag = new \WP_HTML_Tag_Processor($html);
    if (!$tag->next_tag('LINK')) {
        return $html;
    }

    $tag->set_attribute('media', 'print');
    $tag->set_attribute('onload', "this.onload=null;this.media='all'");

    return $tag->get_updated_html() . '<noscript>' . $html . '</noscript>';
}, 10, 2);

add_filter('comment_form_defaults', static function (array $defaults): array {
    $count = number_format_i18n(get_comments_number());
    $defaults['title_reply_before'] = '<div class="gdaily-comments-heading"><span class="gdaily-comment-count">'
        . esc_html($count . ' 則留言') . '</span><h3 id="reply-title" class="comment-reply-title">';
    $defaults['title_reply_after'] = '</h3></div>';
    return $defaults;
});

add_action('comment_form_top', static function (): void {
    if (is_user_logged_in()) {
        return;
    }

    $providers = [];
    if (getenv('GOOGLE_CLIENT_ID') && getenv('GOOGLE_CLIENT_SECRET')) {
        $providers['google'] = '使用 Google 登入';
    }
    if (telegram_oidc_enabled() || getenv('TELEGRAM_BOT_TOKEN')) {
        $providers['telegram'] = 'Telegram 網頁登入';
    }
    if (getenv('GITHUB_CLIENT_ID') && getenv('GITHUB_CLIENT_SECRET')) {
        $providers['github'] = '使用 GitHub 登入';
    }
    if (!$providers) {
        return;
    }

    echo '<div class="gdaily-comment-login">';
    foreach ($providers as $provider => $label) {
        $url = add_query_arg([
            'action' => 'gdaily_comment_login',
            'provider' => $provider,
            'post_id' => get_queried_object_id(),
        ], admin_url('admin-post.php'));
        $logo = $provider === 'google'
            ? '<img class="gdaily-login-icon" src="' . esc_url(get_theme_file_uri("plugins/gdaily-comments/assets/google-4aff81994f.svg")) . '" alt="" aria-hidden="true" width="20" height="20">'
            : '<img class="gdaily-login-icon" src="' . esc_url(get_theme_file_uri("plugins/gdaily-comments/assets/telegram-e09c9405c8.svg")) . '" alt="" aria-hidden="true" width="20" height="20">';
        if ($provider === 'github') {
            $logo = '<span class="gd-icon gd-icon-github gdaily-login-icon" aria-hidden="true"></span>';
        }
        if ($provider === 'telegram' && (telegram_oidc_enabled() || qr_enabled())) {
            $handle = 'gdaily-comment-login-menu';
            if (!wp_script_is($handle, 'enqueued')) {
                wp_register_script($handle, false, [], null, true);
                wp_add_inline_script($handle, file_get_contents(__DIR__ . '/assets/login-menu.js'));
                wp_enqueue_script($handle);
            }

            $qr_url = add_query_arg([
                'action' => telegram_oidc_enabled() ? 'gdaily_comment_login' : 'gdaily_telegram_qr',
                'provider' => 'telegram',
                'mode' => 'qr',
                'post_id' => get_queried_object_id(),
            ], admin_url('admin-post.php'));
            echo '<details class="gdaily-telegram-choice">';
            printf('<summary>%s<span>Telegram 登入</span></summary>', $logo);
            echo '<div class="gdaily-telegram-options">';
            printf('<a href="%s" rel="nofollow">網頁登入</a>', esc_url($url));
            printf('<a href="%s" rel="nofollow">掃 QR Code</a>', esc_url($qr_url));
            echo '</div></details>';
        } else {
            printf('<a href="%s" rel="nofollow">%s<span>%s</span></a>', esc_url($url), $logo, esc_html($label));
        }
    }
    echo '</div>';
});

add_filter('comment_text', static function (string $text): string {
    $tags = new \WP_HTML_Tag_Processor($text);
    while ($tags->next_tag('a')) {
        $href = $tags->get_attribute('href');
        if (!is_string($href) || !preg_match('~^(?:https?:)?//~i', $href)) {
            continue;
        }
        $absolute_href = str_starts_with($href, '//') ? 'https:' . $href : $href;
        if (wp_is_internal_link($absolute_href)) {
            continue;
        }
        $rel = preg_split('/\s+/', trim((string) $tags->get_attribute('rel')), -1, PREG_SPLIT_NO_EMPTY);
        if (!in_array('nofollow', array_map('strtolower', $rel), true)) {
            $rel[] = 'nofollow';
            $tags->set_attribute('rel', implode(' ', $rel));
        }
    }
    return $tags->get_updated_html();
}, 20);

function render_comment(\WP_Comment $comment, array $args, int $depth): void
{
    $id = (int) $comment->comment_ID;
    $name = trim(get_comment_author($comment));
    preg_match('/\X/u', $name, $initial);
    $letter = mb_strtoupper($initial[0] ?? '?', 'UTF-8');
    ?>
    <li id="comment-<?php echo $id; ?>" <?php comment_class('gdaily-comment', $comment); ?>>
        <article id="div-comment-<?php echo $id; ?>" class="gdaily-comment-body">
            <header>
                <span class="gdaily-avatar" aria-hidden="true">
                    <span><?php echo esc_html($letter); ?></span>
                    <?php echo get_avatar($comment, 40, 'blank', '', ['loading' => 'lazy']); ?>
                </span>
                <div class="gdaily-comment-author"><strong><?php echo esc_html(get_comment_author($comment)); ?></strong>
                <?php if ($comment->user_id && (int) $comment->user_id === (int) get_post_field('post_author', $comment->comment_post_ID)): ?><span class="gdaily-author-badge">作者</span><?php endif; ?>
                <a href="<?php echo esc_url(get_comment_link($comment)); ?>">
                    <time datetime="<?php echo esc_attr(get_comment_date(DATE_W3C, $comment)); ?>">
                        <?php echo esc_html(get_comment_date('', $comment)); ?>
                    </time>
                </a>
            </div>
            <?php comment_reply_link(array_merge($args, ['add_below' => 'div-comment', 'depth' => $depth]), $comment); ?>
            </header>
            <?php if ($comment->comment_approved === '0'): ?>
                <p><?php esc_html_e('Your comment is awaiting moderation.'); ?></p>
            <?php endif; ?>
            <div class="gdaily-comment-text"><?php comment_text($comment); ?></div>
        </article>
    <?php
    // Walker_Comment appends the children list and closes the list item.
}
