{{-- Student home: today at a glance. Every block respects what a parent was allowed to see ($may). --}}
@php
    $absent = $attendance->where('status', 'absent')->count();
    $late = $attendance->where('status', 'late')->count();
    $marked = $attendance->count();
    $rate = $marked ? round($attendance->whereIn('status', ['present', 'late'])->count() / $marked * 100, 1) : null;
    // Latest grade per subject: the most recent grading period that has a grade.
    $latestGrades = collect($report['subjects'] ?? [])->map(function ($s) {
        $terms = array_filter($s['terms'] ?? [], fn ($g) => $g !== null);
        return $terms ? ['name' => $s['name'], 'term' => array_key_last($terms), 'grade' => end($terms)] : null;
    })->filter()->values();
@endphp
<div class="mb-8 grid gap-4 sm:grid-cols-3">
    @if($may['grades'])<x-stat icon="award" label="General average" :value="$report['general_average'] !== null ? $report['general_average_shown'] : 'No grades yet'" tone="brand" :href="route('portal.grades')" />@endif
    @if($may['attendance'])<x-stat icon="check-square" :label="'Absent this month · '.$late.' late'" :value="$absent" :href="route('portal.attendance')" />@endif
    @if($may['pay'] && \App\Support\School::module('finance'))<x-stat icon="wallet" label="Balance" :value="$balance === null ? '—' : \App\Services\Billing::peso($balance)" :href="route('portal.account')" />@endif
</div>

<div class="mb-8 grid gap-4 lg:grid-cols-3">
    @if($may['schedule'])
        <section class="card" aria-labelledby="today-h">
            <div class="mb-3 flex items-center justify-between gap-2"><h2 id="today-h" class="h2">{{ __('home.today_classes') }}</h2><a href="{{ route('portal.schedule') }}" class="text-sm font-medium text-brand-600 hover:underline">{{ __('home.full_schedule') }}</a></div>
            <ul class="space-y-2">
                @forelse($todaySlots as $s)
                    <li class="flex items-center gap-3 rounded-xl bg-slate-50 p-3 dark:bg-white/5">
                        <span class="w-20 shrink-0 text-sm font-semibold text-brand-700 dark:text-brand-200">{{ ampm($s->starts_at) }}</span>
                        <span class="min-w-0"><span class="block truncate text-sm font-semibold text-slate-900">{{ $s->classSubject->subject->name }}</span><span class="block truncate text-xs text-slate-500">{{ $s->classSubject->teacher?->name }}{{ $s->room ? ' · '.$s->room : '' }}</span></span>
                    </li>
                @empty
                    <li class="muted">{{ __('home.no_classes_today') }}</li>
                @endforelse
            </ul>
        </section>
    @endif

    @if($may['grades'])
        <section class="card" aria-labelledby="grades-h">
            <div class="mb-3 flex items-center justify-between gap-2"><h2 id="grades-h" class="h2">{{ __('home.latest_grades') }}</h2><a href="{{ route('portal.grades') }}" class="text-sm font-medium text-brand-600 hover:underline">{{ __('home.all_grades') }}</a></div>
            <ul class="divide-y divide-slate-100 dark:divide-white/5">
                @forelse($latestGrades as $g)
                    <li class="flex min-h-11 items-center justify-between gap-3 py-2 text-sm">
                        <span class="min-w-0"><span class="block truncate font-medium text-slate-900">{{ $g['name'] }}</span><span class="block text-xs text-slate-500">{{ \App\Support\School::term($g['term'], \App\Support\School::periods()) }}</span></span>
                        <b class="tabular-nums text-slate-900">{{ $g['grade'] }}</b>
                    </li>
                @empty
                    <li class="muted">{{ __('home.no_grades') }}</li>
                @endforelse
            </ul>
        </section>
    @endif

    @if($may['attendance'])
        <section class="card" aria-labelledby="att-h">
            <div class="mb-3 flex items-center justify-between gap-2"><h2 id="att-h" class="h2">{{ __('home.attendance_month') }}</h2><a href="{{ route('portal.attendance') }}" class="text-sm font-medium text-brand-600 hover:underline">{{ __('home.details') }}</a></div>
            @if($rate === null)
                <p class="muted">{{ __('home.no_attendance') }}</p>
            @else
                <x-chart.donut :value="$rate" title="Days present this month" :caption="$marked.' school days · '.$absent.' absent · '.$late.' late'" />
            @endif
        </section>
    @endif
</div>

@if($balances->count() > 1 && \App\Support\School::module('finance'))
    <section class="card mb-8" aria-labelledby="bal-h">
        <h2 id="bal-h" class="h2 mb-3">{{ __('home.balances') }}</h2>
        <ul class="divide-y divide-slate-100 dark:divide-white/5">
            @foreach($balances as $b)
                <li><a href="{{ route('portal.account', ['child' => $b['child']->id]) }}" class="flex min-h-11 items-center justify-between gap-3 py-2 text-sm hover:text-brand-600"><span class="truncate font-medium">{{ $b['child']->full_name }}</span><b class="tabular-nums">{{ $b['balance'] === null ? '—' : \App\Services\Billing::peso($b['balance']) }}</b></a></li>
            @endforeach
        </ul>
    </section>
@endif
