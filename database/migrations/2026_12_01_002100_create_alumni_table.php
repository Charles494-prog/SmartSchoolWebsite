<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Optional module: alumni records (graduates who agreed to stay in touch). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alumni', function (Blueprint $t) {
            $t->id();
            $t->foreignId('student_id')->nullable()->unique()->constrained()->nullOnDelete();
            $t->string('first_name', 80);
            $t->string('last_name', 80);
            $t->unsignedSmallInteger('batch_year')->index();
            $t->string('email', 150)->nullable();
            $t->string('phone', 30)->nullable();
            $t->string('occupation', 150)->nullable();
            $t->boolean('consent_given')->default(false);
            $t->timestamps();
            $t->index(['last_name', 'first_name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alumni');
    }
};
