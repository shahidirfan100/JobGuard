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
		$this->settings = get_option(
			self::OPTION_SETTINGS,
			array(
				'adp_title_similarity' => 95,
				'adp_batch_size'       => 50,
				'adp_scan_interval'    => 120,
				'adp_scan_order'       => 'ASC',
			)
		);

		$this->scan_order = isset( $this->settings['adp_scan_order'] ) && 'DESC' === $this->settings['adp_scan_order'] ? 'DESC' : 'ASC';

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

		$schedules['adp_six_hours'] = array(
			'interval' => 6 * HOUR_IN_SECONDS,
			'display'  => __( 'Every 6 Hours', 'job-duplicate-check' ),
		);

		return $schedules;
	}

	/**
	 * Schedule all cron events.
	 *
	 * @since 8.0.0
	 */
	public function schedule_events() {
		$this->schedule_periodic_cleanup();
		$this->schedule_weekly_scan();
		$this->schedule_batch_processor();
	}

	/**
	 * Schedule periodic cleanup (runs every 6 hours).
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

		if ( ! wp_next_scheduled( self::CRON_PERIODIC_CLEANUP ) ) {
			wp_schedule_event( time(), 'adp_six_hours', self::CRON_PERIODIC_CLEANUP );
			Logger::log( __( '[INIT] Periodic (6-hour) cleanup cron event scheduled.', 'job-duplicate-check' ) );
		}
	}

	/**
	 * Schedule weekly full scan.
	 *
	 * @since 8.0.0
	 */
	private function schedule_weekly_scan() {
		if ( ! wp_next_scheduled( self::CRON_WEEKLY_START ) ) {
			wp_schedule_event( time(), 'weekly', self::CRON_WEEKLY_START );
			Logger::log( __( '[INIT] Weekly full scan cron event scheduled.', 'job-duplicate-check' ) );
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

		if ( empty( $queue ) ) {
			Logger::log( __( '[GUARDIAN] Draft queue is empty. Nothing to process.', 'job-duplicate-check' ) );
			delete_transient( self::TRANSIENT_DRAFT_LOCK );
			return;
		}

		// Process in batches.
		$batch_size      = (int) $this->settings['adp_batch_size'];
		$batch           = array_slice( $queue, 0, $batch_size );
		$remaining_queue = array_slice( $queue, $batch_size );

		// Update queue immediately.
		update_option( self::OPTION_DRAFT_QUEUE, $remaining_queue, false );

		Logger::log( sprintf(
			// translators: %1$d is batch count, %2$d is remaining count.
			__( '--- [GUARDIAN] Background process started. Processing %1$d jobs from the draft queue. %2$d jobs remaining. ---', 'job-duplicate-check' ),
			count( $batch ),
			count( $remaining_queue )
		) );

		foreach ( $batch as $post_id ) {
			$this->process_single_draft_job( $post_id );
		}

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

				wp_update_post(
					array(
						'ID'          => $post_id,
						'post_status' => 'expired',
					)
				);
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
	 * Run periodic cleanup (every 6 hours).
	 *
	 * @since 8.0.0
	 */
	public function run_periodic_cleanup() {
		Logger::log( __( '--- [PERIODIC CRON] Starting scheduled scan. ---', 'job-duplicate-check' ) );

		$args = array(
			'post_type'              => 'job_listing',
			'post_status'            => array( 'publish', 'pending', 'draft', 'pending_approval', 'pending_payment' ),
			'posts_per_page'         => 100,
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
	 * Start the weekly full scan.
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
				set_transient( $lock_transient, true, (int) $this->settings['adp_scan_interval'] - 10 );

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
			'posts_per_page'         => (int) $this->settings['adp_batch_size'],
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

		$older_post = ( strtotime( $post_a->post_date_gmt ) < strtotime( $post_b->post_date_gmt ) ) ? $post_a : $post_b;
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

			wp_update_post(
				array(
					'ID'          => $older_post->ID,
					'post_status' => 'expired',
				)
			);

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
		if ( false !== get_option( self::OPTION_WEEKLY_SCAN_LAST_ID ) ) {
			return false; // Don't interrupt weekly scan.
		}

		$settings = get_option( self::OPTION_SETTINGS, array() );
		$is_desc  = isset( $settings['adp_scan_order'] ) && 'DESC' === $settings['adp_scan_order'];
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
}
