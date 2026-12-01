{{--
    Step tracker. Vertical list on phones, a row from sm up.
    steps: list of [label, state, time, note] (positional or keyed). state: done | current | upcoming | skipped | stopped.
    <x-steps :steps="$steps" label="Progress" />
--}}
@props(['steps' => [], 'label' => null])
@php
    $items = collect($steps)->map(fn ($s) => [
        'label' => $s['label'] ?? $s[0] ?? '',
        'state' => $s['state'] ?? $s[1] ?? 'upcoming',
        'time' => $s['time'] ?? $s[2] ?? null,
        'note' => $s['note'] ?? $s[3] ?? null,
    ])->values();
@endphp
<ol {{ $attributes->class('flex flex-col gap-0 sm:flex-row sm:gap-2') }} aria-label="{{ $label ?? __('requests.progress') }}">
    @foreach($items as $i => $s)
        @php
            $st = $s['state'];
            $last = $i === $items->count() - 1;
            $dot = match ($st) {
                'done' => 'bg-brand-600 text-white',
                'current' => 'bg-white text-brand-700 ring-2 ring-brand-600 dark:bg-slate-900 dark:text-brand-200',
                'stopped' => 'bg-rose-600 text-white',
                'skipped' => 'bg-slate-100 text-slate-500 ring-1 ring-slate-300 dark:bg-white/5 dark:text-slate-400 dark:ring-white/15',
                default => 'bg-white text-slate-400 ring-1 ring-slate-300 dark:bg-slate-900 dark:ring-white/15',
            };
            $line = $st === 'done' || $st === 'skipped' ? 'bg-brand-600' : 'bg-slate-200 dark:bg-white/10';
        @endphp
        <li class="relative flex min-w-0 flex-1 gap-3 pb-5 sm:flex-col sm:gap-2 sm:pb-0" @if($st === 'current' || $st === 'stopped') aria-current="step" @endif>
            @unless($last)
                {{-- connector: down on phones, across from sm up --}}
                <span class="absolute left-[15px] top-8 bottom-0 w-0.5 sm:left-10 sm:right-0 sm:top-[15px] sm:bottom-auto sm:h-0.5 sm:w-auto {{ $line }}" aria-hidden="true"></span>
            @endunless
            <span class="relative z-10 flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-xs font-semibold {{ $dot }}" aria-hidden="true">
                @if($st === 'done')
                    <x-icon name="check" class="h-4 w-4" />
                @elseif($st === 'stopped')
                    <x-icon name="x" class="h-4 w-4" />
                @elseif($st === 'skipped')
                    <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M5 12h14"/></svg>
                @else
                    {{ $i + 1 }}
                @endif
            </span>
            <div class="min-w-0 pt-1 sm:pt-0 sm:pr-2">
                <p class="text-sm break-words {{ $st === 'current' || $st === 'stopped' ? 'font-semibold text-slate-900 dark:text-white' : ($st === 'upcoming' ? 'text-slate-500 dark:text-slate-400' : 'text-slate-700 dark:text-slate-200') }}">{{ $s['label'] }}</p>
                <span class="sr-only">{{ __('requests.state.'.$st) }}</span>
                @if($s['time'])<p class="text-xs text-slate-500 dark:text-slate-400"><time>{{ $s['time'] }}</time></p>@endif
                @if($s['note'])<p class="mt-0.5 text-xs break-words {{ $st === 'stopped' ? 'text-rose-700 dark:text-rose-300' : 'text-slate-600 dark:text-slate-300' }}">{{ $s['note'] }}</p>@endif
            </div>
        </li>
    @endforeach
</ol>
