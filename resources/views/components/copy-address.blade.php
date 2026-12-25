@props(['address', 'label'])
<div {{ $attributes }} x-data="{
    state: '',
    old() {
        const box = document.createElement('textarea');
        box.value = @js($address);
        box.setAttribute('readonly', '');
        box.style.position = 'fixed';
        box.style.opacity = '0';
        document.body.append(box);
        box.select();
        const ok = document.execCommand('copy');
        box.remove();
        return ok;
    },
    async copy() {
        let ok = false;
        try { await navigator.clipboard.writeText(@js($address)); ok = true; } catch (e) { ok = this.old(); }
        this.state = ok ? 'copied' : 'failed';
        setTimeout(() => this.state = '', 4000);
    },
}">
    <p class="text-sm text-slate-600 dark:text-slate-400">{{ $label }}</p>
    <div class="mt-1 flex items-center gap-2">
        <code class="min-w-0 flex-1 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 font-mono text-sm break-all text-slate-900 select-all dark:border-white/10 dark:bg-white/5 dark:text-white" data-testid="phone-address">{{ $address }}</code>
        <button type="button" class="btn min-h-11 shrink-0" x-on:click="copy()"><span x-text="state === 'copied' ? @js(__('mobile.copied')) : @js(__('mobile.copy'))">{{ __('mobile.copy') }}</span></button>
    </div>
    <p class="mt-1 text-sm text-slate-600 dark:text-slate-400" role="status" x-show="state === 'failed'" x-cloak>{{ __('mobile.copy_failed') }}</p>
</div>
