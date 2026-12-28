# JobGuard roadmap

## WordPress.org priorities for 12 December 2026

GitHub readme stable tag **8.2.5**. A matching WordPress.org page could not be verified. Confirm the approved slug and contributor account before publishing or recording install counts.

A board receiving the same vacancy from two feeds needs to distinguish a repost from a second opening. Explain which listing stays published and why the other expires.

### Alternatives a user might consider

| Directory listing | Documented workflow | Active installs |
| --- | --- | --- |
| [Listing](https://wordpress.org/plugins/delete-duplicate-posts/) | Delete Duplicate Posts removes duplicate posts and associated metadata. | 10,000+ |
| [Listing](https://wordpress.org/plugins/wp-all-import/) | WP All Import maps incoming records. A stable identifier is the first choice for repeat imports. | 100,000+ |

These are published descriptions and rounded install bands observed on the review date. They do not measure search position or comparative performance.

### Next two decisions

1. **First release check** — Replay two overlapping imports plus a worker. Reconcile every queued ID and require zero lost drafts before increasing throughput.
2. **Next milestone** — Show the retained listing and evidence in a read-only preview. Test 30,000 jobs, including one employer with over 200 candidates. Count missed matches and false expiries separately.

### Listing experiment

- **Proposed short description** — Find duplicate WP Job Manager listings across imports by checking company, location and title in background batches.
- **First screenshot** — Use a fictional employer with two cities and one exact duplicate. Show the expiry log and the two surviving jobs.
- **FAQ to answer** — Why did the same job in a second city stay published?

After the listing is verified, record the first 20 WordPress.org results for “Find duplicate WP Job Manager jobs” in the same locale each week for eight weeks. Record absence as outside the first 20. Keep the slug fixed. Compare four weeks before and after the description change, log release dates and track the public install band. Treat 10+ active installs as a planning target, not a prediction. If visibility improves without a band change, observe five first-time users attempting the pictured task before adding features.

## 8.2.2: make imports safe and keep work off public requests

- Drafts and pending listings are checked in cron, not in the save request. If a listing was published before its draft check ran, leave it alone and let the published-listing scan handle it. An import can add fields after WordPress finishes the post insert.
- Check at most 50 listings per batch and collect at most 200 candidates per matching route. Keep full historical audits off by default. Saved administrator choices still win.
- Keep matching and expiry local. Expiry changes status; it does not delete listings or change WP Job Manager's ordinary expiry schedule.

## 8.2.3: document the actual scan behavior

- Make clear in wp-admin that draft checks run in the background and that recovery covers one batch per run.
- Test the same install ZIP that users download, including the draft batch limit, saved settings and wp-admin access.
- Capture directory screenshots from a disposable install, not from production job data.

## 8.2.4: rebrand without a second install

- Keep the existing WordPress slug, entry point, namespace, and saved data keys. Verify a replacement install against the 8.0.8 source with saved settings, scan state, jobs, and the old file-based log.

## 8.2.5: consistent dashboard and directory brand

- Use the same shield and indigo/ivory palette across wp-admin and the directory media. Keep buttons, notices, and keyboard focus consistent across all three screens.
- Verify at desktop and phone widths on a clean WordPress install. Retain the plugin update identifier to avoid a second installation.

## Similar tools

- [WP All Import unique identifiers](https://www.wpallimport.com/documentation/define-unique-identifier-correctly/) update the same imported post on a rerun when a feed has a stable ID. Use that before fuzzy matching. JobGuard can compare listings across feeds that lack a shared ID.
- [WP Job Manager's job dashboard](https://wpjobmanager.com/document/getting-started/the-job-dashboard/) lets employers duplicate a listing on purpose. That is not a duplicate detector. JobGuard should distinguish a real duplicate from a legitimate repost rather than relying on title similarity alone.

## Next work

1. Profile a sanitized 30,000+ listing dataset on MariaDB with and without Redis. Compare query count, SQL time, and peak PHP memory for the same 20-listing batch. Track false positives with separate same-title jobs and region-only locations. Do not enable aggressive cleanup based on small test fixtures.
2. Add a preview that shows the proposed survivor, matching fields, and expiry reason before a historical audit writes anything. Include a rollback checklist; simply downgrading the plugin does not restore listings already expired.
3. Replace the shared draft option with a queue that has atomic enqueue/ack and bounded retries. The current option can still lose an update when two requests write concurrently. Test two imports and a cron worker against the same database before shipping.
4. Revisit the 200-candidate ceiling using indexed identity fields on high-volume employers. The present ceiling can miss a match outside that window. Improve coverage without restoring an unbounded query. Weekly recovery is a limited safety net, not a substitute for importing drafts.

## Browser quality gate (candidate, December 2026)

- Require the existing JobGuard workflow to pass Chrome on minimum WordPress 6.0/PHP 7.4/WP Job Manager 1.38 and current WordPress/PHP 8.4; preserve package, upgrade, duplicate/import, bounded-batch and latest WordPress Plugin Check tests.
- Test three admin screens at 320, 390, 768, 1024 and 1440 CSS pixels; confirm settings saved through the admin form survive reload, and the subscriber receives an intentional 403. Verify no admin CSS on the frontend.
- Fail on horizontal overflow, serious/critical WCAG findings, uncaught JavaScript/console errors and DevTools network failures/HTTP 4xx or 5xx. Collect fixture screenshots, trace, diagnostic JSON, warnings, navigation timing and PHP logs. Associate all six settings labels with native field IDs.
