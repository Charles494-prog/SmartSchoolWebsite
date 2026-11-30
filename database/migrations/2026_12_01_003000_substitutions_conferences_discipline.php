<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 12: teacher substitution, parent-teacher conferences and discipline records. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teacher_absences', function (Blueprint $t) {
            $t->id();
            $t->foreignId('teacher_id')->constrained('users')->cascadeOnDelete();
            $t->date('date');
            $t->string('reason', 200)->nullable();
            $t->foreignId('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['teacher_id', 'date']);
            $t->index('date');
        });

        Schema::create('substitutions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('teacher_absence_id')->constrained()->cascadeOnDelete();
            $t->foreignId('schedule_slot_id')->constrained()->cascadeOnDelete();
            $t->foreignId('class_subject_id')->constrained()->cascadeOnDelete();
            $t->foreignId('substitute_id')->constrained('users')->cascadeOnDelete();
            $t->date('date');
            $t->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('note', 200)->nullable();
            $t->timestamps();
            $t->unique(['schedule_slot_id', 'date']);
            $t->index(['substitute_id', 'date']);
            $t->index(['class_subject_id', 'date']);
        });

        Schema::create('conference_slots', function (Blueprint $t) {
            $t->id();
            $t->foreignId('teacher_id')->constrained('users')->cascadeOnDelete();
            $t->dateTime('starts_at');
            $t->dateTime('ends_at');
            $t->string('location', 120)->nullable();
            $t->foreignId('booked_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('student_id')->nullable()->constrained()->nullOnDelete();
            $t->string('topic', 200)->nullable();
            $t->dateTime('booked_at')->nullable();
            $t->dateTime('reminded_at')->nullable();
            $t->timestamps();
            $t->index(['teacher_id', 'starts_at']);
            $t->index(['booked_by', 'starts_at']);
            $t->index(['starts_at', 'reminded_at']);
        });

        Schema::create('discipline_incidents', function (Blueprint $t) {
            $t->id();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->dateTime('occurred_at');
            $t->string('category', 30);
            $t->string('location', 120)->nullable();
            $t->text('description');                  // encrypted
            $t->string('sanction', 30)->nullable();
            $t->text('sanction_details')->nullable(); // encrypted
            $t->date('sanction_from')->nullable();
            $t->date('sanction_until')->nullable();
            $t->string('status', 20)->default('open'); // open, resolved
            $t->text('parent_summary')->nullable();   // the only text a parent sees, once resolved
            $t->dateTime('resolved_at')->nullable();
            $t->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['student_id', 'status']);
            $t->index(['status', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discipline_incidents');
        Schema::dropIfExists('conference_slots');
        Schema::dropIfExists('substitutions');
        Schema::dropIfExists('teacher_absences');
    }
};
