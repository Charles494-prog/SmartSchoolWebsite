<x-layouts.app :title="__('requests.my_requests')">
    <x-page-header :title="__('requests.my_requests')" :subtitle="$child && auth()->user()->role === 'parent' ? __('requests.for_child', ['name' => $child->full_name]) : __('requests.my_requests_sub')">
        <a href="{{ route('portal.services') }}" class="btn btn-primary min-h-11"><x-icon name="plus" class="h-4 w-4" />{{ __('requests.request_another') }}</a>
    </x-page-header>

    <ul class="space-y-4">
        @forelse($requests as $r)
            @php $next = \App\Services\DocumentRequests::nextStep($r); $owed = $r->status === 'requested' && $r->charge ? $r->charge->remaining() : 0; @endphp
            <li class="rounded-2xl border border-slate-200 bg-white p-4 sm:p-5 dark:border-slate-800 dark:bg-slate-900" data-request="{{ $r->id }}">
                <div class="flex flex-wrap items-start gap-3">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-slate-600 dark:bg-white/5 dark:text-slate-300" aria-hidden="true"><x-icon name="file" class="h-5 w-5" /></span>
                    <div class="min-w-0 flex-1">
                        <h2 class="font-semibold break-words">{{ $r->service->name }}@if($r->copies > 1) <span class="font-normal text-slate-500">({{ __('requests.copies', ['n' => $r->copies]) }})</span>@endif</h2>
                        @if($r->purpose)<p class="text-sm break-words text-slate-600 dark:text-slate-400">{{ __('requests.purpose', ['purpose' => $r->purpose]) }}</p>@endif
                    </div>
                </div>
                <x-steps class="mt-5" :steps="\App\Services\DocumentRequests::steps($r)" />
                <div class="mt-4 flex flex-wrap items-center gap-3 rounded-xl bg-slate-50 p-3 text-sm dark:bg-white/5">
                    <p class="min-w-0 flex-1"><span class="font-semibold">{{ __('requests.next_label') }}:</span> {{ $next }}</p>
                    @if($owed > 0 && Route::has('portal.account'))<a href="{{ route('portal.account') }}" class="btn btn-primary min-h-11">{{ __('requests.pay_now') }}</a>@endif
                </div>
            </li>
        @empty
            <li><x-empty :title="__('requests.none')" :text="__('requests.none_text')" /></li>
        @endforelse
    </ul>
    @if($requests instanceof \Illuminate\Contracts\Pagination\Paginator)<div class="mt-4">{{ $requests->links() }}</div>@endif
</x-layouts.app>
