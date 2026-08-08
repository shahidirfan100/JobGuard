# Duplicate Job Prevention

A professional WordPress plugin that automatically detects and prevents duplicate job postings using advanced similarity algorithms and background processing.

## Description

Duplicate Job Prevention is an advanced WordPress plugin designed to automatically identify and expire duplicate job listings. It uses intelligent title similarity detection, company matching, and location verification to ensure your job board remains clean and duplicate-free.

## Features

- **Automatic Duplicate Detection**: Automatically checks new job posts as they're created
- **Background Processing**: All scanning happens in the background to avoid performance issues
- **Smart Matching Algorithm**: Uses Levenshtein distance algorithm for intelligent title similarity matching
- **Multiple Scan Types**:
  - Real-time draft queue processing
  - Periodic 6-hour cleanup scans
  - Weekly full database scans
  - Manual on-demand scans
- **Comprehensive Admin Interface**:
  - Manual scan control panel
  - Configurable settings
  - Real-time activity logging
- **Performance Optimized**: Batch processing with configurable intervals and sizes
- **Translation Ready**: Fully internationalized and ready for translation

## Requirements

- WordPress 6.0 or higher
- PHP 7.4 or higher
- WP Job Manager plugin (uses 'job_listing' post type)

## Installation

1. Upload the `duplicate-job-prevention` folder to the `/wp-content/plugins/` directory
2. Activate the plugin through the 'Plugins' menu in WordPress
3. Navigate to **Duplicate Jobs** in the WordPress admin menu to configure settings

## Configuration

### Settings

Access plugin settings at **Duplicate Jobs > Settings**:

- **Title Similarity (%)**: Minimum similarity percentage for titles to be considered duplicates (50-100%, default: 95%)
- **Scan Batch Size**: Number of jobs to process in each background batch (5-500, default: 50)
- **Scan Interval (seconds)**: How often the background processor runs (60-3600 seconds, default: 120)

### Maintenance Tools

- **Reset Periodic Scan Flags**: Force the periodic scan to re-check all published jobs

## Usage

### Automatic Operation

Once activated, the plugin automatically:
1. Monitors new job posts as they're created
2. Queues draft jobs for background checking
3. Runs periodic scans every 6 hours
4. Executes a full weekly scan of all jobs

### Manual Scan

To manually scan all existing jobs:
1. Go to **Duplicate Jobs > Manual Scan**
2. Click **Start Background Scan**
3. Monitor progress in the **Activity Log**

### Activity Log

View all plugin actions at **Duplicate Jobs > Activity Log**:
- Real-time logging of all duplicate detection activities
- Background scan progress updates
- Manual action confirmations

## How It Works

### Detection Algorithm

The plugin identifies duplicates by matching:
1. **Company Name**: Exact match required
2. **Location**: Text location OR region taxonomy match
3. **Job Title**: Similarity threshold (configurable, default 95%)

### What Gets Expired

When duplicates are found:
- The **older** job post is automatically expired
- The newer job post remains active
- Jobs with missing critical data (title, company, location) are automatically expired

### Background Processing

The plugin uses WordPress cron to process jobs in the background:
- **Draft Queue**: Processes new jobs within seconds of creation
- **Periodic Cleanup**: Runs every 6 hours to catch recently published jobs
- **Weekly Scan**: Complete database scan once per week
- **Manual Scan**: On-demand full scan initiated by admin

## Development

### Directory Structure

```
duplicate-job-prevention/
├── duplicate-job-prevention.php  # Main plugin file
├── uninstall.php                 # Cleanup on uninstall
├── README.md                     # This file
├── /assets/
│   ├── /css/
│   │   └── admin.css
│   └── /js/
│       └── admin.js
├── /includes/
│   ├── class-main.php            # Core plugin class
│   ├── class-activator.php       # Activation logic
│   ├── class-deactivator.php     # Deactivation logic
│   ├── /admin/
│   │   ├── class-admin.php       # Admin interface
│   │   └── class-settings.php    # Settings management
│   ├── /core/
│   │   ├── class-duplicate-checker.php  # Duplicate detection logic
│   │   └── class-logger.php             # Logging functionality
│   └── /cron/
│       └── class-cron-manager.php       # Background processing
├── /languages/
│   └── duplicate-job-prevention.pot
└── /templates/
    └── /admin/
        ├── manual-scan.php
        ├── settings.php
        └── activity-log.php
```

### Hooks and Filters

The plugin uses standard WordPress hooks and provides the following:

**Actions:**
- `save_post_job_listing` - Queues draft jobs for checking
- `adp_process_draft_queue_event` - Processes draft queue
- `adp_periodic_cleanup_event` - Runs periodic cleanup
- `adp_weekly_scan_start_event` - Starts weekly scan
- `adp_batch_processor_event` - Processes scan batches

## Frequently Asked Questions

### Does this work with any job board plugin?

Currently, it's designed for WP Job Manager and plugins using the `job_listing` post type. It can be adapted for other job board plugins.

### Will it affect my site's performance?

No. All scanning happens in the background using WordPress cron. The plugin uses batch processing to ensure smooth performance even with thousands of jobs.

### Can I undo expired jobs?

Yes. Jobs are set to 'expired' status, not deleted. You can manually change the status back if needed.

### What happens if I deactivate the plugin?

All scheduled background tasks will stop. Your data remains intact. Reactivating the plugin will resume operations.

## Support

For support, bug reports, or feature requests, please contact the plugin author.

## Changelog

### 8.0.0 (2026-02-12)
- Complete rewrite following WordPress plugin standards
- Modular, object-oriented architecture with proper namespacing
- Enhanced security with proper nonce verification and capability checks
- Improved performance with optimized database queries
- Full internationalization support
- Comprehensive PHPDoc documentation
- Modern WordPress coding standards compliance
- Separated concerns into logical classes and modules

### 7.5 (Previous)
- Single-file implementation
- Basic duplicate detection functionality

## License

This plugin is licensed under the GPL v2 or later.

## Credits

Developed by Shahid
