<x-layouts.app title="Discipline record">
    <x-page-header :title="$incident->student->full_name" :subtitle="$incident->categoryLabel().' · '.$incident->occurred_at->format('M j, Y').' · '.ampm($incident->occurred_at->format('H:i'))" :back="route('discipline.index')" backLabel="All incidents">
        <a href="{{ route('discipline.edit', $incident) }}" class="btn min-h-11"><x-icon name="pencil" class="h-4 w-4" /> Edit</a>
        @if(auth()->user()->hasRole('admin', 'guidance'))
            <form method="post" action="{{ route('discipline.destroy', $incident) }}" x-data x-on:submit="if (!confirm('Delete this incident permanently?')) $event.preventDefault()">
                @csrf @method('DELETE')
                <button class="btn min-h-11"><x-icon name="trash" class="h-4 w-4" /> Delete</button>
            </form>
        @endif
    </x-page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="card lg:col-span-2" aria-labelledby="details">
            <h2 id="details" class="h2">What happened</h2>
            <dl class="mt-3 grid gap-3 text-sm sm:grid-cols-2">
                <div><dt class="text-slate-500">Status</dt><dd class="font-medium">{{ ucfirst($incident->status) }}{{ $incident->resolved_at ? ' on '.$incident->resolved_at->format('M j, Y') : '' }}</dd></div>
                <div><dt class="text-slate-500">Where</dt><dd class="font-medium">{{ $incident->location ?: '—' }}</dd></div>
                <div><dt class="text-slate-500">Recorded by</dt><dd class="font-medium">{{ $incident->recorder?->name ?? '—' }}</dd></div>
                <div><dt class="text-slate-500">Sanction</dt><dd class="font-medium">{{ $incident->sanctionLabel() ?? 'None' }}@if($incident->sanction_from) · {{ $incident->sanction_from->format('M j, Y') }}{{ $incident->sanction_until ? ' – '.$incident->sanction_until->format('M j, Y') : '' }}@endif</dd></div>
            </dl>
            <p class="mt-4 whitespace-pre-line">{{ $incident->description }}</p>
            @if($incident->sanction_details)
                <h3 class="mt-4 font-semibold">Sanction details</h3>
                <p class="mt-1 whitespace-pre-line">{{ $incident->sanction_details }}</p>
            @endif
            @if($incident->parent_summary)
                <h3 class="mt-4 font-semibold">Summary parents see</h3>
                <p class="mt-1 whitespace-pre-line">{{ $incident->parent_summary }}</p>
            @endif
        </section>

        <div class="grid h-fit gap-6">
            @if($incident->status === 'open')
                <form method="post" action="{{ route('discipline.resolve', $incident) }}" class="card grid gap-3" aria-labelledby="resolve">
                    @csrf
                    <h2 id="resolve" class="h2">Resolve</h2>
                    <x-field name="parent_summary" label="Short summary for parents" type="textarea" required help="Parents see only this, the kind of incident, the date and the sanction." />
                    <div><button class="btn btn-primary min-h-11">Mark resolved</button></div>
                </form>
            @endif
            <section class="card" aria-labelledby="history">
                <h2 id="history" class="h2">Other incidents</h2>
                <ul class="mt-2 grid gap-2 text-sm">
                    @forelse($history as $h)
                        <li><a class="underline" href="{{ route('discipline.show', $h) }}">{{ $h->occurred_at->format('M j, Y') }} · {{ $h->categoryLabel() }}</a> <span class="text-slate-500">({{ $h->status }})</span></li>
                    @empty
                        <li class="text-slate-500">None.</li>
                    @endforelse
                </ul>
            </section>
        </div>
    </div>
</x-layouts.app>
