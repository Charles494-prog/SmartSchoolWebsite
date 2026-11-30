<x-layouts.app title="Class card imports">
    <x-page-header title="Class card imports" subtitle="Teachers asked to copy this content into their classes. Check it, then approve or return it." />
    <div class="card p-0">
        @forelse($pending as $im)
            <a href="{{ route('card-imports.show', $im) }}" class="flex min-h-14 items-center gap-3 border-b border-slate-100 p-4 last:border-0 hover:bg-slate-50 dark:border-slate-800 dark:hover:bg-white/5">
                <x-icon name="inbox" class="h-5 w-5 shrink-0 text-slate-500" />
                <span class="min-w-0 flex-1">
                    <span class="block truncate font-medium">{{ $im->title }}</span>
                    <span class="block truncate text-sm text-slate-500">Into {{ $im->classSubject->label() }} · {{ $im->item_count }} posts · {{ $im->requester?->name ?? 'Unknown' }} · {{ $im->created_at->format('M j, Y') }}</span>
                </span>
                <x-icon name="chevron" class="h-4 w-4 text-slate-400" />
            </a>
        @empty
            <x-empty icon="check-circle" title="Nothing waiting" text="New import requests show up here." />
        @endforelse
    </div>
    <div class="mt-4">{{ $pending->links() }}</div>

    @if($recent->isNotEmpty())
        <h2 class="h2 mt-8 mb-3">You decided recently</h2>
        <ul class="card divide-y divide-slate-100 p-0 text-sm dark:divide-slate-800">
            @foreach($recent as $im)
                <li class="flex items-center gap-3 p-3"><span class="min-w-0 flex-1 truncate">{{ $im->title }} → {{ $im->classSubject->label() }}</span><span class="shrink-0 font-medium">{{ $im->status === 'applied' ? 'Approved' : 'Returned' }} {{ $im->reviewed_at?->format('M j') }}</span></li>
            @endforeach
        </ul>
    @endif
</x-layouts.app>
