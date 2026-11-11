<?php

namespace Tests\Feature;

use App\Jobs\PruneMessageContent;
use App\Models\GatewayDevice;
use App\Models\SmsEvent;
use App\Models\SmsMessage;
use App\Models\User;
use App\Services\DevicePairingService;
use App\Services\GatewaySettings;
use App\Services\SmsDispatchService;
use App\Services\SmsEncoding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;

class GatewayTest extends TestCase
{
    use RefreshDatabase;

    public function test_exception_reporting_does_not_log_sensitive_message_or_context(): void
    {
        Log::spy();
        report(new \RuntimeException('Secret-body and Bearer secret-token'));
        Log::shouldHaveReceived('error')->once()->withArgs(function ($message, $context) {
            $encoded = json_encode([$message, $context]);

            return ! str_contains($encoded, 'Secret-body') && ! str_contains($encoded, 'secret-token') && array_keys($context) === ['type', 'file', 'line'];
        });
    }

    public function test_five_wrong_codes_exhaust_challenge_even_after_ip_throttle_resets(): void
    {
        $code = app(DevicePairingService::class)->challenge($this->admin->id);
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/devices/pair', $this->pairData('00000000'))->assertUnauthorized();
        }
        $this->travel(61)->seconds();
        $this->postJson('/api/v1/devices/pair', $this->pairData($code))->assertUnauthorized();
        $this->assertDatabaseCount('gateway_devices', 0);
    }

    public function test_device_routes_have_rate_limits_and_no_store_headers(): void
    {
        $this->paired();
        for ($i = 0; $i < 59; $i++) {
            $this->getJson('/api/v1/device/jobs/next')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        }
        $this->getJson('/api/v1/device/jobs/next')->assertStatus(429)->assertHeader('Retry-After')->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_all_device_endpoints_reject_revoked_credential(): void
    {
        $this->enable();
        $pair = $this->paired();
        $m = $this->message();
        $job = $this->claim();
        app(DevicePairingService::class)->revoke(GatewayDevice::find($pair['device_id']));
        $this->assertSame('unknown', $m->fresh()->status);
        $this->getJson('/api/v1/device/jobs/'.$m->id)->assertForbidden();
        $this->postJson('/api/v1/device/heartbeat', [])->assertForbidden();
        $this->postJson('/api/v1/device/jobs/'.$m->id.'/start', $this->event($job))->assertForbidden();
        $this->postJson('/api/v1/device/jobs/'.$m->id.'/events', $this->event($job, ['event_type' => 'sms_sent', 'result_code' => 'RESULT_OK']))->assertForbidden();
    }

    public function test_cancellation_and_suppression_management_are_audited(): void
    {
        $this->enable();
        $m = $this->message();
        $this->actingAs($this->admin);
        $this->post('/messages/'.$m->id.'/cancel')->assertRedirect();
        $this->assertSame('cancelled', $m->fresh()->status);
        $this->post('/messages/'.$m->id.'/cancel')->assertConflict();
        $this->post('/suppressions', ['destination_e164' => '+919876543210', 'reason' => 'Recipient requested removal'])->assertRedirect();
        $id = DB::table('suppressed_numbers')->value('id');
        $this->delete('/suppressions/'.$id)->assertRedirect();
        $this->assertDatabaseHas('audit_logs', ['action' => 'suppression.removed']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'message.cancelled']);
    }

    public function test_delivery_failure_preserves_carrier_acceptance_and_never_requeues(): void
    {
        $this->enable();
        $this->paired();
        $m = $this->message();
        $job = $this->claim();
        $url = '/api/v1/device/jobs/'.$m->id;
        $this->postJson($url.'/start', $this->event($job))->assertOk();
        $this->postJson($url.'/events', $this->event($job, ['event_type' => 'sms_sent', 'result_code' => 'RESULT_OK']))->assertOk();
        $this->postJson($url.'/events', $this->event($job, ['event_type' => 'sms_delivery_failed', 'result_code' => 'RESULT_CANCELED']))->assertOk()->assertJsonPath('status', 'unknown');
        $this->assertNotNull($m->fresh()->sent_at);
        $this->assertNull($m->fresh()->delivered_at);
        $this->artisan('gateway:maintain')->assertSuccessful();
        $this->assertSame('unknown', $m->fresh()->status);
    }

    public function test_paused_or_stale_phone_cannot_claim_and_body_whitespace_is_preserved(): void
    {
        $this->enable();
        $p = $this->paired();
        $this->actingAs($this->admin);
        $body = "  requested update\n";
        $this->postJson('/api/v1/admin/messages', [...$this->payload(), 'body' => $body], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
        $this->assertSame($body, SmsMessage::first()->body);
        $d = GatewayDevice::find($p['device_id']);
        $d->update(['capabilities_json' => ['gateway_active' => false, 'sms_permission_granted' => true]]);
        $this->getJson('/api/v1/device/jobs/next')->assertJsonPath('job', null);
        $d->update(['capabilities_json' => ['gateway_active' => true, 'sms_permission_granted' => true], 'last_seen_at' => now()->subSeconds(91)]);
        $this->getJson('/api/v1/device/jobs/next')->assertJsonPath('job', null);
    }

    public function test_openapi_lists_every_implemented_api_route_and_restricts_admin_auth(): void
    {
        $spec = Yaml::parseFile(base_path('doc/OPENAPI.yaml'));
        foreach (app('router')->getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v1/')) {
                continue;
            }
            $path = '/'.str_replace('{job}', '{job_id}', substr($route->uri(), 7));
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $this->assertArrayHasKey(strtolower($method), $spec['paths'][$path]);
            }
        }
        $this->assertSame([['adminSession' => [], 'csrfToken' => []]], $spec['paths']['/admin/messages']['post']['security']);
        $this->assertSame([], $spec['paths']['/devices/pair']['post']['security']);
    }

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['is_admin' => true]);
    }

    private function enable(array $extra = []): void
    {
        app(GatewaySettings::class)->save(['sending_enabled' => true, 'compliance_reference' => 'approved-test-only', ...$extra]);
    }

    private function paired(): array
    {
        $code = app(DevicePairingService::class)->challenge($this->admin->id);
        $p = $this->postJson('/api/v1/devices/pair', $this->pairData($code))->assertCreated()->json();
        $this->withToken($p['device_token'])->postJson('/api/v1/device/heartbeat', ['device_id' => $p['device_id'], 'app_version' => '1.0', 'android_version' => '15', 'battery_pct' => 85, 'sms_permission_granted' => true, 'gateway_active' => true, 'sim_label' => 'SIM 1', 'network_type' => 'wifi'])->assertOk();

        return $p;
    }

    private function pairData(string $code): array
    {
        return ['pairing_code' => $code, 'device_name' => 'Test phone', 'installation_id' => (string) Str::uuid(), 'app_version' => '1.0', 'android_version' => '15'];
    }

    private function message(array $override = []): SmsMessage
    {
        return app(SmsDispatchService::class)->create($this->admin->id, (string) Str::uuid(), [...$this->payload(), ...$override]);
    }

    private function payload(): array
    {
        return ['destination_e164' => '+919876543210', 'body' => 'Private test content', 'consent_reference' => 'test-consent-123'];
    }

    private function claim(): array
    {
        return $this->getJson('/api/v1/device/jobs/next')->assertOk()->json('job');
    }

    private function event(array $job, array $extra = []): array
    {
        return ['lease_id' => $job['lease_id'], 'event_id' => (string) Str::uuid(), 'occurred_at' => now()->toISOString(), ...$extra];
    }

    public function test_admin_auth_authorization_and_all_views(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/login')->assertOk();
        $this->actingAs(User::factory()->create())->get('/')->assertForbidden();
        $this->actingAs($this->admin);
        foreach (['/', '/devices', '/messages', '/messages/create', '/settings', '/suppressions', '/audit'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->post('/devices/pair')->assertOk()->assertSee('<svg', false);
        $this->enable();
        $m = $this->message();
        $this->get('/messages/'.$m->id)->assertOk()->assertSee('Private test content');
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
        $this->post('/login', ['email' => $this->admin->email, 'password' => 'password'])->assertRedirect('/');
        $this->assertAuthenticatedAs($this->admin);
    }

    public function test_login_is_throttled_and_audited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'missing@example.test', 'password' => 'incorrect'])->assertSessionHasErrors('email');
        }
        $this->post('/login', ['email' => 'missing@example.test', 'password' => 'incorrect'])->assertStatus(429);
        $this->assertDatabaseHas('audit_logs', ['action' => 'login.failed']);
    }

    public function test_csrf_is_enforced_for_admin_api_even_with_device_token(): void
    {
        $this->app->instance('env', 'local');
        $this->actingAs($this->admin)->postJson('/api/v1/admin/messages', $this->payload(), ['Idempotency-Key' => (string) Str::uuid()])->assertStatus(419)->assertJsonPath('error.code', 'CSRF_MISMATCH');
    }

    public function test_pairing_is_single_use_and_only_hash_is_stored(): void
    {
        $code = app(DevicePairingService::class)->challenge($this->admin->id);
        $data = $this->pairData($code);
        $p = $this->postJson('/api/v1/devices/pair', $data)->assertCreated()->json();
        $this->postJson('/api/v1/devices/pair', $data)->assertUnauthorized();
        $d = GatewayDevice::findOrFail($p['device_id']);
        $this->assertSame(hash('sha256', $p['device_token']), $d->credential_hash);
        $this->assertArrayNotHasKey('credential_hash', $d->toArray());
        $this->assertNotSame($code, DB::table('pairing_challenges')->value('code_hash'));
        $this->actingAs($this->admin)->post('/devices/pair')->assertConflict();
    }

    public function test_expired_and_wrong_pairing_codes_and_throttle(): void
    {
        $code = app(DevicePairingService::class)->challenge($this->admin->id);
        $this->travel(6)->minutes();
        $this->postJson('/api/v1/devices/pair', $this->pairData($code))->assertStatus(410);
        app(DevicePairingService::class)->challenge($this->admin->id);
        for ($i = 0; $i < 4; $i++) {
            $this->postJson('/api/v1/devices/pair', $this->pairData('00000000'))->assertUnauthorized();
        }
        $this->postJson('/api/v1/devices/pair', $this->pairData('00000000'))->assertStatus(429)->assertHeader('Retry-After');
        $this->assertSame(4, DB::table('pairing_challenges')->whereNull('used_at')->value('attempts'));
    }

    public function test_heartbeat_identity_invalid_token_and_revocation(): void
    {
        $this->getJson('/api/v1/device/jobs/next')->assertUnauthorized();
        $p = $this->paired();
        $this->postJson('/api/v1/device/heartbeat', ['device_id' => (string) Str::uuid(), 'app_version' => '1', 'android_version' => '15', 'battery_pct' => 1, 'sms_permission_granted' => true, 'gateway_active' => true])->assertForbidden();
        app(DevicePairingService::class)->revoke(GatewayDevice::find($p['device_id']));
        $this->getJson('/api/v1/device/jobs/next')->assertForbidden()->assertJsonPath('error.code', 'DEVICE_REVOKED');
    }

    public function test_message_validation_consent_disabled_country_and_suppression(): void
    {
        $this->actingAs($this->admin);
        $headers = ['Idempotency-Key' => (string) Str::uuid()];
        $this->postJson('/api/v1/admin/messages', $this->payload(), $headers)->assertForbidden();
        $this->enable();
        foreach ([['destination_e164' => '9876543210'], ['consent_reference' => ''], ['body' => str_repeat('x', 1001)], ['destination_e164' => '+441234567890']] as $change) {
            $this->postJson('/api/v1/admin/messages', [...$this->payload(), ...$change], $headers)->assertUnprocessable();
        }
        $this->postJson('/api/v1/admin/messages', $this->payload(), ['Idempotency-Key' => 'wrong'])->assertUnprocessable();
        DB::table('suppressed_numbers')->insert(['destination_e164' => '+919876543210', 'reason' => 'opt-out', 'created_at' => now(), 'updated_at' => now()]);
        $this->postJson('/api/v1/admin/messages', $this->payload(), $headers)->assertConflict()->assertJsonPath('error.code', 'RECIPIENT_SUPPRESSED');
    }

    public function test_creation_idempotency_conflict_and_encrypted_storage(): void
    {
        $this->enable();
        $this->actingAs($this->admin);
        $headers = ['Idempotency-Key' => (string) Str::uuid()];
        $first = $this->postJson('/api/v1/admin/messages', $this->payload(), $headers)->assertCreated();
        $this->postJson('/api/v1/admin/messages', $this->payload(), $headers)->assertCreated()->assertJsonPath('id', $first->json('id'));
        $this->postJson('/api/v1/admin/messages', [...$this->payload(), 'body' => 'different'], $headers)->assertConflict();
        $this->assertDatabaseCount('sms_messages', 1);
        $row = DB::table('sms_messages')->first();
        $this->assertStringNotContainsString('Private test content', $row->body);
        $this->assertStringNotContainsString('test-consent-123', $row->consent_reference);
        $this->assertStringNotContainsString('Private test content', json_encode(DB::table('audit_logs')->get()));
    }

    public function test_mock_android_full_lifecycle_duplicate_events_and_ordering(): void
    {
        $this->enable();
        $this->paired();
        $m = $this->message();
        $job = $this->claim();
        $this->assertSame($m->id, $job['id']);
        $this->getJson('/api/v1/device/jobs/next')->assertJsonPath('job', null);
        $this->postJson('/api/v1/device/jobs/'.$m->id.'/events', $this->event($job, ['event_type' => 'sms_delivered', 'result_code' => 'RESULT_OK']))->assertConflict();
        $start = $this->event($job);
        $url = '/api/v1/device/jobs/'.$m->id;
        $this->postJson($url.'/start', $start)->assertOk()->assertJsonPath('status', 'sending');
        $event = $this->event($job, ['event_type' => 'sms_sent', 'result_code' => 'RESULT_OK', 'metadata' => ['parts_total' => 1]]);
        $this->postJson($url.'/events', $event)->assertOk()->assertJsonPath('status', 'sent');
        $this->postJson($url.'/start', $start)->assertOk()->assertJsonPath('status', 'sending');
        $this->postJson($url.'/events', $event)->assertOk()->assertJsonPath('status', 'sent');
        $this->postJson($url.'/events', [...$event, 'metadata' => ['parts_total' => 2]])->assertConflict()->assertJsonPath('error.code', 'EVENT_ID_CONFLICT');
        $this->postJson($url.'/events', $this->event($job, ['event_type' => 'sms_delivered', 'result_code' => 'RESULT_OK']))->assertOk()->assertJsonPath('status', 'delivered');
        $this->getJson($url)->assertOk()->assertJsonPath('status', 'delivered');
        $this->assertSame(5, SmsEvent::where('sms_message_id', $m->id)->count());
    }

    public function test_lease_expiry_rotates_token_and_started_timeout_never_requeues(): void
    {
        $this->enable();
        $this->paired();
        $m = $this->message();
        $job = $this->claim();
        $this->travel(61)->seconds();
        $replacement = $this->claim();
        $this->assertNotSame($job['lease_id'], $replacement['lease_id']);
        $url = '/api/v1/device/jobs/'.$m->id;
        $this->postJson($url.'/start', $this->event($job))->assertConflict()->assertJsonPath('error.code', 'STALE_LEASE');
        $this->postJson($url.'/start', $this->event($replacement))->assertOk();
        $this->travel(11)->minutes();
        $this->artisan('gateway:maintain')->assertSuccessful();
        $this->assertSame('unknown', $m->fresh()->status);
        $this->getJson('/api/v1/device/jobs/next')->assertJsonPath('job', null);
    }

    public function test_wrong_device_or_lease_and_event_payload_rejected(): void
    {
        $this->enable();
        $this->paired();
        $m = $this->message();
        $job = $this->claim();
        $url = '/api/v1/device/jobs/'.$m->id;
        $this->postJson($url.'/start', $this->event($job, ['lease_id' => (string) Str::uuid()]))->assertConflict();
        $this->postJson($url.'/events', $this->event($job, ['event_type' => 'sms_sent', 'result_code' => 'RESULT_ERROR_NO_SERVICE']))->assertUnprocessable();
        $this->postJson($url.'/events', $this->event($job, ['event_type' => 'sms_sent', 'result_code' => 'RESULT_OK', 'metadata' => ['body' => 'do not log']]))->assertUnprocessable();
        $other = GatewayDevice::create(['display_name' => 'Other', 'public_device_id' => (string) Str::uuid(), 'credential_hash' => hash('sha256', 'other-token'), 'paired_at' => now(), 'app_version' => '1', 'android_version' => '15']);
        $this->withToken('other-token')->postJson($url.'/start', $this->event($job))->assertConflict();
        $this->getJson($url)->assertNotFound();
    }

    public function test_min_spacing_and_daily_cap(): void
    {
        $this->enable(['daily_cap' => 1]);
        $this->paired();
        $m = $this->message();
        $this->message();
        $job = $this->claim();
        $this->postJson('/api/v1/device/jobs/'.$m->id.'/start', $this->event($job))->assertOk();
        $this->postJson('/api/v1/device/jobs/'.$m->id.'/events', $this->event($job, ['event_type' => 'sms_send_failed', 'result_code' => 'RESULT_ERROR_NO_SERVICE', 'failure_code' => 'NO_SERVICE']))->assertOk()->assertJsonPath('status', 'failed');
        $this->getJson('/api/v1/device/jobs/next')->assertJsonPath('job', null);
        $this->enable(['daily_cap' => 30]);
        $this->getJson('/api/v1/device/jobs/next')->assertJsonPath('job', null);
        $this->travel(61)->seconds();
        $this->assertNotNull($this->claim());
    }

    public function test_start_rechecks_suppression_and_disable_gate(): void
    {
        $this->enable();
        $this->paired();
        $m = $this->message();
        $job = $this->claim();
        $url = '/api/v1/device/jobs/'.$m->id.'/start';
        app(GatewaySettings::class)->save(['sending_enabled' => false]);
        $this->postJson($url, $this->event($job))->assertForbidden();
        $this->enable();
        DB::table('suppressed_numbers')->insert(['destination_e164' => $m->destination_e164, 'reason' => 'opt-out', 'created_at' => now(), 'updated_at' => now()]);
        $this->postJson($url, $this->event($job))->assertConflict();
    }

    public function test_settings_upper_limits_and_admin_only_api(): void
    {
        $p = $this->paired();
        $this->postJson('/api/v1/admin/messages', $this->payload(), ['Idempotency-Key' => (string) Str::uuid()])->assertUnauthorized();
        $this->actingAs($this->admin);
        $s = app(GatewaySettings::class)->get();
        foreach ([['daily_cap' => 31], ['min_spacing_seconds' => 59], ['sending_enabled' => true, 'compliance_reference' => '']] as $change) {
            $this->postJson('/settings', [...$s, ...$change])->assertUnprocessable();
        }
        $this->post('/settings', [...$s, 'daily_cap' => 5, 'min_spacing_seconds' => 120])->assertRedirect();
    }

    public function test_retention_preserves_tombstones_and_active_messages(): void
    {
        $this->enable();
        $done = $this->message();
        $done->update(['status' => 'failed']);
        $active = $this->message();
        $this->travel(31)->days();
        (new PruneMessageContent)->handle(app(GatewaySettings::class));
        $this->assertNull($done->fresh()->body);
        $this->assertSame('[purged]', $done->fresh()->destination_e164);
        $this->assertNotNull($done->fresh()->payload_hash);
        $this->assertNotNull($active->fresh()->body);
    }

    public function test_encoding_estimates_count_extended_and_surrogate_characters(): void
    {
        $this->assertSame(['GSM-7', 1], SmsEncoding::estimate(str_repeat('a', 160)));
        $this->assertSame(['GSM-7', 2], SmsEncoding::estimate(str_repeat('^', 81)));
        $this->assertSame(['Unicode', 2], SmsEncoding::estimate(str_repeat('😀',36)));
    }
}
