<?php
/**
 * Scheduled exports.
 *
 * @package UniversalPostImportExport
 */

defined( 'ABSPATH' ) || exit;

/**
 * Handles cron registration and scheduled export execution.
 */
class UPE_Scheduler {

	/**
	 * Cron hook name.
	 */
	const CRON_HOOK = 'upe_run_scheduled_export';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_filter( 'cron_schedules', array( $this, 'register_schedules' ) );
		add_action( self::CRON_HOOK, array( $this, 'run_scheduled_export' ), 10, 1 );
	}

	/**
	 * Register a weekly schedule.
	 *
	 * @param array $schedules Existing schedules.
	 * @return array
	 */
	public function register_schedules( $schedules ) {
		$schedules['upe_weekly'] = array(
			'interval' => WEEK_IN_SECONDS,
			'display'  => __( 'Once Weekly', 'universal-post-import-export' ),
		);

		return $schedules;
	}

	/**
	 * Schedule a preset if needed.
	 *
	 * @param string $preset_id Preset ID.
	 * @param string $schedule Schedule key.
	 * @return void
	 */
	public static function maybe_schedule_preset( $preset_id, $schedule ) {
		if ( ! $schedule ) {
			return;
		}

		if ( ! wp_next_scheduled( self::CRON_HOOK, array( $preset_id ) ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, $schedule, self::CRON_HOOK, array( $preset_id ) );
		}
	}

	/**
	 * Run a scheduled export.
	 *
	 * @param string $preset_id Preset ID.
	 * @return void
	 */
	public function run_scheduled_export( $preset_id ) {
		$presets = UPE_Presets::get_presets();

		if ( empty( $presets[ $preset_id ]['selection'] ) ) {
			return;
		}

		$exporter = new UPE_Exporter();
		$job      = $exporter->create_export_job( $presets[ $preset_id ]['selection'] );

		do {
			$result = $exporter->process_export_job( $job['job_id'] );
		} while ( ! empty( $result['processing'] ) );

		UPE_Logger::add(
			'scheduled_export',
			sprintf(
				/* translators: %s: preset name */
				__( 'Scheduled export completed for preset %s.', 'universal-post-import-export' ),
				$presets[ $preset_id ]['name']
			),
			array(
				'preset_id' => $preset_id,
				'job_id'    => $job['job_id'],
			)
		);
	}
}
