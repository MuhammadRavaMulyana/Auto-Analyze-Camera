<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Menyusun spec Excel (isi + warna) lalu dirender oleh engine Python (cli.py xlsx-render).
 * Warna kotak mengikuti aturan TraceAnalyzer: hijau / kuning / merah / abu (tidak ada data).
 */
class TraceExcel
{
    private const LOGS = ['Barcode (Log 0)', 'Request (Log 1)', 'Completed (Log 2)', 'Proses (Log 3)'];

    private const VERDICT = ['green' => 'HIJAU', 'yellow' => 'KUNING', 'red' => 'MERAH', 'none' => '-'];

    public function __construct(private TraceService $trace, private AnalyzerService $analyzer) {}

    public static function styles(): array
    {
        $b = ['border' => true, 'valign' => 'center', 'wrap' => true, 'size' => 10];

        return [
            'title' => ['bold' => true, 'size' => 14],
            'subtitle' => ['bold' => true, 'size' => 11],
            'note' => ['italic' => true, 'size' => 9, 'color' => '555555', 'wrap' => false],
            'head' => $b + ['bold' => true, 'color' => 'FFFFFF', 'fill' => '1F2937', 'align' => 'center'],
            'cell' => $b,
            'cell_c' => $b + ['align' => 'center'],
            'cell_b' => $b + ['bold' => true, 'align' => 'center', 'size' => 12],
            'label' => $b + ['bold' => true, 'fill' => 'F3F4F6'],
            'green' => $b + ['fill' => 'C6EFCE', 'color' => '006100', 'align' => 'center'],
            'yellow' => $b + ['fill' => 'FFEB9C', 'color' => '7A4A00', 'align' => 'center'],
            'red' => $b + ['fill' => 'FFC7CE', 'color' => '9C0006', 'align' => 'center', 'bold' => true],
            'none' => $b + ['fill' => 'F2F2F2', 'color' => '808080', 'align' => 'center'],
            'box_green' => $b + ['fill' => 'C6EFCE', 'color' => '006100', 'align' => 'center', 'bold' => true],
            'box_yellow' => $b + ['fill' => 'FFEB9C', 'color' => '7A4A00', 'align' => 'center', 'bold' => true],
            'box_red' => $b + ['fill' => 'FFC7CE', 'color' => '9C0006', 'align' => 'center', 'bold' => true],
            'box_none' => $b + ['fill' => 'F2F2F2', 'color' => '808080', 'align' => 'center'],
            'arrow' => ['align' => 'center', 'valign' => 'center', 'wrap' => true, 'bold' => true, 'size' => 9, 'color' => '374151'],
            'block_head' => ['bold' => true, 'size' => 11, 'fill' => 'DBEAFE', 'border' => true, 'wrap' => true, 'valign' => 'center'],
            'resume' => $b + ['valign' => 'top'],
            'green_text' => $b + ['valign' => 'top', 'fill' => 'C6EFCE'],
            'yellow_text' => $b + ['valign' => 'top', 'fill' => 'FFEB9C'],
            'red_text' => $b + ['valign' => 'top', 'fill' => 'FFC7CE'],
        ];
    }

    // ================================================================ export tabel tracking (banyak serial)
    public function tracking(array $rows, string $title): array
    {
        $positions = $this->trace->positions();
        $cells = [[1, 1, $title, 'title'], [2, 1, 'Warna kotak: HIJAU = lewat 1x & nilai dalam batas · KUNING = diulang di log yang sama (hasil akhir OK) · MERAH = nilai NG lolos tanpa diulang · abu = tidak ada data', 'note']];
        $heads = array_merge(['No', 'Tanggal QR', 'DC code', 'Serial Number', 'Shift', 'Masuk', 'Log Mesin'],
            array_map(fn ($p) => "{$p['name']}\nkode {$p['base']}-".($p['base'] + 3), $positions), ['Status', "Selisih timbangan log 3\n(W1, W2, W2 − W1)", 'Resume (hasil analisa sistem)']);
        foreach ($heads as $j => $h) {
            $cells[] = [3, $j + 1, $h, 'head'];
        }
        $merges = [];
        $heights = ['3' => 32];
        $r = 4;
        $nPos = count($positions);
        $statusCol = 8 + $nPos;
        foreach ($rows as $i => $row) {
            $a = $row['analysis'] ?? null;
            for ($ln = 0; $ln < 4; $ln++) {
                if ($ln === 0) {
                    array_push($cells, [$r, 1, $i + 1, 'cell_c'], [$r, 2, date('d-m-Y', strtotime($row['date'])), 'cell_c'], [$r, 3, $row['dc_code'], 'cell_c'],
                        [$r, 4, $row['serial'], 'cell_b'], [$r, 5, $row['shift'] ? "Shift {$row['shift']}" : '-', 'cell_c'],
                        [$r, 6, $row['first_at'] ? substr($row['first_at'], 11, 8) : '-', 'cell_c'],
                        [$r, $statusCol, self::VERDICT[$row['overall']] ?? '-', $row['overall'] ?? 'none'],
                        [$r, $statusCol + 1, ($row['weight'] ?? '') ?: '-', 'resume'],
                        [$r, $statusCol + 2, $row['resume'] ?? '', 'resume']);
                }
                $cells[] = [$r + $ln, 7, self::LOGS[$ln], 'label'];
                foreach ($positions as $k => $p) {
                    $code = $p['base'] + $ln;
                    $c = $a['codes'][$code] ?? null;
                    $cells[] = [$r + $ln, 8 + $k, $c ? $this->cellText($c) : '', $c && $c['n'] ? $c['quality'] : 'none'];
                }
            }
            foreach ([1, 2, 3, 4, 5, 6, $statusCol, $statusCol + 1, $statusCol + 2] as $col) {
                $merges[] = [$r, $col, $r + 3, $col];
            }
            // tinggi baris: resume (merge 4 baris) & isi kotak jam
            $need = max(self::lines($row['resume'] ?? '', 95), self::lines($row['weight'] ?? '', 30)) * 12.5 / 4;
            for ($ln = 0; $ln < 4; $ln++) {
                $cellLines = 1;
                foreach ($positions as $p) {
                    $cc = $a['codes'][$p['base'] + $ln] ?? null;
                    $cellLines = max($cellLines, $cc && $cc['n'] ? substr_count($this->cellText($cc), "\n") + 1 : 0);
                }
                $heights[(string) ($r + $ln)] = max(16, (int) ceil(max($need, $cellLines * 13)));
            }
            $r += 4;
        }

        return [
            'title' => 'Tracking', 'freeze' => 'H4', 'landscape' => true,
            'widths' => array_merge([5, 11, 8, 10, 8, 9, 17], array_fill(0, $nPos, 20), [10, 30, 70]),
            'cells' => $cells, 'merges' => $merges, 'heights' => $heights,
        ];
    }

    /** Teks 1 kotak kode: jam per cycle (+ nilai & OK/NG bila ada). */
    private function cellText(array $c): string
    {
        if (! $c['n']) {
            return '';
        }
        $lines = array_map(function ($e) {
            $t = $e['clock_ok'] ? $e['time'] : $e['at'].' (jam salah)';
            if ($e['value'] !== null) {
                $t .= ' = '.$this->num($e['value']).($e['judgement'] ? " {$e['judgement']}" : '');
            }

            return $t;
        }, $c['events']);
        if ($c['n'] > 1) {
            $lines[] = "{$c['n']}x · jeda ".TraceAnalyzer::dur($c['total_gap']);
            if (in_array($c['code'], TraceAnalyzer::WEIGHT_FINAL, true)) {
                $vals = array_values(array_filter(array_column($c['events'], 'value'), fn ($v) => $v !== null));
                for ($i = 1; $i < count($vals); $i++) {
                    $d = $vals[$i] - $vals[$i - 1];
                    $lines[] = 'selisih c'.($i + 1).'−c'.$i.' = '.($d > 0 ? '+' : ($d < 0 ? '−' : '')).$this->num(abs($d));
                }
            }
        }

        return implode("\n", $lines);
    }

    // ================================================================ blok alur per serial (kotak + panah + matriks + resume)
    /**
     * @param  array  $a  hasil TraceAnalyzer::analyze (+ dc_codes, shift)
     * @return array{0: array, 1: array, 2: int, 3: array} [cells, merges, baris berikutnya, tinggi baris]
     */
    public function flowBlock(int $r, string $headText, ?array $a, string $resume): array
    {
        $positions = $this->trace->positions();
        $lastCol = 1 + 2 * count($positions) - 1;
        $cells = [[$r, 1, $headText, 'block_head']];
        $merges = [[$r, 1, $r, $lastCol]];
        $heights = [(string) $r => max(18, self::lines($headText, 150) * 14)];
        $r++;
        if (! $a || empty($a['found'])) {
            $cells[] = [$r, 1, $resume ?: 'Serial tidak ditemukan di database.', 'resume'];
            $merges[] = [$r, 1, $r, $lastCol];
            $heights[(string) $r] = max(18, self::lines($resume, 150) * 13);

            return [$cells, $merges, $r + 2, $heights];
        }
        // baris kotak pos + panah selisih antar pos
        $cells[] = [$r, 1, 'Alur pos', 'label'];
        $heights[(string) $r] = 62;
        $steps = collect($a['between']['steps'])->keyBy('to');
        foreach ($positions as $k => $p) {
            $pa = $a['positions'][$p['key']];
            $col = 2 + 2 * $k;
            $txt = $p['name']."\n".($pa['n_events']
                ? substr($pa['first'], 11, 8).($pa['last'] !== $pa['first'] ? ' – '.substr($pa['last'], 11, 8) : '')
                    ."\n".count($pa['cycles']).' cycle · di pos '.TraceAnalyzer::dur($pa['dwell'])."\n".(self::VERDICT[$pa['quality']] ?? '')
                : "tidak ada data\n".$this->missingShort($a, $p['key']));
            $cells[] = [$r, $col, $txt, 'box_'.($pa['n_events'] ? $pa['quality'] : 'none')];
            if ($k > 0) {
                $s = $steps->get($p['key']);
                $cells[] = [$r, $col - 1, $s ? '→'."\n".TraceAnalyzer::dur($s['gap']) : '→', 'arrow'];
            }
        }
        $r++;
        // matriks 4 log x pos (sejajar kotak)
        for ($ln = 0; $ln < 4; $ln++) {
            $cells[] = [$r, 1, self::LOGS[$ln], 'label'];
            $maxLines = 2;
            foreach ($positions as $p) {
                $cc = $a['codes'][$p['base'] + $ln] ?? null;
                $maxLines = max($maxLines, 1 + ($cc && $cc['n'] ? substr_count($this->cellText($cc), "\n") + 1 : 0));
            }
            $heights[(string) $r] = $maxLines * 13;
            foreach ($positions as $k => $p) {
                $c = $a['codes'][$p['base'] + $ln] ?? null;
                $cells[] = [$r, 2 + 2 * $k, $c && $c['n'] ? "kode {$c['code']}\n".$this->cellText($c) : 'kode '.($p['base'] + $ln)."\n-", $c && $c['n'] ? $c['quality'] : 'none'];
            }
            $r++;
        }
        $cells[] = [$r, 1, 'Resume', 'label'];
        $cells[] = [$r, 2, $resume, 'resume'];
        $merges[] = [$r, 2, $r, $lastCol];
        $heights[(string) $r] = max(18, self::lines($resume, 165) * 13);

        return [$cells, $merges, $r + 2, $heights];
    }

    private function missingShort(array $a, string $posKey): string
    {
        foreach ($a['codes'] as $c) {
            if ($c['pos_key'] === $posKey && ! $c['n'] && $c['explain']) {
                return Str::limit($c['explain'], 60);
            }
        }

        return '';
    }

    public function flowSheet(array $blocks, string $title = 'Alur per Serial'): array
    {
        $n = count($this->trace->positions());
        $cells = [[1, 1, 'Alur tracking per serial (kotak pos + panah selisih antar pos + matriks log)', 'title']];
        $merges = [];
        $heights = [];
        $r = 3;
        foreach ($blocks as $b) {
            [$c, $m, $r, $h] = $this->flowBlock($r, $b['head'], $b['analysis'], $b['resume']);
            array_push($cells, ...$c);
            array_push($merges, ...$m);
            $heights += $h;
        }
        $widths = [17];
        for ($k = 0; $k < $n; $k++) {
            if ($k) {
                $widths[] = 12;
            }
            $widths[] = 24;
        }

        return ['title' => $title, 'widths' => $widths, 'cells' => $cells, 'merges' => $merges, 'heights' => $heights, 'landscape' => true];
    }

    /** Sheet keterangan kode, warna, aturan screening & status mesin. */
    public function legendSheet(): array
    {
        $cells = [[1, 1, 'Kode standar tracing Comp Assy Line 1', 'title'],
            [3, 1, 'Kode', 'head'], [3, 2, 'Pos', 'head'], [3, 3, 'Log mesin', 'head'], [3, 4, 'Screening OK/NG', 'head'], [3, 5, 'Status log di mesin', 'head']];
        $r = 4;
        foreach ($this->trace->stations() as $s) {
            array_push($cells, [$r, 1, (int) $s->code, 'cell_c'], [$r, 2, $s->pos_name, 'cell'], [$r, 3, $s->log_label, 'cell'],
                [$r, 4, $s->screening ?? '-', 'cell'], [$r, 5, ($s->availability ?? 'aktif') === 'aktif' ? 'aktif' : "{$s->availability}: {$s->availability_note}", 'cell']);
            $r++;
        }
        $r++;
        $cells[] = [$r++, 1, 'Arti warna kotak', 'subtitle'];
        foreach ([['green', 'HIJAU', 'Lewat 1x tanpa pengulangan, nilai (bila ada) dalam batas UPPER/LOWER.'],
            ['yellow', 'KUNING', 'Diulang di log yang sama dan hasil terakhir OK — termasuk nilai NG (out of range) yang diulang sampai OK.'],
            ['red', 'MERAH', 'Hasil terakhir di log itu NG (out of range) dan tidak diulang lagi — barang lolos padahal NG.'],
            ['none', 'ABU', 'Tidak ada catatan (log tidak ada / tidak lewat / tanpa serial).']] as [$st, $name, $txt]) {
            array_push($cells, [$r, 1, $name, $st], [$r, 2, $txt, 'cell']);
            $r++;
        }

        return ['title' => 'Kode & Warna', 'widths' => [10, 18, 20, 60, 70], 'cells' => $cells, 'merges' => []];
    }

    // ================================================================ render
    /** Simpan spec ke storage, render dengan Python, kembalikan path absolut file xlsx. */
    public function render(array $sheets, string $fileName): string
    {
        @set_time_limit(0);
        $id = Str::random(10);
        $specRel = "trace/export/{$id}.json";
        $outRel = "trace/export/{$id}_{$fileName}";
        Storage::disk('local')->put($specRel, json_encode(['styles' => self::styles(), 'sheets' => $sheets], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
        try {
            $this->analyzer->assertOk($this->analyzer->run(['xlsx-render', '--spec', Storage::disk('local')->path($specRel),
                '--out', Storage::disk('local')->path($outRel)], null, 900), 'Membuat Excel');
        } finally {
            Storage::disk('local')->delete($specRel);
        }

        return Storage::disk('local')->path($outRel);
    }

    /** Perkiraan jumlah baris teks ter-wrap (Excel tidak auto-tinggi untuk sel merge). */
    public static function lines(?string $txt, int $charsPerLine): int
    {
        $n = 0;
        foreach (explode("\n", (string) $txt) as $ln) {
            $n += max(1, (int) ceil(mb_strlen($ln) / max(10, $charsPerLine)));
        }

        return $n;
    }

    private function num(?float $v): string
    {
        return $v === null ? '-' : (floor($v) == $v ? (string) (int) $v : number_format($v, 2, ',', ''));
    }
}
