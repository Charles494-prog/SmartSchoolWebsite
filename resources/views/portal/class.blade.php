<x-layouts.app :ajaxForms="true" :title="$child ? $class->subject->name : 'Class'">
    @include('portal._switch')
    @if($child)
        @php $CW = \App\Support\Classwork::class; $mine = $CW::colorKey($class, auth()->user()); @endphp
        <div x-data="{ filter: @js(auth()->user()->pref('hide_turned_in') ? 'todo' : 'all'), colors: false }">
            <a href="{{ route('portal.classes', request()->only('child')) }}" class="link text-sm"><x-icon name="arrow-left" class="mr-1 inline h-4 w-4" />My classes</a>
            <div class="relative mt-3 rounded-2xl {{ $CW::color($class, auth()->user()) }} p-6 text-white sm:p-8">
                <h1 class="text-3xl font-bold">{{ $class->subject->name }}</h1>
                <p class="mt-1 text-white/85">{{ $class->section->label() }} · {{ $class->teacher?->name }}</p>
                <button type="button" class="absolute top-4 right-4 rounded-full bg-white/15 px-3 py-1.5 text-sm font-medium backdrop-blur hover:bg-white/25" x-on:click="colors = !colors">Change colour</button>
                <form x-show="colors" x-cloak method="post" action="{{ route('portal.color', $class) }}" class="mt-4 flex flex-wrap items-center gap-2">@csrf
                    @foreach($CW::COLORS as $key => $grad)
                        <button name="color" value="{{ $key }}" class="h-8 w-8 rounded-full {{ $grad }} ring-2 {{ $mine === $key ? 'ring-white' : 'ring-white/30' }}" aria-label="{{ ucfirst($key) }}"></button>
                    @endforeach
                    <button name="color" value="" class="rounded-full bg-white/15 px-3 py-1 text-xs">Use teacher's colour</button>
                </form>
            </div>
            <div class="my-5 flex flex-wrap gap-2">
                @foreach(['all' => 'Everything', 'todo' => 'Not turned in', 'work' => 'Classwork', 'announcement' => 'Announcements', 'material' => 'Documents'] as $k => $label)
                    <button type="button" class="rounded-full border px-3 py-1 text-sm" :class="filter === '{{ $k }}' ? 'border-brand-600 bg-brand-50 font-semibold text-brand-700' : 'border-slate-200 text-slate-600 dark:border-slate-700 dark:text-slate-300'" x-on:click="filter = '{{ $k }}'">{{ $label }}</button>
                @endforeach
            </div>
            @if($progress)
                <section class="card mb-5 flex flex-col gap-3 sm:flex-row sm:items-center" aria-label="Certificate progress">
                    <x-icon name="award" class="h-8 w-8 shrink-0 text-amber-600" />
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold">Certificate of completion</p>
                        <p class="text-sm text-slate-500">{{ $progress['done'] }} of {{ $progress['total'] }} graded posts checked · overall {{ rtrim(rtrim(number_format($progress['percent'], 2), '0'), '.') }}% (needs {{ $progress['min'] }}%)</p>
                        <div class="mt-2 h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800" role="progressbar" aria-valuemin="0" aria-valuemax="{{ max(1, $progress['total']) }}" aria-valuenow="{{ $progress['done'] }}">
                            <div class="h-full bg-brand-600" style="width: {{ $progress['total'] ? round($progress['done'] / $progress['total'] * 100) : 0 }}%"></div>
                        </div>
                    </div>
                    @if($certificate || $progress['eligible'])
                        <a href="{{ route('portal.certificate', $class) }}" class="btn btn-primary min-h-11 shrink-0"><x-icon name="download" class="h-4 w-4" /> {{ $certificate ? 'Download certificate' : 'Get my certificate' }}</a>
                    @endif
                </section>
            @endif
            @php $hasSections = $outline->contains(fn ($g) => $g['section'] !== null); @endphp
            @if($posts->isEmpty())
                <p class="card muted">Your teacher hasn't posted anything yet.</p>
            @elseif($hasSections)
                <div class="space-y-6">
                    @foreach($outline as $g)
                        @continue($g['items']->isEmpty())
                        <section aria-label="{{ $g['section']?->title ?? 'Other posts' }}">
                            <h2 class="h2">{{ $g['section']?->title ?? 'Other posts' }}</h2>
                            @if($g['section']?->summary)<p class="muted text-sm">{{ $g['section']->summary }}</p>@endif
                            <div class="mt-3 space-y-3">
                                @foreach($g['items'] as $p)
                                    @include('assignments._post', ['p' => $p, 'teacher' => false, 'sub' => $submissions[$p->id] ?? null, 'students' => 0, 'muted' => $muted, 'locks' => $locks])
                                @endforeach
                            </div>
                        </section>
                    @endforeach
                </div>
            @else
                <div class="space-y-3">
                    @foreach($posts as $p)
                        @include('assignments._post', ['p' => $p, 'teacher' => false, 'sub' => $submissions[$p->id] ?? null, 'students' => 0, 'muted' => $muted, 'locks' => $locks])
                    @endforeach
                </div>
            @endif
        </div>
    @endif
</x-layouts.app>
