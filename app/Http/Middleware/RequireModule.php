<?php

namespace App\Http\Middleware;

use App\Support\School;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Routes of a module that is turned off answer 404, as if they did not exist. */
class RequireModule
{
    public function handle(Request $request, Closure $next, string ...$modules): Response
    {
        foreach ($modules as $m) {
            abort_unless(School::module($m), 404);
        }

        return $next($request);
    }
}
