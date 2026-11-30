<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 11b: source data the remaining forms need (core values ratings, height and weight),
 * the review step for submitted forms (approve / return with a comment, lock, unlock),
 * and the SF5, SF5 Kinder, SF8, SF3 and E-Class Record definitions.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('core_value_ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('section_id')->constrained()->cascadeOnDelete();
            $table->foreignId('school_year_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('term');
            $table->string('behavior', 30);                 // key from App\Services\Forms\CoreValues::BEHAVIORS
            $table->string('rating', 2);                    // AO | SO | RO | NO
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['student_id', 'section_id', 'term', 'behavior']);
            $table->index(['section_id', 'term']);
        });

        Schema::create('learner_measurements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('school_year_id')->nullable()->constrained()->nullOnDelete();
            $table->string('checkpoint', 10);               // baseline | endline
            $table->date('measured_on');
            $table->decimal('weight_kg', 5, 2);
            $table->decimal('height_cm', 5, 1);
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['student_id', 'school_year_id', 'checkpoint']);
        });

        Schema::table('generated_forms', function (Blueprint $table) {
            $table->foreignId('reviewed_by')->nullable()->after('approved_at')->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');
            $table->text('review_comment')->nullable()->after('reviewed_at');
            $table->timestamp('locked_at')->nullable()->after('review_comment');
            $table->index('status');
        });

        $now = now();
        $defs = [
            ['sf5', 'SF5 Report on Promotion', 'section', 'year', 'xlsx', 'sf5.xlsx'],
            ['sf8', 'SF8 Health and Nutrition', 'section', 'checkpoint', 'xlsx', 'sf8.xlsx'],
            ['sf3', 'SF3 Books Issued and Returned', 'section', 'year', 'pdf', null],
            ['ecr', 'E-Class Record', 'class', 'term', 'xlsx', null],
        ];
        foreach ($defs as [$code, $name, $scope, $period, $format, $tpl]) {
            $id = DB::table('form_definitions')->insertGetId(['code' => $code, 'name' => $name, 'area' => 'teacher', 'scope' => $scope,
                'period_type' => $period, 'format' => $format, 'active' => true, 'created_at' => $now, 'updated_at' => $now]);
            DB::table('form_versions')->insert(['form_definition_id' => $id, 'version' => 'SY 2026-2027', 'template_path' => $tpl,
                'is_current' => true, 'created_at' => $now, 'updated_at' => $now]);
        }
        DB::table('data_catalog')->whereIn('key', ['core_values', 'height_weight_bmi', 'promotion'])->delete();
        DB::table('data_catalog')->insert([
            ['key' => 'core_values', 'label' => 'Core values ratings', 'entity' => 'learner', 'source' => 'core_value_ratings', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'height_weight_bmi', 'label' => 'Height, weight and BMI', 'entity' => 'learner', 'source' => 'learner_measurements', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'promotion', 'label' => 'Action taken and failed learning areas', 'entity' => 'learner', 'source' => 'Grading::reportCard + enrollments.status', 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        DB::table('data_catalog')->where('key', 'promotion')->delete();
        $ids = DB::table('form_definitions')->whereIn('code', ['sf5', 'sf8', 'sf3', 'ecr'])->pluck('id');
        DB::table('generated_forms')->whereIn('form_definition_id', $ids)->delete();
        DB::table('form_definitions')->whereIn('id', $ids)->delete();
        Schema::table('generated_forms', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropColumn(['reviewed_at', 'review_comment', 'locked_at']);
        });
        Schema::dropIfExists('learner_measurements');
        Schema::dropIfExists('core_value_ratings');
    }
};
