<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Phase 13: phones connected to an account, their refresh-token chains, and one-time linking codes. */
    public function up(): void
    {
        Schema::create('mobile_devices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('name', 100);
            $t->string('platform', 20)->nullable();
            $t->string('app_version', 20)->nullable();
            $t->text('push_token')->nullable(); // encrypted
            $t->unsignedBigInteger('access_token_id')->nullable()->index();
            $t->timestamp('last_seen_at')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->string('revoked_reason', 40)->nullable();
            $t->timestamps();
            $t->index(['user_id', 'revoked_at']);
        });

        Schema::create('mobile_refresh_tokens', function (Blueprint $t) {
            $t->id();
            $t->foreignId('mobile_device_id')->constrained()->cascadeOnDelete();
            $t->char('token_hash', 64)->unique();
            $t->timestamp('expires_at');
            $t->timestamp('used_at')->nullable();
            $t->timestamps();
        });

        Schema::create('mobile_link_codes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->char('code_hash', 64);
            $t->timestamp('expires_at');
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->timestamp('used_at')->nullable();
            $t->foreignId('used_device_id')->nullable()->constrained('mobile_devices')->nullOnDelete();
            $t->timestamp('revoked_at')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'used_at', 'revoked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mobile_link_codes');
        Schema::dropIfExists('mobile_refresh_tokens');
        Schema::dropIfExists('mobile_devices');
    }
};
