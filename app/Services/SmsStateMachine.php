<?php

namespace App\Services;

use App\Exceptions\ProtocolException;
use App\Models\GatewayDevice;
use App\Models\SmsEvent;
use App\Models\SmsMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SmsStateMachine
{
    public function __construct(private GatewaySettings $settings, private RecipientPolicy $recipients) {}

    public function history(SmsMessage $message, string $type): void
    {
        SmsEvent::create(['sms_message_id' => $message->id, 'gateway_device_id' => $message->device_id, 'event_id' => (string) Str::uuid(), 'event_type' => $type, 'occurred_at' => now(), 'received_at' => now(), 'sanitized_metadata_json' => []]);
    }

    public function withinLimits(GatewayDevice $device, array $s): bool
    {
        // Installation-wide limits remain effective across revocation/re-pairing and count failures/unknowns.
        if (SmsMessage::where('started_at', '>=', now()->startOfDay())->count() >= $s['daily_cap']) {
            return false;
        }

        return ! SmsMessage::where('started_at', '>', now()->subSeconds($s['min_spacing_seconds']))->exists();
    }

    public function expireLocked(): void
    {
        foreach (SmsMessage::where('status', 'leased')->where('lease_expires_at', '<=', now())->lockForUpdate()->get() as $m) {
            $m->update(['status' => 'queued', 'lease_id' => null, 'device_id' => null, 'lease_expires_at' => null, 'last_event_at' => now()]);
            $this->history($m, 'lease_expired');
        }
        foreach (SmsMessage::where('status', 'sending')->where('started_at', '<=', now()->subMinutes(10))->lockForUpdate()->get() as $m) {
            $m->update(['status' => 'unknown', 'failure_code' => 'CALLBACK_TIMEOUT', 'last_event_at' => now()]);
            $this->history($m, 'sending_timeout');
        }
    }

    public function maintain(): void
    {
        DB::transaction(function () {
            $this->settings->locked();
            $this->expireLocked();
        });
    }

    public function report(GatewayDevice $device, string $id, array $data, bool $start = false): array
    {
        return DB::transaction(function () use ($device, $id, $data, $start) {
            $s = $this->settings->locked();
            $device->refresh();
            if ($device->revoked_at) {
                throw new ProtocolException('DEVICE_REVOKED', 403, 'Device revoked.');
            }
            $message = SmsMessage::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($message->device_id !== $device->id) {
                throw new ProtocolException('STALE_LEASE', 409, 'Job is not assigned to this device.');
            }
            $type = $start ? 'start' : $data['event_type'];
            $normalized = [$id, $type, $data['lease_id'], $data['occurred_at'], $data['result_code'] ?? null, $data['failure_code'] ?? null, $data['metadata']['parts_total'] ?? null];
            $hash = hash('sha256', json_encode($normalized));
            $existing = SmsEvent::where('gateway_device_id', $device->id)->where('event_id', $data['event_id'])->first();
            if ($existing) {
                if ($existing->payload_hash !== $hash) {
                    throw new ProtocolException('EVENT_ID_CONFLICT', 409, 'Event ID was used with another payload.');
                }

                return $existing->response_json;
            }
            if ($message->lease_id !== $data['lease_id'] || ($start && (! $message->lease_expires_at || $message->lease_expires_at->lte(now())))) {
                throw new ProtocolException('STALE_LEASE', 409, 'Lease is stale.');
            }
            $target = match ($type) {
                'start' => 'sending','sms_sent' => 'sent','sms_send_failed' => 'failed','sms_delivered' => 'delivered','sms_delivery_failed' => 'unknown'
            };
            $source = match ($type) {
                'start' => 'leased','sms_sent','sms_send_failed' => 'sending','sms_delivered','sms_delivery_failed' => 'sent'
            };
            if ($message->status !== $source) {
                throw new ProtocolException('INVALID_TRANSITION', 409, 'This event is not allowed in the current state.');
            }
            if ($start) {
                if (! $s['sending_enabled'] || $device->paused_at) {
                    throw new ProtocolException('SENDING_DISABLED', 403, 'Sending is disabled.');
                }
                $this->recipients->check($message->destination_e164, $s);
                if (! $this->withinLimits($device, $s)) {
                    throw new ProtocolException('RATE_LIMITED', 429, 'Daily cap or minimum spacing reached.');
                }
            }
            $updates = ['status' => $target, 'last_event_at' => now()];
            $timestamp = match ($target) {
                'sending' => 'started_at','sent' => 'sent_at','failed' => 'failed_at','delivered' => 'delivered_at',default => null
            };
            if ($timestamp) {
                $updates[$timestamp] = now();
            }
            if (in_array($type, ['sms_send_failed', 'sms_delivery_failed'])) {
                $updates['failure_code'] = $data['failure_code'] ?? ($type === 'sms_delivery_failed' ? 'DELIVERY_FAILED' : 'GENERIC_FAILURE');
            }
            $message->update($updates);
            $response = ['job_id' => $id, 'status' => $target, $start ? 'accepted' : 'event_accepted' => true];
            SmsEvent::create(['sms_message_id' => $id, 'gateway_device_id' => $device->id, 'event_id' => $data['event_id'], 'event_type' => $type, 'occurred_at' => $data['occurred_at'], 'received_at' => now(), 'sanitized_metadata_json' => array_filter(['result_code' => $data['result_code'] ?? null, 'failure_code' => $data['failure_code'] ?? null, 'parts_total' => $data['metadata']['parts_total'] ?? null], fn ($v) => $v !== null), 'payload_hash' => $hash, 'response_json' => $response]);

            return $response;
        });
    }

    public function cancel(SmsMessage $message): void
    {
        DB::transaction(function () use ($message) {
            $this->settings->locked();
            $message->refresh();
            if ($message->status !== 'queued') {
                throw new ProtocolException('INVALID_TRANSITION', 409, 'Only queued messages can be cancelled.');
            }
            $message->update(['status' => 'cancelled', 'last_event_at' => now()]);
            $this->history($message, 'cancelled');
            Audit::record('message.cancelled', 'message', $message->id);
        });
    }
}
