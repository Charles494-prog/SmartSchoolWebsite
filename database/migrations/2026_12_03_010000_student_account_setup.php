<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Student accounts made on approval: the student's own email on the application, a username
 * (the student number) for learners without email, and one-time setup / parent invite links.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('applications', function (Blueprint $t) {
            $t->string('student_email', 150)->nullable()->after('address');
        });
        Schema::table('users', function (Blueprint $t) {
            $t->string('username', 30)->nullable()->unique()->after('email');
        });
        Schema::create('account_invites', function (Blueprint $t) {
            $t->id();
            $t->string('kind', 20); // student_setup | parent_invite
            $t->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('student_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('email', 150)->nullable();
            $t->string('name', 120)->nullable();
            $t->string('phone', 30)->nullable();
            $t->string('relationship', 40)->nullable();
            $t->json('access')->nullable();
            $t->text('token');            // encrypted, so the slip can be reprinted while valid
            $t->string('token_hash', 64)->unique();
            $t->text('code')->nullable(); // encrypted short code typed in by hand
            $t->string('code_hash', 64)->nullable()->index();
            $t->timestamp('expires_at');
            $t->timestamp('used_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['user_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_invites');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('username'));
        Schema::table('applications', fn (Blueprint $t) => $t->dropColumn('student_email'));
    }
};
