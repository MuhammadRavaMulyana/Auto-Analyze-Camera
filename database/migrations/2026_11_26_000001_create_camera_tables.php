<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Skema data kamera Vision AI (program SA Rev 02, Line 4).
 *
 * Kolom nilai tool pada tabel `parts` dibangkitkan dari registry
 * analyzer/config/tools.json (registry yang sama dipakai engine Python),
 * sehingga nama kolom Laravel <-> Python selalu sama.
 * Bila nanti registry ditambah tool baru, buat migration baru untuk kolomnya.
 */
return new class extends Migration
{
    public function up(): void
    {
        $registry = json_decode(file_get_contents(base_path('analyzer/config/tools.json')), true);

        Schema::create('uploads', function (Blueprint $table) {
            $table->id();
            $table->string('original_name');
            $table->string('stored_path', 500);
            $table->unsignedBigInteger('file_size')->default(0);
            $table->char('file_hash', 64)->index();
            $table->string('status', 20)->default('processing'); // processing | done | failed
            $table->string('detected_format', 80)->nullable();
            $table->unsignedInteger('rows_total')->default(0);
            $table->unsignedInteger('rows_valid')->default(0);
            $table->unsignedInteger('rows_skipped')->default(0);
            $table->unsignedInteger('rows_duplicate')->default(0);
            $table->unsignedInteger('rows_inserted')->default(0);
            $table->dateTime('date_from')->nullable();
            $table->dateTime('date_to')->nullable();
            $table->string('prod_dates', 255)->nullable();
            $table->longText('mapping')->nullable();
            $table->longText('summary')->nullable();
            $table->longText('log')->nullable();
            $table->text('error_message')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->timestamps();
        });

        Schema::create('parts', function (Blueprint $table) use ($registry) {
            $table->id();
            $table->foreignId('upload_id')->constrained('uploads')->cascadeOnDelete();
            $table->unsignedInteger('line_no')->nullable();
            $table->dateTime('measured_at');
            $table->date('prod_date');
            $table->unsignedTinyInteger('shift');
            $table->string('model', 40)->default('-');
            $table->string('program_rev', 40)->nullable();
            $table->unsignedBigInteger('counter')->nullable();
            $table->unsignedSmallInteger('jig_no')->nullable();
            $table->string('image_file', 255)->nullable();

            foreach ($registry['tools'] as $tool) {
                foreach ($tool['metrics'] as $metric) {
                    $table->double($metric['column'])->nullable();
                }
                if (! empty($tool['class'])) {
                    $table->string($tool['class'], 40)->nullable();
                }
                if (! empty($tool['jdg'])) {
                    $table->tinyInteger($tool['jdg'])->nullable(); // 1 = Pass, 0 = Fail, NULL = tidak jalan
                }
            }

            // Hasil hitung ulang oleh engine (sequence FRONT/REAR SA)
            $table->unsignedTinyInteger('set_no')->nullable();
            $table->boolean('set_inferred')->default(false);
            $table->string('front_result', 3)->nullable(); // OK | OK* | NG
            $table->string('rear_result', 3)->nullable();
            $table->string('total_status', 2)->nullable(); // OK | NG (hitung ulang)
            $table->string('total_status_cam', 2)->nullable(); // OK | NG (dari kamera)
            $table->boolean('logic_mismatch')->default(false);
            $table->string('exec_violation', 255)->nullable();
            $table->char('row_hash', 40)->unique();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['prod_date', 'shift']);
            $table->index('measured_at');
            $table->index(['model', 'prod_date']);
        });

        Schema::create('thresholds', function (Blueprint $table) {
            $table->id();
            $table->string('program_rev', 40);
            $table->string('tool_code', 40);
            $table->string('metric', 20);
            $table->double('lower_limit')->nullable();
            $table->double('upper_limit')->nullable();
            $table->string('unit', 20)->nullable();
            $table->string('note', 255)->nullable();
            $table->timestamps();
            $table->unique(['program_rev', 'tool_code', 'metric']);
        });

        Schema::create('analysis_runs', function (Blueprint $table) {
            $table->id();
            $table->date('prod_date');
            $table->string('scope', 10); // shift1 | shift2 | day
            $table->string('model', 40)->default('*');
            $table->dateTime('window_start');
            $table->dateTime('window_end');
            $table->string('program_rev', 40)->nullable();
            $table->unsignedInteger('parts_count')->default(0);
            $table->unsignedInteger('ok_count')->default(0);
            $table->unsignedInteger('ng_count')->default(0);
            $table->unsignedInteger('okstar_count')->default(0);
            $table->unsignedInteger('unknown_count')->default(0);
            $table->double('yield_pct')->nullable();
            $table->string('status', 12)->default('normal'); // normal | perhatian | kritis | kosong
            $table->unsignedInteger('anomaly_count')->default(0);
            $table->string('baseline_mode', 20)->nullable();
            $table->longText('baseline_info')->nullable();
            $table->longText('summary')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->timestamps();
            $table->unique(['prod_date', 'scope', 'model']);
        });

        Schema::create('analysis_stats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('run_id')->constrained('analysis_runs')->cascadeOnDelete();
            $table->string('tool_code', 40);
            $table->string('metric', 20);
            $table->string('column_name', 40);
            $table->unsignedInteger('n')->default(0);
            $table->unsignedInteger('n_parts')->default(0);
            $table->double('mean')->nullable();
            $table->double('std')->nullable();
            $table->double('min')->nullable();
            $table->double('max')->nullable();
            $table->double('ucl')->nullable();
            $table->double('lcl')->nullable();
            $table->double('lower_limit')->nullable();
            $table->double('upper_limit')->nullable();
            $table->double('cpk')->nullable();
            $table->double('near_pct')->nullable();
            $table->unsignedInteger('fail_count')->nullable();
            $table->unsignedInteger('out_of_limit')->nullable();
            $table->unsignedInteger('spike_count')->default(0);
            $table->longText('extra')->nullable();
            $table->index(['run_id', 'tool_code']);
        });

        Schema::create('anomalies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('run_id')->constrained('analysis_runs')->cascadeOnDelete();
            $table->date('prod_date');
            $table->string('scope', 10);
            $table->string('model', 40)->default('*');
            $table->string('rule_code', 4);
            $table->string('rule_name', 60);
            $table->string('severity', 10); // info | warning | critical
            $table->string('tool_code', 40)->nullable();
            $table->string('metric', 20)->nullable();
            $table->string('title', 255);
            $table->text('message');
            $table->string('suspected_cause', 255)->nullable();
            $table->dateTime('occurred_at')->nullable();
            $table->unsignedInteger('value_count')->nullable();
            $table->longText('details')->nullable();
            $table->timestamps();
            $table->index(['prod_date', 'scope', 'model']);
        });

        Schema::create('exports', function (Blueprint $table) {
            $table->id();
            $table->date('prod_date');
            $table->string('scope', 10);
            $table->string('model', 40)->default('*');
            $table->string('format', 8);
            $table->string('file_name', 255);
            $table->string('file_path', 500);
            $table->unsignedBigInteger('file_size')->default(0);
            $table->unsignedInteger('parts_count')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exports');
        Schema::dropIfExists('anomalies');
        Schema::dropIfExists('analysis_stats');
        Schema::dropIfExists('analysis_runs');
        Schema::dropIfExists('thresholds');
        Schema::dropIfExists('parts');
        Schema::dropIfExists('uploads');
    }
};
