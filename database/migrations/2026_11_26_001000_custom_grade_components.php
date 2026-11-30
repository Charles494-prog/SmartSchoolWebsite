<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Grade categories beyond the built-in four (written work, performance tasks, exam, attendance),
 * e.g. "Culminating activity". School-wide or for one grade level. Their weights live in extra_weights;
 * a class can also have weights for one grading period only (term_weights).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grade_components', function (Blueprint $t) {
            $t->id();
            $t->string('key', 8)->unique();
            $t->string('label', 60);
            $t->foreignId('grade_level_id')->nullable()->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('sort_order')->default(0);
            $t->timestamps();
        });
        foreach (['subjects', 'class_subjects', 'grading_requests'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->json('extra_weights')->nullable());
        }
        Schema::table('class_subjects', fn (Blueprint $t) => $t->json('term_weights')->nullable());
        Schema::table('grading_requests', fn (Blueprint $t) => $t->unsignedTinyInteger('term')->nullable());
        Schema::table('assessments', fn (Blueprint $t) => $t->string('component', 8)->change());
        Schema::table('assignments', fn (Blueprint $t) => $t->string('component', 8)->nullable()->change());
    }

    public function down(): void
    {
        Schema::table('grading_requests', fn (Blueprint $t) => $t->dropColumn('term'));
        Schema::table('class_subjects', fn (Blueprint $t) => $t->dropColumn('term_weights'));
        foreach (['subjects', 'class_subjects', 'grading_requests'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('extra_weights'));
        }
        Schema::dropIfExists('grade_components');
    }
};
