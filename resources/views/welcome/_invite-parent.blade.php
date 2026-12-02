{{-- Student invites a parent/guardian: an existing parent account is linked; otherwise they get an emailed link to make their own. --}}
@if(\App\Support\School::allows('parent_accounts'))
    <div class="rounded-xl border border-slate-200 p-4 dark:border-slate-700">
        <p class="font-semibold">{{ __('accounts.invite_title') }} <span class="font-normal text-slate-500">({{ __('accounts.optional') }})</span></p>
        <p class="mb-3 text-sm text-slate-500">{{ __('accounts.invite_hint') }}</p>
        @php $parentLogins = $parents->filter(fn ($g) => $g->user)->count(); @endphp
        @if($parentLogins >= 2)<p class="rounded-lg bg-slate-50 p-3 text-sm text-slate-600 dark:bg-white/5 dark:text-slate-300">{{ __('accounts.invite_full') }}</p>@else
        <p class="mb-2 text-xs text-slate-600">{{ __('accounts.invite_left', ['n' => 2 - $parentLogins]) }}</p>
        <div class="grid gap-2 sm:grid-cols-2">
            <label class="sr-only" for="parent_name">{{ __('accounts.name') }}</label>
            <input id="parent_name" name="parent_name" class="input" placeholder="{{ __('accounts.name') }}">
            <label class="sr-only" for="parent_phone">{{ __('accounts.phone') }}</label>
            <input id="parent_phone" name="parent_phone" class="input" placeholder="{{ __('accounts.phone') }}" inputmode="tel">
            <label class="sr-only" for="parent_email">{{ __('accounts.email') }}</label>
            <input id="parent_email" name="parent_email" type="email" class="input" placeholder="{{ __('accounts.email') }}">
            <label class="sr-only" for="parent_relationship">{{ __('accounts.relationship') }}</label>
            <select id="parent_relationship" name="parent_relationship" class="input"><option value="Mother">{{ __('accounts.mother') }}</option><option value="Father">{{ __('accounts.father') }}</option><option value="Guardian">{{ __('accounts.guardian') }}</option></select>
        </div>
        @endif
        <p class="mt-3 text-sm font-medium">{{ __('accounts.what_they_can_do') }}</p>
        <div class="mt-1 grid gap-1.5 sm:grid-cols-2">
            @foreach(\App\Support\ParentAccess::LABELS as $k => $label)
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="new_access[]" value="{{ $k }}" checked> {{ $label }}</label>
            @endforeach
        </div>
    </div>
@endif
