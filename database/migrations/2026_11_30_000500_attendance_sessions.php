<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Section 3: per-subject attendance sessions with a grace period (manual checklist or QR). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_sessions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('class_subject_id')->constrained()->cascadeOnDelete();
            $t->foreignId('teacher_id')->nullable()->constrained('users')->nullOnDelete();
            $t->date('date');
            $t->dateTime('started_at');
            $t->unsignedSmallInteger('grace_minutes')->default(10);
            $t->string('mode', 10)->default('manual'); // manual, qr
            $t->dateTime('closed_at')->nullable();
            $t->timestamps();
            $t->index(['class_subject_id', 'date']);
        });
        Schema::table('attendance_records', function (Blueprint $t) {
            $t->foreignId('attendance_session_id')->nullable()->after('class_subject_id')->constrained()->nullOnDelete();
            $t->index(['class_subject_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::table('attendance_records', function (Blueprint $t) {
            $t->dropIndex(['class_subject_id', 'date']);
            $t->dropConstrainedForeignId('attendance_session_id');
        });
        Schema::dropIfExists('attendance_sessions');
    }
};
