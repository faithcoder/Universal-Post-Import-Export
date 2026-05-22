<?php
/**
 * WP-CLI integration.
 *
 * @package UniversalPostImportExport
 */

defined( 'ABSPATH' ) || exit;

/**
 * WP-CLI commands.
 */
class UPE_CLI {

	/**
	 * Register commands.
	 *
	 * @return void
	 */
	public static function register() {
		WP_CLI::add_command( 'upe export', array( __CLASS__, 'export_command' ) );
		WP_CLI::add_command( 'upe import', array( __CLASS__, 'import_command' ) );
	}

	/**
	 * Run an export job.
	 *
	 * ## OPTIONS
	 *
	 * [--post_type=<post_type>]
	 * : Post type to export.
	 *
	 * [--format=<format>]
	 * : Export format: json, csv, xml, zip.
	 *
	 * @param array $args Positional args.
	 * @param array $assoc_args Named args.
	 * @return void
	 */
	public static function export_command( $args, $assoc_args ) {
		unset( $args );

		$exporter = new UPE_Exporter();
		$job      = $exporter->create_export_job(
			array(
				'post_type' => isset( $assoc_args['post_type'] ) ? $assoc_args['post_type'] : 'post',
				'format'    => isset( $assoc_args['format'] ) ? $assoc_args['format'] : 'json',
				'scope'     => 'all',
			)
		);

		do {
			$result = $exporter->process_export_job( $job['job_id'] );
		} while ( ! empty( $result['processing'] ) );

		WP_CLI::success( 'Export created: ' . $result['download_url'] );
	}

	/**
	 * Run an import job.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : Local file path to import.
	 *
	 * [--mode=<mode>]
	 * : Import mode: create, update, skip.
	 *
	 * @param array $args Positional args.
	 * @param array $assoc_args Named args.
	 * @return void
	 */
	public static function import_command( $args, $assoc_args ) {
		if ( empty( $args[0] ) ) {
			WP_CLI::error( 'A file path is required.' );
		}

		$importer = new UPE_Importer();
		$job      = $importer->create_import_job(
			array(
				'source_path' => $args[0],
				'mode'        => isset( $assoc_args['mode'] ) ? $assoc_args['mode'] : 'create',
			)
		);

		do {
			$result = $importer->process_import_job( $job['job_id'] );
		} while ( ! empty( $result['processing'] ) );

		WP_CLI::success( 'Import finished.' );
	}
}
