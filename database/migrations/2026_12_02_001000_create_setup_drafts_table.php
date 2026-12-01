<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Unsaved answers in the setup wizard, so closing the tab or losing power never loses them. */
    public function up(): void
    {
        Schema::create('setup_drafts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('step', 40);
            $t->json('data');
            $t->timestamps();
            $t->unique(['user_id', 'step']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('setup_drafts');
    }
};
