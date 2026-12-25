<?php

use App\Http\Middleware\AccountGuard;
use App\Http\Middleware\EnsureOnboarded;
use App\Http\Middleware\Idempotency;
use App\Http\Middleware\LanOnlyAccess;
use App\Http\Middleware\PhoneAppNeedsOnline;
use App\Http\Middleware\QuizLockIn;
use App\Http\Middleware\RequestId;
use App\Http\Middleware\RequireModule;
use App\Http\Middleware\RoleMiddleware;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['role' => RoleMiddleware::class, 'module' => RequireModule::class, 'needs' => RequireModule::class]);
        $middleware->prepend(RequestId::class);
        $middleware->append(SecurityHeaders::class);
        $middleware->web(replace: [StartSession::class => App\Http\Middleware\StartSession::class]);
        $middleware->appendToGroup('web', AccountGuard::class);
        $middleware->appendToGroup('web', LanOnlyAccess::class);
        $middleware->appendToGroup('web', SetLocale::class);
        $middleware->appendToGroup('web', PhoneAppNeedsOnline::class);
        $middleware->appendToGroup('web', EnsureOnboarded::class);
        $middleware->appendToGroup('web', Idempotency::class);
        $middleware->appendToGroup('web', QuizLockIn::class);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        // Every reported error carries enough to find it from the reference ID on the error page:
        // URL, method, the first app frame, and both the real and the effective (impersonated) user.
        $exceptions->context(function () {
            $request = request();
            $effective = $request->user()?->id;

            return [
                'url' => $request->fullUrl(),
                'method' => $request->method(),
                'effective_user_id' => $effective,
                'real_user_id' => $request->hasSession() ? ($request->session()->get('dev_real_user_id') ?? $effective) : $effective,
            ];
        });
        $exceptions->report(function (Throwable $e) {
            $frame = collect($e->getTrace())->first(fn ($f) => isset($f['file']) && str_starts_with($f['file'], app_path()));
            if ($frame) {
                Log::withContext(['origin' => str_replace(base_path().'/', '', $frame['file']).':'.$frame['line']]);
            }
        });
        // An old or altered setup link: the friendly "this link no longer works" page, not a bare 403.
        $exceptions->render(function (InvalidSignatureException $e, Request $request) {
            if ($request->routeIs('account.setup', 'account.setup.store')) {
                return response()->view('account-setup.expired', [], 410);
            }
        });
        // Never leak internals: JSON errors get a message + request ID only.
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->expectsJson() || config('app.debug')
                || $e instanceof ValidationException || $e instanceof AuthenticationException) {
                return null;
            }
            $status = $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500;

            return response()->json([
                'message' => $status >= 500 ? 'Something went wrong. Please try again.' : ($e->getMessage() ?: 'Request not allowed.'),
                'request_id' => $request->attributes->get('request_id'),
            ], $status);
        });
    })->create();
