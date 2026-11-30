<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VisitorPass extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $hidden = ['token_hash'];

    /** The token hash never goes into the audit log. */
    protected function auditValues(array $values): array
    {
        return array_diff_key($values, array_flip([...static::$auditHidden, 'token_hash']));
    }

    public const STATUSES = ['expected' => 'Expected', 'inside' => 'Inside now', 'left' => 'Left', 'expired' => 'Expired', 'revoked' => 'Cancelled'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'used_at' => 'datetime', 'checked_out_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function state(): string
    {
        return match (true) {
            $this->revoked_at !== null => 'revoked',
            $this->checked_out_at !== null => 'left',
            $this->used_at !== null => 'inside',
            $this->expires_at->isPast() => 'expired',
            default => 'expected',
        };
    }

    public function scopeStatus(Builder $q, string $status): Builder
    {
        return match ($status) {
            'revoked' => $q->whereNotNull('revoked_at'),
            'left' => $q->whereNull('revoked_at')->whereNotNull('checked_out_at'),
            'inside' => $q->whereNull('revoked_at')->whereNotNull('used_at')->whereNull('checked_out_at'),
            'expired' => $q->whereNull('revoked_at')->whereNull('used_at')->where('expires_at', '<=', now()),
            'expected' => $q->whereNull('revoked_at')->whereNull('used_at')->where('expires_at', '>', now()),
            default => $q,
        };
    }
}
