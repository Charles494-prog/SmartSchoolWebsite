<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Whether the student's own account may pay fees (the student chooses: parent, me, or both). Default: yes. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', fn (Blueprint $t) => $t->boolean('student_can_pay')->default(true));
    }

    public function down(): void
    {
        Schema::table('students', fn (Blueprint $t) => $t->dropColumn('student_can_pay'));
    }
};
