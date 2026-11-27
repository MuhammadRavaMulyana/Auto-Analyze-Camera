<?php

namespace Tests\Unit;

use App\Support\CameraRegistry;
use Carbon\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Logika shift di Laravel harus identik dengan engine Python (analyzer/cam_analyzer/shift.py). */
class CameraRegistryTest extends TestCase
{
    public static function boundaries(): array
    {
        return [
            ['2026-11-25 07:29:59', '2026-11-24', 2],
            ['2026-11-25 07:30:00', '2026-11-25', 1],
            ['2026-11-25 19:59:59', '2026-11-25', 1],
            ['2026-11-25 20:00:00', '2026-11-25', 2],
            ['2026-11-26 03:15:00', '2026-11-25', 2],
        ];
    }

    #[DataProvider('boundaries')]
    public function test_shift_of(string $at, string $prodDate, int $shift): void
    {
        $r = CameraRegistry::shiftOf(Carbon::parse($at));
        $this->assertSame($prodDate, $r['prod_date']);
        $this->assertSame($shift, $r['shift']);
    }

    public function test_windows(): void
    {
        [$s, $e] = CameraRegistry::window('2026-11-25', 'shift2');
        $this->assertSame('2026-11-25 20:00:00', $s->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-26 07:30:00', $e->format('Y-m-d H:i:s'));
        [$s, $e] = CameraRegistry::window('2026-11-25', 'day');
        $this->assertSame('2026-11-25 07:30:00', $s->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-26 07:30:00', $e->format('Y-m-d H:i:s'));
    }

    public function test_registry_has_20_core_tools(): void
    {
        $core = array_filter(CameraRegistry::tools(), fn ($t) => empty($t['optional']));
        $this->assertCount(20, $core);
        $this->assertNotNull(CameraRegistry::metric('EDGE', 'x'));
        $this->assertNotNull(CameraRegistry::metric('FRONT_1', 'score'));
    }
}
