<x-layouts.app title="Students hub">
    <x-page-header title="Students hub" :subtitle="($sy?->name ?? 'No current school year').' · what needs attention, and every student tool in one place'">
        <a href="{{ route('students.index') }}" class="btn btn-primary min-h-11"><x-icon name="search" class="h-4 w-4" /> Find a student</a>
    </x-page-header>

    @php
        $office = auth()->user()->hasRole(\App\Support\Role::ADMIN, \App\Support\Role::REGISTRAR);
        $scholar = auth()->user()->hasRole(\App\Support\Role::ADMIN, \App\Support\Role::REGISTRAR, \App\Support\Role::PRINCIPAL);
    @endphp
    <h2 class="sr-only">Needs attention</h2>
    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <x-stat label="Active students" :value="number_format($counts['active'])" icon="users" :href="route('students.index')" />
        <x-stat label="Enrolled without a section" :value="number_format($counts['unsectioned'])" icon="layers" :tone="$counts['unsectioned'] ? 'amber' : 'slate'" :href="$office ? route('allocation.index') : null" />
        <x-stat label="Missing learner ID (LRN)" :value="number_format($counts['no_lrn'])" icon="key" :tone="$counts['no_lrn'] ? 'amber' : 'slate'" :href="$office ? route('students.lrn') : null" />
        <x-stat label="Scholarship applications to review" :value="number_format($counts['scholarships'])" icon="award" :tone="$counts['scholarships'] ? 'amber' : 'slate'" :href="$scholar ? route('scholarships.index') : null" />
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-5">
        <section class="card p-0 lg:col-span-3" aria-labelledby="by-grade">
            <h2 id="by-grade" class="h2 px-6 pt-5">Enrolled this school year</h2>
            <div class="mt-3 overflow-x-auto">
                <table class="table">
                    <thead><tr><th>Grade</th><th class="text-right">Enrolled</th><th class="text-right">No section</th></tr></thead>
                    <tbody>
                    @forelse($levels->filter(fn ($l) => isset($byGrade[$l->id])) as $l)
                        @php $row = $byGrade[$l->id]; @endphp
                        <tr>
                            <td><a class="link" href="{{ route('students.index', ['grade_level_id' => $l->id]) }}">{{ $l->name }}</a></td>
                            <td class="text-right tabular-nums">{{ $row->n }}</td>
                            <td class="text-right tabular-nums">{{ (int) $row->unsectioned ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3"><x-empty icon="users" title="No one enrolled yet" text="Approve applications or run promotion to enroll students in this school year." /></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="card lg:col-span-2" aria-labelledby="tools">
            <h2 id="tools" class="h2">Tools</h2>
            @php
                $tools = array_filter([
                    $office ? ['Applications', 'applications.index', 'inbox', $counts['applications'] ? $counts['applications'].' waiting' : 'Online admission forms'] : null,
                    $office ? ['Move up a grade', 'promotion.index', 'trending', 'End-of-year promotion, step by step'] : null,
                    $office ? ['Assign sections', 'allocation.index', 'layers', $counts['windows'] ? $counts['windows'].' choice window(s) open' : 'Random, students choose, or drag and drop'] : null,
                    $office ? ['QR ID cards', 'qr.cards', 'qr', $counts['no_photo'] ? $counts['no_photo'].' without a photo' : 'Print ID cards by section'] : null,
                    $office ? ['Enter learner IDs', 'students.lrn', 'key', 'Type or paste each LRN'] : null,
                    $scholar ? ['Scholarships', 'scholarships.index', 'award', 'Review applications'] : null,
                    ['Room reservations', 'rooms.bookings', 'calendar', 'Reserve a room for an event'],
                ]);
            @endphp
            <ul class="mt-2 divide-y divide-slate-100 dark:divide-white/10">
                @foreach($tools as [$label, $route, $icon, $desc])
                    <li><a href="{{ route($route) }}" class="flex min-h-11 items-center gap-3 py-3 hover:text-brand-700">
                        <x-icon :name="$icon" class="h-5 w-5 shrink-0 text-slate-400" />
                        <span class="min-w-0"><span class="block text-sm font-semibold">{{ $label }}</span><span class="block truncate text-xs text-slate-500">{{ $desc }}</span></span>
                        <x-icon name="chevron" class="ml-auto h-4 w-4 text-slate-300" />
                    </a></li>
                @endforeach
            </ul>
        </section>
    </div>
</x-layouts.app>
