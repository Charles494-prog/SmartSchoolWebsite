{{-- Section 1.8: LAN-only student accounts, Google sign-in, Superadmin alerts. --}}
@php
    $S = fn ($k) => \App\Models\Setting::get($k);
    $google = \App\Support\School::allows('google_signin');
@endphp
<div class="space-y-6">
    @if(\App\Support\School::isHosted())
    @php
        $nets = $S('school_subnets') ?: \App\Http\Middleware\LanOnlyAccess::DEFAULT_SUBNETS;
        $myIp = (string) request()->ip();
        $inside = \Symfony\Component\HttpFoundation\IpUtils::checkIp($myIp, \App\Http\Middleware\LanOnlyAccess::subnets());
    @endphp
    <section class="space-y-3" x-data="{ on: @js(old('student_lan_only', $S('student_lan_only')) === '1'), nets: @js(old('school_subnets', $nets)) }">
        <h3 class="text-sm font-semibold text-slate-900">Block student sign-in from outside the school</h3>
        <label class="flex min-h-11 cursor-pointer items-center gap-3"><input type="hidden" name="student_lan_only" value="0"><input type="checkbox" name="student_lan_only" value="1" x-model="on" class="h-5 w-5 rounded border-slate-300"> <span class="text-sm">Turn on <span class="text-slate-500">(off is recommended)</span></span></label>
        <p class="text-xs text-slate-500">When on, students (and parents, if ticked) can only sign in while connected to the school Wi-Fi. Staff are never blocked.</p>
        <div x-show="on" x-cloak class="space-y-3 pl-8">
            <label class="flex min-h-11 cursor-pointer items-center gap-3"><input type="hidden" name="parent_lan_only" value="0"><input type="checkbox" name="parent_lan_only" value="1" @checked($S('parent_lan_only') === '1') class="h-5 w-5 rounded border-slate-300"> <span class="text-sm">Parents too</span></label>
            <p class="rounded-lg p-3 text-sm {{ $inside ? 'bg-slate-50 text-slate-700 dark:bg-white/5' : 'bg-amber-50 text-amber-900 dark:bg-amber-500/10 dark:text-amber-200' }}" role="status">
                Your current address is <span class="font-mono">{{ $myIp }}</span>.
                {{ $inside ? 'It counts as the school network, so a student here could sign in.' : 'It does NOT count as the school network: a student signing in from where you are now would be blocked. If you are at school, use "Use my current network" below.' }}
            </p>
            <details class="rounded-lg border border-slate-200 p-3 dark:border-white/10" @if($errors->has('school_subnets')) open @endif>
                <summary class="min-h-11 cursor-pointer text-sm font-medium text-slate-900">Advanced: which networks count as the school?</summary>
                <p class="mt-2 text-xs text-slate-600">Addresses of your school network. The default covers any normal private network (10.x, 172.16–31.x, 192.168.x). If the school's internet comes through one public IP, enter that IP instead — when hosted online the server only sees the school's public IP.</p>
                <label for="f_school_subnets" class="label mt-3">School network addresses</label>
                <textarea id="f_school_subnets" name="school_subnets" rows="2" x-model="nets" class="input font-mono text-sm"></textarea>
                @error('school_subnets')<p class="field-error">{{ $message }}</p>@enderror
                <div class="mt-2 flex flex-wrap gap-2">
                    <button type="button" class="btn btn-sm min-h-11" x-on:click="nets = @js($myIp)">Use my current network</button>
                    <button type="button" class="btn btn-sm btn-ghost min-h-11" x-on:click="nets = @js(\App\Http\Middleware\LanOnlyAccess::DEFAULT_SUBNETS)">Reset to default</button>
                </div>
            </details>
        </div>
    </section>
    @endif

    <section class="space-y-3 border-t border-slate-100 pt-5 dark:border-white/10" x-data="{ on: @js($S('google_signin') === '1') }">
        <h3 class="text-sm font-semibold text-slate-900">Sign in with Google</h3>
        @if($google)
            <label class="flex min-h-11 cursor-pointer items-center gap-3"><input type="hidden" name="google_signin" value="0"><input type="checkbox" name="google_signin" value="1" x-model="on" class="h-5 w-5 rounded border-slate-300"> <span class="text-sm">Let <strong>students</strong> sign in with their school Google account. Email and password keep working. Staff and parents always use email and password.</span></label>
            <div x-show="on" x-cloak class="grid gap-4 sm:grid-cols-2">
                <details class="rounded-lg border border-slate-200 p-3 text-sm text-slate-700 sm:col-span-2 dark:border-white/10 dark:text-slate-300">
                    <summary class="min-h-11 cursor-pointer font-medium text-slate-900">How to get a client ID and secret</summary>
                    <ol class="mt-2 list-decimal space-y-1 pl-5">
                        <li>Open Google Cloud Console (console.cloud.google.com) with the school's Google account and create a project.</li>
                        <li>Go to APIs &amp; Services, then OAuth consent screen. Choose Internal if your school uses Google Workspace, otherwise External.</li>
                        <li>Go to Credentials, then Create credentials, then OAuth client ID. Pick "Web application".</li>
                        <li>Under "Authorized redirect URIs", paste exactly: <code class="break-all rounded bg-slate-100 px-1 font-mono text-xs dark:bg-white/10">{{ route('google.callback') }}</code></li>
                        <li>Copy the client ID and client secret Google shows you into the boxes below, then save.</li>
                    </ol>
                    <p class="mt-2 text-xs text-slate-500">Google sign-in never creates accounts. A student can sign in only if the registrar saved their school email, or after they link Google from their profile.</p>
                </details>
                <x-field name="google_client_id" label="Google client ID" :value="$S('google_client_id')" />
                <div>
                    <label for="f_google_client_secret" class="label">Google client secret</label>
                    <input id="f_google_client_secret" type="password" name="google_client_secret" autocomplete="new-password" class="input" placeholder="{{ $S('google_client_secret') ? 'Saved – type to replace' : '' }}">
                </div>
                <x-field class="sm:col-span-2" name="google_domains" label="Allowed email domains" :value="$S('google_domains')" placeholder="yourschool.edu.ph" help="Only accounts from these domains may sign in." />
            </div>
        @else
            <p class="text-sm text-slate-600">{{ \App\Support\School::whyNot('google_signin') }}</p>
        @endif
    </section>

    <section class="space-y-3 border-t border-slate-100 pt-5 dark:border-white/10">
        <h3 class="text-sm font-semibold text-slate-900">What should I tell you about?</h3>
        <p class="text-xs text-slate-500">The office that handles each item is always told. These settings only change what reaches you as Superadmin.</p>
        <div class="divide-y divide-slate-100 rounded-xl border border-slate-200 dark:divide-white/10 dark:border-white/10">
            @foreach(\App\Support\AdminAlerts::all() as $k => $a)
                <div class="grid gap-2 p-3 sm:grid-cols-[1fr_11rem_11rem] sm:items-center">
                    <span class="text-sm text-slate-800">{{ $a['label'] }}</span>
                    <select name="alerts[{{ $k }}][channel]" class="input min-h-11" aria-label="How: {{ $a['label'] }}">
                        @foreach(\App\Support\AdminAlerts::CHANNELS as $v => $l)<option value="{{ $v }}" @selected($a['channel'] === $v)>{{ $l }}</option>@endforeach
                    </select>
                    <select name="alerts[{{ $k }}][delivery]" class="input min-h-11" aria-label="When: {{ $a['label'] }}">
                        @foreach(\App\Support\AdminAlerts::DELIVERY as $v => $l)<option value="{{ $v }}" @selected($a['delivery'] === $v)>{{ $l }}</option>@endforeach
                    </select>
                </div>
            @endforeach
        </div>
    </section>
</div>
