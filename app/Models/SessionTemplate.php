<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Services\SchoolDay;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SessionTemplate extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $casts = ['breaks' => 'array', 'is_default' => 'boolean'];

    public function gradeLevels(): HasMany
    {
        return $this->hasMany(GradeLevel::class);
    }

    public static function default(): ?self
    {
        return static::where('is_default', true)->first() ?? static::orderBy('id')->first();
    }

    /** Breaks as editable text: "Recess 09:30-09:45; Lunch 11:45-13:00". */
    public function getBreaksTextAttribute(): string
    {
        return SchoolDay::breaksToText($this->breaks ?? []);
    }

    public function setBreaksTextAttribute(?string $text): void
    {
        $this->attributes['breaks'] = json_encode(SchoolDay::parseBreaks((string) $text));
    }
}
