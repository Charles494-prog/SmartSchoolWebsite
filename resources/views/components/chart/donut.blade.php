{{-- Single-value donut (a percentage), rendered server-side as SVG with the number in the middle. --}}
@props(['value', 'title', 'caption' => null])
@php
    $pct = max(0, min(100, (float) $value));
    $r = 15.9155; // circumference = 100, so dash length equals the percentage
    $id = 'chart-'.\Illuminate\Support\Str::random(6);
@endphp
<figure {{ $attributes->class('m-0 flex items-center gap-4') }}>
    <svg viewBox="0 0 36 36" class="h-24 w-24 shrink-0 -rotate-90" role="img" aria-labelledby="{{ $id }}">
        <title id="{{ $id }}">{{ $title }}: {{ $pct }}%</title>
        <circle cx="18" cy="18" r="{{ $r }}" fill="none" class="stroke-slate-100 dark:stroke-white/10" stroke-width="4" />
        <circle cx="18" cy="18" r="{{ $r }}" fill="none" class="stroke-brand-600" stroke-width="4" stroke-dasharray="{{ $pct }} {{ 100 - $pct }}" stroke-linecap="butt" />
    </svg>
    <figcaption class="min-w-0">
        <span class="block font-display text-3xl font-bold tabular-nums text-slate-900">{{ rtrim(rtrim(number_format($pct, 1), '0'), '.') }}%</span>
        @if($caption)<span class="block text-sm text-slate-500">{{ $caption }}</span>@endif
    </figcaption>
</figure>
