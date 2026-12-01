<?php

namespace App\Support;

use App\Models\Setting;

/** Catalogue of the ways families can pay: Philippine banks, e-wallets and PayMongo checkout methods. */
class PaymentMethods
{
    /** Common Philippine banks (code => name). "other" lets the school type its own name. */
    public const BANKS = [
        'bdo' => 'BDO Unibank', 'bpi' => 'BPI', 'metrobank' => 'Metrobank', 'landbank' => 'Land Bank of the Philippines',
        'pnb' => 'Philippine National Bank (PNB)', 'securitybank' => 'Security Bank', 'unionbank' => 'UnionBank', 'chinabank' => 'China Bank',
        'rcbc' => 'RCBC', 'eastwest' => 'EastWest Bank', 'dbp' => 'Development Bank of the Philippines', 'aub' => 'Asia United Bank (AUB)',
        'psbank' => 'PSBank', 'pbcom' => 'PBCOM', 'maybank' => 'Maybank Philippines', 'ctbc' => 'CTBC Bank', 'robinsons' => 'Robinsons Bank',
        'bankcom' => 'Bank of Commerce', 'sterling' => 'Sterling Bank of Asia', 'cbs' => 'China Bank Savings', 'other' => 'Other bank',
    ];

    /** E-wallets (key => name). */
    public const WALLETS = ['gcash' => 'GCash', 'maya' => 'Maya', 'gotyme' => 'GoTyme', 'shopeepay' => 'ShopeePay'];

    /** PayMongo checkout payment_method_types the school may offer (key => label). */
    public const PAYMONGO = [
        'gcash' => 'GCash', 'paymaya' => 'Maya', 'grab_pay' => 'GrabPay', 'card' => 'Credit / debit card',
        'qrph' => 'QR Ph (any bank or e-wallet app)', 'dob' => 'Online banking (BPI, UBP)', 'billease' => 'BillEase (pay later)',
    ];

    public static function label(?string $provider): ?string
    {
        return $provider ? (self::BANKS[$provider] ?? self::WALLETS[$provider] ?? null) : null;
    }

    /** Is "pay at the cashier" offered to families? */
    public static function cashOn(): bool
    {
        return Setting::get('pay_cash', '1') === '1';
    }
}
