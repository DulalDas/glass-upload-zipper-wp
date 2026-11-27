<?php
/**
 * Plugin Name:       Glass Upload Zipper
 * Plugin URI:        https://www.facebook.com/share/1CJkZsQtna/
 * Description:       Download every file uploaded through your WordPress forms as one ZIP. Works with Fluent Forms, WPForms, Forminator, Gravity Forms and any custom upload folder. Created by Dulal Das.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Dulal Das
 * Author URI:        https://www.facebook.com/share/1CJkZsQtna/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       glass-upload-zipper
 *
 * @package GlassUploadZipper
 */

defined( 'ABSPATH' ) || exit;

define( 'GUZ_VERSION', '1.0.0' );
define( 'GUZ_DIR', plugin_dir_path( __FILE__ ) );
define( 'GUZ_URL', plugin_dir_url( __FILE__ ) );

require_once GUZ_DIR . 'includes/class-guz-scanner.php';
require_once GUZ_DIR . 'includes/class-guz-admin.php';

add_action( 'plugins_loaded', array( 'GUZ_Admin', 'init' ) );
