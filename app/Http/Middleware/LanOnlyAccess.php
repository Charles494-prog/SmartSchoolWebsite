<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use App\Support\Role;
use App\Support\School;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Section 1.8: student (and optionally parent) accounts that only work from the school network.
 * Checked on every request, so chat, class cards and the API-backed pages are covered too.
 */
class LanOnlyAccess
{
    public const DEFAULT_SUBNETS = '10.0.0.0/8, 172.16.0.0/12, 192.168.0.0/16, 127.0.0.1';

    public static function subnets(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', (string) (Setting::get('school_subnets') ?: self::DEFAULT_SUBNETS)))));
    }

    public static function applies(?string $role): bool
    {
        return School::isHosted() && Setting::get('student_lan_only') === '1'
            && ($role === Role::STUDENT || ($role === Role::PARENT && Setting::get('parent_lan_only') === '1'));
    }

    public function handle(Request $request, Closure $next)
    {
        $u = $request->user();
        if ($u && self::applies($u->role) && ! IpUtils::checkIp((string) $request->ip(), self::subnets())) {
            Auth::logout();
            $request->session()->invalidate();

            return redirect()->route('login')->withErrors(['email' => 'Your account works only on the school network. Connect to the school Wi-Fi and sign in again.']);
        }

        return $next($request);
    }
}
