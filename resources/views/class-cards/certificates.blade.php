<x-layouts.app :title="'Certificates · '.$class->subject->name">
    <x-page-header title="Certificates" :subtitle="$class->label().' · lowest overall score '.($class->certificate_min_percent ?? '–').'%'" :back="route('assignments.class', [$class, 'tab' => 'outline'])" :backLabel="$class->subject->name" />
    <div class="card overflow-x-auto p-0">
        <table class="w-full text-sm">
            <thead class="text-left text-xs uppercase text-slate-500"><tr><th class="p-3">Student</th><th class="p-3">Serial</th><th class="p-3">Score</th><th class="p-3">Issued</th><th class="p-3"><span class="sr-only">Actions</span></th></tr></thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                @forelse($students as $s)
                    @php $c = $issued[$s->id] ?? null; @endphp
                    <tr>
                        <td class="p-3 font-medium">{{ $s->full_name }}</td>
                        <td class="p-3 font-mono">{{ $c?->serial ?? '—' }}</td>
                        <td class="p-3">{{ $c ? rtrim(rtrim(number_format($c->percent, 2), '0'), '.').'%' : '—' }}</td>
                        <td class="p-3">
                            @if(! $c) <span class="text-slate-500">Not yet</span>
                            @elseif($c->revoked_at) <span class="font-medium text-rose-700">Revoked {{ $c->revoked_at->format('M j, Y') }}</span>
                            @else {{ $c->issued_at->format('M j, Y') }} @endif
                        </td>
                        <td class="p-3 text-right">
                            @if($c && ! $c->revoked_at)
                                <form method="post" action="{{ route('class-cards.certificates.revoke', $c) }}" x-data x-on:submit="if (!confirm(@js('Revoke certificate '.$c->serial.' for '.$s->full_name.'? The verify page will show it as not valid.'))) $event.preventDefault()">@csrf
                                    <button class="btn btn-sm min-h-11 text-rose-600">Revoke</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5"><x-empty icon="award" title="No students in this class" /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-layouts.app>
