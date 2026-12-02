{{-- Manual payment channels (QR PH / bank / e-wallet): list, edit, remove, add. Used on Payment methods and in the setup wizard. --}}
<div class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_380px]">
    <div class="space-y-3">
        @forelse($channels as $c)
            <div class="flex flex-wrap items-start gap-4 rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900" x-data="{ edit: false }">
                @if($c->qr_path)<img src="{{ route('channels.qr', $c) }}" alt="{{ __('payments.qr_alt', ['name' => $c->name]) }}" class="h-24 w-24 rounded-lg border border-slate-200 bg-white object-contain p-1">@else<span class="flex h-24 w-24 items-center justify-center rounded-lg bg-slate-100 text-xs text-slate-400 dark:bg-slate-800">{{ __('payments.no_qr') }}</span>@endif
                <div class="min-w-0 flex-1">
                    <p class="font-semibold">{{ $c->name }} <span class="ml-1 rounded-full px-2 py-0.5 text-xs {{ $c->is_active ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">{{ $c->is_active ? __('payments.shown') : __('payments.hidden') }}</span></p>
                    <p class="text-sm text-slate-500">{{ $c->providerLabel() }}</p>
                    <p class="mt-1 text-sm">{{ $c->account_name }} @if($c->account_number)· <span class="font-mono">{{ $c->account_number }}</span>@endif</p>
                    @if($c->instructions)<p class="mt-1 text-sm text-slate-500">{{ $c->instructions }}</p>@endif
                    <div class="mt-3 flex gap-2">
                        <button type="button" class="btn btn-sm min-h-11" x-on:click="edit = !edit" x-bind:aria-expanded="edit.toString()">{{ __('payments.edit') }}</button>
                        <form method="post" action="{{ route('channels.destroy', $c) }}" data-confirm="{{ __('payments.remove_confirm', ['name' => $c->name]) }}" data-confirm-verb="{{ __('payments.remove') }}">@csrf @method('DELETE')<button class="btn btn-sm text-rose-600 min-h-11">{{ __('payments.remove') }}</button></form>
                    </div>
                    <form x-show="edit" x-cloak method="post" action="{{ route('channels.update', $c) }}" enctype="multipart/form-data" class="mt-4 space-y-2">@csrf
                        @include('finance._channel-fields', ['c' => $c])
                        <button class="btn btn-primary btn-sm min-h-11">{{ __('payments.save_channel') }}</button>
                    </form>
                </div>
            </div>
        @empty
            <div class="card py-10 text-center text-slate-500">{{ __('payments.no_channels') }}</div>
        @endforelse
    </div>
    <form method="post" action="{{ route('channels.store') }}" enctype="multipart/form-data" class="card h-fit space-y-3">@csrf
        <h2 class="font-semibold">{{ __('payments.add_channel') }}</h2>
        @include('finance._channel-fields', ['c' => null])
        <button class="btn btn-primary w-full min-h-11">{{ __('payments.add') }}</button>
    </form>
</div>
