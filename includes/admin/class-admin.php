<?php
/**
 * Admin class
 *
 * @package    JobGuard
 * @subpackage JobGuard/includes/admin
 */

namespace DuplicateJobPrevention\Admin;

use DuplicateJobPrevention\Core\Duplicate_Checker;
use DuplicateJobPrevention\Core\Logger;
use DuplicateJobPrevention\Cron\Cron_Manager;

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin class.
 *
 * Handles all admin-specific functionality.
 */
class Admin {

	/**
	 * Register admin menu pages.
	 *
	 * @since 8.0.0
	 */
	public function register_admin_menu() {
		// Main menu page.
		add_menu_page(
			__( 'JobGuard', 'job-duplicate-check' ),
			__( 'JobGuard', 'job-duplicate-check' ),
			'manage_options',
			'adp-main-page',
			array( $this, 'render_manual_scan_page' ),
			DJP_PLUGIN_URL . 'assets/images/jobguard-menu-icon.svg',
			6
		);

		// Manual Scan submenu.
		add_submenu_page(
			'adp-main-page',
			__( 'Manual Scan', 'job-duplicate-check' ),
			__( 'Manual Scan', 'job-duplicate-check' ),
			'manage_options',
			'adp-main-page',
			array( $this, 'render_manual_scan_page' )
		);

		// Settings submenu.
		add_submenu_page(
			'adp-main-page',
			__( 'Settings', 'job-duplicate-check' ),
			__( 'Settings', 'job-duplicate-check' ),
			'manage_options',
			'adp-settings-page',
			array( $this, 'render_settings_page' )
		);

		// Activity Log submenu.
		add_submenu_page(
			'adp-main-page',
			__( 'Activity Log', 'job-duplicate-check' ),
			__( 'Activity Log', 'job-duplicate-check' ),
			'manage_options',
			'adp-log-page',
			array( $this, 'render_log_page' )
		);
	}

	/**
	 * Render manual scan page.
	 *
	 * @since 8.0.0
	 */
	public function render_manual_scan_page() {
		// Check user permissions.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'job-duplicate-check' ) );
		}

		$scan_in_progress = Cron_Manager::is_scan_running();
		$dashboard_status = Cron_Manager::get_status_snapshot();
		$post_counts      = wp_count_posts( 'job_listing' );
		$published_count  = isset( $post_counts->publish ) ? (int) $post_counts->publish : 0;
		$expired_count    = isset( $post_counts->expired ) ? (int) $post_counts->expired : 0;

		// Load template.
		$jobguard_page = 'adp-main-page';
		$jobguard_heading = __( 'JobGuard', 'job-duplicate-check' );
		$jobguard_intro = __( 'Find duplicate and incomplete job listings.', 'job-duplicate-check' );
		include DJP_PLUGIN_DIR . 'templates/admin/manual-scan.php';
	}

	/**
	 * Render settings page.
	 *
	 * @since 8.0.0
	 */
	public function render_settings_page() {
		// Check user permissions.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'job-duplicate-check' ) );
		}

		// Load template.
		$jobguard_page = 'adp-settings-page';
		$jobguard_heading = __( 'Protection Settings', 'job-duplicate-check' );
		$jobguard_intro = __( 'Set the matching threshold, batch size, and scan schedule.', 'job-duplicate-check' );
		include DJP_PLUGIN_DIR . 'templates/admin/settings.php';
	}

	/**
	 * Render activity log page.
	 *
	 * @since 8.0.0
	 */
	public function render_log_page() {
		// Check user permissions.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'job-duplicate-check' ) );
		}

		$log_content = Logger::get_log_contents();
		if ( empty( $log_content ) ) {
			$log_content = __( 'No activity has been recorded yet.', 'job-duplicate-check' );
		}

		// Load template.
		$jobguard_page = 'adp-log-page';
		$jobguard_heading = __( 'Activity Log', 'job-duplicate-check' );
		$jobguard_intro = __( 'Review recent scans, expiry decisions, and errors.', 'job-duplicate-check' );
		include DJP_PLUGIN_DIR . 'templates/admin/activity-log.php';
	}

	/** Import an older activity log after an administrator opens wp-admin. */
	public function migrate_legacy_log() {
		if ( current_user_can( 'manage_options' ) ) {
			Logger::migrate_legacy_log();
		}
	}

	/**
	 * Handle admin actions.
	 *
	 * @since 8.0.0
	 */
	public function handle_admin_actions() {
		if ( ! isset( $_POST['adp_action'] ) || ! is_string( $_POST['adp_action'] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$action = sanitize_key( wp_unslash( $_POST['adp_action'] ) );

		// Handle manual scan.
		if ( 'run_manual_scan' === $action ) {
			// Verify nonce.
			if ( ! isset( $_POST['adp_manual_run_nonce_field'] ) || ! is_string( $_POST['adp_manual_run_nonce_field'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['adp_manual_run_nonce_field'] ) ), 'adp_manual_run_nonce' ) ) {
				wp_die( esc_html__( 'Security check failed', 'job-duplicate-check' ) );
			}


			if ( Cron_Manager::start_manual_scan() ) {
				$this->show_admin_notice(
					__( 'Manual scan has been scheduled to run in the background. You can monitor its progress in the Activity Log.', 'job-duplicate-check' ),
					'success'
				);
			} else {
				$this->show_admin_notice(
					__( 'A background scan is already in progress. Please wait for it to complete.', 'job-duplicate-check' ),
					'warning'
				);
			}
		}

		// Handle clear log.
		if ( 'clear_log' === $action ) {
			// Verify nonce.
			if ( ! isset( $_POST['adp_clear_log_nonce_field'] ) || ! is_string( $_POST['adp_clear_log_nonce_field'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['adp_clear_log_nonce_field'] ) ), 'adp_clear_log_nonce' ) ) {
				wp_die( esc_html__( 'Security check failed', 'job-duplicate-check' ) );
			}


			Logger::clear_log();
			$this->show_admin_notice(
				__( 'Activity log has been cleared.', 'job-duplicate-check' ),
				'success'
			);
		}

		// Handle reset scan flags.
		if ( 'reset_scan_flags' === $action ) {
			// Verify nonce.
			if ( ! isset( $_POST['adp_reset_flags_nonce_field'] ) || ! is_string( $_POST['adp_reset_flags_nonce_field'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['adp_reset_flags_nonce_field'] ) ), 'adp_reset_flags_nonce' ) ) {
				wp_die( esc_html__( 'Security check failed', 'job-duplicate-check' ) );
			}


			Duplicate_Checker::reset_all_scan_flags();
			$this->show_admin_notice(
				__( 'All periodic scan flags have been reset. The next recovery scan will check an unmarked batch.', 'job-duplicate-check' ),
				'success'
			);
		}
	}

	/**
	 * Enqueue admin styles.
	 *
	 * @since 8.0.0
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_styles( $hook ) {
		// Only load on our plugin pages.
		if ( strpos( $hook, 'adp-' ) === false ) {
			return;
		}

		wp_enqueue_style(
			'djp-admin-css',
			DJP_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			DJP_VERSION,
			'all'
		);
	}

	/**
	 * Enqueue admin scripts.
	 *
	 * @since 8.0.0
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_scripts( $hook ) {
		// Only load on our plugin pages.
		if ( strpos( $hook, 'adp-' ) === false ) {
			return;
		}

		wp_enqueue_script(
			'djp-admin-js',
			DJP_PLUGIN_URL . 'assets/js/admin.js',
			array( 'jquery' ),
			DJP_VERSION,
			true
		);

		wp_localize_script(
			'djp-admin-js',
			'djpAdminData',
			array(
				'confirmClearLog'   => __( 'Are you sure you want to clear the activity log? This action cannot be undone.', 'job-duplicate-check' ),
				'confirmResetFlags' => __( 'Are you sure you want to reset all scan flags? Future recovery batches can revisit previously checked listings.', 'job-duplicate-check' ),
				'processingText'    => __( 'Processing...', 'job-duplicate-check' ),
			)
		);
	}

	/**
	 * Show a clear dependency notice if WP Job Manager is unavailable.
	 *
	 * @since 8.1.0
	 */
	public function show_dependency_notice() {
		if ( post_type_exists( 'job_listing' ) ) {
			return;
		}

		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		printf(
			'<div class="notice notice-error"><p><strong>%1$s</strong> %2$s</p></div>',
			esc_html__( 'JobGuard is inactive:', 'job-duplicate-check' ),
			esc_html__( 'WP Job Manager must be installed and active so the job listing post type and expired status are available.', 'job-duplicate-check' )
		);
	}

	/**
	 * Show admin notice.
	 *
	 * @since 8.0.0
	 * @param string $message Notice message.
	 * @param string $type    Notice type (success, warning, error, info).
	 */
	private function show_admin_notice( $message, $type = 'success' ) {
		add_action(
			'admin_notices',
			function () use ( $message, $type ) {
				printf(
					'<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
					esc_attr( $type ),
					esc_html( $message )
				);
			}
		);
	}
}
