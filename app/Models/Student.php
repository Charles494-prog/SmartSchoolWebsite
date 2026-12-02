<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\Identifiers;
use App\Support\IdPattern;
use App\Support\PersonName;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Student extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $casts = ['birthdate' => 'date', 'graduated_at' => 'date', 'minimized_at' => 'datetime', 'student_can_pay' => 'boolean'];

    protected static function booted(): void
    {
        static::creating(function (Student $s) {
            $s->qr_token ??= Str::random(32);
            $s->student_no ??= static::nextStudentNo();
        });
        static::saving(function (Student $s) {
            if ($s->isDirty('status') && $s->status === 'graduated' && ! $s->graduated_at) {
                $s->graduated_at = now()->toDateString();
            }
        });
        // A newly linked login can also sign in with the student number (if no one else uses it).
        static::saved(function (Student $s) {
            if ($s->wasChanged('user_id') || $s->wasRecentlyCreated) {
                if ($s->user_id && $s->student_no && ! User::where('username', $s->student_no)->exists()) {
                    User::whereKey($s->user_id)->whereNull('username')->update(['username' => $s->student_no]);
                }
            }
        });
        // The old lrn column still feeds older screens; keep the identifier registry in step.
        static::saved(function (Student $s) {
            if ($s->wasChanged('lrn') || $s->wasRecentlyCreated) {
                if ($t = IdentifierType::where('key', 'lrn')->first()) {
                    Identifiers::set($s, $t, $s->lrn);
                }
            }
        });
    }

    /** Next student number from the school's pattern (Settings); numbers are never reused. */
    public static function nextStudentNo(): string
    {
        do {
            $no = IdPattern::next('student');
        } while (static::where('student_no', $no)->exists()); // skip numbers typed in by hand

        return $no;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function guardians(): BelongsToMany
    {
        return $this->belongsToMany(Guardian::class)->withPivot(['relationship', 'is_primary', 'is_emergency_contact']);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    public function currentEnrollment(): ?Enrollment
    {
        $sy = SchoolYear::current();

        return $sy ? $this->enrollments()->where('school_year_id', $sy->id)->with(['section', 'gradeLevel'])->first() : null;
    }

    public function attendance(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    public function transfers(): HasMany
    {
        return $this->hasMany(Transfer::class);
    }

    public function getFullNameAttribute(): string
    {
        return PersonName::format($this->first_name, $this->middle_name, $this->last_name, $this->suffix, 'last_first_mi');
    }

    public function getAgeAttribute(): int
    {
        return $this->birthdate->age;
    }
}
