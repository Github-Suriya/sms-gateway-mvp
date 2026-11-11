<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class SmsEvent extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['sanitized_metadata_json' => 'array', 'response_json' => 'array', 'received_at' => 'datetime', 'occurred_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Events are immutable.'));
        static::deleting(fn () => throw new \LogicException('Events are immutable.'));
    }
}
