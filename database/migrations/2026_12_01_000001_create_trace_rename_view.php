<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * View v_trace_rename: daftar file log mesin yang di-rename otomatis
 * (nama asli -> nama standar + kode pos/log), untuk dibuka di phpMyAdmin.
 * Hanya MySQL/MariaDB (tes SQLite melewati view).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }
        DB::statement(<<<'SQL'
            CREATE OR REPLACE VIEW v_trace_rename AS
            SELECT f.id AS file_id,
                   f.batch_id AS upload_id,
                   b.label AS upload,
                   f.original_name AS nama_asli,
                   f.standard_name AS nama_standar,
                   f.station_code AS kode,
                   s.pos_name AS pos,
                   s.log_label AS log_mesin,
                   f.relative_path AS folder_asal,
                   f.detect_method AS cara_deteksi,
                   f.status,
                   f.rows_valid AS baris_valid,
                   f.rows_inserted AS catatan_serial_baru,
                   f.part_date_from AS tanggal_qr_dari,
                   f.part_date_to AS tanggal_qr_sampai,
                   f.standard_path AS lokasi_file_standar
            FROM trace_files f
            JOIN trace_batches b ON b.id = f.batch_id
            LEFT JOIN trace_stations s ON s.code = f.station_code
            WHERE f.standard_name IS NOT NULL
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS v_trace_rename');
    }
};
