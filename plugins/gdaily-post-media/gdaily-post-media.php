<?php
/** Plugin Name: GDaily Post Media */
namespace GDaily\PostMedia;

defined('ABSPATH') || exit;

require_once __DIR__ . '/includes/Media.php';
require_once __DIR__ . '/includes/Cleanup.php';
require_once __DIR__ . '/includes/Admin.php';
Admin::boot();
