<?php

namespace App\Models;

use App\Exceptions\LedgerImmutable;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One line in a student's account. Append-only: never updated, never deleted.
 * Mistakes are fixed by posting a reversal that points back at the original.
 */
class LedgerEntry extends Model
{
    use Auditable;

    public const UPDATED_AT = null;

    public const TYPES = ['assessment' => 'Assessment', 'charge' => 'Charge', 'payment' => 'Payment', 'adjustment' => 'Adjustment', 'reversal' => 'Reversal'];

    protected $guarded = ['id'];

    protected $casts = ['amount_cents' => 'integer', 'posted_on' => 'date'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LedgerImmutable('Ledger entries cannot be changed. Post a reversal instead.'));
        static::deleting(fn () => throw new LedgerImmutable('Ledger entries cannot be deleted. Post a reversal instead.'));
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(StudentAccount::class, 'student_account_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reverses_id');
    }

    public function amount(): float
    {
        return $this->amount_cents / 100;
    }

    public function isReversible(): bool
    {
        return $this->type === 'adjustment' && $this->reverses_id === null;
    }
}
