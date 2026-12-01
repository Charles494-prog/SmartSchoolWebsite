{{-- Sections 1.5 and 1.6: activity log, backup and message retention. Needs $avgBackup, $backupCount, $logsPerDay, $freeDisk. --}}
@php $s = fn ($k, $d) => \App\Models\Setting::get($k) ?: $d; @endphp
<div class="space-y-5" x-data="{ keep: {{ (int) $s('backup_keep_days', 365) }}, avg: {{ $avgBackup }},
        size(b) { if (!b) return 'unknown until the first backup'; const u = ['B','KB','MB','GB','TB']; let i = 0; while (b >= 1024 && i < 4) { b /= 1024; i++; } return b.toFixed(i ? 1 : 0) + ' ' + u[i]; } }">
    <section class="rounded-xl border border-slate-200 p-4 dark:border-white/10">
        <h3 class="text-sm font-semibold text-slate-900">Daily backups</h3>
        <p class="muted mt-1">A copy of the whole database is saved every night at 1:00 AM, with a fingerprint to check it later.</p>
        <label for="keep" class="label mt-5">Keep backups for <b x-text="keep + ' days'"></b></label>
        <input id="keep" type="range" name="backup_keep_days" min="7" max="730" step="1" x-model.number="keep" class="w-full accent-brand-600">
        <div class="mt-1 flex justify-between text-xs text-slate-500"><span>Fewer copies, less disk</span><span>More copies, more ways to go back</span></div>
        <dl class="mt-4 grid gap-3 sm:grid-cols-3">
            <div class="rounded-md border border-slate-200 p-3 dark:border-white/10"><dt class="text-xs text-slate-500">Restore points</dt><dd class="text-xl font-bold tabular-nums" x-text="keep"></dd></div>
            <div class="rounded-md border border-slate-200 p-3 dark:border-white/10"><dt class="text-xs text-slate-500">Estimated disk use</dt><dd class="text-xl font-bold tabular-nums" x-text="size(avg * keep)"></dd></div>
            <div class="rounded-md border border-slate-200 p-3 dark:border-white/10"><dt class="text-xs text-slate-500">Free disk now</dt><dd class="text-xl font-bold tabular-nums">{{ $freeDisk ? \Illuminate\Support\Number::fileSize($freeDisk, 1) : 'unknown' }}</dd></div>
        </dl>
        <p class="muted mt-3">{{ $backupCount }} backups saved now. <a class="link" href="{{ route('backups.index') }}">See and download backups</a></p>
    </section>

    <section class="rounded-xl border border-slate-200 p-4 dark:border-white/10">
        <h3 class="text-sm font-semibold text-slate-900">Messages</h3>
        <label class="label mt-4" for="msg">Delete chat messages older than</label>
        <select id="msg" name="message_retention_days" class="input max-w-xs min-h-11">
            @foreach([90 => '3 months', 180 => '6 months', 365 => '1 year (recommended)', 730 => '2 years', 1825 => '5 years'] as $v => $l)
                <option value="{{ $v }}" @selected((int) $s('message_retention_days', 365) === $v)>{{ $l }}</option>
            @endforeach
        </select>
    </section>

    <section class="rounded-xl border border-slate-200 p-4 dark:border-white/10"
        x-data="{ level: @js((string) $s('audit_level', 'all')), days: {{ (int) $s('audit_retention_days', 730) }}, perDay: {{ (int) $logsPerDay }},
            get rows() { return this.perDay * this.days }, fmt(n) { return Number(n).toLocaleString() } }" data-testid="log-retention">
        <h3 class="text-sm font-semibold text-slate-900">{{ __('settings.log_title') }}</h3>
        <p class="muted mt-1">{{ __('settings.log_intro', ['n' => number_format($logsPerDay)]) }}</p>
        <p x-show="perDay > 10000" x-cloak role="alert" class="mt-3 rounded-md bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-500/10 dark:text-amber-200" data-testid="log-heavy">{{ __('settings.log_heavy') }}</p>
        <fieldset class="mt-4 space-y-2">
            <legend class="sr-only">{{ __('settings.log_what') }}</legend>
            @foreach(['all', 'critical', 'off'] as $v)
                <label class="flex min-h-11 cursor-pointer gap-3 rounded-md border border-slate-200 p-3 dark:border-white/10">
                    <input type="radio" name="audit_level" value="{{ $v }}" x-model="level" @checked($s('audit_level', 'all') === $v) class="mt-1">
                    <span><span class="block text-sm font-semibold">{{ __('settings.log_'.$v) }}</span><span class="block text-sm text-slate-600">{{ __('settings.log_'.$v.'_help') }}</span></span>
                </label>
            @endforeach
        </fieldset>
        <label class="label mt-4" for="logdays">{{ __('settings.log_keep') }}</label>
        <input type="hidden" name="audit_retention_days" :value="days" value="{{ (int) $s('audit_retention_days', 730) }}">
        <select id="logdays" name="audit_retention_days" class="input max-w-xs min-h-11" x-model.number="days" :disabled="level === 'off'" aria-describedby="logdays-help">
            @foreach([180 => 'm6', 365 => 'y1', 730 => 'y2', 1825 => 'y5', 3650 => 'y10'] as $v => $l)
                <option value="{{ $v }}" @selected((int) $s('audit_retention_days', 730) === $v)>{{ __('settings.keep_'.$l) }}</option>
            @endforeach
        </select>
        <p id="logdays-help" class="muted mt-2">
            <span x-show="level !== 'off'">{{ __('settings.log_keep_help') }} <b class="tabular-nums" x-text="fmt(rows)"></b> {{ __('settings.log_rows') }}</span>
            <span x-show="level === 'off'" x-cloak>{{ __('settings.log_off_note') }}</span>
        </p>
    </section>
</div>
