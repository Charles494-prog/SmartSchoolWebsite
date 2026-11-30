<?php

namespace App\Models\Concerns;

use App\Support\PersonName;

/**
 * Keeps first/middle/last/suffix as the source of truth. The plain "name" column is kept only as a
 * display copy (full format) so search and older screens keep working. Code that still sets "name"
 * gets it split automatically; unclear splits are flagged for review (name_needs_review).
 */
trait HasPersonName
{
    public static function bootHasPersonName(): void
    {
        static::saving(function ($m) {
            $partsDirty = $m->isDirty(['first_name', 'middle_name', 'last_name', 'suffix']);
            if (! $partsDirty && $m->isDirty('name') && $m->name) {
                [$f, $mid, $l, $s, $ambiguous] = PersonName::split($m->name);
                $m->first_name = $f;
                $m->middle_name = $mid;
                $m->last_name = $l;
                $m->suffix = $s;
                $m->name_needs_review = $ambiguous;
            } elseif ($partsDirty) {
                if ($m->no_middle_name ?? false) {
                    $m->middle_name = null;
                }
                $m->name = PersonName::format($m->first_name, $m->middle_name, $m->last_name, $m->suffix);
                $m->name_needs_review = false;
            }
        });
    }

    public function formattedName(string $format = 'full'): string
    {
        return PersonName::format($this->first_name, $this->middle_name, $this->last_name, $this->suffix, $format);
    }

    public function getMiddleInitialAttribute(): string
    {
        return PersonName::initial($this->middle_name);
    }

    public function scopeOrderByName($q)
    {
        return $q->orderBy('last_name')->orderBy('first_name');
    }
}
