@props(['type' => 'info', 'title' => null])
{{-- One look for messages everywhere: icon + text (never color alone). Types: info, success, warning, error. --}}
@php
    $styles = [
        'info' => ['info', 'border-slate-200 bg-slate-50 text-slate-800 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100'],
        'success' => ['check', 'border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-100'],
        'warning' => ['alert', 'border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100'],
        'error' => ['alert', 'border-rose-200 bg-rose-50 text-rose-900 dark:border-rose-800 dark:bg-rose-950 dark:text-rose-100'],
    ];
    [$icon, $cls] = $styles[$type] ?? $styles['info'];
@endphp
<div {{ $attributes->merge(['class' => "flex gap-3 rounded-xl border px-4 py-3 text-sm $cls"]) }} role="{{ $type === 'error' ? 'alert' : 'status' }}">
    <x-icon :name="$icon" class="mt-0.5 h-5 w-5 shrink-0" />
    <div>
        @if($title)<p class="font-semibold">{{ $title }}</p>@endif
        <div>{{ $slot }}</div>
    </div>
</div>
