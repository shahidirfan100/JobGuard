<?php
/** Fired during plugin activation. @package DuplicateJobPrevention */

namespace DuplicateJobPrevention;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Activation tasks. */
class Activator {
	/** Validate requirements and create defaults. @since 8.0.0 */
	public static function activate() {
		if ( version_compare( PHP_VERSION, '7.4', '<' ) ) {
			deactivate_plugins( DJP_PLUGIN_BASENAME );
			wp_die( esc_html__( 'This plugin requires PHP 7.4 or higher.', 'job-duplicate-check' ), esc_html__( 'Plugin Activation Error', 'job-duplicate-check' ), array( 'back_link' => true ) );
		}

		global $wp_version;
		if ( version_compare( $wp_version, '6.0', '<' ) ) {
			deactivate_plugins( DJP_PLUGIN_BASENAME );
			wp_die( esc_html__( 'This plugin requires WordPress 6.0 or higher.', 'job-duplicate-check' ), esc_html__( 'Plugin Activation Error', 'job-duplicate-check' ), array( 'back_link' => true ) );
		}

		$existing = get_option( 'adp_settings', array() );
		$settings = wp_parse_args( is_array( $existing ) ? $existing : array(), DJP_DEFAULT_SETTINGS );
		$settings['adp_batch_size'] = max( 5, min( 50, absint( $settings['adp_batch_size'] ) ) );
		update_option( 'adp_settings', $settings );
		wp_clear_scheduled_hook( 'adp_periodic_cleanup_event' );
		wp_clear_scheduled_hook( 'adp_weekly_scan_start_event' );
		delete_transient( 'djp_schedule_check' );
	}
}
