@php($editing = $incident->exists)
<x-layouts.app :title="$editing ? 'Edit incident' : 'Record an incident'">
    <x-page-header :title="$editing ? 'Edit incident' : 'Record an incident'" subtitle="Write facts only. Details are encrypted and never shown to parents; parents see only the summary you write when the case is resolved." :back="$editing ? route('discipline.show', $incident) : route('discipline.index')" />

    <form method="post" action="{{ $editing ? route('discipline.update', $incident) : route('discipline.store') }}" class="card grid max-w-3xl gap-4">
        @csrf
        @if($editing) @method('PUT') @endif
        @if($editing)
            <div><span class="label">Student</span><div class="font-medium">{{ $incident->student->full_name }}</div></div>
        @else
            <x-field name="student_id" label="Student" type="select" :options="$students->mapWithKeys(fn ($s) => [$s->id => $s->last_name.', '.$s->first_name.' ('.$s->student_no.')'])" required />
        @endif
        <div class="grid gap-4 sm:grid-cols-2">
            <x-field name="occurred_at" label="When it happened" type="datetime-local" :value="$incident->occurred_at?->format('Y-m-d\TH:i')" required />
            <x-field name="category" label="Kind of incident" type="select" :options="\App\Models\DisciplineIncident::CATEGORIES" :value="$incident->category" required />
        </div>
        <x-field name="location" label="Where (optional)" :value="$incident->location" placeholder="Canteen" />
        <x-field name="description" label="What happened" type="textarea" :value="$incident->description" required />
        <div class="grid gap-4 sm:grid-cols-3">
            <x-field name="sanction" label="Sanction (optional)" type="select" :options="\App\Models\DisciplineIncident::SANCTIONS" :value="$incident->sanction" />
            <x-field name="sanction_from" label="From" type="date" :value="$incident->sanction_from?->toDateString()" />
            <x-field name="sanction_until" label="Until" type="date" :value="$incident->sanction_until?->toDateString()" />
        </div>
        <x-field name="sanction_details" label="Sanction details (optional)" type="textarea" :value="$incident->sanction_details" />
        <div><button class="btn btn-primary min-h-11">{{ $editing ? 'Save changes' : 'Record incident' }}</button></div>
    </form>
</x-layouts.app>
