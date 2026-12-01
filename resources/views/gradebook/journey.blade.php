<x-layouts.app :title="$student->full_name.' – journey'">
    @php
        $fmt = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
        $periods = $progress['periods'];
        $year = $progress['year'];
        $avg = $term ? $periods[$term]['average'] : $year['average'];
        // Provisional honors are never shown: only a finalized period (or a fully finalized year) earns a title.
        $official = $term ? $periods[$term]['status'] === 'finalized' : ! $year['provisional'];
        $honor = $official ? \App\Services\Grading::honor($avg) : null;
        $period = $term ? \App\Support\School::periodName($terms).' '.$term : __('honors.whole_year');
        $compDot = ['ww' => 'bg-indigo-500', 'pt' => 'bg-emerald-500', 'qa' => 'bg-amber-500'];
        $compName = ['ww' => __('honors.comp_quiz'), 'pt' => __('honors.comp_project'), 'qa' => __('honors.comp_exam')];
        $statusStyle = ['finalized' => 'text-emerald-700 dark:text-emerald-400', 'complete' => 'text-slate-700 dark:text-slate-200', 'in_progress' => 'text-amber-700 dark:text-amber-400', 'not_started' => 'text-slate-500'];
    @endphp
    <a href="{{ url()->previous() }}" class="link text-sm"><x-icon name="arrow-left" class="mr-1 inline h-4 w-4" />{{ __('honors.back') }}</a>

    {{-- Header --}}
    <div class="mt-3 rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
        <div class="flex flex-wrap items-center gap-5">
            <div class="flex h-16 w-16 items-center justify-center rounded-full bg-slate-100 text-xl font-bold text-slate-700 dark:bg-slate-800 dark:text-slate-200">{{ strtoupper(substr($student->first_name, 0, 1).substr($student->last_name, 0, 1)) }}</div>
            <div class="mr-auto">
                <h1 class="text-2xl font-bold text-slate-900 dark:text-white">{{ $student->full_name }}</h1>
                <p class="text-slate-500">{{ $e->section->label() }}</p>
            </div>
            <div class="text-right">
                <div class="text-4xl font-bold tabular-nums text-slate-900 dark:text-white">{{ $avg ?? '—' }}</div>
                <div class="text-sm text-slate-500">{{ $term ? __('honors.period_average', ['period' => $period]).($periods[$term]['partial'] ? ' · '.__('honors.partial') : '') : ($year['provisional'] ? __('honors.year_so_far') : __('honors.year_average')).' · '.$year['basis_label'] }}</div>
                @if($honor)<div class="mt-1 text-sm font-semibold text-amber-700 dark:text-amber-400">{{ $honor }}</div>@elseif(! $official && $avg !== null)<div class="mt-1 max-w-56 text-xs text-slate-500">{{ __('honors.provisional_note') }}</div>@endif
            </div>
        </div>
        <div class="mt-5 inline-flex flex-wrap gap-1 rounded-xl bg-slate-100 p-1 dark:bg-slate-800">
            @foreach(range(1, $terms) as $t)
                <a href="?term={{ $t }}" class="rounded-lg px-3 py-1.5 text-sm font-medium {{ $term === $t ? 'bg-white text-slate-900 shadow-sm dark:bg-slate-700 dark:text-white' : 'text-slate-600 hover:text-slate-900 dark:text-slate-300' }}">{{ \App\Support\School::term($t, $terms) }}</a>
            @endforeach
            <a href="?term=final" class="rounded-lg px-3 py-1.5 text-sm font-medium {{ $term === null ? 'bg-white text-slate-900 shadow-sm dark:bg-slate-700 dark:text-white' : 'text-slate-600 hover:text-slate-900 dark:text-slate-300' }}">{{ __('honors.whole_year') }}</a>
        </div>
    </div>

    {{-- Periods --}}
    <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-{{ $terms + 1 }}">
        @foreach($periods as $t => $p)
            @php $g = $p['average']; @endphp
            <div class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                <div class="flex items-center justify-between gap-2 text-xs text-slate-500"><span>{{ \App\Support\School::periodName($terms) }} {{ $t }}</span>
                    <span class="font-medium {{ $statusStyle[$p['status']] }}">{{ __('honors.status_'.$p['status']) }}</span></div>
                <div class="mt-1 text-2xl font-bold tabular-nums {{ $g === null ? 'text-slate-400 dark:text-slate-500' : 'text-slate-900 dark:text-white' }}">{{ $g ?? '—' }}</div>
                <p class="mt-1 text-xs text-slate-500">{{ $p['reason'] }}</p>
            </div>
        @endforeach
        <div class="rounded-2xl border border-slate-900 bg-slate-900 p-4 text-white dark:border-white dark:bg-white dark:text-slate-900">
            <div class="text-xs opacity-80">{{ $year['provisional'] ? __('honors.year_so_far') : __('honors.year_average') }}</div>
            <div class="mt-1 text-2xl font-bold tabular-nums">{{ $year['average'] ?? '—' }}</div>
            <div class="mt-2 text-xs opacity-80">{{ $year['basis_label'] }}</div>
        </div>
    </div>

    {{-- Every graded item, per subject --}}
    <div class="mt-4 grid items-start gap-4 lg:grid-cols-2">
        @foreach($subjects as $s)
            @php
                $g = $term ? ($s['terms'][$term] ?? null) : \App\Services\Grading::runningFinal(array_intersect_key($s['terms'], array_flip($year['basis'])));
                $panel = 'subject-items-'.$s['cs']->id;
            @endphp
            <div class="rounded-2xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900" x-data="{ open: {{ $loop->index < 2 ? 'true' : 'false' }} }">
                <button type="button" class="flex w-full items-center gap-3 p-5 text-left" x-on:click="open = !open" :aria-expanded="open.toString()" aria-controls="{{ $panel }}" aria-label="{{ __('honors.show_items', ['subject' => $s['cs']->subject->name]) }}">
                    <div class="mr-auto"><p class="font-semibold text-slate-900 dark:text-white">{{ $s['cs']->subject->name }}</p><p class="text-xs text-slate-500">{{ $s['cs']->teacher?->name }} · {{ trans_choice('honors.graded_items', $s['items']->count()) }}</p></div>
                    <span class="text-2xl font-bold tabular-nums {{ $g === null ? 'text-slate-400' : 'text-slate-900 dark:text-white' }}">{{ $g ?? '—' }}</span>
                    <span class="text-slate-400 transition motion-reduce:transition-none" aria-hidden="true" :class="open && 'rotate-90'"><x-icon name="chevron" class="h-4 w-4" /></span>
                </button>
                <div id="{{ $panel }}" x-show="open" x-cloak class="border-t border-slate-100 px-5 py-3 dark:border-slate-800">
                    @forelse($s['items'] as $it)
                        @php $pct = $it['score'] !== null && $it['a']->max_score > 0 ? $it['score'] / $it['a']->max_score * 100 : null; @endphp
                        <div class="flex items-center gap-3 py-1.5 text-sm">
                            <span class="h-2 w-2 shrink-0 rounded-full {{ $compDot[$it['a']->component] ?? \App\Support\GradeComponents::color($it['a']->component) }}"></span>
                            <span class="min-w-0 flex-1 truncate text-slate-700 dark:text-slate-200">{{ $it['a']->title }} <span class="text-xs text-slate-400">{{ $compName[$it['a']->component] ?? \App\Support\GradeComponents::label($it['a']->component) ?? '' }}@unless($term) · {{ \App\Support\School::term($it['a']->term, $terms) }}@endunless</span></span>
                            <span class="h-1.5 w-20 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800"><span class="block h-full rounded-full bg-slate-700 dark:bg-slate-300" style="width: {{ $pct ?? 0 }}%"></span></span>
                            <span class="w-16 text-right tabular-nums font-medium">{{ $it['score'] !== null ? $fmt($it['score']) : '—' }}<span class="font-normal text-slate-400">/{{ $fmt($it['a']->max_score) }}</span></span>
                        </div>
                    @empty
                        <p class="py-2 text-sm text-slate-500">{{ __('honors.no_items') }}</p>
                    @endforelse
                </div>
            </div>
        @endforeach
    </div>
    <p class="mt-3 flex flex-wrap gap-4 text-xs text-slate-500"><span class="flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-indigo-500"></span>{{ __('honors.legend_quiz') }}</span><span class="flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-emerald-500"></span>{{ __('honors.legend_project') }}</span><span class="flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-amber-500"></span>{{ __('honors.legend_exam') }}</span><span>{{ __('honors.legend_note') }}</span></p>
</x-layouts.app>
