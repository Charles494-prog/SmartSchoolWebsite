@php($health = session('mobile_health'))
<x-layouts.app :title="__('mobile.invites')">
    <x-page-header :title="__('mobile.invites')" :subtitle="__('mobile.invites_intro')" />

    <div class="grid gap-6 lg:grid-cols-2">
        <form method="POST" action="{{ route('mobile.invites.store') }}" class="card space-y-4 p-4 sm:p-5">
            @csrf
            <h2 class="text-base font-semibold">{{ __('mobile.print_title') }}</h2>
            <p class="text-sm text-slate-600 dark:text-slate-400">{{ __('mobile.print_help') }}</p>
            <label class="block text-sm font-medium">{{ __('mobile.section') }}
                <select name="section_id" class="input mt-1" required>
                    <option value="">{{ __('mobile.choose_section') }}</option>
                    @foreach($sections as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                </select>
            </label>
            <fieldset class="text-sm"><legend class="font-medium">{{ __('mobile.for_whom') }}</legend>
                <label class="mt-1 flex min-h-11 items-center gap-2"><input type="radio" name="audience" value="parent" checked> {{ __('mobile.parents') }}</label>
                <label class="flex min-h-11 items-center gap-2"><input type="radio" name="audience" value="student"> {{ __('mobile.students') }}</label>
            </fieldset>
            @error('section_id')<p class="text-sm text-rose-700">{{ $message }}</p>@enderror
            <button class="btn btn-primary min-h-11"><x-icon name="download" class="h-4 w-4" /> {{ __('mobile.print_button') }}</button>
        </form>

        <section class="card space-y-3 p-4 sm:p-5">
            <div class="flex items-center justify-between gap-3">
                <h2 class="text-base font-semibold">{{ __('mobile.health') }}</h2>
                <form method="POST" action="{{ route('mobile.check') }}">@csrf<button class="btn min-h-11">{{ __('mobile.check_now') }}</button></form>
            </div>
            @if($health)
                <ul class="divide-y divide-slate-100 text-sm dark:divide-white/5">
                    @foreach($health as $row)
                        <li class="flex gap-3 py-2">
                            <x-icon :name="$row['ok'] === true ? 'check' : ($row['ok'] === false ? 'alert' : 'info')" class="mt-0.5 h-4 w-4 shrink-0 {{ $row['ok'] === false ? 'text-rose-600' : 'text-slate-500' }}" />
                            <div><p class="font-medium">{{ $row['label'] }}</p><p class="text-slate-600 dark:text-slate-400">{{ $row['detail'] }}</p></div>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="text-sm text-slate-600 dark:text-slate-400">{{ __('mobile.health_hint') }}</p>
            @endif
        </section>
    </div>

    <div class="mt-6">@include('admin._mobile-settings')</div>

    <h2 class="mb-2 mt-8 text-base font-semibold">{{ __('mobile.waiting') }}</h2>
    @if($codes->isEmpty())
        <x-empty icon="qr" :title="__('mobile.no_codes')" :text="__('mobile.no_codes_text')" />
    @else
        <ul class="card divide-y divide-slate-100 p-0 dark:divide-white/5">
            @foreach($codes as $c)
                <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                    <div><p class="font-medium">{{ $c->user?->name }}</p><p class="text-sm text-slate-500">{{ __('mobile.expires', ['date' => $c->expires_at->format('M j, Y')]) }}</p></div>
                    <form method="POST" action="{{ route('mobile.invites.revoke', $c) }}" data-confirm="{{ __('mobile.cancel_confirm', ['name' => $c->user?->name]) }}" data-confirm-verb="{{ __('mobile.cancel_invite') }}" data-confirm-tone="danger">@csrf<button class="btn min-h-11">{{ __('mobile.cancel_invite') }}</button></form>
                </li>
            @endforeach
        </ul>
        <div class="mt-3">{{ $codes->links() }}</div>
    @endif

    <h2 class="mb-2 mt-8 text-base font-semibold">{{ __('mobile.devices') }}</h2>
    @if($devices->isEmpty())
        <x-empty icon="monitor" :title="__('mobile.no_devices')" :text="__('mobile.no_devices_text')" />
    @else
        <ul class="card divide-y divide-slate-100 p-0 dark:divide-white/5">
            @foreach($devices as $d)
                <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                    <div><p class="font-medium">{{ $d->user?->name }} <span class="text-slate-500">· {{ $d->name ?? $d->platform ?? __('mobile.phone') }}</span></p>
                        <p class="text-sm text-slate-500">{{ __('mobile.last_seen', ['when' => $d->last_seen_at ? $d->last_seen_at->format('M j, Y').' '.ampm($d->last_seen_at->format('H:i')) : '–']) }}</p></div>
                    <form method="POST" action="{{ route('mobile.devices.revoke', $d) }}" data-confirm="{{ __('mobile.disconnect_confirm', ['name' => $d->user?->name]) }}" data-confirm-verb="{{ __('mobile.disconnect') }}" data-confirm-tone="danger">@csrf<button class="btn min-h-11">{{ __('mobile.disconnect') }}</button></form>
                </li>
            @endforeach
        </ul>
        <div class="mt-3">{{ $devices->links() }}</div>
    @endif
</x-layouts.app>
