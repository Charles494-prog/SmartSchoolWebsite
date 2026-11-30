<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A teacher marked absent for one day; their classes that day need substitutes. */
class TeacherAbsence extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $casts = ['date' => 'date'];

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    public function substitutions(): HasMany
    {
        return $this->hasMany(Substitution::class);
    }
}
