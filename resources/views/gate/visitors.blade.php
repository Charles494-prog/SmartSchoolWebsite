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
                    <thead><tr><th>Visitor</th><th>Purpose</th><th>Pass</th><th>First in</th><th>Last out</th><th>Status</th><th><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                    @forelse($passes as $p)
                        @php $st = $p->state(); @endphp
                        <tr>
                            <td>
                                <div class="font-medium text-slate-900 dark:text-white">{{ $p->visitor_name }}</div>
                                <div class="text-xs text-slate-500">Issued {{ $when($p->created_at) }}@if($p->issuer) by {{ $p->issuer->name }}@endif</div>
                            </td>
                            <td>{{ $p->purpose }}@if($p->visiting)<div class="text-xs text-slate-500">To see {{ $p->visiting }}</div>@endif</td>
                            <td class="whitespace-nowrap">
                                <div>{{ $p->isTimed() ? 'Timed' : 'One-time' }}</div>
                                <div class="text-xs text-slate-500">{{ $p->entries_count }} {{ \Illuminate\Support\Str::plural('entry', $p->entries_count) }}@if($p->isTimed()) · until {{ ampm($p->expires_at->format('H:i')) }}@endif</div>
                            </td>
                            <td class="whitespace-nowrap">{{ $p->used_at ? $when($p->used_at) : '—' }}</td>
                            <td class="whitespace-nowrap">{{ $p->checked_out_at ? $when($p->checked_out_at) : '—' }}</td>
                            <td><span @class(['inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold',
                                'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/20 dark:text-emerald-300' => $st === 'inside',
                                'bg-slate-100 text-slate-700 dark:bg-white/10 dark:text-slate-300' => in_array($st, ['left', 'expected']),
                                'bg-rose-100 text-rose-800 dark:bg-rose-500/20 dark:text-rose-300' => in_array($st, ['expired', 'revoked', 'overstayed', 'left_overstayed']),
                            ])>{{ \App\Models\VisitorPass::STATUSES[$st] }}</span></td>
                            <td>
                                <div class="flex justify-end gap-1">
                                    @if($st === 'expected')
                                        <a href="{{ route('gate.passes.print', $p) }}" class="btn min-h-11">Pass</a>
                                        <form method="post" action="{{ route('gate.passes.revoke', $p) }}" x-data x-on:submit="if (!confirm('Cancel the pass for {{ e(addslashes($p->visitor_name)) }}? Its QR will be refused.')) $event.preventDefault()">@csrf
                                            <button class="btn min-h-11 text-rose-700">Cancel</button>
                                        </form>
                                    @else
                                        <a href="{{ route('gate.passes.print', $p) }}" class="btn min-h-11">Details</a>
                                    @endif
                                    @if(in_array($st, ['inside', 'overstayed']))
                                        <form method="post" action="{{ route('gate.passes.checkout', $p) }}" x-data x-on:submit="if (!confirm('Mark {{ e(addslashes($p->visitor_name)) }} as left?')) $event.preventDefault()">@csrf
                                            <button class="btn min-h-11">Mark as left</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><x-empty icon="users" title="No visitors found" text="Issue a pass with the form, or remove a filter." /></td></tr>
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
            <fieldset x-data="{ mode: '{{ old('mode', 'once') === 'timed' ? 'timed' : 'once' }}', hours: {{ (int) old('hours', $hours) }} }" class="space-y-3">
                <legend class="label">How the pass works</legend>
                <label class="flex min-h-11 cursor-pointer items-start gap-3 rounded-lg border border-slate-200 p-3 dark:border-white/10">
                    <input type="radio" name="mode" value="once" x-model="mode" class="mt-1 h-4 w-4">
                    <span><span class="block text-sm font-medium">One-time</span><span class="block text-xs text-slate-500">One entry and one exit. After leaving, the pass stops working.</span></span>
                </label>
                <label class="flex min-h-11 cursor-pointer items-start gap-3 rounded-lg border border-slate-200 p-3 dark:border-white/10">
                    <input type="radio" name="mode" value="timed" x-model="mode" class="mt-1 h-4 w-4">
                    <span><span class="block text-sm font-medium">Valid for some hours</span><span class="block text-xs text-slate-500">The visitor may go out and come back until the time ends.</span></span>
                </label>
                @error('mode')<p class="field-error">{{ $message }}</p>@enderror
                <div class="flex flex-wrap gap-2" x-show="mode === 'timed'">
                    @foreach([1, 2, 4, 8] as $h)
                        @if($h <= $maxHours)
                            <button type="button" class="btn min-h-11" x-on:click="hours = {{ $h }}" x-bind:aria-pressed="hours === {{ $h }}" x-bind:class="hours === {{ $h }} && 'btn-primary'">{{ $h }} {{ $h === 1 ? 'hour' : 'hours' }}</button>
                        @endif
                    @endforeach
                </div>
                <div>
                    <label for="f_hours" class="label"><span x-text="mode === 'timed' ? 'Valid for (hours)' : 'Must be used within (hours)'">Valid for (hours)</span><span class="text-red-600"> *</span></label>
                    <input id="f_hours" type="number" name="hours" x-model.number="hours" required min="1" max="{{ $maxHours }}" class="input @error('hours') border-red-500 @enderror">
                    <p class="mt-1 text-xs text-slate-500">Up to {{ $maxHours }} hours.</p>
                    @error('hours')<p class="field-error">{{ $message }}</p>@enderror
                </div>
            </fieldset>
            <button class="btn btn-primary min-h-11 w-full"><x-icon name="plus" class="h-4 w-4" /> Issue pass</button>
            <p class="text-xs text-slate-500">Only a scrambled copy of the QR is saved.</p>
        </form>
        @if(auth()->user()->isAdmin())
            <form method="post" action="{{ route('gate.settings') }}" class="card order-3 space-y-4 lg:col-start-2">
                @csrf
                <h2 class="text-lg font-semibold text-slate-900 dark:text-white">Gate settings</h2>
                <x-field name="visitor_pass_hours" type="number" label="Default hours for a new pass" :value="\App\Models\Setting::get('visitor_pass_hours', 8)" required min="1" max="72" />
                <x-field name="visitor_pass_max_hours" type="number" label="Longest a pass can be valid (hours)" :value="$maxHours" required min="1" max="72" />
                <button class="btn min-h-11 w-full">Save gate settings</button>
            </form>
        @endif
    </div>
</x-layouts.app>
