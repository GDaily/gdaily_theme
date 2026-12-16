<?php
namespace GDaily\PostMedia;

use GDaily\MediaSafety\Catalog;
use GDaily\MediaSafety\References;

defined('ABSPATH') || exit;

final class Cleanup {
    public const SOURCE = '_gdaily_pm_source';

    public static function candidates(\WP_Post $post): array {
        $replacements = get_children([
            'post_parent' => $post->ID,
            'post_type' => 'attachment',
            'post_status' => 'inherit',
            'meta_key' => self::SOURCE,
            'orderby' => 'ID',
            'order' => 'ASC',
            'fields' => 'ids',
        ]);
        $candidates = [];
        foreach ($replacements as $replacement) {
            $source = self::source($post, $replacement);
            if ($source) $candidates[$source] = $replacement;
        }
        return array_values($candidates);
    }

    public static function delete(\WP_Post $post, int $replacement): array {
        $source = self::source($post, $replacement);
        if (!$source) throw new \RuntimeException('找不到可刪除的原圖，或其新版圖片已不存在。');
        if ((new Media($post))->references($source)) throw new \RuntimeException('目前文章仍引用原圖，已保留。');

        require_once dirname(__DIR__, 2) . '/shared/Catalog.php';
        require_once dirname(__DIR__, 2) . '/shared/References.php';
        $catalog = new Catalog();
        $files = $catalog->files($source);
        if (is_wp_error($files) || isset($catalog->shared[$source])) {
            throw new \RuntimeException('原圖的檔案與其他附件共用，或檔案路徑無法安全刪除。');
        }
        $file = get_attached_file($source, true);
        if (!$file || $file !== get_attached_file($source) || !is_file($file) || !is_writable(dirname($file))) {
            throw new \RuntimeException('原圖檔案不存在、使用自訂儲存位置，或目錄無法寫入。');
        }
        $reference = References::fresh($source, $catalog, $post->ID);
        if ($reference) throw new \RuntimeException('原圖仍有引用，已保留。引用位置：' . $reference);

        if (!self::source($post, $replacement)) throw new \RuntimeException('新版圖片已變更，已保留原圖。');
        if (!wp_delete_attachment($source, true) || get_post($source)) {
            throw new \RuntimeException('WordPress 未完成原附件刪除。');
        }
        clearstatcache(true, $file);
        return [
            'source' => $source,
            'message' => is_file($file) ? '原附件 #' . $source . ' 已移除，但原圖檔案仍存在。' : '已永久刪除原圖 #' . $source . '。',
        ];
    }

    private static function source(\WP_Post $post, int $replacement): int {
        if (!$replacement || !wp_attachment_is_image($replacement) || wp_get_post_parent_id($replacement) !== $post->ID) return 0;
        $source = (int) get_post_meta($replacement, self::SOURCE, true);
        if (!$source || $source === $replacement || !wp_attachment_is_image($source) || !current_user_can('delete_post', $source)) return 0;
        $parent = wp_get_post_parent_id($source);
        if ($parent && $parent !== $post->ID) return 0;
        $new_file = get_attached_file($replacement);
        return $new_file && is_file($new_file) && is_readable($new_file) && filesize($new_file) > 0 ? $source : 0;
    }
}
