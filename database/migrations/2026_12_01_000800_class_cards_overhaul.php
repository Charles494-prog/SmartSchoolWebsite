<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 8: class cards overhaul. Sections (units/weeks) that hold posts in a set order, prerequisites,
 * availability windows, access codes, quiz attempt rules, completion certificates, and card export/import
 * (an import into a class needs approval from the department head, principal or dean).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('course_sections', function (Blueprint $t) {
            $t->id();
            $t->foreignId('class_subject_id')->constrained()->cascadeOnDelete();
            $t->string('title', 150);
            $t->string('summary', 1000)->nullable();
            $t->unsignedInteger('position')->default(0);
            $t->boolean('hidden')->default(false);
            $t->timestamps();
            $t->index(['class_subject_id', 'position']);
        });

        Schema::table('assignments', function (Blueprint $t) {
            $t->foreignId('course_section_id')->nullable()->after('class_subject_id')->constrained()->nullOnDelete();
            $t->unsignedInteger('position')->default(0)->after('course_section_id');
            $t->dateTime('available_from')->nullable();
            $t->dateTime('available_until')->nullable();
            $t->text('access_code')->nullable(); // encrypted
            $t->string('attempt_grading', 10)->default('highest'); // highest, latest, first, average
            $t->unsignedSmallInteger('attempt_cooldown')->nullable(); // minutes between quiz attempts
            $t->index(['class_subject_id', 'course_section_id', 'position'], 'assignments_card_order');
        });

        Schema::create('item_prerequisites', function (Blueprint $t) {
            $t->id();
            $t->foreignId('assignment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('requires_assignment_id')->constrained('assignments')->cascadeOnDelete();
            $t->unsignedTinyInteger('min_percent')->nullable(); // null = only needs to be turned in
            $t->timestamps();
            $t->unique(['assignment_id', 'requires_assignment_id']);
            $t->index('requires_assignment_id');
        });

        Schema::table('class_subjects', function (Blueprint $t) {
            $t->unsignedTinyInteger('certificate_min_percent')->nullable(); // null = no certificate for this class
        });

        Schema::create('certificates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('class_subject_id')->constrained()->cascadeOnDelete();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->string('serial', 20)->unique();
            $t->decimal('percent', 5, 2);
            $t->dateTime('issued_at');
            $t->dateTime('revoked_at')->nullable();
            $t->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['class_subject_id', 'student_id']);
        });

        Schema::create('card_packages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('class_subject_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('title', 150);
            $t->unsignedInteger('item_count')->default(0);
            $t->longText('payload'); // JSON, no student data
            $t->timestamps();
            $t->index('created_by');
        });

        Schema::create('card_imports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('class_subject_id')->constrained()->cascadeOnDelete();
            $t->foreignId('card_package_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('title', 150);
            $t->unsignedInteger('item_count')->default(0);
            $t->longText('payload');
            $t->string('status', 12)->default('pending'); // pending, applied, rejected
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('reviewed_at')->nullable();
            $t->string('note', 1000)->nullable();
            $t->timestamps();
            $t->index(['status', 'class_subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('card_imports');
        Schema::dropIfExists('card_packages');
        Schema::dropIfExists('certificates');
        Schema::table('class_subjects', fn (Blueprint $t) => $t->dropColumn('certificate_min_percent'));
        Schema::dropIfExists('item_prerequisites');
        Schema::table('assignments', function (Blueprint $t) {
            $t->dropIndex('assignments_card_order');
            $t->dropConstrainedForeignId('course_section_id');
            $t->dropColumn(['position', 'available_from', 'available_until', 'access_code', 'attempt_grading', 'attempt_cooldown']);
        });
    }
};
