<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Use the signed-in person's chosen language (English by default). */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->user()?->pref('locale');
        if (is_string($locale) && array_key_exists($locale, config('smartschool.locales', []))) {
            app()->setLocale($locale);
        }

        return $next($request);
    }
}
