<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class Event extends Model
{
    use Auditable, Concerns\Trashable;

    protected $guarded = ['id'];

    protected $casts = ['starts_on' => 'date', 'ends_on' => 'date', 'no_class' => 'boolean'];

    /** Holidays always suspend classes; any other event can too when "no classes" is ticked. */
    public function suspendsClasses(): bool
    {
        return (bool) $this->no_class || $this->type === 'holiday';
    }

    /** "All day" or "8:00 AM – 11:30 AM". */
    public function timeLabel(): string
    {
        if (! $this->starts_at) {
            return 'All day';
        }

        return ampm(substr($this->starts_at, 0, 5)).($this->ends_at ? ' – '.ampm(substr($this->ends_at, 0, 5)) : '');
    }

    public const TYPES = ['event' => 'School event', 'exam' => 'Examination', 'holiday' => 'Holiday / No classes', 'meeting' => 'Meeting'];
}
