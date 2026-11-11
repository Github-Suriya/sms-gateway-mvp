<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class GatewayDevice extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $hidden = ['credential_hash'];

    protected function casts(): array
    {
        return ['paired_at' => 'datetime', 'revoked_at' => 'datetime', 'paused_at' => 'datetime', 'last_seen_at' => 'datetime', 'capabilities_json' => 'array'];
    }

    public function readiness(): string
    {
        return match (true) {
            $this->revoked_at !== null => 'Revoked',
            $this->paused_at !== null => 'Paused by admin',
            $this->last_seen_at === null => 'Waiting for first heartbeat',
            $this->last_seen_at->lte(now()->subSeconds(90)) => 'Offline / stale heartbeat',
            ! ($this->capabilities_json['sms_permission_granted'] ?? false) => 'SMS permission needed',
            ! ($this->capabilities_json['gateway_active'] ?? false) => 'Stopped on phone',
            ! $this->sim_label => 'Select a SIM on phone',
            default => 'Ready',
        };
    }
}
