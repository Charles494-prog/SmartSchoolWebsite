<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\PerRequest;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GradeComponent extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        // Per-request lookups read from this table; drop them when it changes.
        $forget = fn () => PerRequest::forget('grade_components');
        static::saved($forget);
        static::deleted($forget);
    }

    public function gradeLevel(): BelongsTo
    {
        return $this->belongsTo(GradeLevel::class);
    }
}
