<x-layouts.guest title="Log in">
    <div class="mx-auto max-w-sm">
        <h1 class="text-2xl font-semibold text-slate-900">Log in</h1>
        <p class="mt-2 text-sm text-slate-500">{{ __('accounts.login_hint') }}</p>
        <form method="post" action="{{ route('login') }}" class="mt-8 space-y-5">
            @csrf
            <x-field name="email" :label="__('accounts.login_label')" autocomplete="username" required autofocus />
            <div x-data="{ show:false }">
                <label class="label" for="pw">Password</label>
                <div class="relative">
                    <input id="pw" :type="show ? 'text' : 'password'" name="password" class="input pr-16" required>
                    <button type="button" @click="show=!show" class="absolute top-1/2 right-3 -translate-y-1/2 text-xs font-medium text-slate-500 hover:text-slate-900" x-text="show ? 'Hide' : 'Show'"></button>
                </div>
            </div>
            <label class="flex items-center gap-2 text-sm text-slate-600"><input type="checkbox" name="remember" class="rounded border-slate-300"> Keep me logged in</label>
            <button class="btn btn-primary w-full">Log in</button>
        </form>
        @if(\App\Services\GoogleSignIn::enabled())
            <div class="mt-6 flex items-center gap-3 text-xs text-slate-500"><span class="h-px flex-1 bg-slate-200 dark:bg-white/10"></span>{{ __('google.or') }}<span class="h-px flex-1 bg-slate-200 dark:bg-white/10"></span></div>
            <a href="{{ route('google.redirect') }}" class="btn mt-4 min-h-11 w-full">{{ __('google.button') }}</a>
        @endif
        @error('google')<p class="field-error mt-2" role="alert">{{ $message }}</p>@enderror
        <p class="mt-6 text-center text-sm text-slate-500">Forgot your password? Ask the school office.</p>
        <p class="mt-2 text-center text-sm"><a class="link" href="{{ route('account.setup.code') }}">{{ __('accounts.have_slip') }}</a></p>
        <div class="mt-10 border-t border-slate-200 pt-6 text-center text-sm text-slate-600">New student? <a href="{{ route('apply.create') }}" class="font-medium text-slate-900 underline underline-offset-2">Apply for admission</a></div>
    </div>
</x-layouts.guest>
