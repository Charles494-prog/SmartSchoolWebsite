<x-layouts.app :title="__('requests.finance.title')">
    @php $peso = fn ($v) => \App\Services\Billing::peso($v); $me = auth()->user(); @endphp
    <x-page-header :title="__('requests.finance.title')" :subtitle="__(\App\Support\School::payText('requests.finance.subtitle'))" />

    <ul class="space-y-4">
        @forelse($requests as $r)
            @php $left = $r->charge->remaining(); $enr = $enrollments[$r->charge->student_account_id] ?? null; @endphp
            <li class="rounded-2xl border border-slate-200 bg-white p-4 sm:p-5 dark:border-slate-800 dark:bg-slate-900" data-request="{{ $r->id }}">
                <div class="flex flex-wrap items-start gap-3">
                    <div class="min-w-0 flex-1 basis-56">
                        <h2 class="font-semibold break-words">{{ $r->service->name }}{{ $r->copies > 1 ? ' ×'.$r->copies : '' }}</h2>
                        <p class="text-sm break-words text-slate-700 dark:text-slate-300">{{ $r->student->full_name }} <span class="text-slate-500">· {{ $r->student->student_no }}</span></p>
                        <p class="text-xs text-slate-500">{{ $r->created_at->format('M j, Y') }}, {{ ampm($r->created_at->format('H:i')) }}</p>
                    </div>
                    <span class="inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs font-semibold {{ $left <= 0 ? 'bg-emerald-50 text-emerald-800 dark:bg-emerald-500/10 dark:text-emerald-300' : 'bg-amber-50 text-amber-900 dark:bg-amber-500/10 dark:text-amber-200' }}">
                        <x-icon name="{{ $left <= 0 ? 'check-circle' : 'clock' }}" class="h-3.5 w-3.5" />{{ $left <= 0 ? __('requests.finance.fully_paid') : __('requests.finance.unpaid', ['amount' => $peso($left)]) }}</span>
                </div>
                <x-steps class="mt-4" :steps="\App\Services\DocumentRequests::steps($r)" />
                @if($left > 0 && $enr)
                    <div class="mt-4 border-t border-slate-100 pt-4 dark:border-slate-800"><a href="{{ route('finance.show', $enr) }}" class="btn min-h-11"><x-icon name="wallet" class="h-4 w-4" />{{ __('requests.finance.take_payment') }}</a></div>
                @endif
                @include('services._actions', ['url' => route('finance.requests.act', $r), 'actions' => array_values(array_filter(['confirm_payment', 'decline'],
                    fn ($a) => \App\Services\DocumentRequests::allowed($r, $me, $a) && ($a !== 'confirm_payment' || $left <= 0) && ($a !== 'decline' || $r->charge->paid() <= 0)))])
            </li>
        @empty
            <li><x-empty icon="check-circle" :title="__('requests.finance.empty')" :text="__('requests.finance.empty_text')" /></li>
        @endforelse
    </ul>
    <div class="mt-4">{{ $requests->links() }}</div>
</x-layouts.app>
