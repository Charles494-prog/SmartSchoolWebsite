@props(['title', 'open' => false])
<details {{ $attributes->merge(['class' => 'group border-b border-slate-200 dark:border-white/10']) }} @if($open) open @endif>
    <summary class="flex min-h-11 cursor-pointer list-none before:hidden! items-center justify-between gap-3 py-3 font-medium [&::-webkit-details-marker]:hidden">{{ $title }}<x-icon name="chevron-down" class="h-4 w-4 shrink-0 text-slate-500 transition group-open:rotate-180" /></summary>
    <div class="space-y-4 pb-5 text-sm text-slate-700 dark:text-slate-300">{{ $slot }}</div>
</details>
