@php
    $S = fn ($k) => \App\Models\Setting::get($k);
    $sections = [
        'general' => ['School profile', 'Shown on report cards, receipts, ID cards and the public pages.', [
            ['school_name', 'School name', 'text', null],
            ['school_address', 'Address', 'text', null],
            ['school_head', 'Principal / school head', 'text', 'Printed as the signatory on report cards.'],
            ['school_email', 'Email', 'email', 'Shown to parents for privacy and other requests.'],
            ['school_phone', 'Phone', 'text', null],
        ]],
        'grading' => ['Grading', 'How grades are computed and who gets honors.', [
            ['use_transmutation', 'Transmutation table', 'toggle', 'Curve raw scores into grades. Off = plain weighted average.'],
            ['honors_with_highest', 'With Highest Honors', 'number', 'Minimum general average.'],
            ['honors_with_high', 'With High Honors', 'number', 'Minimum general average.'],
            ['honors_with', 'With Honors', 'number', 'Minimum general average.'],
        ]],
        'attendance' => ['Attendance & notifications', 'Gate check-in rules and messages to parents.', [
            ['late_after', 'Late after', 'time', 'Gate scans after this time are marked late.'],
            ['notify_absent', 'Absence alerts', 'toggle', 'Notify parents (portal + email) when a student is absent.'],
            ['notify_late', 'Late alerts', 'toggle', 'Notify parents when a student arrives late.'],
        ]],
        'library' => ['Library', 'Borrowing rules.', [
            ['library_loan_days', 'Loan period', 'number', 'Days a student may keep a book.'],
            ['library_fine_per_day', 'Late fine per day (₱)', 'number', null],
        ]],
    ];
    $email = \App\Support\School::allows('email_notifications');
    $developer = \App\Http\Controllers\DevController::visible();
@endphp
<x-layouts.app title="School settings" :hideErrorSummary="true">
    <style nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">html body [data-chat-float] { bottom: 5.5rem; }</style>
    <x-page-header title="Settings" subtitle="Manage how your school is set up. Changes apply to everyone." />

    <form method="post" action="{{ route('settings.update') }}" enctype="multipart/form-data" x-data="{ dirty: false }" @input="dirty = true" @change="dirty = true">
        @csrf @method('put')
        <div class="grid gap-8 lg:grid-cols-[13rem_1fr]">
            {{-- Section nav --}}
            <nav class="hidden lg:block">
                <ul class="sticky top-24 space-y-0.5 text-sm">
                    @foreach($sections + ['tuition' => ['Tuition'], 'periods' => ['Grading periods & honors'], 'personal' => ['Personal setup'], 'mode' => ['How E-Skwela runs']] + ($email ? ['email' => ['Email (SMTP)'], 'security' => ['Sign-in security']] : []) + ['admission' => ['Admission documents'], 'privacy' => ['Privacy notice']] + ($developer ? ['developer' => ['Developer mode']] : []) as $id => [$title])
                        <li><a href="#{{ $id }}" class="block rounded-lg px-3 py-2 text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-white/5">{{ $title }}</a></li>
                    @endforeach
                    <li class="pt-3"><a href="{{ route('crud.index', 'school-years') }}" class="block rounded-lg px-3 py-2 text-slate-500 hover:bg-slate-100">School years →</a></li>
                    <li><a href="{{ route('crud.index', 'rooms') }}" class="block rounded-lg px-3 py-2 text-slate-500 hover:bg-slate-100">Rooms →</a></li>
                    <li><a href="{{ route('crud.index', 'users') }}" class="block rounded-lg px-3 py-2 text-slate-500 hover:bg-slate-100">User accounts →</a></li>
                </ul>
            </nav>

            <div class="space-y-8">
                @foreach($sections as $id => [$title, $desc, $fields])
                    <section id="{{ $id }}" class="card scroll-mt-24 p-0">
                        <div class="border-b border-slate-100 px-6 py-5 dark:border-white/10">
                            <h2 class="text-base font-semibold text-slate-900">{{ $title }}</h2>
                            <p class="mt-0.5 text-sm text-slate-500">{{ $desc }}</p>
                        </div>
                        <div class="divide-y divide-slate-100 dark:divide-white/5">
                            @if($id === 'general')
                                <div class="grid gap-3 px-6 py-5 sm:grid-cols-[16rem_1fr] sm:items-center" x-data="{ preview: @js($S('logo_path') ? route('school.logo') : null) }">
                                    <div><div class="text-sm font-medium text-slate-900">Logo</div><div class="text-xs text-slate-500">Square PNG or JPG, up to 2 MB.</div></div>
                                    <div class="flex items-center gap-4">
                                        <div class="flex h-14 w-14 items-center justify-center overflow-hidden rounded-xl bg-slate-50 ring-1 ring-slate-200">
                                            <template x-if="preview"><img :src="preview" class="h-full w-full object-contain" alt=""></template>
                                            <template x-if="!preview"><x-icon name="cap" class="h-6 w-6 text-slate-300" /></template>
                                        </div>
                                        <label class="btn btn-sm cursor-pointer">Upload new logo<input type="file" name="logo" accept="image/png,image/jpeg,image/webp" class="sr-only" @change="const f = $event.target.files[0]; if (f && f.size > {{ \App\Models\Setting::logoMaxKb() * 1024 }}) { feedback.error(@js(__('ui.file_too_large', ['size' => round(\App\Models\Setting::logoMaxKb() / 1024, 1)]))); $event.target.value = ''; } else if (f) { preview = URL.createObjectURL(f); }"></label>
                                        @error('logo')<p class="field-error">{{ $message }}</p>@enderror
                                    </div>
                                </div>
                                <div id="brand" class="grid scroll-mt-24 gap-3 px-6 py-5 sm:grid-cols-[16rem_1fr]">
                                    <div><div class="text-sm font-medium text-slate-900">{{ __('settings.brand_title') }}</div><div class="text-xs text-slate-500">{{ __('settings.brand_desc') }}</div></div>
                                    <x-brand-picker />
                                </div>
                            @endif
                            @foreach($fields as [$k, $label, $type, $help])
                                <div class="grid gap-3 px-6 py-5 sm:grid-cols-[16rem_1fr] sm:items-center">
                                    <div>
                                        <label for="f_{{ $k }}" class="text-sm font-medium text-slate-900">{{ $label }}</label>
                                        @if($help)<p class="text-xs text-slate-500">{{ $help }}</p>@endif
                                    </div>
                                    <div>
                                        @if($type === 'toggle')
                                            <div x-data="{ on: @js(old($k, $S($k)) === '1' || old($k) === true) }" class="flex items-center gap-3">
                                                <input type="hidden" name="{{ $k }}" :value="on ? 1 : 0">
                                                <button type="button" role="switch" :aria-checked="on" @click="on=!on; dirty=true" aria-label="{{ $label }}" :class="on ? 'bg-brand-600' : 'bg-slate-300'" class="relative inline-flex h-6 w-11 shrink-0 rounded-full transition">
                                                    <span :class="on ? 'translate-x-5' : 'translate-x-0.5'" class="mt-0.5 inline-block h-5 w-5 rounded-full bg-white shadow transition"></span>
                                                </button>
                                                <span class="text-sm text-slate-500" x-text="on ? 'On' : 'Off'"></span>
                                            </div>
                                        @else
                                            <input id="f_{{ $k }}" type="{{ $type }}" name="{{ $k }}" value="{{ old($k, $S($k)) }}" @if($type === 'number') step="any" @endif
                                                   class="input {{ in_array($type, ['number', 'time']) ? 'max-w-40' : 'max-w-lg' }} @error($k) ring-rose-500 @enderror">
                                            @error($k)<p class="field-error">{{ $message }}</p>@enderror
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                            @if($id === 'grading')
                                <div class="px-6 py-5"><x-level-picker name="levels" label="Grade levels these grading settings apply to" help="Tick a group (e.g. Grades 7–10) to give it its own weights, scale and passing score." /></div>
                                <div class="px-6 py-5"><div class="mb-3"><div class="text-sm font-medium text-slate-900">Grade categories and weights</div><p class="text-xs text-slate-500">What a grade is made of, e.g. add "Culminating activity".</p></div>@include('partials.grade-components', ['gcConfirm' => true])</div>
                                <div class="px-6 py-5"><div class="mb-3"><div class="text-sm font-medium text-slate-900">Grading scale and passing score</div><p class="text-xs text-slate-500">How grades are shown: 0–100, 1.00–5.00, 4.0 GPA, letters, or your own.</p></div>@include('partials.grade-scale')</div>
                                <div class="px-6 py-5"><div class="mb-3"><div class="text-sm font-medium text-slate-900">Transmutation table</div><p class="text-xs text-slate-500">Used when "Transmutation table" above is on. Initial grade (weighted average) on the left, quarterly grade on the right.</p></div>@include('partials.transmutation', ['withToggle' => false])</div>
                            @endif
                        </div>
                    </section>
                @endforeach

                @php
                    $tAmounts = $tuition; $tVals = array_values(array_filter($tAmounts));
                    $tAll = old('tuition_all', $tVals ? max($tVals) : '');
                @endphp
                <section id="tuition" class="card scroll-mt-24 p-0" x-data="{ type: @js(old('school_type', $S('school_type'))), mode: @js(old('tuition_mode', $S('tuition_mode'))) }">
                    <div class="border-b border-slate-100 px-6 py-5 dark:border-white/10">
                        <h2 class="text-base font-semibold text-slate-900">Tuition</h2>
                        <p class="mt-0.5 text-sm text-slate-500">For {{ $year?->name ? 'S.Y. '.$year->name : 'the current school year' }}. Other fees (miscellaneous, ID, books) are on the <a class="link" href="{{ route('crud.index', 'fee-items') }}">Fees</a> page.</p>
                    </div>
                    <div class="space-y-5 px-6 py-5">
                        <fieldset>
                            <legend class="text-sm font-medium text-slate-900">What kind of school is this?</legend>
                            <div class="mt-2 grid gap-3 sm:grid-cols-2">
                                @foreach(['public' => ['Public school', 'No tuition. Students pay ₱0.'], 'private' => ['Private school', 'Students pay tuition.']] as $v => [$t, $d])
                                    <label class="flex min-h-11 cursor-pointer gap-3 rounded-xl border p-4" :class="type === '{{ $v }}' ? 'border-brand-600 ring-1 ring-brand-600' : 'border-slate-200'">
                                        <input type="radio" name="school_type" value="{{ $v }}" x-model="type" class="mt-1">
                                        <span><span class="block text-sm font-semibold">{{ $t }}</span><span class="block text-xs text-slate-500">{{ $d }}</span></span>
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                        <div x-show="type === 'private'" x-cloak class="space-y-5">
                            <fieldset>
                                <legend class="text-sm font-medium text-slate-900">How much is tuition?</legend>
                                <div class="mt-2 grid gap-3 sm:grid-cols-2">
                                    @foreach(['same' => ['Same for every grade level', 'One amount for everyone.'], 'per_level' => ['Different per grade level', 'Set an amount for each level.']] as $v => [$t, $d])
                                        <label class="flex min-h-11 cursor-pointer gap-3 rounded-xl border p-4" :class="mode === '{{ $v }}' ? 'border-brand-600 ring-1 ring-brand-600' : 'border-slate-200'">
                                            <input type="radio" name="tuition_mode" value="{{ $v }}" x-model="mode" class="mt-1">
                                            <span><span class="block text-sm font-semibold">{{ $t }}</span><span class="block text-xs text-slate-500">{{ $d }}</span></span>
                                        </label>
                                    @endforeach
                                </div>
                            </fieldset>
                            <div x-show="mode === 'same'">
                                <label for="tuition_all" class="text-sm font-medium text-slate-900">Tuition per student for the school year (₱)</label>
                                <input id="tuition_all" type="number" step="0.01" min="0" name="tuition_all" value="{{ $tAll }}" class="input mt-1 max-w-48" :disabled="mode !== 'same' || type !== 'private'">
                                @error('tuition_all')<p class="field-error">{{ $message }}</p>@enderror
                            </div>
                            <div x-show="mode === 'per_level'" class="overflow-hidden rounded-xl border border-slate-200">
                                <table class="table">
                                    <thead><tr><th>Grade level</th><th>Tuition for the school year (₱)</th></tr></thead>
                                    <tbody>
                                    @forelse($levels as $id => $name)
                                        <tr><td class="font-medium">{{ $name }}</td><td><input type="number" step="0.01" min="0" name="tuition[{{ $id }}]" value="{{ old('tuition.'.$id, $tAmounts[$id] ?? '') }}" class="input max-w-48" aria-label="Tuition for {{ $name }}" :disabled="mode !== 'per_level' || type !== 'private'"></td></tr>
                                    @empty
                                        <tr><td colspan="2" class="muted">Add grade levels first (School setup → Grade levels).</td></tr>
                                    @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <p class="text-xs text-slate-500">Changing tuition updates every student's balance for this school year right away.</p>
                    </div>
                </section>

                @php $periods = \App\Support\School::periods(); @endphp
                <section id="periods" class="card scroll-mt-24 p-0">
                    <div class="border-b border-slate-100 px-6 py-5 dark:border-white/10">
                        <h2 class="text-base font-semibold text-slate-900">Grading periods &amp; honors</h2>
                        <p class="mt-0.5 text-sm text-slate-500">How the school year is split for grades. Applies to every grade level (you can still change one level in Grade levels).</p>
                    </div>
                    <div class="grid gap-3 px-6 py-5 sm:grid-cols-3">
                        @foreach([4 => ['Quarters', 'Q1 – Q4 · DepEd default'], 3 => ['Trimesters', 'T1 – T3'], 2 => ['Semesters', 'S1 – S2']] as $n => [$t, $d])
                            <label class="flex min-h-11 cursor-pointer gap-3 rounded-xl border border-slate-200 p-4 has-[:checked]:border-brand-600 has-[:checked]:ring-1 has-[:checked]:ring-brand-600">
                                <input type="radio" name="grading_periods" value="{{ $n }}" class="mt-1" @checked((int) old('grading_periods', $periods) === $n)>
                                <span><span class="block text-sm font-semibold">{{ $t }}</span><span class="block text-xs text-slate-500">{{ $d }}</span></span>
                            </label>
                        @endforeach
                    </div>
                    <div class="border-t border-slate-100 px-6 py-5 dark:border-white/10">
                        <h3 class="text-sm font-semibold text-slate-900">Honor titles (With Honors, High, Highest)</h3>
                        <p class="mt-0.5 text-xs text-slate-500">Some schools give these only at the end of the year, or only to the graduating grade level.</p>
                        <div class="mt-3 grid gap-2 sm:grid-cols-2">
                            @foreach(['each_period' => ['Every grading period', 'Shown on each quarter\'s list'], 'year_end' => ['End of school year only', 'Shown only on the whole-year list']] as $v => [$t, $d])
                                <label class="flex cursor-pointer gap-3 rounded-xl border border-slate-200 p-3 has-[:checked]:border-brand-600 has-[:checked]:ring-1 has-[:checked]:ring-brand-600">
                                    <input type="radio" name="honors_titles_when" value="{{ $v }}" class="mt-1" @checked((old('honors_titles_when', \App\Models\Setting::get('honors_titles_when') ?: 'each_period')) === $v)>
                                    <span><span class="block text-sm font-semibold">{{ $t }}</span><span class="block text-xs text-slate-500">{{ $d }}</span></span>
                                </label>
                            @endforeach
                        </div>
                        @php $hl = array_filter(explode(',', (string) \App\Models\Setting::get('honors_titles_levels'))); @endphp
                        <p class="mt-3 text-xs font-medium text-slate-600">Grade levels that get honor titles <span class="font-normal text-slate-400">(none ticked = all)</span></p>
                        <div class="mt-1 flex flex-wrap gap-2">
                            @foreach(\App\Models\GradeLevel::orderBy('sort_order')->get() as $gl)
                                <label class="flex items-center gap-1.5 rounded-lg border border-slate-200 px-2.5 py-1 text-sm has-[:checked]:border-brand-600 has-[:checked]:bg-brand-50"><input type="checkbox" name="honors_titles_levels[]" value="{{ $gl->id }}" @checked(in_array((string) $gl->id, $hl, true))> {{ $gl->name }}</label>
                            @endforeach
                        </div>
                    </div>
                </section>

                <section id="personal" class="card scroll-mt-24 p-0">
                    <div class="border-b border-slate-100 px-6 py-5 dark:border-white/10">
                        <h2 class="text-base font-semibold text-slate-900">Personal setup</h2>
                        <p class="mt-0.5 text-sm text-slate-500">Everyone except you gets a short first-time setup where they can hide features they don't use. Tick the features each role must always keep.</p>
                    </div>
                    <div class="space-y-4 px-6 py-5" x-data="{ r: 'teacher' }">
                        @php
                            $roles = ['teacher' => 'Teachers', 'student' => 'Students', 'parent' => 'Parents', 'registrar' => 'Registrar', 'cashier' => 'Cashier', 'guard' => 'Guard', 'nurse' => 'Nurse', 'guidance' => 'Guidance', 'librarian' => 'Librarian', 'hr' => 'HR'];
                        @endphp
                        <input type="hidden" name="locked_present" value="1">
                        <div class="flex flex-wrap gap-1">@foreach($roles as $rk => $rl)<button type="button" class="rounded-full px-3 py-1 text-sm" :class="r === '{{ $rk }}' ? 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300'" x-on:click="r = '{{ $rk }}'">{{ $rl }}</button>@endforeach</div>
                        @foreach($roles as $rk => $rl)
                            @php $feat = collect(\App\Support\Nav::full(new \App\Models\User(['role' => $rk])))->flatten(1)->pluck('label')->unique()->reject(fn ($l) => in_array($l, ['Home', 'How it works'], true)); $lockedNow = \App\Support\Nav::locked($rk); @endphp
                            <div x-show="r === '{{ $rk }}'" x-cloak class="grid gap-2 sm:grid-cols-3">
                                @foreach($feat as $label)
                                    <label class="flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm has-[:checked]:border-brand-500 dark:border-slate-700"><input type="checkbox" name="locked[{{ $rk }}][]" value="{{ $label }}" @checked(in_array($label, $lockedNow, true))> {{ $label }}</label>
                                @endforeach
                            </div>
                        @endforeach
                        <p class="text-xs text-slate-500">Ticked = required (can't be hidden). Unticked = each person decides.</p>
                    </div>
                </section>

                <section id="mode" class="card scroll-mt-24 p-0" x-data="{ mode: @js(\App\Support\School::mode()) }">
                    <div class="border-b border-slate-100 px-6 py-5 dark:border-white/10">
                        <h2 class="text-base font-semibold text-slate-900">How E-Skwela runs</h2>
                        <p class="mt-0.5 text-sm text-slate-500">Chosen in the installer. Change it when your school moves from the school Wi-Fi to the internet, or back. <a class="link" href="{{ route('help.go-online') }}">How to put E-Skwela online →</a></p>
                    </div>
                    <div class="space-y-4 px-6 py-5">
                        <div class="grid gap-3 lg:grid-cols-3">
                            @foreach(\App\Support\School::MODES as $v => [$t, $d])
                                <label class="flex min-h-11 cursor-pointer gap-3 rounded-xl border p-4" :class="mode === '{{ $v }}' ? 'border-brand-600 ring-1 ring-brand-600' : 'border-slate-200'">
                                    <input type="radio" name="deployment_mode" value="{{ $v }}" x-model="mode" class="mt-1">
                                    <span><span class="block text-sm font-semibold">{{ $t }}</span><span class="block text-xs text-slate-500">{{ $d }}</span></span>
                                </label>
                            @endforeach
                        </div>
                        <div x-show="mode !== @js(\App\Support\School::mode())" x-cloak class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
                            <p class="font-semibold" x-text="mode === 'hosted' ? 'Before switching to Online' : 'Before switching to the school network'"></p>
                            <ul class="mt-1 list-disc space-y-1 pl-5" x-show="mode === 'hosted'">
                                <li><b>E-Skwela becomes fully online: everyone needs internet to use it.</b> If the school's internet is down, nobody can sign in – including teachers taking attendance and the gate scanner.</li>
                                <li>New features turn on: parents and students can log in from home, E-Skwela on phones, online payments, the online application form, <b>Email (SMTP)</b> settings and <b>two-step sign-in</b> (on this page after you save).</li>
                                <li>Make a backup first (School setup → Backups).</li>
                                <li>This turns on the online features. To reach E-Skwela from outside the school, it must also run on a web host – install it there with the Online option and restore your backup.</li>
                            </ul>
                            <a x-show="mode === 'hosted'" href="{{ route('help.go-online') }}" class="btn btn-sm mt-3 min-h-11 bg-white"><x-icon name="sparkles" class="h-4 w-4 text-violet-500" /> Step-by-step guide to go online</a>
                            @foreach(array_diff(array_keys(\App\Support\School::MODES), [\App\Support\School::mode(), \App\Support\School::HOSTED]) as $other)
                                @php $change = \App\Support\School::modeChange(\App\Support\School::mode(), $other); @endphp
                                <ul class="mt-1 list-disc space-y-1 pl-5" x-show="mode === '{{ $other }}'" data-testid="mode-change-{{ $other }}">
                                    <li>{{ __('modes.before_login') }}</li>
                                    @if($change['hidden'])<li>{{ __('modes.before_hidden', ['items' => implode(', ', $change['hidden'])]) }}</li>@endif
                                    @if($change['shown'])<li>{{ __('modes.before_shown', ['items' => implode(', ', $change['shown'])]) }}</li>@endif
                                </ul>
                            @endforeach
                        </div>
                    </div>
                </section>

                @if($email)
                <section id="email" class="card scroll-mt-24 p-0">
                    <input type="hidden" name="mail_present" value="1">
                    <div class="border-b border-slate-100 px-6 py-5 dark:border-white/10">
                        <h2 class="text-base font-semibold text-slate-900">Email (SMTP)</h2>
                        <p class="mt-0.5 text-sm text-slate-500">The account E-Skwela sends email from: absence and late alerts, announcements, receipts and sign-in codes. Get these values from your email provider (Gmail with an app password, Brevo, Mailgun, your web host…).</p>
                    </div>
                    <div class="space-y-4 px-6 py-5">
                        <div class="grid gap-4 sm:grid-cols-[1fr_8rem_10rem]">
                            <x-field name="mail_host" label="SMTP server" :value="$S('mail_host')" placeholder="smtp.gmail.com" />
                            <x-field name="mail_port" label="Port" type="number" :value="$S('mail_port') ?: '587'" />
                            <x-field name="mail_encryption" label="Security" type="select" :options="['tls' => 'TLS (port 587)', 'ssl' => 'SSL (port 465)', 'none' => 'None']" :value="$S('mail_encryption') ?: 'tls'" />
                        </div>
                        <div class="grid gap-4 sm:grid-cols-2">
                            <x-field name="mail_username" label="Username" :value="$S('mail_username')" placeholder="usually your email address" />
                            <div>
                                <label class="label" for="mail_password">Password</label>
                                <input id="mail_password" name="mail_password" type="password" autocomplete="new-password" class="input" placeholder="{{ $S('mail_password') ? 'Saved – type to replace' : 'App password from your provider' }}">
                                <p class="mt-1 text-xs text-slate-500">Stored encrypted. Leave empty to keep the saved one.</p>
                            </div>
                            <x-field name="mail_from_address" label="Send from (email)" type="email" :value="$S('mail_from_address')" placeholder="noreply@yourschool.edu.ph" />
                            <x-field name="mail_from_name" label="Send from (name)" :value="$S('mail_from_name')" :placeholder="$S('school_name')" />
                        </div>
                        <div class="flex flex-wrap items-center gap-3">
                            <button type="submit" form="test-email" class="btn btn-sm min-h-11" @disabled(! \App\Support\SchoolMail::configured())>Send a test email to me</button>
                            <span class="text-xs text-slate-500">Save changes first, then send a test.</span>
                        </div>
                    </div>
                </section>

                <section id="security" class="card scroll-mt-24 p-0">
                    <div class="border-b border-slate-100 px-6 py-5 dark:border-white/10">
                        <h2 class="text-base font-semibold text-slate-900">Sign-in security</h2>
                        <p class="mt-0.5 text-sm text-slate-500">Two-step sign-in: after the password, people type a 6-digit code sent to their email. Stops someone who guessed or stole a password.</p>
                    </div>
                    <div class="space-y-3 px-6 py-5">
                        @php $twoAvailable = \App\Support\TwoStep::available(); $two = old('two_step', $S('two_step') ?: 'off'); @endphp
                        @foreach(\App\Support\TwoStep::OPTIONS as $k => $label)
                            <label class="flex min-h-11 cursor-pointer items-center gap-3 rounded-xl p-3 ring-1 ring-slate-200 has-[:checked]:ring-2 has-[:checked]:ring-brand-500 {{ ! $twoAvailable && $k !== 'off' ? 'cursor-not-allowed opacity-50' : '' }}">
                                <input type="radio" name="two_step" value="{{ $k }}" @checked($two === $k) @disabled(! $twoAvailable && $k !== 'off')>
                                <span class="text-sm font-medium text-slate-800">{{ $label }}</span>
                            </label>
                        @endforeach
                        @error('two_step')<p class="field-error">{{ $message }}</p>@enderror
                        <a href="{{ route('settings.email-preview') }}" target="_blank" rel="noopener" class="link text-sm">Preview the sign-in code email →</a>
                        @unless($twoAvailable)<p class="text-xs text-slate-500">Available after setting up <b>Email (SMTP)</b> above – otherwise nobody could receive their code.</p>@endunless
                    </div>
                </section>

                @endif

                <section id="admission" class="card scroll-mt-24 p-0">
                    <div class="border-b border-slate-100 px-6 py-5 dark:border-white/10">
                        <h2 class="text-base font-semibold text-slate-900">Admission documents</h2>
                        <p class="mt-0.5 text-sm text-slate-500">What families attach to the application form. Required documents must be attached before the form can be sent.</p>
                    </div>
                    <div class="px-6 py-5"><x-document-requirements /></div>
                </section>

                <section id="privacy" class="card scroll-mt-24 p-0">
                    <div class="border-b border-slate-100 px-6 py-5 dark:border-white/10">
                        <h2 class="text-base font-semibold text-slate-900">Privacy notice</h2>
                        <p class="mt-0.5 text-sm text-slate-500">Shown on the application form and the privacy page (Data Privacy Act of 2012).</p>
                    </div>
                    <div class="px-6 py-5">
                        <textarea name="privacy_notice" rows="6" class="input">{{ old('privacy_notice', $S('privacy_notice')) }}</textarea>
                        @error('privacy_notice')<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                </section>
            </div>
        </div>

        {{-- Save bar --}}
        <div class="sticky bottom-0 z-20 mt-8 -mx-4 border-t border-slate-200 bg-white/90 px-4 py-3 backdrop-blur sm:-mx-6 sm:px-6 dark:border-white/10 dark:bg-slate-900/90">
            <div class="flex items-center justify-end gap-3">
                <span class="text-sm text-slate-500" x-show="dirty" x-cloak>You have unsaved changes</span>
                <a href="{{ route('settings.edit') }}" class="btn" x-show="dirty" x-cloak>Discard</a>
                <button class="btn btn-primary">Save changes</button>
            </div>
        </div>
    </form>
    <section id="presets" class="card mt-8 p-0" x-data="{ file: '', busy: false }">
        <div class="border-b border-slate-100 px-6 py-5 dark:border-white/10">
            <h2 class="text-base font-semibold text-slate-900">Setup presets</h2>
            <p class="mt-0.5 text-sm text-slate-500">Save your setup as a file to reuse at another campus, or load one. Preset files never include passwords, email or payment credentials, or anyone's personal records.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2 px-6 py-5">
            <a href="{{ route('setup.preset.export') }}" class="btn"><x-icon name="download" class="h-4 w-4" /> Save my setup as a preset file</a>
            <form method="post" action="{{ route('setup.preset.preview') }}" enctype="multipart/form-data" class="flex flex-wrap items-center gap-2" x-on:submit="busy = true">
                @csrf
                <label class="btn cursor-pointer"><x-icon name="file" class="h-4 w-4" /> <span x-text="file || 'Import a preset file'">Import a preset file</span>
                    <input type="file" name="preset" accept="application/json,.json" class="sr-only" required x-on:change="file = $event.target.files[0]?.name ?? ''">
                </label>
                <button class="btn" x-show="file" x-cloak x-bind:disabled="busy"><span x-text="busy ? 'Checking…' : 'Preview changes'">Preview changes</span></button>
            </form>
            @error('preset')<p class="w-full text-sm text-rose-700 dark:text-rose-300" role="alert">{{ $message }}</p>@enderror
        </div>
        @php $saved = \App\Models\SavedPreset::with('creator:id,name')->latest()->get(); @endphp
        <div class="border-t border-slate-100 px-6 py-5 dark:border-white/10" data-testid="saved-presets">
            <h3 class="text-sm font-semibold text-slate-900">{{ __('settings.presets_title') }}</h3>
            <p class="muted mt-1">{{ __('settings.presets_help', ['n' => \App\Models\SavedPreset::MAX]) }}</p>
            <form method="post" action="{{ route('presets.store') }}" class="mt-3 flex flex-wrap items-end gap-2">
                @csrf
                <label class="min-w-0 flex-1 basis-56"><span class="label">{{ __('settings.preset_name') }}</span><input name="name" maxlength="80" required class="input min-h-11"></label>
                <button class="btn btn-primary min-h-11">{{ __('settings.preset_save') }}</button>
            </form>
            @error('name')<p class="field-error mt-1">{{ $message }}</p>@enderror
            @if($saved->isEmpty())
                <p class="muted mt-3">{{ __('settings.presets_empty') }}</p>
            @else
                <ul class="mt-3 divide-y divide-slate-100 dark:divide-white/10">
                    @foreach($saved as $p)
                        <li class="flex flex-wrap items-center gap-2 py-3" x-data="{ edit: false }">
                            <div class="min-w-0 flex-1 basis-56" x-show="!edit">
                                <p class="text-sm font-medium text-slate-900">{{ $p->name }}</p>
                                <p class="text-xs text-slate-500">{{ $p->created_at->format('M j, Y') }} {{ ampm($p->created_at->format('H:i')) }} · {{ \Illuminate\Support\Number::fileSize($p->size_bytes) }}{{ $p->creator ? ' · '.$p->creator->name : '' }} · <span class="font-mono">{{ substr($p->checksum, 0, 12) }}</span></p>
                            </div>
                            <form method="post" action="{{ route('presets.rename', $p) }}" class="flex min-w-0 flex-1 basis-56 gap-2" x-show="edit" x-cloak>
                                @csrf @method('PUT')
                                <label class="min-w-0 flex-1"><span class="sr-only">{{ __('settings.preset_name') }}</span><input name="name" value="{{ $p->name }}" maxlength="80" required class="input min-h-11"></label>
                                <button class="btn btn-primary min-h-11">{{ __('departments.save') }}</button>
                            </form>
                            <div class="flex flex-wrap gap-1">
                                <button type="button" class="btn btn-sm min-h-11" x-on:click="edit = !edit">{{ __('departments.rename') }}</button>
                                <a href="{{ route('presets.download', $p) }}" class="btn btn-sm min-h-11">{{ __('settings.preset_download') }}</a>
                                <form method="post" action="{{ route('presets.load', $p) }}">@csrf<button class="btn btn-sm min-h-11">{{ __('settings.preset_load') }}</button></form>
                                <form method="post" action="{{ route('presets.destroy', $p) }}" data-confirm="{{ __('settings.preset_delete_confirm', ['name' => $p->name]) }}" data-confirm-verb="{{ __('settings.preset_delete') }}">@csrf @method('DELETE')<button class="btn btn-sm btn-danger min-h-11">{{ __('settings.preset_delete') }}</button></form>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </section>
    @if($email)<form id="test-email" method="post" action="{{ route('settings.test-email') }}" class="hidden">@csrf</form>@endif
    @includeWhen($developer, 'admin._developer')
</x-layouts.app>
