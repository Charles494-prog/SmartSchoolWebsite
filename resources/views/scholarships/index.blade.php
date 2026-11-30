<x-layouts.app title="Scholarships">
    <x-page-header title="Scholarships" :subtitle="$pending.' application(s) waiting for review'" :back="route('students.hub')" back-label="Students hub">
        @if(auth()->user()->hasRole('admin', 'registrar'))<a href="{{ route('crud.index', 'scholarships') }}" class="btn min-h-11"><x-icon name="settings" class="h-4 w-4" /> Scholarship programs</a>@endif
    </x-page-header>

    @if($programs->isNotEmpty())
        <ul class="mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-3" aria-label="Programs">
            @foreach($programs as $p)
                <li class="card p-4">
                    <div class="flex items-start gap-2">
                        <div class="min-w-0 flex-1"><div class="font-semibold">{{ $p->name }}</div>@if($p->sponsor)<div class="text-xs text-slate-500">{{ $p->sponsor }}</div>@endif</div>
                        <span class="badge {{ $p->isOpen() ? 'bg-green-100 text-green-800' : 'bg-slate-100 text-slate-700' }}">{{ $p->isOpen() ? 'Open' : 'Closed' }}</span>
                    </div>
                    <div class="mt-2 text-sm tabular-nums text-slate-600 dark:text-slate-400">{{ $taken[$p->id] ?? 0 }}{{ $p->slots !== null ? ' of '.$p->slots : '' }} approved{{ $p->closes_on ? ' · closes '.$p->closes_on->format('M j, Y') : '' }}</div>
                </li>
            @endforeach
        </ul>
    @endif

    <x-filters :filters="[
        'status' => ['label' => 'Status', 'options' => ['pending' => 'Waiting', 'approved' => 'Approved', 'rejected' => 'Not approved', 'withdrawn' => 'Withdrawn', 'all' => 'All']],
        'scholarship_id' => ['label' => 'Scholarship', 'options' => $programs->pluck('name', 'id')->all()],
    ]" />
    <div class="card overflow-x-auto p-0">
        <table class="table">
            <thead><tr><th>Student</th><th>Scholarship</th><th>Sent</th><th>Status</th><th><span class="sr-only">Open</span></th></tr></thead>
            <tbody>
            @forelse($apps as $a)
                <tr>
                    <td>{{ $a->student->full_name }}</td>
                    <td>{{ $a->scholarship->name }}</td>
                    <td class="whitespace-nowrap">{{ $a->created_at->format('M j, Y') }}</td>
                    <td><x-status :value="$a->status" /></td>
                    <td class="text-right"><a class="btn btn-sm min-h-11" href="{{ route('scholarships.show', $a) }}">{{ $a->status === 'pending' ? 'Review' : 'View' }}</a></td>
                </tr>
            @empty
                <tr><td colspan="5"><x-empty icon="award" title="No applications here" text="{{ $programs->isEmpty() ? 'Add a scholarship program first, then families can apply from their portal.' : 'Try another status.' }}" /></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $apps->links() }}</div>
</x-layouts.app>
