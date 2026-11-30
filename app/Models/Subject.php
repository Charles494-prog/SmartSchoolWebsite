<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\GradeComponents;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Subject extends Model
{
    use Auditable, Concerns\Trashable;

    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean', 'extra_weights' => 'array'];

    public function gradeLevel(): BelongsTo
    {
        return $this->belongsTo(GradeLevel::class);
    }

    public function weights(): array
    {
        return GradeComponents::merge(['ww' => $this->ww_weight, 'pt' => $this->pt_weight, 'qa' => $this->qa_weight, 'at' => $this->at_weight], $this->extra_weights, $this->grade_level_id);
    }
}
