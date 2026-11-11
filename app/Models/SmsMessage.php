<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class SmsMessage extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $hidden = ['body', 'payload_hash', 'consent_reference'];

    public function device()
    {
        return $this->belongsTo(GatewayDevice::class, 'device_id');
    }

    public function requestedDevice()
    {
        return $this->belongsTo(GatewayDevice::class, 'requested_device_id');
    }

    protected function casts(): array
    {
        return ['body' => 'encrypted', 'consent_reference' => 'encrypted', ...array_fill_keys(['queued_at', 'leased_at', 'lease_expires_at', 'started_at', 'sent_at', 'delivered_at', 'failed_at', 'last_event_at', 'purged_at'], 'datetime')];
    }

    public function events()
    {
        return $this->hasMany(SmsEvent::class)->orderBy('received_at');
    }

    public function maskedDestination(): string
    {
        return substr($this->destination_e164, 0, 3).'••••••'.substr($this->destination_e164, -2);
    }
}
