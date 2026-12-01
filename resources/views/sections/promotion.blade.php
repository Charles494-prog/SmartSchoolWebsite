<x-layouts.app title="Promotion">
    <x-page-header title="Move up a grade" subtitle="End-of-year promotion, one step at a time. Nothing changes until the last step." :back="route('students.hub')" back-label="Students hub" />

    @php $steps = [1 => 'School years', 2 => 'Check results', 3 => 'Sections', 4 => 'Confirm']; @endphp
    <div class="max-w-3xl" x-data="{ step: {{ $ready ? 2 : 1 }} }">
        <ol class="mb-6 grid grid-cols-4 gap-2" aria-label="Steps">
            @foreach($steps as $n => $label)
                <li class="min-w-0">
                    <div class="h-1.5 rounded-full" :class="step >= {{ $n }} ? 'bg-brand-600' : 'bg-slate-200 dark:bg-slate-700'"></div>
                    <div class="mt-1.5 truncate text-xs font-medium" :class="step === {{ $n }} ? 'text-slate-900 dark:text-slate-100' : 'text-slate-500'" :aria-current="step === {{ $n }} ? 'step' : null">{{ $n }}. {{ $label }}</div>
                </li>
            @endforeach
        </ol>

        {{-- Step 1: years (GET, so the preview can be computed on the server) --}}
        <form method="get" action="{{ route('promotion.index') }}" class="card" x-show="step === 1" @if($ready) x-cloak @endif>
            <h2 class="h2">Which school years?</h2>
            <p class="muted mt-1">Students still enrolled in the old year move to the new one. General average ≥ {{ $passing }} (or the grade level's own passing mark) → next grade; below → same grade; passed the last grade → graduated.</p>
            <ol class="mt-3 list-decimal pl-5 text-sm text-slate-600 dark:text-slate-400">
                <li>Make sure all grades are approved (Grade approvals).</li>
                <li>Create the new school year first (School setup → School years).</li>
            </ol>
            <div class="mt-4 grid gap-3 sm:grid-cols-2">
                <x-field name="from" label="From school year" type="select" :options="$years->pluck('name', 'id')" :value="$from?->id ?? $years->get(1)?->id" required />
                <x-field name="to" label="To school year" type="select" :options="$years->pluck('name', 'id')" :value="$to?->id ?? $years->first()?->id" required />
            </div>
            @if(request()->filled('from') && ! $ready)<x-alert type="error" class="mt-3">Pick two different school years.</x-alert>@endif
            <div class="mt-4"><button class="btn btn-primary min-h-11">Check results <x-icon name="chevron" class="h-4 w-4" /></button></div>
        </form>

        @if($ready)
            <form method="post" action="{{ route('promotion.run') }}">
                @csrf
                <input type="hidden" name="from_year_id" value="{{ $from->id }}">
                <input type="hidden" name="to_year_id" value="{{ $to->id }}">

                {{-- Step 2: preview --}}
                <section class="card" x-show="step === 2">
                    <h2 class="h2">What will happen: {{ $from->name }} → {{ $to->name }}</h2>
                    @if($preview['total'] === 0)
                        <x-empty icon="users" title="Nobody to promote" text="No student is still enrolled in {{ $from->name }}. It may already be done." />
                    @else
                        <div class="mt-3 overflow-x-auto">
                            <table class="table">
                                <thead><tr><th>Grade</th><th class="text-right">Move up</th><th class="text-right">Stay</th><th class="text-right">Graduate</th></tr></thead>
                                <tbody>
                                @foreach($preview['grades'] as $g)
                                    <tr><td>{{ $g['name'] }}</td><td class="text-right tabular-nums">{{ $g['promoted'] }}</td><td class="text-right tabular-nums">{{ $g['retained'] }}</td><td class="text-right tabular-nums">{{ $g['graduated'] }}</td></tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                        @if($preview['missing'])
                            <x-alert type="warning" class="mt-4">{{ count($preview['missing']) }} student(s) have no general average yet and would <b>stay in the same grade</b>. Check their grades first if that is wrong.</x-alert>
                            <details class="mt-2 text-sm"><summary class="min-h-11 cursor-pointer py-2 font-medium">Show them</summary>
                                <ul class="mt-1 space-y-1">@foreach($preview['missing'] as $m)<li>{{ $m['name'] }} <span class="text-slate-500">· {{ $m['grade'] }}{{ $m['section'] ? ' – '.$m['section'] : '' }}</span></li>@endforeach</ul>
                            </details>
                        @endif
                    @endif
                    <div class="mt-4 flex flex-wrap gap-2">
                        <button type="button" class="btn btn-ghost min-h-11" x-on:click="step = 1">Back</button>
                        @if($preview['total'] > 0)<button type="button" class="btn btn-primary min-h-11" x-on:click="step = 3">Next</button>@endif
                    </div>
                </section>

                {{-- Step 3: sectioning --}}
                <fieldset class="card" x-show="step === 3" x-cloak>
                    <legend class="sr-only">Then put students into sections</legend>
                    <h2 class="h2">Then put students into sections</h2>
                    <div class="mt-3 grid gap-2 sm:grid-cols-3">
                        @foreach(['random' => ['Automatically', 'Balanced by seats, boys/girls and grades. Undoable.'], 'choice' => ['Students choose', $choiceAllowed ? '7 days to pick online, the rest placed automatically.' : 'Needs online mode.'], 'none' => ['Later, by hand', 'Use Assign sections afterwards.']] as $k => [$t, $d])
                            <label class="flex min-h-11 cursor-pointer gap-2 rounded-xl border border-slate-200 p-3 text-sm dark:border-slate-700"><input type="radio" name="sectioning" value="{{ $k }}" class="mt-0.5 h-4 w-4 accent-brand-600" @checked($k === 'random') @disabled($k === 'choice' && ! $choiceAllowed)>
                                <span><b class="block">{{ $t }}</b><span class="text-slate-600 dark:text-slate-400">{{ $d }}</span></span></label>
                        @endforeach
                    </div>
                    @php $noSections = collect($preview['grades'])->keys()->reject(fn ($id) => in_array($id, $sectionsReady))->count(); @endphp
                    @if($noSections)
                        <p class="mt-3 text-sm text-slate-600 dark:text-slate-400">Some grades have no sections in {{ $to->name }} yet; their students wait without a section. <a class="link" href="{{ route('allocation.index') }}">Create sections</a>.</p>
                    @endif
                    <div class="mt-4 flex flex-wrap gap-2">
                        <button type="button" class="btn btn-ghost min-h-11" x-on:click="step = 2">Back</button>
                        <button type="button" class="btn btn-primary min-h-11" x-on:click="step = 4">Next</button>
                    </div>
                </fieldset>

                {{-- Step 4: confirm --}}
                <section class="card" x-show="step === 4" x-cloak>
                    <h2 class="h2">Confirm</h2>
                    <p class="muted mt-1">{{ $preview['total'] }} student(s) in {{ $from->name }} will be moved to {{ $to->name }}. Sectioning can be undone in Assign sections; the promotion itself cannot.</p>
                    <x-field name="confirm" label="I checked the results and want to run promotion" type="checkbox" :value="false" class="mt-3" />
                    <div class="mt-4 flex flex-wrap gap-2">
                        <button type="button" class="btn btn-ghost min-h-11" x-on:click="step = 3">Back</button>
                        <button class="btn btn-primary min-h-11" data-confirm="Run promotion for {{ $preview['total'] }} student(s)? This cannot be undone." data-confirm-verb="Run promotion" data-confirm-tone="danger">Run promotion</button>
                    </div>
                </section>
            </form>
        @endif
    </div>
</x-layouts.app>
