<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\School;
use Illuminate\Database\Eloquent\Model;

/** Online payment gateway settings (PayMongo). Keys are encrypted at rest and never written to the audit log. */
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

    public static function paymongo(): self
    {
        return static::firstOrCreate(['provider' => 'paymongo'], ['methods' => ['gcash', 'paymaya', 'card']]);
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
        return (bool) ($this->key('secret_key', $mode) && $this->key('webhook_secret', $mode));
    }

    /** Families see PayMongo only when it is on, set up for the current mode, and the school can receive webhooks. */
    public function usable(): bool
    {
        return $this->enabled && $this->ready() && School::allows('payment_webhooks');
    }
}
