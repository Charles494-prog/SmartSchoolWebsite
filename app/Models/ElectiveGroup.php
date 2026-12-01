<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A set of elective courses in a curriculum; a student takes `pick` of them. */
class ElectiveGroup extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $casts = ['pick' => 'integer'];

    public function curriculum(): BelongsTo
    {
        return $this->belongsTo(Curriculum::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(CurriculumCourse::class);
    }

    /** Member course codes, comma separated – used by the edit form. */
    public function getCourseCodesAttribute(): string
    {
        return $this->exists ? ($this->relationLoaded('items') ? $this->items : $this->items()->with('course')->get())->pluck('course.code')->filter()->unique()->sort()->implode(', ') : '';
    }
}
