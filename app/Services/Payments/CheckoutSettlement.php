<?php

namespace App\Services\Payments;

use App\Models\OnlineCheckout;
use App\Models\PaymentGateway;
use App\Services\Billing;
use Illuminate\Support\Facades\DB;

/**
 * Turns a confirmed gateway checkout into a ledger payment with an OR number. Shared by every gateway.
 * Idempotent: the checkout row is locked and a paid checkout is never paid again (webhook + return URL may both arrive).
 */
class CheckoutSettlement
{
    /** @return bool true when this call recorded the payment, false when it was already paid. */
    public static function settle(OnlineCheckout $checkout, string $reference): bool
    {
        return DB::transaction(function () use ($checkout, $reference) {
            $checkout = OnlineCheckout::whereKey($checkout->id)->lockForUpdate()->first();
            if (! $checkout || $checkout->status === 'paid') {
                return false;
            }
            // Already posted (payment_id kept) or the same gateway reference already on the ledger: mark paid, never post twice.
            $existing = $checkout->payment_id ?: $checkout->account?->payments()->where('method', 'online')->where('reference', mb_substr($reference, 0, 60))->value('id');
            if ($existing) {
                $checkout->update(['status' => 'paid', 'payment_id' => $existing]);

                return false;
            }
            $paymentId = null;
            if ($checkout->is_test) {
                PaymentGateway::for($checkout->provider)->update(['test_paid_at' => now()]);
            } elseif ($account = $checkout->account) {
                $p = $account->payments()->create(['amount' => $checkout->amount, 'method' => 'online', 'reference' => mb_substr($reference, 0, 60),
                    'paid_on' => today()->toDateString(), 'purpose' => $checkout->purpose, 'or_number' => Billing::nextOrNumber(), 'received_by' => null]);
                Billing::allocate($p, $checkout->pay_key);
                $paymentId = $p->id;
            }
            $checkout->update(['status' => 'paid', 'payment_id' => $paymentId]);

            return true;
        });
    }
}
