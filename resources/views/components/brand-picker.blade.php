@php
    $value = old('brand_color', \App\Support\BrandColor::current());
    $presets = \App\Support\BrandColor::PRESETS;
@endphp
<div x-data="brandPicker(@js($value), @js(\App\Support\BrandColor::DEFAULT), @js(\App\Support\BrandColor::current()))" data-brand-picker class="space-y-3">
    <div class="flex flex-wrap gap-2" role="radiogroup" aria-label="{{ __('settings.brand_presets') }}">
        @foreach($presets as $key => $hex)
            <button type="button" role="radio" :aria-checked="hex === @js($hex)" x-on:click="pick(@js($hex))" data-swatch="{{ $key }}"
                    class="flex min-h-11 items-center gap-2 rounded-full py-1.5 pr-3.5 pl-1.5 text-sm ring-1 transition"
                    :class="hex === @js($hex) ? 'bg-slate-900 text-white ring-slate-900 dark:bg-white dark:text-slate-900 dark:ring-white' : 'bg-white text-slate-700 ring-slate-200 hover:ring-slate-300 dark:bg-white/5 dark:text-slate-200 dark:ring-white/10'">
                <span class="h-7 w-7 rounded-full ring-2 ring-white/70" style="background: {{ $hex }}" aria-hidden="true"></span>{{ __('settings.brand_preset.'.$key) }}
            </button>
        @endforeach
    </div>
    <div class="flex flex-wrap items-center gap-3">
        <label class="flex min-h-11 cursor-pointer items-center gap-2 rounded-lg px-2 text-sm ring-1 ring-slate-200 dark:ring-white/10">
            <input type="color" :value="hex" x-on:input="pick($event.target.value)" class="h-8 w-10 cursor-pointer rounded border-0 bg-transparent p-0" aria-label="{{ __('settings.brand_custom') }}">
            <span>{{ __('settings.brand_custom') }}</span>
        </label>
        <label class="sr-only" for="brand_hex">{{ __('settings.brand_hex') }}</label>
        <input id="brand_hex" name="brand_color" type="text" value="{{ $value }}" x-model="typed" x-on:input="typedChanged()" maxlength="7" spellcheck="false" class="input w-32 font-mono uppercase" placeholder="#2F6F62" :aria-invalid="bad" @error('brand_color') aria-describedby="brand_hex_error" @enderror>
        <button type="button" class="link text-sm" x-on:click="pick(fallback)" x-show="hex !== fallback">{{ __('settings.brand_reset') }}</button>
    </div>
    <p x-show="bad" x-cloak class="field-error" role="alert">{{ __('settings.brand_invalid') }}</p>
    @error('brand_color')<p id="brand_hex_error" class="field-error" x-show="!bad" role="alert">{{ $message }}</p>@enderror
    <div class="flex flex-wrap items-center gap-3 rounded-xl bg-slate-50 p-4 ring-1 ring-slate-200 dark:bg-white/5 dark:ring-white/10" aria-live="polite">
        <span class="text-xs font-semibold text-slate-500">{{ __('settings.brand_preview') }}</span>
        <span class="btn btn-primary btn-sm pointer-events-none">{{ __('settings.brand_sample_button') }}</span>
        <span class="link text-sm">{{ __('settings.brand_sample_link') }}</span>
        <span class="rounded-full bg-brand-100 px-2.5 py-0.5 text-xs font-semibold text-brand-700">{{ __('settings.brand_sample_chip') }}</span>
    </div>
    <p x-show="adjusted" x-cloak class="rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-900 ring-1 ring-amber-200 dark:bg-amber-500/10 dark:text-amber-100 dark:ring-amber-500/30" data-brand-note><b x-text="@js(__('settings.brand_darkened')).replace(':hex', shown.toUpperCase())"></b> · {{ __('settings.brand_adjusted') }}</p>
    <p class="text-xs text-slate-500">{{ __('settings.brand_help') }}</p>
</div>
@once
<script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
    function brandPicker(start, fallback, saved) {
        const rgb = (h) => [1, 3, 5].map((i) => parseInt(h.slice(i, i + 2), 16));
        const mix = (a, b, t) => { const x = rgb(a), y = rgb(b); return '#' + x.map((v, i) => Math.round(v + (y[i] - v) * t).toString(16).padStart(2, '0')).join('') };
        const lum = (h) => { const [r, g, b] = rgb(h).map((v) => { v /= 255; return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4 }); return 0.2126 * r + 0.7152 * g + 0.0722 * b };
        const con = (a, b) => { const l1 = lum(a), l2 = lum(b); return (Math.max(l1, l2) + 0.05) / (Math.min(l1, l2) + 0.05) };
        const base = (h) => { let c = h.toLowerCase(), adj = false; for (let i = 0; i < 25 && (con('#ffffff', c) < 4.5 || con(c, '#f7f7f5') < 4.5); i++) { c = mix(c, '#000000', 0.08); adj = true } return [c, adj] };
        return {
            hex: /^#[0-9a-fA-F]{6}$/.test(start) ? start.toLowerCase() : saved, typed: start.toUpperCase(), fallback, bad: !/^#[0-9a-fA-F]{6}$/.test(start), adjusted: false, shown: start, el: null,
            init() { this.el = document.createElement('style'); document.head.appendChild(this.el); this.apply() },
            pick(h) { this.hex = h.toLowerCase(); this.typed = h.toUpperCase(); this.bad = false; this.apply(); this.$dispatch('input') },
            typedChanged() { let v = this.typed.trim(); if (v && v[0] !== '#') v = '#' + v; if (/^#[0-9a-fA-F]{6}$/.test(v)) { this.bad = false; this.typed = v.toUpperCase(); this.hex = v.toLowerCase(); this.apply() } else { this.bad = v.length >= 7 || v.length === 0 || /[^#0-9a-fA-F]/.test(v) } },
            apply() {
                const [b, adj] = base(this.hex); this.adjusted = adj; this.shown = b;
                const s = { 50: mix(b, '#ffffff', 0.93), 100: mix(b, '#ffffff', 0.86), 200: mix(b, '#ffffff', 0.7), 300: mix(b, '#ffffff', 0.52), 400: mix(b, '#ffffff', 0.32), 500: mix(b, '#ffffff', 0.14), 600: b, 700: mix(b, '#000000', 0.18), 800: mix(b, '#000000', 0.34), 900: mix(b, '#000000', 0.48), 950: mix(b, '#000000', 0.62) };
                this.el.textContent = ':root:not(.dark) { ' + Object.entries(s).map(([k, v]) => `--color-brand-${k}: ${v};`).join(' ') + ' }';
            },
        };
    }
</script>
@endonce
