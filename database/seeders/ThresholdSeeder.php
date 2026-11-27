<?php

namespace Database\Seeders;

use App\Support\CameraRegistry;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Isi threshold awal per tool dari registry (analyzer/config/tools.json).
 * Nilai default hanyalah contoh — ganti lewat menu Master Threshold sesuai setting VS Creator.
 * Threshold yang sudah ada tidak ditimpa.
 */
class ThresholdSeeder extends Seeder
{
    public function run(): void
    {
        $rev = CameraRegistry::defaultRevision();
        $now = now();

        foreach (CameraRegistry::tools() as $tool) {
            foreach ($tool['metrics'] as $metric) {
                $exists = DB::table('thresholds')
                    ->where('program_rev', $rev)
                    ->where('tool_code', $tool['code'])
                    ->where('metric', $metric['key'])
                    ->exists();
                if ($exists) {
                    continue;
                }
                DB::table('thresholds')->insert([
                    'program_rev' => $rev,
                    'tool_code' => $tool['code'],
                    'metric' => $metric['key'],
                    'lower_limit' => $metric['default']['lower'] ?? null,
                    'upper_limit' => $metric['default']['upper'] ?? null,
                    'unit' => $metric['unit'] ?? null,
                    'note' => 'Default awal — sesuaikan dengan setting VS Creator',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }
}
