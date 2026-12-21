<?php
namespace GDaily\Thumbnails;

defined('ABSPATH') || exit;

final class Thumbnails {
    public static function boot(): void {
        // Avoid competing image_downsize filters during migration or rollback.
        if (in_array('thumbnails/plugin.php', (array) get_option('active_plugins', []), true) || is_admin()) return;
        add_filter('image_downsize', [self::class, 'downsize'], 10, 3);
    }

    public static function downsize($result, $id, $size) {
        if ($result) return $result;
        if (is_string($size)) {
            // Keep WordPress's built-in sizes and full images unchanged.
            if (in_array($size, ['thumb', 'thumbnail', 'medium', 'large', 'full'], true)) return false;
            $sizes = wp_get_additional_image_sizes();
            if (!isset($sizes[$size])) return false;
            $width = (int) $sizes[$size]['width'];
            $height = (int) $sizes[$size]['height'];
            $crop = $sizes[$size]['crop'] ?? false;
        } elseif (is_array($size) && isset($size[0], $size[1])) {
            $width = (int) $size[0];
            $height = (int) $size[1];
            $crop = $size[2] ?? false;
        } else return false;

        if ($width < 1 || $height < 1 || $width > 4096 || $height > 4096 || !wp_attachment_is_image($id)) return false;
        $source = get_attached_file($id);
        if (!$source || !is_file($source) || !is_readable($source)) return false;
        $uploads = wp_get_upload_dir();
        $base = realpath($uploads['basedir']);
        $real = realpath($source);
        if (!$base || !$real || strpos($real, $base . DIRECTORY_SEPARATOR) !== 0) return false;
        $ext = strtolower(pathinfo($real, PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'], true)) return false;
        $position = is_array($crop) ? array_values($crop) : ($crop ? ['center', 'center'] : false);
        if (is_array($position) && (count($position) !== 2 || !in_array($position[0], ['left', 'center', 'right'], true) || !in_array($position[1], ['top', 'center', 'bottom'], true))) return false;
        $mtime = filemtime($real);
        if ($mtime === false) return false;
        // Include the output format and quality so old cached variants remain valid.
        $key = hash('sha256', wp_json_encode([$id, $real, $mtime, filesize($real), $width, $height, $position, 'image/webp', 82]));
        $relative = substr($key, 0, 2) . '/' . $key . '.webp';
        $dir = WP_CONTENT_DIR . '/cache/gdaily-thumbnails/' . substr($key, 0, 2);
        $target = WP_CONTENT_DIR . '/cache/gdaily-thumbnails/' . $relative;
        if (!is_file($target)) {
            if (!wp_mkdir_p($dir)) return false;
            $lock = fopen($target . '.lock', 'c');
            if (!$lock) return false;
            try {
                if (!flock($lock, LOCK_EX)) return false;
                if (!is_file($target)) {
                    $editor = wp_get_image_editor($real);
                    if (is_wp_error($editor)) return false;
                    if (is_wp_error($editor->set_quality(82))) return false;
                    if ($position) add_filter('image_resize_dimensions', [self::class, 'cropDimensions'], 10, 6);
                    try { $resized = $editor->resize($width, $height, $position); }
                    finally { if ($position) remove_filter('image_resize_dimensions', [self::class, 'cropDimensions'], 10); }
                    if (is_wp_error($resized)) return false;
                    // Save beside the target then rename atomically.
                    $temp = $dir . '/.' . $key . '-' . wp_generate_password(12, false) . '.webp';
                    $saved = $editor->save($temp, 'image/webp');
                    if (is_wp_error($saved) || !is_file($temp)) { if (is_file($temp)) @unlink($temp); return false; }
                    $output = @getimagesize($temp);
                    if (!$output || ($output['mime'] ?? '') !== 'image/webp') { @unlink($temp); return false; }
                    if (!@rename($temp, $target)) { @unlink($temp); return false; }
                }
            } finally {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }
        $dimensions = @getimagesize($target);
        if (!$dimensions) return false;
        // Older cached images acquire an ownership record the next time they are used.
        $index = $target . '.json';
        if (!is_file($index)) {
            $lock = @fopen($target . '.lock', 'c');
            if ($lock) {
                try {
                    if (flock($lock, LOCK_EX) && is_file($target) && !is_file($index)) {
                        $temp = $dir . '/.' . $key . '-' . wp_generate_password(12, false) . '.json';
                        if (file_put_contents($temp, wp_json_encode(['attachment_id' => (int) $id])) !== false) {
                            if (!@rename($temp, $index)) @unlink($temp);
                        }
                    }
                } finally { flock($lock, LOCK_UN); fclose($lock); }
            }
        }
        return [WP_CONTENT_URL . '/cache/gdaily-thumbnails/' . $relative, $dimensions[0], $dimensions[1], true];
    }

    /** Match the previous plugin's centered crop, including upscaling small images. */
    public static function cropDimensions($output, $origW, $origH, $newW, $newH, $crop) {
        if (!$crop || !$origW || !$origH || !$newW || !$newH) return $output;
        $position = is_array($crop) ? $crop : ['center', 'center'];
        $ratio = max($newW / $origW, $newH / $origH);
        $cropW = (int) round($newW / $ratio);
        $cropH = (int) round($newH / $ratio);
        $x = $position[0] === 'left' ? 0 : ($position[0] === 'right' ? $origW - $cropW : floor(($origW - $cropW) / 2));
        $y = $position[1] === 'top' ? 0 : ($position[1] === 'bottom' ? $origH - $cropH : floor(($origH - $cropH) / 2));
        return [0, 0, (int) $x, (int) $y, (int) $newW, (int) $newH, $cropW, $cropH];
    }
}
