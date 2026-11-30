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
        $events = DB::table('trace_events')->selectRaw('station_code, COUNT(*) AS n')->groupBy('station_code')->pluck('n', 'station_code');
        $out = [];
        foreach ($this->stations() as $code => $s) {
            $r = $rows->get($code);
            $out[$code] = [
                'code' => (int) $code, 'pos_key' => $s->pos_key, 'pos' => $s->pos_name, 'log_no' => (int) $s->log_no,
                'log_label' => $s->log_label, 'description' => $s->description,
                'files_serial' => (int) ($r->files_serial ?? 0), 'files_no_serial' => (int) ($r->files_no_serial ?? 0),
                'date_from' => $r->date_from ?? null, 'date_to' => $r->date_to ?? null,
                'scan_from' => $r->scan_from ?? null, 'scan_to' => $r->scan_to ?? null,
                'events' => (int) ($events[$code] ?? 0),
            ];
        }

        return $out;
    }

    /** Cari serial / DC code: daftar identitas yang cocok (bisa > 1 tanggal). */
    public function search(string $q, ?string $date = null, int $limit = 30): array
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

        return $query->groupBy('part_date', 'serial')->orderByDesc('part_date')->orderBy('first_at')->limit($limit)->get()
            ->map(fn ($r) => ['date' => $r->part_date, 'serial' => $r->serial, 'dc_code' => $r->dc_code,
                'events' => (int) $r->events, 'codes' => (int) $r->codes, 'first_at' => $r->first_at])->all();
    }

    /** Tracing lengkap 1 serial: alur pos, tabel per kode, kesimpulan & alert. */
    public function traceSerial(string $date, string $serial): array
    {
        $serial = self::normSerial($serial);
        $events = DB::table('trace_events as e')
            ->join('trace_files as f', 'f.id', '=', 'e.file_id')
            ->where('e.part_date', $date)->where('e.serial', $serial)
            ->orderByDesc('e.clock_ok')->orderBy('e.scanned_at')
            ->get(['e.id', 'e.station_code', 'e.scanned_at', 'e.clock_ok', 'e.dc_code', 'e.shift', 'e.prod_date', 'e.measure_label',
                'e.measure_value', 'e.date_source', 'f.standard_name', 'f.original_name', 'f.batch_id', 'f.id as file_id']);
        $cov = $this->coverage();
        // kode yang punya catatan (serial apa pun) di tanggal QR ini = log-nya benar-benar mencakup tanggal ini
        $covered = DB::table('trace_events')->where('part_date', $date)->distinct()->pluck('station_code')
            ->map(fn ($c) => (int) $c)->flip();
        $byCode = $events->groupBy('station_code');
        $positions = $this->positions();

        $codes = [];
        foreach ($this->stations() as $code => $s) {
            $evs = $byCode->get($code, collect());
            $c = $cov[$code];
            $state = 'lewat';
            $reason = null;
            if ($evs->isEmpty()) {
                [$state, $reason] = $this->missingReason($c, $covered->has((int) $code));
            }
            $codes[$code] = [
                'code' => (int) $code, 'pos_key' => $s->pos_key, 'pos' => $s->pos_name, 'log_no' => (int) $s->log_no,
                'log_label' => $s->log_label, 'state' => $state, 'reason' => $reason,
                'events' => $evs->map(fn ($e) => [
                    'time' => substr($e->scanned_at, 11, 8), 'at' => $e->scanned_at, 'clock_ok' => (bool) $e->clock_ok,
                    'dc_code' => $e->dc_code, 'shift' => $e->shift, 'measure' => $e->measure_value !== null ? [$e->measure_label, $e->measure_value] : null,
                    'file' => $e->standard_name ?: $e->original_name, 'file_id' => $e->file_id, 'batch_id' => $e->batch_id,
                    'linked' => $e->date_source !== 'qr',
                ])->values()->all(),
            ];
        }

        // ringkasan per pos
        $flow = [];
        foreach ($positions as $p) {
            $cells = array_values(array_filter($codes, fn ($c) => $c['pos_key'] === $p['key']));
            $evs = collect($cells)->flatMap(fn ($c) => $c['events'])->filter(fn ($e) => $e['clock_ok']);
            $states = array_column($cells, 'state');
            if ($evs->isNotEmpty() || in_array('lewat', $states, true)) {
                $st = 'lewat';
            } elseif (in_array('tidak_lewat', $states, true)) {
                $st = 'tidak_lewat';
            } else {
                $st = 'tidak_bisa';
            }
            $flow[] = [
                'key' => $p['key'], 'name' => $p['name'], 'base' => $p['base'], 'state' => $st,
                'first' => $evs->min('at'), 'last' => $evs->max('at'),
                'logs' => array_map(fn ($c) => ['code' => $c['code'], 'log_no' => $c['log_no'], 'state' => $c['state'], 'count' => count($c['events'])], $cells),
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
            'serial' => $serial,
            'dc_codes' => $dcs,
            'shift' => $first->shift ?? null,
            'first_at' => $ok->min('scanned_at'),
            'last_at' => $ok->max('scanned_at'),
            'events_total' => $events->count(),
            'flow' => $flow,
            'codes' => array_values($codes),
            'alerts' => $alerts,
            'summary' => $found ? $this->sentence($serial, $date, $dcs, $flow, $reached, $ok) : null,
            'other_dates' => $found ? [] : $this->search($serial),
        ];
    }

    private function missingReason(array $c, bool $hasDate): array
    {
        if ($c['files_serial'] === 0 && $c['files_no_serial'] === 0) {
            return ['tidak_ada_log', 'Log '.$c['log_label'].' '.$c['pos'].' belum ada / belum diupload (folder kosong).'];
        }
        if ($c['files_serial'] === 0) {
            return ['tanpa_serial', 'Log '.$c['pos'].' '.$c['log_label'].' ada, tetapi file-nya tidak punya kolom serial'
                .($c['description'] ? ' ('.$c['description'].')' : '').' — tidak bisa dicocokkan per serial.'];
        }
        if (! $hasDate) {
            $range = $c['date_from'] ? ' (data yang ada: tanggal QR '.date('d-m-Y', strtotime($c['date_from'])).' s.d. '
                .date('d-m-Y', strtotime($c['date_to'])).', tidak lengkap per hari)' : '';

            return ['tidak_mencakup', 'Log ini tidak punya catatan satu pun untuk tanggal QR ini'.$range.' — log tanggal tersebut belum diupload / tidak ada.'];
        }

        return ['tidak_lewat', 'Log mencakup tanggal ini, tetapi serial tidak ditemukan — barang tidak tercatat di log ini.'];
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
        // B. log tidak ada / tanpa kolom serial
        $grouped = [];
        foreach ($codes as $c) {
            if (in_array($c['state'], ['tidak_ada_log', 'tanpa_serial', 'tidak_mencakup'], true)) {
                $grouped[$c['state']][] = $c;
            }
        }
        $labels = ['tidak_ada_log' => 'Log tidak ada / folder kosong', 'tanpa_serial' => 'Log tanpa kolom serial', 'tidak_mencakup' => 'Log belum mencakup tanggal ini'];
        foreach ($grouped as $state => $list) {
            foreach (collect($list)->groupBy('pos_key') as $items) {
                $first = $items->first();
                $logs = $items->map(fn ($c) => 'log'.$c['log_no'].' (kode '.$c['code'].')')->implode(', ');
                $alerts[] = ['type' => 'B', 'level' => 'info', 'pos' => $first['pos_key'],
                    'title' => "{$first['pos']} → {$logs}: {$labels[$state]}",
                    'msg' => $first['reason'].' Kosongnya kolom ini bukan berarti barang tidak lewat — datanya memang tidak bisa ditrace.'];
            }
        }
        // pengulangan (indikasi NG / proses ulang)
        foreach ($codes as $c) {
            $n = count($c['events']);
            if ($n > 1) {
                $times = implode(', ', array_map(fn ($e) => $e['time'], $c['events']));
                $alerts[] = ['type' => 'NG', 'level' => 'warn', 'pos' => $c['pos_key'], 'code' => $c['code'],
                    'title' => "{$c['pos']} {$c['log_label']}: tercatat {$n}× (kode {$c['code']})",
                    'msg' => "Jam: {$times}. Diulang berarti barang diproses ulang di pos ini — indikasi NG / retry."];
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

    /** Tabel tracking per tanggal QR (format Log Tracking Sheet1). */
    public function table(array $f): array
    {
        $date = $f['date'] ?: DB::table('trace_events')->max('part_date');
        $perPage = min(200, max(10, (int) ($f['per_page'] ?? 25)));
        $page = max(1, (int) ($f['page'] ?? 1));
        $posOrder = collect($this->positions())->pluck('order', 'key');

        $ident = DB::table('trace_events as e')->join('trace_stations as s', 's.code', '=', 'e.station_code')
            ->where('e.part_date', $date)
            ->selectRaw("e.serial, MAX(e.dc_code) AS dc_code, COUNT(*) AS n_events,
                MIN(CASE WHEN e.clock_ok = 1 THEN e.scanned_at END) AS first_at,
                MAX(CASE WHEN e.clock_ok = 1 THEN e.scanned_at END) AS last_at,
                SUBSTRING_INDEX(GROUP_CONCAT(e.shift ORDER BY e.clock_ok DESC, e.scanned_at), ',', 1) + 0 AS shift,
                MAX(s.pos_order) AS last_pos,
                COUNT(*) - COUNT(DISTINCT e.station_code) AS repeats,
                GROUP_CONCAT(DISTINCT e.station_code) AS codes")
            ->groupBy('e.serial');
        $q = DB::query()->fromSub($ident, 'x');
        if (! empty($f['shift'])) {
            $q->where('shift', (int) $f['shift']);
        }
        if (! empty($f['q'])) {
            $s = self::normSerial($f['q']);
            $q->where(fn ($w) => $w->where('serial', $s)->orWhere('dc_code', (int) $f['q']));
        }
        $status = $f['status'] ?? '';
        if ($status === 'repeat') {
            $q->where('repeats', '>', 0);
        } elseif (str_starts_with($status, 'stop:')) {
            $q->where('last_pos', (int) ($posOrder[substr($status, 5)] ?? 0));
        }
        if (! empty($f['code'])) {
            $code = (int) $f['code'];
            $q->whereRaw(($f['code_mode'] ?? 'ada') === 'tidak' ? 'NOT FIND_IN_SET(?, codes)' : 'FIND_IN_SET(?, codes)', [$code]);
        }

        // ringkasan untuk filter aktif (sebelum paginasi)
        $sum = (clone $q)->selectRaw('COUNT(*) AS n, SUM(shift = 1) AS s1, SUM(shift = 2) AS s2, SUM(repeats > 0) AS rep,
            MIN(first_at) AS dfrom, MAX(last_at) AS dto')->first();
        $stops = (clone $q)->selectRaw('last_pos, COUNT(*) AS n')->groupBy('last_pos')->pluck('n', 'last_pos');

        $sort = $f['sort'] ?? 'first';
        if ($sort === 'serial') {
            $q->orderBy('serial');
        } elseif ($sort === 'first_desc') {
            $q->orderByDesc('first_at');
        } else {
            $q->orderBy('first_at')->orderBy('serial');
        }
        $total = (int) ($sum->n ?? 0);
        $ids = $q->offset(($page - 1) * $perPage)->limit($perPage)->get();

        $events = $ids->isEmpty() ? collect() : DB::table('trace_events')->where('part_date', $date)
            ->whereIn('serial', $ids->pluck('serial'))->orderByDesc('clock_ok')->orderBy('scanned_at')
            ->get(['serial', 'station_code', 'scanned_at', 'clock_ok']);
        $byS = $events->groupBy('serial');
        $rows = $ids->map(function ($r) use ($byS) {
            $cells = [];
            foreach ($byS->get($r->serial, collect()) as $e) {
                $cells[$e->station_code][] = $e->clock_ok ? substr($e->scanned_at, 11, 8) : substr($e->scanned_at, 0, 19).'*';
            }

            return ['serial' => $r->serial, 'dc_code' => $r->dc_code, 'shift' => $r->shift, 'first_at' => $r->first_at,
                'last_at' => $r->last_at, 'last_pos' => (int) $r->last_pos, 'repeats' => (int) $r->repeats, 'cells' => $cells];
        })->all();

        $byPos = [];
        foreach ($this->positions() as $p) {
            $byPos[] = ['key' => $p['key'], 'name' => $p['name'], 'stopped' => (int) ($stops[$p['order']] ?? 0)];
        }

        return [
            'date' => $date, 'page' => $page, 'per_page' => $perPage, 'total' => $total,
            'last_page' => max(1, (int) ceil($total / $perPage)),
            'summary' => ['serials' => $total, 'shift1' => (int) ($sum->s1 ?? 0), 'shift2' => (int) ($sum->s2 ?? 0),
                'repeats' => (int) ($sum->rep ?? 0), 'from' => $sum->dfrom ?? null, 'to' => $sum->dto ?? null, 'stopped' => $byPos],
            'rows' => $rows,
        ];
    }
}
