<?php

namespace App\Console\Commands;

use App\Services\AnalyzerService;
use Illuminate\Console\Command;

/**
 * Collector otomatis: 1x scan folder output FTP kamera lewat engine Python (`analyzer/cli.py watch --once`).
 * File CSV/TXT/XLSX baru yang sudah stabil di-ingest ke MySQL + auto analysis R1–R9, lalu tampil di
 * Upload > Riwayat Upload. Dijadwalkan tiap menit di routes/console.php (aktif bila COLLECTOR_DIR diisi).
 * Folder kamera hanya dibaca — tidak ada file yang dipindah atau dihapus.
 */
class CollectCameraFiles extends Command
{
    protected $signature = 'camera:collect
        {--dir= : Folder output FTP kamera (default COLLECTOR_DIR di .env)}
        {--retry-failed : Proses ulang file yang sebelumnya gagal}
        {--no-analyze : Simpan data saja tanpa auto analysis}
        {--timeout=3600 : Batas waktu 1x scan dalam detik (0 = tanpa batas)}';

    protected $description = 'Scan folder FTP kamera sekali dan ingest file CSV/TXT/XLSX baru (tanpa drag & drop)';

    public function handle(AnalyzerService $analyzer): int
    {
        $dir = trim((string) ($this->option('dir') ?: config('camera.collector.dir')));
        if ($dir === '') {
            $this->error('Collector nonaktif: isi COLLECTOR_DIR di .env (folder output FTP kamera) atau gunakan --dir=...');

            return self::FAILURE;
        }

        $cfg = (array) config('camera.collector');
        $args = [
            'watch', '--once', '--dir', $this->absolute($dir),
            '--stable-seconds', (string) ($cfg['stable_seconds'] ?? 5),
            '--pattern', (string) (($cfg['pattern'] ?? '') ?: '*'),
            ! empty($cfg['recursive']) ? '--recursive' : '--no-recursive',
        ];
        if ($this->option('retry-failed')) {
            $args[] = '--retry-failed';
        }
        if ($this->option('no-analyze')) {
            $args[] = '--no-analyze';
        }

        $run = $analyzer->run($args, fn (array $msg) => $this->printLine($msg), max(0, (int) $this->option('timeout')));

        if (empty($run['result']['collector'])) {
            $this->error('Engine collector berhenti tanpa hasil (exit '.$run['exit'].').'
                .(trim($run['stderr']) !== '' ? ' '.mb_substr(trim($run['stderr']), -400) : ''));

            return self::FAILURE;
        }

        return $run['exit'] === 0 ? self::SUCCESS : self::FAILURE;
    }

    /** Cetak baris log engine (NDJSON) sebagai teks; progress & result per file tidak dicetak. */
    private function printLine(array $msg): void
    {
        if (($msg['type'] ?? '') !== 'log') {
            return;
        }
        $level = (string) ($msg['level'] ?? 'info');
        $tag = ['info' => 'INFO ', 'ok' => 'OK   ', 'warn' => 'WARN ', 'error' => 'ERROR'][$level] ?? 'INFO ';
        $line = now()->format('Y-m-d').' '.($msg['ts'] ?? now()->format('H:i:s'))." [$tag] ".($msg['msg'] ?? '');

        match ($level) {
            'error' => $this->error($line),
            'warn' => $this->warn($line),
            'ok' => $this->info($line),
            default => $this->line($line),
        };
    }

    private function absolute(string $path): string
    {
        $isAbsolute = str_starts_with($path, '/') || str_starts_with($path, '\\')
            || preg_match('/^[A-Za-z]:[\\\\\/]/', $path) === 1;
        $full = $isAbsolute ? $path : base_path($path);

        return DIRECTORY_SEPARATOR === '\\' ? str_replace('/', '\\', $full) : $full;
    }
}
