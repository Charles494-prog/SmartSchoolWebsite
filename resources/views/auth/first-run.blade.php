<x-layouts.guest :title="__('firstrun.title')">
    <div class="mx-auto w-full max-w-xl">
        <div class="anim-fade-in rounded-2xl bg-white p-5 shadow-xl ring-1 ring-slate-900/10 sm:p-8 dark:bg-slate-900 dark:ring-white/10" data-testid="first-run-sheet"
             x-data="{ pw: '', pw2: '', show: false, busy: false,
                get score() { const p = this.pw; if (! p) return 0; const mixed = /[a-z]/i.test(p) && /[0-9]/.test(p); if (p.length < 10 || ! mixed) return 1; return (p.length >= 14 && (/[^a-z0-9]/i.test(p) || (/[a-z]/.test(p) && /[A-Z]/.test(p)))) ? 3 : 2; } }">
            <p class="text-sm font-semibold text-slate-600 dark:text-slate-400">{{ __('firstrun.eyebrow') }}</p>
            <h1 class="mt-2 font-hand text-3xl leading-tight text-brand-700 sm:text-4xl dark:text-brand-200">{{ __('firstrun.greeting') }}</h1>
            <p class="mt-3 text-base text-slate-700 dark:text-slate-300">{{ __('firstrun.lead') }}</p>

            <div class="mt-5 flex gap-3 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-500/40 dark:bg-amber-500/10 dark:text-amber-100">
                <x-icon name="alert" class="h-5 w-5 shrink-0" />
                <p><b>{{ __('firstrun.keep_safe_title') }}</b> {{ __('firstrun.keep_safe') }}</p>
            </div>

            @if($errors->any())
                <div class="mt-5 rounded-xl border border-rose-300 bg-rose-50 p-4 text-sm font-semibold text-rose-800 dark:border-rose-500/40 dark:bg-rose-500/10 dark:text-rose-100" role="alert" data-testid="first-run-errors">{{ __('firstrun.errors_title') }}</div>
            @endif

            <form method="post" action="{{ route('first-run.store') }}" class="mt-6 space-y-5" x-on:submit="busy = true">
                @csrf
                <x-field name="school_name" :label="__('firstrun.school_name')" required autofocus autocomplete="organization" />
                <x-name-fields />
                <x-field name="email" :label="__('firstrun.email')" type="email" required autocomplete="email" />

                <div>
                    <label for="f_password" class="label">{{ __('firstrun.password') }}<span class="text-red-600"> *</span></label>
                    <div class="relative">
                        <input id="f_password" type="password" name="password" x-model="pw" :type="show ? 'text' : 'password'" required minlength="10" autocomplete="new-password" aria-describedby="pw-help pw-strength" class="input min-h-11 pr-12 @error('password') border-red-500 @enderror">
                        <button type="button" class="absolute inset-y-0 right-0 flex min-h-11 w-11 items-center justify-center rounded-r-md text-slate-500 hover:text-slate-800 dark:hover:text-white" x-on:click="show = ! show" :aria-pressed="show.toString()" aria-label="{{ __('firstrun.show') }}" :aria-label="show ? @js(__('firstrun.hide')) : @js(__('firstrun.show'))" data-testid="toggle-password">
                            <x-icon name="eye" class="h-5 w-5" />
                        </button>
                    </div>
                    <p id="pw-help" class="mt-1 text-xs text-slate-600 dark:text-slate-400">{{ __('firstrun.password_help') }}</p>
                    <div class="mt-2 flex gap-1" aria-hidden="true">
                        <template x-for="i in 3" :key="i"><span class="h-1.5 flex-1 rounded-full" :class="score >= i ? (score === 1 ? 'bg-rose-500' : (score === 2 ? 'bg-amber-500' : 'bg-brand-600')) : 'bg-slate-200 dark:bg-white/15'"></span></template>
                    </div>
                    <p id="pw-strength" class="mt-1 text-xs text-slate-700 dark:text-slate-300" aria-live="polite"
                       x-text="[@js(__('firstrun.strength.empty')), @js(__('firstrun.strength.weak')), @js(__('firstrun.strength.ok')), @js(__('firstrun.strength.strong'))][score]"></p>
                    @error('password')<p class="field-error">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label for="f_password_confirmation" class="label">{{ __('firstrun.password_again') }}<span class="text-red-600"> *</span></label>
                    <input id="f_password_confirmation" type="password" name="password_confirmation" x-model="pw2" :type="show ? 'text' : 'password'" required autocomplete="new-password" class="input min-h-11">
                    <p class="mt-1 text-xs" aria-live="polite" x-show="pw2.length > 0" x-cloak :class="pw2 === pw ? 'text-brand-700 dark:text-brand-200' : 'text-rose-700 dark:text-rose-300'" x-text="pw2 === pw ? @js(__('firstrun.match')) : @js(__('firstrun.mismatch'))"></p>
                </div>

                <label class="flex min-h-11 cursor-pointer items-start gap-3 text-sm text-slate-700 dark:text-slate-300">
                    <input type="checkbox" name="written_down" value="1" class="mt-0.5 h-5 w-5 shrink-0 rounded border-slate-300 text-brand-600" required @checked(old('written_down'))>
                    <span>{{ __('firstrun.written_down') }}</span>
                </label>
                @error('written_down')<p class="field-error">{{ $message }}</p>@enderror

                <button class="btn btn-primary w-full text-base" :disabled="busy">
                    <span x-show="! busy">{{ __('firstrun.submit') }}</span>
                    <span x-show="busy" x-cloak>{{ __('firstrun.saving') }}</span>
                </button>
            </form>
        </div>
    </div>
</x-layouts.guest>
