<?php
namespace GDaily\MediaCleaner;
defined('ABSPATH') || exit;

final class Admin {
    private static string $directory;
    public static function boot(string $directory): void {
        self::$directory = $directory;
        add_action('admin_menu', [self::class, 'menu']);
        add_action('admin_enqueue_scripts', [self::class, 'assets']);
        add_filter('views_upload', [self::class, 'media_link']);
        foreach (['start', 'step', 'list', 'plan', 'delete'] as $action) add_action('wp_ajax_gdaily_mc_' . $action, [self::class, 'ajax']);
    }
    public static function menu(): void {
        add_media_page('未使用媒體清理', '未使用媒體清理', 'manage_options', 'gdaily-media-cleaner', [self::class, 'page']);
    }
    public static function media_link(array $views): array {
        if (current_user_can('manage_options')) $views['gdaily-media-cleaner'] = '<a href="' . esc_url(admin_url('upload.php?page=gdaily-media-cleaner')) . '">未使用媒體清理</a>';
        return $views;
    }
    public static function assets(string $hook): void {
        if ($hook !== 'media_page_gdaily-media-cleaner') return;
        $relative = substr(wp_normalize_path(self::$directory), strlen(wp_normalize_path(WP_CONTENT_DIR)));
        $base = content_url($relative . '/assets/');
        wp_enqueue_style('gdaily-media-cleaner', $base . 'admin.css', [], (string) filemtime(self::$directory . '/assets/admin.css'));
        require_once dirname(__DIR__, 2) . '/shared/AdminDialog.php';
        \GDaily\Shared\AdminDialog::enqueue();
        wp_enqueue_script('gdaily-media-cleaner', $base . 'admin.js', ['gdaily-admin-dialog'], (string) filemtime(self::$directory . '/assets/admin.js'), true);
        wp_localize_script('gdaily-media-cleaner', 'GDailyMediaCleaner', ['url' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce('gdaily_media_cleaner'), 'token' => Scan::latest()]);
    }
    public static function page(): void {
        if (!current_user_can('manage_options')) wp_die('沒有使用權限。', '', ['response' => 403]);
        ?>
        <div class="wrap gdaily-mc" id="gdaily-media-cleaner">
            <h1>未使用媒體清理</h1>
            <p>掃描內容、自訂欄位、網站設定及主題檔案中的媒體引用，列出未找到引用的附件，供你檢查後勾選。</p>
            <p class="description">會保留特色圖片、草稿、修訂版本及下載頁使用的媒體。自訂資料表、外部網站或動態程式引用可能無法辨識，刪除前請確認並備份。</p>
            <div class="gdaily-mc-toolbar"><button type="button" class="button button-primary" id="gdaily-mc-scan">開始掃描</button><span id="gdaily-mc-status" role="status" aria-live="polite">尚未掃描</span></div>
            <progress id="gdaily-mc-progress" max="100" value="0" hidden aria-label="掃描進度"></progress>
            <div id="gdaily-mc-results" hidden>
                <div class="gdaily-mc-toolbar">
                    <label for="gdaily-mc-search" class="screen-reader-text">搜尋掃描結果</label><input type="search" id="gdaily-mc-search" placeholder="搜尋名稱、檔名或媒體 ID"><button type="button" class="button" id="gdaily-mc-filter">搜尋結果</button>
                    <button type="button" class="button gdaily-mc-delete" id="gdaily-mc-delete" disabled>永久刪除已勾選媒體</button>
                    <button type="button" class="button gdaily-mc-delete" id="gdaily-mc-delete-all" disabled>永久刪除全部掃描結果</button>
                </div>
                <p class="description">刪除包含原始檔、縮圖與尺寸變體，以及 WordPress 的附件記錄、附件欄位及資料關聯；無法從垃圾桶還原。「刪除全部」涵蓋所有頁面，不受搜尋篩選影響；執行時請保留此頁面。</p>
                <div class="gdaily-mc-table"><table class="wp-list-table widefat fixed striped"><thead><tr><td class="check-column"><input type="checkbox" id="gdaily-mc-all" aria-label="勾選本頁可刪除的媒體"></td><th scope="col">媒體</th><th scope="col">檔案</th><th scope="col">檔案數／容量</th><th scope="col">上傳日期</th></tr></thead><tbody id="gdaily-mc-body"></tbody></table></div>
                <div class="gdaily-mc-toolbar"><button type="button" class="button" id="gdaily-mc-prev">上一頁</button><span id="gdaily-mc-page"></span><button type="button" class="button" id="gdaily-mc-next">下一頁</button></div>
            </div>
            <ul id="gdaily-mc-log" role="log" aria-live="polite"></ul>
        </div>
        <?php
    }
    public static function ajax(): void {
        if (!current_user_can('manage_options') || !current_user_can('upload_files')) wp_send_json_error(['message' => '沒有使用權限。'], 403);
        check_ajax_referer('gdaily_media_cleaner', 'nonce');
        try {
            $action = sanitize_key(wp_unslash($_POST['action'] ?? ''));
            $token = sanitize_text_field(wp_unslash($_POST['token'] ?? ''));
            switch ($action) {
                case 'gdaily_mc_start': $result = Scan::start(); break;
                case 'gdaily_mc_step': $result = Scan::step($token); break;
                case 'gdaily_mc_list': $result = Scan::listing($token, sanitize_text_field(wp_unslash($_POST['search'] ?? '')), absint($_POST['page'] ?? 1)); break;
                case 'gdaily_mc_plan': $result = Scan::deletion_plan($token); break;
                case 'gdaily_mc_delete': $result = Deletion::remove($token, absint($_POST['id'] ?? 0)); break;
                default: throw new \RuntimeException('不支援的操作。');
            }
            wp_send_json_success($result);
        } catch (\Throwable $error) {
            error_log('GDaily Media Cleaner: ' . $error->getMessage());
            wp_send_json_error(['message' => $error instanceof \RuntimeException ? $error->getMessage() : '操作失敗，請重新掃描或檢查記錄。'], 400);
        }
    }
}
