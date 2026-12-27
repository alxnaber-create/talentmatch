<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('linktence:about', function () {
    $this->info('Linktence — multilingual recruitment ATS');
})->purpose('Display TalentMatch project information');

Schedule::command('linktence:retry-account-deletions')->hourly()->withoutOverlapping();
