<?php
namespace GDaily\Comments;

defined('ABSPATH') || exit;

function telegram_oidc_enabled(): bool
{
    return (bool) getenv('TELEGRAM_CLIENT_ID') && (bool) getenv('TELEGRAM_CLIENT_SECRET');
}

function start_telegram_oidc(string $state, string $verifier, bool $qr): never
{
    $params = [
        'client_id' => getenv('TELEGRAM_CLIENT_ID'),
        'redirect_uri' => provider_callback(),
        'response_type' => 'code',
        'scope' => 'openid profile',
        'state' => $state,
        'nonce' => $state,
        'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
        'code_challenge_method' => 'S256',
    ];
    if ($qr) {
        // Used by Telegram's own QR selection link on the authorization page.
        $params['force_qr'] = '1';
    }
    wp_redirect('https://oauth.telegram.org/auth?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986));
    exit;
}

function oidc_decode(string $value): string
{
    if ($value === '' || !preg_match('/\A[A-Za-z0-9_-]+\z/', $value)) {
        login_error();
    }
    $decoded = base64_decode(strtr($value, '-_', '+/'), true);
    if ($decoded === false) {
        login_error();
    }
    return $decoded;
}

/** Encode an ASN.1 value for the RSA public key returned by Telegram JWKS. */
function oidc_der(int $tag, string $value): string
{
    $length = strlen($value);
    $encoded = '';
    for ($remaining = $length; $remaining > 0; $remaining >>= 8) {
        $encoded = chr($remaining & 255) . $encoded;
    }
    return chr($tag) . ($length < 128 ? chr($length) : chr(128 | strlen($encoded)) . $encoded) . $value;
}

function telegram_oidc_claims(string $jwt, string $nonce): array
{
    $parts = explode('.', $jwt);
    if (count($parts) !== 3) {
        login_error();
    }
    [$header, $payload, $signature] = $parts;
    $meta = json_decode(oidc_decode($header), true);
    $claims = json_decode(oidc_decode($payload), true);
    if (!is_array($meta) || !is_array($claims) || ($meta['alg'] ?? '') !== 'RS256'
        || !is_string($meta['kid'] ?? null)) {
        login_error();
    }

    $keys = get_transient('gdaily_telegram_oidc_jwks');
    if (!is_array($keys) || !in_array($meta['kid'], array_column($keys, 'kid'), true)) {
        $jwks = provider_json(wp_remote_get('https://oauth.telegram.org/.well-known/jwks.json', [
            'timeout' => 8, 'redirection' => 0,
        ]));
        $keys = $jwks['keys'] ?? [];
        if (!is_array($keys)) {
            login_error();
        }
        set_transient('gdaily_telegram_oidc_jwks', $keys, HOUR_IN_SECONDS);
    }

    $key = null;
    foreach ($keys as $candidate) {
        if (($candidate['kid'] ?? '') === $meta['kid'] && ($candidate['kty'] ?? '') === 'RSA'
            && ($candidate['alg'] ?? '') === 'RS256') {
            $key = $candidate;
            break;
        }
    }
    if (!$key || !is_string($key['n'] ?? null) || !is_string($key['e'] ?? null)) {
        login_error();
    }
    $modulus = oidc_decode($key['n']);
    $exponent = oidc_decode($key['e']);
    // DER INTEGER values must stay positive.
    $rsa = oidc_der(48, oidc_der(2, "\0" . $modulus) . oidc_der(2, $exponent));
    $algorithm = hex2bin('300d06092a864886f70d0101010500');
    $public = oidc_der(48, $algorithm . oidc_der(3, "\0" . $rsa));
    $pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($public), 64, "\n")
        . "-----END PUBLIC KEY-----\n";
    if (openssl_verify($header . '.' . $payload, oidc_decode($signature), $pem, OPENSSL_ALGO_SHA256) !== 1) {
        login_error();
    }

    $audience = $claims['aud'] ?? '';
    $client = (string) getenv('TELEGRAM_CLIENT_ID');
    $valid_audience = is_array($audience)
        ? in_array($client, $audience, true) && ($claims['azp'] ?? '') === $client
        : is_string($audience) && hash_equals($client, $audience);
    if (($claims['iss'] ?? '') !== 'https://oauth.telegram.org' || !$valid_audience
        || !is_int($claims['exp'] ?? null) || $claims['exp'] <= time()
        || !is_int($claims['iat'] ?? null) || $claims['iat'] > time() + 60
        || (isset($claims['nbf']) && (!is_int($claims['nbf']) || $claims['nbf'] > time() + 60))
        || !is_string($claims['nonce'] ?? null) || !hash_equals($nonce, $claims['nonce'])
        || !is_string($claims['sub'] ?? null) || $claims['sub'] === '') {
        login_error();
    }
    return $claims;
}

function telegram_oidc_profile(string $verifier, string $nonce): array
{
    $code = request_value('code');
    if ($code === '') {
        login_error();
    }
    $response = provider_json(wp_remote_post('https://oauth.telegram.org/token', [
        'timeout' => 8,
        'redirection' => 0,
        'headers' => [
            'Authorization' => 'Basic ' . base64_encode(getenv('TELEGRAM_CLIENT_ID') . ':' . getenv('TELEGRAM_CLIENT_SECRET')),
        ],
        'body' => [
            'grant_type' => 'authorization_code',
            'client_id' => getenv('TELEGRAM_CLIENT_ID'),
            'code' => $code,
            'redirect_uri' => provider_callback(),
            'code_verifier' => $verifier,
        ],
    ]));
    if (!is_string($response['id_token'] ?? null)) {
        login_error();
    }
    $claims = telegram_oidc_claims($response['id_token'], $nonce);
    // The profile id is the Bot API user id. OIDC sub can have a different value.
    $id = $claims['id'] ?? null;
    if ((!is_int($id) && !is_string($id)) || !ctype_digit((string) $id) || (int) $id <= 0) {
        login_error();
    }
    return [(string) $id, is_string($claims['name'] ?? null) ? $claims['name'] : 'Telegram 使用者'];
}
