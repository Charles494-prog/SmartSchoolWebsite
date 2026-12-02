<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\PaymentConfirmation;
use App\Support\School;
use Illuminate\Database\Eloquent\Model;

/** Online payment gateway settings (PayMongo, PayPal). Keys are encrypted at rest and never written to the audit log. */
class PaymentGateway extends Model
{
    use Auditable;

    public const SECRETS = ['test_secret_key', 'test_public_key', 'live_secret_key', 'live_public_key', 'test_webhook_secret', 'live_webhook_secret'];

    protected $guarded = ['id'];

    protected $hidden = self::SECRETS;

    protected $casts = [
        'enabled' => 'boolean', 'methods' => 'array', 'last_tested_at' => 'datetime', 'test_paid_at' => 'datetime',
        'test_secret_key' => 'encrypted', 'test_public_key' => 'encrypted', 'live_secret_key' => 'encrypted', 'live_public_key' => 'encrypted',
        'test_webhook_secret' => 'encrypted', 'live_webhook_secret' => 'encrypted',
    ];

    public const PROVIDERS = ['paymongo', 'paypal'];

    public static function paymongo(): self
    {
        return static::firstOrCreate(['provider' => 'paymongo'], ['methods' => ['gcash', 'paymaya', 'card']]);
    }

    /** PayPal: *_public_key holds the client id, *_secret_key the secret; test mode = PayPal Sandbox. */
    public static function paypal(): self
    {
        return static::firstOrCreate(['provider' => 'paypal'], ['methods' => ['paypal']]);
    }

    public static function for(string $provider): self
    {
        return $provider === 'paypal' ? self::paypal() : self::paymongo();
    }

    /** Key changes are recorded as "(hidden)", never their values. */
    protected function auditValues(array $values): array
    {
        $values = array_diff_key($values, array_flip(['updated_at', 'created_at']));
        foreach (self::SECRETS as $k) {
            if (array_key_exists($k, $values)) {
                $values[$k] = $values[$k] === null ? null : '(hidden)';
            }
        }

        return $values;
    }

    public function key(string $kind, ?string $mode = null): ?string
    {
        return $this->{($mode ?? $this->mode).'_'.$kind} ?: null;
    }

    /** "sk_test_••••abcd" – enough to recognise a key without showing it. */
    public static function mask(?string $key): ?string
    {
        if (! $key) {
            return null;
        }
        $prefix = preg_match('/^([a-z]{2}_(test|live)_)/', $key, $m) ? $m[1] : '';

        return $prefix.'••••'.substr($key, -4);
    }

    public function ready(?string $mode = null): bool
    {
        if ($this->provider === 'paypal') {
            // PayPal can confirm on the family's return to E-Skwela, so a webhook is optional.
            return (bool) ($this->key('public_key', $mode) && $this->key('secret_key', $mode));
        }

        return (bool) ($this->key('secret_key', $mode) && $this->key('webhook_secret', $mode));
    }

    /**
     * Families see a gateway only when instant payments are allowed (PaymentConfirmation), it is on and set up.
     * PayMongo also needs the school to receive webhooks; PayPal can capture on return, so it works on a LAN too.
     */
    public function usable(): bool
    {
        if (! PaymentConfirmation::instant() || ! $this->enabled || ! $this->ready()) {
            return false;
        }

        return $this->provider === 'paypal' || School::allows('payment_webhooks');
    }
}
