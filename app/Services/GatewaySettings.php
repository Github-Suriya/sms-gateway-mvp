<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class GatewaySettings
{
    // Every mutating operation takes this lock FIRST, preserving installation-wide quotas across devices.
    public function locked(): array
    {
        return json_decode(DB::table('settings')->where('key', 'gateway')->lockForUpdate()->value('value'), true);
    }

    public function get(): array
    {
        return json_decode(DB::table('settings')->where('key', 'gateway')->value('value'), true);
    }

    public function config(): array
    {
        return array_intersect_key($this->get(), array_flip(['poll_interval_seconds', 'heartbeat_interval_seconds']));
    }

    public function save(array $data): void
    {
        DB::transaction(function () use ($data) {
            $old = $this->locked();
            DB::table('settings')->where('key', 'gateway')->update(['value' => json_encode(array_replace($old, $data))]);
            Audit::record('settings.updated');
        });
    }
}
