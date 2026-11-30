<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Trash: deleted records are kept (deleted_at, deleted_by) so they can be restored until the retention purge. */
return new class extends Migration
{
    private const TABLES = ['sections', 'subjects', 'assignments', 'assessments', 'fee_items', 'events', 'school_assets', 'alumni'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->softDeletes()->index();
                $t->unsignedBigInteger('deleted_by')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $t) use ($table) {
                $t->dropIndex($table.'_deleted_at_index');
                $t->dropColumn(['deleted_at', 'deleted_by']);
            });
        }
    }
};
