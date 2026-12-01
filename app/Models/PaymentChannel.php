<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\PaymentMethods;
use Illuminate\Database\Eloquent\Model;

/** A bank account or e-wallet families pay into (kind = bank | gcash; provider = bank code or e-wallet key). */
class PaymentChannel extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean'];

    public function providerLabel(): string
    {
        return PaymentMethods::label($this->provider) ?? (Payment::METHODS[$this->kind] ?? $this->kind);
    }
}
