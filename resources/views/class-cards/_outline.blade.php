{{-- Teacher: sections with drag-and-drop order, certificate settings, export/import. Vars: $class, $outline, $packages, $imports --}}
@php $CW = \App\Support\Classwork::class; @endphp
<div x-show="tab === 'outline'" x-cloak class="space-y-5 lg:col-span-2">
    <div class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_300px]">
        <section class="card" x-data="cardOutline" aria-labelledby="outline-title">
            <div class="mb-4 flex flex-wrap items-center gap-2">
                <div class="mr-auto">
                    <h2 id="outline-title" class="h2">Sections</h2>
                    <p class="muted text-sm">Drag posts or sections to change the order students see, or use the arrows. Then save.</p>
                </div>
                <button type="button" class="btn btn-primary min-h-11" x-bind:disabled="!dirty || saving"
                        x-on:click="save(@js(route('class-cards.order', $class)), @js(csrf_token()))">
                    <span x-show="!saving">Save order</span><span x-show="saving" x-cloak>Saving…</span>
                </button>
            </div>
            <p x-show="error" x-cloak class="mb-3 rounded-xl bg-rose-50 p-3 text-sm text-rose-700 dark:bg-rose-500/10 dark:text-rose-300" role="alert" x-text="error"></p>
            <p x-show="dirty && !saving && !error" x-cloak class="mb-3 text-sm text-amber-700 dark:text-amber-300" role="status">Order changed – not saved yet.</p>

            <div class="space-y-3" x-on:dragover="over($event)" x-on:drop.prevent="end()" x-on:dragend="end()">
                @foreach($outline as $g)
                    @php $sec = $g['section']; @endphp
                    <div data-outline-group data-section-id="{{ $sec?->id }}" @if($sec) draggable="true" x-on:dragstart.self="start($event)" @endif
                         class="rounded-2xl border border-slate-200 dark:border-slate-700 {{ $sec?->hidden ? 'border-dashed' : '' }}" x-data="{ edit: false }">
                        <div class="flex flex-wrap items-center gap-2 border-b border-slate-100 p-3 dark:border-slate-800">
                            @if($sec)<span class="cursor-grab text-slate-400" aria-hidden="true"><x-icon name="menu" class="h-4 w-4" /></span>@endif
                            <div class="mr-auto min-w-0">
                                <p class="truncate font-semibold">{{ $sec?->title ?? 'Not in a section' }}
                                    @if($sec?->hidden)<span class="ml-1 rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-300">Hidden from students</span>@endif
                                </p>
                                @if($sec?->summary)<p class="truncate text-sm text-slate-500">{{ $sec->summary }}</p>@endif
                            </div>
                            @if($sec)
                                <button type="button" class="btn btn-sm min-h-11" x-on:click="edit = !edit" x-bind:aria-expanded="edit">Edit</button>
                                <form method="post" action="{{ route('class-cards.sections.destroy', $sec) }}" x-on:submit="if (!confirm(@js('Remove the section "'.$sec->title.'"? Its posts stay, under "Not in a section".'))) $event.preventDefault()">@csrf @method('DELETE')
                                    <button class="btn btn-sm min-h-11 text-rose-600">Remove</button>
                                </form>
                            @endif
                        </div>
                        @if($sec)
                            <form x-show="edit" x-cloak method="post" action="{{ route('class-cards.sections.update', $sec) }}" class="grid gap-3 border-b border-slate-100 p-3 sm:grid-cols-2 dark:border-slate-800">@csrf @method('PUT')
                                <x-field name="title" label="Section name" :value="$sec->title" required />
                                <x-field name="summary" label="Short description" :value="$sec->summary" />
                                <x-field name="hidden" type="checkbox" label="Hide this section from students" :value="$sec->hidden" />
                                <div class="sm:text-right"><button class="btn btn-primary min-h-11">Save section</button></div>
                            </form>
                        @endif
                        <ul data-outline-items class="min-h-12 divide-y divide-slate-100 p-1 dark:divide-slate-800">
                            @foreach($g['items'] as $p)
                                @php [$tLabel, $tIcon] = $CW::TYPES[$p->type] ?? $CW::TYPES['assignment']; @endphp
                                <li data-outline-item data-id="{{ $p->id }}" draggable="true" x-on:dragstart.self="start($event)" class="flex items-center gap-2 rounded-xl bg-white px-2 py-1.5 dark:bg-transparent">
                                    <span class="cursor-grab text-slate-400" aria-hidden="true"><x-icon name="menu" class="h-4 w-4" /></span>
                                    <x-icon :name="$tIcon" class="h-4 w-4 shrink-0 text-slate-500" />
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate text-sm font-medium">{{ $p->title }}</span>
                                        <span class="block truncate text-xs text-slate-500">{{ $tLabel }}
                                            @if($p->available_from) · opens {{ $p->available_from->format('M j, g:i A') }}@endif
                                            @if($p->available_until) · closes {{ $p->available_until->format('M j, g:i A') }}@endif
                                            @if($p->hasAccessCode()) · access code @endif
                                        </span>
                                    </span>
                                    <button type="button" class="btn btn-sm min-h-11 min-w-11" x-on:click="move($el, -1)" aria-label="Move {{ $p->title }} up"><x-icon name="chevron" class="h-4 w-4 -rotate-90" /></button>
                                    <button type="button" class="btn btn-sm min-h-11 min-w-11" x-on:click="move($el, 1)" aria-label="Move {{ $p->title }} down"><x-icon name="chevron" class="h-4 w-4 rotate-90" /></button>
                                    <a href="{{ route('class-cards.rules', $p) }}" class="btn btn-sm min-h-11">Rules</a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </div>

            <form method="post" action="{{ route('class-cards.sections.store', $class) }}" class="mt-4 flex flex-col gap-2 sm:flex-row sm:items-end">@csrf
                <x-field name="title" label="New section" placeholder="e.g. Week 1 – Fractions" class="flex-1" required />
                <button class="btn min-h-11"><x-icon name="plus" class="h-4 w-4" /> Add section</button>
            </form>
        </section>

        <aside class="space-y-5">
            <section class="card" x-data="{ on: {{ $class->certificate_min_percent !== null ? 'true' : 'false' }} }">
                <h2 class="font-semibold">Certificate of completion</h2>
                <p class="mt-1 text-sm text-slate-500">Students who finish every graded post (not in hidden sections) with the overall score below can download a certificate with a QR check.</p>
                <form method="post" action="{{ route('class-cards.certificate', $class) }}" class="mt-3 space-y-3">@csrf
                    <label class="flex min-h-11 items-center gap-2 text-sm font-medium"><input type="hidden" name="enabled" value="0"><input type="checkbox" name="enabled" value="1" x-model="on" class="h-4 w-4"> Offer certificates</label>
                    <div x-show="on" x-cloak><x-field name="min_percent" type="number" label="Lowest overall score (%)" :value="$class->certificate_min_percent ?? 75" min="1" max="100" /></div>
                    <button class="btn btn-primary min-h-11 w-full">Save</button>
                </form>
                @if($class->certificate_min_percent !== null)<a href="{{ route('class-cards.certificates', $class) }}" class="link mt-3 inline-block text-sm">See who has one</a>@endif
            </section>

            <section class="card">
                <h2 class="font-semibold">Copy to another class</h2>
                <p class="mt-1 text-sm text-slate-500">Export saves sections, posts and quiz questions as a file (no student work or names). Attached files are not included.</p>
                <a href="{{ route('class-cards.export', $class) }}" class="btn mt-3 min-h-11 w-full"><x-icon name="download" class="h-4 w-4" /> Export this card</a>

                <form method="post" action="{{ route('class-cards.import', $class) }}" enctype="multipart/form-data" class="mt-4 space-y-3 border-t border-slate-100 pt-4 dark:border-slate-800">@csrf
                    <p class="text-sm font-medium">Bring content into this class</p>
                    @if($packages->isNotEmpty())
                        <x-field name="package_id" type="select" label="From my exports" :options="$packages->mapWithKeys(fn ($k) => [$k->id => $k->title.' ('.$k->item_count.' posts, '.$k->created_at->format('M j, Y').')'])->all()" />
                        <p class="text-center text-xs text-slate-500">or</p>
                    @endif
                    <x-field name="file" type="file" label="Upload an exported file (.json)" accept=".json,application/json" />
                    @error('package')<p class="field-error">{{ $message }}</p>@enderror
                    <button class="btn min-h-11 w-full">Send for approval</button>
                    <p class="text-xs text-slate-500">Your department head, principal or dean approves imports before they appear.</p>
                </form>
                @if($imports->isNotEmpty())
                    <ul class="mt-4 space-y-2 border-t border-slate-100 pt-3 text-sm dark:border-slate-800">
                        @foreach($imports as $im)
                            <li class="flex items-start gap-2">
                                <span class="min-w-0 flex-1"><span class="block truncate">{{ $im->title }}</span><span class="text-xs text-slate-500">{{ $im->item_count }} posts · {{ $im->created_at->format('M j, Y') }}{{ $im->note ? ' · '.$im->note : '' }}</span></span>
                                <span class="shrink-0 rounded-full px-2 py-0.5 text-xs font-semibold {{ ['pending' => 'bg-amber-100 text-amber-800', 'applied' => 'bg-emerald-100 text-emerald-700', 'rejected' => 'bg-rose-100 text-rose-700'][$im->status] ?? '' }}">{{ ['pending' => 'Waiting', 'applied' => 'Approved', 'rejected' => 'Returned'][$im->status] ?? $im->status }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </aside>
    </div>
</div>
