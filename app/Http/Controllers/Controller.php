<?php

namespace App\Http\Controllers;

use App\Services\CameraData;
use Illuminate\Http\Request;

abstract class Controller
{
    /** Tanggal produksi dari query (?date=YYYY-MM-DD), fallback ke tanggal data terbaru. */
    protected function prodDate(Request $request, CameraData $data): string
    {
        $d = (string) $request->query('date', $request->input('date', ''));
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false) {
            return $d;
        }

        return $data->latestDate();
    }

    protected function model(Request $request): string
    {
        $m = trim((string) $request->query('model', $request->input('model', '*')));

        return $m === '' ? '*' : mb_substr($m, 0, 40);
    }
}
