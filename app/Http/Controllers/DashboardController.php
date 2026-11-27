<?php

namespace App\Http\Controllers;

use App\Models\Upload;
use App\Services\AnalyzerService;
use App\Services\CameraData;
use App\Support\CameraRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __construct(private CameraData $data, private AnalyzerService $analyzer) {}

    public function home()
    {
        $cur = CameraRegistry::shiftOf();
        $date = DB::table('parts')->where('prod_date', $cur['prod_date'])->exists() ? $cur['prod_date'] : $this->data->latestDate();
        $this->data->ensureFresh($date);
        $runs = $this->data->runs($date, '*', false);

        $sev = DB::table('anomalies')->where('prod_date', $date)->where('model', '*')
            ->selectRaw('scope, severity, COUNT(*) AS n')->groupBy('scope', 'severity')->get();
        $anomalies = [];
        foreach ($sev as $s) {
            $anomalies[$s->scope][$s->severity] = (int) $s->n;
        }

        return view('pages.home', [
            'cur' => $cur,
            'date' => $date,
            'runs' => $runs,
            'anomalies' => $anomalies,
            'lastUpload' => Upload::query()->orderByDesc('id')->first(),
            'totals' => DB::table('parts')->selectRaw('COUNT(*) AS n, COUNT(DISTINCT prod_date) AS days, MIN(prod_date) AS first, MAX(prod_date) AS last')->first(),
            'uploadsCount' => Upload::query()->where('status', 'done')->count(),
            'exportsCount' => DB::table('exports')->count(),
            'thresholdRevs' => DB::table('thresholds')->distinct()->count('program_rev'),
            'engine' => $this->analyzer->check(),
        ]);
    }

    /** Data ringan untuk header (lonceng notifikasi) — dipanggil berkala. */
    public function status(): JsonResponse
    {
        $cur = CameraRegistry::shiftOf();
        $date = $this->data->latestDate();
        $items = DB::table('anomalies')->where('prod_date', $date)->where('model', '*')->where('scope', 'day')
            ->whereIn('severity', ['critical', 'warning'])
            ->orderByRaw("FIELD(severity,'critical','warning')")->orderBy('rule_code')
            ->limit(6)->get(['rule_code', 'severity', 'title']);
        $count = DB::table('anomalies')->where('prod_date', $date)->where('model', '*')->where('scope', 'day')
            ->whereIn('severity', ['critical', 'warning'])->count();

        return response()->json([
            'now' => now()->format('Y-m-d H:i:s'),
            'current' => $cur + ['label' => CameraRegistry::scopeLabel('shift'.$cur['shift'])],
            'latest_date' => $date,
            'alerts' => ['count' => $count, 'items' => $items],
        ]);
    }

    public function engine(): JsonResponse
    {
        return response()->json($this->analyzer->check(true));
    }
}
