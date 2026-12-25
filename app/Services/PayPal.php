<?php

namespace App\Services;

use App\Contracts\PaymentGateway as PaymentGatewayContract;
use App\Models\GatewayEvent;
use App\Models\OnlineCheckout;
use App\Models\PaymentGateway;
use App\Models\StudentAccount;
use App\Models\User;
use App\Services\Payments\CheckoutSettlement;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * PayPal REST (Orders v2) through Laravel's Http client: OAuth client-credentials token, create order,
 * approve redirect, capture on return or webhook, webhook signature check through PayPal's verify API.
 * Test mode = PayPal Sandbox. Client id/secret live encrypted on PaymentGateway; never logged.
 */
class PayPal implements PaymentGatewayContract
{
    public const SANDBOX = 'https://api-m.sandbox.paypal.com';

    public const LIVE = 'https://api-m.paypal.com';

    public const EVENTS = ['CHECKOUT.ORDER.APPROVED', 'PAYMENT.CAPTURE.COMPLETED'];

    public function __construct(public PaymentGateway $gateway) {}

    public static function make(): self
    {
        return new self(PaymentGateway::paypal());
    }

    public function key(): string
    {
        return 'paypal';
    }

    public function label(): string
    {
        return __('gateways.pay_with_paypal');
    }

    public function usable(): bool
    {
        return $this->gateway->usable();
    }

    public static function base(string $mode): string
    {
        return $mode === 'live' ? self::LIVE : self::SANDBOX;
    }

    /** OAuth 2 client-credentials token, or null when PayPal refuses the keys. */
    private function token(?string $mode = null): ?string
    {
        $mode ??= $this->gateway->mode;
        $r = Http::baseUrl(self::base($mode))->acceptJson()->timeout(15)->asForm()
            ->withBasicAuth((string) $this->gateway->key('public_key', $mode), (string) $this->gateway->key('secret_key', $mode))
            ->post('/v1/oauth2/token', ['grant_type' => 'client_credentials']);
        if (! $r->successful()) {
            Log::warning('paypal.token_failed', ['status' => $r->status()]);

            return null;
        }

        return $r->json('access_token');
    }

    private function http(?string $mode = null): PendingRequest
    {
        $mode ??= $this->gateway->mode;
        $token = $this->token($mode);
        if (! $token) {
            throw new PayMongoError(__('gateways.paypal_auth_failed'));
        }

        return Http::baseUrl(self::base($mode))->acceptJson()->asJson()->timeout(15)->withToken($token);
    }

    public function testConnection(?string $mode = null): array
    {
        try {
            $ok = (bool) $this->token($mode);
            $msg = $ok ? __('gateways.paypal_test_ok') : __('gateways.paypal_auth_failed');
        } catch (\Throwable) {
            $ok = false;
            $msg = __('gateways.paypal_unreachable');
        }
        $this->gateway->update(['last_tested_at' => now(), 'last_test_result' => mb_substr($msg, 0, 255)]);

        return [$ok, $msg];
    }

    public function registerWebhook(string $url, ?string $mode = null): array
    {
        $mode ??= $this->gateway->mode;
        try {
            $http = $this->http($mode);
            $list = $http->get('/v1/notifications/webhooks');
            foreach ($list->json('webhooks') ?? [] as $hook) {
                if (($hook['url'] ?? null) === $url) {
                    $this->gateway->update([$mode.'_webhook_id' => $hook['id']]);

                    return [true, __('payments.webhook_reused')];
                }
            }
            $r = $http->post('/v1/notifications/webhooks', ['url' => $url, 'event_types' => array_map(fn ($e) => ['name' => $e], self::EVENTS)]);
            if (! $r->successful() || ! $r->json('id')) {
                return [false, __('gateways.paypal_refused', ['code' => $r->status()])];
            }
            $this->gateway->update([$mode.'_webhook_id' => $r->json('id')]);

            return [true, __('payments.webhook_created')];
        } catch (\Throwable) {
            return [false, __('gateways.paypal_unreachable')];
        }
    }

    public function checkout(?StudentAccount $account, float $amount, string $purpose, User $user, string $successUrl, string $cancelUrl, ?string $payKey = null, bool $isTest = false): array
    {
        try {
            $r = $this->http()->withHeaders(['PayPal-Request-Id' => 'order-'.Str::uuid()])->post('/v2/checkout/orders', [
                'intent' => 'CAPTURE',
                'purchase_units' => [[
                    'amount' => ['currency_code' => 'PHP', 'value' => number_format($amount, 2, '.', '')],
                    'description' => mb_substr($purpose, 0, 127),
                    'custom_id' => 'SS-'.$user->id,
                ]],
                'application_context' => ['return_url' => $successUrl, 'cancel_url' => $cancelUrl, 'user_action' => 'PAY_NOW', 'shipping_preference' => 'NO_SHIPPING'],
            ]);
        } catch (PayMongoError $e) {
            throw $e;
        } catch (\Throwable) {
            throw new PayMongoError(__('payments.checkout_failed'));
        }
        $approve = collect($r->json('links') ?? [])->first(fn ($l) => in_array($l['rel'] ?? '', ['approve', 'payer-action'], true))['href'] ?? null;
        if (! $r->successful() || ! $r->json('id') || ! $approve) {
            Log::warning('paypal.checkout_failed', ['status' => $r->status()]);
            throw new PayMongoError(__('payments.checkout_failed'));
        }
        $checkout = OnlineCheckout::create([
            'provider' => 'paypal', 'student_account_id' => $account?->id, 'user_id' => $user->id, 'checkout_id' => $r->json('id'),
            'amount' => $amount, 'purpose' => $purpose, 'pay_key' => $payKey, 'livemode' => $this->gateway->mode === 'live', 'is_test' => $isTest,
        ]);

        return [$checkout, (string) $approve];
    }

    /**
     * Capture an approved order and record the payment. Safe to call twice (return URL + webhook):
     * a paid checkout is skipped, and "already captured" is read back from PayPal instead of failing.
     */
    public function capture(OnlineCheckout $checkout): bool
    {
        if ($checkout->status === 'paid') {
            return true;
        }
        $mode = $checkout->livemode ? 'live' : 'test';
        $http = $this->http($mode);
        $r = $http->withHeaders(['PayPal-Request-Id' => 'capture-'.$checkout->checkout_id])
            ->post('/v2/checkout/orders/'.rawurlencode($checkout->checkout_id).'/capture');
        if (! $r->successful()) {
            // ORDER_ALREADY_CAPTURED (422) or a retry: ask PayPal for the order's real state.
            $r = $http->get('/v2/checkout/orders/'.rawurlencode($checkout->checkout_id));
        }
        if (! $r->successful() || $r->json('status') !== 'COMPLETED') {
            return false;
        }
        // An order can be COMPLETED while its capture is still PENDING (review, eCheck, currency not held).
        // Settle only a COMPLETED capture for the exact amount; otherwise wait for PAYMENT.CAPTURE.COMPLETED.
        $capture = (array) $r->json('purchase_units.0.payments.captures.0', []);
        if (! self::captureMatches($checkout, $capture)) {
            return false;
        }
        CheckoutSettlement::settle($checkout, (string) ($capture['id'] ?? $checkout->checkout_id));

        return true;
    }

    /** A capture counts only when COMPLETED and for exactly the checkout's amount in PHP. */
    public static function captureMatches(OnlineCheckout $checkout, array $capture): bool
    {
        return ($capture['status'] ?? null) === 'COMPLETED'
            && ($capture['amount']['currency_code'] ?? null) === 'PHP'
            && isset($capture['amount']['value'])
            && number_format((float) $capture['amount']['value'], 2, '.', '') === number_format((float) $checkout->amount, 2, '.', '');
    }

    /** Ask PayPal whether these webhook headers + body are genuine (verify-webhook-signature). Returns the mode, or null. */
    public function verify(array $headers, string $body): ?string
    {
        $event = json_decode($body, true);
        if (! is_array($event)) {
            return null;
        }
        foreach (['test', 'live'] as $mode) {
            $hookId = $this->gateway->key('webhook_id', $mode);
            if (! $hookId || ! $this->gateway->key('secret_key', $mode)) {
                continue;
            }
            try {
                $r = $this->http($mode)->post('/v1/notifications/verify-webhook-signature', [
                    'auth_algo' => $headers['paypal-auth-algo'] ?? '', 'cert_url' => $headers['paypal-cert-url'] ?? '',
                    'transmission_id' => $headers['paypal-transmission-id'] ?? '', 'transmission_sig' => $headers['paypal-transmission-sig'] ?? '',
                    'transmission_time' => $headers['paypal-transmission-time'] ?? '', 'webhook_id' => $hookId, 'webhook_event' => $event,
                ]);
                if ($r->successful() && $r->json('verification_status') === 'SUCCESS') {
                    return $mode;
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return null;
    }

    /** Apply a stored PayPal webhook event (idempotent). */
    public static function process(GatewayEvent $event): void
    {
        if ($event->status === 'processed') {
            return;
        }
        $resource = $event->payload['resource'] ?? [];
        $orderId = match ($event->type) {
            'CHECKOUT.ORDER.APPROVED' => $resource['id'] ?? null,
            'PAYMENT.CAPTURE.COMPLETED' => $resource['supplementary_data']['related_ids']['order_id'] ?? null,
            default => null,
        };
        $checkout = $orderId ? OnlineCheckout::where('provider', 'paypal')->where('checkout_id', (string) $orderId)->first() : null;
        if (! $checkout) {
            $event->update(['status' => 'ignored', 'message' => $orderId ? 'Unknown checkout' : null, 'processed_at' => now()]);

            return;
        }
        $already = $checkout->status === 'paid';
        if (! $already) {
            if ($event->type === 'PAYMENT.CAPTURE.COMPLETED') {
                if (! self::captureMatches($checkout, $resource)) {
                    $event->update(['status' => 'ignored', 'message' => 'Capture not completed or amount mismatch', 'processed_at' => now()]);

                    return;
                }
                CheckoutSettlement::settle($checkout, (string) ($resource['id'] ?? $checkout->checkout_id));
            } else {
                self::make()->capture($checkout);
            }
        }
        $event->update(['status' => 'processed', 'message' => $already ? 'Already paid' : null, 'processed_at' => now()]);
    }
}
