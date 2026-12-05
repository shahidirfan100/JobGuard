# JobGuard

JobGuard checks drafts and pending WP Job Manager listings for missing fields and duplicates. It compares company and location first, then title similarity. Matching runs in background batches, not on public page requests.

## Install

1. Install and activate [WP Job Manager](https://wordpress.org/plugins/wp-job-manager/).
2. Download the named `JobGuard-<version>.zip` under [GitHub Releases](../../releases). Do not use GitHub's source archive.
3. In WordPress, go to **Plugins → Add New Plugin → Upload Plugin**. Upload the ZIP and activate JobGuard.
4. Open **JobGuard → Settings**. Test a normal import on staging before running a historical scan.

## Upgrade from Duplicate Job Prevention

Upload the ZIP and choose **Replace current with uploaded**. JobGuard uses the same WordPress plugin folder and entry file, so WordPress replaces the old code instead of adding a second plugin. Saved settings, queued checks, scan markers, and job records stay in place. The first administrator visit imports up to 100 lines from the old file-based log when available. The original file is left intact for rollback.

## How JobGuard handles listings

- **Draft queue:** Checks eligible drafts and pending listings against published listings. A matching draft expires; the published listing stays. A draft already published by the time the worker runs is skipped.
- **Recovery:** Checks a bounded batch of unmarked published listings. New installations default to weekly recovery, not a full historical scan.
- **Full scan:** Checks existing listings in batches. Automatic full audits are off by default. Use **JobGuard → Manual Scan** to start one.
- **Activity log:** Shows recent batch summaries, expiry decisions, and errors.

A new installation uses a 95% title threshold, 20 jobs per batch, and a 120-second full-scan worker interval. The settings screen accepts 5–50 jobs per batch and 60–3,600 seconds. Existing saved settings are kept. Actual timing depends on how the site runs WP-Cron.

JobGuard changes a listing's status to **Expired**; it does not delete the listing. It does not change WP Job Manager's ordinary expiry schedule. Direct-to-publish imports are not screened on save; use drafts when you want the draft queue to review imports.

## Development and release files

The WordPress update identifier remains `job-duplicate-check/job-duplicate-check.php` so this is an in-place upgrade. It is not the display name.

- [WordPress.org listing copy and changelog](readme.txt)
- [Roadmap and known limits](ROADMAP.md)
- [WordPress integration tests](tests/jobguard-smoke.php)

The install ZIP contains only files WordPress needs. Keep the separate directory media ZIP out of the plugin installation. Banners, icons, and screenshots belong in the top-level WordPress.org SVN `assets/` folder, alongside `trunk/`.

License: GPL-2.0-or-later.
