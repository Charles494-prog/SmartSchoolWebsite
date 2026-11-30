<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Double clicks and retries never save twice. Forms carry a one-time key (_idem, added by
 * resources/js/idempotency.js); API clients send an Idempotency-Key header. The first request with a key
 * wins; a repeat within 10 minutes is answered with "already saved" instead of running again.
 * A key is released when the first attempt fails, so a real retry still works.
 */
class Idempotency
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->header('Idempotency-Key') ?: $request->input('_idem');
        if (! $key || $request->isMethodSafe() || ! is_string($key) || ! preg_match('/^[A-Za-z0-9-]{16,64}$/', $key)) {
            return $next($request);
        }
        $cacheKey = 'idem:'.($request->user()?->id ?? $request->ip()).':'.$key;
        if (! Cache::add($cacheKey, 1, now()->addMinutes(10))) {
            return $request->expectsJson()
                ? response()->json(['message' => __('ui.already_saved'), 'code' => 'duplicate'], 409)
                : back()->with('ok', __('ui.already_saved'));
        }
        try {
            $response = $next($request);
        } catch (Throwable $e) {
            Cache::forget($cacheKey);
            throw $e;
        }
        if ($response->getStatusCode() >= 400 || session()->has('errors')) {
            Cache::forget($cacheKey);
        }

        return $response;
    }
}
