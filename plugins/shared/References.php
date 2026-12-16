<?php
namespace GDaily\MediaSafety;
defined('ABSPATH') || exit;

final class References {
    public const PHASES = ['posts', 'postmeta', 'options', 'usermeta', 'termmeta', 'comments', 'theme'];

    public static function consume(string $text, Catalog $catalog, array &$used, string $reason): void {
        $raw = $text;
        $text = rawurldecode(html_entity_decode(str_replace(['\\/', '\\u002f', '\\u002F'], '/', $text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        preg_match_all('/(?<![a-zA-Z0-9\x80-\xFF])([0-9]{1,12})(?![a-zA-Z0-9\x80-\xFF])/', $text, $numbers);
        foreach ($numbers[1] as $number) {
            $id = (int) $number;
            if (isset($catalog->items[$id])) $used[$id] = $reason;
        }
        // Full paths preserve filenames containing spaces; plain names cover serialized fields.
        preg_match_all('~/(?P<file>[^/<>"\'\r\n?&#]{1,512}?\.[a-zA-Z0-9]{1,12})(?=[\s"\'?&#),;\]}]|$)~', $text, $paths);
        if (preg_last_error() !== PREG_NO_ERROR) throw new \RuntimeException('引用內容無法完整解析，已停止掃描。');
        preg_match_all('~(?<![a-zA-Z0-9\x80-\xFF_%@()+\~.\x2D])[a-zA-Z0-9\x80-\xFF_%@()+\~.\x2D]{1,512}\.[a-zA-Z0-9]{1,12}~', $text, $names);
        if (preg_last_error() !== PREG_NO_ERROR) throw new \RuntimeException('媒體檔名無法完整解析，已停止掃描。');
        $tokens = array_merge($paths[1], $names[0], [trim($text, " \t\n\r\0\x0B\"'")]);
        foreach ($tokens as $name) {
            $name = wp_basename(trim($name));
            foreach (array_unique([$name, 'stem:' . Catalog::stem($name)]) as $key) {
                foreach (($catalog->names[$key] ?? []) as $id => $_) $used[$id] = $reason;
            }
        }
        if (is_serialized($raw)) {
            $value = @unserialize($raw, ['allowed_classes' => false]);
            self::values($value, $catalog, $used, $reason);
        } elseif (str_starts_with(ltrim($raw), '{') || str_starts_with(ltrim($raw), '[')) {
            $value = json_decode($raw, true);
            if (is_array($value)) self::values($value, $catalog, $used, $reason);
        }
    }

    private static function values($value, Catalog $catalog, array &$used, string $reason, int $depth = 0): void {
        if ($depth > 30) return;
        if (is_array($value)) foreach ($value as $part) self::values($part, $catalog, $used, $reason, $depth + 1);
        elseif (is_int($value) || (is_string($value) && ctype_digit($value))) {
            if (isset($catalog->items[(int) $value])) $used[(int) $value] = $reason;
        } elseif (is_string($value)) {
            $name = wp_basename(strtok(rawurldecode(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8')), '?') ?: '');
            foreach ([$name, 'stem:' . Catalog::stem($name)] as $key) foreach (($catalog->names[$key] ?? []) as $id => $_) $used[$id] = $reason;
        }
    }

    public static function theme_files(): array {
        $files = [];
        $roots = array_unique([get_template_directory(), get_stylesheet_directory()]);
        foreach ($roots as $root) {
            $filter = new \RecursiveCallbackFilterIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS), static function ($entry): bool {
                return !$entry->isLink() && !in_array($entry->getFilename(), ['vendor', 'node_modules', '.git'], true);
            });
            foreach (new \RecursiveIteratorIterator($filter) as $file) {
                if ($file->isFile() && in_array(strtolower($file->getExtension()), ['php', 'css', 'js', 'json', 'html', 'svg'], true)) $files[] = $file->getPathname();
            }
        }
        return array_values(array_unique($files));
    }

    public static function rows(string $phase, int $cursor, int $limit = 500, int $replaced_post = 0): array {
        global $wpdb;
        // Replacing a picture may leave its URL in this article's revision history.
        $skip_revisions = $replaced_post ? $wpdb->prepare(" AND NOT (p.post_type='revision' AND p.post_parent=%d)", $replaced_post) : '';
        $skip_provenance = $replaced_post ? " AND NOT (p.post_type='attachment' AND pm.meta_key='_gdaily_pm_source')" : '';
        switch ($phase) {
            case 'posts': $sql = "SELECT ID AS scan_cursor, CONCAT(post_content,' ',post_excerpt) AS scan_value FROM {$wpdb->posts} p WHERE ID>%d $skip_revisions ORDER BY ID LIMIT %d"; break;
            case 'postmeta': $sql = "SELECT pm.meta_id AS scan_cursor, pm.meta_value AS scan_value FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID=pm.post_id WHERE pm.meta_id>%d AND (p.post_type<>'attachment' OR pm.meta_key NOT IN ('_wp_attached_file','_wp_attachment_metadata','_wp_attachment_backup_sizes','_wp_attachment_image_alt')) $skip_revisions $skip_provenance ORDER BY pm.meta_id LIMIT %d"; break;
            case 'options':
                $skip = " AND option_name NOT LIKE '" . $wpdb->esc_like('_transient_') . "%' AND option_name NOT LIKE '" . $wpdb->esc_like('_site_transient_') . "%'";
                $sql = "SELECT option_id AS scan_cursor, option_value AS scan_value FROM {$wpdb->options} WHERE option_id>%d $skip ORDER BY option_id LIMIT %d"; break;
            case 'usermeta': $sql = "SELECT umeta_id AS scan_cursor, meta_value AS scan_value FROM {$wpdb->usermeta} WHERE umeta_id>%d ORDER BY umeta_id LIMIT %d"; break;
            case 'termmeta': $sql = "SELECT meta_id AS scan_cursor, meta_value AS scan_value FROM {$wpdb->termmeta} WHERE meta_id>%d ORDER BY meta_id LIMIT %d"; break;
            case 'comments': $sql = "SELECT comment_ID AS scan_cursor, comment_content AS scan_value FROM {$wpdb->comments} WHERE comment_ID>%d ORDER BY comment_ID LIMIT %d"; break;
            default: return [];
        }
        $rows = $wpdb->get_results($wpdb->prepare($sql, $cursor, $limit), ARRAY_A);
        if ($wpdb->last_error) throw new \RuntimeException('讀取媒體引用時失敗，請重新掃描。');
        return $rows ?: [];
    }

    public static function fresh(int $id, Catalog $catalog, int $replaced_post = 0): ?string {
        $used = [];
        // Only index the requested target when rechecking; ownership information remains intact.
        $target = clone $catalog;
        $target->items = isset($catalog->items[$id]) ? [$id => $catalog->items[$id]] : [];
        foreach ($target->names as $key => $owners) {
            if (isset($owners[$id])) $target->names[$key] = [$id => true]; else unset($target->names[$key]);
        }
        foreach (self::PHASES as $phase) {
            if ($phase === 'theme') {
                foreach (self::theme_files() as $path) {
                    $text = file_get_contents($path);
                    if ($text === false) throw new \RuntimeException('無法讀取主題檔案，已停止刪除。');
                    self::consume($text, $target, $used, '主題檔案');
                    if (isset($used[$id])) return $used[$id];
                }
            } else {
                $cursor = 0;
                while ($rows = self::rows($phase, $cursor, 1000, $replaced_post)) {
                    foreach ($rows as $row) {
                        self::consume((string) $row['scan_value'], $target, $used, $phase);
                        $cursor = (int) $row['scan_cursor'];
                        if (isset($used[$id])) return $used[$id];
                    }
                }
            }
        }
        $custom = apply_filters('gdaily_media_cleaner_reference', null, $id);
        return $custom ? (string) $custom : null;
    }
}
