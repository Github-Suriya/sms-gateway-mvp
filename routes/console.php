<?php

use App\Jobs\PruneMessageContent;
use App\Services\SmsStateMachine;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('gateway:maintain', function () {
    app(SmsStateMachine::class)->maintain();
    $this->info('Lease and callback deadlines reconciled.');
});
Schedule::command('gateway:maintain')->everyMinute()->withoutOverlapping();
Schedule::job(new PruneMessageContent)->daily()->withoutOverlapping();
