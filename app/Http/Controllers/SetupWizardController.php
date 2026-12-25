<?php

namespace App\Http\Controllers;

use App\Models\Assessment;
use App\Models\AuditLog;
use App\Models\Award;
use App\Models\GradeLevel;
use App\Models\Room;
use App\Models\SchoolYear;
use App\Models\Section;
use App\Models\SessionTemplate;
use App\Models\Setting;
use App\Models\SetupDraft;
use App\Models\Subject;
use App\Models\User;
use App\Services\ClassSchedules;
use App\Services\SetupPreset;
use App\Services\SetupSections;
use App\Services\Tertiary;
use App\Services\Tuition;
use App\Support\Admission;
use App\Support\GradeComponents;
use App\Support\GradeScale;
use App\Support\PaymentConfirmation;
use App\Support\Role;
use App\Support\School;
use App\Support\SchoolMail;
use App\Support\Transmutation;
use App\Support\TwoStep;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Step-by-step setup shown as a pop-up after the Superadmin is created.
 * Every step can be skipped; finishing (or closing) marks setup as seen.
 */
class SetupWizardController extends Controller
{
    /** key => [title shown in the progress list, question asked by the assistant] */
    public const STEPS = [
        'welcome' => ['Get started', "Let's get started!"],
        'connect' => ['Internet', 'Can this server reach the internet?'],
        'country' => ['Country and ID numbers', 'Where is your school, and how should student numbers look?'],
        'type' => ['School type', 'What kind of school is this?'],
        'modules' => ['Modules', 'Which parts of E-Skwela will you use?'],
        'school' => ['Your school', 'Tell me about your school.'],
        'year' => ['School year', 'Which school year are we setting up?'],
        'levels' => ['Grade levels', 'Which grade levels does your school offer?'],
        'schedule' => ['Class schedules', 'What time does each grade level go to school?'],
        'rooms' => ['Rooms', 'What rooms do you have, and how many students fit in each?'],
        'subjects' => ['Subjects & grading', 'How are grades computed?'],
        'staff' => ['Staff accounts', 'Who will use E-Skwela with you?'],
        'sections' => ['Sections', "Let's create your sections."],
        'college' => ['Enrollment and offerings', 'How do college students get their classes?'],
        'fees' => ['Fees', 'Is your school public or private?'],
        'payments' => ['Online payments', 'How will families pay online?'],
        'documents' => ['Admission documents', 'Which documents should families submit?'],
        'email' => ['Email & sign-in', 'Which email account should E-Skwela send from?'],
        'access' => ['Sign-in and alerts', 'Where may students sign in, and what should I tell you about?'],
        'chat' => ['Chat delivery', 'How should chat messages reach people?'],
        'data' => ['Data and backups', 'How long should E-Skwela keep backups and records?'],
        'roles' => ['Roles and heads', 'Who leads each department?'],
        'students' => ['Students & QR IDs', "Here's how students get in."],
        'mobile' => ['E-Skwela on phones', 'How do people open E-Skwela on a phone?'],
        'review' => ['Review', 'Here is everything you set up.'],
        'done' => ['Done', "You're all set!"],
    ];

    /** Plain-language chapters the parts are grouped into. A step not listed joins the chapter of the step before it. */
    public const CHAPTERS = [
        'How E-Skwela runs' => ['connect', 'country', 'type', 'modules'],
        'Your school' => ['school', 'year', 'levels', 'schedule', 'rooms'],
        'Classes and grading' => ['subjects', 'staff', 'sections'],
        'Families and fees' => ['fees', 'payments', 'documents', 'email'],
        'People and safety' => ['access', 'chat', 'data', 'roles', 'students'],
        'E-Skwela on phones' => ['mobile'],
        'Check and finish' => ['review'],
    ];

    /** Rough minutes a part takes, used for the time estimate on the intro. */
    public const MINUTES_PER_PART = 2;

    /** The parts the admin works through (intro and finish screens are not parts). @return list<string> */
    public static function parts(): array
    {
        return array_values(array_diff(array_keys(self::steps()), ['welcome', 'done']));
    }

    /** chapter title => its parts, in order. @return array<string, list<string>> */
    public static function chapters(): array
    {
        $out = [];
        $current = array_key_first(self::CHAPTERS);
        foreach (self::parts() as $part) {
            foreach (self::CHAPTERS as $title => $keys) {
                if (in_array($part, $keys, true)) {
                    $current = $title;
                }
            }
            $out[$current][] = $part;
        }

        return $out;
    }

    /** Steps for this school: email/sign-in security only matter when E-Skwela runs Online. */
    public static function steps(): array
    {
        $steps = self::STEPS;
        if (! School::allows('email_notifications')) {
            unset($steps['email']);
        }
        if (! Tertiary::enabled()) {
            unset($steps['college']); // only schools with a college division
        }
        if (! School::module('online_payments')) {
            unset($steps['payments']); // only when the Online payments module is on
        }

        if (! School::allows('mobile_app')) {
            unset($steps['mobile']);
        }

        return $steps;
    }

    public function show(string $step = 'welcome')
    {
        abort_unless(isset(self::steps()[$step]), 404);
        if ($step === 'schedule') {
            ClassSchedules::ensurePresets();
        }
        $accounts = $step === 'staff' ? session('wizard_accounts') : null;
        session()->forget('wizard_accounts');
        $keys = array_keys(self::steps());
        $i = array_search($step, $keys, true);
        $year = SchoolYear::current();
        if (in_array($step, self::parts(), true)) {
            Setting::put('setup_last_step', $step); // lets the admin pick up where they left off
        }
        if (in_array($step, ['students', 'mobile'], true)) {
            SetupPreset::markDone([$step]); // nothing to fill in, reading it is enough
        }
        session(['wizard_seen' => true]); // the Home pop-up should not reopen what the admin just closed
        $visited = array_values(array_unique([...session('wizard_visited', []), $step]));
        session(['wizard_visited' => $visited]);

        return view('setup.wizard', [
            'parts' => self::parts(),
            'chapters' => self::chapters(),
            'doneSteps' => SetupPreset::done(),
            'resume' => in_array(Setting::get('setup_last_step'), self::parts(), true) ? Setting::get('setup_last_step') : null,
            'step' => $step,
            'accounts' => $accounts,
            'index' => $i,
            'total' => count($keys) - 2, // welcome and done are not counted
            'next' => $keys[$i + 1] ?? null,
            'prev' => $keys[$i - 1] ?? null,
            'year' => $year,
            'levels' => GradeLevel::orderBy('sort_order')->whereIn('department', School::departments())->get(),
            'keptLevels' => $step === 'levels' ? GradeLevel::whereNotIn('department', School::departments())->where(fn ($q) => $q->whereHas('sections')->orWhereExists(fn ($e) => $e->from('enrollments')->whereColumn('enrollments.grade_level_id', 'grade_levels.id')))->orderBy('sort_order')->pluck('name') : collect(),
            'templates' => $step === 'schedule' ? SessionTemplate::orderBy('name')->get() : collect(),
            'rooms' => Room::orderBy('name')->get(),
            'teachers' => User::where('role', Role::TEACHER)->orderBy('name')->pluck('name', 'id'),
            'staff' => User::whereNotIn('role', [Role::STUDENT, Role::PARENT])->where('id', '!=', auth()->id())->orderBy('name')->get(),
            'sections' => $year ? Section::with('gradeLevel', 'adviser')->where('school_year_id', $year->id)->get() : collect(),
            'weights' => Subject::selectRaw('ww_weight, pt_weight, qa_weight, at_weight, count(*) c')->groupBy('ww_weight', 'pt_weight', 'qa_weight', 'at_weight')->orderByDesc('c')->first(),
            'tuition' => Tuition::current(),
            'sectionData' => isset(SetupSections::SECTIONS[$step]) ? SetupSections::data($step) : [],
            'visited' => $visited,
            'draft' => SetupDraft::where('user_id', auth()->id())->where('step', $step)->value('data'),
        ]);
    }

    /** Phase 3: Settings → School setup → "Run setup wizard again". Admin only; nothing is reset, every part opens with today's settings. */
    public function rerun(Request $request)
    {
        abort_unless($request->user()?->isAdmin(), 403);
        session(['wizard_rerun' => true, 'wizard_visited' => []]);
        AuditLog::record('setup_wizard_rerun', null, [], [], 'Opened the setup wizard again from Settings');

        return redirect()->route('setup.wizard', self::parts()[0] ?? 'welcome');
    }

    public function save(Request $request, string $step)
    {
        abort_unless(isset(self::steps()[$step]), 404);
        $message = isset(SetupSections::SECTIONS[$step])
            ? SetupSections::save($step, $request)
            : $this->{'save'.Str::studly($step)}($request);
        if (! isset(SetupSections::SECTIONS[$step]) && ! $request->expectsJson()) {
            // Sections log their own diff; the other parts log that they were saved (one row per part, not per autosave).
            AuditLog::record('setup_part_saved', null, [], ['part' => $step, 'rerun' => (bool) session('wizard_rerun')], 'Setup wizard: '.(self::steps()[$step][0] ?? $step).' saved');
        }
        SetupPreset::markDone([$step]);
        SetupDraft::where('user_id', $request->user()->id)->where('step', $step)->delete();
        if ($request->expectsJson()) {
            return response()->json(['message' => $message]); // autosave
        }
        if ($request->boolean('close')) {
            return redirect()->route('dashboard')->with('ok', $message.' Pick up where you left off from Home.');
        }
        if ($request->boolean('stay')) {
            return redirect()->route('setup.wizard', $step)->with('wizard_ok', $message);
        }
        $keys = array_keys(self::steps());
        $next = $keys[array_search($step, $keys, true) + 1] ?? 'done';
        if (session('wizard_accounts')) {
            return redirect()->route('setup.wizard', $step)->with('wizard_ok', $message); // show the passwords first
        }

        return redirect()->route('setup.wizard', $next)->with('wizard_ok', $message);
    }

    /** Keeps unsaved answers for a part (called while the admin types). */
    public function draft(Request $request, string $step)
    {
        abort_unless(in_array($step, self::parts(), true), 404);
        $data = SetupDraft::clean((array) $request->input('data', []));
        if (strlen((string) json_encode($data)) > SetupDraft::MAX_BYTES) {
            return response()->json(['message' => 'This draft is too large to keep.'], 422);
        }
        SetupDraft::updateOrCreate(['user_id' => $request->user()->id, 'step' => $step], ['data' => $data]);
        Setting::put('setup_last_step', $step);

        return response()->json(['message' => 'Draft kept']);
    }

    public function discardDraft(Request $request, string $step)
    {
        abort_unless(in_array($step, self::parts(), true), 404);
        SetupDraft::where('user_id', $request->user()->id)->where('step', $step)->delete();

        return response()->json(['message' => 'Draft discarded']);
    }

    /** The part to reopen from Home or the user menu, or null when setup is finished. */
    public static function resumeStep(): ?string
    {
        if (School::isSetUp()) {
            return null;
        }
        $last = Setting::get('setup_last_step');

        return in_array($last, self::parts(), true) ? $last : 'welcome';
    }

    public function finish()
    {
        Setting::put('setup_completed_at', now()->toDateTimeString());

        return redirect()->route('dashboard')->with('ok', 'Setup finished. You can change everything later in School settings.');
    }

    private function saveEmail(Request $r): string
    {
        $d = $r->validate(SchoolMail::rules() + ['two_step' => 'nullable|in:'.implode(',', array_keys(TwoStep::OPTIONS))]);
        SchoolMail::save($d);
        $two = $d['two_step'] ?? 'off';
        if ($two !== 'off' && ! TwoStep::available()) {
            throw ValidationException::withMessages(['two_step' => 'Two-step sign-in needs working email. Fill in the email settings first.']);
        }
        Setting::put('two_step', $two);

        return SchoolMail::configured() ? 'Email settings saved. Send a test from School settings any time.' : 'Saved. You can set up email later in School settings.';
    }

    private function saveCollege(Request $r): string
    {
        CollegeController::saveEnlistmentRules($r->validate(CollegeController::enlistmentRules()));

        return __('college.saved');
    }

    private function saveSchedule(Request $r): string
    {
        $d = $r->validate(ClassSchedules::rules());
        $n = ClassSchedules::save($d['template'] ?? [], $d['breaks'] ?? [], $d['break_mode'] ?? []);

        return "Class schedules saved for {$n} grade levels.";
    }

    private function saveDocuments(Request $r): string
    {
        $r->validate(Admission::rules());
        Admission::save($r->input('docs', []));

        return 'Admission documents saved.';
    }

    private function saveSchool(Request $r): string
    {
        $r->validate(Setting::logoRules(), Setting::logoMessages());
        $message = SetupSections::save('profile', $r);
        if ($r->hasFile('logo')) {
            Setting::storeLogo($r->file('logo'));
        }

        return $message;
    }

    private function saveYear(Request $r): string
    {
        $d = $r->validate([
            'name' => 'required|max:20',
            'enrollment_opens_on' => 'nullable|date|before_or_equal:starts_on',
            'starts_on' => 'required|date',
            'ends_on' => 'required|date|after:starts_on',
        ], [
            'enrollment_opens_on.before_or_equal' => 'Registration has to open on or before the first day of classes.',
            'ends_on.after' => 'The last day of classes has to come after the first day.',
        ]);
        DB::transaction(function () use ($d) {
            SchoolYear::query()->update(['is_current' => false]);
            SchoolYear::updateOrCreate(['name' => $d['name']], $d + ['is_current' => true]);
        });

        return "School year {$d['name']} is now the current school year.";
    }

    private const ORDINALS = ['1st', '2nd', '3rd', '4th', '5th', '6th'];

    /** "BSIT – 2nd Year" → "BSIT" */
    private static function program(string $name): string
    {
        return trim(explode(' – ', $name)[0]);
    }

    private function saveLevels(Request $r): string
    {
        $d = $r->validate([
            'offered' => 'array', 'offered.*' => 'integer|exists:grade_levels,id',
            'names' => 'array', 'names.*' => 'nullable|string|max:60',
            'new_levels' => 'array|max:30', 'new_levels.*.name' => 'nullable|string|max:60', 'new_levels.*.department' => 'nullable|in:'.implode(',', School::departments()),
            'programs' => [School::offersTertiary() ? 'array' : 'prohibited', 'max:30'], 'programs.*.name' => 'nullable|string|max:45', 'programs.*.code' => 'nullable|string|max:12', 'programs.*.years' => 'nullable|integer|between:1,6',
        ]);
        $keep = collect($d['offered'] ?? [])->map(fn ($v) => (int) $v);
        foreach ($d['names'] ?? [] as $id => $name) {
            $name = trim((string) $name);
            if ($name !== '' && $keep->contains((int) $id)) {
                GradeLevel::whereKey((int) $id)->where('name', '!=', $name)->first()?->update(['name' => $name]);
            }
        }
        // Hide levels the school doesn't offer by removing only those that are not used anywhere yet.
        $removed = 0;
        foreach (GradeLevel::whereNotIn('id', $keep)->whereIn('department', School::departments())->get() as $gl) {
            $used = Section::where('grade_level_id', $gl->id)->exists() || DB::table('enrollments')->where('grade_level_id', $gl->id)->exists();
            if (! $used) {
                Subject::withTrashed()->where('grade_level_id', $gl->id)->forceDelete();
                DB::table('fee_items')->where('grade_level_id', $gl->id)->delete();
                GradeLevel::whereKey($gl->id)->update(['next_grade_level_id' => null]);
                GradeLevel::where('next_grade_level_id', $gl->id)->update(['next_grade_level_id' => null]);
                $gl->delete();
                $removed++;
            }
        }
        $order = (int) GradeLevel::max('sort_order');
        $terms = School::periods();
        $added = 0;
        $make = function (string $name, string $dept) use (&$order, &$added, $terms) {
            if ($name === '' || GradeLevel::where('name', $name)->exists()) {
                return;
            }
            GradeLevel::create(['name' => $name, 'department' => $dept, 'sort_order' => ++$order, 'terms' => $terms, 'numeric_grades' => $dept !== 'kinder']);
            $added++;
        };
        foreach ($d['new_levels'] ?? [] as $l) {
            $make(trim((string) ($l['name'] ?? '')), $l['department'] ?? 'other');
        }
        foreach ($d['programs'] ?? [] as $p) {
            $label = trim((string) ($p['code'] ?? '')) ?: trim((string) ($p['name'] ?? ''));
            for ($y = 1; $label !== '' && $y <= (int) ($p['years'] ?? 4); $y++) {
                $make($label.' – '.self::ORDINALS[$y - 1].' Year', 'college');
            }
        }
        // Re-link promotion order: basic ed in sequence; each college program only within itself.
        $prev = null;
        foreach (GradeLevel::orderBy('sort_order')->get() as $gl) {
            $link = $prev && ($gl->department !== 'college' || ($prev->department === 'college' && self::program($prev->name) === self::program($gl->name)));
            $prev?->update(['next_grade_level_id' => $link ? $gl->id : null]);
            $prev = $gl;
        }
        $prev?->update(['next_grade_level_id' => null]);
        if ($added) {
            return "Added {$added} level(s)".($removed ? ", removed {$removed}" : '').'.';
        }

        return $removed ? "Removed {$removed} grade level(s) your school doesn't offer." : 'Grade levels saved.';
    }

    private function saveRooms(Request $r): string
    {
        $d = $r->validate(['rooms' => 'array', 'rooms.*.name' => 'nullable|max:40', 'rooms.*.capacity' => 'nullable|integer|min:1|max:500']);
        $n = 0;
        foreach ($d['rooms'] ?? [] as $row) {
            if (trim((string) ($row['name'] ?? '')) === '') {
                continue;
            }
            Room::updateOrCreate(['name' => trim($row['name'])], ['capacity' => (int) ($row['capacity'] ?? 40) ?: 40]);
            $n++;
        }

        return "Saved {$n} room(s).";
    }

    private function saveSubjects(Request $r): string
    {
        $d = $r->validate([
            'levels' => 'nullable|array', 'levels.*' => 'integer|exists:grade_levels,id',
            'grading_periods' => 'nullable|in:2,3,4', 'honors_top_n' => 'nullable|integer|between:3,100',
            'honors_titles_when' => 'nullable|in:each_period,year_end', 'honors_titles_levels' => 'nullable|array', 'honors_titles_levels.*' => 'integer']);
        GradeScale::saveFrom($r);
        Transmutation::saveFrom($r);
        GradeComponents::saveFrom($r);
        $levels = GradeComponents::pickedLevels($r);
        if (! empty($d['grading_periods'])) {
            // Never shrink a level below a grading period that already has scores.
            GradeLevel::when($levels, fn ($q, $l) => $q->whereIn('id', $l))->get()
                ->reject(fn ($gl) => Assessment::where('term', '>', (int) $d['grading_periods'])->whereHas('classSubject.section', fn ($q) => $q->where('grade_level_id', $gl->id))->exists())
                ->each(fn ($gl) => $gl->update(['terms' => (int) $d['grading_periods']]));
        }
        Setting::put('honors_titles_when', $d['honors_titles_when'] ?? 'each_period');
        $titled = GradeComponents::pickedLevels($r, 'honors_titles_levels');
        Setting::put('honors_titles_levels', implode(',', $titled ?? []));
        if (! empty($d['honors_top_n'])) {
            if ($levels) {
                foreach ($levels as $l) {
                    Setting::put('honors_top_n_level_'.$l, (string) $d['honors_top_n']);
                }
            } else {
                Setting::put('honors_top_n', (string) $d['honors_top_n']);
                foreach (GradeLevel::pluck('id') as $l) {
                    Setting::put('honors_top_n_level_'.$l, '');
                }
            }
        }
        if (! Award::exists()) {
            foreach (Award::DEFAULTS as [$name, $desc]) {
                Award::create(['name' => $name, 'description' => $desc]);
            }
        }
        if ($levels) {
            return 'Saved for '.GradeLevel::whereIn('id', $levels)->orderBy('sort_order')->pluck('name')->implode(', ').'. Tick another group to set it up, or press Save and continue.';
        }

        return 'Grading set up for every grade level.';
    }

    private function saveStaff(Request $r): string
    {
        $roles = array_keys(Role::staffChoices($r->user()));
        $d = $r->validate([
            'people' => 'array',
            'people.*.name' => 'nullable|max:120',
            'people.*.email' => 'nullable|required_with:people.*.name|email|max:150|distinct|unique:users,email',
            'people.*.role' => ['nullable', 'required_with:people.*.name', Rule::in($roles)],
        ], ['people.*.email.unique' => 'This email already has an account – see "Already added" and use "New temporary password" if you lost it.']);

        return $this->createAccounts(collect($d['people'] ?? [])->filter(fn ($p) => trim((string) ($p['name'] ?? '')) !== ''));
    }

    private function saveSections(Request $r): string
    {
        $year = SchoolYear::current();
        abort_unless($year, 422, 'Set up the school year first.');
        $d = $r->validate([
            'sections' => 'array',
            'sections.*.name' => 'nullable|max:60',
            'sections.*.grade_level_id' => 'nullable|required_with:sections.*.name|exists:grade_levels,id',
            'sections.*.adviser_id' => 'nullable|exists:users,id',
            'sections.*.room' => 'nullable|max:40',
        ]);
        $n = 0;
        foreach ($d['sections'] ?? [] as $s) {
            if (trim((string) ($s['name'] ?? '')) === '') {
                continue;
            }
            $room = $s['room'] ?? null;
            $cap = $room ? (Room::where('name', $room)->value('capacity') ?? 40) : 40;
            Section::updateOrCreate(['name' => trim($s['name']), 'school_year_id' => $year->id, 'grade_level_id' => $s['grade_level_id']],
                ['adviser_id' => ($s['adviser_id'] ?? null) ?: null, 'room' => $room ?: null, 'capacity' => $cap]);
            $n++;
        }

        return "Saved {$n} section(s). Assign subject teachers in Classes & sections.";
    }

    /** Payments part: how payments are confirmed (Superadmin only), then each gateway's on/off and keys. Channels save through their own forms. */
    private function savePayments(Request $r): string
    {
        if ($r->has('payment_confirmation')) {
            OnlinePaymentController::applyConfirmation($r);
        }
        $messages = [];
        if (PaymentConfirmation::instant()) {
            foreach (['paymongo' => PayMongoController::class, 'paypal' => PayPalController::class] as $key => $controller) {
                $input = $r->input($key);
                if (! is_array($input) || ! isset($input['mode'])) {
                    continue;
                }
                try {
                    $msg = $controller::apply($input);
                } catch (ValidationException $e) {
                    throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($v, $k) => [$key.'.'.$k => $v])->all());
                }
                if (str_starts_with($msg, '!')) {
                    throw ValidationException::withMessages([$key.'.mode' => substr($msg, 1)]);
                }
                $messages[] = $msg;
            }
        }

        return $messages ? implode(' ', $messages) : __('gateways.confirmation_saved');
    }

    private function saveFees(Request $r): string
    {
        $d = $r->validate([
            'school_type' => 'nullable|in:public,private,tertiary',
            'tuition_mode' => 'required_if:school_type,private|in:same,per_level',
            'tuition_all' => 'nullable|numeric|min:0|max:10000000',
            'tuition' => 'array', 'tuition.*' => 'nullable|numeric|min:0|max:10000000',
        ]);
        $d['school_type'] ??= (string) (Setting::get('school_type') ?: 'private');
        Tuition::save($d['school_type'], $d['tuition_mode'] ?? 'per_level', isset($d['tuition_all']) ? (float) $d['tuition_all'] : null, $d['tuition'] ?? []);

        return $d['school_type'] === 'public' ? 'Public school: no tuition.' : 'Tuition saved.';
    }

    /** Creates logins with one-time temporary passwords; the passwords are shown once on the next screen. */
    private function createAccounts($people, bool $mustChange = true): string
    {
        $created = [];
        foreach ($people as $p) {
            $password = Str::password(10, symbols: false);
            User::create(['name' => trim($p['name']), 'email' => $p['email'], 'role' => $p['role'], 'password' => $password, 'must_change_password' => $mustChange]);
            $created[] = ['name' => trim($p['name']), 'email' => $p['email'], 'role' => Role::label($p['role']), 'password' => $password];
        }
        if ($created) {
            session()->put('wizard_accounts', $created); // shown until the admin continues
        }

        return $created ? 'Created '.count($created).' account(s). Write the temporary passwords down now.' : 'No new accounts – moving on.';
    }

    /** New temporary password for someone added during setup (e.g. the password was not written down). */
    public function resetPassword(User $user)
    {
        abort_if($user->isAdmin() || in_array($user->role, [Role::STUDENT, Role::PARENT], true), 403);
        $password = Str::password(10, symbols: false);
        $user->forceFill(['password' => $password, 'must_change_password' => true])->save();
        session()->put('wizard_accounts', [['name' => $user->name, 'email' => $user->email, 'role' => Role::label($user->role), 'password' => $password]]);

        return redirect()->route('setup.wizard', 'staff')->with('wizard_ok', 'New temporary password made for '.$user->name.'.');
    }
}
