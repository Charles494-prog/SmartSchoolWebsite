<x-layouts.app title="Parent conferences">
    <x-page-header title="Parent conferences" subtitle="Open times parents can book. Parents of students you teach see them in their portal; both of you get a reminder a day before." />

    <div class="grid gap-6 lg:grid-cols-5">
        <section class="card p-0 lg:col-span-3" aria-labelledby="times">
            <h2 id="times" class="h2 px-6 pt-5">Upcoming times</h2>
            <ul class="mt-2 divide-y divide-slate-100 dark:divide-white/10">
                @forelse($slots as $s)
                    <li class="flex flex-wrap items-center gap-3 px-6 py-3">
                        <div class="min-w-0 flex-1">
                            <div class="font-medium tabular-nums">{{ $s->when() }}</div>
                            <div class="text-xs text-slate-500">
                                @if($s->isBooked())
                                    {{ $s->parent?->name }} · about {{ $s->student?->full_name }}{{ $s->topic ? ' · '.$s->topic : '' }}
                                @else
                                    Open{{ $s->location ? ' · '.$s->location : '' }}
                                @endif
                            </div>
                        </div>
                        @if($s->isBooked())<span class="badge bg-green-100 text-green-800">Booked</span>@endif
                        <form method="post" action="{{ route('conferences.destroy', $s) }}" x-data data-confirm="{{ $s->isBooked() ? 'Cancel this booked conference? The parent will be told.' : 'Remove this open time?' }}" data-confirm-verb="{{ $s->isBooked() ? 'Cancel conference' : 'Remove time' }}">
                            @csrf @method('DELETE')
                            <button class="btn btn-sm min-h-11">{{ $s->isBooked() ? 'Cancel' : 'Remove' }}</button>
                        </form>
                    </li>
                @empty
                    <li class="px-6"><x-empty icon="calendar" title="No conference times yet" text="Use the form to open times parents can book." /></li>
                @endforelse
            </ul>
            <div class="px-6 pb-4">{{ $slots->links() }}</div>
        </section>

        <form method="post" action="{{ route('conferences.store') }}" class="card grid h-fit gap-3 lg:col-span-2" aria-labelledby="open">
            @csrf
            <h2 id="open" class="h2">Open times</h2>
            <x-field name="date" label="Date" type="date" :value="today()->addDay()->toDateString()" required />
            <x-field name="start" label="First time starts at" type="time" value="15:00" required />
            <div class="grid grid-cols-2 gap-3">
                <x-field name="minutes" label="Each lasts" type="select" :options="[10 => '10 minutes', 15 => '15 minutes', 20 => '20 minutes', 30 => '30 minutes', 45 => '45 minutes', 60 => '1 hour']" value="20" required />
                <x-field name="count" label="How many" type="number" value="4" min="1" max="20" required />
            </div>
            <x-field name="location" label="Where (optional)" placeholder="Room 701 or online link" />
            <div><button class="btn btn-primary min-h-11">Open times</button></div>
        </form>
    </div>
</x-layouts.app>
