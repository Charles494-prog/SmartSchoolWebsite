<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\GoogleSignIn;
use App\Support\Role;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * "Sign in with Google" for students only. Staff accounts are made by the Superadmin and parents are
 * invited by their child, so neither may use it. Accounts are never created here; Google only proves
 * the student owns an email the school already has on file (or a Google account they linked).
 */
class GoogleSignInController extends Controller
{
    private const SESSION = 'google_oauth';

    /** Guest: start sign-in. */
    public function redirect(Request $request)
    {
        abort_unless(GoogleSignIn::enabled(), 404);

        return $this->toGoogle($request, 'login');
    }

    /** Signed-in student: start linking. */
    public function link(Request $request)
    {
        abort_unless(GoogleSignIn::enabled() && $request->user()->role === Role::STUDENT, 404);

        return $this->toGoogle($request, 'link');
    }

    public function unlink(Request $request)
    {
        $u = $request->user();
        abort_unless($u->role === Role::STUDENT, 403);
        if ($u->google_sub) {
            $u->forceFill(['google_sub' => null])->saveQuietly();
            AuditLog::record('google_unlinked', $u, description: 'Google account unlinked');
        }

        return redirect()->route('profile.edit')->with('ok', __('google.unlinked'));
    }

    public function callback(Request $request)
    {
        abort_unless(GoogleSignIn::enabled(), 404);
        $saved = $request->session()->pull(self::SESSION);
        $purpose = $saved['purpose'] ?? 'login';
        $fail = fn (string $key) => $purpose === 'link' && $request->user()
            ? redirect()->route('profile.edit')->with('error', __('google.'.$key))
            : redirect()->route('login')->withErrors(['google' => __('google.'.$key)]);

        $state = (string) $request->query('state', '');
        if (! $saved || $state === '' || ! hash_equals((string) $saved['state'], $state)) {
            return $fail('state');
        }
        if ($request->filled('error') || ! is_string($request->query('code')) || $request->query('code') === '') {
            return $fail('cancelled');
        }
        $claims = GoogleSignIn::finish($request->query('code'), (string) $saved['verifier']);
        if (is_string($claims)) {
            return $fail($claims);
        }

        if ($purpose === 'link') {
            return $this->finishLink($request, $claims, $fail);
        }
        if ($request->user()) {
            return redirect()->route('portal');
        }

        $user = User::where('google_sub', $claims['sub'])->first()
            ?? (str_ends_with($claims['email'], GoogleSignIn::PLACEHOLDER_SUFFIX) ? null : User::whereRaw('lower(email) = ?', [$claims['email']])->first());
        if (! $user) {
            return $fail('unknown');
        }
        if ($user->role !== Role::STUDENT) {
            return $fail('students_only');
        }
        if (! $user->is_active) {
            return $fail('inactive');
        }
        if ($user->google_sub !== null && $user->google_sub !== $claims['sub']) {
            return $fail('other_linked'); // this student linked a different Google account
        }
        if ($user->google_sub === null) {
            try {
                $user->forceFill(['google_sub' => $claims['sub']])->saveQuietly();
            } catch (UniqueConstraintViolationException) {
                return $fail('taken');
            }
        }

        Auth::login($user);
        // Two-step may still be pending, so this records the verified Google step, not a finished sign-in ('login' follows).
        AuditLog::record('google_signin', $user, description: 'Google account verified for sign-in');
        try {
            return app(AuthController::class)->completeSignIn($request, $user, false, 'google');
        } catch (ValidationException $e) {
            return redirect()->route('login')->withErrors($e->errors());
        }
    }

    private function toGoogle(Request $request, string $purpose)
    {
        $s = GoogleSignIn::start();
        $request->session()->put(self::SESSION, ['state' => $s['state'], 'verifier' => $s['verifier'], 'purpose' => $purpose]);

        return redirect()->away($s['url']);
    }

    private function finishLink(Request $request, array $claims, \Closure $fail)
    {
        $u = $request->user();
        if (! $u || $u->role !== Role::STUDENT) {
            return $fail('students_only');
        }
        if (User::where('google_sub', $claims['sub'])->where('id', '!=', $u->id)->exists()) {
            return $fail('taken');
        }
        try {
            $u->forceFill(['google_sub' => $claims['sub']])->saveQuietly();
        } catch (UniqueConstraintViolationException) {
            return $fail('taken');
        }
        AuditLog::record('google_linked', $u, description: 'Google account linked ('.$claims['email'].')');

        return redirect()->route('profile.edit')->with('ok', __('google.linked'));
    }
}
