<x-layouts.app :title="__('health.title')">
    <h1 class="h1 mb-2">{{ __('health.title') }}</h1>
    <p class="mb-4 text-sm text-slate-600 dark:text-slate-400">{!! __('health.intro', ['path' => '<code>/health</code>']) !!}</p>

    <ul class="mb-6 grid gap-3 sm:grid-cols-2">
        @foreach($checks as $c)
            <li class="card flex items-start gap-3" data-check="{{ $c['ok'] ? 'ok' : 'problem' }}">
                <span class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-full {{ $c['ok'] ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300' : 'bg-rose-50 text-rose-700 dark:bg-rose-900/30 dark:text-rose-300' }}">
                    <x-icon :name="$c['ok'] ? 'check' : 'alert'" class="h-4 w-4" />
                </span>
                <div>
                    <div class="font-semibold">{{ $c['label'] }}: {{ $c['ok'] ? __('health.ok') : __('health.attention') }}</div>
                    <p class="text-sm text-slate-600 dark:text-slate-400">{{ $c['detail'] }}</p>
                </div>
            </li>
        @endforeach
    </ul>

    <h2 class="h2 mb-2">{{ __('health.database') }}</h2>
    <div class="card">
        @if($dbCheckedAt)
            <p class="text-sm">{{ __('health.db_rows', ['count' => number_format($dbRows)]) }}{{ $dbSize ? ', '.$dbSize : '' }}. {{ __('health.checked', ['when' => $dbCheckedAt->format('M j, Y').' '.ampm($dbCheckedAt->format('H:i'))]) }}</p>
            <ul class="mt-2 text-sm text-slate-600 dark:text-slate-400">
                @foreach($biggest as $t)<li>{{ $t->table_name }}: {{ __('health.db_rows', ['count' => number_format($t->row_count)]) }}</li>@endforeach
            </ul>
        @else
            <p class="text-sm">{{ __('health.no_db_check') }}</p>
        @endif
        <a href="{{ route('db-health.index') }}" class="btn mt-3 inline-flex min-h-11 items-center">{{ __('health.open_db') }}</a>
    </div>
</x-layouts.app>
