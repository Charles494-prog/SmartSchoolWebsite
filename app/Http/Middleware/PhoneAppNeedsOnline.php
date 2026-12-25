<?php

namespace App\Http\Middleware;

use App\Support\PhoneApp;
use App\Support\School;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PhoneAppNeedsOnline
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! PhoneApp::isOpen() || School::allows('mobile_app') || $request->routeIs('school.logo', 'pwa.*', 'logout')) {
            return $next($request);
        }
        if ($request->expectsJson()) {
            return response()->json(['message' => __('modes.app_title')], 403);
        }

        return response()->view('public.phone-app-school-only', [
            'school' => School::name() ?: 'E-Skwela',
            'computer' => false,
        ], 403)->header('Cache-Control', 'no-store');
    }
}
