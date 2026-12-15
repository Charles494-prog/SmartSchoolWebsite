<x-layouts.app :title="'Quiz · '.$a->title">
    <a href="{{ route('assignments.class', [$a->class_subject_id, 'tab' => 'work']) }}" class="link text-sm"><x-icon name="arrow-left" class="mr-1 inline h-4 w-4" />{{ $a->classSubject->subject->name }} · {{ $a->classSubject->section->name }}</a>

    <form method="post" action="{{ route('quiz.save', $a) }}" x-data="quizBuilder(@js($questions->map(fn ($q) => ['id' => $q->id, 'type' => $q->type, 'title' => $q->title, 'text' => $q->text, 'points' => (float) $q->points, 'data' => $q->data, 'feedback' => $q->feedback, 'part' => (int) $q->part])->values()), @js($parts), @js([
              'deleteConfirm' => __('quizparts.delete_part_confirm'), 'deleteVerb' => __('quizparts.delete_part'), 'partN' => __('quizparts.part_n', ['n' => '#']),
              'q1' => trans_choice('quizparts.questions_count', 1, ['count' => ':count']), 'qn' => trans_choice('quizparts.questions_count', 2, ['count' => ':count']), 'p1' => trans_choice('quizparts.points_count', 1, ['count' => ':count']), 'pn' => trans_choice('quizparts.points_count', 2, ['count' => ':count']),
          ]))"
          x-on:submit="serialize()" x-on:gift-import.window="addImported($event.detail)" class="mt-3">
        @csrf @method('PUT')
        <input type="hidden" name="questions" x-ref="json">
        <input type="hidden" name="parts" x-ref="parts">

        {{-- Header --}}
        <div class="mb-5 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <div class="h-1.5 bg-brand-600"></div>
            <div class="flex flex-wrap items-end gap-4 p-6">
                <div class="mr-auto">
                    <p class="text-xs font-semibold text-brand-600">Quiz builder</p>
                    <h1 class="text-2xl font-bold">{{ $a->title }}</h1>
                    <p class="text-sm text-slate-500"><span x-text="questions.length"></span> questions · <span x-text="total()"></span> quiz points → scaled to {{ rtrim(rtrim(number_format((float) $a->max_score, 2), '0'), '.') }} pts @if($a->due_at)· due {{ $a->due_at->format('M d, g:i A') }}@endif</p>
                </div>
                <a href="{{ route('quiz.results', $a) }}" class="btn">Results @if($attemptCount)<span class="rounded-full bg-brand-100 px-2 text-xs text-brand-700">{{ $attemptCount }}</span>@endif</a>
                <a href="{{ route('quiz.export', $a) }}" class="btn">Export GIFT</a>
                <button class="btn btn-primary">Save quiz</button>
            </div>
            @if($attemptCount)<p class="border-t border-amber-200 bg-amber-50 px-6 py-2 text-sm text-amber-900">Students already took this quiz. Editing questions changes how new attempts are checked; existing scores stay.</p>@endif
        </div>

        <div class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_300px]">
            {{-- Questions --}}
            <div class="space-y-6">
                <p class="text-sm text-slate-500" x-show="parts.length === 1">{{ __('quizparts.parts_help') }}</p>
                <template x-for="(p, pi) in parts" :key="p._k">
                    <section class="rounded-3xl border border-slate-200 bg-slate-50/70 p-3 sm:p-4 dark:border-slate-800 dark:bg-white/[0.02]" :aria-label="label(pi)" :data-pk="p._k"
                             :class="dragging && overPart === p._k && 'ring-2 ring-brand-400'">
                        <div class="mb-3 flex flex-wrap items-center gap-2 px-1">
                            <span class="flex h-7 shrink-0 items-center rounded-full bg-brand-600 px-3 text-xs font-bold text-white" x-text="partN(pi)"></span>
                            <label class="min-w-0 flex-1"><span class="sr-only" x-text="'{{ __('quizparts.part_name') }} ' + (pi + 1)"></span>
                                <input x-model="p.name" maxlength="120" class="input h-10 font-semibold" placeholder="{{ __('quizparts.part_name_placeholder') }}">
                            </label>
                            <span class="text-xs text-slate-500" x-text="summary(p)"></span>
                            <div class="flex items-center gap-1" x-show="parts.length > 1">
                                <button type="button" class="rounded-lg px-2 py-1 text-slate-500 hover:bg-white hover:text-slate-800 disabled:opacity-30 dark:hover:bg-white/10 dark:hover:text-slate-200" x-on:click="movePart(pi, -1)" :disabled="pi === 0" :aria-label="'{{ __('quizparts.move_part_up') }}: ' + label(pi)" title="{{ __('quizparts.move_part_up') }}">↑</button>
                                <button type="button" class="rounded-lg px-2 py-1 text-slate-500 hover:bg-white hover:text-slate-800 disabled:opacity-30 dark:hover:bg-white/10 dark:hover:text-slate-200" x-on:click="movePart(pi, 1)" :disabled="pi === parts.length - 1" :aria-label="'{{ __('quizparts.move_part_down') }}: ' + label(pi)" title="{{ __('quizparts.move_part_down') }}">↓</button>
                                <button type="button" class="rounded-lg px-2 py-1 text-sm text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-500/10" x-on:click="deletePart(pi)" :aria-label="'{{ __('quizparts.delete_part') }}: ' + label(pi)">{{ __('quizparts.delete_part') }}</button>
                            </div>
                        </div>
                        <label class="mb-3 block px-1"><span class="sr-only">{{ __('quizparts.instructions') }}</span>
                            <textarea x-model="p.instructions" rows="1" maxlength="1000" class="input text-sm" placeholder="{{ __('quizparts.instructions') }} – {{ __('quizparts.instructions_placeholder') }}"></textarea>
                        </label>
                        <div class="space-y-4">
                    <template x-for="q in inPart(p)" :key="q._k">
                        <div :data-qk="q._k" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900" :class="[open === q._k && 'ring-2 ring-brand-500', dragging === q._k && 'opacity-50', dragging && overQ === q._k && dragging !== q._k && 'border-t-4 border-t-brand-500']" x-on:click="open = q._k; target = p._k">
                            <div class="flex flex-wrap items-start gap-3">
                                <button type="button" data-drag x-on:pointerdown.prevent="dragStart($event, q)" x-on:pointermove="dragMove($event)" x-on:pointerup="dragEnd($event)" x-on:pointercancel="dragCancel()" class="hidden h-8 w-5 shrink-0 cursor-grab touch-none select-none items-center justify-center text-slate-400 hover:text-slate-700 sm:flex dark:hover:text-slate-200" title="{{ __('quizparts.drag') }}" aria-hidden="true" tabindex="-1"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor"><circle cx="9" cy="6" r="1.5"/><circle cx="15" cy="6" r="1.5"/><circle cx="9" cy="12" r="1.5"/><circle cx="15" cy="12" r="1.5"/><circle cx="9" cy="18" r="1.5"/><circle cx="15" cy="18" r="1.5"/></svg></button>
                                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-brand-100 text-sm font-bold text-brand-700" x-text="number(q)"></span>
                                <textarea x-model="q.text" rows="2" class="input min-w-0 flex-1 text-base font-medium" placeholder="Question"></textarea>
                                <select x-model="q.type" x-on:change="retype(q)" class="input w-full sm:w-56">
                                    @foreach(\App\Models\QuizQuestion::TYPES as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
                                </select>
                            </div>

                            <div class="mt-4 pl-11">
                                {{-- Multiple choice / checkboxes --}}
                                <template x-if="q.type === 'mc' || q.type === 'multi'">
                                    <div class="space-y-2">
                                        <template x-for="(o, j) in q.data.options" :key="j">
                                            <div class="flex items-center gap-2">
                                                <button type="button" class="flex h-6 w-6 shrink-0 items-center justify-center border-2" :class="[q.type === 'mc' ? 'rounded-full' : 'rounded-md', o.weight > 0 ? 'border-emerald-500 bg-emerald-500 text-white' : 'border-slate-300']" x-on:click="toggleCorrect(q, j)" :title="o.weight > 0 ? 'Correct' : 'Mark as correct'">
                                                    <svg x-show="o.weight > 0" class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M5 12l5 5L20 7"/></svg>
                                                </button>
                                                <input x-model="o.text" class="input h-10 flex-1" :placeholder="'Option ' + (j + 1)">
                                                <input x-show="q.type === 'multi' && !q.data.all_or_nothing" x-model.number="o.weight" type="number" class="input h-10 w-20 text-sm" title="Percent of the points (negative = penalty)">
                                                <button type="button" class="text-slate-400 hover:text-rose-600" x-on:click="q.data.options.splice(j, 1)" aria-label="Remove option">✕</button>
                                            </div>
                                        </template>
                                        <button type="button" class="text-sm font-medium text-brand-600" x-on:click="q.data.options.push({ text: '', weight: 0, feedback: null })">+ Add option</button>
                                        <label x-show="q.type === 'mc'" class="flex items-center gap-2 text-sm text-slate-600 dark:text-slate-300"><input type="checkbox" x-model="q.data.any_correct" x-on:change="if (!q.data.any_correct) { let f = false; q.data.options.forEach((o) => { if (o.weight > 0 && !f) { f = true } else o.weight = 0 }) }"> More than one answer is right – student picks one, and any right one gets full points</label>
                                        <label class="flex items-start gap-2 text-sm text-slate-600 dark:text-slate-300"><input type="checkbox" class="mt-1" x-model="q.data.keep_order" :aria-describedby="'keep-help-' + q._k" data-keep-order> <span>{{ __('quizchoices.keep_order') }}<span :id="'keep-help-' + q._k" class="block text-xs text-slate-500">{{ __('quizchoices.keep_order_help') }}</span></span></label>
                                        <div x-show="q.type === 'multi'" class="space-y-1">
                                            <label class="flex items-center gap-2 text-sm text-slate-600 dark:text-slate-300"><input type="radio" :name="'aon' + q._k" :value="false" :checked="!q.data.all_or_nothing" x-on:change="q.data.all_or_nothing = false"> Partial points – each right tick earns its share</label>
                                            <label class="flex items-center gap-2 text-sm text-slate-600 dark:text-slate-300"><input type="radio" :name="'aon' + q._k" :value="true" :checked="q.data.all_or_nothing" x-on:change="q.data.all_or_nothing = true"> All or nothing – must tick exactly all the right answers</label>
                                            <p class="text-xs text-slate-500" x-show="!q.data.all_or_nothing">The number is the share of points (e.g. 50 and 50; use −50 to take points off for a wrong tick).</p>
                                        </div>
                                    </div>
                                </template>
                                {{-- True / false --}}
                                <template x-if="q.type === 'tf'">
                                    <div class="flex gap-2">
                                        <button type="button" class="btn" :class="q.data.answer === true && 'btn-primary'" x-on:click="q.data.answer = true">True</button>
                                        <button type="button" class="btn" :class="q.data.answer === false && 'btn-primary'" x-on:click="q.data.answer = false">False</button>
                                    </div>
                                </template>
                                {{-- Short answer --}}
                                <template x-if="q.type === 'short'">
                                    <div class="space-y-2">
                                        <p class="text-xs text-slate-500">Accepted answers (capital letters don't matter):</p>
                                        <template x-for="(x, j) in q.data.answers" :key="j">
                                            <div class="flex gap-2"><input x-model="x.text" class="input h-10 flex-1" placeholder="Accepted answer"><input x-model.number="x.weight" type="number" class="input h-10 w-20 text-sm" title="Percent of the points"><button type="button" class="text-slate-400 hover:text-rose-600" x-on:click="q.data.answers.splice(j, 1)">✕</button></div>
                                        </template>
                                        <button type="button" class="text-sm font-medium text-brand-600" x-on:click="q.data.answers.push({ text: '', weight: 100 })">+ Another accepted answer</button>
                                    </div>
                                </template>
                                {{-- Numeric --}}
                                <template x-if="q.type === 'numeric'">
                                    <div class="space-y-2">
                                        <template x-for="(x, j) in q.data.answers" :key="j">
                                            <div class="flex flex-wrap items-center gap-2 text-sm">Answer <input x-model.number="x.value" type="number" step="any" class="input h-10 w-32"> ± <input x-model.number="x.tolerance" type="number" step="any" class="input h-10 w-24"> worth <input x-model.number="x.weight" type="number" class="input h-10 w-20">% <button type="button" class="text-slate-400 hover:text-rose-600" x-on:click="q.data.answers.splice(j, 1)">✕</button></div>
                                        </template>
                                        <button type="button" class="text-sm font-medium text-brand-600" x-on:click="q.data.answers.push({ value: 0, tolerance: 0, weight: 100 })">+ Another answer</button>
                                    </div>
                                </template>
                                {{-- Matching --}}
                                <template x-if="q.type === 'matching'">
                                    <div class="space-y-2">
                                        <template x-for="(p, j) in q.data.pairs" :key="j">
                                            <div class="flex items-center gap-2"><input x-model="p.left" class="input h-10 flex-1" placeholder="Item"><span class="text-slate-400">→</span><input x-model="p.right" class="input h-10 flex-1" placeholder="Matches"><button type="button" class="text-slate-400 hover:text-rose-600" x-on:click="q.data.pairs.splice(j, 1)">✕</button></div>
                                        </template>
                                        <button type="button" class="text-sm font-medium text-brand-600" x-on:click="q.data.pairs.push({ left: '', right: '' })">+ Add pair</button>
                                    </div>
                                </template>
                                <template x-if="q.type === 'essay'"><p class="rounded-xl bg-slate-50 p-3 text-sm text-slate-500 dark:bg-white/5">Students type a long answer. You give the points in Results.</p></template>

                                <div class="mt-4 flex flex-wrap items-center gap-3 border-t border-slate-100 pt-3 text-sm dark:border-slate-800">
                                    <label class="flex items-center gap-2">Points <input x-model.number="q.points" type="number" min="0" step="0.5" class="input h-9 w-20"></label>
                                    <input x-model="q.feedback" class="input h-9 min-w-0 basis-full" placeholder="Feedback shown after (optional)">
                                    <button type="button" class="rounded px-1 text-slate-500 hover:text-slate-800 disabled:opacity-30 dark:hover:text-slate-200" data-up x-on:click.stop="step(q, -1)" :disabled="isFirst(q)" :aria-label="'{{ __('quizparts.move_up') }} ' + number(q)" title="{{ __('quizparts.move_up') }}">↑</button>
                                    <button type="button" class="rounded px-1 text-slate-500 hover:text-slate-800 disabled:opacity-30 dark:hover:text-slate-200" data-down x-on:click.stop="step(q, 1)" :disabled="isLast(q)" :aria-label="'{{ __('quizparts.move_down') }} ' + number(q)" title="{{ __('quizparts.move_down') }}">↓</button>
                                    <label x-show="parts.length > 1" class="flex items-center gap-1"><span class="sr-only">{{ __('quizparts.move_to_part') }}</span>
                                        <select class="input h-9 w-auto max-w-[12rem] py-0 text-sm" :value="q.part" x-on:change="moveTo(q, Number($event.target.value))" x-on:click.stop :title="'{{ __('quizparts.move_to_part') }}'">
                                            <template x-for="(pp, pj) in parts" :key="pp._k"><option :value="pp._k" :selected="pp._k === q.part" x-text="label(pj)"></option></template>
                                        </select>
                                    </label>
                                    <button type="button" class="text-slate-500 hover:text-slate-800" x-on:click.stop="duplicate(q)">Duplicate</button>
                                    <button type="button" class="text-rose-600" x-on:click.stop="remove(q)">Delete</button>
                                </div>
                            </div>
                        </div>
                    </template>

                            <div x-show="!inPart(p).length" class="rounded-2xl border-2 border-dashed border-slate-300 p-6 text-center text-sm text-slate-500 dark:border-slate-700">{{ __('quizparts.empty_part') }}</div>
                        </div>
                    </section>
                </template>
                <button type="button" class="btn w-full border-dashed" x-on:click="addPart()">+ {{ __('quizparts.add_part') }}</button>
            </div>

            {{-- Side --}}
            <aside class="space-y-4 lg:sticky lg:top-24 lg:self-start">
                <div class="card">
                    <h2 class="mb-3 font-semibold">Add a question</h2>
                    <label x-show="parts.length > 1" class="mb-3 block text-sm"><span class="label">{{ __('quizparts.adding_to') }}</span>
                        <select class="input" x-model.number="target"><template x-for="(pp, pj) in parts" :key="pp._k"><option :value="pp._k" :selected="pp._k === target" x-text="label(pj)"></option></template></select>
                    </label>
                    <div class="grid grid-cols-2 gap-2">
                        @foreach(['mc' => 'Multiple choice', 'multi' => 'Checkboxes', 'tf' => 'True / False', 'short' => 'Short answer', 'numeric' => 'Number', 'matching' => 'Matching', 'essay' => 'Essay'] as $k => $label)
                            <button type="button" class="rounded-xl border border-slate-200 px-2 py-2 text-sm font-medium hover:border-brand-400 hover:bg-brand-50 dark:border-slate-700 dark:hover:bg-brand-500/10" x-on:click="add('{{ $k }}')">{{ $label }}</button>
                        @endforeach
                    </div>
                </div>
                <div class="card space-y-3 text-sm">
                    <h2 class="font-semibold">Settings</h2>
                    <label class="block rounded-xl bg-slate-50 p-3 ring-1 ring-slate-200 dark:bg-white/5 dark:ring-white/10" data-time-limit><span class="label flex items-center gap-1.5"><x-icon name="clock" class="h-4 w-4 text-slate-400" />{{ __('quizlock.time_limit_label') }}</span><input name="time_limit" type="number" min="1" max="600" value="{{ $a->time_limit }}" class="input" placeholder="{{ __('quizlock.no_limit') }}" aria-describedby="time-limit-help"><span id="time-limit-help" class="mt-1 block text-xs text-slate-500">{{ __('quizlock.time_limit_help') }}</span></label>
                    <label class="block"><span class="label">Attempts allowed</span>
                        <select name="attempts_allowed" class="input">@foreach([1, 2, 3, 5, 0] as $n)<option value="{{ $n }}" @selected($a->attempts_allowed === $n)>{{ $n ?: 'Unlimited' }}</option>@endforeach</select>
                    </label>
                    <label class="block"><span class="label">Which attempt counts</span>
                        <select name="attempt_grading" class="input">@foreach(\App\Models\Assignment::ATTEMPT_GRADING as $k => $v)<option value="{{ $k }}" @selected(($a->attempt_grading ?: 'highest') === $k)>{{ $v }}</option>@endforeach</select>
                    </label>
                    <label class="block"><span class="label">Wait between attempts (minutes)</span><input name="attempt_cooldown" type="number" min="1" max="10080" value="{{ $a->attempt_cooldown }}" class="input" placeholder="No wait"></label>
                    <label class="flex items-center gap-2"><input type="hidden" name="shuffle_questions" value="0"><input type="checkbox" name="shuffle_questions" value="1" @checked($a->shuffle_questions)> Shuffle questions</label>
                    <label class="flex items-center gap-2"><input type="hidden" name="shuffle_answers" value="0"><input type="checkbox" name="shuffle_answers" value="1" @checked($a->shuffle_answers)> Shuffle answer choices</label>
                    <label class="flex items-start gap-2"><input type="hidden" name="quiz_allow_back" value="0"><input type="checkbox" name="quiz_allow_back" value="1" class="mt-1" @checked($a->quiz_allow_back !== false) aria-describedby="allow-back-help"> <span>{{ __('quizparts.allow_back') }}<span id="allow-back-help" class="block text-xs text-slate-500">{{ __('quizparts.allow_back_help') }}</span></span></label>
                    <label class="block"><span class="label">Students see answers and score</span>
                        <select name="show_results" class="input">
                            @foreach(['after_submit' => 'Right after turning in', 'after_due' => 'After the due date', 'never' => 'Never (score only in grades)'] as $k => $v)<option value="{{ $k }}" @selected($a->show_results === $k)>{{ $v }}</option>@endforeach
                        </select>
                    </label>
                    <button class="btn btn-primary w-full">Save quiz</button>
                </div>
            </aside>
        </div>
    </form>

    {{-- GIFT import --}}
    <details class="card mt-5" x-data="giftImport(@js(route('quiz.import.preview', $a)), @js([
                 'empty' => __('quizimport.empty'), 'none' => __('quizimport.none_found'), 'failed' => __('quizimport.failed'), 'fileFailed' => __('quizimport.file_failed'),
                 'summary' => __('quizimport.summary'), 'import1' => trans_choice('quizimport.import', 1, ['count' => ':count']), 'importN' => trans_choice('quizimport.import', 2, ['count' => ':count']),
                 'line' => __('quizimport.line', ['n' => ':n']), 'fixLabel' => __('quizimport.fix_label', ['n' => ':n']), 'skipped' => __('quizimport.skipped'), 'fixed' => __('quizimport.fixed'),
                 'added1' => trans_choice('quizimport.added', 1, ['count' => ':count']), 'addedN' => trans_choice('quizimport.added', 2, ['count' => ':count']),
                 'partCurrent' => __('quizimport.part_current'), 'partNew' => __('quizimport.part_new'), 'types' => \App\Models\QuizQuestion::TYPES,
             ]))" x-ref="box">
        <summary class="cursor-pointer font-semibold">{{ __('quizimport.title') }}</summary>
        <form method="post" action="{{ route('quiz.import', $a) }}" enctype="multipart/form-data" class="mt-3 space-y-3" x-on:submit.prevent="check()" x-show="!items.length">
            @csrf
            <p class="text-sm text-slate-500">{{ __('quizimport.help') }} Supported: multiple choice, checkboxes with %, true/false, short answer, number (with ± or range), matching, essay, feedback (#), titles (::title::) and parts ($CATEGORY:).</p>
            <label class="block"><span class="mb-1 block text-sm font-medium">{{ __('quizimport.paste_label') }}</span>
            <textarea name="gift" rows="8" x-model="text" class="input font-mono text-xs" placeholder="::Capital:: What is the capital of the Philippines? { =Manila ~Cebu ~Davao }

The sun rises in the east. {T}

2 + 2 = ? {#4}

Match the planets. { =Earth -> 3rd =Mars -> 4th }"></textarea></label>
            <div class="flex flex-wrap items-center gap-3">
                <label class="text-sm"><span class="sr-only">{{ __('quizimport.file_label') }}</span><input type="file" name="file" accept=".txt,.gift" class="text-sm" x-on:change="readFile($event)" aria-label="{{ __('quizimport.file_label') }}"></label>
                <button class="btn btn-primary min-h-11" :disabled="busy"><span x-show="!busy">{{ __('quizimport.check') }}</span><span x-show="busy" x-cloak>{{ __('quizimport.checking') }}</span></button>
            </div>
            <p x-show="error" x-cloak x-text="error" role="alert" class="rounded-lg bg-rose-50 px-3 py-2 text-sm text-rose-800 dark:bg-rose-500/10 dark:text-rose-200"></p>
        </form>
        <p x-show="done" x-cloak x-text="done" role="status" class="mt-3 rounded-lg bg-emerald-50 px-3 py-2 text-sm text-emerald-800 dark:bg-emerald-500/10 dark:text-emerald-200"></p>

        <section x-show="items.length" x-cloak class="mt-4 space-y-4" aria-labelledby="gift-preview-h">
            <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                <h2 id="gift-preview-h" class="text-lg font-bold" tabindex="-1" x-ref="head">{{ __('quizimport.preview') }}</h2>
                <p class="text-sm text-slate-500" x-text="summaryText()"></p>
            </div>
            <p class="text-sm text-slate-500">{{ __('quizimport.one_point') }}</p>
            <p class="sr-only" role="status" x-text="live"></p>
            <ol class="space-y-3 pb-28 sm:pb-6">
                <template x-for="it in items" :key="it._id">
                    <li class="rounded-2xl border p-4" :data-gift="it._id"
                        :class="it.status === 'broken' ? 'border-rose-300 bg-rose-50/60 dark:border-rose-500/40 dark:bg-rose-500/5' : (it.status === 'skipped' ? 'border-dashed border-slate-300 opacity-70 dark:border-slate-700' : 'border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900')">
                        <div class="flex flex-wrap items-center gap-2 text-xs">
                            <span class="font-semibold text-slate-500" x-text="t.line.replace(':n', it.line)"></span>
                            <span x-show="it.status === 'ok'" class="rounded-full bg-emerald-100 px-2 py-0.5 font-semibold text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-200">{{ __('quizimport.ready') }}</span>
                            <span x-show="it.status === 'broken'" class="rounded-full bg-rose-100 px-2 py-0.5 font-semibold text-rose-800 dark:bg-rose-500/15 dark:text-rose-200">{{ __('quizimport.broken') }}</span>
                            <span x-show="it.question" class="rounded-full bg-slate-100 px-2 py-0.5 text-slate-700 dark:bg-white/10 dark:text-slate-200" x-text="it.question && t.types[it.question.type]"></span>
                            <span class="text-slate-500">{{ __('quizimport.part') }}: <span class="font-medium text-slate-700 dark:text-slate-200" x-text="partText(it)"></span></span>
                        </div>

                        <template x-if="it.status !== 'broken' && it.question">
                            <div class="mt-2">
                                <p class="font-medium" x-show="it.question.title" x-text="it.question.title"></p>
                                <p class="whitespace-pre-line" x-text="it.question.text"></p>
                                <ul class="mt-2 space-y-1 text-sm" x-show="['mc', 'multi'].includes(it.question.type)">
                                    <template x-for="(o, oi) in (it.question.data.options || [])" :key="oi">
                                        <li class="flex items-start gap-2">
                                            <span class="mt-0.5 inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full border text-[11px] font-bold" :class="o.weight > 0 ? 'border-emerald-600 bg-emerald-600 text-white' : 'border-slate-300 text-transparent dark:border-slate-600'" aria-hidden="true">✓</span>
                                            <span x-text="o.text"></span>
                                            <span class="sr-only" x-text="o.weight > 0 ? '{{ __('quizimport.correct') }}' : '{{ __('quizimport.wrong') }}'"></span>
                                            <span x-show="o.weight > 0 && o.weight < 100" class="text-xs text-slate-500" x-text="o.weight + '%'"></span>
                                        </li>
                                    </template>
                                </ul>
                                <p class="mt-2 text-sm font-medium text-emerald-700 dark:text-emerald-300" x-show="it.question.type === 'tf'" x-text="it.question.data.answer ? '{{ __('quizimport.answer_true') }}' : '{{ __('quizimport.answer_false') }}'"></p>
                                <p class="mt-2 text-sm" x-show="['short', 'numeric'].includes(it.question.type)"><span class="text-slate-500">{{ __('quizimport.accepted') }}:</span> <span class="font-medium text-emerald-700 dark:text-emerald-300" x-text="accepted(it.question)"></span></p>
                                <ul class="mt-2 space-y-1 text-sm" x-show="it.question.type === 'matching'">
                                    <template x-for="(pr, pi) in (it.question.data.pairs || [])" :key="pi"><li x-text="pr.left + ' → ' + pr.right"></li></template>
                                </ul>
                                <p class="mt-2 text-sm text-slate-500" x-show="it.question.type === 'essay'">{{ __('quizimport.teacher_checks') }}</p>
                            </div>
                        </template>

                        <template x-if="it.status === 'broken'">
                            <div class="mt-2 space-y-2">
                                <p class="text-sm font-medium text-rose-800 dark:text-rose-200" x-text="it.reason" :id="'gift-r-' + it._id"></p>
                                <label class="block"><span class="sr-only" x-text="t.fixLabel.replace(':n', it.line)"></span>
                                    <textarea x-model="it.edit" rows="3" class="input font-mono text-xs" :aria-describedby="'gift-r-' + it._id"></textarea></label>
                            </div>
                        </template>

                        <div class="mt-3 flex flex-wrap gap-2" x-show="it.status !== 'ok' || it.wasBroken">
                            <button type="button" class="btn min-h-11" x-show="it.status === 'broken'" x-on:click="recheck(it)" :disabled="busy">{{ __('quizimport.recheck') }}</button>
                            <button type="button" class="btn min-h-11" x-show="it.status !== 'skipped'" x-on:click="skip(it)">{{ __('quizimport.skip') }}</button>
                            <button type="button" class="btn min-h-11" x-show="it.status === 'skipped'" x-on:click="unskip(it)">{{ __('quizimport.unskip') }}</button>
                        </div>
                    </li>
                </template>
            </ol>
            <div class="sticky bottom-0 flex flex-wrap items-center gap-3 border-t border-slate-200 bg-white/95 py-3 dark:border-slate-800 dark:bg-slate-900/95">
                <button type="button" class="btn btn-primary min-h-11" x-on:click="importAll()" :disabled="count('ok') === 0 || count('broken') > 0" x-text="count('ok') ? (count('ok') === 1 ? t.import1 : t.importN).replace(':count', count('ok')) : '{{ __('quizimport.import_none') }}'"></button>
                <button type="button" class="btn min-h-11" x-on:click="cancel()">{{ __('quizimport.cancel') }}</button>
                <p class="text-sm text-rose-700 dark:text-rose-300" x-show="count('broken')">{{ __('quizimport.still_broken') }}</p>
            </div>
        </section>
    </details>

    <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
        function giftImport(url, t) {
            let n = 0;
            const csrf = document.querySelector('meta[name="csrf-token"]')?.content || document.querySelector('input[name="_token"]')?.value;
            const wrap = (x) => ({ ...x, _id: ++n, status: x.problem ? 'broken' : 'ok', edit: x.source, wasBroken: !!x.problem });
            return {
                t, text: '', busy: false, error: '', done: '', live: '', items: [],
                async ask(gift, part) {
                    const body = { gift }; if (part !== undefined && part !== null) body.part = part;
                    const r = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify(body) });
                    if (!r.ok) throw new Error(String(r.status));
                    return (await r.json()).items;
                },
                readFile(e) {
                    const f = e.target.files[0]; if (!f) return;
                    const rd = new FileReader();
                    rd.onload = () => { this.text = String(rd.result || ''); this.check() };
                    rd.onerror = () => { this.error = t.fileFailed };
                    rd.readAsText(f);
                },
                async check() {
                    this.error = ''; this.done = '';
                    if (!this.text.trim()) { this.error = t.empty; return }
                    this.busy = true;
                    try {
                        const list = await this.ask(this.text);
                        if (!list.length) { this.error = t.none; return }
                        this.items = list.map(wrap);
                        this.live = this.summaryText();
                        this.$nextTick(() => this.$refs.head?.focus());
                    } catch (e) { this.error = t.failed } finally { this.busy = false }
                },
                async recheck(it) {
                    this.busy = true;
                    try {
                        const list = await this.ask(it.edit, it.part);
                        const fresh = list.length ? list.map((x) => ({ ...wrap(x), line: it.line, part: it.part, group: it.group, wasBroken: true })) : [{ ...it, reason: t.none }];
                        this.items.splice(this.items.indexOf(it), 1, ...fresh);
                        this.live = fresh.every((x) => x.status === 'ok') ? t.fixed + ' ' + this.summaryText() : fresh[0].reason;
                        this.$nextTick(() => { const el = document.querySelector('[data-gift="' + fresh[0]._id + '"]'); (el?.querySelector('textarea') || el?.querySelector('button:not([style*="none"])'))?.focus() });
                    } catch (e) { this.live = t.failed } finally { this.busy = false }
                },
                skip(it) { it.prev = it.status; it.status = 'skipped'; this.live = t.skipped + ' ' + this.summaryText() },
                unskip(it) { it.status = it.prev || 'broken'; this.live = this.summaryText() },
                count(s) { return this.items.filter((x) => x.status === s).length },
                summaryText() { return t.summary.replace(':ok', this.count('ok')).replace(':bad', this.count('broken')).replace(':skipped', this.count('skipped')) },
                partText(it) { return it.part === null || it.part === undefined ? t.partCurrent : (it.part || t.partNew) },
                accepted(q) { return (q.data.answers || []).map((a) => a.text !== undefined ? a.text : (a.tolerance ? a.value + ' ± ' + a.tolerance : a.value)).join(', ') },
                importAll() {
                    if (!this.count('ok') || this.count('broken')) return;
                    const list = this.items.filter((x) => x.status === 'ok').map((x) => ({ question: x.question, part: x.part, group: x.group }));
                    window.dispatchEvent(new CustomEvent('gift-import', { detail: list }));
                    this.done = (list.length === 1 ? t.added1 : t.addedN).replace(':count', list.length);
                    this.items = []; this.text = '';
                    this.$el.querySelector('input[type=file]') && (this.$el.querySelector('input[type=file]').value = '');
                },
                cancel() { this.items = []; this.live = ''; this.$nextTick(() => this.$el.querySelector('textarea[name=gift]')?.focus()) },
            };
        }
        function quizBuilder(initial, initialParts, t) {
            let k = 0;
            const blank = (type) => ({
                mc: { options: [{ text: '', weight: 100, feedback: null }, { text: '', weight: 0, feedback: null }] },
                multi: { options: [{ text: '', weight: 50, feedback: null }, { text: '', weight: 50, feedback: null }, { text: '', weight: 0, feedback: null }] },
                tf: { answer: true }, short: { answers: [{ text: '', weight: 100 }] }, numeric: { answers: [{ value: 0, tolerance: 0, weight: 100 }] },
                matching: { pairs: [{ left: '', right: '' }, { left: '', right: '' }] }, essay: {},
            })[type];
            const parts = initialParts.map((p) => ({ name: p.name || '', instructions: p.instructions || '', _k: ++k }));
            const partKey = (n) => parts[Math.min(Math.max(0, n || 0), parts.length - 1)]._k;
            return {
                parts,
                questions: initial.map((q) => ({ ...q, data: q.data && Object.keys(q.data).length ? q.data : blank(q.type), part: partKey(q.part), _k: ++k })),
                open: null, dragging: null, overPart: null, overQ: null, target: parts[parts.length - 1]._k,
                total() { return this.questions.reduce((s, q) => s + (Number(q.points) || 0), 0) },
                inPart(p) { return this.questions.filter((q) => q.part === p._k) },
                partN(i) { return t.partN.replace('#', i + 1) },
                label(i) { const n = (this.parts[i].name || '').trim(); return n ? this.partN(i) + ': ' + n : this.partN(i) },
                summary(p) {
                    const list = this.inPart(p), c = list.length, pts = Math.round(list.reduce((s, q) => s + (Number(q.points) || 0), 0) * 100) / 100;
                    return (c === 1 ? t.q1 : t.qn).replace(':count', c) + ' · ' + (pts === 1 ? t.p1 : t.pn).replace(':count', pts);
                },
                number(q) { let n = 0; for (const p of this.parts) { const list = this.inPart(p); const i = list.indexOf(q); if (i >= 0) return n + i + 1; n += list.length } return 0 },
                partIndex(q) { return this.parts.findIndex((p) => p._k === q.part) },
                isFirst(q) { return this.partIndex(q) === 0 && this.inPart(this.parts[0])[0] === q },
                isLast(q) { const last = this.parts[this.parts.length - 1]; const l = this.inPart(last); return q.part === last._k && l[l.length - 1] === q },
                add(type) {
                    const q = { type, title: null, text: '', points: 1, data: blank(type), feedback: null, part: this.target, _k: ++k };
                    const list = this.inPart(this.parts.find((p) => p._k === this.target) || this.parts[this.parts.length - 1]);
                    const at = list.length ? this.questions.indexOf(list[list.length - 1]) + 1 : this.questions.length;
                    this.questions.splice(at, 0, q); this.open = q._k;
                    this.$nextTick(() => document.querySelector('[data-qk="' + q._k + '"] textarea')?.focus());
                },
                retype(q) { q.data = blank(q.type) },
                toggleCorrect(q, j) {
                    if (q.type === 'mc') { if (q.data.any_correct) { const o = q.data.options[j]; o.weight = o.weight > 0 ? 0 : 100 } else q.data.options.forEach((o, n) => o.weight = n === j ? 100 : 0); return }
                    const o = q.data.options[j]; o.weight = o.weight > 0 ? 0 : 100;
                    const right = q.data.options.filter((x) => x.weight > 0); right.forEach((x) => x.weight = Math.round(100 / right.length * 100) / 100);
                },
                place(q, partK, before) {
                    this.questions.splice(this.questions.indexOf(q), 1);
                    q.part = partK;
                    if (before) { this.questions.splice(this.questions.indexOf(before), 0, q); return }
                    const list = this.questions.filter((x) => x.part === partK);
                    this.questions.splice(list.length ? this.questions.indexOf(list[list.length - 1]) + 1 : this.questions.length, 0, q);
                },
                step(q, d) {
                    const list = this.inPart(this.parts[this.partIndex(q)]), i = list.indexOf(q);
                    if (d < 0 && list[i - 1]) this.place(q, q.part, list[i - 1]);
                    else if (d > 0 && list[i + 1]) this.place(q, q.part, list[i + 2] || null);
                    else { const np = this.parts[this.partIndex(q) + d]; if (!np) return; this.place(q, np._k, d < 0 ? null : (this.inPart(np)[0] || null)) }
                    this.open = q._k; this.target = q.part; this.refocus(q, d < 0 ? 'up' : 'down');
                },
                refocus(q, dir) { this.$nextTick(() => { const card = document.querySelector('[data-qk="' + q._k + '"]'); const b = card?.querySelector(dir === 'up' ? '[data-up]' : '[data-down]'); (b && !b.disabled ? b : card?.querySelector('textarea'))?.focus() }) },
                moveTo(q, partK) { this.place(q, partK, null); this.open = q._k; this.target = partK; this.$nextTick(() => document.querySelector('[data-qk="' + q._k + '"]')?.scrollIntoView({ block: 'center', behavior: 'smooth' })) },
                dragStart(e, q) { if (e.button !== 0) return; this.dragging = q._k; this.overPart = q.part; this.overQ = null; e.currentTarget.setPointerCapture(e.pointerId) },
                dragMove(e) {
                    if (this.dragging === null) return;
                    if (e.clientY < 80) window.scrollBy(0, -24); else if (e.clientY > window.innerHeight - 80) window.scrollBy(0, 24);
                    const el = document.elementFromPoint(e.clientX, e.clientY);
                    const card = el?.closest('[data-qk]'), sec = el?.closest('[data-pk]');
                    this.overQ = card ? Number(card.dataset.qk) : null;
                    this.overPart = sec ? Number(sec.dataset.pk) : null;
                },
                dragEnd(e) {
                    if (this.dragging === null) return;
                    this.dragMove(e);
                    const q = this.dragged(), tq = this.questions.find((x) => x._k === this.overQ), pk = this.overPart;
                    this.dragCancel();
                    if (!q) return;
                    if (tq && tq !== q) this.place(q, tq.part, tq);
                    else if (!tq && pk !== null && this.parts.some((p) => p._k === pk)) this.place(q, pk, null);
                },
                dragCancel() { this.dragging = null; this.overPart = null; this.overQ = null },
                dragged() { return this.questions.find((x) => x._k === this.dragging) },
                duplicate(q) { const c = JSON.parse(JSON.stringify(q)); delete c.id; c._k = ++k; this.questions.splice(this.questions.indexOf(q) + 1, 0, c) },
                remove(q) { this.questions.splice(this.questions.indexOf(q), 1) },
                addPart() { const p = { name: '', instructions: '', _k: ++k }; this.parts.push(p); this.target = p._k; this.$nextTick(() => document.querySelector('[aria-label="' + this.label(this.parts.length - 1) + '"] input')?.focus()) },
                movePart(i, d) { const p = this.parts.splice(i, 1)[0]; this.parts.splice(i + d, 0, p) },
                async deletePart(i) {
                    if (this.parts.length < 2) return;
                    const p = this.parts[i];
                    if (this.inPart(p).length || p.name || p.instructions) { const ok = await window.confirmDialog({ body: t.deleteConfirm, verb: t.deleteVerb, tone: 'danger' }); if (!ok) return }
                    const to = this.parts[i - 1] || this.parts[i + 1];
                    const moving = this.inPart(p);
                    if (i === 0) { const first = this.inPart(to)[0]; moving.forEach((q) => this.place(q, to._k, first || null)) } else moving.forEach((q) => this.place(q, to._k, null));
                    this.parts.splice(i, 1);
                    if (this.target === p._k) this.target = to._k;
                },
                addImported(list) {
                    const made = {};
                    let first = null;
                    list.forEach((x) => {
                        let pk = this.target;
                        if (x.part !== null && x.part !== undefined) {
                            const name = String(x.part).trim(), key = name ? 'n:' + name.toLowerCase() : 'g:' + x.group;
                            if (made[key]) pk = made[key];
                            else {
                                let p = name ? this.parts.find((pp) => (pp.name || '').trim().toLowerCase() === name.toLowerCase()) : null;
                                if (!p) {
                                    const lone = this.parts.length === 1 && !this.parts[0].name && !this.parts[0].instructions && !this.inPart(this.parts[0]).length ? this.parts[0] : null;
                                    if (lone) { lone.name = name; p = lone } else { p = { name, instructions: '', _k: ++k }; this.parts.push(p) }
                                }
                                pk = made[key] = p._k;
                            }
                        }
                        const q = { type: x.question.type, title: x.question.title, text: x.question.text, points: 1, data: x.question.data && Object.keys(x.question.data).length ? x.question.data : blank(x.question.type), feedback: x.question.feedback, part: pk, _k: ++k };
                        this.questions.push(q); this.place(q, pk, null);
                        first ??= q;
                    });
                    if (first) { this.open = first._k; this.$nextTick(() => document.querySelector('[data-qk="' + first._k + '"]')?.scrollIntoView({ block: 'center', behavior: 'smooth' })) }
                },
                serialize() {
                    const out = [];
                    this.parts.forEach((p, pi) => this.inPart(p).forEach((q) => { const { _k, ...rest } = q; out.push({ ...rest, part: pi }) }));
                    this.$refs.json.value = JSON.stringify(out);
                    this.$refs.parts.value = JSON.stringify(this.parts.map((p) => ({ name: p.name, instructions: p.instructions })));
                },
            };
        }
    </script>
</x-layouts.app>
