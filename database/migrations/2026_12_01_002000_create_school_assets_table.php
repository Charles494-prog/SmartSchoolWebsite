<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Optional module: school property and equipment inventory. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_assets', function (Blueprint $t) {
            $t->id();
            $t->string('tag', 40)->unique();
            $t->string('name', 150);
            $t->string('category', 60)->index();
            $t->string('location', 120)->nullable();
            $t->foreignId('custodian_id')->nullable()->constrained('employees')->nullOnDelete();
            $t->string('condition', 20)->default('good')->index();
            $t->date('acquired_on')->nullable();
            $t->decimal('cost', 12, 2)->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_assets');
    }
};
