<?php

namespace App\Http\Controllers;

use App\Services\AnalyzerService;
use App\Services\CameraData;
use App\Support\CameraRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AnalysisController extends Controller
{
    public function __construct(private CameraData $data, private AnalyzerService $analyzer) {}

    public function index(Request $request)
    {
        return view('pages.analysis', [
            'dates' => $this->data->availableDates(),
            'date' => $this->prodDate($request, $this->data),
            'rules' => CameraRegistry::rules(),
            'settings' => CameraRegistry::settings()['analysis'] ?? [],
        ]);
    }

    /** Hasil analisis 1 hari: Shift 1, Shift 2, Harian (statistik + temuan R1-R9). */
    public function data(Request $request): JsonResponse
    {
        $date = $this->prodDate($request, $this->data);
        $model = $this->model($request);
        $this->data->ensureFresh($date);
        $runs = $this->data->runs($date, $model);
        $windows = [];
        foreach (CameraData::SCOPES as $sc) {
            [$s, $e] = CameraRegistry::window($date, $sc);
            $windows[$sc] = ['start' => CameraData::localMs($s), 'end' => CameraData::localMs($e),
                'label' => CameraRegistry::scopeLabel($sc), 'range' => CameraRegistry::scopeRange($sc)];
        }

        return response()->json([
            'date' => $date,
            'model' => $model,
            'models' => $this->data->modelsFor($date),
            'runs' => $runs,
            'windows' => $windows,
            'metrics' => array_map(fn ($m) => collect($m)->only(['tool', 'tool_label', 'metric', 'label', 'unit', 'group', 'type', 'display'])->all(), CameraRegistry::metrics()),
            'groups' => CameraRegistry::groups(),
        ]);
    }

    /** Jalankan ulang engine untuk tanggal produksi. */
    public function run(Request $request): JsonResponse
    {
        $date = $this->prodDate($request, $this->data);
        $res = $this->analyzer->analyze([$date]);

        return response()->json([
            'ok' => (bool) ($res['result']['ok'] ?? false),
            'error' => $res['result']['error'] ?? (($res['exit'] ?? 1) !== 0 ? trim($res['stderr']) : null),
            'logs' => $res['logs'],
            'duration_ms' => $res['result']['duration_ms'] ?? null,
        ]);
    }
}
