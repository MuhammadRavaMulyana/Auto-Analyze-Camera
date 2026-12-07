<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Empty Weight (pos ke-5) sudah mengeluarkan data di mesin.
 *
 * Sebelumnya kode 50-53 ditandai "belum_aktif" karena file contohnya belum ada. Sekarang log 0
 * (QR_Read), log 1 (REQUEST) dan log 2 (COMPLETE, berisi kolom Timbangan = berat kosong) sudah bisa
 * diupload, jadi statusnya dikembalikan ke "aktif". Hanya kode 53 yang tetap belum_aktif: mesin
 * Empty Weight memang tidak mengeluarkan log 3 / Proses.
 *
 * Status & catatan tetap dibaca dari analyzer/config/stations.json supaya tidak ada dua sumber kebenaran.
 */
return new class extends Migration
{
    public function up(): void
    {
        $cfg = json_decode(file_get_contents(base_path('analyzer/config/stations.json')), true) ?: [];
        $avail = array_filter($cfg['availability'] ?? [], 'is_numeric', ARRAY_FILTER_USE_KEY);

        // kode yang tidak lagi tercantum di stations.json -> kembali aktif
        DB::table('trace_stations')->whereNotIn('code', array_map('intval', array_keys($avail)))
            ->update(['availability' => 'aktif', 'availability_note' => null]);

        foreach ($avail as $code => $a) {
            DB::table('trace_stations')->where('code', (int) $code)
                ->update(['availability' => $a['status'], 'availability_note' => $a['note']]);
        }

        // keterangan pos Empty Weight (dipakai saat log 3 kosong)
        foreach ($cfg['positions'] ?? [] as $p) {
            if (! empty($p['log3_desc'])) {
                DB::table('trace_stations')->where('pos_key', $p['key'])->where('log_no', 3)
                    ->update(['description' => $p['log3_desc']]);
            }
        }
    }

    public function down(): void
    {
        foreach ([50, 51, 52] as $code) {
            DB::table('trace_stations')->where('code', $code)->update([
                'availability' => 'belum_aktif',
                'availability_note' => 'Log Empty Weight belum aktif di mesin (belum mengeluarkan data).',
            ]);
        }
    }
};
