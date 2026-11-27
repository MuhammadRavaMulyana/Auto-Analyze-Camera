<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Collector otomatis folder FTP kamera (app/Console/Commands/CollectCameraFiles.php) — aktif bila COLLECTOR_DIR
 * diisi. Agar berjalan, panggil `php artisan schedule:run` tiap menit lewat Windows Task Scheduler (atau biarkan
 * `php artisan schedule:work` hidup). Log: storage/logs/collector.log. Lihat README bagian "Collector otomatis".
 */
Schedule::command('camera:collect')
    ->everyMinute()
    ->withoutOverlapping(60)
    ->when(fn () => filled(config('camera.collector.dir')))
    ->appendOutputTo(storage_path('logs/collector.log'));
