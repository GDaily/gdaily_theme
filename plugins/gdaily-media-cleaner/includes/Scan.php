<?php
namespace GDaily\MediaCleaner;

use GDaily\MediaSafety\Catalog;
use GDaily\MediaSafety\References;
defined('ABSPATH') || exit;

final class Scan {
    private static function key(string $token): string {
        if (!preg_match('/^[a-f0-9]{32}$/D', $token)) throw new \RuntimeException('掃描識別碼無效。');
        return 'gdaily_mc_' . get_current_user_id() . '_' . $token;
    }
    public static function read(string $token): array {
        $state = get_transient(self::key($token));
        if (!is_array($state) || ($state['user'] ?? 0) !== get_current_user_id()) throw new \RuntimeException('掃描結果已過期，請重新掃描。');
        return $state;
    }
    public static function save(string $token, array $state): void {
        set_transient(self::key($token), $state, 12 * HOUR_IN_SECONDS);
    }
    public static function latest(): string {
        return (string) get_transient('gdaily_mc_latest_' . get_current_user_id());
    }
    public static function start(): array {
        $catalog = new Catalog();
        $token = bin2hex(random_bytes(16));
        $state = ['user' => get_current_user_id(), 'started' => time(), 'stage' => 0, 'cursor' => 0, 'processed' => 0, 'total' => count($catalog->items), 'max_id' => $catalog->items ? max(array_keys($catalog->items)) : 0, 'used' => [], 'candidates' => [], 'done' => false];
        self::save($token, $state);
        set_transient('gdaily_mc_latest_' . get_current_user_id(), $token, 12 * HOUR_IN_SECONDS);
        return ['token' => $token] + self::progress($state);
    }
    public static function step(string $token): array {
        $state = self::read($token);
        if ($state['done']) return self::progress($state);
        $catalog = new Catalog();
        $phase = References::PHASES[$state['stage']] ?? null;
        if ($phase === 'theme') {
            $paths = References::theme_files();
            $chunk = array_slice($paths, $state['cursor'], 25);
            foreach ($chunk as $path) {
                $text = file_get_contents($path);
                if ($text === false) throw new \RuntimeException('無法讀取主題檔案，請確認權限後重新掃描。');
                References::consume($text, $catalog, $state['used'], '主題檔案');
            }
            $state['cursor'] += count($chunk);
            $state['processed'] += count($chunk);
            if (count($chunk) < 25) { $state['stage']++; $state['cursor'] = 0; }
        } elseif ($phase !== null) {
            $rows = References::rows($phase, $state['cursor']);
            foreach ($rows as $row) {
                References::consume((string) $row['scan_value'], $catalog, $state['used'], $phase);
                $state['cursor'] = (int) $row['scan_cursor'];
            }
            $state['processed'] += count($rows);
            if (count($rows) < 500) { $state['stage']++; $state['cursor'] = 0; }
        }
        if ($state['stage'] >= count(References::PHASES)) {
            foreach ($catalog->items as $id => $item) {
                if ($id > $state['max_id'] || isset($state['used'][$id]) || isset($catalog->shared[$id]) || $item['file'] === '') continue;
                $extra = apply_filters('gdaily_media_cleaner_reference', null, $id);
                if ($extra) { $state['used'][$id] = (string) $extra; continue; }
                $state['candidates'][] = $id;
            }
            $state['done'] = true;
        }
        self::save($token, $state);
        return self::progress($state);
    }
    public static function progress(array $state): array {
        $labels = ['posts' => '文章、頁面與下載內容', 'postmeta' => '特色圖片與自訂欄位', 'options' => '網站與主題設定', 'usermeta' => '使用者設定', 'termmeta' => '分類設定', 'comments' => '留言內容', 'theme' => '主題檔案'];
        return ['done' => $state['done'], 'total' => $state['total'], 'processed' => $state['processed'], 'stage' => $labels[References::PHASES[$state['stage']] ?? ''] ?? '掃描完成', 'percent' => $state['done'] ? 100 : (int) floor($state['stage'] / count(References::PHASES) * 100), 'count' => count($state['candidates']), 'started' => wp_date('Y/m/d H:i', $state['started'])];
    }
    public static function exclude(string $token, int $id, ?string $reason = null): void {
        $state = self::read($token);
        $state['candidates'] = array_values(array_diff($state['candidates'], [$id]));
        if ($reason) $state['used'][$id] = $reason;
        self::save($token, $state);
    }
    public static function deletion_plan(string $token): array {
        $state = self::read($token);
        if (!$state['done']) throw new \RuntimeException('掃描尚未完成，無法刪除全部結果。');
        $ids = array_values(array_unique(array_map('intval', $state['candidates'])));
        return ['ids' => $ids, 'count' => count($ids)];
    }

    public static function listing(string $token, string $search, int $page): array {
        $state = self::read($token);
        if (!$state['done']) return self::progress($state) + ['rows' => [], 'pages' => 0];
        $catalog = new Catalog();
        $ids = array_values(array_filter($state['candidates'], static function ($id) use ($catalog, $search): bool {
            $item = $catalog->items[$id] ?? null;
            return $item && ($search === '' || mb_stripos($id . ' ' . $item['post_title'] . ' ' . $item['file'], $search) !== false);
        }));
        $pages = max(1, (int) ceil(count($ids) / 30));
        $page = min(max(1, $page), $pages);
        $rows = [];
        foreach (array_slice($ids, ($page - 1) * 30, 30) as $id) {
            $item = $catalog->items[$id];
            $files = $catalog->files($id);
            $blocked = is_wp_error($files) ? $files->get_error_message() : '';
            $shared = [];
            if ($blocked && $files->get_error_code() === 'shared') {
                foreach ($files->get_error_data('shared') as $owner => $paths) {
                    $attachment = $catalog->items[$owner];
                    $shared[] = [
                        'id' => $owner,
                        'title' => $attachment['post_title'] ?: wp_basename($attachment['file']),
                        'edit' => get_edit_post_link($owner, 'raw'),
                        'paths' => array_keys($paths),
                    ];
                }
            }
            $bytes = $blocked ? 0 : array_sum(array_column($files, 'bytes'));
            $rows[] = ['id' => $id, 'title' => $item['post_title'] ?: wp_basename($item['file']), 'file' => $item['file'], 'date' => substr($item['post_date'], 0, 10), 'thumbnail' => esc_url_raw(wp_get_attachment_image_url($id, 'thumbnail') ?: wp_mime_type_icon($id)), 'edit' => get_edit_post_link($id, 'raw'), 'files' => $blocked ? 0 : count($files), 'size' => size_format($bytes), 'blocked' => $blocked, 'shared' => $shared];
        }
        return self::progress($state) + ['rows' => $rows, 'page' => $page, 'pages' => $pages, 'matches' => count($ids)];
    }
}
