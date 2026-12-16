<?php
namespace GDaily\MediaCleaner;
defined('ABSPATH') || exit;

final class Catalog {
    public array $items = [];
    public array $names = [];
    public array $paths = [];
    public array $shared = [];

    public static function stem(string $name): string {
        $name = pathinfo($name, PATHINFO_FILENAME);
        return preg_replace('/(?:-(?:\d+x\d+|scaled))+$/', '', $name);
    }

    public function __construct() {
        global $wpdb;
        $rows = $wpdb->get_results("SELECT ID, post_title, post_date, post_mime_type FROM {$wpdb->posts} WHERE post_type='attachment' ORDER BY ID", ARRAY_A);
        foreach ($rows as $row) {
            $id = (int) $row['ID'];
            $this->items[$id] = $row + ['file' => '', 'meta' => [], 'backup' => []];
        }
        $rows = $wpdb->get_results("SELECT pm.post_id, pm.meta_key, pm.meta_value FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID=pm.post_id WHERE p.post_type='attachment' AND pm.meta_key IN ('_wp_attached_file','_wp_attachment_metadata','_wp_attachment_backup_sizes')", ARRAY_A);
        foreach ($rows as $row) {
            $id = (int) $row['post_id'];
            $key = ['_wp_attached_file' => 'file', '_wp_attachment_metadata' => 'meta', '_wp_attachment_backup_sizes' => 'backup'][$row['meta_key']];
            $value = $key === 'file' ? $row['meta_value'] : @unserialize($row['meta_value'], ['allowed_classes' => false]);
            $this->items[$id][$key] = $key === 'file' ? (string) $value : (is_array($value) ? $value : []);
        }
        foreach ($this->items as $id => $item) {
            foreach ($this->relative_files($id) as $file) {
                $this->paths[$file][$id] = true;
                $name = wp_basename($file);
                $this->names[$name][$id] = true;
                $this->names['stem:' . self::stem($name)][$id] = true;
            }
        }
        foreach ($this->paths as $owners) if (count($owners) > 1) {
            foreach ($owners as $id => $_) $this->shared[$id] = true;
        }
    }

    public function relative_files(int $id): array {
        $item = $this->items[$id] ?? null;
        if (!$item || $item['file'] === '') return [];
        $file = wp_normalize_path($item['file']);
        $dir = dirname($file);
        $prefix = $dir === '.' ? '' : $dir . '/';
        $files = [$file];
        foreach (['original_image', 'source_image', 'animated_video', 'animated_video_poster', 'thumb'] as $key) {
            if (!empty($item['meta'][$key]) && is_string($item['meta'][$key])) $files[] = $prefix . wp_basename($item['meta'][$key]);
        }
        foreach (array_merge((array) ($item['meta']['sizes'] ?? []), $item['backup']) as $size) {
            if (is_array($size) && !empty($size['file'])) $files[] = $prefix . wp_basename($size['file']);
            if (is_array($size)) foreach ((array) ($size['sources'] ?? []) as $source) {
                if (is_array($source) && !empty($source['file'])) $files[] = $prefix . wp_basename($source['file']);
            }
        }
        foreach ((array) ($item['meta']['sources'] ?? []) as $source) {
            if (is_array($source) && !empty($source['file'])) $files[] = $prefix . wp_basename($source['file']);
        }
        return array_values(array_unique($files));
    }

    public function files(int $id) {
        $uploads = wp_get_upload_dir();
        $base = wp_normalize_path($uploads['basedir']);
        $root = realpath($base);
        $relative = $this->items[$id]['file'] ?? '';
        if (!$root || !$relative || path_is_absolute($relative) || preg_match('~(^|/)\.\.(/|$)~', $relative)) return new \WP_Error('path', '附件路徑不在本站上傳目錄，無法自動刪除。');
        $paths = [];
        foreach ($this->relative_files($id) as $file) $paths[] = $base . '/' . $file;
        $primary = $base . '/' . $relative;
        $dir = dirname($primary);
        // Include strict dimension variants left behind by previous image-size settings.
        $stems = [];
        foreach ($this->relative_files($id) as $file) $stems[self::stem(wp_basename($file))] = true;
        if (is_dir($dir)) {
            foreach (new \DirectoryIterator($dir) as $entry) {
                if (!$entry->isFile()) continue;
                $name = $entry->getFilename();
                if (isset($stems[self::stem($name)]) && preg_match('/(?:-\d+x\d+)?\.(?:jpe?g|png|gif|webp|avif)$/i', $name)) $paths[] = $entry->getPathname();
            }
        }
        $paths = array_unique($paths);
        $shared = [];
        foreach ($paths as $path) {
            $relative_path = ltrim(substr(wp_normalize_path($path), strlen($base)), '/');
            foreach (($this->paths[$relative_path] ?? []) as $owner => $_) {
                if ($owner !== $id) $shared[$owner][$relative_path] = true;
            }
        }
        if ($shared) return new \WP_Error('shared', '檔案與其他媒體附件共用，已保護。', $shared);

        $files = [];
        foreach ($paths as $path) {
            if (file_exists($path)) {
                $real = realpath($path);
                if (!$real || !str_starts_with(wp_normalize_path($real), wp_normalize_path($root) . '/') || is_link($path)) return new \WP_Error('path', '附件包含外部或符號連結檔案，已保護。');
                $files[$path] = ['path' => $path, 'root' => $base, 'bytes' => (int) filesize($path)];
            }
        }
        // The theme creates these exact per-attachment social-image caches.
        $cache = WP_CONTENT_DIR . '/cache/og-images';
        if (is_dir($cache) && !is_link($cache)) foreach (glob($cache . '/og-' . $id . '-*.jpg') ?: [] as $path) {
            if (preg_match('/^og-' . $id . '-\d+\.jpg$/D', basename($path)) && !is_link($path)) $files[$path] = ['path' => $path, 'root' => $cache, 'bytes' => (int) filesize($path)];
        }
        return array_values($files);
    }
}
