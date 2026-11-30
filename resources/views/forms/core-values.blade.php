<x-layouts.app :title="'Core values · '.$section->label()">
    <x-page-header :title="'Core values ratings'" :subtitle="$section->label().' · Term '.$term" :back="route('forms.index', $section)" :backLabel="'Forms'" />

    <nav class="mb-4 flex flex-wrap gap-2" aria-label="Grading period">
        @foreach($terms as $t)
            <a href="{{ route('forms.core-values', [$section, 'term' => $t]) }}" class="btn min-h-11 {{ $t === $term ? 'btn-primary' : '' }}" @if($t === $term) aria-current="page" @endif>Term {{ $t }}</a>
        @endforeach
    </nav>

    @if($learners->isEmpty())
        <x-empty icon="users" title="No learners enrolled" text="Ratings can be entered once learners are enrolled in this section." />
    @else
        <p class="muted mb-3 text-sm">
            @foreach(\App\Services\Forms\CoreValues::RATINGS as $code => $label)<b>{{ $code }}</b> {{ $label }}@if(! $loop->last) · @endif @endforeach.
            These print on the SF9 report card.
        </p>
        <form method="post" action="{{ route('forms.core-values.save', $section) }}" x-data="{ busy: false }" x-on:submit="busy = true">
            @csrf @method('put')
            <input type="hidden" name="term" value="{{ $term }}">
            <div class="card overflow-x-auto p-0">
                <table class="w-full min-w-[720px] text-sm">
                    <thead>
                        <tr class="text-left">
                            <th class="sticky left-0 bg-white p-2 dark:bg-slate-900">Learner</th>
                            @foreach(\App\Services\Forms\CoreValues::BEHAVIORS as $key => [$value, $statement])
                                <th class="p-2 text-xs font-semibold" title="{{ $statement }}">{{ $value }} {{ substr($key, -1) }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-white/5">
                        @foreach($learners as $s)
                            <tr>
                                <th scope="row" class="sticky left-0 bg-white p-2 text-left font-medium dark:bg-slate-900">{{ \App\Services\Forms\DataCatalog::name($s) }}</th>
                                @foreach(\App\Services\Forms\CoreValues::BEHAVIORS as $key => [$value, $statement])
                                    <td class="p-1">
                                        <select name="ratings[{{ $s->id }}][{{ $key }}]" class="input min-h-11 w-20" aria-label="{{ $value }}: {{ $statement }} – {{ $s->first_name }}">
                                            <option value="">–</option>
                                            @foreach(\App\Services\Forms\CoreValues::RATINGS as $code => $label)
                                                <option value="{{ $code }}" @selected(($ratings[$s->id][$key] ?? null) === $code)>{{ $code }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if($errors->any())<p class="mt-2 text-sm text-red-700 dark:text-red-300">{{ $errors->first() }}</p>@endif
            <button class="btn btn-primary mt-4 min-h-11" x-bind:disabled="busy"><span x-show="! busy">Save ratings</span><span x-show="busy" x-cloak>Saving…</span></button>
        </form>
    @endif
</x-layouts.app>
