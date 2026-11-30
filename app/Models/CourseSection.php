<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A unit / week / topic on a class card. Posts sit inside it in the teacher's order. */
class CourseSection extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $casts = ['hidden' => 'boolean', 'position' => 'integer'];

    public function classSubject(): BelongsTo
    {
        return $this->belongsTo(ClassSubject::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(Assignment::class)->orderBy('position');
    }
}
