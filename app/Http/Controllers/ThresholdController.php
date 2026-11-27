<?php

namespace App\Http\Controllers;

use App\Services\AnalyzerService;
use App\Support\CameraRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ThresholdController extends Controller
{
    public function __construct(private AnalyzerService $analyzer) {}

    public function index()
    {
        return view('pages.thresholds');
    }

    public function data(Request $request): JsonResponse
    {
        $revs = DB::table('thresholds')->distinct()->orderBy('program_rev')->pluck('program_rev')->all();
        $partRevs = DB::table('parts')->whereNotNull('program_rev')->distinct()->pluck('program_rev')->all();
        $rev = (string) $request->query('rev', '') ?: CameraRegistry::defaultRevision();
        $rows = DB::table('thresholds')->where('program_rev', $rev)->get()->keyBy(fn ($r) => $r->tool_code.'.'.$r->metric);
        $groups = CameraRegistry::groups();
        $types = CameraRegistry::types();
        $items = [];
        foreach (CameraRegistry::tools() as $t) {
            foreach ($t['metrics'] as $m) {
                $r = $rows->get($t['code'].'.'.$m['key']);
                $items[] = [
                    'tool_code' => $t['code'], 'tool' => $t['label'], 'metric' => $m['key'], 'metric_label' => $m['label'],
                    'group' => $groups[$t['group']] ?? $t['group'], 'type' => $types[$t['type']] ?? $t['type'],
                    'runs_when' => $t['runs_when'] ?? '', 'purpose' => $t['purpose'] ?? '',
                    'lower' => $r->lower_limit ?? null, 'upper' => $r->upper_limit ?? null,
                    'unit' => $r->unit ?? ($m['unit'] ?? ''), 'note' => $r->note ?? '',
                    'default' => $m['default'] ?? [], 'updated_at' => $r->updated_at ?? null,
                ];
            }
        }

        return response()->json([
            'rev' => $rev,
            'revisions' => array_values(array_unique(array_merge($revs, $partRevs, [CameraRegistry::defaultRevision()]))),
            'default_rev' => CameraRegistry::defaultRevision(),
            'items' => $items,
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $v = $request->validate([
            'rev' => ['required', 'string', 'max:40'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.tool_code' => ['required', 'string', 'max:40'],
            'items.*.metric' => ['required', 'string', 'max:20'],
            'items.*.lower' => ['nullable', 'numeric'],
            'items.*.upper' => ['nullable', 'numeric'],
            'items.*.unit' => ['nullable', 'string', 'max:20'],
            'items.*.note' => ['nullable', 'string', 'max:255'],
            'reanalyze' => ['nullable', 'boolean'],
        ]);
        $known = collect(CameraRegistry::metrics())->map(fn ($m) => $m['tool'].'.'.$m['metric'])->flip();
        $errors = [];
        foreach ($v['items'] as $i => $it) {
            if (! $known->has($it['tool_code'].'.'.$it['metric'])) {
                $errors["items.$i.tool_code"] = 'Tool/metrik tidak dikenal.';
            }
            if (isset($it['lower'], $it['upper']) && $it['lower'] !== null && $it['upper'] !== null && (float) $it['lower'] > (float) $it['upper']) {
                $errors["items.$i.lower"] = "Batas bawah {$it['tool_code']} lebih besar dari batas atas.";
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        DB::transaction(function () use ($v) {
            foreach ($v['items'] as $it) {
                $key = ['program_rev' => $v['rev'], 'tool_code' => $it['tool_code'], 'metric' => $it['metric']];
                $vals = [
                    'lower_limit' => $it['lower'] ?? null, 'upper_limit' => $it['upper'] ?? null,
                    'unit' => $it['unit'] ?? null, 'note' => $it['note'] ?? null, 'updated_at' => DB::raw('NOW()'),
                ];
                if (DB::table('thresholds')->where($key)->exists()) {
                    DB::table('thresholds')->where($key)->update($vals);
                } else {
                    DB::table('thresholds')->insert($key + $vals + ['created_at' => DB::raw('NOW()')]);
                }
            }
        });

        $dates = [];
        if ($request->boolean('reanalyze')) {
            $last = DB::table('parts')->max('prod_date');
            if ($last) {
                $dates = DB::table('parts')->where('prod_date', '>=', date('Y-m-d', strtotime($last.' -6 days')))
                    ->distinct()->orderBy('prod_date')->pluck('prod_date')->all();
                if ($dates) {
                    @set_time_limit(0);
                    $this->analyzer->analyze($dates);
                }
            }
        }

        return response()->json(['ok' => true, 'saved' => count($v['items']), 'reanalyzed' => $dates]);
    }

    /** Salin set threshold ke revisi program baru. */
    public function copy(Request $request): JsonResponse
    {
        $v = $request->validate(['from' => ['required', 'string', 'max:40'], 'to' => ['required', 'string', 'max:40', 'different:from']]);
        if (DB::table('thresholds')->where('program_rev', $v['to'])->exists()) {
            return response()->json(['ok' => false, 'message' => "Revisi {$v['to']} sudah ada."], 422);
        }
        $rows = DB::table('thresholds')->where('program_rev', $v['from'])->get();
        foreach ($rows as $r) {
            DB::table('thresholds')->insert([
                'program_rev' => $v['to'], 'tool_code' => $r->tool_code, 'metric' => $r->metric,
                'lower_limit' => $r->lower_limit, 'upper_limit' => $r->upper_limit, 'unit' => $r->unit,
                'note' => 'Disalin dari '.$v['from'], 'created_at' => DB::raw('NOW()'), 'updated_at' => DB::raw('NOW()'),
            ]);
        }

        return response()->json(['ok' => true, 'copied' => $rows->count()]);
    }
}
