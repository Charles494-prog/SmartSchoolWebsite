<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 8 "How families pay": which bank or e-wallet a channel is, PayMongo gateway settings
 * (keys stored encrypted), received webhook events (idempotency + activity list) and online checkouts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_channels', function (Blueprint $t) {
            $t->string('provider', 30)->nullable()->after('kind'); // bank code (bdo, bpi…) or e-wallet (gcash, maya, gotyme, shopeepay)
        });
        // Backfill: earlier e-wallet channels were all GCash; bank channels keep no bank code until edited.
        DB::table('payment_channels')->where('kind', 'gcash')->whereNull('provider')->update(['provider' => 'gcash']);

        Schema::create('payment_gateways', function (Blueprint $t) {
            $t->id();
            $t->string('provider', 20)->unique();          // paymongo
            $t->boolean('enabled')->default(false);        // shown to families
            $t->string('mode', 4)->default('test');        // test | live
            $t->text('test_secret_key')->nullable();       // encrypted
            $t->text('test_public_key')->nullable();       // encrypted
            $t->text('live_secret_key')->nullable();       // encrypted
            $t->text('live_public_key')->nullable();       // encrypted
            $t->string('test_webhook_id', 60)->nullable();
            $t->text('test_webhook_secret')->nullable();   // encrypted
            $t->string('live_webhook_id', 60)->nullable();
            $t->text('live_webhook_secret')->nullable();   // encrypted
            $t->json('methods')->nullable();               // eligible payment_method_types
            $t->timestamp('last_tested_at')->nullable();
            $t->string('last_test_result', 255)->nullable();
            $t->timestamp('test_paid_at')->nullable();     // a test payment went through end to end
            $t->timestamps();
        });

        Schema::create('online_checkouts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('student_account_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('checkout_id', 80)->unique();
            $t->decimal('amount', 12, 2);
            $t->string('purpose', 120)->nullable();
            $t->string('pay_key', 255)->nullable();
            $t->boolean('livemode')->default(false);
            $t->boolean('is_test')->default(false);        // "Make a test payment" from settings
            $t->string('status', 10)->default('pending');  // pending | paid | expired
            $t->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->index(['student_account_id', 'status']);
        });

        Schema::create('gateway_events', function (Blueprint $t) {
            $t->id();
            $t->string('provider', 20)->default('paymongo');
            $t->string('event_id', 80);
            $t->string('type', 80);
            $t->boolean('livemode')->default(false);
            $t->string('status', 10)->default('queued');   // queued | processed | ignored | failed
            $t->string('message', 255)->nullable();
            $t->json('payload');
            $t->timestamp('processed_at')->nullable();
            $t->timestamps();
            $t->unique(['provider', 'event_id']);
            $t->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gateway_events');
        Schema::dropIfExists('online_checkouts');
        Schema::dropIfExists('payment_gateways');
        Schema::table('payment_channels', fn (Blueprint $t) => $t->dropColumn('provider'));
    }
};
