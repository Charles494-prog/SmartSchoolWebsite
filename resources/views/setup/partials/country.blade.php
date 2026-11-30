{{-- Section 1.11: country pack and the student number pattern builder. Needs $packs, $current. --}}
@php
    $pattern = old('student_no_pattern', \App\Models\Setting::get('student_no_pattern') ?: '{YEAR}-{SEQ:5}');
    $reset = old('student_no_reset', \App\Models\Setting::get('student_no_reset') ?: 'year');
@endphp
<div class="space-y-5">
    <fieldset class="grid gap-3 sm:grid-cols-2">
        <legend class="label">Country conventions</legend>
        @foreach($packs as $k => $p)
            <label class="flex min-h-11 cursor-pointer gap-3 rounded-xl border border-slate-200 p-4 has-[:checked]:border-brand-600 has-[:checked]:ring-1 has-[:checked]:ring-brand-600 dark:border-white/10">
                <input type="radio" name="pack" value="{{ $k }}" @checked(old('pack', $current) === $k) class="mt-1">
                <span><span class="block text-sm font-semibold text-slate-900">{{ $p['name'] }}</span>
                    <span class="block text-sm text-slate-600">{{ $k === 'ph' ? 'LRN, DepEd School ID, Kindergarten to Grade 12, peso, DepEd forms.' : 'You set level names, ID numbers, currency and grading yourself.' }}</span>
                    @if($k === 'ph')<span class="mt-1 block text-xs text-slate-500">Recommended for schools in the Philippines</span>@endif
                </span>
            </label>
        @endforeach
    </fieldset>
    <p class="text-xs text-slate-500">Switching only adds presets. ID numbers, levels and records already in use keep working. National IDs (like the LRN) are listed in <a class="link" href="{{ route('crud.index', 'identifier-types') }}">ID types</a>.</p>

    <div x-data="{ p: @js($pattern), year: @js(now()->format('Y')),
            preview() { return this.p.replace(/\{YEAR\}/g, this.year).replace(/\{YY\}/g, this.year.slice(-2)).replace(/\{LEVEL\}/g, '7').replace(/\{CAMPUS\}/g, 'MAIN').replace(/\{SEQ(?::(\d{1,2}))?\}/g, (m, n) => '41'.padStart(Number(n || 1), '0')); },
            add(t) { this.p += t; } }" class="space-y-3">
        <label for="student_no_pattern" class="label">Student number pattern</label>
        <input id="student_no_pattern" name="student_no_pattern" x-model="p" class="input font-mono" maxlength="60" required>
        <div class="flex flex-wrap gap-2" role="group" aria-label="Add a part">
            @foreach(['{YEAR}' => 'Year', '{YY}' => 'Short year', '{LEVEL}' => 'Grade level', '{CAMPUS}' => 'Campus', '-' => 'Dash', '{SEQ:5}' => 'Number (5 digits)'] as $t => $l)
                <button type="button" class="btn btn-sm min-h-11" x-on:click="add(@js($t))">{{ $l }}</button>
            @endforeach
            <button type="button" class="btn btn-sm btn-ghost min-h-11" x-on:click="p = '{YEAR}-{SEQ:5}'">Reset</button>
        </div>
        <p class="text-xs text-slate-500">{SEQ:5} is a running number with 5 digits (00001, 00002 …). {YEAR} is the enrollment year, {LEVEL} the grade level.</p>
        <p class="text-sm text-slate-700">Next number would look like <b class="font-mono" x-text="preview()"></b></p>
        @error('student_no_pattern')<p class="field-error">{{ $message }}</p>@enderror
        <fieldset class="space-y-2" x-data="{ reset: @js($reset),
                ex(n, y, lvl) { return this.p.replace(/\{YEAR\}/g, y).replace(/\{YY\}/g, String(y).slice(-2)).replace(/\{LEVEL\}/g, lvl).replace(/\{CAMPUS\}/g, 'MAIN').replace(/\{SEQ(?::(\d{1,2}))?\}/g, (m, d) => String(n).padStart(Number(d || 1), '0')); },
                get hasYear() { return /\{(YEAR|YY)\}/.test(this.p); }, get hasLevel() { return /\{LEVEL\}/.test(this.p); } }">
            <legend class="label">When does the counter go back to 1?</legend>
            @foreach(['year' => 'Every school year (recommended)', 'never' => 'Never – keep counting up', 'level' => 'Per grade level'] as $v => $l)
                <label class="flex min-h-11 cursor-pointer gap-3 rounded-xl border border-slate-200 p-3 has-[:checked]:border-brand-600 has-[:checked]:ring-1 has-[:checked]:ring-brand-600 dark:border-white/10">
                    <input type="radio" name="student_no_reset" value="{{ $v }}" x-model="reset" class="mt-1">
                    <span class="min-w-0 text-sm"><span class="block font-semibold text-slate-900">{{ $l }}</span>
                        @if($v === 'year')
                            <span class="block font-mono text-slate-600" x-text="ex(41, +year, '7') + ', ' + ex(42, +year, '7') + ' … next year ' + ex(1, +year + 1, '7')"></span>
                            <span class="block text-amber-800" x-show="!hasYear">Add Year to the pattern or numbers will repeat.</span>
                        @elseif($v === 'never')
                            <span class="block font-mono text-slate-600" x-text="ex(41, +year, '7') + ' … next year ' + ex(42, +year + 1, '7')"></span>
                            <span class="block text-slate-500">The count never goes back to 1.</span>
                        @else
                            <span class="block font-mono text-slate-600" x-text="ex(1, +year, '7') + ', ' + ex(1, +year, '8')"></span>
                            <span class="block text-slate-500">Each grade has its own counter.</span>
                            <span class="block text-amber-800" x-show="!hasLevel">Add Grade level to the pattern or numbers will repeat.</span>
                        @endif
                    </span>
                </label>
            @endforeach
            @error('student_no_reset')<p class="field-error">{{ $message }}</p>@enderror
        </fieldset>
        <p class="text-xs text-slate-500">Only new students get the new pattern. Existing numbers are never changed, and numbers are never reused.</p>
    </div>
</div>
