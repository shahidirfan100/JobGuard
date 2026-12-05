=== JobGuard – Duplicate Job Prevention ===
Contributors: shahid
Tags: jobs, duplicate, wpjobmanager, job-listings, prevention
Requires at least: 6.0
Tested up to: 7.0
Requires PHP: 7.4
Requires Plugins: wp-job-manager
Stable tag: 8.2.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Advanced duplicate job post detection and prevention system with intelligent matching, background processing, and comprehensive admin tools.

== Description ==

JobGuard is a professional WP Job Manager companion that identifies incomplete and duplicate job listings. It uses immediate required-field protection plus controlled background matching to keep job boards clean without aggressive full-site scans.

= Key Features =

* **Automatic Duplicate Detection** - Monitors new job posts in real-time
* **Intelligent Matching** - Uses title similarity, company name, and location matching
* **Background Processing** - All scans run in the background via WordPress cron
* **Flexible Scan Schedules** - Weekly recovery and disabled full audit by default, with independent frequency controls
* **Performance Optimized** - Configurable batch sizes and intervals
* **Comprehensive Logging** - Track all plugin activities in real-time
* **Translation Ready** - Fully internationalized

= How It Works =

The plugin identifies duplicate jobs by matching:

1. Company name (exact match)
2. Location (text or taxonomy)
3. Job title (configurable similarity threshold)

When duplicates are found, the older job is automatically expired, keeping your job board clean and up-to-date.

= Background Scanning =

* **Publish Guard** - Required fields checked immediately when a job is published
* **Draft Queue** - Duplicate checks processed in controlled background batches
* **Recovery Scan** - Weekly by default; configurable to 12 hours, daily, three days, weekly, or disabled
* **Full Integrity Audit** - Disabled by default; configurable to weekly, monthly, or disabled
* **Manual Scans** - On-demand full scanning

= Perfect For =

* WP Job Manager sites
* Job boards with high posting volume
* Sites receiving imported job feeds
* Recruiters managing multiple listings

== Installation ==

1. Upload the plugin files to `/wp-content/plugins/duplicate-job-prevention`
2. Activate the plugin through the 'Plugins' screen in WordPress
3. Go to JobGuard to configure protection and scan schedules
4. Optionally, run a manual scan of existing jobs

== Frequently Asked Questions ==

= Does this work with WP Job Manager? =

Yes! The plugin is designed specifically for WP Job Manager and any plugin using the 'job_listing' post type.

= Will it slow down my site? =

Required-field validation is a small immediate check when a job is published. Expensive duplicate comparisons and full scans run in bounded WordPress cron batches. You can configure batch sizes and intervals to match your server capabilities.

= What happens to duplicate jobs? =

The older job in a duplicate pair is automatically set to 'expired' status. It's not deleted, so you can restore it if needed.

= Can I customize the similarity threshold? =

Yes! Go to JobGuard > Settings to adjust the title similarity percentage (50-100%, default 95%).

= Does it work with job imports? =

Yes. Required fields are checked immediately when an imported job reaches published status. Duplicate matching is queued in the background to avoid making import requests expensive.

= What if I need to re-scan all jobs? =

Use the Manual Scan feature at JobGuard > Manual Scan. The scan runs in the background and you can monitor progress in the Activity Log.

== Screenshots ==

1. Manual Scan page - Start background scans and monitor progress
2. Settings page - Configure similarity thresholds and performance options
3. Activity Log - Real-time view of all plugin activities

== Changelog ==

= 8.2.2 =
* Changed new-install defaults to 95% similarity, 20 jobs per batch, a 120-second queue worker, weekly recovery, disabled full audits, and oldest-first processing.
* Centralized fallback settings so activation, runtime processing, sanitization, and the admin interface use the same defaults.
* Preserved all existing administrator-saved settings during activation and upgrades.

= 8.2.1 =
* Fixed the JobGuard sidebar logo expanding and overlapping other wp-admin menu items.
* Added a dedicated, simplified 20×20 admin-menu SVG with intrinsic dimensions.
* Removed the sidebar icon's dependency on JobGuard page-specific CSS.

= 8.2.0 =
* Rebranded the admin experience as JobGuard with a lightweight vector shield-and-check logo.
* Replaced the fixed six-hour recovery scan with selectable 12-hour, daily, three-day, weekly, or disabled schedules.
* Changed the recommended recovery default to once daily.
* Added an independent weekly, 30-day, or disabled schedule for full historical audits, defaulting to every 30 days.
* Automatically clears and safely recreates cron events when schedule settings change or the plugin upgrades.
* Added next recovery and full-audit times to the operational dashboard.
* Refined brand colors, responsive layouts, focus states, settings descriptions, and menu identity.

= 8.1.0 =
* Fixed incomplete jobs sometimes remaining published after import, bulk, scheduled, REST, or programmatic status changes.
* Added an immediate publish guard for missing title, company, or specific location.
* Added published jobs to the background duplicate-check queue while keeping expensive matching outside the publishing request.
* Fixed missed duplicate candidates caused by normalized values being used in exact database comparisons.
* Made the 95% title threshold inclusive and capped candidate collection.
* Limited configurable scan batches to 50 jobs, capped duplicate candidates, and corrected the six-hour recovery scan to target published jobs only.
* Ensured a pending or draft duplicate can never displace an already-published job.
* Prevented draft-queue data loss during concurrent saves and added error handling for failed status updates.
* Reduced cron scheduling checks and moved the capped activity log to a non-autoloaded WordPress option.
* Added dependency reporting and a responsive operational dashboard.
* Removed development-only repository data from the distributable package.

= 8.0.8 =
* Added configurable ascending or descending order for manual and weekly scans.
* Increased the maximum background scan batch size from 100 to 500.
* Improved handling of job region taxonomy data, including WP Job Manager's "Anywhere" value.
* Added cleanup for scan-order state during uninstall and completed scans.

= 8.0.2 =
* Fix: Resolved fatal error caused by `wp_get_post_terms` returning WP_Error when checking locations.
* Fix: Corrected logic for missing titles by checking raw post properties instead of `get_the_title()`.
* Fix: Handled WP Job Manager's default 'Anywhere' region taxonomy assignment to properly detect missing locations.

= 8.0.1 =
* Fix: Corrected mismatched text domain issues across the plugin files.

= 8.0.0 =
* Complete rewrite following WordPress plugin standards (2025-2026)
* Modular, object-oriented architecture with proper namespacing
* Enhanced security with proper sanitization, escaping, and nonce verification
* Improved performance with optimized queries and caching
* Full internationalization support with translation-ready strings
* Separated admin templates for better maintainability
* Comprehensive inline documentation
* Modern WordPress coding standards compliance
* Added proper activation/deactivation hooks
* Added uninstall.php for clean plugin removal

= 7.5 =
* Single-file implementation
* Basic duplicate detection
* Manual and automated scanning
* Admin interface and logging

== Upgrade Notice ==

= 8.2.2 =
Uses the lower-impact schedule shown in JobGuard settings for new or previously unset values without overwriting administrator choices.

= 8.2.1 =
Fixes the JobGuard logo size and alignment throughout the WordPress admin sidebar.

= 8.2.0 =
Replaces aggressive six-hour recovery scanning with daily recovery and monthly full audits, both independently configurable.

= 8.1.0 =
Prevents incomplete job listings from remaining published and hardens background processing for production use.

= 8.0.8 =
Adds safer background scan ordering, improved location handling, and cleanup for scan state. Existing settings and job data are preserved.

== Technical Details ==

= Requirements =

* WordPress 6.0 or higher
* PHP 7.4 or higher
* WP Job Manager or compatible job plugin

= Hooks & Filters =

The plugin provides the following hooks:

**Actions:**
* `save_post_job_listing` - Monitors new job posts
* `adp_process_draft_queue_event` - Processes draft queue
* `adp_periodic_cleanup_event` - Periodic cleanup scan
* `adp_weekly_scan_start_event` - Weekly full scan
* `adp_batch_processor_event` - Background batch processing

= Database =

The plugin uses WordPress options and post meta:

**Options:**
* `adp_settings` - Plugin configuration
* `adp_draft_check_queue` - Draft processing queue
* `adp_manual_scan_last_id` - Manual scan progress
* `adp_weekly_scan_last_id` - Weekly scan progress

**Post Meta:**
* `_adp_is_confirmed_duplicate` - Duplicate flag
* `_adp_published_job_checked` - Periodic scan flag

All data is automatically cleaned up when the plugin is uninstalled.

== Privacy & Data ==

This plugin does not:
* Collect or transmit any user data
* Set any cookies
* Make external API calls
* Track users in any way

All processing happens locally on your WordPress installation.

== Support ==

For support, bug reports, or feature requests, please contact the plugin author.

== License ==

This plugin is licensed under the GPL v2 or later.

Copyright (C) 2026 Shahid

This program is free software: you can redistribute it and/or modify it under the terms of the GNU General Public License as published by the Free Software Foundation, either version 2 of the License, or (at your option) any later version.

This program is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License for more details.
