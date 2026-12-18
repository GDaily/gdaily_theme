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
            ? '<svg aria-hidden="true" viewBox="0 0 48 48"><path fill="#4285F4" d="M43.6 20.5H24v8h11.2C33.8 33.2 29.5 36 24 36a12 12 0 1 1 8.5-20.5l5.7-5.7A20 20 0 1 0 44 24c0-1.2-.1-2.4-.4-3.5Z"/><path fill="#34A853" d="m6.3 33.1 6.5-5A12 12 0 0 0 24 36c3 0 5.6-.9 7.6-2.5l6.2 5.1A20 20 0 0 1 6.3 33.1Z"/><path fill="#FBBC05" d="m6.3 14.9 6.5 5a12 12 0 0 0 0 8.2l-6.5 5a20 20 0 0 1 0-18.2Z"/><path fill="#EA4335" d="m6.3 14.9 6.5 5A12 12 0 0 1 24 12c3.3 0 6.3 1.3 8.5 3.5l5.7-5.7A20 20 0 0 0 6.3 14.9Z"/></svg>'
            : '<svg aria-hidden="true" viewBox="0 0 24 24"><circle cx="12" cy="12" r="12" fill="#2AABEE"/><path fill="#fff" d="m18.5 6.2-2.4 11.3c-.2.8-.7 1-1.3.6l-3.7-2.7-1.8 1.7c-.2.2-.4.4-.7.4l.3-3.8 6.9-6.2c.3-.3-.1-.5-.5-.2l-8.5 5.4-3.6-1.1c-.8-.2-.8-.8.2-1.2l13.9-5.3c.6-.2 1.2.2 1 .9Z"/></svg>';
        if ($provider === 'github') {
            $logo = '<svg aria-hidden="true" viewBox="0 0 24 24" fill="currentColor"><path d="M12 .5a12 12 0 0 0-3.8 23.4c.6.1.8-.3.8-.6v-2.3c-3.3.7-4-1.4-4-1.4-.5-1.4-1.3-1.8-1.3-1.8-1.1-.7.1-.7.1-.7 1.2.1 1.8 1.2 1.8 1.2 1.1 1.8 2.8 1.3 3.5 1 .1-.8.4-1.3.8-1.6-2.7-.3-5.5-1.3-5.5-5.9 0-1.3.5-2.4 1.2-3.2-.1-.3-.5-1.5.1-3.2 0 0 1-.3 3.3 1.2a11.5 11.5 0 0 1 6 0C17.3 5.1 18.3 5.4 18.3 5.4c.6 1.7.2 2.9.1 3.2.8.8 1.2 1.9 1.2 3.2 0 4.6-2.8 5.6-5.5 5.9.4.4.8 1.1.8 2.2v3.4c0 .3.2.7.8.6A12 12 0 0 0 12 .5Z"/></svg>';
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
            printf('<a href="%s">網頁登入</a>', esc_url($url));
            printf('<a href="%s">掃 QR Code</a>', esc_url($qr_url));
            echo '</div></details>';
        } else {
            printf('<a href="%s">%s<span>%s</span></a>', esc_url($url), $logo, esc_html($label));
        }
    }
    echo '</div>';
});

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
