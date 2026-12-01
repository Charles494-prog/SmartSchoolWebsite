<x-layouts.app title="Scholarship application">
    <x-page-header :title="$app->scholarship->name" :subtitle="$app->student->full_name.' · '.($app->schoolYear?->name ?? '')" :back="route('scholarships.index')" back-label="Scholarships" />
    <div class="grid max-w-4xl gap-6 lg:grid-cols-3">
        <section class="card lg:col-span-2">
            <div class="flex items-center gap-2"><h2 class="h2 flex-1">Why the family is applying</h2><x-status :value="$app->status" /></div>
            <p class="mt-3 whitespace-pre-line text-sm">{{ $app->reason }}</p>
            <p class="mt-4 text-xs text-slate-500">Sent {{ $app->created_at->format('M j, Y') }} {{ ampm($app->created_at->format('H:i')) }} by {{ $app->applicant?->name ?? 'unknown' }}. Private: only reviewers can read this.</p>
            @if($app->decided_at)
                <p class="mt-3 text-sm">Decided by {{ $app->decider?->name }} on {{ $app->decided_at->format('M j, Y') }}.@if($app->decision_note) Note: {{ $app->decision_note }}@endif</p>
            @endif
        </section>
        <aside class="card">
            <h2 class="h2">Program</h2>
            <dl class="mt-2 space-y-2 text-sm">
                <div><dt class="text-slate-500">Slots</dt><dd class="tabular-nums">{{ $taken }}{{ $app->scholarship->slots !== null ? ' of '.$app->scholarship->slots.' filled' : ' approved (no limit)' }}</dd></div>
                @if($app->scholarship->discount)<div><dt class="text-slate-500">Discount Finance applies</dt><dd>{{ $app->scholarship->discount->name }}</dd></div>@endif
                @if($app->scholarship->requirements)<div><dt class="text-slate-500">Requirements</dt><dd class="whitespace-pre-line">{{ $app->scholarship->requirements }}</dd></div>@endif
            </dl>
        </aside>
        @if($app->status === 'pending')
            <form method="post" action="{{ route('scholarships.decide', $app) }}" class="card lg:col-span-2" x-data="{ status: '' }"
                  x-on:submit="status === 'rejected' && confirmEvent($event, { body: 'Mark this application as not approved? The family will be told.', verb: 'Mark not approved' })">
                @csrf
                <h2 class="h2">Decision</h2>
                <x-field name="note" label="Note to the family (optional)" type="textarea" class="mt-3" />
                <div class="mt-4 flex flex-wrap gap-2">
                    <button name="status" value="approved" class="btn btn-primary min-h-11" x-on:click="status = 'approved'">Approve</button>
                    <button name="status" value="rejected" class="btn min-h-11" x-on:click="status = 'rejected'">Not approve</button>
                </div>
            </form>
        @endif
    </div>
</x-layouts.app>
