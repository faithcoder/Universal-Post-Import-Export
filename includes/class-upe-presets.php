<?php
/**
 * Export presets.
 *
 * @package UniversalPostImportExport
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stores reusable export presets.
 */
class UPE_Presets {

	/**
	 * Option key.
	 */
	const OPTION_KEY = 'upe_export_presets';

	/**
	 * Get saved presets.
	 *
	 * @return array
	 */
	public static function get_presets() {
		$presets = get_option( self::OPTION_KEY, array() );

		return is_array( $presets ) ? $presets : array();
	}

	/**
	 * Save a preset.
	 *
	 * @param string $name Preset name.
	 * @param array  $data Preset data.
	 * @return array
	 */
	public static function save_preset( $name, $data ) {
		$presets   = self::get_presets();
		$preset_id = wp_generate_password( 10, false, false );

		$presets[ $preset_id ] = array(
			'id'        => $preset_id,
			'name'      => sanitize_text_field( $name ),
			'created'   => current_time( 'mysql' ),
			'schedule'  => isset( $data['schedule'] ) ? sanitize_key( $data['schedule'] ) : '',
			'selection' => $data,
		);

		update_option( self::OPTION_KEY, $presets, false );

		return $presets[ $preset_id ];
	}

	/**
	 * Delete a preset.
	 *
	 * @param string $preset_id Preset ID.
	 * @return void
	 */
	public static function delete_preset( $preset_id ) {
		$presets = self::get_presets();

		if ( isset( $presets[ $preset_id ] ) ) {
			unset( $presets[ $preset_id ] );
			update_option( self::OPTION_KEY, $presets, false );
		}
	}
}
