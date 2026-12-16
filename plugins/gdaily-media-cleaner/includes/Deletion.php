<?php
namespace GDaily\MediaCleaner;

use GDaily\MediaSafety\Catalog;
use GDaily\MediaSafety\References;
defined('ABSPATH') || exit;

final class Deletion {
    public static function remove(string $token, int $id): array {
        if (!current_user_can('manage_options') || !current_user_can('upload_files') || !current_user_can('delete_post', $id)) throw new \RuntimeException('沒有刪除此媒體的權限。');
        $state = Scan::read($token);
        if (!$state['done'] || !in_array($id, $state['candidates'], true)) throw new \RuntimeException('此媒體不在本次完整掃描結果中。');
        $catalog = new Catalog();
        if (!isset($catalog->items[$id]) || get_post_type($id) !== 'attachment') throw new \RuntimeException('媒體已不存在，請重新掃描。');
        $reference = References::fresh($id, $catalog);
        if ($reference || isset($catalog->shared[$id])) {
            $reason = $reference ?: '其他附件共用檔案';
            Scan::exclude($token, $id, $reason);
            return ['status' => 'protected', 'message' => '媒體 #' . $id . ' 已找到引用或共用檔案，略過刪除。'];
        }
        $files = $catalog->files($id);
        if (is_wp_error($files)) throw new \RuntimeException($files->get_error_message());
        $original = get_attached_file($id, true);
        if (get_attached_file($id) !== $original) throw new \RuntimeException('媒體使用自訂儲存位置，無法由此工具刪除。');
        foreach ($files as $file) if (!is_writable(dirname($file['path']))) throw new \RuntimeException('檔案目錄不可寫入，未刪除媒體資料。');
        // WordPress removes attachment metadata, taxonomy links, comments and registered sizes.
        $deleted = wp_delete_attachment($id, true);
        if (!$deleted || get_post($id)) throw new \RuntimeException('WordPress 未完成媒體刪除，請檢查其他外掛設定。');
        $left = [];
        foreach ($files as $file) {
            if (file_exists($file['path'])) wp_delete_file_from_directory($file['path'], $file['root']);
            clearstatcache(true, $file['path']);
            if (file_exists($file['path'])) $left[] = wp_basename($file['path']);
        }
        Scan::exclude($token, $id);
        return ['status' => $left ? 'partial' : 'deleted', 'message' => $left ? '媒體資料已刪除，但部分檔案未能移除：' . implode('、', $left) : '已永久刪除媒體 #' . $id . ' 與 ' . count($files) . ' 個檔案。'];
    }
}
