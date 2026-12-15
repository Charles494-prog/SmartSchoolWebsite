<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assignments', function (Blueprint $t) {
            $t->json('quiz_parts')->nullable();
            $t->boolean('quiz_allow_back')->default(true);
        });
        Schema::table('quiz_questions', function (Blueprint $t) {
            $t->unsignedSmallInteger('part')->default(0);
        });
        Schema::table('quiz_attempts', function (Blueprint $t) {
            $t->unsignedSmallInteger('part_reached')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('quiz_attempts', fn (Blueprint $t) => $t->dropColumn('part_reached'));
        Schema::table('quiz_questions', fn (Blueprint $t) => $t->dropColumn('part'));
        Schema::table('assignments', fn (Blueprint $t) => $t->dropColumn(['quiz_parts', 'quiz_allow_back']));
    }
};
