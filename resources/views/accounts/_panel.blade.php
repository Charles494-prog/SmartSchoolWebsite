{{-- Account access panel. Needs $account (User). Rendered only for people allowed to manage it. --}}
@php($sum = \App\Services\AccountAccess::summary($account))
@php($canEmail = \App\Services\AccountAccess::canEmail())
<div class="card space-y-3" x-data="{ open: null }">
    <div class="flex flex-wrap items-start justify-between gap-2">
        <div>
            <h3 class="h2">{{ $title ?? 'Account access' }}</h3>
            <p class="muted text-sm">{{ $account->name }} · {{ $account->roleLabel() }} · {{ $account->email }}</p>
        </div>
        <x-status :value="$account->is_active ? 'active' : 'inactive'" />
    </div>
    @if(! $account->is_active && $account->deactivation_reason)
        <p class="text-sm">Access revoked: {{ $account->deactivation_reason }}</p>
    @endif
    <dl class="grid grid-cols-3 gap-2 text-sm">
        <div><dt class="muted">Last sign-in</dt><dd>{{ $sum['last_login_at'] ? $sum['last_login_at']->format('M j, Y').' '.ampm($sum['last_login_at']->format('H:i')) : 'Never' }}</dd></div>
        <div><dt class="muted">Web sessions</dt><dd>{{ $sum['sessions'] }}</dd></div>
        @if(\App\Support\School::allows('mobile_app'))<div><dt class="muted">App devices</dt><dd>{{ $sum['tokens'] }}</dd></div>@endif
    </dl>
    @if($account->must_change_password)<p class="muted text-sm">Must choose a new password at next sign-in.</p>@endif

    <div class="grid gap-2 sm:grid-cols-2">
        <form method="post" action="{{ route('accounts.reset', $account) }}" data-confirm="Reset this password? They will be signed out everywhere and must choose a new one." data-confirm-verb="Reset password">
            @csrf
            @if($canEmail)<label class="mb-1 flex min-h-11 items-center gap-2 text-sm"><input type="checkbox" name="email" value="1"> Email it instead of showing it</label>@endif
            <button class="btn w-full min-h-11">Reset password</button>
        </form>
        <form method="post" action="{{ route('accounts.signout', $account) }}" data-confirm="Sign this person out of E-Skwela on every computer and phone?" data-confirm-verb="Sign out all devices">
            @csrf
            <button class="btn w-full min-h-11" @disabled($sum['sessions'] + $sum['tokens'] === 0 && ! $account->last_login_at)>Sign out all devices</button>
        </form>
    </div>

    <details>
        <summary class="cursor-pointer text-sm font-semibold">Change login email</summary>
        <form method="post" action="{{ route('accounts.email', $account) }}" class="mt-2 space-y-2" data-confirm="Change the login email? They will be signed out everywhere." data-confirm-verb="Save email">
            @csrf @method('put')
            <x-field name="email" label="New login email" type="email" :value="$account->email" required />
            <button class="btn w-full min-h-11">Save email</button>
        </form>
    </details>

    <details>
        <summary class="cursor-pointer text-sm font-semibold {{ $account->is_active ? 'text-red-700' : '' }}">{{ $account->is_active ? 'Revoke access' : 'Restore access' }}</summary>
        <form method="post" action="{{ route($account->is_active ? 'accounts.deactivate' : 'accounts.restore', $account) }}" class="mt-2 space-y-2"
              data-confirm="{{ $account->is_active ? 'Revoke access? They will be signed out everywhere and cannot sign in.' : 'Restore access for this account?' }}" data-confirm-verb="{{ $account->is_active ? 'Revoke access' : 'Restore access' }}">
            @csrf
            <x-field name="reason" label="Reason (kept in the activity log)" required />
            <button class="btn {{ $account->is_active ? 'btn-danger' : 'btn-primary' }} w-full min-h-11">{{ $account->is_active ? 'Revoke access' : 'Restore access' }}</button>
        </form>
    </details>
</div>
