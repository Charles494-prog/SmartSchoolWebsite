@props(['src', 'alt' => '', 'caption' => null, 'imgClass' => 'w-full rounded-xl object-cover'])
{{-- Reusable image lightbox: click the image to view it full screen. Esc or the close button closes it; focus stays inside while open. --}}
<figure {{ $attributes->merge(['class' => '']) }}
        x-data="{ open: false, show() { this.open = true; document.body.classList.add('overflow-hidden'); this.$nextTick(() => this.$refs.close.focus()) }, hide() { this.open = false; document.body.classList.remove('overflow-hidden'); this.$nextTick(() => this.$refs.trigger.focus()) } }"
        x-on:keydown.escape.window="open && hide()">
    <button type="button" x-ref="trigger" x-on:click="show()" class="block w-full cursor-zoom-in rounded-xl focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600" aria-label="View picture full screen{{ $alt ? ': '.$alt : '' }}">
        <img src="{{ $src }}" alt="{{ $alt }}" class="{{ $imgClass }}" loading="lazy">
    </button>
    @if($caption)<figcaption class="mt-1.5 text-sm text-slate-500">{{ $caption }}</figcaption>@endif

    <template x-teleport="body">
        <div x-show="open" x-cloak x-transition.opacity role="dialog" aria-modal="true" aria-label="{{ $alt ?: 'Picture' }}"
             class="fixed inset-0 z-[100] flex flex-col items-center justify-center bg-black/90 p-4"
             x-on:click.self="hide()"
             x-on:keydown.tab.prevent="$refs.close.focus()">
            <button type="button" x-ref="close" x-on:click="hide()" class="absolute top-3 right-3 flex h-11 w-11 items-center justify-center rounded-full bg-white/10 text-white hover:bg-white/20 focus-visible:outline-2 focus-visible:outline-white" aria-label="Close picture">
                <x-icon name="x" class="h-6 w-6" />
            </button>
            <img src="{{ $src }}" alt="{{ $alt }}" class="max-h-[85vh] max-w-full rounded-lg object-contain" x-on:click="hide()">
            @if($caption)<p class="mt-3 max-w-2xl text-center text-sm text-white/90">{{ $caption }}</p>@endif
        </div>
    </template>
</figure>
