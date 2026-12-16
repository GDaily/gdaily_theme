<?php
namespace GDaily\PostMedia;

defined('ABSPATH') || exit;

final class Media {
    private array $urls = [];
    private array $galleryIds = [];
    private array $references = [];
    private string $initialVersion;
    public array $ids = [];

    public function __construct(private \WP_Post $post) {
        $this->initialVersion = self::version($post);
        $attached = get_children([
            'post_parent' => $post->ID,
            'post_type' => 'attachment',
            'post_mime_type' => 'image',
            'post_status' => 'inherit',
            'fields' => 'ids',
        ]);
        $this->ids[] = get_post_thumbnail_id($post);
        $tags = new \WP_HTML_Tag_Processor($post->post_content);
        while ($tags->next_tag()) {
            $tag = $tags->get_tag();
            if ($tag === 'IMG') $this->ids[] = $this->image_id($tags);
            if ($tag === 'A') $this->ids[] = $this->url_id($tags->get_attribute('href'));
        }
        $this->visit_galleries($post->post_content, function (array $ids): array {
            $this->ids = array_merge($this->ids, $ids);
            return $ids;
        });
        $this->references = array_fill_keys($this->ids, true);
        $this->ids = array_values(array_unique(array_filter(array_map('intval', array_merge($this->ids, $attached)), 'wp_attachment_is_image')));
    }

    public function references(int $id): bool {
        return isset($this->references[$id]);
    }

    private function image_id(\WP_HTML_Tag_Processor $tag): int {
        if (preg_match('/(?:^|\s)wp-image-(\d+)(?=\s|$)/', (string) $tag->get_attribute('class'), $match) && wp_attachment_is_image((int) $match[1])) {
            return (int) $match[1];
        }
        return $this->url_id($tag->get_attribute('src'));
    }

    private function url_id($value): int {
        if (!is_string($value) || $value === '') return 0;
        $uploads = wp_get_upload_dir();
        $url = preg_split('/[?#]/', $value, 2)[0];
        $base = preg_replace('~^https?:~i', '', $uploads['baseurl']);
        if (str_starts_with($url, '/') && !str_starts_with($url, '//')) {
            $url = '//' . wp_parse_url(home_url(), PHP_URL_HOST) . $url;
        }
        $url = preg_replace('~^https?:~i', '', $url);
        if (!str_starts_with($url, $base . '/')) return 0;
        if (isset($this->urls[$url])) return $this->urls[$url];
        $id = attachment_url_to_postid('https:' . $url);
        if (!$id) {
            $full = preg_replace('/-\d+x\d+(?=\.[^.\/]+$)/', '', $url);
            if ($full !== $url) {
                $candidate = attachment_url_to_postid('https:' . $full)
                    ?: attachment_url_to_postid('https:' . preg_replace('/(?=\.[^.\/]+$)/', '-scaled', $full));
                $metadata = $candidate ? wp_get_attachment_metadata($candidate) : [];
                $sizes = (array) ($metadata['sizes'] ?? []);
                if (in_array(rawurldecode(wp_basename($url)), array_column($sizes, 'file'), true)) $id = $candidate;
            }
        }
        return $this->urls[$url] = (int) $id;
    }

    private function visit_galleries(string $content, callable $map): string {
        return preg_replace_callback('/' . get_shortcode_regex(['gallery']) . '/s', function ($match) use ($map) {
            if ($match[1] || $match[6]) return $match[0];
            $attributes = shortcode_parse_atts($match[3]);
            $explicit = !empty($attributes['ids']) || !empty($attributes['include']);
            if ($explicit) {
                $ids = wp_parse_id_list(!empty($attributes['ids']) ? $attributes['ids'] : $attributes['include']);
            } else {
                $ids = $this->galleryIds[$match[3]] ??= array_values(get_children([
                    'post_parent' => absint($attributes['id'] ?? $this->post->ID),
                    'post_type' => 'attachment',
                    'post_status' => 'inherit',
                    'post_mime_type' => 'image',
                    'exclude' => $attributes['exclude'] ?? '',
                    'orderby' => $attributes['orderby'] ?? 'menu_order ID',
                    'order' => $attributes['order'] ?? 'ASC',
                    'fields' => 'ids',
                ]));
            }
            $updated = $map($ids);
            if ($ids === $updated) return $match[0];
            $key = !empty($attributes['ids']) ? 'ids' : (!empty($attributes['include']) ? 'include' : 'ids');
            $value = $key . '="' . implode(',', $updated) . '"';
            $params = $explicit
                ? preg_replace('/(?<!\S)' . $key . '\s*=\s*(?:"[^"]*"|\'[^\']*\'|\S+)/i', $value, $match[3], 1)
                : rtrim($match[3]) . ' ' . $value;
            return substr_replace($match[0], $params, strlen('[gallery'), strlen($match[3]));
        }, $content);
    }

    private function replace_references(int $source, int $new, array $image): string {
        $url = wp_get_attachment_url($new);
        $tags = new \WP_HTML_Tag_Processor($this->post->post_content);
        while ($tags->next_tag()) {
            $tag = $tags->get_tag();
            if ($tag === 'A' && $this->url_id($tags->get_attribute('href')) === $source) $tags->set_attribute('href', $url);
            if ($tag !== 'IMG' || $this->image_id($tags) !== $source) continue;
            $tags->set_attribute('src', $url);
            $tags->remove_class('wp-image-' . $source);
            $tags->add_class('wp-image-' . $new);
            foreach (['srcset', 'sizes', 'data-src', 'data-srcset', 'data-sizes'] as $attribute) $tags->remove_attribute($attribute);
            $tags->set_attribute('width', (string) $image['width']);
            $tags->set_attribute('height', (string) $image['height']);
        }
        return $this->visit_galleries($tags->get_updated_html(), static function (array $ids) use ($source, $new): array {
            return array_map(static fn(int $id): int => $id === $source ? $new : $id, $ids);
        });
    }

    public static function version(\WP_Post $post): string {
        return hash('sha256', $post->post_content . "\0" . get_post_thumbnail_id($post));
    }

    public function convert(int $id, array $settings): array {
        if (!in_array($id, $this->ids, true) || !current_user_can('edit_post', $id)) throw new \RuntimeException('這張圖片已不在可處理的文章媒體清單中。');
        $attachment = get_post($id);
        $source = wp_get_original_image_path($id);
        if (!$source || !is_file($source)) throw new \RuntimeException('找不到可讀取的原始圖片。');
        $mime = $settings['webp'] ? 'image/webp' : get_post_mime_type($id);
        if (!in_array(get_post_mime_type($id), ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw new \RuntimeException('批次處理支援 JPEG、PNG 和 WebP。');
        }
        $editor = self::checked(wp_get_image_editor($source));
        $size = $editor->get_size();
        $width = $settings['width'];
        $height = max(1, (int) round($size['height'] * $width / $size['width']));
        if ($width * $height > 40000000) throw new \RuntimeException('調整後的圖片超過 4,000 萬像素，請縮小指定寬度。');
        if ($size['width'] !== $width) {
            // WordPress clamps upscaling and skips one-pixel changes by default.
            $dimensions = static fn(): array => [0, 0, 0, 0, $width, $height, $size['width'], $size['height']];
            add_filter('image_resize_dimensions', $dimensions);
            try {
                self::checked($editor->resize($width, $height));
            } finally {
                remove_filter('image_resize_dimensions', $dimensions);
            }
        }
        if ($mime === 'image/webp') self::checked($editor->set_quality($settings['quality']));

        $upload = wp_upload_dir();
        if ($upload['error']) throw new \RuntimeException($upload['error']);
        $extension = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime];
        $filename = wp_unique_filename($upload['path'], pathinfo($source, PATHINFO_FILENAME) . '-gdaily-' . bin2hex(random_bytes(5)) . '.' . $extension);
        $image = self::checked($editor->save(trailingslashit($upload['path']) . $filename, $mime));

        $new = 0;
        $featured = false;
        try {
            $new = self::checked(wp_insert_attachment(wp_slash([
                'post_title' => $attachment->post_title,
                'post_excerpt' => $attachment->post_excerpt,
                'post_content' => $attachment->post_content,
                'post_mime_type' => $image['mime-type'],
            ]), $image['path'], $this->post->ID, true));
            require_once ABSPATH . 'wp-admin/includes/image.php';
            $disableScaling = static fn($threshold, $size, $file, $attachment) => $attachment === $new ? false : $threshold;
            add_filter('big_image_size_threshold', $disableScaling, 10, 4);
            try {
                $metadata = wp_generate_attachment_metadata($new, $image['path']);
            } finally {
                remove_filter('big_image_size_threshold', $disableScaling, 10);
            }
            if (empty($metadata['width'])) throw new \RuntimeException('無法產生新版圖片的媒體資料。');
            wp_update_attachment_metadata($new, $metadata);
            update_post_meta($new, '_wp_attachment_image_alt', wp_slash(get_post_meta($id, '_wp_attachment_image_alt', true)));
            if (!add_post_meta($new, Cleanup::SOURCE, $id, true)) throw new \RuntimeException('無法記錄新版圖片的來源。');

            $content = $this->replace_references($id, $new, $image);
            wp_cache_delete($this->post->ID, 'posts');
            wp_cache_delete($this->post->ID, 'post_meta');
            $current = get_post($this->post->ID);
            if (!$current || self::version($current) !== $this->initialVersion) {
                throw new \RuntimeException('文章已在其他工作階段變更，請重新載入。');
            }
            if ((int) get_post_thumbnail_id($current) === $id) {
                $featured = true;
                set_post_thumbnail($current, $new);
                if ((int) get_post_thumbnail_id($current) !== $new) {
                    throw new \RuntimeException('特色圖片更新失敗。');
                }
            }
            if ($content !== $current->post_content) {
                self::checked(wp_update_post(['ID' => $current->ID, 'post_content' => wp_slash($content)], true));
            }
        } catch (\Throwable $error) {
            if ($featured) set_post_thumbnail($this->post, $id);
            if ($new) wp_delete_attachment($new, true);
            else wp_delete_file($image['path']);
            throw $error;
        }
        $stored = wp_get_attachment_metadata($new);
        return ['id' => $new, 'width' => (int) $stored['width'], 'mime' => get_post_mime_type($new)];
    }

    private static function checked($result) {
        if (is_wp_error($result)) throw new \RuntimeException($result->get_error_message());
        return $result;
    }
}
