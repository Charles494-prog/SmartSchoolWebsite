<?php

namespace App\Services\Payments;

use App\Contracts\PaymentGateway;
use App\Models\PaymentGateway as GatewaySettings;
use App\Services\PayMongo;
use App\Services\PayPal;

/** Registry of the online payment gateways E-Skwela knows. A school may switch on any number of them. */
class Gateways
{
    /** key => class */
    public const ALL = ['paymongo' => PayMongo::class, 'paypal' => PayPal::class];

    public static function make(string $key): ?PaymentGateway
    {
        $class = self::ALL[$key] ?? null;

        return $class ? new $class(GatewaySettings::for($key)) : null;
    }

    /** @return array<string, PaymentGateway> */
    public static function all(): array
    {
        return array_map(fn ($k) => self::make($k), array_combine(array_keys(self::ALL), array_keys(self::ALL)));
    }

    /** Gateways families may use right now. @return array<string, PaymentGateway> */
    public static function usable(): array
    {
        return array_filter(self::all(), fn (PaymentGateway $g) => $g->usable());
    }
}
