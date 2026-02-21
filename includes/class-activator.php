<?php
/**
 * Fired during plugin activation
 *
 * @package    DuplicateJobPrevention
 * @subpackage DuplicateJobPrevention/includes
 */

namespace DuplicateJobPrevention;

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fired during plugin activation.
 *
 * This class defines all code necessary to run during the plugin's activation.
 */
class Activator {

	/**
	 * Run activation tasks.
	 *
	 * Set up default options, flush rewrite rules if needed, and check PHP/WP versions.
	 *
	 * @since 8.0.0
	 */
	public static function activate() {
		// Check minimum requirements.
		if ( version_compare( PHP_VERSION, '7.4', '<' ) ) {
			deactivate_plugins( DJP_PLUGIN_BASENAME );
			wp_die(
				esc_html__( 'This plugin requires PHP 7.4 or higher.', 'job-duplicate-check' ),
				esc_html__( 'Plugin Activation Error', 'job-duplicate-check' ),
				array( 'back_link' => true )
			);
		}

		global $wp_version;
		if ( version_compare( $wp_version, '6.0', '<' ) ) {
			deactivate_plugins( DJP_PLUGIN_BASENAME );
			wp_die(
				esc_html__( 'This plugin requires WordPress 6.0 or higher.', 'job-duplicate-check' ),
				esc_html__( 'Plugin Activation Error', 'job-duplicate-check' ),
				array( 'back_link' => true )
			);
		}

		// Set default plugin settings if they don't exist.
		$default_settings = array(
			'adp_title_similarity' => 95,
			'adp_batch_size'       => 50,
			'adp_scan_interval'    => 120,
		);

		$existing_settings = get_option( 'adp_settings', array() );
		$settings          = wp_parse_args( $existing_settings, $default_settings );

		update_option( 'adp_settings', $settings );

		// Log activation.
		self::log_activation();
	}

	/**
	 * Log plugin activation.
	 *
	 * @since 8.0.0
	 */
	private static function log_activation() {
		$upload_dir = wp_upload_dir();
		$log_file   = $upload_dir['basedir'] . '/adp-plugin-log.log';

		$timestamp = current_time( 'mysql' );
		$message   = sprintf(
			'[%s] --- [ACTIVATION] Plugin activated (Version %s). ---' . PHP_EOL,
			$timestamp,
			DJP_VERSION
		);

		// Create directory if it doesn't exist.
		$log_dir = dirname( $log_file );
		if ( ! is_dir( $log_dir ) ) {
			wp_mkdir_p( $log_dir );
		}

		// Append to log file.
		if ( wp_is_writable( $log_dir ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents( $log_file, $message, FILE_APPEND | LOCK_EX );
		}
	}
}
