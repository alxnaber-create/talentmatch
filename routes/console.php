<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('talentmatch:about', function () {
    $this->info('TalentMatch — multilingual recruitment ATS');
})->purpose('Display TalentMatch project information');

Schedule::command('linktence:retry-account-deletions')->hourly()->withoutOverlapping();
