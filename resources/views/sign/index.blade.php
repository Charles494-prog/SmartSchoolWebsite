<!DOCTYPE html>
<html lang="en" class="h-full bg-slate-50">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#24392f">
    <title>Sign Mode · {{ \App\Models\Setting::get('school_name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="h-full font-sans text-slate-800 antialiased">
<main class="mx-auto flex min-h-full max-w-3xl flex-col px-4 py-6 sm:py-10"
      x-data="signMode(@js($items))" x-on:keydown.window="key($event)">
    <header class="flex items-center gap-4">
        <a href="{{ route('dashboard') }}" class="btn min-h-11">Exit</a>
        <div class="min-w-0 flex-1">
            <h1 class="text-2xl font-bold text-slate-900">Sign Mode</h1>
            <p class="text-sm text-slate-600"><span x-text="done"></span> of <span x-text="total"></span> done</p>
        </div>
        <button type="button" class="btn min-h-11" x-show="left.length > 1" x-on:click="approveAll()" :disabled="busy">Approve all <span x-text="left.length"></span></button>
    </header>
    <div class="mt-4 h-1.5 overflow-hidden rounded-sm bg-slate-200"><div class="h-full bg-brand-600 transition-[width]" :style="`width: ${total ? done / total * 100 : 0}%`"></div></div>

    <template x-if="current">
        <section class="mt-8 flex-1" aria-live="polite">
            <p class="text-sm font-semibold text-slate-500" x-text="current.kind"></p>
            <h2 class="mt-1 text-3xl font-bold text-slate-900" x-text="current.title"></h2>
            <p class="mt-2 text-slate-600" x-text="current.meta"></p>
            <dl class="mt-6 grid grid-cols-3 overflow-hidden rounded-lg border border-slate-200 bg-white">
                <template x-for="(f, i) in current.facts" :key="i">
                    <div class="px-4 py-3" :class="i && 'border-l border-slate-200'"><dt class="text-xs text-slate-500" x-text="f[0]"></dt><dd class="text-2xl font-bold tabular-nums" x-text="f[1]"></dd></div>
                </template>
            </dl>
            <a :href="current.url" class="mt-3 inline-block text-sm link">Open the full details</a>

            <div class="mt-8 grid gap-3 sm:grid-cols-2">
                <button type="button" class="btn btn-primary min-h-16 text-base" x-on:click="decide('approve')" :disabled="busy">Approve <kbd class="ml-2 rounded-sm bg-white/15 px-1.5 text-xs">A</kbd></button>
                <button type="button" class="btn min-h-16 text-base" x-on:click="returning = true" :disabled="busy">Return to teacher <kbd class="ml-2 rounded-sm bg-slate-100 px-1.5 text-xs">R</kbd></button>
            </div>
            <form x-show="returning" x-cloak class="mt-4" x-on:submit.prevent="decide('return')">
                <label class="label" for="why">What needs fixing?</label>
                <textarea id="why" x-model="remarks" x-ref="why" class="input" rows="3" maxlength="500" required placeholder="e.g. 3 students are missing the quarterly exam score."></textarea>
                <div class="mt-2 flex gap-2"><button class="btn btn-primary min-h-11" :disabled="busy || !remarks.trim()">Send back</button><button type="button" class="btn min-h-11" x-on:click="returning = false">Cancel</button></div>
            </form>
            <p class="mt-6 text-xs text-slate-500">Keys: A approve · R return · J next · K previous · Esc exit</p>
            <p x-show="error" x-cloak class="field-error mt-3" role="alert" x-text="error"></p>
        </section>
    </template>
    <section x-show="!current" x-cloak class="mt-16 text-center">
        <h2 class="text-2xl font-bold">Nothing waiting for you</h2>
        <p class="mt-2 text-slate-600">New items appear here when teachers submit grades.</p>
        <a href="{{ route('dashboard') }}" class="btn btn-primary mt-6 min-h-11">Back to home</a>
    </section>
</main>
<script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
document.addEventListener('alpine:init', () => {
    Alpine.data('signMode', (items) => ({
        items, i: 0, total: items.length, done: 0, busy: false, returning: false, remarks: '', error: '',
        get left() { return this.items; },
        get current() { return this.items[this.i] || null; },
        token() { return document.querySelector('meta[name=csrf-token]')?.content || '{{ csrf_token() }}'; },
        async send(item, action, remarks) {
            const body = new FormData();
            body.append('_token', this.token()); body.append('action', action); body.append('_idem', crypto.randomUUID ? crypto.randomUUID() : String(Date.now()) + Math.random());
            if (remarks) body.append('remarks', remarks);
            const r = await fetch(item.action, { method: 'POST', body, headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' }, credentials: 'same-origin' });
            if (!r.ok) throw new Error(r.status === 403 ? 'You can no longer act on this item.' : 'Not saved. Check the connection and try again.');
        },
        async decide(action) {
            if (!this.current || this.busy) return;
            this.busy = true; this.error = '';
            try {
                await this.send(this.current, action, action === 'return' ? this.remarks : '');
                this.items.splice(this.i, 1); this.done++; this.returning = false; this.remarks = '';
                if (this.i >= this.items.length) this.i = Math.max(0, this.items.length - 1);
            } catch (e) { this.error = e.message; } finally { this.busy = false; }
        },
        async approveAll() {
            if (!(await window.confirmDialog({ body: 'Approve all ' + this.items.length + ' items?', verb: 'Approve all', tone: 'neutral' }))) return;
            while (this.items.length && !this.error) { this.i = 0; await this.decide('approve'); }
        },
        key(e) {
            if (['TEXTAREA', 'INPUT'].includes(e.target.tagName)) { if (e.key === 'Escape') this.returning = false; return; }
            const k = e.key.toLowerCase();
            if (k === 'a') this.decide('approve');
            else if (k === 'r') { this.returning = true; this.$nextTick(() => this.$refs.why?.focus()); }
            else if (k === 'j') this.i = Math.min(this.i + 1, this.items.length - 1);
            else if (k === 'k') this.i = Math.max(this.i - 1, 0);
            else if (k === 'escape') location.href = @js(route('dashboard'));
        },
    }));
});
</script>
<x-feedback />
</body>
</html>
