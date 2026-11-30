<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 9: announcements can stop showing after a set time. Expired rows are kept (retention is Phase 10). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('announcements', function (Blueprint $t) {
            $t->timestamp('expires_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('announcements', function (Blueprint $t) {
            $t->dropIndex(['expires_at']);
            $t->dropColumn('expires_at');
        });
    }
};
