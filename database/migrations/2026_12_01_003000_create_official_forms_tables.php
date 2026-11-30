<?php

use App\Services\Forms\DataCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Phase 11: official forms engine (definitions, template versions, generated outputs, named data fields). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('form_definitions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();          // sf2, sf1, sf9 …
            $table->string('name');
            $table->string('area', 20)->default('teacher'); // teacher | school | student
            $table->string('scope', 20)->default('section'); // section | class
            $table->string('period_type', 20);              // month | term | year
            $table->string('format', 10);                   // xlsx | pdf
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('form_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('form_definition_id')->constrained()->cascadeOnDelete();
            $table->string('version', 40);
            $table->string('template_path')->nullable();    // relative to resources/form-templates
            $table->json('field_map')->nullable();
            $table->boolean('is_current')->default(true);
            $table->timestamps();
            $table->index(['form_definition_id', 'is_current']);
        });

        Schema::create('generated_forms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('form_definition_id')->constrained();
            $table->foreignId('form_version_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('section_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('class_subject_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('school_year_id')->nullable()->constrained()->nullOnDelete();
            $table->string('period', 20);                   // 2026-11 | term-1 | year
            $table->string('status', 20)->default('draft'); // draft | submitted | approved
            $table->string('file_path');
            $table->string('checksum', 64);
            $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->index(['section_id', 'form_definition_id', 'period']);
            $table->index(['class_subject_id', 'form_definition_id']);
        });

        Schema::create('data_catalog', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique();
            $table->string('label');
            $table->string('entity', 20)->default('learner');
            $table->string('source');                       // where the value comes from
            $table->timestamps();
        });

        $now = now();
        DB::table('form_definitions')->insert(array_map(fn ($d) => array_combine(['code', 'name', 'scope', 'period_type', 'format'], $d) + ['area' => 'teacher', 'active' => true, 'created_at' => $now, 'updated_at' => $now], [
            ['sf2', 'SF2 Daily Attendance Report', 'section', 'month', 'xlsx'],
            ['sf1', 'SF1 School Register', 'section', 'year', 'pdf'],
            ['sf9', 'SF9 Report Card (class workbook)', 'section', 'term', 'xlsx'],
        ]));
        foreach (['sf2' => 'sf2.xlsx', 'sf1' => null, 'sf9' => 'sf9-*.xlsx'] as $code => $tpl) {
            DB::table('form_versions')->insert(['form_definition_id' => DB::table('form_definitions')->where('code', $code)->value('id'),
                'version' => 'SY 2026-2027', 'template_path' => $tpl, 'is_current' => true, 'created_at' => $now, 'updated_at' => $now]);
        }
        foreach (DataCatalog::FIELDS as $key => [$label, $entity, $source]) {
            DB::table('data_catalog')->insert(compact('key', 'label', 'entity', 'source') + ['created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('data_catalog');
        Schema::dropIfExists('generated_forms');
        Schema::dropIfExists('form_versions');
        Schema::dropIfExists('form_definitions');
    }
};
