<?php

namespace App\Services;

use App\Models\GradeLevel;
use App\Models\SessionTemplate;

/**
 * The school day per grade level, built from its session template (Settings → Class schedules):
 * start, dismissal, period length and breaks. Breaks can be overridden per grade without cloning the template.
 * Nothing about lunch or period times is hard-coded anywhere else.
 */
class SchoolDay
{
    /** @return list<array{name: string, start: string, end: string}> */
    public static function breaks(?GradeLevel $g = null): array
    {
        if ($g && is_array($g->break_overrides)) {
            return $g->break_overrides;
        }

        return self::template($g)?->breaks ?? [];
    }

    public static function template(?GradeLevel $g = null): ?SessionTemplate
    {
        return ($g?->session_template_id ? SessionTemplate::find($g->session_template_id) : null) ?? SessionTemplate::default();
    }

    /** Teaching periods between start and dismissal, skipping breaks. @return list<array{0: string, 1: string}> */
    public static function periods(?GradeLevel $g = null): array
    {
        $t = self::template($g);
        if (! $t) {
            return [];
        }
        $len = max(15, (int) $t->period_minutes);
        $breaks = collect(self::breaks($g))->map(fn ($b) => [self::min($b['start']), self::min($b['end'])])->sortBy(0)->values();
        $out = [];
        $at = self::min($t->day_start);
        $end = self::min($t->day_end);
        while ($at + $len <= $end) {
            $hit = $breaks->first(fn ($b) => $at < $b[1] && $at + $len > $b[0]);
            if ($hit) {
                $at = $hit[1];

                continue;
            }
            $out[] = [self::hm($at), self::hm($at + $len)];
            $at += $len;
        }

        return $out;
    }

    /** The break a time range overlaps, or null. */
    public static function breakAt(?GradeLevel $g, string $start, string $end): ?array
    {
        foreach (self::breaks($g) as $b) {
            if (self::min($start) < self::min($b['end']) && self::min($end) > self::min($b['start'])) {
                return $b;
            }
        }

        return null;
    }

    /** "Recess 09:30-09:45; Lunch 11:45-13:00" → list of breaks. Invalid parts are ignored. */
    public static function parseBreaks(string $text): array
    {
        $out = [];
        foreach (preg_split('/[;\n]+/', $text) as $part) {
            if (preg_match('/^\s*(.*?)\s*(\d{1,2}:\d{2})\s*[-–]\s*(\d{1,2}:\d{2})\s*$/u', $part, $m)) {
                $s = self::hm(self::min($m[2]));
                $e = self::hm(self::min($m[3]));
                if (self::min($e) > self::min($s)) {
                    $out[] = ['name' => $m[1] !== '' ? $m[1] : 'Break', 'start' => $s, 'end' => $e];
                }
            }
        }

        return $out;
    }

    public static function breaksToText(array $breaks): string
    {
        return collect($breaks)->map(fn ($b) => $b['name'].' '.$b['start'].'-'.$b['end'])->implode('; ');
    }

    public static function min(string $t): int
    {
        [$h, $m] = array_map('intval', explode(':', substr($t, 0, 5)));

        return $h * 60 + $m;
    }

    public static function hm(int $m): string
    {
        return sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
    }
}
