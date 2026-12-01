{{-- Chat delivery: simple refresh, Reverb or the school's own Pusher-compatible service. Same partial in the wizard and Settings. --}}
@php
    $S = fn ($k) => \App\Models\Setting::get($k);
    $mode = old('chat_delivery', \App\Support\ChatDelivery::mode());
    $hasSecret = \App\Support\ChatDelivery::secret() !== '';
@endphp
<div class="space-y-4" x-data="{ mode: @js($mode), testing: false, result: null,
        async test() {
            this.testing = true; this.result = null;
            const f = new FormData(this.$root.closest('form'));
            try {
                const r = await fetch(@js(route('chat.test')), { method: 'POST', body: f, headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json' } });
                const d = await r.json().catch(() => ({}));
                this.result = r.ok ? d : { ok: false, message: d.message || @js(__('chat.test_failed')) };
            } catch (e) { this.result = { ok: false, message: @js(__('chat.test_failed')) } }
            this.testing = false;
        } }">
    <fieldset class="grid gap-3 lg:grid-cols-3">
        <legend class="sr-only">{{ __('setup.tabs_label') }}</legend>
        @foreach(\App\Support\ChatDelivery::OPTIONS as $opt)
            <label class="flex cursor-pointer flex-col gap-2 rounded-xl border p-4" :class="mode === '{{ $opt }}' ? 'border-brand-600 ring-1 ring-brand-600' : 'border-slate-200 dark:border-white/10'">
                <span class="flex min-h-11 items-center gap-2">
                    <input type="radio" name="chat_delivery" value="{{ $opt }}" x-model="mode" class="h-5 w-5">
                    <span class="font-semibold text-slate-900 dark:text-white">{{ __('chat.'.$opt.'.title') }}</span>
                    @if($opt === 'poll')<span class="ml-auto rounded-full bg-slate-100 px-2 text-xs dark:bg-white/10">{{ __('chat.recommended') }}</span>@endif
                </span>
                <span class="text-sm text-slate-600 dark:text-slate-300">{{ __('chat.'.$opt.'.desc') }}</span>
                <span class="text-xs font-semibold text-slate-700 dark:text-slate-200">{{ __('chat.pros') }}</span>
                <ul class="space-y-1 text-sm">@foreach(__('chat.'.$opt.'.pros') as $p)<li class="flex gap-1.5"><x-icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-emerald-700" />{{ $p }}</li>@endforeach</ul>
                <span class="text-xs font-semibold text-slate-700 dark:text-slate-200">{{ __('chat.cons') }}</span>
                <ul class="space-y-1 text-sm text-slate-600 dark:text-slate-300">@foreach(__('chat.'.$opt.'.cons') as $c)<li class="flex gap-1.5"><x-icon name="info" class="mt-0.5 h-4 w-4 shrink-0" />{{ $c }}</li>@endforeach</ul>
            </label>
        @endforeach
    </fieldset>
    @error('chat_delivery')<p class="field-error">{{ $message }}</p>@enderror

    <div x-show="mode === 'custom'" x-cloak class="grid gap-3 rounded-xl border border-slate-200 p-4 sm:grid-cols-2 dark:border-white/10">
        @foreach(['ws_host' => 'host', 'ws_port' => 'port', 'ws_app_id' => 'app_id', 'ws_key' => 'key'] as $f => $l)
            <label class="block"><span class="label">{{ __('chat.'.$l) }}</span>
                <input class="input" name="{{ $f }}" value="{{ old($f, $S('chat.'.$f)) }}" @if($f === 'ws_port') type="number" min="1" max="65535" @endif autocomplete="off">
                @error($f)<p class="field-error">{{ $message }}</p>@enderror
            </label>
        @endforeach
        <label class="block"><span class="label">{{ __('chat.secret') }}</span>
            <input class="input" type="password" name="ws_secret" autocomplete="new-password" placeholder="{{ $hasSecret ? '••••••••' : '' }}">
            @if($hasSecret)<span class="text-xs text-slate-500">{{ __('chat.secret_saved') }}</span>@endif
            @error('ws_secret')<p class="field-error">{{ $message }}</p>@enderror
        </label>
        <label class="flex min-h-11 items-center gap-2 self-end text-sm"><input type="hidden" name="ws_tls" value="0"><input type="checkbox" name="ws_tls" value="1" class="h-5 w-5 rounded" @checked(old('ws_tls', $S('chat.ws_tls') ?? '1') !== '0')> {{ __('chat.tls') }}</label>
        <div class="sm:col-span-2">
            <button type="button" class="btn btn-sm min-h-11" x-on:click="test()" :disabled="testing" :aria-busy="testing ? 'true' : 'false'">
                <span x-show="!testing">{{ __('chat.test') }}</span><span x-show="testing" x-cloak>{{ __('chat.testing') }}</span>
            </button>
            <p class="mt-1 text-sm" role="status" x-show="result" x-cloak :class="result && result.ok ? 'text-emerald-700' : 'text-rose-700'" x-text="result && result.message"></p>
        </div>
    </div>
</div>
