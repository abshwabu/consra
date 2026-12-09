<?php

use App\Support\Date\EthiopianDate;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Dashboard', [
        'appName' => config('app.name', 'Consra ERP'),
        'dates' => EthiopianDate::dualDisplay(now()),
    ]);
});
