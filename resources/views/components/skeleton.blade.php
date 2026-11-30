@props(['rows' => 3, 'label' => 'Loading'])
{{-- Placeholder shown while content loads. Screen readers hear the label once. --}}
<div {{ $attributes->merge(['class' => 'space-y-3']) }} role="status" aria-label="{{ $label }}">
    @for($i = 0; $i < $rows; $i++)
        <div class="skeleton h-4 {{ $i % 3 === 2 ? 'w-2/3' : 'w-full' }}"></div>
    @endfor
    <span class="sr-only">{{ $label }}…</span>
</div>
