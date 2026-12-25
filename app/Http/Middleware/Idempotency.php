<?php

namespace App\Http\Middleware;

use App\Support\RowLock;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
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
    public const MONEY_ROUTES = [
        'portal.shop.checkout', 'portal.pay', 'portal.paymongo', 'portal.gateway', 'portal.services.request',
        'finance.pay', 'finance.void', 'finance.adjust', 'finance.reverse', 'finance.proofs.review', 'finance.requests.act',
        'services.requests.update', 'shop.walkin', 'shop.orders.status',
        'payroll.store', 'payroll.finalize', 'payroll.paid', 'paymongo.test-payment',
    ];

    public const KEEP_DAYS = 30;

    private const WAIT_SECONDS = 10;

    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->header('Idempotency-Key') ?: $request->input('_idem');
        $valid = is_string($key) && preg_match('/^[A-Za-z0-9-]{16,64}$/', $key);
        if ($request->isMethodSafe()) {
            return $next($request);
        }
        if (in_array($request->route()?->getName(), self::MONEY_ROUTES, true)) {
            return $valid ? $this->money($request, $next, $key) : $this->refuse($request, 'idem_missing', 422);
        }

        return $valid ? $this->brief($request, $next, $key) : $next($request);
    }

    private function brief(Request $request, Closure $next, string $key): Response
    {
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

    private function money(Request $request, Closure $next, string $key): Response
    {
        $id = ['owner' => $request->user() ? 'user:'.$request->user()->id : 'ip:'.$request->ip(), 'key' => $key];
        $fingerprint = $this->fingerprint($request);
        $giveUp = microtime(true) + self::WAIT_SECONDS;
        while (! DB::table('idempotency_keys')->insertOrIgnore($id + ['route' => (string) $request->route()->getName(), 'fingerprint' => $fingerprint,
            'state' => 'running', 'created_at' => now(), 'updated_at' => now()])) {
            $first = DB::table('idempotency_keys')->where($id)->first();
            if ($first && ! hash_equals($first->fingerprint, $fingerprint)) {
                return $this->refuse($request, 'idem_changed', 409);
            }
            if ($first?->state === 'done') {
                return $this->repeat($request, (array) json_decode((string) $first->response, true));
            }
            if (microtime(true) > $giveUp) {
                return $this->refuse($request, 'idem_running', 409);
            }
            usleep(100000);
        }
        try {
            $response = $next($request);
        } catch (Throwable $e) {
            $this->release($request, $id);
            throw $e;
        }
        if ($response->getStatusCode() >= 500) {
            $this->release($request, $id);
        } elseif ($response->getStatusCode() >= 400 || array_intersect(['errors', 'error'], $this->flashed($request))) {
            DB::table('idempotency_keys')->where($id)->delete();
        } else {
            DB::table('idempotency_keys')->where($id)->update(['state' => 'done', 'response' => json_encode($this->remember($request, $response)), 'updated_at' => now()]);
        }

        return $response;
    }

    private function release(Request $request, array $id): void
    {
        $row = DB::table('idempotency_keys')->where($id);
        $request->attributes->get(RowLock::SAVED)
            ? $row->update(['state' => 'done', 'response' => '{}', 'updated_at' => now()])
            : $row->delete();
    }

    private function flashed(Request $request): array
    {
        return $request->hasSession() ? (array) $request->session()->get('_flash.new', []) : [];
    }

    private function remember(Request $request, Response $response): array
    {
        if (! $response instanceof RedirectResponse) {
            return ['json' => $request->expectsJson() ? json_decode((string) $response->getContent(), true) : null, 'status' => $response->getStatusCode()];
        }
        $keep = array_filter($this->flashed($request), fn ($k) => $k !== '_old_input' && is_scalar($request->session()->get($k)));

        return ['to' => $response->getTargetUrl(), 'with' => array_combine($keep, array_map(fn ($k) => $request->session()->get($k), $keep))];
    }

    private function repeat(Request $request, array $first): Response
    {
        if (isset($first['to'])) {
            return redirect()->away($first['to'])->with($first['with'] ?? []);
        }

        return isset($first['json']) ? response()->json($first['json'], $first['status'] ?? 200) : back()->with('ok', __('ui.already_saved'));
    }

    private function refuse(Request $request, string $why, int $status): Response
    {
        return $request->expectsJson()
            ? response()->json(['message' => __('ui.'.$why), 'code' => $why], $status)
            : back()->withInput($request->except('_idem', '_token'))->with('error', __('ui.'.$why));
    }

    private function fingerprint(Request $request): string
    {
        $data = $request->except(['_token', '_idem']);
        array_walk_recursive($data, function (&$v) {
            $v = $v instanceof UploadedFile ? 'file:'.($v->isValid() ? hash_file('sha256', $v->getRealPath()) : $v->getError().':'.$v->getClientOriginalName()) : (is_null($v) ? '' : (is_scalar($v) ? (string) $v : json_encode($v)));
        });
        $sort = function (array $a) use (&$sort) {
            ksort($a);

            return array_map(fn ($v) => is_array($v) ? $sort($v) : $v, $a);
        };

        return hash('sha256', $request->method().' '.$request->path().' '.json_encode($sort($data), JSON_INVALID_UTF8_SUBSTITUTE));
    }
}
