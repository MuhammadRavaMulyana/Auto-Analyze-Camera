<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ExportFile extends Model
{
    protected $table = 'exports';

    protected $fillable = ['prod_date', 'scope', 'model', 'format', 'file_name', 'file_path', 'file_size', 'parts_count'];

    protected $casts = ['prod_date' => 'date'];
}
