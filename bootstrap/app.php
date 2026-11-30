<?php

use App\Http\Middleware\AccountGuard;
use App\Http\Middleware\EnsureOnboarded;
use App\Http\Middleware\Idempotency;
use App\Http\Middleware\LanOnlyAccess;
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
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['role' => RoleMiddleware::class, 'module' => RequireModule::class]);
        $middleware->prepend(RequestId::class);
        $middleware->append(SecurityHeaders::class);
        $middleware->appendToGroup('web', AccountGuard::class);
        $middleware->appendToGroup('web', LanOnlyAccess::class);
        $middleware->appendToGroup('web', SetLocale::class);
        $middleware->appendToGroup('web', EnsureOnboarded::class);
        $middleware->appendToGroup('web', Idempotency::class);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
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
