<x-layouts.app :title="'Forms · '.$section->label()">
    <x-page-header :title="'Official forms'" :subtitle="$section->label().' · S.Y. '.$section->schoolYear?->name"
        :back="$back ? route(\App\Support\School::allows('classwork') ? 'assignments.class' : 'gradebook.show', $back) : route('dashboard')" :backLabel="$back ? 'Back to class' : 'Home'" />

    @if(! $adviser)
        <x-empty icon="file" title="Only the adviser makes these forms"
            :text="'Section forms (SF1, SF2, SF3, SF5, SF8, SF9) are made by its adviser'.($section->adviser ? ' ('.$section->adviser->name.')' : '').'. You can export the E-Class Record of your own class below.'" />
    @else
        <div class="mb-4 flex flex-wrap gap-2">
            <a href="{{ route('forms.core-values', $section) }}" class="btn min-h-11">Core values ratings</a>
            <a href="{{ route('forms.measurements', $section) }}" class="btn min-h-11">Height and weight</a>
        </div>
        <div class="grid gap-4 md:grid-cols-3">
            @foreach($definitions as $d)
                <form method="post" action="{{ route('forms.generate', $section) }}" class="card flex flex-col gap-3" x-data="{ busy: false }" x-on:submit="busy = true">
                    @csrf
                    <input type="hidden" name="form" value="{{ $d->code }}">
                    <div>
                        <h2 class="h2">{{ $d->name }}</h2>
                        <p class="muted text-sm">{{ ['month' => 'One per month', 'term' => 'Each grading period', 'year' => 'Once a year', 'checkpoint' => 'Start and end of the year'][$d->period_type] ?? '' }} · {{ strtoupper($d->format) }}</p>
                    </div>
                    <label class="text-sm font-medium" for="period-{{ $d->code }}">Period</label>
                    <select id="period-{{ $d->code }}" name="period" class="input min-h-11">
                        @foreach($periods[$d->code] as $value => $label)
                            <option value="{{ $value }}" @selected($loop->last && $d->period_type === 'month')>{{ $label }}</option>
                        @endforeach
                    </select>
                    <button class="btn btn-primary mt-auto min-h-11" x-bind:disabled="busy">
                        <span x-show="! busy">Generate</span><span x-show="busy" x-cloak>Filling the form…</span>
                    </button>
                </form>
            @endforeach
        </div>
        @error('period')<p class="mt-2 text-sm text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
        @error('form')<p class="mt-2 text-sm text-red-700 dark:text-red-300">{{ $message }}</p>@enderror

        <div class="card mt-6">
            <h2 class="h2 mb-3">Made so far</h2>
            @if($generated->isEmpty())
                <p class="muted">No forms yet. Pick a form above and press Generate – it is filled from your attendance, grades and student records.</p>
            @else
                <ul class="divide-y divide-slate-100 dark:divide-white/5">
                    @foreach($generated as $g)
                        <li class="flex flex-wrap items-center gap-3 py-3">
                            <div class="min-w-0 flex-1">
                                <div class="font-semibold">{{ $g->definition->name }} <span class="font-normal text-slate-500">· {{ $g->periodLabel() }}</span></div>
                                <div class="text-xs text-slate-500">Made {{ $g->created_at->format('M j, Y') }} {{ ampm($g->created_at->format('H:i')) }} by {{ $g->generator?->name ?? '—' }}</div>
                                @if($g->review_comment)
                                    <div class="mt-1 text-sm"><span class="font-semibold">School head:</span> {{ $g->review_comment }}</div>
                                @endif
                            </div>
                            <span class="rounded-sm bg-slate-100 px-2 py-0.5 text-xs font-semibold text-slate-700 dark:bg-white/10 dark:text-slate-200">{{ \App\Models\GeneratedForm::STATUSES[$g->status] ?? $g->status }}{{ $g->locked_at ? ' · Locked' : '' }}</span>
                            @if($g->extension() === 'pdf')
                                <a href="{{ route('forms.download', [$g, 'preview' => 1]) }}" target="_blank" rel="noopener" class="btn min-h-11">Preview</a>
                            @endif
                            <a href="{{ route('forms.download', $g) }}" class="btn min-h-11"><x-icon name="download" class="h-4 w-4" /> Download</a>
                            @if(in_array($g->status, ['draft', 'returned'], true))
                                <form method="post" action="{{ route('forms.submit', $g) }}">@csrf<button class="btn btn-primary min-h-11">Submit</button></form>
                            @endif
                        </li>
                    @endforeach
                </ul>
                <div class="mt-3">{{ $generated->links() }}</div>
            @endif
        </div>
    @endif

    @if($classes->isNotEmpty() && $classDefinitions->isNotEmpty())
        <div class="card mt-6">
            <h2 class="h2">E-Class Record</h2>
            <p class="muted mb-3 text-sm">Your class record for a grading period, exported from the gradebook as an Excel file. Nothing to type.</p>
            @foreach($classDefinitions as $d)
                <form method="post" action="{{ route('forms.generate-class', $classes->first()) }}" class="grid gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end" x-data="{ busy: false, cls: '{{ route('forms.generate-class', $classes->first()) }}' }" x-bind:action="cls" x-on:submit="busy = true">
                    @csrf
                    <input type="hidden" name="form" value="{{ $d->code }}">
                    <div>
                        <label class="text-sm font-medium" for="ecr-class">Class</label>
                        <select id="ecr-class" class="input min-h-11 w-full" x-model="cls">
                            @foreach($classes as $c)<option value="{{ route('forms.generate-class', $c) }}">{{ $c->subject?->name }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label class="text-sm font-medium" for="ecr-period">Grading period</label>
                        <select id="ecr-period" name="period" class="input min-h-11 w-full">
                            @foreach($termPeriods as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                        </select>
                    </div>
                    <button class="btn btn-primary min-h-11" x-bind:disabled="busy"><span x-show="! busy">Export</span><span x-show="busy" x-cloak>Exporting…</span></button>
                </form>
            @endforeach
            @if($classForms->isNotEmpty())
                <ul class="mt-4 divide-y divide-slate-100 dark:divide-white/5">
                    @foreach($classForms as $g)
                        <li class="flex flex-wrap items-center gap-3 py-3">
                            <div class="min-w-0 flex-1"><span class="font-semibold">{{ $g->classSubject?->subject?->name }}</span> <span class="text-slate-500">· {{ $g->periodLabel() }} · {{ $g->created_at->format('M j, Y') }}</span></div>
                            <a href="{{ route('forms.download', $g) }}" class="btn min-h-11"><x-icon name="download" class="h-4 w-4" /> Download</a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endif
</x-layouts.app>
