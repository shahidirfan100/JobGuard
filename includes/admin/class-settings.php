<?php
/**
 * Settings class
 *
 * @package    DuplicateJobPrevention
 * @subpackage DuplicateJobPrevention/includes/admin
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
			'adp_main_section'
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
			'adp_background_section'
		);

		add_settings_field(
			'adp_scan_interval',
			__( 'Scan Interval (seconds)', 'job-duplicate-check' ),
			array( $this, 'render_scan_interval_field' ),
			'adp-settings-page',
			'adp_background_section'
		);

		add_settings_field(
			'adp_scan_order',
			__( 'Scan Order', 'job-duplicate-check' ),
			array( $this, 'render_scan_order_field' ),
			'adp-settings-page',
			'adp_background_section'
		);
	}

	/**
	 * Render background section description.
	 *
	 * @since 8.0.0
	 */
	public function render_background_section_description() {
		echo '<p>' . esc_html__( 'Configure the performance and frequency of the manual and weekly background scans.', 'job-duplicate-check' ) . '</p>';
	}

	/**
	 * Render title similarity field.
	 *
	 * @since 8.0.0
	 */
	public function render_title_similarity_field() {
		$settings = get_option( 'adp_settings', array() );
		$value    = isset( $settings['adp_title_similarity'] ) ? (int) $settings['adp_title_similarity'] : 95;
		?>
		<input 
			type="number" 
			name="adp_settings[adp_title_similarity]" 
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
		$value    = isset( $settings['adp_batch_size'] ) ? (int) $settings['adp_batch_size'] : 50;
		?>
		<input 
			type="number" 
			name="adp_settings[adp_batch_size]" 
			value="<?php echo esc_attr( $value ); ?>" 
			min="5" 
			max="500"
		/>
		<p class="description">
			<?php esc_html_e( 'The number of jobs to process in each batch during background scans (draft queue, manual, and weekly). (Default: 50)', 'job-duplicate-check' ); ?>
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
		$value    = isset( $settings['adp_scan_interval'] ) ? (int) $settings['adp_scan_interval'] : 120;
		?>
		<input 
			type="number" 
			name="adp_settings[adp_scan_interval]" 
			value="<?php echo esc_attr( $value ); ?>" 
			min="60" 
			max="3600"
		/>
		<p class="description">
			<?php esc_html_e( 'How often (in seconds) the background processor should run to check for a new batch. Minimum 60. (Default: 120)', 'job-duplicate-check' ); ?>
		</p>
		<?php
	}

	/**
	 * Render scan order field.
	 *
	 * @since 8.0.4
	 */
	public function render_scan_order_field() {
		$settings = get_option( 'adp_settings', array() );
		$value    = isset( $settings['adp_scan_order'] ) ? $settings['adp_scan_order'] : 'ASC';
		?>
		<select name="adp_settings[adp_scan_order]">
			<option value="ASC" <?php selected( $value, 'ASC' ); ?>><?php esc_html_e( 'Oldest First (ASC)', 'job-duplicate-check' ); ?></option>
			<option value="DESC" <?php selected( $value, 'DESC' ); ?>><?php esc_html_e( 'Newest First (DESC)', 'job-duplicate-check' ); ?></option>
		</select>
		<p class="description">
			<?php esc_html_e( 'Choose whether to scan from oldest jobs to newest, or newest jobs to oldest.', 'job-duplicate-check' ); ?>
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
		$sanitized_input = array();

		// Sanitize title similarity.
		$sanitized_input['adp_title_similarity'] = isset( $input['adp_title_similarity'] ) ? absint( $input['adp_title_similarity'] ) : 95;
		if ( $sanitized_input['adp_title_similarity'] < 50 ) {
			$sanitized_input['adp_title_similarity'] = 50;
		}
		if ( $sanitized_input['adp_title_similarity'] > 100 ) {
			$sanitized_input['adp_title_similarity'] = 100;
		}

		// Sanitize batch size.
		$sanitized_input['adp_batch_size'] = isset( $input['adp_batch_size'] ) ? absint( $input['adp_batch_size'] ) : 50;
		if ( $sanitized_input['adp_batch_size'] < 5 ) {
			$sanitized_input['adp_batch_size'] = 5;
		}
		if ( $sanitized_input['adp_batch_size'] > 500 ) {
			$sanitized_input['adp_batch_size'] = 500;
		}

		// Sanitize scan interval.
		$sanitized_input['adp_scan_interval'] = isset( $input['adp_scan_interval'] ) ? absint( $input['adp_scan_interval'] ) : 120;
		if ( $sanitized_input['adp_scan_interval'] < 60 ) {
			$sanitized_input['adp_scan_interval'] = 60;
		}
		if ( $sanitized_input['adp_scan_interval'] > 3600 ) {
			$sanitized_input['adp_scan_interval'] = 3600;
		}

		// Sanitize scan order.
		$sanitized_input['adp_scan_order'] = ( isset( $input['adp_scan_order'] ) && 'DESC' === strtoupper( $input['adp_scan_order'] ) ) ? 'DESC' : 'ASC';

		// Check if interval has changed and clear cron if needed.
		$old_settings = get_option( 'adp_settings', array() );
		$old_interval = isset( $old_settings['adp_scan_interval'] ) ? (int) $old_settings['adp_scan_interval'] : 120;

		if ( $old_interval !== $sanitized_input['adp_scan_interval'] ) {
			Logger::log( __( '[SETTINGS] Scan interval changed. Clearing batch processor cron to reschedule.', 'job-duplicate-check' ) );
			wp_clear_scheduled_hook( 'adp_batch_processor_event' );
		}

		return $sanitized_input;
	}
}
