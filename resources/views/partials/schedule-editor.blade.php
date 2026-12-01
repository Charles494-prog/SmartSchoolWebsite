{{-- Phase 6: schedule editor (name, day, period length, ordered breaks, live timeline). Saves with fetch to JSON
     endpoints so it also works inside the setup wizard form; its inputs have no name attribute on purpose.
     Needs: $levels, $templates. --}}
@php
    $tplJson = $templates->map(fn ($t) => [
        'id' => $t->id, 'name' => $t->name, 'day_start' => substr($t->day_start, 0, 5), 'day_end' => substr($t->day_end, 0, 5),
        'period_minutes' => (int) $t->period_minutes, 'is_default' => (bool) $t->is_default,
        'used' => \App\Services\ClassSchedules::usedBy($t),
        'breaks' => array_map(fn ($b) => ['label' => $b['label'], 'start_time' => $b['start_time'], 'duration_minutes' => $b['duration_minutes']], \App\Services\SchoolDay::normalizeBreaks($t->breaks ?? [])),
    ])->values();
    $lvlJson = $levels->map(fn ($g) => ['id' => $g->id, 'name' => $g->name, 'template' => $g->session_template_id])->values();
@endphp
<section class="rounded-xl border border-slate-200 p-4 dark:border-white/10" data-testid="schedule-editor"
    x-data="{
        list: @js($tplJson), levels: @js($lvlJson), sel: 0, f: null, applyTo: 'all', levelId: '', busy: false, errors: [],
        urls: { store: @js(route('schedule-templates.store')), base: @js(url('/settings/schedule-templates')) },
        init() { this.pick(0) },
        blank() { return { id: null, name: @js(__('schedule.new')), day_start: '07:30', day_end: '16:00', period_minutes: 60, breaks: [], used: 0, is_default: false } },
        pick(i) { this.sel = i; const t = this.list[i] || this.blank(); this.f = JSON.parse(JSON.stringify(t)); this.applyTo = 'all'; this.levelId = ''; this.errors = [] },
        startNew() { this.sel = -1; this.f = this.blank(); this.errors = [] },
        m(t) { const [h, mi] = String(t || '0:0').split(':').map(Number); return h * 60 + (mi || 0) },
        hm(n) { return String(Math.floor(n / 60)).padStart(2, '0') + ':' + String(n % 60).padStart(2, '0') },
        ampm(t) { let [h, mi] = t.split(':').map(Number); const s = h >= 12 ? 'PM' : 'AM'; h = h % 12 || 12; return h + ':' + String(mi).padStart(2, '0') + ' ' + s },
        sorted() { return [...this.f.breaks].filter(b => b.start_time && b.duration_minutes > 0).sort((a, b) => this.m(a.start_time) - this.m(b.start_time)) },
        addBreak(label, mins) {
            const last = this.sorted().at(-1);
            const at = last ? this.m(last.start_time) + Number(last.duration_minutes) + Number(this.f.period_minutes) : this.m(this.f.day_start) + 2 * Number(this.f.period_minutes);
            this.f.breaks.push({ label, start_time: this.hm(Math.min(at, this.m(this.f.day_end) - mins)), duration_minutes: mins });
        },
        segments() {
            const len = Math.max(15, Number(this.f.period_minutes) || 60), end = this.m(this.f.day_end), out = [];
            const br = this.sorted().map(b => [this.m(b.start_time), this.m(b.start_time) + Number(b.duration_minutes), b.label]);
            let at = this.m(this.f.day_start), n = 0;
            while (at + len <= end) {
                const hit = br.find(b => at < b[1] && at + len > b[0]);
                if (hit) { if (at < hit[0]) out.push({ kind: 'gap', from: at, to: hit[0] }); out.push({ kind: 'break', from: hit[0], to: hit[1], label: hit[2] }); at = Math.max(hit[1], at); br.splice(br.indexOf(hit), 1); continue }
                out.push({ kind: 'period', from: at, to: at + len, label: ++n }); at += len;
            }
            br.filter(b => b[0] >= at && b[1] <= end).forEach(b => out.push({ kind: 'break', from: b[0], to: b[1], label: b[2] }));
            return out;
        },
        pct(n) { const s = this.m(this.f.day_start), e = this.m(this.f.day_end); return e > s ? ((n - s) / (e - s)) * 100 : 0 },
        usedText() { return @js(__('schedule.used_by', ['n' => '__N__'])).replace('__N__', this.f.used) },
        async send(method, url, body) {
            const r = await fetch(url, { method, headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '' }, body: body ? JSON.stringify(body) : null });
            const j = await r.json().catch(() => ({}));
            if (!r.ok) { this.errors = j.errors ? Object.values(j.errors).flat() : [j.message || @js(__('schedule.error'))]; throw new Error('save failed') }
            return j;
        },
        done(msg) { window.feedback?.success(msg); setTimeout(() => location.reload(), 900) },
        async save() {
            if (this.busy) return;
            if (this.f.id && this.applyTo === 'all' && this.f.used > 1) {
                const ok = await window.confirmDialog({ title: @js(__('schedule.confirm_all_title')), body: @js(__('schedule.confirm_all_body', ['n' => '__N__'])).replace('__N__', this.f.used), verb: @js(__('schedule.confirm_all_verb')), tone: 'neutral' });
                if (!ok) return;
            }
            this.busy = true; this.errors = [];
            const body = { name: this.f.name, day_start: this.f.day_start, day_end: this.f.day_end, period_minutes: Number(this.f.period_minutes), breaks: this.sorted().map(b => ({ label: b.label, start_time: b.start_time, duration_minutes: Number(b.duration_minutes) })), apply_to: this.applyTo, level_id: this.levelId || null };
            try { const j = this.f.id ? await this.send('PUT', this.urls.base + '/' + this.f.id, body) : await this.send('POST', this.urls.store, body); this.done(j.ok) } catch (e) {} finally { this.busy = false }
        },
        async dup() { try { const j = await this.send('POST', this.urls.base + '/' + this.f.id + '/duplicate'); this.done(j.ok) } catch (e) {} },
        async del() {
            if (!await window.confirmDialog({ body: @js(__('schedule.delete_confirm')), verb: @js(__('schedule.delete_verb')) })) return;
            try { const j = await this.send('DELETE', this.urls.base + '/' + this.f.id); this.done(j.ok) } catch (e) {}
        },
    }">
    <div class="flex flex-wrap items-start justify-between gap-2">
        <div class="min-w-0">
            <h3 class="text-sm font-semibold text-slate-900">{{ __('schedule.editor_title') }}</h3>
            <p class="muted mt-1">{{ __('schedule.editor_help') }}</p>
        </div>
        <button type="button" class="btn min-h-11" x-on:click="startNew()">{{ __('schedule.new') }}</button>
    </div>

    <div class="mt-3 flex flex-wrap gap-2" role="tablist" aria-label="{{ __('schedule.editor_title') }}">
        <template x-for="(t, i) in list" :key="t.id">
            <button type="button" role="tab" class="btn btn-sm min-h-11" :aria-selected="sel === i" :class="sel === i ? 'btn-primary' : ''" x-on:click="pick(i)" x-text="t.name"></button>
        </template>
    </div>

    <template x-if="f">
        <div class="mt-4 space-y-4">
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <label class="block sm:col-span-2 lg:col-span-1"><span class="label">{{ __('schedule.name') }}</span><input x-model="f.name" maxlength="60" class="input min-h-11"></label>
                <label class="block"><span class="label">{{ __('schedule.day_start') }}</span><input type="time" x-model="f.day_start" class="input min-h-11"></label>
                <label class="block"><span class="label">{{ __('schedule.day_end') }}</span><input type="time" x-model="f.day_end" class="input min-h-11"></label>
                <label class="block"><span class="label">{{ __('schedule.period') }}</span><input type="number" min="15" max="180" step="5" x-model.number="f.period_minutes" class="input min-h-11"></label>
            </div>

            <fieldset>
                <legend class="label">{{ __('schedule.breaks') }}</legend>
                <p x-show="f.breaks.length === 0" class="muted">{{ __('schedule.no_breaks') }}</p>
                <ol class="space-y-2">
                    <template x-for="(b, i) in f.breaks" :key="i">
                        <li class="grid grid-cols-[1fr_auto] gap-2 rounded-md border border-slate-200 p-2 sm:grid-cols-[2fr_1fr_1fr_auto] dark:border-white/10">
                            <label class="col-span-2 block sm:col-span-1"><span class="sr-only">{{ __('schedule.break_label') }}</span><input x-model="b.label" maxlength="40" class="input min-h-11" placeholder="{{ __('schedule.break_label') }}"></label>
                            <label class="block"><span class="sr-only">{{ __('schedule.break_start') }}</span><input type="time" x-model="b.start_time" class="input min-h-11"></label>
                            <label class="block"><span class="sr-only">{{ __('schedule.break_minutes') }}</span><input type="number" min="5" max="240" step="5" x-model.number="b.duration_minutes" class="input min-h-11"></label>
                            <button type="button" class="btn min-h-11 min-w-11" x-on:click="f.breaks.splice(i, 1)" aria-label="{{ __('schedule.remove_break') }}"><x-icon name="x" class="h-4 w-4" /></button>
                        </li>
                    </template>
                </ol>
                <div class="mt-2 flex flex-wrap gap-2">
                    <button type="button" class="btn btn-sm min-h-11" x-on:click="addBreak(@js(__('schedule.recess')), 20)">{{ __('schedule.add_recess') }}</button>
                    <button type="button" class="btn btn-sm min-h-11" x-on:click="addBreak(@js(__('schedule.lunch')), 60)">{{ __('schedule.add_lunch') }}</button>
                    <button type="button" class="btn btn-sm min-h-11" x-on:click="addBreak(@js(__('schedule.break_label')), 15)">{{ __('schedule.add_break') }}</button>
                </div>
            </fieldset>

            <div>
                <p class="label">{{ __('schedule.timeline') }}</p>
                <div class="relative h-10 overflow-hidden rounded-md bg-slate-100 dark:bg-white/5" aria-hidden="true">
                    <template x-for="s in segments()">
                        <div class="absolute inset-y-0 border-r border-white text-[10px] leading-10 overflow-hidden text-center dark:border-slate-900"
                             :class="s.kind === 'period' ? 'bg-brand-600/80 text-white' : (s.kind === 'break' ? 'bg-amber-300 text-amber-950' : 'bg-transparent')"
                             :style="`left:${pct(s.from)}%;width:${pct(s.to) - pct(s.from)}%`" x-text="s.kind === 'period' ? s.label : (s.label || '')"></div>
                    </template>
                </div>
                <div class="mt-1 flex justify-between text-xs text-slate-500 tabular-nums"><span x-text="ampm(f.day_start)"></span><span x-text="ampm(f.day_end)"></span></div>
                <details class="mt-2">
                    <summary class="min-h-11 cursor-pointer py-2 text-sm font-medium">{{ __('schedule.periods') }}</summary>
                    <ol class="grid gap-1 text-sm tabular-nums sm:grid-cols-2">
                        <template x-for="s in segments().filter(x => x.kind !== 'gap')">
                            <li :class="s.kind === 'break' ? 'text-amber-800 dark:text-amber-200' : ''" x-text="(s.kind === 'period' ? @js(__('schedule.period_word')) + ' ' + s.label : s.label) + ': ' + ampm(hm(s.from)) + ' – ' + ampm(hm(s.to))"></li>
                        </template>
                    </ol>
                    <p x-show="segments().every(x => x.kind !== 'period')" class="muted">{{ __('schedule.no_periods') }}</p>
                </details>
            </div>

            <fieldset x-show="f.id && f.used > 1" class="rounded-md bg-slate-50 p-3 dark:bg-white/5">
                <legend class="text-sm font-semibold" x-text="usedText()"></legend>
                <label class="flex min-h-11 items-center gap-2 text-sm"><input type="radio" value="all" x-model="applyTo"> {{ __('schedule.apply_all') }}</label>
                <label class="flex min-h-11 items-center gap-2 text-sm"><input type="radio" value="level" x-model="applyTo"> {{ __('schedule.apply_one') }}</label>
                <label x-show="applyTo === 'level'" class="mt-1 block max-w-xs"><span class="label">{{ __('schedule.apply_level') }}</span>
                    <select x-model="levelId" class="input min-h-11">
                        <option value="">—</option>
                        <template x-for="l in levels.filter(l => l.template === f.id || (f.is_default && !l.template))" :key="l.id"><option :value="l.id" x-text="l.name"></option></template>
                    </select>
                </label>
            </fieldset>
            <p x-show="f.id && f.used <= 1" class="muted" x-text="usedText()"></p>

            <ul x-show="errors.length" role="alert" class="rounded-md bg-red-50 p-3 text-sm text-red-800 dark:bg-red-500/10 dark:text-red-200">
                <template x-for="e in errors"><li x-text="e"></li></template>
            </ul>

            <div class="flex flex-wrap gap-2">
                <button type="button" class="btn btn-primary min-h-11" x-on:click="save()" :disabled="busy || (applyTo === 'level' && !levelId)" x-text="busy ? @js(__('schedule.saving')) : @js(__('schedule.save'))"></button>
                <button type="button" class="btn min-h-11" x-show="f.id" x-on:click="dup()">{{ __('schedule.duplicate') }}</button>
                <button type="button" class="btn btn-danger min-h-11" x-show="f.id && !f.is_default && f.used === 0" x-on:click="del()">{{ __('schedule.delete') }}</button>
            </div>
        </div>
    </template>
</section>
