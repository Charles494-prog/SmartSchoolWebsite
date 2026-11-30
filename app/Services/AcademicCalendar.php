<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Term;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * School-year terms, holidays and no-class days. Attendance and the timetable ask here
 * whether classes are held on a date, so the rule lives in one place.
 */
class AcademicCalendar
{
    /** The holiday / no-class event on a date, or null when classes are held. One indexed query. */
    public static function noClassOn(CarbonInterface|string $date): ?Event
    {
        $d = Carbon::parse($date)->toDateString();

        return Event::whereDate('starts_on', '<=', $d)
            ->where(fn ($q) => $q->whereDate('ends_on', '>=', $d)->orWhere(fn ($q) => $q->whereNull('ends_on')->whereDate('starts_on', $d)))
            ->where(fn ($q) => $q->where('no_class', true)->orWhere('type', 'holiday'))
            ->orderBy('starts_on')->first();
    }

    public static function isClassDay(CarbonInterface|string $date): bool
    {
        return self::noClassOn($date) === null;
    }

    public static function termOn(CarbonInterface|string $date): ?Term
    {
        $d = Carbon::parse($date)->toDateString();

        return Term::whereDate('starts_on', '<=', $d)->whereDate('ends_on', '>=', $d)->first();
    }

    /** Events touching [start, end], one query. */
    public static function between(CarbonInterface $start, CarbonInterface $end): Collection
    {
        return Event::whereDate('starts_on', '<=', $end->toDateString())
            ->where(fn ($q) => $q->whereDate('ends_on', '>=', $start->toDateString())->orWhere(fn ($q) => $q->whereNull('ends_on')->whereDate('starts_on', '>=', $start->toDateString())))
            ->orderBy('starts_on')->orderBy('starts_at')->get();
    }

    /** "Nov 25, 2026" or "Nov 25 – 27, 2026" / "Nov 30 – Dec 2, 2026". */
    public static function range(CarbonInterface $from, ?CarbonInterface $to = null): string
    {
        if (! $to || $to->isSameDay($from)) {
            return $from->format('M j, Y');
        }
        if ($from->year !== $to->year) {
            return $from->format('M j, Y').' – '.$to->format('M j, Y');
        }

        return $from->format('M j').' – '.($from->month === $to->month ? $to->format('j, Y') : $to->format('M j, Y'));
    }
}
