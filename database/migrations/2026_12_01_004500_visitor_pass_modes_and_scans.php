<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visitor_passes', function (Blueprint $table) {
            // once = one IN and one OUT; timed = re-entry allowed until expires_at
            $table->string('mode', 10)->default('once')->after('id_presented');
            $table->index(['mode', 'expires_at']);
        });

        Schema::create('visitor_pass_scans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('visitor_pass_id')->constrained('visitor_passes')->cascadeOnDelete();
            $table->string('direction', 3); // in | out
            $table->foreignId('guard_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('scanned_at');
            $table->index(['visitor_pass_id', 'scanned_at']);
        });

        // Back-fill movements from the first-in / last-out columns of existing passes.
        DB::table('visitor_passes')->whereNotNull('used_at')->orderBy('id')->chunkById(500, function ($passes) {
            $rows = [];
            foreach ($passes as $p) {
                $rows[] = ['visitor_pass_id' => $p->id, 'direction' => 'in', 'guard_id' => $p->checked_in_by, 'scanned_at' => $p->used_at];
                if ($p->checked_out_at) {
                    $rows[] = ['visitor_pass_id' => $p->id, 'direction' => 'out', 'guard_id' => $p->checked_out_by, 'scanned_at' => $p->checked_out_at];
                }
            }
            DB::table('visitor_pass_scans')->insert($rows);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visitor_pass_scans');
        Schema::table('visitor_passes', function (Blueprint $table) {
            $table->dropIndex(['mode', 'expires_at']);
            $table->dropColumn('mode');
        });
    }
};
