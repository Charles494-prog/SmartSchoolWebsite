<x-layouts.app :title="__('college.portal_title')">
    <x-page-header :title="__('college.portal_title')" :subtitle="__('college.portal_sub')" />

    @if(! $e)
        <x-empty icon="book" :title="__('college.not_college')" :text="__('college.not_college_text')" />
    @else
        @php $fmt = fn ($n) => rtrim(rtrim(number_format((float) $n, 1), '0'), '.'); @endphp
        <form method="get" class="mb-4 flex flex-wrap items-end gap-2">
            <x-field name="term" :label="__('college.term')" type="select" required :options="$terms" :value="$term" />
            <button class="btn min-h-11">{{ __('college.filter') }}</button>
        </form>

        <div class="mb-4 grid gap-4 sm:grid-cols-2">
            <x-stat :label="__('college.units')" :value="$max !== null ? __('college.units_taken', ['n' => $fmt($units), 'max' => $fmt($max)]) : __('college.units_taken_nomax', ['n' => $fmt($units)])" />
            @php
                $when = fn ($d) => $d->format('M j, Y').' '.ampm($d->format('H:i'));
                $window = $open
                    ? ($program->enlistment_closes_at ? __('college.window_open_until', ['date' => $when($program->enlistment_closes_at)]) : __('college.window_open'))
                    : ($program?->enlistment_opens_at?->isFuture() ? __('college.window_opens', ['date' => $when($program->enlistment_opens_at)]) : __('college.window_closed'));
            @endphp
            <x-stat :label="__('college.enlistment_title')" :value="$window" />
        </div>
        @if($underMin)
            <x-alert type="warning" class="mb-4">{{ __('college.under_min', ['min' => $fmt($underMin)]) }}</x-alert>
        @endif
        @error('course_offering_id')<x-alert type="error" class="mb-4">{{ $message }}</x-alert>@enderror

        <div class="grid gap-6 lg:grid-cols-2">
            <section class="card p-0" aria-labelledby="mine">
                <h2 id="mine" class="h2 px-6 pt-5">{{ __('college.my_classes') }}</h2>
                @if($mine->isEmpty())
                    <x-empty icon="book" :title="__('college.no_enlisted')" :text="__('college.portal_sub')" />
                @else
                    <ul class="mt-2 divide-y divide-slate-100 dark:divide-white/10">
                        @foreach($mine as $x)
                            <li class="flex flex-wrap items-center gap-3 px-6 py-3">
                                <div class="min-w-0 flex-1">
                                    <div class="font-medium">{{ $x->course?->code }} · {{ $x->course?->title }}</div>
                                    <div class="text-xs text-slate-500">
                                        {{ $x->offering?->code }} · {{ $x->course?->units() }} {{ __('college.units') }}
                                        · <span class="font-medium">{{ __('college.status_'.($x->status ?? 'enlisted')) }}</span>
                                    </div>
                                </div>
                                @if($open && $x->grade === null && $x->grade_code === null)
                                    <form method="post" action="{{ route('portal.enlist.drop', $x) }}" x-data x-on:submit="confirmEvent($event, { body: @js(__('college.drop_confirm')), verb: @js(__('college.drop')) })">@csrf @method('delete')
                                        <button class="btn btn-sm min-h-11">{{ __('college.drop') }}</button>
                                    </form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <div class="grid h-fit gap-6">
                @if(! $open)
                    <x-alert type="info">{{ __('college.window_closed') }}</x-alert>
                @else
                    @if($mode !== 'self' && $blocks->isNotEmpty())
                        <form method="post" action="{{ route('portal.enlist.store') }}" class="card grid gap-3" x-data="{ busy: false }" x-on:submit="busy = true">
                            @csrf
                            <h2 class="h2">{{ __('college.choose_block') }}</h2>
                            <p class="muted text-sm">{{ __('college.block_help') }}</p>
                            <input type="hidden" name="term" value="{{ $term }}">
                            <x-field name="block_code" :label="__('college.block_code')" type="select" required :options="$blocks->mapWithKeys(fn ($b) => [$b => $b])->all()" />
                            <div><button class="btn btn-primary min-h-11" x-bind:disabled="busy">{{ __('college.enlist_block') }}</button></div>
                        </form>
                    @endif
                    @if($mode !== 'block')
                        <section class="card p-0" aria-labelledby="avail">
                            <h2 id="avail" class="h2 px-6 pt-5">{{ __('college.available') }}</h2>
                            @if($offerings->isEmpty())
                                <x-empty icon="book" :title="__('college.no_available')" />
                            @else
                                <ul class="mt-2 divide-y divide-slate-100 dark:divide-white/10">
                                    @foreach($offerings as $o)
                                        <li class="flex flex-wrap items-center gap-3 px-6 py-3">
                                            <div class="min-w-0 flex-1">
                                                <div class="font-medium">{{ $o->course?->code }} · {{ $o->course?->title }}</div>
                                                <div class="text-xs text-slate-500">
                                                    {{ $o->code }} · {{ $o->course?->units() }} {{ __('college.units') }} ·
                                                    @if($o->days && $o->starts_at){{ $o->days }} {{ ampm(substr($o->starts_at, 0, 5)) }}–{{ ampm(substr($o->ends_at, 0, 5)) }}@else{{ __('college.schedule_tba') }}@endif
                                                    · {{ __('college.seats_left', ['left' => $o->seatsLeft(), 'cap' => $o->capacity]) }}
                                                </div>
                                            </div>
                                            <form method="post" action="{{ route('portal.enlist.store') }}" x-data="{ busy: false }" x-on:submit="busy = true">@csrf
                                                <input type="hidden" name="course_offering_id" value="{{ $o->id }}">
                                                <button class="btn btn-sm min-h-11" x-bind:disabled="busy">{{ __('college.add') }}</button>
                                            </form>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </section>
                    @endif
                @endif
            </div>
        </div>
    @endif
</x-layouts.app>
