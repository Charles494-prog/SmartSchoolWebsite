<x-layouts.app title="Scholarships">
    <x-page-header title="Scholarships" subtitle="Apply for a scholarship or grant the school offers. The school reviews each application and tells you the result." />

    @if($mine->isNotEmpty())
        <section class="card mb-6 p-0" aria-labelledby="mine">
            <h2 id="mine" class="h2 px-6 pt-5">Your applications</h2>
            <ul class="mt-2 divide-y divide-slate-100 dark:divide-white/10">
                @foreach($mine as $a)
                    <li class="flex flex-wrap items-center gap-3 px-6 py-3">
                        <div class="min-w-0 flex-1"><div class="font-medium">{{ $a->scholarship->name }}</div><div class="text-xs text-slate-500">{{ $a->student->full_name }} · sent {{ $a->created_at->format('M j, Y') }}@if($a->decision_note) · {{ $a->decision_note }}@endif</div></div>
                        <x-status :value="$a->status" />
                        @if($a->status === 'pending')
                            <form method="post" action="{{ route('portal.scholarships.withdraw', $a) }}" x-data x-on:submit="if (!confirm('Withdraw this application?')) $event.preventDefault()">@csrf
                                <button class="btn btn-sm min-h-11">Withdraw</button></form>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @forelse($open as $s)
        <section class="card mb-4 max-w-3xl" x-data="{ open: false }">
            <div class="flex flex-wrap items-start gap-3">
                <div class="min-w-0 flex-1">
                    <h2 class="h2">{{ $s->name }}</h2>
                    @if($s->sponsor)<p class="text-sm text-slate-500">{{ $s->sponsor }}</p>@endif
                    @if($s->description)<p class="mt-2 whitespace-pre-line text-sm">{{ $s->description }}</p>@endif
                    @if($s->requirements)<p class="mt-2 whitespace-pre-line text-sm"><b>What to prepare:</b> {{ $s->requirements }}</p>@endif
                    @if($s->closes_on)<p class="mt-2 text-xs text-slate-500">Apply until {{ $s->closes_on->format('M j, Y') }}</p>@endif
                </div>
                <button type="button" class="btn btn-primary min-h-11" x-on:click="open = !open" :aria-expanded="open">Apply</button>
            </div>
            <form method="post" action="{{ route('portal.scholarships.apply') }}" class="mt-4 grid gap-3 border-t border-slate-100 pt-4 dark:border-white/10" x-show="open" x-cloak>
                @csrf
                <input type="hidden" name="scholarship_id" value="{{ $s->id }}">
                @if($kids->count() > 1)
                    <x-field name="student_id" label="For" type="select" :options="$kids->pluck('full_name', 'id')" required />
                @else
                    <input type="hidden" name="student_id" value="{{ $kids->first()?->id }}">
                @endif
                <x-field name="reason" label="Why are you applying?" type="textarea" required placeholder="Share only what the school needs to decide." />
                <p class="text-xs text-slate-500">Only the registrar, principal and administrator can read this.</p>
                <div><button class="btn btn-primary min-h-11">Send application</button></div>
            </form>
        </section>
    @empty
        <x-empty icon="award" title="No scholarships open right now" text="Check again later or ask the registrar." />
    @endforelse
</x-layouts.app>
