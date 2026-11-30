{{-- Line/area chart over ordered points, rendered server-side as SVG. Items: [[label, value], ...]. --}}
@props(['items', 'title', 'suffix' => '', 'empty' => 'No data yet.'])
@php
    $items = collect($items)->values();
    $n = $items->count();
    $top = max(1, (float) $items->max(1));
    $id = 'chart-'.\Illuminate\Support\Str::random(6);
    [$w, $h, $pad] = [300, 120, 8];
    $pts = $items->map(fn ($p, $i) => [round($n > 1 ? $pad + $i * ($w - 2 * $pad) / ($n - 1) : $w / 2, 1), round($h - $pad - $p[1] / $top * ($h - 2 * $pad), 1)]);
    $line = $pts->map(fn ($p) => $p[0].','.$p[1])->implode(' ');
@endphp
<figure {{ $attributes->class('m-0') }}>
    @if($n === 0)
        <p class="muted">{{ $empty }}</p>
    @else
        <svg viewBox="0 0 {{ $w }} {{ $h }}" class="h-36 w-full" role="img" aria-labelledby="{{ $id }}">
            <title id="{{ $id }}">{{ $title }}</title>
            <line x1="{{ $pad }}" x2="{{ $w - $pad }}" y1="{{ $h - $pad }}" y2="{{ $h - $pad }}" class="stroke-slate-200 dark:stroke-white/10" stroke-width="1" />
            @if($n > 1)
                <polygon points="{{ $pts->first()[0] }},{{ $h - $pad }} {{ $line }} {{ $pts->last()[0] }},{{ $h - $pad }}" class="fill-brand-600/10" />
                <polyline points="{{ $line }}" fill="none" class="stroke-brand-600" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke" />
            @endif
            @foreach($pts as $p)<circle cx="{{ $p[0] }}" cy="{{ $p[1] }}" r="3.5" class="fill-brand-600" />@endforeach
        </svg>
        <div class="mt-1 flex justify-between gap-2 text-xs text-slate-500" aria-hidden="true">
            @foreach($items as [$label, $value])<span class="min-w-0 truncate text-center"><b class="block tabular-nums text-slate-900">{{ number_format($value) }}{{ $suffix }}</b>{{ $label }}</span>@endforeach
        </div>
        <table class="sr-only"><caption>{{ $title }}</caption><tbody>
            @foreach($items as [$label, $value])<tr><th scope="row">{{ $label }}</th><td>{{ $value }}{{ $suffix }}</td></tr>@endforeach
        </tbody></table>
    @endif
</figure>
