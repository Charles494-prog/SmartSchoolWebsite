<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('idempotency_keys', function (Blueprint $t) {
            $t->id();
            $t->string('owner', 60);
            $t->string('key', 64);
            $t->string('route', 80);
            $t->char('fingerprint', 64);
            $t->string('state', 10)->default('running');
            $t->text('response')->nullable();
            $t->timestamp('created_at')->nullable()->index();
            $t->timestamp('updated_at')->nullable();
            $t->unique(['owner', 'key']);
        });
        Schema::table('online_checkouts', function (Blueprint $t) {
            $t->text('checkout_url')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('online_checkouts', function (Blueprint $t) {
            $t->dropColumn('checkout_url');
        });
        Schema::dropIfExists('idempotency_keys');
    }
};
