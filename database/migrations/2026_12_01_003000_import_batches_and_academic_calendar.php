<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_batches', function (Blueprint $t) {
            $t->id();
            $t->string('type', 20);                 // students, staff, sections, subjects
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('filename');
            $t->string('status', 20)->default('uploaded'); // uploaded, mapped, committed, rolled_back
            $t->longText('payload')->nullable();    // encrypted: headers + rows (may hold personal data of minors)
            $t->json('mapping')->nullable();
            $t->json('created_ids')->nullable();
            $t->unsignedInteger('row_count')->default(0);
            $t->unsignedInteger('error_count')->default(0);
            $t->timestamp('committed_at')->nullable();
            $t->timestamp('rolled_back_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'created_at']);
        });

        Schema::create('terms', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_year_id')->constrained()->cascadeOnDelete();
            $t->string('name', 60);
            $t->date('starts_on');
            $t->date('ends_on');
            $t->timestamps();
            $t->index(['starts_on', 'ends_on']);
        });

        Schema::table('events', function (Blueprint $t) {
            $t->boolean('no_class')->default(false)->after('type');
            $t->time('starts_at')->nullable()->after('ends_on');
            $t->time('ends_at')->nullable()->after('starts_at');
            $t->index(['starts_on', 'ends_on']);
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $t) {
            $t->dropIndex(['starts_on', 'ends_on']);
            $t->dropColumn(['no_class', 'starts_at', 'ends_at']);
        });
        Schema::dropIfExists('terms');
        Schema::dropIfExists('import_batches');
    }
};
