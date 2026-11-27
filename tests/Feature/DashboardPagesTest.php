<?php

namespace Tests\Feature;

use Database\Seeders\ThresholdSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ThresholdSeeder::class);
    }

    public function test_pages_render(): void
    {
        foreach (['/upload', '/logs', '/thresholds'] as $url) {
            $this->get($url)->assertOk()->assertSee('TACI', false);
        }
    }

    public function test_thresholds_api_lists_all_metrics(): void
    {
        $this->getJson('/api/thresholds')
            ->assertOk()
            ->assertJsonPath('rev', 'SA Rev 02')
            ->assertJsonCount(22, 'items');
    }

    public function test_threshold_validation_rejects_lower_above_upper(): void
    {
        $this->postJson('/api/thresholds', [
            'rev' => 'SA Rev 02',
            'items' => [['tool_code' => 'PART', 'metric' => 'value', 'lower' => 160, 'upper' => 150]],
        ])->assertStatus(422);
    }

    public function test_parts_api_filters_by_result(): void
    {
        $uploadId = DB::table('uploads')->insertGetId([
            'original_name' => 't.csv', 'stored_path' => 'x', 'file_hash' => str_repeat('a', 64), 'status' => 'done',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $rows = [
            ['OK', 'OK', 'OK'], ['OK', 'OK*', 'OK'], ['NG', 'NG', 'OK'],
        ];
        foreach ($rows as $i => [$total, $front, $rear]) {
            DB::table('parts')->insert([
                'upload_id' => $uploadId, 'measured_at' => "2026-11-25 08:00:0$i", 'prod_date' => '2026-11-25', 'shift' => 1,
                'model' => 'SA11/13', 'set_no' => 1, 'front_result' => $front, 'rear_result' => $rear,
                'total_status' => $total, 'row_hash' => sha1((string) $i), 'created_at' => now(),
            ]);
        }
        $this->getJson('/api/parts?upload_id='.$uploadId)->assertOk()
            ->assertJsonPath('summary.n', 3)->assertJsonPath('summary.ok', 1)
            ->assertJsonPath('summary.okstar', 1)->assertJsonPath('summary.ng', 1);
        $this->getJson('/api/parts?upload_id='.$uploadId.'&result=OK*')->assertOk()->assertJsonPath('meta.total', 1);
    }

    public function test_upload_rejects_unsupported_extension(): void
    {
        $file = \Illuminate\Http\UploadedFile::fake()->create('foto.png', 10, 'image/png');
        $this->post('/upload', ['file' => $file], ['Accept' => 'application/json'])->assertStatus(422);
    }
}
