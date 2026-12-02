@php $parent = $invite->kind === 'parent_invite'; @endphp
<x-layouts.guest :title="$parent ? __('accounts.create_account') : __('accounts.set_password')">
    <div class="mx-auto max-w-sm">
        <h1 class="text-2xl font-semibold text-slate-900">{{ $parent ? __('accounts.create_account') : __('accounts.set_password') }}</h1>
        <p class="mt-2 text-sm text-slate-500">
            @if($parent)
                {{ __('accounts.invite_form_hint', ['name' => $invite->student->first_name, 'email' => $invite->email]) }}
            @else
                {{ __('accounts.setup_form_hint', ['name' => $invite->student->first_name, 'no' => $invite->user->username ?: $invite->student->student_no]) }}
            @endif
        </p>
        <form method="post" action="{{ $action }}" class="mt-8 space-y-5">
            @csrf
            @if($parent)
                <x-field name="name" :label="__('accounts.your_name')" :value="$invite->name" autocomplete="name" required />
            @endif
            <x-field name="password" :label="__('accounts.new_password')" type="password" autocomplete="new-password" :help="__('accounts.password_rule')" required />
            <x-field name="password_confirmation" :label="__('accounts.confirm_password')" type="password" autocomplete="new-password" required />
            <button class="btn btn-primary min-h-11 w-full">{{ $parent ? __('accounts.create_account') : __('accounts.set_password') }}</button>
        </form>
    </div>
</x-layouts.guest>
