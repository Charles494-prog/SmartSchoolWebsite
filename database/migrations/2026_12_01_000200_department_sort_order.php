<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Phase 10: departments can be reordered. Backfills the current alphabetical order. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('departments', function (Blueprint $t) {
            $t->unsignedSmallInteger('sort_order')->default(0)->index();
        });
        foreach (DB::table('departments')->orderBy('name')->pluck('id') as $i => $id) {
            DB::table('departments')->where('id', $id)->update(['sort_order' => $i + 1]);
        }
    }

    public function down(): void
    {
        Schema::table('departments', function (Blueprint $t) {
            $t->dropIndex(['sort_order']);
            $t->dropColumn('sort_order');
        });
    }
};
