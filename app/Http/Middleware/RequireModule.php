<?php

namespace App\Http\Middleware;

use App\Support\School;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireModule
{
    public function handle(Request $request, Closure $next, string ...$modules): Response
    {
        foreach ($modules as $m) {
            abort_unless(School::allows($m), 404);
        }

        return $next($request);
    }
}
