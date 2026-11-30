<?php

namespace App\Http\Controllers;

use App\Models\ScheduleSlot;
use App\Models\Substitution;
use App\Models\TeacherAbsence;
use App\Models\User;
use App\Services\Substitutions;
use App\Support\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Phase 12: mark a teacher absent, see free qualified teachers per class meeting, assign substitutes. */
class SubstitutionController extends Controller
{
    public function index(Request $request)
    {
        $date = $this->date($request->query('date'));
        $absences = TeacherAbsence::with('teacher')->withCount('substitutions')->whereDate('date', $date->toDateString())->orderBy('id')->get();
        $teachers = User::where('role', Role::TEACHER)->where('is_active', true)->orderBy('name')->get(['id', 'name']);

        return view('substitutions.index', compact('date', 'absences', 'teachers'));
    }

    public function store(Request $request)
    {
        $d = $request->validate([
            'teacher_id' => ['required', 'integer', fn ($a, $v, $fail) => User::where('id', $v)->where('role', Role::TEACHER)->exists() || $fail('Choose a teacher.')],
            'date' => 'required|date|after_or_equal:today',
            'reason' => 'nullable|string|max:200',
        ]);
        $absence = TeacherAbsence::firstOrCreate(['teacher_id' => $d['teacher_id'], 'date' => $d['date']], ['reason' => $d['reason'] ?? null, 'reported_by' => auth()->id()]);

        return redirect()->route('substitutions.show', $absence)->with('ok', 'Marked absent. Choose a substitute for each class.');
    }

    public function show(TeacherAbsence $absence)
    {
        $absence->load('teacher');
        $slots = Substitutions::slotsFor($absence);
        $assigned = Substitution::with('substitute')->where('teacher_absence_id', $absence->id)->get()->keyBy('schedule_slot_id');
        $teachers = User::where('role', Role::TEACHER)->where('is_active', true)->orderBy('name')->get();
        $candidates = $slots->mapWithKeys(fn ($s) => [$s->id => Substitutions::candidates($s, $absence->date, $teachers)]);

        return view('substitutions.show', compact('absence', 'slots', 'assigned', 'candidates'));
    }

    public function assign(Request $request, TeacherAbsence $absence, ScheduleSlot $slot)
    {
        $d = $request->validate(['substitute_id' => 'required|integer|exists:users,id', 'note' => 'nullable|string|max:200']);
        $sub = User::where('id', $d['substitute_id'])->where('role', Role::TEACHER)->where('is_active', true)->firstOrFail();
        Substitutions::assign($absence, $slot, $sub, $d['note'] ?? null);

        return back()->with('ok', $sub->name.' will substitute and has been notified.');
    }

    public function unassign(Substitution $substitution)
    {
        $substitution->delete();

        return back()->with('ok', 'Substitute removed.');
    }

    public function destroy(TeacherAbsence $absence)
    {
        $absence->delete();

        return redirect()->route('substitutions.index', ['date' => $absence->date->toDateString()])->with('ok', 'Absence removed, with its substitutes.');
    }

    /** A teacher's own upcoming substitute classes. */
    public function mine(Request $request)
    {
        $subs = Substitution::with('slot', 'classSubject.subject', 'classSubject.section.gradeLevel', 'absence.teacher')
            ->where('substitute_id', $request->user()->id)->whereDate('date', '>=', today()->toDateString())
            ->orderBy('date')->paginate(25);

        return view('substitutions.mine', compact('subs'));
    }

    private function date(?string $v): Carbon
    {
        try {
            return $v ? Carbon::parse($v)->startOfDay() : today();
        } catch (\Throwable) {
            return today();
        }
    }
}
