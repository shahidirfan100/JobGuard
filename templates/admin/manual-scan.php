<?php
/**
 * Admin template - Manual Scan page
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
	<h1><?php echo esc_html__( 'Run Manual Duplicate Job Check', 'job-duplicate-check' ); ?></h1>
	
	<p><?php echo esc_html__( 'This tool allows you to scan all existing jobs to find and expire duplicates that may have existed before this plugin was active.', 'job-duplicate-check' ); ?></p>
	
	<p><?php echo esc_html__( 'This process runs in the background and will check a small batch of jobs every minute until all jobs have been scanned. You can safely leave this page.', 'job-duplicate-check' ); ?></p>
	
	<?php if ( $scan_in_progress ) : ?>
		<div class="notice notice-info">
			<p>
				<strong>
					<?php echo esc_html__( 'A background scan is currently in progress.', 'job-duplicate-check' ); ?>
				</strong>
				<?php echo esc_html__( 'The button is disabled until the scan is complete. Please check the Activity Log for progress.', 'job-duplicate-check' ); ?>
			</p>
		</div>
	<?php endif; ?>
	
	<form method="post" action="">
		<?php wp_nonce_field( 'adp_manual_run_nonce', 'adp_manual_run_nonce_field' ); ?>
		<input type="hidden" name="adp_action" value="run_manual_scan">
		<?php
		submit_button(
			__( 'Start Background Scan', 'job-duplicate-check' ),
			'primary',
			'submit',
			true,
			$scan_in_progress ? array( 'disabled' => 'disabled' ) : array()
		);
		?>
	</form>
</div>
