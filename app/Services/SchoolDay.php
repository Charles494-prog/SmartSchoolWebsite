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
    /**
     * Breaks are stored as ordered {label, start_time, duration_minutes}. Readers also get name/start/end
     * (derived) so older callers keep working. Old {name, start, end} rows are read the same way.
     *
     * @return list<array{label: string, start_time: string, duration_minutes: int, name: string, start: string, end: string}>
     */
    public static function breaks(?GradeLevel $g = null): array
    {
        if ($g && is_array($g->break_overrides)) {
            return self::normalizeBreaks($g->break_overrides);
        }

        return self::normalizeBreaks(self::template($g)?->breaks ?? []);
    }

    /** One stored break (new or old shape) → full shape, or null when unusable. */
    public static function normalizeBreak(mixed $b): ?array
    {
        if (! is_array($b)) {
            return null;
        }
        $label = trim((string) ($b['label'] ?? $b['name'] ?? '')) ?: 'Break';
        $start = (string) ($b['start_time'] ?? $b['start'] ?? '');
        if (! preg_match('/^\d{1,2}:\d{2}/', $start)) {
            return null;
        }
        $from = self::min($start);
        $len = isset($b['duration_minutes']) ? (int) $b['duration_minutes'] : (isset($b['end']) && preg_match('/^\d{1,2}:\d{2}/', (string) $b['end']) ? self::min((string) $b['end']) - $from : 0);
        if ($len <= 0) {
            return null;
        }

        return ['label' => mb_substr($label, 0, 40), 'start_time' => self::hm($from), 'duration_minutes' => $len, 'name' => mb_substr($label, 0, 40), 'start' => self::hm($from), 'end' => self::hm($from + $len)];
    }

    public static function normalizeBreaks(array $breaks): array
    {
        return collect($breaks)->map(fn ($b) => self::normalizeBreak($b))->filter()->sortBy('start_time')->values()->all();
    }

    /** The stored shape: only label, start_time, duration_minutes. */
    public static function storeBreaks(array $breaks): array
    {
        return array_map(fn ($b) => ['label' => $b['label'], 'start_time' => $b['start_time'], 'duration_minutes' => $b['duration_minutes']], self::normalizeBreaks($breaks));
    }

    /**
     * Problems with a list of breaks inside a school day, as translation keys => params. Empty = fine.
     *
     * @return list<string>
     */
    public static function breakProblems(array $breaks, string $dayStart, string $dayEnd): array
    {
        $out = [];
        $prevEnd = null;
        foreach (self::normalizeBreaks($breaks) as $b) {
            if ($b['duration_minutes'] < 5 || $b['duration_minutes'] > 240) {
                $out[] = __('schedule.err_length', ['label' => $b['label']]);
            }
            if (self::min($b['start']) < self::min($dayStart) || self::min($b['end']) > self::min($dayEnd)) {
                $out[] = __('schedule.err_outside', ['label' => $b['label']]);
            }
            if ($prevEnd !== null && self::min($b['start']) < $prevEnd) {
                $out[] = __('schedule.err_overlap', ['label' => $b['label']]);
            }
            $prevEnd = self::min($b['end']);
        }

        return $out;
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
                    $out[] = ['label' => $m[1] !== '' ? $m[1] : 'Break', 'start_time' => $s, 'duration_minutes' => self::min($e) - self::min($s)];
                }
            }
        }

        return $out;
    }

    public static function breaksToText(array $breaks): string
    {
        return collect(self::normalizeBreaks($breaks))->map(fn ($b) => $b['name'].' '.$b['start'].'-'.$b['end'])->implode('; ');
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
