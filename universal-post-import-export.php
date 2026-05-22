<?php
/**
 * Plugin Name: Universal Post Import Export
 * Plugin URI:  https://example.com/
 * Description: Selectively export and import posts, pages, WooCommerce data, and custom post content from one WordPress dashboard.
 * Version:     1.0.0
 * Author:      GitHub Copilot
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: universal-post-import-export
 *
 * @package UniversalPostImportExport
 */

defined( 'ABSPATH' ) || exit;

define( 'UPE_VERSION', '1.0.0' );
define( 'UPE_PLUGIN_FILE', __FILE__ );
define( 'UPE_PLUGIN_PATH', plugin_dir_path( __FILE__ ) );
define( 'UPE_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once UPE_PLUGIN_PATH . 'includes/class-upe-plugin.php';

register_activation_hook( UPE_PLUGIN_FILE, array( 'UPE_Plugin', 'activate' ) );
register_deactivation_hook( UPE_PLUGIN_FILE, array( 'UPE_Plugin', 'deactivate' ) );

UPE_Plugin::instance();
