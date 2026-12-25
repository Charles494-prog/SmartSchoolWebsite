<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Section 1.11: identifier registry (LRN is just one entry), ID patterns with no-reuse sequences. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('identifier_types', function (Blueprint $t) {
            $t->id();
            $t->string('key', 40)->unique();
            $t->string('label', 80);
            $t->string('applies_to', 20)->default('student'); // student, staff, guardian
            $t->boolean('is_required')->default(false);
            $t->string('required_at', 20)->default('enrollment'); // application, enrollment, forms
            $t->unsignedSmallInteger('min_length')->nullable();
            $t->unsignedSmallInteger('max_length')->nullable();
            $t->boolean('digits_only')->default(false);
            $t->string('pattern', 190)->nullable();
            $t->string('checksum', 20)->nullable(); // luhn, mod11, or null
            $t->string('unique_scope', 20)->default('system'); // system, school_year, none
            $t->boolean('show_on_id_card')->default(false);
            $t->boolean('show_on_forms')->default(true);
            $t->string('help', 190)->nullable();
            $t->boolean('is_active')->default(true);
            $t->unsignedSmallInteger('sort_order')->default(0);
            $t->timestamps();
        });

        Schema::create('person_identifiers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('identifier_type_id')->constrained()->cascadeOnDelete();
            $t->morphs('person');
            $t->string('value', 64);
            $t->foreignId('school_year_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->unique(['identifier_type_id', 'person_type', 'person_id'], 'person_identifiers_type_person_unique');
            $t->index(['identifier_type_id', 'value']);
        });

        Schema::create('id_sequences', function (Blueprint $t) {
            $t->id();
            $t->string('scope', 80)->unique(); // e.g. student:2026
            $t->unsignedBigInteger('last_value')->default(0);
            $t->timestamps();
        });

        // Philippines pack is the default for existing installs: LRN, 12 digits.
        $now = now();
        DB::table('identifier_types')->insert([
            'key' => 'lrn', 'label' => 'LRN', 'applies_to' => 'student', 'is_required' => false, 'required_at' => 'forms',
            'min_length' => 12, 'max_length' => 12, 'digits_only' => true, 'unique_scope' => 'system', 'show_on_id_card' => true,
            'show_on_forms' => true, 'help' => 'DepEd Learner Reference Number (12 digits)', 'is_active' => true, 'sort_order' => 1,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $lrn = DB::table('identifier_types')->where('key', 'lrn')->value('id');
        DB::table('students')->whereNotNull('lrn')->where('lrn', '!=', '')->orderBy('id')->each(function ($s) use ($lrn, $now) {
            DB::table('person_identifiers')->insert(['identifier_type_id' => $lrn, 'person_type' => 'App\\Models\\Student', 'person_id' => $s->id, 'value' => $s->lrn, 'created_at' => $now, 'updated_at' => $now]);
        });
        // Seed the student sequence from existing numbers so nothing is ever reused.
        DB::table('students')->select('student_no')->get()->each(function ($s) use ($now) {
            if (preg_match('/^(\d{4})-(\d+)$/', (string) $s->student_no, $m)) {
                $scope = 'student:'.$m[1];
                $cur = (int) DB::table('id_sequences')->where('scope', $scope)->value('last_value');
                if ((int) $m[2] > $cur) {
                    DB::table('id_sequences')->updateOrInsert(['scope' => $scope], ['last_value' => (int) $m[2], 'updated_at' => $now, 'created_at' => $now]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('id_sequences');
        Schema::dropIfExists('person_identifiers');
        Schema::dropIfExists('identifier_types');
    }
};
