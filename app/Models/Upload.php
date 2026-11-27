<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Upload extends Model
{
    protected $fillable = [
        'original_name', 'stored_path', 'file_size', 'file_hash', 'source', 'status', 'detected_format',
        'rows_total', 'rows_valid', 'rows_skipped', 'rows_duplicate', 'rows_inserted',
        'date_from', 'date_to', 'prod_dates', 'mapping', 'summary', 'log', 'error_message', 'duration_ms',
    ];

    protected $casts = [
        'mapping' => 'array',
        'summary' => 'array',
        'log' => 'array',
        'date_from' => 'datetime',
        'date_to' => 'datetime',
    ];

    public function prodDates(): array
    {
        return array_values(array_filter(explode(',', (string) $this->prod_dates)));
    }

    /** File dari collector folder FTP kamera: stored_path = path asli di folder kamera (read-only). */
    public function fromCollector(): bool
    {
        return $this->source === 'collector';
    }
}
