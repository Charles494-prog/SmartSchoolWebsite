<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 6: scholarship programs + applications, and room reservations. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scholarships', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120);
            $t->string('sponsor', 120)->nullable();
            $t->text('description')->nullable();
            $t->text('requirements')->nullable();
            $t->foreignId('discount_id')->nullable()->constrained()->nullOnDelete(); // what Finance applies once approved
            $t->unsignedSmallInteger('slots')->nullable(); // null = no limit
            $t->date('opens_on')->nullable();
            $t->date('closes_on')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->index('is_active');
        });

        Schema::create('scholarship_applications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('scholarship_id')->constrained()->cascadeOnDelete();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->foreignId('school_year_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('applied_by')->nullable()->constrained('users')->nullOnDelete();
            $t->text('reason');
            $t->string('status', 12)->default('pending'); // pending, approved, rejected, withdrawn
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->string('decision_note', 500)->nullable();
            $t->timestamps();
            $t->unique(['scholarship_id', 'student_id', 'school_year_id'], 'scholarship_apps_unique');
            $t->index(['status', 'created_at']);
            $t->index('student_id');
        });

        Schema::create('room_bookings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('room_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->date('date');
            $t->time('starts_at');
            $t->time('ends_at');
            $t->string('purpose', 200);
            $t->unsignedSmallInteger('attendees')->nullable();
            $t->string('status', 12)->default('pending'); // pending, approved, rejected, cancelled
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->string('decision_note', 500)->nullable();
            $t->timestamps();
            $t->index(['room_id', 'date', 'status']);
            $t->index(['status', 'date']);
            $t->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('room_bookings');
        Schema::dropIfExists('scholarship_applications');
        Schema::dropIfExists('scholarships');
    }
};
