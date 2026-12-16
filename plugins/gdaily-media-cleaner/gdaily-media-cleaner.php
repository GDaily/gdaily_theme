<?php
/**
 * Plugin Name: GDaily Media Cleaner
 * Description: Scan media references and manually remove selected unused attachments.
 * Version: 1.0.0
 */
namespace GDaily\MediaCleaner;
defined('ABSPATH') || exit;
require_once dirname(__DIR__) . '/shared/Catalog.php';
require_once dirname(__DIR__) . '/shared/References.php';
require_once __DIR__ . '/includes/Scan.php';
require_once __DIR__ . '/includes/Deletion.php';
require_once __DIR__ . '/includes/Admin.php';
Admin::boot(__DIR__);
