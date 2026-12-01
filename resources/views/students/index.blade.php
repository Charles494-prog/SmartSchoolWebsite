<x-layouts.app title="Students">
    <x-page-header title="Students" :subtitle="$students->total().' students'">@if($canEdit)<a href="{{ route('students.create') }}" class="btn btn-primary"><x-icon name="plus" class="h-4 w-4" /> Add student</a>@endif</x-page-header>
    <x-filters search="Name, student no. or LRN…" :filters="[
        'grade_level_id' => ['label' => 'Grade level', 'options' => $levels->all()],
        'section_id' => ['label' => 'Section', 'options' => $sections->all()],
        'status' => ['label' => 'Status', 'options' => ['active' => 'Active', 'transferred' => 'Transferred', 'graduated' => 'Graduated', 'dropped' => 'Dropped']],
        'sex' => ['label' => 'Sex', 'options' => ['Male' => 'Male', 'Female' => 'Female']],
    ]" />
    @if($canReset)
    <form id="bulk" method="post" action="{{ route('students.bulk-reset') }}" target="_blank" class="mb-3 flex flex-wrap items-center gap-3"
          x-data="{ n: 0 }" x-on:change="n = document.querySelectorAll('input[form=bulk][name=\'student_ids[]\']:checked').length"
          x-on:submit="if (n === 0) { $event.preventDefault(); feedback.error('Select at least one student.'); } else confirmEvent($event, { body: 'Reset the passwords of ' + n + ' selected student(s)? They will be signed out everywhere. A slip sheet with temporary passwords opens once; it is not saved.', verb: 'Reset passwords' })">
        @csrf
        <label class="flex min-h-11 items-center gap-2 text-sm"><input type="checkbox" name="include_guardians" value="1"> Include parent logins</label>
        <button class="btn min-h-11"><x-icon name="key" class="h-4 w-4" /> Reset passwords &amp; print slips (<span x-text="n">0</span>)</button>
    </form>
    @endif
    <div class="card overflow-x-auto p-0">
        <table class="table">
            <thead><tr>@if($canReset)<th class="w-10"><input type="checkbox" form="bulk" aria-label="Select all on this page" x-data x-on:change="document.querySelectorAll('input[form=bulk][name=\'student_ids[]\']').forEach(c => c.checked = $el.checked); document.getElementById('bulk').dispatchEvent(new Event('change'))"></th>@endif<th>Student</th><th>School ID</th><th>LRN</th><th>Grade & section</th><th>Sex</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($students as $s)
                @php $e = $s->enrollments->first(); @endphp
                <tr>
                    @if($canReset)<td><input type="checkbox" form="bulk" name="student_ids[]" value="{{ $s->id }}" aria-label="Select {{ $s->full_name }}" @disabled(! $s->user_id) x-data x-on:change="document.getElementById('bulk').dispatchEvent(new Event('change'))"></td>@endif
                    <td><a class="link" href="{{ route('students.show', $s) }}">{{ $s->full_name }}</a></td>
                    <td>{{ $s->student_no }}</td><td>{{ $s->lrn ?: '—' }}</td>
                    <td>{{ $e ? $e->gradeLevel->name.($e->section ? ' – '.$e->section->name : ' (no section)') : 'Not enrolled this S.Y.' }}</td>
                    <td>{{ $s->sex }}</td><td><x-status :value="$s->status" /></td>
                </tr>
            @empty
                <tr><td colspan="{{ $canReset ? 7 : 6 }}"><x-empty icon="users" title="No students match" text="Try removing a filter or searching another name." /></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $students->links() }}</div>
</x-layouts.app>
