<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bookstore order steps: Ordered → Approved → Paid → Preparing → Ready for release → Completed.
 * One timestamp per step so families see when each happened. Existing orders are backfilled
 * from what is known (updated_at, payment dates); an unpaid order that was already "prepared"
 * becomes "preparing", because "ready for release" now means paid and ready.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shop_orders', function (Blueprint $t) {
            $t->timestamp('approved_at')->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->timestamp('preparing_at')->nullable();
            $t->timestamp('ready_at')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->timestamp('cancelled_at')->nullable();
            $t->index(['student_id', 'created_at']);
        });

        DB::table('shop_orders')->orderBy('id')->chunkById(200, function ($orders) {
            foreach ($orders as $o) {
                $charge = DB::table('account_charges')->where('shop_order_id', $o->id)->where('is_void', false)->first();
                $paidOn = null;
                if ($charge) {
                    $paid = DB::table('payment_allocations as pa')->join('payments as p', 'p.id', '=', 'pa.payment_id')
                        ->where('p.is_void', false)->where('pa.account_charge_id', $charge->id);
                    if ((float) (clone $paid)->sum('pa.amount') >= (float) $charge->amount - 0.005) {
                        $paidOn = (clone $paid)->max('p.created_at');
                    }
                }
                $u = ['paid_at' => $paidOn];
                if (in_array($o->status, ['approved', 'ready', 'released'], true)) {
                    $u['approved_at'] = $charge->created_at ?? $o->updated_at;
                }
                if ($o->status === 'ready') {
                    $u += $paidOn ? ['ready_at' => $o->updated_at, 'preparing_at' => $o->updated_at] : ['status' => 'preparing', 'preparing_at' => $o->updated_at];
                }
                if ($o->status === 'released') {
                    $u['completed_at'] = $o->updated_at;
                }
                if ($o->status === 'cancelled') {
                    $u['cancelled_at'] = $o->updated_at;
                }
                DB::table('shop_orders')->where('id', $o->id)->update($u);
            }
        });
    }

    public function down(): void
    {
        DB::table('shop_orders')->where('status', 'preparing')->update(['status' => 'ready']);
        Schema::table('shop_orders', function (Blueprint $t) {
            $t->dropIndex(['student_id', 'created_at']);
            $t->dropColumn(['approved_at', 'paid_at', 'preparing_at', 'ready_at', 'completed_at', 'cancelled_at']);
        });
    }
};
