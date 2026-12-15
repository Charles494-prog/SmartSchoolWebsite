{{-- Final wizard screen: one line per step with what was chosen and an Edit link. --}}
@php
    $S = fn ($k) => \App\Models\Setting::get($k);
    $sy = \App\Models\SchoolYear::current();
    $blocked = \App\Support\SchoolProfile::blockedForms();
    $rows = [
        'connect' => \App\Support\School::MODES[\App\Support\School::mode()][0],
        'country' => (\App\Support\CountryPack::all()[\App\Support\CountryPack::current()]['name'] ?? '').' · student numbers like '.\App\Support\IdPattern::render((string) ($S('student_no_pattern') ?: '{YEAR}-{SEQ:5}'), 41, now()->format('Y'), ['level' => '7', 'campus' => 'MAIN']),
        'type' => collect(\App\Support\School::divisions())->map(fn ($d) => \App\Support\School::SECTORS[\App\Support\School::sector($d)].' '.strtolower(explode(' (', \App\Support\School::DIVISIONS[$d][0])[0]))->implode(' and '),
        'modules' => count(\App\Support\School::modules()).' of '.count(\App\Support\School::MODULES).' modules on',
        'school' => ($S('school_name') ?: 'Not named yet').' · profile '.\App\Support\SchoolProfile::completeness().'% complete',
        'year' => $sy ? $sy->name.', classes from '.$sy->starts_on?->format('M j, Y') : null,
        'levels' => \App\Models\GradeLevel::count().' grade levels',
        'rooms' => \App\Models\Room::count().' rooms',
        'staff' => \App\Models\User::whereNotIn('role', ['student', 'parent'])->count().' staff accounts',
        'sections' => $sy ? \App\Models\Section::where('school_year_id', $sy->id)->count().' sections' : null,
        'access' => ($S('student_lan_only') === '1' ? 'Students sign in on the school network only' : 'Students can sign in anywhere E-Skwela is reachable').($S('google_signin') === '1' ? ' · Google sign-in on' : ''),
        'data' => 'Backups kept '.($S('backup_keep_days')).' days · messages '.round(((int) $S('message_retention_days')) / 30).' months',
        'roles' => implode(' > ', array_slice(\App\Support\Hierarchy::levels(), 1, 2)).' · '.\App\Models\Department::whereNotNull('head_id')->count().' department heads',
    ];
    $steps = \App\Http\Controllers\SetupWizardController::steps();
@endphp
@php
    $todo = array_values(array_diff($parts ?? [], $doneSteps ?? [], ['review', 'done']));
@endphp
<section class="rounded-xl border p-4 {{ $todo ? 'border-amber-200 bg-amber-50 dark:border-amber-500/30 dark:bg-amber-500/10' : 'border-emerald-200 bg-emerald-50 dark:border-emerald-500/30 dark:bg-emerald-500/10' }}" data-testid="review-todo" aria-labelledby="review-todo-title">
    @if($todo)
        <h2 id="review-todo-title" class="text-sm font-semibold text-amber-900 dark:text-amber-100">{{ __('wizard.rail.review_title') }} ({{ count($todo) }})</h2>
        <p class="mt-0.5 text-sm text-amber-900 dark:text-amber-200">{{ __('wizard.rail.review_help') }}</p>
        <ul class="mt-2 flex flex-wrap gap-2">
            @foreach($todo as $k)
                <li><a href="{{ route('setup.wizard', $k) }}" class="btn btn-sm min-h-11">{{ array_search($k, $parts, true) + 1 }}. {{ $steps[$k][0] }}</a></li>
            @endforeach
        </ul>
    @else
        <h2 id="review-todo-title" class="text-sm font-semibold text-emerald-900 dark:text-emerald-100">{{ __('wizard.rail.review_none') }}</h2>
    @endif
</section>
<ul class="divide-y divide-slate-100 rounded-xl border border-slate-200 dark:divide-white/10 dark:border-white/10">
    @foreach($rows as $k => $summary)
        @continue(! isset($steps[$k]))
        <li class="flex items-center gap-3 px-4 py-3">
            <span class="min-w-0 flex-1">
                <span class="block text-sm font-semibold text-slate-900">{{ $steps[$k][0] }}</span>
                <span class="block text-sm {{ $summary ? 'text-slate-600' : 'text-amber-800' }}">{{ $summary ?: 'Not set up yet' }}</span>
            </span>
            <a href="{{ route('setup.wizard', $k) }}" class="btn btn-sm min-h-11 shrink-0" aria-label="Edit {{ $steps[$k][0] }}">Edit</a>
        </li>
    @endforeach
</ul>
@if($blocked)
    <p class="rounded-xl bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-500/10 dark:text-amber-200">{{ collect($blocked)->flatten(1)->count() }} official form(s) still need school profile details. <a class="link" href="{{ route('setup.wizard', 'school') }}">Fill them in</a></p>
@endif
<p class="text-xs text-slate-500">Class schedules (session templates and breaks) are set in <a class="link" href="{{ route('crud.index', 'session-templates') }}">Session templates</a>.</p>
