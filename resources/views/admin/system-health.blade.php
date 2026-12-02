<x-layouts.app title="System health">
    <h1 class="h1 mb-2">System health</h1>
    <p class="mb-4 text-sm text-slate-600 dark:text-slate-400">{{ __('setup.health_intro') }}</p>

    <ul class="mb-6 grid gap-3 sm:grid-cols-2">
        @foreach($checks as $c)
            @php
                $isBackup = ($c['action'] ?? null) === 'backup';
                $url = isset($c['worker']) ? route('system-health.start', $c['worker']) : ($isBackup ? route('system-health.backup') : null);
                $what = isset($c['worker']) ? 'health.what_'.$c['worker'] : ($isBackup ? 'health.what_backup' : null);
            @endphp
            <li class="card flex items-start gap-3" data-check="{{ $c['ok'] ? 'ok' : 'problem' }}"
                x-data="{ ok: @js((bool) $c['ok']), detail: @js($c['detail']), state: @js(! $isBackup && ($c['running'] ?? false) ? 'running' : 'idle'), error: '',
                    async go() {
                        this.state = 'busy'; this.error = '';
                        try {
                            const r = await fetch(@js($url), { method: 'POST', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content, 'Accept': 'application/json' } });
                            const d = await r.json().catch(() => ({}));
                            if (!r.ok) throw new Error(d.message || @js(__('setup.try_again_msg')));
                            this.state = @js($isBackup ? 'idle' : 'running');
                            this.ok = true; this.detail = d.detail || d.message;
                            window.feedback?.success(d.title || d.message);
                        } catch (e) { this.state = 'error'; this.error = e.message; }
                    } }" :data-check="ok ? 'ok' : 'problem'">
                <span class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-full" :class="ok ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300' : 'bg-rose-50 text-rose-700 dark:bg-rose-900/30 dark:text-rose-300'">
                    <x-icon name="check" class="h-4 w-4" x-show="ok" />
                    <x-icon name="alert" class="h-4 w-4" x-show="!ok" />
                </span>
                <div class="min-w-0 flex-1">
                    <div class="font-semibold">{{ $c['label'] }}: <span x-text="ok ? @js(__('setup.health_ok')) : @js(__('setup.health_attention'))">{{ $c['ok'] ? __('setup.health_ok') : __('setup.health_attention') }}</span></div>
                    <p class="text-sm text-slate-600 dark:text-slate-400" x-text="detail">{{ $c['detail'] }}</p>
                    @if($what && \Illuminate\Support\Facades\Lang::has($what))
                        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400" data-testid="health-what"><span class="font-medium">{{ __('health.what_label') }}</span> {{ __($what) }}</p>
                    @endif
                    @if($url)
                        <div class="mt-2">
                            <span x-show="state === 'running'" x-cloak class="inline-flex items-center gap-2 text-sm font-medium text-emerald-700 dark:text-emerald-300" data-testid="worker-running">
                                <span class="relative flex h-2.5 w-2.5" aria-hidden="true"><span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-60 motion-reduce:hidden"></span><span class="relative inline-flex h-2.5 w-2.5 rounded-full bg-emerald-500"></span></span>
                                {{ __('health.running_now') }}
                            </span>
                            <button type="button" x-show="state !== 'running'" class="btn btn-sm min-h-11" x-on:click="go()" :disabled="state === 'busy'" :aria-busy="state === 'busy' ? 'true' : 'false'">
                                <span x-show="state === 'idle'">{{ $isBackup ? __('setup.backup_now') : __('setup.start_it') }}</span>
                                <span x-show="state === 'busy'" x-cloak>{{ $isBackup ? __('setup.backing_up') : __('setup.starting') }}</span>
                                <span x-show="state === 'error'" x-cloak>{{ __('setup.try_again') }}</span>
                            </button>
                            <p class="field-error mt-1" role="alert" x-show="error" x-text="error" x-cloak></p>
                        </div>
                    @endif
                </div>
            </li>
        @endforeach
    </ul>

    <h2 class="h2 mb-2">{{ __('health.database') }}</h2>
    <div class="card">
        @if($dbCheckedAt)
            <p class="text-sm">{{ __('health.db_rows', ['count' => number_format($dbRows)]) }}{{ $dbSize ? ', '.$dbSize : '' }}. {{ __('health.checked', ['when' => $dbCheckedAt->format('M j, Y').' '.ampm($dbCheckedAt->format('H:i'))]) }}</p>
            <ul class="mt-2 text-sm text-slate-600 dark:text-slate-400">
                @foreach($biggest as $t)<li>{{ $t->table_name }}: {{ __('health.db_rows', ['count' => number_format($t->row_count)]) }}</li>@endforeach
            </ul>
        @else
            <p class="text-sm">{{ __('health.no_db_check') }}</p>
        @endif
        <a href="{{ route('db-health.index') }}" class="btn mt-3 inline-flex min-h-11 items-center">{{ __('health.open_db') }}</a>
    </div>
</x-layouts.app>
