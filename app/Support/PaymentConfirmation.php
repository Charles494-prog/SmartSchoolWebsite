<?php

namespace App\Support;

use App\Models\Setting;

/**
 * How online payments are confirmed (Superadmin only):
 *  - instant: gateway checkout (PayMongo, PayPal) posts the payment automatically
 *  - manual: families pay to the school's QR / bank / e-wallet and send the reference + screenshot for cashier review
 *  - both:   families may use either
 */
class PaymentConfirmation
{
    public const OPTIONS = ['instant', 'manual', 'both'];

    public static function mode(): string
    {
        $v = (string) Setting::get('payment_confirmation');

        return in_array($v, self::OPTIONS, true) ? $v : 'both';
    }

    /** Gateways (PayMongo, PayPal) may be shown and used. */
    public static function instant(): bool
    {
        return self::mode() !== 'manual';
    }

    /** QR / bank / e-wallet channels with proof upload may be shown and used. */
    public static function manual(): bool
    {
        return self::mode() !== 'instant';
    }
}
