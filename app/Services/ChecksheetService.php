<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Checksheet masalah harian (input manual) -> resume otomatis per baris dari data tracing.
 *
 * Mencari serial: checksheet ditulis per tanggal + shift (Pagi = 1, Malam = 2). Shift Malam tanggal X bisa berarti
 * malam X-1 -> X (scan dini hari tanggal X) atau malam X -> X+1, jadi kandidat dicari di tanggal produksi X-1 dan X,
 * diutamakan shift yang sama, lalu jumlah catatan terbanyak. Kandidat lain disebut di resume.
 */
class ChecksheetService
{
    public const POS_OPTIONS = ['W1' => 'Weight 1', 'W2' => 'Weight 2', 'CBT' => 'Camera BT', 'PRV' => 'PRV', 'EW' => 'Empty Weight', 'LAIN' => 'Lainnya (di luar 5 pos)'];

    public function __construct(private TraceService $trace) {}

    /** @return array{date: ?string, alternatives: array, how: string} */
    public function locate(string $serial, string $sheetDate, ?int $shift): array
    {
        $serial = TraceService::normSerial($serial);
        if ($serial === '') {
            return ['date' => null, 'alternatives' => [], 'how' => 'serial kosong'];
        }
        $prev = date('Y-m-d', strtotime("$sheetDate -1 day"));
        $cands = DB::table('trace_events')->where('serial', $serial)->where('clock_ok', 1)
            ->where(fn ($w) => $w->whereBetween('prod_date', [$prev, $sheetDate])->orWhereBetween('scanned_at', ["$sheetDate 00:00:00", "$sheetDate 23:59:59"]))
            ->selectRaw('part_date, shift, COUNT(*) AS n, MIN(scanned_at) AS first_at')
            ->groupBy('part_date', 'shift')->get();
        $how = 'tanggal & shift checksheet';
        if ($cands->isEmpty()) {
            // cadangan: tanggal QR 7 hari ke belakang s.d. 1 hari ke depan
            $cands = DB::table('trace_events')->where('serial', $serial)
                ->whereBetween('part_date', [date('Y-m-d', strtotime("$sheetDate -7 day")), date('Y-m-d', strtotime("$sheetDate +1 day"))])
                ->selectRaw('part_date, shift, COUNT(*) AS n, MIN(scanned_at) AS first_at')->groupBy('part_date', 'shift')->get();
            $how = 'tanggal QR terdekat (tidak ada scan di tanggal/shift checksheet)';
        }
        if ($cands->isEmpty()) {
            return ['date' => null, 'alternatives' => [], 'how' => 'tidak ditemukan'];
        }
        $byDate = $cands->groupBy('part_date')->map(fn ($g, $d) => [
            'date' => $d, 'n' => $g->sum('n'), 'first_at' => $g->min('first_at'),
            'shift_match' => $shift ? $g->contains(fn ($x) => (int) $x->shift === $shift) : true,
        ])->values();
        $best = $byDate->sortByDesc(fn ($c) => [$c['shift_match'] ? 1 : 0, $c['n']])->first();
        if ($shift && ! $best['shift_match']) {
            $how .= " (tidak ada di shift {$shift}, dipakai shift lain)";
        }

        return ['date' => $best['date'], 'how' => $how,
            'alternatives' => $byDate->where('date', '!=', $best['date'])->pluck('date')->values()->all()];
    }

    /** Resume 1 baris checksheet. */
    public function resumeItem(object $item, object $sheet): array
    {
        $serial = TraceService::normSerial((string) $item->serial);
        $loc = $this->locate($serial, $sheet->sheet_date, $sheet->shift ? (int) $sheet->shift : null);
        $posName = self::POS_OPTIONS[$item->pos_key] ?? ($item->pos_key ?: '-');
        if ($item->pos_key === 'LAIN' && $item->pos_text) {
            $posName = $item->pos_text;
        }
        if (! $loc['date']) {
            $txt = "Serial {$serial} tidak ditemukan di data log mesin sekitar tanggal ".date('d-m-Y', strtotime($sheet->sheet_date))
                .'. Pastikan log tanggal tersebut sudah diupload / serial diketik benar.';

            return ['state' => 'not_found', 'date' => null, 'text' => $txt, 'analysis' => null, 'lines' => [$txt]];
        }
        $a = $this->trace->analyzeMany([['date' => $loc['date'], 'serial' => $serial]])["{$loc['date']}|{$serial}"];
        $lines = [];
        $first = $a['between']['first'];
        $lines[] = "Serial {$serial} · tanggal QR ".date('d-m-Y', strtotime($loc['date']))
            .($a['dc_codes'] ? ' · DC '.implode('/', $a['dc_codes']) : '').' · Shift '.($a['shift'] ?? '-')
            .($first ? ' · scan '.date('d-m-Y H:i:s', strtotime($first)).' s.d. '.substr($a['between']['last'], 11, 8) : '')
            ." (dicari dari {$loc['how']})."
            .($loc['alternatives'] ? ' Serial yang sama juga ada di tanggal QR '.implode(', ', array_map(fn ($d) => date('d-m-Y', strtotime($d)), $loc['alternatives'])).'.' : '');

        // hubungkan dengan pos yang dilaporkan di checksheet
        if (isset($a['positions'][$item->pos_key])) {
            $pa = $a['positions'][$item->pos_key];
            if ($pa['n_events']) {
                $lines[] = "Pos yang dilaporkan ({$pa['name']}): {$pa['summary']}";
                foreach ($pa['measures'] as $m) {
                    if ($m['judgement']) {
                        $lines[] = "Nilai {$m['label']} kode {$m['code']} cycle {$m['cycle']} jam {$m['time']} = ".$this->num($m['value'])
                            .' (batas '.$this->num($m['lower']).'–'.$this->num($m['upper']).") → {$m['judgement']}.";
                    }
                }
                $judged = array_filter($pa['measures'], fn ($m) => $m['judgement'] !== null);
                if ($judged && ! array_filter($judged, fn ($m) => $m['judgement'] === 'NG')) {
                    $saysNg = (bool) preg_match('/\bng\b|weight|berat|timbang/i', (string) $item->masalah);
                    $lines[] = $saysNg
                        ? "PERHATIAN: checksheet menulis \"{$item->masalah}\", tetapi log mesin {$pa['name']} hanya punya "
                            .count($pa['cycles']).' cycle dengan nilai OK — kejadian NG-nya TIDAK tercatat di log mesin '
                            .'(log Complete kemungkinan hanya mencatat hasil yang lolos; log timbang akhir tanpa serial tidak bisa dicocokkan).'
                        : "Catatan: di log mesin {$pa['name']} tidak ada nilai NG terukur untuk serial ini.";
                }
            } else {
                $why = collect($a['codes'])->where('pos_key', $item->pos_key)->pluck('explain')->unique()->first();
                $lines[] = "Pos yang dilaporkan ({$pa['name']}): serial TIDAK tercatat di pos ini. {$why}";
            }
            // pos sebelumnya yang terlewat (indikasi proses skip)
            $order = $pa['order'];
            $later = collect($a['positions'])->filter(fn ($p) => $p['order'] >= $order && $p['n_events'])->isNotEmpty();
            $skipped = collect($a['positions'])->filter(fn ($p) => $p['order'] < $order && ! $p['n_events']
                && collect($a['codes'])->where('pos_key', $p['key'])->contains(fn ($c) => $c['state'] === 'tidak_lewat'));
            if ($later && $skipped->isNotEmpty()) {
                $lines[] = 'Sebelum '.$pa['name'].', serial tidak tercatat di '.$skipped->pluck('name')->implode(', ')
                    .' padahal log-nya ada → indikasi proses dilewati (skip).';
            }
        } elseif ($item->pos_key === 'LAIN') {
            $lines[] = "Pos \"{$posName}\" di luar 5 pos tracing — resume memakai data Weight 1, Weight 2, Camera BT, PRV, Empty Weight.";
        }
        array_push($lines, ...$a['overall']['lines']);

        return ['state' => $a['overall']['quality'], 'date' => $loc['date'], 'text' => implode("\n", $lines), 'analysis' => $a, 'lines' => $lines];
    }

    private function num(?float $v): string
    {
        return $v === null ? '-' : (floor($v) == $v ? (string) (int) $v : number_format($v, 2, ',', ''));
    }
}
