<?php
namespace GDaily\Shared;
defined('ABSPATH') || exit;

final class AdminDialog {
    public static function enqueue(): void {
        $dir = __DIR__;
        wp_enqueue_style('gdaily-admin-dialog', get_theme_file_uri('/plugins/shared/admin-dialog.css'), [], (string) filemtime($dir . '/admin-dialog.css'));
        wp_enqueue_script('gdaily-admin-dialog', get_theme_file_uri('/plugins/shared/admin-dialog.js'), [], (string) filemtime($dir . '/admin-dialog.js'), true);
    }
}
