<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 14: scoped .sql data exports (Settings → Data and backups → Migrate data). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('data_exports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->json('scopes');
            $t->boolean('include_hashes')->default(false);
            $t->boolean('encrypted')->default(false);
            $t->string('status', 20)->default('queued')->index();
            $t->string('file')->nullable();
            $t->unsignedBigInteger('size')->nullable();
            $t->string('checksum', 64)->nullable();
            $t->json('counts')->nullable();
            $t->string('error')->nullable();
            $t->timestamp('expires_at')->nullable()->index();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('data_exports');
    }
};
