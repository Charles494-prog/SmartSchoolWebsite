<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A college class: one course offered in a term with a schedule, room and seat limit. Seats change only through App\Services\Seats. */
class CourseOffering extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $casts = ['term' => 'integer', 'capacity' => 'integer', 'taken' => 'integer', 'year_level' => 'integer'];

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function enlistments(): HasMany
    {
        return $this->hasMany(Enlistment::class);
    }

    public function seatsLeft(): int
    {
        return max(0, $this->capacity - $this->taken);
    }
}
