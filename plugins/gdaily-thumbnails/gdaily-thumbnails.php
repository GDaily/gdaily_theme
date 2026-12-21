<?php
/** GDaily on-demand thumbnail cache. */
namespace GDaily\Thumbnails;

defined('ABSPATH') || exit;

require_once __DIR__ . '/includes/Thumbnails.php';
require_once __DIR__ . '/includes/Admin.php';
Thumbnails::boot();
Admin::boot();
