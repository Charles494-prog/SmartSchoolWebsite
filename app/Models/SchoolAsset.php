<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A piece of school property (equipment, furniture, devices) with its custodian. */
class SchoolAsset extends Model
{
    use Auditable, Concerns\Trashable;

    public const CONDITIONS = ['good' => 'Good', 'fair' => 'Needs repair', 'broken' => 'Broken', 'lost' => 'Lost', 'disposed' => 'Disposed'];

    protected $guarded = ['id'];

    protected $casts = ['acquired_on' => 'date', 'cost' => 'decimal:2'];

    public function custodian(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'custodian_id');
    }

    public function getCustodianNameAttribute(): string
    {
        return $this->custodian?->full_name ?? '—';
    }

    public function getConditionLabelAttribute(): string
    {
        return self::CONDITIONS[$this->condition] ?? $this->condition;
    }
}
