<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Step-by-step tracking for document requests: Requested → Payment (finance confirms) → Registrar processing
 * → Ready for pickup → Picked up. Each step keeps when it happened and who did it; a returned step keeps why.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_requests', function (Blueprint $t) {
            $t->timestamp('paid_at')->nullable();
            $t->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('processing_at')->nullable();
            $t->timestamp('ready_at')->nullable();
            $t->timestamp('released_at')->nullable();
            $t->foreignId('released_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('declined_at')->nullable();
            $t->string('declined_step', 12)->nullable();
            $t->timestamp('returned_at')->nullable();
            $t->index(['status', 'created_at']);
        });

        // Free requests never wait on finance: they go straight to the registrar.
        DB::table('service_requests')->where('status', 'requested')->whereNull('account_charge_id')->update(['status' => 'paid']);
    }

    public function down(): void
    {
        DB::table('service_requests')->where('status', 'paid')->update(['status' => 'requested']);
        Schema::table('service_requests', function (Blueprint $t) {
            $t->dropIndex(['status', 'created_at']);
            $t->dropConstrainedForeignId('paid_by');
            $t->dropConstrainedForeignId('released_by');
            $t->dropColumn(['paid_at', 'processing_at', 'ready_at', 'released_at', 'declined_at', 'declined_step', 'returned_at']);
        });
    }
};
