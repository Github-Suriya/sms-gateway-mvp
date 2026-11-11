<?php

use App\Http\Controllers\Api\V1\DeviceController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('devices/pair', [DeviceController::class, 'pair'])->middleware('throttle:pairing');
    Route::prefix('device')->middleware(['device', 'throttle:device'])->group(function () {
        Route::post('heartbeat', [DeviceController::class, 'heartbeat']);
        Route::get('jobs/next', [DeviceController::class, 'next']);
        Route::get('jobs/{job}', [DeviceController::class, 'show'])->whereUuid('job');
        Route::post('jobs/{job}/start', [DeviceController::class, 'start'])->whereUuid('job');
        Route::post('jobs/{job}/events', [DeviceController::class, 'event'])->whereUuid('job');
    });
});
