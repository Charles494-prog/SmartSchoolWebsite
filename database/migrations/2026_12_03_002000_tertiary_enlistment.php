<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 12 – college enlistment: per-program mode (block / self / mixed), enlistment window, unit limits and approvals;
 * course offerings (sections with schedule and seats), elective groups, and enlistment status / wait-list.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('programs', function (Blueprint $t) {
            $t->string('enlistment_mode', 10)->default('block');          // block | self | mixed
            $t->decimal('min_units', 4, 1)->nullable();                   // null = school setting
            $t->decimal('max_units', 4, 1)->nullable();
            $t->string('approval', 12)->default('none');                  // none | adviser | dean | both
            $t->foreignId('adviser_id')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('enlistment_opens_at')->nullable();
            $t->dateTime('enlistment_closes_at')->nullable();
        });

        Schema::create('elective_groups', function (Blueprint $t) {
            $t->id();
            $t->foreignId('curriculum_id')->constrained('curricula')->cascadeOnDelete();
            $t->string('name', 100);
            $t->unsignedTinyInteger('pick')->default(1);                  // how many courses a student takes from the group
            $t->timestamps();
        });

        Schema::table('curriculum_courses', function (Blueprint $t) {
            $t->foreignId('elective_group_id')->nullable()->constrained()->nullOnDelete();
        });

        Schema::create('course_offerings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('course_id')->constrained()->cascadeOnDelete();
            $t->foreignId('school_year_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedTinyInteger('term');
            $t->string('code', 30);                                        // e.g. BSIT 1-A
            $t->foreignId('program_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedTinyInteger('year_level')->nullable();
            $t->string('block_code', 30)->nullable();                      // offerings sharing a block code are taken together
            $t->unsignedSmallInteger('capacity')->default(40);
            $t->unsignedSmallInteger('taken')->default(0);                 // seats held (enlisted + pending); changed only by App\Services\Seats
            $t->foreignId('teacher_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('room', 50)->nullable();
            $t->string('days', 7)->nullable();                             // letters M T W H F S U
            $t->time('starts_at')->nullable();
            $t->time('ends_at')->nullable();
            $t->timestamps();
            $t->index(['school_year_id', 'term', 'course_id']);
            $t->index(['school_year_id', 'term', 'block_code']);
        });

        Schema::table('enlistments', function (Blueprint $t) {
            $t->foreignId('course_offering_id')->nullable()->constrained()->nullOnDelete();
            $t->string('status', 12)->default('enlisted')->index();      // enlisted | pending | waitlisted
            $t->string('approval_step', 8)->nullable();                    // adviser | dean while pending
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();
            $t->index(['course_offering_id', 'status']);
        });

        // Backfill: existing programs are block-scheduled with no approvals; existing enlistments are final.
        DB::table('programs')->update(['enlistment_mode' => 'block', 'approval' => 'none']);
        DB::table('enlistments')->update(['status' => 'enlisted']);
    }

    public function down(): void
    {
        Schema::table('enlistments', function (Blueprint $t) {
            $t->dropIndex(['course_offering_id', 'status']);
            $t->dropIndex(['status']);
            $t->dropConstrainedForeignId('approved_by');
            $t->dropConstrainedForeignId('course_offering_id');
            $t->dropColumn(['status', 'approval_step', 'approved_at']);
        });
        Schema::dropIfExists('course_offerings');
        Schema::table('curriculum_courses', fn (Blueprint $t) => $t->dropConstrainedForeignId('elective_group_id'));
        Schema::dropIfExists('elective_groups');
        Schema::table('programs', function (Blueprint $t) {
            $t->dropConstrainedForeignId('adviser_id');
            $t->dropColumn(['enlistment_mode', 'min_units', 'max_units', 'approval', 'enlistment_opens_at', 'enlistment_closes_at']);
        });
    }
};
