<?php
// Verify an upgrade on the disposable CI database, never on a live site.
use DuplicateJobPrevention\Core\Logger;
function jobguard_require( $ok, $label ) {
	if ( ! $ok ) {
		throw new RuntimeException( $label );
	}
	echo "PASS: $label\n";
}
$plugin = 'job-duplicate-check/job-duplicate-check.php';
if ( 'before' === getenv( 'JOBGUARD_UPGRADE_STAGE' ) ) {
	jobguard_require( 'Duplicate Job Prevention' === get_file_data( WP_PLUGIN_DIR . '/' . $plugin, array( 'Name' => 'Plugin Name' ) )['Name'], 'old plugin active before replacement' );
	$id = wp_insert_post( array( 'post_type' => 'job_listing', 'post_title' => 'Upgrade fixture', 'post_status' => 'draft' ), true );
	jobguard_require( ! is_wp_error( $id ) && $id > 0, 'created a listing on the old build' );
	update_post_meta( $id, '_adp_published_job_checked', '1' );
	update_option( 'adp_settings', array( 'adp_title_similarity' => 91, 'adp_batch_size' => 11, 'adp_scan_interval' => 180 ) );
	update_option( 'adp_draft_check_queue', array( $id ), false );
	update_option( 'adp_manual_scan_last_id', $id );
	update_option( 'adp_manual_scan_order', 'ASC' );
	update_option( 'jobguard_fixture_id', $id, false );
	Logger::log( 'Legacy log migration fixture' );
	return;
}
$id = (int) get_option( 'jobguard_fixture_id' );
jobguard_require( in_array( $plugin, get_option( 'active_plugins' ), true ), 'same plugin basename stays active' );
jobguard_require( 'JobGuard' === get_file_data( WP_PLUGIN_DIR . '/' . $plugin, array( 'Name' => 'Plugin Name' ) )['Name'], 'old display name is replaced' );
jobguard_require( '8.2.4' === DJP_VERSION, 'only the new plugin version is loaded' );
jobguard_require( 11 === (int) get_option( 'adp_settings' )['adp_batch_size'] && 91 === (int) get_option( 'adp_settings' )['adp_title_similarity'], 'saved settings survive' );
jobguard_require( array( $id ) === get_option( 'adp_draft_check_queue' ), 'queued checks survive' );
jobguard_require( $id === (int) get_option( 'adp_manual_scan_last_id' ) && 'ASC' === get_option( 'adp_manual_scan_order' ), 'scan progress and order survive' );
jobguard_require( 'draft' === get_post_status( $id ) && '1' === get_post_meta( $id, '_adp_published_job_checked', true ), 'job and scan marker are unchanged' );
jobguard_require( false === get_option( 'djp_legacy_log_migrated' ), 'old log has not yet been imported' );
wp_set_current_user( get_user_by( 'login', 'fixture' )->ID );
do_action( 'admin_init' );
jobguard_require( false !== strpos( Logger::get_log_contents(), 'Legacy log migration fixture' ), 'admin visit imports the old activity log' );
$first = Logger::get_log_contents();
do_action( 'admin_init' );
jobguard_require( $first === Logger::get_log_contents(), 'admin revisit does not import the log again' );
$uploads = wp_get_upload_dir();
jobguard_require( is_file( $uploads['basedir'] . '/adp-plugin-log.log' ), 'original log remains available for rollback' );
