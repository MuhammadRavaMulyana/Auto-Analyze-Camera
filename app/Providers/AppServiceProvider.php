<?php

namespace App\Providers;

use App\Support\CameraRegistry;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        View::composer(['layouts.app', 'pages.*'], function ($view) {
            $view->with([
                'ui' => config('camera.ui'),
                'currentShift' => CameraRegistry::shiftOf(),
                'program' => CameraRegistry::toolsConfig()['revision'] ?? '',
                'nav' => [
                    ['label' => 'Dashboard', 'items' => [
                        ['route' => 'home', 'label' => 'Menu Utama', 'icon' => 'grid', 'color' => 'blue'],
                    ]],
                    ['label' => 'Data Kamera', 'items' => [
                        ['route' => 'upload', 'label' => 'Upload & Logging', 'icon' => 'upload-cloud', 'color' => 'orange', 'badge' => 'NEW'],
                        ['route' => 'logs', 'label' => 'Data Logging Part', 'icon' => 'list', 'color' => 'teal'],
                    ]],
                    ['label' => 'Monitoring', 'items' => [
                        ['route' => 'monitoring', 'label' => 'Grafik Nilai Part', 'icon' => 'ruler', 'color' => 'green', 'hash' => 'part'],
                        ['route' => 'monitoring', 'label' => 'Grafik Posisi X, Y', 'icon' => 'crosshair', 'color' => 'green', 'hash' => 'xy'],
                        ['route' => 'monitoring', 'label' => 'Grafik AI Classification', 'icon' => 'cpu', 'color' => 'green', 'hash' => 'ai'],
                    ]],
                    ['label' => 'Analisa', 'items' => [
                        ['route' => 'analysis', 'label' => 'Analisa Shift & Harian', 'icon' => 'calendar-clock', 'color' => 'red'],
                    ]],
                    ['label' => 'Report', 'items' => [
                        ['route' => 'export', 'label' => 'Export Hasil', 'icon' => 'file-down', 'color' => 'cyan'],
                    ]],
                    ['label' => 'Master Data', 'items' => [
                        ['route' => 'thresholds', 'label' => 'Threshold Tool', 'icon' => 'sliders', 'color' => 'purple'],
                        ['route' => 'upload', 'label' => 'Riwayat Upload', 'icon' => 'history', 'color' => 'slate', 'hash' => 'history'],
                    ]],
                ],
            ]);
        });
    }
}
