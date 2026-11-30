<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Section 1.7 / 2: departments (DepEd learning areas or CHED colleges/programs) with heads, and a two-step grade approval. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $t) {
            $t->id();
            $t->string('name', 100);
            $t->string('kind', 20)->default('area'); // area (DepEd learning area), college, department, program
            $t->foreignId('parent_id')->nullable()->constrained('departments')->nullOnDelete();
            $t->foreignId('head_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index('head_id');
        });
        Schema::table('subjects', fn (Blueprint $t) => $t->foreignId('department_id')->nullable()->after('grade_level_id')->constrained()->nullOnDelete());
        Schema::table('grade_submissions', function (Blueprint $t) {
            $t->string('stage', 10)->default('final')->after('status'); // head = waiting for the department head, final = waiting for principal/registrar
            $t->foreignId('head_approved_by')->nullable()->after('approved_by')->constrained('users')->nullOnDelete();
            $t->timestamp('head_approved_at')->nullable()->after('head_approved_by');
            $t->index(['status', 'stage']);
        });
    }

    public function down(): void
    {
        Schema::table('grade_submissions', function (Blueprint $t) {
            $t->dropIndex(['status', 'stage']);
            $t->dropConstrainedForeignId('head_approved_by');
            $t->dropColumn(['stage', 'head_approved_at']);
        });
        Schema::table('subjects', fn (Blueprint $t) => $t->dropConstrainedForeignId('department_id'));
        Schema::dropIfExists('departments');
    }
};
