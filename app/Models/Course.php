<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** A college course (unit-based; separate from basic-education subjects). */
class Course extends Model
{
    use Auditable;

    public const TYPES = ['core' => 'Core / professional', 'major' => 'Major', 'minor' => 'Minor', 'elective' => 'Elective', 'ge' => 'General education'];

    protected $guarded = ['id'];

    protected $casts = ['lecture_units' => 'float', 'lab_units' => 'float', 'contact_hours' => 'float', 'credited' => 'boolean'];

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function requisites(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'course_requisites', 'course_id', 'requisite_id')->withPivot('kind')->withTimestamps();
    }

    public function units(): float
    {
        return round($this->lecture_units + $this->lab_units, 1);
    }

    /** Codes of prerequisites (kind pre) or co-requisites (kind co), comma separated – used by the edit form. */
    public function requisiteCodes(string $kind): string
    {
        return $this->requisites->where('pivot.kind', $kind)->pluck('code')->sort()->implode(', ');
    }

    public function getPrereqCodesAttribute(): string
    {
        return $this->exists ? $this->requisiteCodes('pre') : '';
    }

    public function getCoreqCodesAttribute(): string
    {
        return $this->exists ? $this->requisiteCodes('co') : '';
    }
}
