<?php

namespace App\Services;

use App\Models\GatewayEvent;
use App\Models\OnlineCheckout;
use App\Models\PaymentGateway;
use App\Models\StudentAccount;
use App\Models\User;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * PayMongo (https://developers.paymongo.com): checkout sessions, webhook registration and
 * webhook signature checks. Keys live encrypted on PaymentGateway; never logged.
 */
class PayMongo
{
    public const API = 'https://api.paymongo.com/v1';

    /** Webhook timestamps older than this (seconds) are rejected as replays. */
    public const TOLERANCE = 300;

    public const EVENTS = ['checkout_session.payment.paid', 'payment.failed'];

    public function __construct(public PaymentGateway $gateway) {}

    public static function make(): self
    {
        return new self(PaymentGateway::paymongo());
    }

    private function http(?string $mode = null): PendingRequest
    {
        return Http::baseUrl(self::API)->acceptJson()->asJson()->timeout(15)
            ->withBasicAuth((string) $this->gateway->key('secret_key', $mode), '');
    }

    /** Check the secret key works. Returns [ok, message]. */
    public function testConnection(?string $mode = null): array
    {
        try {
            $r = $this->http($mode)->get('/webhooks');
            $ok = $r->successful();
            $msg = $ok ? __('payments.test_ok') : __('payments.test_failed', ['code' => $r->status()]);
        } catch (\Throwable $e) {
            $ok = false;
            $msg = __('payments.test_unreachable');
        }
        $this->gateway->update(['last_tested_at' => now(), 'last_test_result' => mb_substr($msg, 0, 255)]);

        return [$ok, $msg];
    }

    /** Create the webhook once per mode; if one already points at our URL, reuse it (enable it if disabled). */
    public function registerWebhook(string $url, ?string $mode = null): array
    {
        $mode ??= $this->gateway->mode;
        try {
            $list = $this->http($mode)->get('/webhooks');
            if (! $list->successful()) {
                return [false, __('payments.test_failed', ['code' => $list->status()])];
            }
            foreach ($list->json('data') ?? [] as $hook) {
                if (($hook['attributes']['url'] ?? null) === $url) {
                    if (($hook['attributes']['status'] ?? '') === 'disabled') {
                        $this->http($mode)->post('/webhooks/'.$hook['id'].'/enable');
                    }
                    $secret = $hook['attributes']['secret_key'] ?? $this->gateway->key('webhook_secret', $mode);
                    $this->gateway->update([$mode.'_webhook_id' => $hook['id'], $mode.'_webhook_secret' => $secret]);

                    return [true, __('payments.webhook_reused')];
                }
            }
            $r = $this->http($mode)->post('/webhooks', ['data' => ['attributes' => ['url' => $url, 'events' => self::EVENTS]]]);
            if (! $r->successful()) {
                return [false, __('payments.test_failed', ['code' => $r->status()])];
            }
            $this->gateway->update([$mode.'_webhook_id' => $r->json('data.id'), $mode.'_webhook_secret' => $r->json('data.attributes.secret_key')]);

            return [true, __('payments.webhook_created')];
        } catch (\Throwable $e) {
            return [false, __('payments.test_unreachable')];
        }
    }

    /** Start a hosted checkout. Returns [OnlineCheckout, checkout_url] or throws PayMongoError. */
    public function checkout(?StudentAccount $account, float $amount, string $purpose, User $user, string $successUrl, string $cancelUrl, ?string $payKey = null, bool $isTest = false): array
    {
        $r = $this->http()->post('/checkout_sessions', ['data' => ['attributes' => [
            'line_items' => [['name' => mb_substr($purpose, 0, 100), 'amount' => (int) round($amount * 100), 'currency' => 'PHP', 'quantity' => 1]],
            'payment_method_types' => array_values($this->gateway->methods ?: ['gcash']),
            'description' => mb_substr($purpose, 0, 100),
            'send_email_receipt' => false, 'show_line_items' => true,
            'success_url' => $successUrl, 'cancel_url' => $cancelUrl,
            'reference_number' => 'SS-'.now()->format('ymdHis').'-'.$user->id,
        ]]]);
        if (! $r->successful() || ! $r->json('data.id')) {
            Log::warning('paymongo.checkout_failed', ['status' => $r->status()]);
            throw new PayMongoError(__('payments.checkout_failed'));
        }
        $checkout = OnlineCheckout::create([
            'student_account_id' => $account?->id, 'user_id' => $user->id, 'checkout_id' => $r->json('data.id'),
            'amount' => $amount, 'purpose' => $purpose, 'pay_key' => $payKey, 'livemode' => $this->gateway->mode === 'live', 'is_test' => $isTest,
        ]);

        return [$checkout, (string) $r->json('data.attributes.checkout_url')];
    }

    /**
     * Verify the Paymongo-Signature header ("t=…,te=…,li=…"): HMAC-SHA256 of "t.body" with the webhook
     * secret, timing-safe compare, stale timestamps rejected. Tries both modes' secrets.
     */
    public function verify(?string $header, string $body, ?int $now = null): ?string
    {
        if (! $header) {
            return null;
        }
        $parts = [];
        foreach (explode(',', $header) as $kv) {
            [$k, $v] = array_pad(explode('=', trim($kv), 2), 2, '');
            $parts[$k] = $v;
        }
        $t = (int) ($parts['t'] ?? 0);
        if ($t <= 0 || abs(($now ?? time()) - $t) > self::TOLERANCE) {
            return null;
        }
        foreach (['test' => 'te', 'live' => 'li'] as $mode => $field) {
            $secret = $this->gateway->key('webhook_secret', $mode);
            $sig = $parts[$field] ?? '';
            if ($secret && $sig !== '' && hash_equals(hash_hmac('sha256', $t.'.'.$body, $secret), $sig)) {
                return $mode;
            }
        }

        return null;
    }

    /** Apply a stored event (idempotent: a processed event is never applied twice). */
    public static function process(GatewayEvent $event): void
    {
        if ($event->status === 'processed') {
            return;
        }
        $data = $event->payload['data']['attributes']['data'] ?? [];
        if ($event->type === 'payment.failed') {
            // A failed attempt inside a checkout: the family can retry on the same page, so the checkout stays open.
            $event->update(['status' => 'processed', 'message' => 'Payment attempt failed', 'processed_at' => now()]);

            return;
        }
        if ($event->type === 'checkout_session.expired') {
            // Expired without paying: the item is free to pay again. Never undoes a paid checkout.
            $checkout = OnlineCheckout::where('checkout_id', (string) ($data['id'] ?? ''))->first();
            $changed = $checkout ? OnlineCheckout::whereKey($checkout->id)->where('status', 'pending')->update(['status' => 'expired']) : 0;
            $event->update(['status' => $checkout ? 'processed' : 'ignored', 'processed_at' => now(),
                'message' => ! $checkout ? 'Unknown checkout' : ($changed ? null : 'Already '.$checkout->status)]);

            return;
        }
        if ($event->type !== 'checkout_session.payment.paid') {
            $event->update(['status' => 'ignored', 'processed_at' => now()]);

            return;
        }
        $checkout = OnlineCheckout::where('checkout_id', $data['id'] ?? '')->first();
        if (! $checkout) {
            $event->update(['status' => 'ignored', 'message' => 'Unknown checkout', 'processed_at' => now()]);

            return;
        }
        DB::transaction(function () use ($event, $checkout, $data) {
            $checkout = OnlineCheckout::whereKey($checkout->id)->lockForUpdate()->first();
            if ($checkout->status === 'paid') {
                $event->update(['status' => 'processed', 'message' => 'Already paid', 'processed_at' => now()]);

                return;
            }
            $paymentId = null;
            if ($checkout->is_test) {
                PaymentGateway::paymongo()->update(['test_paid_at' => now()]);
            } elseif ($account = $checkout->account) {
                $ref = $data['attributes']['payments'][0]['id'] ?? $checkout->checkout_id;
                $p = $account->payments()->create(['amount' => $checkout->amount, 'method' => 'online', 'reference' => mb_substr((string) $ref, 0, 60),
                    'paid_on' => today()->toDateString(), 'purpose' => $checkout->purpose, 'or_number' => Billing::nextOrNumber(), 'received_by' => null]);
                Billing::allocate($p, $checkout->pay_key);
                $paymentId = $p->id;
            }
            $checkout->update(['status' => 'paid', 'payment_id' => $paymentId]);
            $event->update(['status' => 'processed', 'processed_at' => now()]);
        });
    }
}
