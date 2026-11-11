<?php

namespace App\Services;

use App\Exceptions\ProtocolException;
use App\Models\GatewayDevice;
use App\Models\SmsMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DevicePairingService
{
    public function __construct(private GatewaySettings $settings) {}

    public function challenge(int $admin): string
    {
        return DB::transaction(function () use ($admin) {
            $this->settings->locked();
            DB::table('pairing_challenges')->whereNull('used_at')->update(['used_at' => now()]);
            $code = (string) random_int(10000000, 99999999);
            DB::table('pairing_challenges')->insert(['id' => (string) Str::uuid(), 'code_hash' => hash('sha256', $code), 'expires_at' => now()->addMinutes(5), 'created_by' => $admin, 'created_at' => now(), 'updated_at' => now()]);
            Audit::record('pairing.created');

            return $code;
        });
    }

    public function pair(array $data): array
    {
        $result = DB::transaction(function () use ($data) {
            $this->settings->locked();
            $challenge = DB::table('pairing_challenges')->whereNull('used_at')->orderByDesc('created_at')->lockForUpdate()->first();
            if (! $challenge) {
                return new ProtocolException('INVALID_PAIRING_CODE', 401, 'Invalid pairing code.');
            }
            if (now()->greaterThanOrEqualTo($challenge->expires_at)) {
                return new ProtocolException('PAIRING_EXPIRED', 410, 'Pairing challenge expired.');
            }
            if ($challenge->attempts >= 5) {
                return new ProtocolException('INVALID_PAIRING_CODE', 401, 'Generate a new pairing challenge.');
            }
            if (! hash_equals($challenge->code_hash, hash('sha256', $data['pairing_code']))) {
                DB::table('pairing_challenges')->where('id', $challenge->id)->increment('attempts');

                return new ProtocolException('INVALID_PAIRING_CODE', 401, 'Invalid pairing code.');
            }
            if (GatewayDevice::whereNull('revoked_at')->where('public_device_id', $data['installation_id'])->exists()) {
                return new ProtocolException('DEVICE_ALREADY_PAIRED', 409, 'This app installation is already paired. Revoke its previous device before re-pairing.');
            }
            $token = bin2hex(random_bytes(32));
            $device = GatewayDevice::create(['display_name' => $data['device_name'], 'public_device_id' => $data['installation_id'], 'credential_hash' => hash('sha256', $token), 'paired_at' => now(), 'app_version' => $data['app_version'], 'android_version' => $data['android_version']]);
            DB::table('pairing_challenges')->where('id', $challenge->id)->update(['used_at' => now(), 'device_id' => $device->id]);
            Audit::record('device.paired', 'device', $device->id);

            return ['device_id' => $device->id, 'device_token' => $token, 'token_type' => 'Bearer', 'server_time' => now()->toISOString(), 'config' => $this->settings->config()];
        });
        if ($result instanceof ProtocolException) {
            throw $result;
        }

        return $result;
    }

    public function revoke(GatewayDevice $device): void
    {
        DB::transaction(function () use ($device) {
            $this->settings->locked();
            $device->refresh()->update(['revoked_at' => now()]);
            foreach (SmsMessage::where('device_id', $device->id)->whereIn('status', ['leased', 'sending'])->lockForUpdate()->get() as $message) {
                $message->update(['status' => 'unknown', 'failure_code' => 'DEVICE_REVOKED', 'last_event_at' => now()]);
                app(SmsStateMachine::class)->history($message, 'device_revoked');
            }
            Audit::record('device.revoked', 'device', $device->id);
        });
    }

    public function update(GatewayDevice $device, array $data): void
    {
        DB::transaction(function () use ($device, $data) {
            $this->settings->locked();
            $device->refresh();
            if ($device->revoked_at) {
                throw new ProtocolException('DEVICE_REVOKED', 403, 'A revoked device cannot be edited.');
            }
            $paused = (bool) $data['paused'];
            $wasPaused = $device->paused_at !== null;
            $device->update(['display_name' => $data['display_name'], 'paused_at' => $paused ? ($device->paused_at ?? now()) : null]);
            Audit::record('device.updated', 'device', $device->id);
            if ($paused !== $wasPaused) {
                Audit::record($paused ? 'device.paused' : 'device.resumed', 'device', $device->id);
            }
        });
    }
}
