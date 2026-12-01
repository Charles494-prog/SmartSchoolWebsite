<?php

namespace App\Services;

use App\Models\CourseOffering;
use App\Models\Enlistment;
use App\Models\Enrollment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Enlisting a college student in a class: requisites, schedule conflicts, seats, wait-list and approvals. */
class CollegeEnlistment
{
    /** Two offerings clash when they share a day and their times overlap. */
    public static function clashes(CourseOffering $a, CourseOffering $b): bool
    {
        if (! $a->days || ! $b->days || ! $a->starts_at || ! $b->starts_at || ! $a->ends_at || ! $b->ends_at) {
            return false;
        }
        if (! array_intersect(str_split($a->days), str_split($b->days))) {
            return false;
        }

        return $a->starts_at < $b->ends_at && $b->starts_at < $a->ends_at;
    }

    public static function enlist(Enrollment $e, CourseOffering $o): Enlistment
    {
        $o->loadMissing('course.requisites');
        if (! array_key_exists($o->term, Tertiary::terms())) {
            throw ValidationException::withMessages(['course_offering_id' => __('college.course_mismatch')]);
        }
        if ($problems = Tertiary::requisiteProblems($e, $o->course, $o->term)) {
            throw ValidationException::withMessages(['course_offering_id' => implode(' ', $problems)]);
        }
        $others = CourseOffering::whereIn('id', $e->enlistments()->where('term', $o->term)->where('course_id', '!=', $o->course_id)->whereNotNull('course_offering_id')->pluck('course_offering_id'))->get();
        foreach ($others as $other) {
            if (self::clashes($o, $other)) {
                throw ValidationException::withMessages(['course_offering_id' => __('college.conflict', ['code' => $other->code])]);
            }
        }

        return DB::transaction(function () use ($e, $o) {
            $x = Enlistment::firstOrNew(['enrollment_id' => $e->id, 'course_id' => $o->course_id, 'term' => $o->term]);
            if ($x->exists && $x->course_offering_id === $o->id) {
                return $x;
            }
            $old = $x->exists && $x->holdsSeat() ? $x->offering : null;
            $x->course_offering_id = $o->id;
            $x->status = Seats::take($o) ? self::firstStatus($e) : 'waitlisted';
            $x->approval_step = $x->status === 'pending' ? self::firstStep($e) : null;
            $x->save();
            if ($old) {
                Seats::release($old);
            }

            return $x;
        });
    }

    /** Remove an enlistment; a held seat goes to the next wait-listed student. */
    public static function drop(Enlistment $x): ?Enlistment
    {
        return DB::transaction(function () use ($x) {
            $offering = $x->holdsSeat() ? $x->offering : null;
            $x->delete();

            return $offering ? Seats::release($offering) : null;
        });
    }

    /** Adviser approves first when the program needs both; then the dean. */
    public static function approve(Enlistment $x, int $userId): Enlistment
    {
        if ($x->status !== 'pending') {
            return $x;
        }
        $both = ($x->enrollment?->program?->approval ?? 'none') === 'both';
        if ($both && $x->approval_step === 'adviser') {
            $x->update(['approval_step' => 'dean']);
        } else {
            $x->update(['status' => 'enlisted', 'approval_step' => null, 'approved_by' => $userId, 'approved_at' => now()]);
        }

        return $x;
    }

    private static function firstStatus(Enrollment $e): string
    {
        return ($e->program?->approval ?? 'none') === 'none' ? 'enlisted' : 'pending';
    }

    private static function firstStep(Enrollment $e): string
    {
        return ($e->program?->approval ?? 'none') === 'dean' ? 'dean' : 'adviser';
    }
}
