{{-- Section 1.7: role tree with presets, department heads (drag a name onto a department, or pick from the list), policies. Needs $departments, $people. --}}
@php
    $preset = \App\Support\Hierarchy::preset();
    $titles = \App\Support\Hierarchy::levels();
    $presets = collect(\App\Support\Hierarchy::PRESETS)->map(fn ($p) => $p['levels']);
    $heads = $departments->mapWithKeys(fn ($d) => [$d->id => (string) ($d->head_id ?? '')]);
@endphp
<div class="space-y-6" x-data="{ preset: @js($preset), titles: @js($titles), presets: @js($presets), heads: @js($heads), dragging: null,
        pick(p) { this.preset = p; this.titles = [...this.presets[p]]; },
        drop(id) { if (this.dragging) this.heads[id] = String(this.dragging); this.dragging = null; } }">
    <section class="space-y-3">
        <h3 class="text-sm font-semibold text-slate-900">Who reports to whom</h3>
        <div class="flex flex-wrap gap-2" role="radiogroup" aria-label="Start from">
            @foreach(\App\Support\Hierarchy::PRESETS as $k => $p)
                <label class="flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border border-slate-200 px-3 text-sm has-[:checked]:border-brand-600 dark:border-white/10">
                    <input type="radio" name="hierarchy_preset" value="{{ $k }}" :checked="preset === '{{ $k }}'" x-on:change="pick('{{ $k }}')"> {{ $p['name'] }}
                </label>
            @endforeach
        </div>
        <ol class="space-y-0" aria-label="Role tree, top to bottom">
            <template x-for="(t, i) in titles" :key="i">
                <li class="flex flex-col items-center">
                    <span x-show="i > 0" class="h-4 w-px bg-slate-300 dark:bg-white/20" aria-hidden="true"></span>
                    <input class="input w-full max-w-sm text-center text-sm" :class="i === 0 && 'font-semibold'" :name="'titles[' + i + ']'" x-model="titles[i]" :aria-label="'Level ' + (i + 1)" maxlength="100" required>
                </li>
            </template>
        </ol>
        <p class="text-xs text-slate-500">Edit any title to match your school. These names show on the tree only; what each account can open is set by its role.</p>
    </section>

    <section class="space-y-3 border-t border-slate-100 pt-5 dark:border-white/10">
        <h3 class="text-sm font-semibold text-slate-900">Department heads</h3>
        <label class="flex min-h-11 cursor-pointer items-center gap-3"><input type="hidden" name="seed_departments" value="0"><input type="checkbox" name="seed_departments" value="1" @checked($departments->isEmpty()) class="h-5 w-5 rounded border-slate-300"> <span class="text-sm">Add the usual departments for this preset <span class="text-slate-500">(existing ones are kept)</span></span></label>
        @if($people->isNotEmpty())
            <div>
                <p class="mb-2 text-xs text-slate-500">Drag a name onto a department, or choose from the list.</p>
                <ul class="flex flex-wrap gap-2" aria-label="Teaching staff">
                    @foreach($people as $p)
                        <li draggable="true" x-on:dragstart="dragging = {{ $p->id }}" x-on:dragend="dragging = null" class="cursor-grab rounded-full border border-slate-200 px-3 py-2 text-sm select-none dark:border-white/10">{{ $p->name }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        @forelse($departments as $d)
            <div class="grid gap-2 rounded-xl border border-dashed border-slate-300 p-3 sm:grid-cols-[1fr_16rem] sm:items-center dark:border-white/20"
                 :class="dragging && 'border-brand-600 bg-brand-50/40'" x-on:dragover.prevent x-on:drop.prevent="drop({{ $d->id }})">
                <span class="text-sm font-medium text-slate-900">{{ $d->name }} <span class="font-normal text-slate-500">· {{ \App\Models\Department::KINDS[$d->kind] ?? $d->kind }}</span></span>
                <select name="heads[{{ $d->id }}]" x-model="heads[{{ $d->id }}]" class="input min-h-11" aria-label="Head of {{ $d->name }}">
                    <option value="">No head yet</option>
                    @foreach($people as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach
                </select>
            </div>
        @empty
            <p class="text-sm text-slate-600">No departments yet. Tick the box above, or add them in <a class="link" href="{{ route('crud.index', 'departments') }}">Departments</a>.</p>
        @endforelse
    </section>

    <section class="space-y-3 border-t border-slate-100 pt-5 dark:border-white/10">
        <h3 class="text-sm font-semibold text-slate-900">Rules</h3>
        <x-field name="teacher_assign_by" label="Who may assign teachers to subjects?" type="select" required :value="\App\Models\Setting::get('teacher_assign_by') ?: 'heads'" :options="\App\Support\Hierarchy::TEACHER_ASSIGN" />
        <x-toggle name="heads_approve_first" label="Heads approve grades before the principal or dean sees them" help="Recommended" :checked="\App\Models\Setting::get('heads_approve_first', '1') === '1'" />
        @if(\App\Support\School::module('finance'))<p class="text-xs text-slate-500">Whether discounts can be combined is set in <a class="link" href="{{ route('finance-settings.edit') }}">Finance settings</a>.</p>@endif
    </section>
</div>
