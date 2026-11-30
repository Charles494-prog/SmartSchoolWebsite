<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A discipline incident and its sanction. Personal data of a minor (RA 10173):
 * the narrative fields are encrypted, kept out of the audit log, and every view is logged.
 */
class DisciplineIncident extends Model
{
    use Auditable;

    public const CATEGORIES = [
        'tardiness' => 'Repeated tardiness', 'dress_code' => 'Dress code', 'disruption' => 'Class disruption', 'cheating' => 'Academic dishonesty',
        'bullying' => 'Bullying', 'fighting' => 'Fighting', 'property' => 'Damage to property', 'other' => 'Other',
    ];

    public const SANCTIONS = [
        'warning' => 'Verbal warning', 'written_warning' => 'Written warning', 'parent_conference' => 'Parent conference',
        'community_service' => 'Community service', 'suspension' => 'Suspension', 'other' => 'Other',
    ];

    protected $guarded = ['id'];

    protected $casts = [
        'occurred_at' => 'datetime', 'resolved_at' => 'datetime', 'sanction_from' => 'date', 'sanction_until' => 'date',
        'description' => 'encrypted', 'sanction_details' => 'encrypted',
    ];

    /** The narrative never goes into the audit log (only that it changed). */
    protected function auditValues(array $values): array
    {
        foreach (['description', 'sanction_details', 'parent_summary'] as $k) {
            if (array_key_exists($k, $values)) {
                $values[$k] = '(hidden)';
            }
        }

        return array_diff_key($values, array_flip(static::$auditHidden));
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? $this->category;
    }

    public function sanctionLabel(): ?string
    {
        return $this->sanction ? (self::SANCTIONS[$this->sanction] ?? $this->sanction) : null;
    }
}
