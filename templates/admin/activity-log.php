<?php
/**
 * Admin template - Activity Log page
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
	
	<div class="djp-log-actions">
		<form method="post" action="">
		<?php wp_nonce_field( 'adp_clear_log_nonce', 'adp_clear_log_nonce_field' ); ?>
		<input type="hidden" name="adp_action" value="clear_log">
		<?php submit_button( __( 'Clear Log', 'job-duplicate-check' ), 'delete' ); ?>
		</form>
	</div>
	
	<textarea class="djp-log-viewer"
		aria-label="<?php esc_attr_e( 'Recent job check events', 'job-duplicate-check' ); ?>"
		readonly 
	><?php echo esc_textarea( $log_content ); ?></textarea>
</div>
