<?php

namespace App\Services;

class CameraExcelReport
{
    public function sheets(array $data): array
    {
        $scope = match ($data['scope']) {
            'shift1' => 'Shift 1 (07:30–20:00)',
            'shift2' => 'Shift 2 (20:00–07:30)',
            default => 'Harian (2 shift, 07:30–07:30)',
        };
        $line = isset($data['line']) ? "Line {$data['line']}" : 'Line belum ditentukan';
        $period = "{$line}  ·  Produksi {$data['date']}  ·  {$scope}  ·  PROG {$data['program']}";
        $head = ['Waktu', 'Shift', 'No. rekaman', 'SET', 'FRONT', 'REAR', 'Hasil akhir', 'Keterangan'];
        $columns = array_combine($data['registers'], range(count($head) + 1, count($head) + count($data['registers'])));
        $records = $problems = $tracking = $hourly = $shifts = [];
        $withoutRace = 0;
        $timestamps = [];
        foreach ($data['rows'] as $i => $row) {
            $part = $data['parts'][$i];
            $clock = explode(' ', $row[0])[1];
            $timestamps[] = strtotime($row[0].' UTC');
            $time = str_pad($clock, 8, '0', STR_PAD_LEFT);
            $shift = $time >= '07:30:00' && $time < '20:00:00' ? 1 : 2;
            $result = $part['result'] ?? null;
            $set = $part['set'] ?? null;
            $skipRace = (int) ($set > 1);
            $withoutRace += $skipRace;
            $hour = explode(' ', $row[0])[0].' '.substr($time, 0, 2).':00';
            $hourly[$hour] ??= ['OK*' => 0, 'NG' => 0, 'Part' => 0, 'SET 2–4' => 0];
            $shifts[$shift] ??= ['Part' => 0, 'OK' => 0, 'OK*' => 0, 'NG' => 0, 'SET 2–4' => 0];
            $hourly[$hour]['Part']++;
            $hourly[$hour]['SET 2–4'] += $skipRace;
            $shifts[$shift]['Part']++;
            $shifts[$shift]['SET 2–4'] += $skipRace;
            if ($result) {
                $shifts[$shift][$result]++;
                if ($result !== 'OK') {
                    $hourly[$hour][$result]++;
                    $problems[] = [$i + 1, $row[0], $shift, $set, $result, $part['reason'] ?? null];
                }
            }
            if ($result === 'NG') {
                $tracking[] = [$i + 1, $row[0], $set, $part['reason'] ?? null, ...array_slice($row, 1)];
            }
            $records[] = [$row[0], $shift, $i + 1, $set, $part['front'] ?? null, $part['rear'] ?? null,
                $result, $part['reason'] ?? null, ...array_slice($row, 1)];
        }

        $stats = $scorecard = $charts = $tools = $chartCells = [];
        $chartColumn = 6;
        foreach ($data['charts'] as $chart) {
            $code = $chart['register'];
            if (!isset($columns[$code])) {
                continue;
            }
            $column = $columns[$code];
            $values = array_column($records, $column - 1);
            // Grafik monitoring menganggap 0 pada register pengukuran sebagai data tidak tersedia.
            $values = array_filter($values, fn ($value) => $value !== null && $value != 0);
            $count = count($values);
            if (!$count) {
                continue;
            }
            $mean = array_sum($values) / $count;
            $sigma = sqrt(array_sum(array_map(fn ($value) => ($value - $mean) ** 2, $values)) / $count);
            $title = $chart['title'].' · '.$chart['metric'];
            if ($chart['group'] !== 'Ukuran') {
                $measurements = [];
                foreach ($this->chartPoints($values) as $index => $value) {
                    $measurements[] = [$timestamps[$index], $value];
                }
                $hours = [];
                foreach ($values as $index => $value) {
                    $stamp = $timestamps[$index];
                    $hour = intdiv($stamp, 3600);
                    $hours[$hour] ??= [0, 0, 0];
                    $hours[$hour][0] += $stamp;
                    $hours[$hour][1] += $value;
                    $hours[$hour][2]++;
                }
                $averages = array_map(fn ($hour) => [$hour[0] / $hour[2], $hour[1] / $hour[2]], $hours);
                $series = [];
                $start = $measurements[0][0];
                $end = max($start + 1, $measurements[array_key_last($measurements)][0]);
                $minimum = min($values);
                $maximum = max($values);
                foreach ([
                    'Tiap rekaman' => $measurements,
                    'Rata-rata per jam' => array_values($averages),
                    'Min terukur' => [[$start, $minimum], [$end, $minimum]],
                    'Maks terukur' => [[$start, $maximum], [$end, $maximum]],
                ] as $label => $points) {
                    $chartCells[] = [1, $chartColumn, 'Waktu kamera'];
                    $chartCells[] = [1, $chartColumn + 1, $label." ({$code})"];
                    foreach ($points as $i => [$time, $value]) {
                        $chartCells[] = [$i + 2, $chartColumn, 25569 + $time / 86400];
                        $chartCells[] = [$i + 2, $chartColumn + 1, $value];
                    }
                    $series[] = ['title' => $label, 'x' => $chartColumn, 'y' => $chartColumn + 1,
                        'lastRow' => count($points) + 1, 'line' => $label !== 'Tiap rekaman',
                        'limit' => str_ends_with($label, 'terukur')];
                    $chartColumn += 2;
                }
                $charts[$chart['group']][] = ['title' => $title, 'sheet' => '_grafik',
                    'scatter' => $series, 'unit' => $chart['group'] === 'AI' ? '%' : 'px',
                    'rangeLabel' => "Min terukur: {$minimum}   ·   Maks terukur: {$maximum}"];
            }
            $scorecard[] = [$chart['title'], $chart['metric'], $code, $count, round($mean, 3),
                min($values), max($values), round(max($values) - min($values), 3), round($sigma, 3)];
            $stats[] = [$chart['group'], $chart['title'], $chart['metric'], $code, $count, round($mean, 3),
                round($sigma, 3), min($values), max($values), round($mean - 3 * $sigma, 3), round($mean + 3 * $sigma, 3)];
            $tools[] = [$chart['title'], $chart['metric'], $code, $column,
                $columns[$chart['pass'] ?? ''] ?? null, $columns[$chart['fail'] ?? ''] ?? null];
        }

        $summary = $this->summary($period, $data['totals'], $withoutRace, $shifts);
        $hourRows = [];
        foreach ($hourly as $hour => $counts) {
            $hourRows[] = [$hour, $counts['OK*'], $counts['NG'], $counts['Part'], round(100 * $counts['SET 2–4'] / $counts['Part'], 2)];
        }
        $summary['charts'] = [
            ['title' => 'Part OK* dan NG per jam', 'sheet' => '_grafik', 'columns' => [2, 3], 'anchor' => 'A13', 'lastRow' => count($hourRows) + 1],
            ['title' => 'Part tanpa cek race (%)', 'sheet' => '_grafik', 'columns' => [5], 'anchor' => 'L13', 'lastRow' => count($hourRows) + 1],
        ];
        $sheets = [$summary, $this->table('Rapor Tool', 'RAPOR TOOL KAMERA', $period,
            ['Tool', 'Yang dicek', 'Register', 'Jumlah rekaman', 'Rata-rata', 'Min', 'Maks', 'Rentang (maks − min)', 'Simpangan baku'],
            $scorecard, [28, 24, 13, 18, 15, 13, 13, 24, 18])];
        foreach (['Posisi' => 'GRAFIK POSISI PART DAN JIG', 'AI' => 'GRAFIK NILAI AI'] as $group => $title) {
            $sheet = $this->banner('Grafik '.$group, $title, $period, 24);
            $sheet['cells'][] = [3, 1, empty($charts[$group]) ? 'Tidak ada pengukuran pada periode ini.' : 'Titik biru: tiap rekaman. Biru tua: rata-rata per jam. Merah: min dan maks terukur, bukan batas inspeksi.', 'note'];
            $sheet['merges'][] = [3, 1, 3, 24];
            $sheet['charts'] = $charts[$group] ?? [];
            foreach ($sheet['charts'] as $i => &$chart) {
                $row = 5 + intdiv($i, 2) * 22;
                $column = $i % 2 ? 13 : 1;
                $sheet['cells'][] = [$row, $column, $chart['title'], 'block_head'];
                $sheet['merges'][] = [$row, $column, $row, $column + 11];
                $sheet['cells'][] = [$row + 1, $column, $chart['rangeLabel'], 'note'];
                $sheet['merges'][] = [$row + 1, $column, $row + 1, $column + 11];
                $chart['anchor'] = ($column === 1 ? 'A' : 'M').($row + 2);
            }
            unset($chart);
            $sheets[] = $sheet;
        }
        $sheets[] = $this->table('Tracking NG', 'TRACKING PART NG PER TOOL', $period,
            ['No. rekaman', 'Waktu', 'SET', 'Keterangan', ...$data['registers']], $tracking, [15, 24, 10, 44], 'E5');
        $sheets[] = $this->partTracking($period, $tools, $records, $tracking[0][0] ?? null);
        $sheets[] = $this->table('Part Bermasalah', 'PART BERMASALAH', $period,
            ['No. rekaman', 'Waktu', 'Shift', 'SET', 'Hasil akhir', 'Keterangan', 'Hasil cek fisik', 'Catatan'],
            $problems, [15, 24, 10, 10, 16, 46, 24, 28], 'A5', [7, 8]);
        $sheets[] = $this->table('Detail Teknis', 'DETAIL TEKNIS', $period,
            ['Kelompok', 'Tool', 'Metrik', 'Register', 'n', 'Rata-rata', 'σ', 'Min', 'Maks', 'LCL', 'UCL'],
            $stats, [16, 26, 22, 13, 9, 13, 13, 13, 13, 13, 13]);
        $sheets[] = $this->table('Data', null, $period, [...$head, ...$data['registers']],
            $records, [24, 10, 15, 10, 10, 10, 15, 44], 'I2');
        $sheets[] = $this->table('Cara Baca', 'CARA BACA LAPORAN', $period, ['Istilah', 'Artinya'], [
            ['Ringkasan', 'Total dan hasil mengikuti ringkasan kamera. Counter dapat tersedia tanpa waktu kejadian per part.'],
            ['Tracking 1 Part', 'Ketik No. rekaman dari sheet Data pada sel kuning untuk melihat nilai tool.'],
            ['Hasil kosong', 'CSV belum mengonfirmasi hasil akhir rekaman tersebut.'],
            ['SET 2–4', 'Rekaman teridentifikasi melalui jalur tanpa verifikasi race.'],
            ['LCL dan UCL', 'Rata-rata periode ± 3σ. Batas statistik ini bukan threshold inspeksi.'],
            ['Grafik Posisi dan AI', 'Grafik dibatasi hingga 300 titik per register. Semua nilai tetap tersedia di sheet Data.'],
            ['Nilai nol', 'Sesuai aturan monitoring, nol pada register pengukuran dianggap tidak tersedia untuk grafik dan statistik. Nilai asli tetap ada di sheet Data.'],
            ['Part Bermasalah', 'Kolom kuning diisi setelah pengecekan fisik.'],
        ], [26, 104]);
        $chartData = $this->table('_grafik', null, $period, ['Jam', 'OK*', 'NG', 'Part', 'SET 2–4 (%)'], $hourRows);
        $chartData['cells'] = array_merge($chartData['cells'], $chartCells);
        $sheets[] = $chartData + ['hidden' => true];
        return $sheets;
    }

    private function chartPoints(array $values): array
    {
        if (count($values) <= 300) {
            return $values;
        }
        $first = array_key_first($values);
        $last = array_key_last($values);
        $points = [$first => $values[$first], $last => $values[$last]];
        unset($values[$first], $values[$last]);
        foreach (array_chunk($values, (int) ceil(count($values) / 149), true) as $bucket) {
            $min = array_search(min($bucket), $bucket, true);
            $max = array_search(max($bucket), $bucket, true);
            $points[$min] = $bucket[$min];
            $points[$max] = $bucket[$max];
        }
        ksort($points);
        return $points;
    }

    private function summary(string $period, array $totals, int $withoutRace, array $shifts): array
    {
        $sheet = $this->banner('Ringkasan', 'LAPORAN KAMERA THRUST BEARING', $period, 22);
        $sheet['widths'] = array_fill(0, 22, 9);
        $sheet['cells'][] = [5, 1, 'Hasil teramati pada periode terpilih', 'block_head'];
        $sheet['merges'][] = [5, 1, 5, 22];
        $counterTotal = $totals['log5Total'] ?? 0;
        $yield = $totals['good'] !== null && $counterTotal > 0
            ? number_format(100 * $totals['good'] / $counterTotal, 2, ',', '.').'%' : '–';
        foreach ([
            ['Part diperiksa', $totals['total']], ['Part OK (termasuk OK*)', $yield],
            ['NG', $totals['ng']], ['OK*', $totals['okstar']], ['Tanpa cek race (SET 2–4)', $withoutRace],
        ] as $i => [$label, $value]) {
            $col = 1 + 4 * $i;
            foreach ([[8, $label, 'head'], [9, $value ?? '–', 'cell_b']] as [$row, $text, $style]) {
                $sheet['cells'][] = [$row, $col, $text, $style];
                $sheet['merges'][] = [$row, $col, $row, $col + 3];
            }
        }
        $sheet['heights'][8] = 26;
        $sheet['heights'][9] = 24;
        $sheet['cells'][] = [32, 1, 'Perbandingan shift · hasil dengan waktu rekaman', 'block_head'];
        $sheet['merges'][] = [32, 1, 32, 22];
        foreach (['Shift', 'Rekaman', 'OK', 'OK*', 'NG', 'SET 2–4'] as $i => $label) {
            $sheet['cells'][] = [33, $i + 1, $label, 'head'];
        }
        foreach ([1, 2] as $shift) {
            foreach (['Shift '.$shift, ...array_values($shifts[$shift] ?? array_fill(0, 5, 0))] as $i => $value) {
                $sheet['cells'][] = [33 + $shift, $i + 1, $value, 'cell_c'];
            }
        }
        return $sheet;
    }

    private function partTracking(string $period, array $tools, array $records, ?int $record): array
    {
        $sheet = $this->table('Tracking 1 Part', 'TRACKING 1 PART', $period,
            ['Tool', 'Metrik', 'Register', 'Nilai', 'Hasil'], [], [32, 25, 15, 18, 22]);
        $hasReading = fn ($row) => array_filter(array_slice($row, 8), fn ($value) => $value !== null && $value != 0);
        if (!$record || !$hasReading($records[$record - 1])) {
            $record = 1;
            foreach ($records as $index => $row) {
                if ($hasReading($row)) {
                    $record = $index + 1;
                    break;
                }
            }
        }
        $sheet['cells'][] = [3, 1, 'No. rekaman (isi sel kuning)', 'label'];
        $sheet['cells'][] = [3, 2, $record, 'yellow'];
        $last = count($records) + 1;
        $selected = $records[$record - 1];
        $lookup = fn ($col) => 'INDEX(Data!$A$2:$DD$'.$last.',MATCH($B$3,Data!$C$2:$C$'.$last.',0),'.$col.')';
        foreach ($tools as $i => [$tool, $metric, $code, $column, $pass, $fail]) {
            $row = $i + 5;
            array_push($sheet['cells'], [$row, 1, $tool, 'cell'], [$row, 2, $metric, 'cell'], [$row, 3, $code, 'cell']);
            $value = $lookup($column);
            $raw = $selected[$column - 1] ?? null;
            $missing = $raw === null || $raw == 0;
            $sheet['formulas'][] = [$row, 4, '=IFERROR(IF('.$value.'=0,"—",'.$value.'),"—")', $missing ? '—' : $raw];
            $verdict = '"Tidak tersedia"';
            $initial = $missing ? 'Tidak terekam' : 'Tidak tersedia';
            if ($pass && $fail) {
                $verdict = 'IF('.$lookup($fail).'=1,"NG",IF('.$lookup($pass).'=1,"OK","Tidak tersedia"))';
                if (!$missing) {
                    $initial = ($selected[$fail - 1] == 1) ? 'NG' : (($selected[$pass - 1] == 1) ? 'OK' : $initial);
                }
            }
            $sheet['formulas'][] = [$row, 5, '=IFERROR(IF(D'.$row.'="—","Tidak terekam",'.$verdict.'),"Tidak terekam")', $initial];
        }
        return $sheet;
    }

    private function banner(string $name, string $title, string $period, int $width): array
    {
        return ['title' => $name, 'cells' => [[1, 1, $title, 'head'], [2, 1, $period, 'block_head']],
            'merges' => [[1, 1, 1, $width], [2, 1, 2, $width]], 'heights' => [1 => 27, 2 => 24],
            'literalStrings' => true, 'hideGrid' => true];
    }

    private function table(string $name, ?string $title, string $period, array $head, array $rows, array $widths = [],
        ?string $freeze = null, array $editable = []): array
    {
        $sheet = $title ? $this->banner($name, $title, $period, count($head)) : ['title' => $name, 'cells' => [], 'literalStrings' => true];
        $first = $title ? 4 : 1;
        foreach ($head as $i => $label) {
            $sheet['cells'][] = [$first, $i + 1, $label, 'head'];
        }
        foreach ($rows as $i => $row) {
            foreach ($row as $j => $value) {
                $style = in_array($j + 1, $editable, true) ? 'yellow' : match ($value) {
                    'OK' => 'green', 'OK*' => 'yellow', 'NG' => 'red', default => $title ? 'cell' : null,
                };
                $sheet['cells'][] = [$first + 1 + $i, $j + 1, $value, $style];
            }
        }
        return $sheet + ['widths' => $widths, 'freeze' => $freeze ?? 'A'.($first + 1)];
    }
}
