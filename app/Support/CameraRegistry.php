<?php

namespace App\Support;

use Carbon\Carbon;
use Carbon\CarbonImmutable;

/**
 * Registry tool kamera & settings engine.
 * Sumber: analyzer/config/tools.json dan analyzer/config/settings.json
 * (file yang sama dibaca oleh engine Python).
 */
class CameraRegistry
{
    private static ?array $toolsConfig = null;

    private static ?array $settings = null;

    public static function toolsConfig(): array
    {
        if (self::$toolsConfig === null) {
            self::$toolsConfig = json_decode(file_get_contents(base_path('analyzer/config/tools.json')), true);
        }

        return self::$toolsConfig;
    }

    public static function settings(): array
    {
        if (self::$settings === null) {
            self::$settings = json_decode(file_get_contents(base_path('analyzer/config/settings.json')), true);
        }

        return self::$settings;
    }

    /** @return array<int, array> */
    public static function tools(): array
    {
        return self::toolsConfig()['tools'];
    }

    public static function tool(string $code): ?array
    {
        foreach (self::tools() as $tool) {
            if ($tool['code'] === $code) {
                return $tool;
            }
        }

        return null;
    }

    /** Daftar datar metrik numerik: 1 entri per kolom nilai. */
    public static function metrics(): array
    {
        $out = [];
        foreach (self::tools() as $tool) {
            foreach ($tool['metrics'] as $m) {
                $out[] = [
                    'tool' => $tool['code'],
                    'tool_label' => $tool['label'],
                    'metric' => $m['key'],
                    'column' => $m['column'],
                    'label' => $m['label'],
                    'unit' => $m['unit'] ?? '',
                    'type' => $tool['type'],
                    'group' => $tool['group'],
                    'jdg' => $tool['jdg'] ?? null,
                    'class' => $tool['class'] ?? null,
                    'display' => count($tool['metrics']) === 1 ? $tool['label'] : $tool['label'].' '.strtoupper($m['key']),
                    'default' => $m['default'] ?? [],
                ];
            }
        }

        return $out;
    }

    public static function metric(string $tool, string $metric): ?array
    {
        foreach (self::metrics() as $m) {
            if ($m['tool'] === $tool && $m['metric'] === $metric) {
                return $m;
            }
        }

        return null;
    }

    public static function groups(): array
    {
        return self::toolsConfig()['groups'] ?? [];
    }

    public static function types(): array
    {
        return self::toolsConfig()['types'] ?? [];
    }

    public static function defaultRevision(): string
    {
        return self::settings()['defaults']['program_rev'] ?? (self::toolsConfig()['revision'] ?? 'SA Rev 02');
    }

    public static function rules(): array
    {
        return self::settings()['rules'] ?? [];
    }

    public static function shiftStart(int $shift): string
    {
        $s = self::settings()['shifts'];

        return $shift === 1 ? $s['shift1_start'] : $s['shift2_start'];
    }

    public static function scopeLabel(string $scope): string
    {
        return self::settings()['shifts']['labels'][$scope] ?? $scope;
    }

    public static function scopeRange(string $scope): string
    {
        $s1 = str_replace(':', '.', self::shiftStart(1));
        $s2 = str_replace(':', '.', self::shiftStart(2));

        return match ($scope) {
            'shift1' => "$s1 – $s2",
            'shift2' => "$s2 – $s1",
            default => "$s1 – $s1 (+1 hari)",
        };
    }

    /** [start, end) untuk scope pada tanggal produksi. */
    public static function window(string $prodDate, string $scope): array
    {
        $day = CarbonImmutable::parse($prodDate)->startOfDay();
        [$h1, $m1] = array_map('intval', explode(':', self::shiftStart(1)));
        [$h2, $m2] = array_map('intval', explode(':', self::shiftStart(2)));
        $t1 = $day->setTime($h1, $m1);
        $t2 = $day->setTime($h2, $m2);
        $t3 = $day->addDay()->setTime($h1, $m1);

        return match ($scope) {
            'shift1' => [$t1, $t2],
            'shift2' => [$t2, $t3],
            default => [$t1, $t3],
        };
    }

    /** Tanggal produksi & shift untuk sebuah waktu. */
    public static function shiftOf(?Carbon $at = null): array
    {
        $at = $at ?? now();
        [$h1, $m1] = array_map('intval', explode(':', self::shiftStart(1)));
        [$h2, $m2] = array_map('intval', explode(':', self::shiftStart(2)));
        $tod = $at->hour * 60 + $at->minute;
        $s1 = $h1 * 60 + $m1;
        $s2 = $h2 * 60 + $m2;
        $shift = ($tod >= $s1 && $tod < $s2) ? 1 : 2;
        $prod = $tod >= $s1 ? $at->copy()->startOfDay() : $at->copy()->subDay()->startOfDay();

        return ['prod_date' => $prod->toDateString(), 'shift' => $shift];
    }

    /** Kolom tabel parts yang aman untuk di-select (whitelist). */
    public static function partColumns(): array
    {
        $cols = ['id', 'upload_id', 'line_no', 'measured_at', 'prod_date', 'shift', 'model', 'program_rev',
            'counter', 'jig_no', 'image_file'];
        foreach (self::tools() as $tool) {
            foreach ($tool['metrics'] as $m) {
                $cols[] = $m['column'];
            }
            if (! empty($tool['class'])) {
                $cols[] = $tool['class'];
            }
            if (! empty($tool['jdg'])) {
                $cols[] = $tool['jdg'];
            }
        }

        return array_merge($cols, ['set_no', 'set_inferred', 'front_result', 'rear_result', 'total_status',
            'total_status_cam', 'logic_mismatch', 'exec_violation']);
    }
}
