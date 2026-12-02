<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use App\Services\AccountAccess;
use App\Services\AccountSetup;
use App\Support\Qr;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Account access for the office: reset passwords, revoke/restore, sign out devices, change login email. */
class AccountAccessController extends Controller
{
    private function authorizeTarget(Request $request, User $user): void
    {
        abort_unless(AccountAccess::canManage($request->user(), $user), 403);
    }

    /** Stand-alone panel (used for staff accounts from User accounts, and for any manageable login). */
    public function show(Request $request, User $user)
    {
        $this->authorizeTarget($request, $user);
        AuditLog::record('viewed_access', $user, description: 'Viewed account access');

        return view('accounts.show', ['account' => $user, 'summary' => AccountAccess::summary($user), 'canEmail' => AccountAccess::canEmail()]);
    }

    public function resetPassword(Request $request, User $user)
    {
        $this->authorizeTarget($request, $user);
        $r = AccountAccess::resetPassword($user, $request->boolean('email'));

        return back()->with('ok', $r['emailed']
            ? "A temporary password was emailed to {$user->email}. They must change it at sign-in."
            : "Temporary password for {$user->email}: {$r['password']} (shown once; they must change it at sign-in).");
    }

    public function signOut(Request $request, User $user)
    {
        $this->authorizeTarget($request, $user);
        AccountAccess::revokeSessions($user);

        return back()->with('ok', "{$user->name} was signed out of all devices.");
    }

    public function deactivate(Request $request, User $user)
    {
        $this->authorizeTarget($request, $user);
        $data = $request->validate(['reason' => 'required|string|min:3|max:300']);
        AccountAccess::deactivate($user, strip_tags($data['reason']));

        return back()->with('ok', "Access revoked for {$user->name}.");
    }

    public function restore(Request $request, User $user)
    {
        $this->authorizeTarget($request, $user);
        $data = $request->validate(['reason' => 'required|string|min:3|max:300']);
        AccountAccess::restore($user, strip_tags($data['reason']));

        return back()->with('ok', "Access restored for {$user->name}.");
    }

    public function email(Request $request, User $user)
    {
        $this->authorizeTarget($request, $user);
        $data = $request->validate(['email' => ['required', 'email:rfc', 'max:255', Rule::unique('users', 'email')->ignore($user->id)]]);
        AccountAccess::changeEmail($user, mb_strtolower($data['email']));

        return back()->with('ok', "Login email changed to {$user->email}. They were signed out of all devices.");
    }

    /** Resets the selected students' (and optionally their parents') passwords and returns a printable slip sheet. */
    public function bulkReset(Request $request)
    {
        $data = $request->validate([
            'student_ids' => 'required|array|min:1|max:200',
            'student_ids.*' => 'integer|exists:students,id',
            'include_guardians' => 'nullable|boolean',
        ]);
        $actor = $request->user();
        $slips = [];
        $students = Student::with('user', 'guardians.user')->whereIn('id', $data['student_ids'])->orderBy('last_name')->orderBy('first_name')->get();
        foreach ($students as $s) {
            $users = collect([$s->user]);
            if ($request->boolean('include_guardians')) {
                $users = $users->merge($s->guardians->pluck('user'));
            }
            foreach ($users->filter() as $u) {
                if (! AccountAccess::canManage($actor, $u) || isset($slips[$u->id])) {
                    continue;
                }
                if ($u->is($s->user)) {
                    // Students get a one-time setup code (they choose the password); no password is printed.
                    if (! $u->is_active) {
                        continue;
                    }
                    $invite = AccountSetup::issueForStudent($s, reset: true);
                    $url = AccountSetup::url($invite);
                    $slips[$u->id] = ['student' => $s, 'user' => $u->fresh(), 'password' => null, 'code' => $invite->code, 'qr' => Qr::dataUri($url, 140)];

                    continue;
                }
                $slips[$u->id] = ['student' => $s, 'user' => $u, 'password' => AccountAccess::resetPassword($u)['password']];
            }
        }
        if ($slips === []) {
            return back()->with('error', 'None of the selected students has a portal login yet.');
        }
        AuditLog::record('bulk_password_reset', null, [], ['count' => count($slips)], 'Printed password slips for '.count($slips).' accounts');

        return response(Pdf::loadView('pdf.password-slips', ['slips' => array_values($slips), 'school' => Setting::get('school_name')])->setPaper('a4')->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="password-slips-'.now()->format('Y-m-d').'.pdf"',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
