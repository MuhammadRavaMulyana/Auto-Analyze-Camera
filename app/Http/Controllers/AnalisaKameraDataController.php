<?php

namespace App\Http\Controllers;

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

    public function store(Request $request)
    {
        $request->validate([
            'file' => 'required|file|max:51200',   // 50 MB
            'meta' => 'required|string',
        ]);

        $meta = json_decode($request->input('meta'), true);
        if (!is_array($meta) || !count($meta)) {
            return response()->json(['message' => 'meta tidak valid'], 422);
        }

        $name = basename($request->file('file')->getClientOriginalName());
        if (!preg_match('/^[A-Za-z0-9._-]+\.csv$/', $name)) {
            return response()->json(['message' => 'nama file tidak valid: ' . $name], 422);
        }

        $request->file('file')->move($this->dir(), $name);   // nama sama = ditimpa

        $rows = array_filter($this->read(), function ($m) use ($name) {
            return ($m['csv'] ?? '') !== $name;
        });
        foreach ($meta as $m) {
            $rows[] = [
                'csv'   => $name,
                'prog'  => (string) ($m['prog'] ?? ''),
                'label' => (string) ($m['label'] ?? $name),
            ];
        }
        $this->write($rows);

        return response()->json(['ok' => true, 'csv' => $name]);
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