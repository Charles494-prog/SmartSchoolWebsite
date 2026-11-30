<x-layouts.app :title="'Height and weight · '.$section->label()">
    <x-page-header :title="'Height and weight'" :subtitle="$section->label().' · '.\App\Models\LearnerMeasurement::CHECKPOINTS[$checkpoint]" :back="route('forms.index', $section)" :backLabel="'Forms'" />

    <nav class="mb-4 flex flex-wrap gap-2" aria-label="Checkpoint">
        @foreach(\App\Models\LearnerMeasurement::CHECKPOINTS as $key => $label)
            <a href="{{ route('forms.measurements', [$section, 'checkpoint' => $key]) }}" class="btn min-h-11 {{ $key === $checkpoint ? 'btn-primary' : '' }}" @if($key === $checkpoint) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    @if($learners->isEmpty())
        <x-empty icon="users" title="No learners enrolled" text="Measurements can be entered once learners are enrolled in this section." />
    @else
        <form method="post" action="{{ route('forms.measurements.save', $section) }}" x-data="{ busy: false }" x-on:submit="busy = true">
            @csrf @method('put')
            <input type="hidden" name="checkpoint" value="{{ $checkpoint }}">
            <div class="mb-3 max-w-xs">
                <label for="measured_on" class="text-sm font-medium">Date measured</label>
                <input id="measured_on" type="date" name="measured_on" class="input min-h-11 w-full" required max="{{ now()->toDateString() }}"
                    value="{{ old('measured_on', collect($measured)->first()?->measured_on?->toDateString() ?? now()->toDateString()) }}">
            </div>
            <p class="muted mb-3 text-sm">Weight in kilograms, height in centimeters. BMI and the nutritional status on SF8 are worked out for you.</p>
            <div class="card overflow-x-auto p-0">
                <table class="w-full min-w-[520px] text-sm">
                    <thead><tr class="text-left"><th class="p-2">Learner</th><th class="p-2">Weight (kg)</th><th class="p-2">Height (cm)</th><th class="p-2">BMI</th></tr></thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-white/5">
                        @foreach($learners as $s)
                            @php($m = $measured[$s->id] ?? null)
                            <tr>
                                <th scope="row" class="p-2 text-left font-medium">{{ \App\Services\Forms\DataCatalog::name($s) }}</th>
                                <td class="p-1"><input type="number" step="0.01" min="5" max="200" inputmode="decimal" name="rows[{{ $s->id }}][weight]" value="{{ old('rows.'.$s->id.'.weight', $m?->weight_kg) }}" class="input min-h-11 w-28" aria-label="Weight of {{ $s->first_name }}"></td>
                                <td class="p-1"><input type="number" step="0.1" min="50" max="250" inputmode="decimal" name="rows[{{ $s->id }}][height]" value="{{ old('rows.'.$s->id.'.height', $m?->height_cm) }}" class="input min-h-11 w-28" aria-label="Height of {{ $s->first_name }}"></td>
                                <td class="p-2 tabular-nums">{{ $m?->bmi() ?? '–' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if($errors->any())<p class="mt-2 text-sm text-red-700 dark:text-red-300">{{ $errors->first() }}</p>@endif
            <button class="btn btn-primary mt-4 min-h-11" x-bind:disabled="busy"><span x-show="! busy">Save</span><span x-show="busy" x-cloak>Saving…</span></button>
        </form>
    @endif
</x-layouts.app>
