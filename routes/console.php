<?php

use App\Support\SystemHealth;
use Illuminate\Support\Facades\Schedule;

/*
 * The server runs "php artisan schedule:run" once a minute, and everything below follows.
 */
Schedule::call(fn () => SystemHealth::beat())->everyMinute()->name('heartbeat');

// Small servers have no permanent worker, so waiting jobs such as wallet updates are sent from here.
Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')->everyMinute()->withoutOverlapping(5);

Schedule::command('merchants:suspend-expired')->dailyAt('00:05')->timezone(config('t3al.timezone'));

Schedule::command('merchants:remind-ending')->dailyAt('10:10')->timezone(config('t3al.timezone'));
