<?php

namespace App\Services;

use App\Models\ClassSubject;
use App\Models\ScheduleSlot;
use App\Models\SchoolYear;
use App\Models\Substitution;
use App\Models\TeacherAbsence;
use App\Models\User;
use App\Notifications\GeneralNotice;
use App\Support\Role;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Teacher substitution: an absent teacher's class meetings that day, and which teachers are free
 * (no class of their own, not absent, not already covering) – qualified ones first
 * (they teach the same subject, or a subject in the same department).
 */
class Substitutions
{
    /** The absent teacher's class meetings on that date (current school year). */
    public static function slotsFor(TeacherAbsence $absence): Collection
    {
        $sy = SchoolYear::current()?->id;

        return ScheduleSlot::with('classSubject.subject', 'classSubject.section.gradeLevel')
            ->where('day_of_week', $absence->date->dayOfWeekIso)
            ->whereHas('classSubject', fn ($q) => $q->where('teacher_id', $absence->teacher_id)->whereHas('section', fn ($s) => $s->where('school_year_id', $sy)))
            ->orderBy('starts_at')->get();
    }

    /**
     * Free teachers for one meeting, each with a "qualified" flag and the reason.
     *
     * @return Collection<int, array{user: User, qualified: bool, why: string}>
     */
    public static function candidates(ScheduleSlot $slot, Carbon $date, ?Collection $teachers = null): Collection
    {
        $class = $slot->classSubject()->with('subject')->first();
        $sy = SchoolYear::current()?->id;
        $teachers ??= User::where('role', Role::TEACHER)->where('is_active', true)->orderBy('name')->get();

        $absent = TeacherAbsence::whereDate('date', $date->toDateString())->pluck('teacher_id')->all();
        $busy = ScheduleSlot::where('day_of_week', $date->dayOfWeekIso)
            ->where('starts_at', '<', $slot->ends_at)->where('ends_at', '>', $slot->starts_at)
            ->whereHas('classSubject.section', fn ($q) => $q->where('school_year_id', $sy))
            ->join('class_subjects', 'class_subjects.id', '=', 'schedule_slots.class_subject_id')
            ->pluck('class_subjects.teacher_id')->filter()->all();
        $covering = Substitution::whereDate('date', $date->toDateString())
            ->whereHas('slot', fn ($q) => $q->where('starts_at', '<', $slot->ends_at)->where('ends_at', '>', $slot->starts_at))
            ->where('schedule_slot_id', '!=', $slot->id)->pluck('substitute_id')->all();
        $exclude = array_flip(array_merge($absent, $busy, $covering, [$class->teacher_id]));

        // Who teaches this subject (by name, any section) or a subject of the same department.
        $sameSubject = ClassSubject::whereHas('subject', fn ($q) => $q->where('name', $class->subject->name))->pluck('teacher_id')->filter()->flip();
        $sameDept = $class->subject->department_id
            ? ClassSubject::whereHas('subject', fn ($q) => $q->where('department_id', $class->subject->department_id))->pluck('teacher_id')->filter()->flip()
            : collect();

        return $teachers->reject(fn ($t) => isset($exclude[$t->id]))->map(fn ($t) => match (true) {
            $sameSubject->has($t->id) => ['user' => $t, 'qualified' => true, 'why' => 'Teaches '.$class->subject->name],
            $sameDept->has($t->id) => ['user' => $t, 'qualified' => true, 'why' => 'Same department'],
            default => ['user' => $t, 'qualified' => false, 'why' => 'Free at this time'],
        })->sortBy(fn ($c) => ($c['qualified'] ? '0' : '1').$c['user']->name)->values();
    }

    /** Assign (or change) the substitute for one meeting; the substitute is told. */
    public static function assign(TeacherAbsence $absence, ScheduleSlot $slot, User $sub, ?string $note = null): Substitution
    {
        $class = $slot->classSubject()->with('subject', 'section.gradeLevel')->first();
        if ($class->teacher_id !== $absence->teacher_id || (int) $slot->day_of_week !== $absence->date->dayOfWeekIso) {
            throw ValidationException::withMessages(['slot' => 'That class does not belong to the absent teacher on that day.']);
        }
        if (! self::candidates($slot, $absence->date, collect([$sub]))->contains(fn ($c) => $c['user']->id === $sub->id)) {
            throw ValidationException::withMessages(['substitute_id' => $sub->name.' is not free at that time.']);
        }
        $s = Substitution::updateOrCreate(
            ['schedule_slot_id' => $slot->id, 'date' => $absence->date->toDateString()],
            ['teacher_absence_id' => $absence->id, 'class_subject_id' => $class->id, 'substitute_id' => $sub->id, 'assigned_by' => auth()->id(), 'note' => $note]
        );
        $sub->notify(new GeneralNotice(
            'You are substituting',
            $class->subject->name.' · '.$class->section->label().' on '.$absence->date->format('M j, Y').', '.ampm($slot->starts_at).'–'.ampm($slot->ends_at).($slot->room ? ' in '.$slot->room : '').'. You can take attendance for this class.',
            route('substitutions.mine')
        ));

        return $s;
    }
}
