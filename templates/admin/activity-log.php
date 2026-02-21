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

<div class="wrap">
	<h1><?php echo esc_html__( 'Plugin Activity Log', 'job-duplicate-check' ); ?></h1>
	
	<p><?php echo esc_html__( 'This log shows all actions taken by the Duplicate Job Prevention plugin.', 'job-duplicate-check' ); ?></p>
	
	<form method="post" action="">
		<?php wp_nonce_field( 'adp_clear_log_nonce', 'adp_clear_log_nonce_field' ); ?>
		<input type="hidden" name="adp_action" value="clear_log">
		<?php submit_button( __( 'Clear Log', 'job-duplicate-check' ), 'delete' ); ?>
	</form>
	
	<textarea 
		readonly 
		style="width: 100%; height: 500px; background: #f1f1f1; font-family: monospace; padding: 10px;"
	><?php echo esc_textarea( $log_content ); ?></textarea>
</div>
