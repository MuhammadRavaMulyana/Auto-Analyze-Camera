<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 1. Screening OK/NG: nilai ukur + batas UPPER/LOWER dari baris log disimpan sebagai kolom (bukan hanya di JSON extra).
 *    Aturan per kode ada di analyzer/config/stations.json -> "screening" (dipakai juga oleh engine Python).
 *    Data lama langsung diisi ulang (backfill) dari kolom extra.
 * 2. Status ketersediaan log per kode (perbaikan mesin / belum aktif / tanpa serial by design).
 * 3. Checksheet masalah harian (input manual) + hasil resume sistem per serial.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trace_events', function (Blueprint $table) {
            $table->double('limit_upper')->nullable()->after('measure_label');
            $table->double('limit_lower')->nullable()->after('limit_upper');
            $table->string('judgement', 2)->nullable()->after('limit_lower'); // OK | NG (nilai ukur vs UPPER/LOWER)
            $table->index(['station_code', 'judgement']);
        });

        Schema::table('trace_stations', function (Blueprint $table) {
            $table->string('availability', 20)->default('aktif')->after('description'); // aktif | perbaikan | belum_aktif | tanpa_serial
            $table->string('availability_note', 300)->nullable()->after('availability');
            $table->string('screening', 300)->nullable()->after('availability_note'); // ringkasan aturan OK/NG kode ini
        });

        Schema::create('trace_checksheets', function (Blueprint $table) {
            $table->id();
            $table->string('line', 60)->default('COMP. ASSY LINE 1');
            $table->date('sheet_date');
            $table->unsignedTinyInteger('shift')->nullable();   // 1 = Pagi (07.30-20.00), 2 = Malam (20.00-07.30)
            $table->string('title', 150)->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('draft');     // draft | resumed
            $table->timestamp('resumed_at')->nullable();
            $table->timestamps();
            $table->index(['sheet_date', 'shift']);
        });

        Schema::create('trace_checksheet_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('checksheet_id')->constrained('trace_checksheets')->cascadeOnDelete();
            $table->unsignedSmallInteger('no');
            $table->string('pos_key', 8)->nullable();           // W1 | W2 | CBT | PRV | EW | LAIN
            $table->string('pos_text', 100)->nullable();        // nama pos bila "LAIN" (di luar 5 pos tracing)
            $table->string('part_no', 50)->nullable();
            $table->string('model', 50)->nullable();
            $table->string('serial', 10)->nullable();
            $table->unsignedSmallInteger('qty')->nullable();
            $table->text('masalah')->nullable();
            $table->text('action')->nullable();
            $table->string('status', 100)->nullable();
            $table->date('trace_date')->nullable();             // tanggal QR serial yang dipakai resume
            $table->string('resume_state', 20)->nullable();     // green | yellow | red | none | not_found
            $table->longText('resume_text')->nullable();
            $table->longText('resume_json')->nullable();
            $table->timestamps();
            $table->index('serial');
        });

        $this->applyStationConfig();
        $this->backfillScreening();
    }

    private function config(): array
    {
        return json_decode(file_get_contents(base_path('analyzer/config/stations.json')), true) ?: [];
    }

    private function applyStationConfig(): void
    {
        $cfg = $this->config();
        foreach ($cfg['availability'] ?? [] as $code => $a) {
            if (is_numeric($code)) {
                DB::table('trace_stations')->where('code', (int) $code)->update(['availability' => $a['status'], 'availability_note' => $a['note']]);
            }
        }
        foreach ($cfg['screening'] ?? [] as $code => $s) {
            if (is_numeric($code)) {
                DB::table('trace_stations')->where('code', (int) $code)->update([
                    'screening' => "{$s['label']}: {$s['value']} dibanding {$s['lower']} (lower) - {$s['upper']} (upper)".($s['assumed'] ? ' [dari pola data, perlu konfirmasi]' : ''),
                ]);
            }
        }
    }

    /** Isi limit_upper / limit_lower / judgement untuk data yang sudah ada (dari kolom extra). */
    private function backfillScreening(): void
    {
        foreach ($this->config()['screening'] ?? [] as $code => $s) {
            if (! is_numeric($code)) {
                continue;
            }
            DB::table('trace_events')->where('station_code', (int) $code)->whereNotNull('extra')
                ->select(['id', 'measure_value', 'extra'])->orderBy('id')
                ->chunkById(2000, function ($rows) use ($s) {
                    foreach ($rows as $r) {
                        $x = json_decode($r->extra, true) ?: [];
                        $up = self::num($x[$s['upper']] ?? null);
                        $lo = self::num($x[$s['lower']] ?? null);
                        $val = self::num($x[$s['value']] ?? null) ?? ($r->measure_value !== null ? (float) $r->measure_value : null);
                        if ($up === null || $lo === null || $val === null || $up <= $lo) {
                            continue;
                        }
                        DB::table('trace_events')->where('id', $r->id)->update([
                            'measure_value' => $val, 'measure_label' => $s['label'],
                            'limit_upper' => $up, 'limit_lower' => $lo,
                            'judgement' => ($val > $up || $val < $lo) ? 'NG' : 'OK',
                        ]);
                    }
                });
        }
    }

    private static function num($v): ?float
    {
        $v = is_string($v) ? trim($v) : $v;

        return is_numeric($v) ? (float) $v : null;
    }

    public function down(): void
    {
        Schema::dropIfExists('trace_checksheet_items');
        Schema::dropIfExists('trace_checksheets');
        Schema::table('trace_stations', function (Blueprint $table) {
            $table->dropColumn(['availability', 'availability_note', 'screening']);
        });
        Schema::table('trace_events', function (Blueprint $table) {
            $table->dropIndex(['station_code', 'judgement']);
            $table->dropColumn(['limit_upper', 'limit_lower', 'judgement']);
        });
    }
};
