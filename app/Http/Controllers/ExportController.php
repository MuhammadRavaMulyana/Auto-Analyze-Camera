<?php

namespace App\Http\Controllers;

use App\Models\ExportFile;
use App\Services\AnalyzerService;
use App\Services\CameraData;
use App\Support\CameraRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ExportController extends Controller
{
    private const SCOPE_FILE = ['shift1' => 'Shift1', 'shift2' => 'Shift2', 'day' => 'Harian'];

    public function __construct(private CameraData $data, private AnalyzerService $analyzer) {}

    public function index(Request $request)
    {
        return view('pages.export', [
            'dates' => $this->data->availableDates(),
            'date' => $this->prodDate($request, $this->data),
        ]);
    }

    /** Ringkasan tiap scope untuk kartu export. */
    public function scopes(Request $request): JsonResponse
    {
        $date = $this->prodDate($request, $this->data);
        $model = $this->model($request);
        $this->data->ensureFresh($date);
        $runs = $this->data->runs($date, $model, false);
        $out = [];
        foreach ($runs as $sc => $r) {
            $out[$sc] = [
                'label' => CameraRegistry::scopeLabel($sc),
                'range' => CameraRegistry::scopeRange($sc),
                'parts' => (int) ($r['parts_count'] ?? 0),
                'ok' => (int) ($r['ok_count'] ?? 0),
                'okstar' => (int) ($r['okstar_count'] ?? 0),
                'ng' => (int) ($r['ng_count'] ?? 0),
                'yield' => $r['yield_pct'] ?? null,
                'status' => $r['status'] ?? 'kosong',
                'anomalies' => (int) ($r['anomaly_count'] ?? 0),
            ];
        }

        return response()->json(['date' => $date, 'model' => $model, 'models' => $this->data->modelsFor($date), 'scopes' => $out]);
    }

    public function store(Request $request): JsonResponse
    {
        $v = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'scope' => ['required', 'in:shift1,shift2,day'],
            'format' => ['required', 'in:xlsx,csv'],
            'model' => ['nullable', 'string', 'max:40'],
        ]);
        $model = ($v['model'] ?? '*') ?: '*';
        @set_time_limit(0);
        $this->data->ensureFresh($v['date']);

        $suffix = $model === '*' ? '' : '_'.Str::slug(str_replace('/', '-', $model), '');
        $fileName = 'Laporan_Kamera_L4_'.str_replace('-', '', $v['date']).'_'.self::SCOPE_FILE[$v['scope']].$suffix.'.'.$v['format'];
        $rel = 'exports/'.$v['date'].'/'.now()->format('His').'_'.$fileName;
        $full = Storage::disk('local')->path($rel);

        try {
            $res = $this->analyzer->assertOk(
                $this->analyzer->export($v['date'], $v['scope'], $model, $v['format'], $full), 'Export');
        } catch (\RuntimeException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 500);
        }

        $exp = ExportFile::create([
            'prod_date' => $v['date'], 'scope' => $v['scope'], 'model' => $model, 'format' => $v['format'],
            'file_name' => $fileName, 'file_path' => $rel, 'file_size' => (int) ($res['size'] ?? 0),
            'parts_count' => (int) ($res['parts'] ?? 0),
        ]);

        return response()->json(['ok' => true, 'export' => $this->present($exp), 'duration_ms' => $res['duration_ms'] ?? null]);
    }

    public function list(): JsonResponse
    {
        return response()->json(['data' => ExportFile::query()->orderByDesc('id')->limit(30)->get()
            ->map(fn (ExportFile $e) => $this->present($e))->all()]);
    }

    public function download(ExportFile $export)
    {
        abort_unless(Storage::disk('local')->exists($export->file_path), 404, 'File export tidak ditemukan');

        return Storage::disk('local')->download($export->file_path, $export->file_name);
    }

    public function destroy(ExportFile $export): JsonResponse
    {
        Storage::disk('local')->delete($export->file_path);
        $export->delete();

        return response()->json(['ok' => true]);
    }

    private function present(ExportFile $e): array
    {
        return [
            'id' => $e->id,
            'date' => $e->prod_date?->format('Y-m-d'),
            'scope' => $e->scope,
            'scope_label' => CameraRegistry::scopeLabel($e->scope),
            'model' => $e->model,
            'format' => $e->format,
            'file_name' => $e->file_name,
            'size' => (int) $e->file_size,
            'parts' => (int) $e->parts_count,
            'created_at' => $e->created_at?->format('Y-m-d H:i:s'),
            'url' => route('export.download', $e),
        ];
    }
}
