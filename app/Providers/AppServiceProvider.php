<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('pairing', fn ($r) => Limit::perMinute(5)->by($r->ip()));
        RateLimiter::for('device', fn ($r) => [
            Limit::perMinute(60)->by('credential:'.hash('sha256', $r->bearerToken() ?? 'missing:'.$r->ip())),
            Limit::perMinute(300)->by('device-ip:'.$r->ip()),
        ]);
        RateLimiter::for('login', fn ($r) => [Limit::perMinute(5)->by($r->ip()), Limit::perMinute(5)->by(hash('sha256', strtolower((string) $r->input('email'))))]);
        RateLimiter::for('admin-write', fn ($r) => Limit::perMinute(30)->by($r->user()?->id ?? $r->ip()));
    }
}
