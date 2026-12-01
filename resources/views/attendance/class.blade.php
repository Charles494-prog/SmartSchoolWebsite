<x-layouts.app :title="'Attendance · '.$class->subject->name">
    <a href="{{ \App\Support\School::allows('classwork') ? route('assignments.class', $class) : route('gradebook.show', $class) }}" class="link"><x-icon name="arrow-left" class="mr-1 inline h-4 w-4" />{{ $class->subject->name }}</a>
    <div class="mt-2 mb-6">
        <h1 class="h1">Take attendance</h1>
        <p class="muted">{{ $class->subject->name }} · {{ $class->section->label() }} · {{ now()->format('l, M j, Y') }}</p>
    </div>


    @if(! $session)
        <form method="post" action="{{ route('class-attendance.start', $class) }}" class="card max-w-2xl" x-data="{ mode: 'manual', busy: false }" x-on:submit="busy = true">@csrf
            <h2 class="h2">Start this class's attendance</h2>
            <p class="muted mt-1">Students who arrive within the grace period after you start are marked present, not late.</p>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <label class="block"><span class="label">Grace period (minutes)</span><input type="number" name="grace_minutes" min="0" max="60" value="{{ old('grace_minutes', $grace) }}" class="input min-h-11"></label>
                <fieldset><legend class="label">How</legend>
                    <div class="grid grid-cols-2 gap-2">
                        @foreach(['manual' => 'Checklist', 'qr' => 'QR scanning'] as $v => $l)
                            <label class="flex min-h-11 cursor-pointer items-center gap-2 rounded-md border px-3" :class="mode === '{{ $v }}' ? 'border-brand-600 ring-1 ring-brand-600' : 'border-slate-200 dark:border-white/10'"><input type="radio" name="mode" value="{{ $v }}" x-model="mode"> {{ $l }}</label>
                        @endforeach
                    </div>
                </fieldset>
            </div>
            <button class="btn btn-primary mt-5 min-h-11" :disabled="busy">Start now</button>
        </form>
    @else
@php
            $rows = $students->map(fn ($st) => ['id' => $st->id, 'name' => $st->full_name, 'status' => old('status.'.$st->id, $records[$st->id]->status ?? null),
                'scanned' => ($records[$st->id]->method ?? null) === 'qr' ? ampm(substr((string) $records[$st->id]->time_in, 0, 5)) : null])->values();
        @endphp
        <div class="card p-0" x-data="checklist(@js($rows), @js(route('class-attendance.save', $class)))">
            <div class="flex flex-wrap items-center gap-3 border-b border-slate-200 px-4 py-4 sm:px-6 dark:border-white/10">
                <p class="flex-1 text-sm">Started {{ ampm($session->started_at->format('H:i')) }} · late after <b>{{ ampm($session->lateAfter()->format('H:i')) }}</b> ({{ $session->grace_minutes }} min grace)</p>
                <a href="{{ route('attendance.scan', ['class' => $class->id]) }}" class="btn min-h-11"><x-icon name="qr" class="h-4 w-4" /> Open QR scanner</a>
            </div>
            @error('status')<p class="field-error px-4 pt-3 sm:px-6" role="alert">{{ $message }}</p>@enderror
            @if($students->isEmpty())
                <x-empty icon="users" title="No students in this section yet" text="Students appear here once they are enrolled in {{ $class->section->label() }}." />
            @else
                <div class="flex flex-wrap items-center gap-2 border-b border-slate-200 px-4 py-3 sm:px-6 dark:border-white/10">
                    <label class="min-w-48 flex-1"><span class="sr-only">{{ __('attendance.search') }}</span><input type="search" x-model="q" class="input min-h-11 text-sm" placeholder="{{ __('attendance.search') }}"></label>
                    <label><span class="sr-only">Filter</span><select x-model="filter" class="input min-h-11 w-auto text-sm">
                        <option value="">{{ __('attendance.filter_all') }}</option>
                        @foreach(['none', 'present', 'late', 'absent', 'excused'] as $k)<option value="{{ $k }}">{{ __('attendance.status.'.$k) }}</option>@endforeach
                    </select></label>
                    <button type="button" class="btn min-h-11" x-on:click="allPresent()">{{ __('attendance.mark_all_present') }}</button>
                </div>
                <p class="px-4 pt-3 text-xs text-slate-500 sm:px-6">{{ __('attendance.autosave_hint') }}</p>
                <ul class="divide-y divide-slate-100 dark:divide-white/5">
                    <template x-for="s in rows" :key="s.id">
                        <li class="flex flex-col gap-2 px-4 py-3 sm:flex-row sm:items-center sm:gap-3 sm:px-6" x-show="visible(s)">
                            <div class="min-w-0 flex-1">
                                <div class="truncate font-medium" x-text="s.name"></div>
                                <div class="text-xs text-slate-500" x-show="s.scanned" x-text="'scanned ' + s.scanned"></div>
                            </div>
                            <span class="min-w-16 text-xs font-medium" role="status" aria-live="polite">
                                <span class="text-slate-500" x-show="s.state === 'saving'" x-cloak>{{ __('attendance.saving') }}</span>
                                <span class="inline-flex items-center gap-1 text-emerald-700 dark:text-emerald-300" x-show="s.state === 'saved'" x-cloak><x-icon name="check" class="h-3.5 w-3.5" />{{ __('attendance.autosaved') }}</span>
                                <span class="text-amber-700 dark:text-amber-300" x-show="s.state === 'queued'" x-cloak>{{ __('attendance.queued_tap') }}</span>
                                <button type="button" class="text-left text-rose-700 underline dark:text-rose-300" x-show="s.state === 'error'" x-cloak x-on:click="save([s])">{{ __('attendance.save_failed') }}</button>
                            </span>
                            <div class="grid grid-cols-4 gap-1 sm:flex" role="radiogroup" :aria-label="s.name">
                                <template x-for="k in keys" :key="k">
                                    <button type="button" role="radio" :aria-checked="s.status === k" x-on:click="set(s, k)"
                                        class="inline-flex min-h-11 min-w-11 items-center justify-center gap-1.5 rounded-lg border px-2.5 text-sm font-semibold transition-colors sm:min-w-24"
                                        :class="s.status === k ? on[k] : 'border-slate-200 text-slate-500 hover:bg-slate-50 dark:border-white/10 dark:text-slate-400 dark:hover:bg-white/5'">
                                        <span x-html="icons[k]" aria-hidden="true"></span><span x-text="labels[k]"></span>
                                    </button>
                                </template>
                            </div>
                        </li>
                    </template>
                </ul>
                <p class="px-6 py-6 text-center text-sm text-slate-500" x-show="!rows.some((s) => visible(s))" x-cloak>{{ __('attendance.no_match') }}</p>
            @endif
            <form method="post" action="{{ route('class-attendance.save', $class) }}" class="flex flex-wrap items-center gap-4 border-t border-slate-200 px-4 py-4 sm:px-6 dark:border-white/10" x-ref="end" data-offline-queue="Class attendance"
                x-on:submit.prevent="if (!busy && await confirmEnd()) { busy = true; $el.submit() }">@csrf
                <input type="hidden" name="taken_on" value="{{ today()->toDateString() }}">
                <input type="hidden" name="close" value="1">
                <x-field name="blank_absent" type="checkbox" label="Mark students left blank as absent" />
                <p class="basis-full text-xs text-slate-500 sm:order-last">{{ __('attendance.end_help') }}</p>
                <button class="btn ml-auto min-h-11" :disabled="busy || pending()" :aria-busy="busy">{{ __('attendance.end') }}</button>
            </form>
        </div>
        <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
            function checklist(rows, url) {
                const svg = (d) => `<svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">${d}</svg>`;
                return {
                    rows: rows.map((s) => ({ ...s, state: '' })), q: '', filter: '', busy: false, labels: @js(__('attendance.status')),
                    keys: ['present', 'late', 'absent', 'excused'],
                    icons: { present: svg('<path d="M20 6 9 17l-5-5"/>'), late: svg('<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>'), absent: svg('<path d="M18 6 6 18"/><path d="m6 6 12 12"/>'), excused: svg('<path d="M14.5 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7.5z"/><path d="M9 13h6M9 17h4"/>') },
                    on: { present: 'border-emerald-700 bg-emerald-700 text-white dark:border-emerald-500 dark:bg-emerald-600', late: 'border-amber-500 bg-amber-400 text-amber-950', absent: 'border-rose-700 bg-rose-700 text-white dark:border-rose-500 dark:bg-rose-600', excused: 'border-sky-700 bg-sky-700 text-white dark:border-sky-500 dark:bg-sky-600' },
                    init() { window.addEventListener('beforeunload', (e) => { if (this.pending()) e.preventDefault() }) },
                    pending() { return this.rows.some((s) => s.state === 'saving' || s.state === 'error') },
                    set(s, k) { if (s.status === k) return; s.status = k; this.save([s]) },
                    allPresent() { const list = this.rows.filter((s) => !s.status); list.forEach((s) => { s.status = 'present' }); if (list.length) this.save(list) },
                    async save(list) {
                        list.forEach((s) => { s.state = 'saving' });
                        const body = new FormData();
                        body.append('_token', @js(csrf_token()));
                        body.append('taken_on', @js(today()->toDateString()));
                        list.forEach((s) => body.append(`status[${s.id}]`, s.status));
                        try {
                            const r = await fetch(url, { method: 'POST', body, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                            list.forEach((s) => { s.state = r.ok ? 'saved' : 'error' });
                            if (r.ok) setTimeout(() => list.forEach((s) => { if (s.state === 'saved') s.state = '' }), 2000);
                        } catch (e) {
                            // No connection: keep the taps on this device; the outbox sends them when back online.
                            const box = Alpine.store('outbox');
                            if (box?.queue) {
                                const f = document.createElement('form');
                                f.action = url; f.dataset.offlineQueue = 'Class attendance';
                                for (const [k, v] of body.entries()) { const i = document.createElement('input'); i.name = k; i.value = v; f.appendChild(i) }
                                box.queue(f);
                                list.forEach((s) => { s.state = 'queued' });
                            } else list.forEach((s) => { s.state = 'error' })
                        }
                    },
                    async confirmEnd() { return window.confirmDialog ? window.confirmDialog({ title: @js(__('attendance.end')), body: @js(__('attendance.end_help')), confirm: @js(__('attendance.end')) }) : window.confirm(@js(__('attendance.end_help'))) },
                    visible(s) { const q = this.q.trim().toLowerCase(); return (!q || s.name.toLowerCase().includes(q)) && (!this.filter || (s.status || 'none') === this.filter) },
                }
            }
        </script>
    @endif

    @if($recent->isNotEmpty())
        <section class="mt-8 max-w-2xl">
            <h2 class="h2 mb-2">Recent sessions</h2>
            <ul class="divide-y divide-slate-200 rounded-lg border border-slate-200 bg-white text-sm dark:divide-white/10 dark:border-white/10">
                @foreach($recent as $r)
                    <li class="flex items-center gap-3 px-4 py-3"><span class="flex-1">{{ $r->date->format('M j, Y') }} · {{ ampm($r->started_at->format('H:i')) }} · {{ $r->mode === 'qr' ? 'QR' : 'Checklist' }}</span><span class="text-slate-600">{{ $r->absent_count }} absent · {{ $r->late_count }} late</span>@if($r->isOpen())<span class="rounded-sm bg-amber-100 px-1.5 text-xs font-semibold text-amber-900">Open</span>@endif</li>
                @endforeach
            </ul>
        </section>
    @endif
</x-layouts.app>
