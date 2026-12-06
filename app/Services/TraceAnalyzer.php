<?php

namespace App\Services;

/**
 * Analisa 1 serial (tanggal QR + serial) dari catatan log mesin:
 *  - per kode (1 log): cycle, jeda antar cycle, total jeda, screening OK/NG, warna kotak
 *  - per pos: cycle (log0 -> log3), jeda antar log dalam 1 cycle, jeda antar cycle, lama di pos
 *  - antar pos: jeda keluar pos -> masuk pos berikutnya, total
 *  - kesimpulan teks (dipakai di pop-up web, resume checksheet & Excel)
 *
 * Aturan warna kotak kode (disepakati dengan user):
 *  hijau  = lewat 1x, nilai (bila ada) dalam batas UPPER/LOWER — cycle jalan terus tanpa ulang
 *  kuning = ada pengulangan di log yang sama dan hasil terakhir OK (termasuk kasus nilai NG lalu diulang sampai OK)
 *  merah  = hasil terakhir di log itu NG (out of range) dan tidak diulang lagi -> NG lolos ke proses berikutnya
 *  none   = tidak ada catatan
 */
class TraceAnalyzer
{
    public const RANK = ['none' => 0, 'green' => 1, 'yellow' => 2, 'red' => 3];

    public const LABEL = ['none' => 'Tidak ada data', 'green' => 'Good', 'yellow' => 'Diulang → OK', 'red' => 'NG lolos'];

    /** nilai >= ini dianggap tidak wajar (mendekati batas 16-bit 65535: error / overflow sensor) */
    private const ABNORMAL = 65000;

    /** timbangan final (log 3 / Proses) yang diselisihkan: antar cycle & Weight 2 − Weight 1 */
    public const WEIGHT_FINAL = ['W1' => 13, 'W2' => 23];

    public function __construct(private TraceService $trace) {}

    /**
     * @param  iterable  $rows  catatan trace_events (objek/array) untuk 1 tanggal QR + 1 serial
     * @param  array<int, array{state:string, reason:?string}>  $missing  status kode tanpa catatan (dari TraceService)
     */
    public function analyze(iterable $rows, array $missing = []): array
    {
        $stations = $this->trace->stations();
        $positions = $this->trace->positions();
        $events = [];
        foreach ($rows as $r) {
            $r = (object) $r;
            $code = (int) $r->station_code;
            $s = $stations->get($code);
            if (! $s) {
                continue;
            }
            $at = substr((string) $r->scanned_at, 0, 19);
            $events[] = [
                'code' => $code, 'pos_key' => $s->pos_key, 'log_no' => (int) $s->log_no,
                'at' => $at, 'time' => substr($at, 11, 8), 'ts' => strtotime($at) ?: null,
                'clock_ok' => (bool) $r->clock_ok, 'shift' => isset($r->shift) ? (int) $r->shift ?: null : null,
                'dc' => isset($r->dc_code) && $r->dc_code !== null ? (int) $r->dc_code : null,
                'label' => $r->measure_label ?? null,
                'value' => isset($r->measure_value) && $r->measure_value !== null ? (float) $r->measure_value : null,
                'upper' => isset($r->limit_upper) && $r->limit_upper !== null ? (float) $r->limit_upper : null,
                'lower' => isset($r->limit_lower) && $r->limit_lower !== null ? (float) $r->limit_lower : null,
                'judgement' => $r->judgement ?? null,
                'file' => $r->standard_name ?? ($r->original_name ?? null),
                'file_id' => isset($r->file_id) && $r->file_id !== null ? (int) $r->file_id : null,
            ];
        }
        usort($events, fn ($a, $b) => [$a['clock_ok'] ? 0 : 1, $a['at'], $a['log_no']] <=> [$b['clock_ok'] ? 0 : 1, $b['at'], $b['log_no']]);

        // ------------------------------------------------------------ per kode
        $codes = [];
        foreach ($stations as $code => $s) {
            $codes[(int) $code] = $this->analyzeCode($s, array_values(array_filter($events, fn ($e) => $e['code'] === (int) $code)), $missing[(int) $code] ?? null);
        }

        // ------------------------------------------------------------ per pos
        $pos = [];
        foreach ($positions as $p) {
            $pos[$p['key']] = $this->analyzePos($p, array_values(array_filter($events, fn ($e) => $e['pos_key'] === $p['key'] && $e['clock_ok'])), $codes);
        }

        $between = $this->between($pos);
        $weights = $this->weights($codes);
        $overall = $this->overall($codes, $pos, $between, $weights);

        return ['codes' => $codes, 'positions' => $pos, 'between' => $between, 'weights' => $weights, 'overall' => $overall];
    }

    // ================================================================ kode
    private function analyzeCode(object $s, array $evs, ?array $miss): array
    {
        $ok = array_values(array_filter($evs, fn ($e) => $e['clock_ok']));
        $prev = null;
        foreach ($evs as $i => $e) {
            $evs[$i]['cycle'] = $i + 1;
            $evs[$i]['gap_prev'] = ($e['clock_ok'] && $prev) ? $e['ts'] - $prev['ts'] : null;
            if ($e['clock_ok']) {
                $prev = $e;
            }
            $evs[$i]['abnormal'] = $e['value'] !== null && $e['value'] >= self::ABNORMAL;
        }
        $n = count($evs);
        $screened = array_values(array_filter($evs, fn ($e) => $e['judgement'] !== null));
        $ngList = array_values(array_filter($evs, fn ($e) => $e['judgement'] === 'NG'));
        $last = $n ? $evs[$n - 1] : null;
        $label = $screened[0]['label'] ?? 'Nilai';
        $lim = $screened ? $this->limits($screened[0]) : null;

        if (! $n) {
            $q = 'none';
            $explain = $miss['reason'] ?? 'Tidak ada catatan serial ini di log ini.';
        } elseif ($last['judgement'] === 'NG') {
            $q = 'red';
            $explain = $n === 1
                ? "{$label} {$this->num($last['value'])} di luar batas {$this->limits($last)} (NG), tetapi TIDAK diulang lagi di log yang sama — barang lolos ke proses berikutnya padahal NG."
                : "Diulang {$n}×, tetapi hasil terakhir ({$last['time']}) masih {$this->num($last['value'])} di luar batas {$this->limits($last)} (NG) — tetap lolos padahal NG.";
        } elseif ($n > 1) {
            $q = 'yellow';
            if ($ngList) {
                $vals = implode(', ', array_map(fn ($e) => "cycle {$e['cycle']} = {$this->num($e['value'])}", $ngList));
                $explain = "Ada nilai di luar batas {$lim} (NG: {$vals}), lalu diulang di log yang sama sampai OK"
                    .($last['value'] !== null ? " (cycle {$n} = {$this->num($last['value'])})" : '').'.';
            } else {
                $explain = $screened
                    ? "Diulang {$n}× di log yang sama, semua nilai dalam batas {$lim} — proses ulang tanpa NG terukur."
                    : "Diulang {$n}× di log yang sama (log ini tidak punya nilai ukur) — barang diproses ulang di log ini.";
            }
        } else {
            $q = 'green';
            $explain = $last['judgement'] === 'OK'
                ? "Lewat 1×, {$label} {$this->num($last['value'])} dalam batas {$this->limits($last)} (OK)."
                : 'Lewat 1× tanpa pengulangan.';
        }
        if ($n && ! $ok) {
            $explain .= ' Semua jam di log ini tidak valid (jam mesin salah).';
        }
        $abn = array_values(array_filter($evs, fn ($e) => $e['abnormal']));
        if ($abn) {
            $explain .= ' Nilai '.implode(', ', array_map(fn ($e) => $this->num($e['value']), $abn))
                .' tidak wajar (mendekati batas maksimum 65535) — kemungkinan error / overflow sensor timbangan.';
        }

        return [
            'code' => (int) $s->code, 'pos_key' => $s->pos_key, 'pos' => $s->pos_name, 'log_no' => (int) $s->log_no,
            'log_label' => $s->log_label, 'n' => $n, 'quality' => $q, 'quality_label' => self::LABEL[$q],
            'explain' => $explain, 'state' => $n ? 'lewat' : ($miss['state'] ?? 'tidak_lewat'),
            'events' => $evs, 'ng' => count($ngList), 'screened' => (bool) $screened, 'measure_label' => $screened ? $label : null,
            'first' => $ok[0]['at'] ?? null, 'last' => $ok ? end($ok)['at'] : null,
            'total_gap' => count($ok) > 1 ? end($ok)['ts'] - $ok[0]['ts'] : null,
            'shifts' => array_values(array_unique(array_filter(array_column($evs, 'shift')))),
        ];
    }

    // ================================================================ pos
    private function analyzePos(array $p, array $evs, array $codes): array
    {
        // cycle baru dimulai bila log yang sama muncul lagi (mis. log0 tercatat ke-2 kali).
        // Urutan log boleh tidak rapi: mesin kadang menulis log2 1 detik SESUDAH log3 -> tetap 1 cycle.
        $cycles = [];
        $cur = null;
        foreach ($evs as $e) {
            if ($cur === null || isset($cur['seen'][$e['log_no']])) {
                if ($cur) {
                    $cycles[] = $cur;
                }
                $cur = ['steps' => [], 'seen' => []];
            }
            $prevStep = end($cur['steps']) ?: null;
            $cur['steps'][] = $e + ['gap_prev' => $prevStep ? $e['ts'] - $prevStep['ts'] : null];
            $cur['seen'][$e['log_no']] = true;
        }
        if ($cur) {
            $cycles[] = $cur;
        }
        $out = [];
        $prevEnd = null;
        foreach ($cycles as $i => $c) {
            $start = $c['steps'][0];
            $end = end($c['steps']);
            $out[] = [
                'no' => $i + 1, 'start' => $start['at'], 'end' => $end['at'], 'span' => $end['ts'] - $start['ts'],
                'gap_from_prev' => $prevEnd ? $start['ts'] - $prevEnd['ts'] : null,
                'shift' => $start['shift'],
                'steps' => array_map(fn ($s) => array_intersect_key($s, array_flip(['code', 'log_no', 'at', 'time', 'gap_prev', 'value', 'label', 'upper', 'lower', 'judgement', 'shift', 'dc'])), $c['steps']),
            ];
            $prevEnd = $end;
        }
        $posCodes = array_filter($codes, fn ($c) => $c['pos_key'] === $p['key']);
        $quality = 'none';
        foreach ($posCodes as $c) {
            if (self::RANK[$c['quality']] > self::RANK[$quality]) {
                $quality = $c['quality'];
            }
        }
        $first = $evs[0]['at'] ?? null;
        $last = $evs ? end($evs)['at'] : null;
        $dwell = $evs ? end($evs)['ts'] - $evs[0]['ts'] : null;
        $measures = [];
        foreach ($posCodes as $c) {
            foreach ($c['events'] as $e) {
                if ($e['value'] !== null) {
                    $measures[] = ['code' => $c['code'], 'log_label' => $c['log_label']] + $e;
                }
            }
        }

        $r = [
            'key' => $p['key'], 'name' => $p['name'], 'base' => $p['base'], 'order' => $p['order'],
            'n_events' => count($evs), 'first' => $first, 'last' => $last, 'dwell' => $dwell,
            'cycles' => $out, 'repeats' => max(0, count($out) - 1), 'quality' => $quality,
            'measures' => $measures, 'codes' => array_values(array_map(fn ($c) => $c['code'], $posCodes)),
        ];
        $r['summary'] = $this->posSentence($r, $posCodes);

        return $r;
    }

    private function posSentence(array $p, array $posCodes): string
    {
        if (! $p['n_events']) {
            $reasons = array_unique(array_filter(array_map(fn ($c) => $c['explain'], $posCodes)));

            return "{$p['name']}: tidak ada catatan untuk serial ini. ".($reasons ? implode(' ', array_slice($reasons, 0, 2)) : '');
        }
        $t = "{$p['name']}: masuk ".substr($p['first'], 11, 8).', keluar '.substr($p['last'], 11, 8).' (lama di pos '.self::dur($p['dwell']).')';
        $n = count($p['cycles']);
        if ($n > 1) {
            $gaps = [];
            foreach ($p['cycles'] as $c) {
                if ($c['gap_from_prev'] !== null) {
                    $gaps[] = 'cycle '.($c['no'] - 1)."→{$c['no']} jeda ".self::dur($c['gap_from_prev']);
                }
            }
            $t .= ", diulang {$n} cycle (".implode('; ', $gaps).')';
        } else {
            $t .= ', 1 cycle tanpa ulang';
        }
        $c1 = $p['cycles'][0];
        if (count($c1['steps']) > 1) {
            $parts = [];
            foreach ($c1['steps'] as $i => $s) {
                if ($i) {
                    $parts[] = 'log'.$c1['steps'][$i - 1]['log_no']."→log{$s['log_no']} ".self::dur($s['gap_prev']);
                }
            }
            $t .= '. Antar log (cycle 1): '.implode(', ', $parts);
        }
        $plainRepeat = [];
        foreach ($posCodes as $c) {
            if ($c['quality'] === 'red' || $c['ng']) {
                $t .= ". Kode {$c['code']} ({$c['log_label']}): ".rtrim($c['explain'], '.');
            } elseif ($c['quality'] === 'yellow') {
                $plainRepeat[] = $c['code'];
            }
        }
        if ($plainRepeat) {
            $t .= '. Kode '.implode(', ', $plainRepeat).' ikut diulang (log tanpa nilai ukur / nilai dalam batas)';
        }

        return $t.'.';
    }

    // ================================================================ antar pos
    private function between(array $pos): array
    {
        $reached = array_values(array_filter($pos, fn ($p) => $p['n_events'] > 0));
        usort($reached, fn ($a, $b) => $a['order'] <=> $b['order']);
        $steps = [];
        for ($i = 1; $i < count($reached); $i++) {
            $a = $reached[$i - 1];
            $b = $reached[$i];
            $gap = strtotime($b['first']) - strtotime($a['last']);
            $steps[] = ['from' => $a['key'], 'to' => $b['key'], 'from_name' => $a['name'], 'to_name' => $b['name'],
                'from_last' => $a['last'], 'to_first' => $b['first'], 'gap' => $gap, 'negative' => $gap < 0];
        }
        $first = $reached ? min(array_column($reached, 'first')) : null;
        $last = $reached ? max(array_column($reached, 'last')) : null;

        return [
            'steps' => $steps,
            'transfer_total' => array_sum(array_map(fn ($s) => max(0, $s['gap']), $steps)),
            'dwell_total' => array_sum(array_map(fn ($p) => (int) $p['dwell'], $reached)),
            'first' => $first, 'last' => $last,
            'total' => $first && $last ? strtotime($last) - strtotime($first) : null,
            'reached' => array_column($reached, 'key'),
            'missing' => array_values(array_map(fn ($p) => $p['name'], array_filter($pos, fn ($p) => ! $p['n_events']))),
        ];
    }

    // ================================================================ selisih timbangan log 3
    /**
     * Timbangan final Weight 1 log 3 (kode 13) & Weight 2 log 3 (kode 23):
     *  - dalam 1 log : cycle n − cycle n-1 (2 cycle -> c2−c1; 3 cycle -> c2−c1 & c3−c2)
     *  - antar weight: Weight 2 cycle n − Weight 1 cycle n (selalu W2 dikurangi W1)
     *  - jumlah cycle tidak sama (mis. W1 2 cycle, W2 1 cycle) -> cycle yang tidak berpasangan di-HOLD (bahan analisa)
     *  - W2 log 3 tanpa serial (program kamera) -> selisih antar weight belum bisa dihitung
     */
    private function weights(array $codes): array
    {
        $side = [];
        foreach (self::WEIGHT_FINAL as $key => $code) {
            $c = $codes[$code] ?? null;
            $cycles = [];
            foreach ($c['events'] ?? [] as $e) {
                if ($e['value'] !== null) {
                    $cycles[] = ['cycle' => count($cycles) + 1, 'time' => $e['time'], 'at' => $e['at'], 'value' => $e['value'],
                        'lower' => $e['lower'], 'upper' => $e['upper'], 'judgement' => $e['judgement'], 'abnormal' => $e['abnormal']];
                }
            }
            $diffs = [];
            for ($i = 1; $i < count($cycles); $i++) {
                $a = $cycles[$i - 1];
                $b = $cycles[$i];
                $diffs[] = ['from' => $a['cycle'], 'to' => $b['cycle'], 'a' => $a['value'], 'b' => $b['value'],
                    'diff' => $b['value'] - $a['value'], 'abnormal' => $a['abnormal'] || $b['abnormal']];
            }
            $side[$key] = [
                'key' => $key, 'code' => $code, 'pos' => $c['pos'] ?? $key, 'log_label' => $c['log_label'] ?? 'Proses',
                'name' => ($key === 'W1' ? 'Weight 1' : 'Weight 2').' log 3', 'n' => count($cycles),
                'cycles' => $cycles, 'diffs' => $diffs,
                'note' => $cycles ? null : ($c && $c['n'] ? 'Log ini tidak punya nilai timbangan.' : ($c['explain'] ?? 'Tidak ada catatan.')),
            ];
        }
        $w1 = $side['W1'];
        $w2 = $side['W2'];
        $cross = [];
        for ($i = 0; $i < max($w1['n'], $w2['n']); $i++) {
            $a = $w1['cycles'][$i] ?? null;
            $b = $w2['cycles'][$i] ?? null;
            if ($a && $b) {
                $state = 'ok';
            } elseif (! $w2['n']) {
                $state = 'no_w2';
            } elseif (! $w1['n']) {
                $state = 'no_w1';
            } else {
                $state = 'hold';
            }
            $cross[] = ['cycle' => $i + 1, 'w1' => $a['value'] ?? null, 'w2' => $b['value'] ?? null,
                'diff' => $a && $b ? $b['value'] - $a['value'] : null, 'state' => $state,
                'abnormal' => ($a['abnormal'] ?? false) || ($b['abnormal'] ?? false)];
        }

        // kalimat resume
        $lines = [];
        if ($w1['n'] || $w2['n']) {
            foreach ([$w1, $w2] as $w) {
                $lines[] = $this->weightSentence($w);
            }
            if (! $w2['n']) {
                $lines[] = 'Selisih antar weight (Weight 2 log 3 − Weight 1 log 3): belum bisa dihitung — '
                    .'Weight 2 log 3 belum punya data serial (program kamera tidak mengeluarkan serial number). Bahan analisa.';
            } elseif (! $w1['n']) {
                $lines[] = 'Selisih antar weight (Weight 2 log 3 − Weight 1 log 3): belum bisa dihitung — Weight 1 log 3 tidak punya data serial ini.';
            } else {
                $parts = array_map(fn ($x) => $x['state'] === 'ok'
                    ? "cycle {$x['cycle']}: {$this->num($x['w2'])} − {$this->num($x['w1'])} = {$this->signed($x['diff'])}".($x['abnormal'] ? ' (melibatkan nilai tidak wajar)' : '')
                    : "cycle {$x['cycle']}: ".($x['w1'] !== null ? "Weight 1 = {$this->num($x['w1'])}, Weight 2 tidak ada cycle {$x['cycle']}" : "Weight 2 = {$this->num($x['w2'])}, Weight 1 tidak ada cycle {$x['cycle']}")
                        .' → di-HOLD, bahan analisa', $cross);
                $lines[] = 'Selisih antar weight (Weight 2 log 3 − Weight 1 log 3): '.implode('; ', $parts).'.';
            }
        }

        // versi singkat untuk kolom tabel tracking / Excel
        $short = [];
        foreach ([$w1, $w2] as $w) {
            $short[] = ($w['key'] === 'W1' ? 'W1' : 'W2').' log3: '.(! $w['n']
                ? ($w['key'] === 'W2' ? 'tanpa serial' : '–')
                : implode(' → ', array_map(fn ($c) => $this->num($c['value']), $w['cycles']))
                    .($w['diffs'] ? ' ('.implode(', ', array_map(fn ($d) => "c{$d['to']}−c{$d['from']} {$this->signed($d['diff'])}", $w['diffs'])).')' : ''));
        }
        $short[] = 'W2−W1: '.(! $cross || ! $w2['n'] || ! $w1['n'] ? 'belum bisa dihitung'
            : implode(', ', array_map(fn ($x) => "c{$x['cycle']} ".($x['state'] === 'ok' ? $this->signed($x['diff']) : 'HOLD'), $cross)));

        return ['W1' => $w1, 'W2' => $w2, 'cross' => $cross, 'lines' => $lines,
            'short' => ($w1['n'] || $w2['n']) ? implode("\n", $short) : '',
            'hold' => count(array_filter($cross, fn ($x) => $x['state'] === 'hold'))];
    }

    private function weightSentence(array $w): string
    {
        $t = "Timbangan {$w['name']} (kode {$w['code']}): ";
        if (! $w['n']) {
            return $t.'tidak ada data — '.rtrim((string) $w['note'], '.').'.';
        }
        $t .= implode(', ', array_map(fn ($c) => "cycle {$c['cycle']} = {$this->num($c['value'])}".($c['judgement'] ? " {$c['judgement']}" : ''), $w['cycles']));
        if (! $w['diffs']) {
            return $t.' (1 cycle, tidak ada selisih antar cycle).';
        }

        return $t.' → selisih '.implode(', ', array_map(fn ($d) => "cycle {$d['to']} − cycle {$d['from']} = {$this->signed($d['diff'])}"
            .($d['abnormal'] ? ' (melibatkan nilai tidak wajar)' : ''), $w['diffs'])).'.';
    }

    private function signed(?float $v): string
    {
        return $v === null ? '-' : ($v > 0 ? '+' : ($v < 0 ? '−' : '')).$this->num(abs($v));
    }

    // ================================================================ kesimpulan
    private function overall(array $codes, array $pos, array $between, array $weights = ['lines' => []]): array
    {
        $quality = 'none';
        foreach ($codes as $c) {
            if (self::RANK[$c['quality']] > self::RANK[$quality]) {
                $quality = $c['quality'];
            }
        }
        $lines = [];
        $reached = array_values(array_filter($pos, fn ($p) => $p['n_events'] > 0));
        if ($reached) {
            $lines[] = 'Jalur: '.implode(' → ', array_map(fn ($p) => "{$p['name']} (".substr($p['first'], 11, 8)
                .($p['last'] !== $p['first'] ? '–'.substr($p['last'], 11, 8) : '').(count($p['cycles']) > 1 ? ', '.count($p['cycles']).' cycle' : '').')', $reached)).'.';
        } else {
            $lines[] = 'Serial ini tidak punya catatan dengan jam valid.';
        }
        $notTrace = array_values(array_filter($pos, fn ($p) => ! $p['n_events']));
        if ($notTrace) {
            $lines[] = 'Tidak tercatat / tidak bisa ditrace: '.implode(', ', array_map(fn ($p) => $p['name'], $notTrace)).'.';
        }
        $rep = [];
        foreach ($codes as $c) {
            if ($c['n'] > 1) {
                $rep[] = "kode {$c['code']} {$c['n']}×".($c['total_gap'] !== null ? ' (total jeda '.self::dur($c['total_gap']).')' : '');
            }
        }
        $lines[] = $rep ? 'Pengulangan di log yang sama: '.implode(', ', $rep).'.' : 'Tidak ada pengulangan di log yang sama.';
        foreach ($pos as $p) {
            if (count($p['cycles']) > 1) {
                $lines[] = $p['summary'];
            }
        }
        $ngLolos = array_values(array_filter($codes, fn ($c) => $c['quality'] === 'red'));
        $ngUlang = array_values(array_filter($codes, fn ($c) => $c['quality'] === 'yellow' && $c['ng']));
        foreach ($ngLolos as $c) {
            $lines[] = "NG LOLOS — kode {$c['code']} {$c['pos']} {$c['log_label']}: {$c['explain']}";
        }
        foreach ($ngUlang as $c) {
            $lines[] = "NG diulang sampai OK — kode {$c['code']} {$c['pos']} {$c['log_label']}: {$c['explain']}";
        }
        foreach ($codes as $c) {
            if ($c['screened'] && ! $c['ng'] && $c['n']) {
                $vals = implode(', ', array_map(fn ($e) => $this->num($e['value']), array_filter($c['events'], fn ($e) => $e['value'] !== null)));
                $lines[] = "Kode {$c['code']} {$c['measure_label']}: {$vals} dalam batas ".$this->limits($c['events'][0]).' (OK).';
            }
        }
        array_push($lines, ...$weights['lines']);
        if ($between['steps']) {
            $lines[] = 'Antar pos: '.implode('; ', array_map(fn ($s) => "{$s['from_name']}→{$s['to_name']} ".($s['negative'] ? 'tumpang tindih '.self::dur(-$s['gap']) : self::dur($s['gap'])), $between['steps']))
                .'. Total perpindahan '.self::dur($between['transfer_total']).', total di dalam pos '.self::dur($between['dwell_total'])
                .', total keseluruhan '.self::dur($between['total']).'.';
        }
        $verdict = [
            'red' => 'MERAH — ada nilai NG (out of range) yang lolos tanpa diulang. Perlu dicek.',
            'yellow' => $ngUlang ? 'KUNING — ada nilai NG yang sudah diulang di log yang sama sampai OK.' : 'KUNING — ada proses yang diulang di log yang sama (hasil akhir OK).',
            'green' => 'HIJAU — semua log yang tercatat lewat 1× dan nilai (bila ada) dalam batas.',
            'none' => 'Tidak ada data yang bisa dinilai.',
        ][$quality];
        $lines[] = "Kesimpulan: {$verdict}";

        return [
            'quality' => $quality, 'quality_label' => self::LABEL[$quality], 'verdict' => $verdict,
            'ng_lolos' => array_column($ngLolos, 'code'), 'ng_diulang' => array_column($ngUlang, 'code'),
            'repeat_codes' => array_values(array_map(fn ($c) => $c['code'], array_filter($codes, fn ($c) => $c['n'] > 1))),
            'lines' => $lines, 'text' => implode("\n", $lines),
        ];
    }

    // ================================================================ util
    private function limits(array $e): string
    {
        return $e['lower'] !== null && $e['upper'] !== null ? $this->num($e['lower']).'–'.$this->num($e['upper']) : '-';
    }

    private function num(?float $v): string
    {
        if ($v === null) {
            return '-';
        }

        return floor($v) == $v ? number_format($v, 0, ',', '') : number_format($v, 2, ',', '');
    }

    public static function dur(?int $s): string
    {
        if ($s === null) {
            return '-';
        }
        $neg = $s < 0 ? '-' : '';
        $s = abs($s);
        if ($s < 60) {
            return "{$neg}{$s} dtk";
        }
        if ($s < 3600) {
            return $neg.intdiv($s, 60).' mnt'.($s % 60 ? ' '.($s % 60).' dtk' : '');
        }

        return $neg.intdiv($s, 3600).' jam'.(intdiv($s % 3600, 60) ? ' '.intdiv($s % 3600, 60).' mnt' : '');
    }
}
