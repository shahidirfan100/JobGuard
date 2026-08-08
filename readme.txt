=== Duplicate Job Prevention ===
Contributors: shahid
Tags: jobs, duplicate, wpjobmanager, job-listings, prevention
Requires at least: 6.0
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 8.0.8
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Advanced duplicate job post detection and prevention system with intelligent matching, background processing, and comprehensive admin tools.

== Description ==

Duplicate Job Prevention is a professional WordPress plugin designed to automatically identify and expire duplicate job listings on your WordPress job board. It uses advanced similarity algorithms and background processing to keep your job listings clean without impacting site performance.

= Key Features =

* **Automatic Duplicate Detection** - Monitors new job posts in real-time
* **Intelligent Matching** - Uses title similarity, company name, and location matching
* **Background Processing** - All scans run in the background via WordPress cron
* **Multiple Scan Types** - Real-time, periodic (6-hour), weekly, and manual scans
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

* **Draft Queue** - New jobs checked within seconds
* **Periodic Cleanup** - Runs every 6 hours
* **Weekly Full Scan** - Complete database check
* **Manual Scans** - On-demand full scanning

= Perfect For =

* WP Job Manager sites
* Job boards with high posting volume
* Sites receiving imported job feeds
* Recruiters managing multiple listings

== Installation ==

1. Upload the plugin files to `/wp-content/plugins/duplicate-job-prevention`
2. Activate the plugin through the 'Plugins' screen in WordPress
3. Go to Duplicate Jobs menu to configure settings
4. Optionally, run a manual scan of existing jobs

== Frequently Asked Questions ==

= Does this work with WP Job Manager? =

Yes! The plugin is designed specifically for WP Job Manager and any plugin using the 'job_listing' post type.

= Will it slow down my site? =

No. All processing happens in the background using WordPress cron. You can configure batch sizes and intervals to match your server capabilities.

= What happens to duplicate jobs? =

The older job in a duplicate pair is automatically set to 'expired' status. It's not deleted, so you can restore it if needed.

= Can I customize the similarity threshold? =

Yes! Go to Duplicate Jobs > Settings to adjust the title similarity percentage (50-100%, default 95%).

= Does it work with job imports? =

Yes! The plugin automatically checks jobs as they're imported, preventing duplicates from being published.

= What if I need to re-scan all jobs? =

Use the Manual Scan feature at Duplicate Jobs > Manual Scan. The scan runs in the background and you can monitor progress in the Activity Log.

== Screenshots ==

1. Manual Scan page - Start background scans and monitor progress
2. Settings page - Configure similarity thresholds and performance options
3. Activity Log - Real-time view of all plugin activities

== Changelog ==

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

= 8.0.0 =
Major rewrite with improved architecture, security, and performance. Fully compatible with WordPress 6.0+ and follows modern development standards. Your settings and data will be preserved during the upgrade.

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
