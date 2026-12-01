{{-- Transmutation table editor (Settings + setup wizard, brief 1.4). Posts transmutation[i][min|grade], transmutation_reset,
     and (with $withToggle) use_transmutation. The chart previews how a level's own grading scale shows the result. --}}
@php
    $tmOld = old('transmutation');
    $tmScales = \App\Support\GradeScale::editorData();
    $tmOn = (bool) old('use_transmutation', \App\Support\Transmutation::enabled());
@endphp
<div id="transmutation" class="scroll-mt-24 space-y-3" x-data="{
        rows: @js($tmOld ? array_values($tmOld) : \App\Support\Transmutation::rows()),
        deped: @js(\App\Support\Transmutation::deped()),
        scales: @js($tmScales),
        level: 'default',
        reset: false,
        clone(x) { return JSON.parse(JSON.stringify(x)) },
        sorted() { return this.rows.filter(r => r.min !== '' && r.min !== null && r.grade !== '' && r.grade !== null).map(r => ({ min: Number(r.min), grade: Number(r.grade) })).sort((a, b) => b.min - a.min) },
        transmute(x) { const s = this.sorted(); const r = s.find(r => x >= r.min); return r ? r.grade : (s.length ? s[s.length - 1].grade : null) },
        scaleRows() { const l = this.scales.levels.find(l => l.id === this.level); return l && l.rows ? l.rows : this.scales.default.rows },
        shown(g) { if (g === null) return '—'; const b = this.scaleRows().find(r => g >= Number(r.min)); return b && b.label ? b.label + ' (' + g + ')' : String(g) },
        desc(g) { const b = this.scaleRows().find(r => g >= Number(r.min)); return b ? b.desc : '' },
        points() {
            const pts = [];
            for (let x = 0; x <= 100; x += 0.5) { const y = this.transmute(x); if (y !== null) pts.push((x * 3).toFixed(1) + ',' + (150 - (y - 50) * 3).toFixed(1)) }
            return pts.join(' ');
        },
        problem() {
            if (this.rows.some(r => r.min === '' || r.min === null || r.grade === '' || r.grade === null)) return 'Every row needs an initial grade and a transmuted grade.';
            const s = this.sorted();
            if (new Set(s.map(r => r.min)).size !== s.length) return 'Two rows start at the same initial grade.';
            if (s.length && s[s.length - 1].min !== 0) return 'The last row must start at 0 so there are no gaps.';
            for (let i = 1; i < s.length; i++) if (s[i].grade > s[i - 1].grade) return 'A higher initial grade can never give a lower transmuted grade (check the row starting at ' + s[i].min + ').';
            return '';
        },
        add() { this.rows.push({ min: '', grade: '' }) },
        remove(i) { if (this.rows.length > 2) this.rows.splice(i, 1) },
        async useDeped() {
            const ok = await confirmDialog({ body: 'Replace the table with DepEd\'s values? Your own values will be lost when you save.', verb: 'Use DepEd table' });
            if (!ok) return;
            const before = { rows: this.clone(this.rows), reset: this.reset };
            this.rows = this.clone(this.deped); this.reset = true;
            feedback.success(@js(__('ui.deped_reset_done')), { action: { label: @js(__('ui.undo')), run: () => { this.rows = before.rows; this.reset = before.reset; feedback.success(@js(__('ui.undone'))) } } });
        },
     }">
    <input type="hidden" name="transmutation_present" value="1">
    <input type="hidden" name="transmutation_reset" :value="reset ? 1 : 0">
    @if($withToggle ?? false)
        <x-toggle name="use_transmutation" label="Use a transmutation table" :checked="$tmOn" help="Off = the quarterly grade is the weighted average, rounded." />
    @endif

    <div class="grid gap-4 lg:grid-cols-2">
        <figure class="rounded-xl border border-slate-200 p-3 dark:border-white/10">
            <figcaption class="mb-2 text-sm font-medium text-slate-800">Initial grade → quarterly grade</figcaption>
            <svg viewBox="-28 -8 340 182" class="h-auto w-full" role="img" aria-label="Chart of the transmutation table: initial grade from 0 to 100 across, quarterly grade from 50 to 100 up. The table below lists the same values.">
                <g class="text-slate-300 dark:text-white/20" stroke="currentColor" stroke-width="0.5">
                    @foreach([50, 60, 75, 90, 100] as $y)<line x1="0" x2="300" y1="{{ 150 - ($y - 50) * 3 }}" y2="{{ 150 - ($y - 50) * 3 }}" />@endforeach
                </g>
                <g class="fill-slate-500 text-[9px]" font-size="9">
                    @foreach([50, 60, 75, 90, 100] as $y)<text x="-6" y="{{ 153 - ($y - 50) * 3 }}" text-anchor="end">{{ $y }}</text>@endforeach
                    @foreach([0, 20, 40, 60, 80, 100] as $x)<text x="{{ $x * 3 }}" y="166" text-anchor="middle">{{ $x }}</text>@endforeach
                </g>
                <polyline :points="points()" fill="none" stroke="currentColor" stroke-width="2" class="text-brand-600" />
            </svg>
            <label class="mt-2 block"><span class="label">Show grades as they appear for</span>
                <select class="input" x-model="level" x-on:input.stop>
                    <option value="default">Levels using the school's scale</option>
                    @foreach($tmScales['levels'] as $l)@if($l['rows'])<option value="{{ $l['id'] }}">{{ $l['name'] }} (own scale)</option>@endif @endforeach
                </select>
            </label>
            <ul class="mt-2 grid grid-cols-2 gap-1 text-xs text-slate-600 sm:grid-cols-4">
                <template x-for="x in [50, 60, 75, 90]" :key="x">
                    <li class="rounded-lg bg-slate-50 px-2 py-1 dark:bg-white/5"><span x-text="x"></span> → <b x-text="shown(transmute(x))"></b><span class="block truncate" x-text="desc(transmute(x))"></span></li>
                </template>
            </ul>
        </figure>

        <div class="rounded-xl border border-slate-200 dark:border-white/10">
            <div class="max-h-80 overflow-y-auto">
                <table class="table">
                    <caption class="sr-only">Transmutation table</caption>
                    <thead class="sticky top-0 bg-white dark:bg-slate-900"><tr><th scope="col">Initial grade from</th><th scope="col">Quarterly grade</th><th scope="col"><span class="sr-only">Remove</span></th></tr></thead>
                    <tbody>
                    <template x-for="(r, i) in rows" :key="i">
                        <tr>
                            <td><input type="number" step="0.01" min="0" max="100" class="input py-1.5" :name="'transmutation[' + i + '][min]'" x-model="r.min" :aria-label="'Initial grade from, row ' + (i + 1)" x-on:input="reset = false" required></td>
                            <td><input type="number" step="1" min="0" max="100" class="input py-1.5" :name="'transmutation[' + i + '][grade]'" x-model="r.grade" :aria-label="'Quarterly grade, row ' + (i + 1)" x-on:input="reset = false" required></td>
                            <td class="text-right"><button type="button" class="inline-flex h-11 w-11 items-center justify-center rounded-lg text-slate-400 hover:bg-slate-100 disabled:opacity-40" x-on:click="remove(i)" :disabled="rows.length <= 2" :aria-label="'Remove row ' + (i + 1)"><x-icon name="x" class="h-4 w-4" /></button></td>
                        </tr>
                    </template>
                    </tbody>
                </table>
            </div>
            <div class="flex flex-wrap gap-2 border-t border-slate-100 p-3 dark:border-white/10">
                <button type="button" class="btn btn-sm" x-on:click="add()"><x-icon name="plus" class="h-4 w-4" /> Add row</button>
                <button type="button" class="btn btn-sm" x-on:click="useDeped()">Reset to DepEd default</button>
            </div>
        </div>
    </div>
    <p class="text-sm text-rose-700 dark:text-rose-300" role="alert" x-show="problem()" x-text="problem()"></p>
    @error('transmutation')<p class="text-sm text-rose-700 dark:text-rose-300" role="alert">{{ $message }}</p>@enderror
    <p class="text-xs text-slate-500">Each row covers initial grades from its number up to the next row. The quarterly grade is still out of 100; each grade level's grading scale then decides how it is shown (e.g. 1.25 or A).</p>
</div>
