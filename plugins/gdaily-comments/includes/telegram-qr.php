<?php
namespace GDaily\Comments;

defined('ABSPATH') || exit;

add_action('admin_post_nopriv_gdaily_telegram_qr', __NAMESPACE__ . '\qr_page');
add_action('admin_post_nopriv_gdaily_telegram_qr_status', __NAMESPACE__ . '\qr_status');
add_action('admin_post_nopriv_gdaily_telegram_qr_finish', __NAMESPACE__ . '\qr_finish');

function qr_key(string $token): string
{
    return 'gdaily_qr_' . hash('sha256', $token);
}

function qr_enabled(): bool
{
    return getenv('GDAILY_TELEGRAM_QR_ENABLED') === '1' && (bool) getenv('TELEGRAM_WEBHOOK_SECRET');
}

function bot_request(string $method, array $body): array
{
    $response = provider_json(wp_remote_post(
        'https://api.telegram.org/bot' . getenv('TELEGRAM_BOT_TOKEN') . '/' . $method,
        ['timeout' => 8, 'redirection' => 0, 'body' => $body]
    ));
    if (empty($response['ok'])) {
        login_error();
    }
    return $response;
}

function qr_session(string $token): array
{
    $browser = $_COOKIE['gdaily_qr_browser'] ?? '';
    if (!qr_enabled() || !preg_match('/\A[a-f0-9]{48}\z/', $token) || !is_string($browser)) {
        login_error();
    }
    $session = get_transient(qr_key($token));
    if (!is_array($session) || !hash_equals($session['browser'], hash('sha256', $browser))) {
        login_error();
    }
    return $session;
}

function qr_page(): void
{
    nocache_headers();
    header('Referrer-Policy: no-referrer');
    header('X-Frame-Options: DENY');
    if (!qr_enabled()) {
        login_error();
    }
    $post_id = absint(request_value('post_id'));
    $post = $post_id ? get_post($post_id) : null;
    if (!$post || $post->post_status !== 'publish' || !comments_open($post) || post_password_required($post)) {
        login_error();
    }
    $bot = bot_request('getMe', []);
    $username = $bot['result']['username'] ?? '';
    if (!is_string($username) || !preg_match('/\A[A-Za-z0-9_]+\z/', $username)) {
        login_error();
    }
    $token = bin2hex(random_bytes(24));
    $browser = bin2hex(random_bytes(32));
    $code = (string) random_int(100000, 999999);
    set_transient(qr_key($token), [
        'post' => $post_id,
        'browser' => hash('sha256', $browser),
        'code' => $code,
        'expires' => time() + 300,
    ], 300);
    setcookie('gdaily_qr_browser', $browser, cookie_options(time() + 300));
    $link = 'https://t.me/' . $username . '?start=login_' . $token;
    header('Content-Type: text/html; charset=UTF-8');
    ?>
    <!doctype html><html lang="zh-Hant"><head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Telegram 掃碼登入</title>
    <link rel="stylesheet" href="<?php echo esc_url(get_theme_file_uri('plugins/gdaily-comments/assets/telegram-qr.css')); ?>">
    </head><body><main>
    <h1>Telegram 掃碼登入</h1>
    <p>用手機掃碼，在 Telegram 點選開始，再確認登入。</p>
    <div id="telegram-qr" data-link="<?php echo esc_attr($link); ?>"></div>
    <p>請核對 Bot 顯示的驗證碼 <strong><?php echo esc_html($code); ?></strong></p>
    <p id="qr-status" role="status">等待確認，五分鐘內有效。</p>
    <a href="<?php echo esc_url($link); ?>" target="_blank" rel="noopener noreferrer">在 Telegram 開啟</a>
    <form id="qr-finish" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
    <input type="hidden" name="action" value="gdaily_telegram_qr_finish">
    <input type="hidden" name="token" value="<?php echo esc_attr($token); ?>">
    </form>
    <p><a href="<?php echo esc_url(get_permalink($post) . '#comments'); ?>">返回留言</a></p>
    </main>
    <script src="<?php echo esc_url(get_theme_file_uri('plugins/gdaily-comments/assets/qrcode.min.js')); ?>"></script>
    <script src="<?php echo esc_url(add_query_arg('ver', filemtime(__DIR__ . '/../assets/telegram-qr.js'), get_theme_file_uri('plugins/gdaily-comments/assets/telegram-qr.js'))); ?>" defer></script>
    </body></html>
    <?php
    exit;
}

function qr_status(): void
{
    nocache_headers();
    $session = qr_session(request_value('token'));
    wp_send_json(['approved' => isset($session['user']), 'expires' => $session['expires']]);
}

function qr_finish(): void
{
    nocache_headers();
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !is_string($_POST['token'] ?? null)) {
        login_error();
    }
    $token = wp_unslash($_POST['token']);
    $session = qr_session($token);
    if (!isset($session['user']) || !delete_transient(qr_key($token))) {
        login_error();
    }
    $profile = $session['user'];
    $user = social_user('telegram', (string) $profile['id'], $profile['name']);
    setcookie('gdaily_qr_browser', '', cookie_options(time() - HOUR_IN_SECONDS));
    wp_set_current_user($user->ID);
    wp_set_auth_cookie($user->ID);
    do_action('wp_login', $user->user_login, $user);
    wp_safe_redirect(get_permalink($session['post']) . '#comments');
    exit;
}

// Permit the signed bot callback through sites that restrict anonymous REST access.
add_filter('rest_authentication_errors', static function ($result) {
    $route = $GLOBALS['wp']->query_vars['rest_route'] ?? '';
    $secret = getenv('TELEGRAM_WEBHOOK_SECRET');
    $provided = $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '';
    if (qr_enabled() && $route === '/gdaily-comments/v1/telegram'
        && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
        && $secret && is_string($provided) && hash_equals($secret, $provided)) {
        return null;
    }
    return $result;
}, PHP_INT_MAX);

add_action('rest_api_init', static function (): void {
    register_rest_route('gdaily-comments/v1', '/telegram', [
        'methods' => 'POST',
        'permission_callback' => static function (\WP_REST_Request $request): bool {
            $secret = getenv('TELEGRAM_WEBHOOK_SECRET');
            return qr_enabled() && $secret
                && hash_equals($secret, $request->get_header('x-telegram-bot-api-secret-token'));
        },
        'callback' => __NAMESPACE__ . '\telegram_update',
    ]);
});

function telegram_update(\WP_REST_Request $request): \WP_REST_Response
{
    $data = $request->get_json_params();
    $message = $data['message'] ?? [];
    $query = $data['callback_query'] ?? [];
    $confirm = false;
    if (isset($message['text']) && is_string($message['text'])
        && preg_match('/\A\/start(?:@[A-Za-z0-9_]+)? login_([a-f0-9]{48})\z/', $message['text'], $match)) {
        $from = $message['from'] ?? [];
        $chat = $message['chat'] ?? [];
    } elseif (isset($query['data']) && is_string($query['data'])
        && preg_match('/\Aconfirm_([a-f0-9]{48})\z/', $query['data'], $match)) {
        $from = $query['from'] ?? [];
        $chat = $query['message']['chat'] ?? [];
        $confirm = true;
    } else {
        return new \WP_REST_Response(['ok' => true]);
    }
    if (($chat['type'] ?? '') !== 'private' || empty($from['id'])
        || (string) $chat['id'] !== (string) $from['id'] || !empty($from['is_bot'])) {
        return new \WP_REST_Response(['ok' => true]);
    }
    $key = qr_key($match[1]);
    // Serialize confirmation updates so retries cannot overwrite the first identity.
    $lock = $key . '_lock';
    if (!add_option($lock, time(), '', false)) {
        return new \WP_REST_Response(['ok' => false], 503);
    }
    try {
        $session = get_transient($key);
        if (!is_array($session) || isset($session['user']) || $session['expires'] <= time()) {
            return new \WP_REST_Response(['ok' => true]);
        }
        if ($confirm) {
            $session['user'] = [
                'id' => (string) $from['id'],
                'name' => sanitize_text_field(trim(($from['first_name'] ?? '') . ' ' . ($from['last_name'] ?? ''))),
            ];
            set_transient($key, $session, $session['expires'] - time());
            bot_request('answerCallbackQuery', [
                'callback_query_id' => $query['id'],
                'text' => '已確認，請回到原本的瀏覽器。',
            ]);
            bot_request('editMessageText', [
                'chat_id' => $chat['id'],
                'message_id' => $query['message']['message_id'],
                'text' => '登入已確認。請回到原本開啟 QR Code 的瀏覽器，頁面將自動完成登入。'
                    . "\n也可以點選下方按鈕返回文章留言。",
                'reply_markup' => wp_json_encode(['inline_keyboard' => [[[
                    'text' => '返回瀏覽器',
                    'url' => get_permalink($session['post']) . '#comments',
                ]]]]),
            ]);
        } else {
            bot_request('sendMessage', [
                'chat_id' => $chat['id'],
                'text' => '確認登入 ' . wp_parse_url(home_url(), PHP_URL_HOST)
                    . "\n驗證碼：" . $session['code']
                    . "\n請與電腦頁面核對，只確認自己發起的登入。",
                'reply_markup' => wp_json_encode(['inline_keyboard' => [[[
                    'text' => '確認登入',
                    'callback_data' => 'confirm_' . $match[1],
                ]]]]),
            ]);
        }
    } finally {
        delete_option($lock);
    }
    return new \WP_REST_Response(['ok' => true]);
}
