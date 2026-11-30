<x-layouts.app title="Conduct">
    <x-page-header title="Conduct" subtitle="Conduct matters the school has closed. For questions, message the guidance office." />

    <section class="card p-0" aria-label="Conduct notes">
        <ul class="divide-y divide-slate-100 dark:divide-white/10">
            @forelse($incidents as $i)
                <li class="px-6 py-4">
                    <div class="font-medium">{{ $i->student->first_name }} · {{ $i->categoryLabel() }}</div>
                    <div class="text-xs text-slate-500">{{ $i->occurred_at->format('M j, Y') }}@if($i->sanctionLabel()) · {{ $i->sanctionLabel() }}@if($i->sanction_from) ({{ $i->sanction_from->format('M j, Y') }}{{ $i->sanction_until ? ' – '.$i->sanction_until->format('M j, Y') : '' }})@endif @endif</div>
                    @if($i->parent_summary)<p class="mt-2 text-sm whitespace-pre-line">{{ $i->parent_summary }}</p>@endif
                </li>
            @empty
                <li class="px-6"><x-empty icon="shield" title="Nothing to show" text="There are no conduct notes." /></li>
            @endforelse
        </ul>
        <div class="px-6 pb-4">{{ $incidents->links() }}</div>
    </section>
</x-layouts.app>
