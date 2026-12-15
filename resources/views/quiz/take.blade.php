<x-layouts.app :title="$a->title" :focus="true">
    @php
        $deadline = $attempt->deadline();
        $total = $questions->count();
        $last = count($groups) - 1;
        $partsJs = collect($groups)->map(fn ($g) => ['label' => $g['label'], 'count' => $g['questions']->count()])->values();
    @endphp
    <form id="quiz-logout" method="post" action="{{ route('logout') }}" data-logout data-confirm="{{ __('quizlock.logout_confirm') }}" data-confirm-verb="{{ __('quizlock.logout') }}" data-confirm-tone="neutral" x-data x-on:submit="if (!$event.defaultPrevented) window.quizLeaving = true">@csrf</form>
    @if(session('quiz_lock'))
        <p class="mx-auto mb-3 flex max-w-2xl items-start gap-2 rounded-xl bg-amber-50 px-3 py-2 text-sm text-amber-900 ring-1 ring-amber-200 dark:bg-amber-500/10 dark:text-amber-100 dark:ring-amber-500/30" role="status" data-lock-banner><x-icon name="alert" class="mt-0.5 h-4 w-4 shrink-0" /><span>{{ session('quiz_lock') }}</span></p>
    @endif
    <form method="post" action="{{ route('quiz.submit', $attempt) }}"
          x-data="quizTaker(@js(['deadline' => $deadline ? $deadline->timestamp * 1000 : null, 'total' => $total, 'key' => 'quiz-attempt-'.$attempt->id, 'awayUrl' => route('quiz.away', $attempt), 'serverAt' => $attempt->updated_at?->getTimestampMs() ?? 0, 'current' => $hasParts ? $current : 0, 'allowBack' => $allowBack, 'hasParts' => $hasParts, 'parts' => $partsJs, 't' => [
              'savedDevice' => __('quizparts.saved_device'), 'intro' => __('quizparts.unanswered_intro'), 'line' => __('quizparts.unanswered_line'), 'turnInAnyway' => __('quizparts.turn_in_anyway'),
              'nextConfirm' => __('quizparts.next_confirm'), 'nextConfirmUnanswered' => __('quizparts.next_confirm_unanswered'), 'nextVerb' => __('quizparts.next_verb'),
              'progress' => __('quizparts.progress'), 'partProgress' => __('quizparts.part_progress'), 'savedAt' => 'Saved :time', 'offline' => 'Offline – will save when you turn in',
          ]]))"
          x-ref="form" x-on:change="autosave()" x-on:input.debounce.600ms="remember()" x-on:submit="submitting($event)" class="mx-auto max-w-2xl">
        @csrf
        <input type="hidden" name="part" :value="current">
        <p class="mb-3 flex items-start gap-2 rounded-xl bg-slate-100 px-3 py-2 text-xs text-slate-600 dark:bg-white/5 dark:text-slate-300" data-lock-note><x-icon name="shield" class="mt-0.5 h-4 w-4 shrink-0 text-slate-400" /><span>{{ __('quizlock.note') }}</span></p>
        <div class="sticky top-0 z-20 -mx-4 mb-5 border-b border-slate-200 bg-white/90 px-4 py-3 backdrop-blur dark:border-slate-800 dark:bg-slate-900/90">
            <div class="flex items-center gap-3">
                <div class="min-w-0 flex-1"><p class="truncate font-semibold">{{ $a->title }}</p><p class="text-xs text-slate-500" aria-live="polite"><span x-text="answered"></span> of {{ $total }} answered · <span x-text="saved"></span></p></div>
                <span x-show="left !== null" class="rounded-full px-3 py-1 font-mono text-sm font-bold" :class="left < 60 ? 'bg-rose-100 text-rose-700' : 'bg-slate-100 text-slate-700'" x-text="clock()"></span>
                <button type="submit" form="quiz-logout" class="flex min-h-11 shrink-0 items-center gap-1.5 rounded-lg px-2.5 text-sm font-medium text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-white/10" data-quiz-logout><x-icon name="logout" class="h-4 w-4" /><span class="hidden sm:inline">{{ __('quizlock.logout') }}</span><span class="sr-only sm:hidden">{{ __('quizlock.logout') }}</span></button>
            </div>
            <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $total }}" :aria-valuenow="answered" :aria-valuetext="fill(t.progress, { answered, total })"><div class="h-full rounded-full bg-brand-600 transition-all" :style="`width: ${answered / {{ max(1, $total) }} * 100}%`"></div></div>
            @if($hasParts)
                <nav aria-label="{{ __('quizparts.steps_label') }}" class="mt-3">
                    <ol class="flex w-full items-start">
                        @foreach($groups as $g)
                            <li class="flex min-w-0 flex-1 items-start {{ $loop->last ? '' : 'pr-1' }}">
                                <button type="button" class="group flex w-full flex-col items-center gap-1 rounded-xl px-1 py-1 text-center focus-visible:outline-2 focus-visible:outline-brand-500 disabled:cursor-not-allowed"
                                        x-on:click="go({{ $g['index'] }})" :disabled="!canJump({{ $g['index'] }})"
                                        :aria-current="current === {{ $g['index'] }} ? 'step' : null">
                                    <span class="relative flex w-full items-center justify-center">
                                        @unless($loop->first)<span class="absolute right-1/2 top-1/2 mr-4 h-0.5 w-[calc(100%-2rem)] -translate-y-1/2 rounded-full" :class="state({{ $g['index'] - 1 }}) === 'done' || current >= {{ $g['index'] }} ? 'bg-brand-500' : 'bg-slate-200 dark:bg-slate-700'" aria-hidden="true"></span>@endunless
                                        <span class="relative z-10 flex h-8 w-8 items-center justify-center rounded-full border-2 text-sm font-bold transition"
                                              :class="{
                                                  'border-brand-600 bg-brand-600 text-white': state({{ $g['index'] }}) === 'done' && current !== {{ $g['index'] }},
                                                  'border-brand-600 bg-white text-brand-700 ring-4 ring-brand-100 dark:bg-slate-900 dark:text-brand-300 dark:ring-brand-500/25': current === {{ $g['index'] }},
                                                  'border-slate-300 bg-white text-slate-500 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-400': state({{ $g['index'] }}) === 'upcoming' && current !== {{ $g['index'] }},
                                                  'border-slate-200 bg-slate-100 text-slate-400 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-500': state({{ $g['index'] }}) === 'locked',
                                              }" aria-hidden="true">
                                            <svg x-show="state({{ $g['index'] }}) === 'done' && current !== {{ $g['index'] }}" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M5 12l5 5L20 7"/></svg>
                                            <svg x-show="state({{ $g['index'] }}) === 'locked'" class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
                                            <span x-show="(state({{ $g['index'] }}) !== 'done' || current === {{ $g['index'] }}) && state({{ $g['index'] }}) !== 'locked'">{{ $g['index'] + 1 }}</span>
                                        </span>
                                    </span>
                                    <span class="line-clamp-2 max-w-full break-words text-[11px] font-semibold leading-tight" :class="current === {{ $g['index'] }} ? 'text-slate-900 dark:text-white' : 'text-slate-500'">{{ $g['label'] }}</span>
                                    <span class="text-[11px] leading-tight text-slate-400">{{ trans_choice('quizparts.questions_count', $g['questions']->count()) }}</span>
                                    <span class="sr-only" x-text="statusText({{ $g['index'] }})"></span>
                                </button>
                            </li>
                        @endforeach
                    </ol>
                </nav>
            @endif
        </div>

        @php $n = 0; @endphp
        @foreach($groups as $g)
            <section data-section="{{ $g['index'] }}" @if($hasParts) x-show="current === {{ $g['index'] }}" @if($g['index'] !== $current) style="display: none" @endif aria-labelledby="part-{{ $g['index'] }}-title" @endif>
                @if($hasParts)
                    <div class="mb-4">
                        <h2 id="part-{{ $g['index'] }}-title" tabindex="-1" class="text-xl font-bold focus:outline-none">{{ $g['label'] }}</h2>
                        <p class="text-sm text-slate-500">{{ trans_choice('quizparts.questions_count', $g['questions']->count()) }} · <span x-text="fill(t.partProgress, { answered: partAnswered[{{ $g['index'] }}] ?? 0, total: {{ $g['questions']->count() }} })"></span></p>
                        @if($g['instructions'] !== '')<p class="mt-2 whitespace-pre-line rounded-xl bg-brand-50 p-3 text-sm text-slate-700 dark:bg-brand-500/10 dark:text-slate-200">{{ $g['instructions'] }}</p>@endif
                        @if(! $allowBack && $g['index'] < $last)<p class="mt-2 text-xs text-slate-500">{{ __('quizparts.no_back_note') }}</p>@endif
                    </div>
                @endif
                <div class="space-y-4">
                    @foreach($g['questions'] as $q)
                        @php $n++; $name = 'answers['.$q->id.']'; $old = $attempt->answers[$q->id] ?? null; $d = $q->data; @endphp
                        <fieldset class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900" data-q data-part="{{ $g['index'] }}">
                            <legend class="sr-only">Question {{ $n }}</legend>
                            <div class="mb-3 flex gap-3"><span class="font-bold text-brand-600">{{ $n }}.</span><p class="flex-1 whitespace-pre-line font-medium">{{ $q->text }}</p><span class="shrink-0 text-xs text-slate-400">{{ $q->points + 0 }} pt{{ $q->points == 1 ? '' : 's' }}</span></div>
                            @switch($q->type)
                                @case('mc')
                                    @foreach($q->optionOrder ?? array_keys($d['options'] ?? []) as $i)
                                        <label class="mb-2 flex cursor-pointer items-center gap-3 rounded-xl border border-slate-200 p-3 hover:bg-slate-50 has-[:checked]:border-brand-500 has-[:checked]:bg-brand-50 dark:border-slate-700 dark:hover:bg-white/5 dark:has-[:checked]:bg-brand-500/10">
                                            <input type="radio" name="{{ $name }}" value="{{ $i }}" @checked((string) $old === (string) $i)> {{ $d['options'][$i]['text'] }}
                                        </label>
                                    @endforeach
                                    @break
                                @case('multi')
                                    <p class="mb-2 text-xs text-slate-500">Choose all that apply.</p>
                                    @foreach($q->optionOrder ?? array_keys($d['options'] ?? []) as $i)
                                        <label class="mb-2 flex cursor-pointer items-center gap-3 rounded-xl border border-slate-200 p-3 hover:bg-slate-50 has-[:checked]:border-brand-500 has-[:checked]:bg-brand-50 dark:border-slate-700 dark:hover:bg-white/5 dark:has-[:checked]:bg-brand-500/10">
                                            <input type="checkbox" name="{{ $name }}[]" value="{{ $i }}" @checked(in_array((string) $i, array_map('strval', (array) $old), true))> {{ $d['options'][$i]['text'] }}
                                        </label>
                                    @endforeach
                                    @break
                                @case('tf')
                                    <div class="grid grid-cols-2 gap-2">
                                        @foreach(['1' => 'True', '0' => 'False'] as $v => $label)
                                            <label class="flex cursor-pointer items-center justify-center gap-2 rounded-xl border border-slate-200 p-3 font-medium has-[:checked]:border-brand-500 has-[:checked]:bg-brand-50 dark:border-slate-700 dark:has-[:checked]:bg-brand-500/10"><input type="radio" name="{{ $name }}" value="{{ $v }}" class="sr-only" @checked((string) $old === $v)> {{ $label }}</label>
                                        @endforeach
                                    </div>
                                    @break
                                @case('short')
                                    <input name="{{ $name }}" value="{{ is_string($old) ? $old : '' }}" class="input" placeholder="Your answer" autocomplete="off">
                                    @break
                                @case('numeric')
                                    <input name="{{ $name }}" value="{{ is_scalar($old) ? $old : '' }}" type="number" step="any" class="input w-48" placeholder="Number">
                                    @break
                                @case('matching')
                                    @php $rights = collect($d['pairs'] ?? [])->pluck('right')->unique()->shuffle(crc32($attempt->id.'-'.$q->id))->values(); @endphp
                                    @foreach($d['pairs'] ?? [] as $i => $p)
                                        <div class="mb-2 grid grid-cols-[1fr_auto_1fr] items-center gap-2">
                                            <span class="rounded-xl bg-slate-50 p-3 text-sm dark:bg-white/5">{{ $p['left'] }}</span><span class="text-slate-400">→</span>
                                            <select name="{{ $name }}[{{ $i }}]" class="input"><option value="">Choose…</option>@foreach($rights as $r)<option @selected((((array) $old)[$i] ?? null) === $r)>{{ $r }}</option>@endforeach</select>
                                        </div>
                                    @endforeach
                                    @break
                                @case('essay')
                                    <textarea name="{{ $name }}" rows="6" class="input" placeholder="Write your answer">{{ is_string($old) ? $old : '' }}</textarea>
                                    @break
                            @endswitch
                        </fieldset>
                    @endforeach
                </div>
                @if($hasParts)
                    <div class="mt-6 flex items-center gap-3">
                        @if($allowBack && $g['index'] > 0)<button type="button" class="btn min-h-12 px-5" x-on:click="go({{ $g['index'] - 1 }})">← {{ __('quizparts.back') }}</button>@endif
                        @if($g['index'] < $last)
                            <button type="button" class="btn btn-primary ml-auto min-h-12 flex-1 text-base sm:flex-none sm:px-8" x-on:click="next()">{{ __('quizparts.next') }} →</button>
                        @else
                            <button class="btn btn-primary ml-auto min-h-12 flex-1 text-base sm:flex-none sm:px-8">{{ __('quizparts.turn_in') }}</button>
                        @endif
                    </div>
                @endif
            </section>
        @endforeach

        @unless($hasParts)
            <button class="btn btn-primary mt-6 w-full min-h-12 text-base">{{ __('quizparts.turn_in') }}</button>
        @endunless
    </form>

    <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
        function quizTaker(o) {
            return {
                total: o.total, t: o.t, current: o.current, reached: o.current, answered: 0, partAnswered: [], saved: 'Not saved yet', left: null, leaving: false, timer: null, pending: false,
                init() {
                    this.restore();
                    this.count();
                    if (o.deadline) { const tick = () => { this.left = Math.max(0, Math.round((o.deadline - Date.now()) / 1000)); if (this.left === 0 && !this.leaving) { this.leaving = true; this.forget(); this.$refs.form.submit() } }; tick(); setInterval(tick, 1000) }
                    let awayAt = null;
                    const gone = () => { if (!this.leaving && awayAt === null) awayAt = Date.now() };
                    const back = () => {
                        if (awayAt === null) return;
                        const fd = new FormData(); fd.append('_token', this.$refs.form.querySelector('[name=_token]').value); fd.append('seconds', Math.round((Date.now() - awayAt) / 1000)); awayAt = null;
                        fetch(o.awayUrl, { method: 'POST', body: fd, headers: { 'Accept': 'application/json' }, keepalive: true }).catch(() => {});
                    };
                    document.addEventListener('visibilitychange', () => document.hidden ? gone() : back());
                    window.addEventListener('blur', gone); window.addEventListener('focus', back);
                    window.addEventListener('beforeunload', (e) => { if (!this.leaving && !window.quizLeaving) { e.preventDefault(); e.returnValue = '' } });
                    window.addEventListener('online', () => { if (this.pending) this.send() });
                },
                fill(s, v) { return Object.keys(v).reduce((r, k) => r.replace(':' + k, v[k]), s) },
                isAnswered(f) { return [...f.querySelectorAll('input,textarea,select')].some((i) => (i.type === 'radio' || i.type === 'checkbox') ? i.checked : i.value.trim() !== '') },
                count() {
                    const sets = [...this.$refs.form.querySelectorAll('[data-q]')], per = o.parts.map(() => 0);
                    let n = 0;
                    sets.forEach((f) => { if (this.isAnswered(f)) { n++; per[Number(f.dataset.part)]++ } });
                    this.answered = n; this.partAnswered = per;
                },
                state(i) {
                    if (!o.allowBack && i < this.reached) return 'locked';
                    if (i === this.current) return 'current';
                    return (this.partAnswered[i] ?? 0) >= o.parts[i].count && o.parts[i].count > 0 ? 'done' : 'upcoming';
                },
                statusText(i) { return { done: @js(__('quizparts.status_done')), current: @js(__('quizparts.status_current')), upcoming: @js(__('quizparts.status_upcoming')), locked: @js(__('quizparts.status_locked')) }[this.state(i)] },
                canJump(i) { return o.allowBack && i !== this.current },
                go(i) {
                    if (i === this.current || i < 0 || i >= o.parts.length) return;
                    if (!o.allowBack && i < this.current) return;
                    this.current = i; this.reached = o.allowBack ? i : Math.max(this.reached, i);
                    this.save(true);
                    this.$nextTick(() => { window.scrollTo({ top: 0, behavior: 'smooth' }); document.getElementById('part-' + i + '-title')?.focus({ preventScroll: true }) });
                },
                async next() {
                    if (!o.allowBack) {
                        const left = o.parts[this.current].count - (this.partAnswered[this.current] ?? 0);
                        const ok = await window.confirmDialog({ body: left > 0 ? this.fill(this.t.nextConfirmUnanswered, { count: left }) : this.t.nextConfirm, verb: this.t.nextVerb, tone: 'neutral' });
                        if (!ok) return;
                    }
                    this.go(this.current + 1);
                },
                submitting(e) {
                    this.count();
                    if (this.answered < this.total) {
                        const lines = o.parts.map((p, i) => ({ p, left: p.count - (this.partAnswered[i] ?? 0) })).filter((x) => x.left > 0).map((x) => this.fill(this.t.line, { part: x.p.label, count: x.left }));
                        const body = o.hasParts ? this.t.intro + ' ' + lines.join(' · ') : 'Some questions have no answer. Turn in anyway?';
                        if (!window.confirmEvent(e, { body, verb: this.t.turnInAnyway, tone: 'neutral' })) return;
                    }
                    this.leaving = true; this.forget();
                },
                clock() { const m = Math.floor(this.left / 60), s = this.left % 60; return `${m}:${String(s).padStart(2, '0')}` },
                snapshot() { const out = []; for (const [k, v] of new FormData(this.$refs.form)) if (k.startsWith('answers[')) out.push([k, v]); return out },
                remember() { try { localStorage.setItem(o.key, JSON.stringify({ at: Date.now(), v: this.snapshot() })) } catch (e) {} },
                forget() { try { localStorage.removeItem(o.key) } catch (e) {} },
                restore() {
                    let saved; try { saved = JSON.parse(localStorage.getItem(o.key) || 'null') } catch (e) {}
                    if (!saved || !Array.isArray(saved.v) || saved.at <= o.serverAt) return;
                    const names = new Set(saved.v.map(([k]) => k.replace(/\[\]$/, '')));
                    this.$refs.form.querySelectorAll('[name^="answers["]').forEach((el) => {
                        const base = el.name.replace(/\[\]$/, '');
                        if (!names.has(base) && !names.has(el.name)) { if (el.type === 'radio' || el.type === 'checkbox') el.checked = false; else el.value = ''; return }
                        const vals = saved.v.filter(([k]) => k === el.name).map(([, v]) => v);
                        if (el.type === 'radio' || el.type === 'checkbox') el.checked = vals.includes(el.value); else if (vals.length) el.value = vals[0];
                    });
                    this.pending = true; this.send();
                },
                autosave() { this.count(); this.remember(); clearTimeout(this.timer); this.timer = setTimeout(() => this.send(), 800) },
                save(now) { this.count(); this.remember(); clearTimeout(this.timer); if (now) this.send(); else this.timer = setTimeout(() => this.send(), 800) },
                async send() {
                    const fd = new FormData(this.$refs.form); fd.set('part', this.current); fd.append('save_only', '1');
                    try {
                        const r = await fetch(this.$refs.form.action, { method: 'POST', body: fd, headers: { 'Accept': 'application/json' }, keepalive: true });
                        if (!r.ok) throw new Error(r.status);
                        this.pending = false; this.saved = this.fill(this.t.savedAt, { time: new Date().toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' }) });
                    } catch (e) { this.pending = true; this.saved = this.t.savedDevice }
                },
            };
        }
    </script>
</x-layouts.app>
