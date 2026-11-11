<?php

use App\Models\GatewayDevice;
use App\Models\User;
use App\Services\DevicePairingService;
use App\Services\GatewaySettings;
use App\Services\SmsDispatchService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

// Run only on an isolated, disposable MySQL database ending in _test.
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (config('database.default') !== 'mysql' || ! str_ends_with(config('database.connections.mysql.database'), '_test') || ! in_array('--reset-test-database', $argv, true)) {
    fwrite(STDERR, "Requires MySQL, a database ending in _test and --reset-test-database.\n");
    exit(1);
}
Artisan::call('migrate:fresh', ['--force' => true]);
$admin = User::factory()->create(['is_admin' => true]);
app(GatewaySettings::class)->save(['sending_enabled' => true, 'compliance_reference' => 'automated mock only']);
$pairing = app(DevicePairingService::class);
$pair = $pairing->pair(['pairing_code' => $pairing->challenge($admin->id), 'device_name' => 'Concurrent mock', 'installation_id' => (string) Str::uuid(), 'app_version' => 'test', 'android_version' => 'mock']);
GatewayDevice::find($pair['device_id'])->update(['last_seen_at' => now(), 'sim_label' => 'mock', 'capabilities_json' => ['gateway_active' => true, 'sms_permission_granted' => true]]);
$m = app(SmsDispatchService::class)->create($admin->id, (string) Str::uuid(), ['destination_e164' => '+919876543210', 'body' => 'Concurrency mock; no physical SMS', 'consent_reference' => 'automated-test']);
$workers = [];
$start = (string) (microtime(true) + 3);
for ($i = 0; $i < 6; $i++) {
    $worker = new Process([PHP_BINARY, __DIR__.'/claim-worker.php'], dirname(__DIR__), ['CLAIM_TOKEN' => $pair['device_token'], 'CLAIM_START_AT' => $start]);
    $worker->start();
    $workers[] = $worker;
}
$claims = 0;
foreach ($workers as $worker) {
    $worker->wait();
    $result = json_decode($worker->getOutput(), true);
    if (! $worker->isSuccessful() || ($result['http'] ?? 0) !== 200) {
        fwrite(STDERR, 'Worker failed: '.($result['error'] ?? 'process error')."\n");
        exit(1);
    }
    if ($result['job_id'] !== null) {
        if ($result['job_id'] !== $m->id) {
            exit(1);
        } $claims++;
    }
}
if ($claims !== 1 || $m->fresh()->attempt_count !== 1) {
    fwrite(STDERR, "Duplicate claim detected\n");
    exit(1);
}
echo "PASS: six concurrent HTTP-kernel polls, one lease, five empty responses.\n";

// Independent senders must each claim their own job, never each other's.
$pairs = [];
$expected = [];
for ($i = 0; $i < 2; $i++) {
    $p = $pairing->pair(['pairing_code' => $pairing->challenge($admin->id), 'device_name' => 'Pinned mock '.$i, 'installation_id' => (string) Str::uuid(), 'app_version' => 'test', 'android_version' => 'mock']);
    GatewayDevice::find($p['device_id'])->update(['last_seen_at' => now(), 'sim_label' => 'mock', 'capabilities_json' => ['gateway_active' => true, 'sms_permission_granted' => true]]);
    $job = app(SmsDispatchService::class)->create($admin->id, (string) Str::uuid(), ['destination_e164' => '+919876543210', 'body' => 'Pinned concurrency mock', 'consent_reference' => 'test-only', 'requested_device_id' => $p['device_id']]);
    $pairs[] = $p;
    $expected[] = $job->id;
}
$workers = [];
$start = (string) (microtime(true) + 3);
for ($i = 0; $i < 6; $i++) {
    $worker = new Process([PHP_BINARY, __DIR__.'/claim-worker.php'], dirname(__DIR__), ['CLAIM_TOKEN' => $pairs[$i % 2]['device_token'], 'CLAIM_START_AT' => $start]);
    $worker->start();
    $workers[] = [$worker, $i % 2];
}
$claimed = [];
foreach ($workers as [$worker,$owner]) {
    $worker->wait();
    $result = json_decode($worker->getOutput(), true);
    if (! $worker->isSuccessful() || ($result['http'] ?? 0) !== 200) {
        fwrite(STDERR, "Multi-device worker failed.\n");
        exit(1);
    }
    if ($result['job_id'] !== null) {
        if ($result['job_id'] !== $expected[$owner] || in_array($result['job_id'], $claimed, true)) {
            fwrite(STDERR, "Wrong device or duplicate lease.\n");
            exit(1);
        }
        $claimed[] = $result['job_id'];
    }
}
if (count($claimed) !== 2) {
    fwrite(STDERR, "Expected one lease per device.\n");
    exit(1);
}
echo "PASS: six concurrent polls across two additional phones, exactly one correctly pinned lease per phone.\n";
