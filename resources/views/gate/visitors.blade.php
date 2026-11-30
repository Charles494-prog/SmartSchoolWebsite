@php $when = fn ($t) => \App\Http\Controllers\GateController::when($t); @endphp
<x-layouts.app title="Visitors">
    <x-page-header title="Visitor logbook" :subtitle="$inside.' inside now · '.$todayCount.' passes today'">
        <a href="{{ route('attendance.scan') }}" class="btn min-h-11"><x-icon name="qr" class="h-4 w-4" /> Gate scanner</a>
    </x-page-header>

    <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_340px]">
        <div class="min-w-0 lg:order-1 order-2">
            <x-filters search="Visitor, purpose or person visited…" :filters="[
                'status' => ['label' => 'Status', 'options' => \App\Models\VisitorPass::STATUSES],
                'day' => ['label' => 'Issued', 'options' => ['today' => 'Today', 'yesterday' => 'Yesterday', 'week' => 'Last 7 days', 'month' => 'Last 30 days']],
            ]" />
            <div class="card overflow-x-auto p-0">
                <table class="table">
                    <thead><tr><th>Visitor</th><th>Purpose</th><th>In</th><th>Out</th><th>Status</th><th><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                    @forelse($passes as $p)
                        @php $st = $p->state(); @endphp
                        <tr>
                            <td>
                                <div class="font-medium text-slate-900 dark:text-white">{{ $p->visitor_name }}</div>
                                <div class="text-xs text-slate-500">Issued {{ $when($p->created_at) }}@if($p->issuer) by {{ $p->issuer->name }}@endif</div>
                            </td>
                            <td>{{ $p->purpose }}@if($p->visiting)<div class="text-xs text-slate-500">To see {{ $p->visiting }}</div>@endif</td>
                            <td class="whitespace-nowrap">{{ $p->used_at ? $when($p->used_at) : '—' }}</td>
                            <td class="whitespace-nowrap">{{ $p->checked_out_at ? $when($p->checked_out_at) : '—' }}</td>
                            <td><span @class(['inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold',
                                'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/20 dark:text-emerald-300' => $st === 'inside',
                                'bg-slate-100 text-slate-700 dark:bg-white/10 dark:text-slate-300' => in_array($st, ['left', 'expected']),
                                'bg-rose-100 text-rose-800 dark:bg-rose-500/20 dark:text-rose-300' => in_array($st, ['expired', 'revoked']),
                            ])>{{ \App\Models\VisitorPass::STATUSES[$st] }}</span></td>
                            <td>
                                <div class="flex justify-end gap-1">
                                    @if($st === 'expected')
                                        <a href="{{ route('gate.passes.print', $p) }}" class="btn min-h-11">Pass</a>
                                        <form method="post" action="{{ route('gate.passes.revoke', $p) }}" x-data x-on:submit="if (!confirm('Cancel the pass for {{ e(addslashes($p->visitor_name)) }}? Its QR will be refused.')) $event.preventDefault()">@csrf
                                            <button class="btn min-h-11 text-rose-700">Cancel</button>
                                        </form>
                                    @elseif($st === 'inside')
                                        <form method="post" action="{{ route('gate.passes.checkout', $p) }}" x-data x-on:submit="if (!confirm('Mark {{ e(addslashes($p->visitor_name)) }} as left?')) $event.preventDefault()">@csrf
                                            <button class="btn min-h-11">Mark as left</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><x-empty icon="users" title="No visitors found" text="Issue a pass with the form, or remove a filter." /></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $passes->links() }}</div>
        </div>

        <form method="post" action="{{ route('gate.passes.store') }}" class="card order-1 space-y-4 lg:order-2 lg:sticky lg:top-24">
            @csrf
            <h2 class="text-lg font-semibold text-slate-900 dark:text-white">Issue a visitor pass</h2>
            <x-field name="visitor_name" label="Visitor's name" required />
            <x-field name="purpose" label="Purpose of visit" required placeholder="e.g. Meeting with adviser" />
            <x-field name="visiting" label="Person or office to visit" />
            <x-field name="id_presented" label="ID shown (type only)" placeholder="e.g. Driver's license" help="Do not write the ID number." />
            <x-field name="hours" type="number" label="Valid for (hours)" :value="$hours" required min="1" max="72" />
            <button class="btn btn-primary min-h-11 w-full"><x-icon name="plus" class="h-4 w-4" /> Issue pass</button>
            <p class="text-xs text-slate-500">The QR works once to enter and once to leave. Only a scrambled copy of it is saved.</p>
        </form>
    </div>
</x-layouts.app>
