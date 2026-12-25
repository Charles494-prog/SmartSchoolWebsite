<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasSteps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** A PayMongo checkout session a family (or a test from settings) started. Paid only through the signed webhook. */
class OnlineCheckout extends Model
{
    use Auditable, HasSteps;

    public const TRANSITIONS = ['pending' => ['paid', 'expired'], 'expired' => ['paid'], 'paid' => []];

    protected $guarded = ['id'];

    protected $casts = ['amount' => 'float', 'livemode' => 'boolean', 'is_test' => 'boolean'];

    public function setPurposeAttribute($v): void
    {
        $this->attributes['purpose'] = $v === null ? null : Str::limit((string) $v, 117);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(StudentAccount::class, 'student_account_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
