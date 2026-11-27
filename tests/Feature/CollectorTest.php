<?php

namespace Tests\Feature;

use App\Services\AnalyzerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use Tests\TestCase;

/** Collector folder FTP: artisan camera:collect (engine Python di-mock) & perlakuan upload collector di API. */
class CollectorTest extends TestCase
{
    use RefreshDatabase;

    private function upload(string $name, string $path, string $source): int
    {
        return DB::table('uploads')->insertGetId([
            'original_name' => $name, 'stored_path' => $path, 'file_size' => 1, 'file_hash' => hash('sha256', $name),
            'source' => $source, 'status' => 'done', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_collect_fails_when_folder_not_configured(): void
    {
        config(['camera.collector.dir' => null]);
        $this->mock(AnalyzerService::class, fn (MockInterface $m) => $m->shouldNotReceive('run'));

        $this->artisan('camera:collect')->expectsOutputToContain('COLLECTOR_DIR')->assertFailed();
    }

    public function test_collect_runs_one_engine_scan_with_env_settings(): void
    {
        config(['camera.collector' => [
            'dir' => 'storage/app/inbox-test', 'interval' => 30, 'stable_seconds' => 5, 'recursive' => false,
            'pattern' => 'L4_*.csv',
        ]]);
        $dir = str_replace('/', DIRECTORY_SEPARATOR, base_path('storage/app/inbox-test'));

        $this->mock(AnalyzerService::class, function (MockInterface $m) use ($dir) {
            $m->shouldReceive('run')->once()
                ->withArgs(fn (array $args, $onLine, $timeout) => $args[0] === 'watch'
                    && in_array('--once', $args, true)
                    && $args[array_search('--dir', $args, true) + 1] === $dir
                    && $args[array_search('--pattern', $args, true) + 1] === 'L4_*.csv'
                    && in_array('--no-recursive', $args, true)
                    && $timeout === 3600)
                ->andReturnUsing(function (array $args, callable $onLine) {
                    $onLine(['type' => 'log', 'level' => 'ok', 'ts' => '10:00:00', 'msg' => 'Collector: L4_x.csv → upload #9 selesai']);
                    $onLine(['type' => 'progress', 'pct' => 50, 'stage' => 'x']);

                    return ['exit' => 0, 'result' => ['type' => 'result', 'ok' => true, 'collector' => true], 'logs' => [], 'stderr' => ''];
                });
        });

        $this->artisan('camera:collect')->expectsOutputToContain('upload #9 selesai')->assertSuccessful();
    }

    public function test_collect_is_scheduled(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('camera:collect')->assertSuccessful();
    }

    public function test_history_shows_source_and_delete_keeps_collector_file(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('uploads/camera.csv', 'x');
        Storage::disk('local')->put('uploads/manual.csv', 'x');
        $collector = $this->upload('camera.csv', 'uploads/camera.csv', 'collector');
        $manual = $this->upload('manual.csv', 'uploads/manual.csv', 'upload');

        $this->getJson('/api/uploads')->assertOk()
            ->assertJsonPath('data.0.source', 'upload')
            ->assertJsonPath('data.1.source', 'collector');

        $this->deleteJson("/api/uploads/$collector")->assertOk();
        $this->deleteJson("/api/uploads/$manual")->assertOk();

        Storage::disk('local')->assertExists('uploads/camera.csv'); // file kamera tidak pernah dihapus website
        Storage::disk('local')->assertMissing('uploads/manual.csv');
        $this->assertDatabaseCount('uploads', 0);
    }
}
