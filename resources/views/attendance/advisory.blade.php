@php
    $tone = fn ($c) => $c['absent'] >= 2 ? 'bg-rose-100 text-rose-800' : ($c['absent'] === 1 ? 'bg-rose-50 text-rose-700' : 'bg-amber-50 text-amber-800');
    $cellParts = fn ($c) => collect([$c['absent'] ? __('advisory.n_absent', ['count' => $c['absent']]) : null, $c['late'] ? __('advisory.n_late', ['count' => $c['late']]) : null])->filter();
    $cellText = fn ($c) => $cellParts($c)->implode(' · ');
    $sub = fn ($c) => $c->subject?->name ?? '—';
@endphp
<x-layouts.app :title="__('advisory.title')">
    <x-page-header :title="__('advisory.title')" :subtitle="__('advisory.subtitle')" />

    @if($sections->isEmpty())
        <div class="card"><x-empty icon="users" :title="__('advisory.no_section')" :text="__('advisory.no_section_text')" /></div>
    @else
        <form method="get" class="mb-4 flex flex-wrap items-end gap-3">
            <label class="block"><span class="label">{{ __('advisory.section') }}</span><select name="section" class="input min-h-11" x-data x-on:change="$el.form.requestSubmit()">@foreach($sections as $s)<option value="{{ $s->id }}" @selected($s->id === $section->id)>{{ $s->label() }}</option>@endforeach</select></label>
            <label class="block"><span class="label">{{ __('advisory.period') }}</span><select name="days" class="input min-h-11" x-data x-on:change="$el.form.requestSubmit()">@foreach([7, 30, 90] as $v)<option value="{{ $v }}" @selected($days === $v)>{{ __('advisory.last_days', ['n' => $v]) }}</option>@endforeach</select></label>
            <noscript><button class="btn min-h-11">{{ __('advisory.show') }}</button></noscript>
        </form>

        @if($rows->isEmpty())
            <div class="card"><x-empty icon="users" :title="__('advisory.no_students')" :text="__('advisory.no_students_text')" /></div>
        @elseif(! $taken)
            <div class="card"><x-empty icon="calendar" :title="__('advisory.not_taken')" :text="__('advisory.not_taken_text')" /></div>
        @else
            <div class="card mb-4 flex items-start gap-3 p-4 {{ $attention ? 'border-rose-200 dark:border-rose-300/25' : '' }}" data-summary>
                <x-icon :name="$attention ? 'alert' : 'check'" class="mt-0.5 h-5 w-5 shrink-0 {{ $attention ? 'text-rose-600' : 'text-emerald-600' }}" />
                <div>
                    <p class="font-semibold text-slate-900 dark:text-slate-100">
                        @if($attention){{ trans_choice('advisory.summary_some', $attention, ['total' => $rows->count(), 'reason' => __('advisory.reason_word_'.$main)]) }}@else{{ __('advisory.summary_none', ['total' => $rows->count()]) }}@endif
                    </p>
                    <p class="muted mt-1">{{ __('advisory.rule', ['a' => $rule['absent'], 'l' => $rule['late']]) }}</p>
                </div>
            </div>

            <div class="space-y-3 md:hidden">
                @foreach($rows as $i => $r)
                    @if($i === 0 && $r['attention'])<h2 class="text-sm font-semibold text-rose-700">{{ __('advisory.needs_attention') }}</h2>@endif
                    @if(! $r['attention'] && ($i === 0 || $rows[$i - 1]['attention']))<h2 class="pt-2 text-sm font-semibold text-slate-500">{{ __('advisory.everyone_else') }}</h2>@endif
                    <button type="button" class="card block w-full p-4 text-left {{ $r['attention'] ? 'border-rose-200 dark:border-rose-300/25' : '' }}" x-data x-on:click="document.getElementById('adv-{{ $r['student']->id }}').showModal()">
                        <div class="font-medium text-slate-900 dark:text-slate-100">{{ $r['student']->full_name }}</div>
                        @if($r['reason'])<div class="mt-1 text-sm text-rose-700">{{ $r['reason'] }}</div>@endif
                        <div class="muted mt-1">{{ trans_choice('advisory.days_absent', $r['absent_days']) }} · {{ trans_choice('advisory.days_late', $r['late_days']) }}</div>
                    </button>
                @endforeach
            </div>

            <div class="card hidden overflow-x-auto p-0 md:block">
                <table class="table">
                    <thead><tr><th class="px-3">{{ __('advisory.student') }}</th><th class="px-2">{{ __('advisory.total') }}</th>@foreach($subjects as $c)<th class="px-1.5 text-center leading-tight break-words" title="{{ $sub($c) }}"><abbr class="no-underline" title="{{ $sub($c) }}">{{ \Illuminate\Support\Str::limit($sub($c), 10, '.') }}</abbr></th>@endforeach</tr></thead>
                    <tbody>
                        @foreach($rows as $i => $r)
                            @if($i === 0 && $r['attention'])<tr><td colspan="{{ 2 + $subjects->count() }}" class="px-3 pt-5 pb-2 text-sm font-semibold text-rose-700" data-group>{{ __('advisory.needs_attention') }}</td></tr>@endif
                            @if(! $r['attention'] && ($i === 0 || $rows[$i - 1]['attention']))<tr><td colspan="{{ 2 + $subjects->count() }}" class="px-3 pt-5 pb-2 text-sm font-semibold text-slate-500" data-group>{{ __('advisory.everyone_else') }}</td></tr>@endif
                            <tr>
                                <td class="min-w-40 px-3"><button type="button" class="min-h-11 text-left font-medium hover:underline" x-data x-on:click="document.getElementById('adv-{{ $r['student']->id }}').showModal()">{{ $r['student']->full_name }}</button>@if($r['reason'])<div class="text-xs text-rose-700">{{ $r['reason'] }}</div>@endif</td>
                                <td class="px-2 text-sm whitespace-nowrap">@if($r['absent_days'] || $r['late_days']){{ trans_choice('advisory.days_absent', $r['absent_days']) }}<br><span class="muted">{{ trans_choice('advisory.days_late', $r['late_days']) }}</span>@else<span class="muted">{{ __('advisory.perfect') }}</span>@endif</td>
                                @foreach($subjects as $c)
                                    @php $cell = $r['cells'][$c->id] ?? null; @endphp
                                    <td class="px-1.5 text-center">@if($cell)<span class="inline-block rounded-md px-1.5 py-0.5 text-xs leading-snug font-medium {{ $tone($cell) }}">@foreach($cellParts($cell) as $part)<span class="block whitespace-nowrap">{{ $part }}</span>@endforeach</span>@endif</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-3 hidden flex-wrap items-center gap-x-4 gap-y-2 text-xs md:flex" aria-label="{{ __('advisory.legend') }}">
                <span class="font-semibold text-slate-600 dark:text-slate-300">{{ __('advisory.legend') }}:</span>
                <span class="muted">{{ __('advisory.legend_blank') }}</span>
                <span class="rounded-md bg-amber-50 px-1.5 py-0.5 text-amber-800">{{ __('advisory.legend_late') }}</span>
                <span class="rounded-md bg-rose-50 px-1.5 py-0.5 text-rose-700">{{ __('advisory.legend_absent') }}</span>
                <span class="rounded-md bg-rose-100 px-1.5 py-0.5 text-rose-800">{{ __('advisory.legend_serious') }}</span>
                <span class="muted">{{ __('advisory.legend_note') }}</span>
            </div>

            @foreach($rows as $r)
                <dialog id="adv-{{ $r['student']->id }}" class="m-auto w-[min(32rem,calc(100vw-2rem))] rounded-lg bg-white p-0 text-slate-800 shadow-xl backdrop:bg-slate-900/40 dark:bg-neutral-950 dark:text-slate-200">
                    <div class="flex items-start justify-between gap-3 border-b border-slate-200 p-4 dark:border-white/10">
                        <div>
                            <div class="font-semibold">{{ $r['student']->full_name }}</div>
                            <div class="muted">{{ trans_choice('advisory.days_absent', $r['absent_days']) }} · {{ trans_choice('advisory.days_late', $r['late_days']) }}</div>
                        </div>
                        <form method="dialog"><button class="btn min-h-11">{{ __('advisory.close') }}</button></form>
                    </div>
                    <div class="max-h-[60vh] overflow-y-auto p-4">
                        <h3 class="mb-2 text-sm font-semibold">{{ __('advisory.breakdown') }}</h3>
                        @if($r['cells']->isEmpty())
                            <p class="muted">{{ __('advisory.perfect') }}</p>
                        @else
                            <ul class="space-y-3">
                                @foreach($subjects as $c)
                                    @php $cell = $r['cells'][$c->id] ?? null; @endphp
                                    @if($cell)
                                        <li>
                                            <div class="flex items-center justify-between gap-2"><span class="font-medium">{{ $sub($c) }}</span><span class="rounded-md px-1.5 py-0.5 text-xs font-medium {{ $tone($cell) }}">{{ $cellText($cell) }}</span></div>
                                            <div class="mt-1 flex flex-wrap gap-1">@foreach($cell['dates'] as $d)<span class="rounded-md px-1.5 py-0.5 text-xs {{ $d['status'] === 'absent' ? 'bg-rose-50 text-rose-700' : 'bg-amber-50 text-amber-800' }}">{{ $d['date']->format('M j') }} · {{ __('advisory.'.$d['status']) }}</span>@endforeach</div>
                                        </li>
                                    @endif
                                @endforeach
                            </ul>
                        @endif
                    </div>
                    <div class="border-t border-slate-200 p-4 dark:border-white/10"><a href="{{ route('students.show', $r['student']) }}#attendance" class="btn min-h-11">{{ __('advisory.full_profile') }}</a></div>
                </dialog>
            @endforeach
        @endif
    @endif
</x-layouts.app>
