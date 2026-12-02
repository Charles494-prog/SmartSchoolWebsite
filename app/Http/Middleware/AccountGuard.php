<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Blocks deactivated accounts and forces a password change when required. */
class AccountGuard
{
    public function handle(Request $request, Closure $next)
    {
        $u = $request->user();
        $revoked = $u?->sessions_revoked_at && (int) $request->session()->get('auth_at', 0) < $u->sessions_revoked_at->getTimestamp();
        if ($u && (! $u->is_active || $revoked)) {
            Auth::logout();
            $request->session()->invalidate();
            if ($revoked && $u->is_active) {
                return redirect()->route('login')->withErrors(['email' => 'You were signed out. Please sign in again.']);
            }

            return redirect()->route('login')->withErrors(['email' => 'This account is deactivated. Please contact the school.']);
        }
        if ($u && $u->must_change_password && ! ($request->hasSession() && $request->session()->has('dev_real_user_id')) && ! $request->routeIs('password.*', 'logout')) {
            // Viewing as someone from developer options never forces their password change.
            // (Real first sign-ins still do.)
            return redirect()->route('password.edit')->with('error', 'Please set a new password before continuing.');
        }

        return $next($request);
    }
}
