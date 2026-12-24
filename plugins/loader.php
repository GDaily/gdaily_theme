<?php
/** Explicit registry for independent theme add-ons. */
defined('ABSPATH') || exit;
$gdaily_addons = apply_filters('gdaily_theme_plugins', [
    'gdaily-media-cleaner' => true,
    'gdaily-thumbnails' => true,
    'gdaily-frontend-colors' => true,
    'gdaily-code-inserter' => true,
    'gdaily-related-articles' => true,
    'gdaily-comments' => getenv('GDAILY_COMMENTS_ENABLED') === '1',
    'gdaily-post-media' => true,
]);
foreach ($gdaily_addons as $slug => $enabled) {
    if (!$enabled || !is_string($slug) || !preg_match('/^[a-z0-9-]+$/D', $slug)) continue;
    $entry = __DIR__ . '/' . $slug . '/' . $slug . '.php';
    if (is_file($entry)) require_once $entry;
}
unset($gdaily_addons, $slug, $enabled, $entry);
