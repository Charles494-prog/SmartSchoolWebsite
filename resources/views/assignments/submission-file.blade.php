<x-layouts.app :title="__('viewer.view_file')">
    <div class="mx-auto max-w-4xl space-y-4">
        <a href="{{ route('assignments.show', $submission->assignment) }}" class="link inline-flex min-h-11 items-center text-sm">&larr; {{ __('viewer.back') }}</a>
        <div>
            <h1 class="text-xl font-semibold text-slate-900 dark:text-white">{{ $submission->assignment->title }}</h1>
            <p class="text-sm text-slate-600 dark:text-slate-300">{{ __('viewer.submitted_by', ['name' => $submission->student?->full_name]) }}</p>
        </div>
        <x-file-viewer :path="$submission->file_path" :preview="route('assignments.file.preview', $submission)" :download="route('assignments.file', $submission)" />
    </div>
</x-layouts.app>
