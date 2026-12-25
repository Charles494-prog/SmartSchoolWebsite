<x-layouts.app :title="__('conferences.portal_title')">
    <x-page-header :title="__('conferences.portal_title')" :subtitle="__('conferences.portal_subtitle')" />

    @error('slot')<x-alert type="error">{{ $message }}</x-alert>@enderror

    <section class="card mb-6 p-0" aria-labelledby="booked">
        <h2 id="booked" class="h2 px-6 pt-5">{{ __('conferences.my_bookings') }}</h2>
        <ul class="mt-2 divide-y divide-slate-100 dark:divide-white/10">
            @forelse($mine as $s)
                <li class="flex flex-wrap items-center gap-3 px-6 py-3">
                    <div class="min-w-0 flex-1">
                        <div class="font-medium tabular-nums">{{ $s->when() }}</div>
                        <div class="text-xs text-slate-500">{{ $s->teacher?->name }} · {{ __('conferences.about', ['name' => $s->student?->full_name]) }}{{ $s->location ? ' · '.$s->location : '' }}</div>
                    </div>
                    <form method="post" action="{{ route('portal.conferences.cancel', $s) }}" x-data data-confirm="{{ __('conferences.confirm_cancel') }}" data-confirm-verb="{{ __('conferences.cancel') }}">@csrf
                        <button class="btn btn-sm min-h-11">{{ __('conferences.cancel') }}</button></form>
                </li>
            @empty
                <li class="px-6 py-4 text-sm text-slate-500">{{ __('conferences.no_bookings') }}</li>
            @endforelse
        </ul>
    </section>

    @forelse($children as $child)
        <section class="card mb-6" aria-labelledby="child-{{ $child->id }}">
            <h2 id="child-{{ $child->id }}" class="h2">{{ __('conferences.teachers_of', ['name' => $child->full_name]) }}</h2>
            @php($ids = $teachersByChild[$child->id] ?? [])
            @forelse($teachers->whereIn('id', $ids) as $t)
                <div class="mt-4">
                    <div class="font-medium">{{ $t->name }}</div>
                    @php($times = $open->get($t->id, collect()))
                    @if($times->isEmpty())
                        <p class="text-sm text-slate-500">{{ __('conferences.no_open') }}</p>
                    @else
                        <form method="post" class="mt-2 grid gap-3 lg:flex lg:flex-wrap lg:items-end" x-data="{ slot: '{{ $times->first()->id }}' }" :action="'{{ url('portal/conferences') }}/' + slot + '/book'" action="{{ route('portal.conferences.book', $times->first()) }}">
                            @csrf
                            <input type="hidden" name="student_id" value="{{ $child->id }}">
                            <div class="min-w-0 flex-1">
                                <label class="label" for="t-{{ $child->id }}-{{ $t->id }}">{{ __('conferences.time') }}</label>
                                <select id="t-{{ $child->id }}-{{ $t->id }}" class="input min-h-11" x-model="slot">
                                    @foreach($times as $s)<option value="{{ $s->id }}">{{ $s->when() }}{{ $s->location ? ' · '.$s->location : '' }}</option>@endforeach
                                </select>
                            </div>
                            <div class="min-w-0 flex-1">
                                <label class="label" for="topic-{{ $child->id }}-{{ $t->id }}">{{ __('conferences.topic') }}</label>
                                <input id="topic-{{ $child->id }}-{{ $t->id }}" name="topic" maxlength="200" class="input min-h-11" placeholder="{{ __('conferences.topic_placeholder') }}">
                            </div>
                            <button class="btn btn-primary min-h-11">{{ __('conferences.book') }}</button>
                        </form>
                    @endif
                </div>
            @empty
                <p class="mt-2 text-sm text-slate-500">{{ __('conferences.no_teachers') }}</p>
            @endforelse
        </section>
    @empty
        <div class="card"><x-empty icon="users" :title="__('conferences.no_children_title')" :text="__('conferences.no_children_text')" /></div>
    @endforelse
</x-layouts.app>
