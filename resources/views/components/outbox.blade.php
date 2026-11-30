{{-- Offline draft queue reminder (resources/js/outbox.js). Shown on every page while this teacher has unsent attendance. --}}
<div x-data x-cloak x-show="$store.outbox && ($store.outbox.count || $store.outbox.message)" role="status" aria-live="polite"
     class="mb-4 flex flex-wrap items-center gap-3 rounded-lg border px-4 py-3 text-sm"
     :class="$store.outbox && $store.outbox.urgent ? 'border-rose-300 bg-rose-50 text-rose-900 dark:border-rose-500/40 dark:bg-rose-500/10 dark:text-rose-100' : 'border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-500/40 dark:bg-amber-500/10 dark:text-amber-100'">
    <x-icon name="alert" class="h-4 w-4 shrink-0" />
    <span class="flex-1">
        <span x-text="$store.outbox && $store.outbox.message ? $store.outbox.message : 'You have attendance saved on this device that has not been sent yet.'"></span>
        <template x-if="$store.outbox && $store.outbox.count">
            <span class="mt-1 block font-medium">
                Reminder: connect to the school network and tap “Send now” before <span x-text="$store.outbox.deadline"></span>. After that it is deleted from this device for students’ privacy, and only you can send it.
            </span>
        </template>
    </span>
    <span x-show="$store.outbox && $store.outbox.count" class="font-semibold" x-text="$store.outbox ? $store.outbox.count + ' waiting' : ''"></span>
    <button type="button" class="btn min-h-11" x-show="$store.outbox && $store.outbox.count" x-on:click="$store.net.retry().then(() => $store.outbox.flush())" :disabled="$store.outbox && $store.outbox.sending"><span x-text="$store.outbox && $store.outbox.sending ? 'Sending…' : 'Send now'"></span></button>
</div>
