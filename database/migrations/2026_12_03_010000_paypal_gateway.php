<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payment gateways beyond PayMongo (PayPal): checkouts remember which gateway started them.
 * PayPal reuses payment_gateways columns: *_public_key = client id, *_secret_key = secret, *_webhook_id = webhook id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_checkouts', function (Blueprint $t) {
            $t->string('provider', 20)->default('paymongo')->after('id');
        });
    }

    public function down(): void
    {
        Schema::table('online_checkouts', fn (Blueprint $t) => $t->dropColumn('provider'));
    }
};
