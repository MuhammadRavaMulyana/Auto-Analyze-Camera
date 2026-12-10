<?php

namespace App\Http\Controllers;

use App\Services\TraceExcel;
use App\Services\CameraExcelReport;
use Illuminate\Http\Request;

/**
 * Simpan CSV 32-bit hasil upload ke public/data dan catat di public/data/datasets.json
 * supaya muncul di dropdown grafik dan tetap ada setelah refresh.
 */
class AnalisaKameraDataController extends Controller
{
    private function dir(): string
    {
        $d = public_path('data');
        if (!is_dir($d)) {
            mkdir($d, 0775, true);
        }
        return $d;
    }

    private function manifest(): string
    {
        return $this->dir() . '/datasets.json';
    }

    private function read(): array
    {
        $p = $this->manifest();
        if (!is_file($p)) {
            return [];
        }
        $j = json_decode((string) file_get_contents($p), true);
        return is_array($j) ? $j : [];
    }

    private function write(array $rows): void
    {
        file_put_contents(
            $this->manifest(),
            json_encode(array_values($rows), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            LOCK_EX
        );
    }

    public function index()
    {
        return response()->json($this->read());
    }

    public function excel(Request $request, TraceExcel $excel, CameraExcelReport $report)
    {
        $data = $request->validate([
            'program' => 'required|in:38,44',
            'date' => 'required|date_format:Y-m-d',
            'scope' => 'required|in:shift1,shift2,day',
            'line' => 'nullable|in:1,2,3,4',
            'registers' => 'required|array|max:100',
            'registers.*' => ['required', 'distinct', 'regex:/^W[0-9A-F]{4}$/'],
            'rows' => 'required|array|max:15000',
            'rows.*' => 'required|array|size:'.(count((array) $request->input('registers')) + 1),
            'charts' => 'present|array|max:100',
            'charts.*.register' => 'required|string',
            'charts.*.title' => 'required|string|max:120',
            'charts.*.metric' => 'required|string|max:80',
            'charts.*.pass' => ['nullable', 'regex:/^W[0-9A-F]{4}$/'],
            'charts.*.fail' => ['nullable', 'regex:/^W[0-9A-F]{4}$/'],
            'charts.*.group' => 'required|in:Ukuran,Posisi,AI',
            'parts' => 'required|array|size:'.count((array) $request->input('rows')),
            'parts.*.set' => 'nullable|integer|between:1,4',
            'parts.*.front' => 'nullable|in:OK,OK*,NG',
            'parts.*.rear' => 'nullable|in:OK,OK*,NG',
            'parts.*.result' => 'nullable|in:OK,OK*,NG',
            'parts.*.reason' => 'nullable|string|max:600',
            'totals.total' => 'required|integer|min:0',
            'totals.log5Total' => 'nullable|integer|min:0',
            'totals.good' => 'present|nullable|integer|min:0',
            'totals.ng' => 'present|nullable|integer|min:0',
            'totals.okstar' => 'required|integer|min:0',
        ]);

        foreach ($data['rows'] as $row) {
            abort_unless(is_string($row[0] ?? null) && preg_match('/^\d{4}[\/-]\d{1,2}[\/-]\d{1,2} \d{1,2}:\d{2}:\d{2}$/D', $row[0]), 422, 'Waktu kamera tidak valid.');
            foreach ($data['registers'] as $j => $register) {
                $value = $row[$j + 1] ?? null;
                abort_unless($value === null || is_int($value) || is_float($value), 422, 'Nilai register harus berupa angka.');
            }
        }
        $line = isset($data['line']) ? "L{$data['line']}_" : '';
        $name = "Laporan_Kamera_{$line}PROG{$data['program']}_{$data['date']}_{$data['scope']}.xlsx";
        $path = $excel->render($report->sheets($data), $name);

        return response()->download($path, $name)->deleteFileAfterSend(true);
    }

    public function store(Request $request)
    {
        $request->validate([
            'file' => 'required|file|max:51200',   // 50 MB
            'meta' => 'required|string',
            'line' => 'required|in:1,2,3,4',
            'versioned' => 'sometimes|boolean',
        ]);

        $meta = json_decode($request->input('meta'), true);
        if (!is_array($meta) || !count($meta)) {
            return response()->json(['message' => 'meta tidak valid'], 422);
        }

        $name = basename($request->file('file')->getClientOriginalName());
        if (!preg_match('/^[A-Za-z0-9._-]+\.csv$/', $name)) {
            return response()->json(['message' => 'nama file tidak valid: ' . $name], 422);
        }
        $line = (int) $request->input('line');
        $name = "Line{$line}_".$name;

        $input = fopen($request->file('file')->getPathname(), 'rb');
        $output = tmpfile();
        abort_unless($input && $output, 500, 'Tidak bisa membuka file upload.');
        try {
            $conversion = $this->convertRegisters($input, $output);
            rewind($output);
            if ($request->boolean('versioned')) {
                $hash = hash_init('sha256');
                hash_update_stream($hash, $output);
                $name = pathinfo($name, PATHINFO_FILENAME).'_'.substr(hash_final($hash), 0, 20).'.csv';
                rewind($output);
            }
            abort_unless(file_put_contents($this->dir().'/'.$name, $output, LOCK_EX) !== false, 500, 'Tidak bisa menyimpan CSV.');
        } finally {
            fclose($input);
            fclose($output);
        }

        $rows = array_filter($this->read(), function ($m) use ($name) {
            return ($m['csv'] ?? '') !== $name;
        });
        foreach ($meta as $m) {
            $rows[] = [
                'csv'   => $name,
                'prog'  => (string) ($m['prog'] ?? ''),
                'label' => (string) ($m['label'] ?? $name),
                'line'  => $line,
            ];
        }
        $this->write($rows);

        return response()->json(['ok' => true, 'csv' => $name] + $conversion);
    }

    private function convertRegisters($input, $output): array
    {
        do {
            $line = fgets($input);
            abort_if($line === false, 422, 'File CSV kosong.');
            $line = preg_replace('/^\xEF\xBB\xBF/', '', $line);
        } while (trim($line, "\" ,;\t\r\n") === '');

        $comma = str_getcsv(trim($line), ',', '"', '');
        $semicolon = str_getcsv(trim($line), ';', '"', '');
        $delimiter = count($semicolon) > count($comma) ? ';' : ',';
        $header = array_map('trim', $delimiter === ';' ? $semicolon : $comma);
        $registers = array_keys(preg_grep('/^W[0-9A-F]{4}$/i', $header));
        abort_unless($registers, 422, 'Kolom W-register tidak ditemukan.');
        fputcsv($output, $header, $delimiter, '"', '');
        $changed = 0;
        $sample = null;
        while (($row = fgetcsv($input, 0, $delimiter, '"', '')) !== false) {
            if ($row === [null]) {
                continue;
            }
            foreach ($registers as $column) {
                $raw = trim($row[$column] ?? '');
                if (!is_numeric($raw)) {
                    continue;
                }
                $value = (float) $raw;
                if ($value !== 0.0 && abs($value) < 1e-30) {
                    $integer = unpack('l', pack('f', $value))[1];
                    if ($integer !== 0 && $integer !== -2147483648) {
                        $row[$column] = (string) $integer;
                        $sample ??= $raw.' → '.$integer;
                        $changed++;
                    }
                }
            }
            abort_if(fputcsv($output, $row, $delimiter, '"', '') === false, 500, 'Tidak bisa menulis CSV hasil konversi.');
        }

        return ['changed' => $changed, 'sample' => $sample];
    }

    public function destroy(Request $request)
    {
        $name = basename((string) $request->input('csv'));
        $rows = $this->read();

        // hanya file yang tercatat di datasets.json yang boleh dihapus (file bawaan tidak tersentuh)
        if (!collect($rows)->contains('csv', $name)) {
            return response()->json(['message' => 'file tidak terdaftar'], 404);
        }

        $path = $this->dir() . '/' . $name;
        if (is_file($path)) {
            unlink($path);
        }
        $this->write(array_filter($rows, function ($m) use ($name) {
            return ($m['csv'] ?? '') !== $name;
        }));

        return response()->json(['ok' => true]);
    }
}
