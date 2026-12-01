@php
    $packs = \App\Support\CountryPack::all();
    $current = \App\Support\CountryPack::current();
    $preview = request('pack') && isset($packs[request('pack')]) && request('pack') !== $current ? \App\Support\CountryPack::preview(request('pack')) : null;
@endphp
<div class="card mb-4">
    <div class="flex flex-wrap items-end gap-3">
        <div class="min-w-0 flex-1 basis-64">
            <h2 class="font-semibold">Country</h2>
            <p class="text-sm text-slate-600 dark:text-slate-400">Loads that country's IDs, currency and grading defaults. You can edit everything afterwards, and nothing already saved is deleted.</p>
        </div>
        <form method="get" class="flex items-end gap-2">
            <label class="block"><span class="label">Country preset</span>
                <select name="pack" class="input min-h-11">
                    @foreach($packs as $k => $p)<option value="{{ $k }}" @selected($k === (request('pack') ?: $current))>{{ $p['name'] }}{{ $k === $current ? ' (in use)' : '' }}</option>@endforeach
                </select>
            </label>
            <button class="btn min-h-11">See what changes</button>
        </form>
    </div>
    @if($preview)
        <div class="mt-4 rounded-lg border border-slate-200 bg-slate-50 p-4 text-sm dark:border-white/10">
            <p class="font-semibold">Switching to {{ $preview['pack']['name'] }} will:</p>
            <ul class="mt-2 list-disc space-y-1 pl-5">
                @forelse($preview['changes'] as $c)<li>Change <b>{{ str_replace('_', ' ', $c['setting']) }}</b> from “{{ $c['from'] ?: 'empty' }}” to “{{ $c['to'] ?: 'empty' }}”</li>@empty<li>Keep all settings as they are</li>@endforelse
                @foreach($preview['new_identifiers'] as $l)<li>Add the ID type <b>{{ $l }}</b></li>@endforeach
                <li>Keep every ID number, student and record already saved</li>
            </ul>
            <form method="post" action="{{ route('country-pack.apply') }}" class="mt-3" x-data data-confirm="Switch the country preset? You can switch back later." data-confirm-verb="Switch preset" data-confirm-tone="neutral">@csrf
                <input type="hidden" name="pack" value="{{ request('pack') }}">
                <button class="btn btn-primary min-h-11">Switch to {{ $preview['pack']['name'] }}</button>
            </form>
        </div>
    @endif
</div>
