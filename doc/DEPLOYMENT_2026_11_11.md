# Production deployment — API 1.2

Date: 11 November 2026. Site: https://gateway.techtigers.in. Deployment was explicitly requested by the operator and performed over SSH.

## Applied changes

- Uploaded the changed application files, Blade views, JavaScript/CSS sources, built assets, routes, migration, tests/tools and handoff documentation. The initial release contained 47 changed/new files; this deployment record and README updates were added afterwards.
- Ran `2026_11_11_100000_add_multi_device_routing` successfully as migration batch 2. Existing migrations remained batch 1.
- Added nullable `gateway_devices.paused_at` and `sms_messages.requested_device_id`, with the routing index and foreign key.
- Rebuilt Laravel configuration, route and view caches, signalled queue restart and returned the application from maintenance mode.
- Preserved `.env`, `APP_KEY`, host-specific `public/index.php`, existing settings, paired device credentials and old hashed assets. No dependency installation was needed; the Composer lock matched production.
- Installed per-minute scheduler and bounded database queue-worker cron jobs with separate non-overlapping `flock` locks. No previous cron jobs or running Artisan workers were found. The worker processes maintenance/retention jobs; Android phones remain responsible for physical SMS sends.

## Backups and release artifacts

Private directory: `/home/techtige/gateway-releases/20261111-api12`, outside the web root, mode 0700.

| File | Purpose |
|---|---|
| `application-before.tar.gz` | Previous application including private configuration/storage, excluding vendor, node_modules, Git and editor settings |
| `database.sql.gz` | Consistent pre-migration database dump; compressed integrity check passed |
| `rollback-files.tar.gz` | Previous versions of existing files overwritten by the initial release |
| `changes.tar.gz` | Initial changed-file payload |
| `manifest.json` | SHA-256 manifest of release source/assets/docs |
| `archive-checksums.txt` | Backup and payload SHA-256 checksums |
| `before.json` | Private fingerprints used to verify protected state preservation |
| `crontab-before.txt` / `crontab-after.txt` | Cron configuration before/after installation |

Backups contain confidential configuration and data. They are access-restricted server-side archives, not encrypted off-site backups. Off-site encrypted backup and restore drills remain roadmap work. Retain these archives until an operator-controlled retention policy is established.

## Verification

- Migration status confirmed batch 2 applied.
- Deployed source/asset hashes matched the manifest.
- Environment, hosting entry point, gateway settings and device credential fingerprints matched the pre-deployment values.
- Dashboard, devices, messages and compose views rendered using the existing administrator in an isolated CLI authentication context. Live dashboard/device/message fragments rendered successfully. No persistent login session or new administrator was created.
- The first CLI rendering probe lacked the error bag normally supplied by web middleware; the probe was corrected and rerun successfully. This was a verification-harness issue, not a web request failure.
- Public HTTPS `/up` and `/login` returned 200; unauthenticated JSON requests to `/messages?live=1` returned 401.
- The public JavaScript and CSS returned successfully and their downloaded SHA-256 hashes matched the local build. An initial static-asset 403 caused by restrictive extraction permissions was corrected; application files/directories use 0644/0755 while private backup archives remain 0600.
- Cron was observed running `gateway:maintain` successfully. The bounded queue worker ran with no queued work and no error output.
- Prior local validation: 35 tests / 457 assertions on both SQLite and isolated MySQL, concurrent shared/pinned claims, asset build, OpenAPI validation and desktop/mobile browser checks.
- Two devices and five messages existed at preflight. No device had a heartbeat within the previous 90 seconds during verification. Physical-phone reconnection and real sending were not demonstrated by this deployment. No SMS was created or transmitted as a deployment test.
- Android source/APK was not changed; its implementation remains a separate task using the enhancement prompt.

## Runtime operations

Cron runs `/usr/local/bin/php artisan schedule:run` every minute and a bounded `queue:work database --queue=default --stop-when-empty --max-time=50 --tries=3 --timeout=45` worker every minute. Separate locks prevent overlapping instances. Logs are `/home/techtige/gateway-releases/scheduler.log` and `queue.log`; add rotation/retention as part of the operations roadmap.

For normal use, sign in, refresh the page to load the new assets, open Devices, and start gateway operation on the phones. Confirm fresh heartbeats before investigating a queued message. Existing sending configuration and shared quotas were not changed.

## Code rollback if needed

From `/home/techtige/gateway.techtigers.in`, enter maintenance mode, extract the release's `rollback-files.tar.gz` into that directory, run `php artisan optimize:clear`, `php artisan optimize`, `php artisan queue:restart`, then `php artisan up`. Keep the additive columns; do not run `migrate:rollback` or restore the database as a routine code rollback, because newer messages/events could be lost. New unused files may remain on disk but the restored routes/manifest do not reference them.

The complete application backup is for reviewed recovery, not blind extraction over active storage. If reverting cron changes, compare the current crontab with both saved versions first so later operator edits are preserved.
