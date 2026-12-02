<?php

namespace App\Services;

use App\Models\AccountInvite;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\TemporaryPassword;
use App\Support\Role;
use App\Support\School;
use App\Support\SchoolMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Office-side control of sign-in accounts: reset passwords, revoke/restore access,
 * sign out every device, change the login email. Every action is audited.
 */
class AccountAccess
{
    /** Registrars manage student and parent logins; admins manage everyone except themselves. */
    public static function canManage(User $actor, User $target): bool
    {
        if ($actor->is($target)) {
            return false;
        }
        if ($actor->hasRole(Role::ADMIN)) {
            return true;
        }

        return $actor->hasRole(Role::REGISTRAR) && in_array($target->role, [Role::STUDENT, Role::PARENT], true);
    }

    public static function canEmail(): bool
    {
        return School::allows('email_notifications') && SchoolMail::configured();
    }

    /** Sets a new temporary password (returned once, never stored in plain text) and signs the user out everywhere. */
    public static function resetPassword(User $user, bool $email = false): array
    {
        $password = Str::password(10, symbols: false);
        $user->forceFill(['password' => $password, 'must_change_password' => true])->save();
        self::revokeSessions($user, false);
        $sent = false;
        if ($email && self::canEmail()) {
            try {
                $user->notify(new TemporaryPassword($password, (string) Setting::get('school_name')));
                $sent = true;
            } catch (\Throwable $e) {
                report($e);
            }
        }
        AuditLog::record('password_reset', $user, [], ['emailed' => $sent], 'Password reset by the school office');

        return ['password' => $password, 'emailed' => $sent];
    }

    /** Ends every web session and deletes every API token. */
    public static function revokeSessions(User $user, bool $audit = true): void
    {
        $user->forceFill(['sessions_revoked_at' => now(), 'remember_token' => Str::random(60)])->saveQuietly();
        $user->tokens()->delete();
        if (config('session.driver') === 'database' && Schema::hasTable(config('session.table', 'sessions'))) {
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        }
        if ($audit) {
            AuditLog::record('signed_out_everywhere', $user, description: 'Signed out of all devices by the school office');
        }
    }

    public static function deactivate(User $user, string $reason): void
    {
        $user->update(['is_active' => false, 'deactivation_reason' => $reason]);
        self::revokeSessions($user, false);
        // Open setup links must not turn the account back on.
        AccountInvite::where('user_id', $user->id)->whereNull('used_at')->update(['expires_at' => now()]);
        AuditLog::record('access_revoked', $user, [], ['reason' => $reason], 'Access revoked');
    }

    public static function restore(User $user, string $reason): void
    {
        $user->update(['is_active' => true, 'deactivation_reason' => null]);
        AuditLog::record('access_restored', $user, [], ['reason' => $reason], 'Access restored');
    }

    public static function changeEmail(User $user, string $email): void
    {
        $user->update(['email' => $email]);
        self::revokeSessions($user, false);
    }

    /** Last sign-in, open web sessions and API tokens, for the panel. */
    public static function summary(User $user): array
    {
        $sessions = 0;
        if (config('session.driver') === 'database' && Schema::hasTable(config('session.table', 'sessions'))) {
            $sessions = DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->count();
        }

        return ['last_login_at' => $user->last_login_at, 'sessions' => $sessions, 'tokens' => $user->tokens()->count()];
    }
}
