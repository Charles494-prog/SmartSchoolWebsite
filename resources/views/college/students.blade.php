<x-layouts.app :title="__('college.students_title')">
    <x-page-header :title="__('college.students_title')" :subtitle="__('college.students_sub')">
        <a href="{{ route('college.offerings') }}" class="btn min-h-11">{{ __('college.offerings_title') }}</a>
    </x-page-header>

    <form method="get" class="mb-4 flex flex-wrap items-end gap-2">
        <x-field name="program_id" :label="__('college.program')" type="select" :options="$programs->all()" :value="request('program_id')" />
        <button class="btn min-h-11">{{ __('college.filter') }}</button>
    </form>

    @if($rows->isEmpty())
        <x-empty icon="users" :title="__('college.no_students')" :text="__('college.no_students_text')" />
    @else
        <div class="card overflow-x-auto p-0">
            <table class="w-full text-sm">
                <thead><tr class="text-left text-slate-500"><th class="px-4 py-3">{{ __('college.student') }}</th><th class="px-4 py-3">{{ __('college.program') }}</th><th class="hidden px-4 py-3 sm:table-cell">{{ __('college.year') }}</th><th class="hidden px-4 py-3 md:table-cell">{{ __('college.school_year') }}</th></tr></thead>
                <tbody class="divide-y divide-slate-100 dark:divide-white/10">
                    @foreach($rows as $e)
                        <tr>
                            <td class="px-4 py-3"><a class="font-medium text-brand-700 hover:underline dark:text-brand-300" href="{{ route('college.enrollment', $e) }}">{{ $e->student?->full_name ?? "—" }}</a></td>
                            <td class="px-4 py-3">{{ $e->program?->code ?? '—' }}{{ $e->major ? ' · '.$e->major->name : '' }}</td>
                            <td class="hidden px-4 py-3 sm:table-cell">{{ $e->gradeLevel?->name }}</td>
                            <td class="hidden px-4 py-3 md:table-cell">{{ $e->schoolYear?->name }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $rows->links() }}</div>
    @endif
</x-layouts.app>
