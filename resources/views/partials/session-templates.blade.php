{{-- Class schedule per grade level (Section 1.3, Phase 6). Shared by the setup wizard and Settings → Class schedules.
     Needs: $levels (GradeLevel collection), $templates (SessionTemplate collection).
     Fields: template[id], break_mode[id] (inherit|override), breaks[id][i][label|start_time|duration_minutes]. --}}
@php $depts = \App\Models\GradeLevel::DEPARTMENTS; @endphp
<div x-data="{ bulk: '', picked: [], apply() { if (!this.bulk) return; this.picked.forEach(id => { const s = document.getElementById('tpl-' + id); if (s) { s.value = this.bulk; s.dispatchEvent(new Event('change')); } }); } }" class="space-y-4">
    @if($templates->isEmpty())
        <x-empty :title="__('schedule.tpl_none')" />
    @else
        @include('partials.schedule-editor')

        <div class="rounded-xl bg-slate-50 p-3 dark:bg-white/5">
            <div class="flex flex-wrap items-end gap-2">
                <label class="min-w-0 flex-1">
                    <span class="label">{{ __('schedule.tpl_apply_label') }}</span>
                    <select x-model="bulk" class="input min-h-11">
                        <option value="">{{ __('schedule.tpl_choose') }}</option>
                        @foreach($templates as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach
                    </select>
                </label>
                <button type="button" class="btn min-h-11" x-on:click="apply()" :disabled="!bulk || picked.length === 0" aria-describedby="apply-why">{{ __('schedule.tpl_apply_to') }} <span x-text="picked.length"></span> {{ __('schedule.tpl_ticked') }}</button>
            </div>
            <p id="apply-why" class="muted mt-2" x-show="picked.length === 0">{{ __('schedule.apply_disabled') }}</p>
        </div>

        @php
            $tplBreaks = $templates->mapWithKeys(fn ($t) => [$t->id => array_map(fn ($b) => ['label' => $b['label'], 'start_time' => $b['start_time'], 'duration_minutes' => $b['duration_minutes']], \App\Services\SchoolDay::normalizeBreaks($t->breaks ?? []))]);
            $defaultTpl = \App\Models\SessionTemplate::default()?->id;
        @endphp
        @forelse($levels->groupBy('department') as $dept => $group)
            <fieldset>
                <legend class="mb-2 text-xs font-semibold tracking-wide text-slate-500 uppercase">{{ $depts[$dept] ?? __('schedule.tpl_other') }}</legend>
                <div class="space-y-2">
                    @foreach($group as $gl)
                        @php
                            $own = is_array($gl->break_overrides);
                            $rows = $own ? array_map(fn ($b) => ['label' => $b['label'], 'start_time' => $b['start_time'], 'duration_minutes' => $b['duration_minutes']], \App\Services\SchoolDay::normalizeBreaks($gl->break_overrides)) : [];
                        @endphp
                        <div class="rounded-xl border border-slate-200 p-3 dark:border-white/10"
                             x-data="{ mode: @js($own ? 'override' : 'inherit'), rows: @js($rows), tpl: @js((string) ($gl->session_template_id ?? '')), all: @js($tplBreaks), def: @js($defaultTpl),
                                own() { this.mode = 'override'; if (!this.rows.length) this.rows = JSON.parse(JSON.stringify(this.all[this.tpl || this.def] || [])) },
                                async reset() { if (await window.confirmDialog({ body: @js(__('schedule.reset_confirm')), verb: @js(__('schedule.reset_verb')), tone: 'neutral' })) { this.mode = 'inherit'; this.rows = [] } } }">
                            <div class="grid gap-2 sm:grid-cols-[auto_1fr_1fr] sm:items-center">
                                <label class="flex min-h-11 items-center gap-2 text-sm font-medium text-slate-900">
                                    <input type="checkbox" value="{{ $gl->id }}" x-model="picked" class="h-4 w-4 rounded">
                                    {{ $gl->name }}
                                </label>
                                <label class="block">
                                    <span class="sr-only">{{ __('schedule.tpl_for', ['level' => $gl->name]) }}</span>
                                    <select id="tpl-{{ $gl->id }}" name="template[{{ $gl->id }}]" class="input min-h-11" x-on:change="tpl = $event.target.value">
                                        <option value="">{{ __('schedule.tpl_default') }}</option>
                                        @foreach($templates as $t)<option value="{{ $t->id }}" @selected(old('template.'.$gl->id, $gl->session_template_id) == $t->id)>{{ $t->name }}</option>@endforeach
                                    </select>
                                </label>
                                <label class="block">
                                    <span class="sr-only">{{ __('schedule.tpl_breaks_for', ['level' => $gl->name]) }}</span>
                                    <select name="break_mode[{{ $gl->id }}]" class="input min-h-11" x-model="mode" x-on:change="mode === 'override' && own()">
                                        <option value="inherit">{{ __('schedule.mode_inherit') }}</option>
                                        <option value="override">{{ __('schedule.mode_override') }}</option>
                                    </select>
                                </label>
                            </div>
                            <div x-show="mode === 'override'" x-cloak class="mt-2 space-y-2">
                                <template x-for="(b, i) in rows" :key="i">
                                    <div class="grid grid-cols-[1fr_auto] gap-2 sm:grid-cols-[2fr_1fr_1fr_auto]">
                                        <input :name="`breaks[{{ $gl->id }}][${i}][label]`" x-model="b.label" maxlength="40" class="input col-span-2 min-h-11 sm:col-span-1" aria-label="{{ __('schedule.break_label') }}">
                                        <input type="time" :name="`breaks[{{ $gl->id }}][${i}][start_time]`" x-model="b.start_time" class="input min-h-11" aria-label="{{ __('schedule.break_start') }}">
                                        <input type="number" min="5" max="240" step="5" :name="`breaks[{{ $gl->id }}][${i}][duration_minutes]`" x-model.number="b.duration_minutes" class="input min-h-11" aria-label="{{ __('schedule.break_minutes') }}">
                                        <button type="button" class="btn min-h-11 min-w-11" x-on:click="rows.splice(i, 1)" aria-label="{{ __('schedule.remove_break') }}"><x-icon name="x" class="h-4 w-4" /></button>
                                    </div>
                                </template>
                                <p x-show="rows.length === 0" class="muted">{{ __('schedule.no_breaks') }}</p>
                                <div class="flex flex-wrap gap-2">
                                    <button type="button" class="btn btn-sm min-h-11" x-on:click="rows.push({ label: @js(__('schedule.recess')), start_time: '09:30', duration_minutes: 20 })">{{ __('schedule.add_recess') }}</button>
                                    <button type="button" class="btn btn-sm min-h-11" x-on:click="rows.push({ label: @js(__('schedule.lunch')), start_time: '12:00', duration_minutes: 60 })">{{ __('schedule.add_lunch') }}</button>
                                    <button type="button" class="btn btn-sm min-h-11" x-on:click="reset()">{{ __('schedule.reset') }}</button>
                                </div>
                            </div>
                            @error('breaks.'.$gl->id)<p class="field-error mt-1">{{ $message }}</p>@enderror
                        </div>
                    @endforeach
                </div>
            </fieldset>
        @empty
            <x-empty :title="__('schedule.tpl_add_levels')" />
        @endforelse
        <p class="text-xs text-slate-500">{{ __('schedule.tpl_college_note') }}</p>
        @error('template.*')<p class="field-error">{{ $message }}</p>@enderror
    @endif
</div>
