<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gateway_devices', function (Blueprint $table) {
            $table->timestamp('paused_at')->nullable();
        });
        Schema::table('sms_messages', function (Blueprint $table) {
            // Routing intent is distinct from the device holding the current/last lease.
            $table->foreignUuid('requested_device_id')->nullable()->constrained('gateway_devices');
            $table->index(['requested_device_id', 'status', 'queued_at'], 'sms_requested_queue');
        });
    }

    public function down(): void
    {
        Schema::table('sms_messages', function (Blueprint $table) {
            $table->dropIndex('sms_requested_queue');
            $table->dropConstrainedForeignId('requested_device_id');
        });
        Schema::table('gateway_devices', fn (Blueprint $table) => $table->dropColumn('paused_at'));
    }
};
