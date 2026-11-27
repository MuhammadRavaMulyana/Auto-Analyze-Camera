<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Jembatan Laravel -> engine Python (analyzer/cli.py).
 * Engine menulis NDJSON ke stdout: {"type":"log"|"progress"|"result", ...}.
 */
class AnalyzerService
{
    public function pythonBinary(): string
    {
        $bin = (string) config('camera.python');
        $candidate = base_path($bin);
        if ($bin !== '' && ! $this->isAbsolute($bin) && file_exists($candidate)) {
            return $candidate;
        }

        return $bin !== '' ? $bin : 'python';
    }

    private function isAbsolute(string $path): bool
    {
        return str_starts_with($path, '/') || str_starts_with($path, '\\') || preg_match('/^[A-Za-z]:[\\\\\/]/', $path) === 1;
    }

    /** @return array<int, string> */
    private function command(array $args): array
    {
        return array_merge([$this->pythonBinary(), '-u', '-X', 'utf8', config('camera.cli')], $args);
    }

    /** Env DB dikirim eksplisit supaya engine selalu memakai koneksi yang sama dengan Laravel. */
    private function env(): array
    {
        $db = config('database.connections.'.config('database.default'));

        $env = [
            'DB_HOST' => (string) ($db['host'] ?? '127.0.0.1'),
            'DB_PORT' => (string) ($db['port'] ?? '3306'),
            'DB_DATABASE' => (string) ($db['database'] ?? ''),
            'DB_USERNAME' => (string) ($db['username'] ?? 'root'),
            'DB_PASSWORD' => (string) ($db['password'] ?? ''),
            'PYTHONIOENCODING' => 'utf-8',
            'PYTHONUTF8' => '1',
        ];

        // Windows: `php artisan serve` membuang SystemRoot dari env worker, padahal Winsock di proses
        // anak membutuhkannya (WinError 10106 saat konek MySQL). Kirim ulang variabel sistem penting.
        if (PHP_OS_FAMILY === 'Windows') {
            $root = getenv('SystemRoot') ?: (getenv('SYSTEMROOT') ?: (getenv('windir') ?: 'C:\\Windows'));
            $env['SystemRoot'] = $root;
            $env['SYSTEMROOT'] = $root;
            $env['WINDIR'] = getenv('windir') ?: $root;
            foreach (['TEMP', 'TMP', 'PATH', 'USERPROFILE', 'APPDATA', 'LOCALAPPDATA', 'COMSPEC'] as $k) {
                $v = getenv($k);
                if ($v !== false && $v !== '') {
                    $env[$k] = $v;
                }
            }
            $env['TEMP'] ??= sys_get_temp_dir();
            $env['TMP'] ??= sys_get_temp_dir();
        }

        return $env;
    }

    /**
     * Jalankan engine dan panggil $onLine untuk tiap baris NDJSON (sudah di-decode).
     * Mengembalikan ['exit' => int, 'result' => array|null, 'logs' => array, 'stderr' => string].
     */
    public function run(array $args, ?callable $onLine = null, ?int $timeout = null): array
    {
        $buffer = '';
        $result = null;
        $logs = [];
        $stderr = '';

        $handle = function (string $line) use (&$result, &$logs, $onLine) {
            $line = trim($line);
            if ($line === '') {
                return;
            }
            $msg = json_decode($line, true);
            if (! is_array($msg)) {
                $msg = ['type' => 'log', 'level' => 'info', 'ts' => now()->format('H:i:s'), 'msg' => $line];
            }
            if (($msg['type'] ?? '') === 'result') {
                $result = $msg;
            } elseif (($msg['type'] ?? '') === 'log') {
                $logs[] = $msg;
            }
            if ($onLine) {
                $onLine($msg);
            }
        };

        try {
            $process = Process::path(base_path())
                ->timeout($timeout ?? (int) config('camera.timeout', 900))
                ->env($this->env())
                ->run($this->command($args), function (string $type, string $output) use (&$buffer, &$stderr, $handle) {
                    if ($type === 'err') {
                        $stderr .= $output;

                        return;
                    }
                    $buffer .= $output;
                    while (($pos = strpos($buffer, "\n")) !== false) {
                        $handle(substr($buffer, 0, $pos));
                        $buffer = substr($buffer, $pos + 1);
                    }
                });
            $handle($buffer);
            $exit = $process->exitCode() ?? 1;
        } catch (\Throwable $e) {
            $msg = 'Engine Python tidak bisa dijalankan: '.$e->getMessage();
            $handle(json_encode(['type' => 'log', 'level' => 'error', 'ts' => now()->format('H:i:s'), 'msg' => $msg]));
            $result = $result ?? ['type' => 'result', 'ok' => false, 'error' => $msg];
            $exit = 127;
        }

        if ($exit !== 0 && trim($stderr) !== '' && $onLine) {
            $tail = mb_substr(trim($stderr), -600);
            $onLine(['type' => 'log', 'level' => 'error', 'ts' => now()->format('H:i:s'), 'msg' => 'stderr: '.$tail]);
        }

        return ['exit' => $exit, 'result' => $result, 'logs' => $logs, 'stderr' => $stderr];
    }

    public function ingest(string $path, int $uploadId, string $originalName, ?callable $onLine = null): array
    {
        return $this->run(['ingest', '--file', $path, '--upload-id', (string) $uploadId, '--original-name', $originalName], $onLine);
    }

    /** @param array<int, string> $dates */
    public function analyze(array $dates): array
    {
        $args = ['analyze'];
        foreach ($dates as $d) {
            $args[] = '--date';
            $args[] = $d;
        }

        return $this->run($args);
    }

    public function export(string $date, string $scope, string $model, string $format, string $out): array
    {
        return $this->run(['export', '--date', $date, '--scope', $scope, '--model', $model, '--format', $format, '--out', $out]);
    }

    /** Status engine (di-cache 60 detik). */
    public function check(bool $fresh = false): array
    {
        if ($fresh) {
            Cache::forget('analyzer.check');
        }

        return Cache::remember('analyzer.check', 60, function () {
            $r = $this->run(['check'], null, 60);

            return $r['result'] ?? ['ok' => false, 'error' => trim($r['stderr']) ?: 'Engine tidak merespons'];
        });
    }

    public function assertOk(array $run, string $what): array
    {
        $res = $run['result'] ?? null;
        if (! $res || empty($res['ok'])) {
            $err = $res['error'] ?? (trim($run['stderr']) ?: 'tidak ada output');
            throw new RuntimeException("$what gagal: $err");
        }

        return $res;
    }
}
