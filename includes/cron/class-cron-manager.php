<?php
/**
 * Cron Manager class
 *
 * @package    DuplicateJobPrevention
 * @subpackage DuplicateJobPrevention/includes/cron
 */

namespace DuplicateJobPrevention\Cron;

use DuplicateJobPrevention\Core\Duplicate_Checker;
use DuplicateJobPrevention\Core\Logger;

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cron Manager class.
 *
 * Handles all cron job scheduling and processing.
 */
class Cron_Manager {

	/**
	 * Option and transient keys.
	 */
	private const OPTION_SETTINGS              = 'adp_settings';
	private const OPTION_DRAFT_QUEUE           = 'adp_draft_check_queue';
	private const OPTION_MANUAL_SCAN_LAST_ID   = 'adp_manual_scan_last_id';
	private const OPTION_MANUAL_SCAN_ORDER     = 'adp_manual_scan_order';
	private const OPTION_WEEKLY_SCAN_LAST_ID   = 'adp_weekly_scan_last_id';
	private const OPTION_WEEKLY_SCAN_ORDER     = 'adp_weekly_scan_order';
	private const META_PERIODIC_CHECKED        = '_adp_published_job_checked';
	private const TRANSIENT_DRAFT_LOCK         = 'adp_draft_queue_lock';
	private const TRANSIENT_MANUAL_LOCK        = 'adp_manual_scan_lock';
	private const TRANSIENT_WEEKLY_LOCK        = 'adp_weekly_scan_lock';
	private const TRANSIENT_SCHEDULE_CHECK     = 'djp_schedule_check';
	private const CRON_DRAFT_QUEUE             = 'adp_process_draft_queue_event';
	private const CRON_PERIODIC_CLEANUP        = 'adp_periodic_cleanup_event';
	private const CRON_WEEKLY_START            = 'adp_weekly_scan_start_event';
	private const CRON_BATCH_PROCESSOR         = 'adp_batch_processor_event';

	/**
	 * Plugin settings.
	 *
	 * @var array
	 */
	private $settings = array();

	/**
	 * Minimum post ID for query filtering.
	 *
	 * @var int
	 */
	private $min_post_id_for_query = 0;

	/**
	 * Duplicate checker instance.
	 *
	 * @var Duplicate_Checker
	 */
	private $duplicate_checker;

	/**
	 * Scan order (ASC or DESC).
	 *
	 * @var string
	 */
	private $scan_order = 'ASC';

	/**
	 * Constructor.
	 *
	 * @since 8.0.0
	 */
	public function __construct() {
		$stored_settings = get_option( self::OPTION_SETTINGS, array() );
		$this->settings  = wp_parse_args(
			is_array( $stored_settings ) ? $stored_settings : array(),
			DJP_DEFAULT_SETTINGS
		);

		$this->scan_order = isset( $this->settings['adp_scan_order'] ) && 'DESC' === $this->settings['adp_scan_order']
			? 'DESC'
			: 'ASC';

		$this->duplicate_checker = new Duplicate_Checker();
	}

	/**
	 * Add custom cron intervals.
	 *
	 * @since  8.0.0
	 * @param  array $schedules Existing schedules.
	 * @return array Modified schedules.
	 */
	public function add_custom_intervals( $schedules ) {
		$interval = ! empty( $this->settings['adp_scan_interval'] ) ? (int) $this->settings['adp_scan_interval'] : 120;

		$schedules['adp_batch_interval'] = array(
			'interval' => $interval,
			'display'  => sprintf(
				// translators: %d is the interval in seconds.
				__( 'ADP Custom Interval (%d seconds)', 'job-duplicate-check' ),
				$interval
			),
		);

		$schedules['djp_three_days'] = array(
			'interval' => 3 * DAY_IN_SECONDS,
			'display'  => __( 'Every Three Days', 'job-duplicate-check' ),
		);

		$schedules['djp_monthly'] = array(
			'interval' => 30 * DAY_IN_SECONDS,
			'display'  => __( 'Every 30 Days', 'job-duplicate-check' ),
		);

		return $schedules;
	}

	/**
	 * Schedule all cron events.
	 *
	 * @since 8.0.0
	 */
	public function schedule_events() {
		if ( get_transient( self::TRANSIENT_SCHEDULE_CHECK ) ) {
			return;
		}

		$this->schedule_periodic_cleanup();
		$this->schedule_weekly_scan();
		$this->schedule_batch_processor();
		set_transient( self::TRANSIENT_SCHEDULE_CHECK, 1, 12 * HOUR_IN_SECONDS );
	}

	/**
	 * Schedule the configurable recovery scan.
	 *
	 * @since 8.0.0
	 */
	private function schedule_periodic_cleanup() {
		// Clear old hourly schedule if it exists.
		$old_timestamp = wp_next_scheduled( 'adp_hourly_cleanup_event' );
		if ( $old_timestamp ) {
			wp_unschedule_event( $old_timestamp, 'adp_hourly_cleanup_event' );
			Logger::log( __( '[INIT] Removed old hourly cleanup cron event.', 'job-duplicate-check' ) );
		}

		$allowed   = array( 'twicedaily', 'daily', 'djp_three_days', 'weekly', 'disabled' );
		$frequency = isset( $this->settings['adp_recovery_frequency'] ) ? (string) $this->settings['adp_recovery_frequency'] : DJP_DEFAULT_SETTINGS['adp_recovery_frequency'];
		$frequency = in_array( $frequency, $allowed, true ) ? $frequency : DJP_DEFAULT_SETTINGS['adp_recovery_frequency'];
		$current   = wp_get_schedule( self::CRON_PERIODIC_CLEANUP );

		if ( 'disabled' === $frequency ) {
			wp_clear_scheduled_hook( self::CRON_PERIODIC_CLEANUP );
			return;
		}

		if ( $current && $current !== $frequency ) {
			wp_clear_scheduled_hook( self::CRON_PERIODIC_CLEANUP );
			$current = false;
		}

		if ( ! $current ) {
			$schedules = wp_get_schedules();
			$delay     = isset( $schedules[ $frequency ]['interval'] ) ? (int) $schedules[ $frequency ]['interval'] : DAY_IN_SECONDS;
			wp_schedule_event( time() + $delay, $frequency, self::CRON_PERIODIC_CLEANUP );
			Logger::log( sprintf(
				// translators: %s is a WordPress cron schedule key.
				__( '[INIT] Recovery scan scheduled with frequency: %s.', 'job-duplicate-check' ),
				$frequency
			) );
		}
	}

	/**
	 * Schedule the configurable full audit.
	 *
	 * @since 8.0.0
	 */
	private function schedule_weekly_scan() {
		$allowed   = array( 'weekly', 'djp_monthly', 'disabled' );
		$frequency = isset( $this->settings['adp_full_scan_frequency'] ) ? (string) $this->settings['adp_full_scan_frequency'] : DJP_DEFAULT_SETTINGS['adp_full_scan_frequency'];
		$frequency = in_array( $frequency, $allowed, true ) ? $frequency : DJP_DEFAULT_SETTINGS['adp_full_scan_frequency'];
		$current   = wp_get_schedule( self::CRON_WEEKLY_START );

		if ( 'disabled' === $frequency ) {
			wp_clear_scheduled_hook( self::CRON_WEEKLY_START );
			return;
		}

		if ( $current && $current !== $frequency ) {
			wp_clear_scheduled_hook( self::CRON_WEEKLY_START );
			$current = false;
		}

		if ( ! $current ) {
			$schedules = wp_get_schedules();
			$delay     = isset( $schedules[ $frequency ]['interval'] ) ? (int) $schedules[ $frequency ]['interval'] : 30 * DAY_IN_SECONDS;
			wp_schedule_event( time() + $delay, $frequency, self::CRON_WEEKLY_START );
			Logger::log( sprintf(
				// translators: %s is a WordPress cron schedule key.
				__( '[INIT] Full integrity audit scheduled with frequency: %s.', 'job-duplicate-check' ),
				$frequency
			) );
		}
	}

	/**
	 * Schedule batch processor (runs at custom interval).
	 *
	 * @since 8.0.0
	 */
	private function schedule_batch_processor() {
		if ( ! wp_next_scheduled( self::CRON_BATCH_PROCESSOR ) ) {
			wp_schedule_event( time(), 'adp_batch_interval', self::CRON_BATCH_PROCESSOR );
			Logger::log( __( '[INIT] Recurring batch processor event scheduled.', 'job-duplicate-check' ) );
		}
	}

	/**
	 * Process the draft queue.
	 *
	 * @since 8.0.0
	 */
	public function process_draft_queue() {
		// Use a transient as a lock.
		if ( get_transient( self::TRANSIENT_DRAFT_LOCK ) ) {
			Logger::log( __( '[GUARDIAN] Draft processing is already running. Will not start a new process.', 'job-duplicate-check' ) );
			return;
		}

		set_transient( self::TRANSIENT_DRAFT_LOCK, true, 120 ); // 2-minute lock.

		$queue = get_option( self::OPTION_DRAFT_QUEUE, array() );
		$queue = is_array( $queue ) ? array_values( array_unique( array_filter( array_map( 'absint', $queue ) ) ) ) : array();

		if ( empty( $queue ) ) {
			Logger::log( __( '[GUARDIAN] Draft queue is empty. Nothing to process.', 'job-duplicate-check' ) );
			delete_transient( self::TRANSIENT_DRAFT_LOCK );
			return;
		}

		// Process in batches.
		$batch_size      = max( 5, min( 50, (int) $this->settings['adp_batch_size'] ) );
		$batch           = array_slice( $queue, 0, $batch_size );
		$remaining_queue = array_slice( $queue, count( $batch ) );

		Logger::log( sprintf(
			// translators: %1$d is batch count, %2$d is remaining count.
			__( '--- [GUARDIAN] Background process started. Processing %1$d jobs from the draft queue. %2$d jobs remaining. ---', 'job-duplicate-check' ),
			count( $batch ),
			count( $remaining_queue )
		) );

		foreach ( $batch as $post_id ) {
			$this->process_single_draft_job( $post_id );

			// Acknowledge each item only after processing. Re-read first so jobs
			// queued during this batch are not overwritten and lost.
			$current_queue = get_option( self::OPTION_DRAFT_QUEUE, array() );
			$current_queue = is_array( $current_queue ) ? array_map( 'absint', $current_queue ) : array();
			$current_queue = array_values( array_diff( $current_queue, array( $post_id ) ) );
			update_option( self::OPTION_DRAFT_QUEUE, $current_queue, false );
		}

		$remaining_queue = get_option( self::OPTION_DRAFT_QUEUE, array() );
		$remaining_queue = is_array( $remaining_queue ) ? $remaining_queue : array();

		// Schedule next batch if needed.
		if ( ! empty( $remaining_queue ) && ! wp_next_scheduled( self::CRON_DRAFT_QUEUE ) ) {
			wp_schedule_single_event( time() + 5, self::CRON_DRAFT_QUEUE );
			Logger::log( __( '[GUARDIAN] More jobs in queue. Rescheduling immediate processing for next batch.', 'job-duplicate-check' ) );
		}

		Logger::log( __( '--- [GUARDIAN] Batch finished. ---', 'job-duplicate-check' ) );
		delete_transient( self::TRANSIENT_DRAFT_LOCK );
	}

	/**
	 * Process a single draft job.
	 *
	 * @since 8.0.0
	 * @param int $post_id Post ID.
	 */
	private function process_single_draft_job( $post_id ) {
		$post = get_post( $post_id );

		if ( ! $post ) {
			Logger::log( sprintf(
				// translators: %d is the post ID.
				__( '[GUARDIAN] Job #%d not found. Skipping.', 'job-duplicate-check' ),
				$post_id
			) );
			return;
		}

		Logger::log( sprintf(
			// translators: %1$d is post ID, %2$s is post title, %3$s is post status.
			__( '[GUARDIAN] Processing Job #%1$d (\'%2$s\'). Current status: \'%3$s\'.', 'job-duplicate-check' ),
			$post_id,
			$post->post_title,
			$post->post_status
		) );

		// Check for missing data.
		if ( $this->duplicate_checker->expire_job_if_data_is_missing( $post_id ) ) {
			return;
		}

		// Check for duplicates.
		$duplicate_id = $this->duplicate_checker->find_duplicate_job( $post_id, array( 'publish' ) );

		if ( $duplicate_id ) {
			if ( 'expired' !== $post->post_status ) {
				$duplicate_title = get_the_title( $duplicate_id );

				Logger::log( sprintf(
					// translators: %1$d is current post ID, %2$s is current post title, %3$d is duplicate post ID, %4$s is duplicate post title.
					__( '[GUARDIAN] SUCCESS: Draft/New Job #%1$d (\'%2$s\') is a duplicate of published job #%3$d (\'%4$s\'). Forcing status to \'expired\'.', 'job-duplicate-check' ),
					$post_id,
					$post->post_title,
					$duplicate_id,
					$duplicate_title
				) );

				$result = wp_update_post(
					array(
						'ID'          => $post_id,
						'post_status' => 'expired',
					),
					true
				);

				if ( is_wp_error( $result ) ) {
					Logger::log( sprintf(
						// translators: %1$d is post ID, %2$s is an error message.
						__( '[GUARDIAN] Could not expire duplicate Job #%1$d: %2$s', 'job-duplicate-check' ),
						$post_id,
						$result->get_error_message()
					) );
				}
			}

			update_post_meta( $post_id, '_adp_is_confirmed_duplicate', '1' );
		} else {
			Logger::log( sprintf(
				// translators: %d is the post ID.
				__( '[GUARDIAN] No duplicate found for #%d.', 'job-duplicate-check' ),
				$post_id
			) );
			delete_post_meta( $post_id, '_adp_is_confirmed_duplicate' );
		}
	}

	/**
	 * Run the scheduled published-job recovery scan.
	 *
	 * @since 8.0.0
	 */
	public function run_periodic_cleanup() {
		Logger::log( __( '--- [PERIODIC CRON] Starting scheduled scan. ---', 'job-duplicate-check' ) );

		$args = array(
			'post_type'              => 'job_listing',
			'post_status'            => 'publish',
			'posts_per_page'         => max( 5, min( 50, (int) $this->settings['adp_batch_size'] ) ),
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			'meta_query'             => array(
				array(
					'key'     => self::META_PERIODIC_CHECKED,
					'compare' => 'NOT EXISTS',
				),
			),
		);

		$published_jobs = new \WP_Query( $args );

		if ( ! $published_jobs->have_posts() ) {
			Logger::log( __( '--- [PERIODIC CRON] No new published jobs to scan. ---', 'job-duplicate-check' ) );
			return;
		}

		while ( $published_jobs->have_posts() ) {
			$published_jobs->the_post();
			$post_id = get_the_ID();

			// Check for missing data.
			if ( $this->duplicate_checker->expire_job_if_data_is_missing( $post_id ) ) {
				update_post_meta( $post_id, self::META_PERIODIC_CHECKED, '1' );
				continue;
			}

			// Find duplicates.
			$duplicate_id = $this->duplicate_checker->find_duplicate_job( $post_id, array( 'publish' ) );

			if ( $duplicate_id ) {
				$this->expire_older_job( $post_id, $duplicate_id, '[PERIODIC CRON]' );
				update_post_meta( $duplicate_id, self::META_PERIODIC_CHECKED, '1' );
			}

			update_post_meta( $post_id, self::META_PERIODIC_CHECKED, '1' );
		}

		wp_reset_postdata();
		Logger::log( __( '--- [PERIODIC CRON] Finished scheduled scan. ---', 'job-duplicate-check' ) );
	}

	/**
	 * Start the scheduled full integrity audit.
	 *
	 * @since 8.0.0
	 */
	public function start_weekly_scan() {
		// Don't start if another scan is already running.
		if ( false !== get_option( self::OPTION_MANUAL_SCAN_LAST_ID ) || false !== get_option( self::OPTION_WEEKLY_SCAN_LAST_ID ) ) {
			Logger::log( __( '--- [WEEKLY SCAN] A scan is already in progress. Weekly scan will not start. ---', 'job-duplicate-check' ) );
			return;
		}

		Logger::log( __( '--- [WEEKLY SCAN] Weekly scan triggered. Scheduling background process. ---', 'job-duplicate-check' ) );
		update_option( self::OPTION_WEEKLY_SCAN_ORDER, $this->scan_order );
		update_option( self::OPTION_WEEKLY_SCAN_LAST_ID, 0 );
	}

	/**
	 * Run the batch processor.
	 *
	 * @since 8.0.0
	 */
	public function run_batch_processor() {
		$scans = array(
			'manual' => self::TRANSIENT_MANUAL_LOCK,
			'weekly' => self::TRANSIENT_WEEKLY_LOCK,
		);

		foreach ( $scans as $scan_type => $lock_transient ) {
			$option_key = ( 'manual' === $scan_type ) ? self::OPTION_MANUAL_SCAN_LAST_ID : self::OPTION_WEEKLY_SCAN_LAST_ID;

			if ( false !== get_option( $option_key ) ) {
				if ( get_transient( $lock_transient ) ) {
					Logger::log( sprintf(
						// translators: %s is the scan type.
						__( '[WORKER] %s scan batch is already running. Skipping this cycle.', 'job-duplicate-check' ),
						ucfirst( $scan_type )
					) );
					return;
				}

				// Set a lock.
				set_transient( $lock_transient, true, max( 5 * MINUTE_IN_SECONDS, (int) $this->settings['adp_scan_interval'] * 2 ) );

				$this->process_scan_batch( $scan_type );

				delete_transient( $lock_transient );
				return;
			}
		}
	}

	/**
	 * Process a scan batch (manual or weekly).
	 *
	 * @since 8.0.0
	 * @param string $scan_type 'manual' or 'weekly'.
	 */
	private function process_scan_batch( $scan_type ) {
		$option_key = ( 'manual' === $scan_type ) ? self::OPTION_MANUAL_SCAN_LAST_ID : self::OPTION_WEEKLY_SCAN_LAST_ID;
		$order_key  = ( 'manual' === $scan_type ) ? self::OPTION_MANUAL_SCAN_ORDER : self::OPTION_WEEKLY_SCAN_ORDER;
		$log_prefix = '[' . strtoupper( $scan_type ) . ' SCAN]';

		$last_processed_id = get_option( $option_key );
		$scan_order        = get_option( $order_key, $this->scan_order );
		$scan_order        = ( 'DESC' === $scan_order ) ? 'DESC' : 'ASC';
		$this->scan_order  = $scan_order;

		if ( false === $last_processed_id || ! is_numeric( $last_processed_id ) ) {
			return;
		}

		Logger::log( sprintf(
			'%s %s',
			$log_prefix,
			sprintf(
				// translators: %d is the last processed post ID.
				__( 'Processing batch starting after Job ID: %d.', 'job-duplicate-check' ),
				$last_processed_id
			)
		) );

		$args = array(
			'post_type'              => 'job_listing',
			'post_status'            => array( 'publish', 'pending', 'draft', 'pending_approval', 'pending_payment' ),
				'posts_per_page'         => max( 5, min( 50, (int) $this->settings['adp_batch_size'] ) ),
			'orderby'                => 'ID',
			'order'                  => $scan_order,
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		);

		// Use custom filter to query posts with ID greater than last processed.
		$this->min_post_id_for_query = (int) $last_processed_id;
		add_filter( 'posts_where', array( $this, 'filter_posts_by_id' ), 10, 2 );
		$jobs = new \WP_Query( $args );
		remove_filter( 'posts_where', array( $this, 'filter_posts_by_id' ), 10 );

		if ( ! $jobs->have_posts() ) {
			Logger::log( sprintf(
				'--- %s %s ---',
				$log_prefix,
				__( 'Finished. No more jobs to scan.', 'job-duplicate-check' )
			) );
			delete_option( $option_key );
			delete_option( $order_key );
			return;
		}

		$duplicates_found = 0;
		$missing_data_expired = 0;

		while ( $jobs->have_posts() ) {
			$jobs->the_post();
			$post_id = get_the_ID();

			if ( $this->duplicate_checker->expire_job_if_data_is_missing( $post_id ) ) {
				++$missing_data_expired;
				continue;
			}

			$duplicate_id = $this->duplicate_checker->find_duplicate_job( $post_id, array( 'publish', 'pending' ) );

			if ( $duplicate_id ) {
				if ( $this->expire_older_job( $post_id, $duplicate_id, $log_prefix ) ) {
					++$duplicates_found;
				}
			}
		}

		wp_reset_postdata();

		$last_post_in_batch = end( $jobs->posts );
		$new_last_id        = $last_post_in_batch->ID;
		update_option( $option_key, $new_last_id );

		Logger::log( sprintf(
			'%s %s',
			$log_prefix,
			sprintf(
				// translators: %1$d is last processed ID, %2$d is number of duplicates found, %3$d is number of jobs expired due to missing data.
				__( 'Batch complete. Last ID processed: %1$d. Found %2$d duplicates. Expired %3$d jobs due to missing data. Next batch scheduled.', 'job-duplicate-check' ),
				$new_last_id,
				$duplicates_found,
				$missing_data_expired
			)
		) );
	}

	/**
	 * Expire the older job in a duplicate pair.
	 *
	 * @since  8.0.0
	 * @param  int    $post_id_a   First post ID.
	 * @param  int    $post_id_b   Second post ID.
	 * @param  string $log_prefix  Log prefix for context.
	 * @return bool   True if a job was expired, false otherwise.
	 */
	private function expire_older_job( $post_id_a, $post_id_b, $log_prefix ) {
		$post_a = get_post( $post_id_a );
		$post_b = get_post( $post_id_b );

		if ( ! $post_a || ! $post_b ) {
			return false;
		}

		// Never replace a published listing with an unpublished candidate.
		if ( 'publish' === $post_a->post_status && 'publish' !== $post_b->post_status ) {
			$older_post = $post_b;
		} elseif ( 'publish' === $post_b->post_status && 'publish' !== $post_a->post_status ) {
			$older_post = $post_a;
		} else {
			$older_post = ( strtotime( $post_a->post_date_gmt ) <= strtotime( $post_b->post_date_gmt ) ) ? $post_a : $post_b;
		}
		$newer_post = ( $older_post->ID === $post_a->ID ) ? $post_b : $post_a;

		if ( 'expired' !== $older_post->post_status ) {
			Logger::log( sprintf(
				'%s %s',
				$log_prefix,
				sprintf(
					// translators: %1$d is older post ID, %2$s is older post title, %3$d is newer post ID, %4$s is newer post title.
					__( 'Duplicate pair found. Expiring older job #%1$d (\'%2$s\') as it matches newer job #%3$d (\'%4$s\').', 'job-duplicate-check' ),
					$older_post->ID,
					$older_post->post_title,
					$newer_post->ID,
					$newer_post->post_title
				)
			) );

			$result = wp_update_post(
				array(
					'ID'          => $older_post->ID,
					'post_status' => 'expired',
				),
				true
			);

			if ( is_wp_error( $result ) ) {
				Logger::log( sprintf(
					// translators: %1$s is a log prefix, %2$d is post ID, %3$s is an error message.
					__( '%1$s Could not expire duplicate Job #%2$d: %3$s', 'job-duplicate-check' ),
					$log_prefix,
					$older_post->ID,
					$result->get_error_message()
				) );
				return false;
			}

			return true;
		}

		return false;
	}

	/**
	 * Custom WP_Query filter to select posts with ID greater than a specific value.
	 *
	 * @since  8.0.0
	 * @param  string    $where WHERE clause.
	 * @param  \WP_Query $query Query object.
	 * @return string Modified WHERE clause.
	 */
	public function filter_posts_by_id( $where, $query ) {
		global $wpdb;

		if ( ! $query instanceof \WP_Query || 'job_listing' !== $query->get( 'post_type' ) ) {
			return $where;
		}

		if ( $this->min_post_id_for_query > 0 ) {
			if ( 'DESC' === $this->scan_order ) {
				$where .= $wpdb->prepare( " AND {$wpdb->posts}.ID < %d", $this->min_post_id_for_query );
			} else {
				$where .= $wpdb->prepare( " AND {$wpdb->posts}.ID > %d", $this->min_post_id_for_query );
			}
		}

		return $where;
	}

	/**
	 * Start a manual scan.
	 *
	 * @since  8.0.0
	 * @return bool True if scan was started, false if already running.
	 */
	public static function start_manual_scan() {
		if ( false !== get_option( self::OPTION_MANUAL_SCAN_LAST_ID ) || false !== get_option( self::OPTION_WEEKLY_SCAN_LAST_ID ) ) {
			return false;
		}

		$settings = get_option( self::OPTION_SETTINGS, array() );
		$is_desc = is_array( $settings )
			&& isset( $settings['adp_scan_order'] )
			&& is_scalar( $settings['adp_scan_order'] )
			&& 'DESC' === strtoupper( (string) $settings['adp_scan_order'] );
		$scan_order = $is_desc ? 'DESC' : 'ASC';

		// If scanning DESC, we start from a very large number effectively infinity.
		$start_id = $is_desc ? PHP_INT_MAX : 0;

		Logger::log( __( '--- [MANUAL SCAN] Admin triggered manual scan. Reseting progress and scheduling background process. ---', 'job-duplicate-check' ) );
		update_option( self::OPTION_MANUAL_SCAN_ORDER, $scan_order );
		update_option( self::OPTION_MANUAL_SCAN_LAST_ID, $start_id );
		delete_transient( self::TRANSIENT_MANUAL_LOCK );

		return true;
	}

	/**
	 * Check if any scan is currently running.
	 *
	 * @since  8.0.0
	 * @return bool True if a scan is running, false otherwise.
	 */
	public static function is_scan_running() {
		return false !== get_option( self::OPTION_MANUAL_SCAN_LAST_ID ) || false !== get_option( self::OPTION_WEEKLY_SCAN_LAST_ID );
	}

	/**
	 * Return lightweight operational data for the admin dashboard.
	 *
	 * @since  8.1.0
	 * @return array Dashboard status values.
	 */
	public static function get_status_snapshot() {
		$queue = get_option( self::OPTION_DRAFT_QUEUE, array() );

		return array(
			'queue_count'       => is_array( $queue ) ? count( array_unique( array_map( 'absint', $queue ) ) ) : 0,
			'scan_running'      => self::is_scan_running(),
			'next_periodic'     => wp_next_scheduled( self::CRON_PERIODIC_CLEANUP ),
			'next_weekly'       => wp_next_scheduled( self::CRON_WEEKLY_START ),
			'next_batch_worker' => wp_next_scheduled( self::CRON_BATCH_PROCESSOR ),
		);
	}
}
