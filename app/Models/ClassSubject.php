<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Services\Timetable;
use App\Support\GradeComponents;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class ClassSubject extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $casts = ['extra_weights' => 'array', 'term_weights' => 'array', 'certificate_min_percent' => 'integer'];

    /** A new teacher must be free at every time this class already meets. */
    protected static function booted(): void
    {
        static::updating(function (self $c) {
            if ($c->isDirty('teacher_id') && $c->teacher_id) {
                foreach ($c->slots()->get() as $slot) {
                    if ($why = Timetable::clashFor($slot, (int) $c->teacher_id)) {
                        throw ValidationException::withMessages(['teacher_id' => 'Teacher not changed – '.$why]);
                    }
                }
            }
        });
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    public function slots(): HasMany
    {
        return $this->hasMany(ScheduleSlot::class);
    }

    public function assessments(): HasMany
    {
        return $this->hasMany(Assessment::class);
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(GradeSubmission::class);
    }

    /**
     * Weights in use: an approved one-quarter change for that term, else this class's own approved weights,
     * else the subject's.
     */
    public function weights(?int $term = null): array
    {
        $level = $this->subject?->grade_level_id;
        if ($term && is_array($this->term_weights[$term] ?? null)) {
            return GradeComponents::merge($this->term_weights[$term], null, $level);
        }
        if ($this->ww_weight !== null) {
            return GradeComponents::merge(['ww' => $this->ww_weight, 'pt' => $this->pt_weight, 'qa' => $this->qa_weight, 'at' => $this->at_weight], $this->extra_weights, $level);
        }

        return $this->subject->weights();
    }

    public function hasCustomWeights(): bool
    {
        return $this->ww_weight !== null;
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(Assignment::class);
    }

    public function courseSections(): HasMany
    {
        return $this->hasMany(CourseSection::class)->orderBy('position');
    }

    public function certificates(): HasMany
    {
        return $this->hasMany(Certificate::class);
    }

    public function gradingRequests(): HasMany
    {
        return $this->hasMany(GradingRequest::class);
    }

    public function isLocked(int $term): bool
    {
        return $this->submissions()->where('term', $term)->whereIn('status', ['submitted', 'approved'])->exists();
    }

    public function label(): string
    {
        return $this->subject->name.' · '.$this->section->label();
    }
}
