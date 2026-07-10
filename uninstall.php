<?php
/**
 * Uninstall cleanup for Image Preload Rules.
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

delete_option('image_preload_rules');
