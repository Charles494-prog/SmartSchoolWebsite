<?php

namespace App\Services;

use App\Models\AccountInvite;
use App\Models\AuditLog;
use App\Models\Guardian;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use App\Notifications\AccountSetupLink;
use App\Notifications\ParentInvite;
use App\Support\ParentAccess;
use App\Support\Role;
use App\Support\School;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Portal accounts without passwords on paper: the school issues a one-time setup link
 * (QR on a printed slip, or a short code) and the person picks their own password.
 */
class AccountSetup
{
    public const DAYS = 7;

    /** Learners without an email still need a unique users.email; this domain never receives mail. */
    public const PLACEHOLDER_DOMAIN = 'no-email.invalid';

    public static function hasRealEmail(?string $email): bool
    {
        return filled($email) && ! str_ends_with(Str::lower($email), '@'.self::PLACEHOLDER_DOMAIN);
    }

    /**
     * Make sure the student has a login (username = student number; email = theirs, if given)
     * and issue a fresh setup link. Earlier unused links stop working.
     */
    public static function issueForStudent(Student $student, ?string $email = null, bool $reset = false): AccountInvite
    {
        abort_if($student->user && ! $student->user->is_active, 422, __('accounts.inactive'));

        $invite = DB::transaction(function () use ($student, $email, $reset) {
            $email = filled($email) ? Str::lower(trim($email)) : null;
            if ($email && User::where('email', $email)->where('id', '!=', $student->user_id)->exists()) {
                $email = null; // taken by another account: fall back to the student number login
            }
            if ($email && $student->guardians()->whereRaw('lower(guardians.email) = ?', [$email])->exists()) {
                $email = null; // the guardian's email: keep it free for their own parent account
            }
            $user = $student->user;
            if (! $user) {
                $user = User::create([
                    'name' => trim($student->first_name.' '.$student->last_name),
                    'email' => $email ?? Str::lower(Str::slug($student->student_no)).'@'.self::PLACEHOLDER_DOMAIN,
                    'username' => $student->student_no,
                    'password' => Str::random(40), // never shown: the student sets their own
                    'role' => Role::STUDENT,
                    'must_change_password' => false,
                    'is_active' => true,
                ]);
                $student->update(['user_id' => $user->id]);
            } else {
                $user->update(array_filter(['email' => $email, 'username' => $user->username ?: self::freeUsername($student, $user)]));
                if ($reset) {
                    // Staff reset (e.g. a compromised account): the old password stops working and every device is signed out.
                    $user->forceFill(['password' => Str::random(40), 'must_change_password' => false])->save();
                    AccountAccess::revokeSessions($user, false);
                }
            }

            $invite = self::newInvite(['kind' => 'student_setup', 'user_id' => $user->id, 'student_id' => $student->id, 'email' => self::deliverTo($student, $user)]);
            AuditLog::record('account_setup_issued', $user, description: "Setup link issued for {$student->full_name} ({$student->student_no})");

            return $invite;
        });
        $invite->sent = self::sendSetup($invite);

        return $invite;
    }

    /** The student number as username, unless another account already uses it. */
    private static function freeUsername(Student $student, User $user): ?string
    {
        return User::where('username', $student->student_no)->where('id', '!=', $user->id)->exists() ? null : $student->student_no;
    }

    /**
     * A parent login made by the office (guardian added with an account): a one-time setup link
     * is emailed instead of a temporary password. Only when email can be sent.
     */
    public static function issueForParent(User $parent, Student $student): AccountInvite
    {
        $invite = self::newInvite(['kind' => 'user_setup', 'user_id' => $parent->id, 'student_id' => $student->id, 'email' => $parent->email], withCode: false);
        AuditLog::record('account_setup_issued', $parent, description: "Parent setup link issued for {$student->full_name}");
        $invite->sent = self::mail($invite->email, new ParentInvite(self::url($invite), $student->first_name, (string) Setting::get('school_name')));

        return $invite;
    }

    /** Mail only when the school can send email; a failure is reported, never thrown (and never logs the link). */
    private static function mail(?string $to, $notification): bool
    {
        if (! $to || ! AccountAccess::canEmail()) {
            return false;
        }
        try {
            Notification::route('mail', $to)->notify($notification);

            return true;
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    /** Where the setup link is mailed: the student's own email, else the primary guardian's. */
    private static function deliverTo(Student $student, User $user): ?string
    {
        if (self::hasRealEmail($user->email)) {
            return $user->email;
        }

        return $student->guardians()->whereNotNull('guardians.email')->orderByDesc('guardian_student.is_primary')->first()?->email;
    }

    /** Emails the setup link if possible; false means staff hand over the printed slip. */
    public static function sendSetup(AccountInvite $invite): bool
    {
        if (! $invite->email) {
            return false;
        }
        $student = $invite->student;
        $forGuardian = Str::lower((string) $invite->user?->email) !== Str::lower($invite->email);

        return self::mail($invite->email, new AccountSetupLink(self::url($invite), $invite->code, $student->student_no, $student->first_name, $forGuardian, (string) Setting::get('school_name')));
    }

    /** The latest setup link still usable for this student, if any. */
    public static function current(Student $student): ?AccountInvite
    {
        if (! $student->user_id) {
            return null;
        }

        return AccountInvite::where('user_id', $student->user_id)->where('kind', 'student_setup')->whereNull('used_at')->where('expires_at', '>', now())->latest('id')->first();
    }

    public static function url(AccountInvite $invite): string
    {
        // No expiry in the signature: the invite's own expires_at decides, so an old link shows the friendly page.
        return URL::signedRoute('account.setup', ['token' => $invite->token]);
    }

    /** Look up a usable invite from the raw token in the link. */
    public static function find(string $token): ?AccountInvite
    {
        $invite = AccountInvite::where('token_hash', hash('sha256', $token))->first();

        return $invite?->isUsable() && self::userActive($invite) ? $invite : null;
    }

    private static function userActive(AccountInvite $invite): bool
    {
        return ! $invite->user_id || (bool) $invite->user?->is_active;
    }

    /** Student number (or email) + short code from the slip → the invite. */
    public static function findByCode(string $login, string $code): ?AccountInvite
    {
        $invite = AccountInvite::where('code_hash', hash('sha256', self::normalizeCode($code)))->where('kind', 'student_setup')->latest('id')->first();
        if (! $invite?->isUsable() || ! $invite->user || ! $invite->user->is_active) {
            return null;
        }
        $login = Str::lower(trim($login));

        return in_array($login, [Str::lower((string) $invite->user->username), Str::lower($invite->user->email)], true) ? $invite : null;
    }

    public static function normalizeCode(string $code): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $code));
    }

    /**
     * A student invites a parent. An existing parent account is linked right away;
     * otherwise an invite link is emailed and the account is made when they accept.
     *
     * @return array{0: string, 1: ?User} [linked|invited|not_sent, the parent if linked]
     */
    public static function inviteParent(Student $student, string $email, ?string $name, ?string $phone, ?string $relationship, array $access): array
    {
        $email = Str::lower(trim($email));
        $pending = AccountInvite::where('kind', 'parent_invite')->where('student_id', $student->id)->where('email', '!=', $email)
            ->whereNull('used_at')->where('expires_at', '>', now())->distinct()->count('email');
        abort_if(self::parentLogins($student) + $pending >= 2, 422, __('accounts.max_parents'));
        $existing = User::where('email', $email)->first();
        abort_if($existing && $existing->role !== Role::PARENT, 422, __('accounts.email_not_parent'));
        $access = array_values(array_intersect($access, array_keys(ParentAccess::LABELS)));
        if ($existing) {
            abort_if(self::parentLogins($student) >= 2, 422, __('accounts.max_parents'));
            self::linkParent($student, $existing, $phone, $relationship, $access);

            return ['linked', $existing];
        }
        if (! AccountAccess::canEmail()) {
            return ['not_sent', null];
        }
        AccountInvite::where('kind', 'parent_invite')->where('student_id', $student->id)->where('email', $email)->whereNull('used_at')->update(['expires_at' => now()]);
        $invite = self::newInvite(['kind' => 'parent_invite', 'student_id' => $student->id, 'email' => $email, 'name' => $name, 'phone' => $phone, 'relationship' => $relationship ?: 'Parent', 'access' => $access], withCode: false);
        AuditLog::record('parent_invited', $student, description: "Parent invite sent to {$email}");
        $sent = self::mail($email, new ParentInvite(self::url($invite), $student->first_name, (string) Setting::get('school_name')));

        return [$sent ? 'invited' : 'not_sent', null];
    }

    private static function parentLogins(Student $student): int
    {
        return $student->guardians()->whereNotNull('guardians.user_id')->count();
    }

    private static function linkParent(Student $student, User $parent, ?string $phone, ?string $relationship, array $access): Guardian
    {
        $g = Guardian::firstOrCreate(['user_id' => $parent->id], ['name' => $parent->name, 'email' => $parent->email, 'phone' => $phone]);
        if ($phone && ! $g->phone) {
            $g->update(['phone' => $phone]);
        }
        $student->guardians()->syncWithoutDetaching([$g->id => ['relationship' => $relationship ?: 'Parent', 'is_primary' => $student->guardians()->doesntExist(), 'access' => json_encode($access)]]);

        return $g;
    }

    /** Use the link: set the password (and, for a parent invite, make and link the account). */
    public static function complete(AccountInvite $invite, string $password, ?string $name = null): User
    {
        return DB::transaction(function () use ($invite, $password, $name) {
            $invite = AccountInvite::lockForUpdate()->findOrFail($invite->id);
            abort_unless($invite->isUsable() && self::userActive($invite), 410, __('accounts.link_used'));
            if ($invite->kind === 'parent_invite') {
                abort_unless(School::allows('parent_accounts'), 403);
                abort_if(self::parentLogins($invite->student) >= 2, 422, __('accounts.max_parents'));
                abort_if(User::where('email', $invite->email)->exists(), 422, __('accounts.email_taken'));
                $user = User::create(['name' => $name ?: ($invite->name ?: 'Parent of '.$invite->student->first_name), 'email' => $invite->email, 'phone' => $invite->phone,
                    'password' => $password, 'role' => Role::PARENT, 'must_change_password' => false, 'is_active' => true]);
                self::linkParent($invite->student, $user, $invite->phone, $invite->relationship, (array) $invite->access);
            } else {
                $user = $invite->user;
                $user->forceFill(['password' => Hash::make($password), 'must_change_password' => false])->save();
                AccountAccess::revokeSessions($user, false); // whoever was signed in before is signed out
            }
            $invite->update(['used_at' => now()]);
            AuditLog::record('account_setup_used', $user, description: $invite->kind === 'parent_invite' ? 'Parent accepted invite' : 'Student set their password');

            return $user;
        });
    }

    private static function newInvite(array $attrs, bool $withCode = true): AccountInvite
    {
        if (! empty($attrs['user_id'])) {
            AccountInvite::where('user_id', $attrs['user_id'])->where('kind', $attrs['kind'])->whereNull('used_at')->update(['expires_at' => now()]);
        }
        $token = Str::random(48);
        $code = $withCode ? self::makeCode() : null;

        return AccountInvite::create($attrs + [
            'token' => $token, 'token_hash' => hash('sha256', $token),
            'code' => $code, 'code_hash' => $code ? hash('sha256', self::normalizeCode($code)) : null,
            'expires_at' => now()->addDays(self::DAYS), 'created_by' => auth()->id(),
        ]);
    }

    /** 8 characters, no look-alikes (0/O, 1/I/L), shown as XXXX-XXXX. */
    private static function makeCode(): string
    {
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        $s = '';
        for ($i = 0; $i < 8; $i++) {
            $s .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return substr($s, 0, 4).'-'.substr($s, 4);
    }
}
