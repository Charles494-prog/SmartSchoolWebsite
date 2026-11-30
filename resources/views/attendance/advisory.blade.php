<x-layouts.app title="Advisory monitor">
    <x-page-header title="Advisory monitor" subtitle="Your advisory students' absences and lates in every subject. Teachers take attendance in their own classes; this page only shows it." />

    @if($sections->isEmpty())
        <div class="card"><x-empty icon="users" title="You have no advisory class this school year" text="The registrar assigns advisers in Classes & sections." /></div>
    @else
        <form method="get" class="mb-4 flex flex-wrap items-end gap-3">
            <label class="block"><span class="label">Section</span><select name="section" class="input min-h-11" x-data x-on:change="$el.form.requestSubmit()">@foreach($sections as $s)<option value="{{ $s->id }}" @selected($s->id === $section->id)>{{ $s->label() }}</option>@endforeach</select></label>
            <label class="block"><span class="label">Period</span><select name="days" class="input min-h-11" x-data x-on:change="$el.form.requestSubmit()">@foreach([7 => 'Last 7 days', 30 => 'Last 30 days', 90 => 'Last 90 days'] as $v => $l)<option value="{{ $v }}" @selected($days === $v)>{{ $l }}</option>@endforeach</select></label>
            <noscript><button class="btn min-h-11">Show</button></noscript>
        </form>
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>Student</th><th class="text-right">Absent</th><th class="text-right">Late</th>@foreach($subjects as $c)<th class="text-center" title="{{ $c->subject->name }}">{{ \Illuminate\Support\Str::limit($c->subject->name, 10) }}</th>@endforeach</tr></thead>
                <tbody>
                    @forelse($rows as $r)
                        <tr>
                            <td><a href="{{ route('students.show', $r['student']) }}" class="font-medium hover:underline">{{ $r['student']->full_name }}</a>@if($r['absent'] >= 3)<span class="ml-2 rounded-sm bg-rose-100 px-1.5 text-xs font-semibold text-rose-800">Check in with family</span>@endif</td>
                            <td class="text-right tabular-nums {{ $r['absent'] ? 'font-semibold' : 'text-slate-400' }}">{{ $r['absent'] }}</td>
                            <td class="text-right tabular-nums {{ $r['late'] ? '' : 'text-slate-400' }}">{{ $r['late'] }}</td>
                            @foreach($subjects as $c)
                                @php $cell = $r['cells'][$c->id] ?? null; @endphp
                                <td class="text-center text-xs tabular-nums">@if($cell)<span class="{{ $cell['absent'] ? 'font-semibold text-rose-700' : 'text-slate-600' }}">{{ $cell['absent'] }}A</span> <span class="text-slate-500">{{ $cell['late'] }}L</span>@else<span class="text-slate-300">–</span>@endif</td>
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="{{ 3 + $subjects->count() }}"><x-empty icon="users" title="No students yet" text="Students show here once enrolled." /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <p class="muted mt-3">A = absent, L = late. Flagged when a student has 3 or more absences in the period.</p>
    @endif
</x-layouts.app>
