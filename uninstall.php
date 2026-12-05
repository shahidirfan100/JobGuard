<?php
/**
 * Fired when the plugin is uninstalled
 *
 * @package JobGuard
 */

// If uninstall not called from WordPress, then exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Clean up plugin data on uninstall.
 */
function job_duplicate_check_uninstall_cleanup() {
	global $wpdb;

	// Delete plugin options.
	delete_option( 'adp_settings' );
	delete_option( 'adp_draft_check_queue' );
	delete_option( 'adp_manual_scan_last_id' );
	delete_option( 'adp_manual_scan_order' );
	delete_option( 'adp_weekly_scan_last_id' );
	delete_option( 'adp_weekly_scan_order' );
	delete_option( 'djp_activity_log' );
	delete_option( 'djp_legacy_log_migrated' );

	// Delete all plugin transients.
	delete_transient( 'adp_draft_queue_lock' );
	delete_transient( 'adp_manual_scan_lock' );
	delete_transient( 'adp_weekly_scan_lock' );
	delete_transient( 'djp_schedule_check' );

	// Delete all plugin post meta.
	$meta_keys = array(
		'_adp_is_confirmed_duplicate',
		'_adp_published_job_checked',
	);

	foreach ( $meta_keys as $meta_key ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => $meta_key ), array( '%s' ) );
	}

	// Clear all scheduled cron events.
	$cron_hooks = array(
		'adp_process_draft_queue_event',
		'adp_periodic_cleanup_event',
		'adp_weekly_scan_start_event',
		'adp_batch_processor_event',
	);

	foreach ( $cron_hooks as $hook ) {
		wp_clear_scheduled_hook( $hook );
	}

	// Delete log file.
	$upload_dir = wp_upload_dir();
	$log_file   = $upload_dir['basedir'] . '/adp-plugin-log.log';

	if ( file_exists( $log_file ) ) {
		wp_delete_file( $log_file );
	}
}

job_duplicate_check_uninstall_cleanup();
