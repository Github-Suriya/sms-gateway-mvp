<?php

namespace App\Jobs;

use App\Models\SmsMessage;
use App\Services\Audit;
use App\Services\GatewaySettings;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class PruneMessageContent implements ShouldQueue
{
    use Queueable;

    public function handle(GatewaySettings $settings): void
    {
        DB::transaction(function () use ($settings) {
            $s = $settings->locked();
            // Preserve non-content idempotency tombstones and immutable events to prevent replay.
            $count = SmsMessage::whereNull('purged_at')->where('created_at', '<', now()->subDays($s['retention_days']))->whereIn('status', ['sent', 'delivered', 'failed', 'unknown', 'cancelled'])->update(['body' => null, 'consent_reference' => null, 'destination_e164' => '[purged]', 'body_preview' => '[purged]', 'purged_at' => now()]);
            if ($count) {
                Audit::record('retention.content_purged');
            }
        });
    }
}
