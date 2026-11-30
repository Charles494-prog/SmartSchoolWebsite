<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tertiary (college) model: programs, majors/minors, unit-based courses, curricula and enlistments. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('programs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $t->string('code', 20)->unique();
            $t->string('name', 150);
            $t->string('cmo_reference', 80)->nullable();
            $t->unsignedTinyInteger('years')->default(4);
            $t->decimal('lecture_rate', 10, 2)->nullable();
            $t->decimal('lab_rate', 10, 2)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        // A major belongs to one program; a minor may be offered to students of any program (program_id null).
        Schema::create('program_majors', function (Blueprint $t) {
            $t->id();
            $t->foreignId('program_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('kind', 10)->default('major')->index();
            $t->string('code', 20);
            $t->string('name', 150);
            $t->timestamps();
            $t->unique(['program_id', 'code']);
        });

        Schema::create('courses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $t->string('code', 20)->unique();
            $t->string('title', 150);
            $t->decimal('lecture_units', 4, 1)->default(0);
            $t->decimal('lab_units', 4, 1)->default(0);
            $t->decimal('contact_hours', 4, 1)->default(0);
            $t->boolean('credited')->default(true);
            $t->string('type', 10)->default('core')->index();
            $t->timestamps();
        });

        Schema::create('course_requisites', function (Blueprint $t) {
            $t->id();
            $t->foreignId('course_id')->constrained()->cascadeOnDelete();
            $t->foreignId('requisite_id')->constrained('courses')->cascadeOnDelete();
            $t->string('kind', 4)->default('pre');
            $t->timestamps();
            $t->unique(['course_id', 'requisite_id']);
        });

        Schema::create('curricula', function (Blueprint $t) {
            $t->id();
            $t->foreignId('program_id')->constrained()->cascadeOnDelete();
            $t->string('name', 100);
            $t->unsignedSmallInteger('effective_year');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['program_id', 'effective_year']);
        });

        // program_major_id null = common to every student of the program; otherwise the major's or minor's block.
        Schema::create('curriculum_courses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('curriculum_id')->constrained('curricula')->cascadeOnDelete();
            $t->foreignId('course_id')->constrained()->cascadeOnDelete();
            $t->foreignId('program_major_id')->nullable()->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('year_level');
            $t->unsignedTinyInteger('term');   // 1..n, 9 = summer
            $t->unsignedSmallInteger('position')->default(0);
            $t->timestamps();
            $t->unique(['curriculum_id', 'course_id', 'program_major_id'], 'curriculum_course_block_unique');
            $t->index(['curriculum_id', 'year_level', 'term']);
        });

        Schema::table('enrollments', function (Blueprint $t) {
            $t->foreignId('program_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('program_major_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('minor_id')->nullable()->constrained('program_majors')->nullOnDelete();
            $t->foreignId('curriculum_id')->nullable()->constrained('curricula')->nullOnDelete();
        });

        Schema::create('enlistments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('enrollment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('course_id')->constrained()->restrictOnDelete();
            $t->unsignedTinyInteger('term');
            $t->decimal('grade', 5, 2)->nullable();      // 0-100, shown through the grading scale
            $t->string('grade_code', 4)->nullable();     // INC, DRP, W
            $t->timestamps();
            $t->unique(['enrollment_id', 'course_id', 'term']);
            $t->index('course_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enlistments');
        Schema::table('enrollments', function (Blueprint $t) {
            $t->dropConstrainedForeignId('curriculum_id');
            $t->dropConstrainedForeignId('minor_id');
            $t->dropConstrainedForeignId('program_major_id');
            $t->dropConstrainedForeignId('program_id');
        });
        Schema::dropIfExists('curriculum_courses');
        Schema::dropIfExists('curricula');
        Schema::dropIfExists('course_requisites');
        Schema::dropIfExists('courses');
        Schema::dropIfExists('program_majors');
        Schema::dropIfExists('programs');
    }
};
