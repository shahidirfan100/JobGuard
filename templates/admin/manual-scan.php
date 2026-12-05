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

<div class="wrap djp-admin-page">
	<header class="djp-hero">
		<div class="djp-brand-lockup">
			<img src="<?php echo esc_url( DJP_PLUGIN_URL . 'assets/images/jobguard-mark.svg' ); ?>" alt="" width="72" height="72">
			<div>
				<p class="djp-eyebrow"><?php esc_html_e( 'Job board integrity', 'job-duplicate-check' ); ?></p>
				<h1><?php esc_html_e( 'JobGuard', 'job-duplicate-check' ); ?></h1>
				<p><?php esc_html_e( 'Prevent incomplete and duplicate job listings without putting full-site scans on normal page requests.', 'job-duplicate-check' ); ?></p>
			</div>
		</div>
		<span class="djp-version"><?php echo esc_html( 'v' . DJP_VERSION ); ?></span>
	</header>

	<section class="djp-stat-grid" aria-label="<?php esc_attr_e( 'Job protection overview', 'job-duplicate-check' ); ?>">
		<div class="djp-stat-card">
			<span class="dashicons dashicons-visibility" aria-hidden="true"></span>
			<div><strong><?php echo esc_html( number_format_i18n( $published_count ) ); ?></strong><span><?php esc_html_e( 'Published jobs', 'job-duplicate-check' ); ?></span></div>
		</div>
		<div class="djp-stat-card">
			<span class="dashicons dashicons-shield" aria-hidden="true"></span>
			<div><strong><?php echo esc_html( number_format_i18n( $expired_count ) ); ?></strong><span><?php esc_html_e( 'Expired jobs', 'job-duplicate-check' ); ?></span></div>
		</div>
		<div class="djp-stat-card">
			<span class="dashicons dashicons-update" aria-hidden="true"></span>
			<div><strong><?php echo esc_html( number_format_i18n( $dashboard_status['queue_count'] ) ); ?></strong><span><?php esc_html_e( 'Queued checks', 'job-duplicate-check' ); ?></span></div>
		</div>
		<div class="djp-stat-card">
			<span class="dashicons dashicons-controls-play" aria-hidden="true"></span>
			<div><strong><?php echo $scan_in_progress ? esc_html__( 'Running', 'job-duplicate-check' ) : esc_html__( 'Ready', 'job-duplicate-check' ); ?></strong><span><?php esc_html_e( 'Full scan status', 'job-duplicate-check' ); ?></span></div>
		</div>
	</section>

	<?php if ( $scan_in_progress ) : ?>
		<div class="notice notice-info inline">
			<p>
				<strong>
					<?php echo esc_html__( 'A background scan is currently in progress.', 'job-duplicate-check' ); ?>
				</strong>
				<?php echo esc_html__( 'The button is disabled until the scan is complete. Please check the Activity Log for progress.', 'job-duplicate-check' ); ?>
			</p>
		</div>
	<?php endif; ?>

	<div class="djp-content-grid">
		<section class="djp-panel djp-panel-primary">
			<h2><?php esc_html_e( 'Run a full integrity scan', 'job-duplicate-check' ); ?></h2>
			<p><?php esc_html_e( 'Review existing jobs for missing title, company, or specific location data, then detect duplicate listings. Work is split into bounded background batches.', 'job-duplicate-check' ); ?></p>
			<form method="post" action="">
				<?php wp_nonce_field( 'adp_manual_run_nonce', 'adp_manual_run_nonce_field' ); ?>
				<input type="hidden" name="adp_action" value="run_manual_scan">
				<?php
				submit_button(
					__( 'Start Full Scan', 'job-duplicate-check' ),
					'primary',
					'submit',
					true,
					$scan_in_progress ? array( 'disabled' => 'disabled' ) : array()
				);
				?>
			</form>
		</section>

		<aside class="djp-panel">
			<h2><?php esc_html_e( 'Protection status', 'job-duplicate-check' ); ?></h2>
			<ul class="djp-check-list">
				<li><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><?php esc_html_e( 'Immediate required-field guard on publish', 'job-duplicate-check' ); ?></li>
				<li><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><?php esc_html_e( 'Bounded background duplicate checks', 'job-duplicate-check' ); ?></li>
				<li><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><?php esc_html_e( 'Configurable recovery and full-audit schedules', 'job-duplicate-check' ); ?></li>
			</ul>
			<?php if ( $dashboard_status['next_periodic'] ) : ?>
				<p class="djp-next-run">
					<?php
					echo esc_html( sprintf(
						/* translators: %s is a localized date and time. */
						__( 'Next recovery scan: %s', 'job-duplicate-check' ),
						wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $dashboard_status['next_periodic'] )
					) );
					?>
				</p>
			<?php endif; ?>
			<?php if ( $dashboard_status['next_weekly'] ) : ?>
				<p class="djp-next-run">
					<?php
					echo esc_html( sprintf(
						/* translators: %s is a localized date and time. */
						__( 'Next full audit: %s', 'job-duplicate-check' ),
						wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $dashboard_status['next_weekly'] )
					) );
					?>
				</p>
			<?php endif; ?>
		</aside>
	</div>
</div>
