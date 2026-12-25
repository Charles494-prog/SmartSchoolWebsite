<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locales = config('smartschool.locales', []);
        $picked = $request->query('lang');
        if (! $request->user() && $request->hasSession() && is_string($picked) && isset($locales[$picked])) {
            $request->session()->put('locale', $picked);
            Cookie::queue('locale', $picked, 60 * 24 * 365);
        }
        $kept = $request->cookie('locale');
        if ($request->hasSession() && ! $request->session()->has('locale') && is_string($kept) && isset($locales[$kept])) {
            $request->session()->put('locale', $kept);
        }
        $locale = $request->user()?->pref('locale') ?? ($request->hasSession() ? $request->session()->get('locale') : null);
        if (is_string($locale) && isset($locales[$locale])) {
            app()->setLocale($locale);
        }

        return $next($request);
    }
}
