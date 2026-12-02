<x-layouts.guest :title="__('accounts.code_title')">
    <div class="mx-auto max-w-sm">
        <h1 class="text-2xl font-semibold text-slate-900">{{ __('accounts.code_title') }}</h1>
        <p class="mt-2 text-sm text-slate-500">{{ __('accounts.code_hint') }}</p>
        <form method="post" action="{{ route('account.setup.code.check') }}" class="mt-8 space-y-5">
            @csrf
            <x-field name="login" :label="__('accounts.login_label')" autocomplete="username" required autofocus />
            <x-field name="code" :label="__('accounts.setup_code')" placeholder="ABCD-2345" autocomplete="off" required />
            <button class="btn btn-primary min-h-11 w-full">{{ __('accounts.continue') }}</button>
        </form>
        <p class="mt-6 text-center text-sm"><a class="link" href="{{ route('login') }}">{{ __('accounts.back_to_login') }}</a></p>
    </div>
</x-layouts.guest>
