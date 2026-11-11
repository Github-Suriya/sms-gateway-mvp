<?php

namespace Tests\Feature;

use App\Models\GatewayDevice;
use App\Models\SmsMessage;
use App\Models\User;
use App\Services\DevicePairingService;
use App\Services\GatewaySettings;
use App\Services\SmsDispatchService;
use App\Services\SmsStateMachine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class MultiDeviceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['is_admin' => true]);
        app(GatewaySettings::class)->save(['sending_enabled' => true, 'compliance_reference' => 'test-only']);
    }

    private function phone(?string $installation = null): array
    {
        $service = app(DevicePairingService::class);
        $data = ['pairing_code' => $service->challenge($this->admin->id), 'device_name' => 'Office phone', 'installation_id' => $installation ?? (string) Str::uuid(), 'app_version' => '1.0', 'android_version' => '16'];
        $response = $service->pair($data);
        $device = GatewayDevice::findOrFail($response['device_id']);
        $device->update(['last_seen_at' => now(), 'sim_label' => 'SIM 1', 'capabilities_json' => ['gateway_active' => true, 'sms_permission_granted' => true]]);

        return [$device, $response['device_token']];
    }

    private function message(?GatewayDevice $device = null, ?string $key = null): SmsMessage
    {
        return app(SmsDispatchService::class)->create($this->admin->id, $key ?? (string) Str::uuid(), ['destination_e164' => '+919876543210', 'body' => 'Private message content', 'consent_reference' => 'consent-record', 'requested_device_id' => $device?->id]);
    }

    private function event(SmsMessage $message): array
    {
        return ['lease_id' => $message->fresh()->lease_id, 'event_id' => (string) Str::uuid(), 'occurred_at' => now()->toISOString()];
    }

    public function test_multiple_devices_pair_but_same_installation_requires_revocation(): void
    {
        $installation = (string) Str::uuid();
        [$first] = $this->phone($installation);
        $this->phone();
        $this->assertSame(2, GatewayDevice::whereNull('revoked_at')->count());
        $service = app(DevicePairingService::class);
        $code = $service->challenge($this->admin->id);
        $this->postJson('/api/v1/devices/pair', ['pairing_code' => $code, 'device_name' => 'Duplicate', 'installation_id' => $installation, 'app_version' => '1', 'android_version' => '16'])->assertConflict()->assertJsonPath('error.code', 'DEVICE_ALREADY_PAIRED');
        $service->revoke($first);
        $this->phone($installation);
        $this->assertSame(2, GatewayDevice::whereNull('revoked_at')->count());
    }

    public function test_each_phone_claims_only_its_pinned_job_and_only_one_at_a_time(): void
    {
        [$a] = $this->phone();
        [$b] = $this->phone();
        $ma = $this->message($a);
        $mb = $this->message($b);
        $dispatch = app(SmsDispatchService::class);
        $this->assertSame($mb->id, $dispatch->claim($b)['id']);
        $this->assertSame($ma->id, $dispatch->claim($a)['id']);
        $this->message($a);
        $this->assertNull($dispatch->claim($a));
        $this->assertSame($a->id, $ma->fresh()->device_id);
        $this->assertSame($b->id, $mb->fresh()->device_id);
    }

    public function test_any_ready_job_can_be_claimed_once_and_pinned_expiry_preserves_target(): void
    {
        [$a] = $this->phone();
        [$b] = $this->phone();
        $dispatch = app(SmsDispatchService::class);
        $shared = $this->message();
        $this->assertSame($shared->id, $dispatch->claim($b)['id']);
        $this->assertNull($dispatch->claim($a));
        $pinned = $this->message($a);
        $dispatch->claim($a);
        $this->travel(61)->seconds();
        app(SmsStateMachine::class)->maintain();
        $this->assertSame($a->id, $pinned->fresh()->requested_device_id);
        $this->assertNull($pinned->fresh()->device_id);
        $dispatch->claim($b);
        $this->assertSame('queued', $pinned->fresh()->status);
        $this->assertSame($pinned->id, $dispatch->claim($a)['id']);
    }

    public function test_pause_blocks_claim_and_start_but_keeps_heartbeat_and_callbacks(): void
    {
        [$device,$token] = $this->phone();
        $m = $this->message($device);
        $service = app(DevicePairingService::class);
        app(SmsDispatchService::class)->claim($device);
        $service->update($device, ['display_name' => 'Reception', 'paused' => true]);
        $this->withToken($token)->postJson('/api/v1/device/jobs/'.$m->id.'/start', $this->event($m))->assertForbidden()->assertJsonPath('error.code', 'SENDING_DISABLED');
        $this->postJson('/api/v1/device/heartbeat', ['device_id' => $device->id, 'app_version' => '1', 'android_version' => '16', 'battery_pct' => 80, 'sms_permission_granted' => true, 'gateway_active' => true, 'sim_label' => 'SIM 1'])->assertOk()->assertJsonPath('device_status', 'paused')->assertJsonPath('sending_enabled', false);
        $service->update($device, ['display_name' => 'Reception', 'paused' => false]);
        $this->postJson('/api/v1/device/jobs/'.$m->id.'/start', $this->event($m))->assertOk();
        $service->update($device, ['display_name' => 'Reception', 'paused' => true]);
        $this->postJson('/api/v1/device/jobs/'.$m->id.'/events', [...$this->event($m), 'event_type' => 'sms_sent', 'result_code' => 'RESULT_OK'])->assertOk();
        $this->message($device);
        $this->assertNull(app(SmsDispatchService::class)->claim($device));
        $this->assertDatabaseHas('audit_logs', ['action' => 'device.paused', 'entity_id' => $device->id]);
    }

    public function test_other_phone_cannot_start_report_or_reconcile_pinned_job(): void
    {
        [$a] = $this->phone();
        [$b,$token] = $this->phone();
        $m = $this->message($a);
        app(SmsDispatchService::class)->claim($a);
        $this->withToken($token)->postJson('/api/v1/device/jobs/'.$m->id.'/start', $this->event($m))->assertConflict();
        $this->postJson('/api/v1/device/jobs/'.$m->id.'/events', [...$this->event($m), 'event_type' => 'sms_sent', 'result_code' => 'RESULT_OK'])->assertConflict();
        $this->getJson('/api/v1/device/jobs/'.$m->id)->assertNotFound();
    }

    public function test_shared_spacing_and_cap_are_enforced_at_start_across_devices(): void
    {
        [$a,$ta] = $this->phone();
        [$b,$tb] = $this->phone();
        $ma = $this->message($a);
        $mb = $this->message($b);
        $dispatch = app(SmsDispatchService::class);
        $dispatch->claim($a);
        $dispatch->claim($b);
        $this->withToken($ta)->postJson('/api/v1/device/jobs/'.$ma->id.'/start', $this->event($ma))->assertOk();
        $this->withToken($tb)->postJson('/api/v1/device/jobs/'.$mb->id.'/start', $this->event($mb))->assertStatus(429);
        $this->travel(61)->seconds();
        app(SmsStateMachine::class)->maintain();
        $dispatch->claim($b);
        app(GatewaySettings::class)->save(['daily_cap' => 1]);
        $this->withToken($tb)->postJson('/api/v1/device/jobs/'.$mb->id.'/start', $this->event($mb))->assertStatus(429);
        $this->assertSame('leased', $mb->fresh()->status);
    }

    public function test_target_is_idempotent_and_revocation_never_reroutes_to_other_phone(): void
    {
        [$a] = $this->phone();
        [$b] = $this->phone();
        $key = (string) Str::uuid();
        $m = $this->message($a, $key);
        $this->assertSame($m->id, $this->message($a, $key)->id);
        $this->actingAs($this->admin)->postJson('/api/v1/admin/messages', ['destination_e164' => '+919876543210', 'body' => 'Private message content', 'consent_reference' => 'consent-record', 'requested_device_id' => $b->id], ['Idempotency-Key' => $key])->assertConflict();
        app(DevicePairingService::class)->revoke($a);
        $this->assertNull(app(SmsDispatchService::class)->claim($b));
        $this->assertSame('queued', $m->fresh()->status);
        $this->assertSame($m->id, $this->message($a, $key)->id);
        $this->postJson('/api/v1/admin/messages', ['destination_e164' => '+919876543210', 'body' => 'new', 'consent_reference' => 'consent-record', 'requested_device_id' => $a->id], ['Idempotency-Key' => (string) Str::uuid()])->assertUnprocessable();
    }

    public function test_live_fragments_are_admin_only_filtered_and_do_not_expose_message_content(): void
    {
        [$a] = $this->phone();
        [$b] = $this->phone();
        $ma = $this->message($a);
        $mb = $this->message($b);
        $this->getJson('/messages?live=1')->assertUnauthorized();
        $this->actingAs(User::factory()->create())->getJson('/messages?live=1')->assertForbidden();
        $this->actingAs($this->admin);
        foreach (['/', '/devices', '/messages', '/messages/'.$ma->id] as $path) {
            $r = $this->getJson($path.'?live=1')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertJsonStructure(['updated_at', 'regions']);
            $this->assertStringNotContainsString('Private message content', $r->getContent());
            $this->assertStringNotContainsString('credential_hash', $r->getContent());
        }
        $r = $this->getJson('/messages?live=1&device='.$a->id)->assertOk();
        $this->assertStringContainsString($ma->id, $r->json('regions.messages'));
        $this->assertStringNotContainsString($mb->id, $r->json('regions.messages'));
        $this->get('/devices/'.$a->id.'/edit')->assertOk();
        $this->get('/messages/create')->assertOk()->assertSee($a->id)->assertSee($b->id);
    }

    public function test_device_management_authorization_validation_and_audit(): void
    {
        [$a] = $this->phone();
        $this->actingAs(User::factory()->create())->patchJson('/devices/'.$a->id, ['display_name' => 'Office', 'paused' => true])->assertForbidden();
        $this->actingAs($this->admin)->patchJson('/devices/'.$a->id, ['display_name' => '', 'paused' => true])->assertUnprocessable();
        $this->patch('/devices/'.$a->id, ['display_name' => 'Reception', 'paused' => true])->assertRedirect('/devices');
        $this->assertNotNull($a->fresh()->paused_at);
        $this->assertDatabaseHas('audit_logs',['action' => 'device.updated', 'entity_id' => $a->id]);
    }
}
