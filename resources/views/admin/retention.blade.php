<x-layouts.app :title="__('retention.title')">
    <x-page-header :title="__('retention.title')" :subtitle="__('retention.intro')" />

    <form method="post" action="{{ route('retention.update') }}" class="card max-w-3xl space-y-6" data-testid="retention-form"
          x-data="{ busy: false, access: @js($access), grads: @js($graduates), years: {{ $years }} }" x-on:submit="busy = true"
          data-confirm="{{ __('retention.confirm') }}" data-confirm-verb="{{ __('retention.save') }}">
        @csrf
        <section class="rounded-xl border border-slate-200 p-4 dark:border-white/10">
            <h2 class="text-sm font-semibold text-slate-900">{{ __('retention.access_title') }}</h2>
            <p class="muted mt-1">{{ __('retention.access_help') }}</p>
            <label class="label mt-4" for="access">{{ __('retention.access_keep') }}</label>
            <select id="access" name="access_log_retention" x-model="access" class="input max-w-xs min-h-11">
                @foreach(\App\Services\Retention::ACCESS_CHOICES as $v)
                    <option value="{{ $v }}" @selected($access === $v)>{{ $v === 'forever' ? __('retention.forever') : __('retention.after_years', ['n' => $v]) }}</option>
                @endforeach
            </select>
            <p x-show="access !== 'forever'" x-cloak role="alert" class="mt-3 rounded-md bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-500/10 dark:text-amber-200">{{ __('retention.access_warn') }}</p>
        </section>

        <section class="rounded-xl border border-slate-200 p-4 dark:border-white/10">
            <h2 class="text-sm font-semibold text-slate-900">{{ __('retention.grad_title') }}</h2>
            <p class="muted mt-1">{{ __('retention.grad_help') }}</p>
            <fieldset class="mt-4 space-y-2">
                <legend class="sr-only">{{ __('retention.grad_title') }}</legend>
                @foreach(\App\Services\Retention::GRADUATE_CHOICES as $v)
                    <label class="flex min-h-11 cursor-pointer gap-3 rounded-md border border-slate-200 p-3 dark:border-white/10">
                        <input type="radio" name="graduate_retention" value="{{ $v }}" x-model="grads" @checked($graduates === $v) class="mt-1">
                        <span><span class="block text-sm font-semibold">{{ __('retention.grad_'.$v) }}</span><span class="block text-sm text-slate-600">{{ __('retention.grad_'.$v.'_help') }}</span></span>
                    </label>
                @endforeach
            </fieldset>
            <label class="label mt-4" for="gyears">{{ __('retention.grad_years') }}</label>
            <select id="gyears" name="graduate_retention_years" x-model.number="years" :disabled="grads !== 'delete'" class="input max-w-xs min-h-11">
                @foreach(\App\Services\Retention::YEAR_CHOICES as $v)
                    <option value="{{ $v }}" @selected($years === $v)>{{ __('retention.after_years', ['n' => $v]) }}</option>
                @endforeach
            </select>
            <input type="hidden" name="graduate_retention_years" :value="years" value="{{ $years }}">
            <p x-show="grads !== 'full'" x-cloak role="alert" class="mt-3 rounded-md bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-500/10 dark:text-amber-200">{{ __('retention.grad_warn') }}</p>
        </section>

        <button class="btn btn-primary min-h-11" :disabled="busy"><span x-text="busy ? @js(__('retention.saving')) : @js(__('retention.save'))">{{ __('retention.save') }}</span></button>
    </form>
</x-layouts.app>
