<?php

namespace App\Support;

/** Ikon SVG dari resources/icons.json (file yang sama di-import oleh JavaScript). */
class Icons
{
    private static ?array $icons = null;

    public static function paths(string $name): string
    {
        self::$icons ??= json_decode(file_get_contents(resource_path('icons.json')), true) ?: [];

        return self::$icons[$name] ?? '';
    }
}
