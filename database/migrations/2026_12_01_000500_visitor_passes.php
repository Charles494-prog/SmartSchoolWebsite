<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visitor_passes', function (Blueprint $table) {
            $table->id();
            $table->string('visitor_name', 120);
            $table->string('purpose', 160);
            $table->string('visiting', 120)->nullable();
            $table->string('id_presented', 60)->nullable();
            // Only a SHA-256 hash of the one-time token is kept; the token itself is shown once on the printed pass.
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamp('checked_out_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('checked_in_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('checked_out_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('created_at');
            $table->index(['used_at', 'checked_out_at']);
            $table->index('visitor_name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visitor_passes');
    }
};
