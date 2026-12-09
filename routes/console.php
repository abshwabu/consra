<?php

use App\Jobs\DetectOverdueMaintenanceJob;
use App\Jobs\DetectOverdueTasksJob;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::job(new DetectOverdueTasksJob())->dailyAt('08:00');
Schedule::job(new DetectOverdueMaintenanceJob())->dailyAt('08:15');
Schedule::command('reports:run-scheduled')->dailyAt('07:00');
