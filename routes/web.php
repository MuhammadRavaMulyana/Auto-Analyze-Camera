<?php

use App\Http\Controllers\AnalisaKameraDataController;
use App\Http\Controllers\AnalysisController;
use App\Http\Controllers\ChecksheetController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\MonitoringController;
use App\Http\Controllers\PartController;
use App\Http\Controllers\ThresholdController;
use App\Http\Controllers\TraceController;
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

// ---------------------------------------------------------------- Analisa Kamera: upload CSV 32 bit (disimpan di public/data)
Route::get('/analisa-kamera/datasets', [AnalisaKameraDataController::class, 'index'])->name('analisa-kamera.datasets');
Route::post('/analisa-kamera/datasets', [AnalisaKameraDataController::class, 'store'])->name('analisa-kamera.datasets.store');
Route::post('/analisa-kamera/excel', [AnalisaKameraDataController::class, 'excel'])->name('analisa-kamera.excel');
Route::delete('/analisa-kamera/datasets', [AnalisaKameraDataController::class, 'destroy'])->name('analisa-kamera.datasets.destroy');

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

    // Tracing log mesin Line 1 (kode pos 10-50 x log 0-3)
    Route::prefix('trace')->name('trace.')->group(function () {
        Route::post('/batches', [TraceController::class, 'createBatch'])->name('batches.create');
        Route::post('/batches/{batch}/files', [TraceController::class, 'uploadFiles'])->whereNumber('batch')->name('batches.files');
        Route::post('/batches/{batch}/process', [TraceController::class, 'process'])->whereNumber('batch')->name('batches.process');
        Route::get('/batches', [TraceController::class, 'batches'])->name('batches');
        Route::get('/batches/{batch}', [TraceController::class, 'batch'])->whereNumber('batch')->name('batches.show');
        Route::delete('/batches/{batch}', [TraceController::class, 'destroyBatch'])->whereNumber('batch')->name('batches.destroy');
        Route::post('/files/{file}/assign', [TraceController::class, 'assign'])->whereNumber('file')->name('files.assign');
        Route::post('/files/assign-bulk', [TraceController::class, 'assignBulk'])->name('files.assign-bulk');
        Route::get('/files/{file}/download', [TraceController::class, 'download'])->whereNumber('file')->name('files.download');
        Route::get('/meta', [TraceController::class, 'meta'])->name('meta');
        Route::get('/search', [TraceController::class, 'search'])->name('search');
        Route::get('/serial', [TraceController::class, 'serial'])->name('serial');
        Route::get('/drill', [TraceController::class, 'drill'])->name('drill');
        Route::get('/table', [TraceController::class, 'table'])->name('table');
        Route::get('/export', [TraceController::class, 'export'])->name('export');
        // checksheet masalah harian + resume sistem
        Route::get('/checksheets', [ChecksheetController::class, 'index'])->name('checksheets');
        Route::post('/checksheets', [ChecksheetController::class, 'store'])->name('checksheets.store');
        Route::get('/checksheets/{id}', [ChecksheetController::class, 'show'])->whereNumber('id')->name('checksheets.show');
        Route::put('/checksheets/{id}', [ChecksheetController::class, 'update'])->whereNumber('id')->name('checksheets.update');
        Route::delete('/checksheets/{id}', [ChecksheetController::class, 'destroy'])->whereNumber('id')->name('checksheets.destroy');
        Route::post('/checksheets/{id}/resume', [ChecksheetController::class, 'resume'])->whereNumber('id')->name('checksheets.resume');
        Route::get('/checksheets/{id}/export', [ChecksheetController::class, 'export'])->whereNumber('id')->name('checksheets.export');
    });
});
