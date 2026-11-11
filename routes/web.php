<?php

use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\GatewayController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'form'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
});
Route::middleware(['auth', 'admin'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/', [GatewayController::class, 'dashboard'])->name('dashboard');
    Route::get('/devices', [GatewayController::class, 'devices'])->name('devices');
    Route::get('/devices/{device}/edit', [GatewayController::class, 'editDevice'])->name('devices.edit');
    Route::get('/messages', [GatewayController::class, 'messages'])->name('messages');
    Route::get('/messages/create', [GatewayController::class, 'compose'])->name('messages.create');
    Route::get('/messages/{message}', [GatewayController::class, 'show'])->name('messages.show');
    Route::get('/settings', [GatewayController::class, 'settings'])->name('settings');
    Route::get('/suppressions', [GatewayController::class, 'suppressions'])->name('suppressions');
    Route::get('/audit', [GatewayController::class, 'audit'])->name('audit');
    Route::middleware('throttle:admin-write')->group(function () {
        Route::post('/devices/pair', [GatewayController::class, 'pair'])->name('devices.pair');
        Route::patch('/devices/{device}', [GatewayController::class, 'updateDevice'])->name('devices.update');
        Route::post('/devices/{device}/revoke', [GatewayController::class, 'revoke'])->name('devices.revoke');
        Route::post('/messages', [GatewayController::class, 'store'])->name('messages.store');
        Route::post('/messages/{message}/cancel', [GatewayController::class, 'cancel'])->name('messages.cancel');
        Route::post('/settings', [GatewayController::class, 'saveSettings']);
        Route::post('/suppressions', [GatewayController::class, 'suppress']);
        Route::delete('/suppressions/{id}', [GatewayController::class, 'unsuppress'])->name('suppressions.remove');
        // Web middleware deliberately enforces admin session plus CSRF.
        Route::post('/api/v1/admin/messages', [GatewayController::class, 'store']);
    });
});
