{{-- Horizontal bar chart, rendered server-side as SVG (no JS). Items: [[label, value], ...]. Screen readers get a table. --}}
@props(['items', 'title', 'suffix' => '', 'max' => null, 'empty' => 'No data yet.'])
@php
    $items = collect($items)->values();
    $top = $max ?? max(1, (float) $items->max(1));
    $fmt = fn ($v) => (is_float($v) ? rtrim(rtrim(number_format($v, 1), '0'), '.') : number_format($v)).$suffix;
@endphp
<figure {{ $attributes->class('m-0') }}>
    @if($items->isEmpty())
        <p class="muted">{{ $empty }}</p>
    @else
        <div class="space-y-3" role="img" aria-label="{{ $title }}">
            @foreach($items as [$label, $value])
                <div class="text-sm" aria-hidden="true">
                    <div class="mb-1 flex justify-between gap-2"><span class="truncate text-slate-600">{{ $label }}</span><b class="tabular-nums text-slate-900">{{ $fmt($value) }}</b></div>
                    <svg viewBox="0 0 100 8" preserveAspectRatio="none" class="block h-2 w-full" focusable="false">
                        <rect width="100" height="8" rx="3" class="fill-slate-100 dark:fill-white/10" />
                        <rect width="{{ round($top > 0 ? max(0.5, min(100, $value / $top * 100)) : 0, 2) }}" height="8" rx="3" class="fill-brand-600" />
                    </svg>
                </div>
            @endforeach
        </div>
        <table class="sr-only"><caption>{{ $title }}</caption><tbody>
            @foreach($items as [$label, $value])<tr><th scope="row">{{ $label }}</th><td>{{ $fmt($value) }}</td></tr>@endforeach
        </tbody></table>
    @endif
</figure>
