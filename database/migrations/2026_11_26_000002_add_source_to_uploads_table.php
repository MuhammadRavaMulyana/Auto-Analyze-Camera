<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Asal file di Riwayat Upload: `upload` (drag & drop / CLI) atau `collector` (folder FTP kamera, otomatis).
 * Untuk baris collector, `stored_path` berisi path asli file di folder kamera (tidak pernah dihapus website).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('uploads', function (Blueprint $table) {
            $table->string('source', 20)->default('upload')->after('file_hash');
        });
    }

    public function down(): void
    {
        Schema::table('uploads', function (Blueprint $table) {
            $table->dropColumn('source');
        });
    }
};
