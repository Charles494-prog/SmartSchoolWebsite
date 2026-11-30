<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A parent-teacher conference time a teacher opened; a parent may book it for one child. */
class ConferenceSlot extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'booked_at' => 'datetime', 'reminded_at' => 'datetime'];

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'booked_by');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function isBooked(): bool
    {
        return $this->booked_by !== null;
    }

    /** "Dec 3, 2026 · 2:00 PM–2:20 PM" */
    public function when(): string
    {
        return $this->starts_at->format('M j, Y').' · '.ampm($this->starts_at->format('H:i')).'–'.ampm($this->ends_at->format('H:i'));
    }
}
