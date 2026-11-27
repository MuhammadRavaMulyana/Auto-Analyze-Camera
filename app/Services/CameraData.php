<?php

namespace App\Services;

use App\Support\CameraRegistry;
use Illuminate\Support\Facades\DB;

/**
 * Query data kamera untuk dashboard (MySQL) + memastikan hasil auto analysis segar.
 */
class CameraData
{
    public const SCOPES = ['shift1', 'shift2', 'day'];

    public function __construct(private AnalyzerService $analyzer) {}

    public static function validScope(?string $scope): string
    {
        return in_array($scope, self::SCOPES, true) ? $scope : 'day';
    }

    /** Tanggal produksi terbaru yang punya data (fallback: tanggal produksi sekarang). */
    public function latestDate(): string
    {
        $d = DB::table('parts')->max('prod_date');

        return $d ?: CameraRegistry::shiftOf()['prod_date'];
    }

    public function availableDates(int $limit = 60): array
    {
        return DB::table('parts')->select('prod_date', DB::raw('COUNT(*) AS n'))
            ->groupBy('prod_date')->orderByDesc('prod_date')->limit($limit)->get()
            ->map(fn ($r) => ['date' => $r->prod_date, 'parts' => (int) $r->n])->all();
    }

    public function modelsFor(string $date): array
    {
        return DB::table('parts')->where('prod_date', $date)->distinct()->orderBy('model')->pluck('model')->all();
    }

    /** Jalankan ulang analisis bila belum ada / data atau threshold lebih baru dari hasil analisis. */
    public function ensureFresh(string $date): bool
    {
        $lastPart = DB::table('parts')->where('prod_date', $date)->max('created_at');
        if (! $lastPart) {
            return false;
        }
        $oldest = DB::table('analysis_runs')->where('prod_date', $date)->where('model', '*')->min('updated_at');
        $lastThr = DB::table('thresholds')->max('updated_at');
        $stale = ! $oldest || $lastPart > $oldest || ($lastThr && $lastThr > $oldest);
        if ($stale) {
            $this->analyzer->analyze([$date]);

            return true;
        }

        return false;
    }

    /** Model efektif untuk query run: '*' bila model dipilih tidak punya run terpisah. */
    public function runModel(string $date, string $model): string
    {
        if ($model === '*' || $model === '') {
            return '*';
        }
        $exists = DB::table('analysis_runs')->where('prod_date', $date)->where('model', $model)->exists();

        return $exists ? $model : '*';
    }

    /** @return array<string, array|null> run per scope (shift1, shift2, day) */
    public function runs(string $date, string $model = '*', bool $withDetails = true): array
    {
        $m = $this->runModel($date, $model);
        $rows = DB::table('analysis_runs')->where('prod_date', $date)->where('model', $m)->get()->keyBy('scope');
        $out = [];
        foreach (self::SCOPES as $scope) {
            $r = $rows->get($scope);
            if (! $r) {
                $out[$scope] = null;

                continue;
            }
            $run = (array) $r;
            $run['summary'] = json_decode($r->summary ?? 'null', true) ?: [];
            $run['baseline_info'] = json_decode($r->baseline_info ?? 'null', true) ?: [];
            $run['label'] = CameraRegistry::scopeLabel($scope);
            $run['range'] = CameraRegistry::scopeRange($scope);
            if ($withDetails) {
                $run['stats'] = $this->stats((int) $r->id);
                $run['findings'] = $this->findings((int) $r->id);
            }
            $out[$scope] = $run;
        }

        return $out;
    }

    public function stats(int $runId): array
    {
        return DB::table('analysis_stats')->where('run_id', $runId)->orderBy('id')->get()->map(function ($s) {
            $a = (array) $s;
            $a['extra'] = json_decode($s->extra ?? 'null', true) ?: [];
            unset($a['extra']['spike_ids']);

            return $a;
        })->all();
    }

    public function stat(int $runId, string $tool, string $metric): ?array
    {
        $s = DB::table('analysis_stats')->where('run_id', $runId)->where('tool_code', $tool)->where('metric', $metric)->first();
        if (! $s) {
            return null;
        }
        $a = (array) $s;
        $a['extra'] = json_decode($s->extra ?? 'null', true) ?: [];

        return $a;
    }

    public function findings(int $runId): array
    {
        return DB::table('anomalies')->where('run_id', $runId)
            ->orderByRaw("FIELD(severity,'critical','warning','info')")->orderBy('rule_code')->orderBy('id')
            ->get()->map(function ($f) {
                $a = (array) $f;
                $a['details'] = json_decode($f->details ?? 'null', true) ?: [];
                unset($a['details']['part_ids']);

                return $a;
            })->all();
    }

    /** Threshold per tool/metrik untuk revisi program (fallback ke revisi default & registry). */
    public function thresholds(?string $rev = null): array
    {
        $rev = $rev ?: CameraRegistry::defaultRevision();
        $rows = DB::table('thresholds')->where('program_rev', $rev)->get();
        if ($rows->isEmpty()) {
            $rows = DB::table('thresholds')->where('program_rev', CameraRegistry::defaultRevision())->get();
        }
        $map = [];
        foreach ($rows as $r) {
            $map[$r->tool_code.'.'.$r->metric] = ['lower' => $r->lower_limit, 'upper' => $r->upper_limit, 'unit' => $r->unit];
        }
        foreach (CameraRegistry::metrics() as $m) {
            $key = $m['tool'].'.'.$m['metric'];
            $map[$key] ??= ['lower' => $m['default']['lower'] ?? null, 'upper' => $m['default']['upper'] ?? null, 'unit' => $m['unit']];
        }

        return $map;
    }

    /**
     * Data run chart untuk satu tool pada scope.
     * Waktu dikirim sebagai "ms lokal" (jam dinding diperlakukan sebagai UTC) supaya grafik
     * tidak bergeser oleh timezone browser; klien memformat dengan getUTC*.
     */
    public function series(string $date, string $scope, string $model, array $tool): array
    {
        [$start, $end] = CameraRegistry::window($date, $scope);
        $metricCols = array_map(fn ($m) => $m['column'], $tool['metrics']);
        $extra = array_values(array_filter([$tool['jdg'] ?? null, $tool['class'] ?? null]));
        $q = DB::table('parts')
            ->where('prod_date', $date)
            ->where('measured_at', '>=', $start->format('Y-m-d H:i:s'))
            ->where('measured_at', '<', $end->format('Y-m-d H:i:s'))
            ->where(function ($w) use ($metricCols) {
                foreach ($metricCols as $c) {
                    $w->orWhereNotNull($c);
                }
            });
        if ($model !== '*' && $model !== '') {
            $q->where('model', $model);
        }
        $rows = $q->orderBy('measured_at')->orderBy('id')->get(array_merge(
            [DB::raw("TIMESTAMPDIFF(SECOND, '1970-01-01 00:00:00', measured_at) AS ts"), 'id', 'set_no', 'jig_no', 'shift', 'program_rev'],
            $metricCols, $extra
        ));

        $points = [];
        $revisions = [];
        $prevRev = null;
        foreach ($rows as $r) {
            $p = [
                (int) $r->ts * 1000,
                (int) $r->id,
                isset($tool['jdg']) && $r->{$tool['jdg']} !== null ? (int) $r->{$tool['jdg']} : null,
                $r->set_no !== null ? (int) $r->set_no : null,
                $r->jig_no !== null ? (int) $r->jig_no : null,
                (int) $r->shift,
            ];
            foreach ($metricCols as $c) {
                $p[] = $r->{$c} !== null ? round((float) $r->{$c}, 4) : null;
            }
            if (! empty($tool['class'])) {
                $p[] = $r->{$tool['class']};
            }
            $points[] = $p;
            if ($r->program_rev !== $prevRev) {
                if ($prevRev !== null) {
                    $revisions[] = ['t' => (int) $r->ts * 1000, 'rev' => $r->program_rev];
                }
                $prevRev = $r->program_rev;
            }
        }

        return ['points' => $points, 'revisions' => $revisions, 'rev' => $prevRev];
    }

    public static function localMs(\DateTimeInterface $dt): int
    {
        return (int) (\DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $dt->format('Y-m-d H:i:s'), new \DateTimeZone('UTC'))->getTimestamp() * 1000);
    }
}
