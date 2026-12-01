{{-- Phase 10: departments editor shared by the setup wizard (Roles part) and Manage → Departments.
     Saves with fetch to JSON endpoints so it also works inside the wizard form; inputs have no name attribute.
     Needs: $departments (Departments::list()), $people (Departments::people()). --}}
@php
    $deptJson = $departments->map(fn ($d) => ['id' => $d->id, 'name' => $d->name, 'kind' => $d->kind, 'subjects' => (int) ($d->subjects_count ?? $d->subjects()->count()), 'head' => $d->head_id])->values();
    $peopleJson = $people->map(fn ($p) => ['id' => $p->id, 'name' => $p->name])->values();
    $needs = \App\Services\Departments::needsDepartment();
    $kinds = \App\Models\Department::KINDS;
@endphp
<section class="space-y-4" data-testid="departments-editor"
    x-data="{
        list: @js($deptJson), people: @js($peopleJson), busy: false, error: '', newName: '', newKind: @js(array_key_first($kinds)),
        editing: null, editName: '', removing: null, moveTo: '', q: {}, open: null, active: 0,
        base: @js(url('/departments-manage')),
        async send(method, url, body) {
            this.error = '';
            const r = await fetch(url, { method, headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '' }, body: body ? JSON.stringify(body) : null });
            const j = await r.json().catch(() => ({}));
            if (!r.ok) { this.error = j.errors ? Object.values(j.errors).flat().join(' ') : (j.message || @js(__('departments.error'))); throw new Error('failed') }
            return j;
        },
        reload(msg) { window.feedback?.success(msg); setTimeout(() => location.reload(), 900) },
        name(id) { return (this.people.find(p => p.id === id) || {}).name || '' },
        matches(d) { const s = (this.q[d.id] || '').toLowerCase(); return this.people.filter(p => !s || p.name.toLowerCase().includes(s)).slice(0, 8) },
        multi() { const by = {}; this.list.filter(d => d.head).forEach(d => (by[d.head] ||= []).push(d.name)); return Object.entries(by).filter(([, n]) => n.length > 1).map(([id, n]) => ({ who: this.name(Number(id)), list: n.join(', ') })) },
        async add() { if (!this.newName.trim() || this.busy) return; this.busy = true; try { const j = await this.send('POST', this.base, { name: this.newName.trim(), kind: this.newKind }); this.reload(j.ok) } catch (e) {} finally { this.busy = false } },
        async rename(d) { try { const j = await this.send('PUT', this.base + '/' + d.id, { name: this.editName }); d.name = this.editName; this.editing = null; window.feedback?.success(j.ok) } catch (e) {} },
        async setHead(d, id) { try { const j = await this.send('PUT', this.base + '/' + d.id, { head_id: id }); d.head = id; this.q[d.id] = ''; this.open = null; window.feedback?.success(j.ok) } catch (e) {} },
        async move(i, by) { const j2 = i + by; if (j2 < 0 || j2 >= this.list.length) return; const a = this.list; [a[i], a[j2]] = [a[j2], a[i]]; try { const j = await this.send('POST', this.base + '/reorder', { ids: a.map(d => d.id) }); window.feedback?.success(j.ok) } catch (e) {} },
        async remove(d) {
            const ok = await window.confirmDialog({ title: @js(__('departments.remove_title', ['name' => '__N__'])).replace('__N__', d.name), body: @js(__('departments.remove_body', ['n' => '__C__'])).replace('__C__', d.subjects), verb: @js(__('departments.remove_verb')) });
            if (!ok) return;
            try { const j = await this.send('DELETE', this.base + '/' + d.id, { move_to: this.moveTo ? Number(this.moveTo) : null }); this.reload(j.ok) } catch (e) {}
        },
        async autoMap() { try { const j = await this.send('POST', this.base + '/auto-map'); this.reload(j.ok) } catch (e) {} },
        async assign(subjectId, deptId) { try { const j = await this.send('PUT', this.base + '/subjects/' + subjectId, { department_id: deptId ? Number(deptId) : null }); this.reload(j.ok) } catch (e) {} },
        key(e, d) {
            const m = this.matches(d);
            if (e.key === 'ArrowDown') { e.preventDefault(); this.open = d.id; this.active = Math.min(this.active + 1, m.length - 1) }
            else if (e.key === 'ArrowUp') { e.preventDefault(); this.active = Math.max(this.active - 1, 0) }
            else if (e.key === 'Enter') { e.preventDefault(); if (m[this.active]) this.setHead(d, m[this.active].id) }
            else if (e.key === 'Escape') { this.open = null }
        },
    }">
    <h3 class="text-sm font-semibold text-slate-900">{{ __('departments.title') }}</h3>
    <p class="muted">{{ __('departments.explain') }}</p>

    <div class="flex flex-wrap items-end gap-2 rounded-xl bg-slate-50 p-3 dark:bg-white/5">
        <label class="min-w-0 flex-1 basis-48"><span class="label">{{ __('departments.add_name') }}</span><input x-model="newName" maxlength="120" class="input min-h-11" x-on:keydown.enter.prevent="add()"></label>
        <label class="basis-40"><span class="label">{{ __('departments.kind') }}</span>
            <select x-model="newKind" class="input min-h-11">@foreach($kinds as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
        </label>
        <button type="button" class="btn btn-primary min-h-11" x-on:click="add()" :disabled="busy || !newName.trim()">{{ __('departments.add') }}</button>
    </div>

    <p x-show="error" x-cloak role="alert" class="rounded-md bg-red-50 p-3 text-sm text-red-800 dark:bg-red-500/10 dark:text-red-200" x-text="error"></p>
    <template x-for="w in multi()">
        <p role="status" class="rounded-md bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-500/10 dark:text-amber-200" data-testid="multi-head"
           x-text="@js(__('departments.multi_head', ['name' => '__W__', 'list' => '__L__'])).replace('__W__', w.who).replace('__L__', w.list)"></p>
    </template>

    <p x-show="list.length === 0" class="text-sm text-slate-600">{{ __('departments.empty') }}</p>
    <ol class="space-y-2">
        <template x-for="(d, i) in list" :key="d.id">
            <li class="rounded-xl border border-slate-200 p-3 dark:border-white/10">
                <div class="flex flex-wrap items-center gap-2">
                    <div class="min-w-0 flex-1 basis-48">
                        <template x-if="editing !== d.id">
                            <p class="text-sm font-medium text-slate-900"><span x-text="d.name"></span> <span class="font-normal text-slate-500" x-text="'· ' + @js(__('departments.subjects', ['n' => '__C__'])).replace('__C__', d.subjects)"></span></p>
                        </template>
                        <template x-if="editing === d.id">
                            <div class="flex flex-wrap gap-2">
                                <label class="min-w-0 flex-1"><span class="sr-only">{{ __('departments.name') }}</span><input x-model="editName" maxlength="120" class="input min-h-11" x-on:keydown.enter.prevent="rename(d)"></label>
                                <button type="button" class="btn btn-primary min-h-11" x-on:click="rename(d)">{{ __('departments.save') }}</button>
                                <button type="button" class="btn min-h-11" x-on:click="editing = null">{{ __('departments.cancel') }}</button>
                            </div>
                        </template>
                    </div>
                    <div class="flex gap-1">
                        <button type="button" class="btn btn-sm min-h-11 min-w-11" x-on:click="move(i, -1)" :disabled="i === 0" aria-label="{{ __('departments.move_up') }}"><x-icon name="chevron-up" class="h-4 w-4" /></button>
                        <button type="button" class="btn btn-sm min-h-11 min-w-11" x-on:click="move(i, 1)" :disabled="i === list.length - 1" aria-label="{{ __('departments.move_down') }}"><x-icon name="chevron-down" class="h-4 w-4" /></button>
                        <button type="button" class="btn btn-sm min-h-11" x-on:click="editing = d.id; editName = d.name">{{ __('departments.rename') }}</button>
                        <button type="button" class="btn btn-sm min-h-11" x-on:click="removing = removing === d.id ? null : d.id; moveTo = ''">{{ __('departments.remove') }}</button>
                    </div>
                </div>

                <div class="relative mt-2 max-w-md" x-on:click.outside="open === d.id && (open = null)">
                    <label class="label" :for="'head-' + d.id">{{ __('departments.head') }}</label>
                    <div class="flex gap-2">
                        <input :id="'head-' + d.id" type="text" role="combobox" autocomplete="off" class="input min-h-11" :aria-expanded="open === d.id" :aria-controls="'heads-' + d.id"
                               :placeholder="d.head ? name(d.head) : @js(__('departments.no_head'))" :aria-label="@js(__('departments.head_search'))"
                               x-model="q[d.id]" x-on:focus="open = d.id; active = 0" x-on:input="open = d.id; active = 0" x-on:keydown="key($event, d)">
                        <button type="button" class="btn min-h-11 min-w-11" x-show="d.head" x-on:click="setHead(d, null)" aria-label="{{ __('departments.clear_head') }}"><x-icon name="x" class="h-4 w-4" /></button>
                    </div>
                    <p class="mt-1 text-sm text-slate-700" x-show="d.head" x-text="name(d.head)"></p>
                    <ul x-show="open === d.id" x-cloak role="listbox" :id="'heads-' + d.id" class="absolute z-20 mt-1 max-h-64 w-full overflow-auto rounded-md border border-slate-200 bg-white shadow-lg dark:border-white/10 dark:bg-slate-900">
                        <template x-for="(p, k) in matches(d)" :key="p.id">
                            <li role="option" :aria-selected="k === active" class="flex min-h-11 cursor-pointer items-center px-3 text-sm" :class="k === active ? 'bg-slate-100 dark:bg-white/10' : ''"
                                x-on:mousedown.prevent="setHead(d, p.id)" x-text="p.name"></li>
                        </template>
                        <li x-show="matches(d).length === 0" class="px-3 py-2 text-sm text-slate-500">{{ __('departments.no_match') }}</li>
                    </ul>
                </div>

                <div x-show="removing === d.id" x-cloak class="mt-3 flex flex-wrap items-end gap-2 rounded-md bg-slate-50 p-3 dark:bg-white/5">
                    <label class="min-w-0 flex-1 basis-48"><span class="label">{{ __('departments.move_subjects_to') }}</span>
                        <select x-model="moveTo" class="input min-h-11">
                            <option value="">{{ __('departments.no_department') }}</option>
                            <template x-for="o in list.filter(o => o.id !== d.id)" :key="o.id"><option :value="o.id" x-text="o.name"></option></template>
                        </select>
                    </label>
                    <button type="button" class="btn btn-danger min-h-11" x-on:click="remove(d)">{{ __('departments.remove_verb') }}</button>
                </div>
            </li>
        </template>
    </ol>

    <div class="rounded-xl border border-slate-200 p-3 dark:border-white/10" data-testid="needs-department">
        <h4 class="text-sm font-semibold text-slate-900">{{ __('departments.needs_title') }} <span class="font-normal text-slate-500">({{ $needs->count() }})</span></h4>
        @if($needs->isEmpty())
            <p class="muted mt-1">{{ __('departments.needs_none') }}</p>
        @else
            <p class="muted mt-1">{{ __('departments.needs_help') }}</p>
            @if($departments->isNotEmpty())
                <button type="button" class="btn min-h-11 mt-2" x-on:click="autoMap()">{{ __('departments.auto_map') }}</button>
                <p class="muted mt-1">{{ __('departments.auto_map_help') }}</p>
            @endif
            <ul class="mt-2 divide-y divide-slate-100 dark:divide-white/10">
                @foreach($needs->take(50) as $s)
                    <li class="flex flex-wrap items-center gap-2 py-2">
                        <span class="min-w-0 flex-1 text-sm">{{ $s->name }} <span class="text-slate-500">{{ $s->code }}</span></span>
                        @if($departments->isNotEmpty())
                            <label class="basis-56"><span class="sr-only">{{ __('departments.title') }}: {{ $s->name }}</span>
                                <select class="input min-h-11" x-on:change="assign({{ $s->id }}, $event.target.value)">
                                    <option value="">{{ __('departments.no_department') }}</option>
                                    @foreach($departments as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach
                                </select>
                            </label>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</section>
