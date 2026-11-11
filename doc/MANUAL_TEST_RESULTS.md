# Verification record

## Multi-device update — API 1.2

Verified locally on 2026-11-11. The earlier MVP results below remain historical evidence.

- SQLite and isolated MySQL 8.4.13: **35 tests passed, 457 assertions** on each database.
- Concurrency: six simultaneous workers claim one shared job exactly once; workers across two phones claim each phone's pinned job exactly once.
- Formatting, production asset build, OpenAPI schema/reference validation and generated-contract freshness, Composer validation, and Blade compilation passed.
- Authenticated browser checks used disposable demo data with sending disabled: desktop and 390-pixel mobile device cards rendered without visible clipping.
- Automatic refresh updated a filtered message list after a status change while preserving the filter. The detail page updated its status and timeline while preserving expanded message content. Refresh pause persisted across page navigation; browser warnings/errors were empty.
- Screenshots: `screenshots/devices-desktop.png` and `screenshots/devices-mobile.png` show demo data, not the production fleet.
- Android repository inspected at commit `1b4fc0d2e6b6a115442a32228bb38d0f826bcfeb`; the tailored enhancement prompt is delivered separately. Android changes were not implemented or compiled in this update.
- This update was not deployed to production and sent no physical SMS. Run the README upgrade procedure and verify actual phones after deployment. Production credentials and `.env` were preserved; MySQL checks used only the isolated test database on port 3307.

Date: 2026-11-11 (Asia/Calcutta). Backend work performed on Windows with PHP 8.3.33, Node 24.16.0, Laravel 12.72.0 and a dedicated MySQL 8.4.13 instance on loopback port 3307. Existing MariaDB on 3306 was not used as evidence for MySQL 8 compatibility.

## Automated evidence

| Check | Result |
|---|---|
| `php artisan migrate --force` on new MySQL 8.4.13 database | Passed; all four migrations |
| `php artisan test --compact`, in-memory SQLite | 26 tests passed; 377 assertions |
| Same feature suite on isolated MySQL test database | 26 tests passed; 377 assertions |
| `php tools/verify-concurrency.php --reset-test-database` | Passed; six independent simultaneous HTTP-kernel polls, exactly one leased job, five empty responses |
| Mock Android pair/heartbeat/claim/start/sent/delivered | Passed in feature suite; no physical SMS transmitted |
| Duplicate/conflicting events, stale leases, revoked devices, invalid ordering | Passed in feature suite |
| Started-job timeout | Unknown after ten minutes; never requeued |
| Sending disabled, consent, suppression, country policy, daily cap, spacing | Passed in feature suite |
| Admin auth, CSRF, non-admin rejection, all Blade views, QR rendering | Passed in feature suite |
| Content encryption, exception-log redaction, retention and body whitespace | Passed in feature suite |
| `npm run build` | Passed |
| `php vendor/bin/pint --test` | Passed |
| `php tools/generate-openapi.php --check` and OpenAPI schema/reference validation | Passed |
| `composer validate --strict` | Passed |
| Blade view compilation | Passed |
| Scheduler registration, empty database worker and maintenance command | Passed |
| OpenAPI route coverage | Passed in feature suite |

## Browser observation

Opened the actual local server at `http://127.0.0.1:8000`: it redirected to `/login`. The sign-in view rendered its labels, inputs, brand, button and mobile-width layout without visible clipping. Authenticated admin pages are covered by server-rendering tests. A full interactive desktop/mobile admin workflow remains a useful deployment acceptance check; this record does not claim it was performed in the browser.

## Physical phone acceptance — NOT RUN

No Android application, connected phone, approved SIM or recipient consent evidence was supplied for a real send. The separate Android app must be built using the handoff files. Do not mark these tests passed from backend mocks.

| Scenario | Required evidence | Result |
|---|---|---|
| Normal single-part send | Phone model/OS, SIM alias, job/event IDs, carrier callback and recipient observation | Not run |
| Delivery confirmation | Actual positive delivery callback; distinguish from sent callback | Not run |
| Unicode/multipart | Per-part callback record and conservative aggregation | Not run |
| Permission denial / no SIM / changed SIM | Safe pause before start; no silent SIM fallback | Not run |
| Airplane mode / no service / radio off | Authoritative failure versus preflight failure distinction | Not run |
| App killed before/after start and around SmsManager invocation | No automatic resend; ambiguous state shown for review | Not run |
| Network lost after physical send | Event upload retries only, stable event ID, one actual send | Not run |
| Revocation while active | 403 on protected routes, client stops; acknowledge limits of in-flight recall | Not run |
| Delivery callback absent/delayed | No false delivered status | Not run |
| OEM battery/background restrictions, supported Android versions | Foreground/manual fallback behavior on each actual target phone | Not run |
| Production HTTPS/proxy/cookie setup | Valid certificate, correct QR origin, secure session, HTTP rejected | Not run |

## Operator release gates

- Obtain a documented, applicable carrier/telecom compliance assessment and consent/opt-out process.
- Confirm lawful Android SMS permissions and permitted distribution method.
- Create the production administrator using the hidden-password installation command.
- Verify database backups, application-key custody, scheduler/worker health and production HTTPS.
- Enable sending only after these checks and physical-device acceptance. The live/local installation remains disabled; test enablement occurs only in disposable test databases.
