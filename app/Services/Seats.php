<?php

namespace App\Services;

use App\Models\CourseOffering;
use App\Models\Enlistment;
use Illuminate\Support\Facades\DB;

/** The one place seats in a college class are taken or given back. Atomic: a seat is never oversold. */
class Seats
{
    /** Take one seat with a conditional update; false when the class is full (the stale model is never trusted). */
    public static function take(CourseOffering $o): bool
    {
        return CourseOffering::whereKey($o->id)->whereColumn('taken', '<', 'capacity')->increment('taken') === 1;
    }

    /** Give a seat back, then move the first wait-listed student in. */
    public static function release(CourseOffering $o): ?Enlistment
    {
        return DB::transaction(function () use ($o) {
            CourseOffering::whereKey($o->id)->where('taken', '>', 0)->decrement('taken');

            return self::promote($o);
        });
    }

    /** First come, first served from the wait-list while seats remain. */
    public static function promote(CourseOffering $o): ?Enlistment
    {
        $next = Enlistment::where('course_offering_id', $o->id)->where('status', 'waitlisted')->orderBy('created_at')->orderBy('id')->lockForUpdate()->first();
        if (! $next || ! self::take($o)) {
            return null;
        }
        $step = $next->enrollment?->program?->approval ?? 'none';
        $next->update($step === 'none' ? ['status' => 'enlisted'] : ['status' => 'pending', 'approval_step' => $step === 'dean' ? 'dean' : 'adviser']);

        return $next;
    }
}
