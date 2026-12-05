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
	private const CANDIDATE_BATCH_SIZE          = 100;
	private const MAX_CANDIDATES                = 200;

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
		$stored_settings = get_option( self::OPTION_SETTINGS, array() );
		$this->settings  = wp_parse_args(
			is_array( $stored_settings ) ? $stored_settings : array(),
			DJP_DEFAULT_SETTINGS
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

		// Queue pre-published and newly published jobs. The publish guard below
		// handles required fields synchronously; duplicate matching stays in cron.
		$pre_publish_statuses = array( 'draft', 'pending', 'pending_payment', 'pending_approval', 'publish' );

		if ( in_array( $post->post_status, $pre_publish_statuses, true ) ) {
			// Get the current queue from the database.
			$queue = get_option( self::OPTION_DRAFT_QUEUE, array() );
			$queue = is_array( $queue ) ? $queue : array();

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
	 * Immediately expire an incomplete job when it transitions to publish.
	 *
	 * This intentionally performs only the inexpensive required-field check in
	 * the publishing request. Duplicate comparisons remain background work.
	 *
	 * @since 8.1.0
	 * @param int           $post_id     Post ID.
	 * @param \WP_Post      $post        Post object after the save.
	 * @param bool          $update      Whether an existing post was updated.
	 * @param \WP_Post|null $post_before Post object before the update, or null.
	 */
	public function guard_published_job( $post_id, $post, $update, $post_before ) {
		if ( ! $post instanceof \WP_Post || 'job_listing' !== $post->post_type ) {
			return;
		}

		if ( 'publish' !== $post->post_status ) {
			return;
		}

		$this->expire_job_if_data_is_missing( $post_id );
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
		$post_title    = get_post_field( 'post_title', $post_id, 'raw' );
		$company_value = get_post_meta( $post_id, '_company_name', true );
		$company_raw   = is_scalar( $company_value ) ? trim( (string) $company_value ) : '';
		$title         = $this->normalize_match_value( $post_title );
		$company       = $this->normalize_match_value( $company_raw );

		if ( empty( $title ) || empty( $company ) ) {
			return false;
		}

		$location_context = $this->maybe_repair_location_from_region( $post_id );

		// Validate location.
		if ( ! $location_context['has_specific_location'] ) {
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
		if ( ! empty( $location_context['location_text'] ) ) {
			$args_loc = $base_args;
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			$args_loc['meta_query'] = array(
				'relation' => 'AND',
				array(
					'key'   => '_company_name',
						'value' => $company_raw,
				),
				array(
					'key'   => '_job_location',
						'value' => $location_context['location_raw'],
				),
			);
			$potential_duplicates = array_merge(
				$potential_duplicates,
				$this->collect_candidate_ids( $base_args, $args_loc )
			);
		}

		// Find additional candidates by matching company + location region.
		if ( ! empty( $location_context['region_id'] ) ) {
			$args_region = $base_args;
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			$args_region['meta_query'] = array(
				array(
					'key'   => '_company_name',
						'value' => $company_raw,
				),
			);
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
			$args_region['tax_query'] = array(
				array(
					'taxonomy' => 'job_listing_region',
					'field'    => 'term_id',
					'terms'    => $location_context['region_id'],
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
				$existing_title = $this->normalize_match_value( $existing_post->post_title );
				$max_len        = max( strlen( $title ), strlen( $existing_title ) );

				if ( 0 === $max_len ) {
					continue;
				}

				$title_similarity = 100 - ( ( levenshtein( $title, $existing_title ) / $max_len ) * 100 );

				if ( $title_similarity >= $title_threshold ) {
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
			if ( count( $candidate_ids ) >= self::MAX_CANDIDATES ) {
				$candidate_ids = array_slice( $candidate_ids, 0, self::MAX_CANDIDATES );
				break;
			}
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

		$title         = $this->normalize_required_value( $post->post_title );
		$company_value = get_post_meta( $post_id, '_company_name', true );
		$company       = $this->normalize_required_value( $company_value );
		$location_data = $this->maybe_repair_location_from_region( $post_id );

		$is_location_missing = ! $location_data['has_specific_location'];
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
					__( '[DATA CHECK] Could not expire Job #%1$d: %2$s', 'job-duplicate-check' ),
					$post_id,
					$result->get_error_message()
				) );
				return false;
			}

			return true;
		}

		return false;
	}

	/**
	 * Build normalized location context for location-related checks.
	 *
	 * @since  8.0.4
	 * @param  int $post_id Post ID.
	 * @return array{
	 *   location_text: string,
	 *   region_id: int|null,
	 *   region_name: string,
	 *   is_location_missing: bool,
	 *   contains_anywhere: bool,
	 *   has_non_any_region: bool,
	 *   has_specific_location: bool
	 * }
	 */
	private function get_location_context( $post_id ) {
		$location_value      = get_post_meta( $post_id, '_job_location', true );
		$location_raw        = is_scalar( $location_value ) ? trim( (string) $location_value ) : '';
		$location_text       = $this->normalize_location_value( $location_raw );
		$region_terms        = taxonomy_exists( 'job_listing_region' )
			? wp_get_post_terms( $post_id, 'job_listing_region', array( 'fields' => 'all' ) )
			: array();
		$location_is_anywhere = $this->is_anywhere_value( $location_text );
		$contains_anywhere   = $location_is_anywhere;
		$region_id           = null;
		$region_name         = '';
		$has_non_any_region  = false;
		$has_specific_location_text = ! empty( $location_text ) && ! $location_is_anywhere;

		if ( ! empty( $region_terms ) && ! is_wp_error( $region_terms ) ) {
			foreach ( $region_terms as $term ) {
				$term_name = $this->normalize_location_value( $term->name );
				$term_slug = $this->normalize_location_value( $term->slug );

				if ( $this->is_anywhere_value( $term_name ) || $this->is_anywhere_value( $term_slug ) ) {
					$contains_anywhere = true;
					continue;
				}

				if ( null === $region_id ) {
					$region_id = (int) $term->term_id;
					$region_name = wp_strip_all_tags( (string) $term->name );
				}

				$has_non_any_region = true;
			}
		}

		$has_specific_location = $has_specific_location_text || $has_non_any_region;
		$is_location_missing   = ! $has_specific_location;

		return array(
			'location_raw'        => $location_raw,
			'location_text'       => $location_text,
			'region_id'           => $region_id,
			'region_name'         => $region_name,
			'is_location_missing' => $is_location_missing,
			'contains_anywhere'   => $contains_anywhere,
			'has_non_any_region'  => $has_non_any_region,
			'has_specific_location' => $has_specific_location,
		);
	}

	/**
	 * Normalize a value used to decide whether required content is meaningful.
	 *
	 * @since  8.1.0
	 * @param  mixed $value Raw value.
	 * @return string
	 */
	private function normalize_required_value( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}

		$value = html_entity_decode( (string) $value, ENT_QUOTES, get_bloginfo( 'charset' ) );
		$value = wp_strip_all_tags( $value );
		$value = preg_replace( '/[\s\x{00A0}\x{200B}]+/u', ' ', $value );

		return trim( is_string( $value ) ? $value : '' );
	}

	/**
	 * Normalize a value for case-insensitive title comparison.
	 *
	 * @since  8.1.0
	 * @param  mixed $value Raw value.
	 * @return string
	 */
	private function normalize_match_value( $value ) {
		return strtolower( remove_accents( $this->normalize_required_value( $value ) ) );
	}

	/**
	 * Repair _job_location from taxonomy region when needed.
	 *
	 * Handles WP Job Regions setups where admin list shows "Anywhere"
	 * while the post actually has a specific job_listing_region term.
	 *
	 * @since  8.0.4
	 * @param  int $post_id Post ID.
	 * @return array Location context after potential repair.
	 */
	private function maybe_repair_location_from_region( $post_id ) {
		$location_context = $this->get_location_context( $post_id );

		$should_repair =
			$location_context['has_non_any_region'] &&
			( empty( $location_context['location_text'] ) || $location_context['contains_anywhere'] );

		if ( ! $should_repair || empty( $location_context['region_name'] ) ) {
			return $location_context;
		}

		update_post_meta( $post_id, '_job_location', $location_context['region_name'] );

		Logger::log( sprintf(
			// translators: %1$d is post ID, %2$s is repaired location.
			__( '[DATA REPAIR] Job #%1$d had empty/Anywhere _job_location with valid region taxonomy. Synced _job_location to "%2$s".', 'job-duplicate-check' ),
			$post_id,
			$location_context['region_name']
		) );

		return $this->get_location_context( $post_id );
	}

	/**
	 * Normalize location values for consistent comparisons.
	 *
	 * @since  8.0.4
	 * @param  mixed $value Raw location value.
	 * @return string
	 */
	private function normalize_location_value( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}

		$normalized = remove_accents( (string) $value );
		$normalized = str_replace( "\xc2\xa0", ' ', $normalized );
		$normalized = wp_strip_all_tags( $normalized );

		return trim( strtolower( $normalized ) );
	}

	/**
	 * Determine if a location-like value should be treated as "Anywhere".
	 *
	 * @since  8.0.4
	 * @param  string $value Normalized location value.
	 * @return bool
	 */
	private function is_anywhere_value( $value ) {
		if ( '' === $value ) {
			return false;
		}

		return (bool) preg_match( '/\banywhere\b/i', $value );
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
