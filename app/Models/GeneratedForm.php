<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class GeneratedForm extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $casts = ['submitted_at' => 'datetime', 'approved_at' => 'datetime', 'reviewed_at' => 'datetime', 'locked_at' => 'datetime'];

    public const STATUSES = ['draft' => 'Draft', 'submitted' => 'Submitted', 'approved' => 'Approved', 'returned' => 'Returned'];

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function definition(): BelongsTo
    {
        return $this->belongsTo(FormDefinition::class, 'form_definition_id');
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function classSubject(): BelongsTo
    {
        return $this->belongsTo(ClassSubject::class);
    }

    public function generator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }

    public function extension(): string
    {
        return pathinfo($this->file_path, PATHINFO_EXTENSION);
    }

    public function periodLabel(): string
    {
        return match (true) {
            preg_match('/^\d{4}-\d{2}$/', $this->period) === 1 => Carbon::createFromFormat('Y-m-d', $this->period.'-01')->format('F Y'),
            str_starts_with($this->period, 'term-') => 'Term '.substr($this->period, 5),
            isset(LearnerMeasurement::CHECKPOINTS[$this->period]) => LearnerMeasurement::CHECKPOINTS[$this->period],
            default => 'Whole year',
        };
    }
}
