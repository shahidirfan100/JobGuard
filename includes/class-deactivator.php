<?php
/** Fired during plugin deactivation. @package DuplicateJobPrevention */

namespace DuplicateJobPrevention;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Deactivation tasks. */
class Deactivator {
	/** Clear plugin-owned events and locks. @since 8.0.0 */
	public static function deactivate() {
		$cron_hooks = array( 'adp_process_draft_queue_event', 'adp_periodic_cleanup_event', 'adp_weekly_scan_start_event', 'adp_batch_processor_event' );
		foreach ( $cron_hooks as $hook ) {
			wp_clear_scheduled_hook( $hook );
		}
		delete_transient( 'adp_draft_queue_lock' );
		delete_transient( 'adp_manual_scan_lock' );
		delete_transient( 'adp_weekly_scan_lock' );
		delete_transient( 'djp_schedule_check' );
	}
}
