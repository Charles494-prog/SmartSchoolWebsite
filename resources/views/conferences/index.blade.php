<x-layouts.app :title="__('conferences.staff_title')">
    <x-page-header :title="__('conferences.staff_title')" :subtitle="__('conferences.staff_subtitle')" />

    <div class="grid gap-6 lg:grid-cols-5">
        <section class="card p-0 lg:col-span-3" aria-labelledby="times">
            <h2 id="times" class="h2 px-6 pt-5">{{ __('conferences.upcoming') }}</h2>
            <ul class="mt-2 divide-y divide-slate-100 dark:divide-white/10">
                @forelse($slots as $s)
                    <li class="flex flex-wrap items-center gap-3 px-6 py-3">
                        <div class="min-w-0 flex-1">
                            <div class="font-medium tabular-nums">{{ $s->when() }}</div>
                            <div class="text-xs text-slate-500">
                                @if($s->isBooked())
                                    {{ $s->parent?->name }} · {{ __('conferences.about', ['name' => $s->student?->full_name]) }}{{ $s->topic ? ' · '.$s->topic : '' }}
                                @else
                                    {{ __('conferences.open') }}{{ $s->location ? ' · '.$s->location : '' }}
                                @endif
                            </div>
                        </div>
                        @if($s->isBooked())<span class="badge bg-green-100 text-green-800">{{ __('conferences.booked') }}</span>@endif
                        <form method="post" action="{{ route('conferences.destroy', $s) }}" x-data data-confirm="{{ $s->isBooked() ? __('conferences.confirm_cancel_booked') : __('conferences.confirm_remove') }}" data-confirm-verb="{{ $s->isBooked() ? __('conferences.cancel_conference') : __('conferences.remove_time') }}">
                            @csrf @method('DELETE')
                            <button class="btn btn-sm min-h-11">{{ $s->isBooked() ? __('conferences.cancel') : __('conferences.remove') }}</button>
                        </form>
                    </li>
                @empty
                    <li class="px-6"><x-empty icon="calendar" :title="__('conferences.empty_title')" :text="__('conferences.empty_text')" /></li>
                @endforelse
            </ul>
            <div class="px-6 pb-4">{{ $slots->links() }}</div>
        </section>

        <form method="post" action="{{ route('conferences.store') }}" class="card grid h-fit gap-3 lg:col-span-2" aria-labelledby="open">
            @csrf
            <h2 id="open" class="h2">{{ __('conferences.open_times') }}</h2>
            <x-field name="date" :label="__('conferences.date')" type="date" :value="today()->addDay()->toDateString()" required />
            <x-field name="start" :label="__('conferences.first_start')" type="time" value="15:00" required />
            <div class="grid grid-cols-2 gap-3">
                <x-field name="minutes" :label="__('conferences.each_lasts')" type="select" :options="collect([10, 15, 20, 30, 45])->mapWithKeys(fn ($m) => [$m => __('conferences.minutes', ['count' => $m])])->put(60, __('conferences.one_hour'))->all()" value="20" required />
                <x-field name="count" :label="__('conferences.how_many')" type="number" value="4" min="1" max="20" required />
            </div>
            <x-field name="location" :label="__('conferences.where')" :placeholder="__('conferences.where_placeholder')" />
            <div><button class="btn btn-primary min-h-11">{{ __('conferences.open_times') }}</button></div>
        </form>
    </div>
</x-layouts.app>
