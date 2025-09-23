<?php
/*
Plugin Name: Duplicate Job Prevention
Description: Advanced duplicate job post detection and prevention system with admin settings, logging, and manual scanning.
Version: 7.5
Author: Shahid
Plugin URI: https://example.com/
Author URI: https://example.com/
*/

// Prevent direct access to the file.
if (!defined('ABSPATH')) {
    exit;
}

class ADP_Duplicate_Prevention_System {
    private static $instance;

    // --- Constants for Keys and Hooks ---
    private const OPTION_SETTINGS = 'adp_settings';
    private const OPTION_DRAFT_QUEUE = 'adp_draft_check_queue';
    private const OPTION_MANUAL_SCAN_LAST_ID = 'adp_manual_scan_last_id';
    private const OPTION_WEEKLY_SCAN_LAST_ID = 'adp_weekly_scan_last_id';
    private const META_CONFIRMED_DUPLICATE = '_adp_is_confirmed_duplicate';
    private const META_PERIODIC_CHECKED = '_adp_published_job_checked';
    private const TRANSIENT_DRAFT_LOCK = 'adp_draft_queue_lock';
    private const TRANSIENT_MANUAL_LOCK = 'adp_manual_scan_lock';
    private const TRANSIENT_WEEKLY_LOCK = 'adp_weekly_scan_lock';
    private const CRON_DRAFT_QUEUE = 'adp_process_draft_queue_event';
    private const CRON_PERIODIC_CLEANUP = 'adp_periodic_cleanup_event';
    private const CRON_WEEKLY_START = 'adp_weekly_scan_start_event';
    private const CRON_BATCH_PROCESSOR = 'adp_batch_processor_event';
    private const LOG_MAX_LINES = 100;

    private array $settings = [];
    private int $min_post_id_for_query = 0;

    public static function get_instance(): self {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        // Load settings from the database.
        $this->settings = get_option(self::OPTION_SETTINGS, [
            'adp_title_similarity'   => 95,
            'adp_batch_size'         => 50,
            'adp_scan_interval'      => 120, // In seconds
        ]);

        // HOOK 1 (The Sentry): Queues a draft for checking when it's saved.
        add_action('save_post_job_listing', [$this, 'sentry_queue_draft_check'], 10, 3); // Note: WP_Post object type hint is available in WP 5.5+ for the hook

        // HOOK 2 (The Guardian): Processes the draft queue in the background.
        add_action(self::CRON_DRAFT_QUEUE, [$this, 'guardian_process_draft_queue']);

        // HOOK 3 (The Admin Area): Setup menu, settings, and handle manual actions.
        add_action('admin_menu', [$this, 'setup_admin_pages']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('admin_init', [$this, 'handle_manual_actions']);

        // HOOK 4 (The Safety Net): Schedules and runs the periodic cleanup (every 6 hours).
        add_action('init', [$this, 'schedule_periodic_cleanup']);
        add_action(self::CRON_PERIODIC_CLEANUP, [$this, 'run_periodic_cleanup_check']);

        // HOOK 6 (The Weekly Deep Clean): Schedules and runs a full background scan weekly.
        add_action('init', [$this, 'schedule_weekly_scan']);
        add_action(self::CRON_WEEKLY_START, [$this, 'start_weekly_scan']);

        // HOOK 7 (The Background Worker): A recurring cron that processes scan batches.
        add_filter('cron_schedules', [$this, 'add_custom_cron_interval']);
        add_action('init', [$this, 'schedule_batch_processor']);
        add_action(self::CRON_BATCH_PROCESSOR, [$this, 'run_batch_processor']);
    }

    /**
     * Sentry: Queues a draft job for background checking.
     * This adds the job ID to a persistent queue and schedules an immediate background task.
     */
    public function sentry_queue_draft_check(int $post_id, \WP_Post $post, bool $update): void {
        if (wp_is_post_revision($post_id) || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)) return;

        // We queue any job that is in a pre-published state (draft, pending, etc.).
        $pre_publish_statuses = ['draft', 'pending', 'pending_payment', 'pending_approval'];
        if (in_array($post->post_status, $pre_publish_statuses, true)) {
            // Get the current queue from the database.
            $queue = get_option(self::OPTION_DRAFT_QUEUE, []);

            // Add the job ID if it's not already in the queue.
            if (!in_array($post_id, $queue)) {
                $queue[] = $post_id;
                update_option(self::OPTION_DRAFT_QUEUE, $queue, 'no'); // 'no' for autoload
                self::log("--- [SENTRY] Queued Job #$post_id (status: {$post->post_status}) for background processing. ---");
            }

            // Schedule an immediate background task to process the queue.
            if (!wp_next_scheduled(self::CRON_DRAFT_QUEUE) && !get_transient(self::TRANSIENT_DRAFT_LOCK)) {
                wp_schedule_single_event(time() + 5, self::CRON_DRAFT_QUEUE); // 5s delay to allow other save_post actions
                self::log("[SENTRY] Scheduled immediate draft queue processing.");
            }
        }
    }

    /**
     * Guardian: Processes the queued draft jobs in a background task.
     * This is triggered by a single cron event to ensure reliability and avoid request timeouts,
     * processing jobs in batches to handle large imports.
     */
    public function guardian_process_draft_queue(): void {
        // Use a transient as a lock to prevent race conditions.
        if (get_transient(self::TRANSIENT_DRAFT_LOCK)) {
            self::log("[GUARDIAN] Draft processing is already running. Will not start a new process.");
            return;
        }
        set_transient(self::TRANSIENT_DRAFT_LOCK, true, 120); // 2-minute lock

        $queue = get_option(self::OPTION_DRAFT_QUEUE, []);
        if (empty($queue)) {
            self::log("[GUARDIAN] Draft queue is empty. Nothing to process.");
            delete_transient(self::TRANSIENT_DRAFT_LOCK);
            return;
        }

        // Process in batches to handle large imports.
        $batch_size = (int) $this->settings['adp_batch_size'];
        $batch = array_slice($queue, 0, $batch_size);
        $remaining_queue = array_slice($queue, $batch_size);

        // Immediately update the queue in the DB. If this process fails, these jobs won't be lost.
        update_option(self::OPTION_DRAFT_QUEUE, $remaining_queue, 'no');

        self::log("--- [GUARDIAN] Background process started. Processing " . count($batch) . " jobs from the draft queue. " . count($remaining_queue) . " jobs remaining. ---");

        foreach ($batch as $post_id) {
            $post = get_post($post_id);
            if (!$post) {
                self::log("[GUARDIAN] Job #$post_id not found. Skipping.");
                continue;
            }

            self::log("[GUARDIAN] Processing Job #$post_id ('{$post->post_title}'). Current status: '{$post->post_status}'.");

            // A job from the draft queue should be checked regardless of its current status.
            // This catches jobs that were published quickly after being created as a draft.

            // First, check for missing data. This also handles already-expired jobs.
            if ($this->expire_job_if_data_is_missing($post_id)) {
                continue; // Job was expired.
            }

            // Check for duplicates against published jobs.
            $duplicate_id = $this->find_duplicate_job($post_id, ['publish']);

            if ($duplicate_id) {
                if ($post->post_status !== 'expired') {
                    $duplicate_title = get_the_title($duplicate_id);
                    self::log("[GUARDIAN] SUCCESS: Draft/New Job #{$post_id} ('{$post->post_title}') is a duplicate of published job #{$duplicate_id} ('{$duplicate_title}'). Forcing status to 'expired'.");
                    wp_update_post(['ID' => $post_id, 'post_status' => 'expired']);
                }
                update_post_meta($post_id, self::META_CONFIRMED_DUPLICATE, '1');
            } else {
                self::log("[GUARDIAN] No duplicate found for #$post_id.");
                delete_post_meta($post_id, self::META_CONFIRMED_DUPLICATE);
            }
        }

        // If there are more jobs, schedule the next batch.
        if (!empty($remaining_queue)) {
            if (!wp_next_scheduled(self::CRON_DRAFT_QUEUE)) {
                wp_schedule_single_event(time() + 5, self::CRON_DRAFT_QUEUE);
                self::log("[GUARDIAN] More jobs in queue. Rescheduling immediate processing for next batch.");
            }
        }

        self::log("--- [GUARDIAN] Batch finished. ---");
        delete_transient(self::TRANSIENT_DRAFT_LOCK);
    }

    /**
     * Expires a job if critical data (title, company, location) is missing.
     * Also considers 'Anywhere' as a missing location.
     *
     * @param int $post_id The ID of the job post.
     * @return bool True if the job was expired, false otherwise.
     */
    private function expire_job_if_data_is_missing(int $post_id): bool {
        $post = get_post($post_id);
        if (!$post || $post->post_status === 'expired') {
            return false; // Don't process non-existent or already expired jobs.
        }

        $title = trim(get_the_title($post_id));
        $company = trim(get_post_meta($post_id, '_company_name', true));
        $location_text = trim(remove_accents(get_post_meta($post_id, '_job_location', true)));
        $region_terms = wp_get_post_terms($post_id, 'job_listing_region', ['fields' => 'ids']);
        $region_id = !empty($region_terms) ? $region_terms[0] : null;

        $is_location_missing = (empty($location_text) && empty($region_id)) || strtolower($location_text) === 'anywhere';
        $is_data_missing = empty($title) || empty($company) || $is_location_missing;

        if ($is_data_missing) {
            $missing_parts = [];
            if (empty($title)) $missing_parts[] = 'title';
            if (empty($company)) $missing_parts[] = 'company';
            if ($is_location_missing) $missing_parts[] = 'location';
            self::log("[DATA CHECK] Job #{$post_id} ('{$post->post_title}') is missing critical data (" . implode(', ', $missing_parts) . "). Forcing status to 'expired'.");
            wp_update_post(['ID' => $post_id, 'post_status' => 'expired']);
            return true;
        }
        return false;
    }

    /**
     * Safety Net: Periodic cron job (every 6 hours) to clean up already-published jobs.
     * This process uses a '_adp_published_job_checked' post meta flag. Once a job is scanned by this periodic process,
     * it is flagged and will not be scanned again by this specific task. This ensures that only new or
     * previously missed jobs are checked, making the process efficient. The weekly full scan ignores this flag
     * and checks all jobs regardless.
     */
    public function run_periodic_cleanup_check(): void {
        self::log("--- [PERIODIC CRON] Starting scheduled scan. ---");
        // Only check published jobs that haven't been processed by this cron before.
        $args = ['post_type' => 'job_listing', 'post_status' => 'publish', 'posts_per_page' => 100, 'meta_query' => [['key' => self::META_PERIODIC_CHECKED, 'compare' => 'NOT EXISTS']]];
        $published_jobs = new WP_Query($args);
        if (!$published_jobs->have_posts()) {
            self::log("--- [PERIODIC CRON] No new published jobs to scan. ---");
            return;
        }

        while ($published_jobs->have_posts()) {
            $published_jobs->the_post();
            $post_id = get_the_ID();

            // Check for missing data first.
            if ($this->expire_job_if_data_is_missing($post_id)) {
                // Job expired due to missing data. Mark as checked and continue.
                update_post_meta($post_id, self::META_PERIODIC_CHECKED, '1');
                continue;
            }

            // Find a duplicate that is also published.
            $duplicate_id = $this->find_duplicate_job($post_id, ['publish']);

            if ($duplicate_id) {
                $post_a = get_post($post_id);
                $post_b = get_post($duplicate_id);

                if (!$post_a || !$post_b) { // Safeguard
                    update_post_meta($post_id, self::META_PERIODIC_CHECKED, '1');
                    continue;
                }

                // Determine which post is older and expire it.
                $older_post = (strtotime($post_a->post_date_gmt) < strtotime($post_b->post_date_gmt)) ? $post_a : $post_b;
                $newer_post = ($older_post->ID === $post_a->ID) ? $post_b : $post_a;

                if ($older_post->post_status !== 'expired') {
                    self::log("[PERIODIC CRON] Duplicate pair found. Expiring older job #{$older_post->ID} ('{$older_post->post_title}') as it matches newer job #{$newer_post->ID} ('{$newer_post->post_title}').");
                    wp_update_post(['ID' => $older_post->ID, 'post_status' => 'expired']);
                }

                // Mark the other job as checked too, to avoid re-processing it.
                update_post_meta($duplicate_id, self::META_PERIODIC_CHECKED, '1');
            }
            // Always mark the current post as checked so it's not scanned again.
            update_post_meta($post_id, self::META_PERIODIC_CHECKED, '1');
        }
        wp_reset_postdata();
        self::log("--- [PERIODIC CRON] Finished scheduled scan. ---");
    }

    // --- CORE DUPLICATION LOGIC ---

    /**
     * Finds a potential duplicate for a given job post.
     *
     * Note: On websites with a very large number of jobs, the meta and tax queries can be slow.
     * Ensure that your database's `postmeta` table is properly indexed, especially for
     * `_company_name` and `_job_location`.
     *
     * @param int $post_id The ID of the post to check for duplicates.
     * @param array|null $limit_to_statuses An array of post statuses to limit the search to.
     * @return int|false The ID of the duplicate post, or false if none is found.
     */
    public function find_duplicate_job(int $post_id, ?array $limit_to_statuses = null): int|false {
        $title = trim(strtolower(remove_accents(get_the_title($post_id))));
        $company = trim(strtolower(remove_accents(get_post_meta($post_id, '_company_name', true))));
        if (empty($title) || empty($company)) return false;

        $location_text = trim(strtolower(remove_accents(get_post_meta($post_id, '_job_location', true))));
        $region_terms = wp_get_post_terms($post_id, 'job_listing_region', ['fields' => 'ids']);
        $region_id = !empty($region_terms) ? $region_terms[0] : null;

        // A valid location must be present (either text or region) and not be a generic remote tag.
        $is_location_missing = empty($location_text) && empty($region_id);
        if ($is_location_missing || $location_text === 'anywhere') {
            return false;
        }
        
        $statuses_to_check = $limit_to_statuses ?? ['publish', 'draft', 'pending', 'pending_payment', 'pending_approval'];
        $base_args = [
            'post_type'      => 'job_listing',
            'post_status'    => $statuses_to_check,
            'posts_per_page' => -1, // Get all potential candidates to ensure a thorough check.
            'post__not_in'   => [$post_id],
            'fields'         => 'ids', // We only need IDs for the first pass.
        ];

        $potential_duplicates = [];

        // Find candidates by matching company + location text.
        if (!empty($location_text)) {
            $args_loc = $base_args;
            $args_loc['meta_query'] = ['relation' => 'AND',
                ['key' => '_company_name', 'value' => $company],
                ['key' => '_job_location', 'value' => $location_text],
            ];
            $potential_duplicates = get_posts($args_loc);
        }

        // Find additional candidates by matching company + location region and merge them.
        if (!empty($region_id)) {
            $args_region = $base_args;
            $args_region['meta_query'] = [['key' => '_company_name', 'value' => $company]];
            $args_region['tax_query'] = [['taxonomy' => 'job_listing_region', 'field' => 'term_id', 'terms' => $region_id]];
            $potential_duplicates = array_merge($potential_duplicates, get_posts($args_region));
        }

        $potential_duplicates = array_unique($potential_duplicates);

        if (empty($potential_duplicates)) {
            return false;
        }

        // --- Optimization: Fetch all post data in a single query to avoid N+1 issues in the loop. ---
        $potential_duplicates_posts = get_posts([
            'post_type'      => 'job_listing',
            'post_status'    => 'any', // We already have the IDs, status doesn't matter here.
            'posts_per_page' => -1,
            'post__in'       => $potential_duplicates,
            'orderby'        => 'ID',
            'order'          => 'ASC',
        ]);

        // Get similarity thresholds from saved settings.
        $title_threshold = (int) $this->settings['adp_title_similarity'];

        foreach ($potential_duplicates_posts as $existing_post) {
            $existing_title = trim(strtolower(remove_accents($existing_post->post_title)));
            $max_len = max(strlen($title), strlen($existing_title));
            if ($max_len == 0) continue;

            $title_similarity = 100 - ((levenshtein($title, $existing_title) / $max_len) * 100);
            if ($title_similarity > $title_threshold) {
                // Title, company, and location match. This is now considered a duplicate.
                return $existing_post->ID;
            }
        }
        return false;
    }

    // --- ADMIN PAGES & SETTINGS ---

    public function setup_admin_pages(): void {
        add_menu_page('Duplicate Jobs', 'Duplicate Jobs', 'manage_options', 'adp-main-page', [$this, 'render_manual_run_page'], 'dashicons-search', 6);
        add_submenu_page('adp-main-page', 'Manual Scan', 'Manual Scan', 'manage_options', 'adp-main-page', [$this, 'render_manual_run_page']);
        add_submenu_page('adp-main-page', 'Settings', 'Settings', 'manage_options', 'adp-settings-page', [$this, 'render_settings_page']);
        add_submenu_page('adp-main-page', 'Activity Log', 'Activity Log', 'manage_options', 'adp-log-page', [$this, 'render_log_page']);
    }

    public function render_manual_run_page(): void {
        $manual_scan_running = get_option(self::OPTION_MANUAL_SCAN_LAST_ID) !== false;
        $weekly_scan_running = get_option(self::OPTION_WEEKLY_SCAN_LAST_ID) !== false;
        $scan_in_progress = $manual_scan_running || $weekly_scan_running;
        ?>
        <div class="wrap">
            <h1>Run Manual Duplicate Job Check</h1>
            <p>This tool allows you to scan all existing jobs to find and expire duplicates that may have existed before this plugin was active.</p>
            <p>This process runs in the background and will check a small batch of jobs every minute until all jobs have been scanned. You can safely leave this page.</p>
            <?php if ($scan_in_progress) : ?>
                <div class="notice notice-info">
                    <p><strong>A background <?php echo $manual_scan_running ? 'manual' : 'weekly'; ?> scan is currently in progress.</strong> The button is disabled until the scan is complete. Please check the Activity Log for progress.</p>
                </div>
            <?php endif; ?>
            <form method="post" action="">
                <?php wp_nonce_field('adp_manual_run_nonce', 'adp_manual_run_nonce_field'); ?>
                <input type="hidden" name="adp_action" value="run_manual_scan">
                <?php submit_button('Start Background Scan', 'primary', 'submit', true, $scan_in_progress ? ['disabled' => 'disabled'] : null); ?>
            </form>
        </div>
        <?php
    }

    public function render_settings_page(): void {
        ?>
        <div class="wrap">
            <h1>Duplicate Job Prevention Settings</h1>
            <form method="post" action="options.php">
                <?php
                settings_fields('adp_settings_group');
                do_settings_sections('adp-settings-page');
                submit_button();
                ?>
            </form>
            <hr>
            <h2>Maintenance Tools</h2>
            <p>Use these tools for maintenance tasks. Be careful, these actions cannot be undone.</p>
            <h3>Reset Periodic Scan Flags</h3>
            <p>The periodic (6-hour) scan flags jobs it has already checked to avoid re-scanning them. Clicking this button will remove all these flags (<code><?php echo self::META_PERIODIC_CHECKED; ?></code>), forcing the periodic scan to re-check all published jobs on its next run. This can be useful for troubleshooting or after making significant changes.</p>
            <form method="post" action="">
                <?php wp_nonce_field('adp_reset_flags_nonce', 'adp_reset_flags_nonce_field'); ?>
                <input type="hidden" name="adp_action" value="reset_scan_flags">
                <?php submit_button('Reset All Scan Flags', 'delete', 'submit', true, ['onclick' => "return confirm('Are you sure you want to remove all scan flags? This will cause the hourly scan to re-check all published jobs.');"]); ?>
            </form>
        </div>
        <?php
    }

    public function render_log_page(): void {
        $log_file = self::get_log_path();
        $log_content = file_exists($log_file) ? esc_textarea(file_get_contents($log_file)) : 'Log file is empty or does not exist.';
        ?>
        <div class="wrap">
            <h1>Plugin Activity Log</h1>
            <p>This log shows all actions taken by the Duplicate Job Prevention plugin.</p>
            <form method="post" action="">
                <?php wp_nonce_field('adp_clear_log_nonce', 'adp_clear_log_nonce_field'); ?>
                <input type="hidden" name="adp_action" value="clear_log">
                <?php submit_button('Clear Log', 'delete'); ?>
            </form>
            <textarea readonly style="width: 100%; height: 500px; background: #f1f1f1;"><?php echo $log_content; ?></textarea>
        </div>
        <?php
    }

    public function register_settings(): void {
        register_setting('adp_settings_group', self::OPTION_SETTINGS, [$this, 'sanitize_settings']);

        add_settings_section('adp_main_section', 'Similarity Thresholds', null, 'adp-settings-page');
        add_settings_field('adp_title_similarity', 'Title Similarity (%)', [$this, 'render_settings_field'], 'adp-settings-page', 'adp_main_section', ['name' => 'adp_title_similarity']);

        add_settings_section('adp_background_section', 'Background Processing', [$this, 'render_background_section_description'], 'adp-settings-page');
        add_settings_field('adp_batch_size', 'Scan Batch Size', [$this, 'render_settings_field'], 'adp-settings-page', 'adp_background_section', ['name' => 'adp_batch_size']);
        add_settings_field('adp_scan_interval', 'Scan Interval (seconds)', [$this, 'render_settings_field'], 'adp-settings-page', 'adp_background_section', ['name' => 'adp_scan_interval']);
    }

    public function render_background_section_description(): void {
        echo '<p>Configure the performance and frequency of the manual and weekly background scans.</p>';
    }

    public function render_settings_field(array $args): void {
        $name = $args['name'];
        $defaults = [
            'adp_title_similarity' => 95,
            'adp_batch_size'       => 50,
            'adp_scan_interval'    => 120,
        ];
        $value = isset($this->settings[$name]) ? (int) $this->settings[$name] : $defaults[$name];

        if ($name === 'adp_title_similarity') {
            echo "<input type='number' name='adp_settings[{$name}]' value='{$value}' min='50' max='100' />";
            echo "<p class='description'>The minimum percentage of similarity between two job titles to be considered a potential match. (Default: 95)</p>";
        } elseif ($name === 'adp_batch_size') {
            echo "<input type='number' name='adp_settings[{$name}]' value='{$value}' min='5' max='100' />";
            echo "<p class='description'>The number of jobs to process in each batch during background scans (draft queue, manual, and weekly). (Default: 50)</p>";
        } elseif ($name === 'adp_scan_interval') {
            echo "<input type='number' name='adp_settings[{$name}]' value='{$value}' min='60' max='3600' />";
            echo "<p class='description'>How often (in seconds) the background processor should run to check for a new batch. Minimum 60. (Default: 120)</p>";
        }
    }

    public function sanitize_settings(array $input): array {
        $sanitized_input = [];
        $sanitized_input['adp_title_similarity'] = isset($input['adp_title_similarity']) ? absint($input['adp_title_similarity']) : 95;
        $sanitized_input['adp_batch_size'] = isset($input['adp_batch_size']) ? absint($input['adp_batch_size']) : 50;
        $sanitized_input['adp_scan_interval'] = isset($input['adp_scan_interval']) ? absint($input['adp_scan_interval']) : 120;

        // If the interval has changed, we need to clear the old cron so it can be rescheduled with the new interval.
        $old_settings = get_option(self::OPTION_SETTINGS, []);
        $old_interval = isset($old_settings['adp_scan_interval']) ? (int) $old_settings['adp_scan_interval'] : 120;

        if ($old_interval !== $sanitized_input['adp_scan_interval']) {
            self::log("[SETTINGS] Scan interval changed. Clearing batch processor cron to reschedule.");
            wp_clear_scheduled_hook(self::CRON_BATCH_PROCESSOR);
        }

        return $sanitized_input;
    }

    public function handle_manual_actions(): void {
        // Handle Manual Scan
        if (isset($_POST['adp_action']) && $_POST['adp_action'] === 'run_manual_scan' && isset($_POST['adp_manual_run_nonce_field']) && wp_verify_nonce($_POST['adp_manual_run_nonce_field'], 'adp_manual_run_nonce')) {
            if (get_option(self::OPTION_MANUAL_SCAN_LAST_ID) === false && get_option(self::OPTION_WEEKLY_SCAN_LAST_ID) === false) {
                self::log("--- [MANUAL SCAN] Admin triggered manual scan. Scheduling background process. ---");
                // Set option to indicate scan is running, starting from the beginning (ID 0).
                update_option(self::OPTION_MANUAL_SCAN_LAST_ID, 0);
                // The recurring batch processor will now pick this up on its next run.

                $this->show_admin_notice('Manual scan has been scheduled to run in the background. You can monitor its progress in the Activity Log.');
            } else {
                $this->show_admin_notice('A background scan is already in progress. Please wait for it to complete.', 'warning');
            }
        }
        // Handle Clear Log
        if (isset($_POST['adp_action']) && $_POST['adp_action'] === 'clear_log' && isset($_POST['adp_clear_log_nonce_field']) && wp_verify_nonce($_POST['adp_clear_log_nonce_field'], 'adp_clear_log_nonce')) {
            $log_file = self::get_log_path();
            if (file_exists($log_file) && is_writable($log_file)) {
                unlink($log_file);
            }
            $this->show_admin_notice('Activity log has been cleared.');
        }
        // Handle Reset Scan Flags
        if (isset($_POST['adp_action']) && $_POST['adp_action'] === 'reset_scan_flags' && isset($_POST['adp_reset_flags_nonce_field']) && wp_verify_nonce($_POST['adp_reset_flags_nonce_field'], 'adp_reset_flags_nonce')) {
            $this->reset_all_scan_flags();
            $this->show_admin_notice('All periodic scan flags have been reset. All jobs will be re-scanned by the periodic process.');
        }
    }

    // --- MAINTENANCE ---

    /**
     * Deletes all post meta flags used by the hourly scan.
     */
    private function reset_all_scan_flags(): void {
        global $wpdb;
        $meta_key = self::META_PERIODIC_CHECKED;
        $deleted_count = $wpdb->delete($wpdb->postmeta, ['meta_key' => $meta_key]);
        self::log("--- [MAINTENANCE] Admin reset all scan flags. Removed " . ($deleted_count !== false ? $deleted_count : '0') . " meta entries. ---");
    }

    /**
     * Helper to display admin notices consistently.
     */
    private function show_admin_notice(string $message, string $type = 'success'): void {
        add_action('admin_notices', function() use ($message, $type) {
            printf(
                '<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
                esc_attr($type),
                esc_html($message)
            );
        });
    }

    /**
     * Kicks off the weekly background scan.
     * This is triggered by a WP-Cron event.
     */
    public function start_weekly_scan(): void {
        // Do not start if a manual or another weekly scan is already in progress.
        if (get_option(self::OPTION_MANUAL_SCAN_LAST_ID) !== false || get_option(self::OPTION_WEEKLY_SCAN_LAST_ID) !== false) {
            self::log("--- [WEEKLY SCAN] A scan is already in progress. Weekly scan will not start. ---");
            return;
        }

        self::log("--- [WEEKLY SCAN] Weekly scan triggered. Scheduling background process. ---");
        // Set option to indicate scan is running, starting from the beginning (ID 0).
        update_option(self::OPTION_WEEKLY_SCAN_LAST_ID, 0);
        // The recurring batch processor will now pick this up on its next run.
    }

    /**
     * Processes a single batch of jobs for the weekly scan.
     * This function is triggered by a WP-Cron event to run in the background.
     */
    private function process_scan_batch(string $scan_type): void {
        $option_key = ($scan_type === 'manual') ? self::OPTION_MANUAL_SCAN_LAST_ID : self::OPTION_WEEKLY_SCAN_LAST_ID;
        $log_prefix = '[' . strtoupper($scan_type) . ' SCAN]';

        $last_processed_id = get_option($option_key);

        // If option is missing, scan is not running.
        if ($last_processed_id === false || !is_numeric($last_processed_id)) {
            return;
        }

        self::log("{$log_prefix} Processing batch starting after Job ID: {$last_processed_id}.");

        $duplicates_found_in_batch = 0;
        $args = [
            'post_type'      => 'job_listing',
            'post_status'    => ['publish', 'pending'], // Scan active and pending jobs
            'posts_per_page' => (int) $this->settings['adp_batch_size'],
            'orderby'        => 'ID',
            'order'          => 'ASC',
        ];

        // Use a custom filter to query posts with ID greater than the last processed one.
        $this->min_post_id_for_query = (int) $last_processed_id;
        add_filter('posts_where', [$this, 'filter_posts_by_id'], 10, 2);
        $jobs = new \WP_Query($args);
        remove_filter('posts_where', [$this, 'filter_posts_by_id'], 10);

        if (!$jobs->have_posts()) {
            self::log("--- {$log_prefix} Finished. No more jobs to scan. ---");
            delete_option($option_key);
            return;
        }

        while ($jobs->have_posts()) {
            $jobs->the_post();
            $post_id = get_the_ID();

            if ($this->expire_job_if_data_is_missing($post_id)) {
                continue;
            }

            $duplicate_id = $this->find_duplicate_job($post_id, ['publish', 'pending']);

            if ($duplicate_id) {
                $post_a = get_post($post_id);
                $post_b = get_post($duplicate_id);

                if (!$post_a || !$post_b) continue;

                $older_post = (strtotime($post_a->post_date_gmt) < strtotime($post_b->post_date_gmt)) ? $post_a : $post_b;
                $newer_post = ($older_post->ID === $post_a->ID) ? $post_b : $post_a;

                if ($older_post->post_status !== 'expired') {
                    self::log("{$log_prefix} Duplicate pair found. Expiring older job #{$older_post->ID} ('{$older_post->post_title}') as it matches newer job #{$newer_post->ID} ('{$newer_post->post_title}').");
                    wp_update_post(['ID' => $older_post->ID, 'post_status' => 'expired']);
                    $duplicates_found_in_batch++;
                }
            }
        }
        wp_reset_postdata();

        $last_post_in_batch = end($jobs->posts);
        $new_last_id = $last_post_in_batch->ID;
        update_option($option_key, $new_last_id);

        self::log("{$log_prefix} Batch complete. Last ID processed: {$new_last_id}. Found {$duplicates_found_in_batch} duplicates. Next batch scheduled.");
    }

    /**
     * The main worker function that processes scan batches.
     * This runs on a recurring schedule and dispatches tasks.
     */
    public function run_batch_processor(): void {
        $scans = [
            'manual' => self::TRANSIENT_MANUAL_LOCK,
            'weekly' => self::TRANSIENT_WEEKLY_LOCK,
        ];

        foreach ($scans as $scan_type => $lock_transient) {
            $option_key = ($scan_type === 'manual') ? self::OPTION_MANUAL_SCAN_LAST_ID : self::OPTION_WEEKLY_SCAN_LAST_ID;

            if (get_option($option_key) !== false) {
                if (get_transient($lock_transient)) {
                    self::log("[WORKER] " . ucfirst($scan_type) . " scan batch is already running. Skipping this cycle.");
                    return; // A scan is active and locked, so we stop.
                }
                // Set a lock that expires in just under the cron interval.
                set_transient($lock_transient, true, (int) $this->settings['adp_scan_interval'] - 10);

                $this->process_scan_batch($scan_type);

                delete_transient($lock_transient);
                return; // Only process one scan type per cron run to distribute load.
            }
        }
    }

    // --- HELPERS ---

    /**
     * Custom WP_Query filter to select posts with an ID greater than a specific value.
     * Used for robust, non-page-based batch processing.
     */
    public function filter_posts_by_id(string $where, \WP_Query $query): string {
        global $wpdb;
        if ($this->min_post_id_for_query > 0) {
            $where .= $wpdb->prepare(" AND {$wpdb->posts}.ID > %d", $this->min_post_id_for_query);
        }
        return $where;
    }

    public function add_custom_cron_interval(array $schedules): array {
        $interval = !empty($this->settings['adp_scan_interval']) ? (int) $this->settings['adp_scan_interval'] : 120;
        $schedules['adp_batch_interval'] = ['interval' => $interval, 'display' => sprintf('ADP Custom Interval (%d seconds)', $interval)];
        $schedules['adp_six_hours'] = ['interval' => 6 * HOUR_IN_SECONDS, 'display' => 'Every 6 Hours'];
        return $schedules;
    }

    public function schedule_periodic_cleanup(): void {
        // Clear the old hourly schedule if it exists, to avoid confusion.
        if ($timestamp = wp_next_scheduled('adp_hourly_cleanup_event')) {
            wp_unschedule_event($timestamp, 'adp_hourly_cleanup_event');
            self::log("[INIT] Removed old hourly cleanup cron event.");
        }

        if (!wp_next_scheduled(self::CRON_PERIODIC_CLEANUP)) {
            wp_schedule_event(time(), 'adp_six_hours', self::CRON_PERIODIC_CLEANUP);
            self::log("[INIT] Periodic (6-hour) cleanup cron event scheduled.");
        }
    }

    public function schedule_weekly_scan(): void {
        if (!wp_next_scheduled(self::CRON_WEEKLY_START)) {
            // Schedule to run weekly. The exact time will be whenever cron runs after a week has passed.
            wp_schedule_event(time(), 'weekly', self::CRON_WEEKLY_START);
            self::log("[INIT] Weekly full scan cron event scheduled.");
        }
    }

    public function schedule_batch_processor(): void {
        if (!wp_next_scheduled(self::CRON_BATCH_PROCESSOR)) {
            wp_schedule_event(time(), 'adp_batch_interval', self::CRON_BATCH_PROCESSOR);
            self::log("[INIT] Recurring batch processor event scheduled.");
        }
    }

    private static function get_log_path(): string {
        $upload_dir = wp_upload_dir();
        return $upload_dir['basedir'] . '/adp-plugin-log.log';
    }

    public static function log(string $message): void {
        $log_file = self::get_log_path();
        $max_lines = self::LOG_MAX_LINES;

        $log_dir = dirname($log_file);
        if (!is_dir($log_dir) && !wp_mkdir_p($log_dir)) {
            return; // Cannot create log directory.
        }
        if (!is_writable($log_dir)) {
            return; // Log directory not writable.
        }

        // To prevent race conditions and improve performance, we read, modify, and write in one locked operation.
        $lines = file_exists($log_file) ? file($log_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
        if ($lines === false) {
            $lines = []; // Handle file read error, start with an empty log.
        }

        $timestamp = current_time('mysql');
        $formatted_message = "[$timestamp] " . $message;
        $lines[] = $formatted_message;

        if (count($lines) > $max_lines) {
            $lines = array_slice($lines, -$max_lines);
        }

        // Add a final newline for clean file formatting.
        $content_to_write = implode("\n", $lines) . "\n";
        file_put_contents($log_file, $content_to_write, LOCK_EX);
    }
}

// Initialize the system.
ADP_Duplicate_Prevention_System::get_instance();