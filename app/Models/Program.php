<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A college degree program, e.g. BSIT, with its CHED memorandum order (CMO) reference. */
class Program extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean', 'lecture_rate' => 'float', 'lab_rate' => 'float', 'years' => 'integer'];

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function majors(): HasMany
    {
        return $this->hasMany(ProgramMajor::class)->where('kind', 'major')->orderBy('name');
    }

    public function curricula(): HasMany
    {
        return $this->hasMany(Curriculum::class)->orderByDesc('effective_year');
    }
}
