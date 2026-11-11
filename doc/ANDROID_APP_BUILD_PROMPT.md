# Google AI Studio: build the Android gateway

Use this prompt together with the complete contents of `ANDROID_API_INTEGRATION.md` and `OPENAPI.yaml`. Those files are authoritative. Build the Android app in a **separate repository**, never under the Laravel `admin/` directory.

## Prompt

Build a native Kotlin Android application named Relay Gateway. Use Jetpack Compose, MVVM, coroutines, Retrofit/OkHttp, Room, and Android Keystore-backed encrypted credential storage. Initial supported minimum is Android 10 / API 29. Choose the target SDK and foreground-service declarations from current official Android documentation and the intended enterprise/internal distribution policy; explain those choices and test them on actual OS versions. Do not assume Play permission eligibility or an SMS foreground-service exemption.

Implement the attached API version 1.2.0 exactly. Use no mock endpoints in the final implementation. Make the server base URL configurable, require HTTPS outside explicitly marked debug builds, validate TLS, disallow cross-origin redirects carrying bearer tokens, and never log credentials, phone numbers or message content. Installation ID is a random persisted UUID, never a hardware identifier.

Provide these screens:

1. Pair Device: scan the documented QR payload or enter URL and eight-digit code. Validate the URL and show its origin before exchange. Persist the returned token encrypted; it is returned only once. Pairing has a five-minute TTL and limited attempts.
2. Gateway Home: inferred connection state, last successful heartbeat, selected SIM, permission status, battery, sending-enabled state, explicit user-started active control, and foreground notification status. Clearly distinguish server connection from SMS capability.
3. Recent Jobs: persisted local states, sent-to-carrier versus delivered, per-part callback progress, upload state, and prominently marked ambiguous jobs requiring manual review.
4. Settings and Troubleshooting: server URL, explicitly chosen SIM, notification/permission guidance, safe stop/unpair behavior, and recovery explanations.

Request only necessary permissions. INTERNET and runtime SEND_SMS are needed; notifications and foreground-service permissions depend on target OS/implementation. Do not request READ_SMS, RECEIVE_SMS, contacts or subscriber identifiers. If subscription enumeration requires another permission, explain and request only what the target API actually needs. List available subscriptions and require explicit user selection. Never silently switch SIMs when a subscription is missing or changes. Preflight permission/SIM/service errors pause before start acknowledgment.

Use a user-started foreground service only where the actual service purpose/type and target OS permit it. Provide a manual foreground-mode fallback. WorkManager provides opportunistic recovery, not guaranteed 15-second polling. Stop polling on revocation, back off with jitter on network errors, and honor Retry-After. Poll/heartbeat periods come from the server (defaults 15/30 seconds).

The durable send ledger is the most important component. Use a single execution worker/mutex and Room transactions. Persist job, lease ID, start event UUID, local execution state, selected subscription ID, per-part callback states, and stable event upload IDs. Sequence:

1. Receive and durably persist the lease and job before acknowledging.
2. Send `/start` with a persisted stable UUID. Wait for a successful response.
3. Persist confirmed start and an execution-intent marker before SmsManager invocation.
4. Invoke SmsManager once using the selected subscription. `divideMessage()` determines segmentation; choose multipart sending when necessary.
5. Persist callback outcomes and aggregate them before enqueueing API event reports.
6. Retry only event upload with the same event ID after network failure. Never re-execute an SMS because upload failed.

There is no atomic transaction between Room, the network and SmsManager. Process death after start acknowledgment or around invocation can make execution ambiguous. On restart, **never automatically invoke SmsManager for an acknowledged or ambiguous job**, even if a replayed `/start` returns success. Reconcile with GET job and display “Needs review.” A start timeout also requires reconciliation. A new event arriving after the server's ten-minute unknown timeout may be rejected; preserve local evidence and require operator review. Do not implement blind resend, retry buttons that reuse old leases, or automatic failover to another SIM.

Construct explicit, package-targeted sent/delivery PendingIntents with unique job/part identity, appropriate immutable/mutable flags for actual Android requirements, and receivers registered with correct export flags. Validate job/lease/part correlation on every callback. Aggregate `sms_sent` only after all sent callbacks succeed. Report an authoritative `sms_send_failed` callback if any part fails; partial sends can happen and must never trigger automatic resend. Report delivered only with sufficient successful callbacks for all parts. Missing delivery callbacks mean “sent, delivery unconfirmed,” not delivered. A local exception without an authoritative callback after start means uncertainty, not fabricated SMS_SENT failure.

Map result and failure codes to the exact allowlists in the contract. Use RESULT_ERROR_UNKNOWN for an unlisted Android failure result. Only `parts_total` metadata is permitted. Never upload raw exception strings, SMS bodies, phone numbers, subscription identifiers or subscriber identifiers as metadata.

Do not build contact import, campaigns, bulk sends, scraping, enumeration, spoofing, rate-limit evasion, multi-device SaaS or automatic ambiguous retries. Sending is consent-based and subject to server compliance enablement, opt-out suppression, maximum 30 starts/day and minimum 60-second spacing. Show server-disabled/revoked states accurately.

Deliver a buildable Gradle project, complete Kotlin sources and manifests, architecture notes, release signing instructions without embedded secrets, and tests with mocked API/SmsManager boundaries. Test duplicate poll/start/event responses, all state conflicts, revoked credentials, 429 backoff, multipart callbacks and process-death windows. Include a physical-device test checklist covering Android versions/OEMs, permission denial, SIM missing/changed, airplane mode, network loss after actual send, delayed delivery, no delivery callback, kill/restart and battery restrictions. Record actual observations; never claim physical SMS delivery from an emulator or mock test.

## Handoff acceptance

- Attach both API documents, not just this prompt.
- Require a compile/test report and explicit list of tested phones and Android versions.
- Confirm phone-originated callbacks match the Laravel admin event timeline.
- Complete the physical tests in `MANUAL_TEST_RESULTS.md` before enabling production sending.

