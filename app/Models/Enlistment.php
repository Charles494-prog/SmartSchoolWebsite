<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A course a college student takes in one term of an enrollment, with its final grade or code (INC/DRP/W). */
class Enlistment extends Model
{
    use Auditable;

    public const STATUSES = ['enlisted', 'pending', 'waitlisted'];

    public const CODES = ['INC' => 'Incomplete', 'DRP' => 'Dropped', 'W' => 'Withdrawn'];

    protected $guarded = ['id'];

    protected $casts = ['grade' => 'float', 'term' => 'integer'];

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function offering(): BelongsTo
    {
        return $this->belongsTo(CourseOffering::class, 'course_offering_id');
    }

    /** Enlisted and pending students hold a seat; wait-listed ones do not. */
    public function holdsSeat(): bool
    {
        return $this->course_offering_id !== null && in_array($this->status, ['enlisted', 'pending'], true);
    }
}
