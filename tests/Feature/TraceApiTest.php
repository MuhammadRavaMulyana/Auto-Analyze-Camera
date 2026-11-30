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
        $this->getJson('/api/trace/serial?date=2026-11-26&serial=0446')->assertOk()
            ->assertJsonPath('found', false)->assertJsonPath('other_dates.0.date', '2026-11-25');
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

    public function test_upload_page_has_tracing_sections(): void
    {
        $this->get('/upload')->assertOk()
            ->assertSee('Upload Log Mesin')
            ->assertSee('Tracing Serial Number')
            ->assertSee('Data Logging (Tracking)')
            ->assertSee('Riwayat Upload');
    }
}
