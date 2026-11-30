<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Phase 13: daily database snapshot, archive tables for closed school years, and two missing composite indexes. */
return new class extends Migration
{
    /** Heavy tables that can be archived per closed school year. */
    private const ARCHIVABLE = ['attendance_records', 'audit_logs'];

    private const INDEXES = [
        'audit_logs' => [['action', 'created_at']],          // retention prune + archive filters
        'attendance_records' => [['student_id', 'date']],    // per-student attendance and archive range
    ];

    public function up(): void
    {
        Schema::create('db_health', function (Blueprint $t) {
            $t->id();
            $t->string('table_name', 64);
            $t->unsignedBigInteger('row_count')->default(0);
            $t->unsignedBigInteger('size_bytes')->nullable();
            $t->json('missing_indexes')->nullable();
            $t->timestamp('checked_at')->index();
            $t->index(['table_name', 'checked_at']);
        });

        Schema::create('archive_runs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_year_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->json('counts')->nullable();
            $t->timestamp('restored_at')->nullable();
            $t->timestamps();
            $t->index(['school_year_id', 'restored_at']);
        });

        foreach (self::ARCHIVABLE as $table) {
            // Same columns as the live table (no constraints), plus which run moved the row.
            DB::statement("CREATE TABLE {$table}_archive AS SELECT * FROM {$table} WHERE 1 = 0");
            Schema::table("{$table}_archive", function (Blueprint $t) {
                $t->unsignedBigInteger('archive_run_id')->nullable()->index();
            });
        }

        foreach (self::INDEXES as $table => $sets) {
            Schema::table($table, function (Blueprint $t) use ($table, $sets) {
                foreach ($sets as $cols) {
                    if (Schema::hasColumns($table, $cols) && ! Schema::hasIndex($table, $cols)) {
                        $t->index($cols, $table.'_'.implode('_', $cols).'_perf');
                    }
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => $sets) {
            foreach ($sets as $cols) {
                $name = $table.'_'.implode('_', $cols).'_perf';
                if (Schema::hasIndex($table, $name)) {
                    Schema::table($table, fn (Blueprint $t) => $t->dropIndex($name));
                }
            }
        }
        foreach (self::ARCHIVABLE as $table) {
            Schema::dropIfExists("{$table}_archive");
        }
        Schema::dropIfExists('archive_runs');
        Schema::dropIfExists('db_health');
    }
};
