<?php
/**
 * Main plugin bootstrap.
 *
 * @package UniversalPostImportExport
 */

defined( 'ABSPATH' ) || exit;

/**
 * Main plugin service container.
 */
class UPE_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var UPE_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get instance.
	 *
	 * @return UPE_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		self::load_dependencies();

		new UPE_Presets();
		new UPE_Scheduler();
		new UPE_Exporter();
		new UPE_Importer();
		new UPE_Ajax();
		new UPE_Admin();
		new UPE_Post_Export_Admin();
		new UPE_REST_Controller();

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			UPE_CLI::register();
		}
	}

	/**
	 * Load required classes.
	 *
	 * @return void
	 */
	public static function load_dependencies() {
		require_once UPE_PLUGIN_PATH . 'includes/class-upe-helpers.php';
		require_once UPE_PLUGIN_PATH . 'includes/class-upe-logger.php';
		require_once UPE_PLUGIN_PATH . 'includes/class-upe-presets.php';
		require_once UPE_PLUGIN_PATH . 'includes/class-upe-scheduler.php';
		require_once UPE_PLUGIN_PATH . 'includes/class-upe-ajax.php';
		require_once UPE_PLUGIN_PATH . 'admin/class-upe-admin.php';
		require_once UPE_PLUGIN_PATH . 'admin/class-upe-post-export-admin.php';
		require_once UPE_PLUGIN_PATH . 'exporters/class-upe-exporter.php';
		require_once UPE_PLUGIN_PATH . 'importers/class-upe-importer.php';
		require_once UPE_PLUGIN_PATH . 'rest/class-upe-rest-controller.php';
		require_once UPE_PLUGIN_PATH . 'cli/class-upe-cli.php';
	}

	/**
	 * Activation hook.
	 *
	 * @return void
	 */
	public static function activate() {
		self::load_dependencies();
		UPE_Helpers::ensure_directories();
		UPE_Logger::add( 'plugin', 'Plugin activated.' );
	}

	/**
	 * Deactivation hook.
	 *
	 * @return void
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( UPE_Scheduler::CRON_HOOK );
		UPE_Logger::add( 'plugin', 'Plugin deactivated.' );
	}
}
