<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Query tracing log mesin Comp Assy Line 1.
 * Identitas barang = tanggal QR (part_date) + serial 4 digit. Kode = pos (10..50) + log (0..3).
 */
class TraceService
{
    private ?Collection $stations = null;

    public function stations(): Collection
    {
        return $this->stations ??= DB::table('trace_stations')->orderBy('code')->get()->keyBy('code');
    }

    private ?TraceAnalyzer $analyzer = null;

    private ?array $coverageCache = null;

    private array $coveredCache = [];

    public function analyzer(): TraceAnalyzer
    {
        return $this->analyzer ??= new TraceAnalyzer($this);
    }

    /**
     * Status kode yang TIDAK punya catatan untuk serial ini (alasan kosong).
     *
     * @param  int[]  $present  kode yang punya catatan
     * @return array<int, array{state:string, reason:string}>
     */
    public function missingStates(string|array $date, array $present): array
    {
        $dates = array_values(array_filter((array) $date));
        $cov = $this->coverageCache ??= $this->coverage();
        // kode yang punya catatan (serial apa pun) di tanggal QR ini = log-nya benar-benar mencakup tanggal ini
        $covered = [];
        foreach ($dates as $d) {
            $this->coveredCache[$d] ??= DB::table('trace_events')->where('part_date', $d)->distinct()
                ->pluck('station_code')->map(fn ($c) => (int) $c)->flip()->all();
            $covered += $this->coveredCache[$d];
        }
        $out = [];
        foreach ($this->stations() as $code => $s) {
            if (! in_array((int) $code, $present, true)) {
                [$state, $reason, $kind] = $this->missingReason($cov[$code], isset($covered[(int) $code]), $s, $dates[0] ?? null);
                $out[(int) $code] = ['state' => $state, 'reason' => $reason, 'kind' => $kind];
            }
        }

        return $out;
    }

    /**
     * Analisa banyak serial sekaligus (1 query per tanggal QR).
     *
     * @param  array<int, array{date:string, serial:string}>  $pairs
     * @return array<string, array> key "Y-m-d|serial"
     */
    public function analyzeMany(array $pairs): array
    {
        $byDate = [];
        foreach ($pairs as $p) {
            $byDate[$p['date']][] = $p['serial'];
        }
        $out = [];
        foreach ($byDate as $date => $serials) {
            foreach (array_chunk(array_values(array_unique($serials)), 500) as $chunk) {
                $rows = DB::table('trace_events')->where('part_date', $date)->whereIn('serial', $chunk)
                    ->get(['serial', 'station_code', 'scanned_at', 'clock_ok', 'dc_code', 'shift', 'measure_label', 'measure_value',
                        'limit_upper', 'limit_lower', 'judgement'])->groupBy('serial');
                foreach ($chunk as $serial) {
                    $evs = $rows->get($serial, collect());
                    $present = $evs->pluck('station_code')->map(fn ($c) => (int) $c)->unique()->all();
                    $missing = $this->missingStates($date, $present);
                    $a = $this->analyzer()->analyze($evs, $missing);
                    $a['missing'] = $missing;
                    $a['dc_codes'] = $evs->pluck('dc_code')->filter(fn ($v) => $v !== null)->unique()->values()->all();
                    $first = $evs->where('clock_ok', 1)->sortBy('scanned_at')->first();
                    $a['shift'] = $first->shift ?? null;
                    $a['found'] = $evs->isNotEmpty();
                    $out["{$date}|{$serial}"] = $a;
                }
            }
        }

        return $out;
    }

    /** @return array<int, array{key:string,name:string,order:int,base:int}> */
    public function positions(): array
    {
        $out = [];
        foreach ($this->stations() as $s) {
            $out[$s->pos_key] ??= ['key' => $s->pos_key, 'name' => $s->pos_name, 'order' => (int) $s->pos_order, 'base' => (int) $s->code - (int) $s->log_no];
        }
        usort($out, fn ($a, $b) => $a['order'] <=> $b['order']);

        return $out;
    }

    public static function normSerial(string $q): string
    {
        $d = preg_replace('/\D/', '', $q);

        return $d === '' ? '' : str_pad(ltrim($d, '0') === '' ? '0' : $d, 4, '0', STR_PAD_LEFT);
    }

    /** Tanggal QR yang punya data. */
    public function dates(int $limit = 90): array
    {
        return DB::table('trace_events')->selectRaw('part_date, COUNT(DISTINCT serial) AS serials')
            ->groupBy('part_date')->orderByDesc('part_date')->limit($limit)->get()
            ->map(fn ($r) => ['date' => $r->part_date, 'serials' => (int) $r->serials])->all();
    }

    /** Cakupan data per kode: jumlah file, file tanpa serial, rentang tanggal. */
    public function coverage(): array
    {
        $rows = DB::table('trace_files')->whereNotNull('station_code')->whereIn('status', ['ok', 'tanpa_serial'])
            ->selectRaw("station_code,
                SUM(status = 'ok') AS files_serial, SUM(status = 'tanpa_serial') AS files_no_serial,
                MIN(CASE WHEN status = 'ok' THEN part_date_from END) AS date_from,
                MAX(CASE WHEN status = 'ok' THEN part_date_to END) AS date_to,
                MIN(scan_from) AS scan_from, MAX(scan_to) AS scan_to")
            ->groupBy('station_code')->get()->keyBy('station_code');
        $events = DB::table('trace_events')->selectRaw('station_code, COUNT(*) AS n, MAX(part_date) AS last_date, MIN(part_date) AS first_date')
            ->groupBy('station_code')->get()->keyBy('station_code');
        $out = [];
        foreach ($this->stations() as $code => $s) {
            $r = $rows->get($code);
            $out[$code] = [
                'code' => (int) $code, 'pos_key' => $s->pos_key, 'pos' => $s->pos_name, 'log_no' => (int) $s->log_no,
                'log_label' => $s->log_label, 'description' => $s->description,
                'availability' => $s->availability ?? 'aktif', 'availability_note' => $s->availability_note ?? null, 'screening' => $s->screening ?? null,
                'files_serial' => (int) ($r->files_serial ?? 0), 'files_no_serial' => (int) ($r->files_no_serial ?? 0),
                'date_from' => $r->date_from ?? null, 'date_to' => $r->date_to ?? null,
                'scan_from' => $r->scan_from ?? null, 'scan_to' => $r->scan_to ?? null,
                'events' => (int) ($events[$code]->n ?? 0),
                'last_date' => $events[$code]->last_date ?? null, 'first_date' => $events[$code]->first_date ?? null,
            ];
        }

        return $out;
    }

    /** Cari serial / DC code: daftar identitas yang cocok (bisa > 1 tanggal). */
    public function search(string $q, ?string $date = null, int $limit = 30, ?int $shift = null): array
    {
        $q = trim($q);
        $query = DB::table('trace_events')->selectRaw(
            'part_date, serial, MAX(dc_code) AS dc_code, COUNT(*) AS events, COUNT(DISTINCT station_code) AS codes,
             MIN(CASE WHEN clock_ok = 1 THEN scanned_at END) AS first_at'
        );
        if (preg_match('/^(dc|DC)\s*[:=]?\s*(\d+)$/', $q, $m)) {
            $query->where('dc_code', (int) $m[2]);
        } else {
            $serial = self::normSerial($q);
            if ($serial === '') {
                return [];
            }
            $query->where('serial', $serial);
        }
        if ($date) {
            $query->where('part_date', $date);
        }

        $rows = $query->groupBy('part_date', 'serial')->orderByDesc('part_date')->orderBy('first_at')->limit($shift ? $limit * 3 : $limit)->get()
            ->map(function ($r) {
                // shift = shift scan pertama (jam valid) serial ini
                $first = DB::table('trace_events')->where('part_date', $r->part_date)->where('serial', $r->serial)
                    ->orderByDesc('clock_ok')->orderBy('scanned_at')->value('shift');

                return ['date' => $r->part_date, 'serial' => $r->serial, 'dc_code' => $r->dc_code, 'shift' => $first !== null ? (int) $first : null,
                    'events' => (int) $r->events, 'codes' => (int) $r->codes, 'first_at' => $r->first_at];
            });
        if ($shift) {
            $rows = $rows->where('shift', $shift)->values();
        }

        return $rows->take($limit)->all();
    }

    /** jarak maksimum (detik) antar 2 tanggal QR yang masih dianggap 1 kunjungan — jaring pengaman part yang lewat tengah malam */
    private const VISIT_MERGE_GAP = 7200;

    /**
     * Daftar "kunjungan" (lintasan) sebuah serial, terbaru dulu. Serial 4 digit mengulang tiap hari,
     * jadi 1 serial bisa punya banyak kunjungan. Dikelompokkan per tanggal QR, lalu 2 kelompok digabung
     * bila jaraknya <= 2 jam (part yang diproses melewati tengah malam tetap jadi 1 kartu).
     *
     * @return array<int, array{dates:string[], date:string, serial:string, shift:?int, first_at:?string, last_at:?string, dc_codes:int[], codes:int, events:int}>
     */
    public function visits(string $q): array
    {
        $q = trim($q);
        $query = DB::table('trace_events')->select(['part_date', 'serial', 'station_code', 'scanned_at', 'clock_ok', 'shift', 'dc_code']);
        if (preg_match('/^(dc|DC)\s*[:=]?\s*(\d+)$/', $q, $m)) {
            $query->where('dc_code', (int) $m[2]);
        } else {
            $serial = self::normSerial($q);
            if ($serial === '') {
                return [];
            }
            $query->where('serial', $serial);
        }
        // dikumpulkan di PHP (1 serial paling banyak ±20 tanggal) supaya query-nya sederhana & portabel
        $rows = collect();
        foreach ($query->orderBy('part_date')->orderByDesc('clock_ok')->orderBy('scanned_at')->get()->groupBy(fn ($e) => $e->part_date.'|'.$e->serial) as $g) {
            $okTimes = $g->where('clock_ok', 1)->pluck('scanned_at');
            $rows->push((object) [
                'part_date' => $g[0]->part_date, 'serial' => $g[0]->serial,
                'events' => $g->count(), 'codes' => $g->pluck('station_code')->unique()->count(),
                'first_at' => $okTimes->min(), 'last_at' => $okTimes->max(),
                'dcs' => $g->pluck('dc_code')->filter(fn ($v) => $v !== null)->unique()->implode(','),
                'shift' => $g->first(fn ($e) => $e->shift !== null)->shift ?? null,
            ]);
        }

        $visits = [];
        foreach ($rows as $r) {
            $prev = $visits ? $visits[count($visits) - 1] : null;
            $gap = $prev && $prev['last_at'] && $r->first_at ? strtotime($r->first_at) - strtotime($prev['last_at']) : null;
            $sameSerial = $prev && $prev['serial'] === $r->serial;
            if ($prev && $sameSerial && $gap !== null && $gap >= 0 && $gap <= self::VISIT_MERGE_GAP) {
                // lewat tengah malam: tanggal QR beda tapi kejadiannya nyambung -> 1 kunjungan
                $visits[count($visits) - 1] = [
                    'dates' => array_merge($prev['dates'], [$r->part_date]), 'date' => $prev['date'], 'serial' => $r->serial,
                    'shift' => $prev['shift'], 'first_at' => $prev['first_at'], 'last_at' => $r->last_at ?: $prev['last_at'],
                    'dcs' => array_merge($prev['dcs'], explode(',', (string) $r->dcs)),
                    'codes' => $prev['codes'] + (int) $r->codes, 'events' => $prev['events'] + (int) $r->events,
                ];

                continue;
            }
            $visits[] = ['dates' => [$r->part_date], 'date' => $r->part_date, 'serial' => $r->serial,
                'shift' => $r->shift !== null ? (int) $r->shift ?: null : null, 'first_at' => $r->first_at, 'last_at' => $r->last_at,
                'dcs' => explode(',', (string) $r->dcs), 'codes' => (int) $r->codes, 'events' => (int) $r->events];
        }

        return array_map(fn ($v) => [
            'dates' => $v['dates'], 'date' => $v['date'], 'serial' => $v['serial'], 'shift' => $v['shift'],
            'first_at' => $v['first_at'], 'last_at' => $v['last_at'], 'codes' => $v['codes'], 'events' => $v['events'],
            'split' => count($v['dates']) > 1,
            'dc_codes' => array_values(array_unique(array_map('intval', array_filter($v['dcs'], fn ($x) => $x !== '' && $x !== null)))),
        ], array_reverse($visits));
    }

    /** Tracing lengkap 1 serial: alur pos, tabel per kode, kesimpulan & alert. Tanpa tanggal = kunjungan terbaru. */
    public function traceSerial(?string $date, string $serial): array
    {
        $serial = self::normSerial($serial);
        $visits = $this->visits($serial);
        $visit = null;
        foreach ($visits as $v) {
            if ($date === null || in_array($date, $v['dates'], true)) {
                $visit = $v;
                break;
            }
        }
        $visit ??= $visits[0] ?? null;
        $dates = $visit['dates'] ?? array_filter([$date]);
        $date = $visit['date'] ?? $date ?? DB::table('trace_events')->max('part_date');

        $events = DB::table('trace_events as e')
            ->join('trace_files as f', 'f.id', '=', 'e.file_id')
            ->whereIn('e.part_date', $dates ?: [$date])->where('e.serial', $serial)
            ->orderByDesc('e.clock_ok')->orderBy('e.scanned_at')
            ->get(['e.id', 'e.station_code', 'e.scanned_at', 'e.clock_ok', 'e.dc_code', 'e.shift', 'e.prod_date', 'e.measure_label',
                'e.measure_value', 'e.limit_upper', 'e.limit_lower', 'e.judgement', 'e.date_source', 'e.part_date',
                'f.standard_name', 'f.original_name', 'f.batch_id', 'f.id as file_id']);
        $missing = $this->missingStates($dates ?: [$date], $events->pluck('station_code')->map(fn ($c) => (int) $c)->unique()->all());
        $analysis = $this->analyzer()->analyze($events, $missing);
        $positions = $this->positions();

        $codes = [];
        foreach ($analysis['codes'] as $code => $a) {
            $codes[$code] = $a + ['reason' => $a['n'] ? null : ($missing[$code]['reason'] ?? null),
                'kind' => $a['n'] ? null : ($missing[$code]['kind'] ?? 'tidak_lewat')];
            $codes[$code]['events'] = array_map(fn ($e) => $e + [
                'dc_code' => $e['dc'], 'measure' => $e['value'] !== null ? [$e['label'], $e['value']] : null,
            ], $a['events']);
        }

        // ringkasan per pos
        $flow = [];
        foreach ($positions as $p) {
            $cells = array_values(array_filter($codes, fn ($c) => $c['pos_key'] === $p['key']));
            $pa = $analysis['positions'][$p['key']];
            $states = array_column($cells, 'state');
            if ($pa['n_events'] > 0 || in_array('lewat', $states, true)) {
                $st = 'lewat';
            } elseif (in_array('tidak_lewat', $states, true)) {
                $st = 'tidak_lewat';
            } else {
                $st = 'tidak_bisa';
            }
            $flow[] = [
                'key' => $p['key'], 'name' => $p['name'], 'base' => $p['base'], 'state' => $st,
                'first' => $pa['first'], 'last' => $pa['last'], 'dwell' => $pa['dwell'], 'quality' => $pa['quality'],
                'cycles' => count($pa['cycles']), 'summary' => $pa['summary'],
                'shifts' => array_values(array_unique(array_merge(...array_map(fn ($c) => $c['shifts'], $cells)))),
                'logs' => array_map(fn ($c) => ['code' => $c['code'], 'log_no' => $c['log_no'], 'state' => $c['state'], 'count' => $c['n'],
                    'quality' => $c['quality'], 'quality_label' => $c['quality_label'], 'explain' => $c['explain'], 'kind' => $c['kind'],
                    'first' => $c['first'], 'last' => $c['last'], 'shifts' => $c['shifts'], 'ng' => $c['ng']], $cells),
            ];
        }

        $found = $events->isNotEmpty();
        $ok = $events->where('clock_ok', 1);
        $first = $ok->first();
        $dcs = $events->pluck('dc_code')->filter(fn ($v) => $v !== null)->unique()->values()->all();
        $reached = array_values(array_filter($flow, fn ($f) => $f['state'] === 'lewat'));
        $alerts = $this->serialAlerts($codes, $flow, $dcs, $events, $date);

        return [
            'found' => $found,
            'date' => $date,
            'dates' => $dates ?: [$date],
            'visits' => $visits,
            'visit_no' => $visit ? 1 + (int) array_search($visit['date'], array_column($visits, 'date'), true) : null,
            'serial' => $serial,
            'dc_codes' => $dcs,
            'shift' => $first->shift ?? null,
            'first_at' => $ok->min('scanned_at'),
            'last_at' => $ok->max('scanned_at'),
            'events_total' => $events->count(),
            'flow' => $flow,
            'codes' => array_values($codes),
            'alerts' => $alerts,
            'analysis' => ['positions' => $analysis['positions'], 'between' => $analysis['between'], 'weights' => $analysis['weights'], 'overall' => $analysis['overall']],
            'summary' => $found ? $this->sentence($serial, $date, $dcs, $flow, $reached, $ok) : null,
            'other_dates' => $found ? [] : $this->search($serial),
        ];
    }

    /**
     * Status & alasan kode yang tidak punya catatan serial ini. 3 kemungkinan (kind):
     *  - tidak_lewat    : file tanggal itu ADA, serial tidak ada di dalamnya -> barang memang tidak lewat log ini
     *  - file_belum_ada : file log belum diunduh/diupload sampai tanggal itu -> BUKAN berarti tidak lewat
     *  - status_mesin   : mesin memang belum mengeluarkan data (perbaikan / belum aktif / tanpa kolom serial by design)
     *
     * @return array{0:string, 1:string, 2:string} [state, alasan, kind]
     */
    public function missingReason(array $c, bool $hasDate, ?object $s = null, ?string $date = null): array
    {
        $d = $date ? date('d-m-Y', strtotime($date)) : 'tanggal ini';
        $nama = "Kode {$c['code']} ({$c['pos']} {$c['log_label']})";
        // status mesin yang sudah diketahui (stations.json -> availability): perbaikan | belum_aktif | tanpa_serial (by design)
        $avail = $s->availability ?? 'aktif';
        if ($c['files_serial'] === 0 && $avail !== 'aktif' && ! empty($s->availability_note)) {
            return [$avail, $s->availability_note, 'status_mesin'];
        }
        if ($c['files_serial'] === 0 && $c['files_no_serial'] === 0) {
            return ['tidak_ada_log', "{$nama}: file log-nya belum pernah diupload sama sekali (folder kosong). "
                .'Kotak kosong ini bukan berarti part tidak lewat — datanya yang belum ada.', 'file_belum_ada'];
        }
        if ($c['files_serial'] === 0) {
            return ['tanpa_serial', "{$nama}: file log-nya ADA, tetapi di dalamnya tidak ada kolom serial number"
                .($c['description'] ? ' ('.$c['description'].')' : '').' — jadi tidak bisa dicocokkan per serial.', 'status_mesin'];
        }
        if (! $hasDate) {
            $last = $c['last_date'] ?? $c['date_to'] ?? null;
            $txt = "{$nama}: file log yang sudah diupload hanya sampai tanggal QR "
                .($last ? date('d-m-Y', strtotime($last)) : '-').". File untuk tanggal {$d} BELUM ADA di folder, "
                .'jadi kotak kosong ini bukan berarti part tidak lewat — file log-nya yang belum diunduh/diupload.';

            return ['tidak_mencakup', $txt, 'file_belum_ada'];
        }

        return ['tidak_lewat', "{$nama}: file log tanggal {$d} ADA dan serial lain tercatat di dalamnya, "
            .'tetapi serial ini tidak ada — berarti barang memang tidak lewat / tidak tercatat di log ini '
            .'(bisa juga QR tidak terbaca saat itu).', 'tidak_lewat'];
    }

    private function serialAlerts(array $codes, array $flow, array $dcs, Collection $events, string $date): array
    {
        $alerts = [];
        $lastReached = null;
        foreach ($flow as $f) {
            if ($f['state'] === 'lewat') {
                $lastReached = $f;
            }
        }
        // A. tidak lewat pos (log ada, serial tidak ketemu)
        foreach ($flow as $f) {
            if ($f['state'] === 'tidak_lewat') {
                $after = $lastReached && $f['base'] > $lastReached['base'];
                $alerts[] = ['type' => 'A', 'level' => 'error', 'pos' => $f['key'],
                    'title' => "Tidak lewat {$f['name']}",
                    'msg' => "Log {$f['name']} ada untuk tanggal ini, tetapi serial tidak ditemukan — barangnya memang tidak lewat pos ini"
                        .($after ? " (berhenti sampai {$lastReached['name']})." : '.')];
            }
        }
        // log yang hilang di dalam pos yang dilewati
        foreach ($codes as $c) {
            $posState = collect($flow)->firstWhere('key', $c['pos_key'])['state'] ?? null;
            if ($posState === 'lewat' && $c['state'] === 'tidak_lewat') {
                $alerts[] = ['type' => 'A', 'level' => 'warn', 'pos' => $c['pos_key'], 'code' => $c['code'],
                    'title' => "{$c['pos']}: tidak tercatat di {$c['log_label']} (kode {$c['code']})",
                    'msg' => 'Barang tercatat di log lain pos ini, tetapi tidak di log ini — proses di pos ini kemungkinan tidak selesai / terputus.'];
            }
        }
        // screening OK/NG + pengulangan (warna kotak: merah = NG lolos, kuning = diulang)
        foreach ($codes as $c) {
            $n = count($c['events']);
            $times = implode(', ', array_map(fn ($e) => $e['time'], $c['events']));
            if (($c['quality'] ?? null) === 'red') {
                $alerts[] = ['type' => 'NGLOLOS', 'level' => 'error', 'pos' => $c['pos_key'], 'code' => $c['code'],
                    'title' => "NG lolos: {$c['pos']} {$c['log_label']} (kode {$c['code']})", 'msg' => $c['explain']." Jam: {$times}."];
            } elseif ($n > 1) {
                $alerts[] = ['type' => ! empty($c['ng']) ? 'NGULANG' : 'NG', 'level' => 'warn', 'pos' => $c['pos_key'], 'code' => $c['code'],
                    'title' => "{$c['pos']} {$c['log_label']}: tercatat {$n}× (kode {$c['code']})",
                    'msg' => ($c['explain'] ?? 'Diulang berarti barang diproses ulang di pos ini — indikasi NG / retry.')." Jam: {$times}."
                        .($c['total_gap'] !== null ? ' Total jeda cycle pertama → terakhir: '.TraceAnalyzer::dur($c['total_gap']).'.' : '')];
            }
        }
        // B. log tidak ada / tanpa kolom serial; status mesin yang sudah diketahui ditampilkan sebagai info terpisah
        $grouped = [];
        foreach ($codes as $c) {
            if (in_array($c['state'], ['tidak_ada_log', 'tanpa_serial', 'tidak_mencakup', 'perbaikan', 'belum_aktif'], true)) {
                $grouped[$c['state']][] = $c;
            }
        }
        $labels = ['tidak_ada_log' => 'Log tidak ada / folder kosong', 'tanpa_serial' => 'Log tanpa kolom serial', 'tidak_mencakup' => 'Log belum mencakup tanggal ini',
            'perbaikan' => 'Log sedang diperbaiki di mesin', 'belum_aktif' => 'Log belum aktif di mesin'];
        $stations = $this->stations();
        foreach ($grouped as $state => $list) {
            foreach (collect($list)->groupBy('pos_key') as $items) {
                $first = $items->first();
                $logs = $items->map(fn ($c) => 'log'.$c['log_no'].' (kode '.$c['code'].')')->implode(', ');
                $known = ($stations->get($first['code'])->availability ?? 'aktif') !== 'aktif';
                $type = $known ? ['perbaikan' => 'PERBAIKAN', 'belum_aktif' => 'BELUM AKTIF', 'tanpa_serial' => 'BY DESIGN'][$state] ?? 'B' : 'B';
                $alerts[] = ['type' => $type, 'level' => $known ? 'muted' : 'info', 'pos' => $first['pos_key'], 'known' => $known,
                    'title' => "{$first['pos']} → {$logs}: {$labels[$state]}",
                    'msg' => $first['reason'].($known ? '' : ' Kosongnya kolom ini bukan berarti barang tidak lewat — datanya memang tidak bisa ditrace.')];
            }
        }
        if (count($dcs) > 1) {
            $alerts[] = ['type' => 'DC', 'level' => 'warn', 'title' => 'DC code berbeda antar log',
                'msg' => 'Ditemukan DC code '.implode(', ', $dcs).' untuk serial & tanggal yang sama — cek salah baca QR.'];
        }
        // tanggal QR jauh dari tanggal scan: kemungkinan QR master / uji / salah baca
        $scan = $events->where('clock_ok', 1)->min('scanned_at');
        if ($scan && abs(strtotime(substr($scan, 0, 10)) - strtotime($date)) > 45 * 86400) {
            $alerts[] = ['type' => 'QR', 'level' => 'warn', 'title' => 'Tanggal QR janggal',
                'msg' => 'Tanggal di QR ('.date('d-m-Y', strtotime($date)).') jauh dari tanggal scan mesin ('.date('d-m-Y', strtotime($scan))
                    .'). Kemungkinan QR master / part uji / salah baca — data tetap disimpan apa adanya.'];
        }
        $bad = $events->where('clock_ok', 0)->count();
        if ($bad) {
            $alerts[] = ['type' => 'JAM', 'level' => 'info', 'title' => "{$bad} catatan dengan jam mesin salah",
                'msg' => 'Jam mesin saat itu tidak sinkron (tahun 2000). Tanggal barang tetap dari QR, tetapi jam tersebut tidak dipakai untuk urutan.'];
        }

        return $alerts;
    }

    private function sentence(string $serial, string $date, array $dcs, array $flow, array $reached, Collection $ok): string
    {
        $d = date('d-m-Y', strtotime($date));
        $dc = $dcs ? ' (DC '.implode('/', $dcs).')' : '';
        if (! $reached) {
            return "Serial {$serial}{$dc} tanggal QR {$d} tercatat, tetapi semua jam mesinnya tidak valid.";
        }
        $names = array_map(fn ($f) => $f['name'].' ('.substr($f['first'], 11, 8).')', $reached);
        $txt = "Serial {$serial}{$dc} tanggal QR {$d} melewati ".implode(' → ', $names).'.';
        $last = end($reached);
        $stopped = array_values(array_filter($flow, fn ($f) => $f['state'] === 'tidak_lewat' && $f['base'] > $last['base']));
        if ($stopped) {
            $txt .= " Berhenti sampai {$last['name']} — tidak ditemukan di ".implode(', ', array_column($stopped, 'name')).'.';
        }
        $skipped = array_values(array_filter($flow, fn ($f) => $f['state'] === 'tidak_lewat' && $f['base'] < $last['base']));
        if ($skipped) {
            $txt .= ' Tidak tercatat di '.implode(', ', array_column($skipped, 'name'))
                .' padahal pos sesudahnya tercatat — kemungkinan proses dilewati / masuk langsung / QR tidak terbaca di pos itu.';
        }
        $unknown = array_values(array_filter($flow, fn ($f) => $f['state'] === 'tidak_bisa'));
        if ($unknown) {
            $txt .= ' Tidak bisa ditrace di '.implode(', ', array_column($unknown, 'name')).' (log tidak ada / tanpa serial).';
        }
        $first = $ok->min('scanned_at');
        $lastAt = $ok->max('scanned_at');
        if ($first && $lastAt) {
            $mins = round((strtotime($lastAt) - strtotime($first)) / 60, 1);
            $txt .= ' Pertama '.substr($first, 11, 8).', terakhir '.substr($lastAt, 11, 8)." ({$mins} menit).";
        }

        return $txt;
    }

    /** Drill: serial yang tercatat (atau tidak tercatat) di sebuah kode. */
    public function drill(int $code, ?string $date, ?int $shift, string $mode = 'ada', string $q = '', int $page = 1, int $perPage = 50): array
    {
        $date = $date ?: DB::table('trace_events')->where('station_code', $code)->max('part_date');
        $base = DB::table('trace_events')->where('part_date', $date);
        if ($mode === 'tidak') {
            $in = DB::table('trace_events')->select('serial')->where('part_date', $date)->where('station_code', $code);
            $base->whereNotIn('serial', $in);
        } else {
            $base->where('station_code', $code);
        }
        if ($q !== '') {
            $s = self::normSerial($q);
            $base->where(fn ($w) => $w->where('serial', $s)->orWhere('dc_code', (int) $q));
        }
        $grouped = $base->selectRaw("serial, MAX(dc_code) AS dc_code, COUNT(*) AS n,
                MIN(CASE WHEN clock_ok = 1 THEN scanned_at END) AS first_at, MAX(CASE WHEN clock_ok = 1 THEN scanned_at END) AS last_at,
                SUBSTRING_INDEX(GROUP_CONCAT(shift ORDER BY clock_ok DESC, scanned_at), ',', 1) + 0 AS shift")
            ->groupBy('serial');
        if ($shift) {
            $grouped->havingRaw('shift = ?', [$shift]);
        }
        $all = DB::query()->fromSub($grouped, 'x');
        $total = (clone $all)->count();
        $rows = $all->orderBy('first_at')->offset(($page - 1) * $perPage)->limit($perPage)->get();
        // DC code diambil dari log lain bila log kode ini tidak punya kolom DC (mis. Request, Tightening)
        $missing = $rows->whereNull('dc_code')->pluck('serial');
        if ($missing->isNotEmpty()) {
            $dc = DB::table('trace_events')->where('part_date', $date)->whereIn('serial', $missing)->whereNotNull('dc_code')
                ->selectRaw('serial, MAX(dc_code) AS dc')->groupBy('serial')->pluck('dc', 'serial');
            $rows = $rows->map(function ($r) use ($dc) {
                $r->dc_code ??= $dc[$r->serial] ?? null;

                return $r;
            });
        }

        return [
            'code' => $code, 'date' => $date, 'mode' => $mode, 'total' => $total, 'page' => $page,
            'last_page' => max(1, (int) ceil($total / $perPage)),
            'rows' => $rows->map(fn ($r) => ['serial' => $r->serial, 'dc_code' => $r->dc_code, 'count' => (int) $r->n,
                'first_at' => $r->first_at, 'last_at' => $r->last_at, 'shift' => $r->shift])->all(),
        ];
    }

    /**
     * Isi kotak pencarian tabel: "2115" | "2115, 2116 2117" | "dc:401" | "401" (serial atau DC).
     *
     * @return array{serials: string[], dc: ?int, single: ?string}
     */
    public static function parseQuery(string $q): array
    {
        $q = trim($q);
        if ($q === '') {
            return ['serials' => [], 'dc' => null, 'single' => null];
        }
        if (preg_match('/^(dc|DC)\s*[:=]?\s*(\d+)$/', $q, $m)) {
            return ['serials' => [], 'dc' => (int) $m[2], 'single' => null];
        }
        $tokens = array_values(array_filter(preg_split('/[\s,;]+/', $q), fn ($t) => $t !== ''));
        $serials = array_values(array_unique(array_filter(array_map(fn ($t) => self::normSerial($t), $tokens))));
        if (count($tokens) === 1) {
            return ['serials' => $serials, 'dc' => null, 'single' => $tokens[0]];
        }

        return ['serials' => $serials, 'dc' => null, 'single' => null];
    }

    /** Kondisi serial / DC code sesuai isi kotak pencarian, langsung di kolom trace_events. */
    private static function applyQueryFilter($q, array $pq): void
    {
        if ($pq['single'] !== null) {
            $s = $pq['serials'][0] ?? '';
            $q->where(fn ($w) => $w->where('serial', $s)->orWhere('dc_code', (int) $pq['single']));
        } elseif ($pq['dc'] !== null) {
            $q->where('dc_code', $pq['dc']);
        } elseif ($pq['serials']) {
            $q->whereIn('serial', $pq['serials']);
        }
    }

    /**
     * Tanggal QR mana saja yang punya data untuk isi kotak pencarian — dipakai sebagai
     * kartu pilihan tanggal di atas tabel tracking (tabel hanya menampilkan 1 tanggal).
     *
     * @return array<int, array<string, mixed>>
     */
    public function queryDates(array $f): array
    {
        $pq = self::parseQuery((string) ($f['q'] ?? ''));
        if (! $pq['serials'] && $pq['dc'] === null) {
            return [];
        }
        $q = DB::table('trace_events as e')->selectRaw(
            "e.part_date, COUNT(DISTINCT e.serial) AS serials, COUNT(*) AS events,
             COUNT(DISTINCT e.station_code) AS codes,
             MIN(CASE WHEN e.clock_ok = 1 THEN e.scanned_at END) AS first_at,
             SUM(e.shift = 1) AS s1, SUM(e.shift = 2) AS s2,
             GROUP_CONCAT(DISTINCT e.dc_code) AS dc_codes"
        )->groupBy('e.part_date')->orderByDesc('e.part_date');
        self::applyQueryFilter($q, $pq);

        return $q->get()->map(fn ($r) => [
            'date' => $r->part_date,
            'serials' => (int) $r->serials,
            'events' => (int) $r->events,
            'codes' => (int) $r->codes,
            'first_at' => $r->first_at,
            'shift' => $r->s1 && $r->s2 ? '1 & 2' : ($r->s1 ? '1' : ($r->s2 ? '2' : null)),
            'dc_codes' => array_slice(array_filter(explode(',', (string) $r->dc_codes)), 0, 4),
        ])->all();
    }

    /**
     * Query identitas (tanggal QR + serial) sesuai filter tabel tracking.
     * Ada pencarian = default tanggal terakhir yang ada datanya saja (tanggal lain lewat
     * kartu pilihan di atas tabel); all_dates = 1 untuk menampilkan semua tanggal sekaligus.
     */
    private function identQuery(array $f): array
    {
        $pq = self::parseQuery((string) ($f['q'] ?? ''));
        $date = $f['date'] ?? null;
        $hasQuery = $pq['serials'] || $pq['dc'] !== null;
        if (! $date && ! $hasQuery) {
            $date = DB::table('trace_events')->max('part_date');
        } elseif (! $date && ! ($f['all_dates'] ?? false)) {
            $q = DB::table('trace_events');
            self::applyQueryFilter($q, $pq);
            $date = $q->max('part_date');
        }
        $posOrder = collect($this->positions())->pluck('order', 'key');
        $ident = DB::table('trace_events as e')->join('trace_stations as s', 's.code', '=', 'e.station_code')
            ->when($date, fn ($w) => $w->where('e.part_date', $date))
            ->when($pq['serials'] && $pq['single'] === null, fn ($w) => $w->whereIn('e.serial', $pq['serials']))
            ->selectRaw("e.part_date, e.serial, MAX(e.dc_code) AS dc_code, COUNT(*) AS n_events,
                MIN(CASE WHEN e.clock_ok = 1 THEN e.scanned_at END) AS first_at,
                MAX(CASE WHEN e.clock_ok = 1 THEN e.scanned_at END) AS last_at,
                SUBSTRING_INDEX(GROUP_CONCAT(e.shift ORDER BY e.clock_ok DESC, e.scanned_at), ',', 1) + 0 AS shift,
                MAX(s.pos_order) AS last_pos,
                COUNT(*) - COUNT(DISTINCT e.station_code) AS repeats,
                SUM(e.judgement = 'NG') AS ng,
                GROUP_CONCAT(DISTINCT e.station_code) AS codes")
            ->groupBy('e.part_date', 'e.serial');
        $q = DB::query()->fromSub($ident, 'x');
        if (! empty($f['shift'])) {
            $q->where('shift', (int) $f['shift']);
        }
        if ($pq['single'] !== null) {
            $s = $pq['serials'][0] ?? '';
            $q->where(fn ($w) => $w->where('serial', $s)->orWhere('dc_code', (int) $pq['single']));
        } elseif ($pq['dc'] !== null) {
            $q->where('dc_code', $pq['dc']);
        }
        $status = $f['status'] ?? '';
        if ($status === 'repeat') {
            $q->where('repeats', '>', 0);
        } elseif ($status === 'ng') {
            $q->where('ng', '>', 0);
        } elseif (str_starts_with($status, 'stop:')) {
            $q->where('last_pos', (int) ($posOrder[substr($status, 5)] ?? 0));
        }
        if (! empty($f['code'])) {
            $q->whereRaw(($f['code_mode'] ?? 'ada') === 'tidak' ? 'NOT FIND_IN_SET(?, codes)' : 'FIND_IN_SET(?, codes)', [(int) $f['code']]);
        }
        $sort = $f['sort'] ?? 'first';
        if ($sort === 'serial') {
            $q->orderBy('serial')->orderBy('part_date');
        } elseif ($sort === 'first_desc') {
            $q->orderByDesc('first_at');
        } else {
            $q->orderBy('first_at')->orderBy('serial');
        }

        return [$q, $date, $pq];
    }

    /** Tabel tracking per tanggal QR (format Log Tracking Sheet1) + warna screening per kotak. */
    public function table(array $f): array
    {
        [$q, $date, $pq] = $this->identQuery($f);
        $perPage = min(200, max(10, (int) ($f['per_page'] ?? 25)));
        $page = max(1, (int) ($f['page'] ?? 1));

        // ringkasan untuk filter aktif (sebelum paginasi)
        $base = (clone $q)->reorder();
        $sum = (clone $base)->selectRaw('COUNT(*) AS n, SUM(shift = 1) AS s1, SUM(shift = 2) AS s2, SUM(repeats > 0) AS rep, SUM(ng > 0) AS ng,
            MIN(first_at) AS dfrom, MAX(last_at) AS dto, COUNT(DISTINCT part_date) AS dates')->first();
        $stops = (clone $base)->selectRaw('last_pos, COUNT(*) AS n')->groupBy('last_pos')->pluck('n', 'last_pos');
        $total = (int) ($sum->n ?? 0);
        $ids = $q->offset(($page - 1) * $perPage)->limit($perPage)->get();
        $rows = array_map(fn ($r) => array_diff_key($r, ['analysis' => 1]), $this->tableRows($ids));

        $byPos = [];
        foreach ($this->positions() as $p) {
            $byPos[] = ['key' => $p['key'], 'name' => $p['name'], 'stopped' => (int) ($stops[$p['order']] ?? 0)];
        }
        $notFound = [];
        if ($pq['serials'] && $pq['single'] === null) {
            $found = (clone $base)->select('serial')->distinct()->pluck('serial')->all();
            $notFound = array_values(array_diff($pq['serials'], $found));
        }

        return [
            'date' => $date, 'all_dates' => $date === null, 'page' => $page, 'per_page' => $perPage, 'total' => $total,
            'last_page' => max(1, (int) ceil($total / $perPage)),
            'summary' => ['serials' => $total, 'shift1' => (int) ($sum->s1 ?? 0), 'shift2' => (int) ($sum->s2 ?? 0),
                'repeats' => (int) ($sum->rep ?? 0), 'ng' => (int) ($sum->ng ?? 0), 'dates' => (int) ($sum->dates ?? 0),
                'from' => $sum->dfrom ?? null, 'to' => $sum->dto ?? null, 'stopped' => $byPos],
            'requested' => $pq['single'] === null ? $pq['serials'] : [], 'not_found' => $notFound,
            'dates' => $this->queryDates($f),
            'rows' => $rows,
        ];
    }

    /** Semua baris (tanpa paginasi) untuk export Excel. */
    public function tableAll(array $f, int $max = 6000): array
    {
        [$q, $date] = $this->identQuery($f);

        return ['date' => $date, 'rows' => $this->tableRows($q->limit($max)->get())];
    }

    /** Baris tabel: jam per kode + hasil analisa (warna kotak, kesimpulan). */
    private function tableRows(Collection $ids): array
    {
        if ($ids->isEmpty()) {
            return [];
        }
        $analysis = $this->analyzeMany($ids->map(fn ($r) => ['date' => $r->part_date, 'serial' => $r->serial])->all());

        return $ids->map(function ($r) use ($analysis) {
            $a = $analysis["{$r->part_date}|{$r->serial}"] ?? null;
            $cells = [];
            $quality = [];
            $miss = [];
            foreach ($a['codes'] ?? [] as $code => $c) {
                foreach ($c['events'] as $e) {
                    $cells[$code][] = $e['clock_ok'] ? $e['time'] : $e['at'].'*';
                }
                if (! $c['n']) {
                    $m = $a['missing'][$code] ?? null;
                    $miss[$code] = ['kind' => $m['kind'] ?? 'tidak_lewat', 'reason' => $m['reason'] ?? $c['explain']];
                }
                if ($c['n']) {
                    $quality[$code] = ['q' => $c['quality'], 'n' => $c['n'], 'ng' => $c['ng'], 'explain' => $c['explain'],
                        'values' => array_values(array_map(fn ($e) => ['time' => $e['time'], 'value' => $e['value'], 'upper' => $e['upper'], 'lower' => $e['lower'], 'j' => $e['judgement']],
                            array_filter($c['events'], fn ($e) => $e['value'] !== null)))];
                }
            }

            return ['date' => $r->part_date, 'serial' => $r->serial, 'dc_code' => $r->dc_code, 'shift' => $r->shift, 'first_at' => $r->first_at,
                'last_at' => $r->last_at, 'last_pos' => (int) $r->last_pos, 'repeats' => (int) $r->repeats, 'ng' => (int) $r->ng,
                'cells' => $cells, 'quality' => $quality, 'miss' => $miss, 'overall' => $a['overall']['quality'] ?? 'none',
                'verdict' => $a['overall']['verdict'] ?? null, 'resume' => $a['overall']['text'] ?? null,
                'weight' => $a['weights']['short'] ?? '',
                'analysis' => $a];
        })->all();
    }
}
