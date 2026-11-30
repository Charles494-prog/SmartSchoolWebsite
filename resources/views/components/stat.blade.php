@props(['label', 'value', 'tone' => 'slate', 'href' => null, 'icon' => null])
@php
    $tones = [
        'slate' => ['text-slate-900', 'bg-slate-100 text-slate-600'],
        'green' => ['text-emerald-700', 'bg-slate-100 text-slate-600'],
        'red' => ['text-rose-700', 'bg-slate-100 text-slate-600'],
        'amber' => ['text-amber-700', 'bg-slate-100 text-slate-600'],
        'brand' => ['text-slate-900', 'bg-slate-100 text-slate-600'],
    ];
    [$txt, $chip] = $tones[$tone] ?? $tones['slate'];
    $tag = $href ? 'a' : 'div';
@endphp
<{{ $tag }} @if($href) href="{{ $href }}" @endif class="card group flex items-center gap-4 p-5 {{ $href ? 'transition-colors hover:border-slate-300' : '' }}">
    @if($icon)<div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-md {{ $chip }}"><x-icon :name="$icon" class="h-6 w-6" /></div>@endif
    <div class="min-w-0">
        <div class="truncate text-2xl font-bold {{ $txt }}">{{ $value }}</div>
        <div class="text-sm text-slate-500">{{ $label }}</div>
    </div>
    @if($href)<x-icon name="chevron" class="ml-auto h-4 w-4 text-slate-300 transition group-hover:text-slate-500" />@endif
</{{ $tag }}>
