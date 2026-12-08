<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Tarea programada diaria del Core (ICS, retiros, estados y recomendaciones).
Schedule::command('core:actualizar')->dailyAt('00:05');
