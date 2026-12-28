<?php
/**
 * Settings class
 *
 * @package    JobGuard
 * @subpackage JobGuard/includes/admin
 */

namespace DuplicateJobPrevention\Admin;

use DuplicateJobPrevention\Core\Logger;

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings class.
 *
 * Handles plugin settings registration and sanitization.
 */
class Settings {

	/**
	 * Register plugin settings.
	 *
	 * @since 8.0.0
	 */
	public function register_settings() {
		// Register settings.
		register_setting(
			'adp_settings_group',
			'adp_settings',
			array(
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
			)
		);

		// Main settings section.
		add_settings_section(
			'adp_main_section',
			__( 'Similarity Thresholds', 'job-duplicate-check' ),
			null,
			'adp-settings-page'
		);

		add_settings_field(
			'adp_title_similarity',
			__( 'Title Similarity (%)', 'job-duplicate-check' ),
			array( $this, 'render_title_similarity_field' ),
			'adp-settings-page',
			'adp_main_section',
			array( 'label_for' => 'adp_title_similarity' )
		);

		// Background processing section.
		add_settings_section(
			'adp_background_section',
			__( 'Background Processing', 'job-duplicate-check' ),
			array( $this, 'render_background_section_description' ),
			'adp-settings-page'
		);

		add_settings_field(
			'adp_batch_size',
			__( 'Scan Batch Size', 'job-duplicate-check' ),
			array( $this, 'render_batch_size_field' ),
			'adp-settings-page',
			'adp_background_section',
			array( 'label_for' => 'adp_batch_size' )
		);

		add_settings_field(
			'adp_scan_interval',
			__( 'Full Scan Worker Interval', 'job-duplicate-check' ),
			array( $this, 'render_scan_interval_field' ),
			'adp-settings-page',
			'adp_background_section',
			array( 'label_for' => 'adp_scan_interval' )
		);

		add_settings_field(
			'adp_recovery_frequency',
			__( 'Recovery Scan', 'job-duplicate-check' ),
			array( $this, 'render_recovery_frequency_field' ),
			'adp-settings-page',
			'adp_background_section',
			array( 'label_for' => 'adp_recovery_frequency' )
		);

		add_settings_field(
			'adp_full_scan_frequency',
			__( 'Full Integrity Audit', 'job-duplicate-check' ),
			array( $this, 'render_full_scan_frequency_field' ),
			'adp-settings-page',
			'adp_background_section',
			array( 'label_for' => 'adp_full_scan_frequency' )
		);

		add_settings_field(
			'adp_scan_order',
			__( 'Scan Order', 'job-duplicate-check' ),
			array( $this, 'render_scan_order_field' ),
			'adp-settings-page',
			'adp_background_section',
			array( 'label_for' => 'adp_scan_order' )
		);
	}

	/**
	 * Render background section description.
	 *
	 * @since 8.0.0
	 */
	public function render_background_section_description() {
		echo '<p>' . esc_html__( 'Choose the batch size and when to run published recovery or full scans.', 'job-duplicate-check' ) . '</p>';
	}

	/**
	 * Render title similarity field.
	 *
	 * @since 8.0.0
	 */
	public function render_title_similarity_field() {
		$settings = get_option( 'adp_settings', array() );
		$value    = isset( $settings['adp_title_similarity'] ) ? (int) $settings['adp_title_similarity'] : DJP_DEFAULT_SETTINGS['adp_title_similarity'];
		?>
		<input 
			type="number" 
			id="adp_title_similarity" name="adp_settings[adp_title_similarity]" 
			value="<?php echo esc_attr( $value ); ?>" 
			min="50" 
			max="100"
		/>
		<p class="description">
			<?php esc_html_e( 'The minimum percentage of similarity between two job titles to be considered a potential match. (Default: 95)', 'job-duplicate-check' ); ?>
		</p>
		<?php
	}

	/**
	 * Render batch size field.
	 *
	 * @since 8.0.0
	 */
	public function render_batch_size_field() {
		$settings = get_option( 'adp_settings', array() );
		$value    = isset( $settings['adp_batch_size'] ) ? (int) $settings['adp_batch_size'] : DJP_DEFAULT_SETTINGS['adp_batch_size'];
		?>
		<input 
			type="number" 
			id="adp_batch_size" name="adp_settings[adp_batch_size]" 
			value="<?php echo esc_attr( $value ); ?>" 
			min="5" 
			max="50"
		/>
		<p class="description">
			<?php esc_html_e( 'The number of jobs processed per background batch (queue, recovery, manual, and full audit). (Default: 20)', 'job-duplicate-check' ); ?>
		</p>
		<?php
	}

	/**
	 * Render scan interval field.
	 *
	 * @since 8.0.0
	 */
	public function render_scan_interval_field() {
		$settings = get_option( 'adp_settings', array() );
		$value    = isset( $settings['adp_scan_interval'] ) ? (int) $settings['adp_scan_interval'] : DJP_DEFAULT_SETTINGS['adp_scan_interval'];
		?>
		<input 
			type="number" 
			id="adp_scan_interval" name="adp_settings[adp_scan_interval]" 
			value="<?php echo esc_attr( $value ); ?>" 
			min="60" 
			max="3600"
		/>
		<p class="description">
			<?php esc_html_e( 'Time between background batches during a manual or scheduled full scan. Default: 120 seconds.', 'job-duplicate-check' ); ?>
		</p>
		<?php
	}

	/**
	 * Render the recovery scan frequency field.
	 *
	 * @since 8.2.0
	 */
	public function render_recovery_frequency_field() {
		$settings = get_option( 'adp_settings', array() );
		$settings = is_array( $settings ) ? $settings : array();
		$value    = isset( $settings['adp_recovery_frequency'] ) ? (string) $settings['adp_recovery_frequency'] : DJP_DEFAULT_SETTINGS['adp_recovery_frequency'];
		$options  = array(
			'twicedaily'     => __( 'Every 12 hours', 'job-duplicate-check' ),
			'daily'          => __( 'Once daily', 'job-duplicate-check' ),
			'djp_three_days' => __( 'Every three days', 'job-duplicate-check' ),
			'weekly'         => __( 'Once weekly (Recommended)', 'job-duplicate-check' ),
			'disabled'       => __( 'Disabled', 'job-duplicate-check' ),
		);
		?>
		<select id="adp_recovery_frequency" name="adp_settings[adp_recovery_frequency]">
			<?php foreach ( $options as $option_value => $label ) : ?>
				<option value="<?php echo esc_attr( $option_value ); ?>" <?php selected( $value, $option_value ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
		<p class="description"><?php esc_html_e( 'Checks one batch of unmarked published listings. Defaults to weekly; this is not a full audit.', 'job-duplicate-check' ); ?></p>
		<?php
	}

	/**
	 * Render the historical full-audit frequency field.
	 *
	 * @since 8.2.0
	 */
	public function render_full_scan_frequency_field() {
		$settings = get_option( 'adp_settings', array() );
		$settings = is_array( $settings ) ? $settings : array();
		$value    = isset( $settings['adp_full_scan_frequency'] ) ? (string) $settings['adp_full_scan_frequency'] : DJP_DEFAULT_SETTINGS['adp_full_scan_frequency'];
		$options  = array(
			'weekly'      => __( 'Once weekly', 'job-duplicate-check' ),
			'djp_monthly' => __( 'Every 30 days', 'job-duplicate-check' ),
			'disabled'    => __( 'Disabled (Recommended)', 'job-duplicate-check' ),
		);
		?>
		<select id="adp_full_scan_frequency" name="adp_settings[adp_full_scan_frequency]">
			<?php foreach ( $options as $option_value => $label ) : ?>
				<option value="<?php echo esc_attr( $option_value ); ?>" <?php selected( $value, $option_value ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
		<p class="description"><?php esc_html_e( 'Rechecks existing listings in batches. Off by default; start a manual scan when you need to review older listings.', 'job-duplicate-check' ); ?></p>
		<?php
	}

	/**
	 * Render scan order field.
	 *
	 * @since 8.0.4
	 */
	public function render_scan_order_field() {
		$settings = get_option( 'adp_settings', array() );
		$settings = is_array( $settings ) ? $settings : array();
		$value    = DJP_DEFAULT_SETTINGS['adp_scan_order'];
		if ( isset( $settings['adp_scan_order'] ) && is_scalar( $settings['adp_scan_order'] ) ) {
			$value = strtoupper( (string) $settings['adp_scan_order'] );
		}
		$value    = 'DESC' === $value ? 'DESC' : 'ASC';
		?>
		<select id="adp_scan_order" name="adp_settings[adp_scan_order]">
			<option value="ASC" <?php selected( $value, 'ASC' ); ?>><?php esc_html_e( 'Oldest First (ASC)', 'job-duplicate-check' ); ?></option>
			<option value="DESC" <?php selected( $value, 'DESC' ); ?>><?php esc_html_e( 'Newest First (DESC)', 'job-duplicate-check' ); ?></option>
		</select>
		<p class="description">
			<?php esc_html_e( 'Choose the processing order used by manual and scheduled full audits.', 'job-duplicate-check' ); ?>
		</p>
		<?php
	}

	/**
	 * Sanitize settings.
	 *
	 * @since  8.0.0
	 * @param  array $input Raw input from settings form.
	 * @return array Sanitized settings.
	 */
	public function sanitize_settings( $input ) {
		$input           = is_array( $input ) ? $input : array();
		$sanitized_input = array();

		// Sanitize title similarity.
		$sanitized_input['adp_title_similarity'] = isset( $input['adp_title_similarity'] ) ? absint( $input['adp_title_similarity'] ) : DJP_DEFAULT_SETTINGS['adp_title_similarity'];
		if ( $sanitized_input['adp_title_similarity'] < 50 ) {
			$sanitized_input['adp_title_similarity'] = 50;
		}
		if ( $sanitized_input['adp_title_similarity'] > 100 ) {
			$sanitized_input['adp_title_similarity'] = 100;
		}

		// Sanitize batch size.
		$sanitized_input['adp_batch_size'] = isset( $input['adp_batch_size'] ) ? absint( $input['adp_batch_size'] ) : DJP_DEFAULT_SETTINGS['adp_batch_size'];
		if ( $sanitized_input['adp_batch_size'] < 5 ) {
			$sanitized_input['adp_batch_size'] = 5;
		}
		if ( $sanitized_input['adp_batch_size'] > 50 ) {
			$sanitized_input['adp_batch_size'] = 50;
		}

		// Sanitize scan interval.
		$sanitized_input['adp_scan_interval'] = isset( $input['adp_scan_interval'] ) ? absint( $input['adp_scan_interval'] ) : DJP_DEFAULT_SETTINGS['adp_scan_interval'];
		if ( $sanitized_input['adp_scan_interval'] < 60 ) {
			$sanitized_input['adp_scan_interval'] = 60;
		}
		if ( $sanitized_input['adp_scan_interval'] > 3600 ) {
			$sanitized_input['adp_scan_interval'] = 3600;
		}

		// Sanitize scan order.
		$scan_order = DJP_DEFAULT_SETTINGS['adp_scan_order'];
		if ( isset( $input['adp_scan_order'] ) && is_scalar( $input['adp_scan_order'] ) ) {
			$scan_order = strtoupper( (string) $input['adp_scan_order'] );
		}
		$sanitized_input['adp_scan_order'] = 'DESC' === $scan_order ? 'DESC' : 'ASC';

		$allowed_recovery = array( 'twicedaily', 'daily', 'djp_three_days', 'weekly', 'disabled' );
		$recovery_frequency = isset( $input['adp_recovery_frequency'] ) && is_scalar( $input['adp_recovery_frequency'] )
			? sanitize_key( (string) $input['adp_recovery_frequency'] )
			: DJP_DEFAULT_SETTINGS['adp_recovery_frequency'];
		$sanitized_input['adp_recovery_frequency'] = in_array( $recovery_frequency, $allowed_recovery, true ) ? $recovery_frequency : DJP_DEFAULT_SETTINGS['adp_recovery_frequency'];

		$allowed_full_scan = array( 'weekly', 'djp_monthly', 'disabled' );
		$full_scan_frequency = isset( $input['adp_full_scan_frequency'] ) && is_scalar( $input['adp_full_scan_frequency'] )
			? sanitize_key( (string) $input['adp_full_scan_frequency'] )
			: DJP_DEFAULT_SETTINGS['adp_full_scan_frequency'];
		$sanitized_input['adp_full_scan_frequency'] = in_array( $full_scan_frequency, $allowed_full_scan, true ) ? $full_scan_frequency : DJP_DEFAULT_SETTINGS['adp_full_scan_frequency'];

		// Check if interval has changed and clear cron if needed.
		$old_settings = get_option( 'adp_settings', array() );
		$old_settings = is_array( $old_settings ) ? $old_settings : array();
		$old_interval = isset( $old_settings['adp_scan_interval'] ) ? (int) $old_settings['adp_scan_interval'] : DJP_DEFAULT_SETTINGS['adp_scan_interval'];
		$old_recovery = isset( $old_settings['adp_recovery_frequency'] ) ? (string) $old_settings['adp_recovery_frequency'] : DJP_DEFAULT_SETTINGS['adp_recovery_frequency'];
		$old_full_scan = isset( $old_settings['adp_full_scan_frequency'] ) ? (string) $old_settings['adp_full_scan_frequency'] : DJP_DEFAULT_SETTINGS['adp_full_scan_frequency'];

		if ( $old_interval !== $sanitized_input['adp_scan_interval'] ) {
			Logger::log( __( '[SETTINGS] Scan interval changed. Clearing batch processor cron to reschedule.', 'job-duplicate-check' ) );
			wp_clear_scheduled_hook( 'adp_batch_processor_event' );
			delete_transient( 'djp_schedule_check' );
		}

		if ( $old_recovery !== $sanitized_input['adp_recovery_frequency'] ) {
			wp_clear_scheduled_hook( 'adp_periodic_cleanup_event' );
			delete_transient( 'djp_schedule_check' );
		}

		if ( $old_full_scan !== $sanitized_input['adp_full_scan_frequency'] ) {
			wp_clear_scheduled_hook( 'adp_weekly_scan_start_event' );
			delete_transient( 'djp_schedule_check' );
		}

		return $sanitized_input;
	}
}
