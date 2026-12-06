<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Engine analisis Python (folder ./analyzer)
    |--------------------------------------------------------------------------
    | Path interpreter Python. Relatif terhadap root project atau absolut.
    | Windows : analyzer/.venv/Scripts/python.exe
    | Linux   : analyzer/.venv/bin/python
    */
    'python' => env('ANALYZER_PYTHON', 'analyzer/.venv/Scripts/python.exe'),

    'timeout' => (int) env('ANALYZER_TIMEOUT', 900),

    'cli' => base_path('analyzer/cli.py'),

    /*
    |--------------------------------------------------------------------------
    | Upload
    |--------------------------------------------------------------------------
    */
    'upload_max_kb' => (int) env('UPLOAD_MAX_KB', 40960),
    'upload_extensions' => ['csv', 'txt', 'xlsx', 'xlsm'],

    /*
    |--------------------------------------------------------------------------
    | Collector otomatis (folder output FTP kamera)
    |--------------------------------------------------------------------------
    | File CSV/TXT/XLSX baru di folder ini di-ingest tanpa drag & drop:
    |   php artisan camera:collect              (1x scan, dijadwalkan tiap menit lewat schedule:run)
    |   python analyzer/cli.py watch --text     (pantau terus-menerus, scan tiap `interval` detik)
    | Kosong = collector nonaktif. Path relatif dihitung dari root project.
    */
    'collector' => [
        'dir' => env('COLLECTOR_DIR'),
        'interval' => (int) env('COLLECTOR_INTERVAL', 30),
        'stable_seconds' => (float) env('COLLECTOR_STABLE_SECONDS', 5),
        'recursive' => (bool) env('COLLECTOR_RECURSIVE', false),
        'pattern' => env('COLLECTOR_PATTERN', '*'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Link gambar part (opsional)
    |--------------------------------------------------------------------------
    | Bila folder FTP gambar kamera bisa diakses lewat web/share, isi base URL-nya,
    | mis. http://server-ftp/line4/ — nama file gambar akan ditambahkan di belakang.
    */
    'image_base_url' => env('IMAGE_BASE_URL'),

    /*
    |--------------------------------------------------------------------------
    | Tampilan dashboard
    |--------------------------------------------------------------------------
    */
    'ui' => [
        'brand' => env('UI_BRAND', 'TACI'),
        'brand_sub' => env('UI_BRAND_SUB', 'DIGITALIZATION'),
        'version' => env('UI_VERSION', 'Version 1.0'),
        'operator' => env('UI_OPERATOR', 'P.E Line 4'),
        'line' => env('UI_LINE', 'Line 4'),

        /*
        | Panel yang boleh tampil. Disembunyikan (false) atas permintaan saat presentasi,
        | kodenya tetap ada -- cukup ubah ke true (atau isi .env) untuk menampilkannya lagi.
        */
        'show_operator' => (bool) env('UI_SHOW_OPERATOR', false),
        'panels' => [
            'batch_summary' => (bool) env('UI_PANEL_BATCH_SUMMARY', false),   // kartu "Ringkasan upload" (judul batch + angka)
            'data_alerts' => (bool) env('UI_PANEL_DATA_ALERTS', false),       // kartu "Peringatan data"
            'serial_per_date' => (bool) env('UI_PANEL_SERIAL_PER_DATE', false), // tabel "Serial per tanggal QR"
            'file_results' => (bool) env('UI_PANEL_FILE_RESULTS', false),     // tabel "Hasil per file" (tetap muncul bila ada file perlu tindakan)
            'drill' => (bool) env('UI_PANEL_DRILL', false),                   // panel "Drill per kode"
        ],
    ],
];
