<?php
namespace GDaily\CodeInserter;

defined('ABSPATH') || exit;

const LANGUAGES = ['bash', 'css', 'javascript', 'json', 'php', 'python', 'sql', 'xml', 'yaml', 'java', 'c', 'cpp', 'csharp', 'go', 'rust', 'typescript'];
const CODE_PATTERN = '~<pre\b(?=[^>]*\bclass=["\'][^"\']*\bgdaily-code-block\b)[^>]*>\s*<code\b([^>]*)>(.*?)</code>\s*</pre>~is';

function highlight_code(string $code, string $language): array
{
    $plain = ['language' => 'plaintext', 'html' => esc_html($code)];
    if ($language === 'plaintext' || strlen($code) > 50000 || !class_exists(\Highlight\Highlighter::class)) {
        return $plain;
    }
    if ($language !== 'auto' && !in_array($language, LANGUAGES, true)) {
        return $plain;
    }
    try {
        $highlighter = new \Highlight\Highlighter();
        $result = $language === 'auto' ? $highlighter->highlightAuto($code, LANGUAGES) : $highlighter->highlight($language, $code);
        $colors = [
            'keyword' => '#c4a7ff', 'selector-tag' => '#c4a7ff', 'literal' => '#c4a7ff',
            'string' => '#a8d997', 'regexp' => '#a8d997', 'attr' => '#8fc7ff',
            'attribute' => '#8fc7ff', 'property' => '#8fc7ff', 'number' => '#ffc58f',
            'built_in' => '#80d4c5', 'type' => '#80d4c5', 'title' => '#8fc7ff',
            'function' => '#8fc7ff', 'name' => '#ffaaa5', 'tag' => '#ffaaa5',
            'comment' => '#9caec4', 'quote' => '#9caec4', 'meta' => '#e9c889',
            'variable' => '#ffb3ae', 'params' => '#e5edf8', 'symbol' => '#ffc58f',
        ];
        $html = preg_replace_callback('/<span class="([a-zA-Z0-9_ -]+)">/', static function (array $match) use ($colors): string {
            foreach (explode(' ', $match[1]) as $class) {
                $key = preg_replace('/^hljs-/', '', $class);
                if (isset($colors[$key])) {
                    return '<span style="color:' . $colors[$key] . '">';
                }
            }
            return '<span>';
        }, $result->value);
        return ['language' => $result->language ?: 'plaintext', 'html' => $html];
    } catch (\Throwable $error) {
        return $plain;
    }
}

add_action('wp_ajax_gdaily_code_highlight', static function (): void {
    check_ajax_referer('gdaily_code_highlight', 'nonce');
    if (!current_user_can('edit_posts')) {
        wp_send_json_error(['message' => '沒有編輯文章的權限。'], 403);
    }
    $code = isset($_POST['code']) && is_string($_POST['code']) ? wp_unslash($_POST['code']) : '';
    $language = isset($_POST['language']) && is_string($_POST['language']) ? sanitize_key(wp_unslash($_POST['language'])) : 'auto';
    if (strlen($code) > 50000) {
        wp_send_json_error(['message' => '程式碼超過 50 KB，無法預覽高亮。'], 400);
    }
    wp_send_json_success(highlight_code($code, $language));
});

// Protect shortcode examples before WordPress processes article shortcodes.
add_filter('the_content', static function (string $content): string {
    return preg_replace_callback(CODE_PATTERN, static function (array $match): string {
        return str_replace(['[', ']'], ['&#91;', '&#93;'], $match[0]);
    }, $content);
}, 7);
