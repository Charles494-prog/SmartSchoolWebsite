<x-layouts.app :title="__('college.offerings_title')">
    <x-page-header :title="__('college.offerings_title')" :subtitle="__('college.offerings_sub')" :back="route('college.students')" :back-label="__('college.students_title')" />

    <form method="get" class="mb-4 flex flex-wrap items-end gap-2">
        <x-field name="term" :label="__('college.term')" type="select" required :options="$terms" :value="$term" />
        <button class="btn min-h-11">{{ __('college.filter') }}</button>
    </form>
    @error('offering')<x-alert type="error">{{ $message }}</x-alert>@enderror

    <div class="grid gap-6 lg:grid-cols-5">
        <section class="card p-0 lg:col-span-3" aria-labelledby="list">
            <h2 id="list" class="h2 px-6 pt-5">{{ $terms[$term] ?? '' }}</h2>
            @if($rows->isEmpty())
                <x-empty icon="book" :title="__('college.no_offerings')" :text="__('college.no_offerings_text')" />
            @else
                <ul class="mt-2 divide-y divide-slate-100 dark:divide-white/10">
                    @foreach($rows as $o)
                        <li class="flex flex-wrap items-center gap-3 px-6 py-3">
                            <div class="min-w-0 flex-1">
                                <div class="font-medium">{{ $o->code }} · {{ $o->course?->code }} {{ $o->course?->title }}</div>
                                <div class="text-xs text-slate-500">
                                    {{ $o->days ?: '—' }}@if($o->starts_at) {{ ampm(substr($o->starts_at, 0, 5)) }}–{{ ampm(substr($o->ends_at, 0, 5)) }}@endif{{ $o->room ? ' · '.$o->room : '' }}
                                    · {{ __('college.seats_left', ['left' => $o->seatsLeft(), 'cap' => $o->capacity]) }}@if($o->waitlisted_count) · {{ __('college.waitlist_count', ['n' => $o->waitlisted_count]) }}@endif
                                </div>
                            </div>
                            <form method="post" action="{{ route('college.offerings.destroy', $o) }}" x-data x-on:submit="confirmEvent($event, { body: @js(__('college.delete_offering_confirm')), verb: @js(__('college.delete_offering')) })">@csrf @method('delete')
                                <button class="btn btn-sm min-h-11">{{ __('college.delete_offering') }}</button>
                            </form>
                        </li>
                    @endforeach
                </ul>
                <div class="px-6 py-4">{{ $rows->links() }}</div>
            @endif
        </section>

        <form method="post" action="{{ route('college.offerings.store') }}" class="card grid h-fit gap-3 lg:col-span-2" aria-labelledby="new">
            @csrf
            <h2 id="new" class="h2">{{ __('college.new_offering') }}</h2>
            <input type="hidden" name="term" value="{{ $term }}">
            <x-field name="course_id" :label="__('college.course')" type="select" required :options="$courses->mapWithKeys(fn ($c) => [$c->id => $c->code.' · '.$c->title])->all()" />
            <x-field name="code" :label="__('college.offering_code')" required placeholder="BSIT 1-A" />
            <div class="grid gap-3 sm:grid-cols-2">
                <x-field name="program_id" :label="__('college.program')" type="select" :options="$programs->all()" />
                <x-field name="block_code" :label="__('college.block_code')" />
                <x-field name="capacity" :label="__('college.capacity')" type="number" min="1" max="1000" value="40" required />
                <x-field name="room" :label="__('college.room')" />
                <x-field name="days" :label="__('college.days')" placeholder="MWF" />
                <div></div>
                <x-field name="starts_at" :label="__('college.starts')" type="time" />
                <x-field name="ends_at" :label="__('college.ends')" type="time" />
            </div>
            <div><button class="btn btn-primary min-h-11">{{ __('college.new_offering') }}</button></div>
        </form>
        <form method="post" action="{{ route('college.offerings.generate') }}" class="card grid h-fit gap-3 lg:col-span-5" aria-labelledby="gen">
            @csrf
            <h2 id="gen" class="h2">{{ __('college.generate_title') }}</h2>
            <p class="muted text-sm">{{ __('college.generate_help') }}</p>
            @error('program_id')<x-alert type="error">{{ $message }}</x-alert>@enderror
            <input type="hidden" name="term" value="{{ $term }}">
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <x-field name="program_id" :label="__('college.program')" type="select" required :options="$programs->all()" />
                <x-field name="year_level" :label="__('college.year_level')" type="number" min="1" max="10" value="1" required />
                <x-field name="blocks" :label="__('college.blocks')" type="number" min="1" max="20" value="1" required />
                <x-field name="capacity" :label="__('college.capacity')" type="number" min="1" max="1000" value="40" required />
            </div>
            <div><button class="btn min-h-11">{{ __('college.generate') }}</button></div>
        </form>
    </div>
</x-layouts.app>
