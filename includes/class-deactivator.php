<?php
/**
 * Fired during plugin deactivation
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
 * Fired during plugin deactivation.
 *
 * This class defines all code necessary to run during the plugin's deactivation.
 */
class Deactivator {

	/**
	 * Run deactivation tasks.
	 *
	 * Clear scheduled cron events.
	 *
	 * @since 8.0.0
	 */
	public static function deactivate() {
		// Clear all scheduled cron events.
		self::clear_scheduled_events();

		// Log deactivation.
		self::log_deactivation();
	}

	/**
	 * Clear all scheduled cron events.
	 *
	 * @since 8.0.0
	 */
	private static function clear_scheduled_events() {
		$cron_hooks = array(
			'adp_process_draft_queue_event',
			'adp_periodic_cleanup_event',
			'adp_weekly_scan_start_event',
			'adp_batch_processor_event',
		);

		foreach ( $cron_hooks as $hook ) {
			$timestamp = wp_next_scheduled( $hook );
			if ( $timestamp ) {
				wp_unschedule_event( $timestamp, $hook );
			}
			// Clear all occurrences.
			wp_clear_scheduled_hook( $hook );
		}
	}

	/**
	 * Log plugin deactivation.
	 *
	 * @since 8.0.0
	 */
	private static function log_deactivation() {
		$upload_dir = wp_upload_dir();
		$log_file   = $upload_dir['basedir'] . '/adp-plugin-log.log';

		$timestamp = current_time( 'mysql' );
		$message   = sprintf(
			'[%s] --- [DEACTIVATION] Plugin deactivated. All cron events cleared. ---' . PHP_EOL,
			$timestamp
		);

		// Append to log file if it exists and directory is writable.
		if ( file_exists( $log_file ) && wp_is_writable( dirname( $log_file ) ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents( $log_file, $message, FILE_APPEND | LOCK_EX );
		}
	}
}
