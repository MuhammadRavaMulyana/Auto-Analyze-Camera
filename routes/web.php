<?php

use App\Http\Controllers\AnalysisController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\MonitoringController;
use App\Http\Controllers\PartController;
use App\Http\Controllers\ThresholdController;
use App\Http\Controllers\UploadController;
use Illuminate\Support\Facades\Route;

// ---------------------------------------------------------------- Halaman
Route::get('/', [DashboardController::class, 'home'])->name('home');
Route::get('/upload', [UploadController::class, 'index'])->name('upload');
Route::post('/upload', [UploadController::class, 'store'])->name('upload.store');
Route::get('/logs', [PartController::class, 'logs'])->name('logs');
Route::get('/monitoring', [MonitoringController::class, 'index'])->name('monitoring');
Route::view('/visualisasi', 'pages.visualisasi')->name('visualisasi');
Route::get('/monitoring/prog-38', [MonitoringController::class, 'datum'])->name('monitoring.datum');
Route::get('/analysis', [AnalysisController::class, 'index'])->name('analysis');
Route::get('/export', [ExportController::class, 'index'])->name('export');
Route::get('/export/{export}/download', [ExportController::class, 'download'])->name('export.download');
Route::get('/thresholds', [ThresholdController::class, 'index'])->name('thresholds');

// ---------------------------------------------------------------- JSON API (dipakai frontend)
Route::prefix('api')->name('api.')->group(function () {
    Route::get('/status', [DashboardController::class, 'status'])->name('status');
    Route::get('/engine', [DashboardController::class, 'engine'])->name('engine');

    Route::get('/uploads', [UploadController::class, 'list'])->name('uploads');
    Route::get('/uploads/{upload}', [UploadController::class, 'show'])->name('uploads.show');
    Route::delete('/uploads/{upload}', [UploadController::class, 'destroy'])->name('uploads.destroy');

    Route::get('/parts', [PartController::class, 'index'])->name('parts');
    Route::get('/parts/{id}', [PartController::class, 'show'])->whereNumber('id')->name('parts.show');

    Route::get('/monitoring/overview', [MonitoringController::class, 'overview'])->name('monitoring.overview');
    Route::get('/monitoring/series', [MonitoringController::class, 'series'])->name('monitoring.series');

    Route::get('/analysis', [AnalysisController::class, 'data'])->name('analysis');
    Route::post('/analysis/run', [AnalysisController::class, 'run'])->name('analysis.run');

    Route::get('/exports', [ExportController::class, 'list'])->name('exports');
    Route::get('/exports/scopes', [ExportController::class, 'scopes'])->name('exports.scopes');
    Route::post('/exports', [ExportController::class, 'store'])->name('exports.store');
    Route::delete('/exports/{export}', [ExportController::class, 'destroy'])->name('exports.destroy');

    Route::get('/thresholds', [ThresholdController::class, 'data'])->name('thresholds');
    Route::post('/thresholds', [ThresholdController::class, 'update'])->name('thresholds.update');
    Route::post('/thresholds/copy', [ThresholdController::class, 'copy'])->name('thresholds.copy');
});