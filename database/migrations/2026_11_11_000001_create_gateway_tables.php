<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->boolean('is_admin')->default(false));
        Schema::create('settings', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->json('value');
        });
        DB::table('settings')->insert(['key' => 'gateway', 'value' => json_encode([
            'sending_enabled' => false, 'compliance_reference' => '', 'daily_cap' => 30,
            'min_spacing_seconds' => 60, 'allowed_countries' => ['IN'],
            'poll_interval_seconds' => 15, 'heartbeat_interval_seconds' => 30,
            'retention_days' => 30, 'body_max_chars' => 1000,
        ])]);
        Schema::create('gateway_devices', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('display_name');
            $t->uuid('public_device_id')->index();
            $t->char('credential_hash', 64)->unique();
            $t->unsignedInteger('credential_version')->default(1);
            $t->timestamp('paired_at');
            $t->timestamp('revoked_at')->nullable();
            $t->timestamp('last_seen_at')->nullable()->index();
            $t->string('app_version');
            $t->string('android_version');
            $t->unsignedTinyInteger('battery_pct')->nullable();
            $t->string('sim_label')->nullable();
            $t->json('capabilities_json')->nullable();
            $t->timestamps();
        });
        Schema::create('pairing_challenges', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->char('code_hash', 64)->unique();
            $t->timestamp('expires_at');
            $t->timestamp('used_at')->nullable();
            $t->foreignId('created_by')->constrained('users');
            $t->foreignUuid('device_id')->nullable()->constrained('gateway_devices');
            $t->unsignedInteger('attempts')->default(0);
            $t->timestamps();
        });
        Schema::create('sms_messages', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('destination_e164', 16);
            $t->text('body')->nullable();
            $t->string('body_preview')->default('[encrypted]');
            $t->string('encoding_estimate');
            $t->unsignedInteger('segment_estimate');
            $t->string('status')->default('queued');
            $t->uuid('idempotency_key');
            $t->char('payload_hash', 64);
            $t->text('consent_reference')->nullable();
            $t->foreignUuid('device_id')->nullable()->constrained('gateway_devices');
            $t->foreignId('created_by')->constrained('users');
            $t->uuid('lease_id')->nullable();
            foreach (['queued_at', 'leased_at', 'lease_expires_at', 'started_at', 'sent_at', 'delivered_at', 'failed_at', 'last_event_at', 'purged_at'] as $name) {
                $t->timestamp($name)->nullable();
            }
            $t->string('failure_code')->nullable();
            $t->string('failure_detail_redacted')->nullable();
            $t->unsignedInteger('attempt_count')->default(0);
            $t->timestamps();
            $t->unique(['created_by', 'idempotency_key']);
            $t->index(['status', 'queued_at']);
            $t->index(['device_id', 'status']);
            $t->index('lease_expires_at');
        });
        Schema::create('sms_events', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('sms_message_id')->constrained('sms_messages');
            $t->foreignUuid('gateway_device_id')->nullable()->constrained('gateway_devices');
            $t->uuid('event_id');
            $t->string('event_type');
            $t->timestamp('occurred_at');
            $t->timestamp('received_at')->useCurrent(); // <-- Added default
            $t->json('sanitized_metadata_json');
            $t->char('payload_hash', 64)->nullable();
            $t->json('response_json')->nullable();
            $t->unique(['gateway_device_id', 'event_id']);
        });
        Schema::create('suppressed_numbers', function (Blueprint $t) {
            $t->id();
            $t->string('destination_e164', 16)->unique();
            $t->string('reason');
            $t->timestamps();
        });
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('actor')->nullable()->constrained('users');
            $t->string('action');
            $t->string('entity_type')->nullable();
            $t->string('entity_id')->nullable();
            $t->json('metadata');
            $t->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        foreach (['audit_logs', 'suppressed_numbers', 'sms_events', 'sms_messages', 'pairing_challenges', 'gateway_devices', 'settings'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('is_admin'));
    }
};
