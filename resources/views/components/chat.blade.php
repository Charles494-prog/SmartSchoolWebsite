@props(['mode' => 'floating'])
@php $full = $mode === 'page'; @endphp
@php
    $chatCfg = ['live' => \App\Support\ChatDelivery::client(), 'uid' => auth()->id(), 'me' => auth()->user()->name,
        't' => ['open' => __('chat.open_chat'), 'openUnread' => __('chat.open_chat_unread'), 'typing' => __('chat.typing'), 'seen' => __('chat.seen'), 'delivered' => __('chat.delivered'), 'sent' => __('chat.sent'), 'newFrom' => __('chat.new_from'), 'notifyDone' => __('chat.notify_done')]];
@endphp
<div @if($full) data-chat-page @else data-chat-float @endif x-data="chatBox({{ $full ? 'true' : 'false' }}, @js($chatCfg))" @open-chat.window="openWith($event.detail)"
     class="{{ $full ? 'h-[calc(100vh-12rem)] min-h-[28rem]' : 'fixed right-4 bottom-4 z-40 lg:right-6 lg:bottom-6' }}"
     @unless($full) x-bind:style="!open && pos ? { left: pos.x + 'px', top: pos.y + 'px', right: 'auto', bottom: 'auto' } : {}" @endunless>

    @unless($full)
        {{-- Floating bubble: tap to open, drag to move (snaps to the nearest side, remembered per user) --}}
        <div x-show="!open" class="relative {{ auth()->user()->hasRole('student', 'parent') ? 'mb-16 lg:mb-0' : '' }}">
            <button x-ref="bubble" x-on:click="bubbleClick($event)" x-on:pointerdown="dragStart($event)" x-on:pointermove="dragMove($event)" x-on:pointerup="dragEnd($event)" x-on:pointercancel="dragEnd($event)"
                    class="relative flex h-14 w-14 touch-none items-center justify-center rounded-full bg-brand-600 text-white shadow-lg shadow-brand-600/30 hover:bg-brand-700 dark:text-slate-950 dark:shadow-black/40 motion-safe:transition"
                    :aria-label="badge ? t.openUnread.replace(':n', badge) : t.open" title="{{ __('chat.drag_hint') }}">
                <x-icon name="message" class="h-6 w-6" />
                <span data-chat-badge x-show="unreadMessages > 0" x-cloak aria-hidden="true" class="absolute -top-1 -right-1 flex h-5 min-w-5 items-center justify-center rounded-full bg-rose-600 px-1 text-[11px] font-bold text-white ring-2 ring-white dark:ring-slate-900" x-text="badge"></span>
            </button>
            {{-- New-message preview next to the circle --}}
            <button type="button" x-show="preview" x-cloak x-on:click="openPreview()" role="status"
                    class="absolute bottom-16 w-64 max-w-[calc(100vw-2rem)] rounded-2xl bg-white p-3 text-left shadow-xl ring-1 ring-slate-900/10 motion-safe:transition dark:bg-slate-800 dark:ring-white/10"
                    :class="pos && pos.x < 100 ? 'left-0' : 'right-0'">
                <span class="block text-xs font-semibold text-brand-700 dark:text-slate-100" x-text="preview && t.newFrom.replace(':name', preview.from)"></span>
                <span class="mt-0.5 block truncate text-sm text-slate-800 dark:text-slate-100" x-text="preview && preview.text"></span>
            </button>
        </div>
    @endunless

    <div x-show="open" x-cloak x-transition.origin.bottom.right
         class="{{ $full ? 'flex h-full' : 'flex h-[min(36rem,calc(100vh-6rem))] w-[min(24rem,calc(100vw-2rem))] flex-col' }} overflow-hidden rounded-2xl bg-white shadow-2xl ring-1 ring-slate-900/10 dark:bg-slate-900 dark:ring-white/10">

        {{-- Conversation list --}}
        <div x-show="{{ $full ? 'true' : '!current' }}" class="{{ $full ? 'w-80 shrink-0 border-r border-slate-100 dark:border-white/10' : 'flex-1' }} flex min-h-0 flex-col">
            <div class="flex items-center gap-2 border-b border-slate-100 px-4 py-3 dark:border-white/10">
                <div class="flex-1 text-base font-bold">Chats</div>
                <button type="button" x-show="canNotify" x-cloak x-on:click="askNotify()" class="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 dark:hover:bg-white/10" title="{{ __('chat.notify_on') }}" aria-label="{{ __('chat.notify_on') }}"><x-icon name="bell" class="h-5 w-5" /></button>
                <button @click="picking = !picking; if (picking) loadContacts()" class="rounded-lg p-1.5 text-brand-600 hover:bg-brand-50 dark:text-slate-100 dark:hover:bg-white/10" title="New chat"><x-icon name="plus" class="h-5 w-5" /></button>
                @unless($full)<button @click="open=false" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-white/10 dark:hover:text-slate-50" title="{{ __('chat.close') }}"><x-icon name="x" class="h-5 w-5" /></button>@endunless
            </div>
            <div x-show="picking" class="border-b border-slate-100 p-3 dark:border-white/10">
                <input x-model="q" @input.debounce.250ms="loadContacts()" class="input" placeholder="Search people you can message…">
                <div class="mt-2 max-h-56 overflow-y-auto">
                    <template x-for="c in contacts" :key="c.id">
                        <button @click="startWith(c)" class="flex w-full items-center gap-3 rounded-xl p-2 text-left hover:bg-slate-50 dark:hover:bg-white/5">
                            <span class="relative flex h-8 w-8 shrink-0 items-center justify-center overflow-hidden rounded-full bg-brand-600 text-xs font-bold text-white dark:bg-slate-800 dark:text-slate-100 dark:ring-1 dark:ring-white/15"><template x-if="c.photo"><img :src="c.photo" alt="" class="absolute inset-0 h-full w-full object-cover" loading="lazy" x-on:error="c.photo = null"></template><span x-text="c.initials"></span></span>
                            <span class="min-w-0"><span class="block truncate text-sm font-semibold" x-text="c.name"></span><span class="block text-xs text-slate-500" x-text="c.role"></span></span>
                        </button>
                    </template>
                    <p x-show="!contacts.length" class="p-2 text-sm text-slate-500">No one found.</p>
                </div>
            </div>
            <div class="flex-1 overflow-y-auto p-2">
                <template x-for="c in list" :key="c.id">
                    <button @click="select(c)" :class="current && current.id === c.id ? 'bg-brand-50 dark:bg-white/10' : 'hover:bg-slate-50 dark:hover:bg-white/5'" class="flex w-full items-center gap-3 rounded-xl p-2.5 text-left">
                        <span class="relative flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-full bg-brand-600 text-sm font-bold text-white dark:bg-slate-800 dark:text-slate-100 dark:ring-1 dark:ring-white/15"><template x-if="c.with.photo"><img :src="c.with.photo" alt="" class="absolute inset-0 h-full w-full object-cover" loading="lazy" x-on:error="c.with.photo = null"></template><span x-text="c.with.initials"></span></span>
                        <span class="min-w-0 flex-1">
                            <span class="flex items-center gap-2"><span class="truncate text-sm" :class="c.unread ? 'font-bold' : 'font-semibold'" x-text="c.with.name"></span><span class="ml-auto shrink-0 text-[11px] text-slate-400" x-text="c.time"></span></span>
                            <span class="block truncate text-xs" :class="c.unread ? 'font-semibold text-slate-800 dark:text-slate-100' : 'text-slate-500'" x-text="c.last || c.with.role"></span>
                        </span>
                        <span x-show="c.unread" class="h-2.5 w-2.5 shrink-0 rounded-full bg-brand-600"></span>
                    </button>
                </template>
                <div x-show="!list.length && !picking" class="px-4 py-10 text-center text-sm text-slate-500">
                    {{ __('chat.no_chats') }}<br><button @click="picking=true; loadContacts()" class="link mt-2">{{ __('chat.start_chat') }}</button>
                </div>
            </div>
        </div>

        {{-- Open conversation --}}
        <div x-show="current" class="flex min-h-0 flex-1 flex-col">
            <template x-if="current">
                <div class="flex items-center gap-3 border-b border-slate-100 px-3 py-2.5 dark:border-white/10">
                    @unless($full)<button @click="current=null; refreshList()" class="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-white/10 dark:hover:text-slate-50" title="{{ __('chat.back') }}"><x-icon name="chevron-left" class="h-5 w-5" /></button>@endunless
                    <span class="relative flex h-9 w-9 shrink-0 items-center justify-center overflow-hidden rounded-full bg-brand-600 text-xs font-bold text-white dark:bg-slate-800 dark:text-slate-100 dark:ring-1 dark:ring-white/15"><template x-if="current.with.photo"><img :src="current.with.photo" alt="" class="absolute inset-0 h-full w-full object-cover" loading="lazy" x-on:error="current.with.photo = null"></template><span x-text="current.with.initials"></span></span>
                    <span class="min-w-0 flex-1"><span class="block truncate text-sm font-semibold" x-text="current.with.name"></span><span class="block text-xs text-slate-500" x-text="current.with.role"></span></span>
                    @unless($full)<button @click="open=false" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-white/10 dark:hover:text-slate-50" title="{{ __('chat.close') }}"><x-icon name="x" class="h-5 w-5" /></button>@endunless
                </div>
            </template>
            <div x-ref="scroll" class="flex-1 space-y-1.5 overflow-y-auto bg-slate-50/60 p-3 dark:bg-white/[.02]">
                <template x-for="(m, i) in msgs" :key="m.id">
                    <div>
                        <div class="flex" :class="m.mine ? 'justify-end' : 'justify-start'">
                            <div class="max-w-[78%] rounded-2xl px-3.5 py-2 text-sm whitespace-pre-line" :title="m.time"
                                 :class="m.mine ? 'rounded-br-md bg-brand-600 text-white dark:bg-slate-100 dark:text-slate-950' : 'rounded-bl-md bg-white text-slate-800 ring-1 ring-slate-200 dark:bg-slate-800 dark:text-slate-100 dark:ring-white/10'" x-text="m.body"></div>
                        </div>
                        <div x-show="i === msgs.length - 1 || msgs[i + 1].mine !== m.mine" class="mt-0.5 px-1 text-[11px] text-slate-500" :class="m.mine ? 'text-right' : 'text-left'" x-text="m.time"></div>
                        <div x-show="m.mine && m.id === seenUpto" class="mt-0.5 flex items-center justify-end gap-1" :title="t.seen + (seenAt ? ' ' + seenAt : '')">
                            <span class="sr-only" x-text="t.seen"></span>
                            <template x-if="current"><span class="relative flex h-4 w-4 items-center justify-center overflow-hidden rounded-full bg-slate-300 text-[8px] font-bold text-slate-800 dark:bg-slate-800 dark:text-slate-100" aria-hidden="true" data-seen-marker><template x-if="current.with.photo"><img :src="current.with.photo" alt="" class="absolute inset-0 h-full w-full object-cover" x-on:error="current.with.photo = null"></template><span x-text="current.with.initials"></span></span></template>
                        </div>
                        <div x-show="m.mine && i === msgs.length - 1 && m.id !== seenUpto" class="mt-0.5 text-right text-[11px] text-slate-500" x-text="m.id > 0 ? t.delivered : t.sent"></div>
                    </div>
                </template>
                <p x-show="current && !msgs.length" class="py-8 text-center text-sm text-slate-500">{{ __('chat.say_hello') }}</p>
            </div>
            <div x-show="typingName" x-cloak class="flex justify-start px-3 pb-1" aria-live="polite">
                <span class="sr-only" x-text="typingName && t.typing.replace(':name', typingName)"></span>
                <div class="chat-typing flex items-center gap-1 rounded-2xl rounded-bl-md bg-white px-3.5 py-3 ring-1 ring-slate-200 dark:bg-slate-800 dark:ring-white/10" :title="typingName && t.typing.replace(':name', typingName)" aria-hidden="true">
                    <span></span><span></span><span></span>
                </div>
            </div>
            <form @submit.prevent="send()" class="flex items-end gap-2 border-t border-slate-100 p-2.5 dark:border-white/10">
                <textarea x-model="draft" x-on:input="whisperTyping()" @keydown.enter.prevent="if (!$event.shiftKey) send(); else draft += '\n'" rows="1" class="input max-h-28 resize-none" placeholder="{{ __('chat.type_message') }}"></textarea>
                <button class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-brand-600 text-white hover:bg-brand-700 disabled:opacity-40 dark:text-slate-950" :disabled="!draft.trim() || sending" aria-label="Send">
                    <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/></svg>
                </button>
            </form>
        </div>
        @if($full)
            <div x-show="!current" class="hidden flex-1 items-center justify-center text-center text-sm text-slate-500 md:flex">
                <div><div class="mx-auto mb-3 flex h-14 w-14 items-center justify-center rounded-2xl bg-brand-50 text-brand-500"><x-icon name="message" class="h-7 w-7" /></div>{{ __('chat.pick_chat') }}</div>
            </div>
        @endif
    </div>
</div>

@once
<script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
    function chatBox(full, cfg) {
        const csrf = '{{ csrf_token() }}';
        const json = (url, opt = {}) => fetch(url, { headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf }, ...opt }).then(r => r.ok ? r.json() : Promise.reject(r));
        const posKey = 'chat-pos-' + cfg.uid;
        const store = { get(k) { try { return JSON.parse(localStorage.getItem(k)) } catch (e) { return null } }, set(k, v) { try { localStorage.setItem(k, JSON.stringify(v)) } catch (e) {} } };
        return {
            open: full, list: [], unread: 0, unreadMessages: 0, current: null, msgs: [], draft: '', sending: false, picking: false, contacts: [], q: '', timer: null,
            t: cfg.t, pos: null, drag: null, moved: false, preview: null, previewTimer: null, started: false, loading: false, reload: false, echo: null, typingName: '', typingTimer: null, seenUpto: 0, seenAt: null, lastWhisper: 0, convChannel: null,
            canNotify: 'Notification' in window && Notification.permission === 'default',
            get badge() { return this.unreadMessages > 9 ? '9+' : (this.unreadMessages ? String(this.unreadMessages) : '') },
            get liveUp() { return !!(this.echo && this.echo.connector?.pusher?.connection?.state === 'connected') },
            init() {
                // Alpine calls init() itself; never add x-init="init()" (it would start two pollers and two live listeners).
                if (this.started) return; this.started = true;
                // One chat box per page: the floating bubble steps aside when the full Messages page is shown.
                if (!full && document.querySelector('[data-chat-page]')) { this.$root.remove(); return }
                if (!full) { this.pos = this.clamp(store.get(posKey)); window.addEventListener('resize', () => { if (this.pos) this.pos = this.clamp(this.pos) }) }
                this.refreshList(true); this.n = 0;
                this.timer = setInterval(() => this.tick(), 2000); // polling is always on; slower while the live server is connected
                document.addEventListener('visibilitychange', () => { if (!document.hidden) this.tick(true) });
                if (cfg.live && window.liveEcho) window.liveEcho(cfg.live).then(echo => {
                    if (!echo) return;
                    this.echo = echo;
                    echo.private('chat.user.' + cfg.uid).listen('.message.sent', e => this.incoming(e));
                    if (this.current) this.joinConversation(this.current.id);
                });
            },
            toggle() { this.open = !this.open; this.preview = null; if (this.open) this.refreshList() },
            async tick(force) {
                if (document.hidden && !force) return;
                this.n++;
                const every = this.liveUp ? 5 : 1;
                if (this.open && this.current && (force || this.n % every === 0)) this.loadMsgs(false);
                if (force || this.n % ((this.open ? 2 : 4) * every) === 0) this.refreshList();
            },
            async refreshList(first) {
                try {
                    const d = await json('{{ route('chat.index') }}');
                    const before = this.unreadMessages;
                    this.list = d.conversations; this.unread = d.unread; this.unreadMessages = d.unread_messages ?? d.unread;
                    if (!first && !this.echo && this.unreadMessages > before) {
                        const c = this.list.find(x => x.unread);
                        if (c) this.notify({ conversation_id: c.id, from: c.with.name, preview: c.last });
                    }
                } catch (e) {}
            },
            incoming(e) {
                if (this.current && this.current.id === e.conversation_id) this.typingName = '';
                if (this.open && this.current && this.current.id === e.conversation_id) { this.loadMsgs(false); return }
                this.unreadMessages++;
                this.refreshList(true);
                this.notify(e);
            },
            notify(e) {
                const text = String(e.preview || '').split('\n')[0];
                if (!full && !this.open) {
                    this.preview = { id: e.conversation_id, from: e.from, text };
                    clearTimeout(this.previewTimer); this.previewTimer = setTimeout(() => this.preview = null, 5000);
                }
                if (document.hidden && 'Notification' in window && Notification.permission === 'granted') {
                    try { const n = new Notification(this.t.newFrom.replace(':name', e.from), { body: text, tag: 'chat-' + e.conversation_id }); n.addEventListener('click', () => { window.focus(); this.openPreview({ id: e.conversation_id }) }) } catch (err) {}
                }
            },
            openPreview(p) {
                p = p || this.preview; this.preview = null; this.open = true;
                const c = this.list.find(x => x.id === p.id); if (c) this.select(c);
            },
            async askNotify() {
                try { const r = await Notification.requestPermission(); this.canNotify = r === 'default'; if (r === 'granted') window.feedback?.success(this.t.notifyDone) } catch (e) {}
            },
            // Dragging the circle (mouse and touch). A tap without movement still opens chat.
            clamp(p) {
                if (!p || typeof p.x !== 'number') return null;
                const s = 56, m = 16;
                return { x: Math.min(Math.max(m, p.x), window.innerWidth - s - m), y: Math.min(Math.max(m, p.y), window.innerHeight - s - m) };
            },
            dragStart(e) {
                if (e.button !== undefined && e.button !== 0) return;
                const r = this.$root.getBoundingClientRect();
                this.drag = { sx: e.clientX, sy: e.clientY, ox: r.left, oy: r.top }; this.moved = false;
                e.currentTarget.setPointerCapture?.(e.pointerId);
            },
            dragMove(e) {
                if (!this.drag) return;
                const dx = e.clientX - this.drag.sx, dy = e.clientY - this.drag.sy;
                if (!this.moved && Math.hypot(dx, dy) < 6) return;
                this.moved = true; this.preview = null;
                this.pos = this.clamp({ x: this.drag.ox + dx, y: this.drag.oy + dy });
            },
            dragEnd() {
                if (!this.drag) return;
                this.drag = null;
                if (this.moved && this.pos) {
                    const right = this.pos.x + 28 > window.innerWidth / 2;
                    this.pos = this.clamp({ x: right ? window.innerWidth : 0, y: this.pos.y });
                    store.set(posKey, this.pos);
                }
            },
            bubbleClick(e) { if (this.moved) { this.moved = false; e.preventDefault(); return } this.toggle() },
            // Typing indicator (live delivery only): whisper on the conversation channel, at most every 1.5 s.
            joinConversation(id) {
                if (!this.echo) return;
                if (this.convChannel) this.echo.leave(this.convChannel);
                this.convChannel = 'conversation.' + id; this.typingName = '';
                this.echo.private(this.convChannel).listenForWhisper('typing', e => {
                    if (!this.current || this.current.id !== id) return;
                    this.typingName = e.name; clearTimeout(this.typingTimer); this.typingTimer = setTimeout(() => this.typingName = '', 3000);
                }).listenForWhisper('seen', () => {
                    if (this.current && this.current.id === id) this.loadMsgs(false);
                }).listenForWhisper('sent', () => {
                    if (!this.current || this.current.id !== id) return;
                    this.typingName = ''; this.loadMsgs(false);
                });
            },
            whisperTyping() {
                if (!this.echo || !this.current || Date.now() - this.lastWhisper < 1500) return;
                this.lastWhisper = Date.now();
                try { this.echo.private('conversation.' + this.current.id).whisper('typing', { name: cfg.me }) } catch (e) {}
            },
            async loadContacts() { this.contacts = await json('{{ route('chat.contacts') }}?q=' + encodeURIComponent(this.q)) },
            async startWith(c) {
                const d = await json('{{ route('chat.start') }}', { method: 'POST', body: JSON.stringify({ to: c.id }) });
                this.picking = false; this.q = ''; this.select({ id: d.id, with: d.with }); this.refreshList();
            },
            openWith(detail) { this.open = true; if (detail && detail.to) this.startWith({ id: detail.to }) },
            select(c) { this.current = c; this.msgs = []; this.reload = false; this.loadMsgs(true); this.joinConversation(c.id) },
            async loadMsgs(scroll) {
                // One request at a time: poll, live event and whispers can fire together and would append the same messages twice
                // (duplicate x-for keys stop the list from updating until reload).
                if (this.loading) { this.reload = true; return }
                this.loading = true;
                try { await this.fetchMsgs(scroll) } catch (e) {} finally { this.loading = false }
                if (this.reload) { this.reload = false; this.loadMsgs(false) }
            },
            async fetchMsgs(scroll) {
                const after = this.msgs.length ? this.msgs[this.msgs.length - 1].id : 0;
                const id = this.current.id;
                const d = await json('{{ url('/chat') }}/' + id + '?with_seen=1&after=' + after);
                if (!this.current || this.current.id !== id) return;
                const have = new Set(this.msgs.map(m => m.id));
                const fresh = d.messages.filter(m => !have.has(m.id)); this.seenUpto = d.seen_upto; this.seenAt = d.seen_at;
                if (fresh.length) { this.msgs.push(...fresh); scroll = true }
                if (scroll) this.$nextTick(() => this.$refs.scroll.scrollTop = this.$refs.scroll.scrollHeight);
                const c = this.list.find(x => x.id === id); if (c && c.unread) { c.unread = false; this.unread = Math.max(0, this.unread - 1); this.refreshList(true) }
                if (fresh.length && fresh.some(m => !m.mine)) { this.typingName = ''; try { this.echo?.private('conversation.' + id).whisper('seen', {}) } catch (e) {} }
            },
            async send() {
                const body = this.draft.trim(); if (!body || this.sending) return;
                this.sending = true;
                try {
                    const m = await json('{{ url('/chat') }}/' + this.current.id, { method: 'POST', body: JSON.stringify({ body }) });
                    if (!this.msgs.some(x => x.id === m.id)) this.msgs.push(m); this.draft = '';
                    try { this.echo?.private('conversation.' + this.current.id).whisper('sent', { id: m.id }) } catch (e) {}
                    this.$nextTick(() => this.$refs.scroll.scrollTop = this.$refs.scroll.scrollHeight);
                    this.refreshList();
                } catch (e) { window.feedback.error(@js(__('ui.message_not_sent')), { retry: () => this.send() }) }
                this.sending = false;
            },
        }
    }
</script>
@endonce
