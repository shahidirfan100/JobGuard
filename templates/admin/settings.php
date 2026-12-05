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

<div class="wrap djp-admin-page">
	<header class="djp-page-header">
		<div class="djp-brand-lockup djp-brand-lockup--compact"><img src="<?php echo esc_url( DJP_PLUGIN_URL . 'assets/images/jobguard-mark.svg' ); ?>" alt="" width="48" height="48"><div><p class="djp-eyebrow"><?php esc_html_e( 'JobGuard configuration', 'job-duplicate-check' ); ?></p><h1><?php esc_html_e( 'Protection Settings', 'job-duplicate-check' ); ?></h1></div></div>
	</header>

	<section class="djp-layer-grid" aria-label="<?php esc_attr_e( 'Protection layers', 'job-duplicate-check' ); ?>">
		<div><span class="djp-layer-number">1</span><strong><?php esc_html_e( 'Draft queue', 'job-duplicate-check' ); ?></strong><p><?php esc_html_e( 'Checks drafted and pending jobs for a title, company, and specific location.', 'job-duplicate-check' ); ?></p></div>
		<div><span class="djp-layer-number">2</span><strong><?php esc_html_e( 'Published recovery', 'job-duplicate-check' ); ?></strong><p><?php esc_html_e( 'Checks unmarked published listings, one batch at a time.', 'job-duplicate-check' ); ?></p></div>
		<div><span class="djp-layer-number">3</span><strong><?php esc_html_e( 'Historical audit', 'job-duplicate-check' ); ?></strong><p><?php esc_html_e( 'Runs a full scan in the background when enabled or started manually.', 'job-duplicate-check' ); ?></p></div>
	</section>
	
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
		echo esc_html__( 'The recovery scan flags jobs it has already checked to avoid repeating work. Resetting the flags makes the next enabled recovery scan re-check published jobs. Use this only for troubleshooting or after major data changes.', 'job-duplicate-check' );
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
