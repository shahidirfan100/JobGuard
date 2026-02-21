<?php
/**
 * Admin template - Settings page
 *
 * @package    DuplicateJobPrevention
 * @subpackage DuplicateJobPrevention/templates/admin
 */

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>

<div class="wrap">
	<h1><?php echo esc_html__( 'Duplicate Job Prevention Settings', 'job-duplicate-check' ); ?></h1>
	
	<form method="post" action="options.php">
		<?php
		settings_fields( 'adp_settings_group' );
		do_settings_sections( 'adp-settings-page' );
		submit_button();
		?>
	</form>
	
	<hr>
	
	<h2><?php echo esc_html__( 'Maintenance Tools', 'job-duplicate-check' ); ?></h2>
	<p><?php echo esc_html__( 'Use these tools for maintenance tasks. Be careful, these actions cannot be undone.', 'job-duplicate-check' ); ?></p>
	
	<h3><?php echo esc_html__( 'Reset Periodic Scan Flags', 'job-duplicate-check' ); ?></h3>
	<p>
		<?php
		echo esc_html__( 'The periodic (6-hour) scan flags jobs it has already checked to avoid re-scanning them. Clicking this button will remove all these flags, forcing the periodic scan to re-check all published jobs on its next run. This can be useful for troubleshooting or after making significant changes.', 'job-duplicate-check' );
		?>
	</p>
	
	<form method="post" action="">
		<?php wp_nonce_field( 'adp_reset_flags_nonce', 'adp_reset_flags_nonce_field' ); ?>
		<input type="hidden" name="adp_action" value="reset_scan_flags">
		<?php
		submit_button(
			__( 'Reset All Scan Flags', 'job-duplicate-check' ),
			'delete',
			'submit',
			true
		);
		?>
	</form>
</div>
