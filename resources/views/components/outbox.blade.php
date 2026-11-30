{{-- Offline draft queue status (resources/js/outbox.js). --}}
<div x-data x-cloak x-show="$store.outbox.count || $store.outbox.message" role="status" aria-live="polite" class="mb-4 flex flex-wrap items-center gap-3 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:border-amber-500/40 dark:bg-amber-500/10 dark:text-amber-100">
    <x-icon name="alert" class="h-4 w-4 shrink-0" />
    <span class="flex-1" x-text="$store.outbox.message || 'Attendance saved on this device is waiting to be sent.'"></span>
    <span x-show="$store.outbox.count" class="font-semibold" x-text="$store.outbox.count + ' waiting'"></span>
    <button type="button" class="btn min-h-11" x-show="$store.outbox.count" x-on:click="$store.net.retry().then(() => $store.outbox.flush())" :disabled="$store.outbox.sending"><span x-text="$store.outbox.sending ? 'Sending…' : 'Send now'"></span></button>
</div>
