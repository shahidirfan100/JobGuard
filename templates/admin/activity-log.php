<?php
/**
 * Admin template - Activity Log page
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
	<header class="djp-page-header"><div class="djp-brand-lockup djp-brand-lockup--compact"><img src="<?php echo esc_url( DJP_PLUGIN_URL . 'assets/images/jobguard-mark.svg' ); ?>" alt="" width="48" height="48"><div><p class="djp-eyebrow"><?php esc_html_e( 'JobGuard diagnostics', 'job-duplicate-check' ); ?></p><h1><?php esc_html_e( 'Activity Log', 'job-duplicate-check' ); ?></h1><p><?php esc_html_e( 'The latest protection and background-processing events. The log is capped to stay lightweight.', 'job-duplicate-check' ); ?></p></div></div></header>
	
	<form method="post" action="">
		<?php wp_nonce_field( 'adp_clear_log_nonce', 'adp_clear_log_nonce_field' ); ?>
		<input type="hidden" name="adp_action" value="clear_log">
		<?php submit_button( __( 'Clear Log', 'job-duplicate-check' ), 'delete' ); ?>
	</form>
	
	<textarea class="djp-log-viewer"
		readonly 
	><?php echo esc_textarea( $log_content ); ?></textarea>
</div>
