<?php
namespace GDaily\Comments;

defined('ABSPATH') || exit;

add_action('admin_post_nopriv_gdaily_comment_login', __NAMESPACE__ . '\start_login');
add_action('admin_post_nopriv_gdaily_comment_callback', __NAMESPACE__ . '\finish_login');

function request_value(string $key): string
{
    $value = $_GET[$key] ?? '';
    return is_string($value) ? wp_unslash($value) : '';
}

function login_error(): never
{
    wp_die('社群登入未完成，請返回文章後再試一次。', '留言登入', ['response' => 400]);
}

function provider_callback(): string
{
    return add_query_arg('action', 'gdaily_comment_callback', admin_url('admin-post.php'));
}

function provider_json(array|\WP_Error $response): array
{
    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
        login_error();
    }

    $data = json_decode(wp_remote_retrieve_body($response), true);
    if (!is_array($data)) {
        login_error();
    }

    return $data;
}

function cookie_options(int $expires): array
{
    return [
        'expires' => $expires,
        'path' => wp_parse_url(admin_url('admin-post.php'), PHP_URL_PATH),
        'secure' => is_ssl(),
        'httponly' => true,
        'samesite' => 'Lax',
    ];
}

function start_login(): void
{
    nocache_headers();

    $provider = request_value('provider');
    if (!in_array($provider, ['google', 'telegram', 'github'], true)) {
        login_error();
    }

    $post_id = absint(request_value('post_id'));
    $post = $post_id ? get_post($post_id) : null;
    if (!$post || $post->post_status !== 'publish' || !comments_open($post) || post_password_required($post)) {
        login_error();
    }

    $state = bin2hex(random_bytes(32));
    $verifier = bin2hex(random_bytes(32));
    set_transient('gdaily_comment_login_' . $state, [
        'post' => $post->ID,
        'provider' => $provider,
        'verifier' => $verifier,
        'telegram_oidc' => $provider === 'telegram' && telegram_oidc_enabled(),
    ], 10 * MINUTE_IN_SECONDS);
    setcookie('gdaily_comment_state', $state, cookie_options(time() + 10 * MINUTE_IN_SECONDS));

    if ($provider === 'github' && getenv('GITHUB_CLIENT_ID') && getenv('GITHUB_CLIENT_SECRET')) {
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        wp_redirect('https://github.com/login/oauth/authorize?' . http_build_query([
            'client_id' => getenv('GITHUB_CLIENT_ID'),
            'redirect_uri' => provider_callback(),
            'scope' => '',
            'state' => $state,
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ], '', '&', PHP_QUERY_RFC3986));
        exit;
    }

    if ($provider === 'telegram' && telegram_oidc_enabled()) {
        start_telegram_oidc($state, $verifier, request_value('mode') === 'qr');
    }

    if ($provider === 'google' && getenv('GOOGLE_CLIENT_ID') && getenv('GOOGLE_CLIENT_SECRET')) {
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        wp_redirect('https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
            'client_id' => getenv('GOOGLE_CLIENT_ID'),
            'response_type' => 'code',
            'scope' => 'openid profile',
            'redirect_uri' => provider_callback(),
            'state' => $state,
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ], '', '&', PHP_QUERY_RFC3986));
        exit;
    }

    if ($provider !== 'telegram' || !getenv('TELEGRAM_BOT_TOKEN')) {
        login_error();
    }

    $bot = provider_json(wp_remote_get(
        'https://api.telegram.org/bot' . getenv('TELEGRAM_BOT_TOKEN') . '/getMe',
        ['timeout' => 6, 'redirection' => 0]
    ));
    $username = $bot['result']['username'] ?? '';
    if (!is_string($username) || !preg_match('/\A[A-Za-z0-9_]+\z/', $username)) {
        login_error();
    }

    header('Content-Type: text/html; charset=UTF-8');
    header('Referrer-Policy: no-referrer');
    ?>
    <!doctype html>
    <html lang="zh-Hant">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>使用 Telegram 登入</title>
    <h1>使用 Telegram 登入</h1>
    <script src="https://telegram.org/js/telegram-widget.js?22" async
        data-telegram-login="<?php echo esc_attr($username); ?>"
        data-size="large"
        data-auth-url="<?php echo esc_url(add_query_arg('state', $state, provider_callback())); ?>"></script>
    <p><a href="<?php echo esc_url(get_permalink($post) . '#comments'); ?>">返回留言</a></p>
    </html>
    <?php
    exit;
}

function google_profile(string $verifier): array
{
    $code = request_value('code');
    if ($code === '') {
        login_error();
    }

    $token = provider_json(wp_remote_post('https://oauth2.googleapis.com/token', [
        'timeout' => 8,
        'redirection' => 0,
        'body' => [
            'grant_type' => 'authorization_code',
            'client_id' => getenv('GOOGLE_CLIENT_ID'),
            'client_secret' => getenv('GOOGLE_CLIENT_SECRET'),
            'code' => $code,
            'redirect_uri' => provider_callback(),
            'code_verifier' => $verifier,
        ],
    ]));
    if (!is_string($token['access_token'] ?? null) || $token['access_token'] === '') {
        login_error();
    }

    $profile = provider_json(wp_remote_get('https://openidconnect.googleapis.com/v1/userinfo', [
        'timeout' => 8,
        'redirection' => 0,
        'headers' => ['Authorization' => 'Bearer ' . $token['access_token']],
    ]));

    return [$profile['sub'] ?? '', $profile['name'] ?? 'Google 使用者'];
}

function telegram_profile(): array
{
    $fields = [];
    foreach (['auth_date', 'first_name', 'id', 'last_name', 'photo_url', 'username'] as $key) {
        if (isset($_GET[$key])) {
            $fields[$key] = request_value($key);
        }
    }

    $signed = [];
    foreach ($fields as $key => $value) {
        if (strpbrk($value, "\r\n") !== false) {
            login_error();
        }
        $signed[] = "$key=$value";
    }

    $token = getenv('TELEGRAM_BOT_TOKEN');
    $timestamp = (int) ($fields['auth_date'] ?? 0);
    $id = $fields['id'] ?? '';
    if (!$token || abs(time() - $timestamp) > 300 || !ctype_digit($id)) {
        login_error();
    }

    $signature = hash_hmac('sha256', implode("\n", $signed), hash('sha256', $token, true));
    if (!hash_equals($signature, request_value('hash'))) {
        login_error();
    }

    return [$id, trim(($fields['first_name'] ?? '') . ' ' . ($fields['last_name'] ?? ''))];
}

function finish_login(): void
{
    nocache_headers();
    header('Referrer-Policy: no-referrer');

    $state = request_value('state');
    $cookie = $_COOKIE['gdaily_comment_state'] ?? '';
    if (!is_string($cookie) || !preg_match('/\A[a-f0-9]{64}\z/', $state) || !hash_equals($cookie, $state)) {
        login_error();
    }

    $key = 'gdaily_comment_login_' . $state;
    $session = get_transient($key);
    if (!is_array($session) || !delete_transient($key)) {
        login_error();
    }
    setcookie('gdaily_comment_state', '', cookie_options(time() - HOUR_IN_SECONDS));

    $provider = $session['provider'];
    [$subject, $name] = match ($provider) {
        'google' => google_profile($session['verifier']),
        'github' => github_profile($session['verifier']),
        'telegram' => !empty($session['telegram_oidc'])
            ? telegram_oidc_profile($session['verifier'], $state)
            : telegram_profile(),
        default => login_error(),
    };
    if (!is_string($subject) || !preg_match('/\A[A-Za-z0-9_.:-]{1,255}\z/', $subject)) {
        login_error();
    }

    $user = social_user($provider, $subject, $name);

    wp_set_current_user($user->ID);
    wp_set_auth_cookie($user->ID);
    do_action('wp_login', $user->user_login, $user);
    wp_safe_redirect(get_permalink($session['post']) . '#comments');
    exit;
}

function social_user(string $provider, string $subject, string $name): \WP_User
{
    $identity = hash('sha256', $provider . ':' . $subject);
    $login = 'gd_comment_' . substr($identity, 0, 40);
    $user = get_user_by('login', $login);
    if (!$user) {
        $user_id = wp_insert_user([
            'user_login' => $login,
            'user_pass' => wp_generate_password(40, true, true),
            'display_name' => sanitize_text_field(is_string($name) ? $name : '') ?: '社群使用者',
            'role' => 'subscriber',
            'meta_input' => ['_gdaily_comment_identity' => $identity],
        ]);
        if (is_wp_error($user_id)) {
            login_error();
        }
        $user = get_user_by('id', $user_id);
    }

    if (!$user || get_user_meta($user->ID, '_gdaily_comment_identity', true) !== $identity) {
        login_error();
    }

    return $user;
}


function github_profile(string $verifier): array
{
    $code = request_value('code');
    if ($code === '') {
        login_error();
    }

    $token = provider_json(wp_remote_post('https://github.com/login/oauth/access_token', [
        'timeout' => 8,
        'redirection' => 0,
        'headers' => ['Accept' => 'application/json'],
        'body' => [
            'client_id' => getenv('GITHUB_CLIENT_ID'),
            'client_secret' => getenv('GITHUB_CLIENT_SECRET'),
            'code' => $code,
            'redirect_uri' => provider_callback(),
            'code_verifier' => $verifier,
        ],
    ]));
    if (!is_string($token['access_token'] ?? null) || $token['access_token'] === '') {
        login_error();
    }

    $profile = provider_json(wp_remote_get('https://api.github.com/user', [
        'timeout' => 8,
        'redirection' => 0,
        'headers' => [
            'Authorization' => 'Bearer ' . $token['access_token'],
            'Accept' => 'application/vnd.github+json',
            'User-Agent' => 'GDaily-Comments',
        ],
    ]));
    $id = $profile['id'] ?? null;
    if ((!is_int($id) && !is_string($id)) || !ctype_digit((string) $id) || (int) $id <= 0) {
        login_error();
    }
    $name = $profile['name'] ?? $profile['login'] ?? 'GitHub 使用者';
    return [(string) $id, is_string($name) ? $name : 'GitHub 使用者'];
}
