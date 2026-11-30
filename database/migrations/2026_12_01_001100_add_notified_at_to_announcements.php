<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Scheduled announcements notify once when they go live: notified_at marks that, notify_email remembers the "also email" choice. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('announcements', function (Blueprint $t) {
            $t->timestamp('notified_at')->nullable()->index();
            $t->boolean('notify_email')->default(false);
        });
        // Posts already live were notified when posted; never re-send them.
        DB::table('announcements')->where('published_at', '<=', now())->update(['notified_at' => DB::raw('published_at')]);
    }

    public function down(): void
    {
        Schema::table('announcements', function (Blueprint $t) {
            $t->dropIndex(['notified_at']);
            $t->dropColumn(['notified_at', 'notify_email']);
        });
    }
};
