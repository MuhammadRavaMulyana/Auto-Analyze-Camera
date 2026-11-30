<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Database tracing log mesin Comp Assy Line 1 (5 pos x 4 log).
 *
 * Standar kode (analyzer/config/stations.json):
 *   Weight 1 = 10..13, Weight 2 = 20..23, Camera BT = 30..33, PRV = 40..43, Empty Weight = 50..53
 *   digit terakhir = nomor log mesin: 0 Barcode, 1 Request, 2 Proses, 3 Completed.
 *
 * trace_stations : daftar kode standar (master)
 * trace_batches  : 1 baris per sekali upload (riwayat upload)
 * trace_files    : 1 baris per file yang diupload (nama asli -> nama standar, kode, hasil baca)
 * trace_events   : 1 baris per serial yang tercatat di sebuah log mesin (inti tracing)
 * v_trace_events / v_trace_resume : view siap baca (phpMyAdmin / Database Client)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trace_stations', function (Blueprint $table) {
            $table->unsignedSmallInteger('code')->primary(); // 10..53
            $table->string('pos_key', 8);                    // W1, W2, CBT, PRV, EW
            $table->string('pos_name', 40);                  // Weight 1, ...
            $table->unsignedTinyInteger('pos_order');        // urutan alur barang 1..5
            $table->unsignedTinyInteger('log_no');           // 0..3
            $table->string('log_label', 40);                 // Barcode (Log 0), ...
            $table->char('letter', 1);                       // B R P C (dipakai di nama file standar)
            $table->string('description', 255)->nullable();
            $table->unique(['pos_key', 'log_no']);
        });

        Schema::create('trace_batches', function (Blueprint $table) {
            $table->id();
            $table->string('label', 255);
            $table->string('mode', 20)->default('file');      // folder | file | campuran
            $table->string('status', 20)->default('uploading'); // uploading | processing | done | needs_input | failed
            $table->unsignedInteger('files_total')->default(0);
            $table->unsignedInteger('files_ok')->default(0);
            $table->unsignedInteger('files_no_serial')->default(0);
            $table->unsignedInteger('files_need_pos')->default(0);
            $table->unsignedInteger('files_ignored')->default(0);
            $table->unsignedInteger('files_failed')->default(0);
            $table->unsignedInteger('events_inserted')->default(0);
            $table->unsignedInteger('events_duplicate')->default(0);
            $table->date('part_date_from')->nullable();
            $table->date('part_date_to')->nullable();
            $table->longText('empty_dirs')->nullable();       // folder kosong yang ikut di-drag (JSON)
            $table->longText('summary')->nullable();          // matriks pos x log + alert (JSON)
            $table->longText('log')->nullable();              // log proses (JSON)
            $table->unsignedInteger('duration_ms')->nullable();
            $table->timestamps();
        });

        Schema::create('trace_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained('trace_batches')->cascadeOnDelete();
            $table->string('original_name', 255);
            $table->string('relative_path', 600)->nullable();  // path di dalam folder yang diupload
            $table->string('standard_name', 255)->nullable();  // contoh PRV_MC1_R_261124.csv
            $table->unsignedSmallInteger('station_code')->nullable();
            $table->string('pos_key', 8)->nullable();
            $table->unsignedTinyInteger('log_no')->nullable();
            $table->string('kind', 20)->default('log_mesin');   // log_mesin | kamera_ai | diabaikan | tidak_dikenal
            $table->string('status', 20)->default('uploaded');  // uploaded | ok | tanpa_serial | butuh_pos | diabaikan | gagal
            $table->string('detect_method', 30)->nullable();    // nama standar | folder | isi file | cocok data | pilihan user
            $table->string('detect_note', 500)->nullable();
            $table->string('machine_title', 60)->nullable();    // baris judul di file: QR_Read, Request, Tightening, ...
            $table->char('file_hash', 64)->index();
            $table->unsignedBigInteger('file_size')->default(0);
            $table->string('stored_path', 600);                  // file asli (storage/app/private/trace/...)
            $table->string('standard_path', 600)->nullable();    // file standar: sudah di-rename + kolom kode
            $table->unsignedInteger('rows_total')->default(0);
            $table->unsignedInteger('rows_valid')->default(0);
            $table->unsignedInteger('rows_inserted')->default(0);
            $table->unsignedInteger('rows_duplicate')->default(0);
            $table->unsignedInteger('rows_skipped')->default(0);
            $table->unsignedInteger('rows_bad_clock')->default(0);
            $table->date('part_date_from')->nullable();
            $table->date('part_date_to')->nullable();
            $table->dateTime('scan_from')->nullable();
            $table->dateTime('scan_to')->nullable();
            $table->longText('issues')->nullable();               // daftar temuan per file (JSON)
            $table->unsignedBigInteger('camera_upload_id')->nullable(); // bila file ternyata data kamera Vision AI
            $table->timestamps();
            $table->foreign('station_code')->references('code')->on('trace_stations')->nullOnDelete();
            $table->index(['station_code', 'part_date_from', 'part_date_to']);
            $table->index('status');
        });

        Schema::create('trace_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('file_id')->constrained('trace_files')->cascadeOnDelete();
            $table->unsignedSmallInteger('station_code');
            $table->date('part_date');                     // tanggal QR barang (yyyy+mmdd) = identitas bersama serial
            $table->string('serial', 10);                  // 4 digit, contoh 0446
            $table->unsignedSmallInteger('dc_code')->nullable();
            $table->dateTime('scanned_at');                // DATE + TIME di log mesin
            $table->boolean('clock_ok')->default(true);    // false bila jam mesin salah (mis. tahun 2000)
            $table->string('date_source', 10)->default('qr'); // qr | scan | linked
            $table->date('prod_date')->nullable();         // tanggal produksi menurut shift
            $table->unsignedTinyInteger('shift')->nullable(); // 1 = 07.30-20.00, 2 = 20.00-07.30
            $table->unsignedInteger('row_no')->nullable();
            $table->double('measure_value')->nullable();   // berat (WEIGHT) / torsi (Torque) bila ada
            $table->string('measure_label', 20)->nullable();
            $table->longText('extra')->nullable();         // kolom lain di log (JSON)
            $table->timestamp('created_at')->useCurrent();
            $table->foreign('station_code')->references('code')->on('trace_stations');
            $table->unique(['station_code', 'part_date', 'serial', 'scanned_at'], 'trace_events_unique_scan');
            $table->index(['part_date', 'serial']);
            $table->index('serial');
            $table->index(['station_code', 'part_date']);
            $table->index('dc_code');
            $table->index(['prod_date', 'shift']);
        });

        $this->seedStations();

        // View siap baca untuk phpMyAdmin / Database Client (sintaks MySQL/MariaDB; dilewati di SQLite untuk tes)
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }
        DB::statement(<<<'SQL'
            CREATE OR REPLACE VIEW v_trace_events AS
            SELECT e.id, e.part_date, e.serial, e.dc_code, e.station_code AS kode,
                   s.pos_name AS pos, s.log_label AS log_mesin, e.scanned_at AS waktu, e.shift,
                   e.prod_date, e.clock_ok, e.date_source, e.measure_label, e.measure_value,
                   f.standard_name AS file_standar, f.original_name AS file_asli, f.batch_id
            FROM trace_events e
            JOIN trace_stations s ON s.code = e.station_code
            JOIN trace_files f ON f.id = e.file_id
        SQL);
        DB::statement(<<<'SQL'
            CREATE OR REPLACE VIEW v_trace_resume AS
            SELECT e.part_date, e.serial, MAX(e.dc_code) AS dc_code,
                   MIN(CASE WHEN e.clock_ok = 1 THEN e.scanned_at END) AS pertama,
                   MAX(CASE WHEN e.clock_ok = 1 THEN e.scanned_at END) AS terakhir,
                   COUNT(*) AS jumlah_event,
                   COUNT(DISTINCT e.station_code) AS jumlah_kode,
                   GROUP_CONCAT(DISTINCT e.station_code ORDER BY e.station_code SEPARATOR ',') AS kode_dilewati,
                   MAX(s.pos_order) AS pos_terakhir_urutan
            FROM trace_events e
            JOIN trace_stations s ON s.code = e.station_code
            GROUP BY e.part_date, e.serial
        SQL);
    }

    private function seedStations(): void
    {
        $cfg = json_decode(file_get_contents(base_path('analyzer/config/stations.json')), true);
        $rows = [];
        foreach ($cfg['positions'] as $p) {
            foreach ($cfg['logs'] as $l) {
                $desc = $l['no'] === 3 ? ($p['log3_desc'] ?? null) : null;
                $rows[] = [
                    'code' => $p['base'] + $l['no'],
                    'pos_key' => $p['key'],
                    'pos_name' => $p['name'],
                    'pos_order' => $p['order'],
                    'log_no' => $l['no'],
                    'log_label' => $l['label'],
                    'letter' => $l['letter'],
                    'description' => $desc,
                ];
            }
        }
        DB::table('trace_stations')->insert($rows);
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS v_trace_resume');
        DB::statement('DROP VIEW IF EXISTS v_trace_events');
        Schema::dropIfExists('trace_events');
        Schema::dropIfExists('trace_files');
        Schema::dropIfExists('trace_batches');
        Schema::dropIfExists('trace_stations');
    }
};
