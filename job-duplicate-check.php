<?php
/**
 * Plugin Name:       JobGuard – Duplicate Job Prevention
 * Plugin URI:        https://wordpress.org/plugins/job-duplicate-check/
 * Description:       Check WP Job Manager drafts and published listings for duplicates and missing fields in background batches.
 * Version:           8.2.3
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Requires Plugins:  wp-job-manager
 * Author:            Shahid
 * Author URI:       https://profiles.wordpress.org/shahidirfan100/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       job-duplicate-check
 * Domain Path:       /languages
 *
 * @package           DuplicateJobPrevention
 */

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Current plugin version.
 * Start Semantic Versioning at 8.0.0
 */
define( 'DJP_VERSION', '8.2.3' );

/**
 * Default plugin settings.
 *
 * Stored administrator choices are merged over these values, so the defaults
 * are used only when a setting has not been saved yet.
 */
define(
	'DJP_DEFAULT_SETTINGS',
	array(
		'adp_title_similarity'    => 95,
		'adp_batch_size'          => 20,
		'adp_scan_interval'       => 120,
		'adp_scan_order'          => 'ASC',
		'adp_recovery_frequency'  => 'weekly',
		'adp_full_scan_frequency' => 'disabled',
	)
);

/**
 * Plugin directory path.
 */
define( 'DJP_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );

/**
 * Plugin directory URL.
 */
define( 'DJP_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Plugin basename.
 */
define( 'DJP_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Text domain for translations.
 */
define( 'DJP_TEXT_DOMAIN', 'job-duplicate-check' );

/**
 * The code that runs during plugin activation.
 */
function job_duplicate_check_activate() {
	require_once DJP_PLUGIN_DIR . 'includes/class-activator.php';
	DuplicateJobPrevention\Activator::activate();
}

/**
 * The code that runs during plugin deactivation.
 */
function job_duplicate_check_deactivate() {
	require_once DJP_PLUGIN_DIR . 'includes/class-deactivator.php';
	DuplicateJobPrevention\Deactivator::deactivate();
}

register_activation_hook( __FILE__, 'job_duplicate_check_activate' );
register_deactivation_hook( __FILE__, 'job_duplicate_check_deactivate' );

/**
 * Begins execution of the plugin.
 */
require DJP_PLUGIN_DIR . 'includes/class-main.php';

/**
 * Initialize the plugin.
 */
function job_duplicate_check_run() {
	$plugin = new DuplicateJobPrevention\Main();
	$plugin->run();
}
job_duplicate_check_run();
