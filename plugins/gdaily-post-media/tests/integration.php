<?php
/** This test operates on its own WSL fixtures only. */
if (PHP_SAPI !== 'cli' || !in_array('--fixtures-only', $argv ?? [], true)) exit(1);

$_SERVER['HTTP_ACCEPT_ENCODING'] = '';
require dirname(__DIR__, 6) . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/image.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use GDaily\PostMedia\Admin;
use GDaily\PostMedia\Cleanup;
use GDaily\PostMedia\Media;

wp_set_current_user(1);
if (!current_user_can('manage_options')) exit(1);

function gdaily_post_media_assert($condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
    echo "PASS $message\n";
}

$post = $other = $user = 0;
$upload = [];
$attachments = [];
try {
    $post = wp_insert_post(['post_title' => 'GDaily Post Media Fixture', 'post_status' => 'draft']);
    $other = wp_insert_post(['post_title' => 'GDaily Shared Media Fixture', 'post_status' => 'draft']);
    gdaily_post_media_assert($post && $other, 'fixture drafts created');

    $pixels = imagecreatetruecolor(1200, 600);
    ob_start();
    imagepng($pixels);
    $bytes = ob_get_clean();
    $upload = wp_upload_bits('gdaily-post-media-fixture-' . bin2hex(random_bytes(5)) . '.png', null, $bytes);
    gdaily_post_media_assert(empty($upload['error']), 'fixture image uploaded');
    $original = wp_insert_attachment(['post_title' => 'Fixture image', 'post_mime_type' => 'image/png'], $upload['file'], $other);
    $attachments[] = $original;
    wp_update_attachment_metadata($original, wp_generate_attachment_metadata($original, $upload['file']));

    $url = wp_get_attachment_url($original);
    $html = '<a href="' . $url . '"><img src="' . $url . '" srcset="' . $url . ' 1200w" class="wp-image-' . $original . '"></a> [gallery ids="' . $original . '"]';
    wp_update_post(['ID' => $post, 'post_content' => wp_slash($html)]);
    wp_update_post(['ID' => $other, 'post_content' => wp_slash($html)]);
    set_post_thumbnail($post, $original);

    $media = new Media(get_post($post));
    gdaily_post_media_assert($media->ids === [$original], 'content, gallery and featured references are deduplicated');
    $result = $media->convert($original, ['width' => 800, 'webp' => true, 'quality' => 72]);
    $new = $result['id'];
    $attachments[] = $new;
    $content = get_post($post)->post_content;
    gdaily_post_media_assert($result['width'] === 800 && $result['mime'] === 'image/webp' && getimagesize(get_attached_file($new))[1] === 400, '1200 × 600 PNG converted to 800 × 400 WebP');
    gdaily_post_media_assert((int) get_post($new)->post_parent === $post, 'converted attachment belongs to the edited post in the media library');
    gdaily_post_media_assert((int) get_post_thumbnail_id($post) === $new && !str_contains($content, $url) && str_contains($content, 'wp-image-' . $new) && str_contains($content, '[gallery ids="' . $new . '"]'), 'current article, image link, gallery and featured image updated');
    gdaily_post_media_assert(get_post($other)->post_content === $html && (int) get_post($original)->post_parent === $other && is_file($upload['file']), 'shared article, original attachment parent and file preserved');

    $media = new Media(get_post($post));
    gdaily_post_media_assert($media->ids === [$new], 'reopening enumerates the converted image');
    $result = $media->convert($new, ['width' => 1000, 'webp' => false, 'quality' => 85]);
    $attachments[] = $result['id'];
    gdaily_post_media_assert($result['width'] === 1000 && getimagesize(get_attached_file($result['id']))[1] === 500, 'exact width when enlarging with aspect ratio preserved');
    gdaily_post_media_assert((int) get_post($result['id'])->post_parent === $post, 'reprocessed attachment also belongs to the edited post');
    $replacement = $result['id'];
    $old_file = get_attached_file($new);
    gdaily_post_media_assert(Cleanup::candidates(get_post($post)) === [$replacement], 'cleanup lists the replaced image and preserves originals attached to another post');
    wp_update_post(['ID' => $other, 'post_content' => wp_slash($html . '<img src="' . wp_get_attachment_url($new) . '">')]);
    try {
        Cleanup::delete(get_post($post), $replacement);
        throw new LogicException('Expected cleanup to protect an image still referenced by a different post');
    } catch (RuntimeException $error) {
        gdaily_post_media_assert(str_contains($error->getMessage(), '原圖仍有引用') && is_file($old_file), 'cleanup refuses deletion while another post references the old image');
    }
    // Remove the temporary reference and its revision before testing a successful deletion.
    wp_update_post(['ID' => $other, 'post_content' => wp_slash($html)]);
    foreach (array_keys(wp_get_post_revisions($other)) as $revision) wp_delete_post_revision($revision);
    Cleanup::delete(get_post($post), $replacement);
    gdaily_post_media_assert(!get_post($new) && !is_file($old_file) && is_file(get_attached_file($replacement)), 'cleanup removes the confirmed original and preserves its replacement');
    gdaily_post_media_assert(Cleanup::candidates(get_post($post)) === [], 'deleted originals are no longer offered');

    $user = wp_insert_user(['user_login' => 'gdaily-pm-test-' . bin2hex(random_bytes(5)), 'user_pass' => wp_generate_password()]);
    gdaily_post_media_assert(!is_wp_error($user) && $user, 'isolated settings account created');
    wp_set_current_user($user);
    $settings = new ReflectionMethod(Admin::class, 'settings');
    $save = new ReflectionMethod(Admin::class, 'save_settings');
    gdaily_post_media_assert($settings->invoke(null) === ['width' => 800, 'webp' => false, 'quality' => 82], 'first use defaults to 800 px and quality 82');
    $_POST = ['width' => '960', 'webp' => '1', 'quality' => '74'];
    $save->invoke(null);
    wp_cache_delete($user, 'user_meta');
    gdaily_post_media_assert($settings->invoke(null) === ['width' => 960, 'webp' => true, 'quality' => 74], 'saved settings survive a fresh read');
} finally {
    wp_set_current_user(1);
    if (is_int($user) && $user) wp_delete_user($user);
    foreach (array_reverse(array_filter($attachments)) as $attachment) wp_delete_attachment($attachment, true);
    if (!empty($upload['file']) && is_file($upload['file'])) wp_delete_file($upload['file']);
    if ($post) wp_delete_post($post, true);
    if ($other) wp_delete_post($other, true);
}
