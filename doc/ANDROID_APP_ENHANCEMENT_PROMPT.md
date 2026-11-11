# AI Studio enhancement prompt — Relay Gateway 1.2

Paste the prompt below into the existing AI Studio project. Attach the current `ANDROID_API_INTEGRATION.md` and `OPENAPI.yaml` from **this Laravel project's `admin/doc/`**. Do not use the old API copies embedded in the Android repo as the source of truth.

Reviewed source: [Github-Suriya/sms-gateway-mvp-app](https://github.com/Github-Suriya/sms-gateway-mvp-app), commit `1b4fc0d2e6b6a115442a32228bb38d0f826bcfeb` on 2026-11-11. This is an enhancement request for that existing Kotlin project, not a fresh app rewrite. Findings below are source observations, not physical-device test results.

---

Enhance my existing **Relay Gateway** native Kotlin/Compose app to support the Laravel gateway's API **1.2.0**, better device diagnostics, and a polished live UI. Preserve existing working pairing, durable SMS ledger, sent/delivered callbacks, Keystore security and manual foreground fallback. Make real source changes and add tests. Do not replace the project with a web app or a mock.

Server origin: `https://gateway.techtigers.in`; API base: `https://gateway.techtigers.in/api/v1`. Keep the URL configurable and certificate validation enabled. Never include production tokens in code, examples or logs.

## 1. Understand the multi-device model

The admin now manages several phones. **Each app installation is still one gateway identity with one token and one explicitly chosen SIM.** Do not add fleet-admin credentials to Android, impersonate another device, or show other phones' messages. Each phone claims only what the server assigns it.

Pairing QR format and routes are unchanged. Multiple distinct installation IDs can pair. `DEVICE_ALREADY_PAIRED` now means this same installation is already active; explain that the admin must revoke its old identity before re-pairing. Keep the installation UUID stable across normal updates. Do not regenerate it to work around conflicts. Pair phones sequentially with separate short-lived codes.

The admin may assign a message to this phone or choose “Any ready device.” The server controls routing, daily limits and spacing; the Android app must not select another phone or SIM to get around a wait. Retain stable event IDs, verify job/lease correlation and never automatically resend after ambiguous execution.

## 2. Update the existing API models and pause behavior

Modify `app/src/main/java/com/example/data/model/ApiModels.kt`:

- Add nullable/defaulted `deviceName` mapped from heartbeat `device_name` so older servers still deserialize.
- Treat heartbeat `device_status` as extensible text supporting `active` and `paused`.
- Keep all current request fields and `/api/v1` paths. Android does not call admin message-creation or `?live=1` Blade endpoints.
- Correct nullable reconciliation fields where required by the attached OpenAPI (notably `lease_id`).

Heartbeat `sending_enabled` is the effective installation/device gate. When false, stop **new claims and SMS invocation**, keep heartbeats and pending callback uploads running, retain credentials, and show the reason. `device_status=paused` means “Paused by administrator.” Do not confuse it with local user stop or revocation. On admin resume, resume polling only if the user had explicitly left gateway operation active; never turn on a locally stopped gateway remotely.

## 3. Fix concrete issues in the current repository

Work in the existing classes instead of inventing parallel networking/service layers:

### `data/repository/RelayGatewayRepository.kt`

- `sendHeartbeat()` and `pollAndProcessNextJob()` currently treat every HTTP 403 as revoked. Parse the JSON `error.code` once into a structured result. Clear/disable credentials only for confirmed `DEVICE_REVOKED`; handle `SENDING_DISABLED` as paused/disabled without unpairing. Handle 401 separately as invalid authentication. Preserve unresolved job evidence for safe reconciliation.
- `_serverSendingEnabled` currently starts true. Start from unknown/not-ready and obtain a successful heartbeat before new claims. A persisted credential alone is not proof of readiness.
- The heartbeat currently substitutes `"Default SIM"` when no explicit selection exists. Remove that misleading readiness signal: report no SIM label/empty label when selection cannot be verified and report local operation inactive until prerequisites are met.
- Preflight currently skips subscription validation for `selectedSubId == -1`. Require an explicitly selected active subscription; never use an implicit default.
- Expose typed, sanitized diagnostics: last successful heartbeat, last poll, last API error code/request ID, Retry-After deadline, effective sending state, server device name and pending-upload count. Do not expose tokens, raw error bodies, SMS text or full numbers.
- `pollAndProcessNextJob()` currently creates a fresh start event and inserts a job record whenever it receives a job. Audit `JobDao.insertJob` conflict handling so a repeated job or lease cannot overwrite durable execution evidence. Reusing an already-confirmed/ambiguous job must never invoke SmsManager again.
- Persist the complete original start payload including `occurred_at` if retry is supported. A stable event UUID with a changed timestamp is an `EVENT_ID_CONFLICT`, not an idempotent retry.
- After a definite rejected start (429/403/409), do not invoke SmsManager. Distinguish authoritative rejection from a timeout where acceptance is unknown. Never turn a reconciled sending/unknown state into a retry. An unstarted lease can expire server-side; preserve its local evidence.
- Keep event uploads independent of whether new polling is paused. Upload each job's send outcome before its delivery outcome; do not prematurely discard an out-of-order delivery event after a temporary transition conflict. Reconcile safely without changing UUID/payload or re-sending SMS.

### `service/GatewayLoopCoordinator.kt`

- Separate heartbeat, poll, and upload error state. The current successful poll clears `_lastError` even when heartbeat failed; stop hiding one channel's error with another channel's success.
- Respect real Retry-After headers for heartbeat, poll, start and event upload. `applyRetryAfter()` exists, but trace and wire actual HTTP responses into it. Apply bounded exponential backoff/jitter and avoid hot loops.
- Schedule an immediate heartbeat when the user starts the gateway; wait for its success before claiming. Keep heartbeats while admin-paused, so resume is observed. After a local stop send an inactive heartbeat best-effort while the app is foreground; never restart background sending solely to update telemetry.
- Use server-provided polling/heartbeat intervals and `retry_after_seconds`; do not hardcode the display to 15/30 seconds. Ensure service and manual foreground mode do not run duplicate workers. Preserve Coroutine cancellation instead of swallowing CancellationException.

### `telemetry/SubscriptionHelper.kt` and `service/SmsDispatchManager.kt`

- `isSubscriptionActive()` currently returns `subId >= 0` when enumeration is unavailable. That treats any nonnegative stale ID as active; fail closed with an actionable permission/SIM message instead.
- `getSmsManagerForSubscription()` currently falls back to a default manager when no explicit subscription is selected. Remove automatic fallback; require a valid chosen subscription and verify it again before start/invocation.
- Do not replace a failed `divideMessage()` call with a guessed one-part message. Fail safely before start where possible; after acknowledged start mark ambiguity if execution cannot be established. Do not manufacture a callback or blindly retry.
- Audit use of the stale `jobEntity` after persisting START_CONFIRMED: later writes must not overwrite `startConfirmedAt` or execution markers with older copies. Use transactional state transitions or reload the authoritative Room record.
- Preserve explicit callback receivers and intent correlation. Verify PendingIntent identity includes unique job/lease/part context rather than relying solely on hash-derived request codes. Keep conservative multipart aggregate sent/delivered semantics and exact code allowlists.

### `data/local/AppDatabase.kt`, `JobDao.kt`, ledger entities

- Room currently uses `.fallbackToDestructiveMigration()` and `exportSchema=false`. Any added columns require a real non-destructive migration with schema export. Do not erase a send ledger during an upgrade; losing ambiguity markers can cause duplicate transmission.
- Test that existing credentials and pending/in-flight records survive upgrading this app. Do not broaden credential scope or bundle production secrets.
- If storing server connection/device ownership with a ledger, migrate old records safely and never upload one device/origin's events using another device's credentials.

## 4. Improve the actual Compose screens

Use the existing `ui/MainViewModel.kt`, navigation and screens:

- **GatewayHomeScreen.kt:** display server device name, a masked/short device ID, server origin, local active state, admin pause state, heartbeat freshness, selected SIM, permission readiness and last poll/upload outcome. Show two distinct cards for connection and ability to send. “Ready” requires all prerequisites, not only SEND_SMS permission. Replace fallback “85%”, “WiFi” and unconditional “Foreground” labels with actual/unknown telemetry. Never pretend a service is running because the local switch is on.
- Add a lifecycle-aware clock/ticker for “heartbeat N seconds ago”; the current direct `System.currentTimeMillis()` read updates only when recomposition happens. Mark stale after 90 seconds without a successful heartbeat.
- **RecentJobsScreen.kt:** live Room-backed status chips, filters (pending, sent, delivered, failed, needs review), masked recipients, timestamps, upload progress and a detail sheet with immutable timeline/per-part evidence. Provide safe “Retry event upload” and “Reconcile” actions, never a blind “Resend SMS.” Display server state separately from local callback/upload state.
- **SettingsTroubleshootingScreen.kt:** connection test/heartbeat action, explicit SIM selection, clear permission states, battery/background guidance, actual foreground versus manual fallback, and a redacted diagnostic summary. A connection test must not claim or send a real job. Changing servers/re-pairing must not silently discard unresolved work.
- **PairDeviceScreen.kt:** show the target origin before exchange, meaningful expired-code/duplicate-installation errors, and after successful pairing guide the user through SIM selection and runtime permission before enabling operation.
- Use a consistent Material 3 theme, restrained green/teal accents, legible contrast, clear spacing, useful empty states, dark mode, accessible labels and font scaling. Support compact phones and larger screens without clipped actions. Keep important error explanations visible until their actual condition clears.
- Apply updates via StateFlow/Compose state with lifecycle-aware collection; no screen-wide polling/recomposition hacks. Preserve unsaved form input and scrolling during updates.

## 5. Verification and delivery

Extend the existing tests (`DurableLedgerRobolectricTest.kt`, `AllowedCodesTest.kt`, `SecurityAndOriginTest.kt`) and add focused API/loop/SIM tests. Use fakes/MockWebServer for server interactions and fake SmsManager boundaries; no real SMS from unit tests.

Required cases:

1. Two independent installations pair and maintain separate credentials/ledgers.
2. Admin pause heartbeat retains credentials; queued work is not claimed; pending sent callbacks still upload; admin resume does not override a local stop.
3. 403 SENDING_DISABLED does not unpair; 403 DEVICE_REVOKED does stop; 401 is shown separately.
4. Missing/changed SIM, missing phone-state permission, stale positive subscription IDs, and no explicit subscription all fail closed.
5. First heartbeat fails while poll succeeds: the heartbeat error stays visible and no sending is allowed on assumed readiness.
6. 429 Retry-After across all endpoints; network timeout after acknowledged start; app kill/restart; duplicate/replayed job; stable event IDs and unchanged payloads. No automatic second SmsManager invocation.
7. Send-event upload outage followed by delivery callback: correct ordering, persistent events, no false delivery or lost reports.
8. Room migration preserves old jobs/ambiguity and credentials. Server switching never uploads old events under new credentials.
9. Foreground/manual fallback, accessibility, small screens, stale timestamps and unknown telemetry states.

Run available build/lint/unit tests and report exact commands/results. If Gradle wrapper or SDK prerequisites are missing, repair the build setup or document the concrete blocker; do not fabricate a successful build. Document a physical two-phone test using approved SIMs/consent, pinned routing, admin pause/revoke, network loss and multipart callbacks. Backend tests cannot prove physical delivery.

Return changed files, migration notes, screenshots of the improved screens, test results and remaining physical-device checks. Update the Android repo's root API docs and stale `public/assets/aistudio/ANDROID_API_INTEGRATION_5174d21e.md` reference to match the supplied contract. Do not change Laravel endpoints to fit an invented client protocol.

---

## Operator handoff

Deploy the Laravel 1.2 migration and application code before relying on admin pause or sender assignment. Existing basic clients retain the same routes and may ignore the additive `device_name`; the UI/diagnostic improvements above require an Android app update. This file is a prompt, not a claim that the Android repository was modified or compiled.
