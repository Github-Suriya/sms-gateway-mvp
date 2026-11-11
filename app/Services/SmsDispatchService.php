<?php

namespace App\Services;

use App\Exceptions\ProtocolException;
use App\Models\GatewayDevice;
use App\Models\SmsMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SmsDispatchService
{
    public function __construct(private GatewaySettings $settings, private RecipientPolicy $recipients, private SmsStateMachine $states) {}

    public function create(int $admin, string $key, array $data): SmsMessage
    {
        return DB::transaction(function () use ($admin, $key, $data) {
            $s = $this->settings->locked();
            $target = $data['requested_device_id'] ?? null;
            $payload = [$data['destination_e164'], $data['body'], $data['consent_reference']];
            // Keep existing hashes valid for legacy and "Any ready device" requests.
            if ($target !== null) {
                $payload[] = $target;
            }
            $hash = hash_hmac('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE), config('app.key'));
            $existing = SmsMessage::where('created_by', $admin)->where('idempotency_key', $key)->first();
            if ($existing) {
                if (! hash_equals($existing->payload_hash, $hash)) {
                    throw new ProtocolException('IDEMPOTENCY_CONFLICT', 409, 'Key was used with another payload.');
                }

                return $existing;
            }
            if (! $s['sending_enabled']) {
                throw new ProtocolException('SENDING_DISABLED', 403, 'Enable sending after recording compliance confirmation.');
            }
            if ($target !== null && ! GatewayDevice::whereKey($target)->whereNull('revoked_at')->exists()) {
                throw new ProtocolException('VALIDATION_ERROR', 422, 'Choose a paired, non-revoked sender.');
            }
            $this->recipients->check($data['destination_e164'], $s);
            if (mb_strlen($data['body']) > $s['body_max_chars']) {
                throw new ProtocolException('VALIDATION_ERROR', 422, 'Message exceeds configured character limit.');
            }
            [$encoding,$segments] = SmsEncoding::estimate($data['body']);
            $message = SmsMessage::create([...$data, 'created_by' => $admin, 'idempotency_key' => $key, 'payload_hash' => $hash, 'encoding_estimate' => $encoding, 'segment_estimate' => $segments, 'status' => 'queued', 'queued_at' => now()]);
            $this->states->history($message, 'queued');
            Audit::record('message.created', 'message', $message->id);

            return $message;
        });
    }

    public function claim(GatewayDevice $device): ?array
    {
        return DB::transaction(function () use ($device) {
            $s = $this->settings->locked();
            $device->refresh();
            if ($device->revoked_at) {
                throw new ProtocolException('DEVICE_REVOKED', 403, 'Device revoked.');
            }
            $this->states->expireLocked();
            if (! $s['sending_enabled'] || $device->readiness() !== 'Ready') {
                return null;
            }
            if (SmsMessage::where('device_id', $device->id)->whereIn('status', ['leased', 'sending'])->exists()) {
                return null;
            }
            if (! $this->states->withinLimits($device, $s)) {
                return null;
            }
            $message = SmsMessage::where('status', 'queued')
                ->where(fn ($q) => $q->whereNull('requested_device_id')->orWhere('requested_device_id', $device->id))
                ->whereNotIn('destination_e164', DB::table('suppressed_numbers')->select('destination_e164'))
                ->orderBy('queued_at')->orderBy('id')->lockForUpdate()->get()
                ->first(fn ($m) => $this->recipients->allowed($m->destination_e164, $s));
            if (! $message) {
                return null;
            }
            $message->update(['status' => 'leased', 'device_id' => $device->id, 'lease_id' => (string) Str::uuid(), 'leased_at' => now(), 'lease_expires_at' => now()->addSeconds(60), 'attempt_count' => $message->attempt_count + 1, 'last_event_at' => now()]);
            $this->states->history($message, 'leased');

            return ['id' => $message->id, 'lease_id' => $message->lease_id, 'lease_expires_at' => $message->lease_expires_at->toISOString(), 'destination_e164' => $message->destination_e164, 'body' => $message->body, 'subscription_preference' => 'user_selected_sim', 'created_at' => $message->created_at->toISOString()];
        });
    }
}
