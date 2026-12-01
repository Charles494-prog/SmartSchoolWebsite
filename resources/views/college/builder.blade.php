<x-layouts.app :title="__('college.builder_title')">
    <x-page-header :title="__('college.builder_title')" :subtitle="$curriculum->program->code.' · '.$curriculum->name.' ('.$curriculum->effective_year.')'" />

    <form method="post" action="{{ route('college.builder.save', $curriculum) }}"
        x-data="{ placed: @js($placed), courses: @js($courses->keyBy('id')), pick: '', year: 1, term: {{ array_key_first($terms) ?? 1 }}, block: '',
            add() { if (!this.pick) return; this.placed.push({ course_id: +this.pick, year: +this.year, term: +this.term, block: this.block ? +this.block : null }); this.pick = ''; },
            list(y, t) { return this.placed.map((p, i) => ({ ...p, i })).filter(p => p.year === y && p.term === t); } }">
        @csrf
        <div class="card mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-5 lg:items-end">
            <div class="lg:col-span-2">
                <label for="pick" class="label">{{ __('college.course') }}</label>
                <select id="pick" class="input min-h-11" x-model="pick">
                    <option value="">—</option>
                    @foreach($courses as $c)<option value="{{ $c->id }}">{{ $c->code }} · {{ $c->title }}</option>@endforeach
                </select>
            </div>
            <div><label for="year" class="label">{{ __('college.year') }}</label>
                <select id="year" class="input min-h-11" x-model.number="year">@for($y = 1; $y <= max(1, (int) $curriculum->program->years); $y++)<option value="{{ $y }}">{{ \App\Services\Tertiary::ordinal($y) }}</option>@endfor</select></div>
            <div><label for="term" class="label">{{ __('college.term') }}</label>
                <select id="term" class="input min-h-11" x-model.number="term">@foreach($terms as $k => $t)<option value="{{ $k }}">{{ $t }}</option>@endforeach</select></div>
            <div><label for="block" class="label">{{ __('college.block') }}</label>
                <select id="block" class="input min-h-11" x-model="block"><option value="">{{ __('college.common') }}</option>@foreach($blocks as $b)<option value="{{ $b->id }}">{{ ucfirst($b->kind) }}: {{ $b->name }}</option>@endforeach</select></div>
            <div class="sm:col-span-2 lg:col-span-5"><button type="button" class="btn min-h-11" x-on:click="add()">{{ __('college.add_course') }}</button></div>
        </div>

        <template x-for="(p, i) in placed" :key="i">
            <span>
                <input type="hidden" :name="`items[${i}][course_id]`" :value="p.course_id">
                <input type="hidden" :name="`items[${i}][year]`" :value="p.year">
                <input type="hidden" :name="`items[${i}][term]`" :value="p.term">
                <input type="hidden" :name="`items[${i}][block]`" :value="p.block ?? ''">
            </span>
        </template>

        @error('items')<p class="field-error mb-4">{{ $message }}</p>@enderror

        <div class="grid gap-4 md:grid-cols-2">
            @for($y = 1; $y <= max(1, (int) $curriculum->program->years); $y++)
                @foreach($terms as $k => $t)
                    <section class="card">
                        <h2 class="h2 mb-2">{{ \App\Services\Tertiary::ordinal($y) }} {{ __('college.year') }} · {{ $t }}</h2>
                        <ul class="divide-y divide-slate-100 dark:divide-white/10">
                            <template x-for="p in list({{ $y }}, {{ $k }})" :key="p.i">
                                <li class="flex items-center gap-2 py-2 text-sm">
                                    <span class="min-w-0 flex-1 truncate"><span class="font-medium" x-text="courses[p.course_id]?.code"></span> <span x-text="courses[p.course_id]?.title"></span></span>
                                    <button type="button" class="btn btn-sm min-h-11" x-on:click="placed.splice(p.i, 1)" :aria-label="'{{ __('college.remove') }} ' + courses[p.course_id]?.code">{{ __('college.remove') }}</button>
                                </li>
                            </template>
                        </ul>
                        <p class="text-sm text-slate-500" x-show="list({{ $y }}, {{ $k }}).length === 0">{{ __('college.no_courses_term') }}</p>
                    </section>
                @endforeach
            @endfor
        </div>
        <div class="mt-6"><button class="btn btn-primary min-h-11">{{ __('college.save_curriculum') }}</button></div>
    </form>
</x-layouts.app>
