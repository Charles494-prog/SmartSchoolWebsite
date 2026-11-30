<x-layouts.app title="Teacher conferences">
    <x-page-header title="Teacher conferences" subtitle="Book a meeting with one of your child's teachers. You get a reminder a day before." />

    @error('slot')<x-alert type="error">{{ $message }}</x-alert>@enderror

    <section class="card mb-6 p-0" aria-labelledby="booked">
        <h2 id="booked" class="h2 px-6 pt-5">My bookings</h2>
        <ul class="mt-2 divide-y divide-slate-100 dark:divide-white/10">
            @forelse($mine as $s)
                <li class="flex flex-wrap items-center gap-3 px-6 py-3">
                    <div class="min-w-0 flex-1">
                        <div class="font-medium tabular-nums">{{ $s->when() }}</div>
                        <div class="text-xs text-slate-500">{{ $s->teacher?->name }} · about {{ $s->student?->full_name }}{{ $s->location ? ' · '.$s->location : '' }}</div>
                    </div>
                    <form method="post" action="{{ route('portal.conferences.cancel', $s) }}" x-data x-on:submit="if (!confirm('Cancel this conference?')) $event.preventDefault()">@csrf
                        <button class="btn btn-sm min-h-11">Cancel</button></form>
                </li>
            @empty
                <li class="px-6 py-4 text-sm text-slate-500">No bookings yet.</li>
            @endforelse
        </ul>
    </section>

    @forelse($children as $child)
        <section class="card mb-6" aria-labelledby="child-{{ $child->id }}">
            <h2 id="child-{{ $child->id }}" class="h2">Teachers of {{ $child->full_name }}</h2>
            @php($ids = $teachersByChild[$child->id] ?? [])
            @forelse($teachers->whereIn('id', $ids) as $t)
                <div class="mt-4">
                    <div class="font-medium">{{ $t->name }}</div>
                    @php($times = $open->get($t->id, collect()))
                    @if($times->isEmpty())
                        <p class="text-sm text-slate-500">No open times right now.</p>
                    @else
                        <form method="post" class="mt-2 flex flex-wrap items-end gap-3" x-data="{ slot: '{{ $times->first()->id }}' }" :action="'{{ url('portal/conferences') }}/' + slot + '/book'" action="{{ route('portal.conferences.book', $times->first()) }}">
                            @csrf
                            <input type="hidden" name="student_id" value="{{ $child->id }}">
                            <div class="min-w-0 flex-1">
                                <label class="label" for="t-{{ $child->id }}-{{ $t->id }}">Time</label>
                                <select id="t-{{ $child->id }}-{{ $t->id }}" class="input min-h-11" x-model="slot">
                                    @foreach($times as $s)<option value="{{ $s->id }}">{{ $s->when() }}{{ $s->location ? ' · '.$s->location : '' }}</option>@endforeach
                                </select>
                            </div>
                            <div class="min-w-0 flex-1">
                                <label class="label" for="topic-{{ $child->id }}-{{ $t->id }}">What about (optional)</label>
                                <input id="topic-{{ $child->id }}-{{ $t->id }}" name="topic" maxlength="200" class="input min-h-11" placeholder="Progress in class">
                            </div>
                            <button class="btn btn-primary min-h-11">Book</button>
                        </form>
                    @endif
                </div>
            @empty
                <p class="mt-2 text-sm text-slate-500">No teachers assigned yet.</p>
            @endforelse
        </section>
    @empty
        <div class="card"><x-empty icon="users" title="No linked children" text="Ask the registrar to link your account to your child." /></div>
    @endforelse
</x-layouts.app>
