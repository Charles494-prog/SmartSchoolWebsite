<?php

namespace App\Services\Payments;

use App\Contracts\PaymentGateway;
use App\Models\OnlineCheckout;
use App\Models\StudentAccount;
use App\Models\User;
use App\Services\PayMongoError;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

class OpenCheckout
{
    public const REUSE_MINUTES = 30;

    public static function url(PaymentGateway $gateway, bool $live, ?StudentAccount $account, float $amount, string $purpose, User $user, string $success, string $cancel, ?string $payKey = null, bool $isTest = false): string
    {
        $same = ['provider' => $gateway->key(), 'student_account_id' => $account?->id, 'user_id' => $user->id, 'amount' => $amount, 'pay_key' => $payKey, 'livemode' => $live, 'is_test' => $isTest];
        try {
            return Cache::lock('checkout:'.hash('sha256', json_encode($same)), 60)->block(20, function () use ($same, $gateway, $account, $amount, $purpose, $user, $success, $cancel, $payKey, $isTest) {
                $open = OnlineCheckout::where($same)->where('status', 'pending')->whereNotNull('checkout_url')->where('created_at', '>', now()->subMinutes(self::REUSE_MINUTES))->latest('id')->value('checkout_url');
                if ($open) {
                    return $open;
                }
                [$checkout, $url] = $gateway->checkout($account, $amount, $purpose, $user, $success, $cancel, $payKey, $isTest);
                $checkout->update(['checkout_url' => $url]);

                return $url;
            });
        } catch (LockTimeoutException) {
            throw new PayMongoError(__('payments.checkout_failed'));
        }
    }
}
