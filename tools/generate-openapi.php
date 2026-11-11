<?php

require __DIR__.'/../vendor/autoload.php';
use Symfony\Component\Yaml\Yaml;

$str = ['type' => 'string'];
$uuid = ['type' => 'string', 'format' => 'uuid'];
$time = ['type' => 'string', 'format' => 'date-time'];
$bool = ['type' => 'boolean'];
$object = fn (array $properties, array $required = []) => ['type' => 'object', 'properties' => $properties, 'required' => $required ?: array_keys($properties)];
$ref = fn (string $name) => ['$ref' => '#/components/schemas/'.$name];
$schemas = [];
$schemas['Error'] = $object(['error' => $object(['code' => $str, 'message' => $str, 'details' => ['type' => 'object', 'additionalProperties' => true]]), 'request_id' => $uuid]);
$schemas['Config'] = $object(['poll_interval_seconds' => ['type' => 'integer', 'minimum' => 10, 'maximum' => 60], 'heartbeat_interval_seconds' => ['type' => 'integer', 'minimum' => 30, 'maximum' => 60]]);
$schemas['PairRequest'] = $object(['pairing_code' => ['type' => 'string', 'pattern' => '^[0-9]{8}$'], 'device_name' => ['type' => 'string', 'maxLength' => 80], 'installation_id' => $uuid, 'app_version' => ['type' => 'string', 'maxLength' => 40], 'android_version' => ['type' => 'string', 'maxLength' => 40]]);
$schemas['PairResponse'] = $object(['device_id' => $uuid, 'device_token' => ['type' => 'string', 'description' => '256-bit random credential, returned once. Store in Keystore-backed storage.'], 'token_type' => ['type' => 'string', 'enum' => ['Bearer']], 'server_time' => $time, 'config' => $ref('Config')]);
$schemas['HeartbeatRequest'] = $object(['device_id' => $uuid, 'app_version' => ['type' => 'string', 'maxLength' => 40], 'android_version' => ['type' => 'string', 'maxLength' => 40], 'battery_pct' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 100], 'sms_permission_granted' => $bool, 'gateway_active' => $bool, 'sim_label' => ['type' => 'string', 'nullable' => true, 'maxLength' => 40], 'network_type' => ['type' => 'string', 'nullable' => true, 'enum' => ['wifi', 'mobile', 'none', 'other']]], ['device_id', 'app_version', 'android_version', 'battery_pct', 'sms_permission_granted', 'gateway_active']);
$schemas['HeartbeatResponse'] = $object(['server_time' => $time, 'device_name' => $str, 'device_status' => ['type' => 'string', 'enum' => ['active', 'paused']], 'sending_enabled' => $bool, 'config' => $ref('Config')]);
$schemas['Job'] = $object(['id' => $uuid, 'lease_id' => $uuid, 'lease_expires_at' => $time, 'destination_e164' => ['type' => 'string', 'pattern' => '^\+[1-9][0-9]{7,14}$'], 'body' => ['type' => 'string', 'maxLength' => 1000], 'subscription_preference' => ['type' => 'string', 'enum' => ['user_selected_sim']], 'created_at' => $time]);
$schemas['PollResponse'] = $object(['server_time' => $time, 'job' => [...$schemas['Job'], 'nullable' => true], 'retry_after_seconds' => ['type' => 'integer']]);
$schemas['StartRequest'] = $object(['lease_id' => $uuid, 'event_id' => $uuid, 'occurred_at' => [...$time, 'pattern' => '^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d{1,6})?Z$']]);
$failureCodes = ['NO_SIM', 'NO_SERVICE', 'PERMISSION_DENIED', 'RADIO_OFF', 'GENERIC_FAILURE', 'LIMIT_EXCEEDED', 'DELIVERY_FAILED'];
$failureResults = ['RESULT_ERROR_GENERIC_FAILURE', 'RESULT_ERROR_RADIO_OFF', 'RESULT_ERROR_NULL_PDU', 'RESULT_ERROR_NO_SERVICE', 'RESULT_ERROR_LIMIT_EXCEEDED', 'RESULT_ERROR_FDN_CHECK_FAILURE', 'RESULT_ERROR_SHORT_CODE_NOT_ALLOWED', 'RESULT_ERROR_SHORT_CODE_NEVER_ALLOWED', 'RESULT_ERROR_UNKNOWN', 'RESULT_CANCELED'];
$schemas['EventRequest'] = $object([...$schemas['StartRequest']['properties'], 'event_type' => ['type' => 'string', 'enum' => ['sms_sent', 'sms_send_failed', 'sms_delivered', 'sms_delivery_failed']], 'result_code' => ['type' => 'string', 'enum' => ['RESULT_OK', ...$failureResults], 'description' => 'RESULT_OK is required for success events and forbidden for failure events. Map unlisted Android failure codes to RESULT_ERROR_UNKNOWN.'], 'failure_code' => ['type' => 'string', 'nullable' => true, 'enum' => $failureCodes], 'metadata' => ['type' => 'object', 'additionalProperties' => false, 'properties' => ['parts_total' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 20]]]], ['lease_id', 'event_id', 'occurred_at', 'event_type', 'result_code']);
$schemas['StartResponse'] = $object(['job_id' => $uuid, 'status' => ['type' => 'string', 'enum' => ['sending']], 'accepted' => ['type' => 'boolean', 'enum' => [true]]]);
$schemas['EventResponse'] = $object(['job_id' => $uuid, 'status' => ['type' => 'string', 'enum' => ['sent', 'failed', 'delivered', 'unknown']], 'event_accepted' => ['type' => 'boolean', 'enum' => [true]]]);
$schemas['JobState'] = $object(['job_id' => $uuid, 'status' => ['type' => 'string', 'enum' => ['queued', 'leased', 'sending', 'sent', 'delivered', 'failed', 'unknown', 'cancelled']], 'lease_id' => [...$uuid, 'nullable' => true], 'last_event_at' => [...$time, 'nullable' => true]]);
$schemas['MessageRequest'] = $object(['destination_e164' => ['type' => 'string', 'pattern' => '^\+[1-9][0-9]{7,14}$'], 'body' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 1000], 'consent_reference' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 500]]);
$schemas['MessageRequest']['properties']['requested_device_id'] = [...$uuid, 'nullable' => true, 'description' => 'Optional pinned sender. Omit or null for any ready device. Must be a non-revoked device; offline or paused senders may be queued. Routing is part of idempotency.'];
$schemas['MessageResponse'] = $object(['id' => $uuid, 'status' => $schemas['JobState']['properties']['status'], 'created_at' => $time]);
$paths = [];
$add = function (string $path, string $method, string $operation, string $description, ?string $input, string $output, int $success = 200, array $security = [['deviceBearer' => []]]) use (&$paths, $ref) {
    $responses = [(string) $success => ['description' => 'Successful response', 'content' => ['application/json' => ['schema' => $ref($output)]]]];
    foreach ([400, 401, 403, 404, 409, 410, 419, 422, 429, 500, 503] as $status) {
        $responses[(string) $status] = ['description' => match ($status) {
            400 => 'HTTPS required / bad request',401 => 'Invalid credentials or pairing code',403 => 'Device revoked, forbidden or sending disabled',404 => 'Job not found',409 => 'Stale lease, invalid transition, event/idempotency conflict, suppressed recipient or device already paired',410 => 'Pairing expired',419 => 'Admin session CSRF mismatch',422 => 'Invalid payload',429 => 'Rate limited',500 => 'Server error',503 => 'Maintenance'
        }, 'content' => ['application/json' => ['schema' => $ref('Error')]]];
        if ($status === 429) {
            $responses[(string) $status]['headers'] = ['Retry-After' => ['description' => 'Seconds to wait before retrying', 'schema' => ['type' => 'integer']]];
        }
    }
    $op = ['operationId' => $operation, 'summary' => $description, 'security' => $security, 'responses' => $responses];
    if ($input) {
        $op['requestBody'] = ['required' => true, 'content' => ['application/json' => ['schema' => $ref($input)]]];
    }
    if (str_contains($path, '{job_id}')) {
        $op['parameters'] = [['name' => 'job_id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string', 'format' => 'uuid']]];
    }
    $paths[$path][$method] = $op;
};
$add('/devices/pair', 'post', 'pairDevice', 'Pair another device using a five-minute single-use code. Duplicate active installation IDs return 409. Maximum five failed attempts per challenge.', 'PairRequest', 'PairResponse', 201, []);
$add('/device/heartbeat', 'post', 'heartbeat', 'Report readiness. Device ID must match credential.', 'HeartbeatRequest', 'HeartbeatResponse');
$add('/device/jobs/next', 'get', 'claimNext', 'Atomically lease at most one eligible job for this device for 60 seconds. Pinned jobs cannot be claimed by another device. Do not prefetch or cache this GET.', null, 'PollResponse');
$add('/device/jobs/{job_id}/start', 'post', 'startJob', 'Acknowledge before SmsManager. Replay returns original response; never use replay as permission to resend.', 'StartRequest', 'StartResponse');
$add('/device/jobs/{job_id}/events', 'post', 'reportEvent', 'Aggregate callbacks, stable event ID. Delivery failure becomes unknown and preserves sent_at.', 'EventRequest', 'EventResponse');
$add('/device/jobs/{job_id}', 'get', 'reconcileJob', 'Read state for the assigned device. Unknown is never automatically retried.', null, 'JobState');
$add('/admin/messages', 'post', 'createMessage', 'Same-origin admin session plus CSRF; Android credentials are not accepted.', 'MessageRequest', 'MessageResponse', 201, [['adminSession' => [], 'csrfToken' => []]]);
$paths['/admin/messages']['post']['parameters'] = [['name' => 'Idempotency-Key', 'in' => 'header', 'required' => true, 'schema' => $uuid]];
$document = ['openapi' => '3.0.3', 'info' => ['title' => 'Relay SMS Gateway', 'version' => '1.2.0', 'description' => 'Normative companion to ANDROID_API_INTEGRATION.md. UTC deadlines; installation-wide cap <=30/day and spacing >=60s. Sent is not delivered. No automatic retry after start.'], 'servers' => [['url' => 'https://gateway.example.com/api/v1']], 'paths' => $paths, 'components' => ['securitySchemes' => ['deviceBearer' => ['type' => 'http', 'scheme' => 'bearer'], 'adminSession' => ['type' => 'apiKey', 'in' => 'cookie', 'name' => 'relay_sms_session', 'description' => 'Laravel session cookie; actual name follows SESSION_COOKIE / APP_NAME.'], 'csrfToken' => ['type' => 'apiKey', 'in' => 'header', 'name' => 'X-CSRF-TOKEN', 'description' => 'Read csrf-token meta tag from authenticated Blade page.']], 'schemas' => $schemas]];
$yaml = Yaml::dump($document, 20, 2, Yaml::DUMP_EMPTY_ARRAY_AS_SEQUENCE);
if (in_array('--check', $argv, true)) {
    if (! is_file(__DIR__.'/../doc/OPENAPI.yaml') || file_get_contents(__DIR__.'/../doc/OPENAPI.yaml') !== $yaml) {
        fwrite(STDERR, "OpenAPI is stale. Run php tools/generate-openapi.php\n");
        exit(1);
    } echo "OpenAPI is current.\n";
} else {
    file_put_contents(__DIR__.'/../doc/OPENAPI.yaml', $yaml);
    echo "Generated doc/OPENAPI.yaml\n";
}
