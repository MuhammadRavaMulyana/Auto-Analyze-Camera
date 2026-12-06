<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * API tracing log mesin (bagian yang portable ke SQLite).
 * Query drill / tabel tracking memakai fungsi MySQL (GROUP_CONCAT, FIND_IN_SET) sehingga diuji manual di MariaDB.
 */
class TraceApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_stations_are_seeded_with_standard_codes(): void
    {
        $codes = DB::table('trace_stations')->orderBy('code')->pluck('code')->map(fn ($c) => (int) $c)->all();
        $this->assertSame([10, 11, 12, 13, 20, 21, 22, 23, 30, 31, 32, 33, 40, 41, 42, 43, 50, 51, 52, 53], $codes);
        $this->assertSame('PRV', DB::table('trace_stations')->where('code', 41)->value('pos_key'));
        $this->assertSame('R', DB::table('trace_stations')->where('code', 41)->value('letter'));

        $this->getJson('/api/trace/meta')->assertOk()
            ->assertJsonCount(5, 'positions')
            ->assertJsonCount(20, 'stations')
            ->assertJsonPath('positions.0.key', 'W1')
            ->assertJsonPath('positions.4.base', 50);
    }

    public function test_upload_keeps_folder_path_safe_and_skips_non_log_files(): void
    {
        Storage::fake('local');
        $batch = $this->postJson('/api/trace/batches', ['label' => 'Line1', 'mode' => 'folder', 'empty_dirs' => ['Line1/05. Empty Weight']])
            ->assertOk()->json('batch_id');

        $this->post("/api/trace/batches/{$batch}/files", [
            'files' => [
                UploadedFile::fake()->createWithContent('log004_Request_261124.csv', "\"Request\"\n\"DATA No\",\"DATE\",\"TIME\"\n"),
                UploadedFile::fake()->createWithContent('catatan.pdf', 'x'),
            ],
            'paths' => ['../../Line1/04. PRV/log1/log004_Request_261124.csv', 'Line1/catatan.pdf'],
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('saved', 1)->assertJsonPath('skipped.0.name', 'catatan.pdf');

        $f = DB::table('trace_files')->where('batch_id', $batch)->first();
        $this->assertSame('Line1/04. PRV/log1/log004_Request_261124.csv', $f->relative_path);
        $this->assertSame('uploaded', $f->status);
        $this->assertStringStartsWith("trace/batch_{$batch}/raw/Line1/04. PRV/log1/", $f->stored_path);
        Storage::disk('local')->assertExists($f->stored_path);
        $this->assertSame(['Line1/05. Empty Weight'], json_decode(DB::table('trace_batches')->where('id', $batch)->value('empty_dirs'), true));
    }

    public function test_assign_rejects_unknown_position(): void
    {
        $this->postJson('/api/trace/files/1/assign', ['pos' => 'CAMTB'])->assertStatus(422);
    }

    public function test_bulk_assign_needs_positions_and_ids(): void
    {
        $this->postJson('/api/trace/files/assign-bulk', ['pos' => 'W1'])->assertStatus(422);
        $this->postJson('/api/trace/files/assign-bulk', ['pos' => 'CAMTB', 'ids' => [1, 2]])->assertStatus(422);
        $this->postJson('/api/trace/files/assign-bulk', ['pos' => 'W1', 'ids' => []])->assertStatus(422);
        $this->postJson('/api/trace/files/assign-bulk', ['pos' => 'W1', 'ids' => ['x']])->assertStatus(422);
    }

    public function test_serial_trace_explains_flow_missing_logs_and_repeats(): void
    {
        $batch = DB::table('trace_batches')->insertGetId(['label' => 'uji', 'status' => 'done', 'created_at' => now(), 'updated_at' => now()]);
        $file = fn (int $code, string $pos, string $status) => DB::table('trace_files')->insertGetId([
            'batch_id' => $batch, 'original_name' => "f{$code}.csv", 'standard_name' => "{$pos}_MC".($code % 10).'_X_261125.csv',
            'station_code' => $code, 'pos_key' => $pos, 'log_no' => $code % 10, 'status' => $status, 'file_hash' => str_repeat('a', 64),
            'stored_path' => "x/{$code}.csv", 'part_date_from' => $status === 'ok' ? '2026-11-25' : null,
            'part_date_to' => $status === 'ok' ? '2026-11-25' : null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $w1 = $file(10, 'W1', 'ok');
        $prv = $file(40, 'PRV', 'ok');
        $file(23, 'W2', 'tanpa_serial');
        $ev = fn (int $fid, int $code, string $serial, string $at) => DB::table('trace_events')->insert([
            'file_id' => $fid, 'station_code' => $code, 'part_date' => '2026-11-25', 'serial' => $serial, 'dc_code' => 127,
            'scanned_at' => $at, 'clock_ok' => true, 'shift' => 1, 'prod_date' => '2026-11-25',
        ]);
        $ev($w1, 10, '0446', '2026-11-25 10:13:04');
        $ev($w1, 10, '0446', '2026-11-25 10:15:00'); // diulang -> indikasi NG
        $ev($prv, 40, '0447', '2026-11-25 10:40:00'); // PRV punya log tanggal ini, tapi bukan untuk 0446

        $res = $this->getJson('/api/trace/serial?date=2026-11-25&serial=446')->assertOk()
            ->assertJsonPath('found', true)
            ->assertJsonPath('serial', '0446')
            ->assertJsonPath('flow.0.state', 'lewat')        // Weight 1
            ->assertJsonPath('flow.1.state', 'tidak_bisa')   // Weight 2: log tanpa serial / tidak ada
            ->assertJsonPath('flow.3.state', 'tidak_lewat')  // PRV: log ada, serial tidak ada
            ->assertJsonPath('flow.4.state', 'tidak_bisa')   // Empty Weight: tidak ada log
            ->json();

        $types = array_column($res['alerts'], 'type');
        $this->assertContains('A', $types);
        $this->assertContains('B', $types);
        $this->assertContains('NG', $types);
        $this->assertStringContainsString('Berhenti sampai Weight 1', $res['summary']);
        $code23 = collect($res['codes'])->firstWhere('code', 23);
        $this->assertSame('tanpa_serial', $code23['state']);
        $this->assertCount(2, collect($res['codes'])->firstWhere('code', 10)['events']);

        $this->getJson('/api/trace/search?q=0446')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.date', '2026-11-25');
        $this->getJson('/api/trace/search?q=dc:127')->assertOk()->assertJsonCount(2, 'data');

        // dropdown tanggal & shift dihapus: cukup serial, sistem membuka kunjungan terbaru
        $this->getJson('/api/trace/serial?serial=446')->assertOk()
            ->assertJsonPath('found', true)->assertJsonPath('date', '2026-11-25')
            ->assertJsonPath('visits.0.date', '2026-11-25')->assertJsonPath('visits.0.shift', 1);
        // tanggal yang tidak punya catatan tidak lagi "tidak ditemukan", tetapi jatuh ke kunjungan yang ada
        $this->getJson('/api/trace/serial?date=2026-11-26&serial=0446')->assertOk()
            ->assertJsonPath('found', true)->assertJsonPath('date', '2026-11-25');
        $this->getJson('/api/trace/serial?serial=9999')->assertOk()->assertJsonPath('found', false);
    }

    public function test_empty_box_tells_which_of_the_three_reasons(): void
    {
        // kode 10 hanya punya file sampai 01-12; serial dicari di 02-12 -> "file belum ada", bukan "tidak lewat"
        $this->seedEvents([[10, '1817', '20:00:00', null, null], [13, '1817', '20:00:05', 8500, 'OK']], '2026-12-01');
        $this->seedEvents([[13, '1817', '22:16:08', 8509, 'OK'], [40, '2000', '22:30:00', null, null]], '2026-12-02');

        $codes = collect($this->getJson('/api/trace/serial?serial=1817')->assertOk()
            ->assertJsonPath('date', '2026-12-02')->assertJsonCount(2, 'visits')->json('codes'))->keyBy('code');

        $this->assertSame('file_belum_ada', $codes[10]['kind']);   // file kode 10 terakhir 01-12
        $this->assertStringContainsString('01-12-2026', $codes[10]['reason']);
        $this->assertSame('tidak_lewat', $codes[40]['kind']);      // file PRV mencakup 02-12, serial tidak ada
        $this->assertSame('status_mesin', $codes[50]['kind']);     // Empty Weight belum aktif
        $this->assertSame('status_mesin', $codes[23]['kind']);     // W2 Completed tanpa serial (by design)

    }

    public function test_delete_batch_streams_progress_and_removes_everything(): void
    {
        Storage::fake('local');
        $batch = DB::table('trace_batches')->insertGetId(['label' => 'hapus', 'status' => 'done', 'created_at' => now(), 'updated_at' => now()]);
        $file = DB::table('trace_files')->insertGetId([
            'batch_id' => $batch, 'original_name' => 'a.csv', 'station_code' => 10, 'pos_key' => 'W1', 'log_no' => 0, 'status' => 'ok',
            'file_hash' => str_repeat('b', 64), 'stored_path' => "trace/batch_{$batch}/raw/a.csv", 'created_at' => now(), 'updated_at' => now(),
        ]);
        Storage::disk('local')->put("trace/batch_{$batch}/raw/a.csv", 'x');
        DB::table('trace_events')->insert(array_map(fn ($i) => [
            'file_id' => $file, 'station_code' => 10, 'part_date' => '2026-11-25', 'serial' => sprintf('%04d', $i),
            'scanned_at' => '2026-11-25 10:00:00', 'clock_ok' => true,
        ], range(1, 30)));

        $res = $this->delete("/api/trace/batches/{$batch}", [], ['Accept' => 'application/x-ndjson']);
        $res->assertOk();
        $lines = array_map(fn ($l) => json_decode($l, true), array_filter(explode("\n", $res->streamedContent())));
        $pcts = array_column(array_filter($lines, fn ($m) => $m['type'] === 'progress'), 'pct');
        $this->assertSame(100, end($pcts));
        $this->assertEquals($pcts, collect($pcts)->sort()->values()->all()); // naik bertahap, tidak mundur
        $result = end($lines);
        $this->assertSame(['type' => 'result', 'ok' => true, 'files' => 1, 'events' => 30], array_intersect_key($result, array_flip(['type', 'ok', 'files', 'events'])));
        $this->assertSame(0, DB::table('trace_events')->count());
        $this->assertFalse(DB::table('trace_batches')->where('id', $batch)->exists());
        Storage::disk('local')->assertMissing("trace/batch_{$batch}/raw/a.csv");

        $this->delete("/api/trace/batches/{$batch}", [], ['Accept' => 'application/json'])->assertNotFound();
    }

    /** Buat batch + 1 file per kode, lalu event: [kode, serial, jam, nilai?, judgement?] (tanggal QR 2026-11-30). */
    private function seedEvents(array $rows, string $date = '2026-11-30'): void
    {
        $scanDate = date('Y-m-d', strtotime($date.' +1 day'));
        $batch = DB::table('trace_batches')->insertGetId(['label' => 'uji', 'status' => 'done', 'created_at' => now(), 'updated_at' => now()]);
        $files = [];
        foreach ($rows as [$code, $serial, $time, $val, $j]) {
            $files[$code] ??= DB::table('trace_files')->insertGetId([
                'batch_id' => $batch, 'original_name' => "f{$code}.csv", 'station_code' => $code, 'pos_key' => DB::table('trace_stations')->where('code', $code)->value('pos_key'),
                'log_no' => $code % 10, 'status' => 'ok', 'file_hash' => str_repeat('c', 64), 'stored_path' => "x/{$code}_{$date}.csv",
                'part_date_from' => $date, 'part_date_to' => $date, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('trace_events')->insert([
                'file_id' => $files[$code], 'station_code' => $code, 'part_date' => $date, 'serial' => $serial, 'dc_code' => 401,
                'scanned_at' => "{$scanDate} {$time}", 'clock_ok' => true, 'shift' => 2, 'prod_date' => $date,
                'measure_value' => $val, 'measure_label' => $val !== null ? 'Berat W1' : null,
                'limit_upper' => $val !== null ? 15000 : null, 'limit_lower' => $val !== null ? 5000 : null, 'judgement' => $j,
            ]);
        }
    }

    public function test_screening_colors_cycles_and_gaps_between_positions(): void
    {
        $this->seedEvents([
            // 2115: NG 65533 lalu diulang sampai OK -> KUNING; log2 ditulis 1 dtk sesudah log3 tetap 1 cycle
            [10, '2115', '00:49:52', null, null], [13, '2115', '00:49:57', 65533, 'NG'], [12, '2115', '00:49:58', null, null],
            [10, '2115', '00:50:33', null, null], [13, '2115', '00:50:36', 8744, 'OK'], [12, '2115', '00:50:37', null, null],
            [20, '2115', '01:05:32', null, null],
            // 2200: 1x NG tidak diulang -> MERAH (NG lolos)
            [13, '2200', '02:00:00', 15200, 'NG'], [20, '2200', '02:10:00', null, null],
            // 2300: 1x OK -> HIJAU
            [13, '2300', '03:00:00', 9000, 'OK'],
        ]);

        $t = $this->getJson('/api/trace/serial?date=2026-11-30&serial=2115')->assertOk()->json();
        $c13 = collect($t['codes'])->firstWhere('code', 13);
        $this->assertSame('yellow', $c13['quality']);
        $this->assertSame(1, $c13['ng']);
        $this->assertSame(39, $c13['total_gap']);
        $this->assertStringContainsString('65533', $c13['explain']);
        $w1 = $t['analysis']['positions']['W1'];
        $this->assertCount(2, $w1['cycles'], 'log2 sesudah log3 tidak boleh dihitung cycle baru');
        $this->assertSame(35, $w1['cycles'][1]['gap_from_prev']); // 00:49:58 -> 00:50:33
        $step = $t['analysis']['between']['steps'][0];
        $this->assertSame(['W1', 'W2', 895], [$step['from'], $step['to'], $step['gap']]); // 00:50:37 -> 01:05:32
        $this->assertSame('yellow', $t['analysis']['overall']['quality']);
        $this->assertContains('NGULANG', array_column($t['alerts'], 'type'));
        // status mesin yang sudah diketahui: Empty Weight belum aktif, W2 log1 diperbaiki
        $this->assertSame('belum_aktif', collect($t['codes'])->firstWhere('code', 50)['state']);
        $this->assertSame('perbaikan', collect($t['codes'])->firstWhere('code', 21)['state']);

        $red = $this->getJson('/api/trace/serial?date=2026-11-30&serial=2200')->assertOk()->json();
        $this->assertSame('red', collect($red['codes'])->firstWhere('code', 13)['quality']);
        $this->assertContains('NGLOLOS', array_column($red['alerts'], 'type'));
        $this->assertSame('green', collect($this->getJson('/api/trace/serial?date=2026-11-30&serial=2300')->json('codes'))->firstWhere('code', 13)['quality']);
    }

    public function test_final_weight_differences_between_cycles_and_weight2_minus_weight1(): void
    {
        $this->seedEvents([
            // 2400: W1 log3 2 cycle, W2 log3 1 cycle -> c2−c1 W1, W2−W1 cycle 1, cycle 2 di-HOLD
            [13, '2400', '01:00:00', 9000, 'OK'], [13, '2400', '01:01:00', 9050, 'OK'], [23, '2400', '01:20:00', 11866, null],
            // 2500: W1 3 cycle, W2 log3 tanpa serial -> selisih antar weight belum bisa dihitung
            [13, '2500', '02:00:00', 65533, 'NG'], [13, '2500', '02:01:00', 8744, 'OK'], [13, '2500', '02:02:00', 8750, 'OK'],
        ]);

        $w = $this->getJson('/api/trace/serial?date=2026-11-30&serial=2400')->assertOk()->json('analysis.weights');
        $this->assertSame([2, 1], [$w['W1']['n'], $w['W2']['n']]);
        $this->assertEquals(50, $w['W1']['diffs'][0]['diff']);
        $this->assertEquals(2866, $w['cross'][0]['diff']); // W2 − W1 (11866 − 9000)
        $this->assertSame(['ok', 'hold'], array_column($w['cross'], 'state'));
        $this->assertSame(1, $w['hold']);
        $this->assertStringContainsString('cycle 1: 11866 − 9000 = +2866', implode("\n", $w['lines']));
        $this->assertStringContainsString('W2−W1: c1 +2866, c2 HOLD', $w['short']); // kolom tabel tracking & Excel

        $w = $this->getJson('/api/trace/serial?date=2026-11-30&serial=2500')->assertOk()->json('analysis.weights');
        $this->assertEquals([-56789, 6], array_column($w['W1']['diffs'], 'diff')); // c2−c1, c3−c2
        $this->assertTrue($w['W1']['diffs'][0]['abnormal']);
        $this->assertSame(['no_w2', 'no_w2', 'no_w2'], array_column($w['cross'], 'state'));
        $this->assertStringContainsString('belum bisa dihitung', $w['short']);
    }

    public function test_checksheet_is_saved_and_resumed_per_serial(): void
    {
        $this->seedEvents([[13, '2174', '01:06:51', 8724, 'OK'], [20, '2174', '01:21:47', null, null]]);
        $id = $this->postJson('/api/trace/checksheets', ['sheet_date' => '2026-12-01', 'shift' => '2', 'items' => [
            ['pos_key' => 'W1', 'serial' => '2174', 'qty' => 1, 'masalah' => 'NG weight +'],
            ['pos_key' => 'LAIN', 'pos_text' => 'Camera thrust bearing', 'serial' => '9999', 'masalah' => 'missjudge'],
            ['pos_key' => '', 'serial' => '', 'masalah' => ''], // baris kosong dilewati
        ]])->assertOk()->assertJsonCount(2, 'items')->json('checksheet.id');
        $this->postJson('/api/trace/checksheets', ['sheet_date' => '2026-12-01', 'items' => [['serial' => '21x4']]])->assertStatus(422);

        $res = $this->post("/api/trace/checksheets/{$id}/resume");
        $lines = array_map(fn ($l) => json_decode($l, true), array_filter(explode("\n", $res->streamedContent())));
        $this->assertSame(['type' => 'result', 'ok' => true], array_intersect_key(end($lines), ['type' => 1, 'ok' => 1]));
        $items = DB::table('trace_checksheet_items')->where('checksheet_id', $id)->orderBy('no')->get();
        $this->assertSame(['green', 'not_found'], $items->pluck('resume_state')->all());
        $this->assertSame('2026-11-30', $items[0]->trace_date); // shift malam 01-12 = produksi 30-11 shift 2
        $this->assertStringContainsString('PERHATIAN: checksheet menulis "NG weight +"', $items[0]->resume_text);
        $this->getJson("/api/trace/checksheets/{$id}")->assertOk()->assertJsonPath('checksheet.status', 'resumed');
    }

    public function test_upload_page_has_tracing_sections(): void
    {
        $this->get('/upload')->assertOk()
            ->assertSee('Upload Log Mesin')
            ->assertSee('Tracing Serial Number')
            ->assertSee('Data Logging (Tracking)')
            ->assertSee('Checksheet Masalah + Resume Sistem')
            ->assertSee('Riwayat Upload');
    }
}
