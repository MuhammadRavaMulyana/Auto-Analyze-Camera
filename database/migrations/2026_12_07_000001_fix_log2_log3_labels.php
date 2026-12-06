<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Perbaikan nama log mesin (sebelumnya tertukar):
 *   log 2 = Completed (file berjudul "Complete")   -- dulu tertulis "Proses"
 *   log 3 = Proses    (WEIGHT1, Tightening, ...)   -- dulu tertulis "Completed"
 *
 * Ikut dirapikan supaya database & file di storage tetap sejalan:
 *   - trace_stations.log_label + huruf nama standar (log 2 -> C, log 3 -> P)
 *   - nama & path file standar yang sudah terlanjur dibuat (..._MC2_P_... / ..._MC3_C_...)
 *   - catatan availability kode 23 & 33 yang menyebut nama log
 */
return new class extends Migration
{
    /** [log_no => [huruf lama, huruf baru]] */
    private const LETTERS = [2 => ['P', 'C'], 3 => ['C', 'P']];

    public function up(): void
    {
        $this->applyLabels();
        $this->renameStandardFiles(self::LETTERS);
    }

    public function down(): void
    {
        $flip = [2 => ['C', 'P'], 3 => ['P', 'C']];
        DB::table('trace_stations')->where('log_no', 2)->update(['log_label' => 'Proses (Log 2)', 'letter' => 'P']);
        DB::table('trace_stations')->where('log_no', 3)->update(['log_label' => 'Completed (Log 3)', 'letter' => 'C']);
        $this->renameStandardFiles($flip);
    }

    /** Label & huruf diambil dari config supaya tidak ada dua sumber kebenaran. */
    private function applyLabels(): void
    {
        $cfg = json_decode(file_get_contents(base_path('analyzer/config/stations.json')), true) ?: [];
        foreach ($cfg['logs'] ?? [] as $l) {
            DB::table('trace_stations')->where('log_no', $l['no'])
                ->update(['log_label' => $l['label'], 'letter' => $l['letter']]);
        }
        foreach ($cfg['availability'] ?? [] as $code => $a) {
            if (is_numeric($code)) {
                DB::table('trace_stations')->where('code', (int) $code)->update(['availability_note' => $a['note']]);
            }
        }
    }

    /**
     * Ganti huruf di nama file standar yang sudah ada, di database dan di storage.
     * Aman diulang: baris yang sudah benar dilewati, file yang tidak ada di disk tetap diperbarui namanya.
     */
    private function renameStandardFiles(array $letters): void
    {
        $disk = Storage::disk('local');
        foreach ($letters as $logNo => [$from, $to]) {
            $rows = DB::table('trace_files')->where('log_no', $logNo)->whereNotNull('standard_name')
                ->get(['id', 'standard_name', 'standard_path']);
            foreach ($rows as $r) {
                $old = "_MC{$logNo}_{$from}_";
                $new = "_MC{$logNo}_{$to}_";
                if (! str_contains((string) $r->standard_name, $old)) {
                    continue;
                }
                $name = str_replace($old, $new, $r->standard_name);
                $path = $r->standard_path ? str_replace($old, $new, $r->standard_path) : null;
                if ($path && $path !== $r->standard_path && $disk->exists($r->standard_path) && ! $disk->exists($path)) {
                    $disk->move($r->standard_path, $path);
                }
                DB::table('trace_files')->where('id', $r->id)->update(['standard_name' => $name, 'standard_path' => $path]);
            }
        }
    }
};
