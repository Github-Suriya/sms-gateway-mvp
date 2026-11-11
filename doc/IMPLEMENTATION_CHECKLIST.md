# Implementation checklist

## Server implementation

- [x] Laravel 12, PHP 8.3, MySQL-compatible migrations, database queues, scheduler, Blade and Tailwind/Vite.
- [x] Single administrator installer; no seeded credentials; hashed passwords, login limits, CSRF and session regeneration.
- [x] Multiple device pairing, local QR generation, five-minute / five-attempt challenge, hashed one-time credentials and per-device revocation.
- [x] Per-device rename/pause/resume, readiness cards, optional pinned sender and device filters.
- [x] Read-only live updates for dashboard, devices, message list and message detail; pause/manual refresh, hidden-tab suspension and error backoff.
- [x] Heartbeat readiness and inferred dashboard connection state.
- [x] Serialized transactional claims, 60-second leases, start acknowledgment and event idempotency.
- [x] Unknown-state handling after ambiguous started sends; no automatic resend.
- [x] Consent, suppression, country allowlist, daily cap and minimum spacing enforcement.
- [x] Compose, status filtering, message detail, immutable event history and audit screens.
- [x] Encrypted content, masked list views, private/no-store responses and sanitized exception logging.
- [x] Configurable content retention through a queued maintenance job.
- [x] Versioned Android Markdown contract, generated OpenAPI, Android build prompt, deployment guide and mock/concurrency tests.

## Verification

- [x] Migrations and feature tests on MySQL 8.4.13.
- [x] Feature tests on in-memory SQLite.
- [x] Six independent simultaneous HTTP-kernel poll requests: one lease, five empty responses.
- [x] Concurrent pinned jobs across multiple devices: one correctly assigned lease per phone.
- [x] Production asset build and Laravel formatter.
- [x] All admin views rendered in feature tests; login inspected in browser.
- [ ] Real Android app compiled and tested (separate project).
- [ ] Real phone / approved SIM end-to-end send and delivery-callback evidence.
- [ ] Production HTTPS/proxy deployment verified.
- [ ] Operator terms, consent process, applicable telecom requirements and distribution approval confirmed by operator.

See `MANUAL_TEST_RESULTS.md` for the verification record. The unchecked items are release gates, not simulated successes.
