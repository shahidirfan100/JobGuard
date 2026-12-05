<?php
/**
 * JobGuard admin page header.
 *
 * @package JobGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$jobguard_pages = array(
	'adp-main-page'     => __( 'Manual Scan', 'job-duplicate-check' ),
	'adp-settings-page' => __( 'Settings', 'job-duplicate-check' ),
	'adp-log-page'      => __( 'Activity Log', 'job-duplicate-check' ),
);
?>
<header class="djp-brand-header">
	<div class="djp-brand-copy">
		<?php if ( 'adp-main-page' !== $jobguard_page ) : ?>
			<p class="djp-product-name"><?php esc_html_e( 'JobGuard', 'job-duplicate-check' ); ?></p>
		<?php endif; ?>
		<h1><?php echo esc_html( $jobguard_heading ); ?></h1>
		<p class="djp-brand-intro"><?php echo esc_html( $jobguard_intro ); ?></p>
	</div>
	<div class="djp-brand-mark">
		<img src="<?php echo esc_url( DJP_PLUGIN_URL . 'assets/images/jobguard-mark.svg' ); ?>" alt="" width="84" height="84">
	</div>
</header>
<nav class="djp-page-nav" aria-label="<?php esc_attr_e( 'JobGuard pages', 'job-duplicate-check' ); ?>">
	<?php foreach ( $jobguard_pages as $jobguard_slug => $jobguard_label ) : ?>
		<a href="<?php echo esc_url( add_query_arg( 'page', $jobguard_slug, admin_url( 'admin.php' ) ) ); ?>"<?php if ( $jobguard_slug === $jobguard_page ) { echo ' aria-current="page"'; } ?>>
			<?php echo esc_html( $jobguard_label ); ?>
		</a>
	<?php endforeach; ?>
	<span class="djp-version"><?php echo esc_html( 'v' . DJP_VERSION ); ?></span>
</nav>
