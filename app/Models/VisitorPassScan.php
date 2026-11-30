<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** One gate movement (IN or OUT) for a visitor pass. Append-only. */
class VisitorPassScan extends Model
{
    use Auditable;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['scanned_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Visitor pass scans cannot be changed.'));
        static::deleting(fn () => throw new LogicException('Visitor pass scans cannot be deleted.'));
    }

    public function guardUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'guard_id');
    }
}
