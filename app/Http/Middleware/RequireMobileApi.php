<?php

namespace App\Http\Middleware;

use App\Support\School;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The mobile API exists only where the mode allows the mobile app (people must reach the server). */
class RequireMobileApi
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(School::allows('mobile_app'), 404);
        $u = $request->user();
        if ($u && ! $u->is_active) {
            $u->currentAccessToken()?->delete();
            abort(403, 'This account is deactivated. Please contact the school.');
        }

        return $next($request);
    }
}
