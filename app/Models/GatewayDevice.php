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
        return ['paired_at' => 'datetime', 'revoked_at' => 'datetime', 'last_seen_at' => 'datetime', 'capabilities_json' => 'array'];
    }
}
