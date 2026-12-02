@php
    $packs = \App\Support\CountryPack::all();
    $current = \App\Support\CountryPack::current();
    $preview = request('pack') && isset($packs[request('pack')]) && request('pack') !== $current ? \App\Support\CountryPack::preview(request('pack')) : null;
@endphp
<div class="card mb-4">
    <div class="flex flex-wrap items-end gap-3">
        <div class="min-w-0 flex-1 basis-64">
            <h2 class="font-semibold">{{ __('crud.country') }}</h2>
            <p class="text-sm text-slate-600 dark:text-slate-400">{{ __('crud.country_desc') }}</p>
        </div>
        <form method="get" class="flex items-end gap-2">
            <label class="block"><span class="label">{{ __('crud.country_preset') }}</span>
                <select name="pack" class="input min-h-11">
                    @foreach($packs as $k => $p)<option value="{{ $k }}" @selected($k === (request('pack') ?: $current))>{{ $p['name'] }}{{ $k === $current ? ' '.__('crud.in_use') : '' }}</option>@endforeach
                </select>
            </label>
            <button class="btn min-h-11">{{ __('crud.see_changes') }}</button>
        </form>
    </div>
    @if($preview)
        <div class="mt-4 rounded-lg border border-slate-200 bg-slate-50 p-4 text-sm dark:border-white/10">
            <p class="font-semibold">{{ __('crud.switching_to', ['name' => $preview['pack']['name']]) }}</p>
            <ul class="mt-2 list-disc space-y-1 pl-5">
                @forelse($preview['changes'] as $c)<li>{!! __('crud.change_setting', ['setting' => e(str_replace('_', ' ', $c['setting'])), 'from' => e($c['from'] ?: __('crud.empty')), 'to' => e($c['to'] ?: __('crud.empty'))]) !!}</li>@empty<li>{{ __('crud.keep_settings') }}</li>@endforelse
                @foreach($preview['new_identifiers'] as $l)<li>{!! __('crud.add_id_type', ['label' => e($l)]) !!}</li>@endforeach
                <li>{{ __('crud.keep_records') }}</li>
            </ul>
            <form method="post" action="{{ route('country-pack.apply') }}" class="mt-3" x-data data-confirm="{{ __('crud.switch_confirm') }}" data-confirm-verb="{{ __('crud.switch_verb') }}" data-confirm-tone="neutral">@csrf
                <input type="hidden" name="pack" value="{{ request('pack') }}">
                <button class="btn btn-primary min-h-11">{{ __('crud.switch_to', ['name' => $preview['pack']['name']]) }}</button>
            </form>
        </div>
    @endif
</div>
