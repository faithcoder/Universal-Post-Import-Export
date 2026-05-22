<?php
/**
 * AJAX handlers.
 *
 * @package UniversalPostImportExport
 */

defined( 'ABSPATH' ) || exit;

/**
 * Handles admin AJAX requests.
 */
class UPE_Ajax {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'wp_ajax_upe_list_posts', array( $this, 'list_posts' ) );
		add_action( 'wp_ajax_upe_start_export', array( $this, 'start_export' ) );
		add_action( 'wp_ajax_upe_process_export', array( $this, 'process_export' ) );
		add_action( 'wp_ajax_upe_save_preset', array( $this, 'save_preset' ) );
		add_action( 'wp_ajax_upe_delete_preset', array( $this, 'delete_preset' ) );
		add_action( 'wp_ajax_upe_start_import_upload', array( $this, 'start_import_upload' ) );
		add_action( 'wp_ajax_upe_start_import_url', array( $this, 'start_import_url' ) );
		add_action( 'wp_ajax_upe_process_import', array( $this, 'process_import' ) );
		add_action( 'wp_ajax_upe_retry_failed_import', array( $this, 'retry_failed_import' ) );
	}

	/**
	 * Render filtered content rows.
	 *
	 * @return void
	 */
	public function list_posts() {
		$this->verify_request( 'export' );

		$filters = UPE_Helpers::sanitize_filters( wp_unslash( $_POST ) );
		$listing = ( new UPE_Exporter() )->get_listing_data( $filters );

		wp_send_json_success(
			array(
				'html' => UPE_Admin::render_listing_table( $listing ),
			)
		);
	}

	/**
	 * Start an export job.
	 *
	 * @return void
	 */
	public function start_export() {
		$this->verify_request( 'export' );

		$args     = wp_unslash( $_POST );
		$exporter = new UPE_Exporter();
		$job      = $exporter->create_export_job(
			array(
				'post_type'        => isset( $args['post_type'] ) ? $args['post_type'] : 'post',
				'category'         => isset( $args['category'] ) ? $args['category'] : '',
				'tag'              => isset( $args['tag'] ) ? $args['tag'] : '',
				'author'           => isset( $args['author'] ) ? $args['author'] : 0,
				'status'           => isset( $args['status'] ) ? $args['status'] : '',
				'date_from'        => isset( $args['date_from'] ) ? $args['date_from'] : '',
				'date_to'          => isset( $args['date_to'] ) ? $args['date_to'] : '',
				'custom_taxonomy'  => isset( $args['custom_taxonomy'] ) ? $args['custom_taxonomy'] : '',
				'custom_tax_value' => isset( $args['custom_tax_value'] ) ? $args['custom_tax_value'] : '',
				'search'           => isset( $args['search'] ) ? $args['search'] : '',
				'format'           => isset( $args['format'] ) ? $args['format'] : 'json',
				'scope'            => isset( $args['scope'] ) ? $args['scope'] : 'selected',
				'selected_ids'     => isset( $args['selected_ids'] ) ? (array) $args['selected_ids'] : array(),
				'migration_mode'   => ! empty( $args['migration_mode'] ),
			)
		);

		wp_send_json_success(
			array(
				'job_id'     => $job['job_id'],
				'total'      => $job['total'],
				'processing' => true,
			)
		);
	}

	/**
	 * Process an export job batch.
	 *
	 * @return void
	 */
	public function process_export() {
		$this->verify_request( 'export' );

		$job_id = isset( $_POST['job_id'] ) ? sanitize_key( wp_unslash( $_POST['job_id'] ) ) : '';
		$result = ( new UPE_Exporter() )->process_export_job( $job_id );

		if ( ! empty( $result['error'] ) ) {
			wp_send_json_error( $result, 400 );
		}

		wp_send_json_success( $result );
	}

	/**
	 * Save an export preset.
	 *
	 * @return void
	 */
	public function save_preset() {
		$this->verify_request( 'manage_options' );

		$args = wp_unslash( $_POST );
		$name = isset( $args['name'] ) ? sanitize_text_field( $args['name'] ) : '';

		if ( ! $name ) {
			wp_send_json_error( array( 'message' => __( 'Preset name is required.', 'universal-post-import-export' ) ), 400 );
		}

		$preset = UPE_Presets::save_preset(
			$name,
			array(
				'post_type'        => isset( $args['post_type'] ) ? sanitize_key( $args['post_type'] ) : 'post',
				'category'         => isset( $args['category'] ) ? sanitize_text_field( $args['category'] ) : '',
				'tag'              => isset( $args['tag'] ) ? sanitize_text_field( $args['tag'] ) : '',
				'author'           => isset( $args['author'] ) ? absint( $args['author'] ) : 0,
				'status'           => isset( $args['status'] ) ? sanitize_key( $args['status'] ) : '',
				'date_from'        => isset( $args['date_from'] ) ? sanitize_text_field( $args['date_from'] ) : '',
				'date_to'          => isset( $args['date_to'] ) ? sanitize_text_field( $args['date_to'] ) : '',
				'custom_taxonomy'  => isset( $args['custom_taxonomy'] ) ? sanitize_key( $args['custom_taxonomy'] ) : '',
				'custom_tax_value' => isset( $args['custom_tax_value'] ) ? sanitize_text_field( $args['custom_tax_value'] ) : '',
				'search'           => isset( $args['search'] ) ? sanitize_text_field( $args['search'] ) : '',
				'format'           => isset( $args['format'] ) ? sanitize_key( $args['format'] ) : 'json',
				'schedule'         => isset( $args['schedule'] ) ? sanitize_key( $args['schedule'] ) : '',
				'migration_mode'   => ! empty( $args['migration_mode'] ),
			)
		);

		if ( ! empty( $preset['schedule'] ) ) {
			UPE_Scheduler::maybe_schedule_preset( $preset['id'], $preset['schedule'] );
		}

		UPE_Logger::add( 'preset', 'Export preset saved.', array( 'preset_id' => $preset['id'] ) );

		wp_send_json_success(
			array(
				'html' => UPE_Admin::render_presets_list( UPE_Presets::get_presets() ),
			)
		);
	}

	/**
	 * Delete a preset.
	 *
	 * @return void
	 */
	public function delete_preset() {
		$this->verify_request( 'manage_options' );

		$preset_id = isset( $_POST['preset_id'] ) ? sanitize_key( wp_unslash( $_POST['preset_id'] ) ) : '';
		wp_clear_scheduled_hook( UPE_Scheduler::CRON_HOOK, array( $preset_id ) );
		UPE_Presets::delete_preset( $preset_id );

		UPE_Logger::add( 'preset', 'Export preset deleted.', array( 'preset_id' => $preset_id ) );

		wp_send_json_success(
			array(
				'html' => UPE_Admin::render_presets_list( UPE_Presets::get_presets() ),
			)
		);
	}

	/**
	 * Start an import preview from upload.
	 *
	 * @return void
	 */
	public function start_import_upload() {
		$this->verify_request( 'manage_options' );

		if ( empty( $_FILES['file']['name'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Please choose a file to import.', 'universal-post-import-export' ) ), 400 );
		}

		$importer = new UPE_Importer();
		$job      = $importer->create_import_job(
			array(
				'dry_run'         => ! empty( $_POST['dry_run'] ),
				'update_existing' => ! empty( $_POST['update_existing'] ),
				'skip_duplicates' => ! empty( $_POST['skip_duplicates'] ),
				'create_new'      => ! empty( $_POST['create_new'] ),
			)
		);

		wp_send_json_success(
			array(
				'job_id'       => $job['job_id'],
				'total'        => $job['total'],
				'detected'     => $job['detected_post_type'],
				'preview_html' => UPE_Admin::render_import_preview( $job ),
			)
		);
	}

	/**
	 * Start an import preview from URL.
	 *
	 * @return void
	 */
	public function start_import_url() {
		$this->verify_request( 'manage_options' );

		$remote_url = isset( $_POST['remote_url'] ) ? esc_url_raw( wp_unslash( $_POST['remote_url'] ) ) : '';

		if ( ! $remote_url ) {
			wp_send_json_error( array( 'message' => __( 'A remote URL is required.', 'universal-post-import-export' ) ), 400 );
		}

		$importer = new UPE_Importer();
		$job      = $importer->create_import_job(
			array(
				'remote_url'       => $remote_url,
				'dry_run'         => ! empty( $_POST['dry_run'] ),
				'update_existing' => ! empty( $_POST['update_existing'] ),
				'skip_duplicates' => ! empty( $_POST['skip_duplicates'] ),
				'create_new'      => ! empty( $_POST['create_new'] ),
			)
		);

		wp_send_json_success(
			array(
				'job_id'       => $job['job_id'],
				'total'        => $job['total'],
				'detected'     => $job['detected_post_type'],
				'preview_html' => UPE_Admin::render_import_preview( $job ),
			)
		);
	}

	/**
	 * Process the next import batch.
	 *
	 * @return void
	 */
	public function process_import() {
		$this->verify_request( 'manage_options' );

		$job_id    = isset( $_POST['job_id'] ) ? sanitize_key( wp_unslash( $_POST['job_id'] ) ) : '';
		$job       = UPE_Helpers::get_job( 'import', $job_id );
		$importer  = new UPE_Importer();

		if ( ! is_array( $job ) ) {
			wp_send_json_error( array( 'message' => __( 'Import job not found.', 'universal-post-import-export' ) ), 404 );
		}

		$job['dry_run']         = ! empty( $_POST['dry_run'] );
		$job['update_existing'] = ! empty( $_POST['update_existing'] );
		$job['skip_duplicates'] = ! empty( $_POST['skip_duplicates'] );
		$job['create_new']      = ! empty( $_POST['create_new'] );
		UPE_Helpers::save_job( 'import', $job_id, $job );

		$result = $importer->process_import_job( $job_id );

		if ( ! empty( $result['error'] ) ) {
			wp_send_json_error( $result, 400 );
		}

		wp_send_json_success( $result );
	}

	/**
	 * Retry failed import items.
	 *
	 * @return void
	 */
	public function retry_failed_import() {
		$this->verify_request( 'manage_options' );

		$job_id   = isset( $_POST['job_id'] ) ? sanitize_key( wp_unslash( $_POST['job_id'] ) ) : '';
		$importer = new UPE_Importer();
		$result   = $importer->retry_failed_import( $job_id );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}

		wp_send_json_success(
			array(
				'job_id'       => $result['job_id'],
				'total'        => $result['total'],
				'detected'     => $result['detected_post_type'],
				'preview_html' => UPE_Admin::render_import_preview( $result ),
			)
		);
	}

	/**
	 * Verify a nonce and capability.
	 *
	 * @param string $capability Capability.
	 * @return void
	 */
	private function verify_request( $capability ) {
		check_ajax_referer( 'upe_admin_nonce', 'nonce' );

		if ( ! current_user_can( $capability ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'universal-post-import-export' ) ), 403 );
		}
	}
}
