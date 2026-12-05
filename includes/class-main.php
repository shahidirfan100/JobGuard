<?php
/**
 * The core plugin class
 *
 * @package    DuplicateJobPrevention
 * @subpackage DuplicateJobPrevention/includes
 */

namespace DuplicateJobPrevention;

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The core plugin class.
 *
 * This is used to define internationalization, admin-specific hooks, and
 * public-facing site hooks.
 *
 * Also maintains the unique identifier of this plugin as well as the current
 * version of the plugin.
 */
class Main {

	/**
	 * The loader that's responsible for maintaining and registering all hooks that power
	 * the plugin.
	 *
	 * @since  8.0.0
	 * @access protected
	 * @var    array $actions The actions registered with WordPress.
	 */
	protected $actions = array();

	/**
	 * The filters registered with WordPress to fire when the plugin loads.
	 *
	 * @since  8.0.0
	 * @access protected
	 * @var    array $filters The filters registered with WordPress.
	 */
	protected $filters = array();

	/**
	 * Define the core functionality of the plugin.
	 *
	 * Load the dependencies, define the locale, and set the hooks for the admin area and
	 * the public-facing side of the site.
	 *
	 * @since 8.0.0
	 */
	public function __construct() {
		$this->load_dependencies();
		$this->set_locale();
		$this->define_admin_hooks();
		$this->define_cron_hooks();
		$this->define_core_hooks();
	}

	/**
	 * Load the required dependencies for this plugin.
	 *
	 * @since  8.0.0
	 * @access private
	 */
	private function load_dependencies() {
		// Admin classes.
		require_once DJP_PLUGIN_DIR . 'includes/admin/class-admin.php';
		require_once DJP_PLUGIN_DIR . 'includes/admin/class-settings.php';

		// Core functionality.
		require_once DJP_PLUGIN_DIR . 'includes/core/class-duplicate-checker.php';
		require_once DJP_PLUGIN_DIR . 'includes/core/class-logger.php';

		// Cron management.
		require_once DJP_PLUGIN_DIR . 'includes/cron/class-cron-manager.php';
	}

	/**
	 * Define the locale for this plugin for internationalization.
	 *
	 * @since  8.0.0
	 * @access private
	 */
	private function set_locale() {
		// load_plugin_textdomain() is discouraged as WordPress automatically loads plugin translations.
	}


	/**
	 * Register all of the hooks related to the admin area functionality
	 * of the plugin.
	 *
	 * @since  8.0.0
	 * @access private
	 */
	private function define_admin_hooks() {
		$admin = new Admin\Admin();

		$this->add_action( 'admin_menu', $admin, 'register_admin_menu' );
		$this->add_action( 'admin_init', $admin, 'handle_admin_actions' );
		$this->add_action( 'admin_enqueue_scripts', $admin, 'enqueue_styles' );
		$this->add_action( 'admin_enqueue_scripts', $admin, 'enqueue_scripts' );
		$this->add_action( 'admin_notices', $admin, 'show_dependency_notice' );

		// Settings.
		$settings = new Admin\Settings();
		$this->add_action( 'admin_init', $settings, 'register_settings' );
	}

	/**
	 * Register all of the hooks related to cron functionality.
	 *
	 * @since  8.0.0
	 * @access private
	 */
	private function define_cron_hooks() {
		$cron_manager = new Cron\Cron_Manager();

		$this->add_action( 'init', $cron_manager, 'schedule_events' );
		$this->add_filter( 'cron_schedules', $cron_manager, 'add_custom_intervals' );

		// Cron event callbacks.
		$this->add_action( 'adp_process_draft_queue_event', $cron_manager, 'process_draft_queue' );
		$this->add_action( 'adp_periodic_cleanup_event', $cron_manager, 'run_periodic_cleanup' );
		$this->add_action( 'adp_weekly_scan_start_event', $cron_manager, 'start_weekly_scan' );
		$this->add_action( 'adp_batch_processor_event', $cron_manager, 'run_batch_processor' );
	}

	/**
	 * Register all of the hooks related to core functionality.
	 *
	 * @since  8.0.0
	 * @access private
	 */
	private function define_core_hooks() {
		$duplicate_checker = new Core\Duplicate_Checker();

		$this->add_action( 'save_post_job_listing', $duplicate_checker, 'queue_draft_check', 10, 3 );
		$this->add_action( 'wp_after_insert_post', $duplicate_checker, 'guard_published_job', 999, 4 );
	}

	/**
	 * Add a new action to the collection to be registered with WordPress.
	 *
	 * @since 8.0.0
	 * @param string $hook          The name of the WordPress action that is being registered.
	 * @param object $component     A reference to the instance of the object on which the action is defined.
	 * @param string $callback      The name of the function definition on the $component.
	 * @param int    $priority      Optional. The priority at which the function should be fired. Default is 10.
	 * @param int    $accepted_args Optional. The number of arguments that should be passed to the $callback. Default is 1.
	 */
	private function add_action( $hook, $component, $callback, $priority = 10, $accepted_args = 1 ) {
		$this->actions[] = array(
			'hook'          => $hook,
			'component'     => $component,
			'callback'      => $callback,
			'priority'      => $priority,
			'accepted_args' => $accepted_args,
		);
	}

	/**
	 * Add a new filter to the collection to be registered with WordPress.
	 *
	 * @since 8.0.0
	 * @param string $hook          The name of the WordPress filter that is being registered.
	 * @param object $component     A reference to the instance of the object on which the filter is defined.
	 * @param string $callback      The name of the function definition on the $component.
	 * @param int    $priority      Optional. The priority at which the function should be fired. Default is 10.
	 * @param int    $accepted_args Optional. The number of arguments that should be passed to the $callback. Default is 1.
	 */
	private function add_filter( $hook, $component, $callback, $priority = 10, $accepted_args = 1 ) {
		$this->filters[] = array(
			'hook'          => $hook,
			'component'     => $component,
			'callback'      => $callback,
			'priority'      => $priority,
			'accepted_args' => $accepted_args,
		);
	}

	/**
	 * Run the loader to execute all of the hooks with WordPress.
	 *
	 * @since 8.0.0
	 */
	public function run() {
		foreach ( $this->filters as $hook ) {
			add_filter(
				$hook['hook'],
				array( $hook['component'], $hook['callback'] ),
				$hook['priority'],
				$hook['accepted_args']
			);
		}

		foreach ( $this->actions as $hook ) {
			add_action(
				$hook['hook'],
				array( $hook['component'], $hook['callback'] ),
				$hook['priority'],
				$hook['accepted_args']
			);
		}
	}
}
