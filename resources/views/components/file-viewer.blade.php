@props(['path', 'preview', 'download', 'name' => null])
@php
    $name = $name ?: basename($path);
    $status = \App\Services\FilePreview::status($path);
@endphp
<figure {{ $attributes->merge(['class' => 'overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900']) }} data-file-viewer="{{ $status }}">
    <figcaption class="flex flex-wrap items-center gap-2 border-b border-slate-200 px-3 py-2 dark:border-slate-700">
        <x-icon name="clip" class="h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" />
        <span class="min-w-0 flex-1 truncate text-sm font-medium text-slate-800 dark:text-slate-100" title="{{ $name }}">{{ $name }}</span>
        @if($status === 'ready')
            <a href="{{ $preview }}" target="_blank" rel="noopener" class="btn btn-sm min-h-11 sm:min-h-0">{{ __('viewer.open_full') }}</a>
        @endif
        <a href="{{ $download }}" class="btn btn-sm min-h-11 sm:min-h-0"><x-icon name="download" class="h-4 w-4" /> {{ __('viewer.download') }}</a>
    </figcaption>
    @if($status === 'ready')
        <iframe src="{{ $preview }}" title="{{ __('viewer.frame_title', ['name' => $name]) }}" loading="lazy" class="block h-[32rem] w-full bg-slate-100 sm:h-[40rem] dark:bg-slate-800"></iframe>
    @elseif($status === 'pending')
        <div class="flex flex-col items-center gap-2 px-4 py-10 text-center" role="status">
            <span class="h-6 w-6 animate-spin rounded-full border-2 border-slate-300 border-t-slate-700 motion-reduce:animate-none dark:border-slate-600 dark:border-t-slate-200" aria-hidden="true"></span>
            <p class="font-medium text-slate-800 dark:text-slate-100">{{ __('viewer.preparing') }}</p>
            <p class="max-w-sm text-sm text-slate-600 dark:text-slate-300">{{ __('viewer.preparing_hint') }}</p>
            <a href="{{ request()->fullUrl() }}" class="btn btn-sm mt-1 min-h-11 sm:min-h-0">{{ __('viewer.check_again') }}</a>
        </div>
    @else
        <div class="flex flex-col items-center gap-2 px-4 py-8 text-center" role="status">
            <p class="font-medium text-slate-800 dark:text-slate-100">{{ $status === 'unavailable' ? __('viewer.unavailable') : __('viewer.failed') }}</p>
            <p class="text-sm text-slate-600 dark:text-slate-300">{{ __('viewer.failed_hint') }}</p>
            <a href="{{ $download }}" class="btn btn-primary btn-sm mt-1 min-h-11 sm:min-h-0"><x-icon name="download" class="h-4 w-4" /> {{ __('viewer.download') }}</a>
        </div>
    @endif
</figure>
