<x-layouts.app title="Early warnings">
    <h1 class="h1 mb-2">Early warnings</h1>
    <p class="mb-4 text-sm text-slate-600 dark:text-slate-400">
        {{ $scope === 'all' ? 'Students' : 'Students in your advisory class' }} with {{ $t['absences'] }}+ absences (and rising), scores down {{ $t['grade_drop'] }}+ points, or {{ $t['missing'] }}+ missing pieces of work in the last {{ $t['window'] }} days.
        A digest is sent {{ $frequency === 'daily' ? 'every morning' : 'every Monday morning' }}{{ $email ? ' in the app and by email' : ' in the app' }}.
    </p>

    @if($flags->isEmpty())
        <x-empty icon="check" title="No students flagged" text="Nobody crosses the warning thresholds right now." />
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>Student</th><th>Section</th><th>Why</th></tr></thead>
                <tbody>
                @foreach($flags as $f)
                    <tr>
                        <td class="font-medium">{{ $f['enrollment']->student?->full_name }}</td>
                        <td class="whitespace-nowrap">{{ $f['enrollment']->section?->gradeLevel?->name }} – {{ $f['enrollment']->section?->name }}</td>
                        <td><ul class="list-disc pl-4">@foreach($f['reasons'] as $why)<li>{{ $why }}</li>@endforeach</ul></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if($canEdit)
        <h2 class="h2 mb-2 mt-8">Warning rules</h2>
        <form method="post" action="{{ route('early-warning.settings') }}" class="card grid gap-4 sm:grid-cols-2" x-data="{ busy: false }" x-on:submit="busy = true">
            @csrf
            <x-field name="ew_frequency" label="Send the digest" type="select" :options="['weekly' => 'Weekly (Mondays)', 'daily' => 'Daily']" :value="$frequency" required />
            <x-field name="ew_window_days" label="Look back (days)" type="number" :value="$t['window']" required />
            <x-field name="ew_absences" label="Absences that trigger a warning" type="number" :value="$t['absences']" required />
            <x-field name="ew_grade_drop" label="Score drop that triggers a warning (points)" type="number" :value="$t['grade_drop']" required />
            <x-field name="ew_missing_work" label="Missing work that triggers a warning" type="number" :value="$t['missing']" required />
            <label class="flex min-h-11 items-center gap-2 text-sm"><input type="checkbox" name="ew_email" value="1" @checked($email)> Also send by email</label>
            <div class="sm:col-span-2"><button class="btn btn-primary min-h-11" x-bind:disabled="busy"><span x-show="!busy">Save rules</span><span x-show="busy" x-cloak>Saving…</span></button></div>
        </form>
    @endif
</x-layouts.app>
