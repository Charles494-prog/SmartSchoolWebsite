<x-layouts.guest :title="__('accounts.expired_title')">
    <div class="mx-auto max-w-sm text-center">
        <h1 class="text-2xl font-semibold text-slate-900">{{ __('accounts.expired_title') }}</h1>
        <p class="mt-3 text-sm text-slate-600">{{ __('accounts.expired_body') }}</p>
        <a class="btn mt-8 min-h-11" href="{{ route('login') }}">{{ __('accounts.back_to_login') }}</a>
    </div>
</x-layouts.guest>
