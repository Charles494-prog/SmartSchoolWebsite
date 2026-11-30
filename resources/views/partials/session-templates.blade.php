{{-- Class schedule per grade level (Section 1.3). Shared by the setup wizard and Settings → Class schedules.
     Needs: $levels (GradeLevel collection), $templates (SessionTemplate collection). Fields: template[id], breaks[id]. --}}
@php $depts = \App\Models\GradeLevel::DEPARTMENTS; @endphp
<div x-data="{ bulk: '', picked: [], apply() { if (!this.bulk) return; this.picked.forEach(id => { const s = document.getElementById('tpl-' + id); if (s) s.value = this.bulk; }); } }" class="space-y-4">
    @if($templates->isEmpty())
        <x-empty title="No class schedules yet" />
    @else
        <ul class="grid gap-2 sm:grid-cols-2" aria-label="Class schedules">
            @foreach($templates as $t)
                <li class="rounded-xl border border-slate-200 px-3 py-2 text-sm dark:border-white/10">
                    <span class="font-medium text-slate-900">{{ $t->name }}</span>
                    <span class="block text-xs text-slate-500">{{ ampm($t->day_start) }} – {{ ampm($t->day_end) }} · {{ $t->period_minutes }} min periods · {{ $t->breaks_text ?: 'No breaks' }}</span>
                </li>
            @endforeach
        </ul>

        <div class="flex flex-wrap items-end gap-2 rounded-xl bg-slate-50 p-3 dark:bg-white/5">
            <label class="min-w-0 flex-1">
                <span class="label">Apply a schedule to the ticked levels</span>
                <select x-model="bulk" class="input min-h-11">
                    <option value="">Choose a schedule</option>
                    @foreach($templates as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach
                </select>
            </label>
            <button type="button" class="btn min-h-11" x-on:click="apply()" :disabled="!bulk || picked.length === 0">Apply to <span x-text="picked.length"></span> ticked</button>
        </div>

        @forelse($levels->groupBy('department') as $dept => $group)
            <fieldset>
                <legend class="mb-2 text-xs font-semibold tracking-wide text-slate-500 uppercase">{{ $depts[$dept] ?? 'Other' }}</legend>
                <div class="space-y-2">
                    @foreach($group as $gl)
                        @php $noBreaks = \App\Services\ClassSchedules::noDefaultBreaks($gl); @endphp
                        <div class="grid gap-2 rounded-xl border border-slate-200 p-3 sm:grid-cols-[auto_1fr_1fr] sm:items-center dark:border-white/10">
                            <label class="flex min-h-11 items-center gap-2 text-sm font-medium text-slate-900">
                                <input type="checkbox" value="{{ $gl->id }}" x-model="picked" class="h-4 w-4 rounded">
                                {{ $gl->name }}
                            </label>
                            <label class="block">
                                <span class="sr-only">Schedule for {{ $gl->name }}</span>
                                <select id="tpl-{{ $gl->id }}" name="template[{{ $gl->id }}]" class="input min-h-11">
                                    <option value="">Default schedule</option>
                                    @foreach($templates as $t)<option value="{{ $t->id }}" @selected(old('template.'.$gl->id, $gl->session_template_id) == $t->id)>{{ $t->name }}</option>@endforeach
                                </select>
                            </label>
                            <label class="block">
                                <span class="sr-only">Break times for {{ $gl->name }}</span>
                                <input name="breaks[{{ $gl->id }}]" value="{{ old('breaks.'.$gl->id, $gl->break_overrides_text) }}" maxlength="255" class="input min-h-11"
                                       placeholder="{{ $noBreaks ? 'No breaks (type to add)' : 'Same breaks as the schedule' }}">
                            </label>
                        </div>
                    @endforeach
                </div>
            </fieldset>
        @empty
            <x-empty title="Add grade levels first" />
        @endforelse
        <p class="text-xs text-slate-500">Break times look like <code>Recess 09:30-09:45; Lunch 11:45-13:00</code> (24-hour). Leave blank to use the schedule's breaks. College levels get no breaks unless you type them.</p>
        @error('template.*')<p class="field-error">{{ $message }}</p>@enderror
    @endif
</div>
