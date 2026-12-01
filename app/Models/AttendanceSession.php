<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class AttendanceSession extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $casts = ['date' => 'date', 'started_at' => 'datetime', 'closed_at' => 'datetime', 'grace_minutes' => 'integer'];

    public function classSubject(): BelongsTo
    {
        return $this->belongsTo(ClassSubject::class);
    }

    public function records(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    /** Arriving after this moment counts as late. */
    public function lateAfter(): Carbon
    {
        return $this->started_at->copy()->addMinutes((int) $this->grace_minutes);
    }

    public function isOpen(): bool
    {
        return $this->closed_at === null;
    }

    public static function openFor(ClassSubject $c, ?CarbonInterface $day = null): ?self
    {
        return static::where('class_subject_id', $c->id)->whereDate('date', ($day ?? now())->toDateString())->whereNull('closed_at')->latest('started_at')->first();
    }
}
