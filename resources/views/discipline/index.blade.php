<x-layouts.app title="Discipline">
    <x-page-header title="Discipline records" subtitle="Confidential. Only guidance, the administrator and the student's adviser can see these, and every view is logged.">
        <a href="{{ route('discipline.create') }}" class="btn btn-primary min-h-11"><x-icon name="plus" class="h-4 w-4" /> Record an incident</a>
    </x-page-header>

    <form method="get" class="card mb-4 flex flex-wrap items-end gap-3" role="search">
        <div class="min-w-0 flex-1">
            <label class="label" for="q">Student</label>
            <input id="q" name="q" value="{{ $q }}" class="input min-h-11" placeholder="Last name, first name or student no.">
        </div>
        <div>
            <label class="label" for="status">Status</label>
            <select id="status" name="status" class="input min-h-11">
                <option value="">All</option>
                <option value="open" @selected($status === 'open')>Open</option>
                <option value="resolved" @selected($status === 'resolved')>Resolved</option>
            </select>
        </div>
        <button class="btn min-h-11">Filter</button>
    </form>

    <section class="card p-0" aria-label="Incidents">
        <ul class="divide-y divide-slate-100 dark:divide-white/10">
            @forelse($incidents as $i)
                <li>
                    <a href="{{ route('discipline.show', $i) }}" class="flex min-h-11 flex-wrap items-center gap-3 px-6 py-3 hover:bg-slate-50 dark:hover:bg-white/5">
                        <div class="min-w-0 flex-1">
                            <div class="font-medium">{{ $i->student->full_name }}</div>
                            <div class="text-xs text-slate-500">{{ $i->occurred_at->format('M j, Y') }} · {{ ampm($i->occurred_at->format('H:i')) }} · {{ $i->categoryLabel() }}{{ $i->sanctionLabel() ? ' · '.$i->sanctionLabel() : '' }}</div>
                        </div>
                        <span class="badge {{ $i->status === 'open' ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-700' }}">{{ ucfirst($i->status) }}</span>
                    </a>
                </li>
            @empty
                <li class="px-6"><x-empty icon="shield" title="No incidents" text="Recorded incidents show here." /></li>
            @endforelse
        </ul>
        <div class="px-6 pb-4">{{ $incidents->links() }}</div>
    </section>
</x-layouts.app>
