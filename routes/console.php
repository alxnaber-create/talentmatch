<?php

use Illuminate\\Support\\Facades\\Artisan;

Artisan::command('talentmatch:about', function () {
    $this->info('TalentMatch — multilingual recruitment ATS');
})->purpose('Display TalentMatch project information');
