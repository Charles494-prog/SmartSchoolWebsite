{{-- Grade categories and weights (setup wizard + Settings). Posts ww/pt/qa/at, custom[i][id|label|weight], weights_level. --}}
@php
    $gcLevel = null;
    $gcSubject = \App\Models\Subject::first();
    $gcW = $gcSubject?->weights() ?? ['ww' => 30, 'pt' => 50, 'qa' => 20, 'at' => 0];
    $gcCustom = \App\Models\GradeComponent::orderBy('sort_order')->orderBy('id')->get()->map(fn ($c) => ['id' => $c->id, 'label' => $c->label, 'weight' => (int) ($gcW[$c->key] ?? 0)])->values();
    $gcBuilt = [
        'ww' => ['Written work', 'Quizzes, seatwork, long tests'],
        'pt' => ['Performance tasks', 'Projects, activities, recitation'],
        'qa' => ['Quarterly exam', 'The exam at the end of each grading period'],
        'at' => ['Attendance', 'Days present out of school days, from daily attendance. 0 = not counted'],
    ];
@endphp
<div id="grade-weights" class="scroll-mt-24 space-y-4" x-data="{
        b: @js(collect($gcBuilt)->map(fn ($v, $k) => (int) old($k, $gcW[$k] ?? 0))->all()),
        custom: @js(old('custom', $gcCustom)),
        get total() { return Object.values(this.b).reduce((a, x) => a + (Number(x) || 0), 0) + this.custom.reduce((a, c) => a + (c.label ? Number(c.weight) || 0 : 0), 0) },
     }">
    <input type="hidden" name="custom_present" value="1">

    @foreach($gcBuilt as $k => [$t, $d])
        <div class="grid grid-cols-[1fr_6rem] items-center gap-4">
            <div><div class="text-sm font-medium text-slate-900">{{ $t }}</div><div class="text-xs text-slate-500">{{ $d }}</div></div>
            <div class="relative"><input class="input pr-8" type="number" min="0" max="100" name="{{ $k }}" x-model.number="b.{{ $k }}" aria-label="{{ $t }} percent"><span class="absolute top-1/2 right-3 -translate-y-1/2 text-sm text-slate-400">%</span></div>
        </div>
    @endforeach

    <template x-for="(c, i) in custom" :key="i">
        <div class="grid grid-cols-[1fr_6rem_2.75rem] items-center gap-2">
            <input type="hidden" :name="`custom[${i}][id]`" :value="c.id || ''">
            <input class="input" :name="`custom[${i}][label]`" x-model="c.label" maxlength="60" placeholder="e.g. Culminating activity" aria-label="Category name">
            <div class="relative"><input class="input pr-8" type="number" min="0" max="100" :name="`custom[${i}][weight]`" x-model.number="c.weight" aria-label="Percent"><span class="absolute top-1/2 right-3 -translate-y-1/2 text-sm text-slate-400">%</span></div>
            <button type="button" class="btn btn-ghost h-11 w-11 p-0" x-on:click="!c.id ? custom.splice(i, 1) : confirmDialog({ body: 'Remove this category? If scores already use it, it is kept at 0% instead.', verb: 'Remove category' }).then(ok => ok && custom.splice(i, 1))" aria-label="Remove category"><x-icon name="x" class="h-4 w-4" /></button>
        </div>
    </template>
    <button type="button" class="btn btn-sm" x-on:click="custom.push({ id: null, label: '', weight: 0 })" :disabled="custom.length >= 10"><x-icon name="plus" class="h-4 w-4" /> Add a category</button>

    <p class="text-sm" :class="total === 100 ? 'text-emerald-700' : 'text-rose-700'">Total: <b x-text="total"></b>% <span x-show="total !== 100">– must be 100%</span></p>
    @error('ww')<p class="field-error">{{ $message }}</p>@enderror
    @if($gcConfirm ?? false)
        <label class="flex min-h-11 items-center gap-2 rounded-xl bg-amber-50 px-3 text-sm text-amber-900 dark:bg-amber-500/10 dark:text-amber-200"><input type="checkbox" name="weights_apply" value="1" class="h-4 w-4 rounded"> Save these categories and weights when I press Save (subjects of the grade levels ticked above)</label>
    @endif
    <p class="text-xs text-slate-500">Teachers can ask for different weights for their class – for every grading period or just one – and you approve them in Grades.</p>
</div>
