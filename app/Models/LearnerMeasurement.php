<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Height and weight taken at the start (baseline) or end (endline) of the school year, for SF8. */
class LearnerMeasurement extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $casts = ['measured_on' => 'date', 'weight_kg' => 'float', 'height_cm' => 'float'];

    public const CHECKPOINTS = ['baseline' => 'Start of year (baseline)', 'endline' => 'End of year (endline)'];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function heightM(): float
    {
        return round($this->height_cm / 100, 2);
    }

    /** Body mass index, kg/m², one decimal. */
    public function bmi(): ?float
    {
        $h = $this->height_cm / 100;

        return $h > 0 ? round($this->weight_kg / ($h * $h), 1) : null;
    }
}
