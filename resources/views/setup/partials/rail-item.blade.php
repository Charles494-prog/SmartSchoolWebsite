<span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs tabular-nums {{ $isCurrent ? 'bg-brand-700 text-white' : ($isDone ? 'bg-brand-100 text-brand-700 dark:bg-brand-500/20 dark:text-brand-100' : 'bg-white ring-1 ring-slate-300 dark:bg-transparent dark:ring-white/25') }}">
    @if($isDone && ! $isCurrent)<x-icon name="check" class="h-3.5 w-3.5" />@elseif($n !== false){{ $n + 1 }}@else<x-icon name="sparkles" class="h-3.5 w-3.5" />@endif
</span>
<span class="min-w-0 truncate">{{ $steps[$k][0] }}</span>
<span class="sr-only">({{ $isCurrent ? __('wizard.rail.current') : ($isDone ? __('wizard.rail.done') : __('wizard.rail.todo')) }})</span>
