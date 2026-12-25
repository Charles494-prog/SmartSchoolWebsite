@php $tileGroups = \App\Support\Nav::groupedTiles($u); @endphp
<x-layouts.app title="Home">
    {{-- Greeting --}}
    <div class="mb-8 flex flex-wrap items-end justify-between gap-4 border-b border-slate-200 pb-6 dark:border-white/10">
        <div>
            <p class="text-sm text-slate-500">{{ now()->format('l, M j, Y') }} · S.Y. {{ $sy?->name ?? 'not set yet' }}</p>
            <h1 class="mt-1 font-display text-2xl font-bold text-slate-900 sm:text-3xl">{{ __('home.greeting_'.(now()->hour < 12 ? 'morning' : (now()->hour < 18 ? 'afternoon' : 'evening')), ['name' => explode(' ', $u->name)[0]]) }}</h1>
            <p class="mt-1 text-sm text-slate-600">{{ __('home.signed_in_as', ['role' => $u->roleLabel()]) }}</p>
        </div>
    </div>

    @if($u->isAdmin() && ($resumeStep = \App\Http\Controllers\SetupWizardController::resumeStep()))
        <div class="mb-6 flex flex-wrap items-center gap-3 rounded-xl border border-brand-200 bg-brand-50 px-4 py-3 dark:border-brand-500/30 dark:bg-brand-500/10" data-testid="resume-setup">
            <x-icon name="sparkles" class="h-5 w-5 shrink-0 text-brand-700 dark:text-brand-100" />
            <div class="min-w-0 flex-1">
                <p class="text-sm font-semibold text-slate-900 dark:text-white">{{ __('home.resume_setup') }}</p>
                <p class="text-sm text-slate-600 dark:text-slate-300">{{ __('home.resume_setup_body') }}</p>
            </div>
            <a href="{{ route('setup.wizard', $resumeStep) }}" class="btn btn-primary min-h-11">{{ __('home.resume_setup') }}</a>
        </div>
    @endif

    @if($u->isAdmin() && \App\Support\School::allows('mobile_app') && ! $u->pref('phone_card_hidden'))
        <section class="card mb-8 flex flex-wrap items-center gap-4" aria-labelledby="phone-card-h" data-testid="phone-card">
            <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-700 dark:bg-white/10 dark:text-white"><x-icon name="qr" class="h-6 w-6" /></span>
            <div class="min-w-52 flex-1">
                <h2 id="phone-card-h" class="h2">{{ __('mobile.card_title') }}</h2>
                <p class="muted">{{ __('mobile.card_text') }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('mobile.invites.index') }}" class="btn btn-primary min-h-11">{{ __('mobile.card_button') }}</a>
                <form method="post" action="{{ route('mobile.card.hide') }}">@csrf<button class="btn min-h-11" aria-label="{{ __('mobile.card_hide') }}: {{ __('mobile.card_title') }}">{{ __('mobile.card_hide') }}</button></form>
            </div>
        </section>
    @endif

    @include('partials.onboarding')

    {{-- Setup checklist (admins, until done) --}}
    @isset($steps)
        @php $done = collect($steps)->where(1, true)->count(); @endphp
        @if($done < count($steps) && ! \App\Support\School::isSetUp())
            <div class="card mb-8" x-data="{ open: false }">
                <div class="flex flex-wrap items-center gap-4">
                                        <div class="flex-1">
                        <h2 class="h2">{{ __('home.setup_school') }}</h2>
                        <p class="muted">{{ $done }} of {{ count($steps) }} steps done – follow them in order.</p>
                    </div>
                    <a href="{{ route('setup.wizard') }}" class="btn btn-primary btn-sm">{{ __('home.continue_setup') }}</a>
                    <button @click="open=!open" class="btn btn-sm" x-text="open ? 'Hide' : 'Show steps'"></button>
                </div>
                <div class="mt-4 h-2 overflow-hidden rounded-full bg-slate-100"><div class="h-2 rounded-full bg-brand-600" style="width: {{ $done / count($steps) * 100 }}%"></div></div>
                <ol x-show="open" class="mt-5 grid gap-2 sm:grid-cols-2">
                    @foreach($steps as $i => [$label, $ok, $url])
                        <li>
                            <a href="{{ $url }}" class="flex items-center gap-3 rounded-xl p-3 ring-1 transition {{ $ok ? 'ring-slate-100 text-slate-400' : 'ring-slate-200 hover:bg-brand-50 hover:ring-brand-200' }}">
                                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-xs font-bold {{ $ok ? 'bg-emerald-500 text-white' : 'bg-brand-50 text-brand-700' }}">@if($ok)<x-icon name="check" class="h-4 w-4" />@else{{ $i + 1 }}@endif</span>
                                <span class="flex-1 text-sm font-medium {{ $ok ? 'line-through' : 'text-slate-800' }}">{{ $label }}</span>
                                @unless($ok)<x-icon name="chevron" class="h-4 w-4 text-slate-400" />@endunless
                            </a>
                        </li>
                    @endforeach
                </ol>
            </div>
        @endif
    @endisset

    {{-- Numbers at a glance: one ledger strip, label over figure, no decoration --}}
    @isset($enrolledCount)
        @php
            $figures = array_values(array_filter([
                ['Students enrolled', number_format($enrolledCount), route('students.index'), null],
                $u->hasRole('admin', 'registrar') ? ['Applications to review', $pendingApps, route('applications.index'), $pendingApps ? 'attention' : null] : null,
                ['Present today', ($today['present'] ?? 0) + ($today['late'] ?? 0), $u->hasRole('admin', 'registrar', 'teacher') ? route('attendance.report') : null, ($today['late'] ?? 0).' late · '.($today['absent'] ?? 0).' absent'],
                $u->hasRole('admin', 'cashier') ? ['Fees collected', $rate.'%', route('finance.index'), 'of this year\'s billing'] : null,
            ]));
        @endphp
        <dl class="mb-10 grid overflow-hidden rounded-lg border border-slate-200 bg-white sm:grid-cols-2 {{ [1 => 'xl:grid-cols-1', 2 => 'xl:grid-cols-2', 3 => 'xl:grid-cols-3', 4 => 'xl:grid-cols-4'][count($figures)] }} dark:border-white/10">
            @foreach($figures as $i => [$label, $value, $href, $note])
                <{{ $href ? 'a' : 'div' }} @if($href) href="{{ $href }}" @endif class="group block border-slate-200 px-5 py-4 dark:border-white/10 {{ $href ? 'transition-colors hover:bg-slate-50 dark:hover:bg-white/5' : '' }} {{ $i ? 'border-t sm:border-t-0 sm:border-l' : '' }} {{ $i === 2 ? 'sm:border-l-0 sm:border-t xl:border-t-0 xl:border-l' : '' }}">
                    <dt class="text-sm text-slate-600">{{ $label }}</dt>
                    <dd class="mt-1 flex items-baseline gap-2">
                        <span class="font-display text-3xl font-bold tabular-nums text-slate-900">{{ $value }}</span>
                        @if($note === 'attention')<span class="rounded-sm bg-amber-100 px-1.5 py-0.5 text-xs font-semibold text-amber-900">Waiting</span>@elseif($note)<span class="text-xs text-slate-500">{{ $note }}</span>@endif
                    </dd>
                </{{ $href ? 'a' : 'div' }}>
            @endforeach
        </dl>
    @endisset

    @isset($classes)
        @if(($formsDue ?? collect())->isNotEmpty())
            <div class="card mb-4">
                <h2 class="h2 mb-3">Forms due</h2>
                <ul class="divide-y divide-slate-100 dark:divide-white/5">
                    @foreach($formsDue as $row)
                        <li><a href="{{ route('forms.index', $row['section']) }}" class="flex min-h-11 items-center justify-between gap-3 py-2 text-sm hover:text-brand-600"><span class="min-w-0 truncate"><b>{{ $row['label'] }}</b> <span class="text-slate-500">· {{ $row['section']->label() }}</span></span><x-icon name="chevron" class="h-4 w-4 text-slate-300" /></a></li>
                    @endforeach
                </ul>
            </div>
        @endif
        @if($toCheck->isNotEmpty())
            <div class="card mb-4">
                <h2 class="h2 mb-3">{{ __('home.classwork_check') }}</h2>
                <ul class="divide-y divide-slate-100 dark:divide-white/5">
                    @foreach($toCheck as $row)
                        <li><a href="{{ route('assignments.class', $row['class']) }}" class="flex min-h-11 items-center justify-between gap-3 py-2 text-sm hover:text-brand-600"><span class="min-w-0 truncate"><b>{{ $row['class']->subject->name }}</b> <span class="text-slate-500">· {{ $row['class']->section->label() }}</span></span><span class="rounded-sm bg-slate-100 px-2 py-0.5 text-xs font-semibold tabular-nums text-slate-700 dark:bg-white/10 dark:text-slate-200">{{ $row['count'] }} to check</span></a></li>
                    @endforeach
                </ul>
            </div>
        @endif
        <div class="mb-8 grid gap-4 lg:grid-cols-3">
            <div class="card">
                <div class="mb-4"><h2 class="h2">{{ __('home.today_classes') }}</h2></div>
                <div class="space-y-2">
                    @forelse($todaySlots as $s)
                        <div class="flex items-center gap-3 rounded-xl bg-slate-50 p-3"><div class="w-20 shrink-0 text-sm font-semibold text-brand-600 dark:text-brand-200">{{ ampm($s->starts_at) }}</div><div class="min-w-0"><div class="truncate text-sm font-semibold">{{ $s->classSubject->subject->name }}</div><div class="truncate text-xs text-slate-500">{{ $s->classSubject->section->label() }} {{ $s->room ? '· '.$s->room : '' }}</div></div></div>
                    @empty <p class="muted">{{ __('home.no_classes_today') }}</p> @endforelse
                </div>
            </div>
            <div class="card">
                <div class="mb-4"><h2 class="h2">{{ __('home.my_classes') }}</h2></div>
                <div class="space-y-1">
                    @forelse($classes as $c)
                        <a href="{{ route('gradebook.show', $c) }}" class="flex items-center justify-between rounded-xl p-2.5 text-sm hover:bg-slate-50"><span><b>{{ $c->subject->name }}</b> <span class="text-slate-500">· {{ $c->section->label() }}</span></span><x-icon name="chevron" class="h-4 w-4 text-slate-300" /></a>
                    @empty <p class="muted">No classes assigned yet. The registrar assigns them.</p> @endforelse
                </div>
            </div>
            <div class="card">
                <div class="mb-4"><h2 class="h2">{{ $advisory->count() > 1 ? 'My advisory classes' : 'My advisory class' }}</h2></div>
                <div class="divide-y divide-slate-100 dark:divide-white/5">
                    @forelse($advisory as $s)
                        <div class="flex items-center gap-3 py-3 first:pt-0 last:pb-0">
                            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-xs font-bold text-slate-600 dark:bg-white/10 dark:text-slate-200">{{ preg_replace('/\D/', '', $s->gradeLevel->name) ?: 'K' }}</div>
                            <a href="{{ route('attendance.sheet', ['section_id' => $s->id]) }}" class="min-w-0 flex-1">
                                <div class="truncate text-sm font-semibold text-slate-900 hover:text-brand-600">{{ $s->label() }}</div>
                                <div class="text-xs text-slate-500">{{ $s->enrollments_count }} {{ \Illuminate\Support\Str::plural('student', $s->enrollments_count) }}{{ $s->room ? ' · '.$s->room : '' }}</div>
                            </a>
                            <a href="{{ route('attendance.sheet', ['section_id' => $s->id]) }}" class="rounded-lg p-2 text-slate-400 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-white/10" title="Take attendance"><x-icon name="check-square" class="h-[18px] w-[18px]" /></a>
                        </div>
                    @empty
                        <p class="muted">You are not an adviser this school year.</p>
                    @endforelse
                </div>
            </div>
        </div>
    @endisset


    @isset($academic)
        <section class="mb-10" aria-labelledby="academic-h">
            <h2 id="academic-h" class="mb-4 font-display text-xl font-bold text-slate-900">{{ __('home.academic_overview') }}</h2>
            <div class="mb-4 grid gap-4 sm:grid-cols-3">
                <a href="{{ route('approvals.index') }}" class="card block hover:bg-slate-50 dark:hover:bg-white/5"><p class="text-sm text-slate-600">Grade sheets to approve</p><p class="mt-1 font-display text-3xl font-bold tabular-nums text-slate-900">{{ $academic['approvalsPending'] }}</p></a>
                <div class="card"><p class="text-sm text-slate-600">Students with a failing grade</p><p class="mt-1 font-display text-3xl font-bold tabular-nums text-slate-900">{{ $academic['failingCount'] }}</p></div>
                <div class="card"><p class="text-sm text-slate-600">Present today</p><p class="mt-1 font-display text-3xl font-bold tabular-nums text-slate-900">{{ ($academic['today']['present'] ?? 0) + ($academic['today']['late'] ?? 0) }}</p></div>
            </div>
            <div class="grid gap-4 lg:grid-cols-3">
                <div class="card"><h3 class="h2 mb-4">Attendance rate this month</h3><x-chart.bar :items="$academic['attendanceByLevel']" title="Daily attendance rate this month by grade level" suffix="%" :max="100" empty="No attendance taken this month." /></div>
                <div class="card"><h3 class="h2 mb-4">Failing students per grade level</h3><x-chart.bar :items="$academic['failingByLevel']" title="Students with a failing grade by grade level" empty="Nobody is failing right now." /></div>
                @php $failingList = $academic['failing']; @endphp
            <div class="card">
                <h2 class="h2 mb-4">{{ __('home.failing') }}</h2>
                <div class="space-y-2">
                    @forelse($failingList as $f)
                        <a href="{{ route('students.show', $f['student']) }}" class="flex min-h-11 items-center gap-3 rounded-xl p-2 hover:bg-slate-50 dark:hover:bg-white/5">
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-rose-50 text-sm font-bold text-rose-700 dark:bg-rose-500/15 dark:text-rose-300">{{ $f['grade'] }}</span>
                            <span class="min-w-0"><span class="block truncate text-sm font-semibold">{{ $f['student']->full_name }}</span><span class="block truncate text-xs text-slate-500">{{ $f['subject'] }} · {{ \App\Support\School::term($f['term'], \App\Support\School::periods()) }} · {{ $f['section'] }}</span></span>
                        </a>
                    @empty <p class="muted">{{ __('home.nobody_failing') }}</p> @endforelse
                </div>
            </div>
            </div>
        </section>
    @endisset

    @isset($enrolledCount)
        <div class="grid gap-4 lg:grid-cols-3">
            <div class="card">
                <h2 class="h2 mb-4">{{ __('home.students_per_level') }}</h2>
                <x-chart.bar :items="$byLevel" title="Enrolled students per grade level" empty="No enrollments yet." />
            </div>
            <div class="card">
                <h2 class="h2 mb-4">{{ __('home.enrollment_per_year') }}</h2>
                <x-chart.line :items="$trend" title="Enrollments per school year" />
                @if($u->hasRole('admin', 'cashier'))
                    <h2 class="h2 mt-6 mb-3">{{ __('home.fees_collected') }}</h2>
                    <x-chart.donut :value="$rate" title="Share of this year's billing collected" :caption="\App\Services\Billing::peso($collected).' of '.\App\Services\Billing::peso($billed)" />
                @endif
            </div>
            @unless(isset($academic))
                @php $failingList = $failing; @endphp
            <div class="card">
                <h2 class="h2 mb-4">{{ __('home.failing') }}</h2>
                <div class="space-y-2">
                    @forelse($failingList as $f)
                        <a href="{{ route('students.show', $f['student']) }}" class="flex min-h-11 items-center gap-3 rounded-xl p-2 hover:bg-slate-50 dark:hover:bg-white/5">
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-rose-50 text-sm font-bold text-rose-700 dark:bg-rose-500/15 dark:text-rose-300">{{ $f['grade'] }}</span>
                            <span class="min-w-0"><span class="block truncate text-sm font-semibold">{{ $f['student']->full_name }}</span><span class="block truncate text-xs text-slate-500">{{ $f['subject'] }} · {{ \App\Support\School::term($f['term'], \App\Support\School::periods()) }} · {{ $f['section'] }}</span></span>
                        </a>
                    @empty <p class="muted">{{ __('home.nobody_failing') }}</p> @endforelse
                </div>
            </div>
            @endunless
        </div>
    @endisset
    {{-- Every tool this account can open: a compact directory, not a wall of tiles --}}
    <section class="mt-10 border-t border-slate-200 pt-8 dark:border-white/10" x-data="{ q: '', match(text) { const t = this.q.trim().toLowerCase(); return !t || text.includes(t) } }" aria-labelledby="todo-h">
        <div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <h2 id="todo-h" class="font-display text-xl font-bold text-slate-900">{{ __('home.all_tools') }}</h2>
            <label class="relative block w-full sm:w-72">
                <span class="sr-only">{{ __('home.find_tool') }}</span>
                <x-icon name="search" class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input type="search" x-model="q" x-on:keydown.escape="q = ''" class="input min-h-11 pl-9" placeholder="{{ __('home.find_tool') }}" autocomplete="off">
            </label>
        </div>
        <div class="columns-1 gap-10 sm:columns-2 xl:columns-3">
            @foreach($tileGroups as $group => $items)
                @php $groupText = collect($items)->map(fn ($i) => mb_strtolower($i['label'].' '.$i['desc'].' '.$group))->implode(' | '); @endphp
                <div class="mb-7 break-inside-avoid" x-show="match(@js($groupText))">
                    <h3 class="mb-1 text-sm font-semibold text-slate-900">{{ $group }}</h3>
                    <ul class="divide-y divide-slate-200/70 dark:divide-white/5">
                        @foreach($items as $t)
                            <li x-show="match(@js(mb_strtolower($t['label'].' '.$t['desc'].' '.$group)))">
                                <a href="{{ $t['url'] }}" class="group flex min-h-11 items-center gap-3 py-2 text-sm">
                                    <span class="min-w-0 flex-1"><span class="block font-medium text-slate-800 group-hover:text-brand-600 group-hover:underline dark:group-hover:text-chalk-yellow">{{ $t['label'] }}</span><span class="block truncate text-xs text-slate-500">{{ $t['desc'] }}</span></span>
                                    @if(! empty($t['badge']))<span class="rounded-sm bg-redpen px-1.5 py-0.5 text-xs font-bold text-white tabular-nums">{{ $t['badge'] > 99 ? '99+' : $t['badge'] }}</span>@endif
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </div>
        <p x-cloak x-show="q && !@js(collect($tileGroups)->flatMap(fn ($items, $g) => collect($items)->map(fn ($i) => mb_strtolower($i['label'].' '.$i['desc'].' '.$g)))->values()).some(t => match(t))" class="py-8 text-center text-sm text-slate-500">No tool matches “<span x-text="q"></span>”.</p>
    </section>
</x-layouts.app>
