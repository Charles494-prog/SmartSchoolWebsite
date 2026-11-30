<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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

    public const STATUSES = ['expected' => 'Expected', 'inside' => 'Inside now', 'left' => 'Left', 'overstayed' => 'Overstayed', 'left_overstayed' => 'Left – overstayed', 'expired' => 'Expired', 'revoked' => 'Cancelled'];

    public const MODES = ['once' => 'One-time', 'timed' => 'Valid for hours'];

    public function isTimed(): bool
    {
        return $this->mode === 'timed';
    }

    public function modeLabel(): string
    {
        return $this->isTimed() ? 'Re-entry until '.$this->expires_at->format('M j, Y').' '.ampm($this->expires_at->format('H:i')) : 'One-time (one IN, one OUT)';
    }

    public function scans(): HasMany
    {
        return $this->hasMany(VisitorPassScan::class)->orderBy('scanned_at')->orderBy('id');
    }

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
            $this->checked_out_at !== null => $this->isTimed() && $this->checked_out_at->gt($this->expires_at) ? 'left_overstayed' : 'left',
            $this->used_at !== null => $this->isTimed() && $this->expires_at->isPast() ? 'overstayed' : 'inside',
            $this->expires_at->isPast() => 'expired',
            default => 'expected',
        };
    }

    public function scopeStatus(Builder $q, string $status): Builder
    {
        return match ($status) {
            'revoked' => $q->whereNotNull('revoked_at'),
            'left' => $q->whereNull('revoked_at')->whereNotNull('checked_out_at'),
            'inside' => $q->whereNull('revoked_at')->whereNotNull('used_at')->whereNull('checked_out_at')
                ->where(fn ($w) => $w->where('mode', '!=', 'timed')->orWhere('expires_at', '>', now())),
            'overstayed' => $q->whereNull('revoked_at')->whereNotNull('used_at')->where('mode', 'timed')
                ->where(fn ($w) => $w->where(fn ($i) => $i->whereNull('checked_out_at')->where('expires_at', '<=', now()))
                    ->orWhereColumn('checked_out_at', '>', 'expires_at')),
            'left_overstayed' => $q->whereNull('revoked_at')->where('mode', 'timed')->whereColumn('checked_out_at', '>', 'expires_at'),
            'expired' => $q->whereNull('revoked_at')->whereNull('used_at')->where('expires_at', '<=', now()),
            'expected' => $q->whereNull('revoked_at')->whereNull('used_at')->where('expires_at', '>', now()),
            default => $q,
        };
    }
}
