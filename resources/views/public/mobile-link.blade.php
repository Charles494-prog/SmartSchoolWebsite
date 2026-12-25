<x-layouts.guest :title="__('mobile.link_title')">
    <div class="card mx-auto max-w-md space-y-4">
        <h1 class="h1">{{ __('mobile.link_title') }}</h1>
        <p class="text-slate-600">{{ __('mobile.link_intro', ['school' => $school]) }}</p>
        <a href="{{ route('phone.app', [], false) }}" class="btn btn-primary min-h-11 w-full justify-center">{{ __('mobile.link_button') }}</a>
    </div>
</x-layouts.guest>
