<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One version of a program's curriculum, by effectivity year. */
class Curriculum extends Model
{
    use Auditable;

    protected $table = 'curricula';

    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean', 'effective_year' => 'integer'];

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(CurriculumCourse::class)->orderBy('year_level')->orderBy('term')->orderBy('position');
    }

    public function label(): string
    {
        return $this->name.' ('.$this->effective_year.')';
    }
}
