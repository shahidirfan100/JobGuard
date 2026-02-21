<?php
/**
 * Duplicate Checker class
 *
 * @package    DuplicateJobPrevention
 * @subpackage DuplicateJobPrevention/includes/core
 */

namespace DuplicateJobPrevention\Core;

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Duplicate Checker class.
 *
 * Handles the core duplicate detection logic for job posts.
 */
class Duplicate_Checker {

	/**
	 * Option keys and meta keys.
	 */
	private const OPTION_SETTINGS               = 'adp_settings';
	private const OPTION_DRAFT_QUEUE            = 'adp_draft_check_queue';
	private const META_CONFIRMED_DUPLICATE      = '_adp_is_confirmed_duplicate';
	private const META_PERIODIC_CHECKED         = '_adp_published_job_checked';
	private const TRANSIENT_DRAFT_LOCK          = 'adp_draft_queue_lock';
	private const CRON_DRAFT_QUEUE              = 'adp_process_draft_queue_event';
	private const CANDIDATE_BATCH_SIZE          = 200;

	/**
	 * Plugin settings.
	 *
	 * @var array
	 */
	private $settings = array();

	/**
	 * Constructor.
	 *
	 * @since 8.0.0
	 */
	public function __construct() {
		// Load settings from the database.
		$this->settings = get_option(
			self::OPTION_SETTINGS,
			array(
				'adp_title_similarity' => 95,
				'adp_batch_size'       => 50,
				'adp_scan_interval'    => 120,
			)
		);
	}

	/**
	 * Queue a draft job for background checking.
	 *
	 * This is called when a job post is saved.
	 *
	 * @since 8.0.0
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post object.
	 * @param bool     $update  Whether this is an existing post being updated.
	 */
	public function queue_draft_check( $post_id, $post, $update ) {
		// Skip revisions and autosaves.
		if ( wp_is_post_revision( $post_id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
			return;
		}

		// Queue jobs that are in pre-published states.
		$pre_publish_statuses = array( 'draft', 'pending', 'pending_payment', 'pending_approval' );

		if ( in_array( $post->post_status, $pre_publish_statuses, true ) ) {
			// Get the current queue from the database.
			$queue = get_option( self::OPTION_DRAFT_QUEUE, array() );

			// Add the job ID if it's not already in the queue.
			if ( ! in_array( $post_id, $queue, true ) ) {
				$queue[] = $post_id;
				update_option( self::OPTION_DRAFT_QUEUE, $queue, false ); // Don't autoload.
				Logger::log( sprintf(
					// translators: %1$d is post ID, %2$s is post status.
					__( '--- [SENTRY] Queued Job #%1$d (status: %2$s) for background processing. ---', 'job-duplicate-check' ),
					$post_id,
					$post->post_status
				) );
			}

			// Schedule an immediate background task to process the queue.
			if ( ! wp_next_scheduled( self::CRON_DRAFT_QUEUE ) && ! get_transient( self::TRANSIENT_DRAFT_LOCK ) ) {
				wp_schedule_single_event( time() + 5, self::CRON_DRAFT_QUEUE ); // 5s delay.
				Logger::log( __( '[SENTRY] Scheduled immediate draft queue processing.', 'job-duplicate-check' ) );
			}
		}
	}

	/**
	 * Find a duplicate job post.
	 *
	 * @since 8.0.0
	 * @param int        $post_id            Post ID to check.
	 * @param array|null $limit_to_statuses  Optional. Array of post statuses to limit search to.
	 * @return int|false Duplicate post ID if found, false otherwise.
	 */
	public function find_duplicate_job( $post_id, $limit_to_statuses = null ) {
		$title   = trim( strtolower( remove_accents( get_the_title( $post_id ) ) ) );
		$company = trim( strtolower( remove_accents( get_post_meta( $post_id, '_company_name', true ) ) ) );

		if ( empty( $title ) || empty( $company ) ) {
			return false;
		}

		$location_text = trim( strtolower( remove_accents( get_post_meta( $post_id, '_job_location', true ) ) ) );
		$region_terms  = wp_get_post_terms( $post_id, 'job_listing_region', array( 'fields' => 'ids' ) );
		$region_id     = ! empty( $region_terms ) ? $region_terms[0] : null;

		// Validate location.
		$is_location_missing = empty( $location_text ) && empty( $region_id );
		if ( $is_location_missing || 'anywhere' === $location_text ) {
			return false;
		}

		$statuses_to_check = $limit_to_statuses ?? array( 'publish', 'draft', 'pending', 'pending_payment', 'pending_approval' );
		$base_args         = array(
			'post_type'              => 'job_listing',
			'post_status'            => $statuses_to_check,
			// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in
			'post__not_in'           => array( $post_id ),
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		);

		$potential_duplicates = array();

		// Find candidates by matching company + location text.
		if ( ! empty( $location_text ) ) {
			$args_loc = $base_args;
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			$args_loc['meta_query'] = array(
				'relation' => 'AND',
				array(
					'key'   => '_company_name',
					'value' => $company,
				),
				array(
					'key'   => '_job_location',
					'value' => $location_text,
				),
			);
			$potential_duplicates = array_merge(
				$potential_duplicates,
				$this->collect_candidate_ids( $base_args, $args_loc )
			);
		}

		// Find additional candidates by matching company + location region.
		if ( ! empty( $region_id ) ) {
			$args_region = $base_args;
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			$args_region['meta_query'] = array(
				array(
					'key'   => '_company_name',
					'value' => $company,
				),
			);
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
			$args_region['tax_query'] = array(
				array(
					'taxonomy' => 'job_listing_region',
					'field'    => 'term_id',
					'terms'    => $region_id,
				),
			);
			$potential_duplicates = array_merge(
				$potential_duplicates,
				$this->collect_candidate_ids( $base_args, $args_region )
			);
		}

		$potential_duplicates = array_values( array_unique( array_map( 'intval', $potential_duplicates ) ) );
		sort( $potential_duplicates, SORT_NUMERIC );

		if ( empty( $potential_duplicates ) ) {
			return false;
		}

		// Get similarity threshold from settings.
		$title_threshold = (int) $this->settings['adp_title_similarity'];

		foreach ( array_chunk( $potential_duplicates, self::CANDIDATE_BATCH_SIZE ) as $candidate_chunk ) {
			$potential_duplicates_posts = get_posts(
				array(
					'post_type'              => 'job_listing',
					'post_status'            => 'any',
					'posts_per_page'         => count( $candidate_chunk ),
					'post__in'               => $candidate_chunk,
					'orderby'                => 'ID',
					'order'                  => 'ASC',
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				)
			);

			foreach ( $potential_duplicates_posts as $existing_post ) {
				$existing_title = trim( strtolower( remove_accents( $existing_post->post_title ) ) );
				$max_len        = max( strlen( $title ), strlen( $existing_title ) );

				if ( 0 === $max_len ) {
					continue;
				}

				$title_similarity = 100 - ( ( levenshtein( $title, $existing_title ) / $max_len ) * 100 );

				if ( $title_similarity > $title_threshold ) {
					return $existing_post->ID;
				}
			}
		}

		return false;
	}

	/**
	 * Collect candidate post IDs in batches to avoid unbounded queries.
	 *
	 * @since  8.0.0
	 * @param  array $base_args  Base query args.
	 * @param  array $query_args Query args for candidate matching.
	 * @return array Candidate post IDs.
	 */
	private function collect_candidate_ids( $base_args, $query_args ) {
		$candidate_ids = array();
		$page          = 1;

		do {
			$batch_args = array_merge(
				$base_args,
				$query_args,
				array(
					'posts_per_page' => self::CANDIDATE_BATCH_SIZE,
					'paged'          => $page,
				)
			);

			$current_batch = get_posts( $batch_args );

			if ( empty( $current_batch ) ) {
				break;
			}

			$candidate_ids = array_merge( $candidate_ids, $current_batch );
			$has_more      = count( $current_batch ) === self::CANDIDATE_BATCH_SIZE;
			++$page;
		} while ( $has_more );

		return $candidate_ids;
	}

	/**
	 * Expire a job if critical data is missing.
	 *
	 * @since 8.0.0
	 * @param int $post_id Post ID.
	 * @return bool True if job was expired, false otherwise.
	 */
	public function expire_job_if_data_is_missing( $post_id ) {
		$post = get_post( $post_id );

		if ( ! $post || 'expired' === $post->post_status ) {
			return false;
		}

		$title         = trim( get_the_title( $post_id ) );
		$company       = trim( get_post_meta( $post_id, '_company_name', true ) );
		$location_text = trim( remove_accents( get_post_meta( $post_id, '_job_location', true ) ) );
		$region_terms  = wp_get_post_terms( $post_id, 'job_listing_region', array( 'fields' => 'ids' ) );
		$region_id     = ! empty( $region_terms ) ? $region_terms[0] : null;

		$is_location_missing = ( empty( $location_text ) && empty( $region_id ) ) || 'anywhere' === strtolower( $location_text );
		$is_data_missing     = empty( $title ) || empty( $company ) || $is_location_missing;

		if ( $is_data_missing ) {
			$missing_parts = array();
			if ( empty( $title ) ) {
				$missing_parts[] = 'title';
			}
			if ( empty( $company ) ) {
				$missing_parts[] = 'company';
			}
			if ( $is_location_missing ) {
				$missing_parts[] = 'location';
			}

			Logger::log( sprintf(
				// translators: %1$d is post ID, %2$s is post title, %3$s is list of missing data.
				__( '[DATA CHECK] Job #%1$d (\'%2$s\') is missing critical data (%3$s). Forcing status to \'expired\'.', 'job-duplicate-check' ),
				$post_id,
				$post->post_title,
				implode( ', ', $missing_parts )
			) );

			wp_update_post(
				array(
					'ID'          => $post_id,
					'post_status' => 'expired',
				)
			);

			return true;
		}

		return false;
	}

	/**
	 * Get settings.
	 *
	 * @since  8.0.0
	 * @return array Plugin settings.
	 */
	public function get_settings() {
		return $this->settings;
	}

	/**
	 * Reset all periodic scan flags.
	 *
	 * @since  8.0.0
	 * @return int Number of meta entries deleted.
	 */
	public static function reset_all_scan_flags() {
		global $wpdb;

		$meta_key      = self::META_PERIODIC_CHECKED;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		$deleted_count = $wpdb->delete( $wpdb->postmeta, array( 'meta_key' => $meta_key ), array( '%s' ) );

		Logger::log( sprintf(
			// translators: %d is the number of meta entries deleted.
			__( '--- [MAINTENANCE] Admin reset all scan flags. Removed %d meta entries. ---', 'job-duplicate-check' ),
			false !== $deleted_count ? $deleted_count : 0
		) );

		return false !== $deleted_count ? $deleted_count : 0;
	}
}
