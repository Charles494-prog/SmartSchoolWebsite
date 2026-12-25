<x-layouts.guest :title="__('accounts.log_in')">
    <div class="mx-auto max-w-sm">
        <h1 class="text-2xl font-semibold text-slate-900">{{ __('accounts.log_in') }}</h1>
        <p class="mt-2 text-sm text-slate-500">{{ __('accounts.login_hint') }}</p>
        <form method="post" action="{{ route('login') }}" class="mt-8 space-y-5">
            @csrf
            <x-field name="email" :label="__('accounts.login_label')" autocomplete="username" required autofocus />
            <div x-data="{ show:false }">
                <label class="label" for="pw">{{ __('accounts.password') }}</label>
                <div class="relative">
                    <input id="pw" :type="show ? 'text' : 'password'" name="password" class="input pr-16" required>
                    <button type="button" @click="show=!show" class="absolute top-1/2 right-3 -translate-y-1/2 text-xs font-medium text-slate-500 hover:text-slate-900" x-text="show ? @js(__('accounts.hide')) : @js(__('accounts.show'))"></button>
                </div>
            </div>
            <label class="flex items-center gap-2 text-sm text-slate-600"><input type="checkbox" name="remember" class="rounded border-slate-300"> {{ __('accounts.keep_logged_in') }}</label>
            <button class="btn btn-primary w-full">{{ __('accounts.log_in') }}</button>
        </form>
        @if(\App\Services\GoogleSignIn::enabled())
            <div class="mt-6 flex items-center gap-3 text-xs text-slate-500"><span class="h-px flex-1 bg-slate-200 dark:bg-white/10"></span>{{ __('google.or') }}<span class="h-px flex-1 bg-slate-200 dark:bg-white/10"></span></div>
            <a href="{{ route('google.redirect') }}" class="btn mt-4 min-h-11 w-full">{{ __('google.button') }}</a>
        @endif
        @error('google')<p class="field-error mt-2" role="alert">{{ $message }}</p>@enderror
        <p class="mt-6 text-center text-sm text-slate-500">{{ __('accounts.forgot') }}</p>
        <p class="mt-2 text-center text-sm"><a class="link" href="{{ route('account.setup.code') }}">{{ __('accounts.have_slip') }}</a></p>
        @if(\App\Support\School::allows('online_application'))
        <div class="mt-10 border-t border-slate-200 pt-6 text-center text-sm text-slate-600">{{ __('accounts.new_student') }} <a href="{{ route('apply.create') }}" class="font-medium text-slate-900 underline underline-offset-2">{{ __('accounts.apply') }}</a></div>
        @endif
        @if(\App\Support\PhoneApp::isOpen())
        <p class="mt-6 text-center text-sm"><a class="link inline-flex min-h-11 items-center" href="{{ \App\Support\PhoneApp::CHANGE_SCHOOL }}" data-testid="change-school">{{ __('mobile.change_school') }}</a></p>
        @endif
        @if(session()->has('locale'))
        <div class="mt-6 flex justify-center gap-1 text-sm" role="group" aria-label="{{ __('mobile.language') }}">
            @foreach(config('smartschool.locales') as $code => $name)
                <a href="{{ route('login', ['lang' => $code]) }}" lang="{{ $code }}" @if(app()->getLocale() === $code) aria-current="true" @endif class="flex min-h-11 items-center rounded-lg px-3 {{ app()->getLocale() === $code ? 'font-semibold text-slate-900 underline underline-offset-4' : 'text-slate-600' }}">{{ $name }}</a>
            @endforeach
        </div>
        @endif
    </div>
</x-layouts.guest>
