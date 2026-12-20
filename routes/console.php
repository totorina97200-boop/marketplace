<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('commandes:expirer-impayees')->everyMinute();

if (config('services.cj.enabled')) {
    Schedule::command('cj:sync-products')
        ->hourly()
        ->withoutOverlapping();
}