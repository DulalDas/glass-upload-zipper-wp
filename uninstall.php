<?php
/**
 * Remove plugin options on uninstall. Uploaded files are never touched.
 *
 * @package GlassUploadZipper
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'guz_custom_folders' );
delete_option( 'guz_max_mb' );
