<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CurriculumCourse extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $casts = ['year_level' => 'integer', 'term' => 'integer'];

    public function curriculum(): BelongsTo
    {
        return $this->belongsTo(Curriculum::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function electiveGroup(): BelongsTo
    {
        return $this->belongsTo(ElectiveGroup::class);
    }

    public function block(): BelongsTo
    {
        return $this->belongsTo(ProgramMajor::class, 'program_major_id');
    }
}
