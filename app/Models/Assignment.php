<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Assignment extends Model
{
    use Auditable, Concerns\Trashable;

    protected $guarded = ['id'];

    protected $casts = ['due_at' => 'datetime', 'max_score' => 'float', 'shuffle_questions' => 'boolean', 'shuffle_answers' => 'boolean', 'allow_comments' => 'boolean', 'track_reads' => 'boolean', 'available_from' => 'datetime', 'available_until' => 'datetime', 'access_code' => 'encrypted', 'attempt_cooldown' => 'integer', 'time_limit' => 'integer', 'position' => 'integer', 'quiz_parts' => 'array', 'quiz_allow_back' => 'boolean'];

    public const ATTEMPT_GRADING = ['highest' => 'Highest attempt', 'latest' => 'Last attempt', 'first' => 'First attempt', 'average' => 'Average of all attempts'];

    public function courseSection(): BelongsTo
    {
        return $this->belongsTo(CourseSection::class);
    }

    public function prerequisites(): HasMany
    {
        return $this->hasMany(ItemPrerequisite::class);
    }

    public function hasAccessCode(): bool
    {
        return filled($this->attributes['access_code'] ?? null);
    }

    public function classSubject(): BelongsTo
    {
        return $this->belongsTo(ClassSubject::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(PostComment::class)->oldest();
    }

    public function reads(): HasMany
    {
        return $this->hasMany(PostRead::class);
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(Submission::class);
    }

    public function questions(): HasMany
    {
        return $this->hasMany(QuizQuestion::class)->orderBy('position');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(QuizAttempt::class);
    }

    public function classSubjectSection(): ?int
    {
        return $this->classSubject?->section_id;
    }
}
