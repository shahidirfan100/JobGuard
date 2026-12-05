<?php
// Run only on a disposable WordPress installation: wp eval-file tests/jobguard-smoke.php.
use DuplicateJobPrevention\Core\Duplicate_Checker;
use DuplicateJobPrevention\Cron\Cron_Manager;

function jobguard_check( $ok, $message ) {
	if ( ! $ok ) {
		throw new RuntimeException( $message );
	}
	echo "PASS: $message\n";
}

function jobguard_fixture( $title, $status = 'draft', $with_meta = true ) {
	$id = wp_insert_post(
		array( 'post_title' => $title, 'post_type' => 'job_listing', 'post_status' => $status ),
		true
	);
	jobguard_check( ! is_wp_error( $id ) && $id > 0, "created $status fixture: $title" );
	if ( $with_meta ) {
		update_post_meta( $id, '_company_name', 'Fixture Company' );
		update_post_meta( $id, '_job_location', 'Fixture City' );
	}
	return $id;
}

jobguard_check( '8.2.3' === DJP_VERSION && post_type_exists( 'job_listing' ), 'JobGuard and WP Job Manager active' );
$published = jobguard_fixture( 'Platform engineer', 'publish', false );
jobguard_check( 'publish' === get_post_status( $published ), 'post insert does not expire job before importer writes meta' );
update_post_meta( $published, '_company_name', 'Fixture Company' );
update_post_meta( $published, '_job_location', 'Fixture City' );
wp_update_post( array( 'ID' => $published, 'post_excerpt' => 'Ordinary edit' ) );
jobguard_check( ! in_array( $published, get_option( 'adp_draft_check_queue', array() ), true ), 'published edit does not enqueue draft work' );

$stale = jobguard_fixture( 'Another role', 'draft', false );
wp_update_post( array( 'ID' => $stale, 'post_status' => 'publish' ) );
$duplicate = jobguard_fixture( 'Platform engineer' );
$unique = jobguard_fixture( 'Store assistant' );
$missing = jobguard_fixture( 'Incomplete draft', 'draft', false );
$queue = get_option( 'adp_draft_check_queue', array() );
jobguard_check( 4 === count( $queue ), 'four draft entries queued' );

delete_option( 'djp_activity_log' );
( new Cron_Manager() )->process_draft_queue();
jobguard_check( 'publish' === get_post_status( $stale ), 'stale draft queue entry does not expire a published post' );
jobguard_check( 'publish' === get_post_status( $published ), 'existing published listing survives duplicate draft' );
jobguard_check( 'expired' === get_post_status( $duplicate ) && '1' === get_post_meta( $duplicate, '_adp_is_confirmed_duplicate', true ), 'matching draft is expired and marked' );
jobguard_check( 'draft' === get_post_status( $unique ), 'different title stays a draft' );
jobguard_check( 'expired' === get_post_status( $missing ), 'incomplete draft still expires in background' );
jobguard_check( array() === get_option( 'adp_draft_check_queue' ), 'worker acknowledges processed entries' );
$log = get_option( 'djp_activity_log' );
jobguard_check( 4 === count( $log ), 'batch records two summaries and two expiry decisions, no per-draft chatter' );
( new Cron_Manager() )->process_draft_queue();
jobguard_check( $log === get_option( 'djp_activity_log' ), 'empty queue leaves log untouched' );

$settings = get_option( 'adp_settings' );
jobguard_check( 20 === (int) $settings['adp_batch_size'], 'new install uses 20 jobs per batch' );
$backlog = array();
for ( $i = 1; $i <= 23; ++$i ) {
 $backlog[] = wp_insert_post( array(
  'post_title'  => 'Warehouse job ' . $i,
  'post_type'   => 'job_listing',
  'post_status' => 'draft',
  'meta_input'  => array( '_company_name' => 'Warehouse fixture', '_job_location' => 'Fixture City' ),
 ), true );
}
jobguard_check( $backlog === get_option( 'adp_draft_check_queue' ), 'backlog queues all 23 jobs in order' );
( new Cron_Manager() )->process_draft_queue();
jobguard_check( array_slice( $backlog, 20 ) === get_option( 'adp_draft_check_queue' ), 'one tick processes exactly 20 and preserves remaining work' );

$settings['adp_batch_size'] = 12;
update_option( 'adp_settings', $settings );
require_once DJP_PLUGIN_DIR . 'includes/class-activator.php';
DuplicateJobPrevention\Activator::activate();
jobguard_check( 12 === (int) get_option( 'adp_settings' )['adp_batch_size'], 'activation preserves a saved administrator setting' );
