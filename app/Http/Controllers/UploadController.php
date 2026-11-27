<?php

namespace App\Http\Controllers;

use App\Models\Upload;
use App\Services\AnalyzerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UploadController extends Controller
{
    public function __construct(private AnalyzerService $analyzer) {}

    public function index()
    {
        return view('pages.upload', [
            'maxMb' => round(config('camera.upload_max_kb') / 1024),
            'extensions' => config('camera.upload_extensions'),
        ]);
    }

    /**
     * Terima file (drag & drop), simpan, lalu jalankan engine Python.
     * Respons berupa NDJSON yang di-stream: log proses muncul baris per baris di browser.
     */
    public function store(Request $request): StreamedResponse|JsonResponse
    {
        $maxKb = (int) config('camera.upload_max_kb');
        $request->validate(
            ['file' => ['required', 'file', 'max:'.$maxKb]],
            [
                'file.required' => 'Tidak ada file yang diterima.',
                'file.max' => 'Ukuran file melebihi '.round($maxKb / 1024).' MB.',
                'file.uploaded' => 'Upload gagal (cek batas upload_max_filesize / post_max_size di php.ini).',
            ]
        );
        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension());
        if (! in_array($ext, config('camera.upload_extensions'), true)) {
            return response()->json(['message' => "Format .$ext tidak didukung. Gunakan CSV, TXT, atau XLSX."], 422);
        }

        $original = mb_substr($file->getClientOriginalName(), 0, 250);
        $safe = Str::slug(pathinfo($original, PATHINFO_FILENAME), '_') ?: 'file';
        $name = now()->format('Ymd_His').'_'.Str::lower(Str::random(5)).'_'.Str::limit($safe, 80, '').'.'.$ext;
        $path = $file->storeAs('uploads/'.now()->format('Y/m'), $name, 'local');
        $full = Storage::disk('local')->path($path);

        $upload = Upload::create([
            'original_name' => $original,
            'stored_path' => $path,
            'file_size' => filesize($full) ?: 0,
            'file_hash' => hash_file('sha256', $full),
            'status' => 'processing',
        ]);

        return response()->stream(function () use ($upload, $full, $original) {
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
            $send(['type' => 'upload', 'upload_id' => $upload->id, 'file' => $original]);

            $run = $this->analyzer->ingest($full, $upload->id, $original, $send);

            $upload->refresh();
            if ($upload->status === 'processing') {
                $upload->update([
                    'status' => 'failed',
                    'error_message' => $run['result']['error'] ?? (trim($run['stderr']) ?: 'Engine berhenti tanpa hasil'),
                ]);
            }
            if (! $run['result']) {
                $send(['type' => 'result', 'ok' => false, 'upload_id' => $upload->id,
                    'error' => trim($run['stderr']) ?: 'Engine Python berhenti tanpa hasil (exit '.$run['exit'].').']);
            }
        }, 200, [
            'Content-Type' => 'application/x-ndjson; charset=utf-8',
            'Cache-Control' => 'no-cache, no-store',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    public function list(Request $request): JsonResponse
    {
        $p = Upload::query()->orderByDesc('id')->paginate(min(50, max(5, (int) $request->query('per_page', 10))));

        return response()->json([
            'data' => collect($p->items())->map(fn (Upload $u) => $this->present($u))->all(),
            'meta' => ['page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'total' => $p->total()],
        ]);
    }

    public function show(Upload $upload): JsonResponse
    {
        return response()->json($this->present($upload, true));
    }

    public function destroy(Upload $upload): JsonResponse
    {
        $dates = $upload->prodDates();
        // File collector tetap di folder FTP kamera: website read-only, hanya salinan upload manual yang dihapus.
        if (! $upload->fromCollector() && $upload->stored_path && Storage::disk('local')->exists($upload->stored_path)) {
            Storage::disk('local')->delete($upload->stored_path);
        }
        $upload->delete(); // parts ikut terhapus (FK cascade)
        if ($dates) {
            // tanggal sesudahnya memakai data ini sebagai baseline -> ikut dianalisa ulang
            $last = max($dates);
            $horizon = date('Y-m-d', strtotime($last.' +'.((int) (\App\Support\CameraRegistry::settings()['analysis']['baseline_days'] ?? 14)).' days'));
            $later = DB::table('parts')->where('prod_date', '>', $last)->where('prod_date', '<=', $horizon)
                ->distinct()->orderBy('prod_date')->pluck('prod_date')->all();
            $dates = array_values(array_unique(array_merge($dates, $later)));
            @set_time_limit(0);
            $this->analyzer->analyze($dates);
        }

        return response()->json(['ok' => true, 'reanalyzed' => $dates]);
    }

    private function present(Upload $u, bool $full = false): array
    {
        $out = [
            'id' => $u->id,
            'file' => $u->original_name,
            'size' => (int) $u->file_size,
            'source' => $u->source ?: 'upload',
            'status' => $u->status,
            'format' => $u->detected_format,
            'rows_total' => (int) $u->rows_total,
            'rows_valid' => (int) $u->rows_valid,
            'rows_skipped' => (int) $u->rows_skipped,
            'rows_duplicate' => (int) $u->rows_duplicate,
            'rows_inserted' => (int) $u->rows_inserted,
            'date_from' => $u->date_from?->format('Y-m-d H:i:s'),
            'date_to' => $u->date_to?->format('Y-m-d H:i:s'),
            'prod_dates' => $u->prodDates(),
            'duration_ms' => $u->duration_ms,
            'error' => $u->status === 'failed' ? Str::limit((string) $u->error_message, 300) : null,
            'created_at' => $u->created_at?->format('Y-m-d H:i:s'),
        ];
        if ($full) {
            $out['summary'] = $u->summary;
            $out['mapping'] = $u->mapping;
            $out['log'] = $u->log;
        }

        return $out;
    }
}
