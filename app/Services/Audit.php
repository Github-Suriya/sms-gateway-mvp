<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class Audit
{
    public static function record(string $action, ?string $entity = null, ?string $id = null): void
    {
        DB::table('audit_logs')->insert(['actor' => auth()->id(), 'action' => $action, 'entity_type' => $entity, 'entity_id' => $id, 'metadata' => '{}', 'created_at' => now()]);
    }
}
