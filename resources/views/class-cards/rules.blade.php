<x-layouts.app :title="'Rules · '.$a->title">
    <x-page-header :title="$a->title" subtitle="When students can open this post, and what they need first." :back="route('assignments.class', [$a->class_subject_id, 'tab' => 'outline'])" :backLabel="$a->classSubject->label()" />
    @php $req = $a->prerequisites->keyBy('requires_assignment_id'); @endphp
    <form method="post" action="{{ route('class-cards.rules.save', $a) }}" class="mx-auto max-w-3xl space-y-5">@csrf @method('PUT')
        <section class="card space-y-4">
            <h2 class="h2">Section</h2>
            <x-field name="course_section_id" type="select" label="Put this post in" :options="$sections->pluck('title', 'id')->all()" :value="$a->course_section_id" help="Leave empty to keep it outside any section." />
        </section>

        <section class="card space-y-4">
            <h2 class="h2">Open and close</h2>
            <p class="text-sm text-slate-500">Before it opens, students see the title and the opening time only. After it closes, they can still read it but can't turn in or start the quiz.</p>
            <div class="grid gap-3 sm:grid-cols-2">
                <x-field name="available_from" type="datetime-local" label="Opens" :value="$a->available_from?->format('Y-m-d\TH:i')" help="Empty = open now" />
                <x-field name="available_until" type="datetime-local" label="Closes" :value="$a->available_until?->format('Y-m-d\TH:i')" help="Empty = never closes" />
            </div>
        </section>

        <section class="card space-y-4" x-data="{ remove: false }">
            <h2 class="h2">Access code</h2>
            <p class="text-sm text-slate-500">Students type this code before they can turn in or start the quiz – handy for quizzes taken in class.</p>
            @if($a->hasAccessCode())
                <p class="flex items-center gap-2 text-sm"><x-icon name="key" class="h-4 w-4" /> Current code: <b class="font-mono tracking-wider">{{ $a->access_code }}</b></p>
                <label class="flex min-h-11 items-center gap-2 text-sm"><input type="hidden" name="remove_code" value="0"><input type="checkbox" name="remove_code" value="1" x-model="remove" class="h-4 w-4"> Remove the code</label>
            @endif
            <div x-show="!remove"><x-field name="access_code" :label="$a->hasAccessCode() ? 'New code (leave empty to keep it)' : 'Code (4–40 letters or numbers)'" autocomplete="off" /></div>
        </section>

        <section class="card space-y-3">
            <h2 class="h2">Finish these first</h2>
            <p class="text-sm text-slate-500">Students can't open this post until they turn in the posts you tick. Add a lowest score to also require a passing mark.</p>
            @error('prerequisites')<p class="field-error">{{ $message }}</p>@enderror
            @forelse($others as $o)
                <div class="flex flex-wrap items-center gap-3 rounded-xl border border-slate-200 p-3 dark:border-slate-700" x-data="{ on: {{ $req->has($o->id) ? 'true' : 'false' }} }">
                    <label class="flex min-h-11 flex-1 items-center gap-2 text-sm">
                        <input type="checkbox" name="prerequisites[]" value="{{ $o->id }}" x-model="on" class="h-4 w-4">
                        <span><span class="font-medium">{{ $o->title }}</span> <span class="text-slate-500">· {{ \App\Support\Classwork::TYPES[$o->type][0] ?? $o->type }}</span></span>
                    </label>
                    @if(\App\Support\Classwork::gradable($o->type))
                        <label x-show="on" class="flex items-center gap-2 text-sm">Lowest score
                            <input type="number" name="min_percent[{{ $o->id }}]" min="1" max="100" value="{{ $req[$o->id]->min_percent ?? '' }}" class="input w-24" placeholder="Any" aria-label="Lowest score in percent for {{ $o->title }}"> %
                        </label>
                    @endif
                </div>
            @empty
                <x-empty icon="layers" title="No other posts in this class yet" />
            @endforelse
        </section>

        <div class="flex justify-end"><button class="btn btn-primary min-h-11">Save rules</button></div>
    </form>
</x-layouts.app>
