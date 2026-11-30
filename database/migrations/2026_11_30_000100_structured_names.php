<?php

use App\Support\PersonName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Section 6: first/middle/last/suffix for every person. Existing names are split; unclear ones are flagged. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['users', 'guardians'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->string('first_name', 80)->nullable()->after('name');
                $t->string('middle_name', 80)->nullable()->after('first_name');
                $t->string('last_name', 80)->nullable()->after('middle_name');
                $t->string('suffix', 10)->nullable()->after('last_name');
                $t->boolean('no_middle_name')->default(false)->after('suffix');
                $t->boolean('name_needs_review')->default(false)->after('no_middle_name');
                $t->index(['last_name', 'first_name']);
            });
            DB::table($table)->orderBy('id')->each(function ($r) use ($table) {
                [$f, $m, $l, $s, $amb] = PersonName::split((string) $r->name);
                DB::table($table)->where('id', $r->id)->update(['first_name' => $f, 'middle_name' => $m, 'last_name' => $l, 'suffix' => $s, 'name_needs_review' => $amb]);
            });
        }
        Schema::table('guardians', fn (Blueprint $t) => $t->string('maiden_name', 80)->nullable()->after('suffix'));
        Schema::table('employees', function (Blueprint $t) {
            $t->string('middle_name', 80)->nullable()->after('first_name');
            $t->string('suffix', 10)->nullable()->after('last_name');
            $t->boolean('no_middle_name')->default(false)->after('suffix');
            $t->index(['last_name', 'first_name']);
        });
        foreach (['students', 'applications'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->boolean('no_middle_name')->default(false)->after('suffix'));
        }
        Schema::table('applications', function (Blueprint $t) {
            $t->string('guardian_first_name', 80)->nullable()->after('guardian_name');
            $t->string('guardian_middle_name', 80)->nullable()->after('guardian_first_name');
            $t->string('guardian_last_name', 80)->nullable()->after('guardian_middle_name');
            $t->string('guardian_suffix', 10)->nullable()->after('guardian_last_name');
        });
        DB::table('applications')->orderBy('id')->each(function ($r) {
            [$f, $m, $l, $s] = PersonName::split((string) $r->guardian_name);
            DB::table('applications')->where('id', $r->id)->update(['guardian_first_name' => $f, 'guardian_middle_name' => $m, 'guardian_last_name' => $l, 'guardian_suffix' => $s]);
        });
    }

    public function down(): void
    {
        Schema::table('applications', fn (Blueprint $t) => $t->dropColumn(['guardian_first_name', 'guardian_middle_name', 'guardian_last_name', 'guardian_suffix', 'no_middle_name']));
        Schema::table('students', fn (Blueprint $t) => $t->dropColumn('no_middle_name'));
        Schema::table('employees', function (Blueprint $t) {
            $t->dropIndex(['last_name', 'first_name']);
            $t->dropColumn(['middle_name', 'suffix', 'no_middle_name']);
        });
        Schema::table('guardians', fn (Blueprint $t) => $t->dropColumn('maiden_name'));
        foreach (['users', 'guardians'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropIndex(['last_name', 'first_name']);
                $t->dropColumn(['first_name', 'middle_name', 'last_name', 'suffix', 'no_middle_name', 'name_needs_review']);
            });
        }
    }
};
