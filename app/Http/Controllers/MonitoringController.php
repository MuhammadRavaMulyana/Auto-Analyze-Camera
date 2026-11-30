<?php

namespace App\Http\Controllers;

use App\Services\CameraData;
use App\Support\CameraRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class MonitoringController extends Controller
{
    public function __construct(private CameraData $data) {}

    public function index(Request $request)
    {
        return view('pages.monitoring', [
            'dates' => $this->data->availableDates(),
            'date' => $this->prodDate($request, $this->data),
            'scope' => CameraData::validScope($request->query('scope')),
            'tool' => (string) $request->query('tool', 'PART'),
        ]);
    }

    public function datum()
    {
        return view('pages.monitoring-datum', [
            'log' => Storage::disk('local')->json('monitoring/prog-38-reference.json'),
        ]);
    }

    /** KPI, komposisi SET, temuan per tool, dan rata-rata per jig untuk scope. */
    public function overview(Request $request): JsonResponse
    {
        $date = $this->prodDate($request, $this->data);
        $scope = CameraData::validScope($request->query('scope'));
        $model = $this->model($request);
        $this->data->ensureFresh($date);
        $runs = $this->data->runs($date, $model);
        $run = $runs[$scope];

        $toolFindings = [];
        foreach ($run['findings'] ?? [] as $f) {
            $item = ['rule' => $f['rule_code'], 'severity' => $f['severity'], 'title' => $f['title']];
            if ($f['tool_code']) {
                $toolFindings[$f['tool_code']][] = $item;
            }
            foreach ($f['details']['tools'] ?? [] as $t) {
                $code = is_array($t) ? ($t['tool'] ?? null) : $t; // R2 gabungan: objek, R4: kode tool
                if (is_string($code) && $code !== '') {
                    $toolFindings[$code][] = $item;
                }
            }
            foreach ($f['details']['metrics'] ?? [] as $mt) {
                if (is_array($mt) && isset($mt['tool'])) {
                    $toolFindings[$mt['tool']][] = $item;
                }
            }
        }

        [$start, $end] = CameraRegistry::window($date, $scope);
        $jq = DB::table('parts')->where('prod_date', $date)
            ->where('measured_at', '>=', $start->format('Y-m-d H:i:s'))
            ->where('measured_at', '<', $end->format('Y-m-d H:i:s'))
            ->whereNotNull('jig_no')->whereNotNull('edge_x');
        if ($model !== '*') {
            $jq->where('model', $model);
        }
        $jigs = $jq->groupBy('jig_no')->orderBy('jig_no')
            ->selectRaw('jig_no, COUNT(*) AS n, AVG(edge_x) AS x, AVG(edge_y) AS y')->get();

        $scopes = [];
        foreach ($runs as $sc => $r) {
            $scopes[$sc] = $r ? [
                'parts' => (int) $r['parts_count'], 'ok' => (int) $r['ok_count'], 'okstar' => (int) $r['okstar_count'],
                'ng' => (int) $r['ng_count'], 'yield' => $r['yield_pct'], 'status' => $r['status'],
                'anomalies' => (int) $r['anomaly_count'], 'label' => $r['label'], 'range' => $r['range'],
            ] : null;
        }

        return response()->json([
            'date' => $date,
            'scope' => $scope,
            'model' => $model,
            'models' => $this->data->modelsFor($date),
            'window' => $this->window($date, $scope),
            'run' => $run ? collect($run)->except(['stats'])->all() : null,
            'stats' => $run['stats'] ?? [],
            'scopes' => $scopes,
            'tool_findings' => $toolFindings,
            'jigs' => $jigs,
        ]);
    }

    /** Titik run chart + statistik + threshold untuk satu tool. */
    public function series(Request $request): JsonResponse
    {
        $date = $this->prodDate($request, $this->data);
        $scope = CameraData::validScope($request->query('scope'));
        $model = $this->model($request);
        $tool = CameraRegistry::tool((string) $request->query('tool', 'PART'));
        abort_if(! $tool, 404, 'Tool tidak dikenal');

        $runs = $this->data->runs($date, $model, false);
        $run = $runs[$scope];
        $series = $this->data->series($date, $scope, $model, $tool);
        $thr = $this->data->thresholds($series['rev']);

        $metrics = [];
        foreach ($tool['metrics'] as $m) {
            $stat = $run ? $this->data->stat((int) $run['id'], $tool['code'], $m['key']) : null;
            $th = $thr[$tool['code'].'.'.$m['key']] ?? ['lower' => null, 'upper' => null];
            $metrics[] = [
                'key' => $m['key'], 'column' => $m['column'], 'label' => $m['label'], 'unit' => $m['unit'] ?? '',
                'threshold' => ['lower' => $th['lower'], 'upper' => $th['upper']],
                'stats' => $stat ? collect($stat)->except(['extra'])->all() : null,
                'spike_ids' => $stat['extra']['spike_ids'] ?? [],
                'classes' => $stat['extra']['classes'] ?? null,
            ];
        }

        $findings = [];
        if ($run) {
            $findings = DB::table('anomalies')->where('run_id', $run['id'])
                ->where(function ($w) use ($tool) {
                    $w->where('tool_code', $tool['code'])->orWhere('details', 'like', '%"tool": "'.$tool['code'].'"%');
                })
                ->orderByRaw("FIELD(severity,'critical','warning','info')")
                ->get(['rule_code', 'rule_name', 'severity', 'title', 'message', 'suspected_cause', 'occurred_at'])->all();
        }

        return response()->json([
            'date' => $date,
            'scope' => $scope,
            'tool' => collect($tool)->except(['aliases'])->all(),
            'metrics' => $metrics,
            'columns' => array_merge(['t', 'id', 'jdg', 'set', 'jig', 'shift'], array_column($tool['metrics'], 'key'),
                ! empty($tool['class']) ? ['class'] : []),
            'points' => $series['points'],
            'revisions' => $series['revisions'],
            'program_rev' => $series['rev'],
            'window' => $this->window($date, $scope),
            'findings' => $findings,
        ]);
    }

    private function window(string $date, string $scope): array
    {
        [$start, $end] = CameraRegistry::window($date, $scope);
        [, $s2] = CameraRegistry::window($date, 'shift2');

        return [
            'start' => CameraData::localMs($start),
            'end' => CameraData::localMs($end),
            'shift2' => CameraData::localMs($s2),
            'label' => CameraRegistry::scopeLabel($scope),
            'range' => CameraRegistry::scopeRange($scope),
        ];
    }
}
