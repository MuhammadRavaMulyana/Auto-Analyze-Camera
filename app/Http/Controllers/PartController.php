<?php

namespace App\Http\Controllers;

use App\Services\CameraData;
use App\Support\CameraRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PartController extends Controller
{
    public function __construct(private CameraData $data) {}

    public function logs(Request $request)
    {
        $dates = $this->data->availableDates();
        $hasReference = Storage::disk('local')->exists('monitoring/prog-38-reference.json');
        if ($hasReference && ($request->query('source') === 'prog38' || (!$dates && !$request->filled('source') && !$request->filled('date')))) {
            $log = Storage::disk('local')->json('monitoring/prog-38-reference.json');
            $rows = $log['rows'] ?? [];
            $perPage = 50;
            $lastPage = max(1, (int) ceil(count($rows) / $perPage));
            $page = min($lastPage, max(1, $request->integer('page', 1)));
            return view('pages.logs-prog38', [
                'rows' => new LengthAwarePaginator(array_slice($rows, ($page - 1) * $perPage, $perPage, true), count($rows), $perPage, $page, [
                    'path' => route('logs'),
                    'query' => ['source' => 'prog38'],
                ]),
                'registers' => $log['registers'] ?? [],
            ]);
        }

        return view('pages.logs', [
            'dates' => $dates,
            'latest' => $this->data->latestDate(),
            'hasReference' => $hasReference,
        ]);
    }

    /** Data logging per part (server-side pagination + filter). */
    public function index(Request $request): JsonResponse
    {
        $base = DB::table('parts');
        if ($request->filled('upload_id')) {
            $base->where('upload_id', (int) $request->query('upload_id'));
        }
        if ($request->filled('date')) {
            $base->where('prod_date', $request->date('date')?->toDateString());
        }
        if (in_array($request->query('shift'), ['1', '2'], true)) {
            $base->where('shift', (int) $request->query('shift'));
        }
        if ($request->filled('model') && $request->query('model') !== '*') {
            $base->where('model', (string) $request->query('model'));
        }
        if (in_array($request->query('set'), ['1', '2', '3', '4'], true)) {
            $base->where('set_no', (int) $request->query('set'));
        }
        if ($request->filled('q')) {
            $q = '%'.str_replace(['%', '_'], ['\%', '\_'], (string) $request->query('q')).'%';
            $base->where(fn ($w) => $w->where('image_file', 'like', $q)->orWhere('counter', 'like', $q));
        }

        // Ringkasan untuk filter aktif (sebelum filter hasil)
        $agg = (clone $base)->selectRaw("COUNT(*) AS n,
            SUM(total_status='NG') AS ng,
            SUM(total_status='OK' AND (front_result='OK*' OR rear_result='OK*')) AS okstar,
            SUM(total_status='OK' AND NOT (COALESCE(front_result,'')='OK*' OR COALESCE(rear_result,'')='OK*')) AS ok,
            SUM(logic_mismatch=1) AS mismatch,
            MIN(measured_at) AS first_at, MAX(measured_at) AS last_at")->first();

        $result = (string) $request->query('result', '');
        if ($result === 'NG') {
            $base->where('total_status', 'NG');
        } elseif ($result === 'OK*') {
            $base->where('total_status', 'OK')->where(fn ($w) => $w->where('front_result', 'OK*')->orWhere('rear_result', 'OK*'));
        } elseif ($result === 'OK') {
            $base->where('total_status', 'OK')
                ->whereRaw("NOT (COALESCE(front_result,'')='OK*' OR COALESCE(rear_result,'')='OK*')");
        } elseif ($result === 'MISMATCH') {
            $base->where('logic_mismatch', 1);
        }

        $dir = $request->query('sort') === 'desc' ? 'desc' : 'asc';
        $perPage = min(500, max(10, (int) $request->query('per_page', 50)));
        $p = $base->orderBy('measured_at', $dir)->orderBy('id', $dir)
            ->paginate($perPage, CameraRegistry::partColumns());

        return response()->json([
            'data' => $p->items(),
            'meta' => ['page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'total' => $p->total(), 'per_page' => $perPage],
            'summary' => [
                'n' => (int) ($agg->n ?? 0), 'ok' => (int) ($agg->ok ?? 0), 'okstar' => (int) ($agg->okstar ?? 0),
                'ng' => (int) ($agg->ng ?? 0), 'mismatch' => (int) ($agg->mismatch ?? 0),
                'first_at' => $agg->first_at ?? null, 'last_at' => $agg->last_at ?? null,
            ],
        ]);
    }

    /** Detail satu part: semua nilai tool + threshold + jalur routing. */
    public function show(int $id): JsonResponse
    {
        $part = DB::table('parts')->where('id', $id)->first(CameraRegistry::partColumns());
        abort_if(! $part, 404, 'Part tidak ditemukan');
        $thr = $this->data->thresholds($part->program_rev);
        $tools = [];
        foreach (CameraRegistry::tools() as $t) {
            $metrics = [];
            $ran = false;
            foreach ($t['metrics'] as $m) {
                $v = $part->{$m['column']};
                $ran = $ran || $v !== null;
                $th = $thr[$t['code'].'.'.$m['key']] ?? ['lower' => null, 'upper' => null];
                $metrics[] = ['key' => $m['key'], 'label' => $m['label'], 'unit' => $m['unit'] ?? '', 'value' => $v,
                    'lower' => $th['lower'], 'upper' => $th['upper']];
            }
            $jdg = ! empty($t['jdg']) ? $part->{$t['jdg']} : null;
            $cls = ! empty($t['class']) ? $part->{$t['class']} : null;
            $ran = $ran || $jdg !== null || $cls !== null;
            $tools[] = ['code' => $t['code'], 'label' => $t['label'], 'group' => $t['group'], 'type' => $t['type'],
                'ran' => $ran, 'jdg' => $jdg, 'class' => $cls, 'metrics' => $metrics, 'set' => $t['set'] ?? null,
                'side' => $t['side'] ?? null, 'path' => $t['path'] ?? null];
        }
        $base = config('camera.image_base_url');

        return response()->json([
            'part' => $part,
            'tools' => $tools,
            'shift_label' => CameraRegistry::scopeLabel('shift'.$part->shift),
            'image_url' => ($base && $part->image_file) ? rtrim($base, '/').'/'.rawurlencode($part->image_file) : null,
            'upload' => DB::table('uploads')->where('id', $part->upload_id)->first(['id', 'original_name']),
        ]);
    }
}
