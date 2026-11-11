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
            if (GatewayDevice::whereNull('revoked_at')->exists()) {
                throw new ProtocolException('DEVICE_ALREADY_PAIRED', 409, 'Revoke the current device first.');
            }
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
            if (GatewayDevice::whereNull('revoked_at')->exists()) {
                return new ProtocolException('DEVICE_ALREADY_PAIRED', 409, 'A device is already paired.');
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
            Audit::record('device.revoked','device',$device->id);
        });
    }
}
