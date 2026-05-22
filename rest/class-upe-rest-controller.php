<?php
/**
 * REST API endpoints.
 *
 * @package UniversalPostImportExport
 */

defined( 'ABSPATH' ) || exit;

/**
 * Exposes lightweight job status endpoints.
 */
class UPE_REST_Controller extends WP_REST_Controller {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register REST routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			'upe/v1',
			'/jobs/(?P<type>export|import)/(?P<job_id>[a-zA-Z0-9_-]+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_job_status' ),
				'permission_callback' => array( $this, 'permissions_check' ),
			)
		);
	}

	/**
	 * Permission callback.
	 *
	 * @return bool
	 */
	public function permissions_check() {
		return current_user_can( 'manage_options' ) || current_user_can( 'export' );
	}

	/**
	 * Return job status.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get_job_status( $request ) {
		$type  = sanitize_key( $request['type'] );
		$job   = UPE_Helpers::get_job( $type, sanitize_key( $request['job_id'] ) );
		$state = is_array( $job ) ? $job : array();

		return rest_ensure_response( $state );
	}
}
