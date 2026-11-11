<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ProtocolException;
use App\Http\Controllers\Controller;
use App\Http\Requests\EventRequest;
use App\Http\Requests\HeartbeatRequest;
use App\Http\Requests\PairRequest;
use App\Http\Requests\StartRequest;
use App\Models\SmsMessage;
use App\Services\DevicePairingService;
use App\Services\GatewaySettings;
use App\Services\SmsDispatchService;
use App\Services\SmsStateMachine;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DeviceController extends Controller
{
    public function pair(PairRequest $r, DevicePairingService $service)
    {
        return response()->json($service->pair($r->validated()), 201);
    }

    public function heartbeat(HeartbeatRequest $r, GatewaySettings $settings)
    {
        $device = $r->attributes->get('device');
        abort_unless($r->validated('device_id') === $device->id, 403);
        DB::transaction(function () use ($settings, $device, $r) {
            $settings->locked();
            $device->refresh();
            if ($device->revoked_at) {
                throw new ProtocolException('DEVICE_REVOKED', 403, 'Device revoked.');
            }
            $device->update([...$r->safe()->only(['app_version', 'android_version', 'battery_pct', 'sim_label']), 'last_seen_at' => now(), 'capabilities_json' => $r->safe()->only(['sms_permission_granted', 'gateway_active', 'network_type'])]);
        });

        return ['server_time' => now()->toISOString(), 'device_name' => $device->display_name, 'device_status' => $device->paused_at ? 'paused' : 'active', 'sending_enabled' => (bool) $settings->get()['sending_enabled'] && ! $device->paused_at, 'config' => $settings->config()];
    }

    public function next(Request $r, SmsDispatchService $service, GatewaySettings $settings)
    {
        return ['server_time' => now()->toISOString(), 'job' => $service->claim($r->attributes->get('device')), 'retry_after_seconds' => $settings->get()['poll_interval_seconds']];
    }

    public function start(StartRequest $r, string $job, SmsStateMachine $service)
    {
        return $service->report($r->attributes->get('device'), $job, $r->validated(), true);
    }

    public function event(EventRequest $r, string $job, SmsStateMachine $service)
    {
        return $service->report($r->attributes->get('device'), $job, $r->validated());
    }

    public function show(Request $r, string $job)
    {
        $m = SmsMessage::where('device_id', $r->attributes->get('device')->id)->findOrFail($job);

        return ['job_id' => $m->id, 'status' => $m->status, 'lease_id' => $m->lease_id, 'last_event_at' => $m->last_event_at?->toISOString()];
    }
}
