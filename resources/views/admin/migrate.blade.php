<x-layouts.app :title="__('migrate.title')">
    <x-page-header :title="__('migrate.title')" :subtitle="__('migrate.subtitle')" />

    <p class="card max-w-3xl mb-6" role="note">{{ __('migrate.dpa') }}</p>

    <form method="post" action="{{ route('data-migrate.export') }}" class="card max-w-3xl space-y-4 mb-6" x-data="{ busy: false }" x-on:submit="busy = true">
        @csrf
        <h2 class="text-lg font-semibold">{{ __('migrate.export') }}</h2>
        <fieldset class="space-y-2">
            <legend class="font-medium">{{ __('migrate.scopes') }}</legend>
            @foreach ($scopes as $s)
                <label class="flex items-center gap-2 min-h-11"><input type="checkbox" name="scopes[]" value="{{ $s }}" @checked(in_array($s, old('scopes', ['configuration']))) > {{ __('migrate.scope_'.$s) }}</label>
            @endforeach
        </fieldset>
        <label class="flex items-center gap-2 min-h-11"><input type="checkbox" name="include_hashes" value="1"> {{ __('migrate.include_hashes') }}</label>
        <x-field name="passphrase" type="password" :label="__('migrate.passphrase')" autocomplete="new-password" />
        <x-field name="passphrase_confirmation" type="password" :label="__('migrate.passphrase_confirm')" autocomplete="new-password" />
        <x-field name="password" type="password" :label="__('migrate.password')" autocomplete="current-password" required />
        <label class="flex items-center gap-2 min-h-11"><input type="checkbox" name="dpa" value="1" required> {{ __('migrate.dpa_ack') }}</label>
        @error('dpa')<p class="text-sm text-danger">{{ $message }}</p>@enderror
        <button class="btn btn-primary min-h-11" :disabled="busy">{{ __('migrate.start_export') }}</button>
    </form>

    @if ($exports->isNotEmpty())
        <div class="card max-w-3xl mb-6">
            <h2 class="text-lg font-semibold mb-2">{{ __('migrate.recent') }}</h2>
            <ul class="divide-y">
                @foreach ($exports as $e)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                        <span>{{ $e->created_at->format('M j, Y') }} {{ ampm($e->created_at) }} · {{ implode(', ', $e->scopes) }} · {{ $e->status }}</span>
                        @if (isset($links[$e->id]))
                            <a class="btn btn-sm min-h-11" href="{{ $links[$e->id] }}">{{ __('migrate.download') }}</a>
                        @elseif ($e->status === 'ok')
                            <span class="text-sm">{{ __('migrate.expired') }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="post" action="{{ route('data-migrate.preview') }}" enctype="multipart/form-data" class="card max-w-3xl space-y-4 mb-6" x-data="{ busy: false }" x-on:submit="busy = true">
        @csrf
        <h2 class="text-lg font-semibold">{{ __('migrate.import') }}</h2>
        <p class="text-sm">{{ __('migrate.import_help') }}</p>
        <label class="block"><span class="font-medium">{{ __('migrate.file') }}</span> <input type="file" name="file" accept=".sql,.enc" required class="block min-h-11"></label>
        @error('file')<p class="text-sm text-danger" role="alert">{{ $message }}</p>@enderror
        <x-field name="passphrase" type="password" :label="__('migrate.passphrase')" autocomplete="off" />
        <fieldset>
            <legend class="font-medium">{{ __('migrate.conflict') }}</legend>
            <label class="flex items-center gap-2 min-h-11"><input type="radio" name="conflict" value="skip" checked> {{ __('migrate.conflict_skip') }}</label>
            <label class="flex items-center gap-2 min-h-11"><input type="radio" name="conflict" value="replace"> {{ __('migrate.conflict_replace') }}</label>
        </fieldset>
        <button class="btn min-h-11" :disabled="busy">{{ __('migrate.dry_run') }}</button>
    </form>

    @if ($preview)
        <form method="post" action="{{ route('data-migrate.apply') }}" class="card max-w-3xl space-y-4 overflow-x-auto" x-data="{ busy: false }" x-on:submit="busy = true">
            @csrf
            <input type="hidden" name="token" value="{{ $preview['token'] }}">
            <input type="hidden" name="conflict" value="{{ $preview['conflict'] }}">
            <h2 class="text-lg font-semibold">{{ __('migrate.dry_run_result') }}</h2>
            <table class="w-full text-sm">
                <thead><tr><th class="text-left">{{ __('migrate.col_table') }}</th><th>{{ __('migrate.col_new') }}</th><th>{{ __('migrate.col_conflicts') }}</th><th>{{ __('migrate.col_missing') }}</th></tr></thead>
                <tbody>
                    @foreach ($preview['report'] as $table => $r)
                        <tr><td>{{ $table }}</td><td class="text-center">{{ $r['new'] }}</td><td class="text-center">{{ $r['conflicts'] }}</td><td class="text-center">{{ $r['missing_link'] }}</td></tr>
                    @endforeach
                </tbody>
            </table>
            <p class="text-sm">{{ __('migrate.apply_confirm') }}</p>
            <button class="btn btn-primary min-h-11" :disabled="busy">{{ __('migrate.apply') }}</button>
        </form>
    @endif
</x-layouts.app>
