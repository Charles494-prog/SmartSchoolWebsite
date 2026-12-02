<?php

namespace App\Contracts;

use App\Models\OnlineCheckout;
use App\Models\StudentAccount;
use App\Models\User;

/** An online payment provider that takes a family's payment and confirms it automatically. */
interface PaymentGateway
{
    /** Short key used in routes and settings, e.g. "paymongo", "paypal". */
    public function key(): string;

    /** Button label for families, e.g. "Pay with PayPal". */
    public function label(): string;

    /** Switched on and set up, so families may use it. */
    public function usable(): bool;

    /** Check the saved keys work. @return array{0: bool, 1: string} */
    public function testConnection(): array;

    /** Register (or reuse) the webhook at $url. @return array{0: bool, 1: string} */
    public function registerWebhook(string $url): array;

    /**
     * Start a hosted checkout. Returns [OnlineCheckout, redirect URL] or throws PayMongoError (the shared gateway error).
     *
     * @return array{0: OnlineCheckout, 1: string}
     */
    public function checkout(?StudentAccount $account, float $amount, string $purpose, User $user, string $successUrl, string $cancelUrl, ?string $payKey = null, bool $isTest = false): array;
}
