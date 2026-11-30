<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Scholarship extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean', 'opens_on' => 'date', 'closes_on' => 'date', 'slots' => 'integer'];

    public function discount(): BelongsTo
    {
        return $this->belongsTo(Discount::class);
    }

    public function applications(): HasMany
    {
        return $this->hasMany(ScholarshipApplication::class);
    }

    /** Active and today is inside the application window. */
    public function isOpen(): bool
    {
        $today = now()->startOfDay();

        return $this->is_active && (! $this->opens_on || $this->opens_on->lte($today)) && (! $this->closes_on || $this->closes_on->gte($today));
    }

    public function scopeOpen($q)
    {
        $today = now()->toDateString();

        return $q->where('is_active', true)
            ->where(fn ($w) => $w->whereNull('opens_on')->orWhere('opens_on', '<=', $today))
            ->where(fn ($w) => $w->whereNull('closes_on')->orWhere('closes_on', '>=', $today));
    }
}
