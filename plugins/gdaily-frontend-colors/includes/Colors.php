<?php
namespace GDaily\FrontendColors;
defined('ABSPATH') || exit;

final class Colors {
    private const FIELDS = [
        'base' => 'tailwind_hex_base_color',
        'light' => 'tailwind_hex_light_color',
        'base_custom' => 'tailwind_hex_base_color_custom',
        'light_custom' => 'tailwind_hex_light_color_custom',
    ];
    // Match the presets in function/Extensions/carbon_fields.php.
    private const PALETTES = [
        'base' => ['#dc2626', '#ca8a04', '#16a34a', '#2563eb', '#4f46e5', '#9333ea', '#db2777', '#0d9488', '#0891b2', '#0284c7', '#a21caf', '#e11d48'],
        'light' => ['#FECCCC', '#FDF8C8', '#DCECE7', '#DBEAF6', '#EEF2FF', '#F5E8FF', '#FBCFE8', '#D9FBE8', '#C6F6FF', '#CAF9FF', '#FCF3F9', '#FFE4E1'],
    ];

    public static function boot(): void {
        add_action('admin_bar_menu', [self::class, 'toolbar'], 100);
        add_action('wp_enqueue_scripts', [self::class, 'assets']);
        add_action('wp_footer', [self::class, 'panel'], 5);
        add_action('admin_enqueue_scripts', [self::class, 'adminAssets']);
        add_action('admin_footer', [self::class, 'panel'], 5);
        add_action('add_meta_boxes_post', [self::class, 'adminBox'], 100);
        add_action('wp_ajax_gdaily_frontend_colors_save', [self::class, 'save']);
    }
    private static function adminId(): int {
        if (!is_admin() || !function_exists('get_current_screen')) return 0;
        $screen = get_current_screen();
        global $post;
        if (!$screen || $screen->base !== 'post' || $screen->post_type !== 'post' || !$post || $post->post_type !== 'post') return 0;
        return current_user_can('edit_post', $post->ID) ? (int) $post->ID : 0;
    }
    private static function frontendId(): int {
        $id = get_queried_object_id();
        return !is_admin() && is_singular('post') && is_admin_bar_showing() && $id && current_user_can('edit_post', $id) ? (int) $id : 0;
    }
    private static function targetId(): int {
        if (!function_exists('carbon_get_post_meta') || !function_exists('carbon_set_post_meta')) return 0;
        return is_admin() ? self::adminId() : self::frontendId();
    }
    public static function values(int $id): array {
        $values = [];
        foreach (self::FIELDS as $key => $field) $values[$key] = (string) carbon_get_post_meta($id, $field);
        return $values;
    }
    private static function version(array $values): string {
        return hash('sha256', wp_json_encode($values));
    }
    public static function toolbar(\WP_Admin_Bar $bar): void {
        if (!self::targetId() || !is_admin_bar_showing()) return;
        $bar->add_node(['id' => 'gdaily-frontend-colors', 'title' => '文章配色', 'href' => '#gdaily-frontend-colors-dialog', 'meta' => ['title' => '預覽並調整文章配色']]);
    }
    public static function assets(): void {
        if (!self::frontendId() || !self::targetId()) return;
        self::enqueue(self::targetId());
    }
    public static function adminAssets(string $hook): void {
        if (!in_array($hook, ['post.php', 'post-new.php'], true) || !self::targetId()) return;
        self::enqueue(self::targetId());
    }
    private static function enqueue(int $id): void {
        $dir = dirname(__DIR__);
        $url = get_theme_file_uri('/plugins/gdaily-frontend-colors/assets/');
        wp_enqueue_style('gdaily-frontend-colors', $url . 'frontend.css', [], (string) filemtime($dir . '/assets/frontend.css'));
        wp_enqueue_script('gdaily-frontend-colors', $url . 'frontend.js', [], (string) filemtime($dir . '/assets/frontend.js'), true);
        $values = self::values($id);
        wp_localize_script('gdaily-frontend-colors', 'GDailyFrontendColors', [
            'url' => admin_url('admin-ajax.php'), 'post' => $id,
            'nonce' => wp_create_nonce('gdaily_frontend_colors_' . $id),
            'values' => $values, 'version' => self::version($values),
        ]);
    }
    public static function adminBox(\WP_Post $post): void {
        if (!self::targetId() || (int) $post->ID !== self::targetId()) return;
        // The old Carbon box submits stale values when the shared panel saves by AJAX.
        // Its fields remain registered for existing data and the auto-color analyzer.
        remove_meta_box('carbon_fields_container_tailwind_color', 'post', 'normal');
        remove_meta_box('carbon_fields_container_tailwind_color', 'post', 'side');
        remove_meta_box('carbon_fields_container_tailwind_color', 'post', 'advanced');
        add_meta_box('gdaily-frontend-colors-box', '文章配色', [self::class, 'renderAdminBox'], 'post', 'side', 'default');
    }
    public static function renderAdminBox(): void {
        echo '<p>使用與前台相同的色盤及自動配色。</p><p><button type="button" class="button" id="gdaily-colors-admin-open">調整文章配色</button></p><p class="description">配色會個別儲存，文章其他修改仍需按更新或發佈。</p>';
    }
    public static function panel(): void {
        if (!self::targetId()) return;
        ?>
        <dialog id="gdaily-colors-dialog" aria-labelledby="gdaily-colors-title">
            <form id="gdaily-colors-form">
                <header class="gdaily-colors-header">
                    <div><h2 id="gdaily-colors-title">文章配色</h2><p>調整時會直接預覽文章效果。</p></div>
                    <button type="button" id="gdaily-colors-close" class="gdaily-colors-close" aria-label="關閉配色設定">&times;</button>
                </header>
                <div class="gdaily-colors-body">
                    <div class="gdaily-colors-example" id="gdaily-colors-example-bg" data-gdaily-color-light>
                        <span class="gdaily-colors-example-label">配色預覽</span>
                        <span id="gdaily-colors-example-title" class="gdaily-colors-example-title" data-gdaily-color-base>文章標題範例</span>
                    </div>
                    <div class="gdaily-colors-group">
                        <div class="gdaily-colors-row">
                            <div><label for="gdaily-colors-base-text">深色調</label><p>標題及內文標題文字</p></div>
                            <div class="gdaily-colors-inputs"><input id="gdaily-colors-base-picker" type="color" aria-label="選擇深色調"><input id="gdaily-colors-base-text" type="text" maxlength="7" placeholder="使用自動色" autocomplete="off" spellcheck="false" aria-describedby="gdaily-colors-help"></div>
                        </div>
                        <?php self::palette('base', '深色調預設顏色'); ?>
                        <button type="button" id="gdaily-colors-base-auto" class="gdaily-colors-auto" aria-pressed="false">
                            <span id="gdaily-colors-base-auto-swatch" class="gdaily-colors-auto-swatch" aria-hidden="true"></span>
                            <span>圖片自動色 <strong id="gdaily-colors-base-auto-label">讀取中</strong></span>
                            <span id="gdaily-colors-base-auto-action" class="gdaily-colors-auto-action">還原</span>
                        </button>
                    </div>
                    <div class="gdaily-colors-group">
                        <div class="gdaily-colors-row">
                            <div><label for="gdaily-colors-light-text">淺色調</label><p>圖片及標題背景</p></div>
                            <div class="gdaily-colors-inputs"><input id="gdaily-colors-light-picker" type="color" aria-label="選擇淺色調"><input id="gdaily-colors-light-text" type="text" maxlength="7" placeholder="使用自動色" autocomplete="off" spellcheck="false" aria-describedby="gdaily-colors-help"></div>
                        </div>
                        <?php self::palette('light', '淺色調預設顏色'); ?>
                        <button type="button" id="gdaily-colors-light-auto" class="gdaily-colors-auto" aria-pressed="false">
                            <span id="gdaily-colors-light-auto-swatch" class="gdaily-colors-auto-swatch" aria-hidden="true"></span>
                            <span>圖片自動色 <strong id="gdaily-colors-light-auto-label">讀取中</strong></span>
                            <span id="gdaily-colors-light-auto-action" class="gdaily-colors-auto-action">還原</span>
                        </button>
                    </div>
                    <p id="gdaily-colors-help" class="gdaily-colors-help">輸入六位色碼，例如 #2563eb；留空或使用白色會改用圖片自動配色。關閉視窗會取消尚未儲存的調整。</p>
                    <p id="gdaily-colors-status" role="status" aria-live="polite"></p>
                </div>
                <footer class="gdaily-colors-footer">
                    <button type="button" id="gdaily-colors-reset" class="gdaily-colors-secondary">使用圖片自動配色</button>
                    <button type="submit" id="gdaily-colors-save" class="gdaily-colors-primary">儲存配色</button>
                </footer>
            </form>
        </dialog>
        <?php
    }
    private static function palette(string $name, string $label): void {
        echo '<div class="gdaily-colors-palette" role="group" aria-label="' . esc_attr($label) . '">';
        foreach (self::PALETTES[$name] as $color) {
            printf('<button type="button" class="gdaily-colors-swatch" data-gdaily-palette="%s" data-color="%s" aria-label="%s" title="%s" aria-pressed="false" style="--gdaily-swatch:%s"></button>',
                esc_attr($name), esc_attr($color), esc_attr($label . ' ' . $color), esc_attr($color), esc_attr($color));
        }
        echo '</div>';
    }
    private static function normalize($value): ?string {
        if (!is_string($value)) return null;
        $value = trim($value);
        if ($value === '') return '';
        if (!preg_match('/^#[0-9a-fA-F]{6}$/D', $value)) return null;
        $value = strtolower($value);
        return $value === '#ffffff' ? '' : $value;
    }
    public static function save(): void {
        $id = absint($_POST['post'] ?? 0);
        if (!$id || get_post_type($id) !== 'post' || !current_user_can('edit_post', $id)) wp_send_json_error(['message' => '沒有編輯這篇文章的權限。'], 403);
        check_ajax_referer('gdaily_frontend_colors_' . $id, 'nonce');
        if (!function_exists('carbon_get_post_meta') || !function_exists('carbon_set_post_meta')) wp_send_json_error(['message' => '配色欄位目前無法使用。'], 500);
        $base = self::normalize(wp_unslash($_POST['base'] ?? null));
        $light = self::normalize(wp_unslash($_POST['light'] ?? null));
        if ($base === null || $light === null) wp_send_json_error(['message' => '請輸入六位十六進位色碼，例如 #2563eb。'], 400);
        $version = sanitize_text_field(wp_unslash($_POST['version'] ?? ''));
        global $wpdb;
        $lock = 'gdaily_colors_' . md5(DB_NAME . ':' . $wpdb->posts . ':' . $id);
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $lock)) !== 1) wp_send_json_error(['message' => '這篇文章的配色正在更新，請稍後再試。'], 409);
        $error = '';
        $changed = false;
        try {
            wp_cache_delete($id, 'post_meta');
            $current = self::values($id);
            if (!hash_equals(self::version($current), $version)) {
                $error = '配色已在其他位置變更，請重新載入文章後再調整。';
            } else {
                require_once ABSPATH . 'wp-admin/includes/post.php';
                if (wp_check_post_lock($id)) {
                    $error = '文章正由其他使用者編輯，請稍後再試。';
                } else {
                    $changed = $current['base_custom'] !== $base || $current['light_custom'] !== $light;
                    if ($changed) {
                        carbon_set_post_meta($id, self::FIELDS['base_custom'], $base);
                        carbon_set_post_meta($id, self::FIELDS['light_custom'], $light);
                        wp_cache_delete($id, 'post_meta');
                    }
                    $current = self::values($id);
                    if ($current['base_custom'] !== $base || $current['light_custom'] !== $light) $error = '配色未能完整儲存，請重新載入文章並檢查。';
                }
            }
        } catch (\Throwable $exception) {
            error_log('GDaily frontend colors: ' . $exception->getMessage());
            $error = '儲存失敗，請重新載入文章後檢查。';
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
        if ($error) wp_send_json_error(['message' => $error], 409);
        $purged = false;
        if ($changed) {
            clean_post_cache($id);
            global $nginx_purger, $nginx_helper_admin;
            if (get_post_status($id) !== 'publish') {
                $purged = true;
            } elseif (is_object($nginx_purger) && is_callable([$nginx_purger, 'purge_url'])) {
                // The site's FPM container mounts the cache here; Nginx Helper may
                // otherwise use its unrelated /var/run/nginx-cache default.
                $override = null;
                if (($nginx_helper_admin->options['purge_method'] ?? '') === 'unlink_files'
                    && defined('RT_WP_NGINX_HELPER_CACHE_PATH')
                    && rtrim(RT_WP_NGINX_HELPER_CACHE_PATH, '/') === '/var/run/nginx-cache'
                    && is_dir('/var/cache/gdaily-fastcgi') && is_writable('/var/cache/gdaily-fastcgi')) {
                    $override = static function (string $path): string {
                        $hash = basename($path);
                        return preg_match('/^[a-f0-9]{32}$/D', $hash)
                            ? '/var/cache/gdaily-fastcgi/' . substr($hash, -1) . '/' . substr($hash, -3, 2) . '/' . $hash
                            : $path;
                    };
                    add_filter('rt_nginx_helper_purge_cached_file', $override);
                }
                try {
                    $nginx_purger->purge_url(get_permalink($id), false);
                    $nginx_purger->purge_url(home_url('/'), false);
                    if (is_callable([$nginx_purger, 'purge_post'])) $nginx_purger->purge_post($id);
                    $purged = (bool) $override || (defined('RT_WP_NGINX_HELPER_CACHE_PATH') && is_dir(RT_WP_NGINX_HELPER_CACHE_PATH));
                } catch (\Throwable $exception) {
                    error_log('GDaily frontend colors cache: ' . $exception->getMessage());
                } finally {
                    if ($override) remove_filter('rt_nginx_helper_purge_cached_file', $override);
                }
            }
            do_action('gdaily_frontend_colors_saved', $id);
        }
        wp_send_json_success(['values' => $current, 'version' => self::version($current), 'changed' => $changed, 'purged' => $purged]);
    }
}
