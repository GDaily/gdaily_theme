<?php
/** Creates and deletes ONLY its own media fixture. Run in WSL with --fixtures-only. */
if (PHP_SAPI !== 'cli' || !in_array('--fixtures-only', $argv ?? [], true)) exit(1);
$_SERVER['HTTP_ACCEPT_ENCODING'] = '';
require dirname(__DIR__, 6) . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/image.php';
use GDaily\MediaCleaner\Catalog;
use GDaily\MediaCleaner\Deletion;
use GDaily\MediaCleaner\Scan;
wp_set_current_user(1);
if (!current_user_can('manage_options')) exit(1);
function gdaily_mc_assert($condition, string $label): void {
    if (!$condition) throw new RuntimeException($label);
    echo 'PASS ' . $label . "\n";
}
$id = 0; $token = ''; $paths = [];
try {
    $name = 'gdaily-mc-integration-' . bin2hex(random_bytes(6));
    $image = imagecreatetruecolor(32, 32);
    ob_start(); imagepng($image); $bytes = ob_get_clean(); imagedestroy($image);
    $upload = wp_upload_bits($name . '.png', null, $bytes);
    if ($upload['error']) throw new RuntimeException($upload['error']);
    $paths[] = $upload['file'];
    $id = wp_insert_attachment(['post_title' => $name, 'post_mime_type' => 'image/png', 'post_status' => 'inherit'], $upload['file']);
    $dir = dirname($upload['file']);
    foreach (['-150x150.png', '-400x200.webp', '-81x23.webp', '-original.png', '-backup.png'] as $suffix) {
        $path = $dir . '/' . $name . $suffix; copy($upload['file'], $path); $paths[] = $path;
    }
    wp_update_attachment_metadata($id, [
        'file' => _wp_relative_upload_path($upload['file']), 'width' => 32, 'height' => 32,
        'original_image' => $name . '-original.png',
        'sizes' => ['thumbnail' => ['file' => $name . '-150x150.png', 'width' => 150, 'height' => 150, 'mime-type' => 'image/png'], 'medium' => ['file' => $name . '-400x200.webp', 'width' => 400, 'height' => 200, 'mime-type' => 'image/webp']],
    ]);
    update_post_meta($id, '_wp_attachment_backup_sizes', ['full-orig' => ['file' => $name . '-backup.png', 'width' => 32, 'height' => 32]]);
    $cache = WP_CONTENT_DIR . '/cache/og-images'; wp_mkdir_p($cache);
    $paths[] = $cache . '/og-' . $id . '-123456.jpg'; copy($upload['file'], end($paths));
    wp_insert_comment(['comment_post_ID' => $id, 'comment_content' => 'Fixture note', 'comment_approved' => 1]);
    $catalog = new Catalog(); $manifest = $catalog->files($id);
    gdaily_mc_assert(!is_wp_error($manifest) && count($manifest) === count($paths), 'all registered, old-size, original, backup and OG files enumerated');
    $job = Scan::start(); $token = $job['token'];
    for ($step = 0; !$job['done'] && $step < 1000; $step++) $job = Scan::step($token);
    gdaily_mc_assert($job['done'] && in_array($id, Scan::read($token)['candidates'], true), 'complete real scan finds the fixture');
    gdaily_mc_assert(Deletion::remove($token, $id)['status'] === 'deleted', 'manual selection deletes only this fixture');
    foreach ($paths as $path) gdaily_mc_assert(!file_exists($path), 'removed ' . basename($path));
    global $wpdb;
    gdaily_mc_assert(!get_post($id) && !$wpdb->get_var($wpdb->prepare("SELECT meta_id FROM {$wpdb->postmeta} WHERE post_id=%d LIMIT 1", $id)) && !$wpdb->get_var($wpdb->prepare("SELECT comment_ID FROM {$wpdb->comments} WHERE comment_post_ID=%d LIMIT 1", $id)), 'attachment record, fields and comments removed');
} finally {
    if ($id && get_post($id) && str_starts_with(get_post_field('post_title', $id), 'gdaily-mc-integration-')) wp_delete_attachment($id, true);
    foreach ($paths as $path) if (file_exists($path)) wp_delete_file($path);
}
