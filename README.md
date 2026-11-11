# Relay SMS gateway

A private Laravel 12 / Blade admin and JSON API for **one administrator, multiple Android gateways and one explicitly selected SIM per phone**. Android is a separate application: give its developer [the API contract](doc/ANDROID_API_INTEGRATION.md), [OpenAPI](doc/OPENAPI.yaml), and [Google AI Studio build prompt](doc/ANDROID_APP_BUILD_PROMPT.md).

Sending is disabled initially. There are no default admin credentials and no automated campaigns. Sent means Android's aggregate sent callback reports carrier acceptance; delivered requires a positive aggregate delivery callback.

## Multi-device upgrade (API 1.2)

The workspace now supports multiple phones, independent device names/pause/resume/revocation, and an optional sender in Compose. Choose **Any ready device** for a shared queue or select a phone to pin the message. A pinned message stays assigned when that phone is offline, paused, or its unstarted lease expires. Revoking a phone does not reroute its messages. Installation-wide caps and spacing are unchanged by adding phones.

The dashboard, device list, message list and message detail refresh automatically every five seconds. Use **Pause updates** or **Refresh now** as needed. Hidden tabs stop polling; failures back off and session expiry asks you to sign in. Filters and pagination remain in the URL, and compose/edit forms and revealed message content are not replaced.

For the existing Android project, use [the repository-specific AI Studio enhancement prompt](doc/ANDROID_APP_ENHANCEMENT_PROMPT.md) with the updated API contract and OpenAPI. The Android repository was inspected at the commit recorded in that prompt; it was not modified or built as part of the server upgrade.

### Upgrade an existing server

Back up the database and current application release, retain the production `.env`/APP_KEY, and deploy application code with the built `public/build` assets. The additive migration introduces `gateway_devices.paused_at` and `sms_messages.requested_device_id`; old messages and device credentials remain intact. No dependency change is required for this upgrade.

To avoid serving new code before its columns exist, use a short maintenance window:

```sh
php artisan down
# Upload the new app/, routes/, resources/, database/migrations/, doc/ and public/build/.
# Do not overwrite .env, storage/, public/index.php or web-server-specific settings.
php artisan migrate --force
php artisan optimize:clear
php artisan optimize
php artisan queue:restart
php artisan up
```

Keep old hashed build assets until in-progress browser sessions have refreshed. If deployment fails before the migration, restore the previous code before bringing the app back up. If it fails after migration, the previous release can run with the additional nullable columns; prefer rolling back code, not dropping columns containing routing intent. Do not run `migrate:fresh` on production.

After deployment, sign in and verify the device list, existing phone heartbeat, optional sender selector, and live status updates. Test real SMS only with an approved recipient and explicit operator intent. Existing phone API routes are unchanged; the Android enhancement adds clearer pause/error/diagnostic handling. The API 1.2 release was deployed on 11 November 2026; see [the deployment record](doc/DEPLOYMENT_2026_11_11.md). Planned work is tracked in [the future enhancement roadmap](doc/FUTURE_ENHANCEMENTS.md).

## Install

Requirements: PHP 8.2+ (tested 8.3), Composer, Node 22+ (tested 24), MySQL 8+ (tested 8.4.13), PHP PDO MySQL, mbstring, intl, openssl, DOM/XML, curl, fileinfo and zip. Production web root must be **admin/public**, never the repository root.

```sh
cd admin
composer install
cp .env.example .env
php artisan key:generate
# Create a dedicated MySQL database and user; configure DB_* and HTTPS APP_URL in .env.
php artisan migrate --force
php artisan gateway:install-admin --email=you@example.com
npm ci
npm run build
```

The installer prompts for a password without echo and refuses a second administrator. Use a unique password with at least 12 characters, mixed case, number and symbol. Never put a password in command-line arguments or commit `.env`. On PowerShell use `Copy-Item .env.example .env` instead of `cp` if desired. The default seeder creates no users.

For local development only set APP_ENV=local, APP_URL=http://127.0.0.1:8000, SESSION_SECURE_COOKIE=false. Keep APP_DEBUG=false outside isolated development. Run `php artisan serve --host=127.0.0.1 --port=8000`; use `npm run dev` when editing assets. The Android phone needs a reachable HTTPS origin, not the computer's loopback address. Do not expose the development server publicly.

### This workspace's verification runtime

An isolated MySQL 8.4.13 instance was created under the repository's ignored `.runtime/` directory, bound to 127.0.0.1:3307; `sms_gateway_test` is disposable. The ignored `admin/.env` is operator-managed and must not be assumed to target this isolated instance. Set explicit test connection overrides before MySQL tests or concurrency checks. Existing MariaDB on port 3306 was not used for these checks. The installer above is for new installations only.

The local MySQL process is not a Windows service and must be restarted after reboot. From the repository root in PowerShell:

```powershell
Start-Process -FilePath "$PWD/.runtime/mysql/mysql-8.4.13-winx64/bin/mysqld.exe" -ArgumentList '--no-defaults',"--basedir=$PWD/.runtime/mysql/mysql-8.4.13-winx64","--datadir=$PWD/.runtime/mysql-data",'--bind-address=127.0.0.1','--port=3307','--mysqlx=0',"--log-error=$PWD/.runtime/mysql-error.log" -WindowStyle Hidden
```

This runtime is for local verification, not a managed production database. Its root credential is in ignored `.runtime/mysql-root.json`; do not distribute that directory or serve it over HTTP.

## Worker, scheduler and production

```sh
php artisan queue:work database --queue=default --tries=3 --timeout=60
php artisan schedule:work
```

Run both under a process supervisor/service with restart and health monitoring. On Unix production, use a once-per-minute cron entry for `php artisan schedule:run` instead of schedule:work. Maintenance reconciles leases and callback timeouts every minute. Content retention runs daily through the database queue; the worker does **not** transmit SMS. Queue retries apply only to safe content pruning. Android polls the dedicated SMS job table.

Use HTTPS with a valid certificate, APP_ENV=production, APP_DEBUG=false and SESSION_SECURE_COOKIE=true. HTTP is rejected in production. If TLS terminates at a reverse proxy, explicitly configure Laravel trusted proxies for the actual proxy addresses in `bootstrap/app.php`; never blindly trust arbitrary forwarded headers. Confirm generated pairing QR has the public HTTPS APP_URL. Configure database backups, encrypted disks and restricted database/network access. Back up APP_KEY securely: encrypted message/consent content is unrecoverable without it; do not casually rotate it.

Before release run `php artisan optimize` and restart workers with `php artisan queue:restart`. Exclude tokens, body content and request/response bodies from reverse-proxy logs, APM and crash reporting. The application exception reporter records only exception class, file basename and line. `/up` is a basic framework health endpoint; monitor database, queue and scheduler separately.

## Admin workflow

1. Sign in, review settings, document compliance confirmation, choose allowed countries and lower caps as required. Enabling is an operator decision; no test script enables the live installation.
2. Devices → Pair another device. Scan from the Android app within five minutes. Code/QR is shown only in the authenticated response, not retained in session or logs. Revoke that phone before re-pairing the same app installation; this rotates credentials by replacing the device identity.
3. On Android explicitly select SIM, grant permitted permissions and start gateway operation. Heartbeats make the dashboard online for 90 seconds. The poll requires readiness and a SIM label.
4. Compose one E.164 recipient with body and consent/transactional reference. A UUID idempotency key is generated; preserve it across retries. Review the segment estimate.
5. Track queued → leased → sending → sent → optionally delivered. Failed is based on an authoritative sent failure callback. Unknown requires manual reconciliation; never assume it was not sent. If a new send is justified, compose explicitly with a new key.
6. Enter opt-outs manually in the suppression screen. This MVP does not read incoming SMS or auto-process STOP. Suppression immediately blocks queued/unstarted work, but cannot recall an already acknowledged send.

Countries currently supported: IN, GB, AU, DE, FR, SG. This is syntax/calling-code validation, not number existence validation. Shared calling-code disambiguation is intentionally omitted. Limits count starts across the installation, even after re-pairing: at most 30/day (UTC), at least 60 seconds apart. These are not promises that the operator permits that volume.

## API quick start

Use your own HTTPS host. Keep credentials in environment variables for these examples; do not paste them into shared logs. Shell examples use POSIX quoting; on Windows prefer PowerShell `Invoke-RestMethod` with object-to-JSON bodies or `curl.exe --data-binary @request.json`.

```sh
curl -X POST "$BASE/api/v1/devices/pair" \
  -H 'Content-Type: application/json' \
  --data '{"pairing_code":"12345678","device_name":"Office phone","installation_id":"d3d30a76-f58c-4e25-a44a-7f3d31c887ee","app_version":"1.0.0","android_version":"15"}'
# 201: {"device_id":"uuid","device_token":"returned-once","token_type":"Bearer","server_time":"UTC timestamp","config":{"poll_interval_seconds":15,"heartbeat_interval_seconds":30}}

curl -X POST "$BASE/api/v1/device/heartbeat" \
  -H "Authorization: Bearer $DEVICE_TOKEN" -H 'Content-Type: application/json' \
  --data '{"device_id":"YOUR_DEVICE_UUID","app_version":"1.0.0","android_version":"15","battery_pct":80,"sms_permission_granted":true,"gateway_active":true,"sim_label":"SIM 1","network_type":"wifi"}'

curl "$BASE/api/v1/device/jobs/next" -H "Authorization: Bearer $DEVICE_TOKEN"
# 200: {"server_time":"UTC timestamp","job":null,"retry_after_seconds":15}

curl -X POST "$BASE/api/v1/device/jobs/$JOB_ID/start" \
  -H "Authorization: Bearer $DEVICE_TOKEN" -H 'Content-Type: application/json' \
  --data-binary @start-event.json
# start-event.json: {"lease_id":"LEASE_UUID","event_id":"STABLE_EVENT_UUID","occurred_at":"2026-11-11T06:30:05Z"}
# 200: {"job_id":"uuid","status":"sending","accepted":true}

curl -X POST "$BASE/api/v1/device/jobs/$JOB_ID/events" \
  -H "Authorization: Bearer $DEVICE_TOKEN" -H 'Content-Type: application/json' \
  --data-binary @sent-event.json
# sent-event.json: {"lease_id":"LEASE_UUID","event_id":"ANOTHER_STABLE_UUID","occurred_at":"2026-11-11T06:30:08Z","event_type":"sms_sent","result_code":"RESULT_OK","metadata":{"parts_total":1}}
# 200: {"job_id":"uuid","status":"sent","event_accepted":true}

curl "$BASE/api/v1/device/jobs/$JOB_ID" -H "Authorization: Bearer $DEVICE_TOKEN"
```

Admin API: `POST /api/v1/admin/messages` requires your logged-in Laravel session cookie, `X-CSRF-TOKEN` from the authenticated page's meta tag, and UUID `Idempotency-Key`. Payload: `{"destination_e164":"+919876543210","body":"Requested update","consent_reference":"record-123"}`. Example response: `201 {"id":"uuid","status":"queued","created_at":"UTC timestamp"}`. Device tokens cannot call it. Do not create an unscoped API token to bypass this separation.

## Verification commands

```sh
php artisan test
php vendor/bin/pint --test
npm run build
php tools/generate-openapi.php --check
node tools/validate-openapi.mjs
```

Default tests use in-memory SQLite and fake SMS; no phone messages are sent. For real row-lock verification provision a **disposable** MySQL database ending in `_test` and set DB_CONNECTION=mysql and DB_DATABASE to it before running tests. The following script **recreates that test database's tables**, refuses non-test names, and spawns six independent HTTP-kernel workers:

```powershell
$env:DB_CONNECTION='mysql'
$env:DB_DATABASE='sms_gateway_test'
php artisan test
php tools/verify-concurrency.php --reset-test-database
Remove-Item Env:DB_CONNECTION, Env:DB_DATABASE
```

Regenerate OpenAPI with `php tools/generate-openapi.php` whenever its generator changes; update the Markdown contract in the same change. The mock lifecycle lives in `tests/Feature/GatewayTest.php`. See [manual test record](doc/MANUAL_TEST_RESULTS.md) and [checklist](doc/IMPLEMENTATION_CHECKLIST.md).

## Privacy, troubleshooting and limitations

- Default retention removes terminal message body, destination and consent reference after 30 days; configure 1–365 days. Active jobs remain until terminal. Minimal immutable event records, idempotency tombstones, audits and opt-out records remain; define any additional legal retention/deletion process separately. Retain source consent evidence in your own system.
- Poll returns no job: inspect sending enabled, recent heartbeat, permissions, active flag, SIM label, suppression/country policy, another active lease, UTC cap and minimum spacing.
- Stale lease: do not send. Reconcile; persist new lease only from a fresh poll. Start must be acknowledged before invoking SmsManager.
- 409 INVALID_TRANSITION after timeout: keep phone evidence and review; do not fabricate success or resend. An exact already-accepted event can still be retried safely.
- 403 DEVICE_REVOKED: stop operations and re-pair only through the admin. A send already handed to the phone cannot be recalled.
- API timeout after send: retry only the persisted event report. Process death around start/invocation is ambiguous, even if the server replays a successful start acknowledgment.
- Encrypted-content errors: restore the correct APP_KEY; do not replace it as a troubleshooting shortcut.
- MySQL unavailable locally: ensure the isolated instance is running on 3307 or configure your own supported MySQL.
- Physical delivery, OEM background reliability, permissions, Play distribution and legal compliance are not established by backend tests. Android must be built/tested separately. No automatic ambiguous retries, multi-tenant SaaS, campaign bulk send, contact scraping, DLT provider integration, delivery guarantee or exactly-once physical transmission guarantee is offered.

In India, have the operator validate applicable carrier terms and TRAI/DLT obligations before commercial/automated messaging. Consumer SIM plans are not assumed to permit this use. Use permitted enterprise/internal distribution with appropriate review; do not assume Google Play approval. These are release prerequisites from the project plan, not a server certification of compliance.

