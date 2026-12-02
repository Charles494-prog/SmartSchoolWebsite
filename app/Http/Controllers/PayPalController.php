<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessGatewayEvent;
use App\Models\GatewayEvent;
use App\Models\OnlineCheckout;
use App\Models\PaymentGateway;
use App\Services\PayMongoError;
use App\Services\PayPal;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/** PayPal setup (admin), the family's return from PayPal (capture) and PayPal's signed webhook. */
class PayPalController extends Controller
{
    public function edit()
    {
        return view('finance.paypal', ['events' => GatewayEvent::where('provider', 'paypal')->latest()->take(20)->get()]);
    }

    public function update(Request $request)
    {
        return back()->with('ok', self::apply($request->all()));
    }

    /** Validate and save PayPal settings (Settings page and the setup wizard). Blank keys keep the saved ones. */
    public static function apply(array $input): string
    {
        $key = ['nullable', 'string', 'max:200', 'regex:/^[A-Za-z0-9_\-]{10,200}$/'];
        $d = Validator::make($input, [
            'mode' => 'required|in:test,live', 'enabled' => 'boolean',
            'test_public_key' => $key, 'test_secret_key' => $key, 'live_public_key' => $key, 'live_secret_key' => $key,
        ], ['*.regex' => __('gateways.paypal_key_format')])->validate();
        $g = PaymentGateway::paypal();
        $enabled = filter_var($input['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $data = ['mode' => $d['mode'], 'enabled' => $enabled];
        foreach (['test_public_key', 'test_secret_key', 'live_public_key', 'live_secret_key'] as $k) {
            if (! empty($d[$k])) {
                $data[$k] = $d[$k];
            }
        }
        $g->update($data);

        return $enabled && ! $g->ready() ? __('gateways.paypal_saved_not_ready') : __('gateways.paypal_saved');
    }

    public function test()
    {
        $g = PaymentGateway::paypal();
        if (! $g->ready()) {
            return back()->withErrors(['paypal' => __('gateways.paypal_need_keys')]);
        }
        [$ok, $msg] = (new PayPal($g))->testConnection();

        return $ok ? back()->with('ok', $msg) : back()->withErrors(['paypal' => $msg]);
    }

    public function registerWebhook()
    {
        $g = PaymentGateway::paypal();
        if (! $g->ready()) {
            return back()->withErrors(['paypal' => __('gateways.paypal_need_keys')]);
        }
        [$ok, $msg] = (new PayPal($g))->registerWebhook(route('paypal.webhook'));

        return $ok ? back()->with('ok', $msg) : back()->withErrors(['paypal' => $msg]);
    }

    /** The family is back from PayPal (?token=ORDER_ID): capture now, so it works even without a webhook. */
    public function returned(Request $request)
    {
        $id = (string) $request->query('token', '');
        $checkout = OnlineCheckout::where('provider', 'paypal')->where('checkout_id', $id)->first();
        abort_unless($checkout && $checkout->user_id === $request->user()->id, 404);
        try {
            $ok = PayPal::make()->capture($checkout);
        } catch (PayMongoError) {
            $ok = false;
        }

        return $ok
            ? redirect()->route('portal.account')->with('ok', __('gateways.paypal_paid'))
            : redirect()->route('portal.account')->with('error', __('gateways.paypal_not_captured'));
    }

    public function webhook(Request $request)
    {
        $body = $request->getContent();
        $headers = collect(['paypal-auth-algo', 'paypal-cert-url', 'paypal-transmission-id', 'paypal-transmission-sig', 'paypal-transmission-time'])
            ->mapWithKeys(fn ($h) => [$h => (string) $request->header($h)])->all();
        $mode = in_array('', $headers, true) ? null : PayPal::make()->verify($headers, $body);
        if (! $mode) {
            Log::warning('paypal.bad_signature', ['ip' => $request->ip()]);

            return response()->json(['error' => 'invalid signature'], 401);
        }
        $payload = json_decode($body, true);
        $id = $payload['id'] ?? null;
        $type = $payload['event_type'] ?? null;
        if (! is_string($id) || ! is_string($type)) {
            return response()->json(['error' => 'bad payload'], 422);
        }
        try {
            $event = GatewayEvent::create(['provider' => 'paypal', 'event_id' => mb_substr($id, 0, 80), 'type' => mb_substr($type, 0, 80),
                'livemode' => $mode === 'live', 'payload' => $payload]);
        } catch (UniqueConstraintViolationException) {
            return response()->json(['ok' => true, 'duplicate' => true]);
        }
        ProcessGatewayEvent::dispatch($event->id);

        return response()->json(['ok' => true]);
    }
}
