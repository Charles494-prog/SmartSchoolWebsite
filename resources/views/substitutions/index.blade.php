<x-layouts.app title="Substitutes">
    <x-page-header title="Substitute teachers" subtitle="Mark a teacher absent, then pick a free teacher for each of their classes. Teachers who teach the same subject are listed first." />

    <div class="grid gap-6 lg:grid-cols-5">
        <section class="card p-0 lg:col-span-3" aria-labelledby="absent-day">
            <div class="flex flex-wrap items-end gap-3 px-6 pt-5">
                <h2 id="absent-day" class="h2 flex-1">Absent on {{ $date->format('M j, Y') }}</h2>
                <form method="get" class="flex items-end gap-2">
                    <label class="sr-only" for="pick-date">Date</label>
                    <input id="pick-date" type="date" name="date" value="{{ $date->toDateString() }}" class="input min-h-11">
                    <button class="btn min-h-11">Show</button>
                </form>
            </div>
            <ul class="mt-3 divide-y divide-slate-100 dark:divide-white/10">
                @forelse($absences as $a)
                    <li class="flex flex-wrap items-center gap-3 px-6 py-3">
                        <div class="min-w-0 flex-1">
                            <div class="font-medium">{{ $a->teacher->name }}</div>
                            <div class="text-xs text-slate-500">{{ $a->reason ?: 'No reason given' }} · {{ $a->substitutions_count }} {{ str('class')->plural($a->substitutions_count) }} covered</div>
                        </div>
                        <a href="{{ route('substitutions.show', $a) }}" class="btn btn-sm min-h-11">Assign substitutes</a>
                    </li>
                @empty
                    <li class="px-6"><x-empty icon="users" title="No teacher marked absent" text="Use the form to mark a teacher absent for this day." /></li>
                @endforelse
            </ul>
        </section>

        <form method="post" action="{{ route('substitutions.store') }}" class="card grid h-fit gap-3 lg:col-span-2" aria-labelledby="mark">
            @csrf
            <h2 id="mark" class="h2">Mark a teacher absent</h2>
            <x-field name="teacher_id" label="Teacher" type="select" :options="$teachers->pluck('name', 'id')" required />
            <x-field name="date" label="Date" type="date" :value="$date->toDateString()" required />
            <x-field name="reason" label="Reason (optional)" placeholder="Sick leave" />
            <div><button class="btn btn-primary min-h-11" @disabled($teachers->isEmpty())>Mark absent</button></div>
        </form>
    </div>
</x-layouts.app>
