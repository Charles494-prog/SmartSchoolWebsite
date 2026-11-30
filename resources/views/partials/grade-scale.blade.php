<div id="grade-scale" class="scroll-mt-24"></div>
{{-- Grading scale editor (Settings + setup wizard). Posts grade_scale[i][min|label|desc] and grade_scale_show. --}}
@php
    $gsData = \App\Support\GradeScale::editorData();
    $gsOldRows = old('grade_scale');
    $gsPresets = collect(\App\Support\GradeScale::PRESETS)->map(fn ($p, $k) => ['name' => $p[0], 'rows' => \App\Support\GradeScale::preset($k)]);
@endphp
<div x-data="{
        data: @js($gsData),
        target: @js((string) old('scale_target', 'default')),
        rows: [], pass: 75, touched: false,
        presets: @js($gsPresets),
        init() {
            this.load(this.target);
            const old = @js($gsOldRows ? array_values($gsOldRows) : null);
            if (old) { this.rows = old; this.pass = @js(old('passing_grade') !== null ? (float) old('passing_grade') : null) ?? this.pass; this.touched = true }
        },
        clone(x) { return JSON.parse(JSON.stringify(x)) },
        levelsOf(t) { if (t === 'default') return []; if (t.startsWith('group:')) return this.data.levels.filter(l => l.dept === t.slice(6)); return this.data.levels.filter(l => l.id === t) },
        load(t) {
            const own = this.levelsOf(t).find(l => l.rows);
            this.rows = this.clone(own ? own.rows : this.data.default.rows);
            this.pass = own && own.pass !== null ? own.pass : this.data.default.pass;
            this.touched = false;
        },
        status(t) {
            if (t === 'default') return 'school default';
            const ls = this.levelsOf(t); const n = ls.filter(l => l.rows).length;
            return n === 0 ? 'uses default' : (n === ls.length ? 'custom' : n + ' of ' + ls.length + ' custom');
        },
        get isCustom() { return this.target !== 'default' && this.levelsOf(this.target).some(l => l.rows) },
        copyDefault() { this.rows = this.clone(this.data.default.rows); this.pass = this.data.default.pass; this.touched = true },
        add() { this.rows.push({ min: '', label: '', desc: '' }); this.touched = true },
        remove(i) { if (this.rows.length > 2) { this.rows.splice(i, 1); this.touched = true } },
        use(k) { if (k) { this.rows = this.clone(this.presets[k].rows); this.touched = true } },
        sorted() { return [...this.rows].filter(r => r.min !== '' && r.min !== null).sort((a, b) => b.min - a.min) },
        upper(i) { const s = this.sorted(); const r = this.rows[i]; const k = s.indexOf(r); return k <= 0 ? 100 : s[k - 1].min - 0.01 },
        problem() {
            const m = this.rows.map(r => Number(r.min));
            if (this.rows.some(r => r.min === '' || r.min === null)) return 'Every row needs a lowest score.';
            if (new Set(m).size !== m.length) return 'Two rows start at the same score.';
            if (Math.min(...m) !== 0) return 'One row must start at 0 so every grade has a place.';
            return '';
        },
     }" x-on:input="touched = true" class="space-y-3">
    <input type="hidden" name="scale_target" :value="target">
    <input type="hidden" name="scale_touched" :value="touched ? 1 : 0">
    <div class="rounded-xl border border-slate-200 p-3 dark:border-white/10">
        <label class="block"><span class="label">Which scale are you editing?</span>
            <select class="input" x-model="target" x-on:change="load(target)" x-on:input.stop aria-describedby="gs-status">
                <option value="default">Default for all levels</option>
                @if(count($gsData['groups']) > 1)
                    <optgroup label="Apply to a whole group">
                        @foreach($gsData['groups'] as $k => $name)<option value="group:{{ $k }}" x-text="@js($name) + ' (' + status(@js('group:'.$k)) + ')'">{{ $name }}</option>@endforeach
                    </optgroup>
                @endif
                @foreach(collect($gsData['levels'])->groupBy('dept') as $dept => $ls)
                    <optgroup label="{{ $gsData['groups'][$dept] ?? 'Other' }}">
                        @foreach($ls as $l)<option value="{{ $l['id'] }}" x-text="@js($l['name']) + ' (' + status(@js($l['id'])) + ')'">{{ $l['name'] }}</option>@endforeach
                    </optgroup>
                @endforeach
            </select>
        </label>
        <p id="gs-status" class="mt-2 text-xs text-slate-600 dark:text-slate-300" aria-live="polite">
            <span x-show="target === 'default'">Every level without its own scale uses this one.</span>
            <span x-show="target !== 'default' && !isCustom">This uses the default scale. Change anything below and save to give it its own.</span>
            <span x-show="isCustom">This has its own scale. Saving updates it; the default is not changed.</span>
        </p>
        <div class="mt-2 flex flex-wrap gap-2" x-show="target !== 'default'" x-cloak>
            <button type="button" class="btn btn-sm min-h-11" x-on:click="copyDefault()"><x-icon name="layers" class="h-4 w-4" /> Copy from default</button>
            <button type="submit" name="scale_reset" value="1" class="btn btn-sm min-h-11" x-show="isCustom"
                    x-on:click="if (!confirm('Put this back on the default scale? Its own scale and passing score will be removed.')) $event.preventDefault()"><x-icon name="history" class="h-4 w-4" /> Reset to default</button>
        </div>
    </div>
    <input type="hidden" name="passing_present" value="1">
    <div class="flex flex-wrap items-end gap-3">
        <label class="block min-w-0 flex-1"><span class="label">Start from a ready-made scale</span>
            <select class="input" x-on:change="use($event.target.value); $event.target.value = ''">
                <option value="">Choose a scale…</option>
                @foreach(\App\Support\GradeScale::PRESETS as $k => [$name])<option value="{{ $k }}">{{ $name }}</option>@endforeach
            </select>
        </label>
        <label class="block w-full sm:w-64"><span class="label">On grades and report cards, show</span>
            <select name="grade_scale_show" class="input" x-on:input.stop>
                @foreach(\App\Support\GradeScale::SHOW as $k => $l)<option value="{{ $k }}" @selected(old('grade_scale_show', \App\Support\GradeScale::show()) === $k)>{{ $l }}</option>@endforeach
            </select>
        </label>
    </div>
    <p class="text-xs text-slate-500">Grades are always computed out of 100. Each row says what a score range is shown as. Leave "Shown as" empty to show the number itself.</p>

    <div class="overflow-hidden rounded-xl border border-slate-200 dark:border-white/10">
        <div class="hidden grid-cols-[7rem_6rem_1fr_6rem_2.75rem] gap-2 bg-slate-50 px-3 py-2 text-xs font-semibold text-slate-600 sm:grid dark:bg-white/5 dark:text-slate-300">
            <span>Score range</span><span>Shown as</span><span>Description</span><span>Result</span><span class="sr-only">Remove</span>
        </div>
        <template x-for="(r, i) in rows" :key="i">
            <div class="grid grid-cols-[1fr_1fr_2.75rem] gap-2 border-t border-slate-100 px-3 py-2 first:border-t-0 sm:grid-cols-[7rem_6rem_1fr_6rem_2.75rem] sm:items-center dark:border-white/10">
                <label class="block"><span class="text-xs text-slate-500 sm:sr-only">From score</span>
                    <div class="flex items-center gap-1"><input type="number" step="0.01" min="0" max="100" class="input" :name="`grade_scale[${i}][min]`" x-model.number="r.min" aria-label="Lowest score in this range"><span class="hidden text-xs whitespace-nowrap text-slate-400 lg:inline" x-text="r.min !== '' ? '–' + Math.round(upper(i)) : ''"></span></div>
                </label>
                <label class="block"><span class="text-xs text-slate-500 sm:sr-only">Shown as</span>
                    <input type="text" maxlength="12" class="input" :name="`grade_scale[${i}][label]`" x-model="r.label" placeholder="number" aria-label="Shown as">
                </label>
                <button type="button" class="btn btn-ghost row-span-2 h-11 w-11 self-end p-0 sm:order-last sm:row-span-1 sm:self-auto" x-on:click="remove(i)" :disabled="rows.length <= 2" aria-label="Remove this row"><x-icon name="x" class="h-4 w-4" /></button>
                <label class="col-span-2 block sm:col-span-1"><span class="text-xs text-slate-500 sm:sr-only">Description</span>
                    <input type="text" maxlength="40" class="input" :name="`grade_scale[${i}][desc]`" x-model="r.desc" placeholder="e.g. Very Good" aria-label="Description">
                </label>
                <span class="hidden text-xs font-semibold sm:block" :class="r.min >= pass ? 'text-emerald-700 dark:text-emerald-400' : 'text-rose-700 dark:text-rose-400'" x-text="r.min === '' ? '' : (r.min >= pass ? 'Passed' : 'Failed')"></span>
            </div>
        </template>
    </div>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <button type="button" class="btn btn-sm" x-on:click="add()" :disabled="rows.length >= 20"><x-icon name="plus" class="h-4 w-4" /> Add a row</button>
        <label class="flex items-center gap-2 text-sm"><span class="font-medium text-slate-700 dark:text-slate-200">Passing score</span>
            <input type="number" name="passing_grade" min="50" max="100" step="0.01" class="input w-24" x-model.number="pass" aria-label="Passing score out of 100">
        </label>
    </div>
    <p class="text-sm text-rose-700 dark:text-rose-400" x-show="problem()" x-text="problem()" role="alert"></p>
    @error('grade_scale')<p class="field-error">{{ $message }}</p>@enderror
    @error('grade_scale.*')<p class="field-error">{{ $message }}</p>@enderror
</div>
