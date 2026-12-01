{{--
    Step indicator ("bubbles") for tracked requests: bookstore orders, document requests, …
    Usage: <x-steps :steps="$steps" label="Order progress" />
    $steps: list of ['label' => string, 'state' => 'done'|'current'|'upcoming'|'skipped'|'failed' ('stopped' = 'failed'), 'time' => ?string, 'note' => ?string]
    (positional [label, state, time, note] arrays work too). Stacks vertically on narrow screens, horizontal from md up.
--}}
@props(['steps' => [], 'label' => null])
@php
    $rows = collect($steps)->map(fn ($s) => array_is_list((array) $s)
        ? ['label' => $s[0] ?? '', 'state' => $s[1] ?? 'upcoming', 'time' => $s[2] ?? null, 'note' => $s[3] ?? null]
        : ['label' => $s['label'] ?? '', 'state' => $s['state'] ?? 'upcoming', 'time' => $s['time'] ?? null, 'note' => $s['note'] ?? null])->values();
    $last = $rows->count() - 1;
@endphp
<ol {{ $attributes->merge(['class' => 'flex flex-col gap-0 md:flex-row md:gap-2']) }} @if($label) aria-label="{{ $label }}" @endif>
    @foreach($rows as $i => $s)
        @php
            $st = $s['state'] === 'stopped' ? 'failed' : (in_array($s['state'], ['done', 'current', 'upcoming', 'skipped', 'failed'], true) ? $s['state'] : 'upcoming');
            $dot = match ($st) {
                'done' => 'bg-brand-600 text-white',
                'current' => 'border-2 border-brand-600 bg-white text-brand-700 dark:bg-slate-900 dark:text-brand-300',
                'skipped' => 'border border-dashed border-slate-400 bg-white text-slate-500 dark:bg-slate-900 dark:text-slate-400',
                'failed' => 'border-2 border-rose-600 bg-white text-rose-700 dark:bg-slate-900 dark:text-rose-300',
                default => 'border border-slate-300 bg-white text-slate-500 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-400',
            };
            $line = in_array($st, ['done', 'skipped'], true) ? 'bg-brand-600' : 'bg-slate-200 dark:bg-slate-700';
            $sr = __('steps.'.$st);
        @endphp
        <li class="relative flex min-w-0 flex-1 gap-3 pb-5 md:flex-col md:gap-2 md:pb-0" @if(in_array($st, ['current', 'failed'], true)) aria-current="step" @endif>
            @if($i < $last)
                {{-- connector: down on phones, across on wider screens --}}
                <span aria-hidden="true" class="absolute left-4 top-9 bottom-1 w-0.5 -translate-x-1/2 md:left-9 md:right-0 md:top-4 md:bottom-auto md:h-0.5 md:w-auto md:translate-x-0 {{ $line }}"></span>
            @endif
            <span class="relative z-10 flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-xs font-semibold {{ $dot }}" aria-hidden="true">
                @if($st === 'done')<x-icon name="check" class="h-4 w-4" />@elseif($st === 'failed')<x-icon name="x" class="h-4 w-4" />@elseif($st === 'skipped')<span>&ndash;</span>@else{{ $i + 1 }}@endif
            </span>
            <span class="min-w-0 md:pr-2">
                <span class="block text-sm {{ $st === 'upcoming' ? 'text-slate-500 dark:text-slate-400' : 'font-semibold text-slate-900 dark:text-white' }}">{{ $s['label'] }}<span class="sr-only"> – {{ $sr }}</span></span>
                @if($s['time'])<span class="block text-xs tabular-nums text-slate-500 dark:text-slate-400">{{ $s['time'] }}</span>@endif
                @if($s['note'])<span class="mt-0.5 block text-xs {{ $st === 'failed' ? 'text-rose-700 dark:text-rose-300' : 'text-slate-600 dark:text-slate-300' }}">{{ $s['note'] }}</span>@endif
            </span>
        </li>
    @endforeach
</ol>
