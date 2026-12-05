<?php
/**
 * Admin template - Settings page
 *
 * @package    JobGuard
 * @subpackage JobGuard/templates/admin
 */

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>

<div class="wrap djp-admin-page">
	<?php require DJP_PLUGIN_DIR . 'templates/admin/brand-header.php'; ?>


	<form method="post" action="options.php" class="djp-panel djp-settings-panel">
		<?php
		settings_fields( 'adp_settings_group' );
		do_settings_sections( 'adp-settings-page' );
		submit_button();
		?>
	</form>
	
	<section class="djp-panel djp-danger-zone">
		<h2><?php esc_html_e( 'Maintenance', 'job-duplicate-check' ); ?></h2>
		<h3><?php esc_html_e( 'Reset recovery-scan flags', 'job-duplicate-check' ); ?></h3>
		<p>
		<?php
		echo esc_html__( 'Clears the checked markers on published listings so future recovery batches can revisit them. Use after major data changes or while troubleshooting.', 'job-duplicate-check' );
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
	</section>
</div>
