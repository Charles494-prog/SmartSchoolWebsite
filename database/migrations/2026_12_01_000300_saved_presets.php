<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 5: named setup presets kept on the server (list, rename, delete, download, load). Configuration only, never secrets. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saved_presets', function (Blueprint $t) {
            $t->id();
            $t->string('name', 80);
            $t->string('checksum', 64);
            $t->unsignedInteger('size_bytes');
            $t->longText('content');
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_presets');
    }
};
