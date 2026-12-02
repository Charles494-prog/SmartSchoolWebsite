<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Retention of graduates: when they graduated, and when their record was reduced to the minimum. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $t) {
            $t->date('graduated_at')->nullable()->index();
            $t->timestamp('minimized_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $t) {
            $t->dropIndex(['graduated_at']);
            $t->dropColumn(['graduated_at', 'minimized_at']);
        });
    }
};
