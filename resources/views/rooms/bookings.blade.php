<x-layouts.app title="Room reservations">
    <x-page-header title="Room reservations" subtitle="Reserve the AVR, gym, library or a classroom. Times that clash with a class or another reservation are refused." />

    @if($approver && $queue->isNotEmpty())
        <section class="card mb-6 p-0" aria-labelledby="queue">
            <h2 id="queue" class="h2 px-6 pt-5">Waiting for your approval ({{ $queue->count() }})</h2>
            <ul class="mt-2 divide-y divide-slate-100 dark:divide-white/10">
                @foreach($queue as $b)
                    <li class="flex flex-wrap items-center gap-3 px-6 py-3">
                        <div class="min-w-0 flex-1">
                            <div class="font-medium">{{ $b->room->name }} · {{ $b->date->format('M j, Y') }} · {{ ampm(substr($b->starts_at, 0, 5)) }}–{{ ampm(substr($b->ends_at, 0, 5)) }}</div>
                            <div class="text-xs text-slate-500">{{ $b->purpose }} · {{ $b->user->name }}{{ $b->attendees ? ' · '.$b->attendees.' people' : '' }}</div>
                        </div>
                        <form method="post" action="{{ route('rooms.bookings.decide', $b) }}" class="flex gap-2" x-data="{ s: '' }" x-on:submit="if (s === 'rejected' && !confirm('Turn down this reservation?')) $event.preventDefault()">@csrf
                            <button name="status" value="approved" class="btn btn-primary btn-sm min-h-11" x-on:click="s = 'approved'">Approve</button>
                            <button name="status" value="rejected" class="btn btn-sm min-h-11" x-on:click="s = 'rejected'">Not approve</button>
                        </form>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <div class="grid gap-6 lg:grid-cols-5">
        <section class="card lg:col-span-3" aria-labelledby="day">
            <div class="flex flex-wrap items-end gap-3">
                <h2 id="day" class="h2 flex-1">{{ $date->format('D, M j, Y') }}</h2>
                <form method="get" class="flex items-end gap-2">
                    <label class="sr-only" for="pick-date">Date</label>
                    <input id="pick-date" type="date" name="date" value="{{ $date->toDateString() }}" class="input min-h-11">
                    <button class="btn min-h-11">Show</button>
                </form>
            </div>
            @if($rooms->isEmpty())
                <x-empty icon="home" title="No rooms yet" text="Add rooms in School setup → Rooms first." />
            @else
                <ul class="mt-4 divide-y divide-slate-100 dark:divide-white/10">
                    @foreach($rooms as $r)
                        <li class="py-3">
                            <div class="flex items-baseline gap-2"><span class="font-medium">{{ $r->name }}</span><span class="text-xs text-slate-500">{{ $r->capacity }} seats{{ $r->building ? ' · '.$r->building : '' }}</span></div>
                            @forelse($day[$r->id] ?? [] as $b)
                                <div class="mt-1 flex flex-wrap items-center gap-2 text-sm">
                                    <span class="tabular-nums">{{ ampm(substr($b->starts_at, 0, 5)) }}–{{ ampm(substr($b->ends_at, 0, 5)) }}</span>
                                    <span class="min-w-0 truncate text-slate-600 dark:text-slate-400">{{ $b->purpose }}</span>
                                    <x-status :value="$b->status" />
                                </div>
                            @empty
                                <div class="mt-1 text-sm text-slate-500">Free (outside class hours)</div>
                            @endforelse
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <form method="post" action="{{ route('rooms.bookings.store') }}" class="card grid h-fit gap-3 lg:col-span-2" aria-labelledby="new">
            @csrf
            <h2 id="new" class="h2">Request a room</h2>
            <x-field name="room_id" label="Room" type="select" :options="$rooms->mapWithKeys(fn ($r) => [$r->id => $r->name.' · '.$r->capacity.' seats'])" required />
            <x-field name="date" label="Date" type="date" :value="$date->toDateString()" required />
            <div class="grid grid-cols-2 gap-3">
                <x-field name="starts_at" label="From" type="time" required />
                <x-field name="ends_at" label="Until" type="time" required />
            </div>
            <x-field name="purpose" label="What for" required placeholder="Parents' meeting, Grade 10" />
            <x-field name="attendees" label="How many people (optional)" type="number" />
            <div><button class="btn btn-primary min-h-11" @disabled($rooms->isEmpty())>Send request</button></div>
        </form>
    </div>

    <section class="card mt-6 p-0" aria-labelledby="mine">
        <h2 id="mine" class="h2 px-6 pt-5">My reservations</h2>
        <ul class="mt-2 divide-y divide-slate-100 dark:divide-white/10">
            @forelse($mine as $b)
                <li class="flex flex-wrap items-center gap-3 px-6 py-3">
                    <div class="min-w-0 flex-1">
                        <div class="font-medium">{{ $b->room->name }} · {{ $b->date->format('M j, Y') }} · {{ ampm(substr($b->starts_at, 0, 5)) }}–{{ ampm(substr($b->ends_at, 0, 5)) }}</div>
                        <div class="text-xs text-slate-500">{{ $b->purpose }}@if($b->decision_note) · {{ $b->decision_note }}@endif</div>
                    </div>
                    <x-status :value="$b->status" />
                    @if(in_array($b->status, ['pending', 'approved']) && $b->date->gte(today()))
                        <form method="post" action="{{ route('rooms.bookings.cancel', $b) }}" x-data x-on:submit="if (!confirm('Cancel this reservation?')) $event.preventDefault()">@csrf
                            <button class="btn btn-sm min-h-11">Cancel</button></form>
                    @endif
                </li>
            @empty
                <li class="px-6"><x-empty icon="calendar" title="No reservations yet" text="Use the form to request a room." /></li>
            @endforelse
        </ul>
        <div class="px-6 pb-4">{{ $mine->links() }}</div>
    </section>
</x-layouts.app>
