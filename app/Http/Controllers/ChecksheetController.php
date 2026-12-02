<?php

namespace App\Http\Controllers;

use App\Services\ChecksheetService;
use App\Services\TraceExcel;
use App\Services\TraceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Checksheet masalah Comp Assy Line 1 (format kertas: NO, POS, PART NO, MODEL, SERIAL NUMBER, Qty, MASALAH, ACTION, Status)
 * + kolom resume hasil analisa sistem per serial.
 */
class ChecksheetController extends Controller
{
    public function __construct(private ChecksheetService $cs) {}

    public function index(Request $request): JsonResponse
    {
        $rows = DB::table('trace_checksheets as c')
            ->leftJoin('trace_checksheet_items as i', 'i.checksheet_id', '=', 'c.id')
            ->selectRaw("c.id, c.line, c.sheet_date, c.shift, c.title, c.status, c.resumed_at, c.updated_at, COUNT(i.id) AS items,
                SUM(i.resume_state = 'red') AS red, SUM(i.resume_state = 'yellow') AS yellow, SUM(i.resume_state = 'not_found') AS not_found")
            ->groupBy('c.id', 'c.line', 'c.sheet_date', 'c.shift', 'c.title', 'c.status', 'c.resumed_at', 'c.updated_at')
            ->orderByDesc('c.sheet_date')->orderByDesc('c.id')->limit(100)->get();

        return response()->json(['data' => $rows, 'pos_options' => ChecksheetService::POS_OPTIONS]);
    }

    public function show(int $id): JsonResponse
    {
        $c = DB::table('trace_checksheets')->where('id', $id)->first();
        abort_unless($c, 404, 'Checksheet tidak ditemukan');

        return response()->json($this->payload($c));
    }

    private function payload(object $c): array
    {
        $items = DB::table('trace_checksheet_items')->where('checksheet_id', $c->id)->orderBy('no')->get()
            ->map(fn ($i) => (array) $i + ['resume' => $i->resume_json ? json_decode($i->resume_json, true) : null])
            ->map(fn ($i) => array_diff_key($i, ['resume_json' => 1]))->all();

        return ['checksheet' => $c, 'items' => $items];
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'line' => ['nullable', 'string', 'max:60'],
            'sheet_date' => ['required', 'date_format:Y-m-d'],
            'shift' => ['nullable', 'in:1,2'],
            'title' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['array', 'max:300'],
            'items.*.pos_key' => ['nullable', 'in:'.implode(',', array_keys(ChecksheetService::POS_OPTIONS))],
            'items.*.pos_text' => ['nullable', 'string', 'max:100'],
            'items.*.part_no' => ['nullable', 'string', 'max:50'],
            'items.*.model' => ['nullable', 'string', 'max:50'],
            'items.*.serial' => ['nullable', 'string', 'max:10', 'regex:/^\s*\d{1,6}\s*$/'],
            'items.*.qty' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'items.*.masalah' => ['nullable', 'string', 'max:2000'],
            'items.*.action' => ['nullable', 'string', 'max:2000'],
            'items.*.status' => ['nullable', 'string', 'max:100'],
        ], ['items.*.serial.regex' => 'Serial number hanya boleh angka (maks 6 digit).']);
    }

    public function store(Request $request): JsonResponse
    {
        $v = $this->validated($request);
        $id = DB::transaction(function () use ($v) {
            $id = DB::table('trace_checksheets')->insertGetId([
                'line' => $v['line'] ?? 'COMP. ASSY LINE 1', 'sheet_date' => $v['sheet_date'], 'shift' => $v['shift'] ?? null,
                'title' => $v['title'] ?? null, 'notes' => $v['notes'] ?? null, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->saveItems($id, $v['items'] ?? []);

            return $id;
        });

        return response()->json($this->payload(DB::table('trace_checksheets')->where('id', $id)->first()));
    }

    public function update(Request $request, int $id): JsonResponse
    {
        abort_unless(DB::table('trace_checksheets')->where('id', $id)->exists(), 404, 'Checksheet tidak ditemukan');
        $v = $this->validated($request);
        DB::transaction(function () use ($id, $v) {
            DB::table('trace_checksheets')->where('id', $id)->update([
                'line' => $v['line'] ?? 'COMP. ASSY LINE 1', 'sheet_date' => $v['sheet_date'], 'shift' => $v['shift'] ?? null,
                'title' => $v['title'] ?? null, 'notes' => $v['notes'] ?? null, 'status' => 'draft', 'updated_at' => now(),
            ]);
            $this->saveItems($id, $v['items'] ?? []);
        });

        return response()->json($this->payload(DB::table('trace_checksheets')->where('id', $id)->first()));
    }

    /** Simpan ulang semua baris (baris kosong dilewati). Hasil resume lama dibuang karena isi bisa berubah. */
    private function saveItems(int $id, array $items): void
    {
        DB::table('trace_checksheet_items')->where('checksheet_id', $id)->delete();
        $no = 0;
        foreach ($items as $it) {
            $filled = array_filter(array_map(fn ($k) => trim((string) ($it[$k] ?? '')), ['pos_key', 'part_no', 'model', 'serial', 'masalah', 'action', 'status']));
            if (! $filled) {
                continue;
            }
            DB::table('trace_checksheet_items')->insert([
                'checksheet_id' => $id, 'no' => ++$no, 'pos_key' => $it['pos_key'] ?? null,
                'pos_text' => ($it['pos_key'] ?? null) === 'LAIN' ? ($it['pos_text'] ?? null) : null,
                'part_no' => $it['part_no'] ?? null, 'model' => $it['model'] ?? null,
                'serial' => isset($it['serial']) && trim($it['serial']) !== '' ? TraceService::normSerial($it['serial']) : null,
                'qty' => $it['qty'] ?? null, 'masalah' => $it['masalah'] ?? null, 'action' => $it['action'] ?? null,
                'status' => $it['status'] ?? null, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function destroy(int $id): JsonResponse
    {
        DB::table('trace_checksheets')->where('id', $id)->delete();

        return response()->json(['ok' => true]);
    }

    /** Resume semua baris; progres per baris di-stream (NDJSON) agar terlihat 0-100%. */
    public function resume(int $id): StreamedResponse
    {
        $sheet = DB::table('trace_checksheets')->where('id', $id)->first();
        abort_unless($sheet, 404, 'Checksheet tidak ditemukan');

        return response()->stream(function () use ($sheet) {
            @set_time_limit(0);
            @ignore_user_abort(true);
            while (ob_get_level() > 0 && ! app()->runningUnitTests()) {
                @ob_end_flush();
            }
            $send = function (array $m): void {
                echo json_encode($m, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)."\n";
                if (ob_get_level() > 0) {
                    @ob_flush();
                }
                flush();
            };
            try {
                $items = DB::table('trace_checksheet_items')->where('checksheet_id', $sheet->id)->orderBy('no')->get();
                $n = max(1, $items->count());
                $counts = ['green' => 0, 'yellow' => 0, 'red' => 0, 'none' => 0, 'not_found' => 0];
                foreach ($items as $k => $it) {
                    $send(['type' => 'progress', 'pct' => (int) floor(100 * $k / $n), 'msg' => "Menganalisa baris {$it->no} · serial ".($it->serial ?: '-').'…']);
                    $r = $it->serial ? $this->cs->resumeItem($it, $sheet)
                        : ['state' => 'none', 'date' => null, 'text' => 'Serial number kosong — tidak bisa diresume.', 'analysis' => null, 'lines' => []];
                    $counts[$r['state']] = ($counts[$r['state']] ?? 0) + 1;
                    DB::table('trace_checksheet_items')->where('id', $it->id)->update([
                        'trace_date' => $r['date'], 'resume_state' => $r['state'], 'resume_text' => $r['text'],
                        'resume_json' => $r['analysis'] ? json_encode($r['analysis'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) : null,
                        'updated_at' => now(),
                    ]);
                    $send(['type' => 'item', 'id' => $it->id, 'no' => $it->no, 'state' => $r['state'], 'date' => $r['date'], 'text' => $r['text']]);
                }
                DB::table('trace_checksheets')->where('id', $sheet->id)->update(['status' => 'resumed', 'resumed_at' => now(), 'updated_at' => now()]);
                $send(['type' => 'progress', 'pct' => 100, 'msg' => 'Selesai.']);
                $send(['type' => 'result', 'ok' => true, 'items' => $items->count(), 'counts' => $counts]);
            } catch (\Throwable $e) {
                report($e);
                $send(['type' => 'result', 'ok' => false, 'error' => $e->getMessage()]);
            }
        }, 200, ['Content-Type' => 'application/x-ndjson; charset=utf-8', 'Cache-Control' => 'no-cache, no-store', 'X-Accel-Buffering' => 'no']);
    }

    /** Excel 2 sheet: (1) checksheet + kolom resume, (2) alur kotak-panah + matriks tracking per serial. */
    public function export(int $id, TraceExcel $xl)
    {
        @set_time_limit(0);
        $sheet = DB::table('trace_checksheets')->where('id', $id)->first();
        abort_unless($sheet, 404, 'Checksheet tidak ditemukan');
        $items = DB::table('trace_checksheet_items')->where('checksheet_id', $id)->orderBy('no')->get();
        $shiftTxt = ['1' => 'Pagi (Shift 1)', '2' => 'Malam (Shift 2)'][(string) $sheet->shift] ?? '-';
        $date = date('d-m-Y', strtotime($sheet->sheet_date));

        // ---------------- sheet 1: format checksheet kertas + resume
        $cells = [[1, 1, 'TACI', 'title'], [2, 1, 'LINE: '.$sheet->line, 'subtitle'], [3, 1, "TANGGAL: {$date}", 'subtitle'], [4, 1, "SHIFT: {$shiftTxt}", 'subtitle']];
        if ($sheet->resumed_at) {
            $cells[] = [5, 1, 'Resume sistem: '.date('d-m-Y H:i', strtotime($sheet->resumed_at)).' · warna kolom resume: HIJAU = normal, KUNING = diulang (hasil akhir OK), MERAH = NG lolos, abu = tidak ditemukan', 'note'];
        }
        $heads = ['NO', 'POS', 'PART NO', 'MODEL', 'SERIAL NUMBER', 'Qty', 'MASALAH', 'ACTION', 'Status', 'Tanggal QR (sistem)', 'HASIL RESUME / ANALISA SISTEM'];
        foreach ($heads as $j => $h) {
            $cells[] = [7, $j + 1, $h, 'head'];
        }
        $r = 8;
        $blocks = [];
        $heights = ['7' => 30];
        foreach ($items as $it) {
            $pos = $it->pos_key === 'LAIN' ? ($it->pos_text ?: 'Lainnya') : (ChecksheetService::POS_OPTIONS[$it->pos_key] ?? ($it->pos_key ?? ''));
            $state = $it->resume_state ?: 'none';
            array_push($cells, [$r, 1, $it->no, 'cell_c'], [$r, 2, $pos, 'cell'], [$r, 3, $it->part_no, 'cell_c'], [$r, 4, $it->model, 'cell_c'],
                [$r, 5, $it->serial, 'cell_b'], [$r, 6, $it->qty, 'cell_c'], [$r, 7, $it->masalah, 'cell'], [$r, 8, $it->action, 'cell'],
                [$r, 9, $it->status, 'cell'], [$r, 10, $it->trace_date ? date('d-m-Y', strtotime($it->trace_date)) : '-', 'cell_c'],
                [$r, 11, $it->resume_text ?? 'Belum diresume.', in_array($state, ['green', 'yellow', 'red'], true) ? $state.'_text' : 'resume']);
            $heights[(string) $r] = max(30, TraceExcel::lines($it->resume_text ?? '', 110) * 13, TraceExcel::lines($it->masalah ?? '', 30) * 13);
            $r++;
            $blocks[] = [
                'head' => "No {$it->no} · POS {$pos} · Serial ".($it->serial ?? '-').' · Part '.($it->part_no ?? '-').' · Model '.($it->model ?? '-')
                    .' · Masalah: '.($it->masalah ?? '-'),
                'analysis' => $it->resume_json ? json_decode($it->resume_json, true) : null,
                'resume' => $it->resume_text ?? 'Belum diresume.',
            ];
        }
        $s1 = ['title' => 'Checksheet', 'widths' => [5, 18, 10, 10, 12, 6, 28, 28, 12, 12, 95], 'cells' => $cells,
            'merges' => [[1, 1, 1, 4], [2, 1, 2, 6], [3, 1, 3, 6], [4, 1, 4, 6], [5, 1, 5, 11]], 'heights' => $heights, 'freeze' => 'A8', 'landscape' => true];
        $s2 = $xl->flowSheet($blocks, 'Tracking per Serial');
        $name = 'Checksheet_Line1_'.date('dMY', strtotime($sheet->sheet_date)).($sheet->shift ? ($sheet->shift == 2 ? '_Malam' : '_Pagi') : '').'.xlsx';

        return response()->download($xl->render([$s1, $s2, $xl->legendSheet()], $name), $name)->deleteFileAfterSend();
    }
}
