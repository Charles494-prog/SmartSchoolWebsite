<?php

namespace App\Http\Controllers;

use App\Models\ConferenceSlot;
use App\Models\ScheduleSlot;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\User;
use App\Notifications\GeneralNotice;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Phase 12: parent-teacher conferences. Teachers open times; parents book one for a child the teacher teaches. */
class ConferenceController extends Controller
{
    // ---------------------------------------------------------------- teacher

    public function index(Request $request)
    {
        $slots = ConferenceSlot::with('parent', 'student')->where('teacher_id', $request->user()->id)
            ->where('ends_at', '>=', now())->orderBy('starts_at')->paginate(30);

        // The teacher's weekly classes, so the form can flag a clash before saving (the server re-checks).
        $classes = $this->weeklyClasses($request->user()->id)->map(fn ($c) => ['day' => (int) $c->day_of_week, 'from' => substr($c->starts_at, 0, 5), 'to' => substr($c->ends_at, 0, 5), 'subject' => $c->subject])->values();

        return view('conferences.index', compact('slots', 'classes'));
    }

    /** Every timetable slot the teacher has this school year (day, start, end, subject). */
    private function weeklyClasses(int $teacherId)
    {
        return ScheduleSlot::query()->join('class_subjects', 'class_subjects.id', '=', 'schedule_slots.class_subject_id')
            ->join('subjects', 'subjects.id', '=', 'class_subjects.subject_id')
            ->join('sections', 'sections.id', '=', 'class_subjects.section_id')
            ->where('class_subjects.teacher_id', $teacherId)
            ->when(SchoolYear::current(), fn ($q, $sy) => $q->where('sections.school_year_id', $sy->id))
            ->get(['schedule_slots.day_of_week', 'schedule_slots.starts_at', 'schedule_slots.ends_at', 'subjects.name as subject']);
    }

    /** Open several back-to-back times at once, e.g. 2:00 PM, 6 times of 20 minutes. */
    public function store(Request $request)
    {
        $d = $request->validate([
            'date' => 'required|date_format:Y-m-d|after_or_equal:today',
            'start' => 'required|date_format:H:i',
            'minutes' => 'required|integer|in:10,15,20,30,45,60',
            'count' => 'required|integer|min:1|max:20',
            'location' => 'nullable|string|max:120',
        ], ['date.after_or_equal' => __('conferences.past_date')]);
        $u = $request->user();
        $first = Carbon::parse($d['date'].' '.$d['start']);
        if ($first->isPast()) {
            return back()->withInput()->withErrors(['start' => __('conferences.past')]);
        }
        $last = $first->copy()->addMinutes((int) $d['minutes'] * $d['count']);
        $clash = ConferenceSlot::where('teacher_id', $u->id)->where('starts_at', '<', $last)->where('ends_at', '>', $first)->exists();
        if ($clash) {
            return back()->withInput()->withErrors(['start' => __('conferences.overlap_own')]);
        }
        // Never during one of the teacher's own classes (timetable). Times stay on one day (max 20 h is guarded by count*minutes).
        $from = $first->format('H:i');
        $to = $last->isSameDay($first) ? $last->format('H:i') : '24:00';
        $class = $this->weeklyClasses($u->id)->first(fn ($c) => (int) $c->day_of_week === $first->dayOfWeekIso && substr($c->starts_at, 0, 5) < $to && substr($c->ends_at, 0, 5) > $from);
        if ($class) {
            return back()->withInput()->withErrors(['start' => __('conferences.overlap_class', ['subject' => $class->subject, 'from' => ampm(substr($class->starts_at, 0, 5)), 'to' => ampm(substr($class->ends_at, 0, 5))])]);
        }
        DB::transaction(function () use ($d, $u, $first) {
            for ($i = 0; $i < $d['count']; $i++) {
                $s = $first->copy()->addMinutes((int) $d['minutes'] * $i);
                ConferenceSlot::create(['teacher_id' => $u->id, 'starts_at' => $s, 'ends_at' => $s->copy()->addMinutes((int) $d['minutes']), 'location' => $d['location'] ?? null]);
            }
        });

        return back()->with('ok', trans_choice('conferences.opened', $d['count'], ['time' => ampm($first->format('H:i'))]));
    }

    /** Remove an open time, or cancel a booked one (the parent is told). */
    public function destroy(Request $request, ConferenceSlot $slot)
    {
        abort_unless($slot->teacher_id === $request->user()->id, 403);
        if ($slot->isBooked() && $slot->parent) {
            $slot->parent->notify(new GeneralNotice('Conference cancelled', $request->user()->name.' cancelled the conference on '.$slot->when().'. Please book another time.', route('portal.conferences')));
        }
        $slot->delete();

        return back()->with('ok', 'Conference time removed.');
    }

    // ---------------------------------------------------------------- parent

    public function portal(Request $request)
    {
        $u = $request->user();
        $children = $u->children()->get();
        // Teachers of each child's current section, with their open future times.
        $teachersByChild = $children->mapWithKeys(function (Student $c) {
            $section = $c->currentEnrollment()?->section_id;
            $ids = $section ? DB::table('class_subjects')->where('section_id', $section)->whereNotNull('teacher_id')->pluck('teacher_id')
                ->merge(DB::table('sections')->where('id', $section)->whereNotNull('adviser_id')->pluck('adviser_id'))->unique()->all() : [];

            return [$c->id => $ids];
        });
        $teacherIds = $teachersByChild->flatten()->unique()->all();
        $open = ConferenceSlot::with('teacher')->whereIn('teacher_id', $teacherIds)->whereNull('booked_by')->where('starts_at', '>', now())
            ->orderBy('starts_at')->limit(200)->get()->groupBy('teacher_id');
        $teachers = User::whereIn('id', $teacherIds)->orderBy('name')->get();
        $mine = ConferenceSlot::with('teacher', 'student')->where('booked_by', $u->id)->where('ends_at', '>=', now())->orderBy('starts_at')->get();

        return view('conferences.portal', compact('children', 'teachersByChild', 'open', 'teachers', 'mine'));
    }

    public function book(Request $request, ConferenceSlot $slot)
    {
        $u = $request->user();
        $d = $request->validate(['student_id' => 'required|integer', 'topic' => 'nullable|string|max:200']);
        $child = $u->children()->where('students.id', $d['student_id'])->firstOrFail();
        abort_unless($slot->teacher && $slot->teacher->teachesStudent($child), 403);
        abort_if($slot->starts_at->isPast(), 422, 'That time has already passed.');
        // Claim the time atomically so two parents cannot book the same slot.
        $won = ConferenceSlot::where('id', $slot->id)->whereNull('booked_by')
            ->update(['booked_by' => $u->id, 'student_id' => $child->id, 'topic' => $d['topic'] ?? null, 'booked_at' => now(), 'updated_at' => now()]);
        if (! $won) {
            return back()->withErrors(['slot' => 'Someone just booked that time. Please choose another.']);
        }
        $slot->refresh();
        $slot->teacher->notify(new GeneralNotice('Conference booked', $u->name.' booked '.$slot->when().' about '.$child->full_name.'.', route('conferences.index')));

        return back()->with('ok', 'Booked: '.$slot->when().' with '.$slot->teacher->name.'.');
    }

    public function cancel(Request $request, ConferenceSlot $slot)
    {
        abort_unless($slot->booked_by === $request->user()->id, 403);
        $when = $slot->when();
        $slot->update(['booked_by' => null, 'student_id' => null, 'topic' => null, 'booked_at' => null, 'reminded_at' => null]);
        $slot->teacher?->notify(new GeneralNotice('Conference cancelled', $request->user()->name.' cancelled the conference on '.$when.'. The time is open again.', route('conferences.index')));

        return back()->with('ok', 'Booking cancelled.');
    }

    /** Remind both sides about conferences in the next 24 hours (run by the scheduler). */
    public static function sendReminders(): int
    {
        $n = 0;
        ConferenceSlot::with('teacher', 'parent', 'student')->whereNotNull('booked_by')->whereNull('reminded_at')
            ->whereBetween('starts_at', [now(), now()->addDay()])->each(function (ConferenceSlot $s) use (&$n) {
                $who = $s->student?->full_name ?? 'your child';
                $s->parent?->notify(new GeneralNotice('Conference reminder', 'Your conference with '.$s->teacher?->name.' about '.$who.' is on '.$s->when().($s->location ? ' at '.$s->location : '').'.', route('portal.conferences')));
                $s->teacher?->notify(new GeneralNotice('Conference reminder', 'Conference with '.$s->parent?->name.' about '.$who.' on '.$s->when().'.', route('conferences.index')));
                $s->update(['reminded_at' => now()]);
                $n++;
            });

        return $n;
    }
}
