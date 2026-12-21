<?php
namespace GDaily\PostMedia;

defined('ABSPATH') || exit;

final class Admin {
    private const KEY = 'gdaily_post_media_settings';

    public static function boot(): void {
        add_action('add_meta_boxes_post', [self::class, 'box']);
        add_action('admin_enqueue_scripts', [self::class, 'assets']);
        add_action('wp_ajax_gdaily_post_media', [self::class, 'request']);
    }

    public static function box(\WP_Post $post): void {
        if ($post->post_status === 'auto-draft' || !current_user_can('upload_files')) return;
        add_meta_box('gdaily-post-media', '文章媒體', [self::class, 'render'], 'post', 'side');
    }

    public static function assets(string $hook): void {
        global $post;
        if ($hook !== 'post.php' || !$post || $post->post_type !== 'post' || !current_user_can('upload_files')) return;
        $file = dirname(__DIR__) . '/assets/admin.js';
        $url = get_theme_file_uri('/plugins/gdaily-post-media/assets/admin.js');
        $style = dirname(__DIR__) . '/assets/admin.css';
        wp_enqueue_style('gdaily-post-media', get_theme_file_uri('/plugins/gdaily-post-media/assets/admin.css'), [], (string) filemtime($style));
        require_once dirname(__DIR__, 2) . '/shared/AdminDialog.php';
        \GDaily\Shared\AdminDialog::enqueue();
        wp_enqueue_script('gdaily-post-media', $url, ['gdaily-admin-dialog'], (string) filemtime($file), true);
        wp_localize_script('gdaily-post-media', 'GDailyPostMedia', [
            'url' => admin_url('admin-ajax.php'),
            'post' => $post->ID,
            'nonce' => wp_create_nonce('gdaily_post_media_' . $post->ID),
        ]);
    }

    public static function render(): void {
        ?>
        <button type="button" class="button" id="gdaily-pm-open">管理文章媒體</button>
        <dialog id="gdaily-pm-dialog" aria-labelledby="gdaily-pm-title">
            <header class="gdaily-pm-header">
                <h2 id="gdaily-pm-title">管理文章媒體</h2>
                <button type="button" id="gdaily-pm-close" class="gdaily-pm-close" aria-label="關閉管理文章媒體" title="關閉"><span aria-hidden="true">&times;</span></button>
            </header>
            <div class="gdaily-pm-body">
                <p class="gdaily-pm-description">清單以已儲存的文章為準，只顯示原始寬度大於 800 px 的圖片。處理後會新增圖片，並更新本文的圖片與特色圖片。</p>
                <div class="gdaily-pm-settings">
                    <div class="gdaily-pm-field">
                        <label for="gdaily-pm-width">指定寬度（px）</label>
                        <input id="gdaily-pm-width" type="number" min="1" max="10000" value="800" class="small-text">
                    </div>
                    <div class="gdaily-pm-field">
                        <label for="gdaily-pm-quality">WebP 品質</label>
                        <input id="gdaily-pm-quality" type="number" min="1" max="100" value="82" class="small-text">
                    </div>
                    <label class="gdaily-pm-format"><input id="gdaily-pm-webp" type="checkbox"> 轉成 WebP</label>
                </div>
                <div class="gdaily-pm-list-heading"><strong>圖片清單</strong><label><input id="gdaily-pm-all" type="checkbox"> 勾選全部可處理圖片</label></div>
                <ul id="gdaily-pm-list"></ul>
                <p id="gdaily-pm-status" role="status" aria-live="polite"></p>
            </div>
            <footer class="gdaily-pm-footer">
                <button type="button" class="button button-primary" id="gdaily-pm-apply" disabled>處理勾選圖片</button>
                <button type="button" class="button" id="gdaily-pm-delete-old" hidden>刪除已替換的原圖</button>
                <button type="button" class="button" id="gdaily-pm-reload" hidden>重新載入文章</button>
            </footer>
        </dialog>
        <?php
    }

    public static function request(): void {
        $id = absint($_POST['post'] ?? 0);
        check_ajax_referer('gdaily_post_media_' . $id, 'nonce');
        $post = get_post($id);
        if (!$post || $post->post_type !== 'post' || $post->post_status === 'auto-draft' || !current_user_can('edit_post', $id) || !current_user_can('upload_files')) {
            wp_send_json_error(['message' => '沒有使用這篇文章媒體工具的權限。'], 403);
        }

        try {
            $operation = sanitize_key(wp_unslash($_POST['operation'] ?? ''));
            if ($operation === 'settings') {
                wp_send_json_success(self::save_settings());
            }
            if ($operation === 'list') {
                $media = new Media($post);
                $rows = [];
                foreach ($media->ids as $attachment) {
                    $width = self::originalWidth((int) $attachment);
                    if ($width <= 800) continue;
                    $mime = get_post_mime_type($attachment);
                    $rows[] = [
                        'id' => $attachment,
                        'title' => get_the_title($attachment) ?: wp_basename((string) get_attached_file($attachment)),
                        'thumbnail' => wp_get_attachment_image_url($attachment, 'thumbnail'),
                        'width' => $width,
                        'mime' => $mime,
                        'featured' => (int) get_post_thumbnail_id($post) === $attachment,
                        'available' => current_user_can('edit_post', $attachment) && in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true),
                    ];
                }
                wp_send_json_success(['rows' => $rows, 'version' => Media::version($post), 'settings' => self::settings(), 'cleanup' => Cleanup::candidates($post)]);
            }
            if (!in_array($operation, ['convert', 'delete_old'], true)) throw new \RuntimeException('不支援的操作。');
            wp_send_json_success(self::change_media($id, $operation));
        } catch (\Throwable $error) {
            if (!$error instanceof \RuntimeException) error_log('GDaily Post Media: ' . $error->getMessage());
            wp_send_json_error([
                'message' => $error instanceof \RuntimeException ? $error->getMessage() : '圖片處理失敗，請檢查伺服器紀錄。',
            ], 400);
        }
    }

    private static function originalWidth(int $attachment): int {
        $path = wp_get_original_image_path($attachment);
        if (!$path || !is_file($path) || !is_readable($path)) return 0;
        $image = @getimagesize($path);
        return $image ? (int) $image[0] : 0;
    }

    private static function change_media(int $id, string $operation): array {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/post.php';
        $lock = 'gdaily_pm_' . md5(DB_NAME . ':' . $wpdb->posts . ':' . $id);
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $lock)) !== 1) {
            throw new \RuntimeException('這篇文章的媒體正在處理中。');
        }
        try {
            wp_cache_delete($id, 'posts');
            wp_cache_delete($id, 'post_meta');
            $post = get_post($id);
            $version = sanitize_text_field(wp_unslash($_POST['version'] ?? ''));
            if (!$post || wp_check_post_lock($id) || Media::version($post) !== $version) {
                throw new \RuntimeException('這篇文章已變更或正在由其他使用者編輯，請重新載入。');
            }
            if ($operation === 'delete_old') return Cleanup::delete($post, absint($_POST['attachment'] ?? 0));
            $media = new Media($post);
            $result = $media->convert(absint($_POST['attachment'] ?? 0), self::save_settings());
            return $result + ['version' => Media::version(get_post($id)), 'cleanup' => Cleanup::candidates($post)];
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }

    private static function settings(): array {
        return wp_parse_args(get_user_meta(get_current_user_id(), self::KEY, true), [
            'width' => 800,
            'webp' => false,
            'quality' => 82,
        ]);
    }

    private static function save_settings(): array {
        $width = filter_var($_POST['width'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10000]]);
        $quality = filter_var($_POST['quality'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
        if (!$width || !$quality) throw new \RuntimeException('請輸入 1 至 10000 px 的寬度及 1 至 100 的品質。');
        $settings = ['width' => $width, 'webp' => ($_POST['webp'] ?? '') === '1', 'quality' => $quality];
        update_user_meta(get_current_user_id(), self::KEY, $settings);
        return $settings;
    }
}
