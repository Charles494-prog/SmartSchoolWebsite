<x-layouts.app :title="__('college.enrollment_title')">
    <x-page-header :title="$e->student?->full_name ?? __('college.enrollment_title')" :subtitle="($e->program?->code ?? __('college.no_program')).' · '.$e->gradeLevel?->name" :back="route('college.students')" :back-label="__('college.students_title')">
        @if($finance && auth()->user()->hasRole('admin', 'cashier', 'registrar'))
            <form method="post" action="{{ route('college.enrollment.assess', $e) }}">@csrf<button class="btn min-h-11">{{ __('college.assess') }}</button></form>
        @endif
    </x-page-header>

    <div class="mb-6 grid gap-4 sm:grid-cols-2">
        <x-stat :label="__('college.gwa_term')" :value="$gwaTerm !== null ? number_format($gwaTerm, 2) : '—'" />
        <x-stat :label="__('college.gwa_all')" :value="$gwaAll !== null ? number_format($gwaAll, 2) : '—'" />
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <form method="post" action="{{ route('college.enrollment.program', $e) }}" class="card grid h-fit gap-3">
            @csrf
            <h2 class="h2">{{ __('college.program') }}</h2>
            <x-field name="program_id" :label="__('college.program')" type="select" required :options="$programs->mapWithKeys(fn ($p) => [$p->id => $p->code.' · '.$p->name])->all()" :value="$e->program_id" />
            <x-field name="program_major_id" :label="__('college.major')" type="select" :options="$majors->mapWithKeys(fn ($m) => [$m->id => $m->name])->all()" :value="$e->program_major_id" />
            <x-field name="minor_id" :label="__('college.minor')" type="select" :options="$minors->mapWithKeys(fn ($m) => [$m->id => $m->name])->all()" :value="$e->minor_id" />
            <x-field name="curriculum_id" :label="__('college.curriculum')" type="select" :options="$curricula->mapWithKeys(fn ($c) => [$c->id => $c->name.' ('.$c->effective_year.')'])->all()" :value="$e->curriculum_id" />
            <div><button class="btn btn-primary min-h-11">{{ __('college.save') }}</button></div>
        </form>

        <div class="grid h-fit gap-6 lg:col-span-2">
            <form method="post" action="{{ route('college.enrollment.enlist', $e) }}" class="card grid gap-3 sm:grid-cols-3 sm:items-end">
                @csrf
                <h2 class="h2 sm:col-span-3">{{ __('college.add_course') }}</h2>
                <x-field class="sm:col-span-2" name="course_id" :label="__('college.course')" type="select" required :options="$courses->mapWithKeys(fn ($c) => [$c->id => $c->code.' · '.$c->title])->all()" />
                <x-field name="term" :label="__('college.term')" type="select" required :options="$terms" />
                <div class="sm:col-span-3"><button class="btn min-h-11">{{ __('college.add_course') }}</button></div>
            </form>

            @foreach($underMin as $t => $min)
                <x-alert type="warning">{{ ($terms[$t] ?? '') }}: {{ __('college.under_min', ['min' => rtrim(rtrim(number_format($min, 1), '0'), '.')]) }}</x-alert>
            @endforeach

            @if($blocks->isNotEmpty())
                <form method="post" action="{{ route('college.enrollment.enlist', $e) }}" class="card grid gap-3 sm:grid-cols-3 sm:items-end">
                    @csrf
                    <h2 class="h2 sm:col-span-3">{{ __('college.enlist_block') }}</h2>
                    <p class="muted text-sm sm:col-span-3">{{ __('college.block_help') }}</p>
                    <x-field name="block_code" :label="__('college.block_code')" type="select" required :options="$blocks->mapWithKeys(fn ($b) => [$b->block_code => $b->block_code])->all()" />
                    <x-field name="term" :label="__('college.term')" type="select" required :options="$terms" />
                    <div><button class="btn min-h-11">{{ __('college.enlist_block') }}</button></div>
                </form>
            @endif

            @if($offerings->isNotEmpty())
                <form method="post" action="{{ route('college.enrollment.enlist', $e) }}" class="card grid gap-3 sm:grid-cols-3 sm:items-end">
                    @csrf
                    <h2 class="h2 sm:col-span-3">{{ __('college.class') }}</h2>
                    <x-field class="sm:col-span-2" name="course_offering_id" :label="__('college.class')" type="select" required
                        :options="$offerings->mapWithKeys(fn ($o) => [$o->id => $o->code.' · '.$o->course?->code.' · '.($terms[$o->term] ?? '').' · '.__('college.seats_left', ['left' => $o->seatsLeft(), 'cap' => $o->capacity])])->all()" />
                    <div><button class="btn btn-primary min-h-11">{{ __('college.add_course') }}</button></div>
                </form>
            @endif

            <section class="card p-0">
                <h2 class="h2 px-6 pt-5">{{ __('college.enlisted') }}</h2>
                @if($e->enlistments->isEmpty())
                    <x-empty icon="book" :title="__('college.no_enlisted')" :text="__('college.no_enlisted_text')" />
                @else
                    <form id="grades" method="post" action="{{ route('college.enrollment.grades', $e) }}">@csrf</form>
                    <ul class="mt-2 divide-y divide-slate-100 dark:divide-white/10">
                        @foreach($e->enlistments->sortBy(['term', 'id']) as $x)
                            <li class="flex flex-wrap items-center gap-3 px-6 py-3">
                                <div class="min-w-0 flex-1">
                                    <div class="font-medium">{{ $x->course?->code }} · {{ $x->course?->title }}</div>
                                    <div class="text-xs text-slate-500">{{ $terms[$x->term] ?? \App\Services\Tertiary::termLabel($x->term) }} · {{ $x->course?->units() }} {{ __('college.units') }}{{ $x->offering ? ' · '.$x->offering->code : '' }}@if(($x->status ?? 'enlisted') !== 'enlisted') · <span class="font-medium">{{ __('college.status_'.$x->status) }}</span>@endif</div>
                                </div>
                                <label class="sr-only" for="g{{ $x->id }}">{{ __('college.grade') }}</label>
                                <input id="g{{ $x->id }}" form="grades" type="number" step="0.01" min="0" max="100" name="grades[{{ $x->id }}][grade]" value="{{ $x->grade }}" class="input min-h-11 w-24">
                                <label class="sr-only" for="c{{ $x->id }}">{{ __('college.code') }}</label>
                                <select id="c{{ $x->id }}" form="grades" name="grades[{{ $x->id }}][code]" class="input min-h-11 w-24"><option value="">—</option>@foreach(\App\Models\Enlistment::CODES as $k => $v)<option value="{{ $k }}" @selected($x->grade_code === $k)>{{ $k }}</option>@endforeach</select>
                                @if($x->status === 'pending')
                                    <form method="post" action="{{ route('college.enrollment.approve', [$e, $x]) }}">@csrf<button class="btn btn-sm min-h-11">{{ __('college.approve') }}</button></form>
                                @endif
                                @if($x->grade === null && $x->grade_code === null)
                                    <form method="post" action="{{ route('college.enrollment.drop', [$e, $x]) }}" x-data x-on:submit="confirmEvent($event, { body: @js(__('college.remove_confirm')), verb: @js(__('college.remove')) })">@csrf @method('delete')
                                        <button class="btn btn-sm min-h-11">{{ __('college.remove') }}</button></form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    <div class="px-6 py-4"><button form="grades" class="btn btn-primary min-h-11">{{ __('college.save_grades') }}</button></div>
                @endif
            </section>
        </div>
    </div>
</x-layouts.app>
