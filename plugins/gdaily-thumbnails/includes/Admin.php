<?php
namespace GDaily\Thumbnails;
defined('ABSPATH') || exit;

final class Admin {
    // Keep these rules in sync with card-web.php, card-app.php and single.php.
    private const GENERAL_SIZES = [[400, 200, true], [800, 400]];
    private const APP_SIZES = [[64, 64, true], [800, 400], [192, 192]];

    public static function boot(): void {
        add_action('admin_menu', [self::class, 'menu']);
        add_action('admin_enqueue_scripts', [self::class, 'assets']);
        add_filter('views_upload', [self::class, 'link']);
        add_action('wp_ajax_gdaily_thumbnails_start', [self::class, 'start']);
        add_action('wp_ajax_gdaily_thumbnails_step', [self::class, 'step']);
        add_action('wp_ajax_gdaily_thumbnails_confirm', [self::class, 'confirm']);
    }
    public static function menu(): void {
        add_media_page('自訂圖片尺寸', '自訂圖片尺寸', 'manage_options', 'gdaily-thumbnails', [self::class, 'page']);
    }
    public static function link(array $views): array {
        if (current_user_can('manage_options')) $views['gdaily-thumbnails'] = '<a href="' . esc_url(admin_url('upload.php?page=gdaily-thumbnails')) . '">自訂圖片尺寸</a>';
        return $views;
    }
    public static function assets(string $hook): void {
        if ($hook !== 'media_page_gdaily-thumbnails') return;
        $file = dirname(__DIR__) . '/assets/admin.js';
        $url = content_url(substr(wp_normalize_path(dirname(__DIR__)), strlen(wp_normalize_path(WP_CONTENT_DIR))) . '/assets/admin.js');
        require_once dirname(__DIR__, 2) . '/shared/AdminDialog.php';
        \GDaily\Shared\AdminDialog::enqueue();
        wp_enqueue_script('gdaily-thumbnails-admin', $url, ['gdaily-admin-dialog'], (string) filemtime($file), true);
        wp_localize_script('gdaily-thumbnails-admin', 'GDailyThumbnails', ['url' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce('gdaily_thumbnails')]);
    }
    public static function page(): void {
        if (!current_user_can('manage_options') || !current_user_can('upload_files')) wp_die('沒有使用權限。', '', ['response' => 403]);
        ?>
        <div class="wrap" id="gdaily-thumbnails">
            <h1>自訂圖片尺寸</h1>
            <p>清除 GDaily 產生的圖片快取，或為媒體庫圖片重新產生網站使用的尺寸。原圖與 WordPress 媒體庫縮圖不受影響。</p>
            <p>依已發佈文章的特色圖片及分類估算：一般文章預產生 400×200、800×400；App 文章預產生 64×64、800×400、192×192。其他尺寸在需要時產生。會先顯示估算結果供確認。</p>
            <p>清除後，已有頁面快取可能暫時引用已清除的圖片；建議接著重新產生並清除本站頁面快取。處理期間請保持此頁開啟，離開後可重新開始。</p>
            <p>「清除孤兒快取」只刪除原附件已不存在、且來源可確認的快取。舊版尚未記錄來源的快取會保留，並於再次使用時記錄來源。</p>
            <p><button type="button" class="button" id="gdaily-thumb-orphans">清除孤兒快取</button> <button type="button" class="button" id="gdaily-thumb-clear">清除圖片快取</button> <button type="button" class="button button-primary" id="gdaily-thumb-regenerate">估算並預先產生圖片</button></p>
            <progress id="gdaily-thumb-progress" max="100" value="0" hidden aria-label="處理進度" style="width: min(100%, 500px);"></progress>
            <p id="gdaily-thumb-status" role="status" aria-live="polite">尚未開始</p>
        </div>
        <?php
    }
    private static function authorize(): void {
        if (!current_user_can('manage_options') || !current_user_can('upload_files')) wp_send_json_error(['message' => '沒有使用權限。'], 403);
        check_ajax_referer('gdaily_thumbnails', 'nonce');
    }
    public static function start(): void {
        self::authorize();
        $mode = sanitize_key(wp_unslash($_POST['mode'] ?? ''));
        if (!in_array($mode, ['clear', 'orphans', 'regenerate'], true)) wp_send_json_error(['message' => '不支援的操作。'], 400);
        if ($mode === 'regenerate' && in_array('thumbnails/plugin.php', (array) get_option('active_plugins', []), true)) wp_send_json_error(['message' => '請先停用舊的 Thumbnails 外掛。'], 400);
        $state = ['mode' => $mode, 'user' => get_current_user_id(), 'done' => false, 'processed' => 0, 'unknown' => 0, 'last' => '', 'errors' => 0, 'fallbacks' => 0, 'cursor' => 0, 'total' => 256];
        if ($mode === 'regenerate') {
            global $wpdb;
            $state['phase'] = 'estimate';
            $state['general'] = 0;
            $state['app'] = 0;
            $state['max_id'] = (int) $wpdb->get_var("SELECT COALESCE(MAX(ID), 0) FROM {$wpdb->posts} WHERE post_type = 'post' AND post_status = 'publish'");
            $state['total'] = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->posts} p WHERE p.post_type = 'post' AND p.post_status = 'publish' AND p.ID <= %d AND EXISTS (SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = '_thumbnail_id' AND CAST(m.meta_value AS UNSIGNED) > 0)", $state['max_id']));
        }
        $token = wp_generate_password(32, false);
        set_transient('gdaily_thumb_' . $token, $state, DAY_IN_SECONDS);
        wp_send_json_success(['token' => $token] + self::progress($state));
    }
    public static function step(): void {
        self::authorize();
        $token = sanitize_text_field(wp_unslash($_POST['token'] ?? ''));
        if (!preg_match('/^[a-zA-Z0-9]{32}$/D', $token)) wp_send_json_error(['message' => '工作代碼無效。'], 400);
        $key = 'gdaily_thumb_' . $token;
        $state = get_transient($key);
        if (!is_array($state) || $state['user'] !== get_current_user_id()) wp_send_json_error(['message' => '工作已過期，請重新開始。'], 400);
        try {
            if (!$state['done']) {
                if ($state['mode'] === 'clear') self::clearStep($state);
                elseif ($state['mode'] === 'orphans') self::orphanStep($state);
                elseif (($state['phase'] ?? '') === 'estimate') self::estimateStep($state);
                elseif (($state['phase'] ?? '') === 'generate') self::regenerateStep($state);
                elseif (($state['phase'] ?? '') !== 'ready') throw new \RuntimeException('Old job');
                set_transient($key, $state, DAY_IN_SECONDS);
            }
            wp_send_json_success(self::progress($state));
        } catch (\Throwable $e) {
            error_log('GDaily Thumbnails: ' . $e->getMessage());
            wp_send_json_error(['message' => '處理失敗，請檢查圖片快取目錄權限及伺服器記錄。'], 500);
        }
    }
    public static function confirm(): void {
        self::authorize();
        $token = sanitize_text_field(wp_unslash($_POST['token'] ?? ''));
        if (!preg_match('/^[a-zA-Z0-9]{32}$/D', $token)) wp_send_json_error(['message' => '工作代碼無效。'], 400);
        $key = 'gdaily_thumb_' . $token;
        $state = get_transient($key);
        if (!is_array($state) || $state['user'] !== get_current_user_id() || ($state['phase'] ?? '') !== 'ready') wp_send_json_error(['message' => '估算已過期，請重新開始。'], 400);
        if (in_array('thumbnails/plugin.php', (array) get_option('active_plugins', []), true)) wp_send_json_error(['message' => '請先停用舊的 Thumbnails 外掛。'], 400);
        $state['phase'] = 'generate';
        $state['cursor'] = 0;
        $state['processed'] = 0;
        $state['done'] = $state['total'] === 0;
        set_transient($key, $state, DAY_IN_SECONDS);
        wp_send_json_success(self::progress($state));
    }
    private static function clearStep(array &$state): void {
        $base = WP_CONTENT_DIR . '/cache/gdaily-thumbnails';
        if (is_link($base)) throw new \RuntimeException('Cache directory is a symlink');
        $shard = sprintf('%02x', $state['cursor']);
        $dir = $base . '/' . $shard;
        if (is_link($dir)) throw new \RuntimeException('Cache shard is a symlink');
        if (is_dir($dir)) {
            $names = scandir($dir);
            if ($names === false) throw new \RuntimeException('Cannot read cache');
            $removed = 0;
            foreach ($names as $name) {
                if (!preg_match('/^' . $shard . '[a-f0-9]{62}\.(?:jpg|jpeg|png|gif|webp|avif)$/D', $name)) continue;
                $path = $dir . '/' . $name;
                if (is_link($path) || !is_file($path)) continue;
                $lock = @fopen($path . '.lock', 'c');
                if (!$lock) throw new \RuntimeException('Cannot open cache lock');
                try {
                    if (!flock($lock, LOCK_EX)) throw new \RuntimeException('Cannot lock cache');
                    if (is_file($path) && !@unlink($path)) throw new \RuntimeException('Cannot remove cache file');
                    if (is_file($path . '.json') && !is_link($path . '.json') && !@unlink($path . '.json')) throw new \RuntimeException('Cannot remove cache index');
                } finally { flock($lock, LOCK_UN); fclose($lock); }
                $state['processed']++;
                if (++$removed >= 100) return;
            }
        }
        $state['cursor']++;
        if ($state['cursor'] >= 256) $state['done'] = true;
    }
    private static function orphanStep(array &$state): void {
        global $wpdb;
        $base = WP_CONTENT_DIR . '/cache/gdaily-thumbnails';
        if (is_link($base)) throw new \RuntimeException('Cache directory is a symlink');
        $shard = sprintf('%02x', $state['cursor']);
        $dir = $base . '/' . $shard;
        if (is_link($dir)) throw new \RuntimeException('Cache shard is a symlink');
        if (is_dir($dir)) {
            $names = scandir($dir);
            if ($names === false) throw new \RuntimeException('Cannot read cache');
            $visited = 0;
            foreach ($names as $name) {
                if (strcmp($name, $state['last']) <= 0 || !preg_match('/^' . $shard . '[a-f0-9]{62}\.(?:jpg|jpeg|png|gif|webp|avif)$/D', $name)) continue;
                $path = $dir . '/' . $name;
                $state['last'] = $name;
                if (is_link($path) || !is_file($path)) continue;
                $index = $path . '.json';
                if (is_link($index) || !is_file($index)) {
                    $state['unknown']++;
                } else {
                    $lock = @fopen($path . '.lock', 'c');
                    if (!$lock) throw new \RuntimeException('Cannot open cache lock');
                    try {
                        if (!flock($lock, LOCK_EX)) throw new \RuntimeException('Cannot lock cache');
                        $record = json_decode((string) @file_get_contents($index), true);
                        $id = $record['attachment_id'] ?? null;
                        if (!is_int($id) || $id < 1) {
                            $state['unknown']++;
                        } else {
                            $exists = $wpdb->get_var($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE ID = %d LIMIT 1", $id));
                            if ($wpdb->last_error) throw new \RuntimeException('Database lookup failed');
                            if ($exists === null && is_file($path) && !is_link($path)) {
                                if (!@unlink($path)) throw new \RuntimeException('Cannot remove orphan cache');
                                if (is_file($index) && !is_link($index) && !@unlink($index)) throw new \RuntimeException('Cannot remove cache index');
                                $state['processed']++;
                            }
                        }
                    } finally { flock($lock, LOCK_UN); fclose($lock); }
                }
                if (++$visited >= 100) return;
            }
        }
        $state['last'] = '';
        $state['cursor']++;
        if ($state['cursor'] >= 256) $state['done'] = true;
    }
    private static function nextPosts(array $state, int $limit): array {
        global $wpdb;
        $ids = $wpdb->get_col($wpdb->prepare("SELECT p.ID FROM {$wpdb->posts} p WHERE p.post_type = 'post' AND p.post_status = 'publish' AND p.ID > %d AND p.ID <= %d AND EXISTS (SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = '_thumbnail_id' AND CAST(m.meta_value AS UNSIGNED) > 0) ORDER BY p.ID ASC LIMIT %d", $state['cursor'], $state['max_id'], $limit));
        if ($wpdb->last_error) throw new \RuntimeException('Cannot read posts');
        return array_map('intval', $ids);
    }
    private static function isApp(int $postId): bool {
        foreach (get_the_category($postId) as $category) {
            if ((int) $category->term_id === 1768 || in_array(1768, array_map('intval', get_ancestors($category->term_id, 'category', 'taxonomy')), true)) return true;
        }
        return false;
    }
    private static function estimateStep(array &$state): void {
        $ids = self::nextPosts($state, 30);
        foreach ($ids as $id) {
            $state[self::isApp($id) ? 'app' : 'general']++;
            $state['cursor'] = $id;
            $state['processed']++;
        }
        if (count($ids) < 30) {
            $state['total'] = $state['processed'];
            $state['phase'] = 'ready';
        }
    }
    private static function regenerateStep(array &$state): void {
        $ids = self::nextPosts($state, 1);
        if (!$ids) { $state['done'] = true; return; }
        $postId = $ids[0];
        $attachmentId = (int) get_post_thumbnail_id($postId);
        foreach (self::isApp($postId) ? self::APP_SIZES : self::GENERAL_SIZES as $size) {
            $result = Thumbnails::downsize(false, $attachmentId, $size);
            if (!$result) $state['fallbacks']++;
        }
        $state['cursor'] = $postId;
        $state['processed']++;
    }
    private static function progress(array $state): array {
        $value = $state['mode'] !== 'regenerate' ? $state['cursor'] : $state['processed'];
        $percent = $state['done'] ? 100 : ($state['total'] ? min(99, (int) floor(100 * $value / $state['total'])) : 0);
        return ['mode' => $state['mode'], 'phase' => $state['phase'] ?? '', 'done' => $state['done'], 'processed' => $state['processed'], 'unknown' => $state['unknown'] ?? 0, 'total' => $state['total'], 'fallbacks' => $state['fallbacks'], 'general' => $state['general'] ?? 0, 'app' => $state['app'] ?? 0, 'percent' => $percent];
    }
}
