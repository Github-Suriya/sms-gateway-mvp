<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
while (microtime(true) < (float) getenv('CLAIM_START_AT')) {
    usleep(1000);
}
$request = Request::create('/api/v1/device/jobs/next', 'GET', [], [], [], ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.getenv('CLAIM_TOKEN')]);
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$response = $kernel->handle($request);
$data = json_decode($response->getContent(), true);
echo json_encode(['http' => $response->getStatusCode(), 'job_id' => $data['job']['id'] ?? null, 'error' => $data['error']['code'] ?? null]);
$kernel->terminate($request, $response);
