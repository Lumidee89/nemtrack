<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// The Teltonika listener also does this every minute; this covers vehicles fed by the HTTP API.
Illuminate\Support\Facades\Schedule::command('tracking:mark-offline')->everyMinute()->withoutOverlapping();
