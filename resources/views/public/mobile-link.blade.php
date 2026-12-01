<x-layouts.guest :title="__('mobile.link_title')">
    <div class="card mx-auto max-w-md space-y-3">
        <h1 class="h1">{{ __('mobile.link_title') }}</h1>
        <p class="text-sm text-slate-600 dark:text-slate-400">{{ __('mobile.link_intro', ['school' => $school]) }}</p>
        <a href="eskwela://link?server={{ urlencode($server) }}&code={{ urlencode($code) }}" class="btn btn-primary min-h-11 w-full justify-center">{{ __('mobile.open_app') }}</a>
        <dl class="text-sm">
            <dt class="text-slate-500">{{ __('mobile.school_address') }}</dt><dd class="font-mono break-all">{{ $server }}</dd>
            <dt class="mt-2 text-slate-500">{{ __('mobile.code') }}</dt><dd class="font-mono text-lg tracking-widest">{{ $code }}</dd>
        </dl>
        <p class="text-xs text-slate-500">{{ __('mobile.keep_private') }}</p>
    </div>
</x-layouts.guest>
