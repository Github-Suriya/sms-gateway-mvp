# Relay SMS gateway — future enhancement roadmap

Prepared: 11 November 2026. This is a proposed development backlog, not a claim that the features below have shipped. Scope: the Laravel administration/API service and the separate Android gateway application.

## Current baseline

API 1.2 supports multiple paired phones, device naming and pause/resume/revocation, automatic or explicitly pinned message routing, and live admin status updates. One administrator manages the installation. Daily limits and minimum send spacing apply across all phones. A phone's active SIM remains explicitly selected on that phone.

Preserve these guarantees in every phase:

- A transport retry must not cause another physical SMS send.
- Unknown means delivery/send outcome is uncertain; it must never trigger automatic resend.
- Sent and delivered remain distinct states backed by Android callbacks.
- A pinned message must not silently move to another phone or SIM.
- Pausing blocks new work but still permits reporting already-started work.
- Adding phones must not bypass shared limits, consent checks or suppression.
- Logs, diagnostics and exports must exclude credentials and protect message content.

## Recommended delivery order

| Phase | Priority | Deliverable | Completion evidence |
|---|---|---|---|
| 1 | P0 | Android reliability and API 1.2 compatibility | Physical-device failure/restart matrix passes |
| 2 | P0 | Operational health, backup and deployment tooling | Restore drill and failed-release rollback demonstrated |
| 3 | P1 | Fleet diagnostics and message investigation | Operator can explain a blocked message without SSH |
| 4 | P1 | Reporting and controlled integrations | Permissions, idempotency and webhook retry tests pass |
| 5 | P2 | Team access and advanced routing | Isolation and concurrency tests pass before rollout |

Use milestone acceptance rather than fixed dates until Android device coverage, hosting constraints and operator priorities are confirmed. Implement one phase at a time, with a staging environment before production release.

## Phase 1 — Android reliability

Apply [the repository-specific AI Studio prompt](ANDROID_APP_ENHANCEMENT_PROMPT.md) against the actual Android source, using [the API contract](ANDROID_API_INTEGRATION.md) and [OpenAPI](OPENAPI.yaml).

1. Parse API error codes rather than treating every HTTP 403 as credential revocation. Show administrative pause separately from revoked pairing.
2. Default to sending unavailable until a successful heartbeat establishes current server policy. Continue uploading pending callbacks while paused.
3. Require an explicit valid SIM selection. Reject a stale subscription instead of silently using the system default.
4. Persist stable event IDs and start timestamps. Ensure database updates cannot overwrite a confirmed send state with an older job snapshot.
5. Separate heartbeat, job polling and pending-event retry failure paths. Honor retry guidance and apply bounded backoff.
6. Replace destructive Room upgrades with tested migrations. Protect the durable send ledger across process death and app upgrades.
7. Show real battery/network telemetry, heartbeat age, selected SIM, server pause reason and pending callback count. Unknown telemetry must display as unavailable.

Acceptance: test two physical phones with separate SIMs; pause/resume; permission removal; SIM replacement; airplane mode; process death before and after start; network loss after physical send; delayed callbacks; upgrade with pending events. Record that no scenario causes an unintended duplicate SMS. This phase changes Android code and requires an APK build and device testing; a prompt alone is not completion.

## Phase 2 — Operations and release safety

- Add a restricted health dashboard for database connectivity, scheduler freshness, queue backlog, oldest queued message, stale phone count and callback backlog. Keep public health output minimal.
- Record a scheduler heartbeat and alert when it is stale. Run maintenance once per minute, with overlap prevention. Monitor retention job processing separately.
- Automate encrypted database and application backups outside the web root. Keep the encryption key recoverable through a separate protected process. Define retention and perform a restore into an isolated database.
- Add a release script that stages files, checks hashes, enters maintenance, backs up, migrates, rebuilds caches, checks health and records the release. Preserve `.env`, `APP_KEY`, storage and host-specific entry points.
- Introduce staging with synthetic recipients and sending disabled. CI should run SQLite/MySQL feature tests, concurrency checks, asset build, formatter and OpenAPI checks.
- Make rollback a tested code restore. Nullable additive schema changes can remain; destructive schema changes require a separate data migration plan.

Acceptance: detect a stopped scheduler, restore a backup without production access, and recover a deliberately failed staging release. Alert delivery channels and backup destinations are operator choices; do not embed credentials in documentation.

## Phase 3 — Fleet and investigation UX

- Add device groups/tags, search, last successful send, permission/SIM health and app-version visibility. Keep secrets and recipient content out of fleet cards.
- Add a message explanation panel: pinned phone unavailable, global sending disabled, spacing/cap reached, suppressed destination, or missing phone permission. Compute reasons from authoritative state without exposing private content.
- Add date range, routing mode and outcome filters; retain stable pagination while live updates run. Add accessible keyboard focus, screen-reader announcements and reduced-motion support.
- Show queue age and a conservative next-eligible time where calculable; avoid promising carrier delivery times.
- Add a read-only reconciliation workflow for unknown outcomes, with operator notes and audit history. A new send must remain an explicit new action with a new idempotency key.
- Consider server-sent events only after measuring polling load. Preserve reconnect/backoff, authorization and a polling fallback; current five-second polling is a valid baseline.

Acceptance: an operator can diagnose offline, paused, capped and unknown messages without database access. Live updates must not overwrite edited forms or move keyboard focus.

## Phase 4 — Reporting and integrations

- Add aggregate delivery and failure trends with clear denominators and separate queued, started, sent, delivered, failed and unknown counts. Define the reporting timezone explicitly.
- Add permission-controlled CSV export with redacted defaults, bounded ranges, audit entries and spreadsheet-formula injection protection.
- Introduce scoped integration credentials, expiry/revocation, rate limits and idempotency only when a concrete external client needs them. Device credentials must remain separate from message-creation credentials.
- Add signed outgoing status webhooks using an outbox, stable event IDs, bounded retries, replay protection and a dead-letter review screen. Validate destinations to prevent internal-network requests.
- Consider templates with version history and preview. Template selection does not substitute for recipient authorization or suppression checks.

Acceptance: duplicate requests create one message; duplicate webhook deliveries are safe for consumers; revoked credentials fail; exports cannot expose unauthorized content. Document the integration contract before implementing clients.

## Phase 5 — Teams and routing

- Introduce explicit administrator, operator and read-only roles with authorization tests for every route, fragment and export. Add MFA and recovery procedures before expanding privileged access.
- Add device-group routing and a visible scheduling policy. Choose whether fairness is round-robin, least recently used or priority-based, and test starvation and simultaneous claims.
- Explicitly distinguish automatic routing from pinned routing. Any fallback policy must be opt-in and apply only before sending starts, with a durable audit trail.
- If per-device quotas are needed, enforce them in addition to installation-wide limits using the existing consistent lock order.
- Treat multi-tenant SaaS as a separate architecture project: tenant ownership on every object, scoped queries, credential separation, storage isolation and cross-tenant tests. Multiple phones are not tenant isolation.

Acceptance: unauthorized users cannot mutate or reveal protected resources; concurrent claims preserve routing and all quotas; ambiguous sends never reroute or retry.

## Deferred decisions

Inbound SMS/automatic opt-out handling requires a deliberate Android permissions and data-retention design. Scheduled or bulk messaging requires separate product scope, cancellation rules, rate policy and recipient authorization checks. Increasing traffic limits is an explicit operator decision and must not be bundled silently with fleet expansion.

Before estimating each phase, record target Android versions and phone vendors, expected phone/message counts, hosting worker support, reporting retention, permitted user roles and required integrations.

## Definition of done for each release

1. Update the API contract and migration notes alongside implementation.
2. Pass relevant automated tests and physical-phone tests for send-path changes.
3. Verify desktop/mobile layout and accessibility for UI changes.
4. Record backup location, release manifest, migration result and rollback procedure.
5. Verify production health and existing device heartbeats without sending test messages implicitly.
6. Mark backlog items complete only with observed evidence; record remaining limitations.
