<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessGatewayEvent;
use App\Models\GatewayEvent;
use App\Models\PaymentGateway;
use App\Models\Student;
use App\Services\Billing;
use App\Services\Payments\Gateways;
use App\Services\Payments\OpenCheckout;
use App\Services\PayMongo;
use App\Services\PayMongoError;
use App\Support\ParentAccess;
use App\Support\PaymentMethods;
use App\Support\PayOptions;
use App\Support\Role;
use App\Support\School;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/** PayMongo guided setup (admin), hosted checkout (families) and the signed webhook. */
class PayMongoController extends Controller
{
    // ------------------------------------------------------------ admin: settings

    public function edit()
    {
        $g = PaymentGateway::paymongo();
        $url = route('paymongo.webhook');

        return view('finance.paymongo', [
            'g' => $g,
            'webhookUrl' => $url,
            'webhookWarning' => ! str_starts_with($url, 'https://') || preg_match('#^https?://(localhost|127\.|10\.|192\.168\.|[^/]+\.local\b)#', $url),
            'canReceive' => School::allows('payment_webhooks'),
            'masks' => collect(PaymentGateway::SECRETS)->mapWithKeys(fn ($k) => [$k => PaymentGateway::mask($g->{$k})]),
            'events' => GatewayEvent::where('provider', 'paymongo')->latest()->take(20)->get(),
        ]);
    }

    public function update(Request $request)
    {
        $msg = self::apply($request->all());

        return str_starts_with($msg, '!') ? back()->withErrors(['mode' => substr($msg, 1)]) : back()->with('ok', $msg);
    }

    /**
     * Validate and save PayMongo settings (Settings page and the setup wizard's Payments part).
     * Blank key fields keep the saved key (keys are never sent back to the browser).
     * Returns the message; one starting with "!" is a refusal.
     */
    public static function apply(array $input): string
    {
        $g = PaymentGateway::paymongo();
        $d = Validator::make($input, [
            'mode' => 'required|in:test,live',
            'enabled' => 'boolean',
            'methods' => 'array|min:1', 'methods.*' => 'in:'.implode(',', array_keys(PaymentMethods::PAYMONGO)),
            'test_secret_key' => ['nullable', 'string', 'max:200', 'regex:/^sk_test_[A-Za-z0-9]+$/'],
            'test_public_key' => ['nullable', 'string', 'max:200', 'regex:/^pk_test_[A-Za-z0-9]+$/'],
            'live_secret_key' => ['nullable', 'string', 'max:200', 'regex:/^sk_live_[A-Za-z0-9]+$/'],
            'live_public_key' => ['nullable', 'string', 'max:200', 'regex:/^pk_live_[A-Za-z0-9]+$/'],
        ], ['*.regex' => __('payments.key_format')])->validate();
        $enabled = filter_var($input['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if ($d['mode'] === 'live' && ! $g->test_paid_at) {
            return '!'.__('payments.live_needs_test');
        }
        $data = ['mode' => $d['mode'], 'enabled' => $enabled, 'methods' => $d['methods'] ?? $g->methods];
        foreach (['test_secret_key', 'test_public_key', 'live_secret_key', 'live_public_key'] as $k) {
            if (! empty($d[$k])) {
                $data[$k] = $d[$k];
            }
        }
        $g->update($data);

        return $enabled && ! $g->ready() ? __('payments.saved_not_ready') : __('payments.saved');
    }

    public function test()
    {
        $g = PaymentGateway::paymongo();
        if (! $g->key('secret_key')) {
            return back()->withErrors(['test' => __('payments.need_key')]);
        }
        [$ok, $msg] = (new PayMongo($g))->testConnection();

        return $ok ? back()->with('ok', $msg) : back()->withErrors(['test' => $msg]);
    }

    public function registerWebhook()
    {
        $g = PaymentGateway::paymongo();
        if (! $g->key('secret_key')) {
            return back()->withErrors(['webhook' => __('payments.need_key')]);
        }
        [$ok, $msg] = (new PayMongo($g))->registerWebhook(route('paymongo.webhook'));

        return $ok ? back()->with('ok', $msg) : back()->withErrors(['webhook' => $msg]);
    }

    public function testPayment(Request $request)
    {
        $g = PaymentGateway::paymongo();
        if ($g->mode !== 'test' || ! $g->ready('test')) {
            return back()->withErrors(['test_payment' => __('payments.test_payment_needs_setup')]);
        }
        try {
            $url = OpenCheckout::url(new PayMongo($g), false, null, 100, __('payments.test_payment_item'), $request->user(),
                route('paymongo.edit'), route('paymongo.edit'), null, true);
        } catch (PayMongoError $e) {
            return back()->withErrors(['test_payment' => $e->getMessage()]);
        }

        return redirect()->away($url);
    }

    // ------------------------------------------------------------ family: hosted checkout

    /** Hosted checkout through any switched-on gateway (PayMongo, PayPal). */
    public function checkout(Request $request, Student $student, string $gateway = 'paymongo')
    {
        $g = Gateways::make($gateway);
        abort_unless(School::allows('parent_accounts') && $g && $g->usable(), 404);
        $u = $request->user();
        $allowed = match ($u->role) {
            Role::STUDENT => $student->user_id === $u->id && ParentAccess::studentMayPay($student),
            Role::PARENT => ParentAccess::allows($u, $student, 'pay'),
            default => false,
        };
        abort_unless($allowed, 403);
        $account = $student->currentEnrollment()?->account;
        abort_unless($account && $account->balance() > 0, 404);
        $d = $request->validate([
            'amount' => 'required|numeric|min:20|max:'.max(20, $account->balance()),
            'purpose' => 'nullable|max:255', 'pay_key' => 'nullable|max:255',
        ], ['amount.max' => __('payments.over_balance', ['balance' => Billing::peso($account->balance())]), 'amount.min' => __('payments.min_amount')]);
        if (PayOptions::clashesWithPending($account, $d['pay_key'] ?? null)) {
            return back()->withInput()->withErrors(['pay_key' => __('payments.already_pending')]);
        }
        try {
            $success = $gateway === 'paypal' ? route('portal.paypal.return') : route('portal.account', ['paid' => 1]);
            $url = OpenCheckout::url($g, PaymentGateway::for($gateway)->mode === 'live', $account, (float) $d['amount'], ($d['purpose'] ?? null) ?: __('payments.default_purpose', ['name' => $student->first_name]),
                $u, $success, route('portal.account'), $d['pay_key'] ?? null);
        } catch (PayMongoError $e) {
            return back()->withInput()->withErrors(['amount' => $e->getMessage()]);
        }

        return redirect()->away($url);
    }

    // ------------------------------------------------------------ PayMongo → us

    public function webhook(Request $request)
    {
        $body = $request->getContent();
        $mode = PayMongo::make()->verify($request->header('Paymongo-Signature'), $body);
        if (! $mode) {
            Log::warning('paymongo.bad_signature', ['ip' => $request->ip()]);

            return response()->json(['error' => 'invalid signature'], 401);
        }
        $payload = json_decode($body, true);
        $id = $payload['data']['id'] ?? null;
        $type = $payload['data']['attributes']['type'] ?? null;
        if (! is_string($id) || ! is_string($type)) {
            return response()->json(['error' => 'bad payload'], 422);
        }
        try {
            $event = GatewayEvent::create(['provider' => 'paymongo', 'event_id' => mb_substr($id, 0, 80), 'type' => mb_substr($type, 0, 80),
                'livemode' => (bool) ($payload['data']['attributes']['livemode'] ?? $mode === 'live'), 'payload' => $payload]);
        } catch (UniqueConstraintViolationException) {
            return response()->json(['ok' => true, 'duplicate' => true]); // already received: idempotent
        }
        ProcessGatewayEvent::dispatch($event->id);

        return response()->json(['ok' => true]);
    }
}
