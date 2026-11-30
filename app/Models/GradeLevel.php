<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Services\SchoolDay;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GradeLevel extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $casts = ['numeric_grades' => 'boolean', 'grade_scale' => 'array', 'break_overrides' => 'array'];

    /** Per-grade break times as text; empty = use the class schedule's breaks. */
    public function getBreakOverridesTextAttribute(): string
    {
        return is_array($this->break_overrides) ? SchoolDay::breaksToText($this->break_overrides) : '';
    }

    public function setBreakOverridesTextAttribute(?string $text): void
    {
        $this->attributes['break_overrides'] = trim((string) $text) === '' ? null : json_encode(SchoolDay::parseBreaks((string) $text));
    }

    public const DEPARTMENTS = ['kinder' => 'Kindergarten', 'elementary' => 'Elementary', 'jhs' => 'Junior High School', 'shs' => 'Senior High School', 'college' => 'College', 'other' => 'Other'];

    public function next(): BelongsTo
    {
        return $this->belongsTo(GradeLevel::class, 'next_grade_level_id');
    }

    public function subjects(): HasMany
    {
        return $this->hasMany(Subject::class);
    }

    public function sections(): HasMany
    {
        return $this->hasMany(Section::class);
    }
}
