<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Existing students can sign in with their student number: copy it to users.username where free. Adds data only. */
return new class extends Migration
{
    public function up(): void
    {
        $taken = DB::table('users')->whereNotNull('username')->pluck('username')->map(fn ($u) => mb_strtolower($u))->flip();
        DB::table('students')->join('users', 'users.id', '=', 'students.user_id')
            ->whereNull('users.username')->whereNotNull('students.student_no')
            ->select('users.id', 'students.student_no')->orderBy('users.id')
            ->chunk(500, function ($rows) use (&$taken) {
                foreach ($rows as $r) {
                    $no = mb_substr(trim($r->student_no), 0, 30);
                    if ($no === '' || isset($taken[mb_strtolower($no)])) {
                        continue;
                    }
                    DB::table('users')->where('id', $r->id)->update(['username' => $no]);
                    $taken[mb_strtolower($no)] = true;
                }
            });
    }

    public function down(): void
    {
        // Usernames stay: removing them would stop students from signing in.
    }
};
