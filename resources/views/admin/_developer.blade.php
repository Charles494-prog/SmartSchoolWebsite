@php
    $unlocked = session('dev_unlocked');
    $lan = \App\Support\School::isLan();
@endphp
<details id="developer" class="group card mt-8 scroll-mt-24 p-0" data-testid="developer-mode" @if(session('dev_open')) open @endif>
    <summary class="flex min-h-11 cursor-pointer items-center gap-3 px-6 py-5 before:hidden!">
        <x-icon name="key" class="h-5 w-5 shrink-0 text-slate-400" />
        <span class="min-w-0 flex-1"><span class="block text-base font-semibold text-slate-900">Developer mode</span><span class="block text-sm text-slate-500">For testing on this computer only.</span></span>
        <span class="badge shrink-0 bg-slate-100 text-slate-700 dark:bg-white/10 dark:text-slate-200">{{ $unlocked ? ($lan ? 'LAN' : 'Online') : 'Locked' }}</span>
        <x-icon name="chevron-down" class="h-4 w-4 shrink-0 text-slate-500 transition group-open:rotate-180" />
    </summary>
    <div class="border-t border-slate-100 px-6 py-5 dark:border-white/10">
        @if($unlocked)
            <div class="grid gap-8 lg:grid-cols-2">
                <div class="space-y-6">
                    <div>
                        <h3 class="text-sm font-semibold text-slate-900">How E-Skwela runs</h3>
                        <form method="post" action="{{ route('dev.mode') }}" class="mt-2 grid max-w-sm grid-cols-2 gap-1 rounded-xl bg-slate-100 p-1 dark:bg-white/5">@csrf
                            @foreach(['lan' => ['Offline (LAN)', $lan], 'hosted' => ['Online', ! $lan]] as $value => [$label, $on])
                                <button name="mode" value="{{ $value }}" aria-pressed="{{ $on ? 'true' : 'false' }}" class="min-h-11 rounded-lg px-2 text-sm font-semibold {{ $on ? 'bg-white text-slate-900 shadow dark:bg-slate-700 dark:text-white' : 'text-slate-600 dark:text-slate-300' }}">{{ $label }}</button>
                            @endforeach
                        </form>
                        <p class="mt-2 text-sm text-slate-500">LAN hides everything that needs Online mode. Nothing is deleted.</p>
                    </div>
                    <form method="post" action="{{ route('dev.setup') }}">@csrf
                        <h3 class="text-sm font-semibold text-slate-900">School setup</h3>
                        <button class="btn mt-2 min-h-11">Restart the setup wizard</button>
                        <p class="mt-2 text-sm text-slate-500">Your data stays. Each step shows what is already set.</p>
                    </form>
                </div>
                <div x-data="{ f: '' }">
                    <label for="dev-filter" class="text-sm font-semibold text-slate-900">View as another account</label>
                    <p class="mt-1 text-sm text-slate-500">A bar at the top brings you back to your own account.</p>
                    <input id="dev-filter" x-model="f" type="search" class="input mt-2 min-h-11" placeholder="Type a role or name">
                    <div class="mt-2 max-h-72 overflow-y-auto">
                        @foreach(\App\Http\Controllers\DevController::accounts() as $account)
                            <form method="post" action="{{ route('dev.login') }}" x-show="!f || @js(strtolower($account->role.' '.$account->name.' '.($account->role === 'admin' ? 'superadmin' : ''))).includes(f.toLowerCase())">@csrf<input type="hidden" name="user_id" value="{{ $account->id }}">
                                <button class="flex min-h-11 w-full items-center gap-3 rounded-lg px-2 text-left text-sm hover:bg-slate-100 dark:hover:bg-white/10 {{ $account->id === auth()->id() ? 'font-semibold' : '' }}">
                                    <span class="w-24 shrink-0 text-slate-500 capitalize">{{ $account->role === 'admin' ? 'Superadmin' : $account->role }}</span><span class="truncate">{{ $account->name }}</span>
                                </button>
                            </form>
                        @endforeach
                    </div>
                </div>
            </div>
        @else
            <form method="post" action="{{ route('dev.unlock') }}" class="flex max-w-md flex-wrap items-end gap-2">@csrf
                <div class="min-w-48 flex-1"><label for="dev-password" class="label">Developer password</label><input id="dev-password" type="password" name="password" class="input min-h-11" autocomplete="off" required></div>
                <button class="btn min-h-11">Unlock</button>
            </form>
        @endif
    </div>
</details>
