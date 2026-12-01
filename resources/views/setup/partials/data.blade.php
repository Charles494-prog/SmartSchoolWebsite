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

    <section class="rounded-xl border border-slate-200 p-4 dark:border-white/10" x-data="{ level: @js($s('audit_level', 'all')), days: {{ (int) $s('audit_retention_days', 730) }}, perDay: {{ (int) $logsPerDay }} }" data-test="activity-log">
        <h3 class="text-sm font-semibold text-slate-900">Activity log</h3>
        <p class="muted mt-1">The log shows who changed what, which helps in audits. Each entry is one more row in the database: about {{ number_format($logsPerDay) }} a day at your school right now. Up to roughly 10,000 a day is fine on an ordinary office computer with an SSD; well above that, use a separate database server.</p>
        <fieldset class="mt-4 space-y-2">
            <legend class="sr-only">What to record</legend>
            @foreach(['all' => ['Everything', 'Every change to every record. Best for audits.'], 'critical' => ['Important changes only', 'Payments, grades, student records, accounts and settings.'], 'off' => ['Off', 'Only security events: sign-ins, exports, backups and permission changes. These are always recorded.']] as $v => [$t, $d])
                <label class="flex min-h-11 cursor-pointer gap-3 rounded-md border border-slate-200 p-3 dark:border-white/10">
                    <input type="radio" name="audit_level" value="{{ $v }}" x-model="level" @checked($s('audit_level', 'all') === $v) class="mt-1">
                    <span><span class="block text-sm font-semibold">{{ $t }}</span><span class="block text-sm text-slate-600">{{ $d }}</span></span>
                </label>
            @endforeach
        </fieldset>
        @if($logsPerDay > 10000)
            <p class="mt-3 rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-500/40 dark:bg-amber-500/10 dark:text-amber-200" role="status" data-test="log-volume-warning">Your school writes more than 10,000 log entries a day. Choose "Important changes only" or a shorter keep period, or move the database to a separate server.</p>
        @endif
        <label class="label mt-4" for="logdays">Keep routine log entries for</label>
        <p class="muted text-sm" id="logdays-help">Older routine entries are deleted every night. Sign-ins, exports and backups are always kept.</p>
        <input type="hidden" name="audit_retention_days" value="{{ (int) $s('audit_retention_days', 730) }}" :value="days" :disabled="level !== 'off'" @disabled($s('audit_level', 'all') !== 'off')>
        <select id="logdays" name="audit_retention_days" class="input max-w-xs min-h-11 disabled:opacity-60" aria-describedby="logdays-help logdays-estimate" x-model.number="days" :disabled="level === 'off'" @disabled($s('audit_level', 'all') === 'off')>
            @foreach([180 => '6 months', 365 => '1 year', 730 => '2 years (recommended)', 1825 => '5 years', 3650 => '10 years'] as $v => $l)
                <option value="{{ $v }}" @selected((int) $s('audit_retention_days', 730) === $v)>{{ $l }}</option>
            @endforeach
        </select>
        <p class="muted mt-2 text-sm" id="logdays-estimate" aria-live="polite">
            <span x-show="level !== 'off'">About <span x-text="(perDay * days).toLocaleString()">{{ number_format($logsPerDay * (int) $s('audit_retention_days', 730)) }}</span> rows kept at your current pace.</span>
            <span x-show="level === 'off'" x-cloak>Routine changes are not recorded, so there is nothing to keep.</span>
        </p>
    </section>
</div>
