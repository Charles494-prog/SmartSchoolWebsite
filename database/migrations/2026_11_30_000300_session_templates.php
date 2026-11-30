<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Section 1.3: class schedule models (morning / afternoon / whole day) with configurable breaks. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('session_templates', function (Blueprint $t) {
            $t->id();
            $t->string('name', 60);
            $t->string('day_start', 5)->default('07:30');
            $t->string('day_end', 5)->default('17:00');
            $t->unsignedSmallInteger('period_minutes')->default(60);
            $t->json('breaks')->nullable();          // [{name, start, end}]
            $t->boolean('is_default')->default(false);
            $t->timestamps();
        });
        Schema::table('grade_levels', function (Blueprint $t) {
            $t->foreignId('session_template_id')->nullable()->after('terms')->constrained()->nullOnDelete();
            $t->json('break_overrides')->nullable()->after('session_template_id');
        });
        // The old fixed day becomes the default "Whole day" template, so existing timetables stay valid.
        $id = DB::table('session_templates')->insertGetId([
            'name' => 'Whole day', 'day_start' => '07:30', 'day_end' => '17:00', 'period_minutes' => 60,
            'breaks' => json_encode([['name' => 'Recess', 'start' => '09:30', 'end' => '09:45'], ['name' => 'Lunch', 'start' => '11:45', 'end' => '13:00']]),
            'is_default' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('grade_levels')->update(['session_template_id' => $id]);
    }

    public function down(): void
    {
        Schema::table('grade_levels', function (Blueprint $t) {
            $t->dropConstrainedForeignId('session_template_id');
            $t->dropColumn('break_overrides');
        });
        Schema::dropIfExists('session_templates');
    }
};
