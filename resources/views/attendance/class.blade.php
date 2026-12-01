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
        <form method="post" action="{{ route('class-attendance.save', $class) }}" class="card p-0" data-offline-queue="Class attendance" x-data="checklist(@js($rows))" x-on:submit="if (busy) { $event.preventDefault(); return } busy = true">@csrf
            <input type="hidden" name="taken_on" value="{{ today()->toDateString() }}">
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
                <p class="px-4 pt-3 text-xs text-slate-500 sm:px-6">{{ __('attendance.tap_to_change') }}: {{ collect(['present', 'late', 'absent', 'excused'])->map(fn ($k) => __('attendance.status.'.$k))->join(' → ') }}</p>
                <ul class="divide-y divide-slate-100 dark:divide-white/5">
                    <template x-for="s in rows" :key="s.id">
                        <li class="flex items-center gap-3 px-4 py-2 sm:px-6" x-show="visible(s)">
                            <input type="hidden" :name="`status[${s.id}]`" :value="s.status" :disabled="!s.status || s.status === orig[s.id]">
                            <div class="min-w-0 flex-1">
                                <div class="truncate font-medium" x-text="s.name"></div>
                                <div class="text-xs text-slate-500" x-show="s.scanned" x-text="'scanned ' + s.scanned"></div>
                            </div>
                            <span class="text-xs font-medium text-amber-700 dark:text-amber-300" x-show="s.status !== orig[s.id]" x-cloak>•<span class="sr-only">unsaved</span></span>
                            <button type="button" class="inline-flex min-h-11 min-w-28 items-center justify-center gap-2 rounded-lg border px-3 text-sm font-semibold" :class="tone[s.status || 'none']" x-on:click="cycle(s)" :aria-label="s.name + ': ' + labels[s.status || 'none'] + '. ' + @js(__('attendance.tap_to_change'))">
                                <span class="h-2 w-2 rounded-full bg-current" aria-hidden="true"></span><span x-text="labels[s.status || 'none']"></span>
                            </button>
                        </li>
                    </template>
                </ul>
                <p class="px-6 py-6 text-center text-sm text-slate-500" x-show="!rows.some((s) => visible(s))" x-cloak>{{ __('attendance.no_match') }}</p>
            @endif
            <div class="flex flex-wrap items-center gap-4 border-t border-slate-200 px-4 py-4 sm:px-6 dark:border-white/10">
                <x-field name="blank_absent" type="checkbox" label="Mark students left blank as absent" />
                <x-field name="close" type="checkbox" label="Close the session" />
                <span class="text-sm font-medium text-amber-700 dark:text-amber-300" x-show="changed()" x-cloak role="status" x-text="unsavedLabel()"></span>
                <button class="btn btn-primary ml-auto min-h-11" :disabled="busy" :aria-busy="busy"><span x-text="busy ? @js(__('attendance.saving')) : @js(__('attendance.save'))">{{ __('attendance.save') }}</span></button>
            </div>
        </form>
        <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
            function checklist(rows) {
                const order = [null, 'present', 'late', 'absent', 'excused'];
                return {
                    rows, q: '', filter: '', busy: false, labels: @js(__('attendance.status')),
                    orig: Object.fromEntries(rows.map((s) => [s.id, s.status])),
                    unsavedLabels: @js([__('attendance.unsaved', ['count' => 1]), __('attendance.unsaved', ['count' => 2])]),
                    tone: { none: 'border-slate-300 text-slate-600 dark:border-white/20 dark:text-slate-300', present: 'border-emerald-600 text-emerald-800 dark:text-emerald-300', late: 'border-amber-600 text-amber-800 dark:text-amber-300', absent: 'border-rose-600 text-rose-700 dark:text-rose-300', excused: 'border-sky-600 text-sky-800 dark:text-sky-300' },
                    init() { window.addEventListener('beforeunload', (e) => { if (this.changed() && !this.busy) e.preventDefault() }) },
                    cycle(s) { const i = order.indexOf(s.status); s.status = order[(i + 1) % order.length] || 'present' },
                    allPresent() { this.rows.forEach((s) => { if (!s.status) s.status = 'present' }) },
                    visible(s) { const q = this.q.trim().toLowerCase(); return (!q || s.name.toLowerCase().includes(q)) && (!this.filter || (s.status || 'none') === this.filter) },
                    changed() { return this.rows.filter((s) => s.status !== this.orig[s.id]).length },
                    unsavedLabel() { const n = this.changed(); return n === 1 ? this.unsavedLabels[0] : this.unsavedLabels[1].replace('2', n) },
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
