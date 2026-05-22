<?php
/**
 * Activity logging.
 *
 * @package UniversalPostImportExport
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stores plugin activity logs.
 */
class UPE_Logger {

	/**
	 * Option key.
	 */
	const OPTION_KEY = 'upe_activity_logs';

	/**
	 * Add a log entry.
	 *
	 * @param string $action Action key.
	 * @param string $message Log message.
	 * @param array  $context Optional context.
	 * @return void
	 */
	public static function add( $action, $message, $context = array() ) {
		$logs   = self::get_logs();
		$logs[] = array(
			'timestamp' => current_time( 'mysql' ),
			'user'      => get_current_user_id(),
			'action'    => sanitize_key( $action ),
			'message'   => sanitize_text_field( $message ),
			'context'   => $context,
		);

		$logs = array_slice( $logs, -200 );

		update_option( self::OPTION_KEY, $logs, false );
	}

	/**
	 * Fetch logs.
	 *
	 * @return array
	 */
	public static function get_logs() {
		$logs = get_option( self::OPTION_KEY, array() );

		return is_array( $logs ) ? $logs : array();
	}
}
