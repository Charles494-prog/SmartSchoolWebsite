<?php

namespace App\Models;

use App\Exceptions\LedgerImmutable;
use App\Models\Concerns\Auditable;
use App\Services\Ledger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Payment extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    /** Fields that may still change after a receipt is issued: only voiding it (once). */
    private const MUTABLE = ['is_void', 'void_reason', 'updated_at'];

    /** A receipt is final: it can only be voided (which posts a reversal), never edited or deleted. */
    protected static function booted(): void
    {
        static::created(fn (Payment $p) => Ledger::recordPayment($p));
        static::updating(function (Payment $p) {
            if (array_diff(array_keys($p->getDirty()), self::MUTABLE) !== [] || $p->getOriginal('is_void')) {
                throw new LedgerImmutable('A recorded payment cannot be changed. Void it and record a new one.');
            }
        });
        static::updated(fn (Payment $p) => $p->wasChanged('is_void') && $p->is_void ? Ledger::voidPayment($p) : null);
        static::deleting(fn () => throw new LedgerImmutable('A recorded payment cannot be deleted. Void it instead.'));
    }

    /** Purpose can list several items – keep it within the column (120). */
    public function setPurposeAttribute($v): void
    {
        $this->attributes['purpose'] = $v === null ? null : Str::limit((string) $v, 117);
    }

    protected $casts = ['paid_on' => 'date', 'amount' => 'float', 'is_void' => 'boolean'];

    public const METHODS = ['cash' => 'Cash', 'gcash' => 'GCash / e-wallet', 'bank' => 'Bank transfer / deposit', 'check' => 'Check', 'online' => 'Online (PayMongo)'];

    public function account(): BelongsTo
    {
        return $this->belongsTo(StudentAccount::class, 'student_account_id');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
