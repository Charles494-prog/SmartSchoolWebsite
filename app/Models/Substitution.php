<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One class meeting covered by a substitute teacher on one date. */
class Substitution extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $casts = ['date' => 'date'];

    public function absence(): BelongsTo
    {
        return $this->belongsTo(TeacherAbsence::class, 'teacher_absence_id');
    }

    public function slot(): BelongsTo
    {
        return $this->belongsTo(ScheduleSlot::class, 'schedule_slot_id');
    }

    public function classSubject(): BelongsTo
    {
        return $this->belongsTo(ClassSubject::class);
    }

    public function substitute(): BelongsTo
    {
        return $this->belongsTo(User::class, 'substitute_id');
    }

    /** Is this user covering this class today? */
    public static function covers(User $u, ClassSubject $class): bool
    {
        return static::where('class_subject_id', $class->id)->where('substitute_id', $u->id)->whereDate('date', today()->toDateString())->exists();
    }
}
