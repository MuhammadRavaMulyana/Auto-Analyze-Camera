<?php

namespace App\Http\Controllers;

use App\Services\AnalyzerService;
use App\Services\TraceExcel;
use App\Services\TraceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Upload & tracing log mesin Comp Assy Line 1.
 * Alur upload: buat batch -> kirim file bertahap (max 20 file / request PHP) -> proses (engine Python, log di-stream).
 */
class TraceController extends Controller
{
    private const EXT = ['csv', 'txt', 'xlsx', 'xlsm'];

    public function __construct(private TraceService $trace, private AnalyzerService $analyzer) {}

    // ------------------------------------------------------------------ upload
    public function createBatch(Request $request): JsonResponse
    {
        $v = $request->validate([
            'label' => ['nullable', 'string', 'max:255'],
            'mode' => ['nullable', 'in:folder,file,campuran'],
            'empty_dirs' => ['nullable', 'array', 'max:500'],
            'empty_dirs.*' => ['string', 'max:600'],
        ]);
        $id = DB::table('trace_batches')->insertGetId([
            'label' => $v['label'] ?? 'Upload '.now()->format('d-m-Y H:i'),
            'mode' => $v['mode'] ?? 'file',
            'status' => 'uploading',
            'empty_dirs' => json_encode(array_values($v['empty_dirs'] ?? [])),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return response()->json(['batch_id' => $id]);
    }

    public function uploadFiles(Request $request, int $batch): JsonResponse
    {
        $request->validate([
            'files' => ['required', 'array', 'max:20'],
            'files.*' => ['file', 'max:'.(int) config('camera.upload_max_kb', 40960)],
            'paths' => ['nullable', 'array'],
            'paths.*' => ['nullable', 'string', 'max:600'],
        ], ['files.*.uploaded' => 'Upload gagal (cek batas upload_max_filesize / post_max_size di php.ini).']);

        return DB::transaction(function () use ($request, $batch) {
            abort_unless(DB::table('trace_batches')->where('id', $batch)->lockForUpdate()->first(), 404, 'Batch tidak ditemukan');

            return $this->saveUploadedFiles($request, $batch);
        });
    }

    private function saveUploadedFiles(Request $request, int $batch): JsonResponse
    {
        $paths = $request->input('paths', []);
        $saved = [];
        $skipped = [];
        foreach ($request->file('files') as $i => $file) {
            $name = mb_substr($file->getClientOriginalName(), 0, 250);
            $ext = strtolower($file->getClientOriginalExtension());
            if (! in_array($ext, self::EXT, true)) {
                $skipped[] = ['name' => $name, 'reason' => "format .$ext bukan log (dilewati)"];

                continue;
            }
            $rel = $this->safeRel($paths[$i] ?? $name, $name);
            $dir = "trace/batch_{$batch}/raw/".trim(dirname($rel), './');
            $hash = hash_file('sha256', $file->getPathname());
            $existing = DB::table('trace_files')->where('batch_id', $batch)
                ->where('relative_path', $rel)->where('file_hash', $hash)->first(['id', 'stored_path']);
            if ($existing && Storage::disk('local')->exists($existing->stored_path)) {
                $saved[] = $existing->id;

                continue;
            }
            $stored = $file->storeAs(rtrim($dir, '/'), basename($rel), 'local');
            abort_unless($stored, 500, 'File upload tidak dapat disimpan.');
            $full = Storage::disk('local')->path($stored);
            if ($existing) {
                $saved[] = $existing->id;

                continue;
            }
            $id = DB::table('trace_files')->insertGetId([
                'batch_id' => $batch, 'original_name' => $name, 'relative_path' => $rel,
                'file_hash' => $hash, 'file_size' => filesize($full) ?: 0,
                'stored_path' => $stored, 'status' => 'uploaded', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $saved[] = $id;
        }
        DB::table('trace_batches')->where('id', $batch)->update([
            'files_total' => DB::table('trace_files')->where('batch_id', $batch)->count(), 'updated_at' => now(),
        ]);

        return response()->json(['saved' => count($saved), 'skipped' => $skipped]);
    }

    /** Path relatif aman (tanpa .. / drive) untuk disimpan di storage. */
    private function safeRel(string $path, string $fallback): string
    {
        $parts = array_filter(preg_split('#[\\\\/]+#', $path), fn ($p) => $p !== '' && $p !== '.' && $p !== '..' && ! str_contains($p, ':'));
        $parts = array_map(fn ($p) => preg_replace('/[^\pL\pN ._()\-]/u', '_', $p), $parts);
        $rel = implode('/', $parts);

        return $rel !== '' ? mb_substr($rel, -580) : $fallback;
    }

    public function process(int $batch): StreamedResponse
    {
        abort_unless(DB::table('trace_batches')->where('id', $batch)->exists(), 404);

        return response()->stream(function () use ($batch) {
            @set_time_limit(0);
            @ignore_user_abort(true);
            while (ob_get_level() > 0) {
                @ob_end_flush();
            }
            $send = function (array $msg): void {
                echo json_encode($msg, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)."\n";
                if (ob_get_level() > 0) {
                    @ob_flush();
                }
                flush();
            };
            $run = $this->analyzer->run(['trace-batch', '--batch-id', (string) $batch], $send, 3600);
            if (! $run['result']) {
                DB::table('trace_batches')->where('id', $batch)->update(['status' => 'failed', 'updated_at' => now()]);
                $send(['type' => 'result', 'ok' => false, 'error' => trim($run['stderr']) ?: 'Engine Python berhenti tanpa hasil.']);
            }
        }, 200, ['Content-Type' => 'application/x-ndjson; charset=utf-8', 'Cache-Control' => 'no-cache, no-store', 'X-Accel-Buffering' => 'no']);
    }

    // ------------------------------------------------------------------ riwayat
    public function batches(Request $request): JsonResponse
    {
        $p = DB::table('trace_batches')->orderByDesc('id')->paginate(min(50, max(5, (int) $request->query('per_page', 10))));

        return response()->json([
            'data' => collect($p->items())->map(fn ($b) => $this->presentBatch($b))->all(),
            'meta' => ['page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'total' => $p->total()],
        ]);
    }

    public function batch(int $batch): JsonResponse
    {
        $b = DB::table('trace_batches')->where('id', $batch)->first();
        abort_unless($b, 404);
        $files = DB::table('trace_files')->where('batch_id', $batch)->orderByRaw("FIELD(status,'butuh_pos','gagal','tanpa_serial','ok','diabaikan','uploaded')")
            ->orderBy('station_code')->orderBy('relative_path')
            ->get(['id', 'original_name', 'relative_path', 'standard_name', 'station_code', 'pos_key', 'log_no', 'kind', 'status',
                'detect_method', 'detect_note', 'machine_title', 'rows_total', 'rows_valid', 'rows_inserted', 'rows_duplicate',
                'rows_skipped', 'rows_bad_clock', 'part_date_from', 'part_date_to', 'scan_from', 'scan_to', 'issues', 'file_size', 'camera_upload_id'])
            ->map(function ($f) {
                $f->issues = json_decode($f->issues ?? 'null', true) ?: [];

                return $f;
            });

        return response()->json($this->presentBatch($b, true) + ['files' => $files]);
    }

    private function presentBatch(object $b, bool $full = false): array
    {
        $out = [
            'id' => $b->id, 'label' => $b->label, 'mode' => $b->mode, 'status' => $b->status,
            'files_total' => (int) $b->files_total, 'files_ok' => (int) $b->files_ok, 'files_no_serial' => (int) $b->files_no_serial,
            'files_need_pos' => (int) $b->files_need_pos, 'files_ignored' => (int) $b->files_ignored, 'files_failed' => (int) $b->files_failed,
            'events_inserted' => (int) $b->events_inserted, 'events_duplicate' => (int) $b->events_duplicate,
            'part_date_from' => $b->part_date_from, 'part_date_to' => $b->part_date_to,
            'duration_ms' => $b->duration_ms, 'created_at' => $b->created_at,
        ];
        if ($full) {
            $out['summary'] = json_decode($b->summary ?? 'null', true);
            $out['log'] = json_decode($b->log ?? 'null', true) ?: [];
        }

        return $out;
    }

    /**
     * Hapus satu upload beserta file & catatan serialnya.
     * Respons NDJSON bertahap: {"type":"progress","pct":0-100,"msg":...} lalu {"type":"result","ok":...}.
     * Catatan serial dihapus per 5.000 baris supaya progres nyata dan tabel tidak terkunci lama.
     * Kalau terputus di tengah, status batch tetap "deleting" dan tombol Hapus bisa diklik lagi (aman diulang).
     */
    public function destroyBatch(int $batch): StreamedResponse
    {
        abort_unless(DB::table('trace_batches')->where('id', $batch)->exists(), 404, 'Upload tidak ditemukan (mungkin sudah dihapus).');

        return response()->stream(function () use ($batch) {
            @set_time_limit(0);
            @ignore_user_abort(true);
            while (ob_get_level() > 0 && ! app()->runningUnitTests()) { // tes menangkap output lewat buffer
                @ob_end_flush();
            }
            $send = function (array $msg): void {
                echo json_encode($msg, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)."\n";
                if (ob_get_level() > 0) {
                    @ob_flush();
                }
                flush();
            };
            $step = fn (int $pct, string $msg) => $send(['type' => 'progress', 'pct' => $pct, 'msg' => $msg]);
            $t0 = microtime(true);
            try {
                DB::table('trace_batches')->where('id', $batch)->update(['status' => 'deleting', 'updated_at' => now()]);
                $files = DB::table('trace_files')->where('batch_id', $batch)->get(['id', 'file_hash', 'standard_path']);
                $fileIds = $files->pluck('id')->all();
                $hashes = $files->pluck('file_hash')->unique()->all();
                $total = $fileIds ? DB::table('trace_events')->whereIn('file_id', $fileIds)->count() : 0;
                $step(5, 'Menghitung data: '.number_format(count($fileIds), 0, ',', '.').' file, '.number_format($total, 0, ',', '.').' catatan serial.');

                $done = 0;
                while ($fileIds) {
                    $ids = DB::table('trace_events')->whereIn('file_id', $fileIds)->limit(5000)->pluck('id')->all();
                    if (! $ids) {
                        break;
                    }
                    $done += DB::table('trace_events')->whereIn('id', $ids)->delete();
                    $step(5 + (int) floor(75 * $done / max(1, $total)), 'Menghapus catatan serial '.number_format($done, 0, ',', '.').' / '.number_format($total, 0, ',', '.').'…');
                }
                $step(80, 'Catatan serial terhapus. Menghapus data file & riwayat upload…');
                DB::table('trace_files')->where('batch_id', $batch)->delete();
                DB::table('trace_batches')->where('id', $batch)->delete();

                $step(88, 'Menghapus file mentah & file standar dari server…');
                Storage::disk('local')->deleteDirectory("trace/batch_{$batch}");
                foreach ($files->pluck('standard_path')->filter()->unique() as $std) {
                    if (! DB::table('trace_files')->where('standard_path', $std)->exists()) {
                        Storage::disk('local')->delete($std);
                    }
                }

                // file identik di upload lain: proses ulang agar catatannya tidak ikut hilang
                $others = $hashes ? DB::table('trace_files')->whereIn('file_hash', $hashes)->whereIn('status', ['ok', 'tanpa_serial'])->get(['id', 'batch_id']) : collect();
                foreach ($others->groupBy('batch_id') as $bid => $list) {
                    $step(92, "File yang sama juga ada di upload #{$bid} — memproses ulang upload itu agar datanya tetap lengkap…");
                    DB::table('trace_files')->whereIn('id', $list->pluck('id'))->update(['status' => 'uploaded']);
                    $this->analyzer->run(['trace-batch', '--batch-id', (string) $bid], null, 3600);
                }

                $step(100, 'Selesai.');
                $send(['type' => 'result', 'ok' => true, 'files' => count($fileIds), 'events' => $done,
                    'reprocessed_batches' => $others->pluck('batch_id')->unique()->values(), 'duration_ms' => (int) ((microtime(true) - $t0) * 1000)]);
            } catch (\Throwable $e) {
                report($e);
                $send(['type' => 'result', 'ok' => false, 'error' => $e->getMessage()]);
            }
        }, 200, ['Content-Type' => 'application/x-ndjson; charset=utf-8', 'Cache-Control' => 'no-cache, no-store', 'X-Accel-Buffering' => 'no']);
    }

    public function assign(Request $request, int $file): JsonResponse
    {
        $v = $request->validate(['pos' => ['required', 'in:W1,W2,CBT,PRV,EW']]);
        $run = $this->analyzer->run(['trace-assign', '--file-id', (string) $file, '--pos', $v['pos']], null, 600);
        $res = $run['result'] ?? null;
        abort_if(! $res || empty($res['ok']), 500, $res['error'] ?? 'Engine gagal memproses file');

        return response()->json($res);
    }

    /** Tetapkan pos untuk banyak file sekaligus (satu proses engine, satu kali relink tanggal). */
    public function assignBulk(Request $request): JsonResponse
    {
        $v = $request->validate([
            'pos' => ['required', 'in:W1,W2,CBT,PRV,EW'],
            'ids' => ['required', 'array', 'min:1', 'max:2000'],
            'ids.*' => ['required', 'integer', 'min:1'],
        ]);
        $ids = array_values(array_unique(array_map('intval', $v['ids'])));
        $run = $this->analyzer->run(
            ['trace-assign', '--file-ids', implode(',', $ids), '--pos', $v['pos']], null, 1800
        );
        $res = $run['result'] ?? null;
        abort_if(! $res || empty($res['ok']), 500, $res['error'] ?? 'Engine gagal memproses file');

        return response()->json($res);
    }

    public function download(Request $request, int $file)
    {
        $f = DB::table('trace_files')->where('id', $file)->first();
        abort_unless($f, 404);
        $useStd = $request->query('type', 'standar') === 'standar' && $f->standard_path;
        $path = $useStd ? $f->standard_path : $f->stored_path;
        abort_unless(Storage::disk('local')->exists($path), 404, 'File tidak ditemukan di server');

        return Storage::disk('local')->download($path, $useStd ? $f->standard_name : $f->original_name);
    }

    // ------------------------------------------------------------------ tracing
    public function meta(Request $request): JsonResponse
    {
        $date = $this->dateParam($request);
        $counts = $date
            ? DB::table('trace_events')->where('part_date', $date)->selectRaw('station_code, COUNT(DISTINCT serial) AS n')
                ->groupBy('station_code')->pluck('n', 'station_code')->map(fn ($n) => (int) $n)
            : collect();

        return response()->json([
            'positions' => $this->trace->positions(),
            'stations' => array_values($this->trace->coverage()),
            'dates' => $this->trace->dates(),
            'date' => $date,
            'counts' => (object) $counts->all(),
        ]);
    }

    public function search(Request $request): JsonResponse
    {
        $shift = in_array($request->query('shift'), ['1', '2'], true) ? (int) $request->query('shift') : null;

        return response()->json(['data' => $this->trace->search((string) $request->query('q', ''), $this->dateParam($request), 30, $shift)]);
    }

    public function serial(Request $request): JsonResponse
    {
        $serial = (string) $request->query('serial', '');
        abort_if(TraceService::normSerial($serial) === '', 422, 'Serial number wajib diisi');

        // tanpa tanggal = kunjungan terbaru serial ini (dropdown tanggal & shift sudah dihapus dari web)
        return response()->json($this->trace->traceSerial($this->dateParam($request), $serial));
    }

    public function drill(Request $request): JsonResponse
    {
        $code = (int) $request->query('code');
        abort_unless($this->trace->stations()->has($code), 422, 'Kode tidak dikenal');

        return response()->json($this->trace->drill(
            $code, $this->dateParam($request), in_array($request->query('shift'), ['1', '2'], true) ? (int) $request->query('shift') : null,
            $request->query('mode') === 'tidak' ? 'tidak' : 'ada', trim((string) $request->query('q', '')),
            max(1, (int) $request->query('page', 1)), min(200, max(10, (int) $request->query('per_page', 50)))
        ));
    }

    /** Filter tabel tracking (dipakai tabel di web & export Excel). */
    private function tableFilters(Request $request): array
    {
        return [
            'date' => $this->dateParam($request),
            'shift' => in_array($request->query('shift'), ['1', '2'], true) ? (int) $request->query('shift') : null,
            'status' => (string) $request->query('status', ''),
            'code' => $request->query('code') ? (int) $request->query('code') : null,
            'code_mode' => $request->query('code_mode') === 'tidak' ? 'tidak' : 'ada',
            'q' => mb_substr(trim((string) $request->query('q', '')), 0, 4000),
            // 1 = tampilkan semua tanggal sekaligus (default: 1 serial dicari -> tanggal terakhir saja)
            'all_dates' => $request->query('all_dates') === '1',
            'sort' => (string) $request->query('sort', 'first'),
            'page' => (int) $request->query('page', 1),
            'per_page' => (int) $request->query('per_page', 50),
        ];
    }

    public function table(Request $request): JsonResponse
    {
        return response()->json($this->trace->table($this->tableFilters($request)));
    }

    /**
     * Export Excel format Log Tracking + warna screening + resume per serial.
     * Bisa 1 tanggal penuh, atau daftar serial (q = "2115, 2116 ...", boleh lintas tanggal bila tanggal dikosongkan).
     */
    public function export(Request $request, TraceExcel $xl)
    {
        @set_time_limit(0);
        $f = $this->tableFilters($request);
        $all = $this->trace->tableAll($f);
        $rows = $all['rows'];
        abort_if(! $rows, 404, 'Tidak ada data untuk filter ini.');
        $shift = $f['shift'];
        $dateTxt = $all['date'] ? date('d-m-Y', strtotime($all['date'])) : 'semua tanggal';
        $title = "Log Tracking Line 1 — tanggal QR {$dateTxt}".($shift ? " · Shift {$shift}" : '')
            .($f['q'] !== '' ? ' · cari: '.mb_substr($f['q'], 0, 80) : '').' · '.count($rows).' serial';
        $sheets = [$xl->tracking($rows, $title)];
        if (count($rows) <= 600) {
            $sheets[] = $xl->flowSheet(array_map(fn ($r, $i) => [
                'head' => 'No '.($i + 1)." · Serial {$r['serial']} · tanggal QR ".date('d-m-Y', strtotime($r['date']))
                    .' · DC '.($r['dc_code'] ?? '-').' · Shift '.($r['shift'] ?? '-').' · '.($r['verdict'] ?? ''),
                'analysis' => $r['analysis'], 'resume' => $r['resume'] ?? '',
            ], $rows, array_keys($rows)));
        }
        $sheets[] = $xl->legendSheet();
        $name = 'Log_Tracking_Line1_'.($all['date'] ? date('dMY', strtotime($all['date'])) : 'multi').($shift ? "_Shift{$shift}" : '')
            .($f['q'] !== '' ? '_'.count($rows).'serial' : '').'.xlsx';

        return response()->download($xl->render($sheets, $name), $name)->deleteFileAfterSend();
    }

    private function dateParam(Request $request): ?string
    {
        $d = (string) $request->query('date', $request->input('date', ''));

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? $d : null;
    }
}
