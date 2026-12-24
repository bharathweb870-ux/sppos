<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Daily database backup (retention handled by pos:backup --keep).
Schedule::command('pos:backup --keep=14')->dailyAt('02:00');

// Weekly backup verification of the most recent backup file.
Schedule::call(function () {
    $dir = storage_path('app/backups');
    if (! is_dir($dir)) {
        return;
    }
    $files = glob($dir.DIRECTORY_SEPARATOR.'*.sql.gz') ?: [];
    if ($files === []) {
        return;
    }
    rsort($files);
    Artisan::call('pos:backup:verify', ['file' => $files[0]]);
})->weeklyOn(1, '03:00');